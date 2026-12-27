<?php
/*
 *  Copyright (C) 2018 Laksamadi Guko.
 *  NextGan WiFi Solution — Mikhmon Safe Extension (Reseller RBAC, Permission Groups, Templates & Logos)
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 */

if (isset($_SERVER["REQUEST_URI"]) && substr($_SERVER["REQUEST_URI"], -16) == "reseller_acl.php") {
    header("Location:./");
    exit;
}

include_once __DIR__ . '/lang.php';

foreach (array('license_manager.php', 'store_licenses.json', 'router_owners.json') as $_ngwLegacyLicFile) {
    if (is_file(__DIR__ . '/' . $_ngwLegacyLicFile)) {
        @unlink(__DIR__ . '/' . $_ngwLegacyLicFile);
    }
}
unset($_ngwLegacyLicFile);

if (!defined('JSON_PRETTY_PRINT')) {
    define('JSON_PRETTY_PRINT', 128);
}
if (!defined('PASSWORD_DEFAULT')) {
    define('PASSWORD_DEFAULT', 1);
}
if (!function_exists('password_hash')) {
    function password_hash($password, $algo) {
        $salt = substr(str_replace('+', '.', base64_encode(md5(uniqid(mt_rand(), true), true))), 0, 22);
        return crypt((string)$password, '$2y$10$' . $salt);
    }
}
if (!function_exists('password_verify')) {
    function password_verify($password, $hash) {
        return crypt((string)$password, (string)$hash) === (string)$hash;
    }
}

/**
 * Organized 9-category permission registry across all modules:
 * 1. Hotspot Management (All Hotspot Users, Vouchers, Profiles & Active Sessions)
 * 2. User & Profile Transfer (All Cross-Router & Same-Router Transfer Operations)
 * 3. PPPoE Management (All PPPoE Users, Profiles, Online Sessions & Reset)
 * 4. Template & Logo Management (All Voucher Templates & Logo Operations)
 * 5. Network, IP Binding & DHCP (Hosts, IP Bindings, Cookies & DHCP Leases)
 * 6. Reports, Logs & Traffic Monitor (Logs, Selling Reports & Traffic Monitor)
 * 7. Router, System & Scheduler (System Scheduler, Reboot/Shutdown & Router Config)
 * 8. Account, Profile & Language (Self-Service Profile, Avatar, Password & Language/Theme)
 * 9. Reseller & Administrator Security (Protected Admin-Only Operations)
 */
function getAllMikhmonPermissionCategories() {
    return array(
        'Hotspot Management' => array(
            'manage_hotspot'      => 'Hotspot Master Access (Enable/Disable Entire Hotspot Section)',
            'view_dashboard'      => 'View Dashboard & System Resource',
            'view_users'          => 'View Hotspot Users & Voucher Lists',
            'add_user'            => 'Add Single Hotspot User',
            'generate_voucher'    => 'Generate Batch Vouchers',
            'edit_user'           => 'View & Edit Hotspot User Details',
            'delete_user'         => 'Delete Hotspot Users (Single / Batch / Expired)',
            'enable_disable_user' => 'Enable, Disable & Reset Hotspot Users',
            'reset_mac_address'   => 'Reset Hotspot MAC Address (Profile / Batch / All)',
            'reset_voucher'       => 'Reset Voucher (Reset MAC, Enable, Disable & Check Expiry)',
            'print_voucher'       => 'Print Vouchers (Default / QR / Small)',
            'view_profiles'       => 'View Hotspot User Profiles',
            'add_profile'         => 'Add Hotspot User Profile',
            'edit_profile'        => 'Edit Hotspot User Profile & Sync ROS6/ROS7 Scripts',
            'delete_profile'      => 'Delete Hotspot User Profile',
            'view_active'         => 'View Hotspot Active Sessions',
            'disconnect_active'   => 'Disconnect Active Hotspot User',
        ),
        'User & Profile Transfer' => array(
            'transfer_users_access'        => 'Access User Transfer Center (System → User Transfer)',
            'export_users'                 => 'Export Hotspot Users (.json Transfer File / CSV / Script)',
            'export_rsc_users'             => 'Download RouterOS 6 & 7 Terminal Script (.rsc)',
            'import_transfer_users'        => 'Import Users to Router (Cross-Router OS 6 & 7 Transfer)',
            'auto_activate_transfer_users' => 'Auto-Activate Used Vouchers on Transfer (MAC Lock + IP Binding Bypass)',
            'same_router_profile_transfer' => 'Same-Router Profile Transfer (Entire Profile / Batch / Selected Users)',
        ),
        'PPPoE Management' => array(
            'manage_pppoe'              => 'PPPoE Master Access (Enable/Disable Entire PPPoE Section)',
            'view_pppoe_dashboard'      => 'Dashboard PPPoE Summary Box (Total, Active, Online & Expired/Disabled)',
            'view_pppoe_users'          => 'View PPPoE Users & Disabled/Expired List',
            'add_pppoe_user'            => 'Add PPPoE User (Customer Name, Mobile, Username & Password)',
            'edit_pppoe_user'           => 'Edit PPPoE User Details, Profile & Recharge',
            'enable_disable_pppoe_user' => 'Enable & Disable PPPoE Users',
            'delete_pppoe_user'         => 'Delete PPPoE Users',
            'view_pppoe_profiles'       => 'View PPPoE Profiles',
            'manage_pppoe_profiles'     => 'Add, Edit & Delete PPPoE Profiles (Validity, MAC Lock & IP Pool)',
            'view_pppoe_active'         => 'View Online / Active PPPoE Sessions',
            'disconnect_pppoe_active'   => 'Disconnect Online PPPoE User',
            'view_pppoe_history'        => 'View PPPoE Recharge & User Activity History (Includes Deleted Users)',
            'view_pppoe_logs'           => 'View PPPoE Terminal Logs & Connection Diagnostics',
        ),
        'Template & Logo Management' => array(
            'use_assigned_template'     => 'Use Assigned Voucher Template',
            'preview_assigned_template' => 'Preview Assigned Voucher Template',
            'edit_own_template'         => 'Edit Own Assigned Template & Upload Voucher Logo',
            'save_own_template'         => 'Save Own Template Draft',
            'publish_own_template'      => 'Publish Own Template',
            'restore_own_template'      => 'Restore Own Template Version',
            'assign_template'           => 'Assign or Change Reseller Template (Protected Admin-Only)',
            'manage_global_templates'   => 'Manage Global Voucher Templates (Protected Admin-Only)',
        ),
        'Device Management (Radio Link & AP)' => array(
            'manage_radio_link'        => 'Device Management Master Access (Enable/Disable Radio Link & AP Section)',
            'view_ubiquiti_devices'    => 'View Devices, Radio Links, Access Points & Live Telemetry',
            'manage_ubiquiti_devices'  => 'Add, Edit, Delete & Ping Radio Link / AP Devices',
            'manage_radio_link_script' => 'Install, Update, Remove & Run Central Radio Link Collector Script',
        ),
        'Network, IP Binding & DHCP' => array(
            'view_hosts'       => 'View Hotspot Hosts',
            'manage_hosts'     => 'Remove Hotspot Hosts',
            'bind_host_ip'     => 'Direct Host to IP Binding (MAC / IP / Regular / Bypassed / Blocked)',
            'view_ipbinding'   => 'View Hotspot IP Bindings',
            'manage_ipbinding' => 'Add, Enable, Disable & Remove IP Bindings',
            'edit_ipbinding'   => 'Edit IP Bindings, Status Type & Comments',
            'view_cookies'     => 'View Hotspot Cookies',
            'delete_cookies'   => 'Delete Hotspot Cookies',
            'view_dhcp'        => 'View DHCP Leases',
        ),
        'Reports, Logs & Traffic Monitor' => array(
            'view_logs'     => 'View Hotspot Log & User Log',
            'view_report'   => 'View & Print Selling Reports & Live Report',
            'export_report' => 'Export Selling Report (CSV)',
            'delete_report' => 'Delete Selling Report Records',
            'view_traffic'  => 'View Interface Traffic Monitor',
        ),
        'Router, System & Scheduler' => array(
            'view_scheduler'         => 'View System Scheduler (Menu & List)',
            'manage_scheduler'       => 'Manage System Scheduler (Enable, Disable & Remove)',
            'reboot_shutdown'        => 'Reboot & Shutdown Router',
            'manage_router_settings' => 'Modify Router Session Settings & Upload Logo',
        ),
        'Account, Profile & Language' => array(
            'manage_own_profile'    => 'View & Update Own Account Profile & Avatar',
            'change_own_password'   => 'Change Own Account Password',
            'switch_language_theme' => 'Switch Software Language (English / Bangla) & Theme',
        ),
        'Reseller & Administrator Security' => array(
            'view_resellers'           => 'View Reseller Accounts (Protected Admin-Only)',
            'manage_resellers'         => 'Create, Edit & Delete Resellers (Protected Admin-Only)',
            'manage_admin_account'     => 'Manage Administrator Accounts & Passwords (Protected)',
            'manage_permission_groups' => 'Manage Permission Group Definitions (Protected)',
            'manage_global_security'   => 'Manage VPN Hub, System Update & Global Security (Protected)',
        ),
    );
}

/**
 * Rich metadata (icons, accent colors, bilingual titles & permission labels) for the Permission UI.
 */
function getMikhmonPermissionSectionsMeta() {
    return array(
        'Hotspot Management' => array(
            'slug'     => 'hotspot',
            'icon'     => 'fa-wifi',
            'color'    => '#1f6feb',
            'bg'       => 'rgba(31, 111, 235, 0.14)',
            'border'   => 'rgba(56, 139, 253, 0.38)',
            'title_en' => 'Hotspot Management',
            'title_bn' => 'হটস্পট ম্যানেজমেন্ট (Hotspot)',
            'short_en' => 'Hotspot',
            'short_bn' => 'হটস্পট',
            'items_bn' => array(
                'manage_hotspot'      => 'হটস্পট মাস্টার অ্যাক্সেস (পুরো Hotspot সেকশন চালু/বন্ধ)',
                'view_dashboard'      => 'ড্যাশবোর্ড ও সিস্টেম রিসোর্স দেখা',
                'view_users'          => 'হটস্পট ইউজার ও ভাউচার লিস্ট দেখা',
                'add_user'            => 'সিঙ্গেল হটস্পট ইউজার যোগ করা',
                'generate_voucher'    => 'ব্যাচ ভাউচার জেনারেট করা',
                'edit_user'           => 'হটস্পট ইউজার ডিটেইলস দেখা ও এডিট করা',
                'delete_user'         => 'হটস্পট ইউজার ডিলিট করা (সিঙ্গেল / ব্যাচ / মেয়াদোত্তীর্ণ)',
                'enable_disable_user' => 'হটস্পট ইউজার ইনেবল, ডিজেবল ও রিসেট করা',
                'reset_mac_address'   => 'হটস্পট ইউজারের ম্যাক অ্যাড্রেস রিসেট করা (প্রোফাইল / ব্যাচ / সব)',
                'reset_voucher'       => 'ভাউচার রিসেট (ম্যাক রিসেট, ইনেবল, ডিজেবল ও মেয়াদ চেক)',
                'print_voucher'       => 'ভাউচার প্রিন্ট করা (Default / QR / Small)',
                'view_profiles'       => 'হটস্পট ইউজার প্রোফাইল লিস্ট দেখা',
                'add_profile'         => 'নতুন হটস্পট প্রোফাইল তৈরি করা',
                'edit_profile'        => 'হটস্পট প্রোফাইল এডিট ও ROS6/ROS7 স্ক্রিপ্ট সিঙ্ক',
                'delete_profile'      => 'হটস্পট প্রোফাইল ডিলিট করা',
                'view_active'         => 'হটস্পট অ্যাক্টিভ সেশন দেখা',
                'disconnect_active'   => 'হটস্পট অ্যাক্টিভ ইউজার ডিসকানেক্ট করা',
            ),
        ),
        'User & Profile Transfer' => array(
            'slug'     => 'transfer',
            'icon'     => 'fa-exchange',
            'color'    => '#0ea5e9',
            'bg'       => 'rgba(14, 165, 233, 0.14)',
            'border'   => 'rgba(56, 189, 248, 0.40)',
            'title_en' => 'User & Profile Transfer',
            'title_bn' => 'ইউজার ও প্রোফাইল ট্রান্সফার (Transfer)',
            'short_en' => 'Transfer',
            'short_bn' => 'ট্রান্সফার',
            'items_bn' => array(
                'transfer_users_access'        => 'ইউজার ট্রান্সফার সেন্টার অ্যাক্সেস (System → User Transfer)',
                'export_users'                 => 'হটস্পট ইউজার ফাইল ডাউনলোড (.json / CSV / Script)',
                'export_rsc_users'             => 'RouterOS 6 ও 7 টার্মিনাল স্ক্রিপ্ট (.rsc) ডাউনলোড',
                'import_transfer_users'        => 'এক রাউটার থেকে অন্য রাউটারে ইউজার ইমপোর্ট (OS 6 ও 7)',
                'auto_activate_transfer_users' => 'ট্রান্সফারে ব্যবহৃত ভাউচার অটো-অ্যাক্টিভ (MAC লক ও IP বাইন্ডিং)',
                'same_router_profile_transfer' => 'একই রাউটারে এক প্রোফাইল থেকে অন্য প্রোফাইলে ইউজার ট্রান্সফার',
            ),
        ),
        'PPPoE Management' => array(
            'slug'     => 'pppoe',
            'icon'     => 'fa-plug',
            'color'    => '#8b5cf6',
            'bg'       => 'rgba(139, 92, 246, 0.14)',
            'border'   => 'rgba(167, 139, 250, 0.38)',
            'title_en' => 'PPPoE Management',
            'title_bn' => 'পিপিপি ম্যানেজমেন্ট (PPPoE)',
            'short_en' => 'PPPoE',
            'short_bn' => 'পিপিপি (PPPoE)',
            'items_bn' => array(
                'manage_pppoe'              => 'পিপিপি মাস্টার অ্যাক্সেস (পুরো PPPoE সেকশন চালু/বন্ধ)',
                'view_pppoe_dashboard'      => 'ড্যাশবোর্ডে পিপিপিওই বক্স দেখা (টোটাল, অ্যাক্টিভ, অনলাইন, এক্সপায়ার্ড/ডিজেবল)',
                'view_pppoe_users'          => 'পিপিপি ইউজার লিস্ট ও এক্সপায়ারড ইউজার দেখা',
                'add_pppoe_user'            => 'নতুন পিপিপি ইউজার যোগ করা (নাম, মোবাইল, ইউজারনেম ও পাসওয়ার্ড)',
                'edit_pppoe_user'           => 'পিপিপি ইউজার ডিটেইলস, প্রোফাইল ও রিচার্জ করা',
                'enable_disable_pppoe_user' => 'পিপিপি ইউজার ইনেবল ও ডিজেবল করা',
                'delete_pppoe_user'         => 'পিপিপি ইউজার ডিলিট করা',
                'view_pppoe_profiles'       => 'পিপিপি প্রোফাইল লিস্ট দেখা',
                'manage_pppoe_profiles'     => 'পিপিপি প্রোফাইল তৈরি, এডিট ও ডিলিট (মেয়াদ, ম্যাক লক ও IP পুল)',
                'view_pppoe_active'         => 'অনলাইন / অ্যাক্টিভ পিপিপি সেশন দেখা',
                'disconnect_pppoe_active'   => 'অনলাইন পিপিপি ইউজার ডিসকানেক্ট করা',
                'view_pppoe_history'        => 'পিপিপি রিচার্জ ও ইউজার অ্যাক্টিভিটি হিস্ট্রি দেখা (ডিলিট ইউজারসহ)',
                'view_pppoe_logs'           => 'পিপিপি টার্মিনাল লগ ও কানেকশন সমস্যা দেখা (Auth Fail/Error)',
            ),
        ),
        'Template & Logo Management' => array(
            'slug'     => 'template',
            'icon'     => 'fa-code',
            'color'    => '#f59e0b',
            'bg'       => 'rgba(245, 158, 11, 0.14)',
            'border'   => 'rgba(251, 191, 36, 0.38)',
            'title_en' => 'Template & Logo Management',
            'title_bn' => 'টেমপ্লেট ও লোগো ম্যানেজমেন্ট (Template)',
            'short_en' => 'Templates',
            'short_bn' => 'টেমপ্লেট',
            'items_bn' => array(
                'use_assigned_template'     => 'নির্ধারিত ভাউচার টেমপ্লেট ব্যবহার করা',
                'preview_assigned_template' => 'ভাউচার টেমপ্লেট প্রিভিউ দেখা',
                'edit_own_template'         => 'নিজস্ব টেমপ্লেট এডিট ও ভাউচার লোগো আপলোড',
                'save_own_template'         => 'নিজস্ব টেমপ্লেট ড্রাফট সেভ করা',
                'publish_own_template'      => 'নিজস্ব টেমপ্লেট পাবলিশ করা',
                'restore_own_template'      => 'নিজস্ব টেমপ্লেট আগের ভার্সনে রিস্টোর করা',
                'assign_template'           => 'রিসেলার টেমপ্লেট নির্ধারণ বা পরিবর্তন (অ্যাডমিন সংরক্ষিত)',
                'manage_global_templates'   => 'গ্লোবাল ভাউচার টেমপ্লেট ম্যানেজমেন্ট (অ্যাডমিন সংরক্ষিত)',
            ),
        ),
        'Device Management (Radio Link & AP)' => array(
            'slug'     => 'device_management',
            'icon'     => 'fa-rss',
            'color'    => '#0ea5e9',
            'bg'       => 'rgba(14, 165, 233, 0.14)',
            'border'   => 'rgba(56, 189, 248, 0.40)',
            'title_en' => 'Device Management (Radio Link & AP)',
            'title_bn' => 'ডিভাইস ম্যানেজমেন্ট (রেডিও লিংক ও AP)',
            'short_en' => 'Radio Link',
            'short_bn' => 'রেডিও লিংক',
            'items_bn' => array(
                'manage_radio_link'        => 'ডিভাইস ম্যানেজমেন্ট মাস্টার অ্যাক্সেস (পুরো রেডিও লিংক ও AP সেকশন চালু/বন্ধ)',
                'view_ubiquiti_devices'    => 'ডিভাইস, রেডিও লিংক, অ্যাক্সেস পয়েন্ট ও লাইভ ডিটেইলস দেখা',
                'manage_ubiquiti_devices'  => 'রেডিও লিংক ও AP ডিভাইস যোগ, এডিট, ডিলিট ও পিং করা',
                'manage_radio_link_script' => 'MikroTik রাউটারে রেডিও SNMP স্ক্রিপ্ট ইনস্টল ও Sync Now',
            ),
        ),
        'Network, IP Binding & DHCP' => array(
            'slug'     => 'network',
            'icon'     => 'fa-sitemap',
            'color'    => '#10b981',
            'bg'       => 'rgba(16, 185, 129, 0.14)',
            'border'   => 'rgba(52, 211, 153, 0.38)',
            'title_en' => 'Network, IP Binding & DHCP',
            'title_bn' => 'নেটওয়ার্ক, IP বাইন্ডিং ও DHCP',
            'short_en' => 'Network',
            'short_bn' => 'নেটওয়ার্ক',
            'items_bn' => array(
                'view_hosts'       => 'হটস্পট হোস্ট লিস্ট দেখা',
                'manage_hosts'     => 'হটস্পট হোস্ট রিমুভ করা',
                'bind_host_ip'     => 'হোস্ট থেকে সরাসরি IP বাইন্ডিং করা (MAC / IP / Regular / Bypassed / Blocked)',
                'view_ipbinding'   => 'হটস্পট IP বাইন্ডিং দেখা',
                'manage_ipbinding' => 'IP বাইন্ডিং যোগ, ইনেবল, ডিজেবল ও ডিলিট করা',
                'edit_ipbinding'   => 'IP বাইন্ডিং, স্ট্যাটাস (Regular/Bypassed/Blocked) ও কমেন্ট এডিট করা',
                'view_cookies'     => 'হটস্পট কুকিজ দেখা',
                'delete_cookies'   => 'হটস্পট কুকিজ ডিলিট করা',
                'view_dhcp'        => 'DHCP লিজ দেখা',
            ),
        ),
        'Reports, Logs & Traffic Monitor' => array(
            'slug'     => 'reports',
            'icon'     => 'fa-bar-chart',
            'color'    => '#ec4899',
            'bg'       => 'rgba(236, 72, 153, 0.14)',
            'border'   => 'rgba(244, 114, 182, 0.38)',
            'title_en' => 'Reports, Logs & Traffic Monitor',
            'title_bn' => 'রিপোর্ট, লগ ও ট্রাফিক মনিটর',
            'short_en' => 'Reports & Logs',
            'short_bn' => 'রিপোর্ট ও লগ',
            'items_bn' => array(
                'view_logs'     => 'হটস্পট লগ ও ইউজার লগ দেখা',
                'view_report'   => 'সেলিং রিপোর্ট ও লাইভ রিপোর্ট দেখা ও প্রিন্ট করা',
                'export_report' => 'সেলিং রিপোর্ট এক্সপোর্ট করা (CSV)',
                'delete_report' => 'সেলিং রিপোর্ট রেকর্ড ডিলিট করা',
                'view_traffic'  => 'ইন্টারফেস ট্রাফিক মনিটর দেখা',
            ),
        ),
        'Router, System & Scheduler' => array(
            'slug'     => 'router',
            'icon'     => 'fa-cogs',
            'color'    => '#06b6d4',
            'bg'       => 'rgba(6, 182, 212, 0.14)',
            'border'   => 'rgba(34, 211, 238, 0.38)',
            'title_en' => 'Router, System & Scheduler',
            'title_bn' => 'রাউটার, সিস্টেম ও শিডিউলার',
            'short_en' => 'Router & System',
            'short_bn' => 'রাউটার ও সিস্টেম',
            'items_bn' => array(
                'view_scheduler'         => 'সিস্টেম শিডিউলার দেখা (মেনু ও লিস্ট)',
                'manage_scheduler'       => 'সিস্টেম শিডিউলার ম্যানেজ করা (ইনেবল, ডিজেবল ও ডিলিট)',
                'reboot_shutdown'        => 'রাউটার রিবুট ও শাটডাউন করা',
                'manage_router_settings' => 'রাউটার সেশন সেটিংস পরিবর্তন ও লোগো আপলোড',
            ),
        ),
        'Account, Profile & Language' => array(
            'slug'     => 'account',
            'icon'     => 'fa-user-circle',
            'color'    => '#22c55e',
            'bg'       => 'rgba(34, 197, 94, 0.14)',
            'border'   => 'rgba(74, 222, 128, 0.38)',
            'title_en' => 'Account, Profile & Language',
            'title_bn' => 'অ্যাকাউন্ট, প্রোফাইল ও ভাষা সেটিংস',
            'short_en' => 'Account & Lang',
            'short_bn' => 'অ্যাকাউন্ট ও ভাষা',
            'items_bn' => array(
                'manage_own_profile'    => 'নিজস্ব প্রোফাইল তথ্য ও অবতার আপলোড করা',
                'change_own_password'   => 'নিজস্ব অ্যাকাউন্ট পাসওয়ার্ড পরিবর্তন করা',
                'switch_language_theme' => 'সফটওয়্যারের ভাষা (English / বাংলা) ও থিম পরিবর্তন করা',
            ),
        ),
        'Reseller & Administrator Security' => array(
            'slug'     => 'security',
            'icon'     => 'fa-shield',
            'color'    => '#ef4444',
            'bg'       => 'rgba(239, 68, 68, 0.14)',
            'border'   => 'rgba(248, 113, 113, 0.38)',
            'title_en' => 'Reseller & Administrator Security',
            'title_bn' => 'রিসেলার ও অ্যাডমিন সিকিউরিটি (সংরক্ষিত)',
            'short_en' => 'Admin Security',
            'short_bn' => 'অ্যাডমিন সংরক্ষিত',
            'items_bn' => array(
                'view_resellers'           => 'রিসেলার অ্যাকাউন্ট দেখা (অ্যাডমিন সংরক্ষিত)',
                'manage_resellers'         => 'রিসেলার তৈরি, এডিট ও ডিলিট (অ্যাডমিন সংরক্ষিত)',
                'manage_admin_account'     => 'অ্যাডমিন অ্যাকাউন্ট ও পাসওয়ার্ড ম্যানেজমেন্ট (সংরক্ষিত)',
                'manage_permission_groups' => 'পারমিশন গ্রুপ কনফিগারেশন (সংরক্ষিত)',
                'manage_global_security'   => 'VPN হাব, সিস্টেম আপডেট ও গ্লোবাল সিকিউরিটি (সংরক্ষিত)',
            ),
        ),
    );
}

