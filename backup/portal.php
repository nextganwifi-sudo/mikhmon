<?php
/**
 * NextGan Standalone Storage User Portal (/backup/portal.php)
 * 100% isolated from Mikhmon Admin & Resellers.
 * Authenticated Storage Users can ONLY access their own assigned folder (and mount it via WebDAV).
 */

error_reporting(0);
require_once dirname(__DIR__) . '/include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
@session_start();

require_once __DIR__ . '/core.php';
ngwVaultEnsureInit();

$loginError = '';

// Logout handler (clears ONLY ngw_vault_user, never disturbs anything else)
if (isset($_GET['logout'])) {
    unset($_SESSION['ngw_vault_user'], $_SESSION['ngw_vault_csrf']);
    session_write_close();
    header('Location: ./portal.php');
    exit;
}

// Login POST handler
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
            $_SESSION['ngw_vault_user'] = array(
                'id' => $auth['user']['id'],
                'username' => $auth['user']['username'],
                'role' => $auth['user']['role'] ?? 'user',
                'folder' => $auth['user']['folder'] ?? '',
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
    $cfg = ngwVaultLoadConfig();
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
session_write_close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>NextGan Storage Vault</title>
<link rel="icon" href="../img/favicon.png" />
<style>
:root{--bg:#0b1120;--card:#111827;--border:rgba(148,163,184,.2);--text:#f1f5f9;--muted:#94a3b8;--accent:#2563eb;--accent-h:#1d4ed8;--danger:#dc2626;--ok:#059669;}
*{box-sizing:border-box;}
body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;}
.vp-login-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:18px;}
.vp-login-card{width:100%;max-width:380px;background:var(--card);border:1px solid var(--border);border-radius:14px;padding:24px;box-shadow:0 20px 50px rgba(0,0,0,.45);}
.vp-brand{display:flex;align-items:center;gap:10px;font-size:18px;font-weight:700;margin-bottom:4px;}
.vp-sub{font-size:12.5px;color:var(--muted);margin-bottom:18px;}
.vp-field{margin-bottom:12px;}
.vp-field label{display:block;font-size:12px;font-weight:600;margin-bottom:5px;color:#cbd5e1;}
.vp-input{width:100%;padding:9px 11px;border-radius:8px;border:1px solid var(--border);background:#0f172a;color:var(--text);font-size:13.5px;}
.vp-input:focus{outline:none;border-color:#3b82f6;}
.vp-btn{border:1px solid var(--border);background:rgba(148,163,184,.12);color:var(--text);padding:8px 13px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:6px;text-decoration:none;}
.vp-btn:hover{background:rgba(148,163,184,.22);}
.vp-btn-primary{background:var(--accent);border-color:var(--accent);color:#fff;}
.vp-btn-primary:hover{background:var(--accent-h);}
.vp-btn-danger{background:var(--danger);border-color:var(--danger);color:#fff;}
.vp-btn-sm{padding:5px 9px;font-size:12px;}
.vp-err{background:rgba(220,38,38,.18);border:1px solid rgba(220,38,38,.45);color:#fecaca;padding:9px 11px;border-radius:8px;font-size:12.5px;margin-bottom:14px;}
.vp-topbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:12px 18px;background:var(--card);border-bottom:1px solid var(--border);}
.vp-main{max-width:1160px;margin:16px auto;padding:0 12px 28px;}
.vp-card{background:var(--card);border:1px solid var(--border);border-radius:12px;padding:14px;margin-bottom:14px;}
.vp-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;}
.vp-crumb{display:flex;flex-wrap:wrap;align-items:center;gap:4px;font-size:12.5px;padding:7px 10px;border-radius:8px;background:rgba(148,163,184,.08);margin-bottom:10px;}
.vp-crumb a{color:#93c5fd;text-decoration:none;font-weight:600;padding:2px 5px;border-radius:4px;}
.vp-dropzone{border:1.5px dashed rgba(148,163,184,.35);border-radius:8px;padding:11px;text-align:center;font-size:12.5px;color:var(--muted);margin-bottom:10px;cursor:pointer;}
.vp-dropzone.dragover{border-color:#3b82f6;background:rgba(59,130,246,.14);color:#fff;}
.vp-table-wrap{overflow-x:auto;}
.vp-table{width:100%;border-collapse:collapse;font-size:13px;}
.vp-table th,.vp-table td{padding:8px;border-bottom:1px solid rgba(148,163,184,.14);text-align:left;}
.vp-table th{font-size:11.5px;text-transform:uppercase;color:var(--muted);}
.vp-link{cursor:pointer;font-weight:600;color:var(--text);}
.vp-link:hover{color:#60a5fa;}
.vp-toast{position:fixed;right:16px;bottom:16px;padding:9px 14px;border-radius:8px;font-size:13px;font-weight:600;color:#fff;background:var(--ok);display:none;z-index:999;}
.vp-toast.err{background:var(--danger);}
.vp-modal-bg{position:fixed;inset:0;background:rgba(2,6,23,.7);display:none;align-items:center;justify-content:center;padding:14px;z-index:998;}
.vp-modal-bg.open{display:flex;}
.vp-modal{width:100%;max-width:620px;max-height:85vh;display:flex;flex-direction:column;background:var(--card);border:1px solid var(--border);border-radius:12px;overflow:hidden;}
.vp-modal-hd{display:flex;justify-content:space-between;align-items:center;padding:11px 14px;border-bottom:1px solid var(--border);font-weight:700;}
.vp-modal-bd{padding:12px 14px;overflow:auto;flex:1;}
.vp-modal-ft{display:flex;justify-content:flex-end;gap:8px;padding:10px 14px;border-top:1px solid var(--border);}
.vp-code{margin:0;white-space:pre-wrap;word-break:break-word;font-family:monospace;font-size:12px;background:#0b1120;padding:10px;border-radius:8px;}
@media (max-width:720px){.vp-hide-sm{display:none;}}
</style>
</head>
<body>
<?php if ($activeUser === null): ?>
  <div class="vp-login-wrap">
    <form class="vp-login-card" method="post" action="./portal.php">
      <div class="vp-brand">📁 NextGan Storage Vault</div>
      <div class="vp-sub">Sign in with your Storage Account to access your private files.</div>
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
    $canWrite = !empty($activeUser['can_write']);
    $webdavOk = !empty($activeUser['webdav_enabled']);
    $assignedFolderDisp = ngwVaultDisplayUserFolder($activeUser['folder'] ?? '');
  ?>
  <div class="vp-topbar">
    <div>
      <strong style="font-size:15px;">📁 NextGan Storage Vault</strong>
      <span style="font-size:12px;color:var(--muted);margin-left:8px;">
        User: <b><?= htmlspecialchars($activeUser['username'], ENT_QUOTES, 'UTF-8'); ?></b>
        <?php if ($assignedFolderDisp !== ''): ?>
        · Folder: <b><?= htmlspecialchars($assignedFolderDisp, ENT_QUOTES, 'UTF-8'); ?></b>
        <?php endif; ?>
        · Used: <b id="vp-used">--</b>
      </span>
    </div>
    <div style="display:flex;gap:8px;align-items:center;">
      <?php if ($webdavOk): ?>
      <button type="button" class="vp-btn vp-btn-sm" id="vp-dav-toggle">💻 PC Folder (WebDAV)</button>
      <?php endif; ?>
      <a href="./portal.php?logout=1" class="vp-btn vp-btn-sm vp-btn-danger">Sign Out</a>
    </div>
  </div>

  <div class="vp-main">
    <?php if ($webdavOk): ?>
    <div class="vp-card" id="vp-dav-box" style="display:none;">
      <div style="font-weight:700;margin-bottom:6px;">Mount Your Folder on PC (Windows / macOS / RaiDrive)</div>
      <div style="font-size:12.5px;color:var(--muted);margin-bottom:8px;">
        Use this WebDAV URL with your Storage username (<code><?= htmlspecialchars($activeUser['username'], ENT_QUOTES, 'UTF-8'); ?></code>) and password:
      </div>
      <div style="display:flex;gap:6px;">
        <input class="vp-input" id="vp-dav-url" readonly value="<?= htmlspecialchars($webdavUrl, ENT_QUOTES, 'UTF-8'); ?>" style="font-family:monospace;font-size:12.5px;" />
        <button type="button" class="vp-btn vp-btn-primary vp-btn-sm" id="vp-dav-copy">Copy</button>
      </div>
    </div>
    <?php endif; ?>

    <div class="vp-card">
      <div class="vp-toolbar">
        <div style="display:flex;flex-wrap:wrap;gap:6px;">
          <?php if ($canWrite): ?>
          <button type="button" class="vp-btn vp-btn-primary vp-btn-sm" id="vp-upload-btn">⬆ Upload Files</button>
          <input type="file" id="vp-file-in" multiple style="display:none;" />
          <button type="button" class="vp-btn vp-btn-sm" id="vp-mkdir-btn">📁 New Folder</button>
          <?php endif; ?>
          <button type="button" class="vp-btn vp-btn-sm" id="vp-zip-btn">📦 Download ZIP</button>
        </div>
        <button type="button" class="vp-btn vp-btn-sm" id="vp-refresh-btn">↻ Refresh</button>
      </div>

      <div class="vp-crumb" id="vp-crumb"></div>

      <?php if ($canWrite): ?>
      <div class="vp-dropzone" id="vp-dropzone">Drag &amp; drop files here or click to upload</div>
      <?php endif; ?>

      <div class="vp-table-wrap">
        <table class="vp-table">
          <thead>
            <tr>
              <th>Name</th>
              <th style="width:95px;">Size</th>
              <th class="vp-hide-sm" style="width:140px;">Modified</th>
              <th style="width:170px;text-align:right;">Actions</th>
            </tr>
          </thead>
          <tbody id="vp-tbody">
            <tr><td colspan="4" style="text-align:center;padding:18px;color:var(--muted);">Loading...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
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
    var API = './api.php';
    var curPath = '';

    function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
    function toast(msg, err){
      var el=document.getElementById('vp-toast');
      el.textContent=msg; el.className='vp-toast'+(err?' err':''); el.style.display='block';
      setTimeout(function(){el.style.display='none';}, 3200);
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
      if(!(data instanceof FormData)&&data){Object.keys(data).forEach(function(k){fd.append(k,data[k]);});}
      fd.append('scope','portal'); fd.append('action',action); fd.append('csrf_token',CSRF);
      return fetch(API,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();});
    }

    function renderCrumb(path){
      var h='<a href="javascript:void(0)" data-p="">Home</a>';
      if(path){
        var acc='';
        path.split('/').forEach(function(seg){
          acc=acc?(acc+'/'+seg):seg;
          h+=' / <a href="javascript:void(0)" data-p="'+esc(acc)+'">'+esc(seg)+'</a>';
        });
      }
      var el=document.getElementById('vp-crumb'); el.innerHTML=h;
      el.querySelectorAll('a[data-p]').forEach(function(a){a.onclick=function(){loadDir(this.getAttribute('data-p'));};});
    }

    function loadDir(path){
      curPath=path||''; renderCrumb(curPath);
      var tb=document.getElementById('vp-tbody');
      tb.innerHTML='<tr><td colspan="4" style="text-align:center;padding:16px;color:var(--muted);">Loading...</td></tr>';
      apiGet('list',{path:curPath}).then(function(res){
        if(!res||!res.ok){tb.innerHTML='<tr><td colspan="4" style="color:#f87171;">'+esc(res&&res.error?res.error:'Error')+'</td></tr>';return;}
        document.getElementById('vp-used').textContent=res.used_human+(res.quota_mb>0?(' / '+res.quota_mb+' MB'):'');
        var items=res.items||[];
        if(!items.length){tb.innerHTML='<tr><td colspan="4" style="text-align:center;padding:20px;color:var(--muted);">Folder is empty.</td></tr>';return;}
        var html='';
        items.forEach(function(it){
          var isDir=it.type==='dir';
          var acts='';
          if(!isDir&&it.previewable) acts+='<button type="button" class="vp-btn vp-btn-sm" data-a="prev" data-p="'+esc(it.path)+'">View</button> ';
          if(isDir) acts+='<a class="vp-btn vp-btn-sm" href="'+API+'?scope=portal&action=download_zip&path='+encodeURIComponent(it.path)+'">ZIP</a> ';
          else acts+='<a class="vp-btn vp-btn-sm" href="'+API+'?scope=portal&action=download&path='+encodeURIComponent(it.path)+'">Download</a> ';
          if(CAN_WRITE){
            acts+='<button type="button" class="vp-btn vp-btn-sm" data-a="ren" data-p="'+esc(it.path)+'" data-n="'+esc(it.name)+'">Rename</button> ';
            acts+='<button type="button" class="vp-btn vp-btn-sm vp-btn-danger" data-a="del" data-p="'+esc(it.path)+'" data-n="'+esc(it.name)+'">Del</button>';
          }
          html+='<tr><td><span class="vp-link" data-t="'+(isDir?'dir':(it.previewable?'prev':'dl'))+'" data-p="'+esc(it.path)+'">'+(isDir?'📁 ':'📄 ')+esc(it.name)+'</span></td>'
            +'<td>'+esc(it.size_human)+'</td><td class="vp-hide-sm">'+esc(it.mtime_human)+'</td>'
            +'<td style="text-align:right;white-space:nowrap;">'+acts+'</td></tr>';
        });
        tb.innerHTML=html;
        tb.querySelectorAll('.vp-link').forEach(function(el){
          el.onclick=function(){
            var t=this.getAttribute('data-t'), p=this.getAttribute('data-p');
            if(t==='dir') loadDir(p);
            else if(t==='prev') previewFile(p);
            else window.location.href=API+'?scope=portal&action=download&path='+encodeURIComponent(p);
          };
        });
        tb.querySelectorAll('button[data-a]').forEach(function(b){
          b.onclick=function(){
            var a=this.getAttribute('data-a'), p=this.getAttribute('data-p'), n=this.getAttribute('data-n');
            if(a==='prev') previewFile(p);
            else if(a==='ren'){
              openModal('Rename','<input class="vp-input" id="vp-ren-in" value="'+esc(n)+'" />',[
                {label:'Cancel',onClick:closeModal},
                {label:'Save',cls:'vp-btn-primary',onClick:function(){
                  var nn=document.getElementById('vp-ren-in').value.trim(); if(!nn)return;
                  apiPost('rename',{path:p,new_name:nn}).then(function(r){
                    if(r&&r.ok){closeModal();toast('Renamed.');loadDir(curPath);} else toast(r&&r.error?r.error:'Failed',true);
                  });
                }}
              ]);
            } else if(a==='del'){
              openModal('Delete','<p>Delete <b>'+esc(n)+'</b>?</p>',[
                {label:'Cancel',onClick:closeModal},
                {label:'Delete',cls:'vp-btn-danger',onClick:function(){
                  apiPost('delete',{path:p}).then(function(r){
                    closeModal();
                    if(r&&r.ok){toast('Deleted.');loadDir(curPath);} else toast(r&&r.error?r.error:'Failed',true);
                  });
                }}
              ]);
            }
          };
        });
      });
    }

    function previewFile(p){
      apiGet('preview',{path:p}).then(function(r){
        if(!r||!r.ok){toast(r&&r.error?r.error:'Cannot preview',true);return;}
        openModal(r.name,'<pre class="vp-code">'+esc(r.content)+'</pre>',[{label:'Close',onClick:closeModal}]);
      });
    }

    function doUpload(files){
      if(!files||!files.length) return;
      var fd=new FormData(); fd.append('path',curPath);
      for(var i=0;i<files.length;i++) fd.append('files[]',files[i]);
      apiPost('upload',fd).then(function(r){
        if(r&&r.ok){toast('Uploaded!');loadDir(curPath);} else toast(r&&r.error?r.error:'Upload failed',true);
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
        openModal('New Folder','<input class="vp-input" id="vp-mk-in" placeholder="Folder name" />',[
          {label:'Cancel',onClick:closeModal},
          {label:'Create',cls:'vp-btn-primary',onClick:function(){
            var nm=document.getElementById('vp-mk-in').value.trim(); if(!nm)return;
            apiPost('mkdir',{path:curPath,name:nm}).then(function(r){
              if(r&&r.ok){closeModal();toast('Folder created.');loadDir(curPath);} else toast(r&&r.error?r.error:'Failed',true);
            });
          }}
        ]);
      };
    }

    document.getElementById('vp-zip-btn').onclick=function(){
      window.location.href=API+'?scope=portal&action=download_zip&path='+encodeURIComponent(curPath);
    };
    document.getElementById('vp-refresh-btn').onclick=function(){loadDir(curPath);};

    var davBtn=document.getElementById('vp-dav-toggle');
    if(davBtn){
      davBtn.onclick=function(){
        var box=document.getElementById('vp-dav-box');
        box.style.display=(box.style.display==='none')?'block':'none';
      };
      document.getElementById('vp-dav-copy').onclick=function(){
        var v=document.getElementById('vp-dav-url').value;
        if(navigator.clipboard) navigator.clipboard.writeText(v).then(function(){toast('WebDAV URL copied!');});
      };
    }

    loadDir('');
  })();
  </script>
<?php endif; ?>
</body>
</html>
