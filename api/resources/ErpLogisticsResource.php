<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use PDO;
use Throwable;

/** API de lectura operativa. No crea documentos financieros ni modifica stock. */
final class ErpLogisticsResource
{
    public function __construct(private PDO $pdo, private array $apiKey)
    {
    }

    public function show(string $resource): never
    {
        Auth::requireScope($this->apiKey, 'erp:read');
        $resource = strtolower(trim($resource));
        try {
            $data = match ($resource) {
                'dashboard' => $this->dashboard(),
                'stock' => $this->stock(),
                'sales-orders' => $this->salesOrders(),
                'purchase-orders' => $this->purchaseOrders(),
                'shipments' => $this->shipments(),
                default => null,
            };
            if ($data === null) {
                Response::notFound('Recurso ERP no disponible');
            }
            Response::ok(['resource' => $resource, 'items' => $data], 'ERP operativo');
        } catch (Throwable) {
            Response::error('No se pudo consultar el recurso ERP.', 500);
        }
    }

    private function dashboard(): array
    {
        return [
            'stock_by_unit' => $this->stockByUnit(),
            'sales_open' => $this->scalar('erp_sales_orders', "SELECT COUNT(*) FROM erp_sales_orders WHERE status IN ('draft', 'confirmed', 'prepared')"),
            'sales_delivered_30d' => $this->scalar('erp_sales_orders', "SELECT COUNT(*) FROM erp_sales_orders WHERE status IN ('shipped', 'delivered') AND date(created_at) >= date('now', '-30 days')"),
            'purchases_open' => $this->scalar('erp_purchase_orders', "SELECT COUNT(*) FROM erp_purchase_orders WHERE status IN ('draft', 'sent', 'partial')"),
            'shipments_open' => $this->scalar('erp_shipments', "SELECT COUNT(*) FROM erp_shipments WHERE status IN ('prepared', 'dispatched')"),
        ];
    }

    private function stockByUnit(): array
    {
        if (!$this->tableExists('erp_stock_balances') || !$this->tableExists('erp_units_of_measure')) {
            return [];
        }
        return $this->rows(
            'SELECT u.code AS unit_code, u.name AS unit_name, u.symbol AS unit_symbol, '
            . 'u.quantity_precision, COALESCE(SUM(s.quantity), 0) AS quantity '
            . 'FROM erp_stock_balances s '
            . 'INNER JOIN erp_products p ON p.id = s.product_id '
            . 'INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id '
            . 'WHERE p.is_stock_managed = 1 '
            . 'GROUP BY u.code, u.name, u.symbol, u.quantity_precision '
            . 'ORDER BY u.code ASC'
        );
    }

    private function stock(): array
    {
        if (!$this->tableExists('erp_stock_balances')) return [];
        return $this->rows('SELECT s.warehouse_id, w.code AS warehouse_code, w.name AS warehouse_name, s.product_id, p.sku, p.name AS product_name, s.quantity, u.code AS unit_code, u.name AS unit_name, u.symbol AS unit_symbol, u.quantity_precision FROM erp_stock_balances s INNER JOIN erp_warehouses w ON w.id = s.warehouse_id INNER JOIN erp_products p ON p.id = s.product_id LEFT JOIN erp_units_of_measure u ON u.id = p.base_unit_id WHERE p.is_stock_managed = 1 ORDER BY w.name, p.name LIMIT 500');
    }

    private function salesOrders(): array
    {
        if (!$this->tableExists('erp_sales_orders')) return [];
        return $this->rows('SELECT id, order_number, client_id, warehouse_id, status, currency_code, subtotal, total_tax, total_amount, created_at, updated_at FROM erp_sales_orders ORDER BY created_at DESC, id DESC LIMIT 200');
    }

    private function purchaseOrders(): array
    {
        if (!$this->tableExists('erp_purchase_orders')) return [];
        return $this->rows('SELECT o.id, o.order_number, o.supplier_id, s.name AS supplier_name, o.warehouse_id, o.status, o.currency_code, o.subtotal, o.total_tax, o.total_amount, o.expected_at, o.ordered_at, o.received_at, o.created_at FROM erp_purchase_orders o INNER JOIN erp_suppliers s ON s.id = o.supplier_id ORDER BY o.created_at DESC, o.id DESC LIMIT 200');
    }

    private function shipments(): array
    {
        if (!$this->tableExists('erp_shipments')) return [];
        return $this->rows('SELECT id, shipment_number, order_id, warehouse_id, status, carrier, tracking_code, shipped_at, delivered_at, created_at FROM erp_shipments ORDER BY created_at DESC, id DESC LIMIT 200');
    }

    private function scalar(string $table, string $sql): int|float
    {
        if (!$this->tableExists($table)) return 0;
        // SQLite and MySQL differ in date arithmetic; only the sales counter
        // needs a portable fallback for tenant deployments using MySQL.
        if ($table === 'erp_sales_orders' && str_contains($sql, "date('now'")) {
            $sql = "SELECT COUNT(*) FROM erp_sales_orders WHERE status IN ('shipped', 'delivered') AND date(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
            if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $sql = "SELECT COUNT(*) FROM erp_sales_orders WHERE status IN ('shipped', 'delivered') AND date(created_at) >= date('now', '-30 days')";
            }
        }
        return (float) ($this->pdo->query($sql)?->fetchColumn() ?: 0);
    }

    private function rows(string $sql): array
    {
        return $this->pdo->query($sql)?->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function tableExists(string $table): bool
    {
        try {
            if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $stmt = $this->pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
                $stmt->execute([$table]);
                return $stmt->fetchColumn() !== false;
            }
            $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
            $stmt->execute([$table]);
            return $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }
}
