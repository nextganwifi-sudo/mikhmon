<?php
/*
 * NextGan WiFi Solution — Ubiquiti Device Management / Radio Link Monitoring View
 * Matches existing Dark Navy / Blue-Cyan / Glass design across all 4 UIs & 5 themes.
 */

if (!isset($_SESSION['mikhmon'])) {
    header("Location:../admin.php?id=login");
    exit;
}

$ubntSession = isset($session) ? (string)$session : '';
$ubntRouterLabel = (!empty($hotspotname) && $hotspotname !== $ubntSession)
    ? ($hotspotname . ' (' . $ubntSession . ')')
    : $ubntSession;
$ubntCsrf = function_exists('ngwCsrfToken') ? ngwCsrfToken('ngw_ubiquiti_csrf') : '';
$ubntCanManage = function_exists('hasResellerPermission') ? hasResellerPermission('manage_ubiquiti_devices') : true;
$ubntIsBn = (isset($langid) && $langid === 'bn');
?>

<style>
/* Ubiquiti / Radio Link Monitoring — Theme-Aware Scoped Styles */
.ngw-ubnt-wrap {
  --ubnt-bg: rgba(15, 23, 42, 0.72);
  --ubnt-surface: rgba(15, 23, 42, 0.84);
  --ubnt-surface-2: rgba(30, 41, 59, 0.62);
  --ubnt-border: rgba(148, 163, 184, 0.18);
  --ubnt-border-strong: rgba(56, 189, 248, 0.34);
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
  --ubnt-gray-bg: rgba(148, 163, 184, 0.14);
  --ubnt-gray-bd: rgba(148, 163, 184, 0.32);
  --ubnt-row-hover: rgba(14, 165, 233, 0.08);
  padding: 6px 4px 18px;
  max-width: 100%;
  box-sizing: border-box;
  color: var(--ubnt-text);
}

/* Light theme adaptation */
body.light .ngw-ubnt-wrap,
html[data-theme="light"] .ngw-ubnt-wrap {
  --ubnt-bg: rgba(255, 255, 255, 0.92);
  --ubnt-surface: #ffffff;
  --ubnt-surface-2: #f8fafc;
  --ubnt-border: rgba(15, 23, 42, 0.12);
  --ubnt-border-strong: rgba(14, 165, 233, 0.38);
  --ubnt-text: #0f172a;
  --ubnt-muted: #64748b;
  --ubnt-row-hover: rgba(14, 165, 233, 0.06);
}

/* Crystal Glass (Aurora) adaptation */
body.ngw-ui-aurora .ngw-ubnt-wrap {
  --ubnt-bg: rgba(15, 23, 42, 0.48);
  --ubnt-surface: rgba(15, 23, 42, 0.56);
  --ubnt-surface-2: rgba(30, 41, 59, 0.46);
  --ubnt-border: rgba(255, 255, 255, 0.14);
}
body.ngw-ui-aurora.light .ngw-ubnt-wrap {
  --ubnt-bg: rgba(255, 255, 255, 0.72);
  --ubnt-surface: rgba(255, 255, 255, 0.78);
  --ubnt-surface-2: rgba(241, 245, 249, 0.72);
  --ubnt-border: rgba(15, 23, 42, 0.12);
}

.ngw-ubnt-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 14px 16px;
  margin-bottom: 12px;
  border-radius: 12px;
  background: var(--ubnt-surface);
  border: 1px solid var(--ubnt-border);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
}

.ngw-ubnt-title-group {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}

.ngw-ubnt-title-icon {
  width: 40px;
  height: 40px;
  border-radius: 10px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, rgba(14, 165, 233, 0.24), rgba(37, 99, 235, 0.24));
  border: 1px solid var(--ubnt-border-strong);
  color: #38bdf8;
  font-size: 18px;
  flex-shrink: 0;
}

.ngw-ubnt-title-text h2 {
  margin: 0;
  font-size: 16px;
  font-weight: 700;
  line-height: 1.25;
  color: var(--ubnt-text);
}

.ngw-ubnt-subtitle {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: 3px;
  font-size: 12px;
  color: var(--ubnt-muted);
}

.ngw-ubnt-router-tag {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 8px;
  border-radius: 6px;
  font-size: 11px;
  font-weight: 600;
  background: rgba(14, 165, 233, 0.14);
  border: 1px solid rgba(56, 189, 248, 0.30);
  color: #38bdf8;
}

body.light .ngw-ubnt-router-tag {
  color: #0369a1;
  background: rgba(14, 165, 233, 0.12);
}

.ngw-ubnt-live-indicator {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 11px;
  font-weight: 600;
  color: var(--ubnt-muted);
}

.ngw-ubnt-live-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ubnt-green);
  box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.22);
}

.ngw-ubnt-live-dot.is-checking {
  background: var(--ubnt-accent);
  box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.26);
  animation: ngwUbntPulse 1s infinite;
}

.ngw-ubnt-live-dot.is-paused {
  background: var(--ubnt-amber);
  box-shadow: none;
}

.ngw-ubnt-live-dot.is-error {
  background: var(--ubnt-red);
  box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.24);
}

@keyframes ngwUbntPulse {
  0%, 100% { opacity: 1; transform: scale(1); }
  50% { opacity: 0.45; transform: scale(0.85); }
}

.ngw-ubnt-header-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.ngw-ubnt-interval-wrap {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0 8px;
  height: 34px;
  border-radius: 8px;
  background: var(--ubnt-surface-2);
  border: 1px solid var(--ubnt-border);
  font-size: 12px;
  color: var(--ubnt-muted);
}

.ngw-ubnt-interval-wrap select {
  background: transparent !important;
  border: none !important;
  color: var(--ubnt-text) !important;
  font-size: 12px !important;
  font-weight: 600 !important;
  padding: 2px 4px !important;
  margin: 0 !important;
  height: auto !important;
  min-width: 64px;
  outline: none !important;
  box-shadow: none !important;
  cursor: pointer;
}

.ngw-ubnt-interval-wrap select option {
  background: #0f172a;
  color: #f8fafc;
}
body.light .ngw-ubnt-interval-wrap select option {
  background: #ffffff;
  color: #0f172a;
}

.ngw-ubnt-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border-radius: 8px;
  font-size: 12.5px;
  font-weight: 600;
  white-space: nowrap;
  flex-shrink: 0;
  cursor: pointer;
  border: 1px solid var(--ubnt-border);
  background: var(--ubnt-surface-2);
  color: var(--ubnt-text);
  transition: background 0.16s ease, border-color 0.16s ease, transform 0.12s ease;
  text-decoration: none;
}

