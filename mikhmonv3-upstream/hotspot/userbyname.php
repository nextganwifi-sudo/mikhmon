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

  date_default_timezone_set($_SESSION['timezone']);

  $getprofile = $API->comm("/ip/hotspot/user/profile/print");
  $srvlist = $API->comm("/ip/hotspot/print");

  if (substr($hotspotuser, 0, 1) == "*") {
    $hotspotuser = $hotspotuser;
  } elseif (substr($hotspotuser, 0, 1) != "") {
    $getuser = $API->comm("/ip/hotspot/user/print", array(
      "?name" => "$hotspotuser",
    ));
    $hotspotuser = $getuser[0]['.id'];
    //if($hotspotuser == ""){echo "<b>Hotspot User not found</b>";}
  }

  $getuser = $API->comm("/ip/hotspot/user/print", array(
    "?.id" => "$hotspotuser",
  ));
  $userdetails = (is_array($getuser) && isset($getuser[0]) && is_array($getuser[0])) ? $getuser[0] : array();
  $uid = isset($userdetails['.id']) ? (string)$userdetails['.id'] : '';
  $userver = isset($userdetails['server']) ? (string)$userdetails['server'] : '';
  $uname = isset($userdetails['name']) ? (string)$userdetails['name'] : '';
  $upass = isset($userdetails['password']) ? $userdetails['password'] : (isset($userdetails['password.']) ? $userdetails['password.'] : '');
  $umac = isset($userdetails['mac-address']) ? (string)$userdetails['mac-address'] : '';
  $uprofile = isset($userdetails['profile']) ? (string)$userdetails['profile'] : '';
  $uuptime = formatDTM(isset($userdetails['uptime']) ? $userdetails['uptime'] : '');
  $ueduser = isset($userdetails['disabled']) ? (string)$userdetails['disabled'] : 'false';
  $utimelimit = isset($userdetails['limit-uptime']) ? (string)$userdetails['limit-uptime'] : '';
  $udatalimit = isset($userdetails['limit-bytes-total']) ? (string)$userdetails['limit-bytes-total'] : '';
  $ubytesout = isset($userdetails['bytes-out']) ? $userdetails['bytes-out'] : 0;
  $ubytesin = isset($userdetails['bytes-in']) ? $userdetails['bytes-in'] : 0;
  $ucomment = isset($userdetails['comment']) ? (string)$userdetails['comment'] : '';
  

  if (substr(formatBytes2($udatalimit, 2), -2) == "MB") {
    $udatalimit = $udatalimit / 1048576;
    $MG = "MB";
  } elseif (substr(formatBytes2($udatalimit, 2), -2) == "GB") {
    $udatalimit = $udatalimit / 1073741824;
    $MG = "GB";
  } elseif ($udatalimit == "") {
    $udatalimit = "";
    $MG = "MB";
  }

  if ($uname == $upass) {
    $usermode = "vc";
  } else {
    $usermode = "up";
  }

  if ($uname == "") {
    echo "<b>User not found redirect to user list...</b>";
    echo "<script>window.location='./?hotspot=users&profile=all&session=" . rawurlencode((string)$session) . "'</script>";
    exit;
  }

  include_once('./include/ros_version.php');
  include_once('./include/voucher_history.php');
  include_once('./include/mac_vendor.php');
  $tzSync = ngwSyncRouterTimezone($API);
  $routerNowTs = $tzSync['now_ts'];

  $liveActiveCheck = $API->comm("/ip/hotspot/active/print", array("?user" => "$uname"));
  $liveActiveRow = (is_array($liveActiveCheck) && !empty($liveActiveCheck[0]['.id'])) ? $liveActiveCheck[0] : null;
  $isOnlineUser = ($liveActiveRow !== null);
  $historyRec = ngwRecordSingleVoucherSnapshot($session, $userdetails, $liveActiveRow, $routerNowTs);
  $hasLiveUserMac = ($umac !== '' && $umac !== '00:00:00:00:00:00');
  $isPendingResetUser = (!empty($historyRec['reset_at_ts']) && !$isOnlineUser && !$hasLiveUserMac && (int)$ubytesin === 0 && (int)$ubytesout === 0);
  if ($isPendingResetUser) {
    $uDeviceInfo = array('vendor' => '', 'model' => '', 'device_type' => '', 'hostname' => '', 'class_id' => '', 'is_random_mac' => false, 'source' => '');
    $uHasAnyConn = false;
  } else {
    $uDeviceIp = ($liveActiveRow && !empty($liveActiveRow['address'])) ? $liveActiveRow['address'] : (!empty($historyRec['ip']) ? $historyRec['ip'] : '');
    $uDeviceMac = $hasLiveUserMac ? $umac : (!empty($historyRec['mac']) ? $historyRec['mac'] : '');
    $uDeviceInfo = ngwResolveVoucherDeviceInfo($API, $session, $uname, $uDeviceMac, $uDeviceIp, $historyRec);
    $uHasAnyConn = ((int)$ubytesin > 0 || (int)$ubytesout > 0 || ($uDeviceMac !== '' && $uDeviceMac !== '00:00:00:00:00:00') || $isOnlineUser);
  }
  $uDeviceVendorHtml = ngwRenderDeviceVendorHtml($uDeviceInfo, $langid, $uHasAnyConn);

  $parsedComment = parseExpiryFromComment($ucomment);
  if ($parsedComment['is_expiry']) {
    $commt = 'disabled';
    $comment2t = 'text';
    $_tcomment = $_expired;
    $_tcomment2 = $_comment;
    $ucomment2 = trim((string)preg_replace('/(?:^|\s*)(?:vc|up)-.*$/i', '', (string)$parsedComment['note']));
    $ucomment = $parsedComment['datetime'];
  } else {
    $comment2t = 'hidden';
    $_tcomment = $_comment;
    $_tcomment2 = "";
    $display = 'style="display:none"';
  }

  $isDisabledUser = ($ueduser === 'true' || $ueduser === 'yes');
  $isLimitExpUser = ($utimelimit === '1s' || $utimelimit === '00:00:01');
  $isCalExpUser = false;
  if (!empty($parsedComment['is_expiry']) && !empty($parsedComment['iso_datetime'])) {
    $calTs = strtotime($parsedComment['iso_datetime']);
    if ($calTs !== false && $calTs <= $routerNowTs) {
      $isCalExpUser = true;
    }
  }
  if ($isDisabledUser) {
    $uStatusBadge = "<span class='bg-danger pd-5 radius-3'><i class='fa fa-lock'></i> " . htmlspecialchars($_status_disabled) . "</span>";
  } elseif ($isLimitExpUser || $isCalExpUser) {
    $uStatusBadge = "<span class='bg-danger pd-5 radius-3'><i class='fa fa-clock-o'></i> " . htmlspecialchars($_status_expired) . "</span>";
  } elseif ($isOnlineUser) {
    $uStatusBadge = "<span class='bg-green pd-5 radius-3'><i class='fa fa-wifi'></i> " . htmlspecialchars($_status_active_online) . "</span>";
  } elseif (!empty($parsedComment['is_expiry'])) {
    $uStatusBadge = "<span class='bg-primary pd-5 radius-3'><i class='fa fa-check'></i> " . htmlspecialchars($_status_enabled) . "</span>";
  } else {
    $uStatusBadge = "<span class='bg-info pd-5 radius-3'><i class='fa fa-ticket'></i> " . htmlspecialchars($_status_unused) . "</span>";
  }

  $uLastDisconnectHtml = '';
  if (!$isOnlineUser) {
    $discInfo = ngwResolveVoucherDisconnectInfo($API, $session, $uname, $umac, false, $historyRec, $routerNowTs, $langid, $userdetails);
    if (!empty($discInfo['has_disconnect'])) {
      $reasonTag = !empty($discInfo['reason'])
        ? " <small style='opacity:0.75;'>[" . htmlspecialchars($discInfo['reason']) . "]</small>"
        : '';
      $uLastDisconnectHtml = "<div style='margin-top:6px; font-size:12px;'>"
        . "<i class='fa fa-plug text-warning'></i> "
        . "<b>" . htmlspecialchars($_last_disconnect) . ":</b> "
        . "<span class='text-warning' style='font-weight:bold;'>" . htmlspecialchars($discInfo['relative']) . "</span> "
        . "<small style='opacity:0.8;'>(" . htmlspecialchars($discInfo['datetime']) . ")</small>"
        . $reasonTag
        . "</div>";
    } elseif (!empty($discInfo['never_logged_in'])) {
      $uLastDisconnectHtml = "<div style='margin-top:6px; font-size:12px; opacity:0.85;'>"
        . "<i class='fa fa-plug'></i> "
        . "<b>" . htmlspecialchars($_last_disconnect) . ":</b> " . htmlspecialchars($_never_logged_in)
        . "</div>";
    } else {
      $uLastDisconnectHtml = "<div style='margin-top:6px; font-size:12px; opacity:0.85;'>"
        . "<i class='fa fa-plug'></i> "
        . "<b>" . htmlspecialchars($_last_disconnect) . ":</b> " . htmlspecialchars($_no_disconnect_log)
        . "</div>";
    }
  }
  
  $getprofilebyuser = $API->comm("/ip/hotspot/user/profile/print", array(
    "?name" => "$uprofile"
  ));
  $profiledetalis = $getprofilebyuser[0];
  $ponlogin = $profiledetalis['on-login'];
  $getvalid = explode(",", $ponlogin)[3];
  $getprice = explode(",", $ponlogin)[2];
  $getsprice = explode(",", $ponlogin)[4];


  $getsch = $API->comm("/system/scheduler/print", array(
    "?name" => "$uname",
  ));
  $schdetails = $getsch[0];
  $start = $schdetails['start-date'] . " " . $schdetails['start-time'];
  $end = $schdetails['next-run'];
	//$valy = $schdetails['interval'];
