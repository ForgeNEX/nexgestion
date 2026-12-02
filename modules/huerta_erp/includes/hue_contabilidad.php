<?php
/**
 * Grupo Huerta ERP · Contabilidad de gestión (cuenta de resultados por mes).
 *
 * Reúne en céntimos (int) los INGRESOS y GASTOS de 12 meses leyendo las tablas de
 * cada área, cada fuente en su propio try/catch (si la tabla de otra área aún no
 * existe, esa línea sale a 0 y se anota un aviso; nunca rompe la pantalla):
 *
 *  INGRESOS  producción fibra por operadora (tec_produccion no rechazada, baremo
 *            no-reformas) · reformas y averías Endesa/Teleco (tec_ordenes línea
 *            reformas realizadas/certificadas, mes = periodo certificado o cierre) ·
 *            certificaciones de obras (hue_certificaciones).
 *  GASTOS    personal (hue_nominas_coste() del área de nóminas si existe; si no,
 *            coste mensual de la ficha del técnico + pago a destajo) · vehículos
 *            (renting + combustible + gastos de técnicos) · compras (facturas de
 *            proveedor recibidas, base sin IVA) · material de almacén consumido ·
 *            gastos generales propios (hue_gastos_generales, base sin IVA).
 *
 * SQL portable SQLite/MySQL: SUBSTR() para el mes, fechas calculadas en PHP,
 * placeholders posicionales.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';

if (defined('HUE_CONTA_LOADED')) {
    return;
}
define('HUE_CONTA_LOADED', 1);

/** Categorías del libro de gastos generales. */
function hue_gg_categorias(): array
{
    return [
        'alquiler' => 'Alquiler nave / oficina',
        'gestoria' => 'Gestoría y asesoría',
        'seguros' => 'Seguros',
        'suministros' => 'Suministros (luz, agua, gas)',
        'telefonia' => 'Telefonía e internet',
        'software' => 'Software y licencias',
        'bancos' => 'Comisiones bancarias',
        'tributos' => 'Impuestos y tasas',
        'mantenimiento' => 'Mantenimiento y limpieza',
        'marketing' => 'Publicidad y marketing',
        'otros' => 'Otros gastos',
    ];
}

