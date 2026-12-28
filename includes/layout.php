<?php
/**
 * =============================================================================
 * VoltGrid — Shared Multi-Page Layout (SpiralLabs Neo-Tech Studio Design)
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
 * Renders the HTML head, SpiralLabs floating pill navbar, slide-over drawer,
 * and opening <main>.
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
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?> — VoltGrid</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@600;700;800&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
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
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body data-page="<?php echo htmlspecialchars($activeNav, ENT_QUOTES, 'UTF-8'); ?>">

    <!-- SPIRALLABS FLOATING PILL HEADER -->
    <header class="sl-header-wrap no-print">
        <div class="sl-header-pill">
            <div class="sl-header-left">
                <button type="button" id="mobileMenuBtn" class="sl-menu-btn" aria-label="Open menu and site selector" aria-controls="appSidebar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <line x1="4" y1="7" x2="20" y2="7"></line>
                        <line x1="4" y1="12" x2="20" y2="12"></line>
                        <line x1="4" y1="17" x2="20" y2="17"></line>
                    </svg>
                </button>
                <a href="index.php" class="sl-brand">
                    <span class="sl-brand-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="13 2 4 14 12 14 11 22 20 10 12 10 13 2"></polyline>
                        </svg>
                    </span>
                    <span class="sl-brand-name">VoltGrid</span>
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
                <button type="button" id="headerThemeToggleBtn" class="sl-theme-switch" title="Switch between Light and Dark mode" aria-label="Switch between Light and Dark mode">
                    <svg class="sl-theme-icon sl-icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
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
                    <svg class="sl-theme-icon sl-icon-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                    </svg>
                    <span id="headerThemeToggleText" class="sl-theme-text">Dark Mode</span>
                </button>
                <a href="report.php" class="sl-nav-link sl-report-pill">Report</a>
                <a href="login.php" class="sl-cta-pill btn-interactive">
                    <span><?php echo $isSignedIn ? htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . ' · Account' : 'Sign in'; ?></span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>
        </div>
    </header>

    <div id="sidebarBackdrop" class="sidebar-backdrop no-print"></div>

    <div class="app-shell">
        <!-- KPRVERSE-INSPIRED SLIDE-OVER NAVIGATION DRAWER -->
        <aside id="appSidebar" class="app-sidebar kpr-drawer no-print" aria-label="Site & Menu Drawer">
            <div class="sidebar-top">
                <div class="sidebar-head-row">
                    <a href="index.php" class="sl-brand">
                        <span class="sl-brand-icon" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="13 2 4 14 12 14 11 22 20 10 12 10 13 2"></polyline>
                            </svg>
                        </span>
                        <span class="sl-brand-name">VoltGrid</span>
                    </a>
                    <button type="button" id="drawerCloseBtn" class="sl-close-btn" aria-label="Close menu">&times;</button>
                </div>

                <!-- KPRverse 2-Column Editorial Navigation -->
                <div class="kpr-section kpr-nav-section">
                    <div class="kpr-rail-label mono"><span class="kpr-sq" aria-hidden="true"></span>NAVIGATION</div>
                    <nav class="sidebar-nav kpr-nav-list" aria-label="Drawer Navigation">
                        <?php foreach ($navItems as $idx => $item): ?>
                            <?php
                            $isActive = ($activeNav === $item['key']);
                            $pageCode = 'PAGE ' . str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT);
                            $upperLabel = strtoupper($item['label']);
                            ?>
                            <a href="<?php echo htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>"
                               class="nav-link kpr-nav-link<?php echo $isActive ? ' active' : ''; ?>"
                               data-kpr-text="<?php echo htmlspecialchars($upperLabel, ENT_QUOTES, 'UTF-8'); ?>"
                               style="--kpr-i: <?php echo (int) $idx; ?>;"
                               <?php echo $isActive ? 'aria-current="page"' : ''; ?>>
                                <span class="kpr-link-pill">
                                    <span class="kpr-link-text"><?php echo htmlspecialchars($upperLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                </span>
                                <span class="kpr-page-tag mono" data-kpr-page="<?php echo htmlspecialchars($pageCode, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($pageCode, ENT_QUOTES, 'UTF-8'); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>
            </div>

            <div class="sidebar-footer kpr-footer">
                <!-- Active Site Quick Selector (ID preserved for app.js & assistant.js) -->
                <div class="kpr-section kpr-row-compact">
                    <label class="kpr-rail-label mono" for="globalSiteSelect"><span class="kpr-sq" aria-hidden="true"></span>ACTIVE SITE</label>
                    <div class="kpr-row-control">
                        <select id="globalSiteSelect" class="form-select form-select-sm" aria-label="Select active solar site">
                            <option value="1">Residential Solar Home</option>
                            <option value="2">University Computer Lab</option>
                            <option value="3">Small Medical Clinic</option>
                        </select>
                    </div>
                </div>

                <!-- Light / Dark Theme Toggle (IDs preserved for app.js) -->
                <div class="kpr-section kpr-row-compact">
                    <span class="kpr-rail-label mono"><span class="kpr-sq" aria-hidden="true"></span>THEME</span>
                    <div class="kpr-row-control">
                        <button type="button" id="themeToggleBtn" class="theme-toggle-btn" aria-label="Switch between Light and Dark theme">
                            <span class="theme-toggle-label">
                                <svg id="themeIconSun" class="sl-icon-sun" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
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
                                <svg id="themeIconMoon" class="sl-icon-moon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                                </svg>
                                <span id="themeToggleText">Dark Mode</span>
                            </span>
                            <span class="theme-pill-indicator" id="themePillTrack">
                                <span class="theme-pill-thumb"></span>
                            </span>
                        </button>
                    </div>
                </div>

                <!-- User Account Card -->
                <div class="kpr-section kpr-row-compact">
                    <span class="kpr-rail-label mono"><span class="kpr-sq" aria-hidden="true"></span>ACCOUNT</span>
                    <div class="kpr-row-control">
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
            </div>
        </aside>

        <!-- MAIN CONTENT AREA -->
        <main class="app-main">
            <div class="page-container">
                <header class="page-header reveal">
                    <div>
                        <div class="page-kicker mono">VOLTGRID // <?php echo htmlspecialchars(strtoupper($activeNav), ENT_QUOTES, 'UTF-8'); ?></div>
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
