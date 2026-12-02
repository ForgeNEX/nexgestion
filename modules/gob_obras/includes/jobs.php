<?php
/**
 * NEX Obras · gob_obras — jobs diarios: desviación financiera por obra +
 * recálculo de progreso (parte de Obras del antiguo go_job_motor).
 */

require_once __DIR__ . '/../lib.php';

function gobo_run_daily_jobs(PDO $pdo): void {
    try {
        $hoy = date('Y-m-d');
        if (gob_setting_get('gobo_last_daily_run') === $hoy) return;
        gob_setting_set('gobo_last_daily_run', $hoy, 'jobs');
        $log = [];
        try { $log['desviaciones'] = gobo_job_desviaciones($pdo); } catch (Throwable $e) { $log['desviaciones'] = 'ERR ' . $e->getMessage(); }
        try { $log['progreso'] = gobo_job_progreso($pdo); } catch (Throwable $e) { $log['progreso'] = 'ERR ' . $e->getMessage(); }
        error_log('[gob_obras jobs] ' . json_encode($log, JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('[gob_obras jobs] ' . $e->getMessage()); }
}

/**
 * Job 2 · Desviaciones: coste real vs baseline por obra viva; si el estado es
 * 'desviada' (pct >= umbral de la obra) se avisa al jefe con link a finanzas.
 */
function gobo_job_desviaciones(PDO $pdo): string
{
    $n = 0;
    // Obras vivas (ni terminadas ni entregadas): mientras hay coste en curso se vigila
    foreach ($pdo->query("SELECT * FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchAll(PDO::FETCH_ASSOC) as $obra) {
        $d = gobo_desviacion_obra($pdo, $obra);
        if ($d['estado'] === 'desviada') {
            gob_notify(1, 'riesgo', 'Obra desviada: ' . $obra['numero'],
                'Coste real ' . gob_money($d['real']) . ' vs baseline ' . gob_money($d['baseline'])
                    . ' → +' . number_format($d['pct'], 1, ',', '.') . '% (umbral '
                    . number_format((float)$obra['umbral_desviacion_pct'], 1, ',', '.') . '%).',
                'router.php?view=obras_finanzas');
            $n++;
        }
    }
    return "desviadas {$n}";
}

/** Recalcula el % de progreso de cada obra en curso (parte Obras del job motor). */
function gobo_job_progreso(PDO $pdo): string {
    $n = 0;
    foreach ($pdo->query("SELECT id FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchAll(PDO::FETCH_COLUMN) as $oid) {
        gobo_obra_progreso($pdo, (int)$oid);
        $n++;
    }
    return 'obras ' . $n;
}
