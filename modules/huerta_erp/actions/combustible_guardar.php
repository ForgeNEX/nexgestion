<?php
/** Repostaje: litros, importe, km, estación, tarjeta y foto del ticket (área de subidas 'tickets'). */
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
        return ['ok' => false, 'error' => 'Elige el vehículo.'];
    }
    $fecha = tec_date((string) ($_POST['fecha'] ?? '')) ?: tec_today();
    $litros = round(tec_num($_POST['litros'] ?? ''), 2);
    $imp = tec_cents($_POST['importe'] ?? '');
    if ($imp <= 0) {
        return ['ok' => false, 'error' => 'Indica el importe del repostaje.'];
    }
    if ($litros < 0 || $litros > 400) {
        return ['ok' => false, 'error' => 'Litros fuera de rango.'];
    }
    $km = tec_veh_km($_POST['km'] ?? 0);
    $tecId = (int) ($_POST['tecnico_id'] ?? 0) ?: ((int) $veh['tecnico_id'] ?: null);
    $ticket = null;
    if (!empty($_FILES['ticket']) && (int) ($_FILES['ticket']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $sub = tec_guardar_subida($_FILES['ticket'], 'tickets', ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'application/pdf'], 8388608);
        $ticket = $sub['ruta'];
    }
    $pdo->prepare('INSERT INTO tec_combustible (vehiculo_id, tecnico_id, fecha, litros, importe_cents, km, estacion, tarjeta, ticket_path, notas, created_by, created_at) VALUES (:v, :t, :f, :l, :i, :km, :e, :ta, :tk, :n, :by, :c)')
        ->execute([':v' => (int) $veh['id'], ':t' => $tecId, ':f' => $fecha, ':l' => $litros, ':i' => $imp, ':km' => $km > 0 ? $km : null,
            ':e' => mb_substr(trim((string) ($_POST['estacion'] ?? '')), 0, 120) ?: null, ':ta' => mb_substr(trim((string) ($_POST['tarjeta'] ?? '')), 0, 40) ?: null,
            ':tk' => $ticket, ':n' => mb_substr(trim((string) ($_POST['notas'] ?? '')), 0, 255) ?: null, ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
    $id = (int) $pdo->lastInsertId();
    if ($km > 0) {
        $pdo->prepare('UPDATE tec_vehiculos SET km_actual = :k, updated_at = :u WHERE id = :id AND km_actual < :k2')->execute([':k' => $km, ':u' => tec_now(), ':id' => (int) $veh['id'], ':k2' => $km]);
    }
    tec_log($pdo, 'combustible', $id, 'alta', $veh['matricula'] . ' ' . $litros . ' l ' . tec_money($imp), $tecId);
    return ['ok' => true, 'id' => $id, 'message' => 'Repostaje de ' . $veh['matricula'] . ' registrado (' . tec_fmt_num($litros) . ' l, ' . tec_money($imp) . ').' . ($ticket ? ' Ticket adjunto.' : '')];
} catch (RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    error_log('[huerta_erp] combustible_guardar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar el repostaje.'];
}
