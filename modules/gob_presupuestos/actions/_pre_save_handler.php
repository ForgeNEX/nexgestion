<?php
/**
 * Persistencia compartida del asistente de presupuestos. Solo la invocan
 * gobp_pre_create.php (id=0, permiso crear) y gobp_pre_save.php (id>0, editar),
 * después de que el dispatcher y el guard local validen sus contratos.
 */

require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobp_presupuestos_ensure_columns($pdo);

$id         = (int)($_POST['id'] ?? 0);
$clientId   = (int)($_POST['client_id'] ?? 0);
$tipoObra   = trim((string)($_POST['tipo_obra'] ?? 'reforma_integral'));
$origen     = trim((string)($_POST['origen'] ?? 'manual'));
$validoH    = trim((string)($_POST['valido_hasta'] ?? ''));
$plantId    = (int)($_POST['plantilla_id'] ?? 0);
$notas      = trim((string)($_POST['notas'] ?? ''));
$estado     = trim((string)($_POST['estado'] ?? 'borrador'));
$superficie = gob_dec($_POST['superficie_m2'] ?? '');
$superficie = ($superficie !== null && (float)$superficie > 0) ? round((float)$superficie, 2) : null;

$gg  = (float)(gob_dec($_POST['gg_pct'] ?? '13') ?? 13);
$bi  = (float)(gob_dec($_POST['bi_pct'] ?? '6') ?? 6);
$ind = (float)(gob_dec($_POST['indirectos_pct'] ?? '0') ?? 0);
$mar = (float)(gob_dec($_POST['margen_pct'] ?? '0') ?? 0);

if (!isset(gob_tipos_obra()[$tipoObra])) $tipoObra = 'reforma_integral';
if (!isset(gobp_origenes_presupuesto()[$origen])) $origen = 'manual';
// El asistente solo guarda borrador/enviado; aceptar tiene su flujo (gobp_pre_aceptar).
if (!in_array($estado, ['borrador', 'enviado'], true)) $estado = 'borrador';

$estructura = json_decode((string)($_POST['estructura'] ?? '[]'), true);
if (!is_array($estructura)) $estructura = [];

$errors = [];
if ($clientId <= 0) $errors['client_id'] = 'Selecciona un cliente.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

$prev = null;
if ($id > 0) {
    $prev = gob_fetch('gob_presupuestos', $id);
    if (!$prev) return ['ok' => false, 'msg' => 'El presupuesto no existe.', 'type' => 'error'];
    if (!in_array($prev['estado'], ['borrador', 'pendiente_aprobacion', 'enviado'], true)) {
        return ['ok' => false, 'msg' => 'Solo se puede editar un presupuesto en borrador, pendiente de aprobación o enviado (estado actual: ' . $prev['estado'] . '). Duplícalo para crear una nueva versión.', 'type' => 'error'];
    }
    $estado = (string)$prev['estado']; // el guardado no cambia el estado de uno ya enviado
}

$validoIso = ($validoH !== '' && strtotime($validoH)) ? date('Y-m-d', strtotime($validoH)) : null;
$plantId   = $plantId > 0 ? $plantId : null;

try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();

    if ($id > 0) {
        $pdo->prepare("UPDATE gob_presupuestos
                          SET client_id=?, tipo_obra=?, origen=?, plantilla_id=?, valido_hasta=?,
                              superficie_m2=?,
                              gg_pct=?, bi_pct=?, indirectos_pct=?, margen_pct=?, estado=?, notas=?,
                              updated_at=" . gob_sql_now($pdo) . "
                        WHERE id=?")
            ->execute([$clientId, $tipoObra, $origen, $plantId, $validoIso, $superficie, $gg, $bi, $ind, $mar, $estado, $notas, $id]);
        gob_audit('presupuestos', 'gob_presupuestos', $id, 'editar');
    } else {
        $numero = gob_next_number($pdo, 'PRE');
        $pdo->prepare("INSERT INTO gob_presupuestos (numero, client_id, tipo_obra, origen, plantilla_id, valido_hasta, superficie_m2, gg_pct, bi_pct, indirectos_pct, margen_pct, estado, notas, version, created_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1,?)")
            ->execute([$numero, $clientId, $tipoObra, $origen, $plantId, $validoIso, $superficie, $gg, $bi, $ind, $mar, $estado, $notas, gob_current_user_id()]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('presupuestos', 'gob_presupuestos', $id, 'crear', null, null, $numero);
    }

    // Reemplazar capítulos/partidas por la estructura recibida.
    $pdo->prepare('DELETE FROM gob_presupuesto_partidas WHERE presupuesto_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_presupuesto_capitulos WHERE presupuesto_id=?')->execute([$id]);

    $insCap = $pdo->prepare('INSERT INTO gob_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)');
    $insPar = $pdo->prepare('INSERT INTO gob_presupuesto_partidas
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
            if (!isset(gobp_unidades()[$uni])) $uni = 'ud';
            $fte = (string)($p['fuente_precio'] ?? 'manual');
            if (!isset(gobp_fuentes_precio()[$fte])) $fte = 'manual';
            $insPar->execute([
                $id, $capId, trim((string)($p['codigo'] ?? '')), trim((string)($p['descripcion'] ?? 'Partida')),
                $uni, $cant, $pm, $pmo, $pin, $unit, $imp,
                trim((string)($p['categoria_mo'] ?? '')) ?: null, (float)($p['horas_mo'] ?? 0), $fte, $parOrden,
            ]);
        }
    }

    // Recalcular totales y refrescar el resumen IA.
    gobp_recalc_presupuesto($pdo, $id);
    $preRow = gob_fetch('gob_presupuestos', $id);
    if ($preRow) {
        $resumen = gobp_resumen_ia_presupuesto($pdo, $preRow);
        $pdo->prepare('UPDATE gob_presupuestos SET resumen_ia=? WHERE id=?')->execute([$resumen, $id]);
    }

    // La acción termina con HX-Redirect; no debe dejar la transacción pendiente.
    if ($pdo->inTransaction()) $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: ' . gob_admin_url('router.php?view=gobp_presupuesto_detalle&id=' . $id . '&saved=1'));
return;
