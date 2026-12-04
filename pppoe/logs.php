<?php
/*
 *  NextGan WiFi Solution — PPPoE Terminal Logs & Connection Diagnostics
 *  Strictly filters router terminal logs (/log/print) to PPPoE/PPP topics only,
 *  and cross-references PPP Secrets & Profiles to diagnose authentication failures,
 *  expired/disabled accounts, wrong usernames/passwords, MAC mismatches, and IP pool errors.
 *  Compatible with all 4 UIs (Classic, Modern, Compact, Aurora) & Dark/Light themes.
 */
error_reporting(0);

if (!isset($_SESSION["mikhmon"])) {
    echo "<script>window.location='./admin.php?id=login'</script>";
    return;
}

include_once __DIR__ . '/../include/config.php';
include_once __DIR__ . '/../include/ros_version.php';
include_once __DIR__ . '/../include/reseller_acl.php';
include_once __DIR__ . '/../include/pppoe_helper.php';

if (!hasResellerPermission('manage_pppoe') || !hasResellerPermission('view_pppoe_logs')) {
    requireResellerPermission('view_pppoe_logs', './admin.php?id=sessions');
}

$session = isset($_GET['session']) ? (string)$_GET['session'] : '';
if ($session === '' || !canAccessRouterSession($session)) {
    echo "<script>window.location='./admin.php?id=sessions'</script>";
    return;
}

$isBn = (isset($langid) && $langid === 'bn');
$isRouterConnected = (isset($API) && is_object($API) && !empty($API->connected));
$canEditPppoeUser = hasResellerPermission('edit_pppoe_user');

/**
 * Return true strictly when a MikroTik /log/print row belongs to PPPoE or PPP topics.
 * Excludes hotspot, system, dhcp, firewall, wireless, script, etc.
 */
function ngwIsPppoeLogEntry($row) {
    if (!is_array($row)) return false;
    $topicsRaw = strtolower(trim(isset($row['topics']) ? (string)$row['topics'] : ''));
    if ($topicsRaw !== '') {
        $tokens = array_map('trim', explode(',', $topicsRaw));
        if (in_array('pppoe', $tokens, true) || in_array('ppp', $tokens, true)) {
            return true;
        }
        return false;
    }
    $msg = strtolower(trim(isset($row['message']) ? (string)$row['message'] : ''));
    return (strpos($msg, '<pppoe-') === 0 || strpos($msg, 'pppoe') !== false);
}

/**
 * Extract PPPoE username, MAC address, IPv4, category, and diagnosis hints from a terminal log entry.
 */
