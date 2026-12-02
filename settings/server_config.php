<?php
/*
 * NextGan WiFi Solution — Server > Config (Hotspot / PPPoE / Both Provisioning)
 * Matches all 4 UIs (Classic, Modern, Compact, Aurora) on Desktop & Mobile.
 */
if (!isset($_SESSION['mikhmon']) || !function_exists('hasServerModuleAccess') || !hasServerModuleAccess()) {
    http_response_code(403);
    echo "<div class='card'><div class='card-body'><div class='alert bg-danger'><i class='fa fa-ban'></i> Access Denied.</div></div></div>";
    return;
}

include_once __DIR__ . '/server_config_helper.php';

$isBn = (isset($langid) && $langid === 'bn');
$cfgCsrf = function_exists('ngwCsrfToken') ? ngwCsrfToken('ngw_admin_csrf') : '';
$selectedRouter = isset($_REQUEST['target_router']) ? trim((string)$_REQUEST['target_router']) : (isset($_GET['session']) ? trim((string)$_GET['session']) : '');

// Collect accessible saved routers for optional direct apply
$savedRouters = array();
if (isset($data) && is_array($data)) {
    foreach ($data as $sKey => $sRow) {
        if ($sKey === 'mikhmon' || !is_array($sRow)) continue;
        if (function_exists('canAccessRouterSession') && !canAccessRouterSession($sKey)) continue;
        $rHost = (isset($sRow[1]) && strpos($sRow[1], '!') !== false) ? explode('!', $sRow[1], 2)[1] : '';
        $rHs = (isset($sRow[4]) && strpos($sRow[4], '%') !== false) ? explode('%', $sRow[4], 2)[1] : '';
        $rDisp = function_exists('getRouterDisplaySessionName') ? getRouterDisplaySessionName($sKey) : $sKey;
        $savedRouters[$sKey] = array(
            'key' => $sKey,
            'label' => ($rHs !== '' && strcasecmp($rHs, $rDisp) !== 0) ? ($rHs . ' (' . $rDisp . ')') : $rDisp,
            'host' => $rHost,
        );
    }
}

$cfgInput = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ngw_sc_action'])) ? $_POST : array();
$cfg = ngwCfgNormalizeInput($cfgInput);
$generatedScript = ngwCfgGenerateScript($cfg);
$applyResults = array();
$applyError = '';
$applySuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ngw_sc_action'])) {
    $act = (string)$_POST['ngw_sc_action'];
    $postedCsrf = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
    if (!function_exists('ngwValidateCsrf') || !ngwValidateCsrf($postedCsrf, 'ngw_admin_csrf')) {
        $applyError = $isBn
            ? 'সিকিউরিটি টোকেন যাচাই ব্যর্থ হয়েছে। পেজটি রিলোড করে আবার চেষ্টা করুন।'
            : 'Security token validation failed. Please reload and try again.';
    } elseif ($act === 'apply') {
        if ($selectedRouter === '' || !isset($savedRouters[$selectedRouter]) || !isset($data[$selectedRouter])) {
            $applyError = $isBn ? 'অনুগ্রহ করে একটি রাউটার সিলেক্ট করুন।' : 'Please select a target router first.';
        } else {
            $rData = $data[$selectedRouter];
            $rHost = explode('!', $rData[1])[1];
            if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $rHost, $sm)) {
                $rHost = substr($rHost, strlen($sm[0]));
            }
            $rUser = explode('@|@', $rData[2])[1];
            $rPass = explode('#|#', $rData[3])[1];

            $API = new RouterosAPI();
            $API->debug = false;
            $API->timeout = 10;
            if ($API->connect($rHost, $rUser, decrypt($rPass))) {
                $applyResults = ngwCfgApplyToRouter($API, $cfg);
                $API->disconnect();
                $errCount = 0;
                foreach ($applyResults as $stepRes) {
                    if ($stepRes['status'] === 'error') $errCount++;
                }
                if ($errCount === 0 && ($cfg['mode'] === 'hotspot' || $cfg['mode'] === 'both') && function_exists('ngwCfgInvalidateProbeCache')) {
                    ngwCfgInvalidateProbeCache((string)($_SESSION['mikhmon'] ?? 'admin'), $selectedRouter);
                }
                if (function_exists('ngwRecordActivity')) {
                    ngwRecordActivity('server_config_applied', array(
                        'router' => $savedRouters[$selectedRouter]['label'],
                        'detail' => strtoupper($cfg['mode']) . ' (ROS v' . $cfg['ros_version'] . ')',
                        'status' => $errCount > 0 ? ('Completed with ' . $errCount . ' warning(s)') : 'Success',
                    ));
                }
                $applySuccess = $errCount === 0
                    ? ($isBn ? 'কনফিগারেশন সফলভাবে রাউটারে অ্যাপ্লাই হয়েছে।' : 'Configuration applied successfully to router.')
                    : ($isBn ? ('কনফিগারেশন সম্পন্ন হয়েছে (' . $errCount . 'টি ধাপে সতর্কতা)।') : ('Configuration completed with ' . $errCount . ' warning(s).'));
            } else {
                $applyError = $isBn
                    ? ('রাউটারে সংযোগ ব্যর্থ হয়েছে (' . htmlspecialchars($rHost, ENT_QUOTES, 'UTF-8') . ')। স্ক্রিপ্টটি কপি করে Winbox Terminal-এ পেস্ট করতে পারেন।')
                    : ('Could not connect to router (' . htmlspecialchars($rHost, ENT_QUOTES, 'UTF-8') . '). You can copy the script below into Winbox Terminal.');
            }
        }
    }
}

