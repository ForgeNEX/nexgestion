<?php
/** Contabilidad · elimina un gasto general del libro. POST: id. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_contabilidad.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Falta el gasto a eliminar.'];
}
try {
    $st = $pdo->prepare('DELETE FROM hue_gastos_generales WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        return ['ok' => false, 'error' => 'El gasto ya no existe.'];
    }
    return ['ok' => true, 'message' => 'Gasto eliminado.'];
} catch (Throwable $e) {
    error_log('[huerta_erp] gasto_general_eliminar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el gasto.'];
}
