<?php
/**
 * NextGan Standalone WebDAV Server (/backup/webdav.php)
 * Allows mounting the Storage Vault (or a Storage User's isolated folder)
 * directly in Windows File Explorer, macOS Finder, Linux, or RaiDrive.
 *
 * Security:
 * - Authenticated strictly against standalone Storage Users (isolated from Mikhmon Admin/Resellers).
 * - Strict realpath() + boundary confinement per user's assigned folder.
 * - Enforces can_write and quota_mb.
 * - Zero background processes, zero interference with Mikhmon.
 */

error_reporting(0);
require_once __DIR__ . '/core.php';

header('X-Content-Type-Options: nosniff');
header('MS-Author-Via: DAV');
header('DAV: 1, 2');

ngwVaultEnsureInit();

// Extract HTTP Basic Auth credentials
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
    header('WWW-Authenticate: Basic realm="NextGan Storage Vault", charset="UTF-8"');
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
$userRoot = ngwVaultGetUserRoot($user);
if ($userRoot === null || !is_dir($userRoot)) {
    http_response_code(500);
    exit('Storage directory unavailable.');
}

$canWrite = !empty($user['can_write']);
$quotaMb = (int)($user['quota_mb'] ?? 0);
$vaultReal = realpath(ngwVaultBaseDir());

// Determine script base path and target relative path inside user's root
$scriptName = '/backup/webdav.php';
$reqPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? $scriptName, PHP_URL_PATH);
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

function ngwDavBuildPropResponse($href, $displayName, $isDir, $size, $mtime, $absPath) {
    $etag = '"' . md5($absPath . '|' . $mtime . '|' . $size) . '"';
    $lastMod = gmdate('D, d M Y H:i:s', $mtime > 0 ? $mtime : time()) . ' GMT';
    $xml = "  <D:response>\n";
    $xml .= "    <D:href>" . ngwDavXmlEscape($href) . "</D:href>\n";
    $xml .= "    <D:propstat>\n";
    $xml .= "      <D:prop>\n";
    $xml .= "        <D:displayname>" . ngwDavXmlEscape($displayName) . "</D:displayname>\n";
    if ($isDir) {
        $xml .= "        <D:resourcetype><D:collection/></D:resourcetype>\n";
    } else {
        $xml .= "        <D:resourcetype/>\n";
        $xml .= "        <D:getcontentlength>" . (int)$size . "</D:getcontentlength>\n";
        $xml .= "        <D:getcontenttype>application/octet-stream</D:getcontenttype>\n";
    }
    $xml .= "        <D:getlastmodified>" . ngwDavXmlEscape($lastMod) . "</D:getlastmodified>\n";
    $xml .= "        <D:getetag>" . ngwDavXmlEscape($etag) . "</D:getetag>\n";
    $xml .= "        <D:supportedlock>\n";
    $xml .= "          <D:lockentry><D:lockscope><D:exclusive/></D:lockscope><D:locktype><D:write/></D:locktype></D:lockentry>\n";
    $xml .= "        </D:supportedlock>\n";
    $xml .= "      </D:prop>\n";
    $xml .= "      <D:status>HTTP/1.1 200 OK</D:status>\n";
    $xml .= "    </D:propstat>\n";
    $xml .= "  </D:response>\n";
    return $xml;
}

