<?php
/**
 * =============================================================================
 * VoltGrid — Bills, Analytics & Event Audit Log
 * File: /analytics.php
 * =============================================================================
 * Features:
 *   - 24-Hour Solar Generation vs. Home Usage chart (HiDPI HTML5 Canvas)
 *   - Monthly Electricity Bill Estimator (Before VoltGrid vs. After VoltGrid PKR)
 *   - Searchable Outage & Auto-Pause Event Log + Printable Report link
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

render_page_start(
    'Bills & Analytics',
    'analytics',
    'Compare your estimated monthly PKR electricity bill, inspect 24-hour solar coverage, and review outage events.'
);
?>

<!-- CUMULATIVE KPI CARDS -->
<section class="summary-grid-4" aria-label="Analytics Summary">
    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Logged Savings</span>
            <span class="pill pill-solar">PKR</span>
        </div>
        <div class="stat-value"><span class="stat-unit" style="margin-left:0;margin-right:0.2rem;">PKR</span><span id="anTotalPkr">0</span></div>
        <div class="stat-meta">Recorded in telemetry history</div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Outages Survived</span>
            <span class="pill pill-grid">Backup</span>
        </div>
        <div class="stat-value"><span id="anOutages">0</span></div>
        <div class="stat-meta">Essential devices kept running</div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">CO2 Avoided</span>
            <span class="pill pill-solar">Clean</span>
        </div>
        <div class="stat-value"><span id="anCo2">0.0</span><span class="stat-unit">kg</span></div>
        <div class="stat-meta">0.48 kg CO2 / kWh Pakistan grid</div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Est. Monthly Savings</span>
            <span class="pill pill-battery">30 Days</span>
        </div>
        <div class="stat-value"><span class="stat-unit" style="margin-left:0;margin-right:0.2rem;">PKR</span><span id="anMonthlySave">0</span></div>
        <div id="anMonthlyPct" class="stat-meta">0% lower electricity bill</div>
    </article>
</section>

<!-- 24-HOUR CHART + MONTHLY BILL ESTIMATOR -->
<div class="two-col-grid">
    <!-- Left: 24-Hour Solar vs Home Usage Chart -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">24-Hour Solar vs. Home Usage</h2>
                <p class="card-subtitle">Typical daily curve for your active site, with Pakistani Peak Hours (6 PM – 10 PM) shaded.</p>
            </div>
            <div style="display:flex;gap:0.45rem;flex-wrap:wrap;">
                <span class="pill pill-solar">Solar Panels</span>
                <span class="pill pill-usage">Home Usage</span>
                <span class="pill pill-battery">Peak 6–10 PM</span>
            </div>
        </div>
        <div class="card-body" style="display:flex;align-items:center;">
            <canvas id="usageChartCanvas" width="760" height="290" aria-label="24-hour Solar Panels versus Home Usage chart"></canvas>
        </div>
    </section>

    <!-- Right: Monthly Electricity Bill Estimator -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Monthly Bill Estimator</h2>
                <p class="card-subtitle">Estimated 30-day DISCO bill based on your appliances and local PKR rates.</p>
            </div>
        </div>
        <div class="card-body" style="display:flex;flex-direction:column;justify-content:space-between;gap:1rem;">
            <div>
                <div class="bill-compare-row">
                    <div class="bill-compare-head">
                        <span>Before VoltGrid (100% Grid Power)</span>
                        <span class="num" id="billBeforePkr">PKR 0</span>
                    </div>
                    <div class="bill-bar-track">
                        <div id="billBeforeBar" class="bill-bar-fill bar-before" style="width:100%;"></div>
                    </div>
                </div>

                <div class="bill-compare-row">
                    <div class="bill-compare-head">
                        <span style="color:var(--solar);">After VoltGrid (Solar + Smart Rules)</span>
                        <span class="num" style="color:var(--solar);" id="billAfterPkr">PKR 0</span>
                    </div>
                    <div class="bill-bar-track">
                        <div id="billAfterBar" class="bill-bar-fill bar-after" style="width:35%;"></div>
                    </div>
                </div>

                <div style="padding:0.9rem 1rem;border-radius:10px;background-color:var(--solar-soft);border:1px solid var(--solar-border);margin-top:1rem;">
                    <div style="font-size:0.8rem;color:var(--text-secondary);">Projected Annual Savings</div>
                    <div class="num" style="font-size:1.35rem;font-weight:700;color:var(--solar);margin-top:0.15rem;" id="billAnnualSave">PKR 0 / year</div>
                    <div id="billTariffNote" style="font-size:0.78rem;color:var(--text-secondary);margin-top:0.25rem;">Based on Peak / Off-Peak TOU tariff.</div>
                </div>
            </div>

            <div style="display:flex;gap:0.6rem;flex-wrap:wrap;">
                <a id="openAuditReportLink" href="report.php" class="btn btn-primary" style="flex:1;">Open Printable Audit Report</a>
                <a href="settings.php" class="btn btn-soft">Edit Tariff Rates</a>
            </div>
        </div>
    </section>
</div>

<!-- SEARCHABLE OUTAGE & AUTO-PAUSE EVENT LOG -->
<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Outage &amp; Auto-Pause Event Log</h2>
            <p class="card-subtitle">Search recorded outages, peak-hour pauses, and saved system snapshots.</p>
        </div>
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <button type="button" id="anRefreshBtn" class="btn btn-soft btn-sm">Refresh</button>
            <button type="button" id="anClearLogsBtn" class="btn btn-danger btn-sm">Clear Event Log</button>
        </div>
    </div>

    <div class="filter-bar">
        <input type="search" id="logSearchInput" class="form-input" placeholder="Search by site, paused appliance, or tariff...">
        <select id="logScopeSelect" class="form-select" style="max-width:240px;">
            <option value="0" selected>Outages &amp; Auto-Pauses Only</option>
            <option value="1">Show All Telemetry Snapshots</option>
        </select>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Location</th>
                    <th>Event</th>
                    <th class="col-num">Solar</th>
                    <th class="col-num">Served / Paused</th>
                    <th class="col-num">Battery</th>
                    <th class="col-num">Saved (PKR/hr)</th>
                    <th>Paused Appliances</th>
                </tr>
            </thead>
            <tbody id="analyticsLogBody">
                <tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:1.5rem;">Loading event history...</td></tr>
            </tbody>
        </table>
    </div>
</section>

<?php
render_page_end();
?>
<script>
(function ($) {
    'use strict';

    const AnalyticsPage = {
        activePreset: null,
        searchTimer: null,

        init() {
            $('#logSearchInput').on('input', () => {
                if (this.searchTimer) window.clearTimeout(this.searchTimer);
                this.searchTimer = window.setTimeout(() => this.loadLogs(), 180);
            });

            $('#logScopeSelect').on('change', () => this.loadLogs());
            $('#anRefreshBtn').on('click', () => this.loadLogs());

            $('#anClearLogsBtn').on('click', () => {
                window.VoltGridApp.postJson('api/logs.php', { action: 'clear' })
                    .done((res) => {
                        window.VoltGridApp.showNotice('Cleared', res.message || 'Event log cleared.', 'success');
                        this.loadLogs();
                    });
            });

            $(document).on('voltgrid:presetready', (e, preset) => {
                this.activePreset = preset;
                $('#openAuditReportLink').attr('href', 'report.php?preset_id=' + encodeURIComponent(preset.id));
                this.computeBillEstimate(preset);
                this.draw24HourChart(preset);
                this.loadLogs();
            });

            $(document).on('voltgrid:themechange', () => {
                if (this.activePreset) this.draw24HourChart(this.activePreset);
            });

            window.addEventListener('resize', () => {
                if (this.activePreset) this.draw24HourChart(this.activePreset);
            });
        },

        /**
         * Generates realistic 24-hour solar bell curve & household demand curve.
         */
        buildHourlySeries(preset) {
            const pvKw = Number(preset.solar_capacity_kw || ((preset.solar_capacity_w || 5000) / 1000));
            const apps = preset.appliances || [];
            const baseKw = apps.reduce((sum, a) => sum + (a.default_on ? Number(a.watts || a.wattage_w || 0) : 0), 0) / 1000;
            const refUsageKw = Math.max(0.6, baseKw);

            // Normalized Pakistani hourly demand profile (00:00..23:00)
            const demandShape = [
                0.42, 0.38, 0.36, 0.35, 0.38, 0.48,
                0.62, 0.72, 0.78, 0.82, 0.85, 0.90,
                0.96, 1.00, 1.04, 1.00, 0.95, 0.92,
                1.08, 1.15, 1.12, 0.98, 0.74, 0.55
            ];

            const solar = [];
            const usage = [];
            for (let h = 0; h < 24; h++) {
                // Solar bell curve 6 AM to 6 PM peaking at 1 PM (h=13)
                let sKw = 0;
                if (h >= 6 && h <= 18) {
                    const rad = ((h - 6) / 12) * Math.PI;
                    sKw = pvKw * 0.86 * Math.sin(rad);
                }
                solar.push(Math.max(0, sKw));
                usage.push(refUsageKw * demandShape[h]);
            }
            return { solar, usage };
        },

        computeBillEstimate(preset) {
            const { solar, usage } = this.buildHourlySeries(preset);
            const ts = preset.tariff_summary || {};
            const peakRate = Number(ts.peak_rate_pkr || 55.5);
            const offpeakRate = Number(ts.offpeak_rate_pkr || 43.2);
            const exportRate = Number(ts.export_credit_pkr || 22.0);
            const battKwh = Number(preset.battery_kwh || 5.12);
            const usableBatt = battKwh * (1 - (Number(preset.reserve_floor_pct || 20) / 100));

            let dailyBefore = 0;
            let dailyAfter = 0;
            let storedSolar = 0;

            for (let h = 0; h < 24; h++) {
                const isPeak = (h >= 18 && h < 22);
                const rate = isPeak ? peakRate : offpeakRate;
                const u = usage[h];
                const s = solar[h];

                dailyBefore += u * rate;

                // With VoltGrid: Solar -> Battery -> Peak protection (30% deferrable shift during peak) -> Grid
                const effectiveDemand = isPeak ? (u * 0.72) : u;
                if (s >= effectiveDemand) {
                    const surplus = s - effectiveDemand;
                    const toBatt = Math.min(surplus, Math.max(0, usableBatt - storedSolar));
                    storedSolar += toBatt;
                    const exported = Math.max(0, surplus - toBatt);
                    dailyAfter -= exported * exportRate;
                } else {
                    let deficit = effectiveDemand - s;
                    const fromBatt = Math.min(deficit, storedSolar);
                    storedSolar -= fromBatt;
                    deficit -= fromBatt;
                    dailyAfter += deficit * rate;
                }
            }

            const monthlyBefore = Math.max(0, dailyBefore * 30);
            const monthlyAfter = Math.max(0, dailyAfter * 30);
            const monthlySave = Math.max(0, monthlyBefore - monthlyAfter);
            const pctSaved = monthlyBefore > 0 ? Math.round((monthlySave / monthlyBefore) * 100) : 0;

            $('#billBeforePkr').text('PKR ' + Math.round(monthlyBefore).toLocaleString());
            $('#billAfterPkr').text('PKR ' + Math.round(monthlyAfter).toLocaleString());
            $('#billAfterBar').css('width', Math.max(4, Math.min(100, Math.round((monthlyAfter / Math.max(1, monthlyBefore)) * 100))) + '%');
            $('#billAnnualSave').text('PKR ' + Math.round(monthlySave * 12).toLocaleString() + ' / year');
            $('#billTariffNote').text(`Using Peak PKR ${peakRate.toFixed(2)}/kWh, Off-Peak PKR ${offpeakRate.toFixed(2)}/kWh, Export PKR ${exportRate.toFixed(2)}/kWh.`);

            $('#anMonthlySave').text(Math.round(monthlySave).toLocaleString());
            $('#anMonthlyPct').text(pctSaved + '% lower monthly bill');
        },

        draw24HourChart(preset) {
            const canvas = document.getElementById('usageChartCanvas');
            if (!canvas || !canvas.getContext) return;
            const ctx = canvas.getContext('2d');
            const rect = canvas.getBoundingClientRect();
            const W = Math.max(300, Math.floor(rect.width || 720));
            const H = Math.max(240, Math.floor(rect.height || 290));
            const dpr = Math.min(window.devicePixelRatio || 1, 2.5);
            canvas.width = Math.round(W * dpr);
            canvas.height = Math.round(H * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            const dark = document.documentElement.getAttribute('data-theme') === 'dark';
            const C = dark
                ? { bg: '#0A1612', grid: 'rgba(253,253,248,0.10)', text: '#94A39C', solar: '#60FD60', solarFill: 'rgba(96,253,96,0.16)', usage: '#38BDF8', usageFill: 'rgba(56,189,248,0.14)', peak: 'rgba(236,177,89,0.14)' }
                : { bg: '#FFFFFF', grid: 'rgba(5,11,9,0.10)', text: '#5F6F68', solar: '#0D7A3E', solarFill: 'rgba(13,122,62,0.14)', usage: '#0284C7', usageFill: 'rgba(2,132,199,0.12)', peak: 'rgba(184,121,24,0.12)' };

            const { solar, usage } = this.buildHourlySeries(preset);
            const maxY = Math.max(2, Math.ceil(Math.max(...solar, ...usage) * 1.15));

            const padL = 46, padR = 16, padT = 18, padB = 34;
            const plotW = W - padL - padR;
            const plotH = H - padT - padB;

            const xAt = (h) => padL + (h / 23) * plotW;
            const yAt = (v) => padT + plotH - (v / maxY) * plotH;

            ctx.fillStyle = C.bg;
            ctx.fillRect(0, 0, W, H);

            // Shaded Peak Window (18:00 - 22:00)
            const px1 = xAt(18);
            const px2 = xAt(22);
            ctx.fillStyle = C.peak;
            ctx.fillRect(px1, padT, px2 - px1, plotH);

            // Horizontal gridlines & Y labels
            ctx.font = '500 11px "Inter", sans-serif';
            ctx.fillStyle = C.text;
            ctx.strokeStyle = C.grid;
            ctx.lineWidth = 1;
            const steps = 4;
            for (let i = 0; i <= steps; i++) {
                const val = (maxY / steps) * i;
                const y = Math.round(yAt(val)) + 0.5;
                ctx.beginPath();
                ctx.moveTo(padL, y);
                ctx.lineTo(W - padR, y);
                ctx.stroke();

                ctx.textAlign = 'right';
                ctx.textBaseline = 'middle';
                ctx.fillText(val.toFixed(1) + 'k', padL - 8, y);
            }

            // X-axis hour labels
            [0, 3, 6, 9, 12, 15, 18, 21, 23].forEach((h) => {
                const lbl = h === 0 ? '12 AM' : (h === 12 ? '12 PM' : (h > 12 ? (h - 12) + ' PM' : h + ' AM'));
                ctx.textAlign = 'center';
                ctx.textBaseline = 'top';
                ctx.fillText(lbl, xAt(h), padT + plotH + 10);
            });

            const drawArea = (series, stroke, fill) => {
                ctx.beginPath();
                ctx.moveTo(xAt(0), yAt(series[0]));
                for (let h = 1; h < 24; h++) ctx.lineTo(xAt(h), yAt(series[h]));
                ctx.lineTo(xAt(23), padT + plotH);
                ctx.lineTo(xAt(0), padT + plotH);
                ctx.closePath();
                ctx.fillStyle = fill;
                ctx.fill();

                ctx.beginPath();
                ctx.moveTo(xAt(0), yAt(series[0]));
                for (let h = 1; h < 24; h++) ctx.lineTo(xAt(h), yAt(series[h]));
                ctx.strokeStyle = stroke;
                ctx.lineWidth = 2.4;
                ctx.stroke();
            };

            drawArea(solar, C.solar, C.solarFill);
            drawArea(usage, C.usage, C.usageFill);
        },

        loadLogs() {
            const esc = window.VoltGridApp.escapeHtml;
            const params = {
                limit: 50,
                include_normal: $('#logScopeSelect').val() || '0',
                search: String($('#logSearchInput').val() || '').trim()
            };

            $.getJSON('api/logs.php', params)
                .done((res) => {
                    if (!res || !res.ok) return;
                    const agg = res.aggregates || {};
                    $('#anTotalPkr').text(Math.round(Number(agg.total_pkr_saved || 0)).toLocaleString());
                    $('#anOutages').text(Number(agg.outages_survived || 0).toLocaleString());
                    $('#anCo2').text(Number(agg.co2_avoided_kg || 0).toFixed(1));

                    const logs = res.logs || [];
                    const $tb = $('#analyticsLogBody').empty();
                    if (!logs.length) {
                        $tb.html('<tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:1.5rem;">No matching events found. Try testing an outage in the Outage Simulator.</td></tr>');
                        return;
                    }

                    logs.forEach((r) => {
                        let cls = 'pill-grid';
                        if (r.event_type === 'GRID_OUTAGE_SHED') cls = 'pill-danger';
                        else if (r.event_type === 'GRID_OUTAGE_SURVIVED') cls = 'pill-solar';
                        else if (r.event_type === 'PEAK_TARIFF_SHED') cls = 'pill-battery';

                        const paused = Array.isArray(r.shed_appliances) && r.shed_appliances.length
                            ? esc(r.shed_appliances.join(', '))
                            : '<span style="color:var(--text-muted);">None</span>';

                        $tb.append(`
                            <tr>
                                <td class="mono" style="font-size:0.78rem;white-space:nowrap;">${esc(r.created_at)}</td>
                                <td>${esc(r.preset_name)}</td>
                                <td><span class="pill ${cls}">${esc(r.event_label)}</span></td>
                                <td class="col-num">${Number(r.solar_generation_w).toLocaleString()} W</td>
                                <td class="col-num">${Number(r.served_load_w).toLocaleString()} / ${Number(r.shed_load_w).toLocaleString()} W</td>
                                <td class="col-num">${Number(r.battery_soc_before).toFixed(0)}%</td>
                                <td class="col-num" style="color:var(--solar);">${Number(r.hourly_savings_pkr).toFixed(2)}</td>
                                <td style="max-width:260px;">${paused}</td>
                            </tr>
                        `);
                    });
                })
                .fail(() => {
                    $('#analyticsLogBody').html('<tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:1.5rem;">Event log is currently unavailable.</td></tr>');
                });
        }
    };

    $(function () { AnalyticsPage.init(); });
})(jQuery);
</script>