function ngwAnalyzePppoeLogRow($row, $secretByName, $secretByMac, $profileByName, $isBn) {
    $time = isset($row['time']) ? (string)$row['time'] : '-';
    $topics = isset($row['topics']) ? (string)$row['topics'] : 'pppoe,info';
    $msg = isset($row['message']) ? (string)$row['message'] : '';
    $msgLower = strtolower($msg);
    $topicsLower = strtolower($topics);
    $topicTokens = array_map('trim', explode(',', $topicsLower));

    // Extract MAC address if present
    $mac = '';
    if (preg_match('/\b([0-9A-Fa-f]{2}(?::[0-9A-Fa-f]{2}){5})\b/', $msg, $mm)) {
        $mac = strtoupper($mm[1]);
    }

    // Extract IPv4 address if present
    $ip = '';
    if (preg_match('/\b(\d{1,3}(?:\.\d{1,3}){3})\b/', $msg, $im)) {
        $ip = $im[1];
    }

    // Extract PPPoE username across RouterOS 6 & 7 message formats
    $username = '';
    if (preg_match('/<pppoe-([^>\s:]+)>/i', $msg, $um)) {
        $cand = trim($um[1]);
        if ($cand !== '' && $cand !== '0') {
            $username = $cand;
        }
    }
    if ($username === '' && preg_match('/\buser\s+([^\s:<>]+)\s+(?:logged\s+in|logged\s+out|authentication\s+failed|tried\s+to|could\s+not|disconnected)/i', $msg, $um)) {
        $username = trim($um[1], " \t\n\r\0\x0B'\"");
    }
    if ($username === '' && preg_match('/^\s*([^\s:<>]+)\s+authentication\s+failed/i', $msg, $um)) {
        $cand = trim($um[1], " \t\n\r\0\x0B'\"");
        if (strtolower($cand) !== 'user') {
            $username = $cand;
        }
    }
    if ($username === '' && preg_match('/\buser\s+([^\s:<>]+)/i', $msg, $um)) {
        $username = trim($um[1], " \t\n\r\0\x0B'\"");
    }

    // Cross-reference Router Secrets (by exact username first, fallback by MAC address)
    $matchedSecret = null;
    $matchedByMacOnly = false;
    if ($username !== '' && isset($secretByName[strtolower($username)])) {
        $matchedSecret = $secretByName[strtolower($username)];
    } elseif ($mac !== '' && isset($secretByMac[$mac])) {
        $matchedSecret = $secretByMac[$mac];
        $matchedByMacOnly = true;
    }

    // Determine category: error | connected | disconnected | info
    $isAuthFail = (strpos($msgLower, 'authentication failed') !== false || strpos($msgLower, 'auth fail') !== false);
    $isOnlyOne = (strpos($msgLower, 'only-one') !== false || strpos($msgLower, 'already logged in') !== false || strpos($msgLower, 'no more sessions') !== false);
    $isMacMismatchMsg = (strpos($msgLower, 'caller-id') !== false || strpos($msgLower, 'mac mismatch') !== false || strpos($msgLower, 'mac lock') !== false);
    $isPoolError = (strpos($msgLower, 'could not determine remote ip') !== false || strpos($msgLower, 'no free ip') !== false || strpos($msgLower, 'pool') !== false);
    $isLinkTimeout = (strpos($msgLower, 'peer is not responding') !== false || strpos($msgLower, 'lcp') !== false || strpos($msgLower, 'hungup') !== false || strpos($msgLower, 'already closed') !== false);
    $isDisconnect = (strpos($msgLower, 'terminating') !== false || strpos($msgLower, 'logged out') !== false || strpos($msgLower, 'disconnected') !== false || $isLinkTimeout);
    $isConnected = (strpos($msgLower, 'authenticated') !== false || strpos($msgLower, 'logged in') !== false || strpos($msgLower, 'connected') !== false || strpos($msgLower, 'connection established') !== false || strpos($msgLower, 'assigned ip') !== false);
    $isTopicError = (in_array('error', $topicTokens, true) || in_array('critical', $topicTokens, true) || in_array('warning', $topicTokens, true));

    if ($isAuthFail || $isOnlyOne || $isMacMismatchMsg || $isPoolError || $isTopicError || strpos($msgLower, 'failed') !== false || strpos($msgLower, 'denied') !== false || strpos($msgLower, 'rejected') !== false || strpos($msgLower, 'wrong') !== false || strpos($msgLower, 'invalid') !== false) {
        $category = 'error';
    } elseif ($isDisconnect) {
        $category = 'disconnected';
    } elseif ($isConnected) {
        $category = 'connected';
    } else {
        $category = 'info';
    }

    // Build smart human-readable diagnosis badge + reason
    $diagBadgeClass = 'bg-secondary';
    $diagTitle = $isBn ? 'টার্মিনাল ইনফো' : 'PPPoE Info';
    $diagDetail = '';

    $secDisabled = $matchedSecret ? !empty($matchedSecret['is_disabled']) : false;
    $secExpired = $matchedSecret ? !empty($matchedSecret['is_expired']) : false;
    $secExpiryIso = $matchedSecret && !empty($matchedSecret['expiry_iso']) ? $matchedSecret['expiry_iso'] : '';
    $secCallerId = $matchedSecret && !empty($matchedSecret['caller_id']) ? strtoupper($matchedSecret['caller_id']) : '';
    $secProfile = $matchedSecret && !empty($matchedSecret['profile']) ? $matchedSecret['profile'] : '';
    $macConflict = ($matchedSecret && !$matchedByMacOnly && $mac !== '' && $secCallerId !== '' && $mac !== $secCallerId);

    if ($category === 'error') {
        if ($isMacMismatchMsg || $macConflict) {
            $diagBadgeClass = 'bg-red';
            $diagTitle = $isBn ? 'MAC অ্যাড্রেস মিলছে না' : 'MAC Lock Mismatch';
            if ($secCallerId !== '') {
                $diagDetail = ($isBn ? 'বাইন্ড করা MAC: ' : 'Bound MAC: ') . $secCallerId . ($mac !== '' ? (' | Log MAC: ' . $mac) : '');
            } else {
                $diagDetail = $isBn ? 'অনুমোদিত Caller-ID MAC-এর সাথে মিলছে না' : 'Router Caller-ID / MAC lock rejected login';
            }
        } elseif ($matchedSecret && $secDisabled && $secExpired) {
            $diagBadgeClass = 'bg-red';
            $diagTitle = $isBn ? 'মেয়াদ শেষ ও ডিজেবল' : 'Expired & Disabled';
            $diagDetail = ($isBn ? 'প্যাকেজের মেয়াদ শেষ হয়েছে: ' : 'Expired on ') . ($secExpiryIso !== '' ? substr($secExpiryIso, 0, 16) : '-');
        } elseif ($matchedSecret && $secExpired) {
            $diagBadgeClass = 'bg-red';
            $diagTitle = $isBn ? 'মেয়াদ উত্তীর্ণ (Expired)' : 'Package Expired';
            $diagDetail = ($isBn ? 'মেয়াদ শেষ: ' : 'Expired: ') . ($secExpiryIso !== '' ? substr($secExpiryIso, 0, 16) : '-') . ($isBn ? ' — রিচার্জ প্রয়োজন' : ' — Recharge required');
        } elseif ($matchedSecret && $secDisabled) {
            $diagBadgeClass = 'bg-yellow';
            $diagTitle = $isBn ? 'রাউটারে ডিজেবল করা' : 'Disabled on Router';
            $diagDetail = $isBn ? 'PPP Secret ডিজেবল থাকায় কানেক্ট হচ্ছে না' : 'PPP Secret is disabled on this router';
        } elseif ($matchedByMacOnly && $matchedSecret) {
            $diagBadgeClass = 'bg-yellow';
            $diagTitle = $isBn ? 'সম্ভাব্য ভুল ইউজারনেম' : 'Wrong Username (MAC Match)';
            $diagDetail = ($isBn ? 'এই MAC এর সাথে রাউটারে ইউজার আছে: ' : 'MAC matches router secret: ') . $matchedSecret['name'];
        } elseif ($username !== '' && !$matchedSecret) {
            $diagBadgeClass = 'bg-red';
            $diagTitle = $isBn ? 'রাউটারে ইউজার নেই' : 'Not Created on Router';
            $diagDetail = $isBn ? 'এই নামে কোনো PPP Secret রাউটারে পাওয়া যায়নি (নাম ভুল বা ডিলিট)' : 'Username missing from Router PPP Secrets (wrong name or deleted)';
        } elseif ($isOnlyOne) {
            $diagBadgeClass = 'bg-yellow';
            $diagTitle = $isBn ? 'আগে থেকেই কানেক্টেড' : 'Already Online (Only-One)';
            $diagDetail = $isBn ? 'একই ইউজারে ডাবল লগইন ব্লক হয়েছে' : 'Concurrent session blocked by profile Only-One lock';
        } elseif ($isPoolError) {
            $diagBadgeClass = 'bg-red';
            $diagTitle = $isBn ? 'IP পুল বা প্রোফাইল এরর' : 'IP Pool / Profile Error';
            $diagDetail = $isBn ? 'প্রোফাইলে Remote IP Pool খালি বা সেট করা নেই' : 'Remote IP pool exhausted or missing on profile';
        } else {
            $diagBadgeClass = 'bg-red';
            $diagTitle = $isBn ? 'ভুল পাসওয়ার্ড / Auth Fail' : 'Wrong Password / Auth Fail';
            $diagDetail = $matchedSecret
                ? ($isBn ? 'রাউটারে ইউজার সক্রিয় আছে — পাসওয়ার্ড বা রাউটার কনফিগ চেক করুন' : 'User active on router — check client router PPPoE password')
                : ($isBn ? 'ক্লায়েন্ট রাউটার থেকে ভুল ইউজারনেম বা পাসওয়ার্ড আসছে' : 'Invalid credentials or chap/pap rejection from CPE');
        }
    } elseif ($category === 'disconnected') {
        $diagBadgeClass = 'bg-yellow';
        if ($isLinkTimeout) {
            $diagTitle = $isBn ? 'লিংক ড্রপ / ONU অফলাইন' : 'Link Drop / Peer Timeout';
            $diagDetail = $isBn ? 'ONU রিবুট, ফাইবার কাটা বা ক্যাবল ডিসকানেক্ট' : 'CPE/ONU rebooted, cable unplugged, or LCP timeout';
        } else {
            $diagTitle = $isBn ? 'সেশন ডিসকানেক্ট' : 'Session Disconnected';
            $diagDetail = ($matchedSecret && $secExpired)
                ? ($isBn ? 'ইউজার মেয়াদোত্তীর্ণ অবস্থায় আছে' : 'Account is currently expired')
                : ($isBn ? 'ক্লায়েন্ট বা অ্যাডমিন থেকে ডিসকানেক্ট হয়েছে' : 'Terminated cleanly or disconnected from router');
        }
    } elseif ($category === 'connected') {
        $diagBadgeClass = 'bg-green';
        $diagTitle = $isBn ? 'সফল কানেকশন (OK)' : 'Connected / Auth OK';
        $diagDetail = $ip !== '' ? ('IP: ' . $ip) : ($matchedSecret && $secProfile !== '' ? $secProfile : '');
    }

    // Extra warning if profile referenced on secret is missing in router profiles
    if ($matchedSecret && $secProfile !== '' && $secProfile !== 'default' && !isset($profileByName[strtolower($secProfile)])) {
        $profWarn = ($isBn ? 'প্রোফাইল "' . $secProfile . '" রাউটারে নেই!' : 'Profile "' . $secProfile . '" missing on router!');
        $diagDetail = ($diagDetail !== '') ? ($diagDetail . ' | ' . $profWarn) : $profWarn;
    }

    return array(
        'time' => $time,
        'topics' => $topics,
        'message' => $msg,
        'username' => $username,
        'mac' => $mac,
        'ip' => $ip,
        'category' => $category,
        'matched_secret' => $matchedSecret,
        'matched_by_mac_only' => $matchedByMacOnly,
        'diag_badge_class' => $diagBadgeClass,
        'diag_title' => $diagTitle,
        'diag_detail' => $diagDetail,
    );
}

