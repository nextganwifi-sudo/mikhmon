<?php
/*
 * NextGan WiFi Solution — Ubiquiti Device Management / Radio Link Monitoring
 * Dual-backend storage & monitoring state machine:
 *   - Uses SQLite (PDO pdo_sqlite) when installed in PHP
 *   - Automatically falls back to atomic flock-locked JSON storage (data/ubiquiti_monitor.json)
 *     when pdo_sqlite is not installed on the server (zero extra PHP extensions required).
 */

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/oui.php';

function ngwUbntNormalizeCategory($raw) {
    $c = strtolower(trim((string)$raw));
    if ($c === 'ap' || $c === 'access_point' || $c === 'router_ap') {
        return 'ap';
    }
    return 'radio_link';
}

function ngwUbntDataDir() {
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (is_dir($dir) && !is_file($htaccess)) {
        @file_put_contents($htaccess, "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
    }
    $idx = $dir . DIRECTORY_SEPARATOR . 'index.php';
    if (is_dir($dir) && !is_file($idx)) {
        @file_put_contents($idx, "<?php http_response_code(403); exit;\n");
    }
    return $dir;
}

function ngwUbntDbPath() {
    return ngwUbntDataDir() . DIRECTORY_SEPARATOR . 'ubiquiti_monitor.sqlite';
}

function ngwUbntJsonPath() {
    return ngwUbntDataDir() . DIRECTORY_SEPARATOR . 'ubiquiti_monitor.json';
}

function ngwUbntLockPath() {
    return ngwUbntDataDir() . DIRECTORY_SEPARATOR . 'ubiquiti_monitor.lock';
}

function ngwUbntNormalizeRouterId($session) {
    return trim((string)$session);
}

function ngwUbntCanUsePdoSqlite() {
    return class_exists('PDO') && extension_loaded('pdo_sqlite');
}

function ngwUbntGetStore($forceJson = false) {
    static $cachedStore = null;
    if (!$forceJson && is_array($cachedStore)) {
        return $cachedStore;
    }

    if (!$forceJson && ngwUbntCanUsePdoSqlite()) {
        try {
            $pdo = ngwUbntGetPdo();
            $cachedStore = array('driver' => 'pdo_sqlite', 'pdo' => $pdo);
            return $cachedStore;
        } catch (Exception $e) {
            // Fall through to JSON storage if SQLite driver fails to initialize.
        }
    }

    $dataDir = ngwUbntDataDir();
    if (!is_dir($dataDir) || !is_writable($dataDir)) {
        throw new RuntimeException('Data directory is not writable: ' . $dataDir);
    }
    $jsonPath = ngwUbntJsonPath();
    if (!is_file($jsonPath)) {
        ngwUbntJsonWriteState($jsonPath, ngwUbntDefaultJsonState());
    }
    $store = array(
        'driver' => 'json',
        'path' => $jsonPath,
        'lock' => ngwUbntLockPath(),
    );
    if (!$forceJson) {
        $cachedStore = $store;
    }
    return $store;
}

function ngwUbntIsSqliteStore($store) {
    if ($store instanceof PDO) {
        return true;
    }
    return is_array($store) && isset($store['driver']) && $store['driver'] === 'pdo_sqlite' && isset($store['pdo']) && ($store['pdo'] instanceof PDO);
}

function ngwUbntExtractPdo($store) {
    if ($store instanceof PDO) {
        return $store;
    }
    if (is_array($store) && isset($store['pdo']) && ($store['pdo'] instanceof PDO)) {
        return $store['pdo'];
    }
    throw new RuntimeException('Invalid SQLite store handle.');
}

function ngwUbntGetPdo() {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!ngwUbntCanUsePdoSqlite()) {
        throw new RuntimeException('SQLite PDO extension (pdo_sqlite) is not available in PHP.');
    }

    $dbPath = ngwUbntDbPath();
    $pdo = new PDO('sqlite:' . $dbPath, null, null, array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ));

    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');

    ngwUbntEnsureSchema($pdo);
    return $pdo;
}

function ngwUbntEnsureSchema(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ubnt_devices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            router_id TEXT NOT NULL,
            name TEXT NOT NULL,
            ip_address TEXT NOT NULL,
            category TEXT NOT NULL DEFAULT 'radio_link',
            description TEXT NOT NULL DEFAULT '',
            web_scheme TEXT NOT NULL DEFAULT 'http',
            web_port INTEGER NOT NULL DEFAULT 80,
            snmp_community TEXT NOT NULL DEFAULT 'public',
            is_enabled INTEGER NOT NULL DEFAULT 1,
            current_status TEXT NOT NULL DEFAULT 'unknown',
            consecutive_failures INTEGER NOT NULL DEFAULT 0,
            last_rtt_ms REAL NULL,
            last_packet_loss INTEGER NULL,
            last_connected_at INTEGER NULL,
            last_disconnected_at INTEGER NULL,
            observed_state_since INTEGER NULL,
            last_observed_at INTEGER NULL,
            last_downtime_seconds INTEGER NULL,
            previous_uptime_seconds INTEGER NULL,
            mac_address TEXT NOT NULL DEFAULT '',
            vendor TEXT NOT NULL DEFAULT '',
            device_model TEXT NOT NULL DEFAULT '',
            firmware_version TEXT NOT NULL DEFAULT '',
            device_uptime_seconds INTEGER NULL,
            link_uptime_seconds INTEGER NULL,
            radio_mode TEXT NOT NULL DEFAULT '',
            ssid TEXT NOT NULL DEFAULT '',
            frequency_mhz INTEGER NULL,
            signal_dbm INTEGER NULL,
            noise_floor_dbm INTEGER NULL,
            tx_rate_mbps REAL NULL,
            rx_rate_mbps REAL NULL,
            ccq_percent INTEGER NULL,
            connected_stations INTEGER NULL,
            telemetry_source TEXT NOT NULL DEFAULT '',
            telemetry_updated_at INTEGER NULL,
            telemetry_attempt_at INTEGER NULL,
            created_at INTEGER NOT NULL,
            updated_at INTEGER NOT NULL,
            UNIQUE(router_id, ip_address)
        );
    ");

    // Non-destructive column migration for pre-existing SQLite databases
    $existingCols = array();
    $colStmt = $pdo->query("PRAGMA table_info(ubnt_devices)");
    if ($colStmt) {
        foreach ($colStmt->fetchAll() as $col) {
            if (isset($col['name'])) {
                $existingCols[(string)$col['name']] = true;
            }
        }
    }
    $extraCols = array(
        'category' => "TEXT NOT NULL DEFAULT 'radio_link'",
        'snmp_community' => "TEXT NOT NULL DEFAULT 'public'",
        'mac_address' => "TEXT NOT NULL DEFAULT ''",
        'vendor' => "TEXT NOT NULL DEFAULT ''",
        'device_model' => "TEXT NOT NULL DEFAULT ''",
        'firmware_version' => "TEXT NOT NULL DEFAULT ''",
        'device_uptime_seconds' => 'INTEGER NULL',
        'link_uptime_seconds' => 'INTEGER NULL',
        'radio_mode' => "TEXT NOT NULL DEFAULT ''",
        'ssid' => "TEXT NOT NULL DEFAULT ''",
        'frequency_mhz' => 'INTEGER NULL',
        'signal_dbm' => 'INTEGER NULL',
        'noise_floor_dbm' => 'INTEGER NULL',
        'tx_rate_mbps' => 'REAL NULL',
        'rx_rate_mbps' => 'REAL NULL',
        'ccq_percent' => 'INTEGER NULL',
        'connected_stations' => 'INTEGER NULL',
        'telemetry_source' => "TEXT NOT NULL DEFAULT ''",
        'telemetry_updated_at' => 'INTEGER NULL',
        'telemetry_attempt_at' => 'INTEGER NULL',
    );
    foreach ($extraCols as $colName => $colDef) {
        if (!isset($existingCols[$colName])) {
            $pdo->exec("ALTER TABLE ubnt_devices ADD COLUMN {$colName} {$colDef};");
        }
    }

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ubnt_devices_router ON ubnt_devices(router_id, name);");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ubnt_connection_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            router_id TEXT NOT NULL,
            device_id INTEGER NOT NULL,
            event_type TEXT NOT NULL,
            occurred_at INTEGER NOT NULL,
            rtt_ms REAL NULL,
            duration_seconds INTEGER NULL,
            note TEXT NOT NULL DEFAULT '',
            FOREIGN KEY(device_id) REFERENCES ubnt_devices(id) ON DELETE CASCADE
        );
    ");

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ubnt_events_device ON ubnt_connection_events(router_id, device_id, occurred_at DESC, id DESC);");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ubnt_router_settings (
            router_id TEXT PRIMARY KEY,
            poll_interval_seconds INTEGER NOT NULL DEFAULT 10,
            failure_threshold INTEGER NOT NULL DEFAULT 3,
            updated_at INTEGER NOT NULL
        );
    ");
}

/* =========================================================================
 * Atomic flock-locked JSON storage helpers (used when pdo_sqlite is absent)
 * ========================================================================= */

function ngwUbntDefaultJsonState() {
    return array(
        'next_device_id' => 1,
        'next_event_id' => 1,
        'devices' => array(),
        'events' => array(),
        'router_settings' => array(),
    );
}

