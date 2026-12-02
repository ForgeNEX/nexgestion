<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$interactionId = (int) ($_POST['interaction_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$days = (int) ($_POST['days'] ?? 1);
if (!in_array($days, [1, 3], true)) {
    $days = 1;
}

if ($interactionId <= 0 || $prospectId <= 0) {
    return ['ok' => false, 'error' => 'Interacción inválida.'];
}

try {
    $stmt = $pdo->prepare('
        SELECT next_step_at
        FROM crm_interactions
        WHERE id = :id AND prospect_id = :prospect_id
        LIMIT 1
    ');
    $stmt->execute([
        ':id' => $interactionId,
        ':prospect_id' => $prospectId,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['ok' => false, 'error' => 'No se encontró la interacción.'];
    }

    $baseTs = !empty($row['next_step_at']) ? strtotime((string) $row['next_step_at']) : false;
    if ($baseTs === false) {
        $baseTs = time();
    }
    $newTs = strtotime('+' . $days . ' day', $baseTs);
    $newDate = date('Y-m-d H:i:s', $newTs ?: time());

    $up = $pdo->prepare('UPDATE crm_interactions SET next_step_at = :next_step_at WHERE id = :id AND prospect_id = :prospect_id LIMIT 1');
    $up->execute([
        ':next_step_at' => $newDate,
        ':id' => $interactionId,
        ':prospect_id' => $prospectId,
    ]);

    return ['ok' => true, 'error' => null, 'message' => 'Seguimiento pospuesto ' . $days . ' día(s).'];
} catch (Throwable $e) {
    error_log('Error postpone_interaction prospect: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo posponer el seguimiento.'];
}
