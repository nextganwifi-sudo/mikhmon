<?php
/**
 * NextGan MikroTik Server Backup Vault Core (/backup/core.php)
 * Focused strictly on MikroTik Backups, Auto-Backup Script Generation,
 * Full-Size Router Pull (API + FTP fallback), and Enrolled Router Tracking.
 * Stores files inside /backups/storage_vault/MikroTik-Backups (blocked from HTTP).
 */

if (!defined('NGW_VAULT_LOADED')) {
    define('NGW_VAULT_LOADED', true);
}

define('NGW_VAULT_MAX_UPLOAD_BYTES', 512 * 1024 * 1024); // 512 MB max per backup file
define('NGW_VAULT_MAX_PREVIEW_BYTES', 512 * 1024);      // 512 KB text preview limit

function ngwVaultBaseDir() {
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'storage_vault';
}

function ngwVaultConfigFile() {
    return ngwVaultBaseDir() . DIRECTORY_SEPARATOR . '.vault_config.php';
}

function ngwVaultGenerateToken($bytes = 24) {
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes($bytes));
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        return bin2hex(openssl_random_pseudo_bytes($bytes));
    }
    return sha1(uniqid('', true) . mt_rand() . microtime(true));
}

function ngwVaultDefaultConfig() {
    return array(
        'push_token' => ngwVaultGenerateToken(24),
        'backup_root_folder' => 'MikroTik-Backups',
        'schedule_time' => '03:00:00',
        'retention_days' => 30,
        'default_ros_version' => 'v7',
        'default_mode' => 'https',
        'enrolled_routers' => array(),
        'updated_at' => gmdate('c'),
    );
}

function ngwVaultEnsureInit() {
    $backupsParent = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups';
    $vaultRoot = ngwVaultBaseDir();

    foreach (array($backupsParent, $vaultRoot) as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "Require all denied\nOrder allow,deny\nDeny from all\n");
            @chmod($ht, 0640);
        }
        $idx = $dir . DIRECTORY_SEPARATOR . 'index.php';
        if (!file_exists($idx)) {
            @file_put_contents($idx, "<?php http_response_code(404); exit;\n");
            @chmod($idx, 0640);
        }
    }

    $cfgFile = ngwVaultConfigFile();
    if (!file_exists($cfgFile)) {
        ngwVaultSaveConfig(ngwVaultDefaultConfig());
    }

    $cfg = ngwVaultLoadConfig();
    $mkDir = $vaultRoot . DIRECTORY_SEPARATOR . $cfg['backup_root_folder'];
    if (!is_dir($mkDir)) {
        @mkdir($mkDir, 0750, true);
    }
    return $vaultRoot;
}

function ngwVaultReadProtectedJson($file) {
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $nl = strpos($raw, "\n");
    if ($nl === false) {
        return null;
    }
    $json = trim(substr($raw, $nl + 1));
    $decoded = @json_decode($json, true);
    return is_array($decoded) ? $decoded : null;
}

function ngwVaultWriteProtectedJson($file, array $data) {
    $guard = "<?php http_response_code(404); exit; ?>\n";
    $payload = $guard . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    $tmp = $file . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    @chmod($file, 0600);
    return true;
}

function ngwVaultLoadConfig() {
    $defaults = ngwVaultDefaultConfig();
    $cfg = ngwVaultReadProtectedJson(ngwVaultConfigFile());
    if (!is_array($cfg)) {
        return $defaults;
    }
    if (empty($cfg['push_token']) || !is_string($cfg['push_token'])) {
        $cfg['push_token'] = $defaults['push_token'];
    }
    if (empty($cfg['backup_root_folder']) || !is_string($cfg['backup_root_folder'])) {
        $cfg['backup_root_folder'] = 'MikroTik-Backups';
    } else {
        $cfg['backup_root_folder'] = ngwVaultSanitizeFilename($cfg['backup_root_folder']);
        if ($cfg['backup_root_folder'] === '') {
            $cfg['backup_root_folder'] = 'MikroTik-Backups';
        }
    }
    if (empty($cfg['schedule_time']) || !preg_match('/^\d{2}:\d{2}:\d{2}$/', $cfg['schedule_time'])) {
        $cfg['schedule_time'] = '03:00:00';
    }
    $cfg['retention_days'] = isset($cfg['retention_days']) ? max(0, min(3650, (int)$cfg['retention_days'])) : 30;
    $cfg['default_ros_version'] = (isset($cfg['default_ros_version']) && $cfg['default_ros_version'] === 'v6') ? 'v6' : 'v7';
    $cfg['default_mode'] = (isset($cfg['default_mode']) && $cfg['default_mode'] === 'ftp') ? 'ftp' : 'https';
    if (!isset($cfg['enrolled_routers']) || !is_array($cfg['enrolled_routers'])) {
        $cfg['enrolled_routers'] = array();
    }
    return $cfg;
}

function ngwVaultSaveConfig(array $cfg) {
    $cfg['updated_at'] = gmdate('c');
    return ngwVaultWriteProtectedJson(ngwVaultConfigFile(), $cfg);
}

