<?php
/**
 * Rentabilidad (Fase 6 · Dashboard gerencial). Cálculo de ingresos, costes y márgenes por
 * cliente/operadora, técnico, actividad, obra y mes. Lo reutilizan tec_dashboard, la vista
 * de contabilidad y la portada del flujo.
 *
 * TODOS LOS IMPORTES EN CÉNTIMOS (int). Las tablas del fork (hue_*) guardan euros REAL: se
 * convierten aquí. Fechas en PHP; SQL portable SQLite/MySQL; tablas opcionales con try/catch.
 *
 * CÓMO SE CALCULA CADA CIFRA (resumen; la vista lo explica en su ayuda plegable):
 *  Ingresos
 *   - Fibra: SUM(tec_produccion.importe_cents) con estado 'validado', fecha en el periodo y
 *     actividad de línea fibra (las de reformas se cuentan por la orden, no por producción).
 *   - Reformas/averías: SUM(tec_ordenes.importe_total_cents) de órdenes de línea reformas en
 *     estado realizado|certificada cerradas en el periodo (cerrada_at; si falta, fecha).
 *   - Obras (fork): SUM(hue_certificaciones.importe) con fecha en el periodo.
 *  Costes por técnico
 *   - Mano de obra: coste empresa de hue_nominas del mes (si existe la tabla y hay fila del
 *     trabajador vinculado por tec_tecnicos.trabajador_id); si no, según modalidad:
 *     fijo = coste_mensual prorrateado por días del periodo; destajo = SUM(pago_tecnico_cents)
 *     de su producción validada; mixto = ambas cosas.
 *   - Combustible: repostajes del periodo (técnico del repostaje o, si falta, el de la furgoneta).
 *   - Renting: cuota mensual de su furgoneta prorrateada por días.
 *   - Gastos: tec_gastos del periodo (dietas, peajes, parking, reparaciones…).
 *   - Material de empresa: movimientos instalacion|consumo confirmados de artículos propiedad
 *     'empresa' (cantidad × coste). El material de operadora no es coste propio.
 *   - Partidas de reformas: coste de partidas NO de mano de obra de sus órdenes de reformas
 *     (la mano de obra ya está en el salario; así no se duplica).
 *  Costes por cliente/operadora: las partidas van directas a la operadora de la orden; el resto
 *   del coste de cada técnico se reparte entre operadoras en proporción a lo que facturó a cada
 *   una. El coste de técnicos sin producción y el de furgonetas sin técnico queda en una fila
 *   «Sin imputar» (no se esconde). Obras: coste = hue_costes del periodo de cada obra.
 *
 * Firmas:
 *   tec_rent_periodo(array $q): array{tipo,desde,hasta,etiqueta,mes,trimestre,anio,params}
 *   tec_rent_meses(string $desde, string $hasta): array<string,float>        ['Y-m' => fracción del mes]
 *   tec_rent_nominas(PDO $pdo, string $desde, string $hasta): ?array<int,int>  [tecnico_id => cents] o null si no hay tabla/datos
 *   tec_rent_costes_tecnicos(PDO $pdo, string $desde, string $hasta): array{tecnicos:array<int,array>, sin_asignar:array}
 *   tec_rent_ingresos_tecnicos(PDO $pdo, string $desde, string $hasta): array<int,array>
 *   tec_rent_obras_datos(PDO $pdo, string $desde, string $hasta): array{obras:list<array>, disponible:bool}
 *   tec_rent_por_tecnico(PDO $pdo, string $desde, string $hasta): list<array>
 *   tec_rent_por_cliente(PDO $pdo, string $desde, string $hasta): list<array>
 *   tec_rent_por_actividad(PDO $pdo, string $desde, string $hasta): list<array>
 *   tec_rent_por_obra(PDO $pdo, string $desde, string $hasta): list<array>
 *   tec_rent_resumen(PDO $pdo, string $desde, string $hasta): array{ingresos:array, costes:array, margen:int, pct:?float}
 *   tec_rent_por_mes(PDO $pdo, string $hastaMes, int $n = 12): list<array{mes,etiqueta,ingresos,costes,margen,pct}>
 *   tec_rent_pct(int $margen, int $ingresos): ?float
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_fichador.php';

if (defined('TEC_RENT_LOADED')) {
    return;
}
define('TEC_RENT_LOADED', 1);

function tec_rent_pct(int $margen, int $ingresos): ?float
{
    return $ingresos !== 0 ? round($margen / $ingresos * 100, 1) : null;
}

/** Periodo desde parámetros GET: tipo=mes|trimestre|anio|rango, mes=Y-m, trimestre=Y-Qn, anio=Y, desde, hasta. */
function tec_rent_periodo(array $q): array
{
    $tipo = in_array((string) ($q['tipo'] ?? ''), ['mes', 'trimestre', 'anio', 'rango'], true) ? (string) $q['tipo'] : 'mes';
    $hoy = tec_today();
    $mes = tec_periodo((string) ($q['mes'] ?? ''));
    $anio = (int) ($q['anio'] ?? 0);
    $anio = $anio >= 2000 && $anio <= 2100 ? $anio : (int) substr($hoy, 0, 4);
    $tri = (string) ($q['trimestre'] ?? '');
    if (!preg_match('/^(\d{4})-Q([1-4])$/', $tri, $m)) {
        $tri = substr($hoy, 0, 4) . '-Q' . (int) ceil((int) substr($hoy, 5, 2) / 3);
        preg_match('/^(\d{4})-Q([1-4])$/', $tri, $m);
    }
    $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    switch ($tipo) {
        case 'trimestre':
            $mi = ((int) $m[2] - 1) * 3 + 1;
            $desde = sprintf('%04d-%02d-01', (int) $m[1], $mi);
            $hasta = tec_periodo_rango(sprintf('%04d-%02d', (int) $m[1], $mi + 2))[1];
            $etq = $m[2] . 'º trimestre ' . $m[1];
            break;
        case 'anio':
            $desde = $anio . '-01-01';
            $hasta = $anio . '-12-31';
            $etq = 'Año ' . $anio;
            break;
        case 'rango':
            $desde = tec_date((string) ($q['desde'] ?? '')) ?: substr($hoy, 0, 8) . '01';
            $hasta = tec_date((string) ($q['hasta'] ?? '')) ?: $hoy;
            if ($hasta < $desde) {
                [$desde, $hasta] = [$hasta, $desde];
            }
            if ((strtotime($hasta) - strtotime($desde)) > 3 * 366 * 86400) {
                $desde = date('Y-m-d', strtotime($hasta . ' -3 years'));
            }
            $etq = tec_fecha_humana($desde) . ' – ' . tec_fecha_humana($hasta);
            break;
        default:
            [$desde, $hasta] = tec_periodo_rango($mes);
            $etq = ucfirst($meses[(int) substr($mes, 5, 2)]) . ' ' . substr($mes, 0, 4);
    }
    return [
        'tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta, 'etiqueta' => $etq, 'mes' => $mes, 'trimestre' => $tri, 'anio' => $anio,
        'params' => array_filter(['tipo' => $tipo, 'mes' => $tipo === 'mes' ? $mes : null, 'trimestre' => $tipo === 'trimestre' ? $tri : null,
            'anio' => $tipo === 'anio' ? (string) $anio : null, 'desde' => $tipo === 'rango' ? $desde : null, 'hasta' => $tipo === 'rango' ? $hasta : null]),
    ];
}

