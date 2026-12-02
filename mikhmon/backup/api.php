<?php
/**
 * NextGan Standalone Storage Server & Backup Vault API (/backup/api.php)
 * Serves:
 *  - scope=portal              -> Standalone Storage Server Portal (/backup/portal.php), strictly isolated from Mikhmon
 *  - scope=admin&vault_mode=storage -> Server -> Storage UI with Super Admin / Admin folder ACL
 *  - scope=admin               -> Server -> Backup UI (MikroTik Backups & Auto-Backup)
 */

error_reporting(0);
@set_time_limit(0);
ob_start();
require_once dirname(__DIR__) . '/include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
@session_start();

require_once __DIR__ . '/core.php';

$action = trim((string)($_REQUEST['action'] ?? 'list'));
$scope = trim((string)($_REQUEST['scope'] ?? 'admin'));
if ($scope !== 'portal') {
    $scope = 'admin';
}
$vaultMode = trim((string)($_REQUEST['vault_mode'] ?? ''));

function ngwVaultJson($data, $status = 200) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

ngwVaultEnsureInit();

$isAdminScope = false;
$isStorageMode = false;
$isStorageSuperAdmin = false;
$storageUser = null;
$rootDir = '';
$canWrite = false;
$quotaMb = 0;
$csrfKey = 'ngw_backup_csrf';

if ($scope === 'portal') {
    // Strictly isolated Storage Server User session (NEVER escalates to Mikhmon)
    if (empty($_SESSION['ngw_vault_user']) || !is_array($_SESSION['ngw_vault_user']) || empty($_SESSION['ngw_vault_user']['id'])) {
        session_write_close();
        ngwVaultJson(array('ok' => false, 'error' => 'Not authenticated.'), 401);
    }
    $stCfgCheck = ngwStorageLoadConfig();
    $freshUser = ngwVaultFindUserById($stCfgCheck, $_SESSION['ngw_vault_user']['id']);
    if ($freshUser === null || empty($freshUser['active'])) {
        unset($_SESSION['ngw_vault_user']);
        session_write_close();
        ngwVaultJson(array('ok' => false, 'error' => 'Account disabled or removed.'), 401);
    }
    $isStorageMode = true;
    $storageUser = $freshUser;
    $isStorageSuperAdmin = (ngwStorageNormalizeRole($freshUser['role'] ?? 'admin') === 'super_admin');
    $rootDir = ngwStorageRootAbs();
    $canWrite = !empty($freshUser['can_write']);
    $quotaMb = (int)($freshUser['quota_mb'] ?? 0);
    $csrfKey = 'ngw_vault_csrf';
} else {
    // Mikhmon Server Module Admin scope
    require_once dirname(__DIR__) . '/include/reseller_acl.php';
    if (empty($_SESSION['mikhmon']) || !function_exists('hasServerModuleAccess') || !hasServerModuleAccess()) {
        session_write_close();
        ngwVaultJson(array('ok' => false, 'error' => 'Server module permission required.'), 403);
    }
    $isAdminScope = true;
    $csrfKey = 'ngw_backup_csrf';
    $mikhmonSuper = function_exists('isMikhmonSuperAdmin') ? isMikhmonSuperAdmin() : true;
    $mikhmonUser = (string)($_SESSION['mikhmon'] ?? 'admin');

    $storageOnlyActions = array('storage_folders', 'users_list', 'user_save', 'user_delete', 'user_toggle');
    if ($vaultMode === 'storage' || in_array($action, $storageOnlyActions, true)) {
        $isStorageMode = true;
        $rootDir = ngwStorageRootAbs();
        if ($mikhmonSuper) {
            $isStorageSuperAdmin = true;
            $storageUser = array(
                'id' => 'mikhmon_super_' . preg_replace('/[^A-Za-z0-9._-]/', '_', strtolower($mikhmonUser)),
                'username' => $mikhmonUser,
                'role' => 'super_admin',
                'allowed_folders' => array(),
                'can_write' => true,
                'quota_mb' => 0,
            );
            $canWrite = true;
            $quotaMb = 0;
        } else {
            // Sub-admin: bind to matching Storage User account if present, otherwise empty Admin (cannot view Super Admin folders)
            $stCfg = ngwStorageLoadConfig();
            $matched = ngwVaultFindUser($stCfg, $mikhmonUser);
            if ($matched !== null && !empty($matched['active']) && ngwStorageNormalizeRole($matched['role'] ?? 'admin') === 'admin') {
                $storageUser = $matched;
                $canWrite = !empty($matched['can_write']);
                $quotaMb = (int)($matched['quota_mb'] ?? 0);
            } else {
                $storageUser = array(
                    'id' => 'mikhmon_sub_' . preg_replace('/[^A-Za-z0-9._-]/', '_', strtolower($mikhmonUser)),
                    'username' => $mikhmonUser,
                    'role' => 'admin',
                    'allowed_folders' => array(),
                    'can_write' => false,
                    'quota_mb' => 0,
                );
                $canWrite = false;
                $quotaMb = 0;
            }
            $isStorageSuperAdmin = false;
        }
    } else {
        $rootDir = ngwVaultBaseDir();
        $canWrite = true;
        $quotaMb = 0;
    }
}

if ($rootDir === null || !is_dir($rootDir)) {
    session_write_close();
    ngwVaultJson(array('ok' => false, 'error' => 'Storage root unavailable.'), 500);
}

// Validate CSRF for all state-changing actions
$mutatingActions = array(
    'mkdir', 'upload', 'rename', 'delete',
    'save_config', 'rotate_token', 'generate_script',
    'install_schedule', 'pull_backup_now',
    'user_save', 'user_delete', 'user_toggle',
);

if (in_array($action, $mutatingActions, true)) {
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        session_write_close();
        ngwVaultJson(array('ok' => false, 'error' => 'POST required.'), 405);
    }
    $csrf = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!ngwValidateCsrf($csrf, $csrfKey)) {
        session_write_close();
        ngwVaultJson(array('ok' => false, 'error' => 'Security token expired. Reload the page and retry.'), 403);
    }
}

// Release PHP session lock immediately before any file I/O or RouterOS API calls
session_write_close();

