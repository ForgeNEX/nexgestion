<?php
/**
 * Mini dashboard Core de cuatro bloques.
 *
 * Composición compartida que cualquier área Core coloca encima de su vista
 * operativa. Reutiliza CoreKpiCard para el contenido, LayoutEngine para
 * resolver la selección en servidor y CoreDashboardGrid.mountSelection() en
 * modo `capacity` + `replaceOnly` para la personalización. No monta GridStack,
 * no admite drag, resize ni orden libre y nunca muestra más bloques que su
 * capacidad.
 *
 * Entrada: $coreMiniDashboard = [
 *   'container_id'    => 'tickets-mini-dashboard',   // obligatorio, único en la página
 *   'scope'           => 'tickets_mini',             // obligatorio, scope de core_layouts
 *   'scope_entity_id' => 0,                          // opcional
 *   'layout_version'  => 1,                          // opcional
 *   'capacity'        => 4,                          // opcional, 4 por defecto
 *   'catalog'         => ['id' => ['label' => '…', 'card' => [...CoreKpiCard]]],
 *   'default_ids'     => ['id', …],                  // orden de slots por defecto
 *   'editor_id'       => '…',                        // opcional
 *   'title'           => '…',                        // opcional, cabecera del panel
 *   'pdo' | 'user_id' | 'group_id'                   // opcionales, se toman del contexto
 * ];
 *
 * El dominio conserva cálculo, permisos, formato, URL y contrato HTMX de cada
 * tarjeta; este partial sólo compone slots, editor y persistencia.
 */

