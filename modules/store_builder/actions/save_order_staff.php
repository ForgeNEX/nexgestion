<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_orders.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once dirname(__DIR__) . '/lib/schema.php';
store_builder_ensure_schema($pdo);

$id = (int) ($_POST['id'] ?? 0);
$staffStatus = strtolower(trim((string) ($_POST['staff_status'] ?? 'new')));
$allowed = ['new', 'reviewed', 'packed', 'fulfilled', 'cancelled'];
if (!in_array($staffStatus, $allowed, true)) {
    $staffStatus = 'new';
}
$internalNotes = trim((string) ($_POST['internal_notes'] ?? ''));

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Pedido inválido.'];
}

try {
    $stmt = $pdo->prepare("
        UPDATE mod_store_builder_orders
        SET staff_status = :staff_status,
            internal_notes = :internal_notes,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $stmt->execute([
        ':staff_status' => $staffStatus,
        ':internal_notes' => $internalNotes !== '' ? $internalNotes : null,
        ':id' => $id,
    ]);
    return ['ok' => true, 'message' => 'Ficha comercial actualizada.'];
} catch (Throwable $e) {
    error_log('store_builder save_order_staff: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la ficha comercial del pedido.'];
}
