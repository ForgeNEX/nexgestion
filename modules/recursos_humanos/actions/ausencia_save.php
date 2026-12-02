<?php
/**
 * RRHH · Guardar ausencia (crear o editar).
 * POST: empleado_id*, tipo*, fecha_inicio*, fecha_fin*, motivo, id (edición),
 * file `justificante` opcional (pdf/jpg/png → storage/uploads/documentos).
 * El form puede llegar desde rrhh_ausencias o rrhh_empleado_detalle: solo se
 * usan los campos POST, nunca la vista.
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ausencias.crear'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$id         = (int)($_POST['id'] ?? 0);
$empleadoId = (int)($_POST['empleado_id'] ?? 0);
$tipo       = (string)($_POST['tipo'] ?? '');
$inicio     = trim((string)($_POST['fecha_inicio'] ?? ''));
$fin        = trim((string)($_POST['fecha_fin'] ?? ''));
$motivo     = trim((string)($_POST['motivo'] ?? ''));

$old = [
    'id' => $id ?: '', 'empleado_id' => $empleadoId, 'tipo' => $tipo,
    'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'motivo' => $motivo,
];
$errors = [];

$fechaOk = static function (string $f): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) return false;
    [$y, $m, $d] = array_map('intval', explode('-', $f));
    return checkdate($m, $d, $y);
};

// Empleado
$empleado = null;
if ($empleadoId <= 0) {
    $errors[] = 'Selecciona un empleado.';
} else {
    $st = $pdo->prepare('SELECT * FROM rrhh_empleados WHERE id = ?');
    $st->execute([$empleadoId]);
    $empleado = $st->fetch(PDO::FETCH_ASSOC);
    if (!$empleado) $errors[] = 'El empleado indicado no existe.';
}

// Tipo y fechas
if (!isset(rrhh_tipos_ausencia()[$tipo])) $errors[] = 'Tipo de ausencia no válido.';
if (!$fechaOk($inicio)) $errors[] = 'La fecha de inicio no es válida.';
if (!$fechaOk($fin))    $errors[] = 'La fecha de fin no es válida.';
if ($fechaOk($inicio) && $fechaOk($fin) && $fin < $inicio) {
    $errors[] = 'La fecha de fin no puede ser anterior a la fecha de inicio.';
}

// Edición: cargar fila existente
$existente = null;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM rrhh_ausencias WHERE id = ?');
    $st->execute([$id]);
    $existente = $st->fetch(PDO::FETCH_ASSOC);
    if (!$existente) $errors[] = 'La ausencia que intentas editar ya no existe.';
}

// Justificante opcional
$docPath = $existente['documento_path'] ?? null;
$subida = rrhh_upload_store('justificante', 'documentos', ['pdf', 'jpg', 'jpeg', 'png']);
if ($subida['ok']) {
    if (!empty($existente['documento_path'])) rrhh_upload_delete((string)$existente['documento_path']);
    $docPath = $subida['path'];
} elseif (($subida['error'] ?? '') !== 'no_file') {
    $errors[] = 'Justificante: ' . (string)$subida['error'];
}

if ($errors) {
    return ['ok' => false, 'msg' => 'Revisa el formulario: hay errores de validación.', 'errors' => $errors, 'old' => $old];
}

$dias   = rrhh_dias_laborables($pdo, $inicio, $fin);
$estado = $existente ? (string)$existente['estado'] : 'pendiente';

// Aviso (sin bloquear) si vacaciones excede el saldo restante
$aviso = '';
if ($tipo === 'vacaciones') {
    $bal = rrhh_balance_vacaciones($pdo, $empleado, (int)substr($inicio, 0, 4));
    $restantes = (float)$bal['restantes'];
    // En edición, descontar del "usado" los días previos de esta misma ausencia
    if ($existente && (string)$existente['tipo'] === 'vacaciones' && (string)$existente['estado'] === 'aprobada'
        && substr((string)$existente['fecha_inicio'], 0, 4) === substr($inicio, 0, 4)) {
        $restantes += (float)$existente['dias_solicitados'];
    }
    if ($dias > $restantes) {
        $aviso = ' Aviso: la solicitud (' . $dias . ' días) supera el saldo restante de vacaciones (' . $restantes . ' días).';
    }
}

$usuario = rrhh_current_user($pdo);

if ($existente) {
    $pdo->prepare('UPDATE rrhh_ausencias SET empleado_id = ?, tipo = ?, fecha_inicio = ?, fecha_fin = ?, dias_solicitados = ?, motivo = ?, documento_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$empleadoId, $tipo, $inicio, $fin, $dias, $motivo !== '' ? $motivo : null, $docPath, $id]);

    // Re-sincronizar el espejo del fichador si la ausencia ya estaba aprobada
    if ((string)$existente['estado'] === 'aprobada' && (int)($existente['fichador_absence_id'] ?? 0) > 0) {
        $ausRow = array_merge($existente, [
            'id' => $id, 'empleado_id' => $empleadoId, 'tipo' => $tipo,
            'fecha_inicio' => $inicio, 'fecha_fin' => $fin,
            'dias_solicitados' => $dias, 'motivo' => $motivo, 'estado' => $estado,
        ]);
        rrhh_sync_ausencia_fichador($pdo, $ausRow, $empleado, (string)$usuario['name']);
    }
    $msg = 'Ausencia actualizada: ' . $dias . ' día(s) laborable(s).' . $aviso;
} else {
    $pdo->prepare('INSERT INTO rrhh_ausencias (empleado_id, tipo, fecha_inicio, fecha_fin, dias_solicitados, motivo, estado, documento_path) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$empleadoId, $tipo, $inicio, $fin, $dias, $motivo !== '' ? $motivo : null, $estado, $docPath]);
    $msg = 'Solicitud registrada (' . $dias . ' día(s) laborable(s), estado pendiente).' . $aviso;
}

return ['ok' => true, 'msg' => $msg];
