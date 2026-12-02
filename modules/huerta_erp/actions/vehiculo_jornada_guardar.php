<?php
/**
 * Parte diario de furgoneta (km inicio/fin por técnico y día). Enlazado al fichador del core:
 * entrada_at/salida_at se rellenan desde time_clock_entries del técnico (solo lectura) si existen.
 * Actualiza tec_vehiculos.km_actual si el km final es mayor.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';

try {
    $tec = tec_tecnico($pdo, (int) ($_POST['tecnico_id'] ?? 0));
    if (!$tec) {
        return ['ok' => false, 'error' => 'Elige el técnico.'];
    }
    $vehId = (int) ($_POST['vehiculo_id'] ?? 0) ?: (int) $tec['vehiculo_id'];
    $veh = tec_veh_get($pdo, $vehId);
    if (!$veh) {
        return ['ok' => false, 'error' => 'Elige la furgoneta (el técnico no tiene ninguna asignada).'];
    }
    $fecha = tec_date((string) ($_POST['fecha'] ?? '')) ?: tec_today();
    if ($fecha > tec_today()) {
        return ['ok' => false, 'error' => 'No se pueden registrar partes de días futuros.'];
    }
    $kmIni = trim((string) ($_POST['km_inicio'] ?? '')) === '' ? null : tec_veh_km($_POST['km_inicio']);
    $kmFin = trim((string) ($_POST['km_fin'] ?? '')) === '' ? null : tec_veh_km($_POST['km_fin']);
    if ($kmIni === null && $kmFin === null) {
        return ['ok' => false, 'error' => 'Indica al menos los km de inicio.'];
    }
    if ($kmIni !== null && $kmFin !== null && $kmFin < $kmIni) {
        return ['ok' => false, 'error' => 'Los km finales no pueden ser menores que los iniciales.'];
    }
    if ($kmIni !== null && $kmFin !== null && $kmFin - $kmIni > 1500) {
        return ['ok' => false, 'error' => 'Más de 1.500 km en un día: revisa las cifras.'];
    }
    $entrada = null;
    $salida = null;
    if ((int) $tec['user_id'] > 0) {
        $f = tec_veh_fichajes($pdo, [(int) $tec['user_id']], $fecha, $fecha)[(int) $tec['user_id']][$fecha] ?? null;
        $entrada = $f['entrada'] ?? null;
        $salida = $f['salida'] ?? null;
    }
    $inc = mb_substr(trim((string) ($_POST['incidencias'] ?? '')), 0, 2000) ?: null;
    $origen = in_array((string) ($_POST['origen'] ?? ''), ['app', 'manual'], true) ? (string) $_POST['origen'] : 'manual';
    $sel = $pdo->prepare('SELECT id FROM tec_vehiculo_jornadas WHERE vehiculo_id = :v AND tecnico_id = :t AND fecha = :f');
    $sel->execute([':v' => (int) $veh['id'], ':t' => (int) $tec['id'], ':f' => $fecha]);
    $id = (int) $sel->fetchColumn();
    if ($id > 0) {
        $pdo->prepare('UPDATE tec_vehiculo_jornadas SET km_inicio = :ki, km_fin = :kf, entrada_at = COALESCE(:en, entrada_at), salida_at = COALESCE(:sa, salida_at), incidencias = :inc, updated_at = :u WHERE id = :id')
            ->execute([':ki' => $kmIni, ':kf' => $kmFin, ':en' => $entrada, ':sa' => $salida, ':inc' => $inc, ':u' => tec_now(), ':id' => $id]);
    } else {
        $pdo->prepare('INSERT INTO tec_vehiculo_jornadas (vehiculo_id, tecnico_id, fecha, km_inicio, km_fin, entrada_at, salida_at, origen, incidencias, created_by, created_at, updated_at) VALUES (:v, :t, :f, :ki, :kf, :en, :sa, :o, :inc, :by, :c, :u)')
            ->execute([':v' => (int) $veh['id'], ':t' => (int) $tec['id'], ':f' => $fecha, ':ki' => $kmIni, ':kf' => $kmFin, ':en' => $entrada, ':sa' => $salida, ':o' => $origen, ':inc' => $inc, ':by' => tec_user_id() ?: null, ':c' => tec_now(), ':u' => tec_now()]);
        $id = (int) $pdo->lastInsertId();
    }
    $kmMax = max((int) $kmIni, (int) $kmFin);
    if ($kmMax > 0) {
        $pdo->prepare('UPDATE tec_vehiculos SET km_actual = :k, updated_at = :u WHERE id = :id AND km_actual < :k2')
            ->execute([':k' => $kmMax, ':u' => tec_now(), ':id' => (int) $veh['id'], ':k2' => $kmMax]);
    }
    tec_log($pdo, 'vehiculo_jornada', $id, 'guardar', $veh['matricula'] . ' ' . $fecha, (int) $tec['id']);
    $fich = $entrada ? ' Fichaje: entrada ' . substr($entrada, 11, 5) . ($salida ? ', salida ' . substr($salida, 11, 5) : ', sin salida aún') . '.' : ((int) $tec['user_id'] > 0 ? ' Sin fichaje en el fichador ese día.' : ' El técnico no tiene usuario del CRM (no se puede cruzar con el fichador).');
    return ['ok' => true, 'id' => $id, 'message' => 'Parte de ' . $veh['matricula'] . ' del ' . tec_fecha_humana($fecha) . ' guardado.' . $fich];
} catch (Throwable $e) {
    error_log('[huerta_erp] vehiculo_jornada_guardar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el parte.'];
}
