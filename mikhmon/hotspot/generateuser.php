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

ini_set('max_execution_time', 600);

if (!isset($_SESSION["mikhmon"])) {
	header("Location:../admin.php?id=login");
} else {
// time zone
if (!empty($_SESSION['timezone'])) {
	@date_default_timezone_set((string)$_SESSION['timezone']);
}

    require_once __DIR__ . '/../include/voucher_request.php';
    include_once(__DIR__ . '/../include/ros_version.php');
    $isVoucherResultRequest = isLocalVoucherResultRequest($_SERVER['REQUEST_METHOD'], $_GET);
    $ngwGenSessionDirty = false;
    $ngwSetGenSession = function($fn) use (&$ngwGenSessionDirty) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $fn();
        $ngwGenSessionDirty = true;
    };
    if (!$isVoucherResultRequest && empty($API->is_virtual) && !empty($API->connected) && empty($_SESSION['ngw_ros7_synced'][$session])) {
        if (detectRouterOSMajorVersion($API) === 7) {
            syncOutdatedRos7ProfilesAndComments($API, false);
        }
        $ngwSetGenSession(function() use ($session) {
            $_SESSION['ngw_ros7_synced'][$session] = time();
        });
    }
    // Keep server/profile choices isolated to the selected router.
    $voucherCacheKey = (string)$session;
	$genprof = isset($_GET['genprof']) ? (string)$_GET['genprof'] : '';
	if (!$isVoucherResultRequest && $genprof != "") {
		$getprofile = $API->comm("/ip/hotspot/user/profile/print", array(
			"?name" => "$genprof",
		));
		$ponlogin = (is_array($getprofile) && isset($getprofile[0]['on-login'])) ? (string)$getprofile[0]['on-login'] : '';
		$ponParts = explode(",", $ponlogin);
		$getprice = isset($ponParts[2]) ? $ponParts[2] : '0';
		if ($getprice == "0") {
			$getprice = "";
		}

		$getvalid = isset($ponParts[3]) ? $ponParts[3] : '';

		$getlocku = isset($ponParts[6]) ? $ponParts[6] : '';
		if ($getlocku == "") {
			$getlocku = "Disable";
		}

		if (in_array($currency, $cekindo['indo'], true)) {
			$getprice = $currency . " " . number_format((float)$getprice, 0, ",", ".");
		} else {
			$getprice = $currency . " " . number_format((float)$getprice);
		}
		$ValidPrice = "<b>Validity : " . htmlspecialchars($getvalid, ENT_QUOTES, 'UTF-8') . " | Price : " . htmlspecialchars($getprice, ENT_QUOTES, 'UTF-8') . " | Lock User : " . htmlspecialchars($getlocku, ENT_QUOTES, 'UTF-8') . "</b>";
	} else {
	}

    // Cache the hotspot server list on normal page loads. Reuse it on form POSTs
    // and result rendering instead of making unnecessary API calls.
    if (($isVoucherResultRequest || isset($_POST['qty'])) && isset($_SESSION['voucher_generation_cache'][$voucherCacheKey]['servers']) && is_array($_SESSION['voucher_generation_cache'][$voucherCacheKey]['servers'])) {
        $srvlist = $_SESSION['voucher_generation_cache'][$voucherCacheKey]['servers'];
    } elseif (!$isVoucherResultRequest) {
        $srvlist = $API->comm("/ip/hotspot/print");
        if (is_array($srvlist)) {
            $ngwSetGenSession(function() use ($voucherCacheKey, $srvlist) {
                $_SESSION['voucher_generation_cache'][$voucherCacheKey]['servers'] = $srvlist;
            });
        }
    } else {
        $srvlist = array();
    }

    // Generation now uses short authenticated JSON requests, never one long POST.
    if (isset($_POST['qty'])) {
        if ($ngwGenSessionDirty && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        echo '<div class="alert alert-warning">Reload this page and enable JavaScript to generate vouchers in batches.</div>';
        return;
    }
    if (!empty($ngwPreIssuedVoucherBatchId) && is_string($ngwPreIssuedVoucherBatchId)) {
        $voucherBatchId = $ngwPreIssuedVoucherBatchId;
    } else {
        $voucherBatchId = bin2hex(random_bytes(16));
        $ngwSetGenSession(function() use ($voucherBatchId, $session) {
            if (empty($_SESSION['voucher_batch_csrf'])) {
                $_SESSION['voucher_batch_csrf'] = bin2hex(random_bytes(32));
            }
            if (!isset($_SESSION['voucher_issued_jobs']) || !is_array($_SESSION['voucher_issued_jobs'])) {
                $_SESSION['voucher_issued_jobs'] = array();
            }
            $_SESSION['voucher_issued_jobs'][$voucherBatchId] = array(
                'router' => (string)$session,
                'issued_at' => time(),
            );
            if (count($_SESSION['voucher_issued_jobs']) > 30) {
                $_SESSION['voucher_issued_jobs'] = array_slice($_SESSION['voucher_issued_jobs'], -30, 30, true);
            }
        });
    }

    if ($isVoucherResultRequest) {
        $getprofile = (isset($_SESSION['voucher_generation_cache'][$voucherCacheKey]['profiles']) && is_array($_SESSION['voucher_generation_cache'][$voucherCacheKey]['profiles']))
            ? $_SESSION['voucher_generation_cache'][$voucherCacheKey]['profiles']
            : array();
    } else {
        $getprofile = $API->comm("/ip/hotspot/user/profile/print");
        if (is_array($getprofile)) {
            $ngwSetGenSession(function() use ($voucherCacheKey, $getprofile) {
                $_SESSION['voucher_generation_cache'][$voucherCacheKey]['profiles'] = $getprofile;
            });
        }
    }
    if ($ngwGenSessionDirty && session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (isset($_SESSION['voucher_generation_cache'][$voucherCacheKey]['summary'])) {
        $lastVoucherSummary = $_SESSION['voucher_generation_cache'][$voucherCacheKey]['summary'];
    } else {
        include_once('./voucher/temp.php');
        $lastVoucherSummary = isset($genu) ? decrypt($genu) : '';
    }
	$genuser = explode("-", $lastVoucherSummary);
	$genuser1 = explode("~", $lastVoucherSummary);
	$umode = $genuser[0];
	$ucode = $genuser[1];
	$udate = $genuser[2];
	$uprofile = $genuser1[1];
	$uvalid = $genuser1[2];
	$ucommt = $genuser[3];
	if ($uvalid == "") {
		$uvalid = "-";
	} else {
		$uvalid = $uvalid;
	}
	$uprice = explode("!",$genuser1[3])[0];
	if ($uprice == "0") {
		$uprice = "-";
	} else {
		$uprice = $uprice;
	}
	$suprice = explode("!",$genuser1[3])[1];
	if ($suprice == "0") {
		$suprice = "-";
	} else {
		$suprice = $suprice;
	}
	$utlimit = $genuser1[4];
	if ($utlimit == "0") {
		$utlimit = "-";
	} else {
		$utlimit = $utlimit;
	}
	$udlimit = $genuser1[5];
	if ($udlimit == "0") {
		$udlimit = "-";
	} else {
		$udlimit = formatBytes($udlimit, 2);
	}
	$ulock = $genuser1[6];
	//$urlprint = "$umode-$ucode-$udate-$ucommt";
	$urlprint = explode("|", $lastVoucherSummary)[0];
	if (in_array($currency, $cekindo['indo'], true)) {
		$uprice = $currency . " " . number_format((float)$uprice, 0, ",", ".");
		$suprice = $currency . " " . number_format((float)$suprice, 0, ",", ".");
	} else {
		$uprice = $currency . " " . number_format((float)$uprice);
		$suprice = $currency . " " . number_format((float)$suprice);

	}
	$udatalimit = '';

}
?>
<div class="row">
	
<div class="col-8">
<div class="card box-bordered">
	<div class="card-header">
	<h3><i class="fa fa-user-plus"></i> <?= $_generate_user ?> <small id="loader" style="display: none;" ><i><i class='fa fa-circle-o-notch fa-spin'></i> <?= $_processing ?> </i></small></h3> 
	</div>
	<div class="card-body">
<form id="voucher-generate-form" data-no-loader autocomplete="off" method="post" action="./?hotspot-user=generate&amp;session=<?= htmlspecialchars(rawurlencode($session), ENT_QUOTES, 'UTF-8') ?>">
	<div>
		<?php if (!empty($_SESSION['ubp'])) {
		echo "    <a class='btn bg-warning' href='./?hotspot=users&profile=" . rawurlencode((string)$_SESSION['ubp']) . "&session=" . rawurlencode((string)$session) . "'> <i class='fa fa-close'></i> ".$_close."</a>";
	} elseif (isset($_SESSION['vcr']) && $_SESSION['vcr'] == "active") {
		echo "    <a class='btn bg-warning' href='./?hotspot=users-by-profile&session=" . rawurlencode((string)$session) . "'> <i class='fa fa-close'></i> ".$_close."</a>";
	} else {
		echo "    <a class='btn bg-warning' href='./?hotspot=users&profile=all&session=" . rawurlencode((string)$session) . "'> <i class='fa fa-close'></i> ".$_close."</a>";
	}

	$ngwGenProfTarget = !empty($_SESSION['ubp']) ? (string)$_SESSION['ubp'] : 'all';
	?>
	<a class="btn bg-pink" title="<?= htmlspecialchars('Open User List by Profile ' . $ngwGenProfTarget, ENT_QUOTES, 'UTF-8'); ?>" href="./?hotspot=users&amp;profile=<?= htmlspecialchars(rawurlencode($ngwGenProfTarget), ENT_QUOTES, 'UTF-8'); ?>&amp;session=<?= htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8'); ?>"> <i class="fa fa-users"></i> <?= $_user_list ?></a>
    <button type="submit" id="voucher-generate-btn" name="save" class="btn bg-primary" title="Generate User"> <i class="fa fa-save"></i> <?= $_generate ?></button>
</div>
<div id="voucher-batch-panel" class="ngw-gen-panel ngw-gen-hidden" hidden style="display:none;">
  <div id="voucher-batch-status" class="ngw-gen-status" role="status" aria-live="polite">
    <span class="ngw-gen-status-main">
      <i id="voucher-batch-icon" class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i>
      <span id="voucher-batch-text"></span>
    </span>
    <span id="voucher-batch-pct" class="ngw-gen-status-pct"></span>
  </div>
  <progress id="voucher-batch-progress" class="ngw-gen-progress" value="0" max="100"></progress>
</div>
<div id="voucher-batch-actions" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
  <button type="button" id="voucher-batch-resume" class="btn bg-warning ngw-gen-hidden" hidden style="display:none;"><i class="fa fa-refresh"></i> <?= ($langid === 'bn') ? 'ব্যাচ জেনারেশন পুনরায় শুরু করুন' : 'Resume this batch'; ?></button>
  <a id="voucher-batch-reload" href="./?hotspot-user=generate&amp;session=<?= htmlspecialchars(rawurlencode($session), ENT_QUOTES, 'UTF-8') ?>" class="btn bg-secondary ngw-gen-hidden" hidden style="display:none;"><i class="fa fa-repeat"></i> <?= ($langid === 'bn') ? 'পেজ রিলোড করুন' : 'Reload Page'; ?></a>
</div>
<noscript><p><?= ($langid === 'bn') ? 'ভাউচার জেনারেট করতে জাভাস্ক্রিপ্ট চালু করুন।' : 'Enable JavaScript to generate vouchers.'; ?></p></noscript>
<?php if ($isVoucherResultRequest && isset($_SESSION['voucher_generation_cache'][$voucherCacheKey]['completed'])) { ?>
<div class="alert alert-success"><?= (int)$_SESSION['voucher_generation_cache'][$voucherCacheKey]['completed'] ?> <?= ($langid === 'bn') ? 'টি ভাউচার সফলভাবে জেনারেট হয়েছে।' : 'vouchers generated successfully.'; ?></div>
<?php } ?>
<table class="table">
  <tr>
    <td class="align-middle"><?= $_qty ?></td><td><div><input class="form-control " type="number" name="qty" min="1" max="500" value="1" required="1"></div></td>
  </tr>
  <tr>
    <td class="align-middle"><?= isset($_server) ? $_server : 'Server'; ?></td>
    <td>
		<select class="form-control " name="server" required="1">
			<option>all</option>
				<?php $TotalReg = is_array($srvlist) ? count($srvlist) : 0;
			for ($i = 0; $i < $TotalReg; $i++) {
				echo "<option>" . $srvlist[$i]['name'] . "</option>";
			}
			?>
		</select>
	</td>
	</tr>
	<tr>
    <td class="align-middle"><?= $_user_mode ?></td><td>
			<select class="form-control " onchange="defUserl();" id="user" name="user" required="1">
				<option value="up"><?= $_user_pass ?></option>
				<option value="vc"><?= $_user_user ?></option>
			</select>
		</td>
	</tr>
  <tr>
    <td class="align-middle"><?= $_user_length ?></td><td>
      <select class="form-control " id="userl" name="userl" required="1">
        <option>4</option>
				<option>3</option>
				<option>4</option>
				<option>5</option>
				<option>6</option>
				<option>7</option>
				<option>8</option>
			</select>
    </td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_prefix ?></td><td><input class="form-control " type="text" size="6" maxlength="6" autocomplete="off" name="prefix" value=""></td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_character ?></td><td>
      <select class="form-control " name="char" required="1">
				<option id="lower" style="display:block;" value="lower"><?= $_random ?> abcd</option>
				<option id="upper" style="display:block;" value="upper"><?= $_random ?> ABCD</option>
				<option id="upplow" style="display:block;" value="upplow"><?= $_random ?> aBcD</option>
				<option id="lower1" style="display:none;" value="lower"><?= $_random ?> abcd2345</option>
				<option id="upper1" style="display:none;" value="upper"><?= $_random ?> ABCD2345</option>
				<option id="upplow1" style="display:none;" value="upplow"><?= $_random ?> aBcD2345</option>
				<option id="mix" style="display:block;" value="mix"><?= $_random ?> 5ab2c34d</option>
				<option id="mix1" style="display:block;" value="mix1"><?= $_random ?> 5AB2C34D</option>
				<option id="mix2" style="display:block;" value="mix2"><?= $_random ?> 5aB2c34D</option>
				<option id="num" style="display:none;" value="num"><?= $_random ?> 1234</option>
			</select>
    </td>
  </tr>
  <tr>
    <td class="align-middle"><?= $_profile ?></td><td>
			<select class="form-control " onchange="GetVP();" id="uprof" name="profile" required="1">
				<?php if ($genprof != "") {
				echo "<option>" . htmlspecialchars($genprof, ENT_QUOTES, 'UTF-8') . "</option>";
			} else {
			}
			$TotalReg = is_array($getprofile) ? count($getprofile) : 0;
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
    <td class="align-middle"><?= $_time_limit ?></td><td><input class="form-control " type="text" size="4" autocomplete="off" name="timelimit" value=""></td>
  </tr>
	<tr>
    <td class="align-middle"><?= $_data_limit ?></td><td>
      <div class="input-group">
      	<div class="input-group-10 col-box-9">
        	<input class="group-item group-item-l" type="number" min="0" max="9999" name="datalimit" value="<?= $udatalimit; ?>">
    	</div>
          <div class="input-group-2 col-box-3">
              <select style="padding:4.2px;" class="group-item group-item-r" name="mbgb" required="1">
				        <option value=1048576>MB</option>
				        <option value=1073741824>GB</option>
			        </select>
          </div>
      </div>
    </td>
  </tr>
	<tr>
    <td class="align-middle"><?= $_comment ?></td><td><input class="form-control " type="text" title="No special characters" id="comment" autocomplete="off" name="adcomment" value=""></td>
  </tr>
   <tr >
    <td  colspan="4" class="align-middle w-12"  id="GetValidPrice">
    	<?php if ($genprof != "") {
					echo $ValidPrice;
				} ?>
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
			<h3><i class="fa fa-ticket"></i> <?= $_last_generate ?></h3>
		</div>
		<div class="card-body">
<table class="table table-bordered">
  <tr>
  	<td><?= $_generate_code ?></td><td><?= $ucode ?></td>
  </tr>
  <tr>
  	<td><?= $_date ?></td><td><?= $udate ?></td>
  </tr>
  <tr>
  	<td><?= $_profile ?></td><td><?= $uprofile ?></td>
  </tr>
  <tr>
  	<td><?= $_validity ?></td><td><?= $uvalid ?></td>
  <tr>
  	<td><?= $_time_limit ?></td><td><?= $utlimit ?></td>
  </tr>
  <tr>
  	<td><?= $_data_limit ?></td><td><?= $udlimit ?></td>
  </tr>
  <tr>
  	<td><?= $_price ?></td><td><?= $uprice ?></td>
  </tr>
  <tr>
  	<td><?= $_selling_price ?></td><td><?= $suprice ?></td>
  </tr>
  <tr>
  	<td><?= $_lock_user ?></td><td><?= $ulock ?></td>
  </tr>
  <tr>
    <td colspan="2">
		<p style="padding:0px 5px;">
      <?= $_format_time_limit ?>
    </p>
    <p style="padding:0px 5px;">
      <?= $_details_add_user ?>
    </p>
    </td>
  </tr>
</table>
</div>
</div>
</div>
<script>
// get valid $ price
function GetVP(){
  var prof = document.getElementById('uprof').value;
  $("#GetValidPrice").load("./process/getvalidprice.php?name="+encodeURIComponent(prof)+"&session=<?= rawurlencode((string)$session); ?> #getdata");
} 
</script>
</div>

<script>
window.ngwVoucherBatch = <?= json_encode(array('router'=>(string)$session, 'csrf'=>$_SESSION['voucher_batch_csrf'], 'job'=>$voucherBatchId, 'lang'=>isset($langid) ? $langid : 'en'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="./js/voucher-batch.js?v=20261226a"></script>
