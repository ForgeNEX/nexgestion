<?php
/**
 * NEX Obras · gob_mercado_precios · Cambia el estado de un estudio.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_mercado.editar', 'gobm_estudio_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$e = $id > 0 ? gob_fetch('gob_mp_estudios', $id) : null;
if (!$e) return ['ok' => false, 'msg' => 'Ese estudio ya no existe.', 'type' => 'error'];

$estados = gobm_estados_estudio();
if (!isset($estados[$estado])) {
    return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
}

try {
    $pdo->prepare('UPDATE gob_mp_estudios SET estado = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
        ->execute([$estado, $id]);
    gob_audit('mercado_precios', 'gob_mp_estudios', $id, 'estado', 'estado', $e['estado'], $estado);
} catch (Throwable $ex) {
    return ['ok' => false, 'msg' => 'No se pudo cambiar el estado: ' . $ex->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'type' => 'success',
        'msg' => 'Estudio «' . $e['titulo'] . '» → ' . $estados[$estado]['label'] . '.'];
