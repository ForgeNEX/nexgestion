<?php

if (!function_exists('tr_settings_defaults')) {
    function tr_settings_defaults(): array
    {
        return [
            'module_name' => 'Taller de Reparaciones',
            'module_subtitle' => 'Taller',
            'status_labels' => [
                'recibido' => 'Recibido',
                'diagnostico' => 'Diagnóstico',
                'esperando_aprobacion' => 'Espera Aprobación',
                'esperando_piezas' => 'Espera Piezas',
                'reparando' => 'Reparando',
                'control_calidad' => 'Control Calidad',
                'listo_entrega' => 'Listo Entrega',
                'entregado' => 'Entregado',
            ],
            'operations' => [
                'stale_hours' => [
                    'recibido' => 4,
                    'diagnostico' => 24,
                    'esperando_aprobacion' => 48,
                    'esperando_piezas' => 72,
                    'reparando' => 48,
                    'control_calidad' => 8,
                    'listo_entrega' => 24,
                    'entregado' => 0,
                ],
            ],
            'texts' => [
                'dashboard_title' => 'Panel Taller',
                'kanban_title' => 'Kanban de Estados',
                'active_title' => 'Órdenes Activas',
                'history_title' => 'Historial Cerrado',
                'order_title_prefix' => 'Orden',
                'tracking_title' => 'Portal de Seguimiento',
                'reception_title' => 'Recepción de Vehículos',
                'client_panel_title' => 'Mis Vehículos',
            ],
            'notifications' => [
                'subject_prefix' => '[' . (defined('APP_NAME') ? APP_NAME : 'CRM') . ']',
                'subject_order_created' => '{subject_prefix} Recepción de vehículo registrada',
                'subject_status_changed' => '{subject_prefix} Estado de reparación actualizado',
                'subject_estimate_sent' => '{subject_prefix} Presupuesto disponible para aprobación',
                'subject_part_received' => '{subject_prefix} Pieza recibida para tu reparación',
                'subject_vehicle_ready' => '{subject_prefix} Vehículo listo para entrega',
                'client_order_created' => "Hemos recibido tu vehículo en taller.\n\nOrden: #{orden_id}\nVehículo: {placa}\nCódigo seguimiento: {codigo}\n\nSeguimiento: {tracking_url}\nPortal cliente: {portal_url}",
                'client_status_changed' => "Tu vehículo cambió de estado.\n\nOrden: #{orden_id}\nVehículo: {placa}\nNuevo estado: {estado}\n\nSeguimiento: {tracking_url}\nPortal cliente: {portal_url}",
                'client_estimate_sent' => "Tu presupuesto está listo para revisión.\n\nOrden: #{orden_id}\nVehículo: {placa}\nTotal: {importe}\n\nRevisar y aprobar/rechazar: {estimate_url}\nPortal cliente: {portal_url}",
                'client_part_received' => "Ya hemos recibido una pieza para tu vehículo.\n\nOrden: #{orden_id}\nVehículo: {placa}\nPieza: {pieza}\nEstado: {estado}\n\nSeguimiento: {tracking_url}\nPortal cliente: {portal_url}",
                'client_vehicle_ready' => "Tu vehículo ya está listo para entrega.\n\nOrden: #{orden_id}\nVehículo: {placa}\nEstado: {estado}\n\nSeguimiento: {tracking_url}\nPortal cliente: {portal_url}",
                'staff_order_created' => 'Nueva recepción taller #{orden_id} · {placa}',
                'staff_status_changed' => 'Taller #{orden_id} · {placa} pasó a {estado}',
                'staff_estimate_sent' => 'Presupuesto enviado a cliente · Taller #{orden_id} · {placa}',
                'staff_part_received' => 'Pieza recibida en taller · #{orden_id} · {placa} · {pieza}',
                'staff_vehicle_ready' => 'Vehículo listo para entrega · #{orden_id} · {placa}',
            ],
        ];
    }
}

