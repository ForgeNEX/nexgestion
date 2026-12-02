<?php
/**
 * Reasigna (en bloque) órdenes a un técnico. tecnico_id = 0 las deja sin técnico.
 * La producción pendiente ligada a la orden se mueve con ella; si la orden ya estaba realizada
 * y aún no tenía producción, se genera para el nuevo técnico.
 * POST: ids[]|id, tecnico_id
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
    if (!array_key_exists('tecnico_id', $_POST)) {
        return ['ok' => false, 'error' => 'Elige el técnico al que asignar las órdenes.'];
    }
    $tid = (int) $_POST['tecnico_id'];
    $tec = $tid > 0 ? tec_tecnico($pdo, $tid) : null;
    if ($tid > 0 && !$tec) {
        return ['ok' => false, 'error' => 'El técnico elegido no existe.'];
    }
    $n = 0;
    $prod = 0;
    $pdo->beginTransaction();
    foreach (tec_fib_ordenes_por_ids($pdo, $ids) as $o) {
        if ((int) $o['tecnico_id'] === $tid) {
            continue;
        }
        $pdo->prepare('UPDATE tec_ordenes SET tecnico_id = :t, updated_at = :u WHERE id = :id')
            ->execute([':t' => $tid > 0 ? $tid : null, ':u' => tec_now(), ':id' => (int) $o['id']]);
        if ($tid > 0) {
            $pdo->prepare("UPDATE tec_produccion SET tecnico_id = :t, updated_at = :u WHERE orden_id = :o AND estado = 'pendiente'")
                ->execute([':t' => $tid, ':u' => tec_now(), ':o' => (int) $o['id']]);
            if (in_array((string) $o['estado'], ['realizado', 'certificada'], true) && (int) $o['produccion_generada'] !== 1
                && tec_orden_generar_produccion($pdo, (int) $o['id'], 'orden') !== null) {
                $prod++;
            }
        }
        tec_log($pdo, 'orden', (int) $o['id'], 'asignar', (string) $o['codigo_externo'] . ' → ' . ($tec ? tec_tecnico_nombre($tec) : 'sin técnico'), $tid > 0 ? $tid : null);
        $n++;
    }
    $pdo->commit();
    $msg = $n . ' ' . ($n === 1 ? 'orden asignada' : 'órdenes asignadas') . ' a ' . ($tec ? tec_tecnico_nombre($tec) : 'nadie (sin técnico)') . '.';
    if ($prod) {
        $msg .= ' ' . $prod . ' producción(es) generada(s).';
    }
    return ['ok' => true, 'message' => $msg];
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] orden_asignar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reasignar: ' . $e->getMessage()];
}
