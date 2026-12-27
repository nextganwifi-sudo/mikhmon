import React, { useMemo, useState } from 'react';
import { Check, Copy, Printer, RotateCcw, Eye, Sliders, Code2, Wifi } from 'lucide-react';

type YesNo = 'yes' | 'no';
type UserMode = 'vc' | 'up';

const SAMPLE_CODES = [
  { u: 'NGW8472', p: '4821' },
  { u: 'NGW3195', p: '9042' },
  { u: 'NGW6740', p: '1583' },
  { u: 'NGW9204', p: '7736' },
  { u: 'NGW5581', p: '6419' },
  { u: 'NGW2038', p: '3350' },
  { u: 'NGW7614', p: '8827' },
  { u: 'NGW4496', p: '2194' },
];

function fmtValidity(raw: string): string {
  const s = raw.trim();
  if (!s) return '';
  const d = s.match(/^(\d+)\s*d$/i);
  if (d) return `${Number(d[1])} ${Number(d[1]) === 1 ? 'Day' : 'Days'}`;
  const h = s.match(/^(\d+)\s*h$/i);
  if (h) return `${Number(h[1])} ${Number(h[1]) === 1 ? 'Hour' : 'Hours'}`;
  const w = s.match(/^(\d+)\s*w$/i);
  if (w) return `${Number(w[1])} ${Number(w[1]) === 1 ? 'Week' : 'Weeks'}`;
  const m = s.match(/^(\d+)\s*m$/i);
  if (m) return `${Number(m[1])} Min`;
  return s;
}

function fmtPrice(currency: string, amount: string): string {
  const num = Number(amount);
  if (!Number.isFinite(num) || num <= 0) return '';
  const isIndo = ['rp', 'idr'].includes(currency.trim().toLowerCase());
  if (isIndo) {
    return `${currency} ${Math.round(num).toLocaleString('de-DE')}`;
  }
  return `${currency} ${num.toFixed(2)}`;
}

// Crisp lightweight visual QR SVG placeholder (matches real QRious 58x58 size inside preview)
function MiniQrSvg({ seed }: { seed: string }) {
  const size = 11;
  const cells = useMemo(() => {
    const out: Array<{ x: number; y: number }> = [];
    let h = 2166136261;
    for (let i = 0; i < seed.length; i++) {
      h ^= seed.charCodeAt(i);
      h = Math.imul(h, 16777619);
    }
    const isFinder = (x: number, y: number) =>
      (x < 3 && y < 3) || (x >= size - 3 && y < 3) || (x < 3 && y >= size - 3);
    for (let y = 0; y < size; y++) {
      for (let x = 0; x < size; x++) {
        if (isFinder(x, y)) {
          out.push({ x, y });
        } else if ((x === 3 && y < 4) || (y === 3 && x < 4) || (x === size - 4 && y < 4) || (y === 3 && x >= size - 4) || (x === 3 && y >= size - 4) || (y === size - 4 && x < 4)) {
          continue;
        } else {
          h ^= (x + 1) * 37 + (y + 1) * 91;
          h = Math.imul(h, 16777619);
          if ((h >>> 0) % 2 === 0) out.push({ x, y });
        }
      }
    }
    return out;
  }, [seed]);

  return (
    <svg
      viewBox={`-1 -1 ${size + 2} ${size + 2}`}
      className="w-[58px] h-[58px] block mx-auto bg-white"
      shapeRendering="crispEdges"
      aria-label="QR Code Preview"
    >
      {cells.map((c, idx) => (
        <rect key={idx} x={c.x} y={c.y} width={1} height={1} fill="#0f172a" />
      ))}
    </svg>
  );
}

interface VoucherCardProps {
  serial: number;
  username: string;
  password: string;
  userMode: UserMode;
  showHotspot: YesNo;
  showPrice: YesNo;
  showSerial: YesNo;
  showHelp: YesNo;
  showDns: YesNo;
  showProfile: YesNo;
  showHint: YesNo;
  showQr: boolean;
  hotspotName: string;
  dnsName: string;
  currency: string;
  priceAmount: string;
  validity: string;
  timeLimit: string;
  dataLimit: string;
  profileName: string;
  helpName: string;
  helpPhone: string;
  grayscale: boolean;
}

