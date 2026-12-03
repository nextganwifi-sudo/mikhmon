<?php
/*
 * NextGan WiFi Solution — Inline User / Voucher Details AJAX Endpoint
 * Displays the same detailed voucher/user receipt view as Reset Voucher directly inside Hotspot User List.
 */
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION["mikhmon"])) {
    http_response_code(401);
    echo json_encode(array('ok' => false, 'error' => 'Unauthorized'));
    exit;
}

include_once(__DIR__ . '/../include/lang.php');
include_once(__DIR__ . '/../include/config.php');
include_once(__DIR__ . '/../include/ros_version.php');
include_once(__DIR__ . '/../include/voucher_history.php');
include_once(__DIR__ . '/../include/mac_vendor.php');
include_once(__DIR__ . '/../include/reseller_acl.php');
include_once(__DIR__ . '/../lib/routeros_api.class.php');
include_once(__DIR__ . '/../lib/formatbytesbites.php');

if ((function_exists('ngwIsCurrentSessionRevoked') && ngwIsCurrentSessionRevoked()) ||
    (isset($_SESSION['mikhmon_last_activity']) && (time() - (int)$_SESSION['mikhmon_last_activity']) > 300)) {
    $_SESSION = array();
    @session_unset();
    @session_destroy();
    ngwClearSessionCookie();
    http_response_code(401);
    echo json_encode(array('ok' => false, 'error' => 'Session expired'));
    exit;
}

$session = isset($_REQUEST['session']) ? trim((string)$_REQUEST['session']) : '';
$reqUid = isset($_REQUEST['uid']) ? trim((string)$_REQUEST['uid']) : '';
$reqUname = isset($_REQUEST['uname']) ? trim((string)$_REQUEST['uname']) : '';
$reqAction = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ud_action'])) ? trim((string)$_POST['ud_action']) : '';

if ($session === '' || !isset($data[$session]) || !canAccessRouterSession($session) ||
    (!hasResellerPermission('view_users') && !hasResellerPermission('reset_voucher'))) {
    session_write_close();
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Access denied'));
    exit;
}

$canResetVoucher = hasResellerPermission('reset_voucher');
$canToggleUser = (hasResellerPermission('enable_disable_user') || $canResetVoucher);
$udCsrfToken = ngwCsrfToken('ngw_ud_csrf');

if ($reqAction !== '') {
    $postedCsrf = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
    if (!ngwValidateCsrf($postedCsrf, 'ngw_ud_csrf')) {
        session_write_close();
        http_response_code(403);
        echo json_encode(array(
            'ok' => false,
            'error' => ($langid === 'bn')
                ? 'সিকিউরিটি টোকেন অবৈধ বা মেয়াদোত্তীর্ণ। পেজ রিলোড করে আবার চেষ্টা করুন।'
                : 'Security token expired or invalid. Reload the page and try again.'
        ));
        exit;
    }
    if ($reqAction === 'reset' && !$canResetVoucher) {
        session_write_close();
        http_response_code(403);
        echo json_encode(array('ok' => false, 'error' => 'Reset permission denied'));
        exit;
    }
    if (($reqAction === 'enable' || $reqAction === 'disable') && !$canToggleUser) {
        session_write_close();
        http_response_code(403);
        echo json_encode(array('ok' => false, 'error' => 'Enable/Disable permission denied'));
        exit;
    }
}

session_write_close();

include(__DIR__ . '/../include/readcfg.php');

$API = new RouterosAPI();
$API->debug = false;
$API->timeout = 5;

if (!$API->connect($iphost, $userhost, decrypt($passwdhost))) {
    $API->disconnect();
    echo json_encode(array(
        'ok' => false,
        'error' => (isset($_rv_err_conn_failed) ? $_rv_err_conn_failed : 'Could not connect to server:') . ' ' . $hotspotname
    ));
    exit;
}

$tzSync = ngwSyncRouterTimezone($API);
$routerNowTs = (isset($tzSync['now_ts']) && (int)$tzSync['now_ts'] > 0) ? (int)$tzSync['now_ts'] : time();

