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
$id = di_post_int('id');
if ($id <= 0) return ['ok' => false, 'error' => 'Sección inválida.'];

try {
    $stCheck = $pdo->prepare('SELECT is_system FROM mod_docuinmo_sections WHERE id = ?');
    $stCheck->execute([$id]);
    $sys = $stCheck->fetchColumn();
    if ($sys === false) return ['ok' => false, 'error' => 'Sección no encontrada.'];
    if ((int)$sys === 1) return ['ok' => false, 'error' => 'Las secciones de sistema no se pueden eliminar.'];
    $pdo->prepare('DELETE FROM mod_docuinmo_sections WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Sección eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar la sección.'];
}
