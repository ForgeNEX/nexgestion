<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_sidebar.php - Configuración global de estructura sidebar
require_once __DIR__ . '/partials/config_ui.php';

if (!isset($gestor_modulos)) {
    require_once __DIR__ . '/../db.php';
    $gestor_modulos = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__));
}

$sidebar_menu_items = $gestor_modulos->obtenerOpcionesConfiguracionSidebar(isset($current_group_id) ? (int) $current_group_id : null);
$sidebar_icon_catalog = $gestor_modulos->obtenerCatalogoIconosSidebar();
// Esta pantalla gobierna la ESTRUCTURA GLOBAL del menú lateral que pinta
// views/sidebar_menu.php en el cajón móvil. La pestaña "Vista PC" se retiró
// junto con la personalización por usuario del shell ClickUp; queda una sola
// vista y un enlace antiguo a la de escritorio aterriza aquí.
//
// Alcance real, lote "panel del CRM base" (2026-09). El texto anterior decía
// "y, desde CRMUI-061, también en el carril de escritorio" y era FALSO: el
// shell de escritorio consume
// GestorModulos::obtenerNavegacionModular($current_group_id) -sin
// $includeMobileOverrides- y por tanto no veía nada de lo guardado aquí. Hoy
// el reparto es explícito:
//
// - Orden, título, URL, jerarquía e icono: SÓLO el cajón móvil. El rail y el
//   panel contextual derivan su taxonomía del catálogo y de los permisos
//   (src/UI/ClickupSidebarCatalog::CONTEXT_SECTION_BY_VIEW), no de una
//   preferencia guardada.
// - «En el menú»: móvil Y escritorio, vía
//   GestorModulos::obtenerVistasOcultasSidebar(), que views/sidebar_clickup.php
//   aplica al pintar. Ocultar no revoca permisos ni cierra la URL.
//
// Y las entradas del CRM base (vistas de `crm_core` que no son un nodo creado
// a mano) no exponen Padre ni URL: su sitio dentro del menú del CRM lo declara
// el catálogo del núcleo. Se pueden retitular, reordenar, cambiar de icono y
// ocultar, pero no sacar de dentro del bloque del CRM. El guardado lo vuelve a
// imponer en GestorModulos::guardarConfiguracionSidebar(), así que una
// petición fabricada a mano tampoco las reparenta.
$sidebar_mode = 'mobile';

$action_ok = null;
$action_error = null;
$action_message = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $action_ok = $module_action_result['ok'] ?? false;
    $action_error = $module_action_result['error'] ?? null;
    $action_message = (string) ($module_action_result['message'] ?? '');
}
$sidebarTotal = count($sidebar_menu_items);
$sidebarCustomTotal = count(array_filter($sidebar_menu_items, static fn (array $item): bool => !empty($item['is_custom'])));
$sidebarParentedTotal = count(array_filter($sidebar_menu_items, static fn (array $item): bool => trim((string) ($item['parent_view'] ?? '')) !== ''));
$sidebarHiddenTotal = count(array_filter($sidebar_menu_items, static fn (array $item): bool => !empty($item['hidden'])));
$moduleHeroTitle = 'BARRA LATERAL';
$moduleHeroDescription = 'Gobierna orden, jerarquía e iconografía del menú lateral móvil, y la visibilidad de cada entrada en móvil y escritorio, sin mezclarlo con la instalación técnica de módulos.';
$moduleHeroActionsHtml = '';
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
?>

