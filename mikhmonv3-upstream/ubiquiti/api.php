<?php
/*
 * NextGan WiFi Solution — Ubiquiti Device Management / Radio Link Monitoring API
 * Strictly reuses the opened MikroTik RouterOS API connection; never pings or queries from VPS.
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
    ngwUbntJson(array('ok' => false, 'error' => 'Unauthorized or missing router session.'), 403);
}

$action = isset($_REQUEST['action']) ? trim((string)$_REQUEST['action']) : 'list';
$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string)$_SERVER['REQUEST_METHOD']) : 'GET';

$isReadAction = in_array($action, array('list', 'details'), true);
if (!hasResellerPermission('view_ubiquiti_devices') && !hasResellerPermission('manage_ubiquiti_devices')) {
    ngwUbntJson(array('ok' => false, 'error' => 'You do not have permission to access Ubiquiti Device Management.'), 403);
}
if (!$isReadAction && in_array($action, array('add', 'edit', 'delete', 'toggle', 'save_settings'), true)) {
    if (!hasResellerPermission('manage_ubiquiti_devices')) {
        ngwUbntJson(array('ok' => false, 'error' => 'You do not have permission to modify Ubiquiti devices.'), 403);
    }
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

// Verify this router actually exists in existing router config (never alter config.php)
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

// Release PHP session file lock before any storage or RouterOS API I/O so navigation never blocks.
session_write_close();

require_once __DIR__ . '/db.php';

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
            if ($low === 'no-such-object' || $low === 'no-such-instance' || $low === 'no such object' || $low === 'no such instance') {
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
 * Helper: Run MikroTik RouterOS `/tool/snmp-walk` for Ubiquiti station table OIDs.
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
        if ($val === '') {
            continue;
        }
        $out[] = array(
            'oid' => isset($row['oid']) ? (string)$row['oid'] : '',
            'value' => $val,
            'type' => isset($row['type']) ? (string)$row['type'] : '',
        );
    }
    return $out;
}

/**
 * Fetch Layer-2 Ubiquiti Neighbor Discovery entries from the MikroTik router once per poll cycle.
 */
