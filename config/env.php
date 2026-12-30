<?php
/**
 * =============================================================================
 * VoltGrid — Lightweight Zero-Dependency .env Loader
 * =============================================================================
 * Parses the project root ".env" file once and exposes an `env()` helper with
 * safe local defaults when ".env" does not exist (e.g., fresh XAMPP clone).
 *
 * Viva Note:
 * Separating configuration from source code follows the Twelve-Factor App
 * principle so database passwords and API keys are never pushed to GitHub.
 * =============================================================================
 */

declare(strict_types=1);

if (!defined('VOLTGRID_ENV_LOADED')) {
    define('VOLTGRID_ENV_LOADED', true);

    /**
     * Reads a real OS/server environment variable if present, checking
     * getenv(), $_ENV, and $_SERVER in order. Returns null when unset.
     */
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

    /**
     * Loads key=value pairs from a .env file into an internal static cache and
     * $_ENV (without overwriting real system environment variables).
     *
     * @param string $envPath Absolute path to the .env file.
     * @return array<string, string> Loaded configuration map.
     */
    function voltgrid_load_env(string $envPath): array
    {
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }

        // Sensible local development defaults (match XAMPP / MySQL defaults)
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

            // Skip empty lines and full-line comments
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Support optional "export KEY=VALUE" syntax
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            // Must contain an "=" separator
            $eqPos = strpos($line, '=');
            if ($eqPos === false || $eqPos === 0) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            $val = trim(substr($line, $eqPos + 1));

            // Allow only valid environment variable identifiers (A-Z, 0-9, _)
            if (!preg_match('/^[A-Z0-9_]+$/i', $key)) {
                continue;
            }

            $val = voltgrid_parse_env_value($val);

            // Respect already-set OS environment variables (Render, Docker, CI)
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

    /**
     * Strips surrounding single/double quotes and unquoted inline comments.
     */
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

        // Unquoted value: strip inline comment preceded by whitespace (e.g. "dev # note")
        $commentPos = strpos($raw, ' #');
        if ($commentPos !== false) {
            $raw = substr($raw, 0, $commentPos);
        }

        return trim($raw);
    }

    /**
     * Retrieves an environment variable with an optional fallback default.
     *
     * @param string      $key     Variable name (e.g. 'DB_HOST').
     * @param string|null $default Fallback value if key is missing.
     * @return string|null
     */
    function env(string $key, ?string $default = null): ?string
    {
        $config = voltgrid_load_env(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');

        // Real OS environment variables (Render/Docker) always take priority
        $osVal = voltgrid_get_os_env($key);
        if ($osVal !== null) {
            return $osVal;
        }

        if (array_key_exists($key, $config)) {
            return $config[$key];
        }

        return $default;
    }

    // Eagerly load project root .env once on include
    voltgrid_load_env(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
}

