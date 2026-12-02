<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);
$concepto      = trim($_POST['concepto'] ?? '');
$importe       = (float)str_replace(',', '.', $_POST['importe'] ?? '0');
$fechaPago     = trim($_POST['fecha_pago'] ?? '');
$estado        = trim($_POST['estado'] ?? 'pagado');

$estadosV = ['pendiente','pagado','vencido'];

if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if ($concepto === '')    return ['ok' => false, 'error' => 'El concepto es obligatorio.'];
if ($importe <= 0)      return ['ok' => false, 'error' => 'El importe debe ser mayor que 0.'];
if ($fechaPago === '')   return ['ok' => false, 'error' => 'La fecha de pago es obligatoria.'];
if (!in_array($estado, $estadosV, true)) $estado = 'pagado';

try {
    $st = $pdo->prepare('INSERT INTO col_pagos (colaborador_id, concepto, importe, fecha_pago, estado, created_by_user_id) VALUES (?,?,?,?,?,?)');
    $st->execute([$colaboradorId, mb_substr($concepto, 0, 200), $importe, $fechaPago, $estado, $_SESSION['user_id'] ?? null]);
    return ['ok' => true, 'message' => 'Pago registrado correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al registrar el pago.'];
}
