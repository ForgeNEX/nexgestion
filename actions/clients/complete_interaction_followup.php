<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$interactionId = (int) ($_POST['interaction_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);

if ($interactionId <= 0 || $clientId <= 0) {
    return ['ok' => false, 'error' => 'Interacción inválida.'];
}

try {
    $stmt = $pdo->prepare('
        UPDATE crm_interactions
        SET next_step_at = NULL,
            outcome = :outcome
        WHERE id = :id AND client_id = :client_id
        LIMIT 1
    ');
    $stmt->execute([
        ':outcome' => 'contactado',
        ':id' => $interactionId,
        ':client_id' => $clientId,
    ]);

    if ($stmt->rowCount() <= 0) {
        return ['ok' => false, 'error' => 'No se encontró la interacción.'];
    }

    return ['ok' => true, 'error' => null, 'message' => 'Seguimiento marcado como hecho.'];
} catch (Throwable $e) {
    error_log('Error complete_interaction_followup client: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo marcar el seguimiento como hecho.'];
}
