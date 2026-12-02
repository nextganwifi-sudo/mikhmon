<?php
/**
 * NextGan Standalone Backup & Local Storage Vault Core
 * Completely isolated from Mikhmon admin/reseller auth and runtime loops.
 * Stores files inside /backups/storage_vault (already blocked from direct HTTP by nginx.conf & server.ts).
 */

if (!defined('NGW_VAULT_LOADED')) {
    define('NGW_VAULT_LOADED', true);
}

define('NGW_VAULT_MAX_UPLOAD_BYTES', 100 * 1024 * 1024); // 100 MB per file
define('NGW_VAULT_MAX_PREVIEW_BYTES', 512 * 1024);       // 512 KB text preview limit

function ngwVaultBaseDir() {
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'storage_vault';
}

function ngwVaultConfigFile() {
    return ngwVaultBaseDir() . DIRECTORY_SEPARATOR . '.vault_config.php';
}

function ngwVaultThrottleFile() {
    return ngwVaultBaseDir() . DIRECTORY_SEPARATOR . '.vault_throttle.php';
}

/**
 * Ensures the vault root, parent /backups dir, protection files, and default MikroTik-Backups folder exist.
 */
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
        $defaultCfg = ngwVaultDefaultConfig();
        ngwVaultSaveConfig($defaultCfg);
    }

    $cfg = ngwVaultLoadConfig();
    $mkDir = $vaultRoot . DIRECTORY_SEPARATOR . $cfg['backup_root_folder'];
    if (!is_dir($mkDir)) {
        @mkdir($mkDir, 0750, true);
    }
    $stDir = $vaultRoot . DIRECTORY_SEPARATOR . ngwVaultStorageRootFolder();
    if (!is_dir($stDir)) {
        @mkdir($stDir, 0750, true);
    }
    return $vaultRoot;
}

function ngwVaultStorageRootFolder() {
    return 'storage';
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
        'users' => array(),
        'updated_at' => gmdate('c'),
    );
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
    if (!isset($cfg['users']) || !is_array($cfg['users'])) {
        $cfg['users'] = array();
    }
    return $cfg;
}

function ngwVaultSaveConfig(array $cfg) {
    $cfg['updated_at'] = gmdate('c');
    return ngwVaultWriteProtectedJson(ngwVaultConfigFile(), $cfg);
}

/**
 * Sanitizes a single file or folder name (no slashes, no dot-traversal, no reserved vault filenames).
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
 * Sanitizes a relative folder path into clean forward-slash segments (e.g. "clients/user1").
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
        if (strpos($seg, '.vault_') === 0 || strtolower($seg) === '.htaccess') {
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
 * Resolves a relative path strictly inside $rootDir using realpath() + trailing separator boundary check.
 * Rejects traversal, null bytes, symlinks, and protected vault metadata files.
 * Returns array('abs' => string, 'rel' => string) or null on violation.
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

    // Block vault root index.php guard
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
                // Verify parent is within rootReal and exists as a directory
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
    if (strpos($name, '.vault_') === 0 || strtolower($name) === '.htaccess' || $name === '.DS_Store') {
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
 * Lists folders and files inside $rootDir/$relPath.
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
        return array('path' => $resolved['rel'], 'items' => array(), 'total_size' => 0);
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

function ngwVaultCheckQuota($userRoot, $quotaMb, $additionalBytes = 0) {
    $quotaMb = (int)$quotaMb;
    if ($quotaMb <= 0) {
        return true;
    }
    $limitBytes = $quotaMb * 1024 * 1024;
    $used = ngwVaultDirSize($userRoot);
    return ($used + max(0, (int)$additionalBytes)) <= $limitBytes;
}

function ngwVaultDeleteRecursive($rootDir, $relPath) {
    $resolved = ngwVaultResolvePath($rootDir, $relPath, false);
    if ($resolved === null || $resolved['rel'] === '') {
        return false; // Never delete root itself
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
 * Executed only on incoming backup push (zero background polling).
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
 * Saves an uploaded/pushed MikroTik backup into:
 * <vault>/<backup_root_folder>/<YYYY-MM-DD>/<Identity>/<Identity>_<YYYY-MM-DD>.<ext>
 */
