<?php
/** Validación masiva de producción: ids[] + op=validar|rechazar|pendiente (+ motivo obligatorio al rechazar). */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_produccion.validar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/tec_produccion.php';

$ids = $_POST['ids'] ?? [];
$ids = is_array($ids) ? $ids : explode(',', (string) $ids);
$ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
$op = (string) ($_POST['op'] ?? 'validar');
$motivo = mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 500);
if ($ids === []) {
    return ['ok' => false, 'error' => 'Selecciona al menos una línea.'];
}
$estados = ['validar' => 'validado', 'rechazar' => 'rechazado', 'pendiente' => 'pendiente'];
if (!isset($estados[$op])) {
    return ['ok' => false, 'error' => 'Operación no válida.'];
}
if ($op === 'rechazar' && $motivo === '') {
    return ['ok' => false, 'error' => 'Indica el motivo del rechazo.'];
}
try {
    $pdo->beginTransaction();
    $up = $pdo->prepare('UPDATE tec_produccion SET estado = :e, validado_por = :u, validado_at = :at, motivo_rechazo = :m, updated_at = :upd WHERE id = :id');
    $n = 0;
    foreach (array_slice($ids, 0, 5000) as $id) {
        $up->execute([':e' => $estados[$op], ':u' => $op === 'pendiente' ? null : (tec_user_id() ?: null), ':at' => $op === 'pendiente' ? null : tec_now(),
            ':m' => $op === 'rechazar' ? $motivo : null, ':upd' => tec_now(), ':id' => $id]);
        $n += $up->rowCount();
    }
    $pdo->commit();
    tec_log($pdo, 'produccion', null, $op, $n . ' líneas' . ($motivo !== '' ? ': ' . $motivo : ''));
    $pl = $n === 1 ? '' : 's';
    $txt = ['validar' => 'validada' . $pl, 'rechazar' => 'rechazada' . $pl, 'pendiente' => 'devuelta' . $pl . ' a pendiente'][$op];
    return ['ok' => true, 'message' => $n . ' línea' . $pl . ' ' . $txt . '.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] produccion_validar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el estado.'];
}
