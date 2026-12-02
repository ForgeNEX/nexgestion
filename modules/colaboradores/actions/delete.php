<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_panel.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$id = (int)($_POST['id'] ?? 0);

if ($id <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];

try {
    $st = $pdo->prepare('DELETE FROM col_colaboradores WHERE id = ?');
    $st->execute([$id]);
    return ['ok' => true, 'message' => 'Colaborador eliminado correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el colaborador.'];
}
