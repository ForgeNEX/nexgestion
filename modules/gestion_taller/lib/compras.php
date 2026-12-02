<?php
/**
 * Compras del taller (sección «Compras», vistas gtcmp_*): ciclo completo del
 * pedido a proveedor sobre las tablas ya existentes mod_gt_supplier_orders /
 * mod_gt_supplier_order_items (las que genera «Pedidos de piezas» desde las
 * órdenes), recepción total o parcial con albarán, factura del proveedor,
 * pedidos de reposición de almacén, ficha completa del proveedor y
 * devoluciones o garantías.
 *
 * Estados: draft (borrador) → sent (enviado) → partial / received; cancelled.
 * Líneas con part_id > 0 = pieza pedida para una orden (va directa al vehículo);
 * part_id = 0 = reposición de almacén (la recepción da entrada al stock).
 */

require_once __DIR__ . '/almacen.php';

if (!function_exists('gtcmp_estados')) {
    /** Estado => [etiqueta, tono]. */
    function gtcmp_estados(): array
    {
        return [
            'draft' => ['Borrador', 'neutral'],
            'sent' => ['Enviado', 'info'],
            'partial' => ['Recibido parcial', 'warning'],
            'received' => ['Recibido', 'success'],
            'cancelled' => ['Cancelado', 'danger'],
        ];
    }
}

if (!function_exists('gtcmp_estado')) {
    function gtcmp_estado(string $s): array
    {
        return gtcmp_estados()[$s] ?? [ucfirst($s), 'neutral'];
    }
}

if (!function_exists('gtcmp_motivos')) {
    function gtcmp_motivos(): array
    {
        return [
            'garantia' => 'Garantía / pieza defectuosa',
            'error' => 'Error de pedido o de envío',
            'sobrante' => 'Sobrante / no se usó',
            'casco' => 'Casco / recambio usado',
        ];
    }
}

if (!function_exists('gtcmp_estados_devolucion')) {
    function gtcmp_estados_devolucion(): array
    {
        return [
            'pendiente' => ['Pendiente de enviar', 'warning'],
            'enviada' => ['Enviada al proveedor', 'info'],
            'abonada' => ['Abonada', 'success'],
            'rechazada' => ['Rechazada', 'danger'],
        ];
    }
}

if (!function_exists('gtcmp_codigo')) {
    /** Código de pedido con el mismo formato que «Generar pedido a proveedor». */
    function gtcmp_codigo(string $prefijo = 'PROV'): string
    {
        return strtoupper($prefijo . '-' . date('ymd') . '-' . substr(bin2hex(random_bytes(3)), 0, 6));
    }
}

if (!function_exists('gtcmp_sql_sin_pedido_activo')) {
    /**
     * Condición SQL «la pieza de orden (alias $alias) no está en ningún pedido de compra
     * vivo» (borrador, enviado o recibido parcial). Una pieza «Pendiente de pedir» que ya
     * está en un borrador no se vuelve a pedir.
     */
    function gtcmp_sql_sin_pedido_activo(string $alias = 'pu'): string
    {
        return "NOT EXISTS (SELECT 1 FROM mod_gt_supplier_order_items gtcmp_i INNER JOIN mod_gt_supplier_orders gtcmp_o ON gtcmp_o.id = gtcmp_i.supplier_order_id"
            . " WHERE gtcmp_i.part_id = {$alias}.id AND gtcmp_i.part_id > 0 AND gtcmp_o.status IN ('draft', 'sent', 'partial'))";
    }
}

