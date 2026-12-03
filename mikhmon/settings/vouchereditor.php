<?php
/*
 *  Copyright (C) 2018 Laksamadi Guko.
 *  NextGan WiFi Solution — Unified Template Editor & Integrated Logo Manager
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 */
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
if (session_status() !== PHP_SESSION_ACTIVE) {
	@session_start();
}
error_reporting(0);
if (!isset($_SESSION["mikhmon"])) {
	header("Location:../admin.php?id=login");
	exit;
}
$editorCsrfToken = ngwCsrfToken('ngw_editor_csrf');

// Load router configuration and access control before resolving a preview session.
$session = isset($_GET['session']) ? trim((string)$_GET['session']) : '';
include_once('./include/config.php');
include_once('./include/reseller_acl.php');
$isAdminUser = isMikhmonAdmin();
$isSuperAdminUser = isMikhmonAdminStore();

// Template previews need a real, accessible RouterOS session for router-specific
// variables. Preserve the selected session; otherwise pick the first accessible one.
if ($session !== '' && !canAccessRouterSession($session)) {
    $session = '';
}
if ($session === '' && isset($data) && is_array($data)) {
    foreach (array_keys($data) as $candidateSession) {
        if ($candidateSession === 'mikhmon' || !isset($data[$candidateSession]) || !is_array($data[$candidateSession])) {
            continue;
        }
        if (canAccessRouterSession((string)$candidateSession)) {
            $session = (string)$candidateSession;
            break;
        }
    }
}
include_once('./include/readcfg.php');

$url = $_SERVER['REQUEST_URI'];
$telplate = isset($_GET['template']) && $_GET['template'] !== '' ? $_GET['template'] : 'default';

$canEditTemplate = hasResellerPermission('manage_global_templates') || hasResellerPermission('edit_own_template') || hasResellerPermission('save_own_template');
$currentReseller = getCurrentResellerRecord();
$targetReseller = null;
$targetAdminRecord = null;
$targetAdminId = '';

if (!$isAdminUser) {
	if (!hasResellerPermission('edit_own_template') && !hasResellerPermission('preview_assigned_template')) {
		requireResellerPermission('edit_own_template', './?session=' . urlencode($session));
	}
	$targetReseller = $currentReseller;
} else {
	if (!$isSuperAdminUser && !$canEditTemplate && !hasResellerPermission('preview_assigned_template')) {
		requireResellerPermission('edit_own_template', './admin.php?id=sessions');
	}
	$reqResParam = isset($_GET['reseller_id']) ? trim((string)$_GET['reseller_id']) : '';
	$reqAdminParam = isset($_GET['admin_id']) ? trim((string)$_GET['admin_id']) : '';
	if ($reqResParam !== '' && $reqResParam !== 'global' && $reqResParam !== 'self') {
		$candidateRes = findResellerByIdOrUsername($reqResParam);
		if (!$candidateRes || !canCurrentAdminAccessReseller($candidateRes)) {
			http_response_code(403);
			exit('Access denied: You can only manage your own resellers.');
		}
		$targetReseller = $candidateRes;
	}
	if ($targetReseller === null) {
		if ($isSuperAdminUser) {
			if ($reqAdminParam !== '' && $reqAdminParam !== 'global') {
				$candAdm = findAdminUserByIdOrUsername($reqAdminParam);
				if (is_array($candAdm) && isset($candAdm['admin_role']) && $candAdm['admin_role'] === 'admin') {
					$targetAdminRecord = $candAdm;
					$targetAdminId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$candAdm['id']);
				}
			}
		} else {
			// Regular Admin always defaults to their own isolated Admin template (never Super Admin's Global template)
			$targetAdminRecord = getCurrentAdminRecord();
			$targetAdminId = getCurrentAdminTemplateId();
		}
	}
}

$targetResId = ($targetReseller !== null && isset($targetReseller['id']))
	? preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$targetReseller['id'])
	: '';
if ($targetResId !== '') {
	$canMutateCurrentScope = ($isSuperAdminUser || hasResellerPermission('save_own_template') || hasResellerPermission('edit_own_template') || hasResellerPermission('manage_global_templates'));
	$canManageCurrentLogo = $canMutateCurrentScope;
} elseif ($targetAdminId !== '') {
	$canMutateCurrentScope = ($isSuperAdminUser || hasResellerPermission('save_own_template') || hasResellerPermission('edit_own_template'));
	$canManageCurrentLogo = $canMutateCurrentScope;
} else {
	$canMutateCurrentScope = ($isSuperAdminUser && hasResellerPermission('manage_global_templates'));
	$canManageCurrentLogo = $isSuperAdminUser;
}

