<?php
/**
 * Asigna una furgoneta a un técnico por rango (habitual o sustituta mientras la suya está en taller).
 * Rechaza si la furgoneta está bloqueada o ya asignada en el rango. Si la asignación está vigente
 * hoy, actualiza tec_tecnicos.vehiculo_id, tec_vehiculos.tecnico_id y tec_almacenes.tecnico_id.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';

try {
    $veh = tec_veh_get($pdo, (int) ($_POST['vehiculo_id'] ?? 0));
    $tec = tec_tecnico($pdo, (int) ($_POST['tecnico_id'] ?? 0));
    if (!$veh || !$tec) {
        return ['ok' => false, 'error' => 'Elige furgoneta y técnico.'];
    }
    if ((string) $veh['estado'] === 'baja') {
        return ['ok' => false, 'error' => 'La furgoneta ' . $veh['matricula'] . ' está de baja.'];
    }
    $ini = tec_veh_dt((string) ($_POST['start_at'] ?? ''));
    $fin = tec_veh_dt((string) ($_POST['end_at'] ?? ''), true);
    if ($ini === '' || $fin === '' || $fin <= $ini) {
        return ['ok' => false, 'error' => 'Indica un intervalo válido (el fin debe ser posterior al inicio).'];
    }
    $motivoNo = tec_veh_disponible($pdo, (int) $veh['id'], $ini, $fin);
    if ($motivoNo !== null) {
        return ['ok' => false, 'error' => $motivoNo];
    }
    $pdo->prepare("INSERT INTO tec_vehiculo_asignaciones (vehiculo_id, tecnico_id, start_at, end_at, km_salida, motivo, estado, created_by, created_at) VALUES (:v, :t, :i, :f, :km, :m, 'activa', :by, :c)")
        ->execute([':v' => (int) $veh['id'], ':t' => (int) $tec['id'], ':i' => $ini, ':f' => $fin,
            ':km' => ($k = tec_veh_km($_POST['km_salida'] ?? 0)) > 0 ? $k : (int) $veh['km_actual'],
            ':m' => mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 190) ?: null, ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
    $aid = (int) $pdo->lastInsertId();
    $ahora = tec_now();
    $vigente = $ini <= $ahora && $fin > $ahora;
    if ($vigente) {
        tec_veh_sincronizar_hoy($pdo, (int) $veh['id'], [(int) $tec['id']]);
    }
    tec_log($pdo, 'vehiculo_asignacion', $aid, 'crear', $veh['matricula'] . ' → ' . tec_tecnico_nombre($tec) . " $ini → $fin", (int) $tec['id']);
    return ['ok' => true, 'id' => $aid, 'message' => 'Furgoneta ' . $veh['matricula'] . ' asignada a ' . tec_tecnico_nombre($tec) . ($vigente ? ' (vigente hoy: ficha del técnico y almacén actualizados).' : '.')];
} catch (Throwable $e) {
    error_log('[huerta_erp] vehiculo_asignar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo asignar la furgoneta.'];
}
