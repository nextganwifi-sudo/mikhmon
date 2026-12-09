<?php
/*
 *  NextGan WiFi Solution — PPPoE User Add & Edit Form
 *  Validity & MAC Lock policies are configured on the assigned PPPoE Profile
 *  and activate automatically when the user first connects.
 */
error_reporting(0);

if (!isset($_SESSION["mikhmon"])) {
  echo "<script>window.location='./admin.php?id=login'</script>";
  return;
}

include_once __DIR__ . '/../include/config.php';
include_once __DIR__ . '/../include/ros_version.php';
include_once __DIR__ . '/../include/reseller_acl.php';
include_once __DIR__ . '/../include/pppoe_helper.php';
include_once __DIR__ . '/../lib/formatbytesbites.php';

$session = isset($_GET['session']) ? (string)$_GET['session'] : '';
if ($session === '' || !canAccessRouterSession($session)) {
  echo "<script>window.location='./admin.php?id=sessions'</script>";
  return;
}

$isRouterConnected = (isset($API) && is_object($API) && !empty($API->connected));
$isEdit = false;
$userId = isset($_GET['id']) ? trim((string)$_GET['id']) : '';
$userNameParam = isset($_GET['user']) ? trim((string)$_GET['user']) : (isset($_GET['name']) ? trim((string)$_GET['name']) : '');
$isBn = (isset($langid) && $langid === 'bn');

if ($userId !== '' || $userNameParam !== '') {
  $isEdit = true;
  requireResellerPermission('edit_pppoe_user', './?pppoe=users&session=' . urlencode($session));
} else {
  requireResellerPermission('add_pppoe_user', './?pppoe=users&session=' . urlencode($session));
}

$pppoeUserCsrf = function_exists('ngwCsrfToken') ? ngwCsrfToken('ngw_csrf_token') : '';

if ($isRouterConnected) {
  @ngwDeployPppoeMonitorScript($API, $session);
}

// Fetch profiles, IP pools, and available areas
$profiles = $isRouterConnected ? $API->comm("/ppp/profile/print") : array();
$profilesByName = ngwMapProfilesByName($profiles);
$availableAreas = ngwGetPppoeAreas($session);

$userError = '';
if (!$isRouterConnected) {
  $userError = $isBn
    ? 'রাউটার অফলাইন অথবা API পোর্ট ৮৭২৮ এ পৌঁছানো যাচ্ছে না।'
    : 'Router is offline or unreachable via API port 8728.';
}

$existingUser = null;
if ($isEdit && $isRouterConnected) {
  if ($userId !== '') {
    $found = $API->comm("/ppp/secret/print", array("?.id" => $userId));
    if (is_array($found) && !empty($found)) {
      $existingUser = $found[0];
    }
  }
  if (!$existingUser && $userNameParam !== '') {
    $found = $API->comm("/ppp/secret/print", array("?name" => $userNameParam));
    if (is_array($found) && !empty($found)) {
      $existingUser = $found[0];
    }
  }

  if (!$existingUser) {
    $userError = $isBn ? 'রাউটারে এই পিপিপি সিক্রেট পাওয়া যায়নি।' : 'PPPoE secret not found on this router.';
  }
}

