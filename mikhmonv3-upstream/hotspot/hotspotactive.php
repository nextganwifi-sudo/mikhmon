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
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}
// hide all error
error_reporting(0);
if (!isset($_SESSION["mikhmon"])) {
	header("Location:../admin.php?id=login");
	exit;
}

// load session MikroTik
$session = isset($_GET['session']) ? trim((string)$_GET['session']) : '';
$serveractive = isset($_GET['server']) ? trim((string)$_GET['server']) : '';

include_once(__DIR__ . '/../include/reseller_acl.php');
if ((function_exists('ngwIsCurrentSessionRevoked') && ngwIsCurrentSessionRevoked()) ||
	(isset($_SESSION['mikhmon_last_activity']) && (time() - (int)$_SESSION['mikhmon_last_activity']) > 300)) {
	$_SESSION = array();
	@session_unset();
	@session_destroy();
	ngwClearSessionCookie();
	http_response_code(401);
	exit('Session expired.');
}
if ($session === '' || $session === 'mikhmon' || !canAccessRouterSession($session) || !hasResellerPermission('view_active')) {
	session_write_close();
	http_response_code(403);
	exit('Access denied.');
}

// load config
include(__DIR__ . '/../include/config.php');
if (!isset($data[$session]) || !is_array($data[$session])) {
	session_write_close();
	http_response_code(404);
	exit('Router session not found.');
}
include(__DIR__ . '/../include/readcfg.php');

// lang
include(__DIR__ . '/../include/lang.php');
$selected_langid = (isset($langid) && $langid !== '') ? $langid : 'en';
include(__DIR__ . '/../lang/en.php');
$langid = $selected_langid;
if ($langid !== 'en' && is_file(__DIR__ . '/../lang/'.$langid.'.php')) {
	include(__DIR__ . '/../lang/'.$langid.'.php');
}

// routeros api
session_write_close();
include_once(__DIR__ . '/../lib/routeros_api.class.php');
include_once(__DIR__ . '/../lib/formatbytesbites.php');
include_once(__DIR__ . '/../include/ros_version.php');
$API = new RouterosAPI();
$API->debug = false;
$API->timeout = 8;
$API->connect($iphost, $userhost, decrypt($passwdhost));

if ($serveractive != "") {
	$gethotspotactive = $API->comm("/ip/hotspot/active/print", array("?server" => "" . $serveractive . ""));
	$TotalReg = is_array($gethotspotactive) ? count($gethotspotactive) : 0;
	$counthotspotactive = $TotalReg;
} else {
	$gethotspotactive = $API->comm("/ip/hotspot/active/print");
	$TotalReg = is_array($gethotspotactive) ? count($gethotspotactive) : 0;
	$counthotspotactive = $TotalReg;
}

$userCommentMap = array();
$userPassMap = array();
if ($TotalReg > 0 && !empty($API->connected)) {
	$cacheKey = sha1((string)$session . '|' . (string)$iphost);
	$cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ngw_hs_active_meta_' . $cacheKey . '.json';
	$cacheHit = false;
	if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 60) {
		$rawCache = @file_get_contents($cacheFile);
		$decCache = is_string($rawCache) ? @json_decode($rawCache, true) : null;
		if (is_array($decCache) && isset($decCache['c'], $decCache['p']) && is_array($decCache['c']) && is_array($decCache['p'])) {
			$userCommentMap = $decCache['c'];
			$userPassMap = $decCache['p'];
			$cacheHit = true;
			foreach ($gethotspotactive as $actRow) {
				if (is_array($actRow) && !empty($actRow['user']) && !array_key_exists((string)$actRow['user'], $userPassMap)) {
					$cacheHit = false;
					break;
				}
			}
		}
	}
	if (!$cacheHit) {
		$userCommentMap = array();
		$userPassMap = array();
		$hsUsersForActive = $API->comm("/ip/hotspot/user/print", array(
			".proplist" => "name,password,comment",
		));
		if (is_array($hsUsersForActive)) {
			foreach ($hsUsersForActive as $hsu) {
				if (!is_array($hsu) || empty($hsu['name'])) continue;
				$hsuName = (string)$hsu['name'];
				$hsuComm = isset($hsu['comment']) ? trim((string)$hsu['comment']) : '';
				if ($hsuComm !== '') {
					$userCommentMap[$hsuName] = $hsuComm;
				}
				$hsuPass = isset($hsu['password']) ? (string)$hsu['password'] : (isset($hsu['password.']) ? (string)$hsu['password.'] : '');
				if ($hsuPass === '' && (substr($hsuComm, 0, 3) === 'vc-' || $hsuComm === 'vc')) {
					$hsuPass = $hsuName;
				}
				$userPassMap[$hsuName] = $hsuPass;
			}
			$encodedMeta = @json_encode(array('c' => $userCommentMap, 'p' => $userPassMap));
			if (is_string($encodedMeta)) {
				@file_put_contents($cacheFile, $encodedMeta, LOCK_EX);
				@chmod($cacheFile, 0600);
			}
		}
	}
}
$API->disconnect();

