<?php
// api that runs the power math and saves logs

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_method('POST');

$payload = read_json_body(131072);
require_csrf_token($payload);

$presetId        = isset($payload['preset_id']) ? clamp_int($payload['preset_id'], 0, 1000000, 0) : 0;
$solarCapacityKw = clamp_float($payload['solar_capacity_kw'] ?? 5.0, 0.0, 10000.0, 5.0);
$cloudCoverPct   = clamp_float($payload['cloud_cover_pct'] ?? 20.0, 0.0, 100.0, 20.0);
$batteryKwh      = clamp_float($payload['battery_kwh'] ?? 5.12, 0.0, 50000.0, 5.12);
$batterySocPct   = clamp_float($payload['battery_soc_pct'] ?? 75.0, 0.0, 100.0, 75.0);
$reserveFloorPct = clamp_float($payload['reserve_floor_pct'] ?? 20.0, 0.0, 95.0, 20.0);

$gridAvailable   = validate_bool($payload['grid_available'] ?? true, true);
$isPeakHour      = validate_bool($payload['is_peak_hour'] ?? false, false);
$peakRatePkr     = clamp_float($payload['peak_rate_pkr'] ?? 55.50, 0.0, 10000.0, 55.50);
$offpeakRatePkr  = clamp_float($payload['offpeak_rate_pkr'] ?? 43.20, 0.0, 10000.0, 43.20);
$exportRatePkr   = clamp_float($payload['export_rate_pkr'] ?? 22.00, 0.0, 10000.0, 22.00);
$gridMaxImportW  = clamp_float($payload['grid_max_import_w'] ?? 10000000.0, 0.0, 100000000.0, 10000000.0);

$defaultHour     = $isPeakHour ? 19 : 13;
$simulatedHour   = clamp_int($payload['simulated_hour'] ?? $defaultHour, 0, 23, $defaultHour);
$forceLog        = validate_bool($payload['force_log'] ?? false, false);

if (!isset($payload['appliances']) || !is_array($payload['appliances'])) {
    json_response([
        'ok'    => false,
        'error' => 'Payload must include an "appliances" array.',
    ], 400);
}

if (count($payload['appliances']) > 500) {
    json_response([
        'ok'    => false,
        'error' => 'Too many appliances in payload (maximum 500).',
    ], 400);
}

$cleanAppliances = [];
foreach (array_values($payload['appliances']) as $index => $item) {
    if (!is_array($item)) {
        continue;
    }

    $wattsRaw = $item['watts'] ?? ($item['wattage_w'] ?? 0);
    $enabledRaw = array_key_exists('user_enabled', $item)
        ? $item['user_enabled']
        : ($item['enabled'] ?? ($item['default_on'] ?? true));

    $cleanAppliances[] = [
        'id'            => clamp_int($item['id'] ?? ($index + 1), 0, 100000000, $index + 1),
        'name'          => sanitize_string($item['name'] ?? '', 120, 'Appliance #' . ($index + 1)),
        'watts'         => clamp_float($wattsRaw, 0.0, 1000000.0, 0.0),
        'priority_tier' => clamp_int($item['priority_tier'] ?? 3, 1, 3, 3),
        'user_enabled'  => validate_bool($enabledRaw, true),
    ];
}

$optimizerInput = [
    'solar_capacity_kw' => $solarCapacityKw,
    'cloud_cover_pct'   => $cloudCoverPct,
    'battery_kwh'       => $batteryKwh,
    'battery_soc_pct'   => $batterySocPct,
    'reserve_floor_pct' => $reserveFloorPct,
    'grid_available'    => $gridAvailable,
    'is_peak_hour'      => $isPeakHour,
    'peak_rate_pkr'     => $peakRatePkr,
    'offpeak_rate_pkr'  => $offpeakRatePkr,
    'grid_max_import_w' => $gridMaxImportW,
    'appliances'        => $cleanAppliances,
];

