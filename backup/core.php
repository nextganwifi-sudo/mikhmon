<?php
/**
 * NextGan Standalone Backup & Local Storage Vault Core
 * Completely isolated from Mikhmon admin/reseller auth and runtime loops.
 * Stores files inside /backups/storage_vault (already blocked from direct HTTP by nginx.conf & server.ts).
 */

if (!defined('NGW_VAULT_LOADED')) {
    define('NGW_VAULT_LOADED', true);
}

define('NGW_VAULT_MAX_UPLOAD_BYTES', 2147483648); // 2 GB per file (streamed on disk)
define('NGW_VAULT_MAX_PREVIEW_BYTES', 512 * 1024); // 512 KB text preview limit

function ngwVaultBaseDir() {
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'storage_vault';
}

function ngwVaultConfigFile() {
    return ngwVaultBaseDir() . DIRECTORY_SEPARATOR . '.vault_config.php';
}

function ngwVaultThrottleFile() {
    return ngwVaultBaseDir() . DIRECTORY_SEPARATOR . '.vault_throttle.php';
}

function ngwStorageConfigFile() {
    return ngwVaultBaseDir() . DIRECTORY_SEPARATOR . '.storage_config.php';
}

function ngwStorageThrottleFile() {
    return ngwVaultBaseDir() . DIRECTORY_SEPARATOR . '.storage_throttle.php';
}

