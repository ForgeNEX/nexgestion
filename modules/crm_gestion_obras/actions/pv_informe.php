<?php
/**
 * CORECONS · INFORME DE QUEJAS RECURRENTES (postventa): agregado del histórico
 * de incidencias ambito='postventa' por TIPO y por OBRA. Patrón: un tipo con
 * ≥2 incidencias es recurrente y genera una propuesta de mejora derivada de
 * los datos reales (nada inventado: sin incidencias, el informe lo dice).
 * Salida go_pdf_shell (format=pdf, por defecto) o CSV/XLS vía go_export_emit;
 * hace return; (no-array) porque el body ya está emitido.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa.exportar'], ['GET', 'POST']);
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
[$desde, $hasta, $periodo] = go_export_period($src);

$where = "i.ambito = 'postventa'"; $params = [];
if ($desde !== null) { $where .= ' AND date(i.created_at) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(i.created_at) <= ?'; $params[] = $hasta; }

// ── Agregado por tipo ────────────────────────────────────────────────────────
$st = $pdo->prepare("SELECT i.tipo,
                            COUNT(*)                                                                        AS total,
                            SUM(CASE WHEN i.estado IN ('abierta','en_curso') THEN 1 ELSE 0 END)             AS abiertas,
                            SUM(CASE WHEN i.estado IN ('resuelta','cerrada') THEN 1 ELSE 0 END)             AS resueltas,
                            AVG(CASE WHEN i.fecha_resolucion IS NOT NULL
                                     THEN " . go_sql_datediff($pdo, 'i.fecha_resolucion', 'i.created_at') . " END) AS dias_medios,
                            COUNT(DISTINCT i.obra_id)                                                       AS obras
                       FROM go_incidencias i WHERE $where
                      GROUP BY i.tipo ORDER BY total DESC");
$st->execute($params);
$porTipo = $st->fetchAll();

// ── Agregado por obra ────────────────────────────────────────────────────────
$st = $pdo->prepare("SELECT i.obra_id, o.numero AS obra_numero, o.nombre AS obra_nombre, c.name AS cliente,
                            COUNT(*) AS total,
                            SUM(CASE WHEN i.estado IN ('abierta','en_curso') THEN 1 ELSE 0 END) AS abiertas
                       FROM go_incidencias i
                       LEFT JOIN go_obras o ON o.id = i.obra_id
                       LEFT JOIN clients c ON c.id = i.client_id
                      WHERE $where
                      GROUP BY i.obra_id ORDER BY total DESC");
$st->execute($params);
$porObra = $st->fetchAll();

$tipos = go_tipos_incidencia();
$totalInc = 0; $totalAbiertas = 0;
foreach ($porTipo as $a) { $totalInc += (int)$a['total']; $totalAbiertas += (int)$a['abiertas']; }

// ── Propuestas de mejora generadas de los datos (tipo recurrente = ≥2) ──────
$propuestasTipo = [
    'humedades'           => 'revisar la impermeabilización y los sellados de zonas húmedas en el checklist de entrega',
    'acabados'            => 'añadir un repaso final de acabados con el cliente antes de firmar la entrega',
    'defecto_instalacion' => 'realizar pruebas de funcionamiento de todas las instalaciones (y boletines) antes de entregar',
    'estructural'         => 'programar una inspección técnica estructural adicional previa a la entrega (garantía LOE 10 años)',
    'suministro'          => 'auditar a los proveedores implicados y homologar materiales alternativos',
    'seguridad'           => 'reforzar la revisión de protecciones y elementos de seguridad en la recepción de obra',
    'otro'                => 'analizar caso a caso en el comité de calidad las incidencias sin patrón claro',
];
$conclusiones = [];
if (!$porTipo) {
    $conclusiones[] = 'No hay incidencias de postventa registradas en el periodo: sin datos no se detectan patrones de quejas.';
} else {
    $recurrentes = array_values(array_filter($porTipo, fn($a) => (int)$a['total'] >= 2));
    if (!$recurrentes) {
        $conclusiones[] = 'Ningún tipo alcanza 2 incidencias en el periodo: no hay quejas recurrentes, solo casos aislados.';
    }
    foreach ($recurrentes as $a) {
        $lbl = $tipos[$a['tipo']]['label'] ?? $a['tipo'];
        $c = 'RECURRENTE: «' . $lbl . '» acumula ' . (int)$a['total'] . ' incidencias';
        $c .= (int)$a['obras'] > 1 ? ' repartidas en ' . (int)$a['obras'] . ' obras (patrón sistémico)' : ' en una misma obra';
        $c .= ' → propuesta: ' . ($propuestasTipo[$a['tipo']] ?? $propuestasTipo['otro']) . '.';
        $conclusiones[] = $c;
    }
    $lentas = array_values(array_filter($porTipo, fn($a) => $a['dias_medios'] !== null && (float)$a['dias_medios'] > 15));
    if ($lentas) {
        $conclusiones[] = 'Resolución lenta (>15 días de media) en: '
            . implode(', ', array_map(fn($a) => ($tipos[$a['tipo']]['label'] ?? $a['tipo']) . ' (' . number_format((float)$a['dias_medios'], 1, ',', '.') . ' d)', $lentas))
            . ' → define plazos de respuesta postventa por tipo.';
    }
    if ($totalAbiertas > 0) {
        $conclusiones[] = 'Quedan ' . $totalAbiertas . ' incidencia(s) de postventa abiertas o en curso: revisa responsables y fechas límite.';
    } else {
        $conclusiones[] = 'Todas las incidencias de postventa del periodo están resueltas o cerradas.';
    }
    $obraTop = $porObra[0] ?? null;
    if ($obraTop && (int)$obraTop['total'] >= 2) {
        $conclusiones[] = 'La obra con más quejas es ' . ($obraTop['obra_numero'] ?? '—') . ' · ' . ($obraTop['obra_nombre'] ?? '')
            . ' (' . (int)$obraTop['total'] . ' incidencias): revisa a los subcontratistas y materiales usados en esa obra.';
    }
}

// ── Filas por tipo (tabla principal) ─────────────────────────────────────────
$rows = [];
foreach ($porTipo as $a) {
    $rows[] = [
        $tipos[$a['tipo']]['label'] ?? $a['tipo'],
        (int)$a['total'],
        (int)$a['total'] >= 2 ? 'SÍ' : 'no',
        (int)$a['abiertas'], (int)$a['resueltas'],
        $a['dias_medios'] !== null ? number_format((float)$a['dias_medios'], 1, ',', '.') . ' días' : 'sin resoluciones',
        (int)$a['obras'],
    ];
}

// ── Bloques extra del PDF: resumen + conclusiones + tabla por obra ───────────
$extra = '<div class="kv"><p><b>Incidencias analizadas</b> ' . $totalInc . '</p><p><b>Abiertas / en curso</b> ' . $totalAbiertas . '</p></div>'
       . '<div class="section-title">Propuestas de mejora (generadas desde los datos)</div><ul style="margin:4px 0 14px 16px;padding:0">';
foreach ($conclusiones as $c) $extra .= '<li style="margin-bottom:4px">' . s($c) . '</li>';
$extra .= '</ul>';
if ($porObra) {
    $extra .= '<div class="section-title">Quejas por obra</div><table><thead><tr><th>Obra</th><th>Cliente</th><th>Incidencias</th><th>Abiertas</th></tr></thead><tbody>';
    foreach ($porObra as $o) {
        $extra .= '<tr><td>' . s(($o['obra_numero'] ?? '—') . ' · ' . ($o['obra_nombre'] ?? '')) . '</td><td>' . s($o['cliente'] ?? '—') . '</td>'
                . '<td>' . (int)$o['total'] . '</td><td>' . (int)$o['abiertas'] . '</td></tr>';
    }
    $extra .= '</tbody></table>';
}
$extra .= '<div class="section-title">Quejas por tipo</div>';

if ($fmt === 'csv' || $fmt === 'xls') {
    // En formatos tabulares, obras y propuestas van como filas al final
    foreach ($porObra as $o) {
        $rows[] = ['OBRA: ' . ($o['obra_numero'] ?? '—') . ' · ' . ($o['obra_nombre'] ?? ''), (int)$o['total'], '', (int)$o['abiertas'], '', '', ($o['cliente'] ?? '—')];
    }
    foreach ($conclusiones as $i => $c) $rows[] = ['PROPUESTA ' . ($i + 1), $c, '', '', '', '', ''];
}

go_export_emit($fmt, 'quejas_recurrentes_' . date('Ymd'),
    ['Tipo de queja', 'Total', 'Recurrente (≥2)', 'Abiertas', 'Resueltas', 'Resolución media', 'Obras afectadas'],
    $rows,
    ['title' => 'Informe de quejas recurrentes · Postventa · ' . $periodo, 'extra_html' => $extra]);
return;
