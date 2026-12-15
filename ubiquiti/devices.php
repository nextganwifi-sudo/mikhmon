<?php
/*
 * NextGan WiFi Solution — Advanced Radio Link & Access Point Monitoring UI
 * Theme-aware across all 4 UIs (Classic, Modern Studio, Nova Command, Crystal Glass OS)
 * and all 5 color themes (Dark, Light, Blue, Green, Pink).
 *
 * Strictly On-Demand: Zero setInterval/background polling loops; zero separate router login;
 * zero SNMP community exposure in DOM/JS/console.
 */

if (!isset($_SESSION['mikhmon'])) {
    header("Location:../admin.php?id=login");
    exit;
}

$ubntSession = isset($session) ? (string)$session : '';
$ubntRouterLabel = (!empty($hotspotname) ? (string)$hotspotname : $ubntSession);
$ubntCsrf = function_exists('ngwCsrfToken') ? ngwCsrfToken('ngw_ubiquiti_csrf') : '';
$ubntCanManage = function_exists('isMikhmonAdminStore') && isMikhmonAdminStore()
    ? true
    : (function_exists('hasResellerPermission') ? hasResellerPermission('manage_ubiquiti_devices') : false);
$ubntCanScript = function_exists('isMikhmonAdminStore') && isMikhmonAdminStore()
    ? true
    : (function_exists('hasResellerPermission') ? (hasResellerPermission('manage_radio_link_script') || hasResellerPermission('manage_ubiquiti_devices')) : false);
$ubntIsBn = (isset($langid) && $langid === 'bn');
$ubntInitialRouterConnected = !isset($isRouterConnected) || (bool)$isRouterConnected;
$ubntInitialRouterError = (!$ubntInitialRouterConnected && !empty($connErrReason)) ? (string)$connErrReason : '';
?>

<style>
/* Radio Link & AP Monitoring — Theme-Aware Scoped Styles */
.ngw-ubnt-wrap {
  --ubnt-bg: rgba(15, 23, 42, 0.72);
  --ubnt-surface: rgba(15, 23, 42, 0.86);
  --ubnt-surface-2: rgba(30, 41, 59, 0.62);
  --ubnt-border: rgba(148, 163, 184, 0.18);
  --ubnt-border-strong: rgba(56, 189, 248, 0.40);
  --ubnt-text: #f1f5f9;
  --ubnt-muted: #94a3b8;
  --ubnt-accent: #0ea5e9;
  --ubnt-accent-2: #2563eb;
  --ubnt-green: #22c55e;
  --ubnt-green-bg: rgba(34, 197, 94, 0.14);
  --ubnt-green-bd: rgba(34, 197, 94, 0.38);
  --ubnt-red: #ef4444;
  --ubnt-red-bg: rgba(239, 68, 68, 0.15);
  --ubnt-red-bd: rgba(239, 68, 68, 0.40);
  --ubnt-amber: #f59e0b;
  --ubnt-amber-bg: rgba(245, 158, 11, 0.15);
  --ubnt-amber-bd: rgba(245, 158, 11, 0.40);
  --ubnt-purple: #a855f7;
  --ubnt-purple-bg: rgba(168, 85, 247, 0.15);
  --ubnt-purple-bd: rgba(168, 85, 247, 0.38);
  --ubnt-teal: #14b8a6;
  --ubnt-teal-bg: rgba(20, 184, 166, 0.14);
  --ubnt-teal-bd: rgba(20, 184, 166, 0.36);
  --ubnt-gray-bg: rgba(148, 163, 184, 0.14);
  --ubnt-gray-bd: rgba(148, 163, 184, 0.32);
  --ubnt-row-hover: rgba(14, 165, 233, 0.08);
  padding: 6px 4px 18px;
  max-width: 100%;
  box-sizing: border-box;
  color: var(--ubnt-text);
}

/* Classic UI (UI #1) — crisp flat surfaces across Dark, Light, Blue, Green, Pink */
body[data-ngw-ui="classic"] .ngw-ubnt-header,
body[data-ngw-ui="classic"] .ngw-ubnt-kpi,
body[data-ngw-ui="classic"] .ngw-ubnt-panel {
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
}
body[data-ngw-ui="classic"][data-ngw-theme="blue"] .ngw-ubnt-wrap {
  --ubnt-surface: #0b2447;
  --ubnt-surface-2: #12315c;
  --ubnt-border: rgba(96, 165, 250, 0.28);
  --ubnt-accent: #38bdf8;
}
body[data-ngw-ui="classic"][data-ngw-theme="green"] .ngw-ubnt-wrap {
  --ubnt-surface: #0c2c24;
  --ubnt-surface-2: #133c32;
  --ubnt-border: rgba(52, 211, 153, 0.28);
  --ubnt-accent: #10b981;
}
body[data-ngw-ui="classic"][data-ngw-theme="pink"] .ngw-ubnt-wrap {
  --ubnt-surface: #2d132c;
  --ubnt-surface-2: #3b1939;
  --ubnt-border: rgba(244, 114, 182, 0.28);
  --ubnt-accent: #ec4899;
}

/* Light theme adaptation across all 4 UIs */
body[data-ngw-theme="light"] .ngw-ubnt-wrap,
body.light .ngw-ubnt-wrap,
html[data-theme="light"] .ngw-ubnt-wrap {
  --ubnt-bg: rgba(255, 255, 255, 0.94);
  --ubnt-surface: #ffffff;
  --ubnt-surface-2: #f8fafc;
  --ubnt-border: rgba(15, 23, 42, 0.12);
  --ubnt-border-strong: rgba(14, 165, 233, 0.42);
  --ubnt-text: #0f172a;
  --ubnt-muted: #64748b;
  --ubnt-row-hover: rgba(14, 165, 233, 0.06);
}

/* Color-theme subtle accents */
body[data-ngw-theme="blue"] .ngw-ubnt-wrap {
  --ubnt-accent: #38bdf8;
  --ubnt-border-strong: rgba(56, 189, 248, 0.48);
}
body[data-ngw-theme="green"] .ngw-ubnt-wrap {
  --ubnt-accent: #10b981;
  --ubnt-border-strong: rgba(16, 185, 129, 0.46);
}
body[data-ngw-theme="pink"] .ngw-ubnt-wrap {
  --ubnt-accent: #ec4899;
  --ubnt-border-strong: rgba(236, 72, 153, 0.46);
}

