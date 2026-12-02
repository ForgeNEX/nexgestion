<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$relId         = (int)($_POST['rel_id'] ?? 0);
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);

if ($relId <= 0 || $colaboradorId <= 0) return ['ok' => false, 'error' => 'Datos no válidos.'];

try {
    $st = $pdo->prepare('DELETE FROM col_clientes_rel WHERE id = ? AND colaborador_id = ?');
    $st->execute([$relId, $colaboradorId]);
    return ['ok' => true, 'message' => 'Cliente desvinculado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al desvincular el cliente.'];
}
