<?php
/** Elimina una importación de liquidación y sus líneas. Campo: id. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_conciliacion.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/tec_produccion.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Importación no indicada.'];
}
try {
    $pdo->beginTransaction();
    $ok = tec_prod_liquidacion_eliminar($pdo, $id);
    $pdo->commit();
    if (!$ok) {
        return ['ok' => false, 'error' => 'La importación ya no existe.'];
    }
    tec_log($pdo, 'importacion', $id, 'eliminar');
    return ['ok' => true, 'message' => 'Importación eliminada con sus líneas.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] liquidacion_eliminar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la importación.'];
}
