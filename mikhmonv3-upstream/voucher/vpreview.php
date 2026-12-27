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
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
ngwSendNoCacheHeaders();
session_start();

error_reporting(0);

ob_start("ob_gzhandler");

if (!isset($_SESSION["mikhmon"])) {
  header("Location:../admin.php?id=login");
  exit;
} else {

// load session MikroTik
  $session = isset($_GET['session']) ? trim((string)$_GET['session']) : '';
  include_once('../include/reseller_acl.php');
  enforceMikhmonSessionSecurity(false);
  $isAdminPreview = isMikhmonAdmin();
  $isSuperAdminPreview = isMikhmonAdminStore();
  $canPreviewTemplates = $isSuperAdminPreview ||
    hasResellerPermission('manage_global_templates') ||
    hasResellerPermission('preview_assigned_template') ||
    hasResellerPermission('use_assigned_template') ||
    hasResellerPermission('print_voucher') ||
    hasResellerPermission('edit_own_template') ||
    hasResellerPermission('save_own_template');

  if ($session !== '' && !canAccessRouterSession($session)) {
    session_write_close();
    http_response_code(403);
    echo "Access Denied: You do not have permission to preview voucher templates for this router session.";
    exit;
  }
  // If opened from the template editor without a session, select the first accessible router
  // session so the preview can resolve router-specific voucher variables.
  if ($session === '') {
    include_once('../include/config.php');
    if (isset($data) && is_array($data)) {
      foreach (array_keys($data) as $candidateSession) {
        if ($candidateSession === 'mikhmon' || !isset($data[$candidateSession]) || !is_array($data[$candidateSession])) continue;
        if (canAccessRouterSession((string)$candidateSession)) {
          $session = (string)$candidateSession;
          break;
        }
      }
    }
  }
  if (!$canPreviewTemplates || ($session !== '' && !canAccessRouterSession($session))) {
    session_write_close();
    http_response_code(403);
    echo "Access Denied: You do not have permission to preview voucher templates for this router session.";
    exit;
  }

  $overrideResId = null;
  $overrideAdminId = null;
  if ($isAdminPreview && isset($_GET['reseller_id']) && trim((string)$_GET['reseller_id']) !== '' && $_GET['reseller_id'] !== 'global' && $_GET['reseller_id'] !== 'self') {
    $candResPreview = findResellerByIdOrUsername((string)$_GET['reseller_id']);
    if (!$candResPreview || !canCurrentAdminAccessReseller($candResPreview)) {
      session_write_close();
      http_response_code(403);
      echo "Access Denied: You do not have permission to preview this reseller's template.";
      exit;
    }
    $overrideResId = (string)$candResPreview['id'];
  } elseif ($isAdminPreview && isset($_GET['admin_id']) && trim((string)$_GET['admin_id']) !== '' && $_GET['admin_id'] !== 'global') {
    $reqAdmPrev = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$_GET['admin_id']);
    $candAdmPrev = findAdminUserByIdOrUsername($reqAdmPrev);
    $selfAdmId = function_exists('getCurrentAdminTemplateId') ? getCurrentAdminTemplateId() : '';
    if (!$candAdmPrev || !isset($candAdmPrev['admin_role']) || $candAdmPrev['admin_role'] !== 'admin' || (!$isSuperAdminPreview && $selfAdmId !== (string)$candAdmPrev['id'])) {
      session_write_close();
      http_response_code(403);
      echo "Access Denied: You do not have permission to preview this admin's template.";
      exit;
    }
    $overrideAdminId = (string)$candAdmPrev['id'];
  } elseif ($isAdminPreview && !$isSuperAdminPreview) {
    $overrideAdminId = function_exists('getCurrentAdminTemplateId') ? getCurrentAdminTemplateId() : null;
  }
  session_write_close();

// load config
  include('../include/config.php');
  if ($session !== '') {
    include('../include/readcfg.php');
  } else {
    $hotspotname = 'Hotspot WiFi';
    $dnsname = 'wifi.local';
    $currency = 'Tk';
    $cekindo = array('indo' => array('Rp', 'rp', 'RP', 'IDR', 'idr', 'Idr'));
  }

  include('../lib/formatbytesbites.php');

  $id = isset($_GET['id']) ? (string)$_GET['id'] : '';
  $qr = isset($_GET['qr']) ? (string)$_GET['qr'] : '';
  $usermode = isset($_GET['usermode']) ? (string)$_GET['usermode'] : '';
  $small = isset($_GET['small']) ? (string)$_GET['small'] : '';
  $userp = isset($_GET['user']) ? (string)$_GET['user'] : '';

  $logo = resolveActiveVoucherLogo($session, '../', true, $overrideResId, $overrideAdminId);

  $requestedVariant = 'assigned';
  if ($userp != "") {
    $requestedVariant = 'thermal';
  } elseif ($small == "yes") {
    $requestedVariant = 'small';
  } elseif (isset($_GET['variant']) && in_array($_GET['variant'], array('default', 'thermal', 'small'), true)) {
    $requestedVariant = $_GET['variant'];
  } elseif (isset($_GET['variant']) && $_GET['variant'] === 'colorful' && $isSuperAdminPreview && $overrideResId === null && $overrideAdminId === null) {
    $requestedVariant = 'colorful';
  }
  $resolvedTemplatePath = resolveActiveVoucherTemplatePath($requestedVariant, $overrideResId, $overrideAdminId);

 
  $username = "NGW-7892";
  $password = "5842";
  $timelimit = "6h";
  $getdatalimit = "1073741824";
  $comment = "test";
  $validity = "1d";
  $profile = "6Jam";

  
