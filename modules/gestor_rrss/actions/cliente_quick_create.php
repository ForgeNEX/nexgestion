<?php
// gestor_rrss/actions/cliente_quick_create.php — Alta mínima de cliente core
// desde el mini-modal del formulario de marca. Devuelve id + name para
// refrescar el select sin recargar.

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_marca_form', 'permission' => 'rrss_marca_form.crear', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $name  = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'error' => 'El nombre del cliente es obligatorio.'];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'El email no es válido.'];
    }
    $pdo->prepare('INSERT INTO clients (name, email, phone) VALUES (?, ?, ?)')
        ->execute([$name, $email !== '' ? $email : null, $phone !== '' ? $phone : null]);
    $id = (int) $pdo->lastInsertId();
    return ['ok' => true, 'id' => $id, 'name' => $name, 'message' => 'Cliente «' . $name . '» creado.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss cliente_quick_create] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el cliente.'];
}
