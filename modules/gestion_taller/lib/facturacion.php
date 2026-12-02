<?php
/**
 * Numeración correlativa de órdenes (OT-2026-0001) y preparación de la factura
 * (sección `gtf_*` de gestion_taller).
 *
 * Contrato del core: los módulos no emiten facturas. Se prepara el presupuesto
 * del CRM (mismo documento que ya sincroniza la ficha del taller) con todas las
 * líneas reales de la orden, la descripción facturable y estado «aceptado», y
 * Finanzas emite la factura desde él sin volver a escribir nada (igual que
 * erp_logistica_ventas). El número de factura emitida se registra aquí y se
 * comparte con la sección de orden de trabajo si está instalada.
 */

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/presupuesto_comun.php';

if (!function_exists('gtf_now')) {
    function gtf_now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('gtf_ensure_schema')) {
    /** Tablas de numeración y facturación (bloque `gtf:inicio/fin` de install.*.sql). */
    function gtf_ensure_schema(PDO $pdo): void
    {
        static $hecho = false;
        if ($hecho) {
            return;
        }
        $hecho = true;
        $sqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        $sql = (string) @file_get_contents(__DIR__ . '/../db/' . ($sqlite ? 'install.sqlite.sql' : 'install.mysql.sql'));
        $ini = strpos($sql, '-- ===== gtf:inicio');
        $fin = strpos($sql, '-- ===== gtf:fin');
        if ($ini === false || $fin === false) {
            return;
        }
        foreach (preg_split('/;\s*\R/', substr($sql, $ini, $fin - $ini)) ?: [] as $st) {
            $st = trim((string) preg_replace('/^\s*--.*$/m', '', $st));
            if ($st === '') {
                continue;
            }
            try {
                $pdo->exec($st);
            } catch (Throwable $e) {
                error_log('[gestion_taller] gtf_ensure_schema: ' . $e->getMessage());
            }
        }
    }
}

/* ------------------------------------------------------------------ */
/* Ajustes                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtf_ajustes')) {
    function gtf_ajustes(PDO $pdo): array
    {
        $a = [
            'num_prefijo' => 'OT',
            'num_digitos' => 4,
            'vista_presupuestos' => 'propuestas_presupuestos',
            'vista_facturas' => 'invoices',
        ];
        try {
            gtf_ensure_schema($pdo);
            foreach ($pdo->query('SELECT clave, valor FROM mod_gt_fact_ajustes')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [] as $k => $v) {
                if (array_key_exists($k, $a) && trim((string) $v) !== '') {
                    $a[$k] = $k === 'num_digitos' ? max(3, min(8, (int) $v)) : (string) $v;
                }
            }
        } catch (Throwable $e) {
        }
        return $a;
    }
}

if (!function_exists('gtf_ajuste_guardar')) {
    function gtf_ajuste_guardar(PDO $pdo, string $clave, string $valor): void
    {
        $e = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_fact_ajustes WHERE clave = ?');
        $e->execute([$clave]);
        $pdo->prepare((int) $e->fetchColumn() > 0 ? 'UPDATE mod_gt_fact_ajustes SET valor = ?, updated_at = ? WHERE clave = ?' : 'INSERT INTO mod_gt_fact_ajustes (valor, updated_at, clave) VALUES (?, ?, ?)')
            ->execute([$valor, gtf_now(), $clave]);
    }
}

/* ------------------------------------------------------------------ */
/* Numeración correlativa                                             */
/* ------------------------------------------------------------------ */

