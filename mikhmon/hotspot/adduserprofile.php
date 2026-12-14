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
// hide all error
error_reporting(0);
if (!isset($_SESSION["mikhmon"])) {
  header("Location:../admin.php?id=login");
} else {

  include_once('./include/ros_version.php');
  include_once('./include/reseller_acl.php');
  if (!hasResellerPermission('add_profile')) {
    echo "<script>alert('Access Denied: Reseller does not have permission to add Hotspot profiles.');window.location='./?hotspot=user-profiles&session=" . rawurlencode((string)$session) . "'</script>";
    exit;
  }

  $getallqueue = $API->comm("/queue/simple/print", array(
    "?dynamic" => "false",
  ));

  $getpool = $API->comm("/ip/pool/print");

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
    
    $universalScripts = buildUniversalMikhmonScripts($name, $expmode, $price, $validity, $sprice, $getlock, $routerOsMajor);
    $onlogin = $universalScripts['onlogin'];
    $bgservice = $universalScripts['bgservice'];
    $mode = $universalScripts['mode'];

    $API->comm("/ip/hotspot/user/profile/add", array(
			  		  /*"add-mac-cookie" => "yes",*/
      "name" => "$name",
      "address-pool" => "$addrpool",
      "rate-limit" => "$ratelimit",
      "shared-users" => "$sharedusers",
      "status-autorefresh" => "1m",
      //"transparent-proxy" => "yes",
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
      }}elseif (!empty($monid)){
        $API->comm("/system/scheduler/remove", array(
          ".id" => "$monid"));
      }

    $getprofile = $API->comm("/ip/hotspot/user/profile/print", array(
      "?name" => "$name",
    ));
    $pid = (is_array($getprofile) && isset($getprofile[0]['.id'])) ? (string)$getprofile[0]['.id'] : '';
    if (function_exists('ngwRecordActivity')) {
      ngwRecordActivity('hotspot_profile_created', array(
        'router' => (string)$session,
        'profile' => (string)$name,
        'detail' => "Validity: {$validity}, Price: {$price}, Selling: {$sprice}",
      ));
    }
    if ($pid !== '') {
      echo "<script>window.location='./?user-profile=" . rawurlencode($pid) . "&session=" . rawurlencode((string)$session) . "'</script>";
    } else {
      echo "<script>window.location='./?hotspot=user-profiles&session=" . rawurlencode((string)$session) . "'</script>";
    }
    exit;
  }
}
?>
<div class="row">
<div class="col-8">
<div class="card box-bordered">
  <div class="card-header">
    <h3><i class="fa fa-plus"></i> <?= $_add.' '.$_user_profile ?> <small id="loader" style="display: none;" ><i><i class='fa fa-circle-o-notch fa-spin'></i> <?= ($langid === 'bn') ? 'প্রসেস হচ্ছে...' : 'Processing...'; ?> </i></small></h3>
  </div>
  <div class="card-body">
<form autocomplete="off" method="post" action="">
  <div>
    <a class="btn bg-warning" href="./?hotspot=user-profiles&amp;session=<?= htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8'); ?>"> <i class="fa fa-close btn-mrg"></i> <?= $_close ?></a>
    <button type="submit" name="save" class="btn bg-primary btn-mrg" ><i class="fa fa-save btn-mrg"></i> <?= $_save ?></button>
  </div>
