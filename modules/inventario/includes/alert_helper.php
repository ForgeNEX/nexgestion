<?php
/**
 * Inventario · helpers de alertas de stock.
 *
 * El esquema del módulo se crea/migra ÚNICAMENTE en el paso de instalación/
 * actualización (db/install.*.sql + db/migrate.*.sql). Las pantallas no
 * reparan esquema en tiempo de ejecución.
 */

// ── Primitivas de piel del core (helpers.php del core, cargado por router.php) ──
// Fuera del core (harness de preview) no existen: estos shims reproducen la piel
// legacy de la suite para que las vistas rendericen igual. En producción NO se
// ejecutan: gana la primitiva real (modules/STACK_CORE_UI.md, «Primitivas de piel»).
if (!function_exists('ui_button_classes')) {
    function ui_button_classes(string $variant = 'secondary', string $size = 'md', bool $iconOnly = false): string {
        $base = 'inline-flex items-center gap-1.5 rounded-lg border font-semibold transition-colors';
        $sz = $iconOnly ? ($size === 'sm' ? 'p-1.5' : 'p-2') : ($size === 'sm' ? 'px-3 py-1.5 text-[12.5px]' : 'px-3.5 py-2 text-[13px]');
        $v = match ($variant) {
            'primary' => 'bg-slate-900 text-white hover:bg-slate-700 border-slate-900',
            'danger'  => 'bg-red-600 text-white hover:bg-red-500 border-red-600',
            'ghost'   => 'border-transparent text-secondary hover:bg-slate-100 hover:text-primary',
            default   => 'bg-surface text-primary hover:bg-slate-50 border-slate-300',
        };
        return "$base $sz $v";
    }
}
if (!function_exists('ui_field_classes')) {
    function ui_field_classes(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string {
        if ($variant === 'choice') return 'w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-200';
        $base = 'rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400 transition-shadow disabled:bg-slate-50 disabled:text-slate-400';
        $sz = $size === 'sm' ? 'px-2.5 py-1.5 text-[13px]' : 'px-3 py-2 text-[13px]';
        return $base . ' ' . $sz . ($width === 'auto' ? '' : ' w-full') . ($family === 'mono' ? ' font-mono' : ' font-sans');
    }
}
if (!function_exists('ui_field_label_classes')) {
    function ui_field_label_classes(string $size = 'md'): string {
        return 'block text-[11.5px] font-semibold text-slate-600 normal-case tracking-normal ' . ($size === 'sm' ? 'mb-0.5' : 'mb-1');
    }
}
if (!function_exists('ui_field_help_classes')) {
    function ui_field_help_classes(string $size = 'md'): string {
        return 'text-[11px] text-slate-400 ' . ($size === 'sm' ? 'mt-0.5' : 'mt-1');
    }
}
if (!function_exists('ui_badge_classes')) {
    function ui_badge_classes(string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string {
        $t = match ($tone) {
            'success' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'info'    => 'bg-blue-50 text-blue-700 border-blue-200',
            'warning' => 'bg-amber-50 text-amber-700 border-amber-300',
            'danger'  => 'bg-red-50 text-red-700 border-red-200',
            'special' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            default   => 'bg-slate-100 text-slate-600 border-slate-200',
        };
        $sz = $size === 'xs' ? 'px-1.5 py-0.5 text-[10px]' : 'px-2 py-0.5 text-[11px]';
        return "inline-flex items-center gap-1 rounded-full border font-semibold whitespace-nowrap $sz $t";
    }
}
if (!function_exists('ui_render_badge')) {
    function ui_render_badge(string $label, string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string {
        return '<span class="' . s(ui_badge_classes($tone, $variant, $size)) . '">' . s($label) . '</span>';
    }
}
if (!function_exists('ui_selectable_classes')) {
    function ui_selectable_classes(string $shape = 'chip'): string { return 'ui-selectable ui-selectable--' . preg_replace('/[^a-z]/', '', $shape); }
}
if (!function_exists('ui_selected_attribute')) {
    function ui_selected_attribute(bool $activo, string $modo = 'selected'): string {
        return match ($modo) {
            'pressed' => 'aria-pressed="' . ($activo ? 'true' : 'false') . '"',
            'current' => $activo ? 'aria-current="page"' : '',
            'data'    => $activo ? 'data-selected="1"' : '',
            default   => 'aria-selected="' . ($activo ? 'true' : 'false') . '"',
        };
    }
}

// Numeración de pedidos: mecanismo ÚNICO compartido con el módulo Proveedores
$__provHelper = dirname(__DIR__, 2) . '/proveedores/includes/pedidos_helper.php';
if (is_file($__provHelper)) {
    require_once $__provHelper;
}

/** @deprecated El esquema se gestiona en install/migrate; se conserva como no-op. */
if (!function_exists('inv_ensure_schema')) {
function inv_ensure_schema(PDO $pdo): void
{
    // No-op intencionado: ver db/install.*.sql y db/migrate.*.sql
}
}

/**
 * Genera un número de pedido usando el mecanismo único de Proveedores
 * (mismo formato PED-YYYY-NNNNN y sin colisiones, se origine donde se origine).
 */
if (!function_exists('inv_generar_numero_pedido')) {
function inv_generar_numero_pedido(PDO $pdo): string
{
    if (function_exists('prov_generar_numero_pedido')) {
        return prov_generar_numero_pedido($pdo);
    }
    // Respaldo si el módulo proveedores no estuviera disponible (no debería ocurrir:
    // inventario declara depends_on proveedores)
    $anyo = date('Y');
    return 'PED-' . $anyo . '-' . substr(strtoupper(bin2hex(random_bytes(4))), 0, 6);
}
}

/**
 * Comprueba el stock de un producto y dispara alertas si es necesario.
 * También auto-resuelve alertas activas si el stock vuelve a estar sano.
 */
if (!function_exists('inv_check_y_disparar_alerta')) {
function inv_check_y_disparar_alerta(int $producto_id, PDO $pdo, array $config = []): void
{
    if ($producto_id <= 0) return;

    $notif_interna      = (bool)($config['notificacion_interna']  ?? true);
    $email_activo       = (bool)($config['email_activo']          ?? false);
    $crear_borrador     = (bool)($config['crear_borrador_pedido'] ?? false);
    $email_dest         = $config['email_alertas'] ?? null;

    try {
        $st = $pdo->prepare('SELECT s.stock_actual, s.stock_minimo, s.proveedor_habitual_id, s.stock_maximo,
                                    p.nombre AS prod_nombre, p.codigo AS prod_codigo
                             FROM inv_stock s JOIN prov_productos p ON p.id = s.producto_id
                             WHERE s.producto_id = ?');
        $st->execute([$producto_id]);
        $stock = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return; }

    if (!$stock) return;

    $actual  = (float)$stock['stock_actual'];
    $minimo  = (float)$stock['stock_minimo'];

    // Auto-resolver alertas activas si el stock vuelve a estar por encima del mínimo
    if ($actual > $minimo && $actual > 0) {
        try {
            $pdo->prepare('UPDATE inv_alertas SET resuelta = 1 WHERE producto_id = ? AND resuelta = 0')
                ->execute([$producto_id]);
        } catch (Throwable $e) {}
        return;
    }

    if ($minimo <= 0 && $actual > 0) return;

    $tipo = ($actual <= 0) ? 'agotado' : 'bajo_minimo';

    // No duplicar alerta no resuelta del mismo tipo
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM inv_alertas WHERE producto_id = ? AND tipo = ? AND resuelta = 0');
        $st->execute([$producto_id, $tipo]);
        if ((int)$st->fetchColumn() > 0) return;
    } catch (Throwable $e) { return; }

    $pedido_borrador_id = null;

    // Crear pedido borrador automático si está configurado (regla mín/máx:
    // reponer hasta el máximo configurado, o 2×mínimo si no hay máximo)
    if ($crear_borrador && !empty($stock['proveedor_habitual_id']) && function_exists('prov_pedido_crear_borrador')) {
        try {
            $provId = (int)$stock['proveedor_habitual_id'];
            $stMax  = (float)($stock['stock_maximo'] ?? 0);
            $qty    = $stMax > 0 ? max(0, $stMax - $actual) : max(1, $minimo * 2 - $actual);

            $precio = 0.0;
            try {
                $st2 = $pdo->prepare('SELECT precio_compra FROM prov_proveedor_producto WHERE proveedor_id = ? AND producto_id = ? LIMIT 1');
                $st2->execute([$provId, $producto_id]);
                $precio = (float)($st2->fetchColumn() ?: 0);
            } catch (Throwable $e) {}

            if ($qty > 0) {
                [$pedido_borrador_id, ] = prov_pedido_crear_borrador(
                    $pdo, $provId,
                    [$producto_id => ['cantidad' => $qty, 'precio' => $precio]],
                    'auto',
                    'Reposición automática por stock bajo mínimo.'
                );
            }
        } catch (Throwable $e) { $pedido_borrador_id = null; }
    }

    // Insertar alerta (enlazada al borrador si se generó)
    try {
        $pdo->prepare('INSERT INTO inv_alertas (producto_id, tipo, stock_en_alerta, notificacion_enviada, pedido_borrador_id) VALUES (?,?,?,?,?)')
            ->execute([$producto_id, $tipo, $actual, 0, $pedido_borrador_id]);
    } catch (Throwable $e) { return; }

    // Notificación interna (si el core lo soporta)
    if ($notif_interna) {
        try {
            if (isset($GLOBALS['notificaciones']) && method_exists($GLOBALS['notificaciones'], 'enviar')) {
                $label = ($tipo === 'agotado') ? 'AGOTADO' : 'Bajo mínimo';
                $GLOBALS['notificaciones']->enviar([
                    'tipo'    => 'inventario_alerta',
                    'titulo'  => "[{$label}] {$stock['prod_nombre']}",
                    'cuerpo'  => "Stock actual: {$actual} | Mínimo: {$minimo}",
                    'url'     => 'router.php?view=inventario_alertas',
                ]);
            }
        } catch (Throwable $e) {}
    }

    // Email (si configurado)
    if ($email_activo && $email_dest) {
        try {
            if (isset($GLOBALS['mailer']) && method_exists($GLOBALS['mailer'], 'send')) {
                $label = ($tipo === 'agotado') ? 'AGOTADO' : 'Stock bajo mínimo';
                $GLOBALS['mailer']->send([
                    'to'      => $email_dest,
                    'subject' => "[Inventario] {$label}: {$stock['prod_nombre']}",
                    'body'    => "Producto: {$stock['prod_nombre']} ({$stock['prod_codigo']})\nStock actual: {$actual}\nMínimo: {$minimo}",
                ]);
            }
        } catch (Throwable $e) {}
    }
}
}

/**
 * Carga la configuración de alertas desde inv_module_settings.
 * (ÚNICO almacén de ajustes del inventario: no hay copia en prov_module_settings)
 */
if (!function_exists('inv_get_config')) {
function inv_get_config(PDO $pdo): array
{
    $cfg = [
        'notificacion_interna'  => true,
        'email_activo'          => false,
        'crear_borrador_pedido' => false,
        'email_alertas'         => null,
        'registros_por_pagina'  => 25,
        'vista_por_defecto'     => 'tabla',
    ];
    try {
        $st = $pdo->query('SELECT clave, valor FROM inv_module_settings');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cfg[$row['clave']] = $row['valor'];
        }
        $cfg['notificacion_interna']  = (bool)(int)($cfg['notificacion_interna'] ?? 1);
        $cfg['email_activo']          = (bool)(int)($cfg['email_activo'] ?? 0);
        $cfg['crear_borrador_pedido'] = (bool)(int)($cfg['crear_borrador_pedido'] ?? 0);
        $cfg['registros_por_pagina']  = max(10, (int)($cfg['registros_por_pagina'] ?? 25));
    } catch (Throwable $e) {}
    return $cfg;
}
}
