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
	echo '
<html>
<head><title>403 Forbidden</title></head>
<body bgcolor="white">
<center><h1>403 Forbidden</h1></center>
<hr><center>nginx/1.14.0</center>
</body>
</html>
';
} else {
	include_once('./include/ros_version.php');
	include_once('./include/reseller_acl.php');
	$routerOsMajor = detectRouterOSMajorVersion($API);
	$routerClockRow = array();
	if ($routerOsMajor === 7) {
		$routerClock = $API->comm("/system/clock/print");
		$routerClockRow = (is_array($routerClock) && isset($routerClock[0]) && is_array($routerClock[0])) ? $routerClock[0] : array();
	}

	if ((isset($_GET['migrate-ros7']) && $_GET['migrate-ros7'] == '1') || (isset($_GET['sync_ros7']) && $_GET['sync_ros7'] == '1')) {
		requireResellerPermission('edit_profile', './?hotspot=user-profiles&session=' . rawurlencode((string)$session));
		syncOutdatedRos7ProfilesAndComments($API, true);
		if (session_status() !== PHP_SESSION_ACTIVE) {
			@session_start();
		}
		$_SESSION['ngw_ros7_synced'][$session] = time();
		session_write_close();
		echo "<script>window.location='./?hotspot=user-profiles&session=" . rawurlencode((string)$session) . "'</script>";
		exit;
	}

	if (empty($API->is_virtual) && !empty($API->connected) && $routerOsMajor === 7 && empty($_SESSION['ngw_ros7_synced'][$session])) {
		syncOutdatedRos7ProfilesAndComments($API, false);
		if (session_status() !== PHP_SESSION_ACTIVE) {
			@session_start();
		}
		$_SESSION['ngw_ros7_synced'][$session] = time();
		session_write_close();
	}

// get user profile
	$getprofile = $API->comm("/ip/hotspot/user/profile/print");
	$TotalReg = is_array($getprofile) ? count($getprofile) : 0;
// count user profile
	$countprofile = $TotalReg;
// count hotspot users per profile in a single pass
	$profileUserCounts = array();
	$allProfileUsers = $API->comm("/ip/hotspot/user/print");
	if (is_array($allProfileUsers)) {
		foreach ($allProfileUsers as $pUserRow) {
			if (!is_array($pUserRow)) {
				continue;
			}
			$uNameChk = isset($pUserRow['name']) ? (string)$pUserRow['name'] : '';
			if ($uNameChk === 'default-trial') {
				continue;
			}
			$uProfKey = (isset($pUserRow['profile']) && $pUserRow['profile'] !== '') ? (string)$pUserRow['profile'] : 'default';
			if (!isset($profileUserCounts[$uProfKey])) {
				$profileUserCounts[$uProfKey] = 0;
			}
			$profileUserCounts[$uProfKey]++;
		}
	}
}
?>
<div class="row">
<div class="col-12">
<div class="card">
<div class="card-header align-middle">
    <h3><i class=" fa fa-pie-chart"></i> <?= $_user_profile ?>
    <span style="font-size:12px; opacity:0.85; font-weight:normal;">(<?php
      if ($countprofile < 2) {
        echo (int)$countprofile . ($langid === 'bn' ? ' টি আইটেম' : ' item');
      } else {
        echo (int)$countprofile . ($langid === 'bn' ? ' টি আইটেম' : ' items');
      }
    ?>)</span>
    <?php if (hasResellerPermission('add_profile')) { ?>
    &nbsp; | &nbsp; <a href="./?user-profile=add&amp;session=<?= htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8'); ?>" title="<?= $_add ?>"><i class="fa fa-user-plus"></i> <?= $_add ?></a>
    <?php } ?>
    <?php if (hasResellerPermission('edit_profile')) { ?>
    &nbsp; | &nbsp; <a href="./?hotspot=user-profiles&amp;migrate-ros7=1&amp;session=<?= htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8'); ?>" title="<?= ($langid === 'bn') ? 'ROS6/ROS7 মেয়াদ স্ক্রিপ্ট সিঙ্ক করুন' : 'Sync Universal ROS6/ROS7 Expiry Scripts'; ?>"><i class="fa fa-refresh"></i> <?= ($langid === 'bn') ? 'ROS6/ROS7 মেয়াদ সিঙ্ক' : 'Sync ROS6/ROS7 Expiry'; ?></a>
    <?php } ?>
	</h3>
