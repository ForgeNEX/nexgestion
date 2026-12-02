<?php
/**
 * Conector de SOLO LECTURA con el Fichador del core (src/Fichador).
 *
 * Contrato publicado por el core y consumido igual que en recursos_humanos:
 *   - core_module_active('fichador') si el helper existe;
 *   - time_clock_entries(user_id, clock_type in|out|break_*, clocked_at, …geo…)
 *   - time_clock_daily_summary(user_id, work_date, worked_minutes, extra_minutes, late_minutes)
 *   - time_clock_absences(user_id, absence_type, start_date, end_date, status, …)
 *   - vista staff `fichador_panel` (configurable en ajustes: fichador_vista)
 * El enlace técnico ↔ fichador es tec_tecnicos.user_id = time_clock_*.user_id.
 *
 * Las columnas de geolocalización del fichaje se DETECTAN en tiempo de ejecución
 * (lat/latitude/geo_lat… y lng/lon/longitude/geo_lng…) porque el core no las documenta
 * públicamente. tecnicos NUNCA escribe en tablas time_clock_*: fichar se hace en el fichador.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';

function tec_fichador_activo(PDO $pdo): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    // El fichador es nativo del core (src/Fichador): no se exige core_module_active('fichador');
    // basta con que sus tablas existan.
    try {
        $pdo->query('SELECT 1 FROM time_clock_entries LIMIT 1');
        return $ok = true;
    } catch (Throwable $e) {
        return $ok = false;
    }
}

/** Columnas de una tabla (portable SQLite/MySQL). */
function tec_columnas_tabla(PDO $pdo, string $tabla): array
{
    static $cache = [];
    if (isset($cache[$tabla])) {
        return $cache[$tabla];
    }
    $cols = [];
    try {
        if (tec_is_sqlite($pdo)) {
            foreach ($pdo->query('PRAGMA table_info(' . preg_replace('/[^a-z_]/', '', $tabla) . ')')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cols[] = strtolower((string) $r['name']);
            }
        } else {
            $st = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
            $st->execute([':t' => $tabla]);
            $cols = array_map('strtolower', $st->fetchAll(PDO::FETCH_COLUMN));
        }
    } catch (Throwable $e) {
    }
    return $cache[$tabla] = $cols;
}

/** ['lat'=>col|null, 'lng'=>col|null, 'acc'=>col|null, 'ts'=>col, 'tipo'=>col] de time_clock_entries. */
function tec_fichador_mapa_columnas(PDO $pdo): array
{
    $cols = tec_columnas_tabla($pdo, 'time_clock_entries');
    $pick = static function (array $cands) use ($cols): ?string {
        foreach ($cands as $c) {
            if (in_array($c, $cols, true)) {
                return $c;
            }
        }
        return null;
    };
    return [
        'lat' => $pick(['latitude', 'lat', 'geo_lat', 'gps_lat', 'location_lat']),
        'lng' => $pick(['longitude', 'lng', 'lon', 'geo_lng', 'geo_lon', 'gps_lng', 'location_lng']),
        'acc' => $pick(['accuracy', 'geo_accuracy', 'precision_m', 'gps_accuracy', 'location_accuracy']),
        'ts' => $pick(['clocked_at', 'created_at', 'ts']) ?? 'clocked_at',
        'tipo' => $pick(['clock_type', 'type', 'tipo']) ?? 'clock_type',
    ];
}

/** Traduce clock_type del fichador a estado legible. */
function tec_fichador_estado_desde_tipo(string $tipo): array
{
    $t = strtolower($tipo);
    if ($t === 'in' || $t === 'entrada' || $t === 'break_end' || $t === 'break_out') {
        return ['estado' => 'trabajando', 'label' => 'Trabajando', 'tone' => 'success'];
    }
    if (str_starts_with($t, 'break')) {
        return ['estado' => 'pausa', 'label' => 'En pausa', 'tone' => 'warning'];
    }
    if ($t === 'out' || $t === 'salida') {
        return ['estado' => 'fuera', 'label' => 'Jornada cerrada', 'tone' => 'neutral'];
    }
    return ['estado' => 'desconocido', 'label' => $tipo, 'tone' => 'neutral'];
}

/**
 * Estado de fichaje de HOY para un conjunto de user_id.
 * @param int[] $userIds
 * @return array<int, array{estado:string,label:string,tone:string,entrada:?string,ultimo:?string,ultimo_tipo:?string,lat:?float,lng:?float,precision:?int}>
 *         Los user_id sin fichajes hoy devuelven estado 'sin_fichar'.
 */