function ngwUbntFetchNeighborMap($API) {
    $map = array();
    $rows = $API->comm('/ip/neighbor/print');
    if (!is_array($rows) || isset($rows['!trap']) || isset($rows['!fatal'])) {
        return $map;
    }
    foreach ($rows as $r) {
        if (!is_array($r)) {
            continue;
        }
        $addr = '';
        if (!empty($r['address4']) && filter_var($r['address4'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $addr = trim((string)$r['address4']);
        } elseif (!empty($r['address']) && filter_var($r['address'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $addr = trim((string)$r['address']);
        }
        if ($addr === '') {
            continue;
        }
        $map[$addr] = $r;
    }
    return $map;
}

/**
 * Collect Ubiquiti radio telemetry (Power-On Uptime, AP<->Station Connection Time, Model, Firmware,
 * Radio Mode, Signal) strictly through the already-open MikroTik RouterOS API connection.
 */
function ngwUbntCollectTelemetryViaRouter($API, array $devRow, array $neighborMap, $now, $forceSnmp = false) {
    $ip = trim((string)$devRow['ip_address']);
    $community = isset($devRow['snmp_community']) && trim((string)$devRow['snmp_community']) !== ''
        ? ngwUbntSanitizeSnmpCommunity($devRow['snmp_community'])
        : 'public';

    $tele = array(
        'attempted' => false,
        'source' => '',
        'device_model' => '',
        'firmware_version' => '',
        'device_uptime_seconds' => null,
        'link_uptime_seconds' => null,
        'radio_mode' => '',
        'signal_dbm' => null,
        'connected_stations' => null,
    );

    // 1. Always merge zero-cost L2 Neighbor Discovery data if router sees this Ubiquiti IP directly
    if (isset($neighborMap[$ip])) {
        $nb = $neighborMap[$ip];
        if (!empty($nb['board'])) {
            $tele['device_model'] = ngwUbntCleanModelString($nb['board']);
        } elseif (!empty($nb['platform'])) {
            $tele['device_model'] = ngwUbntCleanModelString($nb['platform']);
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

    // 2. Decide whether to query Ubiquiti airOS SNMPv1 via MikroTik `/tool/snmp-get`
    $lastAttempt = (isset($devRow['telemetry_attempt_at']) && is_numeric($devRow['telemetry_attempt_at'])) ? (int)$devRow['telemetry_attempt_at'] : 0;
    $lastSuccess = (isset($devRow['telemetry_updated_at']) && is_numeric($devRow['telemetry_updated_at'])) ? (int)$devRow['telemetry_updated_at'] : 0;
    $hadSnmpBefore = (isset($devRow['telemetry_source']) && strpos((string)$devRow['telemetry_source'], 'snmp') !== false);

    $shouldQuerySnmp = $forceSnmp
        || ($lastAttempt <= 0)
        || ($hadSnmpBefore && ($now - $lastSuccess) >= 25)
        || (!$hadSnmpBefore && ($now - $lastAttempt) >= 300);

    if (!$shouldQuerySnmp) {
        return $tele;
    }

    $tele['attempted'] = true;

    // Probe sysUpTime.0 first (SNMPv1 is Ubiquiti airOS standard; quick check avoids wasting time when SNMP is disabled)
    $snmpVer = '1';
    $sysUp = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.1.3.0', '1');
    if ($sysUp === null) {
        // Fallback to SNMPv2c once in case the device runs airOS/LTU/UniFi configured for v2c
        $sysUp = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.1.3.0', '2c');
        if ($sysUp !== null) {
            $snmpVer = '2c';
        }
    }

    if ($sysUp === null) {
        return $tele;
    }

    $tele['source'] = ($tele['source'] === 'neighbor') ? 'snmp+neighbor' : 'snmp';
    $parsedUp = ngwUbntParseDurationToSeconds($sysUp['value'], $sysUp['type']);
    if ($parsedUp !== null) {
        $tele['device_uptime_seconds'] = $parsedUp;
    }

    // Device Model: IEEE802dot11-MIB dot11manufacturerProductName.5 (airOS 6/8), fallback UBNT MIB
    $needStaticInfo = $forceSnmp || empty($devRow['device_model']) || empty($devRow['firmware_version']);
    if ($needStaticInfo) {
        $modelHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.2.840.10036.3.1.2.1.3.5', $snmpVer);
        if ($modelHit === null) {
            $modelHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.2.1', $snmpVer);
        }
        if ($modelHit !== null && $modelHit['value'] !== '') {
            $tele['device_model'] = ngwUbntCleanModelString($modelHit['value']);
        }

        // Firmware Version: dot11manufacturerProductVersion.5 (airOS 6/8), fallback sysDescr.0
        $fwHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.2.840.10036.3.1.2.1.4.5', $snmpVer);
        if ($fwHit === null) {
            $fwHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.2.1.1.1.0', $snmpVer);
        }
        if ($fwHit !== null && $fwHit['value'] !== '') {
            $tele['firmware_version'] = ngwUbntCleanFirmwareString($fwHit['value']);
        }
    }

    // AP <-> Station Connection Time: UBNT-AirMAX-MIB ubntStaConnTime table (1.3.6.1.4.1.41112.1.4.7.1.15)
    $staConnRows = ngwUbntRouterSnmpWalk($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.7.1.15', $snmpVer);
    if (!empty($staConnRows)) {
        $maxConnSec = null;
        $validLinks = 0;
        foreach ($staConnRows as $sRow) {
            $sec = ngwUbntParseDurationToSeconds($sRow['value'], $sRow['type']);
            if ($sec !== null) {
                $validLinks++;
                if ($maxConnSec === null || $sec > $maxConnSec) {
                    $maxConnSec = $sec;
                }
            }
        }
        if ($maxConnSec !== null) {
            $tele['link_uptime_seconds'] = $maxConnSec;
        }
        if ($validLinks > 0) {
            $tele['connected_stations'] = $validLinks;
        }
    }

    // Optional Radio Mode (1=Station, 2=AP, 3=AP-Repeater) & Signal dBm
    $modeHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.1.1.2.1', $snmpVer);
    if ($modeHit !== null) {
        $mc = trim((string)$modeHit['value']);
        if ($mc === '1' || stripos($mc, 'sta') !== false) {
            $tele['radio_mode'] = 'Station';
        } elseif ($mc === '2' || stripos($mc, 'ap') !== false) {
            $tele['radio_mode'] = 'Access Point';
        } elseif ($mc === '3') {
            $tele['radio_mode'] = 'AP-Repeater';
        }
    }

    $sigHit = ngwUbntRouterSnmpGet($API, $ip, $community, '1.3.6.1.4.1.41112.1.4.5.1.5.1', $snmpVer);
    if ($sigHit !== null && is_numeric($sigHit['value'])) {
        $sigVal = (int)$sigHit['value'];
        if ($sigVal < 0 && $sigVal > -120) {
            $tele['signal_dbm'] = $sigVal;
        }
    }

    return $tele;
}

$routerId = ngwUbntNormalizeRouterId($session);

try {
    $store = ngwUbntGetStore();
} catch (Exception $e) {
    ngwUbntJson(array('ok' => false, 'error' => 'Storage initialization failed: ' . $e->getMessage()), 500);
}

// 1. LIST DEVICES (Local storage only — zero RouterOS API call required just to render saved list)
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

// 2. DEVICE DETAILS + CONNECTION HISTORY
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
    $v = ngwUbntValidateDeviceInput(
        isset($_POST['name']) ? $_POST['name'] : '',
        isset($_POST['ip_address']) ? $_POST['ip_address'] : '',
        isset($_POST['description']) ? $_POST['description'] : '',
        isset($_POST['web_scheme']) ? $_POST['web_scheme'] : 'http',
        isset($_POST['web_port']) ? $_POST['web_port'] : 80,
        isset($_POST['snmp_community']) ? $_POST['snmp_community'] : 'public'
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

    $v = ngwUbntValidateDeviceInput(
        isset($_POST['name']) ? $_POST['name'] : '',
        isset($_POST['ip_address']) ? $_POST['ip_address'] : '',
        isset($_POST['description']) ? $_POST['description'] : '',
        isset($_POST['web_scheme']) ? $_POST['web_scheme'] : $existing['web_scheme'],
        isset($_POST['web_port']) ? $_POST['web_port'] : $existing['web_port'],
        isset($_POST['snmp_community']) ? $_POST['snmp_community'] : (isset($existing['snmp_community']) ? $existing['snmp_community'] : 'public')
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

// 7. SAVE PER-ROUTER POLL INTERVAL SETTINGS
if ($action === 'save_settings') {
    $interval = isset($_POST['poll_interval_seconds']) ? (int)$_POST['poll_interval_seconds'] : 30;
    $settings = ngwUbntSaveRouterSettings($store, $routerId, $interval, 3);
    ngwUbntJson(array(
        'ok' => true,
        'settings' => $settings,
    ));
}

// 8. POLL ALL ENABLED DEVICES OR PING ONE DEVICE VIA OPENED MIKROTIK ROUTEROS API
if ($action === 'poll' || $action === 'ping_one') {
    $settings = ngwUbntGetRouterSettings($store, $routerId);
    $singleId = ($action === 'ping_one') ? (isset($_POST['id']) ? (int)$_POST['id'] : 0) : 0;
    $forceTelemetry = ($action === 'ping_one') || (!empty($_POST['manual']));

    if ($action === 'ping_one') {
        if ($singleId <= 0) {
            ngwUbntJson(array('ok' => false, 'error' => 'Invalid device ID.'), 400);
        }
        $targetRow = ngwUbntGetDeviceById($store, $routerId, $singleId);
        if (!$targetRow) {
            ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
        }
        if ((int)$targetRow['is_enabled'] !== 1) {
            ngwUbntJson(array('ok' => false, 'error' => 'Monitoring is disabled for this device. Enable it first to ping.'), 422);
        }
        $targets = array($targetRow);
    } else {
        $targets = ngwUbntListEnabledDevices($store, $routerId);
    }

    if (empty($targets)) {
        $listData = ngwUbntListDevices($store, $routerId, $settings);
        ngwUbntJson(array(
            'ok' => true,
            'router_connected' => true,
            'router_error' => '',
            'devices' => $listData['devices'],
            'summary' => $listData['summary'],
            'settings' => $listData['settings'],
            'server_time' => $listData['server_time'],
        ));
    }

    // Reuse existing MikroTik RouterOS API connection ONLY for this opened router
    include_once dirname(__DIR__) . '/lib/routeros_api.class.php';
    $GLOBALS['session'] = $session;
    $API = new RouterosAPI();
    $API->debug = false;
    $API->timeout = 3;
    $API->attempts = 1;
    $API->delay = 0;

    @set_time_limit(max(25, min(120, count($targets) * 6 + 15)));

    $connected = $API->connect($iphost, $userhost, decrypt($passwdhost));
    if (!$connected) {
        $errMsg = !empty($API->last_error) ? (string)$API->last_error : ('Unable to connect to MikroTik router API (' . $iphost . ').');
        $listData = ngwUbntListDevices($store, $routerId, $settings);
        ngwUbntJson(array(
            'ok' => true,
            'router_connected' => false,
            'router_error' => $errMsg,
            'devices' => $listData['devices'],
            'summary' => $listData['summary'],
            'settings' => $listData['settings'],
            'server_time' => $listData['server_time'],
        ));
    }

    $pingCount = ($action === 'ping_one') ? '3' : '2';
    $now = time();
    $singleUpdated = null;

    // Grab L2 neighbor table once per cycle (fast single API call)
    $neighborMap = ngwUbntFetchNeighborMap($API);

    try {
        foreach ($targets as $devRow) {
            $ip = trim((string)$devRow['ip_address']);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                continue;
            }
            $rawReply = $API->comm('/ping', array(
                'address' => $ip,
                'count' => $pingCount,
                'interval' => '250ms',
            ));
            $parsed = ngwUbntParseMikrotikPing($rawReply);

            $telemetry = null;
            if (!empty($parsed['reachable'])) {
                $telemetry = ngwUbntCollectTelemetryViaRouter($API, $devRow, $neighborMap, $now, $forceTelemetry);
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
            if ($action === 'ping_one') {
                $singleUpdated = $res;
            }
        }
    } catch (Exception $e) {
        $API->disconnect();
        $listData = ngwUbntListDevices($store, $routerId, $settings);
        ngwUbntJson(array(
            'ok' => true,
            'router_connected' => false,
            'router_error' => 'Router API error during poll: ' . $e->getMessage(),
            'devices' => $listData['devices'],
            'summary' => $listData['summary'],
            'settings' => $listData['settings'],
            'server_time' => $listData['server_time'],
        ));
    }

    $API->disconnect();

    $listData = ngwUbntListDevices($store, $routerId, $settings);
    $resp = array(
        'ok' => true,
        'router_connected' => true,
        'router_error' => '',
        'polled_count' => count($targets),
        'devices' => $listData['devices'],
        'summary' => $listData['summary'],
        'settings' => $listData['settings'],
        'server_time' => $listData['server_time'],
    );
    if ($action === 'ping_one' && $singleUpdated !== null) {
        $resp['device'] = $singleUpdated;
        $resp['events'] = ngwUbntGetDeviceEvents($store, $routerId, $singleId, 100);
    }
    ngwUbntJson($resp);
}

ngwUbntJson(array('ok' => false, 'error' => 'Unknown action.'), 400);
