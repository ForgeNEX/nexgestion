<?php
/**
 * Public Endpoint: view_flow
 * Vista pública (solo lectura) de un flujo de validación.
 */

if (!function_exists('s')) {
    require_once dirname(__DIR__, 3) . '/helpers.php';
}
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

$projectId = $_GET['id'] ?? null;
// Simulación de carga (en producción validar hash/seguridad)
$title = "Propuesta de Validación: NexLaunch";
$canvasData = ['nodes' => [
    ['id' => 'n1', 'type' => 'action', 'x' => 100, 'y' => 100, 'title' => 'Market Research'],
    ['id' => 'n2', 'type' => 'decision', 'x' => 100, 'y' => 250, 'title' => '¿Es viable?'],
]];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?= s($title) ?></title>
    <style>
        body { margin: 0; padding: 0; background: #f0f2f5; font-family: sans-serif; }
        .public-canvas { 
            width: 100%; height: 100vh; 
            background-image: radial-gradient(#d1d1d1 1px, transparent 1px);
            background-size: 20px 20px;
            position: relative;
        }
        .node {
            position: absolute; padding: 10px; border-radius: 4px;
            border: 1px solid #000; background: #fff; min-width: 120px;
        }
    </style>
</head>
<body>
    <div class="public-canvas">
        <?php foreach ($canvasData['nodes'] as $node): ?>
            <div class="node" style="left: <?= $node['x'] ?>px; top: <?= $node['y'] ?>px;">
                <strong><?= s($node['title']) ?></strong>
            </div>
        <?php endforeach; ?>
    </div>
</body>
</html>
