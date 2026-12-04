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
if (session_status() !== PHP_SESSION_ACTIVE && !isset($_SESSION)) {
  @session_start();
}
error_reporting(0);
if (!isset($_SESSION["mikhmon"])) {
  header("Location:../admin.php?id=login");
  exit;
}

$getinterface = $API->comm("/interface/print", array(".proplist" => "name,type,running,disabled"));
$getinterface = is_array($getinterface) ? $getinterface : array();

$defaultIface = (isset($iface) && isset($getinterface[$iface - 1]['name'])) ? (string)$getinterface[$iface - 1]['name'] : '';
if ($defaultIface === '' && !empty($getinterface)) {
  foreach ($getinterface as $gi) {
    if (isset($gi['running']) && ($gi['running'] === 'true' || $gi['running'] === true) && !empty($gi['name'])) {
      $defaultIface = (string)$gi['name'];
      break;
    }
  }
  if ($defaultIface === '' && !empty($getinterface[0]['name'])) {
    $defaultIface = (string)$getinterface[0]['name'];
  }
}

// Sort running interfaces first for quick access while preserving name order within groups
$sortedIfaces = $getinterface;
usort($sortedIfaces, function ($a, $b) {
  $ra = (isset($a['running']) && ($a['running'] === 'true' || $a['running'] === true)) ? 1 : 0;
  $rb = (isset($b['running']) && ($b['running'] === 'true' || $b['running'] === true)) ? 1 : 0;
  if ($ra !== $rb) return $rb - $ra;
  return strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
});

