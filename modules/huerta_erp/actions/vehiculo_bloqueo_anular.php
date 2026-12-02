<?php
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';

try {
    $id = (int) ($_POST['id'] ?? 0);
    $st = $pdo->prepare("UPDATE tec_vehiculo_bloqueos SET estado = 'anulado' WHERE id = :id AND estado = 'activo'");
    $st->execute([':id' => $id]);
    if ($st->rowCount() === 0) {
        return ['ok' => false, 'error' => 'El bloqueo no existe o ya estaba anulado.'];
    }
    tec_log($pdo, 'vehiculo_bloqueo', $id, 'anular');
    return ['ok' => true, 'message' => 'Bloqueo anulado.'];
} catch (Throwable $e) {
    error_log('[huerta_erp] vehiculo_bloqueo_anular: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo anular el bloqueo.'];
}
