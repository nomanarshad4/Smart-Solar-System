<?php
// api for the chat and voice helper

declare(strict_types=1);

require_once __DIR__ . '/security.php';

require_method('POST');

$payload = read_json_body(131072);
require_csrf_token($payload);

$message = sanitize_string(
    $payload['message'] ?? ($payload['question'] ?? ''),
    500,
    ''
);

if ($message === '') {
    json_response([
        'ok'    => false,
        'error' => 'Please enter or speak a question for the VoltGrid Assistant.',
    ], 400);
}

$gridState = [];
if (isset($payload['current_grid_state']) && is_array($payload['current_grid_state'])) {
    $gridState = $payload['current_grid_state'];
} elseif (isset($payload['context']) && is_array($payload['context'])) {
    $gridState = $payload['context'];
}

function normalize_grid_state(array $raw): array
{
    $appliances = [];
    if (isset($raw['appliances']) && is_array($raw['appliances'])) {
        foreach (array_slice($raw['appliances'], 0, 100) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $appliances[] = [
                'id'            => clamp_int($item['id'] ?? 0, 0, 100000000, 0),
                'name'          => sanitize_string($item['name'] ?? 'Appliance', 100, 'Appliance'),
                'watts'         => clamp_float($item['watts'] ?? ($item['wattage_w'] ?? 0), 0.0, 1000000.0, 0.0),
                'priority_tier' => clamp_int($item['priority_tier'] ?? 3, 1, 3, 3),
                'user_enabled'  => validate_bool($item['user_enabled'] ?? true, true),
                'status'        => sanitize_string($item['status'] ?? 'USER_OFF', 24, 'USER_OFF'),
                'reason'        => sanitize_string($item['reason'] ?? '', 180, ''),
            ];
        }
    }

    $shedList = [];
    if (isset($raw['shed_appliances']) && is_array($raw['shed_appliances'])) {
        foreach (array_slice($raw['shed_appliances'], 0, 30) as $entry) {
            if (is_string($entry)) {
                $shedList[] = [
                    'name'   => sanitize_string($entry, 100, 'Appliance'),
                    'watts'  => 0.0,
                    'reason' => '',
                ];
            } elseif (is_array($entry)) {
                $shedList[] = [
                    'name'   => sanitize_string($entry['name'] ?? 'Appliance', 100, 'Appliance'),
                    'watts'  => clamp_float($entry['watts'] ?? 0, 0.0, 1000000.0, 0.0),
                    'reason' => sanitize_string($entry['reason'] ?? '', 180, ''),
                ];
            }
        }
    } else {
        foreach ($appliances as $app) {
            if ($app['status'] === 'AUTO_SHED') {
                $shedList[] = [
                    'name'   => $app['name'],
                    'watts'  => $app['watts'],
                    'reason' => $app['reason'],
                ];
            }
        }
    }

    $solarCapKw = clamp_float($raw['solar_capacity_kw'] ?? 5.0, 0.0, 10000.0, 5.0);
    $batteryKwh = clamp_float($raw['battery_kwh'] ?? 5.12, 0.0, 50000.0, 5.12);
    $socPct     = clamp_float($raw['battery_soc_pct'] ?? 75.0, 0.0, 100.0, 75.0);
    $reservePct = clamp_float($raw['reserve_floor_pct'] ?? 20.0, 0.0, 95.0, 20.0);

    $usableWh = ($socPct > $reservePct && $batteryKwh > 0.0)
        ? ($batteryKwh * 1000.0 * (($socPct - $reservePct) / 100.0))
        : 0.0;

    return [
        'site_name'             => sanitize_string($raw['site_name'] ?? 'your micro-grid', 100, 'your micro-grid'),
        'preset_slug'           => sanitize_string($raw['preset_slug'] ?? '', 64, ''),
        'solar_capacity_kw'     => $solarCapKw,
        'cloud_cover_pct'       => clamp_float($raw['cloud_cover_pct'] ?? 20.0, 0.0, 100.0, 20.0),
        'live_solar_watts'      => clamp_float($raw['live_solar_watts'] ?? 0.0, 0.0, 10000000.0, 0.0),
        'solar_supplied_watts'  => clamp_float($raw['solar_supplied_watts'] ?? 0.0, 0.0, 10000000.0, 0.0),
        'solar_to_battery_watts'=> clamp_float($raw['solar_to_battery_watts'] ?? 0.0, 0.0, 10000000.0, 0.0),
        'grid_export_watts'     => clamp_float($raw['grid_export_watts'] ?? 0.0, 0.0, 10000000.0, 0.0),
        'served_load_watts'     => clamp_float($raw['served_load_watts'] ?? 0.0, 0.0, 10000000.0, 0.0),
        'shed_load_watts'       => clamp_float($raw['shed_load_watts'] ?? 0.0, 0.0, 10000000.0, 0.0),
        'grid_supplied_watts'   => clamp_float($raw['grid_supplied_watts'] ?? 0.0, 0.0, 10000000.0, 0.0),
        'grid_max_import_w'     => clamp_float($raw['grid_max_import_w'] ?? 5000.0, 0.0, 100000000.0, 5000.0),
        'battery_kwh'           => $batteryKwh,
        'battery_soc_pct'       => $socPct,
        'reserve_floor_pct'     => $reservePct,
        'usable_battery_wh'     => clamp_float($raw['usable_battery_wh'] ?? $usableWh, 0.0, 50000000.0, $usableWh),
        'battery_net_flow_watts'=> clamp_float($raw['battery_net_flow_watts'] ?? 0.0, -10000000.0, 10000000.0, 0.0),
        'backup_hours_left'     => clamp_float($raw['backup_hours_left'] ?? 0.0, 0.0, 999.0, 0.0),
        'grid_available'        => validate_bool($raw['grid_available'] ?? true, true),
        'is_peak_hour'          => validate_bool($raw['is_peak_hour'] ?? false, false),
        'peak_rate_pkr'         => clamp_float($raw['peak_rate_pkr'] ?? 55.50, 0.0, 10000.0, 55.50),
        'offpeak_rate_pkr'      => clamp_float($raw['offpeak_rate_pkr'] ?? 43.20, 0.0, 10000.0, 43.20),
        'pkr_saved_per_hour'    => clamp_float($raw['pkr_saved_per_hour'] ?? 0.0, 0.0, 1000000.0, 0.0),
        'co2_saved_kg_per_hour' => clamp_float($raw['co2_saved_kg_per_hour'] ?? 0.0, 0.0, 100000.0, 0.0),
        'appliances'            => $appliances,
        'shed_appliances'       => $shedList,
    ];
}

