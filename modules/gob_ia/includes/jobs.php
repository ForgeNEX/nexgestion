<?php
/**
 * NEX Obras · gob_ia — job diario: recálculo de riesgos por reglas.
 */

require_once __DIR__ . '/../lib.php';

function gobi_run_daily_jobs(PDO $pdo): void {
    try {
        $hoy = date('Y-m-d');
        if (gob_setting_get('gobi_last_daily_run') === $hoy) return;
        gob_setting_set('gobi_last_daily_run', $hoy, 'jobs');
        try { $n = gobi_riesgos_calcular($pdo); $log = 'riesgos ' . $n; } catch (Throwable $e) { $log = 'ERR ' . $e->getMessage(); }
        error_log('[gob_ia jobs] ' . $log);
    } catch (Throwable $e) { error_log('[gob_ia jobs] ' . $e->getMessage()); }
}
