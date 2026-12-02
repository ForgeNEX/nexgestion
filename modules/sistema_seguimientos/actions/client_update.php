<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_clients.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
$name = trim((string)gpc_post('name', ''));
if ($name === '') return ['ok' => false, 'error' => 'Nombre requerido.'];
$email = trim((string)gpc_post('email', ''));
if (!gpc_valid_email($email)) return ['ok' => false, 'error' => 'Email inválido.'];
try {
    $pdo->prepare("UPDATE mod_gpc_clients SET name = ?, company = ?, email = ?, phone = ?, address = ?, province = ?, sector_id = ?, notes = ? WHERE id = ?")
        ->execute([
            $name,
            trim((string)gpc_post('company', '')) ?: null,
            $email ?: null,
            trim((string)gpc_post('phone', '')) ?: null,
            trim((string)gpc_post('address', '')) ?: null,
            trim((string)gpc_post('province', '')) ?: null,
            (int)gpc_post('sector_id', 0) ?: null,
            trim((string)gpc_post('notes', '')) ?: null,
            $id,
        ]);
    $_GET['mode'] = 'list';
    return ['ok' => true, 'message' => 'Cliente actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar: ' . $e->getMessage()];
}
