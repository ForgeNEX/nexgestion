<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_polizas.crear'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PÓLIZAS · verificación asíncrona del nº de póliza (poliza_form).
 * GET number (+id para excluirse al editar). Se llama con fetch
 * Accept:application/json → el router emite el array como JSON.
 * Devuelve {ok:true, available:bool, msg}.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('crear');
$src    = $_GET + $_POST;
$number = trim((string)($src['number'] ?? $src['numero'] ?? ''));
$id     = (int)($src['id'] ?? 0);

if ($number === '') {
    return ['ok' => true, 'available' => false, 'msg' => 'Indica un número de póliza.'];
}

$st = $pdo->prepare('SELECT policy_number FROM cs_polizas WHERE policy_number = ? AND id != ? AND deleted_at IS NULL LIMIT 1');
$st->execute([$number, $id]);
$exists = (bool)$st->fetchColumn();

return ['ok' => true, 'available' => !$exists,
        'msg' => $exists ? 'Ya existe otra póliza con este número.' : 'Número disponible.'];
