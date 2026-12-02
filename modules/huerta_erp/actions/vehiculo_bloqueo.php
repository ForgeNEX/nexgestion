<?php
/** Bloqueo de una furgoneta (taller/ITV/revisión/avería…) con control de solapes entre bloqueos. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';

try {
    $veh = tec_veh_get($pdo, (int) ($_POST['vehiculo_id'] ?? 0));
    if (!$veh) {
        return ['ok' => false, 'error' => 'Elige la furgoneta a bloquear.'];
    }
    $ini = tec_veh_dt((string) ($_POST['start_at'] ?? ''));
    $fin = tec_veh_dt((string) ($_POST['end_at'] ?? ''), true);
    if ($ini === '' || $fin === '' || $fin <= $ini) {
        return ['ok' => false, 'error' => 'Indica un intervalo válido (el fin debe ser posterior al inicio).'];
    }
    $motivo = (string) ($_POST['motivo'] ?? 'taller');
    if (!array_key_exists($motivo, tec_bloqueo_motivos())) {
        return ['ok' => false, 'error' => 'Motivo de bloqueo no válido.'];
    }
    $solape = tec_veh_bloqueo_solapado($pdo, (int) $veh['id'], $ini, $fin);
    if ($solape) {
        return ['ok' => false, 'error' => 'Ya hay un bloqueo (' . (tec_bloqueo_motivos()[(string) $solape['motivo']] ?? $solape['motivo']) . ') de ' . $veh['matricula'] . ' que se solapa: del ' . tec_fecha_humana((string) $solape['start_at']) . ' al ' . tec_fecha_humana((string) $solape['end_at']) . '. Anúlalo o ajusta las fechas.'];
    }
    $pdo->prepare("INSERT INTO tec_vehiculo_bloqueos (vehiculo_id, start_at, end_at, motivo, descripcion, estado, created_by, created_at) VALUES (:v, :i, :f, :m, :d, 'activo', :by, :c)")
        ->execute([':v' => (int) $veh['id'], ':i' => $ini, ':f' => $fin, ':m' => $motivo, ':d' => mb_substr(trim((string) ($_POST['descripcion'] ?? '')), 0, 190) ?: null, ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
    $bid = (int) $pdo->lastInsertId();
    tec_log($pdo, 'vehiculo_bloqueo', $bid, 'crear', $veh['matricula'] . ' ' . $motivo . ' ' . $ini . ' → ' . $fin);
    $msg = 'Furgoneta ' . $veh['matricula'] . ' bloqueada (' . tec_bloqueo_motivos()[$motivo] . ').';
    $asig = tec_veh_asignacion_solapada($pdo, (int) $veh['id'], $ini, $fin);
    if ($asig) {
        $msg .= ' Ojo: la usa ' . trim((string) $asig['nombre'] . ' ' . (string) $asig['apellidos']) . ' en esas fechas; asígnale una sustituta en «Asignaciones».';
    }
    return ['ok' => true, 'message' => $msg, 'id' => $bid];
} catch (Throwable $e) {
    error_log('[huerta_erp] vehiculo_bloqueo: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el bloqueo.'];
}
