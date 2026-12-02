<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

re_ensure_schema($pdo);

$filters = re_normalize_filters($_GET);
$focusPropertyId = (int) ($_GET['property_id'] ?? 0);
$properties = [];
$filterOptions = ['cities' => [], 'agents' => []];
$workflowStatusOptions = re_get_followup_status_options($pdo);

try {
    $properties = re_fetch_properties($pdo, $filters, [
        'order_by' => 'p.is_featured DESC, p.updated_at DESC, p.id DESC',
        'limit' => 500,
    ]);
    $filterOptions = re_fetch_filter_options($pdo);
} catch (Throwable $e) {
    $properties = [];
}

$markers = [];
foreach ($properties as $property) {
    if (!is_numeric($property['latitude'] ?? null) || !is_numeric($property['longitude'] ?? null)) {
        continue;
    }
    $propertyPublicUrl = !empty($property['slug']) ? app_public_url('inmuebles', ['slug' => (string) $property['slug']]) : '';
    $markers[] = [
        'id' => (int) $property['id'],
        'title' => (string) $property['title'],
        'address' => trim((string) implode(' · ', array_filter([
            (string) ($property['address'] ?? ''),
            (string) ($property['city'] ?? ''),
            (string) ($property['zone_label'] ?? ''),
        ]))),
        'price' => re_get_price_label($property),
        'status' => $workflowStatusOptions[(string) ($property['status'] ?? 'available')] ?? re_get_status_label((string) ($property['status'] ?? 'available')),
        'priority' => !empty($property['is_featured']) ? 'high' : 'medium',
        'marker_icon' => 'building-2',
        'marker_color' => !empty($property['is_exclusive']) ? '#b45309' : '#0f766e',
        'lat' => (float) $property['latitude'],
        'lng' => (float) $property['longitude'],
        'editUrl' => 'router.php?view=re_form&id=' . (int) $property['id'],
        'publicUrl' => $propertyPublicUrl,
    ];
}
?>

