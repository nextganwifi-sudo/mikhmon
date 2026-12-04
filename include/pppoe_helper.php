<?php
/*
 *  NextGan WiFi Solution — PPPoE Integration & RouterOS v6/v7 Lifecycle Engine
 *  Handles secret management, profile validity & MAC lock, first-login activation,
 *  active sessions, automated expiration (disable/remove), and dashboard stats.
 */

if (!defined('NGW_PPPOE_HELPER')) {
    define('NGW_PPPOE_HELPER', true);
}

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/reseller_acl.php';
require_once __DIR__ . '/pppoe_history.php';

/**
 * Normalize validity string into clean token (e.g. "30" -> "30d", "1m" -> "1m", "none" -> "").
 */
function ngwNormalizePppoeValidity($validity) {
    $val = strtolower(trim((string)$validity));
    if ($val === '' || $val === 'unlimited' || $val === 'none' || $val === '0') {
        return '';
    }
    if ($val === '1m' || $val === 'month' || $val === 'calendar_month') {
        return '1m';
    }
    if (preg_match('/^\d+$/', $val)) {
        $d = (int)$val;
        return ($d > 0) ? ($d . 'd') : '';
    }
    if (preg_match('/^(\d+)\s*([dhwm])$/i', $val, $m)) {
        $n = (int)$m[1];
        $u = strtolower($m[2]);
        return ($n > 0) ? ($n . $u) : '';
    }
    return $val;
}

/**
 * Format validity token for human-readable display.
 */
function ngwFormatPppoeValidityLabel($validity, $isBn = false) {
    $norm = ngwNormalizePppoeValidity($validity);
    if ($norm === '') {
        return $isBn ? 'আনলিমিটেড' : 'Unlimited';
    }
    if ($norm === '1m') {
        return $isBn ? 'ক্যালেন্ডার মাস (1m)' : 'Calendar Month (1m)';
    }
    if (preg_match('/^(\d+)d$/', $norm, $m)) {
        $d = (int)$m[1];
        return $isBn ? ($d . ' দিন (' . $norm . ')') : ($d . ($d === 1 ? ' Day' : ' Days') . ' (' . $norm . ')');
    }
    if (preg_match('/^(\d+)h$/', $norm, $m)) {
        $h = (int)$m[1];
        return $isBn ? ($h . ' ঘণ্টা (' . $norm . ')') : ($h . ($h === 1 ? ' Hour' : ' Hours') . ' (' . $norm . ')');
    }
    if (preg_match('/^(\d+)w$/', $norm, $m)) {
        $w = (int)$m[1];
        return $isBn ? ($w . ' সপ্তাহ (' . $norm . ')') : ($w . ($w === 1 ? ' Week' : ' Weeks') . ' (' . $norm . ')');
    }
    return $norm;
}

/**
 * Calculate expiration timestamp based on validity interval.
 * Supports:
 * - '1d', '5d', '10d', '15d', '30d', or bare integer '2', '7', etc. (days)
 * - '12h' (hours), '2w' (weeks)
 * - '1m' / 'calendar_month' => End of current calendar month at 23:59:59 (or next month if <=2d left)
 * - '2m', '3m' => N * 30 days
 */
function ngwCalculatePppoeExpiry($validity, $startTs = null) {
    if ($startTs === null || $startTs <= 0) {
        $startTs = time();
    }
    $val = ngwNormalizePppoeValidity($validity);
    if ($val === '') {
        return null;
    }

    if ($val === '1m') {
        $curDay = (int)date('d', $startTs);
        $daysInMonth = (int)date('t', $startTs);
        if (($daysInMonth - $curDay) <= 2) {
            $expTs = strtotime(date('Y-m-t 23:59:59', strtotime('+1 month', $startTs)));
        } else {
            $expTs = strtotime(date('Y-m-t 23:59:59', $startTs));
        }
        return array(
            'timestamp' => $expTs,
            'iso'       => date('Y-m-d H:i:s', $expTs),
            'validity'  => '1m',
            'type'      => 'calendar_month',
        );
    }

    $days = 0;
    $hours = 0;
    if (preg_match('/^(\d+)d$/i', $val, $m)) {
        $days = (int)$m[1];
    } elseif (preg_match('/^(\d+)h$/i', $val, $m)) {
        $hours = (int)$m[1];
    } elseif (preg_match('/^(\d+)w$/i', $val, $m)) {
        $days = (int)$m[1] * 7;
    } elseif (preg_match('/^(\d+)m$/i', $val, $m)) {
        $days = (int)$m[1] * 30;
    } else {
        $days = 30;
    }

    $addSec = ($days * 86400) + ($hours * 3600);
    if ($addSec <= 0) {
        return null;
    }
    $expTs = $startTs + $addSec;

    return array(
        'timestamp' => $expTs,
        'iso'       => date('Y-m-d H:i:s', $expTs),
        'validity'  => $val,
        'type'      => 'fixed_duration',
    );
}

