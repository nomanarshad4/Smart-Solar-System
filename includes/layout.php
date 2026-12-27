<?php
/**
 * =============================================================================
 * VoltGrid — Shared Multi-Page HUD Layout (KPRverse Chrome + Igloo Theme)
 * File: /includes/layout.php
 * =============================================================================
 * Included by index.php, appliances.php, schedules.php, simulator.php,
 * analytics.php, and settings.php so navigation, active site switcher,
 * Light/Dark theme toggle, and user account state stay 100% consistent.
 * =============================================================================
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/api/security.php';

init_secure_session();

/**
 * Renders the HTML head, HUD top navbar, slide-out drawer, and opening <main>.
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
        [
            'key'   => 'home',
            'href'  => 'index.php',
            'short' => 'OVERVIEW',
            'label' => 'HOME OVERVIEW',
            'page'  => 'PAGE 001',
            'icon'  => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6h-5v6H4a1 1 0 0 1-1-1v-9.5z"/>',
        ],
        [
            'key'   => 'appliances',
            'href'  => 'appliances.php',
            'short' => 'APPLIANCES',
            'label' => 'MY APPLIANCES',
            'page'  => 'PAGE 002',
            'icon'  => '<rect x="3" y="4" width="18" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="18" x2="12" y2="21"/>',
        ],
        [
            'key'   => 'schedules',
            'href'  => 'schedules.php',
            'short' => 'RULES',
            'label' => 'SMART RULES',
            'page'  => 'PAGE 003',
            'icon'  => '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/>',
        ],
        [
            'key'   => 'simulator',
            'href'  => 'simulator.php',
            'short' => 'SIMULATOR',
            'label' => 'OUTAGE SIMULATOR',
            'page'  => 'PAGE 004',
            'icon'  => '<polyline points="13 2 4 14 12 14 11 22 20 10 12 10 13 2"/>',
        ],
        [
            'key'   => 'analytics',
            'href'  => 'analytics.php',
            'short' => 'ANALYTICS',
            'label' => 'BILLS & ANALYTICS',
            'page'  => 'PAGE 005',
            'icon'  => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        ],
        [
            'key'   => 'settings',
            'href'  => 'settings.php',
            'short' => 'SETTINGS',
            'label' => 'SETTINGS',
            'page'  => 'PAGE 006',
            'icon'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        ],
    ];

    $activeIndex = '001';
    foreach ($navItems as $idx => $item) {
        if ($item['key'] === $activeNav) {
            $activeIndex = str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT);
            break;
        }
    }
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?> — VoltGrid</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <script>
        // Apply saved theme immediately before first paint (default: dark arctic HUD)
        (function () {
            try {
                var saved = localStorage.getItem('voltgrid_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-theme', saved);
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body data-page="<?php echo htmlspecialchars($activeNav, ENT_QUOTES, 'UTF-8'); ?>">

    <!-- LOW-OPACITY AMBIENT VOLTGRID SCENE (CRT MONITORS + SOLAR MOTES) -->
    <div class="vg-ambient-bg no-print" aria-hidden="true">
        <canvas id="vgAmbientCanvas"></canvas>
    </div>

    <!-- IGLOO-INSPIRED ASCII BOOT LOADER (fast fade on first session load) -->
    <div id="vgBootLoader" class="vg-boot-loader no-print" aria-hidden="true">
        <div class="vg-boot-inner">
            <div class="vg-boot-tag">// VOLTGRID MICRO-GRID OS · INIT</div>
            <div class="vg-boot-ascii">[████████████████████] 100%</div>
        </div>
    </div>

    <!-- KPRVERSE-INSPIRED VIEWPORT-FRAMING HUD TOPBAR -->
    <header class="hud-topbar no-print">
        <div class="hud-topbar-left">
            <button type="button" id="mobileMenuBtn" class="hud-burger-btn" aria-label="Toggle navigation drawer" aria-expanded="false" aria-controls="appSidebar">
                <span class="hud-burger-lines" aria-hidden="true">
                    <span></span>
                    <span></span>
                </span>
            </button>
            <a href="index.php" class="hud-brand">
                <span class="brand-badge" aria-hidden="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="13 2 4 14 12 14 11 22 20 10 12 10 13 2"></polyline>
                    </svg>
                </span>
                <span class="hud-brand-text">VOLTGRID</span>
            </a>
            <span class="hud-divider-cell mono">// PAGE <?php echo $activeIndex; ?></span>
        </div>

        <nav class="hud-nav" aria-label="Primary Navigation">
            <?php foreach ($navItems as $item): ?>
                <?php $isActive = ($activeNav === $item['key']); ?>
                <a href="<?php echo htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>"
                   class="hud-nav-link<?php echo $isActive ? ' active' : ''; ?>"
                   data-scramble="<?php echo htmlspecialchars($item['short'], ENT_QUOTES, 'UTF-8'); ?>"
                   <?php echo $isActive ? 'aria-current="page"' : ''; ?>>
                    <?php if ($isActive): ?><span class="hud-sq-dot" aria-hidden="true"></span><?php endif; ?>
                    <span class="hacky-text">
                        <span class="spacer" aria-hidden="true"><?php echo htmlspecialchars($item['short'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="animation"><?php echo htmlspecialchars($item['short'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="hud-topbar-right">
            <a href="report.php" class="hud-report-link mono" title="Printable Audit Report">
                <span class="hacky-text">
                    <span class="spacer" aria-hidden="true">REPORT</span>
                    <span class="animation">REPORT</span>
                </span>
            </a>
            <a href="login.php" class="hud-cta-btn">
                <span><?php echo $isSignedIn ? htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . ' · ACCOUNT' : 'SIGN IN'; ?></span>
            </a>
        </div>
    </header>

    <div id="sidebarBackdrop" class="sidebar-backdrop no-print"></div>

    <div class="app-shell">
        <!-- KPRVERSE-INSPIRED SLIDE-OUT HUD SIDEBAR DRAWER -->
        <aside id="appSidebar" class="app-sidebar no-print" aria-label="Navigation Drawer">
            <div class="sidebar-drawer-body">
                <div class="sidebar-top">
                    <div class="sidebar-section-label">
                        <span class="hud-sq-dot" aria-hidden="true"></span>
                        <span>// 01 DISCOVER</span>
                    </div>

                    <!-- Large Display Navigation Menu -->
                    <nav class="sidebar-nav">
                        <?php foreach ($navItems as $item): ?>
                            <?php $isActive = ($activeNav === $item['key']); ?>
                            <a href="<?php echo htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>"
                               class="nav-link<?php echo $isActive ? ' active' : ''; ?>"
                               data-scramble="<?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?>"
                               <?php echo $isActive ? 'aria-current="page"' : ''; ?>>
                                <span class="nav-link-main">
                                    <span class="hacky-text">
                                        <span class="spacer" aria-hidden="true"><?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="animation"><?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </span>
                                </span>
                                <span class="nav-page-badge mono"><?php echo htmlspecialchars($item['page'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>

                    <div class="sidebar-section-label" style="margin-top:0.5rem;">
                        <span class="hud-sq-dot" aria-hidden="true"></span>
                        <span>// 02 ACTIVE LOCATION</span>
                    </div>

                    <!-- Active Site Quick Selector (ID preserved for app.js & assistant.js) -->
                    <div class="sidebar-site-picker">
                        <label for="globalSiteSelect">MICRO-GRID SITE</label>
                        <select id="globalSiteSelect" class="form-select form-select-sm" aria-label="Select active solar site">
                            <option value="1">Residential Solar Home</option>
                            <option value="2">University Computer Lab</option>
                            <option value="3">Small Medical Clinic</option>
                        </select>
                    </div>
                </div>

                <div class="sidebar-footer">
                    <div class="sidebar-section-label">
                        <span class="hud-sq-dot" aria-hidden="true"></span>
                        <span>// 03 SYSTEM &amp; THEME</span>
                    </div>

                    <!-- Clean Light / Dark Theme Toggle (IDs preserved for app.js) -->
                    <button type="button" id="themeToggleBtn" class="theme-toggle-btn" aria-label="Switch between Light and Dark theme">
                        <span class="theme-toggle-label">
                            <svg id="themeIconSun" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                <circle cx="12" cy="12" r="4"></circle>
                                <line x1="12" y1="2" x2="12" y2="4"></line>
                                <line x1="12" y1="20" x2="12" y2="22"></line>
                                <line x1="4.93" y1="4.93" x2="6.34" y2="6.34"></line>
                                <line x1="17.66" y1="17.66" x2="19.07" y2="19.07"></line>
                                <line x1="2" y1="12" x2="4" y2="12"></line>
                                <line x1="20" y1="12" x2="22" y2="12"></line>
                                <line x1="4.93" y1="19.07" x2="6.34" y2="17.66"></line>
                                <line x1="17.66" y1="6.34" x2="19.07" y2="4.93"></line>
                            </svg>
                            <span id="themeToggleText">Dark Mode</span>
                        </span>
                        <span class="theme-pill-indicator" id="themePillTrack">
                            <span class="theme-pill-thumb"></span>
                        </span>
                    </button>

                    <!-- User Account Card -->
                    <div class="sidebar-account">
                        <div class="account-avatar"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="account-meta">
                            <div class="account-name"><?php echo htmlspecialchars($userName, ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="account-sub"><?php echo htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <?php if ($isSignedIn): ?>
                            <button type="button" id="sidebarLogoutBtn" class="icon-btn icon-btn-sm" title="Sign out" aria-label="Sign out">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                    <polyline points="16 17 21 12 16 7"></polyline>
                                    <line x1="21" y1="12" x2="9" y2="12"></line>
                                </svg>
                            </button>
                        <?php else: ?>
                            <a href="login.php" class="btn btn-soft btn-xs">Sign In</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- KPRverse-style Drawer Close Rail -->
            <div class="sidebar-rail">
                <button type="button" id="drawerCloseBtn" class="hud-burger-btn is-open" aria-label="Close navigation drawer">
                    <span class="hud-burger-lines" aria-hidden="true">
                        <span></span>
                        <span></span>
                    </span>
                </button>
                <div class="sidebar-rail-reticle" aria-hidden="true">+</div>
                <div class="sidebar-rail-eq" aria-hidden="true">
                    <span></span><span></span><span></span><span></span><span></span>
                </div>
            </div>
        </aside>

        <!-- MAIN CONTENT AREA -->
        <main class="app-main">
            <div class="page-container">
                <header class="page-header">
                    <div>
                        <div class="page-kicker mono">// VOLTGRID · <?php echo htmlspecialchars(strtoupper($activeNav), ENT_QUOTES, 'UTF-8'); ?></div>
                        <h1 class="page-title"><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></h1>
                        <?php if ($pageSubtitle !== ''): ?>
                            <p class="page-subtitle"><?php echo htmlspecialchars($pageSubtitle, ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php endif; ?>
                    </div>
                    <div id="pageHeaderActions" class="page-header-actions"></div>
                </header>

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
    <script src="assets/js/canvas_grid.js"></script>
    <script src="assets/js/app.js"></script>
    <script src="assets/js/motion.js"></script>
    <script src="assets/js/assistant.js"></script>
    <?php foreach ($extraScripts as $src): ?>
        <script src="<?php echo htmlspecialchars($src, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php endforeach; ?>
</body>
</html>
    <?php
}