/**
 * Sanitizes a single file or folder name.
 */
function ngwVaultSanitizeFilename($name) {
    $name = trim((string)$name);
    $name = str_replace(array("\0", "/", "\\", ":", "*", "?", "\"", "<", ">", "|"), '', $name);
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name);
    $name = trim($name, " .");
    if ($name === '' || $name === '.' || $name === '..') {
        return '';
    }
    if (strpos($name, '.vault_') === 0 || strtolower($name) === '.htaccess') {
        return '';
    }
    if (strlen($name) > 180) {
        $name = substr($name, 0, 180);
    }
    return $name;
}

/**
 * Sanitizes a MikroTik router identity for directory & backup filenames.
 */
function ngwVaultSanitizeIdentity($name) {
    $name = trim((string)$name);
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
    $name = trim($name, '._-');
    if ($name === '') {
        return 'MikroTik';
    }
    return substr($name, 0, 64);
}

/**
 * Sanitizes a relative folder path into clean forward-slash segments.
 */
function ngwVaultNormalizeRelPath($relPath) {
    $relPath = str_replace('\\', '/', (string)$relPath);
    if (strpos($relPath, "\0") !== false) {
        return null;
    }
    $parts = explode('/', $relPath);
    $clean = array();
    foreach ($parts as $seg) {
        $seg = trim($seg);
        if ($seg === '') {
            continue;
        }
        if ($seg === '.' || $seg === '..') {
            return null;
        }
        if (strpos($seg, '.vault_') === 0 || strpos($seg, '.storage_') === 0 || strtolower($seg) === '.htaccess') {
            return null;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $seg)) {
            return null;
        }
        $clean[] = $seg;
    }
    return implode('/', $clean);
}

/**
 * Resolves a relative path strictly inside $rootDir using realpath() + separator boundary check.
 */
function ngwVaultResolvePath($rootDir, $relPath, $allowMissingLeaf = false) {
    $rootReal = realpath($rootDir);
    if ($rootReal === false || !is_dir($rootReal)) {
        return null;
    }
    $normRel = ngwVaultNormalizeRelPath($relPath);
    if ($normRel === null) {
        return null;
    }
    if ($normRel === '') {
        return array('abs' => $rootReal, 'rel' => '');
    }

    $vaultReal = realpath(ngwVaultBaseDir());
    if ($vaultReal !== false && $rootReal === $vaultReal && strtolower($normRel) === 'index.php') {
        return null;
    }

    $segments = explode('/', $normRel);
    $current = $rootReal;
    $total = count($segments);

    for ($i = 0; $i < $total; $i++) {
        $seg = $segments[$i];
        $next = $current . DIRECTORY_SEPARATOR . $seg;
        $isLast = ($i === $total - 1);

        if (is_link($next)) {
            return null;
        }

        if (file_exists($next)) {
            $nextReal = realpath($next);
            if ($nextReal === false) {
                return null;
            }
            if ($nextReal !== $rootReal && strpos($nextReal, $rootReal . DIRECTORY_SEPARATOR) !== 0) {
                return null;
            }
            $current = $nextReal;
        } else {
            if ($isLast && $allowMissingLeaf) {
                if (!is_dir($current)) {
                    return null;
                }
                if ($current !== $rootReal && strpos($current, $rootReal . DIRECTORY_SEPARATOR) !== 0) {
                    return null;
                }
                $current = $current . DIRECTORY_SEPARATOR . $seg;
            } else {
                return null;
            }
        }
    }

    return array('abs' => $current, 'rel' => $normRel);
}

function ngwVaultIsHiddenEntry($name, $isVaultRoot) {
    if ($name === '.' || $name === '..') {
        return true;
    }
    if (strpos($name, '.vault_') === 0 || strpos($name, '.storage_') === 0 || strtolower($name) === '.htaccess') {
        return true;
    }
    if ($name === '.DS_Store' || $name === 'Thumbs.db' || $name === 'desktop.ini' || strpos($name, '._') === 0) {
        return true;
    }
    if ($isVaultRoot && strtolower($name) === 'index.php') {
        return true;
    }
    return false;
}

function ngwVaultIsPreviewableExt($ext) {
    static $exts = array('rsc', 'txt', 'log', 'conf', 'cfg', 'json', 'csv', 'xml', 'ini', 'md', 'yml', 'yaml', 'sh', 'sql');
    return in_array(strtolower($ext), $exts, true);
}

/**
 * Lists folders and files inside $rootDir/$relPath (sorted newest date folders first).
 */
