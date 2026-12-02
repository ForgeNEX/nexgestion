<?php
/**
 * FLOTA · Acción matricula_check — comprobación en vivo de matrícula (GET).
 * Normaliza (mayúsculas, sin espacios ni guiones) y busca en fl_vehiculos
 * INCLUIDOS los borrados (soft delete), excluyendo el propio id al editar.
 * Respuesta: {ok, libre, msg} vía fl_action_respond (JSON con Accept JSON).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo_form.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$matricula = strtoupper(preg_replace('/[\s\-]+/u', '', (string)($_GET['matricula'] ?? '')));
$id        = (int)($_GET['id'] ?? 0);

if ($matricula === '') {
    return fl_action_respond(['ok' => true, 'libre' => false, 'msg' => 'Introduce una matrícula.']);
}

$st = $pdo->prepare("SELECT id FROM fl_vehiculos
                      WHERE UPPER(REPLACE(REPLACE(matricula, ' ', ''), '-', '')) = ? AND id <> ?");
$st->execute([$matricula, $id]);
$ocupada = (bool)$st->fetchColumn();

return fl_action_respond([
    'ok'    => true,
    'libre' => !$ocupada,
    'msg'   => $ocupada ? 'Ya existe un vehículo con esta matrícula' : 'Matrícula disponible',
]);