// MikroTik backup config/API actions strictly require Mikhmon Admin scope
$backupOnlyActions = array(
    'get_config', 'save_config', 'rotate_token', 'generate_script',
    'install_schedule', 'pull_backup_now',
);
if (in_array($action, $backupOnlyActions, true) && !$isAdminScope) {
    ngwVaultJson(array('ok' => false, 'error' => 'Forbidden: Server Backup admin privileges required.'), 403);
}

// Storage User Management requires Super Admin (either Mikhmon Super Admin or Storage Super Admin)
$userMgmtActions = array('users_list', 'user_save', 'user_delete', 'user_toggle');
if (in_array($action, $userMgmtActions, true) && !$isStorageSuperAdmin) {
    ngwVaultJson(array('ok' => false, 'error' => 'Forbidden: Super Admin role required.'), 403);
}

/**
 * Helper to load saved Mikhmon routers safely with Group info matching Router List (admin only).
 */
function ngwVaultLoadSavedRouters() {
    $cfgPath = dirname(__DIR__) . '/include/config.php';
    if (!is_file($cfgPath)) {
        return array('routers' => array(), 'groups' => array());
    }
    $data = array();
    include $cfgPath;
    if (!isset($data) || !is_array($data)) {
        return array('routers' => array(), 'groups' => array());
    }
    $list = array();
    $groups = array();
    foreach ($data as $ses => $vals) {
        if ($ses === 'mikhmon' || !is_array($vals) || count($vals) < 4) {
            continue;
        }
        if (function_exists('canAccessRouterSession') && !canAccessRouterSession($ses)) {
            continue;
        }
        $ip = (strpos((string)$vals[1], '!') !== false) ? trim(explode('!', (string)$vals[1], 2)[1]) : trim((string)$vals[1]);
        $usr = (strpos((string)$vals[2], '@|@') !== false) ? trim(explode('@|@', (string)$vals[2], 2)[1]) : trim((string)$vals[2]);
        $pwd = (strpos((string)$vals[3], '#|#') !== false) ? explode('#|#', (string)$vals[3], 2)[1] : (string)$vals[3];
        $hs = (isset($vals[4]) && strpos((string)$vals[4], '%') !== false) ? trim(explode('%', (string)$vals[4], 2)[1]) : (string)$ses;
        if (($ses === 'new' || preg_match('/^new-\d+$/', (string)$ses)) && $ip === '' && $usr === '' && $hs === '') {
            continue;
        }
        if ($hs === '') {
            $hs = (string)$ses;
        }
        $dispGroup = function_exists('getRouterDisplaySessionName') ? getRouterDisplaySessionName($ses) : (string)$ses;
        $groupKey = function_exists('mb_strtolower') ? mb_strtolower($dispGroup, 'UTF-8') : strtolower($dispGroup);
        if (!isset($groups[$groupKey])) {
            $groups[$groupKey] = array('key' => $groupKey, 'label' => $dispGroup, 'count' => 0);
        }
        $groups[$groupKey]['count']++;

        $list[$ses] = array(
            'session' => (string)$ses,
            'hs_name' => $hs,
            'label' => ($hs !== '' && strcasecmp($hs, $dispGroup) !== 0) ? ($hs . ' (' . $dispGroup . ')') : $dispGroup,
            'group_key' => $groupKey,
            'group_label' => $dispGroup,
            'host' => $ip,
            'user' => $usr,
            'pass_enc' => $pwd,
        );
    }
    uasort($groups, function ($a, $b) {
        if ($a['count'] !== $b['count']) {
            return ($b['count'] - $a['count']);
        }
        return strnatcasecmp($a['label'], $b['label']);
    });
    return array('routers' => $list, 'groups' => array_values($groups));
}