function ngwFormatRemainingTime($expTs, $isBn = false) {
    if (!$expTs || $expTs <= 0) return '-';
    $diff = $expTs - time();
    if ($diff <= 0) return $isBn ? 'মেয়াদোত্তীর্ণ' : 'Expired';
    if ($diff < 3600) {
        $mins = max(1, (int)floor($diff / 60));
        return $isBn ? ($mins . ' মিনিট বাকি') : ($mins . 'm remaining');
    }
    if ($diff < 86400) {
        $hrs = (int)floor($diff / 3600);
        $mins = (int)floor(($diff % 3600) / 60);
        return $isBn ? ($hrs . ' ঘণ্টা ' . $mins . ' মিনিট বাকি') : ($hrs . 'h ' . $mins . 'm remaining');
    }
    $days = (int)floor($diff / 86400);
    $hrs = (int)floor(($diff % 86400) / 3600);
    return $isBn ? ($days . ' দিন ' . $hrs . ' ঘণ্টা বাকি') : ($days . 'd ' . $hrs . 'h remaining');
}

/**
 * Parse NextGan metadata stored on /ppp/profile comment.
 * Format: ngwprof|mode:<0|disable|remove>|val:<30d>|mac:<0|1>|note:<...>
 */
function ngwParsePppoeProfileComment($comment) {
    $raw = trim((string)$comment);
    $res = array(
        'has_config' => false,
        'exp_mode'   => '0',
        'validity'   => '',
        'mac_lock'   => false,
        'note'       => '',
        'raw'        => $raw,
    );
    if ($raw === '') {
        return $res;
    }

    if (stripos($raw, 'ngwprof') === 0 || preg_match('/\b(mode|val|mac):/i', $raw)) {
        $res['has_config'] = true;
        if (preg_match('/(?:^|\|)mode:(0|disable|remove)\b/i', $raw, $m)) {
            $res['exp_mode'] = strtolower($m[1]);
        }
        if (preg_match('/(?:^|\|)val:([a-z0-9_]*)/i', $raw, $m)) {
            $res['validity'] = ngwNormalizePppoeValidity($m[1]);
        }
        if (preg_match('/(?:^|\|)mac:(0|1|true|false|yes|no)\b/i', $raw, $m)) {
            $mv = strtolower($m[1]);
            $res['mac_lock'] = ($mv === '1' || $mv === 'true' || $mv === 'yes');
        }
        if (preg_match('/(?:^|\|)note:([^|]+)/i', $raw, $m)) {
            $res['note'] = trim($m[1]);
        }
        if ($res['exp_mode'] === '0' && $res['validity'] !== '') {
            $res['exp_mode'] = 'disable';
        }
    } else {
        $res['note'] = $raw;
    }

    return $res;
}

/**
 * Build comment metadata string for /ppp/profile.
 */
function ngwBuildPppoeProfileComment($expMode, $validity, $macLock, $note = '') {
    $mode = in_array($expMode, array('0', 'disable', 'remove'), true) ? $expMode : '0';
    $val = ngwNormalizePppoeValidity($validity);
    $mac = !empty($macLock) ? '1' : '0';
    $cleanNote = substr(preg_replace('/[|\r\n]/', ' ', trim((string)$note)), 0, 80);

    if ($mode === '0' || $val === '') {
        $mode = '0';
        if ($val === '' && $mac === '0' && $cleanNote === '') {
            return '';
        }
    }

    $parts = array(
        'ngwprof',
        'mode:' . $mode,
        'val:' . $val,
        'mac:' . $mac,
    );
    if ($cleanNote !== '') {
        $parts[] = 'note:' . $cleanNote;
    }
    return implode('|', $parts);
}

/**
 * Build universal RouterOS v6/v7 on-up script for /ppp/profile.
 * Locks caller-id MAC automatically when enabled and marks activation cleanly.
 */
function ngwBuildPppoeProfileOnUpScript($expMode, $validity, $macLock) {
    $hasMacLock = !empty($macLock);
    $mode = in_array($expMode, array('0', 'disable', 'remove'), true) ? $expMode : '0';
    $val = ngwNormalizePppoeValidity($validity);

    if (!$hasMacLock && ($mode === '0' || $val === '')) {
        return '';
    }

    $lines = array(
        ':local ngwU $user;',
        ':local ngwM $"caller-id";',
        ':local ngwS [/ppp secret find name=$ngwU];',
        ':if ([:len $ngwS] > 0) do={',
    );
    if ($hasMacLock) {
        $lines[] = '  :local ngwCurM [/ppp secret get $ngwS caller-id];';
        $lines[] = '  :if ([:len $ngwCurM] = 0 && [:len $ngwM] > 0) do={ /ppp secret set $ngwS caller-id=$ngwM; };';
    }
    $lines[] = '};';
    return implode("\r\n", $lines);
}

/**
 * Index /ppp/profile/print results by profile name with parsed metadata.
 */
function ngwMapProfilesByName($profiles) {
    $map = array();
    if (!is_array($profiles)) {
        return $map;
    }
    foreach ($profiles as $pr) {
        if (!is_array($pr) || empty($pr['name'])) continue;
        $pName = (string)$pr['name'];
        $meta = ngwParsePppoeProfileComment(isset($pr['comment']) ? $pr['comment'] : '');
        $meta['rate_limit'] = isset($pr['rate-limit']) ? (string)$pr['rate-limit'] : '';
        $meta['local_address'] = isset($pr['local-address']) ? (string)$pr['local-address'] : '';
        $meta['remote_address'] = isset($pr['remote-address']) ? (string)$pr['remote-address'] : '';
        $meta['only_one'] = isset($pr['only-one']) ? (string)$pr['only-one'] : '';
        $map[$pName] = $meta;
    }
    return $map;
}

