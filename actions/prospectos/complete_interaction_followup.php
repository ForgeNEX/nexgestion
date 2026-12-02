<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$interactionId = (int) ($_POST['interaction_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);

if ($interactionId <= 0 || $prospectId <= 0) {
    return ['ok' => false, 'error' => 'Interacción inválida.'];
}

try {
    $stmt = $pdo->prepare('
        UPDATE crm_interactions
        SET next_step_at = NULL,
            outcome = :outcome
        WHERE id = :id AND prospect_id = :prospect_id
        LIMIT 1
    ');
    $stmt->execute([
        ':outcome' => 'contactado',
        ':id' => $interactionId,
        ':prospect_id' => $prospectId,
    ]);

    if ($stmt->rowCount() <= 0) {
        return ['ok' => false, 'error' => 'No se encontró la interacción.'];
    }

    return ['ok' => true, 'error' => null, 'message' => 'Seguimiento marcado como hecho.'];
} catch (Throwable $e) {
    error_log('Error complete_interaction_followup prospect: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo marcar el seguimiento como hecho.'];
}
