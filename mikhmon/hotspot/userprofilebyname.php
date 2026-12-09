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

  include_once('./include/ros_version.php');

  if (substr($userprofile, 0, 1) == "*") {
    $userprofile = $userprofile;
  } elseif (substr($userprofile, 0, 1) != "") {
    $getprofile = $API->comm("/ip/hotspot/user/profile/print", array(
      "?name" => "$userprofile",
    ));
    $userprofile = $getprofile[0]['.id'];
    if ($userprofile == "") {
      echo "<b>User Profile not found</b>";
    }
  }

  $getpool = $API->comm("/ip/pool/print");

  $getprofile = $API->comm("/ip/hotspot/user/profile/print", array(
    "?.id" => "$userprofile"
  ));
  $profiledetalis = $getprofile[0];
  $pid = $profiledetalis['.id'];
  $pname = $profiledetalis['name'];
  $psharedu = $profiledetalis['shared-users'];
  $pratelimit = $profiledetalis['rate-limit'];
  $ponlogin = $profiledetalis['on-login'];
  $ppool = $profiledetalis['address-pool'];
  $sparent = $profiledetalis['parent-queue'];

  if(empty($ppool)){$ppool = "none";}
  if(empty($sparent)){$sparent = "none";}

  $getexpmode = explode(",", $ponlogin)[1];

  if ($getexpmode == "rem") {
    $getexpmodet = ($langid === 'bn') ? "রিমুভ (Remove)" : "Remove";
  } elseif ($getexpmode == "ntf") {
    $getexpmodet = ($langid === 'bn') ? "নোটিশ (Notice)" : "Notice";
  } elseif ($getexpmode == "remc") {
    $getexpmodet = ($langid === 'bn') ? "রিমুভ ও রেকর্ড (Remove & Record)" : "Remove & Record";
  } elseif ($getexpmode == "ntfc") {
    $getexpmodet = ($langid === 'bn') ? "নোটিশ ও রেকর্ড (Notice & Record)" : "Notice & Record";
  } else {
    $getexpmode = "0";
    $getexpmodet = ($langid === 'bn') ? "কোনোটিই নয় (None)" : "None";
  }

  $getprice = explode(",", $ponlogin)[2];
  if ($getprice == "0") {
    $getprice = "";
  } else {
    $getprice = $getprice;
  }

  $getsprice = explode(",", $ponlogin)[4];
  if ($getsprice == "0") {
    $getsprice = "";
  } else {
    $getsprice = $getsprice;
  }

  $getvalid = explode(",", $ponlogin)[3];

  $getgracep = explode(",", $ponlogin)[4];

  $getlocku = explode(",", $ponlogin)[6];
  if ($getlocku == "") {
    $getlocku = "Disable";
  } else {
    $getlocku = $getlocku;
  }

  $getallqueue = $API->comm("/queue/simple/print", array(
    "?dynamic" => "false",
  ));

  $getmonexpired = $API->comm("/system/scheduler/print", array(
    "?name" => "$pname",
  ));
  $monexpired = $getmonexpired[0];
  $monid = $monexpired['.id'];
	$pmon = $monexpired['name'];
	$chkpmon = $monexpired['disabled'];
	if(empty($pmon) || $chkpmon == "true"){$moncolor = "text-orange";}else{$moncolor = "text-green";}

  if (isset($_POST['name'])) {
    $name = (preg_replace('/\s+/', '-',$_POST['name']));
    $sharedusers = ($_POST['sharedusers']);
    $ratelimit = ($_POST['ratelimit']);
    $expmode = ($_POST['expmode']);
    $validity = ($_POST['validity']);
    $graceperiod = ($_POST['graceperiod']);
    $getprice = ($_POST['price']);
    $getsprice = ($_POST['sprice']);
    $addrpool = ($_POST['ppool']);
    if ($getprice == "") {
      $price = "0";
    } else {
      $price = $getprice;
    }
    if ($getsprice == "") {
      $sprice = "0";
    } else {
      $sprice = $getsprice;
    }
    $getlock = ($_POST['lockunlock']);

    // Keep ROS6 scheduling unchanged; apply clock-anchored scheduling only to ROS7.
    $routerOsMajor = detectRouterOSMajorVersion($API);
    $randstarttime = "0".rand(1,5).":".rand(10,59).":".rand(10,59);
    $randinterval = "00:02:".rand(10,59);
    $randstartdate = "";
    if ($routerOsMajor === 7) {
      $routerClock = $API->comm("/system/clock/print");
      $routerClockRow = (is_array($routerClock) && isset($routerClock[0]) && is_array($routerClock[0])) ? $routerClock[0] : array();
      $randstarttime = isset($routerClockRow["time"]) ? $routerClockRow["time"] : date("H:i:s");
      $randstartdate = isset($routerClockRow["date"]) ? $routerClockRow["date"] : date("M/d/Y");
      $randinterval = "00:02:00";
    }

    $parent = ($_POST['parent']);

    include_once('./include/ros_version.php');
    include_once('./include/reseller_acl.php');
    if (!hasResellerPermission('edit_profile')) {
      echo "<script>alert('Access Denied: Reseller does not have permission to edit Hotspot profiles.');window.location='./?hotspot=user-profiles&session=" . $session . "'</script>";
      exit;
    }

    $universalScripts = buildUniversalMikhmonScripts($name, $expmode, $price, $validity, $sprice, $getlock, $routerOsMajor);
    $onlogin = $universalScripts['onlogin'];
    $bgservice = $universalScripts['bgservice'];
    $mode = $universalScripts['mode'];
    

    $API->comm("/ip/hotspot/user/profile/set", array(
			  		  /*"add-mac-cookie" => "yes",*/
      ".id" => "$pid",
      "name" => "$name",
      "address-pool" => "$addrpool",
      "rate-limit" => "$ratelimit",
      "shared-users" => "$sharedusers",
      "status-autorefresh" => "1m",
//       "transparent-proxy" => "yes",
      "on-login" => "$onlogin",
      "parent-queue" => "$parent",
    ));
    if($expmode != "0"){
    if (empty($monid)){
      $schedulerParams = array(
        "name" => "$name",
          "start-time" => "$randstarttime",
        "interval" => "$randinterval",
        "on-event" => "$bgservice",
        "disabled" => "no",
        "comment" => "Monitor Profile $name",
        );
if ($routerOsMajor === 7 && $randstartdate !== "") { $schedulerParams["start-date"] = $randstartdate; }
        $API->comm("/system/scheduler/add", $schedulerParams);
    }else{
    $schedulerParams = array(
      ".id" => "$monid",
      "name" => "$name",
        "start-time" => "$randstarttime",
      "interval" => "$randinterval",
      "on-event" => "$bgservice",
      "disabled" => "no",
      "comment" => "Monitor Profile $name",
      );
if ($routerOsMajor === 7 && $randstartdate !== "") { $schedulerParams["start-date"] = $randstartdate; }
        $API->comm("/system/scheduler/set", $schedulerParams);
    }}else{
      $API->comm("/system/scheduler/remove", array(
        ".id" => "$monid"));
    }

    if (function_exists('ngwRecordActivity')) {
      ngwRecordActivity('hotspot_profile_updated', array(
        'router' => (string)$session,
        'profile' => (string)$name,
        'detail' => "Validity: {$validity}, Price: {$price}, Selling: {$sprice}",
      ));
    }

    echo "<script>window.location='./?user-profile=" . $pid . "&session=" . $session . "'</script>";
  }
}
?>
<div class="row">
<div class="col-8">
<div class="card">
<div class="card-header">
    <h3><i class="fa fa-edit"></i> <?= $_edit." ".$_user_profile ?> </h3>
