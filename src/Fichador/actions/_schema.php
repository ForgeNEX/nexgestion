<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/fichador/actions/_schema.php - Garantiza esquema mínimo del módulo fichador

if (!function_exists('fichador_chain_hash_from_row')) {
    function fichador_chain_hash_from_row(array $row, ?string $previousHash): string
    {
        $version = max(1, (int) ($row['hash_version'] ?? 1));
        $parts = [
            (string) ($row['id'] ?? ''),
            (string) ($row['user_id'] ?? ''),
        ];
        if ($version >= 2) {
            $parts[] = (string) ($row['legal_name_snapshot'] ?? '');
            $parts[] = (string) ($row['legal_document_snapshot'] ?? '');
            $parts[] = (string) ($row['legal_identity_version'] ?? 1);
        }
        if ($version >= 3) {
            $parts[] = (string) ($row['entry_source'] ?? '');
            $parts[] = (string) ($row['kiosk_device_id'] ?? '');
            $parts[] = (string) ($row['recorded_by'] ?? '');
            $parts[] = (string) ($row['created_at'] ?? '');
        }
        $parts = array_merge($parts, [
            (string) ($row['clock_type'] ?? ''),
            (string) ($row['clocked_at'] ?? ''),
            (string) ($row['timezone'] ?? ''),
            (string) ($row['latitude'] ?? ''),
            (string) ($row['longitude'] ?? ''),
            (string) ($row['accuracy_meters'] ?? ''),
            (string) ($row['source_ip'] ?? ''),
            (string) ($row['user_agent'] ?? ''),
            (string) ($row['notes'] ?? ''),
            (string) ($previousHash ?? ''),
            'v' . $version,
        ]);
        return hash('sha256', implode('|', $parts));
    }
}

