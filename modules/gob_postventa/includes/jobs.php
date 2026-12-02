<?php
/**
 * NEX Obras · gob_postventa — job diario: garantías LOE próximas a vencer.
 */

require_once __DIR__ . '/../lib.php';

function gobv_run_daily_jobs(PDO $pdo): void {
    try {
        $hoy = date('Y-m-d');
        if (gob_setting_get('gobv_last_daily_run') === $hoy) return;
        gob_setting_set('gobv_last_daily_run', $hoy, 'jobs');
        try { $log = gobv_job_garantias($pdo); } catch (Throwable $e) { $log = 'ERR ' . $e->getMessage(); }
        error_log('[gob_postventa jobs] ' . $log);
    } catch (Throwable $e) { error_log('[gob_postventa jobs] ' . $e->getMessage()); }
}

/** Avisa de garantías que vencen en <90 días (parte de garantías del job del monolito). */
function gobv_job_garantias(PDO $pdo): string {
    $n = 0;
    $sql = "SELECT id, tipo, fecha_fin FROM gob_garantias WHERE estado = 'activa' AND fecha_fin IS NOT NULL AND fecha_fin <= " . gob_sql_date_add_days($pdo, 90);
    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $g) {
        gob_notify(1, 'warning', 'Garantía próxima a vencer', 'Garantía ' . $g['tipo'] . ' vence el ' . gob_date_es($g['fecha_fin']), 'router.php?view=gobv_garantias');
        $n++;
    }
    return 'avisos ' . $n;
}