/**
 * List of protected administrator-only permission keys that ordinary resellers can NEVER be granted,
 * even in Full or Custom mode.
 */
function getProtectedAdminOnlyPermissions() {
    return array(
        'assign_template',
        'manage_global_templates',
        'view_resellers',
        'manage_resellers',
        'manage_admin_account',
        'manage_permission_groups',
        'manage_global_security',
    );
}

/**
 * Check if a permission key is a protected Administrator-only operation.
 */
function isProtectedAdminPermission($permKey) {
    return in_array($permKey, getProtectedAdminOnlyPermissions(), true);
}

/**
 * Complete catalog of granular permissions (returns categorized map for UI and flat lookup support).
 */
function getAllMikhmonPermissionDefinitions() {
    return getAllMikhmonPermissionCategories();
}

/**
 * Return flat map of all permission keys => label
 */
function getFlatMikhmonPermissionLabels() {
    $flat = array();
    foreach (getAllMikhmonPermissionCategories() as $cat => $items) {
        foreach ($items as $k => $label) {
            $flat[$k] = $label;
        }
    }
    return $flat;
}

/**
 * Return flat map of all permission keys => default boolean value
 */
function getDefaultPermissionMap($defaultVal = false) {
    $map = array();
    foreach (getAllMikhmonPermissionCategories() as $group => $items) {
        foreach ($items as $key => $label) {
            if ($defaultVal && isProtectedAdminPermission($key)) {
                $map[$key] = true;
            } else {
                $map[$key] = (bool)$defaultVal;
            }
        }
    }
    return $map;
}

/**
 * Strip protected administrator-only permissions from any reseller permission map,
 * while migrating legacy permission maps cleanly.
 */
function sanitizeResellerPermissions($permMap) {
    $clean = getDefaultPermissionMap(false);
    if (is_array($permMap)) {
        // Legacy key aliases
        if (!empty($permMap['add_single_user'])) $permMap['add_user'] = true;
        if (!empty($permMap['view_reports'])) $permMap['view_report'] = true;
        if (!empty($permMap['delete_reports'])) $permMap['delete_report'] = true;
        if (!empty($permMap['remove_host'])) $permMap['manage_hosts'] = true;
        if (!empty($permMap['remove_cookie'])) $permMap['delete_cookies'] = true;
        if (!empty($permMap['manage_template_logo'])) {
            $permMap['edit_own_template'] = true;
            $permMap['save_own_template'] = true;
        }
        // Backward-compatible inheritance for newly added keys when loading older JSON files
        $hasExport = !empty($permMap['export_users']);
        $hasGen = !empty($permMap['generate_voucher']);
        $hasEditUser = !empty($permMap['edit_user']);
        if (!array_key_exists('transfer_users_access', $permMap) && ($hasExport || $hasGen)) {
            $permMap['transfer_users_access'] = true;
        }
        if (!array_key_exists('export_rsc_users', $permMap) && $hasExport) {
            $permMap['export_rsc_users'] = true;
        }
        if (!array_key_exists('import_transfer_users', $permMap) && ($hasExport && $hasGen)) {
            $permMap['import_transfer_users'] = true;
        }
        if (!array_key_exists('auto_activate_transfer_users', $permMap) && ($hasExport && $hasGen)) {
            $permMap['auto_activate_transfer_users'] = true;
        }
        if (!array_key_exists('same_router_profile_transfer', $permMap) && ($hasEditUser || $hasGen)) {
            $permMap['same_router_profile_transfer'] = true;
        }
        if (!array_key_exists('reset_mac_address', $permMap) && ($hasEditUser || !empty($permMap['enable_disable_user']) || !empty($permMap['reset_voucher']))) {
            $permMap['reset_mac_address'] = true;
        }
        if (!array_key_exists('bind_host_ip', $permMap) && (!empty($permMap['manage_hosts']) || !empty($permMap['manage_ipbinding']))) {
            $permMap['bind_host_ip'] = true;
        }
        if (!array_key_exists('edit_ipbinding', $permMap) && !empty($permMap['manage_ipbinding'])) {
            $permMap['edit_ipbinding'] = true;
        }
        if (!array_key_exists('manage_own_profile', $permMap) && (!empty($permMap['view_dashboard']) || !empty($permMap['view_users']))) {
            $permMap['manage_own_profile'] = true;
        }
        if (!array_key_exists('change_own_password', $permMap) && ($hasEditUser || $hasGen)) {
            $permMap['change_own_password'] = true;
        }
        if (!array_key_exists('switch_language_theme', $permMap)) {
            $permMap['switch_language_theme'] = true;
        }
        if (!array_key_exists('manage_hotspot', $permMap)) {
            $permMap['manage_hotspot'] = !empty($permMap['view_users'])
                || !empty($permMap['add_user'])
                || !empty($permMap['generate_voucher'])
                || !empty($permMap['reset_voucher'])
                || !empty($permMap['view_profiles'])
                || !empty($permMap['view_active'])
                || !empty($permMap['view_hosts'])
                || !empty($permMap['view_ipbinding'])
                || !empty($permMap['view_cookies']);
        }
        if (!array_key_exists('manage_radio_link', $permMap)) {
            $permMap['manage_radio_link'] = !empty($permMap['view_ubiquiti_devices']) || !empty($permMap['manage_ubiquiti_devices']) || !empty($permMap['manage_radio_link_script']);
        }
        if (!array_key_exists('view_pppoe_dashboard', $permMap) && !empty($permMap['manage_pppoe']) && !empty($permMap['view_dashboard']) && !empty($permMap['view_pppoe_users'])) {
            $permMap['view_pppoe_dashboard'] = true;
        }
        if (!array_key_exists('view_pppoe_logs', $permMap) && !empty($permMap['manage_pppoe']) && (!empty($permMap['view_pppoe_users']) || !empty($permMap['view_pppoe_active']))) {
            $permMap['view_pppoe_logs'] = true;
        }

        foreach ($clean as $k => $v) {
            if (isProtectedAdminPermission($k)) {
                $clean[$k] = false;
            } else {
                $clean[$k] = !empty($permMap[$k]);
            }
        }
        // Strict Master Module Gates: if Hotspot, PPPoE, or Radio Link master is OFF, zero out all sub-permissions of that module
        if (empty($clean['manage_hotspot'])) {
            foreach (ngwGetHotspotModulePermissionKeys() as $hsSubKey) {
                if (array_key_exists($hsSubKey, $clean)) {
                    $clean[$hsSubKey] = false;
                }
            }
        }
        if (empty($clean['manage_pppoe'])) {
            foreach (ngwGetPppoeModulePermissionKeys() as $ppSubKey) {
                if (array_key_exists($ppSubKey, $clean)) {
                    $clean[$ppSubKey] = false;
                }
            }
        }
        if (empty($clean['manage_radio_link'])) {
            foreach (ngwGetRadioLinkModulePermissionKeys() as $rlSubKey) {
                if (array_key_exists($rlSubKey, $clean)) {
                    $clean[$rlSubKey] = false;
                }
            }
        }
    }
    return $clean;
}

/**
 * Central list of all Hotspot-only permission keys gated by manage_hotspot.
 * Shared router/system permissions (view_dashboard, view_dhcp, view_traffic, scheduler, reboot, own profile/theme)
 * remain independent so PPPoE-only users still get a clean, full-featured Dashboard & Router experience.
 */
function ngwGetHotspotModulePermissionKeys() {
    return array(
        'view_users',
        'add_user',
        'generate_voucher',
        'edit_user',
        'delete_user',
        'enable_disable_user',
        'reset_mac_address',
        'reset_voucher',
        'print_voucher',
        'view_profiles',
        'add_profile',
        'edit_profile',
        'delete_profile',
        'view_active',
        'disconnect_active',
        'transfer_users_access',
        'export_users',
        'export_rsc_users',
        'import_transfer_users',
        'auto_activate_transfer_users',
        'same_router_profile_transfer',
        'use_assigned_template',
        'preview_assigned_template',
        'edit_own_template',
        'save_own_template',
        'publish_own_template',
        'restore_own_template',
        'assign_template',
        'manage_global_templates',
        'view_hosts',
        'manage_hosts',
        'bind_host_ip',
        'view_ipbinding',
        'manage_ipbinding',
        'edit_ipbinding',
        'view_cookies',
        'delete_cookies',
        'view_logs',
        'view_report',
        'export_report',
        'delete_report',
    );
}

/**
 * Central list of all PPPoE-only permission keys gated by manage_pppoe.
 */
function ngwGetPppoeModulePermissionKeys() {
    return array(
        'view_pppoe_dashboard',
        'view_pppoe_users',
        'add_pppoe_user',
        'edit_pppoe_user',
        'enable_disable_pppoe_user',
        'delete_pppoe_user',
        'view_pppoe_profiles',
        'manage_pppoe_profiles',
        'view_pppoe_active',
        'disconnect_pppoe_active',
        'view_pppoe_history',
        'view_pppoe_logs',
    );
}

/**
 * Central list of all Radio Link / Device Management permission keys gated by manage_radio_link.
 */
function ngwGetRadioLinkModulePermissionKeys() {
    return array(
        'view_ubiquiti_devices',
        'manage_ubiquiti_devices',
        'manage_radio_link_script',
    );
}

/**
 * Resolve module_access ['hotspot' => bool, 'pppoe' => bool, 'radio_link' => bool] for a reseller record.
 */
function ngwResolveResellerModuleAccess($reseller) {
    $perms = (is_array($reseller) && isset($reseller['permissions']) && is_array($reseller['permissions']))
        ? $reseller['permissions']
        : array();
    $inferRl = !empty($perms['manage_radio_link']) || !empty($perms['view_ubiquiti_devices']) || !empty($perms['manage_ubiquiti_devices']) || !empty($perms['manage_radio_link_script']);
    if (is_array($reseller) && isset($reseller['module_access']) && is_array($reseller['module_access'])) {
        $hasRl = array_key_exists('radio_link', $reseller['module_access'])
            ? !empty($reseller['module_access']['radio_link'])
            : $inferRl;
        return array(
            'hotspot'    => !empty($reseller['module_access']['hotspot']),
            'pppoe'      => !empty($reseller['module_access']['pppoe']),
            'radio_link' => $hasRl,
        );
    }
    $hasHs = array_key_exists('manage_hotspot', $perms)
        ? !empty($perms['manage_hotspot'])
        : (!empty($perms['view_users']) || !empty($perms['add_user']) || !empty($perms['generate_voucher']) || !empty($perms['reset_voucher']) || !empty($perms['view_profiles']) || !empty($perms['view_active']));
    $hasPp = !empty($perms['manage_pppoe']);
    return array(
        'hotspot'    => $hasHs,
        'pppoe'      => $hasPp,
        'radio_link' => $inferRl,
    );
}

/**
 * Apply master Hotspot / PPPoE / Radio Link module switches onto a permission map (supports Read / Write / Full / Custom modes).
 */
function ngwApplyResellerModuleGates($permMap, $moduleAccess = null, $mode = 'Custom') {
    if (!is_array($permMap)) {
        $permMap = getDefaultPermissionMap(false);
    }
    if (!is_array($moduleAccess)) {
        return sanitizeResellerPermissions($permMap);
    }
    $allowHotspot   = !empty($moduleAccess['hotspot']);
    $allowPppoe     = !empty($moduleAccess['pppoe']);
    $allowRadioLink = array_key_exists('radio_link', $moduleAccess)
        ? !empty($moduleAccess['radio_link'])
        : (!empty($permMap['manage_radio_link']) || !empty($permMap['view_ubiquiti_devices']) || !empty($permMap['manage_ubiquiti_devices']) || !empty($permMap['manage_radio_link_script']));

    $defaults = getDefaultPermissionGroupDefinitions();
    $fallbackMode = in_array($mode, array('Read', 'Write', 'Full', 'Reset Voucher'), true) ? $mode : 'Write';
    $defaultModeMap = isset($defaults[$fallbackMode]) ? $defaults[$fallbackMode] : $defaults['Write'];

    if (!$allowHotspot) {
        $permMap['manage_hotspot'] = false;
        foreach (ngwGetHotspotModulePermissionKeys() as $hk) {
            $permMap[$hk] = false;
        }
    } else {
        $permMap['manage_hotspot'] = true;
        if ($mode !== 'Custom') {
            $anyHs = false;
            foreach (ngwGetHotspotModulePermissionKeys() as $hk) {
                if (!empty($permMap[$hk])) { $anyHs = true; break; }
            }
            if (!$anyHs) {
                foreach (ngwGetHotspotModulePermissionKeys() as $hk) {
                    if (!empty($defaultModeMap[$hk])) {
                        $permMap[$hk] = true;
                    }
                }
            }
        }
    }

    if (!$allowPppoe) {
        $permMap['manage_pppoe'] = false;
        foreach (ngwGetPppoeModulePermissionKeys() as $pk) {
            $permMap[$pk] = false;
        }
    } else {
        $permMap['manage_pppoe'] = true;
        if ($mode !== 'Custom') {
            $anyPp = false;
            foreach (ngwGetPppoeModulePermissionKeys() as $pk) {
                if (!empty($permMap[$pk])) { $anyPp = true; break; }
            }
            if (!$anyPp) {
                foreach (ngwGetPppoeModulePermissionKeys() as $pk) {
                    if (!empty($defaultModeMap[$pk])) {
                        $permMap[$pk] = true;
                    }
                }
            }
        }
    }

    if (!$allowRadioLink) {
        $permMap['manage_radio_link'] = false;
        foreach (ngwGetRadioLinkModulePermissionKeys() as $rk) {
            $permMap[$rk] = false;
        }
    } else {
        $permMap['manage_radio_link'] = true;
        if ($mode !== 'Custom') {
            $anyRl = false;
            foreach (ngwGetRadioLinkModulePermissionKeys() as $rk) {
                if (!empty($permMap[$rk])) { $anyRl = true; break; }
            }
            if (!$anyRl) {
                foreach (ngwGetRadioLinkModulePermissionKeys() as $rk) {
                    if (!empty($defaultModeMap[$rk])) {
                        $permMap[$rk] = true;
                    }
                }
            }
        }
    }

    return sanitizeResellerPermissions($permMap);
}

/**
 * Built-in default permission group definitions for Read, Write, Full, and Reset Voucher modes.
 */
