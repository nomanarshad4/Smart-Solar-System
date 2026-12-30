<?php
// loads settings from the .env file

declare(strict_types=1);

if (!defined('VOLTGRID_ENV_LOADED')) {
    define('VOLTGRID_ENV_LOADED', true);

    function voltgrid_get_os_env(string $key): ?string
    {
        $osVal = getenv($key);
        if ($osVal !== false) {
            return (string) $osVal;
        }

        if (array_key_exists($key, $_ENV) && (is_string($_ENV[$key]) || is_numeric($_ENV[$key]))) {
            return (string) $_ENV[$key];
        }

        if (array_key_exists($key, $_SERVER) && (is_string($_SERVER[$key]) || is_numeric($_SERVER[$key]))) {
            return (string) $_SERVER[$key];
        }

        return null;
    }

    function voltgrid_load_env(string $envPath): array
    {
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }

        $cache = [
            'DB_HOST'       => '127.0.0.1',
            'DB_PORT'       => '3306',
            'DB_NAME'       => 'voltgrid',
            'DB_USER'       => 'root',
            'DB_PASS'       => '',
            'DB_SSL'        => 'false',
            'APP_ENV'       => 'development',
            'OPTIMIZER_BIN'    => '',
            'LLM_API_KEY'      => '',
            'GOOGLE_CLIENT_ID' => '',
        ];

        if (!is_file($envPath) || !is_readable($envPath)) {
            return $cache;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return $cache;
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $eqPos = strpos($line, '=');
            if ($eqPos === false || $eqPos === 0) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            $val = trim(substr($line, $eqPos + 1));

            if (!preg_match('/^[A-Z0-9_]+$/i', $key)) {
                continue;
            }

            $val = voltgrid_parse_env_value($val);

            $existing = voltgrid_get_os_env($key);
            if ($existing === null) {
                $_ENV[$key] = $val;
                $cache[$key] = $val;
            } else {
                $cache[$key] = $existing;
            }
        }

        return $cache;
    }

    function voltgrid_parse_env_value(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        $firstChar = $raw[0];
        if ($firstChar === '"' || $firstChar === "'") {
            $len = strlen($raw);
            $result = '';
            $escaped = false;

            for ($i = 1; $i < $len; $i++) {
                $ch = $raw[$i];
                if ($firstChar === '"' && $escaped) {
                    $result .= match ($ch) {
                        'n'  => "\n",
                        'r'  => "\r",
                        't'  => "\t",
                        '"'  => '"',
                        '\\' => '\\',
                        default => '\\' . $ch,
                    };
                    $escaped = false;
                    continue;
                }
                if ($firstChar === '"' && $ch === '\\') {
                    $escaped = true;
                    continue;
                }
                if ($ch === $firstChar) {
                    return $result;
                }
                $result .= $ch;
            }
            return $result;
        }

        $commentPos = strpos($raw, ' #');
        if ($commentPos !== false) {
            $raw = substr($raw, 0, $commentPos);
        }

        return trim($raw);
    }

    function env(string $key, ?string $default = null): ?string
    {
        $config = voltgrid_load_env(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');

        $osVal = voltgrid_get_os_env($key);
        if ($osVal !== null) {
            return $osVal;
        }

        if (array_key_exists($key, $config)) {
            return $config[$key];
        }

        return $default;
    }

    voltgrid_load_env(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
}
