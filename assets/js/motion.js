/**
 * =============================================================================
 * VoltGrid — SolarSphere Organic Parallax, Scroll Reveals & Glass UI Motion
 * File: /assets/js/motion.js
 * =============================================================================
 * Smooth, architectural, zero-glitch UI motion tailored to the SolarSphere
 * Alpine Eco-Glass theme:
 *   - Mouse-tracked layered parallax on the Hero valley image & SOLAR watermark
 *   - Scroll-elevated floating pill navbar
 *   - Staggered glassmorphic scroll reveal animations
 *   - Accessible slide-over drawer close & Escape handling
 *   - Custom glassmorphic active-site dropdown synced with #globalSiteSelect
 * =============================================================================
 */

(function (window) {
    'use strict';

    const REDUCED_MOTION = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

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

    function initScrollHeaderElevation() {
        const pill = document.querySelector('.sl-header-pill');
        if (!pill) return;

        function update() {
            pill.classList.toggle('is-scrolled', window.scrollY > 18);
        }

        update();
        window.addEventListener('scroll', update, { passive: true });
    }

    function initHeroParallax() {
        if (REDUCED_MOTION) return;
        const hero = document.getElementById('solarHeroStage');
        const bgLayer = document.getElementById('heroParallaxBg');
        const textLayer = document.getElementById('heroParallaxText');
        if (!hero || !bgLayer) return;

        let targetX = 0;
        let targetY = 0;
        let curX = 0;
        let curY = 0;
        let raf = null;

        function animate() {
            curX += (targetX - curX) * 0.08;
            curY += (targetY - curY) * 0.08;

            bgLayer.style.transform = `translate3d(${(curX * -12).toFixed(2)}px, ${(curY * -8).toFixed(2)}px, 0)`;
            if (textLayer) {
                textLayer.style.transform = `translate3d(${(curX * 14).toFixed(2)}px, ${(curY * 7).toFixed(2)}px, 0)`;
            }

            if (Math.abs(targetX - curX) > 0.002 || Math.abs(targetY - curY) > 0.002) {
                raf = window.requestAnimationFrame(animate);
            } else {
                raf = null;
            }
        }

        hero.addEventListener('mousemove', (e) => {
            const rect = hero.getBoundingClientRect();
            targetX = ((e.clientX - rect.left) / Math.max(1, rect.width) - 0.5) * 2;
            targetY = ((e.clientY - rect.top) / Math.max(1, rect.height) - 0.5) * 2;
            if (!raf) raf = window.requestAnimationFrame(animate);
        }, { passive: true });

        hero.addEventListener('mouseleave', () => {
            targetX = 0;
            targetY = 0;
            if (!raf) raf = window.requestAnimationFrame(animate);
        });
    }

    function initScrollReveals() {
        const targets = document.querySelectorAll('.ss-hero-stage, .page-header, .status-banner, .stat-card, .card');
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
        }, { threshold: 0.05 });

        targets.forEach((el) => observer.observe(el));
    }

    function initGlassSiteDropdown() {
        const select = document.getElementById('globalSiteSelect');
        if (!select || select.dataset.vgEnhanced === '1') return;
        select.dataset.vgEnhanced = '1';

        const parent = select.parentElement;
        if (!parent) return;

        select.classList.add('vg-native-select-hidden');

        const wrap = document.createElement('div');
        wrap.className = 'vg-site-dropdown';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'vg-site-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const labelSpan = document.createElement('span');
        labelSpan.className = 'vg-site-trigger-label';
        trigger.appendChild(labelSpan);

        const chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        chevron.setAttribute('class', 'vg-site-chevron');
        chevron.setAttribute('width', '14');
        chevron.setAttribute('height', '14');
        chevron.setAttribute('viewBox', '0 0 24 24');
        chevron.setAttribute('fill', 'none');
        chevron.setAttribute('stroke', 'currentColor');
        chevron.setAttribute('stroke-width', '2.2');
        chevron.setAttribute('stroke-linecap', 'round');
        chevron.setAttribute('stroke-linejoin', 'round');
        const poly = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
        poly.setAttribute('points', '6 9 12 15 18 9');
        chevron.appendChild(poly);
        trigger.appendChild(chevron);

        const menu = document.createElement('div');
        menu.className = 'vg-site-menu';
        menu.setAttribute('role', 'listbox');

        wrap.appendChild(trigger);
        wrap.appendChild(menu);
        parent.appendChild(wrap);

        function syncFromSelect() {
            menu.innerHTML = '';
            const opts = Array.from(select.options);
            const selectedOpt = opts.find((o) => o.value === select.value) || opts[0];
            labelSpan.textContent = selectedOpt ? selectedOpt.textContent : 'Select site';

            opts.forEach((opt) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'vg-site-option' + (opt.value === select.value ? ' is-selected' : '');
                btn.setAttribute('role', 'option');
                btn.setAttribute('aria-selected', opt.value === select.value ? 'true' : 'false');
                btn.textContent = opt.textContent || '';
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (select.value !== opt.value) {
                        select.value = opt.value;
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    syncFromSelect();
                    wrap.classList.remove('open');
                    trigger.setAttribute('aria-expanded', 'false');
                });
                menu.appendChild(btn);
            });
        }

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = !wrap.classList.contains('open');
            wrap.classList.toggle('open', willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });

        document.addEventListener('click', (e) => {
            if (!wrap.contains(e.target)) {
                wrap.classList.remove('open');
                trigger.setAttribute('aria-expanded', 'false');
            }
        });

        select.addEventListener('change', syncFromSelect);

        const optObserver = new MutationObserver(syncFromSelect);
        optObserver.observe(select, { childList: true, subtree: true, attributes: true });

        syncFromSelect();
    }

    function initNeonSelectDropdowns() {
        const selects = document.querySelectorAll('select.form-select:not(#globalSiteSelect)');
        if (!selects.length) return;

        const allWraps = [];

        function closeAll(except) {
            allWraps.forEach((w) => {
                if (w !== except) {
                    w.classList.remove('open');
                    const trig = w.querySelector('.vg-select-trigger');
                    if (trig) trig.setAttribute('aria-expanded', 'false');
                }
            });
        }

        selects.forEach((select) => {
            if (select.dataset.vgSelectEnhanced === '1') return;
            select.dataset.vgSelectEnhanced = '1';

            const parent = select.parentElement;
            if (!parent) return;

            const isPill = !!select.closest('.filter-bar');
            const isInlineAuto = select.style.width === 'auto' || select.classList.contains('form-select-sm');

            const wrap = document.createElement('div');
            wrap.className = 'vg-select-wrap' + (isPill ? ' is-pill' : '') + (isInlineAuto ? ' is-auto' : '');
            if (select.style.minWidth) wrap.style.minWidth = select.style.minWidth;
            if (select.style.maxWidth) wrap.style.maxWidth = select.style.maxWidth;

            parent.insertBefore(wrap, select);
            wrap.appendChild(select);
            select.classList.add('vg-native-select-hidden');

            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'vg-select-trigger';
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');

            const labelSpan = document.createElement('span');
            labelSpan.className = 'vg-select-label';
            trigger.appendChild(labelSpan);

            const chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            chevron.setAttribute('class', 'vg-select-chevron');
            chevron.setAttribute('width', '15');
            chevron.setAttribute('height', '15');
            chevron.setAttribute('viewBox', '0 0 24 24');
            chevron.setAttribute('fill', 'none');
            chevron.setAttribute('stroke', 'currentColor');
            chevron.setAttribute('stroke-width', '2.2');
            chevron.setAttribute('stroke-linecap', 'round');
            chevron.setAttribute('stroke-linejoin', 'round');
            const poly = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
            poly.setAttribute('points', '6 9 12 15 18 9');
            chevron.appendChild(poly);
            trigger.appendChild(chevron);

            const menu = document.createElement('div');
            menu.className = 'vg-select-menu';
            menu.setAttribute('role', 'listbox');

            wrap.appendChild(trigger);
            wrap.appendChild(menu);
            allWraps.push(wrap);

            function syncOptions() {
                menu.innerHTML = '';
                const opts = Array.from(select.options);
                const selectedOpt = opts.find((o) => o.value === select.value) || opts[0];
                labelSpan.textContent = selectedOpt ? selectedOpt.textContent : '';

                opts.forEach((opt) => {
                    const item = document.createElement('button');
                    item.type = 'button';
                    const isSel = opt.value === select.value;
                    item.className = 'vg-select-option' + (isSel ? ' is-selected' : '');
                    item.setAttribute('role', 'option');
                    item.setAttribute('aria-selected', isSel ? 'true' : 'false');
                    item.textContent = opt.textContent || '';
                    item.addEventListener('click', (e) => {
                        e.stopPropagation();
                        if (select.value !== opt.value) {
                            select.value = opt.value;
                            select.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                        syncOptions();
                        closeAll(null);
                    });
                    menu.appendChild(item);
                });
            }

            trigger.addEventListener('click', (e) => {
                e.stopPropagation();
                const willOpen = !wrap.classList.contains('open');
                closeAll(willOpen ? wrap : null);
                wrap.classList.toggle('open', willOpen);
                trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                if (willOpen) syncOptions();
            });

            select.addEventListener('change', syncOptions);

            const obs = new MutationObserver(syncOptions);
            obs.observe(select, { childList: true, subtree: true, attributes: true });

            syncOptions();
        });

        document.addEventListener('click', () => closeAll(null));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeAll(null);
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initScrollHeaderElevation();
        initHeroParallax();
        initNeonSelectDropdowns();
        initScrollReveals();
    });
})(window);
