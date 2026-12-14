<?php
/*
 * NextGan WiFi Solution — Ubiquiti Device Management / Radio Link Monitoring
 * Dedicated SQLite storage & monitoring state machine (isolated from router config.php).
 */

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

function ngwUbntDataDir() {
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

function ngwUbntDbPath() {
    return ngwUbntDataDir() . DIRECTORY_SEPARATOR . 'ubiquiti_monitor.sqlite';
}

function ngwUbntNormalizeRouterId($session) {
    $clean = trim((string)$session);
    return $clean;
}

function ngwUbntGetPdo() {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!extension_loaded('pdo_sqlite')) {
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
            description TEXT NOT NULL DEFAULT '',
            web_scheme TEXT NOT NULL DEFAULT 'http',
            web_port INTEGER NOT NULL DEFAULT 80,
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
            created_at INTEGER NOT NULL,
            updated_at INTEGER NOT NULL,
            UNIQUE(router_id, ip_address)
        );
    ");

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
            poll_interval_seconds INTEGER NOT NULL DEFAULT 30,
            failure_threshold INTEGER NOT NULL DEFAULT 3,
            updated_at INTEGER NOT NULL
        );
    ");
}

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

function ngwUbntGetRouterSettings(PDO $pdo, $routerId) {
    $stmt = $pdo->prepare('SELECT poll_interval_seconds, failure_threshold FROM ubnt_router_settings WHERE router_id = :router_id LIMIT 1');
    $stmt->execute(array(':router_id' => $routerId));
    $row = $stmt->fetch();
    if (!$row) {
        return array(
            'poll_interval_seconds' => 30,
            'failure_threshold' => 3,
        );
    }
    $interval = max(10, min(300, (int)$row['poll_interval_seconds']));
    $threshold = max(2, min(10, (int)$row['failure_threshold']));
    return array(
        'poll_interval_seconds' => $interval,
        'failure_threshold' => $threshold,
    );
}

function ngwUbntSaveRouterSettings(PDO $pdo, $routerId, $pollIntervalSeconds, $failureThreshold = 3) {
    $interval = max(10, min(300, (int)$pollIntervalSeconds));
    $threshold = max(2, min(10, (int)$failureThreshold));
    $now = time();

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

    return array(
        'poll_interval_seconds' => $interval,
        'failure_threshold' => $threshold,
    );
}

function ngwUbntValidateDeviceInput($name, $ip, $description, $webScheme = 'http', $webPort = 80) {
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
        'description' => $cleanDesc,
        'web_scheme' => $cleanScheme,
        'web_port' => $portInt,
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
    return max((int)round($pollIntervalSeconds * 2.5), 75);
}

function ngwUbntEnrichDeviceRow(array $row, $pollIntervalSeconds, $failureThreshold, $now = null) {
    if ($now === null) {
        $now = time();
    }
    $isEnabled = ((int)$row['is_enabled']) === 1;
    $status = $isEnabled ? (string)$row['current_status'] : 'disabled';
    $lastObserved = ($row['last_observed_at'] !== null && $row['last_observed_at'] !== '') ? (int)$row['last_observed_at'] : null;
    $observedSince = ($row['observed_state_since'] !== null && $row['observed_state_since'] !== '') ? (int)$row['observed_state_since'] : null;
    $gapThreshold = ngwUbntGapThresholdSeconds($pollIntervalSeconds);
    $isStaleObservation = ($isEnabled && $lastObserved !== null && ($now - $lastObserved) > $gapThreshold);

    // Verified current uptime/downtime ONLY covers continuous monitored window, never unmonitored gaps.
    $verifiedWindowSeconds = null;
    if ($isEnabled && $observedSince !== null && $lastObserved !== null) {
        $windowEnd = $isStaleObservation ? $lastObserved : $now;
        $verifiedWindowSeconds = max(0, $windowEnd - $observedSince);
    }

    $currentUptimeSec = ($status === 'online') ? $verifiedWindowSeconds : null;
    $currentDowntimeSec = ($status === 'offline') ? $verifiedWindowSeconds : null;

    return array(
        'id' => (int)$row['id'],
        'router_id' => (string)$row['router_id'],
        'name' => (string)$row['name'],
        'ip_address' => (string)$row['ip_address'],
        'description' => (string)$row['description'],
        'web_scheme' => (string)$row['web_scheme'],
        'web_port' => (int)$row['web_port'],
        'web_url' => ngwUbntBuildWebUrl((string)$row['web_scheme'], (string)$row['ip_address'], (int)$row['web_port']),
        'is_enabled' => $isEnabled,
        'current_status' => $status,
        'consecutive_failures' => (int)$row['consecutive_failures'],
        'failure_threshold' => (int)$failureThreshold,
        'last_rtt_ms' => ($row['last_rtt_ms'] !== null && $row['last_rtt_ms'] !== '') ? round((float)$row['last_rtt_ms'], 1) : null,
        'last_packet_loss' => ($row['last_packet_loss'] !== null && $row['last_packet_loss'] !== '') ? (int)$row['last_packet_loss'] : null,
        'last_connected_at' => ($row['last_connected_at'] !== null && $row['last_connected_at'] !== '') ? (int)$row['last_connected_at'] : null,
        'last_disconnected_at' => ($row['last_disconnected_at'] !== null && $row['last_disconnected_at'] !== '') ? (int)$row['last_disconnected_at'] : null,
        'observed_state_since' => $observedSince,
        'last_observed_at' => $lastObserved,
        'is_stale_observation' => $isStaleObservation,
        'unmonitored_elapsed_seconds' => $isStaleObservation ? max(0, $now - $lastObserved) : 0,
        'current_uptime_seconds' => $currentUptimeSec,
        'current_downtime_seconds' => $currentDowntimeSec,
        'previous_uptime_seconds' => ($row['previous_uptime_seconds'] !== null && $row['previous_uptime_seconds'] !== '') ? (int)$row['previous_uptime_seconds'] : null,
        'last_downtime_seconds' => ($row['last_downtime_seconds'] !== null && $row['last_downtime_seconds'] !== '') ? (int)$row['last_downtime_seconds'] : null,
        'created_at' => (int)$row['created_at'],
        'updated_at' => (int)$row['updated_at'],
    );
}