function VoucherCard(props: VoucherCardProps) {
  const valLabel = fmtValidity(props.validity);
  const priceLabel = fmtPrice(props.currency, props.priceAmount);
  const hasData = props.dataLimit.trim() !== '' && props.dataLimit.trim() !== '0';
  const showHelpLine = props.showHelp === 'yes' && props.helpPhone.trim() !== '';
  const showTime =
    props.timeLimit.trim() !== '' &&
    props.timeLimit.trim().toLowerCase() !== props.validity.trim().toLowerCase();

  return (
    <div
      className={`w-[220px] box-border rounded-[7px] border-[1.5px] border-slate-900 bg-white text-slate-900 overflow-hidden shadow-sm shrink-0 ${
        props.grayscale ? 'grayscale contrast-125' : ''
      }`}
      style={{ fontFamily: 'Arial, Helvetica, sans-serif' }}
    >
      {/* Header: Logo + Serial */}
      <div className="px-[7px] pt-[5px] pb-[4px] border-b-[1.5px] border-slate-900 bg-slate-50 flex items-center justify-between gap-2">
        <img
          src="/ngw-logo.png"
          alt="NextGan WiFi"
          className="h-[24px] w-auto max-w-[118px] block object-contain"
        />
        {props.showSerial === 'yes' && (
          <span className="text-[10px] font-bold text-slate-900 border border-slate-900 rounded-[4px] px-[5px] py-[1px] bg-white leading-[1.25] whitespace-nowrap">
            #{props.serial}
          </span>
        )}
      </div>

      {/* Optional Hotspot Name */}
      {props.showHotspot === 'yes' && props.hotspotName.trim() !== '' && (
        <div className="text-[10.5px] font-bold text-slate-900 text-center px-[6px] py-[2.5px] border-b border-slate-300 bg-slate-100 tracking-[0.2px] truncate">
          {props.hotspotName.trim()}
        </div>
      )}

      {/* Body: Code / UP + Optional QR */}
      <div className="px-[7px] pt-[6px] pb-[5px] flex items-center gap-[6px]">
        <div className="flex-1 min-w-0">
          {props.userMode === 'vc' ? (
            <>
              <div className="text-[8.5px] font-bold tracking-[0.6px] uppercase text-slate-600 text-center pb-[2px]">
                Voucher Code
              </div>
              <div className="border-[1.5px] border-slate-900 rounded-[4px] px-[4px] py-[3px] text-[15px] font-extrabold tracking-[0.8px] text-center text-slate-900 bg-white leading-[1.15] break-all">
                {props.username}
              </div>
            </>
          ) : props.showQr ? (
            <div className="space-y-[3px]">
              <div>
                <div className="text-[8px] font-bold tracking-[0.5px] uppercase text-slate-600 text-center">
                  Username
                </div>
                <div className="border border-slate-900 rounded-[4px] px-[3px] py-[2px] text-[11.5px] font-extrabold text-center text-slate-900 bg-white leading-[1.2] break-all">
                  {props.username}
                </div>
              </div>
              <div>
                <div className="text-[8px] font-bold tracking-[0.5px] uppercase text-slate-600 text-center">
                  Password
                </div>
                <div className="border border-slate-900 rounded-[4px] px-[3px] py-[2px] text-[11.5px] font-extrabold text-center text-slate-900 bg-white leading-[1.2] break-all">
                  {props.password}
                </div>
              </div>
            </div>
          ) : (
            <div className="grid grid-cols-2 gap-[4px]">
              <div>
                <div className="text-[8px] font-bold tracking-[0.5px] uppercase text-slate-600 text-center pb-[1px]">
                  Username
                </div>
                <div className="border border-slate-900 rounded-[4px] px-[3px] py-[2px] text-[11.5px] font-extrabold text-center text-slate-900 bg-white leading-[1.2] break-all">
                  {props.username}
                </div>
              </div>
              <div>
                <div className="text-[8px] font-bold tracking-[0.5px] uppercase text-slate-600 text-center pb-[1px]">
                  Password
                </div>
                <div className="border border-slate-900 rounded-[4px] px-[3px] py-[2px] text-[11.5px] font-extrabold text-center text-slate-900 bg-white leading-[1.2] break-all">
                  {props.password}
                </div>
              </div>
            </div>
          )}
        </div>

        {props.showQr && (
          <div className="w-[62px] shrink-0 text-center">
            <MiniQrSvg seed={`${props.username}:${props.password}:${props.dnsName}`} />
            <div className="text-[7px] font-bold text-slate-600 uppercase tracking-[0.4px] mt-[1px]">
              Scan Login
            </div>
          </div>
        )}
      </div>

      {/* Package Meta Pills */}
      {(valLabel || showTime || hasData || (props.showProfile === 'yes' && props.profileName.trim()) || (props.showPrice === 'yes' && priceLabel)) && (
        <div className="px-[7px] pb-[5px] text-center flex flex-wrap items-center justify-center gap-[3px]">
          {valLabel && (
            <span className="inline-block border border-slate-700 rounded-[3px] px-[5px] py-[1px] text-[9.5px] font-bold text-slate-900 bg-slate-50 leading-[1.3]">
              {valLabel}
            </span>
          )}
          {showTime && (
            <span className="inline-block border border-slate-700 rounded-[3px] px-[5px] py-[1px] text-[9.5px] font-bold text-slate-900 bg-slate-50 leading-[1.3]">
              {props.timeLimit.trim()}
            </span>
          )}
          {hasData && (
            <span className="inline-block border border-slate-900 rounded-[3px] px-[5px] py-[1px] text-[9.5px] font-bold text-slate-900 bg-slate-200 leading-[1.3]">
              Data: {props.dataLimit.trim()}
            </span>
          )}
          {props.showProfile === 'yes' && props.profileName.trim() !== '' && (
            <span className="inline-block border border-slate-700 rounded-[3px] px-[5px] py-[1px] text-[9.5px] font-bold text-slate-900 bg-slate-50 leading-[1.3]">
              {props.profileName.trim()}
            </span>
          )}
          {props.showPrice === 'yes' && priceLabel && (
            <span className="inline-block border border-slate-900 rounded-[3px] px-[6px] py-[1px] text-[9.5px] font-bold text-white bg-slate-900 leading-[1.3]">
              {priceLabel}
            </span>
          )}
        </div>
      )}

      {/* Footer: DNS + Hint + Help Contact */}
      {(props.showDns === 'yes' || props.showHint === 'yes' || showHelpLine) && (
        <div className="border-t border-dashed border-slate-500 px-[7px] py-[4px] text-center bg-slate-50">
          {props.showDns === 'yes' && (
            <div className="text-[9.5px] font-bold text-slate-900 leading-[1.3]">
              Login: http://{props.dnsName.trim() || 'login.net'}
            </div>
          )}
          {props.showHint === 'yes' && (
            <div className="text-[7.5px] text-slate-600 leading-[1.25] mt-[1px]">
              WiFi কানেক্ট → ব্রাউজার → কোড দিন
            </div>
          )}
          {showHelpLine && (
            <div className="text-[8.5px] font-bold text-slate-900 leading-[1.25] mt-[2px] border-t border-dotted border-slate-300 pt-[2px]">
              {props.helpName.trim() ? `${props.helpName.trim()}: ` : 'Help: '}
              {props.helpPhone.trim()}
            </div>
          )}
        </div>
      )}
    </div>
  );
}

