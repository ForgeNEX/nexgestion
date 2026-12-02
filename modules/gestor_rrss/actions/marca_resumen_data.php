<?php
// gestor_rrss/actions/marca_resumen_data.php — KPIs del hub de la marca activa
// (GET JSON). TODO filtrado por la marca activa (aislamiento).

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_marca', 'permission' => 'rrss_marca.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) {
        return ['ok' => false, 'error' => 'No hay marca activa seleccionada.'];
    }
    $mid = (int) $marca['id'];
    $desde = date('Y-m-d', strtotime('-30 days')); // fecha relativa en PHP (portabilidad)
    $ahora = date('Y-m-d H:i:s');

    $st = $pdo->prepare('SELECT estado, COUNT(*) AS n FROM gr_cuentas WHERE marca_id = ? GROUP BY estado');
    $st->execute([$mid]);
    $cuentas = ['conectada' => 0, 'expirada' => 0, 'desconectada' => 0];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $cuentas[(string) $r['estado']] = (int) $r['n'];
    }

    $st = $pdo->prepare('SELECT COALESCE(SUM(followers),0) FROM gr_cuentas WHERE marca_id = ?');
    $st->execute([$mid]);
    $followers = (int) $st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM gr_posts WHERE marca_id = ? AND estado = 'programado' AND scheduled_at >= ?");
    $st->execute([$mid, $ahora]);
    $programados = (int) $st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM gr_interacciones WHERE marca_id = ? AND estado = 'nueva'");
    $st->execute([$mid]);
    $pendientes = (int) $st->fetchColumn();

    $st = $pdo->prepare('SELECT COALESCE(SUM(m.engagement),0) AS eng, COALESCE(SUM(m.alcance),0) AS alc
                         FROM gr_metricas m JOIN gr_cuentas c ON c.id = m.cuenta_id
                         WHERE c.marca_id = ? AND m.fecha >= ?');
    $st->execute([$mid, $desde]);
    $met = $st->fetch(PDO::FETCH_ASSOC) ?: ['eng' => 0, 'alc' => 0];

    $st = $pdo->prepare("SELECT COUNT(*) FROM gr_posts WHERE marca_id = ? AND estado IN ('publicado','parcial') AND published_at >= ?");
    $st->execute([$mid, $desde . ' 00:00:00']);
    $posts30 = (int) $st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM gr_oportunidades WHERE marca_id = ? AND estado = 'nueva'");
    $st->execute([$mid]);
    $opps = (int) $st->fetchColumn();

    return [
        'ok'    => true,
        'marca' => ['id' => $mid, 'nombre' => (string) $marca['nombre'], 'cliente' => (string) ($marca['cliente_nombre'] ?? '')],
        'kpis'  => [
            'cuentas'          => $cuentas,
            'followers_total'  => $followers,
            'posts_programados'=> $programados,
            'posts_30d'        => $posts30,
            'inbox_pendientes' => $pendientes,
            'engagement_30d'   => (int) $met['eng'],
            'alcance_30d'      => (int) $met['alc'],
            'oportunidades'    => $opps,
        ],
    ];
} catch (Throwable $e) {
    error_log('[gestor_rrss marca_resumen_data] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo calcular el resumen de la marca.'];
}
