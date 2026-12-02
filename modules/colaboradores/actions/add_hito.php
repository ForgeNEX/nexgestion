<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);
$descripcion   = trim($_POST['descripcion'] ?? '');
$fecha         = trim($_POST['fecha'] ?? '');

if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if ($descripcion === '') return ['ok' => false, 'error' => 'La descripción del hito es obligatoria.'];
if ($fecha === '') return ['ok' => false, 'error' => 'La fecha es obligatoria.'];

try {
    $st = $pdo->prepare('INSERT INTO col_hitos (colaborador_id, descripcion, fecha) VALUES (?,?,?)');
    $st->execute([$colaboradorId, $descripcion, $fecha]);
    return ['ok' => true, 'message' => 'Hito registrado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al registrar el hito.'];
}