(static function (array $config, ?PDO $pdo, int $userId, ?int $groupId): void {
    $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $containerId = trim((string) ($config['container_id'] ?? ''));
    $scope = strtolower(trim((string) ($config['scope'] ?? '')));
    if ($containerId === '' || $scope === '' || preg_match('/^[a-z0-9_\-:.]+$/', $scope) !== 1) {
        return;
    }

    $capacity = (int) ($config['capacity'] ?? 4);
    $capacity = max(1, min(4, $capacity));
    $scopeEntityId = max(0, (int) ($config['scope_entity_id'] ?? 0));
    $layoutVersion = max(1, (int) ($config['layout_version'] ?? 1));
    $editorId = trim((string) ($config['editor_id'] ?? ($containerId . '-editor')));
    $title = trim((string) ($config['title'] ?? 'Bloques del área'));

    $catalog = [];
    foreach (is_array($config['catalog'] ?? null) ? $config['catalog'] : [] as $widgetId => $widget) {
        $widgetId = strtolower(trim((string) $widgetId));
        if ($widgetId === '' || preg_match('/^[a-z0-9_\-]+$/', $widgetId) !== 1 || !is_array($widget)) {
            continue;
        }
        $card = is_array($widget['card'] ?? null) ? $widget['card'] : [];
        $label = trim((string) ($widget['label'] ?? ($card['label'] ?? '')));
        if ($label === '') {
            continue;
        }
        $card['label'] = (string) ($card['label'] ?? $label);
        $card['id'] = (string) ($card['id'] ?? $widgetId);
        $catalog[$widgetId] = ['label' => $label, 'card' => $card];
    }
    if ($catalog === []) {
        return;
    }

    $defaultIds = [];
    foreach (is_array($config['default_ids'] ?? null) ? $config['default_ids'] : [] as $defaultId) {
        $defaultId = strtolower(trim((string) $defaultId));
        if ($defaultId !== '' && isset($catalog[$defaultId]) && !in_array($defaultId, $defaultIds, true)) {
            $defaultIds[] = $defaultId;
        }
    }
    foreach (array_keys($catalog) as $catalogId) {
        if (count($defaultIds) >= $capacity) {
            break;
        }
        if (!in_array($catalogId, $defaultIds, true)) {
            $defaultIds[] = $catalogId;
        }
    }

    // Selección resuelta en servidor: el primer HTML ya llega con los slots
    // definitivos, sin flash ni recomposición al montar el runtime.
    $visibleIds = array_slice($defaultIds, 0, $capacity);
    if ($pdo instanceof PDO && $userId > 0) {
        try {
            require_once __DIR__ . '/../../src/Layout/LayoutEngine.php';
            $visibleIds = (new \App\Layout\LayoutEngine($pdo))->resolveSelection(
                $scope,
                $scopeEntityId,
                $userId,
                $groupId,
                array_keys($catalog),
                $defaultIds,
                $capacity,
                'desktop'
            );
        } catch (\Throwable $e) {
            $visibleIds = array_slice($defaultIds, 0, $capacity);
        }
    }
    $visibleIds = array_values(array_slice(array_filter(
        $visibleIds,
        static fn (string $id): bool => isset($catalog[$id])
    ), 0, $capacity));

    // Los slots ocupados se emiten primero y en orden; el resto del catálogo
    // permanece declarado y oculto para que el editor pueda reemplazar sin
    // pedir otro fragmento al servidor.
    $orderedIds = $visibleIds;
    foreach (array_keys($catalog) as $catalogId) {
        if (!in_array($catalogId, $orderedIds, true)) {
            $orderedIds[] = $catalogId;
        }
    }

    $labels = [];
    foreach ($catalog as $catalogId => $widget) {
        $labels[$catalogId] = $widget['label'];
    }
    ?>
    <section class="core-mini-dashboard" data-core-mini-dashboard="1" data-core-mini-dashboard-scope="<?php echo $escape($scope); ?>">
        <div class="core-mini-dashboard__bar">
            <div class="core-mini-dashboard__editor" id="<?php echo $escape($editorId); ?>" data-core-dashboard-grid-editor="1">
                <button type="button" data-dashboard-grid-toggle="1" class="core-icon-trigger" title="Elegir bloques" aria-label="Elegir bloques">
                    <i <?php echo function_exists('core_icon_attrs') ? core_icon_attrs('pencil') : 'data-core-icon="pencil" aria-hidden="true" data-core-icon-stroke="1.9"'; ?>></i>
                </button>
                <div data-dashboard-grid-panel="1" class="hidden fixed z-[2500] rounded-xl border border-secondary/15 p-4 shadow-2xl space-y-3 core-mini-dashboard__panel">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="label-mono text-[10px] text-secondary"><?php echo $escape($title); ?></p>
                            <p class="text-sm text-primary font-semibold">Sustituye un bloque por otro.</p>
                        </div>
                        <button type="button" data-dashboard-grid-close="1" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" aria-label="Cerrar">×</button>
                    </div>
                    <p class="text-xs text-secondary">El área muestra siempre <?php echo (int) $capacity; ?> bloques. Usa el control ⇄ de una tarjeta para cambiarla.</p>
                    <ul data-dashboard-grid-widgets="1" class="space-y-2"></ul>
                    <p data-dashboard-grid-status="1" class="label-mono text-[10px] text-secondary" role="status"></p>
                </div>
            </div>
        </div>
        <div
            id="<?php echo $escape($containerId); ?>"
            class="core-mini-dashboard__grid min-w-0"
            data-ds-component="dashboard-layout"
            data-dashboard-layout-mode="selection"
            data-core-mini-dashboard-grid="1"
            data-core-mini-dashboard-capacity="<?php echo (int) $capacity; ?>"
        >
            <?php foreach ($orderedIds as $widgetId): ?>
                <?php $isVisible = in_array($widgetId, $visibleIds, true); ?>
                <?php
                // El tono del KPI se publica también en el slot: `data-ds-accent`
                // resuelve `--ds-accent` en el propio nodo, que es lo que consume
                // el acento lateral de la receta `dashboard.kpi = accented`. El
                // valor permanece en tinta neutra (contrato de CoreKpiCard).
                $slotTone = strtolower(trim((string) ($catalog[$widgetId]['card']['tone'] ?? 'neutral')));
                if (!in_array($slotTone, ['neutral', 'info', 'success', 'warning', 'attention', 'danger', 'special'], true)) {
                    $slotTone = 'neutral';
                }
                ?>
                <article
                    data-layout-item="<?php echo $escape($widgetId); ?>"
                    data-ds-widget-kind="kpi"
                    data-ds-layout-profile="kpi"
                    data-ds-accent="<?php echo $escape($slotTone); ?>"
                    data-ds-surface="card"
                    class="core-mini-dashboard__slot"
                    <?php echo $isVisible ? '' : 'hidden'; ?>
                >
                    <?php
                    $coreKpiCard = $catalog[$widgetId]['card'];
                    include __DIR__ . '/core_kpi_card.php';
                    ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <script data-fragment-script="core-mini-dashboard-<?php echo $escape($containerId); ?>">
    (() => {
        const containerId = <?php echo json_encode($containerId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const versioned = (path) => {
            const version = String(window.CRM_ASSET_VERSION || '').trim();
            return path + (path.includes('?') ? '&' : '?') + 'v=23' + (version ? '&build=' + encodeURIComponent(version) : '');
        };
        const runtimeReady = () => Boolean(window.CoreDashboardGrid
            && Number(window.CoreDashboardGrid.version || 0) >= 23
            && typeof window.CoreDashboardGrid.mountSelection === 'function');
        const loadScript = (src) => {
            if (runtimeReady()) return Promise.resolve();
            const current = document.querySelector('script[data-mini-dashboard-script="' + src + '"]');
            if (current) return new Promise((resolve, reject) => {
                current.addEventListener('load', resolve, { once: true });
                current.addEventListener('error', reject, { once: true });
            });
            return new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = src;
                script.async = true;
                script.dataset.miniDashboardScript = src;
                script.onload = resolve;
                script.onerror = () => { script.remove(); reject(new Error('No se pudo cargar el runtime del mini dashboard.')); };
                document.head.appendChild(script);
            });
        };
        const ensureAssets = () => {
            if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
                return window.CRMAssetLoader.load('dashboardGrid')
                    .then(() => loadScript(versioned('assets/js/core-dashboard-grid.js')));
            }
            return loadScript(versioned('assets/js/core-dashboard-grid.js'));
        };
        const boot = () => {
            if (!runtimeReady()) throw new Error('El selector del mini dashboard no está disponible.');
            return window.CoreDashboardGrid.mountSelection({
                containerId: containerId,
                editorId: <?php echo json_encode($editorId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                scope: <?php echo json_encode($scope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                scopeEntityId: <?php echo (int) $scopeEntityId; ?>,
                layoutVersion: <?php echo (int) $layoutVersion; ?>,
                capacity: <?php echo (int) $capacity; ?>,
                replaceOnly: true,
                labels: <?php echo json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                defaultVisibleIds: <?php echo json_encode($visibleIds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            });
        };
        const registry = window.__CRMMiniDashboardInitialization || (window.__CRMMiniDashboardInitialization = {});
        const state = registry[containerId] || (registry[containerId] = { container: null, promise: null });
        const initialize = () => {
            const container = document.getElementById(containerId);
            if (!container || container.dataset.coreDashboardGridMounted === '1') return Promise.resolve();
            if (state.container === container && state.promise) return state.promise;
            let attempt = 0;
            const start = () => {
                attempt += 1;
                return ensureAssets().then(() => {
                    const current = document.getElementById(containerId);
                    if (!current || current !== container || current.dataset.coreDashboardGridMounted === '1') return;
                    const instance = boot();
                    if (!instance || !instance.ready) throw new Error('El mini dashboard no completó su montaje.');
                    return instance.ready.then((mounted) => {
                        if (!mounted || current.dataset.layoutReady !== '1') {
                            throw new Error('El mini dashboard no completó su montaje.');
                        }
                    });
                }).catch((error) => {
                    if (attempt < 2 && document.getElementById(containerId) === container) {
                        return new Promise((resolve) => window.setTimeout(resolve, 80)).then(start);
                    }
                    throw error;
                });
            };
            state.container = container;
            state.promise = start()
                .catch((error) => {
                    console.error('[Mini dashboard]', error);
                    const current = document.getElementById(containerId);
                    if (current === container) current.dataset.coreDashboardGridMounted = '';
                })
                .finally(() => {
                    if (state.container === container) state.promise = null;
                });
            return state.promise;
        };
        initialize();
    })();
    </script>
    <?php
})(
    is_array($coreMiniDashboard ?? null) ? $coreMiniDashboard : [],
    (($coreMiniDashboard['pdo'] ?? null) instanceof PDO)
        ? $coreMiniDashboard['pdo']
        : ((($pdo ?? null) instanceof PDO) ? $pdo : null),
    (int) ($coreMiniDashboard['user_id'] ?? $current_user_id ?? 0),
    isset($coreMiniDashboard['group_id'])
        ? (int) $coreMiniDashboard['group_id']
        : (isset($current_group_id) ? (int) $current_group_id : null)
);
