<?php
declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "expenses_core_list_v2_render_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, group_id INTEGER)');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, group_id INTEGER)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, group_id INTEGER)');
$pdo->exec((string) file_get_contents($baseDir . '/db/migrations/sqlite/20260718_000120_add_core_expenses.sql'));
$pdo->exec((string) file_get_contents($baseDir . '/db/migrations/sqlite/20260719_000121_add_core_expense_lines.sql'));

$pdo->exec("INSERT INTO users (id, name, email, group_id) VALUES (1, 'Equipo', 'equipo@example.test', 1)");
$pdo->exec("INSERT INTO clients (id, name, group_id) VALUES (1, 'Acme Norte', 1)");
$pdo->exec("INSERT INTO prospects (id, name, group_id) VALUES (2, 'Beta Sur', 1)");
$insertExpense = $pdo->prepare('INSERT INTO core_expenses (
    id, group_id, title, description, category, tags_json, amount, currency,
    expense_date, client_id, prospect_id, created_by_user_id
) VALUES (
    :id, 1, :title, :description, :category, :tags, :amount, :currency,
    :expense_date, :client_id, :prospect_id, 1
)');
$expenses = [
    [10, 'Licencia CRM', 'Renovación anual crítica', 'Software', '["mensual","proveedor"]', 90, 'EUR', '2026-08-12', 1, null],
    [11, 'Viaje comercial', 'Visita a cuenta del sur', 'Viajes', '["desplazamiento"]', 450, 'EUR', '2026-08-11', null, 2],
    [12, 'Material oficina', 'Reposición interna', 'Material', '[]', 35, 'EUR', '2026-08-10', null, null],
];
foreach ($expenses as [$id, $title, $description, $category, $tags, $amount, $currency, $expenseDate, $clientId, $prospectId]) {
    $insertExpense->execute([
        ':id' => $id,
        ':title' => $title,
        ':description' => $description,
        ':category' => $category,
        ':tags' => $tags,
        ':amount' => $amount,
        ':currency' => $currency,
        ':expense_date' => $expenseDate,
        ':client_id' => $clientId,
        ':prospect_id' => $prospectId,
    ]);
    $pdo->prepare('INSERT INTO core_expense_lines (expense_id, position, title, category, amount, currency) VALUES (:id, 0, :title, :category, :amount, :currency)')
        ->execute([':id' => $id, ':title' => $title, ':category' => $category, ':amount' => $amount, ':currency' => $currency]);
}
for ($index = 0; $index < 12; $index++) {
    $fillerId = 100 + $index;
    $fillerTitle = 'Gasto de prueba ' . $index;
    $insertExpense->execute([
        ':id' => $fillerId,
        ':title' => $fillerTitle,
        ':description' => 'Registro para verificar paginación',
        ':category' => 'General',
        ':tags' => '[]',
        ':amount' => 10 + $index,
        ':currency' => 'EUR',
        ':expense_date' => '2026-08-13',
        ':client_id' => null,
        ':prospect_id' => null,
    ]);
    $pdo->prepare('INSERT INTO core_expense_lines (expense_id, position, title, category, amount, currency) VALUES (:id, 0, :title, :category, :amount, :currency)')
        ->execute([':id' => $fillerId, ':title' => $fillerTitle, ':category' => 'General', ':amount' => 10 + $index, ':currency' => 'EUR']);
}

$gestor_modulos = new class {
    public function tienePermiso(string $module, string $permission, mixed $groupId): bool
    {
        return $module === 'crm_core' && in_array($permission, [
            'gastos.crear',
            'gastos.editar',
            'gastos.eliminar',
            'media.ver',
            'media.crear',
        ], true);
    }
};
$current_group_id = 1;

$render = static function (array $query) use ($baseDir, $pdo, $gestor_modulos, $current_group_id): string {
    $_GET = $query;
    $_POST = [];
    ob_start();
    include $baseDir . '/views/partials/gestion_gastos.php';
    return (string) ob_get_clean();
};

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

