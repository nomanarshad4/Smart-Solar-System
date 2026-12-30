# VoltGrid: Smart Solar System & Load Balancer

VoltGrid is a full-stack smart solar micro-grid manager and load-shedding optimizer built for homes, university computer labs, and small medical clinics. It prioritizes free solar power first, protects battery health above a configurable reserve floor, and automatically pauses non-essential loads during grid outages or expensive evening Peak Time-of-Use hours (`18:00–22:00`).

Live Deployment: https://webtechccp.vercel.app

![VoltGrid Overview Interface (Green Theme)](assets/img/screenshots/overview-green.png)

![VoltGrid Outage & Weather Simulator (Green Theme)](assets/img/screenshots/simulator-green.png)

### Light Theme

![VoltGrid Overview Interface (Light Theme)](assets/img/screenshots/overview.png)

![VoltGrid Outage & Weather Simulator (Light Theme)](assets/img/screenshots/simulator.png)

## Features

- **Home Overview (`index.php`):** Live energy flow map, plain-English status banner, 4 real-time KPI cards (Solar Generation, Home Usage, Battery Backup Left, Today's Savings), HiDPI HTML5 Canvas schematic, and quick appliance toggles.
- **Three-Tier Load Protection:**
  - **Tier 1 (Must Stay On):** WiFi router, LED lights, ceiling fans, fridge, and critical clinic equipment.
  - **Tier 2 (Important):** Laptops, water pumps, and lab workstations.
  - **Tier 3 (Can Pause):** Air conditioners, irons, and heavy deferrable loads auto-shed during outages or peak tariff windows.
- **My Appliances (`appliances.php`):** Full MySQL CRUD to add, edit, toggle, delete, search, and filter appliances by room and priority tier.
- **Smart Rules & Schedules (`schedules.php`):** Persistent automation rules for Peak-Hour Auto-Pause, Battery Protection, Low Solar Alerts, and custom schedules.
- **Outage & Weather Simulator (`simulator.php`):** Interactive lab with Cloud Cover and Battery SOC sliders, Grid Outage / Peak Tariff toggles, and 3 tested site profiles (Family Home, University Computer Lab, Small Medical Clinic).
- **Bills & Analytics (`analytics.php` & `report.php`):** 24-hour Solar vs. Home Usage chart, 30-day Monthly Electricity Bill Estimator in PKR, Outage & Auto-Pause Event Log, and 1-click printable A4 Energy Audit (`report.php`).
- **Voice & Chat AI Assistant (`assets/js/assistant.js` & `api/assistant.php`):** Interactive floating orb using browser Web Speech API (`SpeechRecognition` and `speechSynthesis`) with an offline rule engine and live UI commands.
- **Authentication (`login.php` & `api/auth.php`):** Email/password authentication (`password_hash` / `password_verify`) and **Sign in with Google** (Google Identity Services + server-side OAuth2 verification).

## Technology Stack

- **Frontend:** HTML5, CSS3 (Alpine Eco-Glass Light + Dark themes), JavaScript (ES6+ & jQuery 3.7.1 CDN), HTML5 Canvas, Web Speech API, Google Fonts (`Archivo` & `IBM Plex Mono`), Google Identity Services (`gsi/client`)
- **Backend:** PHP 8.2+ (`pdo_mysql`, `json`, `session`), Apache, native PDO prepared statements, CSRF `hash_equals()` protection
- **Optimization Engine:** C++17 (`engine/optimizer.cpp` compiled with `g++`, `<1 ms` execution via `proc_open()`) with identical PHP 8 fallback
- **Database:** MySQL / TiDB Cloud (`utf8mb4_unicode_ci`, TLS enabled)
- **Hosting & Deployment:** Docker (`php:8.2-apache` + `g++`) deployed on Vercel

## Quick Start (Local XAMPP Setup)

1. Clone the repository:
   ```bash
   git clone https://github.com/nomanarshad4/Smart-Solar-System.git
   cd Smart-Solar-System
   ```
2. Copy `.env.example` to `.env` and set your local MySQL credentials:
   ```bash
   cp .env.example .env
   ```
3. Start **Apache** and **MySQL** in XAMPP Control Panel and import `sql/schema.sql` in phpMyAdmin (or via CLI `mysql -u root -p < sql/schema.sql`).
4. *(Optional)* Compile the C++17 optimizer:
   ```bash
   g++ -O2 -std=c++17 engine/optimizer.cpp -o engine/optimizer.exe
   ```
5. Open `http://localhost/web_tech_ccp/` (or run `php -S 127.0.0.1:8000`).

## Environment Variables

Configure these in `.env` locally or in **Vercel → Settings → Environment Variables**:

- `DB_HOST` (default `127.0.0.1`)
- `DB_PORT` (default `3306`, `4000` for TiDB Cloud)
- `DB_NAME` (default `voltgrid`)
- `DB_USER` (default `root`)
- `DB_PASS` (default empty string)
- `DB_SSL` (`true` for cloud MySQL TLS, `false` locally)
- `APP_ENV` (`development` or `production`)
- `GOOGLE_CLIENT_ID` (optional — enables Sign in with Google)
- `OPTIMIZER_BIN` (optional — custom path to compiled C++17 binary)
- `LLM_API_KEY` (optional — leave blank to use built-in rule engine)

## Live Deployment (Vercel + TiDB Cloud)

1. Import `sql/schema.sql` into your TiDB Cloud Serverless cluster (or any TLS-enabled MySQL host).
2. Add `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL=true`, and `GOOGLE_CLIENT_ID` in Vercel Environment Variables.
3. Push to `main` to trigger the Docker build defined in `vercel.json` and `Dockerfile`, then verify `/api/health.php` returns `{"status":"ok","engine":"cpp_native","db":"connected"}`.

## Project Structure

```text
Smart-Solar-System/
├── index.php                  # Home Overview + Live Energy Flow
├── appliances.php             # My Appliances (MySQL CRUD + Tier filters)
├── schedules.php              # Smart Rules & Automation Schedules
├── simulator.php              # Outage & Weather Simulator Lab
├── analytics.php              # 24-Hour Chart, Bill Estimator & Event Log
├── settings.php               # Hardware Specs & PKR Tariff Settings
├── report.php                 # Printable A4 Energy Audit
├── login.php                  # Sign In, Create Account & Google Sign-In
├── includes/
│   └── layout.php             # Shared navbar, theme toggle & layout shell
├── api/
│   ├── appliances.php         # Appliances CRUD endpoint
│   ├── assistant.php          # Voice/Chat assistant & UI commands
│   ├── auth.php               # Email/password & Google OAuth2 authentication
│   ├── balance.php            # C++17 proc_open() solver + PHP fallback
│   ├── csrf.php               # Session CSRF token endpoint
│   ├── db.php                 # PDO MySQL connector (with TLS support)
│   ├── health.php             # Engine & database health check
│   ├── logs.php               # Telemetry audit logs & savings totals
│   ├── presets.php            # Site presets, appliances & tariffs
│   ├── schedules.php          # Automation rules CRUD endpoint
│   ├── security.php           # CSRF, session & input validation helpers
│   └── settings.php           # System & tariff settings endpoint
├── assets/
│   ├── css/style.css          # Alpine Eco-Glass Light & Dark theme styles
│   ├── img/solarsphere-hero.jpg
│   └── js/
│       ├── app.js             # Dashboard state & API controller
│       ├── assistant.js       # Floating AI Orb & Web Speech helper
│       ├── canvas_grid.js     # Animated HTML5 Canvas power-flow diagram
│       ├── motion.js          # Custom dropdowns & scroll animations
│       └── solar_bg.js        # Background mist & floating motes canvas
├── config/
│   └── env.php                # Zero-dependency .env loader
├── engine/
│   └── optimizer.cpp          # C++17 micro-grid dispatch optimizer
├── sql/
│   └── schema.sql             # MySQL schema + 3 site presets
├── Dockerfile                 # PHP 8.2 Apache + C++17 build image
├── docker-entrypoint.sh       # Dynamic PORT binding entrypoint
├── vercel.json                # Vercel container deployment config
├── .env.example               # Environment variables template
└── .gitignore                 # Ignores .env, logs, binaries & .vercel
```