.ngw-ubnt-btn:hover {
  border-color: var(--ubnt-border-strong);
  background: rgba(14, 165, 233, 0.14);
  color: var(--ubnt-text);
}

.ngw-ubnt-btn:disabled {
  opacity: 0.52;
  cursor: not-allowed;
}

.ngw-ubnt-btn-primary {
  background: linear-gradient(135deg, #0284c7, #2563eb) !important;
  border-color: rgba(56, 189, 248, 0.45) !important;
  color: #ffffff !important;
  box-shadow: 0 4px 14px rgba(14, 165, 233, 0.25);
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
  padding: 11px 14px;
  margin-bottom: 12px;
  border-radius: 10px;
  background: var(--ubnt-red-bg);
  border: 1px solid var(--ubnt-red-bd);
  color: #fecaca;
  font-size: 12.5px;
}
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
  gap: 9px;
  min-width: 0;
  flex: 1 1 260px;
}

/* KPI Summary Strip */
.ngw-ubnt-kpis {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  margin-bottom: 12px;
}

.ngw-ubnt-kpi {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 13px 16px;
  border-radius: 12px;
  background: var(--ubnt-surface);
  border: 1px solid var(--ubnt-border);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
}

.ngw-ubnt-kpi-label {
  font-size: 11.5px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--ubnt-muted);
}

.ngw-ubnt-kpi-value {
  margin-top: 4px;
  font-size: 24px;
  font-weight: 800;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
  color: var(--ubnt-text);
}

.ngw-ubnt-kpi-icon {
  width: 38px;
  height: 38px;
  border-radius: 10px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 16px;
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

/* Main Panel (Search + Table) */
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
  gap: 10px;
  padding: 12px 14px;
  border-bottom: 1px solid var(--ubnt-border);
}

.ngw-ubnt-search-wrap {
  position: relative;
  flex: 1 1 230px;
  max-width: 340px;
}

.ngw-ubnt-search-wrap i {
  position: absolute;
  left: 11px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--ubnt-muted);
  font-size: 13px;
  pointer-events: none;
}

.ngw-ubnt-search-wrap input {
  width: 100%;
  height: 34px;
  padding: 0 12px 0 32px !important;
  border-radius: 8px !important;
  border: 1px solid var(--ubnt-border) !important;
  background: var(--ubnt-surface-2) !important;
  color: var(--ubnt-text) !important;
  font-size: 12.5px !important;
  box-sizing: border-box !important;
  margin: 0 !important;
}

.ngw-ubnt-search-wrap input:focus {
  border-color: var(--ubnt-accent) !important;
  outline: none !important;
}

.ngw-ubnt-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.ngw-ubnt-filter-tab {
  height: 30px;
  padding: 0 10px;
  border-radius: 7px;
  border: 1px solid var(--ubnt-border);
  background: transparent;
  color: var(--ubnt-muted);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.14s ease;
}

.ngw-ubnt-filter-tab:hover {
  color: var(--ubnt-text);
  border-color: var(--ubnt-border-strong);
}

.ngw-ubnt-filter-tab.is-active {
  background: rgba(14, 165, 233, 0.18);
  border-color: rgba(56, 189, 248, 0.45);
  color: #38bdf8;
}
body.light .ngw-ubnt-filter-tab.is-active {
  color: #0369a1;
  background: rgba(14, 165, 233, 0.14);
}

