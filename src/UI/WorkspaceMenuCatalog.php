<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\UI;

/**
 * Catálogo de submenús por vista del workspace (lote CRMUI-020d).
 *
 * Extraído verbatim de views/partials/core_workspace_context_nav.php, donde
 * vivía como $workspace_core_submenus. Desde CRMUI-020d tiene DOS consumidores
 * —los desplegables de la topbar y la sección ACCIONES del panel contextual—,
 * así que aplica "un dato, un dueño": la lista y su filtrado por permisos se
 * declaran aquí una sola vez.
 *
 * Por qué un servicio propio y no un método de ClickupSidebarCatalog: aquél es
 * la fase de datos del sidebar (catálogo modular, jerarquía, pines y
 * contadores, con PDO y caché). Este catálogo es una tabla estática de
 * presentación que sólo depende de $quick_create_allowed —permisos que resuelve
 * admin.php— y del usuario actual; no toca base de datos ni pines. Mezclarlos
 * rompería la frontera datos/render que fija
 * tests/clickup_sidebar_catalog_contract_test.php §5.
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§5).
 */
final class WorkspaceMenuCatalog
{
    /**
     * Permiso (y módulo) que habilita cada acción de alta rápida.
     *
     * ÚNICO sitio donde se declara el mapa. Lo consumen admin.php (topbar,
     * atajos y superficies de creación) y views/sidebar_clickup.php cuando el
     * fragmento del sidebar se re-renderiza desde router.php sin pasar por
     * admin.php: sin este dueño único, el fragmento tendría que repetir el mapa
     * de permisos para pintar la sección ACCIONES del panel.
     */
    public const QUICK_CREATE_PERMISSIONS = [
        'cliente' => ['module' => 'crm_core', 'permission' => 'clientes.crear'],
        'lead' => ['module' => 'crm_core', 'permission' => 'prospectos.crear'],
        'tarea' => ['module' => 'crm_core', 'permission' => 'tareas.crear'],
        'nota' => ['module' => 'crm_core', 'permission' => 'notas.crear'],
        'pizarra' => ['module' => 'crm_core', 'permission' => 'whiteboards.crear'],
        'presupuesto' => ['module' => 'crm_core', 'permission' => 'propuestas_presupuestos.crear'],
        'intranet_post' => ['module' => 'crm_core', 'permission' => 'intranet.crear'],
        'calendar_event' => ['module' => 'crm_core', 'permission' => 'calendario.crear'],
        'formulario' => ['module' => 'formularios', 'permission' => 'formularios_builder.crear'],
        'knowledge_page' => ['module' => 'crm_core', 'permission' => 'knowledge.crear'],
    ];

    /**
     * Resuelve qué altas rápidas puede usar el grupo actual.
     *
     * Una acción de un módulo opcional exige además módulo habilitado y acceso
     * del grupo, no sólo el permiso. Extraído verbatim de admin.php.
     *
     * @param object $gestorModulos instancia de \App\Modulos\GestorModulos
     * @return array<string,bool>
     */
    public static function resolveQuickCreateAllowed(object $gestorModulos, $groupId): array
    {
        $allowed = [];
        foreach (self::QUICK_CREATE_PERMISSIONS as $action => $definition) {
            $module = (string) ($definition['module'] ?? 'crm_core');
            $permission = (string) ($definition['permission'] ?? '');
            $moduleAllowed = $module === 'crm_core'
                || (
                    method_exists($gestorModulos, 'isModuleEnabled')
                    && method_exists($gestorModulos, 'puedeAccederModulo')
                    && $gestorModulos->isModuleEnabled($module)
                    && $gestorModulos->puedeAccederModulo($module, $groupId)
                );
            $allowed[$action] = $moduleAllowed
                && $permission !== ''
                && $gestorModulos->tienePermiso($module, $permission, $groupId);
        }

        return $allowed;
    }

