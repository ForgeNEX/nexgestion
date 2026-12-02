<?php
// gestor_rrss/actions/panel_data.php — KPIs de la vista agencia (GET JSON).
// Solo agrega sobre las marcas VISIBLES para el usuario (aislamiento).

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_panel', 'permission' => 'rrss_panel.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $brands = gr_user_brands($pdo);
    $ids = array_map(static fn($b) => (int) $b['id'], $brands);
    $in = $ids ? implode(',', $ids) : '0'; // enteros ya casteados → seguro en SQL

    $kpis = [
        'clientes'            => count(array_unique(array_map(static fn($b) => (int) $b['client_id'], $brands))),
        'marcas'              => count($brands),
        'cuentas_conectadas'  => 0,
        'cuentas_expiradas'   => 0,
        'posts_30d'           => 0,
        'inbox_pendientes'    => 0,
    ];

    $st = $pdo->query("SELECT estado, COUNT(*) AS n FROM gr_cuentas WHERE marca_id IN ($in) GROUP BY estado");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($r['estado'] === 'conectada') { $kpis['cuentas_conectadas'] = (int) $r['n']; }
        if ($r['estado'] === 'expirada')  { $kpis['cuentas_expiradas']  = (int) $r['n']; }
    }

    $desde = date('Y-m-d H:i:s', strtotime('-30 days')); // fecha relativa en PHP (portabilidad)
    $st = $pdo->prepare("SELECT COUNT(*) FROM gr_posts
                         WHERE marca_id IN ($in) AND estado IN ('publicado','parcial') AND published_at >= ?");
    $st->execute([$desde]);
    $kpis['posts_30d'] = (int) $st->fetchColumn();

    $st = $pdo->query("SELECT COUNT(*) FROM gr_interacciones WHERE marca_id IN ($in) AND estado = 'nueva'");
    $kpis['inbox_pendientes'] = (int) $st->fetchColumn();

    return ['ok' => true, 'kpis' => $kpis, 'generado' => date('Y-m-d H:i:s')];
} catch (Throwable $e) {
    error_log('[gestor_rrss panel_data] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron calcular los KPIs.'];
}