if (!function_exists('tr_table_columns')) {
    function tr_table_columns(PDO $pdo, string $table): array
    {
        static $cache = [];
        $key = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) . ':' . $table;
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $columns = [];
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
                $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
                foreach ($rows as $row) {
                    $name = strtolower(trim((string) ($row['name'] ?? '')));
                    if ($name !== '') {
                        $columns[$name] = true;
                    }
                }
            } else {
                $stmt = $pdo->prepare("
                    SELECT COLUMN_NAME
                    FROM INFORMATION_SCHEMA.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = :table_name
                ");
                $stmt->execute([':table_name' => $table]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $row) {
                    $name = strtolower(trim((string) ($row['COLUMN_NAME'] ?? '')));
                    if ($name !== '') {
                        $columns[$name] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            $columns = [];
        }
        $cache[$key] = $columns;
        return $columns;
    }
}

if (!function_exists('tr_ensure_column')) {
    function tr_ensure_column(PDO $pdo, string $table, string $column, string $sqliteDefinition, string $mysqlDefinition): void
    {
        $columns = tr_table_columns($pdo, $table);
        if (isset($columns[strtolower($column)])) {
            return;
        }
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $sql = 'ALTER TABLE ' . $table . ' ADD COLUMN ' . ($driver === 'sqlite' ? $sqliteDefinition : $mysqlDefinition);
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            // noop
        }
    }
}