/**
 * Build standard comment string storing expiration/pending state, customer name, phone, area, actor, and note.
 * Options array keys:
 *  - exp_ts: int explicit expiry unix timestamp (overrides validity math)
 *  - validity: string (e.g. '30d', '1m')
 *  - pending: bool (if true, writes pending:1 + val:<validity> and NO exp: timestamp)
 *  - unlimited: bool (if true, omits exp: and pending:1)
 *  - customer_name / cust, phone / mobile, area, actor / by, note
 */
function ngwBuildPppoeComment($arg1, $arg2 = '', $arg3 = '', $arg4 = '', $customerName = '', $phone = '', $area = '') {
    $validity = '';
    $actor = '';
    $existingNote = '';
    $pending = false;
    $unlimited = false;
    $explicitExpTs = 0;

    if (is_array($arg1)) {
        $validity = isset($arg1['validity']) ? (string)$arg1['validity'] : '';
        $actor = isset($arg1['actor']) ? (string)$arg1['actor'] : (isset($arg1['by']) ? (string)$arg1['by'] : (string)$arg3);
        $existingNote = isset($arg1['note']) ? (string)$arg1['note'] : (string)$arg4;
        $pending = !empty($arg1['pending']);
        $unlimited = !empty($arg1['unlimited']);
        $explicitExpTs = isset($arg1['exp_ts']) ? (int)$arg1['exp_ts'] : 0;
        if (isset($arg1['customer_name'])) $customerName = (string)$arg1['customer_name'];
        if (isset($arg1['cust'])) $customerName = (string)$arg1['cust'];
        if (isset($arg1['phone'])) $phone = (string)$arg1['phone'];
        if (isset($arg1['mobile'])) $phone = (string)$arg1['mobile'];
        if (isset($arg1['area'])) $area = (string)$arg1['area'];
    } elseif (is_numeric($arg1)) {
        if ((int)$arg1 > 1000000000) {
            $explicitExpTs = (int)$arg1;
        }
        $validity = (string)$arg2;
        $actor = (string)$arg3;
        $existingNote = (string)$arg4;
    } else {
        $validity = (string)$arg1;
        $actor = (string)$arg2;
        $existingNote = (string)$arg3;
    }

    $normVal = ngwNormalizePppoeValidity($validity);
    $parts = array();

    if ($unlimited) {
        // Explicit unlimited/no-expiry state
    } elseif ($pending) {
        $parts[] = 'pending:1';
        if ($normVal !== '') {
            $parts[] = 'val:' . $normVal;
        }
    } elseif ($explicitExpTs > 0) {
        $parts[] = 'exp:' . date('Y-m-d H:i:s', $explicitExpTs);
        if ($normVal !== '') {
            $parts[] = 'val:' . $normVal;
        }
    } elseif ($normVal !== '') {
        $expData = ngwCalculatePppoeExpiry($normVal);
        if ($expData !== null) {
            $parts[] = 'exp:' . $expData['iso'];
            $parts[] = 'val:' . $expData['validity'];
        }
    }

    if ($customerName !== '') {
        $cleanCust = substr(trim(preg_replace('/\s*\(EXPIRED\)\s*/i', ' ', preg_replace('/[|\r\n]/', ' ', trim($customerName)))), 0, 50);
        if ($cleanCust !== '') $parts[] = 'cust:' . $cleanCust;
    }
    if ($phone !== '') {
        $cleanPhone = substr(trim(preg_replace('/\s*\(EXPIRED\)\s*/i', ' ', preg_replace('/[|\r\n]/', ' ', trim($phone)))), 0, 25);
        if ($cleanPhone !== '') $parts[] = 'phone:' . $cleanPhone;
    }
    if ($area !== '') {
        $cleanArea = substr(trim(preg_replace('/\s*\(EXPIRED\)\s*/i', ' ', preg_replace('/[|\r\n]/', ' ', trim($area)))), 0, 40);
        if ($cleanArea !== '') $parts[] = 'area:' . $cleanArea;
    }
    if ($actor !== '') {
        $cleanActor = substr(trim(preg_replace('/\s*\(EXPIRED\)\s*/i', ' ', preg_replace('/[|\r\n]/', ' ', trim($actor)))), 0, 32);
        if ($cleanActor !== '') $parts[] = 'by:' . $cleanActor;
    }
    if ($existingNote !== '') {
        $cleanNote = substr(trim(preg_replace('/\s*\(EXPIRED\)\s*/i', ' ', preg_replace('/[|\r\n]/', ' ', trim($existingNote)))), 0, 60);
        if ($cleanNote !== '') $parts[] = 'note:' . $cleanNote;
    }
    return implode(' | ', $parts);
}

/**
 * Parse expiration date, pending activation flag, customer name, phone, area, and status from PPPoE secret comment.
 */