function buildPhpTemplate(cfg: {
  showHotspot: YesNo;
  showPrice: YesNo;
  showSerial: YesNo;
  showHelp: YesNo;
  showDns: YesNo;
  showProfile: YesNo;
  showHint: YesNo;
  qrMode: 'auto' | 'yes' | 'no';
  helpName: string;
  helpPhone: string;
}): string {
  const escPhp = (s: string) => s.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
  return `<?php
/* ============================================================================
 *  NEXTGAN WIFI — VOUCHER CARD TEMPLATE (220px Standard Mikhmon Size)
 *  শুধু নিচের বক্সের 'yes' বা 'no' পরিবর্তন করুন:
 * ============================================================================ */
$ngw_show_hotspot_name = '${cfg.showHotspot}';  // 'yes' = হটস্পট নেম দেখাবে | 'no' = দেখাবে না
$ngw_show_price        = '${cfg.showPrice}';  // 'yes' = প্রাইস ও কারেন্সি দেখাবে | 'no' = দেখাবে না
$ngw_show_serial       = '${cfg.showSerial}';  // 'yes' = সিরিয়াল [#1] দেখাবে | 'no' = দেখাবে না
$ngw_show_help         = '${cfg.showHelp}';  // 'yes' = হেল্প নাম ও মোবাইল দেখাবে | 'no' = দেখাবে না
$ngw_show_dns_login    = '${cfg.showDns}';  // 'yes' = Login: http://dnsname দেখাবে | 'no' = দেখাবে না
$ngw_show_profile      = '${cfg.showProfile}';  // 'yes' = প্রোফাইল নাম দেখাবে | 'no' = হাইড
$ngw_show_hint         = '${cfg.showHint}';  // 'yes' = ব্যবহার নির্দেশিকা দেখাবে | 'no' = হাইড
$ngw_show_qr           = '${cfg.qrMode}'; // 'auto' = প্রিন্ট সেটিংস | 'yes' = সবসময় | 'no' = বন্ধ

$ngw_help_name         = '${escPhp(cfg.helpName)}';
$ngw_help_phone        = '${escPhp(cfg.helpPhone)}';
/* নোট: Logo, Validity, Time Limit, Data Limit (থাকলে অটো শো করবে!), DNS ও Currency অটো আসে */
/* ========================================================================== */

if (!function_exists('ngwVoucherFmtValidity')) {
  function ngwVoucherFmtValidity($raw) {
    $s = trim((string)$raw);
    if ($s === '') return '';
    if (preg_match('/^(\\d+)\\s*d$/i', $s, $m)) { $n = (int)$m[1]; return $n . ($n === 1 ? ' Day' : ' Days'); }
    if (preg_match('/^(\\d+)\\s*h$/i', $s, $m)) { $n = (int)$m[1]; return $n . ($n === 1 ? ' Hour' : ' Hours'); }
    if (preg_match('/^(\\d+)\\s*w$/i', $s, $m)) { $n = (int)$m[1]; return $n . ($n === 1 ? ' Week' : ' Weeks'); }
    if (preg_match('/^(\\d+)\\s*m$/i', $s, $m)) { return (int)$m[1] . ' Min'; }
    return $s;
  }
}

$__ngwShowHotspot = (strtolower(trim($ngw_show_hotspot_name)) === 'yes');
$__ngwShowPrice   = (strtolower(trim($ngw_show_price)) === 'yes');
$__ngwShowSerial  = (strtolower(trim($ngw_show_serial)) === 'yes');
$__ngwShowHelp    = (strtolower(trim($ngw_show_help)) === 'yes' && trim($ngw_help_phone) !== '');
$__ngwShowDns     = (strtolower(trim($ngw_show_dns_login)) === 'yes');
$__ngwShowProfile = (strtolower(trim($ngw_show_profile)) === 'yes');
$__ngwShowHint    = (strtolower(trim($ngw_show_hint)) === 'yes');
$__ngwQrMode      = strtolower(trim($ngw_show_qr));
$__ngwShowQr      = ($__ngwQrMode === 'yes') || ($__ngwQrMode === 'auto' && isset($qr) && strtolower((string)$qr) === 'yes');

$__ngwValLabel    = ngwVoucherFmtValidity(isset($validity) ? $validity : '');
$__ngwTimeLabel   = isset($timelimit) ? trim((string)$timelimit) : '';
$__ngwDataLabel   = isset($datalimit) ? trim((string)$datalimit) : '';
$__ngwHasData     = ($__ngwDataLabel !== '' && $__ngwDataLabel !== '0');
$__ngwPriceLabel  = isset($price) ? trim((string)$price) : '';
$__ngwHotspotName = isset($hotspotname) ? trim((string)$hotspotname) : '';
$__ngwDnsName     = isset($dnsname) ? trim((string)$dnsname) : 'login.net';
$__ngwProfileName = isset($profile) ? trim((string)$profile) : '';
$__ngwSerialNum   = isset($num) ? (string)$num : '';
$__ngwUserMode    = isset($usermode) ? (string)$usermode : 'vc';
$__ngwUserEsc     = htmlspecialchars(isset($username) ? (string)$username : '', ENT_QUOTES, 'UTF-8');
$__ngwPassEsc     = htmlspecialchars(isset($password) ? (string)$password : '', ENT_QUOTES, 'UTF-8');
$__ngwDnsEsc      = htmlspecialchars($__ngwDnsName !== '' ? $__ngwDnsName : 'login.net', ENT_QUOTES, 'UTF-8');
$__ngwHsEsc       = htmlspecialchars($__ngwHotspotName, ENT_QUOTES, 'UTF-8');
$__ngwHelpNameEsc = htmlspecialchars(trim($ngw_help_name), ENT_QUOTES, 'UTF-8');
$__ngwHelpPhEsc   = htmlspecialchars(trim($ngw_help_phone), ENT_QUOTES, 'UTF-8');
$__ngwPriceEsc    = htmlspecialchars($__ngwPriceLabel, ENT_QUOTES, 'UTF-8');
$__ngwValEsc      = htmlspecialchars($__ngwValLabel, ENT_QUOTES, 'UTF-8');
$__ngwTimeEsc     = htmlspecialchars($__ngwTimeLabel, ENT_QUOTES, 'UTF-8');
$__ngwDataEsc     = htmlspecialchars($__ngwDataLabel, ENT_QUOTES, 'UTF-8');
$__ngwProfEsc     = htmlspecialchars($__ngwProfileName, ENT_QUOTES, 'UTF-8');
$__ngwSerEsc      = htmlspecialchars($__ngwSerialNum, ENT_QUOTES, 'UTF-8');

if (!defined('NGW_CARD_DRAFT_CSS')) {
  define('NGW_CARD_DRAFT_CSS', 1);
  echo '<style>
  .ngw-vcd-tbl.voucher{width:220px;box-sizing:border-box;border:1.5px solid #0f172a !important;border-radius:7px;border-collapse:separate;border-spacing:0;background:#fff;color:#0f172a;margin:3px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;display:inline-table;vertical-align:top;-webkit-print-color-adjust:exact;print-color-adjust:exact;}
  .ngw-vcd-tbl .qrcode{width:58px;height:58px;display:block;margin:0 auto;}
  .ngw-vcd-head{padding:5px 7px 4px 7px;border-bottom:1.5px solid #0f172a;background:#f8fafc;}
  .ngw-vcd-head-row{width:100%;border-collapse:collapse;}
  .ngw-vcd-logo{height:24px;width:auto;max-width:118px;vertical-align:middle;border:0;display:block;}
  .ngw-vcd-serial{font-size:10px;font-weight:700;color:#0f172a;border:1px solid #0f172a;border-radius:4px;padding:1px 5px;background:#fff;display:inline-block;line-height:1.25;}
  .ngw-vcd-hs{font-size:10.5px;font-weight:700;color:#0f172a;text-align:center;padding:2.5px 6px;border-bottom:1px solid #cbd5e1;background:#f1f5f9;letter-spacing:0.2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  .ngw-vcd-body{padding:6px 7px 5px 7px;}
  .ngw-vcd-lbl{font-size:8.5px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;color:#475569;text-align:center;padding-bottom:2px;}
  .ngw-vcd-code-box{border:1.5px solid #0f172a;border-radius:4px;padding:3px 4px;font-size:15px;font-weight:800;letter-spacing:0.8px;text-align:center;color:#0f172a;background:#fff;line-height:1.15;word-break:break-all;}
  .ngw-vcd-up-box{border:1.2px solid #0f172a;border-radius:4px;padding:2px 3px;font-size:11.5px;font-weight:800;text-align:center;color:#0f172a;background:#fff;line-height:1.2;word-break:break-all;}
  .ngw-vcd-qr-cell{width:64px;padding-left:6px;vertical-align:middle;text-align:center;}
  .ngw-vcd-qr-cap{font-size:7px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:0.4px;margin-top:1px;}
  .ngw-vcd-meta{padding:0 7px 5px 7px;text-align:center;}
  .ngw-vcd-pill{display:inline-block;border:1px solid #334155;border-radius:3px;padding:1px 5px;font-size:9.5px;font-weight:700;color:#0f172a;background:#f8fafc;margin:1px 1.5px;line-height:1.3;}
  .ngw-vcd-pill-data{border-color:#0f172a;background:#e2e8f0;}
  .ngw-vcd-pill-price{background:#0f172a;color:#fff;border-color:#0f172a;padding:1px 6px;}
  .ngw-vcd-foot{border-top:1px dashed #64748b;padding:3.5px 7px 4px 7px;text-align:center;background:#f8fafc;}
  .ngw-vcd-dns{font-size:9.5px;font-weight:700;color:#0f172a;line-height:1.3;}
  .ngw-vcd-hint{font-size:7.5px;color:#475569;line-height:1.25;margin-top:1px;}
  .ngw-vcd-help{font-size:8.5px;font-weight:700;color:#0f172a;line-height:1.25;margin-top:2px;border-top:1px dotted #cbd5e1;padding-top:2px;}
  @media print{.ngw-vcd-tbl.voucher{page-break-inside:avoid;break-inside:avoid;}}
  </style>';
}
?>
<table class="voucher ngw-vcd-tbl">
  <tbody>
    <tr>
      <td class="ngw-vcd-head">
        <table class="ngw-vcd-head-row"><tr>
          <td style="text-align:left;vertical-align:middle;"><img src="<?= $logo; ?>" alt="logo" class="ngw-vcd-logo"></td>
          <?php if ($__ngwShowSerial && $__ngwSerEsc !== '') { ?>
          <td style="text-align:right;vertical-align:middle;white-space:nowrap;width:1%;"><span class="ngw-vcd-serial">#<?= $__ngwSerEsc; ?></span></td>
          <?php } ?>
        </tr></table>
      </td>
    </tr>
    <?php if ($__ngwShowHotspot && $__ngwHsEsc !== '') { ?>
    <tr><td class="ngw-vcd-hs"><?= $__ngwHsEsc; ?></td></tr>
    <?php } ?>
    <tr>
      <td class="ngw-vcd-body">
        <table style="width:100%;border-collapse:collapse;"><tr>
          <td style="vertical-align:middle;">
            <?php if ($__ngwUserMode === 'vc') { ?>
              <div class="ngw-vcd-lbl">Voucher Code</div>
              <div class="ngw-vcd-code-box"><?= $__ngwUserEsc; ?></div>
            <?php } else { ?>
              <table style="width:100%;border-collapse:collapse;table-layout:fixed;">
                <?php if ($__ngwShowQr) { ?>
                <tr><td><div class="ngw-vcd-lbl">Username</div><div class="ngw-vcd-up-box"><?= $__ngwUserEsc; ?></div></td></tr>
                <tr><td style="padding-top:3px;"><div class="ngw-vcd-lbl">Password</div><div class="ngw-vcd-up-box"><?= $__ngwPassEsc; ?></div></td></tr>
                <?php } else { ?>
                <tr>
                  <td style="padding-right:2px;"><div class="ngw-vcd-lbl">Username</div><div class="ngw-vcd-up-box"><?= $__ngwUserEsc; ?></div></td>
                  <td style="padding-left:2px;"><div class="ngw-vcd-lbl">Password</div><div class="ngw-vcd-up-box"><?= $__ngwPassEsc; ?></div></td>
                </tr>
                <?php } ?>
              </table>
            <?php } ?>
          </td>
          <?php if ($__ngwShowQr) { ?>
          <td class="ngw-vcd-qr-cell"><?= $qrcode; ?><div class="ngw-vcd-qr-cap">Scan Login</div></td>
          <?php } ?>
        </tr></table>
      </td>
    </tr>
    <?php if ($__ngwValEsc !== '' || $__ngwTimeEsc !== '' || $__ngwHasData || ($__ngwShowPrice && $__ngwPriceEsc !== '') || ($__ngwShowProfile && $__ngwProfEsc !== '')) { ?>
    <tr><td class="ngw-vcd-meta">
      <?php if ($__ngwValEsc !== '') { ?><span class="ngw-vcd-pill"><?= $__ngwValEsc; ?></span><?php } ?>
      <?php if ($__ngwTimeEsc !== '' && strtolower($__ngwTimeEsc) !== strtolower((string)(isset($validity) ? $validity : ''))) { ?><span class="ngw-vcd-pill"><?= $__ngwTimeEsc; ?></span><?php } ?>
      <?php if ($__ngwHasData) { ?><span class="ngw-vcd-pill ngw-vcd-pill-data">Data: <?= $__ngwDataEsc; ?></span><?php } ?>
      <?php if ($__ngwShowProfile && $__ngwProfEsc !== '') { ?><span class="ngw-vcd-pill"><?= $__ngwProfEsc; ?></span><?php } ?>
      <?php if ($__ngwShowPrice && $__ngwPriceEsc !== '') { ?><span class="ngw-vcd-pill ngw-vcd-pill-price"><?= $__ngwPriceEsc; ?></span><?php } ?>
    </td></tr>
    <?php } ?>
    <?php if ($__ngwShowDns || $__ngwShowHint || $__ngwShowHelp) { ?>
    <tr><td class="ngw-vcd-foot">
      <?php if ($__ngwShowDns) { ?><div class="ngw-vcd-dns">Login: http://<?= $__ngwDnsEsc; ?></div><?php } ?>
      <?php if ($__ngwShowHint) { ?><div class="ngw-vcd-hint">WiFi কানেক্ট &rarr; ব্রাউজার &rarr; কোড দিন</div><?php } ?>
      <?php if ($__ngwShowHelp) { ?><div class="ngw-vcd-help"><?= $__ngwHelpNameEsc !== '' ? ($__ngwHelpNameEsc . ': ') : 'Help: '; ?><?= $__ngwHelpPhEsc; ?></div><?php } ?>
    </td></tr>
    <?php } ?>
  </tbody>
</table>`;
}