$foundLiveUser = null;
if ($reqUname !== '') {
    $byName = $API->comm("/ip/hotspot/user/print", array("?name" => $reqUname));
    if (is_array($byName) && !empty($byName[0]['.id'])) {
        $foundLiveUser = $byName[0];
    }
}
if ($foundLiveUser === null && $reqUid !== '') {
    $byId = $API->comm("/ip/hotspot/user/print", array("?.id" => $reqUid));
    if (is_array($byId) && !empty($byId[0]['.id'])) {
        $foundLiveUser = $byId[0];
    }
}
if ($foundLiveUser === null && ($reqUname !== '' || $reqUid !== '')) {
    $allUsers = $API->comm("/ip/hotspot/user/print");
    if (is_array($allUsers)) {
        foreach ($allUsers as $uRow) {
            if (!is_array($uRow) || !isset($uRow['.id'])) continue;
            if (($reqUid !== '' && (string)$uRow['.id'] === $reqUid) ||
                ($reqUname !== '' && isset($uRow['name']) && (string)$uRow['name'] === $reqUname)) {
                $foundLiveUser = $uRow;
                break;
            }
        }
    }
}

if ($foundLiveUser === null) {
    $API->disconnect();
    echo json_encode(array(
        'ok' => false,
        'error' => isset($_rv_msg_not_found) ? $_rv_msg_not_found : 'User not found on router.'
    ));
    exit;
}

$uid = (string)$foundLiveUser['.id'];
$uname = isset($foundLiveUser['name']) ? (string)$foundLiveUser['name'] : $reqUname;
$actionAlertHtml = '';
$mutated = false;