function ngwParsePppoeComment($comment) {
    $c = trim((string)$comment);
    $res = array(
        'has_expiry'       => false,
        'is_expired'       => false,
        'is_pending'       => false,
        'expiry'           => 0,
        'expiry_iso'       => '',
        'expiry_timestamp' => 0,
        'validity'         => '',
        'created_by'       => '',
        'customer_name'    => '',
        'phone'            => '',
        'area'             => '',
        'note'             => '',
        'raw'              => $c,
    );
    if ($c === '') {
        return $res;
    }

    $hasExpiredTag = (stripos($c, '(EXPIRED)') !== false);
    if ($hasExpiredTag) {
        $res['is_expired'] = true;
    }
    $cFields = trim(preg_replace('/\s*\(EXPIRED\)\s*/i', ' ', $c));

    if (preg_match('/(?:^|\||\s)pending:1\b/i', $cFields)) {
        $res['is_pending'] = true;
    }

    // Standard tag: exp:YYYY-MM-DD HH:MM:SS
    if (preg_match('/exp:(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})/i', $cFields, $m)) {
        $ts = strtotime(str_replace('T', ' ', $m[1]));
        if ($ts !== false) {
            $res['has_expiry'] = true;
            $res['is_pending'] = false;
            $res['expiry_timestamp'] = $ts;
            $res['expiry'] = $ts;
            $res['expiry_iso'] = date('Y-m-d H:i:s', $ts);
            $res['is_expired'] = ($ts <= time());
        }
    } elseif (preg_match('/([a-z]{3}\/\d{1,2}\/\d{4}\s+\d{2}:\d{2}:\d{2})/i', $cFields, $m)) {
        $ts = strtotime($m[1]);
        if ($ts !== false) {
            $res['has_expiry'] = true;
            $res['is_pending'] = false;
            $res['expiry_timestamp'] = $ts;
            $res['expiry'] = $ts;
            $res['expiry_iso'] = date('Y-m-d H:i:s', $ts);
            $res['is_expired'] = ($ts <= time());
        }
    } elseif (preg_match('/(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})/', $cFields, $m)) {
        $ts = strtotime($m[1]);
        if ($ts !== false) {
            $res['has_expiry'] = true;
            $res['is_pending'] = false;
            $res['expiry_timestamp'] = $ts;
            $res['expiry'] = $ts;
            $res['expiry_iso'] = date('Y-m-d H:i:s', $ts);
            $res['is_expired'] = ($ts <= time());
        }
    }

    if (preg_match('/val:([a-z0-9_]+)/i', $cFields, $m)) {
        $res['validity'] = ngwNormalizePppoeValidity($m[1]);
    }
    if (preg_match('/cust:([^|]+)/i', $cFields, $m)) {
        $res['customer_name'] = trim($m[1]);
    }
    if (preg_match('/phone:([^|]+)/i', $cFields, $m)) {
        $res['phone'] = trim($m[1]);
    }
    if (preg_match('/area:([^|]+)/i', $cFields, $m)) {
        $res['area'] = trim($m[1]);
    }
    if (preg_match('/by:([^|]+)/i', $cFields, $m)) {
        $res['created_by'] = trim($m[1]);
    }
    if (preg_match('/note:([^|]+)/i', $cFields, $m)) {
        $res['note'] = trim($m[1]);
    }

    return $res;
}

/**
 * Load list of PPPoE areas for a given router session (or default global)
 */
