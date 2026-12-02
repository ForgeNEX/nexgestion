<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Los `use` no se heredan a través de include: el partial declara el suyo,
// igual que sidebar_clickup_panel.php. Sólo para el método isActiveView() de
// ClickupSidebarCatalog, que resuelve si el logo pinta activo en el primer
// render (más abajo).
use App\UI\ClickupSidebarCatalog;

/**
 * Rail primario del shell — 56 px, siempre visible.
 *
 * Desde CRMUI-020d el rail es un CONMUTADOR DE GRUPOS: cada botón representa un
 * grupo del catálogo (Panel, Espacios, Finanzas — el núcleo de tres pines
 * desde el lote "3 pines oficiales" —, grupos de administrador, módulos
 * externos, Más…) y pulsarlo NO navega, abre el menú de ese grupo en
 * el panel contextual. Por eso son `<button type="button">` sin `href` ni
 * `hx-get`: un icono del conmutador tiene un solo comportamiento. Los destinos
 * de navegación viven en el panel.
 *
 * CRMUI-020e había añadido, ENCIMA del conmutador, una franja corta de
 * accesos directos con los pines del usuario. CRMUI-020g la retiró: con el
 * rail ya sin navegar, un pin y un botón de grupo hacían lo mismo, y varios
 * pines apuntaban al mismo grupo -el rail mostraba botones repetidos que no
 * añadían destino alguno-. Hoy el rail es UNA sola lista de áreas, calcada de
 * referencias/dashboard.html: ningún elemento de este partial navega.
 *
 * La personalización del rail se retiró por completo: no hay pines de
 * usuario, ni arrastre, ni menú contextual, ni orden por usuario. El rail lo
 * determinan el catálogo de módulos instalados y los permisos del grupo, así
 * que este partial ya no pinta atributos de arrastre ni de fijado. Sí
 * conserva `data-clickup-rail-group`: es el conmutador de grupos que leen
 * railGroups()/isSidebarGroup()/setSidebarGroup() en admin.php, navegación,
 * no personalización.
 *
 * Sólo renderiza. Los grupos, sus etiquetas, su icono ya único y sin
 * colisión, su orden natural del catálogo, su familia (`core` = núcleo de
 * tres pines Panel/Espacios/Finanzas; `collateral` = grupos de
 * administrador, módulos externos y "Más") y `divider_before` (bool, dónde
 * va un separador) llegan en $context_groups, resueltos por
 * src/UI/ClickupSidebarCatalog.php (CONTEXT_SECTION_GROUPS,
 * buildContextSections(), assignUniqueAreaIcons()) y
 * src/UI/WorkspaceMenuCatalog.php. Un grupo sin entradas visibles no llega
 * hasta aquí y por tanto no pinta botón. El separador es puramente visual:
 * no inventa taxonomía, sólo lee `divider_before` — nunca compara `family`
 * entre secciones consecutivas, porque los módulos externos y "Más"
 * comparten familia y esa comparación nunca distinguía el separador de
 * antes de "Más".
 *
 * Un solo botón de colapso vive en la cabecera del panel
 * (sidebar_clickup_panel.php, .clickup-context-panel__collapse); el antiguo
 * toggle flotante del rail se retiró en CRMUI-020e. Colapsar hace desaparecer
 * el panel y con él su botón; pulsar cualquier botón de grupo estando
 * colapsado vuelve a expandir el shell con ese grupo (setSidebarGroup en
 * admin.php) — es la única vía para volver a expandir desde el rail.
 * CRMUI-053 retiró el botón de expandir dedicado (.clickup-rail-expand, antes
 * en esta misma posición): era redundante con esa propiedad. En su lugar, el
 * rail pinta el icono de marca (.crm-brand-logo, reutilizado del mismo
 * componente que ya usa la cabecera móvil de admin.php, alimentado por
 * --crm-logo-src/--crm-logo-color declaradas una sola vez en el <body>).
 *
 * El logo es DECORATIVO: no navega ni conmuta. Llego a ser el acceso al
 * Dashboard durante el lote de "un solo pin de CRM", cuando Panel era un pin
 * aparte y hacia falta una vuelta al inicio. Al plegarse Panel dentro del pin
 * del CRM ese destino ya vive en la lista de NAVEGACION, asi que el enlace
 * duplicaba un acceso que esta a un clic y se retiro: dos caminos al mismo
 * sitio en el mismo carril no son un atajo, son ruido.
 *
 * Conserva .clickup-shell, #sidebar-menu-container, x-ref="navViewport",
 * .clickup-nav-track y el guard __clickupSidebarNavigationBindingsAttached.
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§1 y §4).
 */
