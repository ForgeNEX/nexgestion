<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar', 'gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
$orderId = (int) ($_POST['work_order_id'] ?? 0);
$concept = trim((string) ($_POST['concept'] ?? ''));
$minutes = (int) ($_POST['minutes'] ?? 0);
$isPublic = isset($_POST['is_public']) ? 1 : 0;
require_once __DIR__ . '/../lib/tipos_taller.php';
require_once __DIR__ . '/../lib/cierre.php';
gtcie_ensure_schema($pdo);
// Tarifa: la tecleada o, si se deja vacía, la del tipo de orden / general del taller.
$tarifaRaw = trim(str_replace(',', '.', (string) ($_POST['hourly_rate'] ?? '')));
$descuentoPct = min(100.0, max(0.0, (float) str_replace(',', '.', (string) ($_POST['descuento_pct'] ?? 0))));

if ($orderId <= 0 || $concept === '' || $minutes <= 0) {
    return ['ok' => false, 'error' => 'Concepto, minutos y orden son obligatorios.'];
}

try {
    $ot = $pdo->prepare('SELECT order_type FROM mod_gt_work_orders WHERE id = ?');
    $ot->execute([$orderId]);
    $tarifa = is_numeric($tarifaRaw) && (float) $tarifaRaw >= 0 ? (float) $tarifaRaw : gt_tarifa_hora($pdo, (string) ($ot->fetchColumn() ?: ''));
    $stmt = $pdo->prepare('INSERT INTO mod_gt_labor_entries (work_order_id, concept, minutes, hourly_rate, descuento_pct, is_public) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$orderId, $concept, $minutes, round($tarifa, 2), $descuentoPct, $isPublic]);
    return ['ok' => true, 'message' => 'Mano de obra agregada.'];
} catch (Throwable $e) {
    error_log('save_labor gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la mano de obra.'];
}
