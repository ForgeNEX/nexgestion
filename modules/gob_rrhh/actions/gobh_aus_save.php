<?php
/** NEX Obras · gob_rrhh · Alta/edición de ausencia (gob_ausencias). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_ausencias.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$id    = (int)($_POST['id'] ?? 0);
$trab  = (int)($_POST['trabajador_id'] ?? 0);
$tipo  = (string)($_POST['tipo'] ?? 'vacaciones');
$ini   = trim((string)($_POST['fecha_inicio'] ?? ''));
$fin   = trim((string)($_POST['fecha_fin'] ?? ''));
$turno = trim((string)($_POST['turno'] ?? '')) ?: null;
$notas = trim((string)($_POST['notas'] ?? '')) ?: null;
$obra  = (int)($_POST['obra_id'] ?? 0) ?: null;

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($ini === '') $errors['fecha_inicio'] = 'Indica la fecha de inicio.';
if ($fin === '') $errors['fecha_fin'] = 'Indica la fecha de fin.';
if ($ini !== '' && $fin !== '' && strtotime($fin) < strtotime($ini)) $errors['fecha_fin'] = 'La fecha fin no puede ser anterior al inicio.';
if (!isset(gobh_tipos_ausencia()[$tipo])) $tipo = 'vacaciones';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE gob_ausencias SET trabajador_id=?, tipo=?, fecha_inicio=?, fecha_fin=?, turno=?, notas=?, obra_id=? WHERE id=?")
            ->execute([$trab, $tipo, $ini, $fin, $turno, $notas, $obra, $id]);
        gob_audit('rrhh', 'gob_ausencias', $id, 'editar');
    } else {
        // Alta: siempre entra como pendiente de aprobación (flujo pendiente→aprobada/rechazada).
        $pdo->prepare("INSERT INTO gob_ausencias (trabajador_id, tipo, fecha_inicio, fecha_fin, turno, notas, obra_id, estado) VALUES (?,?,?,?,?,?,?,'pendiente')")
            ->execute([$trab, $tipo, $ini, $fin, $turno, $notas, $obra]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('rrhh', 'gob_ausencias', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Ausencia guardada.', 'type' => 'success', 'id' => $id];
