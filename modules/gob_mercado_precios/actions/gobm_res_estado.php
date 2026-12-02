<?php
/**
 * NEX Obras · gob_mercado_precios · Marca un resultado como descartado (o lo
 * devuelve a la cola). Descartar no borra: deja constancia de que esa fuente se
 * revisó y no servía.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_estudio_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? 'descartado');
$r = $id > 0 ? gob_fetch('gob_mp_resultados', $id) : null;
if (!$r) return ['ok' => false, 'msg' => 'Ese resultado ya no existe.', 'type' => 'error'];

$estados = gobm_estados_resultado();
if (!isset($estados[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE gob_mp_resultados SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    gob_audit('mercado_precios', 'gob_mp_resultados', $id, 'estado', 'estado', $r['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

gobm_estudio_recalc($pdo, (int)$r['estudio_id']);
return ['ok' => true, 'type' => 'success', 'msg' => $r['dominio'] . ' → ' . $estados[$estado]['label'] . '.'];