if ($reqAction === 'reset') {
    $oldMacMap = array();
    $oldIpMap = array();
    $boundMac = isset($foundLiveUser['mac-address']) ? str_replace('-', ':', strtolower(trim((string)$foundLiveUser['mac-address']))) : '';
    if ($boundMac !== '' && $boundMac !== '00:00:00:00:00:00') {
        $oldMacMap[$boundMac] = true;
    }

    $API->comm("/ip/hotspot/user/set", array(
        ".id" => $uid,
        "mac-address" => "00:00:00:00:00:00",
    ));
    $API->comm("/ip/hotspot/user/set", array(
        ".id" => $uid,
        "mac-address" => "",
    ));
    $API->comm("/ip/hotspot/user/reset-counters", array(
        ".id" => $uid,
    ));

    $activeRows = $API->comm("/ip/hotspot/active/print", array("?user" => $uname));
    if (is_array($activeRows)) {
        foreach ($activeRows as $ar) {
            if (!empty($ar['mac-address'])) {
                $am = str_replace('-', ':', strtolower(trim((string)$ar['mac-address'])));
                if ($am !== '' && $am !== '00:00:00:00:00:00') {
                    $oldMacMap[$am] = true;
                }
            }
            if (!empty($ar['address'])) {
                $oldIpMap[trim((string)$ar['address'])] = true;
            }
            if (!empty($ar['.id'])) {
                $API->comm("/ip/hotspot/active/remove", array(".id" => $ar['.id']));
            }
        }
    }

    $cookieRows = $API->comm("/ip/hotspot/cookie/print", array("?user" => $uname));
    if (is_array($cookieRows)) {
        foreach ($cookieRows as $cr) {
            if (!empty($cr['mac-address'])) {
                $cm = str_replace('-', ':', strtolower(trim((string)$cr['mac-address'])));
                if ($cm !== '' && $cm !== '00:00:00:00:00:00') {
                    $oldMacMap[$cm] = true;
                }
            }
            if (!empty($cr['.id'])) {
                $API->comm("/ip/hotspot/cookie/remove", array(".id" => $cr['.id']));
            }
        }
    }

    if (!empty($oldMacMap) || !empty($oldIpMap)) {
        $hostRows = $API->comm("/ip/hotspot/host/print");
        if (is_array($hostRows) && !isset($hostRows['!trap'])) {
            foreach ($hostRows as $hr) {
                if (!is_array($hr) || empty($hr['.id'])) continue;
                $hMac = isset($hr['mac-address']) ? str_replace('-', ':', strtolower(trim((string)$hr['mac-address']))) : '';
                $hIp = isset($hr['address']) ? trim((string)$hr['address']) : '';
                if (($hMac !== '' && isset($oldMacMap[$hMac])) || ($hIp !== '' && isset($oldIpMap[$hIp]))) {
                    $API->comm("/ip/hotspot/host/remove", array(".id" => $hr['.id']));
                }
            }
        }
    }

    ngwResetVoucherHistoryState($session, $uname, $routerNowTs);
    if (function_exists('ngwRecordActivity')) {
        ngwRecordActivity('hotspot_voucher_reset', array(
            'router' => $session,
            'target' => $uname,
            'profile' => isset($foundLiveUser['profile']) ? (string)$foundLiveUser['profile'] : '',
        ));
    }
    $actionAlertHtml = "<div class='bg-green pd-10 radius-3 mr-b-10'><i class='fa fa-check-circle'></i> " . htmlspecialchars($_rv_voucher_prefix) . " <b>" . htmlspecialchars($uname) . "</b> " . htmlspecialchars($_rv_msg_reset_ok) . "</div>";
    $mutated = true;
} elseif ($reqAction === 'enable') {
    $API->comm("/ip/hotspot/user/set", array(
        ".id" => $uid,
        "disabled" => "no",
    ));
    if (function_exists('ngwRecordActivity')) {
        ngwRecordActivity('hotspot_user_enabled', array(
            'router' => $session,
            'target' => $uname,
            'profile' => isset($foundLiveUser['profile']) ? (string)$foundLiveUser['profile'] : '',
        ));
    }
    $actionAlertHtml = "<div class='bg-green pd-10 radius-3 mr-b-10'><i class='fa fa-unlock'></i> " . htmlspecialchars($_rv_voucher_prefix) . " <b>" . htmlspecialchars($uname) . "</b> " . htmlspecialchars($_rv_msg_enable_ok) . "</div>";
    $mutated = true;
} elseif ($reqAction === 'disable') {
    $API->comm("/ip/hotspot/user/set", array(
        ".id" => $uid,
        "disabled" => "yes",
    ));
    $activeRows = $API->comm("/ip/hotspot/active/print", array("?user" => $uname));
    $hadDisabledActive = false;
    if (is_array($activeRows)) {
        foreach ($activeRows as $ar) {
            if (!empty($ar['.id'])) {
                $hadDisabledActive = true;
                $API->comm("/ip/hotspot/active/remove", array(".id" => $ar['.id']));
            }
        }
    }
    if ($hadDisabledActive) {
        ngwMarkVoucherDisconnected($session, $uname, $routerNowTs, 'disabled', 'admin disabled');
    }
    if (function_exists('ngwRecordActivity')) {
        ngwRecordActivity('hotspot_user_disabled', array(
            'router' => $session,
            'target' => $uname,
            'profile' => isset($foundLiveUser['profile']) ? (string)$foundLiveUser['profile'] : '',
        ));
    }
    $actionAlertHtml = "<div class='bg-warning pd-10 radius-3 mr-b-10'><i class='fa fa-lock'></i> " . htmlspecialchars($_rv_voucher_prefix) . " <b>" . htmlspecialchars($uname) . "</b> " . htmlspecialchars($_rv_msg_disable_ok) . "</div>";
    $mutated = true;
}

if ($mutated) {
    $refreshed = $API->comm("/ip/hotspot/user/print", array("?name" => $uname));
    if (is_array($refreshed) && !empty($refreshed[0]['.id'])) {
        $foundLiveUser = $refreshed[0];
    }
}

$liveActive = $API->comm("/ip/hotspot/active/print", array("?user" => $uname));
$activeRow = (is_array($liveActive) && !empty($liveActive[0]['.id'])) ? $liveActive[0] : null;
$isOnline = ($activeRow !== null);

$uComment = isset($foundLiveUser['comment']) ? trim((string)$foundLiveUser['comment']) : '';
$preParsedExp = parseExpiryFromComment($uComment);
$preCalendarExpired = false;
if (!empty($preParsedExp['is_expiry']) && !empty($preParsedExp['iso_datetime'])) {
    $preExpTs = strtotime($preParsedExp['iso_datetime']);
    $preCalendarExpired = ($preExpTs !== false && $preExpTs <= $routerNowTs);
}

