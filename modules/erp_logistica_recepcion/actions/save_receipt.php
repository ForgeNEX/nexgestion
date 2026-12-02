<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_recepcion_action_bootstrap(__FILE__, ['erp_log_recepcion_entradas.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_receipts_ensure_schema($pdo);

$purchaseOrderId = (int) ($_POST['purchase_order_id'] ?? 0);
$lineIds = $_POST['line_id'] ?? [];
$receiveQtys = $_POST['receive_quantity'] ?? [];
$receivedAt = trim((string) ($_POST['received_at'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if (!is_array($lineIds)) {
    $lineIds = [$lineIds];
}
if (!is_array($receiveQtys)) {
    $receiveQtys = [$receiveQtys];
}

$lineMap = [];
$count = max(count($lineIds), count($receiveQtys));
for ($i = 0; $i < $count; $i++) {
    $lineId = (int) ($lineIds[$i] ?? 0);
    $qty = $receiveQtys[$i] ?? 0;
    if ($lineId > 0) {
        $lineMap[$lineId] = $qty;
    }
}

try {
    $pdo->beginTransaction();
    $result = erp_receipts_create_from_purchase_order(
        $pdo,
        $purchaseOrderId,
        $lineMap,
        $receivedAt !== '' ? $receivedAt : null,
        $notes !== '' ? $notes : null,
        $currentUserId
    );
    $pdo->commit();
    return ['ok' => true, 'message' => 'Albarán ' . $result['receipt_number'] . ' registrado correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP recepcion save_receipt: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo registrar la recepción.'];
}