if (isset($cekindo['indo']) && is_array($cekindo['indo']) && in_array($currency, $cekindo['indo'])) {
    $getprice = "5000";
    $price = $currency . " " . number_format((float)$getprice, 0, ",", ".");
} else {
    $getprice = "10";
    $price = $currency . " " . number_format((float)$getprice, 2);
}
  
  
  if ($getdatalimit == 0) {
    $datalimit = "";
  } else {
    $datalimit = formatBytes($getdatalimit, 2);
  }
  
  $urilogin = "http://$dnsname/login?username=$username&password=$password";
  $qrcode = "
	<canvas class='qrcode' id='qr'></canvas>
    <script>
      (function() {
        var qr = new QRious({
          element: document.getElementById('qr'),
          value: ".json_encode($urilogin, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).",
          size:'256'
        });

      })();
    </script>
	";

  $num = 1;

  if (isset($_GET['design']) && $_GET['design'] === 'draft') {
    $draftTemplateFile = __DIR__ . '/template-colorful.php';
    if (!is_file($draftTemplateFile)) {
      $draftTemplateFile = __DIR__ . '/nextgan-card-draft.php';
    }
    $draftTemplateRaw = is_file($draftTemplateFile) ? (string)file_get_contents($draftTemplateFile) : '';
    $isIndoCur = (isset($cekindo['indo']) && is_array($cekindo['indo']) && in_array($currency, $cekindo['indo']));
    $draftInit = array(
      'logo'        => (string)$logo,
      'hotspotName' => (string)($hotspotname !== '' ? $hotspotname : 'NextGan WiFi'),
      'dnsName'     => (string)($dnsname !== '' ? $dnsname : 'wifi.local'),
      'currency'    => (string)($currency !== '' ? $currency : 'Tk'),
      'price'       => (string)($isIndoCur ? '5000' : '20'),
      'validity'    => '1d',
      'timeLimit'   => '6h',
      'dataLimit'   => '1.00 GiB',
      'helpName'    => 'Support',
      'helpPhone'   => '017XXXXXXXX',
      'session'     => (string)$session,
      'backUrl'     => $session !== ''
        ? ('../?hotspot=template-editor&template=colorful&session=' . rawurlencode($session))
        : '../admin.php?id=editor&template=colorful',
      'templatePhp' => $draftTemplateRaw,
    );
    $draftInitJson = json_encode($draftInit, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    if ($draftInitJson === false) {
      $draftInitJson = '{}';
    }
    ?><!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta http-equiv="pragma" content="no-cache" />
  <title>Colorful Voucher Design Tester — <?= htmlspecialchars($draftInit['hotspotName'], ENT_QUOTES, 'UTF-8'); ?></title>
  <link rel="icon" type="image/png" href="../img/favicon.png?v=nextgan" />
  <script src="../js/qrious.min.js"></script>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    html, body {
      margin: 0;
      padding: 0;
      background: #0f172a;
      color: #e2e8f0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans Bengali", Arial, sans-serif;
      font-size: 14px;
      line-height: 1.45;
      overflow-x: hidden;
    }
    .ngw-dt-topbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 12px 16px;
      background: linear-gradient(90deg, #0b1936 0%, #0e2444 55%, #0c2b22 100%);
      border-bottom: 2px solid #01a1f7;
      position: sticky;
      top: 0;
      z-index: 50;
    }
    .ngw-dt-title-wrap { min-width: 0; }
    .ngw-dt-title {
      margin: 0;
      font-size: 16px;
      font-weight: 700;
      color: #f8fafc;
      letter-spacing: -0.01em;
    }
    .ngw-dt-sub {
      margin: 2px 0 0;
      font-size: 12px;
      color: #93c5fd;
    }
    .ngw-dt-actions {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px;
    }
    .ngw-dt-btn {
      appearance: none;
      border: 1px solid rgba(148, 163, 184, 0.28);
      background: #1e293b;
      color: #f8fafc;
      font-size: 12.5px;
      font-weight: 600;
      padding: 7px 12px;
      border-radius: 7px;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      white-space: nowrap;
      transition: background 0.15s ease, border-color 0.15s ease;
    }
    .ngw-dt-btn:hover { background: #334155; border-color: rgba(148, 163, 184, 0.45); }
    .ngw-dt-btn-primary { background: #006bd6; border-color: #01a1f7; color: #ffffff; }
    .ngw-dt-btn-primary:hover { background: #0146aa; }
    .ngw-dt-btn-green { background: #15803d; border-color: #45ae0c; color: #ffffff; }
    .ngw-dt-btn-green:hover { background: #046019; }
    .ngw-dt-layout {
      display: grid;
      grid-template-columns: 332px minmax(0, 1fr);
      gap: 16px;
      padding: 16px;
      max-width: 1480px;
      margin: 0 auto;
      align-items: start;
    }
    @media (max-width: 960px) {
      .ngw-dt-layout {
        grid-template-columns: 1fr;
        padding: 12px;
      }
    }
    .ngw-dt-panel {
      background: #111c33;
      border: 1px solid rgba(148, 163, 184, 0.2);
      border-radius: 10px;
      padding: 14px;
    }
    .ngw-dt-section-title {
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #38bdf8;
      margin: 14px 0 10px;
      padding-bottom: 6px;
      border-bottom: 1px solid rgba(148, 163, 184, 0.16);
    }
    .ngw-dt-section-title:first-child { margin-top: 0; }
    .ngw-dt-toggles,
    .ngw-dt-seg-row,
    .ngw-dt-fields {
      margin-bottom: 10px;
    }
    .ngw-dt-toggles {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 7px;
    }
    .ngw-dt-toggle {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 6px;
      padding: 7px 9px;
      border-radius: 7px;
      border: 1px solid rgba(148, 163, 184, 0.2);
      background: #0f172a;
      color: #cbd5e1;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      user-select: none;
    }
    .ngw-dt-toggle-full { grid-column: 1 / -1; }
    .ngw-dt-toggle.is-on {
      border-color: rgba(69, 174, 12, 0.65);
      background: rgba(69, 174, 12, 0.14);
      color: #f8fafc;
    }
    .ngw-dt-state {
      font-size: 10px;
      font-weight: 800;
      padding: 2px 6px;
      border-radius: 4px;
      background: #334155;
      color: #cbd5e1;
      letter-spacing: 0.03em;
    }
    .ngw-dt-toggle.is-on .ngw-dt-state {
      background: #45ae0c;
      color: #052e16;
    }
    .ngw-dt-seg-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 8px;
    }
    .ngw-dt-seg-label {
      display: block;
      font-size: 11px;
      color: #94a3b8;
      margin-bottom: 4px;
      font-weight: 600;
    }
    .ngw-dt-seg {
      display: flex;
      background: #0f172a;
      border: 1px solid rgba(148, 163, 184, 0.22);
      border-radius: 7px;
      padding: 2px;
      gap: 2px;
    }
    .ngw-dt-seg button {
      flex: 1;
      border: 0;
      background: transparent;
      color: #94a3b8;
      font-size: 11.5px;
      font-weight: 700;
      padding: 5px 6px;
      border-radius: 5px;
      cursor: pointer;
    }
    .ngw-dt-seg button.is-active {
      background: #006bd6;
      color: #ffffff;
    }
    .ngw-dt-fields {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 8px;
    }
    .ngw-dt-field { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
    .ngw-dt-field-full { grid-column: 1 / -1; }
    .ngw-dt-field label { font-size: 11px; color: #94a3b8; font-weight: 600; }
    .ngw-dt-field input {
      width: 100%;
      background: #0f172a;
      border: 1px solid rgba(148, 163, 184, 0.24);
      color: #f8fafc;
      border-radius: 6px;
      padding: 6px 8px;
      font-size: 12.5px;
      outline: none;
    }
    .ngw-dt-field input:focus { border-color: #01a1f7; }
    .ngw-dt-note {
      font-size: 11.5px;
      color: #cbd5e1;
      background: rgba(1, 161, 247, 0.08);
      border: 1px solid rgba(1, 161, 247, 0.28);
      border-radius: 7px;
      padding: 8px 10px;
      margin-top: 4px;
    }
    .ngw-dt-note strong { color: #a4e700; }
    .ngw-dt-stage-head {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin-bottom: 12px;
    }
    .ngw-dt-stage-title {
      font-size: 13px;
      font-weight: 700;
      color: #f8fafc;
    }
    .ngw-dt-stage-meta {
      font-size: 12px;
      color: #94a3b8;
    }
    .ngw-dt-paper {
      background: #f8fafc;
      color: #073d4e;
      border-radius: 10px;
      padding: 18px 12px;
      min-height: 280px;
      text-align: center;
      box-shadow: 0 12px 32px rgba(0, 0, 0, 0.35);
      overflow-x: auto;
    }
    .ngw-dt-paper.is-bw {
      filter: grayscale(100%) contrast(1.14);
    }
    .ngw-dt-toast {
      position: fixed;
      right: 16px;
      bottom: 16px;
      background: #15803d;
      color: #ffffff;
      padding: 9px 14px;
      border-radius: 8px;
      font-size: 12.5px;
      font-weight: 700;
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.35);
      opacity: 0;
      pointer-events: none;
      transform: translateY(8px);
      transition: opacity 0.2s ease, transform 0.2s ease;
      z-index: 90;
    }
    .ngw-dt-toast.is-show { opacity: 1; transform: translateY(0); }
    .ngw-dt-copy-box {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(2, 6, 23, 0.78);
      z-index: 120;
      align-items: center;
      justify-content: center;
      padding: 16px;
    }
    .ngw-dt-copy-box.is-open { display: flex; }
    .ngw-dt-copy-inner {
      background: #111c33;
      border: 1px solid rgba(148, 163, 184, 0.3);
      border-radius: 10px;
      width: min(760px, 100%);
      padding: 14px;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .ngw-dt-copy-inner textarea {
      width: 100%;
      height: 300px;
      background: #0f172a;
      color: #e2e8f0;
      border: 1px solid rgba(148, 163, 184, 0.25);
      border-radius: 6px;
      padding: 8px;
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
      font-size: 11.5px;
    }

    /* Exact Professional Colorful Card Styles (Mirrors template-colorful.php) */
    .ngw-vcc-tbl.voucher {
      width: 220px;
      box-sizing: border-box;
      border: 1.5px solid #cbd5e1;
      border-radius: 10px;
      border-collapse: separate;
      border-spacing: 0;
      background: linear-gradient(155deg, #f4f9ff 0%, #ffffff 48%, #f1faf4 100%);
      color: #0f172a;
      margin: 5px;
      overflow: hidden;
      font-family: "Segoe UI", Arial, Helvetica, sans-serif;
      display: inline-table;
      vertical-align: top;
      text-align: left;
      box-shadow: 0 2px 8px rgba(15,41,82,0.08);
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
    .ngw-vcc-tbl .qrcode { width: 54px; height: 54px; display: block; margin: 0 auto; }
    .ngw-vcc-crown {
      height: 4px;
      padding: 0;
      font-size: 0;
      line-height: 0;
      background: linear-gradient(90deg, #0b2545 0%, #0146aa 38%, #0284c7 66%, #16a34a 100%);
    }
    .ngw-vcc-head {
      padding: 4px 7px 4px 7px;
      background: linear-gradient(90deg, #ffffff 0%, #f8fbff 65%, #f3fbf6 100%);
      border-bottom: 1px solid #e2e8f0;
    }
    .ngw-vcc-head-row { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .ngw-vcc-logo { height: 21px; width: auto; max-width: 108px; vertical-align: middle; border: 0; display: block; }
    .ngw-vcc-head-right { text-align: right; vertical-align: top; padding-left: 4px; overflow: hidden; }
    .ngw-vcc-serial {
      font-size: 7.5px;
      font-weight: 700;
      color: #64748b;
      display: block;
      line-height: 1;
      letter-spacing: 0.2px;
      margin-bottom: 2px;
    }
    .ngw-vcc-hs-sm {
      font-size: 9px;
      font-weight: 700;
      color: #0f2952;
      line-height: 1.15;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      display: block;
    }
    .ngw-vcc-body { padding: 8px 8px 6px 8px; }
    .ngw-vcc-lbl-vc { font-size: 7.5px; font-weight: 700; letter-spacing: 0.7px; text-transform: uppercase; color: #475569; text-align: center; padding-bottom: 2.5px; }
    .ngw-vcc-lbl-user { font-size: 7px; font-weight: 700; letter-spacing: 0.55px; text-transform: uppercase; color: #0146aa; text-align: center; padding-bottom: 1.5px; }
    .ngw-vcc-lbl-pass { font-size: 7px; font-weight: 700; letter-spacing: 0.55px; text-transform: uppercase; color: #15803d; text-align: center; padding-bottom: 1.5px; }
    .ngw-vcc-code-box {
      border: 1.5px solid #0284c7;
      border-left: 3.5px solid #0146aa;
      border-radius: 6px;
      padding: 4.5px 5px;
      font-size: 14.5px;
      font-weight: 800;
      letter-spacing: 0.9px;
      text-align: center;
      color: #0f2952;
      background: #ffffff;
      line-height: 1.15;
      word-break: break-all;
      box-shadow: 0 1px 2px rgba(1,70,170,0.06);
    }
    .ngw-vcc-user-box {
      border: 1.25px solid #7dd3fc;
      border-left: 3px solid #0146aa;
      border-radius: 5px;
      padding: 2.5px 4px;
      font-size: 11px;
      font-weight: 800;
      text-align: center;
      color: #0f2952;
      background: #f0f7ff;
      line-height: 1.2;
      word-break: break-all;
    }
    .ngw-vcc-pass-box {
      border: 1.25px solid #86efac;
      border-left: 3px solid #16a34a;
      border-radius: 5px;
      padding: 2.5px 4px;
      font-size: 11px;
      font-weight: 800;
      text-align: center;
      color: #064e3b;
      background: #f0fdf4;
      line-height: 1.2;
      word-break: break-all;
    }
    .ngw-vcc-qr-cell { width: 66px; padding-left: 6px; vertical-align: middle; text-align: center; }
    .ngw-vcc-qr-pad {
      background: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      padding: 2.5px;
      display: inline-block;
    }
    .ngw-vcc-qr-cap { font-size: 6.5px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.45px; margin-top: 2px; }
    .ngw-vcc-meta { padding: 0 8px 7px 8px; text-align: center; }
    .ngw-vcc-pill {
      display: inline-block;
      border-radius: 4px;
      padding: 1.5px 5.5px;
      font-size: 8.8px;
      font-weight: 700;
      margin: 1px 1.5px;
      line-height: 1.3;
    }
    .ngw-vcc-pill-val { background: #eff6ff; border: 1px solid #93c5fd; color: #1e40af; }
    .ngw-vcc-pill-time { background: #f0fdfa; border: 1px solid #5eead4; color: #0f766e; }
    .ngw-vcc-pill-data { background: #f0fdf4; border: 1px solid #86efac; color: #166534; }
    .ngw-vcc-pill-price {
      background: linear-gradient(135deg, #0b2545 0%, #0146aa 100%);
      border: 1px solid #0b2545;
      color: #ffffff;
      padding: 1.5px 7px;
    }
    .ngw-vcc-foot {
      border-top: 1px dashed #cbd5e1;
      padding: 4px 8px 5px 8px;
      text-align: center;
      background: linear-gradient(90deg, #f8fbff 0%, #f8fafc 50%, #f2faf5 100%);
      border-bottom-left-radius: 8px;
      border-bottom-right-radius: 8px;
    }
    .ngw-vcc-hint { font-size: 7.5px; font-weight: 600; color: #475569; line-height: 1.25; }
    .ngw-vcc-help { font-size: 8.5px; font-weight: 700; color: #0f2952; line-height: 1.3; }
    .ngw-vcc-help-lbl { color: #15803d; font-weight: 700; }

    @page { size: auto; margin: 7mm 3mm 3mm 7mm; }
    @media print {
      html, body { background: #ffffff !important; color: #000000 !important; }
      .ngw-dt-topbar, .ngw-dt-controls, .ngw-dt-stage-head, .ngw-dt-toast, .ngw-dt-copy-box { display: none !important; }
      .ngw-dt-layout { display: block !important; padding: 0 !important; max-width: none !important; }
      .ngw-dt-panel { background: transparent !important; border: 0 !important; padding: 0 !important; }
      .ngw-dt-paper { background: #ffffff !important; box-shadow: none !important; padding: 0 !important; border-radius: 0 !important; }
      .ngw-vcc-tbl.voucher { page-break-inside: avoid; break-inside: avoid; box-shadow: none !important; }
    }
  </style>
</head>
<body>
  <header class="ngw-dt-topbar">
    <div class="ngw-dt-title-wrap">
      <h1 class="ngw-dt-title">কালারফুল ভাউচার ডিজাইন প্রিভিউ (Super Admin Design #2)</h1>
      <p class="ngw-dt-sub">আপনার লোগোর কালারের সাথে ম্যাচ করে তৈরি — সুপার অ্যাডমিনের এখানে বর্তমান (Classic) ও নতুন (Colorful) দুইটি ডিজাইনই আলাদাভাবে রাখা আছে।</p>
    </div>
    <div class="ngw-dt-actions">
      <a class="ngw-dt-btn" href="<?= htmlspecialchars($draftInit['backUrl'], ENT_QUOTES, 'UTF-8'); ?>">&larr; Template Editor</a>
      <button type="button" class="ngw-dt-btn ngw-dt-btn-primary" id="dtCopyPhpBtn">Copy PHP Code</button>
      <button type="button" class="ngw-dt-btn ngw-dt-btn-green" id="dtPrintBtn">Print Test</button>
    </div>
  </header>

  <main class="ngw-dt-layout">
    <section class="ngw-dt-panel ngw-dt-controls" aria-label="Voucher Card Controls">
      <h2 class="ngw-dt-section-title">Easy Settings (YES / NO টগল)</h2>
      <div class="ngw-dt-toggles" id="dtToggles">
        <button type="button" class="ngw-dt-toggle is-on" data-key="showHotspot"><span>Hotspot Name</span><span class="ngw-dt-state">YES</span></button>
        <button type="button" class="ngw-dt-toggle is-on" data-key="showPrice"><span>Price</span><span class="ngw-dt-state">YES</span></button>
        <button type="button" class="ngw-dt-toggle is-on" data-key="showHelp"><span>Help / Phone</span><span class="ngw-dt-state">YES</span></button>
        <button type="button" class="ngw-dt-toggle" data-key="showHint"><span>Usage Hint</span><span class="ngw-dt-state">NO</span></button>
        <button type="button" class="ngw-dt-toggle is-on ngw-dt-toggle-full" data-key="showQr"><span>QR Code (Scan Login)</span><span class="ngw-dt-state">YES</span></button>
      </div>

      <h2 class="ngw-dt-section-title">Preview Options</h2>
      <div class="ngw-dt-seg-row">
        <div>
          <span class="ngw-dt-seg-label">User Mode</span>
          <div class="ngw-dt-seg" id="dtModeSeg">
            <button type="button" class="is-active" data-val="vc">VC</button>
            <button type="button" data-val="up">UP</button>
          </div>
        </div>
        <div>
          <span class="ngw-dt-seg-label">Print Look</span>
          <div class="ngw-dt-seg" id="dtColorSeg">
            <button type="button" class="is-active" data-val="color">Color</button>
            <button type="button" data-val="bw">B&amp;W</button>
          </div>
        </div>
      </div>
      <div class="ngw-dt-seg-row" style="grid-template-columns: 1fr;">
        <div>
          <span class="ngw-dt-seg-label">Cards on Sheet</span>
          <div class="ngw-dt-seg" id="dtCountSeg">
            <button type="button" data-val="1">1 Card</button>
            <button type="button" class="is-active" data-val="4">4 Cards</button>
            <button type="button" data-val="8">8 Cards</button>
          </div>
        </div>
      </div>

      <h2 class="ngw-dt-section-title">Sample Card Values</h2>
      <div class="ngw-dt-fields">
        <div class="ngw-dt-field ngw-dt-field-full">
          <label for="dtHotspot">Hotspot Name</label>
          <input id="dtHotspot" type="text" />
        </div>
        <div class="ngw-dt-field">
          <label for="dtCurrency">Currency</label>
          <input id="dtCurrency" type="text" />
        </div>
        <div class="ngw-dt-field">
          <label for="dtPrice">Price</label>
          <input id="dtPrice" type="text" />
        </div>
        <div class="ngw-dt-field">
          <label for="dtValidity">Validity (e.g. 1d, 7d)</label>
          <input id="dtValidity" type="text" />
        </div>
        <div class="ngw-dt-field">
          <label for="dtTime">Time Limit (e.g. 6h)</label>
          <input id="dtTime" type="text" />
        </div>
        <div class="ngw-dt-field ngw-dt-field-full">
          <label for="dtData">Data Limit (খালি রাখলে অটো হাইড হবে)</label>
          <input id="dtData" type="text" placeholder="e.g. 1.00 GiB (blank = Unlimited)" />
        </div>
        <div class="ngw-dt-field">
          <label for="dtHelpName">Help Name</label>
          <input id="dtHelpName" type="text" />
        </div>
        <div class="ngw-dt-field">
          <label for="dtHelpPhone">Help Mobile</label>
          <input id="dtHelpPhone" type="text" />
        </div>
      </div>

      <div class="ngw-dt-note">
        <strong>নোট:</strong> <strong>Serial (#1)</strong> সবসময় অটো দেখাবে। <strong>DNS Login</strong> ও <strong>Profile Name</strong> সরিয়ে দেওয়া হয়েছে। এই দুই-ডিজাইন অপশন শুধু <strong>সুপার অ্যাডমিন</strong>-এর জন্য — রিসেলার বা সাধারণ অ্যাডমিনে কোনো প্রভাব পড়বে না।
      </div>
    </section>

    <section class="ngw-dt-panel">
      <div class="ngw-dt-stage-head">
        <div class="ngw-dt-stage-title">Live Print Sheet Preview (220px Colorful Logo-Matched Card)</div>
        <div class="ngw-dt-stage-meta" id="dtMetaInfo"></div>
      </div>
      <div class="ngw-dt-paper" id="dtPaper"></div>
    </section>
  </main>

  <div class="ngw-dt-toast" id="dtToast"></div>
  <div class="ngw-dt-copy-box" id="dtCopyBox" role="dialog" aria-modal="true" aria-label="Copy PHP Code">
    <div class="ngw-dt-copy-inner">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
        <strong style="color:#f8fafc;font-size:14px;">Generated PHP Code (template-colorful.php)</strong>
        <button type="button" class="ngw-dt-btn" id="dtCopyClose">Close</button>
      </div>
      <textarea id="dtCopyTextarea" readonly></textarea>
      <div style="display:flex;justify-content:flex-end;gap:8px;">
        <button type="button" class="ngw-dt-btn ngw-dt-btn-primary" id="dtCopySelectBtn">Select &amp; Copy</button>
      </div>
    </div>
  </div>

  <script>
    (function () {
      var INIT = <?= $draftInitJson; ?>;
      var SAMPLES = [
        { u: 'NGW-7892', p: '5842', dataOverride: null },
        { u: 'WIF-4419', p: '9031', dataOverride: '' },
        { u: 'NET-8820', p: '3374', dataOverride: '5.00 GiB' },
        { u: 'PRO-2156', p: '6608', dataOverride: '500.00 MiB' },
        { u: 'HOT-9034', p: '1128', dataOverride: null },
        { u: 'VIP-6712', p: '4490', dataOverride: '' },
        { u: 'SKY-3285', p: '7741', dataOverride: '10.00 GiB' },
        { u: 'AIR-5501', p: '2983', dataOverride: '2.00 GiB' }
      ];

      var state = {
        showHotspot: true,
        showPrice: true,
        showHelp: true,
        showHint: false,
        showQr: true,
        mode: 'vc',
        color: 'color',
        count: 4,
        hotspotName: INIT.hotspotName || 'NextGan WiFi',
        currency: INIT.currency || 'Tk',
        price: INIT.price || '20',
        validity: INIT.validity || '1d',
        timeLimit: INIT.timeLimit || '6h',
        dataLimit: INIT.dataLimit || '1.00 GiB',
        helpName: INIT.helpName || 'Support',
        helpPhone: INIT.helpPhone || '017XXXXXXXX'
      };

      function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (typeof text === 'string') node.textContent = text;
        return node;
      }

      function fmtValidity(raw) {
        var s = String(raw || '').trim();
        if (!s) return '';
        var m = s.match(/^(\d+)\s*d$/i);
        if (m) return m[1] + (m[1] === '1' ? ' Day' : ' Days');
        m = s.match(/^(\d+)\s*h$/i);
        if (m) return m[1] + (m[1] === '1' ? ' Hour' : ' Hours');
        m = s.match(/^(\d+)\s*w$/i);
        if (m) return m[1] + (m[1] === '1' ? ' Week' : ' Weeks');
        m = s.match(/^(\d+)\s*m$/i);
        if (m) return parseInt(m[1], 10) + ' Min';
        return s;
      }

      function fmtPrice() {
        var cur = String(state.currency || '').trim();
        var pr = String(state.price || '').trim();
        if (!pr) return '';
        return cur ? (cur + ' ' + pr) : pr;
      }

      function showToast(msg) {
        var t = document.getElementById('dtToast');
        t.textContent = msg;
        t.classList.add('is-show');
        clearTimeout(showToast._timer);
        showToast._timer = setTimeout(function () { t.classList.remove('is-show'); }, 2400);
      }

      function buildCard(sample, serialNum) {
        var table = el('table', 'voucher ngw-vcc-tbl');
        var tbody = el('tbody');
        table.appendChild(tbody);

        // Top Brand Accent Crown
        var trCrown = el('tr');
        trCrown.appendChild(el('td', 'ngw-vcc-crown'));
        tbody.appendChild(trCrown);

        // Header: Logo (Left) + Tiny Plain Serial Corner & Compact Hotspot Name (Right)
        var trHead = el('tr');
        var tdHead = el('td', 'ngw-vcc-head');
        var headRow = el('table', 'ngw-vcc-head-row');
        var headBody = el('tbody');
        var hr = el('tr');
        var logoTd = el('td');
        logoTd.style.textAlign = 'left';
        logoTd.style.verticalAlign = 'middle';
        logoTd.style.width = '54%';
        var img = el('img', 'ngw-vcc-logo');
        img.src = INIT.logo || '../img/logo.png';
        img.alt = 'logo';
        logoTd.appendChild(img);
        hr.appendChild(logoTd);

        var rightTd = el('td', 'ngw-vcc-head-right');
        rightTd.style.width = '46%';
        rightTd.appendChild(el('span', 'ngw-vcc-serial', String(serialNum)));
        var hsText = String(state.hotspotName || '').trim();
        if (state.showHotspot && hsText !== '') {
          rightTd.appendChild(el('span', 'ngw-vcc-hs-sm', hsText));
        }
        hr.appendChild(rightTd);

        headBody.appendChild(hr);
        headRow.appendChild(headBody);
        tdHead.appendChild(headRow);
        trHead.appendChild(tdHead);
        tbody.appendChild(trHead);

        // Body: VC / Color-Coded UP + Optional QR
        var trBody = el('tr');
        var tdBody = el('td', 'ngw-vcc-body');
        var bodyTbl = el('table');
        bodyTbl.style.width = '100%';
        bodyTbl.style.borderCollapse = 'collapse';
        var bTbody = el('tbody');
        var br = el('tr');
        var credTd = el('td');
        credTd.style.verticalAlign = 'middle';

        if (state.mode === 'vc') {
          credTd.appendChild(el('div', 'ngw-vcc-lbl-vc', 'Voucher Code'));
          credTd.appendChild(el('div', 'ngw-vcc-code-box', sample.u));
        } else {
          var upTbl = el('table');
          upTbl.style.width = '100%';
          upTbl.style.borderCollapse = 'collapse';
          upTbl.style.tableLayout = 'fixed';
          var upBody = el('tbody');
          if (state.showQr) {
            var r1 = el('tr');
            var c1 = el('td');
            c1.appendChild(el('div', 'ngw-vcc-lbl-user', 'Username'));
            c1.appendChild(el('div', 'ngw-vcc-user-box', sample.u));
            r1.appendChild(c1);
            var r2 = el('tr');
            var c2 = el('td');
            c2.style.paddingTop = '3.5px';
            c2.appendChild(el('div', 'ngw-vcc-lbl-pass', 'Password'));
            c2.appendChild(el('div', 'ngw-vcc-pass-box', sample.p));
            r2.appendChild(c2);
            upBody.appendChild(r1);
            upBody.appendChild(r2);
          } else {
            var rPair = el('tr');
            var cu = el('td');
            cu.style.paddingRight = '2.5px';
            cu.appendChild(el('div', 'ngw-vcc-lbl-user', 'Username'));
            cu.appendChild(el('div', 'ngw-vcc-user-box', sample.u));
            var cp = el('td');
            cp.style.paddingLeft = '2.5px';
            cp.appendChild(el('div', 'ngw-vcc-lbl-pass', 'Password'));
            cp.appendChild(el('div', 'ngw-vcc-pass-box', sample.p));
            rPair.appendChild(cu);
            rPair.appendChild(cp);
            upBody.appendChild(rPair);
          }
          upTbl.appendChild(upBody);
          credTd.appendChild(upTbl);
        }
        br.appendChild(credTd);

        var qrCanvas = null;
        if (state.showQr) {
          var qrTd = el('td', 'ngw-vcc-qr-cell');
          var qrPad = el('div', 'ngw-vcc-qr-pad');
          qrCanvas = el('canvas', 'qrcode');
          qrPad.appendChild(qrCanvas);
          qrTd.appendChild(qrPad);
          qrTd.appendChild(el('div', 'ngw-vcc-qr-cap', 'Scan Login'));
          br.appendChild(qrTd);
        }

        bTbody.appendChild(br);
        bodyTbl.appendChild(bTbody);
        tdBody.appendChild(bodyTbl);
        trBody.appendChild(tdBody);
        tbody.appendChild(trBody);

        // Distinct Color Meta Pills
        var valLabel = fmtValidity(state.validity);
        var timeLabel = String(state.timeLimit || '').trim();
        var dataVal = (state.count > 1 && serialNum > 1 && sample.dataOverride !== null)
          ? sample.dataOverride
          : String(state.dataLimit || '').trim();
        var hasData = (dataVal !== '' && dataVal !== '0');
        var priceLabel = fmtPrice();

        if (valLabel || timeLabel || hasData || (state.showPrice && priceLabel)) {
          var trMeta = el('tr');
          var tdMeta = el('td', 'ngw-vcc-meta');
          if (valLabel) tdMeta.appendChild(el('span', 'ngw-vcc-pill ngw-vcc-pill-val', valLabel));
          if (timeLabel && timeLabel.toLowerCase() !== String(state.validity || '').trim().toLowerCase()) {
            tdMeta.appendChild(el('span', 'ngw-vcc-pill ngw-vcc-pill-time', timeLabel));
          }
          if (hasData) tdMeta.appendChild(el('span', 'ngw-vcc-pill ngw-vcc-pill-data', 'Data: ' + dataVal));
          if (state.showPrice && priceLabel) tdMeta.appendChild(el('span', 'ngw-vcc-pill ngw-vcc-pill-price', priceLabel));
          trMeta.appendChild(tdMeta);
          tbody.appendChild(trMeta);
        }

        // Footer: Optional Usage Hint + Optional Help Desk
        var helpPhone = String(state.helpPhone || '').trim();
        var helpName = String(state.helpName || '').trim();
        var showHelpNow = state.showHelp && helpPhone !== '';
        if (state.showHint || showHelpNow) {
          var trFoot = el('tr');
          var tdFoot = el('td', 'ngw-vcc-foot');
          if (state.showHint) tdFoot.appendChild(el('div', 'ngw-vcc-hint', 'WiFi কানেক্ট \u2192 ব্রাউজার \u2192 কোড দিন'));
          if (showHelpNow) {
            var helpDiv = el('div', 'ngw-vcc-help');
            helpDiv.appendChild(el('span', 'ngw-vcc-help-lbl', helpName ? (helpName + ': ') : 'Help: '));
            helpDiv.appendChild(document.createTextNode(helpPhone));
            tdFoot.appendChild(helpDiv);
          }
          trFoot.appendChild(tdFoot);
          tbody.appendChild(trFoot);
        }

        return { table: table, qrCanvas: qrCanvas, sample: sample };
      }

      function render() {
        var paper = document.getElementById('dtPaper');
        paper.innerHTML = '';
        paper.classList.toggle('is-bw', state.color === 'bw');

        var dnsText = String(INIT.dnsName || 'wifi.local').trim() || 'wifi.local';
        for (var i = 0; i < state.count; i++) {
          var sample = SAMPLES[i % SAMPLES.length];
          var built = buildCard(sample, i + 1);
          paper.appendChild(built.table);
          if (built.qrCanvas && typeof QRious === 'function') {
            var pass = state.mode === 'vc' ? sample.u : sample.p;
            new QRious({
              element: built.qrCanvas,
              value: 'http://' + dnsText + '/login?username=' + encodeURIComponent(sample.u) + '&password=' + encodeURIComponent(pass),
              size: 160
            });
          }
        }

        var meta = document.getElementById('dtMetaInfo');
        meta.textContent = state.count + (state.count === 1 ? ' card' : ' cards') + ' • ' + state.mode.toUpperCase() + ' • ' + (state.color === 'bw' ? 'B&W' : 'Color') + (INIT.session ? (' • Router: ' + INIT.session) : '');
      }

      function phpSingleQuote(str) {
        return "'" + String(str || '').replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
      }

      function buildPhpCode() {
        var code = String(INIT.templatePhp || '');
        var yn = function (v) { return v ? "'yes'" : "'no'"; };
        var replacements = [
          [/(\$ngw_show_hotspot_name\s*=\s*)'[^']*';/, '$1' + yn(state.showHotspot) + ';'],
          [/(\$ngw_show_price\s*=\s*)'[^']*';/, '$1' + yn(state.showPrice) + ';'],
          [/(\$ngw_show_help\s*=\s*)'[^']*';/, '$1' + yn(state.showHelp) + ';'],
          [/(\$ngw_show_hint\s*=\s*)'[^']*';/, '$1' + yn(state.showHint) + ';'],
          [/(\$ngw_show_qr\s*=\s*)'[^']*';/, '$1' + (state.showQr ? "'auto'" : "'no'") + ';'],
          [/(\$ngw_help_name\s*=\s*)'[^']*';/, '$1' + phpSingleQuote(state.helpName) + ';'],
          [/(\$ngw_help_phone\s*=\s*)'[^']*';/, '$1' + phpSingleQuote(state.helpPhone) + ';']
        ];
        replacements.forEach(function (pair) {
          code = code.replace(pair[0], pair[1]);
        });
        return code;
      }

      document.querySelectorAll('#dtToggles .ngw-dt-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var key = btn.getAttribute('data-key');
          state[key] = !state[key];
          btn.classList.toggle('is-on', state[key]);
          btn.querySelector('.ngw-dt-state').textContent = state[key] ? 'YES' : 'NO';
          render();
        });
      });

      function bindSeg(id, prop, isNum) {
        document.querySelectorAll('#' + id + ' button').forEach(function (btn) {
          btn.addEventListener('click', function () {
            document.querySelectorAll('#' + id + ' button').forEach(function (b) { b.classList.remove('is-active'); });
            btn.classList.add('is-active');
            var val = btn.getAttribute('data-val');
            state[prop] = isNum ? parseInt(val, 10) : val;
            render();
          });
        });
      }
      bindSeg('dtModeSeg', 'mode', false);
      bindSeg('dtColorSeg', 'color', false);
      bindSeg('dtCountSeg', 'count', true);

      var inputMap = {
        dtHotspot: 'hotspotName',
        dtCurrency: 'currency',
        dtPrice: 'price',
        dtValidity: 'validity',
        dtTime: 'timeLimit',
        dtData: 'dataLimit',
        dtHelpName: 'helpName',
        dtHelpPhone: 'helpPhone'
      };
      Object.keys(inputMap).forEach(function (elId) {
        var inp = document.getElementById(elId);
        var key = inputMap[elId];
        inp.value = state[key];
        inp.addEventListener('input', function () {
          state[key] = inp.value;
          render();
        });
      });

      document.getElementById('dtPrintBtn').addEventListener('click', function () {
        window.print();
      });

      var copyBox = document.getElementById('dtCopyBox');
      var copyTa = document.getElementById('dtCopyTextarea');
      document.getElementById('dtCopyPhpBtn').addEventListener('click', function () {
        var phpCode = buildPhpCode();
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
          navigator.clipboard.writeText(phpCode).then(function () {
            showToast('PHP কোড কপি হয়েছে!');
          }).catch(function () {
            copyTa.value = phpCode;
            copyBox.classList.add('is-open');
            copyTa.focus();
            copyTa.select();
          });
        } else {
          copyTa.value = phpCode;
          copyBox.classList.add('is-open');
          copyTa.focus();
          copyTa.select();
        }
      });
      document.getElementById('dtCopyClose').addEventListener('click', function () {
        copyBox.classList.remove('is-open');
      });
      document.getElementById('dtCopySelectBtn').addEventListener('click', function () {
        copyTa.focus();
        copyTa.select();
        try {
          document.execCommand('copy');
          showToast('PHP কোড কপি হয়েছে!');
          copyBox.classList.remove('is-open');
        } catch (e) {
          showToast('Ctrl+C দিয়ে কপি করুন');
        }
      });

      render();
    })();
  </script>
</body>
</html><?php
    exit;
  }

}
?>
<!DOCTYPE html>
<html>
	<head>
		<title>Voucher-<?= htmlspecialchars((string)$hotspotname . "-" . (isset($getuprofile) ? $getuprofile : '') . "-" . $id, ENT_QUOTES, 'UTF-8'); ?></title>
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
		<meta http-equiv="pragma" content="no-cache" />
    <link rel="icon" type="image/png" href="../img/favicon.png?v=nextgan" />
    <script src="../js/qrious.min.js"></script>
		<style>
body {
  color: #000000;
  background-color: #FFFFFF;
  font-size: 14px;
  font-family:  'Helvetica', arial, sans-serif;
  margin: 0px;
  -webkit-print-color-adjust: exact;
}
table.voucher {
  display: inline-block;
  border: 2px solid black;
  margin: 2px;
}
@page
{
  size: auto;
  margin-left: 7mm;
  margin-right: 3mm;
  margin-top: 9mm;
  margin-bottom: 3mm;
}
@media print
{
  table { page-break-after:auto }
  tr    { page-break-inside:avoid; page-break-after:auto }
  td    { page-break-inside:avoid; page-break-after:auto }
  thead { display:table-header-group }
  tfoot { display:table-footer-group }
}
#num {
  float:right;
  display:inline-block;
}
.qrc {
  width:30px;
  height:30px;
  margin-top:1px;
}
		</style>
	</head>
	<body>

<?php
include($resolvedTemplatePath);
?>


	
</body>
</html>
