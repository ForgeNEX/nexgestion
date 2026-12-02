<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Los `use` no se heredan a través de include: el partial declara los suyos.
use App\UI\ClickupSidebarCatalog;
use App\UI\LineMdSidebarIcons;

/**
 * Panel contextual del shell — 224 px, colapsable.
 *
 * Desde CRMUI-020d muestra el MENÚ DEL GRUPO ACTIVO, el que conmuta el rail, en
 * dos pestañas (CRMUI-053): NAVEGACIÓN (las vistas del grupo, con sus
 * contadores) y ACCIONES (altas rápidas y atajos operativos). Una pestaña sin
 * contenido no se renderiza, y si sólo queda una, se pinta directa, sin barra
 * de pestañas. Los flyouts desaparecieron: este panel hace ese trabajo.
 *
 * Sólo renderiza: los grupos llegan resueltos en $context_groups
 * (ClickupSidebarCatalog::buildContextSections + WorkspaceMenuCatalog), el
 * destino de cada entrada de NAVEGACIÓN desde el closure compartido
 * $clickupEntryLink, el de un atajo de ACCIONES desde $clickupActionLink -su
 * URL ya construida por WorkspaceMenuCatalog::actionShortcutsForViews(), sin
 * la reescritura a estado limpio que sí aplica $clickupEntryLink- y el activo
 * desde ClickupSidebarCatalog::isActiveView(). No hay taxonomía, ni href, ni
 * contador, ni permiso, ni consulta declarados aquí.
 *
 * CRMUI-020e retiró el grupo "Fijados" y cada entrada aparece una sola vez
 * en el panel, en su grupo temático. La personalización del sidebar se
 * retiró después por completo: aquí no hay pines, ni arrastre, ni menú
 * contextual. Cada enlace conserva `data-clickup-main-item="1"` y
 * `data-view-id`, que es lo único que lee `__clickupSidebarActiveState`
 * (views/sidebar_clickup.php) para resaltar la vista activa tras un swap
 * HTMX. Un montaje `sidebar.main` (2+ entradas de un
 * módulo externo, o el grupo "Más") se incluye directamente, igual que un
 * montaje `topbar.actions` en ACCIONES: dibuja su propio destino, este
 * partial no lo calcula. Una entrada de "Más" puede traer `_panel_subgroup`
 * para no mezclar módulos sueltos ni grupos del núcleo desbordados; el mismo
 * campo, con el mismo marcado (`.clickup-context-panel__subgroup`,
 * $panelLastActionSubgroup más abajo), reaparece en la lista de ACCIONES
 * (encargo "agrupar por módulo", 2026-09): cuando un grupo del rail reúne
 * varias vistas -p.ej. `crm`, el único núcleo, con las quince vistas de
 * stock-, sus altas rápidas y atajos ya no se pintan en una lista plana:
 * views/sidebar_clickup.php las reparte por la vista que las originó (mismo
 * orden que NAVEGACIÓN) y las etiqueta con la etiqueta de esa vista. Una
 * acción de un módulo (mount `topbar.actions`) no lleva `_panel_subgroup`
 * -no hay una vista de origen clara para atribuirle una-; sigue rindiéndose
 * sin encabezado, tras la lista, como montaje directo.
 *
 * CRMUI-053: NAVEGACIÓN y ACCIONES pasan de dos secciones apiladas a dos
 * PESTAÑAS (geometría calcada de referencias/dashboard.html: contenedor
 * bg-slate-100 p-0.5 rounded-lg, pestaña activa bg-white shadow-xs, con
 * tokens Theme V2 en vez de sus colores). Reparto: NAVEGACIÓN son destinos de
 * área (las vistas del grupo); ACCIONES son cosas que se hacen (altas
 * rápidas) o atajos a un estado concreto
 * (WorkspaceMenuCatalog::actionShortcutsForViews(), sin duplicar lo que ya
 * lista NAVEGACIÓN). Si sólo hay NAVEGACIÓN -ACCIONES vacía- no se pintan
 * pestañas: conmutar entre una sola no tiene sentido.
 *
 * Es superficie de escritorio: por debajo de 1024 px manda el drawer legacy
 * único (admin.php, .lg:hidden), que este partial no toca.
 *
 * Estado: el grupo abierto vive en el x-data de #sidebar-clickup-shell (que el
 * refresco no reemplaza) y se persiste en localStorage; la pestaña activa por
 * grupo y el scroll se restauran aquí con el mismo patrón, leyendo
 * localStorage en x-init (misma clave `sideshell_panel_sections` que ya
 * existía para el estado plegado de las secciones apiladas: CRMUI-053 la
 * reutiliza para la pestaña activa por grupo en vez de abrir una tercera vía
 * de persistencia). No se registra ningún listener global: los que hay viven
 * en el propio nodo, y el estado se pinta por clase para que no parpadee.
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§1 y §3).
 */

