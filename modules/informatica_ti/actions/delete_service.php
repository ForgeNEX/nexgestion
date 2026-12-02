<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_servicios.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Servicio invalido.', 'selected_client_id' => $clientId];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_it_client_services WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return ['ok' => true, 'selected_client_id' => $clientId];
} catch (Throwable $e) {
    error_log('Error it delete_service: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el servicio.', 'selected_client_id' => $clientId];
}

