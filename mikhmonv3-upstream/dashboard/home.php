<?php
/*
 *  Copyright (C) 2018 Laksamadi Guko.
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */
if (session_status() !== PHP_SESSION_ACTIVE && !isset($_SESSION)) {
  @session_start();
}
// hide all error
error_reporting(0);
if (!isset($_SESSION["mikhmon"])) {
  header("Location:../admin.php?id=login");
} else {
  $ngwSessionEnc = htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8');


// get MikroTik system clock
  $getclock = $API->comm("/system/clock/print");
  $clock = (is_array($getclock) && isset($getclock[0]) && is_array($getclock[0])) ? $getclock[0] : array();
  $timezone = isset($clock['time-zone-name']) ? trim((string)$clock['time-zone-name']) : '';
  $_SESSION['timezone'] = $timezone;
  if ($timezone !== '') {
    @date_default_timezone_set($timezone);
  }

// get system resource MikroTik
  $getresource = $API->comm("/system/resource/print");
  $resource = $getresource[0];

// get routeboard info
  $getrouterboard = $API->comm("/system/routerboard/print");
  $routerboard = (is_array($getrouterboard) && isset($getrouterboard[0]) && is_array($getrouterboard[0])) ? $getrouterboard[0] : array();

// auto-detect & cache MikroTik hardware model on first login (zero extra RouterOS calls)
  $ngwDashHw = null;
  if (is_file('./include/router_model_helper.php')) {
    include_once('./include/router_model_helper.php');
    $ngwHwModelRaw = isset($routerboard['model']) ? trim((string)$routerboard['model']) : '';
    $ngwHwBoardRaw = isset($resource['board-name']) ? trim((string)$resource['board-name']) : '';
    if (function_exists('ngwSaveRouterHardwareInfo')) {
      ngwSaveRouterHardwareInfo($session, $ngwHwModelRaw, $ngwHwBoardRaw);
    }
    if (function_exists('ngwResolveMikrotikModelAsset')) {
      $ngwDashHw = ngwResolveMikrotikModelAsset($ngwHwModelRaw, $ngwHwBoardRaw);
    }
  }
/*
// move hotspot log to disk *
  $getlogging = $API->comm("/system/logging/print", array("?prefix" => "->", ));
  $logging = $getlogging[0];
  if ($logging['prefix'] == "->") {
  } else {
    $API->comm("/system/logging/add", array("action" => "disk", "prefix" => "->", "topics" => "hotspot,info,debug", ));
  }

// get hotspot log
  $getlog = $API->comm("/log/print", array("?topics" => "hotspot,info,debug", ));
  $log = array_reverse($getlog);
  $THotspotLog = count($getlog);
*/
// get & counting hotspot users in a single API call
  $ngwSessionUpdates = array();
  if ($timezone !== '' && (!isset($_SESSION['timezone']) || $_SESSION['timezone'] !== $timezone)) {
    $ngwSessionUpdates['timezone'] = $timezone;
  }
  if (!empty($clock['date']) && (!isset($_SESSION[$session.'sdate']) || $_SESSION[$session.'sdate'] !== $clock['date'])) {
    $ngwSessionUpdates[$session.'sdate'] = $clock['date'];
  }
  include_once('./include/ros_version.php');
  if (empty($API->is_virtual) && !empty($API->connected) && empty($_SESSION['ngw_ros7_synced'][$session])) {
    if (detectRouterOSMajorVersion($API) === 7) {
      syncOutdatedRos7ProfilesAndComments($API, false);
    }
    $_SESSION['ngw_ros7_synced'][$session] = time();
    $ngwSessionUpdates['ngw_ros7_synced_session'] = $session;
    $ngwSessionUpdates['ngw_ros7_synced_ts'] = $_SESSION['ngw_ros7_synced'][$session];
  }
  if (!empty($ngwSessionUpdates) && session_status() !== PHP_SESSION_ACTIVE) {
    if (@session_start()) {
      if (isset($ngwSessionUpdates['timezone'])) $_SESSION['timezone'] = $ngwSessionUpdates['timezone'];
      if (isset($ngwSessionUpdates[$session.'sdate'])) $_SESSION[$session.'sdate'] = $ngwSessionUpdates[$session.'sdate'];
      if (isset($ngwSessionUpdates['ngw_ros7_synced_session'])) {
        $_SESSION['ngw_ros7_synced'][$ngwSessionUpdates['ngw_ros7_synced_session']] = $ngwSessionUpdates['ngw_ros7_synced_ts'];
      }
      @session_write_close();
    }
  }
  $canViewHotspotDash = hasResellerPermission('manage_hotspot') && (hasResellerPermission('view_active') || hasResellerPermission('view_users') || hasResellerPermission('add_user') || hasResellerPermission('generate_voucher'));
  $countallusers = 0;
  $countusedusers = 0;
  $counthotspotactive = 0;
  $uunit = ($langid === 'bn') ? "টি" : "item";
  $hunit = ($langid === 'bn') ? "টি" : "item";

  if ($canViewHotspotDash && !empty($API->connected)) {
    include_once('./include/voucher_history.php');
    $needsHistSync = function_exists('ngwVoucherHistoryNeedsSync') ? ngwVoucherHistoryNeedsSync($session, 60) : true;
    $userPrintParams = $needsHistSync
      ? array()
      : array('.proplist' => 'name,uptime,bytes-in,bytes-out,comment,mac-address');
    $allhotspotusers = $API->comm("/ip/hotspot/user/print", $userPrintParams);
    $rawUserCount = is_array($allhotspotusers) ? count($allhotspotusers) : 0;
    $hasDefaultTrial = ($rawUserCount > 0 && isset($allhotspotusers[0]['name']) && $allhotspotusers[0]['name'] === 'default-trial');
    $countallusers = $hasDefaultTrial ? ($rawUserCount - 1) : $rawUserCount;
    if ($countallusers < 2) {
      $uunit = ($langid === 'bn') ? "টি" : "item";
    } elseif ($countallusers > 1) {
      $uunit = ($langid === 'bn') ? "টি" : "items";
    }
    $countusedusers = countUsedHotspotVouchers($allhotspotusers);

    // get & counting hotspot active
    $activePrintParams = $needsHistSync
      ? array()
      : array('.proplist' => 'user');
    $counthotspotactiveList = $API->comm("/ip/hotspot/active/print", $activePrintParams);
    $counthotspotactive = is_array($counthotspotactiveList) ? count($counthotspotactiveList) : 0;
    if ($needsHistSync && is_array($allhotspotusers)) {
      ngwSyncVoucherHistorySnapshot($API, $session, $allhotspotusers, is_array($counthotspotactiveList) ? $counthotspotactiveList : null, time(), 60);
    }
    if ($counthotspotactive < 2) {
      $hunit = ($langid === 'bn') ? "টি" : "item";
    } elseif ($counthotspotactive > 1) {
      $hunit = ($langid === 'bn') ? "টি" : "items";
    }
  }

  $canViewPppoeDash = hasResellerPermission('manage_pppoe') && hasResellerPermission('view_pppoe_dashboard');
  $pppoeStats = array('total' => 0, 'active' => 0, 'online' => 0, 'expired' => 0, 'disabled' => 0);
  if ($canViewPppoeDash && !empty($API->connected)) {
    include_once('./include/pppoe_helper.php');
    if (function_exists('ngwGetPppoeDashboardStats')) {
      $pppoeStats = ngwGetPppoeDashboardStats($API, true, $session);
    }
  }

  if ($livereport == "disable") {
    $logh = "457px";
    $lreport = "style='display:none;'";
  } else {
    $logh = "350px";
    $lreport = "style='display:block;'";
  }
/*
// get selling report
    $thisD = date("d");
    $thisM = strtolower(date("M"));
    $thisY = date("Y");

    if (strlen($thisD) == 1) {
      $thisD = "0" . $thisD;
    } else {
      $thisD = $thisD;
    }

    $idhr = $thisM . "/" . $thisD . "/" . $thisY;
    $idbl = $thisM . $thisY;

    $getSRHr = $API->comm("/system/script/print", array(
      "?source" => "$idhr",
    ));
    $TotalRHr = count($getSRHr);
    $getSRBl = $API->comm("/system/script/print", array(
      "?owner" => "$idbl",
    ));
    $TotalRBl = count($getSRBl);

    for ($i = 0; $i < $TotalRHr; $i++) {

      $tHr += explode("-|-", $getSRHr[$i]['name'])[3];

    }
    for ($i = 0; $i < $TotalRBl; $i++) {

      $tBl += explode("-|-", $getSRBl[$i]['name'])[3];
    }
  }*/
}
?>
    
