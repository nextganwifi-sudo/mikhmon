<?php
/**
 * NextGan MikroTik Server Backup API (/backup/api.php)
 * Strictly handles Server -> Backup UI (MikroTik Backups & Auto-Backup Router Tracker).
 * Enforces hasServerModuleAccess() and CSRF protection on every state-changing call.
 */

error_reporting(0);
@set_time_limit(0);
ob_start();
require_once dirname(__DIR__) . '/include/security.php';
require_once dirname(__DIR__) . '/include/reseller_acl.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
@session_start();

require_once __DIR__ . '/core.php';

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

if (empty($_SESSION['mikhmon']) || !function_exists('hasServerModuleAccess') || !hasServerModuleAccess()) {
    session_write_close();
    ngwVaultJson(array('ok' => false, 'error' => 'Server module permission required.'), 403);
}

$isSuperAdminBackup = function_exists('isMikhmonAdminStore') && isMikhmonAdminStore();
$action = trim((string)($_REQUEST['action'] ?? 'list'));
$csrfKey = 'ngw_backup_csrf';

$superAdminOnlyActions = array('save_config', 'rotate_token', 'prune_now');
if (!$isSuperAdminBackup && in_array($action, $superAdminOnlyActions, true)) {
    session_write_close();
    ngwVaultJson(array('ok' => false, 'error' => 'Super Admin permission required.'), 403);
}

ngwVaultEnsureInit();
$rootDir = ngwVaultBaseDir();
if ($rootDir === null || !is_dir($rootDir)) {
    session_write_close();
    ngwVaultJson(array('ok' => false, 'error' => 'Backup storage directory unavailable.'), 500);
}

$mutatingActions = array(
    'rename', 'delete', 'prune_now',
    'save_config', 'rotate_token', 'generate_script',
    'install_schedule', 'remove_schedule', 'check_router_status', 'pull_backup_now',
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

session_write_close();

/**
 * Ensures any browsed/acted relative path stays strictly inside MikroTik-Backups root.
 */
function ngwBackupConfineRelPath($relPath, $backupRoot, $allowRoot = true) {
    $norm = ngwVaultNormalizeRelPath($relPath);
    if ($norm === null) {
        return null;
    }
    if ($norm === '') {
        return $allowRoot ? $backupRoot : null;
    }
    if ($norm === $backupRoot) {
        return $allowRoot ? $backupRoot : null;
    }
    if (strpos($norm, $backupRoot . '/') === 0) {
        return $norm;
    }
    return $backupRoot . '/' . $norm;
}

/**
 * Builds lowercase map of router backup folder identities owned by the current admin.
 */
function ngwBackupGetAllowedIdentities(array $cfgGlobal) {
    $loaded = ngwVaultLoadSavedRouters();
    $enrolled = (isset($cfgGlobal['enrolled_routers']) && is_array($cfgGlobal['enrolled_routers'])) ? $cfgGlobal['enrolled_routers'] : array();
    $allowed = array();
    foreach ($loaded['routers'] as $ses => $r) {
        $cands = array(
            (string)$ses,
            (string)ngwVaultSanitizeIdentity($ses),
            (string)($r['hs_name'] ?? ''),
            (string)ngwVaultSanitizeIdentity($r['hs_name'] ?? ''),
        );
        foreach ($cands as $ck) {
            if ($ck !== '' && isset($enrolled[$ck]['identity'])) {
                $cands[] = (string)$enrolled[$ck]['identity'];
                $cands[] = (string)ngwVaultSanitizeIdentity($enrolled[$ck]['identity']);
            }
        }
        foreach ($cands as $idVal) {
            $idLow = strtolower(trim((string)$idVal));
            if ($idLow !== '') {
                $allowed[$idLow] = true;
            }
            $sanLow = strtolower(ngwVaultSanitizeIdentity($idVal));
            if ($sanLow !== '') {
                $allowed[$sanLow] = true;
            }
        }
    }
    return $allowed;
}

/**
 * Checks if a relative path under MikroTik-Backups is accessible to the current user.
 */
function ngwBackupIsRelPathAllowed($relPath, $backupRoot, array $allowedIds, $isSuperAdmin, $allowSharedDir = false) {
    if ($isSuperAdmin) {
        return true;
    }
    $norm = ngwVaultNormalizeRelPath($relPath);
    if ($norm === null) {
        return false;
    }
    if ($norm === $backupRoot) {
        return (bool)$allowSharedDir;
    }
    if (strpos($norm, $backupRoot . '/') !== 0) {
        return false;
    }
    $sub = substr($norm, strlen($backupRoot) + 1);
    if ($sub === '') {
        return (bool)$allowSharedDir;
    }
    $segs = explode('/', $sub);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $segs[0])) {
        if (count($segs) === 1) {
            return (bool)$allowSharedDir;
        }
        $idRaw = strtolower($segs[1]);
        $idSan = strtolower(ngwVaultSanitizeIdentity($segs[1]));
        return isset($allowedIds[$idRaw]) || isset($allowedIds[$idSan]);
    }
    $idRaw = strtolower($segs[0]);
    $idSan = strtolower(ngwVaultSanitizeIdentity($segs[0]));
    if (isset($allowedIds[$idRaw]) || isset($allowedIds[$idSan])) {
        return true;
    }
    if (count($segs) === 1 && strpos($segs[0], '_') !== false) {
        $prefix = explode('_', $segs[0], 2)[0];
        $pRaw = strtolower($prefix);
        $pSan = strtolower(ngwVaultSanitizeIdentity($prefix));
        if ($pRaw !== '' && (isset($allowedIds[$pRaw]) || isset($allowedIds[$pSan]))) {
            return true;
        }
    }
    return false;
}

