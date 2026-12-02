<?php

function wp_connector_ensure_schema(PDO $pdo): void
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS wp_connector_checkpoints (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            entity TEXT NOT NULL,
            checkpoint_value TEXT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (site_id, entity),
            FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS wp_connector_client_map (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            external_customer_id TEXT NOT NULL,
            client_id INTEGER NOT NULL,
            email TEXT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (site_id, external_customer_id),
            FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
        )");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wp_connector_client_map_client ON wp_connector_client_map(client_id)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS wp_connector_order_map (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            external_order_id TEXT NOT NULL,
            external_customer_id TEXT NULL,
            local_client_id INTEGER NULL,
            order_number TEXT NULL,
            order_status TEXT NULL,
            total_amount REAL NULL,
            currency TEXT NULL,
            payload_json TEXT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (site_id, external_order_id),
            FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE,
            FOREIGN KEY (local_client_id) REFERENCES clients(id) ON DELETE SET NULL
        )");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wp_connector_order_map_client ON wp_connector_order_map(local_client_id)");
        return;
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS wp_connector_checkpoints (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        site_id INT UNSIGNED NOT NULL,
        entity VARCHAR(50) NOT NULL,
        checkpoint_value VARCHAR(190) NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_wp_connector_checkpoint (site_id, entity),
        CONSTRAINT fk_wp_connector_checkpoints_site FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS wp_connector_client_map (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        site_id INT UNSIGNED NOT NULL,
        external_customer_id VARCHAR(80) NOT NULL,
        client_id INT UNSIGNED NOT NULL,
        email VARCHAR(190) NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_wp_connector_client_map (site_id, external_customer_id),
        KEY idx_wp_connector_client_map_client (client_id),
        CONSTRAINT fk_wp_connector_client_map_site FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE,
        CONSTRAINT fk_wp_connector_client_map_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS wp_connector_order_map (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        site_id INT UNSIGNED NOT NULL,
        external_order_id VARCHAR(80) NOT NULL,
        external_customer_id VARCHAR(80) NULL,
        local_client_id INT UNSIGNED NULL,
        order_number VARCHAR(80) NULL,
        order_status VARCHAR(40) NULL,
        total_amount DECIMAL(12,2) NULL,
        currency VARCHAR(12) NULL,
        payload_json LONGTEXT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_wp_connector_order_map (site_id, external_order_id),
        KEY idx_wp_connector_order_map_client (local_client_id),
        CONSTRAINT fk_wp_connector_order_map_site FOREIGN KEY (site_id) REFERENCES wp_connector_sites(id) ON DELETE CASCADE,
        CONSTRAINT fk_wp_connector_order_map_client FOREIGN KEY (local_client_id) REFERENCES clients(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function wp_connector_get_site(PDO $pdo, string $siteKey): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM wp_connector_sites WHERE site_key = :site_key LIMIT 1');
    $stmt->execute([':site_key' => strtolower(trim($siteKey))]);
    $site = $stmt->fetch(PDO::FETCH_ASSOC);
    return $site ?: null;
}

function wp_connector_insert_run(PDO $pdo, int $siteId, string $status, string $entity, ?array $stats = null, ?string $error = null): void
{
    $stmt = $pdo->prepare('INSERT INTO wp_connector_sync_runs (site_id, run_type, status, entity, started_at, finished_at, stats_json, error_message, created_at) VALUES (:site_id, :run_type, :status, :entity, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, :stats_json, :error_message, CURRENT_TIMESTAMP)');
    $statsJson = $stats ? json_encode($stats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $stmt->execute([
        ':site_id' => $siteId,
        ':run_type' => 'pull',
        ':status' => $status,
        ':entity' => $entity,
        ':stats_json' => $statsJson !== false ? $statsJson : null,
        ':error_message' => $error,
    ]);
}