$rawLogs = array();
$rawSecrets = array();
$rawProfiles = array();

if ($isRouterConnected) {
    $resLogs = $API->comm('/log/print');
    if (is_array($resLogs)) {
        $isVirtualApi = (class_exists('VirtualRouterAPIAdapter') && $API instanceof VirtualRouterAPIAdapter);
        $rawLogs = $isVirtualApi ? $resLogs : array_reverse($resLogs);
    }
    $resSec = $API->comm('/ppp/secret/print');
    if (is_array($resSec)) {
        $rawSecrets = $resSec;
    }
    $resProf = $API->comm('/ppp/profile/print');
    if (is_array($resProf)) {
        $rawProfiles = $resProf;
    }
}

$profileByName = array();
foreach ($rawProfiles as $pr) {
    if (!is_array($pr) || empty($pr['name'])) continue;
    $profileByName[strtolower((string)$pr['name'])] = $pr;
}

$secretByName = array();
$secretByMac = array();
foreach ($rawSecrets as $sec) {
    if (!is_array($sec) || empty($sec['name'])) continue;
    $sName = (string)$sec['name'];
    $sCmt = ngwParsePppoeComment(isset($sec['comment']) ? $sec['comment'] : '');
    $sDisabled = (isset($sec['disabled']) && ($sec['disabled'] === 'true' || $sec['disabled'] === 'yes'));
    $sCaller = isset($sec['caller-id']) ? strtoupper(trim((string)$sec['caller-id'])) : '';
    $entry = array(
        'name' => $sName,
        'profile' => isset($sec['profile']) ? (string)$sec['profile'] : '',
        'caller_id' => $sCaller,
        'is_disabled' => $sDisabled,
        'is_expired' => !empty($sCmt['is_expired']),
        'is_pending' => !empty($sCmt['is_pending']),
        'expiry_iso' => isset($sCmt['expiry_iso']) ? (string)$sCmt['expiry_iso'] : '',
        'customer_name' => isset($sCmt['customer_name']) ? (string)$sCmt['customer_name'] : '',
        'phone' => isset($sCmt['phone']) ? (string)$sCmt['phone'] : '',
    );
    $secretByName[strtolower($sName)] = $entry;
    if ($sCaller !== '' && preg_match('/^[0-9A-F]{2}(:[0-9A-F]{2}){5}$/', $sCaller)) {
        $secretByMac[$sCaller] = $entry;
    }
}

