<?php
/**
 * PROYECTOS · actions/presupuesto_save.php — Actualiza el presupuesto del
 * proyecto (importe y/o horas). Requiere permiso 'gestionar' (validado en el
 * bootstrap del guard). Audita el cambio de ambos campos.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.gestionar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$pid     = (int)($_POST['proyecto_id'] ?? 0);
$importe = pj_dec($_POST['presupuesto_importe'] ?? '');
$horas   = pj_dec($_POST['presupuesto_horas'] ?? '');

$p = pj_fetch('pj_proyectos', $pid);
if (!$p) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}
$errors = [];
if ($importe !== null && $importe < 0) $errors['presu_importe'] = 'El importe no puede ser negativo.';
if ($horas !== null && $horas < 0) $errors['presu_horas'] = 'Las horas no pueden ser negativas.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    $pdo->prepare('UPDATE pj_proyectos SET presupuesto_importe = ?, presupuesto_horas = ?, updated_at = ? WHERE id = ?')
        ->execute([$importe, $horas, date('Y-m-d H:i:s'), $pid]);
    if ((string)($p['presupuesto_importe'] ?? '') !== (string)($importe ?? '')) {
        pj_audit($pid, 'pj_proyectos', $pid, 'editar', 'presupuesto_importe', $p['presupuesto_importe'] ?? null, $importe);
    }
    if ((string)($p['presupuesto_horas'] ?? '') !== (string)($horas ?? '')) {
        pj_audit($pid, 'pj_proyectos', $pid, 'editar', 'presupuesto_horas', $p['presupuesto_horas'] ?? null, $horas);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar el presupuesto: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Presupuesto actualizado: ' . pj_money($importe) . ' · ' . pj_horas_fmt($horas) . '.'];