function resolve_optimizer_binary(): ?string
{
    $engineDir  = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'engine';
    $realEngine = realpath($engineDir);
    if ($realEngine === false) {
        return null;
    }

    $configured = trim((string) (env('OPTIMIZER_BIN', '') ?? ''));
    if ($configured !== '') {
        $realConfigured = realpath($configured);
        if (
            $realConfigured !== false
            && str_starts_with($realConfigured, $realEngine . DIRECTORY_SEPARATOR)
            && is_file($realConfigured)
        ) {
            return (PHP_OS_FAMILY === 'Windows' || is_executable($realConfigured))
                ? $realConfigured
                : null;
        }
    }

    $binaryName = PHP_OS_FAMILY === 'Windows' ? 'optimizer.exe' : 'optimizer';
    $candidate  = $realEngine . DIRECTORY_SEPARATOR . $binaryName;

    if (!is_file($candidate)) {
        return null;
    }

    if (PHP_OS_FAMILY !== 'Windows' && !is_executable($candidate)) {
        return null;
    }

    return $candidate;
}

function run_cpp_optimizer(string $binaryPath, array $inputPayload, ?string &$failureReason = null): ?array
{
    if (!function_exists('proc_open')) {
        $failureReason = 'proc_open is disabled in this PHP configuration.';
        return null;
    }

    $jsonInput = json_encode($inputPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonInput === false) {
        $failureReason = 'Failed to serialize optimizer input JSON.';
        return null;
    }

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $options = [
        'bypass_shell' => true,
    ];

    $process = @proc_open([$binaryPath], $descriptors, $pipes, dirname($binaryPath), null, $options);
    if (!is_resource($process)) {
        $failureReason = 'Could not launch compiled C++ optimizer process.';
        return null;
    }

    $stdout = '';
    $stderr = '';

    try {

        $written = 0;
        $total   = strlen($jsonInput);
        while ($written < $total) {
            $chunk = @fwrite($pipes[0], substr($jsonInput, $written));
            if ($chunk === false || $chunk === 0) {
                break;
            }
            $written += $chunk;
        }
        fclose($pipes[0]);
        unset($pipes[0]);

        $timedOut = false;

        if (PHP_OS_FAMILY === 'Windows') {

            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            $stdout = is_string($stdout) ? $stdout : '';
            $stderr = is_string($stderr) ? $stderr : '';
        } else {

            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);

            $deadline = microtime(true) + 3.0;

            while (!feof($pipes[1]) || !feof($pipes[2])) {
                $remaining = $deadline - microtime(true);
                if ($remaining <= 0.0) {
                    $timedOut = true;
                    break;
                }

                $read = [];
                if (!feof($pipes[1])) {
                    $read[] = $pipes[1];
                }
                if (!feof($pipes[2])) {
                    $read[] = $pipes[2];
                }

                $write  = null;
                $except = null;
                $sec    = (int) floor($remaining);
                $usec   = (int) (($remaining - $sec) * 1_000_000);

                $changed = @stream_select($read, $write, $except, $sec, $usec);
                if ($changed === false) {
                    break;
                }

                foreach ($read as $stream) {
                    $data = fread($stream, 8192);
                    if ($data === false) {
                        continue;
                    }
                    if ($stream === $pipes[1]) {
                        $stdout .= $data;
                    } else {
                        $stderr .= $data;
                    }
                }
            }
        }

        fclose($pipes[1]);
        fclose($pipes[2]);

        if ($timedOut) {
            @proc_terminate($process);
            proc_close($process);
            $failureReason = 'C++ optimizer exceeded 3-second execution timeout.';
            log_internal_error('cpp_optimizer', $failureReason);
            return null;
        }

        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            $failureReason = sprintf('C++ optimizer exited with code %d.', $exitCode);
            log_internal_error('cpp_optimizer', $failureReason . ' stderr=' . trim($stderr));
            return null;
        }

        $decoded = json_decode(trim($stdout), true);
        if (!is_array($decoded) || ($decoded['ok'] ?? false) !== true) {
            $failureReason = 'C++ optimizer returned malformed or error JSON.';
            log_internal_error('cpp_optimizer', $failureReason . ' stdout=' . substr(trim($stdout), 0, 300));
            return null;
        }

        return $decoded;
    } catch (Throwable $e) {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                @fclose($pipe);
            }
        }
        @proc_terminate($process);
        @proc_close($process);
        $failureReason = 'Unexpected exception during C++ optimizer execution.';
        log_internal_error('cpp_optimizer', $e);
        return null;
    }
}

