<?php
/**
 * NextGan Server Config — On-Demand Router Hotspot Probe (/settings/server_config_probe.php)
 * Probes saved MikroTik routers with a short timeout and returns ONLY routers that
 * do NOT currently have a Hotspot server configured (/ip/hotspot/print returns 0 items).
 * Zero background polling, strict Mikhmon Admin auth, immediate session_write_close().
 * Uses a 30-minute persistent cache + host/identity deduplication to prevent wasted CPU.
 */

error_reporting(0);
@set_time_limit(20);
ob_start();
require_once dirname(__DIR__) . '/include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
@session_start();

require_once dirname(__DIR__) . '/include/reseller_acl.php';
require_once __DIR__ . '/server_config_helper.php';

function ngwProbeJson($payload, $status = 200) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function ngwProbeNormalizeHost($host) {
    $h = strtolower(trim((string)$host));
    if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $h, $m)) {
        $h = substr($h, strlen($m[0]));
    }
    if (preg_match('/^(.+):8728$/', $h, $pm)) {
        $h = $pm[1];
    }
    return $h;
}

function ngwProbeIsGenericIdentity($ident) {
    $id = strtolower(trim((string)$ident));
    return ($id === '' || $id === 'mikrotik' || $id === 'hotspot' || $id === 'hotspot1' || $id === 'router');
}

if (empty($_SESSION['mikhmon']) || !function_exists('hasServerModuleAccess') || !hasServerModuleAccess()) {
    session_write_close();
    ngwProbeJson(array('ok' => false, 'error' => 'Server module permission required.'), 403);
}

$adminKey = (string)($_SESSION['mikhmon'] ?? 'admin');
// Release session lock immediately so no other request is blocked while probing routers
session_write_close();

$forceRefresh = !empty($_GET['refresh']) && $_GET['refresh'] !== '0';
$cfgPath = dirname(__DIR__) . '/include/config.php';
$cfgMtime = is_file($cfgPath) ? (int)@filemtime($cfgPath) : 0;
$cacheTtl = 1800; // 30 minutes persistent cache (manual Rescan bypasses)

$cacheFile = ngwCfgProbeCacheFile($adminKey);
$prevCached = null;
if (is_file($cacheFile)) {
    $raw = @file_get_contents($cacheFile);
    $decoded = $raw !== false ? @json_decode($raw, true) : null;
    if (is_array($decoded) && !empty($decoded['ok'])) {
        $prevCached = $decoded;
        $age = time() - (int)($decoded['checked_ts'] ?? @filemtime($cacheFile));
        $sameCfg = isset($decoded['cfg_mtime']) && (int)$decoded['cfg_mtime'] === $cfgMtime;
        if (!$forceRefresh && $sameCfg && $age >= 0 && $age <= $cacheTtl) {
            $decoded['cached'] = true;
            $decoded['cache_age'] = $age;
            ngwProbeJson($decoded);
        }
    }
}

$data = array();
if (is_file($cfgPath)) {
    include $cfgPath;
}

require_once dirname(__DIR__) . '/lib/routeros_api.class.php';

$prevKnownByKey = (!$forceRefresh && is_array($prevCached) && isset($prevCached['known_by_key']) && is_array($prevCached['known_by_key']))
    ? $prevCached['known_by_key']
    : array();

$noHotspotRouters = array();
$knownByKey = array();
$seenHosts = array();        // hostNorm => ['has_hotspot' => bool, 'identity' => string, 'reachable' => bool]
$seenIdentities = array();   // lower(identity) => ['has_hotspot' => bool]

$stats = array(
    'total' => 0,
    'no_hotspot' => 0,
    'has_hotspot' => 0,
    'unreachable' => 0,
    'deduped_skipped' => 0,
    'probed_live' => 0,
);

$now = time();