function match_queried_appliance(string $qLower, array $state): ?array
{
    $keywordMap = [
        ['regex' => '/\b(ac|a\/c|air\s*conditioner|split|cooling)\b/', 'fallback_name' => '1.5-Ton Inverter AC', 'fallback_w' => 1350.0, 'tier' => 3],
        ['regex' => '/\b(geyser|water\s*heater|heater)\b/',            'fallback_name' => 'Electric Water Heater', 'fallback_w' => 1500.0, 'tier' => 3],
        ['regex' => '/\b(motor|pump|submersible)\b/',                  'fallback_name' => 'Submersible Water Motor', 'fallback_w' => 750.0, 'tier' => 2],
        ['regex' => '/\b(iron|steam\s*iron)\b/',                       'fallback_name' => 'Electric Steam Iron', 'fallback_w' => 1000.0, 'tier' => 3],
        ['regex' => '/\b(washing\s*machine|washer|laundry)\b/',        'fallback_name' => 'Automatic Washing Machine', 'fallback_w' => 500.0, 'tier' => 3],
        ['regex' => '/\b(microwave|oven)\b/',                          'fallback_name' => 'Microwave Oven', 'fallback_w' => 900.0, 'tier' => 2],
        ['regex' => '/\b(kettle|dispenser)\b/',                        'fallback_name' => 'Electric Water Dispenser / Kettle', 'fallback_w' => 1200.0, 'tier' => 3],
        ['regex' => '/\b(autoclave|steriliz)/',                        'fallback_name' => 'Tabletop Sterilization Autoclave', 'fallback_w' => 1400.0, 'tier' => 2],
    ];

    foreach ($keywordMap as $entry) {
        if (!preg_match($entry['regex'], $qLower)) {
            continue;
        }

        foreach ($state['appliances'] as $app) {
            if (preg_match($entry['regex'], strtolower($app['name']))) {
                return [
                    'name'          => $app['name'],
                    'watts'         => $app['watts'],
                    'priority_tier' => $app['priority_tier'],
                    'status'        => $app['status'],
                    'user_enabled'  => $app['user_enabled'],
                ];
            }
        }

        return [
            'name'          => $entry['fallback_name'],
            'watts'         => $entry['fallback_w'],
            'priority_tier' => $entry['tier'],
            'status'        => 'USER_OFF',
            'user_enabled'  => false,
        ];
    }

    return null;
}