</div>
<!-- /.card-header -->
<div class="card-body">
<div class="overflow box-bordered" style="max-height: 75vh"> 			   
<table id="tFilter" class="table table-bordered table-hover text-nowrap">
  <thead>
  <tr> 
		<th style="width:1%; text-align:center;" class="align-middle"><?= ($langid === 'bn') ? 'অ্যাকশন' : 'Action'; ?></th>
		<th class="align-middle"><?= $_name ?></th>
		<th class="align-middle"><?= ($langid === 'bn') ? 'শেয়ার্ড<br>ইউজার' : 'Shared<br>Users'; ?></th>
		<th class="align-middle"><?= ($langid === 'bn') ? 'রেট<br>লিমিট' : 'Rate<br>Limit'; ?></th>
		<th class="align-middle"><?= $_expired_mode ?></th>
		<th class="align-middle"><?= $_validity ?></th>
		<th class="text-right align-middle" > <?= $_price." ".$currency; ?></th>
		<th class="text-right align-middle" style="width:74px; max-width:86px; white-space:normal; line-height:1.15; font-size:11px;"> <?= $_selling_price." ".$currency; ?></th>
		<th class="text-center align-middle" style="width:70px; max-width:82px; white-space:normal; line-height:1.15; font-size:11px;"><?= ($langid === 'bn') ? 'ইউজার' : 'Users'; ?></th>
		<th class="align-middle"><?= $_lock_user ?></th>
    </tr>
  </thead>
  <tbody>
<?php