<style>
    .re-map-layout {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1.5rem;
    }
    .re-map-sidebar,
    .re-map-stage {
        min-width: 0;
    }
    .re-map-canvas {
        width: 100%;
        min-height: 420px;
        height: 70vh;
    }
    @media (min-width: 1280px) {
        .re-map-layout {
            grid-template-columns: minmax(320px, 380px) minmax(0, 1fr);
            align-items: stretch;
        }
    }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php
    ob_start();
    ?>
    <a href="router.php?view=re_panel" hx-get="router.php?view=re_panel" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">Volver a cartera</a>
    <button hx-get="router.php?view=re_form&id=0" hx-target="#main-content" class="px-3 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight hover:brightness-110 transition-all">Añadir inmueble</button>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    $moduleHeroKey = 'real_estate';
    $moduleHeroTitle = 'Mapa de inmuebles';
    $moduleHeroDescription = 'Vista territorial del stock geolocalizado para trabajo comercial y captación.';
    require __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php ob_start(); ?>
    <form method="get" action="router.php" hx-get="router.php" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-5 gap-3">
        <input type="hidden" name="view" value="re_map">
        <label class="space-y-1">
            <span class="label-mono text-[9px] text-secondary">Buscar</span>
            <input type="text" name="q" value="<?php echo s($filters['q']); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden" placeholder="Título, ref, zona...">
        </label>
        <label class="space-y-1">
            <span class="label-mono text-[9px] text-secondary">Operación</span>
            <select name="transaction_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Operación" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="">Todas</option>
                <?php foreach (re_get_transaction_type_options() as $key => $label): ?>
                    <option value="<?php echo s($key); ?>" <?php echo $filters['transaction_type'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="space-y-1">
            <span class="label-mono text-[9px] text-secondary">Estado</span>
            <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="">Todos</option>
                <?php foreach ($workflowStatusOptions as $key => $label): ?>
                    <option value="<?php echo s($key); ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="space-y-1">
            <span class="label-mono text-[9px] text-secondary">Ciudad</span>
            <select name="city" data-core-select data-core-select-placeholder="Ciudad" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="">Todas</option>
                <?php foreach ($filterOptions['cities'] as $city): ?>
                    <option value="<?php echo s((string) $city); ?>" <?php echo $filters['city'] === (string) $city ? 'selected' : ''; ?>><?php echo s((string) $city); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="flex items-end gap-2">
            <button type="submit" class="flex-1 px-4 py-2 rounded-md bg-tertiary text-white font-bold text-sm">Aplicar</button>
            <a href="router.php?view=re_map" hx-get="router.php?view=re_map" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary text-sm hover:text-primary hover:border-secondary/40">Limpiar</a>
        </div>
    </form>
    <?php
    $tableFiltersContentHtml = trim((string) ob_get_clean());
    $tableFiltersId = 're-map-filters';
    $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-4';
    $tableFiltersAttributes = [
        'data-core-list-panel' => 'filters',
        'data-core-list-panel-dismiss-on-outside' => '1',
        'data-core-list-panel-preferences' => 're_map_filters_expanded_v1',
    ];
    ob_start();
    require __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    $coreListSurfaceFiltersHtml = trim((string) ob_get_clean());
    ?>

    <?php ob_start(); ?>
    <div class="re-map-layout">
        <section class="re-map-sidebar bg-surface rounded-lg border border-secondary/10 p-4 space-y-3 max-h-[70vh] overflow-auto">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Con coordenadas</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo count($markers); ?> en mapa</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary"><?php echo count($properties); ?> filtrados</span>
            </div>
            <?php if (empty($properties)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay inmuebles para los filtros actuales.</p>
            <?php else: ?>
                <?php foreach ($properties as $property): ?>
                    <?php $hasCoords = is_numeric($property['latitude'] ?? null) && is_numeric($property['longitude'] ?? null); ?>
                    <article class="rounded-lg border border-secondary/10 p-3 <?php echo $focusPropertyId === (int) $property['id'] ? 'bg-tertiary/5 border-tertiary/30' : 'bg-neutral/30'; ?>">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-bold text-sm text-primary truncate"><?php echo s((string) $property['title']); ?></p>
                                <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($property['ref_code'] ?: 'S/N')); ?> · <?php echo s((string) ($property['city'] ?: 'Sin ciudad')); ?></p>
                            </div>
                            <span class="text-xs font-bold <?php echo $hasCoords ? 'text-emerald-700' : 'text-amber-700'; ?>"><?php echo $hasCoords ? 'GPS' : 'Sin pin'; ?></span>
                        </div>
                        <div class="mt-3 flex items-center justify-between gap-3">
                            <span class="text-sm font-bold text-tertiary"><?php echo s(re_get_price_label($property)); ?></span>
                            <div class="flex items-center gap-2">
                                <button hx-get="router.php?view=re_form&id=<?php echo (int) $property['id']; ?>" hx-target="#main-content" class="text-xs text-primary hover:text-tertiary">Editar</button>
                                <?php if (!empty($property['slug'])): ?>
                                    <a href="<?php echo s(app_public_url('inmuebles', ['slug' => (string) $property['slug']])); ?>" target="_blank" class="text-xs text-primary hover:text-tertiary">Portal</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="re-map-stage bg-surface rounded-lg border border-secondary/10 overflow-hidden">
            <div class="px-4 py-3 border-b border-secondary/10">
                <p class="label-mono text-[10px] text-secondary">Mapa territorial</p>
                <p class="text-sm text-primary">Puntos generados a partir de la ubicación recomendada y coordenadas guardadas en la ficha.</p>
            </div>
            <div id="re-map-canvas" class="re-map-canvas bg-neutral/10" data-focus-id="<?php echo $focusPropertyId; ?>" data-markers="<?php echo s(json_encode($markers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"></div>
        </section>
    </div>
    <?php
    $coreListSurfaceDataHtml = trim((string) ob_get_clean());
    ob_start();
    ?>
    <button type="button" data-core-list-toggle="filters" aria-expanded="false" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">Filtros</button>
    <button type="button" data-core-list-reset data-core-list-reset-url="router.php?view=re_map" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">Restablecer vista</button>
    <?php
    $tableToolbarContentHtml = trim((string) ob_get_clean());
    $tableToolbarId = 're-map-table-toolbar';
    $tableToolbarClass = 'min-w-0';
    $tableToolbarAttributes = ['data-core-list-toolbar' => 're_map'];
    ob_start();
    require __DIR__ . '/../../../views/partials/core_table_toolbar.php';
    $coreListSurfaceToolbarHtml = trim((string) ob_get_clean());
    $coreListSurfaceId = 're-map-core-list';
    $coreListSurfaceAttributes = [
        'data-core-list' => 're_map',
        'data-core-list-contract' => 'v1',
        'data-core-list-preferences' => 're_map_view_v1',
    ];
    $coreListSurfaceDataMode = 'collection';
    require __DIR__ . '/../../../views/partials/core_list_surface.php';
    ?>
</div>

<script data-fragment-script="re-map-view">
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
    const node = document.getElementById('re-map-canvas');
    if (!node || node.dataset.mapReady === '1') return;

    const loadCoreMap = () => {
        if (window.CoreGeoMap && window.L) return Promise.resolve();
        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
            return window.CRMAssetLoader.load('geo');
        }
        return Promise.resolve();
    };

    const waitForCoreMap = (attempt = 0) => new Promise((resolve) => {
        if (window.CoreGeoMap && window.L && typeof window.CoreGeoMap.create === 'function') return resolve(true);
        if (attempt >= 30) return resolve(false);
        window.setTimeout(() => resolve(waitForCoreMap(attempt + 1)), 120);
    });

    const init = async () => {
        try {
            await loadCoreMap();
        } catch (_err) {
            return;
        }
        const ready = await waitForCoreMap();
        if (!ready || node.dataset.mapReady === '1') return;

        let markers = [];
        try {
            markers = JSON.parse(node.dataset.markers || '[]');
        } catch (_err) {
            markers = [];
        }

        if (node.clientWidth < 60 || node.clientHeight < 60) {
            window.setTimeout(init, 180);
            return;
        }

        if (typeof node._leaflet_id !== 'undefined') {
            node.dataset.mapReady = '1';
            return;
        }

        const mapApi = window.CoreGeoMap.create(node, {
            center: { lat: 40.4168, lng: -3.7038 },
            zoom: 6,
            doubleClickZoom: true
        });
        mapApi.setPoints(markers);

        const focusId = parseInt(node.dataset.focusId || '0', 10);
        markers.forEach((item) => {
            const marker = mapApi.markerById(item.id);
            if (!marker) {
                return;
            }
            const popupBits = [
                `<div class="space-y-2">`,
                `<p style="font-weight:700;color:#0f172a;">${item.title}</p>`,
                `<p style="font-size:12px;color:#475569;">${item.price} · ${item.status}</p>`,
                `<p style="font-size:12px;color:#64748b;">${item.address || ''}</p>`,
                `<div style="display:flex;gap:8px;flex-wrap:wrap;">`,
                `<button type="button" onclick="window.htmx && htmx.ajax('GET', '${item.editUrl}', { target: '#main-content' })" style="font-size:12px;color:#4f46e5;">Editar</button>`,
            ];
            if (item.publicUrl) {
                popupBits.push(`<a href="${item.publicUrl}" target="_blank" style="font-size:12px;color:#4f46e5;">Portal</a>`);
            }
            popupBits.push(`</div></div>`);
            marker.bindPopup(popupBits.join(''));
            if (focusId > 0 && focusId === item.id) {
                marker.openPopup();
                mapApi.map.setView([item.lat, item.lng], 15);
            }
        });

        if (markers.length > 0 && focusId <= 0) {
            mapApi.fitToPoints(markers);
        }

        node.dataset.mapReady = '1';
        [120, 350, 800].forEach((ms) => window.setTimeout(() => {
            if (mapApi && mapApi.map && typeof mapApi.map.invalidateSize === 'function') {
                mapApi.map.invalidateSize();
                mapApi.fitToPoints(markers);
            }
        }, ms));
        window.addEventListener('resize', () => {
            if (mapApi && mapApi.map && typeof mapApi.map.invalidateSize === 'function') {
                mapApi.map.invalidateSize();
            }
        }, { passive: true });
    };

    init();
})();
</script>
