<?php
/*
 *  NextGan WiFi Solution — Add / Edit PPPoE Profile
 *  Supports Rate Limit (Rx/Tx), Local/Remote IP Pool, DNS, Only One,
 *  Profile-Level Expiry Mode & Validity (starts on first user connection),
 *  and Automatic MAC Address (Caller-ID) Lock.
 */
error_reporting(0);

if (!isset($_SESSION["mikhmon"])) {
  echo "<script>window.location='./admin.php?id=login'</script>";
  return;
}

include_once('./include/config.php');
include_once('./include/ros_version.php');
include_once('./include/reseller_acl.php');
include_once('./include/pppoe_helper.php');

requireResellerPermission('manage_pppoe_profiles', './?pppoe=profiles&session=' . rawurlencode((string)$session));

$isRouterConnected = (isset($API) && is_object($API) && !empty($API->connected));
$profileId = isset($_GET['id']) ? trim((string)$_GET['id']) : '';
$isEdit = ($profileId !== '');
$isBn = (isset($langid) && $langid === 'bn');
$pppoeProfCsrf = function_exists('ngwCsrfToken') ? ngwCsrfToken('ngw_csrf_token') : '';

// Fetch IP pools for dropdown
$pools = $isRouterConnected ? $API->comm("/ip/pool/print") : array();

$profileError = '';
$existingProfile = null;

if (!$isRouterConnected) {
  $profileError = $isBn
    ? 'রাউটার অফলাইন অথবা API পোর্ট ৮৭২৮ এ পৌঁছানো যাচ্ছে না।'
    : 'Router is offline or unreachable via API port 8728.';
} elseif ($isEdit) {
  $found = $API->comm("/ppp/profile/print", array("?.id" => $profileId));
  if (is_array($found) && !empty($found)) {
    $existingProfile = $found[0];
  } else {
    $profileError = $isBn ? 'রাউটারে এই পিপিপিওই প্রোফাইল পাওয়া যায়নি।' : 'PPPoE Profile not found on router.';
  }
}

