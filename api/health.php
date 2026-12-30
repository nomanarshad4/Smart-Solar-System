<?php
// quick check to see if the database and engine work

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_method(['GET', 'HEAD']);

function voltgrid_detect_engine(): string
{
    $engineDir  = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'engine';
    $realEngine = realpath($engineDir);
    if ($realEngine === false) {
        return 'php_fallback';
    }

    $configured = trim((string) (env('OPTIMIZER_BIN', '') ?? ''));
    if ($configured !== '') {
        $realConfigured = realpath($configured);
        if (
            $realConfigured !== false
            && str_starts_with($realConfigured, $realEngine . DIRECTORY_SEPARATOR)
            && is_file($realConfigured)
            && (PHP_OS_FAMILY === 'Windows' || is_executable($realConfigured))
        ) {
            return 'cpp_native';
        }
    }

    $binaryName = PHP_OS_FAMILY === 'Windows' ? 'optimizer.exe' : 'optimizer';
    $candidate  = $realEngine . DIRECTORY_SEPARATOR . $binaryName;

    if (is_file($candidate) && (PHP_OS_FAMILY === 'Windows' || is_executable($candidate))) {
        return 'cpp_native';
    }

    return 'php_fallback';
}

function voltgrid_detect_db(): string
{
    $dbErr = null;
    $pdo   = try_get_db_connection($dbErr);
    if (!$pdo instanceof PDO) {
        return 'offline';
    }

    try {
        $pdo->query('SELECT 1');
        return 'connected';
    } catch (Throwable $e) {
        log_internal_error('health_db_ping', $e);
        return 'offline';
    }
}

json_response([
    'status' => 'ok',
    'engine' => voltgrid_detect_engine(),
    'db'     => voltgrid_detect_db(),
], 200);