<div class="mt-4 space-y-6">
    <nav class="flex flex-wrap gap-2" aria-label="Configuración de barras laterales">
        <a href="admin.php?view=configuracion&section=configuracion_sidebar&sidebar_mode=mobile"
           hx-get="router.php?view=configuracion_sidebar&sidebar_mode=mobile"
           hx-target="#config-seccion" hx-push-url="admin.php?view=configuracion&section=configuracion_sidebar&sidebar_mode=mobile"
           <?php echo ui_selected_attribute($sidebar_mode === 'mobile', 'current'); ?>
           class="<?php echo ui_selectable_classes('chip'); ?> rounded-md border px-4 py-2 label-mono text-[10px]">Vista móvil</a>
    </nav>

    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <?php echo crm_config_ui_stat_card('Entradas', (string) $sidebarTotal, 'Nodos cargados en la estructura lateral.'); ?>
        <?php echo crm_config_ui_stat_card('Nodos', (string) $sidebarCustomTotal, 'Agrupadores manuales sin vista real asociada.', $sidebarCustomTotal > 0 ? 'text-tertiary' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Jerarquía', (string) $sidebarParentedTotal, 'Entradas con padre definido dentro del menú.'); ?>
        <?php echo crm_config_ui_stat_card('Ocultas', (string) $sidebarHiddenTotal, 'Fuera del menú, accesibles por URL con permiso.'); ?>
    </div>

<div data-sidebar-editor="1" class="bg-surface rounded-[1.75rem] border border-secondary/10 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] overflow-hidden">
    <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20 flex items-center gap-2">
        <h3 class="text-xl font-display font-bold tracking-tight text-primary uppercase mt-1">Estructura de menús</h3>
        <?php echo crm_config_ui_tooltip('Este ajuste es independiente del instalador de módulos. Orden, jerarquía padre/hijo, título, URL e icono afectan al menú lateral móvil. «En el menú» afecta también al escritorio: ocultar una entrada la retira del menú, pero no revoca permisos ni cierra su URL. Las entradas del CRM base no se pueden reparentar ni cambiar de URL, sólo retitular, reordenar, reiconizar y ocultar.'); ?>
    </div>

    <?php if ($action_ok === true): ?>
        <div class="mx-6 mt-4 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($action_message !== '' ? $action_message : 'Configuración guardada correctamente.'); ?>">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($action_message !== '' ? $action_message : 'Configuración guardada correctamente.'); ?></p>
        </div>
    <?php elseif ($action_error): ?>
        <div class="mx-6 mt-4 rounded-2xl border border-red-500/30 bg-red-500/10 px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $action_error); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s($action_error); ?></p>
        </div>
    <?php endif; ?>

    <div class="p-6">
        <?php if (empty($sidebar_menu_items)): ?>
            <div class="border border-secondary/10 rounded-md p-6">
                <p class="label-mono text-[10px] text-secondary">No hay vistas de menú disponibles para configurar.</p>
            </div>
        <?php else: ?>
            <form
                hx-post="router.php?view=configuracion_sidebar&action=save_sidebar_menu"
                hx-target="#config-seccion"
                hx-swap="innerHTML"
                class="space-y-3"
            >
                <div class="overflow-x-auto border border-secondary/10 rounded-md">
                    <table class="w-full text-left border-collapse table-fixed">
                        <thead>
                            <tr class="bg-neutral/40 border-b border-secondary/10">
                                <th class="w-[3%] px-2 py-3 label-mono text-secondary">↕</th>
                                <th class="w-[15%] px-4 py-3 label-mono text-secondary">Vista</th>
                                <th class="w-[18%] px-4 py-3 label-mono text-secondary">Título</th>
                                <th class="w-[16%] px-4 py-3 label-mono text-secondary">URL</th>
                                <th class="w-[8%] px-4 py-3 label-mono text-secondary">Orden</th>
                                <th class="w-[18%] px-4 py-3 label-mono text-secondary">Padre</th>
                                <th class="w-[10%] px-4 py-3 label-mono text-secondary">Icono</th>
                                <th class="w-[8%] px-4 py-3 label-mono text-secondary">En el menú</th>
                                <th class="w-[4%] px-4 py-3 label-mono text-secondary">Acc.</th>
                            </tr>
                        </thead>
                        <tbody id="sidebar-config-rows" class="divide-y divide-secondary/10">
                            <?php foreach ($sidebar_menu_items as $sidebar_item): ?>
                                <?php
                                $sidebar_view = (string) ($sidebar_item['view'] ?? '');
                                $sidebar_title = (string) ($sidebar_item['title'] ?? $sidebar_view);
                                $sidebar_url = trim((string) ($sidebar_item['url'] ?? ''));
                                if ($sidebar_url === '') {
                                    $sidebar_url = 'router.php?view=' . $sidebar_view;
                                }
                                if ($sidebar_view === '') {
                                    continue;
                                }
                                $sidebar_is_custom = (bool) ($sidebar_item['is_custom'] ?? false);
                                // Entrada del CRM base: vista de `crm_core` que no es un nodo
                                // creado a mano. Ni Padre ni URL se editan (ver cabecera).
                                $sidebar_is_base_crm = !empty($sidebar_item['is_core']) && !$sidebar_is_custom;
                                $sidebar_is_settings_entry = !empty($sidebar_item['is_settings_entry']);
                                $sidebar_order = (int) ($sidebar_item['order'] ?? 999);
                                $sidebar_parent = strtolower(trim((string) ($sidebar_item['parent_view'] ?? '')));
                                $sidebar_icon_key = strtolower(trim((string) ($sidebar_item['icon_key'] ?? 'file')));
                                $sidebar_visible = empty($sidebar_item['hidden']);
                                ?>
                                <tr data-sidebar-row="1" draggable="true" data-sidebar-editable-row="1">
                                    <td class="px-2 py-3 text-secondary cursor-move select-none text-center">⋮⋮</td>
                                    <td class="px-4 py-3 sidebar-view-cell">
                                        <p class="text-xs font-semibold text-primary"><?php echo s($sidebar_title); ?></p>
                                        <p class="label-mono text-[9px] text-secondary mt-1 truncate"><?php echo s($sidebar_view); ?></p>
                                        <?php if ($sidebar_is_custom): ?>
                                            <p class="label-mono text-[8px] text-tertiary mt-1">NODO</p>
                                        <?php endif; ?>
                                        <?php if ($sidebar_is_settings_entry): ?>
                                            <p class="label-mono text-[8px] text-tertiary mt-1">AJUSTE</p>
                                        <?php endif; ?>
                                        <input type="hidden" name="items[<?php echo s($sidebar_view); ?>][is_custom]" value="<?php echo $sidebar_is_custom ? 1 : 0; ?>">
                                    </td>
                                    <td class="px-4 py-3">
                                        <input
                                            type="text"
                                            name="items[<?php echo s($sidebar_view); ?>][title]"
                                            value="<?php echo s($sidebar_title); ?>"
                                            class="<?php echo ui_field_classes('text'); ?> text-xs"
                                            <?php echo $sidebar_is_settings_entry ? 'disabled' : ''; ?>
                                        >
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php if ($sidebar_is_settings_entry): ?>
                                            <p class="label-mono text-[9px] text-secondary">Gestionado por Configuración</p>
                                        <?php elseif ($sidebar_is_base_crm): ?>
                                            <p data-sidebar-locked-url="1" class="label-mono text-[9px] text-secondary truncate" title="<?php echo s($sidebar_url); ?>"><?php echo s($sidebar_url); ?></p>
                                            <p class="label-mono text-[8px] text-secondary/70 mt-1">Ruta del CRM base</p>
                                        <?php else: ?>
                                            <input
                                                type="text"
                                                name="items[<?php echo s($sidebar_view); ?>][url]"
                                                value="<?php echo s($sidebar_url); ?>"
                                                class="<?php echo ui_field_classes('text'); ?> text-xs"
                                            >
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <input
                                            type="number"
                                            name="items[<?php echo s($sidebar_view); ?>][order]"
                                            value="<?php echo $sidebar_order; ?>"
                                            min="1"
                                            max="99999"
                                            class="max-w-[112px] text-xs <?php echo ui_field_classes('text'); ?>"
                                            <?php echo $sidebar_is_settings_entry ? 'disabled' : ''; ?>
                                        >
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php if ($sidebar_is_settings_entry): ?>
                                            <p class="label-mono text-[9px] text-secondary">Fijo en Configuración</p>
                                        <?php elseif ($sidebar_is_base_crm): ?>
                                            <?php /* Sin desplegable ni campo oculto: la fila NO manda
                                               parent_view, y guardarConfiguracionSidebar() lo vuelve a
                                               forzar a vacío aunque un POST fabricado lo traiga. */ ?>
                                            <p data-sidebar-locked-parent="1" class="label-mono text-[9px] text-secondary">Fijo en el CRM</p>
                                            <p class="label-mono text-[8px] text-secondary/70 mt-1">Se puede ocultar, no mover de sitio</p>
                                        <?php else: ?>
                                            <select
                                                name="items[<?php echo s($sidebar_view); ?>][parent_view]"
                                                data-core-select
                                                data-core-select-search="true"
                                                data-core-select-placeholder="Padre"
                                                class="min-w-0 text-xs <?php echo ui_field_classes('select'); ?>"
                                            >
                                                <option value="">Sin padre</option>
                                                <?php foreach ($sidebar_menu_items as $parent_option): ?>
                                                    <?php
                                                    $parent_view = (string) ($parent_option['view'] ?? '');
                                                    if ($parent_view === '' || $parent_view === $sidebar_view) {
                                                        continue;
                                                    }
                                                    $parent_title = (string) ($parent_option['title'] ?? $parent_view);
                                                    ?>
                                                    <option value="<?php echo s($parent_view); ?>" <?php echo $sidebar_parent === $parent_view ? 'selected' : ''; ?>>
                                                        <?php echo s($parent_title . ' (' . $parent_view . ')'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <select
                                            name="items[<?php echo s($sidebar_view); ?>][icon]"
                                            data-core-select
                                            data-core-select-search="true"
                                            data-core-select-placeholder="Icono"
                                            class="min-w-0 text-xs <?php echo ui_field_classes('select'); ?>"
                                            <?php echo $sidebar_is_settings_entry ? 'disabled' : ''; ?>
                                        >
                                            <?php foreach ($sidebar_icon_catalog as $icon_key => $_icon_svg): ?>
                                                <option value="<?php echo s($icon_key); ?>" <?php echo $sidebar_icon_key === $icon_key ? 'selected' : ''; ?>>
                                                    <?php echo s($icon_key); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php /* Visibilidad de MENÚ, no permiso: la entrada desaparece del
                                           lateral pero su ruta y su permiso siguen intactos. El hidden
                                           previo sostiene el valor cuando la casilla va desmarcada. */ ?>
                                        <input type="hidden" name="items[<?php echo s($sidebar_view); ?>][visible]" value="0">
                                        <label class="inline-flex items-center gap-2 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                name="items[<?php echo s($sidebar_view); ?>][visible]"
                                                value="1"
                                                class="<?php echo ui_field_classes('choice'); ?>"
                                                <?php echo $sidebar_visible ? 'checked' : ''; ?>
                                            >
                                            <span class="label-mono text-[9px] text-secondary"><?php echo $sidebar_visible ? 'Visible' : 'Oculta'; ?></span>
                                        </label>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <?php if ($sidebar_is_custom): ?>
                                            <button type="button" data-remove-sidebar-row class="<?php echo ui_button_classes('danger', 'sm', true); ?>">×</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <button type="button" id="sidebar-add-node" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
                            Añadir nodo organizador
                        </button>
                        <button
                            type="button"
                            hx-post="router.php?view=configuracion_sidebar&action=reset_sidebar_menu"
                            hx-target="#config-seccion"
                            hx-swap="innerHTML"
                            hx-confirm="¿Restaurar sidebar a fábrica? Se perderán renombres, URLs, orden y jerarquía personalizada."
                            class="<?php echo ui_button_classes('danger', 'sm'); ?>"
                        >
                            Restaurar fábrica
                        </button>
                    </div>
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
                        Guardar estructura sidebar
                    </button>
                </div>
            </form>
            <script>
            (() => {
                const tbody = document.getElementById('sidebar-config-rows');
                const addBtn = document.getElementById('sidebar-add-node');
                if (!tbody || !addBtn) return;
                let seq = 1;
                const iconOptions = <?php echo json_encode(array_keys($sidebar_icon_catalog), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                const parentOptionsHtml = () => {
                    const rows = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                    const options = ['<option value="">Sin padre</option>'];
                    rows.forEach((row) => {
                        const code = row.getAttribute('data-view-code') || '';
                        const titleInput = row.querySelector('input[name*="[title]"]');
                        if (!code) return;
                        const label = (titleInput && titleInput.value ? titleInput.value : code) + ' (' + code + ')';
                        options.push('<option value="' + code.replace(/"/g, '&quot;') + '">' + label.replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</option>');
                    });
                    return options.join('');
                };
                const wireRemove = (ctx) => {
                    ctx.querySelectorAll('[data-remove-sidebar-row]').forEach((btn) => {
                        btn.addEventListener('click', () => {
                            const tr = btn.closest('tr[data-sidebar-row="1"]');
                            if (tr) tr.remove();
                        });
                    });
                };
                const wireInlineRename = (ctx) => {
                    ctx.querySelectorAll('tr[data-sidebar-editable-row="1"] td:nth-child(2)').forEach((nameCell) => {
                        nameCell.addEventListener('dblclick', () => {
                            const tr = nameCell.closest('tr[data-sidebar-row="1"]');
                            if (!tr) return;
                            const titleInput = tr.querySelector('input[name*="[title]"]');
                            if (!(titleInput instanceof HTMLInputElement)) return;
                            titleInput.focus();
                            titleInput.select();
                        });
                    });
                };
                const mountCoreControls = (ctx) => {
                    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
                        window.CoreSelect.mount(ctx);
                    }
                };
                addBtn.addEventListener('click', () => {
                    const code = 'custom_node_' + Date.now() + '_' + (seq++);
                    const iconSelect = iconOptions.map((icon) => '<option value="' + icon + '">' + icon + '</option>').join('');
                    const tr = document.createElement('tr');
                    tr.setAttribute('data-sidebar-row', '1');
                    tr.setAttribute('draggable', 'true');
                    tr.setAttribute('data-view-code', code);
                    tr.setAttribute('data-sidebar-editable-row', '1');
                    tr.innerHTML = `
                        <td class="px-2 py-3 text-secondary cursor-move select-none text-center">⋮⋮</td>
                        <td class="px-4 py-3 sidebar-view-cell">
                            <p class="text-xs font-semibold text-primary">Nuevo nodo</p>
                            <p class="label-mono text-[9px] text-secondary mt-1 truncate">${code}</p>
                            <p class="label-mono text-[8px] text-tertiary mt-1">NODO</p>
                            <input type="hidden" name="items[${code}][is_custom]" value="1">
                        </td>
                        <td class="px-4 py-3"><input type="text" name="items[${code}][title]" value="Nuevo grupo" class="<?php echo ui_field_classes('text'); ?> text-xs"></td>
                        <td class="px-4 py-3"><input type="text" name="items[${code}][url]" value="#" class="<?php echo ui_field_classes('text'); ?> text-xs"></td>
                        <td class="px-4 py-3"><input type="number" name="items[${code}][order]" value="999" min="1" max="99999" class="max-w-[112px] text-xs <?php echo ui_field_classes('text'); ?>"></td>
                        <td class="px-4 py-3"><select name="items[${code}][parent_view]" data-core-select data-core-select-search="true" data-core-select-placeholder="Padre" class="min-w-0 text-xs <?php echo ui_field_classes('select'); ?>">${parentOptionsHtml()}</select></td>
                        <td class="px-4 py-3"><select name="items[${code}][icon]" data-core-select data-core-select-search="true" data-core-select-placeholder="Icono" class="min-w-0 text-xs <?php echo ui_field_classes('select'); ?>">${iconSelect}</select></td>
                        <td class="px-4 py-3"><input type="hidden" name="items[${code}][visible]" value="0"><label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" name="items[${code}][visible]" value="1" checked class="<?php echo ui_field_classes('choice'); ?>"><span class="label-mono text-[9px] text-secondary">Visible</span></label></td>
                        <td class="px-4 py-3 text-right"><button type="button" data-remove-sidebar-row class="<?php echo ui_button_classes('danger', 'sm', true); ?>">×</button></td>
                    `;
                    tbody.appendChild(tr);
                    wireRemove(tr);
                    wireInlineRename(tr);
                    mountCoreControls(tr);
                    wireDnD();
                    recalcOrder();
                });
                const recalcOrder = () => {
                    const rows = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                    rows.forEach((row, idx) => {
                        const orderInput = row.querySelector('input[name*="[order]"]');
                        if (orderInput) orderInput.value = String((idx + 1) * 10);
                    });
                };
                const getRowCode = (row) => String(row.getAttribute('data-view-code') || '').trim().toLowerCase();
                const getParentCode = (row) => {
                    const sel = row.querySelector('select[name*="[parent_view]"]');
                    return String(sel?.value || '').trim().toLowerCase();
                };
                const buildChildrenMap = () => {
                    const rows = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                    const byParent = new Map();
                    rows.forEach((row) => {
                        const code = getRowCode(row);
                        const parent = getParentCode(row);
                        if (!code) return;
                        if (!byParent.has(parent)) byParent.set(parent, []);
                        byParent.get(parent).push(code);
                    });
                    return byParent;
                };
                const getDescendants = (rootCode, byParent) => {
                    const out = [];
                    const walk = (code) => {
                        const children = byParent.get(code) || [];
                        children.forEach((child) => {
                            out.push(child);
                            walk(child);
                        });
                    };
                    walk(rootCode);
                    return out;
                };
                const applyDepthUI = () => {
                    const rows = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                    const rowByCode = new Map();
                    rows.forEach((r) => rowByCode.set(getRowCode(r), r));
                    const byParent = buildChildrenMap();
                    const depthMemo = new Map();
                    const depthOf = (code, guard = new Set()) => {
                        if (!code) return 0;
                        if (depthMemo.has(code)) return depthMemo.get(code);
                        const row = rowByCode.get(code);
                        if (!row) return 0;
                        const parent = getParentCode(row);
                        if (!parent || guard.has(parent)) {
                            depthMemo.set(code, 0);
                            return 0;
                        }
                        guard.add(code);
                        const depth = 1 + depthOf(parent, guard);
                        depthMemo.set(code, depth);
                        return depth;
                    };
                    rows.forEach((row) => {
                        const code = getRowCode(row);
                        const depth = Math.max(0, depthOf(code));
                        const cell = row.querySelector('.sidebar-view-cell');
                        if (cell) {
                            cell.style.paddingLeft = (16 + (depth * 18)) + 'px';
                        }
                        const children = byParent.get(code) || [];
                        row.classList.toggle('has-children', children.length > 0);
                        const titleEl = row.querySelector('.sidebar-view-cell p.text-xs');
                        if (titleEl) {
                            const raw = String(titleEl.textContent || '').replace(/^▾\s*/, '');
                            titleEl.textContent = (children.length > 0 ? '▾ ' : '') + raw;
                        }
                    });
                };
                const collectSubtreeCodes = (rootCode, byParent) => [rootCode, ...getDescendants(rootCode, byParent)];
                const collectSubtreeRows = (rootCode) => {
                    const byParent = buildChildrenMap();
                    const codes = collectSubtreeCodes(rootCode, byParent);
                    const rows = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                    return rows.filter((r) => codes.includes(getRowCode(r)));
                };
                const findLastDescendantRow = (rootCode) => {
                    const rows = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                    const byParent = buildChildrenMap();
                    const codes = new Set(collectSubtreeCodes(rootCode, byParent));
                    let last = null;
                    rows.forEach((r) => {
                        if (codes.has(getRowCode(r))) last = r;
                    });
                    return last;
                };
                let dragSrc = null;
                let dragBlockCodes = [];
                let dragSrcParent = '';
                const wireDnD = () => {
                    const rows = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                    rows.forEach((row) => {
                        if (row.dataset.dndBound === '1') return;
                        row.dataset.dndBound = '1';
                        row.addEventListener('dragstart', (e) => {
                            dragSrc = row;
                            const srcCode = getRowCode(row);
                            const byParent = buildChildrenMap();
                            dragSrcParent = getParentCode(row);
                            // Si es hijo, solo arrastra su propio bloque; si es padre/top-level arrastra todo su subárbol.
                            dragBlockCodes = dragSrcParent !== '' ? [srcCode, ...getDescendants(srcCode, byParent)] : [srcCode, ...getDescendants(srcCode, byParent)];
                            row.classList.add('opacity-50');
                            if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
                        });
                        row.addEventListener('dragend', () => {
                            row.classList.remove('opacity-50');
                            dragBlockCodes = [];
                            dragSrcParent = '';
                        });
                        row.addEventListener('dragover', (e) => {
                            e.preventDefault();
                            row.classList.add('bg-neutral/40');
                        });
                        row.addEventListener('dragleave', () => row.classList.remove('bg-neutral/40'));
                        row.addEventListener('drop', (e) => {
                            e.preventDefault();
                            row.classList.remove('bg-neutral/40');
                            if (!dragSrc || dragSrc === row) return;
                            const targetCode = getRowCode(row);
                            if (dragBlockCodes.includes(targetCode)) return;
                            // Hijos: solo pueden reordenarse dentro de su mismo padre.
                            if (dragSrcParent !== '') {
                                const targetParent = getParentCode(row);
                                if (targetParent !== dragSrcParent) return;
                            }
                            const rowsNow = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                            const blockRows = rowsNow.filter((r) => dragBlockCodes.includes(getRowCode(r)));
                            if (!blockRows.length) return;
                            const frag = document.createDocumentFragment();
                            blockRows.forEach((r) => frag.appendChild(r));
                            const rowsAfterDetach = Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]'));
                            const targetRow = rowsAfterDetach.find((r) => getRowCode(r) === targetCode);
                            if (!targetRow) {
                                tbody.appendChild(frag);
                            } else {
                                tbody.insertBefore(frag, targetRow);
                            }
                            recalcOrder();
                            applyDepthUI();
                        });
                    });
                };
                Array.from(tbody.querySelectorAll('tr[data-sidebar-row="1"]')).forEach((row) => {
                    const code = row.querySelector('p.label-mono')?.textContent?.trim() || '';
                    if (code) row.setAttribute('data-view-code', code);
                });
                wireRemove(document);
                wireInlineRename(document);
                wireDnD();
                applyDepthUI();
                tbody.addEventListener('change', (e) => {
                    const target = e.target;
                    if (target instanceof HTMLSelectElement && target.name.includes('[parent_view]')) {
                        const row = target.closest('tr[data-sidebar-row="1"]');
                        if (row) {
                            const code = getRowCode(row);
                            const subtreeRows = collectSubtreeRows(code);
                            if (subtreeRows.length > 0) {
                                const frag = document.createDocumentFragment();
                                subtreeRows.forEach((r) => frag.appendChild(r));
                                const newParent = String(target.value || '').trim().toLowerCase();
                                if (newParent === '') {
                                    tbody.appendChild(frag);
                                } else {
                                    const anchor = findLastDescendantRow(newParent);
                                    if (anchor && anchor.parentNode === tbody) {
                                        tbody.insertBefore(frag, anchor.nextSibling);
                                    } else {
                                        tbody.appendChild(frag);
                                    }
                                }
                                recalcOrder();
                            }
                        }
                        applyDepthUI();
                    }
                });
            })();
            </script>
        <?php endif; ?>
    </div>
</div>