// Handle Form Submission
if (isset($_POST['save_pppoe_user']) && $isRouterConnected) {
  $postedCsrf = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
  if (function_exists('ngwValidateCsrf') && !ngwValidateCsrf($postedCsrf, 'ngw_csrf_token')) {
    $userError = $isBn ? 'সিকিউরিটি টোকেনের মেয়াদ শেষ বা অবৈধ। পেজ রিলোড করে আবার চেষ্টা করুন।' : 'Security token expired or invalid. Please reload the page and try again.';
  } else {
  $name = trim((string)$_POST['name']);
  $password = trim((string)$_POST['password']);
  $customerName = trim((string)$_POST['customer_name']);
  $customerPhone = trim((string)$_POST['customer_phone']);
  $area = trim((string)$_POST['area']);
  $newAreaInput = trim((string)$_POST['new_area_input']);

  if ($area === '__new__' && $newAreaInput !== '') {
    $area = $newAreaInput;
  }
  if ($area !== '' && $area !== '__new__') {
    ngwAddPppoeArea($session, $area);
  }

  $profile = trim((string)$_POST['profile']);
  if ($profile === '') $profile = 'default';
  $service = 'pppoe';
  $callerId = trim((string)$_POST['caller_id']);
  $localAddress = trim((string)$_POST['local_address']);
  $remoteAddress = trim((string)$_POST['remote_address']);
  $userCommentNote = trim((string)$_POST['comment_note']);
  $disabled = (isset($_POST['disabled']) && $_POST['disabled'] === 'yes') ? 'yes' : 'no';

  if ($name === '') {
    $userError = $isBn ? 'পিপিপি ইউজারনেম দেওয়া আবশ্যক।' : 'PPPoE Username is required.';
  } elseif (!$isEdit && $password === '') {
    $userError = $isBn ? 'পিপিপি পাসওয়ার্ড দেওয়া আবশ্যক।' : 'PPPoE Password is required.';
  } elseif ($localAddress !== '' && !filter_var($localAddress, FILTER_VALIDATE_IP)) {
    $userError = $isBn ? 'Local Address-এ সঠিক IP অ্যাড্রেস দিন অথবা ফাঁকা রাখুন।' : 'Local Address must be a valid IP address or left blank.';
  } elseif ($remoteAddress !== '' && !filter_var($remoteAddress, FILTER_VALIDATE_IP)) {
    $userError = $isBn ? 'Remote Address-এ সঠিক IP অ্যাড্রেস দিন অথবা ফাঁকা রাখুন।' : 'Remote Address must be a valid IP address or left blank.';
  } else {
    if (!$isEdit) {
      $dupCheck = $API->comm("/ppp/secret/print", array("?name" => $name));
      if (is_array($dupCheck) && !empty($dupCheck)) {
        $userError = $isBn ? 'এই ইউজারনেম ইতিমধ্যে তৈরি রয়েছে।' : 'PPPoE username already exists on this router.';
      }
    }

    if ($userError === '') {
      $actorData = function_exists('ngwPppoeCurrentActor') ? ngwPppoeCurrentActor() : array('username' => 'admin', 'role' => 'admin');
      $resellerUser = $actorData['username'];
      $profMeta = isset($profilesByName[$profile]) ? $profilesByName[$profile] : array('exp_mode' => '0', 'validity' => '', 'mac_lock' => false);
      $profHasValidity = ($profMeta['exp_mode'] !== '0' && $profMeta['validity'] !== '');

      if ($isEdit && $existingUser) {
        $prevParsed = ngwParsePppoeComment(isset($existingUser['comment']) ? $existingUser['comment'] : '');
        if ($prevParsed['has_expiry']) {
          // Preserve activated expiry timestamp
          $comment = ngwBuildPppoeComment(array(
            'exp_ts'        => $prevParsed['expiry_timestamp'],
            'validity'      => $prevParsed['validity'],
            'customer_name' => $customerName,
            'phone'         => $customerPhone,
            'area'          => $area,
            'actor'         => ($prevParsed['created_by'] !== '' ? $prevParsed['created_by'] : $resellerUser),
            'note'          => $userCommentNote,
          ));
          if ($prevParsed['is_expired'] && $disabled === 'yes') {
            $comment = trim($comment . ' (EXPIRED)');
          }
        } elseif ($profHasValidity) {
          // Still pending first activation — align with selected profile
          $comment = ngwBuildPppoeComment(array(
            'pending'       => true,
            'validity'      => $profMeta['validity'],
            'customer_name' => $customerName,
            'phone'         => $customerPhone,
            'area'          => $area,
            'actor'         => ($prevParsed['created_by'] !== '' ? $prevParsed['created_by'] : $resellerUser),
            'note'          => $userCommentNote,
          ));
        } else {
          // Unlimited profile
          $comment = ngwBuildPppoeComment(array(
            'unlimited'     => true,
            'customer_name' => $customerName,
            'phone'         => $customerPhone,
            'area'          => $area,
            'actor'         => ($prevParsed['created_by'] !== '' ? $prevParsed['created_by'] : $resellerUser),
            'note'          => $userCommentNote,
          ));
        }
      } else {
        // New user creation: NO expiry stamped now; stays pending until first connection if profile has validity
        $comment = ngwBuildPppoeComment(array(
          'pending'       => $profHasValidity,
          'unlimited'     => !$profHasValidity,
          'validity'      => $profHasValidity ? $profMeta['validity'] : '',
          'customer_name' => $customerName,
          'phone'         => $customerPhone,
          'area'          => $area,
          'actor'         => $resellerUser,
          'note'          => $userCommentNote,
        ));
      }

      // IMPORTANT: MikroTik RouterOS rejects empty string ("") for IP address arguments
      // ("invalid value for argument address"). Omit blank optional fields on add/set,
      // and unset them via /ppp/secret/unset only when cleared during an edit.
      $secretData = array(
        'name'     => $name,
        'service'  => $service,
        'profile'  => $profile,
        'disabled' => $disabled,
        'comment'  => $comment,
      );
      if ($callerId !== '') {
        $secretData['caller-id'] = $callerId;
      }
      if ($localAddress !== '') {
        $secretData['local-address'] = $localAddress;
      }
      if ($remoteAddress !== '') {
        $secretData['remote-address'] = $remoteAddress;
      }
      if ($password !== '') {
        $secretData['password'] = $password;
      }

      if ($isEdit) {
        $secretData['.id'] = $existingUser['.id'];
        $res = $API->comm("/ppp/secret/set", $secretData);
        if (is_array($res) && (isset($res['!trap']) || isset($res['!fatal']))) {
          $userError = 'Failed to update PPPoE secret: ' . (isset($res['!trap'][0]['message']) ? $res['!trap'][0]['message'] : 'MikroTik error');
        } else {
          if ($callerId === '' && !empty($existingUser['caller-id'])) {
            $API->comm("/ppp/secret/unset", array(".id" => $existingUser['.id'], "value-name" => "caller-id"));
          }
          if ($localAddress === '' && !empty($existingUser['local-address'])) {
            $API->comm("/ppp/secret/unset", array(".id" => $existingUser['.id'], "value-name" => "local-address"));
          }
          if ($remoteAddress === '' && !empty($existingUser['remote-address'])) {
            $API->comm("/ppp/secret/unset", array(".id" => $existingUser['.id'], "value-name" => "remote-address"));
          }
          ngwRecordActivity('pppoe_user_updated', array('router' => $session, 'user' => $name, 'profile' => $profile, 'area' => $area));
          if (function_exists('ngwRecordPppoeHistory')) {
            $oldProf = isset($existingUser['profile']) ? (string)$existingUser['profile'] : '';
            $changes = array();
            if ($oldProf !== '' && $oldProf !== $profile) $changes[] = 'Package: ' . $oldProf . ' -> ' . $profile;
            $noteTxt = !empty($changes) ? implode(', ', $changes) : 'User details updated';
            ngwRecordPppoeHistory($session, array(
              'action'        => 'updated',
              'username'      => $name,
              'customer_name' => $customerName !== '' ? $customerName : $name,
              'phone'         => $customerPhone,
              'area'          => $area,
              'profile'       => $profile,
              'validity'      => isset($prevParsed['validity']) ? $prevParsed['validity'] : '',
              'prev_expiry'   => isset($prevParsed['expiry_iso']) ? $prevParsed['expiry_iso'] : '',
              'new_expiry'    => isset($prevParsed['expiry_iso']) ? $prevParsed['expiry_iso'] : '',
              'note'          => $noteTxt,
            ));
          }
          echo "<script>window.location='./?pppoe=users&session=" . urlencode($session) . "&msg=updated';</script>";
          exit;
        }
      } else {
        $res = $API->comm("/ppp/secret/add", $secretData);
        if (is_array($res) && (isset($res['!trap']) || isset($res['!fatal']))) {
          $userError = 'Failed to create PPPoE secret: ' . (isset($res['!trap'][0]['message']) ? $res['!trap'][0]['message'] : 'MikroTik error');
        } else {
          ngwRecordActivity('pppoe_user_created', array('router' => $session, 'user' => $name, 'profile' => $profile, 'area' => $area));
          if (function_exists('ngwRecordPppoeHistory')) {
            ngwRecordPppoeHistory($session, array(
              'action'        => 'created',
              'username'      => $name,
              'customer_name' => $customerName !== '' ? $customerName : $name,
              'phone'         => $customerPhone,
              'area'          => $area,
              'profile'       => $profile,
              'validity'      => $profHasValidity ? $profMeta['validity'] : '',
              'new_expiry'    => $profHasValidity ? ('Pending (' . $profMeta['validity'] . ')') : 'Unlimited',
              'note'          => 'New PPPoE user created' . ($profHasValidity ? (' (Pending ' . $profMeta['validity'] . ')') : ' (Unlimited)'),
            ));
          }
          echo "<script>window.location='./?pppoe=users&session=" . urlencode($session) . "&msg=created';</script>";
          exit;
        }
      }
    }
  }
  }
}