// Strict PPPoE/PPP filtering & analysis (capped at 600 newest PPPoE logs for speed & low memory)
$pppoeLogsAll = array();
$userChoicesMap = array();
$cntAll = 0;
$cntError = 0;
$cntConnected = 0;
$cntDisconnected = 0;

foreach ($rawLogs as $row) {
    if (!ngwIsPppoeLogEntry($row)) {
        continue;
    }
    $analyzed = ngwAnalyzePppoeLogRow($row, $secretByName, $secretByMac, $profileByName, $isBn);
    $pppoeLogsAll[] = $analyzed;
    $cntAll++;
    if ($analyzed['category'] === 'error') {
        $cntError++;
    } elseif ($analyzed['category'] === 'connected') {
        $cntConnected++;
    } elseif ($analyzed['category'] === 'disconnected') {
        $cntDisconnected++;
    }
    if ($analyzed['username'] !== '') {
        $uk = strtolower($analyzed['username']);
        if (!isset($userChoicesMap[$uk])) {
            $userChoicesMap[$uk] = $analyzed['username'];
        }
    }
    if ($cntAll >= 600) {
        break;
    }
}
natcasesort($userChoicesMap);

// URL Filters
$filterType = isset($_GET['type']) ? strtolower(trim((string)$_GET['type'])) : 'all';
if (!in_array($filterType, array('all', 'error', 'connected', 'disconnected'), true)) {
    $filterType = 'all';
}
$filterUser = isset($_GET['user']) ? trim((string)$_GET['user']) : '';
$searchQ = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

