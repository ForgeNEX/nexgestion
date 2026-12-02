<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$prospectId = (int)gpc_post('prospect_id', 0);
$userId     = (int)gpc_post('user_id', 0);
if ($prospectId <= 0 || $userId <= 0) return ['ok' => false, 'error' => 'Faltan parámetros.'];
try {
    $pdo->prepare('DELETE FROM mod_gpc_assignments WHERE prospect_id = ? AND user_id = ?')->execute([$prospectId, $userId]);
    gpc_log_event($pdo, $prospectId, 'unassigned', 'Responsable removido', ['user_id' => $userId]);
    return ['ok' => true, 'message' => 'Responsable retirado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo retirar: ' . $e->getMessage()];
}
