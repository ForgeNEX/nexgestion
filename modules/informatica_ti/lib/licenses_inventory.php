<?php
declare(strict_types=1);

function it_licenses_ensure_schema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_license_providers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                provider_name TEXT NOT NULL,
                website_url TEXT,
                payment_url TEXT,
                cost_notes TEXT,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_license_providers_active ON mod_it_license_providers(is_active)");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_license_catalog (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                provider_id INTEGER NOT NULL,
                software_name TEXT NOT NULL,
                license_type TEXT NOT NULL DEFAULT 'suscripcion',
                billing_model TEXT NOT NULL DEFAULT 'vencimiento',
                term_months INTEGER,
                cost_price REAL,
                sale_price REAL,
                payment_url TEXT,
                notes TEXT,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_license_catalog_provider ON mod_it_license_catalog(provider_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_license_catalog_active ON mod_it_license_catalog(is_active)");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_client_licenses (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL,
                catalog_id INTEGER NOT NULL,
                quantity INTEGER NOT NULL DEFAULT 1,
                purchase_date TEXT NOT NULL,
                starts_at TEXT,
                expires_at TEXT,
                status TEXT NOT NULL DEFAULT 'activa',
                cost_unit_price REAL,
                sale_unit_price REAL,
                total_sale_amount REAL,
                notes TEXT,
                created_by INTEGER,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_client_licenses_client ON mod_it_client_licenses(client_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_client_licenses_catalog ON mod_it_client_licenses(catalog_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_client_licenses_exp ON mod_it_client_licenses(expires_at)");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_license_providers (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                provider_name VARCHAR(180) NOT NULL,
                website_url VARCHAR(500) NULL,
                payment_url VARCHAR(500) NULL,
                cost_notes TEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_license_providers_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_license_catalog (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                provider_id INT UNSIGNED NOT NULL,
                software_name VARCHAR(200) NOT NULL,
                license_type VARCHAR(80) NOT NULL DEFAULT 'suscripcion',
                billing_model VARCHAR(30) NOT NULL DEFAULT 'vencimiento',
                term_months INT NULL,
                cost_price DECIMAL(12,2) NULL,
                sale_price DECIMAL(12,2) NULL,
                payment_url VARCHAR(500) NULL,
                notes TEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_license_catalog_provider (provider_id),
                KEY idx_it_license_catalog_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_client_licenses (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                client_id INT UNSIGNED NOT NULL,
                catalog_id INT UNSIGNED NOT NULL,
                quantity INT NOT NULL DEFAULT 1,
                purchase_date DATE NOT NULL,
                starts_at DATE NULL,
                expires_at DATE NULL,
                status VARCHAR(30) NOT NULL DEFAULT 'activa',
                cost_unit_price DECIMAL(12,2) NULL,
                sale_unit_price DECIMAL(12,2) NULL,
                total_sale_amount DECIMAL(12,2) NULL,
                notes TEXT NULL,
                created_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_client_licenses_client (client_id),
                KEY idx_it_client_licenses_catalog (catalog_id),
                KEY idx_it_client_licenses_exp (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    $ready = true;
}

function it_licenses_add_months(string $ymd, int $months): string
{
    $base = new DateTimeImmutable($ymd . ' 00:00:00');
    return $base->modify('+' . max(1, $months) . ' month')->format('Y-m-d');
}

