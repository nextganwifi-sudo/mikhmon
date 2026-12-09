<?php
/*
 * NextGan WiFi Solution — Server Config Helper (Hotspot, PPPoE & Both)
 * Pure helper for IPv4/CIDR math, RouterOS v6/v7 script generation, and idempotent API provisioning.
 */

if (isset($_SERVER['REQUEST_URI']) && substr((string)$_SERVER['REQUEST_URI'], -24) === 'server_config_helper.php') {
    header('Location: ../admin.php?id=sessions');
    exit;
}

/**
 * Sanitize a RouterOS identifier (bridge name, pool name, server name, interface, username).
 */
function ngwCfgSanitizeIdent($val, $fallback = '', $maxLen = 48) {
    $clean = preg_replace('/[^A-Za-z0-9._-]/', '', trim((string)$val));
    if ($clean === '' || $clean === null) {
        return $fallback;
    }
    return substr($clean, 0, $maxLen);
}

/**
 * Sanitize a RouterOS secret password (strip control chars and double quotes/backslashes for safe .rsc output).
 */
function ngwCfgSanitizeSecret($val, $maxLen = 64) {
    $clean = preg_replace('/[\r\n\t\x00-\x1F\x7F"\\\\$]/', '', (string)$val);
    return substr($clean, 0, $maxLen);
}

/**
 * Validate an IPv4 address string.
 */
function ngwCfgValidIpv4($ip) {
    $ip = trim((string)$ip);
    return $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
}

/**
 * Parse a comma-separated list of bridge ports (e.g. "ether2, ether3") into safe interface names.
 */
function ngwCfgParsePorts($raw) {
    $out = array();
    $parts = preg_split('/[\s,;]+/', trim((string)$raw), -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($parts)) {
        return $out;
    }
    foreach ($parts as $p) {
        $name = ngwCfgSanitizeIdent($p, '', 32);
        if ($name !== '' && !in_array($name, $out, true)) {
            $out[] = $name;
        }
    }
    return $out;
}

/**
 * Compute IPv4 subnet details (network, broadcast, first/last usable host, pool range) from gateway IP + CIDR.
 */
function ngwCfgComputeSubnet($gatewayIp, $cidr) {
    $cidr = max(16, min(30, (int)$cidr));
    if (!ngwCfgValidIpv4($gatewayIp)) {
        return array('valid' => false, 'error' => 'Invalid IPv4 address');
    }
    $ipLong = ip2long($gatewayIp);
    if ($ipLong === false) {
        return array('valid' => false, 'error' => 'Invalid IPv4 address');
    }
    $ipUnsigned = (float)sprintf('%u', $ipLong);
    $hostBits = 32 - $cidr;
    $blockSize = pow(2, $hostBits);
    $netUnsigned = floor($ipUnsigned / $blockSize) * $blockSize;
    $bcastUnsigned = $netUnsigned + $blockSize - 1;
    $firstUsable = $netUnsigned + 1;
    $lastUsable = $bcastUnsigned - 1;

    // Exclude the gateway IP from the DHCP pool when it is at the start or end of the subnet
    if ($ipUnsigned == $firstUsable) {
        $poolStart = $firstUsable + 1;
        $poolEnd = $lastUsable;
    } elseif ($ipUnsigned == $lastUsable) {
        $poolStart = $firstUsable;
        $poolEnd = $lastUsable - 1;
    } else {
        $poolStart = $firstUsable;
        $poolEnd = $lastUsable;
    }

    if ($poolStart > $poolEnd) {
        $poolStart = $firstUsable;
        $poolEnd = $lastUsable;
    }

    $netIp = long2ip((int)($netUnsigned > 2147483647 ? $netUnsigned - 4294967296 : $netUnsigned));
    $bcastIp = long2ip((int)($bcastUnsigned > 2147483647 ? $bcastUnsigned - 4294967296 : $bcastUnsigned));
    $startIp = long2ip((int)($poolStart > 2147483647 ? $poolStart - 4294967296 : $poolStart));
    $endIp = long2ip((int)($poolEnd > 2147483647 ? $poolEnd - 4294967296 : $poolEnd));

    return array(
        'valid'        => true,
        'gateway'      => $gatewayIp,
        'cidr'         => $cidr,
        'address_cidr' => $gatewayIp . '/' . $cidr,
        'network'      => $netIp,
        'network_cidr' => $netIp . '/' . $cidr,
        'broadcast'    => $bcastIp,
        'pool_start'   => $startIp,
        'pool_end'     => $endIp,
        'pool_range'   => $startIp . '-' . $endIp,
        'usable_hosts' => (int)($blockSize - 2),
    );
}

/**
 * Normalize and validate a Server Config request array.
 */