if (!function_exists('gtf_formatear_numero')) {
    function gtf_formatear_numero(string $prefijo, int $anio, int $secuencia, int $digitos): string
    {
        return ($prefijo !== '' ? $prefijo . '-' : '') . $anio . '-' . str_pad((string) $secuencia, $digitos, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('gtf_asignar_numero')) {
    /**
     * Número único y correlativo por año (OT-2026-0001). Idempotente: si la orden
     * ya lo tiene, lo devuelve. El año es el de entrada de la orden.
     */
    function gtf_asignar_numero(PDO $pdo, int $orderId): string
    {
        if ($orderId <= 0) {
            return '';
        }
        gtf_ensure_schema($pdo);
        $ya = $pdo->prepare('SELECT numero FROM mod_gt_num_ordenes WHERE work_order_id = ?');
        $ya->execute([$orderId]);
        $n = $ya->fetchColumn();
        if ($n !== false) {
            return (string) $n;
        }
        $o = $pdo->prepare('SELECT COALESCE(opened_at, created_at) FROM mod_gt_work_orders WHERE id = ?');
        $o->execute([$orderId]);
        $fecha = (string) ($o->fetchColumn() ?: gtf_now());
        $anio = (int) substr($fecha, 0, 4) ?: (int) date('Y');
        $aj = gtf_ajustes($pdo);
        for ($intento = 0; $intento < 5; $intento++) {
            $m = $pdo->prepare('SELECT COALESCE(MAX(secuencia), 0) FROM mod_gt_num_ordenes WHERE anio = ?');
            $m->execute([$anio]);
            $sec = (int) $m->fetchColumn() + 1;
            $numero = gtf_formatear_numero((string) $aj['num_prefijo'], $anio, $sec, (int) $aj['num_digitos']);
            try {
                $pdo->prepare('INSERT INTO mod_gt_num_ordenes (work_order_id, numero, anio, secuencia, created_at) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$orderId, $numero, $anio, $sec, gtf_now()]);
                return $numero;
            } catch (Throwable $e) {
                // Otra petición cogió el mismo número (índice único): se reintenta con el siguiente.
                $ya->execute([$orderId]);
                $n = $ya->fetchColumn();
                if ($n !== false) {
                    return (string) $n;
                }
            }
        }
        return '';
    }
}

if (!function_exists('gtf_numerar_pendientes')) {
    /** Numera las órdenes que aún no tienen número, en orden de entrada. */
    function gtf_numerar_pendientes(PDO $pdo): int
    {
        try {
            gtf_ensure_schema($pdo);
            $ids = $pdo->query('SELECT o.id FROM mod_gt_work_orders o LEFT JOIN mod_gt_num_ordenes n ON n.work_order_id = o.id WHERE n.work_order_id IS NULL ORDER BY COALESCE(o.opened_at, o.created_at), o.id')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            foreach ($ids as $id) {
                gtf_asignar_numero($pdo, (int) $id);
            }
            return count($ids);
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('gtf_numeros')) {
    /**
     * Números de varias órdenes. Sin tablas (sección no instalada) devuelve []
     * y quien lo llama muestra «#id» como siempre.
     * @return array<int,string>
     */
    function gtf_numeros(PDO $pdo, array $orderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if ($ids === []) {
            return [];
        }
        try {
            gtf_numerar_pendientes($pdo);
            $st = $pdo->prepare('SELECT work_order_id, numero FROM mod_gt_num_ordenes WHERE work_order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $st->execute($ids);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[(int) $r['work_order_id']] = (string) $r['numero'];
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtf_numero')) {
    function gtf_numero(PDO $pdo, int $orderId): string
    {
        return gtf_numeros($pdo, [$orderId])[$orderId] ?? ('#' . $orderId);
    }
}

/* ------------------------------------------------------------------ */
/* Datos fiscales del cliente                                         */
/* ------------------------------------------------------------------ */

if (!function_exists('gtf_columna_cliente')) {
    /** Primera columna existente de `clients` entre varias candidatas (el esquema del core varía). */
    function gtf_columna_cliente(PDO $pdo, array $candidatas): ?string
    {
        $cols = gt_table_columns($pdo, 'clients');
        foreach ($candidatas as $c) {
            if (isset($cols[$c])) {
                return $c;
            }
        }
        return null;
    }
}

if (!function_exists('gtf_cliente_fiscal')) {
    /** Nombre, NIF/CIF, dirección y contacto del cliente, con lo que tenga el core. */
    function gtf_cliente_fiscal(PDO $pdo, int $clientId): array
    {
        $map = [
            'nif' => ['tax_id', 'nif', 'cif', 'dni', 'vat_number', 'vat', 'document_number', 'fiscal_id', 'identification'],
            'direccion' => ['billing_address', 'fiscal_address', 'address', 'direccion', 'street'],
            'poblacion' => ['city', 'poblacion', 'town', 'locality'],
            'cp' => ['postal_code', 'zip', 'cp', 'zipcode'],
            'telefono' => ['phone', 'telefono', 'mobile'],
            'email' => ['email'],
            'razon' => ['company_name', 'business_name', 'razon_social', 'company'],
        ];
        $sel = ['id', 'name'];
        $alias = [];
        foreach ($map as $k => $cands) {
            $c = gtf_columna_cliente($pdo, $cands);
            if ($c !== null) {
                $sel[] = $c . ' AS ' . $k;
                $alias[$k] = $c;
            }
        }
        try {
            $st = $pdo->prepare('SELECT ' . implode(', ', $sel) . ' FROM clients WHERE id = ?');
            $st->execute([$clientId]);
            $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $r = [];
        }
        foreach (array_keys($map) as $k) {
            $r[$k] = trim((string) ($r[$k] ?? ''));
        }
        // Un CP guardado como número pierde el cero inicial (04010 → 4010).
        if (preg_match('/^\d{4}$/', $r['cp'] ?? '')) {
            $r['cp'] = '0' . $r['cp'];
        }
        $r['nif_columna'] = $alias['nif'] ?? null;
        return $r;
    }
}

/* ------------------------------------------------------------------ */
/* Preparación de la factura                                          */
/* ------------------------------------------------------------------ */

if (!function_exists('gtf_estados')) {
    function gtf_estados(): array
    {
        return ['pendiente' => 'Pendiente de preparar', 'preparada' => 'Enviada a Finanzas', 'facturada' => 'Facturada', 'sin_factura' => 'Cerrada sin factura'];
    }
}

if (!function_exists('gtf_registro')) {
    function gtf_registro(PDO $pdo, int $orderId): array
    {
        gtf_ensure_schema($pdo);
        $st = $pdo->prepare('SELECT f.*, u.name AS editor_nombre FROM mod_gt_fact_ordenes f LEFT JOIN users u ON u.id = f.descripcion_user_id WHERE f.work_order_id = ?');
        $st->execute([$orderId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (is_array($r)) {
            return $r;
        }
        $pdo->prepare('INSERT INTO mod_gt_fact_ordenes (work_order_id, estado, created_at, updated_at) VALUES (?, ?, ?, ?)')->execute([$orderId, 'pendiente', gtf_now(), gtf_now()]);
        $st->execute([$orderId]);
        return (array) $st->fetch(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('gtf_factura_flujo')) {
    /** Factura / cierre sin factura apuntados en «Orden de trabajo» (si esa sección existe). */
    function gtf_factura_flujo(PDO $pdo, int $orderId): array
    {
        try {
            $st = $pdo->prepare('SELECT cierre_factura_num, cierre_factura_fecha, cierre_sin_factura_motivo FROM mod_gt_ot_ordenes WHERE work_order_id = ?');
            $st->execute([$orderId]);
            return (array) ($st->fetch(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtf_lineas')) {
    /**
     * Líneas que irán a la factura: exactamente las del presupuesto CRM
     * (mano de obra y piezas públicas, piezas canceladas fuera, servicios
     * externos, descuento repartido), más el técnico de cada operación si la
     * mano de obra salió de una tarea del flujo.
     */
    function gtf_lineas(PDO $pdo, int $orderId): array
    {
        require_once __DIR__ . '/commercial_budget.php';
        $iva = gt_presupuesto_iva_pct($pdo, $orderId);
        $src = gt_commercial_budget_order_source($pdo, $orderId, $iva);
        $tecnicos = [];
        try {
            $t = $pdo->prepare('SELECT t.operacion, u.name FROM mod_gt_ot_tareas t INNER JOIN users u ON u.id = t.responsable_user_id WHERE t.work_order_id = ? AND t.labor_entry_id IS NOT NULL');
            $t->execute([$orderId]);
            foreach ($t->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $tecnicos['Mano de obra · ' . trim((string) $r['operacion'])] = (string) $r['name'];
            }
        } catch (Throwable $e) {
        }
        $refs = [];
        try {
            $p = $pdo->prepare('SELECT part_name, supplier_reference, erp_product_sku FROM mod_gt_parts_used WHERE work_order_id = ?');
            $p->execute([$orderId]);
            foreach ($p->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $ref = trim((string) (($r['erp_product_sku'] ?? '') !== '' ? $r['erp_product_sku'] : ($r['supplier_reference'] ?? '')));
                if ($ref !== '') {
                    $refs['Pieza · ' . trim((string) $r['part_name'])] = $ref;
                }
            }
        } catch (Throwable $e) {
        }
        $lineas = [];
        foreach ($src['items'] as $it) {
            $bruto = (float) $it['qty'] * (float) $it['unit_price'];
            $neto = round($bruto * (1 - (float) $it['line_discount_pct'] / 100), 2);
            $lineas[] = [
                'concepto' => (string) $it['concept'],
                'tipo' => str_starts_with((string) $it['concept'], 'Mano de obra') ? 'Mano de obra' : (str_starts_with((string) $it['concept'], 'Pieza') ? 'Pieza' : 'Servicio externo'),
                'cantidad' => (float) $it['qty'],
                'precio' => (float) $it['unit_price'],
                'descuento_pct' => (float) $it['line_discount_pct'],
                'importe' => $neto,
                'tecnico' => $tecnicos[(string) $it['concept']] ?? '',
                'referencia' => $refs[(string) $it['concept']] ?? '',
            ];
        }
        return ['lineas' => $lineas, 'totales' => gt_presupuesto_totales($pdo, $orderId, $iva), 'order' => $src['order']];
    }
}

if (!function_exists('gtf_descripcion_generada')) {
    /**
     * Borrador de la descripción facturable a partir de lo hecho: tareas
     * terminadas del flujo, mano de obra y causa de la avería. Solo es un
     * borrador; lo que se guarda es lo que edite administración.
     */
    function gtf_descripcion_generada(PDO $pdo, int $orderId): string
    {
        $lineas = [];
        try {
            $f = $pdo->prepare('SELECT diag_causa FROM mod_gt_ot_ordenes WHERE work_order_id = ?');
            $f->execute([$orderId]);
            $causa = trim((string) ($f->fetchColumn() ?: ''));
            if ($causa !== '') {
                $lineas[] = 'Diagnóstico: ' . $causa . '.';
            }
            $t = $pdo->prepare("SELECT operacion FROM mod_gt_ot_tareas WHERE work_order_id = ? AND estado = 'hecha' ORDER BY orden, id");
            $t->execute([$orderId]);
            foreach ($t->fetchAll(PDO::FETCH_COLUMN) ?: [] as $op) {
                $lineas[] = '- ' . trim((string) $op) . '.';
            }
        } catch (Throwable $e) {
        }
        if (count($lineas) <= 1) {
            $l = $pdo->prepare('SELECT concept FROM mod_gt_labor_entries WHERE work_order_id = ? AND is_public = 1 ORDER BY id');
            $l->execute([$orderId]);
            foreach ($l->fetchAll(PDO::FETCH_COLUMN) ?: [] as $c) {
                $lineas[] = '- ' . trim((string) $c) . '.';
            }
        }
        if ($lineas === []) {
            $o = $pdo->prepare('SELECT breakdown_reason FROM mod_gt_work_orders WHERE id = ?');
            $o->execute([$orderId]);
            $lineas[] = 'Trabajos realizados según orden: ' . trim((string) ($o->fetchColumn() ?: '')) . '.';
        }
        return implode("\n", array_values(array_unique($lineas)));
    }
}

if (!function_exists('gtf_descripcion')) {
    /** Descripción facturable guardada (la usa el presupuesto CRM si existe). */
    function gtf_descripcion(PDO $pdo, int $orderId): string
    {
        try {
            $st = $pdo->prepare('SELECT descripcion FROM mod_gt_fact_ordenes WHERE work_order_id = ?');
            $st->execute([$orderId]);
            return trim((string) ($st->fetchColumn() ?: ''));
        } catch (Throwable $e) {
            return '';
        }
    }
}

if (!function_exists('gtf_presupuesto_vs_orden')) {
    /**
     * Total del presupuesto aprobado por el cliente frente al total actual de la
     * orden. Si se añadió una pieza o mano de obra después de aprobar, difieren:
     * hay que enviar una nueva versión antes de facturar.
     * @return array{aprobado:?float,actual:float,difiere:bool}
     */
    function gtf_presupuesto_vs_orden(PDO $pdo, int $orderId): array
    {
        $actual = round((float) (gt_presupuesto_totales($pdo, $orderId, gt_presupuesto_iva_pct($pdo, $orderId))['total'] ?? 0), 2);
        $aprobado = null;
        try {
            $st = $pdo->prepare("SELECT total_amount FROM mod_gt_estimates WHERE work_order_id = ? AND status IN ('approved', 'partial') ORDER BY id DESC LIMIT 1");
            $st->execute([$orderId]);
            $v = $st->fetchColumn();
            $aprobado = $v !== false && $v !== null ? round((float) $v, 2) : null;
        } catch (Throwable $e) {
        }
        return ['aprobado' => $aprobado, 'actual' => $actual, 'difiere' => $aprobado !== null && abs($aprobado - $actual) > 0.005];
    }
}

if (!function_exists('gtf_listado')) {
    /**
     * Órdenes para facturar. Por defecto: técnicamente terminadas o entregadas
     * sin factura registrada (alerta §12.1 «terminada pero no facturada»).
     */
    function gtf_listado(PDO $pdo, string $filtro = 'por_facturar', string $q = ''): array
    {
        gtf_ensure_schema($pdo);
        gtf_numerar_pendientes($pdo);
        $rows = $pdo->query('SELECT o.id, o.status, o.opened_at, o.closed_at, o.payment_status, o.paid_amount, o.breakdown_reason,
                                    c.name AS client_name, v.plate, v.brand, v.model, n.numero,
                                    f.estado AS fact_estado, f.factura_num, f.crm_budget_id, e.total_amount, e.status AS est_status
                             FROM mod_gt_work_orders o
                             INNER JOIN clients c ON c.id = o.client_id
                             INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                             LEFT JOIN mod_gt_num_ordenes n ON n.work_order_id = o.id
                             LEFT JOIN mod_gt_fact_ordenes f ON f.work_order_id = o.id
                             LEFT JOIN mod_gt_estimates e ON e.work_order_id = o.id
                             ORDER BY COALESCE(o.closed_at, o.opened_at) DESC, o.id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        $cuentas = ['por_facturar' => 0, 'preparadas' => 0, 'facturadas' => 0, 'todas' => 0];
        foreach ($rows as $r) {
            $flujo = gtf_factura_flujo($pdo, (int) $r['id']);
            $factura = trim((string) ($r['factura_num'] ?? '')) !== '' ? (string) $r['factura_num'] : trim((string) ($flujo['cierre_factura_num'] ?? ''));
            $sinFactura = trim((string) ($flujo['cierre_sin_factura_motivo'] ?? '')) !== '' || (string) ($r['fact_estado'] ?? '') === 'sin_factura';
            $terminada = in_array((string) $r['status'], ['listo_entrega', 'entregado'], true);
            $estado = $factura !== '' ? 'facturada' : ($sinFactura ? 'sin_factura' : ((string) ($r['fact_estado'] ?? '') === 'preparada' ? 'preparada' : 'pendiente'));
            $r['factura'] = $factura;
            $r['estado'] = $estado;
            // Siempre el total actual de la orden (el del presupuesto aprobado puede haberse quedado atrás).
            $cmp = gtf_presupuesto_vs_orden($pdo, (int) $r['id']);
            $r['importe'] = $cmp['actual'];
            $r['presupuesto_aprobado'] = $cmp['aprobado'];
            $r['presupuesto_difiere'] = $cmp['difiere'];
            $grupo = $estado === 'facturada' || $estado === 'sin_factura' ? 'facturadas' : ($estado === 'preparada' ? 'preparadas' : ($terminada ? 'por_facturar' : ''));
            $cuentas['todas']++;
            if ($grupo !== '') {
                $cuentas[$grupo]++;
            }
            if ($filtro !== 'todas' && $grupo !== $filtro) {
                continue;
            }
            if ($q !== '' && !str_contains(mb_strtolower(implode(' ', [$r['numero'], $r['id'], $r['client_name'], $r['plate'], $factura]), 'UTF-8'), mb_strtolower($q, 'UTF-8'))) {
                continue;
            }
            $out[] = $r;
        }
        return ['filas' => $out, 'cuentas' => $cuentas];
    }
}
