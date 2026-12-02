<?php
/**
 * NEX Obras · gob_clientes360 — Elimina un cliente de la tabla core clients.
 * BORRADO FEDERADO sobre la suite: la cascada del monolito se reescribe como
 * bucle sobre un mapa estático tabla→columna_cliente de TODA la suite, con
 * DELETE/UPDATE solo si gob_table_exists (los hermanos ausentes se saltan sin
 * error). Conserva las validaciones de bloqueo del monolito (obras,
 * presupuestos o facturas asociados) SI su tabla existe, y audita en
 * gob_auditoria un resumen de lo borrado por tabla.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_clientes360_action_bootstrap(__FILE__, ['gobcl_clientes.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$cli = $id > 0 ? gob_fetch('clients', $id) : null;
if (!$cli) return ['ok' => false, 'msg' => 'El cliente no existe.', 'type' => 'error'];

// ── Bloqueo por trazabilidad (solo contra los hermanos instalados) ───────────
$refs = [];
foreach (['gob_obras' => 'obras', 'gob_presupuestos' => 'presupuestos', 'gob_facturas' => 'facturas'] as $tabla => $label) {
    if (!gob_table_exists($pdo, $tabla)) continue;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM $tabla WHERE client_id=?");
        $st->execute([$id]);
        $n = (int)$st->fetchColumn();
        if ($n > 0) $refs[] = $n . ' ' . $label;
    } catch (Throwable $e) { /* tabla ilegible → no bloquea */ }
}
if ($refs) {
    return ['ok' => false, 'msg' => 'No se puede eliminar: el cliente tiene ' . implode(', ', $refs) . ' asociados.', 'type' => 'error'];
}

// ── Cascada federada: mapa estático tabla → [columna_cliente, operación] ─────
// (mismas operaciones que cliente_delete.php del monolito: los registros
// comerciales huérfanos se desvinculan, los dependientes directos se borran)
$cascada = [
    'gob_interacciones' => ['client_id', 'delete'],  // propia (timeline 360)
    'gob_preventas'     => ['client_id', 'delete'],  // gob_reservas
    'gob_leads'         => ['client_id', 'nullify'], // gob_seguimientos
    'gob_oportunidades' => ['client_id', 'nullify'], // gob_seguimientos
];

try {
    $resumen = [];
    foreach ($cascada as $tabla => [$col, $op]) {
        if (!gob_table_exists($pdo, $tabla)) continue;
        if ($tabla === 'gob_interacciones') {
            // Además de client_id, las interacciones ancladas por entidad
            $st = $pdo->prepare("DELETE FROM gob_interacciones WHERE $col=? OR (entity_type='cliente' AND entity_id=?)");
            $st->execute([$id, $id]);
        } else {
            $st = $pdo->prepare($op === 'delete'
                ? "DELETE FROM $tabla WHERE $col=?"
                : "UPDATE $tabla SET $col=NULL WHERE $col=?");
            $st->execute([$id]);
        }
        $n = (int)$st->rowCount();
        if ($n > 0) $resumen[] = $tabla . ($op === 'nullify' ? ' desvinculadas' : ' borradas') . ': ' . $n;
    }
    $pdo->prepare("DELETE FROM clients WHERE id=?")->execute([$id]);

    // Limpieza de notificaciones del core, si el helper del core está presente
    foreach ([dirname(__DIR__, 2), dirname(__DIR__, 3)] as $__root) {
        $__nf = $__root . '/src/Notifications/core_activity_notifications.php';
        if (is_file($__nf)) { require_once $__nf; break; }
    }
    if (function_exists('core_notif_delete_entity_notifications')) {
        core_notif_delete_entity_notifications($pdo, 'client', $id);
    }
    gob_audit('crm', 'clients', $id, 'eliminar', 'name',
        $cli['name'], $resumen ? implode(' · ', $resumen) : 'sin registros asociados');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Cliente «' . $cli['name'] . '» eliminado.', 'type' => 'success'];