function ngwCfgNormalizeInput($src) {
    $src = is_array($src) ? $src : array();

    $mode = isset($src['mode']) ? strtolower(trim((string)$src['mode'])) : 'hotspot';
    if (!in_array($mode, array('hotspot', 'pppoe', 'both'), true)) {
        $mode = 'hotspot';
    }
    $rosVer = isset($src['ros_version']) && (string)$src['ros_version'] === '6' ? '6' : '7';

    // WAN & DNS
    $wanIface = ngwCfgSanitizeIdent(isset($src['wan_iface']) ? $src['wan_iface'] : 'ether1', 'ether1', 32);
    $dns1 = trim((string)(isset($src['dns1']) ? $src['dns1'] : '8.8.8.8'));
    $dns2 = trim((string)(isset($src['dns2']) ? $src['dns2'] : '1.1.1.1'));
    if (!ngwCfgValidIpv4($dns1)) $dns1 = '8.8.8.8';
    if ($dns2 !== '' && !ngwCfgValidIpv4($dns2)) $dns2 = '1.1.1.1';
    $dnsList = $dns2 !== '' ? ($dns1 . ',' . $dns2) : $dns1;

    // Hotspot settings
    $hsBridge = ngwCfgSanitizeIdent(isset($src['hs_bridge']) ? $src['hs_bridge'] : 'bridge-hotspot', 'bridge-hotspot', 40);
    $hsPorts = ngwCfgParsePorts(isset($src['hs_ports']) ? $src['hs_ports'] : '');
    $hsIp = trim((string)(isset($src['hs_ip']) ? $src['hs_ip'] : '172.16.0.1'));
    if (!ngwCfgValidIpv4($hsIp)) $hsIp = '172.16.0.1';
    $hsCidr = isset($src['hs_cidr']) ? max(16, min(30, (int)$src['hs_cidr'])) : 20;
    $hsSubnet = ngwCfgComputeSubnet($hsIp, $hsCidr);
    $hsPoolName = ngwCfgSanitizeIdent(isset($src['hs_pool_name']) ? $src['hs_pool_name'] : 'hs-pool', 'hs-pool', 32);
    $hsServerName = ngwCfgSanitizeIdent(isset($src['hs_server_name']) ? $src['hs_server_name'] : 'hotspot1', 'hotspot1', 32);
    $hsProfileName = ngwCfgSanitizeIdent(isset($src['hs_profile_name']) ? $src['hs_profile_name'] : 'hsprof1', 'hsprof1', 32);
    $hsDnsName = ngwCfgSanitizeIdent(isset($src['hs_dns_name']) ? $src['hs_dns_name'] : 'login.wifi', 'login.wifi', 48);

    // PPPoE settings
    $pppoeBridge = ngwCfgSanitizeIdent(isset($src['pppoe_bridge']) ? $src['pppoe_bridge'] : 'PPPoE', 'PPPoE', 40);
    $pppoePorts = ngwCfgParsePorts(isset($src['pppoe_ports']) ? $src['pppoe_ports'] : '');
    $pppoePoolName = ngwCfgSanitizeIdent(isset($src['pppoe_pool_name']) ? $src['pppoe_pool_name'] : 'PPPoE', 'PPPoE', 32);
    $pppoeLocalIp = trim((string)(isset($src['pppoe_local_ip']) ? $src['pppoe_local_ip'] : '10.10.10.1'));
    if (!ngwCfgValidIpv4($pppoeLocalIp)) $pppoeLocalIp = '10.10.10.1';
    $pppoeCidr = isset($src['pppoe_cidr']) ? max(16, min(30, (int)$src['pppoe_cidr'])) : 24;
    $pppoeSubnet = ngwCfgComputeSubnet($pppoeLocalIp, $pppoeCidr);
    $pppoePoolRange = trim((string)(isset($src['pppoe_pool_range']) ? $src['pppoe_pool_range'] : ''));
    if ($pppoePoolRange === '' || !preg_match('/^\d{1,3}(\.\d{1,3}){3}-\d{1,3}(\.\d{1,3}){3}$/', $pppoePoolRange)) {
        $pppoePoolRange = $pppoeSubnet['pool_range'];
    }
    $pppoeServiceName = ngwCfgSanitizeIdent(isset($src['pppoe_service_name']) ? $src['pppoe_service_name'] : 'PPPoE', 'PPPoE', 32);
    $pppoeDefaultUser = ngwCfgSanitizeIdent(isset($src['pppoe_default_user']) ? $src['pppoe_default_user'] : 'pppoe-user', 'pppoe-user', 32);
    $pppoeDefaultPass = ngwCfgSanitizeSecret(isset($src['pppoe_default_pass']) ? $src['pppoe_default_pass'] : '123456', 48);
    if ($pppoeDefaultPass === '') $pppoeDefaultPass = '123456';

    return array(
        'mode'               => $mode,
        'ros_version'        => $rosVer,
        'wan_iface'          => $wanIface,
        'dns1'               => $dns1,
        'dns2'               => $dns2,
        'dns_list'           => $dnsList,
        'hs_bridge'          => $hsBridge,
        'hs_ports'           => $hsPorts,
        'hs_ip'              => $hsIp,
        'hs_cidr'            => $hsCidr,
        'hs_subnet'          => $hsSubnet,
        'hs_pool_name'       => $hsPoolName,
        'hs_server_name'     => $hsServerName,
        'hs_profile_name'    => $hsProfileName,
        'hs_dns_name'        => $hsDnsName,
        'pppoe_bridge'       => $pppoeBridge,
        'pppoe_ports'        => $pppoePorts,
        'pppoe_pool_name'    => $pppoePoolName,
        'pppoe_local_ip'     => $pppoeLocalIp,
        'pppoe_cidr'         => $pppoeCidr,
        'pppoe_subnet'       => $pppoeSubnet,
        'pppoe_pool_range'   => $pppoePoolRange,
        'pppoe_service_name' => $pppoeServiceName,
        'pppoe_default_user' => $pppoeDefaultUser,
        'pppoe_default_pass' => $pppoeDefaultPass,
    );
}