if (!function_exists('tr_workshop_ensure_operational_schema')) {
    function tr_workshop_ensure_operational_schema(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_tr_work_order_findings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                work_order_id INTEGER NOT NULL,
                component_key TEXT NOT NULL,
                severity TEXT NOT NULL DEFAULT 'medium',
                status TEXT NOT NULL DEFAULT 'open',
                title TEXT NOT NULL,
                description TEXT,
                created_by_user_id INTEGER,
                resolved_by_user_id INTEGER,
                resolved_at DATETIME,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mod_tr_findings_order_component ON mod_tr_work_order_findings(work_order_id, component_key)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mod_tr_findings_order_status ON mod_tr_work_order_findings(work_order_id, status)');
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_tr_work_order_findings (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                work_order_id INT UNSIGNED NOT NULL,
                component_key VARCHAR(80) NOT NULL,
                severity VARCHAR(20) NOT NULL DEFAULT 'medium',
                status VARCHAR(30) NOT NULL DEFAULT 'open',
                title VARCHAR(180) NOT NULL,
                description TEXT NULL,
                created_by_user_id INT UNSIGNED NULL,
                resolved_by_user_id INT UNSIGNED NULL,
                resolved_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_mod_tr_findings_order_component (work_order_id, component_key),
                KEY idx_mod_tr_findings_order_status (work_order_id, status),
                CONSTRAINT fk_mod_tr_findings_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        tr_ensure_column($pdo, 'mod_tr_work_orders', 'order_type', "order_type TEXT NOT NULL DEFAULT 'reparacion'", "order_type VARCHAR(40) NOT NULL DEFAULT 'reparacion'");
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'priority', "priority TEXT NOT NULL DEFAULT 'media'", "priority VARCHAR(20) NOT NULL DEFAULT 'media'");
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'assigned_user_id', 'assigned_user_id INTEGER NULL', 'assigned_user_id INT UNSIGNED NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'promised_delivery_at', 'promised_delivery_at DATETIME NULL', 'promised_delivery_at DATETIME NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'intake_fuel_level', 'intake_fuel_level TEXT NULL', 'intake_fuel_level VARCHAR(40) NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'intake_key_count', 'intake_key_count INTEGER NULL', 'intake_key_count INT UNSIGNED NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'intake_warning_lights', 'intake_warning_lights TEXT NULL', 'intake_warning_lights TEXT NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'intake_visible_damage', 'intake_visible_damage TEXT NULL', 'intake_visible_damage TEXT NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'intake_accessories', 'intake_accessories TEXT NULL', 'intake_accessories TEXT NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'intake_checklist_json', 'intake_checklist_json TEXT NULL', 'intake_checklist_json LONGTEXT NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'intake_signature_data', 'intake_signature_data TEXT NULL', 'intake_signature_data LONGTEXT NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'payment_status', "payment_status TEXT NOT NULL DEFAULT 'pending'", "payment_status VARCHAR(40) NOT NULL DEFAULT 'pending'");
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'payment_method', 'payment_method TEXT NULL', 'payment_method VARCHAR(80) NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'payment_due_at', 'payment_due_at DATETIME NULL', 'payment_due_at DATETIME NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'paid_at', 'paid_at DATETIME NULL', 'paid_at DATETIME NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'paid_amount', 'paid_amount DECIMAL(10,2) NULL', 'paid_amount DECIMAL(10,2) NULL');
        tr_ensure_column($pdo, 'mod_tr_work_orders', 'payment_notes', 'payment_notes TEXT NULL', 'payment_notes TEXT NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'supplier_name', 'supplier_name TEXT NULL', 'supplier_name VARCHAR(180) NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'supplier_id', 'supplier_id INTEGER NULL', 'supplier_id INT UNSIGNED NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'erp_product_id', 'erp_product_id INTEGER NULL', 'erp_product_id INT UNSIGNED NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'erp_product_sku', 'erp_product_sku TEXT NULL', 'erp_product_sku VARCHAR(120) NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'erp_supplier_id', 'erp_supplier_id INTEGER NULL', 'erp_supplier_id INT UNSIGNED NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'erp_purchase_order_id', 'erp_purchase_order_id INTEGER NULL', 'erp_purchase_order_id INT UNSIGNED NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'erp_purchase_order_line_id', 'erp_purchase_order_line_id INTEGER NULL', 'erp_purchase_order_line_id INT UNSIGNED NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'supplier_reference', 'supplier_reference TEXT NULL', 'supplier_reference VARCHAR(120) NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'supply_status', "supply_status TEXT NOT NULL DEFAULT 'stock'", "supply_status VARCHAR(40) NOT NULL DEFAULT 'stock'");
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'expected_at', 'expected_at DATETIME NULL', 'expected_at DATETIME NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'ordered_at', 'ordered_at DATETIME NULL', 'ordered_at DATETIME NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'received_at', 'received_at DATETIME NULL', 'received_at DATETIME NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'installed_at', 'installed_at DATETIME NULL', 'installed_at DATETIME NULL');
        tr_ensure_column($pdo, 'mod_tr_parts_used', 'supply_notes', 'supply_notes TEXT NULL', 'supply_notes TEXT NULL');
        tr_ensure_column($pdo, 'mod_tr_estimates', 'crm_budget_id', 'crm_budget_id INTEGER NULL', 'crm_budget_id INT UNSIGNED NULL');
    }
}

if (!function_exists('tr_erp_bridge_catalog_available')) {
    function tr_erp_bridge_catalog_available(): bool
    {
        return is_file(__DIR__ . '/../../erp_logistica_catalogo/lib.php');
    }
}

if (!function_exists('tr_erp_bridge_warehouse_available')) {
    function tr_erp_bridge_warehouse_available(): bool
    {
        return is_file(__DIR__ . '/../../erp_logistica_almacenes/lib.php');
    }
}

if (!function_exists('tr_erp_bridge_purchases_available')) {
    function tr_erp_bridge_purchases_available(): bool
    {
        return is_file(__DIR__ . '/../../erp_logistica_compras/lib.php');
    }
}

if (!function_exists('tr_erp_bridge_require_catalog')) {
    function tr_erp_bridge_require_catalog(): bool
    {
        if (!tr_erp_bridge_catalog_available()) {
            return false;
        }
        require_once __DIR__ . '/../../erp_logistica_catalogo/lib.php';
        return function_exists('erp_catalog_ensure_schema');
    }
}

if (!function_exists('tr_erp_bridge_require_warehouse')) {
    function tr_erp_bridge_require_warehouse(): bool
    {
        if (!tr_erp_bridge_warehouse_available()) {
            return false;
        }
        require_once __DIR__ . '/../../erp_logistica_almacenes/lib.php';
        return function_exists('erp_warehouse_ensure_schema');
    }
}

if (!function_exists('tr_erp_bridge_require_purchases')) {
    function tr_erp_bridge_require_purchases(): bool
    {
        if (!tr_erp_bridge_purchases_available()) {
            return false;
        }
        require_once __DIR__ . '/../../erp_logistica_compras/lib.php';
        return function_exists('erp_purchases_ensure_schema');
    }
}

if (!function_exists('tr_fetch_erp_product_options')) {
    function tr_fetch_erp_product_options(PDO $pdo, int $limit = 400): array
    {
        if (!tr_erp_bridge_require_catalog()) {
            return [];
        }
        try {
            erp_catalog_ensure_schema($pdo);
            $stmt = $pdo->prepare("
                SELECT id, sku, name, price_cost, price_sale
                FROM erp_products
                WHERE is_active = 1
                ORDER BY name ASC
                LIMIT :lim
            ");
            $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('tr_fetch_erp_product_snapshot')) {
    function tr_fetch_erp_product_snapshot(PDO $pdo, int $productId): ?array
    {
        if ($productId <= 0 || !tr_erp_bridge_require_catalog()) {
            return null;
        }
        try {
            erp_catalog_ensure_schema($pdo);
            $stmt = $pdo->prepare("
                SELECT id, sku, name, price_cost, price_sale, tax_rate, is_active
                FROM erp_products
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->execute([$productId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('tr_fetch_erp_stock_totals_index')) {
    function tr_fetch_erp_stock_totals_index(PDO $pdo, array $productIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0));
        if ($ids === [] || !tr_erp_bridge_require_warehouse()) {
            return [];
        }
        try {
            erp_warehouse_ensure_schema($pdo);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("
                SELECT product_id, COALESCE(SUM(quantity), 0) AS total_qty
                FROM erp_stock_balances
                WHERE product_id IN ($placeholders)
                GROUP BY product_id
            ");
            $stmt->execute($ids);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $index = [];
            foreach ($rows as $row) {
                $index[(int) ($row['product_id'] ?? 0)] = (float) ($row['total_qty'] ?? 0);
            }
            return $index;
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('tr_fetch_erp_suppliers_basic')) {
    function tr_fetch_erp_suppliers_basic(PDO $pdo, bool $activeOnly = true, int $limit = 300): array
    {
        if (!tr_erp_bridge_require_purchases()) {
            return [];
        }
        try {
            erp_purchases_ensure_schema($pdo);
            return erp_purchases_fetch_supplier_options($pdo, $activeOnly);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('tr_fetch_erp_warehouse_options')) {
    function tr_fetch_erp_warehouse_options(PDO $pdo): array
    {
        if (!tr_erp_bridge_require_warehouse()) {
            return [];
        }
        try {
            erp_warehouse_ensure_schema($pdo);
            return erp_warehouse_fetch_options($pdo);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('tr_order_type_options')) {
    function tr_order_type_options(): array
    {
        return [
            'reparacion' => 'Reparación',
            'mantenimiento' => 'Mantenimiento',
            'diagnostico' => 'Diagnóstico',
            'garantia' => 'Garantía',
            'siniestro' => 'Siniestro',
            'rapida' => 'Intervención rápida',
        ];
    }
}

if (!function_exists('tr_priority_options')) {
    function tr_priority_options(): array
    {
        return [
            'baja' => 'Baja',
            'media' => 'Media',
            'alta' => 'Alta',
            'urgente' => 'Urgente',
        ];
    }
}

if (!function_exists('tr_priority_label')) {
    function tr_priority_label(string $priority): string
    {
        $options = tr_priority_options();
        return $options[$priority] ?? $options['media'];
    }
}

if (!function_exists('tr_priority_accent')) {
    function tr_priority_accent(string $priority): string
    {
        return match ($priority) {
            'urgente' => 'danger',
            'alta' => 'attention',
            'baja' => 'neutral',
            default => 'info',
        };
    }
}

if (!function_exists('tr_status_stale_threshold_hours')) {
    function tr_status_stale_threshold_hours(array $settings, string $status): int
    {
        $thresholds = is_array($settings['operations']['stale_hours'] ?? null)
            ? $settings['operations']['stale_hours']
            : [];
        return max(0, (int) ($thresholds[$status] ?? 0));
    }
}

if (!function_exists('tr_elapsed_hours')) {
    function tr_elapsed_hours(?string $startedAt, ?DateTimeImmutable $now = null): int
    {
        $value = trim((string) $startedAt);
        if ($value === '') {
            return 0;
        }
        try {
            $started = new DateTimeImmutable($value);
            $reference = $now ?? new DateTimeImmutable('now');
            return max(0, (int) floor(($reference->getTimestamp() - $started->getTimestamp()) / 3600));
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('tr_format_elapsed_hours')) {
    function tr_format_elapsed_hours(int $hours): string
    {
        $hours = max(0, $hours);
        if ($hours < 1) {
            return 'Menos de 1 h';
        }
        if ($hours < 24) {
            return $hours . ' h';
        }
        $days = intdiv($hours, 24);
        $remainingHours = $hours % 24;
        return $remainingHours > 0 ? $days . ' d ' . $remainingHours . ' h' : $days . ' d';
    }
}

if (!function_exists('tr_fuel_level_options')) {
    function tr_fuel_level_options(): array
    {
        return [
            'vacio' => 'Vacío',
            'cuarto' => '1/4',
            'medio' => '1/2',
            'tres_cuartos' => '3/4',
            'lleno' => 'Lleno',
        ];
    }
}

if (!function_exists('tr_intake_checklist_options')) {
    function tr_intake_checklist_options(): array
    {
        return [
            'permiso_circulacion' => 'Permiso de circulación',
            'ficha_tecnica' => 'Ficha técnica',
            'llave_principal' => 'Llave principal entregada',
            'llave_reserva' => 'Llave de reserva entregada',
            'rueda_repuesto' => 'Rueda o kit antipinchazos',
            'triangulos_chaleco' => 'Triángulos / chaleco',
            'radio_codigo' => 'Código de radio / multimedia',
            'sin_objetos_valor' => 'Cliente retira objetos de valor',
        ];
    }
}

if (!function_exists('tr_payment_status_options')) {
    function tr_payment_status_options(): array
    {
        return [
            'pending' => 'Pendiente',
            'partial' => 'Parcial',
            'paid' => 'Cobrado',
            'waived' => 'Sin cobro',
        ];
    }
}

if (!function_exists('tr_payment_method_options')) {
    function tr_payment_method_options(): array
    {
        return [
            'cash' => 'Efectivo',
            'card' => 'Tarjeta',
            'transfer' => 'Transferencia',
            'bizum' => 'Bizum',
            'financed' => 'Financiado',
            'other' => 'Otro',
        ];
    }
}

if (!function_exists('tr_part_supply_status_options')) {
    function tr_part_supply_status_options(): array
    {
        return [
            'stock' => 'En stock',
            'to_order' => 'Pendiente de pedir',
            'ordered' => 'Pedida',
            'received' => 'Recibida',
            'installed' => 'Montada',
            'cancelled' => 'Cancelada',
        ];
    }
}

if (!function_exists('tr_part_supply_status_label')) {
    function tr_part_supply_status_label(string $status): string
    {
        $map = tr_part_supply_status_options();
        $status = trim($status);
        return $map[$status] ?? 'En stock';
    }
}

if (!function_exists('tr_fetch_active_users_basic')) {
    function tr_fetch_active_users_basic(PDO $pdo, int $limit = 300): array
    {
        try {
            $stmt = $pdo->prepare("
                SELECT id, name, email
                FROM users
                WHERE COALESCE(TRIM(name), '') <> ''
                  AND (status IS NULL OR LOWER(TRIM(status)) <> 'inactivo')
                ORDER BY name ASC
                LIMIT :lim
            ");
            $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('tr_workshop_ensure_providers_schema')) {
    function tr_workshop_ensure_providers_schema(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS mod_tr_suppliers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NULL,
                phone TEXT NULL,
                contact_name TEXT NULL,
                notes TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )');
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_tr_suppliers (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(180) NOT NULL,
                email VARCHAR(190) NULL,
                phone VARCHAR(80) NULL,
                contact_name VARCHAR(180) NULL,
                notes TEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_mod_tr_suppliers_active (is_active),
                KEY idx_mod_tr_suppliers_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    }
}

if (!function_exists('tr_fetch_suppliers_basic')) {
    function tr_fetch_suppliers_basic(PDO $pdo, bool $activeOnly = true, int $limit = 300): array
    {
        tr_workshop_ensure_providers_schema($pdo);
        try {
            $sql = "SELECT id, name, email, phone, contact_name, notes, is_active
                    FROM mod_tr_suppliers";
            if ($activeOnly) {
                $sql .= " WHERE is_active = 1";
            }
            $sql .= " ORDER BY name ASC LIMIT :lim";
            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('tr_workshop_ensure_supplier_orders_schema')) {
    function tr_workshop_ensure_supplier_orders_schema(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS mod_tr_supplier_orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                supplier_id INTEGER NULL,
                supplier_name TEXT NOT NULL,
                public_code TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT "draft",
                notes TEXT NULL,
                total_cost REAL NOT NULL DEFAULT 0.00,
                created_by_user_id INTEGER NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                sent_at DATETIME NULL,
                received_at DATETIME NULL,
                UNIQUE (public_code)
            )');
            $pdo->exec('CREATE TABLE IF NOT EXISTS mod_tr_supplier_order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                supplier_order_id INTEGER NOT NULL,
                work_order_id INTEGER NOT NULL,
                part_id INTEGER NOT NULL,
                part_name TEXT NOT NULL,
                quantity REAL NOT NULL DEFAULT 1.00,
                unit_cost REAL NOT NULL DEFAULT 0.00,
                supplier_reference TEXT NULL,
                expected_at DATETIME NULL,
                supply_status TEXT NOT NULL DEFAULT "to_order",
                line_total REAL NOT NULL DEFAULT 0.00,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (supplier_order_id) REFERENCES mod_tr_supplier_orders(id) ON DELETE CASCADE
            )');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mod_tr_supplier_orders_supplier ON mod_tr_supplier_orders(supplier_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mod_tr_supplier_order_items_order ON mod_tr_supplier_order_items(supplier_order_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mod_tr_supplier_order_items_part ON mod_tr_supplier_order_items(part_id)');
            return;
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS mod_tr_supplier_orders (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            supplier_id INT UNSIGNED NULL,
            supplier_name VARCHAR(180) NOT NULL,
            public_code VARCHAR(32) NOT NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'draft',
            notes TEXT NULL,
            total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            created_by_user_id INT UNSIGNED NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            sent_at DATETIME NULL,
            received_at DATETIME NULL,
            UNIQUE KEY uq_mod_tr_supplier_orders_code (public_code),
            KEY idx_mod_tr_supplier_orders_supplier (supplier_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS mod_tr_supplier_order_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            supplier_order_id INT UNSIGNED NOT NULL,
            work_order_id INT UNSIGNED NOT NULL,
            part_id INT UNSIGNED NOT NULL,
            part_name VARCHAR(180) NOT NULL,
            quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
            unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            supplier_reference VARCHAR(120) NULL,
            expected_at DATETIME NULL,
            supply_status VARCHAR(40) NOT NULL DEFAULT 'to_order',
            line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_mod_tr_supplier_order_items_order (supplier_order_id),
            KEY idx_mod_tr_supplier_order_items_part (part_id),
            CONSTRAINT fk_mod_tr_supplier_order_items_order FOREIGN KEY (supplier_order_id) REFERENCES mod_tr_supplier_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}

if (!function_exists('tr_template_render')) {
    function tr_template_render(string $template, array $vars): string
    {
        $out = $template;
        foreach ($vars as $k => $v) {
            $out = str_replace('{' . $k . '}', (string) $v, $out);
        }
        return $out;
    }
}

if (!function_exists('tr_settings_ensure_schema')) {
    function tr_settings_ensure_schema(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS mod_tr_settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                settings_json TEXT NOT NULL,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS mod_tr_settings (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                settings_json LONGTEXT NOT NULL,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
    }
}

if (!function_exists('tr_settings_get')) {
    function tr_settings_get(PDO $pdo): array
    {
        tr_settings_ensure_schema($pdo);
        $defaults = tr_settings_defaults();
        try {
            $stmt = $pdo->query('SELECT settings_json FROM mod_tr_settings ORDER BY id DESC LIMIT 1');
            $raw = (string) ($stmt ? $stmt->fetchColumn() : '');
            if ($raw === '') {
                return $defaults;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $defaults;
            }
            return tr_settings_merge($defaults, $decoded);
        } catch (Throwable $e) {
            return $defaults;
        }
    }
}

if (!function_exists('tr_settings_save')) {
    function tr_settings_save(PDO $pdo, array $settings): bool
    {
        tr_settings_ensure_schema($pdo);
        $safe = tr_settings_merge(tr_settings_defaults(), $settings);
        $json = json_encode($safe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare('INSERT INTO mod_tr_settings (settings_json, updated_at) VALUES (:settings_json, CURRENT_TIMESTAMP)');
            } else {
                $stmt = $pdo->prepare('INSERT INTO mod_tr_settings (settings_json, updated_at) VALUES (:settings_json, CURRENT_TIMESTAMP)');
            }
            return $stmt->execute([':settings_json' => $json]);
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('tr_settings_merge')) {
    function tr_settings_merge(array $defaults, array $incoming): array
    {
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $incoming)) {
                $incoming[$key] = $value;
                continue;
            }
            if (is_array($value) && is_array($incoming[$key])) {
                $incoming[$key] = tr_settings_merge($value, $incoming[$key]);
            }
        }
        return $incoming;
    }
}

if (!function_exists('tr_status_label')) {
    function tr_status_label(array $settings, string $status): string
    {
        $labels = is_array($settings['status_labels'] ?? null) ? $settings['status_labels'] : [];
        $label = trim((string) ($labels[$status] ?? ''));
        if ($label !== '') {
            return $label;
        }
        return strtoupper(str_replace('_', ' ', $status));
    }
}
