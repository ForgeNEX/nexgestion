<?php
/** Grupo Huerta · Ajuste manual del coste/hora real de una categoría (hue_categorias)
 *  con justificación obligatoria y auditada. Es la fuente del motor para MO. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_costes_mo.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$cat   = trim((string)($_POST['categoria'] ?? ''));
$coste = hue_dec($_POST['coste_hora_real'] ?? null);
$just  = trim((string)($_POST['justificacion'] ?? ''));

$errors = [];
if ($coste === null || $coste < 0) $errors['coste_hora_real'] = 'Indica un coste/hora válido.';
if ($just === '') $errors['justificacion'] = 'La justificación es obligatoria.';
if ($cat === '') return ['ok' => false, 'msg' => 'Categoría no indicada.', 'type' => 'error'];
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    $stC = $pdo->prepare("SELECT id, coste_hora_real FROM hue_categorias WHERE nombre = ?");
    $stC->execute([$cat]);
    $row = $stC->fetch();
    if (!$row) return ['ok' => false, 'msg' => 'Categoría no encontrada.', 'type' => 'error'];

    $pdo->prepare("UPDATE hue_categorias SET coste_hora_real = ?, justificacion_ajuste = ?, updated_at = " . hue_sql_now($pdo) . " WHERE nombre = ?")
        ->execute([round((float)$coste, 2), $just, $cat]);
    hue_audit('rrhh', 'hue_categorias', (int)$row['id'], 'ajuste_coste',
        'coste_hora_real', $row['coste_hora_real'], round((float)$coste, 2) . ' € — ' . $just);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Coste/hora ajustado para la categoría.', 'type' => 'success'];