function ngwUbntNormalizeJsonState($decoded) {
    $def = ngwUbntDefaultJsonState();
    if (!is_array($decoded)) {
        return $def;
    }
    $state = array(
        'next_device_id' => isset($decoded['next_device_id']) && is_numeric($decoded['next_device_id']) ? max(1, (int)$decoded['next_device_id']) : 1,
        'next_event_id' => isset($decoded['next_event_id']) && is_numeric($decoded['next_event_id']) ? max(1, (int)$decoded['next_event_id']) : 1,
        'devices' => (isset($decoded['devices']) && is_array($decoded['devices'])) ? array_values($decoded['devices']) : array(),
        'events' => (isset($decoded['events']) && is_array($decoded['events'])) ? array_values($decoded['events']) : array(),
        'router_settings' => (isset($decoded['router_settings']) && is_array($decoded['router_settings'])) ? $decoded['router_settings'] : array(),
    );
    foreach ($state['devices'] as &$d) {
        if (isset($d['id']) && (int)$d['id'] >= $state['next_device_id']) {
            $state['next_device_id'] = (int)$d['id'] + 1;
        }
        if (!isset($d['category'])) $d['category'] = 'radio_link';
        $d['category'] = ngwUbntNormalizeCategory($d['category']);
        if (!isset($d['snmp_community'])) $d['snmp_community'] = 'public';
        if (!isset($d['mac_address'])) $d['mac_address'] = '';
        if (!isset($d['vendor'])) $d['vendor'] = '';
        if (!isset($d['device_model'])) $d['device_model'] = '';
        if (!isset($d['firmware_version'])) $d['firmware_version'] = '';
        if (!array_key_exists('device_uptime_seconds', $d)) $d['device_uptime_seconds'] = null;
        if (!array_key_exists('link_uptime_seconds', $d)) $d['link_uptime_seconds'] = null;
        if (!isset($d['radio_mode'])) $d['radio_mode'] = '';
        if (!isset($d['ssid'])) $d['ssid'] = '';
        if (!array_key_exists('frequency_mhz', $d)) $d['frequency_mhz'] = null;
        if (!array_key_exists('signal_dbm', $d)) $d['signal_dbm'] = null;
        if (!array_key_exists('noise_floor_dbm', $d)) $d['noise_floor_dbm'] = null;
        if (!array_key_exists('tx_rate_mbps', $d)) $d['tx_rate_mbps'] = null;
        if (!array_key_exists('rx_rate_mbps', $d)) $d['rx_rate_mbps'] = null;
        if (!array_key_exists('ccq_percent', $d)) $d['ccq_percent'] = null;
        if (!array_key_exists('connected_stations', $d)) $d['connected_stations'] = null;
        if (!isset($d['telemetry_source'])) $d['telemetry_source'] = '';
        if (!array_key_exists('telemetry_updated_at', $d)) $d['telemetry_updated_at'] = null;
        if (!array_key_exists('telemetry_attempt_at', $d)) $d['telemetry_attempt_at'] = null;
    }
    unset($d);
    foreach ($state['events'] as $ev) {
        if (isset($ev['id']) && (int)$ev['id'] >= $state['next_event_id']) {
            $state['next_event_id'] = (int)$ev['id'] + 1;
        }
    }
    return $state;
}

function ngwUbntJsonWriteState($jsonPath, array $state) {
    $encoded = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($encoded === false) {
        throw new RuntimeException('Failed to encode Ubiquiti storage state.');
    }
    $tmpPath = $jsonPath . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmpPath, $encoded, LOCK_EX) === false) {
        @unlink($tmpPath);
        throw new RuntimeException('Failed to write Ubiquiti storage file.');
    }
    @chmod($tmpPath, 0640);
    if (!@rename($tmpPath, $jsonPath)) {
        if (@file_put_contents($jsonPath, $encoded, LOCK_EX) === false) {
            @unlink($tmpPath);
            throw new RuntimeException('Failed to update Ubiquiti storage file.');
        }
        @unlink($tmpPath);
    }
}

function ngwUbntJsonRead(array $store) {
    $lockPath = isset($store['lock']) ? $store['lock'] : ngwUbntLockPath();
    $jsonPath = isset($store['path']) ? $store['path'] : ngwUbntJsonPath();
    $fp = @fopen($lockPath, 'c+');
    if ($fp) {
        @flock($fp, LOCK_SH);
    }
    $raw = is_file($jsonPath) ? @file_get_contents($jsonPath) : '';
    if ($fp) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
    if (!is_string($raw) || trim($raw) === '') {
        return ngwUbntDefaultJsonState();
    }
    $decoded = @json_decode($raw, true);
    return ngwUbntNormalizeJsonState($decoded);
}

function ngwUbntJsonMutate(array $store, $callback) {
    $lockPath = isset($store['lock']) ? $store['lock'] : ngwUbntLockPath();
    $jsonPath = isset($store['path']) ? $store['path'] : ngwUbntJsonPath();
    $fp = @fopen($lockPath, 'c+');
    if (!$fp) {
        throw new RuntimeException('Unable to open Ubiquiti storage lock file.');
    }
    if (!@flock($fp, LOCK_EX)) {
        @fclose($fp);
        throw new RuntimeException('Unable to lock Ubiquiti storage file.');
    }
    try {
        $raw = is_file($jsonPath) ? @file_get_contents($jsonPath) : '';
        $state = (is_string($raw) && trim($raw) !== '')
            ? ngwUbntNormalizeJsonState(@json_decode($raw, true))
            : ngwUbntDefaultJsonState();

        $dirty = false;
        $result = $callback($state, $dirty);
        if ($dirty) {
            ngwUbntJsonWriteState($jsonPath, $state);
        }
        @flock($fp, LOCK_UN);
        @fclose($fp);
        return $result;
    } catch (Exception $e) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        throw $e;
    }
}

function ngwUbntSortDeviceRows(array $rows) {
    usort($rows, function ($a, $b) {
        $na = strtolower((string)(isset($a['name']) ? $a['name'] : ''));
        $nb = strtolower((string)(isset($b['name']) ? $b['name'] : ''));
        $cmp = strcmp($na, $nb);
        if ($cmp !== 0) {
            return $cmp;
        }
        return ((int)$a['id']) - ((int)$b['id']);
    });
    return $rows;
}

function ngwUbntJsonAppendEvent(array &$state, $routerId, $deviceId, $eventType, $occurredAt, $rttMs = null, $durationSeconds = null, $note = '') {
    $evId = (int)$state['next_event_id'];
    $state['next_event_id'] = $evId + 1;
    $state['events'][] = array(
        'id' => $evId,
        'router_id' => (string)$routerId,
        'device_id' => (int)$deviceId,
        'event_type' => (string)$eventType,
        'occurred_at' => (int)$occurredAt,
        'rtt_ms' => $rttMs !== null ? round((float)$rttMs, 1) : null,
        'duration_seconds' => $durationSeconds !== null ? max(0, (int)$durationSeconds) : null,
        'note' => (string)$note,
    );

    $matching = array();
    $others = array();
    foreach ($state['events'] as $ev) {
        if ((string)$ev['router_id'] === (string)$routerId && (int)$ev['device_id'] === (int)$deviceId) {
            $matching[] = $ev;
        } else {
            $others[] = $ev;
        }
    }
    if (count($matching) > 250) {
        usort($matching, function ($a, $b) {
            if ((int)$b['occurred_at'] !== (int)$a['occurred_at']) {
                return (int)$b['occurred_at'] - (int)$a['occurred_at'];
            }
            return (int)$b['id'] - (int)$a['id'];
        });
        $matching = array_slice($matching, 0, 250);
        $state['events'] = array_merge($others, $matching);
    }
}

/* =========================================================================
 * Shared formatting, validation, telemetry parsers & enrichment helpers
 * ========================================================================= */

function ngwUbntFormatDuration($seconds) {
    if ($seconds === null || $seconds === '' || !is_numeric($seconds)) {
        return null;
    }
    $s = max(0, (int)$seconds);
    if ($s < 60) {
        return $s . 's';
    }
    $days = intdiv($s, 86400);
    $s %= 86400;
    $hours = intdiv($s, 3600);
    $s %= 3600;
    $mins = intdiv($s, 60);
    $secs = $s % 60;
    $parts = array();
    if ($days > 0) $parts[] = $days . 'd';
    if ($hours > 0) $parts[] = $hours . 'h';
    if ($mins > 0) $parts[] = $mins . 'm';
    if (empty($parts) || ($days === 0 && $hours === 0 && $secs > 0)) {
        $parts[] = $secs . 's';
    }
    return implode(' ', $parts);
}

/**
 * Parse RouterOS / SNMP duration strings into integer seconds.
 * Handles:
 *   - RouterOS compact: "2w3d4h5m6s", "12d04:32:10", "3d 14:22:08.50", "04:12:30"
 *   - Numeric seconds or SNMP timeticks (centiseconds when $type === 'timeticks' and numeric)
 */
