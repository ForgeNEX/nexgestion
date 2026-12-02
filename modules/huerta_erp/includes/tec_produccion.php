<?php
/**
 * Dominio de PRODUCCIÓN y PUNTOS + CONCILIACIÓN con la operadora (Fase 2).
 * Lo usan las vistas tec_produccion / tec_conciliacion y sus acciones; el dashboard de
 * rentabilidad y "Mi jornada" pueden reutilizarlo. Todo SQL portable SQLite/MySQL, un
 * placeholder por aparición, fechas calculadas en PHP. Estados que "cuentan" como
 * producción: pendiente + validado (rechazado nunca suma).
 *
 * ── Firmas públicas ───────────────────────────────────────────────────────────────
 * Filtros ($f): ['desde'=>Y-m-d, 'hasta'=>Y-m-d, 'tecnico_id'=>int, 'operadora_id'=>int (-1 = sin operadora),
 *                'estado'=>pendiente|validado|rechazado|'' (''= pendiente+validado; 'todos' = los tres),
 *                'origen'=>string, 'actividad_id'=>int, 'q'=>texto ID orden]
 *
 * tec_prod_filtros(array $src, ?string $periodoDefecto = null): array         normaliza $_GET → $f (periodo YYYY-MM → desde/hasta)
 * tec_prod_where(array $f, array &$p, string $a = 'p'): string                cláusula "WHERE …" con placeholders únicos
 * tec_prod_listado(PDO, array $f, int $limit = 100, int $offset = 0): array   ['filas'=>[…join actividad/técnico/operadora…], 'total'=>int, 'totales'=>[lineas,cantidad,puntos,importe_cents,pago_cents,pendientes]]
 * tec_prod_resumen_tecnicos(PDO, array $f): array                             [tecnico_id => [tecnico, nombre, trabajos, lineas, dias, cantidad, puntos, importe_cents, pago_cents, pendientes, objetivo_dia, objetivo_total, cumplimiento_pct, puntos_dia, ranking]] ordenado por puntos desc
 * tec_prod_resumen_dias(PDO, array $f): array                                 ['dias'=>[Y-m-d…], 'matriz'=>[tecnico_id=>[fecha=>['puntos','lineas']]], 'total_dia'=>[fecha=>puntos]]
 * tec_prod_resumen_actividades(PDO, array $f): array                          [[actividad_id, codigo, descripcion, grupo, lineas, cantidad, puntos, importe_cents, pago_cents]…] por código MOI
 * tec_prod_objetivo_dia(PDO, array $tecnico): float                           objetivo_puntos_dia del técnico o ajuste puntos_objetivo_dia (0 = sin objetivo)
 * tec_prod_hoja_columnas(PDO): array                                          ['ALTA'=>['actividad_id'=>?int,'codigo'=>?string,'ids'=>[int…]], …] en el orden EXACTO de la hoja física + columnas extra del baremo
 * tec_prod_hoja_datos(PDO, int $tecnicoId, string $periodo): array            ['columnas'=>…, 'filas'=>[['fecha','codigo','celdas'=>[col=>cant],'estados'=>[…],'ids'=>[…]]…], 'totales'=>[col=>cant], 'sin_columna'=>[codigo=>cant]]
 * tec_prod_hoja_guardar(PDO, int $tecnicoId, string $fecha, string $codigo, array $celdas, string $fechaOrig = '', string $codigoOrig = '', ?int $operadoraId = null): array  ['insertadas','actualizadas','eliminadas']
 * tec_prod_hoja_importar(PDO, array $filas, array $opts): array               $opts: tecnico_id?, operadora_id?, fichero → ['tecnico_id','tecnico','insertadas','duplicadas','lineas','errores'=>[…],'importacion_id']
 * tec_prod_actualizar(PDO, int $id, array $d): void                           cambia técnico/fecha/ID/actividad/cantidad/festivo/operadora/notas y recalcula snapshot
 * tec_prod_recalcular(PDO, int $id): void                                     recalcula puntos/importe/pago de una línea desde el baremo
 * tec_prod_orden_por_codigo(PDO, string $codigo): ?array                      orden tec_ordenes por codigo_externo (para enlazar orden/operadora)
 * tec_prod_periodo_normalizar(string $v): string                              "2026_08" / "08/2026" / "202608" / fecha → "2026-08" ('' si no se reconoce)
 * tec_prod_liquidacion_importar(PDO, array $filas, array $opts): array        $opts: operadora_id?, fichero, reemplazar(bool) → ['importacion_id','periodo','operadora_id','lineas','con_actividad','sin_actividad'=>[codigo=>desc],'reemplazadas']
 * tec_prod_liquidacion_mapear(PDO, string $codigo, ?int $operadoraId, int $actividadId): int   mapea código → actividad (tec_mapeo_tipos) y actualiza líneas; devuelve nº líneas
 * tec_prod_conciliacion(PDO, string $periodo, ?int $operadoraId): array       ['filas'=>[…], 'kpis'=>[…], 'sin_actividad'=>[…], 'detalle'=>[actividad_id=>[tecnico_id=>['n','cantidad','validado','ids'=>[…]]]]]
 * tec_prod_liquidacion_periodos(PDO): array                                   periodos YYYY-MM con liquidación importada (desc)
 * tec_prod_importaciones(PDO, string $tipo = 'liquidacion', int $limit = 50): array
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_import.php';

if (defined('TEC_PRODUCCION_LOADED')) {
    return;
}
define('TEC_PRODUCCION_LOADED', 1);

/** Columnas de la hoja física "PRODUCCION ORANGE", en su orden exacto. */
const TEC_PROD_HOJA_COLUMNAS = ['ALTA', 'ALTA 80', 'MONT', 'POSTE 20-60', 'POSTE 80-220', 'POSTE 400', 'POSTE MONT', 'AVERIA POSTE',
    'REP WIFI', 'DECO EQUIPO', 'AVERIA', 'POST VENTA', 'AVERIA GUARDIA SAB', 'AVERIA GUARDIA DOM'];

/* ───────────────────────── Filtros ───────────────────────── */

function tec_prod_filtros(array $src, ?string $periodoDefecto = null): array
{
    $desde = tec_date((string) ($src['desde'] ?? ''));
    $hasta = tec_date((string) ($src['hasta'] ?? ''));
    $periodo = '';
    if ($desde === '' || $hasta === '') {
        $periodo = tec_periodo((string) ($src['periodo'] ?? ($periodoDefecto ?? '')));
        [$desde, $hasta] = tec_periodo_rango($periodo);
    } elseif ($desde > $hasta) {
        [$desde, $hasta] = [$hasta, $desde];
    }
    $estado = (string) ($src['estado'] ?? '');
    if (!in_array($estado, ['', 'todos', 'pendiente', 'validado', 'rechazado'], true)) {
        $estado = '';
    }
    $origen = (string) ($src['origen'] ?? '');
    return [
        'periodo' => $periodo !== '' ? $periodo : substr($desde, 0, 7),
        'desde' => $desde,
        'hasta' => $hasta,
        'tecnico_id' => max(0, (int) ($src['tecnico_id'] ?? 0)),
        'operadora_id' => (int) ($src['operadora_id'] ?? 0),
        'estado' => $estado,
        'origen' => array_key_exists($origen, tec_origenes()) ? $origen : '',
        'actividad_id' => max(0, (int) ($src['actividad_id'] ?? 0)),
        'q' => mb_substr(trim((string) ($src['q'] ?? '')), 0, 80),
    ];
}

