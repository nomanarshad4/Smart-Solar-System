/**
 * =============================================================================
 * VoltGrid — SpiralLabs Scroll Reveal & Clean Drawer Controls
 * File: /assets/js/motion.js
 * =============================================================================
 * Clean, zero-glitch UI motion matching https://spirallabsrevamp.vercel.app/.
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

    function scrambleText(el, targetText, totalFrames = 11, frameMs = 24) {
        if (!el || !targetText || REDUCED_MOTION) return;
        const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789/#_';
        let frame = 0;
        if (el._kprTimer) window.clearInterval(el._kprTimer);

        el._kprTimer = window.setInterval(() => {
            frame += 1;
            const locked = Math.floor((frame / totalFrames) * targetText.length);
            let out = '';
            for (let i = 0; i < targetText.length; i++) {
                if (targetText[i] === ' ') {
                    out += ' ';
                } else if (i < locked) {
                    out += targetText[i];
                } else {
                    out += chars[Math.floor(Math.random() * chars.length)];
                }
            }
            el.textContent = out;
            if (frame >= totalFrames) {
                window.clearInterval(el._kprTimer);
                el._kprTimer = null;
                el.textContent = targetText;
            }
        }, frameMs);
    }

    function triggerKprWipe(link) {
        if (!link || REDUCED_MOTION) return;
        const textEl = link.querySelector('.kpr-link-text');
        const tagEl = link.querySelector('.kpr-page-tag');
        const target = link.getAttribute('data-kpr-text') || '';
        const tagTarget = tagEl ? (tagEl.getAttribute('data-kpr-page') || tagEl.textContent || '') : '';

        if (link._kprWipeTimer) {
            window.clearTimeout(link._kprWipeTimer);
            link._kprWipeTimer = null;
        }

        link.classList.remove('is-wiping');
        void link.offsetWidth;
        link.classList.add('is-wiping');

        link._kprWipeTimer = window.setTimeout(() => {
            link.classList.remove('is-wiping');
            link._kprWipeTimer = null;
        }, 360);

        scrambleText(textEl, target, 12, 24);
        if (tagEl && tagTarget) {
            scrambleText(tagEl, tagTarget, 8, 22);
        }
    }

    function initKprDrawerMotion() {
        const sidebar = document.getElementById('appSidebar');
        if (!sidebar) return;
        const links = sidebar.querySelectorAll('.kpr-nav-link[data-kpr-text]');
        if (!links.length) return;

        let openTimers = [];

        function clearOpenTimers() {
            openTimers.forEach((id) => window.clearTimeout(id));
            openTimers = [];
        }

        links.forEach((link) => {
            link.addEventListener('mouseenter', () => triggerKprWipe(link));
        });

        let wasOpen = sidebar.classList.contains('open');
        const observer = new MutationObserver(() => {
            const isOpen = sidebar.classList.contains('open');
            if (isOpen && !wasOpen) {
                clearOpenTimers();
                links.forEach((link, idx) => {
                    const id = window.setTimeout(() => triggerKprWipe(link), 70 + idx * 48);
                    openTimers.push(id);
                });
            } else if (!isOpen && wasOpen) {
                clearOpenTimers();
            }
            wasOpen = isOpen;
        });
        observer.observe(sidebar, { attributes: true, attributeFilter: ['class'] });
    }

    function initKprTopNavMotion() {
        const navLinks = document.querySelectorAll('.sl-header-pill .sl-nav-link, .sl-header-pill .sl-cta-pill span:first-child');
        if (!navLinks.length) return;

        navLinks.forEach((el, idx) => {
            const original = (el.textContent || '').trim();
            if (!original) return;
            el.setAttribute('data-kpr-nav', original);

            const triggerEl = el.closest('a') || el;
            triggerEl.addEventListener('mouseenter', () => scrambleText(el, original));
            triggerEl.addEventListener('focus', () => scrambleText(el, original));

            // Subtle KPRverse boot decode on initial page load
            window.setTimeout(() => scrambleText(el, original), 80 + idx * 45);
        });
    }

    function initNeonSiteDropdown() {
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
                const label = opt.textContent || '';
                btn.setAttribute('data-kpr-site', label);
                btn.textContent = label;
                btn.addEventListener('mouseenter', () => scrambleText(btn, label));
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (select.value !== opt.value) {
                        select.value = opt.value;
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    syncFromSelect();
                    wrap.classList.remove('open');
                    if (rowEl) rowEl.classList.remove('is-menu-open');
                    trigger.setAttribute('aria-expanded', 'false');
                });
                menu.appendChild(btn);
            });
        }

        const rowEl = parent.closest('.kpr-row-compact');

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = !wrap.classList.contains('open');
            wrap.classList.toggle('open', willOpen);
            if (rowEl) rowEl.classList.toggle('is-menu-open', willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen) {
                const items = menu.querySelectorAll('.vg-site-option[data-kpr-site]');
                items.forEach((item, idx) => {
                    const target = item.getAttribute('data-kpr-site') || '';
                    window.setTimeout(() => scrambleText(item, target), 25 + idx * 35);
                });
            }
        });

        document.addEventListener('click', (e) => {
            if (!wrap.contains(e.target)) {
                wrap.classList.remove('open');
                if (rowEl) rowEl.classList.remove('is-menu-open');
                trigger.setAttribute('aria-expanded', 'false');
            }
        });

        select.addEventListener('change', syncFromSelect);

        const optObserver = new MutationObserver(syncFromSelect);
        optObserver.observe(select, { childList: true, subtree: true, attributes: true });

        syncFromSelect();
    }

    document.addEventListener('DOMContentLoaded', () => {
        initDrawerCloseControls();
        initKprDrawerMotion();
        initKprTopNavMotion();
        initNeonSiteDropdown();
        initScrollReveals();
    });
})(window);
