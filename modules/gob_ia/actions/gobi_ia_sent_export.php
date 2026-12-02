<?php
/**
 * gobi_ia_sent_export · Exporta el corpus de sentimiento (gob_sentimientos +
 * gob_interacciones clasificadas) con filtros sentimiento/tema/texto y periodo
 * sobre la fecha. Emite el fichero (gob_export_emit) y hace return;.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

[$desde, $hasta, $periodo] = gob_export_period($_POST + $_GET);
$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$cats  = gobi_sentimientos_cat();
$temas = gobi_temas_sentimiento();

$union = "SELECT s.entity_type AS origen, s.client_id, s.texto, s.sentimiento, s.tema, s.fecha
            FROM gob_sentimientos s
          UNION ALL
          SELECT 'interaccion', i.client_id, COALESCE(NULLIF(i.detalle,''), i.titulo), i.sentimiento, NULL,
                 COALESCE(i.fecha, date(i.created_at))
            FROM gob_interacciones i
           WHERE i.sentimiento IN ('positivo','negativo','neutral')";

$where = '1=1'; $params = []; $filtros = [];
$sent = (string)($_POST['sent'] ?? $_GET['sent'] ?? '');
if (isset($cats[$sent])) { $where .= ' AND c.sentimiento = ?'; $params[] = $sent; $filtros[] = 'Sentimiento: ' . $cats[$sent]['label']; }
$tema = (string)($_POST['tema'] ?? $_GET['tema'] ?? '');
if (isset($temas[$tema])) { $where .= ' AND c.tema = ?'; $params[] = $tema; $filtros[] = 'Tema: ' . $temas[$tema]['label']; }
$q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND c.texto LIKE ?'; $params[] = "%$q%"; $filtros[] = 'Texto: "' . $q . '"'; }
if ($desde) { $where .= ' AND date(c.fecha) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(c.fecha) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT c.* FROM ($union) c WHERE $where ORDER BY c.fecha DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $rows[] = [
        gob_date_es($r['fecha']),
        $r['client_id'] ? gob_client_name((int)$r['client_id']) : '',
        (string)$r['origen'],
        (string)$r['texto'],
        $cats[$r['sentimiento']]['label'] ?? $r['sentimiento'],
        $r['tema'] ? ($temas[$r['tema']]['label'] ?? $r['tema']) : '',
    ];
}

gob_export_emit($fmt, 'sentimiento_' . date('Ymd'),
    ['Fecha', 'Cliente', 'Origen', 'Texto', 'Sentimiento', 'Tema'],
    $rows,
    ['title' => 'Análisis de sentimiento · ' . $periodo, 'filters' => $filtros ? implode(' · ', $filtros) : 'Todo el corpus', 'orientation' => 'landscape']);
return;
