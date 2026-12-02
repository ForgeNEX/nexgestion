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
$id     = di_post_int('id') ?: di_post_int('expediente_id');
$estado = strtoupper(di_post_str('estado'));
if ($id <= 0 || !di_allowed_estado($estado)) {
    return ['ok' => false, 'error' => 'Datos inválidos.'];
}

try {
    $pdo->prepare('UPDATE mod_docuinmo_expedientes SET estado = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$estado, $id]);
    return ['ok' => true, 'message' => 'Estado actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar el estado.'];
}
