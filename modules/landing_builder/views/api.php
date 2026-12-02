<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/template_store.php';

// Desactivar cualquier renderizado de layout del core si existe
if (isset($gestor_vistas)) {
    // Si el core intenta inyectar algo, intentamos pararlo
}

// Limpiar buffer y forzar cabecera
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/json; charset=utf-8');

$mode = $_GET['mode'] ?? '';
$projectRoot = dirname(__DIR__, 3);

if ($mode === 'get_template') {
    $key = $_GET['key'] ?? '';
    $html = landing_builder_load_template_html($projectRoot, $key);
    
    if ($html === null) {
        echo json_encode(['ok' => false, 'error' => 'Template not found']);
        die();
    }

    echo json_encode(['ok' => true, 'html' => $html]);
    die();
}

echo json_encode(['ok' => false, 'error' => 'Invalid mode']);
die();
