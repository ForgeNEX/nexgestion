<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/kanban.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$assert(str_contains($source, "ui_button_classes('primary', 'sm')"), 'Las acciones principales usan CoreButton.');
$assert(str_contains($source, "ui_button_classes('secondary', 'sm')"), 'Las acciones secundarias usan CoreButton.');
$assert(str_contains($source, "ui_field_classes('select', 'sm')") && str_contains($source, 'data-core-select'), 'El filtro de sector usa CoreForm/CoreSelect.');
$assert(str_contains($source, 'ui_selectable_classes(\'toggle\')') && str_contains($source, 'aria-pressed'), 'La vista Kanban/Lista usa CoreSelectable con estado accesible.');
$assert(str_contains($source, 'ui_badge_classes(') && str_contains($source, 'gpc_lead_score_tone('), 'Los estados usan CoreStates/CoreBadge semánticos.');
$assert(str_contains($source, 'data-core-pines-modal-root="1"') && str_contains($source, 'CorePines.openModal') && str_contains($source, 'CorePines.closeModal'), 'La respuesta usa el ciclo de vida del Modal CorePines.');
$assert(str_contains($source, 'CorePines.toast'), 'El feedback de respuesta delega en CorePines Toast.');
$assert(str_contains($source, 'data-gpc-kanban-root') && str_contains($source, 'data-gpc-kanban-move-form'), 'Drag/drop está acotado a la raíz y una forma HTMX.');
$assert(str_contains($source, "root.addEventListener('dragstart'") && str_contains($source, 'root.dataset.gpcDndInitialized'), 'Los listeners de drag/drop son locales e idempotentes tras swaps.');
$assert(str_contains($source, "action' => 'kanban_move'") && str_contains($source, 'requestSubmit()'), 'Drag/drop conserva kanban_move y delega el swap a HTMX.');
$assert(str_contains($source, 'name="id"') && str_contains($source, 'name="kanban_stage_id"'), 'Drag/drop conserva id y kanban_stage_id.');
$assert(str_contains($source, "action' => 'kanban_delete_stageless'") && str_contains($source, 'name="delete_stageless"') && str_contains($source, 'value="1"'), 'El borrado conserva su payload y usa la acción declarada.');
$assert(!str_contains($source, 'if ($_SERVER[\'REQUEST_METHOD\'] === \'POST\' && !empty($_POST[\'delete_stageless\']))'), 'La vista no ejecuta mutaciones POST fuera del dispatcher.');
$assert(!str_contains($source, "document.getElementById('main-content').innerHTML"), 'El fragmento no recompone manualmente el shell tras las mutaciones.');
$assert(!str_contains($source, "document.addEventListener('dragstart'"), 'Drag/drop no instala listeners globales document.');
$assert(!str_contains($source, "document.addEventListener('keydown', function(e)"), 'El modal de respuesta no instala Escape global por cada swap.');
$assert(str_contains($source, 'localStorage.getItem(\'gpc_kanban_view\')'), 'La preferencia de vista sigue siendo local y persistente.');

