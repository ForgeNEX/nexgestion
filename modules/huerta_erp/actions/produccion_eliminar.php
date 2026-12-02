<?php
/** Elimina líneas de producción: ids[] (o id). */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_produccion.registrar', 'tec_produccion.validar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/tec_lib.php';

$ids = $_POST['ids'] ?? ($_POST['id'] ?? []);
$ids = is_array($ids) ? $ids : explode(',', (string) $ids);
$ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
if ($ids === []) {
    return ['ok' => false, 'error' => 'Selecciona al menos una línea.'];
}
try {
    $pdo->beginTransaction();
    $del = $pdo->prepare('DELETE FROM tec_produccion WHERE id = :id');
    $n = 0;
    foreach (array_slice($ids, 0, 5000) as $id) {
        $del->execute([':id' => $id]);
        $n += $del->rowCount();
    }
    $pdo->commit();
    tec_log($pdo, 'produccion', null, 'eliminar', $n . ' líneas: ' . implode(',', array_slice($ids, 0, 50)));
    return ['ok' => true, 'message' => $n . ' línea' . ($n === 1 ? '' : 's') . ' eliminada' . ($n === 1 ? '' : 's') . '.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] produccion_eliminar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar.'];
}