?>
<aside class="clickup-shell hidden lg:flex fixed inset-y-0 left-0 h-full min-h-0 flex-col shrink-0 transition-transform duration-300 ease-in-out lg:relative lg:translate-x-0"
       :class="sidebarExpanded ? 'is-expanded' : ''">

    <?php
    // Nombre de producto fijo para el rail: no hereda el APP_NAME operativo
    // del tenant, que puede ser una etiqueta abreviada como "CRM".
    $railBrandName = 'NEXGestión';
    ?>
    <div class="clickup-shell__top w-full">
        <span class="clickup-brand-link" title="<?php echo s($railBrandName); ?>">
            <span class="crm-brand-logo crm-brand-logo--sm" aria-hidden="true"></span>
        </span>
    </div>

    <div class="clickup-shell__body">
    <!-- Conmutador de grupos: una sola lista de áreas, sin personalización -->
    <div class="clickup-nav-viewport px-2"
         x-data="{
            navOffset: 0,
            navMaxOffset: 0,
            syncNavBounds() {
                this.$nextTick(() => {
                    const viewport = this.$refs.navViewport;
                    const track = this.$refs.navTrack;
                    if (!(viewport instanceof HTMLElement) || !(track instanceof HTMLElement)) {
                        this.navOffset = 0;
                        this.navMaxOffset = 0;
                        return;
                    }
                    const available = Math.max(0, viewport.clientHeight - 4);
                    const total = Math.max(0, track.scrollHeight);
                    this.navMaxOffset = Math.max(0, total - available);
                    if (this.navOffset > this.navMaxOffset) this.navOffset = this.navMaxOffset;
                    if (this.navOffset < 0) this.navOffset = 0;
                    const shell = this.$root ? this.$root.closest('.clickup-shell') : null;
                    if (shell instanceof HTMLElement) {
                        const freeSpace = Math.max(0, available - total);
                        shell.classList.toggle('is-compact-footer', freeSpace > 140);
                    }
                });
            },
            handleWheel(event) {
                if (!event || this.navMaxOffset <= 0) return;
                const delta = Number(event.deltaY || 0);
                if (delta === 0) return;
                event.preventDefault();
                this.navOffset = Math.max(0, Math.min(this.navMaxOffset, this.navOffset + delta));
            }
         }"
         x-init="
            syncNavBounds();
            window.__clickupSidebarNavigationRuntime = {
                sync: () => { syncNavBounds(); }
            };
            if (!window.__clickupSidebarNavigationBindingsAttached) {
                window.__clickupSidebarNavigationBindingsAttached = true;
                window.addEventListener('resize', () => {
                    if (window.__clickupSidebarNavigationRuntime) window.__clickupSidebarNavigationRuntime.sync();
                });
                document.body.addEventListener('htmx:afterSwap', () => {
                    if (window.__clickupSidebarNavigationRuntime) window.__clickupSidebarNavigationRuntime.sync();
                });
            }
         "
         @wheel="handleWheel($event)">
        <nav x-ref="navViewport" class="relative h-full w-full" id="sidebar-menu-container" aria-label="Grupos de navegación">
            <div x-ref="navTrack" class="clickup-nav-track flex flex-col gap-0.5" :style="'transform: translateY(-' + navOffset + 'px)'">
                <?php foreach ($context_groups as $railGroupIndex => $railGroup): ?>
                    <?php
                    $railGroupKey = (string) $railGroup['key'];
                    // Clave para la expresión Alpine: JSON dentro del atributo, así
                    // que una etiqueta de módulo con comillas no rompe el binding.
                    $railGroupJs = s((string) json_encode(
                        $railGroupKey,
                        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
                    ));
                    $railDestinations = [];
                    foreach ($railGroup['items'] as $railItem) {
                        $destinationTitle = trim((string) ($railItem['title'] ?? $railItem['view'] ?? ''));
                        if ($destinationTitle !== '') {
                            $railDestinations[] = $destinationTitle;
                        }
                    }
                    $railDestinationCount = count($railDestinations);
                    $railPreview = implode(' · ', array_slice($railDestinations, 0, 3));
                    $railRemaining = max(0, $railDestinationCount - 3);
                    if ($railRemaining > 0) {
                        $railPreview .= ' · +' . $railRemaining . ' más';
                    }
                    $railTooltipDetail = $railDestinationCount . ($railDestinationCount === 1 ? ' acceso disponible' : ' accesos disponibles');
                    if ($railPreview !== '') {
                        $railTooltipDetail .= ': ' . $railPreview;
                    }
                    $railSummaryId = 'clickup-rail-summary-' . $railGroupIndex;
                    // Separador: puramente visual, sin taxonomía propia. El
                    // SERVICIO decide dónde va uno (buildContextSections() en
                    // src/UI/ClickupSidebarCatalog.php, campo `divider_before`);
                    // el partial sólo lo lee, ya no lo infiere comparando
                    // `family` entre secciones consecutivas -esa inferencia
                    // nunca distinguía el separador de antes de "Más", porque
                    // módulos y "Más" comparten familia `collateral`-.
                    ?>
                    <?php if ($railGroupIndex > 0 && !empty($railGroup['divider_before'])): ?>
                        <div class="clickup-rail-divider" aria-hidden="true"></div>
                    <?php endif; ?>
                    <button type="button"
                            data-clickup-rail-group="<?php echo s($railGroupKey); ?>"
                            data-core-pines-tooltip="1"
                            data-tooltip-title="<?php echo s((string) $railGroup['label']); ?>"
                            data-tooltip-content="<?php echo s($railTooltipDetail); ?>"
                            data-tooltip-placement="right"
                            data-tooltip-variant="navigation"
                            data-tooltip-click="passthrough"
                            @click="setSidebarGroup(<?php echo $railGroupJs; ?>)"
                            :class="{ 'is-active': isSidebarGroup(<?php echo $railGroupJs; ?>) }"
                            :aria-pressed="isSidebarGroup(<?php echo $railGroupJs; ?>) ? 'true' : 'false'"
                            aria-label="<?php echo s((string) $railGroup['label']); ?>"
                            aria-describedby="<?php echo s($railSummaryId); ?>"
                            class="clickup-main-item<?php echo $railGroupIndex === 0 ? ' is-active' : ''; ?> relative flex items-center gap-2 rounded-xl transition-colors w-full outline-hidden"
                            style="--accent: <?php echo s($clickupGroupAccent($railGroup['items'])); ?>;">
                        <span class="absolute left-0 top-1/2 -translate-y-1/2 h-7 w-[3px] rounded-r-full"
                              style="background: var(--accent); box-shadow: 0 0 10px color-mix(in srgb, var(--accent) 65%, transparent);"></span>
                        <span class="clickup-main-item__icon"><?php echo $clickupGroupIcon((string) $railGroup['icon']); ?></span>
                        <span class="clickup-main-item__label"><?php echo s((string) $railGroup['label']); ?></span>
                        <span id="<?php echo s($railSummaryId); ?>" class="sr-only"><?php echo s($railTooltipDetail); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </nav>
    </div>

    <div class="clickup-shell__footer-wrap w-full px-2">
    <div class="clickup-footer-stack">
        <div class="relative w-full"
             x-data="{ openUser: false }"
             @keydown.escape.window="openUser = false"
             @click.outside="openUser = false">
            <button type="button"
                    @click.stop="openUser = !openUser"
                    :aria-expanded="openUser ? 'true' : 'false'"
                    aria-label="Abrir menú de perfil"
                    data-core-pines-tooltip="1"
                    data-tooltip-title="Perfil"
                    data-tooltip-content="<?php echo s(trim((string) ($current_user_name ?? '')) ?: 'Opciones de cuenta'); ?>"
                    data-tooltip-placement="right"
                    data-tooltip-variant="navigation"
                    data-tooltip-click="passthrough"
                    class="clickup-main-item flex items-center gap-2 rounded-xl transition-colors w-full outline-hidden"
                    style="--accent: <?php echo s($sidebar_default_accent); ?>;">
                <span class="absolute left-0 top-1/2 -translate-y-1/2 h-7 w-[3px] rounded-r-full"
                      style="background: var(--accent);"></span>
                <span class="clickup-main-item__icon">
                    <span class="clickup-profile-avatar">
                        <img src="<?php echo s($current_user_avatar_url ?? ''); ?>" alt="<?php echo s($current_user_name ?? ''); ?>" class="w-full h-full object-cover">
                    </span>
                </span>
                <span class="clickup-main-item__label">Perfil</span>
            </button>
            <!-- User Menu -->
            <div x-show="openUser"
                 x-cloak
                 x-transition:enter="transition ease-out duration-140"
                 x-transition:enter-start="opacity-0 translate-y-1 scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                 x-transition:leave="transition ease-in duration-100"
                 x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                 x-transition:leave-end="opacity-0 translate-y-1 scale-95"
                 class="core-pines-navmenu absolute flex flex-col w-56 p-1 text-slate-200 origin-bottom-left"
                 style="z-index:421;">
                <div class="px-3 py-2 border-b border-white/10 mb-1">
                    <p class="text-xs font-bold text-white truncate uppercase"><?php echo s($current_user_name ?? ''); ?></p>
                    <p class="text-[9px] text-slate-400 truncate font-mono uppercase"><?php echo s($current_group_name ?? ''); ?></p>
                </div>
                <a href="admin.php?view=perfil"
                   hx-get="router.php?view=perfil"
                   hx-target="#main-content"
                   hx-push-url="admin.php?view=perfil"
                   @click="sidebarOpen = false"
                   class="core-pines-navmenu__item px-3 py-2 text-xs rounded-lg hover:bg-white/10 transition-colors flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-slate-300"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                    Mi perfil
                </a>
                <?php if ($canClickupConfig): ?>
                <a href="admin.php?view=configuracion"
                   hx-get="router.php?view=configuracion"
                   hx-target="#main-content"
                   hx-push-url="admin.php?view=configuracion"
                   @click="sidebarOpen = false"
                   class="core-pines-navmenu__item px-3 py-2 text-xs rounded-lg hover:bg-white/10 transition-colors flex items-center gap-2">
                    <i data-core-icon="settings" class="w-4 h-4 text-slate-300"></i>
                    Configuración general
                </a>
                <?php endif; ?>
                <?php if ($canClickupModules): ?>
                <a href="admin.php?view=configuracion&section=configuracion_modulos"
                   hx-get="router.php?view=configuracion&section=configuracion_modulos"
                   hx-target="#main-content"
                   hx-push-url="admin.php?view=configuracion&section=configuracion_modulos"
                   @click="sidebarOpen = false"
                   class="core-pines-navmenu__item px-3 py-2 text-xs rounded-lg hover:bg-white/10 transition-colors flex items-center gap-2">
                    <i data-core-icon="puzzle" class="w-4 h-4 text-slate-300"></i>
                    Módulos e integraciones
                </a>
                <?php endif; ?>
                <button type="button"
                        data-accessibility-open="1"
                        @click="openUser = false; sidebarOpen = false"
                        class="core-pines-navmenu__item w-full px-3 py-2 text-xs rounded-lg hover:bg-white/10 transition-colors flex items-center gap-2 text-left">
                    <i data-core-icon="accessibility" class="w-4 h-4 text-slate-300"></i>
                    Accesibilidad
                </button>

                <?php if ($canClickupApps): ?>
                <div class="px-3 py-1 mt-1 mb-1 border-t border-white/5 pt-2">
                    <p class="text-[9px] text-slate-400 font-mono uppercase tracking-widest">Ecosistema</p>
                </div>

                <a href="admin.php?view=apps"
                   hx-get="router.php?view=apps"
                   hx-target="#main-content"
                   hx-push-url="admin.php?view=apps"
                   @click="sidebarOpen = false"
                   class="core-pines-navmenu__item px-3 py-2 text-xs rounded-lg hover:bg-white/10 transition-colors flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-indigo-400"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                    Mis Aplicaciones
                </a>
                <?php endif; ?>

                <div class="border-t border-white/10 my-1"></div>

                <a href="logout.php" class="core-pines-navmenu__item px-3 py-2 text-xs rounded-lg hover:bg-rose-500/10 text-rose-500 transition-colors flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-rose-500"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                    Cerrar sesión
                </a>
            </div>
        </div>

    </div>
    </div>
    </div>
</aside>
