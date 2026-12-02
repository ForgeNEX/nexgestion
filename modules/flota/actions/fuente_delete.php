<?php
/**
 * FLOTA · Acción fuente_delete — elimina una fuente de adquisición.
 * Los vehículos que la usaban quedan con fuente_id = NULL (conservan su
 * origen_texto si lo tenían); no se toca ningún otro dato del vehículo.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);

$fuente = $id ? fl_fetch('fl_fuentes', $id) : null;
if (!$fuente) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La fuente no existe.']);
}

$st = $pdo->prepare('SELECT COUNT(*) FROM fl_vehiculos WHERE fuente_id = ?');
$st->execute([$id]);
$afectados = (int)$st->fetchColumn();

$pdo->prepare('UPDATE fl_vehiculos SET fuente_id = NULL WHERE fuente_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM fl_fuentes WHERE id = ?')->execute([$id]);

return fl_action_respond([
    'ok'  => true,
    'msg' => 'Fuente «' . $fuente['nombre'] . '» eliminada'
           . ($afectados ? ' (' . $afectados . ' vehículo(s) quedan sin fuente, conservando su texto de origen).' : '.'),
]);
