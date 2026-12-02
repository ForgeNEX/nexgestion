<?php

declare(strict_types=1);

$root = dirname(__DIR__);
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "taller_reparaciones_crm_budget_sync_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

require_once $root . '/vendor/autoload.php';
require_once $root . '/helpers.php';
require_once $root . '/modules/taller_reparaciones/lib/settings.php';
require_once $root . '/modules/taller_reparaciones/lib/commercial_budget.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, group_id INTEGER)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, email TEXT, group_id INTEGER)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, group_id INTEGER)');
$pdo->exec((string) file_get_contents($root . '/db/migrations/sqlite/20260525_000081_add_core_proposals_budgets.sql'));
$pdo->exec((string) file_get_contents($root . '/db/migrations/sqlite/20260602_000086_add_terms_to_core_proposals_budgets.sql'));
foreach (['core_proposals', 'core_budgets'] as $table) {
    $pdo->exec("ALTER TABLE {$table} ADD COLUMN discount_type TEXT NOT NULL DEFAULT 'none'");
    $pdo->exec("ALTER TABLE {$table} ADD COLUMN discount_value NUMERIC NOT NULL DEFAULT 0");
    $pdo->exec("ALTER TABLE {$table} ADD COLUMN discount_total NUMERIC NOT NULL DEFAULT 0");
}
foreach (['core_proposal_items', 'core_budget_items'] as $table) {
    $pdo->exec("ALTER TABLE {$table} ADD COLUMN line_discount_pct NUMERIC NOT NULL DEFAULT 0");
    $pdo->exec("ALTER TABLE {$table} ADD COLUMN line_discount_amount NUMERIC NOT NULL DEFAULT 0");
}
$pdo->exec((string) file_get_contents($root . '/modules/taller_reparaciones/db/install.sqlite.sql'));

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo->exec("INSERT INTO users (id, name, email, group_id) VALUES (1, 'Técnico', 'tecnico@example.test', 7)");
$pdo->exec("INSERT INTO clients (id, name, email, group_id) VALUES (1, 'Cliente taller', 'cliente@example.test', 7)");
$pdo->exec("INSERT INTO mod_tr_vehicles (id, client_id, plate, brand, model) VALUES (1, 1, '1234ABC', 'Seat', 'León')");
$pdo->exec("INSERT INTO mod_tr_work_orders (id, client_id, vehicle_id, public_code, security_lastname, status) VALUES (1, 1, 1, 'TRKCRM1', 'cliente', 'diagnostico')");
$pdo->exec("INSERT INTO mod_tr_parts_used (work_order_id, part_name, quantity, unit_price, is_public) VALUES (1, 'Filtro de aceite', 2, 100, 1)");
$pdo->exec("INSERT INTO mod_tr_labor_entries (work_order_id, concept, minutes, hourly_rate, is_public) VALUES (1, 'Revisión', 30, 60, 1)");

$first = tr_commercial_budget_sync($pdo, 1, 1, 7);
$assert(($first['ok'] ?? false) === true && ($first['created'] ?? false) === true, 'La primera línea pública crea el presupuesto CRM en borrador.');
$budgetId = (int) ($first['budget_id'] ?? 0);
$assert($budgetId > 0, 'El presupuesto CRM devuelve su identificador.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM core_budgets')->fetchColumn() === 1, 'La sincronización es única por orden.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM core_budget_items WHERE budget_id = ' . $budgetId)->fetchColumn() === 2, 'Piezas y mano de obra se convierten en líneas CRM.');
$total = (float) $pdo->query('SELECT total FROM core_budgets WHERE id = ' . $budgetId)->fetchColumn();
$assert(abs($total - 278.30) < 0.01, 'El total CRM calcula pieza, tiempo e IVA.');
$assert((int) $pdo->query('SELECT crm_budget_id FROM mod_tr_estimates WHERE work_order_id = 1')->fetchColumn() === $budgetId, 'La orden conserva el vínculo con el presupuesto CRM.');
$partsTotal = (float) $pdo->query('SELECT total_parts FROM mod_tr_estimates WHERE work_order_id = 1')->fetchColumn();
$laborTotal = (float) $pdo->query('SELECT total_labor FROM mod_tr_estimates WHERE work_order_id = 1')->fetchColumn();
$assert(abs($partsTotal - 200.00) < 0.01, 'La proyección heredada conserva el subtotal de piezas.');
$assert(abs($laborTotal - 30.00) < 0.01, 'La proyección heredada conserva el subtotal de mano de obra.');

$pdo->exec('UPDATE mod_tr_parts_used SET quantity = 3 WHERE work_order_id = 1');
$second = tr_commercial_budget_sync($pdo, 1, 1, 7);
$assert(($second['ok'] ?? false) === true && ($second['updated'] ?? false) === true, 'Una modificación actualiza el borrador CRM existente.');
$assert((int) ($second['budget_id'] ?? 0) === $budgetId, 'La actualización no duplica el presupuesto CRM.');
$updatedTotal = (float) $pdo->query('SELECT total FROM core_budgets WHERE id = ' . $budgetId)->fetchColumn();
$assert(abs($updatedTotal - 399.30) < 0.01, 'La actualización recalcula las líneas y el total CRM.');

$status = tr_commercial_budget_sync_status($pdo, 1, 'approved', 1, 7);
$assert(($status['ok'] ?? false) === true, 'El estado heredado del portal se sincroniza con el CRM.');
$assert((string) $pdo->query('SELECT status FROM core_budgets WHERE id = ' . $budgetId)->fetchColumn() === 'accepted', 'Aprobado en taller se traduce a accepted en el CRM.');
$locked = tr_commercial_budget_sync($pdo, 1, 1, 7);
$assert(($locked['locked'] ?? false) === true, 'Un presupuesto aceptado queda protegido frente a sobrescrituras automáticas.');

echo "taller_reparaciones_crm_budget_sync_test: OK\n";
