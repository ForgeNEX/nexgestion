<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/helpers.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "recursos_humanos_evaluaciones_ui_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$GLOBALS['current_user'] = ['id' => 1, 'name' => 'Usuario UIX'];

$schema = (string) file_get_contents($root . '/modules/recursos_humanos/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$departmentId = (int) $pdo->query("SELECT id FROM rrhh_departamentos WHERE nombre = 'Administración'")->fetchColumn();
$pdo->prepare("INSERT INTO rrhh_empleados (id, nombre, dni, email, departamento_id, puesto, fecha_alta)
    VALUES (1, 'Empleado Evaluación UIX', 'EVAL-UIX-001', 'eval-uix@example.test', ?, 'Analista', '2024-01-10')")
    ->execute([$departmentId]);
$pdo->prepare("INSERT INTO rrhh_evaluaciones (id, empleado_id, evaluador_id, fecha, periodo, puntuacion, comentarios, plan_mejora)
    VALUES (1, 1, 1, ?, 'S1 UIX', 8, 'Comentario UIX', 'Plan UIX')")
    ->execute([date('Y') . '-06-01']);
$pdo->exec("INSERT INTO rrhh_evaluacion_objetivos (evaluacion_id, titulo, estado, orden) VALUES (1, 'Objetivo UIX', 'cumplido', 1)");
$pdo->prepare("INSERT INTO rrhh_evaluaciones (id, empleado_id, evaluador_id, fecha, periodo, puntuacion, comentarios, plan_mejora)
    VALUES (2, 1, 1, ?, 'S2 UIX', 4, 'Comentario parcial UIX', 'Plan parcial UIX')")
    ->execute([date('Y') . '-05-01']);
$pdo->exec("INSERT INTO rrhh_evaluacion_objetivos (evaluacion_id, titulo, estado, orden) VALUES (2, 'Objetivo parcial UIX', 'parcial', 1)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$_GET = ['view' => 'rrhh_evaluaciones', 'empleado_id' => '1', 'q' => 'UIX'];
$_POST = [];
$module_action_result = null;
ob_start();
try {
    include $root . '/modules/recursos_humanos/views/evaluaciones.php';
    $html = (string) ob_get_clean();
} catch (Throwable $error) {
    ob_end_clean();
    throw new RuntimeException("Falló el render de evaluaciones: {$error->getMessage()}", 0, $error);
}

$assert(str_contains($html, 'Empleado Evaluación UIX') && str_contains($html, 'S1 UIX'), 'la vista representa la evaluación fixture y conserva el filtro de empleado');
$assert(str_contains($html, 'name="objetivo_titulo[]"') && str_contains($html, 'name="objetivo_estado[]"'), 'se conservan los nombres de campos del contrato de objetivos');
$assert(str_contains($html, 'action=evaluacion_save') && str_contains($html, 'action=evaluacion_delete'), 'se conservan las acciones del formulario y borrado');
$assert(str_contains($html, 'hx-target="#main-content"') && str_contains($html, 'hx-swap="innerHTML"'), 'se conserva el contrato HTMX de guardado');
$assert(substr_count($html, 'data-core-select') >= 7, 'los selects de filtros, exportación y formulario declaran CoreSelect');
$assert(substr_count($html, 'x-init="$nextTick(() => window.CoreSelect && window.CoreSelect.mount($el))"') === 3, 'los selects creados por x-if/x-for montan CoreSelect tras inicializarse en Alpine');
$assert(str_contains($html, ui_field_classes('textarea', 'md')), 'los textareas usan la primitiva de campos Core');
$assert(str_contains($html, 'data-ds-accent="success" data-ds-accent-role="badge"') && str_contains($html, 'data-ds-accent="warning"'), 'puntuaciones y objetivos conservan su intención mediante acentos semánticos');
$assert(str_contains($html, 'data-ds-accent-role="indicator"'), 'la barra de puntuación delega su color semántico al tema');
$dangerClasses = json_encode(ui_button_classes('danger', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$assert(is_string($dangerClasses) && str_contains($html, $dangerClasses), 'la confirmación destructiva obtiene la variante danger de CoreButton');
$assert(str_contains($html, 'role="alertdialog"') && str_contains($html, 'data-nx-cancel') && str_contains($html, 'data-nx-ok'), 'la confirmación accesible mantiene cancelar/aceptar');
$assert(!str_contains($html, 'bg-red-600 hover:bg-red-500'), 'la confirmación ya no compone piel manual fuera de CoreButton');

fwrite(STDOUT, "recursos_humanos_evaluaciones_ui_contract_test: OK\n");
