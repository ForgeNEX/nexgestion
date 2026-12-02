<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion.php - Panel de configuración central

require_once __DIR__ . '/partials/config_ui.php';
require __DIR__ . '/partials/admin_settings_navigation.php';

$config_mounts = $admin_settings_config_mounts;
$config_entries_visibles = $admin_settings_entries_visibles;
$config_groups_visibles = $admin_settings_groups_visibles;
/*
 * EL ENCABEZADO DICE UNA SOLA COSA, Y QUE SEA UTIL.
 *
 * Decia cuatro veces lo mismo: «Panel de ajustes» encima, «CONFIGURACION» en
 * grande, una `i` que al abrirla explicaba que esto es la configuracion, y una
 * pastilla «ESPACIO ADMIN» a la derecha. Cuatro rotulos para una pantalla cuyo
 * titulo ya se lee en el menu lateral y en la pestaña del navegador. Se queda
 * el titulo y un resumen con el unico dato que el usuario no puede deducir
 * mirando: cuantas secciones ve su grupo.
 */
$config_total_secciones = count($config_entries_visibles);
$config_total_grupos = count($config_groups_visibles);
$config_hero_resumen = $config_total_secciones === 0
    ? 'Tu grupo no tiene secciones habilitadas.'
    : ($config_total_secciones === 1
        ? '1 sección disponible.'
        : $config_total_secciones . ' secciones en ' . $config_total_grupos . ' grupos.');
$requested_config_view = isset($_GET['section']) ? (string) $_GET['section'] : '';
$auditMode = strtolower(trim((string) ($_GET['audit_mode'] ?? '')));
$requested_studio_slug = strtolower(trim((string) ($_GET['studio_slug'] ?? '')));
if ($requested_studio_slug !== '' && !preg_match('/^[a-z0-9][a-z0-9_-]*$/', $requested_studio_slug)) {
    $requested_studio_slug = '';
}
$requested_entity_type = strtolower(trim((string) ($_GET['entity_type'] ?? '')));
if ($requested_entity_type !== '' && !preg_match('/^[a-z0-9_]+(?::[a-z0-9_]+)?$/', $requested_entity_type)) {
    $requested_entity_type = '';
}
$default_config_view = !empty($config_entries_visibles) ? (string) ($config_entries_visibles[0]['view'] ?? '') : '';
if ($requested_config_view !== '') {
    foreach ($config_entries_visibles as $entry) {
        if ((string) ($entry['view'] ?? '') === $requested_config_view) {
            $default_config_view = $requested_config_view;
            break;
        }
    }
}
?>

