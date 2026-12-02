<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_manage.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$formId = (int) ($_POST['form_id'] ?? 0);
$sourceLabel = trim((string) ($_POST['source_label'] ?? ''));
$expiresAt = trim((string) ($_POST['expires_at'] ?? ''));
$currentUserId = (int) (($GLOBALS['current_user']['id'] ?? 0));

$form = formularios_get_form($pdo, $formId);
if (!$form) {
    return ['ok' => false, 'msg' => 'Formulario no encontrado.', 'type' => 'error'];
}

$publishedVersion = formularios_get_latest_published_version($pdo, $formId);
if (!$publishedVersion) {
    return ['ok' => false, 'msg' => 'Antes debes publicar una versión del formulario.', 'type' => 'error'];
}

try {
    $link = formularios_create_public_link($pdo, $formId, (int) $publishedVersion['id'], [
        'source_label' => $sourceLabel !== '' ? $sourceLabel : null,
        'expires_at' => $expiresAt !== '' ? $expiresAt : null,
        'created_by' => $currentUserId > 0 ? $currentUserId : null,
    ]);

    return [
        'ok' => true,
        'msg' => 'Enlace público creado.',
        'public_url' => formularios_public_url((string) $link['token']),
    ];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo crear el enlace.', 'error' => $e->getMessage(), 'type' => 'error'];
}