    /**
     * Submenús por vista, ya filtrados por permisos de alta rápida.
     *
     * `type: 'quick'` son ACCIONES (alta rápida, `data-quick-create`);
     * `type: 'link'` son destinos de navegación. Una entrada `quick` sólo
     * sobrevive si $quick_create_allowed la autoriza, exactamente con la misma
     * regla que aplicaba la topbar antes de la extracción.
     *
     * @param array<string,bool> $quickCreateAllowed mapa acción → permitido (admin.php)
     * @return array<string,list<array<string,mixed>>> vista → entradas visibles
     */
    public static function coreSubmenus(array $quickCreateAllowed, int $currentUserId): array
    {
        $recent7d = date('Y-m-d', strtotime('-6 days'));
        $today = date('Y-m-d');

        $submenus = [
            'clientes' => [
                ['type' => 'quick', 'key' => 'cliente', 'label' => 'Nuevo cliente', 'icon' => 'user-plus'],
                ['type' => 'link', 'label' => 'Recientes', 'icon' => 'clock-3', 'params' => ['created_from' => $recent7d, 'page' => 1]],
                ['type' => 'link', 'label' => 'Sin contacto 14 días', 'icon' => 'phone-off', 'params' => ['insight' => 'no_contact_14d', 'page' => 1]],
                ['type' => 'link', 'label' => 'Tareas vencidas', 'icon' => 'triangle-alert', 'params' => ['insight' => 'overdue_task', 'page' => 1]],
                ['type' => 'link', 'label' => 'Próximo en 24 horas', 'icon' => 'clock-alert', 'params' => ['insight' => 'due_24h', 'page' => 1]],
                ['type' => 'link', 'label' => 'Ver todos', 'icon' => 'list', 'params' => ['page' => 1]],
            ],
            'prospectos' => [
                ['type' => 'quick', 'key' => 'lead', 'label' => 'Nuevo prospecto', 'icon' => 'user-round-plus'],
                ['type' => 'link', 'label' => 'Nuevos 7 días', 'icon' => 'sparkles', 'params' => ['modo' => 'lista', 'f_created_from' => $recent7d]],
                ['type' => 'link', 'label' => 'Activos', 'icon' => 'activity', 'params' => ['modo' => 'lista', 'f_status' => 'active']],
                ['type' => 'link', 'label' => 'Ver todos', 'icon' => 'list', 'params' => ['modo' => 'lista']],
            ],
            'tareas' => [
                ['type' => 'quick', 'key' => 'tarea', 'label' => 'Nueva tarea', 'icon' => 'square-check-big'],
                ['type' => 'link', 'label' => 'Mis tareas', 'icon' => 'user-check', 'params' => ['modo' => 'lista', 'assignee_id' => $currentUserId]],
                ['type' => 'link', 'label' => 'Vencidas', 'icon' => 'triangle-alert', 'params' => ['modo' => 'lista', 'dashboard_preset' => 'overdue']],
                ['type' => 'link', 'label' => 'Para hoy', 'icon' => 'calendar-check-2', 'params' => ['modo' => 'lista', 'due_date' => $today]],
                ['type' => 'link', 'label' => 'Calendario', 'icon' => 'calendar-days', 'view' => 'calendario'],
                ['type' => 'link', 'label' => 'Ver todas', 'icon' => 'list', 'params' => ['modo' => 'lista']],
            ],
            'calendario' => [
                ['type' => 'quick', 'key' => 'calendar_event', 'label' => 'Nuevo evento', 'icon' => 'calendar-plus'],
                ['type' => 'link', 'label' => 'Hoy', 'icon' => 'calendar-check-2', 'params' => ['initial_date' => $today]],
                ['type' => 'link', 'label' => 'Abrir agenda', 'icon' => 'calendar-days'],
            ],
            'intranet' => [
                ['type' => 'quick', 'key' => 'intranet_post', 'label' => 'Nueva noticia', 'icon' => 'megaphone'],
                ['type' => 'link', 'label' => 'Dashboard editorial', 'icon' => 'layout-dashboard', 'params' => ['modo' => 'dashboard']],
                ['type' => 'link', 'label' => 'Ver intranet', 'icon' => 'newspaper', 'params' => ['modo' => 'intranet']],
            ],
            'whiteboards' => [
                ['type' => 'quick', 'key' => 'pizarra', 'label' => 'Nuevo tablero', 'icon' => 'presentation'],
                ['type' => 'link', 'label' => 'Ver listado', 'icon' => 'list', 'params' => ['modo' => 'lista']],
                ['type' => 'link', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'params' => ['modo' => 'dashboard']],
            ],
            'notas' => [
                ['type' => 'quick', 'key' => 'nota', 'label' => 'Nueva nota', 'icon' => 'sticky-note'],
                ['type' => 'link', 'label' => 'Lista de notas', 'icon' => 'list', 'params' => ['modo' => 'lista']],
                ['type' => 'link', 'label' => 'Categorías', 'icon' => 'tags', 'params' => ['category_modal' => 1]],
            ],
            'formularios_submissions' => [
                ['type' => 'quick', 'key' => 'formulario', 'label' => 'Nuevo formulario', 'icon' => 'file-plus-2'],
                ['type' => 'link', 'label' => 'Nuevas hoy', 'icon' => 'sparkles', 'params' => ['quick_view' => 'today']],
                ['type' => 'link', 'label' => 'Pendientes', 'icon' => 'clock-3', 'params' => ['quick_view' => 'pending']],
                ['type' => 'link', 'label' => 'Sin asignar', 'icon' => 'user-round-x', 'params' => ['quick_view' => 'unassigned']],
                ['type' => 'link', 'label' => 'Míos', 'icon' => 'user-check', 'params' => ['quick_view' => 'mine']],
                ['type' => 'link', 'label' => 'Bandeja de respuestas', 'icon' => 'list'],
            ],
            'knowledge' => [
                ['type' => 'quick', 'key' => 'knowledge_page', 'label' => 'Nueva página', 'icon' => 'file-plus-2'],
                ['type' => 'link', 'label' => 'Libros', 'icon' => 'library', 'params' => ['modo' => 'bibliotecas']],
                ['type' => 'link', 'label' => 'Artículos', 'icon' => 'book-open', 'params' => ['modo' => 'articulos']],
                ['type' => 'link', 'label' => 'Ver conocimiento', 'icon' => 'list', 'params' => ['modo' => 'lista']],
            ],
            'gestion' => [
                ['type' => 'link', 'label' => 'Abrir gestión', 'icon' => 'briefcase-business'],
            ],
            'propuestas_presupuestos' => [
                ['type' => 'quick', 'key' => 'presupuesto', 'label' => 'Nuevo presupuesto', 'icon' => 'file-plus-2'],
                ['type' => 'link', 'label' => 'Ver presupuestos', 'icon' => 'list'],
            ],
        ];

        foreach ($submenus as $submenuView => $submenuItems) {
            $submenus[$submenuView] = array_values(array_filter(
                $submenuItems,
                static function (array $item) use ($quickCreateAllowed): bool {
                    return ($item['type'] ?? '') !== 'quick' || !empty($quickCreateAllowed[$item['key'] ?? '']);
                }
            ));
        }

        return $submenus;
    }

