/**
 * =============================================================================
 * VoltGrid — Clean Consumer Power Flow Visual (Light & Dark Mode Aware)
 * File: /assets/js/canvas_grid.js
 * =============================================================================
 * Renders an intuitive, Tesla-Energy / Apple-Home-inspired live power flow:
 *   - Solar Panels  (Top-Left)     -> Emerald (#059669 / #10B981)
 *   - Grid Power    (Bottom-Left)  -> Blue    (#0284C7 / #38BDF8) / Crimson Outage
 *   - Home Hub      (Center)       -> Clean energy router connecting everything
 *   - Home Battery  (Bottom-Center)-> Amber   (#D97706 / #F59E0B) with % charge bar
 *   - Your Home     (Right)        -> Must Stay On / Important / Can Pause loads
 *
 * Crisp HiDPI scaling (devicePixelRatio + ResizeObserver), zero scrollbars.
 * =============================================================================
 */

(function (window) {
    'use strict';

    const THEMES = {
        light: {
            bg: '#EDE5D4',
            card: 'rgba(252, 249, 242, 0.9)',
            cardSubtle: '#E6DEC9',
            border: 'rgba(28, 25, 23, 0.15)',
            lineIdle: '#C4B9A5',
            textPrimary: '#1C1917',
            textSecondary: '#44403C',
            textMuted: '#78716C',
            solar: '#C26D1F',
            solarSoft: 'rgba(194, 109, 31, 0.12)',
            battery: '#B84324',
            batterySoft: 'rgba(184, 67, 36, 0.12)',
            grid: '#3B6E4C',
            gridSoft: 'rgba(59, 110, 76, 0.12)',
            danger: '#B91C1C',
            dangerSoft: 'rgba(185, 28, 28, 0.12)'
        },
        dark: {
            bg: '#161412',
            card: 'rgba(28, 25, 23, 0.86)',
            cardSubtle: '#292524',
            border: 'rgba(245, 239, 230, 0.14)',
            lineIdle: '#44403C',
            textPrimary: '#9EFF00',
            textSecondary: '#E6DEC9',
            textMuted: '#A8A08E',
            solar: '#9EFF00',
            solarSoft: 'rgba(224, 142, 54, 0.15)',
            battery: '#D95D39',
            batterySoft: 'rgba(217, 93, 57, 0.15)',
            grid: '#6B9E78',
            gridSoft: 'rgba(107, 158, 120, 0.15)',
            danger: '#DC4C3E',
            dangerSoft: 'rgba(220, 76, 62, 0.15)'
        }
    };

    const FONT_SANS = '"Space Grotesk", "Inter", -apple-system, BlinkMacSystemFont, sans-serif';
    const FONT_MONO = '"IBM Plex Mono", Consolas, monospace';

    function roundedRectPath(ctx, x, y, w, h, r) {
        const radius = Math.min(r, w / 2, h / 2);
        ctx.beginPath();
        ctx.moveTo(x + radius, y);
        ctx.arcTo(x + w, y, x + w, y + h, radius);
        ctx.arcTo(x + w, y + h, x, y + h, radius);
        ctx.arcTo(x, y + h, x, y, radius);
        ctx.arcTo(x, y, x + w, y, radius);
        ctx.closePath();
    }

    const VoltGridCanvas = {
        canvas: null,
        ctx: null,
        width: 820,
        height: 340,
        dpr: 1,
        animId: null,
        lastTs: 0,

        phases: { solar: 0, grid: 0, battery: 0, home: 0 },

        state: {
            solarCapacityKw: 5.0,
            cloudCoverPct: 20,
            liveSolarWatts: 4000,
            solarSuppliedWatts: 1800,
            solarToBatteryWatts: 1200,
            batterySocPct: 75,
            reserveFloorPct: 20,
            batteryNetFlowWatts: 1200,
            backupHoursLeft: 2.5,
            gridAvailable: true,
            isPeakHour: false,
            gridSuppliedWatts: 0,
            gridExportWatts: 1000,
            servedLoadWatts: 1800,
            shedLoadWatts: 0,
            activeCount: 5,
            shedCount: 0,
            tiers: {
                1: { servedW: 410, reqW: 410, shedCount: 0, activeCount: 4 },
                2: { servedW: 110, reqW: 110, shedCount: 0, activeCount: 1 },
                3: { servedW: 1350, reqW: 1350, shedCount: 0, activeCount: 1 }
            }
        },

        getPalette() {
            const theme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
            return THEMES[theme];
        },

        init(canvasId) {
            this.canvas = document.getElementById(canvasId);
            if (!this.canvas || !this.canvas.getContext) return;
            this.ctx = this.canvas.getContext('2d');
            this.resize();

            if (typeof ResizeObserver !== 'undefined') {
                const ro = new ResizeObserver(() => this.resize());
                ro.observe(this.canvas);
            } else {
                window.addEventListener('resize', () => this.resize());
            }

            if (this.animId) {
                window.cancelAnimationFrame(this.animId);
            }

            this.lastTs = performance.now();
            const tick = (now) => {
                const dt = Math.min(0.08, Math.max(0.001, (now - this.lastTs) / 1000));
                this.lastTs = now;
                if (!document.hidden) {
                    this.step(dt);
                    this.render();
                }
                this.animId = window.requestAnimationFrame(tick);
            };
            this.animId = window.requestAnimationFrame(tick);
        },

        resize() {
            if (!this.canvas || !this.ctx) return;
            const rect = this.canvas.getBoundingClientRect();
            const cssW = Math.max(300, Math.floor(rect.width || 820));
            const cssH = Math.max(280, Math.floor(rect.height || 340));
            const dpr = Math.min(window.devicePixelRatio || 1, 2.5);

            if (this.width !== cssW || this.height !== cssH || this.dpr !== dpr) {
                this.width = cssW;
                this.height = cssH;
                this.dpr = dpr;
                this.canvas.width = Math.round(cssW * dpr);
                this.canvas.height = Math.round(cssH * dpr);
            }
            this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        },

        updateState(next) {
            if (!next || typeof next !== 'object') return;
            this.state = Object.assign({}, this.state, next);
            if (next.tiers) this.state.tiers = next.tiers;
        },

        speedFor(watts) {
            const w = Math.abs(watts || 0);
            if (w < 1) return 0;
            return Math.min(180, 38 + Math.sqrt(w) * 1.9);
        },

        step(dt) {
            const s = this.state;
            const wrap = 10000;

            if (s.liveSolarWatts > 1) {
                this.phases.solar = (this.phases.solar + this.speedFor(s.liveSolarWatts) * dt) % wrap;
            }
            if (s.gridAvailable) {
                if (s.gridSuppliedWatts > 1) {
                    this.phases.grid = (this.phases.grid + this.speedFor(s.gridSuppliedWatts) * dt) % wrap;
                } else if (s.gridExportWatts > 1) {
                    this.phases.grid = (this.phases.grid - this.speedFor(s.gridExportWatts) * dt + wrap) % wrap;
                }
            }
            if (Math.abs(s.batteryNetFlowWatts) > 1) {
                const dir = s.batteryNetFlowWatts > 0 ? 1 : -1;
                this.phases.battery = (this.phases.battery + dir * this.speedFor(s.batteryNetFlowWatts) * dt + wrap) % wrap;
            }
            if (s.servedLoadWatts > 1) {
                this.phases.home = (this.phases.home + this.speedFor(s.servedLoadWatts) * dt) % wrap;
            }
        },

        fmtKw(watts) {
            return ((watts || 0) / 1000).toFixed(2) + ' kW';
        },

        render() {
            const ctx = this.ctx;
            if (!ctx) return;

            const W = this.width;
            const H = this.height;
            const s = this.state;
            const P = this.getPalette();
            const compact = W < 620;

            // Clean soft canvas surface
            ctx.fillStyle = P.bg;
            ctx.fillRect(0, 0, W, H);

            // Responsive geometry
            const padX = compact ? 10 : 22;
            const sideW = compact ? Math.floor(W * 0.31) : Math.min(210, Math.floor(W * 0.255));
            const rightW = compact ? Math.floor(W * 0.33) : Math.min(235, Math.floor(W * 0.285));
            const centerW = compact ? Math.floor(W * 0.22) : Math.min(165, Math.floor(W * 0.205));

            const leftX = padX;
            const rightX = W - padX - rightW;
            const centerX = Math.round((leftX + sideW + rightX) / 2 - centerW / 2);

            const solarBox = { x: leftX, y: 18, w: sideW, h: 128 };
            const gridBox  = { x: leftX, y: H - 146, w: sideW, h: 128 };
            const hubBox   = { x: centerX, y: 42, w: centerW, h: 92 };
            const battBox  = { x: centerX, y: H - 146, w: centerW, h: 128 };
            const homeBox  = { x: rightX, y: 18, w: rightW, h: H - 36 };

            const hubMidY = hubBox.y + Math.round(hubBox.h / 2);

            // 1. Connecting Flow Lines
            // Solar -> Hub
            this.drawFlowLine(ctx, P, [
                { x: solarBox.x + solarBox.w, y: solarBox.y + 64 },
                { x: hubBox.x, y: solarBox.y + 64 }
            ], {
                color: P.solar,
                active: s.liveSolarWatts > 1,
                phase: this.phases.solar
            });

            // Grid <-> Hub
            const gMidX = Math.round((gridBox.x + gridBox.w + hubBox.x) / 2);
            const gridPath = [
                { x: gridBox.x + gridBox.w, y: gridBox.y + 60 },
                { x: gMidX, y: gridBox.y + 60 },
                { x: gMidX, y: hubBox.y + hubBox.h - 22 },
                { x: hubBox.x, y: hubBox.y + hubBox.h - 22 }
            ];
            if (!s.gridAvailable) {
                this.drawFlowLine(ctx, P, gridPath, { color: P.danger, active: false, dashed: true, broken: true });
            } else if (s.gridSuppliedWatts > 1) {
                this.drawFlowLine(ctx, P, gridPath, { color: P.grid, active: true, phase: this.phases.grid });
            } else if (s.gridExportWatts > 1) {
                this.drawFlowLine(ctx, P, gridPath, { color: P.solar, active: true, phase: this.phases.grid });
            } else {
                this.drawFlowLine(ctx, P, gridPath, { color: P.grid, active: false });
            }

            // Hub <-> Home Battery
            const bFlow = s.batteryNetFlowWatts || 0;
            const bAtFloor = s.batterySocPct <= s.reserveFloorPct;
            this.drawFlowLine(ctx, P, [
                { x: hubBox.x + Math.round(hubBox.w / 2), y: hubBox.y + hubBox.h },
                { x: battBox.x + Math.round(battBox.w / 2), y: battBox.y }
            ], {
                color: bFlow > 1 ? P.solar : (bAtFloor && !s.gridAvailable ? P.danger : P.battery),
                active: Math.abs(bFlow) > 1,
                dashed: bAtFloor && Math.abs(bFlow) <= 1,
                phase: this.phases.battery
            });

            // Hub -> Your Home
            const homeColor = s.shedLoadWatts > 0 ? P.battery : (s.gridSuppliedWatts > s.solarSuppliedWatts ? P.grid : P.solar);
            this.drawFlowLine(ctx, P, [
                { x: hubBox.x + hubBox.w, y: hubMidY },
                { x: homeBox.x, y: hubMidY }
            ], {
                color: homeColor,
                active: s.servedLoadWatts > 1,
                phase: this.phases.home
            });

            // 2. Render Clean Consumer Cards
            this.drawSolarCard(ctx, P, solarBox, s, compact);
            this.drawGridCard(ctx, P, gridBox, s, compact);
            this.drawHubCard(ctx, P, hubBox, s, compact);
            this.drawBatteryCard(ctx, P, battBox, s, compact);
            this.drawHomeCard(ctx, P, homeBox, s, compact);
        },

        drawFlowLine(ctx, P, pts, opts) {
            const segs = [];
            let totalLen = 0;
            for (let i = 0; i < pts.length - 1; i++) {
                const len = Math.hypot(pts[i + 1].x - pts[i].x, pts[i + 1].y - pts[i].y);
                if (len > 0) {
                    segs.push({ a: pts[i], b: pts[i + 1], len, start: totalLen });
                    totalLen += len;
                }
            }
            if (totalLen < 2) return;

            ctx.save();
            ctx.beginPath();
            ctx.moveTo(pts[0].x, pts[0].y);
            for (let i = 1; i < pts.length; i++) ctx.lineTo(pts[i].x, pts[i].y);
            ctx.lineJoin = 'round';
            ctx.lineWidth = opts.active ? 3 : 2;
            ctx.strokeStyle = opts.broken ? P.danger : (opts.active ? opts.color : P.lineIdle);
            if (opts.active) ctx.globalAlpha = 0.35;
            if (opts.dashed) ctx.setLineDash([6, 6]);
            ctx.stroke();
            ctx.setLineDash([]);
            ctx.globalAlpha = 1;

            if (opts.active) {
                const spacing = 42;
                const offset = ((opts.phase % spacing) + spacing) % spacing;
                for (let d = offset; d < totalLen; d += spacing) {
                    const pt = this.pointOn(segs, d);
                    if (!pt) continue;
                    ctx.beginPath();
                    ctx.arc(pt.x, pt.y, 4.2, 0, Math.PI * 2);
                    ctx.fillStyle = opts.color;
                    ctx.fill();
                }
            }

            if (opts.broken) {
                const mid = this.pointOn(segs, totalLen * 0.5);
                if (mid) {
                    ctx.beginPath();
                    ctx.arc(mid.x, mid.y, 9, 0, Math.PI * 2);
                    ctx.fillStyle = P.dangerSoft;
                    ctx.fill();
                    ctx.strokeStyle = P.danger;
                    ctx.lineWidth = 1.6;
                    ctx.stroke();
                    ctx.beginPath();
                    ctx.moveTo(mid.x - 3.5, mid.y - 3.5);
                    ctx.lineTo(mid.x + 3.5, mid.y + 3.5);
                    ctx.moveTo(mid.x + 3.5, mid.y - 3.5);
                    ctx.lineTo(mid.x - 3.5, mid.y + 3.5);
                    ctx.stroke();
                }
            }
            ctx.restore();
        },

        pointOn(segs, dist) {
            for (let i = 0; i < segs.length; i++) {
                const sg = segs[i];
                if (dist <= sg.start + sg.len) {
                    const t = (dist - sg.start) / sg.len;
                    return { x: sg.a.x + (sg.b.x - sg.a.x) * t, y: sg.a.y + (sg.b.y - sg.a.y) * t };
                }
            }
            return null;
        },

        drawCardBase(ctx, P, box, borderColor, bgFill) {
            ctx.save();
            roundedRectPath(ctx, box.x, box.y, box.w, box.h, 12);
            ctx.fillStyle = bgFill || P.card;
            ctx.fill();
            ctx.strokeStyle = borderColor || P.border;
            ctx.lineWidth = 1.2;
            ctx.stroke();
            ctx.restore();
        },

        drawSolarCard(ctx, P, box, s, compact) {
            const active = s.liveSolarWatts > 1;
            this.drawCardBase(ctx, P, box, active ? P.solar : P.border, P.card);

            ctx.save();
            // Emerald dot + title
            ctx.beginPath();
            ctx.arc(box.x + 16, box.y + 22, 4.5, 0, Math.PI * 2);
            ctx.fillStyle = active ? P.solar : P.textMuted;
            ctx.fill();

            ctx.font = '600 12px ' + FONT_SANS;
            ctx.fillStyle = P.textSecondary;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'middle';
            ctx.fillText('Solar Panels', box.x + 28, box.y + 22);

            ctx.font = '700 ' + (compact ? '17px ' : '20px ') + FONT_MONO;
            ctx.fillStyle = active ? P.solar : P.textMuted;
            ctx.fillText(this.fmtKw(s.liveSolarWatts), box.x + 14, box.y + 56);

            ctx.font = '500 11px ' + FONT_SANS;
            ctx.fillStyle = P.textMuted;
            ctx.fillText(Math.round(s.liveSolarWatts).toLocaleString() + ' W · ' + Math.round(s.cloudCoverPct) + '% clouds', box.x + 14, box.y + 82);

            // Clean progress bar
            const pct = Math.min(1, Math.max(0, (s.liveSolarWatts || 0) / Math.max(1, (s.solarCapacityKw || 1) * 1000)));
            const bx = box.x + 14, by = box.y + box.h - 22, bw = box.w - 28;
            roundedRectPath(ctx, bx, by, bw, 7, 4);
            ctx.fillStyle = P.cardSubtle;
            ctx.fill();
            if (pct > 0.01) {
                roundedRectPath(ctx, bx, by, Math.max(8, bw * pct), 7, 4);
                ctx.fillStyle = P.solar;
                ctx.fill();
            }
            ctx.restore();
        },

        drawGridCard(ctx, P, box, s, compact) {
            const online = !!s.gridAvailable;
            this.drawCardBase(ctx, P, box, online ? P.border : P.danger, online ? P.card : P.dangerSoft);

            ctx.save();
            ctx.beginPath();
            ctx.arc(box.x + 16, box.y + 22, 4.5, 0, Math.PI * 2);
            ctx.fillStyle = online ? P.grid : P.danger;
            ctx.fill();

            ctx.font = '600 12px ' + FONT_SANS;
            ctx.fillStyle = online ? P.textSecondary : P.danger;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'middle';
            ctx.fillText('Grid Power', box.x + 28, box.y + 22);

            ctx.font = '700 ' + (compact ? '16px ' : '19px ') + FONT_MONO;
            if (!online) {
                ctx.fillStyle = P.danger;
                ctx.fillText('Outage', box.x + 14, box.y + 56);
            } else if (s.gridExportWatts > 1) {
                ctx.fillStyle = P.solar;
                ctx.fillText('Export ' + this.fmtKw(s.gridExportWatts), box.x + 14, box.y + 56);
            } else {
                ctx.fillStyle = s.gridSuppliedWatts > 1 ? P.grid : P.textPrimary;
                ctx.fillText(this.fmtKw(s.gridSuppliedWatts), box.x + 14, box.y + 56);
            }

            ctx.font = '500 11px ' + FONT_SANS;
            ctx.fillStyle = online ? P.textMuted : P.danger;
            ctx.fillText(
                online ? (s.isPeakHour ? 'Peak tariff hours (6–10 PM)' : 'Off-peak tariff active') : 'Disconnected safely',
                box.x + 14,
                box.y + 84
            );

            ctx.fillStyle = P.textMuted;
            ctx.fillText(
                online ? (s.gridExportWatts > 1 ? 'Earning net-metering credit' : 'Connected & ready') : 'Running on solar & battery',
                box.x + 14,
                box.y + 104
            );
            ctx.restore();
        },

        drawHubCard(ctx, P, box, s, compact) {
            this.drawCardBase(ctx, P, box, P.border, P.card);
            ctx.save();
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';

            ctx.font = '600 11px ' + FONT_SANS;
            ctx.fillStyle = P.textMuted;
            ctx.fillText('Smart Inverter', box.x + box.w / 2, box.y + 24);

            ctx.font = '700 ' + (compact ? '15px ' : '17px ') + FONT_MONO;
            ctx.fillStyle = P.textPrimary;
            ctx.fillText(this.fmtKw(s.servedLoadWatts), box.x + box.w / 2, box.y + 50);

            ctx.font = '600 10.5px ' + FONT_SANS;
            ctx.fillStyle = s.gridAvailable ? P.solar : P.battery;
            ctx.fillText(s.gridAvailable ? 'Grid-Connected' : 'Backup Mode', box.x + box.w / 2, box.y + 74);
            ctx.restore();
        },

        drawBatteryCard(ctx, P, box, s, compact) {
            const soc = Math.max(0, Math.min(100, s.batterySocPct || 0));
            const floor = Math.max(0, Math.min(95, s.reserveFloorPct || 20));
            const low = soc <= floor;
            const flow = s.batteryNetFlowWatts || 0;

            this.drawCardBase(ctx, P, box, low ? P.danger : P.border, P.card);

            ctx.save();
            ctx.beginPath();
            ctx.arc(box.x + 14, box.y + 22, 4.5, 0, Math.PI * 2);
            ctx.fillStyle = low ? P.danger : (flow > 1 ? P.solar : P.battery);
            ctx.fill();

            ctx.font = '600 12px ' + FONT_SANS;
            ctx.fillStyle = P.textSecondary;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'middle';
            ctx.fillText('Home Battery', box.x + 25, box.y + 22);

            ctx.font = '700 ' + (compact ? '16px ' : '19px ') + FONT_MONO;
            ctx.fillStyle = low ? P.danger : P.textPrimary;
            ctx.fillText(Math.round(soc) + '%', box.x + 14, box.y + 52);

            ctx.font = '500 11px ' + FONT_SANS;
            ctx.fillStyle = flow > 1 ? P.solar : (flow < -1 ? P.battery : P.textMuted);
            const flowTxt = flow > 1
                ? 'Charging +' + Math.round(flow).toLocaleString() + ' W'
                : (flow < -1 ? 'Powering -' + Math.round(Math.abs(flow)).toLocaleString() + ' W' : (low ? 'Protected at ' + Math.round(floor) + '%' : 'Standing by'));
            ctx.fillText(flowTxt, box.x + 14, box.y + 78);

            // Battery gauge with reserve mark
            const bx = box.x + 14, by = box.y + box.h - 24, bw = box.w - 28;
            roundedRectPath(ctx, bx, by, bw, 8, 4);
            ctx.fillStyle = P.cardSubtle;
            ctx.fill();
            if (soc > 0) {
                roundedRectPath(ctx, bx, by, Math.max(8, bw * (soc / 100)), 8, 4);
                ctx.fillStyle = low ? P.danger : (flow > 1 ? P.solar : P.battery);
                ctx.fill();
            }
            const fx = bx + bw * (floor / 100);
            ctx.strokeStyle = P.danger;
            ctx.lineWidth = 1.6;
            ctx.beginPath();
            ctx.moveTo(fx, by - 3);
            ctx.lineTo(fx, by + 11);
            ctx.stroke();
            ctx.restore();
        },

        drawHomeCard(ctx, P, box, s, compact) {
            this.drawCardBase(ctx, P, box, s.shedLoadWatts > 0 ? P.battery : P.border, P.card);

            ctx.save();
            ctx.font = '700 13px ' + FONT_SANS;
            ctx.fillStyle = P.textPrimary;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'middle';
            ctx.fillText('Your Home', box.x + 16, box.y + 24);

            ctx.font = '700 ' + (compact ? '18px ' : '22px ') + FONT_MONO;
            ctx.fillStyle = P.textPrimary;
            ctx.fillText(this.fmtKw(s.servedLoadWatts), box.x + 16, box.y + 56);

            ctx.font = '500 11px ' + FONT_SANS;
            ctx.fillStyle = s.shedLoadWatts > 0 ? P.danger : P.solar;
            ctx.fillText(
                s.shedLoadWatts > 0
                    ? Math.round(s.shedLoadWatts).toLocaleString() + ' W auto-paused safely'
                    : 'All active appliances running',
                box.x + 16,
                box.y + 80
            );

            // Friendly 3-Tier Breakdown inside Home Card
            const rows = [
                { num: 1, title: 'Must Stay On', color: P.solar },
                { num: 2, title: 'Important',    color: P.grid },
                { num: 3, title: 'Can Pause',    color: P.battery }
            ];

            let y = box.y + 106;
            const rowH = Math.floor((box.h - 122) / 3);

            rows.forEach((r) => {
                const td = (s.tiers && s.tiers[r.num]) ? s.tiers[r.num] : { servedW: 0, reqW: 0, shedCount: 0, activeCount: 0 };
                const isPaused = td.shedCount > 0;

                roundedRectPath(ctx, box.x + 14, y, box.w - 28, rowH - 8, 8);
                ctx.fillStyle = isPaused ? P.dangerSoft : P.cardSubtle;
                ctx.fill();

                // Left accent pill
                ctx.fillStyle = isPaused ? P.danger : r.color;
                roundedRectPath(ctx, box.x + 14, y, 4, rowH - 8, 2);
                ctx.fill();

                ctx.font = '600 11.5px ' + FONT_SANS;
                ctx.fillStyle = P.textPrimary;
                ctx.fillText(r.title, box.x + 26, y + 17);

                ctx.font = '600 11px ' + FONT_MONO;
                ctx.fillStyle = isPaused ? P.danger : P.textSecondary;
                ctx.textAlign = 'right';
                ctx.fillText(Math.round(td.servedW).toLocaleString() + ' W', box.x + box.w - 22, y + 17);

                ctx.textAlign = 'left';
                ctx.font = '500 10.5px ' + FONT_SANS;
                ctx.fillStyle = isPaused ? P.danger : P.textMuted;
                ctx.fillText(
                    isPaused ? (td.shedCount + ' auto-paused') : (td.activeCount + ' running'),
                    box.x + 26,
                    y + rowH - 21
                );

                y += rowH;
            });

            ctx.restore();
        }
    };

    window.VoltGridCanvas = VoltGridCanvas;
})(window);
