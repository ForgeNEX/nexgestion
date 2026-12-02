<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_informes.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * INFORMES · exporta el informe activo (CSV/Excel/PDF) usando el mismo
 * cs_report_build() que la vista, para que página y documento cuadren.
 * Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_informes.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$reports = cs_reports();
$repKey = (string)($src['rep'] ?? 'produccion_agente');
if (!isset($reports[$repKey])) $repKey = 'produccion_agente';
$rep    = $reports[$repKey];
$format = in_array(($src['format'] ?? 'pdf'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'pdf';

[$from, $to, $periodLabel] = cs_report_period($src);
$result = cs_report_build($pdo, $repKey, $from, $to, $src);

$header = $result['header'] ?? [];
$rows   = $result['rows'] ?? [];

// Los KPIs del informe (si los hay) encabezan el PDF.
$extra = '';
if ($format === 'pdf' && !empty($result['kpis'])) {
    $extra = '<div class="kv">';
    foreach ($result['kpis'] as $k) {
        $extra .= '<p><b>' . s((string)$k['label']) . ':</b> ' . s((string)$k['value']) . '</p>';
    }
    $extra .= '</div>';
}

cs_export_emit($format, 'informe_' . $repKey . '_' . date('Ymd'), $header, $rows, [
    'title'       => 'Informe · ' . $rep['title'],
    'filters'     => 'Periodo: ' . $periodLabel,
    'orientation' => count($header) > 4 ? 'landscape' : 'portrait',
    'extra_html'  => $extra,
]);
return;
