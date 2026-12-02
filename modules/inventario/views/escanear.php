<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/alert_helper.php';
$modo = in_array(trim($_GET['modo'] ?? ''), ['entrada','salida']) ? trim($_GET['modo']) : '';
$sesionId = trim($_GET['sesion'] ?? '') ?: ('scan-' . date('YmdHis') . '-' . substr(md5(uniqid()), 0, 6));
$canEditScanner = !isset($gestor_modulos) || !method_exists($gestor_modulos, 'tienePermiso')
    ? true
    : (bool) $gestor_modulos->tienePermiso('inventario', 'inventario_escanear.editar', (int)($_SESSION['group_id'] ?? 0));

$sesionMovimientos = [];
if ($sesionId) {
    try {
        $st = $pdo->prepare('SELECT m.tipo, p.nombre, m.cantidad, m.stock_resultante, m.created_at FROM inv_movimientos m JOIN prov_productos p ON p.id=m.producto_id WHERE m.sesion_escaneo = ? ORDER BY m.created_at DESC LIMIT 50');
        $st->execute([$sesionId]);
        $sesionMovimientos = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
}

$pedidosActivos = [];
try {
    $st = $pdo->query("SELECT ped.id, ped.numero_pedido, pv.nombre AS prov_nombre FROM prov_pedidos ped JOIN prov_proveedores pv ON pv.id=ped.proveedor_id WHERE ped.estado IN ('enviado','confirmado','parcial') ORDER BY ped.fecha_pedido DESC LIMIT 30");
    $pedidosActivos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Proveedores activos y categorías existentes para el alta rápida de producto
$provActivos = [];
$catalogoCategorias = [];
try {
    $st = $pdo->query("SELECT id, nombre FROM prov_proveedores WHERE estado = 'activo' ORDER BY nombre");
    $provActivos = $st->fetchAll(PDO::FETCH_ASSOC);
    $st = $pdo->query("SELECT DISTINCT categoria FROM prov_productos WHERE categoria IS NOT NULL AND categoria <> '' ORDER BY categoria");
    $catalogoCategorias = $st->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Escáner de Stock';
    $moduleHeroDescription = 'Gestión operativa de Escáner de Stock.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<style>
@keyframes inv-scan-sweep {
  0%   { top: 8%; }
  50%  { top: 88%; }
  100% { top: 8%; }
}
.inv-scan-line { animation: inv-scan-sweep 2s ease-in-out infinite; }
.inv-scan-frame::before,
.inv-scan-frame::after,
.inv-scan-frame > span::before,
.inv-scan-frame > span::after {
  content: '';
  position: absolute;
  width: 20px;
  height: 20px;
  border-color: #10b981;
  border-style: solid;
}
.inv-scan-frame::before  { top: 0; left: 0;  border-width: 3px 0 0 3px; }
.inv-scan-frame::after   { top: 0; right: 0; border-width: 3px 3px 0 0; }
.inv-scan-frame > span::before { bottom: 0; left: 0;  border-width: 0 0 3px 3px; }
.inv-scan-frame > span::after  { bottom: 0; right: 0; border-width: 0 3px 3px 0; }
</style>

<div data-module-root="inventario" id="inv-scan-root"
     data-scan-modo="<?php echo htmlspecialchars($modo, ENT_QUOTES); ?>"
     data-scan-sesion="<?php echo htmlspecialchars($sesionId, ENT_QUOTES); ?>"
     data-scan-can-edit="<?php echo $canEditScanner ? '1' : '0'; ?>"
     class="space-y-5 p-4">

<!-- Header -->
<div class="flex items-center gap-4 flex-wrap">
    <div class="ui-selectable-track flex gap-2 ml-auto flex-wrap">
        <a hx-get="router.php?view=inventario_escanear&modo=entrada&sesion=<?php echo urlencode($sesionId); ?>" hx-target="#main-content"
           <?php echo ui_selected_attribute($modo === 'entrada', 'current'); ?>
           class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex items-center px-4 py-2 rounded-md text-xs font-medium cursor-pointer">
            ↑ Modo ENTRADA
        </a>
        <a hx-get="router.php?view=inventario_escanear&modo=salida&sesion=<?php echo urlencode($sesionId); ?>" hx-target="#main-content"
           <?php echo ui_selected_attribute($modo === 'salida', 'current'); ?>
           class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex items-center px-4 py-2 rounded-md text-xs font-medium cursor-pointer">
            ↓ Modo SALIDA
        </a>
        <a hx-get="router.php?view=inventario_panel" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">← Panel</a>
    </div>
</div>

<?php if (!$modo): ?>
<?php
$coreState = [
    'kind' => 'empty', 'tone' => 'warning', 'region' => 'panel',
    'message' => 'Selecciona el modo de operación antes de escanear.',
    'description' => 'ENTRADA para recibir stock · SALIDA para retirar stock',
    'class' => 'text-center',
];
include __DIR__ . '/../../../views/partials/core_state.php';
?>
<?php else: ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">

<!-- Panel de escaneo (2/3) -->
<div class="lg:col-span-2 space-y-4">

    <!-- Indicador de modo -->
    <div class="rounded-md px-4 py-2 text-center text-sm font-semibold
        <?php echo $modo==='entrada'?'bg-emerald-500/10 border border-emerald-500/20 text-emerald-700':'bg-red-500/10 border border-red-500/20 text-red-700'; ?>">
        <?php echo $modo==='entrada'?'↑ Modo ENTRADA — Recibir stock':'↓ Modo SALIDA — Retirar stock'; ?>
    </div>

    <!-- Guardado automático -->
    <?php if ($canEditScanner): ?><div class="rounded-md border border-secondary/15 bg-surface px-4 py-2.5 flex items-center gap-x-4 gap-y-2 flex-wrap">
        <label class="flex items-center gap-2 cursor-pointer select-none">
            <input type="checkbox" id="inv-scan-auto" class="<?php echo s(ui_field_classes('choice')); ?>">
            <span class="text-xs font-medium text-primary">⚡ Guardado automático al escanear</span>
        </label>
        <div class="flex items-center gap-1.5">
            <label for="inv-scan-auto-qty" class="label-mono text-[10px] text-secondary">Cant./lectura</label>
            <input type="number" id="inv-scan-auto-qty" value="1" min="0.001" step="0.001"
                   class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?> w-20 text-center">
        </div>
        <span class="text-[10px] text-secondary hidden sm:inline">Con el modo activo, cada lectura registra la <?php echo $modo==='entrada'?'entrada':'salida'; ?> al instante y actualiza el stock.</span>
        <button type="button" id="inv-scan-undo" class="hidden ml-auto <?php echo s(ui_button_classes('secondary', 'sm')); ?> whitespace-nowrap">↩ Deshacer último</button>
    </div><?php else: ?><p class="text-xs text-secondary">Modo de consulta: puedes buscar productos y consultar existencias; no tienes permiso para registrar movimientos.</p><?php endif; ?>

    <!-- Último movimiento registrado -->
    <div id="inv-scan-last" class="hidden rounded-md px-4 py-2 text-xs font-medium"></div>

    <!-- Tabs -->
    <div class="rounded-md border border-secondary/15 bg-surface">
        <div class="ui-selectable-track flex border-b border-secondary/10" id="inv-scan-tabs" role="tablist">
            <button type="button" id="inv-scan-tab-usb" role="tab" aria-controls="inv-tab-usb" aria-selected="true" class="core-action inv-scan-tab <?php echo s(ui_selectable_classes('tab')); ?> <?php echo s(ui_button_classes('ghost', 'sm')); ?> text-xs font-medium" data-tab="usb">Lector USB/BT</button>
            <button type="button" id="inv-scan-tab-camara" role="tab" aria-controls="inv-tab-camara" aria-selected="false" class="core-action inv-scan-tab <?php echo s(ui_selectable_classes('tab')); ?> <?php echo s(ui_button_classes('ghost', 'sm')); ?> text-xs font-medium" data-tab="camara">Cámara</button>
            <button type="button" id="inv-scan-tab-manual" role="tab" aria-controls="inv-tab-manual" aria-selected="false" class="core-action inv-scan-tab <?php echo s(ui_selectable_classes('tab')); ?> <?php echo s(ui_button_classes('ghost', 'sm')); ?> text-xs font-medium" data-tab="manual">Manual</button>
        </div>

        <!-- Tab USB/BT -->
        <div class="inv-scan-panel p-4 space-y-3" id="inv-tab-usb" role="tabpanel" aria-labelledby="inv-scan-tab-usb">
            <p class="text-xs text-secondary">El lector USB/Bluetooth envía el código como texto. El campo se mantiene enfocado automáticamente.</p>
            <div class="flex gap-2">
                <input type="text" id="inv-scan-input" placeholder="Código de barras..."
                       class="<?php echo s(ui_field_classes('text')); ?> flex-1 font-mono"
                       autocomplete="off" autofocus>
            <button type="button" id="inv-scan-submit" class="<?php echo s(ui_button_classes('primary')); ?>">Buscar</button>
            </div>
        </div>

        <!-- Tab Cámara -->
        <div class="inv-scan-panel hidden p-4 space-y-3" id="inv-tab-camara" role="tabpanel" aria-labelledby="inv-scan-tab-camara">
            <!-- Selector de cámara + controles -->
            <div class="flex flex-wrap gap-2 items-center">
                <select id="inv-cam-select" class="<?php echo s(ui_field_classes('select', 'sm')); ?> flex-1 min-w-0 hidden">
                    <option value="">Cargando cámaras…</option>
                </select>
                <button type="button" id="inv-cam-start" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> whitespace-nowrap">
                    <i data-core-icon="camera" class="w-4 h-4 mr-1"></i> Activar cámara
                </button>
                <button type="button" id="inv-cam-stop" class="hidden <?php echo s(ui_button_classes('secondary', 'sm')); ?> whitespace-nowrap">
                    <i data-core-icon="square" class="w-4 h-4 mr-1"></i> Detener
                </button>
            </div>

            <p id="inv-cam-status" class="text-xs text-secondary hidden"></p>

            <!-- Vídeo + overlay -->
            <div id="inv-cam-container" class="hidden relative rounded-md overflow-hidden bg-black" style="max-width:480px;">
                <video id="inv-cam-video" class="w-full block" playsinline autoplay muted style="max-height:320px;object-fit:cover;"></video>
                <!-- Overlay oscuro con marco central transparente -->
                <div class="absolute inset-0 pointer-events-none" style="background:rgba(0,0,0,0.45);">
                    <!-- Marco de escaneo centrado -->
                    <div class="inv-scan-frame absolute" style="top:12%;left:12%;right:12%;bottom:12%;">
                        <span></span>
                        <!-- Línea animada -->
                        <div data-ds-accent="success" data-ds-accent-role="indicator" class="inv-scan-line absolute left-0 right-0 h-0.5" style="background-color:var(--ds-accent,currentColor);"></div>
                    </div>
                </div>
                <!-- Estado de escaneo -->
                <div id="inv-cam-scanning-badge" class="hidden absolute bottom-2 left-2 right-2 text-center">
                    <span data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('success', 'solid', 'xs')); ?>">
                        <i data-core-icon="loader-circle" class="w-4 h-4 mr-1 animate-spin"></i> Escaneando…
                    </span>
                </div>
            </div>
        </div>

        <!-- Tab Manual -->
        <div class="inv-scan-panel hidden p-4 space-y-3" id="inv-tab-manual" role="tabpanel" aria-labelledby="inv-scan-tab-manual">
            <p class="text-xs text-secondary">Busca por nombre o código de barras.</p>
            <div class="relative">
                <div class="flex gap-2">
                    <input type="text" id="inv-manual-input" placeholder="Nombre o código del producto..."
                           class="<?php echo s(ui_field_classes('text')); ?> flex-1"
                           autocomplete="off">
                    <button type="button" id="inv-manual-submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> whitespace-nowrap">Buscar</button>
                </div>
                <!-- Autocomplete dropdown -->
                <div id="inv-manual-results" class="hidden absolute left-0 right-0 top-full mt-1 rounded-md border border-secondary/20 bg-surface shadow-lg z-20 max-h-60 overflow-y-auto"></div>
            </div>
        </div>
    </div>

    <!-- Tarjeta confirmación -->
    <div id="inv-scan-confirm" class="hidden rounded-md border border-secondary/15 bg-surface p-4 space-y-4" aria-live="polite">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p id="inv-scan-prod-nombre" class="font-semibold text-primary text-base leading-tight"></p>
                <p class="label-mono text-[10px] text-secondary mt-1">
                    Código: <span id="inv-scan-prod-codigo" class="text-primary"></span>
                    · Cat: <span id="inv-scan-prod-cat"></span>
                    · UM: <span id="inv-scan-prod-um"></span>
                </p>
                <p class="text-xs text-secondary mt-0.5">
                    Proveedor: <span id="inv-scan-prod-prov" class="text-primary font-medium"></span>
                    · Coste: <span id="inv-scan-prod-precio" class="text-primary font-medium"></span>
                </p>
            </div>
            <div class="text-right shrink-0">
                <p class="label-mono text-[10px] text-secondary">Stock actual</p>
                <p id="inv-scan-prod-stock" class="text-3xl font-display font-bold text-primary"></p>
                <p class="label-mono text-[10px] text-secondary mt-0.5">Mín: <span id="inv-scan-prod-min"></span></p>
                <span id="inv-scan-prod-badge" data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge" class="hidden <?php echo s(ui_badge_classes('warning', 'soft', 'xs')); ?> mt-1">Sin stock iniciado</span>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div>
                <?php if ($canEditScanner): ?><label for="inv-scan-qty" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Cantidad *</label>
                <input type="number" id="inv-scan-qty" value="1" min="0.001" step="0.001"
                       class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?> text-center text-xl font-bold py-2">
                <?php else: ?><span class="text-xs text-secondary">Consulta de existencias (solo lectura)</span><?php endif; ?>
            </div>
            <?php if ($canEditScanner && $modo === 'entrada' && !empty($pedidosActivos)): ?>
            <div>
                <label for="inv-scan-pedido" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Vincular pedido (opcional)</label>
                <select id="inv-scan-pedido" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                    <option value="">Sin vincular</option>
                    <?php foreach ($pedidosActivos as $ped): ?>
                    <option value="<?php echo (int)$ped['id']; ?>"><?php echo htmlspecialchars($ped['numero_pedido'] . ' — ' . $ped['prov_nombre'], ENT_QUOTES); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($canEditScanner): ?><div class="flex gap-2">
            <button id="inv-scan-confirmar" class="core-action flex-1 <?php echo s(ui_button_classes('primary')); ?>">
                Confirmar <?php echo $modo==='entrada'?'entrada':'salida'; ?>
            </button>
            <button type="button" id="inv-scan-cancelar" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cancelar</button>
        </div><?php endif; ?>
        <input type="hidden" id="inv-scan-prod-id">
    </div>

    <!-- No encontrado → alta rápida sin salir del escáner -->
    <div id="inv-scan-not-found" class="hidden flex items-center justify-between gap-3 flex-wrap">
        <p data-ds-component="state" data-ds-accent="warning" role="status" id="inv-scan-not-found-msg" class="core-state core-state--no_results core-state--inline">Producto no encontrado.</p>
        <?php if ($canEditScanner): ?><button id="inv-scan-btn-nuevo" type="button"
                class="<?php echo s(ui_button_classes('primary', 'sm')); ?> whitespace-nowrap">➕ Crear producto con este código</button><?php endif; ?>
    </div>

    <!-- Popup: alta rápida de producto escaneado -->
    <?php if ($canEditScanner): ?><div id="inv-modal-nuevo-prod" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" data-core-pines-modal-dismissible="false" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="inv-np-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header">
            <div class="flex items-center justify-between">
                <h3 id="inv-np-title" class="font-semibold text-primary text-sm">➕ Nuevo producto escaneado</h3>
                <button type="button" id="inv-np-cerrar" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">&times;</button>
            </div>
        </header><form id="inv-form-nuevo-prod" class="core-pines-modal__form">
            <div class="core-pines-modal__body space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="inv-np-codigo" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Código de barras *</label>
                        <input type="text" name="codigo" id="inv-np-codigo" required maxlength="64"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'block', 'mono'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label for="inv-np-nombre" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                        <input type="text" name="nombre" id="inv-np-nombre" required maxlength="200"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label for="inv-np-categoria" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Categoría</label>
                        <input type="text" name="categoria" id="inv-np-categoria" list="inv-np-cats" maxlength="100"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                        <datalist id="inv-np-cats">
                            <?php foreach ($catalogoCategorias as $__c): ?><option value="<?php echo htmlspecialchars($__c, ENT_QUOTES); ?>"></option><?php endforeach; ?>
                        </datalist>
                    </div>
                    <div>
                        <label for="inv-np-unidad" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Unidad de medida</label>
                        <input type="text" name="unidad_medida" id="inv-np-unidad" placeholder="ud, kg, caja..." maxlength="30"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                    </div>
                </div>
                <div>
                    <label for="inv-np-descripcion" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Descripción</label>
                    <textarea name="descripcion" id="inv-np-descripcion" rows="2" class="<?php echo s(ui_field_classes('textarea', 'sm')); ?> resize-none"></textarea>
                </div>
                <div class="pt-2 border-t border-secondary/10">
                    <p class="label-mono text-[10px] text-secondary mb-2">Proveedor (módulo Proveedores)</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="inv-np-proveedor" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Proveedor</label>
                            <select name="proveedor_id" id="inv-np-proveedor" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                <option value="0">— Sin proveedor (solo catálogo) —</option>
                                <?php foreach ($provActivos as $__pv): ?>
                                <option value="<?php echo (int)$__pv['id']; ?>"><?php echo htmlspecialchars($__pv['nombre'], ENT_QUOTES); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="inv-np-precio" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Precio compra €</label>
                            <input type="number" name="precio_compra" id="inv-np-precio" step="0.0001" min="0" placeholder="0,00"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                        </div>
                    </div>
                </div>
                <div class="pt-2 border-t border-secondary/10">
                    <p class="label-mono text-[10px] text-secondary mb-2">Stock (para alertas de reposición)</p>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="inv-np-stock-min" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Stock mínimo</label>
                            <input type="number" name="stock_minimo" id="inv-np-stock-min" step="0.001" min="0" placeholder="Opcional"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                        </div>
                        <div>
                            <label for="inv-np-stock-max" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Stock máximo</label>
                            <input type="number" name="stock_maximo" id="inv-np-stock-max" step="0.001" min="0" placeholder="Opcional"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                        </div>
                    </div>
                </div>
            </div>
                <div class="core-pines-modal__footer flex gap-2 justify-end">
                    <button type="button" id="inv-np-cancelar" data-core-pines-modal-close="1" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> core-pines-modal__primary-action">Guardar y continuar escaneando</button>
                </div>
        </form></section></div>
    </div><?php endif; ?>

</div>

<!-- Panel sesión (1/3) -->
<div class="space-y-3">
    <div class="rounded-md border border-secondary/15 bg-surface p-3">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em] mb-3">
            Resumen de sesión
            <span id="inv-session-count" class="ml-1 text-primary font-medium">(<?php echo count($sesionMovimientos); ?>)</span>
        </p>
        <div id="inv-session-list" class="space-y-1.5 max-h-96 overflow-y-auto">
            <?php if (empty($sesionMovimientos)): ?>
            <p class="text-xs text-secondary italic text-center py-4" id="inv-session-empty">Sin movimientos en esta sesión.</p>
            <?php else: ?>
            <?php foreach ($sesionMovimientos as $sm): ?>
            <div class="flex items-center gap-2 text-xs">
                <?php $smTone = $sm['tipo'] === 'entrada' ? 'success' : 'danger'; ?>
                <span data-ds-component="badge" data-ds-accent="<?php echo s($smTone); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($smTone, 'soft', 'xs')); ?>">
                    <?php echo $sm['tipo']==='entrada'?'↑':'↓'; ?>
                </span>
                <span class="flex-1 text-primary truncate"><?php echo htmlspecialchars(mb_substr($sm['nombre'],0,28), ENT_QUOTES); ?></span>
                <span class="font-medium <?php echo $sm['tipo']==='entrada'?'text-emerald-700':'text-red-700'; ?>">
                    <?php echo ($sm['tipo']==='entrada'?'+':'-') . number_format((float)$sm['cantidad'],2,',','.'); ?>
                </span>
                <span class="text-secondary label-mono text-[9px]">→ <?php echo number_format((float)$sm['stock_resultante'],2,',','.'); ?></span>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div class="mt-3 pt-2 border-t border-secondary/10">
            <p class="text-xs text-secondary">
                Total: <strong class="text-primary" id="inv-session-total"><?php echo count($sesionMovimientos); ?> movimiento(s)</strong>
            </p>
        </div>
    </div>
</div>

</div>
<?php endif; ?>
</div>

<script data-fragment-script="inv-escanear">
(function () {
    const root = document.getElementById('inv-scan-root');
    if (!root) return;
    const modalRoot = root.querySelector('#inv-modal-nuevo-prod');
    const NS = {
        codeReader: null, lastScanned: '', lastScannedAt: 0,
        currentProd: null, lastMov: null, manualTimer: null
    };

    const $id = (i) => root.querySelector('#' + CSS.escape(i)) || modalRoot?.querySelector('#' + CSS.escape(i)) || (modalRoot?.id === i ? modalRoot : null);
    const ctx = () => {
        return {
            modo: root.dataset.scanModo || '',
            sesion: root.dataset.scanSesion || '',
            canEdit: root.dataset.scanCanEdit === '1'
        };
    };
    const ACTION_URL = (a) => 'router.php?view=inventario_escanear&action=' + a;
    const badgeClasses = {
        success: <?php echo json_encode(ui_badge_classes('success', 'soft', 'xs')); ?>,
        danger: <?php echo json_encode(ui_badge_classes('danger', 'soft', 'xs')); ?>
    };
    const buttonPrimarySm = <?php echo json_encode(ui_button_classes('primary', 'sm')); ?>;
    const buttonSecondarySm = <?php echo json_encode(ui_button_classes('secondary', 'sm')); ?>;

    // ── Feedback sonoro/háptico ───────────────────────────────────────────────
    function beep(freq = 880, ms = 120, vol = 0.25) {
        try {
            const ctxA = new (window.AudioContext || window.webkitAudioContext)();
            const osc  = ctxA.createOscillator();
            const gain = ctxA.createGain();
            osc.connect(gain); gain.connect(ctxA.destination);
            osc.frequency.value = freq; osc.type = 'sine';
            gain.gain.setValueAtTime(vol, ctxA.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctxA.currentTime + ms / 1000);
            osc.start(ctxA.currentTime); osc.stop(ctxA.currentTime + ms / 1000);
        } catch (_) {}
    }
    function vibrate(pattern) { try { navigator.vibrate && navigator.vibrate(pattern); } catch (_) {} }

    // ── UI helpers ────────────────────────────────────────────────────────────
    function setStatus(msg) {
        const el = $id('inv-cam-status');
        if (el) { el.textContent = msg; el.classList.toggle('hidden', !msg); }
    }
    function showNotFound(msg, code) {
        NS.lastCode = code || '';
        const nm = $id('inv-scan-not-found-msg');
        if (nm) nm.textContent = msg || 'Producto no encontrado.';
        const btnNuevo = $id('inv-scan-btn-nuevo');
        if (btnNuevo) btnNuevo.classList.toggle('hidden', !NS.lastCode);
        $id('inv-scan-not-found')?.classList.remove('hidden');
        $id('inv-scan-confirm')?.classList.add('hidden');
        NS.currentProd = null;
    }
    function showLast(ok, html) {
        const el = $id('inv-scan-last'); if (!el) return;
        const tone = ok ? 'success' : 'danger';
        el.className = badgeClasses[tone];
        el.dataset.dsComponent = 'badge';
        el.dataset.dsAccent = tone;
        el.dataset.dsAccentRole = 'badge';
        el.setAttribute('role', 'status');
        el.textContent = html.replace(/<[^>]*>/g, '');
        el.classList.remove('hidden');
    }
    function esc(t) { return String(t ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }
    function fmt(n) { return parseFloat(n || 0).toLocaleString('es', {minimumFractionDigits:2, maximumFractionDigits:2}); }
    function autoOn()  { return !!$id('inv-scan-auto')?.checked; }
    function autoQty() { const v = parseFloat($id('inv-scan-auto-qty')?.value); return (v > 0) ? v : 1; }
    function refocusScanner() {
        const activeTab = root.querySelector('.inv-scan-tab[aria-selected="true"]');
        if (!activeTab || activeTab.dataset.tab === 'usb') {
            const inp = $id('inv-scan-input');
            if (inp) { inp.value = ''; inp.focus(); }
        }
    }

    // ── Lookup ────────────────────────────────────────────────────────────────
    // origin: 'scanner' (USB/cámara → respeta guardado automático) | 'manual'
    function lookupBarcode(code, origin) {
        const c = ctx();
        if (!String(code).trim() || !c.modo) return;
        $id('inv-scan-not-found')?.classList.add('hidden');
        fetch(ACTION_URL('scan_lookup') + '&barcode=' + encodeURIComponent(String(code).trim()))
            .then(r => r.json())
            .then(d => {
                if (d.ok && d.producto) {
                    if (origin === 'scanner' && autoOn()) {
                        registrarMovimiento(d.producto, autoQty(), { auto: true });
                    } else {
                        beep(880, 120);
                        vibrate(40);
                        showConfirm(d.producto);
                    }
                } else {
                    beep(260, 300, 0.15);
                    vibrate([60, 60, 60]);
                    showNotFound(d.error || 'Código no encontrado: ' + code, String(code).trim());
                }
            })
            .catch(() => showNotFound('Error de red al buscar el producto.'));
    }

    function showConfirm(prod) {
        NS.currentProd = prod;
        const prodId = $id('inv-scan-prod-id'); if (prodId) prodId.value = prod.id;
        const textFields = {
            'inv-scan-prod-nombre': prod.nombre || '—',
            'inv-scan-prod-codigo': prod.codigo || '—',
            'inv-scan-prod-cat': prod.categoria || '—',
            'inv-scan-prod-um': prod.unidad_medida || '—',
            'inv-scan-prod-prov': prod.proveedor_nombre || '—'
        };
        Object.entries(textFields).forEach(([id, value]) => { const el = $id(id); if (el) el.textContent = value; });
        const precio = parseFloat(prod.precio_coste);
        const precioEl = $id('inv-scan-prod-precio'); if (precioEl) precioEl.textContent = isNaN(precio) ? '—' : precio.toFixed(2) + ' €';
        const stockEl = $id('inv-scan-prod-stock'); if (stockEl) stockEl.textContent = parseFloat(prod.stock_actual || 0).toFixed(2);
        const minEl = $id('inv-scan-prod-min'); if (minEl) minEl.textContent = parseFloat(prod.stock_minimo || 0).toFixed(2);
        const badge = $id('inv-scan-prod-badge');
        if (badge) badge.classList.toggle('hidden', !prod.sin_stock || prod.sin_stock == 0);
        $id('inv-scan-confirm')?.classList.remove('hidden');
        $id('inv-scan-not-found')?.classList.add('hidden');
        const qty = $id('inv-scan-qty');
        if (qty) { qty.value = '1'; qty.focus(); qty.select(); }
    }

    // ── Lista de sesión (sin recargar) ────────────────────────────────────────
    function addToSessionList(tipo, nombre, cantidad, stockNuevo) {
        const empty = $id('inv-session-empty');
        if (empty) empty.remove();
        const list = $id('inv-session-list');
        if (list) {
            const entry   = document.createElement('div');
            entry.className = 'flex items-center gap-2 text-xs';
            const tone = tipo === 'entrada' ? 'success' : 'danger';
            const nomCorto = String(nombre).length > 28 ? String(nombre).slice(0, 28) + '…' : String(nombre);
            entry.innerHTML =
                '<span data-ds-component="badge" data-ds-accent="' + tone + '" data-ds-accent-role="badge" class="' + badgeClasses[tone] + '">' + (tipo === 'entrada' ? '↑' : '↓') + '</span>' +
                '<span class="flex-1 text-primary truncate">' + esc(nomCorto) + '</span>' +
                '<span class="font-medium">' + (tipo === 'entrada' ? '+' : '-') + fmt(cantidad) + '</span>' +
                '<span class="text-secondary label-mono text-[9px]">→ ' + fmt(stockNuevo) + '</span>';
            list.prepend(entry);
        }
        const countEl = $id('inv-session-count');
        const n = (parseInt((countEl?.textContent || '').replace(/\D/g, ''), 10) || 0) + 1;
        if (countEl) countEl.textContent = '(' + n + ')';
        const totalEl = $id('inv-session-total');
        if (totalEl) totalEl.textContent = n + ' movimiento(s)';
    }

    // ── Registro de movimiento (manual y automático) ─────────────────────────
    function registrarMovimiento(prod, qty, opts = {}) {
        const c = ctx();
        if (!c.canEdit || !prod || !c.modo || !qty || qty <= 0) return;
        const tipo = opts.tipo || c.modo;
        const btn  = $id('inv-scan-confirmar');
        if (btn && !opts.auto) { btn.disabled = true; btn.textContent = 'Registrando…'; }

        const body = new URLSearchParams({
            producto_id:    prod.id,
            tipo:           tipo,
            cantidad:       qty,
            sesion_escaneo: c.sesion,
            pedido_id:      $id('inv-scan-pedido')?.value || '',
            notas:          opts.notas || ''
        });

        fetch(ACTION_URL('scan_movimiento'), { method: 'POST', body })
            .then(r => r.json())
            .then(d => {
                if (btn) { btn.disabled = false; btn.textContent = 'Confirmar ' + c.modo; }
                if (d.ok) {
                    beep(660, 80); setTimeout(() => beep(880, 120), 90);
                    vibrate(60);
                    addToSessionList(tipo, prod.nombre, qty, d.stock_nuevo ?? 0);
                    if (!opts.esDeshacer) {
                        NS.lastMov = { producto: prod, tipo: tipo, cantidad: qty };
                        $id('inv-scan-undo')?.classList.remove('hidden');
                    showLast(true,
                            (tipo === 'entrada' ? '↑ Entrada' : '↓ Salida') + ' registrada: ' +
                            prod.nombre + ' ' + (tipo === 'entrada' ? '+' : '-') + fmt(qty) +
                            ' · Stock actual: ' + fmt(d.stock_nuevo ?? 0));
                    } else {
                        NS.lastMov = null;
                        $id('inv-scan-undo')?.classList.add('hidden');
                        showLast(true, '↩ Último movimiento deshecho. Stock restaurado: ' + fmt(d.stock_nuevo ?? 0));
                    }
                    // Si la tarjeta de confirmación muestra este producto, sincroniza el stock
                    if (NS.currentProd && String(NS.currentProd.id) === String(prod.id)) {
                        $id('inv-scan-prod-stock').textContent = parseFloat(d.stock_nuevo ?? 0).toFixed(2);
                    }
                    if (!opts.auto) {
                        $id('inv-scan-confirm')?.classList.add('hidden');
                        NS.currentProd = null;
                    }
                    refocusScanner();
                } else {
                    beep(260, 300, 0.15);
                    vibrate([60, 60, 60]);
                    showLast(false, '⚠ ' + (d.error || 'Error desconocido'));
                }
            })
            .catch(() => {
                if (btn) { btn.disabled = false; btn.textContent = 'Confirmar ' + c.modo; }
                showLast(false, '⚠ Error de red al registrar el movimiento.');
            });
    }

    // ── Alta rápida de producto escaneado ─────────────────────────────────────
    function abrirNuevoProducto() {
        const form = $id('inv-form-nuevo-prod');
        if (!form) return;
        form.reset();
        $id('inv-np-codigo').value = NS.lastCode || '';
        const modal = $id('inv-modal-nuevo-prod');
        if (modal && window.CorePines?.openModal) window.CorePines.openModal(modal, { initialFocus: '[name="codigo"]' });
        $id('inv-scan-not-found')?.classList.add('hidden');
        setTimeout(() => $id('inv-np-nombre')?.focus(), 50);
    }
    function cerrarNuevoProducto() {
        const modal = $id('inv-modal-nuevo-prod');
        if (modal && window.CorePines?.closeModal) window.CorePines.closeModal(modal);
        refocusScanner();
    }
    function guardarNuevoProducto(form) {
        if (!ctx().canEdit) return;
        const btn = form.querySelector('button[type="submit"]');
        if (btn) { btn.disabled = true; btn.textContent = 'Guardando…'; }
        fetch(ACTION_URL('scan_producto_create'), { method: 'POST', body: new FormData(form) })
            .then(r => r.json())
            .then(d => {
                if (btn) { btn.disabled = false; btn.textContent = 'Guardar y continuar escaneando'; }
                if (d.ok && d.producto) {
                    cerrarNuevoProducto();
                    beep(660, 80); setTimeout(() => beep(880, 120), 90);
                    vibrate(60);
                    showLast(true, '✓ Producto ' + d.producto.nombre + ' creado en el catálogo' +
                        (d.producto.proveedor_nombre ? ' y enlazado a ' + d.producto.proveedor_nombre : '') +
                        '. Indica la cantidad para registrar el primer movimiento.');
                    // Primer movimiento siempre con confirmación (aunque el auto-guardado esté activo)
                    showConfirm(d.producto);
                } else {
                    showLast(false, '⚠ ' + (d.error || 'No se pudo crear el producto.'));
                }
            })
            .catch(() => {
                if (btn) { btn.disabled = false; btn.textContent = 'Guardar y continuar escaneando'; }
                showLast(false, '⚠ Error de red al crear el producto.');
            });
    }

    function undoLast() {
        const mov = NS.lastMov;
        if (!mov) return;
        const inverso = mov.tipo === 'entrada' ? 'salida' : 'entrada';
        registrarMovimiento(mov.producto, mov.cantidad, {
            tipo: inverso, auto: true, esDeshacer: true, notas: 'Deshacer último escaneo'
        });
    }

    // ── Búsqueda manual / autocomplete ────────────────────────────────────────
    function runManualSearch(q) {
        const manualResults = $id('inv-manual-results');
        if (!q || q.length < 2) { manualResults?.classList.add('hidden'); return; }
        fetch(ACTION_URL('scan_lookup') + '&search=' + encodeURIComponent(q))
            .then(r => r.json())
            .then(d => {
                if (!manualResults) return;
                if (d.ok && d.lista && d.lista.length) {
                    const options = d.lista.map((product) => {
                        const option = document.createElement('button');
                        option.type = 'button';
                        option.dataset.scanPick = '';
                        option.dataset.code = product.codigo || '';
                        option.dataset.pid = String(product.id || '');
                        option.className = buttonSecondarySm + ' w-full justify-start text-left border-0 border-b border-secondary/10 last:border-0';
                        const name = document.createElement('span');
                        name.className = 'flex-1 font-medium text-primary truncate';
                        name.textContent = product.nombre || '—';
                        const code = document.createElement('span');
                        code.className = 'label-mono text-secondary';
                        code.textContent = product.codigo || '';
                        option.append(name, code);
                        return option;
                    });
                    manualResults.replaceChildren(...options);
                } else {
                    const empty = document.createElement('p');
                    empty.className = 'px-3 py-2 text-xs text-secondary italic';
                    empty.textContent = 'Sin resultados.';
                    manualResults.replaceChildren(empty);
                }
                manualResults.classList.remove('hidden');
            })
            .catch(() => {});
    }

    // ── Cámara (ZXing con fallback a CDN) ─────────────────────────────────────
    function loadZXing() {
        const sources = [
            '<?php echo s(app_path('assets/vendor/zxing/index.min.js?v=1')); ?>',
            'https://cdn.jsdelivr.net/npm/@zxing/library@0.21.3/umd/index.min.js',
            'https://unpkg.com/@zxing/library@0.21.3/umd/index.min.js'
        ];
        return new Promise((resolve, reject) => {
            if (window.ZXing) { resolve(window.ZXing); return; }
            const tryLoad = (i) => {
                if (i >= sources.length) { reject(new Error('No se pudo cargar la librería de escaneo (ZXing).')); return; }
                const s = document.createElement('script');
                s.src = sources[i];
                s.onload  = () => window.ZXing ? resolve(window.ZXing) : tryLoad(i + 1);
                s.onerror = () => tryLoad(i + 1);
                document.head.appendChild(s);
            };
            tryLoad(0);
        });
    }

    function stopCamera() {
        if (NS.codeReader) { try { NS.codeReader.reset(); } catch (_) {} NS.codeReader = null; }
        $id('inv-cam-container')?.classList.add('hidden');
        $id('inv-cam-stop')?.classList.add('hidden');
        $id('inv-cam-start')?.classList.remove('hidden');
        $id('inv-cam-scanning-badge')?.classList.add('hidden');
    }

    function showCamError(msg) {
        const el = $id('inv-cam-status');
        if (el) { el.textContent = '⚠ ' + msg; el.classList.remove('hidden'); }
    }
    function detectBrowser() {
        const ua = navigator.userAgent;
        if (/Edg\//.test(ua))     return 'edge';
        if (/Chrome\//.test(ua))  return 'chrome';
        if (/Firefox\//.test(ua)) return 'firefox';
        if (/Safari\//.test(ua))  return 'safari';
        return 'otro';
    }
    function showPermissionDeniedHelp() {
        const el = $id('inv-cam-status');
        if (!el) return;
        const pasos = {
            chrome:  'Haz clic en el <b>icono del candado</b> 🔒 junto a la URL → <b>Configuración del sitio</b> → en <b>Cámara</b> selecciona <b>Permitir</b> → recarga la página.',
            edge:    'Haz clic en el <b>icono del candado</b> 🔒 junto a la URL → <b>Permisos para este sitio</b> → en <b>Cámara</b> selecciona <b>Permitir</b> → recarga la página.',
            firefox: 'Haz clic en el <b>icono del candado</b> 🔒 junto a la URL → <b>Más información</b> → pestaña <b>Permisos</b> → desmarca <b>Usar predeterminados</b> en "Usar la cámara" y selecciona <b>Permitir</b> → recarga la página.',
            safari:  'Menú <b>Safari</b> → <b>Ajustes</b> → <b>Sitios web</b> → <b>Cámara</b> → busca este sitio y selecciona <b>Permitir</b> → recarga la página.',
            otro:    'Abre la configuración del sitio en tu navegador y permite el acceso a la cámara para este dominio, luego recarga la página.'
        };
        el.innerHTML =
            '<div data-core-state="1" data-core-state-kind="error" data-core-state-region="inline" data-ds-component="state" data-ds-accent="danger" role="alert" aria-live="assertive" class="core-state core-state--error core-state--inline space-y-2">' +
              '<div class="core-state__title">⚠ Permiso de cámara bloqueado en el navegador</div>' +
              '<div class="core-state__message">Este sitio está en la lista de bloqueados: el navegador no volverá a mostrar el diálogo hasta desbloquearlo. Para habilitarlo:</div>' +
              '<div class="core-state__description">' + pasos[detectBrowser()] + '</div>' +
              '<div class="core-state__description">Alternativa (Chrome/Edge): escribe <b>chrome://settings/content/camera</b> en la barra de direcciones, busca este sitio en <b>Bloqueados</b> y elimínalo o pásalo a Permitir.</div>' +
              '<div class="core-state__message">✅ En cuanto pulses <b>Permitir</b> en el candado, la cámara se encenderá sola — no hace falta recargar.</div>' +
              '<div class="flex gap-2 pt-1 flex-wrap">' +
              '<button type="button" data-scan-action="reload" class="' + buttonPrimarySm + '">Recargar página</button>' +
                '<button type="button" data-scan-action="retry" class="' + buttonSecondarySm + '">Reintentar</button>' +
                '<button type="button" data-scan-action="diagnose" class="' + buttonSecondarySm + '">🔍 Diagnóstico</button>' +
              '</div>' +
            '</div>';
        el.classList.remove('hidden');
    }
    // Diagnóstico — imprime el estado real para identificar la causa raíz
    async function invCamDiag() {
        const el = $id('inv-cam-status');
        if (!el) return;
        const lines = [];
        lines.push('URL: ' + location.href);
        lines.push('Protocolo: ' + location.protocol + ' (HTTPS requerido)');
        lines.push('Host: ' + location.hostname);
        lines.push('SecureContext: ' + window.isSecureContext);
        lines.push('En iframe: ' + (window.self !== window.top ? 'SÍ ⚠' : 'no'));
        if (window.self !== window.top) {
            try {
                const fe = window.frameElement;
                if (fe) lines.push('iframe allow: "' + (fe.getAttribute('allow') || '(vacío)') + '"');
                else    lines.push('iframe allow: (no accesible — iframe cross-origin)');
            } catch(_) { lines.push('iframe allow: (no accesible)'); }
            try {
                const fp = document.featurePolicy || document.permissionsPolicy;
                if (fp && fp.allowsFeature) lines.push('allowsFeature("camera"): ' + fp.allowsFeature('camera'));
            } catch(_) {}
        }
        lines.push('mediaDevices: ' + (navigator.mediaDevices ? 'sí' : 'NO ⚠'));
        lines.push('getUserMedia: ' + (navigator.mediaDevices?.getUserMedia ? 'sí' : 'NO ⚠'));
        try {
            if (navigator.permissions?.query) {
                const p = await navigator.permissions.query({ name: 'camera' });
                lines.push('permissions.camera: ' + p.state);
            } else { lines.push('permissions API: no soportada'); }
        } catch(e) { lines.push('permissions.camera: error (' + e.message + ')'); }
        try {
            const devs = await navigator.mediaDevices.enumerateDevices();
            const cams = devs.filter(d => d.kind === 'videoinput');
            lines.push('Cámaras detectadas: ' + cams.length);
            cams.forEach((c, i) => lines.push('  ' + (i+1) + '. ' + (c.label || '(label vacío — sin permiso)') + ' [' + c.deviceId.slice(0,8) + '…]'));
        } catch(e) { lines.push('enumerateDevices: error (' + e.message + ')'); }
        try {
            const s = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            s.getTracks().forEach(t => t.stop());
            lines.push('getUserMedia({video:true}): ✓ FUNCIONA');
        } catch(e) {
            lines.push('getUserMedia({video:true}): ✗ ' + e.name + ' — ' + (e.message || ''));
        }
        const report = document.createElement('pre');
        report.className = 'text-[10px] bg-neutral p-3 rounded-md overflow-auto whitespace-pre-wrap';
        report.style.maxHeight = '300px';
        report.textContent = lines.join('\n');
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.dataset.scanAction = 'retry';
        retry.className = 'mt-2 ' + buttonPrimarySm;
        retry.textContent = 'Reintentar cámara';
        el.replaceChildren(report, retry);
        el.classList.remove('hidden');
    };

    async function populateCameraSelect(ZXing) {
        const sel = $id('inv-cam-select');
        if (!sel) return undefined;
        try {
            const tmp  = new ZXing.BrowserMultiFormatReader();
            const devs = await tmp.listVideoInputDevices();
            tmp.reset();
            if (devs.length === 0) return undefined;
            // Preferir cámara trasera (móvil); en portátiles suele haber solo una
            const back = devs.find(d => /back|rear|environment|trasera|posterior/i.test(d.label));
            const preferred = back || devs[0];
            sel.innerHTML = devs.map((d, i) =>
                '<option value="' + d.deviceId + '"' + (d.deviceId === preferred.deviceId ? ' selected' : '') + '>' +
                esc(d.label || 'Cámara ' + (i + 1)) + '</option>').join('');
            sel.classList.remove('hidden');
            return preferred.deviceId;
        } catch (e) { return undefined; }
    }

    function onDecode(result) {
        if (!result) return;
        const text = result.getText();
        const now  = Date.now();
        if (text === NS.lastScanned && (now - NS.lastScannedAt) < 1500) return;
        NS.lastScanned   = text;
        NS.lastScannedAt = now;
        beep(880, 120);
        setStatus('Detectado: ' + text);
        lookupBarcode(text, 'scanner');
    }

    async function startDecode(ZXing, deviceId) {
        const video = $id('inv-cam-video');
        NS.codeReader = new ZXing.BrowserMultiFormatReader();
        await NS.codeReader.decodeFromVideoDevice(deviceId || null, video, (result) => onDecode(result));
    }

    async function startCamera() {
        setStatus('');

        // 1) Contexto seguro: sin HTTPS (o localhost) el navegador jamás
        //    mostrará el diálogo de permiso — mejor decirlo claramente.
        const isLocal = ['localhost','127.0.0.1','::1'].includes(location.hostname);
        if (location.protocol !== 'https:' && !isLocal && !window.isSecureContext) {
            showCamError('La cámara requiere una conexión segura. Abre el CRM con <b>https://</b> (con http:// el navegador nunca mostrará el permiso de cámara).');
            return;
        }
        // 2) Soporte del navegador
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showCamError('Tu navegador no soporta acceso a la cámara (getUserMedia).');
            return;
        }
        // 3) Dentro de un iframe hace falta allow="camera"
        if (window.self !== window.top) {
            try {
                const fp = document.featurePolicy || document.permissionsPolicy;
                if (fp && typeof fp.allowsFeature === 'function' && !fp.allowsFeature('camera')) {
                    showCamError('Esta página está dentro de un iframe que no permite la cámara. El administrador debe añadir <code>allow="camera"</code> al iframe.');
                    return;
                }
            } catch (_) {}
        }

        // 4) Estado del permiso — SOLO informativo, nunca bloquea: la API de
        //    permisos da falsos "denied" (iframes, Brave, Safari) y el diálogo
        //    de "Permitir" solo lo dispara la propia llamada a getUserMedia.
        //    Si el usuario desbloquea desde el candado, p.onchange enciende la
        //    cámara automáticamente sin recargar.
        let permState = 'unknown';
        try {
            if (navigator.permissions && navigator.permissions.query) {
                const p = await navigator.permissions.query({ name: 'camera' });
                permState = p.state;
                if (!NS.permWatch) {
                    NS.permWatch = true;
                    NS.permissionStatus = p;
                    p.onchange = function () {
                        if (this.state === 'granted' && !NS.codeReader && $id('inv-cam-start')) {
                            setStatus('Permiso concedido — iniciando cámara…');
                            startCamera();
                        }
                    };
                }
            }
        } catch (_) {}

        setStatus(permState === 'denied'
            ? 'Intentando solicitar el permiso de cámara…'
            : 'Solicitando permiso… pulsa "Permitir" en el diálogo del navegador.');

        // 5) Pedir la cámara SIEMPRE: esta llamada es la que hace aparecer el
        //    diálogo de permiso cuando el navegador lo permite.
        let permissionStream;
        try {
            permissionStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false
            });
        } catch (e) {
            if (e.name === 'NotAllowedError' || e.name === 'SecurityError') {
                if (permState === 'denied') {
                    // Bloqueado a nivel de navegador: el diálogo no volverá a salir
                    // hasta que se desbloquee en el candado; instrucciones por navegador.
                    showPermissionDeniedHelp();
                } else {
                    // El diálogo sí salió pero se denegó/cerró ahora mismo → reintentar re-pregunta
                    showCamError('No se concedió el permiso. Pulsa <b>Activar cámara</b> otra vez y elige <b>Permitir</b> en el diálogo del navegador.');
                }
                return;
            }
            const msg = e.name === 'NotFoundError'    ? 'No se encontró ninguna cámara conectada.'
                      : e.name === 'NotReadableError' ? 'La cámara está en uso por otra aplicación.'
                      : e.name === 'OverconstrainedError' ? 'No hay cámara que cumpla los requisitos solicitados.'
                      : 'No se pudo acceder a la cámara: ' + (e.message || e.name);
            showCamError(msg);
            return;
        }
        // Liberar el stream temporal; ZXing abrirá el suyo propio
        permissionStream.getTracks().forEach(t => t.stop());

        // 4) Cargar ZXing (local con fallback a CDN)
        setStatus('Cargando librería de escaneo…');
        let ZXing;
        try { ZXing = await loadZXing(); }
        catch (e) { showCamError(e.message); return; }

        // 5) Poblar selector ahora que hay labels disponibles
        const sel = $id('inv-cam-select');
        let deviceId = sel && sel.value && !sel.classList.contains('hidden') ? sel.value : undefined;
        if (!deviceId) deviceId = await populateCameraSelect(ZXing);

        // 6) UI: mostrar vídeo
        $id('inv-cam-container')?.classList.remove('hidden');
        $id('inv-cam-scanning-badge')?.classList.remove('hidden');
        $id('inv-cam-start')?.classList.add('hidden');
        $id('inv-cam-stop')?.classList.remove('hidden');
        setStatus('Iniciando cámara…');

        // 7) Iniciar decodificación continua
        try {
            await startDecode(ZXing, deviceId);
            setStatus('Cámara activa — apunta al código de barras o QR');
        } catch (e) {
            stopCamera();
            showCamError('Error al iniciar la cámara: ' + (e.message || e.name));
        }
    }

    async function switchCamera(deviceId) {
        if (!NS.codeReader || !window.ZXing) return;
        try { NS.codeReader.reset(); } catch (_) {}
        NS.codeReader = null;
        try { await startDecode(window.ZXing, deviceId); }
        catch (e) { showCamError('Error al cambiar de cámara: ' + e.message); }
    }

    // Los listeners viven en la raíz del fragmento y desaparecen con ella.
    root.addEventListener('click', function (e) {
            const diagnosticAction = e.target.closest('[data-scan-action]')?.dataset.scanAction;
            if (diagnosticAction === 'reload') { window.location.reload(); return; }
            if (diagnosticAction === 'retry') { startCamera(); return; }
            if (diagnosticAction === 'diagnose') { invCamDiag(); return; }
            // Tabs
            const tab = e.target.closest('.inv-scan-tab');
            if (tab) {
                root.querySelectorAll('.inv-scan-tab').forEach(t => t.setAttribute('aria-selected', String(t === tab)));
                root.querySelectorAll('.inv-scan-panel').forEach(p => p.classList.add('hidden'));
                $id('inv-tab-' + tab.dataset.tab)?.classList.remove('hidden');
                if (tab.dataset.tab === 'usb') $id('inv-scan-input')?.focus();
                if (tab.dataset.tab !== 'camara' && NS.codeReader) stopCamera();
                return;
            }
            // Botones
            if (e.target.closest('#inv-scan-submit')) {
                const inp = $id('inv-scan-input');
                const c = (inp?.value || '').trim();
                if (c) { lookupBarcode(c, 'scanner'); inp.value = ''; }
                return;
            }
            if (e.target.closest('#inv-manual-submit')) {
                clearTimeout(NS.manualTimer);
                $id('inv-manual-results')?.classList.add('hidden');
                const inp = $id('inv-manual-input');
                const q = (inp?.value || '').trim();
                if (q) { lookupBarcode(q, 'manual'); inp.value = ''; }
                return;
            }
            const pick = e.target.closest('[data-scan-pick]');
            if (pick) {
                $id('inv-manual-results')?.classList.add('hidden');
                const inp = $id('inv-manual-input');
                if (inp) inp.value = '';
                lookupBarcode(pick.dataset.code || pick.dataset.pid, 'manual');
                return;
            }
            if (e.target.closest('#inv-scan-btn-nuevo')) { abrirNuevoProducto(); return; }
            if (e.target.closest('#inv-np-cancelar') || e.target.closest('#inv-np-cerrar')) { cerrarNuevoProducto(); return; }
            if (e.target.closest('#inv-cam-start'))     { startCamera(); return; }
            if (e.target.closest('#inv-cam-stop'))      { stopCamera(); return; }
            if (e.target.closest('#inv-scan-undo'))     { undoLast(); return; }
            if (e.target.closest('#inv-scan-cancelar')) {
                $id('inv-scan-confirm')?.classList.add('hidden');
                NS.currentProd = null;
                refocusScanner();
                return;
            }
            if (e.target.closest('#inv-scan-confirmar')) {
                if (!NS.currentProd) return;
                const qty = parseFloat($id('inv-scan-qty')?.value);
                if (!qty || isNaN(qty) || qty <= 0) { showLast(false, '⚠ Introduce una cantidad válida mayor que cero.'); return; }
                registrarMovimiento(NS.currentProd, qty);
                return;
            }
            // Cerrar autocomplete al hacer clic fuera
            const mr = $id('inv-manual-results');
            if (mr && !mr.classList.contains('hidden') && !e.target.closest('#inv-tab-manual')) {
                mr.classList.add('hidden');
            }
    });

    root.addEventListener('keydown', function (e) {
            const tid = e.target?.id;
            if (e.key === 'Enter' && tid === 'inv-scan-input') {
                e.preventDefault();
                const c = e.target.value.trim();
                if (c) { lookupBarcode(c, 'scanner'); e.target.value = ''; }
                return;
            }
            if (e.key === 'Enter' && tid === 'inv-manual-input') {
                e.preventDefault();
                clearTimeout(NS.manualTimer);
                $id('inv-manual-results')?.classList.add('hidden');
                const q = e.target.value.trim();
                if (q) { lookupBarcode(q, 'manual'); e.target.value = ''; }
                return;
            }
            if (e.key === 'Enter' && tid === 'inv-scan-qty' && NS.currentProd) {
                e.preventDefault();
                $id('inv-scan-confirmar')?.click();
                return;
            }
            if (e.key === 'Escape') {
                $id('inv-manual-results')?.classList.add('hidden');
                const np = $id('inv-modal-nuevo-prod');
                if (np && !np.hidden) { cerrarNuevoProducto(); return; }
                if (NS.currentProd) $id('inv-scan-cancelar')?.click();
            }
    });

    modalRoot?.addEventListener('submit', function (e) {
            if (e.target?.id === 'inv-form-nuevo-prod') {
                e.preventDefault();
                guardarNuevoProducto(e.target);
            }
    });

    root.addEventListener('input', function (e) {
            if (e.target?.id === 'inv-manual-input') {
                clearTimeout(NS.manualTimer);
                const q = e.target.value.trim();
                NS.manualTimer = setTimeout(() => runManualSearch(q), 280);
            }
    });

    root.addEventListener('change', function (e) {
            const tid = e.target?.id;
            if (tid === 'inv-cam-select')    { switchCamera(e.target.value); }
            if (tid === 'inv-scan-auto')     { try { localStorage.setItem('invScanAuto', e.target.checked ? '1' : '0'); } catch (_) {} }
            if (tid === 'inv-scan-auto-qty') { try { localStorage.setItem('invScanAutoQty', e.target.value); } catch (_) {} }
    });

    root.addEventListener('htmx:beforeCleanupElement', function (e) {
        if (e.target === root || e.detail?.elt === root || root.contains(e.detail?.elt)) {
            clearTimeout(NS.manualTimer);
            if (NS.permissionStatus) NS.permissionStatus.onchange = null;
            stopCamera();
        }
    });

    // ── Init por render (se ejecuta en cada carga del fragmento) ─────────────
    stopCamera();
    NS.currentProd = null;
    try {
        const autoChk = $id('inv-scan-auto');
        if (autoChk) autoChk.checked = localStorage.getItem('invScanAuto') === '1';
        const aq = parseFloat(localStorage.getItem('invScanAutoQty') || '1');
        const aqEl = $id('inv-scan-auto-qty');
        if (aqEl && aq > 0) aqEl.value = aq;
    } catch (_) {}
    if (window.CorePines?.mountModals) window.CorePines.mountModals(root);
    $id('inv-scan-input')?.focus();
})();
</script>
