<?php
/**
 * GOOGLE BUSINESS · foto_sugerencia — resuelve una foto propuesta por otro
 * módulo (estado 'sugerida', sugerida_por = módulo origen).
 *   accion=aceptar  → estado 'subida' con la categoría elegida + historial +
 *                     completitud (+ tarea si la ficha es de cuenta manual).
 *   accion=rechazar → estado 'rechazada' + historial.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_fotos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo  = $GLOBALS['pdo'];
$id   = (int)($_POST['id'] ?? 0);
$foto = $id > 0 ? gb_fetch('gb_fotos', $id) : null;
if (!$foto) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Foto no encontrada.']);
}
if ((string)$foto['estado'] !== 'sugerida') {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esta foto ya no está pendiente de revisión.']);
}

$accion    = (string)($_POST['accion'] ?? '');
$listingId = (int)$foto['listing_id'];
$origen    = (string)($foto['sugerida_por'] ?: 'otro módulo');
$nombre    = (string)($foto['filename'] ?: '#' . $id);

if ($accion === 'aceptar') {
    $cats      = gb_categorias_foto();
    $categoria = (string)($_POST['categoria'] ?? (string)$foto['categoria']);
    if (!isset($cats[$categoria])) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Elige una categoría válida para aceptar la foto.']);
    }
    $ahora = date('Y-m-d H:i:s');
    $pdo->prepare("UPDATE gb_fotos SET estado = 'subida', categoria = ?, fecha_subida = ? WHERE id = ?")
        ->execute([$categoria, $ahora, $id]);
    gb_historial_log($listingId, 'foto', 'Sugerencia de ' . $origen, 'sugerida',
        'Foto «' . $nombre . '» aceptada en ' . $cats[$categoria]['label']);
    gb_completitud_refresh($listingId);

    $tareaCreada = false;
    if (gb_listing_es_manual($listingId)) {
        $l = gb_listing($listingId);
        gb_tarea_crear($listingId,
            'Subir foto aceptada a Google (' . $cats[$categoria]['label'] . ')',
            'Ficha «' . (string)($l['nombre'] ?? ('#' . $listingId)) . '»: subir a Google Business Profile la foto «' . $nombre
            . '» sugerida por ' . $origen . '.',
            'cambio');
        $tareaCreada = true;
    }
    return gb_action_respond([
        'ok'   => true,
        'type' => 'success',
        'msg'  => 'Sugerencia aceptada: foto añadida a ' . $cats[$categoria]['label'] . '.'
                . ($tareaCreada ? ' Añadida a tareas pendientes (cuenta manual).' : ''),
    ]);
}

if ($accion === 'rechazar') {
    $pdo->prepare("UPDATE gb_fotos SET estado = 'rechazada' WHERE id = ?")->execute([$id]);
    gb_historial_log($listingId, 'foto', 'Sugerencia de ' . $origen, 'sugerida', 'Foto «' . $nombre . '» rechazada');
    return gb_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Sugerencia rechazada.']);
}

return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Acción no válida (aceptar | rechazar).']);
