<?php
/*
 *  NextGan WiFi Solution — Built-in Virtual MikroTik Router Simulator
 *  Allows full testing of Dashboard, Hotspot Vouchers, PPPoE Secrets, Profiles,
 *  Active Sessions, Traffic Monitor & Reset Tools without a physical router.
 */

class VirtualRouterOS {
    protected $sessionId;
    protected $dataFile;
    protected $data;

    public function __construct($sessionId = 'Local') {
        $this->sessionId = preg_replace('/[^a-zA-Z0-9_-]/', '', $sessionId);
        if ($this->sessionId === '') $this->sessionId = 'Local';
        $dataDir = __DIR__ . '/../data';
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0777, true);
        }
        $this->dataFile = $dataDir . '/virtual_router_' . $this->sessionId . '.json';
        $this->loadData();
    }

    protected function getInitialState() {
        return array(
            'identity' => 'NextGan-Virtual-Lab',
            'resource' => array(
                'uptime' => '5d 14:22:10',
                'version' => '7.15.2 (stable)',
                'free-memory' => 198451200,
                'total-memory' => 268435456,
                'cpu' => 'MIPS 1004Kc V2.15',
                'cpu-count' => 4,
                'cpu-frequency' => 880,
                'cpu-load' => 8,
                'free-hdd-space' => 92147712,
                'total-hdd-space' => 134217728,
                'write-sect-since-reboot' => 12450,
                'write-sect-total' => 89450,
                'bad-blocks' => 0,
                'architecture-name' => 'mmips',
                'board-name' => 'RB750Gr3 (Virtual Test Router)',
                'platform' => 'MikroTik'
            ),
            'routerboard' => array(
                'routerboard' => 'true',
                'model' => 'RB750Gr3',
                'serial-number' => 'NGW-TEST-LAB-01',
                'current-firmware' => '7.15.2',
                'upgrade-firmware' => '7.15.2'
            ),
            'interfaces' => array(
                array('.id' => '*1', 'name' => 'ether1-WAN', 'type' => 'ether', 'running' => 'true', 'disabled' => 'false'),
                array('.id' => '*2', 'name' => 'ether2-LAN', 'type' => 'ether', 'running' => 'true', 'disabled' => 'false'),
                array('.id' => '*3', 'name' => 'bridge1', 'type' => 'bridge', 'running' => 'true', 'disabled' => 'false'),
                array('.id' => '*4', 'name' => 'wlan1', 'type' => 'wlan', 'running' => 'true', 'disabled' => 'false')
            ),
            'pools' => array(
                array('.id' => '*1', 'name' => 'hs-pool-1', 'ranges' => '192.168.10.10-192.168.10.254'),
                array('.id' => '*2', 'name' => 'pppoe-pool-1', 'ranges' => '10.10.20.2-10.10.20.254')
            ),
            'hotspot_servers' => array(
                array('.id' => '*1', 'name' => 'all', 'interface' => 'bridge1', 'address-pool' => 'hs-pool-1', 'profile' => 'hsprof1', 'disabled' => 'false'),
                array('.id' => '*2', 'name' => 'hs-main', 'interface' => 'bridge1', 'address-pool' => 'hs-pool-1', 'profile' => 'hsprof1', 'disabled' => 'false')
            ),
            'hotspot_profiles' => array(
                array('.id' => '*1', 'name' => 'default', 'shared-users' => '1', 'rate-limit' => '', 'status-autorefresh' => '1m'),
                array('.id' => '*2', 'name' => '1-Hour-10Tk', 'shared-users' => '1', 'rate-limit' => '5M/5M', 'on-login' => ':put (",rem,10,1h,10,10,Disable")', 'status-autorefresh' => '1m'),
                array('.id' => '*3', 'name' => '1-Day-30Tk', 'shared-users' => '1', 'rate-limit' => '10M/10M', 'on-login' => ':put (",rem,30,1d,30,30,Disable")', 'status-autorefresh' => '1m'),
                array('.id' => '*4', 'name' => 'Monthly-300Tk', 'shared-users' => '1', 'rate-limit' => '15M/15M', 'on-login' => ':put (",rem,300,30d,300,300,Disable")', 'status-autorefresh' => '1m')
            ),
            'hotspot_users' => array(
                array('.id' => '*1', 'server' => 'all', 'name' => 'test01', 'password' => '1234', 'profile' => '1-Day-30Tk', 'mac-address' => '48:8F:5A:11:22:33', 'uptime' => '01:23:45', 'bytes-in' => '14589200', 'bytes-out' => '85412000', 'disabled' => 'false', 'comment' => 'vc-demo-voucher'),
                array('.id' => '*2', 'server' => 'all', 'name' => 'demo_guest', 'password' => 'demo_guest', 'profile' => '1-Hour-10Tk', 'mac-address' => 'A4:C3:F0:88:99:AA', 'uptime' => '00:15:30', 'bytes-in' => '5120000', 'bytes-out' => '18400000', 'disabled' => 'false', 'comment' => 'up-demo-guest'),
                array('.id' => '*3', 'server' => 'all', 'name' => 'expired_user', 'password' => 'pass123', 'profile' => '1-Day-30Tk', 'mac-address' => 'B2:11:22:33:44:55', 'uptime' => '1d00:00:00', 'bytes-in' => '120000000', 'bytes-out' => '550000000', 'disabled' => 'true', 'comment' => 'exp:nov/08/2026 12:00:00')
            ),
            'hotspot_active' => array(
                array('.id' => '*1', 'server' => 'hs-main', 'user' => 'test01', 'address' => '192.168.10.45', 'mac-address' => '48:8F:5A:11:22:33', 'uptime' => '01:23:45', 'bytes-in' => '14589200', 'bytes-out' => '85412000', 'login-by' => 'http-chap')
            ),
            'hotspot_hosts' => array(
                array('.id' => '*1', 'mac-address' => '48:8F:5A:11:22:33', 'address' => '192.168.10.45', 'to-address' => '192.168.10.45', 'server' => 'hs-main', 'authorized' => 'true', 'bypassed' => 'false'),
                array('.id' => '*2', 'mac-address' => 'A4:C3:F0:88:99:AA', 'address' => '192.168.10.78', 'to-address' => '192.168.10.78', 'server' => 'hs-main', 'authorized' => 'false', 'bypassed' => 'false')
            ),
            'hotspot_bindings' => array(
                array('.id' => '*1', 'mac-address' => 'C8:D7:19:AA:BB:CC', 'address' => '192.168.10.20', 'to-address' => '192.168.10.20', 'type' => 'bypassed', 'disabled' => 'false', 'comment' => 'Office Printer')
            ),
            'pppoe_profiles' => $this->getDefaultPppoeProfiles(),
            'pppoe_secrets' => $this->getDefaultPppoeSecrets(),
            'pppoe_active' => $this->getDefaultPppoeActive(),
            'simple_queues' => array(
                array('.id' => '*1', 'name' => 'Total-Bandwidth', 'target' => '192.168.10.0/24', 'max-limit' => '50M/50M', 'dynamic' => 'false')
            ),
            'schedulers' => array(
                array('.id' => '*1', 'name' => 'NGW-PPPoE-Monitor', 'start-time' => '00:00:00', 'interval' => '00:02:00', 'on-event' => ':log info "Virtual Monitor OK"', 'disabled' => 'false')
            ),
            'scripts' => array(
                array('.id' => '*1', 'name' => 'NGW-PPPoE-Monitor', 'source' => '# Virtual Monitor Script', 'run-count' => 54)
            ),
            'logs' => $this->getDefaultLogs(),
        );
    }

    protected function getDefaultPppoeProfiles() {
        return array(
            array('.id' => '*1', 'name' => 'default', 'local-address' => '10.10.20.1', 'remote-address' => 'pppoe-pool-1', 'rate-limit' => '10M/10M', 'only-one' => 'yes', 'dns-server' => '8.8.8.8,1.1.1.1', 'comment' => ''),
            array('.id' => '*2', 'name' => '5Mbps-Home-500Tk', 'local-address' => '10.10.20.1', 'remote-address' => 'pppoe-pool-1', 'rate-limit' => '5M/5M', 'only-one' => 'yes', 'dns-server' => '8.8.8.8,1.1.1.1', 'comment' => 'ngwprof|mode:disable|val:30d|mac:1|note:Starter Home Fiber Package'),
            array('.id' => '*3', 'name' => '10Mbps-Family-800Tk', 'local-address' => '10.10.20.1', 'remote-address' => 'pppoe-pool-1', 'rate-limit' => '10M/10M', 'only-one' => 'yes', 'dns-server' => '8.8.8.8,1.1.1.1', 'comment' => 'ngwprof|mode:disable|val:30d|mac:1|note:Standard Family Streaming'),
            array('.id' => '*4', 'name' => '15Mbps-Student-650Tk', 'local-address' => '10.10.20.1', 'remote-address' => 'pppoe-pool-1', 'rate-limit' => '15M/15M', 'only-one' => 'yes', 'dns-server' => '8.8.8.8,1.1.1.1', 'comment' => 'ngwprof|mode:disable|val:15d|mac:1|note:15 Days Student Pack'),
            array('.id' => '*5', 'name' => '20Mbps-Turbo-1200Tk', 'local-address' => '10.10.20.1', 'remote-address' => 'pppoe-pool-1', 'rate-limit' => '20M/20M', 'only-one' => 'yes', 'dns-server' => '8.8.8.8,1.1.1.1', 'comment' => 'ngwprof|mode:disable|val:30d|mac:1|note:Turbo Gaming & 4K Package'),
            array('.id' => '*6', 'name' => '30Mbps-Corporate-2000Tk', 'local-address' => '10.10.20.1', 'remote-address' => 'pppoe-pool-1', 'rate-limit' => '30M/30M', 'only-one' => 'no', 'dns-server' => '8.8.8.8,1.1.1.1', 'comment' => 'ngwprof|mode:disable|val:30d|mac:0|note:Business Dedicated Line')
        );
    }

    protected function getDefaultPppoeSecrets() {
        $now = time();
        return array(
            array('.id' => '*1', 'name' => 'rahim_fiber', 'password' => 'rahim123', 'service' => 'pppoe', 'profile' => '10Mbps-Family-800Tk', 'local-address' => '', 'remote-address' => '10.10.20.11', 'caller-id' => '00:1A:2B:3C:4D:01', 'disabled' => 'false', 'comment' => 'exp:' . date('Y-m-d H:i:s', $now + 27 * 86400) . ' | val:30d | cust:Abdur Rahim | phone:01711-223344 | area:Block-A Market | by:admin | note:ONU Locked'),
            array('.id' => '*2', 'name' => 'karim_net', 'password' => 'karim456', 'service' => 'pppoe', 'profile' => '20Mbps-Turbo-1200Tk', 'local-address' => '', 'remote-address' => '10.10.20.12', 'caller-id' => 'C8:3A:35:91:20:02', 'disabled' => 'false', 'comment' => 'exp:' . date('Y-m-d H:i:s', $now + 22 * 86400) . ' | val:30d | cust:Karim Uddin | phone:01819-556677 | area:College Road | by:admin | note:VIP Fiber'),
            array('.id' => '*3', 'name' => 'tanvir_gaming', 'password' => 'tanvir789', 'service' => 'pppoe', 'profile' => '20Mbps-Turbo-1200Tk', 'local-address' => '', 'remote-address' => '10.10.20.14', 'caller-id' => '50:C7:BF:44:18:03', 'disabled' => 'false', 'comment' => 'exp:' . date('Y-m-d H:i:s', $now + 18 * 86400) . ' | val:30d | cust:Tanvir Hasan | phone:01912-889900 | area:Station Para | by:admin | note:Low Latency'),
            array('.id' => '*4', 'name' => 'skyline_office', 'password' => 'skyline2026', 'service' => 'pppoe', 'profile' => '30Mbps-Corporate-2000Tk', 'local-address' => '', 'remote-address' => '10.10.20.18', 'caller-id' => 'D8:07:B6:72:A1:04', 'disabled' => 'false', 'comment' => 'exp:' . date('Y-m-d H:i:s', $now + 29 * 86400) . ' | val:30d | cust:Skyline Traders | phone:01611-334455 | area:Commercial Zone | by:admin | note:Corporate HQ'),
            array('.id' => '*5', 'name' => 'sumon_home', 'password' => 'sumon321', 'service' => 'pppoe', 'profile' => '5Mbps-Home-500Tk', 'local-address' => '', 'remote-address' => '10.10.20.21', 'caller-id' => 'E4:F0:42:19:C3:05', 'disabled' => 'false', 'comment' => 'exp:' . date('Y-m-d H:i:s', $now + 12 * 86400) . ' | val:30d | cust:Sumon Ahmed | phone:01755-667788 | area:Block-A Market | by:admin | note:Home WiFi'),
            array('.id' => '*6', 'name' => 'nadia_student', 'password' => 'nadia654', 'service' => 'pppoe', 'profile' => '15Mbps-Student-650Tk', 'local-address' => '', 'remote-address' => '10.10.20.25', 'caller-id' => 'A8:5E:45:B1:09:06', 'disabled' => 'false', 'comment' => 'exp:' . date('Y-m-d H:i:s', $now + 10 * 86400) . ' | val:15d | cust:Nadia Islam | phone:01521-443322 | area:College Road | by:admin | note:Student Package'),
            array('.id' => '*7', 'name' => 'masud_store', 'password' => 'masud987', 'service' => 'pppoe', 'profile' => '10Mbps-Family-800Tk', 'local-address' => '', 'remote-address' => '', 'caller-id' => '', 'disabled' => 'false', 'comment' => 'pending:1 | val:30d | cust:Masud Enterprise | phone:01799-112233 | area:Station Para | by:admin | note:New Connection'),
            array('.id' => '*8', 'name' => 'jamal_old', 'password' => 'jamal111', 'service' => 'pppoe', 'profile' => '5Mbps-Home-500Tk', 'local-address' => '', 'remote-address' => '', 'caller-id' => 'B0:BE:76:12:34:08', 'disabled' => 'true', 'comment' => 'exp:' . date('Y-m-d H:i:s', $now - 4 * 86400) . ' | val:30d | cust:Jamal Hossain | phone:01833-998877 | area:Block-B South | by:admin | note:Expired Account'),
            array('.id' => '*9', 'name' => 'rafiq_due', 'password' => 'rafiq222', 'service' => 'pppoe', 'profile' => '10Mbps-Family-800Tk', 'local-address' => '', 'remote-address' => '', 'caller-id' => '74:DA:38:55:66:09', 'disabled' => 'true', 'comment' => 'exp:' . date('Y-m-d H:i:s', $now + 8 * 86400) . ' | val:30d | cust:Rafiqul Islam | phone:01715-009988 | area:Block-B South | by:admin | note:Bill Due Hold')
        );
    }

    protected function getDefaultPppoeActive() {
        return array(
            array('.id' => '*1', 'name' => 'rahim_fiber', 'service' => 'pppoe', 'caller-id' => '00:1A:2B:3C:4D:01', 'address' => '10.10.20.11', 'uptime' => '3d06:42:18', 'encoding' => '', 'session-id' => '0x81000001'),
            array('.id' => '*2', 'name' => 'karim_net', 'service' => 'pppoe', 'caller-id' => 'C8:3A:35:91:20:02', 'address' => '10.10.20.12', 'uptime' => '1d14:25:09', 'encoding' => '', 'session-id' => '0x81000002'),
            array('.id' => '*3', 'name' => 'tanvir_gaming', 'service' => 'pppoe', 'caller-id' => '50:C7:BF:44:18:03', 'address' => '10.10.20.14', 'uptime' => '18:51:34', 'encoding' => '', 'session-id' => '0x81000003'),
            array('.id' => '*4', 'name' => 'skyline_office', 'service' => 'pppoe', 'caller-id' => 'D8:07:B6:72:A1:04', 'address' => '10.10.20.18', 'uptime' => '4d09:15:52', 'encoding' => '', 'session-id' => '0x81000004'),
            array('.id' => '*5', 'name' => 'sumon_home', 'service' => 'pppoe', 'caller-id' => 'E4:F0:42:19:C3:05', 'address' => '10.10.20.21', 'uptime' => '07:33:11', 'encoding' => '', 'session-id' => '0x81000005')
        );
    }

    protected function getDefaultLogs() {
        $now = time();
        return array(
            array('.id' => '*1', 'time' => date('H:i:s', $now - 3600), 'topics' => 'system,info', 'message' => 'Virtual RouterOS initialized in demo simulation mode'),
            array('.id' => '*2', 'time' => date('H:i:s', $now - 3000), 'topics' => 'hotspot,info,debug', 'message' => '->:48:8F:5A:11:22:33:test01 logged in'),
            array('.id' => '*3', 'time' => date('H:i:s', $now - 2400), 'topics' => 'dhcp,info', 'message' => 'dhcp1 assigned 192.168.10.45 to 48:8F:5A:11:22:33'),
            array('.id' => '*4', 'time' => date('H:i:s', $now - 1800), 'topics' => 'pppoe,info', 'message' => 'PPPoE connection established from 00:1A:2B:3C:4D:01'),
            array('.id' => '*5', 'time' => date('H:i:s', $now - 1795), 'topics' => 'pppoe,ppp,info', 'message' => '<pppoe-rahim_fiber>: authenticated, assigned IP 10.10.20.11'),
            array('.id' => '*6', 'time' => date('H:i:s', $now - 1400), 'topics' => 'pppoe,ppp,error', 'message' => 'user jamal_old authentication failed: user is disabled (B0:BE:76:12:34:08)'),
            array('.id' => '*7', 'time' => date('H:i:s', $now - 1100), 'topics' => 'pppoe,ppp,error', 'message' => 'user rafiq_due authentication failed: user is disabled (74:DA:38:55:66:09)'),
            array('.id' => '*8', 'time' => date('H:i:s', $now - 850), 'topics' => 'pppoe,ppp,error', 'message' => 'user tanvir_gaming authentication failed - caller-id mismatch from AA:BB:CC:11:22:33'),
            array('.id' => '*9', 'time' => date('H:i:s', $now - 640), 'topics' => 'pppoe,ppp,error', 'message' => 'user unknown_cpe authentication failed'),
            array('.id' => '*10', 'time' => date('H:i:s', $now - 420), 'topics' => 'pppoe,ppp,info', 'message' => '<pppoe-karim_net>: authenticated, assigned IP 10.10.20.12'),
            array('.id' => '*11', 'time' => date('H:i:s', $now - 260), 'topics' => 'pppoe,ppp,info', 'message' => '<pppoe-nadia_student>: terminating... - peer is not responding'),
            array('.id' => '*12', 'time' => date('H:i:s', $now - 120), 'topics' => 'pppoe,ppp,info', 'message' => 'sumon_home logged in, 10.10.20.21 from E4:F0:42:19:C3:05'),
            array('.id' => '*13', 'time' => date('H:i:s', $now - 30), 'topics' => 'system,info', 'message' => 'device status: healthy, zero packet loss')
        );
    }

    protected function loadData() {
        if (file_exists($this->dataFile)) {
            $json = @file_get_contents($this->dataFile);
            $parsed = @json_decode($json, true);
            if (is_array($parsed) && isset($parsed['resource'])) {
                $needsUpgrade = false;
                if (empty($parsed['pppoe_secrets']) || (count($parsed['pppoe_secrets']) <= 3 && isset($parsed['pppoe_secrets'][0]['name']) && $parsed['pppoe_secrets'][0]['name'] === 'ppp_test01')) {
                    $parsed['pppoe_profiles'] = $this->getDefaultPppoeProfiles();
                    $parsed['pppoe_secrets'] = $this->getDefaultPppoeSecrets();
                    $parsed['pppoe_active'] = $this->getDefaultPppoeActive();
                    $needsUpgrade = true;
                }
                $hasPppoeDiagLog = false;
                if (!empty($parsed['logs']) && is_array($parsed['logs'])) {
                    foreach ($parsed['logs'] as $lr) {
                        if (isset($lr['topics']) && strpos((string)$lr['topics'], 'pppoe,ppp,error') !== false) {
                            $hasPppoeDiagLog = true;
                            break;
                        }
                    }
                }
                if (empty($parsed['logs']) || !$hasPppoeDiagLog) {
                    $parsed['logs'] = $this->getDefaultLogs();
                    $needsUpgrade = true;
                }
                $this->data = $parsed;
                if ($needsUpgrade) {
                    $this->saveData();
                }
                return;
            }
        }
        $this->data = $this->getInitialState();
        $this->saveData();
    }

    protected function saveData() {
        @file_put_contents($this->dataFile, json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    public function execute($command, $params = array()) {
        $cmd = trim((string)$command);
        $normCmd = strtolower(str_replace(' ', '', $cmd));

        // 1. System Resources
        if ($normCmd === '/system/resource/print') {
            $res = $this->data['resource'];
            // Randomize cpu load slightly for realism
            $res['cpu-load'] = rand(5, 18);
            return array($res);
        }

        // 2. System Routerboard
        if ($normCmd === '/system/routerboard/print') {
            return array($this->data['routerboard']);
        }

        // 3. System Identity
        if ($normCmd === '/system/identity/print') {
            return array(array('name' => $this->data['identity']));
        }

        // 4. System Clock
        if ($normCmd === '/system/clock/print') {
            return array(array(
                'time' => date('H:i:s'),
                'date' => strtolower(date('M/d/Y')),
                'time-zone-name' => 'Asia/Dhaka',
                'gmt-offset' => '+06:00'
            ));
        }

        // 4b. RouterOS API /ping (Used by Ubiquiti / Radio Link & AP monitoring)
        if ($normCmd === '/ping') {
            $addr = isset($params['address']) ? trim((string)$params['address']) : '';
            $cnt = isset($params['count']) ? max(1, min(10, (int)$params['count'])) : 3;
            if ($addr === '' || filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                return array(array('status' => 'invalid value for argument address', 'sent' => '0', 'received' => '0', 'packet-loss' => '100'));
            }
            $offlineIps = (isset($this->data['offline_ips']) && is_array($this->data['offline_ips'])) ? $this->data['offline_ips'] : array();
            $octets = explode('.', $addr);
            $lastOctet = isset($octets[3]) ? (int)$octets[3] : 0;
            $isTimeout = in_array($addr, $offlineIps, true)
                || strpos($addr, '192.0.2.') === 0
                || strpos($addr, '10.255.255.') === 0
                || ($lastOctet >= 250 && $lastOctet <= 254);

            $rows = array();
            if ($isTimeout) {
                for ($i = 0; $i < $cnt; $i++) {
                    $rows[] = array(
                        'seq' => (string)$i,
                        'host' => $addr,
                        'status' => 'timeout',
                        'sent' => (string)$cnt,
                        'received' => '0',
                        'packet-loss' => '100',
                    );
                }
                return $rows;
            }
            $hash = crc32($addr);
            $baseMs = 2 + ($hash % 12);
            for ($i = 0; $i < $cnt; $i++) {
                $ms = $baseMs + ($i % 2);
                $rows[] = array(
                    'seq' => (string)$i,
                    'host' => $addr,
                    'size' => '56',
                    'ttl' => '64',
                    'time' => $ms . 'ms',
                    'sent' => (string)$cnt,
                    'received' => (string)$cnt,
                    'packet-loss' => '0',
                    'avg-rtt' => $baseMs . 'ms',
                );
            }
            return $rows;
        }

        // 4c. RouterOS API /ip/neighbor/print (Ubiquiti & MikroTik L2 Discovery / CDP / LLDP)
        if ($normCmd === '/ip/neighbor/print') {
            return array(
                array('.id' => '*N1', 'address' => '192.168.10.205', 'address4' => '192.168.10.205', 'mac-address' => '74:83:C2:10:20:05', 'platform' => 'Ubiquiti', 'board' => 'LiteBeam 5AC Gen2', 'version' => 'WA.ar934x.v8.7.11.46469.220201.1818', 'uptime' => '4d12h15m30s'),
                array('.id' => '*N2', 'address' => '192.168.10.209', 'address4' => '192.168.10.209', 'mac-address' => 'F0:9F:C2:10:20:09', 'platform' => 'Ubiquiti', 'board' => 'Rocket 5AC Prism', 'version' => 'XC.qca955x.v8.7.12.47110.220512.1422', 'uptime' => '1w2d06h10m00s'),
                array('.id' => '*N3', 'address' => '192.168.10.210', 'address4' => '192.168.10.210', 'mac-address' => '24:5A:4C:10:20:10', 'platform' => 'Ubiquiti', 'board' => 'PowerBeam 5AC 500', 'version' => 'WA.v8.7.5', 'uptime' => '3d05h20m10s'),
            );
        }

        // 4c2. RouterOS API /ip/arp/print (MAC addresses for Ubiquiti, TP-Link, MikroTik, Ruijie APs)
        if ($normCmd === '/ip/arp/print') {
            return array(
                array('.id' => '*A1', 'address' => '192.168.10.20', 'mac-address' => '74:83:C2:10:20:01', 'interface' => 'bridge1'),
                array('.id' => '*A2', 'address' => '192.168.10.21', 'mac-address' => '68:D7:9A:10:21:02', 'interface' => 'bridge1'),
                array('.id' => '*A3', 'address' => '192.168.10.22', 'mac-address' => '50:C7:BF:10:22:03', 'interface' => 'bridge1'),
                array('.id' => '*A4', 'address' => '192.168.10.25', 'mac-address' => 'B8:69:F4:10:25:04', 'interface' => 'bridge1'),
                array('.id' => '*A5', 'address' => '192.168.10.30', 'mac-address' => 'C0:06:C3:10:30:05', 'interface' => 'bridge1'),
                array('.id' => '*A6', 'address' => '192.168.10.205', 'mac-address' => '74:83:C2:10:20:05', 'interface' => 'bridge1'),
                array('.id' => '*A7', 'address' => '192.168.10.209', 'mac-address' => 'F0:9F:C2:10:20:09', 'interface' => 'bridge1'),
                array('.id' => '*A8', 'address' => '192.168.10.210', 'mac-address' => '24:5A:4C:10:20:10', 'interface' => 'bridge1'),
                array('.id' => '*A9', 'address' => '192.168.10.211', 'mac-address' => '74:83:C2:10:20:11', 'interface' => 'bridge1'),
                array('.id' => '*AA', 'address' => '192.168.10.212', 'mac-address' => 'B4:FB:E4:10:20:12', 'interface' => 'bridge1'),
            );
        }

        // 4d. RouterOS API /tool/snmp-get & /tool/snmp-walk (Ubiquiti airOS & Multi-Vendor SNMP telemetry)
        if ($normCmd === '/tool/snmp-get' || $normCmd === '/tool/snmp-walk') {
            $addr = isset($params['address']) ? trim((string)$params['address']) : '';
            $comm = isset($params['community']) ? trim((string)$params['community']) : '';
            $oid = isset($params['oid']) ? ltrim(trim((string)$params['oid']), '.') : '';
            if ($addr === '' || filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                return array();
            }
            $octets = explode('.', $addr);
            $lastOctet = isset($octets[3]) ? (int)$octets[3] : 0;
            $offlineIps = (isset($this->data['offline_ips']) && is_array($this->data['offline_ips'])) ? $this->data['offline_ips'] : array();
            if (in_array($addr, $offlineIps, true) || strpos($addr, '192.0.2.') === 0 || strpos($addr, '10.255.255.') === 0 || ($lastOctet >= 250 && $lastOctet <= 254)) {
                return array();
            }
            if ($comm !== '115511' && $comm !== 'public') {
                return array();
            }

            $partialOnly = (substr($addr, -4) === '.212');
            $isApMode = (substr($addr, -4) === '.209' || substr($addr, -4) === '.211');
            $model = $isApMode ? 'Rocket 5AC Prism' : ($partialOnly ? 'NanoStation M5' : 'LiteBeam 5AC Gen2');
            $fw = $isApMode ? 'XC.qca955x.v8.7.12' : ($partialOnly ? 'XW.ar934x.v6.3.6' : 'WA.ar934x.v8.7.11');

            $oidTable = array(
                '1.3.6.1.2.1.1.3.0' => array('type' => 'timeticks', 'value' => '41825400'),
                '1.3.6.1.2.1.1.1.0' => array('type' => 'octet-string', 'value' => 'Linux 3.10.14 Ubiquiti ' . $model . ' ' . $fw),
                '1.3.6.1.2.1.1.5.0' => array('type' => 'octet-string', 'value' => 'UBNT-' . substr($addr, strrpos($addr, '.') + 1)),
                '1.2.840.10036.3.1.2.1.3.5' => array('type' => 'octet-string', 'value' => $model),
                '1.2.840.10036.3.1.2.1.4.5' => array('type' => 'octet-string', 'value' => $fw),
                '1.3.6.1.4.1.41112.1.4.1.1.2.1' => array('type' => 'integer', 'value' => $isApMode ? '2' : '1'),
                '1.3.6.1.4.1.41112.1.4.1.1.4.1' => array('type' => 'integer', 'value' => $partialOnly ? '5745' : '5520'),
                '1.3.6.1.4.1.41112.1.4.1.1.6.1' => array('type' => 'integer', 'value' => '23'),
                '1.3.6.1.4.1.41112.1.4.1.1.7.1' => array('type' => 'integer', 'value' => '3400'),
                '1.3.6.1.4.1.41112.1.4.5.1.2.1' => array('type' => 'octet-string', 'value' => 'NGW-BACKHAUL-5G'),
                '1.3.6.1.4.1.41112.1.4.5.1.5.1' => array('type' => 'integer', 'value' => '-54'),
                '1.3.6.1.4.1.41112.1.4.5.1.6.1' => array('type' => 'integer', 'value' => '38'),
                '1.3.6.1.4.1.41112.1.4.5.1.7.1' => array('type' => 'integer', 'value' => '991'),
                '1.3.6.1.4.1.41112.1.4.5.1.8.1' => array('type' => 'integer', 'value' => '-92'),
                '1.3.6.1.4.1.41112.1.4.5.1.9.1' => array('type' => 'integer', 'value' => '390000000'),
                '1.3.6.1.4.1.41112.1.4.5.1.10.1' => array('type' => 'integer', 'value' => '351000000'),
                '1.3.6.1.4.1.41112.1.4.5.1.11.1' => array('type' => 'octet-string', 'value' => 'WPA2-AES'),
                '1.3.6.1.4.1.41112.1.4.5.1.14.1' => array('type' => 'integer', 'value' => '40'),
                '1.3.6.1.4.1.41112.1.4.5.1.15.1' => array('type' => 'integer', 'value' => $isApMode ? '2' : '1'),
                '1.3.6.1.2.1.2.2.1.5.2' => array('type' => 'gauge', 'value' => '1000000000'),
                '1.3.6.1.2.1.2.2.1.10.2' => array('type' => 'counter', 'value' => '1485291048'),
                '1.3.6.1.2.1.2.2.1.16.2' => array('type' => 'counter', 'value' => '3920148201'),
                '1.3.6.1.2.1.2.2.1.14.2' => array('type' => 'counter', 'value' => '0'),
                '1.3.6.1.2.1.2.2.1.20.2' => array('type' => 'counter', 'value' => '2'),
            );
            if (!$partialOnly) {
                $oidTable['1.3.6.1.4.1.10002.1.1.1.4.2.1.3.1'] = array('type' => 'integer', 'value' => '18');
                $oidTable['1.3.6.1.4.1.10002.1.1.1.1.1.0'] = array('type' => 'integer', 'value' => '65536');
                $oidTable['1.3.6.1.4.1.10002.1.1.1.1.2.0'] = array('type' => 'integer', 'value' => '38010');
            }

            if ($normCmd === '/tool/snmp-get') {
                if (isset($oidTable[$oid])) {
                    return array(array('oid' => $oid, 'type' => $oidTable[$oid]['type'], 'value' => $oidTable[$oid]['value']));
                }
                return array();
            }

            if ($oid === '1.3.6.1.2.1.2.2.1.2') {
                return array(
                    array('oid' => '1.3.6.1.2.1.2.2.1.2.1', 'type' => 'octet-string', 'value' => 'lo'),
                    array('oid' => '1.3.6.1.2.1.2.2.1.2.2', 'type' => 'octet-string', 'value' => 'eth0'),
                );
            }
            $staCols = array(
                '1.3.6.1.4.1.41112.1.4.7.1.15' => array(
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.15.1.1', 'type' => 'timeticks', 'value' => '18420000'),
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.15.1.2', 'type' => 'timeticks', 'value' => '9640000'),
                ),
                '1.3.6.1.4.1.41112.1.4.7.1.1' => array(
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.1.1.1', 'type' => 'octet-string', 'value' => '74:83:C2:AA:BB:01'),
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.1.1.2', 'type' => 'octet-string', 'value' => '74:83:C2:AA:BB:02'),
                ),
                '1.3.6.1.4.1.41112.1.4.7.1.3' => array(
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.3.1.1', 'type' => 'integer', 'value' => '-54'),
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.3.1.2', 'type' => 'integer', 'value' => '-59'),
                ),
                '1.3.6.1.4.1.41112.1.4.7.1.4' => array(
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.4.1.1', 'type' => 'integer', 'value' => '-92'),
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.4.1.2', 'type' => 'integer', 'value' => '-91'),
                ),
                '1.3.6.1.4.1.41112.1.4.7.1.5' => array(
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.5.1.1', 'type' => 'integer', 'value' => '3400'),
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.5.1.2', 'type' => 'integer', 'value' => '5100'),
                ),
                '1.3.6.1.4.1.41112.1.4.7.1.10' => array(
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.10.1.1', 'type' => 'ipaddress', 'value' => '192.168.10.205'),
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.10.1.2', 'type' => 'ipaddress', 'value' => '192.168.10.210'),
                ),
                '1.3.6.1.4.1.41112.1.4.7.1.11' => array(
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.11.1.1', 'type' => 'integer', 'value' => '390000000'),
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.11.1.2', 'type' => 'integer', 'value' => '312000000'),
                ),
                '1.3.6.1.4.1.41112.1.4.7.1.12' => array(
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.12.1.1', 'type' => 'integer', 'value' => '351000000'),
                    array('oid' => '1.3.6.1.4.1.41112.1.4.7.1.12.1.2', 'type' => 'integer', 'value' => '292000000'),
                ),
            );
            if (isset($staCols[$oid])) {
                return $isApMode ? $staCols[$oid] : array($staCols[$oid][0]);
            }
            return array();
        }

        // 5. Traffic Monitor
        if (strpos($normCmd, '/interface/monitor-traffic') !== false) {
            $rawIface = isset($params['interface']) ? (string)$params['interface'] : 'ether1-WAN';
            $ifaces = array_values(array_filter(array_map('trim', explode(',', $rawIface)), function($v) { return $v !== ''; }));
            if (empty($ifaces)) $ifaces = array('ether1-WAN');
            $rows = array();
            foreach ($ifaces as $idx => $ifName) {
                $scale = max(0.2, 1 - ($idx * 0.18));
                $lowName = strtolower($ifName);
                $isUserOrLan = (substr($lowName, 0, 1) === '<' || strpos($lowName, 'lan') !== false || strpos($lowName, 'bridge') !== false || strpos($lowName, 'out') !== false || strpos($lowName, 'olt') !== false || strpos($lowName, 'pppoe') !== false);
                $highRate = (int)round(rand(5200000, 14500000) * $scale);
                $lowRate = (int)round(rand(700000, 3200000) * $scale);
                $highPps = max(80, (int)round(rand(650, 1500) * $scale));
                $lowPps = max(35, (int)round(rand(180, 520) * $scale));
                // On LAN/Out or user tunnel interfaces, router TX = Download (higher); on WAN, router RX = Download (higher)
                $rx = $isUserOrLan ? $lowRate : $highRate;
                $tx = $isUserOrLan ? $highRate : $lowRate;
                $rxPps = $isUserOrLan ? $lowPps : $highPps;
                $txPps = $isUserOrLan ? $highPps : $lowPps;
                $rows[] = array(
                    'name' => $ifName,
                    'rx-bits-per-second' => (string)$rx,
                    'tx-bits-per-second' => (string)$tx,
                    'rx-packets-per-second' => (string)$rxPps,
                    'tx-packets-per-second' => (string)$txPps
                );
            }
            return $rows;
        }

        // 6. Interfaces & Physical Ethernet / Bridge Topology
        if ($normCmd === '/interface/print') {
            $now = microtime(true);
            $out = array();
            foreach ($this->data['interfaces'] as $idx => $ifRow) {
                $isUp = isset($ifRow['running']) && ($ifRow['running'] === 'true' || $ifRow['running'] === true);
                if ($isUp) {
                    $lowName = strtolower((string)($ifRow['name'] ?? ''));
                    $isLanOut = (strpos($lowName, 'lan') !== false || strpos($lowName, 'bridge') !== false);
                    $highRate = max(350000, 1850000 - ($idx * 280000));
                    $lowRate = max(120000, 650000 - ($idx * 110000));
                    $baseRateRx = $isLanOut ? $lowRate : $highRate;
                    $baseRateTx = $isLanOut ? $highRate : $lowRate;
                    $ifRow['rx-byte'] = (string)round($now * $baseRateRx);
                    $ifRow['tx-byte'] = (string)round($now * $baseRateTx);
                } else {
                    $ifRow['rx-byte'] = '0';
                    $ifRow['tx-byte'] = '0';
                }
                $out[] = $ifRow;
            }
            return $out;
        }

        if ($normCmd === '/interface/ethernet/print') {
            $out = array();
            foreach ($this->data['interfaces'] as $ifRow) {
                $tp = strtolower((string)($ifRow['type'] ?? ''));
                if (preg_match('/^(ether|ethernet|sfp|qsfp|combo)/i', $tp)) {
                    $out[] = $ifRow;
                }
            }
            return $out;
        }

        if ($normCmd === '/interface/bridge/port/print') {
            $out = array();
            foreach ($this->data['interfaces'] as $ifRow) {
                $nm = (string)($ifRow['name'] ?? '');
                if (stripos($nm, 'lan') !== false || stripos($nm, 'wlan') !== false) {
                    $out[] = array('.id' => '*' . (count($out) + 1), 'interface' => $nm, 'bridge' => 'bridge1', 'disabled' => 'false');
                }
            }
            return $out;
        }

        if ($normCmd === '/ip/route/print') {
            return array(
                array('.id' => '*1', 'dst-address' => '0.0.0.0/0', 'gateway' => '192.168.1.1%ether1-WAN', 'immediate-gw' => '192.168.1.1%ether1-WAN', 'active' => 'true')
            );
        }

        // 7. IP Pools
        if ($normCmd === '/ip/pool/print') {
            return $this->data['pools'];
        }

        // 8. Hotspot Server / Profiles / Users / Active / Hosts / Bindings
        if ($normCmd === '/ip/hotspot/print') {
            return $this->data['hotspot_servers'];
        }

        if ($normCmd === '/ip/hotspot/user/profile/print') {
            return $this->filterArray($this->data['hotspot_profiles'], $params);
        }

        if ($normCmd === '/ip/hotspot/user/profile/add') {
            $new = $params;
            $new['.id'] = '*' . strtoupper(dechex(rand(100, 9999)));
            $this->data['hotspot_profiles'][] = $new;
            $this->saveData();
            return array(array('ret' => $new['.id']));
        }

        if ($normCmd === '/ip/hotspot/user/profile/set') {
            $id = isset($params['.id']) ? $params['.id'] : '';
            foreach ($this->data['hotspot_profiles'] as &$pr) {
                if ($pr['.id'] === $id || (isset($params['numbers']) && $pr['.id'] === $params['numbers'])) {
                    foreach ($params as $k => $v) {
                        if ($k !== '.id' && $k !== 'numbers') $pr[$k] = $v;
                    }
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ip/hotspot/user/profile/remove') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $this->data['hotspot_profiles'] = array_values(array_filter($this->data['hotspot_profiles'], function($item) use ($id) {
                return $item['.id'] !== $id;
            }));
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ip/hotspot/user/print') {
            return $this->filterArray($this->data['hotspot_users'], $params);
        }

        if ($normCmd === '/ip/hotspot/user/add') {
            $new = $params;
            $new['.id'] = '*' . strtoupper(dechex(rand(100, 9999)));
            $new['uptime'] = '00:00:00';
            $new['bytes-in'] = '0';
            $new['bytes-out'] = '0';
            $new['disabled'] = isset($params['disabled']) ? $params['disabled'] : 'false';
            $this->data['hotspot_users'][] = $new;
            $this->saveData();
            return array(array('ret' => $new['.id']));
        }

        if ($normCmd === '/ip/hotspot/user/set') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            foreach ($this->data['hotspot_users'] as &$u) {
                if ($u['.id'] === $id || (isset($params['name']) && isset($u['name']) && $u['name'] === $params['name'])) {
                    foreach ($params as $k => $v) {
                        if ($k !== '.id' && $k !== 'numbers') $u[$k] = $v;
                    }
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ip/hotspot/user/remove') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $this->data['hotspot_users'] = array_values(array_filter($this->data['hotspot_users'], function($item) use ($id) {
                return $item['.id'] !== $id;
            }));
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ip/hotspot/user/reset-counters') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            foreach ($this->data['hotspot_users'] as &$u) {
                if ($u['.id'] === $id) {
                    $u['uptime'] = '00:00:00';
                    $u['bytes-in'] = '0';
                    $u['bytes-out'] = '0';
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ip/hotspot/active/print') {
            return $this->filterArray($this->data['hotspot_active'], $params);
        }

        if ($normCmd === '/ip/hotspot/active/login') {
            $uname = isset($params['user']) ? (string)$params['user'] : '';
            $mac = isset($params['mac-address']) ? (string)$params['mac-address'] : '';
            $ip = isset($params['ip']) ? (string)$params['ip'] : '192.168.10.99';
            if ($uname !== '') {
                $exists = false;
                foreach ($this->data['hotspot_active'] as $act) {
                    if (isset($act['user']) && $act['user'] === $uname) {
                        $exists = true;
                        break;
                    }
                }
                if (!$exists) {
                    $newAct = array(
                        '.id' => '*' . strtoupper(dechex(rand(100, 9999))),
                        'server' => 'hs-main',
                        'user' => $uname,
                        'address' => $ip,
                        'mac-address' => $mac,
                        'uptime' => '00:00:01',
                        'bytes-in' => '0',
                        'bytes-out' => '0',
                        'login-by' => 'cookie'
                    );
                    $this->data['hotspot_active'][] = $newAct;
                }
                if (!isset($this->data['hotspot_cookies']) || !is_array($this->data['hotspot_cookies'])) {
                    $this->data['hotspot_cookies'] = array();
                }
                $this->data['hotspot_cookies'][] = array(
                    '.id' => '*' . strtoupper(dechex(rand(100, 9999))),
                    'user' => $uname,
                    'mac-address' => $mac,
                    'expires-in' => '23:59:59'
                );
                $this->saveData();
            }
            return array();
        }

        if ($normCmd === '/ip/hotspot/profile/print') {
            return array(array('.id' => '*1', 'name' => 'hsprof1', 'login-by' => 'cookie,http-chap,http-pap,mac-cookie'));
        }

        if ($normCmd === '/ip/hotspot/profile/set') {
            return array();
        }

        if ($normCmd === '/ip/hotspot/active/remove') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $this->data['hotspot_active'] = array_values(array_filter($this->data['hotspot_active'], function($item) use ($id) {
                return $item['.id'] !== $id;
            }));
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ip/hotspot/host/print') {
            return $this->filterArray($this->data['hotspot_hosts'], $params);
        }

        if ($normCmd === '/ip/hotspot/ip-binding/print') {
            return $this->filterArray(isset($this->data['hotspot_bindings']) ? $this->data['hotspot_bindings'] : array(), $params);
        }

        if ($normCmd === '/ip/hotspot/ip-binding/add') {
            $new = $params;
            $new['.id'] = '*' . strtoupper(dechex(rand(100, 9999)));
            $new['disabled'] = isset($params['disabled']) ? $params['disabled'] : 'false';
            if (!isset($this->data['hotspot_bindings']) || !is_array($this->data['hotspot_bindings'])) {
                $this->data['hotspot_bindings'] = array();
            }
            $this->data['hotspot_bindings'][] = $new;
            $this->saveData();
            return array(array('ret' => $new['.id']));
        }

        if ($normCmd === '/ip/hotspot/ip-binding/set') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            if (isset($this->data['hotspot_bindings']) && is_array($this->data['hotspot_bindings'])) {
                foreach ($this->data['hotspot_bindings'] as &$b) {
                    if ($b['.id'] === $id) {
                        foreach ($params as $k => $v) {
                            if ($k !== '.id' && $k !== 'numbers') $b[$k] = $v;
                        }
                    }
                }
                $this->saveData();
            }
            return array();
        }

        if ($normCmd === '/ip/hotspot/ip-binding/remove') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            if (isset($this->data['hotspot_bindings']) && is_array($this->data['hotspot_bindings'])) {
                $this->data['hotspot_bindings'] = array_values(array_filter($this->data['hotspot_bindings'], function($item) use ($id) {
                    return $item['.id'] !== $id;
                }));
                $this->saveData();
            }
            return array();
        }

        if ($normCmd === '/ip/hotspot/cookie/print') {
            $cookies = isset($this->data['hotspot_cookies']) && is_array($this->data['hotspot_cookies']) ? $this->data['hotspot_cookies'] : array(
                array('.id' => '*1', 'user' => 'test01', 'mac-address' => '48:8F:5A:11:22:33', 'expires-in' => '22:36:15')
            );
            return $this->filterArray($cookies, $params);
        }

        // 9. PPPoE Profiles / Secrets / Active
        if ($normCmd === '/ppp/profile/print') {
            return $this->filterArray($this->data['pppoe_profiles'], $params);
        }

        if ($normCmd === '/ppp/profile/add') {
            if (array_key_exists('local-address', $params) && trim((string)$params['local-address']) === '') {
                unset($params['local-address']);
            }
            if (array_key_exists('remote-address', $params) && trim((string)$params['remote-address']) === '') {
                unset($params['remote-address']);
            }
            $new = $params;
            $new['.id'] = '*' . strtoupper(dechex(rand(100, 9999)));
            $this->data['pppoe_profiles'][] = $new;
            $this->saveData();
            return array(array('ret' => $new['.id']));
        }

        if ($normCmd === '/ppp/profile/set') {
            if (array_key_exists('local-address', $params) && trim((string)$params['local-address']) === '') {
                unset($params['local-address']);
            }
            if (array_key_exists('remote-address', $params) && trim((string)$params['remote-address']) === '') {
                unset($params['remote-address']);
            }
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            foreach ($this->data['pppoe_profiles'] as &$pr) {
                if ($pr['.id'] === $id) {
                    foreach ($params as $k => $v) {
                        if ($k !== '.id' && $k !== 'numbers') $pr[$k] = $v;
                    }
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ppp/profile/unset') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $vn = isset($params['value-name']) ? (string)$params['value-name'] : '';
            if ($id !== '' && $vn !== '') {
                foreach ($this->data['pppoe_profiles'] as &$pr) {
                    if ($pr['.id'] === $id) {
                        $pr[$vn] = '';
                    }
                }
                $this->saveData();
            }
            return array();
        }

        if ($normCmd === '/ppp/profile/remove') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $this->data['pppoe_profiles'] = array_values(array_filter($this->data['pppoe_profiles'], function($item) use ($id) {
                return $item['.id'] !== $id;
            }));
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ppp/secret/print') {
            return $this->filterArray($this->data['pppoe_secrets'], $params);
        }

        if ($normCmd === '/ppp/secret/add') {
            if (array_key_exists('local-address', $params) && trim((string)$params['local-address']) === '') {
                unset($params['local-address']);
            }
            if (array_key_exists('remote-address', $params) && trim((string)$params['remote-address']) === '') {
                unset($params['remote-address']);
            }
            $new = $params;
            $new['.id'] = '*' . strtoupper(dechex(rand(100, 9999)));
            $rawDis = isset($params['disabled']) ? strtolower((string)$params['disabled']) : 'false';
            $new['disabled'] = ($rawDis === 'yes' || $rawDis === 'true' || $rawDis === '1') ? 'true' : 'false';
            $this->data['pppoe_secrets'][] = $new;
            $this->saveData();
            return array(array('ret' => $new['.id']));
        }

        if ($normCmd === '/ppp/secret/set') {
            if (array_key_exists('local-address', $params) && trim((string)$params['local-address']) === '') {
                unset($params['local-address']);
            }
            if (array_key_exists('remote-address', $params) && trim((string)$params['remote-address']) === '') {
                unset($params['remote-address']);
            }
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            foreach ($this->data['pppoe_secrets'] as &$sec) {
                if ($sec['.id'] === $id || (isset($params['name']) && isset($sec['name']) && $sec['name'] === $params['name'])) {
                    foreach ($params as $k => $v) {
                        if ($k !== '.id' && $k !== 'numbers') {
                            if ($k === 'disabled') {
                                $lv = strtolower((string)$v);
                                $sec[$k] = ($lv === 'yes' || $lv === 'true' || $lv === '1') ? 'true' : 'false';
                            } else {
                                $sec[$k] = $v;
                            }
                        }
                    }
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ppp/secret/unset') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $vn = isset($params['value-name']) ? (string)$params['value-name'] : '';
            if ($id !== '' && $vn !== '') {
                foreach ($this->data['pppoe_secrets'] as &$sec) {
                    if ($sec['.id'] === $id) {
                        $sec[$vn] = '';
                    }
                }
                $this->saveData();
            }
            return array();
        }

        if ($normCmd === '/ppp/secret/remove') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $this->data['pppoe_secrets'] = array_values(array_filter($this->data['pppoe_secrets'], function($item) use ($id) {
                return $item['.id'] !== $id;
            }));
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ppp/secret/enable' || $normCmd === '/ppp/secret/disable') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $val = ($normCmd === '/ppp/secret/disable') ? 'true' : 'false';
            foreach ($this->data['pppoe_secrets'] as &$sec) {
                if ($sec['.id'] === $id) {
                    $sec['disabled'] = $val;
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ppp/active/print') {
            return $this->filterArray($this->data['pppoe_active'], $params);
        }

        if ($normCmd === '/ppp/active/remove') {
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $this->data['pppoe_active'] = array_values(array_filter($this->data['pppoe_active'], function($item) use ($id) {
                return $item['.id'] !== $id;
            }));
            $this->saveData();
            return array();
        }

        // 9b. Firewall NAT (for VPN Port Forwarding)
        if ($normCmd === '/ip/firewall/nat/print') {
            if (!isset($this->data['firewall_nat']) || !is_array($this->data['firewall_nat'])) {
                $this->data['firewall_nat'] = array();
            }
            return $this->filterArray($this->data['firewall_nat'], $params);
        }

        if ($normCmd === '/ip/firewall/nat/add') {
            if (!isset($this->data['firewall_nat']) || !is_array($this->data['firewall_nat'])) {
                $this->data['firewall_nat'] = array();
            }
            $new = $params;
            $new['.id'] = '*' . strtoupper(dechex(rand(100, 9999)));
            $new['disabled'] = (isset($params['disabled']) && ($params['disabled'] === 'yes' || $params['disabled'] === 'true')) ? 'true' : 'false';
            $this->data['firewall_nat'][] = $new;
            $this->saveData();
            return array(array('ret' => $new['.id']));
        }

        if ($normCmd === '/ip/firewall/nat/set') {
            if (!isset($this->data['firewall_nat']) || !is_array($this->data['firewall_nat'])) {
                $this->data['firewall_nat'] = array();
            }
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            foreach ($this->data['firewall_nat'] as &$rule) {
                if ($rule['.id'] === $id) {
                    foreach ($params as $k => $v) {
                        if ($k !== '.id' && $k !== 'numbers') {
                            if ($k === 'disabled') {
                                $rule[$k] = ($v === 'yes' || $v === 'true') ? 'true' : 'false';
                            } else {
                                $rule[$k] = $v;
                            }
                        }
                    }
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ip/firewall/nat/enable' || $normCmd === '/ip/firewall/nat/disable') {
            if (!isset($this->data['firewall_nat']) || !is_array($this->data['firewall_nat'])) {
                $this->data['firewall_nat'] = array();
            }
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $val = ($normCmd === '/ip/firewall/nat/disable') ? 'true' : 'false';
            foreach ($this->data['firewall_nat'] as &$rule) {
                if ($rule['.id'] === $id) {
                    $rule['disabled'] = $val;
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/ip/firewall/nat/remove') {
            if (!isset($this->data['firewall_nat']) || !is_array($this->data['firewall_nat'])) {
                $this->data['firewall_nat'] = array();
            }
            $id = isset($params['.id']) ? $params['.id'] : (isset($params['numbers']) ? $params['numbers'] : '');
            $this->data['firewall_nat'] = array_values(array_filter($this->data['firewall_nat'], function($item) use ($id) {
                return $item['.id'] !== $id;
            }));
            $this->saveData();
            return array();
        }

        // 10. Queue / Simple
        if ($normCmd === '/queue/simple/print') {
            $queues = isset($this->data['simple_queues']) && is_array($this->data['simple_queues'])
                ? $this->data['simple_queues']
                : array();
            if (!empty($this->data['hotspot_active']) && is_array($this->data['hotspot_active'])) {
                $nowF = microtime(true);
                foreach ($this->data['hotspot_active'] as $aIdx => $actRow) {
                    if (!is_array($actRow) || empty($actRow['user'])) continue;
                    $aUser = (string)$actRow['user'];
                    $aIp = isset($actRow['address']) ? (string)$actRow['address'] : '';
                    $wave = 0.55 + 0.45 * sin($nowF * 0.9 + ($aIdx * 1.3));
                    $dlBps = (int)round((1800000 + (($aIdx % 3) * 950000)) * $wave + rand(120000, 680000));
                    $ulBps = (int)round((520000 + (($aIdx % 3) * 260000)) * $wave + rand(45000, 210000));
                    $dlPps = max(18, (int)round($dlBps / 9500));
                    $ulPps = max(10, (int)round($ulBps / 8200));
                    $baseIn = isset($actRow['bytes-in']) ? (int)$actRow['bytes-in'] : 0;
                    $baseOut = isset($actRow['bytes-out']) ? (int)$actRow['bytes-out'] : 0;
                    $queues[] = array(
                        '.id' => '*FF' . ($aIdx + 1),
                        'name' => '<hotspot-' . $aUser . '>',
                        'target' => ($aIp !== '' ? ($aIp . '/32') : ''),
                        'max-limit' => '10M/10M',
                        'rate' => $ulBps . '/' . $dlBps,
                        'packet-rate' => $ulPps . '/' . $dlPps,
                        'bytes' => $baseIn . '/' . $baseOut,
                        'dynamic' => 'true',
                    );
                }
            }
            if (!empty($this->data['pppoe_active']) && is_array($this->data['pppoe_active'])) {
                $nowP = microtime(true);
                foreach ($this->data['pppoe_active'] as $pIdx => $pRow) {
                    if (!is_array($pRow) || empty($pRow['name'])) continue;
                    $pUser = (string)$pRow['name'];
                    $pIp = isset($pRow['address']) ? (string)$pRow['address'] : '';
                    $wave = 0.58 + 0.42 * sin($nowP * 0.85 + ($pIdx * 1.1));
                    $dlBps = (int)round((3200000 + (($pIdx % 4) * 1850000)) * $wave + rand(220000, 950000));
                    $ulBps = (int)round((850000 + (($pIdx % 4) * 420000)) * $wave + rand(75000, 320000));
                    $dlPps = max(25, (int)round($dlBps / 9200));
                    $ulPps = max(14, (int)round($ulBps / 8000));
                    $queues[] = array(
                        '.id' => '*FE' . ($pIdx + 1),
                        'name' => '<pppoe-' . $pUser . '>',
                        'target' => ($pIp !== '' ? ($pIp . '/32') : ''),
                        'max-limit' => '20M/20M',
                        'rate' => $ulBps . '/' . $dlBps,
                        'packet-rate' => $ulPps . '/' . $dlPps,
                        'bytes' => (45000000 * ($pIdx + 1)) . '/' . (210000000 * ($pIdx + 1)),
                        'dynamic' => 'true',
                    );
                }
            }
            return $this->filterArray($queues, $params);
        }

        // 11. Schedulers & Scripts
        if ($normCmd === '/system/scheduler/print') {
            return $this->filterArray($this->data['schedulers'], $params);
        }

        if ($normCmd === '/system/scheduler/add') {
            $new = $params;
            $new['.id'] = '*' . strtoupper(dechex(rand(100, 9999)));
            $this->data['schedulers'][] = $new;
            $this->saveData();
            return array(array('ret' => $new['.id']));
        }

        if ($normCmd === '/system/script/print') {
            return $this->filterArray($this->data['scripts'], $params);
        }

        if ($normCmd === '/system/script/add') {
            $new = $params;
            $new['.id'] = '*' . strtoupper(dechex(rand(100, 9999)));
            $this->data['scripts'][] = $new;
            $this->saveData();
            return array(array('ret' => $new['.id']));
        }

        if ($normCmd === '/system/script/set') {
            $id = isset($params['.id']) ? (string)$params['.id'] : (isset($params['numbers']) ? (string)$params['numbers'] : '');
            foreach ($this->data['scripts'] as &$sc) {
                if ((isset($sc['.id']) && $sc['.id'] === $id) || (isset($params['name']) && isset($sc['name']) && $sc['name'] === $params['name'])) {
                    foreach ($params as $k => $v) {
                        if ($k !== '.id' && $k !== 'numbers') {
                            $sc[$k] = $v;
                        }
                    }
                }
            }
            $this->saveData();
            return array();
        }

        if ($normCmd === '/system/script/remove') {
            $id = isset($params['.id']) ? (string)$params['.id'] : (isset($params['numbers']) ? (string)$params['numbers'] : '');
            $this->data['scripts'] = array_values(array_filter($this->data['scripts'], function ($item) use ($id) {
                return !isset($item['.id']) || $item['.id'] !== $id;
            }));
            $this->saveData();
            return array();
        }

        if ($normCmd === '/system/script/run') {
            $id = isset($params['.id']) ? (string)$params['.id'] : (isset($params['numbers']) ? (string)$params['numbers'] : '');
            foreach ($this->data['scripts'] as &$sc) {
                if (isset($sc['.id']) && $sc['.id'] === $id) {
                    $sc['run-count'] = (isset($sc['run-count']) ? (int)$sc['run-count'] : 0) + 1;
                    $sc['last-started'] = date('M/d/Y H:i:s');
                }
            }
            $this->saveData();
            return array();
        }

        // 12. Logs
        if ($normCmd === '/log/print') {
            return array_reverse($this->data['logs']);
        }

        // Default empty array for any unmatched commands
        return array();
    }

    protected function filterArray($items, $params) {
        if (!is_array($items) || empty($items)) return array();
        if (empty($params)) return $items;

        $filtered = array();
        foreach ($items as $item) {
            $match = true;
            foreach ($params as $k => $v) {
                if ($k[0] === '?') {
                    $prop = substr($k, 1);
                    if (!isset($item[$prop]) || (string)$item[$prop] !== (string)$v) {
                        $match = false;
                        break;
                    }
                } elseif ($k[0] === '~') {
                    $prop = substr($k, 1);
                    if (!isset($item[$prop]) || stripos((string)$item[$prop], (string)$v) === false) {
                        $match = false;
                        break;
                    }
                }
            }
            if ($match) {
                $filtered[] = $item;
            }
        }
        return $filtered;
    }
}
