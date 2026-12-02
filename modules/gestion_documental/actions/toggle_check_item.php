<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Gestión Documental · Cambia el estado de un ítem del checklist y, opcionalmente,
 * su vencimiento, obligatoriedad u observaciones (si el formulario los envía).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$itemId = gd_post_int('item_id');
if ($itemId <= 0) return ['ok' => false, 'error' => 'Ítem inválido.'];

$stChk = $pdo->prepare('SELECT id FROM mod_gestdoc_expediente_items WHERE id = ?');
$stChk->execute([$itemId]);
if (!$stChk->fetchColumn()) return ['ok' => false, 'error' => 'Ítem no encontrado.'];

$set = []; $params = [];

if (array_key_exists('estado_item', $_POST)) {
    $estado = strtolower(gd_post_str('estado_item', 'pendiente'));
    if (!gd_allowed_item_estado($estado)) return ['ok' => false, 'error' => 'Estado de ítem inválido.'];
    $set[] = 'estado_item = ?'; $params[] = $estado;
}
if (array_key_exists('vencimiento_at', $_POST)) {
    $set[] = 'vencimiento_at = ?'; $params[] = gd_post_nullable_date('vencimiento_at');
}
if (array_key_exists('obligatorio', $_POST)) {
    $set[] = 'obligatorio = ?'; $params[] = gd_post_bool('obligatorio');
}
if (array_key_exists('observaciones', $_POST)) {
    $obs = gd_post_str('observaciones');
    $set[] = 'observaciones = ?'; $params[] = ($obs === '' ? null : $obs);
}
if (!$set) return ['ok' => true, 'message' => 'Sin cambios.'];

try {
    $params[] = $itemId;
    $pdo->prepare('UPDATE mod_gestdoc_expediente_items SET ' . implode(', ', $set) . ', updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute($params);
    return ['ok' => true, 'message' => 'Ítem actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar el ítem.'];
}