function tec_fichador_estado_hoy(PDO $pdo, array $userIds, ?string $fecha = null): array
{
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    $out = [];
    foreach ($userIds as $u) {
        $out[$u] = ['estado' => 'sin_fichar', 'label' => 'Sin fichar', 'tone' => 'neutral', 'entrada' => null, 'ultimo' => null, 'ultimo_tipo' => null, 'lat' => null, 'lng' => null, 'precision' => null];
    }
    if ($userIds === [] || !tec_fichador_activo($pdo)) {
        return $out;
    }
    $m = tec_fichador_mapa_columnas($pdo);
    $fecha = $fecha ?: tec_today();
    $sel = 'user_id, ' . $m['tipo'] . ' AS tipo, ' . $m['ts'] . ' AS ts'
        . ($m['lat'] ? ', ' . $m['lat'] . ' AS lat' : ', NULL AS lat')
        . ($m['lng'] ? ', ' . $m['lng'] . ' AS lng' : ', NULL AS lng')
        . ($m['acc'] ? ', ' . $m['acc'] . ' AS acc' : ', NULL AS acc');
    $ph = [];
    $p = [':d1' => $fecha . ' 00:00:00', ':d2' => $fecha . ' 23:59:59'];
    foreach ($userIds as $i => $u) {
        $ph[] = ':u' . $i;
        $p[':u' . $i] = $u;
    }
    try {
        $st = $pdo->prepare("SELECT $sel FROM time_clock_entries WHERE user_id IN (" . implode(',', $ph) . ") AND {$m['ts']} BETWEEN :d1 AND :d2 ORDER BY {$m['ts']} ASC");
        $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $u = (int) $r['user_id'];
            $e = tec_fichador_estado_desde_tipo((string) $r['tipo']);
            $o = &$out[$u];
            $o['estado'] = $e['estado'];
            $o['label'] = $e['label'];
            $o['tone'] = $e['tone'];
            if ($o['entrada'] === null && strtolower((string) $r['tipo']) === 'in') {
                $o['entrada'] = (string) $r['ts'];
            }
            $o['ultimo'] = (string) $r['ts'];
            $o['ultimo_tipo'] = (string) $r['tipo'];
            if ($r['lat'] !== null && $r['lng'] !== null && (float) $r['lat'] != 0.0) {
                $o['lat'] = (float) $r['lat'];
                $o['lng'] = (float) $r['lng'];
                $o['precision'] = $r['acc'] !== null ? (int) $r['acc'] : null;
            }
            unset($o);
        }
    } catch (Throwable $e) {
        error_log('[tecnicos] fichador estado: ' . $e->getMessage());
    }
    return $out;
}

/**
 * Minutos trabajados/extra/tarde por user_id y día en un rango (time_clock_daily_summary).
 * @return array<int, array<string, array{worked:int,extra:int,late:int}>> [user_id][Y-m-d]
 */
function tec_fichador_resumen(PDO $pdo, array $userIds, string $desde, string $hasta): array
{
    $out = [];
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    if ($userIds === [] || !tec_fichador_activo($pdo)) {
        return $out;
    }
    $ph = [];
    $p = [':d1' => $desde, ':d2' => $hasta];
    foreach ($userIds as $i => $u) {
        $ph[] = ':u' . $i;
        $p[':u' . $i] = $u;
    }
    try {
        $st = $pdo->prepare('SELECT user_id, work_date, worked_minutes, extra_minutes, late_minutes FROM time_clock_daily_summary WHERE user_id IN (' . implode(',', $ph) . ') AND work_date BETWEEN :d1 AND :d2');
        $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['user_id']][substr((string) $r['work_date'], 0, 10)] = [
                'worked' => (int) $r['worked_minutes'], 'extra' => (int) $r['extra_minutes'], 'late' => (int) $r['late_minutes'],
            ];
        }
    } catch (Throwable $e) {
        error_log('[tecnicos] fichador resumen: ' . $e->getMessage());
    }
    return $out;
}

/**
 * Horas por user_id en un rango calculadas DIRECTAMENTE de los fichajes (in/out, descontando
 * pausas) — respaldo cuando daily_summary aún no se ha consolidado (p. ej. hoy).
 * @return array<int, array<string, int>> [user_id][Y-m-d] => minutos
 */
