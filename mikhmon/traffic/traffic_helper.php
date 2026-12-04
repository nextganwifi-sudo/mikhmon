<?php
/*
 * NextGan WiFi Solution — Physical Interface Filtering & WAN/LAN Traffic Direction Helper
 * - Restricts interface lists strictly to physical Ethernet / SFP interfaces (excludes logical bridges, VLANs, tunnels, dynamic PPPoE/Hotspot interfaces).
 * - Determines per-interface traffic direction role:
 *     - 'wan' (Internet enters router):  RX = Download, TX = Upload
 *     - 'lan' (Bridge / Out to users):   TX = Download, RX = Upload
 */

if (isset($_SERVER['REQUEST_URI']) && substr((string)$_SERVER['REQUEST_URI'], -18) === 'traffic_helper.php') {
    header('Location: ../admin.php?id=sessions');
    exit;
}

function ngwIsPhysicalEthernetInterface($row, $ethNamesSet = null) {
    if (!is_array($row) || empty($row['name'])) {
        return false;
    }
    $name = trim((string)$row['name']);
    if ($name === '' || substr($name, 0, 1) === '<') {
        return false;
    }
    if (is_array($ethNamesSet) && !empty($ethNamesSet)) {
        if (isset($ethNamesSet[$name])) {
            return true;
        }
        // Only fall back to type check if type explicitly says ether/sfp/qsfp/combo
    }
    $type = isset($row['type']) ? strtolower(trim((string)$row['type'])) : '';
    if ($type !== '') {
        if (preg_match('/^(ether|ethernet|sfp|qsfp|combo)/i', $type)) {
            return true;
        }
        return false;
    }
    // Fallback when type is absent: match common physical port names (ether*, sfp*, qsfp*, combo*)
    return (bool)preg_match('/^(ether|sfp|qsfp|combo)\d*/i', $name);
}

function ngwTrafficRolesFilePath() {
    return dirname(__DIR__) . '/data/traffic_iface_roles.json';
}

function ngwLoadTrafficIfaceRoles($session = '') {
    $path = ngwTrafficRolesFilePath();
    if (!@is_file($path)) {
        return $session !== '' ? array() : array();
    }
    $raw = @file_get_contents($path);
    $decoded = $raw ? @json_decode($raw, true) : null;
    if (!is_array($decoded)) {
        return array();
    }
    if ($session !== '') {
        return (isset($decoded[$session]) && is_array($decoded[$session])) ? $decoded[$session] : array();
    }
    return $decoded;
}