if ($targetResId !== '') {
	ensureResellerTemplateFiles($targetResId);
} elseif ($targetAdminId !== '') {
	ensureAdminTemplateFiles($targetAdminId);
}

$resQuerySuffix = '';
if ($isAdminUser && $targetResId !== '') {
	$resQuerySuffix = '&reseller_id=' . urlencode($targetResId);
} elseif ($isSuperAdminUser && $targetAdminId !== '') {
	$resQuerySuffix = '&admin_id=' . urlencode($targetAdminId);
}
$editorRouteBase = (isset($_GET['hotspot']) && $_GET['hotspot'] === 'template-editor')
	? './?hotspot=template-editor'
	: './admin.php?id=editor';

if ($telplate == "thermal") {
	$telplatet = "template-thermal";
	$defaultSource = "default-thermal";
	$popup = "./voucher/vpreview.php?usermode=up&user=m&qr=no&variant=thermal&session=" . urlencode($session) . $resQuerySuffix;
	$popupQR = "./voucher/vpreview.php?usermode=up&user=m&qr=yes&variant=thermal&session=" . urlencode($session) . $resQuerySuffix;
} elseif ($telplate == "small") {
	$telplatet = "template-small";
	$defaultSource = "default-small";
	$popup = "./voucher/vpreview.php?usermode=up&small=yes&qr=no&variant=small&session=" . urlencode($session) . $resQuerySuffix;
	$popupQR = "./voucher/vpreview.php?usermode=up&small=yes&qr=yes&variant=small&session=" . urlencode($session) . $resQuerySuffix;
} else {
	$telplate = "default";
	$telplatet = "template";
	$defaultSource = "default";
	$popup = "./voucher/vpreview.php?usermode=up&qr=no&variant=default&session=" . urlencode($session) . $resQuerySuffix;
	$popupQR = "./voucher/vpreview.php?usermode=up&qr=yes&variant=default&session=" . urlencode($session) . $resQuerySuffix;
}

$editorMsg = '';
$editorErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !ngwValidateCsrf(isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '', 'ngw_editor_csrf')) {
	$editorErr = 'Security token expired or invalid. Reload this page and try again.';
	unset($_POST['reset_to_default'], $_POST['upload_logo'], $_POST['remove_logo'], $_POST['save']);
}

// ============================================================================
// 1. ACTION HANDLER: RESET TO SYSTEM DEFAULT (TEMPLATE & LOGO)
// ============================================================================
if (isset($_POST['reset_to_default'])) {
	if ($targetResId !== '') {
		// Reseller scope reset
		$canReset = $isSuperAdminUser || hasResellerPermission('edit_own_template') || hasResellerPermission('manage_global_templates');
		if (!$canReset) {
			$editorErr = 'Access Denied: You do not have permission to reset template.';
		} else {
			$resTplDir = './uploads/reseller-templates/' . $targetResId;
			if (!is_dir($resTplDir)) {
				@mkdir($resTplDir, 0755, true);
			}
			// Overwrite all templates for this reseller with clean system defaults
			@copy('./voucher/default.php', $resTplDir . '/template.php');
			@copy('./voucher/default-thermal.php', $resTplDir . '/template-thermal.php');
			@copy('./voucher/default-small.php', $resTplDir . '/template-small.php');
			// Clean backup / draft files
			@unlink($resTplDir . '/template.bak.php');
			@unlink($resTplDir . '/template-thermal.bak.php');
			@unlink($resTplDir . '/template-small.bak.php');
			@unlink($resTplDir . '/logo.png');

			// Remove reseller custom logo
			removeResellerCustomLogo($targetResId);
			if (isset($_SESSION['mikhmon_reseller_id']) && (string)$_SESSION['mikhmon_reseller_id'] === (string)$targetResId) {
				$_SESSION['mikhmon_logo_filename'] = '';
			}
			$targetReseller = findResellerByIdOrUsername($targetResId);
			$editorMsg = 'Reseller template and logo successfully reset to default!';
			if (function_exists('ngwRecordActivity')) {
				ngwRecordActivity('template_reset', array('target' => isset($targetReseller['username']) ? $targetReseller['username'] : $targetResId));
			}
		}
	} elseif ($targetAdminId !== '') {
		// Isolated Admin scope reset
		if (!$canMutateCurrentScope) {
			$editorErr = 'Access Denied: You do not have permission to reset this template.';
		} else {
			$admTplDir = './uploads/admin-templates/' . $targetAdminId;
			if (!is_dir($admTplDir)) {
				@mkdir($admTplDir, 0755, true);
			}
			@copy('./voucher/default.php', $admTplDir . '/template.php');
			@copy('./voucher/default-thermal.php', $admTplDir . '/template-thermal.php');
			@copy('./voucher/default-small.php', $admTplDir . '/template-small.php');
			removeAdminCustomLogo($targetAdminId);
			$admLabel = ($targetAdminRecord !== null && !empty($targetAdminRecord['name']))
				? $targetAdminRecord['name']
				: ($targetAdminRecord !== null && !empty($targetAdminRecord['username']) ? $targetAdminRecord['username'] : $targetAdminId);
			$editorMsg = 'Admin template and logo (' . htmlspecialchars($admLabel) . ') reset to system default!';
			if (function_exists('ngwRecordActivity')) {
				ngwRecordActivity('template_reset', array('target' => 'Admin: ' . $admLabel));
			}
		}
	} else {
		// Super Admin Global scope reset
		if (!$isSuperAdminUser || !hasResellerPermission('manage_global_templates')) {
			$editorErr = 'Access Denied: Only Super Administrator can reset global templates.';
		} else {
			@copy('./voucher/default.php', './voucher/template.php');
			@copy('./voucher/default-thermal.php', './voucher/template-thermal.php');
			@copy('./voucher/default-small.php', './voucher/template-small.php');
			$editorMsg = 'Super Admin global template files reset to system default!';
			if (function_exists('ngwRecordActivity')) {
				ngwRecordActivity('template_reset', array('target' => 'Global Templates'));
			}
		}
	}
}