function tec_fichador_minutos_desde_entradas(PDO $pdo, array $userIds, string $desde, string $hasta): array
{
    $out = [];
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    if ($userIds === [] || !tec_fichador_activo($pdo)) {
        return $out;
    }
    $m = tec_fichador_mapa_columnas($pdo);
    $ph = [];
    $p = [':d1' => $desde . ' 00:00:00', ':d2' => $hasta . ' 23:59:59'];
    foreach ($userIds as $i => $u) {
        $ph[] = ':u' . $i;
        $p[':u' . $i] = $u;
    }
    try {
        $st = $pdo->prepare("SELECT user_id, {$m['tipo']} AS tipo, {$m['ts']} AS ts FROM time_clock_entries WHERE user_id IN (" . implode(',', $ph) . ") AND {$m['ts']} BETWEEN :d1 AND :d2 ORDER BY user_id, {$m['ts']}");
        $st->execute($p);
        $abierto = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $u = (int) $r['user_id'];
            $t = strtolower((string) $r['tipo']);
            $ts = strtotime((string) $r['ts']);
            $dia = substr((string) $r['ts'], 0, 10);
            $trabaja = ($t === 'in' || $t === 'break_end' || $t === 'break_out');
            if ($trabaja) {
                $abierto[$u] = $ts;
            } elseif (isset($abierto[$u])) {
                $out[$u][$dia] = ($out[$u][$dia] ?? 0) + (int) floor(($ts - $abierto[$u]) / 60);
                unset($abierto[$u]);
            }
        }
        $ahora = strtotime(tec_now());
        foreach ($abierto as $u => $ts) {
            $dia = date('Y-m-d', $ts);
            if ($dia === tec_today()) {
                $out[$u][$dia] = ($out[$u][$dia] ?? 0) + (int) floor(($ahora - $ts) / 60);
            }
        }
    } catch (Throwable $e) {
        error_log('[tecnicos] fichador minutos: ' . $e->getMessage());
    }
    return $out;
}

/**
 * Ausencias aprobadas del fichador (vacaciones, bajas…) que se solapan con el rango.
 * @return array<int, list<array{tipo:string,desde:string,hasta:string,estado:string}>> por user_id
 */
function tec_fichador_ausencias(PDO $pdo, array $userIds, string $desde, string $hasta): array
{
    $out = [];
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    if ($userIds === [] || !tec_fichador_activo($pdo)) {
        return $out;
    }
    $ph = [];
    $p = [':d1' => $hasta, ':d2' => $desde];
    foreach ($userIds as $i => $u) {
        $ph[] = ':u' . $i;
        $p[':u' . $i] = $u;
    }
    try {
        $st = $pdo->prepare("SELECT user_id, absence_type, start_date, end_date, status FROM time_clock_absences WHERE user_id IN (" . implode(',', $ph) . ") AND start_date <= :d1 AND end_date >= :d2 AND status <> 'rejected'");
        $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['user_id']][] = ['tipo' => (string) $r['absence_type'], 'desde' => (string) $r['start_date'], 'hasta' => (string) $r['end_date'], 'estado' => (string) $r['status']];
        }
    } catch (Throwable $e) {
        // tabla no creada aún por el fichador
    }
    return $out;
}

/**
 * Importa a tec_posiciones los fichajes geolocalizados de hoy (idempotente por ts), para
 * que el mapa y el histórico de posiciones incluyan la ubicación del fichaje.
 */
function tec_fichador_volcar_posiciones(PDO $pdo, array $tecnicos): void
{
    $porUser = [];
    foreach ($tecnicos as $t) {
        if ((int) ($t['user_id'] ?? 0) > 0) {
            $porUser[(int) $t['user_id']] = (int) $t['id'];
        }
    }
    if ($porUser === []) {
        return;
    }
    foreach (tec_fichador_estado_hoy($pdo, array_keys($porUser)) as $u => $e) {
        if ($e['lat'] === null || $e['ultimo'] === null) {
            continue;
        }
        $tid = $porUser[$u];
        $chk = $pdo->prepare("SELECT COUNT(*) FROM tec_posiciones WHERE tecnico_id = :t AND ts = :ts AND fuente = 'fichaje'");
        $chk->execute([':t' => $tid, ':ts' => $e['ultimo']]);
        if ((int) $chk->fetchColumn() === 0) {
            tec_posicion_registrar($pdo, $tid, (float) $e['lat'], (float) $e['lng'], $e['precision'], 'fichaje', $e['ultimo']);
        }
    }
}

/** URL staff del fichador del core para enlazar desde Mi jornada. */
function tec_fichador_url(PDO $pdo): string
{
    $v = preg_replace('/[^a-z_]/', '', tec_ajuste($pdo, 'fichador_vista', 'fichador_panel')) ?: 'fichador_panel';
    return 'router.php?view=' . $v;
}