function hue_conta_meses_nombre(): array
{
    return [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
}

/** ¿Existe la tabla? (consulta barata, portable). */
function hue_conta_tabla(PDO $pdo, string $tabla): bool
{
    static $cache = [];
    if (!preg_match('/^[a-z_]+$/', $tabla)) {
        return false;
    }
    if (!array_key_exists($tabla, $cache)) {
        try {
            $pdo->query('SELECT 1 FROM ' . $tabla . ' WHERE 1=0');
            $cache[$tabla] = true;
        } catch (Throwable $e) {
            $cache[$tabla] = false;
        }
    }
    return $cache[$tabla];
}

/** Euros (float, tablas del fork) → céntimos. */
function hue_conta_eur_cents(mixed $v): int
{
    return (int) round(((float) $v) * 100);
}

/**
 * Coste empresa de las nóminas registradas (área de nóminas, includes/hue_admin.php:
 * hue_nominas_coste($pdo, $desde, $hasta) → [trabajador_id => ['YYYY-MM' => céntimos]]).
 * @return array<string,int> mes => céntimos (solo meses con nóminas); [] si no hay área o datos.
 */
function hue_conta_nominas_meses(PDO $pdo, string $desdeMes, string $hastaMes): array
{
    if (!function_exists('hue_nominas_coste') && is_file(__DIR__ . '/hue_admin.php')) {
        try {
            require_once __DIR__ . '/hue_admin.php';
        } catch (Throwable $e) {
            return [];
        }
    }
    if (!function_exists('hue_nominas_coste')) {
        return [];
    }
    $out = [];
    try {
        $r = hue_nominas_coste($pdo, $desdeMes, $hastaMes);
        foreach (is_array($r) ? $r : [] as $porMes) {
            foreach (is_array($porMes) ? $porMes : [] as $mes => $c) {
                $mes = substr((string) $mes, 0, 7);
                $out[$mes] = ($out[$mes] ?? 0) + (int) $c;
            }
        }
    } catch (Throwable $e) {
        return [];
    }
    return $out;
}

/** Coste de nóminas de un mes (céntimos) o null si no hay nóminas de ese mes. */
function hue_conta_nominas_mes(PDO $pdo, string $mes): ?int
{
    $m = hue_conta_nominas_meses($pdo, $mes, $mes);
    return isset($m[$mes]) ? (int) $m[$mes] : null;
}

/**
 * Cuenta de resultados de un año.
 * @return array{anio:int, meses:string[], ingresos:array, gastos:array, tot_ingresos:array, tot_gastos:array,
 *               resultado:array, margen:array, avisos:string[], fuente_personal:string, mes_actual:string}
 * Cada línea: ['key','label','grupo','nota','m'=>[mes=>cents], 'total'=>cents].
 */
function hue_conta_anual(PDO $pdo, int $anio): array
{
    $meses = [];
    for ($i = 1; $i <= 12; $i++) {
        $meses[] = sprintf('%04d-%02d', $anio, $i);
    }
    $cero = array_fill_keys($meses, 0);
    $desde = $anio . '-01-01';
    $hasta = $anio . '-12-31 23:59:59';
    $hoyMes = substr(tec_today(), 0, 7);
    $avisos = [];
    $ing = [];
    $gas = [];

    $linea = static function (string $key, string $label, string $grupo, string $nota = '') use ($cero): array {
        return ['key' => $key, 'label' => $label, 'grupo' => $grupo, 'nota' => $nota, 'm' => $cero, 'total' => 0];
    };
    $sumarFilas = static function (array &$l, array $filas, string $colMes = 'mes', string $colImp = 'imp', bool $euros = false): void {
        foreach ($filas as $r) {
            $m = substr((string) ($r[$colMes] ?? ''), 0, 7);
            if (!array_key_exists($m, $l['m'])) {
                continue;
            }
            $l['m'][$m] += $euros ? hue_conta_eur_cents($r[$colImp] ?? 0) : (int) round((float) ($r[$colImp] ?? 0));
        }
    };

    // ── INGRESOS · producción fibra por operadora ─────────────────────────────
    try {
        $ops = [];
        foreach ($pdo->query('SELECT id, nombre FROM tec_operadoras')->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $ops[(int) $o['id']] = (string) $o['nombre'];
        }
        $st = $pdo->prepare("SELECT p.operadora_id AS op, SUBSTR(p.fecha, 1, 7) AS mes, SUM(p.importe_cents) AS imp
            FROM tec_produccion p LEFT JOIN tec_actividades a ON a.id = p.actividad_id
            WHERE p.fecha BETWEEN ? AND ? AND p.estado <> 'rechazado' AND (a.linea IS NULL OR a.linea <> 'reformas')
            GROUP BY p.operadora_id, SUBSTR(p.fecha, 1, 7)");
        $st->execute([$desde, $hasta]);
        $porOp = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $porOp[(int) ($r['op'] ?? 0)][] = $r;
        }
        $opsFibra = [];
        foreach ($pdo->query("SELECT id FROM tec_operadoras WHERE activo = 1 AND linea IN ('fibra', 'ambas')")->fetchAll(PDO::FETCH_COLUMN) as $idF) {
            $opsFibra[] = (int) $idF;
        }
        foreach ($opsFibra as $id) {
            if (!isset($porOp[$id])) {
                $porOp[$id] = [];
            }
        }
        ksort($porOp);
        foreach ($porOp as $opId => $filas) {
            $l = $linea('fibra_' . $opId, 'Producción fibra · ' . ($ops[$opId] ?? 'otras / sin operadora'), 'Fibra', 'Baremo de la operadora sobre la producción registrada (validada o pendiente).');
            $sumarFilas($l, $filas);
            if ($opId === 0 && array_sum($l['m']) === 0) {
                continue;
            }
            $ing[] = $l;
        }
    } catch (Throwable $e) {
        $avisos[] = 'Producción de fibra no disponible todavía.';
    }

    // ── INGRESOS · reformas y averías (Endesa / Teleco) ───────────────────────
    $l = $linea('reformas', 'Reformas y averías · Endesa / Teleco', 'Reformas', 'Órdenes de la línea reformas realizadas o certificadas (mes de certificación o de cierre).');
    try {
        $st = $pdo->prepare("SELECT certificada_periodo, cerrada_at, fecha, importe_total_cents FROM tec_ordenes
            WHERE linea = 'reformas' AND estado IN ('realizado', 'certificada')
              AND ((fecha BETWEEN ? AND ?) OR (cerrada_at BETWEEN ? AND ?) OR (certificada_periodo BETWEEN ? AND ?))");
        $st->execute([$desde, $hasta, $desde, $hasta, $anio . '-01', $anio . '-12']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $m = trim((string) ($r['certificada_periodo'] ?? ''));
            if ($m === '') {
                $m = substr((string) (($r['cerrada_at'] ?? '') ?: $r['fecha']), 0, 7);
            }
            if (array_key_exists($m, $l['m'])) {
                $l['m'][$m] += (int) $r['importe_total_cents'];
            }
        }
    } catch (Throwable $e) {
        $avisos[] = 'Órdenes de reformas no disponibles todavía.';
    }
    $ing[] = $l;

    // ── INGRESOS · certificaciones de obras de reforma ────────────────────────
    $l = $linea('certificaciones', 'Certificaciones de obras', 'Reformas', 'Certificaciones emitidas a clientes de reformas (hue_certificaciones).');
    try {
        $st = $pdo->prepare('SELECT SUBSTR(fecha, 1, 7) AS mes, SUM(importe) AS imp FROM hue_certificaciones WHERE fecha BETWEEN ? AND ? GROUP BY SUBSTR(fecha, 1, 7)');
        $st->execute([$desde, $hasta]);
        $sumarFilas($l, $st->fetchAll(PDO::FETCH_ASSOC), 'mes', 'imp', true);
    } catch (Throwable $e) {
        $avisos[] = 'Certificaciones de obra no disponibles todavía.';
    }
    $ing[] = $l;

    // ── GASTOS · personal ─────────────────────────────────────────────────────
    // Mes con nóminas registradas → coste empresa real; mes sin nóminas → estimado
    // con el coste mensual de la ficha del técnico + pago a destajo de su producción.
    $nom = hue_conta_nominas_meses($pdo, $anio . '-01', $anio . '-12');
    $lNom = $linea('personal', 'Personal · nóminas (coste empresa)', 'Personal', 'Coste empresa de las nóminas registradas en Nóminas (bruto + SS empresa + otros).');
    $lEst = $linea('personal_est', 'Personal · coste estimado de técnicos', 'Personal', 'Estimado para meses sin nóminas: coste mensual de la ficha de cada técnico activo + pago a destajo por producción.');
    $lEst['estimado'] = true;
    $destajo = array_fill_keys($meses, 0);
    try {
        $st = $pdo->prepare("SELECT SUBSTR(p.fecha, 1, 7) AS mes, SUM(p.pago_tecnico_cents) AS imp FROM tec_produccion p
            JOIN tec_tecnicos t ON t.id = p.tecnico_id
            WHERE p.fecha BETWEEN ? AND ? AND p.estado <> 'rechazado' AND t.modalidad_pago IN ('destajo', 'mixto')
            GROUP BY SUBSTR(p.fecha, 1, 7)");
        $st->execute([$desde, $hasta]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (isset($destajo[$r['mes']])) {
                $destajo[$r['mes']] = (int) round((float) $r['imp']);
            }
        }
    } catch (Throwable $e) {
        // sin producción
    }
    $tecs = [];
    try {
        $tecs = $pdo->query('SELECT id, coste_mensual_cents, modalidad_pago, fecha_alta, fecha_baja, estado FROM tec_tecnicos')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $avisos[] = 'Fichas de técnicos no disponibles todavía.';
    }
    foreach ($meses as $m) {
        if (isset($nom[$m])) {
            $lNom['m'][$m] = (int) $nom[$m];
            continue;
        }
        if ($m > $hoyMes) {
            continue;
        }
        $ini = $m . '-01';
        $fin = $m . '-31';
        $v = $destajo[$m];
        foreach ($tecs as $t) {
            if (($t['modalidad_pago'] ?? '') === 'destajo') {
                continue;
            }
            $alta = (string) ($t['fecha_alta'] ?? '');
            $baja = (string) ($t['fecha_baja'] ?? '');
            if (($alta !== '' && $alta > $fin) || ($baja !== '' && $baja < $ini)) {
                continue;
            }
            $v += (int) $t['coste_mensual_cents'];
        }
        $lEst['m'][$m] = $v;
    }
    $fuentePersonal = $nom === [] ? 'fichas' : 'nominas';
    if ($nom !== []) {
        $gas[] = $lNom;
    }
    $gas[] = $lEst;

    // ── GASTOS · vehículos ────────────────────────────────────────────────────
    $l = $linea('renting', 'Vehículos · renting', 'Vehículos', 'Cuota mensual de renting de las furgonetas activas.');
    try {
        $veh = $pdo->query("SELECT renting_mensual_cents, estado, created_at FROM tec_vehiculos")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($meses as $m) {
            if ($m > $hoyMes) {
                continue;
            }
            foreach ($veh as $v) {
                if (($v['estado'] ?? '') === 'baja') {
                    continue;
                }
                $c = substr((string) ($v['created_at'] ?? ''), 0, 7);
                if ($c !== '' && $c > $m) {
                    continue;
                }
                $l['m'][$m] += (int) $v['renting_mensual_cents'];
            }
        }
    } catch (Throwable $e) {
        $avisos[] = 'Vehículos no disponibles todavía.';
    }
    $l['estimado'] = true;
    $gas[] = $l;
    $l = $linea('combustible', 'Vehículos · combustible', 'Vehículos', 'Repostajes registrados (tickets de combustible).');
    try {
        $st = $pdo->prepare('SELECT SUBSTR(fecha, 1, 7) AS mes, SUM(importe_cents) AS imp FROM tec_combustible WHERE fecha BETWEEN ? AND ? GROUP BY SUBSTR(fecha, 1, 7)');
        $st->execute([$desde, $hasta]);
        $sumarFilas($l, $st->fetchAll(PDO::FETCH_ASSOC));
    } catch (Throwable $e) {
        // sin combustible
    }
    $gas[] = $l;
    $l = $linea('gastos_campo', 'Vehículos · peajes, dietas y talleres', 'Vehículos', 'Gastos de técnicos y vehículos (dietas, peajes, parking, reparaciones…).');
    try {
        $st = $pdo->prepare('SELECT SUBSTR(fecha, 1, 7) AS mes, SUM(importe_cents) AS imp FROM tec_gastos WHERE fecha BETWEEN ? AND ? GROUP BY SUBSTR(fecha, 1, 7)');
        $st->execute([$desde, $hasta]);
        $sumarFilas($l, $st->fetchAll(PDO::FETCH_ASSOC));
    } catch (Throwable $e) {
        // sin gastos
    }
    $gas[] = $l;

    // ── GASTOS · compras a proveedores (facturas recibidas) ───────────────────
    $l = $linea('compras', 'Compras · facturas de proveedor', 'Compras', 'Base imponible de las facturas de proveedor recibidas (sin IVA).');
    try {
        $st = $pdo->prepare("SELECT SUBSTR(fecha, 1, 7) AS mes, SUM(base) AS imp FROM hue_facturas WHERE direccion = 'recibida' AND estado <> 'rectificada' AND fecha BETWEEN ? AND ? GROUP BY SUBSTR(fecha, 1, 7)");
        $st->execute([$desde, $hasta]);
        $sumarFilas($l, $st->fetchAll(PDO::FETCH_ASSOC), 'mes', 'imp', true);
    } catch (Throwable $e) {
        $avisos[] = 'Facturas de proveedor no disponibles todavía.';
    }
    $gas[] = $l;

    // ── GASTOS · material de almacén consumido ────────────────────────────────
    $l = $linea('material', 'Material de almacén consumido', 'Compras', 'Material propio instalado o consumido en órdenes, a coste de ficha (los equipos de la operadora no cuentan).');
    try {
        $st = $pdo->prepare("SELECT SUBSTR(m.created_at, 1, 7) AS mes, SUM(m.cantidad * a.coste_cents) AS imp FROM tec_movimientos m
            JOIN tec_articulos a ON a.id = m.articulo_id
            WHERE m.tipo IN ('instalacion', 'consumo') AND a.propiedad = 'empresa' AND m.created_at BETWEEN ? AND ?
            GROUP BY SUBSTR(m.created_at, 1, 7)");
        $st->execute([$desde, $hasta]);
        $sumarFilas($l, $st->fetchAll(PDO::FETCH_ASSOC));
    } catch (Throwable $e) {
        // sin almacén
    }
    $gas[] = $l;

    // ── GASTOS · gastos generales (libro propio) ──────────────────────────────
    $cats = hue_gg_categorias();
    try {
        $st = $pdo->prepare('SELECT categoria, SUBSTR(fecha, 1, 7) AS mes, SUM(base_cents) AS imp FROM hue_gastos_generales WHERE fecha BETWEEN ? AND ? GROUP BY categoria, SUBSTR(fecha, 1, 7)');
        $st->execute([$desde, $hasta]);
        $porCat = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $porCat[(string) $r['categoria']][] = $r;
        }
        if ($porCat === []) {
            $gas[] = $linea('gg', 'Gastos generales', 'Generales', 'Libro de gastos generales (alquiler, gestoría, seguros, suministros…).');
        }
        foreach ($cats as $k => $lab) {
            if (!isset($porCat[$k])) {
                continue;
            }
            $l = $linea('gg_' . $k, 'Generales · ' . $lab, 'Generales', 'Libro de gastos generales (base sin IVA).');
            $sumarFilas($l, $porCat[$k]);
            $gas[] = $l;
            unset($porCat[$k]);
        }
        foreach ($porCat as $k => $filas) {
            $l = $linea('gg_' . preg_replace('/[^a-z_]/', '', $k), 'Generales · ' . $k, 'Generales', '');
            $sumarFilas($l, $filas);
            $gas[] = $l;
        }
    } catch (Throwable $e) {
        $avisos[] = 'El libro de gastos generales aún no está instalado (actualiza el módulo).';
        $gas[] = $linea('gg', 'Gastos generales', 'Generales', '');
    }

    // ── Costes fijos estimados: solo desde el primer mes con ingresos registrados ─
    $inicio = null;
    foreach ($ing as $x) {
        foreach ($x['m'] as $m => $v) {
            if ($v !== 0 && ($inicio === null || $m < $inicio)) {
                $inicio = $m;
            }
        }
    }
    foreach ($gas as &$x) {
        if (empty($x['estimado'])) {
            continue;
        }
        foreach ($x['m'] as $m => $v) {
            if ($inicio === null || $m < $inicio) {
                $x['m'][$m] = 0;
            }
        }
    }
    unset($x);

    // ── Totales ───────────────────────────────────────────────────────────────
    $totI = $cero;
    $totG = $cero;
    foreach ($ing as &$x) {
        $x['total'] = array_sum($x['m']);
        foreach ($x['m'] as $m => $v) {
            $totI[$m] += $v;
        }
    }
    unset($x);
    foreach ($gas as &$x) {
        $x['total'] = array_sum($x['m']);
        foreach ($x['m'] as $m => $v) {
            $totG[$m] += $v;
        }
    }
    unset($x);
    $res = [];
    $mar = [];
    foreach ($meses as $m) {
        $res[$m] = $totI[$m] - $totG[$m];
        $mar[$m] = $totI[$m] > 0 ? round($res[$m] * 100 / $totI[$m], 1) : null;
    }
    $tI = array_sum($totI);
    $tG = array_sum($totG);

    return [
        'anio' => $anio, 'meses' => $meses, 'mes_actual' => $hoyMes,
        'ingresos' => $ing, 'gastos' => $gas,
        'tot_ingresos' => $totI, 'tot_gastos' => $totG, 'resultado' => $res, 'margen' => $mar,
        'total_ingresos' => $tI, 'total_gastos' => $tG, 'total_resultado' => $tI - $tG,
        'total_margen' => $tI > 0 ? round(($tI - $tG) * 100 / $tI, 1) : null,
        'avisos' => $avisos, 'fuente_personal' => $fuentePersonal, 'inicio' => $inicio,
    ];
}

/** Resumen de un mes concreto (para la portada): ingresos, gastos, resultado, margen. */
function hue_conta_mes(PDO $pdo, string $mes): array
{
    $anio = (int) substr($mes, 0, 4);
    $c = hue_conta_anual($pdo, $anio > 2000 ? $anio : (int) substr(tec_today(), 0, 4));
    return [
        'ingresos' => (int) ($c['tot_ingresos'][$mes] ?? 0),
        'gastos' => (int) ($c['tot_gastos'][$mes] ?? 0),
        'resultado' => (int) ($c['resultado'][$mes] ?? 0),
        'margen' => $c['margen'][$mes] ?? null,
    ];
}

/** Ruta del apartado de facturación del CORE (ajuste tec_ajustes.facturacion_vista). */
function hue_facturacion_core_url(PDO $pdo): string
{
    // Destino único de facturación del core: el mismo helper que usa todo el módulo.
    if (!function_exists('hue_core_facturacion_url') && is_file(__DIR__ . '/helpers.php')) {
        require_once __DIR__ . '/helpers.php';
    }
    if (function_exists('hue_core_facturacion_url')) {
        return hue_core_facturacion_url();
    }
    $v = preg_replace('/[^a-z_]/', '', tec_ajuste($pdo, 'facturacion_vista', 'invoices')) ?: 'invoices';
    return 'router.php?view=' . $v;
}
