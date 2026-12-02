<?php
/**
 * gobp_plt_favorita · Marca/desmarca una plantilla como FAVORITA (frecuente).
 * Las favoritas se ordenan las primeras en el listado de plantillas y en el
 * selector del asistente. Columna gob_plantillas.favorita (0/1), creada de
 * forma idempotente por gobp_plantillas_ensure_schema para instalaciones
 * anteriores a esta versión.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

gobp_plantillas_ensure_schema($pdo);

$id  = (int)($_POST['id'] ?? 0);
$plt = $id > 0 ? gob_fetch('gob_plantillas', $id) : null;
if (!$plt) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];

$actual = (int)($plt['favorita'] ?? 0) === 1;
// Si viene "valor" se fuerza ese estado (idempotente); si no, se alterna.
$nuevo = isset($_POST['valor']) ? ((int)$_POST['valor'] === 1) : !$actual;

try {
    $pdo->prepare('UPDATE gob_plantillas SET favorita = ? WHERE id = ?')->execute([$nuevo ? 1 : 0, $id]);
    gob_audit('config', 'gob_plantillas', $id, 'editar', 'favorita', $actual ? '1' : '0', $nuevo ? '1' : '0');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo actualizar la plantilla: ' . $e->getMessage(), 'type' => 'error'];
}

return [
    'ok'       => true,
    'favorita' => $nuevo ? 1 : 0,
    'msg'      => $nuevo
        ? 'Plantilla «' . $plt['nombre'] . '» marcada como favorita: aparecerá la primera en el listado.'
        : 'Plantilla «' . $plt['nombre'] . '» ya no es favorita.',
    'type'     => 'success',
];