// ============================================================================
// 2. ACTION HANDLER: INLINE LOGO UPLOAD
// ============================================================================
elseif (isset($_POST['upload_logo']) && isset($_FILES['voucher_logo'])) {
	if ($targetResId !== '') {
		$canUpload = $isSuperAdminUser || hasResellerPermission('edit_own_template') || hasResellerPermission('save_own_template') || hasResellerPermission('manage_global_templates');
		if (!$canUpload) {
			$editorErr = 'Access Denied: You do not have permission to upload logo.';
		} else {
			$upRes = handleResellerLogoUpload($targetResId, $_FILES['voucher_logo']);
			if ($upRes['ok']) {
				$allRes = loadResellers();
				foreach ($allRes as $idx => $rItem) {
					if ((string)$rItem['id'] === (string)$targetResId) {
						$allRes[$idx]['logo_filename'] = $upRes['filename'];
					}
				}
				saveResellers($allRes);
				if (isset($_SESSION['mikhmon_reseller_id']) && (string)$_SESSION['mikhmon_reseller_id'] === (string)$targetResId) {
					$_SESSION['mikhmon_logo_filename'] = $upRes['filename'];
				}
				$targetReseller = findResellerByIdOrUsername($targetResId);
				$editorMsg = 'Logo (' . htmlspecialchars($upRes['filename']) . ') successfully uploaded for reseller ' . htmlspecialchars($targetReseller['name']) . '!';
				if (function_exists('ngwRecordActivity')) {
					ngwRecordActivity('logo_uploaded', array('target' => isset($targetReseller['username']) ? $targetReseller['username'] : $targetResId, 'detail' => $upRes['filename']));
				}
			} else {
				$editorErr = $upRes['error'];
			}
		}
	} elseif ($targetAdminId !== '') {
		if (!$canManageCurrentLogo) {
			$editorErr = 'Access Denied: You do not have permission to upload logo.';
		} else {
			$upAdm = handleAdminLogoUpload($targetAdminId, $_FILES['voucher_logo']);
			if ($upAdm['ok']) {
				$admLabel = ($targetAdminRecord !== null && !empty($targetAdminRecord['name']))
					? $targetAdminRecord['name']
					: ($targetAdminRecord !== null && !empty($targetAdminRecord['username']) ? $targetAdminRecord['username'] : $targetAdminId);
				$editorMsg = 'Logo (' . htmlspecialchars($upAdm['filename']) . ') successfully uploaded for admin ' . htmlspecialchars($admLabel) . '!';
				if (function_exists('ngwRecordActivity')) {
					ngwRecordActivity('logo_uploaded', array('target' => 'Admin: ' . $admLabel, 'detail' => $upAdm['filename']));
				}
			} else {
				$editorErr = $upAdm['error'];
			}
		}
	} else {
		$safeSessUpload = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$session);
		if (!$isSuperAdminUser) {
			$editorErr = 'Access Denied: Only Super Administrator can modify global logos.';
		} else {
			$logoFile = $_FILES['voucher_logo'];
			$imgInfo = @getimagesize($logoFile['tmp_name']);
			if ($imgInfo === false) {
				$editorErr = 'Uploaded file is not a valid image.';
			} elseif ($logoFile['size'] > 2 * 1024 * 1024) {
				$editorErr = 'Logo file size exceeds 2 MB limit.';
			} else {
				$dest = ($safeSessUpload !== '') ? ('./img/logo-' . $safeSessUpload . '.png') : './img/logo.png';
				if (@move_uploaded_file($logoFile['tmp_name'], $dest)) {
					if (is_dir('./images')) {
						@copy($dest, './images/' . basename($dest));
					}
					$editorMsg = 'Session logo successfully updated!';
					if (function_exists('ngwRecordActivity')) {
						ngwRecordActivity('logo_uploaded', array('router' => (string)$session, 'target' => basename($dest)));
					}
				} else {
					$editorErr = 'Failed to save uploaded logo on server.';
				}
			}
		}
	}
}

