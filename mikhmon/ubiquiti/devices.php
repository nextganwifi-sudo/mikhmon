<?php
/*
 * NextGan WiFi Solution — Device Management (Radio Link & Access Point Monitoring)
 * Matches existing Dark Navy / Blue-Cyan / Glass design across all 4 UIs & 5 themes.
 */

if (!isset($_SESSION['mikhmon'])) {
    header("Location:../admin.php?id=login");
    exit;
}

$ubntSession = isset($session) ? (string)$session : '';
$ubntCsrf = function_exists('ngwCsrfToken') ? ngwCsrfToken('ngw_ubiquiti_csrf') : '';
$ubntCanManage = function_exists('hasResellerPermission') ? hasResellerPermission('manage_ubiquiti_devices') : true;
$ubntIsBn = (isset($langid) && $langid === 'bn');
?>

<style>
/* Device Management (Radio Link & AP) — Theme-Aware Scoped Styles */
.ngw-ubnt-wrap {
  --ubnt-bg: rgba(15, 23, 42, 0.72);
  --ubnt-surface: rgba(15, 23, 42, 0.84);
  --ubnt-surface-2: rgba(30, 41, 59, 0.62);
  --ubnt-border: rgba(148, 163, 184, 0.18);
  --ubnt-border-strong: rgba(56, 189, 248, 0.38);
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

/* Minimal Clean Header */
.ngw-ubnt-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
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

.ngw-ubnt-btn:hover {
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

.ngw-ubnt-btn-primary:hover {
  background: linear-gradient(135deg, #0ea5e9, #1d4ed8) !important;
  color: #ffffff !important;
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
.ngw-ubnt-btn-danger:hover {
  background: #dc2626 !important;
  color: #ffffff !important;
}

/* Router Disconnect Banner */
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
.ngw-ubnt-banner.is-visible {
  display: flex;
}
.ngw-ubnt-banner-msg {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  flex: 1 1 240px;
}

/* 5 Clickable KPI Filter Cards */
.ngw-ubnt-kpis {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 9px;
  margin-bottom: 10px;
}

.ngw-ubnt-kpi {
  width: 100%;
  display: flex !important;
  align-items: center !important;
  justify-content: space-between !important;
  gap: 8px;
  padding: 11px 13px !important;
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

.ngw-ubnt-kpi:hover {
  border-color: var(--ubnt-border-strong) !important;
}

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

.ngw-ubnt-kpi-info {
  min-width: 0;
}

.ngw-ubnt-kpi-label {
  font-size: 10.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.035em;
  color: var(--ubnt-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ngw-ubnt-kpi-value {
  margin-top: 3px;
  font-size: 21px;
  font-weight: 800;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
  color: var(--ubnt-text);
}

.ngw-ubnt-kpi-icon {
  width: 34px;
  height: 34px;
  border-radius: 9px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 14px;
  flex-shrink: 0;
}

.ngw-ubnt-kpi.kpi-total .ngw-ubnt-kpi-icon {
  background: rgba(14, 165, 233, 0.14);
  color: #38bdf8;
  border: 1px solid rgba(56, 189, 248, 0.28);
}
.ngw-ubnt-kpi.kpi-online .ngw-ubnt-kpi-value { color: var(--ubnt-green); }
.ngw-ubnt-kpi.kpi-online .ngw-ubnt-kpi-icon {
  background: var(--ubnt-green-bg);
  color: var(--ubnt-green);
  border: 1px solid var(--ubnt-green-bd);
}
.ngw-ubnt-kpi.kpi-offline .ngw-ubnt-kpi-value { color: var(--ubnt-red); }
.ngw-ubnt-kpi.kpi-offline .ngw-ubnt-kpi-icon {
  background: var(--ubnt-red-bg);
  color: var(--ubnt-red);
  border: 1px solid var(--ubnt-red-bd);
}
.ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-value { color: #c084fc; }
body[data-ngw-theme="light"] .ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-value,
body.light .ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-value { color: #7e22ce; }
.ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-icon {
  background: var(--ubnt-purple-bg);
  color: #c084fc;
  border: 1px solid var(--ubnt-purple-bd);
}
body[data-ngw-theme="light"] .ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-icon,
body.light .ngw-ubnt-kpi.kpi-radio .ngw-ubnt-kpi-icon { color: #7e22ce; }

.ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-value { color: #2dd4bf; }
body[data-ngw-theme="light"] .ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-value,
body.light .ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-value { color: #0f766e; }
.ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-icon {
  background: var(--ubnt-teal-bg);
  color: #2dd4bf;
  border: 1px solid var(--ubnt-teal-bd);
}
body[data-ngw-theme="light"] .ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-icon,
body.light .ngw-ubnt-kpi.kpi-ap .ngw-ubnt-kpi-icon { color: #0f766e; }

/* Main Panel (Compact Search + Add Toolbar + Table) */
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
  flex-wrap: nowrap;
  align-items: center;
  justify-content: flex-start;
  gap: 8px;
  padding: 10px 12px;
  border-bottom: 1px solid var(--ubnt-border);
}

.ngw-ubnt-search-wrap {
  position: relative;
  flex: 0 1 250px;
  min-width: 0;
  width: 250px;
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

.ngw-ubnt-search-wrap input:focus {
  border-color: var(--ubnt-accent) !important;
  outline: none !important;
}

.ngw-ubnt-add-compact {
  height: 32px !important;
  padding: 0 11px !important;
  font-size: 12px !important;
}

/* Desktop Table */
.ngw-ubnt-table-wrap {
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.ngw-ubnt-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}

.ngw-ubnt-table th {
  text-align: left;
  padding: 10px 14px;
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
  padding: 10px 14px;
  border-bottom: 1px solid var(--ubnt-border);
  vertical-align: middle;
  color: var(--ubnt-text);
}

.ngw-ubnt-table tbody tr:last-child td {
  border-bottom: none;
}

.ngw-ubnt-table tbody tr:hover {
  background: var(--ubnt-row-hover);
}

.ngw-ubnt-dev-title-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
}

.ngw-ubnt-dev-name {
  font-weight: 700;
  color: var(--ubnt-text);
  line-height: 1.3;
}

.ngw-ubnt-cat-chip {
  display: inline-flex;
  align-items: center;
  padding: 1px 6px;
  border-radius: 5px;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.02em;
  line-height: 1.45;
  white-space: nowrap;
}
.ngw-ubnt-cat-chip.cat-radio_link {
  background: var(--ubnt-purple-bg);
  border: 1px solid var(--ubnt-purple-bd);
  color: #d8b4fe;
}
body[data-ngw-theme="light"] .ngw-ubnt-cat-chip.cat-radio_link,
body.light .ngw-ubnt-cat-chip.cat-radio_link { color: #7e22ce; }

.ngw-ubnt-cat-chip.cat-ap {
  background: var(--ubnt-teal-bg);
  border: 1px solid var(--ubnt-teal-bd);
  color: #5eead4;
}
body[data-ngw-theme="light"] .ngw-ubnt-cat-chip.cat-ap,
body.light .ngw-ubnt-cat-chip.cat-ap { color: #0f766e; }

.ngw-ubnt-dev-desc {
  margin-top: 2px;
  font-size: 11.5px;
  color: var(--ubnt-muted);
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

.ngw-ubnt-status-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex-shrink: 0;
}

.ngw-ubnt-status-badge.st-online {
  background: var(--ubnt-green-bg);
  border: 1px solid var(--ubnt-green-bd);
  color: #4ade80;
}
body[data-ngw-theme="light"] .ngw-ubnt-status-badge.st-online,
body.light .ngw-ubnt-status-badge.st-online { color: #15803d; }
.ngw-ubnt-status-badge.st-online .ngw-ubnt-status-dot { background: var(--ubnt-green); }

.ngw-ubnt-status-badge.st-retrying {
  background: var(--ubnt-amber-bg);
  border: 1px solid var(--ubnt-amber-bd);
  color: #fbbf24;
}
body[data-ngw-theme="light"] .ngw-ubnt-status-badge.st-retrying,
body.light .ngw-ubnt-status-badge.st-retrying { color: #b45309; }
.ngw-ubnt-status-badge.st-retrying .ngw-ubnt-status-dot { background: var(--ubnt-amber); }

.ngw-ubnt-status-badge.st-offline {
  background: var(--ubnt-red-bg);
  border: 1px solid var(--ubnt-red-bd);
  color: #f87171;
}
body[data-ngw-theme="light"] .ngw-ubnt-status-badge.st-offline,
body.light .ngw-ubnt-status-badge.st-offline { color: #b91c1c; }
.ngw-ubnt-status-badge.st-offline .ngw-ubnt-status-dot { background: var(--ubnt-red); }

.ngw-ubnt-status-badge.st-disabled,
.ngw-ubnt-status-badge.st-unknown {
  background: var(--ubnt-gray-bg);
  border: 1px solid var(--ubnt-gray-bd);
  color: var(--ubnt-muted);
}
.ngw-ubnt-status-badge.st-disabled .ngw-ubnt-status-dot,
.ngw-ubnt-status-badge.st-unknown .ngw-ubnt-status-dot { background: var(--ubnt-muted); }

.ngw-ubnt-lat-good { color: #4ade80; font-weight: 700; }
.ngw-ubnt-lat-warn { color: #fbbf24; font-weight: 700; }
.ngw-ubnt-lat-bad { color: #f87171; font-weight: 700; }
.ngw-ubnt-lat-muted { color: var(--ubnt-muted); }
body[data-ngw-theme="light"] .ngw-ubnt-lat-good,
body.light .ngw-ubnt-lat-good { color: #15803d; }
body[data-ngw-theme="light"] .ngw-ubnt-lat-warn,
body.light .ngw-ubnt-lat-warn { color: #b45309; }
body[data-ngw-theme="light"] .ngw-ubnt-lat-bad,
body.light .ngw-ubnt-lat-bad { color: #b91c1c; }

.ngw-ubnt-time-cell {
  font-size: 12px;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
  color: var(--ubnt-text);
}

.ngw-ubnt-time-sub {
  display: block;
  font-size: 11px;
  color: var(--ubnt-muted);
  margin-top: 2px;
}

/* Three-Dot Action Trigger & Portaled Dropdown Menu */
.ngw-ubnt-actions {
  display: inline-flex;
  align-items: center;
  justify-content: flex-end;
  position: relative;
  white-space: nowrap;
}

.ngw-ubnt-dots-btn {
  width: 32px;
  height: 32px;
  padding: 0 !important;
  border-radius: 8px !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  border: 1px solid var(--ubnt-border) !important;
  background: var(--ubnt-surface-2) !important;
  color: var(--ubnt-text) !important;
  font-size: 14px !important;
  line-height: 1 !important;
  cursor: pointer !important;
  text-decoration: none !important;
  box-shadow: none !important;
  transform: none !important;
  transition: background 0.14s ease, border-color 0.14s ease, color 0.14s ease;
}

.ngw-ubnt-dots-btn:hover,
.ngw-ubnt-dots-btn.is-open {
  border-color: var(--ubnt-border-strong) !important;
  background: rgba(14, 165, 233, 0.18) !important;
  color: #38bdf8 !important;
}
body[data-ngw-theme="light"] .ngw-ubnt-dots-btn:hover,
body[data-ngw-theme="light"] .ngw-ubnt-dots-btn.is-open,
body.light .ngw-ubnt-dots-btn:hover,
body.light .ngw-ubnt-dots-btn.is-open {
  color: #0284c7 !important;
  background: rgba(14, 165, 233, 0.12) !important;
}

/* Portaled Floating Three-Dot Dropdown (attached to document.body) */
.ngw-ubnt-dropdown {
  position: fixed;
  top: -9999px;
  left: -9999px;
  z-index: 2147483050;
  min-width: 196px;
  max-width: calc(100vw - 16px);
  padding: 6px;
  border-radius: 11px;
  background: #0f172a;
  color: #f1f5f9;
  border: 1px solid rgba(148, 163, 184, 0.26);
  box-shadow: 0 18px 44px rgba(2, 6, 23, 0.56), 0 0 0 1px rgba(255, 255, 255, 0.04) inset;
  display: none;
  flex-direction: column;
  gap: 2px;
  box-sizing: border-box;
  font-family: inherit;
}
.ngw-ubnt-dropdown.is-open {
  display: flex;
}

body[data-ngw-theme="light"] .ngw-ubnt-dropdown,
body.light .ngw-ubnt-dropdown {
  background: #ffffff;
  color: #0f172a;
  border-color: rgba(15, 23, 42, 0.14);
  box-shadow: 0 16px 38px rgba(15, 23, 42, 0.16), 0 2px 6px rgba(15, 23, 42, 0.08);
}

body[data-ngw-ui="aurora"] .ngw-ubnt-dropdown {
  background: rgba(15, 23, 42, 0.86);
  border-color: rgba(255, 255, 255, 0.22);
  backdrop-filter: blur(22px) saturate(180%);
  -webkit-backdrop-filter: blur(22px) saturate(180%);
  box-shadow: 0 22px 50px rgba(0, 0, 0, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.18);
}
body[data-ngw-ui="aurora"][data-ngw-theme="light"] .ngw-ubnt-dropdown {
  background: rgba(255, 255, 255, 0.90);
  color: #0f172a;
  border-color: rgba(15, 23, 42, 0.15);
  box-shadow: 0 18px 42px rgba(15, 23, 42, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.8);
}

.ngw-ubnt-dd-item {
  width: 100%;
  display: flex !important;
  align-items: center !important;
  gap: 9px !important;
  padding: 8px 10px !important;
  margin: 0 !important;
  border: 0 !important;
  border-radius: 7px !important;
  background: transparent !important;
  color: inherit !important;
  font-size: 12.5px !important;
  font-weight: 600 !important;
  line-height: 1.25 !important;
  text-align: left !important;
  text-decoration: none !important;
  cursor: pointer !important;
  box-shadow: none !important;
  transform: none !important;
  white-space: nowrap;
  box-sizing: border-box !important;
  transition: background 0.12s ease, color 0.12s ease;
}
.ngw-ubnt-dd-item i {
  width: 15px;
  text-align: center;
  font-size: 12.5px;
  opacity: 0.9;
  flex-shrink: 0;
}
.ngw-ubnt-dd-item:hover:not(:disabled) {
  background: rgba(14, 165, 233, 0.16) !important;
  color: #38bdf8 !important;
}
body[data-ngw-theme="light"] .ngw-ubnt-dd-item:hover:not(:disabled),
body.light .ngw-ubnt-dd-item:hover:not(:disabled) {
  background: rgba(14, 165, 233, 0.12) !important;
  color: #0284c7 !important;
}
.ngw-ubnt-dd-item:disabled {
  opacity: 0.44 !important;
  cursor: not-allowed !important;
}
.ngw-ubnt-dd-item.is-success { color: #4ade80 !important; }
body[data-ngw-theme="light"] .ngw-ubnt-dd-item.is-success,
body.light .ngw-ubnt-dd-item.is-success { color: #15803d !important; }
.ngw-ubnt-dd-item.is-success:hover:not(:disabled) {
  background: rgba(34, 197, 94, 0.16) !important;
  color: #4ade80 !important;
}
body[data-ngw-theme="light"] .ngw-ubnt-dd-item.is-success:hover:not(:disabled),
body.light .ngw-ubnt-dd-item.is-success:hover:not(:disabled) {
  background: rgba(34, 197, 94, 0.14) !important;
  color: #15803d !important;
}
.ngw-ubnt-dd-item.is-danger { color: #f87171 !important; }
body[data-ngw-theme="light"] .ngw-ubnt-dd-item.is-danger,
body.light .ngw-ubnt-dd-item.is-danger { color: #dc2626 !important; }
.ngw-ubnt-dd-item.is-danger:hover:not(:disabled) {
  background: rgba(239, 68, 68, 0.16) !important;
  color: #fca5a5 !important;
}
body[data-ngw-theme="light"] .ngw-ubnt-dd-item.is-danger:hover:not(:disabled),
body.light .ngw-ubnt-dd-item.is-danger:hover:not(:disabled) {
  background: rgba(239, 68, 68, 0.12) !important;
  color: #b91c1c !important;
}

.ngw-ubnt-dd-sep {
  height: 1px;
  margin: 4px 6px;
  background: rgba(148, 163, 184, 0.2);
}
body[data-ngw-theme="light"] .ngw-ubnt-dd-sep,
body.light .ngw-ubnt-dd-sep {
  background: rgba(15, 23, 42, 0.1);
}

/* Mobile Card List (hidden on desktop) */
.ngw-ubnt-cards {
  display: none;
  padding: 10px;
  gap: 10px;
  flex-direction: column;
}

.ngw-ubnt-card {
  border-radius: 10px;
  border: 1px solid var(--ubnt-border);
  background: var(--ubnt-surface-2);
  padding: 11px;
  min-width: 0;
  box-sizing: border-box;
}

.ngw-ubnt-card-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px;
  min-width: 0;
}

.ngw-ubnt-card-top-right {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  flex-shrink: 0;
}

.ngw-ubnt-card-meta {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin-top: 9px;
  padding-top: 8px;
  border-top: 1px solid var(--ubnt-border);
  font-size: 11.5px;
}

.ngw-ubnt-card-meta > div {
  min-width: 0;
  overflow-wrap: anywhere;
}

.ngw-ubnt-card-meta-lbl {
  color: var(--ubnt-muted);
  font-size: 10px;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Empty & Loading States */
.ngw-ubnt-empty {
  padding: 36px 18px;
  text-align: center;
  color: var(--ubnt-muted);
}

.ngw-ubnt-empty-icon {
  width: 50px;
  height: 50px;
  margin: 0 auto 12px;
  border-radius: 13px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 20px;
  background: rgba(14, 165, 233, 0.12);
  border: 1px solid var(--ubnt-border-strong);
  color: #38bdf8;
}

.ngw-ubnt-empty h4 {
  margin: 0 0 6px;
  font-size: 14.5px;
  color: var(--ubnt-text);
}

.ngw-ubnt-empty p {
  margin: 0 auto 14px;
  max-width: 420px;
  font-size: 12.5px;
  line-height: 1.5;
}

.ngw-ubnt-skeleton-row td { padding: 13px 14px; }
.ngw-ubnt-skel {
  height: 13px;
  border-radius: 5px;
  background: linear-gradient(90deg, rgba(148,163,184,0.12) 25%, rgba(148,163,184,0.24) 50%, rgba(148,163,184,0.12) 75%);
  background-size: 200% 100%;
  animation: ngwUbntShimmer 1.3s infinite;
}
@keyframes ngwUbntShimmer {
  0% { background-position: 200% 0; }
  100% { background-position: -200% 0; }
}

/* Portaled Modals */
.ngw-ubnt-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 2147483000;
  display: none;
  align-items: center;
  justify-content: center;
  padding: 16px;
  background: rgba(2, 6, 23, 0.74);
  backdrop-filter: blur(6px);
  -webkit-backdrop-filter: blur(6px);
  box-sizing: border-box;
}
.ngw-ubnt-modal-backdrop.is-open { display: flex; }

.ngw-ubnt-modal {
  width: 100%;
  max-width: 480px;
  max-height: calc(100vh - 32px);
  display: flex;
  flex-direction: column;
  border-radius: 14px;
  background: #0f172a;
  color: #f1f5f9;
  border: 1px solid rgba(148, 163, 184, 0.24);
  box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
  overflow: hidden;
  box-sizing: border-box;
}
.ngw-ubnt-modal.is-wide { max-width: 700px; }

body[data-ngw-theme="light"] .ngw-ubnt-modal,
body.light .ngw-ubnt-modal {
  background: #ffffff;
  color: #0f172a;
  border-color: rgba(15, 23, 42, 0.14);
}
body[data-ngw-ui="aurora"] .ngw-ubnt-modal {
  background: rgba(15, 23, 42, 0.88);
  border-color: rgba(255, 255, 255, 0.2);
  backdrop-filter: blur(22px) saturate(175%);
  -webkit-backdrop-filter: blur(22px) saturate(175%);
}
body[data-ngw-ui="aurora"][data-ngw-theme="light"] .ngw-ubnt-modal {
  background: rgba(255, 255, 255, 0.92);
  color: #0f172a;
  border-color: rgba(15, 23, 42, 0.15);
}

.ngw-ubnt-modal-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 13px 17px;
  border-bottom: 1px solid rgba(148, 163, 184, 0.18);
}
.ngw-ubnt-modal-head h3 {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
  display: flex;
  align-items: center;
  gap: 8px;
}

.ngw-ubnt-modal-close {
  width: 30px;
  height: 30px;
  border-radius: 8px;
  border: 1px solid rgba(148, 163, 184, 0.22);
  background: transparent;
  color: inherit;
  font-size: 15px;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.ngw-ubnt-modal-close:hover { background: rgba(148, 163, 184, 0.16); }

.ngw-ubnt-modal-body {
  padding: 15px 17px;
  overflow-y: auto;
  flex: 1 1 auto;
}

.ngw-ubnt-modal-foot {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  padding: 11px 17px;
  border-top: 1px solid rgba(148, 163, 184, 0.18);
  background: rgba(15, 23, 42, 0.35);
}
body[data-ngw-theme="light"] .ngw-ubnt-modal-foot,
body.light .ngw-ubnt-modal-foot { background: #f8fafc; }

.ngw-ubnt-field { margin-bottom: 12px; }
.ngw-ubnt-field:last-child { margin-bottom: 0; }
.ngw-ubnt-field label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  margin-bottom: 5px;
  color: #cbd5e1;
}
body[data-ngw-theme="light"] .ngw-ubnt-field label,
body.light .ngw-ubnt-field label { color: #334155; }

.ngw-ubnt-field input,
.ngw-ubnt-field textarea,
.ngw-ubnt-field select {
  width: 100%;
  padding: 8px 11px !important;
  border-radius: 8px !important;
  border: 1px solid rgba(148, 163, 184, 0.26) !important;
  background: rgba(30, 41, 59, 0.72) !important;
  color: #f8fafc !important;
  font-size: 13px !important;
  box-sizing: border-box !important;
  margin: 0 !important;
}
body[data-ngw-theme="light"] .ngw-ubnt-field input,
body[data-ngw-theme="light"] .ngw-ubnt-field textarea,
body[data-ngw-theme="light"] .ngw-ubnt-field select,
body.light .ngw-ubnt-field input,
body.light .ngw-ubnt-field textarea,
body.light .ngw-ubnt-field select {
  background: #f8fafc !important;
  color: #0f172a !important;
  border-color: rgba(15, 23, 42, 0.18) !important;
}
.ngw-ubnt-field input:focus,
.ngw-ubnt-field textarea:focus,
.ngw-ubnt-field select:focus {
  border-color: #0ea5e9 !important;
  outline: none !important;
}
.ngw-ubnt-field-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.ngw-ubnt-form-error {
  display: none;
  padding: 9px 11px;
  margin-bottom: 12px;
  border-radius: 8px;
  background: rgba(239, 68, 68, 0.16);
  border: 1px solid rgba(239, 68, 68, 0.42);
  color: #fca5a5;
  font-size: 12.5px;
}
body[data-ngw-theme="light"] .ngw-ubnt-form-error,
body.light .ngw-ubnt-form-error {
  background: #fef2f2;
  color: #b91c1c;
}
.ngw-ubnt-form-error.is-visible { display: block; }

/* Details Modal Metrics & History */
.ngw-ubnt-detail-notice {
  display: none;
  align-items: flex-start;
  gap: 8px;
  padding: 9px 12px;
  margin-bottom: 12px;
  border-radius: 8px;
  background: rgba(245, 158, 11, 0.14);
  border: 1px solid rgba(245, 158, 11, 0.36);
  color: #fcd34d;
  font-size: 12px;
  line-height: 1.45;
}
body[data-ngw-theme="light"] .ngw-ubnt-detail-notice,
body.light .ngw-ubnt-detail-notice {
  background: #fffbeb;
  color: #92400e;
}
.ngw-ubnt-detail-notice.is-visible { display: flex; }

.ngw-ubnt-detail-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 9px;
  margin-bottom: 14px;
}

.ngw-ubnt-detail-box {
  padding: 9px 12px;
  border-radius: 9px;
  background: rgba(30, 41, 59, 0.56);
  border: 1px solid rgba(148, 163, 184, 0.16);
}
body[data-ngw-theme="light"] .ngw-ubnt-detail-box,
body.light .ngw-ubnt-detail-box {
  background: #f8fafc;
  border-color: rgba(15, 23, 42, 0.1);
}
.ngw-ubnt-detail-lbl {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #94a3b8;
}
body[data-ngw-theme="light"] .ngw-ubnt-detail-lbl,
body.light .ngw-ubnt-detail-lbl { color: #64748b; }
.ngw-ubnt-detail-val {
  margin-top: 3px;
  font-size: 13px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  word-break: break-word;
}

.ngw-ubnt-history-title {
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #94a3b8;
  margin: 0 0 8px;
}

.ngw-ubnt-history-list {
  display: flex;
  flex-direction: column;
  gap: 7px;
  max-height: 240px;
  overflow-y: auto;
  padding-right: 2px;
}

.ngw-ubnt-history-item {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
  padding: 8px 11px;
  border-radius: 8px;
  background: rgba(30, 41, 59, 0.45);
  border: 1px solid rgba(148, 163, 184, 0.14);
  font-size: 12px;
}
body[data-ngw-theme="light"] .ngw-ubnt-history-item,
body.light .ngw-ubnt-history-item {
  background: #f8fafc;
  border-color: rgba(15, 23, 42, 0.1);
}

.ngw-ubnt-ev-tag {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-weight: 700;
  font-size: 11.5px;
}
.ngw-ubnt-ev-tag.ev-online { color: #4ade80; }
.ngw-ubnt-ev-tag.ev-offline { color: #f87171; }
.ngw-ubnt-ev-tag.ev-unmonitored_gap { color: #fbbf24; }
.ngw-ubnt-ev-tag.ev-disabled,
.ngw-ubnt-ev-tag.ev-enabled { color: #94a3b8; }
body[data-ngw-theme="light"] .ngw-ubnt-ev-tag.ev-online,
body.light .ngw-ubnt-ev-tag.ev-online { color: #15803d; }
body[data-ngw-theme="light"] .ngw-ubnt-ev-tag.ev-offline,
body.light .ngw-ubnt-ev-tag.ev-offline { color: #b91c1c; }
body[data-ngw-theme="light"] .ngw-ubnt-ev-tag.ev-unmonitored_gap,
body.light .ngw-ubnt-ev-tag.ev-unmonitored_gap { color: #b45309; }

/* Toast notification */
.ngw-ubnt-toast {
  position: fixed;
  right: 18px;
  bottom: 18px;
  z-index: 2147483100;
  padding: 10px 14px;
  border-radius: 10px;
  background: #0f172a;
  color: #f8fafc;
  border: 1px solid rgba(56, 189, 248, 0.45);
  box-shadow: 0 12px 32px rgba(0, 0, 0, 0.4);
  font-size: 12.5px;
  font-weight: 600;
  display: none;
  align-items: center;
  gap: 8px;
  max-width: calc(100vw - 32px);
}
body[data-ngw-theme="light"] .ngw-ubnt-toast,
body.light .ngw-ubnt-toast {
  background: #ffffff;
  color: #0f172a;
  box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
}
.ngw-ubnt-toast.is-show { display: inline-flex; }
.ngw-ubnt-toast.is-err { border-color: rgba(239, 68, 68, 0.55); }

/* Responsive Breakpoints */
@media (max-width: 960px) and (min-width: 768px) {
  .ngw-ubnt-kpis {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 767px) {
  .ngw-ubnt-wrap { padding: 4px 2px 16px; }
  .ngw-ubnt-header { padding: 10px 12px; margin-bottom: 8px; }
  .ngw-ubnt-title-icon { width: 30px; height: 30px; font-size: 14px; }
  .ngw-ubnt-title-text h2 { font-size: 14.5px; }
  /* 3 cards across top row + 2 cards across bottom row — clean, balanced, zero overflow */
  .ngw-ubnt-kpis {
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 6px;
    margin-bottom: 8px;
  }
  .ngw-ubnt-kpi.kpi-total,
  .ngw-ubnt-kpi.kpi-online,
  .ngw-ubnt-kpi.kpi-offline {
    grid-column: span 2;
  }
  .ngw-ubnt-kpi.kpi-radio,
  .ngw-ubnt-kpi.kpi-ap {
    grid-column: span 3;
  }
  .ngw-ubnt-kpi { padding: 8px 9px !important; }
  .ngw-ubnt-kpi-label { font-size: 9.5px; }
  .ngw-ubnt-kpi-value { font-size: 18px; }
  .ngw-ubnt-kpi-icon { display: none; }
  /* Compact search + compact Add Device side-by-side on mobile */
  .ngw-ubnt-toolbar {
    padding: 8px 10px;
    gap: 7px;
  }
  .ngw-ubnt-search-wrap {
    flex: 1 1 auto;
    width: auto;
    min-width: 0;
  }
  .ngw-ubnt-add-compact {
    padding: 0 10px !important;
    font-size: 11.5px !important;
  }
  .ngw-ubnt-table-wrap { display: none; }
  .ngw-ubnt-cards { display: flex; }
  .ngw-ubnt-dots-btn { width: 34px; height: 34px; font-size: 15px !important; }
  .ngw-ubnt-detail-grid { grid-template-columns: 1fr; }
  .ngw-ubnt-field-row { grid-template-columns: 1fr; }
  .ngw-ubnt-modal-backdrop { padding: 10px; }
  .ngw-ubnt-modal-head,
  .ngw-ubnt-modal-body,
  .ngw-ubnt-modal-foot { padding: 12px 14px; }
  .ngw-ubnt-history-item { flex-direction: column; gap: 4px; }
  .ngw-ubnt-toast { right: 12px; left: 12px; bottom: 14px; justify-content: center; }
}
</style>

<div class="ngw-ubnt-wrap" id="ngwUbntApp">
  <!-- Minimal Header -->
  <div class="ngw-ubnt-header">
    <div class="ngw-ubnt-title-group">
      <div class="ngw-ubnt-title-icon" aria-hidden="true">
        <i class="fa fa-rss"></i>
      </div>
      <div class="ngw-ubnt-title-text">
        <h2><?= $ubntIsBn ? 'ডিভাইস ম্যানেজমেন্ট' : 'Device Management'; ?></h2>
      </div>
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

  <!-- 5 Clickable KPI Filter Cards -->
  <div class="ngw-ubnt-kpis" id="ubntKpiFilters" role="group" aria-label="<?= $ubntIsBn ? 'ডিভাইস ফিল্টার' : 'Device Filters'; ?>">
    <button type="button" class="ngw-ubnt-kpi kpi-total ngw-gl-raw is-active" data-kpi-filter="all" aria-pressed="true">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'মোট ডিভাইস' : 'Total Devices'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiTotal">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-server"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-online ngw-gl-raw" data-kpi-filter="online" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'অনলাইন' : 'Online'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiOnline">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-check-circle"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-offline ngw-gl-raw" data-kpi-filter="offline" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'অফলাইন' : 'Offline'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiOffline">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-times-circle"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-radio ngw-gl-raw" data-kpi-filter="radio_link" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'রেডিও লিংক' : 'Radio Link'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiRadio">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-rss"></i></div>
    </button>

    <button type="button" class="ngw-ubnt-kpi kpi-ap ngw-gl-raw" data-kpi-filter="ap" aria-pressed="false">
      <div class="ngw-ubnt-kpi-info">
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'এক্সেস পয়েন্ট (AP)' : 'Access Point (AP)'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiAp">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-wifi"></i></div>
    </button>
  </div>

  <!-- Device List Panel -->
  <div class="ngw-ubnt-panel">
    <div class="ngw-ubnt-toolbar">
      <div class="ngw-ubnt-search-wrap">
        <i class="fa fa-search"></i>
        <input type="text" id="ubntSearchInput" placeholder="<?= $ubntIsBn ? 'নাম, IP বা ভেন্ডর খুঁজুন...' : 'Search name, IP, MAC, vendor...'; ?>" autocomplete="off">
      </div>

      <?php if ($ubntCanManage) { ?>
      <button type="button" id="ubntAddBtn" class="ngw-ubnt-btn ngw-ubnt-btn-primary ngw-ubnt-add-compact ngw-gl-raw">
        <i class="fa fa-plus"></i>
        <span><?= $ubntIsBn ? 'ডিভাইস যোগ করুন' : 'Add Device'; ?></span>
      </button>
      <?php } ?>
    </div>

    <!-- Desktop Table -->
    <div class="ngw-ubnt-table-wrap">
      <table class="ngw-ubnt-table">
        <thead>
          <tr>
            <th><?= $ubntIsBn ? 'ডিভাইস নেম' : 'Device Name'; ?></th>
            <th><?= $ubntIsBn ? 'আইপি অ্যাড্রেস' : 'IP Address'; ?></th>
            <th><?= $ubntIsBn ? 'কানেকশন টাইম' : 'Connection Time'; ?></th>
            <th><?= $ubntIsBn ? 'আপ টাইম' : 'Uptime'; ?></th>
            <th><?= $ubntIsBn ? 'স্ট্যাটাস' : 'Status'; ?></th>
            <th><?= $ubntIsBn ? 'ল্যাটেন্সি' : 'Latency'; ?></th>
            <th style="text-align:right;"><?= $ubntIsBn ? 'অ্যাকশন' : 'Actions'; ?></th>
          </tr>
        </thead>
        <tbody id="ubntTableBody">
          <tr class="ngw-ubnt-skeleton-row"><td colspan="7"><div class="ngw-ubnt-skel" style="width:100%;"></div></td></tr>
          <tr class="ngw-ubnt-skeleton-row"><td colspan="7"><div class="ngw-ubnt-skel" style="width:88%;"></div></td></tr>
        </tbody>
      </table>
    </div>

    <!-- Mobile Card View -->
    <div class="ngw-ubnt-cards" id="ubntMobileCards"></div>

    <!-- Empty State -->
    <div class="ngw-ubnt-empty" id="ubntEmptyState" style="display:none;">
      <div class="ngw-ubnt-empty-icon"><i class="fa fa-rss"></i></div>
      <h4 id="ubntEmptyTitle"><?= $ubntIsBn ? 'কোনো ডিভাইস যোগ করা হয়নি' : 'No devices added yet'; ?></h4>
      <p id="ubntEmptySub"><?= $ubntIsBn ? 'এই রাউটারের নেটওয়ার্কে থাকা Radio Link বা Access Point (AP) ডিভাইসের Static IP যোগ করুন।' : 'Add static IP addresses of Radio Link or Access Point (AP) devices reachable from this MikroTik router.'; ?></p>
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
          <label for="ubntFieldCategory"><?= $ubntIsBn ? 'ডিভাইস ক্যাটাগরি *' : 'Device Category *'; ?></label>
          <select id="ubntFieldCategory">
            <option value="radio_link"><?= $ubntIsBn ? 'রেডিও লিংক (Radio Link)' : 'Radio Link'; ?></option>
            <option value="ap"><?= $ubntIsBn ? 'এক্সেস পয়েন্ট (Access Point / AP)' : 'Access Point (AP)'; ?></option>
          </select>
        </div>

        <div class="ngw-ubnt-field">
          <label for="ubntFieldName"><?= $ubntIsBn ? 'ডিভাইসের নাম *' : 'Device Name *'; ?></label>
          <input type="text" id="ubntFieldName" maxlength="80" placeholder="e.g. North Tower LiteBeam / Bazar AP-01" required>
        </div>

        <div class="ngw-ubnt-field">
          <label for="ubntFieldIp"><?= $ubntIsBn ? 'Static IP অ্যাড্রেস *' : 'Static IP Address *'; ?></label>
          <input type="text" id="ubntFieldIp" class="ngw-ubnt-mono" maxlength="45" placeholder="e.g. 192.168.10.21" required>
        </div>

        <div class="ngw-ubnt-field">
          <label for="ubntFieldDesc"><?= $ubntIsBn ? 'বিবরণ (ঐচ্ছিক)' : 'Description (Optional)'; ?></label>
          <textarea id="ubntFieldDesc" rows="2" maxlength="255" placeholder="e.g. PtP Backhaul / Outdoor Hotspot AP"></textarea>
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
          <label for="ubntFieldSnmp"><?= $ubntIsBn ? 'SNMP Community (ঐচ্ছিক — আপ টাইম, কানেকশন টাইম, মডেল ও ফার্মওয়্যারের জন্য)' : 'SNMP Community (Optional — for Uptime, Connection Time, Model & Firmware)'; ?></label>
          <input type="text" id="ubntFieldSnmp" class="ngw-ubnt-mono" maxlength="64" value="public" placeholder="public">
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

<!-- Portaled Device Details Modal -->
<div class="ngw-ubnt-modal-backdrop" id="ubntDetailsModal" role="dialog" aria-modal="true" aria-labelledby="ubntDetailsTitle">
  <div class="ngw-ubnt-modal is-wide">
    <div class="ngw-ubnt-modal-head">
      <h3 id="ubntDetailsTitle"><i class="fa fa-rss"></i> <span id="ubntDetTitleText">Device Details</span></h3>
      <button type="button" class="ngw-ubnt-modal-close ngw-gl-raw" data-close-modal="ubntDetailsModal" aria-label="Close">&times;</button>
    </div>
    <div class="ngw-ubnt-modal-body">
      <div class="ngw-ubnt-detail-notice" id="ubntDetGapNotice">
        <i class="fa fa-info-circle" style="margin-top:2px;flex-shrink:0;"></i>
        <span id="ubntDetGapText"></span>
      </div>

      <div class="ngw-ubnt-detail-grid">
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'ডিভাইস নেম' : 'Device Name'; ?></div>
          <div class="ngw-ubnt-detail-val" id="ubntDetName">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'ক্যাটাগরি' : 'Category'; ?></div>
          <div class="ngw-ubnt-detail-val" id="ubntDetCategory">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'আইপি অ্যাড্রেস' : 'IP Address'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetIp">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'ম্যাক অ্যাড্রেস' : 'MAC Address'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetMac">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'ভেন্ডর / ব্র্যান্ড' : 'Vendor'; ?></div>
          <div class="ngw-ubnt-detail-val" id="ubntDetVendor">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'ডিভাইস মডেল' : 'Device Model'; ?></div>
          <div class="ngw-ubnt-detail-val" id="ubntDetModel">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'ফার্মওয়্যার ভার্সন' : 'Firmware Version'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetFirmware">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'স্ট্যাটাস' : 'Status'; ?></div>
          <div class="ngw-ubnt-detail-val" id="ubntDetStatus">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'ল্যাটেন্সি' : 'Latency'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetRtt">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'কানেকশন টাইম (AP ↔ Station)' : 'Connection Time (AP ↔ Station)'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetConnTime">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'আপ টাইম (পাওয়ার অন)' : 'Uptime (Power-On)'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetPowerUptime">--</div>
        </div>
        <div class="ngw-ubnt-detail-box" id="ubntDetRadioWrap" style="display:none;">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'রেডিও / সিগন্যাল / CCQ' : 'Radio / Signal / CCQ'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetRadio">--</div>
        </div>
        <div class="ngw-ubnt-detail-box" id="ubntDetLinkWrap" style="display:none;">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'SSID / ফ্রিকোয়েন্সি / স্পিড' : 'SSID / Frequency / TX-RX Rate'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetLink">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'সর্বশেষ সংযুক্ত সময়' : 'Last Connected'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetLastConn">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'সর্বশেষ বিচ্ছিন্ন সময়' : 'Last Disconnected'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetLastDisc">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'সর্বশেষ ডাউনটাইম স্থায়িত্ব' : 'Last Verified Downtime'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetDowntime">--</div>
        </div>
      </div>

      <div id="ubntDetSnmpHint" class="ngw-ubnt-detail-notice" style="margin-bottom:12px;">
        <i class="fa fa-info-circle" style="margin-top:2px;flex-shrink:0;"></i>
        <span><?= $ubntIsBn ? 'মডেল, ফার্মওয়্যার, পাওয়ার-অন আপ টাইম, সিগন্যাল ও কানেকশন টাইম স্বয়ংক্রিয়ভাবে পেতে ডিভাইসে SNMP (v1/v2c) চালু রাখুন।' : 'Enable SNMP (v1/v2c) on the device to auto-fetch Device Model, Firmware, Power-On Uptime, Signal, and Link Metrics via MikroTik.'; ?></span>
      </div>

      <div id="ubntDetDescWrap" class="ngw-ubnt-detail-box" style="margin-bottom:12px;display:none;">
        <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'বিবরণ' : 'Description'; ?></div>
        <div class="ngw-ubnt-detail-val" style="font-weight:500;font-size:12.5px;" id="ubntDetDesc"></div>
      </div>

      <h4 class="ngw-ubnt-history-title"><?= $ubntIsBn ? 'কানেকশন হিস্ট্রি' : 'Connection History'; ?></h4>
      <div class="ngw-ubnt-history-list" id="ubntDetHistory"></div>
    </div>
    <div class="ngw-ubnt-modal-foot" style="justify-content:space-between;flex-wrap:wrap;">
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <button type="button" id="ubntDetPingBtn" class="ngw-ubnt-btn ngw-gl-raw">
          <i class="fa fa-bolt"></i> <?= $ubntIsBn ? 'এখনই পিং করুন' : 'Ping Now'; ?>
        </button>
        <a id="ubntDetWebLink" href="#" target="_blank" rel="noopener noreferrer" class="ngw-ubnt-btn ngw-gl-raw">
          <i class="fa fa-external-link"></i> <?= $ubntIsBn ? 'ওয়েব ইন্টারফেস খুলুন' : 'Open Web Interface'; ?>
        </a>
      </div>
      <button type="button" class="ngw-ubnt-btn ngw-gl-raw" data-close-modal="ubntDetailsModal"><?= $ubntIsBn ? 'বন্ধ করুন' : 'Close'; ?></button>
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
        <?= $ubntIsBn ? 'আপনি কি নিশ্চিত যে এই ডিভাইসটি এবং এর কানেকশন হিস্ট্রি মুছে ফেলতে চান?' : 'Are you sure you want to delete this device and its connection history from this router?'; ?>
      </p>
      <div class="ngw-ubnt-detail-box" style="margin-top:12px;">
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

  var CFG = {
    session: <?= json_encode($ubntSession, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    csrf: <?= json_encode($ubntCsrf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    canManage: <?= $ubntCanManage ? 'true' : 'false'; ?>,
    isBn: <?= $ubntIsBn ? 'true' : 'false'; ?>,
    apiUrl: './ubiquiti/api.php'
  };

  // Portal modals, floating three-dot action menu, and toast to document.body (immune to backdrop-filter/overflow clipping across all 4 UIs)
  ['ubntFormModal', 'ubntDetailsModal', 'ubntDeleteModal', 'ubntActionMenu', 'ubntToast'].forEach(function(id){
    var el = document.getElementById(id);
    if (el && el.parentNode !== document.body) {
      document.body.appendChild(el);
    }
  });

  var FAST_POLL_SEC = 10;
  var BACKOFF_POLL_SEC = 15;

  var state = {
    devices: [],
    summary: { total: 0, online: 0, offline: 0, disabled: 0, unknown: 0, radio_link: 0, ap: 0 },
    pollIntervalSec: FAST_POLL_SEC,
    failureThreshold: 3,
    filter: 'all',
    search: '',
    loading: true,
    pollInFlight: false,
    pollTimer: null,
    pollAbort: null,
    lastPollError: false,
    pageAlive: true,
    detailDeviceId: null,
    deleteDeviceId: null,
    pingingDeviceId: null,
    openMenuDeviceId: null,
    openMenuAnchor: null
  };

  var els = {
    addBtn: document.getElementById('ubntAddBtn'),
    emptyAddBtn: document.getElementById('ubntEmptyAddBtn'),
    connBanner: document.getElementById('ubntConnBanner'),
    connBannerTitle: document.getElementById('ubntConnBannerTitle'),
    connBannerText: document.getElementById('ubntConnBannerText'),
    retryConnBtn: document.getElementById('ubntRetryConnBtn'),
    kpiFilters: document.getElementById('ubntKpiFilters'),
    kpiTotal: document.getElementById('ubntKpiTotal'),
    kpiOnline: document.getElementById('ubntKpiOnline'),
    kpiOffline: document.getElementById('ubntKpiOffline'),
    kpiRadio: document.getElementById('ubntKpiRadio'),
    kpiAp: document.getElementById('ubntKpiAp'),
    searchInput: document.getElementById('ubntSearchInput'),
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
    fieldDesc: document.getElementById('ubntFieldDesc'),
    fieldScheme: document.getElementById('ubntFieldScheme'),
    fieldPort: document.getElementById('ubntFieldPort'),
    fieldSnmp: document.getElementById('ubntFieldSnmp'),
    formSubmitBtn: document.getElementById('ubntFormSubmitBtn'),
    detailsModal: document.getElementById('ubntDetailsModal'),
    detTitleText: document.getElementById('ubntDetTitleText'),
    detGapNotice: document.getElementById('ubntDetGapNotice'),
    detGapText: document.getElementById('ubntDetGapText'),
    detName: document.getElementById('ubntDetName'),
    detCategory: document.getElementById('ubntDetCategory'),
    detIp: document.getElementById('ubntDetIp'),
    detMac: document.getElementById('ubntDetMac'),
    detVendor: document.getElementById('ubntDetVendor'),
    detModel: document.getElementById('ubntDetModel'),
    detFirmware: document.getElementById('ubntDetFirmware'),
    detStatus: document.getElementById('ubntDetStatus'),
    detRtt: document.getElementById('ubntDetRtt'),
    detConnTime: document.getElementById('ubntDetConnTime'),
    detPowerUptime: document.getElementById('ubntDetPowerUptime'),
    detRadioWrap: document.getElementById('ubntDetRadioWrap'),
    detRadio: document.getElementById('ubntDetRadio'),
    detLinkWrap: document.getElementById('ubntDetLinkWrap'),
    detLink: document.getElementById('ubntDetLink'),
    detLastConn: document.getElementById('ubntDetLastConn'),
    detLastDisc: document.getElementById('ubntDetLastDisc'),
    detDowntime: document.getElementById('ubntDetDowntime'),
    detSnmpHint: document.getElementById('ubntDetSnmpHint'),
    detDescWrap: document.getElementById('ubntDetDescWrap'),
    detDesc: document.getElementById('ubntDetDesc'),
    detHistory: document.getElementById('ubntDetHistory'),
    detPingBtn: document.getElementById('ubntDetPingBtn'),
    detWebLink: document.getElementById('ubntDetWebLink'),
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

  function categoryLabel(cat, shortMode) {
    if (cat === 'ap') {
      if (shortMode) return 'AP';
      return CFG.isBn ? 'এক্সেস পয়েন্ট (AP)' : 'Access Point (AP)';
    }
    return CFG.isBn ? 'রেডিও লিংক' : 'Radio Link';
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
    var days = Math.floor(s / 86400);
    s %= 86400;
    var hrs = Math.floor(s / 3600);
    s %= 3600;
    var mins = Math.floor(s / 60);
    var rem = s % 60;
    var parts = [];
    if (days > 0) parts.push(days + 'd');
    if (hrs > 0) parts.push(hrs + 'h');
    if (mins > 0) parts.push(mins + 'm');
    if (parts.length === 0 || (days === 0 && hrs === 0 && rem > 0)) parts.push(rem + 's');
    return parts.join(' ');
  }

  var toastTimer = null;
  function showToast(msg, isError) {
    if (!els.toast) return;
    els.toast.className = 'ngw-ubnt-toast is-show' + (isError ? ' is-err' : '');
    els.toast.innerHTML = '<i class="fa ' + (isError ? 'fa-exclamation-circle' : 'fa-check-circle') + '"></i><span>' + esc(msg) + '</span>';
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function(){
      els.toast.classList.remove('is-show');
    }, 3200);
  }

  function showConnBanner(errMsg, isRouterError) {
    if (!els.connBanner) return;
    if (errMsg) {
      if (els.connBannerTitle) {
        var routerErr = (isRouterError !== false);
        els.connBannerTitle.textContent = routerErr
          ? (CFG.isBn ? 'MikroTik রাউটার API সংযোগ বিচ্ছিন্ন:' : 'MikroTik Router API Connection Issue:')
          : (CFG.isBn ? 'মনিটরিং ত্রুটি:' : 'Monitoring Error:');
      }
      els.connBannerText.textContent = errMsg;
      els.connBanner.classList.add('is-visible');
    } else {
      els.connBanner.classList.remove('is-visible');
    }
  }

  function openModal(el) { if (el) el.classList.add('is-open'); }
  function closeModal(el) { if (el) el.classList.remove('is-open'); }

  function syncKpiFilterActiveUI() {
    if (!els.kpiFilters) return;
    var cards = els.kpiFilters.querySelectorAll('[data-kpi-filter]');
    for (var i = 0; i < cards.length; i++) {
      var match = (cards[i].getAttribute('data-kpi-filter') === state.filter);
      cards[i].classList.toggle('is-active', match);
      cards[i].setAttribute('aria-pressed', match ? 'true' : 'false');
    }
  }

  function statusBadgeHtml(d) {
    if (!d.is_enabled || d.current_status === 'disabled') {
      return '<span class="ngw-ubnt-status-badge st-disabled"><span class="ngw-ubnt-status-dot"></span>' + (CFG.isBn ? 'বন্ধ' : 'Disabled') + '</span>';
    }
    if (d.current_status === 'online') {
      if (d.consecutive_failures > 0 && d.consecutive_failures < d.failure_threshold) {
        return '<span class="ngw-ubnt-status-badge st-retrying" title="Waiting for ' + esc(d.failure_threshold) + ' consecutive failures before marking offline">' +
          '<span class="ngw-ubnt-status-dot"></span>' +
          (CFG.isBn ? 'চেষ্টা করছে ' : 'Retrying ') + esc(d.consecutive_failures) + '/' + esc(d.failure_threshold) +
          '</span>';
      }
      return '<span class="ngw-ubnt-status-badge st-online"><span class="ngw-ubnt-status-dot"></span>' +
        (CFG.isBn ? 'অনলাইন' : 'Online') + '</span>';
    }
    if (d.current_status === 'offline') {
      return '<span class="ngw-ubnt-status-badge st-offline"><span class="ngw-ubnt-status-dot"></span>' +
        (CFG.isBn ? 'অফলাইন' : 'Offline') + '</span>';
    }
    if (d.consecutive_failures > 0) {
      return '<span class="ngw-ubnt-status-badge st-retrying"><span class="ngw-ubnt-status-dot"></span>' +
        (CFG.isBn ? 'চেক করছে ' : 'Checking ') + esc(d.consecutive_failures) + '/' + esc(d.failure_threshold) + '</span>';
    }
    return '<span class="ngw-ubnt-status-badge st-unknown"><span class="ngw-ubnt-status-dot"></span>' +
      (CFG.isBn ? 'অপেক্ষমাণ' : 'Pending') + '</span>';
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

  function connectionTimeHtml(d) {
    if (!d.is_enabled || d.current_status === 'offline' || d.current_status === 'disabled') {
      return '<span class="ngw-ubnt-lat-muted">--</span>';
    }
    if (d.link_uptime_seconds !== null && d.link_uptime_seconds !== undefined) {
      var staSub = (d.connected_stations && d.connected_stations > 1)
        ? '<span class="ngw-ubnt-time-sub">' + esc(d.connected_stations) + ' ' + (CFG.isBn ? 'স্টেশন' : 'stations') + '</span>'
        : '';
      return '<span>' + esc(formatDuration(d.link_uptime_seconds)) + '</span>' + staSub;
    }
    if (d.current_status === 'online' && d.current_uptime_seconds !== null && d.current_uptime_seconds !== undefined) {
      return '<span>' + esc(formatDuration(d.current_uptime_seconds)) + '</span>';
    }
    return '<span class="ngw-ubnt-lat-muted">--</span>';
  }

  function powerUptimeHtml(d) {
    if (!d.is_enabled || d.current_status === 'offline' || d.current_status === 'disabled') {
      return '<span class="ngw-ubnt-lat-muted">--</span>';
    }
    if (d.device_uptime_seconds !== null && d.device_uptime_seconds !== undefined) {
      return '<span>' + esc(formatDuration(d.device_uptime_seconds)) + '</span>';
    }
    return '<span class="ngw-ubnt-lat-muted">--</span>';
  }

  function getFilteredDevices() {
    var q = state.search.trim().toLowerCase();
    return state.devices.filter(function(d){
      var cat = (d.category === 'ap') ? 'ap' : 'radio_link';
      if (state.filter === 'online' && d.current_status !== 'online') return false;
      if (state.filter === 'offline' && d.current_status !== 'offline') return false;
      if (state.filter === 'radio_link' && cat !== 'radio_link') return false;
      if (state.filter === 'ap' && cat !== 'ap') return false;
      if (q !== '') {
        var hay = (d.name + ' ' + d.ip_address + ' ' + (d.mac_address || '') + ' ' + (d.vendor || '') + ' ' + (d.device_model || '') + ' ' + (d.description || '') + ' ' + cat).toLowerCase();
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
      'aria-label="' + (CFG.isBn ? 'অ্যাকশন মেনু' : 'Actions') + '" ' +
      'title="' + (CFG.isBn ? 'অ্যাকশন' : 'Actions') + '">' +
      '<i class="fa fa-ellipsis-v" aria-hidden="true"></i>' +
      '</button>' +
      '</div>';
  }

  function buildActionMenuItemsHtml(d) {
    var webUrl = safeHttpUrl(d.web_url);
    var isPinging = (state.pingingDeviceId === d.id);
    var html = '';
    html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw" role="menuitem" data-act="details" data-id="' + d.id + '">' +
      '<i class="fa fa-eye" aria-hidden="true"></i><span>' + (CFG.isBn ? 'বিস্তারিত দেখুন' : 'View Details') + '</span></button>';
    html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw" role="menuitem" data-act="ping" data-id="' + d.id + '"' + (!d.is_enabled || isPinging ? ' disabled' : '') + '>' +
      '<i class="fa ' + (isPinging ? 'fa-spinner fa-spin' : 'fa-bolt') + '" aria-hidden="true"></i><span>' + (isPinging ? (CFG.isBn ? 'পিং চলছে...' : 'Pinging...') : (CFG.isBn ? 'এখনই পিং করুন' : 'Ping Now')) + '</span></button>';
    if (webUrl) {
      html += '<a class="ngw-ubnt-dd-item ngw-gl-raw" role="menuitem" data-act="web" href="' + esc(webUrl) + '" target="_blank" rel="noopener noreferrer">' +
        '<i class="fa fa-external-link" aria-hidden="true"></i><span>' + (CFG.isBn ? 'ওয়েব ইন্টারফেস খুলুন' : 'Open Web UI') + '</span></a>';
    }
    if (CFG.canManage) {
      html += '<div class="ngw-ubnt-dd-sep" role="separator"></div>';
      html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw" role="menuitem" data-act="edit" data-id="' + d.id + '">' +
        '<i class="fa fa-pencil" aria-hidden="true"></i><span>' + (CFG.isBn ? 'এডিট করুন' : 'Edit Device') + '</span></button>';
      html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw' + (d.is_enabled ? '' : ' is-success') + '" role="menuitem" data-act="toggle" data-id="' + d.id + '">' +
        '<i class="fa ' + (d.is_enabled ? 'fa-pause' : 'fa-play') + '" aria-hidden="true"></i><span>' +
        (d.is_enabled ? (CFG.isBn ? 'মনিটরিং বন্ধ করুন' : 'Disable Monitoring') : (CFG.isBn ? 'মনিটরিং চালু করুন' : 'Enable Monitoring')) +
        '</span></button>';
      html += '<button type="button" class="ngw-ubnt-dd-item ngw-gl-raw is-danger" role="menuitem" data-act="delete" data-id="' + d.id + '">' +
        '<i class="fa fa-trash" aria-hidden="true"></i><span>' + (CFG.isBn ? 'মুছে ফেলুন' : 'Delete Device') + '</span></button>';
    }
    return html;
  }

  function closeActionMenu() {
    if (els.actionMenu) {
      els.actionMenu.classList.remove('is-open');
      els.actionMenu.setAttribute('aria-hidden', 'true');
      els.actionMenu.style.visibility = '';
      els.actionMenu.style.top = '-9999px';
      els.actionMenu.style.left = '-9999px';
    }
    if (state.openMenuAnchor) {
      state.openMenuAnchor.classList.remove('is-open');
      state.openMenuAnchor.setAttribute('aria-expanded', 'false');
    }
    var prevBtns = document.querySelectorAll('.ngw-ubnt-dots-btn.is-open');
    for (var i = 0; i < prevBtns.length; i++) {
      prevBtns[i].classList.remove('is-open');
      prevBtns[i].setAttribute('aria-expanded', 'false');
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

    if (els.actionMenu.parentNode !== document.body) {
      document.body.appendChild(els.actionMenu);
    }

    els.actionMenu.innerHTML = buildActionMenuItemsHtml(d);
    els.actionMenu.style.visibility = 'hidden';
    els.actionMenu.classList.add('is-open');
    els.actionMenu.setAttribute('aria-hidden', 'false');

    var rect = triggerBtn.getBoundingClientRect();
    var mRect = els.actionMenu.getBoundingClientRect();
    var vw = window.innerWidth || document.documentElement.clientWidth || 360;
    var vh = window.innerHeight || document.documentElement.clientHeight || 640;

    var left = rect.right - mRect.width;
    if (left + mRect.width > vw - 8) left = vw - mRect.width - 8;
    if (left < 8) left = 8;

    var top = rect.bottom + 6;
    if (top + mRect.height > vh - 8) {
      if (rect.top - mRect.height - 6 >= 8) {
        top = rect.top - mRect.height - 6;
      } else {
        top = Math.max(8, vh - mRect.height - 8);
      }
    }

    els.actionMenu.style.left = Math.round(left) + 'px';
    els.actionMenu.style.top = Math.round(top) + 'px';
    els.actionMenu.style.visibility = 'visible';

    triggerBtn.classList.add('is-open');
    triggerBtn.setAttribute('aria-expanded', 'true');
    state.openMenuDeviceId = deviceId;
    state.openMenuAnchor = triggerBtn;
  }

  function render() {
    closeActionMenu();
    syncKpiFilterActiveUI();

    var radioCount = (typeof state.summary.radio_link === 'number')
      ? state.summary.radio_link
      : state.devices.filter(function(x){ return x.category !== 'ap'; }).length;
    var apCount = (typeof state.summary.ap === 'number')
      ? state.summary.ap
      : state.devices.filter(function(x){ return x.category === 'ap'; }).length;

    els.kpiTotal.textContent = String(state.summary.total || 0);
    els.kpiOnline.textContent = String(state.summary.online || 0);
    els.kpiOffline.textContent = String(state.summary.offline || 0);
    if (els.kpiRadio) els.kpiRadio.textContent = String(radioCount);
    if (els.kpiAp) els.kpiAp.textContent = String(apCount);

    var filtered = getFilteredDevices();
    if (filtered.length === 0) {
      els.tableBody.innerHTML = '';
      els.mobileCards.innerHTML = '';
      els.emptyState.style.display = 'block';
      if (state.devices.length > 0) {
        els.emptyTitle.textContent = CFG.isBn ? 'কোনো মিল পাওয়া যায়নি' : 'No matching devices found';
        els.emptySub.textContent = CFG.isBn ? 'অন্য ফিল্টার বা সার্চ টেক্সট দিয়ে আবার চেষ্টা করুন।' : 'Try selecting another box or clearing your search query.';
        if (els.emptyAddBtn) els.emptyAddBtn.style.display = 'none';
      } else {
        els.emptyTitle.textContent = CFG.isBn ? 'কোনো ডিভাইস যোগ করা হয়নি' : 'No devices added yet';
        els.emptySub.textContent = CFG.isBn ? 'এই রাউটারের নেটওয়ার্কে থাকা Radio Link বা Access Point (AP) ডিভাইসের Static IP যোগ করুন।' : 'Add static IP addresses of Radio Link or Access Point (AP) devices reachable from this MikroTik router.';
        if (els.emptyAddBtn) els.emptyAddBtn.style.display = 'inline-flex';
      }
      return;
    }

    els.emptyState.style.display = 'none';

    var rowsHtml = '';
    var cardsHtml = '';

    filtered.forEach(function(d){
      var cat = (d.category === 'ap') ? 'ap' : 'radio_link';
      var catChip = '<span class="ngw-ubnt-cat-chip cat-' + cat + '">' + esc(categoryLabel(cat, true)) + '</span>';
      var descLine = d.description ? ('<div class="ngw-ubnt-dev-desc" title="' + esc(d.description) + '">' + esc(d.description) + '</div>') : '';
      var staleNote = d.is_stale_observation ? ('<span class="ngw-ubnt-time-sub">' + (CFG.isBn ? 'সর্বশেষ পর্যবেক্ষিত' : 'Last observed') + '</span>') : '';
      var badge = statusBadgeHtml(d);
      var connTime = connectionTimeHtml(d);
      var upTime = powerUptimeHtml(d);
      var latHtml = latencyCellHtml(d);
      var actions = renderActionsHtml(d);

      rowsHtml += '<tr>' +
        '<td><div class="ngw-ubnt-dev-title-row"><span class="ngw-ubnt-dev-name">' + esc(d.name) + '</span>' + catChip + '</div>' + descLine + '</td>' +
        '<td class="ngw-ubnt-mono">' + esc(d.ip_address) + '</td>' +
        '<td class="ngw-ubnt-time-cell ngw-ubnt-mono">' + connTime + '</td>' +
        '<td class="ngw-ubnt-time-cell ngw-ubnt-mono">' + upTime + '</td>' +
        '<td>' + badge + staleNote + '</td>' +
        '<td class="ngw-ubnt-time-cell ngw-ubnt-mono">' + latHtml + '</td>' +
        '<td style="text-align:right;">' + actions + '</td>' +
        '</tr>';

      cardsHtml += '<div class="ngw-ubnt-card">' +
        '<div class="ngw-ubnt-card-top">' +
          '<div style="min-width:0;flex:1 1 auto;">' +
            '<div class="ngw-ubnt-dev-title-row"><span class="ngw-ubnt-dev-name">' + esc(d.name) + '</span>' + catChip + '</div>' +
            '<div class="ngw-ubnt-mono" style="margin-top:2px;color:var(--ubnt-muted);">' + esc(d.ip_address) + '</div>' +
            descLine +
          '</div>' +
          '<div class="ngw-ubnt-card-top-right">' +
            badge +
            actions +
          '</div>' +
        '</div>' +
        '<div class="ngw-ubnt-card-meta">' +
          '<div><div class="ngw-ubnt-card-meta-lbl">' + (CFG.isBn ? 'কানেকশন টাইম' : 'Conn. Time') + '</div><div class="ngw-ubnt-mono" style="margin-top:2px;">' + connTime + '</div></div>' +
          '<div><div class="ngw-ubnt-card-meta-lbl">' + (CFG.isBn ? 'আপ টাইম' : 'Uptime') + '</div><div class="ngw-ubnt-mono" style="margin-top:2px;">' + upTime + '</div></div>' +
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
      state.failureThreshold = parseInt(data.settings.failure_threshold, 10) || 3;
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

  function apiPost(action, fields, signal) {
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
      signal: signal,
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': CFG.csrf
      },
      body: fd.toString()
    }).then(function(r){ return r.json(); });
  }

  function stopPollTimer() {
    if (state.pollTimer) {
      clearTimeout(state.pollTimer);
      state.pollTimer = null;
    }
  }

  function scheduleNextPoll() {
    stopPollTimer();
    if (!state.pageAlive || document.hidden) return;
    var sec = state.lastPollError ? BACKOFF_POLL_SEC : FAST_POLL_SEC;
    state.pollTimer = setTimeout(function(){
      runPollCycle(false);
    }, sec * 1000);
  }

  function runPollCycle(isManual) {
    if (!state.pageAlive) return;
    if (!isManual && document.hidden) return;
    if (state.pollInFlight) return;

    stopPollTimer();
    state.pollInFlight = true;

    var ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    state.pollAbort = ctrl;

    apiPost('poll', isManual ? { manual: '1' } : {}, ctrl ? ctrl.signal : undefined)
      .then(function(res){
        if (!state.pageAlive) return;
        if (!res || !res.ok) {
          state.lastPollError = true;
          showConnBanner((res && res.error) ? res.error : 'Unable to reach monitoring endpoint.', false);
          return;
        }
        applyListPayload(res);
        if (res.router_connected === false) {
          state.lastPollError = true;
          showConnBanner(res.router_error || 'MikroTik router API connection failed.', true);
        } else {
          state.lastPollError = false;
          showConnBanner('');
        }
        if (state.detailDeviceId && els.detailsModal.classList.contains('is-open')) {
          loadDeviceDetails(state.detailDeviceId, true);
        }
      })
      .catch(function(err){
        if (err && err.name === 'AbortError') return;
        if (!state.pageAlive) return;
        state.lastPollError = true;
        showConnBanner(CFG.isBn ? 'সার্ভারের সাথে সংযোগে সমস্যা হয়েছে।' : 'Network request failed while polling router.', false);
      })
      .finally(function(){
        state.pollInFlight = false;
        state.pollAbort = null;
        if (state.pageAlive && !document.hidden) {
          scheduleNextPoll();
        }
      });
  }

  function loadInitialList() {
    apiGet({ action: 'list' })
      .then(function(res){
        if (!state.pageAlive) return;
        if (res && res.ok) {
          applyListPayload(res);
          var hasEnabled = state.devices.some(function(d){ return d.is_enabled; });
          if (hasEnabled) {
            runPollCycle(false);
          } else {
            scheduleNextPoll();
          }
        } else {
          showConnBanner((res && res.error) ? res.error : 'Failed to load devices.', false);
          state.loading = false;
          render();
        }
      })
      .catch(function(){
        if (!state.pageAlive) return;
        showConnBanner('Failed to load devices from server.', false);
        state.loading = false;
        render();
      });
  }

  function openAddModal() {
    els.fieldId.value = '';
    if (els.fieldCategory) {
      els.fieldCategory.value = (state.filter === 'ap') ? 'ap' : 'radio_link';
    }
    els.fieldName.value = '';
    els.fieldIp.value = '';
    els.fieldDesc.value = '';
    els.fieldScheme.value = 'http';
    els.fieldPort.value = '80';
    if (els.fieldSnmp) els.fieldSnmp.value = 'public';
    els.formError.classList.remove('is-visible');
    els.formError.textContent = '';
    els.formModalTitle.innerHTML = '<i class="fa fa-plus-circle"></i> <span>' + (CFG.isBn ? 'নতুন ডিভাইস যোগ করুন' : 'Add Device') + '</span>';
    openModal(els.formModal);
    setTimeout(function(){ els.fieldName.focus(); }, 40);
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
    if (els.fieldSnmp) els.fieldSnmp.value = d.snmp_community || 'public';
    els.formError.classList.remove('is-visible');
    els.formError.textContent = '';
    els.formModalTitle.innerHTML = '<i class="fa fa-pencil"></i> <span>' + (CFG.isBn ? 'ডিভাইস এডিট করুন' : 'Edit Device') + '</span>';
    openModal(els.formModal);
    setTimeout(function(){ els.fieldName.focus(); }, 40);
  }

  function renderDetailsModal(d, events) {
    state.detailDeviceId = d.id;
    els.detTitleText.textContent = d.name;
    els.detName.textContent = d.name;
    if (els.detCategory) {
      els.detCategory.textContent = categoryLabel(d.category === 'ap' ? 'ap' : 'radio_link', false);
    }
    els.detIp.textContent = d.ip_address;
    if (els.detMac) els.detMac.textContent = d.mac_address ? d.mac_address : '--';
    if (els.detVendor) els.detVendor.textContent = d.vendor ? d.vendor : '--';
    els.detModel.textContent = d.device_model ? d.device_model : '--';
    els.detFirmware.textContent = d.firmware_version ? d.firmware_version : '--';
    els.detStatus.innerHTML = statusBadgeHtml(d);

    if (d.last_rtt_ms !== null && d.last_rtt_ms !== undefined && d.current_status !== 'offline') {
      var lossTxt = (d.last_packet_loss !== null && d.last_packet_loss !== undefined) ? (' (' + d.last_packet_loss + '% loss)') : '';
      els.detRtt.textContent = d.last_rtt_ms + ' ms' + lossTxt;
    } else {
      els.detRtt.textContent = '--';
    }

    if (d.link_uptime_seconds !== null && d.link_uptime_seconds !== undefined && d.current_status !== 'offline') {
      var staNote = (d.connected_stations && d.connected_stations > 1) ? (' (' + d.connected_stations + ' stations)') : '';
      els.detConnTime.textContent = formatDuration(d.link_uptime_seconds) + staNote;
    } else if (d.current_status === 'online' && d.current_uptime_seconds !== null && d.current_uptime_seconds !== undefined) {
      els.detConnTime.textContent = formatDuration(d.current_uptime_seconds) + (CFG.isBn ? ' (পর্যবেক্ষিত)' : ' (observed)');
    } else {
      els.detConnTime.textContent = '--';
    }

    if (d.device_uptime_seconds !== null && d.device_uptime_seconds !== undefined && d.current_status !== 'offline') {
      els.detPowerUptime.textContent = formatDuration(d.device_uptime_seconds);
    } else {
      els.detPowerUptime.textContent = '--';
    }

    var radioParts = [];
    if (d.radio_mode) radioParts.push(d.radio_mode);
    if (d.signal_dbm !== null && d.signal_dbm !== undefined) {
      var sigStr = d.signal_dbm + ' dBm';
      if (d.noise_floor_dbm !== null && d.noise_floor_dbm !== undefined) {
        sigStr += ' / Noise ' + d.noise_floor_dbm + ' dBm';
      }
      radioParts.push(sigStr);
    }
    if (d.ccq_percent !== null && d.ccq_percent !== undefined) {
      radioParts.push('CCQ ' + d.ccq_percent + '%');
    }
    if (radioParts.length > 0 && els.detRadioWrap && els.detRadio) {
      els.detRadio.textContent = radioParts.join(' · ');
      els.detRadioWrap.style.display = 'block';
    } else if (els.detRadioWrap) {
      els.detRadioWrap.style.display = 'none';
    }

    var linkParts = [];
    if (d.ssid) linkParts.push(d.ssid);
    if (d.frequency_mhz !== null && d.frequency_mhz !== undefined) linkParts.push(d.frequency_mhz + ' MHz');
    if (d.tx_rate_mbps !== null && d.tx_rate_mbps !== undefined) {
      var rateStr = 'TX ' + d.tx_rate_mbps;
      if (d.rx_rate_mbps !== null && d.rx_rate_mbps !== undefined) rateStr += ' / RX ' + d.rx_rate_mbps;
      linkParts.push(rateStr + ' Mbps');
    }
    if (linkParts.length > 0 && els.detLinkWrap && els.detLink) {
      els.detLink.textContent = linkParts.join(' · ');
      els.detLinkWrap.style.display = 'block';
    } else if (els.detLinkWrap) {
      els.detLinkWrap.style.display = 'none';
    }

    if (els.detSnmpHint) {
      var hasTelemetry = !!(d.device_model || d.firmware_version || (d.device_uptime_seconds !== null && d.device_uptime_seconds !== undefined) || (d.link_uptime_seconds !== null && d.link_uptime_seconds !== undefined));
      els.detSnmpHint.classList.toggle('is-visible', d.current_status === 'online' && !hasTelemetry);
    }

    els.detLastConn.textContent = formatTs(d.last_connected_at);
    els.detLastDisc.textContent = formatTs(d.last_disconnected_at);

    var downVal = (d.last_downtime_seconds !== null && d.last_downtime_seconds !== undefined)
      ? formatDuration(d.last_downtime_seconds)
      : ((d.current_downtime_seconds !== null && d.current_downtime_seconds !== undefined) ? (formatDuration(d.current_downtime_seconds) + ' (ongoing)') : '--');
    els.detDowntime.textContent = downVal;

    if (d.description) {
      els.detDesc.textContent = d.description;
      els.detDescWrap.style.display = 'block';
    } else {
      els.detDescWrap.style.display = 'none';
    }

    if (d.is_stale_observation && d.unmonitored_elapsed_seconds > 0) {
      els.detGapText.textContent = (CFG.isBn
        ? 'সর্বশেষ পর্যবেক্ষিত স্ট্যাটাস (' + formatTs(d.last_observed_at) + ')। পেজ বন্ধ থাকায় ' + formatDuration(d.unmonitored_elapsed_seconds) + ' সময় মনিটর করা হয়নি — এই সময়কে অফলাইন ডাউনটাইম হিসেবে গণনা করা হয়নি।'
        : 'Showing last observed status from ' + formatTs(d.last_observed_at) + '. Unmonitored interval of ' + formatDuration(d.unmonitored_elapsed_seconds) + ' while page was closed is never counted as offline downtime.');
      els.detGapNotice.classList.add('is-visible');
    } else {
      els.detGapNotice.classList.remove('is-visible');
    }

    els.detPingBtn.disabled = !d.is_enabled;
    var safeUrl = safeHttpUrl(d.web_url);
    if (safeUrl) {
      els.detWebLink.href = safeUrl;
      els.detWebLink.style.display = 'inline-flex';
    } else {
      els.detWebLink.style.display = 'none';
    }

    if (!events || events.length === 0) {
      els.detHistory.innerHTML = '<div style="font-size:12px;color:#94a3b8;padding:10px 4px;">' +
        (CFG.isBn ? 'এখনও কোনো স্ট্যাটাস পরিবর্তনের ইতিহাস রেকর্ড হয়নি।' : 'No connection status transitions recorded yet.') + '</div>';
    } else {
      var h = '';
      events.forEach(function(ev){
        var label = ev.event_type;
        var icon = 'fa-circle';
        if (ev.event_type === 'online') { label = CFG.isBn ? 'অনলাইন' : 'Online'; icon = 'fa-check-circle'; }
        else if (ev.event_type === 'offline') { label = CFG.isBn ? 'অফলাইন' : 'Offline'; icon = 'fa-times-circle'; }
        else if (ev.event_type === 'unmonitored_gap') { label = CFG.isBn ? 'অপর্যবেক্ষিত বিরতি' : 'Unmonitored Gap'; icon = 'fa-pause-circle'; }
        else if (ev.event_type === 'disabled') { label = CFG.isBn ? 'মনিটরিং বন্ধ' : 'Monitoring Disabled'; icon = 'fa-ban'; }
        else if (ev.event_type === 'enabled') { label = CFG.isBn ? 'মনিটরিং চালু' : 'Monitoring Enabled'; icon = 'fa-play-circle'; }

        var extras = [];
        if (ev.rtt_ms !== null && ev.rtt_ms !== undefined) extras.push(ev.rtt_ms + ' ms');
        if (ev.duration_seconds !== null && ev.duration_seconds !== undefined) {
          extras.push((ev.event_type === 'unmonitored_gap' ? 'Gap: ' : 'Duration: ') + formatDuration(ev.duration_seconds));
        }

        h += '<div class="ngw-ubnt-history-item">' +
          '<div style="min-width:0;">' +
            '<div class="ngw-ubnt-ev-tag ev-' + esc(ev.event_type) + '"><i class="fa ' + icon + '"></i> ' + esc(label) +
              (extras.length ? ' <span class="ngw-ubnt-mono" style="opacity:0.85;font-weight:600;">(' + esc(extras.join(' • ')) + ')</span>' : '') +
            '</div>' +
            (ev.note ? '<div style="margin-top:3px;color:#94a3b8;font-size:11.5px;">' + esc(ev.note) + '</div>' : '') +
          '</div>' +
          '<div class="ngw-ubnt-mono" style="font-size:11.5px;color:#94a3b8;white-space:nowrap;">' + esc(formatTs(ev.occurred_at)) + '</div>' +
          '</div>';
      });
      els.detHistory.innerHTML = h;
    }
  }

  function loadDeviceDetails(deviceId, silent) {
    if (!silent) {
      els.detHistory.innerHTML = '<div style="font-size:12px;color:#94a3b8;padding:10px 4px;"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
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
    els.detPingBtn.disabled = true;

    apiPost('ping_one', { id: deviceId })
      .then(function(res){
        if (!res || !res.ok) {
          showToast((res && res.error) ? res.error : 'Ping failed', true);
          return;
        }
        applyListPayload(res);
        if (res.router_connected === false) {
          showConnBanner(res.router_error || 'Router API connection failed.');
          showToast(res.router_error || 'Router API connection failed', true);
        } else {
          showConnBanner('');
          if (res.device) {
            var msg = res.device.name + ': ' + (res.device.current_status === 'online'
              ? ('Online (' + (res.device.last_rtt_ms != null ? res.device.last_rtt_ms + ' ms' : 'OK') + ')')
              : (res.device.current_status === 'offline' ? 'Offline' : ('No reply (' + res.device.consecutive_failures + '/' + res.device.failure_threshold + ')')));
            showToast(msg, res.device.current_status === 'offline');
            if (state.detailDeviceId === deviceId && els.detailsModal.classList.contains('is-open')) {
              renderDetailsModal(res.device, res.events || []);
            }
          }
        }
      })
      .catch(function(){ showToast('Ping request failed', true); })
      .finally(function(){
        state.pingingDeviceId = null;
        render();
        if (state.detailDeviceId === deviceId) {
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

  // Event Bindings
  if (els.addBtn) els.addBtn.addEventListener('click', openAddModal);
  if (els.emptyAddBtn) els.emptyAddBtn.addEventListener('click', openAddModal);
  if (els.retryConnBtn) els.retryConnBtn.addEventListener('click', function(){ runPollCycle(true); });

  if (els.searchInput) {
    els.searchInput.addEventListener('input', function(){
      state.search = this.value || '';
      render();
    });
  }

  // Clickable KPI boxes act as filters (clicking active non-total box resets to 'all')
  if (els.kpiFilters) {
    els.kpiFilters.addEventListener('click', function(e){
      var card = e.target.closest('[data-kpi-filter]');
      if (!card) return;
      var nextFilter = card.getAttribute('data-kpi-filter') || 'all';
      if (state.filter === nextFilter && nextFilter !== 'all') {
        state.filter = 'all';
      } else {
        state.filter = nextFilter;
      }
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
      var snmpVal = els.fieldSnmp ? els.fieldSnmp.value.trim() : 'public';

      if (!nameVal) {
        els.formError.textContent = CFG.isBn ? 'ডিভাইসের নাম দিন।' : 'Device Name is required.';
        els.formError.classList.add('is-visible');
        return;
      }
      if (!/^(?:25[0-5]|2[0-4]\d|1?\d?\d)(?:\.(?:25[0-5]|2[0-4]\d|1?\d?\d)){3}$/.test(ipVal)) {
        els.formError.textContent = CFG.isBn ? 'সঠিক Static IPv4 অ্যাড্রেস দিন (যেমন 192.168.1.20)।' : 'Please enter a valid IPv4 address (e.g. 192.168.1.20).';
        els.formError.classList.add('is-visible');
        return;
      }

      els.formError.classList.remove('is-visible');
      els.formSubmitBtn.disabled = true;

      var action = idVal ? 'edit' : 'add';
      var payload = {
        category: catVal,
        name: nameVal,
        ip_address: ipVal,
        description: descVal,
        web_scheme: schemeVal,
        web_port: portVal,
        snmp_community: snmpVal || 'public'
      };
      if (idVal) payload.id = idVal;

      apiPost(action, payload)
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
        .finally(function(){
          els.formSubmitBtn.disabled = false;
        });
    });
  }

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
        .finally(function(){
          els.confirmDeleteBtn.disabled = false;
          state.deleteDeviceId = null;
        });
    });
  }

  if (els.detPingBtn) {
    els.detPingBtn.addEventListener('click', function(){
      if (state.detailDeviceId) pingSingleDevice(state.detailDeviceId);
    });
  }

  // Delegate three-dot trigger clicks inside table & mobile cards
  function handleMenuToggleClick(e) {
    var toggleBtn = e.target.closest('[data-ubnt-menu-toggle]');
    if (!toggleBtn) return;
    e.preventDefault();
    e.stopPropagation();
    var id = parseInt(toggleBtn.getAttribute('data-id'), 10);
    if (!id) return;
    openActionMenu(id, toggleBtn);
  }
  if (els.tableBody) els.tableBody.addEventListener('click', handleMenuToggleClick);
  if (els.mobileCards) els.mobileCards.addEventListener('click', handleMenuToggleClick);

  // Delegate clicks inside the portaled three-dot action menu
  if (els.actionMenu) {
    els.actionMenu.addEventListener('click', function(e){
      var item = e.target.closest('[data-act]');
      if (!item || item.disabled) return;
      var act = item.getAttribute('data-act');
      if (act === 'web') {
        closeActionMenu();
        return;
      }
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

  // Outside clicks & modal close handlers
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
      closeModal(els.deleteModal);
    }
  });

  // Silent Active-Page-Only Background Polling Lifecycle
  document.addEventListener('visibilitychange', function(){
    if (!state.pageAlive) return;
    if (document.hidden) {
      stopPollTimer();
      if (state.pollAbort) {
        try { state.pollAbort.abort(); } catch (e) {}
      }
    } else {
      runPollCycle(false);
    }
  });

  function shutdownMonitoring() {
    state.pageAlive = false;
    stopPollTimer();
    if (state.pollAbort) {
      try { state.pollAbort.abort(); } catch (e) {}
    }
  }
  window.addEventListener('pagehide', shutdownMonitoring);
  window.addEventListener('beforeunload', shutdownMonitoring);

  // Boot
  loadInitialList();
})();
</script>