$scriptRecs = array();
$latestRec = null;
if (empty($preParsedExp['is_expiry']) || $preCalendarExpired) {
    $scriptRecs = findVoucherRecordsInScripts($API, $uname);
    if (!empty($scriptRecs)) {
        $latestRec = $scriptRecs[count($scriptRecs) - 1];
    }
}

$historyRec = ngwRecordSingleVoucherSnapshot($session, $foundLiveUser, $activeRow, $routerNowTs, $latestRec);

$uPass = isset($foundLiveUser['password']) ? (string)$foundLiveUser['password'] : $uname;
if ($uPass === '' && (substr($uComment, 0, 3) === 'vc-' || $uComment === 'vc')) {
    $uPass = $uname;
}
$uProfile = isset($foundLiveUser['profile']) && $foundLiveUser['profile'] !== '' ? (string)$foundLiveUser['profile'] : '-';
$uLiveMacRaw = isset($foundLiveUser['mac-address']) ? trim((string)$foundLiveUser['mac-address']) : '';
$hasBoundLiveMac = ($uLiveMacRaw !== '' && $uLiveMacRaw !== '00:00:00:00:00:00');
$rawIn = ($isOnline && isset($activeRow['bytes-in']) && (int)$activeRow['bytes-in'] > (int)(isset($foundLiveUser['bytes-in']) ? $foundLiveUser['bytes-in'] : 0))
    ? (int)$activeRow['bytes-in']
    : (isset($foundLiveUser['bytes-in']) ? (int)$foundLiveUser['bytes-in'] : 0);
$rawOut = ($isOnline && isset($activeRow['bytes-out']) && (int)$activeRow['bytes-out'] > (int)(isset($foundLiveUser['bytes-out']) ? $foundLiveUser['bytes-out'] : 0))
    ? (int)$activeRow['bytes-out']
    : (isset($foundLiveUser['bytes-out']) ? (int)$foundLiveUser['bytes-out'] : 0);

$isResetPending = ($reqAction === 'reset') || (!empty($historyRec['reset_at_ts']) && !$isOnline && !$hasBoundLiveMac && $rawIn === 0 && $rawOut === 0);
if ($isResetPending) {
    $uUptime = '0s';
    $uTimeLeft = '';
    $rawIn = 0;
    $rawOut = 0;
} else {
    $uUptime = ($isOnline && !empty($activeRow['uptime'])) ? (string)$activeRow['uptime'] : (isset($foundLiveUser['uptime']) ? (string)$foundLiveUser['uptime'] : '00:00:00');
    $uTimeLeft = ($isOnline && !empty($activeRow['session-time-left'])) ? (string)$activeRow['session-time-left'] : '';
}
$uLimitUp = (isset($foundLiveUser['limit-uptime']) && $foundLiveUser['limit-uptime'] !== '') ? (string)$foundLiveUser['limit-uptime'] : '-';
$uBytesIn = formatBytes($rawIn, 2);
$uBytesOut = formatBytes($rawOut, 2);

$uIpAddress = '-';
if (!$isResetPending) {
    if ($isOnline && !empty($activeRow['address'])) {
        $uIpAddress = $activeRow['address'] . ' (' . $_active_tag . ')';
    } elseif ($latestRec !== null && !empty($latestRec['ip'])) {
        $uIpAddress = $latestRec['ip'] . ' (' . $_last_known_tag . ')';
    }
}

$uMac = $_not_bound;
if (!$isResetPending) {
    if ($hasBoundLiveMac) {
        $uMac = $uLiveMacRaw;
    } elseif ($isOnline && !empty($activeRow['mac-address'])) {
        $uMac = (string)$activeRow['mac-address'];
    } elseif ($latestRec !== null && !empty($latestRec['mac'])) {
        $uMac = (string)$latestRec['mac'];
    }
}

$uDisabled = (isset($foundLiveUser['disabled']) && ($foundLiveUser['disabled'] === 'true' || $foundLiveUser['disabled'] === 'yes'));

