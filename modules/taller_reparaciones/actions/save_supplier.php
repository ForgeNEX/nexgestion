<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

tr_workshop_ensure_providers_schema($pdo);

$supplierId = (int) ($_POST['supplier_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$contactName = trim((string) ($_POST['contact_name'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$isActive = isset($_POST['is_active']) ? 1 : 0;

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre del proveedor es obligatorio.'];
}

try {
    if ($supplierId > 0) {
        $stmt = $pdo->prepare('UPDATE mod_tr_suppliers SET name = ?, email = ?, phone = ?, contact_name = ?, notes = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([
            $name,
            $email !== '' ? $email : null,
            $phone !== '' ? $phone : null,
            $contactName !== '' ? $contactName : null,
            $notes !== '' ? $notes : null,
            $isActive,
            $supplierId,
        ]);
        return ['ok' => true, 'message' => 'Proveedor actualizado.'];
    }

    $stmt = $pdo->prepare('INSERT INTO mod_tr_suppliers (name, email, phone, contact_name, notes, is_active) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $name,
        $email !== '' ? $email : null,
        $phone !== '' ? $phone : null,
        $contactName !== '' ? $contactName : null,
        $notes !== '' ? $notes : null,
        $isActive,
    ]);
    return ['ok' => true, 'message' => 'Proveedor creado.'];
} catch (Throwable $e) {
    error_log('save_supplier taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el proveedor.'];
}
