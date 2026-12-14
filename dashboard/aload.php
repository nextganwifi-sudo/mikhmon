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
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
session_start();
// hide all error
error_reporting(0);
if (!isset($_SESSION["mikhmon"])) {
  header("Location:../admin.php?id=login");
} else {
// load session MikroTik
  $session = isset($_GET['session']) ? (string)$_GET['session'] : '';
  $load = isset($_GET['load']) ? (string)$_GET['load'] : '';
  include_once('../include/reseller_acl.php');
  if ((function_exists('ngwIsCurrentSessionRevoked') && ngwIsCurrentSessionRevoked()) ||
      (isset($_SESSION['mikhmon_last_activity']) && (time() - (int)$_SESSION['mikhmon_last_activity']) > 300)) {
    $_SESSION = array();
    @session_unset();
    @session_destroy();
    ngwClearSessionCookie();
    exit;
  }
  if (!canAccessRouterSession($session)) {
    exit;
  }

// lang
include('../include/lang.php');
$selected_langid = (isset($langid) && $langid !== '') ? $langid : 'en';
include('../lang/en.php');
$langid = $selected_langid;
if ($langid !== 'en' && is_file('../lang/'.$langid.'.php')) {
  include('../lang/'.$langid.'.php');
}

// load config
  include('../include/config.php');
  if (function_exists('resolveCanonicalRouterSessionKey')) {
    $session = resolveCanonicalRouterSessionKey($session, isset($data) && is_array($data) ? $data : null);
  }
  $ngwSessionEnc = htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8');
  include('../include/readcfg.php');

// routeros api
  session_write_close();
  include_once('../lib/routeros_api.class.php');
  include_once('../lib/formatbytesbites.php');
  $API = new RouterosAPI();
  $API->debug = false;
  $API->timeout = 8;



  if ($load == "sysresource") {
    if (!hasResellerPermission('view_dashboard')) {
      http_response_code(403);
      exit;
    }

    $API->connect($iphost, $userhost, decrypt($passwdhost));

// get MikroTik system clock
    $getclock = $API->comm("/system/clock/print");
    $clock = $getclock[0];
    $timezone = $getclock[0]['time-zone-name'];
    date_default_timezone_set($timezone);

// get system resource MikroTik
    $getresource = $API->comm("/system/resource/print");
    $resource = $getresource[0];

// get routeboard info
    $getrouterboard = $API->comm("/system/routerboard/print");
    $routerboard = $getrouterboard[0];
    $API->disconnect();
    ?>
    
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
                    ?>
                </span>
              </div>
            </div>
          </div>
        </div>
      <div class="col-4">
        <div class="box bmh-75 box-bordered">
          <div class="box-group">
          <div class="box-group-icon"><i class="fa fa-info-circle"></i></div>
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

<?php 
} else if ($load == "hotspot") {
  if (!hasResellerPermission('manage_hotspot') || (!hasResellerPermission('view_active') && !hasResellerPermission('view_users') && !hasResellerPermission('add_user') && !hasResellerPermission('generate_voucher'))) {
    http_response_code(403);
    exit;
  }

  $API->connect($iphost, $userhost, decrypt($passwdhost));
  include_once('../include/ros_version.php');
  include_once('../include/voucher_history.php');
  $needsHistSync = ngwVoucherHistoryNeedsScan($session, 120);
// get & counting hotspot users in a single API call
  if ($needsHistSync) {
    $allhotspotusers = $API->comm("/ip/hotspot/user/print");
  } else {
    $allhotspotusers = $API->comm("/ip/hotspot/user/print", array(
      ".proplist" => "name,comment,disabled",
    ));
  }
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
  if ($needsHistSync) {
    $counthotspotactiveList = $API->comm("/ip/hotspot/active/print");
  } else {
    $counthotspotactiveList = $API->comm("/ip/hotspot/active/print", array(
      ".proplist" => ".id",
    ));
  }
  $counthotspotactive = is_array($counthotspotactiveList) ? count($counthotspotactiveList) : 0;
  if ($needsHistSync && !empty($API->connected) && is_array($allhotspotusers)) {
    $tzSync = ngwSyncRouterTimezone($API);
    ngwSyncVoucherHistorySnapshot($API, $session, $allhotspotusers, is_array($counthotspotactiveList) ? $counthotspotactiveList : null, $tzSync['now_ts'], 120);
  }
  $API->disconnect();
  if ($counthotspotactive < 2) {
    $hunit = ($langid === 'bn') ? "টি" : "item";
  } elseif ($counthotspotactive > 1) {
    $hunit = ($langid === 'bn') ? "টি" : "items";
  }

  ?>
    
            <div id="r_2" class="card">
              <?php if (hasResellerPermission('manage_hotspot') && (hasResellerPermission('view_active') || hasResellerPermission('view_users') || hasResellerPermission('add_user') || hasResellerPermission('generate_voucher'))) { ?>
              <div class="card-header"><h3><i class="fa fa-wifi"></i> <?= isset($_hotspot) ? $_hotspot : 'Hotspot'; ?></h3></div>
                <div class="card-body">
                  <div class="row">
                    <?php if (hasResellerPermission('view_users')) { ?>
                    <div class="col-3 col-box-6">
                      <div class="box bg-green bmh-75">
                        <a href="./?hotspot=users&profile=all&session=<?= $ngwSessionEnc; ?>">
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
                        <a href="./?hotspot=active&session=<?= $ngwSessionEnc; ?>">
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
                        <a href="./?hotspot-user=add&session=<?= $ngwSessionEnc; ?>">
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
                        <a href="./?hotspot-user=generate&session=<?= $ngwSessionEnc; ?>">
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
          <?php } ?>
          </div>
          </div>

<?php 
} else if ($load == "pppoe") {
  if (!hasResellerPermission('manage_pppoe') || !hasResellerPermission('view_pppoe_dashboard')) {
    http_response_code(403);
    exit;
  }

  $API->connect($iphost, $userhost, decrypt($passwdhost));
  include_once('../include/pppoe_helper.php');
  $pppoeStats = ngwGetPppoeDashboardStats($API, true, $session);
  $API->disconnect();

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
                      <a href="./?pppoe=users&status=all&session=<?= $ngwSessionEnc; ?>">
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
                      <a href="./?pppoe=users&status=active&session=<?= $ngwSessionEnc; ?>">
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
                      <a href="./?pppoe=active&session=<?= $ngwSessionEnc; ?>">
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
                      <a href="./?pppoe=users&status=expired&session=<?= $ngwSessionEnc; ?>">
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

<?php 
} else if ($load == "logs") {
  if (!hasResellerPermission('view_logs')) {
    exit;
  }

  $API->connect($iphost, $userhost, decrypt($passwdhost));

  // Ensure hotspot logging rule exists at most once per session (avoid repeating on every 15s poll)
  if (empty($_SESSION[$session . '_log_disk_ok'])) {
    $getlogging = $API->comm("/system/logging/print", array("?prefix" => "->", ));
    $logging = (is_array($getlogging) && isset($getlogging[0]) && is_array($getlogging[0])) ? $getlogging[0] : array();
    if (!isset($logging['prefix']) || $logging['prefix'] != "->") {
      $API->comm("/system/logging/add", array("action" => "disk", "prefix" => "->", "topics" => "hotspot,info,debug", ));
    }
    if (@session_start()) {
      $_SESSION[$session . '_log_disk_ok'] = 1;
      @session_write_close();
    }
  }
  
  // get hotspot log
  $getlog = $API->comm("/log/print", array("?topics" => "hotspot,info,debug", ));
  $API->disconnect();
  $log = is_array($getlog) ? array_reverse($getlog) : array();
  //$THotspotLog = count($getlog);

  if ($livereport == "disable") {
    $logh = "457px";
    $lreport = "style='display:none;'";
  } else {
    $logh = "350px";
    $lreport = "style='display:block;'";
  }



  ?>
  
              <div id="r_3" class="row">
              <div class="card">
                <div class="card-header">
                  <h3><a href="./?hotspot=log&session=<?= $ngwSessionEnc; ?>" title="Open Hotspot Log" ><i class="fa fa-align-justify"></i> <?= $_hotspot_log ?></a></h3></div>
                    <div class="card-body">
                      <div style="padding: 5px; height: <?= $logh; ?> ;" class="mr-t-10 overflow">
                        <table class="table table-sm table-bordered table-hover" style="font-size: 12px; td.padding:2px;">
                          <thead>
                            <tr>
                            <th><?= $_time .$THotspotLog; ?></th>
                            <th><?= $_users ?> (IP)</th>
                            <th><?= $_messages ?></th>
                            </tr>
                          </thead>
                          <tbody>
                      
  <?php


  for ($i = 0; $i < 20; $i++) {
    $mess = explode(":", $log[$i]['message']);
    $time = $log[$i]['time'];
    echo "<tr>";
    if (substr($log[$i]['message'], 0, 2) == "->") {
      echo "<td>" . $time . "</td>";
    //echo substr($mess[1], 0,2);
      echo "<td>";
      if (count($mess) > 6) {
        echo $mess[1] . ":" . $mess[2] . ":" . $mess[3] . ":" . $mess[4] . ":" . $mess[5] . ":" . $mess[6];
      } else {
        echo $mess[1];
      }
      echo "</td>";
      echo "<td>";
      if (count($mess) > 6) {
        echo str_replace("trying to", "", $mess[7] . " " . $mess[8] . " " . $mess[9] . " " . $mess[10]);
      } else {
        echo str_replace("trying to", "", $mess[2] . " " . $mess[3] . " " . $mess[4] . " " . $mess[5]);
      }
      echo "</td>";
    } else {
    }
    echo "</tr>";
  }
  ?>
                        </tbody>
                      </table>
                    </div>
                  </div>
                </div>
                </div>

<?php 
}

}

?>
