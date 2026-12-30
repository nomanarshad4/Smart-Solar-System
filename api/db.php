<?php
// connects php to the mysql database

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/env.php';
require_once __DIR__ . '/security.php';

function try_get_db_connection(?string &$errorOut = null): ?PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host    = env('DB_HOST', '127.0.0.1') ?? '127.0.0.1';
    $portRaw = trim((string) (env('DB_PORT', '3306') ?? '3306'));
    $port    = ($portRaw !== '' && ctype_digit($portRaw)) ? $portRaw : '3306';
    $name    = env('DB_NAME', 'voltgrid') ?? 'voltgrid';
    $user    = env('DB_USER', 'root') ?? 'root';
    $pass    = env('DB_PASS', '') ?? '';
    $dbSsl   = validate_bool(env('DB_SSL', 'false'), false);

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $name
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT            => 5,
    ];

    if ($dbSsl && defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $caBundle = '/etc/ssl/certs/ca-certificates.crt';
        if (is_file($caBundle)) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $caBundle;
        }
    }

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
        return $pdo;
    } catch (PDOException $e) {
        log_internal_error('db_connect', $e);
        $errorOut = 'db_unreachable';
        return null;
    }
}

function get_db_connection(): PDO
{
    $err = null;
    $pdo = try_get_db_connection($err);

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    json_response([
        'ok'         => false,
        'error'      => 'Database service is temporarily unavailable. Please check your local MySQL setup.',
        'setup_hint' => 'Start MySQL in XAMPP/WAMP, verify .env credentials, and import sql/schema.sql.',
    ], 503);

    exit;
}

function handle_db_exception(PDOException $e, string $context = 'db_query'): void
{
    log_internal_error($context, $e);
    json_response([
        'ok'    => false,
        'error' => 'A database error occurred while processing your request.',
    ], 500);
}
