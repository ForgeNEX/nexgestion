<?php
/** Cierra una asignación: si ya empezó, termina ahora (con km de llegada); si es futura, se anula. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';

try {
    $st = $pdo->prepare("SELECT * FROM tec_vehiculo_asignaciones WHERE id = :id AND estado = 'activa'");
    $st->execute([':id' => (int) ($_POST['id'] ?? 0)]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) {
        return ['ok' => false, 'error' => 'La asignación no existe o ya está cerrada.'];
    }
    $ahora = tec_now();
    $km = tec_veh_km($_POST['km_llegada'] ?? 0);
    if ((string) $a['start_at'] > $ahora) {
        $pdo->prepare("UPDATE tec_vehiculo_asignaciones SET estado = 'anulada' WHERE id = :id")->execute([':id' => (int) $a['id']]);
        $msg = 'Asignación futura anulada.';
    } else {
        $fin = (string) $a['end_at'] < $ahora ? (string) $a['end_at'] : $ahora;
        $pdo->prepare("UPDATE tec_vehiculo_asignaciones SET estado = 'cerrada', end_at = :f, km_llegada = :km WHERE id = :id")
            ->execute([':f' => $fin, ':km' => $km > 0 ? $km : null, ':id' => (int) $a['id']]);
        if ($km > 0) {
            $pdo->prepare('UPDATE tec_vehiculos SET km_actual = :k, updated_at = :u WHERE id = :id AND km_actual < :k2')
                ->execute([':k' => $km, ':u' => $ahora, ':id' => (int) $a['vehiculo_id'], ':k2' => $km]);
        }
        $msg = 'Asignación cerrada.';
    }
    tec_veh_sincronizar_hoy($pdo, (int) $a['vehiculo_id'], [(int) $a['tecnico_id']]);
    tec_log($pdo, 'vehiculo_asignacion', (int) $a['id'], 'cerrar', '', (int) $a['tecnico_id']);
    return ['ok' => true, 'message' => $msg];
} catch (Throwable $e) {
    error_log('[huerta_erp] vehiculo_asignacion_cerrar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cerrar la asignación.'];
}
