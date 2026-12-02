<?php
/**
 * Grupo Huerta · Informe de LECCIONES APRENDIDAS: agregado de incidencias por tipo
 * (nº, abiertas/resueltas, tiempo medio de resolución, obras afectadas) con
 * conclusiones generadas desde los datos reales — sin inventar nada: si no hay
 * incidencias lo dice. Emite PDF-imprimible (hue_pdf_shell vía hue_export_emit
 * con extra_html) o CSV/XLS, y hace return; (no-array).
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyectos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$src = array_merge($_GET, $_POST);
$fmt = (string)($src['format'] ?? 'pdf');
[$desde, $hasta, $periodo] = hue_export_period($src);

$where = "i.ambito = 'obra'"; $params = [];
if ($desde !== null) { $where .= ' AND date(i.created_at) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(i.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT i.tipo,
                            COUNT(*)                                                                       AS total,
                            SUM(CASE WHEN i.estado IN ('abierta','en_curso') THEN 1 ELSE 0 END)            AS abiertas,
                            SUM(CASE WHEN i.estado IN ('resuelta','cerrada') THEN 1 ELSE 0 END)            AS resueltas,
                            AVG(CASE WHEN i.fecha_resolucion IS NOT NULL
                                     THEN " . hue_sql_datediff($pdo, 'i.fecha_resolucion', 'i.created_at') . " END) AS dias_medios,
                            COUNT(DISTINCT i.obra_id)                                                      AS obras
                       FROM hue_incidencias i WHERE $where
                      GROUP BY i.tipo ORDER BY total DESC");
$st->execute($params);
$agg = $st->fetchAll();

$tipos = hue_tipos_incidencia();
$totalInc = 0; $totalAbiertas = 0;
$rows = [];
foreach ($agg as $a) {
    $totalInc += (int)$a['total']; $totalAbiertas += (int)$a['abiertas'];
    $rows[] = [
        $tipos[$a['tipo']]['label'] ?? $a['tipo'],
        (int)$a['total'], (int)$a['abiertas'], (int)$a['resueltas'],
        $a['dias_medios'] !== null ? number_format((float)$a['dias_medios'], 1, ',', '.') . ' días' : 'sin resoluciones',
        (int)$a['obras'],
    ];
}

// ── Conclusiones desde los datos (honestas) ─────────────────────────────────
$conclusiones = [];
if (!$agg) {
    $conclusiones[] = 'No hay incidencias de obra registradas en el periodo: sin datos no se extraen lecciones.';
} else {
    $top = $agg[0];
    $topLabel = $tipos[$top['tipo']]['label'] ?? $top['tipo'];
    $conclusiones[] = 'El tipo más frecuente es «' . $topLabel . '» con ' . (int)$top['total'] . ' de ' . $totalInc
        . ' incidencias (' . number_format((int)$top['total'] / max(1, $totalInc) * 100, 1, ',', '.') . '%): refuerza el control de calidad preventivo en esa fase.';
    if ($totalAbiertas > 0) {
        $conclusiones[] = 'Quedan ' . $totalAbiertas . ' incidencia(s) abiertas o en curso: revisa responsables y fechas límite antes de certificar avance.';
    } else {
        $conclusiones[] = 'Todas las incidencias del periodo están resueltas o cerradas.';
    }
    $lentas = array_values(array_filter($agg, fn($a) => $a['dias_medios'] !== null && (float)$a['dias_medios'] > 15));
    if ($lentas) {
        $conclusiones[] = 'Resolución lenta (>15 días de media) en: '
            . implode(', ', array_map(fn($a) => ($tipos[$a['tipo']]['label'] ?? $a['tipo']) . ' (' . number_format((float)$a['dias_medios'], 1, ',', '.') . ' d)', $lentas))
            . '. Define protocolos de respuesta para estos tipos.';
    }
    $multi = array_values(array_filter($agg, fn($a) => (int)$a['obras'] > 1));
    if ($multi) {
        $conclusiones[] = 'Tipos repetidos en varias obras (patrón sistémico, no puntual): '
            . implode(', ', array_map(fn($a) => ($tipos[$a['tipo']]['label'] ?? $a['tipo']) . ' en ' . (int)$a['obras'] . ' obras', $multi))
            . '. Traslada la lección al checklist de inicio de obra.';
    }
}

$extra = '<div class="kv"><p><b>Incidencias analizadas</b> ' . $totalInc . '</p><p><b>Abiertas / en curso</b> ' . $totalAbiertas . '</p></div>'
       . '<div class="section-title">Conclusiones (generadas desde los datos)</div><ul style="margin:4px 0 14px 16px;padding:0">';
foreach ($conclusiones as $c) $extra .= '<li style="margin-bottom:4px">' . s($c) . '</li>';
$extra .= '</ul><div class="section-title">Incidencias por tipo</div>';

if ($fmt === 'csv' || $fmt === 'xls') {
    // En formatos tabulares las conclusiones van como filas al final
    foreach ($conclusiones as $i => $c) $rows[] = ['CONCLUSIÓN ' . ($i + 1), $c, '', '', '', ''];
}

hue_export_emit($fmt, 'lecciones_aprendidas_' . date('Ymd'),
    ['Tipo de incidencia', 'Total', 'Abiertas', 'Resueltas', 'Resolución media', 'Obras afectadas'],
    $rows,
    ['title' => 'Lecciones aprendidas · Incidencias de obra · ' . $periodo, 'extra_html' => $extra]);
return;