/** Meses que toca el rango con la fracción de días cubierta de cada uno (para prorratear cuotas mensuales). */
function tec_rent_meses(string $desde, string $hasta): array
{
    $out = [];
    $d = new DateTimeImmutable(substr($desde, 0, 7) . '-01', tec_tz());
    $fin = new DateTimeImmutable($hasta, tec_tz());
    $ini = new DateTimeImmutable($desde, tec_tz());
    $guard = 0;
    while ($d <= $fin && $guard++ < 240) {
        $ult = $d->modify('last day of this month');
        $a = max($d, $ini);
        $b = min($ult, $fin);
        $dias = (int) $a->diff($b)->format('%a') + 1;
        $out[$d->format('Y-m')] = round($dias / (int) $ult->format('j'), 6);
        $d = $d->modify('first day of next month');
    }
    return $out;
}

/** Tabla opcional: ¿existe? (cacheado). */
function tec_rent_tabla(PDO $pdo, string $tabla): bool
{
    static $c = [];
    if (!array_key_exists($tabla, $c)) {
        try {
            $pdo->query('SELECT 1 FROM ' . preg_replace('/[^a-z_]/', '', $tabla) . ' WHERE 1=0');
            $c[$tabla] = true;
        } catch (Throwable $e) {
            $c[$tabla] = false;
        }
    }
    return $c[$tabla];
}

/**
 * Coste empresa de nóminas (hue_nominas, la crea el área de nóminas) por técnico en el periodo,
 * prorrateado por la fracción de cada mes. Columnas detectadas en tiempo de ejecución:
 * vínculo tecnico_id | trabajador_id | empleado_id; mes periodo('Y-m') | anio+mes | fecha;
 * importe coste_empresa_cents | coste_empresa | coste_total_cents | coste_total | total_coste_empresa.
 * Devuelve null si la tabla no existe o no tiene filas aprovechables en el periodo.
 */
