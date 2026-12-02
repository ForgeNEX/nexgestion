<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/helpers.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "recursos_humanos_empleado_detalle_ui_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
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
    if ($statement !== '') {
        $pdo->exec($statement);
    }
}

$departmentId = (int) $pdo->query("SELECT id FROM rrhh_departamentos WHERE nombre = 'Administración'")->fetchColumn();
$pdo->prepare("INSERT INTO rrhh_empleados (id, nombre, dni, email, telefono, departamento_id, puesto, fecha_alta, dias_vacaciones_anuales, etiquetas)
    VALUES (1, 'Empleado UIX', 'UIX-001', 'uix@example.test', '600000000', ?, 'Analista', '2024-01-10', 23, 'remoto')")
    ->execute([$departmentId]);
$pdo->prepare("INSERT INTO rrhh_documentos (empleado_id, tipo, nombre, file_path, fecha_caducidad)
    VALUES (1, 'contrato', 'Contrato UIX', 'contrato-uix.pdf', '2030-01-01')")->execute();
$year = (int) date('Y');
$pdo->prepare("INSERT INTO rrhh_ausencias (empleado_id, tipo, fecha_inicio, fecha_fin, dias_solicitados, motivo, estado)
    VALUES (1, 'vacaciones', ?, ?, 2, 'Fixture UIX', 'pendiente')")
    ->execute([sprintf('%04d-03-02', $year), sprintf('%04d-03-03', $year)]);
$pdo->prepare("INSERT INTO rrhh_evaluaciones (empleado_id, fecha, periodo, puntuacion, comentarios)
    VALUES (1, ?, 'S1 UIX', 8, 'Evaluación fixture')")
    ->execute([sprintf('%04d-06-01', $year)]);
$pdo->exec("INSERT INTO rrhh_notas (empleado_id, autor, nota) VALUES (1, 'Usuario UIX', 'Nota fixture')");
$pdo->exec("INSERT INTO rrhh_audit_log (empleado_id, campo, valor_anterior, valor_nuevo, usuario) VALUES (1, 'puesto', 'Asistente', 'Analista', 'Usuario UIX')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$tabs = ['datos', 'documentos', 'ausencias', 'fichajes', 'evaluaciones', 'notas', 'historial'];
foreach ($tabs as $tab) {
    $_GET = ['id' => 1, 'tab' => $tab];
    $_POST = [];
    $module_action_result = null;
    ob_start();
    try {
        include $root . '/modules/recursos_humanos/views/empleado_detalle.php';
        $html = (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw new RuntimeException("Falló el render de la pestaña {$tab}: {$error->getMessage()}", 0, $error);
    }
    $assert(str_contains($html, 'Empleado UIX'), "{$tab} renderiza el empleado");
    $assert(substr_count($html, 'aria-current="page"') === 1, "{$tab} anuncia una sola pestaña actual");
    $assert(!str_contains(strtolower($html), 'fatal error'), "{$tab} no produce error PHP");

    if ($tab === 'datos') {
        $assert(str_contains($html, 'ui-field'), 'los campos usan el skin oficial del core');
        $assert(str_contains($html, 'data-ds-component="badge"'), 'el estado usa el contrato de badge');
        $assert(str_contains($html, 'data-ds-component="progress"'), 'el saldo usa el contrato de progreso');
        $assert(str_contains($html, 'action=empleado_foto'), 'se conserva la acción de foto');
        $assert(str_contains($html, 'name="foto"'), 'se conserva el nombre del archivo de foto');
    }
    if ($tab === 'documentos') {
        $assert(str_contains($html, 'action=documento_upload'), 'se conserva la acción de carga documental');
        $assert(str_contains($html, 'name="documento"'), 'se conserva el campo documento');
        $assert(str_contains($html, 'data-core-filepond-store-as-file="true"'), 'FilePond conserva multipart FormData');
        $assert(str_contains($html, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'), 'FilePond conserva DOCX');
    }
    if ($tab === 'ausencias') {
        $assert(str_contains($html, 'action=ausencia_save'), 'se conserva la acción de alta de ausencia');
        $assert(str_contains($html, 'name="empleado_id"'), 'se conserva el vínculo con el empleado');
        $assert(str_contains($html, 'accept=".pdf,.jpg,.jpeg,.png"'), 'el input limita los formatos a los admitidos por la acción');
        preg_match('/<input type="file" name="justificante"[^>]*>/s', $html, $justificante);
        $assert(isset($justificante[0]) && !str_contains($justificante[0], 'webp'), 'FilePond no ofrece WEBP que la acción rechaza');
        $assert(str_contains($html, 'data-core-select'), 'el catálogo usa el mount CoreSelect');
    }
    if ($tab === 'evaluaciones') {
        $assert(str_contains($html, 'S1 UIX'), 'se representa el periodo de la evaluación de fixture');
        $assert(str_contains($html, 'data-ds-accent-role="indicator"'), 'la puntuación comunica progreso semántico');
    }
    if ($tab === 'notas') {
        $assert(str_contains($html, 'Nota fixture'), 'se representa la nota de fixture');
        $assert(str_contains($html, 'action=nota_save'), 'se conserva la acción de notas');
        $assert(str_contains($html, 'name="nota"'), 'se conserva el campo de nota');
    }
    if ($tab === 'historial') {
        $assert(str_contains($html, 'Historial de cambios'), 'se representa el historial');
        $assert(str_contains($html, 'Analista'), 'se conserva el valor auditado');
    }
}

fwrite(STDOUT, "recursos_humanos_empleado_detalle_ui_contract_test: OK\n");
