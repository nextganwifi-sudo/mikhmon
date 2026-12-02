<?php
/**
 * MikroTik Automatic Backup Receiver Endpoint
 * Accepts HTTPS/HTTP push from MikroTik routers authenticated via push_token.
 * Stores backups strictly in:
 *   MikroTik-Backups/<YYYY-MM-DD>/<Router-Identity>/<Router-Identity>_<YYYY-MM-DD>.<backup|rsc>
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/core.php';

/**
 * Matches an incoming router session or identity against saved Mikhmon routers in include/config.php.
 */
function ngwPushResolveRouterSession($identity, $explicitSession = '') {
    $cfgPath = dirname(__DIR__) . '/include/config.php';
    if (!is_file($cfgPath)) {
        return '';
    }
    $data = array();
    include $cfgPath;
    if (!isset($data) || !is_array($data)) {
        return '';
    }
    $explicit = trim((string)$explicitSession);
    if ($explicit !== '' && $explicit !== 'mikhmon' && isset($data[$explicit]) && is_array($data[$explicit])) {
        return $explicit;
    }

    $targetId = strtolower(ngwVaultSanitizeIdentity($identity));
    if ($targetId === '') {
        return '';
    }
    foreach ($data as $ses => $vals) {
        if ($ses === 'mikhmon' || !is_array($vals) || count($vals) < 4) {
            continue;
        }
        $hs = (isset($vals[4]) && strpos((string)$vals[4], '%') !== false)
            ? trim(explode('%', (string)$vals[4], 2)[1])
            : (string)$ses;
        if (strtolower(ngwVaultSanitizeIdentity($ses)) === $targetId || strtolower(ngwVaultSanitizeIdentity($hs)) === $targetId) {
            return (string)$ses;
        }
    }
    return '';
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method !== 'POST' && $method !== 'PUT') {
    http_response_code(405);
    echo json_encode(array('ok' => false, 'error' => 'Method not allowed. Use POST or PUT.'));
    exit;
}

ngwVaultEnsureInit();
$cfg = ngwVaultLoadConfig();
$expectedToken = (string)($cfg['push_token'] ?? '');

// Extract token from query, X-Backup-Token header, or Authorization: Bearer
$providedToken = '';
if (!empty($_GET['token'])) {
    $providedToken = (string)$_GET['token'];
} elseif (!empty($_POST['token'])) {
    $providedToken = (string)$_POST['token'];
} elseif (!empty($_SERVER['HTTP_X_BACKUP_TOKEN'])) {
    $providedToken = (string)$_SERVER['HTTP_X_BACKUP_TOKEN'];
} elseif (!empty($_SERVER['HTTP_AUTHORIZATION']) && preg_match('/^Bearer\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'], $m)) {
    $providedToken = trim($m[1]);
}

if ($expectedToken === '' || $providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Invalid or missing backup token.'));
    exit;
}

$identity = $_GET['identity'] ?? ($_POST['identity'] ?? ($_SERVER['HTTP_X_ROUTER_IDENTITY'] ?? 'MikroTik'));
$explicitSession = $_GET['session'] ?? ($_POST['session'] ?? ($_SERVER['HTTP_X_ROUTER_SESSION'] ?? ''));
$type = strtolower(trim((string)($_GET['type'] ?? ($_POST['type'] ?? 'rsc'))));
$dateStr = trim((string)($_GET['date'] ?? ($_POST['date'] ?? '')));
$encoding = strtolower(trim((string)($_GET['encoding'] ?? ($_POST['encoding'] ?? 'raw'))));

if ($type !== 'backup' && $type !== 'rsc') {
    http_response_code(400);
    echo json_encode(array('ok' => false, 'error' => 'Invalid type parameter. Use "backup" or "rsc".'));
    exit;
}

$routerSession = ngwPushResolveRouterSession($identity, $explicitSession);

// Mode 1: Multipart file upload ($_FILES['file'])
if (!empty($_FILES['file']) && isset($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
    if (!empty($_FILES['file']['error']) && $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(array('ok' => false, 'error' => 'File upload error code: ' . (int)$_FILES['file']['error']));
        exit;
    }
    $res = ngwVaultStoreMikrotikBackup($identity, $type, $_FILES['file']['tmp_name'], true, $dateStr, $routerSession);
    http_response_code($res['ok'] ? 200 : 400);
    echo json_encode($res);
    exit;
}

// Mode 2: Raw request body (php://input) streamed to a temp file to avoid RAM spikes
$tmpFile = tempnam(sys_get_temp_dir(), 'ngw_mkpush_');
if ($tmpFile === false) {
    http_response_code(500);
    echo json_encode(array('ok' => false, 'error' => 'Unable to allocate temporary upload buffer.'));
    exit;
}

$in = @fopen('php://input', 'rb');
$out = @fopen($tmpFile, 'wb');
$total = 0;
$limitExceeded = false;

if ($in && $out) {
    while (!feof($in)) {
        $chunk = fread($in, 65536);
        if ($chunk === false || $chunk === '') {
            break;
        }
        $total += strlen($chunk);
        if ($total > NGW_VAULT_MAX_UPLOAD_BYTES) {
            $limitExceeded = true;
            break;
        }
        fwrite($out, $chunk);
    }
}
if ($in) fclose($in);
if ($out) fclose($out);

if ($limitExceeded) {
    @unlink($tmpFile);
    http_response_code(413);
    echo json_encode(array('ok' => false, 'error' => 'Backup file exceeds maximum size limit.'));
    exit;
}

if ($total <= 0) {
    @unlink($tmpFile);
    http_response_code(400);
    echo json_encode(array('ok' => false, 'error' => 'Empty backup payload received.'));
    exit;
}

if ($encoding === 'base64') {
    $rawB64 = @file_get_contents($tmpFile);
    @unlink($tmpFile);
    $decoded = base64_decode(preg_replace('/\s+/', '', (string)$rawB64), true);
    if ($decoded === false || $decoded === '') {
        http_response_code(400);
        echo json_encode(array('ok' => false, 'error' => 'Invalid base64 payload.'));
        exit;
    }
    $res = ngwVaultStoreMikrotikBackup($identity, $type, $decoded, false, $dateStr, $routerSession);
} else {
    $res = ngwVaultStoreMikrotikBackup($identity, $type, $tmpFile, true, $dateStr, $routerSession);
    @unlink($tmpFile);
}

http_response_code($res['ok'] ? 200 : 400);
echo json_encode($res);