for ($i = 0; $i < $TotalReg; $i++) {

	$profiledetalis = $getprofile[$i];
	$pid = isset($profiledetalis['.id']) ? $profiledetalis['.id'] : '';
	$pname = isset($profiledetalis['name']) ? (string)$profiledetalis['name'] : '';
	$psharedu = isset($profiledetalis['shared-users']) ? $profiledetalis['shared-users'] : '';
	$pratelimit = isset($profiledetalis['rate-limit']) ? $profiledetalis['rate-limit'] : '';
	$ponlogin = isset($profiledetalis['on-login']) ? (string)$profiledetalis['on-login'] : '';
	$profUserCount = isset($profileUserCounts[$pname]) ? (int)$profileUserCounts[$pname] : 0;
	$getmonexpired = $API->comm("/system/scheduler/print", array(
    "?name" => "$pname",
  ));
  $monexpired = (is_array($getmonexpired) && isset($getmonexpired[0]) && is_array($getmonexpired[0])) ? $getmonexpired[0] : array();
  $monid = isset($monexpired['.id']) ? $monexpired['.id'] : '';
	$pmon = isset($monexpired['name']) ? $monexpired['name'] : '';
	$chkpmon = isset($monexpired['disabled']) ? $monexpired['disabled'] : '';
	if(empty($pmon) || $chkpmon == "true"){$moncolor = "text-orange";}else{$moncolor = "text-green";}
	echo "<tr>";
	?>
  <?php
  $canDelProf = hasResellerPermission('delete_profile');
  $canViewProfUsers = hasResellerPermission('view_users');
  $canEditProf = hasResellerPermission('edit_profile');
  ?>
  <td style='text-align:center; white-space:nowrap; width:1%;'>
  <?php if ($canDelProf || $canViewProfUsers || $canEditProf) {
    if ($profUserCount > 0) {
      $delProfMsg = ($langid === 'bn')
        ? ('আপনি কি প্রোফাইলটি ডিলিট করতে নিশ্চিত (' . $pname . ')? সতর্কতা: এই প্রোফাইলে বর্তমানে ' . $profUserCount . ' জন ইউজার রয়েছে!')
        : ('Are you sure to delete profile (' . $pname . ')? Warning: ' . $profUserCount . ' user(s) currently belong to this profile!');
    } else {
      $delProfMsg = ($langid === 'bn' ? 'আপনি কি প্রোফাইলটি ডিলিট করতে নিশ্চিত' : 'Are you sure to delete profile') . ' (' . $pname . ')?';
    }
    $delProfUrl = './?remove-user-profile=' . rawurlencode((string)$pid) . '&pname=' . rawurlencode((string)$pname) . '&session=' . rawurlencode((string)$session);
    $profUsersUrl = './?hotspot=users&profile=' . rawurlencode($pname) . '&session=' . rawurlencode((string)$session);
    $profEditUrl = './?user-profile=' . rawurlencode((string)$pid) . '&session=' . rawurlencode((string)$session);
  ?>
  <button type="button" class="ngw-dots-btn ngw-gl-raw" onclick="ngwToggleProfDropdown(event, this)"
    <?php if ($canDelProf) { ?>
    data-del-url="<?= htmlspecialchars($delProfUrl, ENT_QUOTES, 'UTF-8'); ?>"
    data-del-msg="<?= htmlspecialchars($delProfMsg, ENT_QUOTES, 'UTF-8'); ?>"
    <?php } ?>
    <?php if ($canViewProfUsers) { ?>
    data-users-url="<?= htmlspecialchars($profUsersUrl, ENT_QUOTES, 'UTF-8'); ?>"
    <?php } ?>
    <?php if ($canEditProf) { ?>
    data-edit-url="<?= htmlspecialchars($profEditUrl, ENT_QUOTES, 'UTF-8'); ?>"
    <?php } ?>
    title="<?= ($langid === 'bn') ? 'অ্যাকশন অপশন' : 'Action Options'; ?>"
    aria-haspopup="menu" aria-expanded="false"><i class="fa fa-ellipsis-v"></i></button>
  <?php } else { ?>
  <span style="opacity:0.4;">-</span>
  <?php } ?>
  </td>
	<?php
	echo "<td><i class='fa fa-ci fa-circle ".$moncolor."'></i> " . htmlspecialchars($pname, ENT_QUOTES, 'UTF-8') . "</td>";
//$profiledetalis = $ARRAY[$i];echo "<td>" . $profiledetalis['name'];echo "</td>";
	echo "<td>" . htmlspecialchars((string)$psharedu, ENT_QUOTES, 'UTF-8');
	echo "</td>";
	echo "<td>" . htmlspecialchars((string)$pratelimit, ENT_QUOTES, 'UTF-8');
	echo "</td>";

	echo "<td>";
	$getexpmode = explode(",", $ponlogin);
// get expired mode
	$expmode = isset($getexpmode[1]) ? $getexpmode[1] : '';
	if ($expmode == "rem") {
		echo ($langid === 'bn') ? "রিমুভ (Remove)" : "Remove";
	} elseif ($expmode == "ntf") {
		echo ($langid === 'bn') ? "নোটিশ (Notice)" : "Notice";
	} elseif ($expmode == "remc") {
		echo ($langid === 'bn') ? "রিমুভ ও রেকর্ড" : "Remove & Record";
	} elseif ($expmode == "ntfc") {
		echo ($langid === 'bn') ? "নোটিশ ও রেকর্ড" : "Notice & Record";
	} else {

	}
	echo "</td>";
	echo "<td>";
// get validity
	$getvalid = explode(",", $ponlogin);
	echo isset($getvalid[3]) ? htmlspecialchars((string)$getvalid[3], ENT_QUOTES, 'UTF-8') : '';

	echo "</td>";

	echo "<td style='text-align:right;'>";
// get price
	$getprice = explode(",", $ponlogin);
	$price = isset($getprice[2]) ? trim((string)$getprice[2]) : '';
	if ($price == "" || $price == "0") {
		echo "";
	} else {
		if (in_array($currency, $cekindo['indo'], true)) {
			echo number_format((float)$price, 0, ",", ".");
		} else {
			echo number_format((float)$price, 2);
		}
	}

	echo "</td>";
	echo "<td style='text-align:right; width:74px; max-width:86px; font-variant-numeric:tabular-nums; padding-left:4px; padding-right:6px;'>";
// get selling price (compact column)
	$getsprice = explode(",", $ponlogin);
	$sprice = isset($getsprice[4]) ? trim((string)$getsprice[4]) : '';
	if ($sprice == "" || $sprice == "0") {
		echo "";
	} else {
		if (in_array($currency, $cekindo['indo'], true)) {
			echo number_format((float)$sprice, 0, ",", ".");
		} else {
			echo number_format((float)$sprice, 2);
		}
	}

	echo "</td>";
	$userBadgeClass = $profUserCount > 0 ? 'bg-primary' : 'bg-grey';
	echo "<td style='text-align:center; width:70px; max-width:82px; font-variant-numeric:tabular-nums; padding-left:4px; padding-right:4px;'>";
	if (hasResellerPermission('view_users')) {
		echo "<a href='./?hotspot=users&profile=" . rawurlencode($pname) . "&session=" . rawurlencode((string)$session) . "' class='" . $userBadgeClass . "' title='" . htmlspecialchars(($langid === 'bn' ? 'প্রোফাইল অনুযায়ী ইউজার দেখুন: ' : 'View users in profile: ') . $pname, ENT_QUOTES, 'UTF-8') . "' style='display:inline-block; min-width:34px; padding:2px 7px; border-radius:4px; font-weight:700; font-size:12px; color:#fff; text-decoration:none;'>" . $profUserCount . "</a>";
	} else {
		echo "<span class='" . $userBadgeClass . "' style='display:inline-block; min-width:34px; padding:2px 7px; border-radius:4px; font-weight:700; font-size:12px; color:#fff;'>" . $profUserCount . "</span>";
	}
	echo "</td>";
	echo "<td>";

	$getgracep = explode(",", $ponlogin);
	$lockVal = isset($getgracep[6]) ? trim((string)$getgracep[6]) : '';
	if ($langid === 'bn') {
		echo ($lockVal === 'Enable') ? 'চালু (Enable)' : (($lockVal === 'Disable') ? 'বন্ধ (Disable)' : htmlspecialchars($lockVal, ENT_QUOTES, 'UTF-8'));
	} else {
		echo htmlspecialchars($lockVal, ENT_QUOTES, 'UTF-8');
	}
	echo "</td>";
	echo "</tr>";
}
?>
  </tbody>
