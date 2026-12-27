<?php
/* ============================================================================
 *  NEXTGAN WIFI — PROFESSIONAL COLORFUL VOUCHER CARD TEMPLATE (220px)
 *  Super Admin Design #2 — Coexists safely alongside Design #1 (template.php)
 *  Refined palette harmonized to NG NextGanWiFi logo (#0146AA / #0284C7 / #16A34A)
 *
 *  ┌──────────────────────────────────────────────────────────────────────┐
 *  │  EASY SETTINGS BOX — শুধু নিচের 'yes' বা 'no' পরিবর্তন করুন         │
 *  └──────────────────────────────────────────────────────────────────────┘
 */
$ngw_show_hotspot_name = 'yes';  // 'yes' = রাউটারের হটস্পট নেম দেখাবে | 'no' = দেখাবে না
$ngw_show_price        = 'yes';  // 'yes' = প্যাকেজের প্রাইস ও কারেন্সি দেখাবে | 'no' = দেখাবে না
$ngw_show_help         = 'yes';  // 'yes' = নিচে হেল্প নাম ও মোবাইল দেখাবে | 'no' = দেখাবে না
$ngw_show_hint         = 'no';   // 'yes' = ছোট ব্যবহার নির্দেশিকা দেখাবে | 'no' = হাইড থাকবে
$ngw_show_qr           = 'auto'; // 'auto' = প্রিন্ট সেটিংস অনুযায়ী | 'yes' = সবসময় | 'no' = বন্ধ

// হেল্প ডেস্ক তথ্য ($ngw_show_help = 'yes' হলে দেখাবে)
$ngw_help_name         = 'Support';      // নাম (খালি রাখলে শুধু নম্বর দেখাবে)
$ngw_help_phone        = '017XXXXXXXX';  // মোবাইল নম্বর (খালি রাখলে লাইনটি অটো হাইড হবে)

// নোট: Serial (#1), Logo ($logo), Validity ($validity), Time Limit ($timelimit),
//      Data Limit ($datalimit — থাকলে অটো শো করবে!) এবং Price ($price) সব অটো আসে।
/* ========================================================================== */

if (!function_exists('ngwVoucherFmtValidity')) {
  function ngwVoucherFmtValidity($raw) {
    $s = trim((string)$raw);
    if ($s === '') return '';
    if (preg_match('/^(\d+)\s*d$/i', $s, $m)) {
      $n = (int)$m[1];
      return $n . ($n === 1 ? ' Day' : ' Days');
    }
    if (preg_match('/^(\d+)\s*h$/i', $s, $m)) {
      $n = (int)$m[1];
      return $n . ($n === 1 ? ' Hour' : ' Hours');
    }
    if (preg_match('/^(\d+)\s*w$/i', $s, $m)) {
      $n = (int)$m[1];
      return $n . ($n === 1 ? ' Week' : ' Weeks');
    }
    if (preg_match('/^(\d+)\s*m$/i', $s, $m)) {
      return (int)$m[1] . ' Min';
    }
    return $s;
  }
}

$__ngwShowHotspot = (strtolower(trim($ngw_show_hotspot_name)) === 'yes');
$__ngwShowPrice   = (strtolower(trim($ngw_show_price)) === 'yes');
$__ngwShowHelp    = (strtolower(trim($ngw_show_help)) === 'yes' && trim($ngw_help_phone) !== '');
$__ngwShowHint    = (strtolower(trim($ngw_show_hint)) === 'yes');
$__ngwQrMode      = strtolower(trim($ngw_show_qr));
$__ngwShowQr      = ($__ngwQrMode === 'yes') || ($__ngwQrMode === 'auto' && isset($qr) && strtolower((string)$qr) === 'yes');

