<?php
/**
 * =============================================================================
 * VoltGrid — Vercel Serverless Front Controller
 * File: /api/router.php
 * =============================================================================
 * Routes root-level PHP pages (index.php, login.php, analytics.php, etc.)
 * through Vercel's PHP serverless runtime while preserving project root cwd.
 * =============================================================================
 */

declare(strict_types=1);

$allowedPages = [
    'index',
    'login',
    'analytics',
    'appliances',
    'report',
    'schedules',
    'settings',
    'simulator',
];

$page = isset($_GET['page']) ? (string) $_GET['page'] : 'index';
$page = preg_replace('/\.php$/', '', trim($page)) ?? 'index';

if (!in_array($page, $allowedPages, true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    exit;
}

$rootDir = dirname(__DIR__);
chdir($rootDir);

$targetFile = $rootDir . DIRECTORY_SEPARATOR . $page . '.php';
if (!is_file($targetFile)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    exit;
}

require $targetFile;
