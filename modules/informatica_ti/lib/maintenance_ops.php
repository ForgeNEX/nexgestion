<?php
declare(strict_types=1);

function it_maintenance_ensure_schema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_assets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL,
                asset_type TEXT NOT NULL,
                asset_name TEXT NOT NULL,
                brand_model TEXT,
                serial_number TEXT,
                location_text TEXT,
                system_version TEXT,
                status TEXT NOT NULL DEFAULT 'activo',
                notes TEXT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_assets_client ON mod_it_assets(client_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_assets_status ON mod_it_assets(status)");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_maintenance_plans (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL,
                asset_id INTEGER,
                plan_title TEXT NOT NULL,
                frequency_unit TEXT NOT NULL DEFAULT 'month',
                frequency_interval INTEGER NOT NULL DEFAULT 1,
                next_run_at TEXT,
                owner_user_id INTEGER,
                status TEXT NOT NULL DEFAULT 'activa',
                notes TEXT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_plans_client ON mod_it_maintenance_plans(client_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_plans_next ON mod_it_maintenance_plans(next_run_at)");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_maintenance_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL,
                asset_id INTEGER,
                plan_id INTEGER,
                executed_at TEXT NOT NULL,
                spent_minutes INTEGER NOT NULL DEFAULT 0,
                result_status TEXT NOT NULL DEFAULT 'completada',
                summary TEXT,
                technician_user_id INTEGER,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_logs_client ON mod_it_maintenance_logs(client_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_logs_executed ON mod_it_maintenance_logs(executed_at)");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_incidents (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL,
                asset_id INTEGER,
                title TEXT NOT NULL,
                priority TEXT NOT NULL DEFAULT 'media',
                status TEXT NOT NULL DEFAULT 'abierta',
                sla_target_at TEXT,
                root_cause TEXT,
                resolution_notes TEXT,
                opened_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                closed_at TEXT
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_incidents_client ON mod_it_incidents(client_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_incidents_status ON mod_it_incidents(status)");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_assets (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                client_id INT UNSIGNED NOT NULL,
                asset_type VARCHAR(60) NOT NULL,
                asset_name VARCHAR(180) NOT NULL,
                brand_model VARCHAR(180) NULL,
                serial_number VARCHAR(180) NULL,
                location_text VARCHAR(200) NULL,
                system_version VARCHAR(120) NULL,
                status VARCHAR(30) NOT NULL DEFAULT 'activo',
                notes TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_assets_client (client_id),
                KEY idx_it_assets_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_maintenance_plans (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                client_id INT UNSIGNED NOT NULL,
                asset_id INT UNSIGNED NULL,
                plan_title VARCHAR(220) NOT NULL,
                frequency_unit VARCHAR(20) NOT NULL DEFAULT 'month',
                frequency_interval INT NOT NULL DEFAULT 1,
                next_run_at DATE NULL,
                owner_user_id INT UNSIGNED NULL,
                status VARCHAR(30) NOT NULL DEFAULT 'activa',
                notes TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_plans_client (client_id),
                KEY idx_it_plans_next (next_run_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_maintenance_logs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                client_id INT UNSIGNED NOT NULL,
                asset_id INT UNSIGNED NULL,
                plan_id INT UNSIGNED NULL,
                executed_at DATETIME NOT NULL,
                spent_minutes INT NOT NULL DEFAULT 0,
                result_status VARCHAR(30) NOT NULL DEFAULT 'completada',
                summary TEXT NULL,
                technician_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_logs_client (client_id),
                KEY idx_it_logs_executed (executed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_incidents (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                client_id INT UNSIGNED NOT NULL,
                asset_id INT UNSIGNED NULL,
                title VARCHAR(220) NOT NULL,
                priority VARCHAR(20) NOT NULL DEFAULT 'media',
                status VARCHAR(30) NOT NULL DEFAULT 'abierta',
                sla_target_at DATETIME NULL,
                root_cause TEXT NULL,
                resolution_notes TEXT NULL,
                opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                closed_at DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_it_incidents_client (client_id),
                KEY idx_it_incidents_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    $ready = true;
}

function it_maintenance_next_run(string $dateYmd, int $interval, string $unit): string
{
    $interval = max(1, $interval);
    $unit = strtolower(trim($unit));
    if (!in_array($unit, ['day', 'week', 'month', 'year'], true)) {
        $unit = 'month';
    }
    $dt = new DateTimeImmutable($dateYmd . ' 00:00:00');
    return $dt->modify('+' . $interval . ' ' . $unit)->format('Y-m-d');
}

