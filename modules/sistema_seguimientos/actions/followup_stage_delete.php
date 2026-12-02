<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $pdo->prepare('UPDATE mod_gpc_prospects SET followup_stage_id = NULL WHERE followup_stage_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_followup_stages WHERE id = ?')->execute([$id]);
    $_GET['tab'] = 'followup_stages';
    return ['ok' => true, 'message' => 'Etapa eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar.'];
}
