<?php
// api to load house, lab, or clinic presets

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_method('GET');

function detect_cpp_binary(): bool
{
    $engineDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'engine';
    $configured = trim((string) (env('OPTIMIZER_BIN', '') ?? ''));

    if ($configured !== '') {
        $realEngine = realpath($engineDir);
        $realBin    = realpath($configured);
        if (
            $realEngine !== false
            && $realBin !== false
            && str_starts_with($realBin, $realEngine . DIRECTORY_SEPARATOR)
            && is_file($realBin)
        ) {
            return PHP_OS_FAMILY === 'Windows' ? is_readable($realBin) : is_executable($realBin);
        }
    }

    $defaultBin = $engineDir . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'optimizer.exe' : 'optimizer');
    if (!is_file($defaultBin)) {
        return false;
    }

    return PHP_OS_FAMILY === 'Windows' ? is_readable($defaultBin) : is_executable($defaultBin);
}

function priority_tier_label(int $tier): string
{
    return match ($tier) {
        1 => 'Must Stay On',
        2 => 'Important',
        default => 'Can Pause',
    };
}

$dbErr = null;
$pdo   = try_get_db_connection($dbErr);

if (!$pdo instanceof PDO) {
    json_response([
        'ok'         => false,
        'error_code' => 'DB_UNREACHABLE',
        'error'      => 'Unable to connect to the VoltGrid MySQL database.',
        'setup_hint' => 'Start MySQL in XAMPP/WAMP, copy .env.example to .env with your DB credentials, and import sql/schema.sql.',
        'presets'    => [],
    ], 503);
}

$filterId   = isset($_GET['id']) ? clamp_int($_GET['id'], 1, 1000000, 0) : 0;
$filterSlug = isset($_GET['slug']) ? sanitize_string($_GET['slug'], 64, '') : '';

