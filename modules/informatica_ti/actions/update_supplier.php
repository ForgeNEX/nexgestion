<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_proveedores.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$category = strtolower(trim((string) ($_POST['category'] ?? 'otro')));
$contactName = trim((string) ($_POST['contact_name'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$websiteUrl = trim((string) ($_POST['website_url'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

if ($id <= 0 || $name === '') {
    return ['ok' => false, 'error' => 'Proveedor y nombre son obligatorios.'];
}
if (!array_key_exists($category, it_inventory_supplier_category_catalog())) {
    $category = 'otro';
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email no es válido.'];
}
if ($websiteUrl !== '' && !preg_match('/^https?:\/\//i', $websiteUrl)) {
    return ['ok' => false, 'error' => 'La web debe empezar por http:// o https://'];
}

try {
    it_inventory_ensure_schema($pdo);

    $stmt = $pdo->prepare('
        UPDATE mod_it_suppliers SET
            name = :name, category = :category, contact_name = :contact_name, phone = :phone,
            email = :email, website_url = :website_url, notes = :notes, updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ');
    $stmt->execute([
        ':name' => mb_substr($name, 0, 180, 'UTF-8'),
        ':category' => $category,
        ':contact_name' => $contactName !== '' ? mb_substr($contactName, 0, 180, 'UTF-8') : null,
        ':phone' => $phone !== '' ? mb_substr($phone, 0, 60, 'UTF-8') : null,
        ':email' => $email !== '' ? mb_substr($email, 0, 180, 'UTF-8') : null,
        ':website_url' => $websiteUrl !== '' ? mb_substr($websiteUrl, 0, 255, 'UTF-8') : null,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
        ':id' => $id,
    ]);
    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare('SELECT id FROM mod_it_suppliers WHERE id = :id LIMIT 1');
        $check->execute([':id' => $id]);
        if (!$check->fetchColumn()) {
            return ['ok' => false, 'error' => 'Proveedor no encontrado.'];
        }
    }
    return ['ok' => true, 'message' => 'Proveedor actualizado.'];
} catch (Throwable $e) {
    error_log('Error it update_supplier: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el proveedor.'];
}
