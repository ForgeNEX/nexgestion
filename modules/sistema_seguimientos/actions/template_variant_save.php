<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$tplId  = (int)gpc_post('template_id', 0);
$label  = trim((string)gpc_post('label', ''));
$body   = trim((string)gpc_post('body', ''));
$weight = max(1, (int)gpc_post('weight', 1));
if ($tplId <= 0 || $label === '' || $body === '') return ['ok' => false, 'error' => 'Faltan campos.'];
try {
    $pdo->prepare('INSERT INTO mod_gpc_template_variants (template_id, label, body, weight) VALUES (?,?,?,?)')
        ->execute([$tplId, $label, $body, $weight]);
    $_GET['tab'] = 'templates';
    return ['ok' => true, 'message' => 'Variante añadida.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()]; }
