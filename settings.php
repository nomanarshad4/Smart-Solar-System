<?php
/**
 * =============================================================================
 * VoltGrid — Solar Hardware, Tariff Rates & Account Settings
 * File: /settings.php
 * =============================================================================
 * Lets users customize their Solar Capacity (kW), Home Battery Capacity (kWh),
 * Battery Reserve Floor (%), Grid Limit (kW), and Pakistani Peak / Off-Peak
 * PKR electricity rates saved directly in MySQL via /api/settings.php.
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$currentUser = $_SESSION['voltgrid_user'] ?? null;

render_page_start(
    'Settings & Account',
    'settings',
    'Customize your solar panel size, battery protection floor, local PKR electricity rates, and account.'
);
?>

<div class="two-col-grid">
    <!-- Left: Solar System & Local Tariff Settings Form -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">System &amp; Tariff Configuration</h2>
                <p id="settingsSiteSubtitle" class="card-subtitle">Editing hardware specs and PKR/kWh rates for your active location.</p>
            </div>
        </div>
        <div class="card-body">
            <form id="systemSettingsForm" class="form-grid">
                <div class="form-field">
                    <label for="setSolarKw">Solar Panel Capacity (kW)</label>
                    <input type="number" id="setSolarKw" class="form-input num" step="0.1" min="0.5" max="500" required>
                    <span class="form-hint">Total installed solar array size (e.g., 5.0 kW for a typical home)</span>
                </div>

                <div class="form-field">
                    <label for="setBatteryKwh">Home Battery Capacity (kWh)</label>
                    <input type="number" id="setBatteryKwh" class="form-input num" step="0.01" min="0.5" max="500" required>
                    <span class="form-hint">Usable lithium / tubular battery bank size (e.g., 5.12 kWh)</span>
                </div>

                <div class="form-field">
                    <label for="setReservePct">Battery Reserve Floor (%)</label>
                    <input type="number" id="setReservePct" class="form-input num" step="1" min="5" max="80" required>
                    <span class="form-hint">VoltGrid stops discharging here to extend battery lifespan</span>
                </div>

                <div class="form-field">
                    <label for="setGridKw">Grid Connection Limit (kW)</label>
                    <input type="number" id="setGridKw" class="form-input num" step="0.5" min="1" max="500" required>
                    <span class="form-hint">Maximum utility power your main breaker supports</span>
                </div>

                <div class="form-field full-span">
                    <label for="setProvider">Utility Provider / Tariff Plan</label>
                    <input type="text" id="setProvider" class="form-input" maxlength="80" placeholder="e.g., IESCO / LESCO Domestic TOU">
                </div>

                <div class="form-field">
                    <label for="setPeakRate">Peak Rate (PKR / kWh)</label>
                    <input type="number" id="setPeakRate" class="form-input num" step="0.1" min="1" max="500" required>
                    <span class="form-hint">Evening peak hours (6:00 PM – 10:00 PM)</span>
                </div>

                <div class="form-field">
                    <label for="setOffpeakRate">Off-Peak Rate (PKR / kWh)</label>
                    <input type="number" id="setOffpeakRate" class="form-input num" step="0.1" min="1" max="500" required>
                    <span class="form-hint">Standard daytime &amp; late-night rate</span>
                </div>

                <div class="form-field full-span">
                    <label for="setExportCredit">Net-Metering Export Credit (PKR / kWh)</label>
                    <input type="number" id="setExportCredit" class="form-input num" step="0.1" min="0" max="500" required>
                    <span class="form-hint">Credit earned per kWh of surplus solar exported to the grid</span>
                </div>

                <div class="form-field full-span" style="flex-direction:row;justify-content:flex-end;">
                    <button type="submit" id="saveSettingsBtn" class="btn btn-primary">Save Settings</button>
                </div>
            </form>
        </div>
    </section>

    <!-- Right: Account Card & Quick Preferences -->
    <div style="display:flex;flex-direction:column;gap:1.25rem;">
        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Account &amp; Session</h2>
            </div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:0.9rem;">
                <?php if (is_array($currentUser)): ?>
                    <div>
                        <div style="font-size:0.8rem;color:var(--text-muted);">Signed in as</div>
                        <div style="font-size:1.05rem;font-weight:700;margin-top:0.15rem;">
                            <?php echo htmlspecialchars((string) $currentUser['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div style="font-size:0.86rem;color:var(--text-secondary);">
                            <?php echo htmlspecialchars((string) $currentUser['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                    <div>
                        <span class="pill pill-solar">
                            <?php echo ($currentUser['role'] ?? '') === 'demo' ? 'Demo Account Active' : 'Registered Owner'; ?>
                        </span>
                    </div>
                    <div style="display:flex;gap:0.6rem;flex-wrap:wrap;">
                        <a href="login.php" class="btn btn-soft btn-sm">Switch Account</a>
                        <button type="button" id="settingsLogoutBtn" class="btn btn-danger btn-sm">Sign Out</button>
                    </div>
                <?php else: ?>
                    <p style="font-size:0.88rem;color:var(--text-secondary);">
                        You are browsing in Guest Mode. Sign in, create an account, or use the 1-click Demo User option to explore all features..
                    </p>
                    <a href="login.php" class="btn btn-primary">Sign In or Create Account</a>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h2 class="card-title">About VoltGrid Engine</h2>
            </div>
            <div class="card-body" style="font-size:0.86rem;color:var(--text-secondary);display:flex;flex-direction:column;gap:0.55rem;">
                <p><strong>Optimizer:</strong> C++17 native engine via secure <code>proc_open()</code> pipes with automatic PHP 8 fallback.</p>
                <p><strong>Security:</strong> Native PDO prepared statements, 256-bit CSRF tokens (<code>hash_equals</code>), and <code>password_hash()</code> accounts.</p>
                <p><strong>Voice Assistant:</strong> Offline-first rule engine + optional server-side LLM enrichment via <code>.env</code>.</p>
            </div>
        </section>
    </div>
</div>

<?php
render_page_end();
?>
<script>
(function ($) {
    'use strict';

    const SettingsPage = {
        init() {
            $('#systemSettingsForm').on('submit', (e) => {
                e.preventDefault();
                this.saveSettings();
            });

            $('#settingsLogoutBtn').on('click', () => {
                window.VoltGridApp.postJson('api/auth.php', { action: 'logout' })
                    .done(() => { window.location.href = 'login.php'; });
            });

            $(document).on('voltgrid:presetready', (e, preset) => {
                this.loadSettings(preset.id);
            });
        },

        getSiteId() {
            return (window.VoltGridApp && window.VoltGridApp.currentPreset)
                ? window.VoltGridApp.currentPreset.id
                : 1;
        },

        loadSettings(presetId) {
            $.getJSON('api/settings.php', { preset_id: presetId })
                .done((res) => {
                    if (!res || !res.ok || !res.settings) return;
                    const s = res.settings;
                    $('#settingsSiteSubtitle').text('Editing configuration for: ' + s.name);
                    $('#setSolarKw').val(s.solar_capacity_kw);
                    $('#setBatteryKwh').val(s.battery_kwh);
                    $('#setReservePct').val(s.reserve_floor_pct);
                    $('#setGridKw').val(s.grid_max_kw);
                    $('#setProvider').val(s.provider_name);
                    $('#setPeakRate').val(s.peak_rate_pkr);
                    $('#setOffpeakRate').val(s.offpeak_rate_pkr);
                    $('#setExportCredit').val(s.export_credit_pkr);
                });
        },

        saveSettings() {
            const payload = {
                preset_id: this.getSiteId(),
                solar_capacity_kw: parseFloat($('#setSolarKw').val()) || 5.0,
                battery_kwh: parseFloat($('#setBatteryKwh').val()) || 5.12,
                reserve_floor_pct: parseInt($('#setReservePct').val(), 10) || 20,
                grid_max_kw: parseFloat($('#setGridKw').val()) || 5.0,
                provider_name: String($('#setProvider').val() || '').trim(),
                peak_rate_pkr: parseFloat($('#setPeakRate').val()) || 55.50,
                offpeak_rate_pkr: parseFloat($('#setOffpeakRate').val()) || 43.20,
                export_credit_pkr: parseFloat($('#setExportCredit').val()) || 22.00
            };

            $('#saveSettingsBtn').prop('disabled', true).text('Saving...');
            window.VoltGridApp.postJson('api/settings.php', payload)
                .done((res) => {
                    window.VoltGridApp.showNotice('Settings Saved', res.message || 'Configuration updated.', 'success');
                    window.VoltGridApp.loadPresets();
                })
                .fail((xhr) => {
                    const msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Could not save settings.';
                    window.VoltGridApp.showNotice('Save Failed', msg, 'error');
                })
                .always(() => {
                    $('#saveSettingsBtn').prop('disabled', false).text('Save Settings');
                });
        }
    };

    $(function () { SettingsPage.init(); });
})(jQuery);
</script>