function ngwVaultListDir($rootDir, $relPath = '') {
    $resolved = ngwVaultResolvePath($rootDir, $relPath, false);
    if ($resolved === null || !is_dir($resolved['abs'])) {
        return null;
    }

    $vaultReal = realpath(ngwVaultBaseDir());
    $isVaultRoot = ($vaultReal !== false && $resolved['abs'] === $vaultReal);

    $entries = @scandir($resolved['abs']);
    if ($entries === false) {
        return array('path' => $resolved['rel'], 'items' => array(), 'total_size' => 0, 'total_size_human' => '0 B');
    }

    $dirs = array();
    $files = array();
    $totalSize = 0;

    foreach ($entries as $entry) {
        if (ngwVaultIsHiddenEntry($entry, $isVaultRoot)) {
            continue;
        }
        $full = $resolved['abs'] . DIRECTORY_SEPARATOR . $entry;
        if (is_link($full)) {
            continue;
        }
        $itemRel = ($resolved['rel'] === '') ? $entry : ($resolved['rel'] . '/' . $entry);
        $mtime = @filemtime($full) ?: 0;

        if (is_dir($full)) {
            $dirs[] = array(
                'name' => $entry,
                'path' => $itemRel,
                'type' => 'dir',
                'size' => 0,
                'size_human' => '-',
                'mtime' => $mtime,
                'mtime_human' => $mtime ? date('Y-m-d H:i', $mtime) : '-',
                'ext' => '',
                'previewable' => false,
            );
        } elseif (is_file($full)) {
            $sz = (int)@filesize($full);
            $totalSize += $sz;
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            $files[] = array(
                'name' => $entry,
                'path' => $itemRel,
                'type' => 'file',
                'size' => $sz,
                'size_human' => ngwVaultFormatBytes($sz),
                'mtime' => $mtime,
                'mtime_human' => $mtime ? date('Y-m-d H:i', $mtime) : '-',
                'ext' => $ext,
                'previewable' => ngwVaultIsPreviewableExt($ext) && $sz <= NGW_VAULT_MAX_PREVIEW_BYTES,
            );
        }
    }

    usort($dirs, function ($a, $b) {
        $isDateA = preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['name']);
        $isDateB = preg_match('/^\d{4}-\d{2}-\d{2}$/', $b['name']);
        if ($isDateA && $isDateB) {
            return strcmp($b['name'], $a['name']); // Newest backup date first
        }
        return strnatcasecmp($a['name'], $b['name']);
    });
    usort($files, function ($a, $b) {
        return strnatcasecmp($a['name'], $b['name']);
    });

    return array(
        'path' => $resolved['rel'],
        'items' => array_merge($dirs, $files),
        'total_size' => $totalSize,
        'total_size_human' => ngwVaultFormatBytes($totalSize),
    );
}

function ngwVaultFormatBytes($bytes) {
    $bytes = max(0, (float)$bytes);
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return ($i === 0 ? (string)(int)$bytes : number_format($bytes, 2)) . ' ' . $units[$i];
}

function ngwVaultDirSize($dir) {
    $real = realpath($dir);
    if ($real === false || !is_dir($real)) {
        return 0;
    }
    $vaultReal = realpath(ngwVaultBaseDir());
    $size = 0;
    $stack = array($real);
    while (!empty($stack)) {
        $curr = array_pop($stack);
        $isRoot = ($vaultReal !== false && $curr === $vaultReal);
        $entries = @scandir($curr);
        if ($entries === false) {
            continue;
        }
        foreach ($entries as $e) {
            if (ngwVaultIsHiddenEntry($e, $isRoot)) {
                continue;
            }
            $p = $curr . DIRECTORY_SEPARATOR . $e;
            if (is_link($p)) {
                continue;
            }
            if (is_dir($p)) {
                $stack[] = $p;
            } elseif (is_file($p)) {
                $size += (int)@filesize($p);
            }
        }
    }
    return $size;
}

function ngwVaultDeleteRecursive($rootDir, $relPath) {
    $resolved = ngwVaultResolvePath($rootDir, $relPath, false);
    if ($resolved === null || $resolved['rel'] === '') {
        return false;
    }
    $target = $resolved['abs'];
    if (is_link($target)) {
        return false;
    }
    if (is_file($target)) {
        return @unlink($target);
    }
    if (!is_dir($target)) {
        return false;
    }

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $p = $item->getPathname();
        if (is_link($p)) {
            continue;
        }
        if ($item->isDir()) {
            @rmdir($p);
        } else {
            @unlink($p);
        }
    }
    return @rmdir($target);
}

/**
 * Prunes dated folders under MikroTik-Backups/<YYYY-MM-DD> older than retention_days.
 */
function ngwVaultPruneBackups(array $cfg) {
    $days = isset($cfg['retention_days']) ? (int)$cfg['retention_days'] : 30;
    if ($days <= 0) {
        return 0;
    }
    $vaultRoot = ngwVaultEnsureInit();
    $backupRootRel = $cfg['backup_root_folder'];
    $backupRoot = ngwVaultResolvePath($vaultRoot, $backupRootRel, false);
    if ($backupRoot === null || !is_dir($backupRoot['abs'])) {
        return 0;
    }
    $cutoffTs = strtotime('-' . $days . ' days');
    $entries = @scandir($backupRoot['abs']);
    if ($entries === false) {
        return 0;
    }
    $pruned = 0;
    foreach ($entries as $e) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $e)) {
            continue;
        }
        $ts = strtotime($e . ' 23:59:59');
        if ($ts !== false && $ts < $cutoffTs) {
            if (ngwVaultDeleteRecursive($vaultRoot, $backupRootRel . '/' . $e)) {
                $pruned++;
            }
        }
    }
    return $pruned;
}

