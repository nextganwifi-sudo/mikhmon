<?php
/*
 * NextGan WiFi Solution — Ubiquiti Device Management / Radio Link Monitoring API
 * Strictly reuses the opened MikroTik RouterOS API connection; never pings from VPS.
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
if (!isset($data[$session]) || !is_array($data[$session])) {
    ngwUbntJson(array('ok' => false, 'error' => 'Selected router session was not found.'), 404);
}
include dirname(__DIR__) . '/include/readcfg.php';

// Apply user timezone if configured
if (!empty($_SESSION['timezone'])) {
    @date_default_timezone_set((string)$_SESSION['timezone']);
}

// Release PHP session file lock before any database or RouterOS API I/O so navigation never blocks.
session_write_close();

require_once __DIR__ . '/db.php';

$routerId = ngwUbntNormalizeRouterId($session);

try {
    $pdo = ngwUbntGetPdo();
} catch (Exception $e) {
    ngwUbntJson(array('ok' => false, 'error' => 'Database initialization failed: ' . $e->getMessage()), 500);
}

// 1. LIST DEVICES (Local DB only — zero RouterOS API call required just to render saved list)
if ($action === 'list') {
    $listData = ngwUbntListDevices($pdo, $routerId);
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
    $row = ngwUbntGetDeviceById($pdo, $routerId, $deviceId);
    if (!$row) {
        ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
    }
    $settings = ngwUbntGetRouterSettings($pdo, $routerId);
    $device = ngwUbntEnrichDeviceRow($row, $settings['poll_interval_seconds'], $settings['failure_threshold'], time());
    $events = ngwUbntGetDeviceEvents($pdo, $routerId, $deviceId, 100);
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
        isset($_POST['web_port']) ? $_POST['web_port'] : 80
    );
    if (!$v['ok']) {
        ngwUbntJson(array('ok' => false, 'error' => $v['error']), 422);
    }

    $dupStmt = $pdo->prepare('SELECT id FROM ubnt_devices WHERE router_id = :router_id AND ip_address = :ip LIMIT 1');
    $dupStmt->execute(array(':router_id' => $routerId, ':ip' => $v['ip_address']));
    if ($dupStmt->fetch()) {
        ngwUbntJson(array('ok' => false, 'error' => 'A device with IP ' . $v['ip_address'] . ' already exists on this router.'), 409);
    }

    $now = time();
    $ins = $pdo->prepare("
        INSERT INTO ubnt_devices (router_id, name, ip_address, description, web_scheme, web_port, is_enabled, current_status, consecutive_failures, created_at, updated_at)
        VALUES (:router_id, :name, :ip, :desc, :scheme, :port, 1, 'unknown', 0, :created_at, :updated_at)
    ");
    $ins->execute(array(
        ':router_id' => $routerId,
        ':name' => $v['name'],
        ':ip' => $v['ip_address'],
        ':desc' => $v['description'],
        ':scheme' => $v['web_scheme'],
        ':port' => $v['web_port'],
        ':created_at' => $now,
        ':updated_at' => $now,
    ));
    $newId = (int)$pdo->lastInsertId();
    $listData = ngwUbntListDevices($pdo, $routerId);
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
    $existing = ngwUbntGetDeviceById($pdo, $routerId, $deviceId);
    if (!$existing) {
        ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
    }

    $v = ngwUbntValidateDeviceInput(
        isset($_POST['name']) ? $_POST['name'] : '',
        isset($_POST['ip_address']) ? $_POST['ip_address'] : '',
        isset($_POST['description']) ? $_POST['description'] : '',
        isset($_POST['web_scheme']) ? $_POST['web_scheme'] : $existing['web_scheme'],
        isset($_POST['web_port']) ? $_POST['web_port'] : $existing['web_port']
    );
    if (!$v['ok']) {
        ngwUbntJson(array('ok' => false, 'error' => $v['error']), 422);
    }

    $dupStmt = $pdo->prepare('SELECT id FROM ubnt_devices WHERE router_id = :router_id AND ip_address = :ip AND id != :id LIMIT 1');
    $dupStmt->execute(array(':router_id' => $routerId, ':ip' => $v['ip_address'], ':id' => $deviceId));
    if ($dupStmt->fetch()) {
        ngwUbntJson(array('ok' => false, 'error' => 'Another device on this router already uses IP ' . $v['ip_address'] . '.'), 409);
    }

    $ipChanged = ($existing['ip_address'] !== $v['ip_address']);
    $now = time();
    if ($ipChanged) {
        $upd = $pdo->prepare("
            UPDATE ubnt_devices
            SET name = :name, ip_address = :ip, description = :desc, web_scheme = :scheme, web_port = :port,
                current_status = CASE WHEN is_enabled = 1 THEN 'unknown' ELSE 'disabled' END,
                consecutive_failures = 0, last_rtt_ms = NULL, last_packet_loss = NULL,
                observed_state_since = NULL, last_observed_at = NULL, updated_at = :updated_at
            WHERE id = :id AND router_id = :router_id
        ");
    } else {
        $upd = $pdo->prepare("
            UPDATE ubnt_devices
            SET name = :name, ip_address = :ip, description = :desc, web_scheme = :scheme, web_port = :port,
                updated_at = :updated_at
            WHERE id = :id AND router_id = :router_id
        ");
    }
    $upd->execute(array(
        ':name' => $v['name'],
        ':ip' => $v['ip_address'],
        ':desc' => $v['description'],
        ':scheme' => $v['web_scheme'],
        ':port' => $v['web_port'],
        ':updated_at' => $now,
        ':id' => $deviceId,
        ':router_id' => $routerId,
    ));

    $listData = ngwUbntListDevices($pdo, $routerId);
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
    $del = $pdo->prepare('DELETE FROM ubnt_devices WHERE id = :id AND router_id = :router_id');
    $del->execute(array(':id' => $deviceId, ':router_id' => $routerId));
    $listData = ngwUbntListDevices($pdo, $routerId);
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
    $existing = ngwUbntGetDeviceById($pdo, $routerId, $deviceId);
    if (!$existing) {
        ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
    }
    $nextEnabled = ((int)$existing['is_enabled']) === 1 ? 0 : 1;
    $nextStatus = $nextEnabled === 1 ? 'unknown' : 'disabled';
    $now = time();

    $upd = $pdo->prepare("
        UPDATE ubnt_devices
        SET is_enabled = :enabled,
            current_status = :status,
            consecutive_failures = 0,
            observed_state_since = NULL,
            last_observed_at = NULL,
            updated_at = :updated_at
        WHERE id = :id AND router_id = :router_id
    ");
    $upd->execute(array(
        ':enabled' => $nextEnabled,
        ':status' => $nextStatus,
        ':updated_at' => $now,
        ':id' => $deviceId,
        ':router_id' => $routerId,
    ));

    ngwUbntInsertEvent(
        $pdo,
        $routerId,
        $deviceId,
        $nextEnabled === 1 ? 'enabled' : 'disabled',
        $now,
        null,
        null,
        $nextEnabled === 1 ? 'Monitoring enabled' : 'Monitoring paused by user'
    );

    $listData = ngwUbntListDevices($pdo, $routerId);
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
    $settings = ngwUbntSaveRouterSettings($pdo, $routerId, $interval, 3);
    ngwUbntJson(array(
        'ok' => true,
        'settings' => $settings,
    ));
}

// 8. POLL ALL ENABLED DEVICES OR PING ONE DEVICE VIA OPENED MIKROTIK ROUTEROS API
if ($action === 'poll' || $action === 'ping_one') {
    $settings = ngwUbntGetRouterSettings($pdo, $routerId);
    $singleId = ($action === 'ping_one') ? (isset($_POST['id']) ? (int)$_POST['id'] : 0) : 0;

    if ($action === 'ping_one') {
        if ($singleId <= 0) {
            ngwUbntJson(array('ok' => false, 'error' => 'Invalid device ID.'), 400);
        }
        $targetRow = ngwUbntGetDeviceById($pdo, $routerId, $singleId);
        if (!$targetRow) {
            ngwUbntJson(array('ok' => false, 'error' => 'Device not found under this router.'), 404);
        }
        if ((int)$targetRow['is_enabled'] !== 1) {
            ngwUbntJson(array('ok' => false, 'error' => 'Monitoring is disabled for this device. Enable it first to ping.'), 422);
        }
        $targets = array($targetRow);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM ubnt_devices WHERE router_id = :router_id AND is_enabled = 1 ORDER BY LOWER(name) ASC, id ASC');
        $stmt->execute(array(':router_id' => $routerId));
        $targets = $stmt->fetchAll();
    }

    if (empty($targets)) {
        $listData = ngwUbntListDevices($pdo, $routerId, $settings);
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

    @set_time_limit(max(20, min(90, count($targets) * 4 + 10)));

    $connected = $API->connect($iphost, $userhost, decrypt($passwdhost));
    if (!$connected) {
        $errMsg = !empty($API->last_error) ? (string)$API->last_error : ('Unable to connect to MikroTik router API (' . $iphost . ').');
        $listData = ngwUbntListDevices($pdo, $routerId, $settings);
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
    $pingErrors = 0;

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
            if (!$parsed['reachable']) {
                $pingErrors++;
            }
            $res = ngwUbntApplyPingResult(
                $pdo,
                $devRow,
                $parsed,
                $now,
                $settings['poll_interval_seconds'],
                $settings['failure_threshold']
            );
            if ($action === 'ping_one') {
                $singleUpdated = $res;
            }
        }
    } catch (Exception $e) {
        $API->disconnect();
        $listData = ngwUbntListDevices($pdo, $routerId, $settings);
        ngwUbntJson(array(
            'ok' => true,
            'router_connected' => false,
            'router_error' => 'Router API error during ping: ' . $e->getMessage(),
            'devices' => $listData['devices'],
            'summary' => $listData['summary'],
            'settings' => $listData['settings'],
            'server_time' => $listData['server_time'],
        ));
    }

    $API->disconnect();

    $listData = ngwUbntListDevices($pdo, $routerId, $settings);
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
        $resp['events'] = ngwUbntGetDeviceEvents($pdo, $routerId, $singleId, 100);
    }
    ngwUbntJson($resp);
}

ngwUbntJson(array('ok' => false, 'error' => 'Unknown action.'), 400);