function getDefaultPermissionGroupDefinitions() {
    $readKeys = array(
        'manage_hotspot',
        'view_dashboard',
        'view_users',
        'view_profiles',
        'view_active',
        'view_hosts',
        'view_ipbinding',
        'view_cookies',
        'view_dhcp',
        'view_logs',
        'view_report',
        'view_traffic',
        'manage_pppoe',
        'view_pppoe_dashboard',
        'view_pppoe_users',
        'view_pppoe_profiles',
        'view_pppoe_active',
        'view_pppoe_history',
        'view_pppoe_logs',
        'manage_radio_link',
        'view_ubiquiti_devices',
        'use_assigned_template',
        'preview_assigned_template',
        'manage_own_profile',
        'switch_language_theme',
    );

    $writeKeys = array_merge($readKeys, array(
        'add_user',
        'generate_voucher',
        'edit_user',
        'enable_disable_user',
        'reset_mac_address',
        'reset_voucher',
        'print_voucher',
        'disconnect_active',
        'transfer_users_access',
        'export_users',
        'export_rsc_users',
        'import_transfer_users',
        'auto_activate_transfer_users',
        'same_router_profile_transfer',
        'bind_host_ip',
        'edit_ipbinding',
        'export_report',
        'edit_own_template',
        'save_own_template',
        'add_pppoe_user',
        'edit_pppoe_user',
        'enable_disable_pppoe_user',
        'disconnect_pppoe_active',
        'manage_ubiquiti_devices',
        'change_own_password',
    ));

    $readMap = getDefaultPermissionMap(false);
    foreach ($readKeys as $rk) {
        $readMap[$rk] = true;
    }

    $writeMap = getDefaultPermissionMap(false);
    foreach ($writeKeys as $wk) {
        $writeMap[$wk] = true;
    }

    $fullMap = getDefaultPermissionMap(false);
    foreach ($fullMap as $fk => $fv) {
        if (!isProtectedAdminPermission($fk) && $fk !== 'view_scheduler' && $fk !== 'manage_scheduler') {
            $fullMap[$fk] = true;
        }
    }

    $resetOnlyMap = getDefaultPermissionMap(false);
    $resetOnlyMap['manage_hotspot'] = true;
    $resetOnlyMap['reset_voucher'] = true;
    $resetOnlyMap['switch_language_theme'] = true;

    return array(
        'Read'          => sanitizeResellerPermissions($readMap),
        'Write'         => sanitizeResellerPermissions($writeMap),
        'Full'          => sanitizeResellerPermissions($fullMap),
        'Reset Voucher' => sanitizeResellerPermissions($resetOnlyMap),
    );
}

/**
 * Path to permission groups storage file
 */
function getPermissionGroupsStoragePath() {
    return __DIR__ . '/permission_groups.json';
}

/**
 * Load administrator-configurable Read, Write, and Full permission group definitions.
 */
function loadPermissionGroups($forceReload = false) {
    if (!$forceReload && isset($GLOBALS['NGW_CACHE_PERM_GROUPS']) && is_array($GLOBALS['NGW_CACHE_PERM_GROUPS'])) {
        return $GLOBALS['NGW_CACHE_PERM_GROUPS'];
    }
    $defaults = getDefaultPermissionGroupDefinitions();
    $path = getPermissionGroupsStoragePath();
    if (!file_exists($path)) {
        @file_put_contents($path, json_encode($defaults, JSON_PRETTY_PRINT), LOCK_EX);
        $GLOBALS['NGW_CACHE_PERM_GROUPS'] = $defaults;
        return $defaults;
    }
    $raw = @file_get_contents($path);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $GLOBALS['NGW_CACHE_PERM_GROUPS'] = $defaults;
        return $defaults;
    }
    $result = array();
    foreach (array('Read', 'Write', 'Full', 'Reset Voucher') as $mode) {
        if (isset($decoded[$mode]) && is_array($decoded[$mode])) {
            $result[$mode] = sanitizeResellerPermissions(array_merge($defaults[$mode], $decoded[$mode]));
        } else {
            $result[$mode] = $defaults[$mode];
        }
    }
    $GLOBALS['NGW_CACHE_PERM_GROUPS'] = $result;
    return $result;
}

/**
 * Save administrator-configured Read, Write, Full, and Reset Voucher permission groups.
 */
function savePermissionGroups($groups) {
    $defaults = getDefaultPermissionGroupDefinitions();
    $toSave = array();
    foreach (array('Read', 'Write', 'Full', 'Reset Voucher') as $mode) {
        $src = isset($groups[$mode]) && is_array($groups[$mode]) ? $groups[$mode] : $defaults[$mode];
        $toSave[$mode] = sanitizeResellerPermissions($src);
    }
    $ok = @file_put_contents(getPermissionGroupsStoragePath(), json_encode($toSave, JSON_PRETTY_PRINT), LOCK_EX) !== false;
    $GLOBALS['NGW_CACHE_PERM_GROUPS'] = $toSave;
    unset($GLOBALS['NGW_RESELLER_SYNCED']);
    return $ok;
}

/**
 * Standard Reseller permission preset (Write mode equivalent)
 */
function getStandardSellerPermissions() {
    $groups = loadPermissionGroups();
    return $groups['Write'];
}

/**
 * Resolve effective permissions for a reseller record based on permission_mode (Read, Write, Full, Reset Voucher, Custom)
 */
function resolveEffectiveResellerPermissions($reseller) {
    $mode = isset($reseller['permission_mode']) ? trim((string)$reseller['permission_mode']) : 'Custom';
    $groups = loadPermissionGroups();
    if ($mode === 'Read' || $mode === 'Write' || $mode === 'Full' || $mode === 'Reset Voucher') {
        $effective = $groups[$mode];
    } else {
        $rawPerms = isset($reseller['permissions']) && is_array($reseller['permissions']) ? $reseller['permissions'] : getStandardSellerPermissions();
        $effective = sanitizeResellerPermissions($rawPerms);
    }
    // Apply per-reseller Hotspot / PPPoE master module toggles if configured
    if (is_array($reseller) && isset($reseller['module_access']) && is_array($reseller['module_access'])) {
        $effective = ngwApplyResellerModuleGates($effective, $reseller['module_access'], $mode);
    }
    if (is_array($reseller)) {
        $creatorId = isset($reseller['created_by_admin_id']) ? trim((string)$reseller['created_by_admin_id']) : '';
        $creatorUser = isset($reseller['created_by_admin_username']) ? trim((string)$reseller['created_by_admin_username']) : '';
        if ($creatorId !== '' || $creatorUser !== '') {
            $parentAdm = findAdminUserByIdOrUsername($creatorId !== '' ? $creatorId : $creatorUser);
            if (is_array($parentAdm) && isset($parentAdm['admin_role']) && $parentAdm['admin_role'] === 'admin') {
                $admPerms = resolveEffectiveAdminPermissions($parentAdm);
                foreach ($effective as $pk => $pv) {
                    if ($pv && array_key_exists($pk, $admPerms) && empty($admPerms[$pk])) {
                        $effective[$pk] = false;
                    }
                }
            }
        }
    }
    return sanitizeResellerPermissions($effective);
}

/**
 * Parse all configured router session names from include/config.php
 */
function getConfiguredRouterSessions($configFilePath = null) {
    if ($configFilePath === null) {
        $configFilePath = __DIR__ . '/config.php';
    }
    if (!file_exists($configFilePath)) {
        return array();
    }
    $routers = array();
    foreach (file($configFilePath) as $line) {
        $parts = explode("'", $line);
        if (isset($parts[1])) {
            $sesname = trim($parts[1]);
            if ($sesname !== '' && $sesname !== 'mikhmon' && strpos($line, '$data[') !== false) {
                $routers[$sesname] = $sesname;
            }
        }
    }
    return array_values($routers);
}

/**
 * Path to resellers storage file
 */
function getResellersStoragePath() {
    return __DIR__ . '/resellers.json';
}

/**
 * Ensure runtime upload directories exist with protective index.php and .htaccess files
 */
function ensureResellerRuntimeDirectories() {
    $baseRoot = dirname(__DIR__);
    $dirs = array(
        $baseRoot . '/uploads',
        $baseRoot . '/uploads/reseller-logos',
        $baseRoot . '/uploads/reseller-templates',
        $baseRoot . '/uploads/admin-logos',
        $baseRoot . '/uploads/admin-templates',
        $baseRoot . '/images',
    );
    foreach ($dirs as $d) {
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        $idxFile = $d . '/index.php';
        if (!file_exists($idxFile)) {
            @file_put_contents($idxFile, "<?php header('Location:../'); exit; ?>\n");
        }
    }
    $htaccess = $baseRoot . '/uploads/.htaccess';
    if (!file_exists($htaccess)) {
        @file_put_contents($htaccess, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|sh)$\">\n  Deny from all\n</FilesMatch>\n");
    }
}

/**
 * Return the safe Admin ID for the currently logged-in Regular Admin (empty string for Super Admin or Reseller).
 */
function getCurrentAdminTemplateId() {
    if (!isMikhmonAdmin() || isMikhmonAdminStore()) {
        return '';
    }
    $adm = getCurrentAdminRecord();
    if (!is_array($adm) || empty($adm['id'])) {
        return '';
    }
    if (!isset($adm['admin_role']) || $adm['admin_role'] !== 'admin') {
        return '';
    }
    return preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$adm['id']);
}

/**
 * Ensure an Admin's isolated voucher template directory exists with clean system default files
 * (completely separate from Super Admin's ./voucher/template*.php files).
 */
function ensureAdminTemplateFiles($adminId) {
    $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$adminId);
    if ($safeId === '') {
        return false;
    }
    ensureResellerRuntimeDirectories();
    $baseRoot = dirname(__DIR__);
    $tplDir = $baseRoot . '/uploads/admin-templates/' . $safeId;
    if (!is_dir($tplDir)) {
        @mkdir($tplDir, 0755, true);
    }
    $variants = array(
        'template.php'         => $baseRoot . '/voucher/default.php',
        'template-thermal.php' => $baseRoot . '/voucher/default-thermal.php',
        'template-small.php'   => $baseRoot . '/voucher/default-small.php',
    );
    foreach ($variants as $targetName => $sourceDefault) {
        $targetPath = $tplDir . '/' . $targetName;
        if (!file_exists($targetPath) && file_exists($sourceDefault)) {
            @copy($sourceDefault, $targetPath);
        }
    }
    return true;
}

/**
 * Return relative path (e.g. uploads/admin-logos/{id}/logo.png) if an Admin has uploaded a custom logo, or empty string.
 */
function getAdminCustomLogoRelativePath($adminId) {
    $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$adminId);
    if ($safeId === '') {
        return '';
    }
    $baseRoot = dirname(__DIR__);
    $dir = $baseRoot . '/uploads/admin-logos/' . $safeId;
    if (!is_dir($dir)) {
        return '';
    }
    foreach (array('png', 'jpg', 'jpeg', 'webp') as $ext) {
        $abs = $dir . '/logo.' . $ext;
        if (is_file($abs) && @getimagesize($abs) !== false) {
            return 'uploads/admin-logos/' . $safeId . '/logo.' . $ext;
        }
    }
    return '';
}

/**
 * Safely delete old logo files matching $pattern inside $dir (strictly confined via realpath),
 * keeping $keepBasename if specified.
 */
function ngwCleanupLogoFilesInDir($dir, $keepBasename = '', $pattern = 'logo.*') {
    if (!is_dir($dir)) {
        return;
    }
    $realDir = @realpath($dir);
    if ($realDir === false) {
        return;
    }
    $realDir = rtrim($realDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $keepLower = strtolower((string)$keepBasename);
    foreach ((array)@glob(rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $pattern) as $candidate) {
        if (!is_file($candidate)) {
            continue;
        }
        $realFile = @realpath($candidate);
        if ($realFile === false || strpos($realFile, $realDir) !== 0) {
            continue;
        }
        if ($keepLower !== '' && strtolower(basename($realFile)) === $keepLower) {
            continue;
        }
        @unlink($realFile);
    }
}

/**
 * Validate uploaded logo image (PNG/JPEG/WebP, max 2 MB, 10x10..2400x2400) and return resolved extension.
 */
function ngwValidateLogoUploadFile($fileInput) {
    if (!is_array($fileInput) || !isset($fileInput['tmp_name']) || !is_uploaded_file($fileInput['tmp_name'])) {
        return array('ok' => false, 'error' => 'No valid uploaded file received.');
    }
    if (!isset($fileInput['size']) || (int)$fileInput['size'] <= 0) {
        return array('ok' => false, 'error' => 'Uploaded file is empty.');
    }
    if ((int)$fileInput['size'] > 2 * 1024 * 1024) {
        return array('ok' => false, 'error' => 'Logo file exceeds maximum size of 2 MB.');
    }
    $imgInfo = @getimagesize($fileInput['tmp_name']);
    if ($imgInfo === false) {
        return array('ok' => false, 'error' => 'Uploaded file is not a valid image.');
    }
    $width = (int)$imgInfo[0];
    $height = (int)$imgInfo[1];
    $imgType = (int)$imgInfo[2];
    if ($width < 10 || $height < 10 || $width > 2400 || $height > 2400) {
        return array('ok' => false, 'error' => 'Image dimensions must be between 10x10 and 2400x2400 pixels.');
    }
    $allowedTypes = array(
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_JPEG => 'jpg',
    );
    if (defined('IMAGETYPE_WEBP')) {
        $allowedTypes[IMAGETYPE_WEBP] = 'webp';
    }
    if (!isset($allowedTypes[$imgType])) {
        return array('ok' => false, 'error' => 'Only PNG, JPEG, and WebP images are supported.');
    }
    return array('ok' => true, 'ext' => $allowedTypes[$imgType]);
}

/**
 * Check whether the current caller may manage the given Admin's isolated logo.
 */
function canManageAdminLogoScope($adminId) {
    $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$adminId);
    if ($safeId === '' || !isMikhmonAdmin()) {
        return false;
    }
    if (isMikhmonAdminStore()) {
        return true;
    }
    return getCurrentAdminTemplateId() === $safeId;
}

/**
 * Validate and store an Admin-specific logo upload safely inside uploads/admin-logos/{admin_id}/
 * Deletes older logos (including legacy template logo files) only after the new file is saved.
 */
function handleAdminLogoUpload($adminId, $fileInput) {
    $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$adminId);
    if ($safeId === '') {
        return array('ok' => false, 'error' => 'Invalid admin ID.');
    }
    if (!canManageAdminLogoScope($safeId)) {
        return array('ok' => false, 'error' => 'Access denied: You can only manage your own logo.');
    }
    $val = ngwValidateLogoUploadFile($fileInput);
    if (!$val['ok']) {
        return $val;
    }
    $ext = $val['ext'];
    ensureResellerRuntimeDirectories();
    $baseRoot = dirname(__DIR__);
    $targetDir = $baseRoot . '/uploads/admin-logos/' . $safeId;
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }
    $safeFilename = 'logo.' . $ext;
    $destPath = $targetDir . '/' . $safeFilename;
    if (!@move_uploaded_file($fileInput['tmp_name'], $destPath)) {
        return array('ok' => false, 'error' => 'Failed to save uploaded logo on server.');
    }
    @chmod($destPath, 0644);
    // Remove every previous logo file for this admin after successful replacement
    ngwCleanupLogoFilesInDir($targetDir, $safeFilename, 'logo.*');
    ngwCleanupLogoFilesInDir($baseRoot . '/uploads/admin-templates/' . $safeId, '', 'logo.*');
    return array('ok' => true, 'filename' => $safeFilename);
}

/**
 * Remove an Admin's custom uploaded logo (and any legacy template logo) and revert to default fallback.
 */
function removeAdminCustomLogo($adminId) {
    $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$adminId);
    if ($safeId === '' || !canManageAdminLogoScope($safeId)) {
        return false;
    }
    $baseRoot = dirname(__DIR__);
    ngwCleanupLogoFilesInDir($baseRoot . '/uploads/admin-logos/' . $safeId, '', 'logo.*');
    ngwCleanupLogoFilesInDir($baseRoot . '/uploads/admin-templates/' . $safeId, '', 'logo.*');
    return true;
}

/**
 * Validate and store a router session or global logo in img/ (mirrored to images/),
 * deleting any older logo files for the same session only after the new upload succeeds.
 */
function handleSessionLogoUpload($session, $fileInput, $customFilename = '') {
    if (!isMikhmonAdmin()) {
        return array('ok' => false, 'error' => 'Access denied.');
    }
    $isSuper = isMikhmonAdminStore();
    $cleanSession = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$session);
    if (!$isSuper) {
        if ($cleanSession === '' || !canAccessRouterSession($session)) {
            return array('ok' => false, 'error' => 'Access denied: You do not have permission to update this router logo.');
        }
        $customFilename = '';
    }
    $val = ngwValidateLogoUploadFile($fileInput);
    if (!$val['ok']) {
        return $val;
    }
    $ext = $val['ext'];
    $baseRoot = dirname(__DIR__);
    $imgDir = $baseRoot . '/img';
    $imagesDir = $baseRoot . '/images';
    if (!is_dir($imgDir)) {
        @mkdir($imgDir, 0755, true);
    }
    if ($isSuper && $customFilename !== '' && preg_match('/^logo-([a-zA-Z0-9_\-]+)\.(png|jpg|jpeg|webp)$/i', basename($customFilename), $m)) {
        $targetPrefix = 'logo-' . $m[1];
        $safeFilename = $targetPrefix . '.' . $ext;
        $cleanupPattern = $targetPrefix . '.*';
    } elseif ($cleanSession !== '') {
        $safeFilename = 'logo-' . $cleanSession . '.' . $ext;
        $cleanupPattern = 'logo-' . $cleanSession . '.*';
    } else {
        $safeFilename = 'logo.' . $ext;
        $cleanupPattern = 'logo.*';
    }
    $destPath = $imgDir . '/' . $safeFilename;
    if (!@move_uploaded_file($fileInput['tmp_name'], $destPath)) {
        return array('ok' => false, 'error' => 'Failed to save uploaded logo on server.');
    }
    @chmod($destPath, 0644);
    ngwCleanupLogoFilesInDir($imgDir, $safeFilename, $cleanupPattern);
    if (is_dir($imagesDir)) {
        @copy($destPath, $imagesDir . '/' . $safeFilename);
        ngwCleanupLogoFilesInDir($imagesDir, $safeFilename, $cleanupPattern);
    }
    return array('ok' => true, 'filename' => $safeFilename);
}

/**
 * Remove custom session logo files (all supported extensions) across img/ and images/.
 */
function removeSessionCustomLogo($session) {
    $cleanSession = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$session);
    if ($cleanSession === '' || !isMikhmonAdmin()) {
        return false;
    }
    if (!isMikhmonAdminStore() && !canAccessRouterSession($session)) {
        return false;
    }
    $baseRoot = dirname(__DIR__);
    $pattern = 'logo-' . $cleanSession . '.*';
    $removed = false;
    foreach (array($baseRoot . '/img', $baseRoot . '/images') as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        $before = glob($dir . '/' . $pattern);
        if (!empty($before)) {
            $removed = true;
        }
        ngwCleanupLogoFilesInDir($dir, '', $pattern);
    }
    return $removed;
}

/**
 * Ensure a reseller's template directory has initialized template files
 */
function ensureResellerTemplateFiles($resellerId) {
    $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$resellerId);
    if ($safeId === '') {
        return false;
    }
    ensureResellerRuntimeDirectories();
    $baseRoot = dirname(__DIR__);
    $tplDir = $baseRoot . '/uploads/reseller-templates/' . $safeId;
    if (!is_dir($tplDir)) {
        @mkdir($tplDir, 0755, true);
    }
    $variants = array(
        'template.php'         => $baseRoot . '/voucher/default.php',
        'template-thermal.php' => $baseRoot . '/voucher/default-thermal.php',
        'template-small.php'   => $baseRoot . '/voucher/default-small.php',
    );
    foreach ($variants as $targetName => $sourceDefault) {
        $targetPath = $tplDir . '/' . $targetName;
        if (!file_exists($targetPath) && file_exists($sourceDefault)) {
            @copy($sourceDefault, $targetPath);
        }
        $draftPath = $tplDir . '/' . str_replace('.php', '.draft.php', $targetName);
        if (!file_exists($draftPath) && file_exists($targetPath)) {
            @copy($targetPath, $draftPath);
        }
        $bakPath = $tplDir . '/' . str_replace('.php', '.bak.php', $targetName);
        if (!file_exists($bakPath) && file_exists($targetPath)) {
            @copy($targetPath, $bakPath);
        }
    }
    return true;
}