function tec_rent_nominas(PDO $pdo, string $desde, string $hasta): ?array
{
    static $cache = [];
    $k = $desde . '|' . $hasta;
    if (array_key_exists($k, $cache)) {
        return $cache[$k];
    }
    if (!tec_rent_tabla($pdo, 'hue_nominas')) {
        return $cache[$k] = null;
    }
    $cols = tec_columnas_tabla($pdo, 'hue_nominas');
    $pick = static function (array $c) use ($cols): ?string {
        foreach ($c as $x) {
            if (in_array($x, $cols, true)) {
                return $x;
            }
        }
        return null;
    };
    $link = $pick(['tecnico_id', 'trabajador_id', 'empleado_id']);
    $imp = $pick(['coste_empresa_cents', 'coste_empresa', 'coste_total_cents', 'coste_total', 'total_coste_empresa']);
    $per = $pick(['periodo', 'mes_periodo']);
    $hasAnioMes = in_array('anio', $cols, true) && in_array('mes', $cols, true);
    $fecha = $pick(['fecha', 'fecha_pago', 'fecha_nomina']);
    if ($link === null || $imp === null || ($per === null && !$hasAnioMes && $fecha === null)) {
        return $cache[$k] = null;
    }
    $meses = tec_rent_meses($desde, $hasta);
    $mapTec = [];
    if ($link !== 'tecnico_id') {
        foreach ($pdo->query('SELECT id, trabajador_id FROM tec_tecnicos WHERE trabajador_id IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $mapTec[(int) $r['trabajador_id']] = (int) $r['id'];
        }
    }
    try {
        $rows = $pdo->query('SELECT * FROM hue_nominas')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return $cache[$k] = null;
    }
    $out = [];
    foreach ($rows as $r) {
        if (isset($r['estado']) && in_array(strtolower((string) $r['estado']), ['anulada', 'anulado', 'borrador_descartado'], true)) {
            continue;
        }
        if ($per !== null) {
            $mes = substr((string) $r[$per], 0, 7);
        } elseif ($hasAnioMes) {
            $mes = sprintf('%04d-%02d', (int) $r['anio'], (int) $r['mes']);
        } else {
            $mes = substr((string) $r[$fecha], 0, 7);
        }
        if (!isset($meses[$mes])) {
            continue;
        }
        $tid = $link === 'tecnico_id' ? (int) $r[$link] : ($mapTec[(int) $r[$link]] ?? 0);
        if ($tid <= 0) {
            continue;
        }
        $cents = str_ends_with($imp, '_cents') ? (int) $r[$imp] : (int) round((float) $r[$imp] * 100);
        $out[$tid] = ($out[$tid] ?? 0) + (int) round($cents * $meses[$mes]);
    }
    return $cache[$k] = ($out === [] ? null : $out);
}

/** Ingresos por técnico: fibra (producción validada) y reformas (órdenes cerradas), con desglose por operadora. */
function tec_rent_ingresos_tecnicos(PDO $pdo, string $desde, string $hasta): array
{
    static $cache = [];
    $k = $desde . '|' . $hasta;
    if (isset($cache[$k])) {
        return $cache[$k];
    }
    $out = [];
    $base = static fn() => ['fibra' => 0, 'reformas' => 0, 'partidas' => 0, 'pago_destajo' => 0, 'puntos' => 0.0, 'lineas_fibra' => 0, 'ordenes_reformas' => 0, 'por_operadora' => [], 'partidas_operadora' => []];
    $st = $pdo->prepare("SELECT p.tecnico_id, COALESCE(p.operadora_id, a.operadora_id, 0) AS op, SUM(p.importe_cents) AS imp, SUM(p.pago_tecnico_cents) AS pago, SUM(p.puntos) AS pts, COUNT(*) AS n
        FROM tec_produccion p LEFT JOIN tec_actividades a ON a.id = p.actividad_id
        WHERE p.estado = 'validado' AND p.fecha BETWEEN :d1 AND :d2 AND (a.linea IS NULL OR a.linea <> 'reformas')
        GROUP BY p.tecnico_id, COALESCE(p.operadora_id, a.operadora_id, 0)");
    $st->execute([':d1' => $desde, ':d2' => $hasta]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $t = (int) $r['tecnico_id'];
        $o = $out[$t] ?? $base();
        $o['fibra'] += (int) $r['imp'];
        $o['pago_destajo'] += (int) $r['pago'];
        $o['puntos'] += (float) $r['pts'];
        $o['lineas_fibra'] += (int) $r['n'];
        $o['por_operadora'][(int) $r['op']] = ($o['por_operadora'][(int) $r['op']] ?? 0) + (int) $r['imp'];
        $out[$t] = $o;
    }
    foreach (tec_rent_ordenes_reformas($pdo, $desde, $hasta) as $r) {
        $t = (int) $r['tecnico_id'];
        $o = $out[$t] ?? $base();
        $o['reformas'] += (int) $r['importe_total_cents'];
        $o['partidas'] += (int) $r['coste_partidas'];
        $o['ordenes_reformas']++;
        $op = (int) $r['operadora_id'];
        $o['por_operadora'][$op] = ($o['por_operadora'][$op] ?? 0) + (int) $r['importe_total_cents'];
        $o['partidas_operadora'][$op] = ($o['partidas_operadora'][$op] ?? 0) + (int) $r['coste_partidas'];
        $out[$t] = $o;
    }
    return $cache[$k] = $out;
}

/** Órdenes de reformas realizadas/certificadas cerradas en el periodo con su coste de partidas (sin mano de obra). */
function tec_rent_ordenes_reformas(PDO $pdo, string $desde, string $hasta): array
{
    static $cache = [];
    $k = $desde . '|' . $hasta;
    if (isset($cache[$k])) {
        return $cache[$k];
    }
    $st = $pdo->prepare("SELECT o.id, COALESCE(o.tecnico_id, 0) AS tecnico_id, o.operadora_id, o.actividad_id, o.gremio, o.tipo_trabajo, o.importe_total_cents,
            (SELECT COALESCE(SUM(pa.coste_cents * pa.cantidad), 0) FROM tec_orden_partidas pa WHERE pa.orden_id = o.id AND pa.tipo <> 'mano_obra') AS coste_partidas
        FROM tec_ordenes o
        WHERE o.linea = 'reformas' AND o.estado IN ('realizado', 'certificada')
          AND ((o.cerrada_at IS NOT NULL AND o.cerrada_at BETWEEN :a1 AND :a2) OR (o.cerrada_at IS NULL AND o.fecha BETWEEN :f1 AND :f2))");
    $st->execute([':a1' => $desde . ' 00:00:00', ':a2' => $hasta . ' 23:59:59', ':f1' => $desde, ':f2' => $hasta]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['coste_partidas'] = (int) round((float) $r['coste_partidas']);
    }
    unset($r);
    return $cache[$k] = $rows;
}

/**
 * Costes por técnico en el periodo + costes de flota sin técnico.
 * tecnicos[tid] = {tecnico_id,nombre,color,linea,modalidad,mano_obra,mano_obra_fuente,combustible,renting,gastos,material,partidas,total}
 */
function tec_rent_costes_tecnicos(PDO $pdo, string $desde, string $hasta): array
{
    static $cache = [];
    $k = $desde . '|' . $hasta;
    if (isset($cache[$k])) {
        return $cache[$k];
    }
    $meses = tec_rent_meses($desde, $hasta);
    $fraccion = array_sum($meses);
    $nom = tec_rent_nominas($pdo, $desde, $hasta) ?? [];
    $ing = tec_rent_ingresos_tecnicos($pdo, $desde, $hasta);
    $tecs = [];
    foreach (tec_tecnicos($pdo, false) as $id => $t) {
        $alta = (string) ($t['fecha_alta'] ?? '');
        $baja = (string) ($t['fecha_baja'] ?? '');
        $activoEnPeriodo = ($alta === '' || $alta <= $hasta) && ($baja === '' || $baja >= $desde);
        $mod = (string) ($t['modalidad_pago'] ?? 'fijo');
        $pago = (int) ($ing[$id]['pago_destajo'] ?? 0);
        if (isset($nom[$id])) {
            $mo = $nom[$id];
            $fuente = 'nómina';
        } elseif (!$activoEnPeriodo) {
            $mo = 0;
            $fuente = 'fuera de alta';
        } elseif ($mod === 'destajo') {
            $mo = $pago;
            $fuente = 'destajo';
        } elseif ($mod === 'mixto') {
            $mo = (int) round((int) $t['coste_mensual_cents'] * $fraccion) + $pago;
            $fuente = 'fijo + destajo';
        } else {
            $mo = (int) round((int) $t['coste_mensual_cents'] * $fraccion);
            $fuente = 'coste mensual';
        }
        $tecs[$id] = ['tecnico_id' => $id, 'nombre' => tec_tecnico_nombre($t), 'color' => (string) ($t['color'] ?? ''), 'linea' => (string) $t['linea'], 'modalidad' => $mod,
            'estado' => (string) $t['estado'], 'mano_obra' => $mo, 'mano_obra_fuente' => $fuente, 'combustible' => 0, 'renting' => 0, 'gastos' => 0, 'material' => 0,
            'partidas' => (int) ($ing[$id]['partidas'] ?? 0), 'total' => 0];
    }
    $sin = ['combustible' => 0, 'renting' => 0, 'gastos' => 0, 'material' => 0, 'total' => 0];
    $sumar = static function (int $tid, string $campo, int $v) use (&$tecs, &$sin): void {
        if ($tid > 0 && isset($tecs[$tid])) {
            $tecs[$tid][$campo] += $v;
        } else {
            $sin[$campo] += $v;
        }
    };
    // Combustible
    $st = $pdo->prepare('SELECT COALESCE(c.tecnico_id, v.tecnico_id, 0) AS tid, SUM(c.importe_cents) AS imp FROM tec_combustible c LEFT JOIN tec_vehiculos v ON v.id = c.vehiculo_id WHERE c.fecha BETWEEN :d1 AND :d2 GROUP BY COALESCE(c.tecnico_id, v.tecnico_id, 0)');
    $st->execute([':d1' => $desde, ':d2' => $hasta]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $sumar((int) $r['tid'], 'combustible', (int) $r['imp']);
    }
    // Renting prorrateado
    foreach ($pdo->query("SELECT id, tecnico_id, renting_mensual_cents, created_at FROM tec_vehiculos WHERE estado <> 'baja'")->fetchAll(PDO::FETCH_ASSOC) as $v) {
        // Un vehículo dado de alta después del periodo no genera renting en ese periodo.
        if (!empty($v['created_at']) && substr((string) $v['created_at'], 0, 10) > $hasta) {
            continue;
        }
        $sumar((int) $v['tecnico_id'], 'renting', (int) round((int) $v['renting_mensual_cents'] * $fraccion));
    }
    // Gastos
    $st = $pdo->prepare('SELECT COALESCE(g.tecnico_id, v.tecnico_id, 0) AS tid, SUM(g.importe_cents) AS imp FROM tec_gastos g LEFT JOIN tec_vehiculos v ON v.id = g.vehiculo_id WHERE g.fecha BETWEEN :d1 AND :d2 GROUP BY COALESCE(g.tecnico_id, v.tecnico_id, 0)');
    $st->execute([':d1' => $desde, ':d2' => $hasta]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $sumar((int) $r['tid'], 'gastos', (int) $r['imp']);
    }
    // Material de empresa consumido / instalado
    try {
        $st = $pdo->prepare("SELECT COALESCE(m.tecnico_origen_id, m.tecnico_destino_id, 0) AS tid, SUM(m.cantidad * ar.coste_cents) AS imp
            FROM tec_movimientos m JOIN tec_articulos ar ON ar.id = m.articulo_id
            WHERE m.tipo IN ('instalacion', 'consumo') AND m.estado = 'confirmado' AND ar.propiedad = 'empresa' AND m.created_at BETWEEN :d1 AND :d2
            GROUP BY COALESCE(m.tecnico_origen_id, m.tecnico_destino_id, 0)");
        $st->execute([':d1' => $desde . ' 00:00:00', ':d2' => $hasta . ' 23:59:59']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sumar((int) $r['tid'], 'material', (int) round((float) $r['imp']));
        }
    } catch (Throwable $e) {
        error_log('[huerta_erp] rentabilidad material: ' . $e->getMessage());
    }
    foreach ($tecs as $id => $t) {
        $tecs[$id]['total'] = $t['mano_obra'] + $t['combustible'] + $t['renting'] + $t['gastos'] + $t['material'] + $t['partidas'];
    }
    $sin['total'] = $sin['combustible'] + $sin['renting'] + $sin['gastos'] + $sin['material'];
    return $cache[$k] = ['tecnicos' => $tecs, 'sin_asignar' => $sin];
}

/** Datos de obras del fork: certificado y coste del periodo, más acumulados y desviación. */
function tec_rent_obras_datos(PDO $pdo, string $desde, string $hasta): array
{
    static $cache = [];
    $k = $desde . '|' . $hasta;
    if (isset($cache[$k])) {
        return $cache[$k];
    }
    if (!tec_rent_tabla($pdo, 'hue_obras')) {
        return $cache[$k] = ['obras' => [], 'disponible' => false];
    }
    $clientes = [];
    try {
        foreach ($pdo->query('SELECT id, name FROM clients')->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $clientes[(int) $c['id']] = (string) $c['name'];
        }
    } catch (Throwable $e) {
    }
    $cert = [];
    $certAcum = [];
    $cos = [];
    $cosAcum = [];
    try {
        $st = $pdo->prepare('SELECT obra_id, SUM(importe) AS imp FROM hue_certificaciones WHERE fecha BETWEEN :d1 AND :d2 GROUP BY obra_id');
        $st->execute([':d1' => $desde, ':d2' => $hasta . ' 23:59:59']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cert[(int) $r['obra_id']] = (int) round((float) $r['imp'] * 100);
        }
        foreach ($pdo->query('SELECT obra_id, SUM(importe) AS imp FROM hue_certificaciones GROUP BY obra_id')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $certAcum[(int) $r['obra_id']] = (int) round((float) $r['imp'] * 100);
        }
    } catch (Throwable $e) {
    }
    try {
        $st = $pdo->prepare('SELECT obra_id, SUM(importe) AS imp FROM hue_costes WHERE fecha BETWEEN :d1 AND :d2 GROUP BY obra_id');
        $st->execute([':d1' => $desde, ':d2' => $hasta . ' 23:59:59']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cos[(int) $r['obra_id']] = (int) round((float) $r['imp'] * 100);
        }
        foreach ($pdo->query('SELECT obra_id, SUM(importe) AS imp FROM hue_costes GROUP BY obra_id')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cosAcum[(int) $r['obra_id']] = (int) round((float) $r['imp'] * 100);
        }
    } catch (Throwable $e) {
    }
    $obras = [];
    try {
        foreach ($pdo->query('SELECT * FROM hue_obras ORDER BY numero')->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $id = (int) $o['id'];
            $base = (int) round((float) $o['importe_contratado'] * 100);
            $real = $cosAcum[$id] ?? 0;
            $umbral = (float) ($o['umbral_desviacion_pct'] ?? 10) ?: 10.0;
            $pct = $base > 0 ? round(($real - $base) / $base * 100, 1) : 0.0;
            $estadoDesv = $pct <= 0 ? 'ok' : ($pct >= $umbral ? 'desviada' : ($pct >= $umbral / 2 ? 'riesgo' : 'ok'));
            $activaEnPeriodo = isset($cert[$id]) || isset($cos[$id]) || in_array((string) $o['estado'], ['planificacion', 'ejecucion', 'parada'], true);
            if (!$activaEnPeriodo) {
                continue;
            }
            $obras[] = [
                'obra_id' => $id, 'numero' => (string) $o['numero'], 'nombre' => (string) $o['nombre'], 'estado' => (string) $o['estado'],
                'client_id' => (int) $o['client_id'], 'cliente' => $clientes[(int) $o['client_id']] ?? ((int) $o['client_id'] > 0 ? 'Cliente #' . (int) $o['client_id'] : 'Sin cliente asignado'),
                'presupuestado' => $base, 'certificado' => $cert[$id] ?? 0, 'coste' => $cos[$id] ?? 0,
                'margen' => ($cert[$id] ?? 0) - ($cos[$id] ?? 0), 'pct' => tec_rent_pct(($cert[$id] ?? 0) - ($cos[$id] ?? 0), $cert[$id] ?? 0),
                'certificado_acum' => $certAcum[$id] ?? 0, 'coste_acum' => $real, 'desviacion_pct' => $pct, 'desviacion_estado' => $estadoDesv,
                'progreso' => (float) ($o['progreso_pct'] ?? 0),
            ];
        }
    } catch (Throwable $e) {
        error_log('[huerta_erp] rentabilidad obras: ' . $e->getMessage());
    }
    return $cache[$k] = ['obras' => $obras, 'disponible' => true];
}

/** Rentabilidad por técnico (producción, coste desglosado, margen). Ordenada por margen desc. */
function tec_rent_por_tecnico(PDO $pdo, string $desde, string $hasta): array
{
    $ing = tec_rent_ingresos_tecnicos($pdo, $desde, $hasta);
    $cos = tec_rent_costes_tecnicos($pdo, $desde, $hasta)['tecnicos'];
    $out = [];
    foreach ($cos as $id => $c) {
        $i = $ing[$id] ?? null;
        $prod = (int) ($i['fibra'] ?? 0) + (int) ($i['reformas'] ?? 0);
        if ($prod === 0 && $c['total'] === 0) {
            continue;
        }
        $out[] = $c + [
            'produccion' => $prod, 'fibra' => (int) ($i['fibra'] ?? 0), 'reformas' => (int) ($i['reformas'] ?? 0),
            'puntos' => round((float) ($i['puntos'] ?? 0), 1), 'lineas' => (int) ($i['lineas_fibra'] ?? 0) + (int) ($i['ordenes_reformas'] ?? 0),
            'coste' => $c['total'], 'margen' => $prod - $c['total'], 'pct' => tec_rent_pct($prod - $c['total'], $prod),
        ];
    }
    usort($out, static fn($a, $b) => $b['margen'] <=> $a['margen']);
    return $out;
}

/**
 * Rentabilidad por cliente/operadora. Filas: una por operadora (fibra + reformas/averías), una
 * «Reformas-obras» agregada con sub-filas por cliente del fork (nivel 1) y «Sin imputar».
 * Cada fila: {clave,nombre,tipo,nivel,facturacion,costes,margen,pct,color}
 */
function tec_rent_por_cliente(PDO $pdo, string $desde, string $hasta): array
{
    $ops = tec_operadoras($pdo, false);
    $ing = tec_rent_ingresos_tecnicos($pdo, $desde, $hasta);
    $cos = tec_rent_costes_tecnicos($pdo, $desde, $hasta);
    $fact = [];
    $coste = [];
    $sinImputar = (int) $cos['sin_asignar']['total'];
    foreach ($cos['tecnicos'] as $tid => $c) {
        $i = $ing[$tid] ?? null;
        $indirecto = $c['total'] - $c['partidas'];
        $totalIng = $i ? array_sum($i['por_operadora']) : 0;
        if ($i) {
            foreach ($i['por_operadora'] as $op => $imp) {
                $fact[$op] = ($fact[$op] ?? 0) + $imp;
            }
            foreach ($i['partidas_operadora'] as $op => $p) {
                $coste[$op] = ($coste[$op] ?? 0) + $p;
            }
        }
        if ($totalIng > 0) {
            foreach ($i['por_operadora'] as $op => $imp) {
                $coste[$op] = ($coste[$op] ?? 0) + (int) round($indirecto * $imp / $totalIng);
            }
        } else {
            $sinImputar += $indirecto + $c['partidas'];
        }
    }
    // Ingresos de órdenes sin técnico (o de técnicos borrados): facturación y partidas directas.
    foreach ($ing as $tid => $i) {
        if (isset($cos['tecnicos'][$tid])) {
            continue;
        }
        foreach ($i['por_operadora'] as $op => $imp) {
            $fact[$op] = ($fact[$op] ?? 0) + $imp;
        }
        foreach ($i['partidas_operadora'] as $op => $p) {
            $coste[$op] = ($coste[$op] ?? 0) + $p;
        }
    }
    $out = [];
    foreach ($ops as $id => $o) {
        if (!isset($fact[$id]) && !isset($coste[$id])) {
            continue;
        }
        $f = $fact[$id] ?? 0;
        $c = $coste[$id] ?? 0;
        $out[] = ['clave' => 'op-' . $id, 'nombre' => (string) $o['nombre'], 'tipo' => 'operadora', 'nivel' => 0, 'color' => (string) ($o['color'] ?? ''), 'facturacion' => $f, 'costes' => $c, 'margen' => $f - $c, 'pct' => tec_rent_pct($f - $c, $f)];
    }
    if (isset($fact[0]) || isset($coste[0])) {
        $f = $fact[0] ?? 0;
        $c = $coste[0] ?? 0;
        $out[] = ['clave' => 'op-0', 'nombre' => 'Sin operadora', 'tipo' => 'operadora', 'nivel' => 0, 'color' => '', 'facturacion' => $f, 'costes' => $c, 'margen' => $f - $c, 'pct' => tec_rent_pct($f - $c, $f)];
    }
    usort($out, static fn($a, $b) => $b['facturacion'] <=> $a['facturacion']);
    $obras = tec_rent_obras_datos($pdo, $desde, $hasta)['obras'];
    $porCli = [];
    foreach ($obras as $o) {
        if ($o['certificado'] === 0 && $o['coste'] === 0) {
            continue;
        }
        $k = $o['client_id'];
        $porCli[$k] = $porCli[$k] ?? ['nombre' => $o['cliente'], 'f' => 0, 'c' => 0];
        $porCli[$k]['f'] += $o['certificado'];
        $porCli[$k]['c'] += $o['coste'];
    }
    if ($porCli !== []) {
        $tf = array_sum(array_column($porCli, 'f'));
        $tc = array_sum(array_column($porCli, 'c'));
        $out[] = ['clave' => 'obras', 'nombre' => 'Reformas-obras', 'tipo' => 'obras', 'nivel' => 0, 'color' => '#7c3aed', 'facturacion' => $tf, 'costes' => $tc, 'margen' => $tf - $tc, 'pct' => tec_rent_pct($tf - $tc, $tf)];
        uasort($porCli, static fn($a, $b) => $b['f'] <=> $a['f']);
        foreach ($porCli as $cid => $p) {
            $out[] = ['clave' => 'cli-' . $cid, 'nombre' => $p['nombre'], 'tipo' => 'obra_cliente', 'nivel' => 1, 'color' => '', 'facturacion' => $p['f'], 'costes' => $p['c'], 'margen' => $p['f'] - $p['c'], 'pct' => tec_rent_pct($p['f'] - $p['c'], $p['f'])];
        }
    }
    if ($sinImputar !== 0) {
        $out[] = ['clave' => 'sin', 'nombre' => 'Sin imputar (técnicos sin producción y flota sin técnico)', 'tipo' => 'sin_imputar', 'nivel' => 0, 'color' => '', 'facturacion' => 0, 'costes' => $sinImputar, 'margen' => -$sinImputar, 'pct' => null];
    }
    return $out;
}

/** Por actividad: fibra (códigos MOI… de producción validada) y reformas (por actividad o gremio). {linea,codigo,descripcion,n,importe,puntos,coste} */
function tec_rent_por_actividad(PDO $pdo, string $desde, string $hasta): array
{
    $out = [];
    $st = $pdo->prepare("SELECT a.id, a.codigo, a.descripcion, a.grupo, SUM(p.cantidad) AS n, SUM(p.importe_cents) AS imp, SUM(p.puntos) AS pts, SUM(p.pago_tecnico_cents) AS pago
        FROM tec_produccion p JOIN tec_actividades a ON a.id = p.actividad_id
        WHERE p.estado = 'validado' AND p.fecha BETWEEN :d1 AND :d2 AND a.linea <> 'reformas'
        GROUP BY a.id, a.codigo, a.descripcion, a.grupo ORDER BY SUM(p.importe_cents) DESC");
    $st->execute([':d1' => $desde, ':d2' => $hasta]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[] = ['linea' => 'fibra', 'codigo' => (string) $r['codigo'], 'descripcion' => (string) $r['descripcion'], 'grupo' => (string) $r['grupo'],
            'n' => round((float) $r['n'], 2), 'importe' => (int) $r['imp'], 'puntos' => round((float) $r['pts'], 1), 'coste' => (int) $r['pago'],
            'medio' => (float) $r['n'] > 0 ? (int) round((int) $r['imp'] / (float) $r['n']) : 0];
    }
    $acts = tec_actividades($pdo, '', false);
    $gremios = tec_gremios();
    $ref = [];
    foreach (tec_rent_ordenes_reformas($pdo, $desde, $hasta) as $o) {
        $aid = (int) $o['actividad_id'];
        if ($aid > 0 && isset($acts[$aid])) {
            $k = 'a' . $aid;
            $cod = (string) $acts[$aid]['codigo'];
            $des = (string) $acts[$aid]['descripcion'];
        } else {
            $g = (string) ($o['gremio'] ?? '');
            $k = 'g' . $g;
            $cod = $g !== '' ? mb_strtoupper(mb_substr($g, 0, 4)) : 'REF';
            $des = $g !== '' ? 'Reformas · ' . ($gremios[$g] ?? $g) : 'Reformas · sin clasificar';
        }
        $ref[$k] = $ref[$k] ?? ['linea' => 'reformas', 'codigo' => $cod, 'descripcion' => $des, 'grupo' => 'reformas', 'n' => 0, 'importe' => 0, 'puntos' => 0.0, 'coste' => 0, 'medio' => 0];
        $ref[$k]['n']++;
        $ref[$k]['importe'] += (int) $o['importe_total_cents'];
        $ref[$k]['coste'] += (int) $o['coste_partidas'];
    }
    foreach ($ref as $k => $r) {
        $ref[$k]['medio'] = $r['n'] > 0 ? (int) round($r['importe'] / $r['n']) : 0;
    }
    usort($ref, static fn($a, $b) => $b['importe'] <=> $a['importe']);
    return array_merge($out, $ref);
}

function tec_rent_por_obra(PDO $pdo, string $desde, string $hasta): array
{
    return tec_rent_obras_datos($pdo, $desde, $hasta)['obras'];
}

/** Totales del periodo: ingresos y costes por naturaleza, margen y %. */
function tec_rent_resumen(PDO $pdo, string $desde, string $hasta): array
{
    $ing = tec_rent_ingresos_tecnicos($pdo, $desde, $hasta);
    $cos = tec_rent_costes_tecnicos($pdo, $desde, $hasta);
    $obras = tec_rent_obras_datos($pdo, $desde, $hasta)['obras'];
    $i = ['fibra' => 0, 'reformas' => 0, 'obras' => 0];
    foreach ($ing as $r) {
        $i['fibra'] += $r['fibra'];
        $i['reformas'] += $r['reformas'];
    }
    $c = ['mano_obra' => 0, 'combustible' => 0, 'renting' => 0, 'gastos' => 0, 'material' => 0, 'partidas' => 0, 'obras' => 0];
    foreach ($cos['tecnicos'] as $t) {
        foreach (['mano_obra', 'combustible', 'renting', 'gastos', 'material', 'partidas'] as $k) {
            $c[$k] += $t[$k];
        }
    }
    foreach (['combustible', 'renting', 'gastos', 'material'] as $k) {
        $c[$k] += (int) $cos['sin_asignar'][$k];
    }
    // Partidas de órdenes sin técnico (o de técnicos borrados): no pasan por el reparto por técnico.
    foreach ($ing as $tid => $r) {
        if (!isset($cos['tecnicos'][$tid])) {
            $c['partidas'] += $r['partidas'];
        }
    }
    foreach ($obras as $o) {
        $i['obras'] += $o['certificado'];
        $c['obras'] += $o['coste'];
    }
    $i['total'] = $i['fibra'] + $i['reformas'] + $i['obras'];
    $c['total'] = $c['mano_obra'] + $c['combustible'] + $c['renting'] + $c['gastos'] + $c['material'] + $c['partidas'] + $c['obras'];
    return ['ingresos' => $i, 'costes' => $c, 'margen' => $i['total'] - $c['total'], 'pct' => tec_rent_pct($i['total'] - $c['total'], $i['total']),
        'nominas' => tec_rent_nominas($pdo, $desde, $hasta) !== null];
}

/** Evolución de $n meses terminando en $hastaMes (Y-m). */
function tec_rent_por_mes(PDO $pdo, string $hastaMes, int $n = 12): array
{
    $n = max(1, min(36, $n));
    $fin = new DateTimeImmutable(tec_periodo($hastaMes) . '-01', tec_tz());
    $nombres = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $out = [];
    for ($k = $n - 1; $k >= 0; $k--) {
        $m = $fin->modify('-' . $k . ' months')->format('Y-m');
        [$d1, $d2] = tec_periodo_rango($m);
        $r = tec_rent_resumen($pdo, $d1, $d2);
        $out[] = ['mes' => $m, 'etiqueta' => $nombres[(int) substr($m, 5, 2)] . ' ' . substr($m, 2, 2), 'ingresos' => $r['ingresos']['total'], 'costes' => $r['costes']['total'], 'margen' => $r['margen'], 'pct' => $r['pct'],
            'fibra' => $r['ingresos']['fibra'], 'reformas' => $r['ingresos']['reformas'], 'obras' => $r['ingresos']['obras']];
    }
    return $out;
}
