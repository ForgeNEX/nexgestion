<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_credenciales.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Credencial invalida.', 'selected_client_id' => $clientId];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_it_credentials WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it delete_credential: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la credencial.', 'selected_client_id' => $clientId];
}