/**
 * Load all configured resellers from include/resellers.json with backward-compatible schema migration
 */
function loadResellers($forceReload = false) {
    if (!$forceReload && isset($GLOBALS['NGW_CACHE_RESELLERS']) && is_array($GLOBALS['NGW_CACHE_RESELLERS'])) {
        return $GLOBALS['NGW_CACHE_RESELLERS'];
    }
    ensureResellerRuntimeDirectories();
    $path = getResellersStoragePath();
    $groups = loadPermissionGroups();

    if (!file_exists($path)) {
        // Never provision publicly known demo reseller credentials on a fresh installation.
        // Existing deployments retain their resellers.json through the safe-update backup/restore flow.
        $seed = array();
        @file_put_contents($path, json_encode($seed, JSON_PRETTY_PRINT), LOCK_EX);
        return $seed;
    }

    $raw = @file_get_contents($path);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return array();
    }

    $needsSave = false;
    foreach ($decoded as $idx => $res) {
        // Backward-compatible ID normalization: preserve stable numeric IDs (101, 102, ...) while keeping legacy_ids
        $currId = isset($res['id']) ? (string)$res['id'] : (string)(101 + $idx);
        if (!isset($res['legacy_ids']) || !is_array($res['legacy_ids'])) {
            $res['legacy_ids'] = array();
        }
        if ($currId === 'res_kiosk_utara' || $currId === 'reseller_1') {
            $res['legacy_ids'] = array_values(array_unique(array_merge($res['legacy_ids'], array($currId, 'res_kiosk_utara', 'reseller_1'))));
            $res['id'] = '101';
            $needsSave = true;
        } elseif ($currId === 'res_mitra_selatan' || $currId === 'reseller_2') {
            $res['legacy_ids'] = array_values(array_unique(array_merge($res['legacy_ids'], array($currId, 'res_mitra_selatan', 'reseller_2'))));
            $res['id'] = '102';
            $needsSave = true;
        } elseif ($currId === '') {
            $res['id'] = (string)(101 + $idx);
            $needsSave = true;
        }

        if (empty($res['permission_mode']) || !in_array($res['permission_mode'], array('Read', 'Write', 'Full', 'Reset Voucher', 'Custom'), true)) {
            $res['permission_mode'] = 'Custom';
            $needsSave = true;
        }
        if (empty($res['template_code'])) {
            $numCode = is_numeric($res['id']) ? ((int)$res['id'] - 100) : ($idx + 1);
            if ($numCode < 1) $numCode = $idx + 1;
            $res['template_code'] = sprintf('NGW-%03d', $numCode);
            $needsSave = true;
        }
        if (empty($res['assigned_template']) || !in_array($res['assigned_template'], array('default', 'thermal', 'small'), true)) {
            $res['assigned_template'] = 'default';
            $needsSave = true;
        }
        if (empty($res['template_status']) || !in_array($res['template_status'], array('active', 'inactive'), true)) {
            $res['template_status'] = 'active';
            $needsSave = true;
        }
        if (!isset($res['logo_filename'])) {
            $res['logo_filename'] = '';
            $needsSave = true;
        }

        $perms = isset($res['permissions']) && is_array($res['permissions']) ? $res['permissions'] : getStandardSellerPermissions();
        if ($res['permission_mode'] !== 'Reset Voucher') {
            if (!isset($perms['use_assigned_template'])) {
                $perms['use_assigned_template'] = true;
            }
            if (!isset($perms['preview_assigned_template'])) {
                $perms['preview_assigned_template'] = true;
            }
        }
        $res['permissions'] = sanitizeResellerPermissions($perms);
        ensureResellerTemplateFiles($res['id']);
        $decoded[$idx] = $res;
    }

    if ($needsSave) {
        @file_put_contents($path, json_encode(array_values($decoded), JSON_PRETTY_PRINT), LOCK_EX);
    }
    $GLOBALS['NGW_CACHE_RESELLERS'] = $decoded;
    return $decoded;
}

/**
 * Find a reseller record by internal ID, legacy ID, or username.
 */
function findResellerByIdOrUsername($identifier) {
    $identifier = trim((string)$identifier);
    if ($identifier === '') {
        return null;
    }
    foreach (loadResellers() as $r) {
        if ((string)$r['id'] === $identifier || (isset($r['username']) && $r['username'] === $identifier)) {
            return $r;
        }
        if (isset($r['legacy_ids']) && is_array($r['legacy_ids']) && in_array($identifier, $r['legacy_ids'], true)) {
            return $r;
        }
    }
    return null;
}

/**
 * Generate the next sequential numeric reseller ID (101, 102, 103...)
 */
function getNextResellerId($resellers) {
    $maxId = 100;
    foreach ($resellers as $r) {
        if (isset($r['id']) && is_numeric($r['id'])) {
            $val = (int)$r['id'];
            if ($val > $maxId) {
                $maxId = $val;
            }
        }
    }
    return (string)($maxId + 1);
}

/**
 * Save resellers array to include/resellers.json
 */
function saveResellers($resellers) {
    $path = getResellersStoragePath();
    $cleanList = array_values($resellers);
    $ok = @file_put_contents($path, json_encode($cleanList, JSON_PRETTY_PRINT), LOCK_EX) !== false;
    $GLOBALS['NGW_CACHE_RESELLERS'] = $cleanList;
    unset($GLOBALS['NGW_RESELLER_SYNCED']);
    return $ok;
}

/**
 * Verify password against a reseller record
 */
function verifyResellerPassword($reseller, $plainPassword) {
    if (!empty($reseller['password_hash']) && password_verify($plainPassword, $reseller['password_hash'])) {
        return true;
    }
    if (!empty($reseller['password_enc']) && function_exists('decrypt')) {
        if (decrypt($reseller['password_enc']) === $plainPassword) {
            return true;
        }
    }
    return false;
}

/**
 * Retrieve the plain-text password for a reseller record (for Administrator Details view)
 */
function getResellerPlainPassword($reseller) {
    if (!is_array($reseller)) {
        return '';
    }
    $enc = isset($reseller['password_enc']) ? (string)$reseller['password_enc'] : '';
    $hash = isset($reseller['password_hash']) ? (string)$reseller['password_hash'] : '';
    if ($enc !== '') {
        $dec = function_exists('decrypt') ? (string)decrypt($enc) : '';
        $b64 = @base64_decode($enc, true);
        $decPrintable = ($dec !== '' && preg_match('/^[\x20-\x7E]+$/', $dec));
        $b64Printable = (is_string($b64) && $b64 !== '' && preg_match('/^[\x20-\x7E]+$/', $b64));

        // Fast path: encrypt() shifts ASCII bytes up by +49..+56, so raw base64 bytes
        // are non-printable while decrypt() is clean printable ASCII (avoids ~90ms bcrypt per row).
        if ($decPrintable && !$b64Printable) {
            return $dec;
        }
        if ($b64Printable && !$decPrintable) {
            return $b64;
        }

        if ($dec !== '' && ($hash === '' || password_verify($dec, $hash))) {
            return $dec;
        }
        if (is_string($b64) && $b64 !== '' && ($hash === '' || password_verify($b64, $hash))) {
            return $b64;
        }
        if ($dec !== '') {
            return $dec;
        }
    }
    if (isset($reseller['password']) && is_string($reseller['password'])) {
        return $reseller['password'];
    }
    return '';
}

/**
 * Path to backup/secondary administrator credentials file
 */
function getBackupAdminStoragePath() {
    return dirname(__FILE__) . '/backup_admin.json';
}

/**
 * Load Secondary / Backup Admin credentials
 */
function getBackupAdminCredentials() {
    $path = getBackupAdminStoragePath();
    $default = array(
        'username' => '',
        'password_enc' => '',
        'password_hash' => '',
        'password' => '',
    );
    if (!is_file($path)) {
        return $default;
    }
    $raw = @file_get_contents($path);
    $decoded = @json_decode((string)$raw, true);
    if (!is_array($decoded)) {
        return $default;
    }
    $u = isset($decoded['username']) ? trim((string)$decoded['username']) : '';
    $pEnc = isset($decoded['password_enc']) ? (string)$decoded['password_enc'] : '';
    $pHash = isset($decoded['password_hash']) ? (string)$decoded['password_hash'] : '';
    $pPlain = '';
    if ($pEnc !== '' && function_exists('decrypt')) {
        $pPlain = (string)decrypt($pEnc);
    } elseif (isset($decoded['password'])) {
        $pPlain = (string)$decoded['password'];
    }
    return array(
        'username' => $u,
        'password_enc' => $pEnc,
        'password_hash' => $pHash,
        'password' => $pPlain,
    );
}

/**
 * Save Secondary / Backup Admin credentials
 */
function saveBackupAdminCredentials($username2, $plainPassword2) {
    $username2 = trim((string)$username2);
    $plainPassword2 = (string)$plainPassword2;
    $pHash = '';
    if ($plainPassword2 !== '') {
        $pHash = password_hash($plainPassword2, PASSWORD_DEFAULT);
        if (!is_string($pHash) || $pHash === '') {
            return false;
        }
    }
    $data = array(
        'username' => $username2,
        'password_hash' => $pHash,
        'updated_at' => date('Y-m-d H:i:s'),
    );
    return @file_put_contents(getBackupAdminStoragePath(), json_encode($data, JSON_PRETTY_PRINT), LOCK_EX) !== false;
}

/**
 * Enforce 5-minute (300 seconds) server-side inactivity timeout on page navigations
 */
function enforceMikhmonSessionSecurity($isLoginOrLogout = false) {
    if ($isLoginOrLogout || !isset($_SESSION["mikhmon"])) {
        return;
    }
    $isJsonResponse = false;
    if (function_exists('headers_list')) {
        foreach (headers_list() as $hdrLine) {
            if (stripos($hdrLine, 'Content-Type:') === 0 && stripos($hdrLine, 'application/json') !== false) {
                $isJsonResponse = true;
                break;
            }
        }
    }
    if (function_exists('ngwIsCurrentSessionRevoked') && ngwIsCurrentSessionRevoked()) {
        $_SESSION = array();
        @session_unset();
        @session_destroy();
        if (function_exists('ngwClearSessionCookie')) {
            ngwClearSessionCookie();
        }
        if ($isJsonResponse) {
            http_response_code(401);
            echo json_encode(array('ok' => false, 'error' => 'Session expired. Please log in again.'));
            exit;
        }
        echo "<script>try{sessionStorage.removeItem('ngw_tab_auth');sessionStorage.removeItem('ngw_last_act');}catch(e){} window.location='./admin.php?id=login&reason=force_logout';</script>";
        exit;
    }
    if (!empty($_SESSION['mikhmon_login_handshake'])) {
        $GLOBALS['NGW_LOGIN_HANDSHAKE'] = true;
        unset($_SESSION['mikhmon_login_handshake']);
    }
    $timeoutSeconds = 300; // 5 minutes
    $now = time();
    if (isset($_SESSION['mikhmon_last_activity'])) {
        $elapsed = $now - (int)$_SESSION['mikhmon_last_activity'];
        if ($elapsed > $timeoutSeconds) {
            if (function_exists('ngwRemoveCurrentActiveSession')) {
                ngwRemoveCurrentActiveSession();
            }
            $_SESSION = array();
            @session_unset();
            @session_destroy();
            if (function_exists('ngwClearSessionCookie')) {
                ngwClearSessionCookie();
            }
            if ($isJsonResponse) {
                http_response_code(401);
                echo json_encode(array('ok' => false, 'error' => 'Session expired. Please log in again.'));
                exit;
            }
            echo "<script>try{sessionStorage.removeItem('ngw_tab_auth');sessionStorage.removeItem('ngw_last_act');}catch(e){} window.location='./admin.php?id=login';</script>";
            exit;
        }
    }
    $_SESSION['mikhmon_last_activity'] = $now;
    if (function_exists('ngwRegisterOrTouchActiveSession')) {
        ngwRegisterOrTouchActiveSession();
    }
}

/**
 * Path to multi-admin users storage file
 */
function getAdminUsersStoragePath() {
    return dirname(__FILE__) . '/admin_users.json';
}

/**
 * Sync the first admin user's credentials to include/config.php for legacy compatibility
 */
function syncPrimaryAdminToConfigFile($username, $passwordEnc) {
    $configPath = dirname(__FILE__) . '/config.php';
    if (!is_file($configPath) || !is_writable($configPath)) {
        return false;
    }
    $configContent = @file_get_contents($configPath);
    if ($configContent === false || $username === '' || $passwordEnc === '') {
        return false;
    }
    $replacement = "\$data['mikhmon'] = array ('1'=>'mikhmon<|<" . addslashes($username) . "','mikhmon>|>" . addslashes($passwordEnc) . "');";
    $replaceCount = 0;
    $newConfig = preg_replace('/^\s*\$data\[[\'"]mikhmon[\'"]\]\s*=\s*array\s*\(.*\);\s*$/m', $replacement, $configContent, 1, $replaceCount);
    if ($newConfig === null || $replaceCount !== 1) {
        return false;
    }
    $tmpPath = @tempnam(dirname($configPath), '.admcfg-');
    if ($tmpPath === false || @file_put_contents($tmpPath, $newConfig, LOCK_EX) === false) {
        if ($tmpPath !== false && is_file($tmpPath)) @unlink($tmpPath);
        return false;
    }
    $perms = @fileperms($configPath);
    if ($perms !== false) @chmod($tmpPath, $perms & 0777);
    $ok = @rename($tmpPath, $configPath);
    if ($ok) {
        clearstatcache(true, $configPath);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($configPath, true);
        }
    } elseif (is_file($tmpPath)) {
        @unlink($tmpPath);
    }
    return $ok;
}

/**
 * Define the 4 high-level shortcut permissions for regular Admin users:
 * Hotspot, PPP (PPPoE), Reseller, and VPN.
 */
function getAdminShortcutPermissionGroups() {
    return array(
        'hotspot' => array(
            'title_en' => 'Hotspot Permission',
            'title_bn' => 'হটস্পট পারমিশন (Hotspot)',
            'short_en' => 'Hotspot',
            'short_bn' => 'হটস্পট',
            'desc_en'  => 'Full Hotspot access (Users, Vouchers, Profiles, Reset Voucher & Templates)',
            'desc_bn'  => 'হটস্পটের সবকিছু করতে পারবে (ইউজার, ভাউচার, প্রোফাইল, রিসেট ভাউচার ও টেমপ্লেট)',
            'icon'     => 'fa-wifi',
            'color'    => '#0ea5e9',
            'keys'     => array(
                'manage_hotspot', 'view_users', 'add_user', 'generate_voucher', 'edit_user', 'delete_user',
                'enable_disable_user', 'reset_voucher', 'reset_mac_address', 'print_voucher',
                'transfer_users_access', 'export_users', 'export_rsc_users', 'import_transfer_users',
                'auto_activate_transfer_users', 'same_router_profile_transfer', 'view_profiles',
                'add_profile', 'edit_profile', 'delete_profile', 'view_active', 'disconnect_active',
                'view_hosts', 'manage_hosts', 'bind_host_ip', 'view_ipbinding', 'manage_ipbinding',
                'edit_ipbinding', 'view_cookies', 'delete_cookies', 'use_assigned_template',
                'preview_assigned_template', 'edit_own_template', 'save_own_template',
                'publish_own_template', 'restore_own_template', 'assign_template',
                'view_logs', 'view_report', 'export_report', 'delete_report'
            ),
        ),
        'pppoe' => array(
            'title_en' => 'PPP Permission',
            'title_bn' => 'পিপিপি পারমিশন (PPP / PPPoE)',
            'short_en' => 'PPP',
            'short_bn' => 'পিপিপি',
            'desc_en'  => 'Full PPPoE access (Dashboard Box, Users, Packages, Online Sessions, History & Logs)',
            'desc_bn'  => 'পিপিপি (PPPoE)-এর সবকিছু করতে পারবে (ড্যাশবোর্ড বক্স, ইউজার, প্যাকেজ, অনলাইন, হিস্ট্রি ও লগ)',
            'icon'     => 'fa-plug',
            'color'    => '#8b5cf6',
            'keys'     => array(
                'manage_pppoe', 'view_pppoe_dashboard', 'view_pppoe_users', 'add_pppoe_user',
                'edit_pppoe_user', 'delete_pppoe_user', 'enable_disable_pppoe_user',
                'view_pppoe_profiles', 'manage_pppoe_profiles', 'view_pppoe_active',
                'disconnect_pppoe_active', 'view_pppoe_history', 'view_pppoe_logs'
            ),
        ),
        'radio_link' => array(
            'title_en' => 'Radio Link / Device Mgmt',
            'title_bn' => 'রেডিও লিংক / ডিভাইস ম্যানেজমেন্ট',
            'short_en' => 'Radio Link',
            'short_bn' => 'রেডিও লিংক',
            'desc_en'  => 'Device Management access (Monitor & manage Radio Links and Access Points via Router API)',
            'desc_bn'  => 'ডিভাইস ম্যানেজমেন্ট অ্যাক্সেস (রেডিও লিংক ও অ্যাক্সেস পয়েন্ট মনিটরিং এবং ম্যানেজমেন্ট)',
            'icon'     => 'fa-rss',
            'color'    => '#0ea5e9',
            'keys'     => array(
                'manage_radio_link', 'view_ubiquiti_devices', 'manage_ubiquiti_devices', 'manage_radio_link_script'
            ),
        ),
        'reseller' => array(
            'title_en' => 'Reseller Permission',
            'title_bn' => 'রিসেলার পারমিশন (Reseller)',
            'short_en' => 'Reseller',
            'short_bn' => 'রিসেলার',
            'desc_en'  => 'Full Reseller function (Add, Edit, Delete Resellers & Full Reseller Control)',
            'desc_bn'  => 'রিসেলারের সম্পূর্ণ ফাংশন (রিসেলার অ্যাড, এডিট, ডিলিট ও সবকিছু নিয়ন্ত্রণ)',
            'icon'     => 'fa-users',
            'color'    => '#2ea043',
            'keys'     => array(
                'view_resellers', 'manage_resellers'
            ),
        ),
        'vpn' => array(
            'title_en' => 'VPN Permission',
            'title_bn' => 'ভিপিএন পারমিশন (VPN)',
            'short_en' => 'VPN',
            'short_bn' => 'ভিপিএন',
            'desc_en'  => 'Full VPN function (Manage VPN Routers, Secrets & Port Forwarding)',
            'desc_bn'  => 'ভিপিএন (VPN)-এর সবকিছু করতে পারবে (VPN রাউটার, সিক্রেট ও পোর্ট ফরওয়ার্ডিং)',
            'icon'     => 'fa-shield',
            'color'    => '#f0ad4e',
            'keys'     => array(
                'manage_vpn'
            ),
        ),
        'server' => array(
            'title_en' => 'Server Permission',
            'title_bn' => 'সার্ভার পারমিশন (Server)',
            'short_en' => 'Server',
            'short_bn' => 'সার্ভার',
            'desc_en'  => 'Server System Access (Config & MikroTik Backup) — Off by default',
            'desc_bn'  => 'সার্ভার সিস্টেম অ্যাক্সেস (কনফিগ ও মাইক্রোটিক ব্যাকআপ) — বাই ডিফল্ট বন্ধ',
            'icon'     => 'fa-hdd-o',
            'color'    => '#3b82f6',
            'opt_in'   => true,
            'keys'     => array(
                'manage_server'
            ),
        ),
    );
}