function ngwVaultStoreMikrotikBackup($identity, $type, $contentOrTmpPath, $isFilePath = false, $dateStr = '') {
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

    $pruned = ngwVaultPruneBackups($cfg);

    return array(
        'ok' => true,
        'identity' => $safeId,
        'date' => $dateStr,
        'type' => $type,
        'filename' => $filename,
        'path' => $fileRel,
        'size' => (int)@filesize($resolved['abs']),
        'size_human' => ngwVaultFormatBytes((int)@filesize($resolved['abs'])),
        'pruned_days' => $pruned,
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
    $lines[] = '# ================================================================';
    $lines[] = '# NextGan MikroTik Automatic Daily Backup (' . strtoupper($ros) . ' - ' . strtoupper($mode) . ')';
    $lines[] = '# Daily Schedule: ' . $time;
    $lines[] = '# Target Structure: MikroTik-Backups/<YYYY-MM-DD>/<Identity>/<Identity>_<YYYY-MM-DD>.(backup|rsc)';
    $lines[] = '# ================================================================';
    $lines[] = '';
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
        // HTTPS Push mode: creates local .backup & .rsc and pushes .rsc via HTTPS POST to mikrotik_push.php
        $fetchExtra = ($ros === 'v7') ? ' check-certificate=no' : '';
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
            '  :log warning ("NextGan Auto-Backup HTTPS push skipped for " . $cleanId . " (server unreachable or .rsc > 4KB — use FTP mode for large routers)");',
            '};',
            ':delay 2s;',
            '/file remove [find name=($fileBase . ".rsc")];',
        );
    }

    $scriptSource = implode("\r\n", $srcLines);
    $escapedSource = str_replace(array('\\', '"', '$'), array('\\\\', '\\"', '\\$'), implode("\n", $srcLines));

    $lines[] = '/system script add name="nextgan-auto-backup" policy=ftp,read,write,policy,test,sensitive source="' . $escapedSource . '"';
    $lines[] = '';
    $lines[] = '/system scheduler add name="nextgan-auto-backup" start-time=' . $time . ' interval=1d policy=ftp,read,write,policy,test,sensitive on-event="/system script run nextgan-auto-backup" comment="NextGan Daily Auto Backup"';
    $lines[] = '';
    $lines[] = '# Run immediately once to verify:';
    $lines[] = '# /system script run nextgan-auto-backup';

    return array(
        'script' => implode("\n", $lines) . "\n",
        'ros_script_source' => $scriptSource,
        'schedule_time' => $time,
        'ros_version' => $ros,
        'mode' => $mode,
    );
}

/**
 * Standalone Storage User Management & Authentication (100% isolated from Mikhmon Admin/Resellers).
 */
function ngwVaultFindUser(array $cfg, $username) {
    $needle = strtolower(trim((string)$username));
    if ($needle === '') {
        return null;
    }
    foreach ($cfg['users'] as $u) {
        if (isset($u['username']) && strtolower($u['username']) === $needle) {
            return $u;
        }
    }
    return null;
}

function ngwVaultFindUserById(array $cfg, $id) {
    $id = trim((string)$id);
    if ($id === '') {
        return null;
    }
    foreach ($cfg['users'] as $u) {
        if (isset($u['id']) && $u['id'] === $id) {
            return $u;
        }
    }
    return null;
}

function ngwVaultDisplayUserFolder($folder) {
    $norm = ngwVaultNormalizeRelPath($folder);
    if ($norm === null || $norm === '') {
        return '';
    }
    $prefix = ngwVaultStorageRootFolder() . '/';
    if (stripos($norm, $prefix) === 0) {
        return substr($norm, strlen($prefix));
    }
    if (stripos($norm, 'users/') === 0) {
        return substr($norm, 6);
    }
    return $norm;
}

function ngwVaultIsReservedBackupPath($folderInput) {
    $raw = str_replace('\\', '/', trim((string)$folderInput));
    if ($raw === '') {
        return false;
    }
    if (strpos($raw, '..') !== false || strpos($raw, "\0") !== false) {
        return true;
    }
    $norm = ngwVaultNormalizeRelPath($raw);
    if ($norm === null) {
        return true;
    }
    $cfg = ngwVaultLoadConfig();
    $backupRoot = strtolower((string)$cfg['backup_root_folder']);
    $firstSeg = strtolower(explode('/', $norm)[0]);
    if ($firstSeg === $backupRoot || $firstSeg === 'mikrotik-backups') {
        return true;
    }
    return false;
}

