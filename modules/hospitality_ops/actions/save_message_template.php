<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_POST['id'] ?? 0);
$propertyId = hos_primary_property_id($pdo);
$eventKey = trim((string) ($_POST['event_key'] ?? ''));
$channel = trim((string) ($_POST['channel'] ?? 'email'));
$templateName = trim((string) ($_POST['template_name'] ?? ''));
$subjectTemplate = trim((string) ($_POST['subject_template'] ?? ''));
$htmlTemplate = trim((string) ($_POST['html_template'] ?? ''));
$textTemplate = trim((string) ($_POST['text_template'] ?? ''));
$isActive = isset($_POST['is_active']) ? 1 : 0;

if ($templateName === '' || $subjectTemplate === '' || $htmlTemplate === '') {
    return ['ok' => false, 'error' => 'Nombre, asunto y HTML son obligatorios en la plantilla.'];
}
if (!isset(hos_message_event_options()[$eventKey])) {
    return ['ok' => false, 'error' => 'Evento de plantilla no válido.'];
}
if (!isset(hos_message_channel_options()[$channel])) {
    $channel = 'email';
}

try {
    if ($id > 0) {
        $stmt = $pdo->prepare("
            UPDATE res_message_templates
            SET property_id = ?, event_key = ?, channel = ?, template_name = ?, subject_template = ?, html_template = ?, text_template = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$propertyId > 0 ? $propertyId : null, $eventKey, $channel, $templateName, $subjectTemplate, $htmlTemplate, $textTemplate !== '' ? $textTemplate : null, $isActive, $id]);
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO res_message_templates (
                property_id, event_key, channel, template_name, subject_template, html_template, text_template, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$propertyId > 0 ? $propertyId : null, $eventKey, $channel, $templateName, $subjectTemplate, $htmlTemplate, $textTemplate !== '' ? $textTemplate : null, $isActive]);
    }
    return ['ok' => true, 'message' => 'Plantilla guardada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la plantilla.'];
}
