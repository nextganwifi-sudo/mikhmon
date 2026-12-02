<?php
/**
 * NextGan Standalone WebDAV Server (/backup/webdav.php)
 * Pure Network Storage / PC Drive server (Windows Explorer, RaiDrive, macOS Finder, Linux).
 * Completely isolated from Mikhmon software, routers, and MikroTik Backups.
 *
 * Role & Visibility Model:
 * - Super Admin (super_admin): Full access to ALL folders & files (Super Admin + Admin-created).
 * - Admin (admin): Access ONLY to folders explicitly granted by Super Admin + folders created by that Admin.
 *   Super Admin folders are strictly hidden and blocked unless explicitly granted.
 */

error_reporting(0);
@set_time_limit(0);
require_once __DIR__ . '/core.php';

header('X-Content-Type-Options: nosniff');
header('MS-Author-Via: DAV');
header('DAV: 1, 2');

ngwVaultEnsureInit();
$storageRoot = ngwStorageRootAbs();

// Extract HTTP Basic Auth credentials (supports Apache, Nginx FastCGI, PHP built-in)
$authUser = '';
$authPass = '';
if (isset($_SERVER['PHP_AUTH_USER'])) {
    $authUser = (string)$_SERVER['PHP_AUTH_USER'];
    $authPass = isset($_SERVER['PHP_AUTH_PW']) ? (string)$_SERVER['PHP_AUTH_PW'] : '';
} else {
    $hdr = '';
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $hdr = (string)$_SERVER['HTTP_AUTHORIZATION'];
    } elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $hdr = (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (stripos($hdr, 'Basic ') === 0) {
        $decoded = base64_decode(substr($hdr, 6), true);
        if ($decoded !== false && strpos($decoded, ':') !== false) {
            list($authUser, $authPass) = explode(':', $decoded, 2);
        }
    }
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function ngwDavSendUnauthorized() {
    http_response_code(401);
    header('WWW-Authenticate: Basic realm="NextGan Storage Server", charset="UTF-8"');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Authentication required.';
    exit;
}

if ($authUser === '' || $authPass === '') {
    ngwDavSendUnauthorized();
}

$auth = ngwVaultAuthenticateUser($authUser, $authPass);
if (!$auth['ok'] || empty($auth['user']) || empty($auth['user']['webdav_enabled'])) {
    ngwDavSendUnauthorized();
}

$user = $auth['user'];
$cfg = ngwStorageLoadConfig();

if ($storageRoot === null || !is_dir($storageRoot)) {
    http_response_code(500);
    exit('Storage directory unavailable.');
}

$canWrite = !empty($user['can_write']);
$quotaMb = (int)($user['quota_mb'] ?? 0);
$userRole = ngwStorageNormalizeRole($user['role'] ?? 'admin');

// Determine script base path dynamically (handles /backup/webdav.php and /mikhmon/backup/webdav.php)
$reqPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/backup/webdav.php', PHP_URL_PATH);
$scriptName = '/backup/webdav.php';
if (strpos($reqPath, '/mikhmon/backup/webdav.php') === 0) {
    $scriptName = '/mikhmon/backup/webdav.php';
} elseif (!empty($_SERVER['SCRIPT_NAME']) && substr((string)$_SERVER['SCRIPT_NAME'], -10) === 'webdav.php') {
    $sn = (string)$_SERVER['SCRIPT_NAME'];
    if (strpos($reqPath, $sn) === 0) {
        $scriptName = $sn;
    }
}

$relRaw = '';
if (isset($_SERVER['PATH_INFO']) && $_SERVER['PATH_INFO'] !== '') {
    $relRaw = (string)$_SERVER['PATH_INFO'];
} elseif (strpos($reqPath, $scriptName) === 0) {
    $relRaw = substr($reqPath, strlen($scriptName));
}
$relRaw = rawurldecode($relRaw);
$relPath = ngwVaultNormalizeRelPath($relRaw);
if ($relPath === null) {
    http_response_code(403);
    exit('Forbidden path.');
}

function ngwDavExtractRelFromDestUrl($destHdr, $scriptName) {
    $destUrlPath = (string)parse_url($destHdr, PHP_URL_PATH);
    $destUrlPath = rawurldecode($destUrlPath);
    $prefixes = array_unique(array($scriptName, '/backup/webdav.php', '/mikhmon/backup/webdav.php'));
    foreach ($prefixes as $pfx) {
        if ($pfx !== '' && strpos($destUrlPath, $pfx) === 0) {
            return ngwVaultNormalizeRelPath(substr($destUrlPath, strlen($pfx)));
        }
    }
    return null;
}

function ngwDavEncodeHref($baseScript, $rel, $isDir = false) {
    $href = rtrim($baseScript, '/');
    if ($rel !== '') {
        $parts = explode('/', $rel);
        foreach ($parts as $p) {
            $href .= '/' . rawurlencode($p);
        }
    }
    if ($isDir) {
        $href .= '/';
    }
    return $href;
}

function ngwDavXmlEscape($s) {
    return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function ngwDavGuessMime($path) {
    $ext = strtolower(pathinfo((string)$path, PATHINFO_EXTENSION));
    static $map = array(
        'txt' => 'text/plain; charset=utf-8',
        'log' => 'text/plain; charset=utf-8',
        'rsc' => 'text/plain; charset=utf-8',
        'json' => 'application/json',
        'xml' => 'application/xml',
        'csv' => 'text/csv',
        'pdf' => 'application/pdf',
        'zip' => 'application/zip',
        'rar' => 'application/vnd.rar',
        '7z' => 'application/x-7z-compressed',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'mp4' => 'video/mp4',
        'mp3' => 'audio/mpeg',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    );
    return isset($map[$ext]) ? $map[$ext] : 'application/octet-stream';
}

function ngwDavBuildPropResponse($href, $displayName, $isDir, $size, $mtime, $ctime, $absPath, $quotaInfo = null) {
    $etag = '"' . md5($absPath . '|' . $mtime . '|' . $size) . '"';
    $lastMod = gmdate('D, d M Y H:i:s', $mtime > 0 ? $mtime : time()) . ' GMT';
    $createdIso = gmdate('Y-m-d\TH:i:s\Z', $ctime > 0 ? $ctime : ($mtime > 0 ? $mtime : time()));

    $xml = "  <D:response>\n";
    $xml .= "    <D:href>" . ngwDavXmlEscape($href) . "</D:href>\n";
    $xml .= "    <D:propstat>\n";
    $xml .= "      <D:prop>\n";
    $xml .= "        <D:displayname>" . ngwDavXmlEscape($displayName) . "</D:displayname>\n";
    $xml .= "        <D:creationdate>" . ngwDavXmlEscape($createdIso) . "</D:creationdate>\n";
    $xml .= "        <D:getlastmodified>" . ngwDavXmlEscape($lastMod) . "</D:getlastmodified>\n";
    $xml .= "        <D:getetag>" . ngwDavXmlEscape($etag) . "</D:getetag>\n";
    if ($isDir) {
        $xml .= "        <D:resourcetype><D:collection/></D:resourcetype>\n";
        if (is_array($quotaInfo)) {
            $xml .= "        <D:quota-available-bytes>" . (string)$quotaInfo['avail'] . "</D:quota-available-bytes>\n";
            $xml .= "        <D:quota-used-bytes>" . (string)$quotaInfo['used'] . "</D:quota-used-bytes>\n";
        }
    } else {
        $xml .= "        <D:resourcetype/>\n";
        $xml .= "        <D:getcontentlength>" . (int)$size . "</D:getcontentlength>\n";
        $xml .= "        <D:getcontenttype>" . ngwDavXmlEscape(ngwDavGuessMime($absPath)) . "</D:getcontenttype>\n";
    }
    $xml .= "        <D:supportedlock>\n";
    $xml .= "          <D:lockentry><D:lockscope><D:exclusive/></D:lockscope><D:locktype><D:write/></D:locktype></D:lockentry>\n";
    $xml .= "        </D:supportedlock>\n";
    $xml .= "        <D:lockdiscovery/>\n";
    $xml .= "      </D:prop>\n";
    $xml .= "      <D:status>HTTP/1.1 200 OK</D:status>\n";
    $xml .= "    </D:propstat>\n";
    $xml .= "  </D:response>\n";
    return $xml;
}

switch ($method) {
    case 'OPTIONS':
        http_response_code(200);
        header('Allow: OPTIONS, GET, HEAD, PUT, DELETE, PROPFIND, PROPPATCH, MKCOL, MOVE, COPY, LOCK, UNLOCK');
        header('Content-Length: 0');
        exit;

    case 'PROPFIND':
        if (!ngwStorageCanAccessRelPath($user, $relPath, 'read', $cfg)) {
            http_response_code(404);
            exit;
        }
        $resolved = ngwVaultResolvePath($storageRoot, $relPath, false);
        if ($resolved === null) {
            http_response_code(404);
            exit;
        }
        $depthHdr = strtolower(trim((string)($_SERVER['HTTP_DEPTH'] ?? '1')));
        $depth = ($depthHdr === '0') ? 0 : (($depthHdr === 'infinity') ? 8 : 1);

        $abs = $resolved['abs'];
        $isDir = is_dir($abs);
        $mtime = @filemtime($abs) ?: time();
        $ctime = @filectime($abs) ?: $mtime;
        $size = $isDir ? 0 : (int)@filesize($abs);
        $disp = ($resolved['rel'] === '') ? 'NextGan-Storage' : basename($abs);

        $quotaInfo = null;
        if ($resolved['rel'] === '' && $isDir) {
            $freeDisk = @disk_free_space($storageRoot);
            $freeDisk = ($freeDisk !== false && $freeDisk >= 0) ? (float)$freeDisk : 0.0;
            if ($quotaMb > 0) {
                $limitBytes = (float)$quotaMb * 1024 * 1024;
                $usedBytes = (float)ngwStorageGetUserUsageBytes($user);
                $availBytes = max(0.0, min($freeDisk > 0 ? $freeDisk : $limitBytes, $limitBytes - $usedBytes));
                $quotaInfo = array('used' => number_format($usedBytes, 0, '.', ''), 'avail' => number_format($availBytes, 0, '.', ''));
            } else {
                $usedBytes = ($userRole === 'super_admin') ? (float)ngwVaultDirSize($storageRoot) : (float)ngwStorageGetUserUsageBytes($user);
                $quotaInfo = array('used' => number_format($usedBytes, 0, '.', ''), 'avail' => number_format($freeDisk, 0, '.', ''));
            }
        }

        $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n";
        $xml .= "<D:multistatus xmlns:D=\"DAV:\">\n";
        $xml .= ngwDavBuildPropResponse(
            ngwDavEncodeHref($scriptName, $resolved['rel'], $isDir),
            $disp,
            $isDir,
            $size,
            $mtime,
            $ctime,
            $abs,
            $quotaInfo
        );

        if ($isDir && $depth >= 1) {
            $queue = array(array('abs' => $abs, 'rel' => $resolved['rel'], 'lvl' => 1));
            $emitted = 0;
            $maxEmit = 5000;
            while (!empty($queue) && $emitted < $maxEmit) {
                $node = array_shift($queue);
                $isRootDir = ($node['rel'] === '');
                $entries = @scandir($node['abs']);
                if (!is_array($entries)) {
                    continue;
                }
                foreach ($entries as $e) {
                    if (ngwVaultIsHiddenEntry($e, false, false)) {
                        continue;
                    }
                    $childAbs = $node['abs'] . DIRECTORY_SEPARATOR . $e;
                    if (is_link($childAbs)) {
                        continue;
                    }
                    if ($isRootDir && $userRole !== 'super_admin' && !ngwStorageIsTopItemVisibleToUser($user, $e, $cfg)) {
                        continue;
                    }
                    $childRel = ($node['rel'] === '') ? $e : ($node['rel'] . '/' . $e);
                    $childIsDir = is_dir($childAbs);
                    $childMtime = @filemtime($childAbs) ?: time();
                    $childCtime = @filectime($childAbs) ?: $childMtime;
                    $childSize = $childIsDir ? 0 : (int)@filesize($childAbs);
                    $xml .= ngwDavBuildPropResponse(
                        ngwDavEncodeHref($scriptName, $childRel, $childIsDir),
                        $e,
                        $childIsDir,
                        $childSize,
                        $childMtime,
                        $childCtime,
                        $childAbs
                    );
                    $emitted++;
                    if ($childIsDir && $node['lvl'] < $depth && $emitted < $maxEmit) {
                        $queue[] = array('abs' => $childAbs, 'rel' => $childRel, 'lvl' => $node['lvl'] + 1);
                    }
                    if ($emitted >= $maxEmit) {
                        break;
                    }
                }
            }
        }
        $xml .= "</D:multistatus>\n";

        http_response_code(207);
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Length: ' . strlen($xml));
        echo $xml;
        exit;

    case 'PROPPATCH':
        if (!$canWrite) {
            http_response_code(403);
            exit('Read-only account.');
        }
        if (!ngwStorageCanAccessRelPath($user, $relPath, 'write', $cfg)) {
            http_response_code(403);
            exit;
        }
        $resolved = ngwVaultResolvePath($storageRoot, $relPath, false);
        if ($resolved === null) {
            http_response_code(404);
            exit;
        }
        $body = (string)@file_get_contents('php://input');
        // Acknowledge Windows/macOS attribute updates gracefully so Explorer shows zero property warnings
        $href = ngwDavEncodeHref($scriptName, $resolved['rel'], is_dir($resolved['abs']));
        $propXml = '';
        if (preg_match_all('/<(?:[A-Za-z0-9_-]+:)?(Win32CreationTime|Win32LastAccessTime|Win32LastModifiedTime|Win32FileAttributes|getlastmodified|displayname)\b[^>]*>/i', $body, $m)) {
            $seenProps = array();
            foreach ($m[1] as $pName) {
                $low = strtolower($pName);
                if (isset($seenProps[$low])) continue;
                $seenProps[$low] = true;
                if (stripos($pName, 'Win32') === 0) {
                    $propXml .= '        <Z:' . $pName . "/>\n";
                } else {
                    $propXml .= '        <D:' . $pName . "/>\n";
                }
            }
        }
        if ($propXml === '') {
            $propXml = "        <D:displayname/>\n";
        }
        if (preg_match('/<(?:[A-Za-z0-9_-]+:)?Win32LastModifiedTime[^>]*>([^<]+)</i', $body, $tm)) {
            $ts = @strtotime(trim($tm[1]));
            if ($ts !== false && $ts > 0) {
                @touch($resolved['abs'], $ts);
            }
        }
        $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n"
            . "<D:multistatus xmlns:D=\"DAV:\" xmlns:Z=\"urn:schemas-microsoft-com:\">\n"
            . "  <D:response>\n"
            . "    <D:href>" . ngwDavXmlEscape($href) . "</D:href>\n"
            . "    <D:propstat>\n"
            . "      <D:prop>\n" . $propXml . "      </D:prop>\n"
            . "      <D:status>HTTP/1.1 200 OK</D:status>\n"
            . "    </D:propstat>\n"
            . "  </D:response>\n"
            . "</D:multistatus>\n";
        http_response_code(207);
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Length: ' . strlen($xml));
        echo $xml;
        exit;

    case 'GET':
    case 'HEAD':
        if (!ngwStorageCanAccessRelPath($user, $relPath, 'read', $cfg)) {
            http_response_code(404);
            exit('Not found.');
        }
        $resolved = ngwVaultResolvePath($storageRoot, $relPath, false);
        if ($resolved === null) {
            http_response_code(404);
            exit('Not found.');
        }
        if (is_dir($resolved['abs'])) {
            http_response_code(200);
            header('Content-Type: text/plain; charset=utf-8');
            if ($method === 'GET') {
                echo "NextGan Standalone Storage Server (WebDAV).\nMount this URL as a Network Drive in Windows Explorer, RaiDrive, or macOS Finder.\n";
            }
            exit;
        }
        $sz = (int)@filesize($resolved['abs']);
        $mtime = @filemtime($resolved['abs']) ?: time();
        $etag = '"' . md5($resolved['abs'] . '|' . $mtime . '|' . $sz) . '"';
        $mime = ngwDavGuessMime($resolved['abs']);

        $start = 0;
        $end = $sz > 0 ? ($sz - 1) : 0;
        $isRange = false;
        if ($sz > 0 && !empty($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/i', trim((string)$_SERVER['HTTP_RANGE']), $rm)) {
            $rStart = $rm[1];
            $rEnd = $rm[2];
            if ($rStart === '' && $rEnd !== '') {
                $len = (int)$rEnd;
                $start = max(0, $sz - $len);
                $end = $sz - 1;
            } elseif ($rStart !== '') {
                $start = (int)$rStart;
                $end = ($rEnd !== '') ? min($sz - 1, (int)$rEnd) : ($sz - 1);
            }
            if ($start > $end || $start >= $sz) {
                http_response_code(416);
                header('Content-Range: bytes */' . $sz);
                exit;
            }
            $isRange = true;
        }

        if ($isRange) {
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $sz);
            header('Content-Length: ' . (($end - $start) + 1));
        } else {
            http_response_code(200);
            header('Content-Length: ' . $sz);
        }
        header('Content-Type: ' . $mime);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        header('ETag: ' . $etag);
        header('Accept-Ranges: bytes');

        if ($method === 'GET' && $sz > 0) {
            $fp = @fopen($resolved['abs'], 'rb');
            if ($fp) {
                if ($start > 0) {
                    @fseek($fp, $start);
                }
                $remaining = ($end - $start) + 1;
                while ($remaining > 0 && !feof($fp)) {
                    $chunkLen = min(65536, $remaining);
                    $buf = fread($fp, $chunkLen);
                    if ($buf === false || $buf === '') break;
                    echo $buf;
                    $remaining -= strlen($buf);
                    @flush();
                }
                fclose($fp);
            }
        }
        exit;

    case 'PUT':
        if (!$canWrite) {
            http_response_code(403);
            exit('Read-only account.');
        }
        if ($relPath === '') {
            http_response_code(405);
            exit;
        }
        $isTop = (strpos($relPath, '/') === false);
        if (!ngwStorageCanAccessRelPath($user, $relPath, $isTop ? 'create' : 'write', $cfg)) {
            http_response_code(403);
            exit('Folder access denied.');
        }
        $resolved = ngwVaultResolvePath($storageRoot, $relPath, true);
        if ($resolved === null) {
            http_response_code(409);
            exit('Parent folder missing or path invalid.');
        }
        if (is_dir($resolved['abs'])) {
            http_response_code(405);
            exit;
        }
        $existed = is_file($resolved['abs']);
        $oldSize = $existed ? (int)@filesize($resolved['abs']) : 0;

        $tmpFile = $resolved['abs'] . '.davtmp.' . getmypid() . '.' . mt_rand(1000, 9999);
        $in = @fopen('php://input', 'rb');
        $out = @fopen($tmpFile, 'wb');
        if (!$in || !$out) {
            if ($in) fclose($in);
            if ($out) fclose($out);
            @unlink($tmpFile);
            http_response_code(500);
            exit;
        }
        $written = 0;
        $tooBig = false;
        while (!feof($in)) {
            $chunk = fread($in, 65536);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $written += strlen($chunk);
            if ($written > NGW_VAULT_MAX_UPLOAD_BYTES) {
                $tooBig = true;
                break;
            }
            fwrite($out, $chunk);
        }
        fclose($in);
        fclose($out);

        if ($tooBig) {
            @unlink($tmpFile);
            http_response_code(413);
            exit('File too large.');
        }

        $delta = max(0, $written - $oldSize);
        if (!ngwStorageCheckQuota($user, $quotaMb, $delta)) {
            @unlink($tmpFile);
            http_response_code(507);
            exit('Storage quota exceeded.');
        }

        @chmod($tmpFile, 0640);
        if (!@rename($tmpFile, $resolved['abs'])) {
            @unlink($tmpFile);
            http_response_code(500);
            exit;
        }
        if ($isTop && !$existed) {
            ngwStorageRegisterCreatedTopItem($resolved['rel'], $user, false);
        }
        $mtime = @filemtime($resolved['abs']) ?: time();
        $szNow = (int)@filesize($resolved['abs']);
        header('ETag: "' . md5($resolved['abs'] . '|' . $mtime . '|' . $szNow) . '"');
        http_response_code($existed ? 204 : 201);
        exit;

    case 'MKCOL':
        if (!$canWrite) {
            http_response_code(403);
            exit('Read-only account.');
        }
        if ($relPath === '') {
            http_response_code(405);
            exit;
        }
        $mkBody = trim((string)@file_get_contents('php://input'));
        if ($mkBody !== '') {
            http_response_code(415);
            exit;
        }
        $isTop = (strpos($relPath, '/') === false);
        if (!ngwStorageCanAccessRelPath($user, $relPath, $isTop ? 'create' : 'write', $cfg)) {
            http_response_code(403);
            exit('Folder access denied or name reserved.');
        }
        $resolved = ngwVaultResolvePath($storageRoot, $relPath, true);
        if ($resolved === null) {
            http_response_code(409);
            exit('Parent folder does not exist.');
        }
        if (file_exists($resolved['abs'])) {
            http_response_code(405);
            exit;
        }
        if (!@mkdir($resolved['abs'], 0750)) {
            http_response_code(500);
            exit;
        }
        if ($isTop) {
            ngwStorageRegisterCreatedTopItem($resolved['rel'], $user, true);
        }
        http_response_code(201);
        exit;

    case 'DELETE':
        if (!$canWrite) {
            http_response_code(403);
            exit('Read-only account.');
        }
        if ($relPath === '') {
            http_response_code(403);
            exit;
        }
        if (!ngwStorageCanAccessRelPath($user, $relPath, 'delete', $cfg)) {
            http_response_code(403);
            exit('Cannot delete this folder.');
        }
        $resolved = ngwVaultResolvePath($storageRoot, $relPath, false);
        if ($resolved === null) {
            http_response_code(404);
            exit;
        }
        $isTop = (strpos($resolved['rel'], '/') === false);
        if (!ngwVaultDeleteRecursive($storageRoot, $resolved['rel'])) {
            http_response_code(500);
            exit;
        }
        if ($isTop) {
            ngwStorageHandleDeleteTopItem($resolved['rel']);
        }
        http_response_code(204);
        exit;

    case 'MOVE':
    case 'COPY':
        if (!$canWrite) {
            http_response_code(403);
            exit('Read-only account.');
        }
        if ($relPath === '') {
            http_response_code(403);
            exit;
        }
        $srcAccessOp = ($method === 'MOVE') ? 'delete' : 'read';
        if (!ngwStorageCanAccessRelPath($user, $relPath, $srcAccessOp, $cfg)) {
            http_response_code(403);
            exit;
        }
        $src = ngwVaultResolvePath($storageRoot, $relPath, false);
        if ($src === null || $src['rel'] === '') {
            http_response_code(404);
            exit;
        }
        $destHdr = trim((string)($_SERVER['HTTP_DESTINATION'] ?? ''));
        if ($destHdr === '') {
            http_response_code(400);
            exit;
        }
        $destRel = ngwDavExtractRelFromDestUrl($destHdr, $scriptName);
        if ($destRel === null || $destRel === '') {
            http_response_code(403);
            exit;
        }
        $dstIsTop = (strpos($destRel, '/') === false);
        if (!ngwStorageCanAccessRelPath($user, $destRel, $dstIsTop ? 'create' : 'write', $cfg)) {
            http_response_code(403);
            exit;
        }
        $dst = ngwVaultResolvePath($storageRoot, $destRel, true);
        if ($dst === null) {
            http_response_code(409);
            exit;
        }
        if ($src['abs'] === $dst['abs']) {
            http_response_code(403);
            exit;
        }
        $overwrite = strtoupper(trim((string)($_SERVER['HTTP_OVERWRITE'] ?? 'T'))) !== 'F';
        $dstExisted = file_exists($dst['abs']);
        if ($dstExisted && !$overwrite) {
            http_response_code(412);
            exit;
        }
        $srcIsTop = (strpos($src['rel'], '/') === false);

        if ($method === 'MOVE') {
            if ($dstExisted) {
                ngwVaultDeleteRecursive($storageRoot, $dst['rel']);
                if ($dstIsTop) {
                    ngwStorageHandleDeleteTopItem($dst['rel']);
                }
            }
            if (!@rename($src['abs'], $dst['abs'])) {
                http_response_code(500);
                exit;
            }
            if ($srcIsTop && $dstIsTop) {
                ngwStorageHandleRenameTopItem($src['rel'], $dst['rel']);
            } elseif ($srcIsTop && !$dstIsTop) {
                ngwStorageHandleDeleteTopItem($src['rel']);
            } elseif (!$srcIsTop && $dstIsTop) {
                ngwStorageRegisterCreatedTopItem($dst['rel'], $user, is_dir($dst['abs']));
            }
        } else {
            $srcSz = is_dir($src['abs']) ? ngwVaultDirSize($src['abs']) : (int)@filesize($src['abs']);
            if (!ngwStorageCheckQuota($user, $quotaMb, $srcSz)) {
                http_response_code(507);
                exit;
            }
            if ($dstExisted) {
                ngwVaultDeleteRecursive($storageRoot, $dst['rel']);
            }
            if (is_dir($src['abs'])) {
                if (!ngwStorageCopyDirRecursive($src['abs'], $dst['abs'])) {
                    http_response_code(500);
                    exit;
                }
            } else {
                if (!@copy($src['abs'], $dst['abs'])) {
                    http_response_code(500);
                    exit;
                }
                @chmod($dst['abs'], 0640);
            }
            if ($dstIsTop && !$dstExisted) {
                ngwStorageRegisterCreatedTopItem($dst['rel'], $user, is_dir($dst['abs']));
            }
        }
        http_response_code($dstExisted ? 204 : 201);
        exit;

    case 'LOCK':
        if (!$canWrite) {
            http_response_code(403);
            exit;
        }
        if ($relPath === '') {
            http_response_code(403);
            exit;
        }
        $isTop = (strpos($relPath, '/') === false);
        if (!ngwStorageCanAccessRelPath($user, $relPath, $isTop ? 'create' : 'write', $cfg)) {
            http_response_code(403);
            exit;
        }
        $resolved = ngwVaultResolvePath($storageRoot, $relPath, true);
        if ($resolved === null) {
            http_response_code(409);
            exit;
        }
        $createdEmpty = false;
        if (!file_exists($resolved['abs'])) {
            // RFC 4918 / Windows Explorer / Office pattern: LOCK on missing file creates empty resource
            if (@file_put_contents($resolved['abs'], '') === false) {
                http_response_code(500);
                exit;
            }
            @chmod($resolved['abs'], 0640);
            $createdEmpty = true;
            if ($isTop) {
                ngwStorageRegisterCreatedTopItem($resolved['rel'], $user, false);
            }
        }
        $lockToken = 'opaquelocktoken:' . ngwVaultGenerateToken(12);
        $lockHref = ngwDavEncodeHref($scriptName, $resolved['rel'], is_dir($resolved['abs']));
        $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n"
            . "<D:prop xmlns:D=\"DAV:\"><D:lockdiscovery><D:activelock>"
            . "<D:locktype><D:write/></D:locktype>"
            . "<D:lockscope><D:exclusive/></D:lockscope>"
            . "<D:depth>0</D:depth>"
            . "<D:timeout>Second-600</D:timeout>"
            . "<D:locktoken><D:href>" . $lockToken . "</D:href></D:locktoken>"
            . "<D:lockroot><D:href>" . ngwDavXmlEscape($lockHref) . "</D:href></D:lockroot>"
            . "</D:activelock></D:lockdiscovery></D:prop>\n";
        http_response_code($createdEmpty ? 201 : 200);
        header('Content-Type: application/xml; charset=utf-8');
        header('Lock-Token: <' . $lockToken . '>');
        header('Content-Length: ' . strlen($xml));
        echo $xml;
        exit;

    case 'UNLOCK':
        http_response_code(204);
        exit;

    default:
        http_response_code(405);
        header('Allow: OPTIONS, GET, HEAD, PUT, DELETE, PROPFIND, PROPPATCH, MKCOL, MOVE, COPY, LOCK, UNLOCK');
        exit;
}
