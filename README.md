# VoltGrid — Smart Solar System & Load Balancer

**A full-stack smart solar micro-grid manager, real-time load-shedding optimizer, and tariff-protection web platform built with C++17, PHP 8 (PDO), MySQL, HTML5 Canvas, and an interactive Voice & Chat Assistant.**

---

## Overview

Frequent utility grid outages (load-shedding) and steep evening Peak Time-of-Use (TOU) electricity tariffs (`18:00–22:00`, often exceeding **PKR 55–62/kWh**) make it difficult for homes, university computer labs, and medical clinics to keep essential equipment powered without damaging battery banks through deep discharge.

**VoltGrid** addresses this with a deterministic **C++17 optimization engine** (with automatic PHP 8 fallback), a hardened **PHP 8 + MySQL** backend, an **Alpine Eco-Glass multi-page dashboard**, animated **live power-flow schematics**, and a **hands-free Voice & Chat Energy Assistant**.

---

## Key Features

- **Home Overview (`index.php`):** Architectural hero stage with a compact live Energy Flow widget, plain-English live status banner, 4 real-time KPI cards (Solar Generation, Home Usage, Battery Backup Left, Today's Savings), full-width HiDPI HTML5 Canvas power-flow diagram, and quick appliance toggles.
- **My Appliances (`appliances.php`):** Full MySQL CRUD to add, edit, toggle, delete, search, and filter appliances by Room and Priority Tier (*Must Stay On*, *Important*, *Can Pause*) with custom neon-green dropdowns.
- **Smart Rules & Schedules (`schedules.php`):** Persistent automation rules for Peak-Hour Auto-Pause, Battery Health Protection, Low Solar Output Alerts, and custom time windows.
- **Outage & Weather Simulator (`simulator.php`):** Dedicated interactive lab with Cloud Cover & Battery SOC sliders, Grid Outage / Peak Tariff toggles, 1-click scenarios (*Sunny Midday*, *Peak Hours*, *Grid Outage*, *Low Battery*), and live preset switching across 3 Pakistani site profiles.
- **Bills & Analytics (`analytics.php`):** 24-Hour Solar vs. Home Usage canvas chart with shaded Peak Hours (`6–10 PM`), 30-day Monthly Electricity Bill Estimator (Before vs. After VoltGrid in PKR), and searchable Outage & Auto-Pause Event Audit Log.
- **Printable Energy Audit (`report.php`):** Clean black-on-white `@media print` A4 audit summary with cumulative PKR savings, CO₂ avoided (`0.48 kg CO₂/kWh`), and telemetry records.
- **Settings & Account (`settings.php`, `login.php`):** Editable Solar PV capacity, battery size, reserve floor, grid breaker limit, DISCO Peak/Off-Peak/Export PKR rates, plus secure `password_hash()` authentication and 1-click Demo User access.
- **Voice & Chat AI Orb (`assets/js/assistant.js`, `api/assistant.php`):** Dockable assistant using browser Web Speech API (`SpeechRecognition` + `speechSynthesis`) with an offline rule engine, optional server-side LLM enrichment, and live UI action commands (`TRIGGER_OUTAGE`, `RESTORE_GRID`, `SET_PEAK`, `SWITCH_PRESET`).
- **Light & Dark Themes:** Smooth sliding theme switcher persisted via `localStorage`, synced across CSS glassmorphism, SVG flow paths, and HTML5 Canvas visuals.

---

## Dispatch Merit Order

1. **Live Solar PV:** `solar_capacity_kw × 1000 × (1 - cloud_cover_pct / 100)` — dispatched first (free, zero carbon).
2. **Home Battery (BESS):** Discharged only while `battery_soc_pct > reserve_floor_pct` to prevent deep-cycle battery wear.
3. **Utility Grid (WAPDA/DISCO):** Available for all tiers Off-Peak; during **Peak TOU hours (18:00–22:00)**, **Tier 3 (Can Pause)** loads are automatically shed (`AUTO_SHED`) to prevent peak tariff charges.
4. **Post-Dispatch Accounting:** Surplus solar recharges the battery first, then exports via net-metering; computes `backup_hours_left`, `pkr_saved_per_hour`, `co2_saved_kg_per_hour`, and engine execution latency (`ms`).

---

## Tech Stack

| Layer | Technologies |
| :--- | :--- |
| **Optimization Engine** | Standard **C++17** (`engine/optimizer.cpp`, zero external dependencies) + identical **PHP 8** automatic fallback |
| **Backend & API** | **PHP 8.2** (PDO native prepared statements, `proc_open()` IPC pipes, CSRF `hash_equals()`, optional server-side cURL LLM) |
| **Database** | **MySQL 8.0+ / MariaDB 10.4+** (`utf8mb4`, InnoDB foreign keys, `CHECK` constraints) |
| **Frontend UI** | **HTML5**, **CSS3** (Alpine Eco-Glass + `Archivo` & `IBM Plex Mono` typography + `@media print`), **ES6+ JavaScript**, **jQuery 3.7**, **HiDPI HTML5 Canvas** |
| **Voice Interface** | Browser **Web Speech API** (`SpeechRecognition` / `speechSynthesis`) with graceful text fallback |

---

## Security Practices

- **Strict `.env` Isolation:** `.gitignore` blocks `.env`, `.env.*` (except `.env.example`), `*.key`, `*.pem`, `*.log`, and `.vercel/`. Never commit real database passwords or API keys.
- **SQL Injection Immunity:** All database queries use native PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`, `ERRMODE_EXCEPTION`).
- **CSRF Protection:** State-changing `POST` endpoints validate a 256-bit session-bound `X-CSRF-Token` using constant-time `hash_equals()`.
- **Command Injection Immunity:** `api/balance.php` runs the compiled C++17 binary strictly via `proc_open([$binaryPath], ..., ['bypass_shell' => true])` over JSON `stdin`/`stdout` pipes.
- **HTTP Hardening:** Responses emit `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, and `Referrer-Policy: strict-origin-when-cross-origin`.

---

## Repository Structure

```text
Smart-Solar-System/
├── index.php                  # Home Overview + Hero Live Energy Flow Diagram
├── appliances.php             # My Appliances (MySQL CRUD + Room/Priority filters)
├── schedules.php              # Smart Rules & Automation Schedules
├── simulator.php              # Outage & Weather Interactive Simulator Lab
├── analytics.php              # 24-Hour Chart, Monthly Bill Estimator & Event Log
├── settings.php               # Hardware Specs, PKR Tariffs & Account Settings
├── report.php                 # Printable A4 Efficiency & CO2 Energy Audit
├── login.php                  # Sign In, Registration & 1-Click Demo Access
├── includes/
│   └── layout.php             # Shared floating navbar, Smart Solar emblem & theme shell
├── api/
│   ├── auth.php               # Session authentication & demo login
│   ├── appliances.php         # Appliances CRUD endpoint
│   ├── assistant.php          # Voice/Chat operations advisor + UI commands
│   ├── balance.php            # C++17 proc_open() solver + PHP fallback + logging
│   ├── csrf.php               # Session CSRF token issuer
│   ├── db.php                 # PDO MySQL connector
│   ├── health.php             # Service & database health check
│   ├── logs.php               # Telemetry audit logs & aggregates
│   ├── presets.php            # Site presets, appliances & TOU tariffs
│   ├── router.php             # Serverless front controller
│   ├── schedules.php          # Automation rules CRUD endpoint
│   ├── security.php           # CSRF verification, JSON & input clamping helpers
│   └── settings.php           # System & tariff settings endpoint
├── assets/
│   ├── css/style.css          # Alpine Eco-Glass theme, Archivo + IBM Plex Mono & print CSS
│   ├── img/solarsphere-hero.jpg # Custom isometric alpine solar valley hero artwork
│   └── js/
│       ├── app.js             # Multi-page state store & debounced balance controller
│       ├── assistant.js       # Floating AI Orb & Voice/Chat drawer
│       ├── canvas_grid.js     # HiDPI animated HTML5 Canvas power-flow schematic
│       ├── motion.js          # Hero parallax, scroll reveals & custom neon dropdowns
│       └── solar_bg.js        # Atmospheric alpine mist & sunlit motes canvas
├── config/
│   └── env.php                # Zero-dependency .env loader
├── engine/
│   └── optimizer.cpp          # Native C++17 micro-grid dispatch optimizer
├── sql/
│   └── schema.sql             # Normalized MySQL schema + 3 Pakistani site presets
├── Dockerfile                 # PHP 8.2 Apache + compiled C++17 optimizer image
├── docker-entrypoint.sh       # Dynamic PORT binding entrypoint
├── render.yaml                # Render Docker deployment blueprint
├── vercel.json                # Vercel container deployment config
├── .env.example               # Safe environment variables template
└── .gitignore                 # Blocks .env, logs, binaries & local secrets
```

---

## Local Setup

### 1. Clone the Repository
```bash
git clone https://github.com/nomanarshad4/Smart-Solar-System.git
cd Smart-Solar-System
```

### 2. Configure Environment Variables
Copy `.env.example` to `.env` and set your local MySQL credentials:
```bash
cp .env.example .env
```
Default values work out-of-the-box with XAMPP MySQL (`DB_HOST=127.0.0.1`, `DB_NAME=voltgrid`, `DB_USER=root`, `DB_PASS=`). Leave `LLM_API_KEY` blank to run the built-in offline assistant.

### 3. Import the Database Schema
Start MySQL (e.g., via XAMPP) and import `sql/schema.sql`:
```bash
mysql -u root -p < sql/schema.sql
```
This seeds 3 Pakistani micro-grid profiles:
1. **Residential Solar Home** (5 kW PV / 5.12 kWh Battery — Domestic TOU)
2. **University Computer Lab** (15 kW PV / 20.48 kWh Battery — Institutional TOU)
3. **Small Medical Clinic** (10 kW PV / 15.36 kWh Battery — Commercial Health TOU)

### 4. Compile the C++17 Optimizer *(Optional)*
VoltGrid automatically falls back to its identical PHP 8 solver if the binary is not compiled. To enable native sub-millisecond C++17 execution:
```bash
# Linux / macOS
g++ -O2 -std=c++17 engine/optimizer.cpp -o engine/optimizer

# Windows (MinGW-w64)
g++ -O2 -std=c++17 engine/optimizer.cpp -o engine/optimizer.exe
```

### 5. Run Locally
Using PHP's built-in development server:
```bash
php -S 127.0.0.1:8000
```
Then open **http://127.0.0.1:8000/index.php** in Chrome or Edge.

---

## Docker / Cloud Deployment

The project includes a production `Dockerfile`, `docker-entrypoint.sh`, `render.yaml`, and `vercel.json`. Set the following environment variables in your hosting provider (Render, Railway, Vercel, etc.):

| Variable | Description |
| :--- | :--- |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Cloud MySQL credentials (Aiven, TiDB Cloud, Railway) |
| `DB_SSL` | Set `true` for TLS-secured cloud MySQL |
| `APP_ENV` | `production` |
| `LLM_API_KEY` | *(Optional)* Server-side LLM API key for assistant phrasing |

Verify deployment health at `/api/health.php`.