function run_php_fallback_optimizer(array $input): array
{
    $startNs = hrtime(true);

    $solarCapacityKw = (float) $input['solar_capacity_kw'];
    $cloudCoverPct   = (float) $input['cloud_cover_pct'];
    $batteryKwh      = (float) $input['battery_kwh'];
    $batterySocPct   = (float) $input['battery_soc_pct'];
    $reserveFloorPct = (float) $input['reserve_floor_pct'];
    $gridAvailable   = (bool)  $input['grid_available'];
    $isPeakHour      = (bool)  $input['is_peak_hour'];
    $peakRatePkr     = (float) $input['peak_rate_pkr'];
    $offpeakRatePkr  = (float) $input['offpeak_rate_pkr'];
    $gridMaxImportW  = (float) $input['grid_max_import_w'];

    $appliedRatePkr = $isPeakHour ? $peakRatePkr : $offpeakRatePkr;

    $liveSolarWatts = max(0.0, min(
        $solarCapacityKw * 1000.0,
        $solarCapacityKw * 1000.0 * (1.0 - ($cloudCoverPct / 100.0))
    ));

    $batteryCapacityWh = $batteryKwh * 1000.0;
    $usableBatteryWh   = ($batterySocPct > $reserveFloorPct && $batteryCapacityWh > 0.0)
        ? $batteryCapacityWh * (($batterySocPct - $reserveFloorPct) / 100.0)
        : 0.0;

    $batteryChargeHeadroomWh = ($batteryCapacityWh > 0.0 && $batterySocPct < 100.0)
        ? $batteryCapacityWh * ((100.0 - $batterySocPct) / 100.0)
        : 0.0;

    $appliances = [];
    foreach ($input['appliances'] as $idx => $item) {
        $appliances[] = [
            'input_order'    => $idx,
            'id'             => (int) $item['id'],
            'name'           => (string) $item['name'],
            'watts'          => (float) $item['watts'],
            'priority_tier'  => (int) $item['priority_tier'],
            'user_enabled'   => (bool) $item['user_enabled'],
            'powered'        => false,
            'status'         => 'USER_OFF',
            'primary_source' => 'NONE',
            'solar_watts'    => 0.0,
            'battery_watts'  => 0.0,
            'grid_watts'     => 0.0,
            'reason'         => 'Disabled by user',
        ];
    }

    usort($appliances, static function (array $a, array $b): int {
        if ($a['priority_tier'] !== $b['priority_tier']) {
            return $a['priority_tier'] <=> $b['priority_tier'];
        }
        return $a['input_order'] <=> $b['input_order'];
    });

    $remainingSolarW   = $liveSolarWatts;
    $remainingBatteryW = $usableBatteryWh;
    $remainingGridW    = $gridAvailable ? $gridMaxImportW : 0.0;

    $totalRequestedWatts  = 0.0;
    $servedLoadWatts      = 0.0;
    $shedLoadWatts        = 0.0;
    $solarSuppliedWatts   = 0.0;
    $batterySuppliedWatts = 0.0;
    $gridSuppliedWatts    = 0.0;
    $activeCount          = 0;
    $shedCount            = 0;

    foreach ($appliances as &$app) {
        if (!$app['user_enabled']) {
            continue;
        }

        $totalRequestedWatts += $app['watts'];

        if ($app['watts'] <= 0.0) {
            $app['powered']        = true;
            $app['status']         = 'ACTIVE';
            $app['primary_source'] = 'SOLAR';
            $app['reason']         = 'Zero-watt standby load';
            $activeCount++;
            continue;
        }

        $allowGridForLoad    = $gridAvailable && !($isPeakHour && $app['priority_tier'] === 3);
        $gridBudgetForLoad   = $allowGridForLoad ? $remainingGridW : 0.0;
        $maxAvailableForLoad = $remainingSolarW + $remainingBatteryW + $gridBudgetForLoad;

        if ($app['watts'] <= $maxAvailableForLoad + 1e-6) {
            $needed = $app['watts'];

            $fromSolar       = min($needed, $remainingSolarW);
            $remainingSolarW = max(0.0, $remainingSolarW - $fromSolar);
            $needed          = max(0.0, $needed - $fromSolar);

            $fromBattery       = min($needed, $remainingBatteryW);
            $remainingBatteryW = max(0.0, $remainingBatteryW - $fromBattery);
            $needed            = max(0.0, $needed - $fromBattery);

            $fromGrid       = ($allowGridForLoad && $needed > 1e-6) ? min($needed, $remainingGridW) : 0.0;
            $remainingGridW = max(0.0, $remainingGridW - $fromGrid);

            $app['powered']       = true;
            $app['status']        = 'ACTIVE';
            $app['solar_watts']   = round($fromSolar, 2);
            $app['battery_watts'] = round($fromBattery, 2);
            $app['grid_watts']    = round($fromGrid, 2);

            $solarSuppliedWatts   += $fromSolar;
            $batterySuppliedWatts += $fromBattery;
            $gridSuppliedWatts    += $fromGrid;
            $servedLoadWatts      += $app['watts'];
            $activeCount++;

            if ($fromSolar >= $fromBattery && $fromSolar >= $fromGrid && $fromBattery < 0.5 && $fromGrid < 0.5) {
                $app['primary_source'] = 'SOLAR';
                $app['reason']         = 'Powered 100% by free Solar PV';
            } elseif ($fromGrid < 0.5 && $fromSolar > 0.5 && $fromBattery > 0.5) {
                $app['primary_source'] = ($fromSolar >= $fromBattery) ? 'SOLAR' : 'BATTERY';
                $app['reason']         = 'Hybrid clean dispatch (Solar PV + Battery)';
            } elseif ($fromBattery >= $fromSolar && $fromBattery >= $fromGrid && $fromGrid < 0.5) {
                $app['primary_source'] = 'BATTERY';
                $app['reason']         = 'Powered by Battery Bank (above reserve floor)';
            } elseif ($fromGrid > 0.5 && ($fromSolar > 0.5 || $fromBattery > 0.5)) {
                $app['primary_source'] = 'HYBRID_GRID';
                $app['reason']         = $isPeakHour
                    ? 'Priority load assisted by Utility Grid during Peak hour'
                    : 'Blended dispatch supplemented by Off-Peak Utility Grid';
            } else {
                $app['primary_source'] = 'GRID';
                $app['reason']         = $isPeakHour
                    ? 'Critical/Essential load sustained by Peak Utility Grid'
                    : 'Powered by Off-Peak Utility Grid';
            }
        } else {
            $app['powered']        = false;
            $app['status']         = 'AUTO_SHED';
            $app['primary_source'] = 'NONE';
            $shedLoadWatts        += $app['watts'];
            $shedCount++;

            if ($isPeakHour && $app['priority_tier'] === 3 && $gridAvailable) {
                $app['reason'] = 'Peak tariff protection (Tier 3 blocked from expensive peak grid)';
            } elseif (!$gridAvailable && $batterySocPct <= $reserveFloorPct) {
                $app['reason'] = 'Grid outage & battery at reserve floor';
            } elseif (!$gridAvailable) {
                $app['reason'] = 'Grid outage & insufficient Solar/Battery capacity';
            } else {
                $app['reason'] = 'Insufficient available generation & grid import capacity';
            }
        }
    }
    unset($app);

    $outputAppliances = array_map(static function (array $item): array {
        unset($item['input_order']);
        $item['watts'] = round((float) $item['watts'], 2);
        return $item;
    }, $appliances);

    $solarToBatteryWatts      = min($remainingSolarW, $batteryChargeHeadroomWh);
    $leftoverSolarAfterCharge = max(0.0, $remainingSolarW - $solarToBatteryWatts);
    $gridExportWatts          = $gridAvailable ? $leftoverSolarAfterCharge : 0.0;
    $curtailedSolarWatts      = $gridAvailable ? 0.0 : $leftoverSolarAfterCharge;

    $batteryNetFlowWatts = $solarToBatteryWatts - $batterySuppliedWatts;

    $batteryState = 'IDLE';
    if ($batteryNetFlowWatts > 0.5) {
        $batteryState = 'CHARGING';
    } elseif ($batteryNetFlowWatts < -0.5) {
        $batteryState = 'DISCHARGING';
    } elseif ($batterySocPct <= $reserveFloorPct) {
        $batteryState = 'RESERVE_LOCKED';
    }

    $batterySocAfterPct = $batterySocPct;
    if ($batteryCapacityWh > 0.0) {
        $batterySocAfterPct = max(0.0, min(100.0, $batterySocPct + (($batteryNetFlowWatts / $batteryCapacityWh) * 100.0)));
    }

    $backupHoursLeft     = 0.0;
    $referenceDrainWatts = ($batterySuppliedWatts > 1e-6) ? $batterySuppliedWatts : $servedLoadWatts;
    if ($usableBatteryWh > 0.0 && $referenceDrainWatts > 1e-6) {
        $backupHoursLeft = min(999.0, max(0.0, $usableBatteryWh / $referenceDrainWatts));
    }

    $gridCostPkrPerHour         = ($gridSuppliedWatts / 1000.0) * $appliedRatePkr;
    $referenceGridWatts         = $gridAvailable ? $totalRequestedWatts : $servedLoadWatts;
    $baselineGridCostPkrPerHour = ($referenceGridWatts / 1000.0) * $appliedRatePkr;
    $pkrSavedPerHour            = max(0.0, $baselineGridCostPkrPerHour - $gridCostPkrPerHour);

    $cleanDisplacedKwh = ($solarSuppliedWatts + $batterySuppliedWatts + $gridExportWatts) / 1000.0;
    $co2SavedKgPerHour = $cleanDisplacedKwh * 0.48;

    $execMs = (hrtime(true) - $startNs) / 1_000_000.0;

    return [
        'ok'                    => true,
        'engine'                => 'php_fallback',
        'execution_time_ms'     => round($execMs, 3),
        'live_solar_watts'      => round($liveSolarWatts, 2),
        'solar_supplied_watts'  => round($solarSuppliedWatts, 2),
        'battery_supplied_watts'=> round($batterySuppliedWatts, 2),
        'grid_supplied_watts'   => round($gridSuppliedWatts, 2),
        'battery_net_flow_watts'=> round($batteryNetFlowWatts, 2),
        'backup_hours_left'     => round($backupHoursLeft, 2),
        'pkr_saved_per_hour'    => round($pkrSavedPerHour, 2),
        'co2_saved_kg_per_hour' => round($co2SavedKgPerHour, 3),
        'inputs_clamped'        => [
            'solar_capacity_kw' => round($solarCapacityKw, 3),
            'cloud_cover_pct'   => round($cloudCoverPct, 2),
            'battery_kwh'       => round($batteryKwh, 3),
            'battery_soc_pct'   => round($batterySocPct, 2),
            'reserve_floor_pct' => round($reserveFloorPct, 2),
            'grid_available'    => $gridAvailable,
            'is_peak_hour'      => $isPeakHour,
            'peak_rate_pkr'     => round($peakRatePkr, 2),
            'offpeak_rate_pkr'  => round($offpeakRatePkr, 2),
        ],
        'power_flow' => [
            'live_solar_watts'      => round($liveSolarWatts, 2),
            'total_requested_watts' => round($totalRequestedWatts, 2),
            'served_load_watts'     => round($servedLoadWatts, 2),
            'shed_load_watts'       => round($shedLoadWatts, 2),
            'solar_supplied_watts'  => round($solarSuppliedWatts, 2),
            'battery_supplied_watts'=> round($batterySuppliedWatts, 2),
            'grid_supplied_watts'   => round($gridSuppliedWatts, 2),
            'solar_to_battery_watts'=> round($solarToBatteryWatts, 2),
            'grid_export_watts'     => round($gridExportWatts, 2),
            'curtailed_solar_watts' => round($curtailedSolarWatts, 2),
            'battery_net_flow_watts'=> round($batteryNetFlowWatts, 2),
            'battery_state'         => $batteryState,
        ],
        'battery' => [
            'soc_before_pct'    => round($batterySocPct, 2),
            'soc_after_1h_pct'  => round($batterySocAfterPct, 2),
            'reserve_floor_pct' => round($reserveFloorPct, 2),
            'usable_wh'         => round($usableBatteryWh, 2),
            'net_flow_watts'    => round($batteryNetFlowWatts, 2),
            'state'             => $batteryState,
            'backup_hours_left' => round($backupHoursLeft, 2),
        ],
        'metrics' => [
            'tariff_period'                 => $isPeakHour ? 'PEAK' : 'OFF_PEAK',
            'applied_rate_pkr'              => round($appliedRatePkr, 2),
            'grid_cost_pkr_per_hour'        => round($gridCostPkrPerHour, 2),
            'baseline_grid_cost_pkr_per_hour' => round($baselineGridCostPkrPerHour, 2),
            'pkr_saved_per_hour'            => round($pkrSavedPerHour, 2),
            'co2_saved_kg_per_hour'         => round($co2SavedKgPerHour, 3),
            'active_appliances_count'       => $activeCount,
            'shed_appliances_count'         => $shedCount,
            'execution_time_ms'             => round($execMs, 3),
        ],
        'appliances' => $outputAppliances,
    ];
}

