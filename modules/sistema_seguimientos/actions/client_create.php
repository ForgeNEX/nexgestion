<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_clients.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$name = trim((string)gpc_post('name', ''));
if ($name === '') return ['ok' => false, 'error' => 'Nombre requerido.'];

$email = trim((string)gpc_post('email', ''));
if (!gpc_valid_email($email)) return ['ok' => false, 'error' => 'Email inválido.'];

try {
    $pdo->prepare("INSERT INTO mod_gpc_clients (prospect_id, name, company, email, phone, address, province, sector_id, notes, created_by)
                   VALUES (NULL,?,?,?,?,?,?,?,?,?)")
        ->execute([
            $name,
            trim((string)gpc_post('company', '')) ?: null,
            $email ?: null,
            trim((string)gpc_post('phone', '')) ?: null,
            trim((string)gpc_post('address', '')) ?: null,
            trim((string)gpc_post('province', '')) ?: null,
            (int)gpc_post('sector_id', 0) ?: null,
            trim((string)gpc_post('notes', '')) ?: null,
            (int)($_SESSION['user_id'] ?? 0) ?: null,
        ]);
    $_GET['mode'] = 'list';
    return ['ok' => true, 'message' => 'Cliente registrado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear: ' . $e->getMessage()];
}
