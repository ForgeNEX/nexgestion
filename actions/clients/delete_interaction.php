<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$interactionId = (int) ($_POST['interaction_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);

if ($interactionId <= 0 || $clientId <= 0) {
    return ['ok' => false, 'error' => 'Interacción inválida.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM crm_interactions WHERE id = :id AND client_id = :client_id LIMIT 1');
    $stmt->execute([
        ':id' => $interactionId,
        ':client_id' => $clientId,
    ]);

    if ($stmt->rowCount() <= 0) {
        return ['ok' => false, 'error' => 'No se encontró la interacción.'];
    }
    return ['ok' => true, 'error' => null, 'message' => 'Interacción eliminada.'];
} catch (Throwable $e) {
    error_log('Error delete_interaction client: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la interacción.'];
}
