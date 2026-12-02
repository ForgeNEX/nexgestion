<?php
require_once __DIR__ . '/_guard.php';
$guard = landing_builder_action_bootstrap(__FILE__, ['landing_builder_panel.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/template_store.php';

/**
 * Action: get_template
 * Devuelve el HTML de una plantilla elegida en formato JSON.
 */

// Como es una acción, el core no debería haber enviado cabeceras HTML aún.
// Forzamos JSON y salimos inmediatamente.
header('Content-Type: application/json; charset=utf-8');

$key = $_GET['key'] ?? '';
$projectRoot = dirname(__DIR__, 3);

$html = landing_builder_load_template_html($projectRoot, $key);

if ($html === null) {
    echo json_encode(['ok' => false, 'error' => 'Template no encontrado']);
    exit;
}

echo json_encode(['ok' => true, 'html' => $html]);
exit;