$curMode = $cfg['mode'];
$hsSub = $cfg['hs_subnet'];
$pppoeSub = $cfg['pppoe_subnet'];
$cidrOptions = array(16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28);
?>
<style>
.ngw-sc-wrap { max-width: 1180px; margin: 0 auto; }
.ngw-sc-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 12px; }
.ngw-sc-tab {
  display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px;
  border-radius: 7px; font-size: 12.5px; font-weight: 600; cursor: pointer;
  border: 1px solid rgba(148,163,184,0.32); background: rgba(148,163,184,0.1);
  color: inherit; transition: all .15s ease;
}
.ngw-sc-tab.is-active {
  background: #0284c7; border-color: #0284c7; color: #ffffff !important;
  box-shadow: 0 3px 10px rgba(2,132,199,0.28);
}
.ngw-sc-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.ngw-sc-section {
  border: 1px solid rgba(148,163,184,0.24); border-radius: 9px; padding: 12px 14px;
  background: rgba(148,163,184,0.04); margin-bottom: 12px;
}
.ngw-sc-sec-title {
  font-size: 13px; font-weight: 700; margin: 0 0 10px; padding-bottom: 6px;
  border-bottom: 1px solid rgba(148,163,184,0.2); display: flex; align-items: center; gap: 7px;
}
.ngw-sc-field { margin-bottom: 9px; }
.ngw-sc-field label { display: block; font-size: 11.5px; font-weight: 600; margin-bottom: 3px; opacity: .88; }
.ngw-sc-inline { display: flex; gap: 6px; align-items: center; }
.ngw-sc-inline > :first-child { flex: 1; min-width: 0; }
.ngw-sc-meta {
  font-size: 11px; opacity: .84; margin-top: 4px; padding: 5px 8px;
  border-radius: 6px; background: rgba(14,165,233,0.09); border: 1px solid rgba(14,165,233,0.22);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
}
.ngw-sc-script {
  width: 100%; min-height: 260px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 11.5px; line-height: 1.48; padding: 10px 12px; border-radius: 8px;
  border: 1px solid rgba(148,163,184,0.28); background: rgba(15,23,42,0.88); color: #e2e8f0;
  resize: vertical; box-sizing: border-box;
}
.ngw-sc-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; margin-top: 10px; }
.ngw-sc-btn-group { display: flex; flex-wrap: wrap; gap: 7px; align-items: center; }
.ngw-sc-badge { display: inline-block; padding: 2px 7px; border-radius: 4px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; }
.ngw-sc-badge.created { background: rgba(34,197,94,.2); color: #22c55e; }
.ngw-sc-badge.updated { background: rgba(14,165,233,.2); color: #38bdf8; }
.ngw-sc-badge.exists  { background: rgba(148,163,184,.2); color: #94a3b8; }
.ngw-sc-badge.error   { background: rgba(239,68,68,.2); color: #f87171; }
@media (max-width: 768px) {
  .ngw-sc-grid { grid-template-columns: 1fr; }
  .ngw-sc-tab { flex: 1 1 auto; justify-content: center; padding: 7px 10px; font-size: 12px; }
  .ngw-sc-actions { flex-direction: column; align-items: stretch; }
  .ngw-sc-btn-group { width: 100%; }
  .ngw-sc-btn-group .btn, .ngw-sc-btn-group select { flex: 1 1 auto; }
}
</style>

<div class="row ngw-sc-wrap">
  <div class="col-12">
    <div class="card">
      <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <h3 style="margin:0;"><i class="fa fa-sliders"></i> <?= $isBn ? 'সার্ভার কনফিগ (হটস্পট ও পিপিপিওই)' : 'Server Config (Hotspot & PPPoE)'; ?></h3>
      </div>
      <div class="card-body">
        <?php if ($applyError !== '') { ?>
        <div class="alert bg-danger" style="padding:8px 12px;border-radius:6px;margin-bottom:10px;font-size:12.5px;">
          <i class="fa fa-exclamation-triangle"></i> <?= $applyError; ?>
        </div>
        <?php } ?>
        <?php if ($applySuccess !== '') { ?>
        <div class="alert bg-success" style="padding:8px 12px;border-radius:6px;margin-bottom:10px;font-size:12.5px;">
          <i class="fa fa-check-circle"></i> <?= htmlspecialchars($applySuccess, ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php } ?>

        <form method="post" action="./admin.php?id=server-config" id="ngwServerCfgForm">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($cfgCsrf, ENT_QUOTES, 'UTF-8'); ?>">
          <input type="hidden" name="mode" id="ngwCfgModeInput" value="<?= htmlspecialchars($curMode, ENT_QUOTES, 'UTF-8'); ?>">
          <input type="hidden" name="ngw_sc_action" id="ngwCfgActionInput" value="generate">

          <div class="ngw-sc-tabs" role="tablist">
            <button type="button" class="ngw-sc-tab <?= $curMode === 'hotspot' ? 'is-active' : ''; ?>" data-mode="hotspot">
              <i class="fa fa-wifi"></i> <?= $isBn ? 'হটস্পট কনফিগ' : 'Hotspot Config'; ?>
            </button>
            <button type="button" class="ngw-sc-tab <?= $curMode === 'pppoe' ? 'is-active' : ''; ?>" data-mode="pppoe">
              <i class="fa fa-plug"></i> <?= $isBn ? 'পিপিপিওই কনফিগ' : 'PPPoE Config'; ?>
            </button>
            <button type="button" class="ngw-sc-tab <?= $curMode === 'both' ? 'is-active' : ''; ?>" data-mode="both">
              <i class="fa fa-random"></i> <?= $isBn ? 'বোথ কনফিগ (Hotspot + PPPoE)' : 'Both Config (Hotspot + PPPoE)'; ?>
            </button>
          </div>

          <!-- Shared WAN & DNS Settings -->
          <div class="ngw-sc-section">
            <div class="ngw-sc-sec-title">
              <i class="fa fa-globe"></i> <?= $isBn ? 'WAN ও DNS সেটিংস' : 'WAN & DNS Settings'; ?>
            </div>
            <div class="ngw-sc-grid">
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'RouterOS ভার্সন' : 'RouterOS Version'; ?></label>
                <select name="ros_version" id="scRosVer" class="form-control">
                  <option value="7" <?= $cfg['ros_version'] === '7' ? 'selected' : ''; ?>>RouterOS v7</option>
                  <option value="6" <?= $cfg['ros_version'] === '6' ? 'selected' : ''; ?>>RouterOS v6</option>
                </select>
              </div>
              <div class="ngw-sc-field" id="scWanField">
                <label><?= $isBn ? 'WAN DHCP Client ইন্টারফেস' : 'WAN DHCP Client Interface'; ?></label>
                <input type="text" name="wan_iface" id="scWanIface" class="form-control" value="<?= htmlspecialchars($cfg['wan_iface'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="ether1" required>
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'প্রাইমারি DNS' : 'Primary DNS'; ?></label>
                <input type="text" name="dns1" id="scDns1" class="form-control" value="<?= htmlspecialchars($cfg['dns1'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="8.8.8.8" required>
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'সেকেন্ডারি DNS' : 'Secondary DNS'; ?></label>
                <input type="text" name="dns2" id="scDns2" class="form-control" value="<?= htmlspecialchars($cfg['dns2'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="1.1.1.1">
              </div>
            </div>
          </div>

          <!-- Hotspot Section -->
          <div class="ngw-sc-section" id="scHotspotSection" style="display:<?= ($curMode === 'hotspot' || $curMode === 'both') ? 'block' : 'none'; ?>;">
            <div class="ngw-sc-sec-title">
              <i class="fa fa-wifi"></i> <?= $isBn ? 'হটস্পট সার্ভার কনফিগ (ব্রিজের আন্ডারে)' : 'Hotspot Server Config (Under Bridge)'; ?>
            </div>
            <div class="ngw-sc-grid">
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'হটস্পট ব্রিজের নাম' : 'Hotspot Bridge Name'; ?></label>
                <input type="text" name="hs_bridge" id="scHsBridge" class="form-control" value="<?= htmlspecialchars($cfg['hs_bridge'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="bridge-hotspot">
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'ব্রিজ পোর্ট (ঐচ্ছিক, কমা দিয়ে)' : 'Bridge Ports (Optional, comma-separated)'; ?></label>
                <input type="text" name="hs_ports" id="scHsPorts" class="form-control" value="<?= htmlspecialchars(implode(',', $cfg['hs_ports']), ENT_QUOTES, 'UTF-8'); ?>" placeholder="ether2,ether3,ether4">
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'ব্রিজ IP অ্যাড্রেস ও CIDR (স্লাশ)' : 'Bridge IP Address & CIDR (Slash)'; ?></label>
                <div class="ngw-sc-inline">
                  <input type="text" name="hs_ip" id="scHsIp" class="form-control" value="<?= htmlspecialchars($cfg['hs_ip'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="172.16.0.1">
                  <select name="hs_cidr" id="scHsCidr" class="form-control" style="width:92px;flex:0 0 92px;">
                    <?php foreach ($cidrOptions as $sl) { ?>
                    <option value="<?= $sl; ?>" <?= (int)$cfg['hs_cidr'] === $sl ? 'selected' : ''; ?>>/<?= $sl; ?></option>
                    <?php } ?>
                  </select>
                </div>
                <div class="ngw-sc-meta" id="scHsSubnetInfo">
                  Net: <?= htmlspecialchars($hsSub['network_cidr'], ENT_QUOTES, 'UTF-8'); ?> | Pool: <?= htmlspecialchars($hsSub['pool_range'], ENT_QUOTES, 'UTF-8'); ?> (<?= number_format((int)$hsSub['usable_hosts']); ?> IPs)
                </div>
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'হটস্পট সার্ভার ও DNS নাম' : 'Hotspot Server & DNS Name'; ?></label>
                <div class="ngw-sc-inline">
                  <input type="text" name="hs_server_name" id="scHsSrv" class="form-control" value="<?= htmlspecialchars($cfg['hs_server_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="hotspot1" title="Hotspot Server Name">
                  <input type="text" name="hs_dns_name" id="scHsDnsName" class="form-control" value="<?= htmlspecialchars($cfg['hs_dns_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="login.wifi" title="Hotspot DNS Name">
                </div>
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'হটস্পট IP পুল নাম' : 'Hotspot IP Pool Name'; ?></label>
                <input type="text" name="hs_pool_name" id="scHsPool" class="form-control" value="<?= htmlspecialchars($cfg['hs_pool_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="hs-pool">
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'হটস্পট সার্ভার প্রোফাইল' : 'Hotspot Server Profile'; ?></label>
                <input type="text" name="hs_profile_name" id="scHsProf" class="form-control" value="<?= htmlspecialchars($cfg['hs_profile_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="hsprof1">
              </div>
            </div>
          </div>

          <!-- PPPoE Section -->
          <div class="ngw-sc-section" id="scPppoeSection" style="display:<?= ($curMode === 'pppoe' || $curMode === 'both') ? 'block' : 'none'; ?>;">
            <div class="ngw-sc-sec-title">
              <i class="fa fa-plug"></i> <?= $isBn ? 'পিপিপিওই সার্ভার কনফিগ (PPPoE ব্রিজ ও পুল)' : 'PPPoE Server Config (PPPoE Bridge & Pool)'; ?>
            </div>
            <div class="ngw-sc-grid">
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'PPPoE ব্রিজের নাম' : 'PPPoE Bridge Name'; ?></label>
                <input type="text" name="pppoe_bridge" id="scPppoeBridge" class="form-control" value="<?= htmlspecialchars($cfg['pppoe_bridge'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="PPPoE">
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'PPPoE ব্রিজ পোর্ট (ঐচ্ছিক)' : 'PPPoE Bridge Ports (Optional)'; ?></label>
                <input type="text" name="pppoe_ports" id="scPppoePorts" class="form-control" value="<?= htmlspecialchars(implode(',', $cfg['pppoe_ports']), ENT_QUOTES, 'UTF-8'); ?>" placeholder="ether5">
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'PPPoE IP পুল নাম ও সার্ভিস নাম' : 'PPPoE Pool Name & Service Name'; ?></label>
                <div class="ngw-sc-inline">
                  <input type="text" name="pppoe_pool_name" id="scPppoePool" class="form-control" value="<?= htmlspecialchars($cfg['pppoe_pool_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="PPPoE">
                  <input type="text" name="pppoe_service_name" id="scPppoeSrv" class="form-control" value="<?= htmlspecialchars($cfg['pppoe_service_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="PPPoE">
                </div>
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'লোকাল গেটওয়ে IP ও স্লাশ' : 'Local Address & CIDR'; ?></label>
                <div class="ngw-sc-inline">
                  <input type="text" name="pppoe_local_ip" id="scPppoeLocal" class="form-control" value="<?= htmlspecialchars($cfg['pppoe_local_ip'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="10.10.10.1">
                  <select name="pppoe_cidr" id="scPppoeCidr" class="form-control" style="width:92px;flex:0 0 92px;">
                    <?php foreach ($cidrOptions as $sl) { ?>
                    <option value="<?= $sl; ?>" <?= (int)$cfg['pppoe_cidr'] === $sl ? 'selected' : ''; ?>>/<?= $sl; ?></option>
                    <?php } ?>
                  </select>
                </div>
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'PPPoE IP পুল রেঞ্জ' : 'PPPoE IP Pool Range'; ?></label>
                <input type="text" name="pppoe_pool_range" id="scPppoeRange" class="form-control" value="<?= htmlspecialchars($cfg['pppoe_pool_range'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="10.10.10.2-10.10.10.254">
              </div>
              <div class="ngw-sc-field">
                <label><?= $isBn ? 'ডিফল্ট সিক্রেট ইউজার ও পাসওয়ার্ড (default প্রোফাইল)' : 'Default Secret User & Password (default profile)'; ?></label>
                <div class="ngw-sc-inline">
                  <input type="text" name="pppoe_default_user" id="scPppoeUser" class="form-control" value="<?= htmlspecialchars($cfg['pppoe_default_user'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="pppoe-user">
                  <input type="text" name="pppoe_default_pass" id="scPppoePass" class="form-control" value="<?= htmlspecialchars($cfg['pppoe_default_pass'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="123456">
                </div>
              </div>
            </div>
          </div>

          <!-- Action Bar -->
          <div class="ngw-sc-actions">
            <div class="ngw-sc-btn-group">
              <button type="submit" class="btn bg-primary" onclick="document.getElementById('ngwCfgActionInput').value='generate';">
                <i class="fa fa-code"></i> <?= $isBn ? 'স্ক্রিপ্ট জেনারেট' : 'Generate Script'; ?>
              </button>
              <button type="button" class="btn bg-secondary" id="scCopyBtn">
                <i class="fa fa-copy"></i> <?= $isBn ? 'কপি স্ক্রিপ্ট' : 'Copy Script'; ?>
              </button>
            </div>
            <div class="ngw-sc-btn-group">
              <select name="target_router" id="scTargetRouter" class="form-control" style="min-width:200px;width:auto;">
                <option value=""><?= $isBn ? 'হটস্পটবিহীন রাউটার খোঁজা হচ্ছে...' : 'Scanning routers without Hotspot...'; ?></option>
              </select>
              <button type="button" class="btn bg-secondary" id="scProbeRefreshBtn" title="<?= $isBn ? 'রাউটার পুনরায় চেক করুন' : 'Rescan routers'; ?>" style="padding:6px 10px;">
                <i class="fa fa-refresh" id="scProbeRefreshIcon"></i>
              </button>
              <button type="submit" class="btn bg-success" id="scApplyBtn" onclick="document.getElementById('ngwCfgActionInput').value='apply';">
                <i class="fa fa-bolt"></i> <?= $isBn ? 'রাউটারে অ্যাপ্লাই' : 'Apply to Router'; ?>
              </button>
            </div>
          </div>
          <div id="scProbeStatus" style="font-size:11.5px;opacity:.82;margin-top:6px;text-align:right;"></div>
        </form>

        <?php if (!empty($applyResults)) { ?>
        <div class="ngw-sc-section" style="margin-top:12px;">
          <div class="ngw-sc-sec-title"><i class="fa fa-tasks"></i> <?= $isBn ? 'অ্যাপ্লাই রেজাল্ট' : 'Apply Summary'; ?></div>
          <div class="overflow">
            <table class="table table-bordered table-hover text-nowrap" style="font-size:12px;margin:0;">
              <thead>
                <tr>
                  <th><?= $isBn ? 'ধাপ' : 'Step'; ?></th>
                  <th><?= $isBn ? 'স্ট্যাটাস' : 'Status'; ?></th>
                  <th><?= $isBn ? 'বিবরণ' : 'Detail'; ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($applyResults as $row) { ?>
                <tr>
                  <td><?= htmlspecialchars($row['step'], ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><span class="ngw-sc-badge <?= htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                  <td><?= htmlspecialchars($row['detail'], ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        </div>
        <?php } ?>

        <!-- Generated Script Output -->
        <div class="ngw-sc-section" style="margin-top:12px;margin-bottom:0;">
          <div class="ngw-sc-sec-title" style="justify-content:space-between;">
            <span><i class="fa fa-terminal"></i> <?= $isBn ? 'মাইক্রোটিক টার্মিনাল স্ক্রিপ্ট (.rsc)' : 'MikroTik Terminal Script (.rsc)'; ?></span>
            <span id="scCopyStatus" style="font-size:11px;font-weight:600;color:#22c55e;"></span>
          </div>
          <textarea id="scScriptOutput" class="ngw-sc-script" readonly><?= htmlspecialchars($generatedScript, ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  var IS_BN = <?= $isBn ? 'true' : 'false'; ?>;
  var INITIAL_SELECTED_ROUTER = <?= json_encode($selectedRouter); ?>;
  var modeInput = document.getElementById('ngwCfgModeInput');
  var hsSec = document.getElementById('scHotspotSection');
  var pppoeSec = document.getElementById('scPppoeSection');
  var wanField = document.getElementById('scWanField');
  var tabs = document.querySelectorAll('.ngw-sc-tab[data-mode]');
  var outBox = document.getElementById('scScriptOutput');
  var copyBtn = document.getElementById('scCopyBtn');
  var copyStatus = document.getElementById('scCopyStatus');

  function cleanIdent(val, fallback, maxLen) {
    var c = String(val || '').trim().replace(/[^A-Za-z0-9._-]/g, '');
    if (!c) return fallback || '';
    return c.slice(0, maxLen || 48);
  }
  function cleanSecret(val, fallback, maxLen) {
    var c = String(val || '').replace(/[\r\n\t\x00-\x1F\x7F"\\$]/g, '');
    if (!c) return fallback || '123456';
    return c.slice(0, maxLen || 48);
  }
  function parsePorts(raw) {
    var parts = String(raw || '').trim().split(/[\s,;]+/);
    var out = [];
    for (var i = 0; i < parts.length; i++) {
      var p = cleanIdent(parts[i], '', 32);
      if (p && out.indexOf(p) === -1) out.push(p);
    }
    return out;
  }

  function ipToUInt(ip) {
    var p = (ip || '').trim().split('.');
    if (p.length !== 4) return null;
    var n = 0;
    for (var i = 0; i < 4; i++) {
      if (!/^\d+$/.test(p[i])) return null;
      var o = parseInt(p[i], 10);
      if (o < 0 || o > 255) return null;
      n = (n * 256) + o;
    }
    return n;
  }
  function uIntToIp(u) {
    return [(u >>> 24) & 255, (u >>> 16) & 255, (u >>> 8) & 255, u & 255].join('.');
  }
  function calcSubnet(ip, cidr) {
    var u = ipToUInt(ip);
    var c = parseInt(cidr, 10);
    if (u === null || isNaN(c) || c < 16 || c > 30) return null;
    var size = Math.pow(2, 32 - c);
    var net = Math.floor(u / size) * size;
    var bcast = net + size - 1;
    var first = net + 1;
    var last = bcast - 1;
    var pStart = (u === first) ? (first + 1) : first;
    var pEnd = (u === last) ? (last - 1) : last;
    if (pStart > pEnd) { pStart = first; pEnd = last; }
    return {
      gateway: ip.trim(),
      addrCidr: ip.trim() + '/' + c,
      netCidr: uIntToIp(net) + '/' + c,
      pool: uIntToIp(pStart) + '-' + uIntToIp(pEnd),
      hosts: size - 2
    };
  }

  function valOf(id, fb) {
    var el = document.getElementById(id);
    return el ? el.value : (fb || '');
  }

  function rebuildLiveScript() {
    if (!outBox) return;
    var mode = modeInput ? modeInput.value : 'hotspot';
    if (mode !== 'hotspot' && mode !== 'pppoe' && mode !== 'both') mode = 'hotspot';
    var ros = (valOf('scRosVer', '7') === '6') ? '6' : '7';
    var wan = cleanIdent(valOf('scWanIface', 'ether1'), 'ether1', 32);
    var dns1 = valOf('scDns1', '8.8.8.8').trim();
    var dns2 = valOf('scDns2', '1.1.1.1').trim();
    if (ipToUInt(dns1) === null) dns1 = '8.8.8.8';
    if (dns2 !== '' && ipToUInt(dns2) === null) dns2 = '1.1.1.1';
    var dns = dns2 ? (dns1 + ',' + dns2) : dns1;

    var lines = [
      '# =====================================================================',
      '# NextGan WiFi Solution - Auto Server Config (RouterOS v' + ros + ')',
      '# Mode: ' + mode.toUpperCase() + ' | Paste directly into MikroTik New Terminal',
      '# =====================================================================',
      '',
      '# 1. WAN DHCP Client (' + wan + ')',
      ':if ([:len [/ip dhcp-client find interface="' + wan + '"]] = 0) do={ /ip dhcp-client add interface="' + wan + '" add-default-route=yes use-peer-dns=no use-peer-ntp=yes disabled=no comment="NextGan WAN DHCP" } else={ /ip dhcp-client set [find interface="' + wan + '"] add-default-route=yes use-peer-dns=no disabled=no }',
      '',
      '# 2. Global DNS (' + dns + ')',
      '/ip dns set servers=' + dns + ' allow-remote-requests=yes',
      ''
    ];

    if (mode === 'hotspot' || mode === 'both') {
      var hsIpVal = valOf('scHsIp', '172.16.0.1').trim();
      var hsCidrVal = valOf('scHsCidr', '20');
      var hsSub = calcSubnet(hsIpVal, hsCidrVal) || calcSubnet('172.16.0.1', 20);
      var hsBr = cleanIdent(valOf('scHsBridge', 'bridge-hotspot'), 'bridge-hotspot', 40);
      var hsPorts = parsePorts(valOf('scHsPorts', ''));
      var hsPool = cleanIdent(valOf('scHsPool', 'hs-pool'), 'hs-pool', 32);
      var hsSrv = cleanIdent(valOf('scHsSrv', 'hotspot1'), 'hotspot1', 32);
      var hsProf = cleanIdent(valOf('scHsProf', 'hsprof1'), 'hsprof1', 32);
      var hsDnsName = cleanIdent(valOf('scHsDnsName', 'login.wifi'), 'login.wifi', 48);

      lines.push('# 3. Hotspot Bridge (' + hsBr + ')');
      lines.push(':if ([:len [/interface bridge find name="' + hsBr + '"]] = 0) do={ /interface bridge add name="' + hsBr + '" comment="NextGan Hotspot Bridge" }');
      for (var hp = 0; hp < hsPorts.length; hp++) {
        if (hsPorts[hp] === wan) continue;
        lines.push(':if ([:len [/interface bridge port find interface="' + hsPorts[hp] + '"]] = 0) do={ /interface bridge port add bridge="' + hsBr + '" interface="' + hsPorts[hp] + '" }');
      }
      lines.push('');

      lines.push('# 4. Hotspot Bridge IP Address (' + hsSub.addrCidr + ')');
      lines.push(':if ([:len [/ip address find address="' + hsSub.addrCidr + '"]] = 0) do={ /ip address add address=' + hsSub.addrCidr + ' interface="' + hsBr + '" comment="NextGan Hotspot Gateway" }');
      lines.push('');

      lines.push('# 5. Hotspot IP Pool & DHCP Server (DNS: ' + dns + ')');
      lines.push(':if ([:len [/ip pool find name="' + hsPool + '"]] = 0) do={ /ip pool add name="' + hsPool + '" ranges=' + hsSub.pool + ' } else={ /ip pool set [find name="' + hsPool + '"] ranges=' + hsSub.pool + ' }');
      lines.push(':if ([:len [/ip dhcp-server network find address="' + hsSub.netCidr + '"]] = 0) do={ /ip dhcp-server network add address=' + hsSub.netCidr + ' gateway=' + hsSub.gateway + ' dns-server=' + dns + ' comment="NextGan Hotspot Network" } else={ /ip dhcp-server network set [find address="' + hsSub.netCidr + '"] gateway=' + hsSub.gateway + ' dns-server=' + dns + ' }');
      lines.push(':if ([:len [/ip dhcp-server find interface="' + hsBr + '"]] = 0) do={ :if ([:len [/ip dhcp-server find name="hs-dhcp"]] = 0) do={ /ip dhcp-server add name="hs-dhcp" interface="' + hsBr + '" address-pool="' + hsPool + '" lease-time=01:00:00 disabled=no } else={ /ip dhcp-server add name="hs-dhcp-' + hsBr + '" interface="' + hsBr + '" address-pool="' + hsPool + '" lease-time=01:00:00 disabled=no } }');
      lines.push('');

      lines.push('# 6. Hotspot Server Profile & Server (under ' + hsBr + ')');
      lines.push(':if ([:len [/ip hotspot profile find name="' + hsProf + '"]] = 0) do={ /ip hotspot profile add name="' + hsProf + '" hotspot-address=' + hsSub.gateway + ' dns-name="' + hsDnsName + '" login-by=http-chap,http-pap } else={ /ip hotspot profile set [find name="' + hsProf + '"] hotspot-address=' + hsSub.gateway + ' dns-name="' + hsDnsName + '" }');
      lines.push(':if ([:len [/ip hotspot find interface="' + hsBr + '"]] = 0) do={ :if ([:len [/ip hotspot find name="' + hsSrv + '"]] = 0) do={ /ip hotspot add name="' + hsSrv + '" interface="' + hsBr + '" address-pool="' + hsPool + '" profile="' + hsProf + '" disabled=no } else={ /ip hotspot add name="' + hsSrv + '-' + hsBr + '" interface="' + hsBr + '" address-pool="' + hsPool + '" profile="' + hsProf + '" disabled=no } }');
      lines.push('');
    }

    if (mode === 'pppoe' || mode === 'both') {
      var pBr = cleanIdent(valOf('scPppoeBridge', 'PPPoE'), 'PPPoE', 40);
      var pPorts = parsePorts(valOf('scPppoePorts', ''));
      var pPool = cleanIdent(valOf('scPppoePool', 'PPPoE'), 'PPPoE', 32);
      var pLocal = valOf('scPppoeLocal', '10.10.10.1').trim();
      if (ipToUInt(pLocal) === null) pLocal = '10.10.10.1';
      var pSub = calcSubnet(pLocal, valOf('scPppoeCidr', '24')) || calcSubnet('10.10.10.1', 24);
      var pRange = valOf('scPppoeRange', '').trim();
      if (!/^\d{1,3}(\.\d{1,3}){3}-\d{1,3}(\.\d{1,3}){3}$/.test(pRange)) pRange = pSub.pool;
      var pSrv = cleanIdent(valOf('scPppoeSrv', 'PPPoE'), 'PPPoE', 32);
      var pUser = cleanIdent(valOf('scPppoeUser', 'pppoe-user'), 'pppoe-user', 32);
      var pPass = cleanSecret(valOf('scPppoePass', '123456'), '123456', 48);
      var stepOffset = (mode === 'both') ? 7 : 3;

      lines.push('# ' + stepOffset + '. PPPoE Bridge (' + pBr + ')');
      lines.push(':if ([:len [/interface bridge find name="' + pBr + '"]] = 0) do={ /interface bridge add name="' + pBr + '" comment="NextGan PPPoE Bridge" }');
      for (var pp = 0; pp < pPorts.length; pp++) {
        if (pPorts[pp] === wan) continue;
        lines.push(':if ([:len [/interface bridge port find interface="' + pPorts[pp] + '"]] = 0) do={ /interface bridge port add bridge="' + pBr + '" interface="' + pPorts[pp] + '" }');
      }
      lines.push('');

      lines.push('# ' + (stepOffset + 1) + '. PPPoE IP Pool (' + pPool + ')');
      lines.push(':if ([:len [/ip pool find name="' + pPool + '"]] = 0) do={ /ip pool add name="' + pPool + '" ranges=' + pRange + ' } else={ /ip pool set [find name="' + pPool + '"] ranges=' + pRange + ' }');
      lines.push('');

      lines.push('# ' + (stepOffset + 2) + '. Default PPP Profile & PPPoE Server (under ' + pBr + ')');
      lines.push('/ppp profile set [find name="default"] local-address=' + pLocal + ' remote-address="' + pPool + '" dns-server=' + dns);
      lines.push(':if ([:len [/interface pppoe-server server find interface="' + pBr + '" service-name="' + pSrv + '"]] = 0) do={ /interface pppoe-server server add service-name="' + pSrv + '" interface="' + pBr + '" default-profile=default one-session-per-host=yes disabled=no } else={ /interface pppoe-server server set [find interface="' + pBr + '" service-name="' + pSrv + '"] default-profile=default disabled=no }');
      lines.push('');

      lines.push('# ' + (stepOffset + 3) + '. Default PPPoE Secret User (under default profile)');
      lines.push(':if ([:len [/ppp secret find name="' + pUser + '"]] = 0) do={ /ppp secret add name="' + pUser + '" password="' + pPass + '" service=pppoe profile=default comment="NextGan Default PPPoE User" }');
      lines.push('');
    }

    var natStep = (mode === 'both') ? 11 : 7;
    lines.push('# ' + natStep + '. WAN NAT Masquerade (' + wan + ')');
    lines.push(':if ([:len [/ip firewall nat find chain=srcnat out-interface="' + wan + '" action=masquerade]] = 0) do={ /ip firewall nat add chain=srcnat out-interface="' + wan + '" action=masquerade comment="NextGan WAN NAT" }');
    lines.push('');

    lines.push(':log info "NextGan Server Config (' + mode.toUpperCase() + ' ROS v' + ros + ') applied successfully"');
    outBox.value = lines.join('\n');
  }

  function setMode(m) {
    if (modeInput) modeInput.value = m;
    for (var i = 0; i < tabs.length; i++) {
      tabs[i].classList.toggle('is-active', tabs[i].getAttribute('data-mode') === m);
    }
    if (hsSec) hsSec.style.display = (m === 'hotspot' || m === 'both') ? 'block' : 'none';
    if (pppoeSec) pppoeSec.style.display = (m === 'pppoe' || m === 'both') ? 'block' : 'none';
    if (wanField) wanField.style.opacity = '1';
    rebuildLiveScript();
  }
  for (var t = 0; t < tabs.length; t++) {
    tabs[t].addEventListener('click', function () {
      setMode(this.getAttribute('data-mode'));
    });
  }

  var hsIp = document.getElementById('scHsIp');
  var hsCidr = document.getElementById('scHsCidr');
  var hsInfo = document.getElementById('scHsSubnetInfo');
  function refreshHsPreview() {
    if (!hsIp || !hsCidr || !hsInfo) return;
    var sub = calcSubnet(hsIp.value, hsCidr.value);
    hsInfo.textContent = sub
      ? ('Net: ' + sub.netCidr + ' | Pool: ' + sub.pool + ' (' + sub.hosts.toLocaleString() + ' IPs)')
      : 'Invalid IPv4 address';
    rebuildLiveScript();
  }
  if (hsIp) hsIp.addEventListener('input', refreshHsPreview);
  if (hsCidr) hsCidr.addEventListener('change', refreshHsPreview);

  var pLocal = document.getElementById('scPppoeLocal');
  var pCidr = document.getElementById('scPppoeCidr');
  var pRange = document.getElementById('scPppoeRange');
  function refreshPppoeRange() {
    if (!pLocal || !pCidr || !pRange) return;
    var sub = calcSubnet(pLocal.value, pCidr.value);
    if (sub) pRange.value = sub.pool;
    rebuildLiveScript();
  }
  if (pLocal) {
    pLocal.addEventListener('input', refreshPppoeRange);
    pLocal.addEventListener('change', refreshPppoeRange);
  }
  if (pCidr) pCidr.addEventListener('change', refreshPppoeRange);

  // Live-update script on any form input or RouterOS v6/v7 change
  var liveIds = [
    'scRosVer', 'scWanIface', 'scDns1', 'scDns2',
    'scHsBridge', 'scHsPorts', 'scHsSrv', 'scHsDnsName', 'scHsPool', 'scHsProf',
    'scPppoeBridge', 'scPppoePorts', 'scPppoePool', 'scPppoeSrv', 'scPppoeRange', 'scPppoeUser', 'scPppoePass'
  ];
  for (var li = 0; li < liveIds.length; li++) {
    var el = document.getElementById(liveIds[li]);
    if (el) {
      el.addEventListener('input', rebuildLiveScript);
      el.addEventListener('change', rebuildLiveScript);
    }
  }

  function showCopied() {
    if (!copyStatus) return;
    var ros = valOf('scRosVer', '7');
    copyStatus.textContent = IS_BN
      ? ('ROS v' + ros + ' স্ক্রিপ্ট কপি হয়েছে!')
      : ('Copied ROS v' + ros + ' script!');
    setTimeout(function () { if (copyStatus) copyStatus.textContent = ''; }, 2400);
  }

  if (copyBtn && outBox) {
    copyBtn.addEventListener('click', function () {
      rebuildLiveScript();
      var txt = outBox.value || '';
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(txt).then(showCopied, function () {
          outBox.select();
          document.execCommand('copy');
          showCopied();
        });
      } else {
        outBox.select();
        document.execCommand('copy');
        showCopied();
      }
    });
  }

  // Probe saved routers on-demand and show ONLY routers without Hotspot configured
  var routerSel = document.getElementById('scTargetRouter');
  var probeStatus = document.getElementById('scProbeStatus');
  var probeRefreshBtn = document.getElementById('scProbeRefreshBtn');
  var probeRefreshIcon = document.getElementById('scProbeRefreshIcon');

  function escOpt(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
  }

  function loadUnconfiguredRouters(forceRefresh) {
    if (!routerSel) return;
    if (probeRefreshIcon) probeRefreshIcon.classList.add('fa-spin');
    if (probeStatus) {
      probeStatus.textContent = IS_BN
        ? 'হটস্পট কনফিগারবিহীন রাউটার চেক করা হচ্ছে...'
        : 'Checking routers without Hotspot configuration...';
    }
    var url = './settings/server_config_probe.php' + (forceRefresh ? '?refresh=1' : '');
    fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (probeRefreshIcon) probeRefreshIcon.classList.remove('fa-spin');
        if (!res || !res.ok) {
          routerSel.innerHTML = '<option value="">' + (IS_BN ? '-- রাউটার পাওয়া যায়নি --' : '-- No routers found --') + '</option>';
          if (probeStatus) probeStatus.textContent = (res && res.error) ? res.error : '';
          return;
        }
        var list = res.routers || [];
        var st = res.stats || {};
        var html = '<option value="">' + (list.length
          ? (IS_BN ? '-- হটস্পটবিহীন রাউটার সিলেক্ট (' + list.length + ') --' : '-- Select Router without Hotspot (' + list.length + ') --')
          : (IS_BN ? '-- কোনো হটস্পটবিহীন রাউটার নেই --' : '-- No routers without Hotspot --')) + '</option>';
        for (var i = 0; i < list.length; i++) {
          var r = list[i];
          var selAttr = (INITIAL_SELECTED_ROUTER && INITIAL_SELECTED_ROUTER === r.key) ? ' selected' : '';
          html += '<option value="' + escOpt(r.key) + '"' + selAttr + '>' + escOpt(r.label) + ' (' + escOpt(r.host) + ')</option>';
        }
        routerSel.innerHTML = html;
        if (probeStatus) {
          var parts = [];
          parts.push(IS_BN
            ? ('হটস্পট নেই: ' + (st.no_hotspot || 0))
            : ('Without Hotspot: ' + (st.no_hotspot || 0)));
          if (st.has_hotspot) {
            parts.push(IS_BN
              ? ('হটস্পট আছে (লুকানো): ' + st.has_hotspot)
              : ('Already configured (hidden): ' + st.has_hotspot));
          }
          if (st.unreachable) {
            parts.push(IS_BN
              ? ('অফলাইন: ' + st.unreachable)
              : ('Offline: ' + st.unreachable));
          }
          if (st.deduped_skipped) {
            parts.push(IS_BN
              ? ('ডুপ্লিকেট বাদ: ' + st.deduped_skipped)
              : ('Same-ID skipped: ' + st.deduped_skipped));
          }
          if (res.cached) {
            parts.push(IS_BN ? 'ক্যাশ থেকে লোড' : 'Cached');
          }
          probeStatus.textContent = parts.join(' · ');
        }
      })
      .catch(function () {
        if (probeRefreshIcon) probeRefreshIcon.classList.remove('fa-spin');
        routerSel.innerHTML = '<option value="">' + (IS_BN ? '-- রাউটার চেক করা যায়নি --' : '-- Could not scan routers --') + '</option>';
      });
  }

  if (probeRefreshBtn) {
    probeRefreshBtn.addEventListener('click', function () {
      loadUnconfiguredRouters(true);
    });
  }
  loadUnconfiguredRouters(false);
})();
</script>