switch ($action) {
    case 'list': {
        $relPath = (string)($_REQUEST['path'] ?? '');
        if ($isStorageMode && $storageUser !== null) {
            $listing = ngwStorageListVisibleDir($storageUser, $relPath, true);
            if ($listing === null) {
                ngwVaultJson(array('ok' => false, 'error' => 'Folder not found or access denied.'), 403);
            }
            $usedBytes = ngwStorageGetUserUsageBytes($storageUser);
        } else {
            $listing = ngwVaultListDir($rootDir, $relPath, true);
            if ($listing === null) {
                ngwVaultJson(array('ok' => false, 'error' => 'Invalid or missing directory path.'), 400);
            }
            $usedBytes = ngwVaultDirSize($rootDir);
        }
        $resp = array(
            'ok' => true,
            'path' => $listing['path'],
            'items' => $listing['items'],
            'dir_size' => $listing['total_size'],
            'dir_size_human' => $listing['total_size_human'],
            'used_bytes' => $usedBytes,
            'used_human' => ngwVaultFormatBytes($usedBytes),
            'quota_mb' => $quotaMb,
            'quota_human' => $quotaMb > 0 ? ($quotaMb . ' MB') : 'Unlimited',
            'can_write' => $canWrite,
            'role' => $isStorageMode && $storageUser !== null ? ngwStorageNormalizeRole($storageUser['role'] ?? 'admin') : 'super_admin',
            'is_super_admin' => $isStorageSuperAdmin,
            'scope' => $scope,
        );
        if ($isAdminScope || $isStorageSuperAdmin) {
            $resp['disk'] = ngwVaultDiskStats();
        }
        ngwVaultJson($resp);
    }

    case 'mkdir': {
        if (!$canWrite) {
            ngwVaultJson(array('ok' => false, 'error' => 'Read-only permission.'), 403);
        }
        $parentRel = (string)($_POST['path'] ?? '');
        $folderName = ngwVaultSanitizeFilename($_POST['name'] ?? '');
        if ($folderName === '') {
            ngwVaultJson(array('ok' => false, 'error' => 'Invalid folder name.'), 400);
        }
        $parentResolved = ngwVaultResolvePath($rootDir, $parentRel, false);
        if ($parentResolved === null || !is_dir($parentResolved['abs'])) {
            ngwVaultJson(array('ok' => false, 'error' => 'Parent folder not found.'), 400);
        }
        $targetRel = ($parentResolved['rel'] === '') ? $folderName : ($parentResolved['rel'] . '/' . $folderName);
        if ($isStorageMode && $storageUser !== null) {
            $isTop = ($parentResolved['rel'] === '');
            if (!ngwStorageCanAccessRelPath($storageUser, $targetRel, $isTop ? 'create' : 'write')) {
                ngwVaultJson(array('ok' => false, 'error' => 'Access denied or folder name reserved.'), 403);
            }
            if ($isTop && ngwStorageTopItemExistsCaseInsensitive($folderName) !== false) {
                ngwVaultJson(array('ok' => false, 'error' => 'A file or folder with that name already exists.'), 409);
            }
        }
        $targetResolved = ngwVaultResolvePath($rootDir, $targetRel, true);
        if ($targetResolved === null) {
            ngwVaultJson(array('ok' => false, 'error' => 'Invalid target path.'), 400);
        }
        if (file_exists($targetResolved['abs'])) {
            ngwVaultJson(array('ok' => false, 'error' => 'A file or folder with that name already exists.'), 409);
        }
        if (!@mkdir($targetResolved['abs'], 0750)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Failed to create folder.'), 500);
        }
        if ($isStorageMode && $storageUser !== null && $parentResolved['rel'] === '') {
            ngwStorageRegisterCreatedTopItem($folderName, $storageUser, true);
        }
        ngwVaultJson(array('ok' => true, 'path' => $targetResolved['rel'], 'name' => $folderName));
    }

    case 'upload': {
        if (!$canWrite) {
            ngwVaultJson(array('ok' => false, 'error' => 'Read-only permission.'), 403);
        }
        $parentRel = (string)($_POST['path'] ?? '');
        $parentResolved = ngwVaultResolvePath($rootDir, $parentRel, false);
        if ($parentResolved === null || !is_dir($parentResolved['abs'])) {
            ngwVaultJson(array('ok' => false, 'error' => 'Target folder not found.'), 400);
        }
        if ($isStorageMode && $storageUser !== null && $parentResolved['rel'] !== '') {
            if (!ngwStorageCanAccessRelPath($storageUser, $parentResolved['rel'], 'write')) {
                ngwVaultJson(array('ok' => false, 'error' => 'Access denied to target folder.'), 403);
            }
        }

        $filesToProcess = array();
        if (!empty($_FILES['files']) && is_array($_FILES['files']['name'])) {
            $count = count($_FILES['files']['name']);
            for ($i = 0; $i < $count; $i++) {
                $filesToProcess[] = array(
                    'name' => $_FILES['files']['name'][$i],
                    'tmp_name' => $_FILES['files']['tmp_name'][$i],
                    'error' => $_FILES['files']['error'][$i],
                    'size' => $_FILES['files']['size'][$i],
                );
            }
        } elseif (!empty($_FILES['file']) && is_array($_FILES['file'])) {
            $filesToProcess[] = $_FILES['file'];
        }

        if (empty($filesToProcess)) {
            ngwVaultJson(array('ok' => false, 'error' => 'No files received.'), 400);
        }

        $uploaded = array();
        $errors = array();
        foreach ($filesToProcess as $f) {
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $errors[] = ($f['name'] ?? 'file') . ': upload error #' . (int)($f['error'] ?? -1);
                continue;
            }
            $safeName = ngwVaultSanitizeFilename($f['name'] ?? '');
            if ($safeName === '') {
                $errors[] = 'Invalid filename skipped.';
                continue;
            }
            $sz = (int)($f['size'] ?? 0);
            if ($sz > NGW_VAULT_MAX_UPLOAD_BYTES) {
                $errors[] = $safeName . ': exceeds max file size.';
                continue;
            }
            if ($isStorageMode && $storageUser !== null) {
                if (!ngwStorageCheckQuota($storageUser, $quotaMb, $sz)) {
                    $errors[] = $safeName . ': storage quota exceeded.';
                    continue;
                }
            } elseif (!ngwVaultCheckQuota($rootDir, $quotaMb, $sz)) {
                $errors[] = $safeName . ': storage quota exceeded.';
                continue;
            }
            $targetRel = ($parentResolved['rel'] === '') ? $safeName : ($parentResolved['rel'] . '/' . $safeName);
            $isTop = ($parentResolved['rel'] === '');
            if ($isStorageMode && $storageUser !== null) {
                if (!ngwStorageCanAccessRelPath($storageUser, $targetRel, $isTop ? 'create' : 'write')) {
                    $errors[] = $safeName . ': access denied or name reserved.';
                    continue;
                }
            }
            $targetResolved = ngwVaultResolvePath($rootDir, $targetRel, true);
            if ($targetResolved === null || is_dir($targetResolved['abs'])) {
                $errors[] = $safeName . ': invalid destination.';
                continue;
            }
            $existedBefore = is_file($targetResolved['abs']);
            if (!is_uploaded_file($f['tmp_name']) || !@move_uploaded_file($f['tmp_name'], $targetResolved['abs'])) {
                $errors[] = $safeName . ': failed to save file.';
                continue;
            }
            @chmod($targetResolved['abs'], 0640);
            if ($isStorageMode && $storageUser !== null && $isTop && !$existedBefore) {
                ngwStorageRegisterCreatedTopItem($safeName, $storageUser, false);
            }
            $uploaded[] = array('name' => $safeName, 'path' => $targetResolved['rel'], 'size' => $sz);
        }

        if (empty($uploaded) && !empty($errors)) {
            ngwVaultJson(array('ok' => false, 'error' => implode('; ', $errors), 'errors' => $errors), 400);
        }
        ngwVaultJson(array('ok' => true, 'uploaded' => $uploaded, 'errors' => $errors));
    }

    case 'download': {
        $relPath = (string)($_GET['path'] ?? '');
        if ($isStorageMode && $storageUser !== null && !ngwStorageCanAccessRelPath($storageUser, $relPath, 'read')) {
            http_response_code(403);
            exit('Access denied.');
        }
        $resolved = ngwVaultResolvePath($rootDir, $relPath, false);
        if ($resolved === null || !is_file($resolved['abs'])) {
            http_response_code(404);
            exit('File not found.');
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $fname = basename($resolved['abs']);
        $safeFname = preg_replace('/["\r\n\\\\]/', '_', $fname);
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $safeFname . '"; filename*=UTF-8\'\'' . rawurlencode($fname));
        header('Content-Length: ' . (int)@filesize($resolved['abs']));
        $fp = @fopen($resolved['abs'], 'rb');
        if ($fp) {
            while (!feof($fp)) {
                echo fread($fp, 65536);
                flush();
            }
            fclose($fp);
        }
        exit;
    }

    case 'download_zip': {
        if (!class_exists('ZipArchive')) {
            ngwVaultJson(array('ok' => false, 'error' => 'ZIP extension is not available on this server.'), 501);
        }
        $relPath = (string)($_GET['path'] ?? '');
        if ($isStorageMode && $storageUser !== null && !ngwStorageCanAccessRelPath($storageUser, $relPath, 'read')) {
            http_response_code(403);
            exit('Access denied.');
        }
        $resolved = ngwVaultResolvePath($rootDir, $relPath, false);
        if ($resolved === null || !is_dir($resolved['abs'])) {
            http_response_code(404);
            exit('Folder not found.');
        }
        $zipTmp = tempnam(sys_get_temp_dir(), 'ngw_vzip_');
        if ($zipTmp === false) {
            http_response_code(500);
            exit('Cannot create temporary archive.');
        }
        @unlink($zipTmp);
        $zip = new ZipArchive();
        if ($zip->open($zipTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($zipTmp);
            http_response_code(500);
            exit('Unable to initialize ZIP.');
        }
        $baseDir = $resolved['abs'];
        $vaultReal = realpath(ngwVaultBaseDir());
        $stCfg = ($isStorageMode && $storageUser !== null) ? ngwStorageLoadConfig() : null;
        $isAtStorageRoot = ($isStorageMode && $resolved['rel'] === '');
        $roleNow = ($storageUser !== null) ? ngwStorageNormalizeRole($storageUser['role'] ?? 'admin') : 'super_admin';

        $dirIt = new RecursiveDirectoryIterator($baseDir, RecursiveDirectoryIterator::SKIP_DOTS);
        $filterIt = new RecursiveCallbackFilterIterator($dirIt, function ($current) use ($baseDir, $isAtStorageRoot, $roleNow, $storageUser, $stCfg, $vaultReal) {
            $abs = $current->getPathname();
            if (is_link($abs)) return false;
            $bn = $current->getFilename();
            $parentIsVaultRoot = ($vaultReal !== false && dirname($abs) === $vaultReal);
            if (ngwVaultIsHiddenEntry($bn, $parentIsVaultRoot, true)) return false;
            if ($isAtStorageRoot && $roleNow !== 'super_admin' && dirname($abs) === $baseDir) {
                return ngwStorageIsTopItemVisibleToUser($storageUser, $bn, $stCfg);
            }
            return true;
        });
        $it = new RecursiveIteratorIterator($filterIt, RecursiveIteratorIterator::SELF_FIRST);
        $count = 0;
        foreach ($it as $item) {
            $abs = $item->getPathname();
            if (is_link($abs)) continue;
            $localName = ltrim(str_replace('\\', '/', substr($abs, strlen($baseDir))), '/');
            if ($localName === '') continue;
            if ($item->isDir()) {
                $zip->addEmptyDir($localName);
            } elseif ($item->isFile()) {
                $zip->addFile($abs, $localName);
                $count++;
            }
        }
        if ($count === 0) {
            $zip->addFromString('README.txt', "Empty folder.\n");
        }
        $zip->close();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $zipName = ($resolved['rel'] === '' ? 'storage-server' : basename($resolved['abs'])) . '_' . date('Y-m-d') . '.zip';
        $safeZipName = preg_replace('/[^A-Za-z0-9._-]/', '_', $zipName);
        header('Content-Type: application/zip');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $safeZipName . '"');
        header('Content-Length: ' . (int)@filesize($zipTmp));
        readfile($zipTmp);
        @unlink($zipTmp);
        exit;
    }

    case 'preview': {
        $relPath = (string)($_GET['path'] ?? '');
        if ($isStorageMode && $storageUser !== null && !ngwStorageCanAccessRelPath($storageUser, $relPath, 'read')) {
            ngwVaultJson(array('ok' => false, 'error' => 'Access denied.'), 403);
        }
        $resolved = ngwVaultResolvePath($rootDir, $relPath, false);
        if ($resolved === null || !is_file($resolved['abs'])) {
            ngwVaultJson(array('ok' => false, 'error' => 'File not found.'), 404);
        }
        $ext = strtolower(pathinfo($resolved['abs'], PATHINFO_EXTENSION));
        if (!ngwVaultIsPreviewableExt($ext)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Preview is only available for text/script files.'), 400);
        }
        $sz = (int)@filesize($resolved['abs']);
        if ($sz > NGW_VAULT_MAX_PREVIEW_BYTES) {
            ngwVaultJson(array('ok' => false, 'error' => 'File is too large for inline preview. Download instead.'), 400);
        }
        $content = @file_get_contents($resolved['abs']);
        ngwVaultJson(array(
            'ok' => true,
            'name' => basename($resolved['abs']),
            'path' => $resolved['rel'],
            'size' => $sz,
            'size_human' => ngwVaultFormatBytes($sz),
            'content' => ($content === false ? '' : $content),
        ));
    }

    case 'rename': {
        if (!$canWrite) {
            ngwVaultJson(array('ok' => false, 'error' => 'Read-only permission.'), 403);
        }
        $relPath = (string)($_POST['path'] ?? '');
        $newName = ngwVaultSanitizeFilename($_POST['new_name'] ?? '');
        if ($newName === '') {
            ngwVaultJson(array('ok' => false, 'error' => 'Invalid new name.'), 400);
        }
        if ($isStorageMode && $storageUser !== null && !ngwStorageCanAccessRelPath($storageUser, $relPath, 'rename')) {
            ngwVaultJson(array('ok' => false, 'error' => 'You cannot rename this folder.'), 403);
        }
        $src = ngwVaultResolvePath($rootDir, $relPath, false);
        if ($src === null || $src['rel'] === '') {
            ngwVaultJson(array('ok' => false, 'error' => 'Source item not found.'), 404);
        }
        $parentRel = (strpos($src['rel'], '/') !== false) ? substr($src['rel'], 0, strrpos($src['rel'], '/')) : '';
        $dstRel = ($parentRel === '') ? $newName : ($parentRel . '/' . $newName);
        if ($isStorageMode && $storageUser !== null && $parentRel === '') {
            if (ngwStorageTopItemExistsCaseInsensitive($newName) !== false) {
                ngwVaultJson(array('ok' => false, 'error' => 'An item with that name already exists.'), 409);
            }
        }
        $dst = ngwVaultResolvePath($rootDir, $dstRel, true);
        if ($dst === null) {
            ngwVaultJson(array('ok' => false, 'error' => 'Invalid destination path.'), 400);
        }
        if (file_exists($dst['abs'])) {
            ngwVaultJson(array('ok' => false, 'error' => 'An item with that name already exists.'), 409);
        }
        if (!@rename($src['abs'], $dst['abs'])) {
            ngwVaultJson(array('ok' => false, 'error' => 'Rename failed.'), 500);
        }
        if ($isStorageMode && $parentRel === '') {
            ngwStorageHandleRenameTopItem($src['rel'], $newName);
        }
        ngwVaultJson(array('ok' => true, 'path' => $dst['rel'], 'name' => $newName));
    }

    case 'delete': {
        if (!$canWrite) {
            ngwVaultJson(array('ok' => false, 'error' => 'Read-only permission.'), 403);
        }
        $paths = array();
        if (!empty($_POST['paths']) && is_array($_POST['paths'])) {
            $paths = $_POST['paths'];
        } elseif (!empty($_POST['path'])) {
            $paths = array((string)$_POST['path']);
        }
        if (empty($paths)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Nothing selected to delete.'), 400);
        }
        $deleted = 0;
        $denied = 0;
        foreach ($paths as $p) {
            $pStr = (string)$p;
            if ($isStorageMode && $storageUser !== null && !ngwStorageCanAccessRelPath($storageUser, $pStr, 'delete')) {
                $denied++;
                continue;
            }
            $norm = ngwVaultNormalizeRelPath($pStr);
            if (ngwVaultDeleteRecursive($rootDir, $pStr)) {
                $deleted++;
                if ($isStorageMode && $norm !== null && $norm !== '' && strpos($norm, '/') === false) {
                    ngwStorageHandleDeleteTopItem($norm);
                }
            }
        }
        if ($deleted === 0) {
            $errMsg = $denied > 0 ? 'Shared Super Admin folders cannot be deleted by Admin.' : 'Unable to delete selected item(s).';
            ngwVaultJson(array('ok' => false, 'error' => $errMsg), $denied > 0 ? 403 : 400);
        }
        ngwVaultJson(array('ok' => true, 'deleted' => $deleted));
    }

    case 'get_config': {
        $cfg = ngwVaultLoadConfig();
        $baseUrl = ngwVaultBaseUrl();
        $loaded = ngwVaultLoadSavedRouters();
        $routerList = array();
        foreach ($loaded['routers'] as $r) {
            $routerList[] = array(
                'session' => $r['session'],
                'hs_name' => $r['hs_name'],
                'label' => $r['label'],
                'group_key' => $r['group_key'],
                'group_label' => $r['group_label'],
                'host' => $r['host'],
            );
        }
        $gen = ngwVaultGenerateAutoBackupScript(array(
            'ros_version' => $cfg['default_ros_version'],
            'schedule_time' => $cfg['schedule_time'],
            'base_url' => $baseUrl,
            'push_token' => $cfg['push_token'],
            'mode' => 'https',
        ));
        ngwVaultJson(array(
            'ok' => true,
            'config' => array(
                'push_token' => $cfg['push_token'],
                'backup_root_folder' => $cfg['backup_root_folder'],
                'schedule_time' => $cfg['schedule_time'],
                'retention_days' => $cfg['retention_days'],
                'default_ros_version' => $cfg['default_ros_version'],
            ),
            'urls' => array(
                'base' => $baseUrl,
                'push' => $baseUrl . '/backup/mikrotik_push.php',
                'webdav' => $baseUrl . '/backup/webdav.php',
                'portal' => $baseUrl . '/backup/portal.php',
            ),
            'groups' => $loaded['groups'],
            'routers' => $routerList,
            'disk' => ngwVaultDiskStats(),
            'script' => $gen['script'],
        ));
    }

    case 'save_config': {
        $cfg = ngwVaultLoadConfig();
        $time = trim((string)($_POST['schedule_time'] ?? $cfg['schedule_time']));
        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time .= ':00';
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $time)) {
            $cfg['schedule_time'] = $time;
        }
        $cfg['retention_days'] = max(0, min(3650, (int)($_POST['retention_days'] ?? $cfg['retention_days'])));
        $cfg['default_ros_version'] = (($_POST['default_ros_version'] ?? '') === 'v6') ? 'v6' : 'v7';
        if (!ngwVaultSaveConfig($cfg)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Failed to save configuration.'), 500);
        }
        ngwVaultJson(array('ok' => true, 'config' => array(
            'push_token' => $cfg['push_token'],
            'backup_root_folder' => $cfg['backup_root_folder'],
            'schedule_time' => $cfg['schedule_time'],
            'retention_days' => $cfg['retention_days'],
            'default_ros_version' => $cfg['default_ros_version'],
        )));
    }

    case 'rotate_token': {
        $cfg = ngwVaultLoadConfig();
        $cfg['push_token'] = ngwVaultGenerateToken(24);
        if (!ngwVaultSaveConfig($cfg)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Failed to rotate push token.'), 500);
        }
        ngwVaultJson(array('ok' => true, 'push_token' => $cfg['push_token']));
    }

    case 'generate_script': {
        $cfg = ngwVaultLoadConfig();
        $baseUrl = trim((string)($_POST['base_url'] ?? ''));
        if ($baseUrl === '' || !preg_match('#^https?://[A-Za-z0-9._:\-\[\]/]+$#', $baseUrl)) {
            $baseUrl = ngwVaultBaseUrl();
        }
        $time = trim((string)($_POST['schedule_time'] ?? $cfg['schedule_time']));
        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time .= ':00';
        }
        $gen = ngwVaultGenerateAutoBackupScript(array(
            'ros_version' => (string)($_POST['ros_version'] ?? $cfg['default_ros_version']),
            'schedule_time' => $time,
            'base_url' => $baseUrl,
            'push_token' => $cfg['push_token'],
            'mode' => (string)($_POST['mode'] ?? 'https'),
            'ftp_host' => (string)($_POST['ftp_host'] ?? ''),
            'ftp_port' => (int)($_POST['ftp_port'] ?? 21),
            'ftp_user' => (string)($_POST['ftp_user'] ?? 'backup'),
            'ftp_pass' => (string)($_POST['ftp_pass'] ?? ''),
            'ftp_path' => (string)($_POST['ftp_path'] ?? $cfg['backup_root_folder']),
        ));
        ngwVaultJson(array('ok' => true, 'script' => $gen['script'], 'schedule_time' => $gen['schedule_time']));
    }

    case 'install_schedule': {
        $routerSession = trim((string)($_POST['router_session'] ?? ''));
        $loaded = ngwVaultLoadSavedRouters();
        $routers = $loaded['routers'];
        if ($routerSession === '' || !isset($routers[$routerSession])) {
            ngwVaultJson(array('ok' => false, 'error' => 'Selected router not found.'), 400);
        }
        $r = $routers[$routerSession];
        $cfg = ngwVaultLoadConfig();
        $mode = (($_POST['mode'] ?? 'https') === 'ftp') ? 'ftp' : 'https';
        $baseUrl = trim((string)($_POST['base_url'] ?? ''));
        if ($baseUrl === '' || !preg_match('#^https?://#', $baseUrl)) {
            $baseUrl = ngwVaultBaseUrl();
        }
        $ftpHost = trim((string)($_POST['ftp_host'] ?? ''));
        if ($mode === 'ftp' && $ftpHost === '') {
            ngwVaultJson(array('ok' => false, 'error' => 'FTP Server IP / Host is required when Upload Mode is set to FTP Upload.'), 400);
        }

        $time = trim((string)($_POST['schedule_time'] ?? $cfg['schedule_time']));
        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time .= ':00';
        }
        $gen = ngwVaultGenerateAutoBackupScript(array(
            'ros_version' => (string)($_POST['ros_version'] ?? $cfg['default_ros_version']),
            'schedule_time' => $time,
            'base_url' => $baseUrl,
            'push_token' => $cfg['push_token'],
            'mode' => $mode,
            'ftp_host' => $ftpHost,
            'ftp_port' => (int)($_POST['ftp_port'] ?? 21),
            'ftp_user' => (string)($_POST['ftp_user'] ?? 'backup'),
            'ftp_pass' => (string)($_POST['ftp_pass'] ?? ''),
            'ftp_path' => (string)($_POST['ftp_path'] ?? $cfg['backup_root_folder']),
        ));

        require_once dirname(__DIR__) . '/lib/routeros_api.class.php';

        $API = new RouterosAPI();
        $API->debug = false;
        $API->timeout = 8;
        $API->attempts = 1;
        if (!$API->connect($r['host'], $r['user'], decrypt($r['pass_enc']))) {
            ngwVaultJson(array('ok' => false, 'error' => 'Could not connect to router ' . $r['label'] . ' (' . $r['host'] . '). Check router IP, API port, or firewall.'), 502);
        }

        $trapMsg = function ($resp) {
            if (is_array($resp) && isset($resp['!trap'][0]['message'])) {
                return trim((string)$resp['!trap'][0]['message']);
            }
            return '';
        };

        $oldScripts = $API->comm('/system/script/print', array('?name' => 'nextgan-auto-backup'));
        if (is_array($oldScripts)) {
            foreach ($oldScripts as $idx => $os) {
                if ($idx !== '!trap' && !empty($os['.id'])) {
                    $API->comm('/system/script/remove', array('.id' => $os['.id']));
                }
            }
        }
        $oldScheds = $API->comm('/system/scheduler/print', array('?name' => 'nextgan-auto-backup'));
        if (is_array($oldScheds)) {
            foreach ($oldScheds as $idx => $os) {
                if ($idx !== '!trap' && !empty($os['.id'])) {
                    $API->comm('/system/scheduler/remove', array('.id' => $os['.id']));
                }
            }
        }

        $scrAdd = $API->comm('/system/script/add', array(
            'name' => 'nextgan-auto-backup',
            'policy' => 'ftp,read,write,policy,test,sensitive',
            'source' => $gen['ros_script_source'],
        ));
        $scrErr = $trapMsg($scrAdd);
        if ($scrErr !== '') {
            $API->disconnect();
            ngwVaultJson(array('ok' => false, 'error' => 'RouterOS rejected /system/script/add: ' . $scrErr), 422);
        }

        $schAdd = $API->comm('/system/scheduler/add', array(
            'name' => 'nextgan-auto-backup',
            'start-time' => $gen['schedule_time'],
            'interval' => '1d',
            'policy' => 'ftp,read,write,policy,test,sensitive',
            'on-event' => '/system script run nextgan-auto-backup',
            'comment' => 'NextGan Daily Auto Backup',
        ));
        $schErr = $trapMsg($schAdd);
        if ($schErr !== '') {
            $API->disconnect();
            ngwVaultJson(array('ok' => false, 'error' => 'Script was added, but RouterOS rejected /system/scheduler/add: ' . $schErr), 422);
        }

        $chkScript = $API->comm('/system/script/print', array('?name' => 'nextgan-auto-backup'));
        $chkSched = $API->comm('/system/scheduler/print', array('?name' => 'nextgan-auto-backup'));
        $API->disconnect();

        $hasScript = (is_array($chkScript) && !empty($chkScript[0]['.id']));
        $hasSched = (is_array($chkSched) && !empty($chkSched[0]['.id']));
        if (!$hasScript || !$hasSched) {
            ngwVaultJson(array(
                'ok' => false,
                'verified' => false,
                'error' => 'Push verification failed: could not confirm both script (' . ($hasScript ? 'OK' : 'Missing') . ') and scheduler (' . ($hasSched ? 'OK' : 'Missing') . ') on ' . $r['label'] . '. Check API user permissions (write, policy, sensitive).',
            ), 500);
        }

        $warning = '';
        if ($mode === 'https' && preg_match('#^https?://(localhost|127\.\d+\.\d+\.\d+|0\.0\.0\.0|\[::1\]|::1)(:|/|$)#i', $baseUrl)) {
            $warning = 'Script & scheduler were installed on ' . $r['label'] . ', BUT Server Base URL (' . $baseUrl . ') points to localhost — an external MikroTik router cannot reach localhost. Open this panel from your public VPS URL or change Server Base URL before pushing again.';
        }

        ngwVaultJson(array(
            'ok' => true,
            'verified' => true,
            'warning' => $warning,
            'router' => $r['label'],
            'schedule_time' => $gen['schedule_time'],
            'mode' => $mode,
            'base_url' => $baseUrl,
            'message' => 'Daily auto-backup schedule (' . $gen['schedule_time'] . ', ' . strtoupper($mode) . ') installed and verified on ' . $r['label'] . '.',
        ));
    }

    case 'pull_backup_now': {
        $routerSession = trim((string)($_POST['router_session'] ?? ''));
        $loaded = ngwVaultLoadSavedRouters();
        $routers = $loaded['routers'];
        if ($routerSession === '' || !isset($routers[$routerSession])) {
            ngwVaultJson(array('ok' => false, 'error' => 'Selected router not found.'), 400);
        }
        $r = $routers[$routerSession];

        require_once dirname(__DIR__) . '/lib/routeros_api.class.php';

        $API = new RouterosAPI();
        $API->debug = false;
        $API->timeout = 12;
        $API->attempts = 1;
        if (!$API->connect($r['host'], $r['user'], decrypt($r['pass_enc']))) {
            ngwVaultJson(array('ok' => false, 'error' => 'Could not connect to router ' . $r['label'] . ' (' . $r['host'] . ').'), 502);
        }

        $trapMsg = function ($resp) {
            if (is_array($resp) && isset($resp['!trap'][0]['message'])) {
                return trim((string)$resp['!trap'][0]['message']);
            }
            return '';
        };

        $idRes = $API->comm('/system/identity/print');
        $identity = (is_array($idRes) && !empty($idRes[0]['name'])) ? (string)$idRes[0]['name'] : $r['session'];
        $safeId = ngwVaultSanitizeIdentity($identity);
        $tmpName = 'ngw_pull_' . substr(md5($safeId . microtime(true)), 0, 8);

        $bRes = $API->comm('/system/backup/save', array('name' => $tmpName, 'dont-encrypt' => 'yes'));
        $eRes = $API->comm('/export', array('file' => $tmpName));
        $eErr = $trapMsg($eRes);
        if ($eErr !== '') {
            $API->disconnect();
            ngwVaultJson(array('ok' => false, 'error' => 'RouterOS /export failed: ' . $eErr), 422);
        }
        sleep(2);

        $rscContent = '';
        $files = $API->comm('/file/print', array('?name' => $tmpName . '.rsc'));
        if (is_array($files) && !empty($files[0]['contents'])) {
            $rscContent = (string)$files[0]['contents'];
        }
        if (is_array($files) && !empty($files[0]['.id'])) {
            $API->comm('/file/remove', array('.id' => $files[0]['.id']));
        }
        $bFiles = $API->comm('/file/print', array('?name' => $tmpName . '.backup'));
        if (is_array($bFiles) && !empty($bFiles[0]['.id'])) {
            $API->comm('/file/remove', array('.id' => $bFiles[0]['.id']));
        }
        $API->disconnect();

        if ($rscContent === '') {
            ngwVaultJson(array(
                'ok' => false,
                'error' => 'The router config (.rsc) exceeded RouterOS API 4KB inline read limit, so it could not be pulled directly over API. Enable Auto Backup (HTTPS Push or FTP Upload for large routers) to receive backups reliably.',
            ), 500);
        }

        $stored = ngwVaultStoreMikrotikBackup($safeId, 'rsc', $rscContent, false);
        if (!$stored['ok']) {
            ngwVaultJson(array('ok' => false, 'error' => $stored['error']), 500);
        }
        ngwVaultJson(array(
            'ok' => true,
            'message' => 'Backup pulled from ' . $safeId . ' and saved to ' . $stored['path'] . ' (' . $stored['size_human'] . ').',
            'stored' => $stored,
        ));
    }

    case 'storage_folders': {
        $baseUrl = ngwVaultBaseUrl();
        $folders = ngwVaultListStorageFolders();
        if ($storageUser !== null && ngwStorageNormalizeRole($storageUser['role'] ?? 'admin') !== 'super_admin') {
            $stCfg = ngwStorageLoadConfig();
            $filtered = array();
            foreach ($folders as $f) {
                if (ngwStorageIsTopItemVisibleToUser($storageUser, $f['name'], $stCfg)) {
                    $filtered[] = $f;
                }
            }
            $folders = $filtered;
        }
        ngwVaultJson(array(
            'ok' => true,
            'storage_root' => '',
            'folders' => $folders,
            'urls' => array(
                'base' => $baseUrl,
                'webdav' => $baseUrl . '/backup/webdav.php',
                'portal' => $baseUrl . '/backup/portal.php',
            ),
            'disk' => ngwVaultDiskStats(),
            'is_super_admin' => $isStorageSuperAdmin,
        ));
    }

    case 'users_list': {
        $cfg = ngwStorageLoadConfig();
        $out = array();
        foreach ($cfg['users'] as $u) {
            $role = ngwStorageNormalizeRole($u['role'] ?? 'admin');
            $allowed = ($role === 'super_admin') ? array() : ngwStorageCleanFolderList($u['allowed_folders'] ?? array());
            $used = ngwStorageGetUserUsageBytes($u);
            $out[] = array(
                'id' => $u['id'] ?? '',
                'username' => $u['username'] ?? '',
                'role' => $role,
                'allowed_folders' => $allowed,
                'quota_mb' => (int)($u['quota_mb'] ?? 0),
                'can_write' => !empty($u['can_write']),
                'webdav_enabled' => !empty($u['webdav_enabled']),
                'active' => !empty($u['active']),
                'used_bytes' => $used,
                'used_human' => ngwVaultFormatBytes($used),
                'created_at' => $u['created_at'] ?? '',
            );
        }
        ngwVaultJson(array('ok' => true, 'users' => $out, 'folders' => ngwVaultListStorageFolders()));
    }

    case 'user_save': {
        $cfg = ngwStorageLoadConfig();
        $editId = trim((string)($_POST['id'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = ngwStorageNormalizeRole($_POST['role'] ?? 'admin');
        $quotaMb = max(0, min(10485760, (int)($_POST['quota_mb'] ?? 0)));
        $canWriteFlag = !empty($_POST['can_write']) && $_POST['can_write'] !== '0';
        $webdavFlag = !empty($_POST['webdav_enabled']) && $_POST['webdav_enabled'] !== '0';
        $activeFlag = !isset($_POST['active']) || ($_POST['active'] !== '0' && $_POST['active'] !== '');

        if (!preg_match('/^[A-Za-z0-9._-]{3,32}$/', $username)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Username must be 3-32 characters (letters, numbers, dot, underscore, hyphen).'), 400);
        }

        // Check duplicate username
        foreach ($cfg['users'] as $u) {
            if (strtolower($u['username']) === strtolower($username) && ($u['id'] ?? '') !== $editId) {
                ngwVaultJson(array('ok' => false, 'error' => 'Username already exists.'), 409);
            }
        }

        $allowedFolders = array();
        if ($role === 'admin') {
            $rawList = array();
            if (!empty($_POST['allowed_folders']) && is_array($_POST['allowed_folders'])) {
                $rawList = $_POST['allowed_folders'];
            } elseif (!empty($_POST['folder'])) {
                $rawList = array((string)$_POST['folder']);
            }
            $newFoldersRaw = trim((string)($_POST['new_folders'] ?? ''));
            if ($newFoldersRaw !== '') {
                foreach (explode(',', $newFoldersRaw) as $nf) {
                    $nf = trim($nf);
                    if ($nf !== '') {
                        $rawList[] = $nf;
                    }
                }
            }
            foreach ($rawList as $rf) {
                if (ngwVaultIsReservedBackupPath($rf)) {
                    ngwVaultJson(array('ok' => false, 'error' => 'Reserved path cannot be assigned.'), 400);
                }
            }
            $allowedFolders = ngwStorageCleanFolderList($rawList);
            $storageAbs = ngwStorageRootAbs();
            if ($storageAbs !== null) {
                foreach ($allowedFolders as $af) {
                    $dirAbs = $storageAbs . DIRECTORY_SEPARATOR . $af;
                    if (!is_dir($dirAbs)) {
                        @mkdir($dirAbs, 0750, true);
                    }
                    if (!isset($cfg['folders'][$af]) && ngwStorageFindFolderMetaCaseInsensitive($cfg, $af) === null) {
                        $cfg['folders'][$af] = array(
                            'name' => $af,
                            'type' => 'dir',
                            'created_by_id' => (string)($storageUser['id'] ?? ''),
                            'created_by_username' => (string)($storageUser['username'] ?? ''),
                            'created_by_role' => 'super_admin',
                            'created_at' => gmdate('c'),
                        );
                    }
                }
            }
        }

        $updated = false;
        if ($editId !== '') {
            foreach ($cfg['users'] as &$u) {
                if (($u['id'] ?? '') === $editId) {
                    $u['username'] = $username;
                    $u['role'] = $role;
                    $u['allowed_folders'] = $allowedFolders;
                    $u['quota_mb'] = $quotaMb;
                    $u['can_write'] = $canWriteFlag;
                    $u['webdav_enabled'] = $webdavFlag;
                    $u['active'] = $activeFlag;
                    if ($password !== '') {
                        if (strlen($password) < 6) {
                            ngwVaultJson(array('ok' => false, 'error' => 'Password must be at least 6 characters.'), 400);
                        }
                        $u['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                    }
                    $u['updated_at'] = gmdate('c');
                    $updated = true;
                    break;
                }
            }
            unset($u);
            if (!$updated) {
                ngwVaultJson(array('ok' => false, 'error' => 'User not found.'), 404);
            }
        } else {
            if (strlen($password) < 6) {
                ngwVaultJson(array('ok' => false, 'error' => 'Password must be at least 6 characters.'), 400);
            }
            $newUser = array(
                'id' => 'su_' . ngwVaultGenerateToken(8),
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'allowed_folders' => $allowedFolders,
                'quota_mb' => $quotaMb,
                'can_write' => $canWriteFlag,
                'webdav_enabled' => $webdavFlag,
                'active' => $activeFlag,
                'created_at' => gmdate('c'),
                'updated_at' => gmdate('c'),
            );
            $cfg['users'][] = $newUser;
        }

        if (!ngwStorageSaveConfig($cfg)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Failed to save user.'), 500);
        }
        ngwVaultJson(array(
            'ok' => true,
            'message' => $updated ? 'User updated.' : 'User created.',
            'role' => $role,
            'allowed_folders' => $allowedFolders,
        ));
    }

    case 'user_delete': {
        $id = trim((string)($_POST['id'] ?? ''));
        $cfg = ngwStorageLoadConfig();
        $found = null;
        $newUsers = array();
        foreach ($cfg['users'] as $u) {
            if (($u['id'] ?? '') === $id) {
                $found = $u;
            } else {
                $newUsers[] = $u;
            }
        }
        if ($found === null) {
            ngwVaultJson(array('ok' => false, 'error' => 'User not found.'), 404);
        }
        if ($scope === 'portal' && $storageUser !== null && ($storageUser['id'] ?? '') === $id) {
            ngwVaultJson(array('ok' => false, 'error' => 'You cannot delete the currently signed-in account.'), 400);
        }
        $cfg['users'] = $newUsers;
        if (!ngwStorageSaveConfig($cfg)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Failed to delete user.'), 500);
        }
        ngwVaultJson(array('ok' => true, 'message' => 'User deleted.'));
    }

    case 'user_toggle': {
        $id = trim((string)($_POST['id'] ?? ''));
        $cfg = ngwStorageLoadConfig();
        $toggled = false;
        $newActive = false;
        foreach ($cfg['users'] as &$u) {
            if (($u['id'] ?? '') === $id) {
                $u['active'] = empty($u['active']);
                $newActive = $u['active'];
                $u['updated_at'] = gmdate('c');
                $toggled = true;
                break;
            }
        }
        unset($u);
        if (!$toggled) {
            ngwVaultJson(array('ok' => false, 'error' => 'User not found.'), 404);
        }
        ngwStorageSaveConfig($cfg);
        ngwVaultJson(array('ok' => true, 'active' => $newActive));
    }

    default:
        ngwVaultJson(array('ok' => false, 'error' => 'Unknown action.'), 400);
}
