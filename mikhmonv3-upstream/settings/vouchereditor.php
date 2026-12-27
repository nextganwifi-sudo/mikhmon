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

$isSuperAdminGlobal = ($isSuperAdminUser && $targetResId === '' && $targetAdminId === '');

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
} elseif ($telplate == "colorful" && $isSuperAdminGlobal) {
	$telplate = "colorful";
	$telplatet = "template-colorful";
	$defaultSource = "nextgan-card-draft";
	$popup = "./voucher/vpreview.php?usermode=up&qr=no&variant=colorful&session=" . urlencode($session);
	$popupQR = "./voucher/vpreview.php?usermode=up&qr=yes&variant=colorful&session=" . urlencode($session);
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
			ngwCleanupLogoFilesInDir($resTplDir, '', 'logo.*');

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
			@unlink($admTplDir . '/template.bak.php');
			@unlink($admTplDir . '/template-thermal.bak.php');
			@unlink($admTplDir . '/template-small.bak.php');
			@unlink($admTplDir . '/template.draft.php');
			@unlink($admTplDir . '/template-thermal.draft.php');
			@unlink($admTplDir . '/template-small.draft.php');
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
		} elseif ($telplate === 'colorful') {
			@copy('./voucher/nextgan-card-draft.php', './voucher/template-colorful.php');
			$editorMsg = 'Super Admin Colorful template reset to default!';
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
		if (!$isSuperAdminUser) {
			$editorErr = 'Access Denied: Only Super Administrator can modify global logos.';
		} else {
			$upGlobal = handleSessionLogoUpload($session, $_FILES['voucher_logo']);
			if ($upGlobal['ok']) {
				$editorMsg = 'Session logo (' . htmlspecialchars($upGlobal['filename']) . ') successfully updated!';
				if (function_exists('ngwRecordActivity')) {
					ngwRecordActivity('logo_uploaded', array('router' => (string)$session, 'target' => $upGlobal['filename']));
				}
			} else {
				$editorErr = $upGlobal['error'];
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
		if ($safeSess !== '' && removeSessionCustomLogo($session)) {
			$editorMsg = 'Session logo removed. Reverted to global default logo.';
			if (function_exists('ngwRecordActivity')) {
				ngwRecordActivity('logo_removed', array('router' => (string)$session, 'target' => 'logo-' . $safeSess));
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
				if ($isSuperAdminGlobal && function_exists('setSuperAdminActiveVoucherDesign')) {
					if ($telplate === 'colorful') {
						setSuperAdminActiveVoucherDesign('colorful');
					} elseif ($telplate === 'default') {
						setSuperAdminActiveVoucherDesign('classic');
					}
				}
				$editorMsg = ($telplate === 'colorful')
					? ($isBn ? 'সুপার অ্যাডমিন Colorful টেমপ্লেট সেভ ও সক্রিয় হয়েছে।' : 'Super Admin Colorful template saved and activated.')
					: ('Super Admin global template (' . htmlspecialchars($telplatet) . '.php) saved.');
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
	if ($safeSessCheck !== '') {
		foreach (array('png', 'jpg', 'jpeg', 'webp') as $checkExt) {
			if (is_file('./img/logo-' . $safeSessCheck . '.' . $checkExt)) {
				$hasCustomLogo = true;
				break;
			}
		}
	}
}
?>

<!-- CodeMirror & styles -->
<link rel="stylesheet" href="./css/editor.min.css">
<script src="./js/editor.min.js"></script>

<style>
.ngw-tpl-wrap {
  --tpl-surface: #2f353a;
  --tpl-surface-2: rgba(255, 255, 255, 0.05);
  --tpl-border: rgba(255, 255, 255, 0.14);
  --tpl-text: #f0f3f5;
  --tpl-muted: #9aa5b1;
  --tpl-accent: #20a8d8;
  --tpl-active-bg: #0969da;
  --tpl-active-fg: #ffffff;
  --tpl-danger: #f86c6b;
  --tpl-success: #4dbd74;
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
}
body[data-ngw-theme="light"] .ngw-tpl-wrap,
body[data-ngw-theme="blue"] .ngw-tpl-wrap,
body[data-ngw-theme="green"] .ngw-tpl-wrap,
body[data-ngw-theme="pink"] .ngw-tpl-wrap {
  --tpl-surface: #ffffff;
  --tpl-surface-2: #f4f6f9;
  --tpl-border: #d0d7de;
  --tpl-text: #1f2328;
  --tpl-muted: #59636e;
  --tpl-accent: #0969da;
  --tpl-active-bg: #0969da;
  --tpl-active-fg: #ffffff;
  --tpl-danger: #cf222e;
  --tpl-success: #1a7f37;
}
.ngw-tpl-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 276px;
  gap: 12px;
  align-items: start;
  width: 100%;
  min-width: 0;
}
.ngw-tpl-main,
.ngw-tpl-side {
  min-width: 0;
}
.ngw-tpl-head-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
}
.ngw-tpl-head-row h3 {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0;
  font-size: 14px;
}
.ngw-tpl-scope-chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 11px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 5px;
  color: #fff;
  line-height: 1.4;
  white-space: nowrap;
  flex-shrink: 0;
}
.ngw-tpl-scope-chip.is-reseller { background: #1f6feb; }
.ngw-tpl-scope-chip.is-admin { background: #6d28d9; }
.ngw-tpl-scope-chip.is-global { background: #1f883d; }

.ngw-tpl-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 10px;
}
.ngw-tpl-toolbar-left,
.ngw-tpl-toolbar-right {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  min-width: 0;
}
.ngw-tpl-btn {
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  gap: 5px !important;
  height: 30px !important;
  padding: 0 10px !important;
  font-size: 12px !important;
  font-weight: 600 !important;
  line-height: 1 !important;
  border-radius: 6px !important;
  white-space: nowrap !important;
  margin: 0 !important;
  box-sizing: border-box !important;
  vertical-align: middle !important;
}
.ngw-tpl-btn-reset {
  padding: 0 9px !important;
  font-size: 11.5px !important;
}
.ngw-tpl-scope-select {
  height: 30px;
  padding: 0 26px 0 9px;
  line-height: 28px;
  font-size: 12px;
  border-radius: 6px;
  border: 1px solid var(--tpl-border);
  background: var(--tpl-surface-2);
  color: var(--tpl-text);
  max-width: 220px;
  min-width: 140px;
  box-sizing: border-box;
}
.ngw-tpl-seg {
  display: inline-flex;
  align-items: center;
  border: 1px solid var(--tpl-border);
  border-radius: 6px;
  overflow: hidden;
  background: var(--tpl-surface-2);
  height: 30px;
  box-sizing: border-box;
  flex-shrink: 0;
}
.ngw-tpl-seg a {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  height: 100%;
  padding: 0 10px;
  font-size: 12px;
  font-weight: 600;
  color: var(--tpl-text);
  text-decoration: none;
  white-space: nowrap;
  border-right: 1px solid var(--tpl-border);
  transition: background 0.14s ease, color 0.14s ease;
}
.ngw-tpl-seg a:last-child {
  border-right: none;
}
.ngw-tpl-seg a:hover {
  background: rgba(32, 168, 216, 0.12);
}
.ngw-tpl-seg a.active {
  background: var(--tpl-active-bg, var(--tpl-accent));
  color: var(--tpl-active-fg, #fff) !important;
}

.ngw-tpl-wrap .CodeMirror {
  border: 1px solid var(--tpl-border);
  border-radius: 6px;
  height: 490px;
  font-size: 12.5px;
}
.ngw-tpl-wrap textarea#var {
  font-size: 11px;
  border: 1px solid var(--tpl-border);
  border-radius: 6px;
  width: 100%;
  box-sizing: border-box;
  resize: vertical;
}

/* Integrated Voucher Logo Manager */
.tpl-logo-preview-box {
  background: #f4f7fb;
  border: 1.5px dashed #cbd5e1;
  border-radius: 8px;
  padding: 10px;
  text-align: center;
  min-height: 92px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 6px;
  margin-bottom: 10px;
  transition: border-color 0.15s ease, background 0.15s ease;
}
.tpl-logo-preview-box.is-clickable {
  cursor: pointer;
}
.tpl-logo-preview-box.is-clickable:hover,
.tpl-logo-preview-box.has-new-file {
  border-color: var(--tpl-accent);
}
.tpl-logo-preview-box img {
  max-height: 60px;
  max-width: 100%;
  object-fit: contain;
}
.ngw-tpl-logo-status {
  font-size: 10.5px;
  font-weight: 600;
  color: #475569;
}
.ngw-tpl-logo-status.is-custom {
  color: #0969da;
}
.ngw-tpl-logo-status.is-new {
  color: #15803d;
}
.ngw-tpl-file-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}
.ngw-tpl-logo-actions {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 6px;
  align-items: stretch;
  width: 100%;
}
.ngw-tpl-choose-btn {
  overflow: hidden;
  text-overflow: ellipsis;
}
.ngw-tpl-logo-actions .ngw-tpl-btn {
  width: 100% !important;
  height: 34px !important;
  font-size: 12px !important;
}
.ngw-tpl-logo-actions button[disabled] {
  opacity: 0.5;
  cursor: not-allowed;
}
.ngw-tpl-logo-hint {
  font-size: 10.5px;
  color: var(--tpl-muted);
  text-align: center;
  margin-top: 6px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.ngw-tpl-logo-remove {
  width: 100% !important;
  height: 28px !important;
  margin-top: 8px !important;
  font-size: 11px !important;
}

.ngw-tpl-alert {
  padding: 8px 12px;
  margin-bottom: 10px;
  border-radius: 6px;
  color: #fff;
  font-size: 12.5px;
  display: flex;
  align-items: center;
  gap: 7px;
}

@media screen and (max-width: 1024px) {
  .ngw-tpl-grid {
    grid-template-columns: minmax(0, 1fr);
  }
  .ngw-tpl-side {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 12px;
  }
  .ngw-tpl-side .card {
    margin-bottom: 0 !important;
  }
  .ngw-tpl-wrap .CodeMirror {
    height: 380px;
  }
}
@media screen and (max-width: 640px) {
  .ngw-tpl-head-row h3 {
    font-size: 13px;
    gap: 6px;
  }
  .ngw-tpl-scope-chip {
    font-size: 10px;
    padding: 2px 6px;
  }
  .ngw-tpl-toolbar {
    align-items: stretch;
  }
  .ngw-tpl-toolbar-left,
  .ngw-tpl-toolbar-right {
    width: 100%;
  }
  .ngw-tpl-scope-select {
    flex: 1 1 100%;
    max-width: none;
    width: 100%;
  }
  .ngw-tpl-seg {
    width: 100%;
  }
  .ngw-tpl-seg a {
    flex: 1 1 0;
    padding: 0 6px;
    font-size: 11.5px;
  }
  .ngw-tpl-side {
    grid-template-columns: minmax(0, 1fr);
  }
  .ngw-tpl-wrap .CodeMirror {
    height: 320px;
  }
}
</style>

<?php $isBn = (isset($langid) && $langid === 'bn') || (isset($_SESSION['lang']) && $_SESSION['lang'] === 'bn'); ?>
<div class="ngw-tpl-wrap">
  <div class="ngw-tpl-grid">
    <!-- Left / Main Column: CodeMirror Template Editor -->
    <div class="ngw-tpl-main">
      <div class="card">
        <div class="card-header">
          <div class="ngw-tpl-head-row">
            <h3>
              <i class="fa fa-edit"></i> <?= isset($_template_editor) ? $_template_editor : 'Template Editor'; ?>
              <?php if ($isSuperAdminUser) { ?>
                <?php if ($targetReseller !== null) { ?>
                  <span class="ngw-tpl-scope-chip is-reseller">
                    <?= $isBn ? 'রিসেলার' : 'Reseller'; ?> #<?= htmlspecialchars($targetReseller['id']); ?> &middot; <?= htmlspecialchars($targetReseller['name']); ?> (<?= htmlspecialchars($targetReseller['template_code']); ?>)
                  </span>
                <?php } elseif ($targetAdminId !== '') {
                  $admBadgeName = ($targetAdminRecord !== null && !empty($targetAdminRecord['name']))
                    ? $targetAdminRecord['name']
                    : ($targetAdminRecord !== null && !empty($targetAdminRecord['username']) ? $targetAdminRecord['username'] : $targetAdminId);
                ?>
                  <span class="ngw-tpl-scope-chip is-admin">
                    <?= $isBn ? 'অ্যাডমিন' : 'Admin'; ?> &middot; <?= htmlspecialchars($admBadgeName); ?>
                  </span>
                <?php } else { ?>
                  <span class="ngw-tpl-scope-chip is-global">
                    <?= $isBn ? 'সুপার অ্যাডমিন (গ্লোবাল)' : 'Super Admin (Global)'; ?>
                  </span>
                <?php } ?>
              <?php } ?>
            </h3>
          </div>
        </div>

        <div class="card-body">
          <?php if ($editorMsg !== '') { ?>
            <div class="ngw-tpl-alert bg-success">
              <i class="fa fa-check-circle"></i> <span><?= $editorMsg; ?></span>
            </div>
          <?php } ?>
          <?php if ($editorErr !== '') { ?>
            <div class="ngw-tpl-alert bg-danger">
              <i class="fa fa-ban"></i> <span><?= $editorErr; ?></span>
            </div>
          <?php } ?>

          <!-- Compact Responsive Toolbar -->
          <form autocomplete="off" method="post" action="" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($editorCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="ngw-tpl-toolbar">
              <div class="ngw-tpl-toolbar-left">
                <?php if ($canMutateCurrentScope) { ?>
                  <button type="submit" title="Save Template" class="btn bg-primary ngw-tpl-btn" name="save">
                    <i class="fa fa-save"></i> <?= $_save ?>
                  </button>
                  <button type="submit" name="reset_to_default" class="btn bg-danger ngw-tpl-btn ngw-tpl-btn-reset" onclick="return confirm('<?= $isBn ? 'আপনি কি এই টেমপ্লেট ও লোগো সিস্টেম ডিফল্টে রিসেট করতে চান?' : 'Are you sure you want to reset this template and logo to clean system defaults?'; ?>');" title="<?= $isBn ? 'টেমপ্লেট ও লোগো ডিফল্টে রিসেট করুন' : 'Reset template and logo to system defaults'; ?>">
                    <i class="fa fa-refresh"></i> <?= $isBn ? 'রিসেট' : 'Reset'; ?>
                  </button>
                <?php } ?>
                <a class="btn bg-green ngw-tpl-btn" href="<?= htmlspecialchars($popup, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="<?= $isBn ? 'লোগোসহ ভাউচার প্রিভিউ' : 'Preview voucher with Logo'; ?>">
                  <i class="fa fa-image"></i> <?= $isBn ? 'ভাউচার' : 'Voucher'; ?>
                </a>
                <a class="btn bg-green ngw-tpl-btn" href="<?= htmlspecialchars($popupQR, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="<?= $isBn ? 'QR সহ ভাউচার প্রিভিউ' : 'Preview voucher with QR'; ?>">
                  <i class="fa fa-qrcode"></i> QR
                </a>
              </div>

              <div class="ngw-tpl-toolbar-right">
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
                  <select class="ngw-tpl-scope-select" aria-label="<?= $isBn ? 'স্কোপ নির্বাচন' : 'Select Template Scope'; ?>" onchange="window.location.href=this.value;">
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
                <?php } ?>

                <div class="ngw-tpl-seg" role="tablist" aria-label="<?= $isBn ? 'ভাউচার ধরন' : 'Template Variant'; ?>">
                  <a href="<?= htmlspecialchars($editorRouteBase . '&template=default&session=' . urlencode($session) . $resQuerySuffix, ENT_QUOTES, 'UTF-8'); ?>" class="<?= $telplate === 'default' ? 'active' : ''; ?>" role="tab" aria-selected="<?= $telplate === 'default' ? 'true' : 'false'; ?>"><?= $isBn ? 'ডিফল্ট' : 'Default'; ?></a>
                  <?php if ($isSuperAdminGlobal) { ?>
                  <a href="<?= htmlspecialchars($editorRouteBase . '&template=colorful&session=' . urlencode($session), ENT_QUOTES, 'UTF-8'); ?>" class="<?= $telplate === 'colorful' ? 'active' : ''; ?>" role="tab" aria-selected="<?= $telplate === 'colorful' ? 'true' : 'false'; ?>"><?= $isBn ? 'কালারফুল' : 'Colorful'; ?></a>
                  <?php } ?>
                  <a href="<?= htmlspecialchars($editorRouteBase . '&template=thermal&session=' . urlencode($session) . $resQuerySuffix, ENT_QUOTES, 'UTF-8'); ?>" class="<?= $telplate === 'thermal' ? 'active' : ''; ?>" role="tab" aria-selected="<?= $telplate === 'thermal' ? 'true' : 'false'; ?>"><?= $isBn ? 'থার্মাল' : 'Thermal'; ?></a>
                  <a href="<?= htmlspecialchars($editorRouteBase . '&template=small&session=' . urlencode($session) . $resQuerySuffix, ENT_QUOTES, 'UTF-8'); ?>" class="<?= $telplate === 'small' ? 'active' : ''; ?>" role="tab" aria-selected="<?= $telplate === 'small' ? 'true' : 'false'; ?>"><?= $isBn ? 'স্মল' : 'Small'; ?></a>
                </div>
              </div>
            </div>

            <!-- CodeMirror Editor Textarea -->
            <textarea class="bg-dark" id="editorNextGen" name="editor" style="width:100%" height="700" <?= $canMutateCurrentScope ? '' : 'readonly'; ?>><?= htmlspecialchars((string)$loadedTemplateContent); ?></textarea>
          </form>
        </div>
      </div>
    </div>

    <!-- Right Column: Integrated Logo Manager & Variable Reference -->
    <div class="ngw-tpl-side">
      <div class="card" style="margin-bottom:12px;">
        <div class="card-header">
          <h3 style="font-size:13.5px; margin:0;"><i class="fa fa-picture-o"></i> <?= $isBn ? 'ভাউচার লোগো ম্যানেজার' : 'Voucher Logo Manager'; ?></h3>
        </div>
        <div class="card-body" style="padding:12px;">
          <?php if ($canManageCurrentLogo) { ?>
          <form autocomplete="off" method="post" action="" enctype="multipart/form-data" id="ngwTplLogoForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($editorCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
            <label for="ngwTplLogoInput" class="tpl-logo-preview-box is-clickable" id="ngwTplLogoDrop" title="<?= $isBn ? 'নতুন লোগো বাছতে ক্লিক করুন' : 'Click to choose a new logo'; ?>">
              <img id="ngwTplLogoPreviewImg" src="<?= htmlspecialchars($activeLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Voucher Logo Preview">
              <span id="ngwTplLogoStatus" class="ngw-tpl-logo-status <?= $hasCustomLogo ? 'is-custom' : ''; ?>">
                <?= $hasCustomLogo ? ($isBn ? 'কাস্টম লোগো সক্রিয়' : 'Custom Logo Active') : ($isBn ? 'সিস্টেম ডিফল্ট লোগো' : 'System Default Logo'); ?>
              </span>
            </label>
            <input type="file" id="ngwTplLogoInput" class="ngw-tpl-file-hidden" name="voucher_logo" accept="image/png,image/jpeg,image/webp">
            <div class="ngw-tpl-logo-actions">
              <label for="ngwTplLogoInput" class="btn bg-secondary ngw-tpl-btn ngw-tpl-choose-btn" style="cursor:pointer;">
                <i class="fa fa-folder-open"></i> <span id="ngwTplChooseText"><?= $isBn ? 'লোগো বাছুন' : 'Choose Logo'; ?></span>
              </label>
              <button type="submit" name="upload_logo" id="ngwTplUploadBtn" class="btn bg-primary ngw-tpl-btn" disabled>
                <i class="fa fa-upload"></i> <?= $isBn ? 'আপলোড' : 'Upload'; ?>
              </button>
            </div>
            <div class="ngw-tpl-logo-hint" id="ngwTplLogoHint">
              <?= $isBn ? 'PNG, JPG বা WebP (সর্বোচ্চ ২ MB)' : 'PNG, JPG or WebP (Max 2 MB)'; ?>
            </div>
            <?php if ($hasCustomLogo) { ?>
              <button type="submit" name="remove_logo" class="btn bg-warning ngw-tpl-btn ngw-tpl-logo-remove" onclick="return confirm('<?= $isBn ? 'কাস্টম লোগো মুছে সিস্টেম ডিফল্টে ফিরে যেতে চান?' : 'Remove custom logo and revert to system default?'; ?>');">
                <i class="fa fa-trash"></i> <?= $isBn ? 'কাস্টম লোগো সরান' : 'Remove Custom Logo'; ?>
              </button>
            <?php } ?>
          </form>
          <?php } else { ?>
            <div class="tpl-logo-preview-box">
              <img src="<?= htmlspecialchars($activeLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Voucher Logo Preview">
              <span class="ngw-tpl-logo-status <?= $hasCustomLogo ? 'is-custom' : ''; ?>">
                <?= $hasCustomLogo ? ($isBn ? 'কাস্টম লোগো সক্রিয়' : 'Custom Logo Active') : ($isBn ? 'সিস্টেম ডিফল্ট লোগো' : 'System Default Logo'); ?>
              </span>
            </div>
          <?php } ?>
        </div>
      </div>

      <!-- Variable Reference Card -->
      <div class="card">
        <div class="card-header">
          <h3 style="font-size:13.5px; margin:0;"><i class="fa fa-code"></i> <?= $isBn ? 'ভেরিয়েবলসমূহ' : 'Variables'; ?></h3>
        </div>
        <div class="card-body" style="padding:10px;">
          <textarea id="var" class="bg-dark" readonly rows="18" disabled><?= htmlspecialchars((string)@file_get_contents('./voucher/variable.php')); ?></textarea>
        </div>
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
  // Integrated Logo Manager live preview & clear Choose/Upload pairing
  var logoInput = document.getElementById('ngwTplLogoInput');
  var logoDrop = document.getElementById('ngwTplLogoDrop');
  var logoImg = document.getElementById('ngwTplLogoPreviewImg');
  var logoStatus = document.getElementById('ngwTplLogoStatus');
  var logoHint = document.getElementById('ngwTplLogoHint');
  var chooseText = document.getElementById('ngwTplChooseText');
  var uploadBtn = document.getElementById('ngwTplUploadBtn');
  var defaultHint = <?= json_encode($isBn ? 'PNG, JPG বা WebP (সর্বোচ্চ ২ MB)' : 'PNG, JPG or WebP (Max 2 MB)'); ?>;
  var defaultChoose = <?= json_encode($isBn ? 'লোগো বাছুন' : 'Choose Logo'); ?>;
  var selectedLabel = <?= json_encode($isBn ? 'আপলোডের জন্য প্রস্তুত' : 'Ready to upload'); ?>;
  var origSrc = logoImg ? logoImg.getAttribute('src') : '';
  var origStatus = logoStatus ? logoStatus.textContent : '';
  var origStatusClass = logoStatus ? logoStatus.className : '';
  var objUrl = null;
  if (logoInput) {
    logoInput.addEventListener('change', function(){
      var file = logoInput.files && logoInput.files[0];
      if (objUrl && typeof URL !== 'undefined' && URL.revokeObjectURL) {
        URL.revokeObjectURL(objUrl);
        objUrl = null;
      }
      if (!file) {
        if (logoImg && origSrc) logoImg.setAttribute('src', origSrc);
        if (logoStatus) { logoStatus.textContent = origStatus; logoStatus.className = origStatusClass; }
        if (logoHint) logoHint.textContent = defaultHint;
        if (chooseText) chooseText.textContent = defaultChoose;
        if (logoDrop) logoDrop.classList.remove('has-new-file');
        if (uploadBtn) uploadBtn.disabled = true;
        return;
      }
      if (typeof URL !== 'undefined' && URL.createObjectURL) {
        objUrl = URL.createObjectURL(file);
        if (logoImg) logoImg.setAttribute('src', objUrl);
      }
      if (logoStatus) {
        logoStatus.textContent = selectedLabel;
        logoStatus.className = 'ngw-tpl-logo-status is-new';
      }
      if (logoHint) logoHint.textContent = file.name;
      if (chooseText) chooseText.textContent = file.name.length > 14 ? (file.name.slice(0, 11) + '...') : file.name;
      if (logoDrop) logoDrop.classList.add('has-new-file');
      if (uploadBtn) uploadBtn.disabled = false;
    });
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
