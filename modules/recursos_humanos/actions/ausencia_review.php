<?php
/**
 * RRHH · Aprobar o rechazar una ausencia.
 * POST: id, decision (aprobada|rechazada), review_notas opcional.
 * Sincroniza el espejo en time_clock_absences y notifica al empleado.
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_ausencias.gestionar'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$id       = (int)($_POST['id'] ?? 0);
$decision = (string)($_POST['decision'] ?? '');
$notas    = trim((string)($_POST['review_notas'] ?? ''));

if ($id <= 0 || !in_array($decision, ['aprobada', 'rechazada'], true)) {
    return ['ok' => false, 'msg' => 'Petición de revisión no válida.'];
}

$st = $pdo->prepare('SELECT * FROM rrhh_ausencias WHERE id = ?');
$st->execute([$id]);
$ausencia = $st->fetch(PDO::FETCH_ASSOC);
if (!$ausencia) {
    return ['ok' => false, 'msg' => 'La ausencia ya no existe.'];
}

$st = $pdo->prepare('SELECT * FROM rrhh_empleados WHERE id = ?');
$st->execute([(int)$ausencia['empleado_id']]);
$empleado = $st->fetch(PDO::FETCH_ASSOC);
if (!$empleado) {
    return ['ok' => false, 'msg' => 'El empleado de la ausencia ya no existe.'];
}

$usuario   = rrhh_current_user($pdo);
$revisadoEn = date('Y-m-d H:i:s');

$pdo->prepare('UPDATE rrhh_ausencias SET estado = ?, revisado_por = ?, revisado_en = ?, review_notas = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
    ->execute([$decision, (string)$usuario['name'], $revisadoEn, $notas !== '' ? $notas : null, $id]);

// Espejo en el fichador: approved evita que esos días cuenten como falta de fichaje
$ausencia['estado']       = $decision;
$ausencia['revisado_por'] = (string)$usuario['name'];
$ausencia['revisado_en']  = $revisadoEn;
$ausencia['review_notas'] = $notas;
rrhh_sync_ausencia_fichador($pdo, $ausencia, $empleado, (string)$usuario['name']);

// Notificación al empleado (si tiene usuario vinculado)
$tipos  = rrhh_tipos_ausencia();
$rango  = (string)$ausencia['fecha_inicio'] . ' → ' . (string)$ausencia['fecha_fin'];
$userId = (int)($empleado['user_id'] ?? 0);
if ($userId > 0) {
    rrhh_notify(
        $userId,
        'Tu solicitud de ' . ($tipos[$ausencia['tipo']] ?? $ausencia['tipo']) . ' (' . $rango . ') ha sido ' . $decision . '.',
        $decision === 'aprobada' ? 'success' : 'warning',
        'router.php?view=rrhh_empleado_detalle&id=' . (int)$empleado['id'] . '&tab=ausencias',
        ['ausencia_id' => $id]
    );
}

return [
    'ok'  => true,
    'msg' => 'Ausencia de ' . (string)$empleado['nombre'] . ' (' . $rango . ') ' . $decision . '.',
];