// share WhatsApp
  if ($getvalid != "") {
    $wavalid = $_validity." : *" . $getvalid . "* %0A";
  } else {
    $wavalid = "";
  }
  if ($utimelimit != "") {
    $watlimit = $_time_limit." : *" . $utimelimit . "* %0A";
  } else {
    $watlimit = "";
    $bMB = "";
  }
  if ($udatalimit != "") {
    $wadlimit = $_data_limit." : *" . $udatalimit . "" . $MG . "* %0A";
    $bMG = $MG;
  } else {
    $wadlimit = "";
  }
  
  if($getsprice == "" && $getprice != ""){
    if (in_array($currency, $cekindo['indo'], true)) {
      $waprice = $_price." : *" . $currency . " " . number_format((float)$getprice, 0, ",", ".") . "* %0A";
    } else {
      $waprice = $_price . " : *" . $currency . " " . number_format((float)$getprice) . "* %0A";
    }
    $btprice = $getprice;
  }else if($getsprice != ""){
    if (in_array($currency, $cekindo['indo'], true)) {
      $waprice = $_price." : *" . $currency . " " . number_format((float)$getsprice, 0, ",", ".") . "* %0A";
    } else {
      $waprice = $_price . " : *" . $currency . " " . number_format((float)$getsprice) . "* %0A";
    }
    $btprice = $getsprice;
  }else if ($getsprice == "") {
    $waprice = "";
    $btprice = "";
  }

  $shareWAUP = "
