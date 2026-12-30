<?php
// api to get past power logs and savings

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_method(['GET', 'POST']);

$dbErr = null;
$pdo   = try_get_db_connection($dbErr);

if (!$pdo instanceof PDO) {
    json_response([
        'ok'         => false,
        'error_code' => 'DB_UNREACHABLE',
        'error'      => 'Unable to connect to the VoltGrid MySQL database.',
        'setup_hint' => 'Start MySQL in XAMPP/WAMP, verify .env credentials, and import sql/schema.sql.',
        'logs'       => [],
        'aggregates' => [
            'total_pkr_saved'     => 0.0,
            'outages_survived'    => 0,
            'co2_avoided_kg'      => 0.0,
            'total_events'        => 0,
            'total_outage_events' => 0,
            'total_shed_events'   => 0,
        ],
    ], 503);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'POST') {
    $payload = read_json_body(16384);
    require_csrf_token($payload);

    $action   = validate_enum($payload['action'] ?? 'clear', ['clear'], 'clear');
    $presetId = isset($payload['preset_id']) ? clamp_int($payload['preset_id'], 0, 1000000, 0) : 0;

    try {
        if ($presetId > 0) {
            $delStmt = $pdo->prepare('DELETE FROM telemetry_logs WHERE preset_id = :preset_id');
            $delStmt->execute([':preset_id' => $presetId]);
        } else {
            $delStmt = $pdo->prepare('DELETE FROM telemetry_logs');
            $delStmt->execute();
        }

        $deletedCount = $delStmt->rowCount();

        init_secure_session();
        unset($_SESSION['voltgrid_last_log']);

        json_response([
            'ok'            => true,
            'action'        => $action,
            'preset_id'     => $presetId > 0 ? $presetId : null,
            'deleted_count' => $deletedCount,
            'message'       => $deletedCount > 0
                ? sprintf('Cleared %d telemetry log record(s) for a fresh demo run.', $deletedCount)
                : 'Telemetry log table is already empty.',
        ], 200);
    } catch (PDOException $e) {
        log_internal_error('logs_clear', $e);
        json_response([
            'ok'         => false,
            'error_code' => 'DB_CLEAR_FAILED',
            'error'      => 'Failed to clear telemetry logs.',
            'setup_hint' => 'Verify MySQL permissions and that sql/schema.sql has been imported.',
        ], 500);
    }
}

$limit         = clamp_int($_GET['limit'] ?? 25, 1, 100, 25);
$presetId      = isset($_GET['preset_id']) ? clamp_int($_GET['preset_id'], 0, 1000000, 0) : 0;
$includeNormal = validate_bool($_GET['include_normal'] ?? false, false);
$searchQuery   = sanitize_string($_GET['search'] ?? '', 80, '');

