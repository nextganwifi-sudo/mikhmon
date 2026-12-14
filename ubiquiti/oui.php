<?php
/**
 * Local MAC Address Normalization & OUI Vendor Lookup
 * Covers common ISP / WISP / Radio Link / Access Point / Router manufacturers
 * Zero external network calls (100% offline, O(1) hash lookup).
 */

if (!function_exists('ngwUbntNormalizeMac')) {
    function ngwUbntNormalizeMac(string $mac): string
    {
        $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', trim($mac)) ?? '');
        if (strlen($hex) !== 12) {
            return '';
        }
        return implode(':', str_split($hex, 2));
    }
}

if (!function_exists('ngwUbntGetOuiMap')) {
    function ngwUbntGetOuiMap(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }

        $vendors = [
            'Ubiquiti' => [
                '00156D', '002722', '0418D6', '18E829', '245A4C', '24A43C',
                '44D9E7', '687251', '68D79A', '70A741', '7483C2', '74ACB9',
                '784558', '788A20', '802AA8', '9C05D6', 'AC8BA9', 'B4FBE4',
                'D021F9', 'DC9FDB', 'E063DA', 'E43883', 'F09FC2', 'F492BF',
                'FCECDA', '1C6A1B', '28704E', '602232', '942A6F',
                'D8B370', '0C41E9', '1C0B8B', '58D61F',
            ],
            'MikroTik' => [
                '000C42', '085531', '18FD74', '2C4138', '2CC81B', '488F5A',
                '48A98A', '4C5E0C', '64D154', '6C3B6B', '744D28', '789A18',
                'B869F4', 'C4AD34', 'CC2DE0', 'D401C3', 'D4CA6D', 'DC2C6E',
                'E48D8C', 'F41E57', '04F41C', '1C40E8', '489A42',
            ],
            'TP-Link' => [
                '001D0F', '002127', '0023CD', '002586', '002719', '10FEED',
                '14CC20', '14CF92', '14EBB6', '18A6F7', '1C3BF3', '20DCE6',
                '242FD0', '2887BA', '30B5C2', '3460F9', '3C52A1', '40ED00',
                '482254', '50C7BF', '54AF97', '54E6FC', '5C628B', '5CA6E6',
                '6032B1', '60E327', '645601', '6466B3', '647002', '68FF7B',
                '6C5AB0', '704F57', '74DA88', '784476', '788CB5', '8416F9',
                '882593', '8C882B', '90F652', '940C6D', '98DAC4', '9CA2F4',
                'A0F3C1', 'A42BB0', 'A842A1', 'AC84C6', 'B04E26', 'B09575',
                'B0BE76', 'B4B024', 'BC4699', 'C006C3', 'C025E9', 'C46E1F',
                'C4E984', 'CC32E5', 'D46E0E', 'D807B6', 'D84732',
                'DC6279', 'E005C5', 'E4C32A', 'E848B8', 'E894F6', 'EC086B',
                'EC172F', 'F0A731', 'F4EC38', 'F4F26D', 'F81A67', 'F8D111',
            ],
            'Tenda' => [
                '0495E6', '0840F3', '44DF65', '500FF5',
                '58D56E', '8C210A', '94D9B3', 'A43E51', 'B40F3B', 'C83A35',
                'CC2D21', 'D83214', 'E865D4', 'EC2280', 'FC64BA',
            ],
            'Ruijie / Reyee' => [
                '00D0F8', '108286', '14144B', '14B2E5', '18D276', '28799A',
                '300D9E', '3871DE', '480E7D', '58696C', '706979', '800588',
                '8C6D50', 'B0A86E', 'C4B8B4', 'CC08FB', 'D45DDF', 'E0C377',
                'EC4118', 'F4D9C6',
            ],
            'Cambium' => [
                '000456', '58C17A', 'BC307E', 'D87D7F', 'E8F1B0',
            ],
            'Mimosa' => [
                '20B5C6', '80A589',
            ],
            'Cisco' => [
                '000142', '000C85', '001120', '001B0D', '0021A0', '002497',
                '0026CB', '003A98', '005054', '00D0BA', '18339D', '28940F',
                '346F90', '44D3CA', '500604', '58AC78', '64A0E7', '70CA9B',
                '84B517', 'A0F849', 'B0AA77', 'C84C75', 'D0C789', 'F02572',
                'F4CF42',
            ],
            'Huawei' => [
                '001882', '001E10', '00259E', '00464B', '00E0FC', '04C06F',
                '0819A6', '104780', '14B968', '1C1D67', '20F3A3', '2469A5',
                '286ED4', '34CDbe', '4846FB', '548998', '643E8C', '70723C',
                '78D752', '80FB06', '88E3AB', '9C28EF', 'AC853D', 'C85195',
                'D46AA8', 'E0247F', 'E468A3', 'F4559C', 'FC48EF',
            ],
            'D-Link' => [
                '00055D', '000D88', '001195', '001346', '0015E9', '00179A',
                '00195B', '001B11', '001CF0', '001E58', '002191', '0022B0',
                '002401', '00265A', '14D64D', '1C7EE5', '28107B', '340804',
                '5CD998', '78542E', '84C9B2', '9094E4', 'B8A386', 'BCAEC5',
                'C0A0BB', 'C8BE19', 'CCB255', 'F07D68', 'FC7516',
            ],
            'Netis' => [
                '048D38', '081078', '0C8268', '7C8BCA', '94FE22', 'E4BEED',
            ],
            'Mercusys' => [
                '1C61B4', '386B1C', '5C925E', '70037E', '9C5322', 'A81374',
                'C0C9E3', 'D076E7', 'E4C32A', 'EC888F',
            ],
            'Cudy' => [
                '80AFCA', '848C8D', '8C79F5', 'D4F98D',
            ],
            'Totolink' => [
                '0495E6', '784476', 'F42853', 'FC7516',
            ],
            'ASUS' => [
                '000C6E', '00112F', '0013D4', '0015F2', '001731', '001BFC',
                '001D60', '002215', '00248C', '002618', '049226', '08606E',
                '10BF48', '14DDA9', '1C872C', '2C4D54', '2CFDA1', '305A3A',
                '382C4A', '40167E', '50465D', '54A050', '6045CB', '704D7B',
                '74D02B', '88D7F6', '9C5C8E', 'AC220B', 'B06EBF', 'BC5FF4',
                'D017C2', 'E03F49', 'F07959', 'F46D04',
            ],
            'Netgear' => [
                '00095B', '000FB5', '00146C', '00184D', '001B2F', '001E2A',
                '001F33', '00223F', '0024B2', '0026F2', '08BD43', '100D7F',
                '204E7F', '28C68E', '2CB05D', '30469A', '4494FC', '4C60DE',
                '6CB0CE', '841B5E', 'A021B7', 'A42B8C', 'B07FB9', 'C03F0E',
                'C43DC7', 'E0469A', 'E4F4C6',
            ],
            'ZTE' => [
                '0019C6', '001E73', '002293', '002512', '0026ED', '146080',
                '2C957F', '344DEA', '4C09B4', '5422F8', '681AB2', '749781',
                '84742A', '94A7B7', 'B49842', 'C864C7', 'DC028E', 'F8DF15',
            ],
            'BDCOM' => [
                '001B67', '00E00F', '847973', 'FCFAFB',
            ],
            'V-SOL' => [
                '48B423', '60A4B7', 'C0B101', 'D8D866',
            ],
            'Grandstream' => [
                '000B82', 'C074AD', 'EC74D7',
            ],
            'Aruba / HPE' => [
                '000B86', '001A1E', '00246C', '186472', '204C03', '24DE9A',
                '40E3D6', '6CF37F', '808DB7', '9C1C12', 'ACA31E', 'B45D50',
                'D8C7C8', 'F05C19',
            ],
            'Ruckus' => [
                '001392', '001F41', '00227F', '002482', '0025C4', '187C0B',
                '24C9A1', '2CC5D3', '589396', '689234', '74911A', '84183A',
                'C0C520', 'C4108A', 'D4684D', 'EC58EA', 'F0B052',
            ],
            'Juniper' => [
                '000585', '0010DB', '00121E', '0014F6', '0017CB', '0019E2',
                '001BC0', '001DB5', '001F12', '002159', '002283', '00239C',
                '0024DC', '002688', '288A1C', '3C6104', '54E032', '648788',
                '84B59C', 'A8D0E5', 'B0A86E', 'DC38E1', 'F4B52F',
            ],
            'Hikvision' => [
                '1868CB', '2857BE', '4419B6', '4C1F86', '54C415', '64DB8B',
                '80F5AE', 'A41437', 'BCAD28', 'C056E3', 'C42F90', 'E0CA94',
            ],
            'Dahua' => [
                '14A78B', '38AF29', '3CEF8C', '4C11BF', '6C1C71', '9002A9',
                'A0BD1D', 'BC325F', 'E0508B',
            ],
            'FiberHome' => [
                '000AC2', '08107A', '2008ED', '4C1B86', '786559', '8C7967',
                'B0B2DC', 'DC9B9C', 'E47E66',
            ],
            'Intel' => [
                '0002B3', '000347', '000423', '0007E9', '000E0C', '001302',
                '001517', '001B21', '001E67', '00215C', '3C970E', '6805CA',
                'A0369F', 'B49691',
            ],
            'Realtek' => [
                '00E04C', '525400', '74DA38',
            ],
            'Espressif' => [
                '18FE34', '240AC4', '30AEA4', '3C71BF', '5CCF7F', '84F3EB',
                'A4CF12', 'BCFF4D', 'CC50E3', 'DC4F22', 'ECFABc',
            ],
        ];

        $map = [];
        foreach ($vendors as $vendorName => $prefixes) {
            foreach ($prefixes as $prefix) {
                $clean = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $prefix) ?? '');
                if (strlen($clean) === 6 && !isset($map[$clean])) {
                    $map[$clean] = $vendorName;
                }
            }
        }
        return $map;
    }
}