/** Clave de grupo lista para una expresión Alpine dentro de un atributo. */
$panelGroupExpr = static function (string $groupKey): string {
    return s((string) json_encode(
        $groupKey,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    ));
};
?>
<aside class="clickup-context-panel"
       data-clickup-context-panel="1"
       aria-label="Menú del grupo activo"
       :inert="!sidebarExpanded"
       x-data="{
            activeTabs: {},
            restoreTabs() {
                try {
                    const raw = localStorage.getItem('sideshell_panel_sections');
                    const parsed = raw ? JSON.parse(raw) : null;
                    this.activeTabs = (parsed && typeof parsed === 'object') ? parsed : {};
                } catch (_) {
                    this.activeTabs = {};
                }
            },
            activeTab(groupKey) {
                const id = String(groupKey || '');
                return this.activeTabs[id] === 'actions' ? 'actions' : 'nav';
            },
            setActiveTab(groupKey, tab) {
                const id = String(groupKey || '');
                const next = tab === 'actions' ? 'actions' : 'nav';
                this.activeTabs[id] = next;
                try { localStorage.setItem('sideshell_panel_sections', JSON.stringify(this.activeTabs)); } catch (_) {}
            },
            restoreScroll() {
                const body = this.$refs.panelBody;
                if (!(body instanceof HTMLElement)) return;
                try {
                    const top = Number(localStorage.getItem('sideshell_panel_scroll') || 0);
                    if (top > 0) body.scrollTop = top;
                } catch (_) {}
            },
            persistScroll() {
                const body = this.$refs.panelBody;
                if (!(body instanceof HTMLElement)) return;
                try { localStorage.setItem('sideshell_panel_scroll', String(Math.round(body.scrollTop))); } catch (_) {}
            }
       }"
       x-init="restoreTabs(); $nextTick(() => restoreScroll());">

    <div class="clickup-context-panel__header">
        <?php foreach ($context_groups as $panelHeaderIndex => $panelHeaderGroup): ?>
            <?php $panelHeaderExpr = $panelGroupExpr((string) $panelHeaderGroup['key']); ?>
            <span class="clickup-context-panel__title<?php echo $panelHeaderIndex === 0 ? ' is-active' : ''; ?>"
                  data-clickup-panel-group-title="<?php echo s((string) $panelHeaderGroup['key']); ?>"
                  :class="{ 'is-active': isSidebarGroup(<?php echo $panelHeaderExpr; ?>) }"><?php echo s((string) $panelHeaderGroup['label']); ?></span>
        <?php endforeach; ?>
        <button type="button"
                class="clickup-context-panel__collapse"
                @click="toggleSidebarExpanded()"
                aria-label="Contraer el panel de navegación"
                title="Contraer el panel">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true" class="clickup-line-md-icon">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 18-6-6 6-6"></path>
            </svg>
        </button>
    </div>

    <div class="clickup-context-panel__body" x-ref="panelBody" @scroll.passive="persistScroll()">
        <?php if ($context_groups === []): ?>
            <p class="clickup-context-panel__empty">No hay accesos disponibles para este grupo.</p>
        <?php endif; ?>
        <?php foreach ($context_groups as $panelGroupIndex => $panelGroup): ?>
            <?php
            $panelGroupKey = (string) $panelGroup['key'];
            $panelGroupExprValue = $panelGroupExpr($panelGroupKey);
            $panelNavKey = $panelGroupKey . ':nav';
            $panelActionsKey = $panelGroupKey . ':actions';
            $panelHasNav = $panelGroup['items'] !== [];
            $panelHasActions = $panelGroup['actions'] !== [] || $panelGroup['action_mounts'] !== [];
            // Dos pestañas sólo si hay algo que conmutar entre ellas; con una
            // sola sección con contenido, esa sección se pinta directa, sin
            // barra de pestañas de una sola opción.
            $panelHasTabs = $panelHasNav && $panelHasActions;
            ?>
            <div class="clickup-context-panel__group<?php echo $panelGroupIndex === 0 ? ' is-active' : ''; ?>"
                 data-clickup-panel-group="<?php echo s($panelGroupKey); ?>"
                 :class="{ 'is-active': isSidebarGroup(<?php echo $panelGroupExprValue; ?>) }">

                <?php if ($panelHasTabs): ?>
                <div class="clickup-context-panel__tabs ui-selectable-track" role="tablist" aria-label="Secciones de <?php echo s((string) $panelGroup['label']); ?>">
                    <?php
                    // CRMUI-053c: la pestana tambien llega activa desde el servidor.
                    // Marcar solo el pane dejaba el contenido visible pero el
                    // indicador apagado tras cada navegacion, porque `sidebarActualizado`
                    // reemplaza el shell y hasta que Alpine remonta ninguna pestana
                    // aparecia seleccionada. Por eso `aria-selected` se imprime ADEMAS
                    // de enlazarse: el atributo estatico cubre el hueco hasta que Alpine
                    // monta, y el enlace lo mantiene despues.
                    //
                    // La piel la pone `.ui-selectable--segment`; `is-active` era una
                    // COPIA del mismo estado que ya expresa `aria-selected`, y su regla
                    // en `views/sidebar_clickup.php` era el segundo origen de la piel.
                    ?>
                    <button type="button"
                            id="clickup-panel-tab-<?php echo s($panelNavKey); ?>"
                            class="clickup-context-panel__tab <?php echo ui_selectable_classes('segment'); ?>"
                            role="tab"
                            aria-controls="clickup-panel-pane-<?php echo s($panelNavKey); ?>"
                            aria-selected="true"
                            :aria-selected="activeTab(<?php echo $panelGroupExprValue; ?>) === 'nav' ? 'true' : 'false'"
                            @click="setActiveTab(<?php echo $panelGroupExprValue; ?>, 'nav')">
                        <span>Navegación</span>
                    </button>
                    <button type="button"
                            id="clickup-panel-tab-<?php echo s($panelActionsKey); ?>"
                            class="clickup-context-panel__tab <?php echo ui_selectable_classes('segment'); ?>"
                            role="tab"
                            aria-controls="clickup-panel-pane-<?php echo s($panelActionsKey); ?>"
                            aria-selected="false"
                            :aria-selected="activeTab(<?php echo $panelGroupExprValue; ?>) === 'actions' ? 'true' : 'false'"
                            @click="setActiveTab(<?php echo $panelGroupExprValue; ?>, 'actions')">
                        <span>Acciones</span>
                    </button>
                </div>
                <?php endif; ?>

                <?php if ($panelHasNav): ?>
                <?php
                // CRMUI-053b: el servidor marca activo el pane por defecto, igual que
                // ya hacia con el grupo. Sin esto el panel llega VACIO: el pane esta
                // oculto por CSS y su unica via de activacion era Alpine, asi que
                // antes de que arranque -o tras un swap que recrea el componente- no
                // se ve nada. Ademas, emitir un segundo atributo `class` dejaba la
                // clase perdida: el navegador conserva el primero e ignora el resto.
                ?>
                <div class="clickup-context-panel__pane is-active"
                     id="clickup-panel-pane-<?php echo s($panelNavKey); ?>"
                     data-clickup-panel-pane="<?php echo s($panelNavKey); ?>"
                     role="tabpanel"
                     aria-labelledby="clickup-panel-tab-<?php echo s($panelNavKey); ?>"
                     <?php if ($panelHasTabs): ?>
                     :class="{ 'is-active': activeTab(<?php echo $panelGroupExprValue; ?>) === 'nav' }"
                     <?php endif; ?>>
                    <div class="clickup-context-panel__list">
                        <?php $panelLastSubgroup = null; ?>
                        <?php foreach ($panelGroup['items'] as $panelEntry): ?>
                            <?php
                            $panelViewId = (string) ($panelEntry['view'] ?? '');
                            if ($panelViewId === '') {
                                continue;
                            }
                            $panelTitle = (string) ($panelEntry['title'] ?? $panelViewId);
                            $panelIsMount = !empty($panelEntry['_panel_is_mount']);
                            $panelMountPath = trim((string) ($panelEntry['_panel_mount_path'] ?? ''));
                            // "Más" (CRMUI-020e) etiqueta cada entrada con el grupo que
                            // la origina —módulo suelto o grupo del núcleo desbordado—,
                            // para no mezclar módulos distintos en una sola lista.
                            $panelSubgroup = trim((string) ($panelEntry['_panel_subgroup'] ?? ''));
                            ?>
                            <?php if ($panelSubgroup !== '' && $panelSubgroup !== $panelLastSubgroup): ?>
                                <p class="clickup-context-panel__subgroup"><?php echo s($panelSubgroup); ?></p>
                                <?php $panelLastSubgroup = $panelSubgroup; ?>
                            <?php endif; ?>
                            <?php if ($panelIsMount && $panelMountPath !== ''): ?>
                                <?php
                                // Un montaje sidebar.main se renderiza por inclusión
                                // directa, igual que un mount topbar.actions en ACCIONES
                                // más abajo: el módulo dibuja su propio <a> con su href
                                // real, no un destino calculado aquí.
                                $module_mount = $panelEntry;
                                $module_mount_point = 'sidebar.main';
                                $module_mount_target = '#main-content';
                                $module_mount_swap = 'innerHTML';
                                ?>
                                <div class="clickup-context-panel__mount" data-clickup-panel-mount="<?php echo s($panelViewId); ?>">
                                    <?php include $panelMountPath; ?>
                                </div>
                            <?php else: ?>
                                <?php
                                $panelLink = $clickupEntryLink($panelEntry);
                                $panelIsActive = ClickupSidebarCatalog::isActiveView($panelViewId, $active_view);
                                $panelIcon = LineMdSidebarIcons::forView($panelViewId);
                                if ($panelIcon === null) {
                                    $panelRawIcon = $iconos_menu[strtolower(trim((string) ($panelEntry['icon_key'] ?? '')))] ?? $default_icon;
                                    $panelIcon = stripos($panelRawIcon, '<svg') !== false
                                        ? $panelRawIcon
                                        : ('<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">' . $panelRawIcon . '</svg>');
                                }
                                $panelIcon = str_replace('w-5 h-5', 'w-4 h-4', $panelIcon);
                                $panelBadge = (int) ($panelEntry['_panel_badge'] ?? 0);
                                $panelCount = $panelEntry['_panel_count'] ?? null;
                                ?>
                                <a href="<?php echo s($panelLink['push_url']); ?>"
                                   <?php if (!$panelLink['skip_htmx']): ?>
                                   hx-get="<?php echo s($panelLink['url']); ?>"
                                   hx-target="#main-content"
                                   hx-push-url="<?php echo s($panelLink['push_url']); ?>"
                                   <?php endif; ?>
                                   @click="sidebarOpen = false"
                                   <?php if ($panelLink['opens_floating']): ?>
                                   data-core-floating-view
                                   data-core-floating-view-url="<?php echo s($panelLink['url'] . (str_contains($panelLink['url'], '?') ? '&' : '?') . 'modal=1'); ?>"
                                   data-core-floating-view-title="<?php echo s($panelLink['floating_title']); ?>"
                                   <?php endif; ?>
                                   data-clickup-main-item="1"
                                   data-view-id="<?php echo s($panelViewId); ?>"
                                   class="clickup-panel-item<?php echo $panelIsActive ? ' is-active' : ''; ?>">
                                    <span class="clickup-panel-item__main">
                                        <span class="clickup-panel-item__icon"><?php echo $panelIcon; ?></span>
                                        <span class="clickup-panel-item__label"><?php echo s($panelTitle); ?></span>
                                    </span>
                                    <?php if ($panelBadge > 0): ?>
                                        <span class="clickup-panel-item__count clickup-panel-item__count--badge"><?php echo (int) min(99, $panelBadge); ?></span>
                                    <?php elseif ($panelCount !== null && (int) $panelCount > 0): ?>
                                        <span class="clickup-panel-item__count"><?php echo (int) $panelCount; ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($panelHasActions): ?>
                <div class="clickup-context-panel__pane"
                     id="clickup-panel-pane-<?php echo s($panelActionsKey); ?>"
                     data-clickup-panel-pane="<?php echo s($panelActionsKey); ?>"
                     role="tabpanel"
                     aria-labelledby="clickup-panel-tab-<?php echo s($panelActionsKey); ?>"
                     <?php if ($panelHasTabs): ?>
                     :class="{ 'is-active': activeTab(<?php echo $panelGroupExprValue; ?>) === 'actions' }"
                     <?php endif; ?>>
                    <div class="clickup-context-panel__list">
                        <?php $panelLastActionSubgroup = null; ?>
                        <?php foreach ($panelGroup['actions'] as $panelAction): ?>
                            <?php
                            // Encargo "agrupar ACCIONES por módulo": cada acción trae
                            // `_panel_subgroup` (views/sidebar_clickup.php) con la etiqueta
                            // de la vista que la originó -misma que ya usa NAVEGACIÓN para
                            // esa vista-. Mismo mecanismo y misma marca (.clickup-context-panel__subgroup)
                            // que ya separa módulos sueltos dentro de "Más", más abajo en
                            // NAVEGACIÓN: no se inventa un segundo patrón de encabezado.
                            $panelActionSubgroup = trim((string) ($panelAction['_panel_subgroup'] ?? ''));
                            ?>
                            <?php if ($panelActionSubgroup !== '' && $panelActionSubgroup !== $panelLastActionSubgroup): ?>
                                <p class="clickup-context-panel__subgroup"><?php echo s($panelActionSubgroup); ?></p>
                                <?php $panelLastActionSubgroup = $panelActionSubgroup; ?>
                            <?php endif; ?>
                            <?php if ((string) ($panelAction['type'] ?? 'quick') === 'link'): ?>
                                <?php $panelActionLink = $clickupActionLink($panelAction); ?>
                                <a href="<?php echo s($panelActionLink['push_url']); ?>"
                                   hx-get="<?php echo s($panelActionLink['url']); ?>"
                                   hx-target="#main-content"
                                   hx-push-url="<?php echo s($panelActionLink['push_url']); ?>"
                                   @click="sidebarOpen = false"
                                   class="clickup-panel-item clickup-panel-item--action">
                                    <span class="clickup-panel-item__main">
                                        <span class="clickup-panel-item__icon"><i data-core-icon="<?php echo s((string) $panelAction['icon']); ?>" class="w-4 h-4" aria-hidden="true"></i></span>
                                        <span class="clickup-panel-item__label"><?php echo s((string) $panelAction['title']); ?></span>
                                    </span>
                                </a>
                            <?php else: ?>
                                <button type="button"
                                        data-quick-create="<?php echo s((string) $panelAction['key']); ?>"
                                        @click="sidebarOpen = false"
                                        class="clickup-panel-item clickup-panel-item--action">
                                    <span class="clickup-panel-item__main">
                                        <span class="clickup-panel-item__icon"><i data-core-icon="<?php echo s((string) $panelAction['icon']); ?>" class="w-4 h-4" aria-hidden="true"></i></span>
                                        <span class="clickup-panel-item__label"><?php echo s((string) $panelAction['label']); ?></span>
                                    </span>
                                </button>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php foreach ($panelGroup['action_mounts'] as $panelActionMount): ?>
                            <?php
                            // Punto de extensión existente: el mount recibe el mismo
                            // contrato que en la topbar, sin una segunda convención.
                            $module_mount = $panelActionMount;
                            $module_mount_point = 'topbar.actions';
                            $module_mount_target = '#main-content';
                            $module_mount_swap = 'innerHTML';
                            $module_mount_view_id = (string) ($panelActionMount['id'] ?? '');
                            $module_mount_title = (string) ($panelActionMount['title'] ?? $module_mount_view_id);
                            $module_mount_path = (string) ($panelActionMount['path'] ?? '');
                            ?>
                            <div class="clickup-context-panel__mount" data-clickup-panel-action-module="<?php echo s((string) ($panelActionMount['slug'] ?? '')); ?>">
                                <?php include $module_mount_path; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</aside>