/**
 * Updates router auto-backup enrollment & last backup metadata in .vault_config.php.
 */
function ngwVaultRecordRouterState($routerKey, array $fields) {
    $key = trim((string)$routerKey);
    if ($key === '') {
        return false;
    }
    $cfg = ngwVaultLoadConfig();
    $existing = isset($cfg['enrolled_routers'][$key]) && is_array($cfg['enrolled_routers'][$key])
        ? $cfg['enrolled_routers'][$key]
        : array();
    $cfg['enrolled_routers'][$key] = array_merge($existing, $fields);
    return ngwVaultSaveConfig($cfg);
}

/**
 * Scans the most recent dated backup folders in MikroTik-Backups/ and indexes latest .rsc & .backup per identity.
 */
function ngwVaultIndexLatestBackups(array $cfg, $maxDates = 30) {
    $vaultRoot = ngwVaultEnsureInit();
    $rootFolder = $cfg['backup_root_folder'];
    $rootAbs = $vaultRoot . DIRECTORY_SEPARATOR . $rootFolder;
    if (!is_dir($rootAbs)) {
        return array();
    }
    $dates = @scandir($rootAbs);
    if (!is_array($dates)) {
        return array();
    }
    $dateDirs = array();
    foreach ($dates as $d) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && is_dir($rootAbs . DIRECTORY_SEPARATOR . $d)) {
            $dateDirs[] = $d;
        }
    }
    rsort($dateDirs, SORT_STRING);
    if (count($dateDirs) > $maxDates) {
        $dateDirs = array_slice($dateDirs, 0, $maxDates);
    }

    $index = array();
    foreach ($dateDirs as $d) {
        $dAbs = $rootAbs . DIRECTORY_SEPARATOR . $d;
        $idEntries = @scandir($dAbs);
        if (!is_array($idEntries)) {
            continue;
        }
        foreach ($idEntries as $idName) {
            if ($idName === '.' || $idName === '..' || is_link($dAbs . DIRECTORY_SEPARATOR . $idName)) {
                continue;
            }
            $idAbs = $dAbs . DIRECTORY_SEPARATOR . $idName;
            if (!is_dir($idAbs)) {
                continue;
            }
            $lowId = strtolower($idName);
            $files = @scandir($idAbs);
            if (!is_array($files)) {
                continue;
            }
            foreach ($files as $fn) {
                $fAbs = $idAbs . DIRECTORY_SEPARATOR . $fn;
                if (!is_file($fAbs) || is_link($fAbs)) {
                    continue;
                }
                $ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
                if ($ext !== 'rsc' && $ext !== 'backup') {
                    continue;
                }
                $mtime = (int)@filemtime($fAbs);
                $sz = (int)@filesize($fAbs);
                $relPath = $rootFolder . '/' . $d . '/' . $idName . '/' . $fn;
                if (!isset($index[$lowId])) {
                    $index[$lowId] = array(
                        'identity' => $idName,
                        'last_date' => $d,
                        'last_mtime' => $mtime,
                        'last_human' => $mtime ? date('Y-m-d H:i', $mtime) : $d,
                        'rsc_path' => '',
                        'rsc_size' => '',
                        'bin_path' => '',
                        'bin_size' => '',
                    );
                }
                if ($mtime > $index[$lowId]['last_mtime']) {
                    $index[$lowId]['last_mtime'] = $mtime;
                    $index[$lowId]['last_date'] = $d;
                    $index[$lowId]['last_human'] = date('Y-m-d H:i', $mtime);
                }
                if ($ext === 'rsc' && $index[$lowId]['rsc_path'] === '') {
                    $index[$lowId]['rsc_path'] = $relPath;
                    $index[$lowId]['rsc_size'] = ngwVaultFormatBytes($sz);
                }
                if ($ext === 'backup' && $index[$lowId]['bin_path'] === '') {
                    $index[$lowId]['bin_path'] = $relPath;
                    $index[$lowId]['bin_size'] = ngwVaultFormatBytes($sz);
                }
            }
        }
    }
    return $index;
}

/**
 * Saves an uploaded/pushed MikroTik backup into:
 * <vault>/<backup_root_folder>/<YYYY-MM-DD>/<Identity>/<Identity>_<YYYY-MM-DD>.<ext>
 */
