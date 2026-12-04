<?php
/*
 *  NextGan WiFi Solution — Persistent PPPoE User & Recharge History Engine
 *  Stores per-router chronological PPPoE lifecycle logs (Created, Recharged,
 *  Updated, Enabled, Disabled, Activated, Expired, Deleted) using atomic
 *  flock-protected JSON files so history persists permanently even after a
 *  PPPoE user is deleted from MikroTik.
 */

if (!defined('NGW_PPPOE_HISTORY')) {
    define('NGW_PPPOE_HISTORY', true);
}

/**
 * Resolve the currently authenticated actor username and role.
 */
function ngwPppoeCurrentActor() {
    $username = 'system';
    $role = 'system';

    if (isset($_SESSION['mikhmon']) && trim((string)$_SESSION['mikhmon']) !== '') {
        $username = trim((string)$_SESSION['mikhmon']);
        if (function_exists('isMikhmonAdminStore') && isMikhmonAdminStore()) {
            $role = 'super_admin';
        } elseif (function_exists('isMikhmonSubAdmin') && isMikhmonSubAdmin()) {
            $role = 'admin';
        } elseif (isset($_SESSION['mikhmon_role']) && $_SESSION['mikhmon_role'] === 'reseller') {
            $role = 'reseller';
        } else {
            $role = 'admin';
        }
    } elseif (isset($_SESSION['mikhmon_reseller_user']) && trim((string)$_SESSION['mikhmon_reseller_user']) !== '') {
        $username = trim((string)$_SESSION['mikhmon_reseller_user']);
        $role = 'reseller';
    }

    return array(
        'username' => $username,
        'role'     => $role,
    );
}

/**
 * Resolve secure storage directory and file path for a router session's PPPoE history.
 */
