<?php
/**
 * FLOTA · Acción vehiculo_ubicacion — edición inline de la ubicación física.
 * Guarda zona + posición y registra historial tipo 'campo'
 * («Ubicación», "Zona / Posición" anterior → nueva).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id       = (int)($_POST['id'] ?? 0);
$zona     = trim((string)($_POST['ubicacion_zona'] ?? ''));
$posicion = trim((string)($_POST['ubicacion_posicion'] ?? ''));

$vehiculo = $id ? fl_vehiculo($id) : null;
if (!$vehiculo) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El vehículo no existe o fue eliminado.']);
}

$fmt = function (?string $z, ?string $p): string {
    $z = trim((string)$z); $p = trim((string)$p);
    if ($z === '' && $p === '') return '—';
    return ($z !== '' ? $z : '—') . ' / ' . ($p !== '' ? $p : '—');
};
$oldTxt = $fmt($vehiculo['ubicacion_zona'] ?? '', $vehiculo['ubicacion_posicion'] ?? '');
$newTxt = $fmt($zona, $posicion);

$pdo->prepare('UPDATE fl_vehiculos SET ubicacion_zona = ?, ubicacion_posicion = ?, updated_at = ? WHERE id = ?')
    ->execute([$zona !== '' ? $zona : null, $posicion !== '' ? $posicion : null, fl_now(), $id]);

if ($oldTxt !== $newTxt) {
    fl_historial_log($id, 'campo', 'Ubicación', $oldTxt, $newTxt);
}

return fl_action_respond(['ok' => true, 'msg' => 'Ubicación actualizada.']);
