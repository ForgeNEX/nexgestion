<?php
/**
 * Grupo Huerta · Scheduler portable de jobs diarios.
 * En producción estos jobs corren vía cron del core NEXGESTION; en preview (y
 * como fallback) se ejecutan de forma perezosa una vez al día desde el
 * bootstrap: hue_run_daily_jobs() usa el setting hue_last_daily_run como guard.
 * Jobs: caducidad y recordatorio de presupuestos, alerta de desviaciones,
 * avales, PRL, cobros vencidos, recálculo del motor (coste/hora, riesgos,
 * progreso) y detección de clientes inactivos. Fechas calculadas en PHP
 * (SQL portable SQLite/MySQL).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/engine.php';

function hue_run_daily_jobs(PDO $pdo): void
{
    $hoy = date('Y-m-d');
    // Guard diario: una sola ejecución por día. Esto también limita de forma
    // natural los recordatorios (vencimientos próximos) a un aviso diario.
    if (hue_setting_get('hue_last_daily_run') === $hoy) return;

    // Cada job va aislado en try/catch: un fallo no debe tumbar al resto
    $log = [];
    try { $log['presupuestos'] = hue_job_presupuestos($pdo); }        catch (Throwable $e) { $log['presupuestos'] = 'ERR ' . $e->getMessage(); }
    try { $log['desviaciones'] = hue_job_desviaciones($pdo); }        catch (Throwable $e) { $log['desviaciones'] = 'ERR ' . $e->getMessage(); }
    try { $log['avales']       = hue_job_avales($pdo); }              catch (Throwable $e) { $log['avales'] = 'ERR ' . $e->getMessage(); }
    try { $log['prl']          = hue_job_prl($pdo); }                 catch (Throwable $e) { $log['prl'] = 'ERR ' . $e->getMessage(); }
    try { $log['cobros']       = hue_job_cobros_vencidos($pdo); }     catch (Throwable $e) { $log['cobros'] = 'ERR ' . $e->getMessage(); }
    try { $log['motor']        = hue_job_motor($pdo); }               catch (Throwable $e) { $log['motor'] = 'ERR ' . $e->getMessage(); }
    try { $log['clientes']     = hue_job_clientes_inactivos($pdo); }  catch (Throwable $e) { $log['clientes'] = 'ERR ' . $e->getMessage(); }

    // Se marca la ejecución AL FINAL: los try/catch garantizan llegar aquí
    hue_setting_set('hue_last_daily_run', $hoy, 'system');
    hue_setting_set('hue_last_daily_log', json_encode($log, JSON_UNESCAPED_UNICODE), 'system');
}

/**
 * Job 1 · Presupuestos: los enviados con validez pasada caducan (+ aviso al
 * creador) y los que vencen en ≤7 días generan un recordatorio de seguimiento.
 */
function hue_job_presupuestos(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 1a) enviados con valido_hasta pasada → 'caducado' + aviso al creador
    $cad = 0;
    $st  = $pdo->prepare("SELECT * FROM hue_presupuestos
                           WHERE estado = 'enviado' AND valido_hasta IS NOT NULL AND date(valido_hasta) < date(?)");
    $st->execute([$hoy]);
    $upd = $pdo->prepare("UPDATE hue_presupuestos SET estado = 'caducado', updated_at = " . hue_sql_now($pdo) . " WHERE id = ?");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $upd->execute([(int)$p['id']]);
        hue_audit('presupuestos', 'hue_presupuestos', (int)$p['id'], 'estado', 'estado', 'enviado', 'caducado');
        hue_notify((int)$p['created_by'] ?: 1, 'alerta', 'Presupuesto caducado: ' . $p['numero'],
            'La validez venció el ' . hue_date_es($p['valido_hasta']) . ' sin respuesta del cliente.',
            'router.php?view=hue_presupuesto_detalle&id=' . (int)$p['id']);
        $cad++;
    }

    // 1b) enviados que vencen en ≤7 días → recordatorio de seguimiento
    //     (el guard diario del runner ya evita repetir el aviso el mismo día)
    $avi = 0;
    $st  = $pdo->prepare("SELECT * FROM hue_presupuestos
                           WHERE estado = 'enviado' AND valido_hasta IS NOT NULL
                             AND date(valido_hasta) BETWEEN date(?) AND date(?)");
    $st->execute([$hoy, date('Y-m-d', strtotime('+7 days'))]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $dias = hue_days_until($p['valido_hasta']);
        hue_notify((int)$p['created_by'] ?: 1, 'info', 'Presupuesto próximo a caducar: ' . $p['numero'],
            'Vence el ' . hue_date_es($p['valido_hasta']) . ($dias !== null ? ' (' . $dias . ' día(s))' : '')
                . '. Conviene hacer seguimiento con el cliente.',
            'router.php?view=hue_presupuesto_detalle&id=' . (int)$p['id']);
        $avi++;
    }
    return "caducados {$cad}, avisos {$avi}";
}

/**
 * Job 2 · Desviaciones: coste real vs baseline por obra viva; si el estado es
 * 'desviada' (pct >= umbral de la obra) se avisa al jefe con link a finanzas.
 */