    /**
     * Acciones de alta rápida (`type: 'quick'`) de un conjunto de vistas.
     *
     * Es la proyección que consume la sección ACCIONES del panel contextual:
     * mismas entradas, mismos permisos y mismo orden que la topbar, sin una
     * segunda declaración. Una acción compartida por dos vistas del grupo
     * aparece una sola vez.
     *
     * Cada entrada devuelta trae además `view` (la vista de self::coreSubmenus()
     * que la origina), añadido aquí para que el panel contextual
     * (views/sidebar_clickup.php) pueda agrupar las acciones de un grupo por
     * módulo afectado -Tareas, Clientes, Prospectos...- sin adivinarlo por
     * `key` ni duplicar el mapa acción→vista. No lo consumía nadie hasta este
     * lote; añadirlo no puede romper un consumidor existente porque sólo
     * ensancha la forma del array, no le quita ninguna clave.
     *
     * @param list<string>       $viewIds vistas del grupo, en orden de render
     * @param array<string,bool> $quickCreateAllowed
     * @return list<array<string,mixed>>
     */
    public static function quickActionsForViews(array $viewIds, array $quickCreateAllowed, int $currentUserId): array
    {
        $submenus = self::coreSubmenus($quickCreateAllowed, $currentUserId);
        $actions = [];
        $seen = [];

        foreach ($viewIds as $viewId) {
            $viewId = strtolower(trim((string) $viewId));
            foreach ($submenus[$viewId] ?? [] as $item) {
                if (($item['type'] ?? '') !== 'quick') {
                    continue;
                }
                $key = (string) ($item['key'] ?? '');
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $item['view'] = $viewId;
                $actions[] = $item;
            }
        }

        return $actions;
    }