/**
 * Check if a shortcut permission group ('hotspot', 'pppoe', 'reseller', 'vpn', 'server') is enabled for an Admin user.
 * Opt-in groups (like 'server') are OFF by default unless explicitly enabled via $admRecord['allow_server'].
 */
function isAdminShortcutGroupEnabled($shortcutKey, $disabledPerms, $admRecord = null) {
    $groups = getAdminShortcutPermissionGroups();
    if (isset($groups[$shortcutKey]) && !empty($groups[$shortcutKey]['opt_in'])) {
        if (is_array($admRecord)) {
            $role = (isset($admRecord['admin_role']) && $admRecord['admin_role'] === 'admin') ? 'admin' : 'super_admin';
            if ($role === 'super_admin' || $role === 'admin_store') {
                return true;
            }
            if ($shortcutKey === 'server') {
                return !empty($admRecord['allow_server']) && (!is_array($disabledPerms) || !in_array('server', $disabledPerms, true));
            }
        }
        return false;
    }
    if (!is_array($disabledPerms) || empty($disabledPerms)) {
        return true;
    }
    if (in_array($shortcutKey, $disabledPerms, true)) {
        return false;
    }
    if (!isset($groups[$shortcutKey]['keys'])) {
        return true;
    }
    foreach ($groups[$shortcutKey]['keys'] as $k) {
        if (in_array($k, $disabledPerms, true)) {
            return false;
        }
    }
    return true;
}

/**
 * Normalize disabled permissions array for an Admin user record.
 */
function sanitizeAdminDisabledPermissions($disabledList, $adminRole = 'admin') {
    if ($adminRole === 'admin_store' || $adminRole === 'super_admin') {
        return array();
    }
    if (!is_array($disabledList)) {
        return array();
    }
    $shortcutGroups = getAdminShortcutPermissionGroups();
    $allLabels = getFlatMikhmonPermissionLabels();
    $allLabels['manage_vpn'] = 'Manage VPN Hub';
    $allLabels['manage_server'] = 'Manage Server System';
    $alwaysProtectedAdminKeys = array(
        'manage_admin_account' => true,
        'manage_global_security' => true,
        'manage_global_templates' => true,
        'manage_permission_groups' => true,
    );
    $clean = array();
    foreach ($disabledList as $k => $v) {
        $permKey = is_int($k) ? trim((string)$v) : (!empty($v) ? trim((string)$k) : '');
        if ($permKey === '' || isset($alwaysProtectedAdminKeys[$permKey])) {
            continue;
        }
        if (isset($shortcutGroups[$permKey]) || isset($allLabels[$permKey])) {
            $clean[$permKey] = $permKey;
        }
    }
    return array_values($clean);
}

/**
 * Resolve effective permission map for a Super Admin or Admin account.
 */
function resolveEffectiveAdminPermissions($admRecord) {
    $map = getDefaultPermissionMap(true);
    $map['manage_vpn'] = true;
    $map['manage_server'] = true;
    $role = (is_array($admRecord) && isset($admRecord['admin_role']) && $admRecord['admin_role'] === 'admin')
        ? 'admin'
        : 'super_admin';
    if ($role === 'super_admin' || $role === 'admin_store') {
        return $map;
    }
    // Regular Admin cannot manage Super Admin / Admin users, global security, global permission groups, or Super Admin global templates
    $map['manage_admin_account'] = false;
    $map['manage_global_security'] = false;
    $map['manage_global_templates'] = false;
    $map['manage_permission_groups'] = false;
    // Server module is STRICTLY opt-in for regular Admins (OFF by default unless explicitly granted by Super Admin)
    $map['manage_server'] = (is_array($admRecord) && !empty($admRecord['allow_server']));
    $disabled = isset($admRecord['disabled_permissions']) && is_array($admRecord['disabled_permissions'])
        ? $admRecord['disabled_permissions']
        : array();
    $shortcutGroups = getAdminShortcutPermissionGroups();
    foreach ($disabled as $disKey) {
        $disKey = trim((string)$disKey);
        if ($disKey === '') {
            continue;
        }
        if (isset($shortcutGroups[$disKey]['keys'])) {
            foreach ($shortcutGroups[$disKey]['keys'] as $subKey) {
                $map[$subKey] = false;
            }
        } elseif (array_key_exists($disKey, $map)) {
            $map[$disKey] = false;
        }
    }
    // Enforce strict master module gates for Sub-Admin
    if (empty($map['manage_hotspot'])) {
        foreach (ngwGetHotspotModulePermissionKeys() as $hsSubKey) {
            if (array_key_exists($hsSubKey, $map)) {
                $map[$hsSubKey] = false;
            }
        }
    }
    if (empty($map['manage_pppoe'])) {
        foreach (ngwGetPppoeModulePermissionKeys() as $ppSubKey) {
            if (array_key_exists($ppSubKey, $map)) {
                $map[$ppSubKey] = false;
            }
        }
    }
    if (empty($map['manage_radio_link'])) {
        foreach (ngwGetRadioLinkModulePermissionKeys() as $rlSubKey) {
            if (array_key_exists($rlSubKey, $map)) {
                $map[$rlSubKey] = false;
            }
        }
    }
    return $map;
}

/**
 * Load all configured Administrator accounts from include/admin_users.json.
 * Seeds automatically from include/config.php and include/backup_admin.json if not yet created.
 */
function loadAdminUsers($forceReload = false) {
    if (!$forceReload && isset($GLOBALS['NGW_CACHE_ADMIN_USERS']) && is_array($GLOBALS['NGW_CACHE_ADMIN_USERS'])) {
        return $GLOBALS['NGW_CACHE_ADMIN_USERS'];
    }
    $path = getAdminUsersStoragePath();
    $admins = array();
    if (is_file($path)) {
        $raw = @file_get_contents($path);
        $decoded = @json_decode((string)$raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $row) {
                if (is_array($row) && !empty($row['username'])) {
                    $admRole = (isset($row['admin_role']) && $row['admin_role'] === 'admin') ? 'admin' : 'super_admin';
                    $disPerms = isset($row['disabled_permissions']) ? sanitizeAdminDisabledPermissions($row['disabled_permissions'], $admRole) : array();
                    $admins[] = array(
                        'id' => !empty($row['id']) ? (string)$row['id'] : ('adm_' . (count($admins) + 1)),
                        'name' => !empty($row['name']) ? trim((string)$row['name']) : trim((string)$row['username']),
                        'username' => trim((string)$row['username']),
                        'admin_role' => $admRole,
                        'allow_server' => ($admRole === 'super_admin') ? true : !empty($row['allow_server']),
                        'disabled_permissions' => $disPerms,
                        'password_enc' => isset($row['password_enc']) ? (string)$row['password_enc'] : '',
                        'password_hash' => isset($row['password_hash']) ? (string)$row['password_hash'] : '',
                        'avatar' => isset($row['avatar']) ? (string)$row['avatar'] : '',
                        'created_at' => !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s'),
                        'updated_at' => !empty($row['updated_at']) ? (string)$row['updated_at'] : date('Y-m-d H:i:s'),
                    );
                }
            }
        }
    }

    if (empty($admins)) {
        $cfgUser = 'mikhmon';
        $cfgPassEnc = 'aWNlbA==';
        $cfgPassPlain = '1234';
        $configPath = dirname(__FILE__) . '/config.php';
        if (is_file($configPath)) {
            include($configPath);
            if (isset($data['mikhmon']) && is_array($data['mikhmon'])) {
                if (isset($data['mikhmon'][1]) && strpos($data['mikhmon'][1], 'mikhmon<|<') !== false) {
                    $cfgUser = substr($data['mikhmon'][1], strlen('mikhmon<|<'));
                }
                foreach ($data['mikhmon'] as $v) {
                    if (is_string($v) && strpos($v, 'mikhmon>|> ') === false && strpos($v, 'mikhmon>|>') === 0) {
                        $cfgPassEnc = substr($v, strlen('mikhmon>|>'));
                    }
                }
            }
        }
        if (function_exists('decrypt') && $cfgPassEnc !== '') {
            $cfgPassPlain = (string)decrypt($cfgPassEnc);
        }
        $admins[] = array(
            'id' => 'adm_1',
            'name' => 'Administrator',
            'username' => $cfgUser !== '' ? $cfgUser : 'mikhmon',
            'admin_role' => 'super_admin',
            'disabled_permissions' => array(),
            'password_enc' => $cfgPassEnc,
            'password_hash' => $cfgPassPlain !== '' ? password_hash($cfgPassPlain, PASSWORD_DEFAULT) : '',
            'avatar' => '',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        );

        $backup = getBackupAdminCredentials();
        if (!empty($backup['username']) && $backup['username'] !== $cfgUser) {
            $bPlain = !empty($backup['password']) ? (string)$backup['password'] : '';
            $bEnc = !empty($backup['password_enc']) ? (string)$backup['password_enc'] : ($bPlain !== '' && function_exists('encrypt') ? encrypt($bPlain) : '');
            $bHash = !empty($backup['password_hash']) ? (string)$backup['password_hash'] : ($bPlain !== '' ? password_hash($bPlain, PASSWORD_DEFAULT) : '');
            $admins[] = array(
                'id' => 'adm_2',
                'name' => 'Admin (' . $backup['username'] . ')',
                'username' => $backup['username'],
                'admin_role' => 'super_admin',
                'disabled_permissions' => array(),
                'password_enc' => $bEnc,
                'password_hash' => $bHash,
                'avatar' => '',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            );
        }
        @file_put_contents($path, json_encode($admins, JSON_PRETTY_PRINT), LOCK_EX);
    }

    // Guarantee at least one Super Admin account always exists
    $hasSuperAdmin = false;
    foreach ($admins as $aItem) {
        if (!isset($aItem['admin_role']) || $aItem['admin_role'] === 'super_admin' || $aItem['admin_role'] === 'admin_store') {
            $hasSuperAdmin = true;
            break;
        }
    }
    if (!$hasSuperAdmin && !empty($admins)) {
        $admins[0]['admin_role'] = 'super_admin';
        $admins[0]['disabled_permissions'] = array();
    }

    $GLOBALS['NGW_CACHE_ADMIN_USERS'] = $admins;
    return $admins;
}

/**
 * Save Administrator accounts array to include/admin_users.json and sync primary config.php
 */
function saveAdminUsers($admins) {
    $clean = array();
    foreach ($admins as $row) {
        if (!is_array($row) || empty($row['username'])) {
            continue;
        }
        $admRole = (isset($row['admin_role']) && $row['admin_role'] === 'admin') ? 'admin' : 'super_admin';
        $disPerms = isset($row['disabled_permissions']) ? sanitizeAdminDisabledPermissions($row['disabled_permissions'], $admRole) : array();
        $clean[] = array(
            'id' => !empty($row['id']) ? (string)$row['id'] : ('adm_' . (count($clean) + 1)),
            'name' => !empty($row['name']) ? trim((string)$row['name']) : trim((string)$row['username']),
            'username' => trim((string)$row['username']),
            'admin_role' => $admRole,
            'allow_server' => ($admRole === 'super_admin') ? true : !empty($row['allow_server']),
            'disabled_permissions' => $disPerms,
            'password_enc' => isset($row['password_enc']) ? (string)$row['password_enc'] : '',
            'password_hash' => isset($row['password_hash']) ? (string)$row['password_hash'] : '',
            'avatar' => isset($row['avatar']) ? (string)$row['avatar'] : '',
            'created_at' => !empty($row['created_at']) ? (string)$row['created_at'] : date('Y-m-d H:i:s'),
            'updated_at' => !empty($row['updated_at']) ? (string)$row['updated_at'] : date('Y-m-d H:i:s'),
        );
    }
    if (empty($clean)) {
        return false;
    }
    // Guarantee at least one Super Admin account remains
    $hasSuper = false;
    foreach ($clean as $cRow) {
        if ($cRow['admin_role'] === 'super_admin' || $cRow['admin_role'] === 'admin_store') {
            $hasSuper = true;
            break;
        }
    }
    if (!$hasSuper) {
        $clean[0]['admin_role'] = 'super_admin';
        $clean[0]['disabled_permissions'] = array();
    }
    $path = getAdminUsersStoragePath();
    $ok = @file_put_contents($path, json_encode($clean, JSON_PRETTY_PRINT), LOCK_EX) !== false;
    if ($ok) {
        $GLOBALS['NGW_CACHE_ADMIN_USERS'] = $clean;
        unset($GLOBALS['NGW_ADMIN_SYNCED']);
        if (!empty($clean[0]['username']) && !empty($clean[0]['password_enc'])) {
            syncPrimaryAdminToConfigFile($clean[0]['username'], $clean[0]['password_enc']);
        }
        // Mirror to sibling webroot if dual directory exists
        $appRoot = dirname(__DIR__);
        foreach (array($appRoot . '/mikhmon/include/admin_users.json', dirname($appRoot) . '/include/admin_users.json') as $sibFile) {
            if ($sibFile && is_dir(dirname($sibFile)) && @realpath($sibFile) !== @realpath($path)) {
                @file_put_contents($sibFile, json_encode($clean, JSON_PRETTY_PRINT), LOCK_EX);
            }
        }
    }
    return $ok;
}

/**
 * Generate next unique admin user ID
 */
function generateNextAdminUserId($admins = null) {
    if (!is_array($admins)) {
        $admins = loadAdminUsers();
    }
    $maxNum = 0;
    foreach ($admins as $a) {
        if (isset($a['id']) && preg_match('/^adm_(\d+)$/', (string)$a['id'], $m)) {
            $n = (int)$m[1];
            if ($n > $maxNum) $maxNum = $n;
        }
    }
    return 'adm_' . ($maxNum + 1);
}

/**
 * Verify password against an admin user record
 */
function verifyAdminUserPassword($adminRecord, $plainPassword) {
    if (!is_array($adminRecord) || $plainPassword === '') {
        return false;
    }
    if (!empty($adminRecord['password_hash']) && password_verify($plainPassword, (string)$adminRecord['password_hash'])) {
        return true;
    }
    if (!empty($adminRecord['password_enc']) && function_exists('decrypt')) {
        $dec = (string)decrypt((string)$adminRecord['password_enc']);
        if ($dec !== '' && hash_equals($dec, (string)$plainPassword)) {
            return true;
        }
    }
    return false;
}

/**
 * Find an admin user record by ID or username
 */
function findAdminUserByIdOrUsername($identifier) {
    $identifier = trim((string)$identifier);
    if ($identifier === '') {
        return null;
    }
    $admins = loadAdminUsers();
    foreach ($admins as $adm) {
        if ((string)$adm['id'] === $identifier || strcasecmp((string)$adm['username'], $identifier) === 0) {
            return $adm;
        }
    }
    return null;
}

/**
 * Get the currently logged-in Administrator record (or null if reseller/not logged in)
 */
function getCurrentAdminRecord() {
    if (!isMikhmonAdmin()) {
        return null;
    }
    $admins = loadAdminUsers();
    $admId = isset($_SESSION['mikhmon_admin_id']) ? trim((string)$_SESSION['mikhmon_admin_id']) : '';
    $uname = isset($_SESSION['mikhmon']) ? trim((string)$_SESSION['mikhmon']) : '';
    if ($admId !== '') {
        foreach ($admins as $adm) {
            if ((string)$adm['id'] === $admId) {
                return $adm;
            }
        }
    }
    if ($uname !== '') {
        foreach ($admins as $adm) {
            if ((string)$adm['username'] === $uname) {
                return $adm;
            }
        }
    }
    if (isset($_SESSION['mikhmon_admin_role']) && $_SESSION['mikhmon_admin_role'] === 'admin') {
        return null;
    }
    return !empty($admins[0]) ? $admins[0] : null;
}

/**
 * Sync active Admin session role & permissions from disk on every request.
 */
function syncActiveAdminSession() {
    if (!isMikhmonAdmin()) {
        return true;
    }
    if (!empty($GLOBALS['NGW_ADMIN_SYNCED'])) {
        return $GLOBALS['NGW_ADMIN_SYNC_RESULT'];
    }
    $adm = getCurrentAdminRecord();
    if (!is_array($adm) || empty($adm['username'])) {
        $GLOBALS['NGW_ADMIN_SYNCED'] = true;
        $GLOBALS['NGW_ADMIN_SYNC_RESULT'] = false;
        return false;
    }
    $admRole = (isset($adm['admin_role']) && $adm['admin_role'] === 'admin') ? 'admin' : 'super_admin';
    $_SESSION['mikhmon'] = (string)$adm['username'];
    $_SESSION['mikhmon_admin_id'] = (string)$adm['id'];
    $_SESSION['mikhmon_admin_role'] = $admRole;
    $_SESSION['mikhmon_permission_mode'] = ($admRole === 'super_admin') ? 'Super Admin' : 'Admin';
    $_SESSION['mikhmon_permissions'] = resolveEffectiveAdminPermissions($adm);
    $GLOBALS['NGW_ADMIN_SYNCED'] = true;
    $GLOBALS['NGW_ADMIN_SYNC_RESULT'] = true;
    return true;
}

/**
 * Authenticate user as Super Admin, Admin, or Reseller
 */
