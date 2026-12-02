<?php
// gestor_rrss · ia_adapt — adapta texto+hashtags a los límites de una red
// (recorte con elipsis inteligente y hashtags óptimos). GET/POST, JSON.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_post_form', 'permission' => 'rrss_post_form.ver', 'methods' => ['GET', 'POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$plataforma = trim((string) ($_REQUEST['plataforma'] ?? ''));
if ($plataforma === '' || !gr_platform($plataforma)) {
    return ['ok' => false, 'error' => 'Plataforma no indicada o desconocida.'];
}
$texto = (string) ($_REQUEST['texto'] ?? '');
$hashtags = gr_json_dec($_REQUEST['hashtags'] ?? '[]');

$res = gr_adapt_text($pdo, $plataforma, $texto, $hashtags);

return ['ok' => true, 'plataforma' => $plataforma,
        'texto' => $res['texto'], 'hashtags' => $res['hashtags'], 'ajustes' => $res['ajustes']];