%0A---------%0A
*" . $hotspotname . "*
%0A%0A
Username : *" . $uname . "* %0A
Password : *" . $upass . "* %0A
" . $wavalid . "
" . $watlimit . "
" . $wadlimit . "
" . $waprice . " %0A
Login : *http://" . $dnsname . "* %0A
---------
";
  $shareWAVC = "
%0A---------%0A
*" . $hotspotname . "*
%0A%0A
Voucher : *" . $uname . "* %0A
" . $wavalid . "
" . $watlimit . "
" . $wadlimit . "
" . $waprice . " %0A
Login : *http://" . $dnsname . "* %0A
---------
";
  if ($uname == $upass) {
    $shareWA = $shareWAVC;
  } else {
    $shareWA = $shareWAUP;
  }


// Print BT
  $chl = urlencode("http://$dnsname/login?username=$uname&password=$upass");
  $qrcode = 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=' . $chl;
 


if (in_array($currency, $cekindo['indo'], true)) {
  $pricebt = $currency . " " . number_format((float)$btprice, 0, ",", ".");
  if (substr($getvalid, -1) == "d") {
    $validity = substr($getvalid, 0, -1) . "Hari";
  } else if (substr($getvalid, -1) == "h") {
    $validity = substr($getvalid, 0, -1) . "Jam";
  } else if (substr($getvalid, -1) == "m") {
    $validity = substr($getvalid, 0, -1) . "Menit";
  }
  if (substr($utimelimit, -1) == "d" && strlen($utimelimit) > 3) {
    $timelimit = ((substr($utimelimit, 0, -1) * 7) + substr($utimelimit, 2, 1)) . "Hari";
  } else if (substr($utimelimit, -1) == "d") {
    $timelimit = substr($utimelimit, 0, -1) . "Hari";
  } else if (substr($utimelimit, -1) == "h") {
    $timelimit = substr($utimelimit, 0, -1) . "Jam";
  } else if (substr($utimelimit, -1) == "w") {
    $timelimit = (substr($utimelimit, 0, -1) * 7) . "Hari";
  }
  } else {
    $pricebt = $currency . " " . number_format((float)$btprice);
    $timelimit = $utimelimit;
    $validity = $getvalid;
  }


  if (isset($_POST['name'])) {
    $server = ($_POST['server']);
    $name = ($_POST['name']);
    $password = ($_POST['pass']);
    $profile = ($_POST['profile']);
    $disabled = ($_POST['disabled']);
    $timelimit = ($_POST['timelimit']);
    $datalimit = ($_POST['datalimit']);
    $comment = ($_POST['comment']);
    $comment2 = ($_POST['comment2']);
    $hcomment = ($_POST['h_comment']);
    $mbgb = ($_POST['mbgb']);
    if ($timelimit == "") {
      $timelimit = "0";
    } else {
      $timelimit = $timelimit;
    }
    if ($datalimit == "") {
      $datalimit = "0";
    } else {
      $datalimit = $datalimit * $mbgb;
    }
    if ($name == $password) {
      $usermode = "vc-";
    }else{
      $usermode = "up-";
    }
    
    $parsedHComment = parseExpiryFromComment($hcomment);
    $parsedCComment = parseExpiryFromComment($comment);
    if ($parsedHComment['is_expiry']) {
      $cleanComment2 = trim((string)preg_replace('/(?:^|\s*)(?:vc|up)-.*$/i', '', (string)$comment2));
      $comment = normalizeActivatedVoucherComment(trim($hcomment . " " . $cleanComment2));
    } elseif ($parsedCComment['is_expiry']) {
      $cleanComment2 = trim((string)preg_replace('/(?:^|\s*)(?:vc|up)-.*$/i', '', (string)$comment2));
      $comment = normalizeActivatedVoucherComment(trim($comment . " " . $cleanComment2));
    } elseif (substr($comment,0,3) == "vc-" || substr($comment,0,3) == "up-") {
      $comment = $comment;
    } else {
      $comment = $usermode.$comment;
    }

    $API->comm("/ip/hotspot/user/set", array(
      ".id" => "$uid",
      "server" => "$server",
      "name" => "$name",
      "password" => "$password",
      "profile" => "$profile",
      "disabled" => "$disabled",
      "limit-uptime" => "$timelimit",
      "limit-bytes-total" => "$datalimit",
      "comment" => "$comment",
    ));
    if (function_exists('ngwRecordActivity')) {
      ngwRecordActivity('hotspot_user_updated', array(
        'router' => (string)$session,
        'target' => (string)$name,
        'profile' => (string)$profile,
        'status' => ($disabled === 'yes' ? 'Disabled' : 'Enabled'),
      ));
    }
    echo "<script>window.location='./?hotspot-user=" . rawurlencode((string)$uid) . "&session=" . rawurlencode((string)$session) . "'</script>";
  }
}
include('./voucher/printbt.php');
?>

