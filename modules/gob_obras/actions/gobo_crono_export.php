<?php
/**
 * NEX Obras · gob_obras · Export del cronograma de una obra (CSV/XLS/PDF) con dependencias
 * y estado de avance. Emite con gob_export_emit y hace return;.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$src    = array_merge($_GET, $_POST);
$obraId = (int)($src['obra_id'] ?? $src['id'] ?? 0);
$obra   = $obraId > 0 ? gob_fetch('gob_obras', $obraId) : null;
if (!$obra) { http_response_code(404); echo 'Obra no encontrada.'; return; }
$fmt = (string)($src['format'] ?? 'csv');

$st = $pdo->prepare('SELECT * FROM gob_crono_tareas WHERE obra_id = ? ORDER BY orden, fecha_inicio, id');
$st->execute([$obraId]);
$tareas  = $st->fetchAll();
$nombres = [];
foreach ($tareas as $t) $nombres[(int)$t['id']] = (string)$t['nombre'];

$hoy = date('Y-m-d');
$rows = [];
foreach ($tareas as $t) {
    $vencida = !$t['es_hito'] && $t['fecha_fin'] < $hoy && (float)$t['progreso_pct'] < 100;
    $rows[] = [
        $t['nombre'], $t['es_hito'] ? 'Hito' : 'Fase',
        gob_date_es($t['fecha_inicio']), gob_date_es($t['fecha_fin']),
        $t['responsable'] ?: '—',
        !empty($t['dependencia_id']) ? ($nombres[(int)$t['dependencia_id']] ?? '#' . $t['dependencia_id']) : '—',
        gob_pct($t['progreso_pct'], 0),
        $vencida ? 'VENCIDA' : ((float)$t['progreso_pct'] >= 100 ? 'Completada' : 'En plazo'),
    ];
}

gob_export_emit($fmt, 'cronograma_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $obra['numero']),
    ['Fase / hito', 'Tipo', 'Inicio', 'Fin', 'Responsable', 'Depende de', 'Progreso', 'Situación'],
    $rows,
    ['title' => 'Cronograma · ' . $obra['numero'] . ' · ' . $obra['nombre'],
     'filters' => 'Progreso de obra: ' . gob_pct($obra['progreso_pct'], 1)]);
return;