</div>
<div class="card-body">
<form autocomplete="off" method="post" action="">
  <div>
    <a class="btn bg-warning" href="./?hotspot=user-profiles&session=<?= $session; ?>"> <i class="fa fa-close"></i> <?= $_close?></a>
    <button type="submit" name="save" class="btn bg-primary" ><i class="fa fa-save"></i> <?= $_save ?></button>
  </div>
<table class="table">
  <tr>
    <td><?= $_name ?> <i class="fa fa-ci fa-circle <?= $moncolor ?>"></i></td><td><input class="form-control" type="text" onchange="remSpace();" autocomplete="off" name="name" value="<?= $pname; ?>" required="1" autofocus></td>
  </tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'অ্যাড্রেস পুল (Address Pool)' : 'Address Pool'; ?></td>
    <td>
    <select class="form-control " name="ppool">
      <option><?= $ppool; ?></option>
      <option>none</option>
        <?php $TotalReg = is_array($getpool) ? count($getpool) : 0;
        for ($i = 0; $i < $TotalReg; $i++) {

          echo "<option>" . $getpool[$i]['name'] . "</option>";
        }
        ?>
    </select>
    </td>
  </tr>
  <tr>
    <td><?= ($langid === 'bn') ? 'শেয়ার্ড ইউজার (Shared Users)' : 'Shared Users'; ?></td><td><input class="form-control" type="text" size="4" autocomplete="off" name="sharedusers" value="<?= $psharedu; ?>" required="1"></td>
  </tr>
  <tr>
    <td><?= ($langid === 'bn') ? 'রেট লিমিট [আপ/ডাউন]' : 'Rate limit [up/down]'; ?></td><td><input class="form-control" type="text" name="ratelimit" autocomplete="off" value="<?= $pratelimit; ?>" placeholder="<?= ($langid === 'bn') ? 'উদাহরণ : 512k/1M' : 'Example : 512k/1M'; ?>" ></td>
  </tr>
  <tr>
    <td><?= $_expired_mode ?></td><td>
      <select class="form-control" onchange="RequiredV();" id="expmode" name="expmode" required="1">
        <option value="<?= $getexpmode; ?>"><?= $getexpmodet; ?></option>
        <option value="0"><?= ($langid === 'bn') ? 'কোনোটিই নয় (None)' : 'None'; ?></option>
        <option value="rem"><?= ($langid === 'bn') ? 'রিমুভ (Remove)' : 'Remove'; ?></option>
        <option value="ntf"><?= ($langid === 'bn') ? 'নোটিশ (Notice)' : 'Notice'; ?></option>
        <option value="remc"><?= ($langid === 'bn') ? 'রিমুভ ও রেকর্ড (Remove & Record)' : 'Remove & Record'; ?></option>
        <option value="ntfc"><?= ($langid === 'bn') ? 'নোটিশ ও রেকর্ড (Notice & Record)' : 'Notice & Record'; ?></option>
      </select>
    </td>
  </tr>
  <tr id="validity" <?php if ($getexpmode == "0") {echo 'style="display:none;"';}?>>
    <td><?= $_validity ?></td><td><input class="form-control" type="text" id="validi" size="4" autocomplete="off" name="validity" value="<?= $getvalid; ?>" required="1"></td>
  </tr>
  <tr>
    <td><?= $_price." ". $currency; ?></td><td><input class="form-control" type="text" min="0" name="price" value="<?= $getprice; ?>" ></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_selling_price.' '.$currency; ?></td><td><input class="form-control" type="text" size="10" min="0" name="sprice" value="<?= $getsprice; ?>" ></td>
  </tr>
  <tr>
    <td><?= $_lock_user ?></td><td>
      <select class="form-control" id="lockunlock" name="lockunlock" required="1">
        <option value="<?= $getlocku; ?>"><?= ($langid === 'bn') ? (($getlocku === 'Enable') ? 'চালু (Enable)' : 'বন্ধ (Disable)') : $getlocku; ?></option>
        <option value="Enable"><?= ($langid === 'bn') ? 'চালু (Enable)' : 'Enable'; ?></option>
        <option value="Disable"><?= ($langid === 'bn') ? 'বন্ধ (Disable)' : 'Disable'; ?></option>
      </select>
    </td>
  </tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'প্যারেন্ট কিউ (Parent Queue)' : 'Parent Queue'; ?></td>
    <td>
    <select class="form-control " name="parent">
      <option><?= $sparent; ?></option>
      <option>none</option>
        <?php $TotalReg = is_array($getallqueue) ? count($getallqueue) : 0;
        for ($i = 0; $i < $TotalReg; $i++) {

          echo "<option>" . $getallqueue[$i]['name'] . "</option>";
        }
        ?>
    </select>
    </td>
  </tr>
</table>
</form>
</div>
</div>
</div>
<div class="col-4">
  <div class="card">
    <div class="card-header">
      <h3><i class="fa fa-book"></i> <?= $_readme ?></h3>
    </div>
    <div class="card-body">
<table class="table">
    <tr>
    <td colspan="2">
      <p style="padding:0px 5px;">
        <?= $_details_user_profile ?>
      </p>
      <p style="padding:0px 5px;">
        <?= $_format_validity ?>
      </p>
    </td>
  </tr>
</table>
</div>
</div>
</div>
</div>
