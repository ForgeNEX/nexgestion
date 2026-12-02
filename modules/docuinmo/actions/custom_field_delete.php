<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id = di_post_int('field_id');
if ($id <= 0) return ['ok' => false, 'error' => 'Campo inválido.'];
try {
    $pdo->prepare('DELETE FROM mod_docuinmo_custom_values WHERE custom_field_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_docuinmo_custom_fields WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Campo eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar el campo.'];
}