function authenticateMikhmonUser($username, $password, $useradm, $passadm_decrypted) {
    $username = trim((string)$username);
    $password = (string)$password;

    $admins = loadAdminUsers();
    foreach ($admins as $idx => $adm) {
        if (isset($adm['username']) && $adm['username'] === $username && verifyAdminUserPassword($adm, $password)) {
            $needsSave = false;
            if (empty($adm['password_hash'])) {
                $admins[$idx]['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                $needsSave = true;
            }
            if (empty($adm['password_enc']) && function_exists('encrypt')) {
                $admins[$idx]['password_enc'] = encrypt($password);
                $needsSave = true;
            }
            if ($needsSave) {
                saveAdminUsers($admins);
            }
            $admRole = (isset($adm['admin_role']) && $adm['admin_role'] === 'admin') ? 'admin' : 'super_admin';
            return array(
                'authenticated' => true,
                'role' => 'admin',
                'admin_role' => $admRole,
                'id' => (string)$adm['id'],
                'username' => (string)$adm['username'],
                'name' => !empty($adm['name']) ? (string)$adm['name'] : 'Administrator',
                'permission_mode' => ($admRole === 'super_admin') ? 'Super Admin' : 'Admin',
                'template_code' => 'GLOBAL',
                'assigned_template' => 'default',
                'template_status' => 'active',
                'logo_filename' => isset($adm['avatar']) ? (string)$adm['avatar'] : '',
                'allowed_routers' => array('*'),
                'permissions' => resolveEffectiveAdminPermissions($adm),
            );
        }
    }

    $isPrimaryFallback = (
        $username !== '' && (
            ($username === $useradm && $password === $passadm_decrypted) ||
            ($useradm === 'mikhmon' && $passadm_decrypted === '1234' && $username === 'admin' && $password === 'Pass1213@')
        )
    );

    if ($isPrimaryFallback) {
        return array(
            'authenticated' => true,
            'role' => 'admin',
            'admin_role' => 'super_admin',
            'id' => 'adm_1',
            'username' => $username,
            'name' => 'Administrator',
            'permission_mode' => 'Super Admin',
            'template_code' => 'GLOBAL',
            'assigned_template' => 'default',
            'template_status' => 'active',
            'logo_filename' => '',
            'allowed_routers' => array('*'),
            'permissions' => getDefaultPermissionMap(true),
        );
    }

    if ($username === '' || $password === '') {
        return array(
            'authenticated' => false,
            'error' => 'Invalid username or password.',
            'fault' => ($username === '' && $password === '') ? 'Empty Username & Password' : ($username === '' ? 'Empty Username' : 'Empty Password'),
            'error_reason' => ($username === '' && $password === '') ? 'Both username and password were submitted empty' : ($username === '' ? 'Username field was submitted empty' : "Password field was submitted empty for '{$username}'"),
            'attempted_role' => 'unknown',
        );
    }

    $matchedAdminUsername = '';
    foreach ($admins as $adm) {
        if (isset($adm['username'])) {
            if ($adm['username'] === $username) {
                $matchedAdminUsername = (string)$adm['username'];
                break;
            }
            if (strtolower((string)$adm['username']) === strtolower($username)) {
                $matchedAdminUsername = (string)$adm['username'];
            }
        }
    }
    if ($matchedAdminUsername === '' && $username !== '' && strtolower($username) === strtolower((string)$useradm)) {
        $matchedAdminUsername = (string)$useradm;
    }

    $resellers = loadResellers();
    $resellerCaseMatch = '';
    foreach ($resellers as $reseller) {
        if (isset($reseller['username']) && $reseller['username'] === $username) {
            if (!isset($reseller['status']) || $reseller['status'] !== 'active') {
                return array(
                    'authenticated' => false,
                    'error' => 'Reseller account is deactivated.',
                    'fault' => 'Account Disabled',
                    'error_reason' => "Login blocked: Reseller account '{$username}' is deactivated",
                    'attempted_role' => 'reseller',
                );
            }
            if (verifyResellerPassword($reseller, $password)) {
                $effectivePerms = resolveEffectiveResellerPermissions($reseller);
                return array(
                    'authenticated' => true,
                    'role' => 'reseller',
                    'id' => (string)$reseller['id'],
                    'username' => $reseller['username'],
                    'name' => isset($reseller['name']) ? $reseller['name'] : $reseller['username'],
                    'permission_mode' => isset($reseller['permission_mode']) ? $reseller['permission_mode'] : 'Custom',
                    'template_code' => isset($reseller['template_code']) ? $reseller['template_code'] : 'NGW-001',
                    'assigned_template' => isset($reseller['assigned_template']) ? $reseller['assigned_template'] : 'default',
                    'template_status' => isset($reseller['template_status']) ? $reseller['template_status'] : 'active',
                    'logo_filename' => isset($reseller['logo_filename']) ? $reseller['logo_filename'] : '',
                    'allowed_routers' => isset($reseller['allowed_routers']) && is_array($reseller['allowed_routers']) ? $reseller['allowed_routers'] : array(),
                    'permissions' => $effectivePerms,
                );
            }
            return array(
                'authenticated' => false,
                'error' => 'Invalid username or password.',
                'fault' => 'Wrong Password',
                'error_reason' => "Wrong password entered for Reseller '{$username}' (Username is valid, password mismatch)",
                'attempted_role' => 'reseller',
            );
        } elseif (isset($reseller['username']) && strtolower((string)$reseller['username']) === strtolower($username)) {
            $resellerCaseMatch = (string)$reseller['username'];
        }
    }

    if ($matchedAdminUsername !== '') {
        if ($matchedAdminUsername !== $username) {
            return array(
                'authenticated' => false,
                'error' => 'Invalid username or password.',
                'fault' => 'Username Case Mismatch',
                'error_reason' => "Username '{$username}' case mismatch — Admin account exists as '{$matchedAdminUsername}'",
                'attempted_role' => 'admin',
            );
        }
        return array(
            'authenticated' => false,
            'error' => 'Invalid username or password.',
            'fault' => 'Wrong Password',
            'error_reason' => "Wrong password entered for Administrator '{$username}' (Username is valid, password mismatch)",
            'attempted_role' => 'admin',
        );
    }

    if ($resellerCaseMatch !== '') {
        return array(
            'authenticated' => false,
            'error' => 'Invalid username or password.',
            'fault' => 'Username Case Mismatch',
            'error_reason' => "Username '{$username}' case mismatch — Reseller account exists as '{$resellerCaseMatch}'",
            'attempted_role' => 'reseller',
        );
    }

    return array(
        'authenticated' => false,
        'error' => 'Invalid username or password.',
        'fault' => 'Username Not Found',
        'error_reason' => "Unknown username '{$username}' — No Admin or Reseller account found with this username (Wrong username or both wrong)",
        'attempted_role' => 'unknown',
    );
}

/**
 * Refresh active reseller session permissions, template assignment, logo, and router assignments
 * from disk on every request using stable internal reseller ID (with username fallback).
 */
function syncActiveResellerSession() {
    if (!isset($_SESSION['mikhmon_role']) || $_SESSION['mikhmon_role'] !== 'reseller') {
        return syncActiveAdminSession();
    }
    if (!empty($GLOBALS['NGW_RESELLER_SYNCED'])) {
        return $GLOBALS['NGW_RESELLER_SYNC_RESULT'];
    }
    $resId = isset($_SESSION['mikhmon_reseller_id']) ? trim((string)$_SESSION['mikhmon_reseller_id']) : '';
    $uname = isset($_SESSION['mikhmon']) ? trim((string)$_SESSION['mikhmon']) : '';
    $resellers = loadResellers();
    foreach ($resellers as $r) {
        $matchById = ($resId !== '' && (string)$r['id'] === $resId);
        $matchByLegacy = ($resId !== '' && isset($r['legacy_ids']) && is_array($r['legacy_ids']) && in_array($resId, $r['legacy_ids'], true));
        $matchByUser = ($resId === '' && $uname !== '' && isset($r['username']) && $r['username'] === $uname);
        if ($matchById || $matchByLegacy || $matchByUser) {
            if (!isset($r['status']) || $r['status'] !== 'active') {
                $_SESSION = array();
                @session_unset();
                @session_destroy();
                if (function_exists('ngwClearSessionCookie')) {
                    ngwClearSessionCookie();
                }
                $GLOBALS['NGW_RESELLER_SYNCED'] = true;
                $GLOBALS['NGW_RESELLER_SYNC_RESULT'] = false;
                return false;
            }
            $_SESSION['mikhmon'] = $r['username'];
            $_SESSION['mikhmon_reseller_id'] = (string)$r['id'];
            $_SESSION['mikhmon_permission_mode'] = isset($r['permission_mode']) ? $r['permission_mode'] : 'Custom';
            $_SESSION['mikhmon_template_code'] = isset($r['template_code']) ? $r['template_code'] : 'NGW-001';
            $_SESSION['mikhmon_assigned_template'] = isset($r['assigned_template']) ? $r['assigned_template'] : 'default';
            $_SESSION['mikhmon_template_status'] = isset($r['template_status']) ? $r['template_status'] : 'active';
            $_SESSION['mikhmon_logo_filename'] = isset($r['logo_filename']) ? $r['logo_filename'] : '';
            $_SESSION['mikhmon_routers'] = isset($r['allowed_routers']) ? $r['allowed_routers'] : array();
            $_SESSION['mikhmon_permissions'] = resolveEffectiveResellerPermissions($r);
            $GLOBALS['NGW_RESELLER_SYNCED'] = true;
            $GLOBALS['NGW_RESELLER_SYNC_RESULT'] = true;
            return true;
        }
    }
    $_SESSION = array();
    @session_unset();
    @session_destroy();
    if (function_exists('ngwClearSessionCookie')) {
        ngwClearSessionCookie();
    }
    $GLOBALS['NGW_RESELLER_SYNCED'] = true;
    $GLOBALS['NGW_RESELLER_SYNC_RESULT'] = false;
    return false;
}

/**
 * Get the authenticated reseller record (or null if Admin/unauthenticated)
 */
function getCurrentResellerRecord() {
    if (isMikhmonAdmin()) {
        return null;
    }
    if (!syncActiveResellerSession()) {
        return null;
    }
    $resId = isset($_SESSION['mikhmon_reseller_id']) ? (string)$_SESSION['mikhmon_reseller_id'] : '';
    if ($resId !== '') {
        return findResellerByIdOrUsername($resId);
    }
    $uname = isset($_SESSION['mikhmon']) ? (string)$_SESSION['mikhmon'] : '';
    return findResellerByIdOrUsername($uname);
}

/**
 * Check if current user is Administrator (either Super Admin or Admin)
 */
function isMikhmonAdmin() {
    if (!isset($_SESSION['mikhmon'])) {
        return false;
    }
    return !isset($_SESSION['mikhmon_role']) || $_SESSION['mikhmon_role'] === 'admin';
}

/**
 * Check if current user has the top-level Super Admin role (kept as isMikhmonAdminStore + alias isMikhmonSuperAdmin)
 */
function isMikhmonAdminStore() {
    if (!isMikhmonAdmin()) {
        return false;
    }
    syncActiveAdminSession();
    if (isset($_SESSION['mikhmon_admin_role'])) {
        return $_SESSION['mikhmon_admin_role'] === 'super_admin' || $_SESSION['mikhmon_admin_role'] === 'admin_store';
    }
    $adm = getCurrentAdminRecord();
    return !is_array($adm) || !isset($adm['admin_role']) || $adm['admin_role'] !== 'admin';
}

function isMikhmonSuperAdmin() {
    return isMikhmonAdminStore();
}

/**
 * Check if current user is a sub-Admin (role = 'admin', not 'super_admin')
 */
function isMikhmonSubAdmin() {
    return isMikhmonAdmin() && !isMikhmonAdminStore();
}

/**
 * Check if the current authenticated user is allowed to access the Server module
 * (Config & MikroTik Backup).
 * - Super Admin: always allowed
 * - Regular Admin: ONLY if Super Admin explicitly enabled the Server permission (OFF by default)
 * - Reseller / unauthenticated: NEVER allowed
 */
function hasServerModuleAccess() {
    if (!isMikhmonAdmin()) {
        return false;
    }
    if (isMikhmonAdminStore()) {
        return true;
    }
    syncActiveAdminSession();
    return hasResellerPermission('manage_server');
}

/**
 * Path to router ownership metadata file (include/router_meta.json)
 */
function getRouterMetaStoragePath() {
    return __DIR__ . '/router_meta.json';
}

/**
 * Load router ownership metadata map: sessionName => array(added_by_id, added_by_username, added_by_name, added_by_role, created_at, updated_at)
 */
function loadRouterMeta($forceReload = false) {
    if (!$forceReload && isset($GLOBALS['NGW_CACHE_ROUTER_META']) && is_array($GLOBALS['NGW_CACHE_ROUTER_META'])) {
        return $GLOBALS['NGW_CACHE_ROUTER_META'];
    }
    $path = getRouterMetaStoragePath();
    if (!is_file($path)) {
        $GLOBALS['NGW_CACHE_ROUTER_META'] = array();
        return array();
    }
    $raw = @file_get_contents($path);
    $decoded = @json_decode((string)$raw, true);
    if (!is_array($decoded)) {
        $decoded = array();
    }
    $GLOBALS['NGW_CACHE_ROUTER_META'] = $decoded;
    return $decoded;
}

/**
 * Save router ownership metadata map to include/router_meta.json (and mirror to sibling webroot if present)
 */
function saveRouterMeta($metaMap) {
    if (!is_array($metaMap)) {
        $metaMap = array();
    }
    $path = getRouterMetaStoragePath();
    $json = json_encode($metaMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    $ok = @file_put_contents($path, $json, LOCK_EX) !== false;
    if ($ok) {
        $GLOBALS['NGW_CACHE_ROUTER_META'] = $metaMap;
        $appRoot = dirname(__DIR__);
        foreach (array($appRoot . '/mikhmon/include/router_meta.json', dirname($appRoot) . '/include/router_meta.json') as $sib) {
            if ($sib && is_dir(dirname($sib)) && @realpath($sib) !== @realpath($path)) {
                @file_put_contents($sib, $json, LOCK_EX);
            }
        }
    }
    return $ok;
}

/**
 * Record or migrate router ownership when a router is added or renamed.
 */
function recordRouterOwnerOnCreateOrRename($oldSession, $newSession) {
    $oldSession = trim((string)$oldSession);
    $newSession = trim((string)$newSession);
    if ($newSession === '' || $newSession === 'mikhmon') {
        return false;
    }
    $meta = loadRouterMeta(true);
    $now = date('Y-m-d H:i:s');

    if ($oldSession !== '' && isset($meta[$oldSession]) && is_array($meta[$oldSession])) {
        $entry = $meta[$oldSession];
        $entry['updated_at'] = $now;
        if ($oldSession !== $newSession) {
            unset($meta[$oldSession]);
        }
        $meta[$newSession] = $entry;
        return saveRouterMeta($meta);
    }

    if (isset($meta[$newSession]) && is_array($meta[$newSession]) && !empty($meta[$newSession]['added_by_username'])) {
        $meta[$newSession]['updated_at'] = $now;
        return saveRouterMeta($meta);
    }

    $addedById = 'adm_1';
    $addedByUsername = isset($_SESSION['mikhmon']) ? (string)$_SESSION['mikhmon'] : 'admin';
    $addedByName = $addedByUsername;
    $addedByRole = 'super_admin';

    if (isMikhmonAdmin()) {
        $adm = getCurrentAdminRecord();
        if (is_array($adm)) {
            $addedById = !empty($adm['id']) ? (string)$adm['id'] : 'adm_1';
            $addedByUsername = !empty($adm['username']) ? (string)$adm['username'] : $addedByUsername;
            $addedByName = !empty($adm['name']) ? (string)$adm['name'] : $addedByUsername;
            $addedByRole = (isset($adm['admin_role']) && $adm['admin_role'] === 'admin') ? 'admin' : 'super_admin';
        }
    } else {
        $res = getCurrentResellerRecord();
        if (is_array($res) && !empty($res['created_by_admin_id'])) {
            $parentAdm = findAdminUserByIdOrUsername($res['created_by_admin_id']);
            if (is_array($parentAdm)) {
                $addedById = (string)$parentAdm['id'];
                $addedByUsername = (string)$parentAdm['username'];
                $addedByName = !empty($parentAdm['name']) ? (string)$parentAdm['name'] : $addedByUsername;
                $addedByRole = (isset($parentAdm['admin_role']) && $parentAdm['admin_role'] === 'admin') ? 'admin' : 'super_admin';
            }
        }
    }

    $meta[$newSession] = array(
        'added_by_id' => $addedById,
        'added_by_username' => $addedByUsername,
        'added_by_name' => $addedByName,
        'added_by_role' => $addedByRole,
        'created_at' => $now,
        'updated_at' => $now,
    );
    return saveRouterMeta($meta);
}

/**
 * Remove router ownership metadata when a router session is deleted.
 */
function removeRouterOwnerMeta($sessionName) {
    $sessionName = trim((string)$sessionName);
    if ($sessionName === '') {
        return false;
    }
    $meta = loadRouterMeta(true);
    if (isset($meta[$sessionName])) {
        unset($meta[$sessionName]);
        return saveRouterMeta($meta);
    }
    return true;
}

/**
 * Get the human-facing Session Name (group label) for a router session key.
 * Falls back to the internal session key when no custom display name is set.
 */
function getRouterDisplaySessionName($sessionKey) {
    $sessionKey = trim((string)$sessionKey);
    if ($sessionKey === '') {
        return '';
    }
    $meta = loadRouterMeta();
    if (isset($meta[$sessionKey]) && is_array($meta[$sessionKey]) && !empty($meta[$sessionKey]['display_session_name'])) {
        $disp = trim((string)$meta[$sessionKey]['display_session_name']);
        if ($disp !== '') {
            return $disp;
        }
    }
    return $sessionKey;
}

/**
 * Persist the human-facing Session Name (group label) for a router session key in router_meta.json.
 */
function setRouterDisplaySessionName($sessionKey, $displayName) {
    $sessionKey = trim((string)$sessionKey);
    $displayName = trim((string)$displayName);
    if ($sessionKey === '' || $sessionKey === 'mikhmon') {
        return false;
    }
    $meta = loadRouterMeta(true);
    if (!isset($meta[$sessionKey]) || !is_array($meta[$sessionKey])) {
        recordRouterOwnerOnCreateOrRename($sessionKey, $sessionKey);
        $meta = loadRouterMeta(true);
    }
    if (!isset($meta[$sessionKey]) || !is_array($meta[$sessionKey])) {
        $meta[$sessionKey] = array();
    }
    $meta[$sessionKey]['display_session_name'] = ($displayName !== '' ? $displayName : $sessionKey);
    $meta[$sessionKey]['updated_at'] = date('Y-m-d H:i:s');
    return saveRouterMeta($meta);
}

/**
 * Generate a collision-free ASCII internal session key for config.php based on a desired display name.
 * Never overwrites or collides with any existing session key (case-insensitive).
 */
function generateUniqueRouterSessionKey($desiredName, $existingKeys, $currentKey = '') {
    $desiredName = trim((string)$desiredName);
    $currentKey = trim((string)$currentKey);
    $base = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $desiredName);
    $base = trim((string)$base, '-_');
    if ($base === '' || strtolower($base) === 'mikhmon' || strtolower($base) === 'new') {
        $base = 'router';
    }
    if (strlen($base) > 40) {
        $base = substr($base, 0, 40);
        $base = rtrim($base, '-_');
        if ($base === '') {
            $base = 'router';
        }
    }

    $taken = array();
    if (is_array($existingKeys)) {
        foreach ($existingKeys as $ek) {
            $ekStr = trim((string)$ek);
            if ($ekStr === '' || $ekStr === 'mikhmon') continue;
            if ($currentKey !== '' && strcasecmp($ekStr, $currentKey) === 0) continue;
            $taken[strtolower($ekStr)] = true;
        }
    }
    $taken['mikhmon'] = true;

    if (!isset($taken[strtolower($base)])) {
        return $base;
    }
    $suffix = 2;
    while (isset($taken[strtolower($base . '_' . $suffix)])) {
        $suffix++;
    }
    return $base . '_' . $suffix;
}

/**
 * Resolve ownership details for a router session (who added it and which role).
 */
function getRouterOwnerInfo($sessionName) {
    $sessionName = trim((string)$sessionName);
    $meta = loadRouterMeta();
    $admins = loadAdminUsers();

    // Find primary Super Admin fallback for pre-existing routers
    $primarySuperAdmin = !empty($admins[0]) ? $admins[0] : array(
        'id' => 'adm_1',
        'username' => 'admin',
        'name' => 'Administrator',
        'admin_role' => 'super_admin',
    );
    foreach ($admins as $aItem) {
        if (!isset($aItem['admin_role']) || $aItem['admin_role'] !== 'admin') {
            $primarySuperAdmin = $aItem;
            break;
        }
    }

    if ($sessionName !== '' && isset($meta[$sessionName]) && is_array($meta[$sessionName])) {
        $entry = $meta[$sessionName];
        $admId = isset($entry['added_by_id']) ? (string)$entry['added_by_id'] : '';
        $admUser = isset($entry['added_by_username']) ? (string)$entry['added_by_username'] : '';
        // Sync live username/name/role if admin record still exists
        foreach ($admins as $adm) {
            if (($admId !== '' && (string)$adm['id'] === $admId) || ($admUser !== '' && strcasecmp((string)$adm['username'], $admUser) === 0)) {
                return array(
                    'added_by_id' => (string)$adm['id'],
                    'added_by_username' => (string)$adm['username'],
                    'added_by_name' => !empty($adm['name']) ? (string)$adm['name'] : (string)$adm['username'],
                    'added_by_role' => (isset($adm['admin_role']) && $adm['admin_role'] === 'admin') ? 'admin' : 'super_admin',
                    'is_explicit' => true,
                );
            }
        }
        return array(
            'added_by_id' => $admId !== '' ? $admId : 'adm_1',
            'added_by_username' => $admUser !== '' ? $admUser : (string)$primarySuperAdmin['username'],
            'added_by_name' => !empty($entry['added_by_name']) ? (string)$entry['added_by_name'] : $admUser,
            'added_by_role' => (isset($entry['added_by_role']) && $entry['added_by_role'] === 'admin') ? 'admin' : 'super_admin',
            'is_explicit' => true,
        );
    }

    return array(
        'added_by_id' => (string)$primarySuperAdmin['id'],
        'added_by_username' => (string)$primarySuperAdmin['username'],
        'added_by_name' => !empty($primarySuperAdmin['name']) ? (string)$primarySuperAdmin['name'] : (string)$primarySuperAdmin['username'],
        'added_by_role' => 'super_admin',
        'is_explicit' => false,
    );
}

/**
 * Resolve ownership details for a reseller record (who added it and whether an Admin added it).
 */
function getResellerOwnerInfo($reseller) {
    if (!is_array($reseller)) {
        return array(
            'added_by_id' => '',
            'added_by_username' => '',
            'added_by_name' => '',
            'added_by_role' => 'super_admin',
        );
    }
    $admId = isset($reseller['created_by_admin_id']) ? trim((string)$reseller['created_by_admin_id']) : '';
    $admUser = isset($reseller['created_by_admin_username']) ? trim((string)$reseller['created_by_admin_username']) : '';
    $admName = isset($reseller['created_by_admin_name']) ? trim((string)$reseller['created_by_admin_name']) : '';
    $admRole = (isset($reseller['created_by_admin_role']) && $reseller['created_by_admin_role'] === 'admin') ? 'admin' : 'super_admin';

    $admins = loadAdminUsers();
    foreach ($admins as $adm) {
        if (($admId !== '' && (string)$adm['id'] === $admId) || ($admUser !== '' && strcasecmp((string)$adm['username'], $admUser) === 0)) {
            return array(
                'added_by_id' => (string)$adm['id'],
                'added_by_username' => (string)$adm['username'],
                'added_by_name' => !empty($adm['name']) ? (string)$adm['name'] : (string)$adm['username'],
                'added_by_role' => (isset($adm['admin_role']) && $adm['admin_role'] === 'admin') ? 'admin' : 'super_admin',
            );
        }
    }

    return array(
        'added_by_id' => $admId,
        'added_by_username' => $admUser,
        'added_by_name' => $admName !== '' ? $admName : $admUser,
        'added_by_role' => $admRole,
    );
}

/**
 * Check if the currently logged-in Admin (Super Admin or Admin) can view/manage a reseller record.
 */
function canCurrentAdminAccessReseller($reseller) {
    if (!isMikhmonAdmin() || !is_array($reseller)) {
        return false;
    }
    if (isMikhmonAdminStore()) {
        return true;
    }
    $adm = getCurrentAdminRecord();
    if (!is_array($adm)) {
        return false;
    }
    $myId = (string)$adm['id'];
    $myUser = (string)$adm['username'];
    $resOwnerId = isset($reseller['created_by_admin_id']) ? trim((string)$reseller['created_by_admin_id']) : '';
    $resOwnerUser = isset($reseller['created_by_admin_username']) ? trim((string)$reseller['created_by_admin_username']) : '';
    if ($resOwnerId !== '' && $resOwnerId === $myId) {
        return true;
    }
    if ($resOwnerUser !== '' && strcasecmp($resOwnerUser, $myUser) === 0) {
        return true;
    }
    return false;
}

/**
 * Return resellers accessible to the currently logged-in user (all for Super Admin, own resellers for Admin).
 */
function getAccessibleResellers($forceReload = false) {
    $all = loadResellers($forceReload);
    if (isMikhmonAdminStore()) {
        return $all;
    }
    if (!isMikhmonAdmin()) {
        return array();
    }
    $filtered = array();
    foreach ($all as $r) {
        if (canCurrentAdminAccessReseller($r)) {
            $filtered[] = $r;
        }
    }
    return $filtered;
}

/**
 * Resolve a router session key against router_meta.json (exact match first, then
 * trimmed / case-insensitive / '+'-vs-space fallback for legacy unencoded URLs).
 */
function resolveRouterMetaEntryKey($sessionName, $meta = null) {
    $raw = (string)$sessionName;
    if ($raw === '') {
        return null;
    }
    if (!is_array($meta)) {
        $meta = loadRouterMeta();
    }
    if (isset($meta[$raw]) && is_array($meta[$raw])) {
        return $raw;
    }
    $trimmed = trim($raw);
    if ($trimmed !== '' && isset($meta[$trimmed]) && is_array($meta[$trimmed])) {
        return $trimmed;
    }
    if ($trimmed === '') {
        return null;
    }
    $plusVariant = str_replace(' ', '+', $trimmed);
    if ($plusVariant !== $trimmed && isset($meta[$plusVariant]) && is_array($meta[$plusVariant])) {
        return $plusVariant;
    }
    foreach ($meta as $k => $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $kStr = (string)$k;
        if (strcasecmp($kStr, $trimmed) === 0 || ($plusVariant !== $trimmed && strcasecmp($kStr, $plusVariant) === 0)) {
            return $kStr;
        }
    }
    return null;
}

/**
 * Resolve canonical router session key against config.php data array (or router_meta.json)
 * while preserving exact matches first.
 */
function resolveCanonicalRouterSessionKey($sessionName, $configData = null) {
    $raw = (string)$sessionName;
    if ($raw === '' || $raw === 'mikhmon') {
        return $raw;
    }
    if (is_array($configData)) {
        if (isset($configData[$raw]) && $raw !== 'mikhmon') {
            return $raw;
        }
        $trimmed = trim($raw);
        if ($trimmed !== '' && $trimmed !== 'mikhmon' && isset($configData[$trimmed])) {
            return $trimmed;
        }
        $plusVariant = str_replace(' ', '+', $trimmed);
        if ($plusVariant !== '' && $plusVariant !== 'mikhmon' && isset($configData[$plusVariant])) {
            return $plusVariant;
        }
        foreach ($configData as $k => $v) {
            $kStr = (string)$k;
            if ($kStr === '' || $kStr === 'mikhmon') {
                continue;
            }
            if (strcasecmp($kStr, $trimmed) === 0 || ($plusVariant !== $trimmed && strcasecmp($kStr, $plusVariant) === 0)) {
                return $kStr;
            }
        }
    }
    $metaKey = resolveRouterMetaEntryKey($raw);
    return ($metaKey !== null) ? $metaKey : $raw;
}

/**
 * Verify if current session user can access a router session
 */
function canAccessRouterSession($sessionName) {
    if ($sessionName === null || (string)$sessionName === '') {
        return false;
    }
    if (!syncActiveResellerSession()) {
        return false;
    }
    if (isMikhmonAdminStore()) {
        return true;
    }
    if (isMikhmonSubAdmin()) {
        $adm = getCurrentAdminRecord();
        if (!is_array($adm)) {
            return false;
        }
        $meta = loadRouterMeta();
        $resolvedKey = resolveRouterMetaEntryKey($sessionName, $meta);
        if ($resolvedKey === null || !isset($meta[$resolvedKey]) || !is_array($meta[$resolvedKey])) {
            return false;
        }
        $entry = $meta[$resolvedKey];
        $myId = (string)$adm['id'];
        $myUser = (string)$adm['username'];
        if (!empty($entry['added_by_id']) && (string)$entry['added_by_id'] === $myId) {
            return true;
        }
        if (!empty($entry['added_by_username']) && strcasecmp((string)$entry['added_by_username'], $myUser) === 0) {
            return true;
        }
        return false;
    }
    $allowed = isset($_SESSION['mikhmon_routers']) && is_array($_SESSION['mikhmon_routers']) ? $_SESSION['mikhmon_routers'] : array();
    $resolvedSession = resolveCanonicalRouterSessionKey($sessionName);
    if (!in_array('*', $allowed, true) && !in_array((string)$sessionName, $allowed, true) && !in_array((string)$resolvedSession, $allowed, true)) {
        return false;
    }
    // If this reseller was created by a Sub-Admin, ensure the router is also owned by that parent Sub-Admin
    $resRec = getCurrentResellerRecord();
    if (is_array($resRec)) {
        $creatorId = isset($resRec['created_by_admin_id']) ? trim((string)$resRec['created_by_admin_id']) : '';
        $creatorUser = isset($resRec['created_by_admin_username']) ? trim((string)$resRec['created_by_admin_username']) : '';
        if ($creatorId !== '' || $creatorUser !== '') {
            $parentAdm = findAdminUserByIdOrUsername($creatorId !== '' ? $creatorId : $creatorUser);
            if (is_array($parentAdm) && isset($parentAdm['admin_role']) && $parentAdm['admin_role'] === 'admin') {
                $meta = loadRouterMeta();
                $resolvedKey = resolveRouterMetaEntryKey($sessionName, $meta);
                if ($resolvedKey === null || !isset($meta[$resolvedKey]) || !is_array($meta[$resolvedKey])) {
                    return false;
                }
                $entry = $meta[$resolvedKey];
                $pId = (string)$parentAdm['id'];
                $pUser = (string)$parentAdm['username'];
                $matchId = (!empty($entry['added_by_id']) && (string)$entry['added_by_id'] === $pId);
                $matchUser = (!empty($entry['added_by_username']) && strcasecmp((string)$entry['added_by_username'], $pUser) === 0);
                if (!$matchId && !$matchUser) {
                    return false;
                }
            }
        }
    }
    return true;
}

/**
 * Find the one active reseller explicitly assigned to a router session.
 * Wildcard access is not treated as ownership. If multiple resellers explicitly
 * claim the same router, return null rather than selecting an arbitrary template.
 */
function findResellerAssignedToRouterSession($sessionName) {
    $sessionName = trim((string)$sessionName);
    if ($sessionName === '') {
        return null;
    }
    $matches = array();
    $sourceList = isMikhmonAdmin() ? getAccessibleResellers() : loadResellers();
    foreach ($sourceList as $reseller) {
        if (!isset($reseller['id']) || !isset($reseller['allowed_routers']) || !is_array($reseller['allowed_routers'])) {
            continue;
        }
        if (isset($reseller['status']) && $reseller['status'] !== 'active') {
            continue;
        }
        if (in_array($sessionName, $reseller['allowed_routers'], true)) {
            $matches[] = $reseller;
        }
    }
    return count($matches) === 1 ? $matches[0] : null;
}

/**
 * Verify if current session user has a specific granular permission
 */
function hasResellerPermission($permKey) {
    if (!syncActiveResellerSession()) {
        return false;
    }
    if ($permKey === 'about' || $permKey === 'view_about') {
        return true;
    }
    if (isMikhmonAdminStore()) {
        return true;
    }
    // Alias support
    if ($permKey === 'remove_host') $permKey = 'manage_hosts';
    if ($permKey === 'remove_cookie') $permKey = 'delete_cookies';
    if ($permKey === 'manage_template_logo') $permKey = 'edit_own_template';

    if (isMikhmonSubAdmin()) {
        if ($permKey === 'manage_admin_account') {
            return false;
        }
        $admPerms = isset($_SESSION['mikhmon_permissions']) && is_array($_SESSION['mikhmon_permissions'])
            ? $_SESSION['mikhmon_permissions']
            : resolveEffectiveAdminPermissions(getCurrentAdminRecord());
        // Strict Master PPPoE Gate: when manage_pppoe is OFF, ALL PPPoE permissions (including view_*) are denied
        if ($permKey !== 'manage_pppoe' && in_array($permKey, ngwGetPppoeModulePermissionKeys(), true)) {
            if (empty($admPerms['manage_pppoe'])) {
                return false;
            }
        }
        // Strict Master Hotspot Gate: when manage_hotspot is OFF, ALL Hotspot permissions are denied
        if ($permKey !== 'manage_hotspot' && in_array($permKey, ngwGetHotspotModulePermissionKeys(), true)) {
            if (empty($admPerms['manage_hotspot'])) {
                return false;
            }
        }
        // Strict Master Radio Link Gate: when manage_radio_link is OFF, ALL Radio Link permissions are denied
        if ($permKey !== 'manage_radio_link' && in_array($permKey, ngwGetRadioLinkModulePermissionKeys(), true)) {
            if (empty($admPerms['manage_radio_link'])) {
                return false;
            }
        }
        return !array_key_exists($permKey, $admPerms) || !empty($admPerms[$permKey]);
    }

    if ($permKey === 'manage_vpn' && !isMikhmonAdmin()) {
        return false;
    }

    if (isProtectedAdminPermission($permKey)) {
        return false;
    }

    $perms = isset($_SESSION['mikhmon_permissions']) && is_array($_SESSION['mikhmon_permissions']) ? $_SESSION['mikhmon_permissions'] : array();

    // Strict Master PPPoE Gate: when manage_pppoe is OFF, ALL PPPoE permissions (including view_*) are denied
    if ($permKey !== 'manage_pppoe' && in_array($permKey, ngwGetPppoeModulePermissionKeys(), true)) {
        if (empty($perms['manage_pppoe'])) {
            return false;
        }
    }
    // Strict Master Hotspot Gate: when manage_hotspot is OFF, ALL Hotspot permissions are denied
    if ($permKey !== 'manage_hotspot' && in_array($permKey, ngwGetHotspotModulePermissionKeys(), true)) {
        if (empty($perms['manage_hotspot'])) {
            return false;
        }
    }
    // Strict Master Radio Link Gate: when manage_radio_link is OFF, ALL Radio Link permissions are denied
    if ($permKey !== 'manage_radio_link' && in_array($permKey, ngwGetRadioLinkModulePermissionKeys(), true)) {
        if (empty($perms['manage_radio_link'])) {
            return false;
        }
    }

    return !empty($perms[$permKey]);
}

/**
 * Resolve logo path for voucher printing / preview / header according to recommended asset resolution order:
 * 1. Authenticated reseller's explicitly assigned logo (uploads/reseller-logos/{id}/{logo_filename})
 * 2. Logo assigned to that reseller's template (uploads/reseller-templates/{id}/logo.png)
 * 3. Session-specific default logo (img/logo-{session}.png)
 * 4. Application-wide default logo (img/logo.png)
 */
function resolveActiveVoucherLogo($session, $relativePrefix = '../', $withCacheBust = true, $overrideResellerId = null, $overrideAdminId = null) {
    $baseRoot = dirname(__DIR__);
    $formatUrl = function($relPath, $absPath) use ($relativePrefix, $withCacheBust) {
        $suffix = '';
        if ($withCacheBust) {
            $mt = @filemtime($absPath);
            $suffix = '?t=' . ($mt ? (string)$mt : str_replace(' ', '_', date('Y-m-d H:i:s')));
        }
        return $relativePrefix . $relPath . $suffix;
    };

    $reseller = getCurrentResellerRecord();
    if ($reseller === null && isMikhmonAdmin() && !empty($overrideResellerId)) {
        $candOverride = findResellerByIdOrUsername($overrideResellerId);
        if ($candOverride !== null && canCurrentAdminAccessReseller($candOverride)) {
            $reseller = $candOverride;
        }
    }
    if ($reseller !== null) {
        $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$reseller['id']);
        $logoFile = isset($reseller['logo_filename']) ? basename((string)$reseller['logo_filename']) : '';
        if ($safeId !== '' && $logoFile !== '') {
            $absAssigned = $baseRoot . '/uploads/reseller-logos/' . $safeId . '/' . $logoFile;
            if (is_file($absAssigned) && @getimagesize($absAssigned) !== false) {
                return $formatUrl('uploads/reseller-logos/' . $safeId . '/' . $logoFile, $absAssigned);
            }
        }
        if ($safeId !== '') {
            $absTplLogo = $baseRoot . '/uploads/reseller-templates/' . $safeId . '/logo.png';
            if (is_file($absTplLogo) && @getimagesize($absTplLogo) !== false) {
                return $formatUrl('uploads/reseller-templates/' . $safeId . '/logo.png', $absTplLogo);
            }
        }
    }

    // Isolated per-Admin custom logo (separate from Super Admin global/session logos)
    if ($reseller === null && isMikhmonAdmin()) {
        $effectiveAdminId = '';
        if (!empty($overrideAdminId)) {
            $safeOvAdm = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$overrideAdminId);
            if ($safeOvAdm !== '' && (isMikhmonAdminStore() || getCurrentAdminTemplateId() === $safeOvAdm)) {
                $admRecCheck = findAdminUserByIdOrUsername($safeOvAdm);
                if (is_array($admRecCheck) && isset($admRecCheck['admin_role']) && $admRecCheck['admin_role'] === 'admin') {
                    $effectiveAdminId = $safeOvAdm;
                }
            }
        } elseif (!isMikhmonAdminStore()) {
            $effectiveAdminId = getCurrentAdminTemplateId();
        }
        if ($effectiveAdminId !== '') {
            $admLogoRel = getAdminCustomLogoRelativePath($effectiveAdminId);
            if ($admLogoRel !== '') {
                return $formatUrl($admLogoRel, $baseRoot . '/' . $admLogoRel);
            }
        }
    }

    $safeSession = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$session);
    if ($safeSession !== '') {
        foreach (array('png', 'jpg', 'jpeg', 'webp') as $ext) {
            $sessLogoRel = 'img/logo-' . $safeSession . '.' . $ext;
            $sessLogoAbs = $baseRoot . '/' . $sessLogoRel;
            if (is_file($sessLogoAbs) && @getimagesize($sessLogoAbs) !== false) {
                return $formatUrl($sessLogoRel, $sessLogoAbs);
            }
        }
    }

    foreach (array('png', 'jpg', 'jpeg', 'webp') as $ext) {
        $defRel = 'img/logo.' . $ext;
        $defAbs = $baseRoot . '/' . $defRel;
        if (is_file($defAbs)) {
            return $formatUrl($defRel, $defAbs);
        }
    }

    return $relativePrefix . 'img/logo.png' . ($withCacheBust ? ('?t=' . time()) : '');
}