$__ngwValLabel    = ngwVoucherFmtValidity(isset($validity) ? $validity : '');
$__ngwTimeLabel   = isset($timelimit) ? trim((string)$timelimit) : '';
$__ngwDataLabel   = isset($datalimit) ? trim((string)$datalimit) : '';
$__ngwHasData     = ($__ngwDataLabel !== '' && $__ngwDataLabel !== '0');
$__ngwPriceLabel  = isset($price) ? trim((string)$price) : '';
$__ngwHotspotName = isset($hotspotname) ? trim((string)$hotspotname) : '';
$__ngwSerialNum   = isset($num) ? (string)$num : '';
$__ngwUserMode    = isset($usermode) ? (string)$usermode : 'vc';
$__ngwUserEsc     = htmlspecialchars(isset($username) ? (string)$username : '', ENT_QUOTES, 'UTF-8');
$__ngwPassEsc     = htmlspecialchars(isset($password) ? (string)$password : '', ENT_QUOTES, 'UTF-8');
$__ngwHsEsc       = htmlspecialchars($__ngwHotspotName, ENT_QUOTES, 'UTF-8');
$__ngwHelpNameEsc = htmlspecialchars(trim($ngw_help_name), ENT_QUOTES, 'UTF-8');
$__ngwHelpPhEsc   = htmlspecialchars(trim($ngw_help_phone), ENT_QUOTES, 'UTF-8');
$__ngwPriceEsc    = htmlspecialchars($__ngwPriceLabel, ENT_QUOTES, 'UTF-8');
$__ngwValEsc      = htmlspecialchars($__ngwValLabel, ENT_QUOTES, 'UTF-8');
$__ngwTimeEsc     = htmlspecialchars($__ngwTimeLabel, ENT_QUOTES, 'UTF-8');
$__ngwDataEsc     = htmlspecialchars($__ngwDataLabel, ENT_QUOTES, 'UTF-8');
$__ngwSerEsc      = htmlspecialchars($__ngwSerialNum, ENT_QUOTES, 'UTF-8');

