<?php
/**
 * gobp_plt_save · Crea o edita una plantilla de presupuesto (gob_plantillas): nombre,
 * tipo de obra (gob_tipos_obra) y márgenes por defecto GG/BI/indirectos que el
 * asistente de presupuestos precarga al partir de la plantilla.
 * Alta → HX-Redirect a la plantilla creada; edición → flash inline.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$tipo   = (string)($_POST['tipo_obra'] ?? 'reforma_integral');
if (!isset(gob_tipos_obra()[$tipo])) $tipo = 'reforma_integral';

$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre de la plantilla es obligatorio.';
$margenes = [];
foreach (['gg_pct' => 'GG %', 'bi_pct' => 'BI %', 'indirectos_pct' => 'Indirectos %'] as $k => $label) {
    $v = gob_dec($_POST[$k] ?? '');
    if ($v === null || $v < 0 || $v > 100) { $errors[$k] = $label . ': porcentaje entre 0 y 100.'; continue; }
    $margenes[$k] = $v;
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        if (!gob_fetch('gob_plantillas', $id)) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];
        $pdo->prepare('UPDATE gob_plantillas SET nombre=?, tipo_obra=?, gg_pct=?, bi_pct=?, indirectos_pct=? WHERE id=?')
            ->execute([$nombre, $tipo, $margenes['gg_pct'], $margenes['bi_pct'], $margenes['indirectos_pct'], $id]);
        gob_audit('config', 'gob_plantillas', $id, 'editar', null, null, $nombre);
    } else {
        $pdo->prepare('INSERT INTO gob_plantillas (nombre, tipo_obra, gg_pct, bi_pct, indirectos_pct) VALUES (?,?,?,?,?)')
            ->execute([$nombre, $tipo, $margenes['gg_pct'], $margenes['bi_pct'], $margenes['indirectos_pct']]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('config', 'gob_plantillas', $id, 'crear', null, null, $nombre);
        header('HX-Redirect: ' . gob_admin_url('router.php?view=gobp_plantillas&id=' . $id . '&saved=1'));
        return;
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Plantilla "' . $nombre . '" guardada. El asistente de presupuestos ya usa estos márgenes por defecto.', 'type' => 'success'];
