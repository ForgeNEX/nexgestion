<?php
/**
 * PROYECTOS · actions/proyecto_fase.php — Cambio rápido de fase desde la
 * cabecera del detalle (select → pjPost, JSON-friendly). Valida contra el
 * catálogo pj_fases(), actualiza fase+updated_at y audita el cambio; si la
 * fase nueva es 'cerrado' se audita además el cierre del proyecto.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.editar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$fase = trim((string)($_POST['fase'] ?? ''));

$p = $id > 0 ? pj_fetch('pj_proyectos', $id) : null;
if (!$p) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}
if (!isset(pj_fases()[$fase])) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Fase no válida.'];
}
$old = (string)$p['fase'];
if ($old === $fase) {
    return ['ok' => true, 'msg' => 'El proyecto ya estaba en esa fase.'];
}

try {
    $now = date('Y-m-d H:i:s'); // fecha en PHP: portabilidad SQLite/MySQL
    $pdo->prepare('UPDATE pj_proyectos SET fase = ?, updated_at = ? WHERE id = ?')
        ->execute([$fase, $now, $id]);
    pj_audit($id, 'pj_proyectos', $id, 'estado', 'fase', $old, $fase);
    if ($fase === 'cerrado') {
        pj_audit($id, 'pj_proyectos', $id, 'cerrar', 'fase', $old, 'cerrado');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al cambiar la fase: ' . $e->getMessage()];
}

$label = pj_fases()[$fase]['label'];
return ['ok' => true, 'type' => 'success', 'msg' => 'Fase actualizada a «' . $label . '».'];
