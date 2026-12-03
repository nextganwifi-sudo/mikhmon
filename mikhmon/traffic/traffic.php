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
$API = new RouterosAPI();
$API->debug = false;
$API->timeout = 5;
header('Content-Type: application/json; charset=utf-8');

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