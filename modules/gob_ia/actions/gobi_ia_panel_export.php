<?php
/**
 * gobi_ia_panel_export · Exporta los KPIs ACTUALES del panel IA del usuario
 * (mismos agregados que pinta ia_paneles.php) a CSV/Excel/PDF con
 * gob_export_emit. Emite el fichero y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$catalogo = gobi_widgets_disponibles();
$userId   = gob_current_user_id();

$st = $pdo->prepare('SELECT widgets_json FROM gob_paneles WHERE user_id = ? ORDER BY id LIMIT 1');
$st->execute([$userId]);
$widgets = json_decode((string)($st->fetchColumn() ?: '[]'), true) ?: [];
$widgets = array_values(array_filter($widgets, fn($w) => isset($catalogo[$w])));
if (!$widgets) $widgets = ['ventas_mes', 'pipeline_valor', 'avance_obras', 'costes_obra'];

$mes = date('Y-m');
$rows = [];
foreach ($widgets as $w) {
    $valor = '—'; $detalle = '';
    switch ($w) {
        case 'ventas_mes':
            $r = $pdo->query("SELECT COALESCE(SUM(pec),0) t, COUNT(*) n FROM gob_presupuestos WHERE estado='aceptado' AND " . gob_sql_month_expr($pdo, 'updated_at') . " = '$mes'")->fetch(PDO::FETCH_ASSOC);
            $valor = gob_money($r['t']); $detalle = $r['n'] . ' presupuesto(s) aceptados en ' . date('m/Y');
            break;
        case 'pipeline_valor':
            $r = $pdo->query("SELECT COALESCE(SUM(importe_estimado),0) t, COUNT(*) n FROM gob_oportunidades WHERE estado='abierta'")->fetch(PDO::FETCH_ASSOC);
            $valor = gob_money($r['t']); $detalle = $r['n'] . ' oportunidad(es) abiertas';
            break;
        case 'costes_obra':
            $total = 0.0; $partes = [];
            foreach ($pdo->query("SELECT id, numero FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada') ORDER BY id") as $o) {
                $c = gobo_coste_real_obra($pdo, (int)$o['id']);
                $total += $c['total'];
                $partes[] = $o['numero'] . ': ' . gob_money($c['total']);
            }
            $valor = gob_money($total); $detalle = implode(' · ', $partes);
            break;
        case 'avance_obras':
            $r = $pdo->query("SELECT COALESCE(AVG(progreso_pct),0) a, COUNT(*) n FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetch(PDO::FETCH_ASSOC);
            $valor = gob_pct($r['a'], 1); $detalle = 'progreso medio de ' . $r['n'] . ' obra(s) activas';
            break;
        case 'satisfaccion':
            $r = $pdo->query("SELECT COUNT(*) t, SUM(CASE WHEN sentimiento='positivo' THEN 1 ELSE 0 END) p FROM gob_sentimientos")->fetch(PDO::FETCH_ASSOC);
            $valor = gob_pct((int)$r['t'] > 0 ? round((int)$r['p'] / (int)$r['t'] * 100, 1) : 0, 1);
            $detalle = $r['p'] . ' positivas de ' . $r['t'] . ' opiniones';
            break;
        case 'presupuestos_ratio':
            $r = $pdo->query("SELECT SUM(CASE WHEN estado='aceptado' THEN 1 ELSE 0 END) a, SUM(CASE WHEN estado IN ('enviado','aceptado','rechazado','caducado') THEN 1 ELSE 0 END) e FROM gob_presupuestos")->fetch(PDO::FETCH_ASSOC);
            $valor = gob_pct((int)$r['e'] > 0 ? round((int)$r['a'] / (int)$r['e'] * 100, 1) : 0, 1);
            $detalle = $r['a'] . ' aceptados de ' . $r['e'] . ' enviados';
            break;
        case 'tesoreria_neto':
            $r = $pdo->query("SELECT COALESCE(SUM(CASE WHEN tipo='pago' THEN -importe ELSE importe END),0) t, COUNT(*) n FROM gob_tesoreria WHERE estado='previsto' AND date(fecha_prevista) BETWEEN " . gob_sql_today($pdo) . " AND " . gob_sql_date_add_days($pdo, 30) . "")->fetch(PDO::FETCH_ASSOC);
            $valor = gob_money($r['t']); $detalle = 'cobros − pagos previstos a 30 días (' . $r['n'] . ' movimientos)';
            break;
        case 'incidencias_abiertas':
            $r = $pdo->query("SELECT SUM(CASE WHEN estado='abierta' THEN 1 ELSE 0 END) a, SUM(CASE WHEN estado='en_curso' THEN 1 ELSE 0 END) c FROM gob_incidencias")->fetch(PDO::FETCH_ASSOC);
            $valor = (string)((int)$r['a'] + (int)$r['c']); $detalle = $r['a'] . ' abiertas · ' . $r['c'] . ' en curso';
            break;
    }
    $rows[] = [$catalogo[$w]['label'], $valor, $detalle];
}

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
gob_export_emit($fmt, 'panel_ia_' . date('Ymd_Hi'), ['Widget', 'Valor', 'Detalle'], $rows, [
    'title'   => 'Panel IA · KPIs a ' . date('d/m/Y H:i'),
    'filters' => count($widgets) . ' widget(s) del panel de ' . gob_current_user_name(),
]);
return; // defensivo: gob_export_emit ya emitió el body