switch ($method) {
    case 'OPTIONS':
        http_response_code(200);
        header('Allow: OPTIONS, GET, HEAD, PUT, DELETE, PROPFIND, MKCOL, MOVE, COPY, LOCK, UNLOCK');
        header('Content-Length: 0');
        exit;

    case 'PROPFIND':
        $resolved = ngwVaultResolvePath($userRoot, $relPath, false);
        if ($resolved === null) {
            http_response_code(404);
            exit;
        }
        $depthHdr = strtolower(trim((string)($_SERVER['HTTP_DEPTH'] ?? '1')));
        $depth = ($depthHdr === '0') ? 0 : 1;

        $abs = $resolved['abs'];
        $isDir = is_dir($abs);
        $mtime = @filemtime($abs) ?: time();
        $size = $isDir ? 0 : (int)@filesize($abs);
        $disp = ($resolved['rel'] === '') ? ($user['username'] ?? 'Storage') : basename($abs);

        $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n";
        $xml .= "<D:multistatus xmlns:D=\"DAV:\">\n";
        $xml .= ngwDavBuildPropResponse(
            ngwDavEncodeHref($scriptName, $resolved['rel'], $isDir),
            $disp,
            $isDir,
            $size,
            $mtime,
            $abs
        );

        if ($isDir && $depth >= 1) {
            $isVaultRoot = ($vaultReal !== false && $abs === $vaultReal);
            $entries = @scandir($abs);
            if (is_array($entries)) {
                foreach ($entries as $e) {
                    if (ngwVaultIsHiddenEntry($e, $isVaultRoot)) {
                        continue;
                    }
                    $childAbs = $abs . DIRECTORY_SEPARATOR . $e;
                    if (is_link($childAbs)) {
                        continue;
                    }
                    $childRel = ($resolved['rel'] === '') ? $e : ($resolved['rel'] . '/' . $e);
                    $childIsDir = is_dir($childAbs);
                    $childMtime = @filemtime($childAbs) ?: time();
                    $childSize = $childIsDir ? 0 : (int)@filesize($childAbs);
                    $xml .= ngwDavBuildPropResponse(
                        ngwDavEncodeHref($scriptName, $childRel, $childIsDir),
                        $e,
                        $childIsDir,
                        $childSize,
                        $childMtime,
                        $childAbs
                    );
                }
            }
        }
        $xml .= "</D:multistatus>\n";

        http_response_code(207);
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Length: ' . strlen($xml));
        echo $xml;
        exit;

    case 'GET':
    case 'HEAD':
        $resolved = ngwVaultResolvePath($userRoot, $relPath, false);
        if ($resolved === null) {
            http_response_code(404);
            exit('Not found.');
        }
        if (is_dir($resolved['abs'])) {
            http_response_code(200);
            header('Content-Type: text/plain; charset=utf-8');
            if ($method === 'GET') {
                echo "NextGan Storage Vault WebDAV Directory.\nMount this URL in Windows Explorer, macOS Finder, or RaiDrive.\n";
            }
            exit;
        }
        $sz = (int)@filesize($resolved['abs']);
        $mtime = @filemtime($resolved['abs']) ?: time();
        $etag = '"' . md5($resolved['abs'] . '|' . $mtime . '|' . $sz) . '"';
        http_response_code(200);
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . $sz);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        header('ETag: ' . $etag);
        header('Accept-Ranges: none');
        if ($method === 'GET') {
            $fp = @fopen($resolved['abs'], 'rb');
            if ($fp) {
                while (!feof($fp)) {
                    echo fread($fp, 65536);
                    flush();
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
        $resolved = ngwVaultResolvePath($userRoot, $relPath, true);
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
        if (!ngwVaultCheckQuota($userRoot, $quotaMb, $delta)) {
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
        $resolved = ngwVaultResolvePath($userRoot, $relPath, true);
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
        $resolved = ngwVaultResolvePath($userRoot, $relPath, false);
        if ($resolved === null) {
            http_response_code(404);
            exit;
        }
        if (!ngwVaultDeleteRecursive($userRoot, $resolved['rel'])) {
            http_response_code(500);
            exit;
        }
        http_response_code(204);
        exit;

    case 'MOVE':
    case 'COPY':
        if (!$canWrite) {
            http_response_code(403);
            exit('Read-only account.');
        }
        $src = ngwVaultResolvePath($userRoot, $relPath, false);
        if ($src === null || $src['rel'] === '') {
            http_response_code(404);
            exit;
        }
        $destHdr = trim((string)($_SERVER['HTTP_DESTINATION'] ?? ''));
        if ($destHdr === '') {
            http_response_code(400);
            exit;
        }
        $destUrlPath = (string)parse_url($destHdr, PHP_URL_PATH);
        $destRaw = '';
        if (strpos($destUrlPath, $scriptName) === 0) {
            $destRaw = rawurldecode(substr($destUrlPath, strlen($scriptName)));
        } else {
            http_response_code(403);
            exit;
        }
        $destRel = ngwVaultNormalizeRelPath($destRaw);
        if ($destRel === null || $destRel === '') {
            http_response_code(403);
            exit;
        }
        $dst = ngwVaultResolvePath($userRoot, $destRel, true);
        if ($dst === null) {
            http_response_code(409);
            exit;
        }
        $overwrite = strtoupper(trim((string)($_SERVER['HTTP_OVERWRITE'] ?? 'T'))) !== 'F';
        $dstExisted = file_exists($dst['abs']);
        if ($dstExisted && !$overwrite) {
            http_response_code(412);
            exit;
        }
        if ($method === 'MOVE') {
            if ($dstExisted) {
                ngwVaultDeleteRecursive($userRoot, $dst['rel']);
            }
            if (!@rename($src['abs'], $dst['abs'])) {
                http_response_code(500);
                exit;
            }
        } else {
            if (is_dir($src['abs'])) {
                http_response_code(501);
                exit;
            }
            $srcSz = (int)@filesize($src['abs']);
            if (!ngwVaultCheckQuota($userRoot, $quotaMb, $srcSz)) {
                http_response_code(507);
                exit;
            }
            if (!@copy($src['abs'], $dst['abs'])) {
                http_response_code(500);
                exit;
            }
            @chmod($dst['abs'], 0640);
        }
        http_response_code($dstExisted ? 204 : 201);
        exit;

    case 'LOCK':
        if (!$canWrite) {
            http_response_code(403);
            exit;
        }
        $lockToken = 'opaquelocktoken:' . ngwVaultGenerateToken(12);
        $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n"
            . "<D:prop xmlns:D=\"DAV:\"><D:lockdiscovery><D:activelock>"
            . "<D:locktype><D:write/></D:locktype>"
            . "<D:lockscope><D:exclusive/></D:lockscope>"
            . "<D:depth>0</D:depth>"
            . "<D:timeout>Second-600</D:timeout>"
            . "<D:locktoken><D:href>" . $lockToken . "</D:href></D:locktoken>"
            . "</D:activelock></D:lockdiscovery></D:prop>\n";
        http_response_code(200);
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
        header('Allow: OPTIONS, GET, HEAD, PUT, DELETE, PROPFIND, MKCOL, MOVE, COPY, LOCK, UNLOCK');
        exit;
}
