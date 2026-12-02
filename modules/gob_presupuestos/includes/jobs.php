<?php
/**
 * NEX Obras · gob_presupuestos — job diario: caducidad y avisos de presupuestos.
 */

require_once __DIR__ . '/../lib.php';

function gobp_run_daily_jobs(PDO $pdo): void {
    try {
        $hoy = date('Y-m-d');
        if (gob_setting_get('gobp_last_daily_run') === $hoy) return;
        gob_setting_set('gobp_last_daily_run', $hoy, 'jobs');
        try { $log = gobp_job_presupuestos($pdo); } catch (Throwable $e) { $log = 'ERR ' . $e->getMessage(); }
        error_log('[gob_presupuestos jobs] ' . $log);
    } catch (Throwable $e) { error_log('[gob_presupuestos jobs] ' . $e->getMessage()); }
}

function gobp_job_presupuestos(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 1a) enviados con valido_hasta pasada → 'caducado' + aviso al creador
    $cad = 0;
    $st  = $pdo->prepare("SELECT * FROM gob_presupuestos
                           WHERE estado = 'enviado' AND valido_hasta IS NOT NULL AND date(valido_hasta) < date(?)");
    $st->execute([$hoy]);
    $upd = $pdo->prepare("UPDATE gob_presupuestos SET estado = 'caducado', updated_at = " . gob_sql_now($pdo) . " WHERE id = ?");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $upd->execute([(int)$p['id']]);
        gob_audit('presupuestos', 'gob_presupuestos', (int)$p['id'], 'estado', 'estado', 'enviado', 'caducado');
        gob_notify((int)$p['created_by'] ?: 1, 'alerta', 'Presupuesto caducado: ' . $p['numero'],
            'La validez venció el ' . gob_date_es($p['valido_hasta']) . ' sin respuesta del cliente.',
            'router.php?view=gobp_presupuesto_detalle&id=' . (int)$p['id']);
        $cad++;
    }

    // 1b) enviados que vencen en ≤7 días → recordatorio de seguimiento
    //     (el guard diario del runner ya evita repetir el aviso el mismo día)
    $avi = 0;
    $st  = $pdo->prepare("SELECT * FROM gob_presupuestos
                           WHERE estado = 'enviado' AND valido_hasta IS NOT NULL
                             AND date(valido_hasta) BETWEEN date(?) AND date(?, '+7 days')");
    $st->execute([$hoy, $hoy]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $dias = gob_days_until($p['valido_hasta']);
        gob_notify((int)$p['created_by'] ?: 1, 'info', 'Presupuesto próximo a caducar: ' . $p['numero'],
            'Vence el ' . gob_date_es($p['valido_hasta']) . ($dias !== null ? ' (' . $dias . ' día(s))' : '')
                . '. Conviene hacer seguimiento con el cliente.',
            'router.php?view=gobp_presupuesto_detalle&id=' . (int)$p['id']);
        $avi++;
    }
    return "caducados {$cad}, avisos {$avi}";
}
