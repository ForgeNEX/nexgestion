<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$expedienteId = di_post_int('expediente_id');
$itemLabel    = di_post_str('item_label');
$phase        = strtoupper(di_post_str('phase', 'DOCUMENTACION'));
$obligatorio  = di_post_bool('obligatorio');
$venc         = di_post_nullable_date('vencimiento_at');

if ($expedienteId <= 0 || $itemLabel === '') {
    return ['ok' => false, 'error' => 'Faltan datos del ítem.'];
}

$stExp = $pdo->prepare('SELECT id FROM mod_docuinmo_expedientes WHERE id = ?');
$stExp->execute([$expedienteId]);
if (!$stExp->fetchColumn()) return ['ok' => false, 'error' => 'Expediente no encontrado.'];

try {
    $slug = preg_replace('/[^a-z0-9_]+/', '_', strtolower($itemLabel));
    $slug = trim((string)$slug, '_');
    if ($slug === '') $slug = 'item_' . time();

    $stOrd = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) + 10 FROM mod_docuinmo_expediente_items WHERE expediente_id = ? AND phase = ?');
    $stOrd->execute([$expedienteId, $phase]);
    $orden = (int)$stOrd->fetchColumn();

    $pdo->prepare('INSERT INTO mod_docuinmo_expediente_items (expediente_id, phase, item_key, item_label, obligatorio, orden, vencimiento_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$expedienteId, $phase, $slug, $itemLabel, $obligatorio, $orden, $venc]);
    return ['ok' => true, 'message' => 'Ítem añadido al checklist.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear el ítem.'];
}
