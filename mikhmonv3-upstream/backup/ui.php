<?php
/**
 * NextGan Server -> Backup (MikroTik Backups & Auto-Backup ONLY)
 * Rendered inside admin.php?id=server-backup (Super Admin or explicitly permitted Admin).
 * Compact Desktop + Mobile, matches all 4 UIs and all 5 themes, EN & BN bilingual.
 * Zero background polling — pure on-demand AJAX to ./backup/api.php?scope=admin.
 */

if (!isset($_SESSION["mikhmon"]) || !function_exists('hasServerModuleAccess') || !hasServerModuleAccess()) {
    echo "<script>window.location='./admin.php?id=sessions'</script>";
    return;
}

require_once __DIR__ . '/core.php';
ngwVaultEnsureInit();
$vaultCsrf = ngwCsrfToken('ngw_backup_csrf');
$isBn = (isset($langid) && $langid === 'bn');
$cfgInit = ngwVaultLoadConfig();
$baseUrlInit = ngwVaultBaseUrl();
$diskInit = ngwVaultDiskStats();
$backupRootInit = $cfgInit['backup_root_folder'];
$usedPctInit = min(100, max(0, (float)$diskInit['used_pct']));
$barColorInit = ($usedPctInit >= 85 ? '#ef4444' : ($usedPctInit >= 65 ? '#f59e0b' : '#3b82f6'));
?>
<style>
.ngw-bk-wrap{padding:8px 10px 24px;max-width:1360px;margin:0 auto;}
.ngw-bk-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;border-radius:10px;border:1px solid rgba(148,163,184,.22);background:rgba(15,23,42,.18);margin-bottom:10px;}
.ngw-bk-title{display:flex;align-items:center;gap:8px;font-size:15.5px;font-weight:700;}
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
.ngw-bk-card{border:1px solid rgba(148,163,184,.22);border-radius:10px;padding:12px 14px;margin-bottom:12px;background:rgba(148,163,184,.04);}
.ngw-bk-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;}
.ngw-bk-btnrow{display:flex;flex-wrap:wrap;align-items:center;gap:6px;}
.ngw-bk-btn{border:1px solid rgba(148,163,184,.28);background:rgba(148,163,184,.12);color:inherit;padding:6px 11px;border-radius:7px;cursor:pointer;font-size:12.5px;font-weight:600;display:inline-flex;align-items:center;gap:5px;text-decoration:none !important;line-height:1.25;}
.ngw-bk-btn:hover{background:rgba(148,163,184,.22);}
.ngw-bk-btn-primary{background:#2563eb;border-color:#2563eb;color:#fff !important;}
.ngw-bk-btn-primary:hover{background:#1d4ed8;}
.ngw-bk-btn-success{background:#059669;border-color:#059669;color:#fff !important;}
.ngw-bk-btn-success:hover{background:#047857;}
.ngw-bk-btn-danger{background:#dc2626;border-color:#dc2626;color:#fff !important;}
.ngw-bk-btn-danger:hover{background:#b91c1c;}
.ngw-bk-btn-sm{padding:4px 8px;font-size:11.5px;}
.ngw-bk-crumb{display:flex;flex-wrap:wrap;align-items:center;gap:4px;font-size:12.5px;padding:6px 10px;border-radius:7px;background:rgba(148,163,184,.09);margin-bottom:10px;}
.ngw-bk-crumb a{color:inherit;font-weight:600;text-decoration:none;padding:2px 5px;border-radius:4px;}
.ngw-bk-crumb a:hover{background:rgba(59,130,246,.18);}
.ngw-bk-dropzone{border:1.5px dashed rgba(148,163,184,.38);border-radius:8px;padding:9px 12px;text-align:center;font-size:12.5px;margin-bottom:10px;cursor:pointer;transition:all .15s ease;opacity:.88;}
.ngw-bk-dropzone.dragover{border-color:#3b82f6;background:rgba(59,130,246,.14);opacity:1;}
.ngw-bk-table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
.ngw-bk-table{width:100%;border-collapse:collapse;font-size:12.5px;}
.ngw-bk-table th,.ngw-bk-table td{padding:7px 8px;border-bottom:1px solid rgba(148,163,184,.16);text-align:left;vertical-align:middle;}
.ngw-bk-table th{font-size:11.5px;text-transform:uppercase;letter-spacing:.03em;opacity:.76;white-space:nowrap;}
.ngw-bk-table tr:hover td{background:rgba(148,163,184,.07);}
.ngw-bk-item-link{display:inline-flex;align-items:center;gap:7px;color:inherit;text-decoration:none;font-weight:600;cursor:pointer;word-break:break-word;}
.ngw-bk-item-link:hover{color:#3b82f6;}
.ngw-bk-grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;}
.ngw-bk-field{margin-bottom:9px;}
.ngw-bk-field label{display:block;font-size:12px;font-weight:600;margin-bottom:4px;opacity:.88;}
.ngw-bk-input,.ngw-bk-select,.ngw-bk-textarea{width:100%;box-sizing:border-box;padding:7px 9px;border-radius:7px;border:1px solid rgba(148,163,184,.3);background:rgba(15,23,42,.15);color:inherit;font-size:13px;}
.ngw-bk-textarea{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;line-height:1.45;min-height:220px;resize:vertical;}
.ngw-bk-copyrow{display:flex;gap:6px;align-items:center;}
.ngw-bk-copyrow .ngw-bk-input{flex:1;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;}
.ngw-bk-toast{position:fixed;right:16px;bottom:16px;z-index:9999;padding:9px 14px;border-radius:8px;font-size:13px;font-weight:600;color:#fff;background:#1e293b;box-shadow:0 10px 28px rgba(0,0,0,.35);display:none;max-width:360px;}
.ngw-bk-toast.ok{background:#059669;}
.ngw-bk-toast.err{background:#dc2626;}
.ngw-bk-modal-bg{position:fixed;inset:0;background:rgba(2,6,23,.65);z-index:9998;display:none;align-items:center;justify-content:center;padding:14px;}
.ngw-bk-modal-bg.open{display:flex;}
.ngw-bk-modal{width:100%;max-width:640px;max-height:86vh;display:flex;flex-direction:column;border-radius:12px;border:1px solid rgba(148,163,184,.28);background:#0f172a;color:#f1f5f9;box-shadow:0 24px 60px rgba(0,0,0,.55);overflow:hidden;}
body[data-ngw-theme="light"] .ngw-bk-modal{background:#ffffff;color:#0f172a;}
.ngw-bk-modal-hd{display:flex;align-items:center;justify-content:space-between;padding:11px 14px;border-bottom:1px solid rgba(148,163,184,.2);font-weight:700;font-size:14px;}
.ngw-bk-modal-bd{padding:12px 14px;overflow:auto;flex:1;}
.ngw-bk-modal-ft{display:flex;justify-content:flex-end;gap:8px;padding:10px 14px;border-top:1px solid rgba(148,163,184,.2);}
.ngw-bk-code{margin:0;white-space:pre-wrap;word-break:break-word;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;line-height:1.45;background:rgba(148,163,184,.10);padding:10px;border-radius:8px;max-height:55vh;overflow:auto;}
.ngw-bk-note{font-size:12px;padding:8px 10px;border-radius:7px;border-left:3px solid #3b82f6;background:rgba(59,130,246,.09);margin-bottom:10px;line-height:1.45;}
@media (max-width:860px){
  .ngw-bk-grid2{grid-template-columns:1fr;}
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
    <div class="ngw-bk-disk-mini" title="<?= $isBn ? 'সার্ভার ডিস্ক স্টোরেজ' : 'Server Disk Storage'; ?>">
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

  <div class="ngw-bk-tabs" role="tablist">
    <button type="button" class="ngw-bk-tab active" data-tab="backups"><i class="fa fa-archive"></i> <?= $isBn ? 'মাইক্রোটিক ব্যাকআপ' : 'MikroTik Backups'; ?></button>
    <button type="button" class="ngw-bk-tab" data-tab="autobackup"><i class="fa fa-clock-o"></i> <?= $isBn ? 'অটো ব্যাকআপ' : 'Auto Backup'; ?></button>
  </div>

  <!-- TAB 1: MIKROTIK BACKUPS -->
  <div class="ngw-bk-panel active" id="ngw-tab-backups">
    <div class="ngw-bk-card">
      <div class="ngw-bk-toolbar" style="margin-bottom:8px;">
        <div class="ngw-bk-crumb" id="ngw-bk-crumb" style="margin-bottom:0;flex:1 1 auto;"></div>
        <div class="ngw-bk-btnrow">
          <button type="button" class="ngw-bk-btn ngw-bk-btn-danger" id="ngw-bk-del-sel-btn" style="display:none;"><i class="fa fa-trash"></i> <?= $isBn ? 'সিলেক্টেড ডিলিট' : 'Delete Selected'; ?></button>
          <button type="button" class="ngw-bk-btn" id="ngw-bk-refresh-btn"><i class="fa fa-refresh"></i> <?= $isBn ? 'রিফ্রেশ' : 'Refresh'; ?></button>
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
              <th style="width:165px;text-align:right;"><?= $isBn ? 'অ্যাকশন' : 'Actions'; ?></th>
            </tr>
          </thead>
          <tbody id="ngw-bk-tbody">
            <tr><td colspan="5" style="text-align:center;padding:18px;opacity:.7;"><?= $isBn ? 'লোড হচ্ছে...' : 'Loading...'; ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- TAB 2: MIKROTIK AUTOMATIC DAILY BACKUP -->
  <div class="ngw-bk-panel" id="ngw-tab-autobackup">
    <div class="ngw-bk-note">
      <i class="fa fa-info-circle"></i>
      <?= $isBn
        ? 'প্রতিদিন নির্দিষ্ট সময়ে মাইক্রোটিক রাউটার স্বয়ংক্রিয়ভাবে ব্যাকআপ পাঠাবে এবং এই ফোল্ডার কাঠামোতে সংরক্ষণ হবে: <b>MikroTik-Backups/&lt;তারিখ&gt;/&lt;Router-Identity&gt;/&lt;Identity&gt;_&lt;তারিখ&gt;.(backup|rsc)</b>'
        : 'MikroTik routers automatically send daily backups organized cleanly into: <b>MikroTik-Backups/&lt;YYYY-MM-DD&gt;/&lt;Router-Identity&gt;/&lt;Identity&gt;_&lt;YYYY-MM-DD&gt;.(backup|rsc)</b>'; ?>
    </div>

    <div class="ngw-bk-grid2">
      <div class="ngw-bk-card">
        <h4 style="margin:0 0 10px;font-size:14px;"><i class="fa fa-sliders"></i> <?= $isBn ? 'অটো-ব্যাকআপ সেটিংস' : 'Auto-Backup Schedule Settings'; ?></h4>

        <div class="ngw-bk-grid2">
          <div class="ngw-bk-field">
            <label><?= $isBn ? 'দৈনিক ব্যাকআপ সময় (HH:MM:SS)' : 'Daily Backup Time (HH:MM:SS)'; ?></label>
            <input type="text" class="ngw-bk-input" id="ngw-ab-time" value="<?= htmlspecialchars($cfgInit['schedule_time'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="03:00:00" />
          </div>
          <div class="ngw-bk-field">
            <label><?= $isBn ? 'পুরানো ব্যাকআপ অটো-ডিলিট (দিন, 0 = কখনো মুছবে না)' : 'Auto-Delete Backups After (Days, 0 = Keep Forever)'; ?></label>
            <input type="number" min="0" max="3650" class="ngw-bk-input" id="ngw-ab-retention" value="<?= (int)$cfgInit['retention_days']; ?>" />
            <div style="font-size:11px;opacity:.75;margin-top:3px;">
              <?= $isBn ? 'এই দিনের চেয়ে পুরানো ব্যাকআপ ফোল্ডারগুলো নতুন ব্যাকআপ আসার সাথে সাথে স্বয়ংক্রিয়ভাবে মুছে যাবে।' : 'Dated folders older than this number of days are cleaned up automatically.' ?>
            </div>
          </div>
        </div>

        <div class="ngw-bk-grid2">
          <div class="ngw-bk-field">
            <label>RouterOS Version</label>
            <select class="ngw-bk-select" id="ngw-ab-ros">
              <option value="v7" <?= $cfgInit['default_ros_version'] === 'v7' ? 'selected' : ''; ?>>RouterOS v7</option>
              <option value="v6" <?= $cfgInit['default_ros_version'] === 'v6' ? 'selected' : ''; ?>>RouterOS v6</option>
            </select>
          </div>
          <div class="ngw-bk-field">
            <label><?= $isBn ? 'আপলোড মোড (কীভাবে ব্যাকআপ পাঠাবে)' : 'Upload Mode (Transfer Method)'; ?></label>
            <select class="ngw-bk-select" id="ngw-ab-mode">
              <option value="https"><?= $isBn ? 'HTTPS Push (সার্ভারে সরাসরি পুশ — .rsc)' : 'HTTPS Push (Direct to Server — .rsc)'; ?></option>
              <option value="ftp"><?= $isBn ? 'FTP Upload (সম্পূর্ণ .backup + .rsc)' : 'FTP Upload (Full Binary .backup + .rsc)'; ?></option>
            </select>
          </div>
        </div>
        <div id="ngw-ab-mode-hint" style="font-size:11.5px;opacity:.84;padding:6px 9px;border-radius:7px;background:rgba(59,130,246,.08);border:1px solid rgba(59,130,246,.22);margin-bottom:9px;"></div>

        <div class="ngw-bk-field">
          <label><?= $isBn ? 'সার্ভার URL (অটো-ডিটেক্টেড)' : 'Server Base URL (Auto-Detected)'; ?></label>
          <input type="text" class="ngw-bk-input" id="ngw-ab-baseurl" value="<?= htmlspecialchars($baseUrlInit, ENT_QUOTES, 'UTF-8'); ?>" />
        </div>

        <div id="ngw-ab-ftp-fields" style="display:none;padding:8px 10px;border-radius:8px;border:1px dashed rgba(148,163,184,.3);margin-bottom:10px;">
          <div class="ngw-bk-grid2">
            <div class="ngw-bk-field">
              <label>FTP Server IP / Host</label>
              <input type="text" class="ngw-bk-input" id="ngw-ab-ftphost" placeholder="e.g. 103.x.x.x" />
            </div>
            <div class="ngw-bk-field">
              <label>FTP Port</label>
              <input type="number" class="ngw-bk-input" id="ngw-ab-ftpport" value="21" />
            </div>
            <div class="ngw-bk-field">
              <label>FTP Username</label>
              <input type="text" class="ngw-bk-input" id="ngw-ab-ftpuser" value="backup" />
            </div>
            <div class="ngw-bk-field">
              <label>FTP Password</label>
              <input type="password" class="ngw-bk-input" id="ngw-ab-ftppass" placeholder="FTP password" />
            </div>
          </div>
        </div>

        <div class="ngw-bk-field">
          <label><?= $isBn ? 'সিকিউর পুশ টোকেন' : 'Secure Push Token'; ?></label>
          <div class="ngw-bk-copyrow">
            <input type="text" class="ngw-bk-input" id="ngw-ab-token" readonly value="<?= htmlspecialchars($cfgInit['push_token'], ENT_QUOTES, 'UTF-8'); ?>" />
            <button type="button" class="ngw-bk-btn ngw-bk-btn-sm" id="ngw-ab-copy-token" title="Copy"><i class="fa fa-copy"></i></button>
            <button type="button" class="ngw-bk-btn ngw-bk-btn-sm" id="ngw-ab-rotate-token" title="Rotate Token"><i class="fa fa-refresh"></i></button>
          </div>
        </div>

        <div class="ngw-bk-btnrow" style="margin-top:8px;">
          <button type="button" class="ngw-bk-btn ngw-bk-btn-primary" id="ngw-ab-save-btn"><i class="fa fa-save"></i> <?= $isBn ? 'সেটিংস সেভ ও স্ক্রিপ্ট তৈরি' : 'Save & Generate Script'; ?></button>
        </div>

        <hr style="border:none;border-top:1px solid rgba(148,163,184,.2);margin:14px 0;" />

        <h4 style="margin:0 0 8px;font-size:14px;"><i class="fa fa-bolt"></i> <?= $isBn ? 'সেভ করা রাউটারে সরাসরি ব্যাকআপ' : 'Direct Action on Saved MikroTik Router'; ?></h4>
        <div class="ngw-bk-grid2">
          <div class="ngw-bk-field">
            <label><?= $isBn ? 'গ্রুপ ফিল্টার' : 'Filter by Group'; ?></label>
            <select class="ngw-bk-select" id="ngw-ab-group">
              <option value=""><?= $isBn ? '-- সব গ্রুপ --' : '-- All Groups --'; ?></option>
            </select>
          </div>
          <div class="ngw-bk-field">
            <label><?= $isBn ? 'রাউটার সিলেক্ট করুন' : 'Select Router'; ?></label>
            <select class="ngw-bk-select" id="ngw-ab-router">
              <option value=""><?= $isBn ? '-- রাউটার বেছে নিন --' : '-- Choose Router --'; ?></option>
            </select>
          </div>
        </div>
        <div class="ngw-bk-btnrow">
          <button type="button" class="ngw-bk-btn ngw-bk-btn-success" id="ngw-ab-install-btn"><i class="fa fa-clock-o"></i> <?= $isBn ? 'অটো ব্যাকআপ চালু' : 'Enable Auto Backup'; ?></button>
          <button type="button" class="ngw-bk-btn ngw-bk-btn-primary" id="ngw-ab-pull-btn"><i class="fa fa-cloud-download"></i> <?= $isBn ? 'এখনই ব্যাকআপ' : 'Backup Now'; ?></button>
        </div>
        <div id="ngw-ab-router-msg" style="margin-top:8px;font-size:12.5px;display:none;"></div>
      </div>

      <div class="ngw-bk-card">
        <div class="ngw-bk-toolbar">
          <h4 style="margin:0;font-size:14px;"><i class="fa fa-terminal"></i> <?= $isBn ? 'মাইক্রোটিক অটো-ব্যাকআপ স্ক্রিপ্ট' : 'Generated MikroTik Script'; ?></h4>
          <div class="ngw-bk-btnrow">
            <button type="button" class="ngw-bk-btn ngw-bk-btn-primary ngw-bk-btn-sm" id="ngw-ab-copy-script"><i class="fa fa-copy"></i> <?= $isBn ? 'স্ক্রিপ্ট কপি' : 'Copy Script'; ?></button>
          </div>
        </div>
        <textarea class="ngw-bk-textarea" id="ngw-ab-script" readonly></textarea>
        <div style="font-size:11.5px;opacity:.78;margin-top:6px;">
          <?= $isBn
            ? 'টিপস: এই স্ক্রিপ্টটি কপি করে মাইক্রোটিকের New Terminal-এ পেস্ট করলেই প্রতিদিন অটো-ব্যাকআপ চালু হয়ে যাবে। অথবা বাম দিক থেকে রাউটার সিলেক্ট করে এক ক্লিকে ইনস্টল করুন।'
            : 'Tip: Copy and paste this script into MikroTik New Terminal to activate daily auto-backup, or select a saved router on the left to install with one click.'; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Lightweight Embedded Modal (Preview / Input / Confirm) -->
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
  var configLoaded = false;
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
        showToast(IS_BN ? 'কপি হয়েছে!' : 'Copied to clipboard!');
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
    qs.set('scope', 'admin');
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
    fd.append('scope', 'admin');
    fd.append('action', action);
    fd.append('csrf_token', CSRF);
    return fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.json(); });
  }

  // Tabs switching
  var tabBtns = document.querySelectorAll('#ngw-backup-app .ngw-bk-tab');
  function switchTab(t) {
    tabBtns.forEach(function(b){ b.classList.toggle('active', b.getAttribute('data-tab') === t); });
    document.querySelectorAll('#ngw-backup-app .ngw-bk-panel').forEach(function(p){
      p.classList.toggle('active', p.id === 'ngw-tab-' + t);
    });
    if (t === 'autobackup' && !configLoaded) loadConfig();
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

  // MikroTik Backups File Manager (confined strictly to BACKUP_ROOT)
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
      a.addEventListener('click', function(){ loadDir(this.getAttribute('data-nav')); });
    });
  }

  function updateDelSelVisibility() {
    var checked = document.querySelectorAll('.ngw-bk-row-chk:checked').length;
    document.getElementById('ngw-bk-del-sel-btn').style.display = checked > 0 ? 'inline-flex' : 'none';
  }

  function loadDir(path) {
    currentPath = normalizeBackupPath(path);
    renderBreadcrumb(currentPath);
    var tbody = document.getElementById('ngw-bk-tbody');
    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:16px;opacity:.7;">' + (IS_BN ? 'লোড হচ্ছে...' : 'Loading...') + '</td></tr>';
    document.getElementById('ngw-bk-check-all').checked = false;
    updateDelSelVisibility();

    apiGet('list', { path: currentPath }).then(function(res){
      if (!res || !res.ok) {
        tbody.innerHTML = '<tr><td colspan="5" style="color:#ef4444;padding:14px;">' + escHtml(res && res.error ? res.error : 'Error loading directory') + '</td></tr>';
        return;
      }
      if (res.disk) updateDiskMeter(res.disk);
      var items = res.items || [];
      if (!items.length) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:22px;opacity:.7;"><i class="fa fa-folder-open-o"></i> ' + (IS_BN ? 'কোনো মাইক্রোটিক ব্যাকআপ ফাইল বা ফোল্ডার নেই।' : 'No MikroTik backup folders or files yet.') + '</td></tr>';
        return;
      }
      var rows = '';
      items.forEach(function(it){
        var isDir = it.type === 'dir';
        var icon = isDir ? '<i class="fa fa-folder" style="color:#f59e0b;"></i>' : '<i class="fa fa-file-o" style="color:#60a5fa;"></i>';
        var acts = '';
        if (!isDir && it.previewable) {
          acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-sm" data-act="preview" data-path="' + escHtml(it.path) + '" title="Preview"><i class="fa fa-eye"></i></button> ';
        }
        if (isDir) {
          acts += '<a class="ngw-bk-btn ngw-bk-btn-sm" href="' + API_URL + '?scope=admin&action=download_zip&path=' + encodeURIComponent(it.path) + '" title="Download ZIP"><i class="fa fa-file-archive-o"></i></a> ';
        } else {
          acts += '<a class="ngw-bk-btn ngw-bk-btn-sm" href="' + API_URL + '?scope=admin&action=download&path=' + encodeURIComponent(it.path) + '" title="Download"><i class="fa fa-download"></i></a> ';
        }
        acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-sm" data-act="rename" data-path="' + escHtml(it.path) + '" data-name="' + escHtml(it.name) + '" title="Rename"><i class="fa fa-pencil"></i></button> ';
        acts += '<button type="button" class="ngw-bk-btn ngw-bk-btn-sm ngw-bk-btn-danger" data-act="delete" data-path="' + escHtml(it.path) + '" data-name="' + escHtml(it.name) + '" title="Delete"><i class="fa fa-trash"></i></button>';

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
          if (tp === 'dir') loadDir(p);
          else if (tp === 'preview') previewFile(p);
          else window.location.href = API_URL + '?scope=admin&action=download&path=' + encodeURIComponent(p);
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
          window.location.href = API_URL + '?scope=admin&action=download&path=' + encodeURIComponent(path);
        }},
        { label: IS_BN ? 'বন্ধ করুন' : 'Close', onClick: closeModal }
      ]);
    });
  }

  function openRenameModal(path, oldName) {
    openModal(
      IS_BN ? 'নাম পরিবর্তন করুন' : 'Rename Item',
      '<div class="ngw-bk-field"><label>' + (IS_BN ? 'নতুন নাম' : 'New Name') + '</label><input type="text" class="ngw-bk-input" id="ngw-modal-rename-in" value="' + escHtml(oldName) + '" /></div>',
      [
        { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
        { label: IS_BN ? 'সেভ' : 'Rename', cls: 'ngw-bk-btn-primary', onClick: function(){
          var nn = (document.getElementById('ngw-modal-rename-in').value || '').trim();
          if (!nn) return;
          apiPost('rename', { path: path, new_name: nn }).then(function(res){
            if (res && res.ok) {
              closeModal();
              showToast(IS_BN ? 'নাম পরিবর্তন সফল হয়েছে।' : 'Renamed successfully.');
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
      ? (IS_BN ? 'আপনি কি নিশ্চিত যে <b>' + escHtml(label) + '</b> ডিলিট করতে চান?' : 'Delete <b>' + escHtml(label) + '</b> permanently?')
      : (IS_BN ? 'নির্বাচিত <b>' + paths.length + ' টি আইটেম</b> স্থায়ীভাবে ডিলিট করতে চান?' : 'Delete <b>' + paths.length + ' selected items</b> permanently?');
    openModal(IS_BN ? 'ডিলিট নিশ্চিত করুন' : 'Confirm Delete', '<p style="margin:4px 0;">' + msg + '</p>', [
      { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
      { label: IS_BN ? 'ডিলিট' : 'Delete', cls: 'ngw-bk-btn-danger', onClick: function(){
        apiPost('delete', { paths: paths }).then(function(res){
          closeModal();
          if (res && res.ok) {
            showToast(IS_BN ? 'ডিলিট সম্পন্ন হয়েছে।' : 'Deleted successfully.');
            loadDir(currentPath);
          } else {
            showToast(res && res.error ? res.error : 'Delete failed.', true);
          }
        });
      }}
    ]);
  }

  document.getElementById('ngw-bk-refresh-btn').addEventListener('click', function(){ loadDir(currentPath); });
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

  // TAB 2: Auto-Backup (with Group Filter -> Router Select)
  function populateRoutersForGroup(groupKey) {
    var sel = document.getElementById('ngw-ab-router');
    if (!sel) return;
    var filtered = allSavedRouters.filter(function(r){
      return !groupKey || r.group_key === groupKey;
    });
    var opts = '<option value="">' + (IS_BN
      ? ('-- রাউটার বেছে নিন (' + filtered.length + ') --')
      : ('-- Choose Router (' + filtered.length + ') --')) + '</option>';
    filtered.forEach(function(r){
      var displayName = groupKey ? (r.hs_name || r.label) : r.label;
      opts += '<option value="' + escHtml(r.session) + '">' + escHtml(displayName) + ' (' + escHtml(r.host) + ')</option>';
    });
    sel.innerHTML = opts;
  }

  var abGroupSel = document.getElementById('ngw-ab-group');
  if (abGroupSel) {
    abGroupSel.addEventListener('change', function(){
      populateRoutersForGroup(this.value);
    });
  }

  function loadConfig() {
    apiGet('get_config').then(function(res){
      if (!res || !res.ok) return;
      configLoaded = true;
      var c = res.config || {};
      document.getElementById('ngw-ab-time').value = c.schedule_time || '03:00:00';
      document.getElementById('ngw-ab-retention').value = c.retention_days != null ? c.retention_days : 30;
      document.getElementById('ngw-ab-ros').value = c.default_ros_version || 'v7';
      document.getElementById('ngw-ab-token').value = c.push_token || '';
      var liveOrigin = detectLiveBaseUrl();
      var chosenBase = liveOrigin || (res.urls && res.urls.base ? res.urls.base : '');
      if (chosenBase) document.getElementById('ngw-ab-baseurl').value = chosenBase;
      if (res.disk) updateDiskMeter(res.disk);

      allSavedRouters = res.routers || [];
      allSavedGroups = res.groups || [];
      if (abGroupSel) {
        var gOpts = '<option value="">' + (IS_BN
          ? ('-- সব গ্রুপ (' + allSavedRouters.length + ') --')
          : ('-- All Groups (' + allSavedRouters.length + ') --')) + '</option>';
        allSavedGroups.forEach(function(g){
          gOpts += '<option value="' + escHtml(g.key) + '">' + escHtml(g.label) + ' (' + g.count + ')</option>';
        });
        abGroupSel.innerHTML = gOpts;
      }
      populateRoutersForGroup('');
      if (liveOrigin && res.urls && res.urls.base && liveOrigin !== res.urls.base) {
        regenScript();
      } else {
        document.getElementById('ngw-ab-script').value = res.script || '';
      }
    });
  }

  function collectAutoBackupPayload() {
    return {
      schedule_time: document.getElementById('ngw-ab-time').value.trim(),
      retention_days: document.getElementById('ngw-ab-retention').value,
      default_ros_version: document.getElementById('ngw-ab-ros').value,
      ros_version: document.getElementById('ngw-ab-ros').value,
      mode: document.getElementById('ngw-ab-mode').value,
      base_url: document.getElementById('ngw-ab-baseurl').value.trim(),
      ftp_host: document.getElementById('ngw-ab-ftphost').value.trim(),
      ftp_port: document.getElementById('ngw-ab-ftpport').value,
      ftp_user: document.getElementById('ngw-ab-ftpuser').value.trim(),
      ftp_pass: document.getElementById('ngw-ab-ftppass').value
    };
  }

  function regenScript() {
    apiPost('generate_script', collectAutoBackupPayload()).then(function(res){
      if (res && res.ok) {
        document.getElementById('ngw-ab-script').value = res.script || '';
      }
    });
  }

  function updateUploadModeHint() {
    var mSel = document.getElementById('ngw-ab-mode');
    var hintEl = document.getElementById('ngw-ab-mode-hint');
    var ftpBox = document.getElementById('ngw-ab-ftp-fields');
    if (!mSel) return;
    var isFtp = (mSel.value === 'ftp');
    if (ftpBox) ftpBox.style.display = isFtp ? 'block' : 'none';
    if (hintEl) {
      if (isFtp) {
        hintEl.innerHTML = IS_BN
          ? '<i class="fa fa-server"></i> <b>FTP Upload:</b> যেকোনো সাইজের সম্পূর্ণ বাইনারি <code>.backup</code> এবং <code>.rsc</code> ফাইল আপনার FTP সার্ভারে আপলোড করে (বড় রাউটারের জন্য সেরা)।'
          : '<i class="fa fa-server"></i> <b>FTP Upload:</b> Uploads full binary <code>.backup</code> + <code>.rsc</code> files of any size to your FTP server (recommended for large router configs).';
      } else {
        hintEl.innerHTML = IS_BN
          ? '<i class="fa fa-globe"></i> <b>HTTPS Push:</b> কোনো FTP সার্ভার ছাড়াই রাউটার থেকে সরাসরি ওয়েব লিংকে <code>.rsc</code> স্ক্রিপ্ট পুশ করে (লোকাল রাউটারে <code>.backup</code> ও সেভ থাকে)।'
          : '<i class="fa fa-globe"></i> <b>HTTPS Push:</b> Pushes <code>.rsc</code> directly over Web without an FTP server (also saves a local <code>.backup</code> on router flash; for &gt;4KB configs use FTP).';
      }
    }
  }

  document.getElementById('ngw-ab-mode').addEventListener('change', function(){
    updateUploadModeHint();
    regenScript();
  });
  updateUploadModeHint();
  document.getElementById('ngw-ab-ros').addEventListener('change', regenScript);

  document.getElementById('ngw-ab-save-btn').addEventListener('click', function(){
    var payload = collectAutoBackupPayload();
    apiPost('save_config', payload).then(function(res){
      if (res && res.ok) {
        showToast(IS_BN ? 'সেটিংস সেভ ও স্ক্রিপ্ট আপডেট হয়েছে।' : 'Settings saved & script updated.');
        regenScript();
      } else {
        showToast(res && res.error ? res.error : 'Save failed.', true);
      }
    });
  });

  document.getElementById('ngw-ab-copy-token').addEventListener('click', function(){
    copyText(document.getElementById('ngw-ab-token').value);
  });
  document.getElementById('ngw-ab-rotate-token').addEventListener('click', function(){
    openModal(
      IS_BN ? 'টোকেন পরিবর্তন করুন' : 'Rotate Push Token',
      '<p style="margin:4px 0;">' + (IS_BN ? 'নতুন টোকেন তৈরি করলে পুরানো স্ক্রিপ্টের টোকেন আপডেট করতে হবে। এগোতে চান?' : 'Rotating the token invalidates old router backup scripts until updated. Continue?') + '</p>',
      [
        { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
        { label: IS_BN ? 'টোকেন বদলান' : 'Rotate Token', cls: 'ngw-bk-btn-danger', onClick: function(){
          apiPost('rotate_token', {}).then(function(res){
            closeModal();
            if (res && res.ok) {
              document.getElementById('ngw-ab-token').value = res.push_token;
              showToast(IS_BN ? 'নতুন টোকেন তৈরি হয়েছে।' : 'New push token generated.');
              regenScript();
            }
          });
        }}
      ]
    );
  });

  document.getElementById('ngw-ab-copy-script').addEventListener('click', function(){
    copyText(document.getElementById('ngw-ab-script').value);
  });

  document.getElementById('ngw-ab-install-btn').addEventListener('click', function(){
    var btn = this;
    var r = document.getElementById('ngw-ab-router').value;
    if (!r) {
      openModal(
        IS_BN ? 'রাউটার সিলেক্ট করুন' : 'Select a Router',
        '<p style="margin:4px 0;">' + (IS_BN ? 'অটো ব্যাকআপ চালু করার আগে অনুগ্রহ করে তালিকা থেকে একটি মাইক্রোটিক রাউটার বেছে নিন।' : 'Please choose a MikroTik router from the dropdown before clicking Enable Auto Backup.') + '</p>',
        [{ label: IS_BN ? 'ঠিক আছে' : 'OK', cls: 'ngw-bk-btn-primary', onClick: closeModal }]
      );
      return;
    }
    var msgEl = document.getElementById('ngw-ab-router-msg');
    msgEl.style.display = 'block';
    msgEl.style.color = '#60a5fa';
    msgEl.textContent = IS_BN ? 'রাউটারে স্ক্রিপ্ট ও শিডিউল সেট এবং যাচাই করা হচ্ছে...' : 'Pushing & verifying auto-backup script and schedule on router...';
    btn.disabled = true;

    var p = collectAutoBackupPayload();
    p.router_session = r;
    apiPost('install_schedule', p).then(function(res){
      btn.disabled = false;
      if (res && res.ok && !res.warning) {
        msgEl.style.color = '#10b981';
        msgEl.textContent = res.message;
        showToast(res.message);
        openModal(
          IS_BN ? 'অটো ব্যাকআপ সফলভাবে চালু হয়েছে' : 'Auto Backup Enabled & Verified',
          '<div style="padding:10px 12px;border-radius:8px;background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.35);margin-bottom:10px;">'
            + '<div style="font-weight:700;color:#10b981;margin-bottom:4px;"><i class="fa fa-check-circle"></i> ' + escHtml(res.message) + '</div>'
            + '<div style="font-size:12.5px;opacity:.9;">'
            + (IS_BN
                ? 'রাউটারের System → Script এবং System → Scheduler-এ <code>nextgan-auto-backup</code> যাচাই করা হয়েছে। প্রতিদিন <b>' + escHtml(res.schedule_time || '') + '</b>-এ অটোমেটিক ব্যাকআপ চলবে।'
                : 'Verified <code>nextgan-auto-backup</code> in MikroTik System → Script and System → Scheduler. Daily backup is scheduled at <b>' + escHtml(res.schedule_time || '') + '</b>.')
            + '</div></div>',
          [{ label: IS_BN ? 'ঠিক আছে' : 'Done', cls: 'ngw-bk-btn-success', onClick: closeModal }]
        );
      } else if (res && res.ok && res.warning) {
        msgEl.style.color = '#f59e0b';
        msgEl.textContent = res.warning;
        showToast(IS_BN ? 'শিডিউল সেট হয়েছে, তবে একটি সতর্কতা আছে!' : 'Installed with warning — please check URL!', true);
        openModal(
          IS_BN ? 'সতর্কতা: রাউটার URL যাচাই করুন' : 'Warning: Check Server Reachability',
          '<div style="padding:10px 12px;border-radius:8px;background:rgba(245,158,11,.14);border:1px solid rgba(245,158,11,.42);">'
            + '<div style="font-weight:700;color:#f59e0b;margin-bottom:6px;"><i class="fa fa-exclamation-triangle"></i> ' + (IS_BN ? 'স্ক্রিপ্ট ইনস্টল হয়েছে, তবে URL সতর্কতা রয়েছে' : 'Installed on Router with Reachability Warning') + '</div>'
            + '<div style="font-size:12.5px;line-height:1.5;">' + escHtml(res.warning) + '</div>'
            + '</div>',
          [{ label: IS_BN ? 'বুঝেছি' : 'Got It', cls: 'ngw-bk-btn-primary', onClick: closeModal }]
        );
      } else {
        var errTxt = (res && res.error) ? res.error : (IS_BN ? 'রাউটারে অটো ব্যাকআপ পুশ করা যায়নি।' : 'Failed to push auto-backup schedule to router.');
        msgEl.style.color = '#ef4444';
        msgEl.textContent = errTxt;
        showToast(errTxt, true);
        openModal(
          IS_BN ? 'সতর্কতা: অটো ব্যাকআপ পুশ ব্যর্থ হয়েছে' : 'Warning: Auto Backup Push Failed',
          '<div style="padding:10px 12px;border-radius:8px;background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.38);margin-bottom:8px;">'
            + '<div style="font-weight:700;color:#ef4444;margin-bottom:4px;"><i class="fa fa-times-circle"></i> ' + escHtml(errTxt) + '</div>'
            + '<div style="font-size:12px;opacity:.88;">'
            + (IS_BN
                ? 'টিপস: রাউটার অনলাইন আছে কিনা, API পারমিশন (write, policy, sensitive) চালু আছে কিনা দেখুন অথবা ডানদিকের স্ক্রিপ্টটি কপি করে সরাসরি Winbox New Terminal-এ পেস্ট করুন।'
                : 'Tip: Verify the router is online with API permissions (write, policy, sensitive), or copy the generated script on the right and paste it into Winbox New Terminal.')
            + '</div></div>',
          [{ label: IS_BN ? 'বন্ধ করুন' : 'Close', cls: 'ngw-bk-btn-danger', onClick: closeModal }]
        );
      }
    }).catch(function(){
      btn.disabled = false;
      var netErr = IS_BN ? 'সার্ভারের সাথে সংযোগ বিচ্ছিন্ন হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।' : 'Network/server error while configuring router.';
      msgEl.style.color = '#ef4444';
      msgEl.textContent = netErr;
      showToast(netErr, true);
      openModal(
        IS_BN ? 'সতর্কতা: সংযোগ ব্যর্থ' : 'Warning: Connection Error',
        '<p style="color:#ef4444;margin:4px 0;"><i class="fa fa-exclamation-triangle"></i> ' + escHtml(netErr) + '</p>',
        [{ label: IS_BN ? 'বন্ধ করুন' : 'Close', onClick: closeModal }]
      );
    });
  });

  document.getElementById('ngw-ab-pull-btn').addEventListener('click', function(){
    var r = document.getElementById('ngw-ab-router').value;
    if (!r) { showToast(IS_BN ? 'একটি রাউটার সিলেক্ট করুন।' : 'Select a router first.', true); return; }
    var msgEl = document.getElementById('ngw-ab-router-msg');
    msgEl.style.display = 'block';
    msgEl.style.color = '#60a5fa';
    msgEl.textContent = IS_BN ? 'রাউটার থেকে ব্যাকআপ নেওয়া হচ্ছে...' : 'Pulling backup from router...';
    apiPost('pull_backup_now', { router_session: r }).then(function(res){
      if (res && res.ok) {
        msgEl.style.color = '#10b981';
        msgEl.textContent = res.message;
        showToast(res.message);
        loadDir(currentPath);
      } else {
        msgEl.style.color = '#ef4444';
        msgEl.textContent = res && res.error ? res.error : 'Backup pull failed.';
        showToast(msgEl.textContent, true);
      }
    });
  });

  // Auto-sync live VPS URL into Base URL input immediately
  var liveBaseInit = detectLiveBaseUrl();
  if (liveBaseInit) {
    var baseIn = document.getElementById('ngw-ab-baseurl');
    if (baseIn) baseIn.value = liveBaseInit;
  }

  // Initial load (MikroTik-Backups root only — zero background timers)
  loadDir(BACKUP_ROOT);
})();
</script>
