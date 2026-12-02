<?php
/** Persistencia compartida, invocada tras guards de alta o edición. */
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id    = (int)($_POST['id'] ?? 0);
$trab  = (int)($_POST['trabajador_id'] ?? 0);
$tipo  = (string)($_POST['tipo'] ?? 'vacaciones');
$ini   = trim((string)($_POST['fecha_inicio'] ?? ''));
$fin   = trim((string)($_POST['fecha_fin'] ?? ''));
$turno = trim((string)($_POST['turno'] ?? '')) ?: null;
$notas = trim((string)($_POST['notas'] ?? '')) ?: null;

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($ini === '') $errors['fecha_inicio'] = 'Indica la fecha de inicio.';
if ($fin === '') $errors['fecha_fin'] = 'Indica la fecha de fin.';
if ($ini !== '' && $fin !== '' && strtotime($fin) < strtotime($ini)) $errors['fecha_fin'] = 'La fecha fin no puede ser anterior al inicio.';
if (!isset(hue_tipos_ausencia()[$tipo])) $tipo = 'vacaciones';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE hue_ausencias SET trabajador_id=?, tipo=?, fecha_inicio=?, fecha_fin=?, turno=?, notas=? WHERE id=?")
            ->execute([$trab, $tipo, $ini, $fin, $turno, $notas, $id]);
        hue_audit('rrhh', 'hue_ausencias', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO hue_ausencias (trabajador_id, tipo, fecha_inicio, fecha_fin, turno, notas) VALUES (?,?,?,?,?,?)")
            ->execute([$trab, $tipo, $ini, $fin, $turno, $notas]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('rrhh', 'hue_ausencias', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Ausencia guardada.', 'type' => 'success', 'id' => $id];