if (is_array($data)) {
    foreach ($data as $sKey => $sRow) {
        if ($sKey === 'mikhmon' || !is_array($sRow) || count($sRow) < 4) {
            continue;
        }
        if (function_exists('canAccessRouterSession') && !canAccessRouterSession($sKey)) {
            continue;
        }
        $rHost = (isset($sRow[1]) && strpos((string)$sRow[1], '!') !== false) ? trim(explode('!', (string)$sRow[1], 2)[1]) : '';
        $rUser = (isset($sRow[2]) && strpos((string)$sRow[2], '@|@') !== false) ? trim(explode('@|@', (string)$sRow[2], 2)[1]) : '';
        $rPass = (isset($sRow[3]) && strpos((string)$sRow[3], '#|#') !== false) ? explode('#|#', (string)$sRow[3], 2)[1] : '';
        $rHs = (isset($sRow[4]) && strpos((string)$sRow[4], '%') !== false) ? trim(explode('%', (string)$sRow[4], 2)[1]) : '';
        if (($sKey === 'new' || preg_match('/^new-\d+$/', (string)$sKey)) && $rHost === '' && $rUser === '' && $rHs === '') {
            continue;
        }
        if ($rHost === '' || $rUser === '') {
            continue;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $rHost, $sm)) {
            $rHost = substr($rHost, strlen($sm[0]));
        }

        $stats['total']++;
        $hostNorm = ngwProbeNormalizeHost($rHost);
        $rDisp = function_exists('getRouterDisplaySessionName') ? getRouterDisplaySessionName($sKey) : (string)$sKey;
        $label = ($rHs !== '' && strcasecmp($rHs, $rDisp) !== 0) ? ($rHs . ' (' . $rDisp . ')') : $rDisp;

        // 1. Carry forward fresh confirmed Hotspot entries when config.php changed (no wasted TCP connect)
        if (!$forceRefresh && isset($prevKnownByKey[$sKey]) && is_array($prevKnownByKey[$sKey])) {
            $pk = $prevKnownByKey[$sKey];
            $pkAge = $now - (int)($pk['checked_at'] ?? 0);
            if ($pkAge >= 0 && $pkAge <= $cacheTtl && ($pk['host_norm'] ?? '') === $hostNorm && !empty($pk['has_hotspot'])) {
                $stats['has_hotspot']++;
                $stats['deduped_skipped']++;
                $knownByKey[$sKey] = $pk;
                if (!empty($pk['identity']) && !ngwProbeIsGenericIdentity($pk['identity'])) {
                    $seenIdentities[strtolower($pk['identity'])] = array('has_hotspot' => true);
                }
                if ($hostNorm !== '') {
                    $seenHosts[$hostNorm] = array(
                        'has_hotspot' => true,
                        'identity' => (string)($pk['identity'] ?? ''),
                        'reachable' => true,
                    );
                }
                continue;
            }
        }

        // 2. Host deduplication within the same probe pass (same physical IP/port = 1 connection max)
        if ($hostNorm !== '' && isset($seenHosts[$hostNorm])) {
            $prevHost = $seenHosts[$hostNorm];
            $stats['deduped_skipped']++;
            if (empty($prevHost['reachable'])) {
                $stats['unreachable']++;
                continue;
            }
            if (!empty($prevHost['has_hotspot'])) {
                $stats['has_hotspot']++;
                $knownByKey[$sKey] = array(
                    'host_norm' => $hostNorm,
                    'identity' => $prevHost['identity'],
                    'has_hotspot' => true,
                    'checked_at' => $now,
                );
            } else {
                $stats['no_hotspot']++;
                $noHotspotRouters[] = array(
                    'key' => (string)$sKey,
                    'label' => $label,
                    'group' => $rDisp,
                    'host' => $rHost,
                    'host_norm' => $hostNorm,
                    'identity' => $prevHost['identity'],
                );
                $knownByKey[$sKey] = array(
                    'host_norm' => $hostNorm,
                    'identity' => $prevHost['identity'],
                    'has_hotspot' => false,
                    'checked_at' => $now,
                );
            }
            continue;
        }

        // 3. Saved non-generic Identity deduplication against already confirmed Hotspot identity
        $savedIdLower = !ngwProbeIsGenericIdentity($rHs) ? strtolower(trim($rHs)) : '';
        if ($savedIdLower !== '' && isset($seenIdentities[$savedIdLower]) && !empty($seenIdentities[$savedIdLower]['has_hotspot'])) {
            $stats['has_hotspot']++;
            $stats['deduped_skipped']++;
            $knownByKey[$sKey] = array(
                'host_norm' => $hostNorm,
                'identity' => $rHs,
                'has_hotspot' => true,
                'checked_at' => $now,
            );
            continue;
        }

        // 4. Probe unique router endpoint once (short timeout = 2s, 1 attempt)
        $API = new RouterosAPI();
        $API->debug = false;
        $API->timeout = 2;
        $API->attempts = 1;
        $API->delay = 0;

        $stats['probed_live']++;
        $connected = @$API->connect($rHost, $rUser, decrypt($rPass));
        if (!$connected) {
            $stats['unreachable']++;
            if ($hostNorm !== '') {
                $seenHosts[$hostNorm] = array('has_hotspot' => false, 'identity' => '', 'reachable' => false);
            }
            continue;
        }

        $hsList = $API->comm('/ip/hotspot/print');
        $idRes = $API->comm('/system/identity/print');
        $API->disconnect();

        $sysIdentity = (is_array($idRes) && !empty($idRes[0]['name'])) ? trim((string)$idRes[0]['name']) : $rHs;

        // Count real hotspot server entries (exclude !trap error wrappers)
        $hsCount = 0;
        if (is_array($hsList)) {
            foreach ($hsList as $idx => $entry) {
                if ($idx === '!trap' || !is_array($entry)) {
                    continue;
                }
                if (isset($entry['.id']) || isset($entry['name']) || isset($entry['interface'])) {
                    $hsCount++;
                }
            }
        }

        $hasHotspot = ($hsCount > 0);
        if ($hostNorm !== '') {
            $seenHosts[$hostNorm] = array(
                'has_hotspot' => $hasHotspot,
                'identity' => $sysIdentity,
                'reachable' => true,
            );
        }
        if ($hasHotspot) {
            if (!ngwProbeIsGenericIdentity($sysIdentity)) {
                $seenIdentities[strtolower($sysIdentity)] = array('has_hotspot' => true);
            }
            if (!ngwProbeIsGenericIdentity($rHs)) {
                $seenIdentities[strtolower($rHs)] = array('has_hotspot' => true);
            }
        }

        $knownByKey[$sKey] = array(
            'host_norm' => $hostNorm,
            'identity' => $sysIdentity,
            'has_hotspot' => $hasHotspot,
            'checked_at' => $now,
        );

        if (!$hasHotspot) {
            $stats['no_hotspot']++;
            $noHotspotRouters[] = array(
                'key' => (string)$sKey,
                'label' => $label,
                'group' => $rDisp,
                'host' => $rHost,
                'host_norm' => $hostNorm,
                'identity' => $sysIdentity,
            );
        } else {
            $stats['has_hotspot']++;
        }
    }
}

$result = array(
    'ok' => true,
    'routers' => $noHotspotRouters,
    'stats' => $stats,
    'known_by_key' => $knownByKey,
    'cfg_mtime' => $cfgMtime,
    'checked_ts' => $now,
    'cached' => false,
    'checked_at' => gmdate('c', $now),
);

@file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
@chmod($cacheFile, 0600);

unset($result['known_by_key']);
ngwProbeJson($result);