$fallbackReason = null;
$binaryPath     = resolve_optimizer_binary();
$result         = null;

if ($binaryPath !== null) {
    $result = run_cpp_optimizer($binaryPath, $optimizerInput, $fallbackReason);
} else {
    $fallbackReason = 'Compiled C++17 binary not found in /engine; using PHP fallback solver.';
}

if ($result !== null) {
    $engineMode   = 'CPP_NATIVE';
    $engineSource = 'cpp';
} else {
    $result       = run_php_fallback_optimizer($optimizerInput);
    $engineMode   = 'PHP_FALLBACK';
    $engineSource = 'php_fallback';
}

$result['engine_mode'] = $engineMode;
if ($fallbackReason !== null) {
    $result['fallback_reason'] = $fallbackReason;
}

function record_telemetry_if_needed(
    array $result,
    int $presetId,
    int $simulatedHour,
    bool $gridAvailable,
    bool $isPeakHour,
    float $exportRatePkr,
    string $engineSource,
    bool $forceLog
): array {
    $shedCount = (int) ($result['metrics']['shed_appliances_count'] ?? 0);
    $isNoteworthyEvent = (!$gridAvailable) || ($shedCount > 0) || $forceLog;

    if (!$isNoteworthyEvent) {
        return [
            'logged'    => false,
            'throttled' => false,
            'log_id'    => null,
            'reason'    => 'Normal grid operation with zero shed loads (no alert logged).',
        ];
    }

    $shedNames = [];
    foreach (($result['appliances'] ?? []) as $app) {
        if (($app['status'] ?? '') === 'AUTO_SHED') {
            $shedNames[] = (string) ($app['name'] ?? 'Unknown');
        }
    }
    sort($shedNames);
    $shedJson = json_encode($shedNames, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';

    $pf      = $result['power_flow'] ?? [];
    $batt    = $result['battery'] ?? [];
    $metrics = $result['metrics'] ?? [];

    $solarGenW     = max(0, (int) round((float) ($pf['live_solar_watts'] ?? 0)));
    $totalDemandW  = max(0, (int) round((float) ($pf['total_requested_watts'] ?? 0)));
    $servedLoadW   = max(0, (int) round((float) ($pf['served_load_watts'] ?? 0)));
    $shedLoadW     = max(0, (int) round((float) ($pf['shed_load_watts'] ?? 0)));
    $gridImportW   = max(0, (int) round((float) ($pf['grid_supplied_watts'] ?? 0)));
    $gridExportW   = max(0, (int) round((float) ($pf['grid_export_watts'] ?? 0)));

    $batteryPowerW = (int) round(-((float) ($pf['battery_net_flow_watts'] ?? 0)));

    $socBefore     = round((float) ($batt['soc_before_pct'] ?? 0), 2);
    $socAfter      = round((float) ($batt['soc_after_1h_pct'] ?? $socBefore), 2);
    $tariffPeriod  = $isPeakHour ? 'peak' : 'off_peak';
    $appliedRate   = round((float) ($metrics['applied_rate_pkr'] ?? 0), 2);

    $importCost    = ($gridImportW / 1000.0) * $appliedRate;
    $exportCredit  = ($gridExportW / 1000.0) * $exportRatePkr;
    $hourlyCost    = round($importCost - $exportCredit, 2);
    $hourlySavings = round((float) ($metrics['pkr_saved_per_hour'] ?? 0), 2);

    $throttleSeconds = 10;
    $fingerprint = sha1(implode('|', [
        $presetId,
        $gridAvailable ? '1' : '0',
        $tariffPeriod,
        $servedLoadW,
        $shedLoadW,
        $shedJson,
    ]));

    init_secure_session();
    $now = time();
    if (!$forceLog && isset($_SESSION['voltgrid_last_log']) && is_array($_SESSION['voltgrid_last_log'])) {
        $last = $_SESSION['voltgrid_last_log'];
        if (
            ($last['fingerprint'] ?? '') === $fingerprint
            && ($now - (int) ($last['timestamp'] ?? 0)) < $throttleSeconds
        ) {
            return [
                'logged'    => false,
                'throttled' => true,
                'log_id'    => $last['log_id'] ?? null,
                'reason'    => 'Identical outage/shedding event throttled within 10-second window.',
            ];
        }
    }

    $dbErr = null;
    $pdo   = try_get_db_connection($dbErr);
    if (!$pdo instanceof PDO) {
        return [
            'logged'    => false,
            'throttled' => false,
            'log_id'    => null,
            'reason'    => 'Database unavailable; telemetry not persisted.',
        ];
    }

    try {

        $validPresetId = null;
        if ($presetId > 0) {
            $checkPreset = $pdo->prepare('SELECT id FROM site_presets WHERE id = :id LIMIT 1');
            $checkPreset->execute([':id' => $presetId]);
            if ($checkPreset->fetchColumn() !== false) {
                $validPresetId = $presetId;
            }
        }

        if (!$forceLog) {
            $dupStmt = $pdo->prepare(
                'SELECT id, shed_appliances_json
                 FROM telemetry_logs
                 WHERE ((:pid_is_null = 1 AND preset_id IS NULL) OR preset_id = :pid)
                   AND grid_available = :grid_avail
                   AND tariff_period = :tariff_period
                   AND served_load_w = :served_w
                   AND shed_load_w = :shed_w
                   AND created_at >= (NOW() - INTERVAL 10 SECOND)
                 ORDER BY id DESC
                 LIMIT 1'
            );
            $dupStmt->execute([
                ':pid_is_null'   => $validPresetId === null ? 1 : 0,
                ':pid'           => $validPresetId ?? 0,
                ':grid_avail'    => $gridAvailable ? 1 : 0,
                ':tariff_period' => $tariffPeriod,
                ':served_w'      => $servedLoadW,
                ':shed_w'        => $shedLoadW,
            ]);
            $existingRow = $dupStmt->fetch();
            if (is_array($existingRow)) {
                $existingShed = json_decode((string) ($existingRow['shed_appliances_json'] ?? '[]'), true);
                if (is_array($existingShed)) {
                    sort($existingShed);
                }
                if ($existingShed === $shedNames) {
                    $_SESSION['voltgrid_last_log'] = [
                        'fingerprint' => $fingerprint,
                        'timestamp'   => $now,
                        'log_id'      => (int) $existingRow['id'],
                    ];
                    return [
                        'logged'    => false,
                        'throttled' => true,
                        'log_id'    => (int) $existingRow['id'],
                        'reason'    => 'Recent identical event already recorded in database.',
                    ];
                }
            }
        }

        $insertStmt = $pdo->prepare(
            'INSERT INTO telemetry_logs (
                preset_id, simulated_hour, grid_available, solar_generation_w,
                total_demand_w, served_load_w, shed_load_w, grid_import_w, grid_export_w,
                battery_power_w, battery_soc_before, battery_soc_after,
                tariff_period, applied_rate_pkr, hourly_cost_pkr, hourly_savings_pkr,
                shed_appliances_json, engine_source
             ) VALUES (
                :preset_id, :simulated_hour, :grid_available, :solar_generation_w,
                :total_demand_w, :served_load_w, :shed_load_w, :grid_import_w, :grid_export_w,
                :battery_power_w, :battery_soc_before, :battery_soc_after,
                :tariff_period, :applied_rate_pkr, :hourly_cost_pkr, :hourly_savings_pkr,
                :shed_appliances_json, :engine_source
             )'
        );

        $insertStmt->execute([
            ':preset_id'            => $validPresetId,
            ':simulated_hour'       => $simulatedHour,
            ':grid_available'       => $gridAvailable ? 1 : 0,
            ':solar_generation_w'   => $solarGenW,
            ':total_demand_w'       => $totalDemandW,
            ':served_load_w'        => $servedLoadW,
            ':shed_load_w'          => $shedLoadW,
            ':grid_import_w'        => $gridImportW,
            ':grid_export_w'        => $gridExportW,
            ':battery_power_w'      => $batteryPowerW,
            ':battery_soc_before'   => $socBefore,
            ':battery_soc_after'    => $socAfter,
            ':tariff_period'        => $tariffPeriod,
            ':applied_rate_pkr'     => $appliedRate,
            ':hourly_cost_pkr'      => $hourlyCost,
            ':hourly_savings_pkr'   => $hourlySavings,
            ':shed_appliances_json' => $shedJson,
            ':engine_source'        => $engineSource,
        ]);

        $newId = (int) $pdo->lastInsertId();
        $_SESSION['voltgrid_last_log'] = [
            'fingerprint' => $fingerprint,
            'timestamp'   => $now,
            'log_id'      => $newId,
        ];

        return [
            'logged'    => true,
            'throttled' => false,
            'log_id'    => $newId,
            'reason'    => !$gridAvailable
                ? 'Grid outage event logged to telemetry_logs.'
                : ($shedCount > 0 ? 'Auto-shedding event logged to telemetry_logs.' : 'Snapshot saved to telemetry_logs.'),
        ];
    } catch (PDOException $e) {
        log_internal_error('telemetry_insert', $e);
        return [
            'logged'    => false,
            'throttled' => false,
            'log_id'    => null,
            'reason'    => 'Telemetry insert skipped due to database error.',
        ];
    }
}

$result['telemetry'] = record_telemetry_if_needed(
    $result,
    $presetId,
    $simulatedHour,
    $gridAvailable,
    $isPeakHour,
    $exportRatePkr,
    $engineSource,
    $forceLog
);

json_response($result, 200);
