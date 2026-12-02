<?php
/**
 * Grupo Huerta · Evaluación de subcontrata: puntualidad y calidad 1-5 (+estado).
 * La media de evaluaciones alimenta la ficha del proveedor en el dominio de
 * Compras (comparador ponderado).
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$sb = $id > 0 ? hue_fetch('hue_subcontratas', $id) : null;
if (!$sb) return ['ok' => false, 'msg' => 'La subcontrata no existe.', 'type' => 'error'];

$punt = (int)($_POST['puntualidad'] ?? 0);
$cal  = (int)($_POST['calidad'] ?? 0);
if ($punt < 1 || $punt > 5 || $cal < 1 || $cal > 5)
    return ['ok' => false, 'msg' => 'Puntualidad y calidad deben valorarse de 1 a 5.', 'type' => 'error'];
$estado = (string)($_POST['estado'] ?? $sb['estado']);
if (!isset(hue_estados_subcontrata()[$estado])) $estado = $sb['estado'];

try {
    $pdo->prepare('UPDATE hue_subcontratas SET puntualidad=?, calidad=?, estado=? WHERE id=?')
        ->execute([$punt, $cal, $estado, $id]);
    hue_audit('obras', 'hue_subcontratas', $id, 'evaluar', 'puntualidad/calidad',
        ($sb['puntualidad'] ?? '—') . '/' . ($sb['calidad'] ?? '—'), $punt . '/' . $cal);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la evaluación: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Evaluación guardada: puntualidad ' . $punt . '/5, calidad ' . $cal . '/5.', 'type' => 'success'];