    /**
     * Atajos operativos (`type: 'link'` con un filtro o estado concreto) de un
     * conjunto de vistas, para la sección ACCIONES del panel contextual
     * (CRMUI-053).
     *
     * Criterio de reparto entre NAVEGACIÓN y ACCIONES, documentado también en
     * PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md: NAVEGACIÓN son destinos de
     * área (las vistas del grupo, tal cual); ACCIONES son cosas que se hacen
     * (altas rápidas, `type: 'quick'`) o atajos a un estado concreto dentro de
     * una vista. Un `link` sólo cuenta como atajo operativo si declara
     * `params` con al menos una clave distinta de `page` -paginación pura, sin
     * estado propio-: "Ver todos" (sin filtro) es el mismo destino que ya
     * lista NAVEGACIÓN y no se duplica aquí; "Recientes", "Vencidas", "Mis
     * tareas", "Para hoy" o el modo de presentación de una vista
     * (`modo=dashboard` frente a `modo=lista`) sí nombran un estado concreto y
     * entran. Un `link` que apunta a OTRA vista sin filtro (p.ej. "Calendario"
     * dentro de Tareas) tampoco entra: esa vista ya tiene su propio destino en
     * NAVEGACIÓN si pertenece al grupo, y no se inventa un cruce de grupos
     * aquí.
     *
     * Devuelve entradas ya shape-adas para pasar por el mismo mecanismo de
     * destino que usa NAVEGACIÓN (`url`/`_full_page_url` ya resueltos con
     * router.php?view=...&filtro=...): el panel no vuelve a construir la URL,
     * sólo adapta el nombre de los campos (views/sidebar_clickup.php,
     * $clickupActionLink).
     *
     * @param list<string>       $viewIds vistas del grupo, en orden de render
     * @param array<string,bool> $quickCreateAllowed
     * @return list<array<string,mixed>>
     */
    public static function actionShortcutsForViews(array $viewIds, array $quickCreateAllowed, int $currentUserId): array
    {
        $submenus = self::coreSubmenus($quickCreateAllowed, $currentUserId);
        $shortcuts = [];
        $seen = [];

        foreach ($viewIds as $viewId) {
            $viewId = strtolower(trim((string) $viewId));
            foreach ($submenus[$viewId] ?? [] as $item) {
                if (($item['type'] ?? '') !== 'link') {
                    continue;
                }
                $params = is_array($item['params'] ?? null) ? $item['params'] : [];
                $stateParams = array_diff_key($params, ['page' => true]);
                if ($stateParams === []) {
                    // Destino plano, sin estado propio: ya lo cubre NAVEGACIÓN.
                    continue;
                }
                $targetView = strtolower(trim((string) ($item['view'] ?? $viewId)));
                if ($targetView === '') {
                    continue;
                }
                $identity = $targetView . '|' . (string) ($item['label'] ?? '');
                if (isset($seen[$identity])) {
                    continue;
                }
                $seen[$identity] = true;

                $queryParams = ['view' => $targetView] + $params;
                $url = 'router.php?' . http_build_query($queryParams);
                $fullPageUrl = 'admin.php?' . http_build_query($queryParams);
                $anchor = trim((string) ($item['anchor'] ?? ''));
                if ($anchor !== '') {
                    $url .= '#' . rawurlencode($anchor);
                    $fullPageUrl .= '#' . rawurlencode($anchor);
                }

                $shortcuts[] = [
                    'type' => 'link',
                    'view' => $targetView,
                    'title' => (string) ($item['label'] ?? $targetView),
                    'icon' => (string) ($item['icon'] ?? ''),
                    'url' => $url,
                    '_full_page_url' => $fullPageUrl,
                ];
            }
        }

        return $shortcuts;
    }
}
