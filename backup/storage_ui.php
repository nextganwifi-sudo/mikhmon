<?php
/**
 * NextGan Server -> Storage UI (/backup/storage_ui.php)
 * Rendered inside admin.php?id=server-storage (Super Admin or explicitly permitted Admin).
 * Features:
 *  - Ultra-compact single-line Disk Storage bar (Total • Used • Free)
 *  - Windows "This PC" style custom Folder Explorer (strictly under storage/, isolated from MikroTik Backups)
 *  - Users management tab (clean "+ Add User" modal allocating ONLY custom folders inside storage/)
 *  - PC Folder Mount (WebDAV + Web Portal) with automatic live VPS URL detection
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
$baseUrlInit = ngwVaultBaseUrl();
$diskInit = ngwVaultDiskStats();
$storageRootInit = ngwVaultStorageRootFolder();
$usedPctInit = min(100, max(0, (float)$diskInit['used_pct']));
$barColorInit = ($usedPctInit >= 85 ? '#ef4444' : ($usedPctInit >= 65 ? '#f59e0b' : '#3b82f6'));
?>
<style>
.ngw-st-wrap{padding:8px 10px 24px;max-width:1360px;margin:0 auto;}
.ngw-st-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;border-radius:10px;border:1px solid rgba(148,163,184,.22);background:rgba(15,23,42,.18);margin-bottom:10px;}
.ngw-st-title{display:flex;align-items:center;gap:8px;font-size:15.5px;font-weight:700;}
.ngw-st-disk-mini{display:inline-flex;flex-wrap:wrap;align-items:center;gap:7px;padding:4px 10px;border-radius:8px;border:1px solid rgba(148,163,184,.24);background:rgba(148,163,184,.08);font-size:11.5px;line-height:1.25;}
.ngw-st-disk-mini .dk-sep{opacity:.4;}
.ngw-st-disk-mini .dk-lbl{opacity:.72;font-weight:500;}
.ngw-st-disk-mini .dk-val{font-weight:700;}
.ngw-st-disk-bar{width:54px;height:5px;border-radius:99px;background:rgba(148,163,184,.24);overflow:hidden;display:inline-block;vertical-align:middle;}
.ngw-st-disk-fill{display:block;height:100%;border-radius:99px;transition:width .25s ease;}
.ngw-st-tabs{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px;border-bottom:1px solid rgba(148,163,184,.2);padding-bottom:8px;}
.ngw-st-tab{border:1px solid rgba(148,163,184,.25);background:transparent;color:inherit;padding:6px 13px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:6px;transition:all .15s ease;}
.ngw-st-tab:hover{background:rgba(59,130,246,.12);border-color:rgba(59,130,246,.45);}
.ngw-st-tab.active{background:#2563eb;color:#fff !important;border-color:#2563eb;}
.ngw-st-panel{display:none;}
.ngw-st-panel.active{display:block;}
.ngw-st-card{border:1px solid rgba(148,163,184,.22);border-radius:10px;padding:12px 14px;margin-bottom:12px;background:rgba(148,163,184,.04);}
.ngw-st-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;}
.ngw-st-btnrow{display:flex;flex-wrap:wrap;align-items:center;gap:6px;}
.ngw-st-btn{border:1px solid rgba(148,163,184,.28);background:rgba(148,163,184,.12);color:inherit;padding:6px 11px;border-radius:7px;cursor:pointer;font-size:12.5px;font-weight:600;display:inline-flex;align-items:center;gap:5px;text-decoration:none !important;line-height:1.25;}
.ngw-st-btn:hover{background:rgba(148,163,184,.22);}
.ngw-st-btn-primary{background:#2563eb;border-color:#2563eb;color:#fff !important;}
.ngw-st-btn-primary:hover{background:#1d4ed8;}
.ngw-st-btn-success{background:#059669;border-color:#059669;color:#fff !important;}
.ngw-st-btn-success:hover{background:#047857;}
.ngw-st-btn-danger{background:#dc2626;border-color:#dc2626;color:#fff !important;}
.ngw-st-btn-danger:hover{background:#b91c1c;}
.ngw-st-btn-sm{padding:4px 8px;font-size:11.5px;}
.ngw-st-btn-active{background:#2563eb !important;border-color:#2563eb !important;color:#fff !important;}
.ngw-st-crumb{display:flex;flex-wrap:wrap;align-items:center;gap:4px;font-size:12.5px;padding:6px 10px;border-radius:7px;background:rgba(148,163,184,.09);margin-bottom:10px;}
.ngw-st-crumb a{color:inherit;font-weight:600;text-decoration:none;padding:2px 6px;border-radius:4px;}
.ngw-st-crumb a:hover{background:rgba(59,130,246,.18);}
.ngw-st-dropzone{border:1.5px dashed rgba(148,163,184,.36);border-radius:8px;padding:8px 12px;text-align:center;font-size:12px;margin-bottom:10px;cursor:pointer;transition:all .15s ease;opacity:.86;}
.ngw-st-dropzone.dragover{border-color:#3b82f6;background:rgba(59,130,246,.14);opacity:1;}
/* This PC Desktop Grid View */
.ngw-pc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(158px,1fr));gap:10px;}
.ngw-pc-tile{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:16px 10px 12px;border-radius:10px;border:1px solid rgba(148,163,184,.22);background:rgba(148,163,184,.05);cursor:pointer;transition:transform .12s ease,border-color .15s ease,background .15s ease;user-select:none;}
.ngw-pc-tile:hover{border-color:rgba(59,130,246,.55);background:rgba(59,130,246,.10);transform:translateY(-1px);}
.ngw-pc-icon{font-size:34px;line-height:1;margin-bottom:8px;}
.ngw-pc-icon.folder{color:#f59e0b;}
.ngw-pc-icon.file{color:#60a5fa;}
.ngw-pc-name{font-size:12.5px;font-weight:600;word-break:break-word;max-width:100%;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.ngw-pc-meta{font-size:11px;opacity:.68;margin-top:3px;}
.ngw-pc-actions{display:flex;gap:4px;margin-top:8px;opacity:.88;}
.ngw-pc-tile:hover .ngw-pc-actions{opacity:1;}
.ngw-pc-actbtn{border:1px solid rgba(148,163,184,.28);background:rgba(15,23,42,.25);color:inherit;border-radius:5px;padding:3px 6px;font-size:11px;cursor:pointer;text-decoration:none !important;display:inline-flex;align-items:center;}
.ngw-pc-actbtn:hover{background:#2563eb;border-color:#2563eb;color:#fff !important;}
.ngw-pc-actbtn.del:hover{background:#dc2626;border-color:#dc2626;color:#fff !important;}
.ngw-st-table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
.ngw-st-table{width:100%;border-collapse:collapse;font-size:12.5px;}
.ngw-st-table th,.ngw-st-table td{padding:7px 8px;border-bottom:1px solid rgba(148,163,184,.16);text-align:left;vertical-align:middle;}
.ngw-st-table th{font-size:11.5px;text-transform:uppercase;letter-spacing:.03em;opacity:.76;white-space:nowrap;}
.ngw-st-table tr:hover td{background:rgba(148,163,184,.07);}
.ngw-st-item-link{display:inline-flex;align-items:center;gap:7px;color:inherit;text-decoration:none;font-weight:600;cursor:pointer;word-break:break-word;}
.ngw-st-item-link:hover{color:#3b82f6;}
.ngw-st-grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;}
.ngw-st-field{margin-bottom:9px;}
.ngw-st-field label{display:block;font-size:12px;font-weight:600;margin-bottom:4px;opacity:.88;}
.ngw-st-input,.ngw-st-select{width:100%;box-sizing:border-box;padding:7px 9px;border-radius:7px;border:1px solid rgba(148,163,184,.3);background:rgba(15,23,42,.15);color:inherit;font-size:13px;}
.ngw-st-copyrow{display:flex;gap:6px;align-items:center;}
.ngw-st-copyrow .ngw-st-input{flex:1;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;}
.ngw-st-step-num{display:inline-flex;align-items:center;justify-content:center;width:21px;height:21px;border-radius:6px;background:#2563eb;color:#fff;font-size:11px;font-weight:700;flex-shrink:0;}
.ngw-st-step-hd{display:flex;align-items:center;gap:8px;font-size:13.5px;font-weight:700;margin:0 0 8px;}
.ngw-st-note{font-size:12px;padding:8px 10px;border-radius:7px;border-left:3px solid #3b82f6;background:rgba(59,130,246,.09);margin-bottom:10px;line-height:1.45;}
.ngw-st-checkrow{display:flex;flex-wrap:wrap;gap:14px;margin:8px 0 6px;font-size:12.5px;}
.ngw-st-checkrow label{display:inline-flex;align-items:center;gap:6px;cursor:pointer;margin:0;font-weight:500;}
.ngw-st-folder-badge{display:inline-flex;align-items:center;gap:5px;padding:3px 8px;border-radius:6px;border:1px solid rgba(245,158,11,.35);background:rgba(245,158,11,.12);color:#fbbf24;font-size:12px;font-weight:600;cursor:pointer;}
body[data-ngw-theme="light"] .ngw-st-folder-badge{color:#b45309;background:rgba(245,158,11,.14);}
.ngw-st-toast{position:fixed;right:16px;bottom:16px;z-index:9999;padding:9px 14px;border-radius:8px;font-size:13px;font-weight:600;color:#fff;background:#1e293b;box-shadow:0 10px 28px rgba(0,0,0,.35);display:none;max-width:360px;}
.ngw-st-toast.ok{background:#059669;}
.ngw-st-toast.err{background:#dc2626;}
.ngw-st-modal-bg{position:fixed;inset:0;background:rgba(2,6,23,.68);z-index:9998;display:none;align-items:center;justify-content:center;padding:14px;}
.ngw-st-modal-bg.open{display:flex;}
.ngw-st-modal{width:100%;max-width:560px;max-height:88vh;display:flex;flex-direction:column;border-radius:12px;border:1px solid rgba(148,163,184,.28);background:#0f172a;color:#f1f5f9;box-shadow:0 24px 60px rgba(0,0,0,.55);overflow:hidden;}
body[data-ngw-theme="light"] .ngw-st-modal{background:#ffffff;color:#0f172a;}
.ngw-st-modal-hd{display:flex;align-items:center;justify-content:space-between;padding:11px 14px;border-bottom:1px solid rgba(148,163,184,.2);font-weight:700;font-size:14px;}
.ngw-st-modal-bd{padding:12px 14px;overflow:auto;flex:1;}
.ngw-st-modal-ft{display:flex;justify-content:flex-end;gap:8px;padding:10px 14px;border-top:1px solid rgba(148,163,184,.2);}
.ngw-st-code{margin:0;white-space:pre-wrap;word-break:break-word;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;line-height:1.45;background:rgba(148,163,184,.10);padding:10px;border-radius:8px;max-height:55vh;overflow:auto;}
@media (max-width:860px){
  .ngw-st-grid2{grid-template-columns:1fr;}
  .ngw-st-wrap{padding:6px 6px 20px;}
  .ngw-st-hide-sm{display:none;}
  .ngw-pc-grid{grid-template-columns:repeat(auto-fill,minmax(132px,1fr));}
}
</style>

<div class="ngw-st-wrap" id="ngw-storage-app">
  <div class="ngw-st-head">
    <div class="ngw-st-title">
      <i class="fa fa-folder-open" style="color:#f59e0b;"></i>
      <span><?= $isBn ? 'সার্ভার স্টোরেজ' : 'Server Storage'; ?></span>
    </div>
    <div class="ngw-st-disk-mini" title="<?= $isBn ? 'সার্ভার ডিস্ক স্টোরেজ' : 'Server Disk Storage'; ?>">
      <i class="fa fa-hdd-o" style="color:#60a5fa;"></i>
      <span><span class="dk-lbl"><?= $isBn ? 'মোট' : 'Total'; ?>:</span> <span class="dk-val" id="ngw-st-disk-total"><?= htmlspecialchars($diskInit['total_human'], ENT_QUOTES, 'UTF-8'); ?></span></span>
      <span class="dk-sep">•</span>
      <span><span class="dk-lbl"><?= $isBn ? 'ব্যবহৃত' : 'Used'; ?>:</span> <span class="dk-val" id="ngw-st-disk-used"><?= htmlspecialchars($diskInit['used_human'], ENT_QUOTES, 'UTF-8'); ?></span></span>
      <span class="ngw-st-disk-bar" title="<?= $usedPctInit; ?>%">
        <span class="ngw-st-disk-fill" id="ngw-st-disk-bar" style="width:<?= $usedPctInit; ?>%;background:<?= $barColorInit; ?>;"></span>
      </span>
      <span class="dk-sep">•</span>
      <span><span class="dk-lbl"><?= $isBn ? 'ফ্রি' : 'Free'; ?>:</span> <span class="dk-val" id="ngw-st-disk-free" style="color:#10b981;"><?= htmlspecialchars($diskInit['free_human'], ENT_QUOTES, 'UTF-8'); ?></span></span>
    </div>
  </div>

  <div class="ngw-st-tabs" role="tablist">
    <button type="button" class="ngw-st-tab active" data-tab="folders"><i class="fa fa-desktop"></i> <?= $isBn ? 'ফোল্ডার (This PC)' : 'Folders (This PC)'; ?></button>
    <button type="button" class="ngw-st-tab" data-tab="users"><i class="fa fa-users"></i> <?= $isBn ? 'ইউজার' : 'Users'; ?></button>
    <button type="button" class="ngw-st-tab" data-tab="mount"><i class="fa fa-plug"></i> <?= $isBn ? 'পিসি ফোল্ডার মাউন্ট' : 'PC Folder Mount'; ?></button>
  </div>

  <!-- TAB 1: THIS PC STYLE FOLDER EXPLORER (STRICTLY CONFINED TO storage/) -->
  <div class="ngw-st-panel active" id="ngw-st-tab-folders">
    <div class="ngw-st-card">
      <div class="ngw-st-toolbar">
        <div class="ngw-st-btnrow">
          <button type="button" class="ngw-st-btn ngw-st-btn-primary" id="ngw-st-mkdir-btn"><i class="fa fa-folder"></i> <?= $isBn ? 'নতুন ফোল্ডার' : 'New Folder'; ?></button>
          <button type="button" class="ngw-st-btn ngw-st-btn-success" id="ngw-st-upload-btn"><i class="fa fa-upload"></i> <?= $isBn ? 'ফাইল আপলোড' : 'Upload Files'; ?></button>
          <input type="file" id="ngw-st-file-input" multiple style="display:none;" />
          <button type="button" class="ngw-st-btn" id="ngw-st-zip-btn"><i class="fa fa-file-archive-o"></i> <?= $isBn ? 'ফোল্ডার ZIP' : 'Folder ZIP'; ?></button>
        </div>
        <div class="ngw-st-btnrow">
          <button type="button" class="ngw-st-btn ngw-st-btn-danger" id="ngw-st-del-sel-btn" style="display:none;"><i class="fa fa-trash"></i> <?= $isBn ? 'সিলেক্টেড ডিলিট' : 'Delete Selected'; ?></button>
          <button type="button" class="ngw-st-btn ngw-st-btn-sm ngw-st-btn-active" id="ngw-st-view-grid" title="<?= $isBn ? 'গ্রিড ভিউ (This PC)' : 'Grid View (This PC)'; ?>"><i class="fa fa-th-large"></i></button>
          <button type="button" class="ngw-st-btn ngw-st-btn-sm" id="ngw-st-view-list" title="<?= $isBn ? 'লিস্ট ভিউ' : 'List View'; ?>"><i class="fa fa-list"></i></button>
          <button type="button" class="ngw-st-btn ngw-st-btn-sm" id="ngw-st-refresh-btn" title="<?= $isBn ? 'রিফ্রেশ' : 'Refresh'; ?>"><i class="fa fa-refresh"></i></button>
        </div>
      </div>

      <div class="ngw-st-crumb" id="ngw-st-crumb"></div>

      <div class="ngw-st-dropzone" id="ngw-st-dropzone">
        <i class="fa fa-cloud-upload"></i>
        <?= $isBn ? 'যেকোনো ফাইল এখানে ড্র্যাগ-অ্যান্ড-ড্রপ করুন অথবা ক্লিক করে আপলোড করুন (সর্বোচ্চ 100 MB/ফাইল)' : 'Drag & drop files here or click to upload (max 100 MB per file)'; ?>
        <div id="ngw-st-upload-status" style="margin-top:4px;font-weight:600;display:none;"></div>
      </div>

      <!-- This PC Grid Container -->
      <div id="ngw-st-grid-view" class="ngw-pc-grid"></div>

      <!-- Compact List View Container -->
      <div id="ngw-st-list-view" class="ngw-st-table-wrap" style="display:none;">
        <table class="ngw-st-table">
          <thead>
            <tr>
              <th style="width:28px;"><input type="checkbox" id="ngw-st-check-all" /></th>
              <th><?= $isBn ? 'নাম' : 'Name'; ?></th>
              <th style="width:95px;"><?= $isBn ? 'সাইজ' : 'Size'; ?></th>
              <th class="ngw-st-hide-sm" style="width:140px;"><?= $isBn ? 'সময়' : 'Modified'; ?></th>
              <th style="width:165px;text-align:right;"><?= $isBn ? 'অ্যাকশন' : 'Actions'; ?></th>
            </tr>
          </thead>
          <tbody id="ngw-st-tbody">
            <tr><td colspan="5" style="text-align:center;padding:18px;opacity:.7;"><?= $isBn ? 'লোড হচ্ছে...' : 'Loading...'; ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- TAB 2: USERS (ADD USER + CUSTOM FOLDER ALLOCATION ONLY — ZERO MIKROTIK BACKUP ACCESS) -->
  <div class="ngw-st-panel" id="ngw-st-tab-users">
    <div class="ngw-st-card">
      <div class="ngw-st-toolbar">
        <div>
          <h4 style="margin:0;font-size:14.5px;"><i class="fa fa-users" style="color:#3b82f6;"></i> <?= $isBn ? 'ইউজার' : 'Users'; ?></h4>
          <div style="font-size:11.5px;opacity:.75;margin-top:2px;">
            <?= $isBn
              ? 'প্রতিটি ইউজার শুধুমাত্র তার জন্য নির্ধারিত কাস্টম ফোল্ডারেই ঢুকতে পারবে (মাইক্রোটিক ব্যাকআপে কোনো অ্যাক্সেস নেই)।'
              : 'Each user can access ONLY their allocated custom folder inside Storage (zero access to MikroTik Backups).'; ?>
          </div>
        </div>
        <div class="ngw-st-btnrow">
          <button type="button" class="ngw-st-btn ngw-st-btn-primary" id="ngw-st-add-user-btn"><i class="fa fa-user-plus"></i> <?= $isBn ? 'অ্যাড ইউজার' : 'Add User'; ?></button>
          <button type="button" class="ngw-st-btn ngw-st-btn-sm" id="ngw-st-usr-refresh-btn" title="Refresh"><i class="fa fa-refresh"></i></button>
        </div>
      </div>

      <div class="ngw-st-table-wrap">
        <table class="ngw-st-table">
          <thead>
            <tr>
              <th><?= $isBn ? 'ইউজারনেম' : 'Username'; ?></th>
              <th><?= $isBn ? 'নির্ধারিত ফোল্ডার' : 'Allocated Folder'; ?></th>
              <th><?= $isBn ? 'ব্যবহার / কোটা' : 'Usage / Quota'; ?></th>
              <th class="ngw-st-hide-sm"><?= $isBn ? 'অনুমতি' : 'Permissions'; ?></th>
              <th style="text-align:right;"><?= $isBn ? 'অ্যাকশন' : 'Actions'; ?></th>
            </tr>
          </thead>
          <tbody id="ngw-st-usr-tbody">
            <tr><td colspan="5" style="text-align:center;padding:18px;opacity:.7;"><?= $isBn ? 'কোনো ইউজার নেই।' : 'No users yet.'; ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- TAB 3: PC FOLDER MOUNT (AUTO-DETECTED LIVE VPS URL) -->
  <div class="ngw-st-panel" id="ngw-st-tab-mount">
    <div class="ngw-st-note">
      <i class="fa fa-globe"></i>
      <?= $isBn
        ? 'আপনার সার্ভারের ডোমেইন / IP স্বয়ংক্রিয়ভাবে ডিটেক্ট হয়েছে (<b id="ngw-st-live-origin-lbl">' . htmlspecialchars($baseUrlInit, ENT_QUOTES, 'UTF-8') . '</b>)। যেকোনো পিসি বা ব্রাউজার থেকে এই লিংকে লগইন করলে ইউজার সরাসরি তার নির্ধারিত কাস্টম ফোল্ডারটি This PC-এর মতো দেখতে পারবে।'
        : 'Your VPS domain / IP is auto-detected (<b id="ngw-st-live-origin-lbl">' . htmlspecialchars($baseUrlInit, ENT_QUOTES, 'UTF-8') . '</b>). Signing in from any PC or browser opens only that user\'s allocated custom folder.'; ?>
    </div>

    <div class="ngw-st-grid2">
      <div class="ngw-st-card">
        <div class="ngw-st-step-hd">
          <span class="ngw-st-step-num">1</span>
          <span><?= $isBn ? 'অটো-ডিটেক্টেড সার্ভার লিংক' : 'Auto-Detected Server Links'; ?></span>
        </div>

        <div class="ngw-st-field">
          <label><?= $isBn ? 'পিসি ফোল্ডার লিংক (WebDAV URL)' : 'PC Folder Mount URL (WebDAV)'; ?></label>
          <div class="ngw-st-copyrow">
            <input type="text" class="ngw-st-input" id="ngw-st-wd-url" readonly value="<?= htmlspecialchars($baseUrlInit . '/backup/webdav.php', ENT_QUOTES, 'UTF-8'); ?>" />
            <button type="button" class="ngw-st-btn ngw-st-btn-sm" data-copy-target="ngw-st-wd-url" title="Copy"><i class="fa fa-copy"></i></button>
          </div>
        </div>

        <div class="ngw-st-field">
          <label><?= $isBn ? 'ওয়েব স্টোরেজ পোর্টাল (যেকোনো ব্রাউজার)' : 'Web Storage Portal (Any Browser)'; ?></label>
          <div class="ngw-st-copyrow">
            <input type="text" class="ngw-st-input" id="ngw-st-portal-url" readonly value="<?= htmlspecialchars($baseUrlInit . '/backup/portal.php', ENT_QUOTES, 'UTF-8'); ?>" />
            <button type="button" class="ngw-st-btn ngw-st-btn-sm" data-copy-target="ngw-st-portal-url" title="Copy"><i class="fa fa-copy"></i></button>
            <a href="./backup/portal.php" target="_blank" rel="noopener" class="ngw-st-btn ngw-st-btn-sm" title="<?= $isBn ? 'পোর্টাল খুলুন' : 'Open Portal'; ?>"><i class="fa fa-external-link"></i></a>
          </div>
        </div>

        <div class="ngw-st-btnrow">
          <button type="button" class="ngw-st-btn ngw-st-btn-primary ngw-st-btn-sm" id="ngw-st-goto-users">
            <i class="fa fa-user-plus"></i> <?= $isBn ? 'ইউজার তৈরি / দেখুন' : 'Manage Users'; ?>
          </button>
        </div>
      </div>

      <div class="ngw-st-card">
        <div class="ngw-st-step-hd">
          <span class="ngw-st-step-num">2</span>
          <span><?= $isBn ? 'পিসিতে লোকাল ড্রাইভ (This PC) হিসেবে যুক্ত করুন' : 'Connect as a Local Drive (This PC)'; ?></span>
        </div>

        <div style="font-size:12.5px;line-height:1.55;">
          <p style="margin:0 0 8px;"><b>Windows 10 / 11 (This PC → Map Network Drive):</b><br/>
          <?= $isBn
            ? 'This PC খুলুন → <b>Map network drive</b> → ড্রাইভ (যেমন <b>Z:</b>) → Folder ঘরে উপরের <b>WebDAV URL</b> পেস্ট করুন → <b>Connect using different credentials</b> টিক দিয়ে ইউজারের Username ও Password দিন।'
            : 'Open This PC → <b>Map network drive</b> → pick drive letter (e.g. <b>Z:</b>) → paste the <b>WebDAV URL</b> → check <b>Connect using different credentials</b> → enter User username & password.'; ?></p>

          <p style="margin:0 0 4px;"><b><?= $isBn ? 'Windows ১-ক্লিক কমান্ড (CMD):' : 'Windows Quick Command (CMD):'; ?></b></p>
          <div class="ngw-st-copyrow" style="margin-bottom:8px;">
            <input type="text" class="ngw-st-input" id="ngw-st-wd-cmd" readonly value='net use Z: "<?= htmlspecialchars($baseUrlInit . '/backup/webdav.php', ENT_QUOTES, 'UTF-8'); ?>" /user:USERNAME PASSWORD /persistent:yes' />
            <button type="button" class="ngw-st-btn ngw-st-btn-sm" data-copy-target="ngw-st-wd-cmd" title="Copy"><i class="fa fa-copy"></i></button>
          </div>

          <p style="margin:0 0 8px;"><b>macOS Finder:</b><br/>
          <?= $isBn
            ? 'Finder-এ <code>Cmd + K</code> চাপুন → WebDAV URL পেস্ট করুন → Connect → Username ও Password দিন।'
            : 'Press <code>Cmd + K</code> in Finder → paste the WebDAV URL → Connect → enter credentials.'; ?></p>

          <p style="margin:0;"><b>RaiDrive:</b><br/>
          <?= $isBn
            ? 'RaiDrive-এ <b>Add → NAS → WebDAV</b> → আপনার ডোমেইন, Path: <code>/backup/webdav.php</code> এবং Username/Password দিলেই This PC-তে ড্রাইভ হিসেবে চলে আসবে।'
            : 'In RaiDrive click <b>Add → NAS → WebDAV</b> → enter domain, path <code>/backup/webdav.php</code>, and User credentials to mount as a local drive.'; ?></p>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Embedded Modal (Add/Edit User, New Folder, Rename, Preview, Confirm) -->
<div class="ngw-st-modal-bg" id="ngw-st-modal-bg">
  <div class="ngw-st-modal">
    <div class="ngw-st-modal-hd">
      <span id="ngw-st-modal-title">Modal</span>
      <button type="button" class="ngw-st-btn ngw-st-btn-sm" id="ngw-st-modal-close"><i class="fa fa-times"></i></button>
    </div>
    <div class="ngw-st-modal-bd" id="ngw-st-modal-body"></div>
    <div class="ngw-st-modal-ft" id="ngw-st-modal-footer"></div>
  </div>
</div>

<div class="ngw-st-toast" id="ngw-st-toast"></div>

<script>
(function(){
  var CSRF = <?= json_encode($vaultCsrf); ?>;
  var IS_BN = <?= $isBn ? 'true' : 'false'; ?>;
  var STORAGE_ROOT = <?= json_encode($storageRootInit); ?>;
  var API_URL = './backup/api.php';
  var currentPath = STORAGE_ROOT;
  var viewMode = 'grid'; // Default: Windows "This PC" style folder grid
  var lastItems = [];
  var usersLoaded = false;
  var cachedUsers = [];
  var cachedFolders = [];

  function detectLiveBaseUrl() {
    try {
      if (window.location && window.location.origin && /^https?:\/\//i.test(window.location.origin)) {
        return window.location.origin.replace(/\/+$/, '');
      }
    } catch (e) {}
    return '';
  }

  function applyAutoUrls(baseUrl) {
    if (!baseUrl) return;
    var dav = baseUrl + '/backup/webdav.php';
    var portal = baseUrl + '/backup/portal.php';
    var cmd = 'net use Z: "' + dav + '" /user:USERNAME PASSWORD /persistent:yes';
    var elLbl = document.getElementById('ngw-st-live-origin-lbl');
    var elDav = document.getElementById('ngw-st-wd-url');
    var elPor = document.getElementById('ngw-st-portal-url');
    var elCmd = document.getElementById('ngw-st-wd-cmd');
    if (elLbl) elLbl.textContent = baseUrl;
    if (elDav) elDav.value = dav;
    if (elPor) elPor.value = portal;
    if (elCmd) elCmd.value = cmd;
  }

  function escHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
  }

  var toastTimer = null;
  function showToast(msg, isErr) {
    var el = document.getElementById('ngw-st-toast');
    if (!el) return;
    el.textContent = msg;
    el.className = 'ngw-st-toast ' + (isErr ? 'err' : 'ok');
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
    document.getElementById('ngw-st-modal-title').textContent = title;
    document.getElementById('ngw-st-modal-body').innerHTML = bodyHtml;
    var ft = document.getElementById('ngw-st-modal-footer');
    ft.innerHTML = '';
    (footerButtons || []).forEach(function(btn){
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'ngw-st-btn ' + (btn.cls || '');
      b.textContent = btn.label;
      b.addEventListener('click', btn.onClick);
      ft.appendChild(b);
    });
    document.getElementById('ngw-st-modal-bg').classList.add('open');
  }
  function closeModal() {
    document.getElementById('ngw-st-modal-bg').classList.remove('open');
  }
  document.getElementById('ngw-st-modal-close').addEventListener('click', closeModal);
  document.getElementById('ngw-st-modal-bg').addEventListener('click', function(e){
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

  function updateDiskMeter(disk) {
    if (!disk) return;
    var elT = document.getElementById('ngw-st-disk-total');
    var elU = document.getElementById('ngw-st-disk-used');
    var elF = document.getElementById('ngw-st-disk-free');
    var elBar = document.getElementById('ngw-st-disk-bar');
    if (elT && disk.total_human) elT.textContent = disk.total_human;
    if (elU && disk.used_human) elU.textContent = disk.used_human;
    if (elF && disk.free_human) elF.textContent = disk.free_human;
    if (elBar && disk.used_pct != null) {
      var pct = Math.min(100, Math.max(0, Number(disk.used_pct) || 0));
      elBar.style.width = pct + '%';
      elBar.style.background = pct >= 85 ? '#ef4444' : (pct >= 65 ? '#f59e0b' : '#3b82f6');
    }
  }

  // Tabs switching
  var tabBtns = document.querySelectorAll('#ngw-storage-app .ngw-st-tab');
  function switchTab(t) {
    tabBtns.forEach(function(b){ b.classList.toggle('active', b.getAttribute('data-tab') === t); });
    document.querySelectorAll('#ngw-storage-app .ngw-st-panel').forEach(function(p){
      p.classList.toggle('active', p.id === 'ngw-st-tab-' + t);
    });
    if (t === 'users') {
      loadUsersAndFolders();
    }
  }
  tabBtns.forEach(function(btn){
    btn.addEventListener('click', function(){ switchTab(this.getAttribute('data-tab')); });
  });
  var gotoUsersBtn = document.getElementById('ngw-st-goto-users');
  if (gotoUsersBtn) {
    gotoUsersBtn.addEventListener('click', function(){ switchTab('users'); });
  }

  // Copy buttons
  document.querySelectorAll('#ngw-storage-app button[data-copy-target]').forEach(function(b){
    b.addEventListener('click', function(){
      var target = document.getElementById(this.getAttribute('data-copy-target'));
      if (target) copyText(target.value);
    });
  });

  // View mode toggle (This PC Grid vs List)
  var btnGrid = document.getElementById('ngw-st-view-grid');
  var btnList = document.getElementById('ngw-st-view-list');
  function setViewMode(mode) {
    viewMode = (mode === 'list') ? 'list' : 'grid';
    btnGrid.classList.toggle('ngw-st-btn-active', viewMode === 'grid');
    btnList.classList.toggle('ngw-st-btn-active', viewMode === 'list');
    document.getElementById('ngw-st-grid-view').style.display = (viewMode === 'grid') ? 'grid' : 'none';
    document.getElementById('ngw-st-list-view').style.display = (viewMode === 'list') ? 'block' : 'none';
    renderItems(lastItems);
  }
  btnGrid.addEventListener('click', function(){ setViewMode('grid'); });
  btnList.addEventListener('click', function(){ setViewMode('list'); });

  // Confine path strictly inside STORAGE_ROOT
  function normalizeStoragePath(p) {
    p = String(p || '').replace(/^\/+|\/+$/g, '');
    if (!p || p === STORAGE_ROOT) return STORAGE_ROOT;
    if (p.indexOf(STORAGE_ROOT + '/') === 0) return p;
    return STORAGE_ROOT + '/' + p;
  }

  function renderBreadcrumb(path) {
    var el = document.getElementById('ngw-st-crumb');
    var norm = normalizeStoragePath(path);
    var html = '<a href="javascript:void(0)" data-nav="' + escHtml(STORAGE_ROOT) + '"><i class="fa fa-desktop"></i> This PC</a>';
    if (norm.length > STORAGE_ROOT.length + 1) {
      var sub = norm.slice(STORAGE_ROOT.length + 1);
      var parts = sub.split('/');
      var acc = STORAGE_ROOT;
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
    var checked = document.querySelectorAll('.ngw-st-row-chk:checked').length;
    document.getElementById('ngw-st-del-sel-btn').style.display = checked > 0 ? 'inline-flex' : 'none';
  }

  function renderItems(items) {
    var gridEl = document.getElementById('ngw-st-grid-view');
    var tbody = document.getElementById('ngw-st-tbody');
    document.getElementById('ngw-st-check-all').checked = false;
    updateDelSelVisibility();

    if (!items || !items.length) {
      var emptyMsg = IS_BN ? 'এই ফোল্ডারটি খালি। "নতুন ফোল্ডার" বা "ফাইল আপলোড" দিয়ে শুরু করুন।' : 'This folder is empty. Click "New Folder" or "Upload Files" to get started.';
      gridEl.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:28px 12px;opacity:.72;font-size:13px;"><i class="fa fa-folder-open-o" style="font-size:26px;display:block;margin-bottom:6px;"></i>' + emptyMsg + '</div>';
      tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:22px;opacity:.72;">' + emptyMsg + '</td></tr>';
      return;
    }

    // 1) Render This PC Grid View
    var gHtml = '';
    items.forEach(function(it){
      var isDir = it.type === 'dir';
      var openType = isDir ? 'dir' : (it.previewable ? 'preview' : 'file');
      var iconHtml = isDir
        ? '<i class="fa fa-folder ngw-pc-icon folder"></i>'
        : '<i class="fa fa-file-o ngw-pc-icon file"></i>';
      var metaText = isDir ? (IS_BN ? 'ফোল্ডার' : 'Folder') : it.size_human;
      var dlHref = isDir
        ? (API_URL + '?scope=admin&action=download_zip&path=' + encodeURIComponent(it.path))
        : (API_URL + '?scope=admin&action=download&path=' + encodeURIComponent(it.path));
      var dlTitle = isDir ? 'ZIP' : 'Download';
      var dlIcon = isDir ? 'fa-file-archive-o' : 'fa-download';

      gHtml += '<div class="ngw-pc-tile" data-open-type="' + openType + '" data-path="' + escHtml(it.path) + '">'
        + iconHtml
        + '<div class="ngw-pc-name" title="' + escHtml(it.name) + '">' + escHtml(it.name) + '</div>'
        + '<div class="ngw-pc-meta">' + escHtml(metaText) + '</div>'
        + '<div class="ngw-pc-actions">'
        + '<a class="ngw-pc-actbtn" href="' + dlHref + '" title="' + dlTitle + '" data-stop="1"><i class="fa ' + dlIcon + '"></i></a>'
        + '<button type="button" class="ngw-pc-actbtn" data-act="rename" data-path="' + escHtml(it.path) + '" data-name="' + escHtml(it.name) + '" title="Rename"><i class="fa fa-pencil"></i></button>'
        + '<button type="button" class="ngw-pc-actbtn del" data-act="delete" data-path="' + escHtml(it.path) + '" data-name="' + escHtml(it.name) + '" title="Delete"><i class="fa fa-trash"></i></button>'
        + '</div>'
        + '</div>';
    });
    gridEl.innerHTML = gHtml;

    gridEl.querySelectorAll('.ngw-pc-tile').forEach(function(tile){
      tile.addEventListener('click', function(e){
        if (e.target.closest('button[data-act]') || e.target.closest('a[data-stop]')) return;
        var tp = this.getAttribute('data-open-type');
        var p = this.getAttribute('data-path');
        if (tp === 'dir') loadDir(p);
        else if (tp === 'preview') previewFile(p);
        else window.location.href = API_URL + '?scope=admin&action=download&path=' + encodeURIComponent(p);
      });
    });
    gridEl.querySelectorAll('button[data-act]').forEach(function(b){
      b.addEventListener('click', function(e){
        e.stopPropagation();
        var act = this.getAttribute('data-act');
        var p = this.getAttribute('data-path');
        var n = this.getAttribute('data-name');
        if (act === 'rename') openRenameModal(p, n);
        else if (act === 'delete') confirmDelete([p], n);
      });
    });

    // 2) Render List View
    var rows = '';
    items.forEach(function(it){
      var isDir = it.type === 'dir';
      var icon = isDir ? '<i class="fa fa-folder" style="color:#f59e0b;"></i>' : '<i class="fa fa-file-o" style="color:#60a5fa;"></i>';
      var acts = '';
      if (!isDir && it.previewable) {
        acts += '<button type="button" class="ngw-st-btn ngw-st-btn-sm" data-act="preview" data-path="' + escHtml(it.path) + '" title="Preview"><i class="fa fa-eye"></i></button> ';
      }
      if (isDir) {
        acts += '<a class="ngw-st-btn ngw-st-btn-sm" href="' + API_URL + '?scope=admin&action=download_zip&path=' + encodeURIComponent(it.path) + '" title="Download ZIP"><i class="fa fa-file-archive-o"></i></a> ';
      } else {
        acts += '<a class="ngw-st-btn ngw-st-btn-sm" href="' + API_URL + '?scope=admin&action=download&path=' + encodeURIComponent(it.path) + '" title="Download"><i class="fa fa-download"></i></a> ';
      }
      acts += '<button type="button" class="ngw-st-btn ngw-st-btn-sm" data-act="rename" data-path="' + escHtml(it.path) + '" data-name="' + escHtml(it.name) + '" title="Rename"><i class="fa fa-pencil"></i></button> ';
      acts += '<button type="button" class="ngw-st-btn ngw-st-btn-sm ngw-st-btn-danger" data-act="delete" data-path="' + escHtml(it.path) + '" data-name="' + escHtml(it.name) + '" title="Delete"><i class="fa fa-trash"></i></button>';

      rows += '<tr>'
        + '<td><input type="checkbox" class="ngw-st-row-chk" value="' + escHtml(it.path) + '" /></td>'
        + '<td><span class="ngw-st-item-link" data-open-type="' + (isDir ? 'dir' : (it.previewable ? 'preview' : 'file')) + '" data-path="' + escHtml(it.path) + '">' + icon + ' ' + escHtml(it.name) + '</span></td>'
        + '<td>' + escHtml(it.size_human) + '</td>'
        + '<td class="ngw-st-hide-sm">' + escHtml(it.mtime_human) + '</td>'
        + '<td style="text-align:right;white-space:nowrap;">' + acts + '</td>'
        + '</tr>';
    });
    tbody.innerHTML = rows;

    tbody.querySelectorAll('.ngw-st-row-chk').forEach(function(chk){
      chk.addEventListener('change', updateDelSelVisibility);
    });
    tbody.querySelectorAll('.ngw-st-item-link').forEach(function(el){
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
  }

  function loadDir(path) {
    currentPath = normalizeStoragePath(path);
    renderBreadcrumb(currentPath);
    document.getElementById('ngw-st-grid-view').innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:20px;opacity:.7;">' + (IS_BN ? 'লোড হচ্ছে...' : 'Loading...') + '</div>';
    document.getElementById('ngw-st-tbody').innerHTML = '<tr><td colspan="5" style="text-align:center;padding:16px;opacity:.7;">' + (IS_BN ? 'লোড হচ্ছে...' : 'Loading...') + '</td></tr>';

    apiGet('list', { path: currentPath }).then(function(res){
      if (!res || !res.ok) {
        var err = escHtml(res && res.error ? res.error : 'Error loading folder');
        document.getElementById('ngw-st-grid-view').innerHTML = '<div style="grid-column:1/-1;color:#ef4444;padding:14px;">' + err + '</div>';
        document.getElementById('ngw-st-tbody').innerHTML = '<tr><td colspan="5" style="color:#ef4444;padding:14px;">' + err + '</td></tr>';
        return;
      }
      if (res.disk) updateDiskMeter(res.disk);
      lastItems = res.items || [];
      renderItems(lastItems);
    }).catch(function(){
      document.getElementById('ngw-st-grid-view').innerHTML = '<div style="grid-column:1/-1;color:#ef4444;padding:14px;">Network error.</div>';
    });
  }

  function previewFile(path) {
    apiGet('preview', { path: path }).then(function(res){
      if (!res || !res.ok) {
        showToast(res && res.error ? res.error : 'Cannot preview file.', true);
        return;
      }
      openModal(res.name + ' (' + res.size_human + ')', '<pre class="ngw-st-code">' + escHtml(res.content) + '</pre>', [
        { label: IS_BN ? 'কপি' : 'Copy', onClick: function(){ copyText(res.content); } },
        { label: IS_BN ? 'ডাউনলোড' : 'Download', cls: 'ngw-st-btn-primary', onClick: function(){
          window.location.href = API_URL + '?scope=admin&action=download&path=' + encodeURIComponent(path);
        }},
        { label: IS_BN ? 'বন্ধ করুন' : 'Close', onClick: closeModal }
      ]);
    });
  }

  function openRenameModal(path, oldName) {
    openModal(
      IS_BN ? 'নাম পরিবর্তন করুন' : 'Rename Item',
      '<div class="ngw-st-field"><label>' + (IS_BN ? 'নতুন নাম' : 'New Name') + '</label><input type="text" class="ngw-st-input" id="ngw-st-ren-in" value="' + escHtml(oldName) + '" /></div>',
      [
        { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
        { label: IS_BN ? 'সেভ' : 'Rename', cls: 'ngw-st-btn-primary', onClick: function(){
          var nn = (document.getElementById('ngw-st-ren-in').value || '').trim();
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
      ? (IS_BN ? 'আপনি কি নিশ্চিত যে <b>' + escHtml(label) + '</b> স্থায়ীভাবে ডিলিট করতে চান?' : 'Delete <b>' + escHtml(label) + '</b> permanently?')
      : (IS_BN ? 'নির্বাচিত <b>' + paths.length + ' টি আইটেম</b> স্থায়ীভাবে ডিলিট করতে চান?' : 'Delete <b>' + paths.length + ' selected items</b> permanently?');
    openModal(IS_BN ? 'ডিলিট নিশ্চিত করুন' : 'Confirm Delete', '<p style="margin:4px 0;">' + msg + '</p>', [
      { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
      { label: IS_BN ? 'ডিলিট' : 'Delete', cls: 'ngw-st-btn-danger', onClick: function(){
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

  function uploadFiles(fileList) {
    if (!fileList || !fileList.length) return;
    var st = document.getElementById('ngw-st-upload-status');
    st.style.display = 'block';
    st.textContent = (IS_BN ? 'আপলোড হচ্ছে (' + fileList.length + ' টি ফাইল)...' : 'Uploading ' + fileList.length + ' file(s)...');
    var fd = new FormData();
    fd.append('path', currentPath);
    for (var i = 0; i < fileList.length; i++) {
      fd.append('files[]', fileList[i]);
    }
    apiPost('upload', fd).then(function(res){
      st.style.display = 'none';
      if (res && res.ok) {
        showToast(IS_BN ? 'ফাইল আপলোড সফল হয়েছে!' : 'Uploaded ' + (res.uploaded ? res.uploaded.length : 1) + ' file(s).');
        loadDir(currentPath);
      } else {
        showToast(res && res.error ? res.error : 'Upload failed.', true);
      }
    }).catch(function(){
      st.style.display = 'none';
      showToast('Upload error.', true);
    });
  }

  document.getElementById('ngw-st-upload-btn').addEventListener('click', function(){
    document.getElementById('ngw-st-file-input').click();
  });
  document.getElementById('ngw-st-file-input').addEventListener('change', function(){
    if (this.files && this.files.length) {
      uploadFiles(this.files);
      this.value = '';
    }
  });
  var dz = document.getElementById('ngw-st-dropzone');
  dz.addEventListener('click', function(){ document.getElementById('ngw-st-file-input').click(); });
  dz.addEventListener('dragover', function(e){ e.preventDefault(); dz.classList.add('dragover'); });
  dz.addEventListener('dragleave', function(){ dz.classList.remove('dragover'); });
  dz.addEventListener('drop', function(e){
    e.preventDefault();
    dz.classList.remove('dragover');
    if (e.dataTransfer && e.dataTransfer.files) uploadFiles(e.dataTransfer.files);
  });

  document.getElementById('ngw-st-mkdir-btn').addEventListener('click', function(){
    openModal(
      IS_BN ? 'নতুন কাস্টম ফোল্ডার তৈরি' : 'Create Custom Folder',
      '<div class="ngw-st-field"><label>' + (IS_BN ? 'ফোল্ডারের নাম' : 'Folder Name') + '</label><input type="text" class="ngw-st-input" id="ngw-st-mkdir-in" placeholder="e.g. Client-Files or Staff-Docs" /></div>',
      [
        { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
        { label: IS_BN ? 'তৈরি করুন' : 'Create', cls: 'ngw-st-btn-primary', onClick: function(){
          var nm = (document.getElementById('ngw-st-mkdir-in').value || '').trim();
          if (!nm) return;
          apiPost('mkdir', { path: currentPath, name: nm }).then(function(res){
            if (res && res.ok) {
              closeModal();
              showToast(IS_BN ? 'ফোল্ডার তৈরি হয়েছে।' : 'Folder created.');
              loadDir(currentPath);
            } else {
              showToast(res && res.error ? res.error : 'Failed to create folder.', true);
            }
          });
        }}
      ]
    );
  });

  document.getElementById('ngw-st-refresh-btn').addEventListener('click', function(){ loadDir(currentPath); });
  document.getElementById('ngw-st-zip-btn').addEventListener('click', function(){
    window.location.href = API_URL + '?scope=admin&action=download_zip&path=' + encodeURIComponent(currentPath);
  });
  document.getElementById('ngw-st-check-all').addEventListener('change', function(){
    var c = this.checked;
    document.querySelectorAll('.ngw-st-row-chk').forEach(function(el){ el.checked = c; });
    updateDelSelVisibility();
  });
  document.getElementById('ngw-st-del-sel-btn').addEventListener('click', function(){
    var arr = [];
    document.querySelectorAll('.ngw-st-row-chk:checked').forEach(function(el){ arr.push(el.value); });
    if (arr.length) confirmDelete(arr, arr.length + ' items');
  });

  // TAB 2: USERS (CUSTOM FOLDER ALLOCATION ONLY)
  function loadUsersAndFolders() {
    Promise.all([apiGet('users_list'), apiGet('storage_folders')]).then(function(results){
      var uRes = results[0];
      var fRes = results[1];
      if (fRes && fRes.ok) {
        cachedFolders = fRes.folders || [];
        if (fRes.disk) updateDiskMeter(fRes.disk);
        var liveOrigin = detectLiveBaseUrl() || (fRes.urls && fRes.urls.base ? fRes.urls.base : '');
        if (liveOrigin) applyAutoUrls(liveOrigin);
      }
      if (!uRes || !uRes.ok) return;
      usersLoaded = true;
      cachedUsers = uRes.users || [];
      renderUsersTable();
    });
  }

  function renderUsersTable() {
    var tb = document.getElementById('ngw-st-usr-tbody');
    if (!cachedUsers.length) {
      tb.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:22px;opacity:.72;">' + (IS_BN ? 'এখনো কোনো ইউজার তৈরি করা হয়নি। উপরে "অ্যাড ইউজার" বাটনে ক্লিক করুন।' : 'No users created yet. Click "Add User" above to create one.') + '</td></tr>';
      return;
    }
    var html = '';
    cachedUsers.forEach(function(u){
      var stDot = u.active ? '<span style="color:#10b981;">●</span>' : '<span style="color:#ef4444;">●</span>';
      var folderDisp = u.folder_display || u.username;
      var folderFullPath = u.folder || (STORAGE_ROOT + '/' + folderDisp);
      var quotaStr = u.quota_mb > 0 ? (u.used_human + ' / ' + u.quota_mb + ' MB') : (u.used_human + ' / ' + (IS_BN ? 'আনলিমিটেড' : 'Unlimited'));
      var perms = (u.can_write ? (IS_BN ? 'আপলোড/ডিলিট' : 'Read/Write') : (IS_BN ? 'শুধু দেখবে' : 'Read-Only'))
        + (u.webdav_enabled ? ' · WebDAV' : '');

      html += '<tr>'
        + '<td>' + stDot + ' <b>' + escHtml(u.username) + '</b></td>'
        + '<td><span class="ngw-st-folder-badge" data-jump-folder="' + escHtml(folderFullPath) + '" title="' + (IS_BN ? 'ফোল্ডার খুলুন' : 'Open folder') + '"><i class="fa fa-folder"></i> ' + escHtml(folderDisp) + '</span></td>'
        + '<td style="white-space:nowrap;">' + escHtml(quotaStr) + '</td>'
        + '<td class="ngw-st-hide-sm" style="font-size:11.5px;opacity:.85;">' + escHtml(perms) + '</td>'
        + '<td style="text-align:right;white-space:nowrap;">'
        + '<button type="button" class="ngw-st-btn ngw-st-btn-sm" data-uact="edit" data-uid="' + escHtml(u.id) + '" title="Edit"><i class="fa fa-pencil"></i></button> '
        + '<button type="button" class="ngw-st-btn ngw-st-btn-sm" data-uact="toggle" data-uid="' + escHtml(u.id) + '" title="Toggle Active"><i class="fa fa-power-off"></i></button> '
        + '<button type="button" class="ngw-st-btn ngw-st-btn-sm ngw-st-btn-danger" data-uact="delete" data-uid="' + escHtml(u.id) + '" data-uname="' + escHtml(u.username) + '" title="Delete"><i class="fa fa-trash"></i></button>'
        + '</td></tr>';
    });
    tb.innerHTML = html;

    tb.querySelectorAll('.ngw-st-folder-badge[data-jump-folder]').forEach(function(badge){
      badge.addEventListener('click', function(){
        var targetPath = this.getAttribute('data-jump-folder');
        switchTab('folders');
        loadDir(targetPath);
      });
    });

    tb.querySelectorAll('button[data-uact]').forEach(function(b){
      b.addEventListener('click', function(){
        var act = this.getAttribute('data-uact');
        var uid = this.getAttribute('data-uid');
        if (act === 'edit') {
          var u = cachedUsers.find(function(x){ return x.id === uid; });
          if (u) openUserModal(u);
        } else if (act === 'toggle') {
          apiPost('user_toggle', { id: uid }).then(function(r){
            if (r && r.ok) { showToast(IS_BN ? 'স্ট্যাটাস আপডেট হয়েছে।' : 'Status updated.'); loadUsersAndFolders(); }
          });
        } else if (act === 'delete') {
          var uname = this.getAttribute('data-uname');
          openModal(
            IS_BN ? 'ইউজার ডিলিট' : 'Delete User',
            '<p style="margin:4px 0;">' + (IS_BN ? 'ইউজার <b>' + escHtml(uname) + '</b> ডিলিট করতে চান? (তার ফোল্ডারের ফাইল নিরাপদ থাকবে)' : 'Delete user <b>' + escHtml(uname) + '</b>? (Files inside their folder will be kept safe)') + '</p>',
            [
              { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
              { label: IS_BN ? 'ডিলিট' : 'Delete', cls: 'ngw-st-btn-danger', onClick: function(){
                apiPost('user_delete', { id: uid, delete_files: 0 }).then(function(r){
                  closeModal();
                  if (r && r.ok) { showToast(IS_BN ? 'ইউজার ডিলিট হয়েছে।' : 'User deleted.'); loadUsersAndFolders(); }
                  else showToast(r && r.error ? r.error : 'Delete failed.', true);
                });
              }}
            ]
          );
        }
      });
    });
  }

  function openUserModal(editUser) {
    var isEdit = !!editUser;
    var curFolder = isEdit ? (editUser.folder_display || '') : '';
    var hasExistingMatch = false;
    var folderOpts = '<option value="__new__">' + (IS_BN ? '+ নতুন কাস্টম ফোল্ডার তৈরি করুন...' : '+ Create New Custom Folder...') + '</option>';
    (cachedFolders || []).forEach(function(f){
      var sel = (isEdit && curFolder && f.name.toLowerCase() === curFolder.toLowerCase()) ? ' selected' : '';
      if (sel) hasExistingMatch = true;
      folderOpts += '<option value="' + escHtml(f.name) + '"' + sel + '>' + escHtml(f.name) + ' (' + escHtml(f.size_human) + ')</option>';
    });

    var bodyHtml = ''
      + '<div class="ngw-st-grid2">'
      + '  <div class="ngw-st-field"><label>' + (IS_BN ? 'ইউজারনেম' : 'Username') + '</label>'
      + '    <input type="text" class="ngw-st-input" id="ngw-mu-name" value="' + escHtml(isEdit ? editUser.username : '') + '" placeholder="e.g. client1" autocomplete="off" /></div>'
      + '  <div class="ngw-st-field"><label>' + (IS_BN ? (isEdit ? 'পাসওয়ার্ড (ফাঁকা রাখলে বদলাবে না)' : 'পাসওয়ার্ড (কমপক্ষে ৬ অক্ষর)') : (isEdit ? 'Password (blank = keep)' : 'Password (min 6 chars)')) + '</label>'
      + '    <input type="password" class="ngw-st-input" id="ngw-mu-pass" placeholder="••••••" autocomplete="new-password" /></div>'
      + '</div>'
      + '<div class="ngw-st-field"><label>' + (IS_BN ? 'কাস্টম ফোল্ডার নির্ধারণ (শুধুমাত্র এই ফোল্ডারেই অ্যাক্সেস পাবে)' : 'Allocate Custom Folder (User can ONLY access this folder)') + '</label>'
      + '  <select class="ngw-st-select" id="ngw-mu-folder-sel">' + folderOpts + '</select>'
      + '</div>'
      + '<div class="ngw-st-field" id="ngw-mu-newfolder-wrap" style="display:' + (hasExistingMatch ? 'none' : 'block') + ';">'
      + '  <label>' + (IS_BN ? 'নতুন কাস্টম ফোল্ডারের নাম (ফাঁকা রাখলে ইউজারনেম দিয়ে তৈরি হবে)' : 'New Custom Folder Name (defaults to username if blank)') + '</label>'
      + '  <input type="text" class="ngw-st-input" id="ngw-mu-folder-new" value="' + escHtml(hasExistingMatch ? '' : curFolder) + '" placeholder="e.g. Rima-Files" />'
      + '</div>'
      + '<div class="ngw-st-field"><label>' + (IS_BN ? 'স্টোরেজ কোটা (MB, 0 = আনলিমিটেড)' : 'Storage Quota (MB, 0 = Unlimited)') + '</label>'
      + '  <input type="number" min="0" class="ngw-st-input" id="ngw-mu-quota" value="' + (isEdit ? (editUser.quota_mb || 0) : 0) + '" />'
      + '</div>'
      + '<div class="ngw-st-checkrow">'
      + '  <label><input type="checkbox" id="ngw-mu-write"' + (!isEdit || editUser.can_write ? ' checked' : '') + ' /> ' + (IS_BN ? 'আপলোড / ডিলিট অনুমতি' : 'Can Upload / Delete') + '</label>'
      + '  <label><input type="checkbox" id="ngw-mu-webdav"' + (!isEdit || editUser.webdav_enabled ? ' checked' : '') + ' /> ' + (IS_BN ? 'পিসি ফোল্ডার (WebDAV)' : 'PC Folder (WebDAV)') + '</label>'
      + '  <label><input type="checkbox" id="ngw-mu-active"' + (!isEdit || editUser.active ? ' checked' : '') + ' /> ' + (IS_BN ? 'সক্রিয় (Active)' : 'Active') + '</label>'
      + '</div>';

    openModal(
      isEdit ? ((IS_BN ? 'ইউজার এডিট: ' : 'Edit User: ') + editUser.username) : (IS_BN ? 'নতুন ইউজার যোগ করুন' : 'Add User'),
      bodyHtml,
      [
        { label: IS_BN ? 'বাতিল' : 'Cancel', onClick: closeModal },
        { label: IS_BN ? 'সেভ করুন' : 'Save User', cls: 'ngw-st-btn-primary', onClick: function(){
          var selVal = document.getElementById('ngw-mu-folder-sel').value;
          var folderVal = (selVal === '__new__') ? document.getElementById('ngw-mu-folder-new').value.trim() : selVal;
          apiPost('user_save', {
            id: isEdit ? editUser.id : '',
            username: document.getElementById('ngw-mu-name').value.trim(),
            password: document.getElementById('ngw-mu-pass').value,
            folder: folderVal,
            quota_mb: document.getElementById('ngw-mu-quota').value,
            can_write: document.getElementById('ngw-mu-write').checked ? 1 : 0,
            webdav_enabled: document.getElementById('ngw-mu-webdav').checked ? 1 : 0,
            active: document.getElementById('ngw-mu-active').checked ? 1 : 0
          }).then(function(res){
            if (res && res.ok) {
              closeModal();
              showToast(IS_BN ? 'ইউজার সেভ হয়েছে।' : (res.message || 'User saved.'));
              loadUsersAndFolders();
              if (currentPath === STORAGE_ROOT) loadDir(STORAGE_ROOT);
            } else {
              showToast(res && res.error ? res.error : 'Failed to save user.', true);
            }
          });
        }}
      ]
    );

    var fSel = document.getElementById('ngw-mu-folder-sel');
    var fNewWrap = document.getElementById('ngw-mu-newfolder-wrap');
    if (fSel && fNewWrap) {
      fSel.addEventListener('change', function(){
        fNewWrap.style.display = (this.value === '__new__') ? 'block' : 'none';
      });
    }
  }

  document.getElementById('ngw-st-add-user-btn').addEventListener('click', function(){
    apiGet('storage_folders').then(function(fRes){
      if (fRes && fRes.ok) cachedFolders = fRes.folders || [];
      openUserModal(null);
    }).catch(function(){
      openUserModal(null);
    });
  });

  document.getElementById('ngw-st-usr-refresh-btn').addEventListener('click', loadUsersAndFolders);

  // Immediately auto-sync live VPS domain/IP URLs
  var liveOriginInit = detectLiveBaseUrl();
  if (liveOriginInit) applyAutoUrls(liveOriginInit);

  // Initial load: This PC Grid inside storage/ root (zero background timers)
  loadDir(STORAGE_ROOT);
})();
</script>
