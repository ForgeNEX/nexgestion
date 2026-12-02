<?php

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';

$guard = transfers_action_bootstrap($pdo);
if (!$guard['ok']) {
    return $guard;
}
$id = (int) ($_POST['reservation_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['status'] ?? '')));
if ($id <= 0 || !in_array($status, ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'], true)) {
    transfers_action_fail(422, 'Reserva o estado no válido.');
}
$stmt = $pdo->prepare('UPDATE mod_transfers_reservations SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
$stmt->execute([':status' => $status, ':id' => $id]);
transfers_action_redirect('admin.php?view=transfers_panel&open_id=' . $id . '&notice=status');