if (!function_exists('ngwUbntLookupMacVendor')) {
    function ngwUbntLookupMacVendor(string $mac): string
    {
        $norm = ngwUbntNormalizeMac($mac);
        if ($norm === '') {
            return '';
        }
        $prefix = substr(str_replace(':', '', $norm), 0, 6);
        $map = ngwUbntGetOuiMap();
        return $map[$prefix] ?? '';
    }
}

if (!function_exists('ngwUbntDetectVendorFromText')) {
    /**
     * Detect vendor name from SNMP sysDescr / neighbor platform / model text.
     */
    function ngwUbntDetectVendorFromText(string $text): string
    {
        $t = strtolower(trim($text));
        if ($t === '') {
            return '';
        }
        $patterns = [
            'Ubiquiti' => ['ubiquiti', 'ubnt', 'airmax', 'airos', 'nanostation', 'litebeam', 'powerbeam', 'rocket', 'nanobeam', 'prism', 'unifi', 'airfiber', 'edgeos'],
            'MikroTik' => ['mikrotik', 'routeros', 'routerboard', 'ccr', 'rb750', 'rb4011', 'rb5009', 'hap ', 'cap ', 'lhg', 'sxt', 'disc ', 'hex'],
            'TP-Link' => ['tp-link', 'tplink', 'omada', 'eap', 'pharos', 'cpe210', 'cpe510', 'archer', 'tl-wr', 'tl-wa', 'deco'],
            'Tenda' => ['tenda', 'o3 ', 'o6 ', 'o9 ', 'ac10', 'f3 ', 'n301'],
            'Ruijie / Reyee' => ['ruijie', 'reyee', 'rg-rap', 'rg-est', 'rg-ew', 'rg-eg'],
            'Cambium' => ['cambium', 'epmp', 'cnpilot', 'cnmatrix', 'ptp '],
            'Mimosa' => ['mimosa', 'c5x', 'b5c', 'a5c'],
            'Cisco' => ['cisco', 'ios ', 'aironet', 'catalyst', 'meraki'],
            'Huawei' => ['huawei', 'vrp', 'airEngine', 'echolife'],
            'D-Link' => ['d-link', 'dlink', 'dap-', 'dir-'],
            'Netis' => ['netis'],
            'Mercusys' => ['mercusys'],
            'Cudy' => ['cudy'],
            'Totolink' => ['totolink'],
            'ASUS' => ['asus', 'rt-ax', 'rt-ac'],
            'Netgear' => ['netgear', 'orbi', 'wax'],
            'ZTE' => ['zte', 'zxhn'],
            'BDCOM' => ['bdcom'],
            'V-SOL' => ['v-sol', 'vsol'],
            'Grandstream' => ['grandstream', 'gwn'],
            'Aruba / HPE' => ['aruba', 'arubaos', 'hewlett'],
            'Ruckus' => ['ruckus', 'unleashed', 'zoneflex'],
            'Juniper' => ['juniper', 'junos'],
            'Hikvision' => ['hikvision'],
            'Dahua' => ['dahua'],
        ];
        foreach ($patterns as $vendor => $keywords) {
            foreach ($keywords as $kw) {
                if (strpos($t, strtolower($kw)) !== false) {
                    return $vendor;
                }
            }
        }
        return '';
    }
}
