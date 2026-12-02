<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
$kind = (string)gpc_post('kind', 'whatsapp');
if (!in_array($kind, ['whatsapp','email','call_script'], true)) return ['ok' => false, 'error' => 'Tipo no válido.'];
$name = trim((string)gpc_post('name', ''));
$body = trim((string)gpc_post('body', ''));
if ($name === '' || $body === '') return ['ok' => false, 'error' => 'Nombre y cuerpo requeridos.'];
$subject = trim((string)gpc_post('subject', '')) ?: null;
$sectorId = (int)gpc_post('sector_id', 0) ?: null;
$lang = (string)gpc_post('lang', 'es');
if (!array_key_exists($lang, gpc_languages_catalog())) $lang = 'es';
try {
    // Snapshot ANTES de modificar
    gpc_template_snapshot($pdo, $id, 'updated');
    $pdo->prepare("UPDATE mod_gpc_templates SET kind = ?, name = ?, subject = ?, body = ?, sector_id = ?, lang = ? WHERE id = ?")
        ->execute([$kind, $name, $subject, $body, $sectorId, $lang, $id]);
    $_GET['tab'] = 'templates';
    return ['ok' => true, 'message' => 'Plantilla actualizada (snapshot guardado).'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()]; }
