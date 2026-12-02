<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_campaigns.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$name = trim((string)gpc_post('name', ''));
$segId = (int)gpc_post('segment_id', 0);
if ($name === '' || $segId <= 0) return ['ok' => false, 'error' => 'Nombre y segmento requeridos.'];
try {
    $pdo->prepare('INSERT INTO mod_gpc_campaigns (name, segment_id, status) VALUES (?, ?, ?)')
        ->execute([$name, $segId, 'draft']);
    return ['ok' => true, 'message' => 'Campaña creada en borrador. Añade pasos y actívala.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'No se pudo crear: ' . $e->getMessage()]; }
