<?php
/** Gasto de técnico/vehículo: dietas, peajes, parking, reparaciones… */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';

try {
    $tecId = (int) ($_POST['tecnico_id'] ?? 0);
    $vehId = (int) ($_POST['vehiculo_id'] ?? 0);
    if ($tecId > 0 && !tec_tecnico($pdo, $tecId)) {
        return ['ok' => false, 'error' => 'El técnico no existe.'];
    }
    if ($vehId > 0 && !tec_veh_get($pdo, $vehId)) {
        return ['ok' => false, 'error' => 'El vehículo no existe.'];
    }
    if ($tecId <= 0 && $vehId <= 0) {
        return ['ok' => false, 'error' => 'Indica el técnico o el vehículo al que se imputa el gasto.'];
    }
    $concepto = (string) ($_POST['concepto'] ?? '');
    if (!array_key_exists($concepto, tec_gasto_conceptos())) {
        return ['ok' => false, 'error' => 'Elige el concepto del gasto.'];
    }
    $imp = tec_cents($_POST['importe'] ?? '');
    if ($imp <= 0) {
        return ['ok' => false, 'error' => 'Indica el importe.'];
    }
    $fecha = tec_date((string) ($_POST['fecha'] ?? '')) ?: tec_today();
    $pdo->prepare('INSERT INTO tec_gastos (tecnico_id, vehiculo_id, fecha, concepto, importe_cents, notas, created_by, created_at) VALUES (:t, :v, :f, :c, :i, :n, :by, :cr)')
        ->execute([':t' => $tecId ?: null, ':v' => $vehId ?: null, ':f' => $fecha, ':c' => $concepto, ':i' => $imp, ':n' => mb_substr(trim((string) ($_POST['notas'] ?? '')), 0, 255) ?: null, ':by' => tec_user_id() ?: null, ':cr' => tec_now()]);
    $id = (int) $pdo->lastInsertId();
    tec_log($pdo, 'gasto', $id, 'alta', $concepto . ' ' . tec_money($imp), $tecId ?: null);
    return ['ok' => true, 'id' => $id, 'message' => 'Gasto registrado (' . tec_gasto_conceptos()[$concepto] . ', ' . tec_money($imp) . ').'];
} catch (Throwable $e) {
    error_log('[huerta_erp] gasto_guardar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar el gasto.'];
}
