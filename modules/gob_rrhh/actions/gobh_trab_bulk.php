<?php
/** NEX Obras · gob_rrhh · Acción en bloque sobre trabajadores (cambio de estado). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_trabajadores.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$op  = (string)($_POST['op'] ?? '');
$ids = $_POST['ids'] ?? [];
if (!is_array($ids)) $ids = [$ids];
$ids = array_values(array_filter(array_map('intval', $ids), fn($v) => $v > 0));
if (!$ids) return ['ok' => false, 'msg' => 'No hay trabajadores seleccionados.', 'type' => 'error'];

try {
    if ($op === 'estado') {
        $estado = (string)($_POST['estado'] ?? '');
        if (!isset(gobh_estados_trabajador()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE gob_trabajadores SET estado = ? WHERE id IN ($ph)")->execute(array_merge([$estado], $ids));
        foreach ($ids as $tid) gob_audit('rrhh', 'gob_trabajadores', $tid, 'estado', 'estado', null, $estado);
        return ['ok' => true, 'msg' => count($ids) . ' trabajador(es) actualizados a ' . gobh_estados_trabajador()[$estado]['label'] . '.', 'type' => 'success'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
