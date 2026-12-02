<?php
/** Grupo Huerta · Acción en bloque sobre trabajadores (cambio de estado). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_trabajadores.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$op  = (string)($_POST['op'] ?? '');
$ids = $_POST['ids'] ?? [];
if (!is_array($ids)) $ids = [$ids];
$ids = array_values(array_filter(array_map('intval', $ids), fn($v) => $v > 0));
if (!$ids) return ['ok' => false, 'msg' => 'No hay trabajadores seleccionados.', 'type' => 'error'];

try {
    if ($op === 'estado') {
        $estado = (string)($_POST['estado'] ?? '');
        if (!isset(hue_estados_trabajador()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE hue_trabajadores SET estado = ? WHERE id IN ($ph)")->execute(array_merge([$estado], $ids));
        foreach ($ids as $tid) hue_audit('rrhh', 'hue_trabajadores', $tid, 'estado', 'estado', null, $estado);
        return ['ok' => true, 'msg' => count($ids) . ' trabajador(es) actualizados a ' . hue_estados_trabajador()[$estado]['label'] . '.', 'type' => 'success'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
