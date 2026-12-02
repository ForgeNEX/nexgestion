<?php
// gestor_rrss · post_validate — dry-run de validación en vivo del composer.
// GET/POST: plataforma, texto, hashtags (JSON), media (JSON), tipo, link.
// Devuelve el array de gr_api_validate (el router lo emite como JSON).
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_post_form', 'permission' => 'rrss_post_form.ver', 'methods' => ['GET', 'POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$plataforma = trim((string) ($_REQUEST['plataforma'] ?? ''));
if ($plataforma === '' || !gr_platform($plataforma)) {
    return ['ok' => false, 'errors' => ['Plataforma no indicada o desconocida.'], 'warnings' => []];
}

$payload = [
    'texto'    => (string) ($_REQUEST['texto'] ?? ''),
    'hashtags' => gr_json_dec($_REQUEST['hashtags'] ?? '[]'),
    'media'    => gr_json_dec($_REQUEST['media'] ?? '[]'),
    'tipo'     => (string) ($_REQUEST['tipo'] ?? 'imagen'),
    'link'     => (string) ($_REQUEST['link'] ?? ''),
];

$res = gr_api_validate($pdo, $plataforma, $payload);
$res['plataforma'] = $plataforma;
return $res;
