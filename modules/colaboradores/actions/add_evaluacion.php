<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);
$rating        = (int)($_POST['rating'] ?? 3);
$periodo       = trim($_POST['periodo'] ?? 'trimestral');
$comentarios   = trim($_POST['comentarios'] ?? '');

$periodosV = ['trimestral','anual','puntual'];

if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if ($rating < 1 || $rating > 5) return ['ok' => false, 'error' => 'La puntuación debe estar entre 1 y 5.'];
if (!in_array($periodo, $periodosV, true)) $periodo = 'trimestral';

try {
    $st = $pdo->prepare('INSERT INTO col_evaluaciones (colaborador_id, rating, periodo, comentarios, evaluador_user_id) VALUES (?,?,?,?,?)');
    $st->execute([$colaboradorId, $rating, $periodo, $comentarios ?: null, $_SESSION['user_id'] ?? null]);
    return ['ok' => true, 'message' => 'Evaluación registrada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al registrar la evaluación.'];
}