$parsedExp = $preParsedExp;
$isLimitExpired = ($uLimitUp === '1s' || $uLimitUp === '00:00:01');
$effectiveExpiry = null;
if (!empty($parsedExp['is_expiry']) && !empty($parsedExp['iso_datetime'])) {
    $effectiveExpiry = array(
        'iso_datetime' => $parsedExp['iso_datetime'],
        'legacy_datetime' => $parsedExp['legacy_datetime'],
        'is_expiry' => true
    );
} elseif ($latestRec !== null && !empty($latestRec['has_expiry'])) {
    $effectiveExpiry = array(
        'iso_datetime' => $latestRec['expiry_iso'],
        'legacy_datetime' => $latestRec['expiry_legacy'],
        'is_expiry' => true
    );
}
$isCalendarExpired = false;
if ($effectiveExpiry !== null) {
    $expTs = strtotime($effectiveExpiry['iso_datetime']);
    if ($expTs !== false && $expTs <= $routerNowTs) {
        $isCalendarExpired = true;
    }
}

if ($uDisabled) {
    $statusBadge = "<span class='bg-danger pd-5 radius-3'><i class='fa fa-lock'></i> " . htmlspecialchars($_status_disabled) . "</span>";
} elseif ($isLimitExpired || $isCalendarExpired) {
    $statusBadge = "<span class='bg-danger pd-5 radius-3'><i class='fa fa-clock-o'></i> " . htmlspecialchars($_status_expired) . "</span>";
} elseif ($isOnline) {
    $statusBadge = "<span class='bg-green pd-5 radius-3'><i class='fa fa-wifi'></i> " . htmlspecialchars($_status_active_online) . "</span>";
} elseif (!empty($parsedExp['is_expiry'])) {
    $statusBadge = "<span class='bg-primary pd-5 radius-3'><i class='fa fa-check'></i> " . htmlspecialchars($_status_enabled) . "</span>";
} else {
    $statusBadge = "<span class='bg-info pd-5 radius-3'><i class='fa fa-ticket'></i> " . htmlspecialchars($_status_unused) . "</span>";
}

$isExpiredLive = ($isLimitExpired || $isCalendarExpired);
$lastDisconnectLineHtml = '';
if (!$isOnline && !$isExpiredLive) {
    $macForLog = ($uMac !== $_not_bound) ? $uMac : '';
    $discInfo = ngwResolveVoucherDisconnectInfo($API, $session, $uname, $macForLog, false, $historyRec, $routerNowTs, $langid, $foundLiveUser);
    if (!empty($discInfo['has_disconnect'])) {
        $reasonTag = !empty($discInfo['reason'])
            ? " <small style='opacity:0.75;'>[" . htmlspecialchars($discInfo['reason']) . "]</small>"
            : '';
        $discDateCal = ngwFormatCalendarDateTime($discInfo['datetime']);
        $lastDisconnectLineHtml = "<div style='margin-top:6px; font-size:12px;'>"
            . "<i class='fa fa-plug text-warning'></i> "
            . "<b>" . htmlspecialchars($_last_disconnect) . ":</b> "
            . "<span class='text-warning' style='font-weight:bold;'>" . htmlspecialchars($discInfo['relative']) . "</span> "
            . "<small style='opacity:0.8;'>(" . htmlspecialchars($discDateCal) . ")</small>"
            . $reasonTag
            . "</div>";
    } elseif (!empty($discInfo['never_logged_in'])) {
        $lastDisconnectLineHtml = "<div style='margin-top:6px; font-size:12px; opacity:0.85;'>"
            . "<i class='fa fa-plug'></i> "
            . "<b>" . htmlspecialchars($_last_disconnect) . ":</b> " . htmlspecialchars($_never_logged_in)
            . "</div>";
    } else {
        $lastDisconnectLineHtml = "<div style='margin-top:6px; font-size:12px; opacity:0.85;'>"
            . "<i class='fa fa-plug'></i> "
            . "<b>" . htmlspecialchars($_last_disconnect) . ":</b> " . htmlspecialchars($_no_disconnect_log)
            . "</div>";
    }
}

