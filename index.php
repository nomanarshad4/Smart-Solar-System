<?php
/**
 * =============================================================================
 * VoltGrid — Home Overview Dashboard
 * File: /index.php
 * =============================================================================
 * Clean, calm daily home-energy overview inspired by Tesla Energy / Apple Home.
 * Features:
 *   - Plain-English live energy status banner
 *   - Crisp responsive Power Flow visual (Solar Panels, Home Battery, Grid, Home)
 *   - 4 uncluttered summary cards (Solar, Usage, Battery Backup, Today's Savings)
 *   - Quick-toggle list of top active appliances with full readable names
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

render_page_start(
    'Home Overview',
    'home',
    'Live solar power, battery backup, and daily savings.'
);
?>

<!-- 1. PLAIN-ENGLISH LIVE STATUS BANNER -->
<section id="plainStatusBanner" class="status-banner" aria-live="polite">
    <div class="status-banner-left">
        <span class="status-dot-ring" aria-hidden="true"></span>
        <div>
            <div id="plainStatusHeadline" class="status-banner-title">Checking your home energy balance...</div>
            <div id="plainStatusDetail" class="status-banner-sub">Connecting to your solar inverter and battery telemetry.</div>
        </div>
    </div>
    <a href="simulator.php" class="btn btn-soft btn-sm">Open Outage Simulator &rarr;</a>
</section>

<!-- 2. FOUR UNCLUTTERED SUMMARY CARDS -->
<section class="summary-grid-4" aria-label="Home Energy Summary">
    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Solar Generation</span>
            <span class="pill pill-solar">Solar Panels</span>
        </div>
        <div class="stat-value">
            <span id="homeSolarKw">0.00</span><span class="stat-unit">kW</span>
        </div>
        <div id="homeSolarMeta" class="stat-meta">0 W generating now</div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Home Usage</span>
            <span class="pill pill-grid">Your Home</span>
        </div>
        <div class="stat-value">
            <span id="homeUsageKw">0.00</span><span class="stat-unit">kW</span>
        </div>
        <div id="homeUsageMeta" class="stat-meta">0 appliances running</div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Battery Backup Left</span>
            <span class="pill pill-battery">Home Battery</span>
        </div>
        <div class="stat-value">
            <span id="homeBackupHrs">0.0</span><span class="stat-unit">hrs</span>
        </div>
        <div id="homeBatteryMeta" class="stat-meta">75% charged</div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Today's Savings</span>
            <span class="pill pill-solar">PKR</span>
        </div>
        <div class="stat-value">
            <span class="stat-unit" style="margin-left:0;margin-right:0.25rem;">PKR</span><span id="homeTodaySavings">0</span>
        </div>
        <div id="homeHourlySavings" class="stat-meta">PKR 0/hr saved right now</div>
    </article>
</section>

<!-- 3. CLEAN RESPONSIVE POWER FLOW VISUAL -->
<section class="card" aria-labelledby="powerFlowHeading">
    <div class="card-header">
        <div>
            <h2 id="powerFlowHeading" class="card-title">Live Energy Flow</h2>
            <p class="card-subtitle">See where your electricity is coming from right now — Solar Panels, Home Battery, or Grid Power.</p>
        </div>
        <a href="analytics.php" class="btn btn-neon-pill btn-sm">View 24-Hour Chart &rarr;</a>
    </div>
    <div class="flow-canvas-wrap">
        <canvas id="microgridCanvas" width="900" height="340" aria-label="Live home energy flow between Solar Panels, Home Battery, Grid Power, and Your Home"></canvas>
    </div>
</section>

<!-- 4. QUICK-TOGGLE LIST OF TOP ACTIVE APPLIANCES -->
<section class="card" aria-labelledby="quickAppliancesHeading">
    <div class="card-header">
        <div>
            <h2 id="quickAppliancesHeading" class="card-title">Quick Appliance Controls</h2>
            <p class="card-subtitle">Toggle everyday devices on or off and watch your home energy balance update instantly.</p>
        </div>
        <a href="appliances.php" class="btn btn-soft btn-sm">Manage All Appliances &rarr;</a>
    </div>
    <div id="homeQuickAppliances" class="appliance-stack">
        <div class="card-body" style="color:var(--text-muted);font-size:0.88rem;">Loading your appliances...</div>
    </div>
</section>

<?php
render_page_end();
