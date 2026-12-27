/**
 * =============================================================================
 * VoltGrid — HUD Motion, Text-Scramble Decode & Boot Transition
 * File: /assets/js/motion.js
 * =============================================================================
 * Inspired by KPRverse (text-scramble decode, staggered drawer items, morphing
 * burger-to-X rail) and Igloo Inc. (smooth glacial loader fade & cubic reveals).
 * Purely visual/interactive — never touches simulation, API, or DB state.
 * =============================================================================
 */

(function (window) {
    'use strict';

    const SCRAMBLE_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789/_-';
    const REDUCED_MOTION = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /**
     * Runs a non-layout-shifting text-scramble decode inside `.hacky-text`.
     */
    function scrambleElement(container) {
        if (REDUCED_MOTION || !container) return;
        const animEl = container.querySelector('.animation');
        const spacerEl = container.querySelector('.spacer');
        if (!animEl || !spacerEl) return;

        const target = spacerEl.textContent || '';
        if (!target) return;

        if (container._scrambleTimer) {
            window.clearInterval(container._scrambleTimer);
        }

        let iteration = 0;
        const step = Math.max(0.45, target.length / 10);

        container._scrambleTimer = window.setInterval(() => {
            let output = '';
            for (let i = 0; i < target.length; i++) {
                const ch = target[i];
                if (ch === ' ' || ch === '&' || ch === '·') {
                    output += ch;
                } else if (i < iteration) {
                    output += ch;
                } else {
                    output += SCRAMBLE_CHARS[Math.floor(Math.random() * SCRAMBLE_CHARS.length)];
                }
            }
            animEl.textContent = output;
            iteration += step;

            if (iteration >= target.length) {
                animEl.textContent = target;
                window.clearInterval(container._scrambleTimer);
                container._scrambleTimer = null;
            }
        }, 26);
    }

    /**
     * Fast Igloo-inspired ASCII boot loader on first visit of the session.
     */
    function initBootLoader() {
        const loader = document.getElementById('vgBootLoader');
        if (!loader) return;

        let alreadyBooted = false;
        try {
            alreadyBooted = window.sessionStorage.getItem('vg_booted') === '1';
        } catch (e) { /* noop */ }

        if (alreadyBooted || REDUCED_MOTION) {
            loader.remove();
            return;
        }

        try {
            window.sessionStorage.setItem('vg_booted', '1');
        } catch (e) { /* noop */ }

        window.setTimeout(() => {
            loader.classList.add('is-done');
            window.setTimeout(() => {
                if (loader.parentNode) loader.remove();
            }, 420);
        }, 260);
    }

    /**
     * Syncs KPRverse-style slide-out drawer state, close rail button, and stagger.
     */
    function initDrawerEnhancements() {
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarBackdrop');
        const burgerBtn = document.getElementById('mobileMenuBtn');
        const closeBtn = document.getElementById('drawerCloseBtn');
        if (!sidebar || !burgerBtn) return;

        function syncState() {
            const isOpen = sidebar.classList.contains('open');
            burgerBtn.classList.toggle('is-open', isOpen);
            burgerBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

            if (isOpen && !REDUCED_MOTION) {
                const links = sidebar.querySelectorAll('.nav-link');
                links.forEach((el, idx) => {
                    el.style.transitionDelay = (idx * 35) + 'ms';
                    const hacky = el.querySelector('.hacky-text');
                    if (hacky && el.classList.contains('active')) {
                        window.setTimeout(() => scrambleElement(hacky), 120 + idx * 30);
                    }
                });
            } else {
                sidebar.querySelectorAll('.nav-link').forEach((el) => {
                    el.style.transitionDelay = '0ms';
                });
            }
        }

        function closeDrawer() {
            sidebar.classList.remove('open');
            if (backdrop) backdrop.classList.remove('open');
            syncState();
        }

        // Observe class changes from app.js
        if (typeof MutationObserver !== 'undefined') {
            const obs = new MutationObserver(syncState);
            obs.observe(sidebar, { attributes: true, attributeFilter: ['class'] });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', closeDrawer);
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                closeDrawer();
            }
        });

        // Close drawer when a drawer nav link is clicked
        sidebar.querySelectorAll('.nav-link').forEach((link) => {
            link.addEventListener('click', () => {
                sidebar.classList.remove('open');
                if (backdrop) backdrop.classList.remove('open');
            });
        });
    }

    /**
     * Binds text-scramble hover/focus effects on HUD navbar and drawer links.
     */
    function initScrambleLinks() {
        const triggers = document.querySelectorAll('.hud-nav-link, .hud-report-link, .app-sidebar .nav-link');
        triggers.forEach((el) => {
            const hacky = el.querySelector('.hacky-text');
            if (!hacky) return;
            el.addEventListener('mouseenter', () => scrambleElement(hacky));
            el.addEventListener('focus', () => scrambleElement(hacky));
        });
    }

    /**
     * Staggers entrance animation for main dashboard cards and banners.
     */
    function initStaggerReveals() {
        if (REDUCED_MOTION) return;
        const targets = document.querySelectorAll('.page-header, .status-banner, .stat-card, .card');
        targets.forEach((el, idx) => {
            el.classList.add('vg-reveal');
            el.style.animationDelay = Math.min(idx * 45, 360) + 'ms';
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initBootLoader();
        initDrawerEnhancements();
        initScrambleLinks();
        initStaggerReveals();
    });
})(window);
