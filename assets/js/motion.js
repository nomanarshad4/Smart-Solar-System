/**
 * =============================================================================
 * VoltGrid — SpiralLabs Scroll Reveal, Accent Switcher & Clean Drawer Controls
 * File: /assets/js/motion.js
 * =============================================================================
 * Clean, zero-glitch UI motion matching https://spirallabsrevamp.vercel.app/.
 * =============================================================================
 */

(function (window) {
    'use strict';

    const REDUCED_MOTION = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function initAccentToggle() {
        const btn = document.getElementById('accentSwitchBtn');
        if (!btn) return;

        btn.addEventListener('click', () => {
            const current = document.documentElement.getAttribute('data-accent') === 'punk' ? 'punk' : 'jade';
            const next = current === 'jade' ? 'punk' : 'jade';
            document.documentElement.setAttribute('data-accent', next);
            try {
                window.localStorage.setItem('voltgrid_accent', next);
            } catch (e) { /* noop */ }

            if (window.VoltGridCanvas && window.VoltGridCanvas.canvas) {
                window.VoltGridCanvas.render();
            }
        });
    }

    function initDrawerCloseControls() {
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarBackdrop');
        const closeBtn = document.getElementById('drawerCloseBtn');
        if (!sidebar) return;

        function closeDrawer() {
            sidebar.classList.remove('open');
            if (backdrop) backdrop.classList.remove('open');
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', closeDrawer);
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                closeDrawer();
            }
        });
    }

    function initScrollReveals() {
        const targets = document.querySelectorAll('.page-header, .status-banner, .stat-card, .card');
        if (!targets.length) return;

        targets.forEach((el, idx) => {
            el.classList.add('reveal');
            const delayClass = 'delay-' + ((idx % 4) + 1);
            el.classList.add(delayClass);
        });

        if (REDUCED_MOTION || typeof IntersectionObserver === 'undefined') {
            targets.forEach((el) => el.classList.add('is-visible'));
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.06 });

        targets.forEach((el) => observer.observe(el));
    }

    document.addEventListener('DOMContentLoaded', () => {
        initAccentToggle();
        initDrawerCloseControls();
        initScrollReveals();
    });
})(window);