function hue_job_desviaciones(PDO $pdo): string
{
    $n = 0;
    // Obras vivas (ni terminadas ni entregadas): mientras hay coste en curso se vigila
    foreach ($pdo->query("SELECT * FROM hue_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchAll(PDO::FETCH_ASSOC) as $obra) {
        $d = hue_desviacion_obra($pdo, $obra);
        if ($d['estado'] === 'desviada') {
            hue_notify(1, 'riesgo', 'Obra desviada: ' . $obra['numero'],
                'Coste real ' . hue_money($d['real']) . ' vs baseline ' . hue_money($d['baseline'])
                    . ' → +' . number_format($d['pct'], 1, ',', '.') . '% (umbral '
                    . number_format((float)$obra['umbral_desviacion_pct'], 1, ',', '.') . '%).',
                'router.php?view=hue_finanzas');
            $n++;
        }
    }
    return "desviadas {$n}";
}

/**
 * Job 3 · Avales y fianzas activos con vencimiento en ≤30 días → renovar o liberar.
 */
function hue_job_avales(PDO $pdo): string
{
    $ava = 0;
    $st  = $pdo->prepare("SELECT * FROM hue_avales
                           WHERE estado = 'activo' AND fecha_vencimiento IS NOT NULL
                             AND date(fecha_vencimiento) BETWEEN date(?) AND date(?)");
    $st->execute([date('Y-m-d'), date('Y-m-d', strtotime('+30 days'))]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
        hue_notify(1, 'alerta', 'Aval próximo a vencer: ' . $a['concepto'],
            (!empty($a['entidad']) ? $a['entidad'] . ' · ' : '') . hue_money($a['importe'])
                . ' · vence el ' . hue_date_es($a['fecha_vencimiento']),
            'router.php?view=hue_tesoreria');
        $ava++;
    }
    return "avisos aval {$ava}";
}

/**
 * Job 4 · PRL: formaciones con caducidad pasada → 'caducada'; las que caducan
 * en ≤30 días generan aviso con el trabajador afectado.
 */
function hue_job_prl(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 4a) caducidad pasada → estado 'caducada' (coherencia del registro PRL)
    $st = $pdo->prepare("UPDATE hue_prl SET estado = 'caducada'
                          WHERE estado != 'caducada' AND fecha_caducidad IS NOT NULL AND date(fecha_caducidad) < date(?)");
    $st->execute([$hoy]);
    $cad = $st->rowCount();

    // 4b) caducan en ≤30 días → aviso para renovar la formación a tiempo
    $avi = 0;
    $st  = $pdo->prepare("SELECT p.*, t.nombre AS trabajador FROM hue_prl p
                           LEFT JOIN hue_trabajadores t ON t.id = p.trabajador_id
                          WHERE p.estado != 'caducada' AND p.fecha_caducidad IS NOT NULL
                            AND date(p.fecha_caducidad) BETWEEN date(?) AND date(?)");
    $st->execute([$hoy, date('Y-m-d', strtotime('+30 days'))]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        hue_notify(1, 'alerta', 'Formación PRL caduca pronto: ' . $p['formacion'],
            ($p['trabajador'] ?: 'Trabajador #' . (int)$p['trabajador_id']) . ' · caduca el ' . hue_date_es($p['fecha_caducidad']),
            'router.php?view=hue_prl');
        $avi++;
    }
    return "caducadas {$cad}, avisos {$avi}";
}

/**
 * Job 6 · Cobros: los cobros/pagos previstos con fecha pasada pasan a
 * 'vencido' (cash-flow honesto) y cada cobro que vence avisa a gerencia.
 * Las facturas a cliente viven en la facturación del core; aquí solo se
 * sigue el cobro previsto que las acompaña.
 */
function hue_job_cobros_vencidos(PDO $pdo): string
{
    $hoy = date('Y-m-d');
    $st  = $pdo->prepare("SELECT * FROM hue_tesoreria WHERE estado = 'previsto' AND date(fecha_prevista) < date(?)");
    $st->execute([$hoy]);
    $upd = $pdo->prepare("UPDATE hue_tesoreria SET estado = 'vencido' WHERE id = ?");
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $upd->execute([(int)$m['id']]);
        if ($m['tipo'] === 'cobro') {
            hue_notify(1, 'alerta', 'Cobro vencido: ' . $m['concepto'],
                hue_money($m['importe']) . ' · previsto el ' . hue_date_es($m['fecha_prevista']),
                'router.php?view=hue_tesoreria&est=vencido');
        }
        $n++;
    }
    return "movimientos vencidos {$n}";
}

/**
 * Job 7 · Motor: recalcular coste/hora real por categoría (partes validados 90 días),
 * regenerar riesgos por reglas y refrescar el progreso de cada obra viva.
 */
function hue_job_motor(PDO $pdo): string
{
    $cat = hue_recalcular_coste_hora($pdo);
    $rie = hue_riesgos_calcular($pdo);
    $obr = 0;
    foreach ($pdo->query("SELECT id FROM hue_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchAll(PDO::FETCH_COLUMN) as $oid) {
        hue_obra_progreso($pdo, (int)$oid);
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
function hue_job_clientes_inactivos(PDO $pdo): string
{
    $st = $pdo->prepare("SELECT i.client_id, c.name, MAX(i.created_at) AS ultima
                           FROM hue_interacciones i
                           JOIN clients c ON c.id = i.client_id
                          WHERE i.client_id IS NOT NULL
                            AND (EXISTS (SELECT 1 FROM hue_obras o WHERE o.client_id = i.client_id)
                              OR EXISTS (SELECT 1 FROM hue_presupuestos pr WHERE pr.client_id = i.client_id))
                          GROUP BY i.client_id, c.name
                         HAVING date(MAX(i.created_at)) < date(?)
                          ORDER BY ultima ASC
                          LIMIT 3");
    $st->execute([date('Y-m-d', strtotime('-180 days'))]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
        hue_notify(1, 'info', 'Cliente inactivo: ' . $c['name'],
            'Sin interacciones desde el ' . hue_date_es(substr((string)$c['ultima'], 0, 10))
                . '. Sugerencia: lanzar una campaña de reactivación.',
            'router.php?view=hue_cliente_detalle&id=' . (int)$c['client_id']);
        $n++;
    }
    return "avisos {$n}";
}