<div data-admin-settings-shell="1" data-config-spa="1" class="animate-in fade-in slide-in-from-bottom-2 duration-500">
    <div data-admin-settings-hero="1" class="mb-6 flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Configuración</h2>
        <p class="text-sm text-secondary"><?php echo s($config_hero_resumen); ?></p>
    </div>

    <div data-admin-settings-layout="1" class="grid grid-cols-1 xl:grid-cols-12 gap-6 min-w-0">
        <aside data-admin-settings-nav="1" data-scroll-allow-top="1" class="admin-rail-surface xl:col-span-3 rounded-[1.75rem] p-4 h-fit min-w-0">
            <div class="mb-3 flex items-center justify-between gap-3 px-1" data-admin-settings-nav-heading>
                <div data-admin-settings-nav-title>
                    <p class="label-mono text-[10px] text-secondary">Navegación admin</p>
                    <p class="text-sm font-semibold text-primary">Secciones del sistema</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <span data-admin-settings-nav-count class="rounded-full px-2.5 py-1 label-mono text-[9px] shadow-[0_10px_24px_-18px_rgba(15,23,42,0.28)] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo (int) count($config_entries_visibles); ?></span>
                    <button type="button" data-admin-settings-compact-toggle aria-expanded="true" aria-label="Contraer navegación de configuración" title="Contraer navegación" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                        <span aria-hidden="true">‹</span>
                    </button>
                </div>
            </div>
            <label class="relative mb-3 block" data-admin-config-search-wrap>
                <span class="sr-only">Buscar un ajuste</span>
                <i <?php echo core_icon_attrs('search', 'pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-secondary'); ?>></i>
                <input
                    type="search"
                    data-admin-config-search
                    autocomplete="off"
                    placeholder="Buscar un ajuste…"
                    aria-label="Buscar un ajuste"
                    class="<?php echo ui_field_classes('text', 'sm'); ?> pl-9">
            </label>
            <p data-admin-config-empty hidden class="px-1 py-6 text-center text-xs text-secondary">Ningún ajuste coincide con esa búsqueda.</p>

            <div class="space-y-4 overflow-x-auto xl:overflow-visible pb-1" data-admin-config-groups>
                <?php foreach ($config_groups_visibles as $group): ?>
                    <section data-admin-config-group="<?php echo s((string) $group['key']); ?>" data-admin-config-group-terms="<?php echo s(mb_strtolower((string) $group['label'], 'UTF-8')); ?>">
                        <p class="mb-2 flex items-center gap-2 px-1 label-mono text-[9px] uppercase tracking-[0.24em] text-secondary" data-admin-config-group-title>
                            <i <?php echo core_icon_attrs((string) $group['icon'], 'h-3.5 w-3.5'); ?>></i>
                            <span data-admin-config-group-label><?php echo s((string) $group['label']); ?></span>
                        </p>
                        <div class="space-y-1.5">
                            <?php foreach ($group['entries'] as $entry): ?>
                                <?php $is_active_entry = ((string) ($entry['view'] ?? '') === $default_config_view); ?>
                                <button
                                    type="button"
                                    data-admin-config-link="1"
                                    data-admin-config-view="<?php echo s((string) ($entry['view'] ?? '')); ?>"
                                    data-admin-config-terms="<?php echo s(\App\UI\AdminSettingsCatalog::searchTerms($entry)); ?>"
                                    title="<?php echo s((string) ($entry['summary'] ?? '')); ?>"
                                    hx-get="router.php?view=<?php echo urlencode((string) ($entry['load_view'] ?? $entry['view'] ?? '')); ?>&section=<?php echo urlencode((string) ($entry['view'] ?? '')); ?>"
                                    hx-target="#config-seccion"
                                    hx-swap="innerHTML"
                                    hx-push-url="admin.php?view=configuracion&section=<?php echo urlencode((string) ($entry['view'] ?? '')); ?>"
                                    <?php echo ui_selected_attribute($is_active_entry, 'current'); ?>
                                    class="<?php echo ui_selectable_classes('row'); ?> flex w-full items-center gap-3 rounded-2xl border px-3 py-2.5 text-left transition-all"
                                >
                                    <i <?php echo core_icon_attrs((string) ($entry['icon'] ?? 'settings'), 'h-4 w-4 shrink-0'); ?>></i>
                                    <span data-admin-config-label="1" data-admin-config-short="<?php echo s(mb_strtoupper(mb_substr((string) ($entry['label'] ?? 'A'), 0, 1, 'UTF-8'), 'UTF-8')); ?>" class="min-w-0 flex-1 truncate text-sm font-medium text-primary"><?php echo s((string) ($entry['label'] ?? 'Ajuste')); ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>

                <?php if (!empty($config_mounts)): ?>
                    <section data-admin-config-group="modulos-externos" data-admin-config-group-terms="modulos externos">
                        <p class="mb-2 flex items-center gap-2 px-1 label-mono text-[9px] uppercase tracking-[0.24em] text-secondary" data-admin-config-group-title>
                            <i <?php echo core_icon_attrs('boxes', 'h-3.5 w-3.5'); ?>></i>
                            <span data-admin-config-group-label>De tus módulos</span>
                        </p>
                        <div class="space-y-1.5">
                            <?php foreach ($config_mounts as $mount): ?>
                                <?php
                                $module_mount = $mount;
                                $module_mount_point = 'admin.settings.modules';
                                $module_mount_target = '#config-seccion';
                                $module_mount_swap = 'innerHTML';
                                $module_mount_path = (string) ($mount['path'] ?? '');
                                if ($module_mount_path === '' || !is_file($module_mount_path)) {
                                    continue;
                                }
                                include $module_mount_path;
                                ?>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </aside>

        <div data-admin-settings-content="1" class="xl:col-span-9 min-w-0 space-y-4">
        <nav data-config-section-index hidden aria-label="Secciones de esta pantalla"
             class="flex flex-wrap items-center gap-1.5 rounded-2xl border border-secondary/10 bg-surface/70 px-3 py-2">
        </nav>

        <section
            id="config-seccion"
            data-config-spa="1"
            data-config-spa-target="1"
            class="min-w-0"
            <?php if ($default_config_view !== ''): ?>
            hx-get="<?php
                $default_config_loader_view = $default_config_view;
                foreach ($config_entries_visibles as $entry) {
                    if ((string) ($entry['view'] ?? '') === $default_config_view) {
                        $default_config_loader_view = (string) ($entry['load_view'] ?? $default_config_view);
                        break;
                    }
                }
                $config_load_query = [
                    'view' => $default_config_loader_view,
                    'section' => $default_config_view,
                ];
                if ($default_config_view === 'configuracion_auditoria' && $auditMode === 'office') {
                    $config_load_query['audit_mode'] = 'office';
                }
                if ($default_config_view === 'configuracion_temas' && $requested_studio_slug !== '') {
                    $config_load_query['studio_slug'] = $requested_studio_slug;
                }
                // Mismo mecanismo que `audit_mode` y `studio_slug`: la superficie
                // elegida en la zona de campos viaja al cargador, para que un
                // enlace profundo recargado siga abriendo la entidad que dice.
                if ($default_config_view === 'configuracion_campos' && $requested_entity_type !== '') {
                    $config_load_query['entity_type'] = $requested_entity_type;
                }
                echo s('router.php?' . http_build_query($config_load_query));
            ?>"
            hx-trigger="load"
            <?php endif; ?>
        >
            <div class="admin-shell-card rounded-[1.5rem] p-6">
                <?php if ($default_config_view !== ''): ?>
                    <p class="label-mono text-[10px] text-secondary">Cargando configuración...</p>
                <?php else: ?>
                    <p class="label-mono text-[10px] text-secondary">Tu grupo no tiene secciones de configuración habilitadas.</p>
                <?php endif; ?>
            </div>
        </section>
        </div>
    </div>
