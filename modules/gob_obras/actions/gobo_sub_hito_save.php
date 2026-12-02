<?php
/**
 * NEX Obras · gob_obras · Hitos de pago de subcontrata (gob_subcontrata_hitos).
 *  - op=pagado: marca/desmarca el pago. Al PAGAR imputa coste real a la obra
 *    vía gob_coste_add(categoria 'subcontratas', origen 'subcontrata',
 *    origen_id = id del hito) — idempotente por índice único. Al DESHACER el
 *    pago retira el apunte del libro.
 *  - sin op: alta/edición del hito (concepto, importe, fecha).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$op = (string)($_POST['op'] ?? '');

if ($op === 'pagado') {
    $id   = (int)($_POST['id'] ?? 0);
    $hito = $id > 0 ? gob_fetch('gob_subcontrata_hitos', $id) : null;
    if (!$hito) return ['ok' => false, 'msg' => 'El hito no existe.', 'type' => 'error'];
    $sub = gob_fetch('gob_subcontratas', (int)$hito['subcontrata_id']);
    if (!$sub) return ['ok' => false, 'msg' => 'La subcontrata del hito no existe.', 'type' => 'error'];
    $pagado = (int)($_POST['pagado'] ?? 1) === 1 ? 1 : 0;

    try {
        if ($pagado) {
            $pagadoAt = $hito['pagado_at'] ?: date('Y-m-d H:i:s');
            $pdo->prepare('UPDATE gob_subcontrata_hitos SET pagado = 1, pagado_at = ? WHERE id = ?')->execute([$pagadoAt, $id]);
            $prov = gob_fetch('gob_proveedores', (int)$sub['proveedor_id']); // null sin módulo Compras
            gob_coste_add($pdo, (int)$sub['obra_id'], 'subcontratas', 'subcontrata', $id,
                'Hito subcontrata ' . ($prov['nombre'] ?? ((int)$sub['proveedor_id'] > 0 ? '#' . $sub['proveedor_id'] : 'externa')) . ': ' . $hito['concepto'],
                (float)$hito['importe'], $hito['fecha'] ?: date('Y-m-d'));
            gob_audit('obras', 'gob_subcontrata_hitos', $id, 'pagar', 'pagado', '0', '1');
            return ['ok' => true, 'msg' => 'Hito pagado: ' . gob_money($hito['importe']) . ' imputados a costes de subcontratas.', 'type' => 'success'];
        }
        $pdo->prepare('UPDATE gob_subcontrata_hitos SET pagado = 0, pagado_at = NULL WHERE id = ?')->execute([$id]);
        gob_coste_delete_origen($pdo, 'subcontrata', $id); // contrato de base (misma tabla, propia)
        gob_audit('obras', 'gob_subcontrata_hitos', $id, 'despagar', 'pagado', '1', '0');
        return ['ok' => true, 'msg' => 'Pago deshecho: coste retirado del libro de la obra.', 'type' => 'success'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Error al actualizar el pago: ' . $e->getMessage(), 'type' => 'error'];
    }
}

// Alta / edición del hito
$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? gob_fetch('gob_subcontrata_hitos', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'El hito no existe.', 'type' => 'error'];

$subId = $prev ? (int)$prev['subcontrata_id'] : (int)($_POST['subcontrata_id'] ?? 0);
if (!gob_fetch('gob_subcontratas', $subId)) return ['ok' => false, 'msg' => 'La subcontrata no existe.', 'type' => 'error'];

$concepto = trim((string)($_POST['concepto'] ?? ''));
$importe  = gob_dec($_POST['importe'] ?? null);
$fecha    = trim((string)($_POST['fecha'] ?? '')) ?: null;

$errors = [];
if ($concepto === '') $errors['concepto'] = 'Indica el concepto del hito.';
if ($importe === null || $importe <= 0) $errors['importe'] = 'Importe del hito obligatorio y mayor que 0.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE gob_subcontrata_hitos SET concepto=?, importe=?, fecha=? WHERE id=?')
            ->execute([$concepto, round($importe, 2), $fecha, $id]);
        // Si el hito ya estaba pagado, sincroniza el apunte del libro (idempotente)
        if (!empty($prev['pagado'])) {
            $sub  = gob_fetch('gob_subcontratas', $subId);
            $prov = gob_fetch('gob_proveedores', (int)$sub['proveedor_id']); // null sin módulo Compras
            gob_coste_add($pdo, (int)$sub['obra_id'], 'subcontratas', 'subcontrata', $id,
                'Hito subcontrata ' . ($prov['nombre'] ?? ((int)$sub['proveedor_id'] > 0 ? '#' . $sub['proveedor_id'] : 'externa')) . ': ' . $concepto,
                (float)$importe, $fecha ?: date('Y-m-d'));
        }
        gob_audit('obras', 'gob_subcontrata_hitos', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO gob_subcontrata_hitos (subcontrata_id, concepto, importe, fecha, pagado) VALUES (?,?,?,?,0)')
            ->execute([$subId, $concepto, round($importe, 2), $fecha]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('obras', 'gob_subcontrata_hitos', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el hito: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Hito «' . $concepto . '» guardado (' . gob_money($importe) . ').', 'type' => 'success'];
