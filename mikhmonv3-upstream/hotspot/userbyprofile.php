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
// array color
  $color = array('1' => 'bg-blue', 'bg-indigo', 'bg-purple', 'bg-pink', 'bg-red', 'bg-yellow', 'bg-green', 'bg-teal', 'bg-cyan', 'bg-grey', 'bg-light-blue');

  if (!function_exists('isUsedActivatedVoucherComment') && file_exists(__DIR__ . '/../include/ros_version.php')) {
    include_once(__DIR__ . '/../include/ros_version.php');
  }

// Single-pass user & profile fetch (eliminates N+1 RouterOS API calls per profile)
  $allUsers = $API->comm("/ip/hotspot/user/print");
  if (!is_array($allUsers)) {
    $allUsers = array();
  }
  $profileUserCounts = array();
  $profileUsedCounts = array();
  $seenNames = array();
  $totalUsersCount = 0;
  $totalUsedCount = 0;
  foreach ($allUsers as $uRow) {
    if (!is_array($uRow)) {
      continue;
    }
    $uname = isset($uRow['name']) ? trim((string)$uRow['name']) : '';
    if ($uname === '' || $uname === 'default-trial') {
      continue;
    }
    if (isset($seenNames[$uname])) {
      continue;
    }
    $seenNames[$uname] = true;
    $totalUsersCount++;

    $uProf = isset($uRow['profile']) ? (string)$uRow['profile'] : '';
    if ($uProf !== '') {
      if (!isset($profileUserCounts[$uProf])) {
        $profileUserCounts[$uProf] = 0;
      }
      $profileUserCounts[$uProf]++;
    }

    $isDisabled = isset($uRow['disabled']) && ($uRow['disabled'] === 'true' || $uRow['disabled'] === true);
    $uComment = isset($uRow['comment']) ? (string)$uRow['comment'] : '';
    $isUsed = false;
    if (!$isDisabled && function_exists('isUsedActivatedVoucherComment')) {
      $isUsed = isUsedActivatedVoucherComment($uComment);
    }
    if ($isUsed) {
      $totalUsedCount++;
      if ($uProf !== '') {
        if (!isset($profileUsedCounts[$uProf])) {
          $profileUsedCounts[$uProf] = 0;
        }
        $profileUsedCounts[$uProf]++;
      }
    }
  }
  $isBnVbp = (isset($langid) && $langid === 'bn');
  $lblUsers = $isBnVbp ? 'ইউজার' : 'Users';
  $lblUsed = $isBnVbp ? 'ইউজড' : 'Used';
  $allLabel = $isBnVbp ? 'সকল (All)' : 'All';
  $sessEnc = htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8');
  ?>
<div class="row">
<div class="col-12">
<div class="card">
<div class="card-header">
	<h3><i class="fa fa-ticket"></i> <?= $_vouchers ?> &nbsp;&nbsp; | &nbsp;&nbsp;<i onclick="location.reload();" class="fa fa-refresh pointer" title="<?= $isBnVbp ? 'তথ্য রিফ্রেশ করুন' : 'Reload data'; ?>"></i></h3>
</div>
<div class="card-body">
<div class="overflow ngw-vbp-scroll" style="max-height: 80vh">	
<div class="row ngw-vbp-grid">	
      <div class="col-4">
        <div class="box bmh-75 box-bordered ngw-vbp-card <?= $color[rand(1, 11)]; ?>">
          <div class="box-group">
            <div class="box-group-icon">
              <a title="<?= $isBnVbp ? 'সকল ইউজার খুলুন' : 'Open All Users'; ?>" href="./?hotspot=users&amp;profile=all&amp;session=<?= $sessEnc; ?>">
              <i class="fa fa-ticket"></i></a>
            </div>
              <div class="box-group-area">
                <h3 class="ngw-vbp-heading">
                  <span class="ngw-vbp-title"><?= $allLabel; ?></span>
                  <span class="ngw-vbp-stats"><?= (int)$totalUsersCount; ?> <?= $lblUsers; ?> / <?= (int)$totalUsedCount; ?> <?= $lblUsed; ?></span>
                </h3>
                <a class="ngw-vbp-open" title="<?= $isBnVbp ? 'সকল ইউজার খুলুন' : 'Open All Users'; ?>" href="./?hotspot=users&amp;profile=all&amp;session=<?= $sessEnc; ?>"><i class="fa fa-external-link"></i> <?= $_open ?></a>
              </div>
            </div>
          </div>
        </div>
<?php
// get user profile
$getprofile = $API->comm("/ip/hotspot/user/profile/print");
$TotalReg = is_array($getprofile) ? count($getprofile) : 0;
for ($i = 0; $i < $TotalReg; $i++) {
  $profiledetalis = $getprofile[$i];
  $pname = isset($profiledetalis['name']) ? (string)$profiledetalis['name'] : '';
  $pnameSafe = htmlspecialchars($pname, ENT_QUOTES, 'UTF-8');
  $pnameEnc = htmlspecialchars(rawurlencode($pname), ENT_QUOTES, 'UTF-8');
  $countuser = isset($profileUserCounts[$pname]) ? (int)$profileUserCounts[$pname] : 0;
  $countused = isset($profileUsedCounts[$pname]) ? (int)$profileUsedCounts[$pname] : 0;
  ?>
	     <div class="col-4">
        <div class="box bmh-75 box-bordered ngw-vbp-card <?= $color[rand(1, 11)]; ?>">
          <div class="box-group">
            <div class="box-group-icon">
              <a title="<?= $pnameSafe; ?>" href="./?hotspot=users&amp;profile=<?= $pnameEnc; ?>&amp;session=<?= $sessEnc; ?>">
            	<i class="fa fa-ticket"></i></a>
            </div>
              <div class="box-group-area">
                <h3 class="ngw-vbp-heading">
                  <span class="ngw-vbp-title"><?= $pnameSafe; ?></span>
                  <span class="ngw-vbp-stats"><?= $countuser; ?> <?= $lblUsers; ?> / <?= $countused; ?> <?= $lblUsed; ?></span>
                </h3>
                <a class="ngw-vbp-open" title="<?= $pnameSafe; ?>" href="./?hotspot=users&amp;profile=<?= $pnameEnc; ?>&amp;session=<?= $sessEnc; ?>"><i class="fa fa-external-link"></i> <?= $_open ?></a>
              </div>
            </div>
          </div>
        </div>
        <?php 
      }
    } ?>
      </div>
    </div>
</div>
</div>
</div>
</div>