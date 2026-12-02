<?php

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__, 2) . '/src/Mail/smtp_mailer.php';

$guard = formularios_action_bootstrap(__FILE__, ['formularios_manage.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$formId = (int) ($_POST['form_id'] ?? 0);
$email = formularios_normalize_email((string) ($_POST['email'] ?? ''));
$toName = trim((string) ($_POST['to_name'] ?? ''));
$currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
$currentUserId = is_array($currentUser) ? (int) ($currentUser['id'] ?? 0) : 0;

if ($formId <= 0) {
    return ['ok' => false, 'msg' => 'Formulario no válido.', 'type' => 'error'];
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'msg' => 'Introduce un correo válido.', 'type' => 'error'];
}

$form = formularios_get_form($pdo, $formId);
if (!$form) {
    return ['ok' => false, 'msg' => 'Formulario no encontrado.', 'type' => 'error'];
}

$links = formularios_get_public_links($pdo, $formId);
$mainLink = $links[0] ?? null;

if (!$mainLink) {
    $publishedVersion = formularios_get_latest_published_version($pdo, $formId);
    if (!$publishedVersion) {
        return ['ok' => false, 'msg' => 'Antes debes publicar una versión del formulario.', 'type' => 'error'];
    }

    try {
        $mainLink = formularios_create_public_link($pdo, $formId, (int) $publishedVersion['id'], [
            'source_label' => 'Email directo',
            'created_by' => $currentUserId > 0 ? $currentUserId : null,
        ]);
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo preparar el enlace público.', 'error' => $e->getMessage(), 'type' => 'error'];
    }
}

$publicUrl = formularios_public_url((string) ($mainLink['token'] ?? ''));
if ($publicUrl === '') {
    return ['ok' => false, 'msg' => 'No se pudo resolver la URL pública del formulario.', 'type' => 'error'];
}

$mail = formularios_build_public_invitation_email($pdo, $form, $publicUrl);

try {
    $result = smtp_mailer_transactional_send(
        $pdo,
        $email,
        (string) ($mail['subject'] ?? 'Formulario compartido'),
        (string) ($mail['text_body'] ?? ''),
        (string) ($mail['html_body'] ?? ''),
        $toName !== '' ? $toName : null,
        [
            'headers' => [
                'X-CRM-Form-Id' => (string) $formId,
                'X-CRM-Form-Token' => (string) ($mainLink['token'] ?? ''),
            ],
        ]
    );

    if (!($result['ok'] ?? false)) {
        return [
            'ok' => false,
            'msg' => (string) ($result['error'] ?? 'No se pudo enviar el correo.'),
            'provider' => 'smtp',
            'type' => 'error',
        ];
    }

    return [
        'ok' => true,
        'msg' => 'Correo enviado correctamente.',
        'public_url' => $publicUrl,
        'provider' => 'smtp',
    ];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo enviar el correo.', 'error' => $e->getMessage(), 'type' => 'error'];
}
