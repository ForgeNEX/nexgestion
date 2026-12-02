<?php
/**
 * Elimina órdenes (ids[] o id). Las certificadas no se borran. La producción ya registrada
 * se conserva (queda sin enlace a la orden, con su ID de orden en texto); equipos y movimientos
 * también se desenlazan. Visitas, partidas y adjuntos de reformas se borran con la orden.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ordenes.gestionar', 'tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_fibra.php';

try {
    $ids = tec_fib_ids($_POST);
    if ($ids === []) {
        return ['ok' => false, 'error' => 'No hay órdenes seleccionadas.'];
    }
    $n = 0;
    $bloq = 0;
    $pdo->beginTransaction();
    foreach (tec_fib_ordenes_por_ids($pdo, $ids) as $o) {
        if ((string) $o['estado'] === 'certificada') {
            $bloq++;
            continue;
        }
        $oid = (int) $o['id'];
        foreach (['tec_orden_visitas', 'tec_orden_partidas', 'tec_orden_adjuntos'] as $t) {
            $pdo->prepare("DELETE FROM $t WHERE orden_id = :o")->execute([':o' => $oid]);
        }
        foreach (['tec_produccion', 'tec_equipos', 'tec_movimientos'] as $t) {
            $pdo->prepare("UPDATE $t SET orden_id = NULL WHERE orden_id = :o")->execute([':o' => $oid]);
        }
        $pdo->prepare('DELETE FROM tec_ordenes WHERE id = :id')->execute([':id' => $oid]);
        tec_log($pdo, 'orden', $oid, 'eliminar', (string) $o['codigo_externo']);
        $n++;
    }
    $pdo->commit();
    if ($n === 0 && $bloq === 0) {
        return ['ok' => false, 'error' => 'Las órdenes ya no existen.'];
    }
    if ($n === 0 && $bloq > 0) {
        return ['ok' => false, 'error' => 'Las órdenes certificadas no se pueden eliminar.'];
    }
    return ['ok' => true, 'message' => $n . ' ' . ($n === 1 ? 'orden eliminada' : 'órdenes eliminadas') . '.' . ($bloq ? ' ' . $bloq . ' certificada(s) se conservan.' : '')];
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] orden_eliminar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar: ' . $e->getMessage()];
}