try {

    $presetWhereSql = '';
    $presetParams   = [];
    if ($presetId > 0) {
        $presetWhereSql = ' AND t.preset_id = :preset_id';
        $presetParams[':preset_id'] = $presetId;
    }

    $searchSql = '';
    if ($searchQuery !== '') {
        $searchSql = ' AND (p.name LIKE :q_site OR CAST(t.shed_appliances_json AS CHAR) LIKE :q_shed OR t.tariff_period LIKE :q_tariff)';
    }

    $eventFilterSql = $includeNormal
        ? '1 = 1'
        : '(t.grid_available = 0 OR t.shed_load_w > 0)';

    $eventsSql = "
        SELECT
            t.id,
            t.preset_id,
            COALESCE(p.name, 'Custom Site') AS preset_name,
            COALESCE(p.slug, 'custom') AS preset_slug,
            t.simulated_hour,
            t.grid_available,
            t.solar_generation_w,
            t.total_demand_w,
            t.served_load_w,
            t.shed_load_w,
            t.grid_import_w,
            t.grid_export_w,
            t.battery_power_w,
            t.battery_soc_before,
            t.battery_soc_after,
            t.tariff_period,
            t.applied_rate_pkr,
            t.hourly_cost_pkr,
            t.hourly_savings_pkr,
            t.shed_appliances_json,
            t.engine_source,
            t.created_at
        FROM telemetry_logs t
        LEFT JOIN site_presets p ON p.id = t.preset_id
        WHERE {$eventFilterSql} {$presetWhereSql} {$searchSql}
        ORDER BY t.created_at DESC, t.id DESC
        LIMIT :row_limit
    ";

    $eventsStmt = $pdo->prepare($eventsSql);
    foreach ($presetParams as $key => $val) {
        $eventsStmt->bindValue($key, $val, PDO::PARAM_INT);
    }
    if ($searchQuery !== '') {
        $likeVal = '%' . $searchQuery . '%';
        $eventsStmt->bindValue(':q_site', $likeVal, PDO::PARAM_STR);
        $eventsStmt->bindValue(':q_shed', $likeVal, PDO::PARAM_STR);
        $eventsStmt->bindValue(':q_tariff', $likeVal, PDO::PARAM_STR);
    }
    $eventsStmt->bindValue(':row_limit', $limit, PDO::PARAM_INT);
    $eventsStmt->execute();

    $logs = [];
    foreach ($eventsStmt->fetchAll() as $row) {
        $gridAvailable = ((int) $row['grid_available']) === 1;
        $servedW       = (int) $row['served_load_w'];
        $shedW         = (int) $row['shed_load_w'];
        $gridImportW   = (int) $row['grid_import_w'];
        $gridExportW   = (int) $row['grid_export_w'];

        $shedList = [];
        if (is_string($row['shed_appliances_json']) && $row['shed_appliances_json'] !== '') {
            $decodedShed = json_decode($row['shed_appliances_json'], true);
            if (is_array($decodedShed)) {
                $shedList = array_values($decodedShed);
            }
        }

        if (!$gridAvailable && $shedW > 0) {
            $eventType  = 'GRID_OUTAGE_SHED';
            $eventLabel = 'Grid Outage + Auto-Shed';
        } elseif (!$gridAvailable) {
            $eventType  = 'GRID_OUTAGE_SURVIVED';
            $eventLabel = 'Grid Outage Survived (Zero Shed)';
        } elseif ($shedW > 0 && $row['tariff_period'] === 'peak') {
            $eventType  = 'PEAK_TARIFF_SHED';
            $eventLabel = 'Peak Tariff Protection';
        } elseif ($shedW > 0) {
            $eventType  = 'CAPACITY_SHED';
            $eventLabel = 'Capacity Auto-Shed';
        } else {
            $eventType  = 'SOLAR_SNAPSHOT';
            $eventLabel = 'Solar Optimization Snapshot';
        }

        $cleanDisplacedKwh = max(0, ($servedW - $gridImportW) + $gridExportW) / 1000.0;
        $co2AvoidedKg      = round($cleanDisplacedKwh * 0.48, 3);

        $logs[] = [
            'id'                 => (int) $row['id'],
            'preset_id'          => $row['preset_id'] !== null ? (int) $row['preset_id'] : null,
            'preset_name'        => (string) $row['preset_name'],
            'preset_slug'        => (string) $row['preset_slug'],
            'event_type'         => $eventType,
            'event_label'        => $eventLabel,
            'simulated_hour'     => (int) $row['simulated_hour'],
            'grid_available'     => $gridAvailable,
            'solar_generation_w' => (int) $row['solar_generation_w'],
            'total_demand_w'     => (int) $row['total_demand_w'],
            'served_load_w'      => $servedW,
            'shed_load_w'        => $shedW,
            'grid_import_w'      => $gridImportW,
            'grid_export_w'      => $gridExportW,
            'battery_power_w'    => (int) $row['battery_power_w'],
            'battery_soc_before' => round((float) $row['battery_soc_before'], 2),
            'battery_soc_after'  => round((float) $row['battery_soc_after'], 2),
            'tariff_period'      => (string) $row['tariff_period'],
            'applied_rate_pkr'   => round((float) $row['applied_rate_pkr'], 2),
            'hourly_cost_pkr'    => round((float) $row['hourly_cost_pkr'], 2),
            'hourly_savings_pkr' => round((float) $row['hourly_savings_pkr'], 2),
            'co2_avoided_kg'     => $co2AvoidedKg,
            'shed_appliances'    => $shedList,
            'engine_source'      => (string) $row['engine_source'],
            'engine_mode'        => $row['engine_source'] === 'cpp' ? 'CPP_NATIVE' : 'PHP_FALLBACK',
            'created_at'         => (string) $row['created_at'],
        ];
    }

    $aggWhereSql = $presetId > 0 ? 'WHERE preset_id = :preset_id' : '';
    $aggSql = "
        SELECT
            COUNT(*) AS total_logs,
            COALESCE(SUM(GREATEST(hourly_savings_pkr, 0)), 0) AS total_pkr_saved,
            COALESCE(SUM(CASE WHEN grid_available = 0 AND served_load_w > 0 THEN 1 ELSE 0 END), 0) AS outages_survived,
            COALESCE(SUM(CASE WHEN grid_available = 0 THEN 1 ELSE 0 END), 0) AS total_outage_events,
            COALESCE(SUM(CASE WHEN shed_load_w > 0 THEN 1 ELSE 0 END), 0) AS total_shed_events,
            COALESCE(SUM(shed_load_w) / 1000.0, 0) AS total_shed_kwh,
            COALESCE(SUM(GREATEST(CAST(served_load_w AS SIGNED) - CAST(grid_import_w AS SIGNED) + CAST(grid_export_w AS SIGNED), 0) / 1000.0 * 0.48), 0) AS co2_avoided_kg,
            COALESCE(SUM(CASE WHEN engine_source = 'cpp' THEN 1 ELSE 0 END), 0) AS cpp_runs,
            COALESCE(SUM(CASE WHEN engine_source = 'php_fallback' THEN 1 ELSE 0 END), 0) AS php_fallback_runs
        FROM telemetry_logs
        {$aggWhereSql}
    ";

    $aggStmt = $pdo->prepare($aggSql);
    if ($presetId > 0) {
        $aggStmt->bindValue(':preset_id', $presetId, PDO::PARAM_INT);
    }
    $aggStmt->execute();
    $aggRow = $aggStmt->fetch() ?: [];

    $aggregates = [
        'total_logs'          => (int) ($aggRow['total_logs'] ?? 0),
        'total_events'        => count($logs),
        'total_pkr_saved'     => round((float) ($aggRow['total_pkr_saved'] ?? 0.0), 2),
        'outages_survived'    => (int) ($aggRow['outages_survived'] ?? 0),
        'total_outage_events' => (int) ($aggRow['total_outage_events'] ?? 0),
        'total_shed_events'   => (int) ($aggRow['total_shed_events'] ?? 0),
        'total_shed_kwh'      => round((float) ($aggRow['total_shed_kwh'] ?? 0.0), 2),
        'co2_avoided_kg'      => round((float) ($aggRow['co2_avoided_kg'] ?? 0.0), 3),
        'cpp_runs'            => (int) ($aggRow['cpp_runs'] ?? 0),
        'php_fallback_runs'   => (int) ($aggRow['php_fallback_runs'] ?? 0),
    ];

    json_response([
        'ok'         => true,
        'limit'      => $limit,
        'preset_id'  => $presetId > 0 ? $presetId : null,
        'aggregates' => $aggregates,
        'logs'       => $logs,
    ], 200);
} catch (PDOException $e) {
    log_internal_error('logs_fetch', $e);
    $sqlState = (string) $e->getCode();

    if ($sqlState === '42S02') {
        json_response([
            'ok'         => false,
            'error_code' => 'SCHEMA_MISSING',
            'error'      => 'The telemetry_logs table does not exist yet.',
            'setup_hint' => 'Import sql/schema.sql via phpMyAdmin or `mysql -u root -p < sql/schema.sql`.',
            'logs'       => [],
            'aggregates' => [
                'total_pkr_saved'  => 0.0,
                'outages_survived' => 0,
                'co2_avoided_kg'   => 0.0,
            ],
        ], 503);
    }

    json_response([
        'ok'         => false,
        'error_code' => 'DB_QUERY_FAILED',
        'error'      => 'Failed to retrieve telemetry logs.',
        'logs'       => [],
    ], 500);
}
