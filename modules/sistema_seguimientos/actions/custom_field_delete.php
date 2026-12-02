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
    $pdo->prepare('DELETE FROM mod_gpc_custom_values WHERE field_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_custom_fields WHERE id = ?')->execute([$id]);
    $_GET['tab'] = 'custom_fields';
    return ['ok' => true, 'message' => 'Campo eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar.'];
}
