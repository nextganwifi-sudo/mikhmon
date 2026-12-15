<?php
/*
 * NextGan WiFi Solution — Advanced Radio Link & Access Point Monitoring Storage
 * Dual-backend persistence & on-demand telemetry state machine:
 *   - Primary: SQLite (PDO pdo_sqlite) with automatic schema migration
 *   - Fallback: Atomic flock-locked JSON storage (data/ubiquiti_monitor.json)
 *
 * Security rule: SNMP community strings are NEVER returned by public/enriched
 * list/detail/script getters unless $includeSecret = true is passed server-side
 * exclusively for RouterOS API execution.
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

function ngwUbntNormalizeSnmpVersion($raw) {
    $v = strtolower(trim((string)$raw));
    if ($v === '2' || $v === '2c' || $v === 'v2' || $v === 'v2c') {
        return '2c';
    }
    return '1';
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
            snmp_community TEXT NOT NULL DEFAULT '115511',
            snmp_version TEXT NOT NULL DEFAULT '1',
            manual_model TEXT NOT NULL DEFAULT '',
            is_enabled INTEGER NOT NULL DEFAULT 1,
            current_status TEXT NOT NULL DEFAULT 'unknown',
            consecutive_failures INTEGER NOT NULL DEFAULT 0,
            last_rtt_ms REAL NULL,
            last_packet_loss INTEGER NULL,
            last_connected_at INTEGER NULL,
            last_disconnected_at INTEGER NULL,
            observed_state_since INTEGER NULL,
            last_observed_at INTEGER NULL,
            last_successful_at INTEGER NULL,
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
            channel_width_mhz INTEGER NULL,
            security_mode TEXT NOT NULL DEFAULT '',
            signal_dbm INTEGER NULL,
            rssi_dbm INTEGER NULL,
            noise_floor_dbm INTEGER NULL,
            tx_power_dbm INTEGER NULL,
            distance_meters INTEGER NULL,
            tx_rate_mbps REAL NULL,
            rx_rate_mbps REAL NULL,
            ccq_percent INTEGER NULL,
            connected_stations INTEGER NULL,
            stations_json TEXT NOT NULL DEFAULT '[]',
            lan_speed_mbps INTEGER NULL,
            rx_bytes INTEGER NULL,
            tx_bytes INTEGER NULL,
            lan_errors INTEGER NULL,
            cpu_percent INTEGER NULL,
            memory_percent INTEGER NULL,
            telemetry_source TEXT NOT NULL DEFAULT '',
            telemetry_updated_at INTEGER NULL,
            telemetry_attempt_at INTEGER NULL,
            collection_error TEXT NOT NULL DEFAULT '',
            snapshot_json TEXT NOT NULL DEFAULT '{}',
            created_at INTEGER NOT NULL,
            updated_at INTEGER NOT NULL,
            UNIQUE(router_id, ip_address)
        );
    ");

    // Non-destructive column migration for existing SQLite databases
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
        'snmp_community' => "TEXT NOT NULL DEFAULT '115511'",
        'snmp_version' => "TEXT NOT NULL DEFAULT '1'",
        'manual_model' => "TEXT NOT NULL DEFAULT ''",
        'last_successful_at' => 'INTEGER NULL',
        'mac_address' => "TEXT NOT NULL DEFAULT ''",
        'vendor' => "TEXT NOT NULL DEFAULT ''",
        'device_model' => "TEXT NOT NULL DEFAULT ''",
        'firmware_version' => "TEXT NOT NULL DEFAULT ''",
        'device_uptime_seconds' => 'INTEGER NULL',
        'link_uptime_seconds' => 'INTEGER NULL',
        'radio_mode' => "TEXT NOT NULL DEFAULT ''",
        'ssid' => "TEXT NOT NULL DEFAULT ''",
        'frequency_mhz' => 'INTEGER NULL',
        'channel_width_mhz' => 'INTEGER NULL',
        'security_mode' => "TEXT NOT NULL DEFAULT ''",
        'signal_dbm' => 'INTEGER NULL',
        'rssi_dbm' => 'INTEGER NULL',
        'noise_floor_dbm' => 'INTEGER NULL',
        'tx_power_dbm' => 'INTEGER NULL',
        'distance_meters' => 'INTEGER NULL',
        'tx_rate_mbps' => 'REAL NULL',
        'rx_rate_mbps' => 'REAL NULL',
        'ccq_percent' => 'INTEGER NULL',
        'connected_stations' => 'INTEGER NULL',
        'stations_json' => "TEXT NOT NULL DEFAULT '[]'",
        'lan_speed_mbps' => 'INTEGER NULL',
        'rx_bytes' => 'INTEGER NULL',
        'tx_bytes' => 'INTEGER NULL',
        'lan_errors' => 'INTEGER NULL',
        'cpu_percent' => 'INTEGER NULL',
        'memory_percent' => 'INTEGER NULL',
        'telemetry_source' => "TEXT NOT NULL DEFAULT ''",
        'telemetry_updated_at' => 'INTEGER NULL',
        'telemetry_attempt_at' => 'INTEGER NULL',
        'collection_error' => "TEXT NOT NULL DEFAULT ''",
        'snapshot_json' => "TEXT NOT NULL DEFAULT '{}'",
    );
    foreach ($extraCols as $colName => $colDef) {
        if (!isset($existingCols[$colName])) {
            $pdo->exec("ALTER TABLE ubnt_devices ADD COLUMN {$colName} {$colDef};");
        }
    }

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ubnt_devices_router ON ubnt_devices(router_id, category, name);");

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
            poll_interval_seconds INTEGER NOT NULL DEFAULT 30,
            failure_threshold INTEGER NOT NULL DEFAULT 1,
            updated_at INTEGER NOT NULL
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ubnt_script_configs (
            router_id TEXT PRIMARY KEY,
            common_snmp_community TEXT NOT NULL DEFAULT '115511',
            snmp_version TEXT NOT NULL DEFAULT '1',
            manual_ips_json TEXT NOT NULL DEFAULT '[]',
            script_name TEXT NOT NULL DEFAULT 'NGW-RadioLink-Collector',
            installed INTEGER NOT NULL DEFAULT 0,
            last_generated_at INTEGER NULL,
            last_installed_at INTEGER NULL,
            last_synced_at INTEGER NULL,
            last_status TEXT NOT NULL DEFAULT '',
            last_message TEXT NOT NULL DEFAULT '',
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
        'script_configs' => array(),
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
        'script_configs' => (isset($decoded['script_configs']) && is_array($decoded['script_configs'])) ? $decoded['script_configs'] : array(),
    );
    foreach ($state['devices'] as &$d) {
        if (isset($d['id']) && (int)$d['id'] >= $state['next_device_id']) {
            $state['next_device_id'] = (int)$d['id'] + 1;
        }
        if (!isset($d['category'])) $d['category'] = 'radio_link';
        $d['category'] = ngwUbntNormalizeCategory($d['category']);
        if (!isset($d['snmp_community'])) $d['snmp_community'] = '115511';
        if (!isset($d['snmp_version'])) $d['snmp_version'] = '1';
        if (!isset($d['manual_model'])) $d['manual_model'] = '';
        if (!array_key_exists('last_successful_at', $d)) $d['last_successful_at'] = null;
        if (!isset($d['mac_address'])) $d['mac_address'] = '';
        if (!isset($d['vendor'])) $d['vendor'] = '';
        if (!isset($d['device_model'])) $d['device_model'] = '';
        if (!isset($d['firmware_version'])) $d['firmware_version'] = '';
        if (!array_key_exists('device_uptime_seconds', $d)) $d['device_uptime_seconds'] = null;
        if (!array_key_exists('link_uptime_seconds', $d)) $d['link_uptime_seconds'] = null;
        if (!isset($d['radio_mode'])) $d['radio_mode'] = '';
        if (!isset($d['ssid'])) $d['ssid'] = '';
        if (!array_key_exists('frequency_mhz', $d)) $d['frequency_mhz'] = null;
        if (!array_key_exists('channel_width_mhz', $d)) $d['channel_width_mhz'] = null;
        if (!isset($d['security_mode'])) $d['security_mode'] = '';
        if (!array_key_exists('signal_dbm', $d)) $d['signal_dbm'] = null;
        if (!array_key_exists('rssi_dbm', $d)) $d['rssi_dbm'] = null;
        if (!array_key_exists('noise_floor_dbm', $d)) $d['noise_floor_dbm'] = null;
        if (!array_key_exists('tx_power_dbm', $d)) $d['tx_power_dbm'] = null;
        if (!array_key_exists('distance_meters', $d)) $d['distance_meters'] = null;
        if (!array_key_exists('tx_rate_mbps', $d)) $d['tx_rate_mbps'] = null;
        if (!array_key_exists('rx_rate_mbps', $d)) $d['rx_rate_mbps'] = null;
        if (!array_key_exists('ccq_percent', $d)) $d['ccq_percent'] = null;
        if (!array_key_exists('connected_stations', $d)) $d['connected_stations'] = null;
        if (!isset($d['stations_json'])) $d['stations_json'] = '[]';
        if (!array_key_exists('lan_speed_mbps', $d)) $d['lan_speed_mbps'] = null;
        if (!array_key_exists('rx_bytes', $d)) $d['rx_bytes'] = null;
        if (!array_key_exists('tx_bytes', $d)) $d['tx_bytes'] = null;
        if (!array_key_exists('lan_errors', $d)) $d['lan_errors'] = null;
        if (!array_key_exists('cpu_percent', $d)) $d['cpu_percent'] = null;
        if (!array_key_exists('memory_percent', $d)) $d['memory_percent'] = null;
        if (!isset($d['telemetry_source'])) $d['telemetry_source'] = '';
        if (!array_key_exists('telemetry_updated_at', $d)) $d['telemetry_updated_at'] = null;
        if (!array_key_exists('telemetry_attempt_at', $d)) $d['telemetry_attempt_at'] = null;
        if (!isset($d['collection_error'])) $d['collection_error'] = '';
        if (!isset($d['snapshot_json'])) $d['snapshot_json'] = '{}';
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
        throw new RuntimeException('Failed to encode monitoring storage state.');
    }
    $tmpPath = $jsonPath . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmpPath, $encoded, LOCK_EX) === false) {
        @unlink($tmpPath);
        throw new RuntimeException('Failed to write monitoring storage file.');
    }
    @chmod($tmpPath, 0640);
    if (!@rename($tmpPath, $jsonPath)) {
        if (@file_put_contents($jsonPath, $encoded, LOCK_EX) === false) {
            @unlink($tmpPath);
            throw new RuntimeException('Failed to update monitoring storage file.');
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
        throw new RuntimeException('Unable to open monitoring storage lock file.');
    }
    if (!@flock($fp, LOCK_EX)) {
        @fclose($fp);
        throw new RuntimeException('Unable to lock monitoring storage file.');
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
 * Formatting, validation, telemetry parsers & sanitization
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

function ngwUbntParseDurationToSeconds($raw, $type = '') {
    $s = trim((string)$raw);
    if ($s === '') {
        return null;
    }
    $lowType = strtolower(trim((string)$type));

    if (preg_match('/^(?:(\d+)w)?\s*(?:(\d+)d)?\s*(\d{1,2}):(\d{2}):(\d{2})(?:\.\d+)?$/i', $s, $m)) {
        $w = isset($m[1]) && $m[1] !== '' ? (int)$m[1] : 0;
        $d = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 0;
        $h = (int)$m[3];
        $min = (int)$m[4];
        $sec = (int)$m[5];
        return ($w * 604800) + ($d * 86400) + ($h * 3600) + ($min * 60) + $sec;
    }

    if (preg_match('/^(?:(\d+)w)?(?:(\d+)d)?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?$/i', $s, $m)
        && (($m[1] ?? '') !== '' || ($m[2] ?? '') !== '' || ($m[3] ?? '') !== '' || ($m[4] ?? '') !== '' || ($m[5] ?? '') !== '')) {
        $w = !empty($m[1]) ? (int)$m[1] : 0;
        $d = !empty($m[2]) ? (int)$m[2] : 0;
        $h = !empty($m[3]) ? (int)$m[3] : 0;
        $min = !empty($m[4]) ? (int)$m[4] : 0;
        $sec = !empty($m[5]) ? (int)$m[5] : 0;
        return ($w * 604800) + ($d * 86400) + ($h * 3600) + ($min * 60) + $sec;
    }

    if (preg_match('/^\d+(?:\.\d+)?$/', $s)) {
        $val = (float)$s;
        if (strpos($lowType, 'timetick') !== false || strpos($lowType, 'time-tick') !== false) {
            return max(0, (int)floor($val / 100.0));
        }
        return max(0, (int)floor($val));
    }

    return null;
}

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
    if (strlen($s) > 80) {
        $s = substr($s, 0, 80);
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

function ngwUbntSanitizeSnmpCommunity($raw, $default = '115511') {
    $s = trim((string)$raw);
    $s = preg_replace('/[^\x21-\x7E]/', '', $s);
    if ($s === '') {
        return $default;
    }
    if (strlen($s) > 64) {
        $s = substr($s, 0, 64);
    }
    return $s;
}

function ngwUbntValidateDeviceInput($name, $ip, $description, $webScheme = 'http', $webPort = 80, $snmpCommunity = '115511', $category = 'radio_link', $snmpVersion = '1', $manualModel = '') {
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
    $cleanCategory = ngwUbntNormalizeCategory($category);
    $cleanCommunity = ($cleanCategory === 'ap') ? '' : ngwUbntSanitizeSnmpCommunity($snmpCommunity, '115511');
    $cleanSnmpVer = ($cleanCategory === 'ap') ? '1' : ngwUbntNormalizeSnmpVersion($snmpVersion);
    $cleanManualModel = ($cleanCategory === 'ap') ? '' : ngwUbntCleanModelString($manualModel);

    if ($cleanName === '') {
        return array('ok' => false, 'error' => 'Device Name is required.');
    }
    if (function_exists('mb_strlen') ? mb_strlen($cleanName, 'UTF-8') > 80 : strlen($cleanName) > 80) {
        return array('ok' => false, 'error' => 'Device Name must be 80 characters or fewer.');
    }
    if ($cleanIp === '' || filter_var($cleanIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        return array('ok' => false, 'error' => 'Please enter a valid IPv4 address (e.g. 192.168.10.205).');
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
        'snmp_version' => $cleanSnmpVer,
        'manual_model' => $cleanManualModel,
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

function ngwUbntDecodeJsonArray($raw, $default = array()) {
    if (is_array($raw)) {
        return $raw;
    }
    if (!is_string($raw) || trim($raw) === '') {
        return $default;
    }
    $dec = @json_decode($raw, true);
    return is_array($dec) ? $dec : $default;
}

/**
 * Enrich a stored DB/JSON row for frontend JSON responses.
 * CRITICAL SECURITY INVARIANT: NEVER includes `snmp_community` in output!
 */
