<?php
/**
 * CORECONS · Scheduler portable de jobs diarios.
 * En producción estos jobs corren vía cron del core NEXGESTION; en preview (y
 * como fallback) se ejecutan de forma perezosa una vez al día desde el
 * bootstrap: go_run_daily_jobs() usa el setting go_last_daily_run como guard.
 * Jobs: caducidad y recordatorio de presupuestos, alerta de desviaciones,
 * garantías/avales, PRL, cuellos de botella del pipeline, facturas/tesorería
 * vencidas, recálculo del motor (coste/hora, riesgos, progreso) y detección de
 * clientes inactivos.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/engine.php';

function go_run_daily_jobs(PDO $pdo): void
{
    $hoy = date('Y-m-d');
    // Guard diario: una sola ejecución por día. Esto también limita de forma
    // natural los recordatorios (vencimientos próximos) a un aviso diario.
    if (go_setting_get('go_last_daily_run') === $hoy) return;

    // Cada job va aislado en try/catch: un fallo no debe tumbar al resto
    $log = [];
    try { $log['presupuestos'] = go_job_presupuestos($pdo); }        catch (Throwable $e) { $log['presupuestos'] = 'ERR ' . $e->getMessage(); }
    try { $log['desviaciones'] = go_job_desviaciones($pdo); }        catch (Throwable $e) { $log['desviaciones'] = 'ERR ' . $e->getMessage(); }
    try { $log['garantias']    = go_job_garantias_avales($pdo); }    catch (Throwable $e) { $log['garantias'] = 'ERR ' . $e->getMessage(); }
    try { $log['prl']          = go_job_prl($pdo); }                 catch (Throwable $e) { $log['prl'] = 'ERR ' . $e->getMessage(); }
    try { $log['pipeline']     = go_job_oportunidades($pdo); }       catch (Throwable $e) { $log['pipeline'] = 'ERR ' . $e->getMessage(); }
    try { $log['facturas']     = go_job_facturas_tesoreria($pdo); }  catch (Throwable $e) { $log['facturas'] = 'ERR ' . $e->getMessage(); }
    try { $log['motor']        = go_job_motor($pdo); }               catch (Throwable $e) { $log['motor'] = 'ERR ' . $e->getMessage(); }
    try { $log['clientes']     = go_job_clientes_inactivos($pdo); }  catch (Throwable $e) { $log['clientes'] = 'ERR ' . $e->getMessage(); }

    // Se marca la ejecución AL FINAL: los try/catch garantizan llegar aquí
    go_setting_set('go_last_daily_run', $hoy, 'system');
    go_setting_set('go_last_daily_log', json_encode($log, JSON_UNESCAPED_UNICODE), 'system');
}

/**
 * Job 1 · Presupuestos: los enviados con validez pasada caducan (+ aviso al
 * creador) y los que vencen en ≤7 días generan un recordatorio de seguimiento.
 */
function go_job_presupuestos(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 1a) enviados con valido_hasta pasada → 'caducado' + aviso al creador
    $cad = 0;
    $st  = $pdo->prepare("SELECT * FROM go_presupuestos
                           WHERE estado = 'enviado' AND valido_hasta IS NOT NULL AND date(valido_hasta) < date(?)");
    $st->execute([$hoy]);
    $upd = $pdo->prepare("UPDATE go_presupuestos SET estado = 'caducado', updated_at = " . go_sql_now($pdo) . " WHERE id = ?");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $upd->execute([(int)$p['id']]);
        go_audit('presupuestos', 'go_presupuestos', (int)$p['id'], 'estado', 'estado', 'enviado', 'caducado');
        go_notify((int)$p['created_by'] ?: 1, 'alerta', 'Presupuesto caducado: ' . $p['numero'],
            'La validez venció el ' . go_date_es($p['valido_hasta']) . ' sin respuesta del cliente.',
            'router.php?view=obras_presupuesto_detalle&id=' . (int)$p['id']);
        $cad++;
    }

    // 1b) enviados que vencen en ≤7 días → recordatorio de seguimiento
    //     (el guard diario del runner ya evita repetir el aviso el mismo día)
    $avi = 0;
    $st  = $pdo->prepare("SELECT * FROM go_presupuestos
                           WHERE estado = 'enviado' AND valido_hasta IS NOT NULL
                             AND date(valido_hasta) BETWEEN date(?) AND date(?, '+7 days')");
    $st->execute([$hoy, $hoy]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $dias = go_days_until($p['valido_hasta']);
        go_notify((int)$p['created_by'] ?: 1, 'info', 'Presupuesto próximo a caducar: ' . $p['numero'],
            'Vence el ' . go_date_es($p['valido_hasta']) . ($dias !== null ? ' (' . $dias . ' día(s))' : '')
                . '. Conviene hacer seguimiento con el cliente.',
            'router.php?view=obras_presupuesto_detalle&id=' . (int)$p['id']);
        $avi++;
    }
    return "caducados {$cad}, avisos {$avi}";
}

