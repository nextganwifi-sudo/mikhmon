<?php
/*
 * Legacy Reset PPPoE endpoint stub.
 * Recovery and Recharge actions now live inside ./?pppoe=users&session=...
 */
error_reporting(0);

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$isDirect = (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__));
$prefix = $isDirect ? '../' : './';

if (!isset($_SESSION['mikhmon'])) {
    header('Location: ' . $prefix . 'admin.php?id=login');
    exit;
}

include_once __DIR__ . '/../include/reseller_acl.php';
requireResellerPermission('manage_pppoe', $prefix . 'admin.php?id=sessions');
requireResellerPermission('view_pppoe_users', $prefix . 'admin.php?id=sessions');

$sessParam = isset($session) && $session !== ''
    ? (string)$session
    : (isset($_GET['session']) ? (string)$_GET['session'] : '');
$target = $prefix . '?pppoe=users' . ($sessParam !== '' ? '&session=' . urlencode($sessParam) : '');

if (!headers_sent()) {
    header('Location: ' . $target);
    exit;
}
echo "<script>window.location=" . json_encode($target) . ";</script>";
exit;
