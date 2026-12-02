<?php
/**
 * Export XLSX de producción (GET). tipo=listado (filtros del registro) | hoja (hoja PRODUCCION ORANGE de un técnico y mes,
 * mismo formato que la hoja física y reimportable) | resumen (puntos por técnico + por actividad).
 */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_produccion.ver'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/tec_produccion.php';
require_once dirname(__DIR__) . '/includes/export.php';

$tipo = (string) ($_GET['tipo'] ?? 'listado');
$f = tec_prod_filtros($_GET);
$num = static fn(float $v) => abs($v - round($v)) < 0.0001 ? (int) round($v) : round($v, 2);

if ($tipo === 'hoja') {
    $tec = tec_tecnico($pdo, (int) ($_GET['tecnico_id'] ?? 0));
    if (!$tec) {
        return ['ok' => false, 'error' => 'Elige el técnico de la hoja.'];
    }
    $periodo = tec_periodo((string) ($_GET['periodo'] ?? ''));
    $h = tec_prod_hoja_datos($pdo, (int) $tec['id'], $periodo);
    $cols = array_keys($h['columnas']);
    $rows = [array_merge(['FECHA', 'ID'], $cols)];
    foreach ($h['filas'] as $fl) {
        $r = [tec_fecha_humana($fl['fecha']), $fl['codigo']];
        foreach ($cols as $c) {
            $r[] = isset($fl['celdas'][$c]) ? $num((float) $fl['celdas'][$c]) : '';
        }
        $rows[] = $r;
    }
    $tot = ['TOTAL', count($h['filas']) . ' órdenes'];
    foreach ($cols as $c) {
        $tot[] = $h['totales'][$c] > 0 ? $num((float) $h['totales'][$c]) : '';
    }
    $rows[] = $tot;
    $nombre = tec_tecnico_nombre($tec);
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', tec_norm($nombre)), '_');
    hue_export_emit('xlsx', 'produccion_orange_' . $slug . '_' . $periodo, ['PRODUCCION ORANGE', 'TECNICO:', $nombre, 'MES: ' . $periodo], $rows, ['title' => 'PRODUCCION ORANGE']);
    exit;
}

if ($tipo === 'resumen') {
    $rows = [];
    foreach (tec_prod_resumen_tecnicos($pdo, $f) as $r) {
        $rows[] = [$r['ranking'], $r['nombre'], tec_modalidades_pago()[$r['tecnico']['modalidad_pago'] ?? 'fijo'] ?? '', $r['dias'], $r['trabajos'], $r['lineas'],
            $num($r['puntos']), $num($r['puntos_dia']), $num($r['objetivo_dia']), $r['cumplimiento_pct'] !== null ? tec_fmt_num($r['cumplimiento_pct'], 1) . '%' : '',
            tec_money($r['importe_cents']), tec_money($r['pago_cents']), $r['pendientes']];
    }
    $rows[] = [];
    $rows[] = ['Código', 'Actividad', 'Grupo', 'Líneas', 'Cantidad', 'Puntos', 'Importe operadora', 'Pago técnicos'];
    foreach (tec_prod_resumen_actividades($pdo, $f) as $a) {
        $rows[] = [$a['codigo'], $a['descripcion'], $a['grupo'], $a['lineas'], $num($a['cantidad']), $num($a['puntos']), tec_money($a['importe_cents']), tec_money($a['pago_cents'])];
    }
    hue_export_emit('xlsx', 'produccion_resumen_' . $f['desde'] . '_' . $f['hasta'],
        ['Ranking', 'Técnico', 'Modalidad pago', 'Días', 'Trabajos', 'Líneas', 'Puntos', 'Puntos/día', 'Objetivo/día', 'Cumplimiento', 'Importe operadora', 'Pago técnico', 'Pendientes'],
        $rows, ['title' => 'Resumen producción']);
    exit;
}

$l = tec_prod_listado($pdo, $f, 100000, 0);
$estados = tec_produccion_estados();
$origenes = tec_origenes();
$rows = [];
foreach ($l['filas'] as $r) {
    $rows[] = [tec_fecha_humana((string) $r['fecha']), trim($r['tec_nombre'] . ' ' . $r['tec_apellidos']), (string) $r['codigo_orden'], (string) $r['act_codigo'],
        (string) $r['act_descripcion'], (string) $r['act_columna'], $num((float) $r['cantidad']), (int) $r['festivo'] === 1 ? 'Sí' : 'No', $num((float) $r['puntos']),
        tec_money((int) $r['importe_cents']), tec_money((int) $r['pago_tecnico_cents']), (string) $r['operadora_nombre'], $origenes[$r['origen']] ?? (string) $r['origen'],
        $estados[$r['estado']]['label'] ?? (string) $r['estado'], (string) $r['motivo_rechazo'], (string) $r['notas']];
}
hue_export_emit('xlsx', 'produccion_' . $f['desde'] . '_' . $f['hasta'],
    ['Fecha', 'Técnico', 'ID orden', 'Código', 'Actividad', 'Columna hoja', 'Cantidad', 'Festivo', 'Puntos', 'Importe operadora', 'Pago técnico', 'Operadora', 'Origen', 'Estado', 'Motivo rechazo', 'Notas'],
    $rows, ['title' => 'Producción']);
exit;
