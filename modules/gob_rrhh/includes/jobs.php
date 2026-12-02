<?php
/**
 * NEX Obras · gob_rrhh — jobs diarios del dominio RRHH.
 * En producción corren vía cron del core NEXGESTION; en preview (y como
 * fallback) se ejecutan de forma perezosa una vez al día desde el bootstrap:
 * gobh_run_daily_jobs() usa el setting gobh_last_daily_run como sentinela.
 * Jobs (troceo del scheduler del monolito): PRL (caducidades + avisos ≤30 días,
 * de go_job_prl) y recálculo del coste/hora real por categoría (la parte RRHH
 * de go_job_motor; riesgos y progreso de obra pertenecen a gob_ia / gob_obras).
 */

require_once __DIR__ . '/../lib.php';

function gobh_run_daily_jobs(PDO $pdo): void
{
    $hoy = date('Y-m-d');
    // Guard diario: una sola ejecución por día (también limita los avisos de
    // caducidad PRL a uno diario). Lectura DIRECTA de gob_settings, sin la
    // caché de gob_setting_get: en un mismo proceso puede convivir el monolito
    // y una caché envenenada re-lanzaría los jobs en cada petición.
    try {
        $st = $pdo->prepare("SELECT valor FROM gob_settings WHERE clave = 'gobh_last_daily_run'");
        $st->execute();
        if ((string)$st->fetchColumn() === $hoy) return;
    } catch (Throwable $e) {
        return; // sin gob_settings (base no instalada): nada que hacer hoy
    }

    // Cada job va aislado en try/catch: un fallo no debe tumbar al resto
    $log = [];
    try { $log['prl'] = gobh_job_prl($pdo); }                catch (Throwable $e) { $log['prl'] = 'ERR ' . $e->getMessage(); }
    try { $log['coste_hora'] = gobh_job_coste_hora($pdo); }  catch (Throwable $e) { $log['coste_hora'] = 'ERR ' . $e->getMessage(); }
    try { $log['desviacion'] = gobh_job_desviacion_coste($pdo); } catch (Throwable $e) { $log['desviacion'] = 'ERR ' . $e->getMessage(); }

    // Se marca la ejecución AL FINAL: los try/catch garantizan llegar aquí
    gob_setting_set('gobh_last_daily_run', $hoy, 'system');
    gob_setting_set('gobh_last_daily_log', json_encode($log, JSON_UNESCAPED_UNICODE), 'system');
}

/**
 * Job 1 · PRL/EPI: formaciones con caducidad pasada → 'caducada'; y aviso a los
 * RESPONSABLES (jefes de obra + admin) de todo lo caducado o que caduque dentro
 * de gob_dias_alerta días, formación PRL y EPIs incluidos.
 *
 * El aviso delega en gobh_alertar_caducidades() (lib.php), la MISMA función que
 * dispara la vista al entrar: comparten las sentinelas de gob_settings, así que
 * si este job llega a ejecutarse el usuario no recibe el aviso dos veces.
 */
function gobh_job_prl(PDO $pdo): string
{
    $hoy = date('Y-m-d');

    // 1a) caducidad pasada → estado 'caducada' (coherencia del registro PRL)
    $st = $pdo->prepare("UPDATE gob_prl SET estado = 'caducada'
                          WHERE estado != 'caducada' AND fecha_caducidad IS NOT NULL AND date(fecha_caducidad) < date(?)");
    $st->execute([$hoy]);
    $cad = $st->rowCount();

    // 1b) aviso único a los responsables (PRL + EPIs), con la ventana
    // configurable gob_dias_alerta y sin duplicar el aviso de la vista.
    $a = gobh_alertar_caducidades($pdo, 1);
    return "caducadas {$cad}, pendientes {$a['total']} (vencidos {$a['vencidos']}), notificado " . ($a['notificado'] ? 'si' : 'no');
}

/**
 * Job 3 · Desviación del coste/hora real frente al presupuestado
 * (gobh_alertar_desviacion_coste; degrada sola si gob_presupuestos no está).
 */
function gobh_job_desviacion_coste(PDO $pdo): string
{
    $d = gobh_desviacion_coste_hora($pdo);
    if (!$d['disponible']) return 'sin gob_presupuestos';
    $notificado = gobh_alertar_desviacion_coste($pdo, $d);
    return 'desviadas ' . $d['desviadas'] . ', notificado ' . ($notificado ? 'si' : 'no');
}

/**
 * Job 2 · Motor RRHH: recalcular el coste/hora real por categoría a partir de
 * los fichajes de los últimos 90 días (escribe gob_categorias de base).
 */
function gobh_job_coste_hora(PDO $pdo): string
{
    $cat = gobh_recalcular_coste_hora($pdo);
    return "categorias {$cat}";
}