function ngwUbntParseDurationToSeconds($raw, $type = '') {
    $s = trim((string)$raw);
    if ($s === '') {
        return null;
    }
    $lowType = strtolower(trim((string)$type));

    // Format: "2w3d 04:12:05.00" or "12d04:32:10" or "04:32:10"
    if (preg_match('/^(?:(\d+)w)?\s*(?:(\d+)d)?\s*(\d{1,2}):(\d{2}):(\d{2})(?:\.\d+)?$/i', $s, $m)) {
        $w = isset($m[1]) && $m[1] !== '' ? (int)$m[1] : 0;
        $d = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 0;
        $h = (int)$m[3];
        $min = (int)$m[4];
        $sec = (int)$m[5];
        return ($w * 604800) + ($d * 86400) + ($h * 3600) + ($min * 60) + $sec;
    }

    // Format: "2w3d4h5m6s" (RouterOS uptime style)
    if (preg_match('/^(?:(\d+)w)?(?:(\d+)d)?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?$/i', $s, $m)
        && (($m[1] ?? '') !== '' || ($m[2] ?? '') !== '' || ($m[3] ?? '') !== '' || ($m[4] ?? '') !== '' || ($m[5] ?? '') !== '')) {
        $w = !empty($m[1]) ? (int)$m[1] : 0;
        $d = !empty($m[2]) ? (int)$m[2] : 0;
        $h = !empty($m[3]) ? (int)$m[3] : 0;
        $min = !empty($m[4]) ? (int)$m[4] : 0;
        $sec = !empty($m[5]) ? (int)$m[5] : 0;
        return ($w * 604800) + ($d * 86400) + ($h * 3600) + ($min * 60) + $sec;
    }

    // Pure numeric value
    if (preg_match('/^\d+(?:\.\d+)?$/', $s)) {
        $val = (float)$s;
        if (strpos($lowType, 'timetick') !== false || strpos($lowType, 'time-tick') !== false) {
            return max(0, (int)floor($val / 100.0));
        }
        return max(0, (int)floor($val));
    }

    return null;
}

/**
 * Clean Ubiquiti airOS firmware strings (e.g. "WA.ar934x.v8.7.11.46469.220201.1818" -> "WA.v8.7.11")
 */
function ngwUbntCleanFirmwareString($raw) {
    $s = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$raw));
    if ($s === '') {
        return '';
    }
    if (preg_match('/^([A-Z]{2,4})\.[a-z0-9_-]+\.(v[0-9]+(?:\.[0-9]+)+(?:-[A-Za-z0-9._-]+)?)/i', $s, $m)) {
        return strtoupper($m[1]) . '.' . $m[2];
    }
    if (preg_match('/([A-Z]{2,4}\.v[0-9]+(?:\.[0-9]+)+)/i', $s, $m)) {
        return $m[1];
    }
    if (strlen($s) > 64) {
        $s = substr($s, 0, 64);
    }
    return $s;
}

function ngwUbntCleanModelString($raw) {
    $s = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$raw));
    if ($s === '') {
        return '';
    }
    if (strlen($s) > 80) {
        $s = substr($s, 0, 80);
    }
    return $s;
}

function ngwUbntSanitizeSnmpCommunity($raw) {
    $s = trim((string)$raw);
    $s = preg_replace('/[^\x21-\x7E]/', '', $s);
    if ($s === '') {
        return 'public';
    }
    if (strlen($s) > 64) {
        $s = substr($s, 0, 64);
    }
    return $s;
}

function ngwUbntValidateDeviceInput($name, $ip, $description, $webScheme = 'http', $webPort = 80, $snmpCommunity = 'public', $category = 'radio_link') {
    $cleanName = trim(preg_replace('/\s+/', ' ', (string)$name));
    $cleanIp = trim((string)$ip);
    $cleanDesc = trim((string)$description);
    $cleanScheme = strtolower(trim((string)$webScheme));
    if ($cleanScheme !== 'https') {
        $cleanScheme = 'http';
    }
    $portInt = (int)$webPort;
    if ($portInt <= 0 || $portInt > 65535) {
        $portInt = ($cleanScheme === 'https') ? 443 : 80;
    }
    $cleanCommunity = ngwUbntSanitizeSnmpCommunity($snmpCommunity);
    $cleanCategory = ngwUbntNormalizeCategory($category);

    if ($cleanName === '') {
        return array('ok' => false, 'error' => 'Device Name is required.');
    }
    if (function_exists('mb_strlen') ? mb_strlen($cleanName, 'UTF-8') > 80 : strlen($cleanName) > 80) {
        return array('ok' => false, 'error' => 'Device Name must be 80 characters or fewer.');
    }
    if ($cleanIp === '' || filter_var($cleanIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        return array('ok' => false, 'error' => 'Please enter a valid IPv4 address (e.g. 192.168.1.20).');
    }
    if (function_exists('mb_strlen') ? mb_strlen($cleanDesc, 'UTF-8') > 255 : strlen($cleanDesc) > 255) {
        return array('ok' => false, 'error' => 'Description must be 255 characters or fewer.');
    }

    return array(
        'ok' => true,
        'name' => $cleanName,
        'ip_address' => $cleanIp,
        'category' => $cleanCategory,
        'description' => $cleanDesc,
        'web_scheme' => $cleanScheme,
        'web_port' => $portInt,
        'snmp_community' => $cleanCommunity,
    );
}

function ngwUbntBuildWebUrl($scheme, $ip, $port) {
    $safeScheme = ($scheme === 'https') ? 'https' : 'http';
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        return '';
    }
    $portInt = (int)$port;
    if (($safeScheme === 'http' && ($portInt <= 0 || $portInt === 80)) || ($safeScheme === 'https' && ($portInt <= 0 || $portInt === 443))) {
        return $safeScheme . '://' . $ip;
    }
    return $safeScheme . '://' . $ip . ':' . $portInt;
}

function ngwUbntGapThresholdSeconds($pollIntervalSeconds) {
    return max((int)round($pollIntervalSeconds * 3.0), 45);
}

function ngwUbntEnrichDeviceRow(array $row, $pollIntervalSeconds, $failureThreshold, $now = null) {
    if ($now === null) {
        $now = time();
    }
    $isEnabled = ((int)$row['is_enabled']) === 1;
    $status = $isEnabled ? (string)$row['current_status'] : 'disabled';
    $lastObserved = (isset($row['last_observed_at']) && $row['last_observed_at'] !== null && $row['last_observed_at'] !== '') ? (int)$row['last_observed_at'] : null;
    $observedSince = (isset($row['observed_state_since']) && $row['observed_state_since'] !== null && $row['observed_state_since'] !== '') ? (int)$row['observed_state_since'] : null;
    $gapThreshold = ngwUbntGapThresholdSeconds($pollIntervalSeconds);
    $isStaleObservation = ($isEnabled && $lastObserved !== null && ($now - $lastObserved) > $gapThreshold);

    $verifiedWindowSeconds = null;
    if ($isEnabled && $observedSince !== null && $lastObserved !== null) {
        $windowEnd = $isStaleObservation ? $lastObserved : $now;
        $verifiedWindowSeconds = max(0, $windowEnd - $observedSince);
    }

    $currentUptimeSec = ($status === 'online') ? $verifiedWindowSeconds : null;
    $currentDowntimeSec = ($status === 'offline') ? $verifiedWindowSeconds : null;

    // Live advancing hardware uptime & AP<->Station link time while online and fresh
    $teleUpdatedAt = (isset($row['telemetry_updated_at']) && $row['telemetry_updated_at'] !== null && $row['telemetry_updated_at'] !== '') ? (int)$row['telemetry_updated_at'] : null;
    $rawDeviceUptime = (isset($row['device_uptime_seconds']) && $row['device_uptime_seconds'] !== null && $row['device_uptime_seconds'] !== '') ? (int)$row['device_uptime_seconds'] : null;
    $rawLinkUptime = (isset($row['link_uptime_seconds']) && $row['link_uptime_seconds'] !== null && $row['link_uptime_seconds'] !== '') ? (int)$row['link_uptime_seconds'] : null;

    $liveDeviceUptime = $rawDeviceUptime;
    $liveLinkUptime = $rawLinkUptime;
    if ($status === 'online' && !$isStaleObservation && $teleUpdatedAt !== null) {
        $drift = max(0, min(180, $now - $teleUpdatedAt));
        if ($liveDeviceUptime !== null) {
            $liveDeviceUptime += $drift;
        }
        if ($liveLinkUptime !== null) {
            $liveLinkUptime += $drift;
        }
    } elseif ($status === 'offline' || !$isEnabled) {
        $liveDeviceUptime = null;
        $liveLinkUptime = null;
    }

    $macAddr = isset($row['mac_address']) ? ngwUbntNormalizeMac((string)$row['mac_address']) : '';
    $devModelStr = isset($row['device_model']) ? (string)$row['device_model'] : '';
    $fwVerStr = isset($row['firmware_version']) ? (string)$row['firmware_version'] : '';
    $vendorStr = isset($row['vendor']) ? trim((string)$row['vendor']) : '';
    if ($vendorStr === '' && $macAddr !== '') {
        $vendorStr = ngwUbntLookupMacVendor($macAddr);
    }
    if ($vendorStr === '' && ($devModelStr !== '' || $fwVerStr !== '')) {
        $vendorStr = ngwUbntDetectVendorFromText($devModelStr . ' ' . $fwVerStr);
    }

    return array(
        'id' => (int)$row['id'],
        'router_id' => (string)$row['router_id'],
        'name' => (string)$row['name'],
        'ip_address' => (string)$row['ip_address'],
        'category' => ngwUbntNormalizeCategory(isset($row['category']) ? $row['category'] : 'radio_link'),
        'description' => (string)$row['description'],
        'web_scheme' => (string)$row['web_scheme'],
        'web_port' => (int)$row['web_port'],
        'snmp_community' => isset($row['snmp_community']) && $row['snmp_community'] !== '' ? (string)$row['snmp_community'] : 'public',
        'web_url' => ngwUbntBuildWebUrl((string)$row['web_scheme'], (string)$row['ip_address'], (int)$row['web_port']),
        'is_enabled' => $isEnabled,
        'current_status' => $status,
        'consecutive_failures' => (int)$row['consecutive_failures'],
        'failure_threshold' => (int)$failureThreshold,
        'last_rtt_ms' => (isset($row['last_rtt_ms']) && $row['last_rtt_ms'] !== null && $row['last_rtt_ms'] !== '') ? round((float)$row['last_rtt_ms'], 1) : null,
        'last_packet_loss' => (isset($row['last_packet_loss']) && $row['last_packet_loss'] !== null && $row['last_packet_loss'] !== '') ? (int)$row['last_packet_loss'] : null,
        'last_connected_at' => (isset($row['last_connected_at']) && $row['last_connected_at'] !== null && $row['last_connected_at'] !== '') ? (int)$row['last_connected_at'] : null,
        'last_disconnected_at' => (isset($row['last_disconnected_at']) && $row['last_disconnected_at'] !== null && $row['last_disconnected_at'] !== '') ? (int)$row['last_disconnected_at'] : null,
        'observed_state_since' => $observedSince,
        'last_observed_at' => $lastObserved,
        'is_stale_observation' => $isStaleObservation,
        'unmonitored_elapsed_seconds' => $isStaleObservation ? max(0, $now - $lastObserved) : 0,
        'current_uptime_seconds' => $currentUptimeSec,
        'current_downtime_seconds' => $currentDowntimeSec,
        'previous_uptime_seconds' => (isset($row['previous_uptime_seconds']) && $row['previous_uptime_seconds'] !== null && $row['previous_uptime_seconds'] !== '') ? (int)$row['previous_uptime_seconds'] : null,
        'last_downtime_seconds' => (isset($row['last_downtime_seconds']) && $row['last_downtime_seconds'] !== null && $row['last_downtime_seconds'] !== '') ? (int)$row['last_downtime_seconds'] : null,
        'mac_address' => $macAddr,
        'vendor' => $vendorStr,
        'device_model' => $devModelStr,
        'firmware_version' => $fwVerStr,
        'device_uptime_seconds' => $liveDeviceUptime,
        'link_uptime_seconds' => $liveLinkUptime,
        'radio_mode' => isset($row['radio_mode']) ? (string)$row['radio_mode'] : '',
        'ssid' => isset($row['ssid']) ? (string)$row['ssid'] : '',
        'frequency_mhz' => (isset($row['frequency_mhz']) && $row['frequency_mhz'] !== null && $row['frequency_mhz'] !== '') ? (int)$row['frequency_mhz'] : null,
        'signal_dbm' => (isset($row['signal_dbm']) && $row['signal_dbm'] !== null && $row['signal_dbm'] !== '') ? (int)$row['signal_dbm'] : null,
        'noise_floor_dbm' => (isset($row['noise_floor_dbm']) && $row['noise_floor_dbm'] !== null && $row['noise_floor_dbm'] !== '') ? (int)$row['noise_floor_dbm'] : null,
        'tx_rate_mbps' => (isset($row['tx_rate_mbps']) && $row['tx_rate_mbps'] !== null && $row['tx_rate_mbps'] !== '') ? round((float)$row['tx_rate_mbps'], 1) : null,
        'rx_rate_mbps' => (isset($row['rx_rate_mbps']) && $row['rx_rate_mbps'] !== null && $row['rx_rate_mbps'] !== '') ? round((float)$row['rx_rate_mbps'], 1) : null,
        'ccq_percent' => (isset($row['ccq_percent']) && $row['ccq_percent'] !== null && $row['ccq_percent'] !== '') ? (int)$row['ccq_percent'] : null,
        'connected_stations' => (isset($row['connected_stations']) && $row['connected_stations'] !== null && $row['connected_stations'] !== '') ? (int)$row['connected_stations'] : null,
        'telemetry_source' => isset($row['telemetry_source']) ? (string)$row['telemetry_source'] : '',
        'telemetry_updated_at' => $teleUpdatedAt,
        'created_at' => (int)$row['created_at'],
        'updated_at' => (int)$row['updated_at'],
    );
}