<script>
  function PassUser(){
    var x = document.getElementById('passUser');
    if (x.type === 'password') {
    x.type = 'text';
    } else {
    x.type = 'password';
    }}
    var _0x7baa=["\x63\x6C\x69\x63\x6B","\x2E\x70\x72\x69\x6E\x74\x42\x54","\x72\x65\x61\x64\x79"];$(document)[_0x7baa[2]](function(){$(_0x7baa[1])[_0x7baa[0]](function(){printBT()})})
</script>
<div class="row">
<div class="col-12"></div>
<div class="card">
<div class="card-header">
    <h3><i class="fa fa-edit"></i> <?php  echo $_edit_user.' '.$uname.' '; if ($utimelimit == "1s" || $utimelimit == "00:00:01") {  echo $_expired;}?></h3>
</div>
<div class="card-body">
<form autocomplete="new-password" method="post" action="">
  <div>
    <?php if (!empty($_SESSION['ubp'])) {
      echo "    <a class='btn bg-warning' href='./?hotspot=users&profile=" . rawurlencode((string)$_SESSION['ubp']) . "&session=" . rawurlencode($session) . "'><i class='fa fa-close'></i> ".$_close."</a>";
    } elseif (!empty($_SESSION['ubc'])) {
      echo "    <a class='btn bg-warning' href='./?hotspot=users&comment=" . rawurlencode((string)$_SESSION['ubc']) . "&session=" . rawurlencode($session) . "'><i class='fa fa-close'></i> ".$_close."</a>";
    } elseif (!empty($_SESSION['hua'])) {
      $_SESSION['ubn'] = "";
      echo "    <a class='btn bg-warning' href='./?hotspot=active&session=" . rawurlencode($session) . "'><i class='fa fa-close'></i> ".$_close."</a>";
      $_SESSION['hua'] = "";
    } elseif (!empty($_SESSION['ubn'])) {
      echo "    <a class='btn bg-warning' href='./?hotspot=users&profile=all&session=" . rawurlencode($session) . "'><i class='fa fa-close'></i> ".$_close."</a>";
      $_SESSION['ubn'] = "";
    } else {
      echo "    <a class='btn bg-warning' href='./?hotspot=users&profile=all&session=" . rawurlencode($session) . "'><i class='fa fa-close'></i> ".$_close."</a>";
    }
    ?>
    <?php if (hasResellerPermission('edit_user')) { ?>
    <button type="submit" name="save" class="btn bg-primary" > <i class="fa fa-save"></i> <?= $_save ?></button>
    <?php } ?>
    <?php if (hasResellerPermission('delete_user')) { 
      $delUnameMsg = ($langid === 'bn') ? 'আপনি কি নিশ্চিত যে এই ইউজার (' . $uname . ') ডিলিট করতে চান?' : 'Are you sure to delete username (' . $uname . ')?';
      $delUnameUrl = './?remove-hotspot-user=' . rawurlencode($uid) . '&session=' . rawurlencode($session);
      $delUnameBusy = ($langid === 'bn') ? 'ডিলিট হচ্ছে...' : 'Deleting...';
    ?>
    <button type="button" class="btn bg-danger" onclick='if(confirm(<?= json_encode($delUnameMsg); ?>)){this.disabled=true;this.innerHTML="<i class=\"fa fa-circle-o-notch fa-spin\"></i> "+<?= json_encode($delUnameBusy); ?>;loadpage(<?= json_encode($delUnameUrl); ?>);}' title='Remove <?= htmlspecialchars($uname, ENT_QUOTES); ?>'><i class='fa fa-minus-square'></i> <?= $_remove ?></button>
    <?php } ?>
    <?php if (hasResellerPermission('enable_disable_user') && ($utimelimit == "1s" || $utimelimit == "00:00:01")) {
      echo '<a class="btn bg-info"  href="./?reset-hotspot-user=' . rawurlencode((string)$uid) . '&session=' . rawurlencode((string)$session) . '"> <i class="fa fa-retweet"></i> ' . $_reset . '</a>';
    } ?>
    <?php if (hasResellerPermission('reset_voucher')) { ?>
    <a class="btn bg-secondary" href="./?hotspot=reset-voucher&amp;voucher=<?= htmlspecialchars(rawurlencode((string)$uname), ENT_QUOTES, 'UTF-8'); ?>&amp;session=<?= htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-search"></i> <?= htmlspecialchars($_check_voucher); ?></a>
    <?php } ?><br>
  </div>
