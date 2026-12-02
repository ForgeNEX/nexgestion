<?php
/** CORECONS · Acción en bloque sobre trabajadores (cambio de estado). */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_trabajadores.bulk'], ['POST']);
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
        if (!isset(go_estados_trabajador()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE go_trabajadores SET estado = ? WHERE id IN ($ph)")->execute(array_merge([$estado], $ids));
        foreach ($ids as $tid) go_audit('rrhh', 'go_trabajadores', $tid, 'estado', 'estado', null, $estado);
        return ['ok' => true, 'msg' => count($ids) . ' trabajador(es) actualizados a ' . go_estados_trabajador()[$estado]['label'] . '.', 'type' => 'success'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