/* =========================================================================
 * Dual-backend CRUD & Query API (works transparently with SQLite or JSON)
 * ========================================================================= */

function ngwUbntGetRouterSettings($store, $routerId) {
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare('SELECT poll_interval_seconds, failure_threshold FROM ubnt_router_settings WHERE router_id = :router_id LIMIT 1');
        $stmt->execute(array(':router_id' => $routerId));
        $row = $stmt->fetch();
    } else {
        $state = ngwUbntJsonRead($store);
        $row = (isset($state['router_settings'][$routerId]) && is_array($state['router_settings'][$routerId]))
            ? $state['router_settings'][$routerId]
            : null;
    }
    if (!$row) {
        return array(
            'poll_interval_seconds' => 10,
            'failure_threshold' => 3,
        );
    }
    return array(
        'poll_interval_seconds' => max(8, min(300, (int)$row['poll_interval_seconds'])),
        'failure_threshold' => max(2, min(10, (int)$row['failure_threshold'])),
    );
}

function ngwUbntSaveRouterSettings($store, $routerId, $pollIntervalSeconds, $failureThreshold = 3) {
    $interval = max(8, min(300, (int)$pollIntervalSeconds));
    $threshold = max(2, min(10, (int)$failureThreshold));
    $now = time();

    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare("
            INSERT INTO ubnt_router_settings (router_id, poll_interval_seconds, failure_threshold, updated_at)
            VALUES (:router_id, :poll_interval, :threshold, :updated_at)
            ON CONFLICT(router_id) DO UPDATE SET
                poll_interval_seconds = excluded.poll_interval_seconds,
                failure_threshold = excluded.failure_threshold,
                updated_at = excluded.updated_at
        ");
        $stmt->execute(array(
            ':router_id' => $routerId,
            ':poll_interval' => $interval,
            ':threshold' => $threshold,
            ':updated_at' => $now,
        ));
    } else {
        ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $interval, $threshold, $now) {
            $state['router_settings'][$routerId] = array(
                'poll_interval_seconds' => $interval,
                'failure_threshold' => $threshold,
                'updated_at' => $now,
            );
            $dirty = true;
            return true;
        });
    }

    return array(
        'poll_interval_seconds' => $interval,
        'failure_threshold' => $threshold,
    );
}

function ngwUbntListDevices($store, $routerId, $settings = null) {
    if ($settings === null) {
        $settings = ngwUbntGetRouterSettings($store, $routerId);
    }
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare('SELECT * FROM ubnt_devices WHERE router_id = :router_id ORDER BY LOWER(name) ASC, id ASC');
        $stmt->execute(array(':router_id' => $routerId));
        $rows = $stmt->fetchAll();
    } else {
        $state = ngwUbntJsonRead($store);
        $rows = array();
        foreach ($state['devices'] as $d) {
            if ((string)$d['router_id'] === (string)$routerId) {
                $rows[] = $d;
            }
        }
        $rows = ngwUbntSortDeviceRows($rows);
    }

    $now = time();
    $devices = array();
    $summary = array(
        'total' => 0,
        'online' => 0,
        'offline' => 0,
        'disabled' => 0,
        'unknown' => 0,
        'radio_link' => 0,
        'ap' => 0,
    );

    foreach ($rows as $row) {
        $d = ngwUbntEnrichDeviceRow($row, $settings['poll_interval_seconds'], $settings['failure_threshold'], $now);
        $devices[] = $d;
        $summary['total']++;
        if ($d['category'] === 'ap') {
            $summary['ap']++;
        } else {
            $summary['radio_link']++;
        }
        if ($d['current_status'] === 'online') {
            $summary['online']++;
        } elseif ($d['current_status'] === 'offline') {
            $summary['offline']++;
        } elseif ($d['current_status'] === 'disabled') {
            $summary['disabled']++;
        } else {
            $summary['unknown']++;
        }
    }

    return array(
        'devices' => $devices,
        'summary' => $summary,
        'settings' => $settings,
        'server_time' => $now,
    );
}

function ngwUbntListEnabledDevices($store, $routerId) {
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare('SELECT * FROM ubnt_devices WHERE router_id = :router_id AND is_enabled = 1 ORDER BY LOWER(name) ASC, id ASC');
        $stmt->execute(array(':router_id' => $routerId));
        return $stmt->fetchAll();
    }
    $state = ngwUbntJsonRead($store);
    $rows = array();
    foreach ($state['devices'] as $d) {
        if ((string)$d['router_id'] === (string)$routerId && ((int)$d['is_enabled']) === 1) {
            $rows[] = $d;
        }
    }
    return ngwUbntSortDeviceRows($rows);
}

function ngwUbntGetDeviceById($store, $routerId, $deviceId) {
    $idInt = (int)$deviceId;
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare('SELECT * FROM ubnt_devices WHERE id = :id AND router_id = :router_id LIMIT 1');
        $stmt->execute(array(
            ':id' => $idInt,
            ':router_id' => $routerId,
        ));
        $row = $stmt->fetch();
        return $row ? $row : null;
    }
    $state = ngwUbntJsonRead($store);
    foreach ($state['devices'] as $d) {
        if ((int)$d['id'] === $idInt && (string)$d['router_id'] === (string)$routerId) {
            return $d;
        }
    }
    return null;
}

