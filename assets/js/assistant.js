/**
 * =============================================================================
 * VoltGrid — Collapsible Voice Agent & SCADA Operations Assistant
 * File: /assets/js/assistant.js
 * =============================================================================
 * Features:
 *   - Dockable, collapsible bottom-right drawer matching the Industrial SCADA UI
 *   - Dual input: Text typing + native Web Speech API (`SpeechRecognition` /
 *     `webkitSpeechRecognition`) with graceful disable & tooltip if unsupported
 *   - Spoken replies via `window.speechSynthesis` with persistent Mute toggle
 *   - 4 quick-tap chips for instant testing and viva demonstrations
 *   - Automatic execution of structured UI `action` commands returned by
 *     `/api/assistant.php` (TRIGGER_OUTAGE, RESTORE_GRID, SET_PEAK, SWITCH_PRESET)
 * =============================================================================
 */

(function (window, $) {
    'use strict';

    const QUICK_CHIPS = [
        'Can I turn on the AC right now?',
        'How long will my battery last?',
        'Simulate a grid outage',
        'Why were appliances turned off?'
    ];

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function timeStamp() {
        const d = new Date();
        return [d.getHours(), d.getMinutes(), d.getSeconds()]
            .map((n) => String(n).padStart(2, '0'))
            .join(':');
    }

    const VoltGridAssistant = {
        isOpen: false,
        isMuted: false,
        isListening: false,
        isSending: false,
        recognition: null,
        speechRecSupported: false,
        speechSynthSupported: false,

        /**
         * Initializes the assistant dock on the dashboard page.
         */
        init() {
            // Mount the floating Voice & Chat Assistant on all main sidebar pages
            if (!$('#globalSiteSelect').length || $('#vgAssistantDock').length) {
                return;
            }

            try {
                this.isMuted = window.sessionStorage.getItem('vg_assistant_muted') === '1';
            } catch (e) {
                this.isMuted = false;
            }

            this.detectSpeechCapabilities();
            this.renderDrawer();
            this.bindEvents();
            this.initSpeechRecognition();
            this.appendMessage(
                'assistant',
                'VoltGrid Assistant online. Ask about live solar surplus, AC safety, battery backup runtime, or say "Simulate a grid outage".',
                { mode: 'RULE_ENGINE' }
            );
        },

        /**
         * Feature-detects Web Speech API cleanly with zero console errors.
         */
        detectSpeechCapabilities() {
            const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition || null;
            this.speechRecSupported = typeof SpeechRec === 'function';
            this.speechSynthSupported = (typeof window.speechSynthesis === 'object'
                && window.speechSynthesis !== null
                && typeof window.SpeechSynthesisUtterance === 'function');
        },

        /**
         * Injects the Industrial SCADA dockable drawer into document body.
         */
        renderDrawer() {
            const chipsHtml = QUICK_CHIPS.map((label) => (
                `<button type="button" class="vg-chip js-vg-chip" data-prompt="${escapeHtml(label)}">${escapeHtml(label)}</button>`
            )).join('');

            const micDisabledAttr = this.speechRecSupported ? '' : ' disabled';
            const micTitle = this.speechRecSupported
                ? 'Click to speak command (Web Speech API)'
                : 'Voice input unavailable in this browser — use Chrome or Edge, or type below.';

            const muteDisabledAttr = this.speechSynthSupported ? '' : ' disabled';
            const muteLabel = this.isMuted ? 'MUTED' : 'VOICE ON';
            const muteTitle = this.speechSynthSupported
                ? 'Toggle spoken assistant replies'
                : 'Spoken replies (speechSynthesis) unavailable in this browser.';

            const markup = `
                <aside id="vgAssistantDock" class="vg-assistant-dock no-print" aria-label="VoltGrid Voice and Chat Assistant">
                    <!-- Collapsed Dock Launcher (Glowing VoltGrid AI Orb) -->
                    <button type="button" id="vgAssistantToggle" class="vg-assistant-launcher vg-orb-launcher" aria-expanded="false" aria-controls="vgAssistantPanel" aria-label="Open VoltGrid Voice & Chat Assistant" title="VoltGrid Assistant">
                        <span class="vg-orb-halo" aria-hidden="true"></span>
                        <span class="vg-orb-ring" aria-hidden="true"></span>
                        <span class="vg-orb-dots" aria-hidden="true"></span>
                        <span class="vg-orb-core" aria-hidden="true">
                            <span class="vg-led" id="vgLauncherLed"></span>
                        </span>
                    </button>

                    <!-- Expanded Dockable Assistant Drawer -->
                    <section id="vgAssistantPanel" class="vg-assistant-panel hidden" role="dialog" aria-label="VoltGrid Assistant">
                        <header class="vg-assistant-header">
                            <div class="vg-assistant-title">
                                <span class="vg-led" id="vgHeaderLed"></span>
                                <div>
                                    <h2>VoltGrid Assistant</h2>
                                    <span id="vgAssistantMode" class="vg-assistant-sub">Smart Energy Advisor · Ready</span>
                                </div>
                            </div>
                            <div class="vg-assistant-actions">
                                <button type="button" id="vgMuteBtn" class="btn btn-soft btn-xs vg-mute-btn${this.isMuted ? ' is-muted' : ''}" title="${escapeHtml(muteTitle)}"${muteDisabledAttr}>
                                    ${this.speechSynthSupported ? (this.isMuted ? 'Muted' : 'Voice On') : 'No TTS'}
                                </button>
                                <button type="button" id="vgAssistantClose" class="btn btn-ghost btn-xs" title="Minimize assistant" aria-label="Minimize assistant">
                                    &minus;
                                </button>
                            </div>
                        </header>

                        <div id="vgAssistantMessages" class="vg-assistant-messages" aria-live="polite"></div>

                        <div class="vg-assistant-chips" aria-label="Quick command suggestions">
                            ${chipsHtml}
                        </div>

                        <form id="vgAssistantForm" class="vg-assistant-form" autocomplete="off">
                            <button type="button"
                                    id="vgMicBtn"
                                    class="vg-mic-btn${this.speechRecSupported ? '' : ' is-unsupported'}"
                                    title="${escapeHtml(micTitle)}"
                                    aria-label="${escapeHtml(micTitle)}"${micDisabledAttr}>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path>
                                    <path d="M19 10v2a7 7 0 0 1-14 0v-2"></path>
                                    <line x1="12" y1="19" x2="12" y2="23"></line>
                                    <line x1="8" y1="23" x2="16" y2="23"></line>
                                </svg>
                            </button>
                            <input type="text"
                                   id="vgAssistantInput"
                                   class="vg-assistant-input"
                                   maxlength="450"
                                   placeholder="${this.speechRecSupported ? 'Ask or tap mic to speak...' : 'Ask a question...'}"
                                   aria-label="Message VoltGrid Assistant">
                            <button type="submit" id="vgSendBtn" class="btn btn-primary btn-xs">Send</button>
                        </form>
                    </section>
                </aside>
            `;

            $('body').append(markup);
        },

        /**
         * Configures SpeechRecognition safely when supported by the browser.
         */
        initSpeechRecognition() {
            if (!this.speechRecSupported) {
                return;
            }

            const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
            try {
                const rec = new SpeechRec();
                rec.lang = 'en-US';
                rec.interimResults = false;
                rec.maxAlternatives = 1;
                rec.continuous = false;

                rec.onstart = () => {
                    this.isListening = true;
                    this.updateListeningUi(true);
                };

                rec.onresult = (event) => {
                    const transcript = (event.results && event.results[0] && event.results[0][0])
                        ? String(event.results[0][0].transcript || '').trim()
                        : '';
                    if (transcript) {
                        $('#vgAssistantInput').val(transcript);
                        this.sendMessage(transcript);
                    }
                };

                rec.onerror = (event) => {
                    const errCode = event && event.error ? String(event.error) : 'unknown';
                    if (errCode !== 'aborted' && errCode !== 'no-speech') {
                        this.appendMessage(
                            'assistant',
                            errCode === 'not-allowed'
                                ? 'Microphone permission was blocked. Allow mic access in your browser bar or type your command below.'
                                : 'Voice capture interrupted. Please try speaking again or type your command below.',
                            { isError: true }
                        );
                    }
                };

                rec.onend = () => {
                    this.isListening = false;
                    this.updateListeningUi(false);
                };

                this.recognition = rec;
            } catch (e) {
                // Gracefully disable mic if browser blocks instantiation
                this.speechRecSupported = false;
                this.recognition = null;
                $('#vgMicBtn')
                    .prop('disabled', true)
                    .addClass('is-unsupported')
                    .attr('title', 'Voice input could not initialize in this browser. Type below instead.');
            }
        },

        /**
         * Wires UI clicks, form submissions, quick chips, and voice controls.
         */
        bindEvents() {
            const self = this;

            $('#vgAssistantToggle').on('click', function () {
                self.setOpen(!self.isOpen);
            });

            $('#vgAssistantClose').on('click', function () {
                self.setOpen(false);
            });

            $('#vgMuteBtn').on('click', function () {
                if (!self.speechSynthSupported) return;
                self.isMuted = !self.isMuted;
                try {
                    window.sessionStorage.setItem('vg_assistant_muted', self.isMuted ? '1' : '0');
                } catch (e) { /* ignore storage restrictions */ }

                $(this)
                    .toggleClass('is-muted', self.isMuted)
                    .text(self.isMuted ? 'MUTED' : 'VOICE ON');

                if (self.isMuted) {
                    self.stopSpeaking();
                }
            });

            $('#vgMicBtn').on('click', function () {
                self.toggleListening();
            });

            $('#vgAssistantForm').on('submit', function (e) {
                e.preventDefault();
                const text = String($('#vgAssistantInput').val() || '').trim();
                if (!text) return;
                $('#vgAssistantInput').val('');
                self.sendMessage(text);
            });

            $(document).on('click', '.js-vg-chip', function () {
                const prompt = String($(this).data('prompt') || '').trim();
                if (!prompt) return;
                self.sendMessage(prompt);
            });

            // Keyboard shortcut: Escape closes the drawer
            $(document).on('keydown', function (e) {
                if (e.key === 'Escape' && self.isOpen) {
                    self.setOpen(false);
                }
            });
        },

        setOpen(open) {
            this.isOpen = !!open;
            $('#vgAssistantPanel').toggleClass('hidden', !this.isOpen);
            $('#vgAssistantToggle').attr('aria-expanded', this.isOpen ? 'true' : 'false');

            if (this.isOpen) {
                window.setTimeout(() => {
                    $('#vgAssistantInput').trigger('focus');
                }, 40);
            } else {
                this.stopListening();
                this.stopSpeaking();
            }
        },

        toggleListening() {
            if (!this.speechRecSupported || !this.recognition) {
                return;
            }
            if (this.isListening) {
                this.stopListening();
                return;
            }
            this.stopSpeaking();
            try {
                this.recognition.start();
            } catch (e) {
                // Ignore InvalidStateError if already starting
            }
        },

        stopListening() {
            if (this.recognition && this.isListening) {
                try {
                    this.recognition.stop();
                } catch (e) { /* noop */ }
            }
            this.isListening = false;
            this.updateListeningUi(false);
        },

        updateListeningUi(active) {
            $('#vgMicBtn').toggleClass('is-listening', !!active);
            $('#vgHeaderLed, #vgLauncherLed').toggleClass('is-listening', !!active);
            $('#vgAssistantMode').text(
                active ? 'LISTENING · SPEAK COMMAND' : 'OFFLINE RULE ENGINE · READY'
            );
        },

        /**
         * Speaks reply aloud using Web Speech Synthesis when unmuted.
         */
        speak(text) {
            if (!this.speechSynthSupported || this.isMuted || !text) {
                return;
            }
            try {
                window.speechSynthesis.cancel();
                const utterance = new window.SpeechSynthesisUtterance(String(text));
                utterance.lang = 'en-US';
                utterance.rate = 1.03;
                utterance.pitch = 1.0;
                window.speechSynthesis.speak(utterance);
            } catch (e) {
                // Silently skip if speech synthesis is blocked
            }
        },

        stopSpeaking() {
            if (!this.speechSynthSupported) return;
            try {
                window.speechSynthesis.cancel();
            } catch (e) { /* noop */ }
        },

        /**
         * Collects live micro-grid state from VoltGridApp for context-aware replies.
         */
        collectCurrentGridState() {
            const app = window.VoltGridApp;
            const preset = (app && app.currentPreset) ? app.currentPreset : {};
            const res = (app && app.lastBalanceResult) ? app.lastBalanceResult : {};
            const pf = res.power_flow || {};
            const batt = res.battery || {};
            const metrics = res.metrics || {};
            const ts = preset.tariff_summary || {};
            const decidedApps = Array.isArray(res.appliances) ? res.appliances : [];

            const shedAppliances = decidedApps
                .filter((a) => a.status === 'AUTO_SHED')
                .map((a) => ({
                    name: a.name,
                    watts: Number(a.watts || 0),
                    reason: a.reason || ''
                }));

            const appList = (app && Array.isArray(app.appliances) ? app.appliances : []).map((a) => {
                const match = decidedApps.find((d) => d.id === a.id) || {};
                return {
                    id: a.id,
                    name: a.name,
                    watts: Number(a.watts || 0),
                    priority_tier: Number(a.priority_tier || 3),
                    user_enabled: !!a.user_enabled,
                    status: match.status || (a.user_enabled ? 'ACTIVE' : 'USER_OFF'),
                    reason: match.reason || ''
                };
            });

            const sim = (app && app.simState) ? app.simState : { cloud_cover_pct: 15, battery_soc_pct: 78, grid_available: true, is_peak_hour: false };

            return {
                site_name: preset.name || 'Residential Solar Home',
                preset_slug: preset.slug || '',
                solar_capacity_kw: Number(preset.solar_capacity_kw || ((preset.solar_capacity_w || 5000) / 1000)),
                cloud_cover_pct: Number(sim.cloud_cover_pct || 0),
                live_solar_watts: Number(pf.live_solar_watts || res.live_solar_watts || 0),
                solar_supplied_watts: Number(pf.solar_supplied_watts || res.solar_supplied_watts || 0),
                solar_to_battery_watts: Number(pf.solar_to_battery_watts || 0),
                grid_export_watts: Number(pf.grid_export_watts || 0),
                served_load_watts: Number(pf.served_load_watts || 0),
                shed_load_watts: Number(pf.shed_load_watts || 0),
                grid_supplied_watts: Number(pf.grid_supplied_watts || res.grid_supplied_watts || 0),
                grid_max_import_w: Number(preset.grid_max_import_w || 5000),
                battery_kwh: Number(preset.battery_kwh || ((preset.battery_capacity_wh || 5120) / 1000)),
                battery_soc_pct: Number(sim.battery_soc_pct || 75),
                reserve_floor_pct: Number(preset.reserve_floor_pct || preset.min_reserve_soc || 20),
                battery_net_flow_watts: Number(pf.battery_net_flow_watts || res.battery_net_flow_watts || 0),
                backup_hours_left: Number(res.backup_hours_left != null ? res.backup_hours_left : (batt.backup_hours_left || 0)),
                grid_available: !!sim.grid_available,
                is_peak_hour: !!sim.is_peak_hour,
                peak_rate_pkr: Number(ts.peak_rate_pkr || 55.50),
                offpeak_rate_pkr: Number(ts.offpeak_rate_pkr || 43.20),
                pkr_saved_per_hour: Number(res.pkr_saved_per_hour != null ? res.pkr_saved_per_hour : (metrics.pkr_saved_per_hour || 0)),
                co2_saved_kg_per_hour: Number(res.co2_saved_kg_per_hour != null ? res.co2_saved_kg_per_hour : (metrics.co2_saved_kg_per_hour || 0)),
                shed_appliances: shedAppliances,
                appliances: appList
            };
        },

        /**
         * Posts `{ message, current_grid_state }` to /api/assistant.php with CSRF header.
         */
        sendMessage(text, isRetry) {
            if (this.isSending && !isRetry) return;
            this.isSending = true;

            if (!isRetry) {
                this.appendMessage('user', text);
            }

            $('#vgSendBtn').prop('disabled', true);
            $('#vgAssistantMode').text('PROCESSING QUERY...');

            const csrfToken = (window.VoltGridApp && window.VoltGridApp.csrfToken) ? window.VoltGridApp.csrfToken : '';

            $.ajax({
                url: 'api/assistant.php',
                method: 'POST',
                contentType: 'application/json; charset=utf-8',
                dataType: 'json',
                headers: { 'X-CSRF-Token': csrfToken },
                data: JSON.stringify({
                    message: text,
                    current_grid_state: this.collectCurrentGridState()
                })
            }).done((res) => {
                if (!res || !res.ok) {
                    this.appendMessage(
                        'assistant',
                        (res && res.error) ? res.error : 'Assistant returned an unexpected response.',
                        { isError: true }
                    );
                    return;
                }

                const executedLabels = [];
                const actionList = Array.isArray(res.actions) && res.actions.length
                    ? res.actions
                    : (res.action ? [res.action] : []);

                actionList.forEach((act) => {
                    const label = this.executeAction(act);
                    if (label) {
                        executedLabels.push(label);
                    }
                });

                const modeLabel = res.advisor_mode === 'LLM_ENHANCED'
                    ? 'LLM ENHANCED · LIVE'
                    : 'OFFLINE RULE ENGINE · READY';
                $('#vgAssistantMode').text(modeLabel);

                this.appendMessage('assistant', res.reply || 'Done.', {
                    mode: res.advisor_mode,
                    tips: Array.isArray(res.tips) ? res.tips : [],
                    executedActions: executedLabels
                });

                this.speak(res.reply);
            }).fail((xhr) => {
                if (xhr.status === 403 && !isRetry && window.VoltGridApp && typeof window.VoltGridApp.fetchCsrfToken === 'function') {
                    window.VoltGridApp.fetchCsrfToken().done(() => {
                        this.isSending = false;
                        this.sendMessage(text, true);
                    });
                    return;
                }

                const errMsg = (xhr.responseJSON && xhr.responseJSON.error)
                    ? xhr.responseJSON.error
                    : 'Unable to reach /api/assistant.php. Verify PHP is running.';
                $('#vgAssistantMode').text('CONNECTION WARNING');
                this.appendMessage('assistant', errMsg, { isError: true });
            }).always(() => {
                this.isSending = false;
                $('#vgSendBtn').prop('disabled', false);
            });
        },

        /**
         * Safely executes structured dashboard action commands returned by PHP.
         */
        executeAction(action) {
            if (!action || typeof action !== 'object') {
                return null;
            }
            if (window.VoltGridApp && typeof window.VoltGridApp.applyAssistantAction === 'function') {
                return window.VoltGridApp.applyAssistantAction(action);
            }
            return null;
        },

        /**
         * Appends a sanitized chat message bubble to the assistant console.
         */
        appendMessage(sender, text, meta) {
            const opts = meta || {};
            const $list = $('#vgAssistantMessages');
            if (!$list.length) return;

            const isUser = sender === 'user';
            let actionHtml = '';
            if (Array.isArray(opts.executedActions) && opts.executedActions.length > 0) {
                actionHtml = opts.executedActions.map((label) => (
                    `<span class="vg-action-pill">ACTION EXECUTED: ${escapeHtml(label)}</span>`
                )).join('');
            }

            let tipHtml = '';
            if (Array.isArray(opts.tips) && opts.tips.length > 0) {
                tipHtml = `<div class="vg-msg-tip">${escapeHtml(opts.tips[0])}</div>`;
            }

            const roleLabel = isUser
                ? 'OPERATOR'
                : (opts.mode === 'LLM_ENHANCED' ? 'VOLTGRID AI' : 'ADVISOR');

            const $msg = $(`
                <article class="vg-msg ${isUser ? 'vg-msg-user' : 'vg-msg-assistant'}${opts.isError ? ' vg-msg-error' : ''}">
                    <div class="vg-msg-meta">
                        <span>${roleLabel}</span>
                        <span>${timeStamp()}</span>
                    </div>
                    <p class="vg-msg-body">${escapeHtml(text)}</p>
                    ${actionHtml}
                    ${tipHtml}
                </article>
            `);

            $list.append($msg);
            const el = $list.get(0);
            if (el) {
                el.scrollTop = el.scrollHeight;
            }
        }
    };

    window.VoltGridAssistant = VoltGridAssistant;

    $(function () {
        VoltGridAssistant.init();
    });
})(window, jQuery);