function ngwVaultSanitizeUserFolder($folder, $username) {
    $storageRoot = ngwVaultStorageRootFolder();
    $raw = str_replace('\\', '/', trim((string)$folder));
    $norm = ngwVaultNormalizeRelPath($raw);
    if ($norm !== null && $norm !== '') {
        // Strip leading storage/ or legacy users/ prefix so user always lives under storage/<custom>
        if (stripos($norm, $storageRoot . '/') === 0) {
            $norm = substr($norm, strlen($storageRoot) + 1);
        } elseif (strcasecmp($norm, $storageRoot) === 0) {
            $norm = '';
        } elseif (stripos($norm, 'users/') === 0) {
            $norm = substr($norm, 6);
        }
        $norm = ngwVaultNormalizeRelPath($norm);
    }

    $cfg = ngwVaultLoadConfig();
    $backupRoot = strtolower((string)$cfg['backup_root_folder']);
    if ($norm !== null && $norm !== '') {
        $firstSeg = strtolower(explode('/', $norm)[0]);
        if ($firstSeg === $backupRoot || $firstSeg === 'mikrotik-backups' || $firstSeg === strtolower($storageRoot)) {
            $norm = '';
        }
    }

    if ($norm === null || $norm === '') {
        $safeUser = preg_replace('/[^A-Za-z0-9._-]+/', '_', strtolower((string)$username));
        $safeUser = trim($safeUser, '._-');
        if ($safeUser === '') {
            $safeUser = 'user_' . substr(md5((string)$username), 0, 8);
        }
        return $storageRoot . '/' . $safeUser;
    }
    return $storageRoot . '/' . $norm;
}

function ngwVaultGetUserRoot(array $user) {
    $vaultRoot = ngwVaultEnsureInit();
    $storageRootName = ngwVaultStorageRootFolder();
    $storageRootAbs = $vaultRoot . DIRECTORY_SEPARATOR . $storageRootName;
    if (!is_dir($storageRootAbs)) {
        @mkdir($storageRootAbs, 0750, true);
    }
    $storageRootReal = realpath($storageRootAbs);
    if ($storageRootReal === false || !is_dir($storageRootReal)) {
        return null;
    }

    // STRICT ISOLATION: Storage users are ALWAYS confined to storage/<custom_folder>
    // and can NEVER access vault root or MikroTik-Backups (even legacy records).
    $folderRel = ngwVaultSanitizeUserFolder($user['folder'] ?? '', $user['username'] ?? 'user');
    $abs = $vaultRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $folderRel);
    if (!is_dir($abs)) {
        @mkdir($abs, 0750, true);
    }
    $resolved = ngwVaultResolvePath($vaultRoot, $folderRel, false);
    if ($resolved === null || !is_dir($resolved['abs'])) {
        return null;
    }
    // Double-check resolved path is strictly inside storage/
    if (strpos($resolved['abs'], $storageRootReal . DIRECTORY_SEPARATOR) !== 0) {
        return null;
    }
    return $resolved['abs'];
}

function ngwVaultListStorageFolders() {
    $vaultRoot = ngwVaultEnsureInit();
    $storageRootName = ngwVaultStorageRootFolder();
    $storageAbs = $vaultRoot . DIRECTORY_SEPARATOR . $storageRootName;
    if (!is_dir($storageAbs)) {
        return array();
    }
    $entries = @scandir($storageAbs);
    if ($entries === false) {
        return array();
    }
    $folders = array();
    foreach ($entries as $e) {
        if (ngwVaultIsHiddenEntry($e, false)) {
            continue;
        }
        $full = $storageAbs . DIRECTORY_SEPARATOR . $e;
        if (is_link($full) || !is_dir($full)) {
            continue;
        }
        $sz = ngwVaultDirSize($full);
        $folders[] = array(
            'name' => $e,
            'path' => $storageRootName . '/' . $e,
            'size_bytes' => $sz,
            'size_human' => ngwVaultFormatBytes($sz),
            'mtime' => @filemtime($full) ?: 0,
        );
    }
    usort($folders, function ($a, $b) {
        return strnatcasecmp($a['name'], $b['name']);
    });
    return $folders;
}

function ngwVaultClientIp() {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '127.0.0.1';
    return preg_replace('/[^0-9a-fA-F:.,]/', '', $ip);
}

function ngwVaultCheckLoginThrottle($username) {
    $data = ngwVaultReadProtectedJson(ngwVaultThrottleFile());
    if (!is_array($data)) {
        return array('blocked' => false, 'retry_after' => 0);
    }
    $key = hash('sha256', ngwVaultClientIp() . '|' . strtolower(trim((string)$username)));
    if (!isset($data[$key])) {
        return array('blocked' => false, 'retry_after' => 0);
    }
    $rec = $data[$key];
    $now = time();
    if (!empty($rec['locked_until']) && $rec['locked_until'] > $now) {
        return array('blocked' => true, 'retry_after' => (int)($rec['locked_until'] - $now));
    }
    return array('blocked' => false, 'retry_after' => 0);
}

