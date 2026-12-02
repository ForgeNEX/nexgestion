<?php

declare(strict_types=1);

if ((string) getenv('HOSPITALITY_OPS_MYSQL_CERTIFY') !== '1') {
    echo "[SKIP] Define HOSPITALITY_OPS_MYSQL_CERTIFY=1 para certificar el esquema en MySQL/MariaDB.\n";
    exit(0);
}

if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] PDO MySQL no está disponible en este host.\n";
    exit(0);
}

require_once dirname(__DIR__, 3) . '/config.php';

if (strtolower((string) DB_DRIVER) !== 'mysql') {
    echo "[SKIP] La configuración activa no usa MySQL.\n";
    exit(0);
}

$suffix = bin2hex(random_bytes(12));
$freshDatabase = 'nexgestion_hos100_' . $suffix;
$legacyDatabase = 'nexgestion_hos100_legacy_' . $suffix;
$databasePattern = '/^nexgestion_hos100(?:_legacy)?_[a-f0-9]{24}$/';

$quoteDatabase = static function (string $database) use ($databasePattern): string {
    if (preg_match($databasePattern, $database) !== 1) {
        throw new InvalidArgumentException('Nombre de base efímera rechazado.');
    }
    return '`' . $database . '`';
};

$executeSql = static function (PDO $pdo, string $path): void {
    $sql = (string) file_get_contents($path);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$expectedTables = [
    'res_hospitality_operators',
    'res_hospitality_establishments',
    'res_stay_records',
    'res_travelers',
    'res_entry_forms',
    'res_compliance_snapshots',
    'res_compliance_audit_log',
];
$appendOnlyTables = ['res_entry_forms', 'res_compliance_snapshots', 'res_compliance_audit_log'];
$moduleRoot = dirname(__DIR__);
$pdo = null;
$freshCreated = false;
$legacyCreated = false;

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT),
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $pdo->exec('CREATE DATABASE ' . $quoteDatabase($freshDatabase) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $freshCreated = true;
    $pdo->exec('USE ' . $quoteDatabase($freshDatabase));
    $executeSql($pdo, $moduleRoot . '/db/install.mysql.sql');
    $executeSql($pdo, $moduleRoot . '/db/migrations/mysql/20260813_000005_reservation_guests.sql');
    $executeSql($pdo, $moduleRoot . '/db/migrations/mysql/20260813_000005_reservation_guests.sql');
    $executeSql($pdo, $moduleRoot . '/db/migrations/mysql/20260812_000004_compliance_records.sql');
    $executeSql($pdo, $moduleRoot . '/db/migrations/mysql/20260812_000004_compliance_records.sql');
    $executeSql($pdo, $moduleRoot . '/db/migrations/mysql/20260813_000005_reservation_guests.sql');
    $executeSql($pdo, $moduleRoot . '/db/migrations/mysql/20260813_000005_reservation_guests.sql');

    $placeholders = implode(',', array_fill(0, count($expectedTables), '?'));
    $tables = $pdo->prepare(
        'SELECT table_name, engine FROM information_schema.tables '
        . 'WHERE table_schema = DATABASE() AND table_name IN (' . $placeholders . ')'
    );
    $tables->execute($expectedTables);
    $engines = [];
    foreach ($tables->fetchAll() as $row) {
        $engines[(string) $row['table_name']] = strtoupper((string) $row['engine']);
    }
    foreach ($expectedTables as $table) {
        $assert(($engines[$table] ?? '') === 'INNODB', $table . ' no existe o no usa InnoDB.');
    }

    $column = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = 'updated_at'"
    );
    foreach ($appendOnlyTables as $table) {
        $column->execute([$table]);
        $assert((int) $column->fetchColumn() === 0, $table . ' no conserva semántica append-only.');
    }

    $pdo->exec('CREATE DATABASE ' . $quoteDatabase($legacyDatabase) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $legacyCreated = true;
    $pdo->exec('USE ' . $quoteDatabase($legacyDatabase));
    $pdo->exec('CREATE TABLE res_properties (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, PRIMARY KEY (id)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE res_reservations (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, property_id BIGINT UNSIGNED NOT NULL, guest_name VARCHAR(190) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO res_properties VALUES (NULL)");
    $pdo->exec("INSERT INTO res_reservations (property_id, guest_name) VALUES (1, 'Reserva existente')");
    $executeSql($pdo, $moduleRoot . '/db/migrations/mysql/20260812_000004_compliance_records.sql');
    $executeSql($pdo, $moduleRoot . '/db/migrations/mysql/20260812_000004_compliance_records.sql');
    $assert(
        (string) $pdo->query('SELECT guest_name FROM res_reservations WHERE id = 1')->fetchColumn() === 'Reserva existente',
        'La migración MySQL alteró una reserva existente.'
    );
    $assert((int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'res_reservation_guests'")->fetchColumn() === 1, 'La migración MySQL no crea huéspedes de reserva.');

    echo "hospitality_ops_compliance_schema_mysql_contract_test: OK\n";
} finally {
    if ($pdo instanceof PDO) {
        if ($legacyCreated) {
            $pdo->exec('DROP DATABASE ' . $quoteDatabase($legacyDatabase));
        }
        if ($freshCreated) {
            $pdo->exec('DROP DATABASE ' . $quoteDatabase($freshDatabase));
        }
    }
}
