<?php
/**
 * GOOGLE BUSINESS · Acción horario_especial_delete — elimina un horario
 * especial por fecha (Sección 3). Deja traza en gb_historial (tipo 'horario')
 * y crea tarea si la cuenta es manual.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listing.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$e  = $id ? gb_fetch('gb_horarios_especiales', $id) : null;
if (!$e) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El horario especial no existe o ya fue eliminado.']);
}
$listingId = (int)$e['listing_id'];
$l = gb_listing($listingId);
if (!$l) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha asociada no existe o fue eliminada.']);
}

$txt = ((string)($e['nombre'] ?? '') !== '' ? $e['nombre'] . ' · ' : '')
     . ((int)$e['cerrado'] === 1 ? 'Cerrado' : (string)$e['apertura'] . '–' . (string)$e['cierre']);

$pdo->prepare('DELETE FROM gb_horarios_especiales WHERE id = ?')->execute([$id]);
gb_historial_log($listingId, 'horario', 'Horario especial ' . gb_date_es((string)$e['fecha']), $txt, 'Eliminado');

$msg = 'Horario especial del ' . gb_date_es((string)$e['fecha']) . ' eliminado.';
if (gb_listing_es_manual($listingId)) {
    gb_tarea_crear($listingId, 'Quitar horario especial en Google · ' . $l['nombre'],
        'Eliminar en Google Business Profile el horario especial del ' . gb_date_es((string)$e['fecha']) . ' (' . $txt . ').',
        'cambio');
    $msg .= ' Añadido a tareas pendientes (cuenta manual).';
}

return gb_action_respond(['ok' => true, 'msg' => $msg]);