function ngwUbntHasDuplicateIp($store, $routerId, $ipAddress, $excludeId = 0) {
    $excludeInt = (int)$excludeId;
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        if ($excludeInt > 0) {
            $stmt = $pdo->prepare('SELECT id FROM ubnt_devices WHERE router_id = :router_id AND ip_address = :ip AND id != :id LIMIT 1');
            $stmt->execute(array(':router_id' => $routerId, ':ip' => $ipAddress, ':id' => $excludeInt));
        } else {
            $stmt = $pdo->prepare('SELECT id FROM ubnt_devices WHERE router_id = :router_id AND ip_address = :ip LIMIT 1');
            $stmt->execute(array(':router_id' => $routerId, ':ip' => $ipAddress));
        }
        return (bool)$stmt->fetch();
    }
    $state = ngwUbntJsonRead($store);
    foreach ($state['devices'] as $d) {
        if ((string)$d['router_id'] === (string)$routerId
            && (string)$d['ip_address'] === (string)$ipAddress
            && ($excludeInt <= 0 || (int)$d['id'] !== $excludeInt)) {
            return true;
        }
    }
    return false;
}

function ngwUbntAddDevice($store, $routerId, array $v) {
    $now = time();
    $comm = isset($v['snmp_community']) ? (string)$v['snmp_community'] : 'public';
    $cat = ngwUbntNormalizeCategory(isset($v['category']) ? $v['category'] : 'radio_link');
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $ins = $pdo->prepare("
            INSERT INTO ubnt_devices (router_id, name, ip_address, category, description, web_scheme, web_port, snmp_community, is_enabled, current_status, consecutive_failures, created_at, updated_at)
            VALUES (:router_id, :name, :ip, :category, :desc, :scheme, :port, :snmp_comm, 1, 'unknown', 0, :created_at, :updated_at)
        ");
        $ins->execute(array(
            ':router_id' => $routerId,
            ':name' => $v['name'],
            ':ip' => $v['ip_address'],
            ':category' => $cat,
            ':desc' => $v['description'],
            ':scheme' => $v['web_scheme'],
            ':port' => $v['web_port'],
            ':snmp_comm' => $comm,
            ':created_at' => $now,
            ':updated_at' => $now,
        ));
        return (int)$pdo->lastInsertId();
    }

    return ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $v, $comm, $cat, $now) {
        foreach ($state['devices'] as $d) {
            if ((string)$d['router_id'] === (string)$routerId && (string)$d['ip_address'] === (string)$v['ip_address']) {
                return -1;
            }
        }
        $newId = (int)$state['next_device_id'];
        $state['next_device_id'] = $newId + 1;
        $state['devices'][] = array(
            'id' => $newId,
            'router_id' => (string)$routerId,
            'name' => (string)$v['name'],
            'ip_address' => (string)$v['ip_address'],
            'category' => $cat,
            'description' => (string)$v['description'],
            'web_scheme' => (string)$v['web_scheme'],
            'web_port' => (int)$v['web_port'],
            'snmp_community' => $comm,
            'is_enabled' => 1,
            'current_status' => 'unknown',
            'consecutive_failures' => 0,
            'last_rtt_ms' => null,
            'last_packet_loss' => null,
            'last_connected_at' => null,
            'last_disconnected_at' => null,
            'observed_state_since' => null,
            'last_observed_at' => null,
            'last_downtime_seconds' => null,
            'previous_uptime_seconds' => null,
            'mac_address' => '',
            'vendor' => '',
            'device_model' => '',
            'firmware_version' => '',
            'device_uptime_seconds' => null,
            'link_uptime_seconds' => null,
            'radio_mode' => '',
            'ssid' => '',
            'frequency_mhz' => null,
            'signal_dbm' => null,
            'noise_floor_dbm' => null,
            'tx_rate_mbps' => null,
            'rx_rate_mbps' => null,
            'ccq_percent' => null,
            'connected_stations' => null,
            'telemetry_source' => '',
            'telemetry_updated_at' => null,
            'telemetry_attempt_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        );
        $dirty = true;
        return $newId;
    });
}

function ngwUbntUpdateDevice($store, $routerId, $deviceId, array $v, $ipChanged) {
    $now = time();
    $idInt = (int)$deviceId;
    $comm = isset($v['snmp_community']) ? (string)$v['snmp_community'] : 'public';
    $cat = ngwUbntNormalizeCategory(isset($v['category']) ? $v['category'] : 'radio_link');
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        if ($ipChanged) {
            $upd = $pdo->prepare("
                UPDATE ubnt_devices
                SET name = :name, ip_address = :ip, category = :category, description = :desc, web_scheme = :scheme, web_port = :port, snmp_community = :snmp_comm,
                    current_status = CASE WHEN is_enabled = 1 THEN 'unknown' ELSE 'disabled' END,
                    consecutive_failures = 0, last_rtt_ms = NULL, last_packet_loss = NULL,
                    observed_state_since = NULL, last_observed_at = NULL,
                    mac_address = '', vendor = '', device_model = '', firmware_version = '', device_uptime_seconds = NULL, link_uptime_seconds = NULL,
                    radio_mode = '', ssid = '', frequency_mhz = NULL, signal_dbm = NULL, noise_floor_dbm = NULL, tx_rate_mbps = NULL, rx_rate_mbps = NULL, ccq_percent = NULL,
                    connected_stations = NULL, telemetry_source = '',
                    telemetry_updated_at = NULL, telemetry_attempt_at = NULL, updated_at = :updated_at
                WHERE id = :id AND router_id = :router_id
            ");
        } else {
            $upd = $pdo->prepare("
                UPDATE ubnt_devices
                SET name = :name, ip_address = :ip, category = :category, description = :desc, web_scheme = :scheme, web_port = :port, snmp_community = :snmp_comm,
                    telemetry_attempt_at = NULL, updated_at = :updated_at
                WHERE id = :id AND router_id = :router_id
            ");
        }
        $upd->execute(array(
            ':name' => $v['name'],
            ':ip' => $v['ip_address'],
            ':category' => $cat,
            ':desc' => $v['description'],
            ':scheme' => $v['web_scheme'],
            ':port' => $v['web_port'],
            ':snmp_comm' => $comm,
            ':updated_at' => $now,
            ':id' => $idInt,
            ':router_id' => $routerId,
        ));
        return true;
    }

    return ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $idInt, $v, $comm, $cat, $ipChanged, $now) {
        foreach ($state['devices'] as &$d) {
            if ((int)$d['id'] === $idInt && (string)$d['router_id'] === (string)$routerId) {
                $d['name'] = (string)$v['name'];
                $d['ip_address'] = (string)$v['ip_address'];
                $d['category'] = $cat;
                $d['description'] = (string)$v['description'];
                $d['web_scheme'] = (string)$v['web_scheme'];
                $d['web_port'] = (int)$v['web_port'];
                $d['snmp_community'] = $comm;
                $d['telemetry_attempt_at'] = null;
                if ($ipChanged) {
                    $d['current_status'] = ((int)$d['is_enabled'] === 1) ? 'unknown' : 'disabled';
                    $d['consecutive_failures'] = 0;
                    $d['last_rtt_ms'] = null;
                    $d['last_packet_loss'] = null;
                    $d['observed_state_since'] = null;
                    $d['last_observed_at'] = null;
                    $d['mac_address'] = '';
                    $d['vendor'] = '';
                    $d['device_model'] = '';
                    $d['firmware_version'] = '';
                    $d['device_uptime_seconds'] = null;
                    $d['link_uptime_seconds'] = null;
                    $d['radio_mode'] = '';
                    $d['ssid'] = '';
                    $d['frequency_mhz'] = null;
                    $d['signal_dbm'] = null;
                    $d['noise_floor_dbm'] = null;
                    $d['tx_rate_mbps'] = null;
                    $d['rx_rate_mbps'] = null;
                    $d['ccq_percent'] = null;
                    $d['connected_stations'] = null;
                    $d['telemetry_source'] = '';
                    $d['telemetry_updated_at'] = null;
                }
                $d['updated_at'] = $now;
                $dirty = true;
                return true;
            }
        }
        return false;
    });
}

function ngwUbntDeleteDevice($store, $routerId, $deviceId) {
    $idInt = (int)$deviceId;
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $del = $pdo->prepare('DELETE FROM ubnt_devices WHERE id = :id AND router_id = :router_id');
        $del->execute(array(':id' => $idInt, ':router_id' => $routerId));
        return true;
    }

    return ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $idInt) {
        $keptDevices = array();
        foreach ($state['devices'] as $d) {
            if ((int)$d['id'] === $idInt && (string)$d['router_id'] === (string)$routerId) {
                $dirty = true;
                continue;
            }
            $keptDevices[] = $d;
        }
        $state['devices'] = $keptDevices;

        $keptEvents = array();
        foreach ($state['events'] as $ev) {
            if ((int)$ev['device_id'] === $idInt && (string)$ev['router_id'] === (string)$routerId) {
                $dirty = true;
                continue;
            }
            $keptEvents[] = $ev;
        }
        $state['events'] = $keptEvents;
        return true;
    });
}

function ngwUbntToggleDevice($store, $routerId, $deviceId, $nextEnabled, $nextStatus, $now) {
    $idInt = (int)$deviceId;
    $enabledInt = (int)$nextEnabled;
    $evType = ($enabledInt === 1) ? 'enabled' : 'disabled';
    $evNote = ($enabledInt === 1) ? 'Monitoring enabled' : 'Monitoring paused by user';

    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $upd = $pdo->prepare("
            UPDATE ubnt_devices
            SET is_enabled = :enabled,
                current_status = :status,
                consecutive_failures = 0,
                observed_state_since = NULL,
                last_observed_at = NULL,
                updated_at = :updated_at
            WHERE id = :id AND router_id = :router_id
        ");
        $upd->execute(array(
            ':enabled' => $enabledInt,
            ':status' => $nextStatus,
            ':updated_at' => $now,
            ':id' => $idInt,
            ':router_id' => $routerId,
        ));
        ngwUbntInsertEvent($store, $routerId, $idInt, $evType, $now, null, null, $evNote);
        return true;
    }

    return ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $idInt, $enabledInt, $nextStatus, $now, $evType, $evNote) {
        foreach ($state['devices'] as &$d) {
            if ((int)$d['id'] === $idInt && (string)$d['router_id'] === (string)$routerId) {
                $d['is_enabled'] = $enabledInt;
                $d['current_status'] = $nextStatus;
                $d['consecutive_failures'] = 0;
                $d['observed_state_since'] = null;
                $d['last_observed_at'] = null;
                $d['updated_at'] = $now;
                ngwUbntJsonAppendEvent($state, $routerId, $idInt, $evType, $now, null, null, $evNote);
                $dirty = true;
                return true;
            }
        }
        return false;
    });
}

