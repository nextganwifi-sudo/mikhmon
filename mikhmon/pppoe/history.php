<?php
/*
 *  NextGan WiFi Solution — PPPoE User & Recharge History
 *  Displays persistent recharge history, user creation dates, status changes,
 *  and full per-user activity timelines (preserved even after user deletion).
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
include_once __DIR__ . '/../include/pppoe_history.php';

if (!hasResellerPermission('view_pppoe_history') && !hasResellerPermission('view_pppoe_users') && !hasResellerPermission('manage_pppoe')) {
    requireResellerPermission('view_pppoe_history', './admin.php?id=sessions');
}

$session = isset($_GET['session']) ? (string)$_GET['session'] : '';
if ($session === '' || !canAccessRouterSession($session)) {
    echo "<script>window.location='./admin.php?id=sessions'</script>";
    return;
}

$isBn = (isset($langid) && $langid === 'bn');
$isRouterConnected = (isset($API) && is_object($API) && !empty($API->connected));

// Fetch live secret names (lightweight check) to accurately mark Active vs Deleted users
$liveSecretNames = array();
if ($isRouterConnected) {
    $rawLiveSecs = $API->comm('/ppp/secret/print');
    if (is_array($rawLiveSecs)) {
        foreach ($rawLiveSecs as $rs) {
            if (is_array($rs) && !empty($rs['name'])) {
                $liveSecretNames[] = (string)$rs['name'];
            }
        }
    }
}

$allEvents = ngwLoadPppoeHistory($session, true);
$userSummaryMap = ngwBuildPppoeUserHistoryMap($allEvents, $liveSecretNames);

// Action counts across all events
$cntAll = count($allEvents);
$cntRecharged = 0;
$cntCreated = 0;
$cntUpdated = 0;
$cntStatus = 0;
$cntDeleted = 0;
$totalDaysRechargedAll = 0;

foreach ($allEvents as $ev) {
    $act = isset($ev['action']) ? $ev['action'] : '';
    if ($act === 'recharged') {
        $cntRecharged++;
        $totalDaysRechargedAll += isset($ev['recharge_days']) ? (int)$ev['recharge_days'] : 0;
    } elseif ($act === 'created') {
        $cntCreated++;
    } elseif ($act === 'updated') {
        $cntUpdated++;
    } elseif ($act === 'enabled' || $act === 'disabled' || $act === 'activated' || $act === 'expired') {
        $cntStatus++;
    } elseif ($act === 'deleted') {
        $cntDeleted++;
    }
}

// Filters
$filterType = isset($_GET['type']) ? strtolower(trim((string)$_GET['type'])) : 'all';
$filterUser = isset($_GET['user']) ? trim((string)$_GET['user']) : '';
$filterFrom = isset($_GET['from']) ? trim((string)$_GET['from']) : '';
$filterTo   = isset($_GET['to']) ? trim((string)$_GET['to']) : '';
$searchQ    = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

$fromTs = ($filterFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterFrom)) ? strtotime($filterFrom . ' 00:00:00') : 0;
$toTs   = ($filterTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterTo)) ? strtotime($filterTo . ' 23:59:59') : 0;

$filteredEvents = array();
foreach ($allEvents as $ev) {
    $act = isset($ev['action']) ? $ev['action'] : '';
    $uName = isset($ev['username']) ? (string)$ev['username'] : '';
    $uKey = strtolower($uName);
    $uSum = isset($userSummaryMap[$uKey]) ? $userSummaryMap[$uKey] : null;
    $evTs = isset($ev['ts']) ? (int)$ev['ts'] : 0;

    if ($filterType === 'recharged' && $act !== 'recharged') continue;
    if ($filterType === 'created' && $act !== 'created') continue;
    if ($filterType === 'updated' && $act !== 'updated') continue;
    if ($filterType === 'status' && !in_array($act, array('enabled', 'disabled', 'activated', 'expired'), true)) continue;
    if ($filterType === 'deleted') {
        $isDelRow = ($act === 'deleted' || ($uSum && !empty($uSum['is_deleted'])));
        if (!$isDelRow) continue;
    }

    if ($filterUser !== '' && strcasecmp($uName, $filterUser) !== 0) continue;
    if ($fromTs > 0 && $evTs < $fromTs) continue;
    if ($toTs > 0 && $evTs > $toTs) continue;

    if ($searchQ !== '') {
        $hay = strtolower(
            $uName . ' ' .
            (isset($ev['customer_name']) ? $ev['customer_name'] : '') . ' ' .
            (isset($ev['phone']) ? $ev['phone'] : '') . ' ' .
            (isset($ev['area']) ? $ev['area'] : '') . ' ' .
            (isset($ev['profile']) ? $ev['profile'] : '') . ' ' .
            (isset($ev['actor']) ? $ev['actor'] : '') . ' ' .
            (isset($ev['note']) ? $ev['note'] : '') . ' ' .
            $act
        );
        if (strpos($hay, strtolower($searchQ)) === false) continue;
    }

    $filteredEvents[] = $ev;
}

// Helper for clean tab URLs
$buildHistUrl = function ($newType) use ($session, $filterUser, $filterFrom, $filterTo, $searchQ) {
    $p = array(
        'pppoe' => 'history',
        'type'  => $newType,
    );
    if ($filterUser !== '') $p['user'] = $filterUser;
    if ($filterFrom !== '') $p['from'] = $filterFrom;
    if ($filterTo !== '')   $p['to']   = $filterTo;
    if ($searchQ !== '')    $p['q']    = $searchQ;
    $p['session'] = $session;
    return './?' . http_build_query($p);
};

// Sort user dropdown alphabetically
$userOptions = array_values($userSummaryMap);
usort($userOptions, function ($a, $b) {
    return strcasecmp($a['username'], $b['username']);
});

function ngwPppoeHistActionBadge($action, $isBn) {
    switch ($action) {
        case 'recharged':
            return '<span class="badge bg-green"><i class="fa fa-bolt"></i> ' . ($isBn ? 'রিচার্জ' : 'Recharged') . '</span>';
        case 'created':
            return '<span class="badge bg-blue"><i class="fa fa-user-plus"></i> ' . ($isBn ? 'তৈরি' : 'Created') . '</span>';
        case 'activated':
            return '<span class="badge bg-info"><i class="fa fa-play-circle"></i> ' . ($isBn ? 'অ্যাক্টিভেটেড' : 'Activated') . '</span>';
        case 'updated':
            return '<span class="badge bg-primary"><i class="fa fa-pencil"></i> ' . ($isBn ? 'আপডেট' : 'Updated') . '</span>';
        case 'enabled':
            return '<span class="badge bg-green"><i class="fa fa-check"></i> ' . ($isBn ? 'চালু (Enabled)' : 'Enabled') . '</span>';
        case 'disabled':
            return '<span class="badge bg-yellow"><i class="fa fa-ban"></i> ' . ($isBn ? 'বন্ধ (Disabled)' : 'Disabled') . '</span>';
        case 'expired':
            return '<span class="badge bg-red"><i class="fa fa-hourglass-end"></i> ' . ($isBn ? 'মেয়াদ শেষ' : 'Expired') . '</span>';
        case 'deleted':
            return '<span class="badge bg-red"><i class="fa fa-trash"></i> ' . ($isBn ? 'ডিলিট' : 'Deleted') . '</span>';
        default:
            return '<span class="badge bg-secondary">' . htmlspecialchars(ucfirst($action)) . '</span>';
    }
}
?>

<style>
.ngw-pppoe-hist-tabs {
  display: flex;
  align-items: center;
  gap: 5px;
  flex-wrap: wrap;
}
.ngw-pppoe-hist-tab {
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
body[data-ngw-theme="light"] .ngw-pppoe-hist-tab {
  background: #f1f5f9;
  border-color: #cbd5e1;
}
.ngw-pppoe-hist-tab.is-active {
  background: #3b82f6 !important;
  border-color: #2563eb !important;
  color: #ffffff !important;
}
.ngw-hist-user-link {
  cursor: pointer;
  color: #38bdf8;
  font-weight: 600;
  text-decoration: none;
  background: none;
  border: 0;
  padding: 0;
  text-align: left;
}
.ngw-hist-user-link:hover {
  text-decoration: underline;
}
body[data-ngw-theme="light"] .ngw-hist-user-link {
  color: #1d4ed8;
}
.ngw-hist-modal-overlay {
  display: none;
  position: fixed;
  inset: 0;
  z-index: 2147483050;
  background: rgba(2, 6, 23, 0.72);
  backdrop-filter: blur(4px);
  align-items: center;
  justify-content: center;
  padding: 14px;
}
.ngw-hist-modal-overlay.is-open {
  display: flex;
}
.ngw-hist-modal-card {
  width: 100%;
  max-width: 680px;
  max-height: 88vh;
  display: flex;
  flex-direction: column;
  border-radius: 12px;
  background: #141c2f;
  color: #f1f5f9;
  border: 1px solid rgba(148, 163, 184, 0.28);
  box-shadow: 0 24px 60px rgba(0, 0, 0, 0.65);
  overflow: hidden;
}
body[data-ngw-theme="light"] .ngw-hist-modal-card {
  background: #ffffff;
  color: #0f172a;
  border-color: #cbd5e1;
}
.ngw-hist-modal-head {
  padding: 12px 16px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  border-bottom: 1px solid rgba(148, 163, 184, 0.2);
}
.ngw-hist-modal-body {
  padding: 14px 16px;
  overflow-y: auto;
  flex: 1;
}
.ngw-hist-summary-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 8px;
  margin-bottom: 14px;
}
.ngw-hist-summary-cell {
  padding: 8px 10px;
  border-radius: 8px;
  background: rgba(148, 163, 184, 0.1);
  border: 1px solid rgba(148, 163, 184, 0.2);
  font-size: 11.5px;
}
body[data-ngw-theme="light"] .ngw-hist-summary-cell {
  background: #f8fafc;
  border-color: #e2e8f0;
}
.ngw-hist-timeline {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.ngw-hist-timeline-item {
  padding: 9px 12px;
  border-radius: 8px;
  border-left: 3px solid #3b82f6;
  background: rgba(148, 163, 184, 0.08);
  font-size: 12px;
}
body[data-ngw-theme="light"] .ngw-hist-timeline-item {
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-left: 3px solid #2563eb;
}
.ngw-hist-timeline-item.is-recharged { border-left-color: #10b981; }
.ngw-hist-timeline-item.is-deleted   { border-left-color: #ef4444; }
.ngw-hist-timeline-item.is-expired   { border-left-color: #ef4444; }
.ngw-hist-timeline-item.is-disabled  { border-left-color: #f59e0b; }
</style>

<div class="row">
  <div class="col-12">
    <div class="card box-bordered">
      <div class="card-header">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
          <h3 style="margin:0;">
            <i class="fa fa-history"></i> <?= $isBn ? 'পিপিপিওই হিস্ট্রি' : 'PPPoE History'; ?>
            <span style="font-size:12px; opacity:0.85; font-weight:normal;">(<?= count($filteredEvents) . ($isBn ? ' টি রেকর্ড' : ' records'); ?>)</span>
            <span style="font-size: 14px">
              &nbsp; | &nbsp; <a href="javascript:void(0)" onclick="ngwExportPppoeHistoryCsv()" title="<?= $isBn ? 'CSV ডাউনলোড' : 'Export CSV'; ?>"><i class="fa fa-download"></i> <?= $isBn ? 'এক্সপোর্ট CSV' : 'Export CSV'; ?></a>
              &nbsp; | &nbsp; <a href="./?pppoe=history&session=<?= urlencode($session); ?>" title="<?= $isBn ? 'রিলোড' : 'Reload'; ?>"><i class="fa fa-refresh"></i> <?= $isBn ? 'রিলোড' : 'Reload'; ?></a>
            </span>
          </h3>
          <div style="font-size:11.5px; opacity:0.85;">
            <i class="fa fa-shield text-success"></i>
            <?= $isBn ? 'ডিলিট হওয়া ইউজারের হিস্ট্রিও স্থায়ীভাবে সংরক্ষিত থাকে' : 'Deleted user history is permanently archived'; ?>
          </div>
        </div>
      </div>

      <div class="card-body">
        <!-- Compact Filter Chips & Filter Toolbar -->
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
          <div class="ngw-pppoe-hist-tabs">
            <a href="<?= htmlspecialchars($buildHistUrl('all'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-hist-tab <?= $filterType === 'all' ? 'is-active' : ''; ?>">
              <?= $isBn ? 'সব' : 'All'; ?> (<?= (int)$cntAll; ?>)
            </a>
            <a href="<?= htmlspecialchars($buildHistUrl('recharged'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-hist-tab <?= $filterType === 'recharged' ? 'is-active' : ''; ?>">
              <i class="fa fa-bolt text-success"></i> <?= $isBn ? 'রিচার্জ' : 'Recharged'; ?> (<?= (int)$cntRecharged; ?>)
            </a>
            <a href="<?= htmlspecialchars($buildHistUrl('created'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-hist-tab <?= $filterType === 'created' ? 'is-active' : ''; ?>">
              <i class="fa fa-user-plus text-info"></i> <?= $isBn ? 'তৈরি' : 'Created'; ?> (<?= (int)$cntCreated; ?>)
            </a>
            <a href="<?= htmlspecialchars($buildHistUrl('updated'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-hist-tab <?= $filterType === 'updated' ? 'is-active' : ''; ?>">
              <i class="fa fa-pencil text-primary"></i> <?= $isBn ? 'আপডেট' : 'Updated'; ?> (<?= (int)$cntUpdated; ?>)
            </a>
            <a href="<?= htmlspecialchars($buildHistUrl('status'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-hist-tab <?= $filterType === 'status' ? 'is-active' : ''; ?>">
              <i class="fa fa-exchange text-warning"></i> <?= $isBn ? 'স্ট্যাটাস' : 'Status'; ?> (<?= (int)$cntStatus; ?>)
            </a>
            <a href="<?= htmlspecialchars($buildHistUrl('deleted'), ENT_QUOTES, 'UTF-8'); ?>" class="ngw-pppoe-hist-tab <?= $filterType === 'deleted' ? 'is-active' : ''; ?>">
              <i class="fa fa-trash text-danger"></i> <?= $isBn ? 'ডিলিট ইউজার' : 'Deleted Users'; ?> (<?= (int)$cntDeleted; ?>)
            </a>
          </div>

          <form method="get" action="./" style="display:inline-flex; align-items:center; gap:5px; margin:0; flex-wrap:wrap;">
            <input type="hidden" name="pppoe" value="history">
            <input type="hidden" name="type" value="<?= htmlspecialchars($filterType, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="session" value="<?= htmlspecialchars($session, ENT_QUOTES, 'UTF-8'); ?>">

            <select name="user" class="form-control" style="height:28px; padding:2px 6px; font-size:11px; width:auto; max-width:165px;" onchange="this.form.submit()">
              <option value=""><?= $isBn ? 'সব ইউজার' : 'All Users'; ?></option>
              <?php foreach ($userOptions as $uo) {
                $delTag = !empty($uo['is_deleted']) ? ($isBn ? ' [ডিলিট]' : ' [Deleted]') : '';
              ?>
                <option value="<?= htmlspecialchars($uo['username'], ENT_QUOTES, 'UTF-8'); ?>" <?= strcasecmp($filterUser, $uo['username']) === 0 ? 'selected' : ''; ?>>
                  <?= htmlspecialchars($uo['username'] . $delTag); ?>
                </option>
              <?php } ?>
            </select>

            <input type="date" name="from" value="<?= htmlspecialchars($filterFrom, ENT_QUOTES, 'UTF-8'); ?>" class="form-control" style="height:28px; padding:2px 6px; font-size:11px; width:120px;" title="<?= $isBn ? 'শুরুর তারিখ' : 'From Date'; ?>">
            <input type="date" name="to" value="<?= htmlspecialchars($filterTo, ENT_QUOTES, 'UTF-8'); ?>" class="form-control" style="height:28px; padding:2px 6px; font-size:11px; width:120px;" title="<?= $isBn ? 'শেষ তারিখ' : 'To Date'; ?>">

            <input type="search" id="filterTable" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?= $isBn ? 'ইউজার, নাম, ফোন খুঁজুন...' : 'Search user, name, phone...'; ?>" style="height:28px; padding:2px 8px; font-size:11px; border-radius:4px; border:1px solid rgba(148,163,184,0.3); background:rgba(148,163,184,0.12); color:inherit; width:150px;">
            <button type="submit" class="btn bg-primary pd-2p5 radius-3" style="height:28px; font-size:11px; margin:0;"><i class="fa fa-search"></i></button>
            <?php if ($filterUser !== '' || $filterFrom !== '' || $filterTo !== '' || $searchQ !== '') { ?>
              <a href="./?pppoe=history&type=<?= urlencode($filterType); ?>&session=<?= urlencode($session); ?>" class="btn bg-secondary pd-2p5 radius-3" style="height:28px; font-size:11px; margin:0;" title="<?= $isBn ? 'ফিল্টার মুছুন' : 'Clear filters'; ?>"><i class="fa fa-times"></i></a>
            <?php } ?>
          </form>
        </div>

        <!-- History Table -->
        <div class="overflow box-bordered" style="max-height:74vh;">
          <table class="table table-bordered table-hover text-nowrap" id="dataTable" style="font-size:12px; margin-bottom:0;">
            <thead style="background:rgba(255,255,255,0.04);">
              <tr>
                <th style="width:36px;" class="text-center align-middle">#</th>
                <th class="align-middle"><?= $isBn ? 'তারিখ ও সময়' : 'Date & Time'; ?></th>
                <th class="align-middle"><?= $isBn ? 'ইউজার / কাস্টমার' : 'User / Customer'; ?></th>
                <th class="align-middle"><?= $isBn ? 'মোবাইল / এরিয়া' : 'Phone / Area'; ?></th>
                <th class="align-middle"><?= $isBn ? 'প্যাকেজ' : 'Package'; ?></th>
                <th class="text-center align-middle"><?= $isBn ? 'অ্যাক্টিভিটি' : 'Activity'; ?></th>
                <th class="align-middle"><?= $isBn ? 'রিচার্জ / মেয়াদ বিবরণ' : 'Recharge / Validity Details'; ?></th>
                <th class="align-middle"><?= $isBn ? 'তৈরির তারিখ' : 'Created Date'; ?></th>
                <th class="align-middle"><?= $isBn ? 'করেছেন' : 'By'; ?></th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($filteredEvents)) { ?>
                <tr>
                  <td colspan="9" class="text-center pd-10" style="opacity:0.75;">
                    <?= $isBn ? 'এই ফিল্টারে কোনো পিপিপিওই হিস্ট্রি পাওয়া যায়নি।' : 'No PPPoE history records found for this filter.'; ?>
                  </td>
                </tr>
              <?php } else {
                foreach ($filteredEvents as $idx => $ev) {
                  $uName = isset($ev['username']) ? (string)$ev['username'] : '-';
                  $uKey = strtolower($uName);
                  $uSum = isset($userSummaryMap[$uKey]) ? $userSummaryMap[$uKey] : null;
                  $isDeletedUser = ($uSum && !empty($uSum['is_deleted']));
                  $custName = !empty($ev['customer_name']) ? (string)$ev['customer_name'] : ($uSum ? $uSum['customer_name'] : $uName);
                  $phone = !empty($ev['phone']) ? (string)$ev['phone'] : ($uSum ? $uSum['phone'] : '');
                  $area = !empty($ev['area']) ? (string)$ev['area'] : ($uSum ? $uSum['area'] : '');
                  $prof = !empty($ev['profile']) ? (string)$ev['profile'] : '-';
                  $act = isset($ev['action']) ? (string)$ev['action'] : 'updated';
                  $timeIso = isset($ev['time_iso']) ? (string)$ev['time_iso'] : '-';
                  $rcDays = isset($ev['recharge_days']) ? (int)$ev['recharge_days'] : 0;
                  $rcMode = isset($ev['recharge_mode']) ? (string)$ev['recharge_mode'] : '';
                  $valTok = isset($ev['validity']) ? (string)$ev['validity'] : '';
                  $prevExp = isset($ev['prev_expiry']) ? (string)$ev['prev_expiry'] : '';
                  $newExp = isset($ev['new_expiry']) ? (string)$ev['new_expiry'] : '';
                  $actor = isset($ev['actor']) && $ev['actor'] !== '' ? (string)$ev['actor'] : 'system';
                  $note = isset($ev['note']) ? (string)$ev['note'] : '';
                  $createdAt = ($uSum && !empty($uSum['created_at'])) ? substr($uSum['created_at'], 0, 16) : '-';

                  $detailHtml = '';
                  if ($act === 'recharged') {
                    if ($rcMode === 'full_cycle') {
                      $detailHtml .= '<b>' . ($isBn ? 'ফুল সাইকেল' : 'Full Cycle') . ' (' . htmlspecialchars($valTok !== '' ? $valTok : ($rcDays . 'd')) . ')</b>';
                    } else {
                      $detailHtml .= '<b>+' . $rcDays . ($isBn ? ' দিন রিচার্জ' : ' Day(s) Recharged') . '</b>';
                    }
                    if ($newExp !== '') {
                      $detailHtml .= '<div style="font-size:11px; opacity:0.8;">' . ($isBn ? 'নতুন মেয়াদ: ' : 'New Expiry: ') . htmlspecialchars(substr($newExp, 0, 16)) . '</div>';
                    }
                  } elseif ($act === 'created') {
                    $detailHtml .= htmlspecialchars($note !== '' ? $note : ($isBn ? 'নতুন ইউজার তৈরি' : 'New user created'));
                    if ($newExp !== '') {
                      $detailHtml .= '<div style="font-size:11px; opacity:0.8;">' . htmlspecialchars($newExp) . '</div>';
                    }
                  } elseif ($act === 'deleted') {
                    $detailHtml .= '<span class="text-danger">' . ($isBn ? 'রাউটার থেকে ডিলিট করা হয়েছে' : 'Removed from router') . '</span>';
                    if ($prevExp !== '') {
                      $detailHtml .= '<div style="font-size:11px; opacity:0.8;">' . ($isBn ? 'সর্বশেষ মেয়াদ: ' : 'Last Expiry: ') . htmlspecialchars(substr($prevExp, 0, 16)) . '</div>';
                    }
                  } else {
                    $detailHtml .= htmlspecialchars($note !== '' ? $note : ucfirst($act));
                    if ($newExp !== '' && $newExp !== $prevExp) {
                      $detailHtml .= '<div style="font-size:11px; opacity:0.8;">' . ($isBn ? 'মেয়াদ: ' : 'Expiry: ') . htmlspecialchars(substr($newExp, 0, 16)) . '</div>';
                    }
                  }
              ?>
                <tr>
                  <td class="text-center align-middle" style="opacity:0.8;"><?= $idx + 1; ?></td>
                  <td class="align-middle" style="font-family:monospace; font-size:11.5px;"><?= htmlspecialchars(substr($timeIso, 0, 16)); ?></td>
                  <td class="align-middle">
                    <button type="button" class="ngw-hist-user-link" onclick="ngwOpenPppoeTimeline(<?= htmlspecialchars(json_encode($uKey), ENT_QUOTES, 'UTF-8'); ?>)" title="<?= $isBn ? 'ইউজারের সম্পূর্ণ হিস্ট্রি দেখুন' : 'View full user history timeline'; ?>">
                      <i class="fa fa-history" style="font-size:11px; opacity:0.8;"></i> <?= htmlspecialchars($custName); ?>
                    </button>
                    <div style="font-size:11px; opacity:0.78; font-family:monospace;">
                      <?= htmlspecialchars($uName); ?>
                      <?php if ($isDeletedUser) { ?>
                        <span class="badge bg-red" style="font-size:9px; margin-left:3px;"><?= $isBn ? 'ডিলিটেড' : 'DELETED'; ?></span>
                      <?php } ?>
                    </div>
                  </td>
                  <td class="align-middle">
                    <?php if ($phone !== '') { ?>
                      <div><i class="fa fa-phone" style="opacity:0.7; font-size:10px;"></i> <?= htmlspecialchars($phone); ?></div>
                    <?php } else { ?>
                      <div style="opacity:0.6;">-</div>
                    <?php } ?>
                    <?php if ($area !== '') { ?>
                      <span class="badge bg-secondary" style="font-size:10px;"><?= htmlspecialchars($area); ?></span>
                    <?php } ?>
                  </td>
                  <td class="align-middle"><b><?= htmlspecialchars($prof); ?></b></td>
                  <td class="text-center align-middle"><?= ngwPppoeHistActionBadge($act, $isBn); ?></td>
                  <td class="align-middle"><?= $detailHtml; ?></td>
                  <td class="align-middle" style="font-family:monospace; font-size:11px; opacity:0.85;"><?= htmlspecialchars($createdAt); ?></td>
                  <td class="align-middle">
                    <span class="badge bg-secondary" style="font-size:10.5px;"><i class="fa fa-user"></i> <?= htmlspecialchars($actor); ?></span>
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

<!-- User Full Activity Timeline Modal (Body-Portaled) -->
<div id="ngwPppoeTimelineModal" class="ngw-hist-modal-overlay" onclick="if(event.target===this) ngwClosePppoeTimeline()">
  <div class="ngw-hist-modal-card">
    <div class="ngw-hist-modal-head">
      <h4 style="margin:0; font-size:14px; font-weight:700;">
        <i class="fa fa-history text-info"></i>
        <span id="ngwTlTitle"><?= $isBn ? 'ইউজার অ্যাক্টিভিটি হিস্ট্রি' : 'User Activity Timeline'; ?></span>
      </h4>
      <button type="button" class="btn btn-sm bg-secondary" style="margin:0; padding:3px 9px;" onclick="ngwClosePppoeTimeline()"><i class="fa fa-times"></i></button>
    </div>
    <div class="ngw-hist-modal-body" id="ngwTlBody"></div>
  </div>
</div>

<script>
(function(){
  var isBn = <?= $isBn ? 'true' : 'false'; ?>;
  var userHistoryMap = <?= json_encode($userSummaryMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
  var filteredRows = <?= json_encode($filteredEvents, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function ensurePortal() {
    var modal = document.getElementById('ngwPppoeTimelineModal');
    if (modal && modal.parentNode !== document.body) {
      document.body.appendChild(modal);
    }
    return modal;
  }

  function actionLabel(act) {
    var map = isBn ? {
      recharged: 'রিচার্জ', created: 'ইউজার তৈরি', activated: 'প্রথম লগইন অ্যাক্টিভ',
      updated: 'আপডেট', enabled: 'চালু (Enabled)', disabled: 'বন্ধ (Disabled)',
      expired: 'মেয়াদ উত্তীর্ণ', deleted: 'ইউজার ডিলিট'
    } : {
      recharged: 'Recharged', created: 'User Created', activated: 'First Login Activated',
      updated: 'Updated', enabled: 'Enabled', disabled: 'Disabled',
      expired: 'Expired', deleted: 'User Deleted'
    };
    return map[act] || act;
  }

  window.ngwOpenPppoeTimeline = function(uKey) {
    var modal = ensurePortal();
    var data = userHistoryMap[uKey];
    if (!modal || !data) return;

    var titleEl = document.getElementById('ngwTlTitle');
    var bodyEl = document.getElementById('ngwTlBody');
    var statusBadge = data.is_deleted
      ? '<span class="badge bg-red" style="margin-left:6px;">' + (isBn ? 'ডিলিটেড (হিস্ট্রি সংরক্ষিত)' : 'DELETED (Archived)') + '</span>'
      : '<span class="badge bg-green" style="margin-left:6px;">' + (isBn ? 'রাউটারে আছে' : 'Active on Router') + '</span>';

    titleEl.innerHTML = esc(data.customer_name || data.username) + ' <small style="opacity:0.75;">(' + esc(data.username) + ')</small>' + statusBadge;

    var html = '<div class="ngw-hist-summary-grid">';
    html += '<div class="ngw-hist-summary-cell"><div style="opacity:0.7;">' + (isBn ? 'তৈরির তারিখ' : 'Created At') + '</div><b>' + esc(data.created_at || '-') + '</b></div>';
    html += '<div class="ngw-hist-summary-cell"><div style="opacity:0.7;">' + (isBn ? 'মোট রিচার্জ' : 'Total Recharges') + '</div><b>' + esc(data.recharge_count || 0) + (isBn ? ' বার (' : 'x (') + esc(data.total_recharged_days || 0) + (isBn ? ' দিন)' : ' days)') + '</b></div>';
    html += '<div class="ngw-hist-summary-cell"><div style="opacity:0.7;">' + (isBn ? 'সর্বশেষ প্যাকেজ' : 'Last Package') + '</div><b>' + esc(data.profile || '-') + '</b></div>';
    html += '<div class="ngw-hist-summary-cell"><div style="opacity:0.7;">' + (isBn ? 'ফোন / এরিয়া' : 'Phone / Area') + '</div><b>' + esc((data.phone || '-') + (data.area ? ' • ' + data.area : '')) + '</b></div>';
    if (data.is_deleted && data.deleted_at) {
      html += '<div class="ngw-hist-summary-cell"><div style="opacity:0.7;">' + (isBn ? 'ডিলিট তারিখ' : 'Deleted At') + '</div><b class="text-danger">' + esc(data.deleted_at) + '</b></div>';
    }
    html += '</div>';

    html += '<div style="font-weight:700; font-size:12px; margin-bottom:8px; opacity:0.85;">' + (isBn ? 'সম্পূর্ণ অ্যাক্টিভিটি টাইমলাইন' : 'Full Chronological Activity') + ' (' + (data.events ? data.events.length : 0) + ')</div>';
    html += '<div class="ngw-hist-timeline">';
    (data.events || []).forEach(function(ev) {
      var act = ev.action || 'updated';
      html += '<div class="ngw-hist-timeline-item is-' + esc(act) + '">';
      html += '<div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:3px;">';
      html += '<b>' + esc(actionLabel(act)) + (ev.recharge_days > 0 ? (' (+' + esc(ev.recharge_days) + (isBn ? ' দিন)' : ' days)')) : '') + '</b>';
      html += '<span style="font-family:monospace; font-size:11px; opacity:0.8;">' + esc(ev.time_iso || '') + ' • ' + esc(ev.actor || 'system') + '</span>';
      html += '</div>';
      if (ev.note) {
        html += '<div style="opacity:0.9;">' + esc(ev.note) + '</div>';
      }
      if (ev.prev_expiry || ev.new_expiry) {
        html += '<div style="font-size:11px; opacity:0.78; margin-top:2px;">'
          + (ev.prev_expiry ? ((isBn ? 'পূর্বের মেয়াদ: ' : 'Prev Expiry: ') + esc(ev.prev_expiry)) : '')
          + (ev.prev_expiry && ev.new_expiry ? ' &rarr; ' : '')
          + (ev.new_expiry ? ((isBn ? 'নতুন মেয়াদ: ' : 'New Expiry: ') + esc(ev.new_expiry)) : '')
          + '</div>';
      }
      html += '</div>';
    });
    html += '</div>';

    bodyEl.innerHTML = html;
    modal.classList.add('is-open');
  };

  window.ngwClosePppoeTimeline = function() {
    var modal = document.getElementById('ngwPppoeTimelineModal');
    if (modal) modal.classList.remove('is-open');
  };

  window.ngwExportPppoeHistoryCsv = function() {
    var headers = ['DateTime', 'Username', 'CustomerName', 'Phone', 'Area', 'Package', 'Action', 'RechargeMode', 'RechargeDays', 'Validity', 'PrevExpiry', 'NewExpiry', 'Actor', 'Note'];
    var csvLines = [headers.join(',')];
    (filteredRows || []).forEach(function(ev) {
      var vals = [
        ev.time_iso || '', ev.username || '', ev.customer_name || '', ev.phone || '',
        ev.area || '', ev.profile || '', ev.action || '', ev.recharge_mode || '',
        ev.recharge_days || 0, ev.validity || '', ev.prev_expiry || '', ev.new_expiry || '',
        ev.actor || '', ev.note || ''
      ].map(function(v) {
        var s = String(v).replace(/"/g, '""');
        return '"' + s + '"';
      });
      csvLines.push(vals.join(','));
    });
    var blob = new Blob(['\uFEFF' + csvLines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'pppoe-history-<?= preg_replace('/[^a-zA-Z0-9_\-]/', '_', $session); ?>-' + (new Date().toISOString().slice(0, 10)) + '.csv';
    document.body.appendChild(link);
    link.click();
    setTimeout(function() { URL.revokeObjectURL(link.href); link.remove(); }, 500);
  };

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') window.ngwClosePppoeTimeline();
  });
})();
</script>
