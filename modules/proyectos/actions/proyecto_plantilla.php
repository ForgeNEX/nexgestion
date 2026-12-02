<?php
/**
 * PROYECTOS · actions/proyecto_plantilla.php — Serializa un proyecto real a
 * plantilla reutilizable (pj_proyecto_a_estructura → INSERT pj_plantillas con
 * origen 'proyecto'). El flash orienta al usuario hacia la vista Plantillas.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.gestionar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$p  = $id > 0 ? pj_fetch('pj_proyectos', $id) : null;
if (!$p) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

try {
    $estructura = pj_proyecto_a_estructura($pdo, $id);
    if (empty($estructura['iniciativas']) && empty($estructura['hitos'])) {
        return ['ok' => false, 'type' => 'error', 'msg' => 'El proyecto no tiene estructura (iniciativas, tareas u hitos) que guardar como plantilla.'];
    }
    $nombre = 'Plantilla · ' . (string)$p['nombre'];
    $pdo->prepare('INSERT INTO pj_plantillas (nombre, tipo, descripcion, estructura, origen) VALUES (?,?,?,?,?)')
        ->execute([
            $nombre,
            'general',
            'Generada desde el proyecto «' . (string)$p['nombre'] . '» el ' . pj_date_es(date('Y-m-d')) . '.',
            json_encode($estructura, JSON_UNESCAPED_UNICODE),
            'proyecto',
        ]);
    $plantillaId = (int)$pdo->lastInsertId();
    pj_audit($id, 'pj_plantillas', $plantillaId, 'crear', 'origen', null, 'proyecto:' . $id);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al crear la plantilla: ' . $e->getMessage()];
}

return [
    'ok'   => true,
    'type' => 'success',
    'msg'  => 'Plantilla «' . $nombre . '» creada. La encontrarás en Proyectos → Plantillas.',
    'link' => 'router.php?view=proyectos_plantillas',
    'plantilla_id' => $plantillaId,
];
