<?php
/*
 *  Copyright (C) 2018 Laksamadi Guko.
 *  NextGan WiFi Solution — Per-User Theme Switcher
 */
require_once __DIR__ . '/../include/security.php';
ngwConfigureSecureSession();
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
error_reporting(0);

include_once(__DIR__ . '/../include/theme.php');

$reqUri = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '';
$cleanUrl = preg_replace('/([?&])set-theme=[^&]*(&|$)/', '$1', $reqUri);
$cleanUrl = str_replace('?&', '?', $cleanUrl);
$cleanUrl = preg_replace('/&&+/', '&', $cleanUrl);
$cleanUrl = rtrim($cleanUrl, '?&');

if ($cleanUrl === '' || substr($cleanUrl, -9) === 'index.php' || substr($cleanUrl, -9) === 'admin.php' || substr($cleanUrl, -12) === 'settheme.php' || substr($cleanUrl, -1) === '/') {
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $refParts = @parse_url((string)$_SERVER['HTTP_REFERER']);
        $reqHost = isset($_SERVER['HTTP_HOST']) ? strtolower(explode(':', (string)$_SERVER['HTTP_HOST'])[0]) : '';
        $refHost = isset($refParts['host']) ? strtolower((string)$refParts['host']) : '';
        if ($refHost === '' || ($reqHost !== '' && $refHost === $reqHost)) {
            $refClean = (isset($refParts['path']) ? $refParts['path'] : '/') . (isset($refParts['query']) && $refParts['query'] !== '' ? ('?' . $refParts['query']) : '');
            $refClean = preg_replace('/([?&])set-theme=[^&]*(&|$)/', '$1', $refClean);
            $refClean = str_replace('?&', '?', $refClean);
            $refClean = preg_replace('/&&+/', '&', $refClean);
            $refClean = rtrim($refClean, '?&');
            if ($refClean !== '') {
                $cleanUrl = $refClean;
            }
        }
    }
}
$cleanUrl = str_replace(array("\r", "\n", "\0"), '', (string)$cleanUrl);
if (empty($cleanUrl) || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $cleanUrl) || ($cleanUrl[0] !== '/' && substr($cleanUrl, 0, 2) !== './')) {
    $cleanUrl = './admin.php?id=sessions';
}
$url2 = $cleanUrl;

$gettheme = isset($_GET['set-theme']) ? strtolower(trim((string)$_GET['set-theme'])) : '';
$mtheme = array('dark', 'light', 'blue', 'green', 'pink');

if (!empty($gettheme)) {
    $canSwitchTheme = true;
    if (isset($_SESSION['mikhmon'])) {
        include_once(__DIR__ . '/../include/reseller_acl.php');
        if (function_exists('hasResellerPermission') && !hasResellerPermission('switch_language_theme')) {
            $canSwitchTheme = false;
        }
    }
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
    if (!$canSwitchTheme) {
        session_write_close();
        if ($isAjax) {
            http_response_code(403);
            exit;
        }
        if (!headers_sent()) {
            header('Location: ' . $url2);
            exit;
        }
        echo "<script>window.location.replace(" . json_encode($url2) . ");</script>";
        exit;
    }
    if (in_array($gettheme, $mtheme, true)) {
        ngwSaveCurrentUserTheme($gettheme);
    }
    session_write_close();
    if (!$isAjax && !headers_sent()) {
        header('Location: ' . $url2);
        exit;
    }
    echo "<script>window.location.replace(" . json_encode($url2) . ");</script>";
    exit;
}
?>