// Current values (preserve posted form inputs if validation or RouterOS error occurred)
$hasPosted = isset($_POST['save_pppoe_user']);
$valName = $hasPosted ? trim((string)($_POST['name'] ?? '')) : ($isEdit ? (isset($existingUser['name']) ? $existingUser['name'] : '') : '');
$valPass = $hasPosted ? (string)($_POST['password'] ?? '') : ($isEdit ? (isset($existingUser['password']) ? $existingUser['password'] : '') : '');
$valProf = $hasPosted ? (trim((string)($_POST['profile'] ?? '')) ?: 'default') : ($isEdit ? (isset($existingUser['profile']) ? $existingUser['profile'] : 'default') : 'default');
$valCaller = $hasPosted ? trim((string)($_POST['caller_id'] ?? '')) : ($isEdit ? (isset($existingUser['caller-id']) ? $existingUser['caller-id'] : '') : '');
$valLocal = $hasPosted ? trim((string)($_POST['local_address'] ?? '')) : ($isEdit ? (isset($existingUser['local-address']) ? $existingUser['local-address'] : '') : '');
$valRemote = $hasPosted ? trim((string)($_POST['remote_address'] ?? '')) : ($isEdit ? (isset($existingUser['remote-address']) ? $existingUser['remote-address'] : '') : '');
$rawExistingDis = ($isEdit && isset($existingUser['disabled'])) ? strtolower((string)$existingUser['disabled']) : 'no';
$valDisabled = $hasPosted
  ? ((isset($_POST['disabled']) && $_POST['disabled'] === 'yes') ? 'yes' : 'no')
  : (($rawExistingDis === 'true' || $rawExistingDis === 'yes' || $rawExistingDis === '1') ? 'yes' : 'no');