if (!function_exists('gtcmp_pedidos_de_piezas')) {
    /**
     * Pedido de compra (no cancelado) en el que está cada pieza de orden: el más reciente.
     * @param list<int> $partIds
     * @return array<int, array{id:int, public_code:string, status:string, item_id:int}>
     */
    function gtcmp_pedidos_de_piezas(PDO $pdo, array $partIds): array
    {
        $partIds = array_values(array_unique(array_filter(array_map('intval', $partIds), static fn ($v) => $v > 0)));
        if ($partIds === []) {
            return [];
        }
        $out = [];
        try {
            $st = $pdo->prepare("SELECT i.id AS item_id, i.part_id, o.id, o.public_code, o.status
                FROM mod_gt_supplier_order_items i INNER JOIN mod_gt_supplier_orders o ON o.id = i.supplier_order_id
                WHERE o.status <> 'cancelled' AND i.part_id IN (" . implode(',', array_fill(0, count($partIds), '?')) . ')
                ORDER BY o.id ASC, i.id ASC');
            $st->execute($partIds);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[(int) $r['part_id']] = ['id' => (int) $r['id'], 'public_code' => (string) $r['public_code'], 'status' => (string) $r['status'], 'item_id' => (int) $r['item_id']];
            }
        } catch (Throwable $e) {
            return [];
        }
        return $out;
    }
}

if (!function_exists('gtcmp_seguimiento_permitidos')) {
    /**
     * Estados de aprovisionamiento que se pueden elegir a mano en «Pedidos de piezas».
     * - Con pedido de compra: el estado lo lleva Compras (envío y recepción con albarán);
     *   solo se mantiene el actual o, si ya llegó, se marca montada.
     * - Sin pedido: «Recibida» y «Montada» no se ponen a mano salvo que ya lo estén
     *   (excepción: una pieza En stock, de almacén, sí se marca Montada).
     * @return list<string>
     */
    function gtcmp_seguimiento_permitidos(string $actual, ?array $pedido): array
    {
        $todos = array_keys(gt_part_supply_status_options());
        if ($pedido !== null) {
            $ok = [$actual];
            if (in_array($actual, ['received', 'installed'], true)) {
                $ok = ['received', 'installed'];
            }
            return array_values(array_intersect($todos, $ok));
        }
        $ya = in_array($actual, ['received', 'installed'], true);
        return array_values(array_filter($todos, static function (string $k) use ($ya, $actual): bool {
            if ($ya || !in_array($k, ['received', 'installed'], true)) {
                return true;
            }
            // Una pieza «de almacén» (En stock) sí se monta a mano: descuenta del almacén.
            return $k === 'installed' && $actual === 'stock';
        }));
    }
}

if (!function_exists('gtcmp_enlace_pedido')) {
    /** Código PROV como enlace a la ficha del pedido de compra. */
    function gtcmp_enlace_pedido(array $pedido, string $clase = 'text-tertiary hover:underline'): string
    {
        return '<a ' . gtinv_nav('gtcmp_pedido', ['id' => (int) $pedido['id']]) . ' class="' . s($clase) . '">' . s((string) $pedido['public_code']) . '</a>';
    }
}

if (!function_exists('gtcmp_proveedores')) {
    function gtcmp_proveedores(PDO $pdo, bool $soloActivos = false): array
    {
        $st = $pdo->query('SELECT * FROM mod_gt_suppliers' . ($soloActivos ? ' WHERE is_active = 1' : '') . ' ORDER BY name ASC');
        return $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }
}

if (!function_exists('gtcmp_proveedor')) {
    function gtcmp_proveedor(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT * FROM mod_gt_suppliers WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

if (!function_exists('gtcmp_recalcular_total')) {
    function gtcmp_recalcular_total(PDO $pdo, int $pedidoId): void
    {
        $pdo->prepare('UPDATE mod_gt_supplier_order_items SET line_total = quantity * unit_cost WHERE supplier_order_id = ?')->execute([$pedidoId]);
        $pdo->prepare('UPDATE mod_gt_supplier_orders SET total_cost = (SELECT COALESCE(SUM(line_total), 0) FROM mod_gt_supplier_order_items WHERE supplier_order_id = ?), updated_at = ? WHERE id = ?')
            ->execute([$pedidoId, gtinv_now(), $pedidoId]);
    }
}

if (!function_exists('gtcmp_pedido')) {
    /** Pedido con proveedor, líneas (pieza, orden) y recepciones. */
    function gtcmp_pedido(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare('SELECT o.*, s.email AS proveedor_email, s.phone AS proveedor_telefono, s.contact_name AS proveedor_contacto, s.cif AS proveedor_cif,
                s.direccion AS proveedor_direccion, s.cp AS proveedor_cp, s.ciudad AS proveedor_ciudad, s.provincia AS proveedor_provincia, s.condiciones_pago
            FROM mod_gt_supplier_orders o LEFT JOIN mod_gt_suppliers s ON s.id = o.supplier_id WHERE o.id = ?');
        $st->execute([$id]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) {
            return null;
        }
        $l = $pdo->prepare('SELECT i.*, c.referencia, c.unidad, c.decimales, c.es_servicio, w.public_code AS orden_codigo, w.status AS orden_estado, v.plate AS orden_matricula, pu.supply_status AS pieza_estado
            FROM mod_gt_supplier_order_items i
            LEFT JOIN mod_gt_cat_piezas c ON c.id = i.cat_pieza_id
            LEFT JOIN mod_gt_work_orders w ON w.id = i.work_order_id AND i.work_order_id > 0
            LEFT JOIN mod_gt_vehicles v ON v.id = w.vehicle_id
            LEFT JOIN mod_gt_parts_used pu ON pu.id = i.part_id AND i.part_id > 0
            WHERE i.supplier_order_id = ? ORDER BY i.id');
        $l->execute([$id]);
        $p['lineas'] = $l->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $r = $pdo->prepare('SELECT r.*, (SELECT COALESCE(SUM(cantidad), 0) FROM mod_gt_cmp_recepcion_lineas x WHERE x.recepcion_id = r.id) AS unidades FROM mod_gt_cmp_recepciones r WHERE r.pedido_id = ? ORDER BY r.id DESC');
        $r->execute([$id]);
        $p['recepciones'] = $r->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $p['documentos'] = gtcmp_documentos($pdo, $id);
        $pend = 0.0;
        foreach ($p['lineas'] as $li) {
            $pend += max(0.0, (float) $li['quantity'] - (float) $li['cantidad_recibida']);
        }
        $p['pendiente'] = $pend;
        return $p;
    }
}

if (!function_exists('gtcmp_listado')) {
    /** Filtros: q (código, proveedor, notas, factura), estado, supplier_id, origen, factura (pendiente). */
    function gtcmp_listado(PDO $pdo, array $f, int $pagina = 1, int $porPagina = 40): array
    {
        $where = ['1 = 1'];
        $p = [];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(o.public_code LIKE :q1 OR o.supplier_name LIKE :q2 OR o.notes LIKE :q3 OR o.factura_numero LIKE :q4)';
            $p += [':q1' => '%' . $q . '%', ':q2' => '%' . $q . '%', ':q3' => '%' . $q . '%', ':q4' => '%' . $q . '%'];
        }
        if (($f['estado'] ?? '') === 'abiertos') {
            $where[] = "o.status IN ('draft', 'sent', 'partial')";
        } elseif (($f['estado'] ?? '') !== '' && isset(gtcmp_estados()[$f['estado']])) {
            $where[] = 'o.status = :estado';
            $p[':estado'] = (string) $f['estado'];
        }
        if ((int) ($f['supplier_id'] ?? 0) > 0) {
            $where[] = 'o.supplier_id = :sup';
            $p[':sup'] = (int) $f['supplier_id'];
        }
        if (in_array((string) ($f['origen'] ?? ''), ['ot', 'reposicion'], true)) {
            $where[] = "COALESCE(o.origen, 'ot') = :origen";
            $p[':origen'] = (string) $f['origen'];
        }
        if (($f['mes'] ?? '') === '1') {
            // «Recibidos este mes»: recepción completa desde el día 1 del mes en curso.
            $where[] = "o.status = 'received' AND o.received_at >= :mes";
            $p[':mes'] = date('Y-m-01 00:00:00');
        }
        if (($f['factura'] ?? '') === 'pendiente') {
            $where[] = "o.status IN ('partial', 'received') AND (o.factura_numero IS NULL OR o.factura_numero = '')";
        }
        $w = implode(' AND ', $where);
        $c = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_supplier_orders o WHERE ' . $w);
        $c->execute($p);
        $st = $pdo->prepare('SELECT o.*, (SELECT COUNT(*) FROM mod_gt_supplier_order_items i WHERE i.supplier_order_id = o.id) AS lineas,
                (SELECT COALESCE(SUM(i.quantity - COALESCE(i.cantidad_recibida, 0)), 0) FROM mod_gt_supplier_order_items i WHERE i.supplier_order_id = o.id) AS pendiente
            FROM mod_gt_supplier_orders o WHERE ' . $w . ' ORDER BY o.id DESC LIMIT ' . max(1, $porPagina) . ' OFFSET ' . max(0, ($pagina - 1) * $porPagina));
        $st->execute($p);
        $mes = date('Y-m-01 00:00:00');
        $k = $pdo->prepare("SELECT
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS borradores,
                SUM(CASE WHEN status IN ('sent', 'partial') THEN 1 ELSE 0 END) AS pendientes,
                SUM(CASE WHEN status IN ('sent', 'partial') THEN total_cost ELSE 0 END) AS importe_pendiente,
                SUM(CASE WHEN status = 'received' AND received_at >= ? THEN 1 ELSE 0 END) AS recibidos_mes,
                SUM(CASE WHEN status IN ('partial', 'received') AND (factura_numero IS NULL OR factura_numero = '') THEN 1 ELSE 0 END) AS sin_factura
            FROM mod_gt_supplier_orders");
        $k->execute([$mes]);
        $kp = $k->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['filas' => $st->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total' => (int) $c->fetchColumn(), 'kpis' => array_map('floatval', $kp)];
    }
}

if (!function_exists('gtcmp_devoluciones')) {
    function gtcmp_devoluciones(PDO $pdo, array $f): array
    {
        $where = ['1 = 1'];
        $p = [];
        if (($f['estado'] ?? '') !== '' && isset(gtcmp_estados_devolucion()[$f['estado']])) {
            $where[] = 'd.estado = :estado';
            $p[':estado'] = (string) $f['estado'];
        }
        if ((int) ($f['supplier_id'] ?? 0) > 0) {
            $where[] = 'd.supplier_id = :sup';
            $p[':sup'] = (int) $f['supplier_id'];
        }
        $st = $pdo->prepare('SELECT d.*, s.name AS proveedor, c.referencia, o.public_code AS pedido_codigo
            FROM mod_gt_cmp_devoluciones d
            LEFT JOIN mod_gt_suppliers s ON s.id = d.supplier_id
            LEFT JOIN mod_gt_cat_piezas c ON c.id = d.pieza_id
            LEFT JOIN mod_gt_supplier_orders o ON o.id = d.pedido_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY d.id DESC LIMIT 300');
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtcmp_empresa')) {
    /**
     * Datos de la empresa para el pedido impreso: los de Configuración del CRM
     * (tabla settings, claves business_*); si no hay, el nombre del módulo.
     */
    function gtcmp_empresa(PDO $pdo): array
    {
        $claves = ['business_name', 'business_legal_name', 'business_tax_id', 'business_address', 'business_city', 'business_phone', 'business_email'];
        $v = [];
        foreach ([['key', 'value'], ['setting_key', 'setting_value']] as [$k, $val]) {
            try {
                $st = $pdo->prepare('SELECT `' . $k . '` AS k, `' . $val . '` AS v FROM settings WHERE `' . $k . '` IN (' . implode(',', array_fill(0, count($claves), '?')) . ')');
                $st->execute($claves);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $v[(string) $r['k']] = trim((string) $r['v']);
                }
                break;
            } catch (Throwable $e) {
                continue;
            }
        }
        $nombre = ($v['business_legal_name'] ?? '') !== '' ? $v['business_legal_name'] : ($v['business_name'] ?? '');
        if ($nombre === '') {
            $nombre = (string) (gt_settings_get($pdo)['module_name'] ?? 'Taller');
        }
        return [
            'nombre' => $nombre,
            'cif' => $v['business_tax_id'] ?? '',
            'direccion' => trim(($v['business_address'] ?? '') . ' ' . ($v['business_city'] ?? '')),
            'telefono' => $v['business_phone'] ?? '',
            'email' => $v['business_email'] ?? '',
        ];
    }
}

if (!function_exists('gtcmp_pedido_html')) {
    /** Cuerpo HTML del pedido (email al proveedor y hoja imprimible). */
    function gtcmp_pedido_html(PDO $pdo, array $p, bool $conPrecios = true): string
    {
        $e = gtcmp_empresa($pdo);
        $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $filas = '';
        foreach ($p['lineas'] as $l) {
            $filas .= '<tr><td>' . $h($l['referencia'] ?? '') . '</td><td>' . $h($l['supplier_reference'] ?? '') . '</td><td>' . $h($l['part_name']) . '</td><td style="text-align:right">' . $h(gtinv_cant($l['quantity'])) . '</td>'
                . ($conPrecios ? '<td style="text-align:right">' . $h(gtinv_dinero((float) $l['unit_cost'])) . '</td><td style="text-align:right">' . $h(gtinv_dinero((float) $l['line_total'])) . '</td>' : '') . '</tr>';
        }
        $prov = trim(implode(' · ', array_filter([(string) ($p['proveedor_cif'] ?? ''), trim((string) ($p['proveedor_direccion'] ?? '') . ' ' . (string) ($p['proveedor_cp'] ?? '') . ' ' . (string) ($p['proveedor_ciudad'] ?? ''))])));
        return '<h1>Pedido ' . $h($p['public_code']) . '</h1>'
            . '<p class="sub">' . $h($e['nombre']) . ($e['cif'] !== '' ? ' · ' . $h($e['cif']) : '') . ($e['direccion'] !== '' ? ' · ' . $h($e['direccion']) : '') . ($e['telefono'] !== '' ? ' · ' . $h($e['telefono']) : '') . '</p>'
            . '<table><tbody><tr><th>Proveedor</th><td>' . $h($p['supplier_name']) . ($prov !== '' ? '<br><span class="sub">' . $h($prov) . '</span>' : '') . '</td><th>Fecha</th><td>' . $h(gtinv_fecha((string) ($p['sent_at'] ?: $p['created_at']))) . '</td></tr>'
            . '<tr><th>Entrega prevista</th><td>' . $h(gtinv_fecha($p['expected_at'] ?? null)) . '</td><th>Condiciones de pago</th><td>' . $h(($p['condiciones_pago'] ?? '') ?: '—') . '</td></tr></tbody></table>'
            . '<h2>Líneas</h2><table><thead><tr><th>Ref.</th><th>Ref. proveedor</th><th>Descripción</th><th style="text-align:right">Cantidad</th>' . ($conPrecios ? '<th style="text-align:right">Precio</th><th style="text-align:right">Importe</th>' : '') . '</tr></thead><tbody>' . $filas . '</tbody>'
            . ($conPrecios ? '<tfoot><tr><th colspan="5" style="text-align:right">Total (sin IVA)</th><th style="text-align:right">' . $h(gtinv_dinero((float) $p['total_cost'])) . '</th></tr></tfoot>' : '') . '</table>'
            . (trim((string) ($p['notes'] ?? '')) !== '' ? '<h2>Observaciones</h2><p>' . nl2br($h($p['notes'])) . '</p>' : '');
    }
}

if (!function_exists('gtcmp_enviar_email')) {
    /** Envía el pedido al email del proveedor con el mailer del core. @return array{ok:bool,error?:string} */
    function gtcmp_enviar_email(PDO $pdo, array $p): array
    {
        $to = trim((string) ($p['proveedor_email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'El proveedor no tiene un email válido en su ficha.'];
        }
        $mailer = __DIR__ . '/../../../src/Mail/smtp_mailer.php';
        if (is_file($mailer)) {
            require_once $mailer;
        }
        if (!function_exists('smtp_mailer_transactional_send')) {
            return ['ok' => false, 'error' => 'El correo del CRM no está disponible.'];
        }
        $e = gtcmp_empresa($pdo);
        $texto = 'Pedido ' . $p['public_code'] . ' de ' . $e['nombre'] . "\n\n";
        foreach ($p['lineas'] as $l) {
            $texto .= '- ' . gtinv_cant($l['quantity']) . ' × ' . $l['part_name'] . ((string) ($l['supplier_reference'] ?? '') !== '' ? ' (ref. ' . $l['supplier_reference'] . ')' : '') . "\n";
        }
        if (trim((string) ($p['notes'] ?? '')) !== '') {
            $texto .= "\nObservaciones: " . $p['notes'] . "\n";
        }
        $css = '<style>body{font:13px/1.45 Arial,sans-serif;color:#111}table{border-collapse:collapse;width:100%}th,td{border:1px solid #ddd;padding:4px 6px;text-align:left}th{background:#f3f3f3}.sub{color:#555;font-size:12px}</style>';
        try {
            $r = smtp_mailer_transactional_send($pdo, $to, 'Pedido ' . $p['public_code'] . ' · ' . $e['nombre'], $texto, $css . gtcmp_pedido_html($pdo, $p), (string) ($p['proveedor_contacto'] ?: $p['supplier_name']));
        } catch (Throwable $ex) {
            error_log('[gestion_taller] gtcmp_enviar_email: ' . $ex->getMessage());
            return ['ok' => false, 'error' => 'No se pudo enviar el correo al proveedor.'];
        }
        if (is_array($r) && !($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => 'No se pudo enviar el correo: ' . (string) ($r['error'] ?? 'error del servidor de correo') . '.'];
        }
        return ['ok' => true];
    }
}

if (!function_exists('gtcmp_notificar_recibidas')) {
    /** Aviso «pieza recibida» al cliente de cada orden (fuera de la transacción). */
    function gtcmp_notificar_recibidas(PDO $pdo, array $piezas): void
    {
        if ($piezas === []) {
            return;
        }
        $f = __DIR__ . '/../actions/_notify.php';
        if (!is_file($f)) {
            return;
        }
        try {
            require_once $f;
            foreach ($piezas as [$orderId, $nombre]) {
                if (function_exists('gt_notify_for_order')) {
                    gt_notify_for_order($pdo, (int) $orderId, 'part_received', ['part_name' => (string) $nombre, 'status_label' => gt_part_supply_status_label('received')]);
                }
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtcmp_notificar_recibidas: ' . $e->getMessage());
        }
    }
}

if (!function_exists('gtcmp_documentos')) {
    /** Factura y albaranes del proveedor (PDF o foto) subidos al pedido, el último primero. */
    function gtcmp_documentos(PDO $pdo, int $pedidoId): array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM mod_gt_cmp_documentos WHERE pedido_id = ? ORDER BY id DESC');
            $st->execute([$pedidoId]);
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtcmp_documento_tipos')) {
    function gtcmp_documento_tipos(): array
    {
        return ['factura' => 'Factura', 'albaran' => 'Albarán'];
    }
}

if (!function_exists('gtcmp_documento_subir')) {
    /**
     * Guarda el PDF (o la foto) de la factura o del albarán del proveedor en las
     * subidas del core y lo enlaza al pedido. Se comprueba el contenido real.
     */
    function gtcmp_documento_subir(PDO $pdo, int $pedidoId, string $tipo, ?array $f, ?int $uid): array
    {
        if (gtcmp_pedido($pdo, $pedidoId) === null) {
            return ['ok' => false, 'error' => 'No se encontró el pedido.'];
        }
        $tipos = gtcmp_documento_tipos();
        if (!isset($tipos[$tipo])) {
            $tipo = 'factura';
        }
        if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || (string) ($f['name'] ?? '') === '') {
            return ['ok' => false, 'error' => 'Elige el PDF o la foto del documento (' . mb_strtolower($tipos[$tipo]) . ').'];
        }
        if (in_array((int) $f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return ['ok' => false, 'error' => 'El fichero es demasiado grande.'];
        }
        $tmp = (string) ($f['tmp_name'] ?? '');
        $subido = (int) $f['error'] === UPLOAD_ERR_OK && $tmp !== '' && (is_uploaded_file($tmp) || (defined('GT_TEST_UPLOADS') && is_file($tmp)));
        if (!$subido) {
            return ['ok' => false, 'error' => 'El fichero no llegó completo. Vuelve a elegirlo.'];
        }
        $tam = (int) ($f['size'] ?? 0);
        if ($tam <= 0 || $tam > 15 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'El fichero está vacío o supera 15 MB.'];
        }
        require_once __DIR__ . '/recepcion_fotos.php';
        $mime = gt_recepcion_foto_mime($tmp);
        $permitidos = ['application/pdf' => 'pdf'] + gt_recepcion_fotos_mimes();
        if (!isset($permitidos[$mime])) {
            return ['ok' => false, 'error' => 'El documento tiene que ser un PDF o una foto (JPG, PNG, WEBP, HEIC).'];
        }
        if (!function_exists('app_module_upload_dir')) {
            return ['ok' => false, 'error' => 'El almacenamiento de subidas del core no está disponible en esta instalación.'];
        }
        try {
            $dir = app_module_upload_dir('gestion_taller', 'compras_documentos');
            if (!is_string($dir) || $dir === '') {
                return ['ok' => false, 'error' => 'No se pudo resolver el directorio de subidas.'];
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $seguro = 'pc' . $pedidoId . '_' . $tipo . '_' . bin2hex(random_bytes(8)) . '.' . $permitidos[$mime];
            if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, rtrim($dir, '/') . '/' . $seguro) : @rename($tmp, rtrim($dir, '/') . '/' . $seguro))) {
                return ['ok' => false, 'error' => 'No se pudo guardar el fichero subido.'];
            }
            $nombre = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 190);
            $pdo->prepare('INSERT INTO mod_gt_cmp_documentos (pedido_id, tipo, nombre, ruta, mime, tamano, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$pedidoId, $tipo, $nombre !== '' ? $nombre : $tipos[$tipo], 'uploads/media/gestion_taller/compras_documentos/' . $seguro, $mime, $tam, $uid ?: null, gtinv_now()]);
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtcmp_documento_subir: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo subir el documento.'];
        }
        return ['ok' => true, 'id' => $pedidoId, 'message' => $tipos[$tipo] . ' del proveedor adjunto al pedido.'];
    }
}

if (!function_exists('gtcmp_documento_eliminar')) {
    /** Quita un documento del pedido y borra su fichero. */
    function gtcmp_documento_eliminar(PDO $pdo, int $pedidoId, int $docId): array
    {
        $st = $pdo->prepare('SELECT * FROM mod_gt_cmp_documentos WHERE id = ? AND pedido_id = ?');
        $st->execute([$docId, $pedidoId]);
        $d = $st->fetch(PDO::FETCH_ASSOC);
        if (!$d) {
            return ['ok' => false, 'id' => $pedidoId, 'error' => 'El documento ya no existe.'];
        }
        $pdo->prepare('DELETE FROM mod_gt_cmp_documentos WHERE id = ?')->execute([$docId]);
        if (function_exists('app_module_upload_dir')) {
            $dir = app_module_upload_dir('gestion_taller', 'compras_documentos');
            $fich = is_string($dir) ? rtrim($dir, '/') . '/' . basename((string) $d['ruta']) : '';
            if ($fich !== '' && is_file($fich)) {
                @unlink($fich);
            }
        }
        return ['ok' => true, 'id' => $pedidoId, 'message' => 'Documento quitado del pedido.'];
    }
}
