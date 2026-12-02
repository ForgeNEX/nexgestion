<?php
/**
 * GOOGLE BUSINESS · competidor_toggle — activa/desactiva la vigilancia de un
 * competidor (gb_competidores.activo). Los desactivados se conservan con su
 * historial pero salen de las comparativas y del radar.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_seo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$comp = $id ? gb_fetch('gb_competidores', $id) : null;
if (!$comp) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El competidor indicado no existe.']);
}

$nuevo = (int)$comp['activo'] === 1 ? 0 : 1;
$pdo->prepare('UPDATE gb_competidores SET activo = ?, updated_at = ? WHERE id = ?')
    ->execute([$nuevo, date('Y-m-d H:i:s'), $id]);

gb_historial_log((int)$comp['listing_id'], 'sistema',
    $nuevo ? 'Competidor en vigilancia' : 'Competidor pausado', (string)$comp['nombre'],
    $nuevo ? 'vigilar ON' : 'vigilar OFF');

return gb_action_respond(['ok' => true, 'activo' => $nuevo,
    'msg' => $nuevo
        ? 'Vigilancia de «' . $comp['nombre'] . '» activada.'
        : 'Vigilancia de «' . $comp['nombre'] . '» pausada (se conserva su historial).']);