// ============================================================================
// 3. ACTION HANDLER: REMOVE CUSTOM LOGO
// ============================================================================
elseif (isset($_POST['remove_logo'])) {
	if (!$canManageCurrentLogo) {
		$editorErr = 'Access Denied: You do not have permission to remove logos.';
	} elseif ($targetResId !== '') {
		removeResellerCustomLogo($targetResId);
		@unlink('./uploads/reseller-templates/' . $targetResId . '/logo.png');
		if (isset($_SESSION['mikhmon_reseller_id']) && (string)$_SESSION['mikhmon_reseller_id'] === (string)$targetResId) {
			$_SESSION['mikhmon_logo_filename'] = '';
		}
		$targetReseller = findResellerByIdOrUsername($targetResId);
		$editorMsg = 'Custom logo removed. Reverted to default system logo.';
		if (function_exists('ngwRecordActivity')) {
			ngwRecordActivity('logo_removed', array('target' => isset($targetReseller['username']) ? $targetReseller['username'] : $targetResId));
		}
	} elseif ($targetAdminId !== '') {
		removeAdminCustomLogo($targetAdminId);
		$admLabel = ($targetAdminRecord !== null && !empty($targetAdminRecord['name']))
			? $targetAdminRecord['name']
			: ($targetAdminRecord !== null && !empty($targetAdminRecord['username']) ? $targetAdminRecord['username'] : $targetAdminId);
		$editorMsg = 'Admin custom logo removed. Reverted to default logo.';
		if (function_exists('ngwRecordActivity')) {
			ngwRecordActivity('logo_removed', array('target' => 'Admin: ' . $admLabel));
		}
	} else {
		$safeSess = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$session);
		if ($safeSess !== '' && canAccessRouterSession($session) && is_file('./img/logo-' . $safeSess . '.png')) {
			@unlink('./img/logo-' . $safeSess . '.png');
			if (is_file('./images/logo-' . $safeSess . '.png')) {
				@unlink('./images/logo-' . $safeSess . '.png');
			}
			$editorMsg = 'Session logo removed. Reverted to global default logo.';
			if (function_exists('ngwRecordActivity')) {
				ngwRecordActivity('logo_removed', array('router' => (string)$session, 'target' => 'logo-' . $safeSess . '.png'));
			}
		} else {
			$editorMsg = 'Using global default logo.';
		}
	}
}