<div id="reloadHome">

    <div id="r_1" class="row">
      <div class="col-4">
        <div class="box bmh-75 box-bordered">
          <div class="box-group">
            <div class="box-group-icon"><i class="fa fa-calendar"></i></div>
              <div class="box-group-area">
                <span ><?= $_system_date_time ?><br>
                    <?php 
                    echo ucfirst($clock['date']) . " " . $clock['time'] . "<br>
                    ".$_uptime." : " . formatDTM($resource['uptime']);
                    $_SESSION[$session.'sdate'] = $clock['date'];
                    ?>
                </span>
              </div>
            </div>
          </div>
        </div>
      <div class="col-4">
        <div class="box bmh-75 box-bordered">
          <div class="box-group">
          <div class="box-group-icon">
            <?php if (is_array($ngwDashHw) && !empty($ngwDashHw['image'])) { ?>
              <span class="ngw-rtr-hw-slot" title="<?= htmlspecialchars($ngwDashHw['label'], ENT_QUOTES, 'UTF-8'); ?>">
                <img class="ngw-rtr-hw-img" src="<?= htmlspecialchars($ngwDashHw['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($ngwDashHw['label'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" decoding="async">
              </span>
            <?php } else { ?>
              <i class="fa fa-info-circle"></i>
            <?php } ?>
          </div>
              <div class="box-group-area">
                <span >
                    <?php
                    echo $_board_name." : " . $resource['board-name'] . "<br/>
                    ".$_model." : " . $routerboard['model'] . "<br/>
                    ".(isset($_router_os) ? $_router_os : "Router OS")." : " . $resource['version'];
                    ?>
                </span>
              </div>
            </div>
          </div>
        </div>
    <div class="col-4">
      <div class="box bmh-75 box-bordered">
        <div class="box-group">
          <div class="box-group-icon"><i class="fa fa-server"></i></div>
              <div class="box-group-area">
                <span >
                    <?php
                    echo $_cpu_load." : " . $resource['cpu-load'] . "%<br/>
                    ".$_free_memory." : " . formatBytes($resource['free-memory'], 2) . "<br/>
                    ".$_free_hdd." : " . formatBytes($resource['free-hdd-space'], 2)
                    ?>
                </span>
                </div>
              </div>
            </div>
          </div> 
      </div>

        <?php $hasRightDashCol = hasResellerPermission('view_report') || hasResellerPermission('view_logs'); ?>
        <div class="row">
          <div class="<?= $hasRightDashCol ? 'col-8' : 'col-12'; ?>">
            <div id="r_2" class="row">
            <?php if (!empty($canViewHotspotDash)) { ?>
            <div class="card">
              <div class="card-header"><h3><i class="fa fa-wifi"></i> <?= isset($_hotspot) ? $_hotspot : 'Hotspot'; ?></h3></div>
                <div class="card-body">
                  <div class="row">
                    <?php if (hasResellerPermission('view_users')) { ?>
                    <div class="col-3 col-box-6">
                      <div class="box bg-green bmh-75">
                        <a onclick="cancelPage()" href="./?hotspot=users&profile=all&session=<?= $ngwSessionEnc; ?>">
                          <div>
                            <h1><i class="fa fa-users"></i>
                              <span style="font-size: 15px;"><?= ($langid === 'bn') ? 'টোটাল ইউজার' : 'Total User'; ?></span>
                            </h1>
                          </div>
                          <div>
                            <b><?= $countallusers; ?></b> <?= $uunit; ?> / <?= ($langid === 'bn') ? 'ব্যবহৃত' : 'Used'; ?>: <b><?= $countusedusers; ?></b>
                          </div>
                        </a>
                      </div>
                    </div>
                    <?php } ?>
                    <?php if (hasResellerPermission('view_active')) { ?>
                    <div class="col-3 col-box-6">
                      <div class="box bg-blue bmh-75">
                        <a onclick="cancelPage()" href="./?hotspot=active&session=<?= $ngwSessionEnc; ?>">
                          <div>
                            <h1><i class="fa fa-laptop"></i>
                              <span style="font-size: 15px;"><?= ($langid === 'bn') ? 'অ্যাক্টিভ ইউজার' : 'Active User'; ?></span>
                            </h1>
                          </div>
                          <div>
                            <b><?= $counthotspotactive; ?></b> <?= $hunit; ?>
                          </div>
                        </a>
                      </div>
                    </div>
                    <?php } ?>
                    <?php if (hasResellerPermission('add_user')) { ?>
                    <div class="col-3 col-box-6">
                      <div class="box bg-yellow bmh-75">
                        <a onclick="cancelPage()" href="./?hotspot-user=add&session=<?= $ngwSessionEnc; ?>">
                          <div>
                            <h1><i class="fa fa-user-plus"></i>
                              <span style="font-size: 15px;"><?= $_add ?></span>
                            </h1>
                          </div>
                          <div style="font-size: 12.5px;">
                            <i class="fa fa-user"></i> <?= ($langid === 'bn') ? 'ইউজার' : 'User'; ?>
                          </div>
                        </a>
                      </div>
                    </div>
                    <?php } ?>
                    <?php if (hasResellerPermission('generate_voucher')) { ?>
                    <div class="col-3 col-box-6">
                      <div class="box bg-red bmh-75">
                        <a onclick="cancelPage()" href="./?hotspot-user=generate&session=<?= $ngwSessionEnc; ?>">
                          <div>
                            <h1><i class="fa fa-user-plus"></i>
                              <span style="font-size: 15px;"><?= $_generate ?></span>
                            </h1>
                          </div>
                          <div style="font-size: 12.5px;">
                            <i class="fa fa-ticket"></i> <?= ($langid === 'bn') ? 'ইউজার / ভাউচার' : 'User / Voucher'; ?>
                          </div>
                        </a>
                      </div>
                    </div>
                    <?php } ?>
              </div>
            </div>
          </div>
          <?php } ?>
          </div>
          <?php if (!empty($canViewPppoeDash)) {
            $pppoeTotalUnit = ($langid === 'bn') ? 'টি' : ($pppoeStats['total'] < 2 ? 'item' : 'items');
            $pppoeActiveUnit = ($langid === 'bn') ? 'টি' : ($pppoeStats['active'] < 2 ? 'item' : 'items');
            $pppoeOnlineUnit = ($langid === 'bn') ? 'টি' : ($pppoeStats['online'] < 2 ? 'item' : 'items');
          ?>
          <div id="r_pppoe" class="row">
            <div class="card">
              <div class="card-header"><h3><i class="fa fa-plug"></i> <?= ($langid === 'bn') ? 'পিপিপিওই (PPPoE)' : 'PPPoE'; ?></h3></div>
              <div class="card-body">
                <div class="row">
                  <div class="col-3 col-box-6">
                    <div class="box bg-green bmh-75">
                      <a onclick="cancelPage()" href="./?pppoe=users&status=all&session=<?= $ngwSessionEnc; ?>">
                        <div>
                          <h1><i class="fa fa-users"></i>
                            <span style="font-size: 15px;"><?= ($langid === 'bn') ? 'টোটাল ইউজার' : 'Total User'; ?></span>
                          </h1>
                        </div>
                        <div>
                          <b><?= (int)$pppoeStats['total']; ?></b> <?= $pppoeTotalUnit; ?>
                        </div>
                      </a>
                    </div>
                  </div>
                  <div class="col-3 col-box-6">
                    <div class="box bg-blue bmh-75">
                      <a onclick="cancelPage()" href="./?pppoe=users&status=active&session=<?= $ngwSessionEnc; ?>">
                        <div>
                          <h1><i class="fa fa-check-circle"></i>
                            <span style="font-size: 15px;"><?= ($langid === 'bn') ? 'অ্যাক্টিভ ইউজার' : 'Active User'; ?></span>
                          </h1>
                        </div>
                        <div>
                          <b><?= (int)$pppoeStats['active']; ?></b> <?= $pppoeActiveUnit; ?>
                        </div>
                      </a>
                    </div>
                  </div>
                  <div class="col-3 col-box-6">
                    <div class="box bg-yellow bmh-75">
                      <a onclick="cancelPage()" href="./?pppoe=active&session=<?= $ngwSessionEnc; ?>">
                        <div>
                          <h1><i class="fa fa-wifi"></i>
                            <span style="font-size: 15px;"><?= ($langid === 'bn') ? 'অনলাইন ইউজার' : 'Online User'; ?></span>
                          </h1>
                        </div>
                        <div>
                          <b><?= (int)$pppoeStats['online']; ?></b> <?= $pppoeOnlineUnit; ?>
                        </div>
                      </a>
                    </div>
                  </div>
                  <div class="col-3 col-box-6">
                    <div class="box bg-red bmh-75">
                      <a onclick="cancelPage()" href="./?pppoe=users&status=expired&session=<?= $ngwSessionEnc; ?>">
                        <div>
                          <h1><i class="fa fa-ban"></i>
                            <span style="font-size: 15px;"><?= ($langid === 'bn') ? 'এক্সপায়ার্ড / ডিজেবল' : 'Expired / Disabled'; ?></span>
                          </h1>
                        </div>
                        <div>
                          <b><?= (int)$pppoeStats['expired']; ?></b> <?= ($langid === 'bn') ? 'এক্সপায়ার্ড' : 'Expired'; ?> / <b><?= (int)$pppoeStats['disabled']; ?></b> <?= ($langid === 'bn') ? 'ডিজেবল' : 'Disabled'; ?>
                        </div>
                      </a>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <?php } ?>
            <?php if (hasResellerPermission('view_traffic')) {
              include_once __DIR__ . '/../traffic/traffic_helper.php';
              $dashTrafficCtx = ngwDetectTrafficContext($API, $session, isset($iface) ? (int)$iface : 1, isset($iphost) ? (string)$iphost : '');
              $getinterface = $dashTrafficCtx['interfaces'];
              $dashIfaceRoles = $dashTrafficCtx['roles'];
              $interface = $dashTrafficCtx['default_iface'];
              $dashCurRole = ($interface !== '' && isset($dashIfaceRoles[$interface])) ? $dashIfaceRoles[$interface] : 'wan';
              $isBnTraffic = (isset($langid) && $langid === 'bn');
            ?>
            <style>
              .ngw-tm-dash{--tm-card-bg:rgba(15,23,42,.34);--tm-card-bd:rgba(148,163,184,.22);--tm-muted:rgba(226,232,240,.72);--tm-track:rgba(148,163,184,.20);--tm-dl:#10b981;--tm-ul:#38bdf8;--tm-btn-bg:rgba(148,163,184,.14);--tm-btn-bd:rgba(148,163,184,.28);}
              body[data-ngw-theme="light"] .ngw-tm-dash,
              body:not([data-ngw-ui="aurora"])[data-ngw-theme="blue"] .ngw-tm-dash,
              body:not([data-ngw-ui="aurora"])[data-ngw-theme="green"] .ngw-tm-dash,
              body:not([data-ngw-ui="aurora"])[data-ngw-theme="pink"] .ngw-tm-dash{--tm-card-bg:#f8fafc;--tm-card-bd:rgba(15,23,42,.12);--tm-muted:#64748b;--tm-track:rgba(15,23,42,.10);--tm-dl:#059669;--tm-ul:#2563eb;--tm-btn-bg:#f1f5f9;--tm-btn-bd:rgba(15,23,42,.14);}
              .ngw-tm-hd{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;width:100%;}
              .ngw-tm-hd-left{display:flex;align-items:center;gap:8px;min-width:0;flex:1 1 auto;}
              .ngw-tm-hd-left h3{margin:0;white-space:nowrap;}
              .ngw-tm-if-sel{max-width:190px;min-width:110px;padding:4px 8px;border-radius:7px;border:1px solid var(--tm-btn-bd);background:var(--tm-btn-bg);color:inherit;font-size:12px;font-weight:600;height:32px;cursor:pointer;}
              .ngw-tm-hd-acts{display:flex;align-items:center;gap:6px;flex-shrink:0;}
              .ngw-tm-ctl-btn{border:1px solid var(--tm-btn-bd);background:var(--tm-btn-bg);color:inherit;border-radius:7px;padding:0 10px;height:32px;font-size:12px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:5px;white-space:nowrap;text-decoration:none !important;transition:opacity .15s ease,transform .15s ease;}
              .ngw-tm-ctl-btn:hover{opacity:.88;}
              .ngw-tm-ctl-btn.is-live{color:var(--tm-dl);}
              .ngw-tm-ctl-btn.is-paused{color:#f59e0b;}
              .ngw-tm-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;}
              .ngw-tm-card{background:var(--tm-card-bg);border:1px solid var(--tm-card-bd);border-radius:10px;padding:13px 15px;min-width:0;display:flex;flex-direction:column;gap:8px;}
              .ngw-tm-card-top{display:flex;align-items:center;justify-content:space-between;gap:6px;}
              .ngw-tm-dir{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:700;letter-spacing:.01em;white-space:nowrap;}
              .ngw-tm-dl .ngw-tm-dir{color:var(--tm-dl);}
              .ngw-tm-ul .ngw-tm-dir{color:var(--tm-ul);}
              .ngw-tm-dir-code{font-size:11px;font-weight:600;color:var(--tm-muted);font-family:'JetBrains Mono',ui-monospace,monospace;}
              .ngw-tm-speed{display:flex;align-items:baseline;gap:5px;font-family:'JetBrains Mono',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-variant-numeric:tabular-nums;line-height:1.1;min-width:0;}
              .ngw-tm-num{font-size:clamp(1.32rem,3.4vw,1.95rem);font-weight:800;letter-spacing:-.02em;}
              .ngw-tm-unit{font-size:clamp(.78rem,1.8vw,.95rem);font-weight:700;color:var(--tm-muted);}
              .ngw-tm-bar{height:4px;border-radius:99px;background:var(--tm-track);overflow:hidden;}
              .ngw-tm-bar-fill{height:100%;width:100%;border-radius:99px;transform-origin:left center;transform:scaleX(0);transition:transform .28s cubic-bezier(.16,1,.3,1);}
              .ngw-tm-dl .ngw-tm-bar-fill{background:var(--tm-dl);}
              .ngw-tm-ul .ngw-tm-bar-fill{background:var(--tm-ul);}
              .ngw-tm-meta{font-size:11.5px;color:var(--tm-muted);font-variant-numeric:tabular-nums;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
              .ngw-tm-foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-top:9px;padding-top:8px;border-top:1px solid var(--tm-card-bd);font-size:11.5px;color:var(--tm-muted);font-variant-numeric:tabular-nums;}
              .ngw-tm-foot-link{color:inherit;text-decoration:none;font-weight:600;cursor:pointer;background:none;border:none;padding:0;font-size:11.5px;}
              .ngw-tm-foot-link:hover{text-decoration:underline;}
              @media (max-width:640px){
                .ngw-tm-if-sel{max-width:140px;height:36px;font-size:12px;}
                .ngw-tm-ctl-btn{height:36px;padding:0 9px;}
                .ngw-tm-grid{gap:8px;}
                .ngw-tm-card{padding:11px 11px;gap:6px;}
                .ngw-tm-dir{font-size:12px;}
                .ngw-tm-meta{font-size:10.5px;}
              }
              @media (max-width:319px){
                .ngw-tm-grid{grid-template-columns:1fr;}
              }
              @media (prefers-reduced-motion:reduce){
                .ngw-tm-bar-fill,.ngw-tm-ctl-btn{transition:none !important;}
              }
            </style>
            <div class="card ngw-tm-dash">
              <div class="card-header">
                <div class="ngw-tm-hd">
                  <div class="ngw-tm-hd-left">
                    <h3><i class="fa fa-tachometer"></i> <?= $_traffic ?></h3>
                    <select id="ngwDashIface" class="ngw-tm-if-sel" aria-label="<?= htmlspecialchars($_interface, ENT_QUOTES, 'UTF-8'); ?>">
                      <?php if (empty($getinterface)) { ?>
                        <option value="">--</option>
                      <?php } else {
                        foreach ($getinterface as $giRow) {
                          if (empty($giRow['name'])) continue;
                          $ifName = (string)$giRow['name'];
                          $ifRole = isset($dashIfaceRoles[$ifName]) ? $dashIfaceRoles[$ifName] : 'lan';
                          $selAttr = ($ifName === $interface) ? ' selected' : '';
                          echo '<option value="' . htmlspecialchars($ifName, ENT_QUOTES, 'UTF-8') . '" data-role="' . htmlspecialchars($ifRole, ENT_QUOTES, 'UTF-8') . '"' . $selAttr . '>' . htmlspecialchars($ifName, ENT_QUOTES, 'UTF-8') . '</option>';
                        }
                      } ?>
                    </select>
                  </div>
                  <div class="ngw-tm-hd-acts">
                    <button type="button" id="ngwDashToggleBtn" class="ngw-tm-ctl-btn is-live" title="<?= $isBnTraffic ? 'লাইভ চালু/বিরতি' : 'Pause / Resume'; ?>">
                      <i class="fa fa-pause" id="ngwDashToggleIcon"></i>
                      <span id="ngwDashToggleTxt"><?= $isBnTraffic ? 'লাইভ' : 'Live'; ?></span>
                    </button>
                    <button type="button" id="ngwDashRefreshBtn" class="ngw-tm-ctl-btn" title="<?= $isBnTraffic ? 'রিফ্রেশ' : 'Refresh Now'; ?>">
                      <i class="fa fa-refresh"></i>
                    </button>
                    <a onclick="cancelPage()" href="./?interface=traffic-monitor&session=<?= urlencode($session); ?>" class="ngw-tm-ctl-btn" title="<?= htmlspecialchars($_traffic_monitor, ENT_QUOTES, 'UTF-8'); ?>">
                      <i class="fa fa-sliders"></i>
                    </a>
                  </div>
                </div>
              </div>

              <div class="card-body">
                <div class="ngw-tm-grid">
                  <div class="ngw-tm-card ngw-tm-dl">
                    <div class="ngw-tm-card-top">
                      <span class="ngw-tm-dir"><i class="fa fa-arrow-down"></i> <?= $isBnTraffic ? 'ডাউনলোড' : 'Download'; ?></span>
                      <span class="ngw-tm-dir-code" id="ngwDashDlCode"><?= $dashCurRole === 'lan' ? 'TX' : 'RX'; ?></span>
                    </div>
                    <div class="ngw-tm-speed">
                      <span class="ngw-tm-num" id="ngwDashDlNum">0</span>
                      <span class="ngw-tm-unit" id="ngwDashDlUnit">bps</span>
                    </div>
                    <div class="ngw-tm-bar"><div class="ngw-tm-bar-fill" id="ngwDashDlBar"></div></div>
                    <div class="ngw-tm-meta" id="ngwDashDlMeta"><?= $isBnTraffic ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps'; ?></div>
                  </div>

                  <div class="ngw-tm-card ngw-tm-ul">
                    <div class="ngw-tm-card-top">
                      <span class="ngw-tm-dir"><i class="fa fa-arrow-up"></i> <?= $isBnTraffic ? 'আপলোড' : 'Upload'; ?></span>
                      <span class="ngw-tm-dir-code" id="ngwDashUlCode"><?= $dashCurRole === 'lan' ? 'RX' : 'TX'; ?></span>
                    </div>
                    <div class="ngw-tm-speed">
                      <span class="ngw-tm-num" id="ngwDashUlNum">0</span>
                      <span class="ngw-tm-unit" id="ngwDashUlUnit">bps</span>
                    </div>
                    <div class="ngw-tm-bar"><div class="ngw-tm-bar-fill" id="ngwDashUlBar"></div></div>
                    <div class="ngw-tm-meta" id="ngwDashUlMeta"><?= $isBnTraffic ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps'; ?></div>
                  </div>
                </div>

                <div class="ngw-tm-foot">
                  <span id="ngwDashSummary"><?= $isBnTraffic ? 'মোট স্পিড: 0 bps' : 'Total Speed: 0 bps'; ?></span>
                  <div style="display:flex;align-items:center;gap:12px;">
                    <span id="ngwDashUpdated">--:--:--</span>
                    <button type="button" id="ngwDashResetPeak" class="ngw-tm-foot-link"><?= $isBnTraffic ? 'পিক রিসেট' : 'Reset Peak'; ?></button>
                  </div>
                </div>
              </div>
            </div>

            <script type="text/javascript">
            (function(){
              var sessiondata = <?= json_encode((string)$session, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
              var dashRoles = <?= json_encode($dashIfaceRoles, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?> || {};
              var IS_BN = <?= $isBnTraffic ? 'true' : 'false'; ?>;
              var ifaceEl = document.getElementById('ngwDashIface');
              var toggleBtn = document.getElementById('ngwDashToggleBtn');
              var toggleIcon = document.getElementById('ngwDashToggleIcon');
              var toggleTxt = document.getElementById('ngwDashToggleTxt');
              var refreshBtn = document.getElementById('ngwDashRefreshBtn');
              var resetBtn = document.getElementById('ngwDashResetPeak');
              var curIface = ifaceEl ? ifaceEl.value : <?= json_encode((string)$interface, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

              var trafficInFlight = false;
              var trafficDead = false;
              var trafficPaused = false;
              var trafficTimer = null;
              var trafficXhr = null;
              var peakDl = 0;
              var peakUl = 0;

              function getDashRole(iface) {
                return (iface && dashRoles[iface] === 'wan') ? 'wan' : 'lan';
              }

              function syncDashDirectionUi() {
                var role = getDashRole(curIface);
                var dlCode = document.getElementById('ngwDashDlCode');
                var ulCode = document.getElementById('ngwDashUlCode');
                if (dlCode) dlCode.textContent = (role === 'lan') ? 'TX' : 'RX';
                if (ulCode) ulCode.textContent = (role === 'lan') ? 'RX' : 'TX';
              }

              function fmtSpeedParts(bits) {
                bits = Math.max(0, Number(bits) || 0);
                var sizes = ['bps', 'kbps', 'Mbps', 'Gbps', 'Tbps'];
                if (bits < 1) return { num: '0', unit: 'bps' };
                var i = Math.min(sizes.length - 1, Math.floor(Math.log(bits) / Math.log(1024)));
                var val = bits / Math.pow(1024, i);
                var str = (i === 0) ? String(Math.round(val)) : (val >= 100 ? val.toFixed(1) : val.toFixed(2));
                return { num: str.replace(/\.0+$/, '').replace(/(\.\d*[1-9])0+$/, '$1'), unit: sizes[i] };
              }
              function fmtSpeed(bits) {
                var p = fmtSpeedParts(bits);
                return p.num + ' ' + p.unit;
              }
              function barRatio(bits, peakBits) {
                bits = Math.max(0, Number(bits) || 0);
                if (bits <= 0) return 0;
                var ceil = Math.max(10000000, peakBits * 1.15);
                var ratio = Math.log10(bits + 1000) / Math.log10(ceil + 1000);
                return Math.max(0.04, Math.min(1, ratio));
              }

              function renderTraffic(rx, tx, rxPps, txPps) {
                var role = getDashRole(curIface);
                var isLanOut = (role === 'lan');
                var dl = isLanOut ? tx : rx;
                var ul = isLanOut ? rx : tx;
                var dlPps = isLanOut ? txPps : rxPps;
                var ulPps = isLanOut ? rxPps : txPps;

                if (dl > peakDl) peakDl = dl;
                if (ul > peakUl) peakUl = ul;

                var dlP = fmtSpeedParts(dl);
                var ulP = fmtSpeedParts(ul);
                document.getElementById('ngwDashDlNum').textContent = dlP.num;
                document.getElementById('ngwDashDlUnit').textContent = dlP.unit;
                document.getElementById('ngwDashUlNum').textContent = ulP.num;
                document.getElementById('ngwDashUlUnit').textContent = ulP.unit;

                syncDashDirectionUi();

                document.getElementById('ngwDashDlBar').style.transform = 'scaleX(' + barRatio(dl, peakDl).toFixed(3) + ')';
                document.getElementById('ngwDashUlBar').style.transform = 'scaleX(' + barRatio(ul, peakUl).toFixed(3) + ')';

                var peakLbl = IS_BN ? 'পিক' : 'Peak';
                document.getElementById('ngwDashDlMeta').textContent = peakLbl + ': ' + fmtSpeed(peakDl) + ' · ' + (dlPps || 0) + ' pps';
                document.getElementById('ngwDashUlMeta').textContent = peakLbl + ': ' + fmtSpeed(peakUl) + ' · ' + (ulPps || 0) + ' pps';

                var totLbl = IS_BN ? 'মোট স্পিড: ' : 'Total Speed: ';
                var roleLabel = (role === 'wan') ? 'WAN' : 'LAN';
                document.getElementById('ngwDashSummary').textContent = roleLabel + ' · ' + totLbl + fmtSpeed(dl + ul);

                var now = new Date();
                var hh = String(now.getHours()).padStart(2, '0');
                var mm = String(now.getMinutes()).padStart(2, '0');
                var ss = String(now.getSeconds()).padStart(2, '0');
                document.getElementById('ngwDashUpdated').textContent = hh + ':' + mm + ':' + ss;
              }

              window.ngwStopDashTraffic = function() {
                trafficDead = true;
                if (trafficTimer) { clearTimeout(trafficTimer); trafficTimer = null; }
                if (trafficXhr && trafficXhr.readyState !== 4) {
                  try { trafficXhr.abort(); } catch (e) {}
                }
              };
              window.addEventListener('beforeunload', window.ngwStopDashTraffic);

              function scheduleDashTraffic(delayMs) {
                if (trafficTimer) { clearTimeout(trafficTimer); trafficTimer = null; }
                if (trafficDead || trafficPaused || document.hidden || !curIface) return;
                trafficTimer = setTimeout(function() { requestDashTraffic(false); }, delayMs);
              }

              function requestDashTraffic(force) {
                if (trafficDead || !curIface || trafficInFlight) return;
                if (!force && (trafficPaused || document.hidden)) return;
                if (trafficTimer) { clearTimeout(trafficTimer); trafficTimer = null; }
                trafficInFlight = true;
                var hadErr = false;
                var doReq = function() {
                  return $.ajax({
                    url: './traffic/traffic.php?session=' + encodeURIComponent(sessiondata) + '&iface=' + encodeURIComponent(curIface),
                    dataType: 'json',
                    timeout: 4500,
                    success: function(midata) {
                      if (trafficDead || !Array.isArray(midata) || midata.length < 2) return;
                      var tx = parseFloat(midata[0] && midata[0].data ? midata[0].data[0] : 0) || 0;
                      var rx = parseFloat(midata[1] && midata[1].data ? midata[1].data[0] : 0) || 0;
                      var txPps = parseInt(midata[0] && midata[0].pps ? midata[0].pps : 0, 10) || 0;
                      var rxPps = parseInt(midata[1] && midata[1].pps ? midata[1].pps : 0, 10) || 0;
                      renderTraffic(rx, tx, rxPps, txPps);
                    },
                    error: function() {
                      hadErr = true;
                    },
                    statusCode: {
                      401: function() { window.ngwStopDashTraffic(); },
                      403: function() { window.ngwStopDashTraffic(); }
                    },
                    complete: function() {
                      trafficInFlight = false;
                      trafficXhr = null;
                      scheduleDashTraffic(hadErr ? 6000 : 3000);
                    }
                  });
                };
                trafficXhr = (typeof window.ngwPaceIgnore === 'function') ? window.ngwPaceIgnore(doReq) : doReq();
              }

              document.addEventListener('visibilitychange', function() {
                if (trafficDead) return;
                if (document.hidden) {
                  if (trafficTimer) { clearTimeout(trafficTimer); trafficTimer = null; }
                } else if (!trafficPaused && curIface && !trafficInFlight) {
                  requestDashTraffic(false);
                }
              });

              if (ifaceEl) {
                ifaceEl.addEventListener('change', function(){
                  curIface = this.value;
                  peakDl = 0; peakUl = 0;
                  syncDashDirectionUi();
                  if (trafficXhr && trafficXhr.readyState !== 4) { try { trafficXhr.abort(); } catch (e) {} trafficInFlight = false; }
                  requestDashTraffic(true);
                });
              }
              if (toggleBtn) {
                toggleBtn.addEventListener('click', function(){
                  trafficPaused = !trafficPaused;
                  toggleBtn.className = 'ngw-tm-ctl-btn ' + (trafficPaused ? 'is-paused' : 'is-live');
                  toggleIcon.className = 'fa ' + (trafficPaused ? 'fa-play' : 'fa-pause');
                  toggleTxt.textContent = trafficPaused ? (IS_BN ? 'বিরতি' : 'Paused') : (IS_BN ? 'লাইভ' : 'Live');
                  if (trafficPaused) {
                    if (trafficTimer) { clearTimeout(trafficTimer); trafficTimer = null; }
                  } else {
                    requestDashTraffic(true);
                  }
                });
              }
              if (refreshBtn) {
                refreshBtn.addEventListener('click', function(){ requestDashTraffic(true); });
              }
              if (resetBtn) {
                resetBtn.addEventListener('click', function(){
                  peakDl = 0; peakUl = 0;
                  requestDashTraffic(true);
                });
              }

              syncDashDirectionUi();
              if (curIface) {
                requestDashTraffic(true);
              }
            })();
            </script>
            <?php } ?>
            </div>  
            <?php if ($hasRightDashCol) { ?>
            <div class="col-4">
            <?php if (hasResellerPermission('view_report')) { ?>
            <div id="r_4" class="row">
              <div <?= $lreport; ?> class="box bmh-75 box-bordered">
                <div class="box-group">
                  <div class="box-group-icon"><i class="fa fa-money"></i></div>
                    <div class="box-group-area">
                      <span >
                        <div id="reloadLreport">
                          <?php 
                          if ($_SESSION[$session.'sdate'] == $_SESSION[$session.'idhr']){
                            echo $_income." <br/>" . "
                          ".$_today." " . $_SESSION[$session.'totalHr'] . "vcr : " . $currency . " " . $_SESSION[$session.'dincome']. "<br/>
                          ".$_this_month." " . $_SESSION[$session.'totalBl'] . "vcr : " . $currency . " " . $_SESSION[$session.'mincome']; 
                          }else{
                            echo "<div id='loader' ><i><span> <i class='fa fa-circle-o-notch fa-spin'></i> ". $_processing." </i></div>";
                          }
                          ?>                       
                        </div>
                    </span>
                </div>
              </div>
            </div>
            </div>
            <?php } ?>
            <?php if (hasResellerPermission('view_logs')) { ?>
            <div id="r_3" class="row">
            <div class="card">
              <div class="card-header">
                <h3><a onclick="cancelPage()" href="./?hotspot=log&session=<?= $ngwSessionEnc; ?>" title="Open Hotspot Log" ><i class="fa fa-align-justify"></i> <?= $_hotspot_log ?></a></h3></div>
                  <div class="card-body">
                    <div style="padding: 5px; height: <?= $logh; ?> ;" class="mr-t-10 overflow">
                      <table class="table table-sm table-bordered table-hover" style="font-size: 12px; td.padding:2px;">
                        <thead>
                          <tr>
                            <th><?= $_time ?></th>
                            <th><?= $_users ?> (IP)</th>
                            <th><?= $_messages ?></th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr>
                            <td colspan="3" class="text-center">
                            <div id="loader" ><i><i class='fa fa-circle-o-notch fa-spin'></i> <?= $_processing ?> </i></div>
                            </td>
                          </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
              </div>
            <?php } ?>
            </div>
            <?php } ?>
</div>
</div>
