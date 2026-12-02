<?php
/**
 * gobp_pre_aplicar_banco · Aplica de UN CLIC el precio del Banco de precios a una
 * partida del presupuesto (antes la comparación "Verificar desviaciones" era solo
 * de lectura y había que copiar el importe a mano).
 *
 * El precio NO se toma del cliente: se vuelve a resolver en servidor con
 * gobp_precio_banco(codigo, descripcion) — el banco es la verdad, el navegador no.
 * Se actualiza precio_material, se recalcula unitario/importe y el PEM/PEC del
 * presupuesto con gobp_recalc_presupuesto, se marca fuente_precio='banco' y queda
 * traza en gob_audit (valor anterior → nuevo).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$partidaId = (int)($_POST['partida_id'] ?? $_POST['id'] ?? 0);
$p = $partidaId > 0 ? gob_fetch('gob_presupuesto_partidas', $partidaId) : null;
if (!$p) return ['ok' => false, 'msg' => 'Partida no encontrada.', 'type' => 'error'];

$pre = gob_fetch('gob_presupuestos', (int)$p['presupuesto_id']);
if (!$pre) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];
if (!in_array((string)$pre['estado'], ['borrador', 'pendiente_aprobacion', 'enviado'], true)) {
    return ['ok' => false, 'msg' => 'Un presupuesto ' . ((string)$pre['estado']) . ' no se puede modificar.', 'type' => 'error'];
}

$ban = gobp_precio_banco($pdo, (string)$p['codigo'], (string)$p['descripcion']);
if ($ban === null || (float)$ban['precio'] <= 0) {
    return ['ok' => false, 'msg' => 'Esta partida no tiene precio en el banco: no hay nada que aplicar (no se inventa un precio).', 'type' => 'error'];
}

$anterior = round((float)$p['precio_material'], 2);
$nuevo    = round((float)$ban['precio'], 2);
if (abs($nuevo - $anterior) < 0.005) {
    return ['ok' => true, 'sin_cambio' => true, 'msg' => 'La partida ya está al precio del banco (' . gob_money($nuevo) . ').', 'type' => 'info'];
}

try {
    $unitario = round($nuevo + (float)$p['precio_mano_obra'] + (float)$p['precio_indirecto'], 2);
    $importe  = round((float)$p['cantidad'] * $unitario, 2);
    $pdo->prepare('UPDATE gob_presupuesto_partidas
                      SET precio_material = ?, precio_unitario = ?, importe = ?, fuente_precio = ?, proveedor_id = NULL
                    WHERE id = ?')
        ->execute([$nuevo, $unitario, $importe, 'banco', $partidaId]);

    $tot = gobp_recalc_presupuesto($pdo, (int)$p['presupuesto_id']);

    $etiqueta = trim((string)$p['codigo']) !== '' ? (string)$p['codigo'] : 'partida #' . $partidaId;
    gob_audit('presupuestos', 'gob_presupuesto_partidas', $partidaId, 'aplicar_banco', 'precio_material', $anterior, $nuevo);
    gob_audit('presupuestos', 'gob_presupuestos', (int)$p['presupuesto_id'], 'editar', 'pec', null,
        $etiqueta . ' al precio del banco (' . $ban['fuente'] . '): ' . gob_money($anterior) . ' → ' . gob_money($nuevo));
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo aplicar el precio: ' . $e->getMessage(), 'type' => 'error'];
}

return [
    'ok'             => true,
    'partida_id'     => $partidaId,
    'precio_anterior'=> $anterior,
    'precio_nuevo'   => $nuevo,
    'precio_nuevo_fmt' => gob_money($nuevo),
    'pem'            => $tot['pem'],
    'pec'            => $tot['pec'],
    'pec_fmt'        => gob_money($tot['pec']),
    'msg'            => 'Precio del banco aplicado: ' . gob_money($anterior) . ' → ' . gob_money($nuevo)
                        . '. Nuevo PEC del presupuesto: ' . gob_money($tot['pec']) . '.',
    'type'           => 'success',
];
