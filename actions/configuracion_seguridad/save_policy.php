<?php

declare(strict_types=1);

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../src/Modulos/GestorModulos.php';
require_once __DIR__ . '/../../src/Security/SecurityPolicy.php';

use App\Modulos\GestorModulos;
use App\Security\SecurityPolicy;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido para la política de seguridad.'];
}

if (!app_verify_same_origin_request() || !app_csrf_validate((string) ($_POST['_csrf'] ?? ''))) {
    return ['ok' => false, 'error' => 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.'];
}

$policyActor = isset($current_user) && is_array($current_user)
    ? $current_user
    : auth_get_current_user($pdo);
$policyGroupId = isset($policyActor['group_id']) ? (int) $policyActor['group_id'] : null;
$policyGroupName = strtolower(trim((string) ($policyActor['group_name'] ?? '')));
$policyIsAdmin = in_array($policyGroupName, ['administrador', 'admin', 'administrator'], true);
if (!$policyIsAdmin) {
    return ['ok' => false, 'error' => 'Solo administradores pueden cambiar la política avanzada de seguridad.'];
}

$policyManager = isset($gestor_modulos) && $gestor_modulos instanceof GestorModulos
    ? $gestor_modulos
    : new GestorModulos($pdo, dirname(__DIR__, 2));
if (!$policyManager->tienePermiso('crm_core', 'configuracion_seguridad.ver', $policyGroupId)) {
    return ['ok' => false, 'error' => 'No tienes permiso para administrar seguridad.'];
}

$save = SecurityPolicy::save($pdo, $_POST);
if (!($save['ok'] ?? false)) {
    $errors = is_array($save['errors'] ?? null) ? $save['errors'] : [];
    $firstError = $errors !== [] ? (string) reset($errors) : '';
    return [
        'ok' => false,
        'error' => $firstError !== '' ? $firstError : (string) ($save['error'] ?? 'No se pudo guardar la política de seguridad.'),
    ];
}

return [
    'ok' => true,
    'message' => 'Política avanzada de seguridad actualizada.',
];
