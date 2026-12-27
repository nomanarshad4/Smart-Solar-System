<?php
/**
 * =============================================================================
 * VoltGrid — My Appliances (Full MySQL CRUD with Room & Priority Filters)
 * File: /appliances.php
 * =============================================================================
 * Allows homeowners and operators to Add, Edit, Toggle, Delete, and Filter
 * appliances by Room or Priority ("Must Stay On", "Important", "Can Pause").
 * Persists directly to MySQL via /api/appliances.php (PDO + CSRF).
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

render_page_start(
    'My Appliances',
    'appliances',
    'Add, edit, or organize your appliances by room and outage priority. Changes update the optimizer immediately.'
);
?>

<!-- ADD / EDIT APPLIANCE FORM CARD -->
<section id="applianceFormCard" class="card hidden" aria-labelledby="appFormTitle">
    <div class="card-header">
        <div>
            <h2 id="appFormTitle" class="card-title">Add New Appliance</h2>
            <p class="card-subtitle">Tell VoltGrid how much power this device uses and how important it is during an outage.</p>
        </div>
        <button type="button" id="closeAppFormBtn" class="btn btn-ghost btn-sm">Cancel</button>
    </div>
    <div class="card-body">
        <form id="applianceCrudForm" class="form-grid">
            <input type="hidden" id="editAppId" value="">

            <div class="form-field">
                <label for="appNameInput">Appliance Name</label>
                <input type="text" id="appNameInput" class="form-input" maxlength="120" required placeholder="e.g., Bedroom 1.5-Ton Inverter AC">
            </div>

            <div class="form-field">
                <label for="appRoomInput">Room / Area</label>
                <input type="text" id="appRoomInput" class="form-input" maxlength="60" required list="roomSuggestions" placeholder="e.g., Living Room, Kitchen, Study Room">
                <datalist id="roomSuggestions">
                    <option value="Living Room">
                    <option value="Kitchen">
                    <option value="Bedrooms">
                    <option value="Study Room">
                    <option value="Laundry Room">
                    <option value="Utility Area">
                    <option value="Main Lab">
                    <option value="Exam Room">
                    <option value="Waiting Room">
                </datalist>
            </div>

            <div class="form-field">
                <label for="appWattsInput">Power Usage (Watts)</label>
                <input type="number" id="appWattsInput" class="form-input num" min="1" max="50000" required placeholder="e.g., 1350">
                <span class="form-hint">Tip: LED bulb ~15W, Inverter Fan ~45W, Fridge ~180W, 1.5-Ton AC ~1350W</span>
            </div>

            <div class="form-field">
                <label for="appTierInput">Outage &amp; Peak Priority</label>
                <select id="appTierInput" class="form-select">
                    <option value="1">Must Stay On (Tier 1 — Wi-Fi, Lights, Fridge, Medical)</option>
                    <option value="2">Important (Tier 2 — Work PC, Water Motor, Microwave)</option>
                    <option value="3" selected>Can Pause (Tier 3 — AC, Iron, Washing Machine)</option>
                </select>
            </div>

            <div class="form-field full-span">
                <label style="display:inline-flex;align-items:center;gap:0.6rem;cursor:pointer;">
                    <input type="checkbox" id="appDefaultOnInput" checked>
                    <span>Switch this appliance ON by default</span>
                </label>
            </div>

            <div class="form-field full-span" style="flex-direction:row;justify-content:flex-end;gap:0.6rem;">
                <button type="button" id="cancelAppFormBtn" class="btn btn-soft">Cancel</button>
                <button type="submit" id="saveAppSubmitBtn" class="btn btn-primary">Save Appliance</button>
            </div>
        </form>
    </div>
</section>

<!-- SUMMARY COUNTERS -->
<section class="summary-grid-3" aria-label="Appliance Priority Breakdown">
    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Must Stay On</span>
            <span class="pill pill-solar">Tier 1</span>
        </div>
        <div class="stat-value"><span id="crudT1Watts">0</span><span class="stat-unit">W</span></div>
        <div id="crudT1Count" class="stat-meta">0 appliances</div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Important</span>
            <span class="pill pill-grid">Tier 2</span>
        </div>
        <div class="stat-value"><span id="crudT2Watts">0</span><span class="stat-unit">W</span></div>
        <div id="crudT2Count" class="stat-meta">0 appliances</div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Can Pause</span>
            <span class="pill pill-battery">Tier 3</span>
        </div>
        <div class="stat-value"><span id="crudT3Watts">0</span><span class="stat-unit">W</span></div>
        <div id="crudT3Count" class="stat-meta">0 appliances</div>
    </article>
</section>

<!-- APPLIANCE LIST WITH ROOM & PRIORITY FILTERS -->
<section class="card" aria-labelledby="allAppliancesHeading">
    <div class="card-header">
        <div>
            <h2 id="allAppliancesHeading" class="card-title">All Connected Appliances</h2>
            <p class="card-subtitle">Every appliance name is shown in full so you can manage rooms and priorities effortlessly.</p>
        </div>
        <button type="button" id="openAddAppBtn" class="btn btn-primary">+ Add New Appliance</button>
    </div>

    <div class="filter-bar">
        <input type="search" id="appSearchFilter" class="form-input" placeholder="Search appliance name...">
        <select id="appRoomFilter" class="form-select">
            <option value="all">All Rooms</option>
        </select>
        <select id="appTierFilter" class="form-select">
            <option value="all">All Priorities</option>
            <option value="1">Must Stay On</option>
            <option value="2">Important</option>
            <option value="3">Can Pause</option>
        </select>
    </div>

    <div id="crudApplianceList" class="appliance-stack">
        <div class="card-body" style="color:var(--text-muted);">Loading appliances...</div>
    </div>
</section>

<?php
render_page_end();
?>
<script>
(function ($) {
    'use strict';

    const AppliancesPage = {
        items: [],

        init() {
            $('#openAddAppBtn').on('click', () => this.openForm(null));
            $('#closeAppFormBtn, #cancelAppFormBtn').on('click', () => $('#applianceFormCard').addClass('hidden'));

            $('#appSearchFilter').on('input', () => this.renderList());
            $('#appRoomFilter, #appTierFilter').on('change', () => this.renderList());

            $('#applianceCrudForm').on('submit', (e) => {
                e.preventDefault();
                this.saveAppliance();
            });

            $(document).on('click', '.js-edit-app', (e) => {
                const id = parseInt($(e.currentTarget).data('id'), 10);
                const found = this.items.find((a) => a.id === id);
                if (found) this.openForm(found);
            });

            $(document).on('click', '.js-delete-app', (e) => {
                const id = parseInt($(e.currentTarget).data('id'), 10);
                this.deleteAppliance(id);
            });

            $(document).on('change', '.js-crud-default-toggle', (e) => {
                const id = parseInt($(e.currentTarget).data('id'), 10);
                const checked = $(e.currentTarget).is(':checked');
                this.toggleAppliance(id, checked);
            });

            $(document).on('voltgrid:presetready', (e, preset) => {
                this.loadFromDb(preset.id);
            });
        },

        getSiteId() {
            return (window.VoltGridApp && window.VoltGridApp.currentPreset)
                ? window.VoltGridApp.currentPreset.id
                : 1;
        },

        loadFromDb(presetId) {
            $.getJSON('api/appliances.php', { preset_id: presetId })
                .done((res) => {
                    if (res && res.ok) {
                        this.items = res.appliances || [];
                        this.populateRoomDropdown();
                        this.renderSummary();
                        this.renderList();
                    }
                })
                .fail(() => {
                    // Graceful fallback to preset memory if MySQL offline
                    if (window.VoltGridApp && window.VoltGridApp.appliances) {
                        this.items = window.VoltGridApp.appliances.slice();
                        this.populateRoomDropdown();
                        this.renderSummary();
                        this.renderList();
                    }
                });
        },

        populateRoomDropdown() {
            const currentVal = $('#appRoomFilter').val() || 'all';
            const rooms = Array.from(new Set(this.items.map((a) => a.room || 'General'))).sort();
            const $sel = $('#appRoomFilter').empty().append('<option value="all">All Rooms</option>');
            rooms.forEach((r) => $('<option>', { value: r, text: r }).appendTo($sel));
            if (rooms.includes(currentVal)) $sel.val(currentVal);
        },

        renderSummary() {
            const sums = { 1: { w: 0, c: 0 }, 2: { w: 0, c: 0 }, 3: { w: 0, c: 0 } };
            this.items.forEach((a) => {
                const t = [1, 2, 3].includes(Number(a.priority_tier)) ? Number(a.priority_tier) : 3;
                sums[t].w += Number(a.watts || a.wattage_w || 0);
                sums[t].c += 1;
            });
            [1, 2, 3].forEach((t) => {
                $('#crudT' + t + 'Watts').text(Math.round(sums[t].w).toLocaleString());
                $('#crudT' + t + 'Count').text(sums[t].c + (sums[t].c === 1 ? ' appliance' : ' appliances'));
            });
        },

        renderList() {
            const q = String($('#appSearchFilter').val() || '').trim().toLowerCase();
            const room = $('#appRoomFilter').val() || 'all';
            const tier = $('#appTierFilter').val() || 'all';
            const esc = window.VoltGridApp.escapeHtml;

            const filtered = this.items.filter((a) => {
                if (q && !String(a.name).toLowerCase().includes(q) && !String(a.room).toLowerCase().includes(q)) return false;
                if (room !== 'all' && (a.room || 'General') !== room) return false;
                if (tier !== 'all' && String(a.priority_tier) !== tier) return false;
                return true;
            });

            const $list = $('#crudApplianceList').empty();
            if (!filtered.length) {
                $list.html('<div class="card-body" style="color:var(--text-muted);">No appliances match your current filter. Click "+ Add New Appliance" to add one.</div>');
                return;
            }

            filtered.forEach((a) => {
                const pm = window.VoltGridApp.priorityMeta(Number(a.priority_tier));
                const watts = Number(a.watts || a.wattage_w || 0);
                $list.append(`
                    <div class="appliance-item">
                        <div class="appliance-left">
                            <label class="toggle-switch" aria-label="Toggle default state for ${esc(a.name)}">
                                <input type="checkbox" class="js-crud-default-toggle" data-id="${a.id}" ${a.default_on ? 'checked' : ''}>
                                <span class="toggle-track"></span>
                            </label>
                            <div class="appliance-text">
                                <div class="appliance-name">${esc(a.name)}</div>
                                <div class="appliance-sub">
                                    <span>Room: <strong>${esc(a.room || 'General')}</strong></span>
                                    <span>&middot;</span>
                                    <span class="pill ${pm.cls}">${pm.label}</span>
                                </div>
                            </div>
                        </div>
                        <div class="appliance-right">
                            <span class="watt-label">${Math.round(watts).toLocaleString()} W</span>
                            <button type="button" class="btn btn-soft btn-xs js-edit-app" data-id="${a.id}">Edit</button>
                            <button type="button" class="btn btn-danger btn-xs js-delete-app" data-id="${a.id}">Delete</button>
                        </div>
                    </div>
                `);
            });
        },

        openForm(item) {
            if (item) {
                $('#appFormTitle').text('Edit Appliance');
                $('#saveAppSubmitBtn').text('Update Appliance');
                $('#editAppId').val(String(item.id));
                $('#appNameInput').val(item.name);
                $('#appRoomInput').val(item.room || 'General');
                $('#appWattsInput').val(item.watts || item.wattage_w);
                $('#appTierInput').val(String(item.priority_tier));
                $('#appDefaultOnInput').prop('checked', !!item.default_on);
            } else {
                $('#appFormTitle').text('Add New Appliance');
                $('#saveAppSubmitBtn').text('Save Appliance');
                $('#editAppId').val('');
                $('#applianceCrudForm')[0].reset();
                $('#appTierInput').val('3');
                $('#appDefaultOnInput').prop('checked', true);
            }
            $('#applianceFormCard').removeClass('hidden');
            $('#appNameInput').trigger('focus');
        },

        saveAppliance() {
            const editId = parseInt($('#editAppId').val(), 10) || 0;
            const payload = {
                action: editId > 0 ? 'update' : 'create',
                id: editId,
                preset_id: this.getSiteId(),
                name: String($('#appNameInput').val() || '').trim(),
                room: String($('#appRoomInput').val() || 'General').trim(),
                wattage_w: parseInt($('#appWattsInput').val(), 10) || 0,
                priority_tier: parseInt($('#appTierInput').val(), 10) || 3,
                default_on: $('#appDefaultOnInput').is(':checked')
            };

            window.VoltGridApp.postJson('api/appliances.php', payload)
                .done((res) => {
                    $('#applianceFormCard').addClass('hidden');
                    window.VoltGridApp.showNotice('Saved', res.message || 'Appliance saved.', 'success');
                    this.loadFromDb(this.getSiteId());
                })
                .fail((xhr) => {
                    const msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Could not save appliance.';
                    window.VoltGridApp.showNotice('Save Error', msg, 'error');
                });
        },

        toggleAppliance(id, checked) {
            window.VoltGridApp.postJson('api/appliances.php', {
                action: 'toggle',
                id: id,
                default_on: checked
            }).done(() => {
                const target = this.items.find((a) => a.id === id);
                if (target) target.default_on = checked;
            });
        },

        deleteAppliance(id) {
            window.VoltGridApp.postJson('api/appliances.php', {
                action: 'delete',
                id: id
            }).done((res) => {
                window.VoltGridApp.showNotice('Removed', res.message || 'Appliance deleted.', 'success');
                this.loadFromDb(this.getSiteId());
            }).fail((xhr) => {
                const msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Could not delete appliance.';
                window.VoltGridApp.showNotice('Delete Error', msg, 'error');
            });
        }
    };

    $(function () { AppliancesPage.init(); });
})(jQuery);
</script>