function ngwUbntEnrichDeviceRow(array $row, $pollIntervalSeconds, $failureThreshold, $now = null) {
    if ($now === null) {
        $now = time();
    }
    $category = ngwUbntNormalizeCategory(isset($row['category']) ? $row['category'] : 'radio_link');
    $isAp = ($category === 'ap');
    $isEnabled = ((int)$row['is_enabled']) === 1;
    $status = $isEnabled ? (string)$row['current_status'] : 'disabled';
    $lastObserved = (isset($row['last_observed_at']) && $row['last_observed_at'] !== null && $row['last_observed_at'] !== '') ? (int)$row['last_observed_at'] : null;
    $lastSuccessful = (isset($row['last_successful_at']) && $row['last_successful_at'] !== null && $row['last_successful_at'] !== '') ? (int)$row['last_successful_at'] : null;
    $observedSince = (isset($row['observed_state_since']) && $row['observed_state_since'] !== null && $row['observed_state_since'] !== '') ? (int)$row['observed_state_since'] : null;

    $verifiedWindowSeconds = null;
    if ($isEnabled && $observedSince !== null && $lastObserved !== null) {
        $verifiedWindowSeconds = max(0, $now - $observedSince);
    }

    $currentUptimeSec = ($status === 'online') ? $verifiedWindowSeconds : null;
    $currentDowntimeSec = ($status === 'offline') ? $verifiedWindowSeconds : null;

    $teleUpdatedAt = (isset($row['telemetry_updated_at']) && $row['telemetry_updated_at'] !== null && $row['telemetry_updated_at'] !== '') ? (int)$row['telemetry_updated_at'] : null;
    $rawDeviceUptime = (isset($row['device_uptime_seconds']) && $row['device_uptime_seconds'] !== null && $row['device_uptime_seconds'] !== '') ? (int)$row['device_uptime_seconds'] : null;
    $rawLinkUptime = (isset($row['link_uptime_seconds']) && $row['link_uptime_seconds'] !== null && $row['link_uptime_seconds'] !== '') ? (int)$row['link_uptime_seconds'] : null;

    // For Access Point (Ping-Only), strictly clear all radio-only telemetry from output
    if ($isAp) {
        $stations = array();
        $macAddr = '';
        $vendorStr = '';
        $devModelStr = '';
        $manualModel = '';
        $fwVerStr = '';
        $liveDeviceUptime = null;
        $liveLinkUptime = null;
    } else {
        $liveDeviceUptime = ($status === 'offline' || !$isEnabled) ? null : $rawDeviceUptime;
        $liveLinkUptime = ($status === 'offline' || !$isEnabled) ? null : $rawLinkUptime;
        $macAddr = isset($row['mac_address']) ? ngwUbntNormalizeMac((string)$row['mac_address']) : '';
        $manualModel = isset($row['manual_model']) ? ngwUbntCleanModelString((string)$row['manual_model']) : '';
        $devModelStr = isset($row['device_model']) ? ngwUbntCleanModelString((string)$row['device_model']) : '';
        if ($devModelStr === '' && $manualModel !== '') {
            $devModelStr = $manualModel;
        }
        $fwVerStr = isset($row['firmware_version']) ? (string)$row['firmware_version'] : '';
        $vendorStr = isset($row['vendor']) ? trim((string)$row['vendor']) : '';
        if ($vendorStr === '' && $macAddr !== '') {
            $vendorStr = ngwUbntLookupMacVendor($macAddr);
        }
        if ($vendorStr === '' && ($devModelStr !== '' || $fwVerStr !== '')) {
            $vendorStr = ngwUbntDetectVendorFromText($devModelStr . ' ' . $fwVerStr);
        }
        $stations = ngwUbntDecodeJsonArray(isset($row['stations_json']) ? $row['stations_json'] : '[]', array());
    }

    $hasCommunity = !$isAp && isset($row['snmp_community']) && trim((string)$row['snmp_community']) !== '';
    $snmpVer = $isAp ? null : ngwUbntNormalizeSnmpVersion(isset($row['snmp_version']) ? $row['snmp_version'] : '1');
    $intOrNull = function ($key) use ($row, $isAp) {
        if ($isAp) return null;
        return (isset($row[$key]) && $row[$key] !== null && $row[$key] !== '' && is_numeric($row[$key])) ? (int)$row[$key] : null;
    };
    $floatOrNull = function ($key, $prec = 1) use ($row, $isAp) {
        if ($isAp) return null;
        return (isset($row[$key]) && $row[$key] !== null && $row[$key] !== '' && is_numeric($row[$key])) ? round((float)$row[$key], $prec) : null;
    };

    return array(
        'id' => (int)$row['id'],
        'router_id' => (string)$row['router_id'],
        'name' => (string)$row['name'],
        'ip_address' => (string)$row['ip_address'],
        'category' => $category,
        'description' => (string)$row['description'],
        'web_scheme' => (string)$row['web_scheme'],
        'web_port' => (int)$row['web_port'],
        'has_snmp_community' => $hasCommunity,
        'snmp_version' => $snmpVer,
        'manual_model' => $manualModel,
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
        'last_successful_at' => $lastSuccessful,
        'collection_error' => isset($row['collection_error']) ? (string)$row['collection_error'] : '',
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
        'radio_mode' => $isAp ? '' : (isset($row['radio_mode']) ? (string)$row['radio_mode'] : ''),
        'ssid' => $isAp ? '' : (isset($row['ssid']) ? (string)$row['ssid'] : ''),
        'frequency_mhz' => $intOrNull('frequency_mhz'),
        'channel_width_mhz' => $intOrNull('channel_width_mhz'),
        'security_mode' => $isAp ? '' : (isset($row['security_mode']) ? (string)$row['security_mode'] : ''),
        'signal_dbm' => $intOrNull('signal_dbm'),
        'rssi_dbm' => $intOrNull('rssi_dbm'),
        'noise_floor_dbm' => $intOrNull('noise_floor_dbm'),
        'tx_power_dbm' => $intOrNull('tx_power_dbm'),
        'distance_meters' => $intOrNull('distance_meters'),
        'tx_rate_mbps' => $floatOrNull('tx_rate_mbps', 1),
        'rx_rate_mbps' => $floatOrNull('rx_rate_mbps', 1),
        'ccq_percent' => $intOrNull('ccq_percent'),
        'connected_stations' => $intOrNull('connected_stations'),
        'stations' => $stations,
        'lan_speed_mbps' => $intOrNull('lan_speed_mbps'),
        'rx_bytes' => $intOrNull('rx_bytes'),
        'tx_bytes' => $intOrNull('tx_bytes'),
        'lan_errors' => $intOrNull('lan_errors'),
        'cpu_percent' => $intOrNull('cpu_percent'),
        'memory_percent' => $intOrNull('memory_percent'),
        'telemetry_source' => $isAp ? '' : (isset($row['telemetry_source']) ? (string)$row['telemetry_source'] : ''),
        'telemetry_updated_at' => $isAp ? null : $teleUpdatedAt,
        'created_at' => (int)$row['created_at'],
        'updated_at' => (int)$row['updated_at'],
    );
}

