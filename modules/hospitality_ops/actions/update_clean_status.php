<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_limpieza.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_POST['id'] ?? 0);
$cleanStatus = trim((string) ($_POST['clean_status'] ?? ''));
$returnDate = trim((string) ($_POST['return_date'] ?? date('Y-m-d')));

if ($id <= 0 || !isset(hos_clean_status_options()[$cleanStatus])) {
    return ['ok' => false, 'error' => 'Actualización de limpieza no válida.'];
}

$nextUnitStatus = null;
if ($cleanStatus === 'pending' || $cleanStatus === 'in_progress') {
    $nextUnitStatus = 'pending_cleaning';
} elseif ($cleanStatus === 'done' || $cleanStatus === 'reviewed') {
    $nextUnitStatus = 'available';
}

$unit = hos_fetch_unit($pdo, $id);
if (!$unit) {
    return ['ok' => false, 'error' => 'La habitación indicada no existe.'];
}
if (in_array($cleanStatus, ['done', 'reviewed'], true) && hos_reservation_has_active_stay($pdo, $id)) {
    return ['ok' => false, 'error' => 'No se puede liberar una habitación con una estancia activa.'];
}

try {
    if ($nextUnitStatus !== null) {
        $stmt = $pdo->prepare("
            UPDATE res_units
            SET clean_status = ?, status = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$cleanStatus, $nextUnitStatus, $id]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE res_units
            SET clean_status = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$cleanStatus, $id]);
    }
    $_GET['date'] = $returnDate;
    return ['ok' => true, 'message' => 'Estado de limpieza actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar el estado de limpieza.'];
}
