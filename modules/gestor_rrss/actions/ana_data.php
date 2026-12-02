<?php
// action ana_data — KPIs y series de analítica en JSON (refrescos del front).
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_analitica', 'permission' => 'rrss_analitica.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/analytics.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $per = gr_ana_periodo($_GET);
    $modo = (string) ($_GET['modo'] ?? 'marca');
    $gran = (string) ($_GET['gran'] ?? 'dia');
    if (!in_array($gran, ['dia', 'semana', 'mes'], true)) { $gran = 'dia'; }

    if ($modo === 'agencia') {
        $ag = gr_ana_agencia($pdo, $per['desde'], $per['hasta']);
        return ['ok' => true, 'modo' => 'agencia', 'periodo' => $per,
                'kpis' => $ag['totales'] + ['clientes' => count($ag['clientes']), 'alertas' => count($ag['alertas'])],
                'clientes' => array_map(static fn($c) => [
                    'id' => $c['id'], 'nombre' => $c['nombre'], 'marcas' => count($c['marcas']),
                    'cuentas_ok' => $c['cuentas_ok'], 'cuentas_exp' => $c['cuentas_exp'],
                    'publicados' => $c['publicados'], 'fallidos' => $c['fallidos'],
                    'pendientes' => $c['pendientes'], 'followers' => $c['followers'],
                    'engagement' => $c['engagement'],
                ], $ag['clientes']),
                'plataformas' => $ag['plataformas'],
                'engagement' => gr_ana_agrupar($ag['engagement_dia'], $gran),
                'alertas' => $ag['alertas']];
    }

    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $plat = (string) ($_GET['plataforma'] ?? '');
    $ana = gr_ana_marca($pdo, (int) $marca['id'], $per['desde'], $per['hasta'], $plat ?: null);

    return ['ok' => true, 'modo' => 'marca', 'periodo' => $per,
            'marca' => ['id' => (int) $marca['id'], 'nombre' => (string) $marca['nombre'],
                        'cliente' => (string) ($marca['cliente_nombre'] ?? '')],
            'kpis' => $ana['kpis'],
            'series' => [
                'followers' => gr_ana_agrupar($ana['series']['followers'], $gran, true),
                'alcance' => gr_ana_agrupar($ana['series']['alcance'], $gran),
                'impresiones' => gr_ana_agrupar($ana['series']['impresiones'], $gran),
                'engagement' => gr_ana_agrupar($ana['series']['engagement'], $gran),
            ],
            'mix' => $ana['mix'],
            'top_posts' => array_map(static fn($p) => [
                'id' => (int) $p['id'], 'texto' => mb_substr((string) $p['texto'], 0, 90),
                'estado' => $p['estado'], 'tipo' => $p['tipo'],
                'fecha' => $p['published_at'] ?: $p['scheduled_at'],
                'engagement' => $p['engagement_est'],
            ], gr_ana_top_posts($pdo, (int) $marca['id'], $ana))];
} catch (Throwable $e) {
    error_log('[gestor_rrss ana_data] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron calcular las métricas.'];
}