/* =========================================================================
 * Dual-backend CRUD & Summary API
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
            'poll_interval_seconds' => 30,
            'failure_threshold' => 1,
        );
    }
    return array(
        'poll_interval_seconds' => max(8, min(300, (int)$row['poll_interval_seconds'])),
        'failure_threshold' => max(1, min(10, (int)$row['failure_threshold'])),
    );
}

function ngwUbntSaveRouterSettings($store, $routerId, $pollIntervalSeconds, $failureThreshold = 1) {
    $interval = max(8, min(300, (int)$pollIntervalSeconds));
    $threshold = max(1, min(10, (int)$failureThreshold));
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
        // 6 Required Summary Cards
        'radio_total' => 0,
        'radio_online' => 0,
        'radio_offline' => 0,
        'ap_total' => 0,
        'ap_online' => 0,
        'ap_offline' => 0,
        'last_updated_at' => null,
    );

    foreach ($rows as $row) {
        $d = ngwUbntEnrichDeviceRow($row, $settings['poll_interval_seconds'], $settings['failure_threshold'], $now);
        $devices[] = $d;
        $summary['total']++;
        if ($d['last_observed_at'] !== null) {
            if ($summary['last_updated_at'] === null || $d['last_observed_at'] > $summary['last_updated_at']) {
                $summary['last_updated_at'] = $d['last_observed_at'];
            }
        }
        if ($d['category'] === 'ap') {
            $summary['ap']++;
            $summary['ap_total']++;
            if ($d['current_status'] === 'online') {
                $summary['ap_online']++;
            } elseif ($d['current_status'] === 'offline') {
                $summary['ap_offline']++;
            }
        } else {
            $summary['radio_link']++;
            $summary['radio_total']++;
            if ($d['current_status'] === 'online') {
                $summary['radio_online']++;
            } elseif ($d['current_status'] === 'offline') {
                $summary['radio_offline']++;
            }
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
    $cat = ngwUbntNormalizeCategory(isset($v['category']) ? $v['category'] : 'radio_link');
    $comm = ($cat === 'ap') ? '' : (isset($v['snmp_community']) && $v['snmp_community'] !== '' ? (string)$v['snmp_community'] : '115511');
    $ver = ($cat === 'ap') ? '1' : ngwUbntNormalizeSnmpVersion(isset($v['snmp_version']) ? $v['snmp_version'] : '1');
    $manualModel = ($cat === 'ap') ? '' : (isset($v['manual_model']) ? (string)$v['manual_model'] : '');

    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $ins = $pdo->prepare("
            INSERT INTO ubnt_devices (router_id, name, ip_address, category, description, web_scheme, web_port, snmp_community, snmp_version, manual_model, is_enabled, current_status, consecutive_failures, created_at, updated_at)
            VALUES (:router_id, :name, :ip, :category, :desc, :scheme, :port, :snmp_comm, :snmp_ver, :manual_model, 1, 'unknown', 0, :created_at, :updated_at)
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
            ':snmp_ver' => $ver,
            ':manual_model' => $manualModel,
            ':created_at' => $now,
            ':updated_at' => $now,
        ));
        return (int)$pdo->lastInsertId();
    }

    return ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $v, $comm, $ver, $manualModel, $cat, $now) {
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
            'snmp_version' => $ver,
            'manual_model' => $manualModel,
            'is_enabled' => 1,
            'current_status' => 'unknown',
            'consecutive_failures' => 0,
            'last_rtt_ms' => null,
            'last_packet_loss' => null,
            'last_connected_at' => null,
            'last_disconnected_at' => null,
            'observed_state_since' => null,
            'last_observed_at' => null,
            'last_successful_at' => null,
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
            'channel_width_mhz' => null,
            'security_mode' => '',
            'signal_dbm' => null,
            'rssi_dbm' => null,
            'noise_floor_dbm' => null,
            'tx_power_dbm' => null,
            'distance_meters' => null,
            'tx_rate_mbps' => null,
            'rx_rate_mbps' => null,
            'ccq_percent' => null,
            'connected_stations' => null,
            'stations_json' => '[]',
            'lan_speed_mbps' => null,
            'rx_bytes' => null,
            'tx_bytes' => null,
            'lan_errors' => null,
            'cpu_percent' => null,
            'memory_percent' => null,
            'telemetry_source' => '',
            'telemetry_updated_at' => null,
            'telemetry_attempt_at' => null,
            'collection_error' => '',
            'snapshot_json' => '{}',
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
    $cat = ngwUbntNormalizeCategory(isset($v['category']) ? $v['category'] : 'radio_link');
    $comm = ($cat === 'ap') ? '' : (isset($v['snmp_community']) && $v['snmp_community'] !== '' ? (string)$v['snmp_community'] : '115511');
    $ver = ($cat === 'ap') ? '1' : ngwUbntNormalizeSnmpVersion(isset($v['snmp_version']) ? $v['snmp_version'] : '1');
    $manualModel = ($cat === 'ap') ? '' : (isset($v['manual_model']) ? (string)$v['manual_model'] : '');

    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        if ($ipChanged || $cat === 'ap') {
            $upd = $pdo->prepare("
                UPDATE ubnt_devices
                SET name = :name, ip_address = :ip, category = :category, description = :desc, web_scheme = :scheme, web_port = :port,
                    snmp_community = :snmp_comm, snmp_version = :snmp_ver, manual_model = :manual_model,
                    current_status = CASE WHEN is_enabled = 1 THEN CASE WHEN :reset_st = 1 THEN 'unknown' ELSE current_status END ELSE 'disabled' END,
                    consecutive_failures = CASE WHEN :reset_st2 = 1 THEN 0 ELSE consecutive_failures END,
                    last_rtt_ms = CASE WHEN :reset_st3 = 1 THEN NULL ELSE last_rtt_ms END,
                    last_packet_loss = CASE WHEN :reset_st4 = 1 THEN NULL ELSE last_packet_loss END,
                    observed_state_since = CASE WHEN :reset_st5 = 1 THEN NULL ELSE observed_state_since END,
                    last_observed_at = CASE WHEN :reset_st6 = 1 THEN NULL ELSE last_observed_at END,
                    mac_address = '', vendor = '', device_model = '', firmware_version = '',
                    device_uptime_seconds = NULL, link_uptime_seconds = NULL,
                    radio_mode = '', ssid = '', frequency_mhz = NULL, channel_width_mhz = NULL, security_mode = '',
                    signal_dbm = NULL, rssi_dbm = NULL, noise_floor_dbm = NULL, tx_power_dbm = NULL, distance_meters = NULL,
                    tx_rate_mbps = NULL, rx_rate_mbps = NULL, ccq_percent = NULL, connected_stations = NULL, stations_json = '[]',
                    lan_speed_mbps = NULL, rx_bytes = NULL, tx_bytes = NULL, lan_errors = NULL, cpu_percent = NULL, memory_percent = NULL,
                    telemetry_source = '', telemetry_updated_at = NULL, telemetry_attempt_at = NULL, collection_error = '', snapshot_json = '{}',
                    updated_at = :updated_at
                WHERE id = :id AND router_id = :router_id
            ");
            $resetFlag = $ipChanged ? 1 : 0;
            $upd->execute(array(
                ':name' => $v['name'],
                ':ip' => $v['ip_address'],
                ':category' => $cat,
                ':desc' => $v['description'],
                ':scheme' => $v['web_scheme'],
                ':port' => $v['web_port'],
                ':snmp_comm' => $comm,
                ':snmp_ver' => $ver,
                ':manual_model' => $manualModel,
                ':reset_st' => $resetFlag,
                ':reset_st2' => $resetFlag,
                ':reset_st3' => $resetFlag,
                ':reset_st4' => $resetFlag,
                ':reset_st5' => $resetFlag,
                ':reset_st6' => $resetFlag,
                ':updated_at' => $now,
                ':id' => $idInt,
                ':router_id' => $routerId,
            ));
        } else {
            $upd = $pdo->prepare("
                UPDATE ubnt_devices
                SET name = :name, ip_address = :ip, category = :category, description = :desc, web_scheme = :scheme, web_port = :port,
                    snmp_community = :snmp_comm, snmp_version = :snmp_ver, manual_model = :manual_model,
                    telemetry_attempt_at = NULL, updated_at = :updated_at
                WHERE id = :id AND router_id = :router_id
            ");
            $upd->execute(array(
                ':name' => $v['name'],
                ':ip' => $v['ip_address'],
                ':category' => $cat,
                ':desc' => $v['description'],
                ':scheme' => $v['web_scheme'],
                ':port' => $v['web_port'],
                ':snmp_comm' => $comm,
                ':snmp_ver' => $ver,
                ':manual_model' => $manualModel,
                ':updated_at' => $now,
                ':id' => $idInt,
                ':router_id' => $routerId,
            ));
        }
        return true;
    }

    return ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $idInt, $v, $comm, $ver, $manualModel, $cat, $ipChanged, $now) {
        foreach ($state['devices'] as &$d) {
            if ((int)$d['id'] === $idInt && (string)$d['router_id'] === (string)$routerId) {
                $d['name'] = (string)$v['name'];
                $d['ip_address'] = (string)$v['ip_address'];
                $d['category'] = $cat;
                $d['description'] = (string)$v['description'];
                $d['web_scheme'] = (string)$v['web_scheme'];
                $d['web_port'] = (int)$v['web_port'];
                $d['snmp_community'] = $comm;
                $d['snmp_version'] = $ver;
                $d['manual_model'] = $manualModel;
                $d['telemetry_attempt_at'] = null;
                if ($ipChanged || $cat === 'ap') {
                    if ($ipChanged) {
                        $d['current_status'] = ((int)$d['is_enabled'] === 1) ? 'unknown' : 'disabled';
                        $d['consecutive_failures'] = 0;
                        $d['last_rtt_ms'] = null;
                        $d['last_packet_loss'] = null;
                        $d['observed_state_since'] = null;
                        $d['last_observed_at'] = null;
                    }
                    $d['mac_address'] = '';
                    $d['vendor'] = '';
                    $d['device_model'] = '';
                    $d['firmware_version'] = '';
                    $d['device_uptime_seconds'] = null;
                    $d['link_uptime_seconds'] = null;
                    $d['radio_mode'] = '';
                    $d['ssid'] = '';
                    $d['frequency_mhz'] = null;
                    $d['channel_width_mhz'] = null;
                    $d['security_mode'] = '';
                    $d['signal_dbm'] = null;
                    $d['rssi_dbm'] = null;
                    $d['noise_floor_dbm'] = null;
                    $d['tx_power_dbm'] = null;
                    $d['distance_meters'] = null;
                    $d['tx_rate_mbps'] = null;
                    $d['rx_rate_mbps'] = null;
                    $d['ccq_percent'] = null;
                    $d['connected_stations'] = null;
                    $d['stations_json'] = '[]';
                    $d['lan_speed_mbps'] = null;
                    $d['rx_bytes'] = null;
                    $d['tx_bytes'] = null;
                    $d['lan_errors'] = null;
                    $d['cpu_percent'] = null;
                    $d['memory_percent'] = null;
                    $d['telemetry_source'] = '';
                    $d['telemetry_updated_at'] = null;
                    $d['collection_error'] = '';
                    $d['snapshot_json'] = '{}';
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
                collection_error = '',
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
                $d['collection_error'] = '';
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
 * Central Script Manager Storage & Builder (Zero Scheduler Rule)
 * ========================================================================= */

