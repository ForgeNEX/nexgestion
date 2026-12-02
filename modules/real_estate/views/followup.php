<?php
/**
 * Kanban de seguimiento comercial de inmuebles.
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

re_ensure_schema($pdo);

$routes = re_get_followup_routes($pdo);
$statusLabels = array_column($routes, 'label', 'id');
$properties = [];
$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

try {
    $properties = re_fetch_properties($pdo, [
        'q' => '',
        'transaction_type' => '',
        'status' => '',
        'property_type' => '',
        'visibility_state' => '',
        'city' => '',
        'agent_user_id' => 0,
        'featured_only' => 0,
        'exclusive_only' => 0,
    ], [
        'limit' => 1000,
        'order_by' => 'p.is_featured DESC, p.updated_at DESC, p.id DESC',
    ]);
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar el seguimiento inmobiliario.';
}

$byStatus = [];
foreach ($routes as $route) {
    $byStatus[(string) $route['id']] = [];
}
$fallbackStatus = (string) ($routes[0]['id'] ?? 'available');
foreach ($properties as $property) {
    $status = strtolower(trim((string) ($property['status'] ?? '')));
    if ($status === '' || !array_key_exists($status, $byStatus)) {
        $status = $fallbackStatus;
    }
    $property['_kanban_status'] = $status;
    $byStatus[$status][] = $property;
}

$palette = [
    ['column' => 'border-transparent bg-indigo-500/5', 'header' => 'bg-indigo-500 text-white', 'count' => 'bg-white/20 text-white'],
    ['column' => 'border-transparent bg-fuchsia-500/5', 'header' => 'bg-fuchsia-500 text-white', 'count' => 'bg-white/20 text-white'],
    ['column' => 'border-transparent bg-amber-500/5', 'header' => 'bg-amber-400 text-amber-950', 'count' => 'bg-amber-950/10 text-amber-950'],
    ['column' => 'border-transparent bg-emerald-500/5', 'header' => 'bg-emerald-500 text-white', 'count' => 'bg-white/20 text-white'],
    ['column' => 'border-transparent bg-blue-500/5', 'header' => 'bg-blue-500 text-white', 'count' => 'bg-white/20 text-white'],
];
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="real-estate-followup-root">
    <?php if ($actionOk === true || $actionError): ?>
        <div data-action-feedback="1" data-feedback-type="<?php echo $actionError ? 'error' : 'success'; ?>" data-feedback-message="<?php echo s((string) ($actionError ?: $actionMessage)); ?>" class="rounded-md px-4 py-3 <?php echo $actionError ? 'bg-red-500/10 border border-red-500/30' : 'bg-emerald-500/10 border border-emerald-500/30'; ?>">
            <p class="label-mono text-[10px] <?php echo $actionError ? 'text-red-700' : 'text-emerald-700'; ?>"><?php echo s((string) ($actionError ?: $actionMessage)); ?></p>
        </div>
    <?php endif; ?>

    <?php
    ob_start();
    ?>
    <button hx-get="router.php?view=re_panel" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">Cartera</button>
    <button type="button" data-re-followup-routes-open="1" class="px-3 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight hover:brightness-110 transition-all">Ajustar rutas</button>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    $moduleHeroKey = 'real_estate';
    $moduleHeroTitle = 'Seguimiento de inmuebles';
    $moduleHeroDescription = 'Mueve cada inmueble por el proceso comercial y adapta las rutas a la operativa de la agencia.';
    require __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php ob_start(); ?>
    <section class="bg-surface rounded-lg border border-secondary/10 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="label-mono text-[10px] text-secondary">Pipeline activo</p>
            <p class="text-sm text-primary"><strong><?php echo count($properties); ?></strong> inmuebles · <strong><?php echo count($routes); ?></strong> estados configurados</p>
        </div>
        <p class="label-mono text-[10px] text-secondary">Arrastra una tarjeta para cambiar su estado</p>
    </section>

    <div class="grid gap-4" id="real-estate-followup-board" style="grid-template-columns: repeat(auto-fit, minmax(255px, 1fr));">
        <?php foreach ($routes as $index => $route): ?>
            <?php $statusId = (string) $route['id']; $colors = $palette[$index % count($palette)]; ?>
            <section class="rounded-lg border <?php echo s($colors['column']); ?> p-3 min-h-[360px]" data-re-kanban-column="1" data-status="<?php echo s($statusId); ?>">
                <header class="flex items-center justify-between mb-4 px-3 py-2 rounded-md <?php echo s($colors['header']); ?> shadow-xs">
                    <h3 class="font-display font-semibold uppercase tracking-tight text-sm"><?php echo s((string) $route['label']); ?></h3>
                    <span class="inline-flex px-2 py-0.5 rounded-xs label-mono text-[10px] <?php echo s($colors['count']); ?>"><?php echo count($byStatus[$statusId] ?? []); ?></span>
                </header>
                <div class="space-y-2 min-h-[280px]" data-re-kanban-body="1">
                    <?php foreach ($byStatus[$statusId] ?? [] as $property): ?>
                        <?php
                        $propertyId = (int) ($property['id'] ?? 0);
                        $title = trim((string) ($property['title'] ?? '')) ?: 'Inmueble sin título';
                        $location = implode(' · ', array_filter([(string) ($property['city'] ?? ''), (string) ($property['zone_label'] ?? '')]));
                        ?>
                        <article class="rounded-md border border-secondary/20 bg-surface shadow-xs p-3 space-y-3 cursor-move transition-all duration-200 ease-out hover:border-secondary/40" draggable="true" data-re-kanban-card="1" data-property-id="<?php echo $propertyId; ?>" data-property-status="<?php echo s($statusId); ?>">
                            <div class="flex items-start justify-between gap-2">
                                <span class="inline-flex items-center gap-1 label-mono text-[9px] text-secondary/70 bg-secondary/5 px-1.5 py-0.5 rounded-xs" title="ID inmueble">#<?php echo $propertyId; ?></span>
                                <span class="label-mono text-[9px] text-secondary"><?php echo s(re_get_property_type_label((string) ($property['property_type'] ?? ''))); ?></span>
                            </div>
                            <button type="button" hx-get="router.php?view=re_form&id=<?php echo $propertyId; ?>" hx-target="#main-content" hx-swap="innerHTML show:window:top" class="block w-full text-left">
                                <p class="font-display font-semibold text-primary leading-tight text-sm"><?php echo s($title); ?></p>
                                <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($property['ref_code'] ?: 'Sin referencia')); ?><?php echo $location !== '' ? ' · ' . s($location) : ''; ?></p>
                            </button>
                            <div class="flex items-center justify-between gap-2 border-t border-secondary/10 pt-2">
                                <span class="text-sm font-bold text-tertiary"><?php echo s(re_get_price_label($property)); ?></span>
                                <div class="flex items-center gap-2">
                                    <button type="button" hx-get="router.php?view=re_form&id=<?php echo $propertyId; ?>" hx-target="#main-content" class="text-xs text-primary hover:text-tertiary">Editar</button>
                                    <?php if (!empty($property['slug'])): ?><a href="<?php echo s(app_public_url('inmuebles', ['slug' => (string) $property['slug']])); ?>" target="_blank" class="text-xs text-primary hover:text-tertiary">Portal</a><?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
    <?php
    $coreListSurfaceDataHtml = trim((string) ob_get_clean());
    $coreListSurfaceId = 'real-estate-followup-core-list';
    $coreListSurfaceAttributes = [
        'data-core-list' => 're_followup',
        'data-core-list-contract' => 'v1',
        'data-core-list-preferences' => 're_followup_view_v1',
    ];
    $coreListSurfaceDataMode = 'collection';
    require __DIR__ . '/../../../views/partials/core_list_surface.php';
    ?>
</div>

<div id="real-estate-followup-routes-modal" class="hidden fixed inset-0 z-[80]">
    <div class="absolute inset-0 bg-primary/50 backdrop-blur-xs" data-re-followup-routes-close="1"></div>
    <div class="absolute inset-0 flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="w-full max-w-none sm:max-w-2xl h-[100dvh] sm:h-auto bg-surface border border-secondary/20 rounded-none sm:rounded-lg overflow-hidden">
            <div class="px-5 py-4 border-b border-secondary/10 flex items-center justify-between">
                <h3 class="text-lg font-display font-bold text-primary">Ajustar rutas del Kanban inmobiliario</h3>
                <button type="button" class="text-secondary hover:text-primary" data-re-followup-routes-close="1" aria-label="Cerrar">✕</button>
            </div>
            <form hx-post="router.php?view=re_followup&action=save_followup_routes" hx-target="#main-content" hx-swap="innerHTML" class="p-5 space-y-3 h-[calc(100dvh-73px)] sm:h-auto overflow-auto" id="real-estate-followup-routes-form">
                <p class="label-mono text-[10px] text-secondary">Arrastra para reordenar, edita las etiquetas o añade nuevos estados. No se pueden eliminar estados con inmuebles asignados.</p>
                <input type="hidden" name="routes_json" id="real-estate-followup-routes-json" value="">
                <div id="real-estate-followup-routes-list" class="space-y-2 max-h-[360px] overflow-auto pr-1">
                    <?php foreach ($routes as $route): ?>
                        <div class="rounded-md border border-secondary/20 bg-neutral/40 p-3 flex items-center gap-3" data-re-route-item="1" draggable="true">
                            <input type="hidden" value="<?php echo s((string) $route['id']); ?>" data-re-route-id="1">
                            <div class="text-secondary cursor-move select-none shrink-0" title="Arrastrar">⋮⋮</div>
                            <div class="flex-1 min-w-0"><input type="text" value="<?php echo s((string) $route['label']); ?>" data-re-route-label="1" placeholder="Etiqueta" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></div>
                            <button type="button" data-re-route-remove="1" class="px-3 py-2 rounded-md border border-red-500/30 bg-red-500/10 label-mono text-[10px] text-red-700">Quitar</button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" id="real-estate-followup-route-add" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary">Añadir estado</button>
                <div class="flex justify-end gap-2">
                    <button type="button" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]" data-re-followup-routes-close="1">Cancelar</button>
                    <button type="submit" class="px-5 py-2 rounded-md bg-tertiary text-white font-display font-bold uppercase text-sm">Guardar rutas</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script data-fragment-script="real-estate-followup">
(() => {
    const root = document.getElementById('real-estate-followup-root');
    const board = document.getElementById('real-estate-followup-board');
    if (!root || !board || board.dataset.ready === '1') return;
    board.dataset.ready = '1';
    const updateUrl = 'router.php?view=re_followup&action=update_followup_status';
    const reload = () => window.htmx?.ajax('GET', 'router.php?view=re_followup', '#main-content');
    let draggingCard = null;
    let dragGhost = null;
    let placeholder = null;

    const toast = (type, message) => {
        if (window.CorePines && typeof window.CorePines.toast === 'function') window.CorePines.toast({ type, message });
    };
    const clearPlaceholder = () => {
        if (placeholder?.parentNode) placeholder.parentNode.removeChild(placeholder);
    };
    const clearHighlights = () => board.querySelectorAll('[data-re-kanban-column="1"]').forEach((col) => col.classList.remove('ring-2', 'ring-tertiary/35'));
    const getPlaceholder = () => {
        if (placeholder) return placeholder;
        placeholder = document.createElement('div');
        placeholder.className = 'h-[150px] rounded-md border-2 border-dashed border-tertiary/60 bg-tertiary/5';
        return placeholder;
    };

    board.querySelectorAll('[data-re-kanban-card="1"]').forEach((card) => {
        card.addEventListener('dragstart', (event) => {
            draggingCard = card;
            card.classList.add('opacity-70', 'scale-[.99]');
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(card.dataset.propertyId || ''));
                dragGhost = card.cloneNode(true);
                dragGhost.style.position = 'fixed';
                dragGhost.style.top = '-9999px';
                dragGhost.style.left = '-9999px';
                dragGhost.style.width = `${card.offsetWidth}px`;
                dragGhost.style.pointerEvents = 'none';
                document.body.appendChild(dragGhost);
                event.dataTransfer.setDragImage(dragGhost, 24, 16);
            }
        });
        card.addEventListener('dragend', () => {
            card.classList.remove('opacity-70', 'scale-[.99]');
            clearHighlights();
            clearPlaceholder();
            if (dragGhost?.parentNode) dragGhost.parentNode.removeChild(dragGhost);
            draggingCard = null;
            dragGhost = null;
        });
    });

    board.querySelectorAll('[data-re-kanban-column="1"]').forEach((column) => {
        column.addEventListener('dragover', (event) => {
            event.preventDefault();
            if (!draggingCard) return;
            const body = column.querySelector('[data-re-kanban-body="1"]');
            if (!body) return;
            clearHighlights();
            column.classList.add('ring-2', 'ring-tertiary/35');
            const next = Array.from(body.querySelectorAll('[data-re-kanban-card="1"]')).filter((item) => item !== draggingCard).find((item) => {
                const rect = item.getBoundingClientRect();
                return event.clientY < rect.top + rect.height / 2;
            });
            const marker = getPlaceholder();
            if (next) body.insertBefore(marker, next); else body.appendChild(marker);
        });
        column.addEventListener('dragleave', (event) => {
            if (!event.relatedTarget || !column.contains(event.relatedTarget)) column.classList.remove('ring-2', 'ring-tertiary/35');
        });
        column.addEventListener('drop', async (event) => {
            event.preventDefault();
            if (!draggingCard) return;
            const propertyId = String(draggingCard.dataset.propertyId || '').trim();
            const status = String(column.dataset.status || '').trim();
            const body = column.querySelector('[data-re-kanban-body="1"]');
            if (!/^\d+$/.test(propertyId) || status === '' || !body) return;
            if (placeholder?.parentNode === body) body.insertBefore(draggingCard, placeholder); else body.appendChild(draggingCard);
            draggingCard.dataset.propertyStatus = status;
            clearPlaceholder();
            const payload = new URLSearchParams({ id: propertyId, status });
            try {
                const response = await fetch(updateUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: payload.toString() });
                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.ok) throw new Error(data.error || 'No se pudo mover el inmueble.');
                toast('success', 'Estado del inmueble actualizado.');
                reload();
            } catch (error) {
                toast('error', error.message || 'No se pudo mover el inmueble.');
                reload();
            }
        });
    });

    const modal = document.getElementById('real-estate-followup-routes-modal');
    const routesList = document.getElementById('real-estate-followup-routes-list');
    const routesForm = document.getElementById('real-estate-followup-routes-form');
    const routesJson = document.getElementById('real-estate-followup-routes-json');
    const addButton = document.getElementById('real-estate-followup-route-add');
    let draggingRoute = null;
    const normalizeId = (value) => String(value || '').toLowerCase().trim().replace(/[^a-z0-9_]+/g, '_').replace(/^_+|_+$/g, '');
    const bindRoute = (item) => {
        item.setAttribute('draggable', 'true');
        item.addEventListener('dragstart', () => { draggingRoute = item; item.classList.add('opacity-70'); });
        item.addEventListener('dragend', () => { draggingRoute = null; item.classList.remove('opacity-70'); });
        item.querySelector('[data-re-route-remove="1"]')?.addEventListener('click', () => item.remove());
    };
    routesList?.querySelectorAll('[data-re-route-item="1"]').forEach(bindRoute);
    routesList?.addEventListener('dragover', (event) => {
        event.preventDefault();
        if (!draggingRoute) return;
        const items = Array.from(routesList.querySelectorAll('[data-re-route-item="1"]')).filter((item) => item !== draggingRoute);
        const next = items.find((item) => { const rect = item.getBoundingClientRect(); return event.clientY < rect.top + rect.height / 2; });
        if (next) routesList.insertBefore(draggingRoute, next); else routesList.appendChild(draggingRoute);
    });
    addButton?.addEventListener('click', () => {
        if (!routesList) return;
        const item = document.createElement('div');
        item.className = 'rounded-md border border-secondary/20 bg-neutral/40 p-3 flex items-center gap-3';
        item.dataset.reRouteItem = '1';
        item.innerHTML = '<input type="hidden" value="" data-re-route-id="1"><div class="text-secondary cursor-move select-none shrink-0">⋮⋮</div><div class="flex-1 min-w-0"><input type="text" value="" data-re-route-label="1" placeholder="Etiqueta" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></div><button type="button" data-re-route-remove="1" class="px-3 py-2 rounded-md border border-red-500/30 bg-red-500/10 label-mono text-[10px] text-red-700">Quitar</button>';
        routesList.appendChild(item);
        bindRoute(item);
    });
    const collectRoutes = () => {
        const rows = [];
        routesList?.querySelectorAll('[data-re-route-item="1"]').forEach((item) => {
            const idInput = item.querySelector('[data-re-route-id="1"]');
            const labelInput = item.querySelector('[data-re-route-label="1"]');
            const label = String(labelInput?.value || '').trim();
            const id = normalizeId(String(idInput?.value || '')) || normalizeId(label);
            if (id && label) rows.push({ id, label });
        });
        if (routesJson) routesJson.value = JSON.stringify(rows);
        return rows;
    };
    routesForm?.addEventListener('submit', collectRoutes);
    routesForm?.addEventListener('htmx:configRequest', (event) => {
        const payload = collectRoutes();
        event.detail.parameters = event.detail.parameters || {};
        event.detail.parameters.routes_json = JSON.stringify(payload);
    });
    document.querySelectorAll('[data-re-followup-routes-open="1"]').forEach((button) => button.addEventListener('click', () => modal?.classList.remove('hidden')));
    document.querySelectorAll('[data-re-followup-routes-close="1"]').forEach((button) => button.addEventListener('click', () => modal?.classList.add('hidden')));
})();
</script>
