<?php
/**
 * Escrituras de la preparación de factura (acciones `actions/gtf_*.php`).
 * Devuelven {ok, message|error}; nunca imprimen.
 */

require_once __DIR__ . '/facturacion.php';

if (!function_exists('gtf_evento')) {
    function gtf_evento(PDO $pdo, int $orderId, string $tipo, string $titulo, string $desc, ?int $uid): void
    {
        try {
            $pdo->prepare('INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, ?, ?, ?, 0, ?)')
                ->execute([$orderId, $tipo, $titulo, $desc !== '' ? $desc : null, $uid ?: null]);
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('gtf_flujo_escribir')) {
    /** Lleva factura / cierre sin factura a «Orden de trabajo» si esa sección existe (sus reglas de cierre lo leen). */
    function gtf_flujo_escribir(PDO $pdo, int $orderId, ?string $factura, ?string $fecha, ?string $sinFactura): void
    {
        try {
            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET cierre_factura_num = ?, cierre_factura_fecha = ?, cierre_sin_factura_motivo = ?, updated_at = ? WHERE work_order_id = ?')
                ->execute([$factura, $fecha, $sinFactura, gtf_now(), $orderId]);
        } catch (Throwable $e) {
            // Sin la sección de orden de trabajo no hay nada que actualizar.
        }
    }
}

if (!function_exists('gtf_accion')) {
    function gtf_accion(string $op, PDO $pdo, array $post, ?int $uid, int $groupId = 0): array
    {
        gtf_ensure_schema($pdo);
        $uid = $uid ?: null;
        $ahora = gtf_now();
        if ($op === 'fact_ajustes_guardar') {
            $prefijo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($post['num_prefijo'] ?? 'OT')));
            gtf_ajuste_guardar($pdo, 'num_prefijo', mb_substr($prefijo, 0, 10));
            gtf_ajuste_guardar($pdo, 'num_digitos', (string) max(3, min(8, (int) ($post['num_digitos'] ?? 4))));
            foreach (['vista_presupuestos', 'vista_facturas'] as $k) {
                $v = preg_replace('/[^a-z_]/', '', strtolower((string) ($post[$k] ?? '')));
                gtf_ajuste_guardar($pdo, $k, (string) $v);
            }
            return ['ok' => true, 'message' => 'Ajustes guardados. El formato nuevo se aplica a las órdenes que se numeren a partir de ahora.'];
        }

        $orderId = (int) ($post['work_order_id'] ?? 0);
        $o = $pdo->prepare('SELECT * FROM mod_gt_work_orders WHERE id = ?');
        $o->execute([$orderId]);
        $orden = $o->fetch(PDO::FETCH_ASSOC);
        if (!is_array($orden)) {
            return ['ok' => false, 'error' => 'No se encontró la orden.'];
        }
        $reg = gtf_registro($pdo, $orderId);
        try {
            switch ($op) {
                case 'fact_descripcion_guardar':
                    $desc = mb_substr(trim((string) ($post['descripcion'] ?? '')), 0, 6000);
                    if ($desc === '') {
                        return ['ok' => false, 'error' => 'La descripción facturable no puede quedar vacía.'];
                    }
                    $pdo->prepare('UPDATE mod_gt_fact_ordenes SET descripcion = ?, descripcion_user_id = ?, descripcion_at = ?, updated_at = ? WHERE work_order_id = ?')
                        ->execute([$desc, $uid, $ahora, $ahora, $orderId]);
                    gtf_evento($pdo, $orderId, 'note', 'Descripción facturable ' . (trim((string) ($reg['descripcion'] ?? '')) === '' ? 'redactada' : 'editada'), '', $uid);
                    $aviso = (string) ($reg['estado'] ?? '') === 'preparada' ? ' Ya estaba enviada a Finanzas: vuelve a enviarla para actualizar el documento.' : '';
                    return ['ok' => true, 'message' => 'Descripción facturable guardada. El historial técnico no se ha modificado.' . $aviso];

                case 'fact_descripcion_generar':
                    // No guarda: devuelve un borrador para revisar en el formulario.
                    return ['ok' => true, 'message' => 'Borrador generado a partir de las tareas y la mano de obra. Revísalo y guárdalo.', 'borrador' => gtf_descripcion_generada($pdo, $orderId)];

                case 'fact_enviar':
                    if (trim((string) ($reg['descripcion'] ?? '')) === '') {
                        return ['ok' => false, 'error' => 'Guarda primero la descripción facturable.'];
                    }
                    $lineas = gtf_lineas($pdo, $orderId);
                    if ($lineas['lineas'] === []) {
                        return ['ok' => false, 'error' => 'La orden no tiene líneas que facturar (mano de obra, piezas o servicios).'];
                    }
                    require_once __DIR__ . '/commercial_budget.php';
                    $iva = gt_presupuesto_iva_pct($pdo, $orderId);
                    $sync = gt_commercial_budget_sync($pdo, $orderId, (int) $uid, $groupId, $iva);
                    if (($sync['ok'] ?? false) !== true) {
                        return ['ok' => false, 'error' => 'Finanzas no aceptó el documento: ' . (string) ($sync['error'] ?? 'error desconocido') . '.'];
                    }
                    if (!empty($sync['skipped'])) {
                        return ['ok' => false, 'error' => (string) ($sync['message'] ?? 'No se pudo crear el documento en Finanzas.')];
                    }
                    $budgetId = (int) ($sync['budget_id'] ?? 0);
                    $estado = gt_commercial_budget_sync_status($pdo, $orderId, 'accepted', (int) $uid, $groupId);
                    $pdo->prepare('UPDATE mod_gt_fact_ordenes SET estado = ?, crm_budget_id = ?, preparada_at = ?, preparada_user_id = ?, updated_at = ? WHERE work_order_id = ?')
                        ->execute(['preparada', $budgetId ?: null, $ahora, $uid, $ahora, $orderId]);
                    gtf_evento($pdo, $orderId, 'payment', 'Orden enviada a Finanzas para facturar', 'Presupuesto CRM #' . $budgetId . ' · ' . gtv_dinero_fmt($lineas['totales']['total']), $uid);
                    return ['ok' => true, 'message' => 'Enviada a Finanzas: documento #' . $budgetId . ' con ' . count($lineas['lineas']) . ' línea(s) y ' . gtv_dinero_fmt($lineas['totales']['total']) . '. Emite la factura desde Finanzas y registra aquí su número.'
                        . (!empty($sync['locked']) ? ' El documento ya no estaba en borrador y conserva sus líneas anteriores.' : '')
                        . (($estado['ok'] ?? false) ? '' : ' No se pudo marcar como aceptado: hazlo en Finanzas.')];

                case 'fact_registrar':
                    $num = mb_substr(trim((string) ($post['factura_num'] ?? '')), 0, 60);
                    if ($num === '') {
                        return ['ok' => false, 'error' => 'Indica el número de la factura emitida.'];
                    }
                    $fecha = trim((string) ($post['factura_fecha'] ?? '')) !== '' ? date('Y-m-d', strtotime((string) $post['factura_fecha'])) : date('Y-m-d');
                    $pdo->prepare('UPDATE mod_gt_fact_ordenes SET estado = ?, factura_num = ?, factura_fecha = ?, factura_user_id = ?, sin_factura_motivo = NULL, updated_at = ? WHERE work_order_id = ?')
                        ->execute(['facturada', $num, $fecha, $uid, $ahora, $orderId]);
                    gtf_flujo_escribir($pdo, $orderId, $num, $fecha, null);
                    gtf_evento($pdo, $orderId, 'payment', 'Factura registrada', 'Factura ' . $num, $uid);
                    return ['ok' => true, 'message' => 'Factura ' . $num . ' registrada en la orden.'];

                case 'fact_sin_factura':
                    $motivo = mb_substr(trim((string) ($post['motivo'] ?? '')), 0, 255);
                    if ($motivo === '') {
                        return ['ok' => false, 'error' => 'Indica el motivo del cierre sin factura.'];
                    }
                    $pdo->prepare('UPDATE mod_gt_fact_ordenes SET estado = ?, sin_factura_motivo = ?, updated_at = ? WHERE work_order_id = ?')->execute(['sin_factura', $motivo, $ahora, $orderId]);
                    gtf_flujo_escribir($pdo, $orderId, null, null, $motivo);
                    gtf_evento($pdo, $orderId, 'payment', 'Cierre sin factura', $motivo, $uid);
                    return ['ok' => true, 'message' => 'Orden marcada como cerrada sin factura.'];
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtf_accion ' . $op . ': ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo completar la operación.'];
        }
        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}

if (!function_exists('gtv_dinero_fmt')) {
    function gtv_dinero_fmt(float $v): string
    {
        return number_format($v, 2, ',', '.') . ' €';
    }
}
