<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib.php';

if (!isset($report_catalog) || !($report_catalog instanceof \App\Reports\ReportCatalog)) {
    return;
}

$common = [
    'module' => 'erp_logistica_ventas',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'permission' => 'erp_log_informes.ver',
    'export_permission' => 'erp_log_informes.exportar',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
];

$dateBounds = static function (array $filters): array {
    $from = trim((string) ($filters['from'] ?? date('Y-m-01')));
    $to = trim((string) ($filters['to'] ?? date('Y-m-d')));
    $toExclusive = (new \DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s');
    return [$from . ' 00:00:00', $toExclusive, $from, $to];
};

$report_catalog->register(array_merge($common, [
    'id' => 'erp_logistica.pedidos_estado',
    'group' => 'ventas',
    'group_label' => 'Ventas',
    'group_order' => 10,
    'title' => 'Pedidos por estado',
    'summary' => 'Volumen y valor de pedidos creados en el periodo, agrupados por etapa comercial.',
    'icon' => 'shopping-bag',
    'order' => 10,
    'columns' => [
        ['key' => 'order_number', 'label' => 'Pedido', 'type' => 'text'],
        ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
        ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
        ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
        ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text'],
        ['key' => 'created_at', 'label' => 'Creado', 'type' => 'text'],
    ],
    'provider' => static function (\PDO $pdo, array $filters) use ($dateBounds): \App\Reports\ReportResult {
        erp_sales_ensure_schema($pdo);
        [$fromDate, $toExclusive, $from, $to] = $dateBounds($filters);
        $statement = $pdo->prepare("SELECT o.id, o.order_number, COALESCE(NULLIF(TRIM(o.status), ''), 'draft') AS status_key, o.total_amount, o.currency_code, o.created_at, c.name AS client_name FROM erp_sales_orders o LEFT JOIN clients c ON c.id = o.client_id WHERE o.created_at >= :from_date AND o.created_at < :to_exclusive ORDER BY o.created_at DESC, o.id DESC");
        $statement->execute([':from_date' => $fromDate, ':to_exclusive' => $toExclusive]);
        $labels = erp_sales_status_options();
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $totalOrders = count($rawRows);
        $rows = [];
        $breakdown = [];
        foreach ($rawRows as $rawRow) {
            $key = (string) ($rawRow['status_key'] ?? 'draft');
            $label = $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
            $breakdown[$label] = ($breakdown[$label] ?? 0) + 1;
            $rows[] = [
                'order_number' => (string) ($rawRow['order_number'] ?? ('Pedido #' . (int) ($rawRow['id'] ?? 0))),
                'status_name' => $label,
                'client_name' => trim((string) ($rawRow['client_name'] ?? '')) ?: 'Sin cliente',
                'amount' => (float) ($rawRow['total_amount'] ?? 0),
                'currency' => strtoupper(trim((string) ($rawRow['currency_code'] ?? 'EUR'))) ?: 'EUR',
                'created_at' => (string) ($rawRow['created_at'] ?? ''),
                'detail_url' => 'router.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) ($rawRow['id'] ?? 0),
            ];
        }
        arsort($breakdown);
        return new \App\Reports\ReportResult(
            [
                ['key' => 'order_number', 'label' => 'Pedido', 'type' => 'text'],
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
                ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
                ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Creado', 'type' => 'text'],
            ],
            $rows,
            ['title' => 'Pedidos por estado', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => $totalOrders],
            [['id' => 'erp_orders_status', 'type' => 'donut', 'height' => 320, 'labels' => array_keys($breakdown), 'values' => array_values($breakdown)]]
        );
    },
]));

$report_catalog->register(array_merge($common, [
    'id' => 'erp_logistica.ventas_mensuales',
    'group' => 'ventas',
    'group_label' => 'Ventas',
    'group_order' => 10,
    'title' => 'Ventas mensuales',
    'summary' => 'Evolución mensual de pedidos expedidos o entregados e importe comercial.',
    'icon' => 'chart-no-axes-combined',
    'order' => 20,
    'columns' => [
        ['key' => 'month', 'label' => 'Mes', 'type' => 'text'],
        ['key' => 'orders', 'label' => 'Pedidos', 'type' => 'integer'],
        ['key' => 'amount', 'label' => 'Ventas', 'type' => 'decimal'],
    ],
    'provider' => static function (\PDO $pdo, array $filters): \App\Reports\ReportResult {
        erp_sales_ensure_schema($pdo);
        $from = trim((string) ($filters['from'] ?? date('Y-m-01')));
        $to = trim((string) ($filters['to'] ?? date('Y-m-d')));
        $cursor = new \DateTimeImmutable($from . ' 00:00:00');
        $end = new \DateTimeImmutable($to . ' 00:00:00');
        $statement = $pdo->prepare("SELECT COUNT(*) AS orders, COALESCE(SUM(total_amount), 0) AS amount FROM erp_sales_orders WHERE status IN ('shipped', 'delivered') AND created_at >= :from_date AND created_at < :to_exclusive");
        $rows = [];
        $chartLabels = [];
        $chartValues = [];
        while ($cursor <= $end) {
            $monthStart = $cursor->modify('first day of this month')->setTime(0, 0, 0);
            $monthEnd = $monthStart->modify('+1 month');
            $rangeFrom = max($monthStart->format('Y-m-d H:i:s'), $from . ' 00:00:00');
            $rangeTo = min($monthEnd->format('Y-m-d H:i:s'), (new \DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s'));
            if ($rangeFrom < $rangeTo) {
                $statement->execute([':from_date' => $rangeFrom, ':to_exclusive' => $rangeTo]);
                $summary = $statement->fetch(\PDO::FETCH_ASSOC) ?: ['orders' => 0, 'amount' => 0];
                $label = $monthStart->format('m/Y');
                $orders = (int) ($summary['orders'] ?? 0);
                $amount = (float) ($summary['amount'] ?? 0);
                $rows[] = ['month' => $label, 'orders' => $orders, 'amount' => $amount];
                $chartLabels[] = $label;
                $chartValues[] = round($amount, 2);
            }
            $cursor = $monthStart->modify('+1 month');
        }
        return new \App\Reports\ReportResult(
            [
                ['key' => 'month', 'label' => 'Mes', 'type' => 'text'],
                ['key' => 'orders', 'label' => 'Pedidos', 'type' => 'integer'],
                ['key' => 'amount', 'label' => 'Ventas', 'type' => 'decimal'],
            ],
            $rows,
            ['title' => 'Ventas mensuales', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => array_sum(array_map(static fn (array $row): int => (int) ($row['orders'] ?? 0), $rows))],
            [['id' => 'erp_monthly_sales', 'type' => 'line', 'height' => 320, 'labels' => $chartLabels, 'values' => $chartValues]]
        );
    },
]));

$report_catalog->register(array_merge($common, [
    'id' => 'erp_logistica.devoluciones_estado',
    'group' => 'postventa',
    'group_label' => 'Postventa',
    'group_order' => 20,
    'title' => 'Devoluciones por estado',
    'summary' => 'Seguimiento de devoluciones registradas, importes y estado de resolución.',
    'icon' => 'undo-2',
    'order' => 10,
    'columns' => [
        ['key' => 'return_number', 'label' => 'Devolución', 'type' => 'text'],
        ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
        ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
        ['key' => 'order_number', 'label' => 'Pedido', 'type' => 'text'],
        ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
        ['key' => 'created_at', 'label' => 'Creada', 'type' => 'text'],
    ],
    'provider' => static function (\PDO $pdo, array $filters) use ($dateBounds): \App\Reports\ReportResult {
        erp_sales_ensure_schema($pdo);
        [$fromDate, $toExclusive, $from, $to] = $dateBounds($filters);
        $statement = $pdo->prepare("SELECT r.id, r.return_number, COALESCE(NULLIF(TRIM(r.status), ''), 'requested') AS status_key, r.total_amount, r.created_at, c.name AS client_name, o.order_number FROM erp_sales_returns r INNER JOIN erp_sales_orders o ON o.id = r.order_id LEFT JOIN clients c ON c.id = r.client_id WHERE r.created_at >= :from_date AND r.created_at < :to_exclusive ORDER BY r.created_at DESC, r.id DESC");
        $statement->execute([':from_date' => $fromDate, ':to_exclusive' => $toExclusive]);
        $labels = erp_sales_return_status_options();
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $totalReturns = count($rawRows);
        $rows = [];
        $breakdown = [];
        foreach ($rawRows as $rawRow) {
            $key = (string) ($rawRow['status_key'] ?? 'requested');
            $label = $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
            $breakdown[$label] = ($breakdown[$label] ?? 0) + 1;
            $rows[] = [
                'return_number' => (string) ($rawRow['return_number'] ?? ('Devolución #' . (int) ($rawRow['id'] ?? 0))),
                'status_name' => $label,
                'client_name' => trim((string) ($rawRow['client_name'] ?? '')) ?: 'Sin cliente',
                'order_number' => (string) ($rawRow['order_number'] ?? 'Sin pedido'),
                'amount' => (float) ($rawRow['total_amount'] ?? 0),
                'created_at' => (string) ($rawRow['created_at'] ?? ''),
                'detail_url' => 'router.php?view=erp_log_ventas_devoluciones&open_detail=return&return_id=' . (int) ($rawRow['id'] ?? 0),
            ];
        }
        arsort($breakdown);
        return new \App\Reports\ReportResult(
            [
                ['key' => 'return_number', 'label' => 'Devolución', 'type' => 'text'],
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
                ['key' => 'order_number', 'label' => 'Pedido', 'type' => 'text'],
                ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
                ['key' => 'created_at', 'label' => 'Creada', 'type' => 'text'],
            ],
            $rows,
            ['title' => 'Devoluciones por estado', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => $totalReturns],
            [['id' => 'erp_returns_status', 'type' => 'donut', 'height' => 320, 'labels' => array_keys($breakdown), 'values' => array_values($breakdown)]]
        );
    },
]));

$report_catalog->register(array_merge($common, [
    'id' => 'erp_logistica.fidelizacion_movimientos',
    'group' => 'fidelizacion',
    'group_label' => 'Fidelización',
    'group_order' => 30,
    'title' => 'Movimientos de fidelización',
    'summary' => 'Altas y ajustes de puntos de fidelización con saldo neto por tipo de movimiento.',
    'icon' => 'heart-handshake',
    'order' => 10,
    'columns' => [
        ['key' => 'movement_name', 'label' => 'Movimiento', 'type' => 'text'],
        ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
        ['key' => 'points', 'label' => 'Puntos netos', 'type' => 'integer'],
        ['key' => 'created_at', 'label' => 'Registrado', 'type' => 'text'],
    ],
    'provider' => static function (\PDO $pdo, array $filters) use ($dateBounds): \App\Reports\ReportResult {
        erp_sales_ensure_schema($pdo);
        [$fromDate, $toExclusive, $from, $to] = $dateBounds($filters);
        $statement = $pdo->prepare("SELECT m.id, COALESCE(NULLIF(TRIM(m.movement_type), ''), 'adjustment') AS movement_key, m.points_delta, m.created_at, c.name AS client_name FROM erp_customer_loyalty_movements m INNER JOIN clients c ON c.id = m.client_id WHERE m.created_at >= :from_date AND m.created_at < :to_exclusive ORDER BY m.created_at DESC, m.id DESC");
        $statement->execute([':from_date' => $fromDate, ':to_exclusive' => $toExclusive]);
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $rows = [];
        $breakdown = [];
        foreach ($rawRows as $rawRow) {
            $key = (string) ($rawRow['movement_key'] ?? 'adjustment');
            $label = erp_sales_loyalty_movement_label($key);
            $points = (int) ($rawRow['points_delta'] ?? 0);
            $breakdown[$label] = ($breakdown[$label] ?? 0) + $points;
            $rows[] = [
                'movement_name' => $label . ' #' . (int) ($rawRow['id'] ?? 0),
                'client_name' => trim((string) ($rawRow['client_name'] ?? '')) ?: 'Sin cliente',
                'points' => $points,
                'created_at' => (string) ($rawRow['created_at'] ?? ''),
            ];
        }
        arsort($breakdown, SORT_NUMERIC);
        return new \App\Reports\ReportResult(
            [
                ['key' => 'movement_name', 'label' => 'Movimiento', 'type' => 'text'],
                ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
                ['key' => 'points', 'label' => 'Puntos netos', 'type' => 'integer'],
                ['key' => 'created_at', 'label' => 'Registrado', 'type' => 'text'],
            ],
            $rows,
            ['title' => 'Movimientos de fidelización', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => count($rows)],
            [['id' => 'erp_loyalty_movements', 'type' => 'bar', 'height' => 320, 'labels' => array_keys($breakdown), 'values' => array_values($breakdown)]]
        );
    },
]));
