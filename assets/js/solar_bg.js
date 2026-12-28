/**
 * =============================================================================
 * VoltGrid — SolarSphere Atmospheric Alpine Mist & Sunlit Motes Canvas
 * File: /assets/js/solar_bg.js
 * =============================================================================
 * Renders a serene, organic atmospheric overlay over the misty alpine valley
 * backdrop:
 *   - Slow drifting translucent mountain fog & cloud ribbons
 *   - Gentle floating sunlit lime/ivory pollen & ambient light motes
 *   - Soft upper-sky diffused solar bloom
 *   - Automatic Light / Dark theme sync & prefers-reduced-motion support
 * =============================================================================
 */
(function () {
    'use strict';

    const canvas = document.getElementById('solarBgCanvas');
    if (!canvas) return;

    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const prefersReducedMotion = window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    let width = 0;
    let height = 0;
    let dpr = 1;
    let isDark = false;
    let mistClouds = [];
    let motes = [];
    let rafId = null;
    let startTime = performance.now();

    function getThemeDark() {
        return document.documentElement.getAttribute('data-theme') === 'dark';
    }

    function rand(seed) {
        const s = Math.sin(seed * 91.3458) * 47453.5453;
        return s - Math.floor(s);
    }

    function initParticles() {
        const cloudCount = width < 768 ? 5 : 8;
        mistClouds = [];
        for (let i = 0; i < cloudCount; i++) {
            mistClouds.push({
                x: rand(i + 1.1) * width,
                y: height * (0.12 + rand(i + 2.7) * 0.72),
                rx: width * (0.24 + rand(i + 3.9) * 0.24),
                ry: height * (0.09 + rand(i + 4.3) * 0.11),
                speed: 4 + rand(i + 5.7) * 8,
                phase: rand(i + 6.1) * Math.PI * 2,
                alpha: 0.08 + rand(i + 7.3) * 0.10
            });
        }

        const moteCount = width < 768 ? 26 : 48;
        motes = [];
        for (let i = 0; i < moteCount; i++) {
            motes.push({
                x: rand(i + 11.3) * width,
                y: rand(i + 17.9) * height,
                r: 1.2 + rand(i + 23.1) * 2.4,
                vx: (rand(i + 29.7) - 0.35) * 10,
                vy: -(4 + rand(i + 31.3) * 9),
                phase: rand(i + 37.9) * Math.PI * 2,
                limeTint: i % 3 === 0
            });
        }
    }

    function render(now) {
        const elapsed = (now - startTime) * 0.001;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, width, height);

        // 1. Soft upper-horizon solar atmospheric bloom
        const bloom = ctx.createRadialGradient(
            width * 0.52, height * 0.08, 0,
            width * 0.52, height * 0.08, Math.max(width, height) * 0.65
        );
        if (isDark) {
            bloom.addColorStop(0, 'rgba(196, 245, 44, 0.06)');
            bloom.addColorStop(0.5, 'rgba(52, 118, 72, 0.04)');
            bloom.addColorStop(1, 'rgba(0, 0, 0, 0)');
        } else {
            bloom.addColorStop(0, 'rgba(255, 255, 255, 0.42)');
            bloom.addColorStop(0.5, 'rgba(220, 240, 224, 0.14)');
            bloom.addColorStop(1, 'rgba(255, 255, 255, 0)');
        }
        ctx.fillStyle = bloom;
        ctx.fillRect(0, 0, width, height);

        // 2. Slow drifting alpine mist ribbons
        for (let i = 0; i < mistClouds.length; i++) {
            const c = mistClouds[i];
            const driftX = prefersReducedMotion ? 0 : ((elapsed * c.speed) % (width + c.rx * 2));
            let cx = (c.x + driftX) % (width + c.rx * 2) - c.rx;
            const cy = c.y + (prefersReducedMotion ? 0 : Math.sin(elapsed * 0.25 + c.phase) * 14);

            ctx.save();
            ctx.translate(cx, cy);
            ctx.scale(1, c.ry / Math.max(1, c.rx));
            const grad = ctx.createRadialGradient(0, 0, 0, 0, 0, c.rx);
            if (isDark) {
                grad.addColorStop(0, `rgba(175, 212, 184, ${(c.alpha * 0.55).toFixed(3)})`);
                grad.addColorStop(1, 'rgba(175, 212, 184, 0)');
            } else {
                grad.addColorStop(0, `rgba(255, 255, 255, ${(c.alpha * 1.45).toFixed(3)})`);
                grad.addColorStop(1, 'rgba(255, 255, 255, 0)');
            }
            ctx.fillStyle = grad;
            ctx.beginPath();
            ctx.arc(0, 0, c.rx, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }

        // 3. Gentle sunlit floating motes
        for (let i = 0; i < motes.length; i++) {
            const m = motes[i];
            const mx = ((m.x + (prefersReducedMotion ? 0 : elapsed * m.vx)) % width + width) % width;
            const my = ((m.y + (prefersReducedMotion ? 0 : elapsed * m.vy)) % height + height) % height;
            const twinkle = prefersReducedMotion ? 0.6 : (0.35 + 0.55 * Math.sin(elapsed * 1.3 + m.phase));

            ctx.globalAlpha = twinkle * (isDark ? 0.45 : 0.42);
            ctx.fillStyle = m.limeTint
                ? (isDark ? '#C4F52C' : '#84CC16')
                : (isDark ? '#E2F2E6' : '#FFFFFF');
            ctx.beginPath();
            ctx.arc(mx, my, m.r, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.globalAlpha = 1;

        if (!prefersReducedMotion) {
            rafId = requestAnimationFrame(render);
        }
    }

    function resize() {
        width = window.innerWidth;
        height = window.innerHeight;
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.floor(width * dpr);
        canvas.height = Math.floor(height * dpr);
        isDark = getThemeDark();
        initParticles();
        if (prefersReducedMotion) {
            render(performance.now());
        }
    }

    const observer = new MutationObserver(() => {
        const nextDark = getThemeDark();
        if (nextDark !== isDark) {
            isDark = nextDark;
            if (prefersReducedMotion) {
                render(performance.now());
            }
        }
    });
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

    let resizeTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(resize, 140);
    });

    resize();
    if (!prefersReducedMotion) {
        rafId = requestAnimationFrame(render);
    }
})();
