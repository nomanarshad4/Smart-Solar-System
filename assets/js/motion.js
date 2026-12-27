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

    /**
     * Renders a subtle, low-opacity animated VoltGrid scene in the background:
     * stylized retro-futuristic SCADA CRT monitors (sine wave, solar array,
     * battery telemetry) + drifting emerald/amber energy motes + soft parallax.
     */
    function initAmbientBackground() {
        const canvas = document.getElementById('vgAmbientCanvas');
        if (!canvas || !canvas.getContext) return;
        const ctx = canvas.getContext('2d');

        let W = window.innerWidth;
        let H = window.innerHeight;
        let dpr = Math.min(window.devicePixelRatio || 1, 2);
        let mouseX = 0;
        let mouseY = 0;
        let targetMouseX = 0;
        let targetMouseY = 0;

        const motes = [];
        for (let i = 0; i < 42; i++) {
            motes.push({
                x: Math.random(),
                y: Math.random(),
                r: 1.2 + Math.random() * 2.4,
                vx: (Math.random() - 0.5) * 0.00018,
                vy: -0.00012 - Math.random() * 0.00022,
                colorType: i % 3 === 0 ? 'amber' : (i % 5 === 0 ? 'grid' : 'solar'),
                alpha: 0.35 + Math.random() * 0.55
            });
        }

        function resize() {
            W = window.innerWidth;
            H = window.innerHeight;
            dpr = Math.min(window.devicePixelRatio || 1, 2);
            canvas.width = Math.round(W * dpr);
            canvas.height = Math.round(H * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        }

        resize();
        window.addEventListener('resize', resize);

        if (!REDUCED_MOTION) {
            window.addEventListener('mousemove', (e) => {
                targetMouseX = ((e.clientX / Math.max(1, W)) - 0.5) * 24;
                targetMouseY = ((e.clientY / Math.max(1, H)) - 0.5) * 16;
            });
        }

        function drawCRT(x, y, w, h, tilt, palette, t, mode) {
            ctx.save();
            ctx.translate(x + w * 0.5, y + h * 0.5);
            ctx.rotate(tilt);
            ctx.translate(-w * 0.5, -h * 0.5);

            // Outer retro CRT housing
            ctx.fillStyle = palette.housing;
            ctx.strokeStyle = palette.housingBorder;
            ctx.lineWidth = 1.6;
            ctx.beginPath();
            ctx.roundRect(0, 0, w, h, 14);
            ctx.fill();
            ctx.stroke();

            // Inner bezel + glowing screen
            const pad = Math.max(10, w * 0.075);
            const sw = w - pad * 2;
            const sh = h - pad * 2 - 10;
            ctx.fillStyle = palette.screen;
            ctx.strokeStyle = palette.screenBorder;
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            ctx.roundRect(pad, pad, sw, sh, 8);
            ctx.fill();
            ctx.stroke();

            // Screen telemetry content
            ctx.save();
            ctx.beginPath();
            ctx.roundRect(pad, pad, sw, sh, 8);
            ctx.clip();

            // Subtle CRT scanlines
            ctx.fillStyle = palette.scanline;
            for (let sy = pad; sy < pad + sh; sy += 4) {
                ctx.fillRect(pad, sy, sw, 1);
            }

            if (mode === 'wave') {
                // Live solar AC sine wave
                ctx.beginPath();
                for (let px = 0; px <= sw; px += 4) {
                    const norm = px / sw;
                    const wy = pad + sh * 0.52 + Math.sin(norm * Math.PI * 3.5 + t * 2.2) * (sh * 0.22);
                    if (px === 0) ctx.moveTo(pad + px, wy);
                    else ctx.lineTo(pad + px, wy);
                }
                ctx.strokeStyle = palette.solar;
                ctx.lineWidth = 2.4;
                ctx.stroke();
            } else if (mode === 'bars') {
                // Battery & tier load bars
                const bars = 6;
                const bw = (sw - 28) / bars;
                for (let b = 0; b < bars; b++) {
                    const bh = sh * (0.28 + 0.45 * (0.5 + 0.5 * Math.sin(t * 1.4 + b * 0.9)));
                    ctx.fillStyle = b < 2 ? palette.solar : (b < 4 ? palette.grid : palette.amber);
                    ctx.fillRect(pad + 14 + b * bw + 3, pad + sh - 14 - bh, Math.max(4, bw - 8), bh);
                }
            } else {
                // Stylized solar panel grid + sun arc
                const cols = 4;
                const rows = 3;
                const cw = (sw - 28) / cols;
                const ch = (sh * 0.52) / rows;
                ctx.strokeStyle = palette.grid;
                ctx.lineWidth = 1.2;
                for (let r = 0; r < rows; r++) {
                    for (let c = 0; c < cols; c++) {
                        ctx.strokeRect(pad + 14 + c * cw, pad + sh * 0.36 + r * ch, cw - 3, ch - 3);
                    }
                }
                ctx.beginPath();
                ctx.arc(pad + sw * 0.72, pad + sh * 0.24, Math.min(sw, sh) * 0.11, 0, Math.PI * 2);
                ctx.fillStyle = palette.amber;
                ctx.fill();
            }

            ctx.restore();

            // CRT power LED & vent slots
            ctx.fillStyle = palette.solar;
            ctx.beginPath();
            ctx.arc(w - pad - 8, h - 8, 2.5, 0, Math.PI * 2);
            ctx.fill();

            ctx.restore();
        }

        function render(now) {
            const t = now * 0.001;
            const dark = document.documentElement.getAttribute('data-theme') !== 'light';

            mouseX += (targetMouseX - mouseX) * 0.05;
            mouseY += (targetMouseY - mouseY) * 0.05;

            const P = dark
                ? {
                    gridLine: 'rgba(148, 163, 184, 0.14)',
                    housing: 'rgba(15, 23, 42, 0.88)',
                    housingBorder: 'rgba(148, 163, 184, 0.34)',
                    screen: 'rgba(5, 10, 18, 0.94)',
                    screenBorder: 'rgba(16, 185, 129, 0.42)',
                    scanline: 'rgba(255, 255, 255, 0.04)',
                    solar: '#10B981',
                    amber: '#F59E0B',
                    grid: '#38BDF8'
                }
                : {
                    gridLine: 'rgba(51, 65, 85, 0.12)',
                    housing: 'rgba(203, 213, 225, 0.75)',
                    housingBorder: 'rgba(51, 65, 85, 0.32)',
                    screen: 'rgba(15, 23, 42, 0.82)',
                    screenBorder: 'rgba(5, 150, 105, 0.45)',
                    scanline: 'rgba(255, 255, 255, 0.05)',
                    solar: '#10B981',
                    amber: '#F59E0B',
                    grid: '#38BDF8'
                };

            ctx.clearRect(0, 0, W, H);

            // Architectural perspective grid lines
            ctx.strokeStyle = P.gridLine;
            ctx.lineWidth = 1;
            const spacing = 64;
            for (let gx = (mouseX % spacing); gx < W; gx += spacing) {
                ctx.beginPath();
                ctx.moveTo(gx, 0);
                ctx.lineTo(gx, H);
                ctx.stroke();
            }
            for (let gy = (mouseY % spacing); gy < H; gy += spacing) {
                ctx.beginPath();
                ctx.moveTo(0, gy);
                ctx.lineTo(W, gy);
                ctx.stroke();
            }

            // Clustered retro-futuristic SCADA CRT monitors (inspired by reference)
            const baseScale = Math.min(1.15, Math.max(0.65, W / 1280));
            drawCRT(
                W * 0.05 + mouseX * 0.5,
                H * 0.56 + mouseY * 0.5,
                210 * baseScale,
                156 * baseScale,
                -0.06,
                P,
                t,
                'solar'
            );
            drawCRT(
                W * 0.72 + mouseX * 0.9,
                H * 0.14 + mouseY * 0.7,
                235 * baseScale,
                172 * baseScale,
                0.05,
                P,
                t,
                'wave'
            );
            drawCRT(
                W * 0.76 + mouseX * 0.6,
                H * 0.58 + mouseY * 0.8,
                195 * baseScale,
                148 * baseScale,
                -0.04,
                P,
                t,
                'bars'
            );

            // Floating solar/battery energy motes
            motes.forEach((m) => {
                if (!REDUCED_MOTION) {
                    m.x += m.vx;
                    m.y += m.vy;
                    if (m.y < -0.02) { m.y = 1.02; m.x = Math.random(); }
                    if (m.x < -0.02) m.x = 1.02;
                    if (m.x > 1.02) m.x = -0.02;
                }
                const cx = m.x * W + mouseX * 0.35;
                const cy = m.y * H + mouseY * 0.35;
                ctx.save();
                ctx.globalAlpha = m.alpha;
                ctx.fillStyle = P[m.colorType];
                ctx.beginPath();
                ctx.arc(cx, cy, m.r, 0, Math.PI * 2);
                ctx.fill();
                ctx.restore();
            });

            if (!REDUCED_MOTION) {
                window.requestAnimationFrame(render);
            }
        }

        if (REDUCED_MOTION) {
            render(0);
        } else {
            window.requestAnimationFrame(render);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        initBootLoader();
        initDrawerEnhancements();
        initScrambleLinks();
        initStaggerReveals();
        initAmbientBackground();
    });
})(window);
