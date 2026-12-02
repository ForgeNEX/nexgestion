<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$guard = coaching_action_bootstrap(['coaching_engagement.editar']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
$engagementId = (int) ($_POST['engagement_id'] ?? 0);
$file = $_FILES['coaching_media'] ?? null;
if ($engagementId <= 0 || !is_array($file)) {
    return ['ok' => false, 'error' => 'Selecciona un documento para el acompañamiento.'];
}
$exists = $pdo->prepare('SELECT id FROM coaching_engagements WHERE id = ? LIMIT 1');
$exists->execute([$engagementId]);
if (!$exists->fetchColumn()) {
    return ['ok' => false, 'error' => 'El acompañamiento no existe.'];
}
try {
    $upload = app_media()->upload($file, [
        'uploaded_by' => coaching_current_user_id(),
        'entity_type' => 'coaching_engagement',
        'entity_id' => $engagementId,
        'access_scope' => 'entity',
        'max_size' => 12 * 1024 * 1024,
    ]);
    return !empty($upload['ok'])
        ? ['ok' => true, 'message' => 'Documento añadido a Medios.']
        : ['ok' => false, 'error' => (string) ($upload['error'] ?? 'No se pudo guardar el documento.')];
} catch (Throwable $e) {
    error_log('coaching media_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el documento.'];
}
