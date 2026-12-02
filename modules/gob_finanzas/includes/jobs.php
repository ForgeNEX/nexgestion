<?php
/**
 * NEX Obras · gob_finanzas — jobs diarios: vencimientos de facturas/tesorería,
 * avales y ciclos de contratos de mantenimiento con auto_generar=1.
 *
 * AVISO IMPORTANTE (honestidad operativa): a fecha de hoy NINGÚN punto del core
 * invoca gobf_run_daily_jobs(); no hay cron ni scheduler para módulos externos
 * de la suite. Este fichero queda como punto de enganche listo para cuando lo
 * haya. Mientras tanto, la generación de ciclos de contratos se dispara SIEMPRE
 * bajo demanda desde la UI (botón «Generar todas las pendientes» →
 * actions/gobf_contrato_generar_pendientes.php, que consume exactamente la misma
 * cola gobf_contratos_auto_pendientes()).
 */

require_once __DIR__ . '/../lib.php';

function gobf_run_daily_jobs(PDO $pdo): void {
    try {
        $hoy = date('Y-m-d');
        if (gob_setting_get('gobf_last_daily_run') === $hoy) return;
        gob_setting_set('gobf_last_daily_run', $hoy, 'jobs');
        $log = [];
        try { $log['facturas'] = gobf_job_facturas_tesoreria($pdo); } catch (Throwable $e) { $log['facturas'] = 'ERR ' . $e->getMessage(); }
        try { $log['avales'] = gobf_job_avales($pdo); } catch (Throwable $e) { $log['avales'] = 'ERR ' . $e->getMessage(); }
        try { $log['contratos'] = gobf_job_contratos_auto($pdo); } catch (Throwable $e) { $log['contratos'] = 'ERR ' . $e->getMessage(); }
        error_log('[gob_finanzas jobs] ' . json_encode($log, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('[gob_finanzas jobs] ' . $e->getMessage()); }
}

function gobf_job_facturas_tesoreria(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 6a) emitidas en estado 'emitida' con vencimiento pasado → 'vencida'
    $n   = 0;
    $st  = $pdo->prepare("SELECT * FROM gob_facturas
                           WHERE direccion = 'emitida' AND estado = 'emitida'
                             AND vencimiento IS NOT NULL AND date(vencimiento) < date(?)");
    $st->execute([$hoy]);
    $upd = $pdo->prepare("UPDATE gob_facturas SET estado = 'vencida' WHERE id = ?");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $upd->execute([(int)$f['id']]);
        gob_audit('financiero', 'gob_facturas', (int)$f['id'], 'estado', 'estado', 'emitida', 'vencida');
        gob_notify(1, 'alerta', 'Factura vencida sin cobrar: ' . $f['numero'],
            gob_money($f['total']) . ' · venció el ' . gob_date_es($f['vencimiento']),
            'router.php?view=gobf_facturas');
        $n++;
    }

    // 6b) movimientos previstos con fecha pasada → 'vencido' (cash-flow honesto)
    $st = $pdo->prepare("UPDATE gob_tesoreria SET estado = 'vencido' WHERE estado = 'previsto' AND date(fecha_prevista) < date(?)");
    $st->execute([$hoy]);
    return "facturas {$n}, movimientos " . $st->rowCount();
}

/**
 * Emite el ciclo vencido de los contratos de mantenimiento con auto_generar=1.
 * Misma cola y mismo emisor que el botón «Generar todas las pendientes» de la
 * UI, para que no haya dos verdades. Solo se ejecuta si el core llega a llamar
 * a gobf_run_daily_jobs() (hoy no lo hace).
 */
function gobf_job_contratos_auto(PDO $pdo): string {
    gobf_ensure_schema($pdo);
    $pend = gobf_contratos_auto_pendientes($pdo);
    if (!$pend) return 'ciclos 0';
    $ok = 0; $ko = 0;
    foreach ($pend as $c) {
        $r = gobf_contrato_emitir_ciclo($pdo, (int)$c['id']);
        if ($r['ok']) {
            $ok++;
            gob_notify(1, 'info', 'Factura de mantenimiento emitida: ' . $r['numero'],
                $c['concepto'] . ' · ' . gob_money($r['total']), 'router.php?view=gobf_facturas');
        } else { $ko++; }
    }
    return "ciclos {$ok}, fallidos {$ko}";
}

/** Avisa de avales que vencen pronto (parte de Finanzas del antiguo job garantias_avales). */
function gobf_job_avales(PDO $pdo): string {
    $n = 0;
    $sql = "SELECT id, tipo, importe, fecha_vencimiento AS vencimiento FROM gob_avales WHERE estado = 'activo' AND fecha_vencimiento IS NOT NULL AND fecha_vencimiento <= " . gob_sql_date_add_days($pdo, 30);
    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $a) {
        gob_notify(1, 'warning', 'Aval próximo a vencer', 'Aval ' . $a['tipo'] . ' de ' . gob_money($a['importe']) . ' vence el ' . gob_date_es($a['vencimiento']), 'router.php?view=gobf_tesoreria');
        $n++;
    }
    return 'avisos ' . $n;
}