function ngwUbntSanitizeManualIps($rawList) {
    if (!is_array($rawList)) {
        return array();
    }
    $seen = array();
    $clean = array();
    foreach ($rawList as $item) {
        if (is_string($item)) {
            $ip = trim($item);
            $label = '';
            $enabled = true;
        } elseif (is_array($item)) {
            $ip = isset($item['ip']) ? trim((string)$item['ip']) : '';
            $label = isset($item['label']) ? trim(preg_replace('/\s+/', ' ', (string)$item['label'])) : '';
            $enabled = array_key_exists('enabled', $item) ? !empty($item['enabled']) : true;
        } else {
            continue;
        }
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            continue;
        }
        if (isset($seen[$ip])) {
            continue;
        }
        $seen[$ip] = true;
        if (strlen($label) > 64) {
            $label = substr($label, 0, 64);
        }
        $clean[] = array(
            'ip' => $ip,
            'label' => $label,
            'enabled' => (bool)$enabled,
        );
        if (count($clean) >= 200) {
            break;
        }
    }
    return $clean;
}

function ngwUbntBuildRouterOsScript(array $config, $forPreview = true) {
    $ips = isset($config['manual_ips']) && is_array($config['manual_ips']) ? $config['manual_ips'] : array();
    $enabledIps = array();
    foreach ($ips as $entry) {
        if (!is_array($entry) || empty($entry['ip'])) continue;
        if (array_key_exists('enabled', $entry) && !$entry['enabled']) continue;
        if (filter_var($entry['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $enabledIps[] = $entry['ip'];
        }
    }
    $ipArrayExpr = empty($enabledIps) ? '[:toarray ""]' : ('[:toarray "' . implode(',', $enabledIps) . '"]');
    $snmpVer = ngwUbntNormalizeSnmpVersion(isset($config['snmp_version']) ? $config['snmp_version'] : '1');
    $rosSnmpVer = ($snmpVer === '2c') ? '2c' : '1';

    if ($forPreview) {
        $commExpr = '"***MASKED***"';
    } else {
        $rawComm = isset($config['common_snmp_community']) ? ngwUbntSanitizeSnmpCommunity($config['common_snmp_community'], '115511') : '115511';
        $escaped = str_replace(array('\\', '"', '$'), array('\\\\', '\\"', '\\$'), $rawComm);
        $commExpr = '"' . $escaped . '"';
    }

    $lines = array(
        '# NextGan WiFi Solution - Centralized Radio Link On-Demand Collector',
        '# Mode: ON-DEMAND ONLY (No /system scheduler created)',
        ':local radioIps ' . $ipArrayExpr . ';',
        ':local snmpComm ' . $commExpr . ';',
        ':local snmpVer "' . $rosSnmpVer . '";',
        ':foreach rip in=$radioIps do={',
        '  :local alive [/ping $rip count=2 interval=150ms as-value];',
        '  :do {',
        '    /tool snmp-get address=$rip community=$snmpComm version=$snmpVer oid="1.3.6.1.2.1.1.3.0" as-value;',
        '    /tool snmp-get address=$rip community=$snmpComm version=$snmpVer oid="1.3.6.1.4.1.41112.1.4.5.1.5.1" as-value;',
        '    /tool snmp-get address=$rip community=$snmpComm version=$snmpVer oid="1.3.6.1.4.1.41112.1.4.5.1.7.1" as-value;',
        '  } on-error={ :log warning ("NGW Radio SNMP timeout: " . $rip); };',
        '}',
        ':log info ("NGW Radio Link on-demand collector completed for " . [:len $radioIps] . " target(s)");',
    );
    return implode("\n", $lines);
}

function ngwUbntBuildRouterOsTerminalCommand(array $config, $forPreview = true) {
    $scriptName = isset($config['script_name']) && trim((string)$config['script_name']) !== ''
        ? trim((string)$config['script_name'])
        : 'NGW-RadioLink-Collector';
    $rawSource = ngwUbntBuildRouterOsScript($config, $forPreview);
    $escapedSource = str_replace(
        array('\\', '"', '$', "\r\n", "\r", "\n"),
        array('\\\\', '\\"', '\\$', '\n', '\n', '\n'),
        $rawSource
    );
    $safeName = str_replace(array('\\', '"', '$'), array('\\\\', '\\"', '\\$'), $scriptName);
    $comment = 'NextGan WiFi Radio Link Collector (On-Demand Only)';

    $lines = array(
        '# Paste in MikroTik Terminal (Replaces IPs without duplicates — Zero Scheduler)',
        ':local ngwSrc "' . $escapedSource . '";',
        ':local ngwIds [/system script find name="' . $safeName . '"];',
        ':if ([:len $ngwIds] > 0) do={ /system script set [find name="' . $safeName . '"] source=$ngwSrc comment="' . $comment . '" } else={ /system script add name="' . $safeName . '" comment="' . $comment . '" dont-require-permissions=no source=$ngwSrc };',
        '/system script run [find name="' . $safeName . '"];',
    );
    return implode("\n", $lines);
}

function ngwUbntGetScriptConfig($store, $routerId, $includeSecret = false) {
    $now = time();
    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare('SELECT * FROM ubnt_script_configs WHERE router_id = :router_id LIMIT 1');
        $stmt->execute(array(':router_id' => $routerId));
        $row = $stmt->fetch();
    } else {
        $state = ngwUbntJsonRead($store);
        $row = (isset($state['script_configs'][$routerId]) && is_array($state['script_configs'][$routerId]))
            ? $state['script_configs'][$routerId]
            : null;
    }

    if (!$row) {
        $row = array(
            'router_id' => $routerId,
            'common_snmp_community' => '115511',
            'snmp_version' => '1',
            'manual_ips_json' => '[]',
            'script_name' => 'NGW-RadioLink-Collector',
            'installed' => 0,
            'last_generated_at' => null,
            'last_installed_at' => null,
            'last_synced_at' => null,
            'last_status' => '',
            'last_message' => '',
            'updated_at' => $now,
        );
    }

    $manualIps = ngwUbntSanitizeManualIps(ngwUbntDecodeJsonArray(isset($row['manual_ips_json']) ? $row['manual_ips_json'] : '[]', array()));
    $comm = ngwUbntSanitizeSnmpCommunity(isset($row['common_snmp_community']) ? $row['common_snmp_community'] : '115511', '115511');
    $ver = ngwUbntNormalizeSnmpVersion(isset($row['snmp_version']) ? $row['snmp_version'] : '1');
    $scriptName = isset($row['script_name']) && trim((string)$row['script_name']) !== ''
        ? trim((string)$row['script_name'])
        : 'NGW-RadioLink-Collector';

    $out = array(
        'router_id' => $routerId,
        'has_snmp_community' => ($comm !== ''),
        'snmp_version' => $ver,
        'manual_ips' => $manualIps,
        'script_name' => $scriptName,
        'installed' => !empty($row['installed']),
        'last_generated_at' => (isset($row['last_generated_at']) && is_numeric($row['last_generated_at'])) ? (int)$row['last_generated_at'] : null,
        'last_installed_at' => (isset($row['last_installed_at']) && is_numeric($row['last_installed_at'])) ? (int)$row['last_installed_at'] : null,
        'last_synced_at' => (isset($row['last_synced_at']) && is_numeric($row['last_synced_at'])) ? (int)$row['last_synced_at'] : null,
        'last_status' => isset($row['last_status']) ? (string)$row['last_status'] : '',
        'last_message' => isset($row['last_message']) ? (string)$row['last_message'] : '',
        'updated_at' => isset($row['updated_at']) && is_numeric($row['updated_at']) ? (int)$row['updated_at'] : $now,
    );
    $out['script_preview'] = ngwUbntBuildRouterOsTerminalCommand($out, true);
    if ($includeSecret) {
        $out['common_snmp_community'] = $comm;
    }
    return $out;
}

function ngwUbntSaveScriptConfig($store, $routerId, array $patch) {
    $current = ngwUbntGetScriptConfig($store, $routerId, true);
    $now = time();

    $comm = (isset($patch['common_snmp_community']) && trim((string)$patch['common_snmp_community']) !== '')
        ? ngwUbntSanitizeSnmpCommunity($patch['common_snmp_community'], '115511')
        : $current['common_snmp_community'];
    $ver = isset($patch['snmp_version'])
        ? ngwUbntNormalizeSnmpVersion($patch['snmp_version'])
        : $current['snmp_version'];
    $manualIps = array_key_exists('manual_ips', $patch)
        ? ngwUbntSanitizeManualIps($patch['manual_ips'])
        : $current['manual_ips'];
    $scriptName = (isset($patch['script_name']) && trim((string)$patch['script_name']) !== '')
        ? preg_replace('/[^A-Za-z0-9_.-]/', '-', trim((string)$patch['script_name']))
        : $current['script_name'];
    if ($scriptName === '') {
        $scriptName = 'NGW-RadioLink-Collector';
    }

    $installed = array_key_exists('installed', $patch) ? (!empty($patch['installed']) ? 1 : 0) : ($current['installed'] ? 1 : 0);
    $lastGen = array_key_exists('last_generated_at', $patch) ? $patch['last_generated_at'] : $current['last_generated_at'];
    $lastInst = array_key_exists('last_installed_at', $patch) ? $patch['last_installed_at'] : $current['last_installed_at'];
    $lastSync = array_key_exists('last_synced_at', $patch) ? $patch['last_synced_at'] : $current['last_synced_at'];
    $lastStatus = array_key_exists('last_status', $patch) ? (string)$patch['last_status'] : $current['last_status'];
    $lastMessage = array_key_exists('last_message', $patch) ? (string)$patch['last_message'] : $current['last_message'];
    $ipsJson = json_encode($manualIps, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        $stmt = $pdo->prepare("
            INSERT INTO ubnt_script_configs (
                router_id, common_snmp_community, snmp_version, manual_ips_json, script_name,
                installed, last_generated_at, last_installed_at, last_synced_at, last_status, last_message, updated_at
            ) VALUES (
                :router_id, :comm, :ver, :ips_json, :script_name,
                :installed, :last_gen, :last_inst, :last_sync, :last_status, :last_msg, :updated_at
            )
            ON CONFLICT(router_id) DO UPDATE SET
                common_snmp_community = excluded.common_snmp_community,
                snmp_version = excluded.snmp_version,
                manual_ips_json = excluded.manual_ips_json,
                script_name = excluded.script_name,
                installed = excluded.installed,
                last_generated_at = excluded.last_generated_at,
                last_installed_at = excluded.last_installed_at,
                last_synced_at = excluded.last_synced_at,
                last_status = excluded.last_status,
                last_message = excluded.last_message,
                updated_at = excluded.updated_at
        ");
        $stmt->execute(array(
            ':router_id' => $routerId,
            ':comm' => $comm,
            ':ver' => $ver,
            ':ips_json' => $ipsJson,
            ':script_name' => $scriptName,
            ':installed' => $installed,
            ':last_gen' => $lastGen,
            ':last_inst' => $lastInst,
            ':last_sync' => $lastSync,
            ':last_status' => $lastStatus,
            ':last_msg' => $lastMessage,
            ':updated_at' => $now,
        ));
    } else {
        ngwUbntJsonMutate($store, function (&$state, &$dirty) use ($routerId, $comm, $ver, $ipsJson, $scriptName, $installed, $lastGen, $lastInst, $lastSync, $lastStatus, $lastMessage, $now) {
            $state['script_configs'][$routerId] = array(
                'router_id' => $routerId,
                'common_snmp_community' => $comm,
                'snmp_version' => $ver,
                'manual_ips_json' => $ipsJson,
                'script_name' => $scriptName,
                'installed' => $installed,
                'last_generated_at' => $lastGen,
                'last_installed_at' => $lastInst,
                'last_synced_at' => $lastSync,
                'last_status' => $lastStatus,
                'last_message' => $lastMessage,
                'updated_at' => $now,
            );
            $dirty = true;
            return true;
        });
    }

    return ngwUbntGetScriptConfig($store, $routerId, false);
}

/* =========================================================================
 * MikroTik RouterOS /ping reply parser & On-Demand state machine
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
 * Evaluate a single on-demand check outcome + optional Radio Link SNMP telemetry.
 * Access Points strictly store ping results only (no radio/SNMP telemetry).
 */
function ngwUbntApplyPingResult($store, array $device, array $pingResult, $now, $pollIntervalSeconds, $failureThreshold, $telemetry = null) {
    $routerId = (string)$device['router_id'];
    $deviceId = (int)$device['id'];
    $category = ngwUbntNormalizeCategory(isset($device['category']) ? $device['category'] : 'radio_link');
    $isAp = ($category === 'ap');
    $prevStatus = (string)$device['current_status'];
    $prevFailures = (int)$device['consecutive_failures'];
    $lastConnected = (isset($device['last_connected_at']) && $device['last_connected_at'] !== null && $device['last_connected_at'] !== '') ? (int)$device['last_connected_at'] : null;
    $lastDisconnected = (isset($device['last_disconnected_at']) && $device['last_disconnected_at'] !== null && $device['last_disconnected_at'] !== '') ? (int)$device['last_disconnected_at'] : null;
    $observedSince = (isset($device['observed_state_since']) && $device['observed_state_since'] !== null && $device['observed_state_since'] !== '') ? (int)$device['observed_state_since'] : null;
    $lastObserved = (isset($device['last_observed_at']) && $device['last_observed_at'] !== null && $device['last_observed_at'] !== '') ? (int)$device['last_observed_at'] : null;
    $lastSuccessful = (isset($device['last_successful_at']) && $device['last_successful_at'] !== null && $device['last_successful_at'] !== '') ? (int)$device['last_successful_at'] : null;
    $lastDowntime = (isset($device['last_downtime_seconds']) && $device['last_downtime_seconds'] !== null && $device['last_downtime_seconds'] !== '') ? (int)$device['last_downtime_seconds'] : null;
    $prevUptime = (isset($device['previous_uptime_seconds']) && $device['previous_uptime_seconds'] !== null && $device['previous_uptime_seconds'] !== '') ? (int)$device['previous_uptime_seconds'] : null;
    $lastRtt = (isset($device['last_rtt_ms']) && $device['last_rtt_ms'] !== null && $device['last_rtt_ms'] !== '') ? (float)$device['last_rtt_ms'] : null;

    // Preserve prior telemetry only for Radio Link devices
    $macAddr = $isAp ? '' : (isset($device['mac_address']) ? ngwUbntNormalizeMac((string)$device['mac_address']) : '');
    $vendorStr = $isAp ? '' : (isset($device['vendor']) ? trim((string)$device['vendor']) : '');
    $devModel = $isAp ? '' : (isset($device['device_model']) ? (string)$device['device_model'] : '');
    $fwVer = $isAp ? '' : (isset($device['firmware_version']) ? (string)$device['firmware_version'] : '');
    $devUptime = ($isAp || !isset($device['device_uptime_seconds']) || $device['device_uptime_seconds'] === '' || $device['device_uptime_seconds'] === null) ? null : (int)$device['device_uptime_seconds'];
    $linkUptime = ($isAp || !isset($device['link_uptime_seconds']) || $device['link_uptime_seconds'] === '' || $device['link_uptime_seconds'] === null) ? null : (int)$device['link_uptime_seconds'];
    $radioMode = $isAp ? '' : (isset($device['radio_mode']) ? (string)$device['radio_mode'] : '');
    $ssidStr = $isAp ? '' : (isset($device['ssid']) ? (string)$device['ssid'] : '');
    $freqMhz = ($isAp || !isset($device['frequency_mhz']) || $device['frequency_mhz'] === '' || $device['frequency_mhz'] === null) ? null : (int)$device['frequency_mhz'];
    $chanWidth = ($isAp || !isset($device['channel_width_mhz']) || $device['channel_width_mhz'] === '' || $device['channel_width_mhz'] === null) ? null : (int)$device['channel_width_mhz'];
    $secMode = $isAp ? '' : (isset($device['security_mode']) ? (string)$device['security_mode'] : '');
    $signalDbm = ($isAp || !isset($device['signal_dbm']) || $device['signal_dbm'] === '' || $device['signal_dbm'] === null) ? null : (int)$device['signal_dbm'];
    $rssiDbm = ($isAp || !isset($device['rssi_dbm']) || $device['rssi_dbm'] === '' || $device['rssi_dbm'] === null) ? null : (int)$device['rssi_dbm'];
    $noiseDbm = ($isAp || !isset($device['noise_floor_dbm']) || $device['noise_floor_dbm'] === '' || $device['noise_floor_dbm'] === null) ? null : (int)$device['noise_floor_dbm'];
    $txPower = ($isAp || !isset($device['tx_power_dbm']) || $device['tx_power_dbm'] === '' || $device['tx_power_dbm'] === null) ? null : (int)$device['tx_power_dbm'];
    $distMeters = ($isAp || !isset($device['distance_meters']) || $device['distance_meters'] === '' || $device['distance_meters'] === null) ? null : (int)$device['distance_meters'];
    $txRate = ($isAp || !isset($device['tx_rate_mbps']) || $device['tx_rate_mbps'] === '' || $device['tx_rate_mbps'] === null) ? null : (float)$device['tx_rate_mbps'];
    $rxRate = ($isAp || !isset($device['rx_rate_mbps']) || $device['rx_rate_mbps'] === '' || $device['rx_rate_mbps'] === null) ? null : (float)$device['rx_rate_mbps'];
    $ccqPct = ($isAp || !isset($device['ccq_percent']) || $device['ccq_percent'] === '' || $device['ccq_percent'] === null) ? null : (int)$device['ccq_percent'];
    $connSta = ($isAp || !isset($device['connected_stations']) || $device['connected_stations'] === '' || $device['connected_stations'] === null) ? null : (int)$device['connected_stations'];
    $stationsJson = $isAp ? '[]' : (isset($device['stations_json']) && trim((string)$device['stations_json']) !== '' ? (string)$device['stations_json'] : '[]');
    $lanSpeed = ($isAp || !isset($device['lan_speed_mbps']) || $device['lan_speed_mbps'] === '' || $device['lan_speed_mbps'] === null) ? null : (int)$device['lan_speed_mbps'];
    $rxBytes = ($isAp || !isset($device['rx_bytes']) || $device['rx_bytes'] === '' || $device['rx_bytes'] === null) ? null : (int)$device['rx_bytes'];
    $txBytes = ($isAp || !isset($device['tx_bytes']) || $device['tx_bytes'] === '' || $device['tx_bytes'] === null) ? null : (int)$device['tx_bytes'];
    $lanErrors = ($isAp || !isset($device['lan_errors']) || $device['lan_errors'] === '' || $device['lan_errors'] === null) ? null : (int)$device['lan_errors'];
    $cpuPct = ($isAp || !isset($device['cpu_percent']) || $device['cpu_percent'] === '' || $device['cpu_percent'] === null) ? null : (int)$device['cpu_percent'];
    $memPct = ($isAp || !isset($device['memory_percent']) || $device['memory_percent'] === '' || $device['memory_percent'] === null) ? null : (int)$device['memory_percent'];
    $teleSource = $isAp ? '' : (isset($device['telemetry_source']) ? (string)$device['telemetry_source'] : '');
    $teleUpdatedAt = ($isAp || !isset($device['telemetry_updated_at']) || $device['telemetry_updated_at'] === '' || $device['telemetry_updated_at'] === null) ? null : (int)$device['telemetry_updated_at'];
    $teleAttemptAt = ($isAp || !isset($device['telemetry_attempt_at']) || $device['telemetry_attempt_at'] === '' || $device['telemetry_attempt_at'] === null) ? null : (int)$device['telemetry_attempt_at'];
    $collectionErr = '';
    $snapshotJson = $isAp ? '{}' : (isset($device['snapshot_json']) && trim((string)$device['snapshot_json']) !== '' ? (string)$device['snapshot_json'] : '{}');

    $pendingEvents = array();
    $reachable = !empty($pingResult['reachable']);
    $newStatus = $prevStatus;
    $newFailures = $prevFailures;
    $newRtt = $lastRtt;
    $newLoss = isset($pingResult['packet_loss']) ? (int)$pingResult['packet_loss'] : ($reachable ? 0 : 100);

    if ($reachable) {
        $newRtt = isset($pingResult['rtt_ms']) ? (float)$pingResult['rtt_ms'] : 1.0;
        $newFailures = 0;
        $lastConnected = $now;
        $lastSuccessful = $now;

        if ($prevStatus === 'offline') {
            $verifiedDowntime = ($observedSince !== null) ? max(0, $now - $observedSince) : null;
            if ($verifiedDowntime !== null) {
                $lastDowntime = $verifiedDowntime;
            }
            $note = ($verifiedDowntime !== null)
                ? ('Back online (downtime: ' . ngwUbntFormatDuration($verifiedDowntime) . ')')
                : 'Device responded to ping';
            $pendingEvents[] = array('type' => 'online', 'at' => $now, 'rtt' => $newRtt, 'dur' => $verifiedDowntime, 'note' => $note);
            $observedSince = $now;
        } elseif ($prevStatus === 'unknown' || $prevStatus === 'disabled') {
            $pendingEvents[] = array('type' => 'online', 'at' => $now, 'rtt' => $newRtt, 'dur' => null, 'note' => ($isAp ? 'AP ping check succeeded' : 'Radio link check succeeded'));
            $observedSince = $now;
        } elseif ($observedSince === null) {
            $observedSince = $now;
        }

        $newStatus = 'online';

        if (!$isAp && is_array($telemetry)) {
            if (!empty($telemetry['attempted'])) {
                $teleAttemptAt = $now;
            }
            if (isset($telemetry['collection_error']) && trim((string)$telemetry['collection_error']) !== '') {
                $collectionErr = (string)$telemetry['collection_error'];
            }
            if (!empty($telemetry['mac_address'])) {
                $normMac = ngwUbntNormalizeMac((string)$telemetry['mac_address']);
                if ($normMac !== '') $macAddr = $normMac;
            }
            if (!empty($telemetry['vendor'])) {
                $vendorStr = trim((string)$telemetry['vendor']);
            }
            if (!empty($telemetry['device_model'])) {
                $devModel = ngwUbntCleanModelString($telemetry['device_model']);
            } elseif ($devModel === '' && !empty($device['manual_model'])) {
                $devModel = ngwUbntCleanModelString($device['manual_model']);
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
            if (array_key_exists('channel_width_mhz', $telemetry) && $telemetry['channel_width_mhz'] !== null) {
                $chanWidth = max(0, (int)$telemetry['channel_width_mhz']);
            }
            if (!empty($telemetry['security_mode'])) {
                $secMode = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$telemetry['security_mode']));
            }
            if (array_key_exists('signal_dbm', $telemetry) && $telemetry['signal_dbm'] !== null) {
                $signalDbm = (int)$telemetry['signal_dbm'];
            }
            if (array_key_exists('rssi_dbm', $telemetry) && $telemetry['rssi_dbm'] !== null) {
                $rssiDbm = (int)$telemetry['rssi_dbm'];
            }
            if (array_key_exists('noise_floor_dbm', $telemetry) && $telemetry['noise_floor_dbm'] !== null) {
                $noiseDbm = (int)$telemetry['noise_floor_dbm'];
            }
            if (array_key_exists('tx_power_dbm', $telemetry) && $telemetry['tx_power_dbm'] !== null) {
                $txPower = (int)$telemetry['tx_power_dbm'];
            }
            if (array_key_exists('distance_meters', $telemetry) && $telemetry['distance_meters'] !== null) {
                $distMeters = max(0, (int)$telemetry['distance_meters']);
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
            if (isset($telemetry['stations']) && is_array($telemetry['stations'])) {
                $stationsJson = json_encode(array_values($telemetry['stations']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            if (array_key_exists('lan_speed_mbps', $telemetry) && $telemetry['lan_speed_mbps'] !== null) {
                $lanSpeed = max(0, (int)$telemetry['lan_speed_mbps']);
            }
            if (array_key_exists('rx_bytes', $telemetry) && $telemetry['rx_bytes'] !== null) {
                $rxBytes = max(0, (int)$telemetry['rx_bytes']);
            }
            if (array_key_exists('tx_bytes', $telemetry) && $telemetry['tx_bytes'] !== null) {
                $txBytes = max(0, (int)$telemetry['tx_bytes']);
            }
            if (array_key_exists('lan_errors', $telemetry) && $telemetry['lan_errors'] !== null) {
                $lanErrors = max(0, (int)$telemetry['lan_errors']);
            }
            if (array_key_exists('cpu_percent', $telemetry) && $telemetry['cpu_percent'] !== null) {
                $cpuPct = max(0, min(100, (int)$telemetry['cpu_percent']));
            }
            if (array_key_exists('memory_percent', $telemetry) && $telemetry['memory_percent'] !== null) {
                $memPct = max(0, min(100, (int)$telemetry['memory_percent']));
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
            $snapshotJson = json_encode(array(
                'checked_at' => $now,
                'source' => $teleSource,
                'signal_dbm' => $signalDbm,
                'noise_floor_dbm' => $noiseDbm,
                'ccq_percent' => $ccqPct,
                'tx_rate_mbps' => $txRate,
                'rx_rate_mbps' => $rxRate,
                'cpu_percent' => $cpuPct,
                'memory_percent' => $memPct,
            ), JSON_UNESCAPED_SLASHES);
        }
    } else {
        $newFailures = $prevFailures + 1;
        $newLoss = 100;
        $statusReason = !empty($pingResult['status_text']) ? (string)$pingResult['status_text'] : 'timeout';
        $collectionErr = 'Ping failed (' . $statusReason . ', 100% loss)';

        if ($newFailures >= max(1, (int)$failureThreshold)) {
            if ($prevStatus !== 'offline') {
                $verifiedUptime = ($prevStatus === 'online' && $observedSince !== null) ? max(0, $now - $observedSince) : null;
                if ($verifiedUptime !== null) {
                    $prevUptime = $verifiedUptime;
                }
                $lastDisconnected = $now;
                $observedSince = $now;
                $pendingEvents[] = array(
                    'type' => 'offline',
                    'at' => $now,
                    'rtt' => null,
                    'dur' => $verifiedUptime,
                    'note' => 'Unreachable via MikroTik ping (' . $statusReason . ', 100% loss)',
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

    if (ngwUbntIsSqliteStore($store)) {
        $pdo = ngwUbntExtractPdo($store);
        foreach ($pendingEvents as $ev) {
            ngwUbntInsertEvent($store, $routerId, $deviceId, $ev['type'], $ev['at'], $ev['rtt'], $ev['dur'], $ev['note']);
        }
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
                last_successful_at = :last_successful,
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
                channel_width_mhz = :chan_width,
                security_mode = :sec_mode,
                signal_dbm = :signal_dbm,
                rssi_dbm = :rssi_dbm,
                noise_floor_dbm = :noise_dbm,
                tx_power_dbm = :tx_power,
                distance_meters = :dist_meters,
                tx_rate_mbps = :tx_rate,
                rx_rate_mbps = :rx_rate,
                ccq_percent = :ccq_pct,
                connected_stations = :conn_sta,
                stations_json = :stations_json,
                lan_speed_mbps = :lan_speed,
                rx_bytes = :rx_bytes,
                tx_bytes = :tx_bytes,
                lan_errors = :lan_errors,
                cpu_percent = :cpu_pct,
                memory_percent = :mem_pct,
                telemetry_source = :tele_source,
                telemetry_updated_at = :tele_updated_at,
                telemetry_attempt_at = :tele_attempt_at,
                collection_error = :collection_error,
                snapshot_json = :snapshot_json,
                updated_at = :updated_at
            WHERE id = :id AND router_id = :router_id
        ");
        $stmt->execute(array(
            ':status' => $newStatus,
            ':failures' => $newFailures,
            ':rtt' => $newRtt,
            ':loss' => $newLoss,
            ':last_connected' => $lastConnected,
            ':last_disconnected' => $lastDisconnected,
            ':observed_since' => $observedSince,
            ':last_observed' => $now,
            ':last_successful' => $lastSuccessful,
            ':last_downtime' => $lastDowntime,
            ':prev_uptime' => $prevUptime,
            ':mac_addr' => $macAddr,
            ':vendor' => $vendorStr,
            ':dev_model' => $devModel,
            ':fw_ver' => $fwVer,
            ':dev_uptime' => $devUptime,
            ':link_uptime' => $linkUptime,
            ':radio_mode' => $radioMode,
            ':ssid' => $ssidStr,
            ':freq_mhz' => $freqMhz,
            ':chan_width' => $chanWidth,
            ':sec_mode' => $secMode,
            ':signal_dbm' => $signalDbm,
            ':rssi_dbm' => $rssiDbm,
            ':noise_dbm' => $noiseDbm,
            ':tx_power' => $txPower,
            ':dist_meters' => $distMeters,
            ':tx_rate' => $txRate,
            ':rx_rate' => $rxRate,
            ':ccq_pct' => $ccqPct,
            ':conn_sta' => $connSta,
            ':stations_json' => $stationsJson,
            ':lan_speed' => $lanSpeed,
            ':rx_bytes' => $rxBytes,
            ':tx_bytes' => $txBytes,
            ':lan_errors' => $lanErrors,
            ':cpu_pct' => $cpuPct,
            ':mem_pct' => $memPct,
            ':tele_source' => $teleSource,
            ':tele_updated_at' => $teleUpdatedAt,
            ':tele_attempt_at' => $teleAttemptAt,
            ':collection_error' => $collectionErr,
            ':snapshot_json' => $snapshotJson,
            ':updated_at' => $now,
            ':id' => $deviceId,
            ':router_id' => $routerId,
        ));
        $updated = ngwUbntGetDeviceById($store, $routerId, $deviceId);
        return $updated ? ngwUbntEnrichDeviceRow($updated, $pollIntervalSeconds, $failureThreshold, $now) : null;
    }

    $updatedRow = ngwUbntJsonMutate($store, function (&$state, &$dirty) use (
        $routerId, $deviceId, $pendingEvents, $newStatus, $newFailures, $newRtt, $newLoss,
        $lastConnected, $lastDisconnected, $observedSince, $now, $lastSuccessful, $lastDowntime, $prevUptime,
        $macAddr, $vendorStr, $devModel, $fwVer, $devUptime, $linkUptime, $radioMode,
        $ssidStr, $freqMhz, $chanWidth, $secMode, $signalDbm, $rssiDbm, $noiseDbm, $txPower, $distMeters,
        $txRate, $rxRate, $ccqPct, $connSta, $stationsJson, $lanSpeed, $rxBytes, $txBytes, $lanErrors,
        $cpuPct, $memPct, $teleSource, $teleUpdatedAt, $teleAttemptAt, $collectionErr, $snapshotJson
    ) {
        foreach ($pendingEvents as $ev) {
            ngwUbntJsonAppendEvent($state, $routerId, $deviceId, $ev['type'], $ev['at'], $ev['rtt'], $ev['dur'], $ev['note']);
        }
        foreach ($state['devices'] as &$d) {
            if ((int)$d['id'] === $deviceId && (string)$d['router_id'] === $routerId) {
                $d['current_status'] = $newStatus;
                $d['consecutive_failures'] = $newFailures;
                $d['last_rtt_ms'] = $newRtt;
                $d['last_packet_loss'] = $newLoss;
                $d['last_connected_at'] = $lastConnected;
                $d['last_disconnected_at'] = $lastDisconnected;
                $d['observed_state_since'] = $observedSince;
                $d['last_observed_at'] = $now;
                $d['last_successful_at'] = $lastSuccessful;
                $d['last_downtime_seconds'] = $lastDowntime;
                $d['previous_uptime_seconds'] = $prevUptime;
                $d['mac_address'] = $macAddr;
                $d['vendor'] = $vendorStr;
                $d['device_model'] = $devModel;
                $d['firmware_version'] = $fwVer;
                $d['device_uptime_seconds'] = $devUptime;
                $d['link_uptime_seconds'] = $linkUptime;
                $d['radio_mode'] = $radioMode;
                $d['ssid'] = $ssidStr;
                $d['frequency_mhz'] = $freqMhz;
                $d['channel_width_mhz'] = $chanWidth;
                $d['security_mode'] = $secMode;
                $d['signal_dbm'] = $signalDbm;
                $d['rssi_dbm'] = $rssiDbm;
                $d['noise_floor_dbm'] = $noiseDbm;
                $d['tx_power_dbm'] = $txPower;
                $d['distance_meters'] = $distMeters;
                $d['tx_rate_mbps'] = $txRate;
                $d['rx_rate_mbps'] = $rxRate;
                $d['ccq_percent'] = $ccqPct;
                $d['connected_stations'] = $connSta;
                $d['stations_json'] = $stationsJson;
                $d['lan_speed_mbps'] = $lanSpeed;
                $d['rx_bytes'] = $rxBytes;
                $d['tx_bytes'] = $txBytes;
                $d['lan_errors'] = $lanErrors;
                $d['cpu_percent'] = $cpuPct;
                $d['memory_percent'] = $memPct;
                $d['telemetry_source'] = $teleSource;
                $d['telemetry_updated_at'] = $teleUpdatedAt;
                $d['telemetry_attempt_at'] = $teleAttemptAt;
                $d['collection_error'] = $collectionErr;
                $d['snapshot_json'] = $snapshotJson;
                $d['updated_at'] = $now;
                $dirty = true;
                return $d;
            }
        }
        return null;
    });

    return $updatedRow ? ngwUbntEnrichDeviceRow($updatedRow, $pollIntervalSeconds, $failureThreshold, $now) : null;
}
