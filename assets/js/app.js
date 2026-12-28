/**
 * =============================================================================
 * VoltGrid — Shared Multi-Page App Shell, State Store & Live Balance Engine
 * File: /assets/js/app.js
 * =============================================================================
 * Provides:
 *   - Light/Dark mode switcher synced with localStorage & Canvas re-render
 *   - Mobile sidebar slide-over menu
 *   - Global active site selector persisted across all 6 pages
 *   - Shared CSRF token bootstrap + retry-safe JSON AJAX helpers
 *   - Live simulation controller for Home Overview (index.php) & Simulator (simulator.php)
 * =============================================================================
 */

(function (window, $) {
    'use strict';

    const FALLBACK_PRESET = {
        id: 1,
        slug: 'residential-solar-home',
        name: 'Residential Solar Home (Demo)',
        category: 'residential',
        solar_capacity_w: 5000,
        solar_capacity_kw: 5.0,
        battery_capacity_wh: 5120,
        battery_kwh: 5.12,
        default_battery_soc: 75,
        min_reserve_soc: 20,
        reserve_floor_pct: 20,
        grid_max_import_w: 5000,
        tariff_summary: {
            provider_name: 'IESCO / LESCO Domestic TOU',
            tariff_code: 'A-1b-TOU',
            peak_start_hour: 18,
            peak_end_hour: 22,
            peak_rate_pkr: 55.50,
            offpeak_rate_pkr: 43.20,
            export_credit_pkr: 22.00
        },
        appliances: [
            { id: 1, name: 'Wi-Fi Router & Fiber Internet', room: 'Living Room', watts: 20, priority_tier: 1, default_on: true, user_enabled: true },
            { id: 2, name: 'Home LED Lights (8 Bulbs)', room: 'Whole Home', watts: 120, priority_tier: 1, default_on: true, user_enabled: true },
            { id: 3, name: '2 Inverter Ceiling Fans', room: 'Bedrooms', watts: 90, priority_tier: 1, default_on: true, user_enabled: true },
            { id: 4, name: 'Inverter Refrigerator', room: 'Kitchen', watts: 180, priority_tier: 1, default_on: true, user_enabled: true },
            { id: 5, name: 'Home Office Laptop & Monitor', room: 'Study Room', watts: 110, priority_tier: 2, default_on: true, user_enabled: true },
            { id: 6, name: 'Water Motor Pump (1 HP)', room: 'Utility Area', watts: 750, priority_tier: 2, default_on: false, user_enabled: false },
            { id: 7, name: '1.5-Ton Inverter AC (Lounge)', room: 'Living Room', watts: 1350, priority_tier: 3, default_on: true, user_enabled: true }
        ]
    };

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function priorityMeta(tier) {
        if (tier === 1) return { label: 'Must Stay On', cls: 'pill-solar' };
        if (tier === 2) return { label: 'Important', cls: 'pill-grid' };
        return { label: 'Can Pause', cls: 'pill-battery' };
    }

    const VoltGridApp = {
        page: 'home',
        csrfToken: '',
        presets: [],
        currentPreset: null,
        appliances: [],
        lastBalanceResult: null,
        debounceTimer: null,
        activeBalanceXhr: null,
        requestSeq: 0,

        // Shared simulator parameters (persisted in sessionStorage so Home & Simulator stay in sync)
        simState: {
            cloud_cover_pct: 15,
            battery_soc_pct: 78,
            grid_available: true,
            is_peak_hour: false
        },

        escapeHtml: escapeHtml,
        priorityMeta: priorityMeta,

        init() {
            this.page = $('body').data('page') || 'home';
            this.loadSavedSimState();
            this.initThemeToggle();
            this.initMobileDrawer();
            this.bindGlobalEvents();

            if ($('#microgridCanvas').length && window.VoltGridCanvas) {
                window.VoltGridCanvas.updateState({
                    cloudCoverPct: Number(this.simState.cloud_cover_pct),
                    liveSolarWatts: Math.round(5000 * (1 - Number(this.simState.cloud_cover_pct) / 100)),
                    batterySocPct: Number(this.simState.battery_soc_pct),
                    gridAvailable: !!this.simState.grid_available,
                    isPeakHour: !!this.simState.is_peak_hour
                });
                window.VoltGridCanvas.init('microgridCanvas');
            }

            if ($('#cloudSlider').length) {
                $('#cloudSlider').val(this.simState.cloud_cover_pct);
                $('#socSlider').val(this.simState.battery_soc_pct);
                $('#gridToggle').prop('checked', this.simState.grid_available);
                $('#peakToggle').prop('checked', this.simState.is_peak_hour);
                $('#cloudValBadge').text(Number(this.simState.cloud_cover_pct) + '%');
                $('#socValBadge').text(Number(this.simState.battery_soc_pct) + '%');
            }

            this.fetchCsrfToken().always(() => {
                this.loadPresets();
            });
        },

        loadSavedSimState() {
            try {
                const raw = window.sessionStorage.getItem('voltgrid_sim_state');
                if (raw) {
                    const parsed = JSON.parse(raw);
                    if (parsed && typeof parsed === 'object') {
                        this.simState = Object.assign(this.simState, parsed);
                    }
                }
            } catch (e) { /* noop */ }
        },

        saveSimState() {
            try {
                window.sessionStorage.setItem('voltgrid_sim_state', JSON.stringify(this.simState));
            } catch (e) { /* noop */ }
        },

        getSavedSiteId() {
            try {
                return parseInt(window.localStorage.getItem('voltgrid_site_id') || '1', 10) || 1;
            } catch (e) {
                return 1;
            }
        },

        setSavedSiteId(id) {
            try {
                window.localStorage.setItem('voltgrid_site_id', String(id));
            } catch (e) { /* noop */ }
        },

        initThemeToggle() {
            const syncLabel = () => {
                const dark = document.documentElement.getAttribute('data-theme') === 'dark';
                const label = dark ? 'Dark Mode' : 'Light Mode';
                $('#themeToggleText').text(label);
                $('#headerThemeToggleText').text(label);
                $('#themeToggleBtn, #headerThemeToggleBtn')
                    .attr('aria-pressed', dark ? 'true' : 'false')
                    .attr('title', dark ? 'Switch to Light Mode' : 'Switch to Dark Mode');
            };
            syncLabel();

            $('#themeToggleBtn, #headerThemeToggleBtn').on('click', () => {
                const current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
                const next = current === 'dark' ? 'light' : 'dark';
                document.documentElement.setAttribute('data-theme', next);
                try {
                    window.localStorage.setItem('voltgrid_theme', next);
                } catch (e) { /* noop */ }
                syncLabel();

                // Re-render any HTML5 Canvas elements immediately in the new palette
                if (window.VoltGridCanvas && window.VoltGridCanvas.canvas) {
                    window.VoltGridCanvas.render();
                }
                $(document).trigger('voltgrid:themechange', [next]);
            });
        },

        initMobileDrawer() {
            const close = () => {
                $('#appSidebar').removeClass('open');
                $('#sidebarBackdrop').removeClass('open');
            };
            $('#mobileMenuBtn').on('click', () => {
                $('#appSidebar').toggleClass('open');
                $('#sidebarBackdrop').toggleClass('open');
            });
            $('#sidebarBackdrop').on('click', close);
        },

        bindGlobalEvents() {
            const self = this;

            $('#globalNoticeClose').on('click', () => {
                $('#globalNotice').addClass('hidden');
            });

            // Global Site Switcher (in sidebar + synced with Simulator dropdown if present)
            $('#globalSiteSelect').on('change', function () {
                const id = parseInt($(this).val(), 10);
                self.selectPreset(id);
            });

            $('#simPresetSelect').on('change', function () {
                const id = parseInt($(this).val(), 10);
                self.selectPreset(id);
            });

            // Sidebar Logout
            $('#sidebarLogoutBtn').on('click', () => {
                this.postJson('api/auth.php', { action: 'logout' }).done(() => {
                    window.location.href = 'login.php';
                });
            });

            // Simulator Sliders (only present on simulator.php)
            $('#cloudSlider').on('input', function () {
                self.simState.cloud_cover_pct = Number($(this).val()) || 0;
                self.saveSimState();
                self.updateSimulatorLabels();
                self.scheduleBalance(100);
            });

            $('#socSlider').on('input', function () {
                self.simState.battery_soc_pct = Number($(this).val()) || 0;
                self.saveSimState();
                self.updateSimulatorLabels();
                self.scheduleBalance(100);
            });

            $('#gridToggle').on('change', function () {
                self.simState.grid_available = $(this).is(':checked');
                self.saveSimState();
                self.updateSimulatorLabels();
                self.runBalance({ immediate: true });
            });

            $('#peakToggle').on('change', function () {
                self.simState.is_peak_hour = $(this).is(':checked');
                self.saveSimState();
                self.updateSimulatorLabels();
                self.runBalance({ immediate: true });
            });

            $(document).on('click', '.js-scenario-btn', function () {
                self.applyScenario($(this).data('scenario'));
            });

            // Home & Simulator quick appliance toggles
            $(document).on('change', '.js-live-app-toggle', function () {
                const id = parseInt($(this).data('id'), 10);
                const checked = $(this).is(':checked');
                const found = self.appliances.find((a) => a.id === id);
                if (found) {
                    found.user_enabled = checked;
                    self.runBalance({ immediate: true });
                }
            });
        },

        showNotice(title, message, type) {
            const $box = $('#globalNotice');
            if (!$box.length) return;
            $box.removeClass('notice-error notice-success hidden');
            if (type === 'error') $box.addClass('notice-error');
            if (type === 'success') $box.addClass('notice-success');
            $('#globalNoticeTitle').text(title);
            $('#globalNoticeMsg').text(message);
        },

        fetchCsrfToken() {
            return $.ajax({
                url: 'api/csrf.php',
                method: 'GET',
                dataType: 'json',
                cache: false
            }).done((res) => {
                if (res && res.ok && res.csrf_token) {
                    this.csrfToken = res.csrf_token;
                    $.ajaxSetup({ headers: { 'X-CSRF-Token': this.csrfToken } });
                }
            });
        },

        /**
         * Shared CSRF-protected POST helper with automatic one-time retry on 403.
         */
        postJson(url, payload, isRetry) {
            const dfd = $.Deferred();
            $.ajax({
                url: url,
                method: 'POST',
                contentType: 'application/json; charset=utf-8',
                dataType: 'json',
                headers: { 'X-CSRF-Token': this.csrfToken },
                data: JSON.stringify(payload || {})
            }).done((res) => {
                dfd.resolve(res);
            }).fail((xhr, status) => {
                if (xhr.status === 403 && !isRetry) {
                    this.fetchCsrfToken().done(() => {
                        this.postJson(url, payload, true).done(dfd.resolve).fail(dfd.reject);
                    }).fail(() => dfd.reject(xhr, status));
                    return;
                }
                dfd.reject(xhr, status);
            });
            return dfd.promise();
        },

        loadPresets() {
            $.ajax({
                url: 'api/presets.php',
                method: 'GET',
                dataType: 'json',
                cache: false
            }).done((res) => {
                if (res && res.ok && Array.isArray(res.presets) && res.presets.length) {
                    this.presets = res.presets;
                } else {
                    this.presets = [FALLBACK_PRESET];
                }
            }).fail(() => {
                this.presets = [FALLBACK_PRESET];
            }).always(() => {
                this.populateSiteSelectors();
                const savedId = this.getSavedSiteId();
                const exists = this.presets.some((p) => p.id === savedId);
                this.selectPreset(exists ? savedId : this.presets[0].id);
            });
        },

        populateSiteSelectors() {
            ['#globalSiteSelect', '#simPresetSelect'].forEach((sel) => {
                const $el = $(sel);
                if (!$el.length) return;
                $el.empty();
                this.presets.forEach((p) => {
                    $('<option>', { value: p.id, text: p.name }).appendTo($el);
                });
            });
        },

        selectPreset(presetId) {
            const preset = this.presets.find((p) => p.id === presetId) || this.presets[0];
            if (!preset) return;

            this.currentPreset = preset;
            this.setSavedSiteId(preset.id);

            $('#globalSiteSelect').val(String(preset.id));
            $('#simPresetSelect').val(String(preset.id));

            this.appliances = (preset.appliances || []).map((a) => ({
                id: a.id,
                name: a.name,
                room: a.room || a.category || 'General',
                watts: Number(a.watts != null ? a.watts : a.wattage_w) || 0,
                priority_tier: Number(a.priority_tier) || 3,
                user_enabled: a.user_enabled != null ? !!a.user_enabled : !!a.default_on
            }));

            // Sync Simulator controls if on simulator.php
            if ($('#cloudSlider').length) {
                $('#cloudSlider').val(this.simState.cloud_cover_pct);
                $('#socSlider').val(this.simState.battery_soc_pct);
                $('#gridToggle').prop('checked', this.simState.grid_available);
                $('#peakToggle').prop('checked', this.simState.is_peak_hour);
                this.updateSimulatorLabels();
            }

            // Immediately keep diagram cloud % & hardware specs in sync with slider before AJAX finishes
            if (window.VoltGridCanvas && window.VoltGridCanvas.canvas) {
                const pvKw = Number(preset.solar_capacity_kw || ((preset.solar_capacity_w || 5000) / 1000)) || 5.0;
                const cloud = Number(this.simState.cloud_cover_pct);
                window.VoltGridCanvas.updateState({
                    solarCapacityKw: pvKw,
                    cloudCoverPct: cloud,
                    liveSolarWatts: Math.round(pvKw * 1000 * (1 - cloud / 100)),
                    batterySocPct: Number(this.simState.battery_soc_pct),
                    reserveFloorPct: Number(preset.reserve_floor_pct || preset.min_reserve_soc || 20),
                    gridAvailable: !!this.simState.grid_available,
                    isPeakHour: !!this.simState.is_peak_hour
                });
                window.VoltGridCanvas.render();
            }

            this.renderPageApplianceLists();

            // Run live balance on pages that show live flow/telemetry (and silently for assistant context)
            this.runBalance({ immediate: true });

            // Notify page-specific scripts (appliances.php, schedules.php, analytics.php, settings.php)
            $(document).trigger('voltgrid:presetready', [preset]);
        },

        updateSimulatorLabels() {
            if (!this.currentPreset) return;
            const p = this.currentPreset;
            const ts = p.tariff_summary || {};
            const cloud = Number(this.simState.cloud_cover_pct);
            const soc = Number(this.simState.battery_soc_pct);
            const floor = Number(p.reserve_floor_pct || p.min_reserve_soc || 20);
            const pvW = Number(p.solar_capacity_w || (p.solar_capacity_kw * 1000)) || 5000;
            const battWh = Number(p.battery_capacity_wh || (p.battery_kwh * 1000)) || 5120;

            $('#cloudValBadge').text(cloud + '%');
            $('#cloudSolarHint').text('Est. Solar: ' + Math.round(pvW * (1 - cloud / 100)).toLocaleString() + ' W');

            $('#socValBadge').text(soc + '%');
            $('#socReserveHint').text('Protected reserve floor: ' + floor + '%');
            const usable = soc > floor ? Math.round(battWh * ((soc - floor) / 100)) : 0;
            $('#socUsableHint').text('Usable backup: ' + (usable / 1000).toFixed(2) + ' kWh');

            const gridOn = !!this.simState.grid_available;
            $('#simGridCard').toggleClass('is-outage', !gridOn);
            $('#simGridLabel').text(gridOn ? 'Grid Online' : 'Grid Outage');
            $('#simGridDesc').text(gridOn ? 'Connected to local utility power' : 'Simulating utility load-shedding');

            const isPeak = !!this.simState.is_peak_hour;
            $('#simPeakCard').toggleClass('is-peak', isPeak);
            $('#simPeakLabel').text(isPeak ? 'Peak Hours (6–10 PM)' : 'Off-Peak Hours');
            $('#simPeakDesc').text(
                isPeak
                    ? 'PKR ' + Number(ts.peak_rate_pkr || 55.5).toFixed(2) + '/kWh · Can-Pause loads protected'
                    : 'PKR ' + Number(ts.offpeak_rate_pkr || 43.2).toFixed(2) + '/kWh · Standard rate'
            );
        },

        applyScenario(name) {
            const floor = this.currentPreset ? (this.currentPreset.reserve_floor_pct || 20) : 20;
            if (name === 'midday') {
                this.simState = { cloud_cover_pct: 10, battery_soc_pct: 82, grid_available: true, is_peak_hour: false };
            } else if (name === 'peak') {
                this.simState = { cloud_cover_pct: 95, battery_soc_pct: 42, grid_available: true, is_peak_hour: true };
            } else if (name === 'outage') {
                this.simState = { cloud_cover_pct: 35, battery_soc_pct: 68, grid_available: false, is_peak_hour: true };
            } else if (name === 'lowbatt') {
                this.simState = { cloud_cover_pct: 95, battery_soc_pct: Math.max(8, floor - 2), grid_available: false, is_peak_hour: true };
            }
            this.saveSimState();

            if ($('#cloudSlider').length) {
                $('#cloudSlider').val(this.simState.cloud_cover_pct);
                $('#socSlider').val(this.simState.battery_soc_pct);
                $('#gridToggle').prop('checked', this.simState.grid_available);
                $('#peakToggle').prop('checked', this.simState.is_peak_hour);
                this.updateSimulatorLabels();
            }
            this.runBalance({ immediate: true });
        },

        renderPageApplianceLists() {
            // Home Overview: compact quick-toggle list of top active/important appliances
            const $homeList = $('#homeQuickAppliances');
            if ($homeList.length) {
                $homeList.empty();
                const subset = this.appliances.slice(0, 6);
                subset.forEach((a) => $homeList.append(this.buildApplianceRowHtml(a, false)));
            }

            // Simulator Page: full appliance matrix grouped by friendly tiers
            if ($('#simTier1List').length) {
                const boxes = {
                    1: $('#simTier1List').empty(),
                    2: $('#simTier2List').empty(),
                    3: $('#simTier3List').empty()
                };
                this.appliances.forEach((a) => {
                    const t = [1, 2, 3].includes(a.priority_tier) ? a.priority_tier : 3;
                    boxes[t].append(this.buildApplianceRowHtml(a, true));
                });
            }
        },

        buildApplianceRowHtml(app, showReason) {
            const pm = priorityMeta(app.priority_tier);
            return `
                <div class="appliance-item" id="live-app-${app.id}">
                    <div class="appliance-left">
                        <label class="toggle-switch" aria-label="Toggle ${escapeHtml(app.name)}">
                            <input type="checkbox" class="js-live-app-toggle" data-id="${app.id}" ${app.user_enabled ? 'checked' : ''}>
                            <span class="toggle-track"></span>
                        </label>
                        <div class="appliance-text">
                            <div class="appliance-name">${escapeHtml(app.name)}</div>
                            <div class="appliance-sub">
                                <span>${escapeHtml(app.room)}</span>
                                <span>&middot;</span>
                                <span class="pill ${pm.cls}">${pm.label}</span>
                            </div>
                            ${showReason ? `<div class="appliance-reason" id="live-reason-${app.id}">Ready</div>` : ''}
                        </div>
                    </div>
                    <div class="appliance-right">
                        <span class="watt-label">${Math.round(app.watts).toLocaleString()} W</span>
                        <span class="pill" id="live-status-${app.id}">Checking...</span>
                    </div>
                </div>
            `;
        },

        scheduleBalance(delayMs) {
            if (this.debounceTimer) window.clearTimeout(this.debounceTimer);
            this.debounceTimer = window.setTimeout(() => this.runBalance({ immediate: true }), delayMs || 100);
        },

        runBalance(options, isRetry) {
            if (!this.currentPreset) return;
            const opts = options || {};

            if (this.debounceTimer) {
                window.clearTimeout(this.debounceTimer);
                this.debounceTimer = null;
            }
            if (this.activeBalanceXhr && this.activeBalanceXhr.readyState !== 4) {
                this.activeBalanceXhr.abort();
            }

            const p = this.currentPreset;
            const ts = p.tariff_summary || {};
            const s = this.simState;

            const payload = {
                preset_id: p.id,
                simulated_hour: s.is_peak_hour ? 19 : 13,
                solar_capacity_kw: Number(p.solar_capacity_kw || (p.solar_capacity_w / 1000)) || 5.0,
                cloud_cover_pct: Number(s.cloud_cover_pct),
                battery_kwh: Number(p.battery_kwh || (p.battery_capacity_wh / 1000)) || 5.12,
                battery_soc_pct: Number(s.battery_soc_pct),
                reserve_floor_pct: Number(p.reserve_floor_pct || p.min_reserve_soc || 20),
                grid_available: !!s.grid_available,
                is_peak_hour: !!s.is_peak_hour,
                peak_rate_pkr: Number(ts.peak_rate_pkr || 55.50),
                offpeak_rate_pkr: Number(ts.offpeak_rate_pkr || 43.20),
                export_rate_pkr: Number(ts.export_credit_pkr || 22.00),
                grid_max_import_w: Number(p.grid_max_import_w || 10000000),
                force_log: !!opts.forceLog,
                appliances: this.appliances.map((a) => ({
                    id: a.id,
                    name: a.name,
                    watts: a.watts,
                    priority_tier: a.priority_tier,
                    user_enabled: a.user_enabled
                }))
            };

            const seq = ++this.requestSeq;

            this.activeBalanceXhr = $.ajax({
                url: 'api/balance.php',
                method: 'POST',
                contentType: 'application/json; charset=utf-8',
                dataType: 'json',
                headers: { 'X-CSRF-Token': this.csrfToken },
                data: JSON.stringify(payload)
            }).done((res) => {
                if (seq !== this.requestSeq) return;
                if (!res || !res.ok) {
                    const fallback = this.computeLocalBalanceFallback(payload);
                    this.lastBalanceResult = fallback;
                    this.renderBalanceOutputs(fallback, payload);
                    return;
                }
                this.lastBalanceResult = res;
                this.renderBalanceOutputs(res, payload);
            }).fail((xhr, status) => {
                if (status === 'abort') return;
                if (xhr.status === 403 && !isRetry) {
                    this.fetchCsrfToken().done(() => this.runBalance(opts, true)).fail(() => {
                        if (seq !== this.requestSeq) return;
                        const fallback = this.computeLocalBalanceFallback(payload);
                        this.lastBalanceResult = fallback;
                        this.renderBalanceOutputs(fallback, payload);
                    });
                    return;
                }
                if (seq !== this.requestSeq) return;
                const fallback = this.computeLocalBalanceFallback(payload);
                this.lastBalanceResult = fallback;
                this.renderBalanceOutputs(fallback, payload);
            });
        },

        computeLocalBalanceFallback(sent) {
            const t0 = performance.now();
            const liveSolarW = Math.max(0, sent.solar_capacity_kw * 1000 * (1 - sent.cloud_cover_pct / 100));
            const usableBattWh = Math.max(0, sent.battery_kwh * 1000 * Math.max(0, sent.battery_soc_pct - sent.reserve_floor_pct) / 100);
            const battHeadroomWh = Math.max(0, sent.battery_kwh * 1000 * Math.max(0, 100 - sent.battery_soc_pct) / 100);
            let remSolar = liveSolarW;
            let remBatt = usableBattWh;
            let remGrid = sent.grid_available ? sent.grid_max_import_w : 0;
            let solarSupplied = 0;
            let battDischarged = 0;
            let gridSupplied = 0;
            let servedW = 0;
            let shedW = 0;
            let activeCount = 0;
            let shedCount = 0;

            const sorted = (sent.appliances || []).slice().sort((a, b) => (a.priority_tier || 3) - (b.priority_tier || 3));
            const outApps = sorted.map((a) => {
                const w = Number(a.watts || 0);
                if (!a.user_enabled) {
                    return Object.assign({}, a, { status: 'OFF', reason: 'Switched off by user' });
                }
                const allowGrid = sent.grid_available && !(sent.is_peak_hour && Number(a.priority_tier) === 3);
                const avail = remSolar + remBatt + (allowGrid ? remGrid : 0);
                if (avail + 0.001 >= w) {
                    let need = w;
                    const sUse = Math.min(need, remSolar); remSolar -= sUse; solarSupplied += sUse; need -= sUse;
                    const bUse = Math.min(need, remBatt); remBatt -= bUse; battDischarged += bUse; need -= bUse;
                    const gUse = allowGrid ? Math.min(need, remGrid) : 0; remGrid -= gUse; gridSupplied += gUse;
                    servedW += w;
                    activeCount += 1;
                    const src = sUse >= w ? 'Running on Solar' : (bUse > 0 ? 'Running on Solar & Battery' : 'Running on Grid');
                    return Object.assign({}, a, { status: 'ACTIVE', reason: src });
                }
                shedW += w;
                shedCount += 1;
                const reason = !sent.grid_available
                    ? 'Grid outage — paused to protect essential loads'
                    : (sent.is_peak_hour && Number(a.priority_tier) === 3 ? 'Peak tariff protection (6–10 PM)' : 'Insufficient power capacity');
                return Object.assign({}, a, { status: 'AUTO_SHED', reason: reason });
            });

            const solarToBatt = Math.min(remSolar, battHeadroomWh);
            const gridExport = sent.grid_available ? Math.max(0, remSolar - solarToBatt) : 0;
            const battNetFlow = solarToBatt - battDischarged;
            const rate = sent.is_peak_hour ? sent.peak_rate_pkr : sent.offpeak_rate_pkr;
            const backupHrs = battDischarged > 1
                ? usableBattWh / battDischarged
                : (servedW > 1 ? usableBattWh / servedW : 24.0);
            const baselineCost = ((servedW + shedW) / 1000) * rate;
            const actualCost = (gridSupplied / 1000) * rate - (gridExport / 1000) * sent.export_rate_pkr;
            const pkrSavedHr = Math.max(0, baselineCost - actualCost);

            return {
                ok: true,
                engine_mode: 'LOCAL_SYNC',
                execution_time_ms: Math.max(0.05, performance.now() - t0),
                backup_hours_left: backupHrs,
                pkr_saved_per_hour: pkrSavedHr,
                power_flow: {
                    live_solar_watts: liveSolarW,
                    solar_supplied_watts: solarSupplied,
                    solar_to_battery_watts: solarToBatt,
                    grid_supplied_watts: gridSupplied,
                    grid_export_watts: gridExport,
                    battery_net_flow_watts: battNetFlow,
                    served_load_watts: servedW,
                    shed_load_watts: shedW
                },
                battery: { backup_hours_left: backupHrs },
                metrics: {
                    active_appliances_count: activeCount,
                    shed_appliances_count: shedCount,
                    applied_rate_pkr: rate,
                    execution_time_ms: Math.max(0.05, performance.now() - t0)
                },
                appliances: outApps
            };
        },

        renderBalanceOutputs(res, sent) {
            const pf = res.power_flow || {};
            const batt = res.battery || {};
            const metrics = res.metrics || {};
            const apps = Array.isArray(res.appliances) ? res.appliances : [];

            const liveSolarW = Number(pf.live_solar_watts || 0);
            const servedW = Number(pf.served_load_watts || 0);
            const shedW = Number(pf.shed_load_watts || 0);
            const gridW = Number(pf.grid_supplied_watts || 0);
            const exportW = Number(pf.grid_export_watts || 0);
            const battFlowW = Number(pf.battery_net_flow_watts || 0);
            const backupHrs = Number(res.backup_hours_left != null ? res.backup_hours_left : (batt.backup_hours_left || 0));
            const pkrSavedHr = Number(res.pkr_saved_per_hour || 0);
            const activeCnt = Number(metrics.active_appliances_count || 0);
            const shedCnt = Number(metrics.shed_appliances_count || 0);

            // 1. Plain-English Status Banner (Home Overview & Simulator)
            const $banner = $('#plainStatusBanner');
            if ($banner.length) {
                $banner.removeClass('tone-amber tone-blue tone-danger');
                let headline = '';
                let detail = '';

                if (!sent.grid_available) {
                    if (shedCnt > 0) {
                        $banner.addClass('tone-danger');
                        headline = 'Grid outage active — essential devices are protected on Solar & Battery.';
                        detail = `${shedCnt} lower-priority appliance(s) paused automatically so Must Stay On loads stay powered for ~${backupHrs.toFixed(1)} hours.`;
                    } else {
                        $banner.addClass('tone-amber');
                        headline = 'Grid outage active — your Solar Panels & Home Battery are covering everything.';
                        detail = `All ${activeCnt} active appliances are running smoothly with ~${backupHrs.toFixed(1)} hours of safe battery backup left.`;
                    }
                } else if (servedW > 0 && gridW < 1 && liveSolarW >= servedW) {
                    headline = 'Your home is running 100% on free Solar power right now.';
                    detail = exportW > 1
                        ? `Surplus solar is charging your battery and exporting ${(exportW / 1000).toFixed(2)} kW back to the grid.`
                        : `You are saving PKR ${pkrSavedHr.toFixed(0)} every hour compared to utility grid rates.`;
                } else if (sent.is_peak_hour && shedCnt > 0) {
                    $banner.addClass('tone-amber');
                    headline = `Peak Hours active — ${shedCnt} Can-Pause appliance(s) paused to save you money.`;
                    detail = `Avoiding PKR ${Number(metrics.applied_rate_pkr || 55.5).toFixed(2)}/kWh Peak Grid charges saves you PKR ${pkrSavedHr.toFixed(0)}/hr right now.`;
                } else if (gridW > 0) {
                    $banner.addClass('tone-blue');
                    headline = 'Your home is running on a clean mix of Solar, Battery, and Grid power.';
                    detail = `Grid is supplying ${(gridW / 1000).toFixed(2)} kW at PKR ${Number(metrics.applied_rate_pkr || 43.2).toFixed(2)}/kWh.`;
                } else {
                    headline = 'Your home energy system is balanced and running smoothly.';
                    detail = `Solar panels are generating ${(liveSolarW / 1000).toFixed(2)} kW and Home Battery is at ${Math.round(sent.battery_soc_pct)}%.`;
                }

                $('#plainStatusHeadline').text(headline);
                $('#plainStatusDetail').text(detail);
            }

            // 2. Simulator C++ Engine Latency Badge
            const $engBadge = $('#simEngineBadge');
            if ($engBadge.length) {
                const ms = Number(res.execution_time_ms || metrics.execution_time_ms || 0).toFixed(2);
                const isCpp = res.engine_mode === 'CPP_NATIVE' || res.engine === 'cpp17';
                const label = isCpp
                    ? `C++ Engine · ${ms} ms`
                    : (res.engine_mode === 'LOCAL_SYNC' ? `Live Engine · ${ms} ms` : `PHP Engine · ${ms} ms`);
                $engBadge
                    .removeClass('pill-solar pill-battery')
                    .addClass('pill-solar')
                    .text(label);
            }

            // 3. Home Overview 4 Uncluttered Summary Cards
            if ($('#homeSolarKw').length) {
                $('#homeSolarKw').text((liveSolarW / 1000).toFixed(2));
                $('#homeSolarMeta').text(Math.round(liveSolarW).toLocaleString() + ' W generating now');

                $('#homeUsageKw').text((servedW / 1000).toFixed(2));
                $('#homeUsageMeta').text(
                    shedCnt > 0 ? `${activeCnt} running · ${shedCnt} auto-paused` : `${activeCnt} appliances running`
                );

                $('#homeBackupHrs').text(backupHrs >= 100 ? backupHrs.toFixed(0) : backupHrs.toFixed(1));
                $('#homeBatteryMeta').text(
                    `${Math.round(sent.battery_soc_pct)}% charged · ` +
                    (battFlowW > 1 ? 'Charging' : (battFlowW < -1 ? 'Powering home' : 'Ready'))
                );

                // Estimated Today's Savings (~7 productive solar/peak hours/day scale)
                const todayEstPkr = Math.max(pkrSavedHr * 6.5, pkrSavedHr);
                $('#homeTodaySavings').text(Math.round(todayEstPkr).toLocaleString());
                $('#homeHourlySavings').text(`PKR ${pkrSavedHr.toFixed(0)}/hr saved right now`);
            }

            // 3b. Hero Stage Compact Live Power-Flow Diagram Sync
            if ($('#heroFlowWidget').length) {
                const fmtW = (w) => w >= 1000 ? (w / 1000).toFixed(2) + ' kW' : Math.round(w) + ' W';
                const soc = Math.max(0, Math.min(100, Math.round(sent.battery_soc_pct)));

                $('#heroNodeSolarVal').text((liveSolarW / 1000).toFixed(2) + ' kW');
                $('#heroNodeSolarSub').text(Math.round(sent.cloud_cover_pct) + '% clouds');

                $('#heroNodeHubVal').text((servedW / 1000).toFixed(2) + ' kW');
                $('#heroNodeHubSub').text(sent.grid_available ? 'Grid Sync' : 'Backup');

                $('#heroNodeBattVal').text(soc + '%');
                $('#heroNodeBattBar').css({
                    width: soc + '%',
                    backgroundColor: soc <= (sent.reserve_floor_pct || 20) ? '#F87171' : (battFlowW > 1 ? '#C4F52C' : '#FBBF24')
                });

                $('#heroBoxGrid').toggleClass('is-outage', !sent.grid_available);
                if (!sent.grid_available) {
                    $('#heroNodeGridVal').text('Outage');
                    $('#heroNodeGridSub').text('Isolated');
                } else if (exportW > 1) {
                    $('#heroNodeGridVal').text('Exp ' + (exportW / 1000).toFixed(2));
                    $('#heroNodeGridSub').text('Net credit');
                } else {
                    $('#heroNodeGridVal').text((gridW / 1000).toFixed(2) + ' kW');
                    $('#heroNodeGridSub').text(sent.is_peak_hour ? 'Peak TOU' : 'Off-peak');
                }

                $('#heroNodeHomeVal').text((servedW / 1000).toFixed(2) + ' kW');
                $('#heroNodeHomeMeta').text(shedCnt > 0 ? `${activeCnt} on · ${shedCnt} paused` : `${activeCnt} running`);

                const statusText = !sent.grid_available
                    ? 'BACKUP MODE'
                    : (sent.is_peak_hour ? 'PEAK PROTECTION' : 'GRID-CONNECTED');
                $('#heroEngineMode')
                    .text(statusText)
                    .toggleClass('is-outage', !sent.grid_available);

                // Animate SVG flow lines cleanly based on live direction
                $('#heroLineSolar').toggleClass('is-idle', liveSolarW <= 1);
                $('#heroLineGrid')
                    .removeClass('is-outage is-idle is-reverse')
                    .addClass(!sent.grid_available ? 'is-outage' : (exportW > 1 ? 'is-reverse' : (gridW <= 1 ? 'is-idle' : '')));
                $('#heroLineBatt')
                    .removeClass('is-idle is-reverse is-amber')
                    .addClass(Math.abs(battFlowW) <= 1 ? 'is-idle' : (battFlowW < -1 ? 'is-reverse is-amber' : ''));
                $('#heroLineHome')
                    .removeClass('is-idle is-amber')
                    .addClass(servedW <= 1 ? 'is-idle' : (shedW > 0 ? 'is-amber' : ''));

                // Tier watt rows inside Home mini-node
                const tSums = { 1: { w: 0, shed: 0 }, 2: { w: 0, shed: 0 }, 3: { w: 0, shed: 0 } };
                apps.forEach((a) => {
                    const t = [1, 2, 3].includes(Number(a.priority_tier)) ? Number(a.priority_tier) : 3;
                    if (a.status === 'ACTIVE') tSums[t].w += Number(a.watts || 0);
                    if (a.status === 'AUTO_SHED') tSums[t].shed += 1;
                });
                [1, 2, 3].forEach((t) => {
                    $('#heroTier' + t + 'W').text(fmtW(tSums[t].w));
                    $('.ss-tier-row.t' + t).toggleClass('is-shed', tSums[t].shed > 0);
                });
            }

            // 4. Update Appliance Row Badges & Aggregate Tier Totals
            const tiers = {
                1: { servedW: 0, reqW: 0, shedCount: 0, activeCount: 0 },
                2: { servedW: 0, reqW: 0, shedCount: 0, activeCount: 0 },
                3: { servedW: 0, reqW: 0, shedCount: 0, activeCount: 0 }
            };

            apps.forEach((a) => {
                const t = [1, 2, 3].includes(Number(a.priority_tier)) ? Number(a.priority_tier) : 3;
                const w = Number(a.watts || 0);
                if (a.user_enabled) tiers[t].reqW += w;
                if (a.status === 'ACTIVE') {
                    tiers[t].servedW += w;
                    tiers[t].activeCount += 1;
                } else if (a.status === 'AUTO_SHED') {
                    tiers[t].shedCount += 1;
                }

                const $row = $('#live-app-' + a.id);
                if (!$row.length) return;
                $row.removeClass('is-paused is-off');
                const $badge = $('#live-status-' + a.id).removeClass('pill-solar pill-danger pill-grid pill-battery');

                if (a.status === 'ACTIVE') {
                    $badge.addClass('pill-solar').text('Running');
                } else if (a.status === 'AUTO_SHED') {
                    $row.addClass('is-paused');
                    $badge.addClass('pill-danger').text('Auto-Paused');
                } else {
                    $row.addClass('is-off');
                    $badge.text('Off');
                }

                const $reason = $('#live-reason-' + a.id);
                if ($reason.length) {
                    $reason.text(a.reason || '');
                }
            });

            // 5. Sync Power Flow Canvas
            if (window.VoltGridCanvas && window.VoltGridCanvas.canvas) {
                window.VoltGridCanvas.updateState({
                    solarCapacityKw: sent.solar_capacity_kw,
                    cloudCoverPct: sent.cloud_cover_pct,
                    liveSolarWatts: liveSolarW,
                    solarSuppliedWatts: Number(pf.solar_supplied_watts || 0),
                    solarToBatteryWatts: Number(pf.solar_to_battery_watts || 0),
                    batterySocPct: sent.battery_soc_pct,
                    reserveFloorPct: sent.reserve_floor_pct,
                    batteryNetFlowWatts: battFlowW,
                    backupHoursLeft: backupHrs,
                    gridAvailable: sent.grid_available,
                    isPeakHour: sent.is_peak_hour,
                    gridSuppliedWatts: gridW,
                    gridExportWatts: exportW,
                    servedLoadWatts: servedW,
                    shedLoadWatts: shedW,
                    activeCount: activeCnt,
                    shedCount: shedCnt,
                    tiers: tiers
                });
            }
        },

        /**
         * Allows assistant.js to execute voice/chat actions cleanly on any page.
         */
        applyAssistantAction(action) {
            if (!action || !action.type) return null;
            const type = String(action.type).toUpperCase();

            if (type === 'TRIGGER_OUTAGE') {
                this.simState.grid_available = false;
                this.saveSimState();
                if ($('#gridToggle').length) $('#gridToggle').prop('checked', false);
                this.updateSimulatorLabels();
                this.runBalance({ immediate: true });
                return 'Grid Outage Simulated';
            }

            if (type === 'RESTORE_GRID') {
                this.simState.grid_available = true;
                this.saveSimState();
                if ($('#gridToggle').length) $('#gridToggle').prop('checked', true);
                this.updateSimulatorLabels();
                this.runBalance({ immediate: true });
                return 'Grid Power Restored';
            }

            if (type === 'SET_PEAK') {
                const isPeak = action.is_peak !== false;
                this.simState.is_peak_hour = isPeak;
                this.saveSimState();
                if ($('#peakToggle').length) $('#peakToggle').prop('checked', isPeak);
                this.updateSimulatorLabels();
                this.runBalance({ immediate: true });
                return isPeak ? 'Peak Hours Enabled' : 'Off-Peak Hours Enabled';
            }

            if (type === 'SWITCH_PRESET') {
                const found = this.presets.find((p) => p.slug === action.preset_slug);
                if (found) {
                    this.selectPreset(found.id);
                    return 'Switched to ' + found.name;
                }
            }

            return null;
        }
    };

    window.VoltGridApp = VoltGridApp;

    $(function () {
        VoltGridApp.init();
    });
})(window, jQuery);
