<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// db.php - Conexión PDO + bootstrap de esquema para MySQL/SQLite

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/src/Database/MigrationRunner.php';

use App\Database\MigrationRunner;
use App\Database\SchemaMetadataCache;

if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO && !empty($GLOBALS['nexgestion_db_bootstrapped'])) {
    /** @var PDO $pdo */
    $pdo = $GLOBALS['pdo'];
    return;
}

if (!function_exists('column_exists')) {
    function column_exists(PDO $pdo, string $driver, string $table, string $column): bool
    {
        return SchemaMetadataCache::columnExists($pdo, strtolower($driver), $table, $column);
    }
}

if (!function_exists('table_exists')) {
    function table_exists(PDO $pdo, string $driver, string $table): bool
    {
        return SchemaMetadataCache::tableExists($pdo, strtolower($driver), $table);
    }
}

$driver = DB_DRIVER;
$is_new_db = false;
$webSchemaBootstrapEnabled = filter_var(
    (string) app_env('WEB_SCHEMA_BOOTSTRAP', 'false'),
    FILTER_VALIDATE_BOOL
);
$shouldBootstrapSchema = PHP_SAPI === 'cli' || !CRM_INSTALLED || $webSchemaBootstrapEnabled;

try {
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        /** @var PDO $pdo */
        $pdo = $GLOBALS['pdo'];
    } elseif ($driver === 'mysql') {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        if ($shouldBootstrapSchema) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS groups (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL UNIQUE,
                description TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                group_id INT UNSIGNED NOT NULL,
                name VARCHAR(180) NOT NULL,
                email VARCHAR(190) COLLATE utf8mb4_bin NOT NULL UNIQUE,
                document_id VARCHAR(20) NULL,
                address VARCHAR(255) NULL,
                password_hash VARCHAR(255) NOT NULL,
                status VARCHAR(20) DEFAULT 'active',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_users_group
                    FOREIGN KEY (group_id) REFERENCES groups(id)
                    ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clients (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(180) NOT NULL,
                client_type VARCHAR(20) NOT NULL DEFAULT 'persona',
                lifecycle_stage VARCHAR(20) NOT NULL DEFAULT 'cliente',
                dni VARCHAR(30) COLLATE utf8mb4_bin UNIQUE NULL,
                address VARCHAR(255) NULL,
                zip_code VARCHAR(20) NULL,
                city VARCHAR(120) NULL,
                province VARCHAR(120) NULL,
                phone VARCHAR(50) NULL,
                email VARCHAR(190) COLLATE utf8mb4_bin UNIQUE NULL,
                lead_status VARCHAR(20) NULL,
                lead_source VARCHAR(120) NULL,
                lead_notes TEXT NULL,
                converted_from_prospect_id INT UNSIGNED NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS client_representatives (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_client_id INT UNSIGNED NOT NULL,
                representative_client_id INT UNSIGNED NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_company_representative UNIQUE (company_client_id, representative_client_id),
                CONSTRAINT fk_company_client FOREIGN KEY (company_client_id) REFERENCES clients(id) ON DELETE CASCADE,
                CONSTRAINT fk_representative_client FOREIGN KEY (representative_client_id) REFERENCES clients(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prospects (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                client_id INT UNSIGNED NULL,
                name VARCHAR(180) NOT NULL,
                prospect_type VARCHAR(20) NOT NULL DEFAULT 'persona',
                dni VARCHAR(30) COLLATE utf8mb4_bin UNIQUE NULL,
                email VARCHAR(190) COLLATE utf8mb4_bin UNIQUE NULL,
                phone VARCHAR(50) NULL,
                address VARCHAR(255) NULL,
                zip_code VARCHAR(20) NULL,
                city VARCHAR(120) NULL,
                province VARCHAR(120) NULL,
                source VARCHAR(120) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'nuevo',
                notes TEXT NULL,
                converted_client_id INT UNSIGNED NULL,
                converted_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_prospects_client_ref
                    FOREIGN KEY (client_id) REFERENCES clients(id)
                    ON DELETE SET NULL,
                CONSTRAINT fk_prospects_client
                    FOREIGN KEY (converted_client_id) REFERENCES clients(id)
                    ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prospect_company_client_links (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_prospect_id INT UNSIGNED NOT NULL,
                client_id INT UNSIGNED NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_pcl_company_client UNIQUE (company_prospect_id, client_id),
                CONSTRAINT fk_pcl_company_prospect FOREIGN KEY (company_prospect_id) REFERENCES prospects(id) ON DELETE CASCADE,
                CONSTRAINT fk_pcl_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prospect_company_prospect_links (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_prospect_id INT UNSIGNED NOT NULL,
                related_prospect_id INT UNSIGNED NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_ppl_company_prospect UNIQUE (company_prospect_id, related_prospect_id),
                CONSTRAINT fk_ppl_company_prospect FOREIGN KEY (company_prospect_id) REFERENCES prospects(id) ON DELETE CASCADE,
                CONSTRAINT fk_ppl_related_prospect FOREIGN KEY (related_prospect_id) REFERENCES prospects(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prospect_labels (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(80) NOT NULL UNIQUE,
                color VARCHAR(20) NOT NULL DEFAULT '#3B82F6',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prospect_label_assignments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                prospect_id INT UNSIGNED NOT NULL,
                label_id INT UNSIGNED NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_prospect_label UNIQUE (prospect_id, label_id),
                CONSTRAINT fk_pla_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE CASCADE,
                CONSTRAINT fk_pla_label FOREIGN KEY (label_id) REFERENCES prospect_labels(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS settings (
                `key` VARCHAR(190) PRIMARY KEY,
                `value` TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_campaigns (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                subject VARCHAR(255) NOT NULL,
                content LONGTEXT NOT NULL,
                filters LONGTEXT NULL,
                attachments LONGTEXT NULL,
                status VARCHAR(20) DEFAULT 'draft',
                drip_rate INT DEFAULT 1,
                scheduled_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS modules (
                slug VARCHAR(120) PRIMARY KEY,
                name VARCHAR(180) NOT NULL,
                description TEXT NULL,
                version VARCHAR(40) NOT NULL DEFAULT '1.0.0',
                is_core TINYINT(1) NOT NULL DEFAULT 0,
                installed TINYINT(1) NOT NULL DEFAULT 1,
                enabled TINYINT(1) NOT NULL DEFAULT 0,
                metadata LONGTEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS public_route_aliases (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                module_slug VARCHAR(120) NOT NULL,
                endpoint_id VARCHAR(120) NOT NULL,
                title VARCHAR(190) NOT NULL,
                target_file VARCHAR(255) NOT NULL,
                methods VARCHAR(120) NOT NULL DEFAULT 'GET',
                alias_path VARCHAR(190) NOT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                is_iframe_enabled TINYINT(1) NOT NULL DEFAULT 1,
                iframe_height INT UNSIGNED NOT NULL DEFAULT 820,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT uq_public_route_alias UNIQUE (alias_path),
                CONSTRAINT uq_public_route_module_endpoint UNIQUE (module_slug, endpoint_id),
                CONSTRAINT fk_public_route_module FOREIGN KEY (module_slug) REFERENCES modules(slug) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS module_group_access (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                module_slug VARCHAR(120) NOT NULL,
                group_id INT UNSIGNED NOT NULL,
                can_access TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT uq_module_group UNIQUE (module_slug, group_id),
                CONSTRAINT fk_mga_module FOREIGN KEY (module_slug) REFERENCES modules(slug) ON DELETE CASCADE,
                CONSTRAINT fk_mga_group FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS module_group_permissions (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                module_slug VARCHAR(120) NOT NULL,
                group_id INT UNSIGNED NOT NULL,
                permission_key VARCHAR(140) NOT NULL,
                is_allowed TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT uq_module_group_permission UNIQUE (module_slug, group_id, permission_key),
                CONSTRAINT fk_mgp_module FOREIGN KEY (module_slug) REFERENCES modules(slug) ON DELETE CASCADE,
                CONSTRAINT fk_mgp_group FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS user_settings (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                setting_key VARCHAR(120) NOT NULL,
                setting_value TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT uq_user_setting UNIQUE (user_id, setting_key),
                CONSTRAINT fk_user_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS tasks (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(190) NOT NULL,
                description TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pendiente',
                priority VARCHAR(20) NOT NULL DEFAULT 'media',
                due_at DATETIME NULL,
                prospect_id INT UNSIGNED NULL,
                client_id INT UNSIGNED NULL,
                related_prospect_name VARCHAR(190) NULL,
                related_client_name VARCHAR(190) NULL,
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_tasks_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                CONSTRAINT fk_tasks_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                CONSTRAINT fk_tasks_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
                INDEX idx_tasks_due_at (due_at),
                INDEX idx_tasks_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS client_notes (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                client_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NULL,
                note TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_client_notes_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
                CONSTRAINT fk_client_notes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
                INDEX idx_client_notes_client (client_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS client_staff_assignments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                client_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                role_label VARCHAR(120) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_client_staff UNIQUE (client_id, user_id),
                CONSTRAINT fk_client_staff_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
                CONSTRAINT fk_client_staff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS client_tags (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL UNIQUE,
                color VARCHAR(20) NOT NULL DEFAULT '#3B82F6',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS client_tag_assignments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                client_id INT UNSIGNED NOT NULL,
                tag_id INT UNSIGNED NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_client_tag UNIQUE (client_id, tag_id),
                CONSTRAINT fk_client_tag_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
                CONSTRAINT fk_client_tag_tag FOREIGN KEY (tag_id) REFERENCES client_tags(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if (!column_exists($pdo, 'mysql', 'users', 'document_id')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN document_id VARCHAR(20) NULL");
        }
        if (!column_exists($pdo, 'mysql', 'users', 'address')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN address VARCHAR(255) NULL");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'client_type')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN client_type VARCHAR(20) NOT NULL DEFAULT 'persona' AFTER name");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'lifecycle_stage')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN lifecycle_stage VARCHAR(20) NOT NULL DEFAULT 'cliente' AFTER client_type");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'lead_status')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN lead_status VARCHAR(20) NULL AFTER email");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'lead_source')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN lead_source VARCHAR(120) NULL AFTER lead_status");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'lead_notes')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN lead_notes TEXT NULL AFTER lead_source");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'converted_from_prospect_id')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN converted_from_prospect_id INT UNSIGNED NULL AFTER lead_notes");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'first_name')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN first_name VARCHAR(120) NULL AFTER name");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'last_name1')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN last_name1 VARCHAR(120) NULL AFTER first_name");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'last_name2')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN last_name2 VARCHAR(120) NULL AFTER last_name1");
        }
        if (!column_exists($pdo, 'mysql', 'clients', 'birth_date')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN birth_date DATE NULL AFTER last_name2");
        }
        if (table_exists($pdo, 'mysql', 'client_portal_accounts') && !column_exists($pdo, 'mysql', 'client_portal_accounts', 'login_username')) {
            $pdo->exec("ALTER TABLE client_portal_accounts ADD COLUMN login_username VARCHAR(80) COLLATE utf8mb4_bin NULL AFTER login_email");
            $pdo->exec("UPDATE client_portal_accounts SET login_username = login_email WHERE login_username IS NULL OR login_username = ''");
            $pdo->exec("ALTER TABLE client_portal_accounts MODIFY login_username VARCHAR(80) COLLATE utf8mb4_bin NOT NULL");
            $pdo->exec("ALTER TABLE client_portal_accounts ADD UNIQUE KEY uq_client_portal_username (login_username)");
        }
        if (!column_exists($pdo, 'mysql', 'prospects', 'client_id')) {
            $pdo->exec("ALTER TABLE prospects ADD COLUMN client_id INT UNSIGNED NULL AFTER id");
        }
        if (!column_exists($pdo, 'mysql', 'prospects', 'prospect_type')) {
            $pdo->exec("ALTER TABLE prospects ADD COLUMN prospect_type VARCHAR(20) NOT NULL DEFAULT 'persona' AFTER name");
        }
        if (!column_exists($pdo, 'mysql', 'modules', 'installed')) {
            $pdo->exec("ALTER TABLE modules ADD COLUMN installed TINYINT(1) NOT NULL DEFAULT 1 AFTER is_core");
        }
        $pdo->exec("UPDATE modules SET installed = 1 WHERE installed IS NULL");

        $groups_count = (int) $pdo->query("SELECT COUNT(*) FROM groups")->fetchColumn();
        if ($groups_count === 0) {
            $groups = [
                ['Administrador', 'Acceso total al sistema y configuración'],
                ['Usuarios', 'Acceso estándar para gestión operativa'],
                ['Clientes', 'Vista limitada para visualización de reportes'],
            ];

            $stmt = $pdo->prepare("INSERT INTO groups (name, description) VALUES (?, ?)");
            foreach ($groups as $group) {
                $stmt->execute($group);
            }
        }

        $users_count = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        if ($users_count === 0) {
            $admin_group_id = $pdo->query("SELECT id FROM groups WHERE name = 'Administrador' LIMIT 1")->fetchColumn();
            $password = password_hash('admin123', PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                INSERT INTO users (group_id, name, email, password_hash, status)
                VALUES (?, ?, ?, ?, 'active')
            ");
            if ((int) $admin_group_id <= 0) {
                throw new RuntimeException('No se pudo resolver el grupo Administrador para el usuario inicial.');
            }
            $stmt->execute([(int) $admin_group_id, 'Administrador Sistema', 'admin@crm.com', $password]);
            $admin_user_id = (int) $pdo->lastInsertId();
            if ($admin_user_id > 0) {
                $stmtUserSetting = $pdo->prepare("
                    INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
                    VALUES (?, 'sidebar_style', 'clickup', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        setting_value = VALUES(setting_value),
                        updated_at = CURRENT_TIMESTAMP
                ");
                $stmtUserSetting->execute([$admin_user_id]);
            }
        }
        }
    } else {
        $db_file = DB_PATH;
        $is_new_db = !file_exists($db_file);

        $pdo = new PDO('sqlite:' . $db_file);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec("PRAGMA foreign_keys = ON;");

        if ($shouldBootstrapSchema) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            description TEXT
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            group_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            document_id TEXT,
            address TEXT,
            password_hash TEXT NOT NULL,
            status TEXT DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE RESTRICT
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS clients (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            client_type TEXT NOT NULL DEFAULT 'persona',
            lifecycle_stage TEXT NOT NULL DEFAULT 'cliente',
            dni TEXT UNIQUE,
            address TEXT,
            zip_code TEXT,
            city TEXT,
            province TEXT,
            phone TEXT,
            email TEXT UNIQUE,
            lead_status TEXT,
            lead_source TEXT,
            lead_notes TEXT,
            converted_from_prospect_id INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS client_representatives (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            company_client_id INTEGER NOT NULL,
            representative_client_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (company_client_id, representative_client_id),
            FOREIGN KEY (company_client_id) REFERENCES clients(id) ON DELETE CASCADE,
            FOREIGN KEY (representative_client_id) REFERENCES clients(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS prospects (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER,
            name TEXT NOT NULL,
            prospect_type TEXT NOT NULL DEFAULT 'persona',
            dni TEXT UNIQUE,
            email TEXT UNIQUE,
            phone TEXT,
            address TEXT,
            zip_code TEXT,
            city TEXT,
            province TEXT,
            source TEXT,
            status TEXT NOT NULL DEFAULT 'nuevo',
            notes TEXT,
            converted_client_id INTEGER,
            converted_at DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
            FOREIGN KEY (converted_client_id) REFERENCES clients(id) ON DELETE SET NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS prospect_company_client_links (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            company_prospect_id INTEGER NOT NULL,
            client_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (company_prospect_id, client_id),
            FOREIGN KEY (company_prospect_id) REFERENCES prospects(id) ON DELETE CASCADE,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS prospect_company_prospect_links (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            company_prospect_id INTEGER NOT NULL,
            related_prospect_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (company_prospect_id, related_prospect_id),
            FOREIGN KEY (company_prospect_id) REFERENCES prospects(id) ON DELETE CASCADE,
            FOREIGN KEY (related_prospect_id) REFERENCES prospects(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS prospect_labels (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            color TEXT NOT NULL DEFAULT '#3B82F6',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS prospect_label_assignments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            prospect_id INTEGER NOT NULL,
            label_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (prospect_id, label_id),
            FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE CASCADE,
            FOREIGN KEY (label_id) REFERENCES prospect_labels(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS email_campaigns (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            subject TEXT NOT NULL,
            content TEXT NOT NULL,
            filters TEXT,
            attachments TEXT,
            status TEXT DEFAULT 'draft',
            drip_rate INTEGER DEFAULT 1,
            scheduled_at DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS modules (
            slug TEXT PRIMARY KEY,
            name TEXT NOT NULL,
            description TEXT,
            version TEXT NOT NULL DEFAULT '1.0.0',
            is_core INTEGER NOT NULL DEFAULT 0,
            installed INTEGER NOT NULL DEFAULT 1,
            enabled INTEGER NOT NULL DEFAULT 0,
            metadata TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS public_route_aliases (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_slug TEXT NOT NULL,
            endpoint_id TEXT NOT NULL,
            title TEXT NOT NULL,
            target_file TEXT NOT NULL,
            methods TEXT NOT NULL DEFAULT 'GET',
            alias_path TEXT NOT NULL UNIQUE,
            is_enabled INTEGER NOT NULL DEFAULT 1,
            is_iframe_enabled INTEGER NOT NULL DEFAULT 1,
            iframe_height INTEGER NOT NULL DEFAULT 820,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (module_slug, endpoint_id),
            FOREIGN KEY (module_slug) REFERENCES modules(slug) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS module_group_access (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_slug TEXT NOT NULL,
            group_id INTEGER NOT NULL,
            can_access INTEGER NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (module_slug, group_id),
            FOREIGN KEY (module_slug) REFERENCES modules(slug) ON DELETE CASCADE,
            FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS module_group_permissions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_slug TEXT NOT NULL,
            group_id INTEGER NOT NULL,
            permission_key TEXT NOT NULL,
            is_allowed INTEGER NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (module_slug, group_id, permission_key),
            FOREIGN KEY (module_slug) REFERENCES modules(slug) ON DELETE CASCADE,
            FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            setting_key TEXT NOT NULL,
            setting_value TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (user_id, setting_key),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS tasks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            description TEXT,
            status TEXT NOT NULL DEFAULT 'pendiente',
            priority TEXT NOT NULL DEFAULT 'media',
            due_at DATETIME,
            prospect_id INTEGER,
            client_id INTEGER,
            related_prospect_name TEXT,
            related_client_name TEXT,
            created_by_user_id INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS client_notes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL,
            user_id INTEGER,
            note TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS client_staff_assignments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            role_label TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (client_id, user_id),
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS client_tags (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            color TEXT NOT NULL DEFAULT '#3B82F6',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS client_tag_assignments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL,
            tag_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (client_id, tag_id),
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
            FOREIGN KEY (tag_id) REFERENCES client_tags(id) ON DELETE CASCADE
        )");

        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_tasks_due_at ON tasks(due_at)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_tasks_status ON tasks(status)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_client_notes_client ON client_notes(client_id)");

        if (!column_exists($pdo, 'sqlite', 'users', 'document_id')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN document_id TEXT");
        }
        if (!column_exists($pdo, 'sqlite', 'users', 'address')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN address TEXT");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'client_type')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN client_type TEXT NOT NULL DEFAULT 'persona'");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'lifecycle_stage')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN lifecycle_stage TEXT NOT NULL DEFAULT 'cliente'");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'lead_status')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN lead_status TEXT");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'lead_source')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN lead_source TEXT");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'lead_notes')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN lead_notes TEXT");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'converted_from_prospect_id')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN converted_from_prospect_id INTEGER");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'first_name')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN first_name TEXT");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'last_name1')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN last_name1 TEXT");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'last_name2')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN last_name2 TEXT");
        }
        if (!column_exists($pdo, 'sqlite', 'clients', 'birth_date')) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN birth_date TEXT");
        }
        if (table_exists($pdo, 'sqlite', 'client_portal_accounts') && !column_exists($pdo, 'sqlite', 'client_portal_accounts', 'login_username')) {
            $pdo->exec("ALTER TABLE client_portal_accounts ADD COLUMN login_username TEXT");
            $pdo->exec("UPDATE client_portal_accounts SET login_username = login_email WHERE login_username IS NULL OR login_username = ''");
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_client_portal_username ON client_portal_accounts(login_username)");
        }
        if (!column_exists($pdo, 'sqlite', 'prospects', 'client_id')) {
            $pdo->exec("ALTER TABLE prospects ADD COLUMN client_id INTEGER");
        }
        if (!column_exists($pdo, 'sqlite', 'prospects', 'prospect_type')) {
            $pdo->exec("ALTER TABLE prospects ADD COLUMN prospect_type TEXT NOT NULL DEFAULT 'persona'");
        }
        if (!column_exists($pdo, 'sqlite', 'modules', 'installed')) {
            $pdo->exec("ALTER TABLE modules ADD COLUMN installed INTEGER NOT NULL DEFAULT 1");
        }
        $pdo->exec("UPDATE modules SET installed = 1 WHERE installed IS NULL");

        if ($is_new_db) {
            $groups = [
                ['Administrador', 'Acceso total al sistema y configuración'],
                ['Usuarios', 'Acceso estándar para gestión operativa'],
                ['Clientes', 'Vista limitada para visualización de reportes'],
            ];

            $stmt = $pdo->prepare("INSERT INTO groups (name, description) VALUES (?, ?)");
            foreach ($groups as $group) {
                $stmt->execute($group);
            }

            $admin_group_id = $pdo->query("SELECT id FROM groups WHERE name = 'Administrador'")->fetchColumn();
            $password = password_hash('admin123', PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (group_id, name, email, password_hash) VALUES (?, ?, ?, ?)");
            $stmt->execute([$admin_group_id, 'Administrador Sistema', 'admin@crm.com', $password]);
            $admin_user_id = (int) $pdo->lastInsertId();
            if ($admin_user_id > 0) {
                $stmtUserSetting = $pdo->prepare("
                    INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
                    VALUES (?, 'sidebar_style', 'clickup', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(user_id, setting_key) DO UPDATE SET
                        setting_value = excluded.setting_value,
                        updated_at = CURRENT_TIMESTAMP
                ");
                $stmtUserSetting->execute([$admin_user_id]);
            }
        }
        }
    }

    if ($shouldBootstrapSchema) {
        // Reparación de instalaciones antiguas: ningún usuario staff puede quedar
        // sin grupo aunque la base original permitiera group_id NULL.
        $defaultUserGroupId = $pdo->query("SELECT id FROM groups WHERE name = 'Usuarios' LIMIT 1")->fetchColumn();
        if (!$defaultUserGroupId) {
            if ($driver === 'mysql') {
                $stmtDefaultGroup = $pdo->prepare('INSERT INTO groups (name, description) VALUES (?, ?)');
            } else {
                $stmtDefaultGroup = $pdo->prepare('INSERT OR IGNORE INTO groups (name, description) VALUES (?, ?)');
            }
            $stmtDefaultGroup->execute(['Usuarios', 'Acceso estándar para gestión operativa']);
            $defaultUserGroupId = $pdo->query("SELECT id FROM groups WHERE name = 'Usuarios' LIMIT 1")->fetchColumn();
        }
        if ((int) $defaultUserGroupId > 0) {
            $stmtRepairUserGroups = $pdo->prepare('UPDATE users SET group_id = :group_id WHERE group_id IS NULL OR group_id <= 0');
            $stmtRepairUserGroups->execute([':group_id' => (int) $defaultUserGroupId]);

            if ($driver === 'sqlite') {
                $pdo->exec("CREATE TRIGGER IF NOT EXISTS crm_users_group_required_insert
                    BEFORE INSERT ON users
                    FOR EACH ROW
                    WHEN NEW.group_id IS NULL OR NEW.group_id <= 0
                    BEGIN
                        SELECT RAISE(ABORT, 'users.group_id is required');
                    END");
                $pdo->exec("CREATE TRIGGER IF NOT EXISTS crm_users_group_required_update
                    BEFORE UPDATE OF group_id ON users
                    FOR EACH ROW
                    WHEN NEW.group_id IS NULL OR NEW.group_id <= 0
                    BEGIN
                        SELECT RAISE(ABORT, 'users.group_id is required');
                    END");
                $pdo->exec("CREATE TRIGGER IF NOT EXISTS crm_groups_delete_with_users
                    BEFORE DELETE ON groups
                    FOR EACH ROW
                    WHEN EXISTS (SELECT 1 FROM users WHERE group_id = OLD.id)
                    BEGIN
                        SELECT RAISE(ABORT, 'groups with users cannot be deleted');
                    END");
            }
        }

        if ($driver === 'mysql') {
            $pdo->exec("
                INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
                SELECT u.id, 'sidebar_style', 'clickup', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                FROM users u
                LEFT JOIN user_settings us
                    ON us.user_id = u.id
                   AND us.setting_key = 'sidebar_style'
                WHERE us.id IS NULL
            ");
        } else {
            $pdo->exec("
                INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
                SELECT u.id, 'sidebar_style', 'clickup', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                FROM users u
                LEFT JOIN user_settings us
                    ON us.user_id = u.id
                   AND us.setting_key = 'sidebar_style'
                WHERE us.id IS NULL
            ");
        }
    }

    $GLOBALS['pdo'] = $pdo;

    $autoMigrationsEnv = strtolower(trim((string) app_env('MIGRATIONS_AUTO_RUN', 'cli')));
    $shouldRunMigrations = PHP_SAPI === 'cli' || !CRM_INSTALLED;
    if ($shouldBootstrapSchema && in_array($autoMigrationsEnv, ['1', 'true', 'yes', 'on', 'web'], true)) {
        $shouldRunMigrations = true;
    } elseif ($autoMigrationsEnv === 'cli') {
        $shouldRunMigrations = PHP_SAPI === 'cli' || !CRM_INSTALLED;
    } elseif (in_array($autoMigrationsEnv, ['0', 'false', 'no', 'off'], true)) {
        $shouldRunMigrations = PHP_SAPI === 'cli';
    }
    $migrationEntrypointOwnsExecution = defined('NEXGESTION_MIGRATION_ENTRYPOINT')
        && NEXGESTION_MIGRATION_ENTRYPOINT === true;
    if ($shouldRunMigrations && !$migrationEntrypointOwnsExecution) {
        MigrationRunner::applyPending($pdo, $driver, __DIR__ . '/db/migrations');
    }

    $GLOBALS['nexgestion_db_bootstrapped'] = true;

    // Las inclusiones del router no pasan por esta puerta; solo scripts actions/* ejecutados por HTTP.
    require_once __DIR__ . '/actions/_http_gate.php';
    crm_guard_direct_action_request($pdo, __DIR__);
} catch (PDOException $e) {
    error_log('Error de base de datos: ' . $e->getMessage());
    if (PHP_SAPI !== 'cli' && function_exists('crm_error_render')) {
        crm_error_render(503, ['code' => 'database_unavailable']);
    }
    die('Error de conexión a la base de datos.');
}
