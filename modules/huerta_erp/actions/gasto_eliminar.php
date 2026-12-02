<?php
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_lib.php';

try {
    $id = (int) ($_POST['id'] ?? 0);
    $st = $pdo->prepare('DELETE FROM tec_gastos WHERE id = :id');
    $st->execute([':id' => $id]);
    if ($st->rowCount() === 0) {
        return ['ok' => false, 'error' => 'El gasto no existe.'];
    }
    tec_log($pdo, 'gasto', $id, 'eliminar');
    return ['ok' => true, 'message' => 'Gasto eliminado.'];
} catch (Throwable $e) {
    error_log('[huerta_erp] gasto_eliminar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el gasto.'];
}
