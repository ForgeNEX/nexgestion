<?php
/**
 * Exporta el listado de órdenes con los filtros de la vista (XLSX real o CSV) o descarga la
 * plantilla de volcado (plantilla=1). El export usa las mismas cabeceras que reconoce el
 * importador, así que un Excel exportado, corregido y re-importado actualiza las órdenes.
 * GET: formato=xlsx|csv, plantilla=1, + filtros (desde, hasta, q, tecnico_id, operadora_id,
 * comercializadora_id, zona_id, estado, tipo, orden, ids)
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ordenes.ver', 'tec_ordenes.gestionar', 'tec_reformas.ver', 'tec_reformas.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_fibra.php';
require_once dirname(__DIR__) . '/includes/export.php';

$formato = (string) ($_GET['formato'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx';

if (!empty($_GET['plantilla'])) {
    $filas = tec_csv_leer((string) @file_get_contents(dirname(__DIR__) . '/plantillas/planificacion_ordenes.csv'));
    $cab = $filas[0] ?? ['Fecha', 'Hora', 'Franja inicio', 'Franja fin', 'ID orden', 'Comercializadora', 'Tipo', 'Estado', 'Cliente', 'Dirección', 'CP', 'Población', 'Provincia', 'Teléfono', 'Email', 'Técnico', 'Operadora'];
    hue_export_emit($formato, 'plantilla_planificacion_ordenes', $cab, array_slice($filas, 1), ['title' => 'Planificación']);
    exit;
}

try {
    $linea = (string) ($_GET['view'] ?? '') === 'tec_reformas' ? 'reformas' : 'fibra';
    $f = tec_fib_filtros($_GET, $linea);
    $ids = tec_fib_ids($_GET);
    if ($ids !== []) {
        $filas = [];
        foreach (array_chunk($ids, 200) as $lote) {
            $ph = [];
            $p = [];
            foreach ($lote as $i => $id) {
                $ph[] = ':x' . $i;
                $p[':x' . $i] = $id;
            }
            $st = $pdo->prepare(tec_fib_select() . ' WHERE o.id IN (' . implode(',', $ph) . ') ORDER BY ' . tec_fib_order_by($f['orden']));
            $st->execute($p);
            $filas = array_merge($filas, $st->fetchAll(PDO::FETCH_ASSOC));
        }
    } else {
        $filas = tec_fib_buscar($pdo, $f, 20000)['filas'];
    }
} catch (Throwable $e) {
    error_log('[huerta_erp] ordenes_export: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar la exportación.'];
}

$estados = tec_estados_orden();
$cab = ['Fecha', 'Franja', 'ID orden', 'Operadora', 'Comercializadora', 'Tipo', 'Actividad', 'Puntos', 'Estado', 'Cerrada', 'Técnico', 'Cliente', 'Dirección', 'CP', 'Población', 'Provincia', 'Teléfono', 'Email', 'Zona', 'Origen', 'Observaciones'];
if ($linea === 'reformas') {
    array_push($cab, 'Gremio', 'Prioridad', 'Cobertura', 'SLA contacto', 'SLA resolución', 'Cita', 'Horas', 'Importe', 'Coste');
}
$rows = [];
foreach ($filas as $o) {
    $r = [
        tec_fecha_humana((string) $o['fecha']),
        tec_fib_franja($o['franja_inicio'], $o['franja_fin']),
        (string) $o['codigo_externo'],
        (string) ($o['op_nombre'] ?? ''),
        (string) ($o['marca'] ?: ($o['c_nombre'] ?? '')),
        (string) ($o['tipo_trabajo'] ?? ''),
        (string) ($o['a_codigo'] ?? ''),
        $o['a_puntos'] !== null ? tec_fmt_num((float) $o['a_puntos']) : '',
        (string) ($estados[(string) $o['estado']]['label'] ?? $o['estado']),
        $o['cerrada_at'] ? tec_fecha_humana((string) $o['cerrada_at']) : '',
        trim((string) $o['t_nombre'] . ' ' . (string) $o['t_apellidos']),
        (string) ($o['cliente_nombre'] ?? ''),
        (string) ($o['direccion'] ?? ''),
        (string) ($o['codigo_postal'] ?? ''),
        (string) ($o['poblacion'] ?? ''),
        (string) ($o['provincia'] ?? ''),
        (string) ($o['telefono'] ?? ''),
        (string) ($o['email'] ?? ''),
        (string) ($o['z_nombre'] ?? ''),
        (string) (tec_origenes()[(string) $o['origen']] ?? $o['origen']),
        (string) ($o['observaciones'] ?? ''),
    ];
    if ($linea === 'reformas') {
        array_push($r, (string) (tec_gremios()[(string) $o['gremio']] ?? $o['gremio']), (string) (tec_prioridades()[(string) $o['prioridad']]['label'] ?? $o['prioridad']),
            (string) (tec_coberturas()[(string) $o['cobertura']] ?? $o['cobertura']), tec_fecha_humana((string) $o['sla_contacto_at']), tec_fecha_humana((string) $o['sla_resolucion_at']),
            tec_fecha_humana((string) $o['cita_at']), tec_fmt_num((float) $o['horas_total']), tec_money((int) $o['importe_total_cents']), tec_money((int) $o['coste_total_cents']));
    }
    $rows[] = $r;
}
$nombre = 'ordenes_' . $linea . '_' . str_replace('-', '', $f['desde']) . ($f['hasta'] !== $f['desde'] ? '_' . str_replace('-', '', $f['hasta']) : '');
hue_export_emit($formato, $nombre, $cab, $rows, ['title' => $linea === 'reformas' ? 'Órdenes reformas' : 'Órdenes fibra']);
exit;
