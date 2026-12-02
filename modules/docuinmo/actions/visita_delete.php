<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id = di_post_int('visita_id');
if ($id <= 0) return ['ok' => false, 'error' => 'Visita inválida.'];
try {
    $pdo->prepare('DELETE FROM mod_docuinmo_visitas WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Visita eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar la visita.'];
}