function ngwUbntListDevices(PDO $pdo, $routerId, $settings = null) {
    if ($settings === null) {
        $settings = ngwUbntGetRouterSettings($pdo, $routerId);
    }
    $stmt = $pdo->prepare('SELECT * FROM ubnt_devices WHERE router_id = :router_id ORDER BY LOWER(name) ASC, id ASC');
    $stmt->execute(array(':router_id' => $routerId));
    $rows = $stmt->fetchAll();
    $now = time();
    $devices = array();
    $summary = array(
        'total' => 0,
        'online' => 0,
        'offline' => 0,
        'disabled' => 0,
        'unknown' => 0,
    );

    foreach ($rows as $row) {
        $d = ngwUbntEnrichDeviceRow($row, $settings['poll_interval_seconds'], $settings['failure_threshold'], $now);
        $devices[] = $d;
        $summary['total']++;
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

function ngwUbntGetDeviceById(PDO $pdo, $routerId, $deviceId) {
    $stmt = $pdo->prepare('SELECT * FROM ubnt_devices WHERE id = :id AND router_id = :router_id LIMIT 1');
    $stmt->execute(array(
        ':id' => (int)$deviceId,
        ':router_id' => $routerId,
    ));
    $row = $stmt->fetch();
    return $row ? $row : null;
}

function ngwUbntGetDeviceEvents(PDO $pdo, $routerId, $deviceId, $limit = 100) {
    $safeLimit = max(1, min(250, (int)$limit));
    $stmt = $pdo->prepare("
        SELECT id, event_type, occurred_at, rtt_ms, duration_seconds, note
        FROM ubnt_connection_events
        WHERE router_id = :router_id AND device_id = :device_id
        ORDER BY occurred_at DESC, id DESC
        LIMIT {$safeLimit}
    ");
    $stmt->execute(array(
        ':router_id' => $routerId,
        ':device_id' => (int)$deviceId,
    ));
    $rows = $stmt->fetchAll();
    $events = array();
    foreach ($rows as $r) {
        $events[] = array(
            'id' => (int)$r['id'],
            'event_type' => (string)$r['event_type'],
            'occurred_at' => (int)$r['occurred_at'],
            'rtt_ms' => ($r['rtt_ms'] !== null && $r['rtt_ms'] !== '') ? round((float)$r['rtt_ms'], 1) : null,
            'duration_seconds' => ($r['duration_seconds'] !== null && $r['duration_seconds'] !== '') ? (int)$r['duration_seconds'] : null,
            'note' => (string)$r['note'],
        );
    }
    return $events;
}

function ngwUbntInsertEvent(PDO $pdo, $routerId, $deviceId, $eventType, $occurredAt, $rttMs = null, $durationSeconds = null, $note = '') {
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

    // Retain the latest 250 history records per device to keep database compact.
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
}

function ngwUbntParseRttToMs($raw) {
    $s = trim((string)$raw);
    if ($s === '') {
        return null;
    }
    // RouterOS v6/v7 format: "3ms", "12ms345us", "520us", "1s20ms"
    if (preg_match('/^(?:(\d+)s)?(?:(\d+)ms)?(?:(\d+)us)?$/i', $s, $m) && ($m[1] !== '' || $m[2] !== '' || $m[3] !== '')) {
        $sec = isset($m[1]) && $m[1] !== '' ? (float)$m[1] : 0.0;
        $ms = isset($m[2]) && $m[2] !== '' ? (float)$m[2] : 0.0;
        $us = isset($m[3]) && $m[3] !== '' ? (float)$m[3] : 0.0;
        return round(($sec * 1000.0) + $ms + ($us / 1000.0), 1);
    }
    // RouterOS time format: "00:00:00.004"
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
 * Evaluate a single ping outcome against the 3-consecutive-failure & unmonitored-gap rules,
 * persisting state transitions cleanly in SQLite.
 */
function ngwUbntApplyPingResult(PDO $pdo, array $device, array $pingResult, $now, $pollIntervalSeconds, $failureThreshold) {
    $routerId = (string)$device['router_id'];
    $deviceId = (int)$device['id'];
    $prevStatus = (string)$device['current_status'];
    $prevFailures = (int)$device['consecutive_failures'];
    $lastConnected = ($device['last_connected_at'] !== null && $device['last_connected_at'] !== '') ? (int)$device['last_connected_at'] : null;
    $lastDisconnected = ($device['last_disconnected_at'] !== null && $device['last_disconnected_at'] !== '') ? (int)$device['last_disconnected_at'] : null;
    $observedSince = ($device['observed_state_since'] !== null && $device['observed_state_since'] !== '') ? (int)$device['observed_state_since'] : null;
    $lastObserved = ($device['last_observed_at'] !== null && $device['last_observed_at'] !== '') ? (int)$device['last_observed_at'] : null;
    $lastDowntime = ($device['last_downtime_seconds'] !== null && $device['last_downtime_seconds'] !== '') ? (int)$device['last_downtime_seconds'] : null;
    $prevUptime = ($device['previous_uptime_seconds'] !== null && $device['previous_uptime_seconds'] !== '') ? (int)$device['previous_uptime_seconds'] : null;
    $lastRtt = ($device['last_rtt_ms'] !== null && $device['last_rtt_ms'] !== '') ? (float)$device['last_rtt_ms'] : null;

    $gapThreshold = ngwUbntGapThresholdSeconds($pollIntervalSeconds);
    $hadGap = false;
    if ($lastObserved !== null && ($now - $lastObserved) > $gapThreshold) {
        $hadGap = true;
        $gapSeconds = max(0, $now - $lastObserved);
        $gapLabel = ngwUbntFormatDuration($gapSeconds);
        ngwUbntInsertEvent(
            $pdo,
            $routerId,
            $deviceId,
            'unmonitored_gap',
            $now,
            null,
            $gapSeconds,
            'Page closed / monitoring paused for ' . $gapLabel . ' (not counted as offline duration)'
        );
        // Reset active observation anchor & stale failure counter after an unmonitored gap.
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
            ngwUbntInsertEvent($pdo, $routerId, $deviceId, 'online', $now, $newRtt, $verifiedDowntime, $note);
            $observedSince = $now;
        } elseif ($prevStatus === 'unknown' || $prevStatus === 'disabled') {
            ngwUbntInsertEvent($pdo, $routerId, $deviceId, 'online', $now, $newRtt, null, 'Initial ping succeeded');
            $observedSince = $now;
        } elseif ($observedSince === null) {
            $observedSince = $now;
        }

        $newStatus = 'online';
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
                ngwUbntInsertEvent(
                    $pdo,
                    $routerId,
                    $deviceId,
                    'offline',
                    $now,
                    null,
                    $verifiedUptime,
                    'Confirmed offline after ' . $failureThreshold . ' consecutive failed pings' . $statusReason
                );
            } elseif ($observedSince === null) {
                $observedSince = $now;
            }
            $newStatus = 'offline';
        } else {
            // 1st or 2nd consecutive failure: keep current online/unknown state until threshold is reached.
            if ($prevStatus === 'disabled') {
                $newStatus = 'unknown';
            }
            if ($observedSince === null) {
                $observedSince = $now;
            }
        }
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
            last_downtime_seconds = :last_downtime,
            previous_uptime_seconds = :prev_uptime,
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
        ':last_downtime' => $lastDowntime,
        ':prev_uptime' => $prevUptime,
        ':updated_at' => $now,
        ':id' => $deviceId,
        ':router_id' => $routerId,
    ));

    $updated = ngwUbntGetDeviceById($pdo, $routerId, $deviceId);
    return $updated ? ngwUbntEnrichDeviceRow($updated, $pollIntervalSeconds, $failureThreshold, $now) : null;
}
