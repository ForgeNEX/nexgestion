<?php

declare(strict_types=1);

require_once __DIR__ . '/settings.php';

if (!function_exists('tr_commercial_budget_resolve_group_id')) {
    function tr_commercial_budget_resolve_group_id(PDO $pdo, int $orderId, int $groupId = 0): int
    {
        if ($groupId > 0) {
            return $groupId;
        }

        try {
            $stmt = $pdo->prepare('
                SELECT c.group_id
                FROM mod_tr_work_orders o
                INNER JOIN clients c ON c.id = o.client_id
                WHERE o.id = ?
                LIMIT 1
            ');
            $stmt->execute([$orderId]);
            return max(0, (int) ($stmt->fetchColumn() ?: 0));
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('tr_commercial_budget_order_source')) {
    /**
     * Builds the public commercial lines from the workshop operational lines.
     * Private workshop lines remain out of the CRM customer document.
     *
     * @return array{order: array<string, mixed>|null, items: array<int, array<string, mixed>>, source_items: int, part_total: float, labor_total: float}
     */
    function tr_commercial_budget_order_source(PDO $pdo, int $orderId, float $taxPercent = 21.0): array
    {
        if ($orderId <= 0) {
            return ['order' => null, 'items' => [], 'source_items' => 0, 'part_total' => 0.0, 'labor_total' => 0.0];
        }

        $orderStmt = $pdo->prepare('
            SELECT
                o.id,
                o.client_id,
                o.public_code,
                c.name AS client_name,
                v.plate,
                v.brand,
                v.model
            FROM mod_tr_work_orders o
            INNER JOIN clients c ON c.id = o.client_id
            LEFT JOIN mod_tr_vehicles v ON v.id = o.vehicle_id
            WHERE o.id = ?
            LIMIT 1
        ');
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($order)) {
            return ['order' => null, 'items' => [], 'source_items' => 0, 'part_total' => 0.0, 'labor_total' => 0.0];
        }

        $safeTaxPercent = max(0.0, $taxPercent);
        $items = [];
        $sourceItems = 0;
        $partTotal = 0.0;
        $laborTotal = 0.0;

        $partsStmt = $pdo->prepare('
            SELECT part_name, quantity, unit_price, is_public
            FROM mod_tr_parts_used
            WHERE work_order_id = ?
            ORDER BY id ASC
        ');
        $partsStmt->execute([$orderId]);
        foreach ($partsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $part) {
            if ((int) ($part['is_public'] ?? 1) !== 1) {
                continue;
            }
            $concept = trim((string) ($part['part_name'] ?? ''));
            $quantity = (float) ($part['quantity'] ?? 0);
            if ($concept === '' || $quantity <= 0) {
                continue;
            }
            $unitPrice = max(0.0, (float) ($part['unit_price'] ?? 0));
            $sourceItems++;
            $partTotal += $quantity * $unitPrice;
            $items[] = [
                'concept' => 'Pieza · ' . $concept,
                'qty' => $quantity,
                'unit_price' => $unitPrice,
                'tax_percent' => $safeTaxPercent,
                'line_discount_pct' => 0,
            ];
        }

        $laborStmt = $pdo->prepare('
            SELECT concept, minutes, hourly_rate, is_public
            FROM mod_tr_labor_entries
            WHERE work_order_id = ?
            ORDER BY id ASC
        ');
        $laborStmt->execute([$orderId]);
        foreach ($laborStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $labor) {
            if ((int) ($labor['is_public'] ?? 1) !== 1) {
                continue;
            }
            $concept = trim((string) ($labor['concept'] ?? ''));
            $minutes = (int) ($labor['minutes'] ?? 0);
            if ($concept === '' || $minutes <= 0) {
                continue;
            }
            $unitPrice = max(0.0, (float) ($labor['hourly_rate'] ?? 0));
            $sourceItems++;
            $laborTotal += ($minutes / 60) * $unitPrice;
            $items[] = [
                'concept' => 'Mano de obra · ' . $concept,
                'qty' => round($minutes / 60, 4),
                'unit_price' => $unitPrice,
                'tax_percent' => $safeTaxPercent,
                'line_discount_pct' => 0,
            ];
        }

        return [
            'order' => $order,
            'items' => $items,
            'source_items' => $sourceItems,
            'part_total' => round($partTotal, 2),
            'labor_total' => round($laborTotal, 2),
        ];
    }
}

if (!function_exists('tr_commercial_budget_link')) {
    /** @return array<string, mixed>|null */
    function tr_commercial_budget_link(PDO $pdo, int $orderId): ?array
    {
        if ($orderId <= 0) {
            return null;
        }

        tr_workshop_ensure_operational_schema($pdo);
        try {
            $stmt = $pdo->prepare('
                SELECT id, work_order_id, crm_budget_id, status, notes,
                       total_parts, total_labor, total_tax, total_amount
                FROM mod_tr_estimates
                WHERE work_order_id = ?
                LIMIT 1
            ');
            $stmt->execute([$orderId]);
            $link = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            return is_array($link) ? $link : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('tr_commercial_budget_fetch')) {
    /** @return array<string, mixed>|null */
    function tr_commercial_budget_fetch(PDO $pdo, int $orderId, int $groupId = 0): ?array
    {
        $link = tr_commercial_budget_link($pdo, $orderId);
        $budgetId = (int) ($link['crm_budget_id'] ?? 0);
        if ($budgetId <= 0) {
            return null;
        }

        $resolvedGroupId = tr_commercial_budget_resolve_group_id($pdo, $orderId, $groupId);
        if ($resolvedGroupId <= 0) {
            return null;
        }

        try {
            require_once dirname(__DIR__, 3) . '/src/Application/Service/CommercialDocumentService.php';
            $service = new \App\Application\Service\CommercialDocumentService($pdo);
            $result = $service->show('budget', $budgetId, $resolvedGroupId);
            return ($result['ok'] ?? false) && is_array($result['data'] ?? null)
                ? $result['data']
                : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('tr_commercial_budget_legacy_tax_percent')) {
    function tr_commercial_budget_legacy_tax_percent(?array $estimate): float
    {
        if (!is_array($estimate)) {
            return 21.0;
        }
        $base = (float) ($estimate['total_parts'] ?? 0) + (float) ($estimate['total_labor'] ?? 0);
        if ($base <= 0) {
            return 21.0;
        }
        return max(0.0, round(((float) ($estimate['total_tax'] ?? 0) / $base) * 100, 2));
    }
}

if (!function_exists('tr_commercial_budget_upsert_legacy_estimate')) {
    /** @param array<string, mixed> $budget */
    function tr_commercial_budget_upsert_legacy_estimate(
        PDO $pdo,
        int $orderId,
        array $budget,
        ?float $partsTotal = null,
        ?float $laborTotal = null
    ): void
    {
        tr_workshop_ensure_operational_schema($pdo);
        $link = tr_commercial_budget_link($pdo, $orderId) ?: [];
        $status = trim((string) ($link['status'] ?? 'draft')) ?: 'draft';
        $notes = $link['notes'] ?? null;
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $sql = 'INSERT INTO mod_tr_estimates (work_order_id, crm_budget_id, status, notes, total_parts, total_labor, total_tax, total_amount, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                ON CONFLICT(work_order_id) DO UPDATE SET
                    crm_budget_id = excluded.crm_budget_id,
                    total_parts = excluded.total_parts,
                    total_labor = excluded.total_labor,
                    total_tax = excluded.total_tax,
                    total_amount = excluded.total_amount,
                    updated_at = CURRENT_TIMESTAMP';
        if ($driver === 'mysql') {
            $sql = 'INSERT INTO mod_tr_estimates (work_order_id, crm_budget_id, status, notes, total_parts, total_labor, total_tax, total_amount, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        crm_budget_id = VALUES(crm_budget_id),
                        total_parts = VALUES(total_parts),
                        total_labor = VALUES(total_labor),
                        total_tax = VALUES(total_tax),
                        total_amount = VALUES(total_amount),
                        updated_at = CURRENT_TIMESTAMP';
        }

        $pdo->prepare($sql)->execute([
            $orderId,
            max(0, (int) ($budget['id'] ?? 0)),
            $status,
            $notes !== null && trim((string) $notes) !== '' ? (string) $notes : null,
            round($partsTotal ?? (float) ($budget['subtotal'] ?? 0), 2),
            round($laborTotal ?? 0.0, 2),
            (float) ($budget['tax_total'] ?? 0),
            (float) ($budget['total'] ?? 0),
        ]);
    }
}

if (!function_exists('tr_commercial_budget_sync')) {
    /** @return array<string, mixed> */
    function tr_commercial_budget_sync(PDO $pdo, int $orderId, int $actorUserId = 0, int $groupId = 0, ?float $taxPercent = null): array
    {
        if ($orderId <= 0) {
            return ['ok' => false, 'error' => 'Orden inválida para sincronizar el presupuesto CRM.'];
        }

        try {
            tr_workshop_ensure_operational_schema($pdo);
            $legacyEstimate = tr_commercial_budget_link($pdo, $orderId);
            $effectiveTaxPercent = $taxPercent !== null
                ? max(0.0, $taxPercent)
                : tr_commercial_budget_legacy_tax_percent($legacyEstimate);
            $source = tr_commercial_budget_order_source($pdo, $orderId, $effectiveTaxPercent);
            $order = $source['order'];
            if (!is_array($order)) {
                return ['ok' => false, 'error' => 'No se encontró la orden para sincronizar el presupuesto CRM.'];
            }

            $existingBudgetId = (int) ($legacyEstimate['crm_budget_id'] ?? 0);
            $resolvedGroupId = tr_commercial_budget_resolve_group_id($pdo, $orderId, $groupId);
            if ((int) ($order['client_id'] ?? 0) <= 0 || $resolvedGroupId <= 0) {
                return ['ok' => true, 'skipped' => true, 'message' => 'La orden todavía no tiene un cliente o grupo válido para el CRM.'];
            }

            require_once dirname(__DIR__, 3) . '/src/Application/Service/CommercialDocumentService.php';
            $service = new \App\Application\Service\CommercialDocumentService($pdo);
            $budget = null;
            $created = false;
            if ($existingBudgetId > 0) {
                $current = $service->show('budget', $existingBudgetId, $resolvedGroupId);
                if (!($current['ok'] ?? false) || !is_array($current['data'] ?? null)) {
                    return ['ok' => false, 'error' => 'El presupuesto CRM vinculado ya no está disponible.'];
                }
                $currentData = $current['data'];
                if ((string) ($currentData['status'] ?? 'draft') !== 'draft') {
                    return [
                        'ok' => true,
                        'locked' => true,
                        'budget_id' => $existingBudgetId,
                        'message' => 'El presupuesto CRM ya no está en borrador y no se ha sobrescrito.',
                    ];
                }
                $updated = $service->update('budget', $existingBudgetId, [
                    'client_id' => (int) $order['client_id'],
                    'prospect_id' => 0,
                    'title' => 'Taller · Orden #' . $orderId . ' · ' . trim((string) ($order['plate'] ?? '')),
                    'description' => 'Borrador vinculado a la orden de taller #' . $orderId . '. Las líneas se sincronizan desde piezas y mano de obra públicas.',
                    'status' => 'draft',
                    'currency' => 'EUR',
                    'items' => $source['items'] !== []
                        ? $source['items']
                        : [['concept' => 'Pendiente de definir', 'qty' => 1, 'unit_price' => 0, 'tax_percent' => $effectiveTaxPercent, 'line_discount_pct' => 0]],
                ], $actorUserId, $resolvedGroupId);
                if (!($updated['ok'] ?? false) || !is_array($updated['data'] ?? null)) {
                    return ['ok' => false, 'error' => (string) ($updated['error'] ?? 'No se pudo actualizar el presupuesto CRM.')];
                }
                $budget = $updated['data'];
            } else {
                if ((int) ($source['source_items'] ?? 0) <= 0) {
                    return ['ok' => true, 'skipped' => true, 'message' => 'El presupuesto CRM se creará al añadir una línea pública.'];
                }
                $createdResult = $service->create('budget', [
                    'title' => 'Taller · Orden #' . $orderId . ' · ' . trim((string) ($order['plate'] ?? '')),
                    'description' => 'Borrador vinculado a la orden de taller #' . $orderId . '. Las líneas se sincronizan desde piezas y mano de obra públicas.',
                    'status' => 'draft',
                    'currency' => 'EUR',
                    'client_id' => (int) $order['client_id'],
                    'items' => $source['items'],
                ], $actorUserId);
                if (!($createdResult['ok'] ?? false) || !is_array($createdResult['data'] ?? null)) {
                    return ['ok' => false, 'error' => (string) ($createdResult['error'] ?? 'No se pudo crear el presupuesto CRM.')];
                }
                $budget = $createdResult['data'];
                $created = true;
            }

            tr_commercial_budget_upsert_legacy_estimate(
                $pdo,
                $orderId,
                $budget,
                (float) ($source['part_total'] ?? 0),
                (float) ($source['labor_total'] ?? 0)
            );
            return [
                'ok' => true,
                'created' => $created,
                'updated' => !$created,
                'budget_id' => (int) ($budget['id'] ?? 0),
                'budget' => $budget,
                'message' => $created ? 'Presupuesto CRM creado en borrador.' : 'Presupuesto CRM actualizado.',
            ];
        } catch (Throwable $e) {
            error_log('tr_commercial_budget_sync: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo sincronizar el presupuesto CRM.'];
        }
    }
}

if (!function_exists('tr_commercial_budget_sync_status')) {
    /** @return array<string, mixed> */
    function tr_commercial_budget_sync_status(PDO $pdo, int $orderId, string $status, int $actorUserId = 0, int $groupId = 0): array
    {
        $statusMap = [
            'draft' => 'draft',
            'sent' => 'sent',
            'approved' => 'accepted',
            'accepted' => 'accepted',
            'rejected' => 'rejected',
            'cancelled' => 'cancelled',
        ];
        $coreStatus = $statusMap[strtolower(trim($status))] ?? 'draft';
        $link = tr_commercial_budget_link($pdo, $orderId);
        $budgetId = (int) ($link['crm_budget_id'] ?? 0);
        if ($budgetId <= 0) {
            return ['ok' => true, 'skipped' => true];
        }

        $resolvedGroupId = tr_commercial_budget_resolve_group_id($pdo, $orderId, $groupId);
        if ($resolvedGroupId <= 0) {
            return ['ok' => false, 'error' => 'No se pudo resolver el grupo del presupuesto CRM.'];
        }

        try {
            require_once dirname(__DIR__, 3) . '/src/Application/Service/CommercialDocumentService.php';
            $service = new \App\Application\Service\CommercialDocumentService($pdo);
            $result = $service->update('budget', $budgetId, ['status' => $coreStatus], $actorUserId, $resolvedGroupId);
            return ($result['ok'] ?? false)
                ? ['ok' => true, 'budget_id' => $budgetId, 'status' => $coreStatus]
                : ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo actualizar el estado del presupuesto CRM.')];
        } catch (Throwable $e) {
            error_log('tr_commercial_budget_sync_status: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo actualizar el estado del presupuesto CRM.'];
        }
    }
}

if (!function_exists('tr_commercial_budget_feedback')) {
    function tr_commercial_budget_feedback(array $sync): string
    {
        if (($sync['ok'] ?? false) !== true) {
            return ' El presupuesto CRM no se actualizó; la línea del taller sí quedó guardada.';
        }
        $budgetId = (int) ($sync['budget_id'] ?? 0);
        if ($budgetId <= 0 || !empty($sync['skipped'])) {
            return '';
        }
        if (!empty($sync['locked'])) {
            return ' El presupuesto CRM #' . $budgetId . ' está bloqueado porque ya no está en borrador.';
        }
        return ' Presupuesto CRM #' . $budgetId . (!empty($sync['created']) ? ' creado en borrador.' : ' actualizado.');
    }
}
