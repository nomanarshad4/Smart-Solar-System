<?php
/**
 * =============================================================================
 * VoltGrid — Shared Multi-Page Layout (SolarSphere Alpine Eco-Glass Design)
 * File: /includes/layout.php
 * =============================================================================
 * Included by index.php, appliances.php, schedules.php, simulator.php,
 * analytics.php, and settings.php so navigation, active site switcher,
 * theme toggle, and user account state stay 100% consistent.
 * =============================================================================
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/api/security.php';

init_secure_session();

/**
 * Renders the HTML head, SolarSphere frosted-glass floating pill navbar,
 * slide-over drawer, atmospheric mountain backdrop, and opening <main>.
 */
function render_page_start(string $pageTitle, string $activeNav, string $pageSubtitle = ''): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    $user = $_SESSION['voltgrid_user'] ?? null;
    $userName   = is_array($user) ? (string) ($user['full_name'] ?? 'Demo Homeowner') : 'Guest Mode';
    $userEmail  = is_array($user) ? (string) ($user['email'] ?? '') : 'Click to sign in';
    $isSignedIn = is_array($user);
    $initials   = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $userName) ?: 'VG', 0, 2));

    $navItems = [
        ['key' => 'home',       'href' => 'index.php',      'label' => 'Overview'],
        ['key' => 'appliances', 'href' => 'appliances.php', 'label' => 'Appliances'],
        ['key' => 'schedules',  'href' => 'schedules.php',  'label' => 'Smart Rules'],
        ['key' => 'simulator',  'href' => 'simulator.php',  'label' => 'Simulator'],
        ['key' => 'analytics',  'href' => 'analytics.php',  'label' => 'Analytics'],
        ['key' => 'settings',   'href' => 'settings.php',   'label' => 'Settings'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?> — VoltGrid</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;500;600;700;800;900&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('voltgrid_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-theme', saved);
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="assets/css/style.css?v=kpr11">
</head>
<body data-page="<?php echo htmlspecialchars($activeNav, ENT_QUOTES, 'UTF-8'); ?>">

    <!-- AMBIENT SOLARSPHERE ALPINE VALLEY & ATMOSPHERIC MIST STAGE -->
    <div class="solar-bg-stage no-print" id="solarBgStage" aria-hidden="true">
        <div class="solar-bg-photo"></div>
        <div class="solar-bg-scrim"></div>
        <canvas id="solarBgCanvas"></canvas>
    </div>

    <!-- SOLARSPHERE FROSTED GLASS FLOATING PILL HEADER -->
    <header class="sl-header-wrap no-print">
        <div class="sl-header-pill">
            <div class="sl-header-left">
                <a href="index.php" class="sl-brand" aria-label="VoltGrid Smart Solar Home">
                    <span class="vg-solar-logo" aria-hidden="true">
                        <svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <linearGradient id="vgSunGrad" x1="20" y1="6" x2="20" y2="21" gradientUnits="userSpaceOnUse">
                                    <stop offset="0%" stop-color="#E4FF6E"/>
                                    <stop offset="100%" stop-color="#C4F52C"/>
                                </linearGradient>
                                <linearGradient id="vgPanelGrad" x1="8" y1="21" x2="32" y2="33" gradientUnits="userSpaceOnUse">
                                    <stop offset="0%" stop-color="#C4F52C" stop-opacity="0.28"/>
                                    <stop offset="100%" stop-color="#22C55E" stop-opacity="0.10"/>
                                </linearGradient>
                            </defs>
                            <!-- Solar Rays -->
                            <g stroke="#C4F52C" stroke-width="1.75" stroke-linecap="round">
                                <line x1="20" y1="5.2" x2="20" y2="8.2"/>
                                <line x1="11.2" y1="8.8" x2="13.3" y2="10.9"/>
                                <line x1="28.8" y1="8.8" x2="26.7" y2="10.9"/>
                                <line x1="7.4" y1="16.4" x2="10.2" y2="16.4"/>
                                <line x1="29.8" y1="16.4" x2="32.6" y2="16.4"/>
                            </g>
                            <!-- Rising Sun Hemisphere -->
                            <path d="M13 18.8C13 14.934 16.134 11.8 20 11.8C23.866 11.8 27 14.934 27 18.8" fill="url(#vgSunGrad)" fill-opacity="0.22" stroke="url(#vgSunGrad)" stroke-width="1.75" stroke-linecap="round"/>
                            <!-- Smart Photovoltaic Solar Panel Grid -->
                            <path d="M10.5 21.5H29.5L32.8 31.2C33.05 31.95 32.49 32.7 31.7 32.7H8.3C7.51 32.7 6.95 31.95 7.2 31.2L10.5 21.5Z" fill="url(#vgPanelGrad)" stroke="#C4F52C" stroke-width="1.65" stroke-linejoin="round"/>
                            <!-- Panel Cell Grid Lines -->
                            <line x1="8.9" y1="27.1" x2="31.1" y2="27.1" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                            <line x1="16.3" y1="21.5" x2="14.7" y2="32.7" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                            <line x1="23.7" y1="21.5" x2="25.3" y2="32.7" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                            <!-- Central Smart Energy Bolt -->
                            <path d="M21.2 14.2L16.8 20.6H20.1L18.9 25.8L23.4 19.2H20.2L21.2 14.2Z" fill="#FFFFFF" stroke="#0D160F" stroke-width="0.65" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <span class="sl-brand-name">VOLTGRID</span>
                </a>
            </div>

            <nav class="sl-nav" aria-label="Primary Navigation">
                <?php foreach ($navItems as $item): ?>
                    <?php $isActive = ($activeNav === $item['key']); ?>
                    <a href="<?php echo htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>"
                       class="sl-nav-link<?php echo $isActive ? ' active' : ''; ?>"
                       <?php echo $isActive ? 'aria-current="page"' : ''; ?>>
                        <?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="sl-header-right">
                <button type="button" id="headerThemeToggleBtn" class="sl-mood-switch" aria-label="Switch between Light and Dark theme" title="Toggle theme">
                    <span class="sl-mood-thumb" aria-hidden="true">
                        <svg class="sl-icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                            <circle cx="12" cy="12" r="4"></circle>
                            <line x1="12" y1="2.5" x2="12" y2="5"></line>
                            <line x1="12" y1="19" x2="12" y2="21.5"></line>
                            <line x1="5.2" y1="5.2" x2="7" y2="7"></line>
                            <line x1="17" y1="17" x2="18.8" y2="18.8"></line>
                            <line x1="2.5" y1="12" x2="5" y2="12"></line>
                            <line x1="19" y1="12" x2="21.5" y2="12"></line>
                            <line x1="5.2" y1="18.8" x2="7" y2="17"></line>
                            <line x1="17" y1="7" x2="18.8" y2="5.2"></line>
                        </svg>
                        <svg class="sl-icon-moon" width="14" height="14" viewBox="0 0 14 14" fill="currentColor">
                            <path d="M11.5 8.6A5 5 0 0 1 5.4 2.5a5 5 0 1 0 6.1 6.1Z"></path>
                        </svg>
                    </span>
                </button>
                <a href="login.php" class="sl-cta-pill">
                    <span><?php echo $isSignedIn ? htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . ' · Account' : 'Get started'; ?></span>
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                        <path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                </a>
            </div>
        </div>
    </header>

    <div class="app-shell">
        <!-- Hidden Site State Store (preserves app.js & assistant.js site synchronization) -->
        <select id="globalSiteSelect" class="vg-hidden-site-select no-print" aria-hidden="true" tabindex="-1">
            <option value="1">Residential Solar Home</option>
            <option value="2">University Computer Lab</option>
            <option value="3">Small Medical Clinic</option>
        </select>

        <!-- MAIN CONTENT AREA -->
        <main class="app-main">
            <div class="page-container">
                <?php if ($activeNav !== 'home'): ?>
                <header class="page-header glass-page-header reveal">
                    <div class="page-header-copy">
                        <span class="page-eyebrow mono">VOLTGRID SOLAR</span>
                        <h1 class="page-title"><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></h1>
                    </div>
                    <div id="pageHeaderActions" class="page-header-actions"></div>
                </header>
                <?php else: ?>
                    <div id="pageHeaderActions" class="page-header-actions hidden"></div>
                <?php endif; ?>

                <!-- Non-fatal setup / notification toast banner -->
                <div id="globalNotice" class="notice-banner hidden" role="alert">
                    <div>
                        <strong id="globalNoticeTitle">Notice</strong>
                        <p id="globalNoticeMsg"></p>
                    </div>
                    <button type="button" id="globalNoticeClose" class="btn btn-ghost btn-xs">Dismiss</button>
                </div>
    <?php
}

/**
 * Closes <main>, loads jQuery + shared VoltGrid core, motion & assistant scripts.
 *
 * @param array<int, string> $extraScripts
 */
function render_page_end(array $extraScripts = []): void
{
    ?>
            </div>
        </main>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"
            integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo="
            crossorigin="anonymous"></script>
    <script src="assets/js/solar_bg.js"></script>
    <script src="assets/js/canvas_grid.js"></script>
    <script src="assets/js/app.js?v=kpr11"></script>
    <script src="assets/js/motion.js?v=kpr9"></script>
    <script src="assets/js/assistant.js"></script>
    <?php foreach ($extraScripts as $src): ?>
        <script src="<?php echo htmlspecialchars($src, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php endforeach; ?>
</body>
</html>
    <?php
}