if ($isResetPending) {
    $deviceInfo = array('vendor' => '', 'model' => '', 'device_type' => '', 'hostname' => '', 'class_id' => '', 'is_random_mac' => false, 'source' => '');
    $hasAnyConn = false;
} else {
    $deviceIpForLookup = ($isOnline && !empty($activeRow['address']))
        ? $activeRow['address']
        : (($latestRec !== null && !empty($latestRec['ip'])) ? $latestRec['ip'] : (!empty($historyRec['ip']) ? $historyRec['ip'] : ''));
    $deviceMacForLookup = ($uMac !== $_not_bound) ? $uMac : (!empty($historyRec['mac']) ? $historyRec['mac'] : '');
    $deviceInfo = ngwResolveVoucherDeviceInfo($API, $session, $uname, $deviceMacForLookup, $deviceIpForLookup, $historyRec);
    $hasAnyConn = ($rawIn > 0 || $rawOut > 0 || $uMac !== $_not_bound || $isOnline);
}
$deviceVendorHtml = ngwRenderDeviceVendorHtml($deviceInfo, $langid, $hasAnyConn);

$expSingleDisplay = '';
if ($effectiveExpiry !== null) {
    $expSource = !empty($effectiveExpiry['iso_datetime'])
        ? $effectiveExpiry['iso_datetime']
        : (isset($effectiveExpiry['legacy_datetime']) ? $effectiveExpiry['legacy_datetime'] : '');
    $expSingleDisplay = ngwFormatCalendarDateTime($expSource);
    $expText = "<b style='font-size:15px;' class='" . ($isExpiredLive ? "text-danger" : "text-green") . "'>"
        . htmlspecialchars($expSingleDisplay)
        . "</b>";
} else {
    $expText = "<span class='text-warning'>" . htmlspecialchars($_not_activated_yet) . "</span>";
}

$firstLoginRowHtml = '';
if ($isExpiredLive) {
    $firstLoginRaw = '';
    if ($latestRec !== null && !empty($latestRec['login_datetime'])) {
        $firstLoginRaw = (string)$latestRec['login_datetime'];
    } elseif (is_array($historyRec) && !empty($historyRec['login_datetime'])) {
        $firstLoginRaw = (string)$historyRec['login_datetime'];
    } elseif ($effectiveExpiry !== null && !empty($effectiveExpiry['iso_datetime'])) {
        $expTsForCalc = strtotime($effectiveExpiry['iso_datetime']);
        $valStrForCalc = ($latestRec !== null && !empty($latestRec['validity']))
            ? (string)$latestRec['validity']
            : ((is_array($historyRec) && !empty($historyRec['validity'])) ? (string)$historyRec['validity'] : '');
        if ($valStrForCalc === '' && $uProfile !== '' && $uProfile !== '-') {
            $profRows = $API->comm("/ip/hotspot/user/profile/print", array("?name" => $uProfile));
            if (is_array($profRows) && !empty($profRows[0]['on-login']) && strpos($profRows[0]['on-login'], ':put (",') !== false) {
                $pMeta = explode(',', $profRows[0]['on-login']);
                if (!empty($pMeta[3])) {
                    $valStrForCalc = trim((string)$pMeta[3]);
                }
            }
        }
        $valSecForCalc = ($valStrForCalc !== '') ? parseRouterOSValiditySeconds($valStrForCalc) : 0;
        if ($expTsForCalc !== false && $valSecForCalc > 0) {
            $firstLoginRaw = $expTsForCalc - $valSecForCalc;
        }
    }
    $firstLoginDisplay = ($firstLoginRaw !== '') ? ngwFormatCalendarDateTime($firstLoginRaw) : '-';
    if ($expSingleDisplay !== '' && $firstLoginDisplay === $expSingleDisplay) {
        $firstLoginDisplay = '-';
    }
    $firstLoginLabel = ($langid === 'bn') ? 'প্রথম লগইন / অ্যাক্টিভেশন' : 'First Login / Activation';
    $firstLoginRowHtml = "
      <tr>
        <th>" . htmlspecialchars($firstLoginLabel) . "</th>
        <td><b>" . htmlspecialchars($firstLoginDisplay) . "</b></td>
      </tr>";
}