// Handle Form Submission
if (isset($_POST['save_profile']) && $isRouterConnected) {
  $postedProfCsrf = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
  if (function_exists('ngwValidateCsrf') && !ngwValidateCsrf($postedProfCsrf, 'ngw_csrf_token')) {
    $profileError = $isBn ? 'সিকিউরিটি টোকেনের মেয়াদ শেষ বা অবৈধ। পেজ রিলোড করে আবার চেষ্টা করুন।' : 'Security token expired or invalid. Please reload the page and try again.';
  } else {
  $name = trim((string)$_POST['name']);
  $localAddress = trim((string)$_POST['local_address']);
  $remoteAddress = trim((string)$_POST['remote_address']);
  $rateLimit = trim((string)$_POST['rate_limit']);
  $dnsServer = trim((string)$_POST['dns_server']);
  $onlyOne = trim((string)$_POST['only_one']);
  $expMode = isset($_POST['exp_mode']) ? trim((string)$_POST['exp_mode']) : '0';
  if (!in_array($expMode, array('0', 'disable', 'remove'), true)) {
    $expMode = '0';
  }
  $validitySel = isset($_POST['validity']) ? trim((string)$_POST['validity']) : '';
  $customValidity = isset($_POST['custom_validity']) ? trim((string)$_POST['custom_validity']) : '';
  $rawValidity = ($validitySel === 'custom') ? $customValidity : $validitySel;
  $normValidity = ($expMode === '0') ? '' : ngwNormalizePppoeValidity($rawValidity);
  $macLock = (isset($_POST['mac_lock']) && ($_POST['mac_lock'] === 'Enable' || $_POST['mac_lock'] === '1'));

  $existingMeta = $isEdit ? ngwParsePppoeProfileComment(isset($existingProfile['comment']) ? $existingProfile['comment'] : '') : array('note' => '');

  if ($name === '') {
    $profileError = $isBn ? 'প্রোফাইল নাম দেওয়া আবশ্যক।' : 'Profile name is required.';
  } elseif ($expMode !== '0' && $normValidity === '') {
    $profileError = $isBn
      ? 'এক্সপায়ার্ড মোড চালু থাকলে মেয়াদ (যেমন 30d বা 1m) দেওয়া আবশ্যক।'
      : 'Validity duration (e.g. 30d, 15d, 1m) is required when Expired Mode is enabled.';
  } else {
    if (!$isEdit) {
      $dup = $API->comm("/ppp/profile/print", array("?name" => $name));
      if (is_array($dup) && !empty($dup)) {
        $profileError = $isBn ? 'এই নামে ইতিমধ্যে একটি প্রোফাইল রয়েছে।' : 'Profile with this name already exists.';
      }
    }

    if ($profileError === '') {
      $profComment = ngwBuildPppoeProfileComment($expMode, $normValidity, $macLock, isset($existingMeta['note']) ? $existingMeta['note'] : '');
      $onUpScript = ngwBuildPppoeProfileOnUpScript($expMode, $normValidity, $macLock);

      $profileData = array(
        'name'     => $name,
        'only-one' => $onlyOne !== '' ? $onlyOne : 'yes',
        'comment'  => $profComment,
        'on-up'    => $onUpScript,
      );
      if ($localAddress !== '') {
        $profileData['local-address'] = $localAddress;
      }
      if ($remoteAddress !== '') {
        $profileData['remote-address'] = $remoteAddress;
      }
      if ($rateLimit !== '') {
        $profileData['rate-limit'] = $rateLimit;
      }
      if ($dnsServer !== '') {
        $profileData['dns-server'] = $dnsServer;
      }

      if ($isEdit) {
        $profileData['.id'] = $existingProfile['.id'];
        $res = $API->comm("/ppp/profile/set", $profileData);
        if (is_array($res) && (isset($res['!trap']) || isset($res['!fatal']))) {
          $profileError = 'Failed to update PPPoE profile: ' . (isset($res['!trap'][0]['message']) ? $res['!trap'][0]['message'] : 'MikroTik error');
        } else {
          if ($localAddress === '' && !empty($existingProfile['local-address'])) {
            $API->comm("/ppp/profile/unset", array(".id" => $existingProfile['.id'], "value-name" => "local-address"));
          }
          if ($remoteAddress === '' && !empty($existingProfile['remote-address'])) {
            $API->comm("/ppp/profile/unset", array(".id" => $existingProfile['.id'], "value-name" => "remote-address"));
          }
          if ($rateLimit === '' && !empty($existingProfile['rate-limit'])) {
            $API->comm("/ppp/profile/unset", array(".id" => $existingProfile['.id'], "value-name" => "rate-limit"));
          }
          if ($dnsServer === '' && !empty($existingProfile['dns-server'])) {
            $API->comm("/ppp/profile/unset", array(".id" => $existingProfile['.id'], "value-name" => "dns-server"));
          }
          ngwRecordActivity('pppoe_profile_updated', array('router' => $session, 'profile' => $name, 'validity' => $normValidity, 'mac_lock' => $macLock ? 'Enable' : 'Disable'));
          echo "<script>window.location='./?pppoe=profiles&session=" . urlencode($session) . "&msg=updated';</script>";
          exit;
        }
      } else {
        $res = $API->comm("/ppp/profile/add", $profileData);
        if (is_array($res) && (isset($res['!trap']) || isset($res['!fatal']))) {
          $profileError = 'Failed to create PPPoE profile: ' . (isset($res['!trap'][0]['message']) ? $res['!trap'][0]['message'] : 'MikroTik error');
        } else {
          ngwRecordActivity('pppoe_profile_created', array('router' => $session, 'profile' => $name, 'validity' => $normValidity, 'mac_lock' => $macLock ? 'Enable' : 'Disable'));
          echo "<script>window.location='./?pppoe=profiles&session=" . urlencode($session) . "&msg=created';</script>";
          exit;
        }
      }
    }
  }
  }
}

