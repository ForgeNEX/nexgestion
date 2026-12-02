<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar', 'gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$laborId = (int) ($_POST['labor_id'] ?? 0);
$concept = trim((string) ($_POST['concept'] ?? ''));
$minutes = (int) ($_POST['minutes'] ?? 0);
$isPublic = isset($_POST['is_public']) ? 1 : 0;
require_once __DIR__ . '/../lib/cierre.php';
gtcie_ensure_schema($pdo);
// Tarifa y descuento solo cambian si llegan en el formulario (clientes antiguos no los envían).
$tarifaRaw = array_key_exists('hourly_rate', $_POST) ? trim(str_replace(',', '.', (string) $_POST['hourly_rate'])) : null;
$descuentoRaw = array_key_exists('descuento_pct', $_POST) ? min(100.0, max(0.0, (float) str_replace(',', '.', (string) $_POST['descuento_pct']))) : null;

if ($orderId <= 0 || $laborId <= 0 || $concept === '' || $minutes <= 0) {
    return ['ok' => false, 'error' => 'Concepto, minutos y orden son obligatorios.'];
}

try {
    $stmt = $pdo->prepare('UPDATE mod_gt_labor_entries SET concept = ?, minutes = ?, is_public = ?, hourly_rate = COALESCE(?, hourly_rate), descuento_pct = COALESCE(?, descuento_pct) WHERE id = ? AND work_order_id = ?');
    $stmt->execute([$concept, $minutes, $isPublic, $tarifaRaw !== null && is_numeric($tarifaRaw) && (float) $tarifaRaw >= 0 ? round((float) $tarifaRaw, 2) : null, $descuentoRaw, $laborId, $orderId]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se encontró la línea de mano de obra a actualizar.'];
    }
    return ['ok' => true, 'message' => 'Mano de obra actualizada.'];
} catch (Throwable $e) {
    error_log('update_labor gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la mano de obra.'];
}