function ngwVaultStoreMikrotikBackup($identity, $type, $contentOrTmpPath, $isFilePath = false, $dateStr = '', $routerSession = '') {
    $vaultRoot = ngwVaultEnsureInit();
    $cfg = ngwVaultLoadConfig();

    $safeId = ngwVaultSanitizeIdentity($identity);
    $type = strtolower(trim((string)$type));
    if ($type !== 'backup' && $type !== 'rsc') {
        return array('ok' => false, 'error' => 'Invalid backup type. Allowed: backup or rsc.');
    }

    if ($dateStr === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        $dateStr = date('Y-m-d');
    }

    $dirRel = $cfg['backup_root_folder'] . '/' . $dateStr . '/' . $safeId;
    $absDir = $vaultRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dirRel);
    if (!is_dir($absDir)) {
        if (!@mkdir($absDir, 0750, true) && !is_dir($absDir)) {
            return array('ok' => false, 'error' => 'Unable to create backup directory.');
        }
    }

    $filename = $safeId . '_' . $dateStr . '.' . $type;
    $fileRel = $dirRel . '/' . $filename;
    $resolved = ngwVaultResolvePath($vaultRoot, $fileRel, true);
    if ($resolved === null) {
        return array('ok' => false, 'error' => 'Invalid destination path.');
    }

    $tmpDest = $resolved['abs'] . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if ($isFilePath) {
        if (!is_file($contentOrTmpPath)) {
            return array('ok' => false, 'error' => 'Upload file not found.');
        }
        $size = (int)@filesize($contentOrTmpPath);
        if ($size <= 0 || $size > NGW_VAULT_MAX_UPLOAD_BYTES) {
            return array('ok' => false, 'error' => 'File is empty or exceeds size limit.');
        }
        if (!@copy($contentOrTmpPath, $tmpDest)) {
            return array('ok' => false, 'error' => 'Failed to copy uploaded backup.');
        }
    } else {
        $size = strlen((string)$contentOrTmpPath);
        if ($size <= 0 || $size > NGW_VAULT_MAX_UPLOAD_BYTES) {
            return array('ok' => false, 'error' => 'Backup payload is empty or exceeds size limit.');
        }
        if (@file_put_contents($tmpDest, $contentOrTmpPath, LOCK_EX) === false) {
            return array('ok' => false, 'error' => 'Failed to write backup file.');
        }
    }

    @chmod($tmpDest, 0640);
    if (!@rename($tmpDest, $resolved['abs'])) {
        @unlink($tmpDest);
        return array('ok' => false, 'error' => 'Failed to finalize backup file.');
    }

    $finalSize = (int)@filesize($resolved['abs']);
    $pruned = ngwVaultPruneBackups($cfg);

    $trackKey = trim((string)$routerSession);
    if ($trackKey === '') {
        $trackKey = $safeId;
    }
    $stateUpdate = array(
        'identity' => $safeId,
        'last_backup_at' => date('Y-m-d H:i'),
        'last_backup_type' => $type,
        'last_backup_size' => ngwVaultFormatBytes($finalSize),
        'last_backup_path' => $fileRel,
    );
    if ($type === 'rsc') {
        $stateUpdate['last_rsc_path'] = $fileRel;
        $stateUpdate['last_rsc_size'] = ngwVaultFormatBytes($finalSize);
    } else {
        $stateUpdate['last_bin_path'] = $fileRel;
        $stateUpdate['last_bin_size'] = ngwVaultFormatBytes($finalSize);
    }
    ngwVaultRecordRouterState($trackKey, $stateUpdate);

    return array(
        'ok' => true,
        'identity' => $safeId,
        'date' => $dateStr,
        'type' => $type,
        'filename' => $filename,
        'path' => $fileRel,
        'size' => $finalSize,
        'size_human' => ngwVaultFormatBytes($finalSize),
        'pruned_days' => $pruned,
    );
}

/**
 * Downloads a temporary file from a MikroTik router via FTP using native PHP cURL (no shell calls).
 */
function ngwVaultFetchViaRouterFtp($hostIp, $ftpPort, $user, $pass, $remoteFilename, $localTmpPath) {
    if (!function_exists('curl_init')) {
        return false;
    }
    $ip = trim((string)$hostIp);
    if ($ip === '') {
        return false;
    }
    $port = max(1, min(65535, (int)$ftpPort));
    $urlHost = (strpos($ip, ':') !== false && $ip[0] !== '[') ? ('[' . $ip . ']') : $ip;
    $url = 'ftp://' . $urlHost . ':' . $port . '/' . rawurlencode(ltrim((string)$remoteFilename, '/'));

    $fp = @fopen($localTmpPath, 'wb');
    if (!$fp) {
        return false;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_PROTOCOLS, defined('CURLPROTO_FTP') ? CURLPROTO_FTP : 4);
    curl_setopt($ch, CURLOPT_USERPWD, $user . ':' . $pass);
    curl_setopt($ch, CURLOPT_FILE, $fp);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_FTP_USE_EPSV, true);
    $ok = curl_exec($ch);
    $errNo = curl_errno($ch);
    curl_close($ch);
    fclose($fp);

    if (!$ok || $errNo !== 0 || !is_file($localTmpPath) || (int)@filesize($localTmpPath) <= 0) {
        @unlink($localTmpPath);
        return false;
    }
    return true;
}