// Current values
$valName = $isEdit ? (isset($existingProfile['name']) ? $existingProfile['name'] : '') : '';
$valLocal = $isEdit ? (isset($existingProfile['local-address']) ? $existingProfile['local-address'] : '') : '';
$valRemote = $isEdit ? (isset($existingProfile['remote-address']) ? $existingProfile['remote-address'] : '') : '';
$valRate = $isEdit ? (isset($existingProfile['rate-limit']) ? $existingProfile['rate-limit'] : '') : '';
$valDns = $isEdit ? (isset($existingProfile['dns-server']) ? $existingProfile['dns-server'] : '') : '';
$valOnlyOne = $isEdit ? (isset($existingProfile['only-one']) ? $existingProfile['only-one'] : 'yes') : 'yes';

$parsedProfMeta = $isEdit ? ngwParsePppoeProfileComment(isset($existingProfile['comment']) ? $existingProfile['comment'] : '') : array('exp_mode' => '0', 'validity' => '', 'mac_lock' => false);
$valExpMode = isset($_POST['exp_mode']) ? $_POST['exp_mode'] : $parsedProfMeta['exp_mode'];
$valValidity = isset($_POST['validity']) ? $_POST['validity'] : $parsedProfMeta['validity'];
$valCustomValidity = isset($_POST['custom_validity']) ? $_POST['custom_validity'] : '';
$valMacLock = isset($_POST['mac_lock']) ? ($_POST['mac_lock'] === 'Enable') : !empty($parsedProfMeta['mac_lock']);

$knownPresets = array('1d', '5d', '7d', '10d', '15d', '30d', '1m');
$isCustomVal = ($valValidity !== '' && !in_array($valValidity, $knownPresets, true));
if ($isCustomVal && $valCustomValidity === '') {
  $valCustomValidity = $valValidity;
}

$isSystem = ($valName === 'default' || $valName === 'default-encryption');
?>