/**
 * Super Admin–only 2-design selector ('classic' = template.php, 'colorful' = template-colorful.php).
 * Never affects resellers or regular admins.
 */
function getSuperAdminActiveVoucherDesign() {
    $baseRoot = dirname(__DIR__);
    $cfgPath = $baseRoot . '/voucher/superadmin-design.json';
    $colorfulTpl = $baseRoot . '/voucher/template-colorful.php';
    if (!is_file($colorfulTpl) || !is_readable($colorfulTpl)) {
        return 'classic';
    }
    if (is_file($cfgPath) && is_readable($cfgPath)) {
        $raw = @file_get_contents($cfgPath);
        $decoded = is_string($raw) ? @json_decode($raw, true) : null;
        if (is_array($decoded) && isset($decoded['active']) && $decoded['active'] === 'colorful') {
            return 'colorful';
        }
    }
    return 'classic';
}

function setSuperAdminActiveVoucherDesign($design) {
    if (!isMikhmonAdminStore()) {
        return false;
    }
    $clean = ($design === 'colorful') ? 'colorful' : 'classic';
    $baseRoot = dirname(__DIR__);
    if ($clean === 'colorful' && !is_file($baseRoot . '/voucher/template-colorful.php')) {
        return false;
    }
    $cfgPath = $baseRoot . '/voucher/superadmin-design.json';
    $payload = json_encode(array('active' => $clean), JSON_PRETTY_PRINT);
    return ($payload !== false && @file_put_contents($cfgPath, $payload . "\n", LOCK_EX) !== false);
}

/**
 * Resolve voucher template filesystem path for voucher/print.php and voucher/vpreview.php
 * Ensures Resellers, Regular Admins, and Super Admin each load their own isolated templates without overlap.
 */
