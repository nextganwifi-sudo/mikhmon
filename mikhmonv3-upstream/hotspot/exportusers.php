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
ini_set('max_execution_time', 300);
if (!isset($_SESSION["mikhmon"])) {
  header("Location:../admin.php?id=login");
} else {

  if ($prof == "all") {
    $getuser = $API->comm("/ip/hotspot/user/print");
    $TotalReg = is_array($getuser) ? count($getuser) : 0;

    $counttuser = $API->comm("/ip/hotspot/user/print", array(
      "count-only" => ""
    ));
  } elseif ($prof != "all") {
    $getuser = $API->comm("/ip/hotspot/user/print", array(
      "?profile" => "$prof",
    ));
    $TotalReg = is_array($getuser) ? count($getuser) : 0;

    $counttuser = $API->comm("/ip/hotspot/user/print", array(
      "count-only" => "",
      "?profile" => "$prof",
    ));

  }
  if ($comm != "") {
    $getuser = $API->comm("/ip/hotspot/user/print", array(
      "?comment" => "$comm",
    //"?uptime" => "00:00:00"
    ));
    $TotalReg = is_array($getuser) ? count($getuser) : 0;

    $counttuser = $API->comm("/ip/hotspot/user/print", array(
      "count-only" => "",
      "?comment" => "$comm",
    ));
  }
  if (function_exists('ngwRecordActivity')) {
    ngwRecordActivity('hotspot_users_exported', array(
      'router' => (string)$session,
      'profile' => ($comm !== '' ? (string)$comm : (string)$prof),
      'quantity' => (string)$TotalReg,
      'detail' => 'Format: ' . (isset($_GET['export']) ? (string)$_GET['export'] : 'csv'),
    ));
  }
}
?>
<div class="row">
<div class="col-12">
<div class="card">
<div class="card-header">
    <h3><i class="fa fa-users"></i> <?= ($langid === 'bn') ? 'হটস্পট ইউজার এক্সপোর্ট' : 'Export Hotspot Users'; ?> | <strong class="pointer" onclick="exportTableToCSV('export-user-hotspot-nextgan-<?= date("Y-m-d"); ?>.<?php if ($_GET['export'] == "csv") {
                                                                                                                                                                  echo "csv";
                                                                                                                                                                } else {
                                                                                                                                                                  echo "txt";
                                                                                                                                                                } ?>')" title="Download User List"><i class="fa fa-download"></i> <?= ($langid === 'bn') ? 'ডাউনলোড' : 'Download'; ?></strong>
    </h3>
    
</div>