function fichador_ensure_schema(PDO $pdo): void
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                crm_clock_enabled INTEGER NOT NULL DEFAULT 1,
                kiosk_clock_enabled INTEGER NOT NULL DEFAULT 0,
                geolocation_required INTEGER NOT NULL DEFAULT 0,
                max_clock_drift_seconds INTEGER NOT NULL DEFAULT 600,
                workday_start TEXT NOT NULL DEFAULT '09:00',
                workday_end TEXT NOT NULL DEFAULT '18:00',
                tolerance_minutes INTEGER NOT NULL DEFAULT 10,
                max_accuracy_meters INTEGER NOT NULL DEFAULT 150,
                geofence_enabled INTEGER NOT NULL DEFAULT 0,
                geofence_center_lat REAL NULL,
                geofence_center_lng REAL NULL,
                geofence_radius_meters INTEGER NOT NULL DEFAULT 150,
                auto_close_enabled INTEGER NOT NULL DEFAULT 0,
                auto_close_time TEXT NOT NULL DEFAULT '23:40',
                auto_close_days_back INTEGER NOT NULL DEFAULT 2,
                last_auto_close_date TEXT NULL,
                updated_by INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_absences (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                absence_type TEXT NOT NULL,
                start_date TEXT NOT NULL,
                start_time TEXT NULL,
                end_date TEXT NOT NULL,
                end_time TEXT NULL,
                notes TEXT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                reviewed_by INTEGER NULL,
                reviewed_at TEXT NULL,
                review_notes TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_staff (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL UNIQUE,
                employee_code TEXT NULL,
                team_name TEXT NULL,
                contract_type TEXT NULL,
                is_part_time INTEGER NOT NULL DEFAULT 0,
                employment_status TEXT NOT NULL DEFAULT 'active',
                schedule_id INTEGER NULL,
                weekly_hours REAL NOT NULL DEFAULT 40,
                start_date TEXT NULL,
                end_date TEXT NULL,
                notes TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_schedules (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                start_time TEXT NOT NULL,
                end_time TEXT NOT NULL,
                split_start_time TEXT NULL,
                split_end_time TEXT NULL,
                break_minutes INTEGER NOT NULL DEFAULT 0,
                break_is_paid INTEGER NOT NULL DEFAULT 0,
                intervals_json TEXT NULL,
                tolerance_minutes INTEGER NOT NULL DEFAULT 10,
                is_night_shift INTEGER NOT NULL DEFAULT 0,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_by INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_shifts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                work_date TEXT NOT NULL,
                schedule_id INTEGER NULL,
                planned_start TEXT NULL,
                planned_end TEXT NULL,
                status TEXT NOT NULL DEFAULT 'planned',
                notes TEXT NULL,
                created_by INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(user_id, work_date)
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_daily_summary (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                work_date TEXT NOT NULL,
                planned_minutes INTEGER NOT NULL DEFAULT 0,
                worked_minutes INTEGER NOT NULL DEFAULT 0,
                late_minutes INTEGER NOT NULL DEFAULT 0,
                extra_minutes INTEGER NOT NULL DEFAULT 0,
                night_minutes INTEGER NOT NULL DEFAULT 0,
                is_incomplete INTEGER NOT NULL DEFAULT 0,
                shift_status TEXT NOT NULL DEFAULT 'planned',
                closed_by INTEGER NULL,
                closed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(user_id, work_date)
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_monthly_statement (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                work_month TEXT NOT NULL,
                observed_minutes INTEGER NOT NULL,
                ordinary_minutes INTEGER NOT NULL,
                complementary_minutes INTEGER NOT NULL,
                source_hash TEXT NOT NULL,
                reviewed_by INTEGER NOT NULL,
                reviewed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                acknowledged_at TEXT NULL,
                UNIQUE(user_id, work_month)
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_audit_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                entity_type TEXT NOT NULL,
                entity_id TEXT NULL,
                action TEXT NOT NULL,
                before_json TEXT NULL,
                after_json TEXT NULL,
                reason TEXT NULL,
                performed_by INTEGER NULL,
                performed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_kiosk_devices (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                label TEXT NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                status TEXT NOT NULL DEFAULT 'active',
                created_by INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_used_at TEXT NULL,
                revoked_at TEXT NULL
            )
        ");

        $absenceColumns = array_map(
            static fn (array $row): string => strtolower((string) ($row['name'] ?? '')),
            $pdo->query('PRAGMA table_info(time_clock_absences)')->fetchAll(PDO::FETCH_ASSOC)
        );
        if (!in_array('start_time', $absenceColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_absences ADD COLUMN start_time TEXT NULL');
        }
        if (!in_array('end_time', $absenceColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_absences ADD COLUMN end_time TEXT NULL');
        }
        $staffColumns = array_map(static fn (array $row): string => strtolower((string) ($row['name'] ?? '')), $pdo->query('PRAGMA table_info(time_clock_staff)')->fetchAll(PDO::FETCH_ASSOC));
        if (!in_array('is_part_time', $staffColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_staff ADD COLUMN is_part_time INTEGER NOT NULL DEFAULT 0');
        }
        $scheduleColumns = array_map(static fn (array $row): string => strtolower((string) ($row['name'] ?? '')), $pdo->query('PRAGMA table_info(time_clock_schedules)')->fetchAll(PDO::FETCH_ASSOC));
        if (!in_array('break_is_paid', $scheduleColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_schedules ADD COLUMN break_is_paid INTEGER NOT NULL DEFAULT 0');
        }
        if (!in_array('intervals_json', $scheduleColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_schedules ADD COLUMN intervals_json TEXT NULL');
        }

        $summaryColumns = array_map(
            static fn (array $row): string => strtolower((string) ($row['name'] ?? '')),
            $pdo->query('PRAGMA table_info(time_clock_daily_summary)')->fetchAll(PDO::FETCH_ASSOC)
        );
        if (!in_array('is_incomplete', $summaryColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_daily_summary ADD COLUMN is_incomplete INTEGER NOT NULL DEFAULT 0');
        }

        $entriesExisting = [];
        $entriesColStmt = $pdo->query('PRAGMA table_info(time_clock_entries)');
        foreach (($entriesColStmt ? $entriesColStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $entriesExisting[] = strtolower((string) ($row['name'] ?? ''));
        }
        if (!in_array('chain_prev_hash', $entriesExisting, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN chain_prev_hash TEXT NULL");
        }
        if (!in_array('chain_hash', $entriesExisting, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN chain_hash TEXT NULL");
        }
        if (!in_array('hash_version', $entriesExisting, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN hash_version INTEGER NOT NULL DEFAULT 1");
        }
        if (!in_array('entry_source', $entriesExisting, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN entry_source TEXT NOT NULL DEFAULT 'legacy'");
        }
        if (!in_array('kiosk_device_id', $entriesExisting, true)) {
            $pdo->exec('ALTER TABLE time_clock_entries ADD COLUMN kiosk_device_id INTEGER NULL');
        }
        if (!in_array('recorded_by', $entriesExisting, true)) {
            $pdo->exec('ALTER TABLE time_clock_entries ADD COLUMN recorded_by INTEGER NULL');
        }

        $existing = [];
        $colStmt = $pdo->query('PRAGMA table_info(time_clock_settings)');
        foreach (($colStmt ? $colStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $existing[] = strtolower((string) ($row['name'] ?? ''));
        }
        if (!in_array('crm_clock_enabled', $existing, true)) {
            $pdo->exec('ALTER TABLE time_clock_settings ADD COLUMN crm_clock_enabled INTEGER NOT NULL DEFAULT 1');
        }
        if (!in_array('kiosk_clock_enabled', $existing, true)) {
            $pdo->exec('ALTER TABLE time_clock_settings ADD COLUMN kiosk_clock_enabled INTEGER NOT NULL DEFAULT 0');
        }
        if (!in_array('workday_start', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN workday_start TEXT NOT NULL DEFAULT '09:00'");
        }
        if (!in_array('workday_end', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN workday_end TEXT NOT NULL DEFAULT '18:00'");
        }
        if (!in_array('tolerance_minutes', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN tolerance_minutes INTEGER NOT NULL DEFAULT 10");
        }
        if (!in_array('max_accuracy_meters', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN max_accuracy_meters INTEGER NOT NULL DEFAULT 150");
        }
        if (!in_array('geofence_enabled', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN geofence_enabled INTEGER NOT NULL DEFAULT 0");
        }
        if (!in_array('geofence_center_lat', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN geofence_center_lat REAL NULL");
        }
        if (!in_array('geofence_center_lng', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN geofence_center_lng REAL NULL");
        }
        if (!in_array('geofence_radius_meters', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN geofence_radius_meters INTEGER NOT NULL DEFAULT 150");
        }
        if (!in_array('auto_close_enabled', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN auto_close_enabled INTEGER NOT NULL DEFAULT 0");
        }
        if (!in_array('auto_close_time', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN auto_close_time TEXT NOT NULL DEFAULT '23:40'");
        }
        if (!in_array('auto_close_days_back', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN auto_close_days_back INTEGER NOT NULL DEFAULT 2");
        }
        if (!in_array('last_auto_close_date', $existing, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN last_auto_close_date TEXT NULL");
        }

        $scheduleExisting = [];
        $scheduleColStmt = $pdo->query('PRAGMA table_info(time_clock_schedules)');
        foreach (($scheduleColStmt ? $scheduleColStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $scheduleExisting[] = strtolower((string) ($row['name'] ?? ''));
        }
        if (!in_array('split_start_time', $scheduleExisting, true)) {
            $pdo->exec("ALTER TABLE time_clock_schedules ADD COLUMN split_start_time TEXT NULL");
        }
        if (!in_array('split_end_time', $scheduleExisting, true)) {
            $pdo->exec("ALTER TABLE time_clock_schedules ADD COLUMN split_end_time TEXT NULL");
        }
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_settings (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                crm_clock_enabled TINYINT(1) NOT NULL DEFAULT 1,
                kiosk_clock_enabled TINYINT(1) NOT NULL DEFAULT 0,
                geolocation_required TINYINT(1) NOT NULL DEFAULT 0,
                max_clock_drift_seconds INT NOT NULL DEFAULT 600,
                workday_start VARCHAR(5) NOT NULL DEFAULT '09:00',
                workday_end VARCHAR(5) NOT NULL DEFAULT '18:00',
                tolerance_minutes INT NOT NULL DEFAULT 10,
                max_accuracy_meters INT NOT NULL DEFAULT 150,
                geofence_enabled TINYINT(1) NOT NULL DEFAULT 0,
                geofence_center_lat DECIMAL(10,7) NULL,
                geofence_center_lng DECIMAL(10,7) NULL,
                geofence_radius_meters INT NOT NULL DEFAULT 150,
                auto_close_enabled TINYINT(1) NOT NULL DEFAULT 0,
                auto_close_time VARCHAR(5) NOT NULL DEFAULT '23:40',
                auto_close_days_back INT NOT NULL DEFAULT 2,
                last_auto_close_date DATE NULL,
                updated_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_absences (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT NOT NULL,
                absence_type ENUM('baja', 'ausencia', 'vacaciones', 'permiso') NOT NULL,
                start_date DATE NOT NULL,
                start_time VARCHAR(5) NULL,
                end_date DATE NOT NULL,
                end_time VARCHAR(5) NULL,
                notes VARCHAR(500) NULL,
                status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
                reviewed_by INT NULL,
                reviewed_at DATETIME NULL,
                review_notes VARCHAR(500) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                INDEX idx_time_clock_absences_user_dates (user_id, start_date, end_date),
                INDEX idx_time_clock_absences_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_staff (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT NOT NULL,
                employee_code VARCHAR(40) NULL,
                team_name VARCHAR(120) NULL,
                contract_type VARCHAR(80) NULL,
                is_part_time TINYINT(1) NOT NULL DEFAULT 0,
                employment_status ENUM('active','inactive','leave') NOT NULL DEFAULT 'active',
                schedule_id BIGINT UNSIGNED NULL,
                weekly_hours DECIMAL(5,2) NOT NULL DEFAULT 40.00,
                start_date DATE NULL,
                end_date DATE NULL,
                notes VARCHAR(500) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_time_clock_staff_user (user_id),
                INDEX idx_time_clock_staff_status_team (employment_status, team_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_schedules (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(120) NOT NULL,
                start_time VARCHAR(5) NOT NULL,
                end_time VARCHAR(5) NOT NULL,
                split_start_time VARCHAR(5) NULL,
                split_end_time VARCHAR(5) NULL,
                break_minutes INT NOT NULL DEFAULT 0,
                break_is_paid TINYINT(1) NOT NULL DEFAULT 0,
                intervals_json TEXT NULL,
                tolerance_minutes INT NOT NULL DEFAULT 10,
                is_night_shift TINYINT(1) NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                INDEX idx_time_clock_schedules_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_shifts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT NOT NULL,
                work_date DATE NOT NULL,
                schedule_id BIGINT UNSIGNED NULL,
                planned_start VARCHAR(5) NULL,
                planned_end VARCHAR(5) NULL,
                status ENUM('planned','completed','absent','cancelled') NOT NULL DEFAULT 'planned',
                notes VARCHAR(500) NULL,
                created_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_time_clock_shifts_user_date (user_id, work_date),
                INDEX idx_time_clock_shifts_date_status (work_date, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_daily_summary (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT NOT NULL,
                work_date DATE NOT NULL,
                planned_minutes INT NOT NULL DEFAULT 0,
                worked_minutes INT NOT NULL DEFAULT 0,
                late_minutes INT NOT NULL DEFAULT 0,
                extra_minutes INT NOT NULL DEFAULT 0,
                night_minutes INT NOT NULL DEFAULT 0,
                is_incomplete TINYINT(1) NOT NULL DEFAULT 0,
                shift_status ENUM('planned','completed','absent','cancelled') NOT NULL DEFAULT 'planned',
                closed_by INT NULL,
                closed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_time_clock_daily_summary_user_date (user_id, work_date),
                INDEX idx_time_clock_daily_summary_date (work_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_monthly_statement (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT NOT NULL,
                work_month CHAR(7) NOT NULL,
                observed_minutes INT NOT NULL,
                ordinary_minutes INT NOT NULL,
                complementary_minutes INT NOT NULL,
                source_hash CHAR(64) NOT NULL,
                reviewed_by INT NOT NULL,
                reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                acknowledged_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_time_clock_monthly_statement_user_month (user_id, work_month)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_audit_log (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                entity_type VARCHAR(80) NOT NULL,
                entity_id VARCHAR(80) NULL,
                action VARCHAR(80) NOT NULL,
                before_json TEXT NULL,
                after_json TEXT NULL,
                reason VARCHAR(500) NULL,
                performed_by INT NULL,
                performed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                INDEX idx_time_clock_audit_entity (entity_type, entity_id, performed_at),
                INDEX idx_time_clock_audit_performed (performed_by, performed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS time_clock_kiosk_devices (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                label VARCHAR(120) NOT NULL,
                token_hash CHAR(64) NOT NULL,
                status ENUM('active','revoked') NOT NULL DEFAULT 'active',
                created_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_used_at DATETIME NULL,
                revoked_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_time_clock_kiosk_token (token_hash)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $absenceColumns = array_map(
            static fn (array $row): string => strtolower((string) ($row['Field'] ?? '')),
            $pdo->query('SHOW COLUMNS FROM time_clock_absences')->fetchAll(PDO::FETCH_ASSOC)
        );
        if (!in_array('start_time', $absenceColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_absences ADD COLUMN start_time VARCHAR(5) NULL');
        }
        if (!in_array('end_time', $absenceColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_absences ADD COLUMN end_time VARCHAR(5) NULL');
        }
        $staffColumns = array_map(static fn (array $row): string => strtolower((string) ($row['Field'] ?? '')), $pdo->query('SHOW COLUMNS FROM time_clock_staff')->fetchAll(PDO::FETCH_ASSOC));
        if (!in_array('is_part_time', $staffColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_staff ADD COLUMN is_part_time TINYINT(1) NOT NULL DEFAULT 0');
        }
        $scheduleColumns = array_map(static fn (array $row): string => strtolower((string) ($row['Field'] ?? '')), $pdo->query('SHOW COLUMNS FROM time_clock_schedules')->fetchAll(PDO::FETCH_ASSOC));
        if (!in_array('break_is_paid', $scheduleColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_schedules ADD COLUMN break_is_paid TINYINT(1) NOT NULL DEFAULT 0');
        }
        if (!in_array('intervals_json', $scheduleColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_schedules ADD COLUMN intervals_json TEXT NULL');
        }

        $summaryColumns = array_map(
            static fn (array $row): string => strtolower((string) ($row['Field'] ?? '')),
            $pdo->query('SHOW COLUMNS FROM time_clock_daily_summary')->fetchAll(PDO::FETCH_ASSOC)
        );
        if (!in_array('is_incomplete', $summaryColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_daily_summary ADD COLUMN is_incomplete TINYINT(1) NOT NULL DEFAULT 0');
        }

        $entryColumns = [];
        $entryColStmt = $pdo->query('SHOW COLUMNS FROM time_clock_entries');
        foreach (($entryColStmt ? $entryColStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $entryColumns[] = strtolower((string) ($row['Field'] ?? ''));
        }
        if (!in_array('chain_prev_hash', $entryColumns, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN chain_prev_hash CHAR(64) NULL");
        }
        if (!in_array('chain_hash', $entryColumns, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN chain_hash CHAR(64) NULL");
        }
        if (!in_array('hash_version', $entryColumns, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN hash_version INT NOT NULL DEFAULT 1");
        }
        if (!in_array('entry_source', $entryColumns, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN entry_source VARCHAR(16) NOT NULL DEFAULT 'legacy'");
        }
        if (!in_array('kiosk_device_id', $entryColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_entries ADD COLUMN kiosk_device_id BIGINT UNSIGNED NULL');
        }
        if (!in_array('recorded_by', $entryColumns, true)) {
            $pdo->exec('ALTER TABLE time_clock_entries ADD COLUMN recorded_by INT NULL');
        }
        try {
            $pdo->exec("ALTER TABLE time_clock_entries MODIFY COLUMN clock_type ENUM('in','out','break_start','break_end') NOT NULL");
        } catch (PDOException $e) {
            // Compatibilidad con motores/versiones que no soporten esta alteración directa.
        }

        $columns = [];
        $colStmt = $pdo->query('SHOW COLUMNS FROM time_clock_settings');
        foreach (($colStmt ? $colStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $columns[] = strtolower((string) ($row['Field'] ?? ''));
        }
        if (!in_array('crm_clock_enabled', $columns, true)) {
            $pdo->exec('ALTER TABLE time_clock_settings ADD COLUMN crm_clock_enabled TINYINT(1) NOT NULL DEFAULT 1');
        }
        if (!in_array('kiosk_clock_enabled', $columns, true)) {
            $pdo->exec('ALTER TABLE time_clock_settings ADD COLUMN kiosk_clock_enabled TINYINT(1) NOT NULL DEFAULT 0');
        }
        if (!in_array('workday_start', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN workday_start VARCHAR(5) NOT NULL DEFAULT '09:00'");
        }
        if (!in_array('workday_end', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN workday_end VARCHAR(5) NOT NULL DEFAULT '18:00'");
        }
        if (!in_array('tolerance_minutes', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN tolerance_minutes INT NOT NULL DEFAULT 10");
        }
        if (!in_array('max_accuracy_meters', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN max_accuracy_meters INT NOT NULL DEFAULT 150");
        }
        if (!in_array('geofence_enabled', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN geofence_enabled TINYINT(1) NOT NULL DEFAULT 0");
        }
        if (!in_array('geofence_center_lat', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN geofence_center_lat DECIMAL(10,7) NULL");
        }
        if (!in_array('geofence_center_lng', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN geofence_center_lng DECIMAL(10,7) NULL");
        }
        if (!in_array('geofence_radius_meters', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN geofence_radius_meters INT NOT NULL DEFAULT 150");
        }
        if (!in_array('auto_close_enabled', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN auto_close_enabled TINYINT(1) NOT NULL DEFAULT 0");
        }
        if (!in_array('auto_close_time', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN auto_close_time VARCHAR(5) NOT NULL DEFAULT '23:40'");
        }
        if (!in_array('auto_close_days_back', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN auto_close_days_back INT NOT NULL DEFAULT 2");
        }
        if (!in_array('last_auto_close_date', $columns, true)) {
            $pdo->exec("ALTER TABLE time_clock_settings ADD COLUMN last_auto_close_date DATE NULL");
        }

        $scheduleColumns = [];
        $scheduleColStmt = $pdo->query('SHOW COLUMNS FROM time_clock_schedules');
        foreach (($scheduleColStmt ? $scheduleColStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $scheduleColumns[] = strtolower((string) ($row['Field'] ?? ''));
        }
        if (!in_array('split_start_time', $scheduleColumns, true)) {
            $pdo->exec("ALTER TABLE time_clock_schedules ADD COLUMN split_start_time VARCHAR(5) NULL");
        }
        if (!in_array('split_end_time', $scheduleColumns, true)) {
            $pdo->exec("ALTER TABLE time_clock_schedules ADD COLUMN split_end_time VARCHAR(5) NULL");
        }
    }

    $identityColumns = [
        'kiosk_pin_hash' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(255) NULL',
        'kiosk_pin_failures' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 0' : 'INT NOT NULL DEFAULT 0',
        'kiosk_pin_locked_until' => $driver === 'sqlite' ? 'TEXT NULL' : 'DATETIME NULL',
        'legal_first_name' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(120) NULL',
        'legal_surnames' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(180) NULL',
        'legal_document_type' => $driver === 'sqlite' ? 'TEXT NULL' : "ENUM('dni','nie') NULL",
        'legal_document_number' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(16) NULL',
        'legal_identity_locked_at' => $driver === 'sqlite' ? 'TEXT NULL' : 'DATETIME NULL',
        'contact_email' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(190) NULL',
        'address_line1' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(190) NULL',
        'address_postal_code' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(16) NULL',
        'address_locality' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(120) NULL',
        'address_country_code' => $driver === 'sqlite' ? 'TEXT NULL' : 'CHAR(2) NULL',
    ];
    $snapshotColumns = [
        'legal_name_snapshot' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(300) NULL',
        'legal_document_snapshot' => $driver === 'sqlite' ? 'TEXT NULL' : 'VARCHAR(20) NULL',
        'legal_identity_version' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 1' : 'SMALLINT UNSIGNED NOT NULL DEFAULT 1',
    ];
    $staffColumnRows = $driver === 'sqlite'
        ? ($pdo->query('PRAGMA table_info(time_clock_staff)')?->fetchAll(PDO::FETCH_ASSOC) ?: [])
        : ($pdo->query('SHOW COLUMNS FROM time_clock_staff')?->fetchAll(PDO::FETCH_ASSOC) ?: []);
    $staffColumnNames = array_map(static fn (array $row): string => strtolower((string) ($row['name'] ?? $row['Field'] ?? '')), $staffColumnRows);
    foreach ($identityColumns as $column => $definition) {
        if (!in_array($column, $staffColumnNames, true)) {
            $pdo->exec("ALTER TABLE time_clock_staff ADD COLUMN {$column} {$definition}");
        }
    }
    $entryColumnRows = $driver === 'sqlite'
        ? ($pdo->query('PRAGMA table_info(time_clock_entries)')?->fetchAll(PDO::FETCH_ASSOC) ?: [])
        : ($pdo->query('SHOW COLUMNS FROM time_clock_entries')?->fetchAll(PDO::FETCH_ASSOC) ?: []);
    $entryColumnNames = array_map(static fn (array $row): string => strtolower((string) ($row['name'] ?? $row['Field'] ?? '')), $entryColumnRows);
    foreach ($snapshotColumns as $column => $definition) {
        if (!in_array($column, $entryColumnNames, true)) {
            $pdo->exec("ALTER TABLE time_clock_entries ADD COLUMN {$column} {$definition}");
        }
    }
    if ($driver === 'sqlite') {
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_time_clock_staff_legal_document ON time_clock_staff (legal_document_number)');
    } else {
        try {
            $pdo->exec('CREATE UNIQUE INDEX uq_time_clock_staff_legal_document ON time_clock_staff (legal_document_number)');
        } catch (PDOException $e) {
            // El índice puede existir ya en instalaciones actualizadas.
        }
    }

    $pdo->exec("
        INSERT INTO time_clock_settings (
            geolocation_required, max_clock_drift_seconds, workday_start, workday_end, tolerance_minutes, max_accuracy_meters,
            geofence_enabled, geofence_center_lat, geofence_center_lng, geofence_radius_meters,
            auto_close_enabled, auto_close_time, auto_close_days_back, last_auto_close_date
        )
        SELECT 0, 600, '09:00', '18:00', 10, 150, 0, NULL, NULL, 150, 0, '23:40', 2, NULL
        WHERE NOT EXISTS (SELECT 1 FROM time_clock_settings LIMIT 1)
    ");

    $scheduleSeeds = [
        ['Jornada continua mañana 08:00-15:00', '08:00', '15:00', null, null, 15, 10, 0, 1],
        ['Jornada partida PYME 09:00-14:00 / 15:00-18:00', '09:00', '14:00', '15:00', '18:00', 60, 10, 0, 1],
        ['Media jornada mañana 09:00-13:00', '09:00', '13:00', null, null, 0, 10, 0, 1],
        ['Media jornada tarde 16:00-20:00', '16:00', '20:00', null, null, 0, 10, 0, 1],
        ['Turno comercio tarde 14:00-22:00', '14:00', '22:00', null, null, 30, 10, 0, 1],
        ['Turno nocturno 22:00-06:00', '22:00', '06:00', null, null, 30, 10, 1, 1],
    ];
    $seedStmt = $pdo->prepare('
        INSERT INTO time_clock_schedules (name, start_time, end_time, split_start_time, split_end_time, break_minutes, tolerance_minutes, is_night_shift, is_active)
        SELECT :name, :start_time, :end_time, :split_start_time, :split_end_time, :break_minutes, :tolerance_minutes, :is_night_shift, :is_active
        WHERE NOT EXISTS (SELECT 1 FROM time_clock_schedules WHERE name = :name_check)
    ');
    foreach ($scheduleSeeds as $seed) {
        $seedStmt->execute([
            ':name' => $seed[0],
            ':start_time' => $seed[1],
            ':end_time' => $seed[2],
            ':split_start_time' => $seed[3],
            ':split_end_time' => $seed[4],
            ':break_minutes' => $seed[5],
            ':tolerance_minutes' => $seed[6],
            ':is_night_shift' => $seed[7],
            ':is_active' => $seed[8],
            ':name_check' => $seed[0],
        ]);
    }

    // Backfill puntual: si la plantilla PYME de jornada partida ya existía (creada antes
    // de que split_start_time/split_end_time existieran), completa su segundo tramo.
    $pdo->exec("
        UPDATE time_clock_schedules
        SET end_time = '14:00', split_start_time = '15:00', split_end_time = '18:00'
        WHERE name = 'Jornada partida PYME 09:00-14:00 / 15:00-18:00'
          AND (split_start_time IS NULL OR split_end_time IS NULL)
    ");

    $needsHashBackfillStmt = $pdo->query("
        SELECT COUNT(*)
        FROM time_clock_entries
        WHERE chain_hash IS NULL OR chain_hash = '' OR hash_version IS NULL
    ");
    $needsHashBackfill = (int) ($needsHashBackfillStmt ? $needsHashBackfillStmt->fetchColumn() : 0) > 0;
    if ($needsHashBackfill) {
        $existingHashStmt = $pdo->query("SELECT COUNT(*) FROM time_clock_entries WHERE chain_hash IS NOT NULL AND chain_hash <> ''");
        $existingHashes = (int) ($existingHashStmt ? $existingHashStmt->fetchColumn() : 0);
        if ($existingHashes > 0) {
            error_log('fichador hash backfill omitido: existe una cadena parcial que requiere revisión manual.');
            return;
        }
        $pendingHashStmt = $pdo->query("
            SELECT id, user_id, clock_type, clocked_at, timezone, latitude, longitude, accuracy_meters, source_ip, user_agent, notes
            FROM time_clock_entries
            ORDER BY id ASC
        ");
        $pendingRows = $pendingHashStmt ? $pendingHashStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if (empty($pendingRows)) {
            return;
        }
        $previousHash = '';
        $updateHashStmt = $pdo->prepare('UPDATE time_clock_entries SET chain_prev_hash = :chain_prev_hash, chain_hash = :chain_hash, hash_version = 1 WHERE id = :id');

        foreach ($pendingRows as $row) {
            $entryHash = fichador_chain_hash_from_row($row, $previousHash !== '' ? $previousHash : null);
            $updateHashStmt->execute([
                ':chain_prev_hash' => $previousHash !== '' ? $previousHash : null,
                ':chain_hash' => $entryHash,
                ':id' => (int) ($row['id'] ?? 0),
            ]);
            $previousHash = $entryHash;
        }
    }
}