</div>

<script data-fragment-script="configuracion-admin-nav">
(function () {
    const root = document.getElementById('main-content');
    if (!(root instanceof HTMLElement) || root.dataset.adminConfigNavBound === '1') {
        return;
    }
    root.dataset.adminConfigNavBound = '1';

    const applyActiveState = function (activeView) {
        root.querySelectorAll('[data-admin-config-link="1"]').forEach(function (node) {
            const isActive = String(node.getAttribute('data-admin-config-view') || '') === String(activeView || '');
            // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
            node.setAttribute('aria-current', isActive ? 'page' : 'false');
        });
    };

    const compactStorageKey = 'nxg_admin_settings_nav_compact_v1';
    const applyCompactState = function (compact) {
        root.querySelectorAll('[data-admin-settings-shell="1"]').forEach(function (shell) {
            shell.classList.toggle('is-compact', compact);
            const toggle = shell.querySelector('[data-admin-settings-compact-toggle]');
            if (toggle instanceof HTMLButtonElement) {
                toggle.setAttribute('aria-expanded', compact ? 'false' : 'true');
                toggle.setAttribute('aria-label', compact ? 'Expandir navegación de configuración' : 'Contraer navegación de configuración');
                toggle.setAttribute('title', compact ? 'Expandir navegación' : 'Contraer navegación');
                const icon = toggle.querySelector('span');
                if (icon) icon.textContent = compact ? '›' : '‹';
            }
        });
    };

    /*
     * BUSCADOR DE AJUSTES. Filtra en el cliente contra
     * `data-admin-config-terms`, que el catalogo ya publica normalizado -sin
     * acentos y con la jerga incluida-, asi que «webhook», «mcp» o «rgpd»
     * llevan a su seccion aunque la etiqueta no use esa palabra. No toca el
     * enrutado: solo oculta lo que no coincide, y un grupo sin resultados se
     * oculta entero para que no queden cabeceras huerfanas.
     */
    const normalizar = function (texto) {
        return String(texto || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
    };

    const aplicarBusqueda = function (consulta) {
        const termino = normalizar(consulta);
        let visibles = 0;
        root.querySelectorAll('[data-admin-config-group]').forEach(function (grupo) {
            let visiblesEnGrupo = 0;
            grupo.querySelectorAll('[data-admin-config-link="1"]').forEach(function (boton) {
                const terminos = normalizar(boton.getAttribute('data-admin-config-terms') || boton.textContent);
                const coincide = termino === '' || terminos.indexOf(termino) !== -1;
                boton.hidden = !coincide;
                if (coincide) visiblesEnGrupo++;
            });
            grupo.hidden = visiblesEnGrupo === 0;
            visibles += visiblesEnGrupo;
        });
        root.querySelectorAll('[data-admin-config-empty]').forEach(function (aviso) {
            aviso.hidden = visibles !== 0;
        });
    };

    root.addEventListener('input', function (event) {
        const campo = event.target instanceof Element ? event.target.closest('[data-admin-config-search]') : null;
        if (!campo) return;
        aplicarBusqueda(campo.value);
    });

    root.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        const campo = event.target instanceof Element ? event.target.closest('[data-admin-config-search]') : null;
        if (!(campo instanceof HTMLInputElement) || campo.value === '') return;
        campo.value = '';
        aplicarBusqueda('');
    });

    /*
     * INDICE DE LA PANTALLA ABIERTA.
     *
     * Una seccion de ajustes puede ser larga -`api` tiene DIECISEIS bloques y
     * 3.628 lineas, `general` ONCE-, y hasta ahora la unica forma de llegar a
     * un bloque era desplazarse hasta encontrarlo. El indice se construye SOLO
     * y del lado del cliente leyendo los encabezados que la vista ya escribe,
     * asi que ninguna de las diecisiete vistas tiene que declarar nada y una
     * seccion nueva aparece sin tocar este archivo.
     *
     * Se oculta con menos de tres bloques: para dos, el indice estorba mas de
     * lo que ayuda.
     */
    const construirIndice = function () {
        const indice = root.querySelector('[data-config-section-index]');
        const panel = document.getElementById('config-seccion');
        if (!(indice instanceof HTMLElement) || !(panel instanceof HTMLElement)) return;

        const encabezados = Array.prototype.slice
            .call(panel.querySelectorAll('h3, h4'))
            .filter(function (nodo) {
                const texto = String(nodo.textContent || '').trim();
                return texto !== '' && texto.length <= 60 && nodo.offsetParent !== null;
            });

        indice.textContent = '';
        if (encabezados.length < 3) {
            indice.hidden = true;
            return;
        }

        encabezados.forEach(function (encabezado, posicion) {
            if (!encabezado.id) {
                encabezado.id = 'config-bloque-' + (posicion + 1);
            }
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'rounded-full border border-secondary/15 bg-surface px-2.5 py-1 label-mono text-[9px] uppercase tracking-[0.14em] text-secondary transition-colors hover:border-tertiary/40 hover:text-primary';
            chip.textContent = String(encabezado.textContent || '').trim();
            chip.setAttribute('data-config-section-jump', encabezado.id);
            indice.appendChild(chip);
        });
        indice.hidden = false;
    };

    const getSectionFromLocation = function () {
        try {
            const url = new URL(window.location.href);
            return String(url.searchParams.get('section') || url.searchParams.get('view') || '').trim();
        } catch (_) {
            return '';
        }
    };

    root.addEventListener('click', function (event) {
        const compactToggle = event.target instanceof Element ? event.target.closest('[data-admin-settings-compact-toggle]') : null;
        if (compactToggle instanceof HTMLButtonElement) {
            const shell = compactToggle.closest('[data-admin-settings-shell="1"]');
            const compact = !(shell instanceof HTMLElement && shell.classList.contains('is-compact'));
            applyCompactState(compact);
            try { localStorage.setItem(compactStorageKey, compact ? '1' : '0'); } catch (_) {}
            return;
        }
        const salto = event.target instanceof Element ? event.target.closest('[data-config-section-jump]') : null;
        if (salto instanceof HTMLElement) {
            const destino = document.getElementById(salto.getAttribute('data-config-section-jump') || '');
            if (destino) destino.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }
        const button = event.target instanceof Element ? event.target.closest('[data-admin-config-link="1"]') : null;
        if (!(button instanceof HTMLElement)) return;
        applyActiveState(button.getAttribute('data-admin-config-view') || '');
    });

    document.body.addEventListener('htmx:afterSwap', function (event) {
        const target = event && event.target ? event.target : null;
        if (!(target instanceof HTMLElement)) return;
        if (target.id !== 'config-seccion' && !target.closest('#config-seccion')) return;
        applyActiveState(getSectionFromLocation());
        construirIndice();
    });

    let initialCompact = false;
    try { initialCompact = localStorage.getItem(compactStorageKey) === '1'; } catch (_) {}
    applyCompactState(initialCompact);
    applyActiveState(getSectionFromLocation() || <?php echo json_encode($default_config_view, JSON_UNESCAPED_UNICODE); ?>);
    construirIndice();
})();
</script>