function ngwSaveTrafficIfaceRole($session, $ifaceName, $role) {
    $session = trim((string)$session);
    $ifaceName = trim((string)$ifaceName);
    $role = strtolower(trim((string)$role));
    if ($session === '' || $ifaceName === '' || !in_array($role, array('wan', 'lan', 'auto'), true)) {
        return false;
    }
    $path = ngwTrafficRolesFilePath();
    $dir = dirname($path);
    if (!@is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $all = ngwLoadTrafficIfaceRoles('');
    if (!isset($all[$session]) || !is_array($all[$session])) {
        $all[$session] = array();
    }
    if ($role === 'auto') {
        unset($all[$session][$ifaceName]);
    } else {
        $all[$session][$ifaceName] = $role;
    }
    return @file_put_contents($path, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}

function ngwExtractPhysMatch($candidate, $physMap) {
    $c = trim((string)$candidate);
    if ($c === '') return '';
    if (isset($physMap[$c])) return $c;
    // Strip VLAN suffix or route %gateway notation if present (e.g. "10.0.0.1%ether1-WAN" or "ether1.100")
    if (strpos($c, '%') !== false) {
        $parts = explode('%', $c);
        $tail = trim((string)end($parts));
        if (isset($physMap[$tail])) return $tail;
        $c = $tail;
    }
    if (strpos($c, '.') !== false) {
        $base = trim((string)explode('.', $c, 2)[0]);
        if (isset($physMap[$base])) return $base;
    }
    return '';
}

function ngwDetectTrafficContext($API, $session, $defaultIfaceIndex = 1, $cacheHint = '') {
    $rawIfaces = (is_object($API) && !empty($API->connected))
        ? $API->comm("/interface/print", array(".proplist" => "name,type,running,disabled,comment"))
        : array();
    $rawIfaces = is_array($rawIfaces) ? $rawIfaces : array();

    $ethNamesSet = array();
    if (is_object($API) && !empty($API->connected)) {
        $ethList = $API->comm("/interface/ethernet/print", array(".proplist" => "name"));
        if (is_array($ethList) && empty($ethList['!trap'])) {
            foreach ($ethList as $er) {
                if (is_array($er) && !empty($er['name'])) {
                    $ethNamesSet[(string)$er['name']] = true;
                }
            }
        }
    }

    $physIfaces = array();
    $physMap = array();
    foreach ($rawIfaces as $row) {
        if (!ngwIsPhysicalEthernetInterface($row, $ethNamesSet)) {
            continue;
        }
        $name = (string)$row['name'];
        $physIfaces[] = $row;
        $physMap[$name] = $row;
    }

    // Topology auto-detection signals (cached briefly per session to avoid slowing page loads)
    $topo = array(
        'bridge_ports' => array(),
        'wan_list' => array(),
        'lan_list' => array(),
        'client_wan' => array(),
        'route_wan' => array(),
    );
    if (is_object($API) && !empty($API->connected) && !empty($physIfaces)) {
        $topoCacheFile = sys_get_temp_dir() . '/ngw_iftopo_' . md5((string)$session . '|' . (string)$cacheHint) . '.json';
        $loadedTopo = false;
        if (@is_file($topoCacheFile)) {
            $rawT = @file_get_contents($topoCacheFile);
            $decT = $rawT ? @json_decode($rawT, true) : null;
            if (is_array($decT) && isset($decT['ts']) && (time() - (int)$decT['ts']) < 45 && isset($decT['topo']) && is_array($decT['topo'])) {
                $topo = $decT['topo'];
                $loadedTopo = true;
            }
        }

        if (!$loadedTopo) {
            // Bridge port membership -> LAN / Out ports
            $bp = $API->comm("/interface/bridge/port/print", array(".proplist" => "interface,bridge,disabled"));
            if (is_array($bp) && empty($bp['!trap'])) {
                foreach ($bp as $r) {
                    if (!is_array($r) || empty($r['interface'])) continue;
                    $dis = isset($r['disabled']) && ($r['disabled'] === 'true' || $r['disabled'] === true);
                    if ($dis) continue;
                    $m = ngwExtractPhysMatch($r['interface'], $physMap);
                    if ($m !== '') $topo['bridge_ports'][$m] = true;
                }
            }

            // Interface list members (WAN vs LAN)
            $lm = $API->comm("/interface/list/member/print", array(".proplist" => "list,interface,disabled"));
            if (is_array($lm) && empty($lm['!trap'])) {
                foreach ($lm as $r) {
                    if (!is_array($r) || empty($r['interface']) || empty($r['list'])) continue;
                    $dis = isset($r['disabled']) && ($r['disabled'] === 'true' || $r['disabled'] === true);
                    if ($dis) continue;
                    $lname = strtolower(trim((string)$r['list']));
                    $m = ngwExtractPhysMatch($r['interface'], $physMap);
                    if ($m === '') continue;
                    if (strpos($lname, 'wan') !== false || strpos($lname, 'isp') !== false || strpos($lname, 'uplink') !== false) {
                        $topo['wan_list'][$m] = true;
                    } elseif (strpos($lname, 'lan') !== false || strpos($lname, 'local') !== false || strpos($lname, 'bridge') !== false || strpos($lname, 'pppoe') !== false || strpos($lname, 'hotspot') !== false) {
                        $topo['lan_list'][$m] = true;
                    }
                }
            }

            // DHCP client & PPPoE client interfaces -> WAN
            $dc = $API->comm("/ip/dhcp-client/print", array(".proplist" => "interface,disabled"));
            if (is_array($dc) && empty($dc['!trap'])) {
                foreach ($dc as $r) {
                    if (!is_array($r) || empty($r['interface'])) continue;
                    $dis = isset($r['disabled']) && ($r['disabled'] === 'true' || $r['disabled'] === true);
                    if ($dis) continue;
                    $m = ngwExtractPhysMatch($r['interface'], $physMap);
                    if ($m !== '') $topo['client_wan'][$m] = true;
                }
            }
            $pc = $API->comm("/interface/pppoe-client/print", array(".proplist" => "interface,disabled"));
            if (is_array($pc) && empty($pc['!trap'])) {
                foreach ($pc as $r) {
                    if (!is_array($r) || empty($r['interface'])) continue;
                    $dis = isset($r['disabled']) && ($r['disabled'] === 'true' || $r['disabled'] === true);
                    if ($dis) continue;
                    $m = ngwExtractPhysMatch($r['interface'], $physMap);
                    if ($m !== '') $topo['client_wan'][$m] = true;
                }
            }

            // Default route (0.0.0.0/0) gateway interface -> WAN
            $rt = $API->comm("/ip/route/print", array("?dst-address" => "0.0.0.0/0", ".proplist" => "gateway,immediate-gw,active"));
            if (is_array($rt) && empty($rt['!trap'])) {
                foreach ($rt as $r) {
                    if (!is_array($r)) continue;
                    foreach (array('immediate-gw', 'gateway') as $rk) {
                        if (!empty($r[$rk])) {
                            $m = ngwExtractPhysMatch($r[$rk], $physMap);
                            if ($m !== '') $topo['route_wan'][$m] = true;
                        }
                    }
                }
            }

            @file_put_contents($topoCacheFile, json_encode(array('ts' => time(), 'topo' => $topo)), LOCK_EX);
        }
    }

    $manualRoles = ngwLoadTrafficIfaceRoles($session);
    $roles = array();
    $roleMeta = array();
    $hasAnyWan = false;

    foreach ($physIfaces as $row) {
        $name = (string)$row['name'];
        $comment = isset($row['comment']) ? (string)$row['comment'] : '';
        $hay = strtolower($name . ' ' . $comment);

        if (isset($manualRoles[$name]) && in_array($manualRoles[$name], array('wan', 'lan'), true)) {
            $roles[$name] = $manualRoles[$name];
            $roleMeta[$name] = 'manual';
            if ($manualRoles[$name] === 'wan') $hasAnyWan = true;
            continue;
        }

        if (!empty($topo['wan_list'][$name]) || !empty($topo['client_wan'][$name]) || !empty($topo['route_wan'][$name])) {
            $roles[$name] = 'wan';
            $roleMeta[$name] = 'auto';
            $hasAnyWan = true;
            continue;
        }

        if (!empty($topo['bridge_ports'][$name]) || !empty($topo['lan_list'][$name])) {
            $roles[$name] = 'lan';
            $roleMeta[$name] = 'auto';
            continue;
        }

        if (preg_match('/(\blan\b|\blocal\b|\bbridge\b|\bhotspot\b|\bpppoe\b|\bclient\b|\buser\b|\bolt\b|\bswitch\b|\bdownlink\b|[-_]lan\b|[-_]out\b|[-_]olt\b|[-_]hs\b)/i', $hay)) {
            $roles[$name] = 'lan';
            $roleMeta[$name] = 'auto';
            continue;
        }

        if (preg_match('/(\bwan\b|\bisp\b|\buplink\b|\bupstream\b|\binternet\b|\bgateway\b|\bmodem\b|[-_]wan\b|[-_]isp\b)/i', $hay)) {
            $roles[$name] = 'wan';
            $roleMeta[$name] = 'auto';
            $hasAnyWan = true;
            continue;
        }
    }

    // Fallback classification for remaining ports
    if (!$hasAnyWan && !empty($physIfaces)) {
        $prefIdx = max(0, (int)$defaultIfaceIndex - 1);
        $candName = isset($physIfaces[$prefIdx]['name']) ? (string)$physIfaces[$prefIdx]['name'] : '';
        if ($candName !== '' && !isset($roles[$candName])) {
            $roles[$candName] = 'wan';
            $roleMeta[$candName] = 'auto';
            $hasAnyWan = true;
        } else {
            foreach ($physIfaces as $row) {
                $nm = (string)$row['name'];
                if (!isset($roles[$nm])) {
                    $roles[$nm] = 'wan';
                    $roleMeta[$nm] = 'auto';
                    $hasAnyWan = true;
                    break;
                }
            }
        }
    }

    foreach ($physIfaces as $row) {
        $nm = (string)$row['name'];
        if (!isset($roles[$nm])) {
            $roles[$nm] = 'lan';
            $roleMeta[$nm] = 'auto';
        }
    }

    // Default selected physical interface (prefer configured index if it points to physical list, else running WAN, else running physical)
    $defaultIface = '';
    $idx0 = (int)$defaultIfaceIndex - 1;
    if ($idx0 >= 0 && isset($physIfaces[$idx0]['name'])) {
        $defaultIface = (string)$physIfaces[$idx0]['name'];
    }
    if ($defaultIface === '') {
        foreach ($physIfaces as $row) {
            $nm = (string)$row['name'];
            $isRun = isset($row['running']) && ($row['running'] === 'true' || $row['running'] === true);
            $isDis = isset($row['disabled']) && ($row['disabled'] === 'true' || $row['disabled'] === true);
            if ($isRun && !$isDis && ($roles[$nm] ?? '') === 'wan') {
                $defaultIface = $nm;
                break;
            }
        }
    }
    if ($defaultIface === '') {
        foreach ($physIfaces as $row) {
            $isRun = isset($row['running']) && ($row['running'] === 'true' || $row['running'] === true);
            $isDis = isset($row['disabled']) && ($row['disabled'] === 'true' || $row['disabled'] === true);
            if ($isRun && !$isDis && !empty($row['name'])) {
                $defaultIface = (string)$row['name'];
                break;
            }
        }
    }
    if ($defaultIface === '' && !empty($physIfaces[0]['name'])) {
        $defaultIface = (string)$physIfaces[0]['name'];
    }

    return array(
        'interfaces' => $physIfaces,
        'roles' => $roles,
        'role_meta' => $roleMeta,
        'default_iface' => $defaultIface,
    );
}
