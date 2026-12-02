<?php
/**
 * FLOTA · Acción estado_delete — elimina un estado custom del ciclo de vida.
 * Los de sistema (es_sistema=1) NUNCA se borran. Si hay vehículos en ese estado
 * y no llega destino_id → responde {ok:false, requiere_destino:true, vehiculos:N}
 * para que la vista pida el estado destino; con destino_id válido reasigna cada
 * vehículo (con entrada de historial tipo 'estado') y borra el estado.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id        = (int)($_POST['id'] ?? 0);
$destinoId = (int)($_POST['destino_id'] ?? 0);

$estado = $id ? fl_fetch('fl_estados', $id) : null;
if (!$estado) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El estado no existe.']);
}
if ((int)$estado['es_sistema'] === 1) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Los estados de sistema no se pueden eliminar (puedes renombrarlos, recolorearlos o desactivarlos).']);
}

// Vehículos que usan este estado (incluidos los borrados en soft-delete: también
// hay que reasignarlos para no dejar referencias huérfanas).
$st = $pdo->prepare('SELECT id, deleted_at FROM fl_vehiculos WHERE estado_id = ?');
$st->execute([$id]);
$vehiculos = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

if ($vehiculos && $destinoId <= 0) {
    $activos = count(array_filter($vehiculos, fn($v) => empty($v['deleted_at'])));
    return fl_action_respond([
        'ok'               => false,
        'requiere_destino' => true,
        'vehiculos'        => count($vehiculos),
        'msg'              => 'Hay ' . count($vehiculos) . ' vehículo(s) en el estado «' . $estado['nombre'] . '»'
                            . ($activos !== count($vehiculos) ? ' (' . $activos . ' activos)' : '')
                            . '. Elige a qué estado moverlos antes de eliminarlo.',
    ]);
}

if ($vehiculos) {
    $destino = fl_fetch('fl_estados', $destinoId);
    if (!$destino || $destinoId === $id) {
        return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El estado destino no es válido.']);
    }
    if ((int)$destino['activo'] !== 1) {
        return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El estado destino está inactivo: elige un estado activo.']);
    }
    $ahora = fl_now();
    $upd = $pdo->prepare('UPDATE fl_vehiculos SET estado_id = ?, updated_at = ? WHERE id = ?');
    foreach ($vehiculos as $v) {
        $upd->execute([$destinoId, $ahora, (int)$v['id']]);
        fl_historial_log((int)$v['id'], 'estado', 'Estado', $estado['nombre'], $destino['nombre'] . ' (estado «' . $estado['nombre'] . '» eliminado)');
    }
}

$pdo->prepare('DELETE FROM fl_estados WHERE id = ?')->execute([$id]);

return fl_action_respond([
    'ok'  => true,
    'msg' => 'Estado «' . $estado['nombre'] . '» eliminado'
           . ($vehiculos ? ' y ' . count($vehiculos) . ' vehículo(s) reasignados.' : '.'),
]);
