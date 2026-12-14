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

// Single-pass user & profile fetch (eliminates N+1 RouterOS API calls per profile)
  $allUsers = $API->comm("/ip/hotspot/user/print");
  if (!is_array($allUsers)) {
    $allUsers = array();
  }
  $profileUserCounts = array();
  $totalUsersCount = 0;
  foreach ($allUsers as $uRow) {
    if (isset($uRow['name']) && $uRow['name'] === 'default-trial') {
      continue;
    }
    $totalUsersCount++;
    $uProf = isset($uRow['profile']) ? (string)$uRow['profile'] : '';
    if ($uProf !== '') {
      if (!isset($profileUserCounts[$uProf])) {
        $profileUserCounts[$uProf] = 0;
      }
      $profileUserCounts[$uProf]++;
    }
  }
  ?>
<div class="row">
<div class="col-12">
<div class="card">
<div class="card-header">
	<h3><i class=" fa fa-users"></i> <?= $_vouchers ?> &nbsp;&nbsp; | &nbsp;&nbsp;<i onclick="location.reload();" class="fa fa-refresh pointer" title="Reload data"></i></h3>
</div>
<div class="card-body">
<div class="overflow" style="max-height: 80vh">	
<div class="row">	
      <div class="col-4">
        <div class="box bmh-75 box-bordered <?= $color[rand(1, 11)]; ?>">
          <div class="box-group">
            <div class="box-group-icon">
              <a title='Open User by profile all'  href='./?hotspot=users&amp;profile=all&amp;session=<?= htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8'); ?>'>
              <i class="fa fa-ticket"></i></a>
            </div>
              <div class="box-group-area">
                <h3 ><?= $_profile ?> : <?= ($langid === 'bn') ? 'সকল (All)' : 'all'; ?><br>
                <?php $countuser = $totalUsersCount;
                if ($countuser < 2) {
                  echo $countuser . ($langid === 'bn' ? " টি আইটেম" : " Item");
                } elseif ($countuser > 1) {
                  echo $countuser . ($langid === 'bn' ? " টি আইটেম" : " Items");
                }
                ?></h3>

              <a title="Open User by profile all" href="./?hotspot=users&amp;profile=all&amp;session=<?= htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-external-link"></i> <?= $_open ?></a>&nbsp;
              <?php if (hasResellerPermission('generate_voucher')) { ?>
              <a title="Generate User" href="./?hotspot-user=generate&amp;session=<?= htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-users"></i> <?= $_generate ?></a>&nbsp;
              <?php } ?>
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
  $sessEnc = htmlspecialchars(rawurlencode((string)$session), ENT_QUOTES, 'UTF-8');
  ?>
	     <div class="col-4">
        <div class="box bmh-75 box-bordered <?= $color[rand(1, 11)]; ?>">
          <div class="box-group">
            <div class="box-group-icon">
              <a title='Open User by profile <?= $pnameSafe; ?>'  href='./?hotspot=users&amp;profile=<?= $pnameEnc; ?>&amp;session=<?= $sessEnc; ?>'>
            	<i class="fa fa-ticket"></i></a>
            </div>
              <div class="box-group-area">
                <h3 ><?= $_profile ?> : <?= $pnameSafe; ?><br>
                <?php	$countuser = isset($profileUserCounts[$pname]) ? $profileUserCounts[$pname] : 0;
                if ($countuser < 2) {
                  echo $countuser . ($langid === 'bn' ? " টি আইটেম" : " Item");
                } elseif ($countuser > 1) {
                  echo $countuser . ($langid === 'bn' ? " টি আইটেম" : " Items");
                }
                ?></h3>

              <a title="Open User by profile <?= $pnameSafe; ?>" href="./?hotspot=users&amp;profile=<?= $pnameEnc; ?>&amp;session=<?= $sessEnc; ?>"><i class="fa fa-external-link"></i> <?= $_open ?></a>&nbsp;
              <?php if (hasResellerPermission('generate_voucher')) { ?>
              <a title="Generate User by profile <?= $pnameSafe; ?>" href="./?hotspot-user=generate&amp;genprof=<?= $pnameEnc; ?>&amp;session=<?= $sessEnc; ?>"><i class="fa fa-users"></i> <?= $_generate ?></a>&nbsp;
              <?php } ?>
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