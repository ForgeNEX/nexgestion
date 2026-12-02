<?php
/**
 * gobc_cfg_empresa_save · Guarda los datos de empresa (gob_settings, claves gob_empresa_*).
 * Valida nombre obligatorio, formato de CIF español, email y URL de logo.
 * Devuelve flash (la vista gobc_config re-renderiza la pestaña "empresa") o
 * ['errors','old'] para pintar errores inline con gob_field_error().
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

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
if ($errors) return ['ok' => false, 'msg' => 'Revisa los campos marcados: no se ha guardado nada.', 'type' => 'error', 'errors' => $errors, 'old' => $_POST];

try {
    $oldNombre = gob_setting_get('gob_empresa_nombre');
    gob_setting_set('gob_empresa_nombre', $nombre, 'empresa');
    gob_setting_set('gob_empresa_cif', $cif, 'empresa');
    gob_setting_set('gob_empresa_direccion', $direccion, 'empresa');
    gob_setting_set('gob_empresa_telefono', $telefono, 'empresa');
    gob_setting_set('gob_empresa_email', $email, 'empresa');
    gob_setting_set('gob_empresa_logo_url', $logoUrl, 'empresa');
    gob_audit('config', 'gob_settings', 0, 'editar', 'empresa', $oldNombre, $nombre);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Datos de empresa guardados. Se usan en membretes, PDF y portal del cliente.', 'type' => 'success'];