function tec_prod_where(array $f, array &$p, string $a = 'p'): string
{
    $w = [];
    $i = count($p);
    $ph = static function (mixed $v) use (&$p, &$i): string {
        $k = ':f' . $i++;
        $p[$k] = $v;
        return $k;
    };
    if (($f['desde'] ?? '') !== '') {
        $w[] = "$a.fecha >= " . $ph($f['desde']);
    }
    if (($f['hasta'] ?? '') !== '') {
        $w[] = "$a.fecha <= " . $ph($f['hasta']);
    }
    if ((int) ($f['tecnico_id'] ?? 0) > 0) {
        $w[] = "$a.tecnico_id = " . $ph((int) $f['tecnico_id']);
    }
    $op = (int) ($f['operadora_id'] ?? 0);
    if ($op > 0) {
        $w[] = "$a.operadora_id = " . $ph($op);
    } elseif ($op === -1) {
        $w[] = "$a.operadora_id IS NULL";
    }
    $estado = (string) ($f['estado'] ?? '');
    if ($estado === '') {
        $w[] = "$a.estado IN (" . $ph('pendiente') . ', ' . $ph('validado') . ')';
    } elseif ($estado !== 'todos') {
        $w[] = "$a.estado = " . $ph($estado);
    }
    if (($f['origen'] ?? '') !== '') {
        $w[] = "$a.origen = " . $ph($f['origen']);
    }
    if ((int) ($f['actividad_id'] ?? 0) > 0) {
        $w[] = "$a.actividad_id = " . $ph((int) $f['actividad_id']);
    }
    if (($f['q'] ?? '') !== '') {
        $w[] = "UPPER($a.codigo_orden) LIKE " . $ph('%' . mb_strtoupper((string) $f['q']) . '%');
    }
    return $w ? ' WHERE ' . implode(' AND ', $w) : '';
}

/* ───────────────────────── Listado ───────────────────────── */

