<?php
/*
 *  NextGan WiFi Solution — PPPoE Users / Secrets Management
 *  Features:
 *  - Compact filter chips only (All, Active, Offline, Expired, Disabled) — no oversized summary boxes
 *  - Leftmost 3-dot Action column with Details, Recharge (Manual Days or Full Cycle), Edit, Enable/Disable, Delete
 *  - Profile-based first-login activation & automatic MAC Lock sync
 *  - Body-portaled menus & modals styled for Dark/Light and all 4 UIs (Classic, Modern, Compact, Aurora)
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
include_once __DIR__ . '/../lib/formatbytesbites.php';

if (!hasResellerPermission('view_pppoe_users') && !hasResellerPermission('manage_pppoe')) {
    requireResellerPermission('view_pppoe_users', './admin.php?id=sessions');
}

$session = isset($_GET['session']) ? (string)$_GET['session'] : '';
if ($session === '' || !canAccessRouterSession($session)) {
    echo "<script>window.location='./admin.php?id=sessions'</script>";
    return;
}

$isBn = (isset($langid) && $langid === 'bn');
$canAddUser = hasResellerPermission('add_pppoe_user');
$canEditUser = hasResellerPermission('edit_pppoe_user');
$canToggleUser = hasResellerPermission('enable_disable_pppoe_user');
$canDeleteUser = hasResellerPermission('delete_pppoe_user');
$canRechargeUser = ($canEditUser || $canToggleUser);
$canAddArea = ($canEditUser || $canAddUser);
$canDeleteArea = ($canEditUser || $canDeleteUser);
$canManageAreas = ($canAddArea || $canDeleteArea);
$pppoeCsrfToken = function_exists('ngwCsrfToken') ? ngwCsrfToken('ngw_csrf_token') : '';

$isRouterConnected = (isset($API) && is_object($API) && !empty($API->connected));
$routerOfflineNotice = '';
if (!$isRouterConnected) {
    $routerOfflineNotice = $isBn
        ? "রাউটার <b>" . htmlspecialchars($session) . "</b> অফলাইন অথবা API পোর্ট ৮৭২৮ এ পৌঁছানো যাচ্ছে না।"
        : "Router <b>" . htmlspecialchars($session) . "</b> is offline or unreachable via API port 8728.";
} else {
    @ngwDeployPppoeMonitorScript($API, $session);
}

$actionMsg = '';
$actionErr = '';
if (isset($_GET['msg']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $gMsg = trim((string)$_GET['msg']);
    if ($gMsg === 'created')  $actionMsg = $isBn ? 'নতুন পিপিওই ইউজার সফলভাবে তৈরি হয়েছে।' : 'New PPPoE user created successfully.';
    elseif ($gMsg === 'updated')  $actionMsg = $isBn ? 'পিপিওই ইউজার সফলভাবে আপডেট হয়েছে।' : 'PPPoE user updated successfully.';
    elseif ($gMsg === 'enabled')  $actionMsg = $isBn ? 'পিপিওই ইউজার সক্রিয় (Enabled) করা হয়েছে।' : 'PPPoE user enabled successfully.';
    elseif ($gMsg === 'disabled') $actionMsg = $isBn ? 'পিপিওই ইউজার নিষ্ক্রিয় (Disabled) করা হয়েছে।' : 'PPPoE user disabled successfully.';
    elseif ($gMsg === 'deleted')  $actionMsg = $isBn ? 'পিপিওই ইউজার মুছে ফেলা হয়েছে (হিস্ট্রি সংরক্ষিত আছে)।' : 'PPPoE user deleted successfully (history archived).';
}

// Process POST Actions: Toggle, Delete, Recharge, Add Area, Delete Area
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
    $postAction = isset($_POST['pppoe_action']) ? trim((string)$_POST['pppoe_action']) : '';
    $targetId   = isset($_POST['secret_id']) ? trim((string)$_POST['secret_id']) : '';
    $targetName = isset($_POST['secret_name']) ? trim((string)$_POST['secret_name']) : '';

    if (!function_exists('ngwValidateCsrf') || !ngwValidateCsrf($postedCsrf, 'ngw_csrf_token')) {
        $actionErr = $isBn ? 'সিকিউরিটি টোকেনের মেয়াদ শেষ বা অবৈধ। পেজটি রিলোড করে আবার চেষ্টা করুন।' : 'Security token expired or invalid. Reload the page and try again.';
    } elseif ($postAction === 'add_area') {
        if (!$canAddArea) {
            $actionErr = $isBn ? 'এরিয়া যোগ করার অনুমতি নেই।' : 'Permission denied to add areas.';
        } else {
            $areaName = isset($_POST['area_name']) ? trim((string)$_POST['area_name']) : '';
            if ($areaName !== '') {
                ngwAddPppoeArea($session, $areaName);
                $actionMsg = $isBn
                    ? "এরিয়া <b>" . htmlspecialchars($areaName) . "</b> সফলভাবে যোগ করা হয়েছে।"
                    : "Area <b>" . htmlspecialchars($areaName) . "</b> added successfully.";
            }
        }
    } elseif ($postAction === 'delete_area') {
        if (!$canDeleteArea) {
            $actionErr = $isBn ? 'এরিয়া মুছে ফেলার অনুমতি নেই।' : 'Permission denied to delete areas.';
        } else {
            $areaName = isset($_POST['area_name']) ? trim((string)$_POST['area_name']) : '';
            if ($areaName !== '') {
                ngwDeletePppoeArea($session, $areaName);
                $actionMsg = $isBn
                    ? "এরিয়া <b>" . htmlspecialchars($areaName) . "</b> মুছে ফেলা হয়েছে।"
                    : "Area <b>" . htmlspecialchars($areaName) . "</b> deleted successfully.";
            }
        }
    } elseif ($isRouterConnected) {
        if ($postAction === 'toggle' && $targetId !== '') {
            requireResellerPermission('enable_disable_pppoe_user', './?pppoe=users&session=' . urlencode($session));
            $toState = (isset($_POST['to_state']) && $_POST['to_state'] === 'yes') ? 'yes' : 'no';
            $secSnapToggle = $API->comm('/ppp/secret/print', array('?.id' => $targetId));
            $snapRowT = (is_array($secSnapToggle) && !empty($secSnapToggle)) ? $secSnapToggle[0] : array();
            $parsedSnapT = ngwParsePppoeComment(isset($snapRowT['comment']) ? $snapRowT['comment'] : '');
            $uNameT = !empty($snapRowT['name']) ? (string)$snapRowT['name'] : $targetName;
            $uProfT = !empty($snapRowT['profile']) ? (string)$snapRowT['profile'] : 'default';

            $API->comm('/ppp/secret/set', array(
                '.id' => $targetId,
                'disabled' => $toState,
            ));
            if ($toState === 'yes') {
                $liveActs = $API->comm('/ppp/active/print', array('?name' => $uNameT));
                if (is_array($liveActs)) {
                    foreach ($liveActs as $la) {
                        if (!empty($la['.id'])) {
                            $API->comm('/ppp/active/remove', array('.id' => $la['.id']));
                        }
                    }
                }
            }
            $actionMsg = $isBn
                ? "ইউজার <b>" . htmlspecialchars($uNameT) . "</b> সফলভাবে " . ($toState === 'yes' ? 'নিষ্ক্রিয় (Disabled)' : 'সক্রিয় (Enabled)') . " করা হয়েছে।"
                : "User <b>" . htmlspecialchars($uNameT) . "</b> has been " . ($toState === 'yes' ? 'disabled' : 'enabled') . ".";
            if (function_exists('ngwRecordActivity')) {
                ngwRecordActivity('pppoe_status_changed', array(
                    'target' => $uNameT,
                    'status' => $toState === 'yes' ? 'Disabled' : 'Enabled',
                    'router' => $session,
                ));
            }
            if (function_exists('ngwRecordPppoeHistory')) {
                ngwRecordPppoeHistory($session, array(
                    'action'        => ($toState === 'yes') ? 'disabled' : 'enabled',
                    'username'      => $uNameT,
                    'customer_name' => $parsedSnapT['customer_name'] !== '' ? $parsedSnapT['customer_name'] : $uNameT,
                    'phone'         => $parsedSnapT['phone'],
                    'area'          => $parsedSnapT['area'],
                    'profile'       => $uProfT,
                    'validity'      => $parsedSnapT['validity'],
                    'prev_expiry'   => $parsedSnapT['expiry_iso'],
                    'new_expiry'    => $parsedSnapT['expiry_iso'],
                    'note'          => ($toState === 'yes') ? 'User manually disabled' : 'User manually enabled',
                ));
            }
        } elseif ($postAction === 'recharge' && $targetId !== '') {
            if (!$canRechargeUser) {
                requireResellerPermission('edit_pppoe_user', './?pppoe=users&session=' . urlencode($session));
            }
            $rechargeMode = isset($_POST['recharge_mode']) ? trim((string)$_POST['recharge_mode']) : 'days';
            $secLookup = $API->comm('/ppp/secret/print', array('?.id' => $targetId));
            if (!is_array($secLookup) || empty($secLookup)) {
                $actionErr = $isBn ? 'ইউজার খুঁজে পাওয়া যায়নি।' : 'PPPoE user not found on router.';
            } else {
                $secRow = $secLookup[0];
                $uNameRec = isset($secRow['name']) ? (string)$secRow['name'] : $targetName;
                $uProfRec = isset($secRow['profile']) && $secRow['profile'] !== '' ? (string)$secRow['profile'] : 'default';
                $parsedPrev = ngwParsePppoeComment(isset($secRow['comment']) ? $secRow['comment'] : '');
                $actorInfoRc = function_exists('ngwPppoeCurrentActor') ? ngwPppoeCurrentActor() : array('username' => 'admin', 'role' => 'admin');
                $actor = $actorInfoRc['username'];

                if ($rechargeMode === 'full_cycle') {
                    $rawProfsRc = $API->comm('/ppp/profile/print');
                    $profsRc = ngwMapProfilesByName($rawProfsRc);
                    $pMetaRc = isset($profsRc[$uProfRec]) ? $profsRc[$uProfRec] : array('exp_mode' => '0', 'validity' => '');
                    $cycleVal = ($pMetaRc['exp_mode'] !== '0' && $pMetaRc['validity'] !== '') ? $pMetaRc['validity'] : '';

                    if ($cycleVal === '') {
                        $actionErr = $isBn
                            ? "প্রোফাইল <b>" . htmlspecialchars($uProfRec) . "</b>-এ কোনো মেয়াদ নির্ধারণ করা নেই। অনুগ্রহ করে প্রোফাইলে মেয়াদ সেট করুন অথবা কাস্টম দিন লিখে রিচার্জ করুন।"
                            : "Profile <b>" . htmlspecialchars($uProfRec) . "</b> has no validity configured. Please set validity on the profile or enter custom days.";
                    } else {
                        $newComment = ngwBuildPppoeComment(array(
                            'pending'       => true,
                            'validity'      => $cycleVal,
                            'customer_name' => $parsedPrev['customer_name'],
                            'phone'         => $parsedPrev['phone'],
                            'area'          => $parsedPrev['area'],
                            'actor'         => ($parsedPrev['created_by'] !== '' ? $parsedPrev['created_by'] : $actor),
                            'note'          => $parsedPrev['note'],
                        ));
                        $API->comm('/ppp/secret/set', array(
                            '.id'      => $targetId,
                            'disabled' => 'no',
                            'comment'  => $newComment,
                        ));
                        $actionMsg = $isBn
                            ? "ইউজার <b>" . htmlspecialchars($uNameRec) . "</b> ফুল সাইকেল (<b>" . htmlspecialchars($cycleVal) . "</b>) রিচার্জ সম্পন্ন হয়েছে। ইউজার অ্যাক্টিভ/কানেক্ট হওয়ার পর মেয়াদ শুরু হবে।"
                            : "User <b>" . htmlspecialchars($uNameRec) . "</b> recharged for Full Cycle (<b>" . htmlspecialchars($cycleVal) . "</b>). Validity will start upon connection.";
                        if (function_exists('ngwRecordActivity')) {
                            ngwRecordActivity('pppoe_recharged_full_cycle', array(
                                'router' => $session,
                                'target' => $uNameRec,
                                'profile' => $uProfRec,
                                'validity' => $cycleVal,
                            ));
                        }
                        if (function_exists('ngwRecordPppoeHistory')) {
                            ngwRecordPppoeHistory($session, array(
                                'action'        => 'recharged',
                                'username'      => $uNameRec,
                                'customer_name' => $parsedPrev['customer_name'] !== '' ? $parsedPrev['customer_name'] : $uNameRec,
                                'phone'         => $parsedPrev['phone'],
                                'area'          => $parsedPrev['area'],
                                'profile'       => $uProfRec,
                                'recharge_mode' => 'full_cycle',
                                'recharge_days' => ngwPppoeValidityToDays($cycleVal),
                                'validity'      => $cycleVal,
                                'prev_expiry'   => $parsedPrev['expiry_iso'],
                                'new_expiry'    => 'Pending (' . $cycleVal . ')',
                                'note'          => 'Full cycle recharge (' . $cycleVal . ')',
                            ));
                        }
                    }
                } else {
                    $rcDays = isset($_POST['recharge_days']) ? (int)trim((string)$_POST['recharge_days']) : 0;
                    if ($rcDays <= 0) {
                        $actionErr = $isBn ? 'অনুগ্রহ করে সঠিক দিনের সংখ্যা (১ বা তার বেশি) লিখুন।' : 'Please enter a valid number of days (1 or more).';
                    } else {
                        $expData = ngwCalculatePppoeExpiry($rcDays . 'd', time());
                        $newComment = ngwBuildPppoeComment(array(
                            'exp_ts'        => $expData['timestamp'],
                            'validity'      => $expData['validity'],
                            'customer_name' => $parsedPrev['customer_name'],
                            'phone'         => $parsedPrev['phone'],
                            'area'          => $parsedPrev['area'],
                            'actor'         => ($parsedPrev['created_by'] !== '' ? $parsedPrev['created_by'] : $actor),
                            'note'          => $parsedPrev['note'],
                        ));
                        $API->comm('/ppp/secret/set', array(
                            '.id'      => $targetId,
                            'disabled' => 'no',
                            'comment'  => $newComment,
                        ));
                        $actionMsg = $isBn
                            ? "ইউজার <b>" . htmlspecialchars($uNameRec) . "</b> সফলভাবে <b>" . $rcDays . " দিন</b> রিচার্জ ও সক্রিয় করা হয়েছে (নতুন মেয়াদ: " . htmlspecialchars($expData['iso']) . ")।"
                            : "User <b>" . htmlspecialchars($uNameRec) . "</b> recharged for <b>" . $rcDays . " day(s)</b> and activated until " . htmlspecialchars($expData['iso']) . ".";
                        if (function_exists('ngwRecordActivity')) {
                            ngwRecordActivity('pppoe_recharged_days', array(
                                'router' => $session,
                                'target' => $uNameRec,
                                'days'   => $rcDays,
                                'expiry' => $expData['iso'],
                            ));
                        }
                        if (function_exists('ngwRecordPppoeHistory')) {
                            ngwRecordPppoeHistory($session, array(
                                'action'        => 'recharged',
                                'username'      => $uNameRec,
                                'customer_name' => $parsedPrev['customer_name'] !== '' ? $parsedPrev['customer_name'] : $uNameRec,
                                'phone'         => $parsedPrev['phone'],
                                'area'          => $parsedPrev['area'],
                                'profile'       => $uProfRec,
                                'recharge_mode' => 'manual_days',
                                'recharge_days' => $rcDays,
                                'validity'      => $rcDays . 'd',
                                'prev_expiry'   => $parsedPrev['expiry_iso'],
                                'new_expiry'    => $expData['iso'],
                                'note'          => 'Manual recharge: +' . $rcDays . ' day(s)',
                            ));
                        }
                    }
                }
            }
        } elseif ($postAction === 'delete' && $targetId !== '') {
            requireResellerPermission('delete_pppoe_user', './?pppoe=users&session=' . urlencode($session));
            // Capture full snapshot BEFORE removing so history remains permanently intact
            $secSnapDel = $API->comm('/ppp/secret/print', array('?.id' => $targetId));
            $snapRowD = (is_array($secSnapDel) && !empty($secSnapDel)) ? $secSnapDel[0] : array();
            $parsedSnapD = ngwParsePppoeComment(isset($snapRowD['comment']) ? $snapRowD['comment'] : '');
            $uNameD = !empty($snapRowD['name']) ? (string)$snapRowD['name'] : $targetName;
            $uProfD = !empty($snapRowD['profile']) ? (string)$snapRowD['profile'] : 'default';

            $liveActs = $API->comm('/ppp/active/print', array('?name' => $uNameD));
            if (is_array($liveActs)) {
                foreach ($liveActs as $la) {
                    if (!empty($la['.id'])) {
                        $API->comm('/ppp/active/remove', array('.id' => $la['.id']));
                    }
                }
            }
            $API->comm('/ppp/secret/remove', array('.id' => $targetId));
            $actionMsg = $isBn
                ? "ইউজার <b>" . htmlspecialchars($uNameD) . "</b> সফলভাবে মুছে ফেলা হয়েছে (হিস্ট্রি সংরক্ষিত আছে)।"
                : "User <b>" . htmlspecialchars($uNameD) . "</b> deleted successfully (history archived).";
            if (function_exists('ngwRecordActivity')) {
                ngwRecordActivity('pppoe_user_deleted', array(
                    'target' => $uNameD,
                    'router' => $session,
                ));
            }
            if (function_exists('ngwRecordPppoeHistory')) {
                ngwRecordPppoeHistory($session, array(
                    'action'        => 'deleted',
                    'username'      => $uNameD,
                    'customer_name' => $parsedSnapD['customer_name'] !== '' ? $parsedSnapD['customer_name'] : $uNameD,
                    'phone'         => $parsedSnapD['phone'],
                    'area'          => $parsedSnapD['area'],
                    'profile'       => $uProfD,
                    'validity'      => $parsedSnapD['validity'],
                    'prev_expiry'   => $parsedSnapD['expiry_iso'],
                    'new_expiry'    => '',
                    'note'          => 'User permanently removed from router (history archived)',
                ));
            }
        }
    }
}

// Fetch profiles, secrets, and active sessions, then sync first-login activations, MAC locks & expiry
$rawProfiles = $isRouterConnected ? $API->comm('/ppp/profile/print') : array();
$rawSecrets  = $isRouterConnected ? $API->comm('/ppp/secret/print') : array();
$rawActive   = $isRouterConnected ? $API->comm('/ppp/active/print') : array();

if ($isRouterConnected) {
    @ngwSyncPppoeLifecycle($API, $rawSecrets, $rawActive, $rawProfiles, $session);
}

$profilesByName = ngwMapProfilesByName($rawProfiles);
$activeUserMap = array();
if (is_array($rawActive)) {
    foreach ($rawActive as $act) {
        if (!is_array($act) || empty($act['name'])) continue;
        $svc = isset($act['service']) ? strtolower((string)$act['service']) : '';
        if ($svc !== '' && $svc !== 'pppoe') continue;
        $activeUserMap[(string)$act['name']] = $act;
    }
}

$availableAreas = ngwGetPppoeAreas($session);

$secrets = array();
$profileList = array();
$countTotal = 0;
$countActive = 0;
$countOnline = 0;
$countOffline = 0;
$countExpired = 0;
$countDisabled = 0;

$filterStatus  = isset($_GET['status']) ? trim((string)$_GET['status']) : 'all';
$filterProfile = isset($_GET['profile']) ? trim((string)$_GET['profile']) : '';
$filterArea    = isset($_GET['area']) ? trim((string)$_GET['area']) : '';
$searchQuery   = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

$nowTs = time();

if (is_array($rawSecrets)) {
    foreach ($rawSecrets as $s) {
        if (!is_array($s)) continue;
        $service = isset($s['service']) ? strtolower((string)$s['service']) : 'any';
        if ($service !== 'pppoe' && $service !== 'any') {
            continue;
        }
        $countTotal++;

        $uName = isset($s['name']) ? (string)$s['name'] : '';
        $prof = isset($s['profile']) && $s['profile'] !== '' ? (string)$s['profile'] : 'default';
        if (!in_array($prof, $profileList, true)) {
            $profileList[] = $prof;
        }

        $cls = ngwClassifyPppoeSecret($s, $activeUserMap, $profilesByName, $nowTs);
        $status = $cls['status'];
        $isOnline = $cls['is_online'];
        $isOffline = $cls['is_offline'];
        $parsedExp = $cls['parsed_exp'];

        if ($isOnline) $countOnline++;
        if ($status === 'expired') {
            $countExpired++;
        } elseif ($status === 'disabled') {
            $countDisabled++;
        } else {
            $countActive++;
            if ($isOffline) {
                $countOffline++;
            }
        }

        if ($filterStatus === 'active' && $status !== 'active') continue;
        if ($filterStatus === 'offline' && ($status !== 'active' || !$isOffline)) continue;
        if ($filterStatus === 'expired' && $status !== 'expired') continue;
        if ($filterStatus === 'disabled' && $status !== 'disabled') continue;
        if ($filterProfile !== '' && $prof !== $filterProfile) continue;
        if ($filterArea !== '' && strtolower($parsedExp['area']) !== strtolower($filterArea)) continue;

        if ($searchQuery !== '') {
            $haystack = strtolower(
                $uName . ' ' .
                $parsedExp['customer_name'] . ' ' .
                $parsedExp['phone'] . ' ' .
                $parsedExp['area'] . ' ' .
                $prof . ' ' .
                (isset($s['caller-id']) ? $s['caller-id'] : '') . ' ' .
                (isset($s['remote-address']) ? $s['remote-address'] : '') . ' ' .
                (isset($s['comment']) ? $s['comment'] : '')
            );
            if (strpos($haystack, strtolower($searchQuery)) === false) {
                continue;
            }
        }

        $s['classified'] = $cls;
        $s['status_computed'] = $status;
        $s['is_online'] = $isOnline;
        $s['is_offline'] = $isOffline;
        $s['parsed_exp'] = $parsedExp;
        $s['active_row'] = $isOnline ? $activeUserMap[$uName] : null;
        $secrets[] = $s;
    }
}

$countTotalOffline = $countTotal - $countOnline;
sort($profileList);
?>

<style>
.ngw-pppoe-tabs {
  display: flex;
  align-items: center;
  gap: 5px;
  flex-wrap: wrap;
}
.ngw-pppoe-tab {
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
  transition: background 0.14s ease, border-color 0.14s ease;
}
body[data-ngw-theme="light"] .ngw-pppoe-tab {
  background: #f1f5f9;
  border-color: rgba(15, 23, 42, 0.14);
}
.ngw-pppoe-tab.is-active {
  background: #1f6feb !important;
  border-color: #388bfd !important;
  color: #ffffff !important;
}
.ngw-pppoe-cust-name {
  font-weight: 700;
  color: #38bdf8;
  font-size: 13px;
}
body[data-ngw-theme="light"] .ngw-pppoe-cust-name {
  color: #0284c7;
}
.ngw-pppoe-phone {
  font-family: monospace;
  font-size: 12px;
}

/* Body-portaled Modals (Details, Recharge, Area) */
.ngw-pppoe-modal-backdrop {
  display: none;
  position: fixed;
  z-index: 10060;
  inset: 0;
  background: rgba(2, 6, 23, 0.72);
  backdrop-filter: blur(4px);
  align-items: center;
  justify-content: center;
  padding: 14px;
  box-sizing: border-box;
  --pm-bg: #0f172a;
  --pm-hdr: #0b1220;
  --pm-card: #162033;
  --pm-bd: rgba(148, 163, 184, 0.22);
  --pm-fg: #f8fafc;
  --pm-muted: #94a3b8;
}
body[data-ngw-theme="light"] .ngw-pppoe-modal-backdrop {
  background: rgba(15, 23, 42, 0.45);
  --pm-bg: #ffffff;
  --pm-hdr: #f8fafc;
  --pm-card: #f1f5f9;
  --pm-bd: rgba(15, 23, 42, 0.14);
  --pm-fg: #0f172a;
  --pm-muted: #64748b;
}
.ngw-pppoe-modal-box {
  width: 100%;
  max-width: 520px;
  background: var(--pm-bg);
  color: var(--pm-fg);
  border: 1px solid var(--pm-bd);
  border-radius: 12px;
  box-shadow: 0 20px 44px rgba(0, 0, 0, 0.45);
  overflow: hidden;
}
.ngw-pppoe-modal-hdr {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  background: var(--pm-hdr);
  padding: 12px 16px;
  border-bottom: 1px solid var(--pm-bd);
}
.ngw-pppoe-modal-hdr h3 {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
  color: var(--pm-fg);
  display: flex;
  align-items: center;
  gap: 8px;
}
.ngw-pppoe-modal-close {
  background: transparent;
  border: 1px solid var(--pm-bd);
  color: var(--pm-muted);
  width: 32px;
  height: 32px;
  border-radius: 8px;
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.ngw-pppoe-modal-body {
  padding: 16px;
  max-height: 82vh;
  overflow-y: auto;
}
.ngw-rc-summary {
  background: var(--pm-card);
  border: 1px solid var(--pm-bd);
  border-radius: 9px;
  padding: 10px 12px;
  margin-bottom: 14px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 8px;
  font-size: 12px;
}
.ngw-rc-section {
  background: var(--pm-card);
  border: 1px solid var(--pm-bd);
  border-radius: 9px;
  padding: 12px;
  margin-bottom: 12px;
}
.ngw-rc-section-title {
  font-size: 12.5px;
  font-weight: 700;
  margin-bottom: 8px;
  display: flex;
  align-items: center;
  gap: 6px;
}
.ngw-rc-input-row {
  display: flex;
  gap: 8px;
  align-items: center;
  flex-wrap: wrap;
}
.ngw-rc-input-row input[type="number"] {
  flex: 1 1 160px;
  height: 36px;
  padding: 6px 10px;
  border-radius: 7px;
  border: 1px solid var(--pm-bd);
  background: var(--pm-bg);
  color: var(--pm-fg);
  font-size: 13px;
}
.ngw-rc-btn-days {
  height: 36px;
  padding: 0 14px;
  border-radius: 7px;
  border: none;
  background: #2563eb;
  color: #fff;
  font-size: 12.5px;
  font-weight: 700;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.ngw-rc-btn-cycle {
  width: 100%;
  height: 40px;
  padding: 0 14px;
  border-radius: 8px;
  border: none;
  background: #10b981;
  color: #fff;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
}
.ngw-rc-btn-cycle:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
@media (max-width: 767px) {
  .ngw-hide-sm {
    display: none !important;
  }
}
</style>

<div class="row">
  <div class="col-12">
    <div class="card box-bordered">
      <div class="card-header">
        <h3>
          <i class="fa fa-sitemap"></i> <?= $isBn ? 'পিপিপিওই ইউজার' : 'PPPoE Users'; ?>
          <span style="font-size: 14px">
            <?php if ($canAddUser) { ?>
            &nbsp; | &nbsp; <a href="./?pppoe=add-user&session=<?= urlencode($session); ?>" title="Add PPPoE User"><i class="fa fa-user-plus"></i> <?= $isBn ? 'ইউজার যুক্ত করুন' : 'Add User'; ?></a>
            <?php } ?>
            <?php if ($canManageAreas) { ?>
            &nbsp; | &nbsp; <a href="javascript:void(0)" onclick="openAreaModal()" title="Manage Areas"><i class="fa fa-map-marker"></i> <?= $isBn ? 'অ্যাড এরিয়া' : 'Add Area'; ?></a>
            <?php } ?>
            &nbsp; | &nbsp; <a href="./?pppoe=users&session=<?= urlencode($session); ?>" title="Refresh"><i class="fa fa-refresh"></i> <?= $isBn ? 'রিলোড' : 'Reload'; ?></a>
          </span>
          <small id="loader" style="display: none;"><i><i class='fa fa-circle-o-notch fa-spin'></i> Processing... </i></small>
        </h3>
      </div>

      <div class="card-body">
        <?php if ($routerOfflineNotice !== '') { ?>
          <div class="bg-danger pd-5 radius-3 mr-b-10 text-white"><i class="fa fa-plug"></i> <?= $routerOfflineNotice; ?> &mdash; <?= $isBn ? 'দয়া করে রাউটার আইপি/পোর্ট চেক করুন অথবা ভিপিএন দিয়ে সংযুক্ত হোন।' : 'Please check router IP/Port or connect via VPN.'; ?></div>
        <?php } ?>
        <?php if ($actionMsg !== '') { ?>
          <div class="bg-green pd-5 radius-3 mr-b-10 text-white"><i class="fa fa-check-circle"></i> <?= $actionMsg; ?></div>
        <?php } ?>
        <?php if ($actionErr !== '') { ?>
          <div class="bg-danger pd-5 radius-3 mr-b-10 text-white"><i class="fa fa-exclamation-triangle"></i> <?= $actionErr; ?></div>
        <?php } ?>

        <?php
          $ngwPppoeTabUrl = function ($targetStatus) use ($session, $filterProfile, $filterArea, $searchQuery) {
            $params = array(
              'pppoe'   => 'users',
              'status'  => $targetStatus,
            );
            if ($filterProfile !== '') $params['profile'] = $filterProfile;
            if ($filterArea !== '')    $params['area']    = $filterArea;
            if ($searchQuery !== '')   $params['q']       = $searchQuery;
            $params['session'] = $session;
            return './?' . http_build_query($params);
          };
        ?>
        <!-- Compact Filter Chips & Toolbar -->
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
          <div class="ngw-pppoe-tabs">
            <a href="<?= htmlspecialchars($ngwPppoeTabUrl('all'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-tab <?= $filterStatus === 'all' ? 'is-active' : ''; ?>">
              <?= $isBn ? 'সব' : 'All'; ?> (<?= (int)$countTotal; ?>)
            </a>
            <a href="<?= htmlspecialchars($ngwPppoeTabUrl('active'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-tab <?= $filterStatus === 'active' ? 'is-active' : ''; ?>">
              <i class="fa fa-check-circle text-success"></i> <?= $isBn ? 'অ্যাক্টিভ' : 'Active'; ?> (<?= (int)$countActive; ?>)
            </a>
            <a href="<?= htmlspecialchars($ngwPppoeTabUrl('offline'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-tab <?= $filterStatus === 'offline' ? 'is-active' : ''; ?>">
              <i class="fa fa-power-off text-warning"></i> <?= $isBn ? 'অফলাইন' : 'Offline'; ?> (<?= (int)$countOffline; ?>)
            </a>
            <a href="<?= htmlspecialchars($ngwPppoeTabUrl('expired'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-tab <?= $filterStatus === 'expired' ? 'is-active' : ''; ?>">
              <i class="fa fa-hourglass-end text-danger"></i> <?= $isBn ? 'মেয়াদোত্তীর্ণ' : 'Expired'; ?> (<?= (int)$countExpired; ?>)
            </a>
            <a href="<?= htmlspecialchars($ngwPppoeTabUrl('disabled'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-tab <?= $filterStatus === 'disabled' ? 'is-active' : ''; ?>">
              <i class="fa fa-ban text-warning"></i> <?= $isBn ? 'নিষ্ক্রিয়' : 'Disabled'; ?> (<?= (int)$countDisabled; ?>)
            </a>
          </div>
          <form method="get" action="./" style="display:inline-flex; align-items:center; gap:5px; margin:0; flex-wrap:wrap;">
            <input type="hidden" name="pppoe" value="users">
            <input type="hidden" name="session" value="<?= htmlspecialchars($session, ENT_QUOTES); ?>">
            <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus, ENT_QUOTES); ?>">

            <?php if (!empty($availableAreas)) { ?>
              <select name="area" class="form-control" style="height:28px; padding:2px 6px; font-size:11px; width:auto;" onchange="this.form.submit()">
                <option value=""><?= $isBn ? 'সব এরিয়া' : 'All Areas'; ?></option>
                <?php foreach ($availableAreas as $ar) { ?>
                  <option value="<?= htmlspecialchars($ar); ?>" <?= strtolower($filterArea) === strtolower($ar) ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($ar); ?>
                  </option>
                <?php } ?>
              </select>
            <?php } ?>

            <?php if (!empty($profileList)) { ?>
              <select name="profile" class="form-control" style="height:28px; padding:2px 6px; font-size:11px; width:auto;" onchange="this.form.submit()">
                <option value=""><?= $isBn ? 'সব প্রোফাইল' : 'All Profiles'; ?></option>
                <?php foreach ($profileList as $pl) { ?>
                  <option value="<?= htmlspecialchars($pl); ?>" <?= $filterProfile === $pl ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($pl); ?>
                  </option>
                <?php } ?>
              </select>
            <?php } ?>

            <input type="search" id="filterTable" name="q" value="<?= htmlspecialchars($searchQuery); ?>" placeholder="<?= $isBn ? 'ইউজার, নাম, ফোন খুঁজুন...' : 'Search user, name, phone...'; ?>" style="height:28px; padding:2px 8px; font-size:11px; border-radius:4px; border:1px solid rgba(148,163,184,0.3); background:rgba(148,163,184,0.12); color:inherit; width:150px;">
            <button type="submit" class="btn bg-primary pd-2p5 radius-3" style="height:28px; font-size:11px; margin:0;"><i class="fa fa-search"></i></button>
            <?php if ($searchQuery !== '' || $filterProfile !== '' || $filterArea !== '') { ?>
              <a href="./?pppoe=users&session=<?= urlencode($session); ?>&status=<?= urlencode($filterStatus); ?>" class="btn bg-secondary pd-2p5 radius-3" style="height:28px; font-size:11px; margin:0;"><i class="fa fa-times"></i></a>
            <?php } ?>
          </form>
        </div>

        <!-- PPPoE Users Table (Leftmost Action Column) -->
        <div class="overflow box-bordered" style="max-height:74vh;">
          <table class="table table-bordered table-hover text-nowrap" id="dataTable" style="font-size:12px; margin-bottom:0;">
            <thead style="background:rgba(255,255,255,0.04);">
              <tr>
                <th style="width:1%; text-align:center;" class="align-middle"><?= $isBn ? 'অ্যাকশন' : 'Action'; ?></th>
                <th style="width:34px;" class="text-center align-middle">#</th>
                <th class="align-middle"><?= $isBn ? 'কাস্টমার নাম' : 'Customer Name'; ?></th>
                <th class="align-middle"><?= $isBn ? 'মোবাইল নাম্বার' : 'Mobile Number'; ?></th>
                <th class="align-middle"><?= $isBn ? 'এরিয়া' : 'Area'; ?></th>
                <th class="align-middle"><?= $isBn ? 'প্রোফাইল' : 'Profile'; ?></th>
                <th class="ngw-hide-sm align-middle"><?= $isBn ? 'ম্যাক (MAC)' : 'MAC Address'; ?></th>
                <th class="align-middle"><?= $isBn ? 'ভ্যালিডিটি' : 'Validity / Expiry'; ?></th>
                <th style="width:75px;" class="text-center align-middle"><?= $isBn ? 'স্ট্যাটাস' : 'Status'; ?></th>
              </tr>
            </thead>
            <tbody>
            <?php if (empty($secrets)) { ?>
              <tr><td colspan="9" class="text-center pd-10"><?= $isBn ? 'কোনো পিপিপিওই ইউজার পাওয়া যায়নি।' : 'No PPPoE users found matching the selected filter.'; ?></td></tr>
            <?php } else {
              foreach ($secrets as $idx => $s) {
                $uName = isset($s['name']) ? (string)$s['name'] : '';
                $pass = isset($s['password']) ? (string)$s['password'] : '';
                $prof = isset($s['profile']) && $s['profile'] !== '' ? (string)$s['profile'] : 'default';
                $callerId = isset($s['caller-id']) && $s['caller-id'] !== '' ? (string)$s['caller-id'] : '-';
                $remoteIp = isset($s['remote-address']) && $s['remote-address'] !== '' ? (string)$s['remote-address'] : (isset($s['active_row']['address']) ? (string)$s['active_row']['address'] : '-');
                $localIp = isset($s['local-address']) && $s['local-address'] !== '' ? (string)$s['local-address'] : '-';
                $cls = $s['classified'];
                $status = $cls['status'];
                $isDisabled = $cls['is_disabled'];
                $isPending = $cls['is_pending'];
                $sId = isset($s['.id']) ? (string)$s['.id'] : '';
                $pExp = $s['parsed_exp'];
                $pMeta = $cls['profile_meta'];
                $profileCycleVal = ($pMeta['exp_mode'] !== '0' && $pMeta['validity'] !== '') ? $pMeta['validity'] : '';

                $custName = !empty($pExp['customer_name']) ? $pExp['customer_name'] : $uName;
                $custPhone = !empty($pExp['phone']) ? $pExp['phone'] : '-';
                $custArea = !empty($pExp['area']) ? $pExp['area'] : '-';

                $expLabel = "<span class='badge bg-secondary'>" . ($isBn ? 'আনলিমিটেড' : 'Unlimited') . "</span>";
                $expDetailsText = $isBn ? 'মেয়াদহীন / আনলিমিটেড' : 'Unlimited / None';
                if ($pExp['has_expiry']) {
                    $diffSec = $pExp['expiry_timestamp'] - $nowTs;
                    $expDetailsText = $pExp['expiry_iso'];
                    if ($diffSec <= 0) {
                        $expLabel = "<span class='badge bg-red'><b>" . ($isBn ? 'মেয়াদোত্তীর্ণ' : 'Expired') . "</b> (" . htmlspecialchars(substr($pExp['expiry_iso'], 0, 10)) . ")</span>";
                    } elseif ($diffSec < 86400) {
                        $hrs = max(1, (int)floor($diffSec / 3600));
                        $expLabel = "<span class='badge bg-yellow'>" . $hrs . ($isBn ? ' ঘণ্টা বাকি' : 'h remaining') . "</span>";
                    } else {
                        $days = (int)floor($diffSec / 86400);
                        $expLabel = "<span class='badge bg-green'>" . $days . "d (" . htmlspecialchars(substr($pExp['expiry_iso'], 0, 10)) . ")</span>";
                    }
                } elseif ($isPending) {
                    $pendingValTxt = ($cls['effective_validity'] !== '') ? $cls['effective_validity'] : '-';
                    $expLabel = "<span class='badge bg-blue'>" . ($isBn ? 'অপেক্ষমাণ' : 'Pending') . " (" . htmlspecialchars($pendingValTxt) . ")</span>";
                    $expDetailsText = ($isBn ? 'প্রথম কানেকশনে শুরু হবে: ' : 'Starts on first login: ') . $pendingValTxt;
                } elseif (!empty($pExp['validity'])) {
                    $expLabel = "<span class='badge bg-secondary'>" . htmlspecialchars($pExp['validity']) . "</span>";
                    $expDetailsText = $pExp['validity'];
                }

                $detailsPayload = array(
                    'id'            => $sId,
                    'customer_name' => $custName,
                    'username'      => $uName,
                    'password'      => $pass,
                    'phone'         => $custPhone,
                    'area'          => $custArea,
                    'profile'       => $prof,
                    'profile_cycle' => $profileCycleVal,
                    'caller_id'     => $callerId,
                    'ip_address'    => $remoteIp,
                    'local_address' => $localIp,
                    'expiry'        => $expDetailsText,
                    'status'        => ucfirst($status),
                    'is_disabled'   => $isDisabled,
                    'created_by'    => !empty($pExp['created_by']) ? $pExp['created_by'] : '-',
                    'note'          => !empty($pExp['note']) ? $pExp['note'] : '-'
                );
                $jsonDetails = htmlspecialchars(json_encode($detailsPayload), ENT_QUOTES, 'UTF-8');
                $editUrl = './?pppoe=user&user=' . rawurlencode($uName) . '&session=' . rawurlencode($session);
                $dotsClass = 'ngw-dots-btn ngw-gl-raw' . ($isDisabled ? ' is-disabled-user' : '');
            ?>
              <tr>
                <!-- 1. Leftmost Action (3-Dot Menu) -->
                <td class="align-middle text-center" style="white-space:nowrap; width:1%;">
                  <button type="button" class="<?= $dotsClass; ?>"
                    onclick="ngwTogglePppoeUserMenu(event, this)"
                    data-sid="<?= htmlspecialchars($sId, ENT_QUOTES, 'UTF-8'); ?>"
                    data-uname="<?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8'); ?>"
                    data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>"
                    data-disabled="<?= $isDisabled ? '1' : '0'; ?>"
                    data-edit-url="<?= htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8'); ?>"
                    data-details="<?= $jsonDetails; ?>"
                    aria-haspopup="true" aria-expanded="false" title="Actions">
                    <i class="fa fa-ellipsis-v"></i>
                  </button>
                </td>
                <td class="align-middle text-center" style="font-weight:600; opacity:0.85;"><?= $idx + 1; ?></td>
                <td class="align-middle">
                  <div class="ngw-pppoe-cust-name">
                    <?= htmlspecialchars($custName); ?>
                  </div>
                  <div style="font-size:11px; opacity:0.75; font-family:monospace;">
                    User: <?= htmlspecialchars($uName); ?>
                    <?php if ($cls['is_online']) { ?>
                      <span class="badge bg-green" style="font-size:9px; margin-left:4px;"><?= $isBn ? 'অনলাইন' : 'ONLINE'; ?></span>
                    <?php } ?>
                  </div>
                </td>
                <td class="align-middle">
                  <?php if ($custPhone !== '-') { ?>
                    <span class="ngw-pppoe-phone">
                      <i class="fa fa-phone" style="opacity:0.7; margin-right:3px;"></i><?= htmlspecialchars($custPhone); ?>
                    </span>
                  <?php } else { ?>
                    <span style="opacity:0.4;">-</span>
                  <?php } ?>
                </td>
                <td class="align-middle">
                  <?php if ($custArea !== '-') { ?>
                    <span class="badge bg-secondary" style="font-size:11px;">
                      <i class="fa fa-map-marker"></i> <?= htmlspecialchars($custArea); ?>
                    </span>
                  <?php } else { ?>
                    <span style="opacity:0.4;">-</span>
                  <?php } ?>
                </td>
                <td class="align-middle">
                  <b><?= htmlspecialchars($prof); ?></b>
                </td>
                <td class="align-middle ngw-hide-sm">
                  <code><?= htmlspecialchars($callerId); ?></code>
                </td>
                <td class="align-middle">
                  <?= $expLabel; ?>
                </td>
                <td class="align-middle text-center">
                  <?php if ($status === 'expired') { ?>
                    <span class="badge bg-red" style="padding:3px 6px; font-weight:700;"><?= $isBn ? 'মেয়াদোত্তীর্ণ' : 'Expired'; ?></span>
                  <?php } elseif ($status === 'disabled') { ?>
                    <span class="badge bg-yellow" style="padding:3px 6px; font-weight:700;"><?= $isBn ? 'নিষ্ক্রিয়' : 'Disabled'; ?></span>
                  <?php } else { ?>
                    <span class="badge bg-green" style="padding:3px 6px; font-weight:700;"><?= $isBn ? 'সক্রিয়' : 'Active'; ?></span>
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

<!-- Body-Portaled Floating Action Menu -->
<div id="ngwPppoeUserFloatingMenu" class="ngw-floating-action-menu" role="menu">
  <button type="button" id="ngwPppoeMenuDetailsBtn" class="ngw-floating-action-item is-info ngw-gl-raw" role="menuitem">
    <i class="fa fa-info-circle"></i><span><?= $isBn ? 'বিস্তারিত (Details)' : 'Details'; ?></span>
  </button>

  <?php if ($canRechargeUser) { ?>
  <button type="button" id="ngwPppoeMenuRechargeBtn" class="ngw-floating-action-item ngw-gl-raw" role="menuitem" style="color:#10b981 !important;">
    <i class="fa fa-bolt"></i><span><?= $isBn ? 'রিচার্জ (Recharge)' : 'Recharge'; ?></span>
  </button>
  <?php } ?>

  <?php if ($canEditUser) { ?>
  <a id="ngwPppoeMenuEditBtn" href="#" class="ngw-floating-action-item ngw-gl-raw" role="menuitem">
    <i class="fa fa-edit"></i><span><?= $isBn ? 'এডিট' : 'Edit User'; ?></span>
  </a>
  <?php } ?>

  <?php if ($canToggleUser) { ?>
  <form id="floatingToggleForm" method="post" action="./?pppoe=users&session=<?= urlencode($session); ?>&status=<?= urlencode($filterStatus); ?>" style="margin:0;">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pppoeCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="pppoe_action" value="toggle">
    <input type="hidden" id="floatingSecretId" name="secret_id" value="">
    <input type="hidden" id="floatingSecretName" name="secret_name" value="">
    <input type="hidden" id="floatingToState" name="to_state" value="yes">
    <button type="submit" id="floatingToggleBtn" class="ngw-floating-action-item is-warning ngw-gl-raw" role="menuitem">
      <i class="fa fa-lock"></i><span><?= $isBn ? 'ডিজেবল করুন' : 'Disable User'; ?></span>
    </button>
  </form>
  <?php } ?>

  <?php if ($canDeleteUser) { ?>
  <form id="floatingDeleteForm" method="post" action="./?pppoe=users&session=<?= urlencode($session); ?>&status=<?= urlencode($filterStatus); ?>" style="margin:0;" onsubmit="return confirm('<?= $isBn ? 'আপনি কি নিশ্চিতভাবে এই পিপিওই ইউজার মুছে ফেলতে চান?' : 'Are you sure you want to permanently delete this PPPoE user?'; ?>');">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pppoeCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="pppoe_action" value="delete">
    <input type="hidden" id="floatingDelId" name="secret_id" value="">
    <input type="hidden" id="floatingDelName" name="secret_name" value="">
    <button type="submit" class="ngw-floating-action-item is-danger ngw-gl-raw" role="menuitem">
      <i class="fa fa-trash"></i><span><?= $isBn ? 'ডিলিট' : 'Delete User'; ?></span>
    </button>
  </form>
  <?php } ?>
</div>

<!-- Recharge Modal (Manual Custom Days OR Full Profile Cycle) -->
<div id="ngwPppoeRechargeModal" class="ngw-pppoe-modal-backdrop">
  <div class="ngw-pppoe-modal-box">
    <div class="ngw-pppoe-modal-hdr">
      <h3>
        <i class="fa fa-bolt" style="color:#10b981;"></i>
        <span><?= $isBn ? 'পিপিপিওই ইউজার রিচার্জ' : 'PPPoE User Recharge'; ?></span>
      </h3>
      <button type="button" class="ngw-pppoe-modal-close ngw-gl-raw" onclick="closeRechargeModal()" title="Close">&times;</button>
    </div>

    <div class="ngw-pppoe-modal-body">
      <div class="ngw-rc-summary">
        <div>
          <div style="font-size:11px; color:var(--pm-muted);"><?= $isBn ? 'ইউজারনেম' : 'Username'; ?></div>
          <b id="rcUsername" style="font-size:14px;">-</b>
        </div>
        <div>
          <div style="font-size:11px; color:var(--pm-muted);"><?= $isBn ? 'প্রোফাইল ও সাইকেল' : 'Profile & Cycle'; ?></div>
          <b id="rcProfileCycle" style="font-size:13px; color:#38bdf8;">-</b>
        </div>
        <div>
          <div style="font-size:11px; color:var(--pm-muted);"><?= $isBn ? 'বর্তমান মেয়াদ' : 'Current Expiry'; ?></div>
          <span id="rcCurExpiry" style="font-size:12px;">-</span>
        </div>
      </div>

      <form id="ngwRechargeForm" method="post" action="./?pppoe=users&session=<?= urlencode($session); ?>&status=<?= urlencode($filterStatus); ?>" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pppoeCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="pppoe_action" value="recharge">
        <input type="hidden" id="rcSecretId" name="secret_id" value="">
        <input type="hidden" id="rcSecretName" name="secret_name" value="">

        <!-- Option 1: Manual Custom Days (Always blank by default) -->
        <div class="ngw-rc-section">
          <div class="ngw-rc-section-title">
            <i class="fa fa-calendar-plus-o text-primary"></i>
            <span><?= $isBn ? 'কাস্টম দিন অনুযায়ী রিচার্জ' : 'Recharge by Custom Days'; ?></span>
          </div>
          <div class="ngw-rc-input-row">
            <input type="number" id="ngwRcDaysInput" name="recharge_days" min="1" step="1" value="" placeholder="<?= $isBn ? 'কত দিন? (যেমন: 1, 2, 7...)' : 'Enter days (e.g. 1, 2, 7...)'; ?>">
            <button type="submit" name="recharge_mode" value="days" class="ngw-rc-btn-days ngw-gl-raw" onclick="return validateRechargeDays()">
              <i class="fa fa-check"></i> <?= $isBn ? 'দিন রিচার্জ করুন' : 'Recharge Days'; ?>
            </button>
          </div>
          <small style="display:block; margin-top:6px; font-size:11px; color:var(--pm-muted);">
            <?= $isBn ? 'যত দিন লিখবেন ইউজার সাথে সাথে অত দিনের জন্য রিনিউ ও অ্যাক্টিভ হয়ে যাবে।' : 'Immediately renews and activates the account for the entered number of days.' ?>
          </small>
        </div>

        <!-- Option 2: Full Cycle from Assigned Profile -->
        <div class="ngw-rc-section" style="margin-bottom:0;">
          <div class="ngw-rc-section-title">
            <i class="fa fa-refresh text-success"></i>
            <span><?= $isBn ? 'প্রোফাইল অনুযায়ী ফুল সাইকেল' : 'Profile Full Cycle'; ?></span>
          </div>
          <button type="submit" id="ngwRcFullCycleBtn" name="recharge_mode" value="full_cycle" formnovalidate class="ngw-rc-btn-cycle ngw-gl-raw">
            <i class="fa fa-bolt"></i> <span id="rcFullCycleLabel"><?= $isBn ? 'ফুল সাইকেল (Full Cycle)' : 'Full Cycle'; ?></span>
          </button>
          <small id="rcFullCycleHint" style="display:block; margin-top:6px; font-size:11px; color:var(--pm-muted);">
            <?= $isBn ? 'প্রোফাইলের সম্পূর্ণ মেয়াদ পাবে এবং ইউজার অ্যাক্টিভ/কানেক্ট হওয়ার পর থেকে দিন গণনা শুরু হবে।' : 'Applies the full cycle from the user profile; countdown starts once the user connects.' ?>
          </small>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- User Details Modal -->
<div id="detailsModal" class="ngw-pppoe-modal-backdrop">
  <div class="ngw-pppoe-modal-box" style="max-width:540px;">
    <div class="ngw-pppoe-modal-hdr">
      <h3>
        <i class="fa fa-user-circle text-primary"></i>
        <span><?= $isBn ? 'ইউজার বিস্তারিত তথ্য' : 'PPPoE User Details'; ?></span>
      </h3>
      <button type="button" class="ngw-pppoe-modal-close ngw-gl-raw" onclick="closeDetailsModal()" title="Close">&times;</button>
    </div>

    <div class="ngw-pppoe-modal-body">
      <table class="table table-bordered text-nowrap" style="margin-bottom:0; font-size:12px; width:100%;">
        <tbody>
          <tr>
            <td style="width:38%; font-weight:600;"><?= $isBn ? 'কাস্টমার নাম' : 'Customer Name'; ?></td>
            <td id="dtCustomerName" style="font-weight:700; color:#38bdf8;">-</td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'মোবাইল নাম্বার' : 'Mobile Number'; ?></td>
            <td id="dtPhone" style="font-family:monospace;">-</td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'পিপিপিওই ইউজারনেম' : 'PPPoE Username'; ?></td>
            <td><code id="dtUsername" style="font-size:13px; font-weight:700;">-</code></td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'পাসওয়ার্ড' : 'PPPoE Password'; ?></td>
            <td>
              <div style="display:flex; align-items:center; gap:6px;">
                <code id="dtPassword" style="font-size:13px; font-weight:700;">-</code>
                <button type="button" class="btn btn-xs bg-secondary ngw-gl-raw" style="padding:2px 6px; font-size:10px;" onclick="copyPasswordToClipboard()" title="Copy Password">
                  <i class="fa fa-copy"></i>
                </button>
              </div>
            </td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'এরিয়া / জোন' : 'Area / Zone'; ?></td>
            <td id="dtArea">-</td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'প্রোফাইল' : 'Profile'; ?></td>
            <td id="dtProfile" style="font-weight:700;">-</td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'আইপি অ্যাড্রেস' : 'IP Address'; ?></td>
            <td><code id="dtIpAddress">-</code></td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'লোকাল আইপি (Gateway)' : 'Local Address'; ?></td>
            <td><code id="dtLocalAddress">-</code></td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'ম্যাক / কলার আইডি' : 'MAC / Caller ID'; ?></td>
            <td><code id="dtMacAddress">-</code></td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'মেয়াদ / ভ্যালিডিটি' : 'Validity / Expiry'; ?></td>
            <td id="dtExpiry">-</td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'বর্তমান স্ট্যাটাস' : 'Status'; ?></td>
            <td id="dtStatus">-</td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'তৈরি করেছেন' : 'Created By'; ?></td>
            <td id="dtCreatedBy">-</td>
          </tr>
          <tr>
            <td style="font-weight:600;"><?= $isBn ? 'মন্তব্য / নোট' : 'Note / Comment'; ?></td>
            <td id="dtNote">-</td>
          </tr>
        </tbody>
      </table>

      <div style="margin-top:16px; display:flex; justify-content:space-between; align-items:center;">
        <span id="copyFeedback" style="font-size:11px; color:#10b981; display:none;">
          <i class="fa fa-check"></i> <?= $isBn ? 'পাসওয়ার্ড কপি হয়েছে!' : 'Password copied!'; ?>
        </span>
        <button type="button" class="btn bg-secondary pd-5 radius-3 text-white ngw-gl-raw" onclick="closeDetailsModal()" style="margin-left:auto;">
          <?= $isBn ? 'বন্ধ করুন' : 'Close'; ?>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Add Area Modal -->
<?php if ($canManageAreas) { ?>
<div id="areaModal" class="ngw-pppoe-modal-backdrop">
  <div class="ngw-pppoe-modal-box" style="max-width:480px;">
    <div class="ngw-pppoe-modal-hdr">
      <h3>
        <i class="fa fa-map-marker text-primary"></i> <?= $isBn ? 'এরিয়া ব্যবস্থাপনা' : 'Manage Areas / Zones'; ?>
      </h3>
      <button type="button" class="ngw-pppoe-modal-close ngw-gl-raw" onclick="closeAreaModal()" title="Close">&times;</button>
    </div>

    <div class="ngw-pppoe-modal-body">
      <?php if ($canAddArea) { ?>
      <form method="post" action="./?pppoe=users&session=<?= urlencode($session); ?>" style="margin-bottom:16px;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pppoeCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="pppoe_action" value="add_area">
        <label style="font-weight:600; font-size:12px; display:block; margin-bottom:6px;">
          <?= $isBn ? 'নতুন এরিয়া নাম লিখুন:' : 'Add New Area Name:'; ?>
        </label>
        <div class="input-group" style="display:flex; gap:6px;">
          <input type="text" name="area_name" class="form-control" placeholder="<?= $isBn ? 'যেমন: ধানমন্ডি, মিরপুর-১০, উত্তরা' : 'e.g. Sector-10, Uttara, Dhanmondi'; ?>" required style="flex:1;">
          <button type="submit" class="btn bg-primary pd-5 radius-3 text-white ngw-gl-raw" style="height:34px; margin:0; font-weight:600;">
            <i class="fa fa-plus"></i> <?= $isBn ? 'যুক্ত করুন' : 'Add Area'; ?>
          </button>
        </div>
      </form>
      <?php } ?>

      <label style="font-weight:600; font-size:12px; display:block; margin-bottom:6px;">
        <?= $isBn ? 'বর্তমান এরিয়া লিস্ট:' : 'Current Areas List:'; ?>
      </label>
      <div style="max-height:200px; overflow-y:auto; border:1px solid var(--pm-bd); border-radius:6px; padding:6px; background:var(--pm-card);">
        <?php if (empty($availableAreas)) { ?>
          <div style="font-size:11px; color:var(--pm-muted); text-align:center; padding:10px;"><?= $isBn ? 'এখনো কোনো এরিয়া যোগ করা হয়নি।' : 'No areas defined yet.'; ?></div>
        <?php } else {
          foreach ($availableAreas as $ar) { ?>
            <div style="display:flex; justify-content:space-between; align-items:center; padding:5px 8px; border-bottom:1px solid var(--pm-bd); font-size:12px;">
              <span><i class="fa fa-map-marker text-primary" style="margin-right:6px;"></i> <?= htmlspecialchars($ar); ?></span>
              <?php if ($canDeleteArea) { ?>
              <form method="post" action="./?pppoe=users&session=<?= urlencode($session); ?>" style="margin:0;" onsubmit="return confirm('<?= $isBn ? 'আপনি কি নিশ্চিতভাবে এই এরিয়া মুছে ফেলতে চান?' : 'Are you sure you want to delete this area?'; ?>');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pppoeCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="pppoe_action" value="delete_area">
                <input type="hidden" name="area_name" value="<?= htmlspecialchars($ar, ENT_QUOTES); ?>">
                <button type="submit" class="ngw-gl-raw" style="background:transparent; border:none; color:#ef4444; cursor:pointer; font-size:12px;" title="Delete Area">
                  <i class="fa fa-trash"></i>
                </button>
              </form>
              <?php } ?>
            </div>
        <?php } } ?>
      </div>

      <div style="margin-top:14px; text-align:right;">
        <button type="button" class="btn bg-secondary pd-5 radius-3 text-white ngw-gl-raw" onclick="closeAreaModal()">
          <?= $isBn ? 'বন্ধ করুন' : 'Close'; ?>
        </button>
      </div>
    </div>
  </div>
</div>
<?php } ?>

<script>
(function() {
  var isBn = <?= $isBn ? 'true' : 'false'; ?>;
  var activeBtn = null;
  var activeRowDetails = null;
  var menu = document.getElementById('ngwPppoeUserFloatingMenu');
  var rcModal = document.getElementById('ngwPppoeRechargeModal');
  var dtModal = document.getElementById('detailsModal');
  var arModal = document.getElementById('areaModal');

  [menu, rcModal, dtModal, arModal].forEach(function(el) {
    if (el && el.parentNode !== document.body) {
      document.body.appendChild(el);
    }
  });

  window.ngwClosePppoeUserMenu = function() {
    if (menu) menu.style.display = 'none';
    if (activeBtn) {
      activeBtn.classList.remove('is-open');
      activeBtn.setAttribute('aria-expanded', 'false');
      activeBtn = null;
    }
  };

  window.ngwTogglePppoeUserMenu = function(e, btn) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    if (!menu || !btn) return;
    var wasSame = (menu.style.display === 'block' && activeBtn === btn);
    window.ngwClosePppoeUserMenu();
    if (wasSame) return;

    var userId = btn.getAttribute('data-sid') || '';
    var userName = btn.getAttribute('data-uname') || '';
    var isDisabled = btn.getAttribute('data-disabled') === '1';
    var editUrl = btn.getAttribute('data-edit-url') || '';
    try {
      activeRowDetails = JSON.parse(btn.getAttribute('data-details') || '{}');
    } catch (err) {
      activeRowDetails = { username: userName, id: userId };
    }

    var editEl = document.getElementById('ngwPppoeMenuEditBtn');
    if (editEl && editUrl) editEl.href = editUrl;

    var sId = document.getElementById('floatingSecretId');
    if (sId) sId.value = userId;
    var sName = document.getElementById('floatingSecretName');
    if (sName) sName.value = userName;

    var dId = document.getElementById('floatingDelId');
    if (dId) dId.value = userId;
    var dName = document.getElementById('floatingDelName');
    if (dName) dName.value = userName;

    var toState = document.getElementById('floatingToState');
    var toggleBtn = document.getElementById('floatingToggleBtn');
    if (toState && toggleBtn) {
      if (isDisabled) {
        toState.value = 'no';
        toggleBtn.className = 'ngw-floating-action-item is-info ngw-gl-raw';
        toggleBtn.innerHTML = '<i class="fa fa-unlock"></i><span>' + (isBn ? 'ইনেবল করুন' : 'Enable User') + '</span>';
      } else {
        toState.value = 'yes';
        toggleBtn.className = 'ngw-floating-action-item is-warning ngw-gl-raw';
        toggleBtn.innerHTML = '<i class="fa fa-lock"></i><span>' + (isBn ? 'ডিজেবল করুন' : 'Disable User') + '</span>';
      }
    }

    if (menu.parentNode !== document.body) document.body.appendChild(menu);
    menu.style.visibility = 'hidden';
    menu.style.display = 'block';

    var rect = btn.getBoundingClientRect();
    var menuW = menu.offsetWidth || 168;
    var menuH = menu.offsetHeight || 180;
    var left = rect.left;
    if (left + menuW > window.innerWidth - 8) left = Math.max(8, rect.right - menuW);
    if (left + menuW > window.innerWidth - 8) left = Math.max(8, window.innerWidth - menuW - 8);
    var top = rect.bottom + 4;
    if (top + menuH > window.innerHeight - 8) top = Math.max(8, rect.top - menuH - 4);

    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
    menu.style.visibility = 'visible';
    activeBtn = btn;
    btn.classList.add('is-open');
    btn.setAttribute('aria-expanded', 'true');
  };

  var detailsBtn = document.getElementById('ngwPppoeMenuDetailsBtn');
  if (detailsBtn) {
    detailsBtn.addEventListener('click', function(ev) {
      ev.stopPropagation();
      window.ngwClosePppoeUserMenu();
      window.triggerDetailsModal();
    });
  }

  var rcBtn = document.getElementById('ngwPppoeMenuRechargeBtn');
  if (rcBtn) {
    rcBtn.addEventListener('click', function(ev) {
      ev.stopPropagation();
      window.ngwClosePppoeUserMenu();
      window.openRechargeModal();
    });
  }

  window.triggerDetailsModal = function() {
    if (!activeRowDetails) return;
    document.getElementById('dtCustomerName').innerText = activeRowDetails.customer_name || '-';
    document.getElementById('dtPhone').innerText = activeRowDetails.phone || '-';
    document.getElementById('dtUsername').innerText = activeRowDetails.username || '-';
    document.getElementById('dtPassword').innerText = activeRowDetails.password || '-';
    document.getElementById('dtArea').innerText = activeRowDetails.area || '-';
    document.getElementById('dtProfile').innerText = activeRowDetails.profile || '-';
    document.getElementById('dtMacAddress').innerText = activeRowDetails.caller_id || '-';
    document.getElementById('dtIpAddress').innerText = activeRowDetails.ip_address || '-';
    document.getElementById('dtLocalAddress').innerText = activeRowDetails.local_address || '-';
    document.getElementById('dtExpiry').innerText = activeRowDetails.expiry || '-';
    document.getElementById('dtStatus').innerText = activeRowDetails.status || '-';
    document.getElementById('dtCreatedBy').innerText = activeRowDetails.created_by || '-';
    document.getElementById('dtNote').innerText = activeRowDetails.note || '-';
    if (dtModal) {
      if (dtModal.parentNode !== document.body) document.body.appendChild(dtModal);
      dtModal.style.display = 'flex';
    }
  };

  window.closeDetailsModal = function() {
    if (dtModal) dtModal.style.display = 'none';
    var fb = document.getElementById('copyFeedback');
    if (fb) fb.style.display = 'none';
  };

  window.openRechargeModal = function() {
    if (!activeRowDetails) return;
    document.getElementById('rcSecretId').value = activeRowDetails.id || '';
    document.getElementById('rcSecretName').value = activeRowDetails.username || '';
    document.getElementById('rcUsername').innerText = activeRowDetails.username || '-';
    var profName = activeRowDetails.profile || 'default';
    var cyc = activeRowDetails.profile_cycle || '';
    document.getElementById('rcProfileCycle').innerText = profName + (cyc ? (' (' + cyc + ')') : (isBn ? ' (মেয়াদ নেই)' : ' (No cycle)'));
    document.getElementById('rcCurExpiry').innerText = activeRowDetails.expiry || '-';

    var daysIn = document.getElementById('ngwRcDaysInput');
    if (daysIn) daysIn.value = ''; // Always blank by default

    var fcBtn = document.getElementById('ngwRcFullCycleBtn');
    var fcLbl = document.getElementById('rcFullCycleLabel');
    var fcHint = document.getElementById('rcFullCycleHint');
    if (fcBtn && fcLbl && fcHint) {
      if (cyc) {
        fcBtn.disabled = false;
        fcLbl.innerText = isBn ? ('ফুল সাইকেল (' + cyc + ')') : ('Full Cycle (' + cyc + ')');
        fcHint.innerText = isBn
          ? ('প্রোফাইলের সম্পূর্ণ মেয়াদ (' + cyc + ') পাবে এবং ইউজার অ্যাক্টিভ/কানেক্ট হওয়ার পর থেকে দিন গণনা শুরু হবে।')
          : ('Applies full profile cycle (' + cyc + '); validity starts counting once the user connects.');
      } else {
        fcBtn.disabled = true;
        fcLbl.innerText = isBn ? 'ফুল সাইকেল (প্রোফাইলে মেয়াদ নেই)' : 'Full Cycle (No profile validity)';
        fcHint.innerText = isBn
          ? 'এই প্রোফাইলে কোনো মেয়াদ নির্ধারণ করা নেই। উপরে কাস্টম দিন লিখে রিচার্জ করুন।'
          : 'This profile has no validity set. Enter custom days above to recharge.';
      }
    }

    if (rcModal) {
      if (rcModal.parentNode !== document.body) document.body.appendChild(rcModal);
      rcModal.style.display = 'flex';
      if (daysIn) setTimeout(function() { daysIn.focus(); }, 60);
    }
  };

  window.closeRechargeModal = function() {
    if (rcModal) rcModal.style.display = 'none';
  };

  window.validateRechargeDays = function() {
    var daysIn = document.getElementById('ngwRcDaysInput');
    var val = daysIn ? parseInt(daysIn.value, 10) : 0;
    if (!val || val < 1) {
      alert(isBn ? 'অনুগ্রহ করে কত দিনের জন্য রিচার্জ করবেন তা লিখুন (কমপক্ষে ১ দিন)।' : 'Please enter how many days to recharge (minimum 1 day).');
      if (daysIn) daysIn.focus();
      return false;
    }
    return true;
  };

  window.copyPasswordToClipboard = function() {
    var passText = document.getElementById('dtPassword').innerText;
    if (!passText || passText === '-') return;
    navigator.clipboard.writeText(passText).then(function() {
      var fb = document.getElementById('copyFeedback');
      if (fb) {
        fb.style.display = 'inline-block';
        setTimeout(function() { fb.style.display = 'none'; }, 2500);
      }
    });
  };

  window.openAreaModal = function() {
    if (arModal) {
      if (arModal.parentNode !== document.body) document.body.appendChild(arModal);
      arModal.style.display = 'flex';
    }
  };

  window.closeAreaModal = function() {
    if (arModal) arModal.style.display = 'none';
  };

  document.addEventListener('click', function(e) {
    if (dtModal && e.target === dtModal) window.closeDetailsModal();
    if (arModal && e.target === arModal) window.closeAreaModal();
    if (rcModal && e.target === rcModal) window.closeRechargeModal();
    if (!e.target.closest || (!e.target.closest('#ngwPppoeUserFloatingMenu') && !e.target.closest('.ngw-dots-btn'))) {
      window.ngwClosePppoeUserMenu();
    }
  });
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      window.ngwClosePppoeUserMenu();
      window.closeDetailsModal();
      window.closeAreaModal();
      window.closeRechargeModal();
    }
  });
  window.addEventListener('resize', window.ngwClosePppoeUserMenu);
  window.addEventListener('scroll', window.ngwClosePppoeUserMenu, true);
})();
</script>