<table class="table">
  <tr>
    <td class="align-middle"><?= $_name ?></td><td><input class="form-control" type="text" onchange="remSpace();" autocomplete="off" name="name" value="" required="1" autofocus></td>
  </tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'অ্যাড্রেস পুল (Address Pool)' : 'Address Pool'; ?></td>
    <td>
    <select class="form-control " name="ppool">
      <option>none</option>
        <?php $TotalReg = is_array($getpool) ? count($getpool) : 0;
        for ($i = 0; $i < $TotalReg; $i++) {
          if (isset($getpool[$i]['name'])) {
            echo "<option>" . htmlspecialchars((string)$getpool[$i]['name'], ENT_QUOTES, 'UTF-8') . "</option>";
          }
        }
        ?>
    </select>
    </td>
  </tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'শেয়ার্ড ইউজার (Shared Users)' : 'Shared Users'; ?></td><td><input class="form-control" type="text" size="4" autocomplete="off" name="sharedusers" value="1" required="1"></td>
  </tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'রেট লিমিট [আপ/ডাউন]' : 'Rate limit [up/down]'; ?></td><td><input class="form-control" type="text" name="ratelimit" autocomplete="off" value="" placeholder="<?= ($langid === 'bn') ? 'উদাহরণ : 512k/1M' : 'Example : 512k/1M'; ?>" ></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_expired_mode ?></td><td>
      <select class="form-control" onchange="RequiredV();" id="expmode" name="expmode" required="1">
        <option value=""><?= ($langid === 'bn') ? 'নির্বাচন করুন...' : 'Select...'; ?></option>
        <option value="0"><?= ($langid === 'bn') ? 'কোনোটিই নয় (None)' : 'None'; ?></option>
        <option value="rem"><?= ($langid === 'bn') ? 'রিমুভ (Remove)' : 'Remove'; ?></option>
        <option value="ntf"><?= ($langid === 'bn') ? 'নোটিশ (Notice)' : 'Notice'; ?></option>
        <option value="remc"><?= ($langid === 'bn') ? 'রিমুভ ও রেকর্ড (Remove & Record)' : 'Remove & Record'; ?></option>
        <option value="ntfc"><?= ($langid === 'bn') ? 'নোটিশ ও রেকর্ড (Notice & Record)' : 'Notice & Record'; ?></option>
      </select>
    </td>
  </tr>
  <tr id="validity" style="display:none;">
    <td class="align-middle"><?= $_validity ?></td><td><input class="form-control" type="text" id="validi" size="4" autocomplete="off" name="validity" value="" required="1"></td>
  </tr>
  <tr id="graceperiod" style="display:none;">
    <td class="align-middle"><?= $_grace_period ?></td><td><input class="form-control" type="text" id="gracepi" size="4" autocomplete="off" name="graceperiod" placeholder="5m" value="5m" required="1"></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_price.' '.$currency; ?></td><td><input class="form-control" type="text" size="10" min="0" name="price" value="" ></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_selling_price.' '.$currency; ?></td><td><input class="form-control" type="text" size="10" min="0" name="sprice" value="" ></td>
  </tr>
  <tr>
    <td><?= $_lock_user ?></td><td>
      <select class="form-control" id="lockunlock" name="lockunlock" required="1">
        <option value="Disable"><?= ($langid === 'bn') ? 'বন্ধ (Disable)' : 'Disable'; ?></option>
        <option value="Enable"><?= ($langid === 'bn') ? 'চালু (Enable)' : 'Enable'; ?></option>
      </select>
    </td>
  </tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'প্যারেন্ট কিউ (Parent Queue)' : 'Parent Queue'; ?></td>
    <td>
    <select class="form-control " name="parent">
      <option>none</option>
        <?php $TotalReg = is_array($getallqueue) ? count($getallqueue) : 0;
        for ($i = 0; $i < $TotalReg; $i++) {
          if (isset($getallqueue[$i]['name'])) {
            echo "<option>" . htmlspecialchars((string)$getallqueue[$i]['name'], ENT_QUOTES, 'UTF-8') . "</option>";
          }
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
<script type="text/javascript">
function remSpace() {
  var upName = document.getElementsByName("name")[0];
  var newUpName = upName.value.replace(/\s/g, "-");
  //alert("<?php if (in_array($currency, $cekindo['indo'], true)) {
            echo "Nama Profile tidak boleh berisi spasi";
          } else {
            echo "Profile name can't containing white space!";
          } ?>");
  upName.value = newUpName;
  upName.focus();
}
</script>
