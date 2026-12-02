<?php

declare(strict_types=1);

/** Render contract for estimate templates, master selection and CorePines/Alpine dialogs. */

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
$pdo->exec("INSERT INTO go_plantillas (id, nombre, tipo_obra, gg_pct, bi_pct, indirectos_pct) VALUES
    (1, 'Plantilla vivienda', 'reforma_integral', 13, 6, 3),
    (2, 'Plantilla baño', 'bano', 12, 5, 2)");
$pdo->exec("INSERT INTO go_materiales (id, codigo, nombre, categoria, unidad) VALUES
    (1, 'MAT-PLT-1', 'Mortero UIX', 'general', 'kg')");
$pdo->exec("INSERT INTO go_plantilla_partidas
    (id, plantilla_id, capitulo, codigo, descripcion, unidad, cantidad_ref, categoria_mo, horas_mo, material_id, orden) VALUES
    (1, 1, 'Preparación', 'PRE-01', 'Protección de vivienda', 'ud', 1, 'oficial_1a', 1.5, NULL, 10),
    (2, 1, 'Acabados', 'ACA-01', 'Aplicación de mortero', 'kg', 12, 'oficial_2a', 0.25, 1, 20)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $pdo, $assert): string {
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = isset($query['partial']) ? '1' : '';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/plantillas.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        $assert(false, (string)$exception);
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$selectedFirst = $render(['id' => '1']);
$selectedSecond = $render(['id' => '2']);
$partial = $render(['id' => '1', 'partial' => 'table']);
$assert(str_contains($selectedFirst, 'Plantilla vivienda') && str_contains($selectedFirst, 'Protección de vivienda')
    && str_contains($selectedFirst, 'Aplicación de mortero'), 'La plantilla y sus partidas/capítulos seleccionados se renderizan.');
$assert(substr_count($selectedFirst, 'aria-current="page"') === 1
    && substr_count($selectedFirst, 'aria-current="false"') === 1
    && str_contains($selectedFirst, 'ui-selectable--row'), 'La lista expone una única fila seleccionada con semántica de enlace.');
$assert(str_contains($selectedSecond, 'aria-current="page"') && str_contains($selectedSecond, 'Plantilla baño')
    && str_contains($selectedSecond, 'Esta plantilla no tiene partidas todavía.'), 'La selección explícita y el estado vacío del detalle se conservan.');
$assert(str_contains($selectedFirst, 'MAT-PLT-1') && str_contains($selectedFirst, 'Oficial 1ª')
    && str_contains($selectedFirst, '13,0%') && str_contains($selectedFirst, '6,0%'), 'Código/material, categoría y márgenes se conservan.');
$assert(substr_count($selectedFirst, 'data-core-pines-modal-root="1"') === 2
    && substr_count($selectedFirst, 'data-core-pines-modal-dialog="1"') === 2
    && substr_count($selectedFirst, 'data-core-pines-modal-close="1"') >= 4, 'Los dos diálogos declaran roots, dialogs y cierres CorePines.');
$dom = new DOMDocument();
libxml_use_internal_errors(true);
$parsed = $dom->loadHTML('<!doctype html><html><body>' . $selectedFirst . '</body></html>');
libxml_clear_errors();
libxml_use_internal_errors(false);
$assert($parsed, 'La página renderizada se puede analizar como HTML.');
$xpath = new DOMXPath($dom);
foreach (['go-plt-modal', 'go-plt-partida-modal'] as $modalId) {
    $assert($xpath->query("//*[@id='{$modalId}']/*[@data-core-pines-modal-backdrop='1']")->length === 1
        && $xpath->query("//*[@id='{$modalId}']/*[@class='core-pines-modal__viewport']/section[@role='dialog']")->length === 1
        && $xpath->query("//*[@id='{$modalId}']//form")->length === 1, "{$modalId} mantiene markup CorePines válido, sin formularios anidados.");
}
$assert(str_contains($partial, 'id="go-plt-region"') && !str_contains($partial, 'data-core-pines-modal-root="1"'), 'El fragmento parcial conserva su región sin duplicar modales.');
$assert(str_contains($selectedFirst, 'hx-post="router.php?view=obras_plantillas&action=plt_save&id=1"')
    && str_contains($selectedFirst, 'hx-post="router.php?view=obras_plantillas&action=plt_partida_save&id=1"')
    && str_contains($selectedFirst, 'name="plantilla_id" value="1"'), 'Las rutas POST y el payload conservan plantilla seleccionada.');

$source = (string) file_get_contents($module . '/views/plantillas.php');
$assert(str_contains($source, 'ui_selected_attribute($activa, \'current\')')
    && str_contains($source, 'ui_selectable_classes(\'row\')'), 'El maestro usa la primitive Core UI para enlaces seleccionados.');
$assert(substr_count($source, 'window.CorePines.openModal(') === 2
    && str_contains($source, 'window.CorePines.openModal(\'go-plt-modal\', { initialFocus: \'[name="nombre"]\' })')
    && str_contains($source, 'window.CorePines.openModal(\'go-plt-partida-modal\', { initialFocus: \'[name="capitulo"]\' })'), 'Las transiciones Alpine abren los diálogos CorePines con foco inicial.');
$assert(str_contains($source, 'x-data="goPltTemplateUI()" @go-plt-edit.window="open($event.detail)"')
    && str_contains($source, 'x-data="goPltPartidaUI()" @go-plt-partida.window="open($event.detail)"')
    && !str_contains($source, 'pltOpen') && !str_contains($source, 'parOpen'), 'Cada modal retiene un único estado Alpine local al portal, sin booleano de visibilidad duplicado.');
$assert(str_contains($source, 'goConfirm(') && str_contains($source, "action=plt_duplicar")
    && str_contains($source, "action=plt_delete") && str_contains($source, "action=plt_partida_delete"), 'Duplicar y borrar mantienen CoreConfirm y sus acciones.');
$assert(str_contains($source, 'x-model="plt.nombre"') && str_contains($source, 'x-model="par.capitulo"')
    && str_contains($source, 'go_input_cls([], \'material_id\', \'select\')'), 'Los formularios siguen ligados a sus modelos/campos Core UI.');
$assert(!preg_match('/\b(?:bg|text|border|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|violet|rose|emerald|red|blue|sky|amber|teal|fuchsia)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source), 'La vista no fija clases de paleta físicas.');

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_plantillas'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar'], 'La vista conserva permisos.');
foreach (['plt_save' => 'obras_plantillas.editar', 'plt_delete' => 'obras_plantillas.eliminar', 'plt_duplicar' => 'obras_plantillas.editar', 'plt_partida_save' => 'obras_plantillas.editar', 'plt_partida_delete' => 'obras_plantillas.editar'] as $actionId => $permission) {
    $matches = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
        ($action['id'] ?? '') === $actionId && ($action['view'] ?? '') === 'obras_plantillas'
    ));
    $assert(count($matches) === 1 && ($matches[0]['permission'] ?? null) === $permission
        && ($matches[0]['methods'] ?? null) === ['POST'], "{$actionId} conserva permiso y método.");
}

fwrite(STDOUT, "UIX plantillas: OK\n");
