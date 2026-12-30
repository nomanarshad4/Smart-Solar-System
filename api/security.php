<?php
// helper functions for sessions, json, and safety checks

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/env.php';

function configure_api_error_handling(): void
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL);
}

function log_internal_error(string $context, Throwable|string $error): void
{
    $message = $error instanceof Throwable
        ? sprintf('%s: %s in %s:%d', get_class($error), $error->getMessage(), $error->getFile(), $error->getLine())
        : $error;

    $logEntry = sprintf("[%s] [VoltGrid:%s] %s\n", date('Y-m-d H:i:s'), $context, $message);
    $logFile  = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'voltgrid_error.log';

    if (@error_log($logEntry, 3, $logFile) === false) {
        error_log($logEntry);
    }
}

function json_response(array $data, int $statusCode = 200): void
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }

    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        log_internal_error('json_response', 'JSON encoding failed: ' . json_last_error_msg());
        http_response_code(500);
        echo '{"ok":false,"error":"Internal serialization error."}';
        exit;
    }

    echo $json;
    exit;
}

function init_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('VOLTGRID_SESSID');
    session_start();
}

function get_csrf_token(): string
{
    init_secure_session();

    if (
        empty($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
        || strlen($_SESSION['csrf_token']) !== 64
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $submittedToken): bool
{
    init_secure_session();

    if (
        empty($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
        || $submittedToken === null
        || $submittedToken === ''
    ) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}

function require_csrf_token(array $payload = []): void
{
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    $bodyToken   = isset($payload['csrf_token']) && is_string($payload['csrf_token'])
        ? $payload['csrf_token']
        : (isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null);

    $token = is_string($headerToken) && $headerToken !== '' ? $headerToken : $bodyToken;

    if (!verify_csrf_token($token)) {
        json_response([
            'ok'    => false,
            'error' => 'Invalid or missing CSRF token. Refresh the page and try again.',
        ], 403);
    }
}

function require_method(string|array $allowedMethods): void
{
    $allowed = array_map('strtoupper', is_array($allowedMethods) ? $allowedMethods : [$allowedMethods]);
    $current = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if (!in_array($current, $allowed, true)) {
        if (!headers_sent()) {
            header('Allow: ' . implode(', ', $allowed));
        }
        json_response([
            'ok'    => false,
            'error' => sprintf('Method %s not allowed.', $current),
        ], 405);
    }
}

function read_json_body(int $maxBytes = 65536): array
{
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    if (strlen($raw) > $maxBytes) {
        json_response([
            'ok'    => false,
            'error' => 'Request payload exceeds maximum allowed size.',
        ], 413);
    }

    try {
        $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        json_response([
            'ok'    => false,
            'error' => 'Malformed JSON payload.',
        ], 400);
    }

    if (!is_array($decoded)) {
        json_response([
            'ok'    => false,
            'error' => 'JSON payload must be an object.',
        ], 400);
    }

    return $decoded;
}

function clamp_int(mixed $value, int $min, int $max, int $default): int
{
    if (is_bool($value) || (!is_int($value) && !is_numeric($value))) {
        return $default;
    }

    $intVal = (int) round((float) $value);
    if ($intVal < $min) {
        return $min;
    }
    if ($intVal > $max) {
        return $max;
    }
    return $intVal;
}

function clamp_float(mixed $value, float $min, float $max, float $default): float
{
    if (is_bool($value) || (!is_float($value) && !is_int($value) && !is_numeric($value))) {
        return $default;
    }

    $floatVal = (float) $value;
    if (!is_finite($floatVal)) {
        return $default;
    }

    if ($floatVal < $min) {
        return $min;
    }
    if ($floatVal > $max) {
        return $max;
    }
    return $floatVal;
}

function validate_bool(mixed $value, bool $default = false): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return ((int) $value) !== 0;
    }
    if (is_string($value)) {
        $filtered = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $filtered ?? $default;
    }
    return $default;
}

function sanitize_string(mixed $value, int $maxLength = 120, string $default = ''): string
{
    if (!is_scalar($value)) {
        return $default;
    }

    $str = trim((string) $value);

    $str = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $str) ?? '';
    $str = trim($str);

    if ($str === '') {
        return $default;
    }

    return function_exists('mb_substr')
        ? mb_substr($str, 0, $maxLength, 'UTF-8')
        : substr($str, 0, $maxLength);
}

function validate_enum(mixed $value, array $allowed, string $default): string
{
    if (!is_string($value)) {
        return $default;
    }

    return in_array($value, $allowed, true) ? $value : $default;
}

configure_api_error_handling();
