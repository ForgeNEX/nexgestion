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
$estado        = trim($_POST['estado'] ?? 'abierta');

if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if ($descripcion === '') return ['ok' => false, 'error' => 'La descripción es obligatoria.'];
if ($fecha === '') return ['ok' => false, 'error' => 'La fecha es obligatoria.'];
if (!in_array($estado, ['abierta','cerrada'], true)) $estado = 'abierta';

try {
    $st = $pdo->prepare('INSERT INTO col_incidencias (colaborador_id, descripcion, fecha, estado) VALUES (?,?,?,?)');
    $st->execute([$colaboradorId, $descripcion, $fecha, $estado]);
    return ['ok' => true, 'message' => 'Incidencia registrada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al registrar la incidencia.'];
}
