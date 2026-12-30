<?php
// api to save solar, battery, and tariff settings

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
        'error'      => 'Unable to connect to MySQL database.',
        'setup_hint' => 'Start MySQL in XAMPP and import sql/schema.sql.',
    ], 503);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $presetId = clamp_int($_GET['preset_id'] ?? 1, 1, 1000000, 1);

    try {
        $stmt = $pdo->prepare(
            'SELECT id, slug, name, category, solar_capacity_w, inverter_max_w,
                    battery_capacity_wh, default_battery_soc, min_reserve_soc, grid_max_import_w
             FROM site_presets
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $presetId]);
        $site = $stmt->fetch();

        if (!$site) {
            json_response(['ok' => false, 'error' => 'Site preset not found.'], 404);
        }

        $tStmt = $pdo->prepare(
            'SELECT period_type, provider_name, tariff_code, start_hour, end_hour,
                    rate_pkr_per_kwh, export_credit_pkr_per_kwh
             FROM tariff_rules
             WHERE preset_id = :preset_id'
        );
        $tStmt->execute([':preset_id' => $presetId]);

        $peakRate     = 55.50;
        $offpeakRate  = 43.20;
        $exportCredit = 22.00;
        $providerName = 'IESCO / LESCO TOU';
        $peakStart    = 18;
        $peakEnd      = 22;

        foreach ($tStmt->fetchAll() as $row) {
            $providerName = (string) $row['provider_name'];
            $exportCredit = round((float) $row['export_credit_pkr_per_kwh'], 2);
            if ($row['period_type'] === 'peak') {
                $peakRate  = round((float) $row['rate_pkr_per_kwh'], 2);
                $peakStart = (int) $row['start_hour'];
                $peakEnd   = (int) $row['end_hour'];
            } elseif ($row['period_type'] === 'off_peak') {
                $offpeakRate = round((float) $row['rate_pkr_per_kwh'], 2);
            }
        }

        json_response([
            'ok'       => true,
            'settings' => [
                'preset_id'         => (int) $site['id'],
                'name'              => (string) $site['name'],
                'solar_capacity_kw' => round(((int) $site['solar_capacity_w']) / 1000.0, 2),
                'battery_kwh'       => round(((int) $site['battery_capacity_wh']) / 1000.0, 2),
                'reserve_floor_pct' => (int) $site['min_reserve_soc'],
                'grid_max_kw'       => round(((int) $site['grid_max_import_w']) / 1000.0, 2),
                'provider_name'     => $providerName,
                'peak_start_hour'   => $peakStart,
                'peak_end_hour'     => $peakEnd,
                'peak_rate_pkr'     => $peakRate,
                'offpeak_rate_pkr'  => $offpeakRate,
                'export_credit_pkr' => $exportCredit,
            ],
        ], 200);
    } catch (PDOException $e) {
        handle_db_exception($e, 'settings_get');
    }
}

$payload = read_json_body(32768);
require_csrf_token($payload);

$presetId        = clamp_int($payload['preset_id'] ?? 1, 1, 1000000, 1);
$solarCapacityKw = clamp_float($payload['solar_capacity_kw'] ?? 5.0, 0.5, 500.0, 5.0);
$batteryKwh      = clamp_float($payload['battery_kwh'] ?? 5.12, 0.5, 500.0, 5.12);
$reserveFloorPct = clamp_int($payload['reserve_floor_pct'] ?? 20, 5, 80, 20);
$gridMaxKw       = clamp_float($payload['grid_max_kw'] ?? 5.0, 1.0, 500.0, 5.0);
$peakRatePkr     = clamp_float($payload['peak_rate_pkr'] ?? 55.50, 1.0, 500.0, 55.50);
$offpeakRatePkr  = clamp_float($payload['offpeak_rate_pkr'] ?? 43.20, 1.0, 500.0, 43.20);
$exportCreditPkr = clamp_float($payload['export_credit_pkr'] ?? 22.00, 0.0, 500.0, 22.00);
$providerName    = sanitize_string($payload['provider_name'] ?? 'Pakistan DISCO TOU', 80, 'Pakistan DISCO TOU');

$solarW     = (int) round($solarCapacityKw * 1000);
$batteryWh  = (int) round($batteryKwh * 1000);
$gridMaxW   = (int) round($gridMaxKw * 1000);

try {
    $pdo->beginTransaction();

    $upSite = $pdo->prepare(
        'UPDATE site_presets
         SET solar_capacity_w = :solar_w,
             inverter_max_w = GREATEST(inverter_max_w, :inverter_w),
             battery_capacity_wh = :batt_wh,
             min_reserve_soc = :reserve_pct,
             grid_max_import_w = :grid_w
         WHERE id = :id'
    );
    $upSite->execute([
        ':solar_w'     => $solarW,
        ':inverter_w'  => $solarW,
        ':batt_wh'     => $batteryWh,
        ':reserve_pct' => $reserveFloorPct,
        ':grid_w'      => $gridMaxW,
        ':id'          => $presetId,
    ]);

    $upPeak = $pdo->prepare(
        "UPDATE tariff_rules
         SET rate_pkr_per_kwh = :rate,
             export_credit_pkr_per_kwh = :export_rate,
             provider_name = :provider
         WHERE preset_id = :pid AND period_type = 'peak'"
    );
    $upPeak->execute([
        ':rate'        => $peakRatePkr,
        ':export_rate' => $exportCreditPkr,
        ':provider'    => $providerName,
        ':pid'         => $presetId,
    ]);

    $upOffPeak = $pdo->prepare(
        "UPDATE tariff_rules
         SET rate_pkr_per_kwh = :rate,
             export_credit_pkr_per_kwh = :export_rate,
             provider_name = :provider
         WHERE preset_id = :pid AND period_type = 'off_peak'"
    );
    $upOffPeak->execute([
        ':rate'        => $offpeakRatePkr,
        ':export_rate' => $exportCreditPkr,
        ':provider'    => $providerName,
        ':pid'         => $presetId,
    ]);

    try {
        $syncRule = $pdo->prepare(
            "UPDATE automation_rules
             SET threshold_value = :floor,
                 name = CONCAT('Protect Battery: never drain below ', :floor_lbl, '%'),
                 trigger_condition = CONCAT('When Home Battery drops to ', :floor_cond, '% charge')
             WHERE preset_id = :pid AND rule_type = 'battery_reserve'"
        );
        $syncRule->execute([
            ':floor'      => $reserveFloorPct,
            ':floor_lbl'  => (string) $reserveFloorPct,
            ':floor_cond' => (string) $reserveFloorPct,
            ':pid'        => $presetId,
        ]);
    } catch (PDOException) {

    }

    $pdo->commit();

    json_response([
        'ok'       => true,
        'message'  => 'Your solar, battery, and PKR tariff settings have been saved.',
        'settings' => [
            'preset_id'         => $presetId,
            'solar_capacity_kw' => round($solarW / 1000.0, 2),
            'battery_kwh'       => round($batteryWh / 1000.0, 2),
            'reserve_floor_pct' => $reserveFloorPct,
            'grid_max_kw'       => round($gridMaxW / 1000.0, 2),
            'provider_name'     => $providerName,
            'peak_rate_pkr'     => $peakRatePkr,
            'offpeak_rate_pkr'  => $offpeakRatePkr,
            'export_credit_pkr' => $exportCreditPkr,
        ],
    ], 200);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    handle_db_exception($e, 'settings_save');
}
