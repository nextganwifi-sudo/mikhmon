<?php
/*
 * NextGan WiFi Solution — Active Hotspot User Live Traffic JSON Endpoint
 * Polls per-user live Download (TX from router) & Upload (RX to router) speeds from
 * RouterOS dynamic Simple Queue with fallback to byte-delta computation on /ip/hotspot/active.
 */
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION["mikhmon"])) {
    http_response_code(401);
    echo json_encode(array('ok' => false, 'error' => 'Unauthorized'));
    exit;
}

include_once(__DIR__ . '/../include/reseller_acl.php');
if ((function_exists('ngwIsCurrentSessionRevoked') && ngwIsCurrentSessionRevoked()) ||
    (isset($_SESSION['mikhmon_last_activity']) && (time() - (int)$_SESSION['mikhmon_last_activity']) > 300)) {
    $_SESSION = array();
    @session_unset();
    @session_destroy();
    ngwClearSessionCookie();
    http_response_code(401);
    echo json_encode(array('ok' => false, 'error' => 'Session expired'));
    exit;
}

$session = isset($_GET['session']) ? trim((string)$_GET['session']) : '';
$targetUser = isset($_GET['user']) ? trim((string)$_GET['user']) : '';
$targetUid = isset($_GET['uid']) ? trim((string)$_GET['uid']) : '';
$targetAddr = isset($_GET['addr']) ? trim((string)$_GET['addr']) : '';

include(__DIR__ . '/../include/config.php');
if ($session === '' || $session === 'mikhmon' || !isset($data[$session]) || !canAccessRouterSession($session) || !hasResellerPermission('view_active')) {
    session_write_close();
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Access denied'));
    exit;
}
session_write_close();

include(__DIR__ . '/../include/readcfg.php');
include_once(__DIR__ . '/../lib/routeros_api.class.php');
include_once(__DIR__ . '/../lib/formatbytesbites.php');

if ($targetUser === '' && $targetUid === '') {
    echo json_encode(array('ok' => false, 'error' => 'Missing user'));
    exit;
}

$API = new RouterosAPI();
$API->debug = false;
$API->timeout = 4;

if (!$API->connect($iphost, $userhost, decrypt($passwdhost))) {
    $API->disconnect();
    echo json_encode(array('ok' => false, 'error' => 'Router connection failed'));
    exit;
}

$actRow = null;
if ($targetUid !== '') {
    $byId = $API->comm("/ip/hotspot/active/print", array(
        "?.id" => $targetUid,
        ".proplist" => ".id,user,address,mac-address,uptime,session-time-left,bytes-in,bytes-out"
    ));
    if (is_array($byId) && !empty($byId[0]['.id'])) {
        $actRow = $byId[0];
    }
}
if ($actRow === null && $targetUser !== '') {
    $byUser = $API->comm("/ip/hotspot/active/print", array(
        "?user" => $targetUser,
        ".proplist" => ".id,user,address,mac-address,uptime,session-time-left,bytes-in,bytes-out"
    ));
    if (is_array($byUser) && !empty($byUser[0]['.id'])) {
        $actRow = $byUser[0];
    }
}

if ($actRow === null) {
    $API->disconnect();
    echo json_encode(array(
        'ok' => true,
        'online' => false,
        'user' => $targetUser,
        'txBps' => 0,
        'rxBps' => 0,
        'dlBps' => 0,
        'ulBps' => 0,
        'txPps' => 0,
        'rxPps' => 0,
        'dlPps' => 0,
        'ulPps' => 0
    ));
    exit;
}

$resolvedUser = isset($actRow['user']) && $actRow['user'] !== '' ? (string)$actRow['user'] : $targetUser;
$resolvedAddr = isset($actRow['address']) && $actRow['address'] !== '' ? (string)$actRow['address'] : $targetAddr;
$resolvedMac = isset($actRow['mac-address']) ? (string)$actRow['mac-address'] : '';
$rawUptime = isset($actRow['uptime']) ? (string)$actRow['uptime'] : '';
$rawTimeLeft = isset($actRow['session-time-left']) ? (string)$actRow['session-time-left'] : '';
$bytesIn = isset($actRow['bytes-in']) ? (float)$actRow['bytes-in'] : 0.0;   // client -> router (Upload)
$bytesOut = isset($actRow['bytes-out']) ? (float)$actRow['bytes-out'] : 0.0; // router -> client (Download)