/* Modern Studio (UI #2) — inherits --ngw-* tokens across all 5 themes */
body[data-ngw-ui="modern"] .ngw-ubnt-wrap {
  --ubnt-surface: var(--ngw-card-bg, rgba(15, 23, 42, 0.88));
  --ubnt-surface-2: var(--ngw-surface-2, rgba(30, 41, 59, 0.68));
  --ubnt-border: var(--ngw-border, rgba(148, 163, 184, 0.18));
  --ubnt-border-strong: var(--ngw-border-strong, rgba(56, 189, 248, 0.4));
  --ubnt-text: var(--ngw-text, #f1f5f9);
  --ubnt-muted: var(--ngw-text-muted, #94a3b8);
  --ubnt-accent: var(--ngw-accent, #0ea5e9);
  --ubnt-row-hover: var(--ngw-surface-hover, rgba(14, 165, 233, 0.08));
}
body[data-ngw-ui="modern"] .ngw-ubnt-header,
body[data-ngw-ui="modern"] .ngw-ubnt-kpi,
body[data-ngw-ui="modern"] .ngw-ubnt-panel {
  box-shadow: var(--ngw-card-shadow, 0 4px 16px rgba(0, 0, 0, 0.2));
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
}

/* Nova Command (UI #3: data-ngw-variant="compact") — editorial offset shadow + amber/terracotta accent */
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-header,
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-kpi,
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-panel {
  border-radius: 10px !important;
  box-shadow: var(--ngw-card-shadow, 4px 4px 0 rgba(0, 0, 0, 0.45)) !important;
}
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-title-icon {
  background: var(--ngw-accent-soft, rgba(245, 158, 11, 0.16));
  border-color: var(--ngw-border-strong, rgba(245, 158, 11, 0.38));
  color: var(--ngw-accent-text, #fbbf24);
}
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-btn-primary {
  background: var(--ngw-accent, #f59e0b) !important;
  border-color: var(--ngw-accent, #f59e0b) !important;
  color: var(--ngw-accent-contrast, #09090b) !important;
  box-shadow: 2px 2px 0 rgba(0, 0, 0, 0.32) !important;
}
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-btn-primary:hover {
  background: var(--ngw-accent-hover, #d97706) !important;
  color: var(--ngw-accent-contrast, #09090b) !important;
}
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-kpi.kpi-total.is-active {
  border-color: var(--ngw-accent, #f59e0b) !important;
  box-shadow: 0 0 0 2px var(--ngw-focus-ring, rgba(245, 158, 11, 0.28)), var(--ngw-card-shadow, 4px 4px 0 rgba(0, 0, 0, 0.45)) !important;
}
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-modal,
body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-ubnt-dropdown {
  background: var(--ngw-dropdown-bg, #16161b);
  color: var(--ngw-text, #fafaf9);
  border-color: var(--ngw-dropdown-border, rgba(245, 158, 11, 0.34));
  box-shadow: var(--ngw-dropdown-shadow, 6px 6px 0 rgba(0, 0, 0, 0.65));
}

/* Crystal Glass OS (UI #4: data-ngw-ui="aurora") — full multi-layered glassmorphism across all 5 themes */
body[data-ngw-ui="aurora"] .ngw-ubnt-wrap,
body.ngw-ui-aurora .ngw-ubnt-wrap {
  --ubnt-bg: var(--gl-surface, rgba(16, 25, 45, 0.56));
  --ubnt-surface: var(--gl-surface, rgba(16, 25, 45, 0.56));
  --ubnt-surface-2: var(--gl-surface-soft, rgba(255, 255, 255, 0.065));
  --ubnt-border: var(--gl-border, rgba(255, 255, 255, 0.16));
  --ubnt-border-strong: var(--gl-accent-border, rgba(125, 211, 252, 0.48));
  --ubnt-text: var(--gl-text, #f1f5f9);
  --ubnt-muted: var(--gl-text-muted, #94a3b8);
  --ubnt-accent: var(--gl-accent, #38bdf8);
  --ubnt-row-hover: var(--gl-table-hover, rgba(56, 189, 248, 0.12));
}
body[data-ngw-ui="aurora"] .ngw-ubnt-header,
body[data-ngw-ui="aurora"] .ngw-ubnt-kpi,
body[data-ngw-ui="aurora"] .ngw-ubnt-panel {
  border-radius: var(--gl-radius-lg, 16px) !important;
  box-shadow: inset 0 1px 0 var(--gl-specular-soft, rgba(255, 255, 255, 0.14)), var(--gl-shadow-sm, 0 10px 28px -10px rgba(0, 0, 0, 0.42));
  backdrop-filter: blur(var(--gl-blur, 20px)) saturate(165%);
  -webkit-backdrop-filter: blur(var(--gl-blur, 20px)) saturate(165%);
}
body[data-ngw-ui="aurora"] .ngw-ubnt-title-icon {
  background: var(--gl-accent-bg, rgba(56, 189, 248, 0.22));
  border-color: var(--gl-accent-border, rgba(125, 211, 252, 0.48));
  color: var(--gl-accent, #38bdf8);
}
body[data-ngw-ui="aurora"] .ngw-ubnt-btn-primary {
  background: linear-gradient(135deg, var(--gl-accent-strong, #0ea5e9), var(--gl-accent, #38bdf8)) !important;
  border-color: var(--gl-accent-border, rgba(125, 211, 252, 0.48)) !important;
  color: #ffffff !important;
}

/* Header */
.ngw-ubnt-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
  padding: 11px 15px;
  margin-bottom: 10px;
  border-radius: 12px;
  background: var(--ubnt-surface);
  border: 1px solid var(--ubnt-border);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
}

.ngw-ubnt-title-group {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.ngw-ubnt-title-icon {
  width: 34px;
  height: 34px;
  border-radius: 9px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, rgba(14, 165, 233, 0.24), rgba(37, 99, 235, 0.24));
  border: 1px solid var(--ubnt-border-strong);
  color: #38bdf8;
  font-size: 15px;
  flex-shrink: 0;
}

.ngw-ubnt-title-text h2 {
  margin: 0;
  font-size: 15.5px;
  font-weight: 700;
  line-height: 1.25;
  color: var(--ubnt-text);
}

.ngw-ubnt-title-sub {
  margin-top: 2px;
  font-size: 11.5px;
  color: var(--ubnt-muted);
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.ngw-ubnt-header-right {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.ngw-ubnt-last-upd {
  font-size: 11.5px;
  color: var(--ubnt-muted);
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

/* Shared Buttons */
.ngw-ubnt-btn {
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  gap: 6px;
  height: 32px;
  padding: 0 12px !important;
  border-radius: 8px !important;
  font-size: 12px !important;
  font-weight: 600 !important;
  line-height: 1 !important;
  white-space: nowrap;
  flex-shrink: 0;
  cursor: pointer;
  border: 1px solid var(--ubnt-border) !important;
  background: var(--ubnt-surface-2) !important;
  color: var(--ubnt-text) !important;
  box-shadow: none !important;
  transform: none !important;
  transition: background 0.16s ease, border-color 0.16s ease;
  text-decoration: none !important;
  box-sizing: border-box !important;
}

.ngw-ubnt-btn:hover:not(:disabled) {
  border-color: var(--ubnt-border-strong) !important;
  background: rgba(14, 165, 233, 0.14) !important;
  color: var(--ubnt-text) !important;
}

.ngw-ubnt-btn:disabled {
  opacity: 0.52;
  cursor: not-allowed;
}

.ngw-ubnt-btn-primary {
  background: linear-gradient(135deg, #0284c7, #2563eb) !important;
  border-color: rgba(56, 189, 248, 0.45) !important;
  color: #ffffff !important;
  box-shadow: 0 3px 12px rgba(14, 165, 233, 0.24) !important;
}
.ngw-ubnt-btn-primary:hover:not(:disabled) {
  background: linear-gradient(135deg, #0ea5e9, #1d4ed8) !important;
  color: #ffffff !important;
}

.ngw-ubnt-btn-teal {
  background: rgba(20, 184, 166, 0.16) !important;
  border-color: rgba(20, 184, 166, 0.42) !important;
  color: #5eead4 !important;
}
body[data-ngw-theme="light"] .ngw-ubnt-btn-teal,
body.light .ngw-ubnt-btn-teal {
  color: #0f766e !important;
  background: rgba(20, 184, 166, 0.12) !important;
}

.ngw-ubnt-btn-danger {
  background: rgba(239, 68, 68, 0.18) !important;
  border-color: rgba(239, 68, 68, 0.48) !important;
  color: #fca5a5 !important;
}
body[data-ngw-theme="light"] .ngw-ubnt-btn-danger,
body.light .ngw-ubnt-btn-danger {
  background: #dc2626 !important;
  border-color: #b91c1c !important;
  color: #ffffff !important;
}
.ngw-ubnt-btn-danger:hover:not(:disabled) {
  background: #dc2626 !important;
  color: #ffffff !important;
}

/* Router Connection Alert Banner */
.ngw-ubnt-banner {
  display: none;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
  padding: 10px 14px;
  margin-bottom: 10px;
  border-radius: 10px;
  background: var(--ubnt-red-bg);
  border: 1px solid var(--ubnt-red-bd);
  color: #fecaca;
  font-size: 12px;
}
body[data-ngw-theme="light"] .ngw-ubnt-banner,
body.light .ngw-ubnt-banner {
  color: #991b1b;
  background: #fef2f2;
  border-color: #fca5a5;
}
.ngw-ubnt-banner.is-visible { display: flex; }
.ngw-ubnt-banner-msg {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  flex: 1 1 240px;
}

/* 6 Clickable Summary Cards */
.ngw-ubnt-kpis {
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: 8px;
  margin-bottom: 10px;
}

.ngw-ubnt-kpi {
  width: 100%;
  display: flex !important;
  align-items: center !important;
  justify-content: space-between !important;
  gap: 8px;
  padding: 10px 12px !important;
  margin: 0 !important;
  border-radius: 11px !important;
  background: var(--ubnt-surface) !important;
  border: 1px solid var(--ubnt-border) !important;
  color: var(--ubnt-text) !important;
  text-align: left !important;
  cursor: pointer !important;
  box-sizing: border-box !important;
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  box-shadow: none !important;
  transform: none !important;
  transition: border-color 0.16s ease, background 0.16s ease, box-shadow 0.16s ease;
}
.ngw-ubnt-kpi:hover { border-color: var(--ubnt-border-strong) !important; }
.ngw-ubnt-kpi.is-active {
  border-color: var(--ubnt-accent) !important;
  box-shadow: 0 0 0 2px rgba(14, 165, 233, 0.24) !important;
}
.ngw-ubnt-kpi.kpi-online.is-active {
  border-color: var(--ubnt-green) !important;
  box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.24) !important;
}
.ngw-ubnt-kpi.kpi-offline.is-active {
  border-color: var(--ubnt-red) !important;
  box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.24) !important;
}
.ngw-ubnt-kpi.kpi-radio.is-active {
  border-color: var(--ubnt-purple) !important;
  box-shadow: 0 0 0 2px rgba(168, 85, 247, 0.24) !important;
}
.ngw-ubnt-kpi.kpi-ap.is-active {
  border-color: var(--ubnt-teal) !important;
  box-shadow: 0 0 0 2px rgba(20, 184, 166, 0.24) !important;
}

.ngw-ubnt-kpi-info { min-width: 0; }
.ngw-ubnt-kpi-label {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: var(--ubnt-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.ngw-ubnt-kpi-value {
  margin-top: 3px;
  font-size: 20px;
  font-weight: 800;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
  color: var(--ubnt-text);
}
.ngw-ubnt-kpi-icon {
  width: 30px;
  height: 30px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 13px;
  flex-shrink: 0;
}
.ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-value { color: #c084fc; }
.ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-icon { background: var(--ubnt-purple-bg); color: #c084fc; border: 1px solid var(--ubnt-purple-bd); }
.ngw-ubnt-kpi.kpi-online .ngw-ubnt-kpi-value { color: var(--ubnt-green); }
.ngw-ubnt-kpi.kpi-online .ngw-ubnt-kpi-icon { background: var(--ubnt-green-bg); color: var(--ubnt-green); border: 1px solid var(--ubnt-green-bd); }
.ngw-ubnt-kpi.kpi-offline .ngw-ubnt-kpi-value { color: var(--ubnt-red); }
.ngw-ubnt-kpi.kpi-offline .ngw-ubnt-kpi-icon { background: var(--ubnt-red-bg); color: var(--ubnt-red); border: 1px solid var(--ubnt-red-bd); }
.ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-value { color: #2dd4bf; }
.ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-icon { background: var(--ubnt-teal-bg); color: #2dd4bf; border: 1px solid var(--ubnt-teal-bd); }
body[data-ngw-theme="light"] .ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-value,
body[data-ngw-theme="light"] .ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-icon,
body.light .ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-value,
body.light .ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-icon { color: #7e22ce; }
body[data-ngw-theme="light"] .ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-value,
body[data-ngw-theme="light"] .ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-icon,
body.light .ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-value,
body.light .ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-icon { color: #0f766e; }

/* Main Panel & Toolbar */
.ngw-ubnt-panel {
  border-radius: 12px;
  background: var(--ubnt-surface);
  border: 1px solid var(--ubnt-border);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  overflow: hidden;
}

.ngw-ubnt-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 10px 12px;
  border-bottom: 1px solid var(--ubnt-border);
}

.ngw-ubnt-toolbar-left {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: 1 1 240px;
  min-width: 0;
}

.ngw-ubnt-toolbar-right {
  display: flex;
  align-items: center;
  gap: 7px;
  flex-wrap: wrap;
}

.ngw-ubnt-search-wrap {
  position: relative;
  flex: 0 1 280px;
  min-width: 0;
  width: 280px;
}

.ngw-ubnt-search-wrap i {
  position: absolute;
  left: 10px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--ubnt-muted);
  font-size: 12px;
  pointer-events: none;
}

.ngw-ubnt-search-wrap input {
  width: 100%;
  height: 32px !important;
  padding: 0 10px 0 29px !important;
  border-radius: 8px !important;
  border: 1px solid var(--ubnt-border) !important;
  background: var(--ubnt-surface-2) !important;
  color: var(--ubnt-text) !important;
  font-size: 12px !important;
  box-sizing: border-box !important;
  margin: 0 !important;
}
.ngw-ubnt-search-wrap input:focus { border-color: var(--ubnt-accent) !important; outline: none !important; }

.ngw-ubnt-filter-reset {
  display: none;
  font-size: 11px;
  color: #38bdf8;
  background: none;
  border: none;
  cursor: pointer;
  padding: 3px 6px;
  font-weight: 600;
}
.ngw-ubnt-filter-reset.is-visible { display: inline-flex; align-items: center; gap: 4px; }

/* Desktop Table */
.ngw-ubnt-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.ngw-ubnt-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.ngw-ubnt-table th {
  text-align: left;
  padding: 10px 13px;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--ubnt-muted);
  background: var(--ubnt-surface-2);
  border-bottom: 1px solid var(--ubnt-border);
  white-space: nowrap;
}
.ngw-ubnt-table td {
  padding: 10px 13px;
  border-bottom: 1px solid var(--ubnt-border);
  vertical-align: middle;
  color: var(--ubnt-text);
}
.ngw-ubnt-table tbody tr:last-child td { border-bottom: none; }
.ngw-ubnt-table tbody tr:hover { background: var(--ubnt-row-hover); }

.ngw-ubnt-dev-title-row { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
.ngw-ubnt-dev-name { font-weight: 700; color: var(--ubnt-text); line-height: 1.3; }
.ngw-ubnt-type-txt {
  font-size: 11px;
  font-weight: 600;
  color: var(--ubnt-muted);
}
.ngw-ubnt-dev-desc {
  margin-top: 2px;
  font-size: 11.5px;
  color: var(--ubnt-muted);
  max-width: 260px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.ngw-ubnt-err-inline {
  margin-top: 2px;
  font-size: 11px;
  color: #fbbf24;
  max-width: 260px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ngw-ubnt-mono {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
  font-variant-numeric: tabular-nums;
  font-size: 12.5px;
}

.ngw-ubnt-status-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 9px;
  border-radius: 7px;
  font-size: 11.5px;
  font-weight: 700;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}
.ngw-ubnt-status-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
.ngw-ubnt-status-badge.st-online { background: var(--ubnt-green-bg); border: 1px solid var(--ubnt-green-bd); color: #4ade80; }
.ngw-ubnt-status-badge.st-online .ngw-ubnt-status-dot { background: var(--ubnt-green); }
.ngw-ubnt-status-badge.st-retrying { background: var(--ubnt-amber-bg); border: 1px solid var(--ubnt-amber-bd); color: #fbbf24; }
.ngw-ubnt-status-badge.st-retrying .ngw-ubnt-status-dot { background: var(--ubnt-amber); }
.ngw-ubnt-status-badge.st-offline { background: var(--ubnt-red-bg); border: 1px solid var(--ubnt-red-bd); color: #f87171; }
.ngw-ubnt-status-badge.st-offline .ngw-ubnt-status-dot { background: var(--ubnt-red); }
.ngw-ubnt-status-badge.st-disabled,
.ngw-ubnt-status-badge.st-unknown { background: var(--ubnt-gray-bg); border: 1px solid var(--ubnt-gray-bd); color: var(--ubnt-muted); }
.ngw-ubnt-status-badge.st-disabled .ngw-ubnt-status-dot,
.ngw-ubnt-status-badge.st-unknown .ngw-ubnt-status-dot { background: var(--ubnt-muted); }

body[data-ngw-theme="light"] .ngw-ubnt-status-badge.st-online,
body.light .ngw-ubnt-status-badge.st-online { color: #15803d; }
body[data-ngw-theme="light"] .ngw-ubnt-status-badge.st-retrying,
body.light .ngw-ubnt-status-badge.st-retrying { color: #b45309; }
body[data-ngw-theme="light"] .ngw-ubnt-status-badge.st-offline,
body.light .ngw-ubnt-status-badge.st-offline { color: #b91c1c; }

.ngw-ubnt-lat-good { color: #4ade80; font-weight: 700; }
.ngw-ubnt-lat-warn { color: #fbbf24; font-weight: 700; }
.ngw-ubnt-lat-bad { color: #f87171; font-weight: 700; }
.ngw-ubnt-lat-muted { color: var(--ubnt-muted); }
body[data-ngw-theme="light"] .ngw-ubnt-lat-good, body.light .ngw-ubnt-lat-good { color: #15803d; }
body[data-ngw-theme="light"] .ngw-ubnt-lat-warn, body.light .ngw-ubnt-lat-warn { color: #b45309; }
body[data-ngw-theme="light"] .ngw-ubnt-lat-bad, body.light .ngw-ubnt-lat-bad { color: #b91c1c; }

.ngw-ubnt-time-cell { font-size: 12px; font-variant-numeric: tabular-nums; white-space: nowrap; color: var(--ubnt-text); }
.ngw-ubnt-time-sub { display: block; font-size: 11px; color: var(--ubnt-muted); margin-top: 2px; }

/* Three-Dot Action Trigger & Portaled Dropdown Menu */
.ngw-ubnt-actions { display: inline-flex; align-items: center; justify-content: flex-end; position: relative; white-space: nowrap; }
.ngw-ubnt-dots-btn {
  width: 32px; height: 32px; padding: 0 !important; border-radius: 8px !important;
  display: inline-flex !important; align-items: center !important; justify-content: center !important;
  border: 1px solid var(--ubnt-border) !important; background: var(--ubnt-surface-2) !important;
  color: var(--ubnt-text) !important; font-size: 14px !important; line-height: 1 !important;
  cursor: pointer !important; text-decoration: none !important; box-shadow: none !important; transform: none !important;
  transition: background 0.14s ease, border-color 0.14s ease, color 0.14s ease;
}
.ngw-ubnt-dots-btn:hover, .ngw-ubnt-dots-btn.is-open {
  border-color: var(--ubnt-border-strong) !important;
  background: rgba(14, 165, 233, 0.18) !important;
  color: #38bdf8 !important;
}

.ngw-ubnt-dropdown {
  position: fixed; top: -9999px; left: -9999px; z-index: 2147483050;
  min-width: 196px; max-width: calc(100vw - 16px); padding: 6px; border-radius: 11px;
  background: #0f172a; color: #f1f5f9; border: 1px solid rgba(148, 163, 184, 0.26);
  box-shadow: 0 18px 44px rgba(2, 6, 23, 0.56);
  display: none; flex-direction: column; gap: 2px; box-sizing: border-box; font-family: inherit;
}
.ngw-ubnt-dropdown.is-open { display: flex; }
body[data-ngw-theme="light"] .ngw-ubnt-dropdown, body.light .ngw-ubnt-dropdown {
  background: #ffffff; color: #0f172a; border-color: rgba(15, 23, 42, 0.14);
  box-shadow: 0 16px 38px rgba(15, 23, 42, 0.16);
}
body[data-ngw-ui="aurora"] .ngw-ubnt-dropdown {
  background: rgba(15, 23, 42, 0.88); backdrop-filter: blur(22px); -webkit-backdrop-filter: blur(22px);
}
body[data-ngw-ui="aurora"][data-ngw-theme="light"] .ngw-ubnt-dropdown {
  background: rgba(255, 255, 255, 0.92); color: #0f172a;
}

.ngw-ubnt-dd-item {
  width: 100%; display: flex !important; align-items: center !important; gap: 9px !important;
  padding: 8px 10px !important; margin: 0 !important; border: 0 !important; border-radius: 7px !important;
  background: transparent !important; color: inherit !important; font-size: 12.5px !important; font-weight: 600 !important;
  line-height: 1.25 !important; text-align: left !important; text-decoration: none !important;
  cursor: pointer !important; box-shadow: none !important; transform: none !important; white-space: nowrap;
}
.ngw-ubnt-dd-item i { width: 15px; text-align: center; font-size: 12.5px; opacity: 0.9; flex-shrink: 0; }
.ngw-ubnt-dd-item:hover:not(:disabled) { background: rgba(14, 165, 233, 0.16) !important; color: #38bdf8 !important; }
body[data-ngw-theme="light"] .ngw-ubnt-dd-item:hover:not(:disabled),
body.light .ngw-ubnt-dd-item:hover:not(:disabled) { color: #0284c7 !important; }
.ngw-ubnt-dd-item:disabled { opacity: 0.44 !important; cursor: not-allowed !important; }
.ngw-ubnt-dd-item.is-success { color: #4ade80 !important; }
.ngw-ubnt-dd-item.is-danger { color: #f87171 !important; }
body[data-ngw-theme="light"] .ngw-ubnt-dd-item.is-success, body.light .ngw-ubnt-dd-item.is-success { color: #15803d !important; }
body[data-ngw-theme="light"] .ngw-ubnt-dd-item.is-danger, body.light .ngw-ubnt-dd-item.is-danger { color: #dc2626 !important; }
.ngw-ubnt-dd-sep { height: 1px; margin: 4px 6px; background: rgba(148, 163, 184, 0.2); }

/* Mobile Card List */
.ngw-ubnt-cards { display: none; padding: 10px; gap: 10px; flex-direction: column; }
.ngw-ubnt-card {
  border-radius: 10px; border: 1px solid var(--ubnt-border);
  background: var(--ubnt-surface-2); padding: 11px; min-width: 0; box-sizing: border-box;
}
.ngw-ubnt-card-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; min-width: 0; }
.ngw-ubnt-card-top-right { display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0; }
.ngw-ubnt-card-meta {
  display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px;
  margin-top: 9px; padding-top: 8px; border-top: 1px solid var(--ubnt-border); font-size: 11.5px;
}
.ngw-ubnt-card-meta > div { min-width: 0; overflow-wrap: anywhere; }
.ngw-ubnt-card-meta-lbl {
  color: var(--ubnt-muted); font-size: 10px; text-transform: uppercase; letter-spacing: 0.03em;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}

/* Empty & Skeleton */
.ngw-ubnt-empty { padding: 36px 18px; text-align: center; color: var(--ubnt-muted); }
.ngw-ubnt-empty-icon {
  width: 50px; height: 50px; margin: 0 auto 12px; border-radius: 13px;
  display: flex; align-items: center; justify-content: center; font-size: 20px;
  background: rgba(14, 165, 233, 0.12); border: 1px solid var(--ubnt-border-strong); color: #38bdf8;
}
.ngw-ubnt-empty h4 { margin: 0 0 6px; font-size: 14.5px; color: var(--ubnt-text); }
.ngw-ubnt-empty p { margin: 0 auto 14px; max-width: 440px; font-size: 12.5px; line-height: 1.5; }
.ngw-ubnt-skeleton-row td { padding: 13px 14px; }
.ngw-ubnt-skel {
  height: 13px; border-radius: 5px;
  background: linear-gradient(90deg, rgba(148,163,184,0.12) 25%, rgba(148,163,184,0.24) 50%, rgba(148,163,184,0.12) 75%);
  background-size: 200% 100%; animation: ngwUbntShimmer 1.3s infinite;
}
@keyframes ngwUbntShimmer { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }

/* Portaled Modals */
.ngw-ubnt-modal-backdrop {
  position: fixed; inset: 0; z-index: 2147483000; display: none;
  align-items: center; justify-content: center; padding: 16px;
  background: rgba(2, 6, 23, 0.74); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
  box-sizing: border-box;
}
.ngw-ubnt-modal-backdrop.is-open { display: flex; }

.ngw-ubnt-modal {
  width: 100%; max-width: 500px; max-height: calc(100vh - 32px);
  display: flex; flex-direction: column; border-radius: 14px;
  background: #0f172a; color: #f1f5f9; border: 1px solid rgba(148, 163, 184, 0.24);
  box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55); overflow: hidden; box-sizing: border-box;
}
.ngw-ubnt-modal.is-wide { max-width: 820px; }
body[data-ngw-theme="light"] .ngw-ubnt-modal, body.light .ngw-ubnt-modal {
  background: #ffffff; color: #0f172a; border-color: rgba(15, 23, 42, 0.14);
}
body[data-ngw-ui="aurora"] .ngw-ubnt-modal {
  background: rgba(15, 23, 42, 0.90); backdrop-filter: blur(22px) saturate(175%); -webkit-backdrop-filter: blur(22px) saturate(175%);
}
body[data-ngw-ui="aurora"][data-ngw-theme="light"] .ngw-ubnt-modal {
  background: rgba(255, 255, 255, 0.94); color: #0f172a;
}

.ngw-ubnt-modal-head {
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
  padding: 13px 17px; border-bottom: 1px solid rgba(148, 163, 184, 0.18);
}
.ngw-ubnt-modal-head h3 { margin: 0; font-size: 15px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
.ngw-ubnt-modal-close {
  width: 30px; height: 30px; border-radius: 8px; border: 1px solid rgba(148, 163, 184, 0.22);
  background: transparent; color: inherit; font-size: 15px; cursor: pointer;
  display: inline-flex; align-items: center; justify-content: center;
}
.ngw-ubnt-modal-close:hover { background: rgba(148, 163, 184, 0.16); }
.ngw-ubnt-modal-body { padding: 15px 17px; overflow-y: auto; flex: 1 1 auto; }
.ngw-ubnt-modal-foot {
  display: flex; align-items: center; justify-content: flex-end; gap: 8px;
  padding: 11px 17px; border-top: 1px solid rgba(148, 163, 184, 0.18);
  background: rgba(15, 23, 42, 0.35);
}
body[data-ngw-theme="light"] .ngw-ubnt-modal-foot, body.light .ngw-ubnt-modal-foot { background: #f8fafc; }

.ngw-ubnt-field { margin-bottom: 11px; }
.ngw-ubnt-field:last-child { margin-bottom: 0; }
.ngw-ubnt-field label { display: block; font-size: 12px; font-weight: 600; margin-bottom: 5px; color: #cbd5e1; }
body[data-ngw-theme="light"] .ngw-ubnt-field label, body.light .ngw-ubnt-field label { color: #334155; }
.ngw-ubnt-field input, .ngw-ubnt-field textarea, .ngw-ubnt-field select {
  width: 100%; padding: 8px 11px !important; border-radius: 8px !important;
  border: 1px solid rgba(148, 163, 184, 0.26) !important; background: rgba(30, 41, 59, 0.72) !important;
  color: #f8fafc !important; font-size: 13px !important; box-sizing: border-box !important; margin: 0 !important;
}
body[data-ngw-theme="light"] .ngw-ubnt-field input,
body[data-ngw-theme="light"] .ngw-ubnt-field textarea,
body[data-ngw-theme="light"] .ngw-ubnt-field select,
body.light .ngw-ubnt-field input,
body.light .ngw-ubnt-field textarea,
body.light .ngw-ubnt-field select {
  background: #f8fafc !important; color: #0f172a !important; border-color: rgba(15, 23, 42, 0.18) !important;
}
.ngw-ubnt-field input:focus, .ngw-ubnt-field textarea:focus, .ngw-ubnt-field select:focus {
  border-color: #0ea5e9 !important; outline: none !important;
}
.ngw-ubnt-field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.ngw-ubnt-hint { font-size: 11px; color: #94a3b8; margin-top: 4px; line-height: 1.4; }
body[data-ngw-theme="light"] .ngw-ubnt-hint, body.light .ngw-ubnt-hint { color: #64748b; }

.ngw-ubnt-form-error {
  display: none; padding: 9px 11px; margin-bottom: 12px; border-radius: 8px;
  background: rgba(239, 68, 68, 0.16); border: 1px solid rgba(239, 68, 68, 0.42);
  color: #fca5a5; font-size: 12.5px;
}
body[data-ngw-theme="light"] .ngw-ubnt-form-error, body.light .ngw-ubnt-form-error { background: #fef2f2; color: #b91c1c; }
.ngw-ubnt-form-error.is-visible { display: block; }

/* Details 9-Section Grid & Station Table */
.ngw-ubnt-det-topmeta {
  display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;
  padding: 9px 12px; margin-bottom: 12px; border-radius: 9px;
  background: rgba(30, 41, 59, 0.50); border: 1px solid rgba(148, 163, 184, 0.16); font-size: 12px;
}
body[data-ngw-theme="light"] .ngw-ubnt-det-topmeta, body.light .ngw-ubnt-det-topmeta {
  background: #f8fafc; border-color: rgba(15, 23, 42, 0.1);
}

.ngw-ubnt-sec-card {
  margin-bottom: 12px; border-radius: 10px;
  border: 1px solid rgba(148, 163, 184, 0.18); background: rgba(30, 41, 59, 0.36); overflow: hidden;
}
body[data-ngw-theme="light"] .ngw-ubnt-sec-card, body.light .ngw-ubnt-sec-card {
  background: #f8fafc; border-color: rgba(15, 23, 42, 0.1);
}
.ngw-ubnt-sec-head {
  display: flex; align-items: center; justify-content: space-between;
  padding: 8px 12px; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;
  color: #38bdf8; background: rgba(14, 165, 233, 0.08); border-bottom: 1px solid rgba(148, 163, 184, 0.14);
}
body[data-ngw-theme="light"] .ngw-ubnt-sec-head, body.light .ngw-ubnt-sec-head {
  color: #0284c7; background: rgba(14, 165, 233, 0.06);
}
.ngw-ubnt-sec-grid {
  display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; padding: 10px 12px;
}
.ngw-ubnt-sec-item-lbl { font-size: 10.5px; font-weight: 600; color: #94a3b8; }
body[data-ngw-theme="light"] .ngw-ubnt-sec-item-lbl, body.light .ngw-ubnt-sec-item-lbl { color: #64748b; }
.ngw-ubnt-sec-item-val { margin-top: 2px; font-size: 12.5px; font-weight: 700; font-variant-numeric: tabular-nums; word-break: break-word; }

.ngw-ubnt-detail-notice {
  display: none; align-items: flex-start; gap: 8px; padding: 9px 12px; margin-bottom: 12px;
  border-radius: 8px; background: rgba(245, 158, 11, 0.14); border: 1px solid rgba(245, 158, 11, 0.36);
  color: #fcd34d; font-size: 12px; line-height: 1.45;
}
body[data-ngw-theme="light"] .ngw-ubnt-detail-notice, body.light .ngw-ubnt-detail-notice { background: #fffbeb; color: #92400e; }
.ngw-ubnt-detail-notice.is-visible { display: flex; }

.ngw-ubnt-sta-table { width: 100%; border-collapse: collapse; font-size: 12px; }
.ngw-ubnt-sta-table th {
  text-align: left; padding: 7px 10px; font-size: 10.5px; color: #94a3b8;
  border-bottom: 1px solid rgba(148, 163, 184, 0.16);
}
.ngw-ubnt-sta-table td {
  padding: 7px 10px; border-bottom: 1px solid rgba(148, 163, 184, 0.10); font-variant-numeric: tabular-nums;
}
.ngw-ubnt-sta-table tbody tr:last-child td { border-bottom: none; }

.ngw-ubnt-history-list { display: flex; flex-direction: column; gap: 7px; max-height: 220px; overflow-y: auto; padding: 10px 12px; }
.ngw-ubnt-history-item {
  display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;
  padding: 8px 11px; border-radius: 8px; background: rgba(15, 23, 42, 0.45);
  border: 1px solid rgba(148, 163, 184, 0.14); font-size: 12px;
}
body[data-ngw-theme="light"] .ngw-ubnt-history-item, body.light .ngw-ubnt-history-item {
  background: #ffffff; border-color: rgba(15, 23, 42, 0.1);
}
.ngw-ubnt-ev-tag { display: inline-flex; align-items: center; gap: 5px; font-weight: 700; font-size: 11.5px; }
.ngw-ubnt-ev-tag.ev-online { color: #4ade80; }
.ngw-ubnt-ev-tag.ev-offline { color: #f87171; }
.ngw-ubnt-ev-tag.ev-disabled, .ngw-ubnt-ev-tag.ev-enabled { color: #94a3b8; }
body[data-ngw-theme="light"] .ngw-ubnt-ev-tag.ev-online, body.light .ngw-ubnt-ev-tag.ev-online { color: #15803d; }
body[data-ngw-theme="light"] .ngw-ubnt-ev-tag.ev-offline, body.light .ngw-ubnt-ev-tag.ev-offline { color: #b91c1c; }

/* Central Script Manager Modal */
.ngw-ubnt-ip-addrow { display: grid; grid-template-columns: 1.2fr 1fr auto; gap: 8px; align-items: center; margin-bottom: 10px; }
.ngw-ubnt-ip-list {
  border: 1px solid rgba(148, 163, 184, 0.2); border-radius: 9px; max-height: 190px; overflow-y: auto;
  background: rgba(15, 23, 42, 0.35); margin-bottom: 12px;
}
body[data-ngw-theme="light"] .ngw-ubnt-ip-list, body.light .ngw-ubnt-ip-list { background: #f8fafc; }
.ngw-ubnt-ip-item {
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
  padding: 7px 11px; border-bottom: 1px solid rgba(148, 163, 184, 0.12); font-size: 12.5px;
}
.ngw-ubnt-ip-item:last-child { border-bottom: none; }
.ngw-ubnt-script-pre {
  margin: 0; padding: 10px 12px; border-radius: 9px;
  background: rgba(2, 6, 23, 0.72); border: 1px solid rgba(148, 163, 184, 0.22);
  color: #7dd3fc; font-size: 11.5px; line-height: 1.45; white-space: pre-wrap; word-break: break-word;
  max-height: 170px; overflow-y: auto;
}
body[data-ngw-theme="light"] .ngw-ubnt-script-pre, body.light .ngw-ubnt-script-pre {
  background: #0f172a; color: #bae6fd;
}
.ngw-ubnt-script-status {
  padding: 9px 12px; border-radius: 9px; margin-bottom: 12px;
  background: rgba(14, 165, 233, 0.10); border: 1px solid rgba(56, 189, 248, 0.28); font-size: 12px;
}

/* Toast */
.ngw-ubnt-toast {
  position: fixed; right: 18px; bottom: 18px; z-index: 2147483100;
  padding: 10px 14px; border-radius: 10px; background: #0f172a; color: #f8fafc;
  border: 1px solid rgba(56, 189, 248, 0.45); box-shadow: 0 12px 32px rgba(0, 0, 0, 0.4);
  font-size: 12.5px; font-weight: 600; display: none; align-items: center; gap: 8px; max-width: calc(100vw - 32px);
}
body[data-ngw-theme="light"] .ngw-ubnt-toast, body.light .ngw-ubnt-toast {
  background: #ffffff; color: #0f172a; box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
}
.ngw-ubnt-toast.is-show { display: inline-flex; }
.ngw-ubnt-toast.is-err { border-color: rgba(239, 68, 68, 0.55); }

/* Responsive Breakpoints */
@media (max-width: 1120px) and (min-width: 768px) {
  .ngw-ubnt-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

@media (max-width: 767px) {
  .ngw-ubnt-wrap { padding: 4px 2px 16px; }
  .ngw-ubnt-header { padding: 10px 12px; margin-bottom: 8px; }
  .ngw-ubnt-title-text h2 { font-size: 14.5px; }
  .ngw-ubnt-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; margin-bottom: 8px; }
  .ngw-ubnt-kpi { padding: 8px 10px !important; }
  .ngw-ubnt-kpi-label { font-size: 9.5px; }
  .ngw-ubnt-kpi-value { font-size: 18px; }
  .ngw-ubnt-kpi-icon { display: none; }
  .ngw-ubnt-toolbar { padding: 8px 10px; gap: 7px; }
  .ngw-ubnt-toolbar-left { flex: 1 1 100%; }
  .ngw-ubnt-search-wrap { flex: 1 1 auto; width: auto; }
  .ngw-ubnt-toolbar-right { width: 100%; justify-content: flex-start; }
  .ngw-ubnt-table-wrap { display: none; }
  .ngw-ubnt-cards { display: flex; }
  .ngw-ubnt-sec-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .ngw-ubnt-field-row { grid-template-columns: 1fr; }
  .ngw-ubnt-ip-addrow { grid-template-columns: 1fr; }
  .ngw-ubnt-modal-backdrop { padding: 10px; }
  .ngw-ubnt-modal-head, .ngw-ubnt-modal-body, .ngw-ubnt-modal-foot { padding: 12px 14px; }
  .ngw-ubnt-history-item { flex-direction: column; gap: 4px; }
  .ngw-ubnt-toast { right: 12px; left: 12px; bottom: 14px; justify-content: center; }
}
</style>

<div class="ngw-ubnt-wrap" id="ngwUbntApp">
  <!-- Header -->
  <div class="ngw-ubnt-header">
    <div class="ngw-ubnt-title-group">
      <div class="ngw-ubnt-title-icon" aria-hidden="true">
        <i class="fa fa-rss"></i>
      </div>
      <div class="ngw-ubnt-title-text">
        <h2><?= $ubntIsBn ? 'রেডিও লিংক ও এক্সেস পয়েন্ট মনিটরিং' : 'Radio Link & Access Point Monitoring'; ?></h2>
        <div class="ngw-ubnt-title-sub">
          <span><i class="fa fa-server"></i> <?= htmlspecialchars($ubntRouterLabel, ENT_QUOTES, 'UTF-8'); ?></span>
          <span>&bull;</span>
          <span id="ubntHeaderMode"><?= $ubntIsBn ? 'অন-ডিমান্ড মনিটরিং' : 'On-Demand Mode'; ?></span>
        </div>
      </div>
    </div>
    <div class="ngw-ubnt-header-right">
      <span class="ngw-ubnt-last-upd" id="ubntLastUpdatedLabel">
        <?= $ubntIsBn ? 'সর্বশেষ আপডেট: --' : 'Last Updated: --'; ?>
      </span>
    </div>
  </div>

  <!-- Router Connection Alert Banner -->
  <div class="ngw-ubnt-banner" id="ubntConnBanner" role="alert">
    <div class="ngw-ubnt-banner-msg">
      <i class="fa fa-exclamation-triangle" style="font-size:15px;flex-shrink:0;"></i>
      <div>
        <strong id="ubntConnBannerTitle"><?= $ubntIsBn ? 'MikroTik রাউটার API সংযোগ বিচ্ছিন্ন:' : 'MikroTik Router API Connection Issue:'; ?></strong>
        <span id="ubntConnBannerText"></span>
      </div>
    </div>
    <button type="button" id="ubntRetryConnBtn" class="ngw-ubnt-btn ngw-gl-raw">
      <i class="fa fa-refresh"></i> <?= $ubntIsBn ? 'আবার চেষ্টা করুন' : 'Retry Now'; ?>
    </button>
  </div>

  <!-- 6 Clickable Summary Cards -->
  <div class="ngw-ubnt-kpis" id="ubntKpiFilters" role="group" aria-label="<?= $ubntIsBn ? 'ডিভাইস সামারি ফিল্টার' : 'Device Summary Filters'; ?>">
    <button type="button" class="ngw-ubnt-kpi kpi-radio ngw-gl-raw" data-kpi-filter="radio_all" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'মোট রেডিও লিংক' : 'Total Radio Links'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiRadioTotal">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-rss"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-online ngw-gl-raw" data-kpi-filter="radio_online" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'অনলাইন রেডিও' : 'Online Radio Links'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiRadioOnline">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-check-circle"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-offline ngw-gl-raw" data-kpi-filter="radio_offline" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'অফলাইন রেডিও' : 'Offline Radio Links'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiRadioOffline">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-times-circle"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-ap ngw-gl-raw" data-kpi-filter="ap_all" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'মোট এক্সেস পয়েন্ট' : 'Total Access Points'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiApTotal">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-wifi"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-online ngw-gl-raw" data-kpi-filter="ap_online" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'অনলাইন AP' : 'Online Access Points'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiApOnline">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-signal"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-offline ngw-gl-raw" data-kpi-filter="ap_offline" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'অফলাইন AP' : 'Offline Access Points'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiApOffline">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-exclamation-circle"></i></div>
    </button>
  </div>

  <!-- Device List Panel -->
  <div class="ngw-ubnt-panel">
    <div class="ngw-ubnt-toolbar">
      <div class="ngw-ubnt-toolbar-left">
        <div class="ngw-ubnt-search-wrap">
          <i class="fa fa-search"></i>
          <input type="text" id="ubntSearchInput" placeholder="<?= $ubntIsBn ? 'নাম, IP, MAC, মডেল বা SSID খুঁজুন...' : 'Search name, IP, MAC, model, SSID...'; ?>" autocomplete="off">
        </div>
        <button type="button" id="ubntResetFilterBtn" class="ngw-ubnt-filter-reset ngw-gl-raw">
          <i class="fa fa-times"></i> <?= $ubntIsBn ? 'সব দেখুন' : 'Show All'; ?>
        </button>
      </div>

      <div class="ngw-ubnt-toolbar-right">
        <button type="button" id="ubntRefreshBtn" class="ngw-ubnt-btn ngw-gl-raw">
          <i class="fa fa-refresh" id="ubntRefreshIcon"></i>
          <span><?= $ubntIsBn ? 'রিফ্রেশ' : 'Refresh'; ?></span>
        </button>

        <?php if ($ubntCanScript) { ?>
        <button type="button" id="ubntScriptBtn" class="ngw-ubnt-btn ngw-ubnt-btn-teal ngw-gl-raw">
          <i class="fa fa-code"></i>
          <span><?= $ubntIsBn ? 'স্ক্রিপ্ট' : 'Script'; ?></span>
        </button>
        <?php } ?>

        <?php if ($ubntCanManage) { ?>
        <button type="button" id="ubntAddBtn" class="ngw-ubnt-btn ngw-ubnt-btn-primary ngw-gl-raw">
          <i class="fa fa-plus"></i>
          <span><?= $ubntIsBn ? 'ডিভাইস যোগ করুন' : 'Add Device'; ?></span>
        </button>
        <?php } ?>
      </div>
    </div>

    <!-- Desktop Table -->
    <div class="ngw-ubnt-table-wrap">
      <table class="ngw-ubnt-table">
        <thead>
          <tr>
            <th><?= $ubntIsBn ? 'ডিভাইস নেম' : 'Device Name'; ?></th>
            <th><?= $ubntIsBn ? 'আইপি অ্যাড্রেস' : 'IP Address'; ?></th>
            <th><?= $ubntIsBn ? 'সিগন্যাল / CCQ' : 'Signal / CCQ'; ?></th>
            <th><?= $ubntIsBn ? 'কানেকশন / আপ টাইম' : 'Link / Power Uptime'; ?></th>
            <th><?= $ubntIsBn ? 'স্ট্যাটাস' : 'Status'; ?></th>
            <th><?= $ubntIsBn ? 'ল্যাটেন্সি' : 'Latency'; ?></th>
            <th style="text-align:right;"><?= $ubntIsBn ? 'অ্যাকশন' : 'Actions'; ?></th>
          </tr>
        </thead>
        <tbody id="ubntTableBody">
          <tr class="ngw-ubnt-skeleton-row"><td colspan="7"><div class="ngw-ubnt-skel" style="width:100%;"></div></td></tr>
          <tr class="ngw-ubnt-skeleton-row"><td colspan="7"><div class="ngw-ubnt-skel" style="width:86%;"></div></td></tr>
        </tbody>
      </table>
    </div>

    <!-- Mobile Card View -->
    <div class="ngw-ubnt-cards" id="ubntMobileCards"></div>

    <!-- Empty State -->
    <div class="ngw-ubnt-empty" id="ubntEmptyState" style="display:none;">
      <div class="ngw-ubnt-empty-icon"><i class="fa fa-rss"></i></div>
      <h4 id="ubntEmptyTitle"><?= $ubntIsBn ? 'কোনো ডিভাইস যোগ করা হয়নি' : 'No devices added yet'; ?></h4>
      <p id="ubntEmptySub"><?= $ubntIsBn ? 'এই MikroTik রাউটারের সাথে সংযুক্ত Radio Link (SNMP + Ping) বা Access Point (Ping Only) ডিভাইস যোগ করুন।' : 'Add Static IP addresses for Radio Link (SNMP + Ping) or Access Point (Ping Only) devices reachable from this router.'; ?></p>
      <?php if ($ubntCanManage) { ?>
      <button type="button" id="ubntEmptyAddBtn" class="ngw-ubnt-btn ngw-ubnt-btn-primary ngw-gl-raw">
        <i class="fa fa-plus"></i> <?= $ubntIsBn ? 'প্রথম ডিভাইস যোগ করুন' : 'Add First Device'; ?>
      </button>
      <?php } ?>
    </div>
  </div>
</div>

<!-- Portaled Add / Edit Device Modal -->
<div class="ngw-ubnt-modal-backdrop" id="ubntFormModal" role="dialog" aria-modal="true" aria-labelledby="ubntFormModalTitle">
  <div class="ngw-ubnt-modal">
    <div class="ngw-ubnt-modal-head">
      <h3 id="ubntFormModalTitle"><i class="fa fa-plus-circle"></i> <span><?= $ubntIsBn ? 'নতুন ডিভাইস যোগ করুন' : 'Add Device'; ?></span></h3>
      <button type="button" class="ngw-ubnt-modal-close ngw-gl-raw" data-close-modal="ubntFormModal" aria-label="Close">&times;</button>
    </div>
    <form id="ubntDeviceForm" data-no-loader="1" novalidate>
      <div class="ngw-ubnt-modal-body">
        <div class="ngw-ubnt-form-error" id="ubntFormError"></div>
        <input type="hidden" id="ubntFieldId" value="">

        <div class="ngw-ubnt-field">
          <label for="ubntFieldCategory"><?= $ubntIsBn ? 'ডিভাইস টাইপ *' : 'Device Type *'; ?></label>
          <select id="ubntFieldCategory">
            <option value="radio_link"><?= $ubntIsBn ? 'রেডিও লিংক (Radio Link — SNMP + Ping)' : 'Radio Link (SNMP + Ping)'; ?></option>
            <option value="ap"><?= $ubntIsBn ? 'এক্সেস পয়েন্ট (Access Point — Ping Only)' : 'Access Point (Ping Only)'; ?></option>
          </select>
        </div>

        <div class="ngw-ubnt-field">
          <label for="ubntFieldName"><?= $ubntIsBn ? 'ডিভাইসের নাম *' : 'Device Name *'; ?></label>
          <input type="text" id="ubntFieldName" maxlength="80" placeholder="e.g. Tower Backhaul TX / Market AP-01" required>
        </div>

        <div class="ngw-ubnt-field">
          <label for="ubntFieldIp"><?= $ubntIsBn ? 'Static IPv4 অ্যাড্রেস *' : 'Static IP Address *'; ?></label>
          <input type="text" id="ubntFieldIp" class="ngw-ubnt-mono" maxlength="45" placeholder="e.g. 192.168.10.205" required>
        </div>

        <!-- Radio Link Only Fields -->
        <div id="ubntRadioOnlyFields">
          <div class="ngw-ubnt-field-row">
            <div class="ngw-ubnt-field">
              <label for="ubntFieldSnmp"><?= $ubntIsBn ? 'SNMP Community *' : 'SNMP Community *'; ?></label>
              <input type="password" id="ubntFieldSnmp" class="ngw-ubnt-mono" maxlength="64" value="115511" placeholder="115511" autocomplete="new-password">
              <div class="ngw-ubnt-hint" id="ubntSnmpHintText"><?= $ubntIsBn ? 'ডিফল্ট কমন কমিউনিটি: 115511' : 'Default shared community: 115511'; ?></div>
            </div>
            <div class="ngw-ubnt-field">
              <label for="ubntFieldSnmpVer"><?= $ubntIsBn ? 'SNMP ভার্সন' : 'SNMP Version'; ?></label>
              <select id="ubntFieldSnmpVer">
                <option value="1">SNMP v1 (Default)</option>
                <option value="2c">SNMP v2c</option>
              </select>
            </div>
          </div>

          <div class="ngw-ubnt-field">
            <label for="ubntFieldManualModel"><?= $ubntIsBn ? 'ডিভাইস মডেল (ঐচ্ছিক)' : 'Device Model (Optional)'; ?></label>
            <input type="text" id="ubntFieldManualModel" maxlength="80" placeholder="e.g. LiteBeam 5AC Gen2 / PowerBeam M5">
          </div>
        </div>

        <div class="ngw-ubnt-field-row">
          <div class="ngw-ubnt-field">
            <label for="ubntFieldScheme"><?= $ubntIsBn ? 'Web UI প্রোটোকল' : 'Web UI Protocol'; ?></label>
            <select id="ubntFieldScheme">
              <option value="http">HTTP</option>
              <option value="https">HTTPS</option>
            </select>
          </div>
          <div class="ngw-ubnt-field">
            <label for="ubntFieldPort"><?= $ubntIsBn ? 'Web UI পোর্ট' : 'Web UI Port'; ?></label>
            <input type="number" id="ubntFieldPort" min="1" max="65535" value="80">
          </div>
        </div>

        <div class="ngw-ubnt-field">
          <label for="ubntFieldDesc"><?= $ubntIsBn ? 'বিবরণ (ঐচ্ছিক)' : 'Description (Optional)'; ?></label>
          <textarea id="ubntFieldDesc" rows="2" maxlength="255" placeholder="e.g. Main Tower PtP Link / Sector AP"></textarea>
        </div>
      </div>
      <div class="ngw-ubnt-modal-foot">
        <button type="button" class="ngw-ubnt-btn ngw-gl-raw" data-close-modal="ubntFormModal"><?= $ubntIsBn ? 'বাতিল' : 'Cancel'; ?></button>
        <button type="submit" id="ubntFormSubmitBtn" class="ngw-ubnt-btn ngw-ubnt-btn-primary ngw-gl-raw">
          <i class="fa fa-save"></i> <span><?= $ubntIsBn ? 'সংরক্ষণ করুন' : 'Save Device'; ?></span>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Portaled Device Details Modal (Separate Radio Link 9-Section Layout vs AP Ping-Only Layout) -->
<div class="ngw-ubnt-modal-backdrop" id="ubntDetailsModal" role="dialog" aria-modal="true" aria-labelledby="ubntDetailsTitle">
  <div class="ngw-ubnt-modal is-wide">
    <div class="ngw-ubnt-modal-head">
      <h3 id="ubntDetailsTitle"><i class="fa fa-rss"></i> <span id="ubntDetTitleText">Device Details</span></h3>
      <button type="button" class="ngw-ubnt-modal-close ngw-gl-raw" data-close-modal="ubntDetailsModal" aria-label="Close">&times;</button>
    </div>
    <div class="ngw-ubnt-modal-body" id="ubntDetBody"></div>
    <div class="ngw-ubnt-modal-foot" style="justify-content:space-between;flex-wrap:wrap;">
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <button type="button" id="ubntDetPingBtn" class="ngw-ubnt-btn ngw-gl-raw">
          <i class="fa fa-bolt"></i> <?= $ubntIsBn ? 'এখনই চেক করুন' : 'Ping / Refresh Now'; ?>
        </button>
        <a id="ubntDetWebLink" href="#" target="_blank" rel="noopener noreferrer" class="ngw-ubnt-btn ngw-gl-raw">
          <i class="fa fa-external-link"></i> <?= $ubntIsBn ? 'ওয়েব ইন্টারফেস' : 'Open Web UI'; ?>
        </a>
      </div>
      <button type="button" class="ngw-ubnt-btn ngw-gl-raw" data-close-modal="ubntDetailsModal"><?= $ubntIsBn ? 'বন্ধ করুন' : 'Close'; ?></button>
    </div>
  </div>
</div>

<!-- Portaled Central Script Manager Modal -->
<div class="ngw-ubnt-modal-backdrop" id="ubntScriptModal" role="dialog" aria-modal="true" aria-labelledby="ubntScriptModalTitle">
  <div class="ngw-ubnt-modal is-wide">
    <div class="ngw-ubnt-modal-head">
      <h3 id="ubntScriptModalTitle"><i class="fa fa-code"></i> <span><?= $ubntIsBn ? 'সেন্ট্রাল রেডিও লিংক স্ক্রিপ্ট ম্যানেজার' : 'Central Radio Link Script Manager'; ?></span></h3>
      <button type="button" class="ngw-ubnt-modal-close ngw-gl-raw" data-close-modal="ubntScriptModal" aria-label="Close">&times;</button>
    </div>
    <div class="ngw-ubnt-modal-body">
      <div class="ngw-ubnt-form-error" id="ubntScriptError"></div>

      <div class="ngw-ubnt-script-status" id="ubntScriptStatusBox">
        <div><strong><?= $ubntIsBn ? 'রাউটার:' : 'Opened Router:'; ?></strong> <span id="ubntScRouterLabel"><?= htmlspecialchars($ubntRouterLabel, ENT_QUOTES, 'UTF-8'); ?></span> &bull; <strong><?= $ubntIsBn ? 'মোড:' : 'Mode:'; ?></strong> <?= $ubntIsBn ? 'অন-ডিমান্ড (কোনো Scheduler তৈরি হবে না)' : 'On-Demand Only (Zero /system/scheduler)'; ?></div>
        <div style="margin-top:4px;color:var(--ubnt-muted);" id="ubntScExecStatus">--</div>
      </div>

      <div class="ngw-ubnt-field-row" style="margin-bottom:12px;">
        <div class="ngw-ubnt-field">
          <label for="ubntScComm"><?= $ubntIsBn ? 'কমন SNMP Community' : 'Common SNMP Community'; ?></label>
          <input type="password" id="ubntScComm" class="ngw-ubnt-mono" maxlength="64" placeholder="<?= $ubntIsBn ? 'পরিবর্তন না করলে খালি রাখুন (ডিফল্ট 115511)' : 'Leave blank to keep saved (default 115511)'; ?>" autocomplete="new-password">
        </div>
        <div class="ngw-ubnt-field">
          <label for="ubntScVer"><?= $ubntIsBn ? 'SNMP ভার্সন' : 'SNMP Version'; ?></label>
          <select id="ubntScVer">
            <option value="1">SNMP v1 (Default)</option>
            <option value="2c">SNMP v2c</option>
          </select>
        </div>
      </div>

      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:6px;">
        <label style="font-size:12px;font-weight:700;margin:0;"><?= $ubntIsBn ? 'ম্যানুয়াল রেডিও IP তালিকা (কোনো /24 স্ক্যান নয়)' : 'Manual Radio IP List (No Network Scan)'; ?></label>
        <button type="button" id="ubntScImportBtn" class="ngw-ubnt-btn ngw-gl-raw" style="height:27px;font-size:11px !important;">
          <i class="fa fa-download"></i> <?= $ubntIsBn ? 'Radio Links থেকে আনুন' : 'Import Registered Radios'; ?>
        </button>
      </div>

      <div class="ngw-ubnt-ip-addrow">
        <input type="text" id="ubntScNewIp" class="ngw-ubnt-mono" placeholder="Radio IP (e.g. 192.168.10.205)" style="padding:7px 10px;border-radius:8px;border:1px solid var(--ubnt-border,rgba(148,163,184,0.26));background:var(--ubnt-surface-2,rgba(30,41,59,0.72));color:inherit;">
        <input type="text" id="ubntScNewLabel" placeholder="<?= $ubntIsBn ? 'নাম/নোট (ঐচ্ছিক)' : 'Label / Note (Optional)'; ?>" style="padding:7px 10px;border-radius:8px;border:1px solid var(--ubnt-border,rgba(148,163,184,0.26));background:var(--ubnt-surface-2,rgba(30,41,59,0.72));color:inherit;">
        <button type="button" id="ubntScAddIpBtn" class="ngw-ubnt-btn ngw-ubnt-btn-primary ngw-gl-raw">
          <i class="fa fa-plus"></i> <?= $ubntIsBn ? 'যোগ করুন' : 'Add IP'; ?>
        </button>
      </div>

      <div class="ngw-ubnt-ip-list" id="ubntScIpList"></div>

      <div class="ngw-ubnt-field">
        <label><?= $ubntIsBn ? 'মাইক্রোটিক টার্মিনাল স্ক্রিপ্ট প্রিভিউ (ডুপ্লিকেট ছাড়া অটো-রিপ্লেস)' : 'MikroTik Terminal Script Preview (Replaces Existing Without Duplicates)'; ?></label>
        <div class="ngw-ubnt-hint" style="margin-top:0;margin-bottom:6px;">
          <?= $ubntIsBn
            ? 'সরাসরি API-তে পাঠাতে "Install Script" ক্লিক করুন (অটো-ইনস্টল + রান হবে)। ম্যানুয়ালি দিতে "Copy Script" করে MikroTik Terminal-এ পেস্ট করুন (প্রয়োজনে ***MASKED*** এর জায়গায় কমিউনিটি বসান)।'
            : 'Click "Install Script" to push & run directly via RouterOS API, or click "Copy Script" and paste into MikroTik Terminal (replaces IPs with zero duplicates).'; ?>
        </div>
        <pre class="ngw-ubnt-script-pre ngw-ubnt-mono" id="ubntScPreview">--</pre>
      </div>
    </div>
    <div class="ngw-ubnt-modal-foot" style="justify-content:space-between;flex-wrap:wrap;">
      <div style="display:flex;gap:7px;flex-wrap:wrap;">
        <button type="button" id="ubntScGenBtn" class="ngw-ubnt-btn ngw-gl-raw">
          <i class="fa fa-cogs"></i> <?= $ubntIsBn ? 'জেনারেট স্ক্রিপ্ট' : 'Generate Script'; ?>
        </button>
        <button type="button" id="ubntScCopyBtn" class="ngw-ubnt-btn ngw-gl-raw">
          <i class="fa fa-copy"></i> <?= $ubntIsBn ? 'স্ক্রিপ্ট কপি' : 'Copy Script'; ?>
        </button>
        <button type="button" id="ubntScInstallBtn" class="ngw-ubnt-btn ngw-ubnt-btn-primary ngw-gl-raw">
          <i class="fa fa-upload"></i> <span id="ubntScInstallLbl"><?= $ubntIsBn ? 'ইনস্টল ও রান' : 'Install Script'; ?></span>
        </button>
        <button type="button" id="ubntScSyncBtn" class="ngw-ubnt-btn ngw-ubnt-btn-teal ngw-gl-raw">
          <i class="fa fa-refresh"></i> <?= $ubntIsBn ? 'Sync Now' : 'Sync Now'; ?>
        </button>
      </div>
      <button type="button" class="ngw-ubnt-btn ngw-gl-raw" data-close-modal="ubntScriptModal"><?= $ubntIsBn ? 'বন্ধ করুন' : 'Close'; ?></button>
    </div>
  </div>
</div>

<!-- Portaled Delete Confirmation Modal -->
<div class="ngw-ubnt-modal-backdrop" id="ubntDeleteModal" role="dialog" aria-modal="true" aria-labelledby="ubntDeleteTitle">
  <div class="ngw-ubnt-modal" style="max-width:420px;">
    <div class="ngw-ubnt-modal-head">
      <h3 id="ubntDeleteTitle"><i class="fa fa-trash" style="color:#f87171;"></i> <?= $ubntIsBn ? 'ডিভাইস মুছে ফেলবেন?' : 'Delete Device?'; ?></h3>
      <button type="button" class="ngw-ubnt-modal-close ngw-gl-raw" data-close-modal="ubntDeleteModal" aria-label="Close">&times;</button>
    </div>
    <div class="ngw-ubnt-modal-body">
      <p style="margin:0;font-size:13px;line-height:1.55;">
        <?= $ubntIsBn ? 'আপনি কি নিশ্চিত যে এই ডিভাইসটি এবং এর কানেকশন হিস্ট্রি মুছে ফেলতে চান?' : 'Are you sure you want to delete this device and its monitoring history from this router?'; ?>
      </p>
      <div style="margin-top:12px;padding:10px 12px;border-radius:8px;border:1px solid rgba(148,163,184,0.2);">
        <div class="ngw-ubnt-dev-name" id="ubntDelName">--</div>
        <div class="ngw-ubnt-mono" style="margin-top:3px;color:#94a3b8;" id="ubntDelIp">--</div>
      </div>
    </div>
    <div class="ngw-ubnt-modal-foot">
      <button type="button" class="ngw-ubnt-btn ngw-gl-raw" data-close-modal="ubntDeleteModal"><?= $ubntIsBn ? 'বাতিল' : 'Cancel'; ?></button>
      <button type="button" id="ubntConfirmDeleteBtn" class="ngw-ubnt-btn ngw-ubnt-btn-danger ngw-gl-raw">
        <i class="fa fa-trash"></i> <?= $ubntIsBn ? 'মুছে ফেলুন' : 'Delete'; ?>
      </button>
    </div>
  </div>
</div>

<div class="ngw-ubnt-dropdown" id="ubntActionMenu" role="menu" aria-hidden="true"></div>
<div class="ngw-ubnt-toast" id="ubntToast" role="status" aria-live="polite"></div>

<script>
(function(){
  'use strict';

  // Explicitly certify On-Demand mode (zero recurring background timers)
  window.__ngwUbntOnDemandMode = true;

  var CFG = {
    session: <?= json_encode($ubntSession, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    csrf: <?= json_encode($ubntCsrf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    canManage: <?= $ubntCanManage ? 'true' : 'false'; ?>,
    canScript: <?= $ubntCanScript ? 'true' : 'false'; ?>,
    isBn: <?= $ubntIsBn ? 'true' : 'false'; ?>,
    apiUrl: './ubiquiti/api.php'
  };

  ['ubntFormModal', 'ubntDetailsModal', 'ubntScriptModal', 'ubntDeleteModal', 'ubntActionMenu', 'ubntToast'].forEach(function(id){
    var el = document.getElementById(id);
    if (el && el.parentNode !== document.body) {
      document.body.appendChild(el);
    }
  });

  var state = {
    devices: [],
    summary: {
      radio_total: 0, radio_online: 0, radio_offline: 0,
      ap_total: 0, ap_online: 0, ap_offline: 0,
      last_updated_at: null
    },
    failureThreshold: 1,
    filter: 'all',
    search: '',
    loading: true,
    refreshInFlight: false,
    pageAlive: true,
    routerConnected: <?= $ubntInitialRouterConnected ? 'true' : 'false'; ?>,
    initialRouterError: <?= json_encode($ubntInitialRouterError, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    detailDeviceId: null,
    deleteDeviceId: null,
    pingingDeviceId: null,
    openMenuDeviceId: null,
    openMenuAnchor: null,
    scriptConfig: { manual_ips: [], snmp_version: '1', installed: false, script_preview: '' },
    registeredRadioIps: [],
    editingManualIpIdx: -1
  };

  var els = {
    addBtn: document.getElementById('ubntAddBtn'),
    emptyAddBtn: document.getElementById('ubntEmptyAddBtn'),
    refreshBtn: document.getElementById('ubntRefreshBtn'),
    refreshIcon: document.getElementById('ubntRefreshIcon'),
    scriptBtn: document.getElementById('ubntScriptBtn'),
    lastUpdatedLabel: document.getElementById('ubntLastUpdatedLabel'),
    connBanner: document.getElementById('ubntConnBanner'),
    connBannerTitle: document.getElementById('ubntConnBannerTitle'),
    connBannerText: document.getElementById('ubntConnBannerText'),
    retryConnBtn: document.getElementById('ubntRetryConnBtn'),
    kpiFilters: document.getElementById('ubntKpiFilters'),
    kpiRadioTotal: document.getElementById('ubntKpiRadioTotal'),
    kpiRadioOnline: document.getElementById('ubntKpiRadioOnline'),
    kpiRadioOffline: document.getElementById('ubntKpiRadioOffline'),
    kpiApTotal: document.getElementById('ubntKpiApTotal'),
    kpiApOnline: document.getElementById('ubntKpiApOnline'),
    kpiApOffline: document.getElementById('ubntKpiApOffline'),
    searchInput: document.getElementById('ubntSearchInput'),
    resetFilterBtn: document.getElementById('ubntResetFilterBtn'),
    tableBody: document.getElementById('ubntTableBody'),
    mobileCards: document.getElementById('ubntMobileCards'),
    emptyState: document.getElementById('ubntEmptyState'),
    emptyTitle: document.getElementById('ubntEmptyTitle'),
    emptySub: document.getElementById('ubntEmptySub'),
    formModal: document.getElementById('ubntFormModal'),
    formModalTitle: document.getElementById('ubntFormModalTitle'),
    deviceForm: document.getElementById('ubntDeviceForm'),
    formError: document.getElementById('ubntFormError'),
    fieldId: document.getElementById('ubntFieldId'),
    fieldCategory: document.getElementById('ubntFieldCategory'),
    fieldName: document.getElementById('ubntFieldName'),
    fieldIp: document.getElementById('ubntFieldIp'),
    radioOnlyFields: document.getElementById('ubntRadioOnlyFields'),
    fieldSnmp: document.getElementById('ubntFieldSnmp'),
    snmpHintText: document.getElementById('ubntSnmpHintText'),
    fieldSnmpVer: document.getElementById('ubntFieldSnmpVer'),
    fieldManualModel: document.getElementById('ubntFieldManualModel'),
    fieldScheme: document.getElementById('ubntFieldScheme'),
    fieldPort: document.getElementById('ubntFieldPort'),
    fieldDesc: document.getElementById('ubntFieldDesc'),
    formSubmitBtn: document.getElementById('ubntFormSubmitBtn'),
    detailsModal: document.getElementById('ubntDetailsModal'),
    detTitleText: document.getElementById('ubntDetTitleText'),
    detBody: document.getElementById('ubntDetBody'),
    detPingBtn: document.getElementById('ubntDetPingBtn'),
    detWebLink: document.getElementById('ubntDetWebLink'),
    scriptModal: document.getElementById('ubntScriptModal'),
    scriptError: document.getElementById('ubntScriptError'),
    scExecStatus: document.getElementById('ubntScExecStatus'),
    scComm: document.getElementById('ubntScComm'),
    scVer: document.getElementById('ubntScVer'),
    scImportBtn: document.getElementById('ubntScImportBtn'),
    scNewIp: document.getElementById('ubntScNewIp'),
    scNewLabel: document.getElementById('ubntScNewLabel'),
    scAddIpBtn: document.getElementById('ubntScAddIpBtn'),
    scIpList: document.getElementById('ubntScIpList'),
    scPreview: document.getElementById('ubntScPreview'),
    scGenBtn: document.getElementById('ubntScGenBtn'),
    scCopyBtn: document.getElementById('ubntScCopyBtn'),
    scInstallBtn: document.getElementById('ubntScInstallBtn'),
    scInstallLbl: document.getElementById('ubntScInstallLbl'),
    scSyncBtn: document.getElementById('ubntScSyncBtn'),
    deleteModal: document.getElementById('ubntDeleteModal'),
    delName: document.getElementById('ubntDelName'),
    delIp: document.getElementById('ubntDelIp'),
    confirmDeleteBtn: document.getElementById('ubntConfirmDeleteBtn'),
    actionMenu: document.getElementById('ubntActionMenu'),
    toast: document.getElementById('ubntToast')
  };

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function safeHttpUrl(url) {
    if (!url || typeof url !== 'string') return '';
    if (/^https?:\/\/\d{1,3}(?:\.\d{1,3}){3}(?::\d{1,5})?$/i.test(url.trim())) {
      return url.trim();
    }
    return '';
  }

  function formatTs(unixSec) {
    if (!unixSec) return '--';
    var d = new Date(unixSec * 1000);
    if (isNaN(d.getTime())) return '--';
    var y = d.getFullYear();
    var m = String(d.getMonth() + 1).padStart(2, '0');
    var day = String(d.getDate()).padStart(2, '0');
    var hh = String(d.getHours()).padStart(2, '0');
    var mm = String(d.getMinutes()).padStart(2, '0');
    var ss = String(d.getSeconds()).padStart(2, '0');
    return y + '-' + m + '-' + day + ' ' + hh + ':' + mm + ':' + ss;
  }

  function formatDuration(sec) {
    if (sec === null || sec === undefined || isNaN(sec)) return '--';
    var s = Math.max(0, Math.floor(sec));
    if (s < 60) return s + 's';
    var days = Math.floor(s / 86400); s %= 86400;
    var hrs = Math.floor(s / 3600); s %= 3600;
    var mins = Math.floor(s / 60);
    var rem = s % 60;
    var parts = [];
    if (days > 0) parts.push(days + 'd');
    if (hrs > 0) parts.push(hrs + 'h');
    if (mins > 0) parts.push(mins + 'm');
    if (parts.length === 0 || (days === 0 && hrs === 0 && rem > 0)) parts.push(rem + 's');
    return parts.join(' ');
  }

  function formatBytes(bytes) {
    if (bytes === null || bytes === undefined || isNaN(bytes)) return '--';
    var b = Math.max(0, Number(bytes));
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
    if (b < 1073741824) return (b / 1048576).toFixed(2) + ' MB';
    return (b / 1073741824).toFixed(2) + ' GB';
  }

  function formatDistance(meters) {
    if (meters === null || meters === undefined || isNaN(meters)) return '--';
    var m = Math.max(0, Number(meters));
    if (m >= 1000) return (m / 1000).toFixed(2) + ' km';
    return m + ' m';
  }

  var toastTimer = null;
  function showToast(msg, isError) {
    if (!els.toast) return;
    els.toast.className = 'ngw-ubnt-toast is-show' + (isError ? ' is-err' : '');
    els.toast.innerHTML = '<i class="fa ' + (isError ? 'fa-exclamation-circle' : 'fa-check-circle') + '"></i><span>' + esc(msg) + '</span>';
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function(){ els.toast.classList.remove('is-show'); }, 3200);
  }

  function syncRouterAvailabilityUI() {
    var blocked = (state.routerConnected === false);
    if (els.addBtn) els.addBtn.disabled = blocked;
    if (els.emptyAddBtn) els.emptyAddBtn.disabled = blocked;
    if (els.scriptBtn) els.scriptBtn.disabled = blocked;
    if (els.refreshBtn) els.refreshBtn.disabled = blocked || state.refreshInFlight;
  }

  function showConnBanner(errMsg, isRouterError) {
    if (!els.connBanner) return;
    if (errMsg) {
      if (isRouterError !== false) {
        state.routerConnected = false;
      }
      if (els.connBannerTitle) {
        els.connBannerTitle.textContent = (isRouterError !== false)
          ? (CFG.isBn ? 'MikroTik রাউটার API সংযোগ বিচ্ছিন্ন:' : 'MikroTik Router API Connection Issue:')
          : (CFG.isBn ? 'মনিটরিং ত্রুটি:' : 'Monitoring Error:');
      }
      els.connBannerText.textContent = errMsg;
      els.connBanner.classList.add('is-visible');
    } else {
      state.routerConnected = true;
      els.connBanner.classList.remove('is-visible');
    }
    syncRouterAvailabilityUI();
  }

  function openModal(el) { if (el) el.classList.add('is-open'); }
  function closeModal(el) { if (el) el.classList.remove('is-open'); }

  function syncFormCategoryUI() {
    var isAp = (els.fieldCategory && els.fieldCategory.value === 'ap');
    if (els.radioOnlyFields) {
      els.radioOnlyFields.style.display = isAp ? 'none' : 'block';
    }
    if (els.fieldSnmp) els.fieldSnmp.disabled = isAp;
    if (els.fieldSnmpVer) els.fieldSnmpVer.disabled = isAp;
    if (els.fieldManualModel) els.fieldManualModel.disabled = isAp;
  }

  function syncKpiFilterActiveUI() {
    if (els.kpiFilters) {
      var cards = els.kpiFilters.querySelectorAll('[data-kpi-filter]');
      for (var i = 0; i < cards.length; i++) {
        var match = (cards[i].getAttribute('data-kpi-filter') === state.filter);
        cards[i].classList.toggle('is-active', match);
        cards[i].setAttribute('aria-pressed', match ? 'true' : 'false');
      }
    }
    if (els.resetFilterBtn) {
      els.resetFilterBtn.classList.toggle('is-visible', state.filter !== 'all');
    }
  }

  function statusBadgeHtml(d) {
    if (!d.is_enabled || d.current_status === 'disabled') {
      return '<span class="ngw-ubnt-status-badge st-disabled"><span class="ngw-ubnt-status-dot"></span>' + (CFG.isBn ? 'বন্ধ' : 'Disabled') + '</span>';
    }
    if (d.current_status === 'online') {
      return '<span class="ngw-ubnt-status-badge st-online"><span class="ngw-ubnt-status-dot"></span>' + (CFG.isBn ? 'অনলাইন' : 'Online') + '</span>';
    }
    if (d.current_status === 'offline') {
      return '<span class="ngw-ubnt-status-badge st-offline"><span class="ngw-ubnt-status-dot"></span>' + (CFG.isBn ? 'অফলাইন' : 'Offline') + '</span>';
    }
    if (d.consecutive_failures > 0) {
      return '<span class="ngw-ubnt-status-badge st-retrying"><span class="ngw-ubnt-status-dot"></span>' +
        (CFG.isBn ? 'চেষ্টা ' : 'Retry ') + esc(d.consecutive_failures) + '/' + esc(d.failure_threshold) + '</span>';
    }
    return '<span class="ngw-ubnt-status-badge st-unknown"><span class="ngw-ubnt-status-dot"></span>' + (CFG.isBn ? 'অপেক্ষমাণ' : 'Pending') + '</span>';
  }

  function signalCellHtml(d) {
    if (d.category === 'ap') {
      return '<span class="ngw-ubnt-lat-muted">' + (CFG.isBn ? 'শুধু পিং (AP)' : 'Ping Only (AP)') + '</span>';
    }
    if (!d.is_enabled || d.current_status === 'offline' || d.current_status === 'disabled') {
      return '<span class="ngw-ubnt-lat-muted">--</span>';
    }
    var hasSig = (d.signal_dbm !== null && d.signal_dbm !== undefined);
    var hasCcq = (d.ccq_percent !== null && d.ccq_percent !== undefined);
    if (!hasSig && !hasCcq) {
      return '<span class="ngw-ubnt-lat-muted">--</span>';
    }
    var sigTxt = hasSig ? (d.signal_dbm + ' dBm') : '--';
    var ccqTxt = hasCcq ? ('CCQ ' + d.ccq_percent + '%') : '';
    var rateSub = (d.tx_rate_mbps !== null && d.rx_rate_mbps !== null)
      ? ('TX ' + d.tx_rate_mbps + ' / RX ' + d.rx_rate_mbps + ' Mbps')
      : ccqTxt;
    return '<span>' + esc(sigTxt) + (hasSig && hasCcq ? ' · ' + esc(ccqTxt) : (!hasSig ? esc(ccqTxt) : '')) + '</span>' +
      (rateSub && hasSig && hasCcq ? '<span class="ngw-ubnt-time-sub">' + esc(rateSub) + '</span>' : '');
  }

  function uptimeCellHtml(d) {
    if (!d.is_enabled || d.current_status === 'offline' || d.current_status === 'disabled') {
      return '<span class="ngw-ubnt-lat-muted">--</span>';
    }
    if (d.category === 'ap') {
      return (d.current_uptime_seconds !== null && d.current_uptime_seconds !== undefined)
        ? ('<span>' + esc(formatDuration(d.current_uptime_seconds)) + '</span>')
        : '<span class="ngw-ubnt-lat-muted">--</span>';
    }
    var pUp = (d.device_uptime_seconds !== null && d.device_uptime_seconds !== undefined) ? formatDuration(d.device_uptime_seconds) : '--';
    var lUp = (d.link_uptime_seconds !== null && d.link_uptime_seconds !== undefined) ? formatDuration(d.link_uptime_seconds) : '';
    if (pUp === '--' && lUp === '') {
      return '<span class="ngw-ubnt-lat-muted">--</span>';
    }
    return '<span>' + esc(lUp || pUp) + '</span>' + (lUp && pUp !== '--' ? '<span class="ngw-ubnt-time-sub">Up: ' + esc(pUp) + '</span>' : '');
  }

  function latencyCellHtml(d) {
    if (!d.is_enabled || d.current_status === 'offline' || d.current_status === 'disabled' || d.last_rtt_ms === null || d.last_rtt_ms === undefined) {
      return '<span class="ngw-ubnt-lat-muted">--</span>';
    }
    var ms = Number(d.last_rtt_ms);
    var cls = ms <= 15 ? 'ngw-ubnt-lat-good' : (ms <= 60 ? 'ngw-ubnt-lat-warn' : 'ngw-ubnt-lat-bad');
    var lossSub = (d.last_packet_loss && d.last_packet_loss > 0)
      ? '<span class="ngw-ubnt-time-sub">' + esc(d.last_packet_loss) + '% loss</span>'
      : '';
    return '<span class="' + cls + '">' + esc(ms) + ' ms</span>' + lossSub;
  }

  function getFilteredDevices() {
    var q = state.search.trim().toLowerCase();
    return state.devices.filter(function(d){
      var cat = (d.category === 'ap') ? 'ap' : 'radio_link';
      if (state.filter === 'radio_all' && cat !== 'radio_link') return false;
      if (state.filter === 'radio_online' && (cat !== 'radio_link' || d.current_status !== 'online')) return false;
      if (state.filter === 'radio_offline' && (cat !== 'radio_link' || d.current_status !== 'offline')) return false;
      if (state.filter === 'ap_all' && cat !== 'ap') return false;
      if (state.filter === 'ap_online' && (cat !== 'ap' || d.current_status !== 'online')) return false;
      if (state.filter === 'ap_offline' && (cat !== 'ap' || d.current_status !== 'offline')) return false;
      if (q !== '') {
        var hay = (d.name + ' ' + d.ip_address + ' ' + (d.mac_address || '') + ' ' + (d.device_model || '') + ' ' + (d.ssid || '') + ' ' + (d.description || '') + ' ' + cat).toLowerCase();
        if (hay.indexOf(q) === -1) return false;
      }
      return true;
    });
  }

  function renderActionsHtml(d) {
    var isOpen = (state.openMenuDeviceId === d.id);
    return '<div class="ngw-ubnt-actions">' +
      '<button type="button" class="ngw-ubnt-dots-btn ngw-gl-raw' + (isOpen ? ' is-open' : '') + '" ' +
      'data-ubnt-menu-toggle="1" data-id="' + d.id + '" ' +
      'aria-haspopup="menu" aria-expanded="' + (isOpen ? 'true' : 'false') + '" ' +
      'aria-label="Actions"><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button></div>';
  }

  function buildActionMenuItemsHtml(d) {
    var webUrl = safeHttpUrl(d.web_url);
    var isPinging = (state.pingingDeviceId === d.id);
    var html = '';
    html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw" role="menuitem" data-act="details" data-id="' + d.id + '">' +
      '<i class="fa fa-eye"></i><span>' + (CFG.isBn ? 'বিস্তারিত দেখুন' : 'View Details') + '</span></button>';
    html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw" role="menuitem" data-act="ping" data-id="' + d.id + '"' + (!d.is_enabled || isPinging ? ' disabled' : '') + '>' +
      '<i class="fa ' + (isPinging ? 'fa-spinner fa-spin' : 'fa-bolt') + '"></i><span>' + (isPinging ? (CFG.isBn ? 'চেক হচ্ছে...' : 'Checking...') : (CFG.isBn ? 'এখনই চেক করুন' : 'Ping Now')) + '</span></button>';
    if (webUrl) {
      html += '<a class="ngw-ubnt-dd-item ngw-gl-raw" role="menuitem" data-act="web" href="' + esc(webUrl) + '" target="_blank" rel="noopener noreferrer">' +
        '<i class="fa fa-external-link"></i><span>' + (CFG.isBn ? 'ওয়েব ইন্টারফেস' : 'Open Web UI') + '</span></a>';
    }
    if (CFG.canManage) {
      html += '<div class="ngw-ubnt-dd-sep" role="separator"></div>';
      html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw" role="menuitem" data-act="edit" data-id="' + d.id + '">' +
        '<i class="fa fa-pencil"></i><span>' + (CFG.isBn ? 'এডিট করুন' : 'Edit Device') + '</span></button>';
      html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw' + (d.is_enabled ? '' : ' is-success') + '" role="menuitem" data-act="toggle" data-id="' + d.id + '">' +
        '<i class="fa ' + (d.is_enabled ? 'fa-pause' : 'fa-play') + '"></i><span>' +
        (d.is_enabled ? (CFG.isBn ? 'মনিটরিং বন্ধ করুন' : 'Disable Monitoring') : (CFG.isBn ? 'মনিটরিং চালু করুন' : 'Enable Monitoring')) +
        '</span></button>';
      html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw is-danger" role="menuitem" data-act="delete" data-id="' + d.id + '">' +
        '<i class="fa fa-trash"></i><span>' + (CFG.isBn ? 'মুছে ফেলুন' : 'Delete Device') + '</span></button>';
    }
    return html;
  }

  function closeActionMenu() {
    if (els.actionMenu) {
      els.actionMenu.classList.remove('is-open');
      els.actionMenu.setAttribute('aria-hidden', 'true');
      els.actionMenu.style.top = '-9999px';
      els.actionMenu.style.left = '-9999px';
    }
    if (state.openMenuAnchor) {
      state.openMenuAnchor.classList.remove('is-open');
      state.openMenuAnchor.setAttribute('aria-expanded', 'false');
    }
    state.openMenuDeviceId = null;
    state.openMenuAnchor = null;
  }

  function openActionMenu(deviceId, triggerBtn) {
    if (!els.actionMenu || !triggerBtn) return;
    if (state.openMenuDeviceId === deviceId && state.openMenuAnchor === triggerBtn && els.actionMenu.classList.contains('is-open')) {
      closeActionMenu();
      return;
    }
    var d = state.devices.find(function(x){ return x.id === deviceId; });
    if (!d) return;
    closeActionMenu();
    if (els.actionMenu.parentNode !== document.body) document.body.appendChild(els.actionMenu);
    els.actionMenu.innerHTML = buildActionMenuItemsHtml(d);
    els.actionMenu.style.visibility = 'hidden';
    els.actionMenu.classList.add('is-open');
    els.actionMenu.setAttribute('aria-hidden', 'false');

    var rect = triggerBtn.getBoundingClientRect();
    var mRect = els.actionMenu.getBoundingClientRect();
    var vw = window.innerWidth || 360;
    var vh = window.innerHeight || 640;
    var left = rect.right - mRect.width;
    if (left + mRect.width > vw - 8) left = vw - mRect.width - 8;
    if (left < 8) left = 8;
    var top = rect.bottom + 6;
    if (top + mRect.height > vh - 8) {
      top = (rect.top - mRect.height - 6 >= 8) ? (rect.top - mRect.height - 6) : Math.max(8, vh - mRect.height - 8);
    }
    els.actionMenu.style.left = Math.round(left) + 'px';
    els.actionMenu.style.top = Math.round(top) + 'px';
    els.actionMenu.style.visibility = 'visible';
    triggerBtn.classList.add('is-open');
    triggerBtn.setAttribute('aria-expanded', 'true');
    state.openMenuDeviceId = deviceId;
    state.openMenuAnchor = triggerBtn;
  }

  function setRefreshLoading(active) {
    state.refreshInFlight = active;
    if (els.refreshBtn) els.refreshBtn.disabled = active;
    if (els.refreshIcon) {
      els.refreshIcon.classList.toggle('fa-spin', active);
    }
  }

  function render() {
    closeActionMenu();
    syncKpiFilterActiveUI();

    var s = state.summary || {};
    if (els.kpiRadioTotal) els.kpiRadioTotal.textContent = String(s.radio_total || 0);
    if (els.kpiRadioOnline) els.kpiRadioOnline.textContent = String(s.radio_online || 0);
    if (els.kpiRadioOffline) els.kpiRadioOffline.textContent = String(s.radio_offline || 0);
    if (els.kpiApTotal) els.kpiApTotal.textContent = String(s.ap_total || 0);
    if (els.kpiApOnline) els.kpiApOnline.textContent = String(s.ap_online || 0);
    if (els.kpiApOffline) els.kpiApOffline.textContent = String(s.ap_offline || 0);

    if (els.lastUpdatedLabel) {
      els.lastUpdatedLabel.textContent = (CFG.isBn ? 'সর্বশেষ আপডেট: ' : 'Last Updated: ') + (s.last_updated_at ? formatTs(s.last_updated_at) : '--');
    }

    var filtered = getFilteredDevices();
    if (filtered.length === 0) {
      els.tableBody.innerHTML = '';
      els.mobileCards.innerHTML = '';
      els.emptyState.style.display = 'block';
      if (state.devices.length > 0) {
        els.emptyTitle.textContent = CFG.isBn ? 'কোনো মিল পাওয়া যায়নি' : 'No matching devices found';
        els.emptySub.textContent = CFG.isBn ? 'অন্য ফিল্টার বা সার্চ টেক্সট দিয়ে আবার চেষ্টা করুন।' : 'Try selecting another card filter or clearing your search query.';
        if (els.emptyAddBtn) els.emptyAddBtn.style.display = 'none';
      } else {
        els.emptyTitle.textContent = CFG.isBn ? 'কোনো ডিভাইস যোগ করা হয়নি' : 'No devices added yet';
        els.emptySub.textContent = CFG.isBn ? 'এই MikroTik রাউটারের সাথে সংযুক্ত Radio Link বা Access Point ডিভাইস যোগ করুন।' : 'Add Static IP addresses for Radio Link or Access Point devices reachable from this router.';
        if (els.emptyAddBtn) els.emptyAddBtn.style.display = 'inline-flex';
      }
      return;
    }

    els.emptyState.style.display = 'none';
    var rowsHtml = '';
    var cardsHtml = '';

    filtered.forEach(function(d){
      var isAp = (d.category === 'ap');
      var typeLbl = isAp ? 'AP' : (d.device_model || 'Radio Link');
      var descLine = d.description ? ('<div class="ngw-ubnt-dev-desc" title="' + esc(d.description) + '">' + esc(d.description) + '</div>') : '';
      var errLine = d.collection_error ? ('<div class="ngw-ubnt-err-inline" title="' + esc(d.collection_error) + '"><i class="fa fa-exclamation-triangle"></i> ' + esc(d.collection_error) + '</div>') : '';
      var badge = statusBadgeHtml(d);
      var sigHtml = signalCellHtml(d);
      var upHtml = uptimeCellHtml(d);
      var latHtml = latencyCellHtml(d);
      var actions = renderActionsHtml(d);

      rowsHtml += '<tr>' +
        '<td><div class="ngw-ubnt-dev-title-row"><span class="ngw-ubnt-dev-name">' + esc(d.name) + '</span><span class="ngw-ubnt-type-txt">&middot; ' + esc(typeLbl) + '</span></div>' + descLine + errLine + '</td>' +
        '<td class="ngw-ubnt-mono">' + esc(d.ip_address) + '</td>' +
        '<td class="ngw-ubnt-time-cell ngw-ubnt-mono">' + sigHtml + '</td>' +
        '<td class="ngw-ubnt-time-cell ngw-ubnt-mono">' + upHtml + '</td>' +
        '<td>' + badge + '</td>' +
        '<td class="ngw-ubnt-time-cell ngw-ubnt-mono">' + latHtml + '</td>' +
        '<td style="text-align:right;">' + actions + '</td>' +
        '</tr>';

      cardsHtml += '<div class="ngw-ubnt-card">' +
        '<div class="ngw-ubnt-card-top">' +
          '<div style="min-width:0;flex:1 1 auto;">' +
            '<div class="ngw-ubnt-dev-title-row"><span class="ngw-ubnt-dev-name">' + esc(d.name) + '</span><span class="ngw-ubnt-type-txt">&middot; ' + esc(typeLbl) + '</span></div>' +
            '<div class="ngw-ubnt-mono" style="margin-top:2px;color:var(--ubnt-muted);">' + esc(d.ip_address) + '</div>' +
            descLine + errLine +
          '</div>' +
          '<div class="ngw-ubnt-card-top-right">' + badge + actions + '</div>' +
        '</div>' +
        '<div class="ngw-ubnt-card-meta">' +
          '<div><div class="ngw-ubnt-card-meta-lbl">' + (isAp ? 'Mode' : 'Signal / CCQ') + '</div><div class="ngw-ubnt-mono" style="margin-top:2px;">' + sigHtml + '</div></div>' +
          '<div><div class="ngw-ubnt-card-meta-lbl">' + (CFG.isBn ? 'আপ টাইম' : 'Uptime') + '</div><div class="ngw-ubnt-mono" style="margin-top:2px;">' + upHtml + '</div></div>' +
          '<div><div class="ngw-ubnt-card-meta-lbl">' + (CFG.isBn ? 'ল্যাটেন্সি' : 'Latency') + '</div><div class="ngw-ubnt-mono" style="margin-top:2px;">' + latHtml + '</div></div>' +
        '</div>' +
        '</div>';
    });

    els.tableBody.innerHTML = rowsHtml;
    els.mobileCards.innerHTML = cardsHtml;
  }

  function applyListPayload(data) {
    if (!data) return;
    if (Array.isArray(data.devices)) state.devices = data.devices;
    if (data.summary) state.summary = data.summary;
    if (data.settings) {
      state.failureThreshold = parseInt(data.settings.failure_threshold, 10) || 1;
    }
    state.loading = false;
    render();
  }

  function apiGet(params) {
    var qs = new URLSearchParams(params);
    qs.set('session', CFG.session);
    return fetch(CFG.apiUrl + '?' + qs.toString(), {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function(r){ return r.json(); });
  }

  function apiPost(action, fields) {
    var fd = new URLSearchParams();
    fd.set('action', action);
    fd.set('session', CFG.session);
    fd.set('csrf', CFG.csrf);
    if (fields) {
      Object.keys(fields).forEach(function(k){
        if (fields[k] !== undefined && fields[k] !== null) {
          fd.set(k, String(fields[k]));
        }
      });
    }
    return fetch(CFG.apiUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': CFG.csrf
      },
      body: fd.toString()
    }).then(function(r){ return r.json(); });
  }

  function runOnDemandRefresh(manualTrigger) {
    if (!state.pageAlive || state.refreshInFlight) return;
    setRefreshLoading(true);
    apiPost('refresh', manualTrigger ? { manual: '1' } : {})
      .then(function(res){
        if (!state.pageAlive) return;
        if (!res || !res.ok) {
          showToast((res && res.error) ? res.error : 'Refresh check failed', true);
          return;
        }
        applyListPayload(res);
        if (res.router_connected === false) {
          state.routerConnected = false;
          showConnBanner(res.router_error || 'MikroTik router API connection issue.', true);
        } else {
          state.routerConnected = true;
          showConnBanner('');
          if (manualTrigger) {
            showToast((CFG.isBn ? 'রিফ্রেশ সম্পন্ন (' : 'Refresh completed (') + (res.polled_count || 0) + ' devices)');
          }
        }
        if (state.detailDeviceId && els.detailsModal.classList.contains('is-open')) {
          loadDeviceDetails(state.detailDeviceId, true);
        }
      })
      .catch(function(){
        showConnBanner(CFG.isBn ? 'সার্ভারের সাথে সংযোগে সমস্যা হয়েছে।' : 'Failed to reach monitoring API.', false);
      })
      .finally(function(){
        setRefreshLoading(false);
      });
  }

  function loadInitialList() {
    if (state.routerConnected === false) {
      showConnBanner(state.initialRouterError || (CFG.isBn ? 'রাউটার API সংযুক্ত নয়। ব্যবহার করার আগে রাউটার সংযোগ নিশ্চিত করুন।' : 'Opened router is not connected to MikroTik API.'), true);
    }
    apiGet({ action: 'list' })
      .then(function(res){
        if (!state.pageAlive) return;
        if (res && res.ok) {
          applyListPayload(res);
          var hasEnabled = state.devices.some(function(d){ return d.is_enabled; });
          if (hasEnabled && state.routerConnected !== false) {
            runOnDemandRefresh(false);
          }
        } else {
          showConnBanner((res && res.error) ? res.error : 'Failed to load devices.', false);
          state.loading = false;
          render();
        }
      })
      .catch(function(){
        showConnBanner('Failed to load saved device list.', false);
        state.loading = false;
        render();
      });
  }

  function openAddModal() {
    els.fieldId.value = '';
    if (els.fieldCategory) {
      els.fieldCategory.value = (state.filter.indexOf('ap_') === 0) ? 'ap' : 'radio_link';
    }
    els.fieldName.value = '';
    els.fieldIp.value = '';
    els.fieldDesc.value = '';
    els.fieldScheme.value = 'http';
    els.fieldPort.value = '80';
    if (els.fieldSnmp) {
      els.fieldSnmp.value = '115511';
      els.fieldSnmp.placeholder = '115511';
    }
    if (els.snmpHintText) {
      els.snmpHintText.textContent = CFG.isBn ? 'ডিফল্ট কমন কমিউনিটি: 115511' : 'Default shared community: 115511';
    }
    if (els.fieldSnmpVer) els.fieldSnmpVer.value = '1';
    if (els.fieldManualModel) els.fieldManualModel.value = '';
    els.formError.classList.remove('is-visible');
    els.formError.textContent = '';
    els.formModalTitle.innerHTML = '<i class="fa fa-plus-circle"></i> <span>' + (CFG.isBn ? 'নতুন ডিভাইস যোগ করুন' : 'Add Device') + '</span>';
    syncFormCategoryUI();
    openModal(els.formModal);
    setTimeout(function(){ if (!els.formModal.contains(document.activeElement)) els.fieldName.focus(); }, 40);
  }

  function openEditModal(deviceId) {
    var d = state.devices.find(function(x){ return x.id === deviceId; });
    if (!d) return;
    els.fieldId.value = String(d.id);
    if (els.fieldCategory) els.fieldCategory.value = (d.category === 'ap') ? 'ap' : 'radio_link';
    els.fieldName.value = d.name || '';
    els.fieldIp.value = d.ip_address || '';
    els.fieldDesc.value = d.description || '';
    els.fieldScheme.value = (d.web_scheme === 'https') ? 'https' : 'http';
    els.fieldPort.value = String(d.web_port || (d.web_scheme === 'https' ? 443 : 80));
    if (els.fieldSnmp) {
      // NEVER prefill SNMP community from server; blank keeps existing secret safely
      els.fieldSnmp.value = '';
      els.fieldSnmp.placeholder = d.has_snmp_community ? '•••••• (Configured — leave blank to keep)' : '115511';
    }
    if (els.snmpHintText) {
      els.snmpHintText.textContent = CFG.isBn ? 'পরিবর্তন না করলে খালি রাখুন (সংরক্ষিত কমিউনিটি নিরাপদ থাকবে)' : 'Leave blank to preserve saved community securely.';
    }
    if (els.fieldSnmpVer) els.fieldSnmpVer.value = (d.snmp_version === '2c') ? '2c' : '1';
    if (els.fieldManualModel) els.fieldManualModel.value = d.manual_model || '';
    els.formError.classList.remove('is-visible');
    els.formError.textContent = '';
    els.formModalTitle.innerHTML = '<i class="fa fa-pencil"></i> <span>' + (CFG.isBn ? 'ডিভাইস এডিট করুন' : 'Edit Device') + '</span>';
    syncFormCategoryUI();
    openModal(els.formModal);
    setTimeout(function(){ if (!els.formModal.contains(document.activeElement)) els.fieldName.focus(); }, 40);
  }

  function secItem(label, val, mono) {
    var display = (val === null || val === undefined || val === '') ? '--' : String(val);
    return '<div><div class="ngw-ubnt-sec-item-lbl">' + esc(label) + '</div>' +
      '<div class="ngw-ubnt-sec-item-val' + (mono ? ' ngw-ubnt-mono' : '') + '">' + esc(display) + '</div></div>';
  }

  function secHtmlItem(label, htmlVal) {
    return '<div><div class="ngw-ubnt-sec-item-lbl">' + esc(label) + '</div>' +
      '<div class="ngw-ubnt-sec-item-val">' + htmlVal + '</div></div>';
  }

  function renderHistoryListHtml(events) {
    if (!events || events.length === 0) {
      return '<div style="padding:10px 12px;font-size:12px;color:var(--ubnt-muted);">' +
        (CFG.isBn ? 'এখনও কোনো স্ট্যাটাস পরিবর্তনের ইতিহাস রেকর্ড হয়নি।' : 'No connection status transitions recorded yet.') + '</div>';
    }
    var h = '<div class="ngw-ubnt-history-list">';
    events.forEach(function(ev){
      var label = ev.event_type;
      var icon = 'fa-circle';
      if (ev.event_type === 'online') { label = CFG.isBn ? 'অনলাইন' : 'Online'; icon = 'fa-check-circle'; }
      else if (ev.event_type === 'offline') { label = CFG.isBn ? 'অফলাইন' : 'Offline'; icon = 'fa-times-circle'; }
      else if (ev.event_type === 'disabled') { label = CFG.isBn ? 'বন্ধ' : 'Disabled'; icon = 'fa-ban'; }
      else if (ev.event_type === 'enabled') { label = CFG.isBn ? 'চালু' : 'Enabled'; icon = 'fa-play-circle'; }
      var extras = [];
      if (ev.rtt_ms !== null && ev.rtt_ms !== undefined) extras.push(ev.rtt_ms + ' ms');
      if (ev.duration_seconds !== null && ev.duration_seconds !== undefined) extras.push(formatDuration(ev.duration_seconds));

      h += '<div class="ngw-ubnt-history-item">' +
        '<div style="min-width:0;">' +
          '<div class="ngw-ubnt-ev-tag ev-' + esc(ev.event_type) + '"><i class="fa ' + icon + '"></i> ' + esc(label) +
            (extras.length ? ' <span class="ngw-ubnt-mono" style="opacity:0.85;">(' + esc(extras.join(' · ')) + ')</span>' : '') + '</div>' +
          (ev.note ? '<div style="margin-top:3px;color:var(--ubnt-muted);font-size:11.5px;">' + esc(ev.note) + '</div>' : '') +
        '</div>' +
        '<div class="ngw-ubnt-mono" style="font-size:11px;color:var(--ubnt-muted);white-space:nowrap;">' + esc(formatTs(ev.occurred_at)) + '</div>' +
      '</div>';
    });
    h += '</div>';
    return h;
  }

  function renderDetailsModal(d, events) {
    state.detailDeviceId = d.id;
    var isAp = (d.category === 'ap');
    els.detTitleText.textContent = d.name + ' (' + (isAp ? 'Access Point' : 'Radio Link') + ')';

    var html = '';
    html += '<div class="ngw-ubnt-det-topmeta">' +
      '<div>' + statusBadgeHtml(d) + ' <span class="ngw-ubnt-mono" style="margin-left:8px;">' + esc(d.ip_address) + '</span></div>' +
      '<div class="ngw-ubnt-mono" style="color:var(--ubnt-muted);">' + (CFG.isBn ? 'সর্বশেষ আপডেট: ' : 'Last Updated: ') + esc(formatTs(d.last_observed_at)) + '</div>' +
    '</div>';

    if (d.collection_error) {
      html += '<div class="ngw-ubnt-detail-notice is-visible"><i class="fa fa-exclamation-triangle" style="margin-top:2px;"></i><span>' + esc(d.collection_error) + '</span></div>';
    }

    if (isAp) {
      // Strictly separated Minimal AP Layout (Ping-Only — zero radio telemetry cards)
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span><i class="fa fa-wifi"></i> ' + (CFG.isBn ? 'এক্সেস পয়েন্ট স্ট্যাটাস (শুধু পিং)' : 'Access Point Status (Ping Only)') + '</span></div>' +
        '<div class="ngw-ubnt-sec-grid">' +
          secItem(CFG.isBn ? 'ডিভাইসের নাম' : 'Device Name', d.name) +
          secItem(CFG.isBn ? 'আইপি অ্যাড্রেস' : 'IP Address', d.ip_address, true) +
          secHtmlItem(CFG.isBn ? 'বর্তমান স্ট্যাটাস' : 'Current Status', statusBadgeHtml(d)) +
          secItem(CFG.isBn ? 'ল্যাটেন্সি' : 'Latency', d.last_rtt_ms !== null && d.current_status !== 'offline' ? (d.last_rtt_ms + ' ms') : '--', true) +
          secItem(CFG.isBn ? 'প্যাকেট লস' : 'Packet Loss', d.last_packet_loss !== null ? (d.last_packet_loss + '%') : '--', true) +
          secItem(CFG.isBn ? 'সর্বশেষ চেক' : 'Last Checked', formatTs(d.last_observed_at), true) +
          secItem(CFG.isBn ? 'সর্বশেষ সংযুক্ত' : 'Last Connected', formatTs(d.last_connected_at), true) +
          secItem(CFG.isBn ? 'সর্বশেষ বিচ্ছিন্ন' : 'Last Disconnected', formatTs(d.last_disconnected_at), true) +
          secItem(CFG.isBn ? 'আপটাইম / ডাউনটাইম' : 'Observed Uptime / Downtime', d.current_uptime_seconds !== null ? formatDuration(d.current_uptime_seconds) : (d.last_downtime_seconds !== null ? ('Down: ' + formatDuration(d.last_downtime_seconds)) : '--'), true) +
        '</div>' +
        (d.description ? '<div style="padding:0 12px 10px;font-size:12px;color:var(--ubnt-muted);"><strong>Note:</strong> ' + esc(d.description) + '</div>' : '') +
      '</div>';

      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span><i class="fa fa-history"></i> ' + (CFG.isBn ? 'মনিটরিং হিস্ট্রি' : 'Monitoring History') + '</span></div>' +
        renderHistoryListHtml(events) + '</div>';
    } else {
      // Radio Link: Exact 9 Structured Sections
      // 1. Device Information
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>1. ' + (CFG.isBn ? 'ডিভাইস তথ্য' : 'Device Information') + '</span></div><div class="ngw-ubnt-sec-grid">' +
        secItem('Device Name', d.name) +
        secItem('Model', d.device_model || (CFG.isBn ? 'N/A' : 'Not Supported')) +
        secItem('MAC Address', d.mac_address, true) +
        secItem('IP Address', d.ip_address, true) +
        secItem('Vendor', d.vendor) +
        secItem('SNMP Version', d.snmp_version ? ('SNMP v' + d.snmp_version) : 'SNMP v1', true) +
      '</div></div>';

      // 2. Firmware Information
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>2. ' + (CFG.isBn ? 'ফার্মওয়্যার তথ্য' : 'Firmware Information') + '</span></div><div class="ngw-ubnt-sec-grid">' +
        secItem('Firmware Version', d.firmware_version || 'Not Supported', true) +
        secItem('Telemetry Source', d.telemetry_source || '--') +
        secItem('Last Successful Sync', formatTs(d.last_successful_at), true) +
      '</div></div>';

      // 3. Wireless Configuration
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>3. ' + (CFG.isBn ? 'ওয়্যারলেস কনফিগারেশন' : 'Wireless Configuration') + '</span></div><div class="ngw-ubnt-sec-grid">' +
        secItem('SSID', d.ssid) +
        secItem('Wireless Mode', d.radio_mode) +
        secItem('Frequency', d.frequency_mhz !== null ? (d.frequency_mhz + ' MHz') : '--', true) +
        secItem('Channel Width', d.channel_width_mhz !== null ? (d.channel_width_mhz + ' MHz') : '--', true) +
        secItem('Security', d.security_mode || '--') +
        secItem('Description', d.description || '--') +
      '</div></div>';

      // 4. Signal & Radio Performance
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>4. ' + (CFG.isBn ? 'সিগন্যাল ও রেডিও পারফরম্যান্স' : 'Signal & Radio Performance') + '</span></div><div class="ngw-ubnt-sec-grid">' +
        secItem('Signal Strength', d.signal_dbm !== null ? (d.signal_dbm + ' dBm') : '--', true) +
        secItem('RSSI', d.rssi_dbm !== null ? String(d.rssi_dbm) : '--', true) +
        secItem('Noise Floor', d.noise_floor_dbm !== null ? (d.noise_floor_dbm + ' dBm') : '--', true) +
        secItem('CCQ', d.ccq_percent !== null ? (d.ccq_percent + '%') : '--', true) +
        secItem('TX Power', d.tx_power_dbm !== null ? (d.tx_power_dbm + ' dBm') : '--', true) +
        secItem('Distance', formatDistance(d.distance_meters), true) +
        secItem('TX Rate', d.tx_rate_mbps !== null ? (d.tx_rate_mbps + ' Mbps') : '--', true) +
        secItem('RX Rate', d.rx_rate_mbps !== null ? (d.rx_rate_mbps + ' Mbps') : '--', true) +
        secItem('Ping Latency / Loss', d.last_rtt_ms !== null ? (d.last_rtt_ms + ' ms (' + (d.last_packet_loss || 0) + '% loss)') : '--', true) +
      '</div></div>';

      // 5. Connected Station Information
      var staBody = '';
      var stations = Array.isArray(d.stations) ? d.stations : [];
      if (stations.length === 0) {
        staBody = '<div style="padding:10px 12px;font-size:12px;color:var(--ubnt-muted);">' +
          (d.connected_stations === 0 ? 'No connected stations reported.' : 'Station details unavailable or not supported by current mode.') + '</div>';
      } else {
        staBody = '<div style="overflow-x:auto;"><table class="ngw-ubnt-sta-table"><thead><tr>' +
          '<th>Station IP / MAC</th><th>Signal</th><th>Noise</th><th>Distance</th><th>TX / RX</th><th>Conn. Time</th></tr></thead><tbody>';
        stations.forEach(function(st){
          var idTxt = st.ip ? (st.ip + (st.mac ? ' (' + st.mac + ')' : '')) : (st.mac || '--');
          var txrx = (st.tx_rate_mbps != null ? st.tx_rate_mbps : '--') + ' / ' + (st.rx_rate_mbps != null ? st.rx_rate_mbps : '--') + ' Mbps';
          staBody += '<tr><td class="ngw-ubnt-mono">' + esc(idTxt) + '</td>' +
            '<td class="ngw-ubnt-mono">' + esc(st.signal_dbm != null ? st.signal_dbm + ' dBm' : '--') + '</td>' +
            '<td class="ngw-ubnt-mono">' + esc(st.noise_floor_dbm != null ? st.noise_floor_dbm + ' dBm' : '--') + '</td>' +
            '<td class="ngw-ubnt-mono">' + esc(formatDistance(st.distance_meters)) + '</td>' +
            '<td class="ngw-ubnt-mono">' + esc(txrx) + '</td>' +
            '<td class="ngw-ubnt-mono">' + esc(formatDuration(st.conn_time_seconds)) + '</td></tr>';
        });
        staBody += '</tbody></table></div>';
      }
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>5. ' + (CFG.isBn ? 'সংযুক্ত স্টেশন তথ্য' : 'Connected Station Information') + '</span>' +
        '<span>' + (d.connected_stations !== null ? (d.connected_stations + ' Station(s)') : '') + '</span></div>' + staBody + '</div>';

      // 6. Ethernet & LAN Traffic
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>6. ' + (CFG.isBn ? 'ইথারনেট ও LAN ট্রাফিক' : 'Ethernet & LAN Traffic') + '</span></div><div class="ngw-ubnt-sec-grid">' +
        secItem('LAN Speed', d.lan_speed_mbps !== null ? (d.lan_speed_mbps + ' Mbps') : 'Not Supported', true) +
        secItem('RX Bytes', formatBytes(d.rx_bytes), true) +
        secItem('TX Bytes', formatBytes(d.tx_bytes), true) +
        secItem('LAN Errors', d.lan_errors !== null ? String(d.lan_errors) : '--', true) +
      '</div></div>';

      // 7. System Resources
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>7. ' + (CFG.isBn ? 'সিস্টেম রিসোর্স' : 'System Resources') + '</span></div><div class="ngw-ubnt-sec-grid">' +
        secItem('CPU Load', d.cpu_percent !== null ? (d.cpu_percent + '%') : 'Not Supported', true) +
        secItem('Memory Usage', d.memory_percent !== null ? (d.memory_percent + '%') : 'Not Supported', true) +
      '</div></div>';

      // 8. Device & Wireless Uptime
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>8. ' + (CFG.isBn ? 'ডিভাইস ও ওয়্যারলেস আপটাইম' : 'Device & Wireless Uptime') + '</span></div><div class="ngw-ubnt-sec-grid">' +
        secItem('Power-On Uptime', formatDuration(d.device_uptime_seconds), true) +
        secItem('Wireless Link Time', formatDuration(d.link_uptime_seconds), true) +
        secItem('Last Connected', formatTs(d.last_connected_at), true) +
        secItem('Last Disconnected', formatTs(d.last_disconnected_at), true) +
        secItem('Last Verified Downtime', formatDuration(d.last_downtime_seconds), true) +
      '</div></div>';

      // 9. Monitoring History
      html += '<div class="ngw-ubnt-sec-card"><div class="ngw-ubnt-sec-head"><span>9. ' + (CFG.isBn ? 'মনিটরিং হিস্ট্রি' : 'Monitoring History') + '</span></div>' +
        renderHistoryListHtml(events) + '</div>';
    }

    els.detBody.innerHTML = html;
    els.detPingBtn.disabled = !d.is_enabled;
    var safeUrl = safeHttpUrl(d.web_url);
    if (safeUrl) {
      els.detWebLink.href = safeUrl;
      els.detWebLink.style.display = 'inline-flex';
    } else {
      els.detWebLink.style.display = 'none';
    }
  }

  function loadDeviceDetails(deviceId, silent) {
    if (!silent) {
      els.detBody.innerHTML = '<div style="padding:18px;font-size:12.5px;color:var(--ubnt-muted);"><i class="fa fa-spinner fa-spin"></i> Loading device telemetry...</div>';
      openModal(els.detailsModal);
    }
    apiGet({ action: 'details', id: deviceId })
      .then(function(res){
        if (res && res.ok && res.device) {
          renderDetailsModal(res.device, res.events || []);
        } else if (!silent) {
          showToast((res && res.error) ? res.error : 'Failed to load details', true);
          closeModal(els.detailsModal);
        }
      })
      .catch(function(){
        if (!silent) {
          showToast('Failed to load device details', true);
          closeModal(els.detailsModal);
        }
      });
  }

  function pingSingleDevice(deviceId) {
    if (state.pingingDeviceId) return;
    state.pingingDeviceId = deviceId;
    render();
    if (els.detPingBtn) els.detPingBtn.disabled = true;

    apiPost('ping_one', { id: deviceId })
      .then(function(res){
        if (!res || !res.ok) {
          showToast((res && res.error) ? res.error : 'Check failed', true);
          return;
        }
        applyListPayload(res);
        if (res.router_connected === false) {
          showConnBanner(res.router_error || 'Router API connection failed.', true);
          showToast(res.router_error || 'Router API connection failed', true);
        } else {
          showConnBanner('');
          if (res.device) {
            var msg = res.device.name + ': ' + (res.device.current_status === 'online'
              ? ('Online (' + (res.device.last_rtt_ms != null ? res.device.last_rtt_ms + ' ms' : 'OK') + ')')
              : 'Offline (100% packet loss)');
            showToast(msg, res.device.current_status === 'offline');
            if (state.detailDeviceId === deviceId && els.detailsModal.classList.contains('is-open')) {
              renderDetailsModal(res.device, res.events || []);
            }
          }
        }
      })
      .catch(function(){ showToast('Check request failed', true); })
      .finally(function(){
        state.pingingDeviceId = null;
        render();
        if (state.detailDeviceId === deviceId && els.detPingBtn) {
          var dev = state.devices.find(function(x){ return x.id === deviceId; });
          els.detPingBtn.disabled = !dev || !dev.is_enabled;
        }
      });
  }

  function toggleDevice(deviceId) {
    apiPost('toggle', { id: deviceId })
      .then(function(res){
        if (res && res.ok) {
          applyListPayload(res);
          showToast(CFG.isBn ? 'ডিভাইস স্ট্যাটাস আপডেট হয়েছে' : 'Device monitoring updated');
        } else {
          showToast((res && res.error) ? res.error : 'Update failed', true);
        }
      })
      .catch(function(){ showToast('Request failed', true); });
  }

  function openDeleteModal(deviceId) {
    var d = state.devices.find(function(x){ return x.id === deviceId; });
    if (!d) return;
    state.deleteDeviceId = d.id;
    els.delName.textContent = d.name;
    els.delIp.textContent = d.ip_address;
    openModal(els.deleteModal);
  }

  /* -------- Central Script Manager UI Helpers -------- */
  function renderScriptModalState() {
    var cfg = state.scriptConfig || { manual_ips: [], snmp_version: '1', installed: false, script_preview: '' };
    if (els.scVer) els.scVer.value = (cfg.snmp_version === '2c') ? '2c' : '1';
    if (els.scComm) {
      els.scComm.value = '';
      els.scComm.placeholder = cfg.has_snmp_community ? '•••••• (Leave blank to keep saved community)' : '115511';
    }
    if (els.scInstallLbl) {
      els.scInstallLbl.textContent = cfg.installed
        ? (CFG.isBn ? 'আপডেট ও ইনস্টল' : 'Update & Install')
        : (CFG.isBn ? 'ইনস্টল স্ক্রিপ্ট' : 'Install Script');
    }
    if (els.scExecStatus) {
      var st = cfg.last_status ? cfg.last_status.toUpperCase() : (cfg.installed ? 'INSTALLED' : 'NOT INSTALLED');
      var syncAt = cfg.last_synced_at ? (' | Last Sync: ' + formatTs(cfg.last_synced_at)) : '';
      els.scExecStatus.textContent = 'Status: ' + st + syncAt + (cfg.last_message ? (' — ' + cfg.last_message) : '');
    }
    if (els.scPreview) {
      els.scPreview.textContent = cfg.script_preview || '# Add manual radio IPs and click Generate Script';
    }

    var ips = Array.isArray(cfg.manual_ips) ? cfg.manual_ips : [];
    if (!els.scIpList) return;
    if (ips.length === 0) {
      els.scIpList.innerHTML = '<div style="padding:12px;font-size:12px;color:var(--ubnt-muted);text-align:center;">' +
        (CFG.isBn ? 'এখনও কোনো ম্যানুয়াল রেডিও IP যোগ করা হয়নি।' : 'No manual radio IPs added yet. Add individual IPs above.') + '</div>';
      return;
    }
    var rows = '';
    ips.forEach(function(item, idx){
      rows += '<div class="ngw-ubnt-ip-item">' +
        '<div style="min-width:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">' +
          '<span class="ngw-ubnt-mono" style="font-weight:700;">' + esc(item.ip) + '</span>' +
          (item.label ? '<span style="color:var(--ubnt-muted);">(' + esc(item.label) + ')</span>' : '') +
        '</div>' +
        '<div style="display:flex;gap:5px;flex-shrink:0;">' +
          '<button type="button" class="ngw-ubnt-btn ngw-gl-raw" style="height:26px;padding:0 8px !important;font-size:11px !important;" data-sc-edit="' + idx + '"><i class="fa fa-pencil"></i></button>' +
          '<button type="button" class="ngw-ubnt-btn ngw-ubnt-btn-danger ngw-gl-raw" style="height:26px;padding:0 8px !important;font-size:11px !important;" data-sc-del="' + idx + '"><i class="fa fa-trash"></i></button>' +
        '</div>' +
      '</div>';
    });
    els.scIpList.innerHTML = rows;
  }

  function openScriptModal() {
    if (els.scriptError) { els.scriptError.classList.remove('is-visible'); els.scriptError.textContent = ''; }
    state.editingManualIpIdx = -1;
    if (els.scNewIp) els.scNewIp.value = '';
    if (els.scNewLabel) els.scNewLabel.value = '';
    openModal(els.scriptModal);
    apiGet({ action: 'script_get' })
      .then(function(res){
        if (res && res.ok && res.script_config) {
          state.scriptConfig = res.script_config;
          state.registeredRadioIps = Array.isArray(res.registered_radio_ips) ? res.registered_radio_ips : [];
          renderScriptModalState();
        } else {
          showToast((res && res.error) ? res.error : 'Failed to load script config', true);
        }
      })
      .catch(function(){ showToast('Failed to load script config', true); });
  }

  function submitScriptAction(actionName, buttonsToLock) {
    if (els.scriptError) { els.scriptError.classList.remove('is-visible'); els.scriptError.textContent = ''; }
    var payload = {
      manual_ips_json: JSON.stringify(state.scriptConfig.manual_ips || []),
      snmp_version: els.scVer ? els.scVer.value : '1'
    };
    if (els.scComm && els.scComm.value.trim() !== '') {
      payload.common_snmp_community = els.scComm.value.trim();
    }
    (buttonsToLock || []).forEach(function(b){ if (b) b.disabled = true; });
    return apiPost(actionName, payload)
      .then(function(res){
        if (!res || !res.ok) {
          var err = (res && res.error) ? res.error : 'Script operation failed.';
          if (els.scriptError) {
            els.scriptError.textContent = err;
            els.scriptError.classList.add('is-visible');
          }
          showToast(err, true);
          return null;
        }
        if (res.script_config) {
          state.scriptConfig = res.script_config;
          renderScriptModalState();
        }
        if (Array.isArray(res.devices)) {
          applyListPayload(res);
        }
        if (res.router_connected === false) {
          showConnBanner(res.router_error || 'Router API connection failed.', true);
        } else if (actionName === 'script_install' || actionName === 'script_update' || actionName === 'script_sync') {
          showConnBanner('');
        }
        if (res.script_config && res.script_config.last_message) {
          showToast(res.script_config.last_message);
        }
        return res;
      })
      .catch(function(){
        showToast('Network error during script operation', true);
        return null;
      })
      .finally(function(){
        (buttonsToLock || []).forEach(function(b){ if (b) b.disabled = false; });
      });
  }

  // Event Bindings
  if (els.addBtn) els.addBtn.addEventListener('click', openAddModal);
  if (els.emptyAddBtn) els.emptyAddBtn.addEventListener('click', openAddModal);
  if (els.refreshBtn) els.refreshBtn.addEventListener('click', function(){ runOnDemandRefresh(true); });
  if (els.retryConnBtn) els.retryConnBtn.addEventListener('click', function(){ runOnDemandRefresh(true); });
  if (els.scriptBtn) els.scriptBtn.addEventListener('click', openScriptModal);
  if (els.fieldCategory) els.fieldCategory.addEventListener('change', syncFormCategoryUI);

  if (els.searchInput) {
    els.searchInput.addEventListener('input', function(){
      state.search = this.value || '';
      render();
    });
  }

  if (els.resetFilterBtn) {
    els.resetFilterBtn.addEventListener('click', function(){
      state.filter = 'all';
      render();
    });
  }

  if (els.kpiFilters) {
    els.kpiFilters.addEventListener('click', function(e){
      var card = e.target.closest('[data-kpi-filter]');
      if (!card) return;
      var nextFilter = card.getAttribute('data-kpi-filter') || 'all';
      state.filter = (state.filter === nextFilter) ? 'all' : nextFilter;
      render();
    });
  }

  if (els.fieldScheme) {
    els.fieldScheme.addEventListener('change', function(){
      if (this.value === 'https' && els.fieldPort.value === '80') els.fieldPort.value = '443';
      if (this.value === 'http' && els.fieldPort.value === '443') els.fieldPort.value = '80';
    });
  }

  if (els.deviceForm) {
    els.deviceForm.addEventListener('submit', function(e){
      e.preventDefault();
      var idVal = els.fieldId.value.trim();
      var catVal = els.fieldCategory ? els.fieldCategory.value : 'radio_link';
      var nameVal = els.fieldName.value.trim();
      var ipVal = els.fieldIp.value.trim();
      var descVal = els.fieldDesc.value.trim();
      var schemeVal = els.fieldScheme.value;
      var portVal = els.fieldPort.value;

      if (!nameVal) {
        els.formError.textContent = CFG.isBn ? 'ডিভাইসের নাম দিন।' : 'Device Name is required.';
        els.formError.classList.add('is-visible');
        return;
      }
      if (!/^(?:25[0-5]|2[0-4]\d|1?\d?\d)(?:\.(?:25[0-5]|2[0-4]\d|1?\d?\d)){3}$/.test(ipVal)) {
        els.formError.textContent = CFG.isBn ? 'সঠিক Static IPv4 অ্যাড্রেস দিন (যেমন 192.168.10.205)।' : 'Please enter a valid IPv4 address (e.g. 192.168.10.205).';
        els.formError.classList.add('is-visible');
        return;
      }

      els.formError.classList.remove('is-visible');
      els.formSubmitBtn.disabled = true;

      var payload = {
        category: catVal,
        name: nameVal,
        ip_address: ipVal,
        description: descVal,
        web_scheme: schemeVal,
        web_port: portVal
      };
      if (catVal !== 'ap') {
        var snmpVal = els.fieldSnmp ? els.fieldSnmp.value.trim() : '';
        if (snmpVal !== '') payload.snmp_community = snmpVal;
        else if (!idVal) payload.snmp_community = '115511';
        payload.snmp_version = els.fieldSnmpVer ? els.fieldSnmpVer.value : '1';
        payload.manual_model = els.fieldManualModel ? els.fieldManualModel.value.trim() : '';
      }
      if (idVal) payload.id = idVal;

      apiPost(idVal ? 'edit' : 'add', payload)
        .then(function(res){
          if (res && res.ok) {
            applyListPayload(res);
            closeModal(els.formModal);
            showToast(idVal ? (CFG.isBn ? 'ডিভাইস আপডেট হয়েছে' : 'Device updated') : (CFG.isBn ? 'ডিভাইস সংরক্ষিত হয়েছে' : 'Device added'));
            if (!idVal && res.created_id) {
              pingSingleDevice(res.created_id);
            }
          } else {
            els.formError.textContent = (res && res.error) ? res.error : 'Failed to save device.';
            els.formError.classList.add('is-visible');
          }
        })
        .catch(function(){
          els.formError.textContent = 'Network error while saving device.';
          els.formError.classList.add('is-visible');
        })
        .finally(function(){ els.formSubmitBtn.disabled = false; });
    });
  }

  // Script modal manual IP CRUD
  if (els.scAddIpBtn) {
    els.scAddIpBtn.addEventListener('click', function(){
      var ip = els.scNewIp ? els.scNewIp.value.trim() : '';
      var lbl = els.scNewLabel ? els.scNewLabel.value.trim() : '';
      if (!/^(?:25[0-5]|2[0-4]\d|1?\d?\d)(?:\.(?:25[0-5]|2[0-4]\d|1?\d?\d)){3}$/.test(ip)) {
        if (els.scriptError) {
          els.scriptError.textContent = CFG.isBn ? 'সঠিক IPv4 অ্যাড্রেস দিন।' : 'Please enter a valid IPv4 address.';
          els.scriptError.classList.add('is-visible');
        }
        return;
      }
      if (els.scriptError) els.scriptError.classList.remove('is-visible');
      var list = Array.isArray(state.scriptConfig.manual_ips) ? state.scriptConfig.manual_ips.slice() : [];
      var dupIdx = list.findIndex(function(x){ return x.ip === ip; });
      if (state.editingManualIpIdx >= 0 && state.editingManualIpIdx < list.length) {
        if (dupIdx !== -1 && dupIdx !== state.editingManualIpIdx) {
          showToast('Duplicate IP in list', true);
          return;
        }
        list[state.editingManualIpIdx] = { ip: ip, label: lbl, enabled: true };
        state.editingManualIpIdx = -1;
      } else {
        if (dupIdx !== -1) {
          list[dupIdx].label = lbl || list[dupIdx].label;
        } else {
          list.push({ ip: ip, label: lbl, enabled: true });
        }
      }
      state.scriptConfig.manual_ips = list;
      if (els.scNewIp) els.scNewIp.value = '';
      if (els.scNewLabel) els.scNewLabel.value = '';
      submitScriptAction('script_save', [els.scAddIpBtn]);
    });
  }

  if (els.scIpList) {
    els.scIpList.addEventListener('click', function(e){
      var editBtn = e.target.closest('[data-sc-edit]');
      if (editBtn) {
        var idx = parseInt(editBtn.getAttribute('data-sc-edit'), 10);
        var item = state.scriptConfig.manual_ips[idx];
        if (item) {
          state.editingManualIpIdx = idx;
          if (els.scNewIp) { els.scNewIp.value = item.ip; els.scNewIp.focus(); }
          if (els.scNewLabel) els.scNewLabel.value = item.label || '';
        }
        return;
      }
      var delBtn = e.target.closest('[data-sc-del]');
      if (delBtn) {
        var dIdx = parseInt(delBtn.getAttribute('data-sc-del'), 10);
        var list = (state.scriptConfig.manual_ips || []).slice();
        list.splice(dIdx, 1);
        state.scriptConfig.manual_ips = list;
        state.editingManualIpIdx = -1;
        submitScriptAction('script_save', []);
      }
    });
  }

  if (els.scImportBtn) {
    els.scImportBtn.addEventListener('click', function(){
      var list = (state.scriptConfig.manual_ips || []).slice();
      var added = 0;
      state.devices.forEach(function(d){
        if (d.category === 'radio_link' && !list.some(function(x){ return x.ip === d.ip_address; })) {
          list.push({ ip: d.ip_address, label: d.name, enabled: true });
          added++;
        }
      });
      state.scriptConfig.manual_ips = list;
      if (added > 0) {
        submitScriptAction('script_save', [els.scImportBtn]);
      } else {
        showToast(CFG.isBn ? 'সব রেডিও লিংক IP ইতোমধ্যে তালিকায় আছে' : 'All registered radio IPs are already in the list');
      }
    });
  }

  function copyScriptToClipboard() {
    var txt = els.scPreview ? (els.scPreview.textContent || '') : '';
    if (!txt || txt === '--') {
      showToast(CFG.isBn ? 'প্রথমে Generate Script করুন।' : 'Click Generate Script first.', true);
      return;
    }
    var typedComm = els.scComm ? els.scComm.value.trim() : '';
    var hasMasked = txt.indexOf('***MASKED***') !== -1;
    var clipText = txt;
    if (typedComm !== '' && hasMasked) {
      var escComm = typedComm.replace(/\\/g, '\\\\').replace(/"/g, '\\"').replace(/\$/g, '\\$');
      clipText = txt.replace('***MASKED***', escComm);
      hasMasked = false;
    }

    function doneMsg(ok) {
      if (!ok) {
        showToast(CFG.isBn ? 'কপি করা যায়নি, প্রিভিউ বক্স থেকে ম্যানুয়ালি কপি করুন।' : 'Copy failed. Please copy from the preview box manually.', true);
        return;
      }
      if (hasMasked) {
        showToast(CFG.isBn ? 'স্ক্রিপ্ট কপি হয়েছে! টার্মিনালে পেস্ট করার আগে ***MASKED*** এর জায়গায় কমিউনিটি দিন (অথবা Install Script চাপুন)।' : 'Copied! Replace ***MASKED*** with your SNMP community before pasting in terminal (or click Install Script).');
      } else {
        showToast(CFG.isBn ? 'সম্পূর্ণ স্ক্রিপ্ট ক্লিপবোর্ডে কপি হয়েছে! MikroTik Terminal-এ পেস্ট করুন।' : 'Script copied to clipboard! Paste in MikroTik Terminal.');
      }
    }

    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      navigator.clipboard.writeText(clipText).then(function(){ doneMsg(true); }).catch(function(){ fallbackCopy(); });
    } else {
      fallbackCopy();
    }

    function fallbackCopy() {
      try {
        var ta = document.createElement('textarea');
        ta.value = clipText;
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        var ok = document.execCommand('copy');
        document.body.removeChild(ta);
        doneMsg(!!ok);
      } catch (e) {
        doneMsg(false);
      }
    }
  }

  if (els.scGenBtn) els.scGenBtn.addEventListener('click', function(){ submitScriptAction('script_generate', [els.scGenBtn, els.scInstallBtn]); });
  if (els.scCopyBtn) els.scCopyBtn.addEventListener('click', copyScriptToClipboard);
  if (els.scInstallBtn) els.scInstallBtn.addEventListener('click', function(){
    var act = state.scriptConfig.installed ? 'script_update' : 'script_install';
    submitScriptAction(act, [els.scInstallBtn, els.scGenBtn, els.scSyncBtn]);
  });
  if (els.scSyncBtn) els.scSyncBtn.addEventListener('click', function(){ submitScriptAction('script_sync', [els.scSyncBtn, els.scInstallBtn]); });

  if (els.confirmDeleteBtn) {
    els.confirmDeleteBtn.addEventListener('click', function(){
      if (!state.deleteDeviceId) return;
      var delId = state.deleteDeviceId;
      els.confirmDeleteBtn.disabled = true;
      apiPost('delete', { id: delId })
        .then(function(res){
          if (res && res.ok) {
            applyListPayload(res);
            closeModal(els.deleteModal);
            showToast(CFG.isBn ? 'ডিভাইস মুছে ফেলা হয়েছে' : 'Device deleted');
          } else {
            showToast((res && res.error) ? res.error : 'Delete failed', true);
          }
        })
        .catch(function(){ showToast('Delete request failed', true); })
        .finally(function(){ els.confirmDeleteBtn.disabled = false; state.deleteDeviceId = null; });
    });
  }

  if (els.detPingBtn) {
    els.detPingBtn.addEventListener('click', function(){
      if (state.detailDeviceId) pingSingleDevice(state.detailDeviceId);
    });
  }

  function handleMenuToggleClick(e) {
    var toggleBtn = e.target.closest('[data-ubnt-menu-toggle]');
    if (!toggleBtn) return;
    e.preventDefault();
    e.stopPropagation();
    var id = parseInt(toggleBtn.getAttribute('data-id'), 10);
    if (id) openActionMenu(id, toggleBtn);
  }
  if (els.tableBody) els.tableBody.addEventListener('click', handleMenuToggleClick);
  if (els.mobileCards) els.mobileCards.addEventListener('click', handleMenuToggleClick);

  if (els.actionMenu) {
    els.actionMenu.addEventListener('click', function(e){
      var item = e.target.closest('[data-act]');
      if (!item || item.disabled) return;
      var act = item.getAttribute('data-act');
      if (act === 'web') { closeActionMenu(); return; }
      e.preventDefault();
      var id = parseInt(item.getAttribute('data-id'), 10);
      closeActionMenu();
      if (!id) return;
      if (act === 'details') loadDeviceDetails(id, false);
      else if (act === 'ping') pingSingleDevice(id);
      else if (act === 'edit') openEditModal(id);
      else if (act === 'toggle') toggleDevice(id);
      else if (act === 'delete') openDeleteModal(id);
    });
  }

  document.addEventListener('click', function(e){
    if (state.openMenuDeviceId !== null) {
      if (!e.target.closest || (!e.target.closest('#ubntActionMenu') && !e.target.closest('[data-ubnt-menu-toggle]'))) {
        closeActionMenu();
      }
    }
    var closeBtn = e.target.closest('[data-close-modal]');
    if (closeBtn) {
      closeModal(document.getElementById(closeBtn.getAttribute('data-close-modal')));
      return;
    }
    if (e.target && e.target.classList && e.target.classList.contains('ngw-ubnt-modal-backdrop')) {
      closeModal(e.target);
    }
  });

  window.addEventListener('scroll', function(e){
    if (state.openMenuDeviceId === null) return;
    if (e.target && e.target.closest && e.target.closest('#ubntActionMenu')) return;
    closeActionMenu();
  }, true);
  window.addEventListener('resize', function(){
    if (state.openMenuDeviceId !== null) closeActionMenu();
  });

  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') {
      closeActionMenu();
      closeModal(els.formModal);
      closeModal(els.detailsModal);
      closeModal(els.scriptModal);
      closeModal(els.deleteModal);
    }
  });

  window.addEventListener('beforeunload', function(){ state.pageAlive = false; });

  // Strict On-Demand Boot: load saved devices, then trigger 1 initial check if enabled devices exist
  loadInitialList();
})();
</script>