</table>
</div>
</div>
</div>
</div>
</div>

<?php
$canAnyProfAction = (hasResellerPermission('delete_profile') || hasResellerPermission('view_users') || hasResellerPermission('edit_profile'));
if ($canAnyProfAction) {
?>
<div id="ngwProfFloatingMenu" class="ngw-floating-action-menu" role="menu">
  <?php if (hasResellerPermission('delete_profile')) { ?>
  <button type="button" id="ngwProfMenuDelBtn" class="ngw-floating-action-item is-danger ngw-gl-raw" role="menuitem">
    <i class="fa fa-trash"></i><span><?= ($langid === 'bn') ? 'রিমুভ' : 'Remove'; ?></span>
  </button>
  <?php } ?>
  <?php if (hasResellerPermission('view_users')) { ?>
  <a href="#" id="ngwProfMenuUsersBtn" class="ngw-floating-action-item ngw-gl-raw" role="menuitem">
    <i class="fa fa-users"></i><span><?= ($langid === 'bn') ? 'ইউজার' : 'Users'; ?></span>
  </a>
  <?php } ?>
  <?php if (hasResellerPermission('edit_profile')) { ?>
  <a href="#" id="ngwProfMenuEditBtn" class="ngw-floating-action-item is-info ngw-gl-raw" role="menuitem">
    <i class="fa fa-edit"></i><span><?= ($langid === 'bn') ? 'এডিট' : 'Edit'; ?></span>
  </a>
  <?php } ?>
</div>
<script>
(function() {
  var activeBtn = null;
  var curDelUrl = '';
  var curDelMsg = '';
  var menu = document.getElementById('ngwProfFloatingMenu');
  if (menu && menu.parentNode !== document.body) {
    document.body.appendChild(menu);
  }

  window.ngwCloseProfDropdowns = function() {
    if (menu) menu.style.display = 'none';
    if (activeBtn) {
      activeBtn.classList.remove('is-open');
      activeBtn.setAttribute('aria-expanded', 'false');
      activeBtn = null;
    }
  };

  window.ngwToggleProfDropdown = function(e, btn) {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }
    if (!menu || !btn) return;
    var wasSame = (menu.style.display === 'block' && activeBtn === btn);
    window.ngwCloseProfDropdowns();
    if (wasSame) return;

    curDelUrl = btn.getAttribute('data-del-url') || '';
    curDelMsg = btn.getAttribute('data-del-msg') || 'Delete profile?';
    var usersUrl = btn.getAttribute('data-users-url') || '';
    var editUrl = btn.getAttribute('data-edit-url') || '';

    var delEl = document.getElementById('ngwProfMenuDelBtn');
    if (delEl) delEl.style.display = curDelUrl ? 'flex' : 'none';

    var usersEl = document.getElementById('ngwProfMenuUsersBtn');
    if (usersEl) {
      if (usersUrl) {
        usersEl.href = usersUrl;
        usersEl.style.display = 'flex';
      } else {
        usersEl.style.display = 'none';
      }
    }

    var editEl = document.getElementById('ngwProfMenuEditBtn');
    if (editEl) {
      if (editUrl) {
        editEl.href = editUrl;
        editEl.style.display = 'flex';
      } else {
        editEl.style.display = 'none';
      }
    }

    if (menu.parentNode !== document.body) document.body.appendChild(menu);
    menu.style.visibility = 'hidden';
    menu.style.display = 'block';

    var rect = btn.getBoundingClientRect();
    var menuW = menu.offsetWidth || 156;
    var menuH = menu.offsetHeight || 114;
    var left = rect.left;
    if (left + menuW > window.innerWidth - 8) {
      left = Math.max(8, rect.right - menuW);
    }
    if (left + menuW > window.innerWidth - 8) {
      left = Math.max(8, window.innerWidth - menuW - 8);
    }
    var top = rect.bottom + 4;
    if (top + menuH > window.innerHeight - 8) {
      top = Math.max(8, rect.top - menuH - 4);
    }
    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
    menu.style.visibility = 'visible';
    activeBtn = btn;
    btn.classList.add('is-open');
    btn.setAttribute('aria-expanded', 'true');
  };

  var delBtnEl = document.getElementById('ngwProfMenuDelBtn');
  if (delBtnEl) {
    delBtnEl.addEventListener('click', function(ev) {
      ev.stopPropagation();
      var url = curDelUrl;
      var msg = curDelMsg;
      window.ngwCloseProfDropdowns();
      if (url && confirm(msg)) {
        if (typeof loadpage === 'function') loadpage(url);
        else window.location = url;
      }
    });
  }

  var usersBtnEl = document.getElementById('ngwProfMenuUsersBtn');
  if (usersBtnEl) {
    usersBtnEl.addEventListener('click', function() {
      window.ngwCloseProfDropdowns();
    });
  }

  var editBtnEl = document.getElementById('ngwProfMenuEditBtn');
  if (editBtnEl) {
    editBtnEl.addEventListener('click', function() {
      window.ngwCloseProfDropdowns();
    });
  }

  document.addEventListener('click', function(e) {
    if (!e.target.closest || (!e.target.closest('#ngwProfFloatingMenu') && !e.target.closest('.ngw-dots-btn'))) {
      window.ngwCloseProfDropdowns();
    }
  });
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') window.ngwCloseProfDropdowns();
  });
  window.addEventListener('resize', window.ngwCloseProfDropdowns);
  window.addEventListener('scroll', window.ngwCloseProfDropdowns, true);
})();
</script>
<?php } ?>