function ngwGetPppoeAreas($session = 'all') {
    $filePath = __DIR__ . '/pppoe_areas.json';
    if (!file_exists($filePath)) {
        $defaults = array(
            'default' => array('Zone-A', 'Zone-B', 'Central', 'North', 'South')
        );
        @file_put_contents($filePath, json_encode($defaults, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $defaults['default'];
    }
    $raw = @file_get_contents($filePath);
    $data = @json_decode($raw, true);
    if (!is_array($data)) {
        $data = array('default' => array('Zone-A', 'Zone-B', 'Central', 'North', 'South'));
    }

    $sessKey = !empty($session) ? (string)$session : 'default';
    $areas = array();
    if (isset($data[$sessKey]) && is_array($data[$sessKey])) {
        $areas = array_merge($areas, $data[$sessKey]);
    }
    if (isset($data['default']) && is_array($data['default'])) {
        $areas = array_merge($areas, $data['default']);
    }
    $areas = array_values(array_unique(array_filter(array_map('trim', $areas))));
    sort($areas);
    return $areas;
}

/**
 * Add a new PPPoE area
 */
function ngwAddPppoeArea($session, $areaName) {
    $areaName = trim((string)$areaName);
    if ($areaName === '') return false;
    $filePath = __DIR__ . '/pppoe_areas.json';
    $data = array();
    if (file_exists($filePath)) {
        $raw = @file_get_contents($filePath);
        $data = @json_decode($raw, true);
    }
    if (!is_array($data)) $data = array();
    $sessKey = !empty($session) ? (string)$session : 'default';
    if (!isset($data[$sessKey]) || !is_array($data[$sessKey])) {
        $data[$sessKey] = array();
    }
    if (!in_array($areaName, $data[$sessKey], true)) {
        $data[$sessKey][] = $areaName;
        sort($data[$sessKey]);
        @file_put_contents($filePath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
    return true;
}

/**
 * Delete a PPPoE area
 */
function ngwDeletePppoeArea($session, $areaName) {
    $areaName = trim((string)$areaName);
    if ($areaName === '') return false;
    $filePath = __DIR__ . '/pppoe_areas.json';
    if (!file_exists($filePath)) return false;
    $raw = @file_get_contents($filePath);
    $data = @json_decode($raw, true);
    if (!is_array($data)) return false;

    $sessKey = !empty($session) ? (string)$session : 'default';
    if (isset($data[$sessKey]) && is_array($data[$sessKey])) {
        $data[$sessKey] = array_values(array_filter($data[$sessKey], function($a) use ($areaName) {
            return $a !== $areaName;
        }));
    }
    if (isset($data['default']) && is_array($data['default'])) {
        $data['default'] = array_values(array_filter($data['default'], function($a) use ($areaName) {
            return $a !== $areaName;
        }));
    }
    @file_put_contents($filePath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return true;
}

/**
 * Detect MikroTik RouterOS major version (returns 6 or 7)
 */
function ngwDetectRouterOsMajorVersion($API) {
    if (!is_object($API)) {
        return 7;
    }
    $res = $API->comm('/system/resource/print');
    if (is_array($res) && !empty($res[0]['version'])) {
        $ver = trim((string)$res[0]['version']);
        if (substr($ver, 0, 1) === '6') {
            return 6;
        }
    }
    return 7;
}

/**
 * Deploy or update the NextGan automated PPPoE expiry check script and scheduler on the MikroTik router.
 * Throttled per router (every 6 hours) and only writes to RouterOS flash if missing or changed.
 */
function ngwDeployPppoeMonitorScript($API, $session = '') {
    if (!is_object($API) || empty($API->connected)) {
        return false;
    }
    if ($session === '' && isset($_GET['session'])) {
        $session = trim((string)$_GET['session']);
    }
    $cacheKey = $session !== '' ? preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $session) : 'default';
    $cacheDir = dirname(__DIR__) . '/data';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0750, true);
    }
    $stampFile = $cacheDir . '/pppoe_monitor_sync.json';
    $stamps = array();
    if (file_exists($stampFile)) {
        $decoded = @json_decode(@file_get_contents($stampFile), true);
        if (is_array($decoded)) {
            $stamps = $decoded;
        }
    }
    $nowTs = time();
    if (isset($stamps[$cacheKey]) && ($nowTs - (int)$stamps[$cacheKey]) < 21600) {
        return true;
    }

    $scriptName = 'NGW-PPPoE-Monitor';
    $schedName = 'NGW-PPPoE-Scheduler';

    $scriptSource = ':local nowStamp [/system clock get time];' . "\r\n"
        . ':local nowDate [/system clock get date];' . "\r\n"
        . ':foreach s in=[/ppp secret find where service=pppoe or service=any] do={' . "\r\n"
        . '  :local c [/ppp secret get $s comment];' . "\r\n"
        . '  :if ([:len $c] > 0 and [:find $c "(EXPIRED)"] = nil and [:find $c "exp:"] != nil) do={' . "\r\n"
        . '    :local uName [/ppp secret get $s name];' . "\r\n"
        . '  }' . "\r\n"
        . '};' . "\r\n";

    $existingScript = $API->comm('/system/script/print', array('?name' => $scriptName));
    if (is_array($existingScript) && !empty($existingScript)) {
        $curSrc = isset($existingScript[0]['source']) ? (string)$existingScript[0]['source'] : '';
        if (trim(str_replace("\r", '', $curSrc)) !== trim(str_replace("\r", '', $scriptSource))) {
            $sId = $existingScript[0]['.id'];
            $API->comm('/system/script/set', array(
                '.id' => $sId,
                'source' => $scriptSource,
                'dont-require-permissions' => 'no',
            ));
        }
    } else {
        $API->comm('/system/script/add', array(
            'name' => $scriptName,
            'source' => $scriptSource,
            'policy' => 'read,write,policy,test',
        ));
    }

    $existingSched = $API->comm('/system/scheduler/print', array('?name' => $schedName));
    if (is_array($existingSched) && !empty($existingSched)) {
        $curInt = isset($existingSched[0]['interval']) ? (string)$existingSched[0]['interval'] : '';
        $curEvt = isset($existingSched[0]['on-event']) ? (string)$existingSched[0]['on-event'] : '';
        $curDis = isset($existingSched[0]['disabled']) ? strtolower((string)$existingSched[0]['disabled']) : '';
        if ($curInt !== '00:05:00' || $curEvt !== $scriptName || ($curDis === 'true' || $curDis === 'yes')) {
            $API->comm('/system/scheduler/set', array(
                '.id' => $existingSched[0]['.id'],
                'interval' => '00:05:00',
                'on-event' => $scriptName,
                'disabled' => 'no',
            ));
        }
    } else {
        $API->comm('/system/scheduler/add', array(
            'name' => $schedName,
            'start-time' => 'startup',
            'interval' => '00:05:00',
            'on-event' => $scriptName,
            'policy' => 'read,write,policy,test',
        ));
    }

    $stamps[$cacheKey] = $nowTs;
    @file_put_contents($stampFile, json_encode($stamps, JSON_PRETTY_PRINT), LOCK_EX);

    return true;
}

function ngwEnsurePppoeMonitorInstalled($API, $session = '') {
    if (!is_object($API) || empty($API->connected)) {
        return false;
    }
    return ngwDeployPppoeMonitorScript($API, $session);
}

/**
 * Full PPPoE Lifecycle Synchronization:
 * 1) First-login / Full-Cycle activation: when an active session connects for a user that is pending
 *    activation (or has no expiry yet under a profile with validity), stamps exp: (now + profile validity).
 * 2) MAC Locking: when a user connects under a profile with mac_lock=true and secret caller-id is empty,
 *    captures and binds the caller-id MAC address onto /ppp/secret.
 * 3) Expiration Enforcement: disables (or removes if profile exp_mode=remove) expired secrets and
 *    disconnects live sessions.
 */
function ngwSyncPppoeLifecycle($API, &$prefetchedSecrets = null, &$prefetchedActive = null, &$prefetchedProfiles = null, $session = '') {
    if ($session === '' && isset($_GET['session'])) {
        $session = trim((string)$_GET['session']);
    }
    $summary = array(
        'activated_count'    => 0,
        'mac_locked_count'   => 0,
        'expired_count'      => 0,
        'removed_count'      => 0,
        'disconnected_count' => 0,
    );
    if (!is_object($API) || empty($API->connected)) {
        return $summary;
    }

    if (!is_array($prefetchedProfiles)) {
        $prefetchedProfiles = $API->comm('/ppp/profile/print');
    }
    if (!is_array($prefetchedSecrets)) {
        $prefetchedSecrets = $API->comm('/ppp/secret/print');
    }
    if (!is_array($prefetchedActive)) {
        $prefetchedActive = $API->comm('/ppp/active/print');
    }

    if (!is_array($prefetchedSecrets)) {
        $prefetchedSecrets = array();
        return $summary;
    }
    if (!is_array($prefetchedActive)) {
        $prefetchedActive = array();
    }

    $profilesByName = ngwMapProfilesByName($prefetchedProfiles);
    $activeByName = array();
    foreach ($prefetchedActive as $act) {
        if (!is_array($act) || empty($act['name'])) continue;
        $svc = isset($act['service']) ? strtolower((string)$act['service']) : '';
        if ($svc !== '' && $svc !== 'pppoe') continue;
        $activeByName[(string)$act['name']] = $act;
    }

    $nowTs = time();
    $removedIds = array();
    $removedUserNames = array();

    foreach ($prefetchedSecrets as $sIdx => &$s) {
        if (!is_array($s)) continue;
        $svc = isset($s['service']) ? strtolower((string)$s['service']) : 'any';
        if ($svc !== 'pppoe' && $svc !== 'any') continue;

        $uName = isset($s['name']) ? (string)$s['name'] : '';
        $sId = isset($s['.id']) ? (string)$s['.id'] : '';
        if ($uName === '' || $sId === '') continue;

        $profName = isset($s['profile']) && $s['profile'] !== '' ? (string)$s['profile'] : 'default';
        $profMeta = isset($profilesByName[$profName]) ? $profilesByName[$profName] : array('exp_mode' => '0', 'validity' => '', 'mac_lock' => false);

        $comment = isset($s['comment']) ? (string)$s['comment'] : '';
        $isDisabled = isset($s['disabled']) && ($s['disabled'] === 'true' || $s['disabled'] === true || $s['disabled'] === 'yes');
        $parsed = ngwParsePppoeComment($comment);

        // Pass 1: First-Login Activation & Profile MAC Lock (only if enabled and currently active/online)
        if (!$isDisabled && isset($activeByName[$uName])) {
            $actRow = $activeByName[$uName];
            $actMac = isset($actRow['caller-id']) ? trim((string)$actRow['caller-id']) : '';
            $secMac = isset($s['caller-id']) ? trim((string)$s['caller-id']) : '';

            $profExpMode = isset($profMeta['exp_mode']) ? $profMeta['exp_mode'] : '0';
            $profValidity = isset($profMeta['validity']) ? $profMeta['validity'] : '';
            $useVal = ($parsed['validity'] !== '') ? $parsed['validity'] : $profValidity;

            $needsExpiryStamp = (!$parsed['has_expiry'] && !$parsed['is_expired'])
                && ($parsed['is_pending'] || ($profExpMode !== '0' && $profValidity !== ''))
                && $useVal !== '';
            $needsMacLock = (!empty($profMeta['mac_lock']) && $secMac === '' && $actMac !== '');

            if ($needsExpiryStamp || $needsMacLock) {
                $setPayload = array('.id' => $sId);
                if ($needsExpiryStamp) {
                    $expData = ngwCalculatePppoeExpiry($useVal, $nowTs);
                    if ($expData !== null) {
                        $newComment = ngwBuildPppoeComment(array(
                            'exp_ts'        => $expData['timestamp'],
                            'validity'      => $expData['validity'],
                            'customer_name' => $parsed['customer_name'],
                            'phone'         => $parsed['phone'],
                            'area'          => $parsed['area'],
                            'actor'         => $parsed['created_by'],
                            'note'          => $parsed['note'],
                        ));
                        $setPayload['comment'] = $newComment;
                        $s['comment'] = $newComment;
                        $comment = $newComment;
                        $parsed = ngwParsePppoeComment($newComment);
                        $summary['activated_count']++;
                    }
                }
                if ($needsMacLock) {
                    $setPayload['caller-id'] = $actMac;
                    $s['caller-id'] = $actMac;
                    $summary['mac_locked_count']++;
                }
                if (count($setPayload) > 1) {
                    $API->comm('/ppp/secret/set', $setPayload);
                    if (function_exists('ngwRecordActivity')) {
                        ngwRecordActivity('pppoe_first_activated', array(
                            'target'  => $uName,
                            'profile' => $profName,
                            'status'  => $needsExpiryStamp ? ('Activated ' . $useVal) : 'MAC Locked',
                        ));
                    }
                    if ($needsExpiryStamp && function_exists('ngwRecordPppoeHistory')) {
                        ngwRecordPppoeHistory($session, array(
                            'action'        => 'activated',
                            'username'      => $uName,
                            'customer_name' => $parsed['customer_name'],
                            'phone'         => $parsed['phone'],
                            'area'          => $parsed['area'],
                            'profile'       => $profName,
                            'validity'      => $useVal,
                            'prev_expiry'   => 'Pending (' . $useVal . ')',
                            'new_expiry'    => $parsed['expiry_iso'],
                            'actor'         => 'system',
                            'actor_role'    => 'system',
                            'note'          => 'First login activated (' . $useVal . ')' . ($needsMacLock ? ' & MAC locked' : ''),
                        ));
                    }
                }
            }
        }

        // Pass 2: Expiration Enforcement
        if ($parsed['has_expiry'] && $parsed['expiry_timestamp'] <= $nowTs) {
            $expMode = (!empty($profMeta['exp_mode']) && $profMeta['exp_mode'] !== '0') ? $profMeta['exp_mode'] : 'disable';
            if ($expMode === 'remove') {
                foreach ($prefetchedActive as $act) {
                    if (isset($act['name']) && $act['name'] === $uName && !empty($act['.id'])) {
                        $API->comm('/ppp/active/remove', array('.id' => $act['.id']));
                        $summary['disconnected_count']++;
                    }
                }
                $API->comm('/ppp/secret/remove', array('.id' => $sId));
                $removedIds[$sId] = true;
                $removedUserNames[$uName] = true;
                $summary['removed_count']++;
                if (function_exists('ngwRecordActivity')) {
                    ngwRecordActivity('pppoe_user_expired', array(
                        'target'  => $uName,
                        'profile' => $profName,
                        'status'  => 'Auto-Removed on Expiry',
                    ));
                }
                if (function_exists('ngwRecordPppoeHistory')) {
                    ngwRecordPppoeHistory($session, array(
                        'action'        => 'expired',
                        'username'      => $uName,
                        'customer_name' => $parsed['customer_name'],
                        'phone'         => $parsed['phone'],
                        'area'          => $parsed['area'],
                        'profile'       => $profName,
                        'validity'      => $parsed['validity'],
                        'prev_expiry'   => $parsed['expiry_iso'],
                        'new_expiry'    => '',
                        'actor'         => 'system',
                        'actor_role'    => 'system',
                        'note'          => 'Auto-removed on expiry (profile policy)',
                    ));
                }
            } else {
                if (!$isDisabled || stripos($comment, '(EXPIRED)') === false) {
                    $newComment = (stripos($comment, '(EXPIRED)') === false) ? trim($comment . ' (EXPIRED)') : $comment;
                    $API->comm('/ppp/secret/set', array(
                        '.id'      => $sId,
                        'disabled' => 'yes',
                        'comment'  => $newComment,
                    ));
                    $s['disabled'] = 'true';
                    $s['comment'] = $newComment;
                    if (!$isDisabled) {
                        $summary['expired_count']++;
                    }

                    foreach ($prefetchedActive as $act) {
                        if (isset($act['name']) && $act['name'] === $uName && !empty($act['.id'])) {
                            $API->comm('/ppp/active/remove', array('.id' => $act['.id']));
                            $summary['disconnected_count']++;
                        }
                    }

                    if (function_exists('ngwRecordActivity')) {
                        ngwRecordActivity('pppoe_user_expired', array(
                            'target'  => $uName,
                            'profile' => $profName,
                            'status'  => 'Auto-Disabled on Expiry',
                        ));
                    }
                    if (function_exists('ngwRecordPppoeHistory')) {
                        ngwRecordPppoeHistory($session, array(
                            'action'        => 'expired',
                            'username'      => $uName,
                            'customer_name' => $parsed['customer_name'],
                            'phone'         => $parsed['phone'],
                            'area'          => $parsed['area'],
                            'profile'       => $profName,
                            'validity'      => $parsed['validity'],
                            'prev_expiry'   => $parsed['expiry_iso'],
                            'new_expiry'    => '',
                            'actor'         => 'system',
                            'actor_role'    => 'system',
                            'note'          => 'Auto-disabled on expiry',
                        ));
                    }
                }
            }
        }
    }
    unset($s);

    if (!empty($removedIds)) {
        $prefetchedSecrets = array_values(array_filter($prefetchedSecrets, function($row) use ($removedIds) {
            return empty($row['.id']) || !isset($removedIds[$row['.id']]);
        }));
    }
    if (!empty($removedUserNames)) {
        $prefetchedActive = array_values(array_filter($prefetchedActive, function($row) use ($removedUserNames) {
            return empty($row['name']) || !isset($removedUserNames[$row['name']]);
        }));
    }

    return $summary;
}

/**
 * Backward-compatible wrapper calling unified lifecycle sync.
 */
function ngwSyncExpiredPppoeUsers($API) {
    return ngwSyncPppoeLifecycle($API);
}

/**
 * Classify a single PPPoE secret consistently across Dashboard & Users table.
 */
function ngwClassifyPppoeSecret($s, $activeUserMap, $profilesByName = array(), $nowTs = null) {
    if ($nowTs === null) {
        $nowTs = time();
    }
    $uName = isset($s['name']) ? (string)$s['name'] : '';
    $prof = isset($s['profile']) && $s['profile'] !== '' ? (string)$s['profile'] : 'default';
    $profMeta = isset($profilesByName[$prof]) ? $profilesByName[$prof] : array('exp_mode' => '0', 'validity' => '', 'mac_lock' => false);
    $isDisabled = isset($s['disabled']) && ($s['disabled'] === 'true' || $s['disabled'] === true || $s['disabled'] === 'yes');
    $comment = isset($s['comment']) ? (string)$s['comment'] : '';
    $parsedExp = ngwParsePppoeComment($comment);
    $isOnline = isset($activeUserMap[$uName]);

    // Determine effective pending state (explicit pending:1 OR no expiry yet under a profile with validity)
    $isPending = false;
    $effectiveValidity = $parsedExp['validity'];
    if ($effectiveValidity === '' && !empty($profMeta['validity']) && $profMeta['exp_mode'] !== '0') {
        $effectiveValidity = $profMeta['validity'];
    }
    if (!$parsedExp['has_expiry'] && !$parsedExp['is_expired'] && ($parsedExp['is_pending'] || ($profMeta['exp_mode'] !== '0' && $profMeta['validity'] !== ''))) {
        $isPending = true;
    }

    if ($parsedExp['is_expired']) {
        $status = 'expired';
    } elseif ($isDisabled) {
        $status = 'disabled';
    } else {
        $status = 'active';
    }

    return array(
        'status'             => $status,
        'is_disabled'        => $isDisabled,
        'is_online'          => $isOnline,
        'is_offline'         => !$isOnline,
        'is_pending'         => $isPending,
        'effective_validity' => $effectiveValidity,
        'parsed_exp'         => $parsedExp,
        'profile_meta'       => $profMeta,
    );
}

/**
 * Compute Dashboard PPPoE Summary Box metrics consistently with pppoe/users.php.
 */
function ngwGetPppoeDashboardStats($API, $runSync = true, $session = '') {
    if ($session === '' && isset($_GET['session'])) {
        $session = trim((string)$_GET['session']);
    }
    $stats = array(
        'total'    => 0,
        'active'   => 0,
        'online'   => 0,
        'expired'  => 0,
        'disabled' => 0,
    );
    if (!is_object($API) || empty($API->connected)) {
        return $stats;
    }

    $profiles = $API->comm('/ppp/profile/print');
    $secrets = $API->comm('/ppp/secret/print');
    $actives = $API->comm('/ppp/active/print');

    if ($runSync) {
        // Throttle automatic dashboard lifecycle writes to at most once every 60s per router
        $shouldSync = true;
        $syncKey = $session !== '' ? preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $session) : 'default';
        $syncStampFile = dirname(__DIR__) . '/data/pppoe_lifecycle_sync.json';
        $syncStamps = file_exists($syncStampFile) ? @json_decode(@file_get_contents($syncStampFile), true) : array();
        if (!is_array($syncStamps)) $syncStamps = array();
        $nowS = time();
        if (isset($syncStamps[$syncKey]) && ($nowS - (int)$syncStamps[$syncKey]) < 60) {
            $shouldSync = false;
        }
        if ($shouldSync) {
            ngwSyncPppoeLifecycle($API, $secrets, $actives, $profiles, $session);
            $syncStamps[$syncKey] = $nowS;
            @file_put_contents($syncStampFile, json_encode($syncStamps), LOCK_EX);
        }
    }

    $profilesByName = ngwMapProfilesByName($profiles);
    $activeUserMap = array();
    if (is_array($actives)) {
        foreach ($actives as $act) {
            if (!is_array($act) || empty($act['name'])) continue;
            $svc = isset($act['service']) ? strtolower((string)$act['service']) : '';
            if ($svc !== '' && $svc !== 'pppoe') continue;
            $activeUserMap[(string)$act['name']] = $act;
        }
    }
    $stats['online'] = count($activeUserMap);

    $nowTs = time();
    if (is_array($secrets)) {
        foreach ($secrets as $s) {
            if (!is_array($s)) continue;
            $service = isset($s['service']) ? strtolower((string)$s['service']) : 'any';
            if ($service !== 'pppoe' && $service !== 'any') continue;

            $stats['total']++;
            $cls = ngwClassifyPppoeSecret($s, $activeUserMap, $profilesByName, $nowTs);
            if ($cls['status'] === 'expired') {
                $stats['expired']++;
            } elseif ($cls['status'] === 'disabled') {
                $stats['disabled']++;
            } else {
                $stats['active']++;
            }
        }
    }

    return $stats;
}