$qRow = null;
if ($resolvedUser !== '') {
    $qByName = $API->comm("/queue/simple/print", array(
        "?name" => "<hotspot-" . $resolvedUser . ">",
        ".proplist" => "name,target,rate,packet-rate,bytes,max-limit"
    ));
    if (is_array($qByName) && !empty($qByName[0]) && empty($qByName['!trap'])) {
        $qRow = $qByName[0];
    }
}
if ($qRow === null && $resolvedAddr !== '') {
    $qByTarget = $API->comm("/queue/simple/print", array(
        "?target" => $resolvedAddr . "/32",
        ".proplist" => "name,target,rate,packet-rate,bytes,max-limit"
    ));
    if (is_array($qByTarget) && !empty($qByTarget[0]) && empty($qByTarget['!trap'])) {
        $qRow = $qByTarget[0];
    }
}
$API->disconnect();

$dlBps = 0.0; // User Download = Router TX (bps)
$ulBps = 0.0; // User Upload   = Router RX (bps)
$dlPps = 0;
$ulPps = 0;
$maxLimit = '';

if ($qRow !== null) {
    if (!empty($qRow['max-limit'])) {
        $maxLimit = (string)$qRow['max-limit'];
    }
    if (!empty($qRow['rate']) && strpos((string)$qRow['rate'], '/') !== false) {
        $rParts = explode('/', (string)$qRow['rate'], 2);
        // RouterOS Simple Queue rate: target-upload (Router RX) / target-download (Router TX)
        $ulBps = max(0.0, (float)trim($rParts[0]));
        $dlBps = max(0.0, (float)trim($rParts[1]));
    }
    if (!empty($qRow['packet-rate']) && strpos((string)$qRow['packet-rate'], '/') !== false) {
        $pParts = explode('/', (string)$qRow['packet-rate'], 2);
        $ulPps = max(0, (int)trim($pParts[0]));
        $dlPps = max(0, (int)trim($pParts[1]));
    }
}

// Byte-delta fallback if no dynamic queue rate was present or both were 0
$nowTs = microtime(true);
$cacheFile = sys_get_temp_dir() . '/ngw_act_rate_' . md5($session . '|' . $iphost . '|' . $resolvedUser) . '.json';
$prev = null;
if (@is_file($cacheFile)) {
    $rawPrev = @file_get_contents($cacheFile);
    $decPrev = $rawPrev ? @json_decode($rawPrev, true) : null;
    if (is_array($decPrev) && isset($decPrev['ts']) && ($nowTs - (float)$decPrev['ts']) < 20) {
        $prev = $decPrev;
    }
}
if ($qRow === null || ($dlBps == 0.0 && $ulBps == 0.0)) {
    if ($prev !== null) {
        $dt = $nowTs - (float)$prev['ts'];
        if ($dt >= 0.35) {
            $dOut = max(0.0, $bytesOut - (float)($prev['bytes_out'] ?? 0));
            $dIn = max(0.0, $bytesIn - (float)($prev['bytes_in'] ?? 0));
            $dlBps = round(($dOut * 8.0) / $dt);
            $ulBps = round(($dIn * 8.0) / $dt);
        } elseif (isset($prev['dl_bps']) && isset($prev['ul_bps'])) {
            $dlBps = (float)$prev['dl_bps'];
            $ulBps = (float)$prev['ul_bps'];
        }
    }
}

@file_put_contents($cacheFile, json_encode(array(
    'ts' => $nowTs,
    'bytes_in' => $bytesIn,
    'bytes_out' => $bytesOut,
    'dl_bps' => $dlBps,
    'ul_bps' => $ulBps
)), LOCK_EX);

echo json_encode(array(
    'ok' => true,
    'online' => true,
    'user' => $resolvedUser,
    'address' => $resolvedAddr,
    'mac' => $resolvedMac,
    'uptime' => $rawUptime !== '' ? formatDTM($rawUptime) : '-',
    'timeLeft' => $rawTimeLeft !== '' ? formatDTM($rawTimeLeft) : '-',
    'txBps' => $dlBps,
    'rxBps' => $ulBps,
    'dlBps' => $dlBps,
    'ulBps' => $ulBps,
    'txPps' => $dlPps,
    'rxPps' => $ulPps,
    'dlPps' => $dlPps,
    'ulPps' => $ulPps,
    'totalDownload' => formatBytes($bytesOut, 2),
    'totalUpload' => formatBytes($bytesIn, 2),
    'maxLimit' => $maxLimit,
));