<table class="table">
  <tr>
    <td class="align-middle"><?= htmlspecialchars($_status); ?></td>
    <td><?= $uStatusBadge . $uLastDisconnectHtml; ?></td>
  </tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'সক্রিয় (Enabled)' : 'Enabled'; ?></td>
    <td>
			<select class="form-control" name="disabled" required="1">
				<option value="<?= htmlspecialchars($ueduser, ENT_QUOTES, 'UTF-8'); ?>"><?php if ($ueduser == "true") {
          echo $_no;
        } else {
          echo $_yes;
        } ?></option>
				<option value="no"><?= $_yes ?></option>
				<option value="yes"><?= $_no ?></option>
			</select>
    </td>
  </tr>
  <tr>
    <td class="align-middle"><?= isset($_server) ? $_server : 'Server'; ?></td>
    <td>
			<select class="form-control" name="server" required="1">
				<option><?php if ($userver == "") {
  echo "all";
} else {
  echo htmlspecialchars($userver, ENT_QUOTES, 'UTF-8');
} ?></option>
				<option>all</option>
				<?php $TotalReg = is_array($srvlist) ? count($srvlist) : 0;
    for ($i = 0; $i < $TotalReg; $i++) {
      if (isset($srvlist[$i]['name'])) {
        echo "<option>" . htmlspecialchars((string)$srvlist[$i]['name'], ENT_QUOTES, 'UTF-8') . "</option>";
      }
    }
    ?>
			</select>
		</td>
	</tr>
  <tr>
    <td class="align-middle"><?= $_name ?></td><td><input id="name" class="form-control" type="text" autocomplete="off" name="name" value="<?= htmlspecialchars($uname, ENT_QUOTES, 'UTF-8'); ?>"></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_password ?></td><td>
	<div class="input-group">
    <div class="input-group-11 col-box-10">
      <input class="group-item group-item-l" id="passUser" type="password" name="pass" autocomplete="new-password" value="<?= htmlspecialchars($upass, ENT_QUOTES, 'UTF-8'); ?>">
    </div>
          <div class="input-group-1 col-box-2">
