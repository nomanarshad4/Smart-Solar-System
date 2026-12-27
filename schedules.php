<?php
/**
 * =============================================================================
 * VoltGrid — Smart Rules & Everyday Automation Schedules
 * File: /schedules.php
 * =============================================================================
 * Practical home-energy automation rules persisted in MySQL (`automation_rules`)
 * via /api/schedules.php (PDO + CSRF).
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

render_page_start(
    'Smart Rules & Schedules',
    'schedules',
    'Automate peak-hour savings, protect your home battery lifespan, and receive low-solar alerts.'
);
?>

<!-- CREATE NEW SMART RULE CARD -->
<section id="newRuleCard" class="card hidden" aria-labelledby="newRuleTitle">
    <div class="card-header">
        <div>
            <h2 id="newRuleTitle" class="card-title">Create Smart Rule</h2>
            <p class="card-subtitle">Pick an everyday automation rule to save electricity automatically.</p>
        </div>
        <button type="button" id="closeRuleFormBtn" class="btn btn-ghost btn-sm">Cancel</button>
    </div>
    <div class="card-body">
        <form id="newRuleForm" class="form-grid">
            <div class="form-field full-span">
                <label for="ruleNameInput">Rule Description</label>
                <input type="text" id="ruleNameInput" class="form-input" maxlength="160" required
                       placeholder="e.g., Auto-pause Can-Pause appliances during Peak Hours (6 PM – 10 PM)">
            </div>

            <div class="form-field">
                <label for="ruleTypeSelect">Rule Type</label>
                <select id="ruleTypeSelect" class="form-select">
                    <option value="peak_pause">Peak Hour Auto-Pause</option>
                    <option value="battery_reserve">Battery Health Protection</option>
                    <option value="solar_alert">Low Solar Output Alert</option>
                    <option value="custom_schedule">Custom Time Schedule</option>
                </select>
            </div>

            <div class="form-field">
                <label for="ruleThresholdInput">Threshold (% or kW, optional)</label>
                <input type="number" id="ruleThresholdInput" class="form-input num" step="0.1" min="0" max="500"
                       placeholder="e.g., 20 for 20% battery or 1.5 for 1.5 kW">
            </div>

            <div class="form-field">
                <label for="ruleStartHour">Start Hour (0–23, optional)</label>
                <input type="number" id="ruleStartHour" class="form-input num" min="0" max="23" value="18">
            </div>

            <div class="form-field">
                <label for="ruleEndHour">End Hour (0–23, optional)</label>
                <input type="number" id="ruleEndHour" class="form-input num" min="0" max="23" value="22">
            </div>

            <div class="form-field full-span" style="flex-direction:row;justify-content:flex-end;gap:0.6rem;">
                <button type="button" id="cancelRuleFormBtn" class="btn btn-soft">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Smart Rule</button>
            </div>
        </form>
    </div>
</section>

<!-- QUICK TEMPLATE SUGGESTIONS -->
<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Your Active Energy Rules</h2>
            <p class="card-subtitle">Flip any switch to enable or pause automation rules for this site.</p>
        </div>
        <button type="button" id="openNewRuleBtn" class="btn btn-primary">+ Create Smart Rule</button>
    </div>
    <div class="card-body">
        <div id="rulesContainer" class="rule-list">
            <div style="color:var(--text-muted);font-size:0.88rem;">Loading smart rules...</div>
        </div>
    </div>
</section>

<?php
render_page_end();
?>
<script>
(function ($) {
    'use strict';

    const RULE_LABELS = {
        peak_pause:      { label: 'Peak Tariff Saver',   cls: 'pill-battery' },
        battery_reserve: { label: 'Battery Protection',  cls: 'pill-solar' },
        solar_alert:     { label: 'Solar Alert',         cls: 'pill-grid' },
        custom_schedule: { label: 'Custom Schedule',     cls: 'pill-grid' }
    };

    const SchedulesPage = {
        rules: [],

        init() {
            $('#openNewRuleBtn').on('click', () => {
                $('#newRuleForm')[0].reset();
                $('#newRuleCard').removeClass('hidden');
                $('#ruleNameInput').trigger('focus');
            });
            $('#closeRuleFormBtn, #cancelRuleFormBtn').on('click', () => $('#newRuleCard').addClass('hidden'));

            $('#newRuleForm').on('submit', (e) => {
                e.preventDefault();
                this.createRule();
            });

            $(document).on('change', '.js-rule-toggle', (e) => {
                const id = parseInt($(e.currentTarget).data('id'), 10);
                const enabled = $(e.currentTarget).is(':checked');
                this.toggleRule(id, enabled);
            });

            $(document).on('click', '.js-rule-delete', (e) => {
                const id = parseInt($(e.currentTarget).data('id'), 10);
                this.deleteRule(id);
            });

            $(document).on('voltgrid:presetready', (e, preset) => {
                this.loadRules(preset.id);
            });
        },

        getSiteId() {
            return (window.VoltGridApp && window.VoltGridApp.currentPreset)
                ? window.VoltGridApp.currentPreset.id
                : 1;
        },

        loadRules(presetId) {
            $.getJSON('api/schedules.php', { preset_id: presetId })
                .done((res) => {
                    if (res && res.ok) {
                        this.rules = res.rules || [];
                        this.render();
                    }
                })
                .fail((xhr) => {
                    const body = xhr.responseJSON || {};
                    $('#rulesContainer').html(
                        `<div style="color:var(--text-muted);font-size:0.88rem;">${window.VoltGridApp.escapeHtml(body.error || 'Could not load rules.')} ${window.VoltGridApp.escapeHtml(body.setup_hint || '')}</div>`
                    );
                });
        },

        render() {
            const esc = window.VoltGridApp.escapeHtml;
            const $wrap = $('#rulesContainer').empty();

            if (!this.rules.length) {
                $wrap.html('<div style="color:var(--text-muted);font-size:0.88rem;">No smart rules configured for this site yet. Click "+ Create Smart Rule" above.</div>');
                return;
            }

            this.rules.forEach((r) => {
                const badge = RULE_LABELS[r.rule_type] || RULE_LABELS.custom_schedule;
                $wrap.append(`
                    <article class="rule-card${r.is_enabled ? '' : ' is-disabled'}" id="rule-card-${r.id}">
                        <div class="rule-info">
                            <div style="margin-bottom:0.3rem;">
                                <span class="pill ${badge.cls}">${badge.label}</span>
                            </div>
                            <div class="rule-name">${esc(r.name)}</div>
                            <div class="rule-trigger">${esc(r.trigger_condition)}</div>
                        </div>
                        <div class="rule-controls">
                            <label class="toggle-switch" aria-label="Toggle rule ${esc(r.name)}">
                                <input type="checkbox" class="js-rule-toggle" data-id="${r.id}" ${r.is_enabled ? 'checked' : ''}>
                                <span class="toggle-track"></span>
                            </label>
                            <button type="button" class="btn btn-danger btn-xs js-rule-delete" data-id="${r.id}">Delete</button>
                        </div>
                    </article>
                `);
            });
        },

        createRule() {
            const payload = {
                action: 'create',
                preset_id: this.getSiteId(),
                name: String($('#ruleNameInput').val() || '').trim(),
                rule_type: $('#ruleTypeSelect').val(),
                threshold_value: $('#ruleThresholdInput').val(),
                start_hour: $('#ruleStartHour').val(),
                end_hour: $('#ruleEndHour').val(),
                is_enabled: true
            };

            window.VoltGridApp.postJson('api/schedules.php', payload)
                .done((res) => {
                    $('#newRuleCard').addClass('hidden');
                    window.VoltGridApp.showNotice('Rule Saved', res.message || 'Smart rule added.', 'success');
                    this.loadRules(this.getSiteId());
                })
                .fail((xhr) => {
                    const msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Could not save rule.';
                    window.VoltGridApp.showNotice('Error', msg, 'error');
                });
        },

        toggleRule(id, enabled) {
            $('#rule-card-' + id).toggleClass('is-disabled', !enabled);
            window.VoltGridApp.postJson('api/schedules.php', {
                action: 'toggle',
                id: id,
                is_enabled: enabled
            }).fail(() => {
                this.loadRules(this.getSiteId());
            });
        },

        deleteRule(id) {
            window.VoltGridApp.postJson('api/schedules.php', {
                action: 'delete',
                id: id
            }).done(() => {
                window.VoltGridApp.showNotice('Deleted', 'Smart rule removed.', 'success');
                this.loadRules(this.getSiteId());
            });
        }
    };

    $(function () { SchedulesPage.init(); });
})(jQuery);
</script>

