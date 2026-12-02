<?php
/**
 * PROYECTOS · actions/plantilla_duplicar.php — Duplica una plantilla con toda
 * su estructura JSON. El nombre de la copia es «X (copia)» — o «X (copia N)»
 * si ya existe — para poder distinguirla en el listado. Origen 'manual'
 * (la copia nace editable a mano aunque la original viniera de IA o proyecto).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_plantillas.crear']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? pj_fetch('pj_plantillas', $id) : null;
if (!$row) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Plantilla no encontrada.'];
}

// Nombre de la copia sin colisiones: «X (copia)», «X (copia 2)», …
$base = (string)$row['nombre'];
$nuevoNombre = $base . ' (copia)';
try {
    $stN = $pdo->prepare('SELECT COUNT(*) FROM pj_plantillas WHERE nombre = ?');
    $n = 1;
    while (true) {
        $stN->execute([$nuevoNombre]);
        if ((int)$stN->fetchColumn() === 0 || $n > 50) break;
        $n++;
        $nuevoNombre = $base . ' (copia ' . $n . ')';
    }
} catch (Throwable $e) {}

$now = date('Y-m-d H:i:s'); // fecha en PHP: portabilidad

try {
    $pdo->prepare('INSERT INTO pj_plantillas (nombre, tipo, descripcion, estructura, origen, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$nuevoNombre, (string)$row['tipo'], $row['descripcion'], (string)$row['estructura'], 'manual', $now, $now]);
    $nuevoId = (int)$pdo->lastInsertId();
    pj_audit(null, 'pj_plantillas', $nuevoId, 'crear', 'nombre', 'Duplicado de «' . $base . '» (#' . $id . ')', $nuevoNombre);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al duplicar la plantilla: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Plantilla duplicada como «' . $nuevoNombre . '». Ya puedes editarla.'];
