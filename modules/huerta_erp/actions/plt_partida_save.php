<?php
/**
 * plt_partida_save · Crea o edita una partida de plantilla
 * (hue_plantilla_partidas): capítulo, código, descripción, unidad, cantidad de
 * referencia, categoría de mano de obra (hue_categorias) + horas, material
 * opcional (hue_materiales) y orden. El wizard de presupuestos consolida el
 * precio de cada partida al usarla (material → cascada, MO → coste/hora real).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_plantillas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$pltId  = (int)($_POST['plantilla_id'] ?? 0);
if ($pltId <= 0 || !hue_fetch('hue_plantillas', $pltId)) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];

$capitulo = trim((string)($_POST['capitulo'] ?? '')); if ($capitulo === '') $capitulo = 'General';
$codigo   = trim((string)($_POST['codigo'] ?? ''));
$desc     = trim((string)($_POST['descripcion'] ?? ''));
$unidad   = (string)($_POST['unidad'] ?? 'ud'); if (!isset(hue_unidades()[$unidad])) $unidad = 'ud';
$cantidad = hue_dec($_POST['cantidad_ref'] ?? '');
$catMo    = trim((string)($_POST['categoria_mo'] ?? ''));
$horasMo  = hue_dec($_POST['horas_mo'] ?? '');
$matId    = (int)($_POST['material_id'] ?? 0);
$orden    = (int)($_POST['orden'] ?? 0);

$errors = [];
if ($desc === '') $errors['descripcion'] = 'La descripción de la partida es obligatoria.';
if ($cantidad === null || $cantidad <= 0) $errors['cantidad_ref'] = 'Indica una cantidad de referencia mayor que 0.';
if ($horasMo === null || $horasMo < 0) $horasMo = 0;
if ($catMo !== '') {
    $st = $pdo->prepare('SELECT COUNT(*) FROM hue_categorias WHERE nombre = ?');
    $st->execute([$catMo]);
    if (!(int)$st->fetchColumn()) $errors['categoria_mo'] = 'Categoría de mano de obra desconocida.';
}
if ($matId > 0 && !hue_fetch('hue_materiales', $matId)) $errors['material_id'] = 'Material no encontrado.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($orden <= 0) {
        $st = $pdo->prepare('SELECT COALESCE(MAX(orden),0) + 10 FROM hue_plantilla_partidas WHERE plantilla_id = ?');
        $st->execute([$pltId]);
        $orden = (int)$st->fetchColumn();
    }
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_plantilla_partidas SET capitulo=?, codigo=?, descripcion=?, unidad=?, cantidad_ref=?, categoria_mo=?, horas_mo=?, material_id=?, orden=? WHERE id=? AND plantilla_id=?')
            ->execute([$capitulo, $codigo, $desc, $unidad, $cantidad, $catMo !== '' ? $catMo : null, $horasMo, $matId > 0 ? $matId : null, $orden, $id, $pltId]);
        hue_audit('config', 'hue_plantilla_partidas', $id, 'editar', null, null, $desc);
    } else {
        $pdo->prepare('INSERT INTO hue_plantilla_partidas (plantilla_id, capitulo, codigo, descripcion, unidad, cantidad_ref, categoria_mo, horas_mo, material_id, orden) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$pltId, $capitulo, $codigo, $desc, $unidad, $cantidad, $catMo !== '' ? $catMo : null, $horasMo, $matId > 0 ? $matId : null, $orden]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('config', 'hue_plantilla_partidas', $id, 'crear', null, null, $desc);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la partida: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida guardada en el capítulo ' . $capitulo . '.', 'type' => 'success'];