// ============================================================================
// 4. ACTION HANDLER: SAVE TEMPLATE
// ============================================================================
elseif (isset($_POST['save'])) {
	$data = isset($_POST['editor']) ? $_POST['editor'] : '';
	if ($targetResId !== '') {
		$canSave = $isSuperAdminUser || hasResellerPermission('save_own_template') || hasResellerPermission('edit_own_template') || hasResellerPermission('manage_global_templates');
		if (!$canSave) {
			$editorErr = 'Access Denied: You do not have save_own_template permission.';
		} else {
			$resTplDir = './uploads/reseller-templates/' . $targetResId;
			if (!is_dir($resTplDir)) {
				@mkdir($resTplDir, 0755, true);
			}
			$activePath = $resTplDir . '/' . $telplatet . '.php';
			if (@file_put_contents($activePath, $data) !== false) {
				$editorMsg = 'Template saved for reseller ' . htmlspecialchars($targetReseller['name']) . ' (' . htmlspecialchars($targetReseller['template_code']) . ').';
				if (function_exists('ngwRecordActivity')) {
					ngwRecordActivity('template_saved', array('target' => isset($targetReseller['username']) ? $targetReseller['username'] : $targetResId, 'detail' => $telplatet . '.php'));
				}
			} else {
				$editorErr = 'Cannot write template file: ' . htmlspecialchars($activePath);
			}
		}
	} elseif ($targetAdminId !== '') {
		if (!$canMutateCurrentScope) {
			$editorErr = 'Access Denied: You do not have permission to save this template.';
		} else {
			$admTplDir = './uploads/admin-templates/' . $targetAdminId;
			if (!is_dir($admTplDir)) {
				@mkdir($admTplDir, 0755, true);
			}
			$activePath = $admTplDir . '/' . $telplatet . '.php';
			if (@file_put_contents($activePath, $data) !== false) {
				$admLabel = ($targetAdminRecord !== null && !empty($targetAdminRecord['name']))
					? $targetAdminRecord['name']
					: ($targetAdminRecord !== null && !empty($targetAdminRecord['username']) ? $targetAdminRecord['username'] : $targetAdminId);
				$editorMsg = 'Template saved for admin ' . htmlspecialchars($admLabel) . ' (' . htmlspecialchars($telplatet) . '.php).';
				if (function_exists('ngwRecordActivity')) {
					ngwRecordActivity('template_saved', array('target' => 'Admin: ' . $admLabel, 'detail' => $telplatet . '.php'));
				}
			} else {
				$editorErr = 'Cannot write template file: ' . htmlspecialchars($activePath);
			}
		}
	} else {
		if (!$isSuperAdminUser || !hasResellerPermission('manage_global_templates')) {
			$editorErr = 'Access Denied: Only Super Administrator can modify global voucher templates.';
		} else {
			$template = './voucher/' . $telplatet . '.php';
			$handle = @fopen($template, 'w');
			if ($handle) {
				fwrite($handle, $data);
				fclose($handle);
				$editorMsg = 'Super Admin global template (' . htmlspecialchars($telplatet) . '.php) saved.';
				if (function_exists('ngwRecordActivity')) {
					ngwRecordActivity('template_saved', array('target' => 'Global: ' . $telplatet . '.php'));
				}
			} else {
				$editorErr = 'Cannot open file: ' . htmlspecialchars($template);
			}
		}
	}
}

// Resolve active content to load in editor
$loadedTemplateContent = '';
if ($targetResId !== '') {
	$resFile = './uploads/reseller-templates/' . $targetResId . '/' . $telplatet . '.php';
	if (is_file($resFile)) {
		$loadedTemplateContent = @file_get_contents($resFile);
	} else {
		$loadedTemplateContent = @file_get_contents('./voucher/' . $defaultSource . '.php');
	}
} elseif ($targetAdminId !== '') {
	$admFile = './uploads/admin-templates/' . $targetAdminId . '/' . $telplatet . '.php';
	if (is_file($admFile)) {
		$loadedTemplateContent = @file_get_contents($admFile);
	} else {
		$loadedTemplateContent = @file_get_contents('./voucher/' . $defaultSource . '.php');
	}
} else {
	$loadedTemplateContent = @file_get_contents('./voucher/' . $telplatet . '.php');
}
if ($loadedTemplateContent === false || $loadedTemplateContent === '') {
	$loadedTemplateContent = @file_get_contents('./voucher/' . $defaultSource . '.php');
}

// Resolve active logo and custom status
$activeLogoUrl = resolveActiveVoucherLogo($session, './', true, $targetResId, $targetAdminId);
$hasCustomLogo = false;
if ($targetResId !== '') {
	$resLogoFile = isset($targetReseller['logo_filename']) ? (string)$targetReseller['logo_filename'] : '';
	if ($resLogoFile !== '' && is_file('./uploads/reseller-logos/' . $targetResId . '/' . $resLogoFile)) {
		$hasCustomLogo = true;
	} elseif (is_file('./uploads/reseller-templates/' . $targetResId . '/logo.png')) {
		$hasCustomLogo = true;
	}
} elseif ($targetAdminId !== '') {
	if (function_exists('getAdminCustomLogoRelativePath') && getAdminCustomLogoRelativePath($targetAdminId) !== '') {
		$hasCustomLogo = true;
	}
} elseif (!empty($session)) {
	$safeSessCheck = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$session);
	if ($safeSessCheck !== '' && is_file('./img/logo-' . $safeSessCheck . '.png')) {
		$hasCustomLogo = true;
	}
}
?>

<!-- CodeMirror & styles -->
<link rel="stylesheet" href="./css/editor.min.css">
<script src="./js/editor.min.js"></script>

<style>
.CodeMirror {
  border: 1px solid #2f353a;
  height: 520px;
}
textarea {
  font-size: 12px;
  border: 1px solid #2f353a;
}
.tpl-logo-preview-box {
  background: #f8f9fa;
  border: 1px dashed #ced4da;
  border-radius: 6px;
  padding: 10px;
  text-align: center;
  min-height: 80px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 8px;
}
</style>