try {
    $html = $render(['mode' => 'list', 'sort' => 'amount_desc', 'per_page' => '10']);
    $assert(substr_count($html, 'data-core-list="gastos"') === 1 && str_contains($html, 'data-core-list-contract="v2"'), 'El listado declara una única superficie CoreList v2.');
    $assert(str_contains($html, 'data-ds-surface="hero" class="rounded-2xl') && str_contains($html, 'mb-4'), 'El hero conserva separación visual antes de la superficie CoreList.');
    $assert(str_contains($html, 'data-core-list-search="server"') && str_contains($html, 'Buscar por concepto, detalle, categoría, etiqueta o relación'), 'El buscador persistente declara todos los campos resueltos en servidor.');
    $assert(str_contains($html, 'name="expense_category"') && str_contains($html, 'name="expense_relation"') && str_contains($html, 'name="expense_tag"'), 'Los filtros secundarios se componen dentro del popover canónico.');
    $assert(strpos($html, 'Viaje comercial') < strpos($html, 'Licencia CRM'), 'El orden por importe se aplica antes de renderizar la página.');
    $assert(str_contains($html, 'expense_tag=mensual') && str_contains($html, 'data-core-hover-card="1"'), 'Las etiquetas vivas y Hover Cards del dominio permanecen disponibles.');
    $assert(str_contains($html, 'data-expense-open-files="10"') && str_contains($html, 'data-expense-open-composer'), 'Archivos y edición conservan sus acciones autorizadas.');
    $assert(str_contains($html, 'group transition-colors hover:bg-secondary/[0.035]') && str_contains($html, 'md:group-hover:opacity-100 md:group-focus-within:opacity-100'), 'Las acciones aparecen con hover de fila y permanecen accesibles por foco y en táctil.');
    $assert(str_contains($html, 'text-right font-bold text-red-600">-450,00 EUR'), 'Los gastos se representan visualmente como importes negativos en rojo.');

    $filteredHtml = $render([
        'mode' => 'list',
        'search' => 'crítica',
        'expense_category' => 'Software',
        'expense_relation' => 'client',
        'expense_tag' => 'mensual',
        'expense_from' => '2026-08-12',
        'expense_to' => '2026-08-13',
        'sort' => 'date_desc',
        'per_page' => '10',
    ]);
    $assert(str_contains($filteredHtml, 'Licencia CRM') && !str_contains($filteredHtml, 'Viaje comercial') && !str_contains($filteredHtml, 'Material oficina'), 'Búsqueda y filtros se aplican al conjunto completo antes de paginar.');
    $assert(str_contains($filteredHtml, 'name="search" value="crítica"') && str_contains($filteredHtml, 'value="Software" selected') && str_contains($filteredHtml, 'name="expense_tag" value="mensual"'), 'El estado normalizado permanece visible después del swap.');

    $relationHtml = $render([
        'mode' => 'list',
        'search' => 'Beta Sur',
        'expense_relation' => 'prospect',
        'sort' => 'date_desc',
        'per_page' => '10',
    ]);
    $assert(str_contains($relationHtml, 'Viaje comercial') && !str_contains($relationHtml, 'Licencia CRM'), 'La búsqueda incluye la entidad relacionada que ve el usuario.');

    $linkedHtml = $render([
        'mode' => 'list',
        'expense_linked' => '1',
        'sort' => 'date_desc',
        'per_page' => '10',
    ]);
    $assert(str_contains($linkedHtml, 'value="linked" selected') && str_contains($linkedHtml, 'Licencia CRM') && !str_contains($linkedHtml, 'Material oficina'), 'El enlace KPI histórico se normaliza como filtro visible de registros vinculados.');
} catch (Throwable $error) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $assert(false, 'La vista renderiza sin excepciones: ' . $error->getMessage());
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
