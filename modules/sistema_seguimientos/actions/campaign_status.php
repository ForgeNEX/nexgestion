<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_campaigns.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
$status = (string)gpc_post('status', 'draft');
if ($id <= 0 || !in_array($status, ['draft','active','paused','completed'], true)) return ['ok' => false, 'error' => 'Datos inválidos.'];
try {
    $pdo->prepare('UPDATE mod_gpc_campaigns SET status = ? WHERE id = ?')->execute([$status, $id]);
    $_GET['mode'] = 'edit';
    return ['ok' => true, 'message' => 'Estado actualizado a ' . $status . '.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error.']; }