if (!defined('NGW_CARD_COLORFUL_CSS')) {
  define('NGW_CARD_COLORFUL_CSS', 1);
  echo '<style>
  .ngw-vcc-tbl.voucher{
    width:220px;
    box-sizing:border-box;
    border:1.5px solid #cbd5e1 !important;
    border-radius:10px;
    border-collapse:separate;
    border-spacing:0;
    background:linear-gradient(155deg, #f4f9ff 0%, #ffffff 48%, #f1faf4 100%);
    color:#0f172a;
    margin:4px;
    overflow:hidden;
    font-family:"Segoe UI",Arial,Helvetica,sans-serif;
    display:inline-table;
    vertical-align:top;
    box-shadow:0 2px 8px rgba(15,41,82,0.08);
    -webkit-print-color-adjust:exact;
    print-color-adjust:exact;
  }
  .ngw-vcc-tbl .qrcode{width:54px;height:54px;display:block;margin:0 auto;}
  .ngw-vcc-crown{
    height:4px;
    padding:0;
    font-size:0;
    line-height:0;
    background:linear-gradient(90deg, #0b2545 0%, #0146aa 38%, #0284c7 66%, #16a34a 100%);
  }
  .ngw-vcc-head{
    padding:4px 7px 4px 7px;
    background:linear-gradient(90deg, #ffffff 0%, #f8fbff 65%, #f3fbf6 100%);
    border-bottom:1px solid #e2e8f0;
  }
  .ngw-vcc-head-row{width:100%;border-collapse:collapse;table-layout:fixed;}
  .ngw-vcc-logo{height:21px;width:auto;max-width:108px;vertical-align:middle;border:0;display:block;}
  .ngw-vcc-head-right{text-align:right;vertical-align:top;padding-left:4px;overflow:hidden;}
  .ngw-vcc-serial{
    font-size:7.5px;
    font-weight:700;
    color:#64748b;
    display:block;
    line-height:1;
    letter-spacing:0.2px;
    margin-bottom:2px;
  }
  .ngw-vcc-hs-sm{
    font-size:9px;
    font-weight:700;
    color:#0f2952;
    line-height:1.15;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
    display:block;
  }
  .ngw-vcc-body{padding:8px 8px 6px 8px;}
  .ngw-vcc-lbl-vc{font-size:7.5px;font-weight:700;letter-spacing:0.7px;text-transform:uppercase;color:#475569;text-align:center;padding-bottom:2.5px;}
  .ngw-vcc-lbl-user{font-size:7px;font-weight:700;letter-spacing:0.55px;text-transform:uppercase;color:#0146aa;text-align:center;padding-bottom:1.5px;}
  .ngw-vcc-lbl-pass{font-size:7px;font-weight:700;letter-spacing:0.55px;text-transform:uppercase;color:#15803d;text-align:center;padding-bottom:1.5px;}
  .ngw-vcc-code-box{
    border:1.5px solid #0284c7;
    border-left:3.5px solid #0146aa;
    border-radius:6px;
    padding:4.5px 5px;
    font-size:14.5px;
    font-weight:800;
    letter-spacing:0.9px;
    text-align:center;
    color:#0f2952;
    background:#ffffff;
    line-height:1.15;
    word-break:break-all;
    box-shadow:0 1px 2px rgba(1,70,170,0.06);
  }
  .ngw-vcc-user-box{
    border:1.25px solid #7dd3fc;
    border-left:3px solid #0146aa;
    border-radius:5px;
    padding:2.5px 4px;
    font-size:11px;
    font-weight:800;
    text-align:center;
    color:#0f2952;
    background:#f0f7ff;
    line-height:1.2;
    word-break:break-all;
  }
  .ngw-vcc-pass-box{
    border:1.25px solid #86efac;
    border-left:3px solid #16a34a;
    border-radius:5px;
    padding:2.5px 4px;
    font-size:11px;
    font-weight:800;
    text-align:center;
    color:#064e3b;
    background:#f0fdf4;
    line-height:1.2;
    word-break:break-all;
  }
  .ngw-vcc-qr-cell{width:66px;padding-left:6px;vertical-align:middle;text-align:center;}
  .ngw-vcc-qr-pad{
    background:#ffffff;
    border:1px solid #cbd5e1;
    border-radius:6px;
    padding:2.5px;
    display:inline-block;
  }
  .ngw-vcc-qr-cap{font-size:6.5px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:0.45px;margin-top:2px;}
  .ngw-vcc-meta{padding:0 8px 7px 8px;text-align:center;}
  .ngw-vcc-pill{
    display:inline-block;
    border-radius:4px;
    padding:1.5px 5.5px;
    font-size:8.8px;
    font-weight:700;
    margin:1px 1.5px;
    line-height:1.3;
  }
  .ngw-vcc-pill-val{background:#eff6ff;border:1px solid #93c5fd;color:#1e40af;}
  .ngw-vcc-pill-time{background:#f0fdfa;border:1px solid #5eead4;color:#0f766e;}
  .ngw-vcc-pill-data{background:#f0fdf4;border:1px solid #86efac;color:#166534;}
  .ngw-vcc-pill-price{
    background:linear-gradient(135deg, #0b2545 0%, #0146aa 100%);
    border:1px solid #0b2545;
    color:#ffffff;
    padding:1.5px 7px;
  }
  .ngw-vcc-foot{
    border-top:1px dashed #cbd5e1;
    padding:4px 8px 5px 8px;
    text-align:center;
    background:linear-gradient(90deg, #f8fbff 0%, #f8fafc 50%, #f2faf5 100%);
    border-bottom-left-radius:8px;
    border-bottom-right-radius:8px;
  }
  .ngw-vcc-hint{font-size:7.5px;font-weight:600;color:#475569;line-height:1.25;}
  .ngw-vcc-help{font-size:8.5px;font-weight:700;color:#0f2952;line-height:1.3;}
  .ngw-vcc-help-lbl{color:#15803d;font-weight:700;}
  @media print{
    .ngw-vcc-tbl.voucher{page-break-inside:avoid;break-inside:avoid;box-shadow:none;}
  }
  </style>';
}
?>
<table class="voucher ngw-vcc-tbl">
  <tbody>
    <!-- Top Brand Accent Crown -->
    <tr><td class="ngw-vcc-crown"></td></tr>

    <!-- Header: Logo (Left) + Tiny Plain Serial Corner & Compact Hotspot Name (Right) -->
    <tr>
      <td class="ngw-vcc-head">
        <table class="ngw-vcc-head-row">
          <tr>
            <td style="text-align:left;vertical-align:middle;width:54%;">
              <img src="<?= $logo; ?>" alt="logo" class="ngw-vcc-logo">
            </td>
            <td class="ngw-vcc-head-right" style="width:46%;">
              <?php if ($__ngwSerEsc !== '') { ?>
                <span class="ngw-vcc-serial"><?= $__ngwSerEsc; ?></span>
              <?php } ?>
              <?php if ($__ngwShowHotspot && $__ngwHsEsc !== '') { ?>
                <span class="ngw-vcc-hs-sm"><?= $__ngwHsEsc; ?></span>
              <?php } ?>
            </td>
          </tr>
        </table>
      </td>
    </tr>

    <!-- Body: Voucher Code / Color-Coded Username & Password + Optional QR -->
    <tr>
      <td class="ngw-vcc-body">
        <table style="width:100%;border-collapse:collapse;">
          <tr>
            <td style="vertical-align:middle;">
              <?php if ($__ngwUserMode === 'vc') { ?>
                <div class="ngw-vcc-lbl-vc">Voucher Code</div>
                <div class="ngw-vcc-code-box"><?= $__ngwUserEsc; ?></div>
              <?php } else { ?>
                <table style="width:100%;border-collapse:collapse;table-layout:fixed;">
                  <?php if ($__ngwShowQr) { ?>
                  <tr><td><div class="ngw-vcc-lbl-user">Username</div><div class="ngw-vcc-user-box"><?= $__ngwUserEsc; ?></div></td></tr>
                  <tr><td style="padding-top:3.5px;"><div class="ngw-vcc-lbl-pass">Password</div><div class="ngw-vcc-pass-box"><?= $__ngwPassEsc; ?></div></td></tr>
                  <?php } else { ?>
                  <tr>
                    <td style="padding-right:2.5px;"><div class="ngw-vcc-lbl-user">Username</div><div class="ngw-vcc-user-box"><?= $__ngwUserEsc; ?></div></td>
                    <td style="padding-left:2.5px;"><div class="ngw-vcc-lbl-pass">Password</div><div class="ngw-vcc-pass-box"><?= $__ngwPassEsc; ?></div></td>
                  </tr>
                  <?php } ?>
                </table>
              <?php } ?>
            </td>
            <?php if ($__ngwShowQr) { ?>
            <td class="ngw-vcc-qr-cell">
              <div class="ngw-vcc-qr-pad"><?= $qrcode; ?></div>
              <div class="ngw-vcc-qr-cap">Scan Login</div>
            </td>
            <?php } ?>
          </tr>
        </table>
      </td>
    </tr>

    <!-- Package Info Pills: Clean Harmonized Palette (Data Limit AUTO-SHOWS when present!) -->
    <?php if ($__ngwValEsc !== '' || $__ngwTimeEsc !== '' || $__ngwHasData || ($__ngwShowPrice && $__ngwPriceEsc !== '')) { ?>
    <tr>
      <td class="ngw-vcc-meta">
        <?php if ($__ngwValEsc !== '') { ?>
          <span class="ngw-vcc-pill ngw-vcc-pill-val"><?= $__ngwValEsc; ?></span>
        <?php } ?>
        <?php if ($__ngwTimeEsc !== '' && strtolower($__ngwTimeEsc) !== strtolower((string)(isset($validity) ? $validity : ''))) { ?>
          <span class="ngw-vcc-pill ngw-vcc-pill-time"><?= $__ngwTimeEsc; ?></span>
        <?php } ?>
        <?php if ($__ngwHasData) { ?>
          <span class="ngw-vcc-pill ngw-vcc-pill-data">Data: <?= $__ngwDataEsc; ?></span>
        <?php } ?>
        <?php if ($__ngwShowPrice && $__ngwPriceEsc !== '') { ?>
          <span class="ngw-vcc-pill ngw-vcc-pill-price"><?= $__ngwPriceEsc; ?></span>
        <?php } ?>
      </td>
    </tr>
    <?php } ?>

    <!-- Footer: Optional Usage Hint + Optional Help Desk -->
    <?php if ($__ngwShowHint || $__ngwShowHelp) { ?>
    <tr>
      <td class="ngw-vcc-foot">
        <?php if ($__ngwShowHint) { ?>
          <div class="ngw-vcc-hint">WiFi কানেক্ট &rarr; ব্রাউজার &rarr; কোড দিন</div>
        <?php } ?>
        <?php if ($__ngwShowHelp) { ?>
          <div class="ngw-vcc-help">
            <span class="ngw-vcc-help-lbl"><?= $__ngwHelpNameEsc !== '' ? ($__ngwHelpNameEsc . ': ') : 'Help: '; ?></span><?= $__ngwHelpPhEsc; ?>
          </div>
        <?php } ?>
      </td>
    </tr>
    <?php } ?>
  </tbody>
</table>
