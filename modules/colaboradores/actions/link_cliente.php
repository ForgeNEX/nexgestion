<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colaboradorId    = (int)($_POST['colaborador_id'] ?? 0);
$clienteId        = (int)($_POST['cliente_id'] ?? 0);
$tipoRelacion     = trim($_POST['tipo_relacion'] ?? 'comercial_asignado');
$fechaVinculacion = trim($_POST['fecha_vinculacion'] ?? date('Y-m-d'));
$estado           = trim($_POST['estado'] ?? 'activo');

$tiposV   = ['gestor','proveedor_servicio','comercial_asignado','consultor'];
$estadosV = ['activo','en_espera','en_negociacion','finalizado'];

if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if ($clienteId <= 0)     return ['ok' => false, 'error' => 'Debes seleccionar un cliente.'];
if (!in_array($tipoRelacion, $tiposV, true)) $tipoRelacion = 'comercial_asignado';
if (!in_array($estado, $estadosV, true)) $estado = 'activo';
if ($fechaVinculacion === '') $fechaVinculacion = date('Y-m-d');

try {
    $stClient = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
    $stClient->execute([$clienteId]);
    if (!$stClient->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente seleccionado no existe en CRM.'];
    }

    $st = $pdo->prepare('INSERT INTO col_clientes_rel (colaborador_id, cliente_id, tipo_relacion, fecha_vinculacion, estado) VALUES (?,?,?,?,?)');
    $st->execute([$colaboradorId, $clienteId, $tipoRelacion, $fechaVinculacion, $estado]);
    return ['ok' => true, 'message' => 'Cliente vinculado correctamente.'];
} catch (Throwable $e) {
    if ($e->getCode() === '23000' || strpos($e->getMessage(), 'Duplicate') !== false) {
        return ['ok' => false, 'error' => 'Este cliente ya está vinculado a este colaborador.'];
    }
    return ['ok' => false, 'error' => 'Error al vincular el cliente.'];
}
