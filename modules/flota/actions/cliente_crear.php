<?php
/**
 * FLOTA · Acción cliente_crear — alta rápida de cliente del core desde el
 * panel de operación de la ficha de vehículo (mini-modal «Nuevo cliente»).
 * La vista envía {nombre, telefono, email}; se aceptan también los alias
 * name/phone. Inserta SOLO en las columnas existentes de clients (el esquema
 * del core varía; created_at solo si existe). Sin historial: aún no hay
 * vehículo vinculado. Respuesta: {ok:true, id, name}.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$name  = trim((string)($_POST['name'] ?? $_POST['nombre'] ?? ''));
$phone = trim((string)($_POST['phone'] ?? $_POST['telefono'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));

if ($name === '') {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre del cliente es obligatorio.']);
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El email no tiene un formato válido.']);
}

// ── Columnas realmente presentes en clients (el esquema del core varía) ─────
$columnas = [];
try {
    if (fl_is_mysql($pdo)) {
        foreach ($pdo->query('SHOW COLUMNS FROM clients')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            $columnas[] = strtolower((string)$c['Field']);
        }
    } else {
        foreach ($pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            $columnas[] = strtolower((string)$c['name']);
        }
    }
} catch (Throwable $e) { /* fallback abajo */ }
if (!$columnas) $columnas = ['id', 'name', 'phone', 'email'];

$datos = ['name' => $name];
if ($phone !== '' && in_array('phone', $columnas, true)) $datos['phone'] = $phone;
if ($email !== '' && in_array('email', $columnas, true)) $datos['email'] = $email;
if (in_array('created_at', $columnas, true)) $datos['created_at'] = fl_now();

try {
    $cols = array_keys($datos);
    $sql  = 'INSERT INTO clients (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($datos));
    $id = (int)$pdo->lastInsertId();
} catch (Throwable $e) {
    error_log('[flota cliente_crear] ' . $e->getMessage());
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo crear el cliente: ' . $e->getMessage()]);
}

return fl_action_respond(['ok' => true, 'id' => $id, 'name' => $name, 'msg' => 'Cliente «' . $name . '» creado.']);