function tec_prod_listado(PDO $pdo, array $f, int $limit = 100, int $offset = 0): array
{
    $p = [];
    $where = tec_prod_where($f, $p);
    $tot = $pdo->prepare('SELECT COUNT(*) AS lineas, COALESCE(SUM(p.cantidad),0) AS cantidad, COALESCE(SUM(p.puntos),0) AS puntos,
        COALESCE(SUM(p.importe_cents),0) AS importe_cents, COALESCE(SUM(p.pago_tecnico_cents),0) AS pago_cents,
        COALESCE(SUM(CASE WHEN p.estado = \'pendiente\' THEN 1 ELSE 0 END),0) AS pendientes FROM tec_produccion p' . $where);
    $tot->execute($p);
    $totales = $tot->fetch(PDO::FETCH_ASSOC) ?: [];
    $limit = max(1, min(100000, $limit));
    $offset = max(0, $offset);
    $st = $pdo->prepare('SELECT p.*, a.codigo AS act_codigo, a.descripcion AS act_descripcion, a.columna_hoja AS act_columna,
            t.nombre AS tec_nombre, t.apellidos AS tec_apellidos, o.nombre AS operadora_nombre
        FROM tec_produccion p
        LEFT JOIN tec_actividades a ON a.id = p.actividad_id
        LEFT JOIN tec_tecnicos t ON t.id = p.tecnico_id
        LEFT JOIN tec_operadoras o ON o.id = p.operadora_id' . $where . '
        ORDER BY p.fecha DESC, p.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset);
    $st->execute($p);
    return ['filas' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => (int) ($totales['lineas'] ?? 0), 'totales' => $totales];
}

/* ───────────────────────── Resúmenes ───────────────────────── */

function tec_prod_objetivo_dia(PDO $pdo, array $tecnico): float
{
    $o = (float) ($tecnico['objetivo_puntos_dia'] ?? 0);
    return $o > 0 ? $o : max(0.0, tec_num(tec_ajuste($pdo, 'puntos_objetivo_dia', '0')));
}

function tec_prod_resumen_tecnicos(PDO $pdo, array $f): array
{
    $p = [];
    $where = tec_prod_where($f, $p);
    $st = $pdo->prepare('SELECT p.tecnico_id, COUNT(*) AS lineas, COUNT(DISTINCT p.codigo_orden) AS ordenes,
            COALESCE(SUM(CASE WHEN p.codigo_orden IS NULL THEN 1 ELSE 0 END),0) AS sin_id, COUNT(DISTINCT p.fecha) AS dias,
            COALESCE(SUM(p.cantidad),0) AS cantidad, COALESCE(SUM(p.puntos),0) AS puntos, COALESCE(SUM(p.importe_cents),0) AS importe_cents,
            COALESCE(SUM(p.pago_tecnico_cents),0) AS pago_cents, COALESCE(SUM(CASE WHEN p.estado = \'pendiente\' THEN 1 ELSE 0 END),0) AS pendientes
        FROM tec_produccion p' . $where . ' GROUP BY p.tecnico_id');
    $st->execute($p);
    $tecs = tec_tecnicos($pdo, false);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $id = (int) $r['tecnico_id'];
        $t = $tecs[$id] ?? ['id' => $id, 'nombre' => 'Técnico #' . $id, 'modalidad_pago' => 'fijo'];
        $obj = tec_prod_objetivo_dia($pdo, $t);
        $dias = (int) $r['dias'];
        $pts = round((float) $r['puntos'], 2);
        $out[$id] = [
            'tecnico_id' => $id,
            'tecnico' => $t,
            'nombre' => tec_tecnico_nombre($t),
            'trabajos' => (int) $r['ordenes'] + (int) $r['sin_id'],
            'lineas' => (int) $r['lineas'],
            'dias' => $dias,
            'cantidad' => (float) $r['cantidad'],
            'puntos' => $pts,
            'importe_cents' => (int) $r['importe_cents'],
            'pago_cents' => (int) $r['pago_cents'],
            'pendientes' => (int) $r['pendientes'],
            'objetivo_dia' => $obj,
            'objetivo_total' => round($obj * $dias, 2),
            'puntos_dia' => $dias > 0 ? round($pts / $dias, 2) : 0.0,
            'cumplimiento_pct' => $obj > 0 && $dias > 0 ? round($pts / ($obj * $dias) * 100, 1) : null,
        ];
    }
    uasort($out, static fn($a, $b) => $b['puntos'] <=> $a['puntos'] ?: strcmp($a['nombre'], $b['nombre']));
    $n = 0;
    foreach ($out as &$r) {
        $r['ranking'] = ++$n;
    }
    unset($r);
    return $out;
}

function tec_prod_resumen_dias(PDO $pdo, array $f): array
{
    $p = [];
    $where = tec_prod_where($f, $p);
    $st = $pdo->prepare('SELECT p.tecnico_id, p.fecha, COUNT(*) AS lineas, COALESCE(SUM(p.puntos),0) AS puntos
        FROM tec_produccion p' . $where . ' GROUP BY p.tecnico_id, p.fecha');
    $st->execute($p);
    $dias = [];
    $d = new DateTimeImmutable((string) $f['desde'], tec_tz());
    $fin = (string) $f['hasta'];
    for ($i = 0; $i < 400 && $d->format('Y-m-d') <= $fin; $i++) {
        $dias[] = $d->format('Y-m-d');
        $d = $d->modify('+1 day');
    }
    $matriz = [];
    $total = array_fill_keys($dias, 0.0);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $fe = substr((string) $r['fecha'], 0, 10);
        $matriz[(int) $r['tecnico_id']][$fe] = ['puntos' => round((float) $r['puntos'], 2), 'lineas' => (int) $r['lineas']];
        $total[$fe] = round(($total[$fe] ?? 0) + (float) $r['puntos'], 2);
    }
    return ['dias' => $dias, 'matriz' => $matriz, 'total_dia' => $total];
}

function tec_prod_resumen_actividades(PDO $pdo, array $f): array
{
    $p = [];
    $where = tec_prod_where($f, $p);
    $st = $pdo->prepare('SELECT p.actividad_id, COUNT(*) AS lineas, COALESCE(SUM(p.cantidad),0) AS cantidad, COALESCE(SUM(p.puntos),0) AS puntos,
            COALESCE(SUM(p.importe_cents),0) AS importe_cents, COALESCE(SUM(p.pago_tecnico_cents),0) AS pago_cents
        FROM tec_produccion p' . $where . ' GROUP BY p.actividad_id');
    $st->execute($p);
    $acts = tec_actividades($pdo, '', false);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $a = $acts[(int) $r['actividad_id']] ?? null;
        $out[] = [
            'actividad_id' => (int) $r['actividad_id'],
            'codigo' => (string) ($a['codigo'] ?? '?'),
            'descripcion' => (string) ($a['descripcion'] ?? 'Actividad eliminada'),
            'grupo' => (string) ($a['grupo'] ?? ''),
            'columna_hoja' => (string) ($a['columna_hoja'] ?? ''),
            'orden' => (int) ($a['orden'] ?? 9999),
            'lineas' => (int) $r['lineas'],
            'cantidad' => (float) $r['cantidad'],
            'puntos' => round((float) $r['puntos'], 2),
            'importe_cents' => (int) $r['importe_cents'],
            'pago_cents' => (int) $r['pago_cents'],
        ];
    }
    usort($out, static fn($a, $b) => $a['orden'] <=> $b['orden'] ?: strcmp($a['codigo'], $b['codigo']));
    return $out;
}

/* ───────────────────────── Líneas: alta/edición/snapshot ───────────────────────── */

function tec_prod_orden_por_codigo(PDO $pdo, string $codigo): ?array
{
    $codigo = trim($codigo);
    if ($codigo === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT id, operadora_id, tecnico_id, actividad_id, fecha FROM tec_ordenes WHERE codigo_externo = :c ORDER BY id DESC LIMIT 1');
    $st->execute([':c' => $codigo]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function tec_prod_recalcular(PDO $pdo, int $id): void
{
    $st = $pdo->prepare('SELECT p.cantidad, p.festivo, a.puntos, a.precio_cents, a.precio_festivo_cents, a.pago_tecnico_cents
        FROM tec_produccion p JOIN tec_actividades a ON a.id = p.actividad_id WHERE p.id = :id');
    $st->execute([':id' => $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) {
        return;
    }
    $cant = (float) $r['cantidad'];
    $precio = (int) $r['festivo'] === 1 && (int) $r['precio_festivo_cents'] > 0 ? (int) $r['precio_festivo_cents'] : (int) $r['precio_cents'];
    $pdo->prepare('UPDATE tec_produccion SET puntos = :pts, importe_cents = :imp, pago_tecnico_cents = :pago, updated_at = :u WHERE id = :id')
        ->execute([':pts' => round((float) $r['puntos'] * $cant, 2), ':imp' => (int) round($precio * $cant),
            ':pago' => (int) round((int) $r['pago_tecnico_cents'] * $cant), ':u' => tec_now(), ':id' => $id]);
}

/**
 * Actualiza una línea. $d admite tecnico_id, fecha, codigo_orden, actividad_id, cantidad, festivo, operadora_id, notas.
 * Si cambia lo que se factura (actividad/cantidad/festivo) una línea validada vuelve a pendiente.
 */
function tec_prod_actualizar(PDO $pdo, int $id, array $d): void
{
    $st = $pdo->prepare('SELECT * FROM tec_produccion WHERE id = :id');
    $st->execute([':id' => $id]);
    $prev = $st->fetch(PDO::FETCH_ASSOC);
    if (!$prev) {
        throw new InvalidArgumentException('La línea de producción no existe.');
    }
    $sets = [];
    $p = [':id' => $id, ':upd' => tec_now()];
    $i = 0;
    $cambiaImporte = false;
    foreach (['tecnico_id', 'fecha', 'codigo_orden', 'actividad_id', 'cantidad', 'festivo', 'operadora_id', 'notas'] as $c) {
        if (!array_key_exists($c, $d)) {
            continue;
        }
        $v = $d[$c];
        if ($c === 'fecha') {
            $v = tec_date((string) $v);
            if ($v === '') {
                throw new InvalidArgumentException('Fecha no válida.');
            }
        } elseif (in_array($c, ['tecnico_id', 'actividad_id'], true)) {
            $v = (int) $v;
            if ($v <= 0) {
                throw new InvalidArgumentException('Técnico y tipo de trabajo son obligatorios.');
            }
        } elseif ($c === 'operadora_id') {
            $v = (int) $v > 0 ? (int) $v : null;
        } elseif ($c === 'cantidad') {
            $v = (float) $v;
            if ($v <= 0) {
                throw new InvalidArgumentException('La cantidad debe ser mayor que cero.');
            }
        } elseif ($c === 'festivo') {
            $v = !empty($v) ? 1 : 0;
        } else {
            $v = trim((string) $v) === '' ? null : mb_substr(trim((string) $v), 0, $c === 'notas' ? 1000 : 80);
        }
        if ((string) ($prev[$c] ?? '') === (string) ($v ?? '') || (in_array($c, ['cantidad'], true) && abs((float) $prev[$c] - (float) $v) < 0.0001)) {
            continue;
        }
        if (in_array($c, ['actividad_id', 'cantidad', 'festivo'], true)) {
            $cambiaImporte = true;
        }
        $sets[] = "$c = :v$i";
        $p[":v$i"] = $v;
        $i++;
    }
    if ($sets === []) {
        return;
    }
    if ($cambiaImporte && (string) $prev['estado'] === 'validado') {
        $sets[] = "estado = :v$i";
        $p[":v$i"] = 'pendiente';
    }
    $pdo->prepare('UPDATE tec_produccion SET ' . implode(', ', $sets) . ', updated_at = :upd WHERE id = :id')->execute($p);
    if ($cambiaImporte) {
        tec_prod_recalcular($pdo, $id);
    }
}

/* ───────────────────────── Hoja "PRODUCCION ORANGE" ───────────────────────── */

function tec_prod_hoja_columnas(PDO $pdo): array
{
    $cols = [];
    foreach (TEC_PROD_HOJA_COLUMNAS as $c) {
        $cols[$c] = ['actividad_id' => null, 'codigo' => null, 'ids' => []];
    }
    foreach (tec_actividades($pdo, '', false) as $a) {
        $c = mb_strtoupper(trim((string) ($a['columna_hoja'] ?? '')));
        if ($c === '') {
            continue;
        }
        $cols[$c] ??= ['actividad_id' => null, 'codigo' => null, 'ids' => []];
        $cols[$c]['ids'][] = (int) $a['id'];
        if ($cols[$c]['actividad_id'] === null && (int) $a['activo'] === 1) {
            $cols[$c]['actividad_id'] = (int) $a['id'];
            $cols[$c]['codigo'] = (string) $a['codigo'];
        }
    }
    return $cols;
}

function tec_prod_hoja_datos(PDO $pdo, int $tecnicoId, string $periodo): array
{
    $cols = tec_prod_hoja_columnas($pdo);
    $colDeAct = [];
    foreach ($cols as $c => $def) {
        foreach ($def['ids'] as $aid) {
            $colDeAct[$aid] = $c;
        }
    }
    [$desde, $hasta] = tec_periodo_rango($periodo);
    $st = $pdo->prepare('SELECT p.id, p.fecha, p.codigo_orden, p.actividad_id, p.cantidad, p.estado, a.codigo AS act_codigo
        FROM tec_produccion p LEFT JOIN tec_actividades a ON a.id = p.actividad_id
        WHERE p.tecnico_id = :t AND p.fecha >= :d AND p.fecha <= :h AND p.estado <> :r ORDER BY p.fecha, p.id');
    $st->execute([':t' => $tecnicoId, ':d' => $desde, ':h' => $hasta, ':r' => 'rechazado']);
    $filas = [];
    $totales = array_fill_keys(array_keys($cols), 0.0);
    $sinColumna = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $col = $colDeAct[(int) $r['actividad_id']] ?? null;
        $cant = (float) $r['cantidad'];
        if ($col === null) {
            $k = (string) ($r['act_codigo'] ?? '?');
            $sinColumna[$k] = ($sinColumna[$k] ?? 0) + $cant;
            continue;
        }
        $fecha = substr((string) $r['fecha'], 0, 10);
        $cod = (string) ($r['codigo_orden'] ?? '');
        $k = $fecha . '|' . $cod;
        $filas[$k] ??= ['fecha' => $fecha, 'codigo' => $cod, 'celdas' => [], 'estados' => [], 'ids' => []];
        $filas[$k]['celdas'][$col] = ($filas[$k]['celdas'][$col] ?? 0) + $cant;
        $filas[$k]['estados'][(string) $r['estado']] = true;
        $filas[$k]['ids'][] = (int) $r['id'];
        $totales[$col] += $cant;
    }
    ksort($sinColumna);
    return ['columnas' => $cols, 'filas' => array_values($filas), 'totales' => $totales, 'sin_columna' => $sinColumna, 'desde' => $desde, 'hasta' => $hasta];
}

/**
 * Guarda una línea de la hoja (FECHA + ID) con sus cantidades por columna. Crea, ajusta o borra las
 * líneas de producción necesarias para que la hoja muestre exactamente $celdas.
 */
function tec_prod_hoja_guardar(PDO $pdo, int $tecnicoId, string $fecha, string $codigo, array $celdas, string $fechaOrig = '', string $codigoOrig = '', ?int $operadoraId = null): array
{
    $fecha = tec_date($fecha);
    $codigo = mb_substr(trim($codigo), 0, 80);
    if ($tecnicoId <= 0 || !tec_tecnico($pdo, $tecnicoId)) {
        throw new InvalidArgumentException('Selecciona el técnico de la hoja.');
    }
    if ($fecha === '') {
        throw new InvalidArgumentException('La fecha de la línea no es válida.');
    }
    if ($codigo === '') {
        throw new InvalidArgumentException('Indica el ID de la orden.');
    }
    $cols = tec_prod_hoja_columnas($pdo);
    $fechaOrig = tec_date($fechaOrig) ?: $fecha;
    $codigoOrig = trim($codigoOrig) !== '' ? trim($codigoOrig) : $codigo;
    $actCol = [];
    foreach ($cols as $c => $def) {
        foreach ($def['ids'] as $aid) {
            $actCol[$aid] = $c;
        }
    }
    $st = $pdo->prepare('SELECT id, actividad_id, cantidad, operadora_id FROM tec_produccion WHERE tecnico_id = :t AND fecha = :f AND codigo_orden = :c AND estado <> :r ORDER BY id');
    $st->execute([':t' => $tecnicoId, ':f' => $fechaOrig, ':c' => $codigoOrig, ':r' => 'rechazado']);
    $porCol = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $c = $actCol[(int) $r['actividad_id']] ?? null;
        if ($c !== null) {
            $porCol[$c][] = $r;
        }
    }
    $orden = tec_prod_orden_por_codigo($pdo, $codigo);
    $op = $operadoraId ?: ($orden ? (int) $orden['operadora_id'] : null);
    $res = ['insertadas' => 0, 'actualizadas' => 0, 'eliminadas' => 0];
    $del = $pdo->prepare('DELETE FROM tec_produccion WHERE id = :id');
    foreach ($cols as $c => $def) {
        $q = max(0.0, tec_num($celdas[$c] ?? 0));
        $filas = $porCol[$c] ?? [];
        foreach ($filas as $r) {
            if ($fecha !== $fechaOrig || $codigo !== $codigoOrig) {
                tec_prod_actualizar($pdo, (int) $r['id'], ['fecha' => $fecha, 'codigo_orden' => $codigo]);
            }
        }
        if ($q <= 0) {
            foreach ($filas as $r) {
                $del->execute([':id' => (int) $r['id']]);
                $res['eliminadas']++;
            }
            continue;
        }
        if ($filas === []) {
            if ($def['actividad_id'] === null) {
                throw new InvalidArgumentException('La columna «' . $c . '» no tiene actividad en el baremo (Ajustes → Baremo → columna de la hoja).');
            }
            tec_produccion_insertar($pdo, [
                'tecnico_id' => $tecnicoId, 'fecha' => $fecha, 'actividad_id' => $def['actividad_id'], 'operadora_id' => $op,
                'orden_id' => $orden ? (int) $orden['id'] : null, 'codigo_orden' => $codigo, 'cantidad' => $q,
                'festivo' => tec_es_festivo($fecha) ? 1 : 0, 'origen' => 'manual', 'estado' => 'pendiente',
            ]);
            $res['insertadas']++;
            continue;
        }
        $suma = array_sum(array_map(static fn($r) => (float) $r['cantidad'], $filas));
        if (abs($suma - $q) < 0.0001) {
            continue;
        }
        $primera = array_shift($filas);
        tec_prod_actualizar($pdo, (int) $primera['id'], ['cantidad' => $q]);
        $res['actualizadas']++;
        foreach ($filas as $r) {
            $del->execute([':id' => (int) $r['id']]);
            $res['eliminadas']++;
        }
    }
    return $res;
}

/** Cantidad de una celda de la hoja: "1", "2", "1,5", "x"/"X"/"✓" (marca = 1). */
function tec_prod_celda_cantidad(string $v): float
{
    $v = trim($v);
    if ($v === '') {
        return 0.0;
    }
    if (preg_match('/^(x|✓|✔|si|sí)$/iu', $v)) {
        return 1.0;
    }
    return max(0.0, tec_num($v));
}

/** Fecha de la hoja: d/m/Y, d/m/y, Y-m-d, "Y-m-d H:i" (XLSX) o número de serie Excel. */
function tec_prod_fecha_hoja(string $v): string
{
    $v = trim($v);
    if ($v === '') {
        return '';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
        return tec_date(substr($v, 0, 10));
    }
    if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{2}|\d{4})$#', $v, $m)) {
        $y = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
        return checkdate((int) $m[2], (int) $m[1], $y) ? sprintf('%04d-%02d-%02d', $y, (int) $m[2], (int) $m[1]) : '';
    }
    if (preg_match('/^\d{5}(\.\d+)?$/', $v)) {
        return (new DateTimeImmutable('1899-12-30', tec_tz()))->modify('+' . (int) $v . ' days')->format('Y-m-d');
    }
    return '';
}

/** Busca un técnico por texto libre (nombre, nombre+apellidos o código). */
function tec_prod_tecnico_por_nombre(PDO $pdo, string $txt): ?array
{
    $n = tec_norm($txt);
    if ($n === '') {
        return null;
    }
    $parcial = null;
    foreach (tec_tecnicos($pdo, false) as $t) {
        $full = tec_norm(tec_tecnico_nombre($t));
        if ($n === $full || $n === tec_norm((string) ($t['codigo'] ?? '')) || $n === tec_norm((string) $t['nombre'])) {
            return $t;
        }
        if ($parcial === null && $full !== '' && (str_contains($full, $n) || str_contains($n, $full))) {
            $parcial = $t;
        }
    }
    return $parcial;
}

function tec_prod_hoja_importar(PDO $pdo, array $filas, array $opts): array
{
    [$cab, $datos] = tec_tabla_con_cabecera($filas, ['fecha', 'id']);
    // Técnico: el del formulario o el de la celda "TECNICO:" de la cabecera de la hoja.
    $tec = (int) ($opts['tecnico_id'] ?? 0) > 0 ? tec_tecnico($pdo, (int) $opts['tecnico_id']) : null;
    $nombreHoja = '';
    foreach ($filas as $f) {
        if ($f === $cab) {
            break;
        }
        foreach ($f as $i => $celda) {
            if (preg_match('/^t[eé]cnico\s*:?\s*(.*)$/iu', trim((string) $celda), $m)) {
                $nombreHoja = trim($m[1]);
                for ($j = $i + 1; $nombreHoja === '' && $j < count($f); $j++) {
                    $nombreHoja = trim((string) $f[$j]);
                }
            }
        }
    }
    if (!$tec && $nombreHoja !== '') {
        $tec = tec_prod_tecnico_por_nombre($pdo, $nombreHoja);
    }
    if (!$tec) {
        throw new InvalidArgumentException($nombreHoja !== '' ? 'No se reconoce el técnico «' . $nombreHoja . '»: elígelo en el formulario.' : 'La hoja no indica el técnico (celda TECNICO:): elígelo en el formulario.');
    }
    $cols = tec_prod_hoja_columnas($pdo);
    $idx = tec_tabla_indices($cab, ['fecha' => ['fecha'], 'id' => ['id', 'id orden', 'orden']]);
    $colIdx = [];
    $normCab = array_map(static fn($c) => tec_norm((string) $c), $cab);
    foreach ($cols as $c => $def) {
        $pos = array_search(tec_norm($c), $normCab, true);
        if ($pos !== false) {
            $colIdx[$c] = (int) $pos;
        }
    }
    if ($colIdx === []) {
        throw new InvalidArgumentException('La cabecera no tiene ninguna columna de la hoja (ALTA, MONT, POSTE…).');
    }
    $op = (int) ($opts['operadora_id'] ?? 0) ?: null;
    $dup = $pdo->prepare('SELECT COUNT(*) FROM tec_produccion WHERE tecnico_id = :t AND fecha = :f AND codigo_orden = :c AND actividad_id = :a AND estado <> :r');
    $res = ['tecnico_id' => (int) $tec['id'], 'tecnico' => tec_tecnico_nombre($tec), 'insertadas' => 0, 'duplicadas' => 0, 'lineas' => 0, 'errores' => [], 'importacion_id' => 0];
    $pdo->beginTransaction();
    try {
        foreach ($datos as $n => $f) {
            $fila = $n + 1;
            $rawFecha = tec_celda($f, $idx['fecha']);
            $codigo = mb_substr(tec_celda($f, $idx['id']), 0, 80);
            if (preg_match('/^total/i', $rawFecha) || preg_match('/^total/i', $codigo)) {
                continue;
            }
            $celdas = [];
            foreach ($colIdx as $c => $i) {
                $q = tec_prod_celda_cantidad(tec_celda($f, $i));
                if ($q > 0) {
                    $celdas[$c] = $q;
                }
            }
            if ($rawFecha === '' && $codigo === '' && $celdas === []) {
                continue;
            }
            $res['lineas']++;
            $fecha = tec_prod_fecha_hoja($rawFecha);
            if ($fecha === '') {
                $res['errores'][] = "Fila $fila: fecha no válida («{$rawFecha}»).";
                continue;
            }
            if ($codigo === '') {
                $res['errores'][] = "Fila $fila: falta el ID de la orden.";
                continue;
            }
            if ($celdas === []) {
                $res['errores'][] = "Fila $fila ($codigo): ninguna columna marcada.";
                continue;
            }
            $orden = tec_prod_orden_por_codigo($pdo, $codigo);
            foreach ($celdas as $c => $q) {
                $aid = $cols[$c]['actividad_id'];
                if ($aid === null) {
                    $res['errores'][] = "Fila $fila ($codigo): la columna $c no tiene actividad en el baremo.";
                    continue;
                }
                $dup->execute([':t' => (int) $tec['id'], ':f' => $fecha, ':c' => $codigo, ':a' => $aid, ':r' => 'rechazado']);
                if ((int) $dup->fetchColumn() > 0) {
                    $res['duplicadas']++;
                    continue;
                }
                tec_produccion_insertar($pdo, [
                    'tecnico_id' => (int) $tec['id'], 'fecha' => $fecha, 'actividad_id' => $aid,
                    'operadora_id' => $op ?: ($orden ? (int) $orden['operadora_id'] : null), 'orden_id' => $orden ? (int) $orden['id'] : null,
                    'codigo_orden' => $codigo, 'cantidad' => $q, 'festivo' => tec_es_festivo($fecha) ? 1 : 0, 'origen' => 'excel', 'estado' => 'pendiente',
                    'notas' => 'Importado de la hoja PRODUCCION ORANGE',
                ]);
                $res['insertadas']++;
            }
        }
        $pdo->prepare('INSERT INTO tec_importaciones (tipo, operadora_id, periodo, fichero, filas, filas_ok, filas_error, resumen_json, usuario_id, created_at)
            VALUES (:tipo, :op, :per, :fic, :f, :ok, :err, :res, :u, :c)')->execute([
            ':tipo' => 'hoja_produccion', ':op' => $op, ':per' => null, ':fic' => mb_substr((string) ($opts['fichero'] ?? ''), 0, 255),
            ':f' => $res['lineas'], ':ok' => $res['insertadas'], ':err' => count($res['errores']),
            ':res' => tec_json(['tecnico_id' => $res['tecnico_id'], 'duplicadas' => $res['duplicadas'], 'errores' => array_slice($res['errores'], 0, 50)]),
            ':u' => tec_user_id() ?: null, ':c' => tec_now(),
        ]);
        $res['importacion_id'] = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $res;
}

/* ───────────────────────── Liquidación de la operadora ───────────────────────── */

function tec_prod_periodo_normalizar(string $v): string
{
    $v = trim($v);
    if ($v === '') {
        return '';
    }
    if (preg_match('/^(\d{4})[_\-\/.]?(\d{1,2})$/', $v, $m) || preg_match('/^(\d{4})-(\d{2})-\d{2}/', $v, $m)) {
        [$y, $mes] = [(int) $m[1], (int) $m[2]];
    } elseif (preg_match('#^(\d{1,2})[_\-/.](\d{4})$#', $v, $m)) {
        [$y, $mes] = [(int) $m[2], (int) $m[1]];
    } elseif (preg_match('#^\d{1,2}/(\d{1,2})/(\d{4})$#', $v, $m)) {
        [$y, $mes] = [(int) $m[2], (int) $m[1]];
    } else {
        return '';
    }
    return $y >= 2000 && $y <= 2100 && $mes >= 1 && $mes <= 12 ? sprintf('%04d-%02d', $y, $mes) : '';
}

/** Operadora a partir del texto del Excel ("MasOrange", "Teleco"…) por código o nombre. */
function tec_prod_operadora_por_texto(PDO $pdo, string $txt): ?int
{
    $n = tec_norm($txt);
    if ($n === '') {
        return null;
    }
    foreach (tec_operadoras($pdo, false) as $id => $o) {
        if ($n === tec_norm((string) $o['codigo']) || $n === tec_norm((string) $o['nombre'])) {
            return (int) $id;
        }
    }
    return null;
}

function tec_prod_actividad_liquidacion(PDO $pdo, string $codigo, string $descripcion, ?int $op): ?array
{
    $a = $codigo !== '' ? tec_actividad_por_codigo($pdo, $codigo, $op) : null;
    if (!$a) {
        $id = ($codigo !== '' ? tec_actividad_por_texto($pdo, $codigo, $op) : null) ?? ($descripcion !== '' ? tec_actividad_por_texto($pdo, $descripcion, $op) : null);
        if ($id) {
            $st = $pdo->prepare('SELECT * FROM tec_actividades WHERE id = :id');
            $st->execute([':id' => $id]);
            $a = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    }
    return $a ?: null;
}

function tec_prod_liquidacion_importar(PDO $pdo, array $filas, array $opts): array
{
    [$cab, $datos] = tec_tabla_con_cabecera($filas, ['id servicio', 'cantidad']);
    $idx = tec_tabla_indices($cab, [
        'periodo' => ['periodo', 'mes'], 'operadora' => ['operadora'], 'tipo' => ['tipo mov', 'tipo movimiento', 'tipo'],
        'contrata' => ['contrata', 'empresa'], 'centro' => ['centro'], 'codigo' => ['id servicio', 'codigo servicio', 'codigo'],
        'descripcion' => ['descripcion servicio', 'descripcion'], 'cantidad' => ['cantidad'],
        'extra' => ['extra fest altas', 'extra festivo', 'extra fest', 'extra'], 'total' => ['cant total', 'cantidad total', 'total'],
    ]);
    $opForm = (int) ($opts['operadora_id'] ?? 0) ?: null;
    $lineas = [];
    $periodos = [];
    $opTexto = '';
    foreach ($datos as $f) {
        $codigo = mb_substr(tec_celda($f, $idx['codigo']), 0, 40);
        $desc = mb_substr(tec_celda($f, $idx['descripcion']), 0, 255);
        if ($codigo === '' && $desc === '') {
            continue;
        }
        $per = tec_prod_periodo_normalizar(tec_celda($f, $idx['periodo']));
        $cant = tec_num(tec_celda($f, $idx['cantidad']));
        $extra = tec_num(tec_celda($f, $idx['extra']));
        $totalTxt = tec_celda($f, $idx['total']);
        $total = $totalTxt !== '' ? tec_num($totalTxt) : $cant + $extra;
        if ($per !== '') {
            $periodos[$per] = ($periodos[$per] ?? 0) + 1;
        }
        $opTexto = $opTexto !== '' ? $opTexto : tec_celda($f, $idx['operadora']);
        $lineas[] = ['periodo' => $per, 'operadora_texto' => mb_substr(tec_celda($f, $idx['operadora']), 0, 80), 'tipo_mov' => mb_substr(tec_celda($f, $idx['tipo']), 0, 40),
            'contrata' => mb_substr(tec_celda($f, $idx['contrata']), 0, 160), 'centro' => mb_substr(tec_celda($f, $idx['centro']), 0, 120),
            'codigo' => $codigo, 'descripcion' => $desc, 'cantidad' => $cant, 'extra' => $extra, 'total' => $total];
    }
    if ($lineas === []) {
        throw new InvalidArgumentException('El fichero no tiene líneas de liquidación.');
    }
    arsort($periodos);
    $periodo = (string) (array_key_first($periodos) ?? '');
    if ($periodo === '') {
        $periodo = tec_prod_periodo_normalizar((string) ($opts['periodo'] ?? ''));
    }
    if ($periodo === '') {
        throw new InvalidArgumentException('No se reconoce el periodo de la liquidación (columna Periodo, p. ej. 2026_08).');
    }
    $op = $opForm ?? tec_prod_operadora_por_texto($pdo, $opTexto);
    $res = ['importacion_id' => 0, 'periodo' => $periodo, 'operadora_id' => $op, 'operadora_texto' => $opTexto, 'lineas' => 0, 'con_actividad' => 0,
        'sin_actividad' => [], 'reemplazadas' => 0, 'cantidad_total' => 0.0];
    $pdo->beginTransaction();
    try {
        if (!empty($opts['reemplazar'])) {
            $sel = $pdo->prepare('SELECT id FROM tec_importaciones WHERE tipo = :t AND periodo = :p AND ' . ($op ? 'operadora_id = :op' : 'operadora_id IS NULL'));
            $sel->execute($op ? [':t' => 'liquidacion', ':p' => $periodo, ':op' => $op] : [':t' => 'liquidacion', ':p' => $periodo]);
            foreach ($sel->fetchAll(PDO::FETCH_COLUMN) as $iid) {
                $res['reemplazadas']++;
                tec_prod_liquidacion_eliminar($pdo, (int) $iid);
            }
        }
        $pdo->prepare('INSERT INTO tec_importaciones (tipo, operadora_id, periodo, fichero, filas, filas_ok, filas_error, resumen_json, usuario_id, created_at)
            VALUES (:tipo, :op, :per, :fic, :f, :ok, :err, :res, :u, :c)')->execute([
            ':tipo' => 'liquidacion', ':op' => $op, ':per' => $periodo, ':fic' => mb_substr((string) ($opts['fichero'] ?? ''), 0, 255),
            ':f' => count($lineas), ':ok' => 0, ':err' => 0, ':res' => null, ':u' => tec_user_id() ?: null, ':c' => tec_now(),
        ]);
        $iid = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO tec_liquidacion_lineas (importacion_id, operadora_id, periodo, operadora_texto, tipo_mov, contrata, centro, codigo_servicio, descripcion, cantidad, extra_festivo, cantidad_total, importe_cents, actividad_id)
            VALUES (:imp, :op, :per, :opt, :tipo, :con, :cen, :cod, :des, :can, :ext, :tot, :eur, :act)');
        foreach ($lineas as $l) {
            $a = tec_prod_actividad_liquidacion($pdo, $l['codigo'], $l['descripcion'], $op);
            $ins->execute([':imp' => $iid, ':op' => $op, ':per' => $l['periodo'] ?: $periodo, ':opt' => $l['operadora_texto'] ?: null, ':tipo' => $l['tipo_mov'] ?: null,
                ':con' => $l['contrata'] ?: null, ':cen' => $l['centro'] ?: null, ':cod' => $l['codigo'] ?: null, ':des' => $l['descripcion'] ?: null,
                ':can' => $l['cantidad'], ':ext' => $l['extra'], ':tot' => $l['total'],
                ':eur' => $a ? (int) round((int) $a['precio_cents'] * $l['total']) : 0, ':act' => $a ? (int) $a['id'] : null]);
            $res['lineas']++;
            $res['cantidad_total'] += $l['total'];
            if ($a) {
                $res['con_actividad']++;
            } else {
                $res['sin_actividad'][$l['codigo']] = $l['descripcion'];
            }
        }
        $pdo->prepare('UPDATE tec_importaciones SET filas_ok = :ok, filas_error = :err, resumen_json = :res WHERE id = :id')->execute([
            ':ok' => $res['con_actividad'], ':err' => count($res['sin_actividad']),
            ':res' => tec_json(['operadora_texto' => $opTexto, 'cantidad_total' => $res['cantidad_total'], 'sin_actividad' => $res['sin_actividad']]), ':id' => $iid,
        ]);
        $res['importacion_id'] = $iid;
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $res;
}

function tec_prod_liquidacion_eliminar(PDO $pdo, int $importacionId): bool
{
    $pdo->prepare('DELETE FROM tec_liquidacion_lineas WHERE importacion_id = :id')->execute([':id' => $importacionId]);
    $st = $pdo->prepare('DELETE FROM tec_importaciones WHERE id = :id');
    $st->execute([':id' => $importacionId]);
    return $st->rowCount() > 0;
}

/** Mapea un código de servicio desconocido a una actividad del baremo y actualiza las líneas importadas. */
function tec_prod_liquidacion_mapear(PDO $pdo, string $codigo, ?int $operadoraId, int $actividadId): int
{
    $codigo = trim($codigo);
    $st = $pdo->prepare('SELECT * FROM tec_actividades WHERE id = :id');
    $st->execute([':id' => $actividadId]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if ($codigo === '' || !$a) {
        throw new InvalidArgumentException('Código o actividad no válidos.');
    }
    if ((string) $a['codigo'] !== $codigo) {
        $chk = $pdo->prepare('SELECT COUNT(*) FROM tec_mapeo_tipos WHERE LOWER(texto_origen) = :t AND ' . ($operadoraId ? 'operadora_id = :op' : 'operadora_id IS NULL'));
        $chk->execute($operadoraId ? [':t' => mb_strtolower($codigo), ':op' => $operadoraId] : [':t' => mb_strtolower($codigo)]);
        if ((int) $chk->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO tec_mapeo_tipos (operadora_id, texto_origen, actividad_id, created_at) VALUES (:op, :t, :a, :c)')
                ->execute([':op' => $operadoraId, ':t' => $codigo, ':a' => $actividadId, ':c' => tec_now()]);
        } else {
            $pdo->prepare('UPDATE tec_mapeo_tipos SET actividad_id = :a WHERE LOWER(texto_origen) = :t AND ' . ($operadoraId ? 'operadora_id = :op' : 'operadora_id IS NULL'))
                ->execute($operadoraId ? [':a' => $actividadId, ':t' => mb_strtolower($codigo), ':op' => $operadoraId] : [':a' => $actividadId, ':t' => mb_strtolower($codigo)]);
        }
    }
    $sel = $pdo->prepare('SELECT id, cantidad_total FROM tec_liquidacion_lineas WHERE codigo_servicio = :c AND actividad_id IS NULL');
    $sel->execute([':c' => $codigo]);
    $up = $pdo->prepare('UPDATE tec_liquidacion_lineas SET actividad_id = :a, importe_cents = :e WHERE id = :id');
    $n = 0;
    foreach ($sel->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $up->execute([':a' => $actividadId, ':e' => (int) round((int) $a['precio_cents'] * (float) $l['cantidad_total']), ':id' => (int) $l['id']]);
        $n++;
    }
    return $n;
}

function tec_prod_liquidacion_periodos(PDO $pdo): array
{
    return array_map('strval', $pdo->query('SELECT DISTINCT periodo FROM tec_liquidacion_lineas ORDER BY periodo DESC')->fetchAll(PDO::FETCH_COLUMN));
}

function tec_prod_importaciones(PDO $pdo, string $tipo = 'liquidacion', int $limit = 50): array
{
    $st = $pdo->prepare('SELECT i.*, o.nombre AS operadora_nombre FROM tec_importaciones i LEFT JOIN tec_operadoras o ON o.id = i.operadora_id
        WHERE i.tipo = :t ORDER BY i.created_at DESC, i.id DESC LIMIT ' . max(1, min(500, $limit)));
    $st->execute([':t' => $tipo]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/* ───────────────────────── Conciliación ───────────────────────── */

/**
 * Conciliación del periodo por código de servicio: lo que declara la operadora (Cant. Total) frente a lo
 * registrado por los técnicos (pendiente + validado). Diferencia = registrado − declarado:
 *   > 0 → trabajo hecho que la operadora no paga (reclamar: € en riesgo);  < 0 → la operadora paga más de lo registrado.
 */
function tec_prod_conciliacion(PDO $pdo, string $periodo, ?int $operadoraId): array
{
    $periodo = tec_periodo($periodo);
    [$desde, $hasta] = tec_periodo_rango($periodo);
    $acts = tec_actividades($pdo, '', false);
    $pl = [':per' => $periodo];
    $wOpL = '';
    if ($operadoraId) {
        $wOpL = ' AND operadora_id = :op';
        $pl[':op'] = $operadoraId;
    }
    $st = $pdo->prepare('SELECT actividad_id, codigo_servicio, MAX(descripcion) AS descripcion, COALESCE(SUM(cantidad),0) AS cantidad,
            COALESCE(SUM(extra_festivo),0) AS extra, COALESCE(SUM(cantidad_total),0) AS total, COALESCE(SUM(importe_cents),0) AS importe_cents
        FROM tec_liquidacion_lineas WHERE periodo = :per' . $wOpL . ' GROUP BY actividad_id, codigo_servicio');
    $st->execute($pl);
    $filas = [];
    $sinActividad = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $aid = $r['actividad_id'] !== null ? (int) $r['actividad_id'] : null;
        $k = $aid !== null ? 'a' . $aid : 'c' . (string) $r['codigo_servicio'];
        if ($aid === null) {
            $sinActividad[] = ['codigo' => (string) $r['codigo_servicio'], 'descripcion' => (string) $r['descripcion'], 'total' => (float) $r['total']];
        }
        $filas[$k] ??= ['actividad_id' => $aid, 'codigo' => (string) $r['codigo_servicio'], 'descripcion' => (string) $r['descripcion'],
            'op_cantidad' => 0.0, 'op_extra' => 0.0, 'op_total' => 0.0, 'op_importe_cents' => 0, 'reg_validado' => 0.0, 'reg_pendiente' => 0.0, 'reg_importe_cents' => 0, 'reg_lineas' => 0];
        $filas[$k]['op_cantidad'] += (float) $r['cantidad'];
        $filas[$k]['op_extra'] += (float) $r['extra'];
        $filas[$k]['op_total'] += (float) $r['total'];
        $filas[$k]['op_importe_cents'] += (int) $r['importe_cents'];
    }
    $pp = [':d' => $desde, ':h' => $hasta, ':e1' => 'pendiente', ':e2' => 'validado'];
    $wOpP = '';
    if ($operadoraId) {
        $wOpP = ' AND operadora_id = :op';
        $pp[':op'] = $operadoraId;
    }
    $st2 = $pdo->prepare('SELECT actividad_id, COUNT(*) AS lineas,
            COALESCE(SUM(CASE WHEN estado = \'validado\' THEN cantidad ELSE 0 END),0) AS validado,
            COALESCE(SUM(CASE WHEN estado = \'pendiente\' THEN cantidad ELSE 0 END),0) AS pendiente,
            COALESCE(SUM(importe_cents),0) AS importe_cents
        FROM tec_produccion WHERE fecha >= :d AND fecha <= :h AND estado IN (:e1, :e2)' . $wOpP . ' GROUP BY actividad_id');
    $st2->execute($pp);
    foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $aid = (int) $r['actividad_id'];
        $a = $acts[$aid] ?? null;
        $k = 'a' . $aid;
        $filas[$k] ??= ['actividad_id' => $aid, 'codigo' => (string) ($a['codigo'] ?? '?'), 'descripcion' => (string) ($a['descripcion'] ?? ''),
            'op_cantidad' => 0.0, 'op_extra' => 0.0, 'op_total' => 0.0, 'op_importe_cents' => 0, 'reg_validado' => 0.0, 'reg_pendiente' => 0.0, 'reg_importe_cents' => 0, 'reg_lineas' => 0];
        $filas[$k]['reg_validado'] += (float) $r['validado'];
        $filas[$k]['reg_pendiente'] += (float) $r['pendiente'];
        $filas[$k]['reg_importe_cents'] += (int) $r['importe_cents'];
        $filas[$k]['reg_lineas'] += (int) $r['lineas'];
    }
    $k = ['op_total' => 0.0, 'op_importe_cents' => 0, 'reg_total' => 0.0, 'reg_importe_cents' => 0, 'diferencia' => 0.0, 'riesgo_cents' => 0, 'exceso_cents' => 0,
        'codigos' => 0, 'cuadran' => 0, 'descuadres' => 0, 'sin_operadora' => 0, 'liquidacion' => false];
    foreach ($filas as &$f) {
        $a = $f['actividad_id'] !== null ? ($acts[$f['actividad_id']] ?? null) : null;
        $f['grupo'] = (string) ($a['grupo'] ?? '');
        $f['orden'] = (int) ($a['orden'] ?? 9999);
        $f['precio_cents'] = (int) ($a['precio_cents'] ?? 0);
        if ($a && $f['descripcion'] === '') {
            $f['descripcion'] = (string) $a['descripcion'];
        }
        $f['reg_total'] = round($f['reg_validado'] + $f['reg_pendiente'], 2);
        $f['diferencia'] = round($f['reg_total'] - $f['op_total'], 2);
        $f['pct'] = $f['op_total'] > 0 ? round($f['diferencia'] / $f['op_total'] * 100, 1) : ($f['reg_total'] > 0 ? 100.0 : 0.0);
        $f['dif_importe_cents'] = (int) round($f['diferencia'] * $f['precio_cents']);
        if (abs($f['diferencia']) < 0.005) {
            $f['tone'] = 'success';
            $f['estado'] = 'Cuadra';
        } elseif (abs($f['pct']) <= 5) {
            $f['tone'] = 'warning';
            $f['estado'] = $f['diferencia'] > 0 ? 'Leve: registrado de más' : 'Leve: falta registrar';
        } else {
            $f['tone'] = 'danger';
            $f['estado'] = $f['op_total'] <= 0 ? 'No liquidado' : ($f['reg_total'] <= 0 ? 'Sin registrar' : ($f['diferencia'] > 0 ? 'Registrado de más' : 'Falta registrar'));
        }
        $k['op_total'] += $f['op_total'];
        $k['op_importe_cents'] += $f['op_importe_cents'];
        $k['reg_total'] += $f['reg_total'];
        $k['reg_importe_cents'] += $f['reg_importe_cents'];
        $k['codigos']++;
        $f['tone'] === 'success' ? $k['cuadran']++ : $k['descuadres']++;
        if ($f['diferencia'] > 0) {
            $k['riesgo_cents'] += $f['dif_importe_cents'];
        } else {
            $k['exceso_cents'] += -$f['dif_importe_cents'];
        }
    }
    unset($f);
    $k['op_total'] = round($k['op_total'], 2);
    $k['reg_total'] = round($k['reg_total'], 2);
    $k['diferencia'] = round($k['reg_total'] - $k['op_total'], 2);
    $k['liquidacion'] = (int) ($pdo->query('SELECT COUNT(*) FROM tec_liquidacion_lineas WHERE periodo = ' . $pdo->quote($periodo))->fetchColumn()) > 0;
    if ($operadoraId) {
        $sn = $pdo->prepare('SELECT COUNT(*) FROM tec_produccion WHERE fecha >= :d AND fecha <= :h AND operadora_id IS NULL AND estado <> :r');
        $sn->execute([':d' => $desde, ':h' => $hasta, ':r' => 'rechazado']);
        $k['sin_operadora'] = (int) $sn->fetchColumn();
    }
    uasort($filas, static fn($a, $b) => $a['orden'] <=> $b['orden'] ?: strcmp($a['codigo'], $b['codigo']));

    // Detalle por actividad → técnico → IDs de orden.
    $sd = $pdo->prepare('SELECT actividad_id, tecnico_id, fecha, codigo_orden, cantidad, estado FROM tec_produccion
        WHERE fecha >= :d AND fecha <= :h AND estado IN (:e1, :e2)' . $wOpP . ' ORDER BY fecha, id');
    $sd->execute($pp);
    $detalle = [];
    foreach ($sd->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $d = &$detalle[(int) $r['actividad_id']][(int) $r['tecnico_id']];
        $d ??= ['n' => 0, 'cantidad' => 0.0, 'validado' => 0.0, 'ids' => []];
        $d['n']++;
        $d['cantidad'] += (float) $r['cantidad'];
        if ((string) $r['estado'] === 'validado') {
            $d['validado'] += (float) $r['cantidad'];
        }
        $d['ids'][] = ['fecha' => (string) $r['fecha'], 'codigo' => (string) ($r['codigo_orden'] ?? ''), 'estado' => (string) $r['estado'], 'cantidad' => (float) $r['cantidad']];
        unset($d);
    }
    return ['periodo' => $periodo, 'desde' => $desde, 'hasta' => $hasta, 'filas' => array_values($filas), 'kpis' => $k, 'sin_actividad' => $sinActividad, 'detalle' => $detalle];
}
