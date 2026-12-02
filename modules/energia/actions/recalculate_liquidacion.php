<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_liquidaciones.aprobar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$id = (int) ($_POST['liquidacion_id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Liquidacion invalida.'];
}
try {
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    return energia_recalculate_materialized_liquidacion($pdo, $id, $actorId);
} catch (Throwable $e) {
    error_log('[energia] recalculate_liquidacion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo recalcular la liquidacion.'];
}
