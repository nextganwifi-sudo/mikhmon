<?php
/**
 * NextGan WiFi Solution shared security helpers.
 * Keep this file independent of RouterOS voucher/profile generation.
 */

function ngwIsHttpsRequest() {
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ||
        (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
}

function ngwConfigureSecureSession() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $isHttps = ngwIsHttpsRequest();
    $samesite = $isHttps ? 'None' : 'Lax';
    ini_set('session.cookie_samesite', $samesite);

    $params = session_get_cookie_params();
    if (PHP_VERSION_ID >= 70300) {
        @session_set_cookie_params(array(
            'lifetime' => isset($params['lifetime']) ? (int)$params['lifetime'] : 0,
            'path' => isset($params['path']) && $params['path'] !== '' ? $params['path'] : '/',
            'domain' => isset($params['domain']) ? $params['domain'] : '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => $samesite,
        ));
    } else {
        @session_set_cookie_params(
            isset($params['lifetime']) ? (int)$params['lifetime'] : 0,
            (isset($params['path']) && $params['path'] !== '' ? $params['path'] : '/') . '; samesite=' . $samesite,
            isset($params['domain']) ? $params['domain'] : '',
            $isHttps,
            true
        );
    }
}

function ngwSendNoCacheHeaders() {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Pragma: no-cache');
        header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
        header('Vary: Cookie');
    }
}

function ngwClearSessionCookie() {
    if (headers_sent()) {
        return;
    }
    $isHttps = ngwIsHttpsRequest();
    $samesite = $isHttps ? 'None' : 'Lax';
    $params = session_get_cookie_params();
    $path = (isset($params['path']) && $params['path'] !== '') ? $params['path'] : '/';
    $domain = isset($params['domain']) ? $params['domain'] : '';
    $sName = session_name();
    if ($sName === '') {
        $sName = 'PHPSESSID';
    }
    if (PHP_VERSION_ID >= 70300) {
        @setcookie($sName, '', array(
            'expires' => time() - 3600,
            'path' => $path,
            'domain' => $domain,
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => $samesite,
        ));
    } else {
        @setcookie($sName, '', time() - 3600, $path . '; samesite=' . $samesite, $domain, $isHttps, true);
    }
}

function ngwRegenerateAuthenticatedSession($oldSessionToken = '') {
    $oldToken = trim((string)$oldSessionToken);
    if ($oldToken === '' && !empty($_SESSION['ngw_session_token']) && is_string($_SESSION['ngw_session_token'])) {
        $oldToken = (string)$_SESSION['ngw_session_token'];
    }
    if ($oldToken !== '' && function_exists('ngwLoadActiveSessions') && function_exists('ngwSaveActiveSessions')) {
        $all = ngwLoadActiveSessions(true);
        if (isset($all[$oldToken])) {
            unset($all[$oldToken]);
            ngwSaveActiveSessions($all);
        }
    }
    unset(
        $_SESSION['ubn'],
        $_SESSION['ubp'],
        $_SESSION['ubc'],
        $_SESSION['hua'],
        $_SESSION['vcr'],
        $_SESSION['connect'],
        $_SESSION['login_lang'],
        $_SESSION['login_theme'],
        $_SESSION['lang_owner'],
        $_SESSION['theme_owner'],
        $_SESSION['ngw_csrf_token'],
        $_SESSION['ngw_login_csrf'],
        $_SESSION['ngw_resellers_csrf'],
        $_SESSION['ngw_admin_csrf'],
        $_SESSION['ngw_rv_csrf'],
        $_SESSION['ngw_logo_csrf'],
        $_SESSION['ngw_settings_csrf'],
        $_SESSION['ngw_editor_csrf'],
        $_SESSION['ngw_traffic_csrf'],
        $_SESSION['ngw_ubiquiti_csrf']
    );
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
    $_SESSION['ngw_session_token'] = bin2hex(random_bytes(16));
}

function ngwCsrfToken($sessionKey = 'ngw_csrf_token') {
    if (empty($_SESSION[$sessionKey]) || !is_string($_SESSION[$sessionKey])) {
        $_SESSION[$sessionKey] = bin2hex(random_bytes(32));
    }
    return $_SESSION[$sessionKey];
}

function ngwValidateCsrf($postedToken, $sessionKey = 'ngw_csrf_token') {
    if (!is_string($postedToken) || $postedToken === '') {
        return false;
    }
    if (isset($_SESSION[$sessionKey]) && is_string($_SESSION[$sessionKey]) && hash_equals($_SESSION[$sessionKey], $postedToken)) {
        return true;
    }
    return false;
}

/**
 * File-backed login throttle. Keys are one-way hashes; usernames/IPs are not
 * written to disk. Ten failed attempts per IP+username are allowed per 15 min.
 */