<div class="group-item group-item-r pd-2p5 text-center">
  <input title="Show/Hide Password" type="checkbox" onclick="PassUser()">
</div>
          </div>
  </div>
		</td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_profile ?></td><td>
			<select class="form-control" name="profile" required="1">
				<option><?= htmlspecialchars($uprofile, ENT_QUOTES, 'UTF-8'); ?></option>
				<?php $TotalReg = is_array($getprofile) ? count($getprofile) : 0;
    for ($i = 0; $i < $TotalReg; $i++) {
      if (isset($getprofile[$i]['name'])) {
        echo "<option>" . htmlspecialchars((string)$getprofile[$i]['name'], ENT_QUOTES, 'UTF-8') . "</option>";
      }
    }
    ?>
			</select>
		</td>
	</tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'ম্যাক অ্যাড্রেস' : 'Mac Address'; ?></td><td><input class="form-control" type="text" value="<?= htmlspecialchars($umac, ENT_QUOTES, 'UTF-8'); ?>" readonly></td>
  </tr>
  <tr>
    <td class="align-middle"><?= htmlspecialchars(isset($_device_vendor_model) ? $_device_vendor_model : 'Device / Vendor & Model'); ?></td>
    <td><div class="pd-5" style="background:rgba(0,0,0,0.06); border-radius:4px;"><?= $uDeviceVendorHtml; ?></div></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_uptime_user ?></td><td><input class="form-control" type="text" value="<?php if ($uuptime == 0) {
      } else {
        echo htmlspecialchars($uuptime, ENT_QUOTES, 'UTF-8');
      } ?>" disabled></td>
  </tr>
  <tr>
    <td class="align-middle"><?= ($langid === 'bn') ? 'ডেটা ব্যবহার (ইন / আউট)' : 'Bytes  In / Out'; ?></td><td><input class="form-control" type="text" value="<?php if ($ubytesout == 0) {
    } else {
      echo formatBytes($ubytesin, 2);
    } ?> / <?php if ($ubytesout == 0) {
    } else {
          echo formatBytes($ubytesout, 2);
    } ?>" disabled></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_time_limit ?></td><td><input id="timelimit" class="form-control" type="text" size="4" autocomplete="off" name="timelimit" value="<?php if ($utimelimit == "1s" || $utimelimit == "00:00:01") {echo "";} else {echo htmlspecialchars($utimelimit, ENT_QUOTES, 'UTF-8');} ?>"></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_data_limit ?></td><td>
      <div class="input-group">
        <div class="input-group-10 col-box-9">
        <input class="group-item group-item-l" type="number" min="0" max="9999" id="datalimit" name="datalimit" value="<?= htmlspecialchars((string)$udatalimit, ENT_QUOTES, 'UTF-8'); ?>">
      </div>
          <div class="input-group-2 col-box-3">
              <select style="padding: 4.2px;" class="group-item group-item-r" id="mbgb" name="mbgb" required="1">
				        <option value="<?php if ($MG == "MB") {echo "1048576";  } elseif ($MG == "GB") {echo "1073741824";  } ?>"><?= htmlspecialchars($MG, ENT_QUOTES, 'UTF-8'); ?></option>
				        <option value="1048576">MB</option>
				        <option value="1073741824">GB</option>
			        </select>
          </div>
      </div>
    </td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_tcomment ?></td><td><input class="form-control" type="text" id="comment" autocomplete="off" name="comment" title="No special characters" value="<?= htmlspecialchars((string)$ucomment, ENT_QUOTES, 'UTF-8'); ?>" <?= $commt ?>><input type="hidden" name="h_comment" value="<?= htmlspecialchars((string)$ucomment, ENT_QUOTES, 'UTF-8'); ?>"></td>
  </tr>
  <tr <?= isset($display) ? $display : ''; ?>>
    <td class="align-middle"><?= $_tcomment2 ?></td><td><input class="form-control" type="<?= $comment2t ;?>" id="comment2" autocomplete="off" name="comment2" title="No special characters" value="<?= isset($ucomment2) ? htmlspecialchars((string)$ucomment2, ENT_QUOTES, 'UTF-8') : ''; ?>"></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_price ?></td><td><input class="form-control" id="price" type="text" value="<?php if ((float)$getprice == 0) {
      } else {
        if (in_array($currency, $cekindo['indo'], true)) {
          echo htmlspecialchars($currency . " " . number_format((float)$getprice, 0, ",", "."), ENT_QUOTES, 'UTF-8');
        } else {
          echo htmlspecialchars($currency . " " . number_format((float)$getprice), ENT_QUOTES, 'UTF-8');
        }
      } ?>" disabled></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_selling_price ?></td><td><input class="form-control" id="sprice" type="text" value="<?php if ((float)$getsprice == 0) {
      } else {
        if (in_array($currency, $cekindo['indo'], true)) {
          echo htmlspecialchars($currency . " " . number_format((float)$getsprice, 0, ",", "."), ENT_QUOTES, 'UTF-8');
        } else {
          echo htmlspecialchars($currency . " " . number_format((float)$getsprice), ENT_QUOTES, 'UTF-8');
        }
      } ?>" disabled></td>
  </tr>
  <?php if ($getvalid != "") { ?>
  <tr>
    <td class="align-middle"><?= $_validity ?></td><td><input class="form-control" type="text" id="validity" value="<?= htmlspecialchars($getvalid, ENT_QUOTES, 'UTF-8'); ?>" disabled></td>
  </tr>
  <?php
} else {
} ?>
  <tr>
    <td colspan="2">
      <p style="padding:0px 5px;">
        <?= $_format_time_limit ?>
      </p>
    </td>
  </tr>
</table>
</form>
</div>
</div>
</div>
</div>