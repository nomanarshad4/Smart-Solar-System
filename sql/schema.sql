-- creates the mysql tables and adds starter data
CREATE DATABASE IF NOT EXISTS `voltgrid`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `voltgrid`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `telemetry_logs`;
DROP TABLE IF EXISTS `automation_rules`;
DROP TABLE IF EXISTS `tariff_rules`;
DROP TABLE IF EXISTS `appliances`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `site_presets`;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `site_presets` (
    `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`                VARCHAR(64)  NOT NULL,
    `name`                VARCHAR(120) NOT NULL,
    `category`            ENUM('residential', 'academic', 'medical', 'commercial') NOT NULL,
    `description`         TEXT         NOT NULL,
    `solar_capacity_w`    INT UNSIGNED NOT NULL COMMENT 'Rated solar panel peak output (Watts)',
    `inverter_max_w`      INT UNSIGNED NOT NULL COMMENT 'Hybrid inverter max AC output (Watts)',
    `battery_capacity_wh` INT UNSIGNED NOT NULL COMMENT 'Home battery usable capacity (Wh)',
    `default_battery_soc` TINYINT UNSIGNED NOT NULL DEFAULT 75 COMMENT 'Starting battery charge (%)',
    `min_reserve_soc`     TINYINT UNSIGNED NOT NULL DEFAULT 20 COMMENT 'Battery protection reserve floor (%)',
    `grid_max_import_w`   INT UNSIGNED NOT NULL DEFAULT 5000 COMMENT 'Utility connection max import limit (W)',
    `created_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_site_presets_slug` (`slug`),
    CONSTRAINT `chk_default_soc` CHECK (`default_battery_soc` BETWEEN 0 AND 100),
    CONSTRAINT `chk_min_reserve_soc` CHECK (`min_reserve_soc` BETWEEN 5 AND 80)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name`        VARCHAR(100) NOT NULL,
    `email`            VARCHAR(150) NOT NULL,
    `password_hash`    VARCHAR(255) NOT NULL COMMENT 'Hashed via PHP password_hash(PASSWORD_DEFAULT)',
    `role`             ENUM('owner', 'demo') NOT NULL DEFAULT 'owner',
    `active_preset_id` INT UNSIGNED DEFAULT 1,
    `created_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    CONSTRAINT `fk_users_preset`
        FOREIGN KEY (`active_preset_id`) REFERENCES `site_presets` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `appliances` (
    `id`            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `preset_id`     INT UNSIGNED     NOT NULL,
    `name`          VARCHAR(120)     NOT NULL,
    `room`          VARCHAR(60)      NOT NULL DEFAULT 'General',
    `category`      VARCHAR(60)      NOT NULL DEFAULT 'General',
    `wattage_w`     INT UNSIGNED     NOT NULL COMMENT 'Typical operating power draw in Watts',
    `priority_tier` TINYINT UNSIGNED NOT NULL COMMENT '1=Must Stay On, 2=Important, 3=Can Pause',
    `is_deferrable` TINYINT(1)       NOT NULL DEFAULT 0 COMMENT '1 if load can be shifted off-peak',
    `default_on`    TINYINT(1)       NOT NULL DEFAULT 1 COMMENT '1 if switched on by default',
    `notes`         VARCHAR(255)     DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_appliances_preset_tier` (`preset_id`, `priority_tier`),
    KEY `idx_appliances_room` (`preset_id`, `room`),
    CONSTRAINT `fk_appliances_preset`
        FOREIGN KEY (`preset_id`) REFERENCES `site_presets` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `chk_priority_tier` CHECK (`priority_tier` IN (1, 2, 3)),
    CONSTRAINT `chk_wattage_positive` CHECK (`wattage_w` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tariff_rules` (
    `id`                        INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `preset_id`                 INT UNSIGNED     NOT NULL,
    `tariff_code`               VARCHAR(40)      NOT NULL,
    `provider_name`             VARCHAR(80)      NOT NULL,
    `period_type`               ENUM('peak', 'off_peak') NOT NULL,
    `start_hour`                TINYINT UNSIGNED NOT NULL COMMENT 'Inclusive start hour (0-23)',
    `end_hour`                  TINYINT UNSIGNED NOT NULL COMMENT 'Exclusive end hour (0-23)',
    `rate_pkr_per_kwh`          DECIMAL(8,2)     NOT NULL COMMENT 'Grid import tariff in PKR/kWh',
    `export_credit_pkr_per_kwh` DECIMAL(8,2)     NOT NULL DEFAULT 22.00 COMMENT 'Net-metering export credit (PKR/kWh)',
    `effective_season`          ENUM('all', 'summer', 'winter') NOT NULL DEFAULT 'all',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tariff_preset_period_season` (`preset_id`, `period_type`, `effective_season`),
    CONSTRAINT `fk_tariff_preset`
        FOREIGN KEY (`preset_id`) REFERENCES `site_presets` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `chk_start_hour` CHECK (`start_hour` BETWEEN 0 AND 23),
    CONSTRAINT `chk_end_hour` CHECK (`end_hour` BETWEEN 0 AND 23),
    CONSTRAINT `chk_rate_non_negative` CHECK (`rate_pkr_per_kwh` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `automation_rules` (
    `id`                INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `preset_id`         INT UNSIGNED     NOT NULL,
    `name`              VARCHAR(160)     NOT NULL,
    `rule_type`         ENUM('peak_pause', 'battery_reserve', 'solar_alert', 'custom_schedule') NOT NULL,
    `trigger_condition` VARCHAR(180)     NOT NULL,
    `threshold_value`   DECIMAL(8,2)     DEFAULT NULL COMMENT 'Optional threshold (e.g., 20% SoC or 1.5 kW solar)',
    `start_hour`        TINYINT UNSIGNED DEFAULT NULL COMMENT 'Optional schedule start hour (0-23)',
    `end_hour`          TINYINT UNSIGNED DEFAULT NULL COMMENT 'Optional schedule end hour (0-23)',
    `is_enabled`        TINYINT(1)       NOT NULL DEFAULT 1,
    `created_at`        TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rules_preset` (`preset_id`, `is_enabled`),
    CONSTRAINT `fk_rules_preset`
        FOREIGN KEY (`preset_id`) REFERENCES `site_presets` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `telemetry_logs` (
    `id`                   BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `preset_id`            INT UNSIGNED     DEFAULT NULL,
    `simulated_hour`       TINYINT UNSIGNED NOT NULL,
    `grid_available`       TINYINT(1)       NOT NULL DEFAULT 1,
    `solar_generation_w`   INT UNSIGNED     NOT NULL,
    `total_demand_w`       INT UNSIGNED     NOT NULL,
    `served_load_w`        INT UNSIGNED     NOT NULL,
    `shed_load_w`          INT UNSIGNED     NOT NULL,
    `grid_import_w`        INT UNSIGNED     NOT NULL DEFAULT 0,
    `grid_export_w`        INT UNSIGNED     NOT NULL DEFAULT 0,
    `battery_power_w`      INT              NOT NULL DEFAULT 0 COMMENT 'Positive=Discharging, Negative=Charging',
    `battery_soc_before`   DECIMAL(5,2)     NOT NULL,
    `battery_soc_after`    DECIMAL(5,2)     NOT NULL,
    `tariff_period`        ENUM('peak', 'off_peak') NOT NULL,
    `applied_rate_pkr`     DECIMAL(8,2)     NOT NULL,
    `hourly_cost_pkr`      DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
    `hourly_savings_pkr`   DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
    `shed_appliances_json` JSON             DEFAULT NULL,
    `engine_source`        ENUM('cpp', 'php_fallback') NOT NULL DEFAULT 'cpp',
    `created_at`           TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_telemetry_preset_created` (`preset_id`, `created_at`),
    KEY `idx_telemetry_created` (`created_at`),
    CONSTRAINT `fk_telemetry_preset`
        FOREIGN KEY (`preset_id`) REFERENCES `site_presets` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `chk_sim_hour` CHECK (`simulated_hour` BETWEEN 0 AND 23)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `site_presets`
    (`id`, `slug`, `name`, `category`, `description`,
     `solar_capacity_w`, `inverter_max_w`, `battery_capacity_wh`,
     `default_battery_soc`, `min_reserve_soc`, `grid_max_import_w`)
VALUES
    (
        1,
        'residential-solar-home',
        'Residential Solar Home',
        'residential',
        'Typical 10-Marla Pakistani family home with a 5 kW solar array, 5.12 kWh lithium home battery, and net-metering grid connection.',
        5000, 5000, 5120, 75, 20, 5000
    ),
    (
        2,
        'university-computer-lab',
        'University Computer Lab',
        'academic',
        'CS department teaching lab (25 student PCs, local server rack, projector, and dual ACs) powered by a 15 kW solar array and 20.48 kWh battery bank.',
        15000, 15000, 20480, 80, 25, 12000
    ),
    (
        3,
        'small-medical-clinic',
        'Small Medical Clinic',
        'medical',
        'Neighborhood outpatient clinic and pathology lab keeping vaccine cold-chain, oxygen concentrator, and patient monitors running 24/7 with 10 kW solar.',
        10000, 10000, 15360, 85, 30, 8000
    );

INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `role`, `active_preset_id`)
VALUES
    (1, 'Demo Homeowner', 'demo@voltgrid.pk', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'demo', 1);

INSERT INTO `appliances`
    (`preset_id`, `name`, `room`, `category`, `wattage_w`, `priority_tier`, `is_deferrable`, `default_on`, `notes`)
VALUES
    (1, 'Wi-Fi Router & Fiber Internet',    'Living Room',  'Networking',  20,   1, 0, 1, 'Always-on home internet & smart monitoring'),
    (1, 'Home LED Lights (8 Bulbs)',        'Whole Home',   'Lighting',    120,  1, 0, 1, 'Essential indoor and porch LED lighting'),
    (1, '2 Inverter Ceiling Fans',          'Bedrooms',     'Ventilation', 90,   1, 0, 1, 'Energy-saving 45W inverter ceiling fans'),
    (1, 'Inverter Refrigerator',            'Kitchen',      'Kitchen',     180,  1, 0, 1, 'Keeps food fresh continuously'),
    (1, 'Home Office Laptop & Monitor',     'Study Room',   'Computing',   110,  2, 0, 1, 'Work-from-home desk setup'),
    (1, 'Water Motor Pump (1 HP)',          'Utility Area', 'Pumping',     750,  2, 1, 0, 'Best run during sunny midday hours'),
    (1, 'Microwave Oven',                   'Kitchen',      'Kitchen',     900,  2, 1, 0, 'Short meal reheating'),
    (1, '1.5-Ton Inverter AC (Lounge)',     'Living Room',  'Cooling',     1350, 3, 1, 1, 'Pauses automatically during outages or peak hours'),
    (1, 'Electric Steam Iron',              'Laundry Room', 'Laundry',     1000, 3, 1, 0, 'Easy to shift to sunny hours'),
    (1, 'Automatic Washing Machine',        'Laundry Room', 'Laundry',     500,  3, 1, 0, 'Best scheduled off-peak');

INSERT INTO `appliances`
    (`preset_id`, `name`, `room`, `category`, `wattage_w`, `priority_tier`, `is_deferrable`, `default_on`, `notes`)
VALUES
    (2, 'Campus Network Switch & Firewall', 'Server Room',  'Networking',  180,  1, 0, 1, 'Campus LAN backbone'),
    (2, 'Department Lab Server Rack',       'Server Room',  'Servers',     650,  1, 0, 1, 'Hosts LMS, Git, and lab VMs'),
    (2, 'Lab LED Tube Lights',              'Main Lab',     'Lighting',    320,  1, 0, 1, '16 energy-efficient LED tubes'),
    (2, 'Fire Alarm & Door Access Panel',   'Entrance',     'Safety',      60,   1, 0, 1, 'Life-safety & biometric entry'),
    (2, 'Row A: 15 Student Workstations',   'Main Lab',     'Computing',   2250, 2, 0, 1, 'Primary teaching workstations'),
    (2, 'Instructor PC & Projector',        'Front Desk',   'Teaching',    450,  2, 0, 1, 'Lecture presentation system'),
    (2, 'Lab Ceiling Fans (8 Fans)',        'Main Lab',     'Ventilation', 480,  2, 0, 1, 'Backup cooling when ACs pause'),
    (2, 'Row B: 10 Overflow Workstations',  'Back Section', 'Computing',   1500, 3, 1, 1, 'Secondary seating — pauses first on shortage'),
    (2, '2 Split Inverter ACs (2-Ton)',     'Main Lab',     'Cooling',     3600, 3, 1, 1, 'Largest thermal load in the lab'),
    (2, 'Water Dispenser & Kettle',         'Pantry',       'Utility',     1200, 3, 1, 0, 'Faculty and student pantry');

INSERT INTO `appliances`
    (`preset_id`, `name`, `room`, `category`, `wattage_w`, `priority_tier`, `is_deferrable`, `default_on`, `notes`)
VALUES
    (3, 'Vaccine Cold-Chain Fridge',        'Pharmacy',     'Medical',     240,  1, 0, 1, 'Strict 2-8 C temperature stability'),
    (3, 'Oxygen Concentrator & Nebulizer',  'Exam Room',    'Life-Support',420,  1, 0, 1, 'Continuous respiratory support'),
    (3, 'Patient Vital Monitor & ECG',      'Exam Room',    'Diagnostics', 150,  1, 0, 1, 'Emergency triage monitoring'),
    (3, 'Examination Room LED Lights',      'Exam Room',    'Lighting',    180,  1, 0, 1, 'High-clarity clinical lighting'),
    (3, 'Reception PC & Clinic Router',     'Reception',    'Records',     140,  1, 0, 1, 'Patient records & billing'),
    (3, 'Pathology Centrifuge & Analyzer',  'Lab Room',     'Diagnostics', 650,  2, 0, 1, 'Blood & chemistry lab testing'),
    (3, 'Tabletop Sterilization Autoclave', 'Lab Room',     'Sterilization',1400,2, 1, 0, 'Instrument sterilization cycles'),
    (3, 'Waiting Area Ceiling Fans (4)',    'Waiting Room', 'Ventilation', 240,  2, 0, 1, 'Patient comfort when AC pauses'),
    (3, 'Waiting Room 1.5-Ton Inverter AC', 'Waiting Room', 'Cooling',     1450, 3, 1, 1, 'Comfort cooling — pauses first during outage'),
    (3, 'Reception TV & Queue Display',     'Waiting Room', 'Display',     160,  3, 1, 1, 'Waiting area screen'),
    (3, 'Electric Instant Water Heater',    'Washroom',     'Utility',     1500, 3, 1, 0, 'Hot water geyser');

INSERT INTO `tariff_rules`
    (`preset_id`, `tariff_code`, `provider_name`, `period_type`,
     `start_hour`, `end_hour`, `rate_pkr_per_kwh`, `export_credit_pkr_per_kwh`, `effective_season`)
VALUES
    (1, 'A-1b-TOU', 'IESCO / LESCO Domestic TOU',       'peak',     18, 22, 55.50, 22.00, 'all'),
    (1, 'A-1b-TOU', 'IESCO / LESCO Domestic TOU',       'off_peak', 22, 18, 43.20, 22.00, 'all'),
    (2, 'A-2b-TOU', 'LESCO / IESCO Institutional TOU',  'peak',     18, 22, 62.50, 22.00, 'all'),
    (2, 'A-2b-TOU', 'LESCO / IESCO Institutional TOU',  'off_peak', 22, 18, 49.80, 22.00, 'all'),
    (3, 'A-2b-TOU', 'K-Electric / DISCO Commercial TOU','peak',     18, 22, 60.00, 22.00, 'all'),
    (3, 'A-2b-TOU', 'K-Electric / DISCO Commercial TOU','off_peak', 22, 18, 47.50, 22.00, 'all');

INSERT INTO `automation_rules`
    (`preset_id`, `name`, `rule_type`, `trigger_condition`, `threshold_value`, `start_hour`, `end_hour`, `is_enabled`)
VALUES

    (1, 'Auto-pause Can-Pause appliances during Peak Hours (6 PM – 10 PM)', 'peak_pause',      'When Peak Tariff is active (18:00 - 22:00)', 0.00,  18, 22, 1),
    (1, 'Protect Battery: never drain below 20%',                            'battery_reserve', 'When Home Battery drops to 20% charge',      20.00, NULL, NULL, 1),
    (1, 'Alert me when solar output drops below 1.5 kW',                     'solar_alert',     'When Solar Panels drop below 1.50 kW',       1.50,  9,  16, 1),
    (1, 'Pre-cool Living Room AC using free midday solar',                   'custom_schedule', 'Daily sunny solar window (12:00 - 15:00)',   NULL,  12, 15, 0),

    (2, 'Auto-pause Split ACs & Row B PCs during Peak Hours (6 PM – 10 PM)', 'peak_pause',      'When Institutional Peak Tariff is active',   0.00,  18, 22, 1),
    (2, 'Protect Lab Battery: reserve 25% for Server Rack & Network',        'battery_reserve', 'When Battery Bank drops to 25% charge',      25.00, NULL, NULL, 1),
    (2, 'Alert lab admin when solar drops below 4.0 kW during classes',      'solar_alert',     'When Solar Array drops below 4.00 kW',       4.00,  8,  16, 1),

    (3, 'Auto-pause Waiting Room AC during Peak Hours (6 PM – 10 PM)',       'peak_pause',      'When Commercial Peak Tariff is active',      0.00,  18, 22, 1),
    (3, 'Protect Clinic Battery: keep 30% minimum for Vaccine Cold-Chain',   'battery_reserve', 'When Clinic Battery drops to 30% charge',    30.00, NULL, NULL, 1),
    (3, 'Alert clinic staff when solar drops below 2.5 kW',                  'solar_alert',     'When Solar Panels drop below 2.50 kW',       2.50,  9,  17, 1);

INSERT INTO `telemetry_logs`
    (`preset_id`, `simulated_hour`, `grid_available`, `solar_generation_w`,
     `total_demand_w`, `served_load_w`, `shed_load_w`, `grid_import_w`, `grid_export_w`,
     `battery_power_w`, `battery_soc_before`, `battery_soc_after`,
     `tariff_period`, `applied_rate_pkr`, `hourly_cost_pkr`, `hourly_savings_pkr`,
     `shed_appliances_json`, `engine_source`)
VALUES
    (
        1, 13, 1, 4100, 1870, 1870, 0, 0, 1230, -1000, 68.00, 87.53,
        'off_peak', 43.20, -27.06, 107.84,
        JSON_ARRAY(), 'cpp'
    ),
    (
        2, 19, 0, 0, 9490, 4390, 5100, 0, 0, 4390, 78.00, 56.56,
        'peak', 62.50, 0.00, 274.38,
        JSON_ARRAY('2 Split Inverter ACs (2-Ton)', 'Row B: 10 Overflow Workstations'), 'cpp'
    ),
    (
        3, 20, 0, 0, 3630, 2020, 1610, 0, 0, 2020, 82.00, 68.85,
        'peak', 60.00, 0.00, 121.20,
        JSON_ARRAY('Waiting Room 1.5-Ton Inverter AC', 'Reception TV & Queue Display'), 'cpp'
    );