function ngwLoginThrottlePath($username) {
    $ip = ngwGetClientIp();
    $userKey = strtolower(trim((string)$username));
    $key = hash('sha256', $ip . '|' . $userKey);
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'ngw-login-' . $key . '.json';
}

function ngwLoginIsThrottled($username) {
    $path = ngwLoginThrottlePath($username);
    if (!is_file($path)) {
        return false;
    }
    $raw = @file_get_contents($path);
    $data = json_decode((string)$raw, true);
    if (!is_array($data) || !isset($data['window_start'], $data['failures'])) {
        return false;
    }
    if (time() - (int)$data['window_start'] >= 900) {
        return false;
    }
    return (int)$data['failures'] >= 10;
}

function ngwRecordLoginFailure($username) {
    $path = ngwLoginThrottlePath($username);
    $fp = @fopen($path, 'c+');
    if (!$fp) {
        // Fail closed if throttle storage is unavailable.
        return false;
    }
    @chmod($path, 0600);
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }
    rewind($fp);
    $raw = stream_get_contents($fp);
    $data = json_decode((string)$raw, true);
    if (!is_array($data) || !isset($data['window_start'], $data['failures']) ||
        time() - (int)$data['window_start'] >= 900) {
        $data = array('window_start' => time(), 'failures' => 0);
    }
    $data['failures'] = (int)$data['failures'] + 1;
    rewind($fp);
    ftruncate($fp, 0);
    $written = fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $written !== false;
}

function ngwClearLoginFailures($username) {
    $path = ngwLoginThrottlePath($username);
    if (is_file($path)) {
        @unlink($path);
    }
}


/**
 * Detect client IP address across direct connections and reverse proxies.
 */