$isBnAct = (isset($langid) && $langid === 'bn');
$canDiscActive = hasResellerPermission('disconnect_active');
?>
<style>
.ngw-ut-backdrop {
	position: fixed;
	inset: 0;
	z-index: 10065;
	background: rgba(2, 6, 23, 0.72);
	backdrop-filter: blur(8px);
	-webkit-backdrop-filter: blur(8px);
	display: none;
	align-items: center;
	justify-content: center;
	padding: 14px;
}
.ngw-ut-backdrop.open {
	display: flex;
}
.ngw-ut-modal {
	--ut-bg: linear-gradient(155deg, rgba(15, 23, 42, 0.96) 0%, rgba(17, 24, 39, 0.98) 100%);
	--ut-card-bg: rgba(30, 41, 59, 0.56);
	--ut-card-bd: rgba(148, 163, 184, 0.22);
	--ut-text: #f1f5f9;
	--ut-muted: rgba(203, 213, 225, 0.72);
	--ut-track: rgba(148, 163, 184, 0.18);
	--ut-dl: #10b981;
	--ut-ul: #38bdf8;
	width: 100%;
	max-width: 560px;
	background: var(--ut-bg);
	color: var(--ut-text);
	border: 1px solid rgba(56, 189, 248, 0.28);
	border-radius: 16px;
	box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55), 0 0 0 1px rgba(255, 255, 255, 0.05) inset;
	overflow: hidden;
	animation: ngwUtFadeIn 0.18s cubic-bezier(0.16, 1, 0.3, 1);
}
body[data-ngw-theme="light"] .ngw-ut-modal,
body:not([data-ngw-ui="aurora"])[data-ngw-theme="blue"] .ngw-ut-modal,
body:not([data-ngw-ui="aurora"])[data-ngw-theme="green"] .ngw-ut-modal,
body:not([data-ngw-ui="aurora"])[data-ngw-theme="pink"] .ngw-ut-modal {
	--ut-bg: linear-gradient(160deg, #ffffff 0%, #f8fafc 100%);
	--ut-card-bg: #ffffff;
	--ut-card-bd: rgba(15, 23, 42, 0.12);
	--ut-text: #0f172a;
	--ut-muted: #64748b;
	--ut-track: rgba(15, 23, 42, 0.09);
	--ut-dl: #059669;
	--ut-ul: #2563eb;
	border-color: rgba(37, 99, 235, 0.22);
	box-shadow: 0 22px 50px rgba(15, 23, 42, 0.18);
}
@keyframes ngwUtFadeIn {
	from { opacity: 0; transform: scale(0.96) translateY(6px); }
	to { opacity: 1; transform: scale(1) translateY(0); }
}
.ngw-ut-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	padding: 13px 16px;
	border-bottom: 1px solid var(--ut-card-bd);
	background: radial-gradient(circle at top left, rgba(56, 189, 248, 0.14), transparent 55%);
}
.ngw-ut-title-wrap {
	display: flex;
	align-items: center;
	gap: 10px;
	min-width: 0;
}
.ngw-ut-pulse {
	width: 10px;
	height: 10px;
	border-radius: 50%;
	background: var(--ut-dl);
	box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.65);
	animation: ngwUtPulse 1.8s infinite;
	flex-shrink: 0;
}
.ngw-ut-pulse.is-paused {
	background: #f59e0b;
	animation: none;
	box-shadow: none;
}
.ngw-ut-pulse.is-offline {
	background: #ef4444;
	animation: none;
	box-shadow: none;
}
@keyframes ngwUtPulse {
	0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.65); }
	70% { box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
	100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
}
.ngw-ut-title-txt {
	min-width: 0;
}
.ngw-ut-title-main {
	font-size: 14.5px;
	font-weight: 800;
	letter-spacing: -0.01em;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.ngw-ut-title-sub {
	font-size: 11.5px;
	color: var(--ut-muted);
	font-family: 'JetBrains Mono', ui-monospace, monospace;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.ngw-ut-head-ctrls {
	display: flex;
	align-items: center;
	gap: 6px;
	flex-shrink: 0;
}
.ngw-ut-icon-btn {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 5px;
	height: 30px;
	padding: 0 10px;
	border-radius: 8px;
	border: 1px solid var(--ut-card-bd);
	background: var(--ut-card-bg);
	color: var(--ut-text);
	font-size: 12px;
	font-weight: 700;
	cursor: pointer;
	transition: border-color 0.15s ease, opacity 0.15s ease;
}
.ngw-ut-icon-btn:hover {
	border-color: var(--ut-ul);
}
.ngw-ut-icon-btn.is-live { color: var(--ut-dl); }
.ngw-ut-icon-btn.is-paused { color: #f59e0b; }
.ngw-ut-close {
	width: 30px;
	padding: 0;
	font-size: 18px;
	line-height: 1;
}
.ngw-ut-body {
	padding: 15px 16px 16px;
}
.ngw-ut-hero-grid {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 11px;
	margin-bottom: 12px;
}
.ngw-ut-card {
	position: relative;
	background: var(--ut-card-bg);
	border: 1px solid var(--ut-card-bd);
	border-radius: 13px;
	padding: 14px 15px;
	overflow: hidden;
	display: flex;
	flex-direction: column;
	gap: 9px;
}
.ngw-ut-card::before {
	content: "";
	position: absolute;
	top: 0;
	left: 0;
	right: 0;
	height: 2px;
}
.ngw-ut-card.is-dl::before {
	background: linear-gradient(90deg, transparent, var(--ut-dl), transparent);
}
.ngw-ut-card.is-ul::before {
	background: linear-gradient(90deg, transparent, var(--ut-ul), transparent);
}
.ngw-ut-card-top {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 6px;
}
.ngw-ut-dir {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	font-size: 12.5px;
	font-weight: 700;
}
.ngw-ut-card.is-dl .ngw-ut-dir { color: var(--ut-dl); }
.ngw-ut-card.is-ul .ngw-ut-dir { color: var(--ut-ul); }
.ngw-ut-code {
	font-size: 10.5px;
	font-weight: 700;
	letter-spacing: 0.06em;
	color: var(--ut-muted);
	font-family: 'JetBrains Mono', ui-monospace, monospace;
}
.ngw-ut-val {
	display: flex;
	align-items: baseline;
	gap: 6px;
	font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
	font-variant-numeric: tabular-nums;
	line-height: 1.05;
}
.ngw-ut-num {
	font-size: clamp(1.55rem, 4.5vw, 2.2rem);
	font-weight: 800;
	letter-spacing: -0.025em;
}
.ngw-ut-unit {
	font-size: 0.95rem;
	font-weight: 700;
	color: var(--ut-muted);
}
.ngw-ut-bar {
	height: 5px;
	border-radius: 99px;
	background: var(--ut-track);
	overflow: hidden;
}
.ngw-ut-fill {
	height: 100%;
	width: 100%;
	border-radius: 99px;
	transform-origin: left center;
	transform: scaleX(0);
	transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}
.ngw-ut-card.is-dl .ngw-ut-fill {
	background: linear-gradient(90deg, #059669, #34d399);
	box-shadow: 0 0 10px rgba(16, 185, 129, 0.45);
}
.ngw-ut-card.is-ul .ngw-ut-fill {
	background: linear-gradient(90deg, #0284c7, #38bdf8);
	box-shadow: 0 0 10px rgba(56, 189, 248, 0.45);
}
.ngw-ut-meta {
	font-size: 11.5px;
	color: var(--ut-muted);
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.ngw-ut-stats {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 8px;
}
.ngw-ut-stat {
	background: var(--ut-card-bg);
	border: 1px solid var(--ut-card-bd);
	border-radius: 10px;
	padding: 8px 10px;
	min-width: 0;
}
.ngw-ut-stat-lbl {
	font-size: 10.5px;
	color: var(--ut-muted);
	margin-bottom: 2px;
	white-space: nowrap;
}
.ngw-ut-stat-val {
	font-size: 12.5px;
	font-weight: 700;
	font-family: 'JetBrains Mono', ui-monospace, monospace;
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.ngw-ut-foot {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	margin-top: 11px;
	font-size: 11.5px;
	color: var(--ut-muted);
}
.ngw-ut-offline-banner {
	display: none;
	margin-bottom: 10px;
	padding: 8px 11px;
	border-radius: 8px;
	background: rgba(239, 68, 68, 0.16);
	border: 1px solid rgba(239, 68, 68, 0.45);
	color: #f87171;
	font-size: 12px;
	font-weight: 600;
}
.ngw-ut-offline-banner.is-shown {
	display: flex;
	align-items: center;
	gap: 7px;
}
@media (max-width: 560px) {
	.ngw-ut-hero-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
	.ngw-ut-card { padding: 11px 11px; }
	.ngw-ut-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 340px) {
	.ngw-ut-hero-grid, .ngw-ut-stats { grid-template-columns: 1fr; }
}
.ngw-act-hd-flex {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 8px 12px;
	width: 100%;
}
.ngw-act-hd-flex h3 {
	margin: 0;
	display: inline-flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 6px;
}
.ngw-act-search-wrap {
	position: relative;
	width: 170px;
	max-width: 100%;
	flex-shrink: 0;
}
.ngw-act-search-ico {
	position: absolute;
	left: 8px;
	top: 50%;
	transform: translateY(-50%);
	font-size: 10.5px;
	opacity: 0.62;
	pointer-events: none;
	z-index: 2;
}
body input#ngwActiveSearchInput.ngw-act-search-input,
#ngwActiveSearchInput.ngw-act-search-input {
	width: 100% !important;
	min-height: 26px !important;
	height: 26px !important;
	margin: 0 !important;
	padding: 0 22px 0 24px !important;
	font-size: 11.5px !important;
	line-height: 1.2 !important;
	border-radius: 7px !important;
	box-sizing: border-box !important;
	background: rgba(15, 23, 42, 0.35);
	border: 1px solid rgba(148, 163, 184, 0.28);
	color: inherit;
	outline: none;
	transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
body[data-ngw-theme="light"] input#ngwActiveSearchInput.ngw-act-search-input {
	background: #ffffff;
	border-color: rgba(15, 23, 42, 0.18);
	color: #0f172a;
}
body input#ngwActiveSearchInput.ngw-act-search-input:focus,
#ngwActiveSearchInput.ngw-act-search-input:focus {
	border-color: #38bdf8;
	box-shadow: 0 0 0 2px rgba(56, 189, 248, 0.18);
}
.ngw-act-search-clear {
	position: absolute;
	right: 4px;
	top: 50%;
	transform: translateY(-50%);
	display: none;
	align-items: center;
	justify-content: center;
	width: 16px !important;
	height: 16px !important;
	min-width: 16px !important;
	min-height: 16px !important;
	padding: 0 !important;
	margin: 0 !important;
	border: 0 !important;
	border-radius: 50% !important;
	background: rgba(148, 163, 184, 0.26) !important;
	color: inherit !important;
	font-size: 11px !important;
	line-height: 1 !important;
	cursor: pointer !important;
	z-index: 2;
}
.ngw-act-search-clear.is-shown {
	display: inline-flex;
}
@media (max-width: 750px) {
	.ngw-act-hd-flex {
		gap: 6px 8px;
	}
	.ngw-act-search-wrap {
		width: 136px;
	}
	.ngw-act-search-ico {
		left: 7px;
		font-size: 10px;
	}
	body input#ngwActiveSearchInput.ngw-act-search-input,
	#ngwActiveSearchInput.ngw-act-search-input {
		height: 24px !important;
		min-height: 24px !important;
		padding: 0 20px 0 21px !important;
		font-size: 11px !important;
		border-radius: 6px !important;
	}
	.ngw-act-search-clear {
		width: 15px !important;
		height: 15px !important;
		min-width: 15px !important;
		min-height: 15px !important;
		right: 4px;
		font-size: 10.5px !important;
	}
}
</style>

<div class="row">
<div id="reloadHotspotActive">
<div class="col-12">
	<div class="card">
		<div class="card-header">
			<div class="ngw-act-hd-flex">
				<h3><i class="fa fa-wifi"></i> <?= $_hotspot_active ?> <?php
					if ($serveractive != "") {
						echo "<span>" . htmlspecialchars($serveractive, ENT_QUOTES, 'UTF-8') . "</span>";
					}
					$actCountUnit = ($counthotspotactive < 2) ? ($isBnAct ? " টি আইটেম" : " item") : ($isBnAct ? " টি আইটেম" : " items");
					echo "<span id='ngwActCount' style='font-size:12px; opacity:0.85; font-weight:normal;'>(" . (int)$counthotspotactive . $actCountUnit . ")</span>";
					if ($serveractive != "") {
						echo " <span style='opacity:0.45;'>|</span> <a href='./?hotspot=active&session=" . rawurlencode($session) . "'><i class='fa fa-search'></i> " . ($isBnAct ? 'সব দেখুন' : 'Show all') . "</a>";
					}
				?></h3>
				<div class="ngw-act-search-wrap">
					<i class="fa fa-search ngw-act-search-ico" aria-hidden="true"></i>
					<input type="text" id="ngwActiveSearchInput" class="ngw-act-search-input" autocomplete="off" spellcheck="false" placeholder="<?= $isBnAct ? 'ইউজার, IP, কমেন্ট...' : 'User, IP, note...'; ?>" title="<?= $isBnAct ? 'ইউজারনেম, পাসওয়ার্ড, IP বা কমেন্ট দিয়ে খুঁজুন' : 'Search by username, password, IP or comment'; ?>" aria-label="<?= $isBnAct ? 'অ্যাক্টিভ ইউজার খুঁজুন' : 'Search active users'; ?>">
					<button type="button" id="ngwActSearchClear" class="ngw-act-search-clear ngw-gl-raw" title="<?= $isBnAct ? 'মুছুন' : 'Clear'; ?>" aria-label="Clear">&times;</button>
				</div>
			</div>
        </div>
         <div class="card-body overflow">
<table id="tFilter" class="table table-bordered table-hover text-nowrap">
  <thead>
  <tr>
    <th style="width:1%; text-align:center;" class="align-middle"><?= $isBnAct ? 'অ্যাকশন' : 'Action'; ?></th>
    <th><?= $isBnAct ? 'ইউজার' : 'User'; ?></th>
    <th><?= $isBnAct ? 'অ্যাড্রেস' : 'Address'; ?></th>
    <th><?= $isBnAct ? 'ম্যাক অ্যাড্রেস' : 'Mac Address'; ?></th>
    <th class="text-right"><?= $_uptime ?></th>
    <th class="text-right"><?= $isBnAct ? 'বাকি সময়' : 'Time Left'; ?></th>
    <th><?= $_comment ?></th>
  </tr>
  </thead>
  <tbody>
<?php
for ($i = 0; $i < $TotalReg; $i++) {
	$hotspotactive = $gethotspotactive[$i];
	$id = isset($hotspotactive['.id']) ? (string)$hotspotactive['.id'] : '';
	$user = isset($hotspotactive['user']) ? (string)$hotspotactive['user'] : '';
	$address = isset($hotspotactive['address']) ? (string)$hotspotactive['address'] : '';
	$mac = isset($hotspotactive['mac-address']) ? (string)$hotspotactive['mac-address'] : '';
	$uptime = formatDTM(isset($hotspotactive['uptime']) ? $hotspotactive['uptime'] : '');
	$usesstime = formatDTM(isset($hotspotactive['session-time-left']) ? $hotspotactive['session-time-left'] : '');
	$comment = isset($hotspotactive['comment']) ? trim((string)$hotspotactive['comment']) : '';
	$rawUserComment = isset($userCommentMap[$user]) ? $userCommentMap[$user] : '';
	if ($rawUserComment !== '') {
		$mappedClean = normalizeActivatedVoucherComment($rawUserComment);
		$mappedParsed = parseExpiryFromComment($mappedClean);
		if (!empty($mappedParsed['is_expiry']) || $comment === '' || preg_match('/^(?:vc|up)-/i', $comment)) {
			$comment = $mappedClean;
		}
	} else {
		$comment = normalizeActivatedVoucherComment($comment);
	}
	$userPass = isset($userPassMap[$user]) ? $userPassMap[$user] : '';
	$searchRaw = trim($user . ' ' . $userPass . ' ' . $address . ' ' . $mac . ' ' . $comment . ($rawUserComment !== $comment ? (' ' . $rawUserComment) : ''));
	$searchHaystack = function_exists('mb_strtolower') ? mb_strtolower($searchRaw, 'UTF-8') : strtolower($searchRaw);

	$safeUser = htmlspecialchars($user, ENT_QUOTES, 'UTF-8');
	$safeAddr = htmlspecialchars($address, ENT_QUOTES, 'UTF-8');
	$safeMac = htmlspecialchars($mac, ENT_QUOTES, 'UTF-8');
	$safeSessionUrl = rawurlencode($session);
	$discUrl = './?remove-user-active=' . rawurlencode($id) . '&session=' . $safeSessionUrl;
	$discMsg = $isBnAct
		? ('আপনি কি নিশ্চিত যে ইউজার (' . $user . ') ডিসকানেক্ট করতে চান?')
		: ('Are you sure you want to disconnect user (' . $user . ')?');
	echo "<tr class='ngw-act-row' data-search='" . htmlspecialchars($searchHaystack, ENT_QUOTES, 'UTF-8') . "'>";
	echo "<td style='text-align:center; white-space:nowrap; width:1%;'>";
	echo "<button type='button' class='ngw-dots-btn ngw-gl-raw' onclick='ngwToggleActiveDropdown(event, this)'"
		. " data-uid='" . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . "'"
		. " data-user='" . $safeUser . "'"
		. " data-addr='" . $safeAddr . "'"
		. " data-mac='" . $safeMac . "'"
		. ($canDiscActive ? (" data-disc-url='" . htmlspecialchars($discUrl, ENT_QUOTES, 'UTF-8') . "' data-disc-msg='" . htmlspecialchars($discMsg, ENT_QUOTES, 'UTF-8') . "'") : "")
		. " title='" . ($isBnAct ? 'অ্যাকশন অপশন' : 'Action Options') . "'"
		. " aria-haspopup='menu' aria-expanded='false'><i class='fa fa-ellipsis-v'></i></button>";
	echo "</td>";
	if (hasResellerPermission('edit_user')) {
		echo "<td><a title='Open User " . $safeUser . "' href='./?hotspot-user=" . rawurlencode($user) . "&session=" . $safeSessionUrl . "'><i class='fa fa-edit'></i> " . $safeUser . "</a></td>";
	} else {
		echo "<td>" . $safeUser . "</td>";
	}
	echo "<td>" . $safeAddr . "</td>";
	echo "<td>" . $safeMac . "</td>";
	echo "<td style='text-align:right;'>" . htmlspecialchars((string)$uptime, ENT_QUOTES, 'UTF-8') . "</td>";
	echo "<td style='text-align:right;'>" . htmlspecialchars((string)$usesstime, ENT_QUOTES, 'UTF-8') . "</td>";
	echo "<td>" . htmlspecialchars($comment, ENT_QUOTES, 'UTF-8') . "</td>";
	echo "</tr>";
}
?>
  <tr id="ngwActEmptySearchRow" style="display:none;"><td colspan="7" style="text-align:center; padding:14px; opacity:0.75;"><?= $isBnAct ? 'কোনো ম্যাচিং ইউজার পাওয়া যায়নি।' : 'No matching active users found.'; ?></td></tr>
  </tbody>
</table>
</div>
</div>
</div>
</div>
</div>

<div id="ngwActiveFloatingMenu" class="ngw-floating-action-menu" role="menu">
  <?php if ($canDiscActive) { ?>
  <button type="button" id="ngwActMenuDiscBtn" class="ngw-floating-action-item is-danger ngw-gl-raw" role="menuitem">
    <i class="fa fa-plug"></i><span><?= $isBnAct ? 'ডিসকানেক্ট' : 'Disconnect'; ?></span>
  </button>
  <?php } ?>
  <button type="button" id="ngwActMenuTrafficBtn" class="ngw-floating-action-item is-info ngw-gl-raw" role="menuitem">
    <i class="fa fa-tachometer"></i><span><?= $isBnAct ? 'লাইভ ট্রাফিক' : 'Live Traffic'; ?></span>
  </button>
</div>

<div id="ngwActiveTrafficModal" class="ngw-ut-backdrop" role="dialog" aria-modal="true" aria-labelledby="ngwUtTitleMain">
  <div class="ngw-ut-modal">
    <div class="ngw-ut-head">
      <div class="ngw-ut-title-wrap">
        <span id="ngwUtPulse" class="ngw-ut-pulse"></span>
        <div class="ngw-ut-title-txt">
          <div class="ngw-ut-title-main" id="ngwUtTitleMain"><?= $isBnAct ? 'লাইভ ট্রাফিক মনিটর' : 'Live Traffic'; ?></div>
          <div class="ngw-ut-title-sub" id="ngwUtTitleSub">-</div>
        </div>
      </div>
      <div class="ngw-ut-head-ctrls">
        <button type="button" id="ngwUtToggleBtn" class="ngw-ut-icon-btn is-live ngw-gl-raw">
          <i class="fa fa-pause" id="ngwUtToggleIcon"></i>
          <span id="ngwUtToggleTxt"><?= $isBnAct ? 'লাইভ' : 'Live'; ?></span>
        </button>
        <button type="button" id="ngwUtRefreshBtn" class="ngw-ut-icon-btn ngw-gl-raw" title="<?= $isBnAct ? 'রিফ্রেশ' : 'Refresh'; ?>" aria-label="<?= $isBnAct ? 'রিফ্রেশ' : 'Refresh'; ?>">
          <i class="fa fa-refresh"></i>
        </button>
        <button type="button" id="ngwUtCloseBtn" class="ngw-ut-icon-btn ngw-ut-close ngw-gl-raw" aria-label="Close">&times;</button>
      </div>
    </div>

    <div class="ngw-ut-body">
      <div id="ngwUtOfflineBanner" class="ngw-ut-offline-banner">
        <i class="fa fa-exclamation-triangle"></i>
        <span id="ngwUtOfflineTxt"><?= $isBnAct ? 'ইউজারটি বর্তমানে ডিসকানেক্ট হয়ে গেছে।' : 'User session is no longer online.'; ?></span>
      </div>

      <div class="ngw-ut-hero-grid">
        <div class="ngw-ut-card is-dl">
          <div class="ngw-ut-card-top">
            <span class="ngw-ut-dir"><i class="fa fa-arrow-down"></i> <?= $isBnAct ? 'ডাউনলোড' : 'Download'; ?></span>
            <span class="ngw-ut-code">TX</span>
          </div>
          <div class="ngw-ut-val">
            <span class="ngw-ut-num" id="ngwUtDlNum">0</span>
            <span class="ngw-ut-unit" id="ngwUtDlUnit">bps</span>
          </div>
          <div class="ngw-ut-bar"><div class="ngw-ut-fill" id="ngwUtDlBar"></div></div>
          <div class="ngw-ut-meta" id="ngwUtDlMeta"><?= $isBnAct ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps'; ?></div>
        </div>

        <div class="ngw-ut-card is-ul">
          <div class="ngw-ut-card-top">
            <span class="ngw-ut-dir"><i class="fa fa-arrow-up"></i> <?= $isBnAct ? 'আপলোড' : 'Upload'; ?></span>
            <span class="ngw-ut-code">RX</span>
          </div>
          <div class="ngw-ut-val">
            <span class="ngw-ut-num" id="ngwUtUlNum">0</span>
            <span class="ngw-ut-unit" id="ngwUtUlUnit">bps</span>
          </div>
          <div class="ngw-ut-bar"><div class="ngw-ut-fill" id="ngwUtUlBar"></div></div>
          <div class="ngw-ut-meta" id="ngwUtUlMeta"><?= $isBnAct ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps'; ?></div>
        </div>
      </div>

      <div class="ngw-ut-stats">
        <div class="ngw-ut-stat">
          <div class="ngw-ut-stat-lbl"><?= $isBnAct ? 'মোট ডাউনলোড' : 'Downloaded'; ?></div>
          <div class="ngw-ut-stat-val" id="ngwUtTotDl">0 B</div>
        </div>
        <div class="ngw-ut-stat">
          <div class="ngw-ut-stat-lbl"><?= $isBnAct ? 'মোট আপলোড' : 'Uploaded'; ?></div>
          <div class="ngw-ut-stat-val" id="ngwUtTotUl">0 B</div>
        </div>
        <div class="ngw-ut-stat">
          <div class="ngw-ut-stat-lbl"><?= $isBnAct ? 'আপটাইম' : 'Uptime'; ?></div>
          <div class="ngw-ut-stat-val" id="ngwUtUptime">-</div>
        </div>
      </div>

      <div class="ngw-ut-foot">
        <span id="ngwUtLimit"><?= $isBnAct ? 'লিমিট: -' : 'Limit: -'; ?></span>
        <span id="ngwUtUpdated">--:--:--</span>
      </div>
    </div>
  </div>
</div>

<script>
(function() {
  if (typeof window._ngwActCleanup === 'function') {
    try { window._ngwActCleanup(); } catch (e) {}
  }

  var isBn = <?= $isBnAct ? 'true' : 'false'; ?>;
  var sessionId = <?= json_encode((string)$session, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

  var freshMenu = document.getElementById('ngwActiveFloatingMenu');
  var existingBodyMenu = document.body.querySelector(':scope > #ngwActiveFloatingMenu');
  if (existingBodyMenu && existingBodyMenu !== freshMenu && existingBodyMenu.parentNode) {
    existingBodyMenu.parentNode.removeChild(existingBodyMenu);
  }
  if (freshMenu && freshMenu.parentNode !== document.body) {
    document.body.appendChild(freshMenu);
  }
  var menu = freshMenu || document.getElementById('ngwActiveFloatingMenu');

  var freshModal = document.getElementById('ngwActiveTrafficModal');
  var existingBodyModal = document.body.querySelector(':scope > #ngwActiveTrafficModal');
  var modal = existingBodyModal || freshModal;
  if (existingBodyModal && freshModal && existingBodyModal !== freshModal && freshModal.parentNode) {
    freshModal.parentNode.removeChild(freshModal);
  } else if (modal && modal.parentNode !== document.body) {
    document.body.appendChild(modal);
  }

  var activeBtn = null;
  var curRow = null;

  window.ngwCloseActiveDropdowns = function() {
    if (menu) menu.style.display = 'none';
    if (activeBtn) {
      activeBtn.classList.remove('is-open');
      activeBtn.setAttribute('aria-expanded', 'false');
      activeBtn = null;
    }
  };

  window.ngwToggleActiveDropdown = function(e, btn) {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }
    if (!menu || !btn) return;
    var wasSame = (menu.style.display === 'block' && activeBtn === btn);
    window.ngwCloseActiveDropdowns();
    if (wasSame) return;

    curRow = {
      uid: btn.getAttribute('data-uid') || '',
      user: btn.getAttribute('data-user') || '',
      addr: btn.getAttribute('data-addr') || '',
      mac: btn.getAttribute('data-mac') || '',
      discUrl: btn.getAttribute('data-disc-url') || '',
      discMsg: btn.getAttribute('data-disc-msg') || 'Disconnect user?'
    };

    var discEl = document.getElementById('ngwActMenuDiscBtn');
    if (discEl) discEl.style.display = curRow.discUrl ? 'flex' : 'none';

    if (menu.parentNode !== document.body) document.body.appendChild(menu);
    menu.style.visibility = 'hidden';
    menu.style.display = 'block';

    var rect = btn.getBoundingClientRect();
    var menuW = menu.offsetWidth || 156;
    var menuH = menu.offsetHeight || 84;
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

  if (!window._ngwActTrafficState) {
    window._ngwActTrafficState = {
      target: null,
      timer: null,
      xhr: null,
      inFlight: false,
      paused: false,
      peakDl: 0,
      peakUl: 0
    };
  }
  var st = window._ngwActTrafficState;

  function fmtParts(bits) {
    bits = Math.max(0, Number(bits) || 0);
    var sizes = ['bps', 'kbps', 'Mbps', 'Gbps', 'Tbps'];
    if (bits < 1) return { num: '0', unit: 'bps' };
    var i = Math.min(sizes.length - 1, Math.floor(Math.log(bits) / Math.log(1024)));
    var val = bits / Math.pow(1024, i);
    var str = (i === 0) ? String(Math.round(val)) : (val >= 100 ? val.toFixed(1) : val.toFixed(2));
    return { num: str.replace(/\.0+$/, '').replace(/(\.\d*[1-9])0+$/, '$1'), unit: sizes[i] };
  }
  function fmtSpeed(bits) {
    var p = fmtParts(bits);
    return p.num + ' ' + p.unit;
  }
  function barRatio(bits, peak) {
    bits = Math.max(0, Number(bits) || 0);
    if (bits <= 0) return 0;
    var ceil = Math.max(5000000, peak * 1.15);
    var r = Math.log10(bits + 1000) / Math.log10(ceil + 1000);
    return Math.max(0.05, Math.min(1, r));
  }

  function renderTraffic(d) {
    var pulseEl = document.getElementById('ngwUtPulse');
    var offBanner = document.getElementById('ngwUtOfflineBanner');
    if (!d || !d.online) {
      if (pulseEl) pulseEl.className = 'ngw-ut-pulse is-offline';
      if (offBanner) offBanner.classList.add('is-shown');
    } else {
      if (pulseEl) pulseEl.className = 'ngw-ut-pulse' + (st.paused ? ' is-paused' : '');
      if (offBanner) offBanner.classList.remove('is-shown');
    }

    var dl = d ? (parseFloat(typeof d.dlBps !== 'undefined' ? d.dlBps : d.txBps) || 0) : 0;
    var ul = d ? (parseFloat(typeof d.ulBps !== 'undefined' ? d.ulBps : d.rxBps) || 0) : 0;
    if (typeof st.peakDl !== 'number') st.peakDl = 0;
    if (typeof st.peakUl !== 'number') st.peakUl = 0;
    if (dl > st.peakDl) st.peakDl = dl;
    if (ul > st.peakUl) st.peakUl = ul;

    var dlP = fmtParts(dl);
    var ulP = fmtParts(ul);
    var elDlNum = document.getElementById('ngwUtDlNum');
    var elDlUnit = document.getElementById('ngwUtDlUnit');
    var elUlNum = document.getElementById('ngwUtUlNum');
    var elUlUnit = document.getElementById('ngwUtUlUnit');
    if (elDlNum) elDlNum.textContent = dlP.num;
    if (elDlUnit) elDlUnit.textContent = dlP.unit;
    if (elUlNum) elUlNum.textContent = ulP.num;
    if (elUlUnit) elUlUnit.textContent = ulP.unit;

    var elDlBar = document.getElementById('ngwUtDlBar');
    var elUlBar = document.getElementById('ngwUtUlBar');
    if (elDlBar) elDlBar.style.transform = 'scaleX(' + barRatio(dl, st.peakDl).toFixed(3) + ')';
    if (elUlBar) elUlBar.style.transform = 'scaleX(' + barRatio(ul, st.peakUl).toFixed(3) + ')';

    var peakLbl = isBn ? 'পিক' : 'Peak';
    var elDlMeta = document.getElementById('ngwUtDlMeta');
    var elUlMeta = document.getElementById('ngwUtUlMeta');
    var dlPpsVal = (d && (typeof d.dlPps !== 'undefined' ? d.dlPps : d.txPps)) || 0;
    var ulPpsVal = (d && (typeof d.ulPps !== 'undefined' ? d.ulPps : d.rxPps)) || 0;
    if (elDlMeta) elDlMeta.textContent = peakLbl + ': ' + fmtSpeed(st.peakDl) + ' · ' + dlPpsVal + ' pps';
    if (elUlMeta) elUlMeta.textContent = peakLbl + ': ' + fmtSpeed(st.peakUl) + ' · ' + ulPpsVal + ' pps';

    var elDl = document.getElementById('ngwUtTotDl');
    var elUl = document.getElementById('ngwUtTotUl');
    var elUp = document.getElementById('ngwUtUptime');
    var elLim = document.getElementById('ngwUtLimit');
    var elUpd = document.getElementById('ngwUtUpdated');
    if (elDl) elDl.textContent = (d && d.totalDownload) ? d.totalDownload : '0 B';
    if (elUl) elUl.textContent = (d && d.totalUpload) ? d.totalUpload : '0 B';
    if (elUp) elUp.textContent = (d && d.uptime) ? d.uptime : '-';
    if (elLim) {
      var limStr = (d && d.maxLimit) ? d.maxLimit : (isBn ? 'আনলিমিটেড' : 'Unlimited');
      elLim.textContent = (isBn ? 'লিমিট: ' : 'Limit: ') + limStr;
    }
    if (elUpd) {
      var now = new Date();
      elUpd.textContent = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0') + ':' + String(now.getSeconds()).padStart(2, '0');
    }
  }

  function pollUserTraffic(force) {
    if (!modal || !modal.classList.contains('open') || !st.target || st.inFlight) return;
    if (!force && (st.paused || document.hidden)) return;
    st.inFlight = true;
    var url = './hotspot/active_traffic_ajax.php?session=' + encodeURIComponent(sessionId) +
      '&user=' + encodeURIComponent(st.target.user || '') +
      '&uid=' + encodeURIComponent(st.target.uid || '') +
      '&addr=' + encodeURIComponent(st.target.addr || '');

    var ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    st.xhr = ctrl;
    fetch(url, { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined })
      .then(function(r) { return r.json(); })
      .then(function(data) {
        if (data && data.ok) {
          renderTraffic(data);
        }
      })
      .catch(function() {})
      .finally(function() {
        st.inFlight = false;
        st.xhr = null;
      });
  }

  function stopTrafficModal() {
    if (st.timer) { clearInterval(st.timer); st.timer = null; }
    if (st.xhr) { try { st.xhr.abort(); } catch (e) {} st.xhr = null; }
    st.inFlight = false;
    st.target = null;
    if (modal) modal.classList.remove('open');
  }

  function openTrafficModal(row) {
    if (!modal || !row) return;
    stopTrafficModal();
    if (modal.parentNode !== document.body) document.body.appendChild(modal);
    st.target = row;
    st.paused = false;
    st.peakDl = 0;
    st.peakUl = 0;

    var tMain = document.getElementById('ngwUtTitleMain');
    var tSub = document.getElementById('ngwUtTitleSub');
    if (tMain) tMain.textContent = (row.user || '-') + ' · ' + (isBn ? 'লাইভ ট্রাফিক' : 'Live Traffic');
    if (tSub) {
      var parts = [];
      if (row.addr) parts.push(row.addr);
      if (row.mac) parts.push(row.mac);
      tSub.textContent = parts.length ? parts.join(' · ') : '-';
    }

    var tglBtn = document.getElementById('ngwUtToggleBtn');
    var tglIco = document.getElementById('ngwUtToggleIcon');
    var tglTxt = document.getElementById('ngwUtToggleTxt');
    if (tglBtn) tglBtn.className = 'ngw-ut-icon-btn is-live ngw-gl-raw';
    if (tglIco) tglIco.className = 'fa fa-pause';
    if (tglTxt) tglTxt.textContent = isBn ? 'লাইভ' : 'Live';

    renderTraffic({ online: true, txBps: 0, rxBps: 0, dlBps: 0, ulBps: 0, txPps: 0, rxPps: 0, dlPps: 0, ulPps: 0, totalDownload: '0 B', totalUpload: '0 B', uptime: '-', maxLimit: '' });
    modal.classList.add('open');
    pollUserTraffic(true);
    st.timer = setInterval(function() { pollUserTraffic(false); }, 2000);
  }

  var discBtnEl = document.getElementById('ngwActMenuDiscBtn');
  if (discBtnEl) {
    discBtnEl.onclick = function(ev) {
      ev.stopPropagation();
      var r = curRow;
      window.ngwCloseActiveDropdowns();
      if (r && r.discUrl && confirm(r.discMsg)) {
        if (typeof loadpage === 'function') loadpage(r.discUrl);
        else window.location = r.discUrl;
      }
    };
  }

  var trafBtnEl = document.getElementById('ngwActMenuTrafficBtn');
  if (trafBtnEl) {
    trafBtnEl.onclick = function(ev) {
      ev.stopPropagation();
      var r = curRow;
      window.ngwCloseActiveDropdowns();
      if (r) openTrafficModal(r);
    };
  }

  var utToggle = document.getElementById('ngwUtToggleBtn');
  if (utToggle) {
    utToggle.onclick = function() {
      st.paused = !st.paused;
      var tglIco = document.getElementById('ngwUtToggleIcon');
      var tglTxt = document.getElementById('ngwUtToggleTxt');
      var pulseEl = document.getElementById('ngwUtPulse');
      utToggle.className = 'ngw-ut-icon-btn ngw-gl-raw ' + (st.paused ? 'is-paused' : 'is-live');
      if (tglIco) tglIco.className = 'fa ' + (st.paused ? 'fa-play' : 'fa-pause');
      if (tglTxt) tglTxt.textContent = st.paused ? (isBn ? 'বিরতি' : 'Paused') : (isBn ? 'লাইভ' : 'Live');
      if (pulseEl) pulseEl.className = 'ngw-ut-pulse' + (st.paused ? ' is-paused' : '');
      if (!st.paused) pollUserTraffic(true);
    };
  }
  var utRefresh = document.getElementById('ngwUtRefreshBtn');
  if (utRefresh) {
    utRefresh.onclick = function() { pollUserTraffic(true); };
  }
  var utClose = document.getElementById('ngwUtCloseBtn');
  if (utClose) {
    utClose.onclick = stopTrafficModal;
  }
  if (modal) {
    modal.onclick = function(e) {
      if (e.target === modal) stopTrafficModal();
    };
  }

  var searchInp = document.getElementById('ngwActiveSearchInput');
  var searchClr = document.getElementById('ngwActSearchClear');
  var totalActive = <?= (int)$counthotspotactive; ?>;

  function applyActiveSearch(resetPage) {
    var rawQ = searchInp ? searchInp.value : '';
    window._ngwActSearchQuery = rawQ;
    if (searchClr) {
      searchClr.classList.toggle('is-shown', rawQ.trim() !== '');
    }
    var q = rawQ.trim().toLowerCase();
    var tbl = document.querySelector('#reloadHotspotActive #tFilter') || document.getElementById('tFilter');
    if (window.ngwTablePager && tbl) {
      var onUpd = function(st) {
        window._ngwActPage = st.page;
        var emptyRow = document.getElementById('ngwActEmptySearchRow');
        if (emptyRow) {
          emptyRow.style.display = (st.query !== '' && st.matched === 0) ? '' : 'none';
        }
        var cntEl = document.getElementById('ngwActCount');
        if (cntEl) {
          var unit = (totalActive < 2) ? (isBn ? ' টি আইটেম' : ' item') : (isBn ? ' টি আইটেম' : ' items');
          cntEl.textContent = (st.query !== '')
            ? ('(' + st.matched + '/' + totalActive + unit + ')')
            : ('(' + totalActive + unit + ')');
        }
      };
      if (!window.ngwTablePager.handles(tbl)) {
        window.ngwTablePager.refresh(tbl, {
          multiToken: true,
          query: q,
          page: (resetPage === false && window._ngwActPage) ? window._ngwActPage : 1,
          onUpdate: onUpd
        });
      } else {
        window.ngwTablePager.setQuery(tbl, q, resetPage !== false);
      }
      return;
    }
    var tokens = q ? q.split(/\s+/) : [];
    var rows = document.querySelectorAll('#reloadHotspotActive #tFilter tbody tr.ngw-act-row');
    var shown = 0;
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      var hay = r.getAttribute('data-search') || (r.textContent || '').toLowerCase();
      var ok = true;
      for (var t = 0; t < tokens.length; t++) {
        if (hay.indexOf(tokens[t]) === -1) {
          ok = false;
          break;
        }
      }
      r.style.display = ok ? '' : 'none';
      if (ok) shown++;
    }
    var emptyRow = document.getElementById('ngwActEmptySearchRow');
    if (emptyRow) {
      emptyRow.style.display = (q !== '' && shown === 0) ? '' : 'none';
    }
    var cntEl = document.getElementById('ngwActCount');
    if (cntEl) {
      var unit = (totalActive < 2) ? (isBn ? ' টি আইটেম' : ' item') : (isBn ? ' টি আইটেম' : ' items');
      cntEl.textContent = (q !== '')
        ? ('(' + shown + '/' + totalActive + unit + ')')
        : ('(' + totalActive + unit + ')');
    }
  }

  if (searchInp) {
    if (typeof window._ngwActSearchQuery === 'string' && window._ngwActSearchQuery !== '') {
      searchInp.value = window._ngwActSearchQuery;
      if (window._ngwActSearchFocused) {
        try {
          searchInp.focus();
          var vLen = searchInp.value.length;
          searchInp.setSelectionRange(vLen, vLen);
        } catch (e) {}
      }
    }
    searchInp.addEventListener('input', function() { applyActiveSearch(true); });
    searchInp.addEventListener('focus', function() { window._ngwActSearchFocused = true; });
    searchInp.addEventListener('blur', function() { window._ngwActSearchFocused = false; });
    searchInp.addEventListener('keydown', function(e) {
      if (e.key === 'Escape' && searchInp.value !== '') {
        e.stopPropagation();
        searchInp.value = '';
        applyActiveSearch(true);
      }
    });
    applyActiveSearch(false);
  }
  if (searchClr) {
    searchClr.addEventListener('click', function() {
      if (searchInp) {
        searchInp.value = '';
        applyActiveSearch(true);
        searchInp.focus();
      }
    });
  }

  function onDocClick(e) {
    if (!e.target.closest || (!e.target.closest('#ngwActiveFloatingMenu') && !e.target.closest('.ngw-dots-btn'))) {
      window.ngwCloseActiveDropdowns();
    }
  }
  function onDocKey(e) {
    if (e.key === 'Escape') {
      window.ngwCloseActiveDropdowns();
      stopTrafficModal();
    }
  }
  document.addEventListener('click', onDocClick);
  document.addEventListener('keydown', onDocKey);
  window.addEventListener('resize', window.ngwCloseActiveDropdowns);
  window.addEventListener('scroll', window.ngwCloseActiveDropdowns, true);

  window._ngwActCleanup = function() {
    document.removeEventListener('click', onDocClick);
    document.removeEventListener('keydown', onDocKey);
    window.removeEventListener('resize', window.ngwCloseActiveDropdowns);
    window.removeEventListener('scroll', window.ngwCloseActiveDropdowns, true);
  };
})();
</script>