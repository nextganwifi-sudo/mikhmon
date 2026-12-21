<?php
/*
 *  Copyright (C) 2018 Laksamadi Guko.
 *  NextGan WiFi Solution — Global & Per-Reseller Logo Upload Manager
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 */

// hide all error
error_reporting(0);
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}
$logoCsrfToken = ngwCsrfToken('ngw_logo_csrf');
$isBnEarly = (isset($langid) && $langid === 'bn') || (isset($_SESSION['lang']) && $_SESSION['lang'] === 'bn');
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' &&
    !ngwValidateCsrf(isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '', 'ngw_logo_csrf')) {
  $galat = '<div class="box bg-danger">' . ($isBnEarly ? 'সিকিউরিটি টোকেন মেয়াদোত্তীর্ণ বা অবৈধ। পেজটি রিলোড করে আবার চেষ্টা করুন।' : 'Security token expired or invalid. Reload this page and try again.') . '</div>';
  $_POST = array();
}
if (!isset($_SESSION["mikhmon"])) {
  header("Location:../admin.php?id=login");
  exit;
} else {
  include_once('./include/reseller_acl.php');
  $isAdminUser = isMikhmonAdmin();
  $isSuperAdminUser = isMikhmonAdminStore();
  if (!$isSuperAdminUser && !hasResellerPermission('edit_own_template') && !hasResellerPermission('save_own_template') && !hasResellerPermission('manage_global_templates')) {
    http_response_code(403);
    exit('Access denied.');
  }
  if ($session !== '' && !canAccessRouterSession($session)) {
    http_response_code(403);
    exit('Access denied.');
  }
  $currentReseller = getCurrentResellerRecord();
  $allResellersList = $isAdminUser ? getAccessibleResellers() : array();

  $uplogoRouteBase = (isset($_GET['hotspot']) && $_GET['hotspot'] === 'uplogo')
    ? './?hotspot=uplogo'
    : './admin.php?id=uplogo';
  $editorRouteBase = (isset($_GET['hotspot']) && $_GET['hotspot'] === 'uplogo')
    ? './?hotspot=template-editor'
    : './admin.php?id=editor';

  $targetReseller = null;
  if (!$isAdminUser) {
    $targetReseller = $currentReseller;
  } elseif (!empty($_GET['reseller_id']) && $_GET['reseller_id'] !== 'global') {
    $candRes = findResellerByIdOrUsername($_GET['reseller_id']);
    if (!$candRes || !canCurrentAdminAccessReseller($candRes)) {
      http_response_code(403);
      exit('Access denied: You can only manage your own resellers.');
    }
    $targetReseller = $candRes;
  }

  $targetResId = ($targetReseller !== null && isset($targetReseller['id']))
    ? preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$targetReseller['id'])
    : '';

  if ($targetResId !== '') {
    // Reseller-isolated logo upload handler (works for both Admin managing a reseller and Reseller managing own logo)
    if (isset($_POST["submit"]) && isset($_FILES["UploadLogo"])) {
      $upRes = handleResellerLogoUpload($targetResId, $_FILES["UploadLogo"]);
      if ($upRes['ok']) {
        $allRes = loadResellers();
        foreach ($allRes as $idx => $rItem) {
          if ((string)$rItem['id'] === (string)$targetResId) {
            $allRes[$idx]['logo_filename'] = $upRes['filename'];
          }
        }
        saveResellers($allRes);
        $targetReseller = findResellerByIdOrUsername($targetResId);
        if (!$isAdminUser) {
          $currentReseller = getCurrentResellerRecord();
        }
        $allResellersList = $isAdminUser ? getAccessibleResellers() : array();
        $galat = $isBnEarly
          ? '<div class="box bg-success"><i class="fa fa-check-circle"></i> সফল! রিসেলার লোগো (<b>' . htmlspecialchars($upRes['filename']) . '</b>) <b>' . htmlspecialchars($targetReseller['name']) . '</b> (#' . htmlspecialchars($targetResId) . ') এর জন্য আপলোড হয়েছে।</div>'
          : '<div class="box bg-success"><i class="fa fa-check-circle"></i> Success! Reseller logo (<b>' . htmlspecialchars($upRes['filename']) . '</b>) uploaded for <b>' . htmlspecialchars($targetReseller['name']) . '</b> (#' . htmlspecialchars($targetResId) . ').</div>';
        if (function_exists('ngwRecordActivity')) {
          ngwRecordActivity('logo_uploaded', array('target' => isset($targetReseller['username']) ? $targetReseller['username'] : $targetResId, 'detail' => $upRes['filename']));
        }
      } else {
        $galat = '<div class="box bg-danger"><i class="fa fa-ban"></i> ' . ($isBnEarly ? 'সতর্কতা!' : 'Alert!') . '<br> ' . htmlspecialchars($upRes['error']) . '</div>';
      }
    } elseif (isset($_POST["reset_reseller_logo"])) {
      removeResellerCustomLogo($targetResId);
      $targetReseller = findResellerByIdOrUsername($targetResId);
      if (!$isAdminUser) {
        $currentReseller = getCurrentResellerRecord();
      }
      $allResellersList = $isAdminUser ? getAccessibleResellers() : array();
      $galat = '<div class="box bg-success"><i class="fa fa-check-circle"></i> ' . ($isBnEarly ? 'রিসেলারের কাস্টম লোগো মুছে ফেলা হয়েছে। ডিফল্ট সেশন/গ্লোবাল লোগো ব্যবহৃত হচ্ছে।' : 'Reseller custom logo removed. Reverting to default session/global logo.') . '</div>';
      if (function_exists('ngwRecordActivity')) {
        ngwRecordActivity('logo_removed', array('target' => isset($targetReseller['username']) ? $targetReseller['username'] : $targetResId));
      }
    }
  } elseif ($isAdminUser) {
    // Administrator session/global logo upload handler (img/logo-{session}.{ext})
    if (isset($_POST["submit"]) && isset($_FILES["UploadLogo"])) {
      $uploadedName = basename((string)$_FILES["UploadLogo"]["name"]);
      $customName = ($isSuperAdminUser && preg_match('/^logo-[a-zA-Z0-9_\-]+\.(png|jpg|jpeg|webp)$/i', $uploadedName)) ? $uploadedName : '';
      $upGlobal = handleSessionLogoUpload($session, $_FILES["UploadLogo"], $customName);
      if ($upGlobal['ok']) {
        $finalLogoName = $upGlobal['filename'];
        if (function_exists('ngwRecordActivity')) {
          ngwRecordActivity('logo_uploaded', array('router' => (string)$session, 'target' => $finalLogoName));
        }
        $galat = '<div class="box bg-success"><i class="fa fa-check-circle"></i> ' . ($isBnEarly ? ('সফল! লোগো <b>' . htmlspecialchars($finalLogoName) . '</b> নামে সেভ হয়েছে।') : ('Success! Logo saved as <b>' . htmlspecialchars($finalLogoName) . '</b>.')) . '</div>';
      } else {
        $galat = '<div class="box bg-danger"><i class="fa fa-ban"></i> ' . ($isBnEarly ? 'সতর্কতা!<br> ' : 'Alert!<br> ') . htmlspecialchars($upGlobal['error']) . '</div>';
      }
    }
  }
}
?>
<?php $isBn = (isset($langid) && $langid === 'bn') || (isset($_SESSION['lang']) && $_SESSION['lang'] === 'bn'); ?>
<div class="row">
<div class="col-12">
  <div class="card">
    <div class="card-header">
        <h3 class="card-title">
          <i class="fa fa-upload"></i> <?= $_upload_logo ?>
          <?php if ($targetReseller !== null) { ?>
            <span style="font-size:12px; margin-left:8px; padding:2px 8px; border-radius:3px; background:#1f6feb; color:#fff;">
              <?= $isBn ? 'রিসেলার' : 'Reseller'; ?> #<?= htmlspecialchars($targetReseller['id']); ?> | <?= htmlspecialchars($targetReseller['name']); ?> (<?= htmlspecialchars($targetReseller['template_code']); ?>)
            </span>
          <?php } elseif ($isAdminUser) { ?>
            <span style="font-size:12px; margin-left:8px; padding:2px 8px; border-radius:3px; background:#2ea043; color:#fff;">
              <?= $isBn ? 'গ্লোবাল / রাউটার সেশন' : 'Global / Router Session'; ?> (logo-<?= htmlspecialchars($session); ?>.png)
            </span>
          <?php } ?>
        </h3>
    </div>
    <div class="card-body">
      <div>
      <?= $galat; ?>

      <?php if ($isAdminUser) { ?>
      <div class="row mr-b-10">
        <div class="col-6 col-box-12">
          <div class="input-group">
            <div class="input-group-4">
              <div class="group-item group-item-l pd-2p5 text-center"><b><?= htmlspecialchars(isset($_select_reseller_scope) ? $_select_reseller_scope : 'Target Scope'); ?></b></div>
            </div>
            <div class="input-group-8">
              <select class="group-item group-item-r" onchange="window.location.href=this.value;">
                <option value="<?= $uplogoRouteBase; ?>&session=<?= urlencode($session); ?>&reseller_id=global" <?= $targetResId === '' ? 'selected' : ''; ?>>
                  <?= $isBn ? 'গ্লোবাল / সেশন লোগো' : 'Global / Session Logo'; ?> (logo-<?= htmlspecialchars($session); ?>.png)
                </option>
                <?php foreach ($allResellersList as $rOpt) { ?>
                  <option value="<?= $uplogoRouteBase; ?>&session=<?= urlencode($session); ?>&reseller_id=<?= urlencode($rOpt['id']); ?>" <?= (string)$rOpt['id'] === $targetResId ? 'selected' : ''; ?>>
                    <?= $isBn ? 'রিসেলার' : 'Reseller'; ?> #<?= htmlspecialchars($rOpt['id']); ?> — <?= htmlspecialchars($rOpt['username']); ?> (<?= htmlspecialchars($rOpt['name']); ?>)
                  </option>
                <?php } ?>
              </select>
            </div>
          </div>
        </div>
        <div class="col-6 col-box-12">
          <a class="btn bg-primary" href="<?= $editorRouteBase; ?>&template=default&session=<?= urlencode($session); ?><?= $targetResId !== '' ? '&reseller_id=' . urlencode($targetResId) : ''; ?>">
            <i class="fa fa-code"></i> <?= htmlspecialchars($_template_editor); ?><?= $targetReseller ? ' (#' . htmlspecialchars($targetReseller['id']) . ')' : ''; ?>
          </a>
          <?php if ($targetResId !== '') {
            $previewLogoPopup = "javascript:window.open('./voucher/vpreview.php?usermode=up&qr=no&variant=default&session=" . urlencode($session) . "&reseller_id=" . urlencode($targetResId) . "','_blank','width=310,height=310')";
          ?>
          <a class="btn bg-green" href="<?= $previewLogoPopup; ?>"><i class="fa fa-eye"></i> <?= $isBn ? 'ভাউচার প্রিভিউ' : 'Preview Voucher'; ?></a>
          <?php } ?>
        </div>
      </div>
      <?php } ?>

      <form action="" method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($logoCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
          <?php if ($targetReseller !== null) { ?>
            <div class="pd-10">
              <b><?= $isBn ? 'রিসেলার লোগো আপলোড' : 'Upload Logo for Reseller'; ?> #<?= htmlspecialchars($targetReseller['id']); ?> (<?= htmlspecialchars($targetReseller['name']); ?>)</b> — <?= $isBn ? 'যেকোনো PNG, JPG বা WebP ফাইল (সর্বোচ্চ ২ MB)। আলাদাভাবে সংরক্ষিত:' : 'Any PNG, JPG, or WebP file (Max 2 MB). Stored isolated in'; ?> <code>uploads/reseller-logos/<?= htmlspecialchars($targetReseller['id']); ?>/</code>
            </div>
          <?php } else { ?>
            <div class="pd-10"><?= $_format_file_name ?> : <code>logo-<?= htmlspecialchars($session); ?>.png</code></div>
          <?php } ?>
          <div class="ngw-tpl-logo-actions" style="max-width:460px;">
            <input type="file" id="ngwUplogoFileInput" class="ngw-tpl-file-hidden" name="UploadLogo" accept="image/png,image/jpeg,image/webp" required="1">
            <label for="ngwUplogoFileInput" class="btn bg-secondary ngw-tpl-btn ngw-tpl-choose-btn" style="cursor:pointer; margin:0;">
              <i class="fa fa-folder-open"></i> <span id="ngwUplogoFileLabel"><?= $isBn ? 'লোগো বাছুন' : 'Choose Logo'; ?></span>
            </label>
            <button class="btn bg-primary ngw-tpl-btn" id="ngwUplogoSubmitBtn" type="submit" title="Upload logo" name="submit" disabled>
              <i class="fa fa-upload"></i> <?= $_upload ?>
            </button>
          </div>
      </form>
      <script>
      (function(){
        var fi = document.getElementById('ngwUplogoFileInput');
        var fl = document.getElementById('ngwUplogoFileLabel');
        var sb = document.getElementById('ngwUplogoSubmitBtn');
        if (!fi) return;
        fi.addEventListener('change', function(){
          var f = fi.files && fi.files[0];
          if (f) {
            if (fl) fl.textContent = f.name.length > 22 ? (f.name.slice(0, 19) + '...') : f.name;
            if (sb) sb.disabled = false;
          } else {
            if (fl) fl.textContent = <?= json_encode($isBn ? 'লোগো বাছুন' : 'Choose Logo'); ?>;
            if (sb) sb.disabled = true;
          }
        });
      })();
      </script>
    </div>

      <div class="mr-t-10">
      <?php if ($targetReseller !== null) {
        $activeLogoUrl = resolveActiveVoucherLogo($session, './', true, $targetReseller['id']);
      ?>
      <table class="table table-bordered table-hover">
        <thead>
        <tr>
          <th><?= $isBn ? 'রিসেলার' : 'Reseller'; ?></th>
          <th><?= $isBn ? 'সক্রিয় ভাউচার লোগো' : 'Active Voucher Logo'; ?></th>
          <th><?= $isBn ? 'স্টোরেজ পাথ' : 'Storage Path'; ?></th>
          <th><?= $_action ?></th>
        </tr>
        </thead>
        <tbody>
          <tr>
            <td>
              <b>#<?= htmlspecialchars($targetReseller['id']); ?> <?= htmlspecialchars($targetReseller['username']); ?></b><br>
              <small><?= htmlspecialchars($targetReseller['name']); ?> (<?= htmlspecialchars($targetReseller['template_code']); ?>)</small>
            </td>
            <td><img height="45px" src="<?= htmlspecialchars($activeLogoUrl); ?>" alt="Reseller Logo"></td>
            <td>
              <?php if (!empty($targetReseller['logo_filename'])) { ?>
                <code>uploads/reseller-logos/<?= htmlspecialchars($targetReseller['id']); ?>/<?= htmlspecialchars($targetReseller['logo_filename']); ?></code>
              <?php } else { ?>
                <span><?= $isBn ? 'ডিফল্ট সেশন / গ্লোবাল লোগো' : 'Default Session / Global Logo Fallback'; ?></span>
              <?php } ?>
            </td>
            <td>
              <?php if (!empty($targetReseller['logo_filename'])) { ?>
                <form action="" method="post" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($logoCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                  <button type="submit" name="reset_reseller_logo" value="1" class="btn bg-danger"><i class="fa fa-trash"></i> <?= $isBn ? 'ডিফল্ট লোগোতে রিসেট' : 'Reset to Default Logo'; ?></button>
                </form>
              <?php } else { ?>
                <span style="color:#8b949e;"><?= $isBn ? 'ডিফল্ট ব্যবহৃত হচ্ছে' : 'Using Default'; ?></span>
              <?php } ?>
              &nbsp;
              <a class="btn bg-primary" href="<?= $editorRouteBase; ?>&template=default&session=<?= urlencode($session); ?>&reseller_id=<?= urlencode($targetReseller['id']); ?>">
                <i class="fa fa-code"></i> <?= $isBn ? 'HTML টেমপ্লেট এডিট' : 'Edit HTML Template'; ?>
              </a>
            </td>
          </tr>
        </tbody>
      </table>
      <?php } elseif ($isAdminUser) { ?>
      <table class="table table-bordered table-hover">
        <thead>
        <tr>
          <th><?= $_list_logo ?> (Session / Global)</th>
          <th><?= $_action ?></th>
        </tr>
      </thead>
      <tbody>
        <?php
        $dir = "./img";
        if (is_dir($dir)) {
          if ($dh = opendir($dir)) {
            while (($file = readdir($dh)) !== false) {
              if ($file != "." && $file != "..") {
                if (!preg_match('/^logo-[a-zA-Z0-9_\-]+\.(png|jpg|jpeg|webp)$/i', $file)) {
                } else {
                  if (!$isSuperAdminUser) {
                    $logoSessName = preg_replace('/^logo-(.+)\.[a-zA-Z0-9]+$/', '$1', $file);
                    if ($logoSessName === '' || $logoSessName === $file || !canAccessRouterSession($logoSessName)) {
                      continue;
                    }
                  } ?>
              <tr>
                <?php $safeLogoFile = htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); $logoDelCsrf = ngwCsrfToken('ngw_admin_csrf'); ?>
                <td><a href="javascript:window.open('./img/<?= rawurlencode($file); ?>','_blank','width=300,height=300')"><img height="30px" src="./img/<?= rawurlencode($file); ?>?t=<?= time(); ?>" title="Open <?= $safeLogoFile; ?>"></a><br><span><?= $safeLogoFile; ?></span></td>
                <td>
                  <?php $delLogoMsg = $isBn ? ($file . ' মুছে ফেলতে নিশ্চিত?') : ('Sure to delete ' . $file . ' ?'); ?>
                  <a class="btn bg-danger" href="javascript:void(0)" onclick='if(confirm(<?= json_encode($delLogoMsg); ?>)){window.location="./admin.php?id=remove-logo&logo=<?= urlencode($file); ?>&session=<?= urlencode($session); ?>&csrf=<?= urlencode($logoDelCsrf); ?>"}else{}'><i class="fa fa-trash"></i> <?= $_delete ?></a>
                </td>
              </tr>
          <?php 
        }
      }
    }
    closedir($dh);
  }
}
?>
      </tbody>
    </table>

    <?php if ($isAdminUser && !empty($allResellersList)) { ?>
    <div class="mr-t-10">
      <h4 style="margin:12px 0 8px 0;"><i class="fa fa-users"></i> <?= $isBn ? 'রিসেলারভিত্তিক লোগো ও HTML টেমপ্লেট তালিকা' : 'Per-Reseller Logos & HTML Templates Overview'; ?></h4>
      <table class="table table-bordered table-hover table-sm">
        <thead>
          <tr>
            <th>ID</th>
            <th><?= $isBn ? 'রিসেলার' : 'Reseller'; ?></th>
            <th><?= $isBn ? 'টেমপ্লেট কোড' : 'Template Code'; ?></th>
            <th><?= $isBn ? 'বর্তমান লোগো' : 'Current Logo'; ?></th>
            <th><?= $isBn ? 'লোগো সোর্স' : 'Logo Source'; ?></th>
            <th><?= $_action ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($allResellersList as $rRow) {
            $rLogoUrl = resolveActiveVoucherLogo($session, './', true, $rRow['id']);
            $hasCustomLogo = !empty($rRow['logo_filename']);
          ?>
          <tr>
            <td><code>#<?= htmlspecialchars($rRow['id']); ?></code></td>
            <td><b><?= htmlspecialchars($rRow['username']); ?></b> <small>(<?= htmlspecialchars($rRow['name']); ?>)</small></td>
            <td><code><?= htmlspecialchars($rRow['template_code']); ?></code></td>
            <td><img height="32px" src="<?= htmlspecialchars($rLogoUrl); ?>" alt="Logo"></td>
            <td>
              <?php if ($hasCustomLogo) { ?>
                <span class="text-green"><i class="fa fa-check-circle"></i> <?= $isBn ? 'কাস্টম' : 'Custom'; ?> (<code><?= htmlspecialchars($rRow['logo_filename']); ?></code>)</span>
              <?php } else { ?>
                <span style="color:#8b949e;"><?= $isBn ? 'ডিফল্ট লোগো' : 'Default Fallback'; ?></span>
              <?php } ?>
            </td>
            <td>
              <a class="btn bg-primary" href="<?= $uplogoRouteBase; ?>&session=<?= urlencode($session); ?>&reseller_id=<?= urlencode($rRow['id']); ?>">
                <i class="fa fa-upload"></i> <?= $isBn ? 'লোগো আপলোড / পরিবর্তন' : 'Upload / Change Logo'; ?>
              </a>
              &nbsp;
              <a class="btn bg-blue" href="<?= $editorRouteBase; ?>&template=default&session=<?= urlencode($session); ?>&reseller_id=<?= urlencode($rRow['id']); ?>">
                <i class="fa fa-code"></i> <?= $isBn ? 'HTML টেমপ্লেট এডিট' : 'Edit HTML Template'; ?>
              </a>
            </td>
          </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
    <?php } ?>
  </div>
  
  </div>
</div>
</div>
</div>