.ngw-ubnt-last-sync {
  font-size: 11.5px;
  color: var(--ubnt-muted);
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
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
  padding: 11px 14px;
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

.ngw-ubnt-dev-name {
  font-weight: 700;
  color: var(--ubnt-text);
  line-height: 1.3;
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
body.light .ngw-ubnt-status-badge.st-online { color: #15803d; }
.ngw-ubnt-status-badge.st-online .ngw-ubnt-status-dot { background: var(--ubnt-green); }

.ngw-ubnt-status-badge.st-retrying {
  background: var(--ubnt-amber-bg);
  border: 1px solid var(--ubnt-amber-bd);
  color: #fbbf24;
}
body.light .ngw-ubnt-status-badge.st-retrying { color: #b45309; }
.ngw-ubnt-status-badge.st-retrying .ngw-ubnt-status-dot { background: var(--ubnt-amber); }

.ngw-ubnt-status-badge.st-offline {
  background: var(--ubnt-red-bg);
  border: 1px solid var(--ubnt-red-bd);
  color: #f87171;
}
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

/* Action Icon Buttons */
.ngw-ubnt-actions {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  white-space: nowrap;
}

.ngw-ubnt-act-btn {
  width: 29px;
  height: 29px;
  padding: 0 !important;
  border-radius: 7px !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  border: 1px solid var(--ubnt-border) !important;
  background: var(--ubnt-surface-2) !important;
  color: var(--ubnt-text) !important;
  font-size: 12.5px !important;
  cursor: pointer;
  text-decoration: none !important;
  transition: all 0.14s ease;
}

.ngw-ubnt-act-btn:hover {
  border-color: var(--ubnt-border-strong) !important;
  background: rgba(14, 165, 233, 0.18) !important;
  color: #38bdf8 !important;
}
body.light .ngw-ubnt-act-btn:hover { color: #0284c7 !important; }

.ngw-ubnt-act-btn.act-del:hover {
  border-color: var(--ubnt-red-bd) !important;
  background: var(--ubnt-red-bg) !important;
  color: #f87171 !important;
}
body.light .ngw-ubnt-act-btn.act-del:hover { color: #dc2626 !important; }

.ngw-ubnt-act-btn:disabled {
  opacity: 0.42;
  cursor: not-allowed;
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
  padding: 12px;
}

.ngw-ubnt-card-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px;
}

.ngw-ubnt-card-meta {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  margin-top: 10px;
  padding-top: 9px;
  border-top: 1px solid var(--ubnt-border);
  font-size: 11.5px;
}

.ngw-ubnt-card-meta-lbl {
  color: var(--ubnt-muted);
  font-size: 10.5px;
  text-transform: uppercase;
  letter-spacing: 0.03em;
}

.ngw-ubnt-card-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
  padding-top: 9px;
  border-top: 1px solid var(--ubnt-border);
}

/* Empty & Loading States */
.ngw-ubnt-empty {
  padding: 40px 20px;
  text-align: center;
  color: var(--ubnt-muted);
}

.ngw-ubnt-empty-icon {
  width: 54px;
  height: 54px;
  margin: 0 auto 12px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 22px;
  background: rgba(14, 165, 233, 0.12);
  border: 1px solid var(--ubnt-border-strong);
  color: #38bdf8;
}

.ngw-ubnt-empty h4 {
  margin: 0 0 6px;
  font-size: 15px;
  color: var(--ubnt-text);
}

.ngw-ubnt-empty p {
  margin: 0 auto 16px;
  max-width: 420px;
  font-size: 12.5px;
  line-height: 1.5;
}

.ngw-ubnt-skeleton-row td {
  padding: 13px 14px;
}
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

/* Portaled Modals (attached to document.body) */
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

.ngw-ubnt-modal-backdrop.is-open {
  display: flex;
}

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

.ngw-ubnt-modal.is-wide {
  max-width: 680px;
}

body.light .ngw-ubnt-modal {
  background: #ffffff;
  color: #0f172a;
  border-color: rgba(15, 23, 42, 0.14);
}

.ngw-ubnt-modal-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 14px 18px;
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
.ngw-ubnt-modal-close:hover {
  background: rgba(148, 163, 184, 0.16);
}

.ngw-ubnt-modal-body {
  padding: 16px 18px;
  overflow-y: auto;
  flex: 1 1 auto;
}

.ngw-ubnt-modal-foot {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  padding: 12px 18px;
  border-top: 1px solid rgba(148, 163, 184, 0.18);
  background: rgba(15, 23, 42, 0.35);
}
body.light .ngw-ubnt-modal-foot {
  background: #f8fafc;
}

.ngw-ubnt-field {
  margin-bottom: 13px;
}
.ngw-ubnt-field:last-child {
  margin-bottom: 0;
}
.ngw-ubnt-field label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  margin-bottom: 5px;
  color: #cbd5e1;
}
body.light .ngw-ubnt-field label {
  color: #334155;
}
.ngw-ubnt-field input,
.ngw-ubnt-field textarea,
.ngw-ubnt-field select {
  width: 100%;
  padding: 9px 11px !important;
  border-radius: 8px !important;
  border: 1px solid rgba(148, 163, 184, 0.26) !important;
  background: rgba(30, 41, 59, 0.72) !important;
  color: #f8fafc !important;
  font-size: 13px !important;
  box-sizing: border-box !important;
  margin: 0 !important;
}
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
body.light .ngw-ubnt-form-error {
  background: #fef2f2;
  color: #b91c1c;
}
.ngw-ubnt-form-error.is-visible {
  display: block;
}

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
body.light .ngw-ubnt-detail-notice {
  background: #fffbeb;
  color: #92400e;
}
.ngw-ubnt-detail-notice.is-visible {
  display: flex;
}

.ngw-ubnt-detail-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
  margin-bottom: 16px;
}

.ngw-ubnt-detail-box {
  padding: 10px 12px;
  border-radius: 9px;
  background: rgba(30, 41, 59, 0.56);
  border: 1px solid rgba(148, 163, 184, 0.16);
}
body.light .ngw-ubnt-detail-box {
  background: #f8fafc;
  border-color: rgba(15, 23, 42, 0.1);
}
.ngw-ubnt-detail-lbl {
  font-size: 10.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #94a3b8;
}
body.light .ngw-ubnt-detail-lbl { color: #64748b; }
.ngw-ubnt-detail-val {
  margin-top: 4px;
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
  max-height: 250px;
  overflow-y: auto;
  padding-right: 2px;
}

.ngw-ubnt-history-item {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
  padding: 9px 11px;
  border-radius: 8px;
  background: rgba(30, 41, 59, 0.45);
  border: 1px solid rgba(148, 163, 184, 0.14);
  font-size: 12px;
}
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
body.light .ngw-ubnt-ev-tag.ev-online { color: #15803d; }
body.light .ngw-ubnt-ev-tag.ev-offline { color: #b91c1c; }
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
  max-width: 340px;
}
.ngw-ubnt-toast.is-show { display: inline-flex; }
.ngw-ubnt-toast.is-err { border-color: rgba(239, 68, 68, 0.55); }

/* Responsive Breakpoints */
@media (max-width: 767px) {
  .ngw-ubnt-header { padding: 12px; }
  .ngw-ubnt-header-actions { width: 100%; justify-content: flex-start; }
  .ngw-ubnt-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 7px; }
  .ngw-ubnt-kpi { padding: 10px 10px; }
  .ngw-ubnt-kpi-value { font-size: 20px; }
  .ngw-ubnt-kpi-icon { display: none; }
  .ngw-ubnt-table-wrap { display: none; }
  .ngw-ubnt-cards { display: flex; }
  .ngw-ubnt-detail-grid { grid-template-columns: 1fr; }
  .ngw-ubnt-field-row { grid-template-columns: 1fr; }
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
        <h2><?= $ubntIsBn ? 'Ubiquiti ডিভাইস ও রেডিও লিংক মনিটরিং' : 'Ubiquiti Device Management — Radio Link'; ?></h2>
        <div class="ngw-ubnt-subtitle">
          <span class="ngw-ubnt-router-tag"><i class="fa fa-server"></i> <?= htmlspecialchars($ubntRouterLabel, ENT_QUOTES, 'UTF-8'); ?></span>
          <span class="ngw-ubnt-live-indicator" id="ubntLiveIndicator">
            <span class="ngw-ubnt-live-dot" id="ubntLiveDot"></span>
            <span id="ubntLiveText"><?= $ubntIsBn ? 'সক্রিয় মনিটরিং চালু' : 'Active Page Monitoring'; ?></span>
          </span>
        </div>
      </div>
    </div>

    <div class="ngw-ubnt-header-actions">
      <label class="ngw-ubnt-interval-wrap" title="<?= $ubntIsBn ? 'পিং ইন্টারভাল' : 'Ping Interval'; ?>">
        <i class="fa fa-clock-o"></i>
        <select id="ubntIntervalSelect" <?= $ubntCanManage ? '' : 'disabled'; ?>>
          <option value="15">15s</option>
          <option value="30" selected>30s</option>
          <option value="60">60s</option>
          <option value="120">120s</option>
        </select>
      </label>

      <button type="button" id="ubntRefreshBtn" class="ngw-ubnt-btn ngw-gl-raw">
        <i class="fa fa-refresh" id="ubntRefreshIcon"></i>
        <span><?= $ubntIsBn ? 'রিফ্রেশ' : 'Refresh'; ?></span>
      </button>

      <?php if ($ubntCanManage) { ?>
      <button type="button" id="ubntAddBtn" class="ngw-ubnt-btn ngw-ubnt-btn-primary ngw-gl-raw">
        <i class="fa fa-plus"></i>
        <span><?= $ubntIsBn ? 'ডিভাইস যোগ করুন' : 'Add Device'; ?></span>
      </button>
      <?php } ?>
    </div>
  </div>

  <!-- Router Connection Alert Banner -->
  <div class="ngw-ubnt-banner" id="ubntConnBanner" role="alert">
    <div class="ngw-ubnt-banner-msg">
      <i class="fa fa-exclamation-triangle" style="font-size:16px;flex-shrink:0;"></i>
      <div>
        <strong><?= $ubntIsBn ? 'MikroTik রাউটার API সংযোগ বিচ্ছিন্ন:' : 'MikroTik Router API Connection Issue:'; ?></strong>
        <span id="ubntConnBannerText"></span>
      </div>
    </div>
    <button type="button" id="ubntRetryConnBtn" class="ngw-ubnt-btn ngw-gl-raw">
      <i class="fa fa-refresh"></i> <?= $ubntIsBn ? 'আবার চেষ্টা করুন' : 'Retry Now'; ?>
    </button>
  </div>

  <!-- Top Summary KPIs -->
  <div class="ngw-ubnt-kpis">
    <div class="ngw-ubnt-kpi kpi-total">
      <div>
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'মোট ডিভাইস' : 'Total Devices'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiTotal">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-wifi"></i></div>
    </div>

    <div class="ngw-ubnt-kpi kpi-online">
      <div>
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'অনলাইন ডিভাইস' : 'Online Devices'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiOnline">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-check-circle"></i></div>
    </div>

    <div class="ngw-ubnt-kpi kpi-offline">
      <div>
        <div class="ngw-ubnt-kpi-label"><?= $ubntIsBn ? 'অফলাইন ডিভাইস' : 'Offline Devices'; ?></div>
        <div class="ngw-ubnt-kpi-value" id="ubntKpiOffline">0</div>
      </div>
      <div class="ngw-ubnt-kpi-icon" aria-hidden="true"><i class="fa fa-times-circle"></i></div>
    </div>
  </div>

  <!-- Device List Panel -->
  <div class="ngw-ubnt-panel">
    <div class="ngw-ubnt-toolbar">
      <div class="ngw-ubnt-search-wrap">
        <i class="fa fa-search"></i>
        <input type="text" id="ubntSearchInput" placeholder="<?= $ubntIsBn ? 'ডিভাইসের নাম, IP বা বিবরণ খুঁজুন...' : 'Search device name, IP address, or note...'; ?>" autocomplete="off">
      </div>

      <div class="ngw-ubnt-filters" id="ubntStatusFilters">
        <button type="button" class="ngw-ubnt-filter-tab ngw-gl-raw is-active" data-filter="all"><?= $ubntIsBn ? 'সব' : 'All'; ?></button>
        <button type="button" class="ngw-ubnt-filter-tab ngw-gl-raw" data-filter="online"><?= $ubntIsBn ? 'অনলাইন' : 'Online'; ?></button>
        <button type="button" class="ngw-ubnt-filter-tab ngw-gl-raw" data-filter="offline"><?= $ubntIsBn ? 'অফলাইন' : 'Offline'; ?></button>
        <button type="button" class="ngw-ubnt-filter-tab ngw-gl-raw" data-filter="disabled"><?= $ubntIsBn ? 'বন্ধ' : 'Disabled'; ?></button>
      </div>

      <div class="ngw-ubnt-last-sync" id="ubntLastSyncText">--</div>
    </div>

    <!-- Desktop Table -->
    <div class="ngw-ubnt-table-wrap">
      <table class="ngw-ubnt-table">
        <thead>
          <tr>
            <th><?= $ubntIsBn ? 'ডিভাইসের নাম' : 'Device Name'; ?></th>
            <th><?= $ubntIsBn ? 'IP অ্যাড্রেস' : 'IP Address'; ?></th>
            <th><?= $ubntIsBn ? 'স্ট্যাটাস' : 'Status'; ?></th>
            <th><?= $ubntIsBn ? 'সর্বশেষ সংযুক্ত' : 'Last Connected'; ?></th>
            <th><?= $ubntIsBn ? 'সর্বশেষ বিচ্ছিন্ন' : 'Last Disconnected'; ?></th>
            <th style="text-align:right;"><?= $ubntIsBn ? 'অ্যাকশন' : 'Actions'; ?></th>
          </tr>
        </thead>
        <tbody id="ubntTableBody">
          <tr class="ngw-ubnt-skeleton-row"><td colspan="6"><div class="ngw-ubnt-skel" style="width:100%;"></div></td></tr>
          <tr class="ngw-ubnt-skeleton-row"><td colspan="6"><div class="ngw-ubnt-skel" style="width:88%;"></div></td></tr>
        </tbody>
      </table>
    </div>

    <!-- Mobile Card View -->
    <div class="ngw-ubnt-cards" id="ubntMobileCards"></div>

    <!-- Empty State -->
    <div class="ngw-ubnt-empty" id="ubntEmptyState" style="display:none;">
      <div class="ngw-ubnt-empty-icon"><i class="fa fa-rss"></i></div>
      <h4 id="ubntEmptyTitle"><?= $ubntIsBn ? 'কোনো Ubiquiti ডিভাইস যোগ করা হয়নি' : 'No Ubiquiti devices added yet'; ?></h4>
      <p id="ubntEmptySub"><?= $ubntIsBn ? 'এই রাউটারের নেটওয়ার্কে থাকা Ubiquiti রেডিও ডিভাইসের Static IP যোগ করুন, তারপর রাউটারের API সংযোগ দিয়ে লাইভ স্ট্যাটাস মনিটর করুন।' : 'Add static IP addresses of Ubiquiti radio link devices reachable from this MikroTik router to monitor live uptime and downtime.'; ?></p>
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
      <h3 id="ubntFormModalTitle"><i class="fa fa-plus-circle"></i> <span><?= $ubntIsBn ? 'নতুন Ubiquiti ডিভাইস যোগ করুন' : 'Add Ubiquiti Device'; ?></span></h3>
      <button type="button" class="ngw-ubnt-modal-close ngw-gl-raw" data-close-modal="ubntFormModal" aria-label="Close">&times;</button>
    </div>
    <form id="ubntDeviceForm" novalidate>
      <div class="ngw-ubnt-modal-body">
        <div class="ngw-ubnt-form-error" id="ubntFormError"></div>
        <input type="hidden" id="ubntFieldId" value="">

        <div class="ngw-ubnt-field">
          <label for="ubntFieldName"><?= $ubntIsBn ? 'ডিভাইসের নাম *' : 'Device Name *'; ?></label>
          <input type="text" id="ubntFieldName" maxlength="80" placeholder="e.g. North Tower LiteBeam 5AC" required>
        </div>

        <div class="ngw-ubnt-field">
          <label for="ubntFieldIp"><?= $ubntIsBn ? 'Static IP অ্যাড্রেস *' : 'Static IP Address *'; ?></label>
          <input type="text" id="ubntFieldIp" class="ngw-ubnt-mono" maxlength="45" placeholder="e.g. 192.168.10.21" required>
        </div>

        <div class="ngw-ubnt-field">
          <label for="ubntFieldDesc"><?= $ubntIsBn ? 'বিবরণ (ঐচ্ছিক)' : 'Description (Optional)'; ?></label>
          <textarea id="ubntFieldDesc" rows="2" maxlength="255" placeholder="e.g. Point-to-Point Backhaul — 3.8 km link"></textarea>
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
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'ডিভাইসের নাম' : 'Device Name'; ?></div>
          <div class="ngw-ubnt-detail-val" id="ubntDetName">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'IP অ্যাড্রেস' : 'IP Address'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetIp">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'বর্তমান স্ট্যাটাস' : 'Current Status'; ?></div>
          <div class="ngw-ubnt-detail-val" id="ubntDetStatus">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'পিং রেসপন্স টাইম' : 'Ping Response Time'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetRtt">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'সর্বশেষ সংযুক্ত সময়' : 'Last Successful Connection'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetLastConn">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'সর্বশেষ বিচ্ছিন্ন সময়' : 'Last Disconnected Time'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetLastDisc">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'যাচাইকৃত আপটাইম (বর্তমান / পূর্ববর্তী)' : 'Observed Uptime (Current / Prev)'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetUptime">--</div>
        </div>
        <div class="ngw-ubnt-detail-box">
          <div class="ngw-ubnt-detail-lbl"><?= $ubntIsBn ? 'সর্বশেষ ডাউনটাইম স্থায়িত্ব' : 'Last Verified Downtime'; ?></div>
          <div class="ngw-ubnt-detail-val ngw-ubnt-mono" id="ubntDetDowntime">--</div>
        </div>
      </div>

      <div id="ubntDetDescWrap" class="ngw-ubnt-detail-box" style="margin-bottom:14px;display:none;">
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
      <h3 id="ubntDeleteTitle"><i class="fa fa-trash" style="color:#f87171;"></i> <?= $ubntIsBn ? 'ডিভাইস মুছে ফেলবেন?' : 'Delete Ubiquiti Device?'; ?></h3>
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

  // Portal modals and toast to document.body to avoid clipping inside glass containers
  ['ubntFormModal', 'ubntDetailsModal', 'ubntDeleteModal', 'ubntToast'].forEach(function(id){
    var el = document.getElementById(id);
    if (el && el.parentNode !== document.body) {
      document.body.appendChild(el);
    }
  });

  var state = {
    devices: [],
    summary: { total: 0, online: 0, offline: 0, disabled: 0, unknown: 0 },
    pollIntervalSec: 30,
    failureThreshold: 3,
    filter: 'all',
    search: '',
    loading: true,
    pollInFlight: false,
    pollTimer: null,
    pollAbort: null,
    pageAlive: true,
    detailDeviceId: null,
    deleteDeviceId: null,
    pingingDeviceId: null
  };

  var els = {
    intervalSelect: document.getElementById('ubntIntervalSelect'),
    refreshBtn: document.getElementById('ubntRefreshBtn'),
    refreshIcon: document.getElementById('ubntRefreshIcon'),
    addBtn: document.getElementById('ubntAddBtn'),
    emptyAddBtn: document.getElementById('ubntEmptyAddBtn'),
    connBanner: document.getElementById('ubntConnBanner'),
    connBannerText: document.getElementById('ubntConnBannerText'),
    retryConnBtn: document.getElementById('ubntRetryConnBtn'),
    liveDot: document.getElementById('ubntLiveDot'),
    liveText: document.getElementById('ubntLiveText'),
    kpiTotal: document.getElementById('ubntKpiTotal'),
    kpiOnline: document.getElementById('ubntKpiOnline'),
    kpiOffline: document.getElementById('ubntKpiOffline'),
    searchInput: document.getElementById('ubntSearchInput'),
    statusFilters: document.getElementById('ubntStatusFilters'),
    lastSyncText: document.getElementById('ubntLastSyncText'),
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
    fieldName: document.getElementById('ubntFieldName'),
    fieldIp: document.getElementById('ubntFieldIp'),
    fieldDesc: document.getElementById('ubntFieldDesc'),
    fieldScheme: document.getElementById('ubntFieldScheme'),
    fieldPort: document.getElementById('ubntFieldPort'),
    formSubmitBtn: document.getElementById('ubntFormSubmitBtn'),
    detailsModal: document.getElementById('ubntDetailsModal'),
    detTitleText: document.getElementById('ubntDetTitleText'),
    detGapNotice: document.getElementById('ubntDetGapNotice'),
    detGapText: document.getElementById('ubntDetGapText'),
    detName: document.getElementById('ubntDetName'),
    detIp: document.getElementById('ubntDetIp'),
    detStatus: document.getElementById('ubntDetStatus'),
    detRtt: document.getElementById('ubntDetRtt'),
    detLastConn: document.getElementById('ubntDetLastConn'),
    detLastDisc: document.getElementById('ubntDetLastDisc'),
    detUptime: document.getElementById('ubntDetUptime'),
    detDowntime: document.getElementById('ubntDetDowntime'),
    detDescWrap: document.getElementById('ubntDetDescWrap'),
    detDesc: document.getElementById('ubntDetDesc'),
    detHistory: document.getElementById('ubntDetHistory'),
    detPingBtn: document.getElementById('ubntDetPingBtn'),
    detWebLink: document.getElementById('ubntDetWebLink'),
    deleteModal: document.getElementById('ubntDeleteModal'),
    delName: document.getElementById('ubntDelName'),
    delIp: document.getElementById('ubntDelIp'),
    confirmDeleteBtn: document.getElementById('ubntConfirmDeleteBtn'),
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

  function setLiveIndicator(mode, text) {
    if (!els.liveDot || !els.liveText) return;
    els.liveDot.className = 'ngw-ubnt-live-dot' + (mode ? (' ' + mode) : '');
    els.liveText.textContent = text;
  }

  function showConnBanner(errMsg) {
    if (!els.connBanner) return;
    if (errMsg) {
      els.connBannerText.textContent = errMsg;
      els.connBanner.classList.add('is-visible');
      setLiveIndicator('is-error', CFG.isBn ? 'রাউটার API বিচ্ছিন্ন' : 'Router API Disconnected');
    } else {
      els.connBanner.classList.remove('is-visible');
    }
  }

  function openModal(el) {
    if (el) el.classList.add('is-open');
  }

  function closeModal(el) {
    if (el) el.classList.remove('is-open');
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
      var rtt = (d.last_rtt_ms !== null && d.last_rtt_ms !== undefined) ? (' &middot; ' + esc(d.last_rtt_ms) + ' ms') : '';
      return '<span class="ngw-ubnt-status-badge st-online"><span class="ngw-ubnt-status-dot"></span>' +
        (CFG.isBn ? 'অনলাইন' : 'Online') + rtt + '</span>';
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

  function getFilteredDevices() {
    var q = state.search.trim().toLowerCase();
    return state.devices.filter(function(d){
      if (state.filter !== 'all') {
        if (state.filter === 'disabled' && d.current_status !== 'disabled') return false;
        if (state.filter === 'online' && d.current_status !== 'online') return false;
        if (state.filter === 'offline' && d.current_status !== 'offline') return false;
      }
      if (q !== '') {
        var hay = (d.name + ' ' + d.ip_address + ' ' + (d.description || '')).toLowerCase();
        if (hay.indexOf(q) === -1) return false;
      }
      return true;
    });
  }

  function renderActionsHtml(d) {
    var webUrl = safeHttpUrl(d.web_url);
    var isPinging = (state.pingingDeviceId === d.id);
    var html = '<div class="ngw-ubnt-actions">';
    html += '<button type="button" class="ngw-ubnt-act-btn ngw-gl-raw" data-act="details" data-id="' + d.id + '" title="' + (CFG.isBn ? 'বিস্তারিত দেখুন' : 'View Details') + '"><i class="fa fa-eye"></i></button>';
    html += '<button type="button" class="ngw-ubnt-act-btn ngw-gl-raw" data-act="ping" data-id="' + d.id + '" ' + (!d.is_enabled || isPinging ? 'disabled' : '') + ' title="' + (CFG.isBn ? 'এখনই পিং করুন' : 'Ping Now') + '"><i class="fa ' + (isPinging ? 'fa-spinner fa-spin' : 'fa-bolt') + '"></i></button>';
    if (webUrl) {
      html += '<a class="ngw-ubnt-act-btn ngw-gl-raw" href="' + esc(webUrl) + '" target="_blank" rel="noopener noreferrer" title="' + (CFG.isBn ? 'ডিভাইসের ওয়েব ইন্টারফেস খুলুন' : 'Open Device Web Interface') + '"><i class="fa fa-external-link"></i></a>';
    }
    if (CFG.canManage) {
      html += '<button type="button" class="ngw-ubnt-act-btn ngw-gl-raw" data-act="edit" data-id="' + d.id + '" title="' + (CFG.isBn ? 'এডিট করুন' : 'Edit') + '"><i class="fa fa-pencil"></i></button>';
      html += '<button type="button" class="ngw-ubnt-act-btn ngw-gl-raw" data-act="toggle" data-id="' + d.id + '" title="' + (d.is_enabled ? (CFG.isBn ? 'মনিটরিং বন্ধ করুন' : 'Disable Monitoring') : (CFG.isBn ? 'মনিটরিং চালু করুন' : 'Enable Monitoring')) + '"><i class="fa ' + (d.is_enabled ? 'fa-pause' : 'fa-play') + '"></i></button>';
      html += '<button type="button" class="ngw-ubnt-act-btn act-del ngw-gl-raw" data-act="delete" data-id="' + d.id + '" title="' + (CFG.isBn ? 'মুছে ফেলুন' : 'Delete') + '"><i class="fa fa-trash"></i></button>';
    }
    html += '</div>';
    return html;
  }

  function render() {
    els.kpiTotal.textContent = String(state.summary.total || 0);
    els.kpiOnline.textContent = String(state.summary.online || 0);
    els.kpiOffline.textContent = String(state.summary.offline || 0);

    var filtered = getFilteredDevices();
    if (filtered.length === 0) {
      els.tableBody.innerHTML = '';
      els.mobileCards.innerHTML = '';
      els.emptyState.style.display = 'block';
      if (state.devices.length > 0) {
        els.emptyTitle.textContent = CFG.isBn ? 'কোনো মিল পাওয়া যায়নি' : 'No matching devices found';
        els.emptySub.textContent = CFG.isBn ? 'সার্চ টেক্সট বা স্ট্যাটাস ফিল্টার পরিবর্তন করে আবার দেখুন।' : 'Try adjusting your search query or status filter.';
        if (els.emptyAddBtn) els.emptyAddBtn.style.display = 'none';
      } else {
        els.emptyTitle.textContent = CFG.isBn ? 'কোনো Ubiquiti ডিভাইস যোগ করা হয়নি' : 'No Ubiquiti devices added yet';
        els.emptySub.textContent = CFG.isBn ? 'এই রাউটারের নেটওয়ার্কে থাকা Ubiquiti রেডিও ডিভাইসের Static IP যোগ করুন, তারপর রাউটারের API সংযোগ দিয়ে লাইভ স্ট্যাটাস মনিটর করুন।' : 'Add static IP addresses of Ubiquiti radio link devices reachable from this MikroTik router to monitor live uptime and downtime.';
        if (els.emptyAddBtn) els.emptyAddBtn.style.display = 'inline-flex';
      }
      return;
    }

    els.emptyState.style.display = 'none';

    var rowsHtml = '';
    var cardsHtml = '';

    filtered.forEach(function(d){
      var descLine = d.description ? ('<div class="ngw-ubnt-dev-desc" title="' + esc(d.description) + '">' + esc(d.description) + '</div>') : '';
      var staleNote = d.is_stale_observation ? ('<span class="ngw-ubnt-time-sub">' + (CFG.isBn ? 'সর্বশেষ পর্যবেক্ষিত' : 'Last observed') + '</span>') : '';
      var badge = statusBadgeHtml(d);
      var actions = renderActionsHtml(d);

      rowsHtml += '<tr>' +
        '<td><div class="ngw-ubnt-dev-name">' + esc(d.name) + '</div>' + descLine + '</td>' +
        '<td class="ngw-ubnt-mono">' + esc(d.ip_address) + '</td>' +
        '<td>' + badge + staleNote + '</td>' +
        '<td class="ngw-ubnt-time-cell">' + esc(formatTs(d.last_connected_at)) + '</td>' +
        '<td class="ngw-ubnt-time-cell">' + esc(formatTs(d.last_disconnected_at)) + '</td>' +
        '<td style="text-align:right;">' + actions + '</td>' +
        '</tr>';

      cardsHtml += '<div class="ngw-ubnt-card">' +
        '<div class="ngw-ubnt-card-top">' +
          '<div style="min-width:0;">' +
            '<div class="ngw-ubnt-dev-name">' + esc(d.name) + '</div>' +
            '<div class="ngw-ubnt-mono" style="margin-top:2px;color:var(--ubnt-muted);">' + esc(d.ip_address) + '</div>' +
            descLine +
          '</div>' +
          '<div>' + badge + '</div>' +
        '</div>' +
        '<div class="ngw-ubnt-card-meta">' +
          '<div><div class="ngw-ubnt-card-meta-lbl">' + (CFG.isBn ? 'সর্বশেষ সংযুক্ত' : 'Last Connected') + '</div><div class="ngw-ubnt-mono" style="margin-top:2px;">' + esc(formatTs(d.last_connected_at)) + '</div></div>' +
          '<div><div class="ngw-ubnt-card-meta-lbl">' + (CFG.isBn ? 'সর্বশেষ বিচ্ছিন্ন' : 'Last Disconnected') + '</div><div class="ngw-ubnt-mono" style="margin-top:2px;">' + esc(formatTs(d.last_disconnected_at)) + '</div></div>' +
        '</div>' +
        '<div class="ngw-ubnt-card-actions">' + actions + '</div>' +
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
      state.pollIntervalSec = parseInt(data.settings.poll_interval_seconds, 10) || 30;
      state.failureThreshold = parseInt(data.settings.failure_threshold, 10) || 3;
      if (els.intervalSelect) {
        var optVal = String(state.pollIntervalSec);
        if (els.intervalSelect.querySelector('option[value="' + optVal + '"]')) {
          els.intervalSelect.value = optVal;
        }
      }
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
    if (!state.pageAlive || document.hidden) {
      setLiveIndicator('is-paused', CFG.isBn ? 'ট্যাব লুকানো — মনিটরিং বিরতিতে' : 'Paused (Tab Hidden)');
      return;
    }
    var ms = Math.max(10, state.pollIntervalSec) * 1000;
    state.pollTimer = setTimeout(function(){
      runPollCycle(false);
    }, ms);
  }

  function runPollCycle(isManual) {
    if (!state.pageAlive) return;
    if (!isManual && document.hidden) {
      setLiveIndicator('is-paused', CFG.isBn ? 'ট্যাব লুকানো — মনিটরিং বিরতিতে' : 'Paused (Tab Hidden)');
      return;
    }
    if (state.pollInFlight) {
      return;
    }

    stopPollTimer();
    state.pollInFlight = true;
    if (els.refreshBtn) els.refreshBtn.disabled = true;
    if (els.refreshIcon) els.refreshIcon.classList.add('fa-spin');
    setLiveIndicator('is-checking', CFG.isBn ? 'MikroTik রাউটার দিয়ে পিং চলছে...' : 'Pinging via MikroTik Router...');

    var ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    state.pollAbort = ctrl;

    apiPost('poll', {}, ctrl ? ctrl.signal : undefined)
      .then(function(res){
        if (!state.pageAlive) return;
        if (!res || !res.ok) {
          showConnBanner((res && res.error) ? res.error : 'Unable to reach monitoring endpoint.');
          return;
        }
        applyListPayload(res);
        if (res.router_connected === false) {
          showConnBanner(res.router_error || 'MikroTik router API connection failed.');
        } else {
          showConnBanner('');
          setLiveIndicator('', (CFG.isBn ? 'সক্রিয় মনিটরিং (' : 'Live Monitoring (') + state.pollIntervalSec + 's)');
          if (els.lastSyncText) {
            els.lastSyncText.textContent = (CFG.isBn ? 'শেষ চেক: ' : 'Last checked: ') + formatTs(res.server_time || Math.floor(Date.now() / 1000));
          }
        }
        // Keep open details modal in sync if open
        if (state.detailDeviceId && els.detailsModal.classList.contains('is-open')) {
          loadDeviceDetails(state.detailDeviceId, true);
        }
      })
      .catch(function(err){
        if (err && err.name === 'AbortError') return;
        if (!state.pageAlive) return;
        showConnBanner(CFG.isBn ? 'সার্ভারের সাথে সংযোগে সমস্যা হয়েছে।' : 'Network request failed while polling router.');
      })
      .finally(function(){
        state.pollInFlight = false;
        state.pollAbort = null;
        if (els.refreshBtn) els.refreshBtn.disabled = false;
        if (els.refreshIcon) els.refreshIcon.classList.remove('fa-spin');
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
          // Immediately run active-page poll if there are enabled devices
          var hasEnabled = state.devices.some(function(d){ return d.is_enabled; });
          if (hasEnabled) {
            runPollCycle(false);
          } else {
            setLiveIndicator('', (CFG.isBn ? 'সক্রিয় মনিটরিং (' : 'Live Monitoring (') + state.pollIntervalSec + 's)');
            scheduleNextPoll();
          }
        } else {
          showConnBanner((res && res.error) ? res.error : 'Failed to load Ubiquiti devices.');
          state.loading = false;
          render();
        }
      })
      .catch(function(){
        if (!state.pageAlive) return;
        showConnBanner('Failed to load Ubiquiti devices from server.');
        state.loading = false;
        render();
      });
  }

  function openAddModal() {
    els.fieldId.value = '';
    els.fieldName.value = '';
    els.fieldIp.value = '';
    els.fieldDesc.value = '';
    els.fieldScheme.value = 'http';
    els.fieldPort.value = '80';
    els.formError.classList.remove('is-visible');
    els.formError.textContent = '';
    els.formModalTitle.innerHTML = '<i class="fa fa-plus-circle"></i> <span>' + (CFG.isBn ? 'নতুন Ubiquiti ডিভাইস যোগ করুন' : 'Add Ubiquiti Device') + '</span>';
    openModal(els.formModal);
    setTimeout(function(){ els.fieldName.focus(); }, 40);
  }

  function openEditModal(deviceId) {
    var d = state.devices.find(function(x){ return x.id === deviceId; });
    if (!d) return;
    els.fieldId.value = String(d.id);
    els.fieldName.value = d.name || '';
    els.fieldIp.value = d.ip_address || '';
    els.fieldDesc.value = d.description || '';
    els.fieldScheme.value = (d.web_scheme === 'https') ? 'https' : 'http';
    els.fieldPort.value = String(d.web_port || (d.web_scheme === 'https' ? 443 : 80));
    els.formError.classList.remove('is-visible');
    els.formError.textContent = '';
    els.formModalTitle.innerHTML = '<i class="fa fa-pencil"></i> <span>' + (CFG.isBn ? 'Ubiquiti ডিভাইস এডিট করুন' : 'Edit Ubiquiti Device') + '</span>';
    openModal(els.formModal);
    setTimeout(function(){ els.fieldName.focus(); }, 40);
  }

  function renderDetailsModal(d, events) {
    state.detailDeviceId = d.id;
    els.detTitleText.textContent = d.name;
    els.detName.textContent = d.name;
    els.detIp.textContent = d.ip_address;
    els.detStatus.innerHTML = statusBadgeHtml(d);

    if (d.last_rtt_ms !== null && d.last_rtt_ms !== undefined) {
      var lossTxt = (d.last_packet_loss !== null && d.last_packet_loss !== undefined) ? (' (' + d.last_packet_loss + '% loss)') : '';
      els.detRtt.textContent = d.last_rtt_ms + ' ms' + lossTxt;
    } else {
      els.detRtt.textContent = '--';
    }

    els.detLastConn.textContent = formatTs(d.last_connected_at);
    els.detLastDisc.textContent = formatTs(d.last_disconnected_at);

    var curUp = (d.current_uptime_seconds !== null && d.current_uptime_seconds !== undefined) ? formatDuration(d.current_uptime_seconds) : '--';
    var prevUp = (d.previous_uptime_seconds !== null && d.previous_uptime_seconds !== undefined) ? formatDuration(d.previous_uptime_seconds) : '--';
    els.detUptime.textContent = curUp + ' / ' + prevUp;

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
      .catch(function(){
        showToast('Ping request failed', true);
      })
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

  if (els.refreshBtn) {
    els.refreshBtn.addEventListener('click', function(){ runPollCycle(true); });
  }
  if (els.retryConnBtn) {
    els.retryConnBtn.addEventListener('click', function(){ runPollCycle(true); });
  }

  if (els.intervalSelect) {
    els.intervalSelect.addEventListener('change', function(){
      var val = parseInt(this.value, 10) || 30;
      state.pollIntervalSec = val;
      apiPost('save_settings', { poll_interval_seconds: val })
        .then(function(res){
          if (res && res.ok) {
            showToast((CFG.isBn ? 'পিং ইন্টারভাল সেভ হয়েছে: ' : 'Polling interval saved: ') + val + 's');
            setLiveIndicator('', (CFG.isBn ? 'সক্রিয় মনিটরিং (' : 'Live Monitoring (') + val + 's)');
            scheduleNextPoll();
          }
        })
        .catch(function(){});
    });
  }

  if (els.searchInput) {
    els.searchInput.addEventListener('input', function(){
      state.search = this.value || '';
      render();
    });
  }

  if (els.statusFilters) {
    els.statusFilters.addEventListener('click', function(e){
      var btn = e.target.closest('[data-filter]');
      if (!btn) return;
      state.filter = btn.getAttribute('data-filter') || 'all';
      var all = els.statusFilters.querySelectorAll('[data-filter]');
      for (var i = 0; i < all.length; i++) {
        all[i].classList.toggle('is-active', all[i] === btn);
      }
      render();
    });
  }

  // Auto-update default port when switching HTTP/HTTPS if user hasn't picked a custom port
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
        els.formError.textContent = CFG.isBn ? 'সঠিক Static IPv4 অ্যাড্রেস দিন (যেমন 192.168.1.20)।' : 'Please enter a valid IPv4 address (e.g. 192.168.1.20).';
        els.formError.classList.add('is-visible');
        return;
      }

      els.formError.classList.remove('is-visible');
      els.formSubmitBtn.disabled = true;

      var action = idVal ? 'edit' : 'add';
      var payload = {
        name: nameVal,
        ip_address: ipVal,
        description: descVal,
        web_scheme: schemeVal,
        web_port: portVal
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

  // Delegate table & mobile card action clicks
  function handleActionClick(e) {
    var btn = e.target.closest('[data-act]');
    if (!btn) return;
    var act = btn.getAttribute('data-act');
    var id = parseInt(btn.getAttribute('data-id'), 10);
    if (!id) return;
    if (act === 'details') loadDeviceDetails(id, false);
    else if (act === 'ping') pingSingleDevice(id);
    else if (act === 'edit') openEditModal(id);
    else if (act === 'toggle') toggleDevice(id);
    else if (act === 'delete') openDeleteModal(id);
  }
  if (els.tableBody) els.tableBody.addEventListener('click', handleActionClick);
  if (els.mobileCards) els.mobileCards.addEventListener('click', handleActionClick);

  // Modal close buttons & backdrop click
  document.addEventListener('click', function(e){
    var closeBtn = e.target.closest('[data-close-modal]');
    if (closeBtn) {
      closeModal(document.getElementById(closeBtn.getAttribute('data-close-modal')));
      return;
    }
    if (e.target && e.target.classList && e.target.classList.contains('ngw-ubnt-modal-backdrop')) {
      closeModal(e.target);
    }
  });

  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') {
      closeModal(els.formModal);
      closeModal(els.detailsModal);
      closeModal(els.deleteModal);
    }
  });

  // Strict Active-Page-Only Polling Lifecycle
  document.addEventListener('visibilitychange', function(){
    if (!state.pageAlive) return;
    if (document.hidden) {
      stopPollTimer();
      if (state.pollAbort) {
        try { state.pollAbort.abort(); } catch (e) {}
      }
      setLiveIndicator('is-paused', CFG.isBn ? 'ট্যাব লুকানো — মনিটরিং বিরতিতে' : 'Paused (Tab Hidden)');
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