$API->disconnect();

$expiryRowHtml = "
  <tr style='background: " . ($isExpiredLive ? "rgba(220, 53, 69, 0.15)" : "rgba(23, 162, 184, 0.14)") . ";'>
    <th>" . htmlspecialchars($_expiry_date) . "</th>
    <td>" . $expText . "</td>
  </tr>";

$actionsHtml = '';
if ($canResetVoucher) {
    $actionsHtml .= "<button type='button' class='btn bg-primary mr-t-5' style='margin-right: 6px;' onclick=\"ngwRunUserDetailAction('reset')\"><i class='fa fa-refresh'></i> " . htmlspecialchars($_reset_voucher) . "</button>";
}
if ($canToggleUser) {
    if (!$uDisabled) {
        $actionsHtml .= "<button type='button' class='btn bg-warning mr-t-5' style='margin-right: 6px;' onclick=\"ngwRunUserDetailAction('disable')\"><i class='fa fa-lock'></i> " . htmlspecialchars($_disable) . "</button>";
    } else {
        $actionsHtml .= "<button type='button' class='btn bg-green mr-t-5' style='margin-right: 6px;' onclick=\"ngwRunUserDetailAction('enable')\"><i class='fa fa-unlock'></i> " . htmlspecialchars($_enable) . "</button>";
    }
}

$html = $actionAlertHtml . "
<div class='box box-bordered pd-10' style='margin:0;'>
  <table class='table table-sm table-bordered table-hover' style='margin-bottom:0;'>
    <tr>
      <th style='width:35%;'>" . htmlspecialchars($_hotspot_name) . "</th>
      <td><b>" . htmlspecialchars($hotspotname) . "</b></td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_user_name) . "</th>
      <td><code style='font-size:15px; font-weight:bold;'>" . htmlspecialchars($uname) . "</code></td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_password) . "</th>
      <td><code>" . htmlspecialchars($uPass !== '' ? $uPass : '-') . "</code></td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_status) . "</th>
      <td>" . $statusBadge . $lastDisconnectLineHtml . "</td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_ip_address) . "</th>
      <td><code>" . htmlspecialchars($uIpAddress) . "</code></td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_mac_address) . "</th>
      <td><code>" . htmlspecialchars($uMac) . "</code>" . renderRandomizedMacBadge($uMac) . "</td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_device_vendor_model) . "</th>
      <td>" . $deviceVendorHtml . "</td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_profile) . "</th>
      <td><b>" . htmlspecialchars($uProfile) . "</b>" . ($uLimitUp !== '-' ? " <small>(" . htmlspecialchars($_time_limit) . ": " . htmlspecialchars($uLimitUp) . ")</small>" : "") . "</td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_uptime) . "</th>
      <td><b>" . htmlspecialchars($uUptime) . "</b>" . ($uTimeLeft !== '' ? " &nbsp;|&nbsp; " . ($langid === 'bn' ? 'বাকি সময়' : 'Time Left') . ": <b>" . htmlspecialchars($uTimeLeft) . "</b>" : "") . "</td>
    </tr>
    <tr>
      <th>" . htmlspecialchars($_data_usage) . "</th>
      <td>" . ($langid === 'bn' ? 'ডাউনলোড' : 'Download') . ": <b>" . htmlspecialchars($uBytesOut) . "</b> &nbsp;|&nbsp; " . ($langid === 'bn' ? 'আপলোড' : 'Upload') . ": <b>" . htmlspecialchars($uBytesIn) . "</b></td>
    </tr>
    " . $firstLoginRowHtml . "
    " . $expiryRowHtml . "
  </table>
  " . ($actionsHtml !== '' ? ("<div class='mr-t-10' style='display:flex; flex-wrap:wrap; align-items:center; gap:6px;'>" . $actionsHtml . "</div>") : "") . "
</div>";

echo json_encode(array(
    'ok' => true,
    'uname' => $uname,
    'uid' => $uid,
    'csrf_token' => $udCsrfToken,
    'mutated' => $mutated,
    'html' => $html,
));
