<?php
// modules/gestor_rrss/includes/jobs.php — Trabajos periódicos del módulo.
// Idempotentes por día (clave jobs_last_run en gr_ajustes). El preview los
// ejecuta al arrancar db.php; en producción los dispararía el runtime del core.

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/socialapi.php';

function gr_run_daily_jobs(PDO $pdo): void
{
    $hoy = date('Y-m-d');
    if (gr_setting_get($pdo, 'jobs_last_run') === $hoy) { return; }
    gr_setting_set($pdo, 'jobs_last_run', $hoy);

    gr_job_publicar_programados($pdo);
    gr_job_expirar($pdo);

    $marcas = [];
    try { $marcas = $pdo->query('SELECT id FROM gr_marcas')->fetchAll(PDO::FETCH_COLUMN); }
    catch (Throwable $e) { return; }
    foreach ($marcas as $mid) {
        $mid = (int) $mid;
        try { gr_api_sync_metrics($pdo, $mid); } catch (Throwable $e) { error_log('[gr jobs met] ' . $e->getMessage()); }
        try { gr_api_sync_competitors($pdo, $mid); } catch (Throwable $e) { error_log('[gr jobs comp] ' . $e->getMessage()); }
        // El sync del inbox lo lanza el usuario (inbox_sync) o la frecuencia del radar;
        // aquí solo si está configurado en diario.
        if (gr_setting_get($pdo, 'radar_frecuencia_' . $mid, 'semanal') === 'diaria') {
            try { gr_api_sync_inbox($pdo, $mid); } catch (Throwable $e) { /* noop */ }
        }
    }
}

/** Publica los posts programados cuya hora ya pasó. */
function gr_job_publicar_programados(PDO $pdo): void
{
    try {
        $st = $pdo->query("SELECT * FROM gr_posts WHERE estado = 'programado' AND scheduled_at IS NOT NULL
                           AND scheduled_at <= CURRENT_TIMESTAMP");
        $posts = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return; }
    foreach ($posts as $post) {
        gr_publish_post($pdo, $post);
    }
}

/**
 * Publica un post en todos sus destinos pendientes y consolida el estado.
 * Compartido por el job, post_publish_now y post_retry.
 * @return array{estado:string,ok:int,fail:int}
 */
function gr_publish_post(PDO $pdo, array $post): array
{
    $postId = (int) $post['id'];
    $marcaId = (int) $post['marca_id'];
    $pdo->prepare("UPDATE gr_posts SET estado = 'publicando', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$postId]);
    $st = $pdo->prepare("SELECT d.*, c.marca_id, c.plataforma, c.estado AS cuenta_estado, c.api_account_id,
                                c.id AS cuenta_pk
                         FROM gr_post_destinos d JOIN gr_cuentas c ON c.id = d.cuenta_id
                         WHERE d.post_id = ? AND d.estado IN ('pendiente','fallido')");
    $st->execute([$postId]);
    $dest = $st->fetchAll(PDO::FETCH_ASSOC);
    $cuentas = [];
    foreach ($dest as $d) {
        $cuentas[] = ['id' => (int) $d['cuenta_id'], 'marca_id' => (int) $d['marca_id'],
                      'plataforma' => $d['plataforma'], 'estado' => $d['cuenta_estado'],
                      'api_account_id' => $d['api_account_id']];
    }
    $resultados = $cuentas ? gr_api_publish($pdo, $post, $cuentas) : [];
    $okN = 0; $failN = 0;
    foreach ($resultados as $r) {
        if ($r['ok']) {
            $okN++;
            $pdo->prepare("UPDATE gr_post_destinos SET estado = 'publicado', api_result_id = ?, error = NULL,
                           published_at = CURRENT_TIMESTAMP WHERE post_id = ? AND cuenta_id = ?")
                ->execute([$r['api_id'], $postId, $r['cuenta_id']]);
        } else {
            $failN++;
            $pdo->prepare("UPDATE gr_post_destinos SET estado = 'fallido', error = ? WHERE post_id = ? AND cuenta_id = ?")
                ->execute([$r['error'], $postId, $r['cuenta_id']]);
        }
    }
    // consolidar con lo ya publicado antes (reintentos)
    $tot = $pdo->prepare("SELECT
            SUM(CASE WHEN estado = 'publicado' THEN 1 ELSE 0 END) AS pub,
            SUM(CASE WHEN estado = 'fallido' THEN 1 ELSE 0 END) AS fail,
            COUNT(*) AS total
        FROM gr_post_destinos WHERE post_id = ?");
    $tot->execute([$postId]);
    $t = $tot->fetch(PDO::FETCH_ASSOC) ?: ['pub' => 0, 'fail' => 0, 'total' => 0];
    $estado = 'fallido';
    if ((int) $t['pub'] > 0 && (int) $t['fail'] === 0) { $estado = 'publicado'; }
    elseif ((int) $t['pub'] > 0) { $estado = 'parcial'; }
    $pdo->prepare("UPDATE gr_posts SET estado = ?, published_at = CASE WHEN ? = 'publicado' THEN CURRENT_TIMESTAMP ELSE published_at END,
                   updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$estado, $estado, $postId]);

    $tipoEv = ['publicado' => 'post.publicado', 'parcial' => 'post.parcial', 'fallido' => 'post.fallido'][$estado];
    $detalle = 'Publicación ' . $estado . ' (' . (int) $t['pub'] . '/' . (int) $t['total'] . ' cuentas)';
    gr_evento($pdo, $tipoEv, $marcaId, $detalle,
              ['post_id' => $postId, 'texto' => (string) $post['texto'], 'ok' => (int) $t['pub'], 'fail' => (int) $t['fail']],
              null, 'post', $postId);
    if ($estado !== 'publicado') {
        gr_notify($pdo, 'Redes: publicación ' . $estado, $detalle . ' — revisa y reintenta.');
    }
    return ['estado' => $estado, 'ok' => (int) $t['pub'], 'fail' => (int) $t['fail']];
}

/** Expira invitaciones y marca cuentas con token caducado (alerta con cliente y marca). */
function gr_job_expirar(PDO $pdo): void
{
    try {
        $pdo->exec("UPDATE gr_invitaciones SET estado = 'expirada'
                    WHERE estado = 'activa' AND expires_at IS NOT NULL AND expires_at < CURRENT_TIMESTAMP");
        $st = $pdo->query("SELECT c.*, m.nombre AS marca_nombre, cl.name AS cliente_nombre
                           FROM gr_cuentas c
                           JOIN gr_marcas m ON m.id = c.marca_id
                           LEFT JOIN clients cl ON cl.id = m.client_id
                           WHERE c.estado = 'conectada' AND c.expires_at IS NOT NULL AND c.expires_at < CURRENT_TIMESTAMP");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $pdo->prepare("UPDATE gr_cuentas SET estado = 'expirada' WHERE id = ?")->execute([(int) $c['id']]);
            $detalle = 'Token expirado en ' . $c['plataforma'] . ' — ' . ($c['cliente_nombre'] ?? '') . ' / ' . $c['marca_nombre'];
            gr_evento($pdo, 'cuenta.expirada', (int) $c['marca_id'], $detalle,
                      ['plataforma' => $c['plataforma']], (int) $c['id'], 'cuenta', (int) $c['id']);
            gr_notify($pdo, 'Redes: cuenta expirada', $detalle);
        }
    } catch (Throwable $e) { error_log('[gr jobs expirar] ' . $e->getMessage()); }
}