<?php $isBn = (isset($langid) && $langid === 'bn') || (isset($_SESSION['lang']) && $_SESSION['lang'] === 'bn'); ?>
<div class="row">
	<div class="col-9">
		<div class="card">
			<div class="card-header">
				<h3>
					<i class="fa fa-edit"></i> <?= isset($_template_editor) ? $_template_editor : 'Template Editor'; ?>
					<?php if ($targetReseller !== null) { ?>
						<span style="font-size:12px; margin-left:8px; padding:3px 10px; border-radius:4px; background:#1f6feb; color:#fff; font-weight:normal;">
							<?= $isBn ? 'রিসেলার' : 'Reseller'; ?> #<?= htmlspecialchars($targetReseller['id']); ?> | <?= htmlspecialchars($targetReseller['name']); ?> (<?= htmlspecialchars($targetReseller['template_code']); ?>)
						</span>
					<?php } elseif ($targetAdminId !== '') {
						$admBadgeName = ($targetAdminRecord !== null && !empty($targetAdminRecord['name']))
							? $targetAdminRecord['name']
							: ($targetAdminRecord !== null && !empty($targetAdminRecord['username']) ? $targetAdminRecord['username'] : $targetAdminId);
					?>
						<span style="font-size:12px; margin-left:8px; padding:3px 10px; border-radius:4px; background:#7c3aed; color:#fff; font-weight:normal;">
							<?= $isBn ? 'অ্যাডমিন টেমপ্লেট' : 'Admin Template'; ?> | <?= htmlspecialchars($admBadgeName); ?>
						</span>
					<?php } else { ?>
						<span style="font-size:12px; margin-left:8px; padding:3px 10px; border-radius:4px; background:#2ea043; color:#fff; font-weight:normal;">
							<?= $isBn ? 'সুপার অ্যাডমিন (গ্লোবাল)' : 'Super Admin (Global)'; ?>
						</span>
					<?php } ?>
				</h3>
			</div>

			<div class="card-body">
				<?php if ($editorMsg !== '') { ?>
					<div style="padding:10px 14px; margin-bottom:12px; border-radius:4px; color:#fff;" class="bg-success">
						<i class="fa fa-check-circle"></i> <?= $editorMsg; ?>
					</div>
				<?php } ?>
				<?php if ($editorErr !== '') { ?>
					<div style="padding:10px 14px; margin-bottom:12px; border-radius:4px; color:#fff;" class="bg-danger">
						<i class="fa fa-ban"></i> <?= $editorErr; ?>
					</div>
				<?php } ?>

				<!-- Top Action Toolbar -->
				<form autocomplete="off" method="post" action="" enctype="multipart/form-data">
					<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($editorCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
					<table class="table" style="margin-bottom:10px;">
						<tr>
							<td style="padding:4px 0;">
								<div class="row" style="align-items:center;">
									<div class="col-6 col-box-12" style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
										<?php if ($canMutateCurrentScope) { ?>
											<button type="submit" title="Save Template" class="btn bg-primary" name="save">
												<i class="fa fa-save"></i> <?= $_save ?>
											</button>

											<button type="submit" name="reset_to_default" class="btn bg-danger" onclick="return confirm('<?= $isBn ? 'আপনি কি এই টেমপ্লেট ও লোগো সিস্টেম ডিফল্টে রিসেট করতে চান?' : 'Are you sure you want to reset this template and logo to clean system defaults?'; ?>');" title="Reset template and logo to system defaults">
												<i class="fa fa-refresh"></i> <?= $isBn ? 'ডিফল্টে রিসেট' : 'Reset to Default'; ?>
											</button>
										<?php } ?>

										<a class="btn bg-green" href="<?= htmlspecialchars($popup, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="Preview voucher with Logo">
											<i class="fa fa-image"></i> <?= $isBn ? 'ভাউচার প্রিভিউ' : 'Voucher'; ?>
										</a>
										<a class="btn bg-green" href="<?= htmlspecialchars($popupQR, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="Preview voucher with QR">
											<i class="fa fa-qrcode"></i> QR
										</a>
									</div>

									<div class="col-6 col-box-12 pd-t-5 pd-b-5">
										<div class="input-group" style="justify-content:flex-end;">
											<?php if ($isAdminUser) {
												$allResList = getAccessibleResellers();
												$regularAdminsList = array();
												if ($isSuperAdminUser && function_exists('loadAdminUsers')) {
													foreach (loadAdminUsers() as $admOpt) {
														if (is_array($admOpt) && isset($admOpt['admin_role']) && $admOpt['admin_role'] === 'admin') {
															$regularAdminsList[] = $admOpt;
														}
													}
												}
												$selfAdminLabel = ($targetAdminRecord !== null && !empty($targetAdminRecord['name']))
													? $targetAdminRecord['name']
													: (isset($_SESSION['mikhmon']) ? (string)$_SESSION['mikhmon'] : 'Admin');
											?>
												<div class="input-group-4">
													<select style="padding:5px;" class="group-item group-item-l" onchange="window.location.href=this.value;">
														<?php if ($isSuperAdminUser) { ?>
															<option value="<?= $editorRouteBase; ?>&template=<?= urlencode($telplate); ?>&session=<?= urlencode($session); ?>&reseller_id=global" <?= ($targetResId === '' && $targetAdminId === '') ? 'selected' : ''; ?>><?= $isBn ? 'সুপার অ্যাডমিন (গ্লোবাল)' : 'Super Admin (Global)'; ?></option>
															<?php if (!empty($regularAdminsList)) { ?>
																<optgroup label="<?= $isBn ? 'অ্যাডমিন টেমপ্লেট' : 'Admin Templates'; ?>">
																<?php foreach ($regularAdminsList as $admOpt) {
																	$admOptId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$admOpt['id']);
																	$admOptDisp = !empty($admOpt['name']) ? $admOpt['name'] : $admOpt['username'];
																?>
																	<option value="<?= $editorRouteBase; ?>&template=<?= urlencode($telplate); ?>&session=<?= urlencode($session); ?>&admin_id=<?= urlencode($admOptId); ?>" <?= ($targetResId === '' && $targetAdminId === $admOptId) ? 'selected' : ''; ?>>
																		<?= $isBn ? 'অ্যাডমিন' : 'Admin'; ?>: <?= htmlspecialchars($admOptDisp); ?> (<?= htmlspecialchars($admOpt['username']); ?>)
																	</option>
																<?php } ?>
																</optgroup>
															<?php } ?>
														<?php } else { ?>
															<option value="<?= $editorRouteBase; ?>&template=<?= urlencode($telplate); ?>&session=<?= urlencode($session); ?>&reseller_id=self" <?= ($targetResId === '') ? 'selected' : ''; ?>>
																<?= $isBn ? 'আমার টেমপ্লেট' : 'My Template'; ?> (<?= htmlspecialchars($selfAdminLabel); ?>)
															</option>
														<?php } ?>
														<?php if (!empty($allResList)) { ?>
															<optgroup label="<?= $isBn ? 'রিসেলার টেমপ্লেট' : 'Reseller Templates'; ?>">
															<?php foreach ($allResList as $rOpt) { ?>
																<option value="<?= $editorRouteBase; ?>&template=<?= urlencode($telplate); ?>&session=<?= urlencode($session); ?>&reseller_id=<?= urlencode($rOpt['id']); ?>" <?= (string)$rOpt['id'] === $targetResId ? 'selected' : ''; ?>>
																	#<?= htmlspecialchars($rOpt['id']); ?> <?= htmlspecialchars($rOpt['username']); ?> (<?= htmlspecialchars($rOpt['template_code']); ?>)
																</option>
															<?php } ?>
															</optgroup>
														<?php } ?>
													</select>
												</div>
											<?php } ?>

											<div class="input-group-2">
												<div class="group-item group-item-m pd-2p5 text-center" style="font-size:12px;"><?= $isBn ? 'টেমপ্লেট' : 'Template'; ?></div>
											</div>
											<div class="input-group-3">
												<select style="padding:5px;" class="group-item group-item-r" onchange="window.location.href=this.value+'&session=<?= urlencode($session) . $resQuerySuffix; ?>';">
													<option value="<?= $editorRouteBase; ?>&template=default" <?= $telplate === 'default' ? 'selected' : ''; ?>><?= $isBn ? 'ডিফল্ট' : 'Default'; ?></option>
													<option value="<?= $editorRouteBase; ?>&template=thermal" <?= $telplate === 'thermal' ? 'selected' : ''; ?>><?= $isBn ? 'থার্মাল' : 'Thermal'; ?></option>
													<option value="<?= $editorRouteBase; ?>&template=small" <?= $telplate === 'small' ? 'selected' : ''; ?>><?= $isBn ? 'স্মল' : 'Small'; ?></option>
												</select>
											</div>
										</div>
									</div>
								</div>
							</td>
						</tr>
					</table>

					<!-- CodeMirror Editor Textarea -->
					<textarea class="bg-dark" id="editorNextGen" name="editor" style="width:100%" height="700" <?= $canMutateCurrentScope ? '' : 'readonly'; ?>><?= htmlspecialchars($loadedTemplateContent); ?></textarea>
				</form>
			</div>
		</div>
	</div>

	<!-- Right Column: Integrated Logo Manager & Variable Reference -->
	<div class="col-3">
		<!-- Integrated Logo Upload & Preview Panel -->
		<div class="card" style="margin-bottom:15px;">
			<div class="card-header" style="background:#202a35; color:#fff;">
				<h3 style="font-size:14px; margin:0;"><i class="fa fa-picture-o"></i> <?= $isBn ? 'ভাউচার লোগো ম্যানেজার' : 'Voucher Logo Manager'; ?></h3>
			</div>
			<div class="card-body" style="padding:12px;">
				<div class="tpl-logo-preview-box">
					<img src="<?= htmlspecialchars($activeLogoUrl); ?>" alt="Voucher Logo Preview" style="max-height:65px; max-width:100%; object-fit:contain;">
				</div>
				<div style="font-size:11px; margin-bottom:10px; text-align:center;">
					<?php if ($hasCustomLogo) { ?>
						<span style="background:#1f6feb; color:#fff; padding:2px 8px; border-radius:3px; font-weight:bold;"><?= $isBn ? 'কাস্টম লোগো সক্রিয়' : 'Custom Logo Active'; ?></span>
					<?php } else { ?>
						<span style="background:#6c757d; color:#fff; padding:2px 8px; border-radius:3px;"><?= $isBn ? 'সিস্টেম ডিফল্ট লোগো' : 'System Default Logo'; ?></span>
					<?php } ?>
				</div>

				<?php if ($canManageCurrentLogo) { ?>
				<form autocomplete="off" method="post" action="" enctype="multipart/form-data">
					<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($editorCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
					<div style="margin-bottom:8px;">
						<input type="file" name="voucher_logo" accept="image/png,image/jpeg,image/webp" style="font-size:11px; width:100%; padding:4px;" required>
						<span style="font-size:10px; color:#888;"><?= $isBn ? 'PNG, JPG, বা WebP (সর্বোচ্চ ২ MB)' : 'PNG, JPG, or WebP (Max 2MB)'; ?></span>
					</div>
					<div style="display:flex; gap:5px; flex-direction:column;">
						<button type="submit" name="upload_logo" class="btn bg-purple" style="width:100%; font-size:12px; padding:6px;">
							<i class="fa fa-upload"></i> <?= $_upload_logo ?>
						</button>
						<?php if ($hasCustomLogo) { ?>
							<button type="submit" name="remove_logo" class="btn bg-warning" onclick="return confirm('<?= $isBn ? 'কাস্টম লোগো মুছে সিস্টেম ডিফল্টে ফিরে যেতে চান?' : 'Remove custom logo and revert to system default?'; ?>');" style="width:100%; font-size:11px; padding:4px;">
								<i class="fa fa-trash"></i> <?= $isBn ? 'কাস্টম লোগো সরান' : 'Remove Custom Logo'; ?>
							</button>
						<?php } ?>
					</div>
				</form>
				<?php } ?>
			</div>
		</div>

		<!-- Variable Reference Card -->
		<div class="card">
			<div class="card-header">
				<h3 style="font-size:14px; margin:0;"><i class="fa fa-code"></i> <?= $isBn ? 'ভেরিয়েবলসমূহ' : 'Variables'; ?></h3>
			</div>
			<div class="card-body" style="padding:10px;">
				<textarea id="var" class="bg-dark" readonly rows="22" style="width:100%; font-size:11px;" disabled><?= htmlspecialchars(file_get_contents('./voucher/variable.php')); ?></textarea>
			</div>
		</div>
	</div>
</div>

<script>
(function(){
  if (typeof (Storage) !== 'undefined') {
    var _msEl = document.getElementById('MikhmonSession') || document.getElementById('NgwSession');
    if (_msEl) {
      sessionStorage.setItem('NgwSession', _msEl.innerHTML);
      sessionStorage.setItem('MikhmonSession', _msEl.innerHTML);
    }
  }
  var textareaEl = document.getElementById('editorNextGen') || document.getElementById('editotMikhmon') || document.getElementById('editorMikhmon');
  if (textareaEl && typeof CodeMirror !== 'undefined') {
    try {
      var editor = CodeMirror.fromTextArea(textareaEl, {
        lineNumbers: true,
        matchBrackets: true,
        mode: 'application/x-httpd-php',
        indentUnit: 4,
        indentWithTabs: true,
        lineWrapping: true,
        viewportMargin: Infinity,
        matchTags: { bothTags: true },
        extraKeys: { 'Ctrl-J': 'toMatchingTag' }
      });
      if (editor && typeof editor.setOption === 'function') {
        editor.setOption('theme', 'material');
      }
    } catch(err) {
      console.warn('CodeMirror failed to initialize:', err);
    }
  }
})();
</script>