/**
 * Return persistent cache file path for the on-demand Hotspot router probe.
 */
function ngwCfgProbeCacheFile($adminKey = 'admin') {
    $cfgPath = dirname(__DIR__) . '/include/config.php';
    $cfgMtime = is_file($cfgPath) ? (int)@filemtime($cfgPath) : 0;
    $hash = sha1(dirname(__DIR__) . '|' . (string)$adminKey);
    $backupsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups';
    if (is_dir($backupsDir) && is_writable($backupsDir)) {
        return $backupsDir . DIRECTORY_SEPARATOR . '.hs_probe_cache_' . $hash . '.json';
    }
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ngw_hs_probe_' . $hash . '_' . $cfgMtime . '.json';
}

/**
 * Clear (or update) cached Hotspot probe results after Server Config Apply succeeds.
 */
function ngwCfgInvalidateProbeCache($adminKey = 'admin', $configuredRouterKey = '') {
    $file = ngwCfgProbeCacheFile($adminKey);
    if (!is_file($file)) {
        return;
    }
    if ($configuredRouterKey === '') {
        @unlink($file);
        return;
    }
    $raw = @file_get_contents($file);
    $cached = $raw !== false ? @json_decode($raw, true) : null;
    if (!is_array($cached) || !isset($cached['routers']) || !is_array($cached['routers'])) {
        @unlink($file);
        return;
    }
    $filtered = array();
    $removedHost = '';
    foreach ($cached['routers'] as $item) {
        if (isset($item['key']) && (string)$item['key'] === (string)$configuredRouterKey) {
            $removedHost = isset($item['host_norm']) ? (string)$item['host_norm'] : '';
            continue;
        }
        $filtered[] = $item;
    }
    if ($removedHost !== '') {
        $final = array();
        foreach ($filtered as $item) {
            if (isset($item['host_norm']) && (string)$item['host_norm'] === $removedHost) {
                continue;
            }
            $final[] = $item;
        }
        $filtered = $final;
    }
    $cached['routers'] = $filtered;
    if (isset($cached['known_by_key'][$configuredRouterKey])) {
        $cached['known_by_key'][$configuredRouterKey]['has_hotspot'] = true;
        $cached['known_by_key'][$configuredRouterKey]['checked_at'] = time();
    }
    if (isset($cached['stats']) && is_array($cached['stats'])) {
        $removedCount = max(0, (int)($cached['stats']['no_hotspot'] ?? 0) - count($filtered));
        $cached['stats']['no_hotspot'] = count($filtered);
        $cached['stats']['has_hotspot'] = (int)($cached['stats']['has_hotspot'] ?? 0) + $removedCount;
    }
    @file_put_contents($file, json_encode($cached, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/**
 * Generate a clean, idempotent RouterOS v6 or v7 terminal configuration script.
 */
function ngwCfgGenerateScript($cfg) {
    $mode = $cfg['mode'];
    $ros = $cfg['ros_version'];
    $wan = $cfg['wan_iface'];
    $dns = $cfg['dns_list'];

    $lines = array();
    $lines[] = '# =====================================================================';
    $lines[] = '# NextGan WiFi Solution - Auto Server Config (RouterOS v' . $ros . ')';
    $lines[] = '# Mode: ' . strtoupper($mode) . ' | Paste directly into MikroTik New Terminal';
    $lines[] = '# =====================================================================';
    $lines[] = '';

    $lines[] = '# 1. WAN DHCP Client (' . $wan . ')';
    $lines[] = ':if ([:len [/ip dhcp-client find interface="' . $wan . '"]] = 0) do={ /ip dhcp-client add interface="' . $wan . '" add-default-route=yes use-peer-dns=no use-peer-ntp=yes disabled=no comment="NextGan WAN DHCP" } else={ /ip dhcp-client set [find interface="' . $wan . '"] add-default-route=yes use-peer-dns=no disabled=no }';
    $lines[] = '';

    $lines[] = '# 2. Global DNS (' . $dns . ')';
    $lines[] = '/ip dns set servers=' . $dns . ' allow-remote-requests=yes';
    $lines[] = '';

    if ($mode === 'hotspot' || $mode === 'both') {
        $hs = $cfg['hs_subnet'];
        $hsBr = $cfg['hs_bridge'];
        $hsPool = $cfg['hs_pool_name'];
        $hsSrv = $cfg['hs_server_name'];
        $hsProf = $cfg['hs_profile_name'];
        $hsDnsName = $cfg['hs_dns_name'];

        $lines[] = '# 3. Hotspot Bridge (' . $hsBr . ')';
        $lines[] = ':if ([:len [/interface bridge find name="' . $hsBr . '"]] = 0) do={ /interface bridge add name="' . $hsBr . '" comment="NextGan Hotspot Bridge" }';
        foreach ($cfg['hs_ports'] as $port) {
            if ($port === $wan) continue;
            $lines[] = ':if ([:len [/interface bridge port find interface="' . $port . '"]] = 0) do={ /interface bridge port add bridge="' . $hsBr . '" interface="' . $port . '" }';
        }
        $lines[] = '';

        $lines[] = '# 4. Hotspot Bridge IP Address (' . $hs['address_cidr'] . ')';
        $lines[] = ':if ([:len [/ip address find address="' . $hs['address_cidr'] . '"]] = 0) do={ /ip address add address=' . $hs['address_cidr'] . ' interface="' . $hsBr . '" comment="NextGan Hotspot Gateway" }';
        $lines[] = '';

        $lines[] = '# 5. Hotspot IP Pool & DHCP Server (DNS: ' . $dns . ')';
        $lines[] = ':if ([:len [/ip pool find name="' . $hsPool . '"]] = 0) do={ /ip pool add name="' . $hsPool . '" ranges=' . $hs['pool_range'] . ' } else={ /ip pool set [find name="' . $hsPool . '"] ranges=' . $hs['pool_range'] . ' }';
        $lines[] = ':if ([:len [/ip dhcp-server network find address="' . $hs['network_cidr'] . '"]] = 0) do={ /ip dhcp-server network add address=' . $hs['network_cidr'] . ' gateway=' . $hs['gateway'] . ' dns-server=' . $dns . ' comment="NextGan Hotspot Network" } else={ /ip dhcp-server network set [find address="' . $hs['network_cidr'] . '"] gateway=' . $hs['gateway'] . ' dns-server=' . $dns . ' }';
        $lines[] = ':if ([:len [/ip dhcp-server find interface="' . $hsBr . '"]] = 0) do={ :if ([:len [/ip dhcp-server find name="hs-dhcp"]] = 0) do={ /ip dhcp-server add name="hs-dhcp" interface="' . $hsBr . '" address-pool="' . $hsPool . '" lease-time=01:00:00 disabled=no } else={ /ip dhcp-server add name="hs-dhcp-' . $hsBr . '" interface="' . $hsBr . '" address-pool="' . $hsPool . '" lease-time=01:00:00 disabled=no } }';
        $lines[] = '';

        $lines[] = '# 6. Hotspot Server Profile & Server (under ' . $hsBr . ')';
        $lines[] = ':if ([:len [/ip hotspot profile find name="' . $hsProf . '"]] = 0) do={ /ip hotspot profile add name="' . $hsProf . '" hotspot-address=' . $hs['gateway'] . ' dns-name="' . $hsDnsName . '" login-by=http-chap,http-pap } else={ /ip hotspot profile set [find name="' . $hsProf . '"] hotspot-address=' . $hs['gateway'] . ' dns-name="' . $hsDnsName . '" }';
        $lines[] = ':if ([:len [/ip hotspot find interface="' . $hsBr . '"]] = 0) do={ :if ([:len [/ip hotspot find name="' . $hsSrv . '"]] = 0) do={ /ip hotspot add name="' . $hsSrv . '" interface="' . $hsBr . '" address-pool="' . $hsPool . '" profile="' . $hsProf . '" disabled=no } else={ /ip hotspot add name="' . $hsSrv . '-' . $hsBr . '" interface="' . $hsBr . '" address-pool="' . $hsPool . '" profile="' . $hsProf . '" disabled=no } }';
        $lines[] = '';
    }

    if ($mode === 'pppoe' || $mode === 'both') {
        $pBr = $cfg['pppoe_bridge'];
        $pPool = $cfg['pppoe_pool_name'];
        $pRange = $cfg['pppoe_pool_range'];
        $pLocal = $cfg['pppoe_local_ip'];
        $pSrv = $cfg['pppoe_service_name'];
        $pUser = $cfg['pppoe_default_user'];
        $pPass = $cfg['pppoe_default_pass'];

        $stepOffset = ($mode === 'both') ? 7 : 3;

        $lines[] = '# ' . $stepOffset . '. PPPoE Bridge (' . $pBr . ')';
        $lines[] = ':if ([:len [/interface bridge find name="' . $pBr . '"]] = 0) do={ /interface bridge add name="' . $pBr . '" comment="NextGan PPPoE Bridge" }';
        foreach ($cfg['pppoe_ports'] as $port) {
            if ($port === $wan) continue;
            $lines[] = ':if ([:len [/interface bridge port find interface="' . $port . '"]] = 0) do={ /interface bridge port add bridge="' . $pBr . '" interface="' . $port . '" }';
        }
        $lines[] = '';

        $lines[] = '# ' . ($stepOffset + 1) . '. PPPoE IP Pool (' . $pPool . ')';
        $lines[] = ':if ([:len [/ip pool find name="' . $pPool . '"]] = 0) do={ /ip pool add name="' . $pPool . '" ranges=' . $pRange . ' } else={ /ip pool set [find name="' . $pPool . '"] ranges=' . $pRange . ' }';
        $lines[] = '';

        $lines[] = '# ' . ($stepOffset + 2) . '. Default PPP Profile & PPPoE Server (under ' . $pBr . ')';
        $lines[] = '/ppp profile set [find name="default"] local-address=' . $pLocal . ' remote-address="' . $pPool . '" dns-server=' . $dns;
        $lines[] = ':if ([:len [/interface pppoe-server server find interface="' . $pBr . '" service-name="' . $pSrv . '"]] = 0) do={ /interface pppoe-server server add service-name="' . $pSrv . '" interface="' . $pBr . '" default-profile=default one-session-per-host=yes disabled=no } else={ /interface pppoe-server server set [find interface="' . $pBr . '" service-name="' . $pSrv . '"] default-profile=default disabled=no }';
        $lines[] = '';

        $lines[] = '# ' . ($stepOffset + 3) . '. Default PPPoE Secret User (under default profile)';
        $lines[] = ':if ([:len [/ppp secret find name="' . $pUser . '"]] = 0) do={ /ppp secret add name="' . $pUser . '" password="' . $pPass . '" service=pppoe profile=default comment="NextGan Default PPPoE User" }';
        $lines[] = '';
    }

    $natStep = ($mode === 'both') ? 11 : 7;
    $lines[] = '# ' . $natStep . '. WAN NAT Masquerade (' . $wan . ')';
    $lines[] = ':if ([:len [/ip firewall nat find chain=srcnat out-interface="' . $wan . '" action=masquerade]] = 0) do={ /ip firewall nat add chain=srcnat out-interface="' . $wan . '" action=masquerade comment="NextGan WAN NAT" }';
    $lines[] = '';

    $lines[] = ':log info "NextGan Server Config (' . strtoupper($mode) . ' ROS v' . $ros . ') applied successfully"';
    return implode("\n", $lines);
}

/**
 * Apply Server Config directly to a connected RouterOS API instance idempotently.
 * Returns array of per-step status objects: ['step' => ..., 'status' => 'created'|'updated'|'exists'|'error', 'detail' => ...].
 */
function ngwCfgApplyToRouter($API, $cfg) {
    $results = array();
    $mode = $cfg['mode'];
    $wan = $cfg['wan_iface'];
    $dns = $cfg['dns_list'];

    $addStep = function ($label, $status, $detail = '') use (&$results) {
        $results[] = array('step' => $label, 'status' => $status, 'detail' => $detail);
    };

    $checkTrap = function ($resp) {
        if (is_array($resp) && isset($resp['!trap'][0]['message'])) {
            return (string)$resp['!trap'][0]['message'];
        }
        return '';
    };

    // 1. DHCP Client on WAN (all modes)
    $existingClient = $API->comm('/ip/dhcp-client/print', array('?interface' => $wan));
    if (is_array($existingClient) && !empty($existingClient[0]['.id'])) {
        $r = $API->comm('/ip/dhcp-client/set', array(
            '.id' => $existingClient[0]['.id'],
            'add-default-route' => 'yes',
            'use-peer-dns' => 'no',
            'disabled' => 'no',
        ));
        $err = $checkTrap($r);
        $addStep('WAN DHCP Client (' . $wan . ')', $err ? 'error' : 'updated', $err ?: 'use-peer-dns=no, default-route=yes');
    } else {
        $r = $API->comm('/ip/dhcp-client/add', array(
            'interface' => $wan,
            'add-default-route' => 'yes',
            'use-peer-dns' => 'no',
            'use-peer-ntp' => 'yes',
            'disabled' => 'no',
            'comment' => 'NextGan WAN DHCP',
        ));
        $err = $checkTrap($r);
        $addStep('WAN DHCP Client (' . $wan . ')', $err ? 'error' : 'created', $err ?: 'Enabled on ' . $wan);
    }

    // 2. Global DNS (all modes)
    $r = $API->comm('/ip/dns/set', array(
        'servers' => $dns,
        'allow-remote-requests' => 'yes',
    ));
    $err = $checkTrap($r);
    $addStep('Router DNS (' . $dns . ')', $err ? 'error' : 'updated', $err ?: 'allow-remote-requests=yes');

    if ($mode === 'hotspot' || $mode === 'both') {
        $hs = $cfg['hs_subnet'];
        $hsBr = $cfg['hs_bridge'];
        $hsPool = $cfg['hs_pool_name'];
        $hsSrv = $cfg['hs_server_name'];
        $hsProf = $cfg['hs_profile_name'];
        $hsDnsName = $cfg['hs_dns_name'];

        // 3. Hotspot Bridge
        $existingBr = $API->comm('/interface/bridge/print', array('?name' => $hsBr));
        if (is_array($existingBr) && !empty($existingBr[0]['.id'])) {
            $addStep('Hotspot Bridge (' . $hsBr . ')', 'exists', 'Already exists');
        } else {
            $r = $API->comm('/interface/bridge/add', array(
                'name' => $hsBr,
                'comment' => 'NextGan Hotspot Bridge',
            ));
            $err = $checkTrap($r);
            $addStep('Hotspot Bridge (' . $hsBr . ')', $err ? 'error' : 'created', $err ?: 'Bridge created');
        }
        foreach ($cfg['hs_ports'] as $port) {
            if ($port === $wan) continue;
            $ep = $API->comm('/interface/bridge/port/print', array('?interface' => $port));
            if (!is_array($ep) || empty($ep[0]['.id'])) {
                $r = $API->comm('/interface/bridge/port/add', array('bridge' => $hsBr, 'interface' => $port));
                $err = $checkTrap($r);
                $addStep('Bridge Port (' . $port . ' -> ' . $hsBr . ')', $err ? 'error' : 'created', $err ?: 'Port attached');
            }
        }

        // 4. Bridge IP Address (check duplicate address globally to avoid trap)
        $existingIp = $API->comm('/ip/address/print', array('?address' => $hs['address_cidr']));
        if (is_array($existingIp) && !empty($existingIp[0]['.id'])) {
            $assignedIf = isset($existingIp[0]['interface']) ? (string)$existingIp[0]['interface'] : $hsBr;
            $addStep('Bridge Address (' . $hs['address_cidr'] . ')', 'exists', 'Already assigned on ' . $assignedIf);
        } else {
            $r = $API->comm('/ip/address/add', array(
                'address' => $hs['address_cidr'],
                'interface' => $hsBr,
                'comment' => 'NextGan Hotspot Gateway',
            ));
            $err = $checkTrap($r);
            $addStep('Bridge Address (' . $hs['address_cidr'] . ')', $err ? 'error' : 'created', $err ?: 'Assigned to ' . $hsBr);
        }

        // 5. Hotspot IP Pool
        $existingPool = $API->comm('/ip/pool/print', array('?name' => $hsPool));
        if (is_array($existingPool) && !empty($existingPool[0]['.id'])) {
            $r = $API->comm('/ip/pool/set', array('.id' => $existingPool[0]['.id'], 'ranges' => $hs['pool_range']));
            $err = $checkTrap($r);
            $addStep('Hotspot IP Pool (' . $hsPool . ')', $err ? 'error' : 'updated', $err ?: $hs['pool_range']);
        } else {
            $r = $API->comm('/ip/pool/add', array('name' => $hsPool, 'ranges' => $hs['pool_range']));
            $err = $checkTrap($r);
            $addStep('Hotspot IP Pool (' . $hsPool . ')', $err ? 'error' : 'created', $err ?: $hs['pool_range']);
        }

        // 6. DHCP Network (with DNS) & DHCP Server (collision-safe name)
        $existingNet = $API->comm('/ip/dhcp-server/network/print', array('?address' => $hs['network_cidr']));
        if (is_array($existingNet) && !empty($existingNet[0]['.id'])) {
            $r = $API->comm('/ip/dhcp-server/network/set', array(
                '.id' => $existingNet[0]['.id'],
                'gateway' => $hs['gateway'],
                'dns-server' => $dns,
            ));
            $err = $checkTrap($r);
            $addStep('DHCP Network (' . $hs['network_cidr'] . ')', $err ? 'error' : 'updated', $err ?: 'DNS ' . $dns);
        } else {
            $r = $API->comm('/ip/dhcp-server/network/add', array(
                'address' => $hs['network_cidr'],
                'gateway' => $hs['gateway'],
                'dns-server' => $dns,
                'comment' => 'NextGan Hotspot Network',
            ));
            $err = $checkTrap($r);
            $addStep('DHCP Network (' . $hs['network_cidr'] . ')', $err ? 'error' : 'created', $err ?: 'DNS ' . $dns);
        }

        $existingDhcp = $API->comm('/ip/dhcp-server/print', array('?interface' => $hsBr));
        if (is_array($existingDhcp) && !empty($existingDhcp[0]['.id'])) {
            $addStep('DHCP Server (' . $hsBr . ')', 'exists', 'Already active on ' . $hsBr);
        } else {
            $dhcpName = 'hs-dhcp';
            $dhcpByName = $API->comm('/ip/dhcp-server/print', array('?name' => $dhcpName));
            if (is_array($dhcpByName) && !empty($dhcpByName[0]['.id'])) {
                $dhcpName = 'hs-dhcp-' . substr($hsBr, 0, 20);
            }
            $r = $API->comm('/ip/dhcp-server/add', array(
                'name' => $dhcpName,
                'interface' => $hsBr,
                'address-pool' => $hsPool,
                'lease-time' => '1h',
                'disabled' => 'no',
            ));
            $err = $checkTrap($r);
            $addStep('DHCP Server (' . $dhcpName . ')', $err ? 'error' : 'created', $err ?: 'Bound to ' . $hsBr);
        }

        // 7. Hotspot Server Profile & Server (collision-safe name)
        $existingProf = $API->comm('/ip/hotspot/profile/print', array('?name' => $hsProf));
        if (is_array($existingProf) && !empty($existingProf[0]['.id'])) {
            $r = $API->comm('/ip/hotspot/profile/set', array(
                '.id' => $existingProf[0]['.id'],
                'hotspot-address' => $hs['gateway'],
                'dns-name' => $hsDnsName,
            ));
            $err = $checkTrap($r);
            $addStep('Hotspot Profile (' . $hsProf . ')', $err ? 'error' : 'updated', $err ?: $hsDnsName);
        } else {
            $r = $API->comm('/ip/hotspot/profile/add', array(
                'name' => $hsProf,
                'hotspot-address' => $hs['gateway'],
                'dns-name' => $hsDnsName,
                'login-by' => 'http-chap,http-pap',
            ));
            $err = $checkTrap($r);
            $addStep('Hotspot Profile (' . $hsProf . ')', $err ? 'error' : 'created', $err ?: $hsDnsName);
        }

        $existingHs = $API->comm('/ip/hotspot/print', array('?interface' => $hsBr));
        if (is_array($existingHs) && !empty($existingHs[0]['.id'])) {
            $addStep('Hotspot Server (' . $hsSrv . ')', 'exists', 'Already active on ' . $hsBr);
        } else {
            $useHsName = $hsSrv;
            $hsByName = $API->comm('/ip/hotspot/print', array('?name' => $useHsName));
            if (is_array($hsByName) && !empty($hsByName[0]['.id'])) {
                $useHsName = $hsSrv . '-' . substr($hsBr, 0, 16);
            }
            $r = $API->comm('/ip/hotspot/add', array(
                'name' => $useHsName,
                'interface' => $hsBr,
                'address-pool' => $hsPool,
                'profile' => $hsProf,
                'disabled' => 'no',
            ));
            $err = $checkTrap($r);
            $addStep('Hotspot Server (' . $useHsName . ')', $err ? 'error' : 'created', $err ?: 'Running on ' . $hsBr);
        }
    }

    if ($mode === 'pppoe' || $mode === 'both') {
        $pBr = $cfg['pppoe_bridge'];
        $pPool = $cfg['pppoe_pool_name'];
        $pRange = $cfg['pppoe_pool_range'];
        $pLocal = $cfg['pppoe_local_ip'];
        $pSrv = $cfg['pppoe_service_name'];
        $pUser = $cfg['pppoe_default_user'];
        $pPass = $cfg['pppoe_default_pass'];

        // PPPoE Bridge
        $existingPBr = $API->comm('/interface/bridge/print', array('?name' => $pBr));
        if (is_array($existingPBr) && !empty($existingPBr[0]['.id'])) {
            $addStep('PPPoE Bridge (' . $pBr . ')', 'exists', 'Already exists');
        } else {
            $r = $API->comm('/interface/bridge/add', array('name' => $pBr, 'comment' => 'NextGan PPPoE Bridge'));
            $err = $checkTrap($r);
            $addStep('PPPoE Bridge (' . $pBr . ')', $err ? 'error' : 'created', $err ?: 'Bridge created');
        }
        foreach ($cfg['pppoe_ports'] as $port) {
            if ($port === $wan) continue;
            $ep = $API->comm('/interface/bridge/port/print', array('?interface' => $port));
            if (!is_array($ep) || empty($ep[0]['.id'])) {
                $r = $API->comm('/interface/bridge/port/add', array('bridge' => $pBr, 'interface' => $port));
                $err = $checkTrap($r);
                $addStep('PPPoE Port (' . $port . ' -> ' . $pBr . ')', $err ? 'error' : 'created', $err ?: 'Port attached');
            }
        }

        // PPPoE IP Pool
        $existingPPool = $API->comm('/ip/pool/print', array('?name' => $pPool));
        if (is_array($existingPPool) && !empty($existingPPool[0]['.id'])) {
            $r = $API->comm('/ip/pool/set', array('.id' => $existingPPool[0]['.id'], 'ranges' => $pRange));
            $err = $checkTrap($r);
            $addStep('PPPoE IP Pool (' . $pPool . ')', $err ? 'error' : 'updated', $err ?: $pRange);
        } else {
            $r = $API->comm('/ip/pool/add', array('name' => $pPool, 'ranges' => $pRange));
            $err = $checkTrap($r);
            $addStep('PPPoE IP Pool (' . $pPool . ')', $err ? 'error' : 'created', $err ?: $pRange);
        }

        // Default PPP Profile
        $existingDefProf = $API->comm('/ppp/profile/print', array('?name' => 'default'));
        if (is_array($existingDefProf) && !empty($existingDefProf[0]['.id'])) {
            $r = $API->comm('/ppp/profile/set', array(
                '.id' => $existingDefProf[0]['.id'],
                'local-address' => $pLocal,
                'remote-address' => $pPool,
                'dns-server' => $dns,
            ));
            $err = $checkTrap($r);
            $addStep('PPP Default Profile', $err ? 'error' : 'updated', $err ?: ('Local ' . $pLocal . ', Pool ' . $pPool));
        } else {
            $addStep('PPP Default Profile', 'error', 'Default PPP profile not found on router');
        }

        // PPPoE Server on Bridge
        $existingPppoeSrv = $API->comm('/interface/pppoe-server/server/print', array('?interface' => $pBr, '?service-name' => $pSrv));
        if (is_array($existingPppoeSrv) && !empty($existingPppoeSrv[0]['.id'])) {
            $r = $API->comm('/interface/pppoe-server/server/set', array(
                '.id' => $existingPppoeSrv[0]['.id'],
                'default-profile' => 'default',
                'disabled' => 'no',
            ));
            $err = $checkTrap($r);
            $addStep('PPPoE Server (' . $pSrv . ')', $err ? 'error' : 'updated', $err ?: 'Enabled on ' . $pBr);
        } else {
            $r = $API->comm('/interface/pppoe-server/server/add', array(
                'service-name' => $pSrv,
                'interface' => $pBr,
                'default-profile' => 'default',
                'one-session-per-host' => 'yes',
                'disabled' => 'no',
            ));
            $err = $checkTrap($r);
            $addStep('PPPoE Server (' . $pSrv . ')', $err ? 'error' : 'created', $err ?: 'Enabled on ' . $pBr);
        }

        // Default PPP Secret User
        $existingSec = $API->comm('/ppp/secret/print', array('?name' => $pUser));
        if (is_array($existingSec) && !empty($existingSec[0]['.id'])) {
            $addStep('Default PPPoE Secret (' . $pUser . ')', 'exists', 'User already exists');
        } else {
            $r = $API->comm('/ppp/secret/add', array(
                'name' => $pUser,
                'password' => $pPass,
                'service' => 'pppoe',
                'profile' => 'default',
                'comment' => 'NextGan Default PPPoE User',
            ));
            $err = $checkTrap($r);
            $addStep('Default PPPoE Secret (' . $pUser . ')', $err ? 'error' : 'created', $err ?: 'Profile: default');
        }
    }

    // Final Step: WAN NAT Masquerade (all modes)
    $existingNat = $API->comm('/ip/firewall/nat/print', array('?chain' => 'srcnat', '?out-interface' => $wan, '?action' => 'masquerade'));
    if (is_array($existingNat) && !empty($existingNat[0]['.id'])) {
        $addStep('WAN NAT Masquerade (' . $wan . ')', 'exists', 'Already exists');
    } else {
        $r = $API->comm('/ip/firewall/nat/add', array(
            'chain' => 'srcnat',
            'out-interface' => $wan,
            'action' => 'masquerade',
            'comment' => 'NextGan WAN NAT',
        ));
        $err = $checkTrap($r);
        $addStep('WAN NAT Masquerade (' . $wan . ')', $err ? 'error' : 'created', $err ?: 'Masquerade on ' . $wan);
    }

    return $results;
}
