<?php
/**
 * NEX Obras · gob_clientes360 — Scheduler portable de jobs diarios.
 * En producción corre vía cron del core NEXGESTION; en preview (y como
 * fallback) se ejecuta de forma perezosa una vez al día desde el bootstrap:
 * gob360_run_daily_jobs() usa el setting gob360_last_daily_run como guard
 * (mismo patrón de runner diario que el monolito).
 *
 * Único job del dominio: detección de clientes inactivos (>180 días sin
 * interacción) — deriva del job de clientes dormidos del monolito. Lee gob_interacciones
 * (propia) + clients (core) y, SI están instaladas, gob_obras y
 * gob_presupuestos (ajenas, con gob_table_exists + degradación: si faltan,
 * la inactividad se evalúa solo con las interacciones).
 */

require_once __DIR__ . '/../lib.php';

function gob360_run_daily_jobs(PDO $pdo): void
{
    $hoy = date('Y-m-d');
    // Guard diario: una sola ejecución por día (limita los avisos a 1/día)
    if (gob_setting_get('gob360_last_daily_run') === $hoy) return;

    // Aislado en try/catch: un fallo no debe tumbar el bootstrap
    $log = [];
    try { $log['clientes'] = gob360_job_clientes_inactivos($pdo); } catch (Throwable $e) { $log['clientes'] = 'ERR ' . $e->getMessage(); }

    // Se marca la ejecución AL FINAL: el try/catch garantiza llegar aquí
    gob_setting_set('gob360_last_daily_run', $hoy, 'system');
    gob_setting_set('gob360_last_daily_log', json_encode($log, JSON_UNESCAPED_UNICODE), 'system');
}

/**
 * Job · Clientes dormidos: clientes con historial cuya ÚLTIMA interacción tiene
 * más de 180 días → sugerencia de reactivación. Máximo 3 avisos por ejecución
 * para no inundar; los más antiguos primero. Los clientes sin ninguna
 * interacción registrada quedan fuera: no hay fecha desde la que medir.
 *
 * "Con historial" = con obras o presupuestos SI esos hermanos están
 * instalados; sin ninguno de los dos, cualquier cliente con interacciones
 * cuenta (degradación documentada del módulo).
 */
function gob360_job_clientes_inactivos(PDO $pdo): string
{
    // Filtro de historial solo contra las tablas ajenas presentes
    $existencias = [];
    if (gob_table_exists($pdo, 'gob_obras')) {
        $existencias[] = 'EXISTS (SELECT 1 FROM gob_obras o WHERE o.client_id = i.client_id)';
    }
    if (gob_table_exists($pdo, 'gob_presupuestos')) {
        $existencias[] = 'EXISTS (SELECT 1 FROM gob_presupuestos pr WHERE pr.client_id = i.client_id)';
    }
    $filtroHistorial = $existencias ? ' AND (' . implode(' OR ', $existencias) . ')' : '';

    // Corte calculado en PHP (portabilidad SQLite/MySQL: sin modificadores de fecha en SQL)
    $corte = date('Y-m-d', time() - 180 * 86400);

    $st = $pdo->prepare("SELECT i.client_id, c.name, MAX(i.created_at) AS ultima
                           FROM gob_interacciones i
                           JOIN clients c ON c.id = i.client_id
                          WHERE i.client_id IS NOT NULL{$filtroHistorial}
                          GROUP BY i.client_id, c.name
                         HAVING date(MAX(i.created_at)) < date(?)
                          ORDER BY ultima ASC
                          LIMIT 3");
    $st->execute([$corte]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
        gob_notify(1, 'info', 'Cliente inactivo: ' . $c['name'],
            'Sin interacciones desde el ' . gob_date_es(substr((string)$c['ultima'], 0, 10))
                . '. Sugerencia: lanzar una campaña de reactivación.',
            'router.php?view=gobcl_cliente_detalle&id=' . (int)$c['client_id']);
        $n++;
    }
    return "avisos {$n}";
}
