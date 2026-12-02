<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$kind = (string)gpc_post('kind', 'whatsapp');
if (!in_array($kind, ['whatsapp','email','call_script'], true)) return ['ok' => false, 'error' => 'Tipo no válido.'];
$name = trim((string)gpc_post('name', ''));
if ($name === '') return ['ok' => false, 'error' => 'Nombre requerido.'];

$bodyJson = trim((string)gpc_post('body_json', ''));
$body     = trim((string)gpc_post('body', ''));

// Si llega JSON de EditorJS, lo usamos como fuente y derivamos el texto plano.
if ($bodyJson !== '') {
    $decoded = json_decode($bodyJson, true);
    if (!is_array($decoded)) return ['ok' => false, 'error' => 'JSON de bloques inválido.'];
    $body = gpc_editorjs_to_text($bodyJson);
} else {
    $bodyJson = null;
}
if ($body === '') return ['ok' => false, 'error' => 'El cuerpo no puede estar vacío.'];

$subject = trim((string)gpc_post('subject', '')) ?: null;
$sectorId = (int)gpc_post('sector_id', 0) ?: null;
$lang = (string)gpc_post('lang', 'es');
if (!array_key_exists($lang, gpc_languages_catalog())) $lang = 'es';
try {
    $pdo->prepare('INSERT INTO mod_gpc_templates (kind, name, subject, body, body_json, sector_id, lang) VALUES (?,?,?,?,?,?,?)')
        ->execute([$kind, $name, $subject, $body, $bodyJson, $sectorId, $lang]);
    $_GET['tab'] = 'templates';
    return ['ok' => true, 'message' => 'Plantilla creada' . ($bodyJson ? ' (modo bloques)' : '') . '.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear: ' . $e->getMessage()];
}
