<?php
/**
 * ia_riesgo_gestionar · Marca un riesgo activo como gestionado
 * (go_riesgos.estado='gestionado' + gestionado_by/gestionado_at).
 * Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_ia_paneles.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id = (int)($_POST['id'] ?? 0);
$riesgo = $id > 0 ? go_fetch('go_riesgos', $id) : null;
if (!$riesgo) return ['ok' => false, 'msg' => 'Riesgo no encontrado.', 'type' => 'error'];
if ($riesgo['estado'] !== 'activo') return ['ok' => false, 'msg' => 'El riesgo ya está gestionado.', 'type' => 'error'];

try {
    $pdo->prepare("UPDATE go_riesgos SET estado='gestionado', gestionado_by=?, gestionado_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([go_current_user_id(), $id]);
    go_audit('ia', 'go_riesgos', $id, 'gestionar', 'estado', 'activo', 'gestionado');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al gestionar el riesgo: ' . $e->getMessage(), 'type' => 'error'];
}

$tipos = go_tipos_riesgo();
return ['ok' => true, 'msg' => 'Riesgo de ' . strtolower($tipos[$riesgo['tipo']]['label'] ?? $riesgo['tipo']) . ' de ' . go_obra_label((int)$riesgo['obra_id']) . ' marcado como gestionado.', 'type' => 'success'];