$valComment = $isEdit ? (isset($existingUser['comment']) ? $existingUser['comment'] : '') : '';

$parsedComment = ngwParsePppoeComment($valComment);
$currentValidity = isset($parsedComment['validity']) ? $parsedComment['validity'] : '';
$currentNote = $hasPosted ? trim((string)($_POST['comment_note'] ?? '')) : (isset($parsedComment['note']) ? $parsedComment['note'] : '');
$valCustomerName = $hasPosted ? trim((string)($_POST['customer_name'] ?? '')) : (isset($parsedComment['customer_name']) ? $parsedComment['customer_name'] : '');
$valCustomerPhone = $hasPosted ? trim((string)($_POST['customer_phone'] ?? '')) : (isset($parsedComment['phone']) ? $parsedComment['phone'] : '');
$valArea = $hasPosted ? (isset($area) ? $area : trim((string)($_POST['area'] ?? ''))) : (isset($parsedComment['area']) ? $parsedComment['area'] : '');
?>

<div class="row">
  <div class="col-12 col-md-9 col-lg-8" style="max-width: 780px; margin: 0 auto;">
    <div class="card box-bordered">
      <div class="card-header">
        <h3>
          <i class="fa fa-plug"></i> <?= $isEdit ? ($isBn ? 'পিপিপি সিক্রেট এডিট' : 'Edit PPPoE Secret') : ($isBn ? 'নতুন পিপিপি সিক্রেট যোগ' : 'Add New PPPoE Secret'); ?>
          <span class="ngw-pppoe-hdr-links">
            &nbsp; | &nbsp; <a href="./?pppoe=users&session=<?= urlencode($session); ?>"><i class="fa fa-arrow-left"></i> <?= $isBn ? 'ইউজার তালিকায় ফিরুন' : 'Back to Users'; ?></a>
          </span>
        </h3>
      </div>

      <div class="card-body">
        <?php if ($userError !== '') { ?>
          <div class="bg-danger pd-5 radius-3 mr-b-10 text-white ngw-pppoe-alert">
            <i class="fa fa-exclamation-triangle"></i> <?= htmlspecialchars($userError, ENT_QUOTES, 'UTF-8'); ?>
          </div>
        <?php } ?>

        <?php if ($isEdit && !empty($parsedComment['expiry'])) {
          $expTs = $parsedComment['expiry'];
          $isExp = time() >= $expTs;
        ?>
          <div class="<?= $isExp ? 'bg-danger' : 'bg-blue'; ?> pd-5 radius-3 mr-b-10 text-white ngw-pppoe-alert">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
              <div>
                <strong><i class="fa fa-clock-o"></i> <?= $isBn ? 'মেয়াদঃ ' : 'Expiry: '; ?><?= date('Y-m-d H:i', $expTs); ?></strong>
                <span style="font-size:12px; margin-left:6px; opacity:0.9;">(<?= ngwFormatRemainingTime($expTs, $isBn); ?>)</span>
              </div>
              <div>
                <span class="badge <?= $isExp ? 'bg-red' : 'bg-green'; ?>" style="font-size:11px;">
                  <?= $isExp ? ($isBn ? 'মেয়াদোত্তীর্ণ' : 'EXPIRED') : ($isBn ? 'সক্রিয়' : 'ACTIVE'); ?>
                </span>
                <?php if ($currentValidity !== '') { ?>
                  <span class="badge bg-secondary" style="font-size:11px; margin-left:4px;">
                    <?= $isBn ? 'ভ্যালিডিটিঃ ' : 'Validity: '; ?><?= htmlspecialchars($currentValidity); ?>
                  </span>
                <?php } ?>
              </div>
            </div>
          </div>
        <?php } ?>

        <form method="post" action="" autocomplete="off">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pppoeUserCsrf, ENT_QUOTES, 'UTF-8'); ?>">
          <table class="table ngw-form-stack-table" style="margin-bottom:0; width:100%;">
            <!-- 1. Customer Name (Optional) -->
            <tr>
              <td style="width:35%; vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'কাস্টমার নাম' : 'Customer Name'; ?></td>
              <td style="padding:8px 4px;">
                <input type="text" name="customer_name" class="form-control" value="<?= htmlspecialchars($valCustomerName); ?>" placeholder="<?= $isBn ? 'কাস্টমারের নাম (ঐচ্ছিক)' : 'Full customer name (optional)'; ?>">
              </td>
            </tr>

            <!-- 2. Customer Mobile Phone (Optional) -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'মোবাইল নম্বর' : 'Customer Mobile No.'; ?></td>
              <td style="padding:8px 4px;">
                <input type="text" name="customer_phone" class="form-control" value="<?= htmlspecialchars($valCustomerPhone); ?>" placeholder="<?= $isBn ? 'উদাঃ ০১৭১২৩৪৫৬৭৮ (ঐচ্ছিক)' : 'e.g. 01712345678 (optional)'; ?>">
              </td>
            </tr>

            <!-- 3. PPPoE Username (Mandatory) -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;">
                <?= $isBn ? 'পিপিপি ইউজারনেম' : 'PPPoE Username'; ?> <span class="text-danger">*</span>
              </td>
              <td style="padding:8px 4px;">
                <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($valName); ?>" placeholder="<?= $isBn ? 'উদাঃ ppp_user01' : 'e.g. ppp_user01'; ?>" autofocus>
              </td>
            </tr>

            <!-- 4. PPPoE Password (Mandatory) -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;">
                <?= $isBn ? 'পাসওয়ার্ড' : 'PPPoE Password'; ?> <span class="text-danger">*</span>
              </td>
              <td style="padding:8px 4px;">
                <div class="input-group" style="display:flex; gap:6px; align-items:center;">
                  <input type="password" id="pppoePass" name="password" class="form-control" value="<?= htmlspecialchars($valPass); ?>" placeholder="<?= $isBn ? 'সিক্রেট পাসওয়ার্ড' : 'Secret password'; ?>" <?= $isEdit ? '' : 'required'; ?> style="flex:1;">
                  <span class="input-group-btn">
                    <button type="button" class="btn bg-secondary ngw-pppoe-form-eye" onclick="togglePassVisibility()" title="Show/Hide Password">
                      <i class="fa fa-eye" id="passToggleIcon"></i>
                    </button>
                  </span>
                </div>
              </td>
            </tr>

            <!-- 5. Area / Zone Tagging (Optional) -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'এরিয়া / জোন' : 'Area / Zone'; ?></td>
              <td style="padding:8px 4px;">
                <div style="display:flex; gap:6px; align-items:center;">
                  <select name="area" id="areaSelect" class="form-control" style="flex:1;" onchange="handleAreaSelect(this.value)">
                    <option value=""><?= $isBn ? '-- এরিয়া নেই / আন-অ্যাসাইনড --' : '-- No Area / Unassigned --'; ?></option>
                    <?php
                    $matchedArea = false;
                    foreach ($availableAreas as $ar) {
                      $isSel = ($valArea !== '' && strtolower($valArea) === strtolower($ar));
                      if ($isSel) $matchedArea = true;
                      echo '<option value="' . htmlspecialchars($ar, ENT_QUOTES) . '" ' . ($isSel ? 'selected' : '') . '>' . htmlspecialchars($ar) . '</option>';
                    }
                    if ($valArea !== '' && !$matchedArea) {
                      echo '<option value="' . htmlspecialchars($valArea, ENT_QUOTES) . '" selected>' . htmlspecialchars($valArea) . '</option>';
                    }
                    ?>
                    <option value="__new__"><?= $isBn ? '+ নতুন এরিয়া যোগ করুন...' : '+ Add New Area...'; ?></option>
                  </select>
                  <input type="text" name="new_area_input" id="newAreaInput" class="form-control" placeholder="<?= $isBn ? 'নতুন এরিয়ার নাম লিখুন' : 'Type new area name'; ?>" style="display:none; flex:1;">
                </div>
              </td>
            </tr>

            <!-- 6. Profile (Validity & MAC Lock come from here) -->
            <tr>
              <td style="vertical-align:top; font-weight:600; padding:8px 4px;">
                <?= $isBn ? 'প্রোফাইল' : 'Profile'; ?> <span class="text-danger">*</span>
                <div style="font-size:11px; font-weight:normal; opacity:0.75;"><?= $isBn ? 'স্পিড, মেয়াদ ও ম্যাক লক' : 'Speed, validity & MAC lock'; ?></div>
              </td>
              <td style="padding:8px 4px;">
                <select name="profile" id="pppoeProfileSelect" class="form-control" required onchange="updateProfilePolicyHint()">
                  <?php if (is_array($profiles)) {
                    foreach ($profiles as $pr) {
                      $prName = isset($pr['name']) ? (string)$pr['name'] : '';
                      $pMeta = isset($profilesByName[$prName]) ? $profilesByName[$prName] : array('exp_mode' => '0', 'validity' => '', 'mac_lock' => false, 'rate_limit' => '');
                      $sel = ($prName === $valProf) ? 'selected' : '';
                      $extra = array();
                      if (!empty($pMeta['rate_limit'])) $extra[] = $pMeta['rate_limit'];
                      if ($pMeta['exp_mode'] !== '0' && $pMeta['validity'] !== '') $extra[] = $pMeta['validity'];
                      if (!empty($pMeta['mac_lock'])) $extra[] = 'MAC Lock';
                      $disp = $prName . (!empty($extra) ? (' (' . implode(' | ', $extra) . ')') : '');
                      $dataVal = ($pMeta['exp_mode'] !== '0' && $pMeta['validity'] !== '') ? ngwFormatPppoeValidityLabel($pMeta['validity'], $isBn) : ($isBn ? 'আনলিমিটেড' : 'Unlimited');
                      $dataMac = !empty($pMeta['mac_lock']) ? ($isBn ? 'চালু (প্রথম লগইনে অটো লক)' : 'Enabled (Auto-lock on first login)') : ($isBn ? 'বন্ধ' : 'Disabled');
                      echo '<option value="' . htmlspecialchars($prName, ENT_QUOTES) . '" ' . $sel
                        . ' data-val="' . htmlspecialchars($dataVal, ENT_QUOTES) . '"'
                        . ' data-mac="' . htmlspecialchars($dataMac, ENT_QUOTES) . '">'
                        . htmlspecialchars($disp) . '</option>';
                    }
                  } ?>
                </select>
                <small id="profilePolicyHint" style="display:block; margin-top:4px; font-size:11px; opacity:0.8;"></small>
              </td>
            </tr>

            <!-- 7. Caller ID (MAC Override - Optional) -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'কলার আইডি (ম্যাক)' : 'Caller ID (MAC)'; ?></td>
              <td style="padding:8px 4px;">
                <input type="text" name="caller_id" class="form-control" value="<?= htmlspecialchars($valCaller); ?>" placeholder="<?= $isBn ? 'ফাঁকা রাখুন (প্রোফাইলে ম্যাক লক চালু থাকলে অটো নিবে)' : 'Leave blank (auto-captured if profile MAC Lock is enabled)'; ?>">
              </td>
            </tr>

            <!-- 8. Remote Address -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'রিমোট আইপি' : 'Remote Address'; ?></td>
              <td style="padding:8px 4px;">
                <input type="text" name="remote_address" class="form-control" value="<?= htmlspecialchars($valRemote); ?>" placeholder="<?= $isBn ? 'ঐচ্ছিক স্ট্যাটিক ক্লায়েন্ট আইপি' : 'Optional static client IP'; ?>">
              </td>
            </tr>

            <!-- 9. Local Address -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'লোকাল আইপি' : 'Local Address'; ?></td>
              <td style="padding:8px 4px;">
                <input type="text" name="local_address" class="form-control" value="<?= htmlspecialchars($valLocal); ?>" placeholder="<?= $isBn ? 'ঐচ্ছিক গেটওয়ে আইপি' : 'Optional gateway IP'; ?>">
              </td>
            </tr>

            <!-- 10. Status -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'স্ট্যাটাস' : 'Status'; ?></td>
              <td style="padding:8px 4px;">
                <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; margin-right:16px;">
                  <input type="radio" name="disabled" value="no" <?= ($valDisabled === 'no') ? 'checked' : ''; ?>>
                  <span style="color:#16a34a; font-weight:600;"><i class="fa fa-unlock"></i> <?= $isBn ? 'সক্রিয় (Enabled)' : 'Enabled'; ?></span>
                </label>
                <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                  <input type="radio" name="disabled" value="yes" <?= ($valDisabled === 'yes') ? 'checked' : ''; ?>>
                  <span style="color:#dc2626; font-weight:600;"><i class="fa fa-lock"></i> <?= $isBn ? 'নিষ্ক্রিয় (Disabled)' : 'Disabled'; ?></span>
                </label>
              </td>
            </tr>

            <!-- 11. Note / Comment -->
            <tr>
              <td style="vertical-align:middle; font-weight:600; padding:8px 4px;"><?= $isBn ? 'নোট / মন্তব্য' : 'Note / Comment'; ?></td>
              <td style="padding:8px 4px;">
                <input type="text" name="comment_note" class="form-control" value="<?= htmlspecialchars($currentNote); ?>" placeholder="<?= $isBn ? 'ঐচ্ছিক মন্তব্য বা মেমো' : 'Optional remarks or memo'; ?>">
              </td>
            </tr>
          </table>

          <div style="margin-top:16px; display:flex; justify-content:flex-end; gap:8px;">
            <a class="btn bg-secondary pd-5 radius-3 text-white" href="./?pppoe=users&session=<?= urlencode($session); ?>">
              <i class="fa fa-times"></i> <?= $isBn ? 'বাতিল' : 'Cancel'; ?>
            </a>
            <button type="submit" name="save_pppoe_user" class="btn bg-primary pd-5 radius-3 text-white" style="font-weight:600;">
              <i class="fa fa-save"></i> <?= $isBn ? ($isEdit ? 'আপডেট করুন' : 'সেভ করুন') : ($isEdit ? 'Update PPPoE Secret' : 'Save PPPoE Secret'); ?>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