/**
 * Pulls full backup (.backup + .rsc) from a saved MikroTik router over RouterOS API + FTP/inline fallback.
 */
function ngwVaultPullRouterBackup(array $r) {
    require_once dirname(__DIR__) . '/lib/routeros_api.class.php';

    $API = new RouterosAPI();
    $API->debug = false;
    $API->timeout = 10;
    $API->attempts = 1;
    $plainPass = function_exists('decrypt') ? decrypt($r['pass_enc']) : (string)$r['pass_enc'];
    if (!$API->connect($r['host'], $r['user'], $plainPass)) {
        return array('ok' => false, 'error' => 'Could not connect to ' . $r['label'] . ' (' . $r['host'] . ').');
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

    $resVer = $API->comm('/system/resource/print');
    $rosVerStr = (is_array($resVer) && !empty($resVer[0]['version'])) ? (string)$resVer[0]['version'] : '';
    $isV7 = (strpos($rosVerStr, '7.') === 0 || strpos($rosVerStr, '7') === 0);

    $ftpEnabled = false;
    $ftpPort = 21;
    $svcPrint = $API->comm('/ip/service/print', array('?name' => 'ftp'));
    if (is_array($svcPrint) && isset($svcPrint[0]) && empty($svcPrint['!trap'])) {
        $disabled = isset($svcPrint[0]['disabled']) ? strtolower((string)$svcPrint[0]['disabled']) : 'false';
        if ($disabled !== 'true' && $disabled !== 'yes') {
            $ftpEnabled = true;
            if (!empty($svcPrint[0]['port'])) {
                $ftpPort = max(1, min(65535, (int)$svcPrint[0]['port']));
            }
        }
    }

    $tmpName = 'ngw_pull_' . substr(md5($safeId . microtime(true)), 0, 8);
    $API->comm('/system/backup/save', array('name' => $tmpName, 'dont-encrypt' => 'yes'));
    $exportArgs = array('file' => $tmpName);
    if ($isV7) {
        $exportArgs['show-sensitive'] = '';
    }
    $eRes = $API->comm('/export', $exportArgs);
    $eErr = $trapMsg($eRes);
    if ($eErr !== '' && $isV7) {
        // Retry without show-sensitive if router user lacks sensitive policy
        $eRes = $API->comm('/export', array('file' => $tmpName));
        $eErr = $trapMsg($eRes);
    }

    sleep(2);

    $hostIp = $r['host'];
    if (strpos($hostIp, ':') !== false && substr_count($hostIp, ':') === 1) {
        $hostIp = explode(':', $hostIp, 2)[0];
    }

    $savedTypes = array();
    $storedMain = null;

    // 1. Prefer full binary .backup + full .rsc via Router FTP (supports ANY file size)
    if ($ftpEnabled) {
        $tmpBin = tempnam(sys_get_temp_dir(), 'ngw_bin_');
        if ($tmpBin !== false && ngwVaultFetchViaRouterFtp($hostIp, $ftpPort, $r['user'], $plainPass, $tmpName . '.backup', $tmpBin)) {
            $stBin = ngwVaultStoreMikrotikBackup($safeId, 'backup', $tmpBin, true, '', $r['session']);
            @unlink($tmpBin);
            if (!empty($stBin['ok'])) {
                $savedTypes[] = '.backup (' . $stBin['size_human'] . ')';
                $storedMain = $stBin;
            }
        } elseif ($tmpBin !== false) {
            @unlink($tmpBin);
        }

        $tmpRsc = tempnam(sys_get_temp_dir(), 'ngw_rsc_');
        if ($tmpRsc !== false && ngwVaultFetchViaRouterFtp($hostIp, $ftpPort, $r['user'], $plainPass, $tmpName . '.rsc', $tmpRsc)) {
            $stRsc = ngwVaultStoreMikrotikBackup($safeId, 'rsc', $tmpRsc, true, '', $r['session']);
            @unlink($tmpRsc);
            if (!empty($stRsc['ok'])) {
                $savedTypes[] = '.rsc (' . $stRsc['size_human'] . ')';
                if ($storedMain === null) {
                    $storedMain = $stRsc;
                }
            }
        } elseif ($tmpRsc !== false) {
            @unlink($tmpRsc);
        }
    }

    // 2. Inline API fallback for .rsc if FTP wasn't reachable
    $rscFiles = $API->comm('/file/print', array('?name' => $tmpName . '.rsc'));
    if (!in_array('rsc', array_map(function ($x) { return substr($x, 1, 3); }, $savedTypes), true)) {
        if (is_array($rscFiles) && !empty($rscFiles[0]['contents'])) {
            $stRsc = ngwVaultStoreMikrotikBackup($safeId, 'rsc', (string)$rscFiles[0]['contents'], false, '', $r['session']);
            if (!empty($stRsc['ok'])) {
                $savedTypes[] = '.rsc (' . $stRsc['size_human'] . ')';
                $storedMain = $stRsc;
            }
        }
    }

    // Clean temporary files from router flash
    if (is_array($rscFiles) && !empty($rscFiles[0]['.id'])) {
        $API->comm('/file/remove', array('.id' => $rscFiles[0]['.id']));
    }
    $binFiles = $API->comm('/file/print', array('?name' => $tmpName . '.backup'));
    if (is_array($binFiles) && !empty($binFiles[0]['.id'])) {
        $API->comm('/file/remove', array('.id' => $binFiles[0]['.id']));
    }
    $API->disconnect();

    if (empty($savedTypes)) {
        return array(
            'ok' => false,
            'error' => $eErr !== ''
                ? ('RouterOS export failed: ' . $eErr)
                : 'Config exceeded API 4KB inline limit and router FTP (port ' . $ftpPort . ') is disabled or blocked. Enable FTP on MikroTik (/ip service enable ftp) or use FTP Upload mode.',
        );
    }

    return array(
        'ok' => true,
        'identity' => $safeId,
        'saved' => $savedTypes,
        'stored' => $storedMain,
        'message' => 'Backup saved for ' . $safeId . ': ' . implode(' + ', $savedTypes),
    );
}

/**
 * Generates RouterOS v6 or v7 automatic daily backup script & scheduler.
 */
function ngwVaultGenerateAutoBackupScript(array $opts) {
    $ros = (isset($opts['ros_version']) && $opts['ros_version'] === 'v6') ? 'v6' : 'v7';
    $time = (isset($opts['schedule_time']) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $opts['schedule_time']))
        ? $opts['schedule_time'] : '03:00:00';
    $baseUrl = rtrim(trim((string)($opts['base_url'] ?? '')), '/');
    $token = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($opts['push_token'] ?? ''));
    $mode = (isset($opts['mode']) && $opts['mode'] === 'ftp') ? 'ftp' : 'https';
    $ftpHost = preg_replace('/[^A-Za-z0-9._:-]/', '', (string)($opts['ftp_host'] ?? ''));
    $ftpPort = max(1, min(65535, (int)($opts['ftp_port'] ?? 21)));
    $ftpUser = preg_replace('/[\r\n"\\\\]/', '', (string)($opts['ftp_user'] ?? 'backup'));
    $ftpPass = preg_replace('/[\r\n"\\\\]/', '', (string)($opts['ftp_pass'] ?? ''));
    $ftpPath = trim(preg_replace('/[^A-Za-z0-9._\/-]/', '', (string)($opts['ftp_path'] ?? 'MikroTik-Backups')), '/');

    $pushUrl = $baseUrl . '/backup/mikrotik_push.php';
    $exportCmd = ($ros === 'v7') ? '/export show-sensitive file=$fileBase' : '/export file=$fileBase';

    $lines = array();
    $lines[] = '# NextGan MikroTik Daily Auto-Backup (' . strtoupper($ros) . ' / ' . strtoupper($mode) . ' @ ' . $time . ')';
    $lines[] = '/system script remove [find name="nextgan-auto-backup"]';
    $lines[] = '/system scheduler remove [find name="nextgan-auto-backup"]';
    $lines[] = '';

    if ($mode === 'ftp') {
        $srcLines = array(
            ':local rId [/system identity get name];',
            ':local cleanId "";',
            ':for i from=0 to=([:len $rId] - 1) do={',
            '  :local ch [:pick $rId $i ($i + 1)];',
            '  :if ($ch = " " || $ch = "/" || $ch = "\\\\") do={ :set ch "_"; }',
            '  :set cleanId ($cleanId . $ch);',
            '};',
            ':local fileBase ($cleanId . "_auto");',
            '/system backup save name=$fileBase dont-encrypt=yes;',
            $exportCmd . ';',
            ':delay 4s;',
            ':local dstPrefix "' . ($ftpPath !== '' ? $ftpPath . '/' : '') . '";',
            '/tool fetch address="' . ($ftpHost !== '' ? $ftpHost : 'YOUR_SERVER_IP') . '" port=' . $ftpPort . ' mode=ftp user="' . $ftpUser . '" password="' . $ftpPass . '" upload=yes src-path=($fileBase . ".backup") dst-path=($dstPrefix . $cleanId . "_" . $fileBase . ".backup");',
            '/tool fetch address="' . ($ftpHost !== '' ? $ftpHost : 'YOUR_SERVER_IP') . '" port=' . $ftpPort . ' mode=ftp user="' . $ftpUser . '" password="' . $ftpPass . '" upload=yes src-path=($fileBase . ".rsc") dst-path=($dstPrefix . $cleanId . "_" . $fileBase . ".rsc");',
            ':delay 2s;',
            '/file remove [find name=($fileBase . ".backup")];',
            '/file remove [find name=($fileBase . ".rsc")];',
            ':log info ("NextGan Auto-Backup FTP uploaded for " . $cleanId);',
        );
    } else {
        $isHttpsUrl = (stripos($baseUrl, 'https://') === 0);
        $fetchExtra = ($ros === 'v7' && $isHttpsUrl) ? ' check-certificate=no' : '';
        $srcLines = array(
            ':local rId [/system identity get name];',
            ':local cleanId "";',
            ':for i from=0 to=([:len $rId] - 1) do={',
            '  :local ch [:pick $rId $i ($i + 1)];',
            '  :if ($ch = " " || $ch = "/" || $ch = "\\\\") do={ :set ch "_"; }',
            '  :set cleanId ($cleanId . $ch);',
            '};',
            ':local fileBase ($cleanId . "_auto");',
            '/system backup save name=$fileBase dont-encrypt=yes;',
            $exportCmd . ';',
            ':delay 4s;',
            ':do {',
            '  :local rscData [/file get ($fileBase . ".rsc") contents];',
            '  :local pushUrl ("' . $pushUrl . '?token=' . $token . '&identity=" . $cleanId . "&type=rsc");',
            '  /tool fetch url=$pushUrl http-method=post http-header-field="Content-Type: text/plain" http-data=$rscData keep-result=no' . $fetchExtra . ';',
            '  :log info ("NextGan Auto-Backup pushed .rsc & saved local .backup for " . $cleanId);',
            '} on-error={',
            '  :log warning ("NextGan Auto-Backup push skipped for " . $cleanId);',
            '};',
            ':delay 2s;',
            '/file remove [find name=($fileBase . ".rsc")];',
        );
    }

    $scriptSource = implode("\r\n", $srcLines);
    $escapedSource = str_replace(array('\\', '"', '$'), array('\\\\', '\\"', '\\$'), implode("\n", $srcLines));

    $lines[] = '/system script add name="nextgan-auto-backup" policy=ftp,read,write,policy,test,sensitive source="' . $escapedSource . '"';
    $lines[] = '/system scheduler add name="nextgan-auto-backup" start-time=' . $time . ' interval=1d policy=ftp,read,write,policy,test,sensitive on-event="/system script run nextgan-auto-backup" comment="NextGan Daily Auto Backup"';
    $lines[] = '/system script run nextgan-auto-backup';

    return array(
        'script' => implode("\n", $lines) . "\n",
        'ros_script_source' => $scriptSource,
        'schedule_time' => $time,
        'ros_version' => $ros,
        'mode' => $mode,
    );
}

