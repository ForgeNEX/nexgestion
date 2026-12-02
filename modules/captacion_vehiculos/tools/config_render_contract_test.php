<?php

declare(strict_types=1);

/** Isolated render acceptance for the Captación configuration UIX contracts. */

require_once dirname(__DIR__, 3) . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$GLOBALS['current_user'] = ['id' => 17, 'group_id' => 1, 'name' => 'Operador test'];
$_SESSION = [];
if (!function_exists('auth_get_current_user')) {
    function auth_get_current_user(?PDO $unused = null): ?array { return $GLOBALS['current_user'] ?? null; }
}

$schema = (string) file_get_contents(__DIR__ . '/../db/install.sqlite.sql');
$schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? $schema;
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') {
        $pdo->exec($statement);
    }
}

$pdo->exec("INSERT INTO cv_bloques (clave, nombre, icono, pestana, orden, oculto, es_sistema, created_at)
    VALUES ('test_hidden', 'Bloque oculto de prueba', 'eye-off', 'vehiculo', 999, 1, 0, '2026-09-23 10:00:00')");
$pdo->exec("INSERT INTO cv_perfiles (nombre, descripcion, payload, usuario, created_at)
    VALUES ('Perfil fixture', 'Prueba', '{}', 'Operador test', '2026-09-23 10:00:00')");
$pdo->exec("INSERT INTO cv_config_log (ambito, objeto, accion, detalle, usuario_id, usuario, created_at)
    VALUES ('campo', 'matricula', 'editar', 'Cambio de prueba', 17, 'Operador test', '2026-09-23 10:00:00')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$tabs = ['campos', 'opciones', 'checklist', 'ajustes', 'perfiles', 'duplicados'];
$renders = [];
foreach ($tabs as $tab) {
    $_GET = ['tab' => $tab];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $module_action_result = null;
    ob_start();
    include __DIR__ . '/../views/config.php';
    $renders[$tab] = (string) ob_get_clean();
    $assert($renders[$tab] !== '', "la pestaña {$tab} produce HTML");
    $assert(str_contains($renders[$tab], 'id="cv-cfg-root"'), "la pestaña {$tab} mantiene el mount raíz");
    $assert(!str_contains(strtolower($renders[$tab]), 'fatal error'), "la pestaña {$tab} no expone un error PHP");
}

$_GET = ['partial' => 'preview', 'bloque' => 'identificacion'];
ob_start();
include __DIR__ . '/../views/config.php';
$preview = (string) ob_get_clean();

$assert(str_contains($renders['campos'], 'data-action="router.php?view=capt_config&action=campo_save"'), 'conserva el contrato de guardado de campos');
$assert(str_contains($renders['campos'], 'name="matricula"') === false, 'no inventa un input de datos en el editor de configuración');
$assert(str_contains($renders['campos'], 'name="etiqueta"'), 'conserva el nombre de campo editable');
$assert(str_contains($renders['campos'], 'data-core-select'), 'los selectores del editor adoptan CoreSelect');
$assert(str_contains($renders['campos'], 'hx-target="#main-content"') && str_contains($renders['campos'], 'hx-push-url="false"'), 'conserva el contrato HTMX de navegación de bloques');
$assert(str_contains($renders['opciones'], 'name="color"') && str_contains($renders['opciones'], 'data-cv-color-pick="amber"'), 'conserva el catálogo de color editable');
$assert(str_contains($renders['opciones'], 'action=opcion_save'), 'conserva la acción de guardar opciones');
$assert(str_contains($renders['checklist'], 'name="obligatorio_inventario"') && str_contains($renders['checklist'], 'action=checklist_save'), 'conserva los campos y acción del checklist');
$assert(str_contains($renders['ajustes'], 'name="cv_archivo_dias"') && str_contains($renders['ajustes'], 'action=config_save'), 'conserva los ajustes y su acción');
$assert(str_contains($renders['perfiles'], 'name="archivo"') && str_contains($renders['perfiles'], 'name="json"') && str_contains($renders['perfiles'], 'action=perfil_save'), 'conserva las dos vías de importación del perfil');
$assert(str_contains($renders['duplicados'], 'hx-post="router.php?view=capt_config&action=dup_panel"') && str_contains($renders['duplicados'], 'hx-swap="outerHTML"'), 'conserva el mount HTMX del panel de duplicados');
$assert(str_contains($preview, 'id="cv-cfg-preview"') && str_contains($preview, 'data-url="router.php?view=capt_config&amp;partial=preview'), 'conserva el fragmento de vista previa recargable');
$assert(str_contains($renders['campos'], 'ui-btn') && str_contains($renders['perfiles'], 'ui-btn'), 'los botones HTML renderizados usan la primitiva oficial del core');
$assert(str_contains($renders['campos'], 'ds-semantic-status-warning-surface'), 'los estados usan badges de tono semántico');
$assert(str_contains((string) file_get_contents(__DIR__ . '/../views/config.php'), 'window.CoreSelect.mount(ov)'), 'el selector dinámico de destino se monta con CoreSelect');

fwrite(STDOUT, "captacion_config_render_contract_test: OK\n");
