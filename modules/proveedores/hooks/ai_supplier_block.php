<?php
return static function (int $clientId, mixed $collector): void {
    if (!is_object($collector) || !method_exists($collector, 'addBlock') || $clientId <= 0) {
        return;
    }
    $pdo = null;
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    } else {
        // El core puede vivir dos o tres niveles por encima según despliegue
        foreach ([dirname(__DIR__, 2) . '/db.php', dirname(__DIR__, 3) . '/db.php'] as $dbPath) {
            if (is_file($dbPath)) {
                require_once $dbPath;
                if (isset($pdo) && $pdo instanceof PDO) {
                    $GLOBALS['pdo'] = $pdo;
                }
                break;
            }
        }
    }
    if (!($pdo instanceof PDO)) return;

    // Top 5 proveedores activos por gasto real (pedidos no cancelados ni en borrador)
    $provs = [];
    try {
        $st = $pdo->query("SELECT pr.nombre, pr.forma_pago, pr.calificacion, COALESCE(SUM(pe.total),0) AS gasto, COUNT(pe.id) AS num_pedidos FROM prov_proveedores pr JOIN prov_pedidos pe ON pe.proveedor_id = pr.id AND pe.estado NOT IN ('cancelado','borrador') WHERE pr.estado = 'activo' GROUP BY pr.id, pr.nombre, pr.forma_pago, pr.calificacion ORDER BY gasto DESC LIMIT 5");
        $provs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return;
    }

    if (empty($provs)) return;

    $items = [];
    foreach ($provs as $p) {
        $items[] = [
            'type'        => 'supplier.active',
            'title'       => (string)($p['nombre'] ?? ''),
            'summary'     => 'Gasto acumulado: ' . number_format((float)($p['gasto'] ?? 0), 2, ',', '.') . ' EUR en ' . (int)($p['num_pedidos'] ?? 0) . ' pedido(s). Forma de pago: ' . ($p['forma_pago'] ?? 'N/A') . '. Calificación: ' . ($p['calificacion'] ?? 0) . '/5.',
            'priority'    => 'low',
            'tokens_hint' => 15,
        ];
    }

    $collector->addBlock([
        'module' => 'proveedores',
        'entity' => 'customer',
        'items'  => $items,
    ]);
};