$filteredLogs = array();
foreach ($pppoeLogsAll as $lg) {
    if ($filterType === 'error' && $lg['category'] !== 'error') continue;
    if ($filterType === 'connected' && $lg['category'] !== 'connected') continue;
    if ($filterType === 'disconnected' && $lg['category'] !== 'disconnected') continue;

    if ($filterUser !== '') {
        $matchU = ($lg['username'] !== '' && strcasecmp($lg['username'], $filterUser) === 0)
            || ($lg['matched_secret'] && strcasecmp($lg['matched_secret']['name'], $filterUser) === 0);
        if (!$matchU) continue;
    }

    if ($searchQ !== '') {
        $hay = strtolower(
            $lg['time'] . ' ' .
            $lg['topics'] . ' ' .
            $lg['username'] . ' ' .
            $lg['mac'] . ' ' .
            $lg['ip'] . ' ' .
            $lg['message'] . ' ' .
            $lg['diag_title'] . ' ' .
            $lg['diag_detail']
        );
        if (strpos($hay, strtolower($searchQ)) === false) continue;
    }

    $filteredLogs[] = $lg;
}

$buildLogsUrl = function ($newType) use ($session, $filterUser, $searchQ) {
    $p = array(
        'pppoe' => 'logs',
        'type'  => $newType,
    );
    if ($filterUser !== '') $p['user'] = $filterUser;
    if ($searchQ !== '')    $p['q']    = $searchQ;
    $p['session'] = $session;
    return './?' . http_build_query($p);
};
?>

<style>
.ngw-pppoe-log-tabs {
  display: flex;
  align-items: center;
  gap: 5px;
  flex-wrap: wrap;
}
.ngw-pppoe-log-tab {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 4px 10px;
  height: 28px;
  border-radius: 6px;
  font-size: 11.5px;
  font-weight: 600;
  text-decoration: none !important;
  background: rgba(148, 163, 184, 0.12);
  border: 1px solid rgba(148, 163, 184, 0.28);
  color: inherit;
  transition: all 0.14s ease;
  white-space: nowrap;
}
body[data-ngw-theme="light"] .ngw-pppoe-log-tab {
  background: #f1f5f9;
  border-color: #cbd5e1;
}
.ngw-pppoe-log-tab.is-active {
  background: #3b82f6 !important;
  border-color: #2563eb !important;
  color: #ffffff !important;
}
.ngw-pppoe-log-tab.is-active-err {
  background: #dc2626 !important;
  border-color: #b91c1c !important;
  color: #ffffff !important;
}
.ngw-log-terminal-msg {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
  font-size: 11.5px;
  padding: 4px 7px;
  border-radius: 5px;
  background: rgba(15, 23, 42, 0.42);
  border: 1px solid rgba(148, 163, 184, 0.22);
  color: #e2e8f0;
  white-space: pre-wrap;
  word-break: break-word;
  min-width: 240px;
  max-width: 470px;
}
body[data-ngw-theme="light"] .ngw-log-terminal-msg {
  background: #0f172a;
  color: #f8fafc;
  border-color: #334155;
}
.ngw-log-terminal-msg.is-err {
  border-left: 3px solid #ef4444;
}
.ngw-log-terminal-msg.is-ok {
  border-left: 3px solid #10b981;
}
.ngw-log-terminal-msg.is-disc {
  border-left: 3px solid #f59e0b;
}
.ngw-log-diag-note {
  font-size: 10.5px;
  opacity: 0.85;
  margin-top: 3px;
  white-space: normal;
  max-width: 260px;
}
.ngw-log-user-link {
  color: #38bdf8;
  font-weight: 700;
  text-decoration: none;
}
.ngw-log-user-link:hover {
  text-decoration: underline;
}
body[data-ngw-theme="light"] .ngw-log-user-link {
  color: #1d4ed8;
}
</style>

