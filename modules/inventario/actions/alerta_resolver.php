<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = inventario_action_bootstrap(__FILE__, ['inventario_alertas.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$alertaId = (int)($_POST['alerta_id'] ?? 0);
if ($alertaId <= 0) return ['ok' => false, 'error' => 'Alerta no válida.'];

try {
    $pdo->prepare('UPDATE inv_alertas SET resuelta = 1 WHERE id = ?')->execute([$alertaId]);
    return ['ok' => true, 'message' => 'Alerta marcada como resuelta.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al resolver la alerta.'];
}
