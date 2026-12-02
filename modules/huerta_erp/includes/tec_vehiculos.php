<?php
/**
 * Dominio de vehículos (furgonetas de técnicos): flota, bloqueos, asignaciones
 * furgoneta↔técnico, partes diarios de km ligados al fichador del core, combustible
 * y gastos. Patrón de disponibilidad adaptado de transfers (transfers_vehicle_is_available).
 *
 * Firmas públicas:
 *   tec_veh_estados(): array
 *   tec_veh_km(mixed $v): int                                          km desde texto con separador de miles
 *   tec_veh_dt(?string $v, bool $fin = false): string                 'Y-m-d H:i:s' o ''
 *   tec_veh_lista(PDO $pdo, bool $incluirBajas = true): array<int,array>
 *   tec_veh_get(PDO $pdo, int $id): ?array
 *   tec_veh_alertas(array $v, int $diasAviso = 30): list<array{tipo,label,fecha,dias,tone}>
 *   tec_veh_bloqueo_solapado(PDO, int $vehId, string $ini, string $fin, int $excluirId = 0): ?array
 *   tec_veh_asignacion_solapada(PDO, int $vehId, string $ini, string $fin, int $excluirId = 0): ?array
 *   tec_veh_disponible(PDO, int $vehId, string $ini, string $fin, int $excluirAsig = 0): ?string   null = libre; si no, motivo
 *   tec_veh_almacen_asegurar(PDO, int $vehId): int
 *   tec_veh_sincronizar_hoy(PDO, int $vehId, array $tecnicoIds = []): void
 *   tec_veh_fichajes(PDO, array $userIds, string $desde, string $hasta): array  [user_id][Y-m-d] => {entrada,salida,minutos}
 *   tec_veh_consumo(PDO, string $desde, string $hasta, int $vehId = 0): list<array>
 *   tec_veh_eventos(PDO, string $desde, string $hasta, array $opt = []): list<array>  (formato FullCalendar)
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_fichador.php';

if (defined('TEC_VEH_LOADED')) {
    return;
}
define('TEC_VEH_LOADED', 1);

/** Entero de km desde texto ("12.500", "12 500", "12500 km") → 12500. */
function tec_veh_km(mixed $v): int
{
    return (int) preg_replace('/\D+/', '', (string) $v);
}

function tec_veh_estados(): array
{
    return [
        'activo' => ['label' => 'Operativa', 'tone' => 'success'],
        'taller' => ['label' => 'En taller', 'tone' => 'warning'],
        'baja' => ['label' => 'Baja', 'tone' => 'neutral'],
    ];
}

/** Normaliza 'Y-m-d\TH:i', 'Y-m-d H:i[:s]' o 'Y-m-d' a 'Y-m-d H:i:s'. Con $fin y solo fecha → 23:59:59. */
function tec_veh_dt(?string $v, bool $fin = false): string
{
    $v = trim(str_replace('T', ' ', (string) $v));
    if ($v === '') {
        return '';
    }
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $f) {
        $d = DateTimeImmutable::createFromFormat('!' . $f, $v, tec_tz());
        if ($d && $d->format($f) === $v) {
            return $d->format('Y-m-d H:i:s');
        }
    }
    $solo = tec_date($v);
    return $solo === '' ? '' : $solo . ($fin ? ' 23:59:59' : ' 00:00:00');
}

