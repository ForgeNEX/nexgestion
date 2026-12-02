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
    $st = $pdo->prepare('SELECT ticket_path FROM tec_combustible WHERE id = :id');
    $st->execute([':id' => $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) {
        return ['ok' => false, 'error' => 'El repostaje no existe.'];
    }
    $pdo->prepare('DELETE FROM tec_combustible WHERE id = :id')->execute([':id' => $id]);
    if (!empty($r['ticket_path']) && ($p = tec_ruta_subida('tickets', (string) $r['ticket_path']))) {
        @unlink($p);
    }
    tec_log($pdo, 'combustible', $id, 'eliminar');
    return ['ok' => true, 'message' => 'Repostaje eliminado.'];
} catch (Throwable $e) {
    error_log('[huerta_erp] combustible_eliminar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el repostaje.'];
}
