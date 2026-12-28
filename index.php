<?php
/**
 * =============================================================================
 * VoltGrid — Home Overview Dashboard (SolarSphere Alpine Eco-Glass Theme)
 * File: /index.php
 * =============================================================================
 * Features:
 *   - SolarSphere-inspired architectural hero stage with misty alpine valley
 *     isometric artwork, monumental SOLAR backdrop typography, lime-green CTA,
 *     and frosted-glass eco impact & community cards
 *   - Plain-English live energy status banner
 *   - 4 uncluttered summary cards (Solar, Usage, Battery Backup, Today's Savings)
 *   - Crisp responsive Power Flow visual (Solar Panels, Home Battery, Grid, Home)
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

<!-- 0. VOLTGRID ARCHITECTURAL HERO STAGE -->
<section class="ss-hero-stage reveal" id="solarHeroStage" aria-label="VoltGrid Solar Hero">
    <div class="ss-hero-bg-layer" id="heroParallaxBg" aria-hidden="true"></div>
    <div class="ss-hero-watermark" id="heroParallaxText" aria-hidden="true">VOLTGRID</div>
    <div class="ss-hero-mist-veil" aria-hidden="true"></div>
    <div class="ss-hero-vignette" aria-hidden="true"></div>

    <div class="ss-hero-content">
        <div class="ss-hero-left">
            <h1 class="ss-hero-title">
                Smart Solar Grid<br>&amp; Load Balancer
            </h1>
            <div class="ss-hero-actions">
                <a href="report.php" class="ss-lime-cta">
                    <span>Energy Audit</span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>
                    </svg>
                </a>
            </div>
        </div>

        <div class="ss-hero-right">
            <div class="ss-hero-flow-card" id="heroFlowWidget" aria-label="Live compact micro-grid energy flow diagram">
                <div class="ss-flow-head">
                    <span class="ss-flow-title mono">
                        <span class="ss-live-dot" aria-hidden="true"></span>
                        LIVE ENERGY FLOW
                    </span>
                    <span class="ss-flow-status mono" id="heroEngineMode">GRID-CONNECTED</span>
                </div>

                <div class="ss-flow-stage">
                    <!-- Animated SVG Energy Conduits -->
                    <svg class="ss-flow-lines" viewBox="0 0 380 156" preserveAspectRatio="none" aria-hidden="true">
                        <!-- Solar -> Inverter -->
                        <path class="ss-flow-track" d="M 116 36 L 146 36" />
                        <path id="heroLineSolar" class="ss-flow-pulse flow-solar" d="M 116 36 L 146 36" />

                        <!-- Grid <-> Inverter -->
                        <path class="ss-flow-track" d="M 116 118 L 131 118 L 131 54 L 146 54" />
                        <path id="heroLineGrid" class="ss-flow-pulse flow-grid" d="M 116 118 L 131 118 L 131 54 L 146 54" />

                        <!-- Inverter <-> Battery -->
                        <path class="ss-flow-track" d="M 192 68 L 192 88" />
                        <path id="heroLineBatt" class="ss-flow-pulse flow-batt" d="M 192 68 L 192 88" />

                        <!-- Inverter -> Home -->
                        <path class="ss-flow-track" d="M 238 42 L 264 42" />
                        <path id="heroLineHome" class="ss-flow-pulse flow-home" d="M 238 42 L 264 42" />
                    </svg>

                    <!-- Left Column: Solar & Grid -->
                    <div class="ss-flow-col">
                        <div class="ss-flow-node is-solar" id="heroBoxSolar">
                            <span class="ss-fn-label mono"><i class="ss-dot dot-solar"></i>Solar</span>
                            <strong class="ss-fn-val mono" id="heroNodeSolarVal">4.25 kW</strong>
                            <span class="ss-fn-sub mono" id="heroNodeSolarSub">15% clouds</span>
                        </div>
                        <div class="ss-flow-node" id="heroBoxGrid">
                            <span class="ss-fn-label mono"><i class="ss-dot dot-grid"></i>Grid</span>
                            <strong class="ss-fn-val mono" id="heroNodeGridVal">Export 1.25</strong>
                            <span class="ss-fn-sub mono" id="heroNodeGridSub">Off-peak</span>
                        </div>
                    </div>

                    <!-- Center Column: Smart Inverter & Battery -->
                    <div class="ss-flow-col">
                        <div class="ss-flow-node is-hub">
                            <span class="ss-fn-label mono">Inverter</span>
                            <strong class="ss-fn-val mono" id="heroNodeHubVal">1.87 kW</strong>
                            <span class="ss-fn-sub mono" id="heroNodeHubSub">Active</span>
                        </div>
                        <div class="ss-flow-node" id="heroBoxBatt">
                            <span class="ss-fn-label mono"><i class="ss-dot dot-batt"></i>Battery</span>
                            <strong class="ss-fn-val mono" id="heroNodeBattVal">78%</strong>
                            <div class="ss-fn-bar"><span id="heroNodeBattBar" style="width:78%;"></span></div>
                        </div>
                    </div>

                    <!-- Right Column: Your Home & 3 Priority Tiers -->
                    <div class="ss-flow-col">
                        <div class="ss-flow-node is-home">
                            <span class="ss-fn-label mono">Your Home</span>
                            <strong class="ss-fn-val mono" id="heroNodeHomeVal">1.87 kW</strong>
                            <span class="ss-fn-sub mono" id="heroNodeHomeMeta">6 running</span>
                            <div class="ss-fn-tiers">
                                <div class="ss-tier-row t1"><span>T1</span><b class="mono" id="heroTier1W">410 W</b></div>
                                <div class="ss-tier-row t2"><span>T2</span><b class="mono" id="heroTier2W">110 W</b></div>
                                <div class="ss-tier-row t3"><span>T3</span><b class="mono" id="heroTier3W">1.35 kW</b></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 1. LIVE PLAIN-ENGLISH STATUS BANNER -->
<section id="plainStatusBanner" class="status-banner" aria-live="polite">
    <div class="status-banner-left">
        <span class="status-dot-ring" aria-hidden="true"></span>
        <div>
            <div id="plainStatusHeadline" class="status-banner-title">Syncing live solar micro-grid telemetry...</div>
        </div>
    </div>
    <a href="simulator.php" class="btn btn-spiral-cta btn-sm">
        <span>Open Simulator</span>
        <svg width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"></path>
        </svg>
    </a>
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
        </div>
        <a href="analytics.php" class="btn btn-spiral-cta btn-sm">
            <span>View 24-Hour Chart</span>
            <svg width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                <path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
        </a>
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
        </div>
        <a href="appliances.php" class="btn btn-spiral-cta btn-sm">
            <span>Manage All Appliances</span>
            <svg width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                <path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
        </a>
    </div>
    <div id="homeQuickAppliances" class="appliance-stack">
        <div class="card-body" style="color:var(--text-muted);font-size:0.88rem;">Loading your appliances...</div>
    </div>
</section>

<?php
render_page_end();