function ToggleRow({
  label,
  value,
  onChange,
}: {
  label: string;
  value: YesNo;
  onChange: (v: YesNo) => void;
}) {
  return (
    <div className="flex items-center justify-between gap-2 py-1.5 border-b border-slate-800/70 last:border-b-0">
      <span className="text-xs font-medium text-slate-200">{label}</span>
      <div className="inline-flex rounded-md border border-slate-700 overflow-hidden bg-slate-900 shrink-0">
        <button
          type="button"
          onClick={() => onChange('yes')}
          className={`px-2.5 py-1 text-[11px] font-bold transition ${
            value === 'yes' ? 'bg-emerald-600 text-white' : 'text-slate-400 hover:text-slate-200'
          }`}
        >
          YES
        </button>
        <button
          type="button"
          onClick={() => onChange('no')}
          className={`px-2.5 py-1 text-[11px] font-bold transition ${
            value === 'no' ? 'bg-rose-600 text-white' : 'text-slate-400 hover:text-slate-200'
          }`}
        >
          NO
        </button>
      </div>
    </div>
  );
}

export default function App() {
  const [showHotspot, setShowHotspot] = useState<YesNo>('yes');
  const [showPrice, setShowPrice] = useState<YesNo>('yes');
  const [showSerial, setShowSerial] = useState<YesNo>('yes');
  const [showHelp, setShowHelp] = useState<YesNo>('yes');
  const [showDns, setShowDns] = useState<YesNo>('yes');
  const [showProfile, setShowProfile] = useState<YesNo>('no');
  const [showHint, setShowHint] = useState<YesNo>('yes');
  const [showQr, setShowQr] = useState<boolean>(true);
  const [userMode, setUserMode] = useState<UserMode>('vc');
  const [grayscale, setGrayscale] = useState<boolean>(false);
  const [cardCount, setCardCount] = useState<1 | 4 | 8>(4);

  const [hotspotName, setHotspotName] = useState('NextGan WiFi Zone');
  const [dnsName, setDnsName] = useState('login.net');
  const [currency, setCurrency] = useState('Tk');
  const [priceAmount, setPriceAmount] = useState('20');
  const [validity, setValidity] = useState('1d');
  const [timeLimit, setTimeLimit] = useState('24h');
  const [dataLimit, setDataLimit] = useState('2 GB');
  const [profileName, setProfileName] = useState('1Day-2GB');
  const [helpName, setHelpName] = useState('Support');
  const [helpPhone, setHelpPhone] = useState('017XXXXXXXX');

  const [tab, setTab] = useState<'preview' | 'code'>('preview');
  const [copied, setCopied] = useState(false);

  const phpCode = useMemo(
    () =>
      buildPhpTemplate({
        showHotspot,
        showPrice,
        showSerial,
        showHelp,
        showDns,
        showProfile,
        showHint,
        qrMode: showQr ? 'auto' : 'no',
        helpName,
        helpPhone,
      }),
    [showHotspot, showPrice, showSerial, showHelp, showDns, showProfile, showHint, showQr, helpName, helpPhone]
  );

  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(phpCode);
      setCopied(true);
      setTimeout(() => setCopied(false), 1800);
    } catch {
      setCopied(false);
    }
  };

  const resetDefaults = () => {
    setShowHotspot('yes');
    setShowPrice('yes');
    setShowSerial('yes');
    setShowHelp('yes');
    setShowDns('yes');
    setShowProfile('no');
    setShowHint('yes');
    setShowQr(true);
    setUserMode('vc');
    setGrayscale(false);
    setCardCount(4);
    setHotspotName('NextGan WiFi Zone');
    setDnsName('login.net');
    setCurrency('Tk');
    setPriceAmount('20');
    setValidity('1d');
    setTimeLimit('24h');
    setDataLimit('2 GB');
    setProfileName('1Day-2GB');
    setHelpName('Support');
    setHelpPhone('017XXXXXXXX');
  };

  return (
    <div className="min-h-screen bg-slate-950 text-slate-100">
      {/* Top Bar */}
      <header className="sticky top-0 z-20 border-b border-slate-800 bg-slate-900/95 backdrop-blur px-4 py-3">
        <div className="max-w-6xl mx-auto flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-2.5 min-w-0">
            <span className="w-8 h-8 rounded-lg bg-sky-600/20 border border-sky-500/40 flex items-center justify-center text-sky-400 shrink-0">
              <Wifi className="w-4 h-4" />
            </span>
            <div className="min-w-0">
              <h1 className="text-sm sm:text-base font-bold leading-tight truncate">
                NextGan WiFi — ভাউচার ডিজাইন টেস্টার (Draft)
              </h1>
              <p className="text-[11px] text-slate-400 truncate">
                220px স্ট্যান্ডার্ড সাইজ • পছন্দ হলে মূল টেম্পলেটে বসানো যাবে
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={resetDefaults}
              className="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-700 bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-200 transition"
            >
              <RotateCcw className="w-3.5 h-3.5" />
              রিসেট
            </button>
            <button
              type="button"
              onClick={() => window.print()}
              className="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-700 bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-200 transition"
            >
              <Printer className="w-3.5 h-3.5" />
              প্রিন্ট টেস্ট
            </button>
            <button
              type="button"
              onClick={handleCopy}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-xs font-bold text-white transition"
            >
              {copied ? <Check className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />}
              {copied ? 'কপি হয়েছে!' : 'PHP কোড কপি'}
            </button>
          </div>
        </div>
      </header>

      <main className="max-w-6xl mx-auto p-4 grid grid-cols-1 lg:grid-cols-12 gap-4">
        {/* Controls Sidebar */}
        <section className="lg:col-span-4 space-y-4 print:hidden">
          {/* YES / NO Box */}
          <div className="rounded-xl border border-slate-800 bg-slate-900 p-3.5">
            <div className="flex items-center gap-2 mb-2 pb-2 border-b border-slate-800">
              <Sliders className="w-4 h-4 text-sky-400" />
              <h2 className="text-xs font-bold uppercase tracking-wider text-slate-200">
                কোড সেটিংস বক্স (YES / NO)
              </h2>
            </div>
            <ToggleRow label="Hotspot Name (রাউটারের নাম)" value={showHotspot} onChange={setShowHotspot} />
            <ToggleRow label="Price (প্যাকেজ মূল্য ও কারেন্সি)" value={showPrice} onChange={setShowPrice} />
            <ToggleRow label="Serial Number (#1, #2...)" value={showSerial} onChange={setShowSerial} />
            <ToggleRow label="DNS Login (login.net)" value={showDns} onChange={setShowDns} />
            <ToggleRow label="Help Name & Number" value={showHelp} onChange={setShowHelp} />
            <ToggleRow label="Profile Name (অপশনাল)" value={showProfile} onChange={setShowProfile} />
            <ToggleRow label="Usage Hint (ছোট নির্দেশিকা)" value={showHint} onChange={setShowHint} />
            <div className="flex items-center justify-between gap-2 pt-2 mt-1 border-t border-slate-800">
              <span className="text-xs font-medium text-slate-200">QR Code</span>
              <button
                type="button"
                onClick={() => setShowQr((v) => !v)}
                className={`px-3 py-1 rounded-md text-[11px] font-bold transition ${
                  showQr ? 'bg-sky-600 text-white' : 'bg-slate-800 text-slate-400 border border-slate-700'
                }`}
              >
                {showQr ? 'ON' : 'OFF'}
              </button>
            </div>
            <div className="flex items-center justify-between gap-2 pt-2">
              <span className="text-xs font-medium text-slate-200">Voucher Mode</span>
              <div className="inline-flex rounded-md border border-slate-700 overflow-hidden bg-slate-950">
                <button
                  type="button"
                  onClick={() => setUserMode('vc')}
                  className={`px-2.5 py-1 text-[11px] font-bold ${
                    userMode === 'vc' ? 'bg-sky-600 text-white' : 'text-slate-400'
                  }`}
                >
                  VC (1 Code)
                </button>
                <button
                  type="button"
                  onClick={() => setUserMode('up')}
                  className={`px-2.5 py-1 text-[11px] font-bold ${
                    userMode === 'up' ? 'bg-sky-600 text-white' : 'text-slate-400'
                  }`}
                >
                  UP (User+Pass)
                </button>
              </div>
            </div>
          </div>

          {/* Sample Data Inputs */}
          <div className="rounded-xl border border-slate-800 bg-slate-900 p-3.5 space-y-2.5">
            <h2 className="text-xs font-bold uppercase tracking-wider text-slate-200 pb-2 border-b border-slate-800">
              টেস্ট ডাটা পরিবর্তন করে দেখুন
            </h2>
            <div className="grid grid-cols-2 gap-2">
              <label className="col-span-2 block">
                <span className="text-[11px] text-slate-400 block mb-1">Hotspot Name (প্রতি রাউটারে অটো)</span>
                <input
                  value={hotspotName}
                  onChange={(e) => setHotspotName(e.target.value)}
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
              <label className="block">
                <span className="text-[11px] text-slate-400 block mb-1">DNS Name</span>
                <input
                  value={dnsName}
                  onChange={(e) => setDnsName(e.target.value)}
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
              <label className="block">
                <span className="text-[11px] text-slate-400 block mb-1">Currency (সার্ভার থেকে অটো)</span>
                <select
                  value={currency}
                  onChange={(e) => setCurrency(e.target.value)}
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                >
                  <option value="Tk">Tk</option>
                  <option value="BDT">BDT</option>
                  <option value="৳">৳</option>
                  <option value="Rp">Rp</option>
                  <option value="$">$</option>
                  <option value="SAR">SAR</option>
                </select>
              </label>
              <label className="block">
                <span className="text-[11px] text-slate-400 block mb-1">Price</span>
                <input
                  value={priceAmount}
                  onChange={(e) => setPriceAmount(e.target.value)}
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
              <label className="block">
                <span className="text-[11px] text-slate-400 block mb-1">Validity (যেমন: 1d, 7d, 30d)</span>
                <input
                  value={validity}
                  onChange={(e) => setValidity(e.target.value)}
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
              <label className="block">
                <span className="text-[11px] text-slate-400 block mb-1">Time Limit</span>
                <input
                  value={timeLimit}
                  onChange={(e) => setTimeLimit(e.target.value)}
                  placeholder="24h"
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
              <label className="block">
                <span className="text-[11px] text-slate-400 block mb-1">Data Limit (অটো শো করে)</span>
                <input
                  value={dataLimit}
                  onChange={(e) => setDataLimit(e.target.value)}
                  placeholder="খালি = Unlimited"
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
              <label className="block">
                <span className="text-[11px] text-slate-400 block mb-1">Help Name</span>
                <input
                  value={helpName}
                  onChange={(e) => setHelpName(e.target.value)}
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
              <label className="block">
                <span className="text-[11px] text-slate-400 block mb-1">Help Mobile</span>
                <input
                  value={helpPhone}
                  onChange={(e) => setHelpPhone(e.target.value)}
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
              <label className="col-span-2 block">
                <span className="text-[11px] text-slate-400 block mb-1">Profile Name (অপশনাল)</span>
                <input
                  value={profileName}
                  onChange={(e) => setProfileName(e.target.value)}
                  className="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:outline-none focus:border-sky-500"
                />
              </label>
            </div>
          </div>
        </section>

        {/* Preview & Code Area */}
        <section className="lg:col-span-8 flex flex-col gap-3">
          {/* Toolbar */}
          <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-800 bg-slate-900 px-3 py-2 print:hidden">
            <div className="inline-flex rounded-lg border border-slate-700 bg-slate-950 p-0.5">
              <button
                type="button"
                onClick={() => setTab('preview')}
                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition ${
                  tab === 'preview' ? 'bg-sky-600 text-white' : 'text-slate-400 hover:text-slate-200'
                }`}
              >
                <Eye className="w-3.5 h-3.5" />
                লাইভ কার্ড প্রিভিউ
              </button>
              <button
                type="button"
                onClick={() => setTab('code')}
                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition ${
                  tab === 'code' ? 'bg-sky-600 text-white' : 'text-slate-400 hover:text-slate-200'
                }`}
              >
                <Code2 className="w-3.5 h-3.5" />
                PHP টেম্পলেট কোড
              </button>
            </div>

            {tab === 'preview' && (
              <div className="flex items-center gap-2">
                <div className="inline-flex rounded-md border border-slate-700 bg-slate-950 overflow-hidden">
                  {([1, 4, 8] as const).map((n) => (
                    <button
                      key={n}
                      type="button"
                      onClick={() => setCardCount(n)}
                      className={`px-2.5 py-1 text-[11px] font-bold ${
                        cardCount === n ? 'bg-slate-700 text-white' : 'text-slate-400 hover:text-slate-200'
                      }`}
                    >
                      {n} কার্ড
                    </button>
                  ))}
                </div>
                <button
                  type="button"
                  onClick={() => setGrayscale((g) => !g)}
                  className={`px-2.5 py-1 rounded-md text-[11px] font-bold border transition ${
                    grayscale
                      ? 'bg-slate-100 text-slate-900 border-white'
                      : 'bg-slate-950 text-slate-300 border-slate-700 hover:border-slate-500'
                  }`}
                >
                  {grayscale ? 'B&W প্রিন্ট: ON' : 'B&W প্রিন্ট'}
                </button>
              </div>
            )}
          </div>

          {tab === 'preview' ? (
            <div className="flex-1 rounded-xl border border-slate-800 bg-slate-200 p-5 sm:p-7 flex flex-wrap items-start justify-center gap-3 min-h-[380px] print:border-0 print:bg-white print:p-0">
              {SAMPLE_CODES.slice(0, cardCount).map((item, idx) => (
                <VoucherCard
                  key={idx}
                  serial={idx + 1}
                  username={item.u}
                  password={item.p}
                  userMode={userMode}
                  showHotspot={showHotspot}
                  showPrice={showPrice}
                  showSerial={showSerial}
                  showHelp={showHelp}
                  showDns={showDns}
                  showProfile={showProfile}
                  showHint={showHint}
                  showQr={showQr}
                  hotspotName={hotspotName}
                  dnsName={dnsName}
                  currency={currency}
                  priceAmount={priceAmount}
                  validity={validity}
                  timeLimit={timeLimit}
                  dataLimit={dataLimit}
                  profileName={profileName}
                  helpName={helpName}
                  helpPhone={helpPhone}
                  grayscale={grayscale}
                />
              ))}
            </div>
          ) : (
            <div className="rounded-xl border border-slate-800 bg-slate-900 overflow-hidden">
              <div className="flex items-center justify-between px-3.5 py-2 border-b border-slate-800 bg-slate-950/60">
                <span className="text-[11px] font-mono text-slate-400">
                  voucher/nextgan-card-draft.php
                </span>
                <button
                  type="button"
                  onClick={handleCopy}
                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-sky-600 hover:bg-sky-500 text-[11px] font-bold text-white"
                >
                  {copied ? <Check className="w-3 h-3" /> : <Copy className="w-3 h-3" />}
                  {copied ? 'Copied' : 'Copy Code'}
                </button>
              </div>
              <pre className="p-3.5 text-[11px] leading-relaxed font-mono text-slate-200 overflow-auto max-h-[520px]">
                {phpCode}
              </pre>
            </div>
          )}

          {/* Compact Smart Note */}
          <div className="rounded-xl border border-slate-800 bg-slate-900/70 px-4 py-3 text-xs text-slate-300 leading-relaxed print:hidden">
            <strong className="text-sky-400">পরামর্শ / সুবিধা:</strong> ডাটা লিমিট (GB/MB) দেওয়া থাকলে কার্ডে <code className="px-1.5 py-0.5 rounded bg-slate-800 text-slate-100">Data: 2 GB</code> ব্যাজ অটোমেটিক দেখাবে আর Unlimited হলে হাইড থাকবে।
            বর্তমান ডিফল্ট টেম্পলেটটি এখনো পরিবর্তন করা হয়নি—ডিজাইনটি পছন্দ হলে বললেই আমি স্থায়ীভাবে মূল টেম্পলেটে বসিয়ে দেবো।
          </div>
        </section>
      </main>
    </div>
  );
}
