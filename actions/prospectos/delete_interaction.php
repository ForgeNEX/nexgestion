<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$interactionId = (int) ($_POST['interaction_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);

if ($interactionId <= 0 || $prospectId <= 0) {
    return ['ok' => false, 'error' => 'Interacción inválida.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM crm_interactions WHERE id = :id AND prospect_id = :prospect_id LIMIT 1');
    $stmt->execute([
        ':id' => $interactionId,
        ':prospect_id' => $prospectId,
    ]);

    if ($stmt->rowCount() <= 0) {
        return ['ok' => false, 'error' => 'No se encontró la interacción.'];
    }
    return ['ok' => true, 'error' => null, 'message' => 'Interacción eliminada.'];
} catch (Throwable $e) {
    error_log('Error delete_interaction prospect: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la interacción.'];
}
