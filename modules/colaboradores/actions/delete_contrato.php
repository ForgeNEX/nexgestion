<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$contratoId    = (int)($_POST['contrato_id'] ?? 0);
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);

if ($contratoId <= 0 || $colaboradorId <= 0) return ['ok' => false, 'error' => 'Datos no válidos.'];

try {
    $st = $pdo->prepare('DELETE FROM col_contratos WHERE id = ? AND colaborador_id = ?');
    $st->execute([$contratoId, $colaboradorId]);
    return ['ok' => true, 'message' => 'Contrato eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el contrato.'];
}