/**
 * Job 2 · Desviaciones: coste real vs baseline por obra viva; si el estado es
 * 'desviada' (pct >= umbral de la obra) se avisa al jefe con link a finanzas.
 */
function go_job_desviaciones(PDO $pdo): string
{
    $n = 0;
    // Obras vivas (ni terminadas ni entregadas): mientras hay coste en curso se vigila
    foreach ($pdo->query("SELECT * FROM go_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchAll(PDO::FETCH_ASSOC) as $obra) {
        $d = go_desviacion_obra($pdo, $obra);
        if ($d['estado'] === 'desviada') {
            go_notify(1, 'riesgo', 'Obra desviada: ' . $obra['numero'],
                'Coste real ' . go_money($d['real']) . ' vs baseline ' . go_money($d['baseline'])
                    . ' → +' . number_format($d['pct'], 1, ',', '.') . '% (umbral '
                    . number_format((float)$obra['umbral_desviacion_pct'], 1, ',', '.') . '%).',
                'router.php?view=obras_finanzas');
            $n++;
        }
    }
    return "desviadas {$n}";
}

/**
 * Job 3 · Garantías y avales: caducar garantías vencidas, avisar de las que
 * vencen en ≤60 días (revisión postventa proactiva) y de avales a ≤30 días.
 */
function go_job_garantias_avales(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 3a) garantías activas con fecha_fin pasada → 'vencida'
    $st = $pdo->prepare("UPDATE go_garantias SET estado = 'vencida' WHERE estado = 'activa' AND date(fecha_fin) < date(?)");
    $st->execute([$hoy]);
    $venc = $st->rowCount();

    // 3b) garantías activas que vencen en ≤60 días → aviso proactivo (oportunidad
    //     de revisión con el cliente antes de que expire la cobertura)
    $avi = 0;
    $st  = $pdo->prepare("SELECT g.*, o.numero AS obra_numero FROM go_garantias g
                           LEFT JOIN go_obras o ON o.id = g.obra_id
                          WHERE g.estado = 'activa' AND date(g.fecha_fin) BETWEEN date(?) AND date(?, '+60 days')");
    $st->execute([$hoy, $hoy]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $g) {
        go_notify(1, 'info', 'Garantía próxima a vencer (' . $g['tipo'] . ')',
            'Obra ' . ($g['obra_numero'] ?: '#' . (int)$g['obra_id']) . ' · vence el ' . go_date_es($g['fecha_fin'])
                . '. Oportunidad de revisión postventa con el cliente.',
            'router.php?view=obras_garantias');
        $avi++;
    }

    // 3c) avales/fianzas activos con vencimiento en ≤30 días → renovar o liberar
    $ava = 0;
    $st  = $pdo->prepare("SELECT * FROM go_avales
                           WHERE estado = 'activo' AND fecha_vencimiento IS NOT NULL
                             AND date(fecha_vencimiento) BETWEEN date(?) AND date(?, '+30 days')");
    $st->execute([$hoy, $hoy]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
        go_notify(1, 'alerta', 'Aval próximo a vencer: ' . $a['concepto'],
            (!empty($a['entidad']) ? $a['entidad'] . ' · ' : '') . go_money($a['importe'])
                . ' · vence el ' . go_date_es($a['fecha_vencimiento']),
            'router.php?view=obras_tesoreria');
        $ava++;
    }
    return "garantias vencidas {$venc}, avisos garantia {$avi}, avisos aval {$ava}";
}

/**
 * Job 4 · PRL: formaciones con caducidad pasada → 'caducada'; las que caducan
 * en ≤30 días generan aviso con el trabajador afectado.
 */
function go_job_prl(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 4a) caducidad pasada → estado 'caducada' (coherencia del registro PRL)
    $st = $pdo->prepare("UPDATE go_prl SET estado = 'caducada'
                          WHERE estado != 'caducada' AND fecha_caducidad IS NOT NULL AND date(fecha_caducidad) < date(?)");
    $st->execute([$hoy]);
    $cad = $st->rowCount();

    // 4b) caducan en ≤30 días → aviso para renovar la formación a tiempo
    $avi = 0;
    $st  = $pdo->prepare("SELECT p.*, t.nombre AS trabajador FROM go_prl p
                           LEFT JOIN go_trabajadores t ON t.id = p.trabajador_id
                          WHERE p.estado != 'caducada' AND p.fecha_caducidad IS NOT NULL
                            AND date(p.fecha_caducidad) BETWEEN date(?) AND date(?, '+30 days')");
    $st->execute([$hoy, $hoy]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        go_notify(1, 'alerta', 'Formación PRL caduca pronto: ' . $p['formacion'],
            ($p['trabajador'] ?: 'Trabajador #' . (int)$p['trabajador_id']) . ' · caduca el ' . go_date_es($p['fecha_caducidad']),
            'router.php?view=obras_prl');
        $avi++;
    }
    return "caducadas {$cad}, avisos {$avi}";
}

/**
 * Job 5 · Pipeline: oportunidades abiertas paradas más de 21 días en la misma
 * etapa = cuello de botella → un aviso por oportunidad al agente (o al jefe).
 */
function go_job_oportunidades(PDO $pdo): string
{
    $n  = 0;
    $st = $pdo->prepare("SELECT * FROM go_oportunidades
                          WHERE estado = 'abierta' AND etapa_desde IS NOT NULL AND date(etapa_desde) < date(?, '-21 days')");
    $st->execute([date('Y-m-d')]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $dias = (int)floor((time() - strtotime((string)$o['etapa_desde'])) / 86400);
        go_notify((int)$o['agente_id'] ?: 1, 'alerta', 'Cuello de botella en pipeline: ' . $o['nombre'],
            'Lleva ' . $dias . ' días en la etapa "' . $o['etapa'] . '" · ' . go_money($o['importe_estimado']),
            'router.php?view=obras_pipeline');
        $n++;
    }
    return "avisos {$n}";
}

/**
 * Job 6 · Financiero: facturas emitidas sin cobrar con vencimiento pasado →
 * 'vencida' + aviso; movimientos de tesorería previstos con fecha pasada → 'vencido'.
 */
function go_job_facturas_tesoreria(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 6a) emitidas en estado 'emitida' con vencimiento pasado → 'vencida'
    $n   = 0;
    $st  = $pdo->prepare("SELECT * FROM go_facturas
                           WHERE direccion = 'emitida' AND estado = 'emitida'
                             AND vencimiento IS NOT NULL AND date(vencimiento) < date(?)");
    $st->execute([$hoy]);
    $upd = $pdo->prepare("UPDATE go_facturas SET estado = 'vencida' WHERE id = ?");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $upd->execute([(int)$f['id']]);
        go_audit('financiero', 'go_facturas', (int)$f['id'], 'estado', 'estado', 'emitida', 'vencida');
        go_notify(1, 'alerta', 'Factura vencida sin cobrar: ' . $f['numero'],
            go_money($f['total']) . ' · venció el ' . go_date_es($f['vencimiento']),
            'router.php?view=obras_facturas');
        $n++;
    }

    // 6b) movimientos previstos con fecha pasada → 'vencido' (cash-flow honesto)
    $st = $pdo->prepare("UPDATE go_tesoreria SET estado = 'vencido' WHERE estado = 'previsto' AND date(fecha_prevista) < date(?)");
    $st->execute([$hoy]);
    return "facturas {$n}, movimientos " . $st->rowCount();
}

/**
 * Job 7 · Motor: recalcular coste/hora real por categoría (fichajes 90 días),
 * regenerar riesgos por reglas y refrescar el progreso de cada obra viva.
 */
function go_job_motor(PDO $pdo): string
{
    $cat = go_recalcular_coste_hora($pdo);
    $rie = go_riesgos_calcular($pdo);
    $obr = 0;
    foreach ($pdo->query("SELECT id FROM go_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchAll(PDO::FETCH_COLUMN) as $oid) {
        go_obra_progreso($pdo, (int)$oid);
        $obr++;
    }
    return "categorias {$cat}, riesgos activos {$rie}, obras {$obr}";
}

/**
 * Job 8 · Clientes dormidos: clientes con historial (obras o presupuestos) cuya
 * ÚLTIMA interacción tiene más de 180 días → sugerencia de reactivación.
 * Máximo 3 avisos por ejecución para no inundar; los más antiguos primero.
 * Los clientes sin ninguna interacción registrada quedan fuera: no hay fecha
 * desde la que medir la inactividad.
 */
function go_job_clientes_inactivos(PDO $pdo): string
{
    $st = $pdo->prepare("SELECT i.client_id, c.name, MAX(i.created_at) AS ultima
                           FROM go_interacciones i
                           JOIN clients c ON c.id = i.client_id
                          WHERE i.client_id IS NOT NULL
                            AND (EXISTS (SELECT 1 FROM go_obras o WHERE o.client_id = i.client_id)
                              OR EXISTS (SELECT 1 FROM go_presupuestos pr WHERE pr.client_id = i.client_id))
                          GROUP BY i.client_id, c.name
                         HAVING date(MAX(i.created_at)) < date(?, '-180 days')
                          ORDER BY ultima ASC
                          LIMIT 3");
    $st->execute([date('Y-m-d')]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
        go_notify(1, 'info', 'Cliente inactivo: ' . $c['name'],
            'Sin interacciones desde el ' . go_date_es(substr((string)$c['ultima'], 0, 10))
                . '. Sugerencia: lanzar una campaña de reactivación.',
            'router.php?view=obras_cliente_detalle&id=' . (int)$c['client_id']);
        $n++;
    }
    return "avisos {$n}";
}
