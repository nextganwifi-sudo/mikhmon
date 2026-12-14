<?php
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
session_start();
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../include/reseller_acl.php';
require_once __DIR__ . '/../include/voucher_batch.php';

function voucherBatchReply($data, $status = 200) {
    http_response_code($status);
    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
    echo json_encode($data);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { voucherBatchReply(array('error'=>'POST required'), 405); }
if (!isset($_SESSION['mikhmon'])) { voucherBatchReply(array('error'=>'Please sign in again.', 'retryable'=>false), 401); }
// Background steps count as activity, but cannot revive an already expired or revoked login.
if ((function_exists('ngwIsCurrentSessionRevoked') && ngwIsCurrentSessionRevoked()) ||
    (isset($_SESSION['mikhmon_last_activity']) && time() - (int)$_SESSION['mikhmon_last_activity'] > 300)) {
    $_SESSION = array();
    @session_unset();
    @session_destroy();
    ngwClearSessionCookie();
    voucherBatchReply(array('error'=>'Your session expired. Please sign in again.', 'retryable'=>false), 401);
}
$router = isset($_POST['router']) && is_string($_POST['router']) ? $_POST['router'] : '';
$id = isset($_POST['job']) && is_string($_POST['job']) ? $_POST['job'] : '';
$token = isset($_POST['csrf']) && is_string($_POST['csrf']) ? $_POST['csrf'] : '';
if (!canAccessRouterSession($router) || !hasResellerPermission('generate_voucher')) {
    voucherBatchReply(array('error'=>'Access denied for this router.', 'retryable'=>false), 403);
}
if (function_exists('resolveCanonicalRouterSessionKey')) {
    require __DIR__ . '/../include/config.php';
    $router = resolveCanonicalRouterSessionKey($router, isset($data) && is_array($data) ? $data : array());
}
if (empty($_SESSION['voucher_batch_csrf']) || !hash_equals($_SESSION['voucher_batch_csrf'], $token) || !preg_match('/^[a-f0-9]{32}$/D', $id)) {
    voucherBatchReply(array('error'=>'Reload the generation page and try again.', 'retryable'=>false), 403);
}
$_SESSION['mikhmon_last_activity'] = time();
date_default_timezone_set(isset($_SESSION['timezone']) ? $_SESSION['timezone'] : 'UTC');
$action = isset($_POST['action']) ? $_POST['action'] : '';
if (!isset($_SESSION['voucher_batches']) || !is_array($_SESSION['voucher_batches'])) { $_SESSION['voucher_batches'] = array(); }
$duplicatePrevented = false;
try {
    if ($action === 'start') {
        foreach ($_SESSION['voucher_batches'] as $key => $old) {
            if (time() - (int)$old['created_at'] > 172800) { unset($_SESSION['voucher_batches'][$key]); }
        }
        if (isset($_SESSION['voucher_batches'][$id])) {
            // Replay/double-click of the exact same job ID never creates a second batch.
            if ($_SESSION['voucher_batches'][$id]['router'] !== $router) {
                voucherBatchReply(array('error'=>'This batch belongs to a different router.', 'retryable'=>false, 'batch_created'=>false), 403);
            }
            $duplicatePrevented = true;
        } else {
            $now = time();
            $fingerprint = voucherBatchBuildFingerprint($_POST, $router);
            if (!isset($_SESSION['voucher_recent_starts'][$router]) || !is_array($_SESSION['voucher_recent_starts'][$router])) {
                $_SESSION['voucher_recent_starts'][$router] = array();
            }
            foreach ($_SESSION['voucher_recent_starts'][$router] as $fpKey => $fpTime) {
                if ($now - (int)$fpTime > 60) {
                    unset($_SESSION['voucher_recent_starts'][$router][$fpKey]);
                }
            }
            if (isset($_SESSION['voucher_recent_starts'][$router][$fingerprint]) && ($now - (int)$_SESSION['voucher_recent_starts'][$router][$fingerprint]) < 4) {
                voucherBatchReply(array(
                    'error' => 'An identical voucher batch was just started. Please wait for it to finish to avoid duplicate vouchers.',
                    'retryable' => false,
                    'duplicate_prevented' => true,
                    'batch_created' => false,
                ), 409);
            }
            foreach ($_SESSION['voucher_batches'] as $old) {
                $oldUpdated = isset($old['updated_at']) ? (int)$old['updated_at'] : (int)$old['created_at'];
                if ($old['router'] === $router
                    && isset($old['fingerprint']) && $old['fingerprint'] === $fingerprint
                    && $old['completed'] < $old['total']
                    && ($now - $oldUpdated) <= 25) {
                    voucherBatchReply(array(
                        'error' => 'This identical voucher batch is already running. Check Hotspot Users or wait for the active batch to complete.',
                        'retryable' => false,
                        'duplicate_prevented' => true,
                        'batch_created' => false,
                    ), 409);
                }
            }
            $activeCount = 0;
            foreach ($_SESSION['voucher_batches'] as $old) { if ($old['completed'] < $old['total']) { $activeCount++; } }
            if ($activeCount >= 5) { throw new InvalidArgumentException('Resume an existing batch before starting another one.'); }
            $_SESSION['voucher_batches'][$id] = voucherBatchCreate($_POST, $router, $id);
            $_SESSION['voucher_recent_starts'][$router][$fingerprint] = $now;
            if (count($_SESSION['voucher_recent_starts'][$router]) > 10) {
                $_SESSION['voucher_recent_starts'][$router] = array_slice($_SESSION['voucher_recent_starts'][$router], -10, 10, true);
            }
            if (isset($_SESSION['voucher_issued_jobs'][$id])) {
                $_SESSION['voucher_issued_jobs'][$id]['used'] = true;
            }
            ngwRecordActivity('voucher_batch_created', array(
                'router' => $router,
                'profile' => isset($_POST['profile']) ? $_POST['profile'] : '',
                'quantity' => isset($_POST['qty']) ? (int)$_POST['qty'] : ''
            ));
        }
    }
    if (!isset($_SESSION['voucher_batches'][$id]) || $_SESSION['voucher_batches'][$id]['router'] !== $router) {
        voucherBatchReply(array(
            'error' => 'This batch is unavailable in the current session. Check Hotspot Users before starting again.',
            'retryable' => false,
            'missing_job' => true,
            'batch_created' => false,
        ), 404);
    }
    $job =& $_SESSION['voucher_batches'][$id];
    if ($action === 'step' && $job['completed'] < $job['total']) {
        $job['updated_at'] = time();
        require __DIR__ . '/../include/config.php';
        require_once __DIR__ . '/../lib/routeros_api.class.php';
        if (!isset($data[$router])) { throw new InvalidArgumentException('Router configuration was removed.'); }
        $host = explode('!', $data[$router][1], 2);
        $login = explode('@|@', $data[$router][2], 2);
        $pass = explode('#|#', $data[$router][3], 2);
        $api = new RouterosAPI();
        $api->timeout = 5;
        $api->attempts = 1;
        if (!$api->connect($host[1], $login[1], decrypt($pass[1]))) {
            $batchErr = !empty($api->last_error) ? (string)$api->last_error : 'Router connection failed during batch generation.';
            $diag = function_exists('ngwDiagnoseRouterConnectFailure')
                ? ngwDiagnoseRouterConnectFailure($router, $host[1], $login[1], decrypt($pass[1]), $batchErr, '')
                : array('fault' => 'Router Connection Failed', 'error' => $batchErr, 'host' => (string)$host[1], 'user' => (string)$login[1]);
            ngwRecordActivity('router_connect_failed', array(
                'router' => $router,
                'host' => $diag['host'],
                'port' => isset($diag['port']) ? $diag['port'] : '',
                'user' => $diag['user'],
                'fault' => $diag['fault'],
                'error' => $diag['error'],
            ));
            throw new RuntimeException('Router connection failed. Resume the same batch when the router is reachable.');
        }
        // The session lock serializes duplicate step requests for this job.
        voucherBatchStep($job, $api);
        $job['updated_at'] = time();
        $api->disconnect();
    } elseif ($action !== 'start' && $action !== 'step' && $action !== 'status') {
        throw new InvalidArgumentException('Unknown batch action.');
    }
    $done = $job['completed'] >= $job['total'];
    if ($done) {
        // Keep a small completed-job receipt so replaying start cannot add a new batch.
        $job['users'] = array();
        $job['updated_at'] = time();
        $_SESSION['voucher_generation_cache'][$router]['summary'] = $job['summary'];
        $_SESSION['voucher_generation_cache'][$router]['completed'] = $job['completed'];
        $_SESSION['ubp'] = $job['profile'];
    }
    voucherBatchReply(array(
        'job' => $id,
        'completed' => $job['completed'],
        'total' => $job['total'],
        'done' => $done,
        'batch_created' => true,
        'duplicate_prevented' => $duplicatePrevented,
        'redirect' => './?hotspot-user=generate&session=' . rawurlencode($router) . '&voucher-result=1'
    ));
} catch (Exception $e) {
    voucherBatchReply(array(
        'error' => $e->getMessage(),
        'retryable' => !($e instanceof InvalidArgumentException),
        'batch_created' => isset($job),
        'completed' => isset($job) ? $job['completed'] : 0,
        'total' => isset($job) ? $job['total'] : 0
    ), 400);
}
