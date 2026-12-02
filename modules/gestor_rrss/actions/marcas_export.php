<?php
// gestor_rrss/actions/marcas_export.php — Export CSV/XLS de las marcas visibles
// (GET, emite y corta: gr_export_emit hace exit — NO devuelve array).

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_panel', 'permission' => 'rrss_panel.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $formato = in_array($_GET['formato'] ?? 'csv', ['xlsx', 'xls', 'excel'], true) ? 'xlsx' : 'csv';
    $brands = gr_user_brands($pdo);

    // Cuentas por marca en una sola consulta (aislamiento: solo marcas visibles)
    $ids = array_map(static fn($b) => (int) $b['id'], $brands);
    $in = $ids ? implode(',', $ids) : '0';
    $cuentas = [];
    $st = $pdo->query("SELECT marca_id, plataforma, estado, followers FROM gr_cuentas WHERE marca_id IN ($in)");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $cuentas[(int) $c['marca_id']][] = $c;
    }

    $rows = [];
    foreach ($brands as $b) {
        $cs = $cuentas[(int) $b['id']] ?? [];
        $conectadas = [];
        $followers = 0;
        $expiradas = 0;
        foreach ($cs as $c) {
            $followers += (int) $c['followers'];
            if ($c['estado'] === 'conectada') {
                $pl = gr_platform((string) $c['plataforma']);
                $conectadas[] = $pl['nombre'] ?? $c['plataforma'];
            } elseif ($c['estado'] === 'expirada') {
                $expiradas++;
            }
        }
        $rows[] = [
            'cliente'          => (string) ($b['cliente_nombre'] ?? ''),
            'marca'            => (string) $b['nombre'],
            'sector'           => (string) ($b['sector'] ?? ''),
            'estado'           => (string) $b['estado'],
            'tono'             => (string) ($b['tono'] ?? ''),
            'zona'             => (string) ($b['zona'] ?? ''),
            'web'              => (string) ($b['web'] ?? ''),
            'plataformas'      => implode(', ', $conectadas),
            'cuentas_expiradas'=> $expiradas,
            'followers_total'  => $followers,
            'alta'             => (string) ($b['created_at'] ?? ''),
        ];
    }

    gr_export_emit('marcas_rrss_' . date('Ymd'), $rows, [
        'cliente' => 'Cliente', 'marca' => 'Marca', 'sector' => 'Sector', 'estado' => 'Estado',
        'tono' => 'Tono', 'zona' => 'Zona', 'web' => 'Web', 'plataformas' => 'Plataformas conectadas',
        'cuentas_expiradas' => 'Cuentas expiradas', 'followers_total' => 'Followers totales', 'alta' => 'Fecha de alta',
    ], $formato);
    return; // inalcanzable: gr_export_emit hace exit
} catch (Throwable $e) {
    error_log('[gestor_rrss marcas_export] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar el export.'];
}
