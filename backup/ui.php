<?php
/**
 * NextGan Server -> Backup (ISP-Grade MikroTik Backup & Auto-Backup Manager)
 * Rendered inside admin.php?id=server-backup (Super Admin or explicitly permitted Admin).
 * Zero Storage Server UI, zero background polling, minimal-text button-first ISP workflow.
 */

if (!isset($_SESSION["mikhmon"]) || !function_exists('hasServerModuleAccess') || !hasServerModuleAccess()) {
    echo "<script>window.location='./admin.php?id=sessions'</script>";
    return;
}

require_once __DIR__ . '/core.php';
ngwVaultEnsureInit();
$vaultCsrf = ngwCsrfToken('ngw_backup_csrf');
$isBn = (isset($langid) && $langid === 'bn');
$isSuperAdminBackup = function_exists('isMikhmonAdminStore') && isMikhmonAdminStore();
$cfgInit = ngwVaultLoadConfig();
$baseUrlInit = ngwVaultBaseUrl();
$diskInit = ngwVaultDiskStats();
$backupRootInit = $cfgInit['backup_root_folder'];
$usedPctInit = min(100, max(0, (float)$diskInit['used_pct']));
$barColorInit = ($usedPctInit >= 85 ? '#ef4444' : ($usedPctInit >= 65 ? '#f59e0b' : '#3b82f6'));
?>
<style>
.ngw-bk-wrap{padding:8px 10px 24px;max-width:1420px;margin:0 auto;}
.ngw-bk-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;padding:9px 12px;border-radius:10px;border:1px solid rgba(148,163,184,.22);background:rgba(15,23,42,.18);margin-bottom:10px;}
.ngw-bk-title{display:flex;align-items:center;gap:8px;font-size:15.5px;font-weight:700;}
.ngw-bk-head-right{display:flex;flex-wrap:wrap;align-items:center;gap:8px;}
.ngw-bk-stat-badge{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:8px;border:1px solid rgba(16,185,129,.35);background:rgba(16,185,129,.12);font-size:12px;font-weight:700;color:#10b981;}
.ngw-bk-disk-mini{display:inline-flex;flex-wrap:wrap;align-items:center;gap:7px;padding:4px 10px;border-radius:8px;border:1px solid rgba(148,163,184,.24);background:rgba(148,163,184,.08);font-size:11.5px;line-height:1.25;}
.ngw-bk-disk-mini .dk-sep{opacity:.4;}
.ngw-bk-disk-mini .dk-lbl{opacity:.72;font-weight:500;}
.ngw-bk-disk-mini .dk-val{font-weight:700;}
.ngw-bk-disk-bar{width:54px;height:5px;border-radius:99px;background:rgba(148,163,184,.24);overflow:hidden;display:inline-block;vertical-align:middle;}
.ngw-bk-disk-fill{display:block;height:100%;border-radius:99px;transition:width .25s ease;}
.ngw-bk-tabs{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px;border-bottom:1px solid rgba(148,163,184,.2);padding-bottom:8px;}
.ngw-bk-tab{border:1px solid rgba(148,163,184,.25);background:transparent;color:inherit;padding:6px 13px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:6px;transition:all .15s ease;}
.ngw-bk-tab:hover{background:rgba(59,130,246,.12);border-color:rgba(59,130,246,.45);}
.ngw-bk-tab.active{background:#2563eb;color:#fff !important;border-color:#2563eb;}
.ngw-bk-panel{display:none;}
.ngw-bk-panel.active{display:block;}
.ngw-bk-card{border:1px solid rgba(148,163,184,.22);border-radius:10px;padding:11px 13px;margin-bottom:11px;background:rgba(148,163,184,.04);}
.ngw-bk-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:9px;}
.ngw-bk-btnrow{display:flex;flex-wrap:wrap;align-items:center;gap:6px;}
.ngw-bk-btn{border:1px solid rgba(148,163,184,.28);background:rgba(148,163,184,.12);color:inherit;padding:6px 11px;border-radius:7px;cursor:pointer;font-size:12.5px;font-weight:600;display:inline-flex;align-items:center;gap:5px;text-decoration:none !important;line-height:1.25;transition:all .12s ease;}
.ngw-bk-btn:hover{background:rgba(148,163,184,.22);}
.ngw-bk-btn:disabled{opacity:.55;cursor:not-allowed;}
.ngw-bk-btn-primary{background:#2563eb;border-color:#2563eb;color:#fff !important;}
.ngw-bk-btn-primary:hover{background:#1d4ed8;}
.ngw-bk-btn-success{background:#059669;border-color:#059669;color:#fff !important;}
.ngw-bk-btn-success:hover{background:#047857;}
.ngw-bk-btn-warn{background:#d97706;border-color:#d97706;color:#fff !important;}
.ngw-bk-btn-warn:hover{background:#b45309;}
.ngw-bk-btn-danger{background:#dc2626;border-color:#dc2626;color:#fff !important;}
.ngw-bk-btn-danger:hover{background:#b91c1c;}
.ngw-bk-btn-sm{padding:4px 8px;font-size:11.5px;}
.ngw-bk-btn-xs{padding:3px 7px;font-size:11px;border-radius:6px;}
.ngw-bk-crumb{display:flex;flex-wrap:wrap;align-items:center;gap:4px;font-size:12.5px;padding:5px 9px;border-radius:7px;background:rgba(148,163,184,.09);}
.ngw-bk-crumb a{color:inherit;font-weight:600;text-decoration:none;padding:2px 5px;border-radius:4px;}
.ngw-bk-crumb a:hover{background:rgba(59,130,246,.18);}
.ngw-bk-table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
.ngw-bk-table{width:100%;border-collapse:collapse;font-size:12.5px;}
.ngw-bk-table th,.ngw-bk-table td{padding:7px 8px;border-bottom:1px solid rgba(148,163,184,.16);text-align:left;vertical-align:middle;}
.ngw-bk-table th{font-size:11px;text-transform:uppercase;letter-spacing:.03em;opacity:.76;white-space:nowrap;}
.ngw-bk-table tr:hover td{background:rgba(148,163,184,.07);}
.ngw-bk-item-link{display:inline-flex;align-items:center;gap:7px;color:inherit;text-decoration:none;font-weight:600;cursor:pointer;word-break:break-word;}
.ngw-bk-item-link:hover{color:#3b82f6;}
.ngw-bk-cfg-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:9px;align-items:end;}
.ngw-bk-span2{grid-column:span 2;}
.ngw-bk-field{margin-bottom:0;}
.ngw-bk-field label{display:block;font-size:11.5px;font-weight:600;margin-bottom:3px;opacity:.84;}
.ngw-bk-input,.ngw-bk-select,.ngw-bk-textarea{width:100%;box-sizing:border-box;padding:6px 9px;border-radius:7px;border:1px solid rgba(148,163,184,.3);background:rgba(15,23,42,.15);color:inherit;font-size:12.5px;}
body[data-ngw-theme="light"] .ngw-bk-input,body[data-ngw-theme="light"] .ngw-bk-select,body[data-ngw-theme="light"] .ngw-bk-textarea{background:rgba(15,23,42,.04);}
.ngw-bk-textarea{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:11.5px;line-height:1.45;min-height:220px;resize:vertical;}
.ngw-bk-copyrow{display:flex;gap:5px;align-items:center;}
.ngw-bk-copyrow .ngw-bk-input{flex:1;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:11.5px;}
.ngw-bk-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border-radius:6px;font-size:11px;font-weight:700;white-space:nowrap;}
.ngw-bk-badge-on{background:rgba(16,185,129,.15);color:#10b981;border:1px solid rgba(16,185,129,.35);}
.ngw-bk-badge-off{background:rgba(148,163,184,.12);color:inherit;opacity:.72;border:1px solid rgba(148,163,184,.25);}
.ngw-bk-steps{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:10px;}
.ngw-bk-step{border:1px solid rgba(148,163,184,.24);background:rgba(59,130,246,.08);border-radius:8px;padding:7px 9px;font-size:11.5px;}
.ngw-bk-step .st-t{font-weight:700;color:#60a5fa;margin-bottom:2px;}
.ngw-bk-step code{font-size:11px;opacity:.92;}
.ngw-bk-toast{position:fixed;right:16px;bottom:16px;z-index:9999;padding:9px 14px;border-radius:8px;font-size:13px;font-weight:600;color:#fff;background:#1e293b;box-shadow:0 10px 28px rgba(0,0,0,.35);display:none;max-width:360px;}
.ngw-bk-toast.ok{background:#059669;}
.ngw-bk-toast.err{background:#dc2626;}
.ngw-bk-modal-bg{position:fixed;inset:0;background:rgba(2,6,23,.65);z-index:9998;display:none;align-items:center;justify-content:center;padding:14px;}
.ngw-bk-modal-bg.open{display:flex;}
.ngw-bk-modal{width:100%;max-width:680px;max-height:88vh;display:flex;flex-direction:column;border-radius:12px;border:1px solid rgba(148,163,184,.28);background:#0f172a;color:#f1f5f9;box-shadow:0 24px 60px rgba(0,0,0,.55);overflow:hidden;}
body[data-ngw-theme="light"] .ngw-bk-modal{background:#ffffff;color:#0f172a;}
.ngw-bk-modal-hd{display:flex;align-items:center;justify-content:space-between;padding:11px 14px;border-bottom:1px solid rgba(148,163,184,.2);font-weight:700;font-size:14px;}
.ngw-bk-modal-bd{padding:12px 14px;overflow:auto;flex:1;}
.ngw-bk-modal-ft{display:flex;justify-content:flex-end;gap:8px;padding:10px 14px;border-top:1px solid rgba(148,163,184,.2);}
.ngw-bk-code{margin:0;white-space:pre-wrap;word-break:break-word;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;line-height:1.45;background:rgba(148,163,184,.10);padding:10px;border-radius:8px;max-height:55vh;overflow:auto;}
@media (max-width:860px){
  .ngw-bk-steps{grid-template-columns:1fr;}
  .ngw-bk-span2{grid-column:auto;}
  .ngw-bk-wrap{padding:6px 6px 20px;}
  .ngw-bk-hide-sm{display:none;}
}
</style>

<div class="ngw-bk-wrap" id="ngw-backup-app">
  <div class="ngw-bk-head">
    <div class="ngw-bk-title">
      <i class="fa fa-database" style="color:#3b82f6;"></i>
      <span><?= $isBn ? 'সার্ভার ব্যাকআপ' : 'Server Backup'; ?></span>
    </div>
    <div class="ngw-bk-head-right">
      <div class="ngw-bk-stat-badge" title="<?= $isBn ? 'অটো ব্যাকআপ চালু থাকা রাউটার' : 'Auto-Backup Enabled Routers'; ?>">
        <i class="fa fa-check-circle"></i>
        <span><?= $isBn ? 'অটো চালু' : 'Auto'; ?>: <span id="ngw-bk-auto-count">0 / 0</span></span>
      </div>
      <div class="ngw-bk-disk-mini" title="<?= $isBn ? 'সার্ভার ডিস্ক' : 'Server Disk'; ?>">
        <i class="fa fa-hdd-o" style="color:#60a5fa;"></i>
        <span><span class="dk-lbl"><?= $isBn ? 'মোট' : 'Total'; ?>:</span> <span class="dk-val" id="ngw-bk-disk-total"><?= htmlspecialchars($diskInit['total_human'], ENT_QUOTES, 'UTF-8'); ?></span></span>
        <span class="dk-sep">•</span>
        <span><span class="dk-lbl"><?= $isBn ? 'ব্যবহৃত' : 'Used'; ?>:</span> <span class="dk-val" id="ngw-bk-disk-used"><?= htmlspecialchars($diskInit['used_human'], ENT_QUOTES, 'UTF-8'); ?></span></span>
        <span class="ngw-bk-disk-bar" title="<?= $usedPctInit; ?>%">
          <span class="ngw-bk-disk-fill" id="ngw-bk-disk-bar" style="width:<?= $usedPctInit; ?>%;background:<?= $barColorInit; ?>;"></span>
        </span>
        <span class="dk-sep">•</span>
        <span><span class="dk-lbl"><?= $isBn ? 'ফ্রি' : 'Free'; ?>:</span> <span class="dk-val" id="ngw-bk-disk-free" style="color:#10b981;"><?= htmlspecialchars($diskInit['free_human'], ENT_QUOTES, 'UTF-8'); ?></span></span>
      </div>
    </div>
  </div>

  <div class="ngw-bk-tabs" role="tablist">
    <button type="button" class="ngw-bk-tab active" data-tab="backups"><i class="fa fa-archive"></i> <?= $isBn ? 'মাইক্রোটিক ব্যাকআপ' : 'MikroTik Backups'; ?></button>
    <button type="button" class="ngw-bk-tab" data-tab="autobackup"><i class="fa fa-clock-o"></i> <?= $isBn ? 'অটো ব্যাকআপ ও রাউটার' : 'Auto Backup & Routers'; ?></button>
  </div>

  <!-- TAB 1: MIKROTIK BACKUP FILES -->
  <div class="ngw-bk-panel active" id="ngw-tab-backups">
    <div class="ngw-bk-card">
      <div class="ngw-bk-toolbar">
        <div class="ngw-bk-crumb" id="ngw-bk-crumb" style="flex:1 1 260px;"></div>
        <div class="ngw-bk-btnrow">
          <input type="text" class="ngw-bk-input" id="ngw-bk-search" style="width:185px;" placeholder="<?= $isBn ? 'ফাইল / রাউটার খুঁজুন...' : 'Search router / file...'; ?>" />
          <a class="ngw-bk-btn ngw-bk-btn-primary" id="ngw-bk-zip-curr" href="#"><i class="fa fa-file-archive-o"></i> <?= $isBn ? 'ZIP ডাউনলোড' : 'ZIP'; ?></a>
          <?php if ($isSuperAdminBackup) { ?>
          <button type="button" class="ngw-bk-btn" id="ngw-bk-prune-btn" title="<?= $isBn ? 'পুরানো ব্যাকআপ ডিলিট' : 'Clean Expired Backups'; ?>"><i class="fa fa-eraser"></i> <?= $isBn ? 'পুরানো মুছুন' : 'Clean Old'; ?></button>
          <?php } ?>
          <button type="button" class="ngw-bk-btn ngw-bk-btn-danger" id="ngw-bk-del-sel-btn" style="display:none;"><i class="fa fa-trash"></i> <?= $isBn ? 'ডিলিট' : 'Delete'; ?></button>
          <button type="button" class="ngw-bk-btn" id="ngw-bk-refresh-btn"><i class="fa fa-refresh"></i></button>
        </div>
      </div>

      <div class="ngw-bk-table-wrap">
        <table class="ngw-bk-table">
          <thead>
            <tr>
              <th style="width:28px;"><input type="checkbox" id="ngw-bk-check-all" /></th>
              <th><?= $isBn ? 'নাম' : 'Name'; ?></th>
              <th style="width:95px;"><?= $isBn ? 'সাইজ' : 'Size'; ?></th>
              <th class="ngw-bk-hide-sm" style="width:140px;"><?= $isBn ? 'সময়' : 'Modified'; ?></th>
              <th style="width:185px;text-align:right;"><?= $isBn ? 'ডাউনলোড / অ্যাকশন' : 'Download / Actions'; ?></th>
            </tr>
          </thead>
          <tbody id="ngw-bk-tbody">
            <tr><td colspan="5" style="text-align:center;padding:18px;opacity:.7;"><?= $isBn ? 'লোড হচ্ছে...' : 'Loading...'; ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- TAB 2: AUTO BACKUP & ROUTER TRACKER -->
  <div class="ngw-bk-panel" id="ngw-tab-autobackup">
    <!-- Compact Schedule Config Bar -->
    <div class="ngw-bk-card">
      <div class="ngw-bk-cfg-grid">
        <div class="ngw-bk-field">
          <label><?= $isBn ? 'দৈনিক সময়' : 'Daily Time'; ?></label>
          <input type="text" class="ngw-bk-input" id="ngw-ab-time" value="<?= htmlspecialchars($cfgInit['schedule_time'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="03:00:00" />
        </div>
        <div class="ngw-bk-field">
          <label><?= $isBn ? 'ব্যাকআপ সংরক্ষণ (দিন)' : 'Keep Backups (Days)'; ?></label>
          <input type="number" min="0" max="3650" class="ngw-bk-input" id="ngw-ab-retention" value="<?= (int)$cfgInit['retention_days']; ?>" <?= !$isSuperAdminBackup ? 'readonly' : ''; ?> title="0 = Keep Forever" />
        </div>
        <div class="ngw-bk-field">
          <label>RouterOS</label>
          <select class="ngw-bk-select" id="ngw-ab-ros">
            <option value="v7" <?= $cfgInit['default_ros_version'] === 'v7' ? 'selected' : ''; ?>>v7</option>
            <option value="v6" <?= $cfgInit['default_ros_version'] === 'v6' ? 'selected' : ''; ?>>v6</option>
          </select>
        </div>
        <div class="ngw-bk-field">
          <label><?= $isBn ? 'আপলোড মোড' : 'Mode'; ?></label>
          <select class="ngw-bk-select" id="ngw-ab-mode">
            <option value="https" <?= ($cfgInit['default_mode'] ?? 'https') === 'https' ? 'selected' : ''; ?>>HTTPS (.rsc)</option>
            <option value="ftp" <?= ($cfgInit['default_mode'] ?? 'https') === 'ftp' ? 'selected' : ''; ?>>FTP (.backup + .rsc)</option>
          </select>
        </div>
        <div class="ngw-bk-field ngw-bk-span2">
          <label><?= $isBn ? 'সার্ভার URL' : 'Server URL'; ?></label>
          <input type="text" class="ngw-bk-input" id="ngw-ab-baseurl" value="<?= htmlspecialchars($baseUrlInit, ENT_QUOTES, 'UTF-8'); ?>" />
        </div>
        <div class="ngw-bk-field ngw-bk-span2">
          <label><?= $isBn ? 'পুশ টোকেন' : 'Push Token'; ?></label>
          <div class="ngw-bk-copyrow">
            <input type="text" class="ngw-bk-input" id="ngw-ab-token" readonly value="<?= htmlspecialchars($cfgInit['push_token'], ENT_QUOTES, 'UTF-8'); ?>" />
            <button type="button" class="ngw-bk-btn ngw-bk-btn-sm" id="ngw-ab-copy-token" title="Copy"><i class="fa fa-copy"></i></button>
            <?php if ($isSuperAdminBackup) { ?>
            <button type="button" class="ngw-bk-btn ngw-bk-btn-sm" id="ngw-ab-rotate-token" title="Rotate"><i class="fa fa-refresh"></i></button>
            <?php } ?>
          </div>
        </div>
        <div class="ngw-bk-btnrow">
          <?php if ($isSuperAdminBackup) { ?>
          <button type="button" class="ngw-bk-btn ngw-bk-btn-primary" id="ngw-ab-save-btn"><i class="fa fa-save"></i> <?= $isBn ? 'সেভ' : 'Save'; ?></button>
          <?php } ?>
          <button type="button" class="ngw-bk-btn" id="ngw-ab-open-script"><i class="fa fa-terminal"></i> <?= $isBn ? 'স্ক্রিপ্ট' : 'Script'; ?></button>
        </div>
      </div>

      <!-- Collapsible FTP Fields (only when Mode = FTP) -->
      <div id="ngw-ab-ftp-fields" style="display:none;margin-top:10px;padding-top:10px;border-top:1px dashed rgba(148,163,184,.28);">
        <div class="ngw-bk-cfg-grid">
          <div class="ngw-bk-field"><label>FTP Host</label><input type="text" class="ngw-bk-input" id="ngw-ab-ftphost" placeholder="103.x.x.x" /></div>
          <div class="ngw-bk-field"><label>FTP Port</label><input type="number" class="ngw-bk-input" id="ngw-ab-ftpport" value="21" /></div>
          <div class="ngw-bk-field"><label>FTP User</label><input type="text" class="ngw-bk-input" id="ngw-ab-ftpuser" value="backup" /></div>
          <div class="ngw-bk-field"><label>FTP Pass</label><input type="password" class="ngw-bk-input" id="ngw-ab-ftppass" placeholder="Password" /></div>
        </div>
      </div>
    </div>

    <!-- Auto-Backup Router Status Tracker Table -->
    <div class="ngw-bk-card">
      <div class="ngw-bk-toolbar">
        <div class="ngw-bk-btnrow">
          <select class="ngw-bk-select" id="ngw-rt-status-filter" style="width:auto;min-width:135px;">
            <option value="all"><?= $isBn ? 'সব রাউটার' : 'All Routers'; ?></option>
            <option value="enabled"><?= $isBn ? 'অটো চালু আছে' : 'Auto Enabled'; ?></option>
            <option value="disabled"><?= $isBn ? 'চালু নেই' : 'Not Enabled'; ?></option>
          </select>
          <select class="ngw-bk-select" id="ngw-ab-group" style="width:auto;min-width:145px;">
            <option value=""><?= $isBn ? 'সব গ্রুপ' : 'All Groups'; ?></option>
          </select>
          <input type="text" class="ngw-bk-input" id="ngw-rt-search" style="width:170px;" placeholder="<?= $isBn ? 'রাউটার / IP খুঁজুন...' : 'Filter name / IP...'; ?>" />
        </div>
        <div class="ngw-bk-btnrow">
          <button type="button" class="ngw-bk-btn" id="ngw-rt-check-live"><i class="fa fa-stethoscope"></i> <?= $isBn ? 'লাইভ চেক' : 'Check Live'; ?></button>
          <button type="button" class="ngw-bk-btn ngw-bk-btn-success" id="ngw-rt-bulk-enable"><i class="fa fa-check"></i> <?= $isBn ? 'সিলেক্টেড চালু' : 'Enable Selected'; ?></button>
          <button type="button" class="ngw-bk-btn ngw-bk-btn-primary" id="ngw-rt-bulk-backup"><i class="fa fa-cloud-download"></i> <?= $isBn ? 'সব ব্যাকআপ নিন' : 'Backup All Enabled'; ?></button>
        </div>
      </div>

      <div id="ngw-ab-progress" style="display:none;margin-bottom:8px;padding:6px 10px;border-radius:7px;background:rgba(59,130,246,.12);border:1px solid rgba(59,130,246,.3);font-size:12px;font-weight:600;"></div>

      <div class="ngw-bk-table-wrap">
        <table class="ngw-bk-table">
          <thead>
            <tr>
              <th style="width:28px;"><input type="checkbox" id="ngw-rt-check-all" /></th>
              <th><?= $isBn ? 'রাউটার' : 'Router'; ?></th>
              <th style="width:165px;"><?= $isBn ? 'অটো স্ট্যাটাস' : 'Auto Status'; ?></th>
              <th style="width:230px;"><?= $isBn ? 'সর্বশেষ ব্যাকআপ ও ডাউনলোড' : 'Latest Backup & Download'; ?></th>
              <th style="width:260px;text-align:right;"><?= $isBn ? 'কুইক বাটন' : 'Quick Actions'; ?></th>
            </tr>
          </thead>
          <tbody id="ngw-rt-tbody">
            <tr><td colspan="5" style="text-align:center;padding:18px;opacity:.7;"><?= $isBn ? 'লোড হচ্ছে...' : 'Loading...'; ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Hidden textarea holds latest generated script for Script Modal -->
<textarea id="ngw-ab-script-cache" style="display:none;"></textarea>

<!-- Modal -->
<div class="ngw-bk-modal-bg" id="ngw-bk-modal-bg">
  <div class="ngw-bk-modal">
    <div class="ngw-bk-modal-hd">
      <span id="ngw-bk-modal-title">Modal</span>
      <button type="button" class="ngw-bk-btn ngw-bk-btn-sm" id="ngw-bk-modal-close"><i class="fa fa-times"></i></button>
    </div>
    <div class="ngw-bk-modal-bd" id="ngw-bk-modal-body"></div>
    <div class="ngw-bk-modal-ft" id="ngw-bk-modal-footer"></div>
  </div>
</div>

<div class="ngw-bk-toast" id="ngw-bk-toast"></div>

<script>
(function(){
  var CSRF = <?= json_encode($vaultCsrf); ?>;
  var IS_BN = <?= $isBn ? 'true' : 'false'; ?>;
  var BACKUP_ROOT = <?= json_encode($backupRootInit); ?>;
  var API_URL = './backup/api.php';
  var currentPath = BACKUP_ROOT;
  var allSavedRouters = [];
  var allSavedGroups = [];

  function detectLiveBaseUrl() {
    try {
      if (window.location && window.location.origin && /^https?:\/\//i.test(window.location.origin)) {
        return window.location.origin.replace(/\/+$/, '');
      }
    } catch (e) {}
    return '';
  }

  function escHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
  }

  var toastTimer = null;
  function showToast(msg, isErr) {
    var el = document.getElementById('ngw-bk-toast');
    if (!el) return;
    el.textContent = msg;
    el.className = 'ngw-bk-toast ' + (isErr ? 'err' : 'ok');
    el.style.display = 'block';
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function(){ el.style.display = 'none'; }, 3500);
  }

  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function(){
        showToast(IS_BN ? 'কপি হয়েছে!' : 'Copied!');
      }, function(){ fallbackCopy(text); });
    } else {
      fallbackCopy(text);
    }
  }
  function fallbackCopy(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); showToast(IS_BN ? 'কপি হয়েছে!' : 'Copied!'); } catch(e) {}
    document.body.removeChild(ta);
  }

  function openModal(title, bodyHtml, footerButtons) {
    document.getElementById('ngw-bk-modal-title').textContent = title;
    document.getElementById('ngw-bk-modal-body').innerHTML = bodyHtml;
    var ft = document.getElementById('ngw-bk-modal-footer');
    ft.innerHTML = '';
    (footerButtons || []).forEach(function(btn){
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'ngw-bk-btn ' + (btn.cls || '');
      b.textContent = btn.label;
      b.addEventListener('click', btn.onClick);
      ft.appendChild(b);
    });
    document.getElementById('ngw-bk-modal-bg').classList.add('open');
  }
  function closeModal() {
    document.getElementById('ngw-bk-modal-bg').classList.remove('open');
  }
  document.getElementById('ngw-bk-modal-close').addEventListener('click', closeModal);
  document.getElementById('ngw-bk-modal-bg').addEventListener('click', function(e){
    if (e.target === this) closeModal();
  });

  function apiGet(action, params) {
    var qs = new URLSearchParams(params || {});
    qs.set('action', action);
    return fetch(API_URL + '?' + qs.toString(), { credentials: 'same-origin' })
      .then(function(r){ return r.json(); });
  }

  function apiPost(action, data) {
    var fd = (data instanceof FormData) ? data : new FormData();
    if (!(data instanceof FormData) && data) {
      Object.keys(data).forEach(function(k){
        var v = data[k];
        if (Array.isArray(v)) {
          v.forEach(function(item){ fd.append(k + '[]', item); });
        } else {
          fd.append(k, v == null ? '' : v);
        }
      });
    }
    fd.append('action', action);
    fd.append('csrf_token', CSRF);
    return fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.json(); });
  }

  // Tabs
  var tabBtns = document.querySelectorAll('#ngw-backup-app .ngw-bk-tab');
  function switchTab(t) {
    tabBtns.forEach(function(b){ b.classList.toggle('active', b.getAttribute('data-tab') === t); });
    document.querySelectorAll('#ngw-backup-app .ngw-bk-panel').forEach(function(p){
      p.classList.toggle('active', p.id === 'ngw-tab-' + t);
    });
    if (t === 'autobackup') loadConfig();
    if (t === 'backups') loadDir(currentPath);
  }
  tabBtns.forEach(function(btn){
    btn.addEventListener('click', function(){
      switchTab(this.getAttribute('data-tab'));
    });
  });

  function updateDiskMeter(disk) {
    if (!disk) return;
    var elT = document.getElementById('ngw-bk-disk-total');
    var elU = document.getElementById('ngw-bk-disk-used');
    var elF = document.getElementById('ngw-bk-disk-free');
    var elBar = document.getElementById('ngw-bk-disk-bar');
    if (elT && disk.total_human) elT.textContent = disk.total_human;
    if (elU && disk.used_human) elU.textContent = disk.used_human;
    if (elF && disk.free_human) elF.textContent = disk.free_human;
    if (elBar && disk.used_pct != null) {
      var pct = Math.min(100, Math.max(0, Number(disk.used_pct) || 0));
      elBar.style.width = pct + '%';
      elBar.style.background = pct >= 85 ? '#ef4444' : (pct >= 65 ? '#f59e0b' : '#3b82f6');
    }
  }

  // TAB 1: MikroTik Backups Explorer
  function normalizeBackupPath(p) {
    p = String(p || '').replace(/^\/+|\/+$/g, '');
    if (!p || p === BACKUP_ROOT) return BACKUP_ROOT;
    if (p.indexOf(BACKUP_ROOT + '/') === 0) return p;
    return BACKUP_ROOT + '/' + p;
  }

  function renderBreadcrumb(path) {
    var el = document.getElementById('ngw-bk-crumb');
    var norm = normalizeBackupPath(path);
    var html = '<a href="javascript:void(0)" data-nav="' + escHtml(BACKUP_ROOT) + '"><i class="fa fa-archive"></i> ' + escHtml(BACKUP_ROOT) + '</a>';
    if (norm.length > BACKUP_ROOT.length + 1) {
      var sub = norm.slice(BACKUP_ROOT.length + 1);
      var parts = sub.split('/');
      var acc = BACKUP_ROOT;
      parts.forEach(function(p){
        if (!p) return;
        acc = acc + '/' + p;
        html += ' <span style="opacity:.5;">/</span> <a href="javascript:void(0)" data-nav="' + escHtml(acc) + '">' + escHtml(p) + '</a>';
      });
    }
    el.innerHTML = html;
    el.querySelectorAll('a[data-nav]').forEach(function(a){
      a.addEventListener('click', function(){
        document.getElementById('ngw-bk-search').value = '';
        loadDir(this.getAttribute('data-nav'));
      });
    });
    var zipBtn = document.getElementById('ngw-bk-zip-curr');
    if (zipBtn) zipBtn.href = API_URL + '?action=download_zip&path=' + encodeURIComponent(norm);
  }

  function updateDelSelVisibility() {
    var checked = document.querySelectorAll('.ngw-bk-row-chk:checked').length;
    document.getElementById('ngw-bk-del-sel-btn').style.display = checked > 0 ? 'inline-flex' : 'none';
  }

  function loadDir(path, searchQ) {
    currentPath = normalizeBackupPath(path);
    renderBreadcrumb(currentPath);
    var tbody = document.getElementById('ngw-bk-tbody');
    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:16px;opacity:.7;">' + (IS_BN ? 'লোড হচ্ছে...' : 'Loading...') + '</td></tr>';
    document.getElementById('ngw-bk-check-all').checked = false;
    updateDelSelVisibility();

    var reqParams = searchQ ? { q: searchQ } : { path: currentPath };
    apiGet('list', reqParams).then(function(res){
      if (!res || !res.ok) {
        tbody.innerHTML = '<tr><td colspan="5" style="color:#ef4444;padding:14px;">' + escHtml(res && res.error ? res.error : 'Error loading backups') + '</td></tr>';
        return;
      }
      if (res.disk) updateDiskMeter(res.disk);
      var items = res.items || [];
      if (!items.length) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:22px;opacity:.7;"><i class="fa fa-folder-open-o"></i> ' + (IS_BN ? 'কোনো ব্যাকআপ পাওয়া যায়নি।' : 'No backups found.') + '</td></tr>';
        return;
      }
      var rows = '';
      items.forEach(function(it){
        var isDir = it.type === 'dir';
        var icon = isDir
          ? '<i class="fa fa-folder" style="color:#f59e0b;"></i>'
          : (it.ext === 'backup' ? '<i class="fa fa-shield" style="color:#10b981;"></i>' : '<i class="fa fa-file-code-o" style="color:#60a5fa;"></i>');
        var acts = '';
        if (!isDir && it.previewable) {
          acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-xs" data-act="preview" data-path="' + escHtml(it.path) + '" title="Preview"><i class="fa fa-eye"></i></button> ';
        }
        if (isDir) {
          acts += '<a class="ngw-bk-btn ngw-bk-btn-xs ngw-bk-btn-primary" href="' + API_URL + '?action=download_zip&path=' + encodeURIComponent(it.path) + '" title="Download ZIP"><i class="fa fa-file-archive-o"></i> ZIP</a> ';
        } else {
          acts += '<a class="ngw-bk-btn ngw-bk-btn-xs ngw-bk-btn-primary" href="' + API_URL + '?action=download&path=' + encodeURIComponent(it.path) + '" title="Download"><i class="fa fa-download"></i> ' + (IS_BN ? 'ডাউনলোড' : 'Get') + '</a> ';
        }
        acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-xs" data-act="rename" data-path="' + escHtml(it.path) + '" data-name="' + escHtml(it.name) + '" title="Rename"><i class="fa fa-pencil"></i></button> ';
        acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-xs ngw-bk-btn-danger" data-act="delete" data-path="' + escHtml(it.path) + '" data-name="' + escHtml(it.name) + '" title="Delete"><i class="fa fa-trash"></i></button>';

        rows += '<tr>'
          + '<td><input type="checkbox" class="ngw-bk-row-chk" value="' + escHtml(it.path) + '" /></td>'
          + '<td><span class="ngw-bk-item-link" data-open-type="' + (isDir ? 'dir' : (it.previewable ? 'preview' : 'file')) + '" data-path="' + escHtml(it.path) + '">' + icon + ' ' + escHtml(it.name) + '</span></td>'
          + '<td>' + escHtml(it.size_human) + '</td>'
          + '<td class="ngw-bk-hide-sm">' + escHtml(it.mtime_human) + '</td>'
          + '<td style="text-align:right;white-space:nowrap;">' + acts + '</td>'
          + '</tr>';
      });
      tbody.innerHTML = rows;

      tbody.querySelectorAll('.ngw-bk-row-chk').forEach(function(chk){
        chk.addEventListener('change', updateDelSelVisibility);
      });
      tbody.querySelectorAll('.ngw-bk-item-link').forEach(function(el){
        el.addEventListener('click', function(){
          var tp = this.getAttribute('data-open-type');
          var p = this.getAttribute('data-path');
          if (tp === 'dir') {
            document.getElementById('ngw-bk-search').value = '';
            loadDir(p);
          } else if (tp === 'preview') previewFile(p);
          else window.location.href = API_URL + '?action=download&path=' + encodeURIComponent(p);
        });
      });
      tbody.querySelectorAll('button[data-act]').forEach(function(b){
        b.addEventListener('click', function(){
          var act = this.getAttribute('data-act');
          var p = this.getAttribute('data-path');
          var n = this.getAttribute('data-name');
          if (act === 'preview') previewFile(p);
          else if (act === 'rename') openRenameModal(p, n);
          else if (act === 'delete') confirmDelete([p], n);
        });
      });
    }).catch(function(){
      tbody.innerHTML = '<tr><td colspan="5" style="color:#ef4444;padding:14px;">Network error.</td></tr>';
    });
  }

  function previewFile(path) {
    apiGet('preview', { path: path }).then(function(res){
      if (!res || !res.ok) {
        showToast(res && res.error ? res.error : 'Cannot preview file.', true);
        return;
      }
      openModal(res.name + ' (' + res.size_human + ')', '<pre class="ngw-bk-code">' + escHtml(res.content) + '</pre>', [
        { label: IS_BN ? 'কপি' : 'Copy', onClick: function(){ copyText(res.content); } },
        { label: IS_BN ? 'ডাউনলোড' : 'Download', cls: 'ngw-bk-btn-primary', onClick: function(){
          window.location.href = API_URL + '?action=download&path=' + encodeURIComponent(path);
        }},
        { label: IS_BN ? 'বন্ধ' : 'Close', onClick: closeModal }
      ]);
    });
  }

  function openRenameModal(path, oldName) {
    openModal(
      IS_BN ? 'নাম পরিবর্তন' : 'Rename Item',
      '<div class="ngw-bk-field"><label>' + (IS_BN ? 'নতুন নাম' : 'New Name') + '</label><input type="text" class="ngw-bk-input" id="ngw-modal-rename-in" value="' + escHtml(oldName) + '" /></div>',
      [
        { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
        { label: IS_BN ? 'সেভ' : 'Save', cls: 'ngw-bk-btn-primary', onClick: function(){
          var nn = (document.getElementById('ngw-modal-rename-in').value || '').trim();
          if (!nn) return;
          apiPost('rename', { path: path, new_name: nn }).then(function(res){
            if (res && res.ok) {
              closeModal();
              showToast(IS_BN ? 'নাম পরিবর্তন হয়েছে।' : 'Renamed.');
              loadDir(currentPath);
            } else {
              showToast(res && res.error ? res.error : 'Rename failed.', true);
            }
          });
        }}
      ]
    );
  }

  function confirmDelete(paths, label) {
    var msg = paths.length === 1
      ? (IS_BN ? '<b>' + escHtml(label) + '</b> ডিলিট করবেন?' : 'Delete <b>' + escHtml(label) + '</b> permanently?')
      : (IS_BN ? 'নির্বাচিত <b>' + paths.length + ' টি আইটেম</b> ডিলিট করবেন?' : 'Delete <b>' + paths.length + ' items</b> permanently?');
    openModal(IS_BN ? 'ডিলিট নিশ্চিত করুন' : 'Confirm Delete', '<p style="margin:4px 0;">' + msg + '</p>', [
      { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
      { label: IS_BN ? 'ডিলিট' : 'Delete', cls: 'ngw-bk-btn-danger', onClick: function(){
        apiPost('delete', { paths: paths }).then(function(res){
          closeModal();
          if (res && res.ok) {
            showToast(IS_BN ? 'ডিলিট সম্পন্ন।' : 'Deleted.');
            loadDir(currentPath);
            loadConfig();
          } else {
            showToast(res && res.error ? res.error : 'Delete failed.', true);
          }
        });
      }}
    ]);
  }

  var bkSearchTimer = null;
  document.getElementById('ngw-bk-search').addEventListener('input', function(){
    var q = this.value.trim();
    if (bkSearchTimer) clearTimeout(bkSearchTimer);
    bkSearchTimer = setTimeout(function(){
      loadDir(currentPath, q);
    }, 260);
  });

  document.getElementById('ngw-bk-refresh-btn').addEventListener('click', function(){
    loadDir(currentPath, document.getElementById('ngw-bk-search').value.trim());
  });
  var pruneBtn = document.getElementById('ngw-bk-prune-btn');
  if (pruneBtn) pruneBtn.addEventListener('click', function(){
    apiPost('prune_now', {}).then(function(res){
      if (res && res.ok) {
        if (res.disk) updateDiskMeter(res.disk);
        showToast((IS_BN ? 'পরিষ্কার সম্পন্ন: ' : 'Cleaned expired folders: ') + res.pruned);
        loadDir(currentPath);
      } else {
        showToast(res && res.error ? res.error : 'Cleanup failed.', true);
      }
    });
  });
  document.getElementById('ngw-bk-check-all').addEventListener('change', function(){
    var c = this.checked;
    document.querySelectorAll('.ngw-bk-row-chk').forEach(function(el){ el.checked = c; });
    updateDelSelVisibility();
  });
  document.getElementById('ngw-bk-del-sel-btn').addEventListener('click', function(){
    var arr = [];
    document.querySelectorAll('.ngw-bk-row-chk:checked').forEach(function(el){ arr.push(el.value); });
    if (arr.length) confirmDelete(arr, arr.length + ' items');
  });

  // TAB 2: Auto-Backup Settings & Router Tracker
  function collectAutoBackupPayload() {
    return {
      schedule_time: document.getElementById('ngw-ab-time').value.trim(),
      retention_days: document.getElementById('ngw-ab-retention').value,
      default_ros_version: document.getElementById('ngw-ab-ros').value,
      ros_version: document.getElementById('ngw-ab-ros').value,
      default_mode: document.getElementById('ngw-ab-mode').value,
      mode: document.getElementById('ngw-ab-mode').value,
      base_url: document.getElementById('ngw-ab-baseurl').value.trim(),
      ftp_host: document.getElementById('ngw-ab-ftphost').value.trim(),
      ftp_port: document.getElementById('ngw-ab-ftpport').value,
      ftp_user: document.getElementById('ngw-ab-ftpuser').value.trim(),
      ftp_pass: document.getElementById('ngw-ab-ftppass').value
    };
  }

  function regenScript(onReady) {
    apiPost('generate_script', collectAutoBackupPayload()).then(function(res){
      if (res && res.ok) {
        document.getElementById('ngw-ab-script-cache').value = res.script || '';
        if (onReady) onReady(res.script || '');
      }
    });
  }

  function updateFtpVisibility() {
    var isFtp = (document.getElementById('ngw-ab-mode').value === 'ftp');
    document.getElementById('ngw-ab-ftp-fields').style.display = isFtp ? 'block' : 'none';
  }
  document.getElementById('ngw-ab-mode').addEventListener('change', function(){
    updateFtpVisibility();
    regenScript();
  });
  document.getElementById('ngw-ab-ros').addEventListener('change', function(){ regenScript(); });
  updateFtpVisibility();

  function openScriptModal(routerLabel) {
    var buildModal = function(scriptText) {
      var title = routerLabel
        ? ((IS_BN ? 'মাইক্রোটিক স্ক্রিপ্ট: ' : 'MikroTik Script: ') + routerLabel)
        : (IS_BN ? 'মাইক্রোটিক স্ক্রিপ্ট ও সেটআপ' : 'MikroTik Script & Setup');
      var body = '<div class="ngw-bk-steps">'
        + '<div class="ngw-bk-step"><div class="st-t">1. MikroTik API / FTP</div><code>/ip service enable api,ftp</code></div>'
        + '<div class="ngw-bk-step"><div class="st-t">2. System → Script</div><code>nextgan-auto-backup</code></div>'
        + '<div class="ngw-bk-step"><div class="st-t">3. System → Scheduler</div><code>interval=1d</code></div>'
        + '</div>'
        + '<textarea class="ngw-bk-textarea" id="ngw-modal-script-ta" readonly style="min-height:250px;">' + escHtml(scriptText) + '</textarea>';
      openModal(title, body, [
        { label: IS_BN ? 'স্ক্রিপ্ট কপি' : 'Copy Script', cls: 'ngw-bk-btn-primary', onClick: function(){
          copyText(document.getElementById('ngw-modal-script-ta').value);
        }},
        { label: IS_BN ? 'বন্ধ' : 'Close', onClick: closeModal }
      ]);
    };
    var cached = document.getElementById('ngw-ab-script-cache').value;
    if (cached) buildModal(cached);
    else regenScript(buildModal);
  }
  document.getElementById('ngw-ab-open-script').addEventListener('click', function(){
    regenScript(function(scr){
      document.getElementById('ngw-ab-script-cache').value = scr;
      openScriptModal('');
    });
  });

  function setProgress(txt) {
    var el = document.getElementById('ngw-ab-progress');
    if (!el) return;
    if (!txt) { el.style.display = 'none'; el.textContent = ''; }
    else { el.style.display = 'block'; el.textContent = txt; }
  }

  function getFilteredRouters() {
    var stFilter = document.getElementById('ngw-rt-status-filter').value;
    var grpFilter = document.getElementById('ngw-ab-group').value;
    var q = (document.getElementById('ngw-rt-search').value || '').trim().toLowerCase();
    return allSavedRouters.filter(function(r){
      if (stFilter === 'enabled' && !r.auto_enabled) return false;
      if (stFilter === 'disabled' && r.auto_enabled) return false;
      if (grpFilter && r.group_key !== grpFilter) return false;
      if (q) {
        var hay = (r.label + ' ' + r.host + ' ' + r.identity + ' ' + r.group_label).toLowerCase();
        if (hay.indexOf(q) === -1) return false;
      }
      return true;
    });
  }

  function renderRoutersTable() {
    var tbody = document.getElementById('ngw-rt-tbody');
    var list = getFilteredRouters();
    if (!list.length) {
      tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:22px;opacity:.7;">' + (IS_BN ? 'কোনো রাউটার পাওয়া যায়নি।' : 'No routers found.') + '</td></tr>';
      return;
    }
    var html = '';
    list.forEach(function(r){
      var statusBadge = r.auto_enabled
        ? '<span class="ngw-bk-badge ngw-bk-badge-on"><i class="fa fa-check-circle"></i> ' + (IS_BN ? 'চালু' : 'Enabled') + ' • ' + escHtml((r.auto_time || '03:00:00').slice(0, 5)) + ' • ' + escHtml((r.auto_mode || 'https').toUpperCase()) + '</span>'
        : '<span class="ngw-bk-badge ngw-bk-badge-off"><i class="fa fa-minus-circle"></i> ' + (IS_BN ? 'চালু নেই' : 'Not Enabled') + '</span>';

      var bkCell = '';
      if (r.last_backup_at || r.last_bin_path || r.last_rsc_path) {
        bkCell += '<div style="font-size:11.5px;opacity:.82;margin-bottom:3px;">' + escHtml(r.last_backup_at || '-') + '</div><div class="ngw-bk-btnrow" style="gap:4px;">';
        if (r.last_bin_path) {
          bkCell += '<a class="ngw-bk-btn ngw-bk-btn-xs ngw-bk-btn-success" href="' + API_URL + '?action=download&path=' + encodeURIComponent(r.last_bin_path) + '" title="' + escHtml(r.last_bin_size) + '"><i class="fa fa-download"></i> .backup</a>';
        }
        if (r.last_rsc_path) {
          bkCell += '<a class="ngw-bk-btn ngw-bk-btn-xs ngw-bk-btn-primary" href="' + API_URL + '?action=download&path=' + encodeURIComponent(r.last_rsc_path) + '" title="' + escHtml(r.last_rsc_size) + '"><i class="fa fa-download"></i> .rsc</a>';
          bkCell += '<button type="button" class="ngw-bk-btn ngw-bk-btn-xs" data-rt-act="preview" data-path="' + escHtml(r.last_rsc_path) + '" title="Preview .rsc"><i class="fa fa-eye"></i></button>';
        }
        bkCell += '</div>';
      } else {
        bkCell = '<span style="opacity:.5;font-size:11.5px;">--</span>';
      }

      var acts = '';
      if (r.auto_enabled) {
        acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-xs" data-rt-act="enable" data-ses="' + escHtml(r.session) + '" title="Re-Sync"><i class="fa fa-refresh"></i> ' + (IS_BN ? 'আপডেট' : 'Re-Sync') + '</button> ';
      } else {
        acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-xs ngw-bk-btn-success" data-rt-act="enable" data-ses="' + escHtml(r.session) + '"><i class="fa fa-play"></i> ' + (IS_BN ? 'চালু' : 'Enable') + '</button> ';
      }
      acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-xs ngw-bk-btn-primary" data-rt-act="pull" data-ses="' + escHtml(r.session) + '"><i class="fa fa-cloud-download"></i> ' + (IS_BN ? 'ব্যাকআপ' : 'Backup') + '</button> ';
      acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-xs" data-rt-act="script" data-ses="' + escHtml(r.session) + '" title="Copy Script"><i class="fa fa-terminal"></i></button>';
      if (r.auto_enabled) {
        acts += ' <button type="button" class="ngw-bk-btn ngw-bk-btn-xs ngw-bk-btn-danger" data-rt-act="disable" data-ses="' + escHtml(r.session) + '" title="Disable"><i class="fa fa-power-off"></i></button>';
      }

      html += '<tr>'
        + '<td><input type="checkbox" class="ngw-rt-chk" value="' + escHtml(r.session) + '" /></td>'
        + '<td><div style="font-weight:700;">' + escHtml(r.label) + '</div><div style="font-size:11px;opacity:.72;">' + escHtml(r.host) + ' • ' + escHtml(r.group_label) + '</div></td>'
        + '<td>' + statusBadge + '</td>'
        + '<td>' + bkCell + '</td>'
        + '<td style="text-align:right;white-space:nowrap;">' + acts + '</td>'
        + '</tr>';
    });
    tbody.innerHTML = html;

    tbody.querySelectorAll('button[data-rt-act]').forEach(function(btn){
      btn.addEventListener('click', function(){
        var act = this.getAttribute('data-rt-act');
        var ses = this.getAttribute('data-ses');
        var r = allSavedRouters.find(function(x){ return x.session === ses; });
        if (act === 'preview') {
          previewFile(this.getAttribute('data-path'));
        } else if (act === 'script') {
          regenScript(function(scr){
            document.getElementById('ngw-ab-script-cache').value = scr;
            openScriptModal(r ? r.label : '');
          });
        } else if (act === 'enable') {
          enableSingleRouter(ses, this);
        } else if (act === 'pull') {
          pullSingleRouter(ses, this);
        } else if (act === 'disable') {
          disableSingleRouter(ses, r ? r.label : ses);
        }
      });
    });
  }

  function enableSingleRouter(ses, btn) {
    if (btn) btn.disabled = true;
    setProgress(IS_BN ? 'রাউটারে অটো-ব্যাকআপ চালু ও যাচাই হচ্ছে...' : 'Enabling & verifying auto-backup on router...');
    var p = collectAutoBackupPayload();
    p.router_session = ses;
    apiPost('install_schedule', p).then(function(res){
      if (btn) btn.disabled = false;
      setProgress('');
      if (res && res.ok) {
        showToast(res.warning || res.message, !!res.warning);
        loadConfig();
      } else {
        showToast((res && res.error) ? res.error : 'Failed to enable.', true);
      }
    }).catch(function(){
      if (btn) btn.disabled = false;
      setProgress('');
      showToast('Network error.', true);
    });
  }

  function disableSingleRouter(ses, label) {
    openModal(
      IS_BN ? 'অটো ব্যাকআপ বন্ধ করুন' : 'Disable Auto Backup',
      '<p style="margin:4px 0;">' + (IS_BN ? '<b>' + escHtml(label) + '</b> থেকে অটো ব্যাকআপ বন্ধ করবেন?' : 'Disable and remove Auto-Backup from <b>' + escHtml(label) + '</b>?') + '</p>',
      [
        { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
        { label: IS_BN ? 'বন্ধ করুন' : 'Disable', cls: 'ngw-bk-btn-danger', onClick: function(){
          closeModal();
          apiPost('remove_schedule', { router_session: ses }).then(function(res){
            if (res && res.ok) {
              showToast(res.message);
              loadConfig();
            } else {
              showToast((res && res.error) ? res.error : 'Disable failed.', true);
            }
          });
        }}
      ]
    );
  }

  function pullSingleRouter(ses, btn) {
    if (btn) btn.disabled = true;
    setProgress(IS_BN ? 'রাউটার থেকে ব্যাকআপ নেওয়া হচ্ছে...' : 'Pulling backup from router...');
    apiPost('pull_backup_now', { router_session: ses }).then(function(res){
      if (btn) btn.disabled = false;
      setProgress('');
      if (res && res.ok) {
        showToast(res.message);
        loadConfig();
      } else {
        showToast((res && res.error) ? res.error : 'Backup pull failed.', true);
      }
    }).catch(function(){
      if (btn) btn.disabled = false;
      setProgress('');
      showToast('Network error.', true);
    });
  }

  function loadConfig() {
    apiGet('get_config').then(function(res){
      if (!res || !res.ok) return;
      var c = res.config || {};
      document.getElementById('ngw-ab-time').value = c.schedule_time || '03:00:00';
      document.getElementById('ngw-ab-retention').value = c.retention_days != null ? c.retention_days : 30;
      document.getElementById('ngw-ab-ros').value = c.default_ros_version || 'v7';
      document.getElementById('ngw-ab-mode').value = c.default_mode || 'https';
      document.getElementById('ngw-ab-token').value = c.push_token || '';
      updateFtpVisibility();

      var liveOrigin = detectLiveBaseUrl();
      var chosenBase = liveOrigin || (res.urls && res.urls.base ? res.urls.base : '');
      if (chosenBase) document.getElementById('ngw-ab-baseurl').value = chosenBase;
      if (res.disk) updateDiskMeter(res.disk);

      allSavedRouters = res.routers || [];
      allSavedGroups = res.groups || [];
      if (res.summary) {
        document.getElementById('ngw-bk-auto-count').textContent = res.summary.enabled_count + ' / ' + res.summary.total_routers;
      }

      var abGroupSel = document.getElementById('ngw-ab-group');
      if (abGroupSel) {
        var prevG = abGroupSel.value;
        var gOpts = '<option value="">' + (IS_BN ? ('সব গ্রুপ (' + allSavedRouters.length + ')') : ('All Groups (' + allSavedRouters.length + ')')) + '</option>';
        allSavedGroups.forEach(function(g){
          gOpts += '<option value="' + escHtml(g.key) + '">' + escHtml(g.label) + ' (' + g.count + ')</option>';
        });
        abGroupSel.innerHTML = gOpts;
        abGroupSel.value = prevG || '';
      }

      document.getElementById('ngw-ab-script-cache').value = res.script || '';
      if (liveOrigin && res.urls && res.urls.base && liveOrigin !== res.urls.base) {
        regenScript();
      }
      renderRoutersTable();
    });
  }

  document.getElementById('ngw-rt-status-filter').addEventListener('change', renderRoutersTable);
  document.getElementById('ngw-ab-group').addEventListener('change', renderRoutersTable);
  document.getElementById('ngw-rt-search').addEventListener('input', renderRoutersTable);
  document.getElementById('ngw-rt-check-all').addEventListener('change', function(){
    var c = this.checked;
    document.querySelectorAll('.ngw-rt-chk').forEach(function(el){ el.checked = c; });
  });

  function getSelectedOrVisibleSessions(onlyEnabled) {
    var checked = [];
    document.querySelectorAll('.ngw-rt-chk:checked').forEach(function(el){ checked.push(el.value); });
    if (checked.length) return checked;
    return getFilteredRouters()
      .filter(function(r){ return !onlyEnabled || r.auto_enabled; })
      .map(function(r){ return r.session; });
  }

  document.getElementById('ngw-rt-check-live').addEventListener('click', function(){
    var list = getSelectedOrVisibleSessions(false).slice(0, 25);
    if (!list.length) return;
    var btn = this;
    btn.disabled = true;
    setProgress((IS_BN ? 'লাইভ চেক চলছে: ' : 'Checking live status: ') + list.length + '...');
    apiPost('check_router_status', { router_sessions: list }).then(function(res){
      btn.disabled = false;
      setProgress('');
      if (res && res.ok) {
        var onCnt = (res.results || []).filter(function(x){ return x.enabled === true; }).length;
        showToast((IS_BN ? 'লাইভ চেক সম্পন্ন — চালু: ' : 'Live check done — Enabled: ') + onCnt + ' / ' + (res.results || []).length);
        loadConfig();
      } else {
        showToast((res && res.error) ? res.error : 'Check failed.', true);
      }
    }).catch(function(){
      btn.disabled = false;
      setProgress('');
      showToast('Network error.', true);
    });
  });

  function runSequentialBatch(sessions, mode) {
    if (!sessions.length) {
      showToast(IS_BN ? 'কোনো রাউটার সিলেক্ট করা হয়নি।' : 'No routers matched.', true);
      return;
    }
    var idx = 0, okCnt = 0, failCnt = 0;
    function step() {
      if (idx >= sessions.length) {
        setProgress('');
        showToast((IS_BN ? 'সম্পন্ন: ' : 'Done: ') + okCnt + ' OK' + (failCnt ? (', ' + failCnt + ' Failed') : ''), failCnt > 0 && okCnt === 0);
        loadConfig();
        return;
      }
      var ses = sessions[idx++];
      setProgress('[' + idx + '/' + sessions.length + '] ' + (mode === 'enable' ? (IS_BN ? 'চালু করা হচ্ছে...' : 'Enabling...') : (IS_BN ? 'ব্যাকআপ নেওয়া হচ্ছে...' : 'Pulling backup...')));
      var payload = (mode === 'enable') ? collectAutoBackupPayload() : {};
      payload.router_session = ses;
      apiPost(mode === 'enable' ? 'install_schedule' : 'pull_backup_now', payload).then(function(res){
        if (res && res.ok) okCnt++; else failCnt++;
        step();
      }).catch(function(){
        failCnt++;
        step();
      });
    }
    step();
  }

  document.getElementById('ngw-rt-bulk-enable').addEventListener('click', function(){
    var checked = [];
    document.querySelectorAll('.ngw-rt-chk:checked').forEach(function(el){ checked.push(el.value); });
    if (!checked.length) {
      showToast(IS_BN ? 'চেকবক্স দিয়ে অন্তত ১টি রাউটার সিলেক্ট করুন।' : 'Check at least 1 router first.', true);
      return;
    }
    runSequentialBatch(checked, 'enable');
  });

  document.getElementById('ngw-rt-bulk-backup').addEventListener('click', function(){
    var list = getSelectedOrVisibleSessions(true);
    if (!list.length) {
      showToast(IS_BN ? 'কোনো চালু থাকা রাউটার নেই।' : 'No enabled routers found.', true);
      return;
    }
    runSequentialBatch(list, 'pull');
  });

  var abSaveBtn = document.getElementById('ngw-ab-save-btn');
  if (abSaveBtn) abSaveBtn.addEventListener('click', function(){
    apiPost('save_config', collectAutoBackupPayload()).then(function(res){
      if (res && res.ok) {
        showToast(IS_BN ? 'সেটিংস সেভ হয়েছে।' : 'Settings saved.');
        regenScript();
      } else {
        showToast(res && res.error ? res.error : 'Save failed.', true);
      }
    });
  });

  document.getElementById('ngw-ab-copy-token').addEventListener('click', function(){
    copyText(document.getElementById('ngw-ab-token').value);
  });
  var abRotBtn = document.getElementById('ngw-ab-rotate-token');
  if (abRotBtn) abRotBtn.addEventListener('click', function(){
    openModal(
      IS_BN ? 'টোকেন বদলান' : 'Rotate Token',
      '<p style="margin:4px 0;">' + (IS_BN ? 'নতুন টোকেন তৈরি করবেন?' : 'Generate a new push token?') + '</p>',
      [
        { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
        { label: IS_BN ? 'বদলান' : 'Rotate', cls: 'ngw-bk-btn-danger', onClick: function(){
          apiPost('rotate_token', {}).then(function(res){
            closeModal();
            if (res && res.ok) {
              document.getElementById('ngw-ab-token').value = res.push_token;
              showToast(IS_BN ? 'নতুন টোকেন তৈরি হয়েছে।' : 'Token rotated.');
              regenScript();
            }
          });
        }}
      ]
    );
  });

  // Auto-sync live VPS URL into Base URL input immediately
  var liveBaseInit = detectLiveBaseUrl();
  if (liveBaseInit) {
    var baseIn = document.getElementById('ngw-ab-baseurl');
    if (baseIn) baseIn.value = liveBaseInit;
  }

  // Initial lightweight load (zero router network calls)
  loadDir(BACKUP_ROOT);
  loadConfig();
})();
</script>