function ngwGetClientIp() {
    $candidates = array(
        isset($_SERVER['HTTP_CF_CONNECTING_IP']) ? $_SERVER['HTTP_CF_CONNECTING_IP'] : '',
        isset($_SERVER['HTTP_X_REAL_IP']) ? $_SERVER['HTTP_X_REAL_IP'] : '',
        isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : '',
        isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '',
    );
    foreach ($candidates as $raw) {
        if (!is_string($raw) || trim($raw) === '') continue;
        $parts = explode(',', $raw);
        foreach ($parts as $p) {
            $ip = trim($p);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '127.0.0.1';
}

/**
 * Parse User-Agent string into human-readable OS, Browser, and Device Type.
 */
function ngwParseUserAgent($ua = null) {
    if ($ua === null) {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
    }
    $ua = trim((string)$ua);
    $deviceType = 'Desktop';
    if (preg_match('/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $ua)) {
        $deviceType = 'Tablet';
    } elseif (preg_match('/Mobile|iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|Opera Mini|IEMobile/i', $ua)) {
        $deviceType = 'Mobile';
    }

    $os = 'Unknown OS';
    if (preg_match('/Windows NT 10\.0/i', $ua)) {
        $os = 'Windows 10/11';
    } elseif (preg_match('/Windows NT 6\.3/i', $ua)) {
        $os = 'Windows 8.1';
    } elseif (preg_match('/Windows NT 6\.1/i', $ua)) {
        $os = 'Windows 7';
    } elseif (preg_match('/Windows/i', $ua)) {
        $os = 'Windows';
    } elseif (preg_match('/Android\s+([0-9\.]+)/i', $ua, $m)) {
        $os = 'Android ' . $m[1];
    } elseif (preg_match('/Android/i', $ua)) {
        $os = 'Android';
    } elseif (preg_match('/iPhone|iPod/i', $ua)) {
        $os = 'iPhone (iOS)';
    } elseif (preg_match('/iPad/i', $ua)) {
        $os = 'iPadOS';
    } elseif (preg_match('/Mac OS X/i', $ua)) {
        $os = 'macOS';
    } elseif (preg_match('/CrOS/i', $ua)) {
        $os = 'ChromeOS';
    } elseif (preg_match('/Linux/i', $ua)) {
        $os = 'Linux';
    }

    $browser = 'Browser';
    if (preg_match('/EdgA?\/([0-9]+)/i', $ua, $m)) {
        $browser = 'Edge ' . $m[1];
    } elseif (preg_match('/OPR\/([0-9]+)|Opera\/([0-9]+)/i', $ua, $m)) {
        $ver = !empty($m[1]) ? $m[1] : $m[2];
        $browser = 'Opera ' . $ver;
    } elseif (preg_match('/Chrome\/([0-9]+)/i', $ua, $m) && !preg_match('/Edg|OPR/i', $ua)) {
        $browser = 'Chrome ' . $m[1];
    } elseif (preg_match('/Firefox\/([0-9]+)/i', $ua, $m)) {
        $browser = 'Firefox ' . $m[1];
    } elseif (preg_match('/Version\/([0-9\.]+).*Safari/i', $ua, $m)) {
        $browser = 'Safari ' . $m[1];
    } elseif (preg_match('/Safari/i', $ua)) {
        $browser = 'Safari';
    }

    return array(
        'device_type' => $deviceType,
        'os' => $os,
        'browser' => $browser,
        'summary' => $os . ' · ' . $browser . ' (' . $deviceType . ')',
    );
}

/**
 * Format an IANA timezone or area string into a clear geographic area label.
 */
function ngwFormatAreaFromTimezone($tz = '') {
    $tz = trim((string)$tz);
    if ($tz === '' && !empty($_SESSION['ngw_client_area'])) {
        return (string)$_SESSION['ngw_client_area'];
    }
    if ($tz === '' && !empty($_SESSION['timezone'])) {
        $tz = (string)$_SESSION['timezone'];
    }
    $knownMap = array(
        'Asia/Dhaka' => 'Dhaka, Bangladesh (Asia/Dhaka)',
        'Asia/Kolkata' => 'Kolkata, India (Asia/Kolkata)',
        'Asia/Calcutta' => 'India (Asia/Kolkata)',
        'Asia/Karachi' => 'Karachi, Pakistan (Asia/Karachi)',
        'Asia/Riyadh' => 'Riyadh, Saudi Arabia (Asia/Riyadh)',
        'Asia/Dubai' => 'Dubai, UAE (Asia/Dubai)',
        'Asia/Qatar' => 'Doha, Qatar (Asia/Qatar)',
        'Asia/Muscat' => 'Muscat, Oman (Asia/Muscat)',
        'Asia/Kuwait' => 'Kuwait (Asia/Kuwait)',
        'Asia/Kuala_Lumpur' => 'Kuala Lumpur, Malaysia',
        'Asia/Singapore' => 'Singapore (Asia/Singapore)',
        'Asia/Jakarta' => 'Jakarta, Indonesia (Asia/Jakarta)',
        'Asia/Makassar' => 'Makassar, Indonesia (Asia/Makassar)',
        'Asia/Jayapura' => 'Jayapura, Indonesia (Asia/Jayapura)',
        'Europe/London' => 'London, UK (Europe/London)',
        'America/New_York' => 'New York, USA (America/New_York)',
    );
    if (isset($knownMap[$tz])) {
        return $knownMap[$tz];
    }
    if ($tz !== '' && strpos($tz, '/') !== false) {
        $parts = explode('/', $tz);
        $city = str_replace('_', ' ', end($parts));
        $region = str_replace('_', ' ', $parts[0]);
        return $city . ', ' . $region . ' (' . $tz . ')';
    }
    if ($tz !== '') {
        return $tz;
    }
    return 'Local Area';
}

/**
 * Determine human-readable current page/section where the user is working.
 */
function ngwDetectCurrentPageLabel() {
    $id = isset($_GET['id']) ? trim((string)$_GET['id']) : '';
    $hotspot = isset($_GET['hotspot']) ? trim((string)$_GET['hotspot']) : '';
    $hotspotUser = isset($_GET['hotspot-user']) ? trim((string)$_GET['hotspot-user']) : '';
    $userProfile = isset($_GET['user-profile']) ? trim((string)$_GET['user-profile']) : '';
    $report = isset($_GET['report']) ? trim((string)$_GET['report']) : '';
    $ppp = isset($_GET['ppp']) ? trim((string)$_GET['ppp']) : '';
    $sys = isset($_GET['system']) ? trim((string)$_GET['system']) : '';
    $iface = isset($_GET['interface']) ? trim((string)$_GET['interface']) : '';
    $sess = isset($_GET['session']) ? trim((string)$_GET['session']) : '';
    $sessSuffix = ($sess !== '' && $sess !== 'new') ? ' [' . $sess . ']' : '';

    if ($id !== '') {
        $idMap = array(
            'sessions' => 'Router List',
            'resellers' => 'Reseller Management',
            'admin-settings' => 'Admin Settings',
            'activity' => 'Activity History',
            'active-sessions' => 'Active Sessions',
            'my-profile' => 'My Profile',
            'vpn' => 'VPN Hub',
            'server-config' => 'Server Config',
            'server-backup' => 'Server Backup',
            'system-update' => 'System Update',
            'editor' => 'Template Editor',
            'uplogo' => 'Upload Logo' . $sessSuffix,
            'reset-voucher' => 'Reset Voucher' . $sessSuffix,
            'settings' => ($sess === 'new' || isset($_GET['router'])) ? 'Add Router' : ('Router Settings' . $sessSuffix),
            'connect' => 'Connecting Router' . $sessSuffix,
            'about' => 'About',
        );
        if (isset($idMap[$id])) {
            return $idMap[$id];
        }
        return ucfirst(str_replace('-', ' ', $id)) . $sessSuffix;
    }

    if ($hotspotUser === 'add') return 'Add Hotspot User' . $sessSuffix;
    if ($hotspotUser === 'generate') return 'Generate Voucher' . $sessSuffix;
    if ($hotspotUser !== '') return 'Edit Hotspot User' . $sessSuffix;
    if ($userProfile === 'add') return 'Add User Profile' . $sessSuffix;
    if ($userProfile !== '') return 'Edit User Profile' . $sessSuffix;
    if ($report === 'selling') return 'Selling Report' . $sessSuffix;
    if ($report === 'userlog') return 'User Log' . $sessSuffix;
    if ($ppp !== '') return 'PPP (' . ucfirst($ppp) . ')' . $sessSuffix;
    if ($sys === 'scheduler') return 'System Scheduler' . $sessSuffix;
    if ($iface === 'traffic-monitor') return 'Traffic Monitor' . $sessSuffix;

    if ($hotspot !== '') {
        $hsMap = array(
            'dashboard' => 'Dashboard' . $sessSuffix,
            'users' => 'Hotspot Users' . $sessSuffix,
            'users-by-profile' => 'Vouchers' . $sessSuffix,
            'user-profiles' => 'User Profiles' . $sessSuffix,
            'active' => 'Hotspot Active' . $sessSuffix,
            'hosts' => 'Hotspot Hosts' . $sessSuffix,
            'ipbinding' => 'IP Bindings' . $sessSuffix,
            'cookies' => 'Hotspot Cookies' . $sessSuffix,
            'dhcp-leases' => 'DHCP Leases' . $sessSuffix,
            'radio-link' => 'Radio Link & AP Monitoring' . $sessSuffix,
            'ubiquiti-devices' => 'Radio Link & AP Monitoring' . $sessSuffix,
            'ubiquiti' => 'Radio Link & AP Monitoring' . $sessSuffix,
            'log' => 'Hotspot Log' . $sessSuffix,
            'reset-voucher' => 'Reset Voucher' . $sessSuffix,
            'template-editor' => 'Template Editor' . $sessSuffix,
            'resellers' => 'Reseller Management',
            'my-profile' => 'My Profile',
            'admin-settings' => 'Admin Settings',
            'active-sessions' => 'Active Sessions',
            'activity' => 'Activity History',
        );
        if (isset($hsMap[$hotspot])) {
            return $hsMap[$hotspot];
        }
        return ucfirst(str_replace('-', ' ', $hotspot)) . $sessSuffix;
    }

    if ($sess !== '') {
        return 'Dashboard [' . $sess . ']';
    }
    return 'Router List';
}

/**
 * Path to PHP-protected active sessions registry file.
 */
function ngwActiveSessionsPath() {
    return __DIR__ . '/active_sessions.php';
}

/**
 * Read active sessions map (token => session entry), pruning expired (>5m idle) entries.
 */
function ngwLoadActiveSessions($includeRevoked = false) {
    $cacheKey = $includeRevoked ? 'all' : 'active';
    if (isset($GLOBALS['NGW_CACHE_ACTIVE_SESSIONS'][$cacheKey]) && is_array($GLOBALS['NGW_CACHE_ACTIVE_SESSIONS'][$cacheKey])) {
        return $GLOBALS['NGW_CACHE_ACTIVE_SESSIONS'][$cacheKey];
    }
    $path = ngwActiveSessionsPath();
    if (!is_file($path) || !is_readable($path)) {
        return array();
    }
    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines) || count($lines) < 2) {
        return array();
    }
    array_shift($lines); // Remove PHP access guard line
    $rawJson = implode("\n", $lines);
    $decoded = @json_decode($rawJson, true);
    if (!is_array($decoded)) {
        return array();
    }
    $now = time();
    $maxIdleSeconds = 300; // 5 minutes idle timeout
    $maxRevokedKeepSeconds = 1800; // Keep revoked tombstone for 30 minutes so active tabs catch it
    $result = array();
    $changed = false;
    foreach ($decoded as $token => $entry) {
        if (!is_array($entry) || empty($entry['username'])) {
            $changed = true;
            continue;
        }
        $lastActive = isset($entry['last_active_ts']) ? (int)$entry['last_active_ts'] : 0;
        $isRevoked = !empty($entry['revoked']);
        if ($isRevoked) {
            $revokedTs = isset($entry['revoked_ts']) ? (int)$entry['revoked_ts'] : $lastActive;
            if (($now - $revokedTs) > $maxRevokedKeepSeconds) {
                $changed = true;
                continue;
            }
            if ($includeRevoked) {
                $result[$token] = $entry;
            }
            continue;
        }
        if ($lastActive > 0 && ($now - $lastActive) > $maxIdleSeconds) {
            $changed = true;
            continue;
        }
        $result[$token] = $entry;
    }
    if ($changed && !$includeRevoked) {
        // Persist pruned state opportunistically when loading all records
        $allKeep = array();
        foreach ($decoded as $token => $entry) {
            if (!is_array($entry) || empty($entry['username'])) continue;
            $lastActive = isset($entry['last_active_ts']) ? (int)$entry['last_active_ts'] : 0;
            if (!empty($entry['revoked'])) {
                $revokedTs = isset($entry['revoked_ts']) ? (int)$entry['revoked_ts'] : $lastActive;
                if (($now - $revokedTs) <= $maxRevokedKeepSeconds) {
                    $allKeep[$token] = $entry;
                }
            } elseif ($lastActive === 0 || ($now - $lastActive) <= $maxIdleSeconds) {
                $allKeep[$token] = $entry;
            }
        }
        ngwSaveActiveSessions($allKeep);
    }
    if (!isset($GLOBALS['NGW_CACHE_ACTIVE_SESSIONS']) || !is_array($GLOBALS['NGW_CACHE_ACTIVE_SESSIONS'])) {
        $GLOBALS['NGW_CACHE_ACTIVE_SESSIONS'] = array();
    }
    $GLOBALS['NGW_CACHE_ACTIVE_SESSIONS'][$cacheKey] = $result;
    return $result;
}

/**
 * Save active sessions map with PHP guard header.
 */
function ngwSaveActiveSessions($sessions) {
    if (!is_array($sessions)) {
        $sessions = array();
    }
    unset($GLOBALS['NGW_CACHE_ACTIVE_SESSIONS']);
    $path = ngwActiveSessionsPath();
    $payload = "<?php http_response_code(404); exit; ?>\n" . json_encode($sessions, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    return @file_put_contents($path, $payload, LOCK_EX) !== false;
}

/**
 * Ensure current logged-in session has a unique session tracking token.
 */
function ngwEnsureSessionToken() {
    if (empty($_SESSION['ngw_session_token']) || !is_string($_SESSION['ngw_session_token'])) {
        $_SESSION['ngw_session_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['ngw_session_token'];
}

/**
 * Check if the current session token has been force-logged-out (revoked) by an Administrator.
 */
function ngwIsCurrentSessionRevoked() {
    if (empty($_SESSION['mikhmon']) || empty($_SESSION['ngw_session_token'])) {
        return false;
    }
    $token = (string)$_SESSION['ngw_session_token'];
    $all = ngwLoadActiveSessions(true);
    if (isset($all[$token]) && !empty($all[$token]['revoked'])) {
        return true;
    }
    return false;
}

/**
 * Register or update the current user's active session entry.
 */
function ngwRegisterOrTouchActiveSession($extra = array()) {
    if (empty($_SESSION['mikhmon'])) {
        return false;
    }
    $token = ngwEnsureSessionToken();
    $all = ngwLoadActiveSessions(true);
    if (isset($all[$token]) && !empty($all[$token]['revoked']) && empty($extra['is_new_login'])) {
        return false;
    }

    $username = (string)$_SESSION['mikhmon'];
    $role = isset($_SESSION['mikhmon_role']) && $_SESSION['mikhmon_role'] === 'reseller' ? 'reseller' : 'admin';
    $displayName = $username;
    if (function_exists('getCurrentUserProfileSummary')) {
        $prof = getCurrentUserProfileSummary();
        if (!empty($prof['display_name'])) {
            $displayName = (string)$prof['display_name'];
        }
    }

    $uaInfo = ngwParseUserAgent();
    $ip = ngwGetClientIp();
    if (!empty($extra['timezone']) && is_string($extra['timezone'])) {
        $_SESSION['ngw_client_tz'] = substr(trim($extra['timezone']), 0, 64);
        $_SESSION['ngw_client_area'] = ngwFormatAreaFromTimezone($_SESSION['ngw_client_tz']);
    }
    $area = !empty($_SESSION['ngw_client_area'])
        ? (string)$_SESSION['ngw_client_area']
        : ngwFormatAreaFromTimezone(isset($_SESSION['ngw_client_tz']) ? $_SESSION['ngw_client_tz'] : '');

    $existing = isset($all[$token]) && is_array($all[$token]) ? $all[$token] : array();
    $now = time();
    $nowFormatted = date('Y-m-d H:i:s', $now);

    $currentPage = !empty($extra['page_label']) && is_string($extra['page_label'])
        ? substr(trim($extra['page_label']), 0, 100)
        : (!empty($existing['current_page']) && !empty($extra['keep_page']) ? $existing['current_page'] : ngwDetectCurrentPageLabel());

    $routerSess = isset($_GET['session']) && $_GET['session'] !== '' && $_GET['session'] !== 'new'
        ? (string)$_GET['session']
        : (isset($existing['router_session']) ? (string)$existing['router_session'] : '');

    // Skip redundant LOCK_EX disk writes when session metadata is unchanged and touched recently
    if (empty($extra['is_new_login']) && !empty($existing) && empty($existing['revoked'])) {
        $prevActiveTs = isset($existing['last_active_ts']) ? (int)$existing['last_active_ts'] : 0;
        if (($now - $prevActiveTs) < 25 &&
            isset($existing['current_page']) && $existing['current_page'] === $currentPage &&
            isset($existing['router_session']) && $existing['router_session'] === $routerSess &&
            isset($existing['area']) && $existing['area'] === $area &&
            isset($existing['ip']) && $existing['ip'] === $ip) {
            return true;
        }
    }

    $all[$token] = array(
        'token' => $token,
        'php_sid' => session_id(),
        'username' => $username,
        'display_name' => $displayName,
        'role' => $role,
        'impersonated_by' => !empty($_SESSION['mikhmon_impersonator_admin']) ? (string)$_SESSION['mikhmon_impersonator_admin'] : '',
        'ip' => $ip,
        'area' => $area,
        'device' => $uaInfo['summary'],
        'device_type' => $uaInfo['device_type'],
        'os' => $uaInfo['os'],
        'browser' => $uaInfo['browser'],
        'current_page' => $currentPage,
        'router_session' => $routerSess,
        'login_at' => !empty($existing['login_at']) && empty($extra['is_new_login']) ? $existing['login_at'] : $nowFormatted,
        'login_ts' => !empty($existing['login_ts']) && empty($extra['is_new_login']) ? (int)$existing['login_ts'] : $now,
        'last_active' => $nowFormatted,
        'last_active_ts' => $now,
        'revoked' => false,
    );

    return ngwSaveActiveSessions($all);
}

/**
 * Force-logout (revoke) a specific session token.
 */
function ngwRevokeActiveSession($token, $revokedBy = 'admin') {
    $token = trim((string)$token);
    if ($token === '') {
        return null;
    }
    $all = ngwLoadActiveSessions(true);
    if (!isset($all[$token])) {
        return null;
    }
    $target = $all[$token];
    $all[$token]['revoked'] = true;
    $all[$token]['revoked_by'] = (string)$revokedBy;
    $all[$token]['revoked_ts'] = time();
    $all[$token]['revoked_at'] = date('Y-m-d H:i:s');
    ngwSaveActiveSessions($all);

    // Also remove underlying PHP session file if different from current admin's PHP session
    if (!empty($target['php_sid']) && $target['php_sid'] !== session_id()) {
        $savePath = session_save_path();
        if ($savePath === '') {
            $savePath = sys_get_temp_dir();
        }
        $sessFile = rtrim($savePath, '/\\') . DIRECTORY_SEPARATOR . 'sess_' . preg_replace('/[^a-zA-Z0-9,-]/', '', (string)$target['php_sid']);
        if (is_file($sessFile)) {
            @unlink($sessFile);
        }
    }
    return $target;
}

/**
 * Remove current session from active sessions list on normal logout.
 */
function ngwRemoveCurrentActiveSession() {
    if (empty($_SESSION['ngw_session_token'])) {
        return false;
    }
    $token = (string)$_SESSION['ngw_session_token'];
    $all = ngwLoadActiveSessions(true);
    if (isset($all[$token])) {
        unset($all[$token]);
        return ngwSaveActiveSessions($all);
    }
    return true;
}

/**
 * Append a compact, privacy-conscious activity event.
 * Stored as PHP-protected JSONL in include/ so direct web requests cannot expose it.
 */
function ngwActivityLogPath() {
    return __DIR__ . '/activity_log.php';
}

function ngwRecordActivity($action, $details = array(), $overrideActor = null, $overrideRole = null) {
    $allowed = array(
        'login',
        'logout',
        'login_failed',
        'session_force_logout',
        'router_connect_failed',
        'router_connected',
        'router_settings_saved',
        'router_deleted',
        'router_reboot',
        'router_shutdown',
        'server_config_applied',
        'voucher_batch_created',
        'hotspot_user_created',
        'hotspot_user_updated',
        'hotspot_user_deleted',
        'hotspot_users_batch_deleted',
        'hotspot_expired_deleted',
        'hotspot_voucher_reset',
        'hotspot_user_reset',
        'hotspot_bulk_reset_mac',
        'hotspot_user_enabled',
        'hotspot_user_disabled',
        'hotspot_voucher_printed',
        'hotspot_users_exported',
        'hotspot_users_transferred',
        'hotspot_active_disconnected',
        'hotspot_host_removed',
        'hotspot_cookie_removed',
        'hotspot_ipbinding_changed',
        'hotspot_scheduler_changed',
        'hotspot_profile_created',
        'hotspot_profile_updated',
        'hotspot_profile_deleted',
        'hotspot_profile_transfer',
        'pppoe_user_created',
        'pppoe_user_updated',
        'pppoe_user_deleted',
        'pppoe_user_enabled',
        'pppoe_user_disabled',
        'pppoe_status_changed',
        'pppoe_first_activated',
        'pppoe_recharged_full_cycle',
        'pppoe_recharged_days',
        'pppoe_user_expired',
        'pppoe_profile_created',
        'pppoe_profile_updated',
        'pppoe_profile_deleted',
        'pppoe_active_disconnected',
        'pppoe_caller_id_cleared',
        'pppoe_renewed',
        'pppoe_full_reset',
        'template_saved',
        'template_reset',
        'logo_uploaded',
        'logo_removed',
        'reseller_created',
        'reseller_updated',
        'reseller_deleted',
        'reseller_status_changed',
        'permission_groups_updated',
        'reseller_impersonation',
        'admin_impersonation',
        'admin_user_created',
        'admin_user_updated',
        'admin_user_deleted',
        'profile_updated',
    );
    if (!in_array($action, $allowed, true)) return false;

    $username = ($overrideActor !== null && $overrideActor !== '')
        ? (string)$overrideActor
        : (isset($_SESSION['mikhmon']) && $_SESSION['mikhmon'] !== '' ? (string)$_SESSION['mikhmon'] : 'unknown');
    $role = ($overrideRole !== null && $overrideRole !== '')
        ? (string)$overrideRole
        : (isset($_SESSION['mikhmon_role']) && $_SESSION['mikhmon_role'] !== '' ? (string)$_SESSION['mikhmon_role'] : 'admin');

    $uaInfo = ngwParseUserAgent();
    $ip = ngwGetClientIp();

    $safe = array(
        'time' => date('Y-m-d H:i:s'),
        'actor' => substr($username, 0, 80),
        'role' => substr($role, 0, 20),
        'action' => $action,
        'details' => array(),
    );
    if (is_array($details)) {
        foreach (array('router', 'host', 'port', 'user', 'profile', 'quantity', 'target', 'status', 'fault', 'error', 'ip', 'device', 'area', 'detail') as $key) {
            if (isset($details[$key]) && is_scalar($details[$key]) && trim((string)$details[$key]) !== '') {
                $maxLen = ($key === 'error') ? 360 : (($key === 'detail') ? 240 : 140);
                $safe['details'][$key] = substr(trim((string)$details[$key]), 0, $maxLen);
            }
        }
    }
    if (empty($safe['details']['ip'])) {
        $safe['details']['ip'] = $ip;
    }
    if (empty($safe['details']['device'])) {
        $safe['details']['device'] = $uaInfo['summary'];
    }

    $path = ngwActivityLogPath();
    $fp = @fopen($path, 'c+');
    if (!$fp) return false;
    @chmod($path, 0600);
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    $size = fstat($fp);
    if (!$size || (int)$size['size'] === 0) {
        fwrite($fp, "<?php http_response_code(404); exit; ?>\n");
    }
    fseek($fp, 0, SEEK_END);
    $ok = fwrite($fp, json_encode($safe, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n") !== false;
    fflush($fp);

    // Prevent unbounded growth while retaining plenty of backend multi-day history
    if ($size && (int)$size['size'] > 4 * 1024 * 1024) {
        rewind($fp);
        $rawAll = stream_get_contents($fp);
        if (is_string($rawAll) && $rawAll !== '') {
            $allLines = preg_split('/\r?\n/', $rawAll, -1, PREG_SPLIT_NO_EMPTY);
            if (is_array($allLines) && count($allLines) > 15000) {
                $guard = "<?php http_response_code(404); exit; ?>";
                $tail = array_slice($allLines, -12000);
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, $guard . "\n" . implode("\n", $tail) . "\n");
                fflush($fp);
            }
        }
    }

    flock($fp, LOCK_UN);
    fclose($fp);
    return $ok;
}

function ngwReadActivityLog($limit = 8000) {
    $path = ngwActivityLogPath();
    if (!is_file($path) || !is_readable($path)) return array();
    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) return array();
    array_shift($lines); // PHP access guard
    $events = array();
    foreach (array_slice(array_reverse($lines), 0, max(1, min(15000, (int)$limit))) as $line) {
        $event = json_decode($line, true);
        if (is_array($event) && isset($event['time'], $event['actor'], $event['action'])) {
            $events[] = $event;
        }
    }
    return $events;
}

function ngwClearActivityLog() {
    $path = ngwActivityLogPath();
    return @file_put_contents($path, "<?php http_response_code(404); exit; ?>\n", LOCK_EX) !== false;
}

/**
 * Produce an exact, human-readable diagnostic fault + error reason when opening/connecting to a router fails.
 */
function ngwDiagnoseRouterConnectFailure($session, $iphost, $userhost, $passwdDecrypted, $rawErr = '', $stage = '') {
    $iphost = trim((string)$iphost);
    $userhost = trim((string)$userhost);
    $passwdDecrypted = (string)$passwdDecrypted;
    $rawErr = trim((string)$rawErr);

    $cleanTarget = $iphost;
    if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $cleanTarget, $schemeMatch)) {
        $cleanTarget = substr($cleanTarget, strlen($schemeMatch[0]));
        if (preg_match('/:\d+$/', $cleanTarget, $portMatch) && (int)substr($portMatch[0], 1) === 22) {
            $cleanTarget = substr($cleanTarget, 0, -strlen($portMatch[0]));
        }
    }
    $probeHost = $cleanTarget;
    $probePort = 8728;
    if (strpos($cleanTarget, ':') !== false) {
        $hp = explode(':', $cleanTarget, 2);
        $probeHost = trim($hp[0]);
        if ($hp[1] !== '' && is_numeric($hp[1])) {
            $probePort = (int)$hp[1];
        }
    }

    if ($stage === 'access_denied') {
        return array(
            'fault' => 'Router Access Denied',
            'error' => "User attempted to open router '{$session}' without assigned router permission.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if ($stage === 'not_found') {
        return array(
            'fault' => 'Router Config Missing',
            'error' => "Router configuration for '{$session}' was not found in config.php.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if ($iphost === '' || $probeHost === '') {
        return array(
            'fault' => 'Missing Host/IP',
            'error' => "Host/IP is empty in Router Settings for '{$session}'.",
            'host' => '',
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if (stripos($rawErr, 'getaddrinfo') !== false || stripos($rawErr, 'Name or service not known') !== false || stripos($rawErr, 'DNS') !== false) {
        return array(
            'fault' => 'Wrong Host / DNS Failed',
            'error' => "DNS / Hostname '{$probeHost}' failed to resolve — check Router IP / Hostname / DDNS.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if (stripos($rawErr, 'refused') !== false) {
        return array(
            'fault' => 'Port Closed / Wrong API Port',
            'error' => "Connection refused at {$probeHost}:{$probePort} — MikroTik API service (port {$probePort}) is disabled or wrong port configured.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if (stripos($rawErr, 'timed out') !== false) {
        return array(
            'fault' => 'Host/IP Offline or Firewall',
            'error' => "Ping/TCP timed out to {$probeHost}:{$probePort} — Router offline, wrong Host/IP, VPN tunnel down, or port {$probePort} firewalled.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if (stripos($rawErr, 'unreachable') !== false || stripos($rawErr, 'No route') !== false) {
        return array(
            'fault' => 'Network / VPN Unreachable',
            'error' => "Network unreachable to {$probeHost}:{$probePort} — Router or VPN route is down.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if ($userhost === '') {
        return array(
            'fault' => 'Missing Router API Username',
            'error' => "Host {$probeHost}:{$probePort} reachable, but API Username is empty in Router Settings.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => '',
        );
    }
    if (stripos($rawErr, 'allowed') !== false || stripos($rawErr, 'permission') !== false || stripos($rawErr, 'policy') !== false) {
        return array(
            'fault' => 'API Permission / IP Restriction',
            'error' => "MikroTik user '{$userhost}' on {$probeHost}:{$probePort} lacks API permission/policy or server IP is blocked in Allowed Address.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if (stripos($rawErr, 'invalid user name or password') !== false || stripos($rawErr, 'cannot log in') !== false || stripos($rawErr, 'rejected') !== false || stripos($rawErr, 'login failed') !== false || stripos($rawErr, 'login') !== false) {
        if ($passwdDecrypted === '') {
            return array(
                'fault' => 'Router API Password Empty/Wrong',
                'error' => "Host {$probeHost}:{$probePort} reachable (Ping OK), but MikroTik rejected login for user '{$userhost}' — API Password in Router Settings is empty or wrong.",
                'host' => $iphost,
                'port' => (string)$probePort,
                'user' => $userhost,
            );
        }
        return array(
            'fault' => 'Wrong Router Username or Password',
            'error' => "Host {$probeHost}:{$probePort} reachable (Ping OK), but MikroTik rejected login — configured API Username ('{$userhost}') or Password (or both) is wrong.",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    if ($stage === 'auth') {
        return array(
            'fault' => 'API Handshake / Port Mismatch',
            'error' => "TCP port {$probePort} on {$probeHost} opened, but RouterOS API handshake failed (wrong port like Winbox/HTTP instead of API, or api-ssl enabled).",
            'host' => $iphost,
            'port' => (string)$probePort,
            'user' => $userhost,
        );
    }
    return array(
        'fault' => 'Router Connection Failed',
        'error' => $rawErr !== '' ? $rawErr : "Cannot connect to RouterOS API at {$probeHost}:{$probePort} for user '{$userhost}'.",
        'host' => $iphost,
        'port' => (string)$probePort,
        'user' => $userhost,
    );
}


