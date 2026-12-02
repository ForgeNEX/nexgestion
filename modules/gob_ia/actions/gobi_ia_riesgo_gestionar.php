<?php
/**
 * gobi_ia_riesgo_gestionar · Marca un riesgo activo como gestionado
 * (gob_riesgos.estado='gestionado' + gestionado_by/gestionado_at).
 * Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$riesgo = $id > 0 ? gob_fetch('gob_riesgos', $id) : null;
if (!$riesgo) return ['ok' => false, 'msg' => 'Riesgo no encontrado.', 'type' => 'error'];
if ($riesgo['estado'] !== 'activo') return ['ok' => false, 'msg' => 'El riesgo ya está gestionado.', 'type' => 'error'];

try {
    $pdo->prepare("UPDATE gob_riesgos SET estado='gestionado', gestionado_by=?, gestionado_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([gob_current_user_id(), $id]);
    gob_audit('ia', 'gob_riesgos', $id, 'gestionar', 'estado', 'activo', 'gestionado');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al gestionar el riesgo: ' . $e->getMessage(), 'type' => 'error'];
}

$tipos = gobi_tipos_riesgo();
return ['ok' => true, 'msg' => 'Riesgo de ' . strtolower($tipos[$riesgo['tipo']]['label'] ?? $riesgo['tipo']) . ' de ' . gob_obra_label((int)$riesgo['obra_id']) . ' marcado como gestionado.', 'type' => 'success'];
