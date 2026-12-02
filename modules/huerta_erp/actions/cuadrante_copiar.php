<?php
/**
 * Copia el cuadrante de la semana anterior a la semana que empieza en `semana` (cualquier
 * fecha de esa semana). Opcional: tecnico_ids[] y sobrescribir. POST.
 */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_horarios.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';

$f = tec_date((string) ($_POST['semana'] ?? ''));
if ($f === '') {
    return ['ok' => false, 'error' => 'Indica la semana de destino.'];
}
$lunes = tec_tec_lunes($f);
$l = new DateTimeImmutable($lunes, tec_tz());
$origIni = $l->modify('-7 days')->format('Y-m-d');
$origFin = $l->modify('-1 day')->format('Y-m-d');
$activos = tec_tecnicos($pdo, true);
$ids = $_POST['tecnico_ids'] ?? [];
$ids = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids)), static fn($i) => isset($activos[$i])));
if ($ids === []) {
    $ids = array_keys($activos);
}
$origen = tec_turnos_rango($pdo, $origIni, $origFin, $ids);
if ($origen === []) {
    return ['ok' => false, 'error' => 'La semana anterior (' . tec_fecha_humana($origIni) . '–' . tec_fecha_humana($origFin) . ') no tiene turnos que copiar.'];
}
$sobre = !empty($_POST['sobrescribir']);
$cont = ['nuevo' => 0, 'actualizado' => 0, 'omitido' => 0];
$pdo->beginTransaction();
try {
    foreach ($origen as $tid => $dias) {
        foreach ($dias as $d => $t) {
            $dest = (new DateTimeImmutable($d, tec_tz()))->modify('+7 days')->format('Y-m-d');
            $cont[tec_turno_upsert($pdo, (int) $tid, $dest, (string) $t['tipo'], (string) $t['hora_inicio'], (string) $t['hora_fin'],
                $t['zona_id'] !== null ? (int) $t['zona_id'] : null, (string) ($t['notas'] ?? ''), $sobre)]++;
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('[huerta_erp] cuadrante_copiar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo copiar el cuadrante.'];
}
tec_log($pdo, 'turno', null, 'copiar_semana', tec_fecha_humana($origIni) . ' → ' . tec_fecha_humana($lunes) . ' · ' . $cont['nuevo'] . ' nuevos, ' . $cont['actualizado'] . ' actualizados, ' . $cont['omitido'] . ' sin tocar');
$total = $cont['nuevo'] + $cont['actualizado'];
if ($total === 0) {
    return ['ok' => false, 'error' => 'La semana ya tenía todos los turnos (marca «Sobrescribir» para reemplazarlos).'];
}
return ['ok' => true, 'message' => 'Semana copiada: ' . $total . ' turnos' . ($cont['omitido'] ? ' (' . $cont['omitido'] . ' ya existentes sin tocar)' : '') . '.'];
