<?php

declare(strict_types=1);

/** Render contract for PRL training/EPI, semantic KPIs and CorePines dialogs. */

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
require_once $root . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$_SESSION = [];

$schema = (string) file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$soon = date('Y-m-d', strtotime('+15 days'));
$later = date('Y-m-d', strtotime('+60 days'));
$expired = date('Y-m-d', strtotime('-10 days'));
$today = date('Y-m-d');
$pdo->exec("INSERT INTO go_trabajadores (id, nombre) VALUES (1, 'Alba PRL'), (2, 'Bruno EPI')");
$insertPrl = $pdo->prepare('INSERT INTO go_prl (id, trabajador_id, formacion, estado, fecha, fecha_caducidad) VALUES (?, ?, ?, ?, ?, ?)');
$insertPrl->execute([1, 1, 'PRL 20h vigente', 'vigente', $today, $soon]);
$insertPrl->execute([2, 1, 'Alturas caducada', 'caducada', $today, $expired]);
$insertPrl->execute([3, 2, 'PRL futura', 'vigente', $today, $later]);
$insertPrl->execute([4, 2, 'Sin fecha', 'pendiente', null, null]);
$pdo->exec("INSERT INTO go_epis (id, trabajador_id, epi, fecha_entrega, notas) VALUES (1, 2, 'Arnés', '{$today}', 'Talla M')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $assert, $pdo): string {
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/prl.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        $assert(false, (string)$exception);
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$full = $render();
$filteredState = $render(['est' => 'caducada']);
$filteredWorker = $render(['trab' => '2']);
$assert(str_contains($full, 'PRL 20h vigente') && str_contains($full, 'Alturas caducada')
    && str_contains($full, 'PRL futura') && str_contains($full, 'Sin fecha')
    && str_contains($full, 'Arnés'), 'La lista mantiene los estados de formación y los EPIs.');
$assert(substr_count($full, 'data-ds-component="kpi-card"') === 4
    && str_contains($full, 'Formaciones vigentes') && str_contains($full, 'Caducan ≤30 días')
    && str_contains($full, 'Caducadas') && str_contains($full, 'EPIs entregados'), 'Los cuatro KPI usan la composición Core.');
$assert(str_contains($full, 'data-core-kpi-card-id="prl_vigentes" data-ds-component="kpi-card" data-ds-accent="success"')
    && str_contains($full, 'data-core-kpi-card-id="prl_caducan_pronto" data-ds-component="kpi-card" data-ds-accent="warning"')
    && str_contains($full, 'data-core-kpi-card-id="prl_caducadas" data-ds-component="kpi-card" data-ds-accent="danger"')
    && str_contains($full, 'data-core-kpi-card-id="prl_epis_entregados" data-ds-component="kpi-card" data-ds-accent="neutral"'), 'Los KPI transmiten el tono de dominio adecuado en cada caso.');
$assert(str_contains($full, 'aria-label="Editar formación PRL"')
    && str_contains($full, 'aria-label="Eliminar formación PRL"')
    && str_contains($full, 'aria-label="Eliminar entrega de EPI"'), 'Las acciones de fila tienen nombres accesibles.');
$assert(str_contains($filteredState, 'Alturas caducada') && !str_contains($filteredState, 'PRL 20h vigente')
    && substr_count($filteredWorker, 'goPrlEdit(') === 2
    && str_contains($filteredWorker, 'Bruno EPI'), 'Los filtros por estado y trabajador conservan su semántica.');
$assert(str_contains($full, 'hx-get="router.php?view=obras_prl" hx-target="#main-content" hx-swap="innerHTML"')
    && str_contains($full, 'name="trab"') && str_contains($full, 'name="est"'), 'Filtros y destino HTMX permanecen intactos.');
$assert(str_contains($full, 'href="#"')
    && str_contains($full, 'hx-get="router.php?view=obras_prl&amp;est=vigente" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="1"')
    && str_contains($full, 'hx-get="router.php?view=obras_prl&amp;est=caducada"'), 'Los KPI enlazados preservan filtro, destino y push URL.');
$assert(substr_count($full, 'data-core-pines-modal-root="1"') === 2
    && substr_count($full, 'data-core-pines-modal-dialog="1"') === 2
    && substr_count($full, 'data-core-pines-modal-close="1"') === 4
    && str_contains($full, 'aria-labelledby="go-prl-modal-title"')
    && str_contains($full, 'aria-labelledby="go-epi-modal-title"'), 'Los dos diálogos declaran roots, roles, cierres y labels CorePines.');
$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $full . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La vista renderizada se analiza como HTML.');
$xpath = new DOMXPath($dom);
foreach (['go-prl-modal', 'go-epi-modal'] as $modalId) {
    $assert($xpath->query("//*[@id='{$modalId}']/*[@data-core-pines-modal-backdrop='1']")->length === 1
        && $xpath->query("//*[@id='{$modalId}']/*[@class='core-pines-modal__viewport']/section[@role='dialog']")->length === 1
        && $xpath->query("//*[@id='{$modalId}']//form")->length === 1, "{$modalId} conserva la estructura canónica sin formularios anidados.");
}
$assert(str_contains($full, 'name="fecha" type="date" value="' . $today . '"')
    && str_contains($full, 'name="fecha_entrega" type="date" value="' . $today . '"')
    && str_contains($full, 'name="fecha_caducidad"') && str_contains($full, 'name="epi"')
    && str_contains($full, 'name="notas"'), 'Los campos y valores iniciales del payload se mantienen.');
$assert(str_contains($full, "goPost(URL + '&action=prl_save', new FormData(f)")
    && str_contains($full, "goPost(URL + '&action=epi_save', new FormData(f)")
    && str_contains($full, "goPost(URL + '&action=prl_delete', { id: id }")
    && str_contains($full, "goPost(URL + '&action=epi_delete', { id: id }")
    && str_contains($full, 'goConfirm('), 'Se preservan las cuatro acciones y confirmación de borrado.');
$source = (string) file_get_contents($module . '/views/prl.php');
$assert(substr_count($source, 'window.CorePines.openModal(') === 3
    && substr_count($source, 'window.CorePines.closeModal(') === 2
    && !str_contains($source, "document.getElementById('go-prl-modal').classList.remove('hidden')")
    && !str_contains($source, "document.getElementById('go-epi-modal').classList.remove('hidden')"), 'La transición de ambos diálogos delega su lifecycle a CorePines.');
$assert(str_contains($source, "ui_button_classes('secondary', 'sm', true)")
    && !str_contains($source, "ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> inline-flex"), 'Las acciones de fila usan CoreButton, nunca la primitive de campos.');

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_prl'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva sus permisos.');
foreach (['prl_save' => ['obras_prl.editar', ['POST']], 'epi_save' => ['obras_prl.editar', ['POST']], 'prl_delete' => ['obras_prl.eliminar', ['POST']], 'epi_delete' => ['obras_prl.editar', ['POST']], 'prl_export' => ['obras_prl.exportar', ['GET', 'POST']]] as $actionId => [$permission, $methods]) {
    $matches = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
        ($action['id'] ?? '') === $actionId && ($action['view'] ?? '') === 'obras_prl'
    ));
    $assert(count($matches) === 1 && ($matches[0]['permission'] ?? null) === $permission
        && ($matches[0]['methods'] ?? null) === $methods, "{$actionId} conserva permiso y método.");
}

fwrite(STDOUT, "UIX PRL: OK\n");