<div class="row">
  <div class="col-12 col-md-9 col-lg-8" style="max-width: 760px; margin: 0 auto;">
    <div class="card box-bordered">
      <div class="card-header">
        <div class="ngw-pppoe-hdr-row">
          <h3 style="margin:0;">
            <i class="fa fa-pie-chart"></i> <?= $isEdit ? ($isBn ? 'পিপিপিওই প্রোফাইল এডিট' : 'Edit PPPoE Profile') : ($isBn ? 'নতুন পিপিপিওই প্রোফাইল যোগ' : 'Add New PPPoE Profile'); ?>
          </h3>
          <a class="btn btn-sm bg-secondary" href="./?pppoe=profiles&session=<?= urlencode($session); ?>">
            <i class="fa fa-arrow-left"></i> <?= $isBn ? 'ফিরে যান' : 'Back'; ?>
          </a>
        </div>
      </div>

      <div class="card-body">
        <?php if ($profileError !== '') { ?>
          <div class="bg-danger pd-5 radius-3 mr-b-10 text-white ngw-pppoe-alert">
            <i class="fa fa-exclamation-triangle"></i> <?= htmlspecialchars($profileError, ENT_QUOTES, 'UTF-8'); ?>
          </div>
        <?php } ?>

        <form method="post" action="" autocomplete="off">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pppoeProfCsrf, ENT_QUOTES, 'UTF-8'); ?>">
          <table class="table ngw-form-stack-table" style="margin-bottom:0; width:100%;">
            <tr>
              <td style="width:36%; vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'প্রোফাইল নাম *' : 'Profile Name *'; ?></td>
              <td style="padding:8px 4px;">
                <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($valName); ?>" placeholder="<?= $isBn ? 'উদাঃ 10Mbps-Monthly' : 'e.g. 10Mbps-Monthly'; ?>" <?= ($isSystem ? 'readonly' : 'autofocus'); ?>>
                <?php if ($isSystem) { ?>
                  <small class="text-muted"><?= $isBn ? 'সিস্টেম ডিফল্ট প্রোফাইল নাম পরিবর্তন করা যাবে না।' : 'System default profile name cannot be changed.'; ?></small>
                <?php } ?>
              </td>
            </tr>

            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;">
                <?= $isBn ? 'রেট লিমিট (Rx/Tx)' : 'Rate Limit (Rx/Tx)'; ?>
                <div style="font-size:11px; font-weight:normal; opacity:0.75;"><?= $isBn ? 'ইন্টারনেট স্পিড (Mbps)' : 'Bandwidth Speed'; ?></div>
              </td>
              <td style="padding:8px 4px;">
                <input type="text" name="rate_limit" class="form-control" value="<?= htmlspecialchars($valRate); ?>" placeholder="<?= $isBn ? 'উদাঃ 10M/10M বা 5M/15M' : 'e.g. 10M/10M or 5M/15M'; ?>">
                <small style="font-size:11px; opacity:0.75;"><?= $isBn ? 'ফরমেটঃ [Upload]/[Download] (উদাঃ 10M/10M বা 20M/20M)' : 'Format: [Upload]/[Download] (e.g. 10M/10M or 20M/20M)'; ?></small>
              </td>
            </tr>

            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'লোকাল আইপি (গেটওয়ে)' : 'Local Address (Gateway)'; ?></td>
              <td style="padding:8px 4px;">
                <input list="localAddressList" type="text" name="local_address" class="form-control" value="<?= htmlspecialchars($valLocal); ?>" placeholder="<?= $isBn ? 'আইপি অথবা পুল নির্বাচন করুন' : 'IP or select pool'; ?>">
                <datalist id="localAddressList">
                  <?php if (is_array($pools)) {
                    foreach ($pools as $pl) {
                      $plName = isset($pl['name']) ? $pl['name'] : '';
                      echo "<option value=\"" . htmlspecialchars($plName) . "\">";
                    }
                  } ?>
                </datalist>
              </td>
            </tr>

            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'রিমোট আইপি (পুল)' : 'Remote Address (Pool)'; ?></td>
              <td style="padding:8px 4px;">
                <input list="remoteAddressList" type="text" name="remote_address" class="form-control" value="<?= htmlspecialchars($valRemote); ?>" placeholder="<?= $isBn ? 'আইপি পুল বা স্ট্যাটিক আইপি নির্বাচন করুন' : 'Select IP Pool or static IP'; ?>">
                <datalist id="remoteAddressList">
                  <?php if (is_array($pools)) {
                    foreach ($pools as $pl) {
                      $plName = isset($pl['name']) ? $pl['name'] : '';
                      echo "<option value=\"" . htmlspecialchars($plName) . "\">";
                    }
                  } ?>
                </datalist>
              </td>
            </tr>

            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'ডিএনএস সার্ভার (DNS)' : 'DNS Server'; ?></td>
              <td style="padding:8px 4px;">
                <input type="text" name="dns_server" class="form-control" value="<?= htmlspecialchars($valDns); ?>" placeholder="e.g. 8.8.8.8,1.1.1.1">
              </td>
            </tr>

            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'একক সেশন (Only One)' : 'Only One'; ?></td>
              <td style="padding:8px 4px;">
                <select name="only_one" class="form-control" style="max-width:240px;">
                  <option value="yes" <?= ($valOnlyOne === 'yes') ? 'selected' : ''; ?>><?= $isBn ? 'হ্যাঁ (একক সেশন)' : 'Yes (Single Session)'; ?></option>
                  <option value="no" <?= ($valOnlyOne === 'no') ? 'selected' : ''; ?>><?= $isBn ? 'না (একাধিক সেশন)' : 'No (Multiple Sessions)'; ?></option>
                  <option value="default" <?= ($valOnlyOne === 'default') ? 'selected' : ''; ?>><?= $isBn ? 'ডিফল্ট' : 'Default'; ?></option>
                </select>
              </td>
            </tr>

            <!-- Expired Mode -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;">
                <?= $isBn ? 'এক্সপায়ার্ড মোড (Expired Mode)' : 'Expired Mode'; ?>
                <div style="font-size:11px; font-weight:normal; opacity:0.75;"><?= $isBn ? 'মেয়াদ শেষে কী হবে' : 'Action on expiration'; ?></div>
              </td>
              <td style="padding:8px 4px;">
                <select name="exp_mode" id="pppoeExpMode" class="form-control" style="max-width:260px;" onchange="togglePppoeProfValidity()">
                  <option value="0" <?= ($valExpMode === '0') ? 'selected' : ''; ?>><?= $isBn ? 'কোনোটিই নয় / আনলিমিটেড (None)' : 'None (Unlimited)'; ?></option>
                  <option value="disable" <?= ($valExpMode === 'disable') ? 'selected' : ''; ?>><?= $isBn ? 'স্বয়ংক্রিয় ডিজেবল (Auto-Disable)' : 'Auto-Disable'; ?></option>
                  <option value="remove" <?= ($valExpMode === 'remove') ? 'selected' : ''; ?>><?= $isBn ? 'স্বয়ংক্রিয় রিমুভ (Auto-Remove)' : 'Auto-Remove'; ?></option>
                </select>
              </td>
            </tr>

            <!-- Validity / Cycle Duration -->
            <tr id="pppoeValidityRow" style="<?= ($valExpMode === '0') ? 'display:none;' : ''; ?>">
              <td style="vertical-align:top; font-weight:600; padding:8px 4px;">
                <?= $isBn ? 'মেয়াদ / ভ্যালিডিটি (Validity)' : 'Validity / Cycle'; ?>
                <div style="font-size:11px; font-weight:normal; opacity:0.75;"><?= $isBn ? 'প্রথম কানেকশনের পর থেকে গণনা শুরু হবে' : 'Starts when user first connects'; ?></div>
              </td>
              <td style="padding:8px 4px;">
                <div style="display:flex; flex-wrap:wrap; gap:6px; margin-bottom:8px;">
                  <button type="button" class="btn btn-sm bg-primary text-white" onclick="pickProfValidity('1d')"><?= $isBn ? '১ দিন (1d)' : '1 Day'; ?></button>
                  <button type="button" class="btn btn-sm bg-primary text-white" onclick="pickProfValidity('7d')"><?= $isBn ? '৭ দিন (7d)' : '7 Days'; ?></button>
                  <button type="button" class="btn btn-sm bg-primary text-white" onclick="pickProfValidity('15d')"><?= $isBn ? '১৫ দিন (15d)' : '15 Days'; ?></button>
                  <button type="button" class="btn btn-sm bg-green text-white" onclick="pickProfValidity('30d')"><?= $isBn ? '৩০ দিন (30d)' : '30 Days'; ?></button>
                  <button type="button" class="btn btn-sm bg-info text-white" onclick="pickProfValidity('1m')"><?= $isBn ? 'ক্যালেন্ডার মাস (1m)' : 'Calendar Month'; ?></button>
                </div>
                <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                  <select name="validity" id="pppoeValiditySel" class="form-control" style="max-width:220px;" onchange="handleProfValiditySel()">
                    <option value="1d" <?= ($valValidity === '1d') ? 'selected' : ''; ?>><?= $isBn ? '১ দিন (1d)' : '1 Day (1d)'; ?></option>
                    <option value="5d" <?= ($valValidity === '5d') ? 'selected' : ''; ?>><?= $isBn ? '৫ দিন (5d)' : '5 Days (5d)'; ?></option>
                    <option value="7d" <?= ($valValidity === '7d') ? 'selected' : ''; ?>><?= $isBn ? '৭ দিন (7d)' : '7 Days (7d)'; ?></option>
                    <option value="10d" <?= ($valValidity === '10d') ? 'selected' : ''; ?>><?= $isBn ? '১০ দিন (10d)' : '10 Days (10d)'; ?></option>
                    <option value="15d" <?= ($valValidity === '15d') ? 'selected' : ''; ?>><?= $isBn ? '১৫ দিন (15d)' : '15 Days (15d)'; ?></option>
                    <option value="30d" <?= ($valValidity === '30d' || $valValidity === '') ? 'selected' : ''; ?>><?= $isBn ? '৩০ দিন (30d)' : '30 Days (30d)'; ?></option>
                    <option value="1m" <?= ($valValidity === '1m') ? 'selected' : ''; ?>><?= $isBn ? 'ক্যালেন্ডার মাস (1m)' : 'Calendar Month (1m)'; ?></option>
                    <option value="custom" <?= $isCustomVal ? 'selected' : ''; ?>><?= $isBn ? 'কাস্টম দিন/সময়...' : 'Custom Duration...'; ?></option>
                  </select>
                  <input type="text" name="custom_validity" id="pppoeCustomValidity" class="form-control" value="<?= htmlspecialchars($valCustomValidity); ?>" placeholder="<?= $isBn ? 'উদাঃ 45d বা 12h' : 'e.g. 45d or 12h'; ?>" style="max-width:170px; <?= $isCustomVal ? '' : 'display:none;'; ?>">
                </div>
                <small style="display:block; margin-top:4px; font-size:11px; opacity:0.78;">
                  <?= $isBn ? 'এই প্রোফাইলে ইউজার তৈরি হলে প্রথমবার অ্যাক্টিভ হওয়ার পর থেকেই এই মেয়াদ কার্যকর হবে।' : 'Users created under this profile remain pending until first login, then receive this full validity.' ?>
                </small>
              </td>
            </tr>

            <!-- MAC Address Lock -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;">
                <?= $isBn ? 'ম্যাক অ্যাড্রেস লক (MAC Lock)' : 'Lock User (MAC Address)'; ?>
                <div style="font-size:11px; font-weight:normal; opacity:0.75;"><?= $isBn ? 'প্রথম সংযোগে Caller-ID লক' : 'Bind Caller-ID on first login'; ?></div>
              </td>
              <td style="padding:8px 4px;">
                <select name="mac_lock" class="form-control" style="max-width:240px;">
                  <option value="Disable" <?= !$valMacLock ? 'selected' : ''; ?>><?= $isBn ? 'বন্ধ (Disable)' : 'Disable'; ?></option>
                  <option value="Enable" <?= $valMacLock ? 'selected' : ''; ?>><?= $isBn ? 'চালু (Enable)' : 'Enable'; ?></option>
                </select>
                <small style="display:block; margin-top:4px; font-size:11px; opacity:0.78;">
                  <?= $isBn ? 'চালু থাকলে ইউজার প্রথমবার লগইন করার সাথে সাথে ডিভাইসের MAC অ্যাড্রেস অটো লক হয়ে যাবে।' : 'When enabled, the client MAC (Caller-ID) is automatically locked on first connection.'; ?>
                </small>
              </td>
            </tr>
          </table>

          <div style="margin-top:16px; display:flex; justify-content:flex-end; gap:8px;">
            <a class="btn bg-secondary text-white" href="./?pppoe=profiles&session=<?= urlencode($session); ?>">
              <i class="fa fa-times"></i> <?= $isBn ? 'বাতিল' : 'Cancel'; ?>
            </a>
            <button type="submit" name="save_profile" class="btn bg-primary text-white" style="font-weight:600;">
              <i class="fa fa-save"></i> <?= $isBn ? ($isEdit ? 'প্রোফাইল আপডেট করুন' : 'প্রোফাইল সেভ করুন') : ($isEdit ? 'Update Profile' : 'Save Profile'); ?>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
function togglePppoeProfValidity() {
  var modeEl = document.getElementById('pppoeExpMode');
  var rowEl = document.getElementById('pppoeValidityRow');
  if (!modeEl || !rowEl) return;
  rowEl.style.display = (modeEl.value === '0') ? 'none' : '';
}
function handleProfValiditySel() {
  var sel = document.getElementById('pppoeValiditySel');
  var cus = document.getElementById('pppoeCustomValidity');
  if (!sel || !cus) return;
  if (sel.value === 'custom') {
    cus.style.display = 'inline-block';
    cus.focus();
  } else {
    cus.style.display = 'none';
  }
}
function pickProfValidity(val) {
  var modeEl = document.getElementById('pppoeExpMode');
  if (modeEl && modeEl.value === '0') {
    modeEl.value = 'disable';
    togglePppoeProfValidity();
  }
  var sel = document.getElementById('pppoeValiditySel');
  if (sel) {
    sel.value = val;
    handleProfValiditySel();
  }
}
</script>