function ngwPppoeHistoryDir() {
    $dir = dirname(__DIR__) . '/data/pppoe_history';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $ht = $dir . '/.htaccess';
    if (!file_exists($ht)) {
        @file_put_contents($ht, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n", LOCK_EX);
    }
    $idx = $dir . '/index.php';
    if (!file_exists($idx)) {
        @file_put_contents($idx, "<?php http_response_code(404); exit;\n", LOCK_EX);
    }
    return $dir;
}

function ngwPppoeHistoryFilePath($session) {
    $safe = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', trim((string)$session));
    if ($safe === '' || $safe === '.' || $safe === '..') {
        $safe = 'default';
    }
    return ngwPppoeHistoryDir() . '/' . $safe . '.json';
}

/**
 * Estimate days from a validity token like "30d", "15d", "1m", "2w".
 */
function ngwPppoeValidityToDays($validity) {
    $v = strtolower(trim((string)$validity));
    if ($v === '') return 0;
    if (preg_match('/^(\d+)d$/', $v, $m)) return (int)$m[1];
    if (preg_match('/^(\d+)w$/', $v, $m)) return (int)$m[1] * 7;
    if (preg_match('/^(\d+)m$/', $v, $m)) return (int)$m[1] * 30;
    if (preg_match('/^\d+$/', $v)) return (int)$v;
    return 0;
}

/**
 * Seed realistic demo history for Virtual Test Lab ('Local') when empty.
 */
function ngwSeedVirtualPppoeHistory($session) {
    $now = time();
    $events = array(
        array(
            'id'            => 'ph_demo_01',
            'ts'            => $now - (45 * 86400),
            'time_iso'      => date('Y-m-d H:i:s', $now - (45 * 86400)),
            'router'        => $session,
            'action'        => 'created',
            'username'      => 'rahim_net',
            'customer_name' => 'Rahim Uddin',
            'phone'         => '01711-223344',
            'area'          => 'Block-A North',
            'profile'       => '10Mbps-Home-800Tk',
            'recharge_mode' => '',
            'recharge_days' => 0,
            'validity'      => '30d',
            'prev_expiry'   => '',
            'new_expiry'    => 'Pending (30d)',
            'actor'         => 'admin',
            'actor_role'    => 'super_admin',
            'note'          => 'New PPPoE connection created (Pending first login)',
        ),
        array(
            'id'            => 'ph_demo_02',
            'ts'            => $now - (45 * 86400) + 1800,
            'time_iso'      => date('Y-m-d H:i:s', $now - (45 * 86400) + 1800),
            'router'        => $session,
            'action'        => 'activated',
            'username'      => 'rahim_net',
            'customer_name' => 'Rahim Uddin',
            'phone'         => '01711-223344',
            'area'          => 'Block-A North',
            'profile'       => '10Mbps-Home-800Tk',
            'recharge_mode' => '',
            'recharge_days' => 0,
            'validity'      => '30d',
            'prev_expiry'   => 'Pending (30d)',
            'new_expiry'    => date('Y-m-d H:i:s', $now - (15 * 86400)),
            'actor'         => 'system',
            'actor_role'    => 'system',
            'note'          => 'First login activated (30d cycle started & MAC locked)',
        ),
        array(
            'id'            => 'ph_demo_03',
            'ts'            => $now - (12 * 86400),
            'time_iso'      => date('Y-m-d H:i:s', $now - (12 * 86400)),
            'router'        => $session,
            'action'        => 'recharged',
            'username'      => 'rahim_net',
            'customer_name' => 'Rahim Uddin',
            'phone'         => '01711-223344',
            'area'          => 'Block-A North',
            'profile'       => '10Mbps-Home-800Tk',
            'recharge_mode' => 'manual_days',
            'recharge_days' => 30,
            'validity'      => '30d',
            'prev_expiry'   => date('Y-m-d H:i:s', $now - (15 * 86400)),
            'new_expiry'    => date('Y-m-d H:i:s', $now + (18 * 86400)),
            'actor'         => 'admin',
            'actor_role'    => 'super_admin',
            'note'          => 'Manual recharge: +30 days',
        ),
        array(
            'id'            => 'ph_demo_04',
            'ts'            => $now - (35 * 86400),
            'time_iso'      => date('Y-m-d H:i:s', $now - (35 * 86400)),
            'router'        => $session,
            'action'        => 'created',
            'username'      => 'karim_office',
            'customer_name' => 'Karim Enterprise',
            'phone'         => '01812-334455',
            'area'          => 'Central Market',
            'profile'       => '20Mbps-Pro-1200Tk',
            'recharge_mode' => '',
            'recharge_days' => 0,
            'validity'      => '30d',
            'prev_expiry'   => '',
            'new_expiry'    => 'Pending (30d)',
            'actor'         => 'admin',
            'actor_role'    => 'super_admin',
            'note'          => 'Corporate PPPoE user created',
        ),
        array(
            'id'            => 'ph_demo_05',
            'ts'            => $now - (6 * 86400),
            'time_iso'      => date('Y-m-d H:i:s', $now - (6 * 86400)),
            'router'        => $session,
            'action'        => 'recharged',
            'username'      => 'karim_office',
            'customer_name' => 'Karim Enterprise',
            'phone'         => '01812-334455',
            'area'          => 'Central Market',
            'profile'       => '20Mbps-Pro-1200Tk',
            'recharge_mode' => 'full_cycle',
            'recharge_days' => 30,
            'validity'      => '30d',
            'prev_expiry'   => date('Y-m-d H:i:s', $now - (5 * 86400)),
            'new_expiry'    => date('Y-m-d H:i:s', $now + (24 * 86400)),
            'actor'         => 'admin',
            'actor_role'    => 'super_admin',
            'note'          => 'Full cycle recharge (30d)',
        ),
        array(
            'id'            => 'ph_demo_06',
            'ts'            => $now - (28 * 86400),
            'time_iso'      => date('Y-m-d H:i:s', $now - (28 * 86400)),
            'router'        => $session,
            'action'        => 'created',
            'username'      => 'sumon_old',
            'customer_name' => 'Sumon Mia (Closed)',
            'phone'         => '01915-778899',
            'area'          => 'Block-B South',
            'profile'       => '5Mbps-Home-500Tk',
            'recharge_mode' => '',
            'recharge_days' => 0,
            'validity'      => '30d',
            'prev_expiry'   => '',
            'new_expiry'    => 'Pending (30d)',
            'actor'         => 'admin',
            'actor_role'    => 'super_admin',
            'note'          => 'New PPPoE user created',
        ),
        array(
            'id'            => 'ph_demo_07',
            'ts'            => $now - (18 * 86400),
            'time_iso'      => date('Y-m-d H:i:s', $now - (18 * 86400)),
            'router'        => $session,
            'action'        => 'recharged',
            'username'      => 'sumon_old',
            'customer_name' => 'Sumon Mia (Closed)',
            'phone'         => '01915-778899',
            'area'          => 'Block-B South',
            'profile'       => '5Mbps-Home-500Tk',
            'recharge_mode' => 'manual_days',
            'recharge_days' => 15,
            'validity'      => '15d',
            'prev_expiry'   => date('Y-m-d H:i:s', $now - (19 * 86400)),
            'new_expiry'    => date('Y-m-d H:i:s', $now - (3 * 86400)),
            'actor'         => 'admin',
            'actor_role'    => 'super_admin',
            'note'          => 'Manual recharge: +15 days',
        ),
        array(
            'id'            => 'ph_demo_08',
            'ts'            => $now - (2 * 86400),
            'time_iso'      => date('Y-m-d H:i:s', $now - (2 * 86400)),
            'router'        => $session,
            'action'        => 'deleted',
            'username'      => 'sumon_old',
            'customer_name' => 'Sumon Mia (Closed)',
            'phone'         => '01915-778899',
            'area'          => 'Block-B South',
            'profile'       => '5Mbps-Home-500Tk',
            'recharge_mode' => '',
            'recharge_days' => 0,
            'validity'      => '15d',
            'prev_expiry'   => date('Y-m-d H:i:s', $now - (3 * 86400)),
            'new_expiry'    => '',
            'actor'         => 'admin',
            'actor_role'    => 'super_admin',
            'note'          => 'User permanently removed from router (history archived)',
        ),
        array(
            'id'            => 'ph_demo_09',
            'ts'            => $now - (1 * 86400),
            'time_iso'      => date('Y-m-d H:i:s', $now - (1 * 86400)),
            'router'        => $session,
            'action'        => 'disabled',
            'username'      => 'salma_home',
            'customer_name' => 'Salma Begum',
            'phone'         => '01755-667788',
            'area'          => 'Block-A North',
            'profile'       => '5Mbps-Home-500Tk',
            'recharge_mode' => '',
            'recharge_days' => 0,
            'validity'      => '30d',
            'prev_expiry'   => date('Y-m-d H:i:s', $now + (5 * 86400)),
            'new_expiry'    => date('Y-m-d H:i:s', $now + (5 * 86400)),
            'actor'         => 'admin',
            'actor_role'    => 'super_admin',
            'note'          => 'Account temporarily disabled',
        ),
    );
    return $events;
}

/**
 * Append a PPPoE history event atomically with flock protection (zero overwrite risk).
 */
function ngwRecordPppoeHistory($session, $eventData) {
    $session = trim((string)$session);
    if ($session === '' && isset($_GET['session'])) {
        $session = trim((string)$_GET['session']);
    }
    if ($session === '') {
        return false;
    }

    $file = ngwPppoeHistoryFilePath($session);
    $lockFile = $file . '.lock';
    $lockFp = @fopen($lockFile, 'c+');
    if ($lockFp) {
        @flock($lockFp, LOCK_EX);
    }

    $events = array();
    if (file_exists($file)) {
        $raw = @file_get_contents($file);
        $decoded = @json_decode($raw, true);
        if (is_array($decoded)) {
            $events = $decoded;
        }
    } elseif ($session === 'Local') {
        $events = ngwSeedVirtualPppoeHistory($session);
    }

    $actorInfo = ngwPppoeCurrentActor();
    $ts = isset($eventData['ts']) && (int)$eventData['ts'] > 0 ? (int)$eventData['ts'] : time();
    $action = isset($eventData['action']) ? strtolower(trim((string)$eventData['action'])) : 'updated';
    $allowedActions = array('created', 'recharged', 'updated', 'enabled', 'disabled', 'activated', 'expired', 'deleted');
    if (!in_array($action, $allowedActions, true)) {
        $action = 'updated';
    }

    $validity = isset($eventData['validity']) ? trim((string)$eventData['validity']) : '';
    $rcDays = isset($eventData['recharge_days']) ? (int)$eventData['recharge_days'] : 0;
    if ($action === 'recharged' && $rcDays <= 0 && $validity !== '') {
        $rcDays = ngwPppoeValidityToDays($validity);
    }

    $record = array(
        'id'            => 'ph_' . $ts . '_' . substr(md5(uniqid('', true)), 0, 8),
        'ts'            => $ts,
        'time_iso'      => date('Y-m-d H:i:s', $ts),
        'router'        => $session,
        'action'        => $action,
        'username'      => isset($eventData['username']) ? trim((string)$eventData['username']) : '',
        'customer_name' => isset($eventData['customer_name']) ? trim((string)$eventData['customer_name']) : '',
        'phone'         => isset($eventData['phone']) ? trim((string)$eventData['phone']) : '',
        'area'          => isset($eventData['area']) ? trim((string)$eventData['area']) : '',
        'profile'       => isset($eventData['profile']) ? trim((string)$eventData['profile']) : '',
        'recharge_mode' => isset($eventData['recharge_mode']) ? trim((string)$eventData['recharge_mode']) : '',
        'recharge_days' => $rcDays,
        'validity'      => $validity,
        'prev_expiry'   => isset($eventData['prev_expiry']) ? trim((string)$eventData['prev_expiry']) : '',
        'new_expiry'    => isset($eventData['new_expiry']) ? trim((string)$eventData['new_expiry']) : '',
        'actor'         => isset($eventData['actor']) && trim((string)$eventData['actor']) !== '' ? trim((string)$eventData['actor']) : $actorInfo['username'],
        'actor_role'    => isset($eventData['actor_role']) && trim((string)$eventData['actor_role']) !== '' ? trim((string)$eventData['actor_role']) : $actorInfo['role'],
        'note'          => isset($eventData['note']) ? trim((string)$eventData['note']) : '',
    );

    $events[] = $record;

    // Keep bounded at most 5000 most recent entries per router to avoid memory bloat
    $maxEvents = 5000;
    if (count($events) > $maxEvents) {
        $events = array_slice($events, -$maxEvents);
    }

    $json = json_encode(array_values($events), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $ok = false;
    if ($json !== false) {
        $tmpFile = $file . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
        if (@file_put_contents($tmpFile, $json, LOCK_EX) !== false) {
            if (@rename($tmpFile, $file)) {
                $ok = true;
            } else {
                @unlink($tmpFile);
                $ok = (@file_put_contents($file, $json, LOCK_EX) !== false);
            }
        } else {
            $ok = (@file_put_contents($file, $json, LOCK_EX) !== false);
        }
    }

    if ($lockFp) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }

    return $ok;
}

/**
 * Load all PPPoE history events for a router session (sorted newest first).
 */
function ngwLoadPppoeHistory($session, $seedVirtualDemo = true) {
    $session = trim((string)$session);
    if ($session === '') {
        return array();
    }

    $file = ngwPppoeHistoryFilePath($session);
    if (!file_exists($file)) {
        if ($seedVirtualDemo && $session === 'Local') {
            $seeded = ngwSeedVirtualPppoeHistory($session);
            $json = json_encode($seeded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($json !== false) {
                @file_put_contents($file, $json, LOCK_EX);
            }
            $events = $seeded;
        } else {
            return array();
        }
    } else {
        $raw = @file_get_contents($file);
        $events = @json_decode($raw, true);
        if (!is_array($events)) {
            $events = array();
        }
    }

    usort($events, function ($a, $b) {
        $ta = isset($a['ts']) ? (int)$a['ts'] : 0;
        $tb = isset($b['ts']) ? (int)$b['ts'] : 0;
        if ($ta === $tb) {
            return strcmp((string)(isset($b['id']) ? $b['id'] : ''), (string)(isset($a['id']) ? $a['id'] : ''));
        }
        return ($tb > $ta) ? 1 : -1;
    });

    return $events;
}

/**
 * Build per-user aggregated timeline & metadata from history events.
 */
function ngwBuildPppoeUserHistoryMap($events, $liveSecretNames = array()) {
    $users = array();
    // Iterate oldest to newest so latest metadata overrides cleanly
    $chronological = array_reverse($events);
    foreach ($chronological as $ev) {
        $u = isset($ev['username']) ? trim((string)$ev['username']) : '';
        if ($u === '') continue;
        $key = strtolower($u);
        if (!isset($users[$key])) {
            $users[$key] = array(
                'username'             => $u,
                'customer_name'        => $u,
                'phone'                => '',
                'area'                 => '',
                'profile'              => '',
                'created_at'           => '',
                'created_by'           => '',
                'recharge_count'       => 0,
                'total_recharged_days' => 0,
                'last_recharge_at'     => '',
                'last_recharge_days'   => 0,
                'last_expiry'          => '',
                'is_deleted'           => false,
                'deleted_at'           => '',
                'last_activity_at'     => '',
                'last_action'          => '',
                'events'               => array(),
            );
        }
        $row =& $users[$key];
        if (!empty($ev['customer_name'])) $row['customer_name'] = $ev['customer_name'];
        if (!empty($ev['phone']))         $row['phone'] = $ev['phone'];
        if (!empty($ev['area']))          $row['area'] = $ev['area'];
        if (!empty($ev['profile']))       $row['profile'] = $ev['profile'];
        if (!empty($ev['new_expiry']))    $row['last_expiry'] = $ev['new_expiry'];

        $act = isset($ev['action']) ? $ev['action'] : '';
        $tIso = isset($ev['time_iso']) ? $ev['time_iso'] : '';
        if ($act === 'created' && $row['created_at'] === '') {
            $row['created_at'] = $tIso;
            $row['created_by'] = isset($ev['actor']) ? $ev['actor'] : '';
        }
        if ($act === 'recharged') {
            $row['recharge_count']++;
            $d = isset($ev['recharge_days']) ? (int)$ev['recharge_days'] : 0;
            $row['total_recharged_days'] += $d;
            $row['last_recharge_at'] = $tIso;
            $row['last_recharge_days'] = $d;
        }
        if ($act === 'deleted') {
            $row['is_deleted'] = true;
            $row['deleted_at'] = $tIso;
        } elseif ($act === 'created') {
            $row['is_deleted'] = false;
            $row['deleted_at'] = '';
        }
        $row['last_activity_at'] = $tIso;
        $row['last_action'] = $act;
        $row['events'][] = $ev;
        unset($row);
    }

    // Cross-check with live secrets if provided
    if (!empty($liveSecretNames)) {
        $liveLower = array();
        foreach ($liveSecretNames as $ln) {
            $liveLower[strtolower((string)$ln)] = true;
        }
        foreach ($users as $k => &$uRow) {
            if (isset($liveLower[$k])) {
                $uRow['is_deleted'] = false;
            }
            // Reverse events to newest first for modal display
            $uRow['events'] = array_reverse($uRow['events']);
        }
        unset($uRow);
    } else {
        foreach ($users as &$uRow) {
            $uRow['events'] = array_reverse($uRow['events']);
        }
        unset($uRow);
    }

    return $users;
}
