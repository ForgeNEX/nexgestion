<?php
/** Cambia el estado de una entrega de herramienta/EPI: id, estado (devuelto|perdido|sustituido|entregado), reponer=1 (devuelto → vuelve al almacén principal). POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_almacen.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$id = (int) ($_POST['id'] ?? 0);
$estado = trim((string) ($_POST['estado'] ?? ''));
if ($id <= 0 || !isset(tec_asignacion_estados()[$estado])) {
    return ['ok' => false, 'error' => 'Entrega o estado no válidos.'];
}
$st = $pdo->prepare('SELECT * FROM tec_asignaciones WHERE id = :id');
$st->execute([':id' => $id]);
$a = $st->fetch(PDO::FETCH_ASSOC);
if (!$a) {
    return ['ok' => false, 'error' => 'La entrega no existe.'];
}
if ((string) $a['estado'] === $estado) {
    return ['ok' => true, 'message' => 'Sin cambios.'];
}
try {
    tec_alm_tx($pdo, static function () use ($pdo, $a, $id, $estado) {
        $pdo->prepare('UPDATE tec_asignaciones SET estado = :e, fecha_devolucion = :d, updated_at = :u WHERE id = :id')
            ->execute([':e' => $estado, ':d' => $estado === 'entregado' ? null : tec_today(), ':u' => tec_now(), ':id' => $id]);
        if ($estado === 'devuelto' && !empty($_POST['reponer'])) {
            tec_stock_mover($pdo, (int) $a['articulo_id'], (float) $a['cantidad'] ?: 1.0, null, tec_almacen_principal_id($pdo), 'devolucion_almacen',
                ['tecnico_origen_id' => (int) $a['tecnico_id'], 'notas' => 'Devolución de entrega #' . $id]);
        }
    });
} catch (InvalidArgumentException | RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}
tec_log($pdo, 'asignacion', $id, $estado, '', (int) $a['tecnico_id']);
return ['ok' => true, 'message' => 'Entrega marcada como ' . mb_strtolower(tec_asignacion_estados()[$estado]['label']) . '.'];
