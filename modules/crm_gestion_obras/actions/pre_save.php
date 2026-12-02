<?php
/**
 * pre_save · Inserta o actualiza un presupuesto + sus capítulos y partidas.
 * Recibe los datos generales, los coeficientes y la estructura (JSON) del wizard.
 * Recalcula PEM/PEC con go_recalc_presupuesto, genera número (PRE) al crear y
 * guarda el resumen en lenguaje natural (go_resumen_ia_presupuesto).
 * Éxito → HX-Redirect a la vista de detalle. Validación → errores + old.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuestos.editar', 'obras_presupuesto_form.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id        = (int)($_POST['id'] ?? 0);
$clientId  = (int)($_POST['client_id'] ?? 0);
$tipoObra  = trim((string)($_POST['tipo_obra'] ?? 'reforma_integral'));
$origen    = trim((string)($_POST['origen'] ?? 'manual'));
$validoH   = trim((string)($_POST['valido_hasta'] ?? ''));
$plantId   = (int)($_POST['plantilla_id'] ?? 0);
$notas     = trim((string)($_POST['notas'] ?? ''));
$estado    = trim((string)($_POST['estado'] ?? 'borrador'));

$gg  = (float)(go_dec($_POST['gg_pct'] ?? '13') ?? 13);
$bi  = (float)(go_dec($_POST['bi_pct'] ?? '6') ?? 6);
$ind = (float)(go_dec($_POST['indirectos_pct'] ?? '0') ?? 0);
$mar = (float)(go_dec($_POST['margen_pct'] ?? '0') ?? 0);

if (!isset(go_tipos_obra()[$tipoObra]))            $tipoObra = 'reforma_integral';
if (!isset(go_origenes_presupuesto()[$origen]))    $origen = 'manual';
// El asistente solo guarda borrador/enviado; aceptar tiene su flujo (pre_aceptar)
if (!in_array($estado, ['borrador', 'enviado'], true)) $estado = 'borrador';

$estructura = json_decode((string)($_POST['estructura'] ?? '[]'), true);
if (!is_array($estructura)) $estructura = [];

$errors = [];
if ($clientId <= 0) $errors['client_id'] = 'Selecciona un cliente.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

if ($id > 0) {
    $prev = go_fetch('go_presupuestos', $id);
    if (!$prev) return ['ok' => false, 'msg' => 'El presupuesto no existe.', 'type' => 'error'];
    if (!in_array($prev['estado'], ['borrador', 'enviado'], true)) {
        return ['ok' => false, 'msg' => 'Solo se puede editar un presupuesto en borrador o enviado (estado actual: ' . $prev['estado'] . '). Duplícalo para crear una nueva versión.', 'type' => 'error'];
    }
    $estado = (string)$prev['estado']; // el guardado no cambia el estado de uno ya enviado
}

$validoIso = ($validoH !== '' && strtotime($validoH)) ? date('Y-m-d', strtotime($validoH)) : null;
$plantId   = $plantId > 0 ? $plantId : null;

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();

    if ($id > 0) {
        $pdo->prepare("UPDATE go_presupuestos
                          SET client_id=?, tipo_obra=?, origen=?, plantilla_id=?, valido_hasta=?,
                              gg_pct=?, bi_pct=?, indirectos_pct=?, margen_pct=?, estado=?, notas=?,
                              updated_at=" . go_sql_now($pdo) . "
                        WHERE id=?")
            ->execute([$clientId, $tipoObra, $origen, $plantId, $validoIso, $gg, $bi, $ind, $mar, $estado, $notas, $id]);
        go_audit('presupuestos', 'go_presupuestos', $id, 'editar');
    } else {
        $numero = go_next_number($pdo, 'PRE');
        $pdo->prepare("INSERT INTO go_presupuestos (numero, client_id, tipo_obra, origen, plantilla_id, valido_hasta, gg_pct, bi_pct, indirectos_pct, margen_pct, estado, notas, version, created_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,?)")
            ->execute([$numero, $clientId, $tipoObra, $origen, $plantId, $validoIso, $gg, $bi, $ind, $mar, $estado, $notas, go_current_user_id()]);
        $id = (int)$pdo->lastInsertId();
        go_audit('presupuestos', 'go_presupuestos', $id, 'crear', null, null, $numero);
    }

    // Reemplazar capítulos/partidas por la estructura recibida
    $pdo->prepare('DELETE FROM go_presupuesto_partidas WHERE presupuesto_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_presupuesto_capitulos WHERE presupuesto_id=?')->execute([$id]);

    $insCap = $pdo->prepare('INSERT INTO go_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)');
    $insPar = $pdo->prepare('INSERT INTO go_presupuesto_partidas
        (presupuesto_id, capitulo_id, codigo, descripcion, unidad, cantidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe, categoria_mo, horas_mo, fuente_precio, orden)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

    $capOrden = 0;
    foreach ($estructura as $cap) {
        $capOrden += 10;
        $codCap = trim((string)($cap['codigo'] ?? ''));
        if ($codCap === '') $codCap = sprintf('%02d', $capOrden / 10);
        $insCap->execute([$id, $codCap, trim((string)($cap['nombre'] ?? 'Capítulo')), $capOrden]);
        $capId = (int)$pdo->lastInsertId();
        $parOrden = 0;
        foreach ((array)($cap['partidas'] ?? []) as $p) {
            $parOrden += 10;
            $cant = (float)($p['cantidad'] ?? 1);
            $pm   = (float)($p['precio_material'] ?? 0);
            $pmo  = (float)($p['precio_mano_obra'] ?? 0);
            $pin  = (float)($p['precio_indirecto'] ?? 0);
            $unit = round($pm + $pmo + $pin, 2);
            $imp  = round($cant * $unit, 2);
            $uni  = (string)($p['unidad'] ?? 'ud');
            if (!isset(go_unidades()[$uni])) $uni = 'ud';
            $fte  = (string)($p['fuente_precio'] ?? 'manual');
            if (!isset(go_fuentes_precio()[$fte])) $fte = 'manual';
            $insPar->execute([
                $id, $capId, trim((string)($p['codigo'] ?? '')), trim((string)($p['descripcion'] ?? 'Partida')),
                $uni, $cant, $pm, $pmo, $pin, $unit, $imp,
                trim((string)($p['categoria_mo'] ?? '')) ?: null, (float)($p['horas_mo'] ?? 0), $fte, $parOrden,
            ]);
        }
    }

    // Recalcular totales y refrescar el resumen IA
    go_recalc_presupuesto($pdo, $id);
    $preRow = go_fetch('go_presupuestos', $id);
    if ($preRow) {
        $resumen = go_resumen_ia_presupuesto($pdo, $preRow);
        $pdo->prepare('UPDATE go_presupuestos SET resumen_ia=? WHERE id=?')->execute([$resumen, $id]);
    }

    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: router.php?view=obras_presupuesto_detalle&id=' . $id . '&saved=1');
return;
