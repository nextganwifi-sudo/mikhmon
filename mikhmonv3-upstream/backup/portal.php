<?php
/**
 * NextGan Standalone Storage Server Portal (/backup/portal.php)
 * Completely independent from Mikhmon Admin, Routers & Backups:
 *  - Pure network memory & drive portal over backups/storage_vault/storage/.
 *  - Super Admin: accesses ALL folders and can manage Storage Users.
 *  - Admin: accesses ONLY assigned folders & folders they create (Super Admin folders stay hidden).
 */

error_reporting(0);
require_once dirname(__DIR__) . '/include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
@session_start();

require_once __DIR__ . '/core.php';
ngwVaultEnsureInit();

$loginError = '';

if (isset($_GET['logout'])) {
    unset($_SESSION['ngw_vault_user'], $_SESSION['ngw_vault_csrf']);
    session_write_close();
    header('Location: ./portal.php');
    exit;
}

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['vault_login'])) {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!ngwValidateCsrf($csrf, 'ngw_vault_login_csrf')) {
        $loginError = 'Security token expired. Reload the page and try again.';
    } else {
        $u = trim((string)($_POST['username'] ?? ''));
        $p = (string)($_POST['password'] ?? '');
        $auth = ngwVaultAuthenticateUser($u, $p);
        if ($auth['ok'] && !empty($auth['user'])) {
            @session_regenerate_id(true);
            $authRole = ngwStorageNormalizeRole($auth['user']['role'] ?? 'admin');
            $_SESSION['ngw_vault_user'] = array(
                'id' => $auth['user']['id'],
                'username' => $auth['user']['username'],
                'role' => $authRole,
                'allowed_folders' => ($authRole === 'super_admin') ? array() : ngwStorageCleanFolderList($auth['user']['allowed_folders'] ?? array()),
            );
            $_SESSION['ngw_vault_csrf'] = ngwVaultGenerateToken(32);
            session_write_close();
            header('Location: ./portal.php');
            exit;
        } else {
            $loginError = $auth['error'] ?? 'Invalid credentials.';
        }
    }
}

$activeUser = null;
if (!empty($_SESSION['ngw_vault_user']['id'])) {
    $cfg = ngwStorageLoadConfig();
    $found = ngwVaultFindUserById($cfg, $_SESSION['ngw_vault_user']['id']);
    if ($found !== null && !empty($found['active'])) {
        $activeUser = $found;
    } else {
        unset($_SESSION['ngw_vault_user']);
    }
}

