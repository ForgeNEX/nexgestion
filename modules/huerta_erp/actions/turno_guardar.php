<?php
/**
 * Guarda turnos del cuadrante. POST.
 *  - modo=celda: tecnico_id, fecha, tipo, hora_inicio, hora_fin, notas
 *  - modo=bloque: tecnico_ids[], desde, hasta, tipo, hora_inicio, hora_fin, dias[] (1..7, ISO), sobrescribir
 */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_horarios.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';

$tipo = trim((string) ($_POST['tipo'] ?? ''));
$tipos = tec_turno_tipos();
if (!isset($tipos[$tipo])) {
    return ['ok' => false, 'error' => 'Elige el tipo de turno.'];
}
$ini = tec_time((string) ($_POST['hora_inicio'] ?? ''));
$fin = tec_time((string) ($_POST['hora_fin'] ?? ''));
if ((trim((string) ($_POST['hora_inicio'] ?? '')) !== '' && $ini === '') || (trim((string) ($_POST['hora_fin'] ?? '')) !== '' && $fin === '')) {
    return ['ok' => false, 'error' => 'Hora no válida (usa HH:MM).'];
}
$notas = (string) ($_POST['notas'] ?? '');
$todos = tec_tecnicos($pdo, false);
$modo = (string) ($_POST['modo'] ?? 'celda');

if ($modo === 'bloque') {
    $ids = $_POST['tecnico_ids'] ?? [];
    $ids = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids)), static fn($i) => isset($todos[$i])));
    if ($ids === []) {
        return ['ok' => false, 'error' => 'Selecciona al menos un técnico.'];
    }
    $desde = tec_date((string) ($_POST['desde'] ?? ''));
    $hasta = tec_date((string) ($_POST['hasta'] ?? ''));
    if ($desde === '' || $hasta === '' || $hasta < $desde) {
        return ['ok' => false, 'error' => 'Indica un rango de fechas válido.'];
    }
    $dias = tec_tec_dias($desde, $hasta, 400);
    if (count($dias) > 370) {
        return ['ok' => false, 'error' => 'El rango máximo es de un año.'];
    }
    $sem = $_POST['dias'] ?? [];
    $sem = array_values(array_filter(array_map('intval', is_array($sem) ? $sem : explode(',', (string) $sem)), static fn($n) => $n >= 1 && $n <= 7));
    $sobre = !empty($_POST['sobrescribir']);
    $cont = ['nuevo' => 0, 'actualizado' => 0, 'omitido' => 0];
    $pdo->beginTransaction();
    try {
        foreach ($ids as $tid) {
            foreach ($dias as $d) {
                if ($sem !== [] && !in_array((int) (new DateTimeImmutable($d, tec_tz()))->format('N'), $sem, true)) {
                    continue;
                }
                if (!empty($todos[$tid]['fecha_baja']) && $d > (string) $todos[$tid]['fecha_baja']) {
                    continue;
                }
                $cont[tec_turno_upsert($pdo, $tid, $d, $tipo, $ini, $fin, !empty($todos[$tid]['zona_id']) ? (int) $todos[$tid]['zona_id'] : null, $notas, $sobre)]++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo guardar el bloque de turnos.'];
    }
    tec_log($pdo, 'turno', null, 'bloque', $tipos[$tipo]['label'] . ' · ' . tec_fecha_humana($desde) . '–' . tec_fecha_humana($hasta) . ' · ' . count($ids) . ' técnicos · ' . $cont['nuevo'] . ' nuevos, ' . $cont['actualizado'] . ' actualizados');
    $total = $cont['nuevo'] + $cont['actualizado'];
    if ($total === 0) {
        return ['ok' => false, 'error' => $cont['omitido'] > 0 ? 'Todos los días ya tenían turno (marca «Sobrescribir» para cambiarlos).' : 'Ningún día del rango coincide con los días de la semana marcados.'];
    }
    return ['ok' => true, 'message' => $total . ' turnos guardados' . ($cont['omitido'] ? ' (' . $cont['omitido'] . ' ya existentes sin tocar)' : '') . '.'];
}

$tid = (int) ($_POST['tecnico_id'] ?? 0);
$fecha = tec_date((string) ($_POST['fecha'] ?? ''));
if (!isset($todos[$tid]) || $fecha === '') {
    return ['ok' => false, 'error' => 'Técnico y fecha son obligatorios.'];
}
try {
    $r = tec_turno_upsert($pdo, $tid, $fecha, $tipo, $ini, $fin, !empty($todos[$tid]['zona_id']) ? (int) $todos[$tid]['zona_id'] : null, $notas, true);
} catch (InvalidArgumentException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}
tec_log($pdo, 'turno', null, $r === 'nuevo' ? 'alta' : 'editar', tec_fecha_humana($fecha) . ' · ' . $tipos[$tipo]['label'] . ($ini !== '' ? ' ' . $ini . '–' . $fin : ''), $tid);
return ['ok' => true, 'message' => 'Turno del ' . tec_fecha_humana($fecha) . ' guardado.'];