<div class="row">
  <div class="col-12">
    <div class="card box-bordered">
      <div class="card-header">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
          <h3 style="margin:0;">
            <i class="fa fa-terminal"></i> <?= $isBn ? 'পিপিপিওই টার্মিনাল লগ (PPPoE Logs)' : 'PPPoE Terminal Logs'; ?>
            <span style="font-size:12px; opacity:0.85; font-weight:normal;">(<?= count($filteredLogs) . ($isBn ? ' টি লগ' : ' entries'); ?>)</span>
            <span style="font-size: 13px;">
              &nbsp; | &nbsp; <a href="javascript:void(0)" onclick="ngwExportPppoeLogsCsv()" title="<?= $isBn ? 'CSV ডাউনলোড' : 'Export CSV'; ?>"><i class="fa fa-download"></i> <?= $isBn ? 'এক্সপোর্ট' : 'Export'; ?></a>
              &nbsp; | &nbsp; <a href="<?= htmlspecialchars($buildLogsUrl($filterType), ENT_QUOTES, 'UTF-8'); ?>" title="<?= $isBn ? 'রিলোড' : 'Reload'; ?>"><i class="fa fa-refresh"></i> <?= $isBn ? 'রিলোড' : 'Reload'; ?></a>
            </span>
          </h3>
          <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label style="display:inline-flex; align-items:center; gap:5px; font-size:11.5px; margin:0; cursor:pointer; user-select:none;">
              <input type="checkbox" id="ngwPppoeLogAutoRefresh" style="margin:0;">
              <span><?= $isBn ? 'অটো রিফ্রেশ (১০ সেকেন্ড)' : 'Auto Refresh (10s)'; ?></span>
            </label>
            <span class="badge bg-info" style="font-size:11px;">
              <i class="fa fa-filter"></i> <?= $isBn ? 'শুধুমাত্র PPPoE/PPP লগ' : 'PPPoE/PPP Only (Router Terminal)'; ?>
            </span>
          </div>
        </div>
      </div>

      <div class="card-body">
        <?php if (!$isRouterConnected) { ?>
          <div class="alert bg-red pd-10 radius-3 mr-b-10">
            <i class="fa fa-exclamation-triangle"></i>
            <?= $isBn ? 'রাউটারের সাথে সংযোগ নেই। রাউটার কানেক্ট করে রিলোড করুন।' : 'Router is currently disconnected. Connect to the router and reload.'; ?>
          </div>
        <?php } ?>

        <!-- Filter Chips + User/Search Toolbar -->
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
          <div class="ngw-pppoe-log-tabs">
            <a href="<?= htmlspecialchars($buildLogsUrl('all'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-log-tab <?= $filterType === 'all' ? 'is-active' : ''; ?>">
              <?= $isBn ? 'সব PPPoE' : 'All PPPoE'; ?> (<?= (int)$cntAll; ?>)
            </a>
            <a href="<?= htmlspecialchars($buildLogsUrl('error'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-log-tab <?= $filterType === 'error' ? 'is-active-err' : ''; ?>">
              <i class="fa fa-exclamation-circle text-danger" style="<?= $filterType === 'error' ? 'color:#fff !important;' : ''; ?>"></i> <?= $isBn ? 'Auth Fail / সমস্যা' : 'Auth Failed / Errors'; ?> (<?= (int)$cntError; ?>)
            </a>
            <a href="<?= htmlspecialchars($buildLogsUrl('connected'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-log-tab <?= $filterType === 'connected' ? 'is-active' : ''; ?>">
              <i class="fa fa-check-circle text-success" style="<?= $filterType === 'connected' ? 'color:#fff !important;' : ''; ?>"></i> <?= $isBn ? 'কানেক্টেড' : 'Connected'; ?> (<?= (int)$cntConnected; ?>)
            </a>
            <a href="<?= htmlspecialchars($buildLogsUrl('disconnected'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-log-tab <?= $filterType === 'disconnected' ? 'is-active' : ''; ?>">
              <i class="fa fa-chain-broken text-warning" style="<?= $filterType === 'disconnected' ? 'color:#fff !important;' : ''; ?>"></i> <?= $isBn ? 'ডিসকানেক্ট' : 'Disconnected'; ?> (<?= (int)$cntDisconnected; ?>)
            </a>
          </div>

          <form method="get" action="./" style="display:inline-flex; align-items:center; gap:5px; margin:0; flex-wrap:wrap;">
            <input type="hidden" name="pppoe" value="logs">
            <input type="hidden" name="type" value="<?= htmlspecialchars($filterType, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="session" value="<?= htmlspecialchars($session, ENT_QUOTES, 'UTF-8'); ?>">

            <select name="user" class="form-control" style="height:28px; padding:2px 6px; font-size:11px; width:auto; max-width:165px;" onchange="this.form.submit()">
              <option value=""><?= $isBn ? 'সব ইউজার' : 'All Users'; ?></option>
              <?php foreach ($userChoicesMap as $uOpt) { ?>
                <option value="<?= htmlspecialchars($uOpt, ENT_QUOTES, 'UTF-8'); ?>" <?= strcasecmp($filterUser, $uOpt) === 0 ? 'selected' : ''; ?>>
                  <?= htmlspecialchars($uOpt); ?>
                </option>
              <?php } ?>
            </select>

            <input type="search" id="filterTable" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?= $isBn ? 'ইউজার, MAC বা লগ খুঁজুন...' : 'Search user, MAC, error...'; ?>" style="height:28px; padding:2px 8px; font-size:11px; border-radius:4px; border:1px solid rgba(148,163,184,0.3); background:rgba(148,163,184,0.12); color:inherit; width:185px;">
            <button type="submit" class="btn bg-primary pd-2p5 radius-3" style="height:28px; font-size:11px; margin:0;"><i class="fa fa-search"></i></button>
            <?php if ($filterUser !== '' || $searchQ !== '') { ?>
              <a href="./?pppoe=logs&type=<?= urlencode($filterType); ?>&session=<?= urlencode($session); ?>" class="btn bg-secondary pd-2p5 radius-3" style="height:28px; font-size:11px; margin:0;" title="<?= $isBn ? 'ফিল্টার মুছুন' : 'Clear filters'; ?>"><i class="fa fa-times"></i></a>
            <?php } ?>
          </form>
        </div>

        <!-- PPPoE Terminal Logs Table -->
        <div class="overflow box-bordered" style="max-height:74vh;">
          <table class="table table-bordered table-hover text-nowrap" id="dataTable" style="font-size:12px; margin-bottom:0;">
            <thead style="background:rgba(255,255,255,0.04);">
              <tr>
                <th style="width:36px;" class="text-center align-middle">#</th>
                <th class="align-middle"><?= $isBn ? 'সময়' : 'Time'; ?></th>
                <th class="align-middle"><?= $isBn ? 'টপিক' : 'Topic'; ?></th>
                <th class="align-middle"><?= $isBn ? 'ইউজার / MAC' : 'Username / MAC'; ?></th>
                <th class="align-middle"><?= $isBn ? 'টার্মিনাল লগ মেসেজ' : 'Terminal Log Message'; ?></th>
                <th class="align-middle"><?= $isBn ? 'সমস্যা ও রাউটার স্ট্যাটাস' : 'Diagnosis & Router Status'; ?></th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($filteredLogs)) { ?>
                <tr>
                  <td colspan="6" class="text-center pd-10" style="opacity:0.78;">
                    <?= $isBn ? 'এই ফিল্টারে কোনো PPPoE টার্মিনাল লগ পাওয়া যায়নি।' : 'No PPPoE terminal logs found for this filter.'; ?>
                  </td>
                </tr>
              <?php } else {
                foreach ($filteredLogs as $idx => $lg) {
                  $msgClass = '';
                  if ($lg['category'] === 'error') $msgClass = 'is-err';
                  elseif ($lg['category'] === 'connected') $msgClass = 'is-ok';
                  elseif ($lg['category'] === 'disconnected') $msgClass = 'is-disc';

                  $topicBadgeClass = 'bg-secondary';
                  if ($lg['category'] === 'error') $topicBadgeClass = 'bg-red';
                  elseif ($lg['category'] === 'connected') $topicBadgeClass = 'bg-green';
                  elseif ($lg['category'] === 'disconnected') $topicBadgeClass = 'bg-yellow';

                  $ms = $lg['matched_secret'];
                  $editHref = ($ms && $canEditPppoeUser) ? ('./?pppoe=user&user=' . rawurlencode($ms['name']) . '&session=' . rawurlencode($session)) : '';
              ?>
                <tr>
                  <td class="text-center align-middle" style="opacity:0.7;"><?= $idx + 1; ?></td>
                  <td class="align-middle" style="font-family:monospace; font-size:11.5px;"><?= htmlspecialchars($lg['time']); ?></td>
                  <td class="align-middle">
                    <span class="badge <?= $topicBadgeClass; ?>" style="font-size:10.5px; font-family:monospace;"><?= htmlspecialchars($lg['topics']); ?></span>
                  </td>
                  <td class="align-middle">
                    <?php if ($lg['username'] !== '') { ?>
                      <?php if ($editHref !== '') { ?>
                        <a href="<?= htmlspecialchars($editHref, ENT_QUOTES, 'UTF-8'); ?>" class="ngw-log-user-link" title="<?= $isBn ? 'ইউজারের তথ্য ও পাসওয়ার্ড চেক/এডিট করুন' : 'Inspect / Edit PPPoE User'; ?>">
                          <i class="fa fa-user"></i> <?= htmlspecialchars($lg['username']); ?>
                        </a>
                      <?php } else { ?>
                        <b><i class="fa fa-user"></i> <?= htmlspecialchars($lg['username']); ?></b>
                      <?php } ?>
                      <?php if (!$ms) { ?>
                        <span class="badge bg-red" style="font-size:9.5px; margin-left:4px;"><?= $isBn ? 'রাউটারে নেই' : 'Missing'; ?></span>
                      <?php } elseif (!empty($ms['is_disabled'])) { ?>
                        <span class="badge bg-yellow" style="font-size:9.5px; margin-left:4px;"><?= $isBn ? 'ডিজেবল' : 'Disabled'; ?></span>
                      <?php } elseif (!empty($ms['is_expired'])) { ?>
                        <span class="badge bg-red" style="font-size:9.5px; margin-left:4px;"><?= $isBn ? 'এক্সপায়ার্ড' : 'Expired'; ?></span>
                      <?php } else { ?>
                        <span class="badge bg-green" style="font-size:9.5px; margin-left:4px;"><?= $isBn ? 'অ্যাক্টিভ' : 'Active'; ?></span>
                      <?php } ?>
                      <?php if ($ms && $ms['customer_name'] !== '') { ?>
                        <div style="font-size:10.5px; opacity:0.8;"><?= htmlspecialchars($ms['customer_name']); ?></div>
                      <?php } ?>
                    <?php } elseif ($ms) { ?>
                      <?php if ($editHref !== '') { ?>
                        <a href="<?= htmlspecialchars($editHref, ENT_QUOTES, 'UTF-8'); ?>" class="ngw-log-user-link">
                          <i class="fa fa-user"></i> <?= htmlspecialchars($ms['name']); ?>
                        </a>
                      <?php } else { ?>
                        <b><?= htmlspecialchars($ms['name']); ?></b>
                      <?php } ?>
                      <span class="badge bg-info" style="font-size:9.5px; margin-left:4px;">MAC Match</span>
                    <?php } else { ?>
                      <span style="opacity:0.65;">-</span>
                    <?php } ?>
                    <?php if ($lg['mac'] !== '') { ?>
                      <div style="font-family:monospace; font-size:10.5px; opacity:0.8;"><i class="fa fa-microchip"></i> <?= htmlspecialchars($lg['mac']); ?></div>
                    <?php } ?>
                  </td>
                  <td class="align-middle">
                    <div class="ngw-log-terminal-msg <?= $msgClass; ?>"><?= htmlspecialchars($lg['message']); ?></div>
                  </td>
                  <td class="align-middle">
                    <span class="badge <?= htmlspecialchars($lg['diag_badge_class'], ENT_QUOTES, 'UTF-8'); ?>" style="font-size:11px;">
                      <?= htmlspecialchars($lg['diag_title']); ?>
                    </span>
                    <?php if ($lg['diag_detail'] !== '') { ?>
                      <div class="ngw-log-diag-note"><?= htmlspecialchars($lg['diag_detail']); ?></div>
                    <?php } ?>
                    <?php if ($ms && !empty($ms['profile'])) { ?>
                      <div style="font-size:10.5px; opacity:0.72; margin-top:2px;">
                        <i class="fa fa-cube"></i> <?= htmlspecialchars($ms['profile']); ?>
                      </div>
                    <?php } ?>
                  </td>
                </tr>
              <?php } } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  var filteredRows = <?= json_encode(array_map(function($r) {
      return array(
          'time' => $r['time'],
          'topics' => $r['topics'],
          'username' => $r['username'],
          'mac' => $r['mac'],
          'ip' => $r['ip'],
          'message' => $r['message'],
          'diagnosis' => $r['diag_title'],
          'detail' => $r['diag_detail'],
      );
  }, $filteredLogs), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;

  // Instant client-side search on top of server filter (works even without hitting Enter)
  var searchEl = document.getElementById('filterTable');
  if (searchEl) {
    searchEl.addEventListener('input', function() {
      var val = (this.value || '').toLowerCase().trim();
      var rows = document.querySelectorAll('#dataTable tbody tr');
      for (var i = 0; i < rows.length; i++) {
        if (rows[i].cells.length <= 1) continue;
        var txt = (rows[i].textContent || '').toLowerCase();
        rows[i].style.display = (val === '' || txt.indexOf(val) !== -1) ? '' : 'none';
      }
    });
  }

  // Optional 10s Auto Refresh (OFF by default to prevent unnecessary server/router load)
  var autoCb = document.getElementById('ngwPppoeLogAutoRefresh');
  var autoTimer = null;
  var storageKey = 'ngw_pppoe_log_autorefresh_<?= preg_replace('/[^a-zA-Z0-9_\-]/', '_', $session); ?>';
  if (autoCb) {
    try {
      if (localStorage.getItem(storageKey) === '1') {
        autoCb.checked = true;
        autoTimer = setTimeout(function() { window.location.reload(); }, 10000);
      }
    } catch (e) {}
    autoCb.addEventListener('change', function() {
      if (autoTimer) { clearTimeout(autoTimer); autoTimer = null; }
      try { localStorage.setItem(storageKey, this.checked ? '1' : '0'); } catch (e) {}
      if (this.checked) {
        autoTimer = setTimeout(function() { window.location.reload(); }, 10000);
      }
    });
  }

  window.ngwExportPppoeLogsCsv = function() {
    var headers = ['Time', 'Topics', 'Username', 'MAC', 'IP', 'TerminalMessage', 'Diagnosis', 'Detail'];
    var csvLines = [headers.join(',')];
    (filteredRows || []).forEach(function(r) {
      var vals = [
        r.time || '', r.topics || '', r.username || '', r.mac || '',
        r.ip || '', r.message || '', r.diagnosis || '', r.detail || ''
      ].map(function(v) {
        return '"' + String(v).replace(/"/g, '""') + '"';
      });
      csvLines.push(vals.join(','));
    });
    var blob = new Blob(['\uFEFF' + csvLines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'pppoe-logs-<?= preg_replace('/[^a-zA-Z0-9_\-]/', '_', $session); ?>-' + (new Date().toISOString().slice(0, 10)) + '.csv';
    document.body.appendChild(link);
    link.click();
    setTimeout(function() { URL.revokeObjectURL(link.href); link.remove(); }, 500);
  };
})();
</script>