function run_deterministic_advisor(string $message, array $state): array
{
    $qLower = strtolower(trim($message));

    $siteName    = (string) $state['site_name'];
    $solarW      = (float) $state['live_solar_watts'];
    $servedW     = (float) $state['served_load_watts'];
    $shedW       = (float) $state['shed_load_watts'];
    $gridW       = (float) $state['grid_supplied_watts'];
    $gridCapW    = (float) $state['grid_max_import_w'];
    $battFlowW   = (float) $state['battery_net_flow_watts'];
    $socPct      = (float) $state['battery_soc_pct'];
    $reservePct  = (float) $state['reserve_floor_pct'];
    $usableWh    = (float) $state['usable_battery_wh'];
    $backupHours = (float) $state['backup_hours_left'];
    $gridOnline  = (bool) $state['grid_available'];
    $isPeak      = (bool) $state['is_peak_hour'];
    $peakRate    = (float) $state['peak_rate_pkr'];
    $offpeakRate = (float) $state['offpeak_rate_pkr'];
    $appliedRate = $isPeak ? $peakRate : $offpeakRate;
    $pkrSaved    = (float) $state['pkr_saved_per_hour'];
    $co2Saved    = (float) $state['co2_saved_kg_per_hour'];
    $shedApps    = $state['shed_appliances'];

    if (preg_match('/\b(simulate|trigger|start|cause|test|turn\s*off|cut|drop|kill|disable)\b.*\b(outage|grid|wapda|power|feeder|blackout)\b/', $qLower)
        || preg_match('/\b(grid\s*outage|load\s*shedding\s*mode|go\s*offline|island\s*mode)\b/', $qLower)
    ) {
        if (!$gridOnline) {
            return [
                'intent' => 'TRIGGER_OUTAGE',
                'action' => ['type' => 'TRIGGER_OUTAGE', 'label' => 'GRID OUTAGE ACTIVE'],
                'reply'  => sprintf(
                    'The utility grid feeder is already in OUTAGE mode at %s. Solar PV (%.0f W) and Battery (%.0f%% SoC, %.2f hrs backup) are handling priority loads.',
                    $siteName,
                    $solarW,
                    $socPct,
                    $backupHours
                ),
                'tips'   => ['Say "Restore the grid" when you want to reconnect WAPDA/DISCO power.'],
            ];
        }

        return [
            'intent' => 'TRIGGER_OUTAGE',
            'action' => ['type' => 'TRIGGER_OUTAGE', 'label' => 'TRIGGER_OUTAGE'],
            'reply'  => sprintf(
                'Grid outage simulated on %s. Switching the feeder breaker OPEN now so the optimizer protects Tier 1 critical loads using %.0f W solar PV and %.0f%% battery SoC.',
                $siteName,
                $solarW,
                $socPct
            ),
            'tips'   => ['Check the Power-Flow Canvas and Audit Log table — the outage event is automatically logged to MySQL.'],
        ];
    }

    if (preg_match('/\b(restore|reconnect|turn\s*on|enable|bring\s*back|resume)\b.*\b(grid|wapda|power|utility|feeder)\b/', $qLower)
        || preg_match('/\b(grid\s*online|grid\s*back|power\s*back)\b/', $qLower)
    ) {
        return [
            'intent' => 'RESTORE_GRID',
            'action' => ['type' => 'RESTORE_GRID', 'label' => 'RESTORE_GRID'],
            'reply'  => sprintf(
                'Utility grid feeder restored on %s. Re-synchronizing AC bus to 230V / 50Hz and rebalancing loads under %s tariff (PKR %.2f/kWh).',
                $siteName,
                $isPeak ? 'Peak' : 'Off-Peak',
                $appliedRate
            ),
            'tips'   => ['Note: If Peak TOU mode is enabled, Tier 3 loads stay protected from expensive Peak Grid imports.'],
        ];
    }

    if (preg_match('/\b(switch|change|load|open|select|go\s*to)\b.*\b(clinic|medical|hospital|lab|university|campus|computer|home|house|residential)\b/', $qLower)) {
        $targetSlug  = 'residential-solar-home';
        $targetLabel = 'Residential Solar Home';
        if (preg_match('/\b(clinic|medical|hospital)\b/', $qLower)) {
            $targetSlug  = 'small-medical-clinic';
            $targetLabel = 'Small Medical Clinic';
        } elseif (preg_match('/\b(lab|university|campus|computer)\b/', $qLower)) {
            $targetSlug  = 'university-computer-lab';
            $targetLabel = 'University Computer Lab';
        }

        return [
            'intent' => 'SWITCH_PRESET',
            'action' => ['type' => 'SWITCH_PRESET', 'preset_slug' => $targetSlug, 'label' => 'SWITCH_PRESET: ' . $targetLabel],
            'reply'  => sprintf('Switching the SCADA control room to the %s preset and reloading its priority-tier appliances and TOU tariff rules.', $targetLabel),
            'tips'   => ['Ask "Can I turn on the AC right now?" after the new preset loads.'],
        ];
    }

    if (preg_match('/\b(off[\s-]?peak|disable\s*peak|exit\s*peak|turn\s*off\s*peak|normal\s*tariff)\b/', $qLower)) {
        return [
            'intent' => 'SET_PEAK',
            'action' => ['type' => 'SET_PEAK', 'is_peak' => false, 'label' => 'SET_PEAK: OFF-PEAK'],
            'reply'  => sprintf(
                'Switched NEPRA TOU tariff to OFF-PEAK (PKR %.2f/kWh). Utility grid is now permitted to supply all priority tiers if needed.',
                $offpeakRate
            ),
            'tips'   => ['Off-peak hours are ideal for running deferrable loads like water motors or laundry.'],
        ];
    }

    if (preg_match('/\b(switch|set|enable|turn\s*on|activate|simulate)\b.*\b(peak|tou\s*peak|expensive\s*tariff)\b/', $qLower)
        || preg_match('/^peak\s*(mode|tariff|hour|hours)?$/', $qLower)
    ) {
        return [
            'intent' => 'SET_PEAK',
            'action' => ['type' => 'SET_PEAK', 'is_peak' => true, 'label' => 'SET_PEAK: PEAK'],
            'reply'  => sprintf(
                'Switched NEPRA TOU tariff to PEAK mode (PKR %.2f/kWh, 18:00-22:00). Tier 3 non-essential loads are now blocked from expensive Peak Grid imports.',
                $peakRate
            ),
            'tips'   => ['Ask "Why were appliances turned off?" to inspect which loads Peak Tariff Protection shed.'],
        ];
    }

    $isCanRunQuestion = (bool) preg_match('/\b(can\s*i|should\s*i|safe\s*to|enough\s*power|ok\s*to|okay\s*to|possible\s*to|able\s*to)\b/', $qLower);
    $matchedApp       = match_queried_appliance($qLower, $state);

    if ($matchedApp !== null && ($isCanRunQuestion || preg_match('/\b(turn\s*on|run|use|start)\b/', $qLower))) {
        $appName = $matchedApp['name'];
        $appW    = $matchedApp['watts'];
        $appTier = $matchedApp['priority_tier'];

        $solarSurplusW = max(0.0, $solarW - $servedW);

        $cleanMarginW  = max(0.0, ($solarW + $usableWh) - $servedW);
        $gridMarginW   = $gridOnline ? max(0.0, $gridCapW - $gridW) : 0.0;
        $estCostPerHr  = ($appW / 1000.0) * $appliedRate;

        if ($matchedApp['status'] === 'ACTIVE') {
            $newBackup = ($usableWh > 0.0 && $servedW > 0.0) ? ($usableWh / $servedW) : $backupHours;
            return [
                'intent' => 'APPLIANCE_CHECK',
                'action' => null,
                'reply'  => sprintf(
                    '%s (%.0f W) is already running at %s. %s Battery is at %.0f%% SoC with %.2f hours of safe backup remaining.',
                    $appName,
                    $appW,
                    $siteName,
                    $isPeak ? 'Peak TOU is active, so it is currently sustained by clean Solar/Battery power.' : 'Current tariff rate is PKR ' . number_format($appliedRate, 2) . '/kWh.',
                    $socPct,
                    $newBackup
                ),
                'tips'   => ['If clouds roll in during Peak hours, Tier 3 loads will be auto-shed first to protect Critical circuits.'],
            ];
        }

        if ($solarSurplusW >= $appW) {
            return [
                'intent' => 'APPLIANCE_CHECK',
                'action' => null,
                'reply'  => sprintf(
                    'Yes, it is safe to run %s (%.0f W). You have %.0f W of free Solar PV surplus right now, so it will add PKR 0.00/hr to your electricity bill and save PKR %.2f/hr versus the utility grid.',
                    $appName,
                    $appW,
                    $solarSurplusW,
                    $estCostPerHr
                ),
                'tips'   => ['Midday solar surplus is the cheapest time to run high-wattage appliances.'],
            ];
        }

        if (!$gridOnline) {
            if ($cleanMarginW >= $appW && $socPct > $reservePct) {
                $estDrain = max(1.0, ($servedW - $solarW) + $appW);
                $estHrs   = $usableWh / $estDrain;
                return [
                    'intent' => 'APPLIANCE_CHECK',
                    'action' => null,
                    'reply'  => sprintf(
                        'Caution: Grid is in outage, so %s (%.0f W) can run on Solar plus Battery, but your safe backup runtime will drop to roughly %.2f hours above the %.0f%% reserve floor.',
                        $appName,
                        $appW,
                        $estHrs,
                        $reservePct
                    ),
                    'tips'   => ['Consider keeping high-draw Tier 3 loads off during outages to preserve battery for Tier 1 critical circuits.'],
                ];
            }

            return [
                'intent' => 'APPLIANCE_CHECK',
                'action' => null,
                'reply'  => sprintf(
                    'No — do not turn on %s (%.0f W) right now. The grid is in OUTAGE, solar surplus is %.0f W, and usable battery margin is only %.0f Wh above your %.0f%% reserve floor. Turning it on would trigger AUTO-SHED.',
                    $appName,
                    $appW,
                    $solarSurplusW,
                    $cleanMarginW,
                    $reservePct
                ),
                'tips'   => ['Wait for grid restoration or higher solar output before starting heavy loads.'],
            ];
        }

        if ($isPeak && $appTier === 3) {
            if ($cleanMarginW >= $appW) {
                return [
                    'intent' => 'APPLIANCE_CHECK',
                    'action' => null,
                    'reply'  => sprintf(
                        'Partially safe: Peak tariff (PKR %.2f/kWh) is active, so %s (%.0f W, Tier 3) is blocked from Peak Grid imports. It can run briefly on Solar plus Battery (%.0f Wh usable margin), which avoids PKR %.2f/hr in Peak charges.',
                        $peakRate,
                        $appName,
                        $appW,
                        $cleanMarginW,
                        $estCostPerHr
                    ),
                    'tips'   => ['Switch back to Off-Peak after 22:00 or wait for sunny hours to avoid draining your evening battery reserve.'],
                ];
            }

            return [
                'intent' => 'APPLIANCE_CHECK',
                'action' => null,
                'reply'  => sprintf(
                    'No — Peak Tariff Protection is active (PKR %.2f/kWh). Solar surplus (%.0f W) and battery margin cannot cover %s (%.0f W), so VoltGrid will auto-shed it to save PKR %.2f/hr.',
                    $peakRate,
                    $solarSurplusW,
                    $appName,
                    $appW,
                    $estCostPerHr
                ),
                'tips'   => ['Pre-cool rooms before 18:00 while solar is high, or switch to Off-Peak mode to permit grid usage.'],
            ];
        }

        if ($gridMarginW + $cleanMarginW >= $appW) {
            return [
                'intent' => 'APPLIANCE_CHECK',
                'action' => null,
                'reply'  => sprintf(
                    'Yes, you can turn on %s (%.0f W). Solar surplus (%.0f W) and the %s utility grid can cover it. Estimated marginal grid cost is up to PKR %.2f/hr at PKR %.2f/kWh.',
                    $appName,
                    $appW,
                    $solarSurplusW,
                    $isPeak ? 'Peak' : 'Off-Peak',
                    $estCostPerHr,
                    $appliedRate
                ),
                'tips'   => ['Only enable what you need so excess solar can keep charging your battery bank.'],
            ];
        }

        return [
            'intent' => 'APPLIANCE_CHECK',
            'action' => null,
            'reply'  => sprintf(
                'Not recommended: %s (%.0f W) exceeds your remaining combined capacity (%.0f W clean margin + %.0f W grid import headroom).',
                $appName,
                $appW,
                $cleanMarginW,
                $gridMarginW
            ),
            'tips'   => ['Turn off another heavy Tier 2 or Tier 3 appliance before starting this load.'],
        ];
    }

    if (preg_match('/\b(battery|backup|last|long|hours|soc|charge|reserve)\b/', $qLower)) {
        $flowDesc = $battFlowW > 1.0
            ? sprintf('charging at +%.0f W from surplus solar', $battFlowW)
            : ($battFlowW < -1.0 ? sprintf('discharging at %.0f W', abs($battFlowW)) : 'idle');

        if ($socPct <= $reservePct) {
            return [
                'intent' => 'BATTERY_STATUS',
                'action' => null,
                'reply'  => sprintf(
                    'Battery bank is at %.0f%% SoC, which is at or below the %.0f%% reserve floor. Safe backup runtime is 0.00 hours because VoltGrid locks discharge to protect battery health.',
                    $socPct,
                    $reservePct
                ),
                'tips'   => ['Wait for solar generation or off-peak utility power to recharge above the reserve floor.'],
            ];
        }

        return [
            'intent' => 'BATTERY_STATUS',
            'action' => null,
            'reply'  => sprintf(
                'Your battery is at %.0f%% SoC (reserve floor %.0f%%) and is currently %s. At your current load, it will last approximately %.2f hours before hitting the protected reserve floor.',
                $socPct,
                $reservePct,
                $flowDesc,
                $backupHours
            ),
            'tips'   => ['Turning off Tier 3 loads like air conditioning extends backup runtime sharply during evening outages.'],
        ];
    }

    if (preg_match('/\b(why|shed|turned\s*off|shut\s*off|cut\s*off|stopped|dropped|disabled)\b/', $qLower)) {
        if (empty($shedApps) && $shedW <= 0.0) {
            return [
                'intent' => 'SHED_EXPLANATION',
                'action' => null,
                'reply'  => sprintf(
                    'No appliances are auto-shed right now at %s. Live Solar (%.0f W), Battery (%.0f%% SoC), and %s are covering all %.0f W of active demand.',
                    $siteName,
                    $solarW,
                    $socPct,
                    $gridOnline ? 'Utility Grid' : 'backup storage',
                    $servedW
                ),
                'tips'   => ['Try saying "Simulate a grid outage" or switching to Peak mode to watch priority shedding live.'],
            ];
        }

        $itemsText = [];
        foreach (array_slice($shedApps, 0, 5) as $app) {
            $piece = $app['name'];
            if ($app['watts'] > 0) {
                $piece .= sprintf(' (%.0f W)', $app['watts']);
            }
            if ($app['reason'] !== '') {
                $piece .= ' - ' . $app['reason'];
            }
            $itemsText[] = $piece;
        }

        $reply = sprintf(
            'VoltGrid auto-shed %.0f W at %s to protect Tier 1 critical loads and battery health: %s.',
            $shedW,
            $siteName,
            implode('; ', $itemsText)
        );

        $tips = [];
        if ($isPeak && $gridOnline) {
            $tips[] = 'Peak TOU protection blocks Tier 3 loads from expensive Peak Grid imports (18:00-22:00).';
        }
        if (!$gridOnline && $socPct <= $reservePct) {
            $tips[] = sprintf('Battery hit the %.0f%% reserve floor during outage, locking further discharge.', $reservePct);
        }
        if (empty($tips)) {
            $tips[] = 'Shift deferrable loads to sunny off-peak hours (11:00-15:00) for zero-cost operation.';
        }

        return [
            'intent' => 'SHED_EXPLANATION',
            'action' => null,
            'reply'  => $reply,
            'tips'   => $tips,
        ];
    }

    if (preg_match('/\b(save|saving|savings|pkr|rupee|bill|cost|tariff|rate|co2|carbon|emission)\b/', $qLower)) {
        return [
            'intent' => 'SAVINGS_REPORT',
            'action' => null,
            'reply'  => sprintf(
                'At %s under %s tariff (PKR %.2f/kWh), VoltGrid is saving PKR %.2f per hour and avoiding %.3f kg of CO2 per hour compared to running 100%% on the utility grid.',
                $siteName,
                $isPeak ? 'Peak' : 'Off-Peak',
                $appliedRate,
                $pkrSaved,
                $co2Saved
            ),
            'tips'   => ['Open the Audit Report button in the top bar for cumulative PKR savings and printable PDF sign-off.'],
        ];
    }

    if (preg_match('/\b(solar|pv|sun|cloud|panel|generat)\b/', $qLower)) {
        return [
            'intent' => 'SOLAR_STATUS',
            'action' => null,
            'reply'  => sprintf(
                'Solar PV array at %s is producing %.0f W (rated %.1f kW, %.0f%% cloud cover). Exporting %.0f W to the grid and storing %.0f W in the battery bank.',
                $siteName,
                $solarW,
                (float) $state['solar_capacity_kw'],
                (float) $state['cloud_cover_pct'],
                (float) $state['grid_export_watts'],
                (float) $state['solar_to_battery_watts']
            ),
            'tips'   => ['Lower cloud cover to 10% in Sunny Midday mode to maximize free solar export and charging.'],
        ];
    }

    return [
        'intent' => 'STATUS_SUMMARY',
        'action' => null,
        'reply'  => sprintf(
            '%s status: Solar %.0f W, Active Load %.0f W (%s auto-shed), Grid %s (%s, PKR %.2f/kWh), Battery %.0f%% SoC (%.2f hrs backup), saving PKR %.2f/hr and %.3f kg CO2/hr.',
            $siteName,
            $solarW,
            $servedW,
            $shedW > 0 ? sprintf('%.0f W', $shedW) : '0 W',
            $gridOnline ? 'ONLINE' : 'OUTAGE',
            $isPeak ? 'Peak' : 'Off-Peak',
            $appliedRate,
            $socPct,
            $backupHours,
            $pkrSaved,
            $co2Saved
        ),
        'tips'   => ['Try asking: "Can I turn on the AC right now?", "Simulate a grid outage", or "How long will my battery last?"'],
    ];
}

