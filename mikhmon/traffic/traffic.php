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
if(!isset($_SESSION["mikhmon"])){
  header("Location:../admin.php?id=login");
  exit;
}else{
// load session MikroTik
$session = isset($_GET['session']) ? (string)$_GET['session'] : '';
$interface = isset($_GET['iface']) ? (string)$_GET['iface'] : '';
include_once('../include/reseller_acl.php');
if ((function_exists('ngwIsCurrentSessionRevoked') && ngwIsCurrentSessionRevoked()) ||
    (isset($_SESSION['mikhmon_last_activity']) && (time() - (int)$_SESSION['mikhmon_last_activity']) > 300)) {
  $_SESSION = array();
  @session_unset();
  @session_destroy();
  ngwClearSessionCookie();
  exit;
}
if (!canAccessRouterSession($session) || !hasResellerPermission('view_traffic')) {
  session_write_close();
  exit;
}
session_write_close();
//echo $interface
// load config
include('../include/config.php');
include('../include/readcfg.php');

// routeros api
include_once('../lib/routeros_api.class.php');
include_once('../lib/formatbytesbites.php');
include_once(__DIR__ . '/traffic_helper.php');
$API = new RouterosAPI();
$API->debug = false;
$API->timeout = 3;
$API->attempts = 1;
header('Content-Type: application/json; charset=utf-8');
$mode = isset($_GET['mode']) ? (string)$_GET['mode'] : '';

if ($mode === 'all') {
  if (!$API->connect($iphost, $userhost, decrypt($passwdhost))) {
    $API->disconnect();
    echo json_encode(array('selected' => null, 'interfaces' => new stdClass()));
    exit;
  }

  $cacheFile = sys_get_temp_dir() . '/ngw_ifrates_' . md5($session . '|' . $iphost) . '.json';
  $cache = null;
  if (@is_file($cacheFile)) {
    $rawCache = @file_get_contents($cacheFile);
    $parsedCache = $rawCache ? @json_decode($rawCache, true) : null;
    if (is_array($parsedCache) && isset($parsedCache['ts']) && (microtime(true) - (float)$parsedCache['ts']) < 20) {
      $cache = $parsedCache;
    }
  }

  $ethNamesSet = array();
  $ethList = $API->comm("/interface/ethernet/print", array(".proplist" => "name"));
  if (is_array($ethList) && empty($ethList['!trap'])) {
    foreach ($ethList as $er) {
      if (is_array($er) && !empty($er['name'])) {
        $ethNamesSet[(string)$er['name']] = true;
      }
    }
  }

  $baseline = null;
  $baselineTs = 0.0;
  if ($cache && !empty($cache['bytes'])) {
    $baseline = $cache['bytes'];
    $baselineTs = (float)$cache['ts'];
  } else {
    $baselineTs = microtime(true);
    $snap1 = $API->comm("/interface/print", array(".proplist" => "name,type,running,disabled,rx-byte,tx-byte"));
    $baseline = array();
    if (is_array($snap1)) {
      foreach ($snap1 as $r) {
        if (!ngwIsPhysicalEthernetInterface($r, $ethNamesSet)) continue;
        $baseline[(string)$r['name']] = array(
          'rx' => isset($r['rx-byte']) ? (float)$r['rx-byte'] : 0.0,
          'tx' => isset($r['tx-byte']) ? (float)$r['tx-byte'] : 0.0
        );
      }
    }
  }

  $selRx = 0.0;
  $selTx = 0.0;
  $selRxPps = 0;
  $selTxPps = 0;
  $hasSel = false;
  if ($interface !== '') {
    $selMon = $API->comm("/interface/monitor-traffic", array(
      "interface" => $interface,
      "once" => "",
    ));
    if (is_array($selMon) && isset($selMon[0])) {
      $hasSel = true;
      $selTx = isset($selMon[0]['tx-bits-per-second']) ? (float)$selMon[0]['tx-bits-per-second'] : 0.0;
      $selRx = isset($selMon[0]['rx-bits-per-second']) ? (float)$selMon[0]['rx-bits-per-second'] : 0.0;
      $selTxPps = isset($selMon[0]['tx-packets-per-second']) ? (int)$selMon[0]['tx-packets-per-second'] : 0;
      $selRxPps = isset($selMon[0]['rx-packets-per-second']) ? (int)$selMon[0]['rx-packets-per-second'] : 0;
    }
  }

  $tNow = microtime(true);
  $ifList = $API->comm("/interface/print", array(".proplist" => "name,type,running,disabled,rx-byte,tx-byte"));
  $ifList = is_array($ifList) ? $ifList : array();

  $rates = array();
  $curBytes = array();
  $upStatic = array();
  $dt = ($baselineTs > 0) ? ($tNow - $baselineTs) : 0.0;
  $useCachedRates = ($cache && !empty($cache['rates']) && $dt < 1.0);

  foreach ($ifList as $r) {
    if (!ngwIsPhysicalEthernetInterface($r, $ethNamesSet)) continue;
    $name = (string)$r['name'];
    $isRun = isset($r['running']) && ($r['running'] === 'true' || $r['running'] === true);
    $isDis = isset($r['disabled']) && ($r['disabled'] === 'true' || $r['disabled'] === true);
    $isUp = ($isRun && !$isDis);
    $rxB = isset($r['rx-byte']) ? (float)$r['rx-byte'] : 0.0;
    $txB = isset($r['tx-byte']) ? (float)$r['tx-byte'] : 0.0;
    $curBytes[$name] = array('rx' => $rxB, 'tx' => $txB);

    if ($isUp && substr($name, 0, 1) !== '<' && count($upStatic) < 20) {
      $upStatic[] = $name;
    }

    if (!$isUp) {
      $rates[$name] = array('rx' => 0, 'tx' => 0, 'up' => false);
    } elseif ($useCachedRates && isset($cache['rates'][$name])) {
      $rates[$name] = array(
        'rx' => (float)$cache['rates'][$name]['rx'],
        'tx' => (float)$cache['rates'][$name]['tx'],
        'up' => true
      );
    } elseif ($dt >= 0.35 && is_array($baseline) && isset($baseline[$name])) {
      $drx = max(0.0, $rxB - (float)$baseline[$name]['rx']);
      $dtx = max(0.0, $txB - (float)$baseline[$name]['tx']);
      $rates[$name] = array(
        'rx' => round(($drx * 8.0) / $dt),
        'tx' => round(($dtx * 8.0) / $dt),
        'up' => true
      );
    } else {
      $rates[$name] = array('rx' => 0, 'tx' => 0, 'up' => true);
    }
  }

  // On very fast/virtual first call (<0.35s) when no prior snapshot exists, sample top static running interfaces once
  if (!$useCachedRates && $dt < 0.35 && !empty($upStatic)) {
    $multiMon = $API->comm("/interface/monitor-traffic", array(
      "interface" => implode(',', $upStatic),
      "once" => "",
    ));
    if (is_array($multiMon)) {
      foreach ($multiMon as $mr) {
        if (empty($mr['name'])) continue;
        $mn = (string)$mr['name'];
        $rates[$mn] = array(
          'rx' => isset($mr['rx-bits-per-second']) ? (float)$mr['rx-bits-per-second'] : 0.0,
          'tx' => isset($mr['tx-bits-per-second']) ? (float)$mr['tx-bits-per-second'] : 0.0,
          'up' => true
        );
      }
    }
  }

  if ($interface !== '' && $hasSel) {
    $wasUp = isset($rates[$interface]['up']) ? (bool)$rates[$interface]['up'] : true;
    $rates[$interface] = array('rx' => $selRx, 'tx' => $selTx, 'up' => $wasUp);
  }

  $API->disconnect();

  if (!$useCachedRates && !empty($curBytes)) {
    @file_put_contents($cacheFile, json_encode(array(
      'ts' => $tNow,
      'bytes' => $curBytes,
      'rates' => $rates
    )), LOCK_EX);
  }

  echo json_encode(array(
    'selected' => $hasSel ? array(
      'iface' => $interface,
      'rx' => $selRx,
      'tx' => $selTx,
      'rxPps' => $selRxPps,
      'txPps' => $selTxPps
    ) : null,
    'interfaces' => empty($rates) ? new stdClass() : $rates
  ));
  exit;
}

  if ($interface !== '' && $API->connect($iphost, $userhost, decrypt($passwdhost))) {
    $getinterfacetraffic = $API->comm("/interface/monitor-traffic", array(
      "interface" => "$interface",
      "once" => "",
    ));

    $rows = array();
    $rows2 = array();

    $ftx = isset($getinterfacetraffic[0]['tx-bits-per-second']) ? (float)$getinterfacetraffic[0]['tx-bits-per-second'] : 0;
    $frx = isset($getinterfacetraffic[0]['rx-bits-per-second']) ? (float)$getinterfacetraffic[0]['rx-bits-per-second'] : 0;
    $txPps = isset($getinterfacetraffic[0]['tx-packets-per-second']) ? (int)$getinterfacetraffic[0]['tx-packets-per-second'] : 0;
    $rxPps = isset($getinterfacetraffic[0]['rx-packets-per-second']) ? (int)$getinterfacetraffic[0]['rx-packets-per-second'] : 0;

    $rows['name'] = 'Tx';
    $rows['data'][] = $ftx;
    $rows['pps'] = $txPps;
    $rows2['name'] = 'Rx';
    $rows2['data'][] = $frx;
    $rows2['pps'] = $rxPps;

    $API->disconnect();

    $result = array($rows, $rows2);
    echo json_encode($result);
  } else {
    $API->disconnect();
    echo '[]';
  }
}
?>