function ngwUbntGetDeviceEvents($store, $routerId, $deviceId, $limit = 100) {
    $safeLimit = max(1, min(250, (int)$limit));
    $idInt = (int)$deviceId;

    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare("
            SELECT id, event_type, occurred_at, rtt_ms, duration_seconds, note
            FROM ubnt_connection_events
            WHERE router_id = :router_id AND device_id = :device_id
            ORDER BY occurred_at DESC, id DESC
            LIMIT {$safeLimit}
        ");
        $stmt->execute(array(
            ':router_id' => $routerId,
            ':device_id' => $idInt,
        ));
        $rows = $stmt->fetchAll();
    } else {
        $state = ngwUbntJsonRead($store);
        $rows = array();
        foreach ($state['events'] as $ev) {
            if ((string)$ev['router_id'] === (string)$routerId && (int)$ev['device_id'] === $idInt) {
                $rows[] = $ev;
            }
        }
        usort($rows, function ($a, $b) {
            if ((int)$b['occurred_at'] !== (int)$a['occurred_at']) {
                return (int)$b['occurred_at'] - (int)$a['occurred_at'];
            }
            return (int)$b['id'] - (int)$a['id'];
        });
        $rows = array_slice($rows, 0, $safeLimit);
    }

    $events = array();
    foreach ($rows as $r) {
        $events[] = array(
            'id' => (int)$r['id'],
            'event_type' => (string)$r['event_type'],
            'occurred_at' => (int)$r['occurred_at'],
            'rtt_ms' => (isset($r['rtt_ms']) && $r['rtt_ms'] !== null && $r['rtt_ms'] !== '') ? round((float)$r['rtt_ms'], 1) : null,
            'duration_seconds' => (isset($r['duration_seconds']) && $r['duration_seconds'] !== null && $r['duration_seconds'] !== '') ? (int)$r['duration_seconds'] : null,
            'note' => (string)$r['note'],
        );
    }
    return $events;
}

function ngwUbntInsertEvent($store, $routerId, $deviceId, $eventType, $occurredAt, $rttMs = null, $durationSeconds = null, $note = '') {
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare("
            INSERT INTO ubnt_connection_events (router_id, device_id, event_type, occurred_at, rtt_ms, duration_seconds, note)
            VALUES (:router_id, :device_id, :event_type, :occurred_at, :rtt_ms, :duration_seconds, :note)
        ");
        $stmt->execute(array(
            ':router_id' => $routerId,
            ':device_id' => (int)$deviceId,
            ':event_type' => (string)$eventType,
            ':occurred_at' => (int)$occurredAt,
            ':rtt_ms' => $rttMs !== null ? round((float)$rttMs, 1) : null,
            ':duration_seconds' => $durationSeconds !== null ? max(0, (int)$durationSeconds) : null,
            ':note' => (string)$note,
        ));

        $trimStmt = $pdo->prepare("
            DELETE FROM ubnt_connection_events
            WHERE router_id = :router_id AND device_id = :device_id
              AND id NOT IN (
                  SELECT id FROM ubnt_connection_events
                  WHERE router_id = :router_id2 AND device_id = :device_id2
                  ORDER BY occurred_at DESC, id DESC
                  LIMIT 250
              )
        ");
        $trimStmt->execute(array(
            ':router_id' => $routerId,
            ':device_id' => (int)$deviceId,
            ':router_id2' => $routerId,
            ':device_id2' => (int)$deviceId,
        ));
        return;
    }

    ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $deviceId, $eventType, $occurredAt, $rttMs, $durationSeconds, $note) {
        ngwUbntJsonAppendEvent($state, $routerId, $deviceId, $eventType, $occurredAt, $rttMs, $durationSeconds, $note);
        $dirty = true;
        return true;
    });
}

/* =========================================================================
 * MikroTik RouterOS /ping reply parser & monitoring state machine
 * ========================================================================= */

function ngwUbntParseRttToMs($raw) {
    $s = trim((string)$raw);
    if ($s === '') {
        return null;
    }
    if (preg_match('/^(?:(\d+)s)?(?:(\d+)ms)?(?:(\d+)us)?$/i', $s, $m) && ($m[1] !== '' || $m[2] !== '' || $m[3] !== '')) {
        $sec = isset($m[1]) && $m[1] !== '' ? (float)$m[1] : 0.0;
        $ms = isset($m[2]) && $m[2] !== '' ? (float)$m[2] : 0.0;
        $us = isset($m[3]) && $m[3] !== '' ? (float)$m[3] : 0.0;
        return round(($sec * 1000.0) + $ms + ($us / 1000.0), 1);
    }
    if (preg_match('/^(\d+):(\d+):(\d+(?:\.\d+)?)$/', $s, $m)) {
        $sec = ((float)$m[1] * 3600.0) + ((float)$m[2] * 60.0) + (float)$m[3];
        return round($sec * 1000.0, 1);
    }
    if (is_numeric($s)) {
        return round((float)$s, 1);
    }
    return null;
}

/**
 * Parse RouterOS binary API `/ping` reply rows (supports both ROS v6 and ROS v7 formats).
 */
function ngwUbntParseMikrotikPing($rows) {
    if (!is_array($rows) || empty($rows)) {
        return array(
            'reachable' => false,
            'rtt_ms' => null,
            'packet_loss' => 100,
            'received' => 0,
            'sent' => 0,
            'status_text' => 'No ping response from router',
        );
    }

    $sentCount = 0;
    $receivedCount = 0;
    $rttSamples = array();
    $avgRttFromSummary = null;
    $lastErrorStatus = '';

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $rowStatus = isset($row['status']) ? strtolower(trim((string)$row['status'])) : '';
        $isErrorRow = ($rowStatus !== '' && (
            strpos($rowStatus, 'timeout') !== false ||
            strpos($rowStatus, 'unreachable') !== false ||
            strpos($rowStatus, 'no route') !== false ||
            strpos($rowStatus, 'rejected') !== false ||
            strpos($rowStatus, 'prohibited') !== false ||
            strpos($rowStatus, 'failed') !== false ||
            strpos($rowStatus, 'invalid') !== false
        ));

        if (isset($row['sent']) && is_numeric($row['sent'])) {
            $sentCount = max($sentCount, (int)$row['sent']);
        }
        if (isset($row['received']) && is_numeric($row['received'])) {
            $receivedCount = max($receivedCount, (int)$row['received']);
        }
        if (isset($row['avg-rtt'])) {
            $parsedAvg = ngwUbntParseRttToMs($row['avg-rtt']);
            if ($parsedAvg !== null) {
                $avgRttFromSummary = $parsedAvg;
            }
        }
        if ($isErrorRow) {
            $lastErrorStatus = $rowStatus;
            continue;
        }
        if (isset($row['time'])) {
            $parsedTime = ngwUbntParseRttToMs($row['time']);
            if ($parsedTime !== null) {
                $rttSamples[] = $parsedTime;
            }
        }
    }

    if ($sentCount <= 0) {
        $sentCount = count($rows);
    }
    if ($receivedCount <= 0 && !empty($rttSamples)) {
        $receivedCount = count($rttSamples);
    }

    $reachable = ($receivedCount > 0 || !empty($rttSamples));
    $rttMs = null;
    if ($reachable) {
        if (!empty($rttSamples)) {
            $rttMs = round(array_sum($rttSamples) / count($rttSamples), 1);
        } elseif ($avgRttFromSummary !== null) {
            $rttMs = $avgRttFromSummary;
        } else {
            $rttMs = 1.0;
        }
    }

    $loss = 100;
    if ($sentCount > 0) {
        $loss = (int)round((max(0, $sentCount - min($sentCount, $receivedCount)) / $sentCount) * 100);
    } elseif ($reachable) {
        $loss = 0;
    }

    return array(
        'reachable' => $reachable,
        'rtt_ms' => $rttMs,
        'packet_loss' => $loss,
        'received' => $receivedCount,
        'sent' => $sentCount,
        'status_text' => $reachable ? 'ok' : ($lastErrorStatus !== '' ? $lastErrorStatus : 'timeout'),
    );
}

/**
 * Compute updated device fields and pending state-transition events for a single ping + telemetry result.
 */