function togglePassVisibility() {
  var x = document.getElementById('pppoePass');
  var ico = document.getElementById('passToggleIcon');
  if (x.type === 'password') {
    x.type = 'text';
    ico.className = 'fa fa-eye-slash';
  } else {
    x.type = 'password';
    ico.className = 'fa fa-eye';
  }
}

function handleAreaSelect(val) {
  var newIn = document.getElementById('newAreaInput');
  if (val === '__new__') {
    newIn.style.display = 'inline-block';
    newIn.focus();
  } else {
    newIn.style.display = 'none';
  }
}

function updateProfilePolicyHint() {
  var sel = document.getElementById('pppoeProfileSelect');
  var hint = document.getElementById('profilePolicyHint');
  if (!sel || !hint) return;
  var opt = sel.options[sel.selectedIndex];
  if (!opt) return;
  var val = opt.getAttribute('data-val') || '';
  var mac = opt.getAttribute('data-mac') || '';
  var isBn = <?= $isBn ? 'true' : 'false'; ?>;
  hint.textContent = (isBn ? 'প্রোফাইল মেয়াদ: ' : 'Profile Validity: ') + val + ' · ' + (isBn ? 'ম্যাক লক: ' : 'MAC Lock: ') + mac;
}
updateProfilePolicyHint();
</script>
