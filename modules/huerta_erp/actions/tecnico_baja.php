<?php
/** Baja de un técnico (estado baja + fecha, libera su furgoneta) o reactivación (reactivar=1). POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_tecnicos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';

$id = (int) ($_POST['id'] ?? 0);
$t = tec_tecnico($pdo, $id);
if (!$t) {
    return ['ok' => false, 'error' => 'Selecciona un técnico válido.'];
}
$nombre = tec_tecnico_nombre($t);
if (!empty($_POST['reactivar'])) {
    $pdo->prepare('UPDATE tec_tecnicos SET estado = :e, fecha_baja = NULL, updated_at = :u WHERE id = :id')
        ->execute([':e' => 'activo', ':u' => tec_now(), ':id' => $id]);
    tec_log($pdo, 'tecnico', $id, 'reactivar', $nombre, $id);
    return ['ok' => true, 'message' => $nombre . ' vuelve a estar activo.'];
}
if ((string) $t['estado'] === 'baja') {
    return ['ok' => false, 'error' => $nombre . ' ya está de baja.'];
}
$fecha = tec_date((string) ($_POST['fecha_baja'] ?? '')) ?: tec_today();
if (!empty($t['fecha_alta']) && $fecha < (string) $t['fecha_alta']) {
    return ['ok' => false, 'error' => 'La fecha de baja no puede ser anterior a la de alta (' . tec_fecha_humana((string) $t['fecha_alta']) . ').'];
}
$motivo = mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 500);
$now = tec_now();
$pdo->beginTransaction();
try {
    $veh = tec_tec_vehiculo($pdo, $t);
    tec_tec_asignar_vehiculo($pdo, $id, null);
    // Cierra las asignaciones de furgoneta vigentes a partir de la fecha de baja.
    $fin = $fecha . ' 23:59:59';
    $pdo->prepare("UPDATE tec_vehiculo_asignaciones SET end_at = :f, estado = :fin WHERE tecnico_id = :t AND estado = :act AND end_at > :f2")
        ->execute([':f' => $fin, ':fin' => 'finalizada', ':t' => $id, ':act' => 'activa', ':f2' => $fin]);
    // Turnos planificados posteriores a la baja: fuera del cuadrante.
    $pdo->prepare('DELETE FROM tec_turnos WHERE tecnico_id = :t AND fecha > :f')->execute([':t' => $id, ':f' => $fecha]);
    $notas = trim((string) ($t['notas'] ?? ''));
    if ($motivo !== '') {
        $notas = trim($notas . "\n[Baja " . tec_fecha_humana($fecha) . '] ' . $motivo);
    }
    $pdo->prepare('UPDATE tec_tecnicos SET estado = :e, fecha_baja = :f, notas = :n, updated_at = :u WHERE id = :id')
        ->execute([':e' => 'baja', ':f' => $fecha, ':n' => $notas !== '' ? $notas : null, ':u' => $now, ':id' => $id]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('[huerta_erp] tecnico_baja: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo dar de baja al técnico.'];
}
$pend = 0;
if ($veh) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM tec_equipos e JOIN tec_almacenes a ON a.id = e.almacen_id WHERE a.vehiculo_id = :v AND e.estado = 'en_furgoneta'");
    $st->execute([':v' => (int) $veh['id']]);
    $pend = (int) $st->fetchColumn();
}
tec_log($pdo, 'tecnico', $id, 'baja', $nombre . ' · baja ' . tec_fecha_humana($fecha) . ($veh ? ' · libera ' . $veh['matricula'] : '') . ($motivo !== '' ? ' · ' . $motivo : ''), $id);
$msg = $nombre . ' dado de baja' . ($veh ? '; furgoneta ' . $veh['matricula'] . ' liberada' : '') . '.';
if ($pend > 0) {
    $msg .= ' Quedan ' . $pend . ' equipos en esa furgoneta: revísalos en Almacén.';
}
return ['ok' => true, 'message' => $msg];
