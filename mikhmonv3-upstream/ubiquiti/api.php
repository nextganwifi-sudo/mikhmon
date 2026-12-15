<?php
/*
 * NextGan WiFi Solution — Advanced Radio Link & Access Point Monitoring API
 * Strictly reuses the opened MikroTik RouterOS API connection from config.php/readcfg.php.
 *
 * Security & Architecture Guarantees:
 *   - No separate RouterOS login / no secondary credentials stored or requested
 *   - No permanent /system/scheduler scripts created on MikroTik
 *   - Strict On-Demand execution with per-router flock mutex
 *   - SNMP community string NEVER returned in JSON responses or logs
 *   - Access Point devices strictly run ping-only (zero SNMP queries)
 */

require_once dirname(__DIR__) . '/include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
session_start();
error_reporting(0);
header('Content-Type: application/json; charset=UTF-8');

function ngwUbntJson($payload, $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['mikhmon'])) {
    ngwUbntJson(array('ok' => false, 'error' => 'Session expired. Please log in again.'), 401);
}

include_once dirname(__DIR__) . '/include/reseller_acl.php';
enforceMikhmonSessionSecurity();

$session = isset($_REQUEST['session']) ? trim((string)$_REQUEST['session']) : '';
if ($session === '' || !canAccessRouterSession($session)) {
    ngwUbntJson(array('ok' => false, 'error' => 'Unauthorized or missing router session. Open a router first.'), 403);
}

$action = isset($_REQUEST['action']) ? trim((string)$_REQUEST['action']) : 'list';
$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string)$_SERVER['REQUEST_METHOD']) : 'GET';

$isReadAction = in_array($action, array('list', 'details', 'script_get'), true);

// Permission enforcement (backwards-compatible with manage_radio_link / view_ubiquiti_devices / manage_ubiquiti_devices)
$hasMaster = isMikhmonAdminStore() || hasResellerPermission('manage_radio_link');
$hasViewPerm = isMikhmonAdminStore() || hasResellerPermission('view_ubiquiti_devices') || hasResellerPermission('manage_ubiquiti_devices') || hasResellerPermission('manage_radio_link');
$hasManagePerm = isMikhmonAdminStore() || hasResellerPermission('manage_ubiquiti_devices');
$hasScriptPerm = isMikhmonAdminStore() || hasResellerPermission('manage_radio_link_script') || hasResellerPermission('manage_ubiquiti_devices');

if (!$hasMaster || !$hasViewPerm) {
    ngwUbntJson(array('ok' => false, 'error' => 'You do not have permission to access Radio Link & Device Monitoring.'), 403);
}
if (in_array($action, array('add', 'edit', 'delete', 'toggle', 'save_settings'), true) && !$hasManagePerm) {
    ngwUbntJson(array('ok' => false, 'error' => 'You do not have permission to modify devices.'), 403);
}
if (in_array($action, array('script_get', 'script_save', 'script_generate', 'script_install', 'script_update', 'script_remove', 'script_sync'), true) && !$hasScriptPerm) {
    ngwUbntJson(array('ok' => false, 'error' => 'You do not have permission to manage collector scripts.'), 403);
}

