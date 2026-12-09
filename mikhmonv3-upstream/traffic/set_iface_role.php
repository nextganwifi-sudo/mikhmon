<?php
/*
 * NextGan WiFi Solution — Save Physical Interface Role (WAN vs LAN/Out) for Traffic Direction
 */
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['mikhmon'])) {
    http_response_code(401);
    echo json_encode(array('ok' => false, 'error' => 'Unauthorized'));
    exit;
}

include_once __DIR__ . '/../include/reseller_acl.php';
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(array('ok' => false, 'error' => 'Method not allowed'));
    exit;
}

$session = isset($_POST['session']) ? trim((string)$_POST['session']) : '';
$iface = isset($_POST['iface']) ? trim((string)$_POST['iface']) : '';
$role = isset($_POST['role']) ? strtolower(trim((string)$_POST['role'])) : '';
$postedCsrf = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';

if (!ngwValidateCsrf($postedCsrf, 'ngw_traffic_csrf')) {
    session_write_close();
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Invalid CSRF token'));
    exit;
}

if ($session === '' || $session === 'mikhmon' || !canAccessRouterSession($session) || !hasResellerPermission('view_traffic')) {
    session_write_close();
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Access denied'));
    exit;
}
session_write_close();

if ($iface === '' || !in_array($role, array('wan', 'lan', 'auto'), true)) {
    http_response_code(400);
    echo json_encode(array('ok' => false, 'error' => 'Invalid parameters'));
    exit;
}

include_once __DIR__ . '/traffic_helper.php';
$saved = ngwSaveTrafficIfaceRole($session, $iface, $role);
echo json_encode(array(
    'ok' => $saved,
    'session' => $session,
    'iface' => $iface,
    'role' => $role
));
