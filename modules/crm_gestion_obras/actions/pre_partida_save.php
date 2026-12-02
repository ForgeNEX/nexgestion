<?php
/**
 * pre_partida_save · Crea o edita una partida. Calcula unitario (mat+mo+ind) e
 * importe (cantidad × unitario), recalcula el presupuesto y refresca el resumen IA.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$preId  = (int)($_POST['presupuesto_id'] ?? 0);
$capId  = (int)($_POST['capitulo_id'] ?? 0);

$descripcion = trim((string)($_POST['descripcion'] ?? ''));
if ($descripcion === '') return ['errors' => ['descripcion' => 'La descripción es obligatoria.'], 'old' => $_POST];

$codigo   = trim((string)($_POST['codigo'] ?? ''));
$unidad   = (string)($_POST['unidad'] ?? 'ud'); if (!isset(go_unidades()[$unidad])) $unidad = 'ud';
$cantidad = (float)(go_dec($_POST['cantidad'] ?? '1') ?? 1);
$pMat     = (float)(go_dec($_POST['precio_material'] ?? '0') ?? 0);
$pMo      = (float)(go_dec($_POST['precio_mano_obra'] ?? '0') ?? 0);
$pInd     = (float)(go_dec($_POST['precio_indirecto'] ?? '0') ?? 0);
$horasMo  = (float)(go_dec($_POST['horas_mo'] ?? '0') ?? 0);
$catMo    = trim((string)($_POST['categoria_mo'] ?? '')) ?: null;

$unit = round($pMat + $pMo + $pInd, 2);
$imp  = round($cantidad * $unit, 2);

try {
    if ($id > 0) {
        $old = go_fetch('go_presupuesto_partidas', $id);
        if (!$old) return ['ok' => false, 'msg' => 'Partida no encontrada.', 'type' => 'error'];
        $preId = (int)$old['presupuesto_id'];
        // fuente: si el precio de material cambió a mano, marca 'manual'
        $fuente = (string)$old['fuente_precio'];
        if (abs((float)$old['precio_material'] - $pMat) >= 0.005) $fuente = 'manual';
        $pdo->prepare('UPDATE go_presupuesto_partidas
                          SET codigo=?, descripcion=?, unidad=?, cantidad=?, precio_material=?, precio_mano_obra=?, precio_indirecto=?,
                              precio_unitario=?, importe=?, horas_mo=?, categoria_mo=?, fuente_precio=?
                        WHERE id=?')
            ->execute([$codigo, $descripcion, $unidad, $cantidad, $pMat, $pMo, $pInd, $unit, $imp, $horasMo, $catMo, $fuente, $id]);
    } else {
        if (!go_fetch('go_presupuesto_capitulos', $capId)) return ['ok' => false, 'msg' => 'Capítulo no encontrado.', 'type' => 'error'];
        $orden = (int)$pdo->query('SELECT COALESCE(MAX(orden),0)+10 FROM go_presupuesto_partidas WHERE capitulo_id=' . $capId)->fetchColumn();

        // Partida nueva sin precio manual → consolidar en vivo contra las fuentes
        // reales (tarifas/catálogo/histórico/banco/RRHH); la fuente queda visible.
        $fuente = 'manual';
        $provId = null;
        if ($pMat <= 0 && $pMo <= 0) {
            $c = go_consolidar_partida($pdo, [
                'codigo' => $codigo, 'descripcion' => $descripcion, 'cantidad' => $cantidad,
                'precio_material' => 0.0, 'precio_mano_obra' => 0.0, 'precio_indirecto' => $pInd,
                'categoria_mo' => (string)$catMo, 'horas_mo' => $horasMo, 'fuente_precio' => 'manual',
            ]);
            $pMat   = (float)$c['precio_material'];
            $pMo    = (float)$c['precio_mano_obra'];
            $fuente = (string)$c['fuente_precio'];
            $provId = !empty($c['proveedor_id']) ? (int)$c['proveedor_id'] : null;
            $unit   = round($pMat + $pMo + $pInd, 2);
            $imp    = round($cantidad * $unit, 2);
        }
        $pdo->prepare('INSERT INTO go_presupuesto_partidas
            (presupuesto_id, capitulo_id, codigo, descripcion, unidad, cantidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe, proveedor_id, categoria_mo, horas_mo, fuente_precio, orden)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$preId, $capId, $codigo, $descripcion, $unidad, $cantidad, $pMat, $pMo, $pInd, $unit, $imp, $provId, $catMo, $horasMo, $fuente, $orden]);
        $id = (int)$pdo->lastInsertId();
    }

    go_recalc_presupuesto($pdo, $preId);
    $preRow = go_fetch('go_presupuestos', $preId);
    if ($preRow) {
        $pdo->prepare('UPDATE go_presupuestos SET resumen_ia=? WHERE id=?')->execute([go_resumen_ia_presupuesto($pdo, $preRow), $preId]);
    }
    go_audit('presupuestos', 'go_presupuesto_partidas', $id, 'editar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida guardada.', 'type' => 'success'];
