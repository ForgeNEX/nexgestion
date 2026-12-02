<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id = gd_post_int('id');
if ($id <= 0) return ['ok' => false, 'error' => 'Plantilla inválida.'];
try {
    $pdo->prepare('DELETE FROM mod_gestdoc_templates WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Plantilla eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar.'];
}
