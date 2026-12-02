<?php
/** Mi jornada · repostaje con foto del ticket. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_mi_jornada.ver'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_mi_jornada.php';

return tec_mj_try(static function () use ($pdo): array {
    $tec = tec_mj_tecnico($pdo);
    $veh = tec_mj_vehiculo($pdo, $tec);
    if (!$veh) {
        return ['ok' => false, 'error' => 'No tienes vehículo asignado hoy.'];
    }
    $litros = tec_num($_POST['litros'] ?? '');
    $importe = tec_cents($_POST['importe'] ?? '');
    if ($importe <= 0) {
        return ['ok' => false, 'error' => 'Escribe el importe del ticket.'];
    }
    if ($litros < 0 || $litros > 300 || $importe > 100000) {
        return ['ok' => false, 'error' => 'Revisa litros e importe.'];
    }
    $km = trim((string) ($_POST['km'] ?? '')) !== '' ? (int) preg_replace('/\D/', '', (string) $_POST['km']) : null;
    $ticket = null;
    if (!empty($_FILES['ticket']) && is_array($_FILES['ticket']) && (int) ($_FILES['ticket']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $f = tec_guardar_subida($_FILES['ticket'], 'tickets', ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'application/pdf'], 15728640);
        $ticket = $f['ruta'];
    }
    $now = tec_now();
    $pdo->prepare('INSERT INTO tec_combustible (vehiculo_id, tecnico_id, fecha, litros, importe_cents, km, estacion, tarjeta, ticket_path, notas, created_by, created_at)
        VALUES (:v, :t, :f, :l, :i, :k, :e, :ta, :tp, :n, :by, :c)')
        ->execute([':v' => (int) $veh['id'], ':t' => (int) $tec['id'], ':f' => tec_today(), ':l' => $litros > 0 ? $litros : null, ':i' => $importe, ':k' => $km,
            ':e' => mb_substr(trim((string) ($_POST['estacion'] ?? '')), 0, 120) ?: null, ':ta' => mb_substr(trim((string) ($_POST['tarjeta'] ?? '')), 0, 40) ?: null,
            ':tp' => $ticket, ':n' => mb_substr(trim((string) ($_POST['notas'] ?? '')), 0, 255) ?: null, ':by' => tec_user_id() ?: null, ':c' => $now]);
    if ($km !== null && $km > (int) $veh['km_actual']) {
        $pdo->prepare('UPDATE tec_vehiculos SET km_actual = :k, updated_at = :u WHERE id = :id')->execute([':k' => $km, ':u' => $now, ':id' => (int) $veh['id']]);
    }
    return ['ok' => true, 'message' => 'Repostaje de ' . tec_money($importe) . ' guardado' . ($ticket ? ' con ticket.' : '. Recuerda entregar el ticket.')];
});
