<?php
/**
 * Grupo Huerta · D2 CRM — Registra una interacción manual en el 360 del cliente
 * (llamada, email, visita, whatsapp, reunión o nota) en hue_interacciones con
 * entity_type='cliente' y client_id redundante.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_cliente_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$clientId = (int)($_POST['client_id'] ?? $_POST['id'] ?? 0);
$tipo     = (string)($_POST['tipo'] ?? 'nota');
$titulo   = trim((string)($_POST['titulo'] ?? ''));
$detalle  = trim((string)($_POST['detalle'] ?? '')) ?: null;
$fecha    = trim((string)($_POST['fecha'] ?? '')) ?: null;

$tiposValidos = ['llamada', 'email', 'visita', 'whatsapp', 'reunion', 'nota', 'tarea'];
$cli = $clientId > 0 ? hue_fetch('clients', $clientId) : null;

$errors = [];
if (!$cli) return ['ok' => false, 'msg' => 'El cliente no existe.', 'type' => 'error'];
if (!in_array($tipo, $tiposValidos, true)) $tipo = 'nota';
if ($titulo === '') $errors['titulo'] = 'El título de la interacción es obligatorio.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    $pdo->prepare("INSERT INTO hue_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, fecha, user_id)
                   VALUES ('cliente', ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$clientId, $clientId, $tipo, $titulo, $detalle, $fecha, hue_current_user_id()]);
    hue_audit('crm', 'hue_interacciones', (int)$pdo->lastInsertId(), 'crear', 'tipo', null, $tipo);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar la interacción: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Interacción registrada en el historial del cliente.', 'type' => 'success'];