/**
 * Returns true if a dated folder contains at least one subfolder/item belonging to the Sub-Admin.
 */
function ngwBackupDateDirHasAllowedEntries($rootDir, $dateRelPath, $backupRoot, array $allowedIds) {
    $resolved = ngwVaultResolvePath($rootDir, $dateRelPath, false);
    if ($resolved === null || !is_dir($resolved['abs'])) {
        return false;
    }
    $entries = @scandir($resolved['abs']);
    if (!is_array($entries)) {
        return false;
    }
    foreach ($entries as $entry) {
        if (ngwVaultIsHiddenEntry($entry, false)) {
            continue;
        }
        if (ngwBackupIsRelPathAllowed($dateRelPath . '/' . $entry, $backupRoot, $allowedIds, false, false)) {
            return true;
        }
    }
    return false;
}

/**
 * Searches matching files/folders recursively under MikroTik-Backups/.
 */
function ngwBackupSearchFiles($rootDir, $backupRoot, $query, $maxResults = 250, $isSuperAdmin = true, array $allowedIds = array()) {
    $q = function_exists('mb_strtolower') ? mb_strtolower(trim((string)$query), 'UTF-8') : strtolower(trim((string)$query));
    $baseResolved = ngwVaultResolvePath($rootDir, $backupRoot, false);
    if ($baseResolved === null || !is_dir($baseResolved['abs'])) {
        return array();
    }
    $baseAbs = $baseResolved['abs'];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($baseAbs, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    $matches = array();
    foreach ($it as $item) {
        $abs = $item->getPathname();
        if (is_link($abs)) {
            continue;
        }
        $name = $item->getFilename();
        if (ngwVaultIsHiddenEntry($name, false)) {
            continue;
        }
        $sub = ltrim(str_replace('\\', '/', substr($abs, strlen($baseAbs))), '/');
        if ($sub === '') {
            continue;
        }
        $relPath = $backupRoot . '/' . $sub;
        if (!$isSuperAdmin && !ngwBackupIsRelPathAllowed($relPath, $backupRoot, $allowedIds, false, false)) {
            continue;
        }
        $haystack = function_exists('mb_strtolower') ? mb_strtolower($sub, 'UTF-8') : strtolower($sub);
        if (strpos($haystack, $q) === false) {
            continue;
        }
        $mtime = (int)@filemtime($abs);
        if ($item->isDir()) {
            $matches[] = array(
                'name' => $sub,
                'path' => $relPath,
                'type' => 'dir',
                'size' => 0,
                'size_human' => '-',
                'mtime' => $mtime,
                'mtime_human' => $mtime ? date('Y-m-d H:i', $mtime) : '-',
                'ext' => '',
                'previewable' => false,
            );
        } elseif ($item->isFile()) {
            $sz = (int)@filesize($abs);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $matches[] = array(
                'name' => $sub,
                'path' => $relPath,
                'type' => 'file',
                'size' => $sz,
                'size_human' => ngwVaultFormatBytes($sz),
                'mtime' => $mtime,
                'mtime_human' => $mtime ? date('Y-m-d H:i', $mtime) : '-',
                'ext' => $ext,
                'previewable' => ngwVaultIsPreviewableExt($ext) && $sz <= NGW_VAULT_MAX_PREVIEW_BYTES,
            );
        }
        if (count($matches) >= $maxResults) {
            break;
        }
    }
    usort($matches, function ($a, $b) {
        if ($a['mtime'] !== $b['mtime']) {
            return $b['mtime'] - $a['mtime'];
        }
        return strnatcasecmp($a['name'], $b['name']);
    });
    return $matches;
}

/**
 * Loads saved Mikhmon routers safely with Group metadata.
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

/**
 * Checks if a stored relative backup path exists inside MikroTik-Backups.
 */
function ngwBackupFileExists($rootDir, $relPath) {
    $rel = trim((string)$relPath);
    if ($rel === '') {
        return false;
    }
    $res = ngwVaultResolvePath($rootDir, $rel, false);
    return ($res !== null && is_file($res['abs']));
}

$cfgGlobal = ngwVaultLoadConfig();
$backupRoot = $cfgGlobal['backup_root_folder'];
$allowedIdentityMap = $isSuperAdminBackup ? array() : ngwBackupGetAllowedIdentities($cfgGlobal);

switch ($action) {
    case 'list': {
        $query = trim((string)($_REQUEST['q'] ?? ''));
        if ($query !== '') {
            $items = ngwBackupSearchFiles($rootDir, $backupRoot, $query, 250, $isSuperAdminBackup, $allowedIdentityMap);
            ngwVaultJson(array(
                'ok' => true,
                'path' => $backupRoot,
                'backup_root' => $backupRoot,
                'search' => $query,
                'items' => $items,
                'dir_size' => 0,
                'dir_size_human' => '-',
                'retention_days' => (int)$cfgGlobal['retention_days'],
                'disk' => ngwVaultDiskStats(),
            ));
        }

        $relPath = ngwBackupConfineRelPath((string)($_REQUEST['path'] ?? $backupRoot), $backupRoot, true);
        if ($relPath === null) {
            ngwVaultJson(array('ok' => false, 'error' => 'Invalid directory path.'), 400);
        }
        if (!ngwBackupIsRelPathAllowed($relPath, $backupRoot, $allowedIdentityMap, $isSuperAdminBackup, true)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Access denied for this backup directory.'), 403);
        }
        $listing = ngwVaultListDir($rootDir, $relPath);
        if ($listing === null) {
            ngwVaultJson(array('ok' => false, 'error' => 'Backup directory not found.'), 404);
        }
        if (!$isSuperAdminBackup) {
            $filteredItems = array();
            $filteredSize = 0;
            foreach ($listing['items'] as $it) {
                $itRel = (string)($it['path'] ?? '');
                if ($relPath === $backupRoot && $it['type'] === 'dir' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$it['name'])) {
                    if (!ngwBackupDateDirHasAllowedEntries($rootDir, $itRel, $backupRoot, $allowedIdentityMap)) {
                        continue;
                    }
                } elseif (!ngwBackupIsRelPathAllowed($itRel, $backupRoot, $allowedIdentityMap, false, false)) {
                    continue;
                }
                $filteredItems[] = $it;
                $filteredSize += (int)($it['size'] ?? 0);
            }
            $listing['items'] = $filteredItems;
            $listing['total_size'] = $filteredSize;
            $listing['total_size_human'] = ngwVaultFormatBytes($filteredSize);
        }
        ngwVaultJson(array(
            'ok' => true,
            'path' => $listing['path'],
            'backup_root' => $backupRoot,
            'search' => '',
            'items' => $listing['items'],
            'dir_size' => $listing['total_size'],
            'dir_size_human' => $listing['total_size_human'],
            'retention_days' => (int)$cfgGlobal['retention_days'],
            'disk' => ngwVaultDiskStats(),
        ));
    }

    case 'download': {
        $relPath = ngwBackupConfineRelPath((string)($_GET['path'] ?? ''), $backupRoot, false);
        if ($relPath === null) {
            http_response_code(400);
            exit('Invalid file path.');
        }
        if (!ngwBackupIsRelPathAllowed($relPath, $backupRoot, $allowedIdentityMap, $isSuperAdminBackup, false)) {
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
        $relPath = ngwBackupConfineRelPath((string)($_GET['path'] ?? $backupRoot), $backupRoot, true);
        if ($relPath === null) {
            http_response_code(400);
            exit('Invalid folder path.');
        }
        if (!ngwBackupIsRelPathAllowed($relPath, $backupRoot, $allowedIdentityMap, $isSuperAdminBackup, true)) {
            http_response_code(403);
            exit('Access denied.');
        }
        $resolved = ngwVaultResolvePath($rootDir, $relPath, false);
        if ($resolved === null || !is_dir($resolved['abs'])) {
            http_response_code(404);
            exit('Folder not found.');
        }
        $zipTmp = tempnam(sys_get_temp_dir(), 'ngw_mkzip_');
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
        $dirIt = new RecursiveDirectoryIterator($baseDir, RecursiveDirectoryIterator::SKIP_DOTS);
        $filterIt = new RecursiveCallbackFilterIterator($dirIt, function ($current) {
            $abs = $current->getPathname();
            if (is_link($abs)) return false;
            return !ngwVaultIsHiddenEntry($current->getFilename(), false);
        });
        $it = new RecursiveIteratorIterator($filterIt, RecursiveIteratorIterator::SELF_FIRST);
        $count = 0;
        foreach ($it as $item) {
            $abs = $item->getPathname();
            if (is_link($abs)) continue;
            $localName = ltrim(str_replace('\\', '/', substr($abs, strlen($baseDir))), '/');
            if ($localName === '') continue;
            $itemRel = $relPath . '/' . $localName;
            if (!$isSuperAdminBackup) {
                if ($item->isDir()) {
                    $segsCheck = explode('/', substr($itemRel, strlen($backupRoot) + 1));
                    if (count($segsCheck) === 1 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $segsCheck[0])) {
                        if (!ngwBackupDateDirHasAllowedEntries($rootDir, $itemRel, $backupRoot, $allowedIdentityMap)) {
                            continue;
                        }
                    } elseif (!ngwBackupIsRelPathAllowed($itemRel, $backupRoot, $allowedIdentityMap, false, false)) {
                        continue;
                    }
                } elseif (!ngwBackupIsRelPathAllowed($itemRel, $backupRoot, $allowedIdentityMap, false, false)) {
                    continue;
                }
            }
            if ($item->isDir()) {
                $zip->addEmptyDir($localName);
            } elseif ($item->isFile()) {
                $zip->addFile($abs, $localName);
                $count++;
            }
        }
        if ($count === 0) {
            $zip->addFromString('README.txt', "No backups in folder.\n");
        }
        $zip->close();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $zipName = basename($resolved['abs']) . '_' . date('Y-m-d') . '.zip';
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
        $relPath = ngwBackupConfineRelPath((string)($_GET['path'] ?? ''), $backupRoot, false);
        if ($relPath === null) {
            ngwVaultJson(array('ok' => false, 'error' => 'Invalid file path.'), 400);
        }
        if (!ngwBackupIsRelPathAllowed($relPath, $backupRoot, $allowedIdentityMap, $isSuperAdminBackup, false)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Access denied.'), 403);
        }
        $resolved = ngwVaultResolvePath($rootDir, $relPath, false);
        if ($resolved === null || !is_file($resolved['abs'])) {
            ngwVaultJson(array('ok' => false, 'error' => 'File not found.'), 404);
        }
        $ext = strtolower(pathinfo($resolved['abs'], PATHINFO_EXTENSION));
        if (!ngwVaultIsPreviewableExt($ext)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Preview is only available for .rsc / text files.'), 400);
        }
        $sz = (int)@filesize($resolved['abs']);
        if ($sz > NGW_VAULT_MAX_PREVIEW_BYTES) {
            ngwVaultJson(array('ok' => false, 'error' => 'File is too large for inline preview. Use Download instead.'), 400);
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
        $relPath = ngwBackupConfineRelPath((string)($_POST['path'] ?? ''), $backupRoot, false);
        $newName = ngwVaultSanitizeFilename($_POST['new_name'] ?? '');
        if ($relPath === null || $relPath === $backupRoot || $newName === '') {
            ngwVaultJson(array('ok' => false, 'error' => 'Invalid path or filename.'), 400);
        }
        if (!ngwBackupIsRelPathAllowed($relPath, $backupRoot, $allowedIdentityMap, $isSuperAdminBackup, false)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Access denied.'), 403);
        }
        $src = ngwVaultResolvePath($rootDir, $relPath, false);
        if ($src === null || $src['rel'] === $backupRoot) {
            ngwVaultJson(array('ok' => false, 'error' => 'Item not found.'), 404);
        }
        $parentRel = substr($src['rel'], 0, strrpos($src['rel'], '/'));
        $dstRel = $parentRel . '/' . $newName;
        if (!ngwBackupIsRelPathAllowed($dstRel, $backupRoot, $allowedIdentityMap, $isSuperAdminBackup, false)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Target filename not allowed for your router scope.'), 403);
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
        ngwVaultJson(array('ok' => true, 'path' => $dst['rel'], 'name' => $newName));
    }

    case 'delete': {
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
        $deniedCount = 0;
        foreach ($paths as $p) {
            $confined = ngwBackupConfineRelPath((string)$p, $backupRoot, false);
            if ($confined === null || $confined === $backupRoot) {
                continue;
            }
            if (!ngwBackupIsRelPathAllowed($confined, $backupRoot, $allowedIdentityMap, $isSuperAdminBackup, false)) {
                $deniedCount++;
                continue;
            }
            if (ngwVaultDeleteRecursive($rootDir, $confined)) {
                $deleted++;
            }
        }
        if ($deleted === 0 && $deniedCount > 0) {
            ngwVaultJson(array('ok' => false, 'error' => 'Access denied for selected backup item(s).'), 403);
        }
        if ($deleted === 0) {
            ngwVaultJson(array('ok' => false, 'error' => 'Unable to delete selected backup item(s).'), 400);
        }
        ngwVaultJson(array('ok' => true, 'deleted' => $deleted, 'disk' => ngwVaultDiskStats()));
    }

    case 'prune_now': {
        if (!$isSuperAdminBackup) {
            ngwVaultJson(array('ok' => false, 'error' => 'Super Admin permission required.'), 403);
        }
        $pruned = ngwVaultPruneBackups($cfgGlobal);
        ngwVaultJson(array(
            'ok' => true,
            'pruned' => $pruned,
            'retention_days' => (int)$cfgGlobal['retention_days'],
            'disk' => ngwVaultDiskStats(),
        ));
    }

    case 'get_config': {
        $cfg = $cfgGlobal;
        $baseUrl = ngwVaultBaseUrl();
        $loaded = ngwVaultLoadSavedRouters();
        $enrolledMap = isset($cfg['enrolled_routers']) && is_array($cfg['enrolled_routers']) ? $cfg['enrolled_routers'] : array();
        $backupIndex = ngwVaultIndexLatestBackups($cfg, 45);

        $routerList = array();
        $enabledCount = 0;
        foreach ($loaded['routers'] as $r) {
            $ses = $r['session'];
            $candKeys = array_unique(array_filter(array(
                $ses,
                ngwVaultSanitizeIdentity($ses),
                ngwVaultSanitizeIdentity($r['hs_name']),
            )));
            $state = array();
            foreach ($candKeys as $ck) {
                if (isset($enrolledMap[$ck]) && is_array($enrolledMap[$ck])) {
                    $state = array_merge($state, $enrolledMap[$ck]);
                }
            }

            $idx = null;
            $lowCand = array_unique(array_filter(array(
                strtolower(ngwVaultSanitizeIdentity($state['identity'] ?? '')),
                strtolower(ngwVaultSanitizeIdentity($r['hs_name'])),
                strtolower(ngwVaultSanitizeIdentity($ses)),
            )));
            foreach ($lowCand as $lc) {
                if (isset($backupIndex[$lc])) {
                    $idx = $backupIndex[$lc];
                    break;
                }
            }

            $autoEnabled = !empty($state['enabled']);
            if ($autoEnabled) {
                $enabledCount++;
            }

            $rscPath = !empty($state['last_rsc_path']) && ngwBackupFileExists($rootDir, $state['last_rsc_path'])
                ? $state['last_rsc_path']
                : (($idx && !empty($idx['rsc_path']) && ngwBackupFileExists($rootDir, $idx['rsc_path'])) ? $idx['rsc_path'] : '');
            $rscSize = ($rscPath !== '') ? (!empty($state['last_rsc_size']) ? $state['last_rsc_size'] : ($idx['rsc_size'] ?? '')) : '';

            $binPath = !empty($state['last_bin_path']) && ngwBackupFileExists($rootDir, $state['last_bin_path'])
                ? $state['last_bin_path']
                : (($idx && !empty($idx['bin_path']) && ngwBackupFileExists($rootDir, $idx['bin_path'])) ? $idx['bin_path'] : '');
            $binSize = ($binPath !== '') ? (!empty($state['last_bin_size']) ? $state['last_bin_size'] : ($idx['bin_size'] ?? '')) : '';

            $lastBackupAt = !empty($state['last_backup_at']) ? $state['last_backup_at'] : ($idx['last_human'] ?? '');
            if ($rscPath === '' && $binPath === '' && $idx === null) {
                $lastBackupAt = '';
            }

            $routerList[] = array(
                'session' => $ses,
                'hs_name' => $r['hs_name'],
                'label' => $r['label'],
                'group_key' => $r['group_key'],
                'group_label' => $r['group_label'],
                'host' => $r['host'],
                'auto_enabled' => $autoEnabled,
                'auto_mode' => !empty($state['mode']) ? $state['mode'] : $cfg['default_mode'],
                'auto_time' => !empty($state['schedule_time']) ? $state['schedule_time'] : $cfg['schedule_time'],
                'auto_ros' => !empty($state['ros_version']) ? $state['ros_version'] : $cfg['default_ros_version'],
                'identity' => !empty($state['identity']) ? $state['identity'] : ($idx['identity'] ?? ngwVaultSanitizeIdentity($r['hs_name'])),
                'enabled_at' => (string)($state['enabled_at'] ?? ''),
                'last_checked_at' => (string)($state['last_checked_at'] ?? ''),
                'last_backup_at' => (string)$lastBackupAt,
                'last_rsc_path' => (string)$rscPath,
                'last_rsc_size' => (string)$rscSize,
                'last_bin_path' => (string)$binPath,
                'last_bin_size' => (string)$binSize,
            );
        }

        $gen = ngwVaultGenerateAutoBackupScript(array(
            'ros_version' => $cfg['default_ros_version'],
            'schedule_time' => $cfg['schedule_time'],
            'base_url' => $baseUrl,
            'push_token' => $cfg['push_token'],
            'mode' => $cfg['default_mode'],
        ));

        ngwVaultJson(array(
            'ok' => true,
            'config' => array(
                'push_token' => $cfg['push_token'],
                'backup_root_folder' => $cfg['backup_root_folder'],
                'schedule_time' => $cfg['schedule_time'],
                'retention_days' => $cfg['retention_days'],
                'default_ros_version' => $cfg['default_ros_version'],
                'default_mode' => $cfg['default_mode'],
            ),
            'urls' => array(
                'base' => $baseUrl,
                'push' => $baseUrl . '/backup/mikrotik_push.php',
            ),
            'summary' => array(
                'enabled_count' => $enabledCount,
                'total_routers' => count($routerList),
            ),
            'groups' => $loaded['groups'],
            'routers' => $routerList,
            'disk' => ngwVaultDiskStats(),
            'script' => $gen['script'],
        ));
    }

    case 'save_config': {
        $cfg = $cfgGlobal;
        $time = trim((string)($_POST['schedule_time'] ?? $cfg['schedule_time']));
        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time .= ':00';
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $time)) {
            $cfg['schedule_time'] = $time;
        }
        $cfg['retention_days'] = max(0, min(3650, (int)($_POST['retention_days'] ?? $cfg['retention_days'])));
        $cfg['default_ros_version'] = (($_POST['default_ros_version'] ?? '') === 'v6') ? 'v6' : 'v7';
        $cfg['default_mode'] = (($_POST['default_mode'] ?? $_POST['mode'] ?? '') === 'ftp') ? 'ftp' : 'https';
        if (!ngwVaultSaveConfig($cfg)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Failed to save configuration.'), 500);
        }
        ngwVaultJson(array('ok' => true, 'config' => array(
            'push_token' => $cfg['push_token'],
            'backup_root_folder' => $cfg['backup_root_folder'],
            'schedule_time' => $cfg['schedule_time'],
            'retention_days' => $cfg['retention_days'],
            'default_ros_version' => $cfg['default_ros_version'],
            'default_mode' => $cfg['default_mode'],
        )));
    }

    case 'rotate_token': {
        $cfg = $cfgGlobal;
        $cfg['push_token'] = ngwVaultGenerateToken(24);
        if (!ngwVaultSaveConfig($cfg)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Failed to rotate push token.'), 500);
        }
        ngwVaultJson(array('ok' => true, 'push_token' => $cfg['push_token']));
    }

    case 'generate_script': {
        $cfg = $cfgGlobal;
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
            'mode' => (string)($_POST['mode'] ?? $cfg['default_mode']),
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
        $cfg = $cfgGlobal;
        $mode = (($_POST['mode'] ?? $cfg['default_mode']) === 'ftp') ? 'ftp' : 'https';
        $rosVer = (($_POST['ros_version'] ?? $cfg['default_ros_version']) === 'v6') ? 'v6' : 'v7';
        $baseUrl = trim((string)($_POST['base_url'] ?? ''));
        if ($baseUrl === '' || !preg_match('#^https?://[A-Za-z0-9._:\-\[\]/]+$#', $baseUrl)) {
            $baseUrl = ngwVaultBaseUrl();
        }
        $ftpHost = trim((string)($_POST['ftp_host'] ?? ''));
        if ($mode === 'ftp' && $ftpHost === '') {
            ngwVaultJson(array('ok' => false, 'error' => 'FTP Server IP / Host is required for FTP mode.'), 400);
        }

        $time = trim((string)($_POST['schedule_time'] ?? $cfg['schedule_time']));
        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            $time .= ':00';
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $time)) {
            $time = $cfg['schedule_time'];
        }

        $gen = ngwVaultGenerateAutoBackupScript(array(
            'ros_version' => $rosVer,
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
            ngwVaultJson(array('ok' => false, 'error' => 'Could not connect to ' . $r['label'] . ' (' . $r['host'] . ').'), 502);
        }

        $trapMsg = function ($resp) {
            if (is_array($resp) && isset($resp['!trap'][0]['message'])) {
                return trim((string)$resp['!trap'][0]['message']);
            }
            return '';
        };

        $idRes = $API->comm('/system/identity/print');
        $identity = (is_array($idRes) && !empty($idRes[0]['name'])) ? (string)$idRes[0]['name'] : $r['hs_name'];
        $safeId = ngwVaultSanitizeIdentity($identity);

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
            ngwVaultJson(array('ok' => false, 'error' => 'RouterOS rejected script: ' . $scrErr), 422);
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
            ngwVaultJson(array('ok' => false, 'error' => 'RouterOS rejected scheduler: ' . $schErr), 422);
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
                'error' => 'Could not verify script/scheduler on ' . $r['label'] . '. Check API permissions (write, policy, sensitive).',
            ), 500);
        }

        ngwVaultRecordRouterState($routerSession, array(
            'enabled' => true,
            'mode' => $mode,
            'schedule_time' => $gen['schedule_time'],
            'ros_version' => $rosVer,
            'identity' => $safeId,
            'label' => $r['label'],
            'host' => $r['host'],
            'enabled_at' => date('Y-m-d H:i'),
            'last_checked_at' => date('Y-m-d H:i'),
        ));

        $warning = '';
        if ($mode === 'https' && preg_match('#^https?://(localhost|127\.\d+\.\d+\.\d+|0\.0\.0\.0|\[::1\]|::1)(:|/|$)#i', $baseUrl)) {
            $warning = 'Enabled on ' . $r['label'] . ', but Server Base URL (' . $baseUrl . ') points to localhost. Open panel via public VPS URL before pushing.';
        }

        ngwVaultJson(array(
            'ok' => true,
            'verified' => true,
            'warning' => $warning,
            'router' => $r['label'],
            'session' => $routerSession,
            'schedule_time' => $gen['schedule_time'],
            'mode' => $mode,
            'message' => 'Auto-Backup enabled on ' . $r['label'] . ' (' . $gen['schedule_time'] . ').',
        ));
    }

    case 'remove_schedule': {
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
        $API->timeout = 6;
        $API->attempts = 1;
        $routerReachable = false;
        if ($API->connect($r['host'], $r['user'], decrypt($r['pass_enc']))) {
            $routerReachable = true;
            $oldScheds = $API->comm('/system/scheduler/print', array('?name' => 'nextgan-auto-backup'));
            if (is_array($oldScheds)) {
                foreach ($oldScheds as $idx => $os) {
                    if ($idx !== '!trap' && !empty($os['.id'])) {
                        $API->comm('/system/scheduler/remove', array('.id' => $os['.id']));
                    }
                }
            }
            $oldScripts = $API->comm('/system/script/print', array('?name' => 'nextgan-auto-backup'));
            if (is_array($oldScripts)) {
                foreach ($oldScripts as $idx => $os) {
                    if ($idx !== '!trap' && !empty($os['.id'])) {
                        $API->comm('/system/script/remove', array('.id' => $os['.id']));
                    }
                }
            }
            $API->disconnect();
        }

        ngwVaultRecordRouterState($routerSession, array(
            'enabled' => false,
            'disabled_at' => date('Y-m-d H:i'),
            'last_checked_at' => date('Y-m-d H:i'),
        ));

        ngwVaultJson(array(
            'ok' => true,
            'router' => $r['label'],
            'router_reachable' => $routerReachable,
            'message' => $routerReachable
                ? ('Auto-Backup disabled and removed from ' . $r['label'] . '.')
                : ('Auto-Backup marked Disabled locally (' . $r['label'] . ' was offline).'),
        ));
    }

    case 'check_router_status': {
        $sessions = array();
        if (!empty($_POST['router_sessions']) && is_array($_POST['router_sessions'])) {
            $sessions = $_POST['router_sessions'];
        } elseif (!empty($_POST['router_session'])) {
            $sessions = array((string)$_POST['router_session']);
        }
        $loaded = ngwVaultLoadSavedRouters();
        $routers = $loaded['routers'];
        if (empty($sessions)) {
            ngwVaultJson(array('ok' => false, 'error' => 'Select router(s) to check.'), 400);
        }
        $sessions = array_slice(array_values(array_unique(array_map('strval', $sessions))), 0, 25);

        require_once dirname(__DIR__) . '/lib/routeros_api.class.php';
        $results = array();
        foreach ($sessions as $ses) {
            if (!isset($routers[$ses])) {
                continue;
            }
            $r = $routers[$ses];
            $API = new RouterosAPI();
            $API->debug = false;
            $API->timeout = 5;
            $API->attempts = 1;
            if (!$API->connect($r['host'], $r['user'], decrypt($r['pass_enc']))) {
                $results[] = array(
                    'session' => $ses,
                    'label' => $r['label'],
                    'online' => false,
                    'enabled' => null,
                    'error' => 'Offline / API unreachable',
                );
                continue;
            }
            $idRes = $API->comm('/system/identity/print');
            $identity = (is_array($idRes) && !empty($idRes[0]['name'])) ? (string)$idRes[0]['name'] : $r['hs_name'];
            $safeId = ngwVaultSanitizeIdentity($identity);

            $chkScript = $API->comm('/system/script/print', array('?name' => 'nextgan-auto-backup'));
            $chkSched = $API->comm('/system/scheduler/print', array('?name' => 'nextgan-auto-backup'));
            $API->disconnect();

            $hasScript = (is_array($chkScript) && !empty($chkScript[0]['.id']));
            $schedActive = false;
            $schedTime = '';
            if (is_array($chkSched) && !empty($chkSched[0]['.id'])) {
                $dis = strtolower((string)($chkSched[0]['disabled'] ?? 'false'));
                $schedActive = ($dis !== 'true' && $dis !== 'yes');
                $schedTime = (string)($chkSched[0]['start-time'] ?? '');
            }
            $liveEnabled = ($hasScript && $schedActive);
            $upd = array(
                'enabled' => $liveEnabled,
                'identity' => $safeId,
                'label' => $r['label'],
                'host' => $r['host'],
                'last_checked_at' => date('Y-m-d H:i'),
            );
            if ($schedTime !== '' && preg_match('/^\d{2}:\d{2}:\d{2}$/', $schedTime)) {
                $upd['schedule_time'] = $schedTime;
            }
            ngwVaultRecordRouterState($ses, $upd);

            $results[] = array(
                'session' => $ses,
                'label' => $r['label'],
                'online' => true,
                'enabled' => $liveEnabled,
                'schedule_time' => $schedTime,
                'identity' => $safeId,
            );
        }

        ngwVaultJson(array('ok' => true, 'results' => $results));
    }

    case 'pull_backup_now': {
        $routerSession = trim((string)($_POST['router_session'] ?? ''));
        $loaded = ngwVaultLoadSavedRouters();
        $routers = $loaded['routers'];
        if ($routerSession === '' || !isset($routers[$routerSession])) {
            ngwVaultJson(array('ok' => false, 'error' => 'Selected router not found.'), 400);
        }
        $r = $routers[$routerSession];
        $res = ngwVaultPullRouterBackup($r);
        if (empty($res['ok'])) {
            ngwVaultJson(array('ok' => false, 'error' => $res['error'] ?? 'Backup pull failed.'), 500);
        }
        ngwVaultJson($res);
    }

    default:
        ngwVaultJson(array('ok' => false, 'error' => 'Unknown action.'), 400);
}
