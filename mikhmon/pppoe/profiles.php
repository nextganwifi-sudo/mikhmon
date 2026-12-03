<?php
/*
 *  NextGan WiFi Solution — PPPoE Profiles List
 *  Left-side 3-dot Action column, compact header, no Total stat box,
 *  displays Validity/Expired Mode and MAC Lock per profile.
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

requireResellerPermission('view_pppoe_profiles', './admin.php?id=sessions');

$isRouterConnected = (isset($API) && is_object($API) && !empty($API->connected));
$isBn = (isset($langid) && $langid === 'bn');
$canManageProfiles = hasResellerPermission('manage_pppoe_profiles');

// Fetch all profiles from MikroTik
$profiles = $isRouterConnected ? $API->comm("/ppp/profile/print") : array();
$totalProfiles = is_array($profiles) ? count($profiles) : 0;

// Count secrets per profile
$secrets = $isRouterConnected ? $API->comm("/ppp/secret/print") : array();
$profileUserCounts = array();
if (is_array($secrets)) {
  foreach ($secrets as $sec) {
    $svc = isset($sec['service']) ? strtolower((string)$sec['service']) : 'any';
    if ($svc !== 'pppoe' && $svc !== 'any') continue;
    $p = isset($sec['profile']) ? (string)$sec['profile'] : 'default';
    if (!isset($profileUserCounts[$p])) {
      $profileUserCounts[$p] = 0;
    }
    $profileUserCounts[$p]++;
  }
}
?>

<div class="row">
  <div class="col-12">
    <div class="card box-bordered">
      <div class="card-header">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
          <h3 style="margin:0;">
            <i class="fa fa-pie-chart"></i> <?= $isBn ? 'পিপিপিওই প্রোফাইল' : 'PPPoE Profiles'; ?>
            <span style="font-size:12px; opacity:0.85; font-weight:normal;">(<?= (int)$totalProfiles . ($isBn ? ' টি' : ($totalProfiles < 2 ? ' item' : ' items')); ?>)</span>
            <span style="font-size: 14px">
              <?php if ($canManageProfiles) { ?>
              &nbsp; | &nbsp; <a href="./?pppoe=add-profile&session=<?= urlencode($session); ?>" title="Add PPPoE Profile"><i class="fa fa-plus-circle"></i> <?= $isBn ? 'প্রোফাইল যুক্ত করুন' : 'Add Profile'; ?></a>
              <?php } ?>
              &nbsp; | &nbsp; <a href="./?pppoe=profiles&session=<?= urlencode($session); ?>" title="Refresh"><i class="fa fa-refresh"></i> <?= $isBn ? 'রিলোড' : 'Reload'; ?></a>
            </span>
            <small id="loader" style="display: none;"><i><i class='fa fa-circle-o-notch fa-spin'></i> Processing... </i></small>
          </h3>
          <div style="display:inline-flex; align-items:center; gap:4px;">
            <input type="text" id="filterTable" class="form-control" style="width:180px; height:28px; font-size:11px; padding:2px 8px; border-radius:3px;" placeholder="<?= $isBn ? 'প্রোফাইল সার্চ...' : 'Search profiles...'; ?>">
          </div>
        </div>
      </div>

      <div class="card-body">
        <?php if (!$isRouterConnected) { ?>
          <div class="bg-danger pd-5 radius-3 mr-b-10 text-white"><i class="fa fa-plug"></i> <?= $isBn ? 'রাউটার অফলাইন অথবা API পোর্ট ৮৭২৮ এ পৌঁছানো যাচ্ছে না।' : 'Router is offline or unreachable via API port 8728.'; ?></div>
        <?php } ?>
        <?php if (isset($_GET['msg'])) {
          $msg = $_GET['msg'];
          $alertText = $isBn ? 'অপারেশন সফলভাবে সম্পন্ন হয়েছে।' : 'Operation completed successfully.';
          if ($msg === 'created') $alertText = $isBn ? 'পিপিপিওই প্রোফাইল সফলভাবে তৈরি হয়েছে।' : 'PPPoE profile created successfully.';
          if ($msg === 'updated') $alertText = $isBn ? 'পিপিপিওই প্রোফাইল সফলভাবে আপডেট হয়েছে।' : 'PPPoE profile updated successfully.';
          if ($msg === 'deleted') $alertText = $isBn ? 'পিপিপিওই প্রোফাইল সফলভাবে মুছে ফেলা হয়েছে।' : 'PPPoE profile removed successfully.';
        ?>
          <div class="bg-green pd-5 radius-3 mr-b-10 text-white">
            <i class="fa fa-check-circle"></i> <?= htmlspecialchars($alertText); ?>
          </div>
        <?php } ?>

        <div class="overflow box-bordered" style="max-height:74vh;">
          <table class="table table-bordered table-hover text-nowrap" id="dataTable" style="font-size:12px; margin-bottom:0;">
            <thead style="background:rgba(255,255,255,0.04);">
              <tr>
                <th style="width:1%; text-align:center;" class="align-middle"><?= $isBn ? 'অ্যাকশন' : 'Action'; ?></th>
                <th style="width:36px;" class="text-center align-middle">#</th>
                <th class="align-middle"><?= $isBn ? 'প্রোফাইল নাম' : 'Profile Name'; ?></th>
                <th class="align-middle"><?= $isBn ? 'রেট লিমিট (Rx/Tx)' : 'Rate Limit (Rx/Tx)'; ?></th>
                <th class="align-middle"><?= $isBn ? 'মেয়াদ / মোড' : 'Validity / Mode'; ?></th>
                <th style="text-align:center;" class="align-middle"><?= $isBn ? 'ম্যাক লক' : 'MAC Lock'; ?></th>
                <th class="align-middle"><?= $isBn ? 'লোকাল আইপি' : 'Local Address'; ?></th>
                <th class="align-middle"><?= $isBn ? 'রিমোট আইপি' : 'Remote Address'; ?></th>
                <th style="text-align:center;" class="align-middle"><?= $isBn ? 'একক সেশন' : 'Only One'; ?></th>
                <th style="text-align:center;" class="align-middle"><?= $isBn ? 'ইউজার' : 'Users'; ?></th>
              </tr>
            </thead>
            <tbody>
              <?php
              if (!is_array($profiles) || empty($profiles)) {
                echo "<tr><td colspan='10' class='text-center pd-10'>" . ($isBn ? 'এই রাউটারে কোনো পিপিপিওই প্রোফাইল পাওয়া যায়নি।' : 'No PPPoE profiles found on this router.') . "</td></tr>";
              } else {
                $idx = 1;
                foreach ($profiles as $p) {
                  $pid = isset($p['.id']) ? (string)$p['.id'] : '';
                  $name = isset($p['name']) ? (string)$p['name'] : '';
                  $rateLimit = isset($p['rate-limit']) && $p['rate-limit'] !== '' ? (string)$p['rate-limit'] : '-';
                  $localAddr = isset($p['local-address']) && $p['local-address'] !== '' ? (string)$p['local-address'] : '-';
                  $remoteAddr = isset($p['remote-address']) && $p['remote-address'] !== '' ? (string)$p['remote-address'] : '-';
                  $onlyOne = isset($p['only-one']) && $p['only-one'] !== '' ? (string)$p['only-one'] : 'default';
                  $userCount = isset($profileUserCounts[$name]) ? (int)$profileUserCounts[$name] : 0;
                  $isDefault = ($name === 'default' || $name === 'default-encryption');

                  $profMeta = ngwParsePppoeProfileComment(isset($p['comment']) ? $p['comment'] : '');
                  $expMode = $profMeta['exp_mode'];
                  $validity = $profMeta['validity'];
                  $macLock = !empty($profMeta['mac_lock']);

                  $editUrl = './?pppoe=profile&id=' . rawurlencode($pid) . '&session=' . rawurlencode((string)$session);
                  $usersUrl = './?pppoe=users&profile=' . rawurlencode($name) . '&session=' . rawurlencode((string)$session);
                  $delUrl = $isDefault ? '' : ('./?pppoe=remove-profile&id=' . rawurlencode($pid) . '&session=' . rawurlencode((string)$session));
                  $delMsg = $isBn
                    ? ('আপনি কি এই প্রোফাইল (' . $name . ') মুছে ফেলতে চান?')
                    : ('Delete PPPoE profile (' . $name . ')?');
              ?>
                <tr>
                  <td class="align-middle text-center" style="white-space:nowrap; width:1%;">
                    <?php if ($canManageProfiles || hasResellerPermission('view_pppoe_users')) { ?>
                      <button type="button" class="ngw-dots-btn ngw-gl-raw" onclick="ngwTogglePppoeProfMenu(event, this)"
                        data-edit-url="<?= $canManageProfiles ? htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8') : ''; ?>"
                        data-users-url="<?= hasResellerPermission('view_pppoe_users') ? htmlspecialchars($usersUrl, ENT_QUOTES, 'UTF-8') : ''; ?>"
                        data-del-url="<?= ($canManageProfiles && $delUrl !== '') ? htmlspecialchars($delUrl, ENT_QUOTES, 'UTF-8') : ''; ?>"
                        data-del-msg="<?= htmlspecialchars($delMsg, ENT_QUOTES, 'UTF-8'); ?>"
                        aria-haspopup="true" aria-expanded="false" title="Actions">
                        <i class="fa fa-ellipsis-v"></i>
                      </button>
                    <?php } else { ?>
                      <span style="font-size:11px; opacity:0.6;">-</span>
                    <?php } ?>
                  </td>
                  <td class="align-middle text-center" style="font-weight:600; opacity:0.85;"><?= $idx++; ?></td>
                  <td class="align-middle">
                    <b style="font-size:13px;"><?= htmlspecialchars($name); ?></b>
                    <?php if ($isDefault) { ?>
                      <span class="badge bg-secondary" style="font-size:10px; margin-left:4px;">system</span>
                    <?php } ?>
                  </td>
                  <td class="align-middle">
                    <?php if ($rateLimit !== '-') { ?>
                      <span class="badge bg-blue" style="font-size:11px;">
                        <i class="fa fa-dashboard"></i> <?= htmlspecialchars($rateLimit); ?>
                      </span>
                    <?php } else { echo '<span style="opacity:0.6;">-</span>'; } ?>
                  </td>
                  <td class="align-middle">
                    <?php if ($expMode !== '0' && $validity !== '') { ?>
                      <span class="badge bg-green" style="font-size:11px;"><?= htmlspecialchars($validity); ?></span>
                      <span style="font-size:11px; opacity:0.78; margin-left:3px;">(<?= ($expMode === 'remove') ? ($isBn ? 'রিমুভ' : 'Remove') : ($isBn ? 'ডিজেবল' : 'Disable'); ?>)</span>
                    <?php } else { ?>
                      <span class="badge bg-secondary" style="font-size:11px;"><?= $isBn ? 'আনলিমিটেড' : 'Unlimited'; ?></span>
                    <?php } ?>
                  </td>
                  <td class="align-middle text-center">
                    <?php if ($macLock) { ?>
                      <span class="badge bg-yellow" style="font-size:11px;"><i class="fa fa-lock"></i> <?= $isBn ? 'চালু' : 'Enable'; ?></span>
                    <?php } else { ?>
                      <span style="opacity:0.65; font-size:11px;"><?= $isBn ? 'বন্ধ' : 'Disable'; ?></span>
                    <?php } ?>
                  </td>
                  <td class="align-middle"><code><?= htmlspecialchars($localAddr); ?></code></td>
                  <td class="align-middle"><code><?= htmlspecialchars($remoteAddr); ?></code></td>
                  <td class="align-middle text-center">
                    <span class="badge <?= $onlyOne === 'yes' ? 'bg-green' : 'bg-secondary'; ?>" style="font-size:11px;">
                      <?= htmlspecialchars($onlyOne); ?>
                    </span>
                  </td>
                  <td class="align-middle text-center">
                    <span class="badge bg-primary" style="font-size:11px;">
                      <?= $userCount; ?> <?= $isBn ? 'জন' : 'users'; ?>
                    </span>
                  </td>
                </tr>
              <?php } } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Body-Portaled Floating Action Menu -->
<div id="ngwPppoeProfFloatingMenu" class="ngw-floating-action-menu" role="menu">
  <a href="#" id="ngwPppoeProfEditBtn" class="ngw-floating-action-item is-info ngw-gl-raw" role="menuitem">
    <i class="fa fa-edit"></i><span><?= $isBn ? 'এডিট' : 'Edit Profile'; ?></span>
  </a>
  <a href="#" id="ngwPppoeProfUsersBtn" class="ngw-floating-action-item ngw-gl-raw" role="menuitem">
    <i class="fa fa-users"></i><span><?= $isBn ? 'ইউজার দেখুন' : 'View Users'; ?></span>
  </a>
  <a href="#" id="ngwPppoeProfDelBtn" class="ngw-floating-action-item is-danger ngw-gl-raw" role="menuitem">
    <i class="fa fa-trash"></i><span><?= $isBn ? 'ডিলিট' : 'Delete Profile'; ?></span>
  </a>
</div>

<script>
(function() {
  var activeBtn = null;
  var curDelMsg = '';
  var menu = document.getElementById('ngwPppoeProfFloatingMenu');
  if (menu && menu.parentNode !== document.body) {
    document.body.appendChild(menu);
  }

  window.ngwClosePppoeProfMenu = function() {
    if (menu) menu.style.display = 'none';
    if (activeBtn) {
      activeBtn.classList.remove('is-open');
      activeBtn.setAttribute('aria-expanded', 'false');
      activeBtn = null;
    }
  };

  window.ngwTogglePppoeProfMenu = function(e, btn) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    if (!menu || !btn) return;
    var wasSame = (menu.style.display === 'block' && activeBtn === btn);
    window.ngwClosePppoeProfMenu();
    if (wasSame) return;

    var editUrl = btn.getAttribute('data-edit-url') || '';
    var usersUrl = btn.getAttribute('data-users-url') || '';
    var delUrl = btn.getAttribute('data-del-url') || '';
    curDelMsg = btn.getAttribute('data-del-msg') || 'Delete profile?';

    var editEl = document.getElementById('ngwPppoeProfEditBtn');
    if (editEl) {
      editEl.style.display = editUrl ? 'flex' : 'none';
      if (editUrl) editEl.href = editUrl;
    }
    var usersEl = document.getElementById('ngwPppoeProfUsersBtn');
    if (usersEl) {
      usersEl.style.display = usersUrl ? 'flex' : 'none';
      if (usersUrl) usersEl.href = usersUrl;
    }
    var delEl = document.getElementById('ngwPppoeProfDelBtn');
    if (delEl) {
      delEl.style.display = delUrl ? 'flex' : 'none';
      if (delUrl) delEl.href = delUrl;
    }

    if (menu.parentNode !== document.body) document.body.appendChild(menu);
    menu.style.visibility = 'hidden';
    menu.style.display = 'block';

    var rect = btn.getBoundingClientRect();
    var menuW = menu.offsetWidth || 160;
    var menuH = menu.offsetHeight || 116;
    var left = rect.left;
    if (left + menuW > window.innerWidth - 8) left = Math.max(8, rect.right - menuW);
    if (left + menuW > window.innerWidth - 8) left = Math.max(8, window.innerWidth - menuW - 8);
    var top = rect.bottom + 4;
    if (top + menuH > window.innerHeight - 8) top = Math.max(8, rect.top - menuH - 4);

    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
    menu.style.visibility = 'visible';
    activeBtn = btn;
    btn.classList.add('is-open');
    btn.setAttribute('aria-expanded', 'true');
  };

  var delEl = document.getElementById('ngwPppoeProfDelBtn');
  if (delEl) {
    delEl.addEventListener('click', function(ev) {
      if (!confirm(curDelMsg)) {
        ev.preventDefault();
        ev.stopPropagation();
        return;
      }
      window.ngwClosePppoeProfMenu();
    });
  }

  document.addEventListener('click', function(e) {
    if (!e.target.closest || (!e.target.closest('#ngwPppoeProfFloatingMenu') && !e.target.closest('.ngw-dots-btn'))) {
      window.ngwClosePppoeProfMenu();
    }
  });
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') window.ngwClosePppoeProfMenu();
  });
  window.addEventListener('resize', window.ngwClosePppoeProfMenu);
  window.addEventListener('scroll', window.ngwClosePppoeProfMenu, true);
})();
</script>
