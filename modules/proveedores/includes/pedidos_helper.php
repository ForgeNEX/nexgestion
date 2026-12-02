<?php
/**
 * NEXGESTION · Proveedores — Helper compartido del ciclo de vida de pedidos
 *
 * ÚNICO punto de la plataforma para:
 *   - Numeración de pedidos (prov_generar_numero_pedido): mismo formato y sin
 *     colisiones lo origine quien lo origine (pantalla de pedidos, alerta de
 *     stock del inventario o sugerencia IA).
 *   - Máquina de estados con transiciones validadas (prov_pedido_cambiar_estado).
 *   - Recepción de mercancía idempotente (prov_pedido_registrar_recepcion):
 *     es el ÚNICO evento que incrementa stock; nunca duplica entradas y
 *     calcula "Parcialmente recibido" automáticamente.
 *
 * Todo el código usa fechas PHP (date()) y SQL portable MySQL/SQLite.
 */

if (!function_exists('prov_generar_numero_pedido')) {

    /** Estados canónicos del pedido: slug => [etiqueta, clases de color]. */
    function prov_pedido_estados(): array {
        return [
            'borrador'   => ['Borrador',              'text-secondary bg-neutral'],
            'enviado'    => ['Enviado',               'text-blue-700 bg-blue-500/10'],
            'confirmado' => ['Confirmado',            'text-indigo-700 bg-indigo-500/10'],
            'parcial'    => ['Parcialmente recibido', 'text-amber-700 bg-amber-500/10'],
            'recibido'   => ['Recibido',              'text-emerald-700 bg-emerald-500/10'],
            'cancelado'  => ['Cancelado',             'text-red-700 bg-red-500/10'],
        ];
    }

    /**
     * Transiciones permitidas MANUALMENTE. 'parcial' y 'recibido' solo se
     * alcanzan a través del flujo de recepción (prov_pedido_registrar_recepcion),
     * nunca a mano, para que el stock siempre quede actualizado.
     */
    function prov_pedido_transiciones_manuales(): array {
        return [
            'borrador'   => ['enviado', 'cancelado'],
            'enviado'    => ['confirmado', 'cancelado'],
            'confirmado' => ['cancelado'],
            'parcial'    => ['cancelado'],
            'recibido'   => [],
            'cancelado'  => [],
        ];
    }

    /** Genera el siguiente número de pedido PED-YYYY-NNNNN (portable y sin colisiones). */
    function prov_generar_numero_pedido(PDO $pdo): string {
        $anyo = date('Y'); // fecha PHP: idéntica en MySQL y SQLite
        $next = 1;
        try {
            $st = $pdo->prepare("SELECT numero_pedido FROM prov_pedidos WHERE numero_pedido LIKE ?");
            $st->execute(["PED-{$anyo}-%"]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $num) {
                if (preg_match('/^PED-' . $anyo . '-(\d+)$/', (string)$num, $m)) {
                    $next = max($next, (int)$m[1] + 1);
                }
            }
        } catch (Throwable $e) {}

        $chk = $pdo->prepare('SELECT COUNT(*) FROM prov_pedidos WHERE numero_pedido = ?');
        for ($i = 0; $i < 10; $i++) {
            $candidato = sprintf('PED-%s-%05d', $anyo, $next + $i);
            try {
                $chk->execute([$candidato]);
                if ((int)$chk->fetchColumn() === 0) return $candidato;
            } catch (Throwable $e) { break; }
        }
        // Último recurso ante concurrencia extrema: sufijo aleatorio único
        return sprintf('PED-%s-%s', $anyo, substr(strtoupper(bin2hex(random_bytes(4))), 0, 6));
    }

    /** ¿Está activo el módulo Inventario? (instalado en disco + tablas operativas) */
    function prov_inventario_activo(PDO $pdo): bool {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cache = false;
        if (function_exists('core_module_active')) {
            $cache = core_module_active('inventario');
            return $cache;
        }
        if (is_file(dirname(__DIR__, 2) . '/inventario/manifest.json')) {
            try {
                $pdo->query('SELECT 1 FROM inv_stock LIMIT 1');
                $cache = true;
            } catch (Throwable $e) { $cache = false; }
        }
        return $cache;
    }

    /** Recalcula el total del pedido a partir de sus líneas. */
    function prov_pedido_recalcular_total(PDO $pdo, int $pedidoId): void {
        $pdo->prepare('UPDATE prov_pedidos SET total = (SELECT COALESCE(SUM(subtotal),0) FROM prov_pedido_lineas WHERE pedido_id = ?), updated_at = ? WHERE id = ?')
            ->execute([$pedidoId, date('Y-m-d H:i:s'), $pedidoId]);
    }

    /** Inserta una entrada en el historial de estados (best effort). */
    function prov_pedido_log_estado(PDO $pdo, int $pedidoId, ?string $anterior, string $nuevo, string $notas = '', ?int $userId = null): void {
        try {
            $pdo->prepare('INSERT INTO prov_pedido_historial_estados (pedido_id, estado_anterior, estado_nuevo, notas, usuario_id, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$pedidoId, $anterior, $nuevo, $notas !== '' ? $notas : null, $userId, date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {}
    }

    /**
     * Cambia el estado de un pedido validando la transición.
     * Devuelve ['ok'=>bool, 'message'|'error'=>string].
     */
    function prov_pedido_cambiar_estado(PDO $pdo, int $pedidoId, string $nuevo, string $notas = '', ?int $userId = null): array {
        $estados = prov_pedido_estados();
        if (!isset($estados[$nuevo])) {
            return ['ok' => false, 'error' => 'Estado no válido.'];
        }

        $st = $pdo->prepare('SELECT estado FROM prov_pedidos WHERE id = ?');
        $st->execute([$pedidoId]);
        $actual = $st->fetchColumn();
        if ($actual === false) return ['ok' => false, 'error' => 'Pedido no encontrado.'];
        $actual = (string)$actual;

        if ($actual === $nuevo) {
            return ['ok' => true, 'message' => 'El pedido ya estaba en estado «' . $estados[$nuevo][0] . '».'];
        }
        if (in_array($nuevo, ['recibido', 'parcial'], true)) {
            return ['ok' => false, 'error' => 'Los estados «Recibido» y «Parcialmente recibido» se calculan automáticamente al registrar la recepción de mercancía. Usa el flujo «Recibir mercancía» para que el stock quede actualizado.'];
        }
        $permitidas = prov_pedido_transiciones_manuales()[$actual] ?? [];
        if (!in_array($nuevo, $permitidas, true)) {
            return ['ok' => false, 'error' => 'Transición no permitida: «' . ($estados[$actual][0] ?? $actual) . '» → «' . $estados[$nuevo][0] . '».'];
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE prov_pedidos SET estado = ?, updated_at = ? WHERE id = ?')
                ->execute([$nuevo, date('Y-m-d H:i:s'), $pedidoId]);
            prov_pedido_log_estado($pdo, $pedidoId, $actual, $nuevo, $notas, $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return ['ok' => false, 'error' => 'Error al cambiar el estado.'];
        }
        return ['ok' => true, 'message' => 'Pedido marcado como «' . $estados[$nuevo][0] . '».'];
    }

    /**
     * ÚNICO camino que incrementa stock: recepción (total o parcial) de un pedido.
     *
     * $recibir = [linea_id => cantidad_a_recibir_ahora]
     *
     * Garantías:
     *  - Idempotente: cada línea se recorta a su cantidad pendiente real dentro
     *    de la transacción; repetir la acción no duplica entradas de stock.
     *  - Crea inv_movimientos tipo 'entrada' vinculados al pedido (si el módulo
     *    Inventario está activo) exactamente una vez por unidad recibida.
     *  - Estado 'parcial'/'recibido' calculado automáticamente de las líneas.
     *  - Auto-resuelve alertas de stock si procede.
     */
    function prov_pedido_registrar_recepcion(PDO $pdo, int $pedidoId, array $recibir, ?int $userId = null): array {
        if ($pedidoId <= 0) return ['ok' => false, 'error' => 'Pedido no válido.'];

        $st = $pdo->prepare('SELECT * FROM prov_pedidos WHERE id = ?');
        $st->execute([$pedidoId]);
        $pedido = $st->fetch(PDO::FETCH_ASSOC);
        if (!$pedido) return ['ok' => false, 'error' => 'Pedido no encontrado.'];
        if (!in_array($pedido['estado'], ['enviado', 'confirmado', 'parcial'], true)) {
            return ['ok' => false, 'error' => 'Solo se puede registrar recepción de pedidos en estado Enviado, Confirmado o Parcialmente recibido.'];
        }

        $invActivo = prov_inventario_activo($pdo);
        $ahora     = date('Y-m-d H:i:s');
        $totalRecibido = 0.0;
        $lineasTocadas = 0;
        $prodsAfectados = [];

        $pdo->beginTransaction();
        try {
            $stL = $pdo->prepare('SELECT * FROM prov_pedido_lineas WHERE id = ? AND pedido_id = ?');
            foreach ($recibir as $lineaId => $cant) {
                $lineaId = (int)$lineaId;
                $cant    = (float)str_replace(',', '.', (string)$cant);
                if ($lineaId <= 0 || $cant <= 0) continue;

                $stL->execute([$lineaId, $pedidoId]);
                $linea = $stL->fetch(PDO::FETCH_ASSOC);
                if (!$linea) continue;

                // Guard de idempotencia: nunca recibir más de lo pendiente.
                $pendiente = max(0.0, (float)$linea['cantidad'] - (float)$linea['cantidad_recibida']);
                $delta = min($cant, $pendiente);
                if ($delta <= 0) continue;

                $pdo->prepare('UPDATE prov_pedido_lineas SET cantidad_recibida = cantidad_recibida + ? WHERE id = ? AND cantidad_recibida + ? <= cantidad + 0.0001')
                    ->execute([$delta, $lineaId, $delta]);

                $lineasTocadas++;
                $totalRecibido += $delta;

                // Entrada de stock (solo líneas vinculadas a producto de catálogo)
                $prodId = (int)($linea['producto_id'] ?? 0);
                if ($invActivo && $prodId > 0) {
                    $upd = $pdo->prepare('UPDATE inv_stock SET stock_actual = stock_actual + ?, updated_at = ? WHERE producto_id = ?');
                    $upd->execute([$delta, $ahora, $prodId]);
                    if ($upd->rowCount() === 0) {
                        $pdo->prepare('INSERT INTO inv_stock (producto_id, stock_actual, stock_minimo, updated_at) VALUES (?,?,0,?)')
                            ->execute([$prodId, $delta, $ahora]);
                    }
                    $stS = $pdo->prepare('SELECT stock_actual FROM inv_stock WHERE producto_id = ?');
                    $stS->execute([$prodId]);
                    $nuevoStock = (float)$stS->fetchColumn();

                    $pdo->prepare('INSERT INTO inv_movimientos (producto_id, tipo, cantidad, stock_resultante, motivo, pedido_id, proveedor_id, user_id, notas, created_at)
                                   VALUES (?,?,?,?,?,?,?,?,?,?)')
                        ->execute([$prodId, 'entrada', $delta, $nuevoStock, 'compra', $pedidoId, (int)$pedido['proveedor_id'], $userId,
                                   'Recepción pedido ' . $pedido['numero_pedido'], $ahora]);
                    $prodsAfectados[] = $prodId;
                }
            }

            // Estado calculado automáticamente desde las líneas
            $stT = $pdo->prepare('SELECT COALESCE(SUM(cantidad),0) pedida, COALESCE(SUM(cantidad_recibida),0) recibida FROM prov_pedido_lineas WHERE pedido_id = ?');
            $stT->execute([$pedidoId]);
            $tot = $stT->fetch(PDO::FETCH_ASSOC) ?: ['pedida' => 0, 'recibida' => 0];
            $completo = (float)$tot['recibida'] >= (float)$tot['pedida'] - 0.0001;

            if ($totalRecibido > 0) {
                $nuevoEstado = $completo ? 'recibido' : 'parcial';
                $pdo->prepare('UPDATE prov_pedidos SET estado = ?, fecha_recepcion = ?, updated_at = ? WHERE id = ?')
                    ->execute([$nuevoEstado, $completo ? $ahora : ($pedido['fecha_recepcion'] ?? null), $ahora, $pedidoId]);
                if ($nuevoEstado !== $pedido['estado']) {
                    prov_pedido_log_estado($pdo, $pedidoId, (string)$pedido['estado'], $nuevoEstado,
                        'Recepción de ' . rtrim(rtrim(number_format($totalRecibido, 2, '.', ''), '0'), '.') . ' unidad(es) en ' . $lineasTocadas . ' línea(s).', $userId);
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return ['ok' => false, 'error' => 'Error al registrar la recepción: ' . $e->getMessage()];
        }

        if ($totalRecibido <= 0) {
            return ['ok' => false, 'error' => 'No había cantidades pendientes que recibir (la recepción ya estaba registrada).'];
        }

        // Revisar alertas de stock de los productos afectados (auto-resolución)
        if ($invActivo && $prodsAfectados) {
            $helper = dirname(__DIR__, 2) . '/inventario/includes/alert_helper.php';
            if (is_file($helper)) {
                require_once $helper;
                if (function_exists('inv_check_y_disparar_alerta') && function_exists('inv_get_config')) {
                    $cfg = inv_get_config($pdo);
                    foreach (array_unique($prodsAfectados) as $pid) {
                        try { inv_check_y_disparar_alerta($pid, $pdo, $cfg); } catch (Throwable $e) {}
                    }
                }
            }
        }

        $estadoFinal = $completo ? 'Recibido' : 'Parcialmente recibido';
        return [
            'ok' => true,
            'message' => 'Recepción registrada: ' . rtrim(rtrim(number_format($totalRecibido, 2, ',', '.'), '0'), ',')
                       . ' unidad(es) en ' . $lineasTocadas . ' línea(s). El pedido queda «' . $estadoFinal . '»'
                       . ($invActivo ? ' y el stock del inventario se ha actualizado.' : '.'),
        ];
    }

    /**
     * Stepper visual del flujo de pedido (píldoras conectadas, iconos Lucide).
     * 'cancelado' se resuelve aparte (badge de estado ya lo cubre en la cabecera).
     */
    function prov_pedido_stepper_html(string $estadoActual): string {
        if ($estadoActual === 'cancelado') return '';
        $flujo = ['borrador' => 0, 'enviado' => 1, 'confirmado' => 2, 'parcial' => 3, 'recibido' => 3];
        $pos = $flujo[$estadoActual] ?? 0;
        $pasos = [
            ['key' => 'borrador',   'label' => 'Borrador',   'icon' => 'file-pen'],
            ['key' => 'enviado',    'label' => 'Enviado',    'icon' => 'send'],
            ['key' => 'confirmado', 'label' => 'Confirmado', 'icon' => 'check'],
            ['key' => 'recibido',   'label' => $estadoActual === 'parcial' ? 'Parcialmente recibido' : 'Recibido', 'icon' => 'package-check'],
        ];
        $html = '<div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3"><div class="flex items-center gap-1">';
        foreach ($pasos as $i => $paso) {
            $done = $i <= $pos;
            $parcial = $i === 3 && $estadoActual === 'parcial';
            if ($i > 0) {
                $html .= '<div class="flex-1 h-0.5 rounded ' . ($i <= $pos ? 'bg-tertiary' : 'bg-secondary/15') . '"></div>';
            }
            $pillClass = $parcial
                ? 'bg-amber-500/10 border-amber-500/30 text-amber-700'
                : ($done ? 'bg-tertiary/10 border-tertiary/30 text-tertiary' : 'bg-neutral border-secondary/15 text-secondary/50');
            $html .= '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border label-mono text-[9px] whitespace-nowrap ' . $pillClass . '">'
                   . '<i data-lucide="' . s($paso['icon']) . '" class="w-3 h-3"></i>' . s($paso['label']) . '</span>';
        }
        $html .= '</div></div>';
        return $html;
    }

    /**
     * Crea un pedido borrador agrupado para un proveedor a partir de líneas
     * [producto_id => [cantidad, precio]] — usado por alertas de stock y
     * sugerencias IA del módulo Inventario. Devuelve [pedido_id, numero].
     */
    function prov_pedido_crear_borrador(PDO $pdo, int $proveedorId, array $lineas, string $origen, string $notas = '', ?int $userId = null): array {
        $numero = prov_generar_numero_pedido($pdo);
        $ahora  = date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO prov_pedidos (proveedor_id, numero_pedido, estado, fecha_pedido, total, moneda, notas, referencia_interna, origen, created_by, created_at, updated_at)
                       VALUES (?,?,?,?,0,?,?,?,?,?,?,?)')
            ->execute([$proveedorId, $numero, 'borrador', $ahora, 'EUR', $notas !== '' ? $notas : null,
                       'inventario:' . $origen, $origen, $userId, $ahora, $ahora]);
        $pedidoId = (int)$pdo->lastInsertId();

        $stL = $pdo->prepare('INSERT INTO prov_pedido_lineas (pedido_id, producto_id, cantidad, precio_unitario, descuento_porcentaje, subtotal, cantidad_recibida) VALUES (?,?,?,?,0,?,0)');
        foreach ($lineas as $prodId => $l) {
            $qty    = max(0.0, (float)$l['cantidad']);
            $precio = max(0.0, (float)($l['precio'] ?? 0));
            if ($qty <= 0) continue;
            $stL->execute([$pedidoId, (int)$prodId, $qty, $precio, $qty * $precio]);
        }
        prov_pedido_recalcular_total($pdo, $pedidoId);
        prov_pedido_log_estado($pdo, $pedidoId, null, 'borrador', 'Borrador generado automáticamente (' . $origen . ').', $userId);
        return [$pedidoId, $numero];
    }
}
