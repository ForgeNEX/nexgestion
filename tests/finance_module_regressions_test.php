<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Application/Service/ExpenseService.php';

use App\Application\Service\CommercialDocumentService;
use App\Application\Service\ExpenseService;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "SKIP: PDO SQLite no disponible.\n");
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, group_id INTEGER)');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, group_id INTEGER)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, email TEXT, group_id INTEGER)');
$pdo->exec(file_get_contents(dirname(__DIR__) . '/db/migrations/sqlite/20260525_000081_add_core_proposals_budgets.sql'));
$pdo->exec(file_get_contents(dirname(__DIR__) . '/db/migrations/sqlite/20260718_000120_add_core_expenses.sql'));
$pdo->exec('ALTER TABLE core_expenses ADD COLUMN template_snapshot_json TEXT NULL');
$pdo->exec(file_get_contents(dirname(__DIR__) . '/db/migrations/sqlite/20260719_000121_add_core_expense_lines.sql'));

$pdo->exec("INSERT INTO users (id, name, email, group_id) VALUES (1, 'Tester', 'tester@example.test', 1), (2, 'Other', 'other@example.test', 2)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$expenseService = new ExpenseService($pdo);
$createdExpense = $expenseService->create(1, [
    'expense_date' => '2026-08-01',
    'lines' => [
        ['title' => 'Hotel', 'amount' => '10.00', 'category' => 'Viajes', 'currency' => 'EUR'],
        ['title' => 'Taxi', 'amount' => '20.00', 'category' => 'Viajes', 'currency' => 'EUR'],
    ],
], 1);
$assert(($createdExpense['ok'] ?? false) === true, 'El gasto multi-línea debe crearse: ' . (string) ($createdExpense['error'] ?? 'sin detalle'));
$expenseId = (int) ($createdExpense['data']['id'] ?? 0);
$headerAmount = (float) $pdo->query('SELECT amount FROM core_expenses WHERE id = ' . $expenseId)->fetchColumn();
$assert($headerAmount === 30.0, 'El importe de cabecera debe ser la suma de las líneas.');

$beforeUpdate = $expenseService->show(1, $expenseId);
$beforeLines = $beforeUpdate['data']['lines'] ?? [];
$caught = false;
try {
    $expenseService->update(1, $expenseId, [
        'title' => 'No debe persistir',
        'amount' => 99,
        'expense_date' => '2026-08-02',
        'lines' => [
            ['title' => 'Nueva', 'amount' => 5, 'category' => 'Viajes', 'currency' => 'EUR'],
            ['title' => '', 'amount' => 6, 'category' => 'Viajes', 'currency' => 'EUR'],
        ],
    ], 1);
} catch (Throwable) {
    $caught = true;
}
$afterUpdate = $expenseService->show(1, $expenseId);
$assert($caught === false, 'Una actualización inválida debe devolverse como error controlado.');
$assert(($afterUpdate['data']['title'] ?? '') === ($beforeUpdate['data']['title'] ?? ''), 'Una actualización inválida no debe modificar la cabecera.');
$assert(count($afterUpdate['data']['lines'] ?? []) === count($beforeLines), 'Una actualización inválida no debe reemplazar las líneas.');

foreach ([['core_proposals', 'proposal', 'P'], ['core_budgets', 'budget', 'B']] as [$table, $type, $prefix]) {
    for ($i = 1; $i <= 3; $i++) {
        $date = sprintf('2026-08-0%d 00:00:00', 10 - $i);
        $stmt = $pdo->prepare("INSERT INTO {$table} (group_id, title, status, updated_at) VALUES (1, :title, 'draft', :updated_at)");
        $stmt->execute([':title' => $prefix . $i, ':updated_at' => $date]);
    }
}
$pdo->exec("INSERT INTO core_proposals (group_id, title, status, updated_at) VALUES (2, 'Other group', 'draft', '2026-08-20 00:00:00')");

require_once dirname(__DIR__) . '/src/Application/Service/CommercialDocumentService.php';
$commercialService = new CommercialDocumentService($pdo);
$groupOnePageThree = $commercialService->list(['group_id' => 1, 'limit' => 2, 'page' => 3]);
$assert((int) ($groupOnePageThree['total'] ?? 0) === 6, 'El total debe incluir solo los documentos del grupo.');
$assert(count($groupOnePageThree['items'] ?? []) === 2, 'La última página global debe contener los documentos restantes.');
$allTitles = [];
for ($page = 1; $page <= 3; $page++) {
    $pageResult = $commercialService->list(['group_id' => 1, 'limit' => 2, 'page' => $page]);
    foreach ($pageResult['items'] ?? [] as $item) {
        $allTitles[] = (string) ($item['title'] ?? '');
    }
}
$assert(!in_array('Other group', $allTitles, true), 'El listado no debe exponer documentos de otro grupo.');
$assert(count(array_unique($allTitles)) === 6, 'La paginación no debe omitir ni repetir documentos.');

$crossGroup = $commercialService->show('proposal', 4, 1);
$assert(($crossGroup['ok'] ?? true) === false && (int) ($crossGroup['status'] ?? 0) === 404, 'La lectura debe bloquear documentos de otro grupo.');

fwrite(STDOUT, "finance_module_regressions_test: OK\n");
