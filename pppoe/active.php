<?php
/*
 *  NextGan WiFi Solution — PPPoE Active Sessions
 *  Left-side 3-dot Action column, body-portaled menu & live traffic modal,
 *  and first-login activation / MAC lock sync on load.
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

requireResellerPermission('view_pppoe_active', './admin.php?id=sessions');

$session = isset($_GET['session']) ? (string)$_GET['session'] : '';
if ($session === '' || !canAccessRouterSession($session)) {
  echo "<script>window.location='./admin.php?id=sessions'</script>";
  return;
}

$isRouterConnected = (isset($API) && is_object($API) && !empty($API->connected));
$isBn = (isset($langid) && $langid === 'bn');

// Fetch active sessions once and sync first-login activations, MAC locks & expiry
$actives = $isRouterConnected ? $API->comm("/ppp/active/print") : array();
if ($isRouterConnected) {
  $prefSecrets = null;
  $prefProfiles = null;
  @ngwSyncPppoeLifecycle($API, $prefSecrets, $actives, $prefProfiles, $session);
}
$pppoeActives = array();
if (is_array($actives)) {
  foreach ($actives as $act) {
    $svc = isset($act['service']) ? strtolower($act['service']) : '';
    if ($svc === 'pppoe' || $svc === '') {
      $pppoeActives[] = $act;
    }
  }
}
$totalActive = count($pppoeActives);
$canDisconnectActive = hasResellerPermission('disconnect_pppoe_active');
?>

<div class="row">
  <div class="col-12">
    <div class="card box-bordered">
      <div class="card-header">
        <div class="ngw-pppoe-hdr-row">
          <h3 style="margin:0;">
            <i class="fa fa-wifi text-green"></i> <?= $isBn ? 'অনলাইন ইউজার' : 'Online Users'; ?> (<?= $totalActive; ?>)
            <span class="ngw-pppoe-hdr-links">
              &nbsp; | &nbsp; <a href="./?pppoe=active&session=<?= urlencode($session); ?>" title="<?= $isBn ? 'রিলোড' : 'Reload'; ?>"><i class="fa fa-refresh"></i> <?= $isBn ? 'রিলোড' : 'Reload'; ?></a>
            </span>
            <small id="loader" style="display: none;"><i><i class='fa fa-circle-o-notch fa-spin'></i> Processing... </i></small>
          </h3>
          <div style="display:inline-flex; align-items:center; gap:6px;">
            <input type="text" id="filterTable" class="form-control ngw-pppoe-search" style="width:190px;" placeholder="<?= $isBn ? 'অনলাইন ইউজার খুঁজুন...' : 'Search online users...'; ?>">
          </div>
        </div>
      </div>

      <div class="card-body">
        <?php if (!$isRouterConnected) { ?>
          <div class="bg-danger pd-5 radius-3 mr-b-10 text-white ngw-pppoe-alert"><i class="fa fa-plug"></i> <?= $isBn ? 'রাউটার অফলাইন অথবা API পোর্ট ৮৭২৮ এ পৌঁছানো যাচ্ছে না।' : 'Router is offline or unreachable via API port 8728.'; ?></div>
        <?php } ?>

        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'disconnected') { ?>
          <div class="bg-green pd-5 radius-3 mr-b-10 text-white ngw-pppoe-alert">
            <i class="fa fa-check-circle"></i> <?= $isBn ? 'সেশন সফলভাবে ডিসকানেক্ট করা হয়েছে।' : 'Active session disconnected successfully.'; ?>
          </div>
        <?php } ?>

        <div class="overflow box-bordered" style="max-height:74vh;">
          <table class="table table-bordered table-hover text-nowrap ngw-pppoe-table" id="dataTable" style="font-size:12px; margin-bottom:0;">
            <thead>
              <tr>
                <th style="width:1%; text-align:center;" class="align-middle"><?= $isBn ? 'অ্যাকশন' : 'Action'; ?></th>
                <th style="width:36px;" class="text-center align-middle">#</th>
                <th class="align-middle"><?= $isBn ? 'ইউজারনেম' : 'Username'; ?></th>
                <th class="align-middle"><?= $isBn ? 'আইপি অ্যাড্রেস' : 'IP Address'; ?></th>
                <th class="align-middle"><?= $isBn ? 'ম্যাক / কলার আইডি' : 'Caller ID (MAC)'; ?></th>
                <th class="align-middle"><?= $isBn ? 'সার্ভিস' : 'Service'; ?></th>
                <th class="align-middle"><?= $isBn ? 'আপটাইম' : 'Uptime'; ?></th>
              </tr>
            </thead>
            <tbody>
              <?php
              if (empty($pppoeActives)) {
                echo "<tr><td colspan='7' class='text-center pd-10'>" . ($isBn ? 'বর্তমানে কোনো সক্রিয় অনলাইন সেশন নেই।' : 'No active PPPoE sessions currently connected.') . "</td></tr>";
              } else {
                $idx = 1;
                foreach ($pppoeActives as $act) {
                  $aid = isset($act['.id']) ? (string)$act['.id'] : '';
                  $uname = isset($act['name']) ? (string)$act['name'] : '';
                  $ip = isset($act['address']) && $act['address'] !== '' ? (string)$act['address'] : '-';
                  $callerId = isset($act['caller-id']) && $act['caller-id'] !== '' ? (string)$act['caller-id'] : '-';
                  $svc = isset($act['service']) && $act['service'] !== '' ? strtoupper((string)$act['service']) : 'PPPOE';
                  $uptime = isset($act['uptime']) && $act['uptime'] !== '' ? (string)$act['uptime'] : '-';
                  $ifaceCandidate = isset($act['interface']) && $act['interface'] !== '' ? (string)$act['interface'] : ('<pppoe-' . $uname . '>');
                  $discUrl = './?disconnect-pppoe-active=' . rawurlencode($aid) . '&session=' . rawurlencode($session);
              ?>
                <tr>
                  <td class="align-middle text-center" style="white-space:nowrap; width:1%;">
                    <button type="button" class="ngw-dots-btn ngw-gl-raw" onclick="ngwTogglePppoeActiveMenu(event, this)"
                      data-uname="<?= htmlspecialchars($uname, ENT_QUOTES, 'UTF-8'); ?>"
                      data-iface="<?= htmlspecialchars($ifaceCandidate, ENT_QUOTES, 'UTF-8'); ?>"
                      data-ip="<?= htmlspecialchars($ip, ENT_QUOTES, 'UTF-8'); ?>"
                      data-disc-url="<?= $canDisconnectActive ? htmlspecialchars($discUrl, ENT_QUOTES, 'UTF-8') : ''; ?>"
                      aria-haspopup="true" aria-expanded="false" title="Actions">
                      <i class="fa fa-ellipsis-v"></i>
                    </button>
                  </td>
                  <td class="align-middle text-center" style="font-weight:600; opacity:0.85;"><?= $idx++; ?></td>
                  <td class="align-middle">
                    <a href="./?pppoe=user&user=<?= urlencode($uname); ?>&session=<?= urlencode($session); ?>" style="font-weight:700; text-decoration:none;">
                      <i class="fa fa-user" style="opacity:0.7; margin-right:3px;"></i> <?= htmlspecialchars($uname); ?>
                    </a>
                  </td>
                  <td class="align-middle">
                    <span class="badge bg-green" style="font-family:monospace; font-size:11px;">
                      <?= htmlspecialchars($ip); ?>
                    </span>
                  </td>
                  <td class="align-middle">
                    <code style="font-size:11px;"><?= htmlspecialchars($callerId); ?></code>
                  </td>
                  <td class="align-middle">
                    <span class="badge bg-blue" style="font-size:10px;">
                      <?= htmlspecialchars($svc); ?>
                    </span>
                  </td>
                  <td class="align-middle">
                    <i class="fa fa-clock-o" style="opacity:0.65;"></i> <?= htmlspecialchars($uptime); ?>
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

<!-- Live Traffic Speed Shortcut Modal -->
<style>
  #pppoeTrafficModal{display:none;position:fixed;z-index:10060;inset:0;background:rgba(2,6,23,.72);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:14px;box-sizing:border-box;--ptm-bg:#0f172a;--ptm-hdr:#0b1220;--ptm-card:#162033;--ptm-bd:rgba(148,163,184,.2);--ptm-fg:#f8fafc;--ptm-muted:#94a3b8;--ptm-track:rgba(148,163,184,.22);--ptm-dl:#10b981;--ptm-ul:#38bdf8;}
  body[data-ngw-theme="light"] #pppoeTrafficModal,
  body:not([data-ngw-ui="aurora"])[data-ngw-theme="blue"] #pppoeTrafficModal,
  body:not([data-ngw-ui="aurora"])[data-ngw-theme="green"] #pppoeTrafficModal,
  body:not([data-ngw-ui="aurora"])[data-ngw-theme="pink"] #pppoeTrafficModal{background:rgba(15,23,42,.45);--ptm-bg:#ffffff;--ptm-hdr:#f8fafc;--ptm-card:#f1f5f9;--ptm-bd:rgba(15,23,42,.12);--ptm-fg:#0f172a;--ptm-muted:#64748b;--ptm-track:rgba(15,23,42,.12);--ptm-dl:#059669;--ptm-ul:#2563eb;}
  .ptm-dialog{width:100%;max-width:560px;background:var(--ptm-bg);color:var(--ptm-fg);border:1px solid var(--ptm-bd);border-radius:14px;overflow:hidden;box-shadow:0 20px 44px rgba(0,0,0,.45);}
  .ptm-hdr{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:13px 16px;background:var(--ptm-hdr);border-bottom:1px solid var(--ptm-bd);}
  .ptm-title{margin:0;font-size:14.5px;font-weight:700;display:flex;align-items:center;gap:8px;min-width:0;color:var(--ptm-fg);}
  .ptm-title span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  .ptm-close{background:transparent;border:1px solid var(--ptm-bd);color:var(--ptm-muted);width:34px;height:34px;border-radius:8px;font-size:18px;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;}
  .ptm-body{padding:14px 16px;}
  .ptm-info-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:12px;font-size:12px;color:var(--ptm-muted);}
  .ptm-info-meta{display:flex;flex-wrap:wrap;align-items:center;gap:8px;min-width:0;}
  .ptm-code{color:var(--ptm-fg);background:var(--ptm-card);border:1px solid var(--ptm-bd);padding:2px 7px;border-radius:6px;font-family:'JetBrains Mono',ui-monospace,monospace;font-size:11.5px;}
  .ptm-state{font-size:11.5px;font-weight:700;color:var(--ptm-dl);display:inline-flex;align-items:center;gap:5px;white-space:nowrap;}
  .ptm-state.is-wait{color:#f59e0b;}
  .ptm-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;}
  .ptm-card{background:var(--ptm-card);border:1px solid var(--ptm-bd);border-radius:11px;padding:12px 14px;display:flex;flex-direction:column;gap:7px;min-width:0;}
  .ptm-card-top{display:flex;align-items:center;justify-content:space-between;gap:6px;}
  .ptm-dir{font-size:12px;font-weight:700;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;}
  .ptm-dl .ptm-dir{color:var(--ptm-dl);}
  .ptm-ul .ptm-dir{color:var(--ptm-ul);}
  .ptm-tag{font-size:10.5px;font-weight:700;color:var(--ptm-muted);font-family:'JetBrains Mono',ui-monospace,monospace;}
  .ptm-val{display:flex;align-items:baseline;gap:5px;font-family:'JetBrains Mono',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-variant-numeric:tabular-nums;line-height:1.1;}
  .ptm-num{font-size:clamp(1.3rem,4.5vw,1.85rem);font-weight:800;letter-spacing:-.02em;}
  .ptm-unit{font-size:clamp(.78rem,2vw,.92rem);font-weight:700;color:var(--ptm-muted);}
  .ptm-bar{height:4px;border-radius:99px;background:var(--ptm-track);overflow:hidden;}
  .ptm-fill{height:100%;width:100%;border-radius:99px;transform-origin:left center;transform:scaleX(0);transition:transform .28s cubic-bezier(.16,1,.3,1);}
  .ptm-dl .ptm-fill{background:var(--ptm-dl);}
  .ptm-ul .ptm-fill{background:var(--ptm-ul);}
  .ptm-meta{font-size:11px;color:var(--ptm-muted);font-variant-numeric:tabular-nums;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  .ptm-foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-top:12px;padding-top:10px;border-top:1px solid var(--ptm-bd);font-size:12px;color:var(--ptm-muted);font-variant-numeric:tabular-nums;}
  .ptm-btn-row{display:flex;align-items:center;gap:8px;}
  .ptm-btn{height:34px;padding:0 12px;border-radius:8px;border:1px solid var(--ptm-bd);background:var(--ptm-card);color:var(--ptm-fg);font-size:12px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;}
  @media (max-width:480px){
    .ptm-body{padding:12px;}
    .ptm-grid{gap:8px;}
    .ptm-card{padding:10px 11px;}
    .ptm-btn{height:38px;}
  }
  @media (max-width:320px){
    .ptm-grid{grid-template-columns:1fr;}
  }
  @media (prefers-reduced-motion:reduce){
    .ptm-fill{transition:none !important;}
  }
</style>

<div id="pppoeTrafficModal">
  <div class="ptm-dialog">
    <div class="ptm-hdr">
      <h3 class="ptm-title">
        <i class="fa fa-tachometer" style="color:var(--ptm-dl);"></i>
        <span><?= $isBn ? 'লাইভ স্পিড' : 'Live Speed'; ?> &mdash; <b id="ptmUsername" style="color:var(--ptm-ul);">-</b></span>
      </h3>
      <button type="button" class="ptm-close ngw-gl-raw" onclick="closePppoeLiveTraffic()" aria-label="Close">&times;</button>
    </div>

    <div class="ptm-body">
      <div class="ptm-info-row">
        <div class="ptm-info-meta">
          <span><?= $isBn ? 'ইন্টারফেস' : 'Interface'; ?>: <code id="ptmInterface" class="ptm-code">-</code></span>
          <span>IP: <code id="ptmIp" class="ptm-code">-</code></span>
        </div>
        <span id="ptmStatusBadge" class="ptm-state">
          <i class="fa fa-circle" style="font-size:8px;"></i> <?= $isBn ? 'লাইভ (৩সে)' : 'Live (3s)'; ?>
        </span>
      </div>

      <div class="ptm-grid">
        <div class="ptm-card ptm-dl">
          <div class="ptm-card-top">
            <span class="ptm-dir"><i class="fa fa-arrow-down"></i> <?= $isBn ? 'ডাউনলোড' : 'Download'; ?></span>
            <span class="ptm-tag">TX</span>
          </div>
          <div class="ptm-val">
            <span id="ptmDlNum" class="ptm-num">0</span>
            <span id="ptmDlUnit" class="ptm-unit">bps</span>
          </div>
          <div class="ptm-bar"><div id="ptmDlBar" class="ptm-fill"></div></div>
          <div id="ptmDlMeta" class="ptm-meta"><?= $isBn ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps'; ?></div>
        </div>

        <div class="ptm-card ptm-ul">
          <div class="ptm-card-top">
            <span class="ptm-dir"><i class="fa fa-arrow-up"></i> <?= $isBn ? 'আপলোড' : 'Upload'; ?></span>
            <span class="ptm-tag">RX</span>
          </div>
          <div class="ptm-val">
            <span id="ptmUlNum" class="ptm-num">0</span>
            <span id="ptmUlUnit" class="ptm-unit">bps</span>
          </div>
          <div class="ptm-bar"><div id="ptmUlBar" class="ptm-fill"></div></div>
          <div id="ptmUlMeta" class="ptm-meta"><?= $isBn ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps'; ?></div>
        </div>
      </div>

      <div class="ptm-foot">
        <span id="ptmTotalSpeed"><?= $isBn ? 'মোট স্পিড: 0 bps' : 'Total Speed: 0 bps'; ?></span>
        <div class="ptm-btn-row">
          <button type="button" class="ptm-btn ngw-gl-raw" onclick="fetchPtmTraffic()">
            <i class="fa fa-refresh"></i> <?= $isBn ? 'রিফ্রেশ' : 'Refresh'; ?>
          </button>
          <button type="button" class="ptm-btn ngw-gl-raw" onclick="closePppoeLiveTraffic()">
            <i class="fa fa-times"></i> <?= $isBn ? 'বন্ধ করুন' : 'Close'; ?>
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Body-Portaled Floating Action Menu -->
<div id="ngwPppoeActiveMenu" class="ngw-floating-action-menu" role="menu">
  <button type="button" id="ngwPppoeActTrafficBtn" class="ngw-floating-action-item is-info ngw-gl-raw" role="menuitem">
    <i class="fa fa-area-chart"></i><span><?= $isBn ? 'লাইভ ট্রাফিক' : 'Live Traffic'; ?></span>
  </button>
  <?php if ($canDisconnectActive) { ?>
  <a href="#" id="ngwPppoeActDiscBtn" class="ngw-floating-action-item is-danger ngw-gl-raw" role="menuitem">
    <i class="fa fa-power-off"></i><span><?= $isBn ? 'ডিসকানেক্ট' : 'Disconnect'; ?></span>
  </a>
  <?php } ?>
</div>

<script>
var ptmTimer = null;
var ptmSession = <?= json_encode((string)$session, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
var ptmIsBn = <?= $isBn ? 'true' : 'false'; ?>;
var ptmCurrentIface = "";
var ptmPeakDl = 0;
var ptmPeakUl = 0;
var ptmInFlight = false;
var ptmXhr = null;

function ptmFmtParts(bits) {
  bits = Math.max(0, Number(bits) || 0);
  var sizes = ['bps', 'kbps', 'Mbps', 'Gbps', 'Tbps'];
  if (bits < 1) return { num: '0', unit: 'bps' };
  var i = Math.min(sizes.length - 1, Math.floor(Math.log(bits) / Math.log(1024)));
  var val = bits / Math.pow(1024, i);
  var str = (i === 0) ? String(Math.round(val)) : (val >= 100 ? val.toFixed(1) : val.toFixed(2));
  return { num: str.replace(/\.0+$/, '').replace(/(\.\d*[1-9])0+$/, '$1'), unit: sizes[i] };
}
function ptmFmtSpeed(bits) {
  var p = ptmFmtParts(bits);
  return p.num + ' ' + p.unit;
}
function ptmBarRatio(bits, peak) {
  bits = Math.max(0, Number(bits) || 0);
  if (bits <= 0) return 0;
  var ceil = Math.max(5000000, peak * 1.15);
  return Math.max(0.04, Math.min(1, Math.log10(bits + 1000) / Math.log10(ceil + 1000)));
}

function schedulePtmTraffic(delayMs) {
  if (ptmTimer) { clearTimeout(ptmTimer); ptmTimer = null; }
  if (!ptmCurrentIface || document.hidden) return;
  ptmTimer = setTimeout(fetchPtmTraffic, delayMs);
}

function fetchPtmTraffic() {
  if (!ptmCurrentIface || document.hidden || ptmInFlight) return;
  if (ptmTimer) { clearTimeout(ptmTimer); ptmTimer = null; }
  ptmInFlight = true;
  var hadErr = false;

  var doReq = function() {
    return $.ajax({
      url: './traffic/traffic.php?session=' + encodeURIComponent(ptmSession) + '&iface=' + encodeURIComponent(ptmCurrentIface),
      dataType: 'json',
      timeout: 4500,
      success: function(data) {
        if (Array.isArray(data) && data.length >= 2) {
          // For PPPoE user interfaces: Router TX = User Download, Router RX = User Upload
          var dl = parseFloat(data[0] && data[0].data ? data[0].data[0] : 0) || 0;
          var ul = parseFloat(data[1] && data[1].data ? data[1].data[0] : 0) || 0;
          var dlPps = parseInt(data[0] && data[0].pps ? data[0].pps : 0, 10) || 0;
          var ulPps = parseInt(data[1] && data[1].pps ? data[1].pps : 0, 10) || 0;

          if (dl > ptmPeakDl) ptmPeakDl = dl;
          if (ul > ptmPeakUl) ptmPeakUl = ul;

          var dlP = ptmFmtParts(dl);
          var ulP = ptmFmtParts(ul);
          document.getElementById('ptmDlNum').textContent = dlP.num;
          document.getElementById('ptmDlUnit').textContent = dlP.unit;
          document.getElementById('ptmUlNum').textContent = ulP.num;
          document.getElementById('ptmUlUnit').textContent = ulP.unit;

          document.getElementById('ptmDlBar').style.transform = 'scaleX(' + ptmBarRatio(dl, ptmPeakDl).toFixed(3) + ')';
          document.getElementById('ptmUlBar').style.transform = 'scaleX(' + ptmBarRatio(ul, ptmPeakUl).toFixed(3) + ')';

          var peakLbl = ptmIsBn ? 'পিক' : 'Peak';
          document.getElementById('ptmDlMeta').textContent = peakLbl + ': ' + ptmFmtSpeed(ptmPeakDl) + ' · ' + dlPps + ' pps';
          document.getElementById('ptmUlMeta').textContent = peakLbl + ': ' + ptmFmtSpeed(ptmPeakUl) + ' · ' + ulPps + ' pps';
          document.getElementById('ptmTotalSpeed').textContent = (ptmIsBn ? 'মোট স্পিড: ' : 'Total Speed: ') + ptmFmtSpeed(dl + ul);

          var badge = document.getElementById('ptmStatusBadge');
          badge.className = 'ptm-state';
          badge.innerHTML = '<i class="fa fa-circle" style="font-size:8px;"></i> ' + (ptmIsBn ? 'লাইভ' : 'Live');
        }
      },
      error: function() {
        hadErr = true;
        var badge = document.getElementById('ptmStatusBadge');
        badge.className = 'ptm-state is-wait';
        badge.innerHTML = '<i class="fa fa-spinner fa-spin"></i> ' + (ptmIsBn ? 'সংযোগ হচ্ছে...' : 'Connecting...');
      },
      complete: function() {
        ptmInFlight = false;
        ptmXhr = null;
        if (ptmCurrentIface) {
          schedulePtmTraffic(hadErr ? 5000 : 2500);
        }
      }
    });
  };
  ptmXhr = (typeof window.ngwPaceIgnore === 'function') ? window.ngwPaceIgnore(doReq) : doReq();
}

document.addEventListener('visibilitychange', function() {
  if (!ptmCurrentIface) return;
  if (document.hidden) {
    if (ptmTimer) { clearTimeout(ptmTimer); ptmTimer = null; }
  } else if (!ptmInFlight) {
    fetchPtmTraffic();
  }
});

function openPppoeLiveTraffic(uname, iface, ip) {
  ptmCurrentIface = iface;
  ptmPeakDl = 0;
  ptmPeakUl = 0;

  document.getElementById('ptmUsername').textContent = uname;
  document.getElementById('ptmInterface').textContent = iface;
  document.getElementById('ptmIp').textContent = ip;
  document.getElementById('ptmDlNum').textContent = '0';
  document.getElementById('ptmDlUnit').textContent = 'bps';
  document.getElementById('ptmUlNum').textContent = '0';
  document.getElementById('ptmUlUnit').textContent = 'bps';
  document.getElementById('ptmDlBar').style.transform = 'scaleX(0)';
  document.getElementById('ptmUlBar').style.transform = 'scaleX(0)';
  document.getElementById('ptmDlMeta').textContent = ptmIsBn ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps';
  document.getElementById('ptmUlMeta').textContent = ptmIsBn ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps';
  document.getElementById('ptmTotalSpeed').textContent = ptmIsBn ? 'মোট স্পিড: 0 bps' : 'Total Speed: 0 bps';

  var badge = document.getElementById('ptmStatusBadge');
  badge.className = 'ptm-state';
  badge.innerHTML = '<i class="fa fa-circle" style="font-size:8px;"></i> ' + (ptmIsBn ? 'লাইভ' : 'Live');

  var modal = document.getElementById('pppoeTrafficModal');
  if (modal && modal.parentNode !== document.body) {
    document.body.appendChild(modal);
  }
  modal.style.display = 'flex';

  if (ptmTimer) { clearTimeout(ptmTimer); ptmTimer = null; }
  fetchPtmTraffic();
}

function closePppoeLiveTraffic() {
  if (ptmTimer) {
    clearTimeout(ptmTimer);
    ptmTimer = null;
  }
  if (ptmXhr && ptmXhr.readyState !== 4) {
    try { ptmXhr.abort(); } catch (e) {}
  }
  ptmInFlight = false;
  var modal = document.getElementById('pppoeTrafficModal');
  if (modal) modal.style.display = 'none';
  ptmCurrentIface = "";
}

(function() {
  var activeBtn = null;
  var currentTarget = { uname: '', iface: '', ip: '' };
  var menu = document.getElementById('ngwPppoeActiveMenu');
  var modal = document.getElementById('pppoeTrafficModal');
  if (menu && menu.parentNode !== document.body) document.body.appendChild(menu);
  if (modal && modal.parentNode !== document.body) document.body.appendChild(modal);

  window.ngwClosePppoeActiveMenu = function() {
    if (menu) menu.style.display = 'none';
    if (activeBtn) {
      activeBtn.classList.remove('is-open');
      activeBtn.setAttribute('aria-expanded', 'false');
      activeBtn = null;
    }
  };

  window.ngwTogglePppoeActiveMenu = function(e, btn) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    if (!menu || !btn) return;
    var wasSame = (menu.style.display === 'block' && activeBtn === btn);
    window.ngwClosePppoeActiveMenu();
    if (wasSame) return;

    currentTarget.uname = btn.getAttribute('data-uname') || '';
    currentTarget.iface = btn.getAttribute('data-iface') || '';
    currentTarget.ip = btn.getAttribute('data-ip') || '';
    var discUrl = btn.getAttribute('data-disc-url') || '';

    var discEl = document.getElementById('ngwPppoeActDiscBtn');
    if (discEl) {
      discEl.style.display = discUrl ? 'flex' : 'none';
      if (discUrl) discEl.href = discUrl;
    }

    if (menu.parentNode !== document.body) document.body.appendChild(menu);
    menu.style.visibility = 'hidden';
    menu.style.display = 'block';

    var rect = btn.getBoundingClientRect();
    var menuW = menu.offsetWidth || 156;
    var menuH = menu.offsetHeight || 86;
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

  var trafficBtn = document.getElementById('ngwPppoeActTrafficBtn');
  if (trafficBtn) {
    trafficBtn.addEventListener('click', function(ev) {
      ev.stopPropagation();
      var t = { uname: currentTarget.uname, iface: currentTarget.iface, ip: currentTarget.ip };
      window.ngwClosePppoeActiveMenu();
      if (t.uname) openPppoeLiveTraffic(t.uname, t.iface, t.ip);
    });
  }

  var discBtn = document.getElementById('ngwPppoeActDiscBtn');
  if (discBtn) {
    discBtn.addEventListener('click', function(ev) {
      var msg = ptmIsBn ? 'আপনি কি এই সক্রিয় সেশন ডিসকানেক্ট করতে চান?' : 'Disconnect active session?';
      if (!confirm(msg)) {
        ev.preventDefault();
        ev.stopPropagation();
        return;
      }
      window.ngwClosePppoeActiveMenu();
    });
  }

  document.addEventListener('click', function(e) {
    if (modal && e.target === modal) closePppoeLiveTraffic();
    if (!e.target.closest || (!e.target.closest('#ngwPppoeActiveMenu') && !e.target.closest('.ngw-dots-btn'))) {
      window.ngwClosePppoeActiveMenu();
    }
  });
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      window.ngwClosePppoeActiveMenu();
      closePppoeLiveTraffic();
    }
  });
  window.addEventListener('resize', window.ngwClosePppoeActiveMenu);
  window.addEventListener('scroll', window.ngwClosePppoeActiveMenu, true);
})();

// Auto-refresh active sessions in background every 45 seconds when idle
var pppoeReloadTimer = setInterval(function() {
  var filterInput = document.getElementById('filterTable');
  var trafficModal = document.getElementById('pppoeTrafficModal');
  var activeMenu = document.getElementById('ngwPppoeActiveMenu');
  var isTyping = filterInput && (filterInput.value.trim().length > 0 || document.activeElement === filterInput);
  var isModalOpen = trafficModal && trafficModal.style.display === 'flex';
  var isMenuOpen = activeMenu && activeMenu.style.display === 'block';

  if (!isTyping && !isModalOpen && !isMenuOpen && !document.hidden) {
    window.location.reload();
  }
}, 45000);
window.addEventListener('beforeunload', function() {
  closePppoeLiveTraffic();
  if (pppoeReloadTimer) clearInterval(pppoeReloadTimer);
});
</script>