/** Vehículos con técnico asignado, almacén y coste del mes en curso. */
function tec_veh_lista(PDO $pdo, bool $incluirBajas = true): array
{
    [$ini, $fin] = tec_periodo_rango(substr(tec_today(), 0, 7));
    $st = $pdo->prepare('SELECT v.*, t.nombre AS tec_nombre, t.apellidos AS tec_apellidos, t.color AS tec_color, a.nombre AS almacen_nombre,
            (SELECT COALESCE(SUM(c.importe_cents),0) FROM tec_combustible c WHERE c.vehiculo_id = v.id AND c.fecha BETWEEN :d1 AND :d2) AS comb_mes_cents,
            (SELECT COALESCE(SUM(c2.litros),0) FROM tec_combustible c2 WHERE c2.vehiculo_id = v.id AND c2.fecha BETWEEN :d3 AND :d4) AS litros_mes
        FROM tec_vehiculos v
        LEFT JOIN tec_tecnicos t ON t.id = v.tecnico_id
        LEFT JOIN tec_almacenes a ON a.id = v.almacen_id'
        . ($incluirBajas ? '' : " WHERE v.estado <> 'baja'") . ' ORDER BY v.estado, v.matricula');
    $st->execute([':d1' => $ini, ':d2' => $fin, ':d3' => $ini, ':d4' => $fin]);
    $out = [];
    $ahora = tec_now();
    $bloq = [];
    try {
        $b = $pdo->prepare("SELECT vehiculo_id, motivo, end_at FROM tec_vehiculo_bloqueos WHERE estado = 'activo' AND start_at <= :a1 AND end_at > :a2");
        $b->execute([':a1' => $ahora, ':a2' => $ahora]);
        foreach ($b->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $bloq[(int) $r['vehiculo_id']] = $r;
        }
    } catch (Throwable $e) {
    }
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['tecnico_nombre'] = trim((string) $r['tec_nombre'] . ' ' . (string) $r['tec_apellidos']);
        $r['coste_mes_cents'] = (int) $r['renting_mensual_cents'] + (int) $r['comb_mes_cents'];
        $r['bloqueo_hoy'] = $bloq[(int) $r['id']] ?? null;
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

function tec_veh_get(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM tec_vehiculos WHERE id = :id');
    $st->execute([':id' => $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/** Alertas de vencimiento ITV / seguro / revisión (por fecha y por km) próximas o vencidas. */
function tec_veh_alertas(array $v, int $diasAviso = 30): array
{
    $out = [];
    $hoy = new DateTimeImmutable(tec_today(), tec_tz());
    foreach (['itv_fecha' => 'ITV', 'seguro_fecha' => 'Seguro', 'revision_fecha' => 'Revisión'] as $col => $lbl) {
        $f = tec_date((string) ($v[$col] ?? ''));
        if ($f === '') {
            continue;
        }
        $dias = (int) $hoy->diff(new DateTimeImmutable($f, tec_tz()))->format('%r%a');
        if ($dias < 0) {
            $out[] = ['tipo' => $col, 'label' => $lbl . ' vencida (' . tec_fecha_humana($f) . ')', 'fecha' => $f, 'dias' => $dias, 'tone' => 'danger'];
        } elseif ($dias <= $diasAviso) {
            $out[] = ['tipo' => $col, 'label' => $lbl . ' en ' . $dias . ' d (' . tec_fecha_humana($f) . ')', 'fecha' => $f, 'dias' => $dias, 'tone' => 'warning'];
        }
    }
    $rk = (int) ($v['revision_km'] ?? 0);
    if ($rk > 0) {
        $faltan = $rk - (int) ($v['km_actual'] ?? 0);
        if ($faltan <= 0) {
            $out[] = ['tipo' => 'revision_km', 'label' => 'Revisión por km superada (' . tec_fmt_num($rk, 0) . ' km)', 'fecha' => '', 'dias' => 0, 'tone' => 'danger'];
        } elseif ($faltan <= 1500) {
            $out[] = ['tipo' => 'revision_km', 'label' => 'Revisión en ' . tec_fmt_num($faltan, 0) . ' km', 'fecha' => '', 'dias' => 0, 'tone' => 'warning'];
        }
    }
    return $out;
}

function tec_veh_bloqueo_solapado(PDO $pdo, int $vehId, string $ini, string $fin, int $excluirId = 0): ?array
{
    $st = $pdo->prepare("SELECT * FROM tec_vehiculo_bloqueos WHERE estado = 'activo' AND (vehiculo_id IS NULL OR vehiculo_id = :v) AND start_at < :fin AND end_at > :ini AND id <> :ex ORDER BY start_at LIMIT 1");
    $st->execute([':v' => $vehId, ':fin' => $fin, ':ini' => $ini, ':ex' => $excluirId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function tec_veh_asignacion_solapada(PDO $pdo, int $vehId, string $ini, string $fin, int $excluirId = 0): ?array
{
    $st = $pdo->prepare("SELECT a.*, t.nombre, t.apellidos FROM tec_vehiculo_asignaciones a LEFT JOIN tec_tecnicos t ON t.id = a.tecnico_id
        WHERE a.vehiculo_id = :v AND a.estado = 'activa' AND a.start_at < :fin AND a.end_at > :ini AND a.id <> :ex ORDER BY a.start_at LIMIT 1");
    $st->execute([':v' => $vehId, ':fin' => $fin, ':ini' => $ini, ':ex' => $excluirId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/** null si la furgoneta está libre en [ini, fin); si no, el motivo en texto (para el error). */
function tec_veh_disponible(PDO $pdo, int $vehId, string $ini, string $fin, int $excluirAsig = 0): ?string
{
    $b = tec_veh_bloqueo_solapado($pdo, $vehId, $ini, $fin);
    if ($b) {
        $mot = tec_bloqueo_motivos()[(string) $b['motivo']] ?? (string) $b['motivo'];
        return 'La furgoneta está bloqueada (' . $mot . ') del ' . tec_fecha_humana((string) $b['start_at']) . ' al ' . tec_fecha_humana((string) $b['end_at']) . '.';
    }
    $a = tec_veh_asignacion_solapada($pdo, $vehId, $ini, $fin, $excluirAsig);
    if ($a) {
        return 'La furgoneta ya está asignada a ' . trim((string) $a['nombre'] . ' ' . (string) $a['apellidos']) . ' del ' . tec_fecha_humana((string) $a['start_at']) . ' al ' . tec_fecha_humana((string) $a['end_at']) . '. Cierra o acorta esa asignación primero.';
    }
    return null;
}

/** Garantiza el almacén tipo furgoneta del vehículo (subalmacén del principal). Devuelve su id. */
function tec_veh_almacen_asegurar(PDO $pdo, int $vehId): int
{
    $v = tec_veh_get($pdo, $vehId);
    if (!$v) {
        return 0;
    }
    $st = $pdo->prepare('SELECT id FROM tec_almacenes WHERE vehiculo_id = :v ORDER BY id LIMIT 1');
    $st->execute([':v' => $vehId]);
    $id = (int) $st->fetchColumn();
    if ($id <= 0 && (int) $v['almacen_id'] > 0) {
        $chk = $pdo->prepare('SELECT id FROM tec_almacenes WHERE id = :id');
        $chk->execute([':id' => (int) $v['almacen_id']]);
        $id = (int) $chk->fetchColumn();
    }
    if ($id <= 0) {
        $nombre = 'Furgoneta ' . (string) $v['matricula'] . ((string) $v['nombre'] !== '' ? ' · ' . (string) $v['nombre'] : '');
        $pdo->prepare("INSERT INTO tec_almacenes (nombre, tipo, vehiculo_id, tecnico_id, activo, created_at, updated_at) VALUES (:n, 'furgoneta', :v, :t, 1, :c, :u)")
            ->execute([':n' => mb_substr($nombre, 0, 120), ':v' => $vehId, ':t' => $v['tecnico_id'] ?: null, ':c' => tec_now(), ':u' => tec_now()]);
        $id = (int) $pdo->lastInsertId();
    }
    if ((int) $v['almacen_id'] !== $id) {
        $pdo->prepare('UPDATE tec_vehiculos SET almacen_id = :a, updated_at = :u WHERE id = :id')->execute([':a' => $id, ':u' => tec_now(), ':id' => $vehId]);
    }
    return $id;
}

/**
 * Recalcula quién lleva HOY la furgoneta y qué furgoneta lleva HOY cada técnico afectado,
 * a partir de las asignaciones activas vigentes ahora (gana la que empezó más tarde:
 * una sustituta prevalece sobre la habitual). Actualiza tec_vehiculos.tecnico_id,
 * tec_almacenes.tecnico_id (almacén de la furgoneta) y tec_tecnicos.vehiculo_id.
 * Si la furgoneta no tiene asignación vigente queda sin técnico; un técnico sin asignación
 * vigente pierde la furgoneta solo si era esta.
 */
function tec_veh_sincronizar_hoy(PDO $pdo, int $vehId, array $tecnicoIds = []): void
{
    $ahora = tec_now();
    $u = tec_now();
    $st = $pdo->prepare("SELECT tecnico_id FROM tec_vehiculo_asignaciones WHERE vehiculo_id = :v AND estado = 'activa' AND start_at <= :a1 AND end_at > :a2 ORDER BY start_at DESC, id DESC LIMIT 1");
    $st->execute([':v' => $vehId, ':a1' => $ahora, ':a2' => $ahora]);
    $tec = (int) $st->fetchColumn();
    if ($tec > 0) {
        $pdo->prepare('UPDATE tec_vehiculos SET tecnico_id = :t, updated_at = :u WHERE id = :id')->execute([':t' => $tec, ':u' => $u, ':id' => $vehId]);
        $pdo->prepare('UPDATE tec_almacenes SET tecnico_id = :t, updated_at = :u WHERE vehiculo_id = :v')->execute([':t' => $tec, ':u' => $u, ':v' => $vehId]);
        $tecnicoIds[] = $tec;
    } else {
        // Nadie la lleva hoy: queda libre (en la base), también su almacén.
        $pdo->prepare('UPDATE tec_vehiculos SET tecnico_id = NULL, updated_at = :u WHERE id = :id')->execute([':u' => $u, ':id' => $vehId]);
        $pdo->prepare('UPDATE tec_almacenes SET tecnico_id = NULL, updated_at = :u WHERE vehiculo_id = :v')->execute([':u' => $u, ':v' => $vehId]);
    }
    foreach (array_unique(array_filter(array_map('intval', $tecnicoIds))) as $t) {
        $s2 = $pdo->prepare("SELECT vehiculo_id FROM tec_vehiculo_asignaciones WHERE tecnico_id = :t AND estado = 'activa' AND start_at <= :a1 AND end_at > :a2 ORDER BY start_at DESC, id DESC LIMIT 1");
        $s2->execute([':t' => $t, ':a1' => $ahora, ':a2' => $ahora]);
        $veh = (int) $s2->fetchColumn();
        if ($veh > 0) {
            $pdo->prepare('UPDATE tec_tecnicos SET vehiculo_id = :v, updated_at = :u WHERE id = :id')->execute([':v' => $veh, ':u' => $u, ':id' => $t]);
        } else {
            $pdo->prepare('UPDATE tec_tecnicos SET vehiculo_id = NULL, updated_at = :u WHERE id = :id AND vehiculo_id = :v')->execute([':u' => $u, ':id' => $t, ':v' => $vehId]);
        }
    }
}

/**
 * Fichajes del core por usuario y día (solo lectura de time_clock_entries + daily_summary).
 * @return array<int, array<string, array{entrada:?string,salida:?string,minutos:?int}>>
 */
function tec_veh_fichajes(PDO $pdo, array $userIds, string $desde, string $hasta): array
{
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    $out = [];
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
        $st = $pdo->prepare("SELECT user_id, {$m['tipo']} AS tipo, {$m['ts']} AS ts FROM time_clock_entries WHERE user_id IN (" . implode(',', $ph) . ") AND {$m['ts']} BETWEEN :d1 AND :d2 ORDER BY {$m['ts']}");
        $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $u = (int) $r['user_id'];
            $dia = substr((string) $r['ts'], 0, 10);
            $t = strtolower((string) $r['tipo']);
            $o = $out[$u][$dia] ?? ['entrada' => null, 'salida' => null, 'minutos' => null];
            if (($t === 'in' || $t === 'entrada') && $o['entrada'] === null) {
                $o['entrada'] = substr((string) $r['ts'], 0, 19);
            }
            if ($t === 'out' || $t === 'salida') {
                $o['salida'] = substr((string) $r['ts'], 0, 19);
            }
            $out[$u][$dia] = $o;
        }
    } catch (Throwable $e) {
        error_log('[huerta_erp] fichajes vehiculos: ' . $e->getMessage());
    }
    foreach (tec_fichador_resumen($pdo, $userIds, $desde, $hasta) as $u => $dias) {
        foreach ($dias as $dia => $r) {
            $o = $out[$u][$dia] ?? ['entrada' => null, 'salida' => null, 'minutos' => null];
            $o['minutos'] = (int) $r['worked'];
            $out[$u][$dia] = $o;
        }
    }
    return $out;
}

/**
 * Consumo por vehículo y mes: litros, importe, km recorridos, l/100 km y €/km.
 * km recorridos = km máx. del mes − km del último repostaje anterior al mes; si no hay
 * repostaje previo, km máx − km mín del mes y se descuentan los litros del primer
 * repostaje del mes (llenado inicial). Solo cuenta repostajes con km informados.
 */
function tec_veh_consumo(PDO $pdo, string $desde, string $hasta, int $vehId = 0): array
{
    $sql = 'SELECT c.*, v.matricula, v.nombre AS veh_nombre FROM tec_combustible c JOIN tec_vehiculos v ON v.id = c.vehiculo_id WHERE c.fecha BETWEEN :d1 AND :d2';
    $p = [':d1' => $desde, ':d2' => $hasta];
    if ($vehId > 0) {
        $sql .= ' AND c.vehiculo_id = :v';
        $p[':v'] = $vehId;
    }
    $st = $pdo->prepare($sql . ' ORDER BY c.vehiculo_id, c.fecha, c.km, c.id');
    $st->execute($p);
    $grupos = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $k = (int) $r['vehiculo_id'] . '|' . substr((string) $r['fecha'], 0, 7);
        $grupos[$k][] = $r;
    }
    $prev = $pdo->prepare('SELECT km FROM tec_combustible WHERE vehiculo_id = :v AND fecha < :f AND km IS NOT NULL AND km > 0 ORDER BY fecha DESC, km DESC LIMIT 1');
    $out = [];
    foreach ($grupos as $k => $rows) {
        [$vid, $mes] = explode('|', $k);
        $litros = 0.0;
        $imp = 0;
        $kms = [];
        foreach ($rows as $r) {
            $litros += (float) $r['litros'];
            $imp += (int) $r['importe_cents'];
            if ((int) $r['km'] > 0) {
                $kms[] = (int) $r['km'];
            }
        }
        $prev->execute([':v' => (int) $vid, ':f' => $mes . '-01']);
        $kmPrev = (int) $prev->fetchColumn();
        $litrosCalc = $litros;
        $impCalc = $imp;
        $dist = 0;
        if ($kms !== []) {
            if ($kmPrev > 0) {
                $dist = max($kms) - $kmPrev;
            } else {
                $dist = max($kms) - min($kms);
                $litrosCalc -= (float) $rows[0]['litros'];
                $impCalc -= (int) $rows[0]['importe_cents'];
            }
        }
        $out[] = [
            'vehiculo_id' => (int) $vid, 'matricula' => (string) $rows[0]['matricula'], 'nombre' => (string) $rows[0]['veh_nombre'], 'mes' => $mes,
            'repostajes' => count($rows), 'litros' => round($litros, 2), 'importe_cents' => $imp, 'km' => max(0, $dist),
            'l100' => $dist > 0 ? round($litrosCalc / $dist * 100, 2) : null,
            'eur_km' => $dist > 0 ? round($impCalc / 100 / $dist, 3) : null,
        ];
    }
    usort($out, static fn($a, $b) => [$b['mes'], $a['matricula']] <=> [$a['mes'], $b['matricula']]);
    return $out;
}

/**
 * Eventos FullCalendar: asignaciones, bloqueos y vencimientos que intersectan [desde, hasta].
 * $opt: vehiculo_id (int), todas_asignaciones (bool; por defecto solo las de < 31 días, es decir,
 * sustituciones y préstamos; las habituales anuales saturan la vista de mes).
 */
function tec_veh_eventos(PDO $pdo, string $desde, string $hasta, array $opt = []): array
{
    $d1 = tec_date(substr($desde, 0, 10)) ?: tec_today();
    $d2 = tec_date(substr($hasta, 0, 10)) ?: $d1;
    $ini = $d1 . ' 00:00:00';
    $fin = $d2 . ' 23:59:59';
    $veh = (int) ($opt['vehiculo_id'] ?? 0);
    $todas = !empty($opt['todas_asignaciones']);
    $fv = $veh > 0 ? ' AND v.id = :veh' : '';
    $iso = static fn(string $dt): string => str_replace(' ', 'T', substr($dt, 0, 19));
    $ev = [];
    $motivos = tec_bloqueo_motivos();

    $p = [':fin' => $fin, ':ini' => $ini];
    if ($veh > 0) {
        $p[':veh'] = $veh;
    }
    $st = $pdo->prepare("SELECT a.*, v.matricula, v.nombre AS veh_nombre, t.nombre, t.apellidos, t.color FROM tec_vehiculo_asignaciones a
        JOIN tec_vehiculos v ON v.id = a.vehiculo_id LEFT JOIN tec_tecnicos t ON t.id = a.tecnico_id
        WHERE a.estado = 'activa' AND a.start_at < :fin AND a.end_at > :ini$fv ORDER BY a.start_at");
    $st->execute($p);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $larga = (strtotime((string) $r['end_at']) - strtotime((string) $r['start_at'])) > 31 * 86400;
        if ($larga && !$todas) {
            continue;
        }
        $tec = trim((string) $r['nombre'] . ' ' . (string) $r['apellidos']);
        $ev[] = [
            'id' => 'asig-' . (int) $r['id'], 'title' => (string) $r['matricula'] . ' · ' . $tec,
            'start' => $iso((string) $r['start_at']), 'end' => $iso((string) $r['end_at']),
            'color' => (string) ($r['color'] ?: '#0f766e'),
            'extendedProps' => ['tipo' => 'asignacion', 'asignacion_id' => (int) $r['id'], 'vehiculo' => (string) $r['matricula'], 'tecnico' => $tec, 'motivo' => (string) $r['motivo'], 'url' => 'router.php?view=tec_vehiculos&tab=asignaciones'],
        ];
    }

    $p2 = [':fin' => $fin, ':ini' => $ini];
    $fb = '';
    if ($veh > 0) {
        $fb = ' AND (b.vehiculo_id = :veh OR b.vehiculo_id IS NULL)';
        $p2[':veh'] = $veh;
    }
    $st = $pdo->prepare("SELECT b.*, v.matricula FROM tec_vehiculo_bloqueos b LEFT JOIN tec_vehiculos v ON v.id = b.vehiculo_id
        WHERE b.estado = 'activo' AND b.start_at < :fin AND b.end_at > :ini$fb ORDER BY b.start_at");
    $st->execute($p2);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $mot = $motivos[(string) $r['motivo']] ?? (string) $r['motivo'];
        $ev[] = [
            'id' => 'bloq-' . (int) $r['id'], 'title' => $mot . ' · ' . ((string) ($r['matricula'] ?? '') ?: 'Toda la flota') . ((string) $r['descripcion'] !== '' ? ' · ' . (string) $r['descripcion'] : ''),
            'start' => $iso((string) $r['start_at']), 'end' => $iso((string) $r['end_at']),
            'color' => in_array((string) $r['motivo'], ['averia', 'siniestro'], true) ? '#dc2626' : '#d97706',
            'extendedProps' => ['tipo' => 'bloqueo', 'bloqueo_id' => (int) $r['id'], 'vehiculo' => (string) ($r['matricula'] ?? ''), 'motivo' => $mot, 'url' => 'router.php?view=tec_vehiculos&tab=bloqueos'],
        ];
    }

    $p3 = [];
    $w = [];
    $i = 0;
    foreach (['itv_fecha', 'seguro_fecha', 'revision_fecha'] as $col) {
        $w[] = "(v.$col BETWEEN :a$i AND :b$i)";
        $p3[":a$i"] = $d1;
        $p3[":b$i"] = $d2;
        $i++;
    }
    if ($veh > 0) {
        $p3[':veh'] = $veh;
    }
    $st = $pdo->prepare("SELECT v.* FROM tec_vehiculos v WHERE v.estado <> 'baja' AND (" . implode(' OR ', $w) . ")$fv");
    $st->execute($p3);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        foreach (['itv_fecha' => 'ITV', 'seguro_fecha' => 'Vence seguro', 'revision_fecha' => 'Revisión'] as $col => $lbl) {
            $f = (string) ($r[$col] ?? '');
            if ($f === '' || $f < $d1 || $f > $d2) {
                continue;
            }
            $ev[] = [
                'id' => 'venc-' . $col . '-' . (int) $r['id'], 'title' => $lbl . ' · ' . (string) $r['matricula'], 'start' => substr($f, 0, 10), 'allDay' => true,
                'color' => $f < tec_today() ? '#991b1b' : '#7c3aed',
                'extendedProps' => ['tipo' => 'vencimiento', 'vehiculo' => (string) $r['matricula'], 'motivo' => $lbl, 'url' => 'router.php?view=tec_vehiculos&tab=flota'],
            ];
        }
    }
    return $ev;
}
