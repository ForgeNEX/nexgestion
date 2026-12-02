<?php
/** Mi jornada · parte diario de la furgoneta (km inicio/fin). */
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
    $ki = trim((string) ($_POST['km_inicio'] ?? ''));
    $kf = trim((string) ($_POST['km_fin'] ?? ''));
    if ($ki === '' && $kf === '') {
        return ['ok' => false, 'error' => 'Escribe los km del cuentakilómetros.'];
    }
    $ki = $ki !== '' ? (int) preg_replace('/\D/', '', $ki) : null;
    $kf = $kf !== '' ? (int) preg_replace('/\D/', '', $kf) : null;
    $hoy = tec_today();
    $j = tec_mj_vehiculo_jornada($pdo, (int) $veh['id'], (int) $tec['id'], $hoy);
    $ki = $ki ?? ($j ? ($j['km_inicio'] !== null ? (int) $j['km_inicio'] : null) : null);
    $kf = $kf ?? ($j ? ($j['km_fin'] !== null ? (int) $j['km_fin'] : null) : null);
    if ($ki !== null && $kf !== null && $kf < $ki) {
        return ['ok' => false, 'error' => 'Los km de llegada no pueden ser menores que los de salida.'];
    }
    if ($ki !== null && $kf !== null && $kf - $ki > 2000) {
        return ['ok' => false, 'error' => 'Más de 2.000 km en un día: revisa las cifras.'];
    }
    $inc = trim((string) ($_POST['incidencias'] ?? ''));
    $now = tec_now();
    if ($j) {
        $pdo->prepare('UPDATE tec_vehiculo_jornadas SET km_inicio = :ki, km_fin = :kf, entrada_at = COALESCE(entrada_at, :e), salida_at = :s, incidencias = :i, updated_at = :u WHERE id = :id')
            ->execute([':ki' => $ki, ':kf' => $kf, ':e' => $now, ':s' => $kf !== null ? $now : null, ':i' => $inc !== '' ? mb_substr($inc, 0, 2000) : $j['incidencias'], ':u' => $now, ':id' => (int) $j['id']]);
    } else {
        $pdo->prepare('INSERT INTO tec_vehiculo_jornadas (vehiculo_id, tecnico_id, fecha, km_inicio, km_fin, entrada_at, salida_at, origen, incidencias, created_by, created_at, updated_at)
            VALUES (:v, :t, :f, :ki, :kf, :e, :s, :o, :i, :by, :c, :u)')
            ->execute([':v' => (int) $veh['id'], ':t' => (int) $tec['id'], ':f' => $hoy, ':ki' => $ki, ':kf' => $kf, ':e' => $now, ':s' => $kf !== null ? $now : null, ':o' => 'app',
                ':i' => $inc !== '' ? mb_substr($inc, 0, 2000) : null, ':by' => tec_user_id() ?: null, ':c' => $now, ':u' => $now]);
    }
    $max = max((int) $ki, (int) $kf);
    if ($max > (int) $veh['km_actual']) {
        $pdo->prepare('UPDATE tec_vehiculos SET km_actual = :k, updated_at = :u WHERE id = :id')->execute([':k' => $max, ':u' => $now, ':id' => (int) $veh['id']]);
    }
    return ['ok' => true, 'message' => $kf !== null && $ki !== null ? 'Parte cerrado: ' . number_format($kf - $ki, 0, ',', '.') . ' km hoy.' : 'Km de salida guardados.'];
});
