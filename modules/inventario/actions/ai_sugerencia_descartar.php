<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = inventario_action_bootstrap(__FILE__, ['inventario_resumen.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$sugerenciaId = (int)($_POST['sugerencia_id'] ?? 0);
if ($sugerenciaId <= 0) return ['ok' => false, 'error' => 'Sugerencia no válida.'];

try {
    $pdo->prepare('UPDATE inv_ai_sugerencias SET estado = ? WHERE id = ?')
        ->execute(['descartada', $sugerenciaId]);
    return ['ok' => true, 'message' => 'Sugerencia descartada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al descartar la sugerencia.'];
}