$loginCsrf = ngwCsrfToken('ngw_vault_login_csrf');
$portalCsrf = ngwCsrfToken('ngw_vault_csrf');
$baseUrl = ngwVaultBaseUrl();
$webdavUrl = $baseUrl . '/backup/webdav.php';
$diskInit = ngwVaultDiskStats();
$usedPctInit = min(100, max(0, (float)$diskInit['used_pct']));
$barColorInit = ($usedPctInit >= 85 ? '#ef4444' : ($usedPctInit >= 65 ? '#f59e0b' : '#3b82f6'));
session_write_close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>NextGan Storage Server</title>
<link rel="icon" href="../img/favicon.png" />
<style>
:root{--bg:#0b1120;--card:#111827;--border:rgba(148,163,184,.22);--text:#f1f5f9;--muted:#94a3b8;--accent:#2563eb;--accent-h:#1d4ed8;--danger:#dc2626;--ok:#059669;}
*{box-sizing:border-box;}
body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;}
.vp-login-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:18px;}
.vp-login-card{width:100%;max-width:390px;background:var(--card);border:1px solid var(--border);border-radius:14px;padding:24px;box-shadow:0 20px 50px rgba(0,0,0,.45);}
.vp-brand{display:flex;align-items:center;gap:10px;font-size:18px;font-weight:700;margin-bottom:4px;}
.vp-sub{font-size:12.5px;color:var(--muted);margin-bottom:18px;line-height:1.4;}
.vp-field{margin-bottom:11px;}
.vp-field label{display:block;font-size:12px;font-weight:600;margin-bottom:4px;color:#cbd5e1;}
.vp-input,.vp-select{width:100%;padding:8px 10px;border-radius:8px;border:1px solid var(--border);background:#0f172a;color:var(--text);font-size:13px;}
.vp-input:focus,.vp-select:focus{outline:none;border-color:#3b82f6;}
.vp-btn{border:1px solid var(--border);background:rgba(148,163,184,.12);color:var(--text);padding:7px 12px;border-radius:8px;cursor:pointer;font-size:12.5px;font-weight:600;display:inline-flex;align-items:center;gap:6px;text-decoration:none;line-height:1.25;}
.vp-btn:hover{background:rgba(148,163,184,.22);}
.vp-btn-primary{background:var(--accent);border-color:var(--accent);color:#fff;}
.vp-btn-primary:hover{background:var(--accent-h);}
.vp-btn-success{background:var(--ok);border-color:var(--ok);color:#fff;}
.vp-btn-success:hover{background:#047857;}
.vp-btn-danger{background:var(--danger);border-color:var(--danger);color:#fff;}
.vp-btn-danger:hover{background:#b91c1c;}
.vp-btn-sm{padding:5px 9px;font-size:12px;}
.vp-btn-active{background:var(--accent);border-color:var(--accent);color:#fff;}
.vp-err{background:rgba(220,38,38,.18);border:1px solid rgba(220,38,38,.45);color:#fecaca;padding:9px 11px;border-radius:8px;font-size:12.5px;margin-bottom:14px;}
.vp-topbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:11px 18px;background:var(--card);border-bottom:1px solid var(--border);}
.vp-role{display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:6px;font-size:11px;font-weight:700;vertical-align:middle;}
.vp-role-super{background:rgba(168,85,247,.18);color:#c084fc;border:1px solid rgba(168,85,247,.38);}
.vp-role-admin{background:rgba(59,130,246,.16);color:#60a5fa;border:1px solid rgba(59,130,246,.38);}
.vp-disk-mini{display:inline-flex;flex-wrap:wrap;align-items:center;gap:6px;padding:4px 10px;border-radius:8px;border:1px solid var(--border);background:rgba(148,163,184,.08);font-size:11.5px;}
.vp-disk-bar{width:50px;height:5px;border-radius:99px;background:rgba(148,163,184,.25);overflow:hidden;display:inline-block;}
.vp-disk-fill{display:block;height:100%;border-radius:99px;}
.vp-main{max-width:1240px;margin:14px auto;padding:0 12px 28px;}
.vp-tabs{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;}
.vp-tab{border:1px solid var(--border);background:transparent;color:var(--text);padding:7px 14px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:6px;}
.vp-tab:hover{background:rgba(59,130,246,.14);border-color:rgba(59,130,246,.45);}
.vp-tab.active{background:var(--accent);border-color:var(--accent);color:#fff;}
.vp-panel{display:none;}
.vp-panel.active{display:block;}
.vp-card{background:var(--card);border:1px solid var(--border);border-radius:12px;padding:14px;margin-bottom:14px;}
.vp-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;}
.vp-crumb{display:flex;flex-wrap:wrap;align-items:center;gap:4px;font-size:12.5px;padding:7px 10px;border-radius:8px;background:rgba(148,163,184,.08);margin-bottom:10px;}
.vp-crumb a{color:#93c5fd;text-decoration:none;font-weight:600;padding:2px 5px;border-radius:4px;}
.vp-crumb a:hover{background:rgba(59,130,246,.18);}
.vp-dropzone{border:1.5px dashed rgba(148,163,184,.35);border-radius:8px;padding:10px;text-align:center;font-size:12px;color:var(--muted);margin-bottom:10px;cursor:pointer;}
.vp-dropzone.dragover{border-color:#3b82f6;background:rgba(59,130,246,.14);color:#fff;}
.vp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;}
.vp-tile{display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:15px 10px 11px;border-radius:10px;border:1px solid var(--border);background:rgba(148,163,184,.05);cursor:pointer;transition:transform .12s ease,border-color .15s ease,background .15s ease;user-select:none;}
.vp-tile:hover{border-color:rgba(59,130,246,.55);background:rgba(59,130,246,.10);transform:translateY(-1px);}
.vp-tile-ico{font-size:32px;line-height:1;margin-bottom:8px;}
.vp-tile-name{font-size:12.5px;font-weight:600;word-break:break-word;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.vp-tile-meta{font-size:11px;color:var(--muted);margin-top:3px;}
.vp-tile-owner{font-size:10px;margin-top:4px;padding:1px 6px;border-radius:4px;border:1px solid var(--border);color:var(--muted);}
.vp-tile-acts{display:flex;gap:4px;margin-top:8px;}
.vp-tile-act{border:1px solid var(--border);background:rgba(15,23,42,.5);color:var(--text);border-radius:5px;padding:3px 7px;font-size:11px;cursor:pointer;text-decoration:none;}
.vp-tile-act:hover{background:var(--accent);border-color:var(--accent);color:#fff;}
.vp-tile-act.del:hover{background:var(--danger);border-color:var(--danger);}
.vp-table-wrap{overflow-x:auto;}
.vp-table{width:100%;border-collapse:collapse;font-size:13px;}
.vp-table th,.vp-table td{padding:8px;border-bottom:1px solid rgba(148,163,184,.14);text-align:left;vertical-align:middle;}
.vp-table th{font-size:11.5px;text-transform:uppercase;color:var(--muted);white-space:nowrap;}
.vp-link{cursor:pointer;font-weight:600;color:var(--text);}
.vp-link:hover{color:#60a5fa;}
.vp-grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;}
.vp-note{font-size:12px;padding:8px 10px;border-radius:8px;border-left:3px solid #3b82f6;background:rgba(59,130,246,.1);margin-bottom:10px;line-height:1.45;}
.vp-step{display:flex;align-items:center;gap:8px;font-weight:700;font-size:13.5px;margin-bottom:8px;}
.vp-step-n{width:21px;height:21px;border-radius:6px;background:var(--accent);color:#fff;font-size:11px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;}
.vp-fbadge{display:inline-flex;align-items:center;gap:4px;padding:2px 7px;margin:2px 3px 2px 0;border-radius:6px;border:1px solid rgba(245,158,11,.35);background:rgba(245,158,11,.12);color:#fbbf24;font-size:11.5px;font-weight:600;cursor:pointer;}
.vp-fchecklist{max-height:160px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:8px;background:#0f172a;display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:6px;}
.vp-fcheckitem{display:flex;align-items:center;gap:6px;font-size:12px;padding:4px 6px;border-radius:6px;border:1px solid rgba(148,163,184,.16);cursor:pointer;margin:0;}
.vp-checkrow{display:flex;flex-wrap:wrap;gap:14px;margin:8px 0 4px;font-size:12.5px;}
.vp-checkrow label{display:inline-flex;align-items:center;gap:6px;cursor:pointer;}
.vp-toast{position:fixed;right:16px;bottom:16px;padding:9px 14px;border-radius:8px;font-size:13px;font-weight:600;color:#fff;background:var(--ok);display:none;z-index:9999;}
.vp-toast.err{background:var(--danger);}
.vp-modal-bg{position:fixed;inset:0;background:rgba(2,6,23,.72);display:none;align-items:center;justify-content:center;padding:14px;z-index:9998;}
.vp-modal-bg.open{display:flex;}
.vp-modal{width:100%;max-width:600px;max-height:88vh;display:flex;flex-direction:column;background:var(--card);border:1px solid var(--border);border-radius:12px;overflow:hidden;}
.vp-modal-hd{display:flex;justify-content:space-between;align-items:center;padding:11px 14px;border-bottom:1px solid var(--border);font-weight:700;}
.vp-modal-bd{padding:12px 14px;overflow:auto;flex:1;}
.vp-modal-ft{display:flex;justify-content:flex-end;gap:8px;padding:10px 14px;border-top:1px solid var(--border);}
.vp-code{margin:0;white-space:pre-wrap;word-break:break-word;font-family:monospace;font-size:12px;background:#0b1120;padding:10px;border-radius:8px;}
@media (max-width:760px){.vp-grid2{grid-template-columns:1fr;}.vp-hide-sm{display:none;}.vp-grid{grid-template-columns:repeat(auto-fill,minmax(132px,1fr));}}
</style>
</head>
<body>
<?php if ($activeUser === null): ?>
  <div class="vp-login-wrap">
    <form class="vp-login-card" method="post" action="./portal.php">
      <div class="vp-brand">🗄️ NextGan Storage Server</div>
      <div class="vp-sub">Standalone network memory &amp; drive portal. Sign in with your Storage account to access your authorized folders.</div>
      <?php if ($loginError !== ''): ?>
        <div class="vp-err"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8'); ?></div>
      <?php endif; ?>
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($loginCsrf, ENT_QUOTES, 'UTF-8'); ?>" />
      <input type="hidden" name="vault_login" value="1" />
      <div class="vp-field">
        <label>Username</label>
        <input class="vp-input" type="text" name="username" required autofocus autocomplete="username" />
      </div>
      <div class="vp-field">
        <label>Password</label>
        <input class="vp-input" type="password" name="password" required autocomplete="current-password" />
      </div>
      <button type="submit" class="vp-btn vp-btn-primary" style="width:100%;justify-content:center;margin-top:6px;">Sign In</button>
    </form>
  </div>
<?php else: ?>
  <?php
    $role = ngwStorageNormalizeRole($activeUser['role'] ?? 'admin');
    $isSuperAdmin = ($role === 'super_admin');
    $canWrite = !empty($activeUser['can_write']);
    $webdavOk = !empty($activeUser['webdav_enabled']);
    $allowedList = $isSuperAdmin ? array() : ngwStorageCleanFolderList($activeUser['allowed_folders'] ?? array());
    $folderSummary = $isSuperAdmin ? 'All Folders' : (!empty($allowedList) ? implode(', ', $allowedList) : 'Own Created Folders');
  ?>
  <div class="vp-topbar">
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
      <strong style="font-size:15px;">🗄️ NextGan Storage Server</strong>
      <span class="vp-role <?= $isSuperAdmin ? 'vp-role-super' : 'vp-role-admin'; ?>">
        <?= $isSuperAdmin ? '🛡️ Super Admin' : '👤 Admin'; ?>
      </span>
      <span style="font-size:12px;color:var(--muted);">
        User: <b style="color:var(--text);"><?= htmlspecialchars($activeUser['username'], ENT_QUOTES, 'UTF-8'); ?></b>
        · Access: <b style="color:var(--text);"><?= htmlspecialchars($folderSummary, ENT_QUOTES, 'UTF-8'); ?></b>
        · Used: <b id="vp-used" style="color:var(--text);">--</b>
      </span>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
      <div class="vp-disk-mini" title="Server Disk">
        <span>Total: <b id="vp-dk-total"><?= htmlspecialchars($diskInit['total_human'], ENT_QUOTES, 'UTF-8'); ?></b></span>
        <span>•</span>
        <span>Used: <b id="vp-dk-used"><?= htmlspecialchars($diskInit['used_human'], ENT_QUOTES, 'UTF-8'); ?></b></span>
        <span class="vp-disk-bar"><span class="vp-disk-fill" id="vp-dk-bar" style="width:<?= $usedPctInit; ?>%;background:<?= $barColorInit; ?>;"></span></span>
        <span>•</span>
        <span>Free: <b id="vp-dk-free" style="color:#10b981;"><?= htmlspecialchars($diskInit['free_human'], ENT_QUOTES, 'UTF-8'); ?></b></span>
      </div>
      <a href="./portal.php?logout=1" class="vp-btn vp-btn-sm vp-btn-danger">Sign Out</a>
    </div>
  </div>

  <div class="vp-main" id="vp-app">
    <div class="vp-tabs">
      <button type="button" class="vp-tab active" data-tab="folders">💻 Drive Folders (This PC)</button>
      <?php if ($isSuperAdmin): ?>
      <button type="button" class="vp-tab" data-tab="users">👥 Users</button>
      <?php endif; ?>
      <?php if ($webdavOk): ?>
      <button type="button" class="vp-tab" data-tab="mount">🔌 PC Drive Setup</button>
      <?php endif; ?>
    </div>

    <!-- TAB 1: FOLDERS -->
    <div class="vp-panel active" id="vp-tab-folders">
      <div class="vp-card">
        <div class="vp-toolbar">
          <div style="display:flex;flex-wrap:wrap;gap:6px;">
            <?php if ($canWrite): ?>
            <button type="button" class="vp-btn vp-btn-primary vp-btn-sm" id="vp-mkdir-btn">📁 New Folder</button>
            <button type="button" class="vp-btn vp-btn-success vp-btn-sm" id="vp-upload-btn">⬆ Upload Files</button>
            <input type="file" id="vp-file-in" multiple style="display:none;" />
            <?php endif; ?>
            <button type="button" class="vp-btn vp-btn-sm" id="vp-zip-btn">📦 Folder ZIP</button>
          </div>
          <div style="display:flex;flex-wrap:wrap;gap:6px;">
            <?php if ($canWrite): ?>
            <button type="button" class="vp-btn vp-btn-sm vp-btn-danger" id="vp-del-sel-btn" style="display:none;">🗑 Delete Selected</button>
            <?php endif; ?>
            <button type="button" class="vp-btn vp-btn-sm vp-btn-active" id="vp-view-grid" title="Grid View (This PC)">⊞</button>
            <button type="button" class="vp-btn vp-btn-sm" id="vp-view-list" title="List View">☰</button>
            <button type="button" class="vp-btn vp-btn-sm" id="vp-refresh-btn" title="Refresh">↻</button>
          </div>
        </div>

        <div class="vp-crumb" id="vp-crumb"></div>

        <?php if ($canWrite): ?>
        <div class="vp-dropzone" id="vp-dropzone">
          Drag &amp; drop files here or copy files directly via your mounted PC Network Drive (Z:) — always live in sync.
          <div id="vp-up-status" style="margin-top:4px;font-weight:600;display:none;"></div>
        </div>
        <?php endif; ?>

        <div id="vp-grid-view" class="vp-grid"></div>

        <div id="vp-list-view" class="vp-table-wrap" style="display:none;">
          <table class="vp-table">
            <thead>
              <tr>
                <?php if ($canWrite): ?><th style="width:28px;"><input type="checkbox" id="vp-chk-all" /></th><?php endif; ?>
                <th>Name</th>
                <th style="width:95px;">Size</th>
                <th class="vp-hide-sm" style="width:140px;">Modified</th>
                <th style="width:170px;text-align:right;">Actions</th>
              </tr>
            </thead>
            <tbody id="vp-tbody">
              <tr><td colspan="<?= $canWrite ? 5 : 4; ?>" style="text-align:center;padding:18px;color:var(--muted);">Loading...</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <?php if ($isSuperAdmin): ?>
    <!-- TAB 2: USERS (SUPER ADMIN ONLY) -->
    <div class="vp-panel" id="vp-tab-users">
      <div class="vp-card">
        <div class="vp-toolbar">
          <div>
            <strong style="font-size:14.5px;">👥 Storage Users</strong>
            <div style="font-size:12px;color:var(--muted);margin-top:2px;">
              <b>Super Admin</b> sees all folders (including Admin-created folders). <b>Admin</b> sees only assigned folders &amp; self-created folders — Super Admin folders stay hidden.
            </div>
          </div>
          <div style="display:flex;gap:6px;">
            <button type="button" class="vp-btn vp-btn-primary vp-btn-sm" id="vp-add-user-btn">+ Add User</button>
            <button type="button" class="vp-btn vp-btn-sm" id="vp-usr-refresh-btn">↻</button>
          </div>
        </div>

        <div class="vp-table-wrap">
          <table class="vp-table">
            <thead>
              <tr>
                <th>Username</th>
                <th>Role</th>
                <th>Folder Access</th>
                <th>Usage / Quota</th>
                <th class="vp-hide-sm">Permissions</th>
                <th style="text-align:right;">Actions</th>
              </tr>
            </thead>
            <tbody id="vp-usr-tbody">
              <tr><td colspan="6" style="text-align:center;padding:18px;color:var(--muted);">Loading...</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($webdavOk): ?>
    <!-- TAB 3: PC DRIVE SETUP -->
    <div class="vp-panel" id="vp-tab-mount">
      <div class="vp-note">
        Mount this Storage Server as a real Drive (e.g. <b>Z:\</b>) on any Windows, macOS, or Linux PC worldwide (Saudi, Dubai, Qatar, etc.) with your username (<code><?= htmlspecialchars($activeUser['username'], ENT_QUOTES, 'UTF-8'); ?></code>) and password.
      </div>
      <div class="vp-grid2">
        <div class="vp-card">
          <div class="vp-step"><span class="vp-step-n">1</span> PC Network Drive (WebDAV) URL</div>
          <div class="vp-field">
            <label>WebDAV Server URL</label>
            <div style="display:flex;gap:6px;">
              <input class="vp-input" id="vp-dav-url" readonly value="<?= htmlspecialchars($webdavUrl, ENT_QUOTES, 'UTF-8'); ?>" style="font-family:monospace;font-size:12px;" />
              <button type="button" class="vp-btn vp-btn-primary vp-btn-sm" id="vp-dav-copy">Copy</button>
            </div>
          </div>
          <div class="vp-field" style="margin-bottom:0;">
            <label>Quick Windows CMD Mount</label>
            <div style="display:flex;gap:6px;">
              <input class="vp-input" id="vp-win-cmd" readonly value="net use Z: &quot;<?= htmlspecialchars($webdavUrl, ENT_QUOTES, 'UTF-8'); ?>&quot; /user:<?= htmlspecialchars($activeUser['username'], ENT_QUOTES, 'UTF-8'); ?> * /persistent:yes" style="font-family:monospace;font-size:11.5px;" />
              <button type="button" class="vp-btn vp-btn-sm" id="vp-cmd-copy">Copy</button>
            </div>
          </div>
        </div>

        <div class="vp-card">
          <div class="vp-step"><span class="vp-step-n">2</span> Eliminate Windows Warnings (1-Click Fixer)</div>
          <div style="font-size:12.5px;color:var(--muted);line-height:1.5;margin-bottom:10px;">
            <b>Recommended:</b> Use free <b>RaiDrive</b> (select NAS → WebDAV, paste URL, enter credentials) for fast, warning-free Explorer transfers.<br />
            Or if using Windows built-in <i>Map Network Drive</i> over HTTP or files &gt;50MB, run this 1-click Administrator Registry Fixer once on your PC:
          </div>
          <button type="button" class="vp-btn vp-btn-success vp-btn-sm" id="vp-dl-winfix">⬇ Download Windows Drive Fixer (.bat)</button>
        </div>
      </div>
      <div class="vp-card" style="font-size:12.5px;color:var(--muted);line-height:1.55;">
        <b>macOS Finder:</b> Press <code>Cmd + K</code> → paste the WebDAV URL → Connect with your username and password.<br />
        <b>Live Two-Way Sync:</b> Any files or folders you drag into your mounted PC Drive immediately appear here (and vice versa) subject to your role permissions.
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="vp-modal-bg" id="vp-modal-bg">
    <div class="vp-modal">
      <div class="vp-modal-hd">
        <span id="vp-modal-title">Modal</span>
        <button type="button" class="vp-btn vp-btn-sm" id="vp-modal-close">✕</button>
      </div>
      <div class="vp-modal-bd" id="vp-modal-body"></div>
      <div class="vp-modal-ft" id="vp-modal-ft"></div>
    </div>
  </div>
  <div class="vp-toast" id="vp-toast"></div>

  <script>
  (function(){
    var CSRF = <?= json_encode($portalCsrf); ?>;
    var CAN_WRITE = <?= $canWrite ? 'true' : 'false'; ?>;
    var IS_SUPER = <?= $isSuperAdmin ? 'true' : 'false'; ?>;
    var MY_USER = <?= json_encode($activeUser['username'] ?? ''); ?>;
    var API = './api.php';
    var curPath = '';
    var viewMode = 'grid';
    var lastItems = [];
    var cachedUsers = [];
    var cachedFolders = [];

    function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
    function toast(msg, err){
      var el=document.getElementById('vp-toast');
      el.textContent=msg; el.className='vp-toast'+(err?' err':''); el.style.display='block';
      setTimeout(function(){el.style.display='none';}, 3200);
    }
    function copyText(txt){
      if(!txt) return;
      if(navigator.clipboard&&navigator.clipboard.writeText){
        navigator.clipboard.writeText(txt).then(function(){toast('Copied!');}).catch(function(){fallbackCopy(txt);});
      } else fallbackCopy(txt);
    }
    function fallbackCopy(txt){
      var ta=document.createElement('textarea'); ta.value=txt; ta.style.position='fixed'; ta.style.opacity='0';
      document.body.appendChild(ta); ta.select();
      try{document.execCommand('copy');toast('Copied!');}catch(e){}
      document.body.removeChild(ta);
    }

    function detectLiveBaseUrl(){
      try{
        var origin=window.location.origin||'';
        if(!origin||origin==='null') return '';
        var pathname=window.location.pathname||'/';
        var idx=pathname.indexOf('/backup/portal.php');
        var prefix=(idx>0)?pathname.slice(0,idx):'';
        return (origin+prefix).replace(/\/+$/,'');
      }catch(e){return '';}
    }
    var liveOrigin=detectLiveBaseUrl();
    if(liveOrigin){
      var davEl=document.getElementById('vp-dav-url');
      var cmdEl=document.getElementById('vp-win-cmd');
      if(davEl) davEl.value=liveOrigin+'/backup/webdav.php';
      if(cmdEl) cmdEl.value='net use Z: "'+liveOrigin+'/backup/webdav.php" /user:'+MY_USER+' * /persistent:yes';
    }

    function openModal(title, body, btns){
      document.getElementById('vp-modal-title').textContent=title;
      document.getElementById('vp-modal-body').innerHTML=body;
      var ft=document.getElementById('vp-modal-ft'); ft.innerHTML='';
      (btns||[]).forEach(function(b){
        var el=document.createElement('button'); el.type='button'; el.className='vp-btn vp-btn-sm '+(b.cls||'');
        el.textContent=b.label; el.onclick=b.onClick; ft.appendChild(el);
      });
      document.getElementById('vp-modal-bg').classList.add('open');
    }
    function closeModal(){document.getElementById('vp-modal-bg').classList.remove('open');}
    document.getElementById('vp-modal-close').onclick=closeModal;

    function apiGet(action, params){
      var q=new URLSearchParams(params||{}); q.set('scope','portal'); q.set('action',action);
      return fetch(API+'?'+q.toString(),{credentials:'same-origin'}).then(function(r){return r.json();});
    }
    function apiPost(action, data){
      var fd=(data instanceof FormData)?data:new FormData();
      if(!(data instanceof FormData)&&data){
        Object.keys(data).forEach(function(k){
          var v=data[k];
          if(Array.isArray(v)){
            v.forEach(function(item){fd.append(k+'[]', item);});
          } else {
            fd.append(k, v==null?'':v);
          }
        });
      }
      fd.append('scope','portal'); fd.append('action',action); fd.append('csrf_token',CSRF);
      return fetch(API,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();});
    }

    function updateDiskMeter(disk){
      if(!disk) return;
      var t=document.getElementById('vp-dk-total'), u=document.getElementById('vp-dk-used'), f=document.getElementById('vp-dk-free'), b=document.getElementById('vp-dk-bar');
      if(t&&disk.total_human) t.textContent=disk.total_human;
      if(u&&disk.used_human) u.textContent=disk.used_human;
      if(f&&disk.free_human) f.textContent=disk.free_human;
      if(b&&disk.used_pct!=null){
        var pct=Math.min(100,Math.max(0,Number(disk.used_pct)||0));
        b.style.width=pct+'%';
        b.style.background=pct>=85?'#ef4444':(pct>=65?'#f59e0b':'#3b82f6');
      }
    }

    var tabBtns=document.querySelectorAll('#vp-app .vp-tab');
    function switchTab(t){
      tabBtns.forEach(function(b){b.classList.toggle('active',b.getAttribute('data-tab')===t);});
      document.querySelectorAll('#vp-app .vp-panel').forEach(function(p){p.classList.toggle('active',p.id==='vp-tab-'+t);});
      if(t==='users'&&IS_SUPER) loadUsersAndFolders();
    }
    tabBtns.forEach(function(b){b.onclick=function(){switchTab(this.getAttribute('data-tab'));};});

    var btnGrid=document.getElementById('vp-view-grid');
    var btnList=document.getElementById('vp-view-list');
    function setView(m){
      viewMode=(m==='list')?'list':'grid';
      btnGrid.classList.toggle('vp-btn-active', viewMode==='grid');
      btnList.classList.toggle('vp-btn-active', viewMode==='list');
      document.getElementById('vp-grid-view').style.display=(viewMode==='grid')?'grid':'none';
      document.getElementById('vp-list-view').style.display=(viewMode==='list')?'block':'none';
      renderItems(lastItems);
    }
    btnGrid.onclick=function(){setView('grid');};
    btnList.onclick=function(){setView('list');};

    function cleanPath(p){return String(p||'').replace(/^\/+|\/+$/g,'');}
    function canMutateItem(it, isRoot){
      if(!CAN_WRITE) return false;
      if(IS_SUPER || !isRoot) return true;
      return (it.owner_role==='admin' && String(it.owner_name||'').toLowerCase()===MY_USER.toLowerCase());
    }

    function renderCrumb(path){
      var norm=cleanPath(path);
      var h='<a href="javascript:void(0)" data-p="">💻 Storage (Z:)</a>';
      if(norm){
        var acc='';
        norm.split('/').forEach(function(seg){
          if(!seg) return;
          acc=acc?(acc+'/'+seg):seg;
          h+=' <span style="opacity:.5;">/</span> <a href="javascript:void(0)" data-p="'+esc(acc)+'">'+esc(seg)+'</a>';
        });
      }
      var el=document.getElementById('vp-crumb'); el.innerHTML=h;
      el.querySelectorAll('a[data-p]').forEach(function(a){a.onclick=function(){loadDir(this.getAttribute('data-p'));};});
    }

    function dlUrl(p, isDir){
      return API+'?scope=portal&action='+(isDir?'download_zip':'download')+'&path='+encodeURIComponent(p);
    }

    function updateSelBtn(){
      var btn=document.getElementById('vp-del-sel-btn');
      if(!btn) return;
      var cnt=document.querySelectorAll('.vp-row-chk:checked').length;
      btn.style.display=cnt>0?'inline-flex':'none';
    }

    function renderItems(items){
      var g=document.getElementById('vp-grid-view');
      var tb=document.getElementById('vp-tbody');
      var chkAll=document.getElementById('vp-chk-all');
      if(chkAll) chkAll.checked=false;
      updateSelBtn();

      var cols=CAN_WRITE?5:4;
      if(!items||!items.length){
        var empty='This folder is empty.';
        g.innerHTML='<div style="grid-column:1/-1;text-align:center;padding:26px;color:var(--muted);">📂 '+empty+'</div>';
        tb.innerHTML='<tr><td colspan="'+cols+'" style="text-align:center;padding:20px;color:var(--muted);">'+empty+'</td></tr>';
        return;
      }

      var isRoot=(cleanPath(curPath)==='');
      var gHtml='';
      items.forEach(function(it){
        var isDir=it.type==='dir';
        var openType=isDir?'dir':(it.previewable?'prev':'dl');
        var icon=isDir?'📁':'📄';
        var meta=isDir?'Folder':it.size_human;
        var ownerTag=(isRoot&&IS_SUPER&&it.owner_role==='admin'&&it.owner_name)?('<div class="vp-tile-owner">Admin: '+esc(it.owner_name)+'</div>'):'';
        var acts='<a class="vp-tile-act" href="'+dlUrl(it.path,isDir)+'" data-stop="1" title="'+(isDir?'ZIP':'Download')+'">'+(isDir?'📦':'⬇')+'</a>';
        if(canMutateItem(it,isRoot)){
          acts+='<button type="button" class="vp-tile-act" data-a="ren" data-p="'+esc(it.path)+'" data-n="'+esc(it.name)+'" title="Rename">✏️</button>';
          acts+='<button type="button" class="vp-tile-act del" data-a="del" data-p="'+esc(it.path)+'" data-n="'+esc(it.name)+'" title="Delete">🗑</button>';
        }
        gHtml+='<div class="vp-tile" data-t="'+openType+'" data-p="'+esc(it.path)+'">'
          +'<div class="vp-tile-ico">'+icon+'</div>'
          +'<div class="vp-tile-name" title="'+esc(it.name)+'">'+esc(it.name)+'</div>'
          +'<div class="vp-tile-meta">'+esc(meta)+'</div>'
          +ownerTag
          +'<div class="vp-tile-acts">'+acts+'</div>'
          +'</div>';
      });
      g.innerHTML=gHtml;

      g.querySelectorAll('.vp-tile').forEach(function(tile){
        tile.onclick=function(e){
          if(e.target.closest('button[data-a]')||e.target.closest('a[data-stop]')) return;
          var t=this.getAttribute('data-t'), p=this.getAttribute('data-p');
          if(t==='dir') loadDir(p);
          else if(t==='prev') previewFile(p);
          else window.location.href=dlUrl(p,false);
        };
      });
      g.querySelectorAll('button[data-a]').forEach(function(b){
        b.onclick=function(e){
          e.stopPropagation();
          var a=this.getAttribute('data-a'), p=this.getAttribute('data-p'), n=this.getAttribute('data-n');
          if(a==='ren') openRename(p,n);
          else if(a==='del') confirmDelete([p],n);
        };
      });

      var html='';
      items.forEach(function(it){
        var isDir=it.type==='dir';
        var acts='';
        if(!isDir&&it.previewable) acts+='<button type="button" class="vp-btn vp-btn-sm" data-a="prev" data-p="'+esc(it.path)+'">View</button> ';
        acts+='<a class="vp-btn vp-btn-sm" href="'+dlUrl(it.path,isDir)+'">'+(isDir?'ZIP':'Download')+'</a> ';
        if(canMutateItem(it,isRoot)){
          acts+='<button type="button" class="vp-btn vp-btn-sm" data-a="ren" data-p="'+esc(it.path)+'" data-n="'+esc(it.name)+'">Rename</button> ';
          acts+='<button type="button" class="vp-btn vp-btn-sm vp-btn-danger" data-a="del" data-p="'+esc(it.path)+'" data-n="'+esc(it.name)+'">Del</button>';
        }
        var ownerInline=(isRoot&&IS_SUPER&&it.owner_role==='admin'&&it.owner_name)?(' <span class="vp-tile-owner">Admin: '+esc(it.owner_name)+'</span>'):'';
        html+='<tr>';
        if(CAN_WRITE){
          html+='<td>'+(canMutateItem(it,isRoot)?'<input type="checkbox" class="vp-row-chk" value="'+esc(it.path)+'" />':'')+'</td>';
        }
        html+='<td><span class="vp-link" data-t="'+(isDir?'dir':(it.previewable?'prev':'dl'))+'" data-p="'+esc(it.path)+'">'+(isDir?'📁 ':'📄 ')+esc(it.name)+'</span>'+ownerInline+'</td>'
          +'<td>'+esc(it.size_human)+'</td><td class="vp-hide-sm">'+esc(it.mtime_human)+'</td>'
          +'<td style="text-align:right;white-space:nowrap;">'+acts+'</td></tr>';
      });
      tb.innerHTML=html;

      tb.querySelectorAll('.vp-row-chk').forEach(function(c){c.onchange=updateSelBtn;});
      tb.querySelectorAll('.vp-link').forEach(function(el){
        el.onclick=function(){
          var t=this.getAttribute('data-t'), p=this.getAttribute('data-p');
          if(t==='dir') loadDir(p);
          else if(t==='prev') previewFile(p);
          else window.location.href=dlUrl(p,false);
        };
      });
      tb.querySelectorAll('button[data-a]').forEach(function(b){
        b.onclick=function(){
          var a=this.getAttribute('data-a'), p=this.getAttribute('data-p'), n=this.getAttribute('data-n');
          if(a==='prev') previewFile(p);
          else if(a==='ren') openRename(p,n);
          else if(a==='del') confirmDelete([p],n);
        };
      });
    }

    function loadDir(path){
      curPath=cleanPath(path); renderCrumb(curPath);
      var cols=CAN_WRITE?5:4;
      document.getElementById('vp-grid-view').innerHTML='<div style="grid-column:1/-1;text-align:center;padding:20px;color:var(--muted);">Loading...</div>';
      document.getElementById('vp-tbody').innerHTML='<tr><td colspan="'+cols+'" style="text-align:center;padding:16px;color:var(--muted);">Loading...</td></tr>';
      apiGet('list',{path:curPath}).then(function(res){
        if(!res||!res.ok){
          var e=esc(res&&res.error?res.error:'Error loading folder');
          document.getElementById('vp-grid-view').innerHTML='<div style="grid-column:1/-1;color:#f87171;padding:12px;">'+e+'</div>';
          document.getElementById('vp-tbody').innerHTML='<tr><td colspan="'+cols+'" style="color:#f87171;">'+e+'</td></tr>';
          return;
        }
        document.getElementById('vp-used').textContent=res.used_human+(res.quota_mb>0?(' / '+res.quota_mb+' MB'):'');
        if(res.disk) updateDiskMeter(res.disk);
        lastItems=res.items||[];
        renderItems(lastItems);
      }).catch(function(){
        document.getElementById('vp-grid-view').innerHTML='<div style="grid-column:1/-1;color:#f87171;padding:12px;">Network error.</div>';
      });
    }

    function previewFile(p){
      apiGet('preview',{path:p}).then(function(r){
        if(!r||!r.ok){toast(r&&r.error?r.error:'Cannot preview',true);return;}
        openModal(r.name+' ('+r.size_human+')','<pre class="vp-code">'+esc(r.content)+'</pre>',[
          {label:'Copy',onClick:function(){copyText(r.content);}},
          {label:'Download',cls:'vp-btn-primary',onClick:function(){window.location.href=dlUrl(p,false);}},
          {label:'Close',onClick:closeModal}
        ]);
      });
    }

    function openRename(p, oldName){
      openModal('Rename','<div class="vp-field"><label>New Name</label><input class="vp-input" id="vp-ren-in" value="'+esc(oldName)+'" /></div>',[
        {label:'Cancel',onClick:closeModal},
        {label:'Save',cls:'vp-btn-primary',onClick:function(){
          var nn=document.getElementById('vp-ren-in').value.trim(); if(!nn)return;
          apiPost('rename',{path:p,new_name:nn}).then(function(r){
            if(r&&r.ok){closeModal();toast('Renamed.');loadDir(curPath);} else toast(r&&r.error?r.error:'Failed',true);
          });
        }}
      ]);
    }

    function confirmDelete(paths, label){
      var msg=paths.length===1?('Delete <b>'+esc(label)+'</b> permanently?'):('Delete <b>'+paths.length+' selected items</b> permanently?');
      openModal('Confirm Delete','<p style="margin:4px 0;">'+msg+'</p>',[
        {label:'Cancel',onClick:closeModal},
        {label:'Delete',cls:'vp-btn-danger',onClick:function(){
          apiPost('delete',{paths:paths}).then(function(r){
            closeModal();
            if(r&&r.ok){toast('Deleted.');loadDir(curPath);} else toast(r&&r.error?r.error:'Delete failed',true);
          });
        }}
      ]);
    }

    function doUpload(files){
      if(!files||!files.length) return;
      var st=document.getElementById('vp-up-status');
      if(st){st.style.display='block';st.textContent='Uploading '+files.length+' file(s)...';}
      var fd=new FormData(); fd.append('path',curPath);
      for(var i=0;i<files.length;i++) fd.append('files[]',files[i]);
      apiPost('upload',fd).then(function(r){
        if(st) st.style.display='none';
        if(r&&r.ok){toast('Uploaded!');loadDir(curPath);} else toast(r&&r.error?r.error:'Upload failed',true);
      }).catch(function(){
        if(st) st.style.display='none';
        toast('Upload error.',true);
      });
    }

    if(CAN_WRITE){
      document.getElementById('vp-upload-btn').onclick=function(){document.getElementById('vp-file-in').click();};
      document.getElementById('vp-file-in').onchange=function(){if(this.files.length){doUpload(this.files);this.value='';}};
      var dz=document.getElementById('vp-dropzone');
      dz.onclick=function(){document.getElementById('vp-file-in').click();};
      dz.ondragover=function(e){e.preventDefault();dz.classList.add('dragover');};
      dz.ondragleave=function(){dz.classList.remove('dragover');};
      dz.ondrop=function(e){e.preventDefault();dz.classList.remove('dragover');doUpload(e.dataTransfer.files);};
      document.getElementById('vp-mkdir-btn').onclick=function(){
        openModal('New Folder','<div class="vp-field"><label>Folder Name</label><input class="vp-input" id="vp-mk-in" placeholder="Folder name" /></div>',[
          {label:'Cancel',onClick:closeModal},
          {label:'Create',cls:'vp-btn-primary',onClick:function(){
            var nm=document.getElementById('vp-mk-in').value.trim(); if(!nm)return;
            apiPost('mkdir',{path:curPath,name:nm}).then(function(r){
              if(r&&r.ok){closeModal();toast('Folder created.');loadDir(curPath);} else toast(r&&r.error?r.error:'Failed',true);
            });
          }}
        ]);
      };
      var chkAll=document.getElementById('vp-chk-all');
      if(chkAll){
        chkAll.onchange=function(){
          var c=this.checked;
          document.querySelectorAll('.vp-row-chk').forEach(function(el){el.checked=c;});
          updateSelBtn();
        };
      }
      var delSel=document.getElementById('vp-del-sel-btn');
      if(delSel){
        delSel.onclick=function(){
          var arr=[];
          document.querySelectorAll('.vp-row-chk:checked').forEach(function(el){arr.push(el.value);});
          if(arr.length) confirmDelete(arr, arr.length+' items');
        };
      }
    }

    document.getElementById('vp-zip-btn').onclick=function(){
      window.location.href=dlUrl(curPath,true);
    };
    document.getElementById('vp-refresh-btn').onclick=function(){loadDir(curPath);};

    var cpDav=document.getElementById('vp-dav-copy');
    if(cpDav) cpDav.onclick=function(){copyText((document.getElementById('vp-dav-url')||{}).value||'');};
    var cpCmd=document.getElementById('vp-cmd-copy');
    if(cpCmd) cpCmd.onclick=function(){copyText((document.getElementById('vp-win-cmd')||{}).value||'');};
    var dlWinFix=document.getElementById('vp-dl-winfix');
    if(dlWinFix){
      dlWinFix.onclick=function(){
        var dav=(document.getElementById('vp-dav-url')||{}).value||'';
        var bat='@echo off\r\n'
          +'echo NextGan Storage Drive - Windows WebDAV Fixer\r\n'
          +'echo Run as Administrator to enable HTTP & 4GB file support in Windows Explorer.\r\n'
          +'reg add "HKLM\\SYSTEM\\CurrentControlSet\\Services\\WebClient\\Parameters" /v BasicAuthLevel /t REG_DWORD /d 2 /f\r\n'
          +'reg add "HKLM\\SYSTEM\\CurrentControlSet\\Services\\WebClient\\Parameters" /v FileSizeLimitInBytes /t REG_DWORD /d 4294967295 /f\r\n'
          +'net stop WebClient >nul 2>&1\r\n'
          +'net start WebClient\r\n'
          +'echo.\r\n'
          +'echo Done! Map PC Drive to:\r\n'
          +'echo   '+dav+'\r\n'
          +'pause\r\n';
        var blob=new Blob([bat],{type:'application/octet-stream'});
        var a=document.createElement('a'); a.href=URL.createObjectURL(blob); a.download='NextGan-PC-Drive-Fix.bat';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
        toast('Windows Drive Fixer downloaded!');
      };
    }

    if(IS_SUPER){
      function loadUsersAndFolders(){
        Promise.all([apiGet('users_list'), apiGet('storage_folders')]).then(function(res){
          var uRes=res[0], fRes=res[1];
          if(fRes&&fRes.ok){
            cachedFolders=fRes.folders||[];
            if(fRes.disk) updateDiskMeter(fRes.disk);
          }
          if(!uRes||!uRes.ok) return;
          if(uRes.folders) cachedFolders=uRes.folders;
          cachedUsers=uRes.users||[];
          renderUsers();
        });
      }

      function renderUsers(){
        var tb=document.getElementById('vp-usr-tbody');
        if(!tb) return;
        if(!cachedUsers.length){
          tb.innerHTML='<tr><td colspan="6" style="text-align:center;padding:20px;color:var(--muted);">No storage users found.</td></tr>';
          return;
        }
        var html='';
        cachedUsers.forEach(function(u){
          var dot=u.active?'<span style="color:#10b981;">●</span>':'<span style="color:#ef4444;">●</span>';
          var isSup=(u.role==='super_admin');
          var roleBadge=isSup
            ?'<span class="vp-role vp-role-super">🛡️ Super Admin</span>'
            :'<span class="vp-role vp-role-admin">👤 Admin</span>';
          var fCell='';
          if(isSup){
            fCell='<span class="vp-fbadge" data-jump="">🌐 All Folders</span>';
          } else {
            var list=u.allowed_folders||[];
            if(!list.length){
              fCell='<span style="color:var(--muted);font-size:11.5px;">Own Created Only</span>';
            } else {
              list.forEach(function(fn){
                fCell+='<span class="vp-fbadge" data-jump="'+esc(fn)+'">📁 '+esc(fn)+'</span>';
              });
            }
          }
          var qStr=u.quota_mb>0?(u.used_human+' / '+u.quota_mb+' MB'):(u.used_human+' / Unlimited');
          var perms=(u.can_write?'Read/Write':'Read-Only')+(u.webdav_enabled?' · PC Drive':'');
          html+='<tr>'
            +'<td>'+dot+' <b>'+esc(u.username)+'</b></td>'
            +'<td>'+roleBadge+'</td>'
            +'<td>'+fCell+'</td>'
            +'<td style="white-space:nowrap;">'+esc(qStr)+'</td>'
            +'<td class="vp-hide-sm" style="font-size:11.5px;color:var(--muted);">'+esc(perms)+'</td>'
            +'<td style="text-align:right;white-space:nowrap;">'
            +'<button type="button" class="vp-btn vp-btn-sm" data-ua="edit" data-uid="'+esc(u.id)+'">Edit</button> '
            +'<button type="button" class="vp-btn vp-btn-sm" data-ua="toggle" data-uid="'+esc(u.id)+'">Toggle</button> '
            +'<button type="button" class="vp-btn vp-btn-sm vp-btn-danger" data-ua="delete" data-uid="'+esc(u.id)+'" data-uname="'+esc(u.username)+'">Del</button>'
            +'</td></tr>';
        });
        tb.innerHTML=html;

        tb.querySelectorAll('.vp-fbadge[data-jump]').forEach(function(b){
          b.onclick=function(){
            var target=this.getAttribute('data-jump');
            switchTab('folders');
            loadDir(target);
          };
        });
        tb.querySelectorAll('button[data-ua]').forEach(function(b){
          b.onclick=function(){
            var act=this.getAttribute('data-ua'), uid=this.getAttribute('data-uid');
            if(act==='edit'){
              var u=cachedUsers.find(function(x){return x.id===uid;});
              if(u) openUserModal(u);
            } else if(act==='toggle'){
              apiPost('user_toggle',{id:uid}).then(function(r){
                if(r&&r.ok){toast('Status updated.');loadUsersAndFolders();} else toast(r&&r.error?r.error:'Failed',true);
              });
            } else if(act==='delete'){
              var uname=this.getAttribute('data-uname');
              openModal('Delete User','<p style="margin:4px 0;">Delete user <b>'+esc(uname)+'</b>? (Folders stay safe)</p>',[
                {label:'Cancel',onClick:closeModal},
                {label:'Delete',cls:'vp-btn-danger',onClick:function(){
                  apiPost('user_delete',{id:uid}).then(function(r){
                    closeModal();
                    if(r&&r.ok){toast('User deleted.');loadUsersAndFolders();} else toast(r&&r.error?r.error:'Delete failed',true);
                  });
                }}
              ]);
            }
          };
        });
      }

      function openUserModal(editUser){
        var isEdit=!!editUser;
        var curRole=isEdit?(editUser.role||'admin'):'admin';
        var curAllowed=(isEdit&&Array.isArray(editUser.allowed_folders))?editUser.allowed_folders.map(function(x){return x.toLowerCase();}):[];
        var chks='';
        if(cachedFolders&&cachedFolders.length){
          cachedFolders.forEach(function(f){
            var chk=curAllowed.indexOf((f.name||'').toLowerCase())!==-1?' checked':'';
            chks+='<label class="vp-fcheckitem"><input type="checkbox" class="vp-mu-fchk" value="'+esc(f.name)+'"'+chk+' /> 📁 <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">'+esc(f.name)+'</span></label>';
          });
        } else {
          chks='<div style="grid-column:1/-1;font-size:12px;color:var(--muted);padding:4px;">No folders yet — enter new folder name(s) below.</div>';
        }
        var body=''
          +'<div class="vp-grid2">'
          +'  <div class="vp-field"><label>Username</label><input class="vp-input" id="vp-mu-name" value="'+esc(isEdit?editUser.username:'')+'" placeholder="e.g. saudi_pc" autocomplete="off" /></div>'
          +'  <div class="vp-field"><label>'+(isEdit?'Password (blank = keep)':'Password (min 6 chars)')+'</label><input type="password" class="vp-input" id="vp-mu-pass" placeholder="••••••" autocomplete="new-password" /></div>'
          +'</div>'
          +'<div class="vp-field"><label>User Role</label>'
          +'  <select class="vp-select" id="vp-mu-role">'
          +'    <option value="admin"'+(curRole==='admin'?' selected':'')+'>Admin — Assigned &amp; Self-Created Folders Only</option>'
          +'    <option value="super_admin"'+(curRole==='super_admin'?' selected':'')+'>Super Admin — Full Access to ALL Folders</option>'
          +'  </select>'
          +'</div>'
          +'<div id="vp-mu-sup-note" class="vp-note" style="display:'+(curRole==='super_admin'?'block':'none')+';">Super Admin automatically sees ALL folders across PC Drive &amp; Portal (including Admin-created folders).</div>'
          +'<div id="vp-mu-adm-box" style="display:'+(curRole==='admin'?'block':'none')+';">'
          +'  <div class="vp-field"><label>Grant Folder Access (Unchecked Super Admin folders stay hidden)</label><div class="vp-fchecklist">'+chks+'</div></div>'
          +'  <div class="vp-field"><label>Create &amp; Assign New Folder(s) (optional, comma-separated)</label><input class="vp-input" id="vp-mu-newf" placeholder="e.g. Saudi-Docs, Dubai-Files" /></div>'
          +'</div>'
          +'<div class="vp-field"><label>Storage Quota (MB, 0 = Unlimited)</label><input type="number" min="0" class="vp-input" id="vp-mu-quota" value="'+(isEdit?(editUser.quota_mb||0):0)+'" /></div>'
          +'<div class="vp-checkrow">'
          +'  <label><input type="checkbox" id="vp-mu-write"'+(!isEdit||editUser.can_write?' checked':'')+' /> Can Upload / Delete / Create</label>'
          +'  <label><input type="checkbox" id="vp-mu-dav"'+(!isEdit||editUser.webdav_enabled?' checked':'')+' /> PC Drive (WebDAV)</label>'
          +'  <label><input type="checkbox" id="vp-mu-act"'+(!isEdit||editUser.active?' checked':'')+' /> Active</label>'
          +'</div>';
        openModal(isEdit?('Edit User: '+editUser.username):'Add Storage User', body, [
          {label:'Cancel',onClick:closeModal},
          {label:'Save User',cls:'vp-btn-primary',onClick:function(){
            var picked=[];
            document.querySelectorAll('.vp-mu-fchk:checked').forEach(function(c){picked.push(c.value);});
            apiPost('user_save',{
              id: isEdit?editUser.id:'',
              username: document.getElementById('vp-mu-name').value.trim(),
              password: document.getElementById('vp-mu-pass').value,
              role: document.getElementById('vp-mu-role').value,
              allowed_folders: picked,
              new_folders: document.getElementById('vp-mu-newf').value.trim(),
              quota_mb: document.getElementById('vp-mu-quota').value,
              can_write: document.getElementById('vp-mu-write').checked?1:0,
              webdav_enabled: document.getElementById('vp-mu-dav').checked?1:0,
              active: document.getElementById('vp-mu-act').checked?1:0
            }).then(function(r){
              if(r&&r.ok){closeModal();toast(r.message||'User saved.');loadUsersAndFolders();if(curPath==='') loadDir('');}
              else toast(r&&r.error?r.error:'Failed to save user.',true);
            });
          }}
        ]);
        var rSel=document.getElementById('vp-mu-role'), sNote=document.getElementById('vp-mu-sup-note'), aBox=document.getElementById('vp-mu-adm-box');
        if(rSel&&sNote&&aBox){
          rSel.onchange=function(){
            var sup=(this.value==='super_admin');
            sNote.style.display=sup?'block':'none';
            aBox.style.display=sup?'none':'block';
          };
        }
      }

      var addBtn=document.getElementById('vp-add-user-btn');
      if(addBtn){
        addBtn.onclick=function(){
          apiGet('storage_folders').then(function(fRes){
            if(fRes&&fRes.ok) cachedFolders=fRes.folders||[];
            openUserModal(null);
          }).catch(function(){openUserModal(null);});
        };
      }
      var usrRef=document.getElementById('vp-usr-refresh-btn');
      if(usrRef) usrRef.onclick=loadUsersAndFolders;
    }

    loadDir('');
  })();
  </script>
<?php endif; ?>
</body>
</html>