if (!$isReadAction) {
    if ($method !== 'POST') {
        ngwUbntJson(array('ok' => false, 'error' => 'POST method required.'), 405);
    }
    $postedCsrf = '';
    if (isset($_POST['csrf']) && is_string($_POST['csrf'])) {
        $postedCsrf = $_POST['csrf'];
    } elseif (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $postedCsrf = $_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    if (!ngwValidateCsrf($postedCsrf, 'ngw_ubiquiti_csrf')) {
        ngwUbntJson(array('ok' => false, 'error' => 'Invalid security token. Please reload the page.'), 403);
    }
}

// Verify this router exists in existing router config (strictly read-only on config.php)
include dirname(__DIR__) . '/include/config.php';
if (function_exists('resolveCanonicalRouterSessionKey') && isset($data) && is_array($data)) {
    $session = resolveCanonicalRouterSessionKey($session, $data);
}
if (!isset($data[$session]) || !is_array($data[$session])) {
    ngwUbntJson(array('ok' => false, 'error' => 'Selected router session was not found.'), 404);
}
include dirname(__DIR__) . '/include/readcfg.php';

if (!empty($_SESSION['timezone'])) {
    @date_default_timezone_set((string)$_SESSION['timezone']);
}

// Release PHP session file lock before any storage or RouterOS API I/O
session_write_close();

require_once __DIR__ . '/db.php';

/**
 * Per-router non-blocking execution lock to prevent duplicate simultaneous polling runs.
 */
function ngwUbntAcquireExecutionLock($routerId) {
    $lockFile = ngwUbntDataDir() . DIRECTORY_SEPARATOR . 'ubnt_exec_' . sha1((string)$routerId) . '.lock';
    $fp = @fopen($lockFile, 'c+');
    if (!$fp) {
        return null;
    }
    if (!@flock($fp, LOCK_EX | LOCK_NB)) {
        @fclose($fp);
        return false;
    }
    return $fp;
}

function ngwUbntReleaseExecutionLock($fp) {
    if (is_resource($fp)) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

/**
 * Helper: Open existing MikroTik RouterOS API connection using config.php credentials.
 */
function ngwUbntConnectRouter($session, $iphost, $userhost, $passwdhost, $timeoutSec = 3) {
    include_once dirname(__DIR__) . '/lib/routeros_api.class.php';
    $GLOBALS['session'] = $session;
    $API = new RouterosAPI();
    $API->debug = false;
    $API->timeout = max(2, min(6, (int)$timeoutSec));
    $API->attempts = 1;
    $API->delay = 0;

    $connected = $API->connect($iphost, $userhost, decrypt($passwdhost));
    if (!$connected) {
        $errMsg = !empty($API->last_error) ? (string)$API->last_error : ('Unable to connect to MikroTik router API (' . $iphost . ').');
        return array('ok' => false, 'api' => null, 'error' => $errMsg);
    }
    return array('ok' => true, 'api' => $API, 'error' => '');
}

/**
 * Helper: Run a single MikroTik RouterOS `/tool/snmp-get` query via the opened router API.
 */
function ngwUbntRouterSnmpGet($API, $ip, $community, $oid, $version = '1') {
    $reply = $API->comm('/tool/snmp-get', array(
        'address' => $ip,
        'community' => $community,
        'version' => $version,
        'oid' => $oid,
    ));
    if (!is_array($reply) || empty($reply) || isset($reply['!trap']) || isset($reply['!fatal'])) {
        return null;
    }
    foreach ($reply as $row) {
        if (!is_array($row)) {
            continue;
        }
        if (isset($row['value']) && trim((string)$row['value']) !== '') {
            $val = trim((string)$row['value']);
            $low = strtolower($val);
            if ($low === 'no-such-object' || $low === 'no-such-instance' || $low === 'no such object' || $low === 'no such instance' || $low === 'end-of-mib-view') {
                return null;
            }
            return array(
                'value' => $val,
                'type' => isset($row['type']) ? (string)$row['type'] : '',
            );
        }
    }
    return null;
}

/**
 * Helper: Run MikroTik RouterOS `/tool/snmp-walk` for targeted OID subtrees.
 */
function ngwUbntRouterSnmpWalk($API, $ip, $community, $oid, $version = '1') {
    $reply = $API->comm('/tool/snmp-walk', array(
        'address' => $ip,
        'community' => $community,
        'version' => $version,
        'oid' => $oid,
    ));
    if (!is_array($reply) || empty($reply) || isset($reply['!trap']) || isset($reply['!fatal'])) {
        return array();
    }
    $out = array();
    foreach ($reply as $row) {
        if (!is_array($row) || !isset($row['value'])) {
            continue;
        }
        $val = trim((string)$row['value']);
        $low = strtolower($val);
        if ($val === '' || $low === 'no-such-object' || $low === 'no-such-instance' || $low === 'end-of-mib-view') {
            continue;
        }
        $out[] = array(
            'oid' => isset($row['oid']) ? trim((string)$row['oid']) : '',
            'value' => $val,
            'type' => isset($row['type']) ? (string)$row['type'] : '',
        );
    }
    return $out;
}

function ngwUbntFetchNeighborMap($API) {
    $map = array();
    $rows = $API->comm('/ip/neighbor/print');
    if (!is_array($rows) || isset($rows['!trap']) || isset($rows['!fatal'])) {
        return $map;
    }
    foreach ($rows as $r) {
        if (!is_array($r)) continue;
        $addr = '';
        if (!empty($r['address4']) && filter_var($r['address4'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $addr = trim((string)$r['address4']);
        } elseif (!empty($r['address']) && filter_var($r['address'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $addr = trim((string)$r['address']);
        }
        if ($addr === '') continue;
        $map[$addr] = $r;
    }
    return $map;
}

function ngwUbntFetchArpMap($API) {
    $map = array();
    $rows = $API->comm('/ip/arp/print');
    if (!is_array($rows) || isset($rows['!trap']) || isset($rows['!fatal'])) {
        return $map;
    }
    foreach ($rows as $r) {
        if (!is_array($r)) continue;
        $addr = isset($r['address']) ? trim((string)$r['address']) : '';
        $mac = isset($r['mac-address']) ? ngwUbntNormalizeMac((string)$r['mac-address']) : '';
        if ($addr === '' || $mac === '' || filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            continue;
        }
        $map[$addr] = $mac;
    }
    return $map;
}

function ngwUbntParseRateToMbps($raw) {
    $s = trim((string)$raw);
    if ($s === '' || !is_numeric($s)) {
        return null;
    }
    $v = (float)$s;
    if ($v <= 0) {
        return null;
    }
    if ($v >= 1000000.0) {
        return round($v / 1000000.0, 1);
    }
    if ($v >= 10000.0) {
        return round($v / 1000.0, 1);
    }
    return round($v, 1);
}

function ngwUbntExtractOidSuffix($oid, $basePrefix) {
    $oid = ltrim(trim((string)$oid), '.');
    $base = ltrim(trim((string)$basePrefix), '.');
    if ($oid !== '' && strpos($oid, $base . '.') === 0) {
        return substr($oid, strlen($base) + 1);
    }
    $parts = explode('.', $oid);
    if (count($parts) >= 6) {
        return implode('.', array_slice($parts, -6));
    }
    return end($parts);
}

/**
 * Collect Radio Link telemetry strictly via opened MikroTik RouterOS API.
 * Never invents missing/unsupported OID values (leaves them null).
 * Never exposes SNMP community in errors or outputs.
 */
function ngwUbntCollectRadioTelemetry($API, array $devRow, array $neighborMap, array $arpMap, $fallbackCommunity = '115511') {
    $ip = trim((string)$devRow['ip_address']);
    $community = (isset($devRow['snmp_community']) && trim((string)$devRow['snmp_community']) !== '')
        ? ngwUbntSanitizeSnmpCommunity($devRow['snmp_community'], '115511')
        : ngwUbntSanitizeSnmpCommunity($fallbackCommunity, '115511');
    $snmpVer = ngwUbntNormalizeSnmpVersion(isset($devRow['snmp_version']) ? $devRow['snmp_version'] : '1');

    $tele = array(
        'attempted' => true,
        'source' => '',
        'collection_error' => '',
        'mac_address' => '',
        'vendor' => '',
        'device_model' => '',
        'firmware_version' => '',
        'device_uptime_seconds' => null,
        'link_uptime_seconds' => null,
        'radio_mode' => '',
        'ssid' => '',
        'frequency_mhz' => null,
        'channel_width_mhz' => null,
        'security_mode' => '',
        'signal_dbm' => null,
        'rssi_dbm' => null,
        'noise_floor_dbm' => null,
        'tx_power_dbm' => null,
        'distance_meters' => null,
        'tx_rate_mbps' => null,
        'rx_rate_mbps' => null,
        'ccq_percent' => null,
        'connected_stations' => null,
        'stations' => array(),
        'lan_speed_mbps' => null,
        'rx_bytes' => null,
        'tx_bytes' => null,
        'lan_errors' => null,
        'cpu_percent' => null,
        'memory_percent' => null,
    );

    // 1. Layer-2 ARP + Neighbor (zero SNMP cost)
    if (isset($arpMap[$ip]) && $arpMap[$ip] !== '') {
        $tele['mac_address'] = $arpMap[$ip];
        $ouiVendor = ngwUbntLookupMacVendor($arpMap[$ip]);
        if ($ouiVendor !== '') {
            $tele['vendor'] = $ouiVendor;
        }
        $tele['source'] = 'arp';
    }

    if (isset($neighborMap[$ip])) {
        $nb = $neighborMap[$ip];
        if ($tele['mac_address'] === '' && !empty($nb['mac-address'])) {
            $nbMac = ngwUbntNormalizeMac((string)$nb['mac-address']);
            if ($nbMac !== '') {
                $tele['mac_address'] = $nbMac;
                if ($tele['vendor'] === '') {
                    $tele['vendor'] = ngwUbntLookupMacVendor($nbMac);
                }
            }
        }
        if (!empty($nb['board'])) {
            $tele['device_model'] = ngwUbntCleanModelString($nb['board']);
        } elseif (!empty($nb['platform'])) {
            $tele['device_model'] = ngwUbntCleanModelString($nb['platform']);
        }
        if (!empty($nb['platform']) && $tele['vendor'] === '') {
            $tele['vendor'] = ngwUbntDetectVendorFromText((string)$nb['platform']);
        }
        if (!empty($nb['version'])) {
            $tele['firmware_version'] = ngwUbntCleanFirmwareString($nb['version']);
        }
        if (!empty($nb['uptime'])) {
            $nbUp = ngwUbntParseDurationToSeconds($nb['uptime'], '');
            if ($nbUp !== null) {
                $tele['device_uptime_seconds'] = $nbUp;
            }
        }
        if ($tele['device_model'] !== '' || $tele['firmware_version'] !== '' || $tele['device_uptime_seconds'] !== null) {
            $tele['source'] = 'neighbor';
        }
    }

    // 2. Targeted SNMPv1 (or v2c if configured) probe via MikroTik /tool/snmp-get
    $sysUp = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.1.3.0', $snmpVer);
    if ($sysUp === null) {
        $tele['collection_error'] = 'SNMP v' . $snmpVer . ' timeout or community rejected by target';
        return $tele;
    }

    $tele['source'] = ($tele['source'] === 'neighbor') ? 'snmp+neighbor' : 'snmp';
    $parsedUp = ngwUbntParseDurationToSeconds($sysUp['value'], $sysUp['type']);
    if ($parsedUp !== null) {
        $tele['device_uptime_seconds'] = $parsedUp;
    }

    // Device Info & Firmware (IEEE802dot11-MIB + sysDescr + sysName)
    $modelHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.2.840.10036.3.1.2.1.3.5', $snmpVer);
    if ($modelHit === null) {
        $modelHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.2.840.10036.3.1.2.1.3.1', $snmpVer);
    }
    if ($modelHit !== null && $modelHit['value'] !== '') {
        $tele['device_model'] = ngwUbntCleanModelString($modelHit['value']);
    }

    $fwHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.2.840.10036.3.1.2.1.4.5', $snmpVer);
    if ($fwHit === null) {
        $fwHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.2.840.10036.3.1.2.1.4.1', $snmpVer);
    }
    if ($fwHit !== null && $fwHit['value'] !== '') {
        $tele['firmware_version'] = ngwUbntCleanFirmwareString($fwHit['value']);
    }

    $sysDescr = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.1.1.0', $snmpVer);
    if ($sysDescr !== null && $sysDescr['value'] !== '') {
        $descVal = trim((string)$sysDescr['value']);
        if ($tele['vendor'] === '') {
            $tele['vendor'] = ngwUbntDetectVendorFromText($descVal);
        }
        if ($tele['device_model'] === '') {
            $tele['device_model'] = ngwUbntCleanModelString($descVal);
        }
        if ($tele['firmware_version'] === '') {
            $tele['firmware_version'] = ngwUbntCleanFirmwareString($descVal);
        }
    }

    // Radio Mode (1=Station, 2=AP, 3=AP-Repeater)
    $modeHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.1.1.2.1', $snmpVer);
    if ($modeHit !== null) {
        $mc = trim((string)$modeHit['value']);
        if ($mc === '1' || stripos($mc, 'sta') !== false) {
            $tele['radio_mode'] = 'Station';
        } elseif ($mc === '2' || stripos($mc, 'ap-ptp') !== false || stripos($mc, 'ap') !== false) {
            $tele['radio_mode'] = (stripos($mc, 'repeater') !== false) ? 'AP-Repeater' : 'Access Point';
        } elseif ($mc === '3') {
            $tele['radio_mode'] = 'AP-Repeater';
        } elseif ($mc !== '') {
            $tele['radio_mode'] = substr($mc, 0, 32);
        }
    }

    // Frequency (MHz), TX Power (dBm), Distance (meters)
    $freqHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.1.1.4.1', $snmpVer);
    if ($freqHit !== null && is_numeric($freqHit['value'])) {
        $fv = (int)$freqHit['value'];
        if ($fv >= 900 && $fv <= 70000) {
            $tele['frequency_mhz'] = $fv;
        }
    }

    $txPowHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.1.1.6.1', $snmpVer);
    if ($txPowHit !== null && is_numeric($txPowHit['value'])) {
        $pv = (int)$txPowHit['value'];
        if ($pv >= -10 && $pv <= 50) {
            $tele['tx_power_dbm'] = $pv;
        }
    }

    $distHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.1.1.7.1', $snmpVer);
    if ($distHit !== null && is_numeric($distHit['value'])) {
        $dv = (int)$distHit['value'];
        if ($dv >= 0 && $dv <= 500000) {
            $tele['distance_meters'] = $dv;
        }
    }

    // Wireless Status: SSID, Channel Width, Security, Signal, RSSI, CCQ, Noise Floor, TX/RX Rate, Sta Count
    $ssidHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.2.1', $snmpVer);
    if ($ssidHit !== null && trim((string)$ssidHit['value']) !== '') {
        $tele['ssid'] = trim((string)$ssidHit['value']);
    }

    $sigHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.5.1', $snmpVer);
    if ($sigHit !== null && is_numeric($sigHit['value'])) {
        $sv = (int)$sigHit['value'];
        if ($sv < 0 && $sv > -120) {
            $tele['signal_dbm'] = $sv;
        }
    }

    $rssiHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.6.1', $snmpVer);
    if ($rssiHit !== null && is_numeric($rssiHit['value'])) {
        $rv = (int)$rssiHit['value'];
        if ($rv >= 0 && $rv <= 120) {
            $tele['rssi_dbm'] = $rv;
        } elseif ($rv < 0 && $rv > -120) {
            $tele['rssi_dbm'] = $rv;
        }
    }

    $ccqHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.7.1', $snmpVer);
    if ($ccqHit !== null && is_numeric($ccqHit['value'])) {
        $cv = (float)$ccqHit['value'];
        if ($cv > 100 && $cv <= 1000) {
            $cv = round($cv / 10.0);
        }
        if ($cv >= 0 && $cv <= 100) {
            $tele['ccq_percent'] = (int)round($cv);
        }
    }

    $noiseHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.8.1', $snmpVer);
    if ($noiseHit !== null && is_numeric($noiseHit['value'])) {
        $nv = (int)$noiseHit['value'];
        if ($nv < 0 && $nv > -130) {
            $tele['noise_floor_dbm'] = $nv;
        }
    }

    $txHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.9.1', $snmpVer);
    if ($txHit !== null) {
        $tele['tx_rate_mbps'] = ngwUbntParseRateToMbps($txHit['value']);
    }

    $rxHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.10.1', $snmpVer);
    if ($rxHit !== null) {
        $tele['rx_rate_mbps'] = ngwUbntParseRateToMbps($rxHit['value']);
    }

    $secHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.11.1', $snmpVer);
    if ($secHit !== null && trim((string)$secHit['value']) !== '') {
        $tele['security_mode'] = substr(trim((string)$secHit['value']), 0, 48);
    }

    $cwHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.14.1', $snmpVer);
    if ($cwHit !== null && is_numeric($cwHit['value'])) {
        $cwv = (int)$cwHit['value'];
        if ($cwv >= 5 && $cwv <= 160) {
            $tele['channel_width_mhz'] = $cwv;
        }
    }

    $staCountHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.15.1', $snmpVer);
    if ($staCountHit !== null && is_numeric($staCountHit['value'])) {
        $scv = (int)$staCountHit['value'];
        if ($scv >= 0 && $scv <= 512) {
            $tele['connected_stations'] = $scv;
        }
    }

    // Connected Station Table (walk ConnTime first; fetch detailed columns only if stations exist)
    $staConnRows = ngwUbntRouterSnmpWalk($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.7.1.15', $snmpVer);
    if (!empty($staConnRows)) {
        $staMap = array();
        $maxConnSec = null;
        foreach ($staConnRows as $sRow) {
            $idx = ngwUbntExtractOidSuffix($sRow['oid'], '1.3.6.1.4.1.41112.1.4.7.1.15');
            if ($idx === '') $idx = (string)count($staMap);
            $sec = ngwUbntParseDurationToSeconds($sRow['value'], $sRow['type']);
            $staMap[$idx] = array(
                'index' => $idx,
                'mac' => '',
                'ip' => '',
                'signal_dbm' => null,
                'noise_floor_dbm' => null,
                'distance_meters' => null,
                'tx_rate_mbps' => null,
                'rx_rate_mbps' => null,
                'conn_time_seconds' => $sec,
            );
            if ($sec !== null && ($maxConnSec === null || $sec > $maxConnSec)) {
                $maxConnSec = $sec;
            }
        }
        $extraStaWalks = array(
            'mac' => '1.3.6.1.4.1.41112.1.4.7.1.1',
            'signal_dbm' => '1.3.6.1.4.1.41112.1.4.7.1.3',
            'noise_floor_dbm' => '1.3.6.1.4.1.41112.1.4.7.1.4',
            'distance_meters' => '1.3.6.1.4.1.41112.1.4.7.1.5',
            'ip' => '1.3.6.1.4.1.41112.1.4.7.1.10',
            'tx_rate_mbps' => '1.3.6.1.4.1.41112.1.4.7.1.11',
            'rx_rate_mbps' => '1.3.6.1.4.1.41112.1.4.7.1.12',
        );
        foreach ($extraStaWalks as $field => $baseOid) {
            $rows = ngwUbntRouterSnmpWalk($API, $ip, $community, $baseOid, $snmpVer);
            foreach ($rows as $r) {
                $idx = ngwUbntExtractOidSuffix($r['oid'], $baseOid);
                if (!isset($staMap[$idx])) continue;
                if ($field === 'mac') {
                    $staMap[$idx]['mac'] = ngwUbntNormalizeMac($r['value']);
                } elseif ($field === 'ip') {
                    $candIp = trim((string)$r['value']);
                    if (filter_var($candIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                        $staMap[$idx]['ip'] = $candIp;
                    }
                } elseif ($field === 'signal_dbm' || $field === 'noise_floor_dbm') {
                    if (is_numeric($r['value'])) {
                        $staMap[$idx][$field] = (int)$r['value'];
                    }
                } elseif ($field === 'distance_meters') {
                    if (is_numeric($r['value'])) {
                        $staMap[$idx][$field] = max(0, (int)$r['value']);
                    }
                } elseif ($field === 'tx_rate_mbps' || $field === 'rx_rate_mbps') {
                    $staMap[$idx][$field] = ngwUbntParseRateToMbps($r['value']);
                }
            }
        }
        $tele['stations'] = array_values($staMap);
        $tele['connected_stations'] = count($staMap);
        if ($maxConnSec !== null) {
            $tele['link_uptime_seconds'] = $maxConnSec;
        }
    }

    // Ethernet / LAN Traffic (RFC-1213 IF-MIB: locate eth0 or interface index 2)
    $ethIndex = '2';
    $ifDescrRows = ngwUbntRouterSnmpWalk($API, $ip, $community, '1.3.6.1.2.1.2.2.1.2', $snmpVer);
    if (!empty($ifDescrRows)) {
        foreach ($ifDescrRows as $ifRow) {
            $nameLow = strtolower(trim((string)$ifRow['value']));
            if ($nameLow === 'eth0' || strpos($nameLow, 'eth') === 0) {
                $candIdx = ngwUbntExtractOidSuffix($ifRow['oid'], '1.3.6.1.2.1.2.2.1.2');
                if (is_numeric($candIdx) && (int)$candIdx > 0) {
                    $ethIndex = (string)((int)$candIdx);
                    break;
                }
            }
        }
    }
    $ifSpeed = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.2.2.1.5.' . $ethIndex, $snmpVer);
    if ($ifSpeed !== null && is_numeric($ifSpeed['value'])) {
        $sp = (float)$ifSpeed['value'];
        if ($sp >= 1000000.0) {
            $tele['lan_speed_mbps'] = (int)round($sp / 1000000.0);
        } elseif ($sp > 0) {
            $tele['lan_speed_mbps'] = (int)round($sp);
        }
    }
    $ifInOct = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.2.2.1.10.' . $ethIndex, $snmpVer);
    if ($ifInOct !== null && is_numeric($ifInOct['value'])) {
        $tele['rx_bytes'] = max(0, (int)$ifInOct['value']);
    }
    $ifOutOct = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.2.2.1.16.' . $ethIndex, $snmpVer);
    if ($ifOutOct !== null && is_numeric($ifOutOct['value'])) {
        $tele['tx_bytes'] = max(0, (int)$ifOutOct['value']);
    }
    $ifInErr = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.2.2.1.14.' . $ethIndex, $snmpVer);
    $ifOutErr = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.2.2.1.20.' . $ethIndex, $snmpVer);
    if ($ifInErr !== null || $ifOutErr !== null) {
        $inE = ($ifInErr !== null && is_numeric($ifInErr['value'])) ? max(0, (int)$ifInErr['value']) : 0;
        $outE = ($ifOutErr !== null && is_numeric($ifOutErr['value'])) ? max(0, (int)$ifOutErr['value']) : 0;
        $tele['lan_errors'] = $inE + $outE;
    }

    // System Resources (Frogfoot / HOST-RESOURCES — never invent if null)
    $cpuHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.10002.1.1.1.4.2.1.3.1', $snmpVer);
    if ($cpuHit === null) {
        $cpuHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.25.3.3.1.2.1', $snmpVer);
    }
    if ($cpuHit !== null && is_numeric($cpuHit['value'])) {
        $cpuv = (int)round((float)$cpuHit['value']);
        if ($cpuv >= 0 && $cpuv <= 100) {
            $tele['cpu_percent'] = $cpuv;
        }
    }

    $memTotalHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.10002.1.1.1.1.1.0', $snmpVer);
    $memFreeHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.10002.1.1.1.1.2.0', $snmpVer);
    if ($memTotalHit !== null && $memFreeHit !== null && is_numeric($memTotalHit['value']) && is_numeric($memFreeHit['value'])) {
        $mt = (float)$memTotalHit['value'];
        $mf = (float)$memFreeHit['value'];
        if ($mt > 0 && $mf >= 0 && $mf <= $mt) {
            $tele['memory_percent'] = (int)round((($mt - $mf) / $mt) * 100.0);
        }
    }

    return $tele;
}

/**
 * Shared collector loop over a set of device rows using an already-connected RouterosAPI.
 * Strict separation: AP runs ping ONLY; Radio Link runs ping + targeted SNMPv1/v2c.
 */
function ngwUbntExecuteCollectionPass($store, $API, array $targets, array $settings, $fallbackCommunity = '115511', $pingCount = '3') {
    $now = time();
    $neighborMap = array();
    $arpMap = array();
    $hasRadioTargets = false;
    foreach ($targets as $t) {
        if (ngwUbntNormalizeCategory(isset($t['category']) ? $t['category'] : 'radio_link') === 'radio_link') {
            $hasRadioTargets = true;
            break;
        }
    }
    if ($hasRadioTargets) {
        $neighborMap = ngwUbntFetchNeighborMap($API);
        $arpMap = ngwUbntFetchArpMap($API);
    }

    $results = array();
    foreach ($targets as $devRow) {
        $ip = trim((string)$devRow['ip_address']);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            continue;
        }
        $cat = ngwUbntNormalizeCategory(isset($devRow['category']) ? $devRow['category'] : 'radio_link');

        $rawReply = $API->comm('/ping', array(
            'address' => $ip,
            'count' => (string)$pingCount,
            'interval' => '150ms',
        ));
        $parsed = ngwUbntParseMikrotikPing($rawReply);

        $telemetry = null;
        if ($cat === 'radio_link' && !empty($parsed['reachable'])) {
            $telemetry = ngwUbntCollectRadioTelemetry($API, $devRow, $neighborMap, $arpMap, $fallbackCommunity);
        }

        $res = ngwUbntApplyPingResult(
            $store,
            $devRow,
            $parsed,
            $now,
            $settings['poll_interval_seconds'],
            $settings['failure_threshold'],
            $telemetry
        );
        if ($res !== null) {
            $results[] = $res;
        }
    }
    return $results;
}

$routerId = ngwUbntNormalizeRouterId($session);

try {
    $store = ngwUbntGetStore();
} catch (Exception $e) {
    ngwUbntJson(array('ok' => false, 'error' => 'Storage initialization failed: ' . $e->getMessage()), 500);
}

// 1. LIST DEVICES (Saved state only — zero RouterOS API traffic)
if ($action === 'list') {
    $listData = ngwUbntListDevices($store, $routerId);
    ngwUbntJson(array(
        'ok' => true,
        'router_id' => $routerId,
        'router_label' => (!empty($hotspotname) ? $hotspotname : $session),
        'devices' => $listData['devices'],
        'summary' => $listData['summary'],
        'settings' => $listData['settings'],
        'server_time' => $listData['server_time'],
    ));
}

// 2. DEVICE DETAILS + HISTORY
if ($action === 'details') {
    $deviceId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($deviceId <= 0) {
        ngwUbntJson(array('ok' => false, 'error' => 'Invalid device ID.'), 400);
    }
    $row = ngwUbntGetDeviceById($store, $routerId, $deviceId);
    if (!$row) {
        ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
    }
    $settings = ngwUbntGetRouterSettings($store, $routerId);
    $device = ngwUbntEnrichDeviceRow($row, $settings['poll_interval_seconds'], $settings['failure_threshold'], time());
    $events = ngwUbntGetDeviceEvents($store, $routerId, $deviceId, 100);
    ngwUbntJson(array(
        'ok' => true,
        'device' => $device,
        'events' => $events,
        'settings' => $settings,
        'server_time' => time(),
    ));
}

// 3. ADD DEVICE
if ($action === 'add') {
    $category = isset($_POST['category']) ? $_POST['category'] : 'radio_link';
    $scriptCfg = ngwUbntGetScriptConfig($store, $routerId, true);
    $defaultComm = !empty($scriptCfg['common_snmp_community']) ? $scriptCfg['common_snmp_community'] : '115511';
    $submittedComm = isset($_POST['snmp_community']) ? trim((string)$_POST['snmp_community']) : '';

    $v = ngwUbntValidateDeviceInput(
        isset($_POST['name']) ? $_POST['name'] : '',
        isset($_POST['ip_address']) ? $_POST['ip_address'] : '',
        isset($_POST['description']) ? $_POST['description'] : '',
        isset($_POST['web_scheme']) ? $_POST['web_scheme'] : 'http',
        isset($_POST['web_port']) ? $_POST['web_port'] : 80,
        $submittedComm !== '' ? $submittedComm : $defaultComm,
        $category,
        isset($_POST['snmp_version']) ? $_POST['snmp_version'] : (isset($scriptCfg['snmp_version']) ? $scriptCfg['snmp_version'] : '1'),
        isset($_POST['manual_model']) ? $_POST['manual_model'] : ''
    );
    if (!$v['ok']) {
        ngwUbntJson(array('ok' => false, 'error' => $v['error']), 422);
    }

    if (ngwUbntHasDuplicateIp($store, $routerId, $v['ip_address'], 0)) {
        ngwUbntJson(array('ok' => false, 'error' => 'A device with IP ' . $v['ip_address'] . ' already exists on this router.'), 409);
    }

    $newId = ngwUbntAddDevice($store, $routerId, $v);
    if ($newId <= 0) {
        ngwUbntJson(array('ok' => false, 'error' => 'A device with IP ' . $v['ip_address'] . ' already exists on this router.'), 409);
    }

    $listData = ngwUbntListDevices($store, $routerId);
    ngwUbntJson(array(
        'ok' => true,
        'created_id' => $newId,
        'devices' => $listData['devices'],
        'summary' => $listData['summary'],
        'settings' => $listData['settings'],
        'server_time' => $listData['server_time'],
    ));
}

// 4. EDIT DEVICE
if ($action === 'edit') {
    $deviceId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($deviceId <= 0) {
        ngwUbntJson(array('ok' => false, 'error' => 'Invalid device ID.'), 400);
    }
    $existing = ngwUbntGetDeviceById($store, $routerId, $deviceId);
    if (!$existing) {
        ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
    }

    // Preserve existing secret SNMP community if user left the password/community field blank during edit
    $submittedComm = isset($_POST['snmp_community']) ? trim((string)$_POST['snmp_community']) : '';
    $effectiveComm = ($submittedComm !== '')
        ? $submittedComm
        : (isset($existing['snmp_community']) && $existing['snmp_community'] !== '' ? (string)$existing['snmp_community'] : '115511');

    $v = ngwUbntValidateDeviceInput(
        isset($_POST['name']) ? $_POST['name'] : '',
        isset($_POST['ip_address']) ? $_POST['ip_address'] : '',
        isset($_POST['description']) ? $_POST['description'] : '',
        isset($_POST['web_scheme']) ? $_POST['web_scheme'] : $existing['web_scheme'],
        isset($_POST['web_port']) ? $_POST['web_port'] : $existing['web_port'],
        $effectiveComm,
        isset($_POST['category']) ? $_POST['category'] : (isset($existing['category']) ? $existing['category'] : 'radio_link'),
        isset($_POST['snmp_version']) ? $_POST['snmp_version'] : (isset($existing['snmp_version']) ? $existing['snmp_version'] : '1'),
        isset($_POST['manual_model']) ? $_POST['manual_model'] : (isset($existing['manual_model']) ? $existing['manual_model'] : '')
    );
    if (!$v['ok']) {
        ngwUbntJson(array('ok' => false, 'error' => $v['error']), 422);
    }

    if (ngwUbntHasDuplicateIp($store, $routerId, $v['ip_address'], $deviceId)) {
        ngwUbntJson(array('ok' => false, 'error' => 'Another device on this router already uses IP ' . $v['ip_address'] . '.'), 409);
    }

    $ipChanged = ($existing['ip_address'] !== $v['ip_address']);
    ngwUbntUpdateDevice($store, $routerId, $deviceId, $v, $ipChanged);

    $listData = ngwUbntListDevices($store, $routerId);
    ngwUbntJson(array(
        'ok' => true,
        'devices' => $listData['devices'],
        'summary' => $listData['summary'],
        'settings' => $listData['settings'],
        'server_time' => $listData['server_time'],
    ));
}

// 5. DELETE DEVICE
if ($action === 'delete') {
    $deviceId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($deviceId <= 0) {
        ngwUbntJson(array('ok' => false, 'error' => 'Invalid device ID.'), 400);
    }
    ngwUbntDeleteDevice($store, $routerId, $deviceId);
    $listData = ngwUbntListDevices($store, $routerId);
    ngwUbntJson(array(
        'ok' => true,
        'devices' => $listData['devices'],
        'summary' => $listData['summary'],
        'settings' => $listData['settings'],
        'server_time' => $listData['server_time'],
    ));
}

// 6. ENABLE / DISABLE MONITORING FOR A DEVICE
if ($action === 'toggle') {
    $deviceId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($deviceId <= 0) {
        ngwUbntJson(array('ok' => false, 'error' => 'Invalid device ID.'), 400);
    }
    $existing = ngwUbntGetDeviceById($store, $routerId, $deviceId);
    if (!$existing) {
        ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
    }
    $nextEnabled = ((int)$existing['is_enabled']) === 1 ? 0 : 1;
    $nextStatus = $nextEnabled === 1 ? 'unknown' : 'disabled';
    $now = time();

    ngwUbntToggleDevice($store, $routerId, $deviceId, $nextEnabled, $nextStatus, $now);

    $listData = ngwUbntListDevices($store, $routerId);
    ngwUbntJson(array(
        'ok' => true,
        'devices' => $listData['devices'],
        'summary' => $listData['summary'],
        'settings' => $listData['settings'],
        'server_time' => $listData['server_time'],
    ));
}

// 7. SAVE PER-ROUTER ON-DEMAND SETTINGS
if ($action === 'save_settings') {
    $interval = isset($_POST['poll_interval_seconds']) ? (int)$_POST['poll_interval_seconds'] : 30;
    $threshold = isset($_POST['failure_threshold']) ? (int)$_POST['failure_threshold'] : 1;
    $settings = ngwUbntSaveRouterSettings($store, $routerId, $interval, $threshold);
    ngwUbntJson(array(
        'ok' => true,
        'settings' => $settings,
    ));
}

// 8. CENTRAL SCRIPT MANAGER ENDPOINTS (Zero /system/scheduler)
if ($action === 'script_get') {
    $cfg = ngwUbntGetScriptConfig($store, $routerId, false);
    $listData = ngwUbntListDevices($store, $routerId);
    $registeredRadioIps = array();
    foreach ($listData['devices'] as $d) {
        if ($d['category'] === 'radio_link') {
            $registeredRadioIps[] = array('ip' => $d['ip_address'], 'label' => $d['name'], 'enabled' => $d['is_enabled']);
        }
    }
    ngwUbntJson(array(
        'ok' => true,
        'router_id' => $routerId,
        'router_label' => (!empty($hotspotname) ? $hotspotname : $session),
        'script_config' => $cfg,
        'registered_radio_ips' => $registeredRadioIps,
    ));
}

if ($action === 'script_save' || $action === 'script_generate') {
    $rawIpsJson = isset($_POST['manual_ips_json']) ? (string)$_POST['manual_ips_json'] : '[]';
    $decodedIps = @json_decode($rawIpsJson, true);
    if (!is_array($decodedIps)) {
        ngwUbntJson(array('ok' => false, 'error' => 'Invalid IP list format.'), 422);
    }

    // Validate explicit IPs so user sees clear error if any typed IP was invalid
    $validatedIps = array();
    foreach ($decodedIps as $item) {
        $ip = is_array($item) && isset($item['ip']) ? trim((string)$item['ip']) : trim((string)$item);
        if ($ip === '') continue;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            ngwUbntJson(array('ok' => false, 'error' => 'Invalid IPv4 address in list: ' . $ip), 422);
        }
        $validatedIps[] = array(
            'ip' => $ip,
            'label' => is_array($item) && isset($item['label']) ? (string)$item['label'] : '',
            'enabled' => is_array($item) && array_key_exists('enabled', $item) ? !empty($item['enabled']) : true,
        );
    }

    $patch = array(
        'manual_ips' => $validatedIps,
        'snmp_version' => isset($_POST['snmp_version']) ? $_POST['snmp_version'] : '1',
    );
    if (isset($_POST['common_snmp_community']) && trim((string)$_POST['common_snmp_community']) !== '') {
        $patch['common_snmp_community'] = trim((string)$_POST['common_snmp_community']);
    }
    if (isset($_POST['script_name']) && trim((string)$_POST['script_name']) !== '') {
        $patch['script_name'] = trim((string)$_POST['script_name']);
    }
    if ($action === 'script_generate') {
        $patch['last_generated_at'] = time();
        $patch['last_status'] = 'generated';
        $patch['last_message'] = 'Centralized on-demand RouterOS script generated for ' . count($validatedIps) . ' IP(s). Ready to install.';
    }
    $savedCfg = ngwUbntSaveScriptConfig($store, $routerId, $patch);
    ngwUbntJson(array(
        'ok' => true,
        'script_config' => $savedCfg,
    ));
}

if (in_array($action, array('script_install', 'script_update', 'script_remove'), true)) {
    // Save any pending IP list / community / version updates before installing/updating
    if ($action !== 'script_remove' && isset($_POST['manual_ips_json'])) {
        $decodedIps = @json_decode((string)$_POST['manual_ips_json'], true);
        if (is_array($decodedIps)) {
            $validatedIps = array();
            foreach ($decodedIps as $item) {
                $ip = is_array($item) && isset($item['ip']) ? trim((string)$item['ip']) : trim((string)$item);
                if ($ip === '') continue;
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                    ngwUbntJson(array('ok' => false, 'error' => 'Invalid IPv4 address in list: ' . $ip), 422);
                }
                $validatedIps[] = array(
                    'ip' => $ip,
                    'label' => is_array($item) && isset($item['label']) ? (string)$item['label'] : '',
                    'enabled' => is_array($item) && array_key_exists('enabled', $item) ? !empty($item['enabled']) : true,
                );
            }
            $prePatch = array(
                'manual_ips' => $validatedIps,
                'snmp_version' => isset($_POST['snmp_version']) ? $_POST['snmp_version'] : '1',
            );
            if (isset($_POST['common_snmp_community']) && trim((string)$_POST['common_snmp_community']) !== '') {
                $prePatch['common_snmp_community'] = trim((string)$_POST['common_snmp_community']);
            }
            ngwUbntSaveScriptConfig($store, $routerId, $prePatch);
        }
    }

    $cfgSecret = ngwUbntGetScriptConfig($store, $routerId, true);
    $scriptName = $cfgSecret['script_name'];

    $conn = ngwUbntConnectRouter($session, $iphost, $userhost, $passwdhost, 4);
    if (!$conn['ok']) {
        $err = $conn['error'];
        $saved = ngwUbntSaveScriptConfig($store, $routerId, array(
            'last_status' => 'error',
            'last_message' => $err,
        ));
        ngwUbntJson(array(
            'ok' => false,
            'router_connected' => false,
            'error' => $err,
            'script_config' => $saved,
        ), 502);
    }
    $API = $conn['api'];
    $now = time();

    try {
        $existingScripts = $API->comm('/system/script/print', array('?name' => $scriptName));
        if ($action === 'script_remove') {
            $removed = 0;
            if (is_array($existingScripts)) {
                foreach ($existingScripts as $sc) {
                    if (is_array($sc) && !empty($sc['.id'])) {
                        $API->comm('/system/script/remove', array('.id' => $sc['.id']));
                        $removed++;
                    }
                }
            }
            $API->disconnect();
            $saved = ngwUbntSaveScriptConfig($store, $routerId, array(
                'installed' => false,
                'last_status' => 'removed',
                'last_message' => $removed > 0
                    ? ('Removed script "' . $scriptName . '" from MikroTik router.')
                    : ('Script "' . $scriptName . '" was not present on router (marked removed).'),
            ));
            ngwUbntJson(array('ok' => true, 'router_connected' => true, 'script_config' => $saved));
        }

        // Install or Update ONLY under /system/script (NEVER create /system/scheduler)
        if (empty($cfgSecret['manual_ips'])) {
            $API->disconnect();
            ngwUbntJson(array('ok' => false, 'error' => 'Please add at least one Radio IP address before installing the script.'), 422);
        }
        $sourceCode = ngwUbntBuildRouterOsScript($cfgSecret, false);
        $comment = 'NextGan WiFi Radio Link Collector (On-Demand Only — No Scheduler)';

        $matchingIds = array();
        if (is_array($existingScripts)) {
            foreach ($existingScripts as $sc) {
                if (!is_array($sc) || empty($sc['.id'])) continue;
                if (isset($sc['name']) && (string)$sc['name'] !== $scriptName) continue;
                $matchingIds[] = (string)$sc['.id'];
            }
        }

        $targetScriptId = '';
        if (!empty($matchingIds)) {
            $targetScriptId = $matchingIds[0];
            $API->comm('/system/script/set', array(
                '.id' => $targetScriptId,
                'source' => $sourceCode,
                'comment' => $comment,
            ));
            // Remove any accidental duplicates with the same script name
            for ($di = 1; $di < count($matchingIds); $di++) {
                $API->comm('/system/script/remove', array('.id' => $matchingIds[$di]));
            }
            $statusLabel = 'updated';
            $msgLabel = 'Updated & ran "' . $scriptName . '" on MikroTik (/system/script only, no duplicate, no scheduler).';
        } else {
            $addRes = $API->comm('/system/script/add', array(
                'name' => $scriptName,
                'source' => $sourceCode,
                'comment' => $comment,
                'dont-require-permissions' => 'no',
            ));
            if (is_array($addRes) && isset($addRes[0]['ret'])) {
                $targetScriptId = (string)$addRes[0]['ret'];
            } else {
                $addedRows = $API->comm('/system/script/print', array('?name' => $scriptName));
                if (is_array($addedRows) && isset($addedRows[0]['.id'])) {
                    $targetScriptId = (string)$addedRows[0]['.id'];
                }
            }
            $statusLabel = 'installed';
            $msgLabel = 'Installed & ran "' . $scriptName . '" on MikroTik (/system/script only, no scheduler).';
        }

        // Immediately execute the installed/updated script on MikroTik (on-demand run)
        if ($targetScriptId !== '') {
            $API->comm('/system/script/run', array('.id' => $targetScriptId));
        }

        // Also run an immediate collection pass for enabled Radio Links if no other check holds the lock
        $settings = ngwUbntGetRouterSettings($store, $routerId);
        $fallbackComm = !empty($cfgSecret['common_snmp_community']) ? $cfgSecret['common_snmp_community'] : '115511';
        $enabledTargets = ngwUbntListEnabledDevices($store, $routerId);
        $manualSet = array();
        foreach ($cfgSecret['manual_ips'] as $mEntry) {
            if (!empty($mEntry['enabled']) && !empty($mEntry['ip'])) {
                $manualSet[$mEntry['ip']] = true;
            }
        }
        $syncTargets = array();
        foreach ($enabledTargets as $t) {
            if (isset($manualSet[$t['ip_address']]) || $t['category'] === 'radio_link') {
                $syncTargets[] = $t;
            }
        }
        $lockFp = ngwUbntAcquireExecutionLock($routerId);
        $syncedCount = 0;
        if ($lockFp !== false) {
            if (!empty($syncTargets)) {
                ngwUbntExecuteCollectionPass($store, $API, $syncTargets, $settings, $fallbackComm, '2');
                $syncedCount = count($syncTargets);
            }
            ngwUbntReleaseExecutionLock($lockFp);
        }

        $API->disconnect();

        $saved = ngwUbntSaveScriptConfig($store, $routerId, array(
            'installed' => true,
            'last_generated_at' => $cfgSecret['last_generated_at'] ?: $now,
            'last_installed_at' => $now,
            'last_synced_at' => $now,
            'last_status' => $statusLabel,
            'last_message' => $msgLabel . ($syncedCount > 0 ? (' Synced ' . $syncedCount . ' radio(s).') : ''),
        ));
        $listData = ngwUbntListDevices($store, $routerId, $settings);
        ngwUbntJson(array(
            'ok' => true,
            'router_connected' => true,
            'script_config' => $saved,
            'devices' => $listData['devices'],
            'summary' => $listData['summary'],
            'settings' => $listData['settings'],
            'server_time' => $listData['server_time'],
        ));
    } catch (Exception $e) {
        $API->disconnect();
        ngwUbntJson(array('ok' => false, 'error' => 'RouterOS script operation failed: ' . $e->getMessage()), 500);
    }
}

// 9. ON-DEMAND COLLECTION: REFRESH / POLL / PING_ONE / SCRIPT_SYNC
if (in_array($action, array('poll', 'refresh', 'ping_one', 'script_sync'), true)) {
    $lockFp = ngwUbntAcquireExecutionLock($routerId);
    if ($lockFp === false) {
        ngwUbntJson(array(
            'ok' => false,
            'busy' => true,
            'error' => 'An on-demand monitoring check is already running on this router. Please wait.',
        ), 409);
    }

    $tStart = microtime(true);
    $settings = ngwUbntGetRouterSettings($store, $routerId);
    $scriptCfg = ngwUbntGetScriptConfig($store, $routerId, true);
    $fallbackComm = !empty($scriptCfg['common_snmp_community']) ? $scriptCfg['common_snmp_community'] : '115511';
    $singleId = ($action === 'ping_one') ? (isset($_POST['id']) ? (int)$_POST['id'] : 0) : 0;

    if ($action === 'ping_one') {
        if ($singleId <= 0) {
            ngwUbntReleaseExecutionLock($lockFp);
            ngwUbntJson(array('ok' => false, 'error' => 'Invalid device ID.'), 400);
        }
        $targetRow = ngwUbntGetDeviceById($store, $routerId, $singleId);
        if (!$targetRow) {
            ngwUbntReleaseExecutionLock($lockFp);
            ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
        }
        if ((int)$targetRow['is_enabled'] !== 1) {
            ngwUbntReleaseExecutionLock($lockFp);
            ngwUbntJson(array('ok' => false, 'error' => 'Monitoring is disabled for this device. Enable it first.'), 422);
        }
        $targets = array($targetRow);
    } else {
        $targets = ngwUbntListEnabledDevices($store, $routerId);
    }

    if (empty($targets) && $action !== 'script_sync') {
        ngwUbntReleaseExecutionLock($lockFp);
        $listData = ngwUbntListDevices($store, $routerId, $settings);
        ngwUbntJson(array(
            'ok' => true,
            'router_connected' => true,
            'router_error' => '',
            'polled_count' => 0,
            'elapsed_ms' => (int)round((microtime(true) - $tStart) * 1000),
            'devices' => $listData['devices'],
            'summary' => $listData['summary'],
            'settings' => $listData['settings'],
            'server_time' => $listData['server_time'],
        ));
    }

    @set_time_limit(max(25, min(120, count($targets) * 6 + 20)));
    $conn = ngwUbntConnectRouter($session, $iphost, $userhost, $passwdhost, 3);
    if (!$conn['ok']) {
        $errMsg = $conn['error'];
        if ($action === 'script_sync') {
            ngwUbntSaveScriptConfig($store, $routerId, array(
                'last_status' => 'error',
                'last_message' => $errMsg,
            ));
        }
        ngwUbntReleaseExecutionLock($lockFp);
        $listData = ngwUbntListDevices($store, $routerId, $settings);
        ngwUbntJson(array(
            'ok' => true,
            'router_connected' => false,
            'router_error' => $errMsg,
            'devices' => $listData['devices'],
            'summary' => $listData['summary'],
            'settings' => $listData['settings'],
            'script_config' => ngwUbntGetScriptConfig($store, $routerId, false),
            'server_time' => $listData['server_time'],
        ));
    }

    $API = $conn['api'];
    $pingCount = ($action === 'ping_one') ? '3' : '2';
    $updatedResults = array();

    try {
        // If script_sync and script is installed on MikroTik, execute on-demand /system/script/run first (zero scheduler)
        if ($action === 'script_sync') {
            $scriptName = $scriptCfg['script_name'];
            $scRows = $API->comm('/system/script/print', array('?name' => $scriptName));
            if (is_array($scRows)) {
                foreach ($scRows as $sc) {
                    if (is_array($sc) && !empty($sc['.id'])) {
                        $API->comm('/system/script/run', array('.id' => $sc['.id']));
                        break;
                    }
                }
            }
            // If manual_ips contains IPs registered in ubnt_devices (or all enabled radio links), collect their live snapshot
            $manualSet = array();
            foreach ($scriptCfg['manual_ips'] as $mEntry) {
                if (!empty($mEntry['enabled']) && !empty($mEntry['ip'])) {
                    $manualSet[$mEntry['ip']] = true;
                }
            }
            if (!empty($manualSet)) {
                $filtered = array();
                foreach ($targets as $t) {
                    if (isset($manualSet[$t['ip_address']]) || $t['category'] === 'radio_link') {
                        $filtered[] = $t;
                    }
                }
                if (!empty($filtered)) {
                    $targets = $filtered;
                }
            }
        }

        if (!empty($targets)) {
            $updatedResults = ngwUbntExecuteCollectionPass($store, $API, $targets, $settings, $fallbackComm, $pingCount);
        }
    } catch (Exception $e) {
        $API->disconnect();
        ngwUbntReleaseExecutionLock($lockFp);
        $listData = ngwUbntListDevices($store, $routerId, $settings);
        ngwUbntJson(array(
            'ok' => true,
            'router_connected' => false,
            'router_error' => 'Router API error during check: ' . $e->getMessage(),
            'devices' => $listData['devices'],
            'summary' => $listData['summary'],
            'settings' => $listData['settings'],
            'server_time' => $listData['server_time'],
        ));
    }

    $API->disconnect();

    $updatedScriptCfg = null;
    if ($action === 'script_sync') {
        $syncCount = count($targets);
        $updatedScriptCfg = ngwUbntSaveScriptConfig($store, $routerId, array(
            'last_synced_at' => time(),
            'last_status' => 'synced',
            'last_message' => 'On-demand sync completed for ' . $syncCount . ' device(s) in ' . (int)round((microtime(true) - $tStart) * 1000) . ' ms.',
        ));
    }

    ngwUbntReleaseExecutionLock($lockFp);

    $listData = ngwUbntListDevices($store, $routerId, $settings);
    $resp = array(
        'ok' => true,
        'router_connected' => true,
        'router_error' => '',
        'polled_count' => count($targets),
        'elapsed_ms' => (int)round((microtime(true) - $tStart) * 1000),
        'devices' => $listData['devices'],
        'summary' => $listData['summary'],
        'settings' => $listData['settings'],
        'server_time' => $listData['server_time'],
    );
    if ($updatedScriptCfg !== null) {
        $resp['script_config'] = $updatedScriptCfg;
    }
    if ($action === 'ping_one' && !empty($updatedResults)) {
        $resp['device'] = $updatedResults[0];
        $resp['events'] = ngwUbntGetDeviceEvents($store, $routerId, $singleId, 100);
    }
    ngwUbntJson($resp);
}

ngwUbntJson(array('ok' => false, 'error' => 'Unknown action.'), 400);
