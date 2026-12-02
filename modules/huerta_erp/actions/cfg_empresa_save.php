<?php
/**
 * cfg_empresa_save · Guarda los datos de empresa (hue_settings, claves hue_empresa_*).
 * Valida nombre obligatorio, formato de CIF español, email y URL de logo.
 * Devuelve flash (la vista hue_config re-renderiza la pestaña "empresa") o
 * ['errors','old'] para pintar errores inline con hue_field_error().
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../includes/engine.php';

$nombre    = trim((string)($_POST['nombre'] ?? ''));
$cif       = strtoupper(str_replace([' ', '-', '.'], '', trim((string)($_POST['cif'] ?? ''))));
$direccion = trim((string)($_POST['direccion'] ?? ''));
$telefono  = trim((string)($_POST['telefono'] ?? ''));
$email     = trim((string)($_POST['email'] ?? ''));
$logoUrl   = trim((string)($_POST['logo_url'] ?? ''));

$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre de la empresa es obligatorio.';
// CIF/NIF español: letra de sociedad + 7 dígitos + dígito/letra de control, o NIF 8 dígitos + letra
if ($cif !== '' && !preg_match('/^([ABCDEFGHJNPQRSUVW]\d{7}[0-9A-J]|\d{8}[A-Z])$/', $cif)) {
    $errors['cif'] = 'CIF/NIF no válido (formato: letra + 7 dígitos + control, ej. B91723044).';
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'El email no tiene un formato válido.';
}
if ($logoUrl !== '' && !filter_var($logoUrl, FILTER_VALIDATE_URL)) {
    $errors['logo_url'] = 'La URL del logo no es válida (debe empezar por http/https).';
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    $oldNombre = hue_setting_get('hue_empresa_nombre');
    hue_setting_set('hue_empresa_nombre', $nombre, 'empresa');
    hue_setting_set('hue_empresa_cif', $cif, 'empresa');
    hue_setting_set('hue_empresa_direccion', $direccion, 'empresa');
    hue_setting_set('hue_empresa_telefono', $telefono, 'empresa');
    hue_setting_set('hue_empresa_email', $email, 'empresa');
    hue_setting_set('hue_empresa_logo_url', $logoUrl, 'empresa');
    hue_audit('config', 'hue_settings', 0, 'editar', 'empresa', $oldNombre, $nombre);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Datos de empresa guardados. Se usan en membretes, PDF y portal del cliente.', 'type' => 'success'];
