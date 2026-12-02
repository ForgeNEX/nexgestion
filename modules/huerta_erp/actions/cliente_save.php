<?php
/**
 * Grupo Huerta · D2 CRM — Alta/edición de CLIENTE (tabla core clients:
 * id, name, phone, email, address, nif). Retorno array JSON para el
 * modal de clientes.php.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_clientes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../includes/helpers.php';
hue_clients_ensure_columns();

try {
    // El $pdo local puede no estar en scope si el core incluye la acción dentro
    // de una función; los helpers usan $GLOBALS['pdo'], así que aquí igual.
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    if (!$pdo instanceof PDO) return hue_action_respond(['ok' => false, 'msg' => 'Sin conexión a la base de datos.', 'type' => 'error']);

    $id    = (int)($_POST['id'] ?? 0);
    $name  = trim((string)($_POST['name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? '')) ?: null;
    $email = trim((string)($_POST['email'] ?? '')) ?: null;
    $addr  = trim((string)($_POST['address'] ?? '')) ?: null;
    $nif   = trim((string)($_POST['nif'] ?? '')) ?: null;

    $errors = [];
    if ($name === '') $errors['name'] = 'El nombre es obligatorio.';
    if ($phone === null && $email === null) {
        $errors['phone'] = 'Indica al menos un teléfono o un email.';
        $errors['email'] = 'Indica al menos un teléfono o un email.';
    }
    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'El email no es válido.';
    if ($errors) return hue_action_respond(['ok' => false, 'errors' => $errors, 'old' => $_POST]);

    if ($id > 0) {
        if (!hue_fetch('clients', $id)) return hue_action_respond(['ok' => false, 'msg' => 'El cliente no existe.', 'type' => 'error']);
        $pdo->prepare("UPDATE clients SET name=?, phone=?, email=?, address=?, nif=? WHERE id=?")
            ->execute([$name, $phone, $email, $addr, $nif, $id]);
        hue_audit('crm', 'clients', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO clients (name, phone, email, address, nif) VALUES (?,?,?,?,?)")
            ->execute([$name, $phone, $email, $addr, $nif]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('crm', 'clients', $id, 'crear');
    }
} catch (Throwable $e) {
    return hue_action_respond(['ok' => false, 'msg' => 'Error al guardar el cliente: ' . $e->getMessage(), 'type' => 'error']);
}

return hue_action_respond(['ok' => true, 'msg' => 'Cliente guardado.', 'type' => 'success', 'id' => $id]);
