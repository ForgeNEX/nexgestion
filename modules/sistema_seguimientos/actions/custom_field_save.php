<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$key   = trim((string)gpc_post('field_key', ''));
$label = trim((string)gpc_post('field_label', ''));
$type  = (string)gpc_post('field_type', 'text');
if ($key === '' || $label === '') return ['ok' => false, 'error' => 'Clave y etiqueta requeridas.'];
if (!preg_match('/^[a-z0-9_]+$/', $key)) return ['ok' => false, 'error' => 'La clave sólo admite a-z 0-9 _.'];
if (!in_array($type, ['text','number','select','date','textarea','checkbox'], true)) return ['ok' => false, 'error' => 'Tipo no válido.'];
$options = trim((string)gpc_post('options', '')) ?: null;
$required = gpc_post('required') ? 1 : 0;
try {
    $pdo->prepare('INSERT INTO mod_gpc_custom_fields (field_key, field_label, field_type, options, required, visible, order_pos) VALUES (?,?,?,?,?,1,100)')
        ->execute([$key, $label, $type, $options, $required]);
    $_GET['tab'] = 'custom_fields';
    return ['ok' => true, 'message' => 'Campo creado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear (¿clave duplicada?).'];
}
