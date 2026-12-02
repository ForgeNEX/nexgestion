<?php
/** pre_capitulo_save · Crea o edita un capítulo de un presupuesto. Devuelve flash. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id      = (int)($_POST['id'] ?? 0);
$preId   = (int)($_POST['presupuesto_id'] ?? 0);
$codigo  = trim((string)($_POST['codigo'] ?? ''));
$nombre  = trim((string)($_POST['nombre'] ?? ''));

if ($nombre === '') return ['errors' => ['nombre' => 'El nombre es obligatorio.'], 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_presupuesto_capitulos SET codigo=?, nombre=? WHERE id=?')->execute([$codigo, $nombre, $id]);
    } else {
        if (!hue_fetch('hue_presupuestos', $preId)) return ['ok' => false, 'msg' => 'Presupuesto no encontrado.', 'type' => 'error'];
        $orden = (int)$pdo->query('SELECT COALESCE(MAX(orden),0)+10 FROM hue_presupuesto_capitulos WHERE presupuesto_id=' . $preId)->fetchColumn();
        if ($codigo === '') $codigo = sprintf('%02d', max(1, $orden / 10));
        $pdo->prepare('INSERT INTO hue_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)')
            ->execute([$preId, $codigo, $nombre, $orden]);
    }
    hue_audit('presupuestos', 'hue_presupuesto_capitulos', $id ?: $preId, $id ? 'editar' : 'crear');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Capítulo guardado.', 'type' => 'success'];
