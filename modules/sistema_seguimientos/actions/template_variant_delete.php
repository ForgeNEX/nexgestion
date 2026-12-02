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
    $pdo->prepare('DELETE FROM mod_gpc_template_variants WHERE id = ?')->execute([$id]);
    $_GET['tab'] = 'templates';
    return ['ok' => true, 'message' => 'Variante eliminada.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error.']; }