function ngwVaultBaseUrl() {
    $proto = 'http';
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $proto = strtolower(trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https' ? 'https' : 'http';
    } elseif (!empty($_SERVER['HTTP_CF_VISITOR']) && stripos((string)$_SERVER['HTTP_CF_VISITOR'], '"https"') !== false) {
        $proto = 'https';
    } elseif (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        $proto = 'https';
    } elseif (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        $proto = 'https';
    }

    $host = '';
    if (!empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
        $host = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_HOST'])[0]);
    } elseif (!empty($_SERVER['HTTP_HOST'])) {
        $host = trim((string)$_SERVER['HTTP_HOST']);
    } elseif (!empty($_SERVER['SERVER_NAME'])) {
        $host = trim((string)$_SERVER['SERVER_NAME']);
    } else {
        $host = 'localhost:3000';
    }
    $host = preg_replace('/[^A-Za-z0-9._:\-\[\]]/', '', $host);
    if ($host === '') {
        $host = 'localhost:3000';
    }
    return $proto . '://' . $host;
}

/**
 * Returns real server disk statistics (Total / Used / Free) plus MikroTik-Backups usage.
 */
function ngwVaultDiskStats() {
    $vaultRoot = ngwVaultEnsureInit();
    $cfg = ngwVaultLoadConfig();
    $total = @disk_total_space($vaultRoot);
    $free = @disk_free_space($vaultRoot);
    $totalBytes = ($total !== false && $total > 0) ? (float)$total : 0.0;
    $freeBytes = ($free !== false && $free >= 0) ? (float)$free : 0.0;
    $usedBytes = ($totalBytes > 0) ? max(0.0, $totalBytes - $freeBytes) : 0.0;
    $usedPct = ($totalBytes > 0) ? round(($usedBytes / $totalBytes) * 100, 1) : 0.0;

    $mkDir = $vaultRoot . DIRECTORY_SEPARATOR . $cfg['backup_root_folder'];
    $mkUsed = is_dir($mkDir) ? (float)ngwVaultDirSize($mkDir) : 0.0;

    return array(
        'total_bytes' => $totalBytes,
        'total_human' => $totalBytes > 0 ? ngwVaultFormatBytes($totalBytes) : '--',
        'used_bytes' => $usedBytes,
        'used_human' => $totalBytes > 0 ? ngwVaultFormatBytes($usedBytes) : '--',
        'free_bytes' => $freeBytes,
        'free_human' => $totalBytes > 0 ? ngwVaultFormatBytes($freeBytes) : '--',
        'used_pct' => $usedPct,
        'backups_used_bytes' => $mkUsed,
        'backups_used_human' => ngwVaultFormatBytes($mkUsed),
    );
}
