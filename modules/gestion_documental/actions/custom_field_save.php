<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id        = gd_post_int('id');
$seccion   = gd_post_str('seccion', 'expediente');
$label     = gd_post_str('field_label');
$type      = gd_post_str('field_type', 'text');
$opciones  = gd_post_str('opciones');
$orden     = gd_post_int('orden', 100);
$visible   = gd_post_bool('visible');
$requerido = gd_post_bool('requerido');

if ($label === '') return ['ok' => false, 'error' => 'Etiqueta obligatoria.'];
$allowedTypes = ['text','textarea','number','date','select','checkbox','url','email','phone'];
if (!in_array($type, $allowedTypes, true)) return ['ok' => false, 'error' => 'Tipo no válido.'];

$key = preg_replace('/[^a-z0-9_]+/', '_', strtolower($label));
$key = trim((string)$key, '_');
if ($key === '') $key = 'cf_' . time();

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_gestdoc_custom_fields SET seccion=?, field_label=?, field_type=?, opciones=?, orden=?, visible=?, requerido=? WHERE id=?')
            ->execute([$seccion, $label, $type, $opciones ?: null, $orden, $visible, $requerido, $id]);
    } else {
        $pdo->prepare('INSERT INTO mod_gestdoc_custom_fields (seccion, field_key, field_label, field_type, opciones, orden, visible, requerido) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$seccion, $key, $label, $type, $opciones ?: null, $orden, $visible, $requerido]);
    }
    return ['ok' => true, 'message' => 'Campo personalizado guardado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar el campo: ' . $e->getMessage()];
}