function try_optional_llm_enrichment(string $message, array $state, string $deterministicReply): ?string
{
    $apiKey = trim((string) (env('LLM_API_KEY', '') ?? ''));
    if ($apiKey === '' || !function_exists('curl_init')) {
        return null;
    }

    $model = trim((string) (env('LLM_MODEL', 'gemini-2.0-flash') ?? 'gemini-2.0-flash'));
    if (!preg_match('/^[a-z0-9._-]+$/i', $model)) {
        $model = 'gemini-2.0-flash';
    }

    $summaryContext = [
        'site_name'             => $state['site_name'],
        'live_solar_watts'      => round((float) $state['live_solar_watts']),
        'served_load_watts'     => round((float) $state['served_load_watts']),
        'shed_load_watts'       => round((float) $state['shed_load_watts']),
        'grid_available'        => $state['grid_available'],
        'is_peak_hour'          => $state['is_peak_hour'],
        'battery_soc_pct'       => round((float) $state['battery_soc_pct'], 1),
        'reserve_floor_pct'     => round((float) $state['reserve_floor_pct'], 1),
        'backup_hours_left'     => round((float) $state['backup_hours_left'], 2),
        'pkr_saved_per_hour'    => round((float) $state['pkr_saved_per_hour'], 2),
        'co2_saved_kg_per_hour' => round((float) $state['co2_saved_kg_per_hour'], 3),
        'shed_appliances'       => array_slice($state['shed_appliances'], 0, 8),
    ];

    $prompt = "You are VoltGrid Assistant, a concise industrial solar micro-grid control room operator in Pakistan.\n"
        . "Reply in 2 short, crisp, spoken-friendly plain-text sentences (no markdown bullets, no emojis).\n"
        . "Use ONLY the exact live telemetry and reference answer below; never invent numbers.\n\n"
        . "Live Telemetry JSON: " . (json_encode($summaryContext, JSON_UNESCAPED_SLASHES) ?: '{}') . "\n"
        . "Verified Rule-Engine Answer: " . $deterministicReply . "\n"
        . "User Message: " . $message;

    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
    $body = json_encode([
        'contents' => [[
            'parts' => [['text' => $prompt]],
        ]],
        'generationConfig' => [
            'temperature'     => 0.2,
            'maxOutputTokens' => 140,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($body === false) {
        return null;
    }

    $ch = curl_init($endpoint);
    if ($ch === false) {
        return null;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($response) || $httpCode !== 200) {
        return null;
    }

    $decoded = json_decode($response, true);
    $text    = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;

    if (!is_string($text)) {
        return null;
    }

    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    return $clean !== '' ? $clean : null;
}

$state   = normalize_grid_state($gridState);
$result  = run_deterministic_advisor($message, $state);
$llmText = try_optional_llm_enrichment($message, $state, $result['reply']);

$actions = $result['action'] !== null ? [$result['action']] : [];

json_response([
    'ok'           => true,
    'advisor_mode' => $llmText !== null ? 'LLM_ENHANCED' : 'RULE_ENGINE',
    'intent'       => $result['intent'],
    'reply'        => $llmText ?? $result['reply'],
    'tips'         => $result['tips'],
    'action'       => $result['action'],
    'actions'      => $actions,
], 200);
