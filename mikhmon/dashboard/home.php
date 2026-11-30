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
  $allhotspotusers = $API->comm("/ip/hotspot/user/print");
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
  $counthotspotactiveList = $API->comm("/ip/hotspot/active/print");
  $counthotspotactive = is_array($counthotspotactiveList) ? count($counthotspotactiveList) : 0;
  include_once('./include/voucher_history.php');
  if (!empty($API->connected) && is_array($allhotspotusers)) {
    ngwSyncVoucherHistorySnapshot($API, $session, $allhotspotusers, is_array($counthotspotactiveList) ? $counthotspotactiveList : null, time(), 60);
  }
  if ($counthotspotactive < 2) {
    $hunit = ($langid === 'bn') ? "টি" : "item";
  } elseif ($counthotspotactive > 1) {
    $hunit = ($langid === 'bn') ? "টি" : "items";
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

        <div class="row">
          <div  class="col-8">
            <div id="r_2" class="row">
            <?php if (hasResellerPermission('view_active') || hasResellerPermission('view_users') || hasResellerPermission('add_user') || hasResellerPermission('generate_voucher')) { ?>
            <div class="card">
              <div class="card-header"><h3><i class="fa fa-wifi"></i> <?= isset($_hotspot) ? $_hotspot : 'Hotspot'; ?></h3></div>
                <div class="card-body">
                  <div class="row">
                    <?php if (hasResellerPermission('view_active')) { ?>
                    <div class="col-3 col-box-6">
                      <div class="box bg-blue bmh-75">
                        <a onclick="cancelPage()" href="./?hotspot=active&session=<?= $session; ?>">
                          <h1><?= $counthotspotactive; ?>
                              <span style="font-size: 15px;"><?= $hunit; ?></span>
                            </h1>
                          <div>
                            <i class="fa fa-laptop"></i> <?= $_hotspot_active ?>
                          </div>
                        </a>
                      </div>
                    </div>
                    <?php } ?>
                    <?php if (hasResellerPermission('view_users')) { ?>
                    <div class="col-3 col-box-6">
                    <div class="box bg-green bmh-75">
                      <a onclick="cancelPage()" href="./?hotspot=users&profile=all&session=<?= $session; ?>">
                            <h1><?= $countallusers; ?>
                              <span style="font-size: 15px;"><?= $uunit; ?> / <?= ($langid === 'bn') ? 'ব্যবহৃত' : 'Used'; ?>: <?= $countusedusers; ?></span>
                            </h1>
                      <div>
                            <i class="fa fa-users"></i> <?= $_hotspot_users ?>
                          </div>
                      </a>
                    </div>
                  </div>
                  <?php } ?>
                  <?php if (hasResellerPermission('add_user')) { ?>
                  <div class="col-3 col-box-6">
                    <div class="box bg-yellow bmh-75">
                      <a onclick="cancelPage()" href="./?hotspot-user=add&session=<?= $session; ?>">
                        <div>
                          <h1><i class="fa fa-user-plus"></i>
                              <span style="font-size: 15px;"><?= $_add ?></span>
                          </h1>
                        </div>
                        <div>
                            <i class="fa fa-user-plus"></i> <?= $_hotspot_users ?>
                        </div>
                      </a>
                    </div>
                  </div>
                  <?php } ?>
                  <?php if (hasResellerPermission('generate_voucher')) { ?>
                  <div class="col-3 col-box-6">
                    <div class="box bg-red bmh-75">
                      <a onclick="cancelPage()" href="./?hotspot-user=generate&session=<?= $session; ?>">
                        <div>
                          <h1><i class="fa fa-user-plus"></i>
                              <span style="font-size: 15px;"><?= $_generate ?></span>
                          </h1>
                        </div>
                        <div>
                            <i class="fa fa-user-plus"></i> <?= $_hotspot_users ?>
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
            <?php if (hasResellerPermission('view_traffic')) { ?>
            <div class="card">
              <div class="card-header"><h3><i class="fa fa-area-chart"></i> <?= $_traffic ?> </h3></div>

              <div class="card-body">
  
                  <?php $getinterface = $API->comm("/interface/print");
                  $interface = (is_array($getinterface) && isset($iface) && isset($getinterface[$iface - 1]['name'])) ? $getinterface[$iface - 1]['name'] : ''; 
                  /*$TotalReg = count($getinterface);
                  for ($i = 0; $i < $TotalReg; $i++) {
                    echo $getinterface[$i]['name'].'<br>';
                  }*/
                  ?>
                  
                  <script type="text/javascript"> 
                    var chart;
                    var sessiondata = <?= json_encode((string)$session, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    var interface = <?= json_encode((string)$interface, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    var trafficInFlight = false;
                    var trafficDead = false;
                    var trafficTimer = null;
                    var trafficXhr = null;
                    window.ngwStopDashTraffic = function() {
                      trafficDead = true;
                      if (trafficTimer) { clearInterval(trafficTimer); trafficTimer = null; }
                      if (trafficXhr && trafficXhr.readyState !== 4) {
                        try { trafficXhr.abort(); } catch (e) {}
                      }
                    };
                    window.addEventListener('beforeunload', window.ngwStopDashTraffic);
                    function requestDatta(session, iface) {
                      if (trafficDead || document.hidden || trafficInFlight || !iface) return;
                      trafficInFlight = true;
                      trafficXhr = $.ajax({
                        url: './traffic/traffic.php?session=' + encodeURIComponent(session) + '&iface=' + encodeURIComponent(iface),
                        dataType: 'text',
                        timeout: 6000,
                        success: function(data) {
                          if (trafficDead || !data) return;
                          try {
                            var midata = JSON.parse(data);
                            if (Array.isArray(midata) && midata.length >= 2 && midata[0] && midata[1] && midata[0].data && midata[1].data) {
                              var TX = parseInt(midata[0].data[0], 10) || 0;
                              var RX = parseInt(midata[1].data[0], 10) || 0;
                              var x = (new Date()).getTime();
                              var shift = chart.series[0].data.length > 19;
                              chart.series[0].addPoint([x, TX], true, shift);
                              chart.series[1].addPoint([x, RX], true, shift);
                            }
                          } catch (e) {}
                        },
                        statusCode: {
                          401: function() { window.ngwStopDashTraffic(); },
                          403: function() { window.ngwStopDashTraffic(); }
                        },
                        complete: function() {
                          trafficInFlight = false;
                          trafficXhr = null;
                        }
                      });
                    }	

                    $(document).ready(function() {
                        Highcharts.setOptions({
                          global: {
                            useUTC: false
                          }
                        });

                        Highcharts.addEvent(Highcharts.Series, 'afterInit', function () {
	                        this.symbolUnicode = {
    	                    circle: '●',
                          diamond: '♦',
                          square: '■',
                          triangle: '▲',
                          'triangle-down': '▼'
                          }[this.symbol] || '●';
                        });

                          chart = new Highcharts.Chart({
                          chart: {
                          renderTo: 'trafficMonitor',
                          animation: Highcharts.svg,
                          type: 'areaspline',
                          events: {
                            load: function () {
                              if (interface) {
                                trafficTimer = setInterval(function () {
                                  requestDatta(sessiondata, interface);
                                }, 10000);
                              }
                            }				
                          }
                        },
                        title: {
                          text: '<?= $_interface ?> ' + interface
                        },
                        
                        xAxis: {
                          type: 'datetime',
                          tickPixelInterval: 150,
                          maxZoom: 20 * 1000,
                        },
                        yAxis: {
                            minPadding: 0.2,
                            maxPadding: 0.2,
                            title: {
                              text: null
                            },
                            labels: {
                              formatter: function () {      
                                var bytes = this.value;                          
                                var sizes = ['bps', 'kbps', 'Mbps', 'Gbps', 'Tbps'];
                                if (bytes == 0) return '0 bps';
                                var i = parseInt(Math.floor(Math.log(bytes) / Math.log(1024)));
                                return parseFloat((bytes / Math.pow(1024, i)).toFixed(2)) + ' ' + sizes[i];                    
                              },
                            },       
                        },
                        
                        series: [{
                          name: 'Tx',
                          data: [],
                          marker: {
                            symbol: 'circle'
                          }
                        }, {
                          name: 'Rx',
                          data: [],
                          marker: {
                            symbol: 'circle'
                          }
                        }],

                        tooltip: {
                          formatter: function () { 
                            var _0x2f7f=["\x70\x6F\x69\x6E\x74\x73","\x79","\x62\x70\x73","\x6B\x62\x70\x73","\x4D\x62\x70\x73","\x47\x62\x70\x73","\x54\x62\x70\x73","\x3C\x73\x70\x61\x6E\x20\x73\x74\x79\x6C\x65\x3D\x22\x63\x6F\x6C\x6F\x72\x3A","\x63\x6F\x6C\x6F\x72","\x73\x65\x72\x69\x65\x73","\x3B\x20\x66\x6F\x6E\x74\x2D\x73\x69\x7A\x65\x3A\x20\x31\x2E\x35\x65\x6D\x3B\x22\x3E","\x73\x79\x6D\x62\x6F\x6C\x55\x6E\x69\x63\x6F\x64\x65","\x3C\x2F\x73\x70\x61\x6E\x3E\x3C\x62\x3E","\x6E\x61\x6D\x65","\x3A\x3C\x2F\x62\x3E\x20\x30\x20\x62\x70\x73","\x70\x75\x73\x68","\x6C\x6F\x67","\x66\x6C\x6F\x6F\x72","\x3A\x3C\x2F\x62\x3E\x20","\x74\x6F\x46\x69\x78\x65\x64","\x70\x6F\x77","\x20","\x65\x61\x63\x68","<b>NextGan WiFi Solution Traffic Monitor</b><br /><b>Time: </b>","\x25\x48\x3A\x25\x4D\x3A\x25\x53","\x78","\x64\x61\x74\x65\x46\x6F\x72\x6D\x61\x74","\x3C\x62\x72\x20\x2F\x3E","\x20\x3C\x62\x72\x2F\x3E\x20","\x6A\x6F\x69\x6E"];var s=[];$[_0x2f7f[22]](this[_0x2f7f[0]],function(_0x3735x2,_0x3735x3){var _0x3735x4=_0x3735x3[_0x2f7f[1]];var _0x3735x5=[_0x2f7f[2],_0x2f7f[3],_0x2f7f[4],_0x2f7f[5],_0x2f7f[6]];if(_0x3735x4== 0){s[_0x2f7f[15]](_0x2f7f[7]+ this[_0x2f7f[9]][_0x2f7f[8]]+ _0x2f7f[10]+ this[_0x2f7f[9]][_0x2f7f[11]]+ _0x2f7f[12]+ this[_0x2f7f[9]][_0x2f7f[13]]+ _0x2f7f[14])};var _0x3735x2=parseInt(Math[_0x2f7f[17]](Math[_0x2f7f[16]](_0x3735x4)/ Math[_0x2f7f[16]](1024)));s[_0x2f7f[15]](_0x2f7f[7]+ this[_0x2f7f[9]][_0x2f7f[8]]+ _0x2f7f[10]+ this[_0x2f7f[9]][_0x2f7f[11]]+ _0x2f7f[12]+ this[_0x2f7f[9]][_0x2f7f[13]]+ _0x2f7f[18]+ parseFloat((_0x3735x4/ Math[_0x2f7f[20]](1024,_0x3735x2))[_0x2f7f[19]](2))+ _0x2f7f[21]+ _0x3735x5[_0x3735x2])});return _0x2f7f[23]+ Highcharts[_0x2f7f[26]](_0x2f7f[24], new Date(this[_0x2f7f[25]]))+ _0x2f7f[27]+ s[_0x2f7f[29]](_0x2f7f[28])
                          },
                          shared: true                                                      
                        },
                      });
                    });
                  </script>
                  <div id="trafficMonitor"></div>
                </div> 
              </div>
            <?php } ?>
            </div>  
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
                <h3><a onclick="cancelPage()" href="./?hotspot=log&session=<?= $session; ?>" title="Open Hotspot Log" ><i class="fa fa-align-justify"></i> <?= $_hotspot_log ?></a></h3></div>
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
</div>
</div>
