<?php
/**
 * NEX Obras · gob_seguimientos — job diario del pipeline comercial.
 * En producción corre vía cron del core; en preview (y como fallback) lo lanza
 * db.php de forma perezosa una vez al día: gobs_run_daily_jobs() usa la clave
 * gobs_last_daily_run de gob_settings como guard (patrón del monolito).
 * Único job del dominio: cuellos de botella (oportunidades >21 días en etapa).
 */

require_once __DIR__ . '/../lib.php';

function gobs_run_daily_jobs(PDO $pdo): void
{
    $hoy = date('Y-m-d');
    // Guard diario: una sola ejecución (y un solo aviso por oportunidad) al día
    if (gob_setting_get('gobs_last_daily_run') === $hoy) return;

    $log = [];
    try { $log['pipeline'] = gobs_job_oportunidades($pdo); } catch (Throwable $e) { $log['pipeline'] = 'ERR ' . $e->getMessage(); }

    // Se marca la ejecución AL FINAL: el try/catch garantiza llegar aquí
    gob_setting_set('gobs_last_daily_run', $hoy, 'system');
    gob_setting_set('gobs_last_daily_log', json_encode($log, JSON_UNESCAPED_UNICODE), 'system');
}

/**
 * Pipeline: oportunidades abiertas paradas más de 21 días en la misma etapa =
 * cuello de botella → un aviso por oportunidad al agente (o al admin).
 */
function gobs_job_oportunidades(PDO $pdo): string
{
    $n  = 0;
    // Fecha portable SQLite/MySQL vía gob_sql_date_add_days (BUILD_SPEC §6)
    $st = $pdo->query("SELECT * FROM gob_oportunidades
                        WHERE estado = 'abierta' AND etapa_desde IS NOT NULL
                          AND date(etapa_desde) < " . gob_sql_date_add_days($pdo, -21));
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $dias = (int)floor((time() - strtotime((string)$o['etapa_desde'])) / 86400);
        gob_notify((int)$o['agente_id'] ?: 1, 'alerta', 'Cuello de botella en pipeline: ' . $o['nombre'],
            'Lleva ' . $dias . ' días en la etapa "' . $o['etapa'] . '" · ' . gob_money($o['importe_estimado']),
            'router.php?view=gobs_pipeline');
        $n++;
    }
    return "avisos {$n}";
}