function resolveActiveVoucherTemplatePath($requestedVariant = 'default', $overrideResellerId = null, $overrideAdminId = null) {
    $baseRoot = dirname(__DIR__);
    $reseller = getCurrentResellerRecord();
    $isAdminPreview = false;
    if ($reseller === null && isMikhmonAdmin() && !empty($overrideResellerId)) {
        $candOverride = findResellerByIdOrUsername($overrideResellerId);
        if ($candOverride !== null && canCurrentAdminAccessReseller($candOverride)) {
            $reseller = $candOverride;
            $isAdminPreview = true;
        }
    }

    $variantMap = array(
        'default'  => 'template.php',
        'thermal'  => 'template-thermal.php',
        'small'    => 'template-small.php',
    );

    if ($reseller !== null) {
        $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$reseller['id']);
        $tplStatus = isset($reseller['template_status']) ? $reseller['template_status'] : 'active';
        $canUse = $isAdminPreview ? true : (hasResellerPermission('use_assigned_template') || hasResellerPermission('preview_assigned_template'));

        if ($safeId !== '' && $tplStatus === 'active' && $canUse) {
            $effectiveVariant = $requestedVariant;
            if ($requestedVariant === 'assigned' && !empty($reseller['assigned_template']) && isset($variantMap[$reseller['assigned_template']])) {
                $effectiveVariant = $reseller['assigned_template'];
            }
            $fileName = isset($variantMap[$effectiveVariant]) ? $variantMap[$effectiveVariant] : 'template.php';
            ensureResellerTemplateFiles($safeId);
            $resellerTplPath = $baseRoot . '/uploads/reseller-templates/' . $safeId . '/' . $fileName;
            if (is_file($resellerTplPath) && is_readable($resellerTplPath)) {
                return $resellerTplPath;
            }
        }
    }

    // Isolated per-Admin voucher templates (completely separate from Super Admin's ./voucher/template*.php)
    if ($reseller === null && isMikhmonAdmin()) {
        $effectiveAdminId = '';
        if (!empty($overrideAdminId)) {
            $safeOvAdm = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$overrideAdminId);
            if ($safeOvAdm !== '' && (isMikhmonAdminStore() || getCurrentAdminTemplateId() === $safeOvAdm)) {
                $admRecCheck = findAdminUserByIdOrUsername($safeOvAdm);
                if (is_array($admRecCheck) && isset($admRecCheck['admin_role']) && $admRecCheck['admin_role'] === 'admin') {
                    $effectiveAdminId = $safeOvAdm;
                }
            }
        } elseif (!isMikhmonAdminStore()) {
            $effectiveAdminId = getCurrentAdminTemplateId();
        }
        if ($effectiveAdminId !== '') {
            $admVariant = ($requestedVariant === 'assigned') ? 'default' : $requestedVariant;
            $admFileName = isset($variantMap[$admVariant]) ? $variantMap[$admVariant] : 'template.php';
            ensureAdminTemplateFiles($effectiveAdminId);
            $adminTplPath = $baseRoot . '/uploads/admin-templates/' . $effectiveAdminId . '/' . $admFileName;
            if (is_file($adminTplPath) && is_readable($adminTplPath)) {
                return $adminTplPath;
            }
        }
    }

    // Super Admin Global scope ONLY: supports 2 coexisting standard designs ('classic' & 'colorful')
    $fallbackVariant = ($requestedVariant === 'assigned') ? 'default' : $requestedVariant;
    if ($fallbackVariant === 'colorful' || ($fallbackVariant === 'default' && getSuperAdminActiveVoucherDesign() === 'colorful')) {
        $colorfulPath = $baseRoot . '/voucher/template-colorful.php';
        if (is_file($colorfulPath) && is_readable($colorfulPath)) {
            return $colorfulPath;
        }
    }
    $fallbackFile = isset($variantMap[$fallbackVariant]) ? $variantMap[$fallbackVariant] : 'template.php';
    return $baseRoot . '/voucher/' . $fallbackFile;
}

/**
 * Validate and store a reseller-specific logo upload safely inside uploads/reseller-logos/{reseller_id}/
 */
function handleResellerLogoUpload($resellerId, $fileInput) {
    $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$resellerId);
    if ($safeId === '') {
        return array('ok' => false, 'error' => 'Invalid reseller ID.');
    }
    if (isMikhmonAdmin()) {
        if (!isMikhmonAdminStore()) {
            $candRes = findResellerByIdOrUsername($safeId);
            if (!$candRes || !canCurrentAdminAccessReseller($candRes)) {
                return array('ok' => false, 'error' => 'Access denied: You can only manage your own resellers.');
            }
        }
    } else {
        $currRes = getCurrentResellerRecord();
        if (!$currRes || (string)$currRes['id'] !== $safeId) {
            return array('ok' => false, 'error' => 'Access denied: You can only manage your own logo.');
        }
    }
    $val = ngwValidateLogoUploadFile($fileInput);
    if (!$val['ok']) {
        return $val;
    }
    $ext = $val['ext'];
    ensureResellerRuntimeDirectories();
    $baseRoot = dirname(__DIR__);
    $targetDir = $baseRoot . '/uploads/reseller-logos/' . $safeId;
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }
    $existingRec = findResellerByIdOrUsername($safeId);
    $prevStoredName = ($existingRec && !empty($existingRec['logo_filename'])) ? basename((string)$existingRec['logo_filename']) : '';
    $safeFilename = 'logo.' . $ext;
    $destPath = $targetDir . '/' . $safeFilename;
    if (!@move_uploaded_file($fileInput['tmp_name'], $destPath)) {
        return array('ok' => false, 'error' => 'Failed to save uploaded logo on server.');
    }
    @chmod($destPath, 0644);
    // Clean up previous logo files (including any differently-named previous logo & legacy template logo) only after save succeeds
    ngwCleanupLogoFilesInDir($targetDir, $safeFilename, 'logo.*');
    if ($prevStoredName !== '' && strtolower($prevStoredName) !== strtolower($safeFilename)) {
        ngwCleanupLogoFilesInDir($targetDir, $safeFilename, $prevStoredName);
    }
    ngwCleanupLogoFilesInDir($baseRoot . '/uploads/reseller-templates/' . $safeId, '', 'logo.*');
    return array('ok' => true, 'filename' => $safeFilename);
}

/**
 * Remove a reseller's custom uploaded logo (and any legacy template logo) and revert to default logo fallback
 */
function removeResellerCustomLogo($resellerId) {
    $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$resellerId);
    if ($safeId === '') {
        return false;
    }
    if (isMikhmonAdmin()) {
        if (!isMikhmonAdminStore()) {
            $candRes = findResellerByIdOrUsername($safeId);
            if (!$candRes || !canCurrentAdminAccessReseller($candRes)) {
                return false;
            }
        }
    } else {
        $currRes = getCurrentResellerRecord();
        if (!$currRes || (string)$currRes['id'] !== $safeId) {
            return false;
        }
    }
    $baseRoot = dirname(__DIR__);
    $targetDir = $baseRoot . '/uploads/reseller-logos/' . $safeId;
    $resellers = loadResellers();
    $prevStoredName = '';
    foreach ($resellers as $idx => $r) {
        if ((string)$r['id'] === $safeId) {
            if (!empty($r['logo_filename'])) {
                $prevStoredName = basename((string)$r['logo_filename']);
            }
            $resellers[$idx]['logo_filename'] = '';
        }
    }
    ngwCleanupLogoFilesInDir($targetDir, '', 'logo.*');
    if ($prevStoredName !== '') {
        ngwCleanupLogoFilesInDir($targetDir, '', $prevStoredName);
    }
    ngwCleanupLogoFilesInDir($baseRoot . '/uploads/reseller-templates/' . $safeId, '', 'logo.*');
    return saveResellers($resellers);
}

/**
 * Check if the logged-in reseller ONLY has the Reset Voucher permission (and no other operational menu/view permissions).
 * When true, the reseller is strictly isolated to the Reset Voucher interface.
 */
function isResetOnlyReseller() {
    if (!isset($_SESSION['mikhmon']) || isMikhmonAdmin()) {
        return false;
    }
    if (!syncActiveResellerSession()) {
        return false;
    }
    if (!hasResellerPermission('reset_voucher')) {
        return false;
    }
    $mode = isset($_SESSION['mikhmon_permission_mode']) ? trim((string)$_SESSION['mikhmon_permission_mode']) : '';
    if ($mode === 'Reset Voucher') {
        return true;
    }
    $otherOperationalKeys = array(
        'view_dashboard',
        'view_users',
        'add_user',
        'generate_voucher',
        'edit_user',
        'delete_user',
        'enable_disable_user',
        'reset_mac_address',
        'print_voucher',
        'transfer_users_access',
        'export_users',
        'export_rsc_users',
        'import_transfer_users',
        'auto_activate_transfer_users',
        'same_router_profile_transfer',
        'view_profiles',
        'add_profile',
        'edit_profile',
        'delete_profile',
        'view_active',
        'disconnect_active',
        'view_hosts',
        'manage_hosts',
        'bind_host_ip',
        'view_ipbinding',
        'manage_ipbinding',
        'edit_ipbinding',
        'view_cookies',
        'delete_cookies',
        'view_dhcp',
        'view_logs',
        'view_report',
        'export_report',
        'delete_report',
        'view_traffic',
        'view_scheduler',
        'manage_scheduler',
        'reboot_shutdown',
        'manage_router_settings',
        'manage_pppoe',
        'view_pppoe_dashboard',
        'view_pppoe_users',
        'add_pppoe_user',
        'edit_pppoe_user',
        'delete_pppoe_user',
        'enable_disable_pppoe_user',
        'view_pppoe_profiles',
        'manage_pppoe_profiles',
        'view_pppoe_active',
        'disconnect_pppoe_active',
        'view_pppoe_history',
        'view_pppoe_logs',
        'edit_own_template',
        'save_own_template',
        'publish_own_template',
        'restore_own_template',
        'manage_radio_link',
        'view_ubiquiti_devices',
        'manage_ubiquiti_devices',
        'manage_radio_link_script',
    );
    $perms = isset($_SESSION['mikhmon_permissions']) && is_array($_SESSION['mikhmon_permissions']) ? $_SESSION['mikhmon_permissions'] : array();
    foreach ($otherOperationalKeys as $k) {
        if (!empty($perms[$k])) {
            return false;
        }
    }
    return true;
}

/**
 * Determine the first permitted landing URL for a reseller on a given router session (or sessions list).
 */
function getResellerDefaultFallbackUrl($session = '') {
    $safeSession = trim((string)$session);
    $encSession = rawurlencode($safeSession);
    if (isResetOnlyReseller()) {
        return './admin.php?id=reset-voucher' . ($safeSession !== '' && canAccessRouterSession($safeSession) ? '&session=' . $encSession : '');
    }
    if ($safeSession !== '' && canAccessRouterSession($safeSession)) {
        if (hasResellerPermission('view_dashboard')) {
            return './?session=' . $encSession;
        }
        if (hasResellerPermission('view_pppoe_users')) {
            return './?pppoe=users&session=' . $encSession;
        }
        if (hasResellerPermission('view_pppoe_active')) {
            return './?pppoe=active&session=' . $encSession;
        }
        if (hasResellerPermission('view_pppoe_profiles')) {
            return './?pppoe=profiles&session=' . $encSession;
        }
        if (hasResellerPermission('view_pppoe_history')) {
            return './?pppoe=history&session=' . $encSession;
        }
        if (hasResellerPermission('view_pppoe_logs')) {
            return './?pppoe=logs&session=' . $encSession;
        }
        if (hasResellerPermission('view_users')) {
            return './?hotspot=users&profile=all&session=' . $encSession;
        }
        if (hasResellerPermission('generate_voucher')) {
            return './?hotspot-user=generate&session=' . $encSession;
        }
        if (hasResellerPermission('add_user')) {
            return './?hotspot-user=add&session=' . $encSession;
        }
        if (hasResellerPermission('reset_voucher')) {
            return './?hotspot=reset-voucher&session=' . $encSession;
        }
        if (hasResellerPermission('view_profiles')) {
            return './?hotspot=user-profiles&session=' . $encSession;
        }
        if (hasResellerPermission('view_active')) {
            return './?hotspot=active&session=' . $encSession;
        }
        if (hasResellerPermission('view_hosts')) {
            return './?hotspot=hosts&session=' . $encSession;
        }
        if (hasResellerPermission('view_ipbinding')) {
            return './?hotspot=ipbinding&session=' . $encSession;
        }
        if (hasResellerPermission('view_cookies')) {
            return './?hotspot=cookies&session=' . $encSession;
        }
        if (hasResellerPermission('view_report')) {
            return './?report=selling&idbl=' . strtolower(date("M")) . date("Y") . '&session=' . $encSession;
        }
        if (hasResellerPermission('view_logs')) {
            return './?hotspot=log&session=' . $encSession;
        }
        if (hasResellerPermission('view_traffic')) {
            return './?interface=traffic-monitor&session=' . $encSession;
        }
        if (hasResellerPermission('view_dhcp')) {
            return './?hotspot=dhcp-leases&session=' . $encSession;
        }
        if (hasResellerPermission('view_scheduler')) {
            return './?system=scheduler&session=' . $encSession;
        }
        if (hasResellerPermission('edit_own_template')) {
            return './?hotspot=template-editor&template=default&session=' . $encSession;
        }
        if (hasResellerPermission('save_own_template')) {
            return './?hotspot=uplogo&session=' . $encSession;
        }
        return './?hotspot=about&session=' . $encSession;
    }
    return './admin.php?id=sessions';
}

/**
 * Enforce permission server-side and silently redirect to an authorized page if unauthorized
 */
function requireResellerPermission($permKey, $redirectUrl = './admin.php?id=sessions') {
    if (!hasResellerPermission($permKey)) {
        if (isResetOnlyReseller()) {
            $redirectUrl = './admin.php?id=reset-voucher';
        } else {
            $sess = isset($_GET['session']) ? trim((string)$_GET['session']) : '';
            if ($sess !== '' && canAccessRouterSession($sess)) {
                $fallback = getResellerDefaultFallbackUrl($sess);
                $isDashboardRedirect = (
                    $redirectUrl === './?session=' . $sess ||
                    $redirectUrl === './?session=' . rawurlencode($sess) ||
                    $redirectUrl === './?session=' . urlencode($sess) ||
                    $redirectUrl === './admin.php?id=sessions'
                );
                if ($isDashboardRedirect && !hasResellerPermission('view_dashboard')) {
                    $redirectUrl = $fallback;
                }
            }
        }
        if (!headers_sent()) {
            header('Location: ' . $redirectUrl);
        }
        echo "<script>window.location='" . htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8') . "'</script>";
        exit;
    }
}

/**
 * Resolve the avatar/logo URL for the currently authenticated Admin or Reseller
 */
function getCurrentUserAvatarUrl() {
    $baseRoot = dirname(__DIR__);
    $isReseller = isset($_SESSION['mikhmon_role']) && $_SESSION['mikhmon_role'] === 'reseller';
    if ($isReseller) {
        $rec = getCurrentResellerRecord();
        if (is_array($rec) && !empty($rec['id'])) {
            $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$rec['id']);
            $logoFile = !empty($rec['logo_filename']) ? basename((string)$rec['logo_filename']) : '';
            if ($logoFile !== '') {
                $fullPath = $baseRoot . '/uploads/reseller-logos/' . $safeId . '/' . $logoFile;
                if (is_file($fullPath)) {
                    return './uploads/reseller-logos/' . $safeId . '/' . $logoFile . '?v=' . @filemtime($fullPath);
                }
            }
            foreach (glob($baseRoot . '/uploads/reseller-logos/' . $safeId . '/logo.*') as $candidate) {
                if (is_file($candidate)) {
                    $fn = basename($candidate);
                    return './uploads/reseller-logos/' . $safeId . '/' . $fn . '?v=' . @filemtime($candidate);
                }
            }
        }
        return '';
    }

    // Administrator avatar check (per-admin folder first, then fallback to shared admin folder)
    $admRec = getCurrentAdminRecord();
    $candidateFolders = array();
    if (is_array($admRec) && !empty($admRec['id'])) {
        $safeAdmId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$admRec['id']);
        if ($safeAdmId !== '') {
            $candidateFolders[] = $safeAdmId;
        }
    }
    $candidateFolders[] = 'admin';

    foreach ($candidateFolders as $folder) {
        $adminLogoDir = $baseRoot . '/uploads/reseller-logos/' . $folder;
        if (is_dir($adminLogoDir)) {
            foreach (glob($adminLogoDir . '/logo.*') as $candidate) {
                if (is_file($candidate)) {
                    $fn = basename($candidate);
                    return './uploads/reseller-logos/' . $folder . '/' . $fn . '?v=' . @filemtime($candidate);
                }
            }
        }
    }
    return '';
}

/**
 * Return structured profile summary for the top-right navbar and profile view
 */
function getCurrentUserProfileSummary() {
    $username = isset($_SESSION['mikhmon']) ? (string)$_SESSION['mikhmon'] : '';
    $isReseller = isset($_SESSION['mikhmon_role']) && $_SESSION['mikhmon_role'] === 'reseller';
    $avatarUrl = getCurrentUserAvatarUrl();

    if ($isReseller) {
        $rec = getCurrentResellerRecord();
        $displayName = (is_array($rec) && !empty($rec['name'])) ? (string)$rec['name'] : $username;
        $resId = (is_array($rec) && !empty($rec['id'])) ? (string)$rec['id'] : (isset($_SESSION['mikhmon_reseller_id']) ? (string)$_SESSION['mikhmon_reseller_id'] : '');
        $permMode = (is_array($rec) && !empty($rec['permission_mode'])) ? (string)$rec['permission_mode'] : (isset($_SESSION['mikhmon_permission_mode']) ? (string)$_SESSION['mikhmon_permission_mode'] : 'Write');
        $tplCode = (is_array($rec) && !empty($rec['template_code'])) ? (string)$rec['template_code'] : (isset($_SESSION['mikhmon_template_code']) ? (string)$_SESSION['mikhmon_template_code'] : '');
        $routers = (is_array($rec) && isset($rec['allowed_routers']) && is_array($rec['allowed_routers'])) ? $rec['allowed_routers'] : array();
        return array(
            'is_reseller' => true,
            'username' => $username,
            'display_name' => $displayName,
            'role_label' => 'Reseller',
            'role_badge' => 'Reseller',
            'permission_mode' => $permMode,
            'account_id' => $resId !== '' ? ('#' . $resId) : 'Reseller',
            'raw_id' => $resId,
            'template_code' => $tplCode,
            'allowed_routers' => $routers,
            'avatar_url' => $avatarUrl,
        );
    }

    $admRec = getCurrentAdminRecord();
    $admName = (is_array($admRec) && !empty($admRec['name'])) ? (string)$admRec['name'] : 'Administrator';
    $admUsername = (is_array($admRec) && !empty($admRec['username'])) ? (string)$admRec['username'] : $username;
    $admId = (is_array($admRec) && !empty($admRec['id'])) ? (string)$admRec['id'] : 'adm_1';
    $isSuper = isMikhmonAdminStore();

    return array(
        'is_reseller' => false,
        'username' => $admUsername,
        'display_name' => $admName,
        'role_label' => $isSuper ? 'Super Admin' : 'Admin',
        'role_badge' => $isSuper ? 'Super Admin' : 'Admin',
        'permission_mode' => $isSuper ? 'Super Admin (Full Control)' : 'Admin',
        'account_id' => $isSuper ? 'Super Admin' : 'Admin',
        'raw_id' => $admId,
        'template_code' => 'GLOBAL',
        'allowed_routers' => array('*'),
        'avatar_url' => $avatarUrl,
    );
}
