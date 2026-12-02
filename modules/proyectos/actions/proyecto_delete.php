<?php
/**
 * PROYECTOS · actions/proyecto_delete.php — Elimina un proyecto COMPLETO en
 * cascada dentro de una transacción: iniciativas, listas, tareas, dependencias,
 * baselines, hitos, documentos, riesgos, revisiones, horas, notas, vínculos de
 * tickets y su auditoría. Los drafts IA que apuntaban al proyecto quedan
 * desvinculados (no se borran). Deja un rastro final en pj_auditoria (sin
 * proyecto_id: el proyecto ya no existe) y devuelve flash de éxito.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_roadmap.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? pj_fetch('pj_proyectos', $id) : null;
if (!$row) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}
$nombre  = (string)$row['nombre'];
$cliente = (string)($row['cliente_nombre'] ?: pj_client_name((int)$row['client_id']));

try {
    $pdo->beginTransaction();

    // Recuento previo para el mensaje (una sola query portable)
    $stT = $pdo->prepare('SELECT COUNT(*) FROM pj_tareas WHERE proyecto_id = ?');
    $stT->execute([$id]);
    $nTareas = (int)$stT->fetchColumn();
    $stH = $pdo->prepare('SELECT COUNT(*) FROM pj_hitos WHERE proyecto_id = ?');
    $stH->execute([$id]);
    $nHitos = (int)$stH->fetchColumn();

    // Cascada completa: todas las tablas hijas con proyecto_id
    foreach (['pj_dependencias', 'pj_horas', 'pj_notas', 'pj_documentos', 'pj_riesgos',
              'pj_revisiones', 'pj_hitos', 'pj_baselines', 'pj_tareas', 'pj_listas',
              'pj_iniciativas', 'pj_ticket_links', 'pj_auditoria'] as $tabla) {
        $pdo->prepare("DELETE FROM {$tabla} WHERE proyecto_id = ?")->execute([$id]);
    }
    // Drafts IA que crearon este proyecto: se conservan pero sin el vínculo
    $pdo->prepare('UPDATE pj_ia_drafts SET proyecto_id = NULL WHERE proyecto_id = ?')->execute([$id]);

    $pdo->prepare('DELETE FROM pj_proyectos WHERE id = ?')->execute([$id]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar el proyecto: ' . $e->getMessage()];
}

// Rastro final fuera de la transacción (la auditoría del proyecto ya no existe)
pj_audit(null, 'pj_proyectos', $id, 'eliminar', 'nombre', $nombre . ' (' . $cliente . ')', null);

return ['ok' => true, 'type' => 'success',
        'msg' => 'Proyecto «' . $nombre . '» eliminado con todo su contenido (' . $nTareas . ' tareas, ' . $nHitos . ' hitos).'];
