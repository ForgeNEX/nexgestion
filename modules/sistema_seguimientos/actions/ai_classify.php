<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.importar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
$enabled = (string)gpc_get_setting($pdo, 'ai_classify_enabled', '0') === '1';
if (!$enabled) { echo json_encode(['ok' => false, 'error' => 'IA de clasificación desactivada.']); exit; }
// Phase 1 stub: clasificación heurística por palabras clave en el nombre/empresa.
$text = strtolower((string)gpc_post('text', ''));
$map = [
    'restaurante|bar|cafetería|cafeteria|hotel|hostal|tasca' => 'hosteleria',
    'tienda|moda|boutique|alimentaci|farmacia|supermercado' => 'retail',
    'asesor|gestor|consultor|marketing|agencia|seo'         => 'servicios',
    'clínica|clinica|dentista|óptica|optica'                => 'salud',
    'construcc|reformas|promotor|inmobiliar'                => 'construccion',
];
$sectorSuggested = 'otros'; $confidence = 0.4;
foreach ($map as $rx => $slug) { if (preg_match('/' . $rx . '/u', $text)) { $sectorSuggested = $slug; $confidence = 0.85; break; } }
echo json_encode(['ok' => true, 'sector_slug' => $sectorSuggested, 'confidence' => $confidence, 'mode' => 'heuristic']);
exit;
