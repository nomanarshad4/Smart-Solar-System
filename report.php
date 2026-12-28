<?php
/**
 * =============================================================================
 * VoltGrid — Printable Efficiency & CO2 Audit Report
 * File: /report.php
 * =============================================================================
 * Clean Light-Mode consumer & academic audit report with crisp `@media print`
 * A4 formatting and plain-English labels.
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/api/security.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

$initialPresetId = isset($_GET['preset_id']) ? clamp_int($_GET['preset_id'], 0, 1000000, 0) : 0;
$auditDocId      = 'VG-REPORT-' . date('Ymd-His');
$generatedAt     = date('Y-m-d H:i:s');
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VoltGrid — Solar Efficiency &amp; CO2 Audit Report</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;500;600;700;800;900&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=kpr4">
</head>
<body>

<main class="app-main" style="padding:1.5rem 1.5rem 3rem;">
    <div class="page-container">
        <!-- Header & Print Actions -->
        <header class="page-header" style="padding-bottom:1rem;border-bottom:2px solid var(--border-strong);">
            <div>
                <div style="display:flex;align-items:center;gap:0.6rem;margin-bottom:0.35rem;">
                    <span class="vg-solar-logo" style="width:34px;height:34px;" aria-hidden="true">
                        <svg width="34" height="34" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <g stroke="#C4F52C" stroke-width="1.75" stroke-linecap="round">
                                <line x1="20" y1="5.2" x2="20" y2="8.2"/>
                                <line x1="11.2" y1="8.8" x2="13.3" y2="10.9"/>
                                <line x1="28.8" y1="8.8" x2="26.7" y2="10.9"/>
                            </g>
                            <path d="M13 18.8C13 14.934 16.134 11.8 20 11.8C23.866 11.8 27 14.934 27 18.8" fill="#C4F52C" fill-opacity="0.22" stroke="#C4F52C" stroke-width="1.75" stroke-linecap="round"/>
                            <path d="M10.5 21.5H29.5L32.8 31.2C33.05 31.95 32.49 32.7 31.7 32.7H8.3C7.51 32.7 6.95 31.95 7.2 31.2L10.5 21.5Z" fill="#C4F52C" fill-opacity="0.16" stroke="#C4F52C" stroke-width="1.65" stroke-linejoin="round"/>
                            <line x1="8.9" y1="27.1" x2="31.1" y2="27.1" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                            <line x1="16.3" y1="21.5" x2="14.7" y2="32.7" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                            <line x1="23.7" y1="21.5" x2="25.3" y2="32.7" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                            <path d="M21.2 14.2L16.8 20.6H20.1L18.9 25.8L23.4 19.2H20.2L21.2 14.2Z" fill="#FFFFFF" stroke="#0D160F" stroke-width="0.65" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <span class="pill pill-solar num"><?php echo htmlspecialchars($auditDocId, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <h1 class="page-title">VoltGrid Energy Efficiency &amp; CO2 Audit Report</h1>
                <p class="page-subtitle">Generated on <?php echo htmlspecialchars($generatedAt, ENT_QUOTES, 'UTF-8'); ?> &middot; Solar Savings, Outage Backup &amp; Tariff Protection Summary</p>
            </div>

            <div class="page-header-actions no-print">
                <select id="reportPresetFilter" class="form-select form-select-sm" style="width:auto;" data-initial="<?php echo (int) $initialPresetId; ?>">
                    <option value="0">All Locations</option>
                </select>
                <select id="reportEventScope" class="form-select form-select-sm" style="width:auto;">
                    <option value="0">Outages &amp; Auto-Pauses Only</option>
                    <option value="1" selected>All Logged Snapshots</option>
                </select>
                <button type="button" id="btnPrintReport" class="btn btn-primary">Print / Save PDF</button>
                <a href="analytics.php" class="btn btn-soft">&larr; Back to Analytics</a>
            </div>
        </header>

        <!-- Summary Totals -->
        <section class="summary-grid-4">
            <article class="stat-card">
                <span class="stat-label">Total Savings Recorded</span>
                <div class="stat-value"><span class="stat-unit" style="margin-left:0;margin-right:0.2rem;">PKR</span><span id="repTotalPkr">0.00</span></div>
                <span class="stat-meta">Compared to 100% Grid Power</span>
            </article>
            <article class="stat-card">
                <span class="stat-label">Outages Survived</span>
                <div class="stat-value"><span id="repOutagesSurvived">0</span></div>
                <span id="repTotalOutages" class="stat-meta">of 0 utility outages</span>
            </article>
            <article class="stat-card">
                <span class="stat-label">CO2 Emissions Avoided</span>
                <div class="stat-value"><span id="repCo2Avoided">0.000</span><span class="stat-unit">kg</span></div>
                <span class="stat-meta">0.48 kg CO2/kWh Pakistan grid</span>
            </article>
            <article class="stat-card">
                <span class="stat-label">Optimizer Breakdown</span>
                <div class="stat-value" style="font-size:1.15rem;margin-top:0.25rem;" id="repEngineBreakdown">C++: 0 · PHP: 0</div>
                <span id="repTotalLogs" class="stat-meta">0 audited records</span>
            </article>
        </section>

        <!-- Site Hardware & Tariff Reference -->
        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Solar System &amp; Local PKR Tariff Reference</h2>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Location</th>
                            <th class="col-num">Solar Panels</th>
                            <th class="col-num">Home Battery</th>
                            <th class="col-num">Battery Reserve</th>
                            <th>Utility Tariff Plan</th>
                            <th class="col-num">Peak (PKR/kWh)</th>
                            <th class="col-num">Off-Peak (PKR/kWh)</th>
                        </tr>
                    </thead>
                    <tbody id="reportPresetsBody">
                        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:1.2rem;">Loading site profiles...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Chronological Event Audit Table -->
        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Recorded Outage &amp; Auto-Pause Telemetry History</h2>
                <span id="repRowCountLabel" class="pill num">0 rows</span>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date &amp; Time</th>
                            <th>Location</th>
                            <th>Event</th>
                            <th class="col-num">Solar (W)</th>
                            <th class="col-num">Served (W)</th>
                            <th class="col-num">Paused (W)</th>
                            <th class="col-num">Battery</th>
                            <th class="col-num">Saved (PKR)</th>
                            <th class="col-num">CO2 (kg)</th>
                            <th>Paused Appliances</th>
                        </tr>
                    </thead>
                    <tbody id="reportLogsBody">
                        <tr><td colspan="10" style="text-align:center;color:var(--text-muted);padding:1.2rem;">Loading telemetry records...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Print Sign-off Footer -->
        <footer class="print-signoff">
            <div>
                <div>Prepared By</div>
                <div class="signoff-line">Student / System Owner</div>
            </div>
            <div>
                <div>Reviewed By</div>
                <div class="signoff-line">Instructor / Evaluator</div>
            </div>
            <div>
                <div>Verification</div>
                <div class="signoff-line">VoltGrid C++17 &amp; MySQL Audit</div>
            </div>
        </footer>
    </div>
</main>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"
        integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo="
        crossorigin="anonymous"></script>
<script>
(function ($) {
    'use strict';

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    const Report = {
        presets: [],

        init() {
            $('#btnPrintReport').on('click', () => window.print());
            $('#reportPresetFilter, #reportEventScope').on('change', () => this.refreshLogs());

            const initialId = parseInt($('#reportPresetFilter').data('initial'), 10) || 0;
            $.getJSON('api/presets.php')
                .done((res) => {
                    if (res && res.ok && Array.isArray(res.presets)) {
                        this.presets = res.presets;
                        res.presets.forEach((p) => $('<option>', { value: p.id, text: p.name }).appendTo('#reportPresetFilter'));
                        if (initialId > 0) $('#reportPresetFilter').val(String(initialId));
                        this.renderPresets(initialId);
                    }
                })
                .always(() => this.refreshLogs());
        },

        renderPresets(filterId) {
            const list = filterId > 0 ? this.presets.filter((p) => p.id === filterId) : this.presets;
            const $tb = $('#reportPresetsBody').empty();
            if (!list.length) {
                $tb.html('<tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:1rem;">No site data available.</td></tr>');
                return;
            }
            list.forEach((p) => {
                const ts = p.tariff_summary || {};
                $tb.append(`
                    <tr>
                        <td><strong>${esc(p.name)}</strong></td>
                        <td class="col-num">${Number(p.solar_capacity_kw || 0).toFixed(2)} kW</td>
                        <td class="col-num">${Number(p.battery_kwh || 0).toFixed(2)} kWh</td>
                        <td class="col-num">${Number(p.reserve_floor_pct || 20)}%</td>
                        <td>${esc(ts.provider_name || 'DISCO TOU')}</td>
                        <td class="col-num">${Number(ts.peak_rate_pkr || 0).toFixed(2)}</td>
                        <td class="col-num">${Number(ts.offpeak_rate_pkr || 0).toFixed(2)}</td>
                    </tr>
                `);
            });
        },

        refreshLogs() {
            const presetId = parseInt($('#reportPresetFilter').val(), 10) || 0;
            const includeNormal = parseInt($('#reportEventScope').val(), 10) || 0;
            if (this.presets.length) this.renderPresets(presetId);

            const params = { limit: 100, include_normal: includeNormal };
            if (presetId > 0) params.preset_id = presetId;

            $.getJSON('api/logs.php', params)
                .done((res) => {
                    if (!res || !res.ok) return;
                    const agg = res.aggregates || {};
                    const logs = res.logs || [];

                    $('#repTotalPkr').text(Number(agg.total_pkr_saved || 0).toFixed(2));
                    $('#repOutagesSurvived').text(Number(agg.outages_survived || 0).toLocaleString());
                    $('#repTotalOutages').text('of ' + Number(agg.total_outage_events || 0) + ' utility outages');
                    $('#repCo2Avoided').text(Number(agg.co2_avoided_kg || 0).toFixed(3));
                    $('#repEngineBreakdown').text(`C++: ${Number(agg.cpp_runs || 0)} · PHP: ${Number(agg.php_fallback_runs || 0)}`);
                    $('#repTotalLogs').text(Number(agg.total_logs || 0) + ' audited records');
                    $('#repRowCountLabel').text(logs.length + ' rows');

                    const $tb = $('#reportLogsBody').empty();
                    if (!logs.length) {
                        $tb.html('<tr><td colspan="10" style="text-align:center;color:var(--text-muted);padding:1.2rem;">No telemetry events recorded yet.</td></tr>');
                        return;
                    }

                    logs.forEach((r) => {
                        const paused = Array.isArray(r.shed_appliances) && r.shed_appliances.length
                            ? esc(r.shed_appliances.join(', '))
                            : 'None';
                        $tb.append(`
                            <tr>
                                <td class="mono" style="font-size:0.78rem;white-space:nowrap;">${esc(r.created_at)}</td>
                                <td>${esc(r.preset_name)}</td>
                                <td>${esc(r.event_label)}</td>
                                <td class="col-num">${Number(r.solar_generation_w).toLocaleString()}</td>
                                <td class="col-num">${Number(r.served_load_w).toLocaleString()}</td>
                                <td class="col-num">${Number(r.shed_load_w).toLocaleString()}</td>
                                <td class="col-num">${Number(r.battery_soc_before).toFixed(0)}&rarr;${Number(r.battery_soc_after).toFixed(0)}%</td>
                                <td class="col-num">${Number(r.hourly_savings_pkr).toFixed(2)}</td>
                                <td class="col-num">${Number(r.co2_avoided_kg).toFixed(3)}</td>
                                <td>${paused}</td>
                            </tr>
                        `);
                    });
                });
        }
    };

    $(function () { Report.init(); });
})(jQuery);
</script>
</body>
</html>