try {

    if ($filterId > 0) {
        $presetStmt = $pdo->prepare(
            'SELECT id, slug, name, category, description,
                    solar_capacity_w, inverter_max_w, battery_capacity_wh,
                    default_battery_soc, min_reserve_soc, grid_max_import_w
             FROM site_presets
             WHERE id = :id
             ORDER BY id ASC'
        );
        $presetStmt->execute([':id' => $filterId]);
    } elseif ($filterSlug !== '') {
        $presetStmt = $pdo->prepare(
            'SELECT id, slug, name, category, description,
                    solar_capacity_w, inverter_max_w, battery_capacity_wh,
                    default_battery_soc, min_reserve_soc, grid_max_import_w
             FROM site_presets
             WHERE slug = :slug
             ORDER BY id ASC'
        );
        $presetStmt->execute([':slug' => $filterSlug]);
    } else {
        $presetStmt = $pdo->query(
            'SELECT id, slug, name, category, description,
                    solar_capacity_w, inverter_max_w, battery_capacity_wh,
                    default_battery_soc, min_reserve_soc, grid_max_import_w
             FROM site_presets
             ORDER BY id ASC'
        );
    }

    $presetRows = $presetStmt->fetchAll();

    if (empty($presetRows)) {
        $isFiltered = ($filterId > 0 || $filterSlug !== '');
        json_response([
            'ok'         => false,
            'error_code' => $isFiltered ? 'PRESET_NOT_FOUND' : 'PRESETS_EMPTY',
            'error'      => $isFiltered
                ? 'Requested site preset was not found.'
                : 'No site presets found in the database.',
            'setup_hint' => $isFiltered
                ? 'Check the preset id/slug or call /api/presets.php without filters to list all available presets.'
                : 'Import sql/schema.sql via phpMyAdmin or `mysql -u root -p < sql/schema.sql` to seed the 3 Pakistani micro-grid presets.',
            'presets'    => [],
        ], $isFiltered ? 404 : 503);
    }

    $presetIds    = array_map(static fn(array $row): int => (int) $row['id'], $presetRows);
    $placeholders = implode(',', array_fill(0, count($presetIds), '?'));

    $hasRoomCol = false;
    try {
        $colCheck = $pdo->query("SHOW COLUMNS FROM appliances LIKE 'room'");
        $hasRoomCol = ($colCheck !== false && $colCheck->fetch() !== false);
    } catch (PDOException) {
        $hasRoomCol = false;
    }
    $roomSql = $hasRoomCol ? 'room' : 'category AS room';

    $appStmt = $pdo->prepare(
        "SELECT id, preset_id, name, {$roomSql}, category, wattage_w, priority_tier,
                is_deferrable, default_on, notes
         FROM appliances
         WHERE preset_id IN ($placeholders)
         ORDER BY preset_id ASC, priority_tier ASC, id ASC"
    );
    $appStmt->execute($presetIds);

    $appliancesByPreset = [];
    foreach ($appStmt->fetchAll() as $row) {
        $pid       = (int) $row['preset_id'];
        $tier      = (int) $row['priority_tier'];
        $watts     = (int) $row['wattage_w'];
        $defaultOn = ((int) $row['default_on']) === 1;

        $appliancesByPreset[$pid][] = [
            'id'            => (int) $row['id'],
            'preset_id'     => $pid,
            'name'          => (string) $row['name'],
            'room'          => (string) ($row['room'] ?: 'General'),
            'category'      => (string) $row['category'],
            'wattage_w'     => $watts,
            'watts'         => $watts,
            'priority_tier' => $tier,
            'tier_label'    => priority_tier_label($tier),
            'is_deferrable' => ((int) $row['is_deferrable']) === 1,
            'default_on'    => $defaultOn,
            'user_enabled'  => $defaultOn,
            'notes'         => $row['notes'] !== null ? (string) $row['notes'] : '',
        ];
    }

    $rulesByPreset = [];
    try {
        $ruleStmt = $pdo->prepare(
            "SELECT id, preset_id, name, rule_type, trigger_condition,
                    threshold_value, start_hour, end_hour, is_enabled
             FROM automation_rules
             WHERE preset_id IN ($placeholders)
             ORDER BY preset_id ASC, id ASC"
        );
        $ruleStmt->execute($presetIds);
        foreach ($ruleStmt->fetchAll() as $r) {
            $rpid = (int) $r['preset_id'];
            $rulesByPreset[$rpid][] = [
                'id'                => (int) $r['id'],
                'preset_id'         => $rpid,
                'name'              => (string) $r['name'],
                'rule_type'         => (string) $r['rule_type'],
                'trigger_condition' => (string) $r['trigger_condition'],
                'threshold_value'   => $r['threshold_value'] !== null ? round((float) $r['threshold_value'], 2) : null,
                'start_hour'        => $r['start_hour'] !== null ? (int) $r['start_hour'] : null,
                'end_hour'          => $r['end_hour'] !== null ? (int) $r['end_hour'] : null,
                'is_enabled'        => ((int) $r['is_enabled']) === 1,
            ];
        }
    } catch (PDOException) {
        $rulesByPreset = [];
    }

    $tariffStmt = $pdo->prepare(
        "SELECT id, preset_id, tariff_code, provider_name, period_type,
                start_hour, end_hour, rate_pkr_per_kwh, export_credit_pkr_per_kwh,
                effective_season
         FROM tariff_rules
         WHERE preset_id IN ($placeholders)
         ORDER BY preset_id ASC, period_type ASC"
    );
    $tariffStmt->execute($presetIds);

    $tariffsByPreset = [];
    foreach ($tariffStmt->fetchAll() as $row) {
        $pid = (int) $row['preset_id'];
        $tariffsByPreset[$pid][] = [
            'id'                        => (int) $row['id'],
            'preset_id'                 => $pid,
            'tariff_code'               => (string) $row['tariff_code'],
            'provider_name'             => (string) $row['provider_name'],
            'period_type'               => (string) $row['period_type'],
            'start_hour'                => (int) $row['start_hour'],
            'end_hour'                  => (int) $row['end_hour'],
            'rate_pkr_per_kwh'          => round((float) $row['rate_pkr_per_kwh'], 2),
            'export_credit_pkr_per_kwh' => round((float) $row['export_credit_pkr_per_kwh'], 2),
            'effective_season'          => (string) $row['effective_season'],
        ];
    }

    $presets = [];
    foreach ($presetRows as $row) {
        $pid       = (int) $row['id'];
        $solarW    = (int) $row['solar_capacity_w'];
        $batteryWh = (int) $row['battery_capacity_wh'];
        $rules     = $tariffsByPreset[$pid] ?? [];

        $peakRate      = 55.50;
        $offpeakRate   = 43.20;
        $exportCredit  = 22.00;
        $peakStartHour = 18;
        $peakEndHour   = 22;
        $providerName  = 'Pakistan DISCO TOU';
        $tariffCode    = 'TOU';

        foreach ($rules as $rule) {
            $providerName = $rule['provider_name'];
            $tariffCode   = $rule['tariff_code'];
            $exportCredit = $rule['export_credit_pkr_per_kwh'];
            if ($rule['period_type'] === 'peak') {
                $peakRate      = $rule['rate_pkr_per_kwh'];
                $peakStartHour = $rule['start_hour'];
                $peakEndHour   = $rule['end_hour'];
            } elseif ($rule['period_type'] === 'off_peak') {
                $offpeakRate = $rule['rate_pkr_per_kwh'];
            }
        }

        $presets[] = [
            'id'                  => $pid,
            'slug'                => (string) $row['slug'],
            'name'                => (string) $row['name'],
            'category'            => (string) $row['category'],
            'description'         => (string) $row['description'],
            'solar_capacity_w'    => $solarW,
            'solar_capacity_kw'   => round($solarW / 1000.0, 3),
            'inverter_max_w'      => (int) $row['inverter_max_w'],
            'battery_capacity_wh' => $batteryWh,
            'battery_kwh'         => round($batteryWh / 1000.0, 3),
            'default_battery_soc' => (int) $row['default_battery_soc'],
            'min_reserve_soc'     => (int) $row['min_reserve_soc'],
            'reserve_floor_pct'   => (int) $row['min_reserve_soc'],
            'grid_max_import_w'   => (int) $row['grid_max_import_w'],
            'tariff_summary'      => [
                'provider_name'     => $providerName,
                'tariff_code'       => $tariffCode,
                'peak_start_hour'   => $peakStartHour,
                'peak_end_hour'     => $peakEndHour,
                'peak_rate_pkr'     => $peakRate,
                'offpeak_rate_pkr'  => $offpeakRate,
                'export_credit_pkr' => $exportCredit,
            ],
            'tariff_rules'        => $rules,
            'automation_rules'    => $rulesByPreset[$pid] ?? [],
            'appliances'          => $appliancesByPreset[$pid] ?? [],
        ];
    }

    $cppReady = detect_cpp_binary();

    json_response([
        'ok'      => true,
        'count'   => count($presets),
        'system'  => [
            'cpp_binary_detected'  => $cppReady,
            'expected_engine_mode' => $cppReady ? 'CPP_NATIVE' : 'PHP_FALLBACK',
        ],
        'presets' => $presets,
    ], 200);
} catch (PDOException $e) {
    log_internal_error('presets_query', $e);
    $sqlState = (string) $e->getCode();

    if ($sqlState === '42S02') {
        json_response([
            'ok'         => false,
            'error_code' => 'SCHEMA_MISSING',
            'error'      => 'VoltGrid database tables have not been created yet.',
            'setup_hint' => 'Import sql/schema.sql into your MySQL server using phpMyAdmin or `mysql -u root -p < sql/schema.sql`.',
            'presets'    => [],
        ], 503);
    }

    json_response([
        'ok'         => false,
        'error_code' => 'DB_QUERY_FAILED',
        'error'      => 'Failed to load site presets from the database.',
        'setup_hint' => 'Verify that MySQL is running and sql/schema.sql has been imported cleanly.',
        'presets'    => [],
    ], 500);
}