function ngwVaultRecordLoginAttempt($username, $success) {
    $data = ngwVaultReadProtectedJson(ngwVaultThrottleFile());
    if (!is_array($data)) {
        $data = array();
    }
    $now = time();
    // Prune stale records > 1 hour
    foreach ($data as $k => $v) {
        if (isset($v['last']) && ($now - (int)$v['last']) > 3600) {
            unset($data[$k]);
        }
    }
    $key = hash('sha256', ngwVaultClientIp() . '|' . strtolower(trim((string)$username)));
    if ($success) {
        unset($data[$key]);
    } else {
        $rec = isset($data[$key]) ? $data[$key] : array('fails' => 0, 'first' => $now, 'last' => $now, 'locked_until' => 0);
        if (($now - (int)$rec['first']) > 900) {
            $rec = array('fails' => 0, 'first' => $now, 'last' => $now, 'locked_until' => 0);
        }
        $rec['fails'] = (int)$rec['fails'] + 1;
        $rec['last'] = $now;
        if ($rec['fails'] >= 5) {
            $rec['locked_until'] = $now + 900; // 15 minutes
        }
        $data[$key] = $rec;
    }
    ngwVaultWriteProtectedJson(ngwVaultThrottleFile(), $data);
}

function ngwVaultAuthenticateUser($username, $password) {
    ngwVaultEnsureInit();
    $username = trim((string)$username);
    $password = (string)$password;
    if ($username === '' || $password === '') {
        return array('ok' => false, 'error' => 'Username and password are required.');
    }

    $throttle = ngwVaultCheckLoginThrottle($username);
    if ($throttle['blocked']) {
        $mins = max(1, (int)ceil($throttle['retry_after'] / 60));
        return array('ok' => false, 'error' => 'Too many failed attempts. Try again in ' . $mins . ' min.');
    }

    $cfg = ngwVaultLoadConfig();
    $user = ngwVaultFindUser($cfg, $username);
    if ($user === null || empty($user['active']) || empty($user['password_hash'])) {
        ngwVaultRecordLoginAttempt($username, false);
        return array('ok' => false, 'error' => 'Invalid credentials or account disabled.');
    }

    if (!password_verify($password, $user['password_hash'])) {
        ngwVaultRecordLoginAttempt($username, false);
        return array('ok' => false, 'error' => 'Invalid credentials or account disabled.');
    }

    ngwVaultRecordLoginAttempt($username, true);
    return array('ok' => true, 'user' => $user);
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
    // Strip unsafe characters from host header
    $host = preg_replace('/[^A-Za-z0-9._:\-\[\]]/', '', $host);
    if ($host === '') {
        $host = 'localhost:3000';
    }
    return $proto . '://' . $host;
}

/**
 * Returns real server disk storage statistics (Total / Used / Free) plus Vault, Storage & MikroTik-Backups usage.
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

    $vaultUsed = (float)ngwVaultDirSize($vaultRoot);
    $mkDir = $vaultRoot . DIRECTORY_SEPARATOR . $cfg['backup_root_folder'];
    $mkUsed = is_dir($mkDir) ? (float)ngwVaultDirSize($mkDir) : 0.0;
    $stDir = $vaultRoot . DIRECTORY_SEPARATOR . ngwVaultStorageRootFolder();
    $stUsed = is_dir($stDir) ? (float)ngwVaultDirSize($stDir) : 0.0;

    return array(
        'total_bytes' => $totalBytes,
        'total_human' => $totalBytes > 0 ? ngwVaultFormatBytes($totalBytes) : '--',
        'used_bytes' => $usedBytes,
        'used_human' => $totalBytes > 0 ? ngwVaultFormatBytes($usedBytes) : '--',
        'free_bytes' => $freeBytes,
        'free_human' => $totalBytes > 0 ? ngwVaultFormatBytes($freeBytes) : '--',
        'used_pct' => $usedPct,
        'vault_used_bytes' => $vaultUsed,
        'vault_used_human' => ngwVaultFormatBytes($vaultUsed),
        'backups_used_bytes' => $mkUsed,
        'backups_used_human' => ngwVaultFormatBytes($mkUsed),
        'storage_used_bytes' => $stUsed,
        'storage_used_human' => ngwVaultFormatBytes($stUsed),
    );
}

