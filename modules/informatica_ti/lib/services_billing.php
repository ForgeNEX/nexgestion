<?php
declare(strict_types=1);

function it_services_ensure_schema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $cols = [];
        $rows = $pdo->query("PRAGMA table_info('mod_it_client_services')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $name = strtolower(trim((string) ($row['name'] ?? '')));
            if ($name !== '') {
                $cols[$name] = true;
            }
        }
        if (!isset($cols['recurrence_interval'])) {
            $pdo->exec("ALTER TABLE mod_it_client_services ADD COLUMN recurrence_interval INTEGER NOT NULL DEFAULT 1");
        }
        if (!isset($cols['recurrence_unit'])) {
            $pdo->exec("ALTER TABLE mod_it_client_services ADD COLUMN recurrence_unit TEXT NOT NULL DEFAULT 'month'");
        }
        if (!isset($cols['started_at'])) {
            $pdo->exec("ALTER TABLE mod_it_client_services ADD COLUMN started_at TEXT NULL");
        }
        if (!isset($cols['last_billed_at'])) {
            $pdo->exec("ALTER TABLE mod_it_client_services ADD COLUMN last_billed_at TEXT NULL");
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_service_billing_history (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                service_id INTEGER NOT NULL,
                client_id INTEGER NOT NULL,
                billed_for_date TEXT NOT NULL,
                billed_amount REAL,
                currency TEXT NOT NULL DEFAULT 'EUR',
                status TEXT NOT NULL DEFAULT 'facturado',
                notes TEXT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_billing_history_service ON mod_it_service_billing_history(service_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_billing_history_client ON mod_it_service_billing_history(client_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_it_billing_history_date ON mod_it_service_billing_history(billed_for_date)");
    } else {
        $cols = [];
        $stmt = $pdo->query("SHOW COLUMNS FROM mod_it_client_services");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($rows as $row) {
            $field = strtolower(trim((string) ($row['Field'] ?? '')));
            if ($field !== '') {
                $cols[$field] = true;
            }
        }
        if (!isset($cols['recurrence_interval'])) {
            $pdo->exec("ALTER TABLE mod_it_client_services ADD COLUMN recurrence_interval INT NOT NULL DEFAULT 1");
        }
        if (!isset($cols['recurrence_unit'])) {
            $pdo->exec("ALTER TABLE mod_it_client_services ADD COLUMN recurrence_unit VARCHAR(20) NOT NULL DEFAULT 'month'");
        }
        if (!isset($cols['started_at'])) {
            $pdo->exec("ALTER TABLE mod_it_client_services ADD COLUMN started_at DATE NULL");
        }
        if (!isset($cols['last_billed_at'])) {
            $pdo->exec("ALTER TABLE mod_it_client_services ADD COLUMN last_billed_at DATE NULL");
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_it_service_billing_history (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                service_id INT UNSIGNED NOT NULL,
                client_id INT UNSIGNED NOT NULL,
                billed_for_date DATE NOT NULL,
                billed_amount DECIMAL(12,2) NULL,
                currency VARCHAR(8) NOT NULL DEFAULT 'EUR',
                status VARCHAR(30) NOT NULL DEFAULT 'facturado',
                notes TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_it_billing_history_service (service_id),
                KEY idx_it_billing_history_client (client_id),
                KEY idx_it_billing_history_date (billed_for_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    $ready = true;
}

function it_services_normalize_recurrence_unit(string $unit): string
{
    $unit = strtolower(trim($unit));
    return in_array($unit, ['day', 'week', 'month', 'year'], true) ? $unit : 'month';
}

function it_services_cycle_label(int $interval, string $unit): string
{
    $interval = max(1, $interval);
    $unit = it_services_normalize_recurrence_unit($unit);
    if ($unit === 'day') {
        return $interval === 1 ? 'Cada día' : ('Cada ' . $interval . ' días');
    }
    if ($unit === 'week') {
        return $interval === 1 ? 'Cada semana' : ('Cada ' . $interval . ' semanas');
    }
    if ($unit === 'year') {
        return $interval === 1 ? 'Cada año' : ('Cada ' . $interval . ' años');
    }
    return $interval === 1 ? 'Cada mes' : ('Cada ' . $interval . ' meses');
}

function it_services_add_interval(string $dateYmd, int $interval, string $unit): string
{
    $interval = max(1, $interval);
    $unit = it_services_normalize_recurrence_unit($unit);
    $dt = new DateTimeImmutable($dateYmd . ' 00:00:00');
    if ($unit === 'day') {
        return $dt->modify('+' . $interval . ' day')->format('Y-m-d');
    }
    if ($unit === 'week') {
        return $dt->modify('+' . $interval . ' week')->format('Y-m-d');
    }
    if ($unit === 'year') {
        return $dt->modify('+' . $interval . ' year')->format('Y-m-d');
    }
    return $dt->modify('+' . $interval . ' month')->format('Y-m-d');
}

function it_services_process_due_billings(PDO $pdo): int
{
    it_services_ensure_schema($pdo);

    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $processed = 0;
    $select = $pdo->prepare("
        SELECT id, client_id, price_amount, next_charge_at, recurrence_interval, recurrence_unit
        FROM mod_it_client_services
        WHERE status = 'activo'
          AND billing_mode = 'recurrente'
          AND next_charge_at IS NOT NULL
          AND next_charge_at <= :today
        ORDER BY next_charge_at ASC, id ASC
        LIMIT 500
    ");
    $select->execute([':today' => $today]);
    $rows = $select->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if ($rows === []) {
        return 0;
    }

    $insertHist = $pdo->prepare("
        INSERT INTO mod_it_service_billing_history
        (service_id, client_id, billed_for_date, billed_amount, currency, status, notes, created_at)
        VALUES
        (:service_id, :client_id, :billed_for_date, :billed_amount, 'EUR', 'facturado', :notes, CURRENT_TIMESTAMP)
    ");
    $updateService = $pdo->prepare("
        UPDATE mod_it_client_services
        SET last_billed_at = :last_billed_at,
            next_charge_at = :next_charge_at,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");

    foreach ($rows as $row) {
        $serviceId = (int) ($row['id'] ?? 0);
        $clientId = (int) ($row['client_id'] ?? 0);
        $nextChargeAt = trim((string) ($row['next_charge_at'] ?? ''));
        if ($serviceId <= 0 || $clientId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextChargeAt)) {
            continue;
        }
        $interval = max(1, (int) ($row['recurrence_interval'] ?? 1));
        $unit = it_services_normalize_recurrence_unit((string) ($row['recurrence_unit'] ?? 'month'));
        $amount = isset($row['price_amount']) ? (float) $row['price_amount'] : null;

        $cursor = $nextChargeAt;
        $guard = 0;
        while ($cursor <= $today && $guard < 120) {
            $insertHist->execute([
                ':service_id' => $serviceId,
                ':client_id' => $clientId,
                ':billed_for_date' => $cursor,
                ':billed_amount' => $amount,
                ':notes' => 'Cierre automático por ciclo recurrente',
            ]);
            $processed++;
            $cursor = it_services_add_interval($cursor, $interval, $unit);
            $guard++;
        }

        $updateService->execute([
            ':id' => $serviceId,
            ':last_billed_at' => $nextChargeAt,
            ':next_charge_at' => $cursor,
        ]);
    }

    return $processed;
}