$isBnTraffic = (isset($langid) && $langid === 'bn');
?>
<style>
  .ngw-tm-page{--tm-card-bg:rgba(15,23,42,.34);--tm-card-bd:rgba(148,163,184,.22);--tm-sub-bg:rgba(15,23,42,.42);--tm-muted:rgba(226,232,240,.72);--tm-track:rgba(148,163,184,.20);--tm-dl:#10b981;--tm-ul:#38bdf8;--tm-btn-bg:rgba(148,163,184,.14);--tm-btn-bd:rgba(148,163,184,.28);--tm-row-active:rgba(59,130,246,.14);}
  body[data-ngw-theme="light"] .ngw-tm-page{--tm-card-bg:#f8fafc;--tm-card-bd:rgba(15,23,42,.12);--tm-sub-bg:#ffffff;--tm-muted:#64748b;--tm-track:rgba(15,23,42,.10);--tm-dl:#059669;--tm-ul:#2563eb;--tm-btn-bg:#f1f5f9;--tm-btn-bd:rgba(15,23,42,.14);--tm-row-active:rgba(37,99,235,.08);}
  .ngw-tm-pg-hd{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;width:100%;}
  .ngw-tm-pg-title{display:flex;align-items:center;gap:8px;min-width:0;}
  .ngw-tm-pg-title h3{margin:0;white-space:nowrap;}
  .ngw-tm-pg-sub{font-size:12px;color:var(--tm-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  .ngw-tm-pg-ctrls{display:flex;flex-wrap:wrap;align-items:center;gap:7px;flex-shrink:0;}
  .ngw-tm-pg-btn{border:1px solid var(--tm-btn-bd);background:var(--tm-btn-bg);color:inherit;border-radius:8px;padding:0 11px;height:36px;font-size:12.5px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;transition:opacity .15s ease;}
  .ngw-tm-pg-btn:hover{opacity:.88;}
  .ngw-tm-pg-btn.is-live{color:var(--tm-dl);}
  .ngw-tm-pg-btn.is-paused{color:#f59e0b;}
  .ngw-tm-hero-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-bottom:12px;}
  .ngw-tm-hero-card{background:var(--tm-card-bg);border:1px solid var(--tm-card-bd);border-radius:12px;padding:16px 18px;min-width:0;display:flex;flex-direction:column;gap:10px;}
  .ngw-tm-hero-top{display:flex;align-items:center;justify-content:space-between;gap:6px;}
  .ngw-tm-hero-dir{display:inline-flex;align-items:center;gap:7px;font-size:13.5px;font-weight:700;white-space:nowrap;}
  .ngw-tm-dl .ngw-tm-hero-dir{color:var(--tm-dl);}
  .ngw-tm-ul .ngw-tm-hero-dir{color:var(--tm-ul);}
  .ngw-tm-hero-code{font-size:11.5px;font-weight:600;color:var(--tm-muted);font-family:'JetBrains Mono',ui-monospace,monospace;}
  .ngw-tm-hero-val{display:flex;align-items:baseline;gap:6px;font-family:'JetBrains Mono',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-variant-numeric:tabular-nums;line-height:1.08;}
  .ngw-tm-hero-num{font-size:clamp(1.65rem,5vw,2.45rem);font-weight:800;letter-spacing:-.025em;}
  .ngw-tm-hero-unit{font-size:clamp(.88rem,2.2vw,1.08rem);font-weight:700;color:var(--tm-muted);}
  .ngw-tm-hero-bar{height:5px;border-radius:99px;background:var(--tm-track);overflow:hidden;}
  .ngw-tm-hero-fill{height:100%;width:100%;border-radius:99px;transform-origin:left center;transform:scaleX(0);transition:transform .28s cubic-bezier(.16,1,.3,1);}
  .ngw-tm-dl .ngw-tm-hero-fill{background:var(--tm-dl);}
  .ngw-tm-ul .ngw-tm-hero-fill{background:var(--tm-ul);}
  .ngw-tm-hero-meta{font-size:12px;color:var(--tm-muted);font-variant-numeric:tabular-nums;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  .ngw-tm-strip{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;padding:10px 14px;border-radius:10px;background:var(--tm-card-bg);border:1px solid var(--tm-card-bd);font-size:12.5px;font-variant-numeric:tabular-nums;margin-bottom:14px;}
  .ngw-tm-if-hd{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:9px;font-size:13px;font-weight:700;}
  .ngw-tm-if-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:10px;}
  .ngw-tm-if-item{border:1px solid var(--tm-card-bd);background:var(--tm-card-bg);border-radius:11px;padding:11px 12px;cursor:pointer;display:flex;flex-direction:column;gap:8px;text-align:left;color:inherit;transition:border-color .15s ease,background-color .15s ease;}
  .ngw-tm-if-item:hover{border-color:var(--tm-ul);}
  .ngw-tm-if-item.active{border-color:var(--tm-ul);background:var(--tm-row-active);}
  .ngw-tm-if-top{display:flex;align-items:center;justify-content:space-between;gap:8px;}
  .ngw-tm-if-name{font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  .ngw-tm-if-state{font-size:11px;font-weight:700;white-space:nowrap;flex-shrink:0;}
  .ngw-tm-if-state.up{color:var(--tm-dl);}
  .ngw-tm-if-state.down{color:var(--tm-muted);}
  .ngw-tm-if-speeds{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;}
  .ngw-tm-if-sp{background:var(--tm-sub-bg);border:1px solid var(--tm-card-bd);border-radius:8px;padding:7px 9px;min-width:0;display:flex;flex-direction:column;gap:2px;}
  .ngw-tm-if-lbl{font-size:10.5px;font-weight:700;display:inline-flex;align-items:center;gap:4px;white-space:nowrap;}
  .ngw-tm-if-sp.is-dl .ngw-tm-if-lbl{color:var(--tm-dl);}
  .ngw-tm-if-sp.is-ul .ngw-tm-if-lbl{color:var(--tm-ul);}
  .ngw-tm-if-val{font-family:'JetBrains Mono',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-variant-numeric:tabular-nums;font-size:13.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  @media (max-width:640px){
    .ngw-tm-pg-ctrls{gap:6px;}
    .ngw-tm-pg-btn{height:36px;padding:0 10px;}
    .ngw-tm-hero-grid{gap:8px;}
    .ngw-tm-hero-card{padding:12px 12px;gap:7px;}
    .ngw-tm-hero-dir{font-size:12px;}
    .ngw-tm-hero-meta{font-size:11px;}
    .ngw-tm-if-list{grid-template-columns:1fr;gap:8px;}
    .ngw-tm-if-item{padding:10px 11px;min-height:44px;}
    .ngw-tm-if-val{font-size:13px;}
  }
  @media (max-width:320px){
    .ngw-tm-hero-grid,.ngw-tm-if-speeds{grid-template-columns:1fr;}
  }
  @media (prefers-reduced-motion:reduce){
    .ngw-tm-hero-fill,.ngw-tm-pg-btn,.ngw-tm-if-item{transition:none !important;}
  }
</style>

<div class="card ngw-tm-page" id="ngwTmRoot">
  <div class="card-header">
    <div class="ngw-tm-pg-hd">
      <div class="ngw-tm-pg-title">
        <h3><i class="fa fa-tachometer"></i> <?= $_traffic_monitor ?></h3>
        <span class="ngw-tm-pg-sub" id="ngwTmActiveLabel">· <?= htmlspecialchars($defaultIface !== '' ? $defaultIface : '--', ENT_QUOTES, 'UTF-8'); ?></span>
      </div>
      <div class="ngw-tm-pg-ctrls">
        <button type="button" id="ngwTmToggleBtn" class="ngw-tm-pg-btn is-live ngw-gl-raw">
          <i class="fa fa-pause" id="ngwTmToggleIcon"></i>
          <span id="ngwTmToggleTxt"><?= $isBnTraffic ? 'লাইভ' : 'Live'; ?></span>
        </button>
        <button type="button" id="ngwTmRefreshBtn" class="ngw-tm-pg-btn ngw-gl-raw" title="<?= $isBnTraffic ? 'রিফ্রেশ' : 'Refresh'; ?>" aria-label="<?= $isBnTraffic ? 'রিফ্রেশ' : 'Refresh'; ?>">
          <i class="fa fa-refresh"></i>
        </button>
      </div>
    </div>
  </div>

  <div class="card-body">
    <div class="ngw-tm-hero-grid" id="ngwTmHeroGrid">
      <div class="ngw-tm-hero-card ngw-tm-dl">
        <div class="ngw-tm-hero-top">
          <span class="ngw-tm-hero-dir"><i class="fa fa-arrow-down"></i> <?= $isBnTraffic ? 'ডাউনলোড স্পিড' : 'Download Speed'; ?></span>
          <span class="ngw-tm-hero-code">RX</span>
        </div>
        <div class="ngw-tm-hero-val">
          <span class="ngw-tm-hero-num" id="ngwTmRxNum">0</span>
          <span class="ngw-tm-hero-unit" id="ngwTmRxUnit">bps</span>
        </div>
        <div class="ngw-tm-hero-bar"><div class="ngw-tm-hero-fill" id="ngwTmRxBar"></div></div>
        <div class="ngw-tm-hero-meta" id="ngwTmRxMeta"><?= $isBnTraffic ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps'; ?></div>
      </div>

      <div class="ngw-tm-hero-card ngw-tm-ul">
        <div class="ngw-tm-hero-top">
          <span class="ngw-tm-hero-dir"><i class="fa fa-arrow-up"></i> <?= $isBnTraffic ? 'আপলোড স্পিড' : 'Upload Speed'; ?></span>
          <span class="ngw-tm-hero-code">TX</span>
        </div>
        <div class="ngw-tm-hero-val">
          <span class="ngw-tm-hero-num" id="ngwTmTxNum">0</span>
          <span class="ngw-tm-hero-unit" id="ngwTmTxUnit">bps</span>
        </div>
        <div class="ngw-tm-hero-bar"><div class="ngw-tm-hero-fill" id="ngwTmTxBar"></div></div>
        <div class="ngw-tm-hero-meta" id="ngwTmTxMeta"><?= $isBnTraffic ? 'পিক: 0 bps · 0 pps' : 'Peak: 0 bps · 0 pps'; ?></div>
      </div>
    </div>

    <div class="ngw-tm-strip">
      <span id="ngwTmCombined"><?= $isBnTraffic ? 'মোট স্পিড: 0 bps' : 'Total Throughput: 0 bps'; ?></span>
      <span id="ngwTmUpdated" style="color:var(--tm-muted);">--:--:--</span>
    </div>

    <?php if (!empty($sortedIfaces)) { ?>
    <div class="ngw-tm-if-hd">
      <span><?= $isBnTraffic ? 'রাউটার ইন্টারফেস সমূহ' : 'Router Interfaces'; ?></span>
      <span style="font-size:11.5px;color:var(--tm-muted);font-weight:500;"><?= count($sortedIfaces); ?> <?= $isBnTraffic ? 'টি' : 'total'; ?></span>
    </div>
    <div class="ngw-tm-if-list" id="ngwTmIfList">
      <?php foreach ($sortedIfaces as $row) {
        if (empty($row['name'])) continue;
        $ifName = (string)$row['name'];
        $isRun = isset($row['running']) && ($row['running'] === 'true' || $row['running'] === true);
        $isDis = isset($row['disabled']) && ($row['disabled'] === 'true' || $row['disabled'] === true);
        $isUp = ($isRun && !$isDis);
        $stateText = $isDis ? ($isBnTraffic ? 'বন্ধ' : 'Disabled') : ($isUp ? 'Up' : 'Down');
      ?>
      <button type="button" class="ngw-tm-if-item ngw-gl-raw<?= ($ifName === $defaultIface) ? ' active' : ''; ?>" data-iface="<?= htmlspecialchars($ifName, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="ngw-tm-if-top">
          <span class="ngw-tm-if-name"><?= htmlspecialchars($ifName, ENT_QUOTES, 'UTF-8'); ?></span>
          <span class="ngw-tm-if-state <?= $isUp ? 'up' : 'down'; ?>" data-if-state>
            <i class="fa <?= $isUp ? 'fa-check-circle' : 'fa-minus-circle'; ?>"></i> <?= $stateText; ?>
          </span>
        </div>
        <div class="ngw-tm-if-speeds">
          <div class="ngw-tm-if-sp is-dl">
            <span class="ngw-tm-if-lbl"><i class="fa fa-arrow-down"></i> <?= $isBnTraffic ? 'ডাউনলোড' : 'Download'; ?></span>
            <span class="ngw-tm-if-val" data-if-rx>0 bps</span>
          </div>
          <div class="ngw-tm-if-sp is-ul">
            <span class="ngw-tm-if-lbl"><i class="fa fa-arrow-up"></i> <?= $isBnTraffic ? 'আপলোড' : 'Upload'; ?></span>
            <span class="ngw-tm-if-val" data-if-tx>0 bps</span>
          </div>
        </div>
      </button>
      <?php } ?>
    </div>
    <?php } ?>
  </div>
</div>

<script type="text/javascript">
(function(){
  var sessiondata = <?= json_encode((string)$session, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var defaultIface = <?= json_encode((string)$defaultIface, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var IS_BN = <?= $isBnTraffic ? 'true' : 'false'; ?>;
  var sesKey = 'Interface_' + sessiondata;

  var heroGrid = document.getElementById('ngwTmHeroGrid');
  var toggleBtn = document.getElementById('ngwTmToggleBtn');
  var toggleIcon = document.getElementById('ngwTmToggleIcon');
  var toggleTxt = document.getElementById('ngwTmToggleTxt');
  var refreshBtn = document.getElementById('ngwTmRefreshBtn');
  var ifCards = document.querySelectorAll('#ngwTmIfList .ngw-tm-if-item');

  var ifMap = {};
  ifCards.forEach(function(btn){
    var name = btn.getAttribute('data-iface');
    if (name) {
      ifMap[name] = {
        btn: btn,
        rxEl: btn.querySelector('[data-if-rx]'),
        txEl: btn.querySelector('[data-if-tx]'),
        stateEl: btn.querySelector('[data-if-state]')
      };
    }
  });

  var curIface = defaultIface;
  try {
    var saved = sessionStorage.getItem(sesKey);
    if (saved && ifMap[saved]) {
      curIface = saved;
    }
  } catch (e) {}

  var tmInFlight = false;
  var tmDead = false;
  var tmPaused = false;
  var tmTimer = null;
  var tmXhr = null;
  var peakRx = 0;
  var peakTx = 0;
  var latestRates = {};

  function syncActiveIfaceUi(iface) {
    var lbl = document.getElementById('ngwTmActiveLabel');
    if (lbl) lbl.textContent = '· ' + (iface || '--');
    Object.keys(ifMap).forEach(function(k){
      ifMap[k].btn.classList.toggle('active', k === iface);
    });
  }

  function fmtSpeedParts(bits) {
    bits = Math.max(0, Number(bits) || 0);
    var sizes = ['bps', 'kbps', 'Mbps', 'Gbps', 'Tbps'];
    if (bits < 1) return { num: '0', unit: 'bps' };
    var i = Math.min(sizes.length - 1, Math.floor(Math.log(bits) / Math.log(1024)));
    var val = bits / Math.pow(1024, i);
    var str = (i === 0) ? String(Math.round(val)) : (val >= 100 ? val.toFixed(1) : val.toFixed(2));
    return { num: str.replace(/\.0+$/, '').replace(/(\.\d*[1-9])0+$/, '$1'), unit: sizes[i] };
  }
  function fmtSpeed(bits) {
    var p = fmtSpeedParts(bits);
    return p.num + ' ' + p.unit;
  }
  function barRatio(bits, peakBits) {
    bits = Math.max(0, Number(bits) || 0);
    if (bits <= 0) return 0;
    var ceil = Math.max(10000000, peakBits * 1.15);
    var ratio = Math.log10(bits + 1000) / Math.log10(ceil + 1000);
    return Math.max(0.04, Math.min(1, ratio));
  }

  function renderHero(rx, tx, rxPps, txPps) {
    if (rx > peakRx) peakRx = rx;
    if (tx > peakTx) peakTx = tx;

    var rxP = fmtSpeedParts(rx);
    var txP = fmtSpeedParts(tx);
    document.getElementById('ngwTmRxNum').textContent = rxP.num;
    document.getElementById('ngwTmRxUnit').textContent = rxP.unit;
    document.getElementById('ngwTmTxNum').textContent = txP.num;
    document.getElementById('ngwTmTxUnit').textContent = txP.unit;

    document.getElementById('ngwTmRxBar').style.transform = 'scaleX(' + barRatio(rx, peakRx).toFixed(3) + ')';
    document.getElementById('ngwTmTxBar').style.transform = 'scaleX(' + barRatio(tx, peakTx).toFixed(3) + ')';

    var peakLbl = IS_BN ? 'পিক' : 'Peak';
    document.getElementById('ngwTmRxMeta').textContent = peakLbl + ': ' + fmtSpeed(peakRx) + ' · ' + (rxPps || 0) + ' pps';
    document.getElementById('ngwTmTxMeta').textContent = peakLbl + ': ' + fmtSpeed(peakTx) + ' · ' + (txPps || 0) + ' pps';

    var totLbl = IS_BN ? 'মোট স্পিড: ' : 'Total Throughput: ';
    document.getElementById('ngwTmCombined').textContent = totLbl + fmtSpeed(rx + tx) + ' · ' + peakLbl + ': ' + fmtSpeed(peakRx + peakTx);

    var now = new Date();
    document.getElementById('ngwTmUpdated').textContent =
      String(now.getHours()).padStart(2, '0') + ':' +
      String(now.getMinutes()).padStart(2, '0') + ':' +
      String(now.getSeconds()).padStart(2, '0');
  }

  function renderAllInterfaces(ifRates) {
    if (!ifRates || typeof ifRates !== 'object') return;
    Object.keys(ifRates).forEach(function(name){
      var item = ifRates[name];
      if (!item) return;
      var rx = parseFloat(item.rx) || 0;
      var tx = parseFloat(item.tx) || 0;
      latestRates[name] = { rx: rx, tx: tx, up: !!item.up };
      var dom = ifMap[name];
      if (!dom) return;
      if (dom.rxEl) dom.rxEl.textContent = fmtSpeed(rx);
      if (dom.txEl) dom.txEl.textContent = fmtSpeed(tx);
    });
  }

  window.ngwStopTrafficMonitor = function() {
    tmDead = true;
    if (tmTimer) { clearInterval(tmTimer); tmTimer = null; }
    if (tmXhr && tmXhr.readyState !== 4) {
      try { tmXhr.abort(); } catch (e) {}
    }
  };
  window.addEventListener('beforeunload', window.ngwStopTrafficMonitor);

  function requestTm(force) {
    if (tmDead || !curIface || tmInFlight) return;
    if (!force && (tmPaused || document.hidden)) return;
    tmInFlight = true;
    var doReq = function() {
      return $.ajax({
        url: './traffic/traffic.php?session=' + encodeURIComponent(sessiondata) + '&mode=all&iface=' + encodeURIComponent(curIface),
        dataType: 'json',
        timeout: 5000,
        success: function(resp) {
          if (tmDead || !resp || typeof resp !== 'object') return;
          if (resp.interfaces) {
            renderAllInterfaces(resp.interfaces);
          }
          if (resp.selected && resp.selected.iface === curIface) {
            renderHero(
              parseFloat(resp.selected.rx) || 0,
              parseFloat(resp.selected.tx) || 0,
              parseInt(resp.selected.rxPps, 10) || 0,
              parseInt(resp.selected.txPps, 10) || 0
            );
          } else if (latestRates[curIface]) {
            renderHero(latestRates[curIface].rx, latestRates[curIface].tx, 0, 0);
          }
        },
        statusCode: {
          401: function() { window.ngwStopTrafficMonitor(); },
          403: function() { window.ngwStopTrafficMonitor(); }
        },
        complete: function() {
          tmInFlight = false;
          tmXhr = null;
        }
      });
    };
    tmXhr = (typeof window.ngwPaceIgnore === 'function') ? window.ngwPaceIgnore(doReq) : doReq();
  }

  function selectInterface(iface, fromCard) {
    if (!iface) return;
    curIface = iface;
    peakRx = 0; peakTx = 0;
    try { sessionStorage.setItem(sesKey, iface); } catch (e) {}
    syncActiveIfaceUi(iface);
    if (latestRates[iface]) {
      renderHero(latestRates[iface].rx, latestRates[iface].tx, 0, 0);
    } else {
      renderHero(0, 0, 0, 0);
    }
    if (fromCard && heroGrid && window.innerWidth <= 640) {
      var rect = heroGrid.getBoundingClientRect();
      if (rect.top < 10) {
        heroGrid.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    }
    if (tmXhr && tmXhr.readyState !== 4) { try { tmXhr.abort(); } catch (e) {} tmInFlight = false; }
    requestTm(true);
  }

  ifCards.forEach(function(btn){
    btn.addEventListener('click', function(){ selectInterface(this.getAttribute('data-iface'), true); });
  });
  if (toggleBtn) {
    toggleBtn.addEventListener('click', function(){
      tmPaused = !tmPaused;
      toggleBtn.className = 'ngw-tm-pg-btn ngw-gl-raw ' + (tmPaused ? 'is-paused' : 'is-live');
      toggleIcon.className = 'fa ' + (tmPaused ? 'fa-play' : 'fa-pause');
      toggleTxt.textContent = tmPaused ? (IS_BN ? 'বিরতি' : 'Paused') : (IS_BN ? 'লাইভ' : 'Live');
      if (!tmPaused) requestTm(true);
    });
  }
  if (refreshBtn) {
    refreshBtn.addEventListener('click', function(){ requestTm(true); });
  }

  syncActiveIfaceUi(curIface);
  if (curIface) {
    requestTm(true);
    tmTimer = setInterval(function(){ requestTm(false); }, 1500);
  }
})();
</script>