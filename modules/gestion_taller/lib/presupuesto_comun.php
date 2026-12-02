<?php
/**
 * Presupuesto de la orden: un único cálculo para la ficha del taller
 * (save_estimate, presupuesto CRM, portal del cliente) y para la sección
 * «Orden de trabajo y flujo operativo».
 *
 * Criterio común: piezas y mano de obra públicas (las canceladas no se cobran),
 * más los servicios externos y descuentos que se añaden desde el flujo. Si el
 * taller no usa el flujo, no hay líneas extra y el resultado es el de siempre.
 */

if (!function_exists('gt_presupuesto_lineas_extra')) {
    /** Servicios externos y descuentos de la orden (vacío si el flujo no está instalado). */
    function gt_presupuesto_lineas_extra(PDO $pdo, int $orderId): array
    {
        try {
            $stmt = $pdo->prepare('SELECT id, tipo, concepto, proveedor, importe FROM mod_gt_ot_presupuesto_lineas WHERE work_order_id = ? ORDER BY tipo ASC, id ASC');
            $stmt->execute([$orderId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gt_presupuesto_tiene_dto')) {
    /** ¿Existen ya las columnas descuento_pct de piezas y mano de obra? */
    function gt_presupuesto_tiene_dto(PDO $pdo): bool
    {
        static $cache = null;
        if ($cache === true) {
            return true;
        }
        try {
            $pdo->query('SELECT descuento_pct FROM mod_gt_parts_used WHERE 1 = 0');
            $pdo->query('SELECT descuento_pct FROM mod_gt_labor_entries WHERE 1 = 0');
            return $cache = true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('gt_presupuesto_totales')) {
    /**
     * @return array{mano_obra:float,piezas:float,externos:float,descuentos:float,bruto:float,descuento_pct:float,base:float,iva_pct:float,iva:float,total:float}
     */
    function gt_presupuesto_totales(PDO $pdo, int $orderId, float $ivaPct): array
    {
        $pz = 0.0;
        $mo = 0.0;
        try {
            // Descuento por línea (1.7.0): la columna puede no existir aún en instalaciones antiguas.
            $dto = gt_presupuesto_tiene_dto($pdo);
            $p = $pdo->prepare('SELECT quantity, unit_price, is_public, supply_status' . ($dto ? ', descuento_pct' : '') . ' FROM mod_gt_parts_used WHERE work_order_id = ?');
            $p->execute([$orderId]);
            foreach ($p->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                if ((int) ($r['is_public'] ?? 1) !== 1 || (string) ($r['supply_status'] ?? '') === 'cancelled' || (float) ($r['quantity'] ?? 0) <= 0) {
                    continue;
                }
                $pz += (float) $r['quantity'] * max(0.0, (float) ($r['unit_price'] ?? 0)) * (1 - min(100.0, max(0.0, (float) ($r['descuento_pct'] ?? 0))) / 100);
            }
            $l = $pdo->prepare('SELECT minutes, hourly_rate, is_public' . ($dto ? ', descuento_pct' : '') . ' FROM mod_gt_labor_entries WHERE work_order_id = ?');
            $l->execute([$orderId]);
            foreach ($l->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                if ((int) ($r['is_public'] ?? 1) !== 1 || (int) ($r['minutes'] ?? 0) <= 0) {
                    continue;
                }
                $mo += ((int) $r['minutes'] / 60) * max(0.0, (float) ($r['hourly_rate'] ?? 0)) * (1 - min(100.0, max(0.0, (float) ($r['descuento_pct'] ?? 0))) / 100);
            }
        } catch (Throwable $e) {
        }
        $ext = 0.0;
        $desc = 0.0;
        foreach (gt_presupuesto_lineas_extra($pdo, $orderId) as $r) {
            if ((string) $r['tipo'] === 'descuento') {
                $desc += abs((float) $r['importe']);
            } else {
                $ext += max(0.0, (float) $r['importe']);
            }
        }
        $bruto = $mo + $pz + $ext;
        $desc = min($desc, $bruto);
        $pct = $bruto > 0 ? round($desc / $bruto * 100, 4) : 0.0;
        $base = round($bruto - $desc, 2);
        $iva = round($base * max(0.0, $ivaPct) / 100, 2);
        return [
            'mano_obra' => round($mo, 2),
            'piezas' => round($pz, 2),
            'externos' => round($ext, 2),
            'descuentos' => round($desc, 2),
            'bruto' => round($bruto, 2),
            'descuento_pct' => $pct,
            'base' => $base,
            'iva_pct' => $ivaPct,
            'iva' => $iva,
            'total' => round($base + $iva, 2),
        ];
    }
}

if (!function_exists('gt_presupuesto_iva_pct')) {
    /**
     * Impuesto vigente de la orden: el del presupuesto guardado; si no hay, el
     * elegido en el flujo; si tampoco, el del taller (21 %).
     */
    function gt_presupuesto_iva_pct(PDO $pdo, int $orderId, float $defecto = 21.0): float
    {
        try {
            $e = $pdo->prepare('SELECT total_tax, total_amount FROM mod_gt_estimates WHERE work_order_id = ? LIMIT 1');
            $e->execute([$orderId]);
            $row = $e->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $base = (float) $row['total_amount'] - (float) $row['total_tax'];
                if ($base > 0) {
                    return max(0.0, round((float) $row['total_tax'] / $base * 100, 2));
                }
            }
        } catch (Throwable $e) {
        }
        try {
            $f = $pdo->prepare('SELECT iva_pct FROM mod_gt_ot_ordenes WHERE work_order_id = ? LIMIT 1');
            $f->execute([$orderId]);
            $v = $f->fetchColumn();
            if ($v !== false && $v !== null) {
                return max(0.0, (float) $v);
            }
        } catch (Throwable $e) {
        }
        return $defecto;
    }
}

if (!function_exists('gt_presupuesto_recordar_iva')) {
    /** Guarda el impuesto elegido en la ficha para que el flujo use el mismo (si el flujo está instalado). */
    function gt_presupuesto_recordar_iva(PDO $pdo, int $orderId, float $ivaPct): void
    {
        try {
            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET iva_pct = ? WHERE work_order_id = ?')->execute([max(0.0, $ivaPct), $orderId]);
        } catch (Throwable $e) {
        }
    }
}