function ngwUbntComputePingUpdate(array $device, array $pingResult, $now, $pollIntervalSeconds, $failureThreshold, $telemetry = null) {
    $routerId = (string)$device['router_id'];
    $deviceId = (int)$device['id'];
    $prevStatus = (string)$device['current_status'];
    $prevFailures = (int)$device['consecutive_failures'];
    $lastConnected = (isset($device['last_connected_at']) && $device['last_connected_at'] !== null && $device['last_connected_at'] !== '') ? (int)$device['last_connected_at'] : null;
    $lastDisconnected = (isset($device['last_disconnected_at']) && $device['last_disconnected_at'] !== null && $device['last_disconnected_at'] !== '') ? (int)$device['last_disconnected_at'] : null;
    $observedSince = (isset($device['observed_state_since']) && $device['observed_state_since'] !== null && $device['observed_state_since'] !== '') ? (int)$device['observed_state_since'] : null;
    $lastObserved = (isset($device['last_observed_at']) && $device['last_observed_at'] !== null && $device['last_observed_at'] !== '') ? (int)$device['last_observed_at'] : null;
    $lastDowntime = (isset($device['last_downtime_seconds']) && $device['last_downtime_seconds'] !== null && $device['last_downtime_seconds'] !== '') ? (int)$device['last_downtime_seconds'] : null;
    $prevUptime = (isset($device['previous_uptime_seconds']) && $device['previous_uptime_seconds'] !== null && $device['previous_uptime_seconds'] !== '') ? (int)$device['previous_uptime_seconds'] : null;
    $lastRtt = (isset($device['last_rtt_ms']) && $device['last_rtt_ms'] !== null && $device['last_rtt_ms'] !== '') ? (float)$device['last_rtt_ms'] : null;

    // Preserve existing telemetry unless refreshed by new telemetry
    $macAddr = isset($device['mac_address']) ? ngwUbntNormalizeMac((string)$device['mac_address']) : '';
    $vendorStr = isset($device['vendor']) ? trim((string)$device['vendor']) : '';
    $devModel = isset($device['device_model']) ? (string)$device['device_model'] : '';
    $fwVer = isset($device['firmware_version']) ? (string)$device['firmware_version'] : '';
    $devUptime = (isset($device['device_uptime_seconds']) && $device['device_uptime_seconds'] !== null && $device['device_uptime_seconds'] !== '') ? (int)$device['device_uptime_seconds'] : null;
    $linkUptime = (isset($device['link_uptime_seconds']) && $device['link_uptime_seconds'] !== null && $device['link_uptime_seconds'] !== '') ? (int)$device['link_uptime_seconds'] : null;
    $radioMode = isset($device['radio_mode']) ? (string)$device['radio_mode'] : '';
    $ssidStr = isset($device['ssid']) ? (string)$device['ssid'] : '';
    $freqMhz = (isset($device['frequency_mhz']) && $device['frequency_mhz'] !== null && $device['frequency_mhz'] !== '') ? (int)$device['frequency_mhz'] : null;
    $signalDbm = (isset($device['signal_dbm']) && $device['signal_dbm'] !== null && $device['signal_dbm'] !== '') ? (int)$device['signal_dbm'] : null;
    $noiseDbm = (isset($device['noise_floor_dbm']) && $device['noise_floor_dbm'] !== null && $device['noise_floor_dbm'] !== '') ? (int)$device['noise_floor_dbm'] : null;
    $txRate = (isset($device['tx_rate_mbps']) && $device['tx_rate_mbps'] !== null && $device['tx_rate_mbps'] !== '') ? (float)$device['tx_rate_mbps'] : null;
    $rxRate = (isset($device['rx_rate_mbps']) && $device['rx_rate_mbps'] !== null && $device['rx_rate_mbps'] !== '') ? (float)$device['rx_rate_mbps'] : null;
    $ccqPct = (isset($device['ccq_percent']) && $device['ccq_percent'] !== null && $device['ccq_percent'] !== '') ? (int)$device['ccq_percent'] : null;
    $connSta = (isset($device['connected_stations']) && $device['connected_stations'] !== null && $device['connected_stations'] !== '') ? (int)$device['connected_stations'] : null;
    $teleSource = isset($device['telemetry_source']) ? (string)$device['telemetry_source'] : '';
    $teleUpdatedAt = (isset($device['telemetry_updated_at']) && $device['telemetry_updated_at'] !== null && $device['telemetry_updated_at'] !== '') ? (int)$device['telemetry_updated_at'] : null;
    $teleAttemptAt = (isset($device['telemetry_attempt_at']) && $device['telemetry_attempt_at'] !== null && $device['telemetry_attempt_at'] !== '') ? (int)$device['telemetry_attempt_at'] : null;

    $pendingEvents = array();

    $gapThreshold = ngwUbntGapThresholdSeconds($pollIntervalSeconds);
    $hadGap = false;
    if ($lastObserved !== null && ($now - $lastObserved) > $gapThreshold) {
        $hadGap = true;
        $gapSeconds = max(0, $now - $lastObserved);
        $gapLabel = ngwUbntFormatDuration($gapSeconds);
        $pendingEvents[] = array(
            'type' => 'unmonitored_gap',
            'at' => $now,
            'rtt' => null,
            'dur' => $gapSeconds,
            'note' => 'Page closed / monitoring paused for ' . $gapLabel . ' (not counted as offline duration)',
        );
        $observedSince = $now;
        $prevFailures = 0;
    }

    $reachable = !empty($pingResult['reachable']);
    $newStatus = $prevStatus;
    $newFailures = $prevFailures;
    $newRtt = $lastRtt;
    $newLoss = isset($pingResult['packet_loss']) ? (int)$pingResult['packet_loss'] : ($reachable ? 0 : 100);

    if ($reachable) {
        $newRtt = isset($pingResult['rtt_ms']) ? (float)$pingResult['rtt_ms'] : 1.0;
        $newFailures = 0;
        $lastConnected = $now;

        if ($prevStatus === 'offline') {
            $verifiedDowntime = (!$hadGap && $observedSince !== null) ? max(0, $now - $observedSince) : null;
            if ($verifiedDowntime !== null) {
                $lastDowntime = $verifiedDowntime;
            }
            $note = ($verifiedDowntime !== null)
                ? ('Back online (verified downtime: ' . ngwUbntFormatDuration($verifiedDowntime) . ')')
                : 'Observed online after unmonitored interval';
            $pendingEvents[] = array('type' => 'online', 'at' => $now, 'rtt' => $newRtt, 'dur' => $verifiedDowntime, 'note' => $note);
            $observedSince = $now;
        } elseif ($prevStatus === 'unknown' || $prevStatus === 'disabled') {
            $pendingEvents[] = array('type' => 'online', 'at' => $now, 'rtt' => $newRtt, 'dur' => null, 'note' => 'Initial ping succeeded');
            $observedSince = $now;
        } elseif ($observedSince === null) {
            $observedSince = $now;
        }

        $newStatus = 'online';

        if (is_array($telemetry)) {
            if (!empty($telemetry['attempted'])) {
                $teleAttemptAt = $now;
            }
            if (!empty($telemetry['mac_address'])) {
                $normMac = ngwUbntNormalizeMac((string)$telemetry['mac_address']);
                if ($normMac !== '') {
                    $macAddr = $normMac;
                }
            }
            if (!empty($telemetry['vendor'])) {
                $vendorStr = trim((string)$telemetry['vendor']);
            }
            if (!empty($telemetry['device_model'])) {
                $devModel = ngwUbntCleanModelString($telemetry['device_model']);
            }
            if (!empty($telemetry['firmware_version'])) {
                $fwVer = ngwUbntCleanFirmwareString($telemetry['firmware_version']);
            }
            if (array_key_exists('device_uptime_seconds', $telemetry) && $telemetry['device_uptime_seconds'] !== null) {
                $devUptime = max(0, (int)$telemetry['device_uptime_seconds']);
                $teleUpdatedAt = $now;
            }
            if (array_key_exists('link_uptime_seconds', $telemetry) && $telemetry['link_uptime_seconds'] !== null) {
                $linkUptime = max(0, (int)$telemetry['link_uptime_seconds']);
                $teleUpdatedAt = $now;
            }
            if (!empty($telemetry['radio_mode'])) {
                $radioMode = (string)$telemetry['radio_mode'];
            }
            if (!empty($telemetry['ssid'])) {
                $ssidStr = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$telemetry['ssid']));
                if (strlen($ssidStr) > 64) $ssidStr = substr($ssidStr, 0, 64);
            }
            if (array_key_exists('frequency_mhz', $telemetry) && $telemetry['frequency_mhz'] !== null) {
                $freqMhz = max(0, (int)$telemetry['frequency_mhz']);
            }
            if (array_key_exists('signal_dbm', $telemetry) && $telemetry['signal_dbm'] !== null) {
                $signalDbm = (int)$telemetry['signal_dbm'];
            }
            if (array_key_exists('noise_floor_dbm', $telemetry) && $telemetry['noise_floor_dbm'] !== null) {
                $noiseDbm = (int)$telemetry['noise_floor_dbm'];
            }
            if (array_key_exists('tx_rate_mbps', $telemetry) && $telemetry['tx_rate_mbps'] !== null) {
                $txRate = round((float)$telemetry['tx_rate_mbps'], 1);
            }
            if (array_key_exists('rx_rate_mbps', $telemetry) && $telemetry['rx_rate_mbps'] !== null) {
                $rxRate = round((float)$telemetry['rx_rate_mbps'], 1);
            }
            if (array_key_exists('ccq_percent', $telemetry) && $telemetry['ccq_percent'] !== null) {
                $ccqPct = max(0, min(100, (int)$telemetry['ccq_percent']));
            }
            if (array_key_exists('connected_stations', $telemetry) && $telemetry['connected_stations'] !== null) {
                $connSta = max(0, (int)$telemetry['connected_stations']);
            }
            if (!empty($telemetry['source'])) {
                $teleSource = (string)$telemetry['source'];
                $teleUpdatedAt = $now;
            }
            if ($vendorStr === '' && $macAddr !== '') {
                $vendorStr = ngwUbntLookupMacVendor($macAddr);
            }
            if ($vendorStr === '' && ($devModel !== '' || $fwVer !== '')) {
                $vendorStr = ngwUbntDetectVendorFromText($devModel . ' ' . $fwVer);
            }
        }
    } else {
        $newFailures = $prevFailures + 1;
        $newLoss = 100;

        if ($newFailures >= $failureThreshold) {
            if ($prevStatus !== 'offline') {
                $verifiedUptime = ($prevStatus === 'online' && !$hadGap && $observedSince !== null) ? max(0, $now - $observedSince) : null;
                if ($verifiedUptime !== null) {
                    $prevUptime = $verifiedUptime;
                }
                $lastDisconnected = $now;
                $observedSince = $now;
                $statusReason = !empty($pingResult['status_text']) ? (' (' . $pingResult['status_text'] . ')') : '';
                $pendingEvents[] = array(
                    'type' => 'offline',
                    'at' => $now,
                    'rtt' => null,
                    'dur' => $verifiedUptime,
                    'note' => 'Confirmed offline after ' . $failureThreshold . ' consecutive failed pings' . $statusReason,
                );
            } elseif ($observedSince === null) {
                $observedSince = $now;
            }
            $newStatus = 'offline';
            $devUptime = null;
            $linkUptime = null;
        } else {
            if ($prevStatus === 'disabled') {
                $newStatus = 'unknown';
            }
            if ($observedSince === null) {
                $observedSince = $now;
            }
        }
    }

    return array(
        'router_id' => $routerId,
        'device_id' => $deviceId,
        'pending_events' => $pendingEvents,
        'fields' => array(
            'current_status' => $newStatus,
            'consecutive_failures' => $newFailures,
            'last_rtt_ms' => $newRtt,
            'last_packet_loss' => $newLoss,
            'last_connected_at' => $lastConnected,
            'last_disconnected_at' => $lastDisconnected,
            'observed_state_since' => $observedSince,
            'last_observed_at' => $now,
            'last_downtime_seconds' => $lastDowntime,
            'previous_uptime_seconds' => $prevUptime,
            'mac_address' => $macAddr,
            'vendor' => $vendorStr,
            'device_model' => $devModel,
            'firmware_version' => $fwVer,
            'device_uptime_seconds' => $devUptime,
            'link_uptime_seconds' => $linkUptime,
            'radio_mode' => $radioMode,
            'ssid' => $ssidStr,
            'frequency_mhz' => $freqMhz,
            'signal_dbm' => $signalDbm,
            'noise_floor_dbm' => $noiseDbm,
            'tx_rate_mbps' => $txRate,
            'rx_rate_mbps' => $rxRate,
            'ccq_percent' => $ccqPct,
            'connected_stations' => $connSta,
            'telemetry_source' => $teleSource,
            'telemetry_updated_at' => $teleUpdatedAt,
            'telemetry_attempt_at' => $teleAttemptAt,
            'updated_at' => $now,
        ),
    );
}

