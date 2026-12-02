<?php
/**
 * Alta / edición de producción (vista tec_produccion).
 *  - Alta rápida (principio de la app: basta ID de orden + tipo): tecnico_id, fecha, codigo_orden, actividad_id, cantidad, festivo, operadora_id, notas.
 *  - Edición: lo mismo + id.
 *  - modo=hoja: guarda una línea de la hoja "PRODUCCION ORANGE" → tecnico_id, fecha, codigo_orden, celdas[COLUMNA]=cantidad,
 *    fecha_orig, codigo_orig (línea editada), operadora_id.
 */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_produccion.registrar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/tec_produccion.php';

$in = $_POST;
$tecnicoId = (int) ($in['tecnico_id'] ?? 0);
$op = (int) ($in['operadora_id'] ?? 0) ?: null;

try {
    if (($in['modo'] ?? '') === 'hoja') {
        $celdas = is_array($in['celdas'] ?? null) ? $in['celdas'] : [];
        $pdo->beginTransaction();
        $r = tec_prod_hoja_guardar($pdo, $tecnicoId, (string) ($in['fecha'] ?? ''), (string) ($in['codigo_orden'] ?? ''), $celdas,
            (string) ($in['fecha_orig'] ?? ''), (string) ($in['codigo_orig'] ?? ''), $op);
        $pdo->commit();
        tec_log($pdo, 'produccion', null, 'hoja_linea', tec_json(['codigo' => $in['codigo_orden'] ?? '', 'r' => $r]), $tecnicoId);
        $cambios = $r['insertadas'] + $r['actualizadas'] + $r['eliminadas'];
        return ['ok' => true, 'message' => $cambios === 0 ? 'Sin cambios en la línea.' : sprintf('Línea guardada (%d nuevas, %d ajustadas, %d quitadas).', $r['insertadas'], $r['actualizadas'], $r['eliminadas'])];
    }

    $id = (int) ($in['id'] ?? 0);
    $actividadId = (int) ($in['actividad_id'] ?? 0);
    $codigo = mb_substr(trim((string) ($in['codigo_orden'] ?? '')), 0, 80);
    $fecha = tec_date((string) ($in['fecha'] ?? '')) ?: ($id > 0 ? '' : tec_today());
    $cant = tec_num($in['cantidad'] ?? '1');
    if ($tecnicoId <= 0 || !tec_tecnico($pdo, $tecnicoId)) {
        return ['ok' => false, 'error' => 'Elige el técnico.'];
    }
    if ($actividadId <= 0) {
        return ['ok' => false, 'error' => 'Elige el tipo de trabajo (actividad del baremo).'];
    }
    if ($cant <= 0) {
        $cant = 1.0;
    }
    $orden = tec_prod_orden_por_codigo($pdo, $codigo);
    if ($op === null && $orden) {
        $op = (int) $orden['operadora_id'];
    }
    if ($id > 0) {
        $d = ['tecnico_id' => $tecnicoId, 'codigo_orden' => $codigo, 'actividad_id' => $actividadId, 'cantidad' => $cant,
            'festivo' => !empty($in['festivo']) ? 1 : 0, 'operadora_id' => $op, 'notas' => (string) ($in['notas'] ?? '')];
        if ($fecha !== '') {
            $d['fecha'] = $fecha;
        }
        tec_prod_actualizar($pdo, $id, $d);
        tec_log($pdo, 'produccion', $id, 'editar', $codigo, $tecnicoId);
        return ['ok' => true, 'message' => 'Línea de producción actualizada.', 'id' => $id];
    }
    if ($codigo !== '') {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM tec_produccion WHERE tecnico_id = :t AND codigo_orden = :c AND actividad_id = :a AND fecha = :f AND estado <> :r');
        $dup->execute([':t' => $tecnicoId, ':c' => $codigo, ':a' => $actividadId, ':f' => $fecha, ':r' => 'rechazado']);
        if ((int) $dup->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Ese ID de orden ya tiene registrado este tipo de trabajo ese día para el técnico.'];
        }
    }
    $nuevo = tec_produccion_insertar($pdo, [
        'tecnico_id' => $tecnicoId, 'fecha' => $fecha, 'actividad_id' => $actividadId, 'operadora_id' => $op,
        'orden_id' => $orden ? (int) $orden['id'] : null, 'codigo_orden' => $codigo, 'cantidad' => $cant,
        'festivo' => !empty($in['festivo']) ? 1 : 0, 'origen' => 'manual', 'estado' => 'pendiente', 'notas' => (string) ($in['notas'] ?? ''),
    ]);
    tec_log($pdo, 'produccion', $nuevo, 'alta', $codigo, $tecnicoId);
    return ['ok' => true, 'message' => 'Producción registrada' . ($codigo !== '' ? ' (' . $codigo . ')' : '') . '.', 'id' => $nuevo];
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] produccion_guardar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la producción.'];
}
