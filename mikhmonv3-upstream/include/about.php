<?php
/*
 *  NextGan WiFi Solution
 *  Hotspot, PPPoE, VPN, Radio Link & Multi-Reseller Management System for MikroTik RouterOS (v6 & v7)
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
  @session_start();
}
// hide all error
error_reporting(0);
if (!isset($_SESSION["mikhmon"])) {
  header("Location:../admin.php?id=login");
  exit;
}

$isBn = (isset($langid) && $langid === 'bn') || (isset($_SESSION['lang']) && $_SESSION['lang'] === 'bn');
$appVer = isset($_SESSION['v']) && trim((string)$_SESSION['v']) !== '' ? ltrim(trim((string)$_SESSION['v']), 'vV') : '3.20';
$aboutTitle = isset($_about) && $_about !== '' ? $_about : ($isBn ? 'সফটওয়্যার সম্পর্কে' : 'About');
$aboutSubtitle = isset($_about_subtitle) && $_about_subtitle !== ''
  ? $_about_subtitle
  : ($isBn ? 'অ্যাডভান্সড মাইক্রোটিক হটস্পট, ভাউচার, PPPoE, VPN ও মাল্টি-রিসেলার ম্যানেজমেন্ট সিস্টেম' : 'Advanced MikroTik Hotspot, Voucher, PPPoE, VPN & Multi-Reseller Management System');
$aboutDesc = isset($_about_desc) && $_about_desc !== ''
  ? $_about_desc
  : '<b>NextGan WiFi Solution</b> is a modern and complete MikroTik Hotspot and WiFi Voucher Management Software designed for WiFi hotspot operators and ISP entrepreneurs.';
$aboutThanks = isset($_about_thanks) && $_about_thanks !== ''
  ? $_about_thanks
  : 'Thank you for using <b>NextGan WiFi Solution</b>. Wishing continued success for your hotspot business.';
$aboutFeatTitle = isset($_about_feat_title) && $_about_feat_title !== ''
  ? $_about_feat_title
  : ($isBn ? 'NextGan WiFi Solution — প্রধান বৈশিষ্ট্য ও সুবিধাসমূহ' : 'NextGan WiFi Solution — Key Features & Capabilities');
?>

<style>
.ngw-about-wrap {
  --ab-surface: #2f353a;
  --ab-surface-2: rgba(255, 255, 255, 0.045);
  --ab-border: rgba(255, 255, 255, 0.14);
  --ab-text: #f0f3f5;
  --ab-muted: #c2ccd6;
  --ab-accent: #20a8d8;
  --ab-green: #4dbd74;
  --ab-purple: #a78bfa;
  --ab-amber: #fbbf24;
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  color: var(--ab-text);
}
body[data-ngw-theme="light"] .ngw-about-wrap,
body[data-ngw-theme="blue"] .ngw-about-wrap,
body[data-ngw-theme="green"] .ngw-about-wrap,
body[data-ngw-theme="pink"] .ngw-about-wrap {
  --ab-surface: #ffffff;
  --ab-surface-2: #f4f6f9;
  --ab-border: #d8dee4;
  --ab-text: #1f2328;
  --ab-muted: #4b5563;
  --ab-accent: #0284c7;
  --ab-green: #15803d;
  --ab-purple: #6d28d9;
  --ab-amber: #b45309;
}
.ngw-about-hero {
  display: flex;
  align-items: center;
  gap: 15px;
  margin-bottom: 15px;
  flex-wrap: wrap;
}
.ngw-about-logo {
  width: 76px;
  height: 76px;
  border-radius: 16px;
  object-fit: contain;
  background: #ffffff;
  padding: 5px;
  border: 2px solid var(--ab-accent);
  box-sizing: border-box;
  flex-shrink: 0;
}
.ngw-about-hero-meta {
  flex: 1 1 240px;
  min-width: 0;
}
.ngw-about-title {
  margin: 0 0 5px 0;
  font-size: 20px;
  font-weight: 800;
  color: var(--ab-text);
  line-height: 1.25;
}
.ngw-about-subtitle {
  display: block;
  font-size: 13px;
  color: var(--ab-muted);
  line-height: 1.45;
}
.ngw-about-desc,
.ngw-about-thanks {
  margin: 0 0 12px 0;
  font-size: 13.5px;
  line-height: 1.6;
  color: var(--ab-text);
}
.ngw-about-meta-list {
  margin: 0 0 14px 0;
  padding-left: 20px;
  font-size: 13px;
  line-height: 1.75;
  color: var(--ab-text);
}
.ngw-about-meta-list li {
  margin-bottom: 2px;
}
.ngw-about-meta-list b {
  color: var(--ab-text);
}
.ngw-about-meta-list span {
  color: var(--ab-muted);
}
.ngw-about-copy {
  margin-top: 10px;
  padding-top: 10px;
  border-top: 1px solid var(--ab-border);
  font-size: 12.5px;
  color: var(--ab-muted);
}
.ngw-about-cols {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}
.ngw-about-group {
  background: var(--ab-surface-2);
  border: 1px solid var(--ab-border);
  border-radius: 10px;
  padding: 14px 16px;
  min-width: 0;
}
.ngw-about-group-title {
  margin: 0 0 10px 0;
  font-size: 14.5px;
  font-weight: 700;
  color: var(--ab-text);
  display: flex;
  align-items: center;
  gap: 8px;
  line-height: 1.35;
}
.ngw-about-group-title i.is-green  { color: var(--ab-green); }
.ngw-about-group-title i.is-blue   { color: var(--ab-accent); }
.ngw-about-group-title i.is-amber  { color: var(--ab-amber); }
.ngw-about-group-title i.is-purple { color: var(--ab-purple); }
.ngw-about-list {
  margin: 0;
  padding-left: 18px;
  font-size: 13px;
  line-height: 1.65;
  color: var(--ab-muted);
}
.ngw-about-list li {
  margin-bottom: 7px;
}
.ngw-about-list li:last-child {
  margin-bottom: 0;
}
.ngw-about-list b {
  color: var(--ab-text);
}

@media screen and (max-width: 900px) {
  .ngw-about-cols {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
  }
}
@media screen and (max-width: 520px) {
  .ngw-about-logo {
    width: 60px;
    height: 60px;
    border-radius: 14px;
  }
  .ngw-about-title {
    font-size: 17px;
  }
  .ngw-about-group {
    padding: 12px 13px;
  }
}
</style>

<div class="ngw-about-wrap">
  <div class="row">
    <div class="col-12">
      <div class="card">
        <div class="card-header">
          <h3 style="margin:0; font-size:15px;"><i class="fa fa-info-circle"></i> <?= htmlspecialchars($aboutTitle, ENT_QUOTES, 'UTF-8'); ?> NextGan WiFi Solution</h3>
        </div>
        <div class="card-body">
          <div class="ngw-about-hero">
            <img class="ngw-about-logo" src="./img/favicon.png?v=20261125d" alt="NextGan WiFi Solution" />
            <div class="ngw-about-hero-meta">
              <h3 class="ngw-about-title">NextGan WiFi Solution</h3>
              <span class="ngw-about-subtitle"><?= htmlspecialchars($aboutSubtitle, ENT_QUOTES, 'UTF-8'); ?> (V<?= htmlspecialchars($appVer, ENT_QUOTES, 'UTF-8'); ?>)</span>
            </div>
          </div>

          <p class="ngw-about-desc"><?= $aboutDesc; ?></p>

          <ul class="ngw-about-meta-list">
            <li><b><?= $isBn ? 'সফটওয়্যারের নাম :' : 'Software Name :'; ?></b> <span>NextGan WiFi Solution</span></li>
            <li><b><?= $isBn ? 'সংস্করণ :' : 'Edition :'; ?></b> <span><?= $isBn ? 'এন্টারপ্রাইজ হটস্পট, PPPoE, VPN ও রিসেলার এডিশন' : 'Enterprise Hotspot, PPPoE, VPN & Reseller Edition'; ?> (V<?= htmlspecialchars($appVer, ENT_QUOTES, 'UTF-8'); ?>)</span></li>
            <li><b><?= $isBn ? 'RouterOS সামঞ্জস্যতা :' : 'RouterOS Compatibility :'; ?></b> <span><?= $isBn ? 'MikroTik RouterOS v6.x ও v7.x ডুয়াল-স্ট্যাক সাপোর্ট' : 'MikroTik RouterOS v6.x & v7.x Dual-Stack Support'; ?></span></li>
            <li><b><?= $isBn ? 'কোর ইঞ্জিন :' : 'Core Engine :'; ?></b> <span><?= $isBn ? 'RouterOS API, SNMP টেলিমেট্রি ও স্বয়ংক্রিয় মেয়াদ এবং সেলস রিপোর্ট' : 'RouterOS API, SNMP Telemetry with Universal Expiration & Sales Reporting'; ?></span></li>
            <li><b><?= $isBn ? 'ইন্টারফেস ও থিম :' : 'Interface & Themes :'; ?></b> <span><?= $isBn ? '৪টি অ্যাডাপটিভ UI (Classic, Modern, Nova Command, Crystal Glass) · ডার্ক/লাইট · মোবাইল/ট্যাবলেট/ডেস্কটপ' : '4 Adaptive UIs (Classic, Modern, Nova Command, Crystal Glass) · Dark/Light · Mobile/Tablet/Desktop'; ?></span></li>
            <li><b><?= $isBn ? 'নিরাপত্তা ও অ্যাক্সেস :' : 'Security & Access :'; ?></b> <span><?= $isBn ? 'রোল-ভিত্তিক RBAC, সুপার অ্যাডমিন / অ্যাডমিন / রিসেলার আইসোলেশন ও CSRF সুরক্ষা' : 'Role-based RBAC, isolated Super Admin / Admin / Reseller workspaces & CSRF protection'; ?></span></li>
            <li><b><?= $isBn ? 'প্ল্যাটফর্ম :' : 'Platform :'; ?></b> <span><?= $isBn ? 'স্ট্যান্ডঅ্যালোন উইন্ডোজ সার্ভার, লিনাক্স VPS, ওয়েব হোস্টিং ও PWA সাপোর্ট' : 'Standalone Windows Server, Linux VPS, Web Hosting & Installable PWA Ready'; ?></span></li>
          </ul>

          <p class="ngw-about-thanks"><?= $aboutThanks; ?></p>

          <div class="ngw-about-copy">
            <i>Copyright &copy; <?= date('Y'); ?> <b>NextGan WiFi Solution</b>. All Rights Reserved.</i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-12">
      <div class="card">
        <div class="card-header">
          <h3 style="margin:0; font-size:15px;"><i class="fa fa-star"></i> <?= htmlspecialchars($aboutFeatTitle, ENT_QUOTES, 'UTF-8'); ?></h3>
        </div>
        <div class="card-body">
          <div class="ngw-about-cols">
            <!-- Group 1: Original Hotspot & RouterOS Management -->
            <div class="ngw-about-group">
              <h4 class="ngw-about-group-title"><i class="fa fa-check-circle is-green"></i> <?= $isBn ? 'হটস্পট ও RouterOS ম্যানেজমেন্ট' : 'Hotspot & RouterOS Management'; ?></h4>
              <ul class="ngw-about-list">
                <li><b><?= $isBn ? 'RouterOS v6 ও v7 ইউনিভার্সাল সাপোর্ট:' : 'RouterOS v6 & v7 Universal Support:'; ?></b> <?= htmlspecialchars(isset($_about_f1) ? $_about_f1 : 'Automatically detects RouterOS v6 and v7 to manage user expiration and sales report scripts.', ENT_QUOTES, 'UTF-8'); ?></li>
                <li><b><?= $isBn ? 'দ্রুত ভাউচার তৈরি ও প্রিন্ট:' : 'Fast Voucher Generation & Print:'; ?></b> <?= htmlspecialchars(isset($_about_f2) ? $_about_f2 : 'Generate hundreds of hotspot vouchers in one click with QR Code, Custom, and Thermal (Small) printing.', ENT_QUOTES, 'UTF-8'); ?></li>
                <li><b><?= $isBn ? 'রিয়েল-টাইম ট্রাফিক ও অ্যাক্টিভ মনিটর:' : 'Real-Time Traffic & Active Monitor:'; ?></b> <?= htmlspecialchars(isset($_about_f3) ? $_about_f3 : 'Live interface traffic graphs, active user monitoring, hosts, and IP binding control.', ENT_QUOTES, 'UTF-8'); ?></li>
                <li><b><?= $isBn ? 'স্বয়ংক্রিয় বিক্রয় রিপোর্ট:' : 'Automated Selling Report:'; ?></b> <?= htmlspecialchars(isset($_about_f4) ? $_about_f4 : 'Complete daily and monthly voucher sales accounting with CSV report export.', ENT_QUOTES, 'UTF-8'); ?></li>
              </ul>
            </div>

            <!-- Group 2: Original Multi-Reseller & Security -->
            <div class="ngw-about-group">
              <h4 class="ngw-about-group-title"><i class="fa fa-shield is-blue"></i> <?= $isBn ? 'অ্যাডভান্সড মাল্টি-রিসেলার ও নিরাপত্তা' : 'Advanced Multi-Reseller & Security'; ?></h4>
              <ul class="ngw-about-list">
                <li><b><?= $isBn ? 'গ্র্যানুলার রিসেলার পারমিশন সিস্টেম:' : 'Granular Reseller Permission System:'; ?></b> <?= htmlspecialchars(isset($_about_f5) ? $_about_f5 : 'Assign dedicated permission groups or custom granular permissions for each reseller.', ENT_QUOTES, 'UTF-8'); ?></li>
                <li><b><?= $isBn ? 'স্মার্ট UI অটো-হাইডিং:' : 'Smart UI Auto-Hiding:'; ?></b> <?= htmlspecialchars(isset($_about_f6) ? $_about_f6 : 'Sidebar menus, dashboard cards, and action buttons automatically hide unauthorized options.', ENT_QUOTES, 'UTF-8'); ?></li>
                <li><b><?= $isBn ? 'রিসেলার কাস্টম ভাউচার ও লোগো:' : 'Reseller Custom Voucher & Logo:'; ?></b> <?= htmlspecialchars(isset($_about_f7) ? $_about_f7 : 'Assign custom voucher templates and custom logos for each reseller account.', ENT_QUOTES, 'UTF-8'); ?></li>
                <li><b><?= $isBn ? '১-ক্লিক স্ট্যান্ডঅ্যালোন সার্ভার প্যাকেজ:' : '1-Click Standalone Server Package:'; ?></b> <?= htmlspecialchars(isset($_about_f8) ? $_about_f8 : 'Download and run the ready-made portable Windows Server ZIP directly from the admin panel.', ENT_QUOTES, 'UTF-8'); ?></li>
              </ul>
            </div>

            <!-- Group 3: PPPoE, VPN Hub & Radio Link Automation -->
            <div class="ngw-about-group">
              <h4 class="ngw-about-group-title"><i class="fa fa-sitemap is-amber"></i> <?= $isBn ? 'PPPoE, VPN হাব ও রেডিও লিংক অটোমেশন' : 'PPPoE, VPN Hub & Radio Link Automation'; ?></h4>
              <ul class="ngw-about-list">
                <li><b><?= $isBn ? 'PPPoE ও DHCP লাইফসাইকেল:' : 'PPPoE & DHCP Lifecycle:'; ?></b> <?= $isBn ? 'লাইভ সেশন মনিটরিং, গ্রাহকের মেয়াদ ট্র্যাকিং, প্রোফাইল ও হিস্ট্রি সিঙ্ক করে সম্পূর্ণ ISP পরিচালনা।' : 'Complete ISP control with live sessions, expiry lifecycle tracking, profile management & history sync.'; ?></li>
                <li><b><?= $isBn ? 'VPN হাব ও গ্রুপিং DST-NAT:' : 'VPN Hub & Grouped DST-NAT:'; ?></b> <?= $isBn ? 'সিরিয়ালভিত্তিক স্ট্যাটিক IP, SSTP/L2TP ইউজার ম্যানেজমেন্ট, পোর্ট ফরওয়ার্ড গ্রুপিং এবং এক-লাইনের ক্লিন SSTP ক্লায়েন্ট স্ক্রিপ্ট।' : 'Numerically aligned static IPs, SSTP/L2TP user control, grouped port-forwarding & clean single-line SSTP client script generation.'; ?></li>
                <li><b><?= $isBn ? 'ভয়েস কল রাউটিং স্ক্রিপ্ট (WhatsApp/imo/Messenger):' : 'Voice-Call Routing Scripts (WhatsApp/imo/Messenger):'; ?></b> <?= $isBn ? 'Voice-Call ইন্টারফেস টার্গেট করে RouterOS v7 ও v6-এর জন্য আলাদা রাউটিং টেবিল, TCP/UDP ম্যাঙ্গেল ও গেটওয়ে রাউট জেনারেটর।' : 'Dedicated Voice-Call interface targeting with separate RouterOS v7 & v6 routing tables, TCP/UDP mangle rules & gateway routes.'; ?></li>
                <li><b><?= $isBn ? 'রেডিও লিংক ও নেটওয়ার্ক মনিটর:' : 'Radio Link & Network Monitor:'; ?></b> <?= $isBn ? 'Ubiquiti/AP ডিভাইসের API ও SNMP টেলিমেট্রি, সিগন্যাল কোয়ালিটি মনিটরিং এবং বিল্ট-ইন স্ক্রিপ্ট ম্যানেজার।' : 'Ubiquiti/AP monitoring with API & SNMP telemetry, link quality health tracking & built-in script manager.'; ?></li>
              </ul>
            </div>

            <!-- Group 4: Workspace, Template Studio & System Reliability -->
            <div class="ngw-about-group">
              <h4 class="ngw-about-group-title"><i class="fa fa-sliders is-purple"></i> <?= $isBn ? 'টেমপ্লেট স্টুডিও, ৪টি UI ও সিস্টেম টুলস' : 'Template Studio, 4 UIs & System Tools'; ?></h4>
              <ul class="ngw-about-list">
                <li><b><?= $isBn ? 'উন্নত টেমপ্লেট ও লোগো স্টুডিও:' : 'Enhanced Template & Logo Studio:'; ?></b> <?= $isBn ? 'কম্প্যাক্ট এডিটর টুলবার, ডিফল্ট/থার্মাল/স্মল সুইচার, লাইভ লোগো প্রিভিউ এবং নতুন লোগো আপলোড হলে পুরনো লোগো অটো-ক্লিন সুবিধা।' : 'Compact editor toolbar, Default/Thermal/Small switcher, live logo preview & automatic backend cleanup of replaced logos.'; ?></li>
                <li><b><?= $isBn ? 'মাল্টি-অ্যাডমিন ও রিসেলার আইসোলেশন:' : 'Multi-Admin & Reseller Isolation:'; ?></b> <?= $isBn ? 'সুপার অ্যাডমিন, সাধারণ অ্যাডমিন ও রিসেলারদের জন্য আলাদা টেমপ্লেট, লোগো, রাউটার অ্যাক্সেস এবং ক্লিন প্রাইভেট এডিটর ভিউ।' : 'Strict separate template, logo, and router boundaries for Super Admin, Admin & Reseller accounts with clean role-specific UI.'; ?></li>
                <li><b><?= $isBn ? '৪টি আধুনিক রেসপন্সিভ UI:' : '4 Modern Responsive UIs:'; ?></b> <?= $isBn ? 'Classic, Modern Studio, Nova Command ও Crystal Glass—প্রতিটি UI ডার্ক ও লাইট থিমসহ মোবাইল, ট্যাবলেট ও ডেস্কটপে সম্পূর্ণ অপ্টিমাইজড।' : 'Classic, Modern Studio, Nova Command & Crystal Glass—all tuned for crisp dark/light contrast on mobile, tablet & desktop.'; ?></li>
                <li><b><?= $isBn ? 'ব্যাকআপ, আপডেটার ও PWA অ্যাপ:' : 'Backup, Safe Updater & PWA App:'; ?></b> <?= $isBn ? 'স্বয়ংক্রিয় ব্যাকআপ ও রিস্টোর, নিরাপদ সিস্টেম আপডেটার, বাংলা/ইংরেজি ভাষা এবং ইনস্টলযোগ্য ওয়েব অ্যাপ (PWA) সুবিধা।' : 'Config backup & recovery, safe updater, bilingual Bangla/English interface & installable mobile/desktop PWA support.'; ?></li>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
