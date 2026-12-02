<?php
/**
 * CORECONS · Acción masiva sobre obras seleccionadas. op=estado cambia el
 * estado de todas las ids[] (fija fecha_fin_real al pasar a terminada/entregada).
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyectos.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
$op  = (string)($_POST['op'] ?? 'estado');
if (!$ids) return ['ok' => false, 'msg' => 'No hay obras seleccionadas.', 'type' => 'error'];

if ($op !== 'estado') return ['ok' => false, 'msg' => 'Operación masiva no soportada: ' . $op, 'type' => 'error'];

$estado = (string)($_POST['estado'] ?? '');
if (!isset(go_estados_obra()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

$n = 0;
try {
    $cerrando = in_array($estado, ['terminada', 'entregada'], true);
    $upd = $pdo->prepare("UPDATE go_obras SET estado=?, fecha_fin_real = CASE WHEN ? = 1 THEN COALESCE(fecha_fin_real, " . go_sql_today($pdo) . ") ELSE fecha_fin_real END, updated_at=" . go_sql_now($pdo) . " WHERE id=?");
    foreach ($ids as $oid) {
        $prev = go_fetch('go_obras', $oid);
        if (!$prev || $prev['estado'] === $estado) continue;
        $upd->execute([$estado, $cerrando ? 1 : 0, $oid]);
        go_audit('obras', 'go_obras', $oid, 'cambiar_estado', 'estado', $prev['estado'], $estado);
        $n++;
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error en la operación masiva: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $n . ' obra(s) actualizadas a ' . go_estados_obra()[$estado]['label'] . '.', 'type' => 'success'];