/**
 * Persist a batch of ping + telemetry updates in a single SQLite transaction or single JSON lock/write cycle.
 * Each item in $batchItems must have keys: 'device' (array), 'ping' (array), 'telemetry' (array|null).
 */
function ngwUbntApplyPingBatch($store, array $batchItems, $now, $pollIntervalSeconds, $failureThreshold) {
    if (empty($batchItems)) {
        return array();
    }

    $computed = array();
    foreach ($batchItems as $item) {
        if (!is_array($item) || empty($item['device']) || !isset($item['ping'])) {
            continue;
        }
        $computed[] = ngwUbntComputePingUpdate(
            $item['device'],
            $item['ping'],
            $now,
            $pollIntervalSeconds,
            $failureThreshold,
            isset($item['telemetry']) ? $item['telemetry'] : null
        );
    }
    if (empty($computed)) {
        return array();
    }

    $results = array();
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }
        try {
            $stmt = $pdo->prepare("
                UPDATE ubnt_devices
                SET current_status = :status,
                    consecutive_failures = :failures,
                    last_rtt_ms = :rtt,
                    last_packet_loss = :loss,
                    last_connected_at = :last_connected,
                    last_disconnected_at = :last_disconnected,
                    observed_state_since = :observed_since,
                    last_observed_at = :last_observed,
                    last_downtime_seconds = :last_downtime,
                    previous_uptime_seconds = :prev_uptime,
                    mac_address = :mac_addr,
                    vendor = :vendor,
                    device_model = :dev_model,
                    firmware_version = :fw_ver,
                    device_uptime_seconds = :dev_uptime,
                    link_uptime_seconds = :link_uptime,
                    radio_mode = :radio_mode,
                    ssid = :ssid,
                    frequency_mhz = :freq_mhz,
                    signal_dbm = :signal_dbm,
                    noise_floor_dbm = :noise_dbm,
                    tx_rate_mbps = :tx_rate,
                    rx_rate_mbps = :rx_rate,
                    ccq_percent = :ccq_pct,
                    connected_stations = :conn_sta,
                    telemetry_source = :tele_source,
                    telemetry_updated_at = :tele_updated_at,
                    telemetry_attempt_at = :tele_attempt_at,
                    updated_at = :updated_at
                WHERE id = :id AND router_id = :router_id
            ");
            foreach ($computed as $c) {
                $rId = $c['router_id'];
                $dId = $c['device_id'];
                $f = $c['fields'];
                foreach ($c['pending_events'] as $ev) {
                    ngwUbntInsertEvent($store, $rId, $dId, $ev['type'], $ev['at'], $ev['rtt'], $ev['dur'], $ev['note']);
                }
                $stmt->execute(array(
                    ':status' => $f['current_status'],
                    ':failures' => $f['consecutive_failures'],
                    ':rtt' => $f['last_rtt_ms'],
                    ':loss' => $f['last_packet_loss'],
                    ':last_connected' => $f['last_connected_at'],
                    ':last_disconnected' => $f['last_disconnected_at'],
                    ':observed_since' => $f['observed_state_since'],
                    ':last_observed' => $f['last_observed_at'],
                    ':last_downtime' => $f['last_downtime_seconds'],
                    ':prev_uptime' => $f['previous_uptime_seconds'],
                    ':mac_addr' => $f['mac_address'],
                    ':vendor' => $f['vendor'],
                    ':dev_model' => $f['device_model'],
                    ':fw_ver' => $f['firmware_version'],
                    ':dev_uptime' => $f['device_uptime_seconds'],
                    ':link_uptime' => $f['link_uptime_seconds'],
                    ':radio_mode' => $f['radio_mode'],
                    ':ssid' => $f['ssid'],
                    ':freq_mhz' => $f['frequency_mhz'],
                    ':signal_dbm' => $f['signal_dbm'],
                    ':noise_dbm' => $f['noise_floor_dbm'],
                    ':tx_rate' => $f['tx_rate_mbps'],
                    ':rx_rate' => $f['rx_rate_mbps'],
                    ':ccq_pct' => $f['ccq_percent'],
                    ':conn_sta' => $f['connected_stations'],
                    ':tele_source' => $f['telemetry_source'],
                    ':tele_updated_at' => $f['telemetry_updated_at'],
                    ':tele_attempt_at' => $f['telemetry_attempt_at'],
                    ':updated_at' => $f['updated_at'],
                    ':id' => $dId,
                    ':router_id' => $rId,
                ));
            }
            if ($startedTx) {
                $pdo->commit();
            }
        } catch (Exception $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        if (count($computed) === 1) {
            $c0 = $computed[0];
            $updated = ngwUbntGetDeviceById($store, $c0['router_id'], $c0['device_id']);
            if ($updated) {
                $results[$c0['device_id']] = ngwUbntEnrichDeviceRow($updated, $pollIntervalSeconds, $failureThreshold, $now);
            }
        }
        return $results;
    }

    $updatedRows = ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($computed) {
        $byKey = array();
        foreach ($computed as $c) {
            $k = $c['router_id'] . '|' . $c['device_id'];
            $byKey[$k] = $c;
            foreach ($c['pending_events'] as $ev) {
                ngwUbntJsonAppendEvent($state, $c['router_id'], $c['device_id'], $ev['type'], $ev['at'], $ev['rtt'], $ev['dur'], $ev['note']);
            }
        }
        $rowsOut = array();
        foreach ($state['devices'] as &$d) {
            $k = ((string)$d['router_id']) . '|' . ((int)$d['id']);
            if (!isset($byKey[$k])) {
                continue;
            }
            $f = $byKey[$k]['fields'];
            foreach ($f as $col => $val) {
                $d[$col] = $val;
            }
            $dirty = true;
            $rowsOut[(int)$d['id']] = $d;
        }
        unset($d);
        return $rowsOut;
    });

    foreach ($updatedRows as $dId => $row) {
        $results[$dId] = ngwUbntEnrichDeviceRow($row, $pollIntervalSeconds, $failureThreshold, $now);
    }
    return $results;
}

/**
 * Evaluate a single ping outcome + optional Ubiquiti radio telemetry and persist cleanly.
 */
function ngwUbntApplyPingResult($store, array $device, array $pingResult, $now, $pollIntervalSeconds, $failureThreshold, $telemetry = null) {
    $batchRes = ngwUbntApplyPingBatch($store, array(
        array('device' => $device, 'ping' => $pingResult, 'telemetry' => $telemetry),
    ), $now, $pollIntervalSeconds, $failureThreshold);
    $dId = (int)$device['id'];
    return isset($batchRes[$dId]) ? $batchRes[$dId] : null;
}