$actions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    $actions[(string) ($action['view'] ?? '') . '::' . (string) ($action['id'] ?? '')] = true;
}
$assert(isset($actions['gpc_kanban::kanban_move']), 'El manifiesto conserva kanban_move en gpc_kanban.');
$assert(isset($actions['gpc_kanban::kanban_note']), 'El manifiesto conserva kanban_note en gpc_kanban.');
$assert(isset($actions['gpc_kanban::kanban_date']), 'El manifiesto conserva kanban_date en gpc_kanban.');
$assert(isset($actions['gpc_kanban::kanban_delete_stageless']), 'El manifiesto declara la acción de borrado de prospectos sin fase.');
$deleteAction = null;
foreach (($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'kanban_delete_stageless') $deleteAction = $action;
}
$kanbanView = null;
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'gpc_kanban') $kanbanView = $view;
}
$assert(($deleteAction['permission'] ?? '') === 'gpc_kanban.eliminar' && in_array('eliminar', $kanbanView['permissions'] ?? [], true), 'El borrado requiere el permiso granular gpc_kanban.eliminar.');
$deleteActionPath = $moduleRoot . '/actions/kanban_delete_stageless.php';
$deleteActionSource = is_file($deleteActionPath) ? (string) file_get_contents($deleteActionPath) : '';
$assert(str_contains($deleteActionSource, "['gpc_kanban.eliminar']") && str_contains($deleteActionSource, "['POST']"), 'La acción reutiliza el guard común con permiso y método POST.');
$assert(str_contains($deleteActionSource, 'SELECT id FROM mod_gpc_prospects') && str_contains($deleteActionSource, "WHERE section = 'KANBAN' AND (kanban_stage_id IS NULL OR kanban_stage_id = 0)") && str_contains($deleteActionSource, 'DELETE FROM mod_gpc_prospects'), 'La acción opera sólo sobre prospectos Kanban sin etapa y sus datos relacionados.');

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec("INSERT INTO mod_gpc_kanban_stages (id, sector_id, slug, name, color, order_pos) VALUES
    (40, NULL, 'contactado-test', 'Contactado test', 'blue', 1),
    (41, NULL, 'propuesta-test', 'Propuesta test', 'amber', 2)");
$pdo->exec("INSERT INTO mod_gpc_sectors (id, parent_id, name, slug, color, order_pos)
    VALUES (20, NULL, 'Sector de prueba', 'sector-prueba', '#336699', 1)");
$pdo->exec("INSERT INTO mod_gpc_prospects
    (id, type, name, company_name, mobile_phone, email, sector_id, section, kanban_stage_id,
     status, lead_score, next_action_date, last_contact_at, last_contact_method)
    VALUES (31, 'PERSON', 'Prospecto Kanban', 'Empresa de prueba', '+34123456789', 'kanban@example.test',
            20, 'KANBAN', 40, 'EN_KANBAN', 'warm', date('now'), datetime('now'), 'call')");
$pdo->exec("INSERT INTO mod_gpc_prospects (id, type, name, section, kanban_stage_id, status)
    VALUES (32, 'PERSON', 'Prospecto sin fase', 'KANBAN', NULL, 'EN_KANBAN')");
$pdo->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)");
$pdo->exec("INSERT INTO users (id, name) VALUES (5, 'Agente de prueba')");
$gestor_modulos = new class {
    public bool $allow = true;

    public function tienePermiso(string $module, string $permission, ?int $groupId): bool
    {
        return $this->allow && $module === 'gestion_prospectos_clientes' && $permission === 'gpc_kanban.eliminar' && $groupId === 5;
    }
};
$current_group_id = 5;

$_SESSION = ['user_id' => 5];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['view' => 'gpc_kanban', 'sector' => '20'];
$_POST = [];
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) return true;
    $warnings[] = $message;
    return true;
});
ob_start();
include $viewPath;
$html = (string) ob_get_clean();
restore_error_handler();

$assert($warnings === [], 'Kanban renderiza en SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(str_contains($html, 'Contactado test') && str_contains($html, 'Prospecto Kanban'), 'La etapa y su prospecto se renderizan en Kanban/Lista.');
$assert(str_contains($html, 'name="sector"') && str_contains($html, 'value="20" selected'), 'El filtro de sector conserva el valor seleccionado.');
$assert(str_contains($html, 'data-gpc-drag-id="31"') && str_contains($html, 'data-gpc-drop-stage="40"'), 'La tarjeta y destino conservan sus identificadores de drag/drop.');
$assert(str_contains($html, 'hx-target="#main-content" hx-swap="innerHTML"') && str_contains($html, 'hx-push-url="true"'), 'Navegación y mutaciones conservan el contrato HTMX.');
$assert(str_contains($html, 'gpc-replied-popup') && str_contains($html, 'gpc-replied-note'), 'El flujo de respuesta permanece disponible.');
$assert(str_contains($html, 'hx-post="router.php?view=gpc_kanban&amp;action=kanban_delete_stageless"') && str_contains($html, 'name="delete_stageless" value="1"'), 'El usuario con permiso ve el formulario de borrado sobre la ruta declarada y conserva el payload.');
$gestor_modulos->allow = false;
ob_start();
include $viewPath;
$deniedHtml = (string) ob_get_clean();
$assert(!str_contains($deniedHtml, 'action=kanban_delete_stageless'), 'El formulario no se muestra a quien carece de gpc_kanban.eliminar.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_kanban_uix_contract_test: OK (SQLite :memory:)\n");