function ngwStorageRootAbs() {
    ngwVaultEnsureInit();
    $dir = ngwVaultBaseDir() . DIRECTORY_SEPARATOR . ngwVaultStorageRootFolder();
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $real = realpath($dir);
    return ($real !== false && is_dir($real)) ? $real : null;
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

function ngwVaultIsHiddenEntry($name, $isVaultRoot, $hideOsJunk = true) {
    if ($name === '.' || $name === '..') {
        return true;
    }
    if (strpos($name, '.vault_') === 0 || strpos($name, '.storage_') === 0 || strtolower($name) === '.htaccess') {
        return true;
    }
    if ($hideOsJunk && ($name === '.DS_Store' || $name === 'Thumbs.db' || $name === 'desktop.ini' || strpos($name, '._') === 0)) {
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
function ngwVaultListDir($rootDir, $relPath = '', $hideOsJunk = true) {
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
        if (ngwVaultIsHiddenEntry($entry, $isVaultRoot, $hideOsJunk)) {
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
 * Standalone Storage Server Users & Super Admin / Admin Folder Access Control
 * Completely isolated from Mikhmon Admin/Resellers & MikroTik Backups.
 */
function ngwStorageDefaultConfig() {
    return array(
        'users' => array(),
        'folders' => array(),
        'updated_at' => gmdate('c'),
    );
}

function ngwStorageNormalizeRole($role) {
    $r = strtolower(trim((string)$role));
    return ($r === 'super_admin' || $r === 'superadmin') ? 'super_admin' : 'admin';
}

function ngwStorageCleanFolderList($folders) {
    if (!is_array($folders)) {
        return array();
    }
    $out = array();
    $seen = array();
    foreach ($folders as $f) {
        $disp = ngwVaultDisplayUserFolder((string)$f);
        $top = trim((string)explode('/', $disp)[0]);
        $clean = ngwVaultSanitizeFilename($top);
        if ($clean === '') {
            continue;
        }
        $low = strtolower($clean);
        if ($low === 'mikrotik-backups' || $low === strtolower(ngwVaultStorageRootFolder())) {
            continue;
        }
        if (!isset($seen[$low])) {
            $seen[$low] = true;
            $out[] = $clean;
        }
    }
    return $out;
}

function ngwStorageLoadConfig() {
    ngwVaultEnsureInit();
    $file = ngwStorageConfigFile();
    $cfg = ngwVaultReadProtectedJson($file);
    if (!is_array($cfg)) {
        $cfg = ngwStorageDefaultConfig();
        // Auto-migrate legacy users from .vault_config.php if present
        $legacyCfg = ngwVaultReadProtectedJson(ngwVaultConfigFile());
        if (is_array($legacyCfg) && !empty($legacyCfg['users']) && is_array($legacyCfg['users'])) {
            foreach ($legacyCfg['users'] as $lu) {
                $uname = trim((string)($lu['username'] ?? ''));
                if ($uname === '') {
                    continue;
                }
                $legacyFolder = ngwVaultDisplayUserFolder((string)($lu['folder'] ?? $uname));
                $allowed = ngwStorageCleanFolderList(array($legacyFolder));
                $uid = !empty($lu['id']) ? (string)$lu['id'] : ('su_' . ngwVaultGenerateToken(8));
                $cfg['users'][] = array(
                    'id' => $uid,
                    'username' => $uname,
                    'password_hash' => (string)($lu['password_hash'] ?? ''),
                    'role' => 'admin',
                    'allowed_folders' => $allowed,
                    'quota_mb' => (int)($lu['quota_mb'] ?? 0),
                    'can_write' => !empty($lu['can_write']),
                    'webdav_enabled' => isset($lu['webdav_enabled']) ? !empty($lu['webdav_enabled']) : true,
                    'active' => isset($lu['active']) ? !empty($lu['active']) : true,
                    'created_at' => (string)($lu['created_at'] ?? gmdate('c')),
                    'updated_at' => (string)($lu['updated_at'] ?? gmdate('c')),
                );
                foreach ($allowed as $af) {
                    if (!isset($cfg['folders'][$af])) {
                        $cfg['folders'][$af] = array(
                            'name' => $af,
                            'type' => 'dir',
                            'created_by_id' => $uid,
                            'created_by_username' => $uname,
                            'created_by_role' => 'admin',
                            'created_at' => gmdate('c'),
                        );
                    }
                }
            }
        }
        ngwStorageSaveConfig($cfg);
    }

    if (!isset($cfg['users']) || !is_array($cfg['users'])) {
        $cfg['users'] = array();
    }
    if (!isset($cfg['folders']) || !is_array($cfg['folders'])) {
        $cfg['folders'] = array();
    }
    foreach ($cfg['users'] as &$u) {
        $u['role'] = ngwStorageNormalizeRole($u['role'] ?? 'admin');
        if (!isset($u['allowed_folders']) || !is_array($u['allowed_folders'])) {
            $u['allowed_folders'] = !empty($u['folder']) ? ngwStorageCleanFolderList(array($u['folder'])) : array();
        } else {
            $u['allowed_folders'] = ngwStorageCleanFolderList($u['allowed_folders']);
        }
        $u['quota_mb'] = max(0, (int)($u['quota_mb'] ?? 0));
        $u['can_write'] = !empty($u['can_write']);
        $u['webdav_enabled'] = isset($u['webdav_enabled']) ? !empty($u['webdav_enabled']) : true;
        $u['active'] = isset($u['active']) ? !empty($u['active']) : true;
    }
    unset($u);
    return $cfg;
}

function ngwStorageSaveConfig(array $cfg) {
    $cfg['updated_at'] = gmdate('c');
    return ngwVaultWriteProtectedJson(ngwStorageConfigFile(), $cfg);
}

function ngwVaultFindUser(array $cfg, $username) {
    $needle = strtolower(trim((string)$username));
    if ($needle === '' || empty($cfg['users']) || !is_array($cfg['users'])) {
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
    if ($id === '' || empty($cfg['users']) || !is_array($cfg['users'])) {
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
    return ngwStorageRootAbs();
}

function ngwStorageFindFolderMetaCaseInsensitive(array $cfg, $itemName) {
    $needle = strtolower((string)$itemName);
    if ($needle === '' || empty($cfg['folders']) || !is_array($cfg['folders'])) {
        return null;
    }
    if (isset($cfg['folders'][$itemName]) && is_array($cfg['folders'][$itemName])) {
        return $cfg['folders'][$itemName];
    }
    foreach ($cfg['folders'] as $k => $v) {
        if (strtolower((string)$k) === $needle && is_array($v)) {
            return $v;
        }
    }
    return null;
}

function ngwStorageTopItemExistsCaseInsensitive($itemName) {
    $storageRoot = ngwStorageRootAbs();
    if ($storageRoot === null) {
        return false;
    }
    $needle = strtolower(trim((string)$itemName));
    if ($needle === '') {
        return false;
    }
    $entries = @scandir($storageRoot);
    if (!is_array($entries)) {
        return false;
    }
    foreach ($entries as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }
        if (strtolower($e) === $needle) {
            return $e;
        }
    }
    return false;
}

/**
 * Returns lowercase map of top-level folder/item names an Admin can access,
 * or null if user is Super Admin (all folders accessible).
 */
function ngwStorageGetAdminAllowedMap(array $user, array $cfg = null) {
    if (ngwStorageNormalizeRole($user['role'] ?? 'admin') === 'super_admin') {
        return null;
    }
    if ($cfg === null) {
        $cfg = ngwStorageLoadConfig();
    }
    $map = array();
    if (!empty($user['allowed_folders']) && is_array($user['allowed_folders'])) {
        foreach ($user['allowed_folders'] as $f) {
            $clean = ngwVaultSanitizeFilename($f);
            if ($clean !== '') {
                $map[strtolower($clean)] = $clean;
            }
        }
    }
    $uid = (string)($user['id'] ?? '');
    if ($uid !== '' && !empty($cfg['folders']) && is_array($cfg['folders'])) {
        foreach ($cfg['folders'] as $fName => $meta) {
            if (!is_array($meta)) {
                continue;
            }
            if (!empty($meta['created_by_id']) && (string)$meta['created_by_id'] === $uid) {
                $clean = ngwVaultSanitizeFilename($fName);
                if ($clean !== '') {
                    $map[strtolower($clean)] = $clean;
                }
            }
        }
    }
    return $map;
}

/**
 * Checks whether $user can see a specific top-level item directly under storage/.
 * - Super Admin: ALWAYS true (sees Super Admin folders + Admin-created folders + everything).
 * - Admin: true ONLY IF explicitly assigned by Super Admin OR created by this Admin themselves.
 */
function ngwStorageIsTopItemVisibleToUser(array $user, $entryName, array $cfg = null) {
    if (ngwStorageNormalizeRole($user['role'] ?? 'admin') === 'super_admin') {
        return true;
    }
    $allowed = ngwStorageGetAdminAllowedMap($user, $cfg);
    return is_array($allowed) && isset($allowed[strtolower((string)$entryName)]);
}

/**
 * Checks whether $user can perform $op ('read', 'write', 'create', 'delete', 'rename') on $relPath inside storage/.
 */
function ngwStorageCanAccessRelPath(array $user, $relPath, $op = 'read', array $cfg = null) {
    $norm = ngwVaultNormalizeRelPath($relPath);
    if ($norm === null) {
        return false;
    }
    $role = ngwStorageNormalizeRole($user['role'] ?? 'admin');
    if ($cfg === null) {
        $cfg = ngwStorageLoadConfig();
    }

    if ($norm === '') {
        if ($op === 'delete' || $op === 'rename') {
            return false;
        }
        return true;
    }

    if ($role === 'super_admin') {
        return true;
    }

    $segs = explode('/', $norm);
    $top = $segs[0];
    $isTopLevel = (count($segs) === 1);
    $meta = ngwStorageFindFolderMetaCaseInsensitive($cfg, $top);
    $uid = (string)($user['id'] ?? '');
    $isCreator = ($uid !== '' && is_array($meta) && isset($meta['created_by_id']) && (string)$meta['created_by_id'] === $uid);
    $isAllowed = ngwStorageIsTopItemVisibleToUser($user, $top, $cfg);

    if ($op === 'create' && $isTopLevel) {
        $existing = ngwStorageTopItemExistsCaseInsensitive($top);
        if ($existing !== false) {
            // Allow overwrite/access only if already allowed to this Admin; otherwise deny so hidden Super Admin folders can't be collided/probed.
            return $isAllowed;
        }
        return true;
    }

    if (!$isAllowed) {
        return false;
    }

    // Protect Super-Admin-owned shared root folders from being deleted or renamed directly by an Admin
    // (Admins can still upload/create/rename/delete files & subfolders INSIDE a shared folder if can_write is true).
    if ($isTopLevel && ($op === 'delete' || $op === 'rename')) {
        if ($isCreator) {
            return true;
        }
        if (is_array($meta) && ($meta['created_by_role'] ?? 'super_admin') === 'super_admin') {
            return false;
        }
        return false;
    }

    return true;
}

function ngwStorageRegisterCreatedTopItem($itemName, array $user, $isDir = true) {
    $clean = ngwVaultSanitizeFilename($itemName);
    if ($clean === '') {
        return;
    }
    $cfg = ngwStorageLoadConfig();
    $existingMeta = ngwStorageFindFolderMetaCaseInsensitive($cfg, $clean);
    if ($existingMeta !== null) {
        return;
    }
    $role = ngwStorageNormalizeRole($user['role'] ?? 'super_admin');
    $cfg['folders'][$clean] = array(
        'name' => $clean,
        'type' => $isDir ? 'dir' : 'file',
        'created_by_id' => (string)($user['id'] ?? ''),
        'created_by_username' => (string)($user['username'] ?? ''),
        'created_by_role' => $role,
        'created_at' => gmdate('c'),
    );
    ngwStorageSaveConfig($cfg);
}

function ngwStorageHandleRenameTopItem($oldName, $newName) {
    $oldClean = ngwVaultSanitizeFilename($oldName);
    $newClean = ngwVaultSanitizeFilename($newName);
    if ($oldClean === '' || $newClean === '' || $oldClean === $newClean) {
        return;
    }
    $cfg = ngwStorageLoadConfig();
    $changed = false;
    foreach ($cfg['folders'] as $k => $v) {
        if (strcasecmp((string)$k, $oldClean) === 0) {
            unset($cfg['folders'][$k]);
            if (is_array($v)) {
                $v['name'] = $newClean;
                $cfg['folders'][$newClean] = $v;
            }
            $changed = true;
            break;
        }
    }
    foreach ($cfg['users'] as &$u) {
        if (!empty($u['allowed_folders']) && is_array($u['allowed_folders'])) {
            foreach ($u['allowed_folders'] as $idx => $af) {
                if (strcasecmp((string)$af, $oldClean) === 0) {
                    $u['allowed_folders'][$idx] = $newClean;
                    $changed = true;
                }
            }
            $u['allowed_folders'] = ngwStorageCleanFolderList($u['allowed_folders']);
        }
    }
    unset($u);
    if ($changed) {
        ngwStorageSaveConfig($cfg);
    }
}

function ngwStorageHandleDeleteTopItem($itemName) {
    $clean = ngwVaultSanitizeFilename($itemName);
    if ($clean === '') {
        return;
    }
    $cfg = ngwStorageLoadConfig();
    $changed = false;
    foreach ($cfg['folders'] as $k => $v) {
        if (strcasecmp((string)$k, $clean) === 0) {
            unset($cfg['folders'][$k]);
            $changed = true;
        }
    }
    foreach ($cfg['users'] as &$u) {
        if (!empty($u['allowed_folders']) && is_array($u['allowed_folders'])) {
            $filtered = array();
            foreach ($u['allowed_folders'] as $af) {
                if (strcasecmp((string)$af, $clean) !== 0) {
                    $filtered[] = $af;
                } else {
                    $changed = true;
                }
            }
            $u['allowed_folders'] = $filtered;
        }
    }
    unset($u);
    if ($changed) {
        ngwStorageSaveConfig($cfg);
    }
}

/**
 * Lists directory contents inside storage/ strictly filtered by user's role & folder ACL.
 */
function ngwStorageListVisibleDir(array $user, $relPath = '', $hideOsJunk = true) {
    $storageRoot = ngwStorageRootAbs();
    if ($storageRoot === null) {
        return null;
    }
    $cfg = ngwStorageLoadConfig();
    if (!ngwStorageCanAccessRelPath($user, $relPath, 'read', $cfg)) {
        return null;
    }
    $resolved = ngwVaultResolvePath($storageRoot, $relPath, false);
    if ($resolved === null || !is_dir($resolved['abs'])) {
        return null;
    }
    $entries = @scandir($resolved['abs']);
    if ($entries === false) {
        return array('path' => $resolved['rel'], 'items' => array(), 'total_size' => 0, 'total_size_human' => '0 B');
    }

    $isRoot = ($resolved['rel'] === '');
    $role = ngwStorageNormalizeRole($user['role'] ?? 'admin');
    $dirs = array();
    $files = array();
    $totalSize = 0;

    foreach ($entries as $entry) {
        if (ngwVaultIsHiddenEntry($entry, false, $hideOsJunk)) {
            continue;
        }
        $full = $resolved['abs'] . DIRECTORY_SEPARATOR . $entry;
        if (is_link($full)) {
            continue;
        }
        if ($isRoot && $role !== 'super_admin' && !ngwStorageIsTopItemVisibleToUser($user, $entry, $cfg)) {
            continue;
        }
        $itemRel = $isRoot ? $entry : ($resolved['rel'] . '/' . $entry);
        $mtime = @filemtime($full) ?: 0;

        $meta = $isRoot ? ngwStorageFindFolderMetaCaseInsensitive($cfg, $entry) : null;
        $ownerRole = is_array($meta) ? ($meta['created_by_role'] ?? 'super_admin') : 'super_admin';
        $ownerName = is_array($meta) ? ($meta['created_by_username'] ?? '') : '';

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
                'owner_role' => $ownerRole,
                'owner_name' => $ownerName,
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
                'owner_role' => $ownerRole,
                'owner_name' => $ownerName,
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

function ngwStorageGetUserUsageBytes(array $user) {
    $storageRoot = ngwStorageRootAbs();
    if ($storageRoot === null) {
        return 0;
    }
    if (ngwStorageNormalizeRole($user['role'] ?? 'admin') === 'super_admin') {
        return ngwVaultDirSize($storageRoot);
    }
    $cfg = ngwStorageLoadConfig();
    $entries = @scandir($storageRoot);
    if (!is_array($entries)) {
        return 0;
    }
    $sum = 0;
    foreach ($entries as $entry) {
        if (ngwVaultIsHiddenEntry($entry, false, false)) {
            continue;
        }
        if (!ngwStorageIsTopItemVisibleToUser($user, $entry, $cfg)) {
            continue;
        }
        $p = $storageRoot . DIRECTORY_SEPARATOR . $entry;
        if (is_link($p)) {
            continue;
        }
        if (is_dir($p)) {
            $sum += ngwVaultDirSize($p);
        } elseif (is_file($p)) {
            $sum += (int)@filesize($p);
        }
    }
    return $sum;
}

function ngwStorageCheckQuota(array $user, $quotaMb, $additionalBytes = 0) {
    $quotaMb = (int)$quotaMb;
    if ($quotaMb <= 0) {
        return true;
    }
    $limitBytes = $quotaMb * 1024 * 1024;
    $used = ngwStorageGetUserUsageBytes($user);
    return ($used + max(0, (int)$additionalBytes)) <= $limitBytes;
}

function ngwStorageCopyDirRecursive($srcAbs, $dstAbs) {
    if (!is_dir($srcAbs) || is_link($srcAbs)) {
        return false;
    }
    if (!is_dir($dstAbs) && !@mkdir($dstAbs, 0750, true)) {
        return false;
    }
    $entries = @scandir($srcAbs);
    if (!is_array($entries)) {
        return false;
    }
    foreach ($entries as $e) {
        if (ngwVaultIsHiddenEntry($e, false, false)) {
            continue;
        }
        $s = $srcAbs . DIRECTORY_SEPARATOR . $e;
        $d = $dstAbs . DIRECTORY_SEPARATOR . $e;
        if (is_link($s)) {
            continue;
        }
        if (is_dir($s)) {
            if (!ngwStorageCopyDirRecursive($s, $d)) {
                return false;
            }
        } elseif (is_file($s)) {
            if (!@copy($s, $d)) {
                return false;
            }
            @chmod($d, 0640);
        }
    }
    return true;
}

function ngwVaultListStorageFolders() {
    $storageAbs = ngwStorageRootAbs();
    if ($storageAbs === null || !is_dir($storageAbs)) {
        return array();
    }
    $cfg = ngwStorageLoadConfig();
    $entries = @scandir($storageAbs);
    if ($entries === false) {
        return array();
    }
    $folders = array();
    foreach ($entries as $e) {
        if (ngwVaultIsHiddenEntry($e, false, true)) {
            continue;
        }
        $full = $storageAbs . DIRECTORY_SEPARATOR . $e;
        if (is_link($full) || !is_dir($full)) {
            continue;
        }
        $sz = ngwVaultDirSize($full);
        $meta = ngwStorageFindFolderMetaCaseInsensitive($cfg, $e);
        $folders[] = array(
            'name' => $e,
            'path' => $e,
            'size_bytes' => $sz,
            'size_human' => ngwVaultFormatBytes($sz),
            'mtime' => @filemtime($full) ?: 0,
            'owner_role' => is_array($meta) ? ($meta['created_by_role'] ?? 'super_admin') : 'super_admin',
            'owner_username' => is_array($meta) ? ($meta['created_by_username'] ?? '') : '',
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
    $data = ngwVaultReadProtectedJson(ngwStorageThrottleFile());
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
    $data = ngwVaultReadProtectedJson(ngwStorageThrottleFile());
    if (!is_array($data)) {
        $data = array();
    }
    $now = time();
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
            $rec['locked_until'] = $now + 900;
        }
        $data[$key] = $rec;
    }
    ngwVaultWriteProtectedJson(ngwStorageThrottleFile(), $data);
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

    $cfg = ngwStorageLoadConfig();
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

