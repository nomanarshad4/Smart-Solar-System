<?php
/**
 * =============================================================================
 * VoltGrid — Outage & Weather Simulator (Dedicated Interactive Demo Lab)
 * File: /simulator.php
 * =============================================================================
 * Keeps daily Home Overview calm while giving students, teachers, and users a
 * dedicated interactive lab to test Cloud Cover, Battery Charge, Grid Outages,
 * Peak Tariff Protection, Site Presets, and C++17 Engine execution latency.
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

render_page_start(
    'Outage & Weather Simulator',
    'simulator',
    'Test cloudy skies, battery limits, grid outages, and Pakistani Peak Hours in real time.'
);
?>

<!-- TOP LAB BAR: PRESET SWITCHER + LIVE C++ ENGINE LATENCY BADGE -->
<section class="card">
    <div class="card-body" style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
            <label for="simPresetSelect" style="font-size:0.86rem;font-weight:600;">Demo Site Preset:</label>
            <select id="simPresetSelect" class="form-select" style="width:auto;min-width:230px;">
                <option value="1">Residential Solar Home</option>
                <option value="2">University Computer Lab</option>
                <option value="3">Small Medical Clinic</option>
            </select>
        </div>

        <div style="display:flex;align-items:center;gap:0.6rem;flex-wrap:wrap;">
            <span id="simEngineBadge" class="pill pill-solar num">Syncing engine...</span>
            <button type="button" class="btn btn-soft btn-sm js-scenario-btn" data-scenario="midday">Sunny Midday</button>
            <button type="button" class="btn btn-soft btn-sm js-scenario-btn" data-scenario="peak">Peak Hours</button>
            <button type="button" class="btn btn-soft btn-sm js-scenario-btn" data-scenario="outage">Grid Outage</button>
            <button type="button" class="btn btn-danger btn-sm js-scenario-btn" data-scenario="lowbatt">Low Battery</button>
        </div>
    </div>
</section>

<!-- LIVE STATUS BANNER -->
<section id="plainStatusBanner" class="status-banner" aria-live="polite">
    <div class="status-banner-left">
        <span class="status-dot-ring" aria-hidden="true"></span>
        <div>
            <div id="plainStatusHeadline" class="status-banner-title">Simulator ready — adjust sliders or switches below.</div>
            <div id="plainStatusDetail" class="status-banner-sub">Every outage or auto-pause event is automatically saved to Bills &amp; Analytics.</div>
        </div>
    </div>
    <a href="analytics.php" class="btn btn-soft btn-sm">View Event Log &rarr;</a>
</section>

<!-- SIMULATOR CONTROLS + LIVE POWER FLOW -->
<div class="two-col-grid">
    <!-- Left: Clean Power Flow Visual -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Live Power Flow Simulation</h2>
                <p class="card-subtitle">Watch power switch seamlessly between Solar Panels, Home Battery, and Grid Power.</p>
            </div>
        </div>
        <div class="flow-canvas-wrap">
            <canvas id="microgridCanvas" width="840" height="340" aria-label="Interactive power flow simulation diagram"></canvas>
        </div>
    </section>

    <!-- Right: Weather, Battery & Grid Controls -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Weather &amp; Grid Controls</h2>
                <p class="card-subtitle">Drag sliders or toggle switches to stress-test your micro-grid.</p>
            </div>
        </div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:0.95rem;">
            <!-- Cloud Cover Slider -->
            <div class="slider-card">
                <div class="slider-head">
                    <label for="cloudSlider">Cloud Cover</label>
                    <span id="cloudValBadge" class="slider-badge">15%</span>
                </div>
                <input type="range" id="cloudSlider" class="range-input" min="0" max="100" step="1" value="15">
                <div class="slider-foot">
                    <span>0% Clear Sun</span>
                    <span id="cloudSolarHint" class="num">Est. Solar: 4,250 W</span>
                    <span>100% Night / Clouds</span>
                </div>
            </div>

            <!-- Home Battery Charge Slider -->
            <div class="slider-card">
                <div class="slider-head">
                    <label for="socSlider">Home Battery Charge</label>
                    <span id="socValBadge" class="slider-badge">78%</span>
                </div>
                <input type="range" id="socSlider" class="range-input range-amber" min="0" max="100" step="1" value="78">
                <div class="slider-foot">
                    <span id="socReserveHint">Protected reserve floor: 20%</span>
                    <span id="socUsableHint" class="num">Usable backup: 2.97 kWh</span>
                </div>
            </div>

            <!-- Grid Outage & Peak Tariff Switches -->
            <div class="switch-card-pair">
                <div id="simGridCard" class="switch-card">
                    <div class="switch-card-top">
                        <strong id="simGridLabel" style="font-size:0.88rem;">Grid Online</strong>
                        <label class="toggle-switch toggle-blue" aria-label="Toggle Grid Power Online or Outage">
                            <input type="checkbox" id="gridToggle" checked>
                            <span class="toggle-track"></span>
                        </label>
                    </div>
                    <span id="simGridDesc" style="font-size:0.78rem;color:var(--text-secondary);">Connected to local utility power</span>
                </div>

                <div id="simPeakCard" class="switch-card">
                    <div class="switch-card-top">
                        <strong id="simPeakLabel" style="font-size:0.88rem;">Off-Peak Hours</strong>
                        <label class="toggle-switch toggle-amber" aria-label="Toggle Peak Tariff Hours">
                            <input type="checkbox" id="peakToggle">
                            <span class="toggle-track"></span>
                        </label>
                    </div>
                    <span id="simPeakDesc" style="font-size:0.78rem;color:var(--text-secondary);">Standard off-peak rate active</span>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- LIVE APPLIANCE RESPONSE BY FRIENDLY PRIORITY TIER -->
<div class="summary-grid-3">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Must Stay On</h2>
                <p class="card-subtitle">Protected first during outages</p>
            </div>
            <span class="pill pill-solar">Tier 1</span>
        </div>
        <div id="simTier1List" class="appliance-stack"></div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Important</h2>
                <p class="card-subtitle">Kept on after Must Stay On loads</p>
            </div>
            <span class="pill pill-grid">Tier 2</span>
        </div>
        <div id="simTier2List" class="appliance-stack"></div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Can Pause</h2>
                <p class="card-subtitle">Auto-paused during Peak or Outage</p>
            </div>
            <span class="pill pill-battery">Tier 3</span>
        </div>
        <div id="simTier3List" class="appliance-stack"></div>
    </section>
</div>

<?php
render_page_end();