<div class="card-body overflow">		   
<table id="export" class="text-nowrap <?php if ($_GET['export'] == "csv") {
                                        echo "table table-bordered";
                                      } ?>">
  <?php if ($_GET['export'] == "script") { ?>
  <tr>
    <td>/ip hotspot user</td>
  </tr>
<?php
for ($i = 0; $i < $TotalReg; $i++) {
  $userdetails = $getuser[$i];
  $uid = isset($userdetails['.id']) ? (string)$userdetails['.id'] : '';
  $userver = isset($userdetails['server']) ? (string)$userdetails['server'] : '';
  $uname = isset($userdetails['name']) ? (string)$userdetails['name'] : '';
  $upass = isset($userdetails['password']) ? (string)$userdetails['password'] : '';
  $uprofile = isset($userdetails['profile']) ? (string)$userdetails['profile'] : '';
  $uuptime = formatDTM(isset($userdetails['uptime']) ? $userdetails['uptime'] : '');
  $ubyteso = formatBytes(isset($userdetails['bytes-out']) ? $userdetails['bytes-out'] : 0, 2);
  if ($ubyteso == 0) {
    $ubyteso = "";
  }
  $ucomment = isset($userdetails['comment']) ? (string)$userdetails['comment'] : '';
  $udisabled = isset($userdetails['disabled']) ? (string)$userdetails['disabled'] : '';
  $utimelimit = isset($userdetails['limit-uptime']) ? (string)$userdetails['limit-uptime'] : '';
  $udatalimit = isset($userdetails['limit-bytes-total']) ? (string)$userdetails['limit-bytes-total'] : '';

  if ($utimelimit == "") {
    $timelimit = "";
  } else {
    $timelimit = 'limit-uptime="' . $utimelimit . '"';
  }
  if ($udatalimit == "") {
    $datalimit = "";
  } else {
    $datalimit = 'limit-bytes-total="' . $udatalimit . '"';
  }
  if ($ucomment == "") {
    $comment = "";
  } else {
    $comment = 'comment="' . $ucomment . '"';
  }

  $scriptLine = 'add name="' . $uname . '" password="' . $upass . '" profile="' . $uprofile . '" ' . $comment . ' ' . $timelimit . ' ' . $datalimit;
  echo '
  <tr>
    <td>' . htmlspecialchars($scriptLine, ENT_QUOTES, 'UTF-8') . '</td>
  </tr>
	';
}
} else if (isset($_GET['export']) && $_GET['export'] == "csv") { ?>
  <tr>
    <th>Username</th>
    <th>Password</th>
    <th>Profile</th>
    <th>Time Limit</th>
    <th>Data Limit</th>
    <th>Comment</th>
  </tr>
  <?php
  for ($i = 0; $i < $TotalReg; $i++) {
    $userdetails = $getuser[$i];
    $uid = isset($userdetails['.id']) ? (string)$userdetails['.id'] : '';
    $userver = isset($userdetails['server']) ? (string)$userdetails['server'] : '';
    $uname = isset($userdetails['name']) ? (string)$userdetails['name'] : '';
    $upass = isset($userdetails['password']) ? (string)$userdetails['password'] : '';
    $uprofile = isset($userdetails['profile']) ? (string)$userdetails['profile'] : '';
    $uuptime = formatDTM(isset($userdetails['uptime']) ? $userdetails['uptime'] : '');
    $ubyteso = formatBytes(isset($userdetails['bytes-out']) ? $userdetails['bytes-out'] : 0, 2);
    if ($ubyteso == 0) {
      $ubyteso = "";
    }
    $ucomment = isset($userdetails['comment']) ? (string)$userdetails['comment'] : '';
    $udisabled = isset($userdetails['disabled']) ? (string)$userdetails['disabled'] : '';
    $utimelimit = isset($userdetails['limit-uptime']) ? (string)$userdetails['limit-uptime'] : '';
    $udatalimit = isset($userdetails['limit-bytes-total']) ? (string)$userdetails['limit-bytes-total'] : '';

    echo '
  <tr>
    <td>' . htmlspecialchars($uname, ENT_QUOTES, 'UTF-8') . '</td>
    <td>' . htmlspecialchars($upass, ENT_QUOTES, 'UTF-8') . '</td>
    <td>' . htmlspecialchars($uprofile, ENT_QUOTES, 'UTF-8') . '</td>
    <td>' . htmlspecialchars($utimelimit, ENT_QUOTES, 'UTF-8') . '</td>
    <td>' . htmlspecialchars($udatalimit, ENT_QUOTES, 'UTF-8') . '</td>
    <td>' . htmlspecialchars($ucomment, ENT_QUOTES, 'UTF-8') . '</td>
  </tr>
  ';
  }
}
?>

</table>
</div>
</div>
</div>
</div>
<script>
      var ngwIsCsvExport = <?= (isset($_GET['export']) && $_GET['export'] == 'csv') ? 'true' : 'false'; ?>;
      function downloadCSV(csv, filename) {
        var csvFile;
        var downloadLink;
        csvFile = new Blob([csv], {type: ngwIsCsvExport ? "text/csv;charset=utf-8;" : "text/plain;charset=utf-8;"});
        downloadLink = document.createElement("a");
        downloadLink.download = filename;
        downloadLink.href = window.URL.createObjectURL(csvFile);
        downloadLink.style.display = "none";
        document.body.appendChild(downloadLink);
        downloadLink.click();
        }
        
        function exportTableToCSV(filename) {
          var csv = [];
          var rows = document.querySelectorAll("#export tr");
          
         for (var i = 0; i < rows.length; i++) {
            var row = [], cols = rows[i].querySelectorAll("td, th");
         for (var j = 0; j < cols.length; j++) {
            var val = cols[j].innerText || "";
            if (ngwIsCsvExport && /[",\r\n]/.test(val)) {
              val = '"' + val.replace(/"/g, '""') + '"';
            }
            row.push(val);
         }
        csv.push(row.join(","));
        }
        downloadCSV(csv.join("\n"), filename);
        }
</script>
	
	
