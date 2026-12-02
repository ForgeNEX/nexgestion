<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\UI;

use PDO;
use Throwable;

require_once __DIR__ . '/LineMdSidebarIcons.php';

/**
 * Fase de datos del sidebar ClickUp.
 *
 * Extraído verbatim de views/sidebar_clickup.php (lote CRMUI-020a) para que el
 * rail y el panel contextual consuman el mismo catálogo, los mismos permisos,
 * y los mismos contadores sin duplicar consultas.
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§5 y §7).
 *
 * La vista sigue siendo la dueña del render: acentos Theme V2, resolución de
 * destino, icono y acento de cada grupo, y el markup no viven aquí.
 */
final class ClickupSidebarCatalog
{
    /**
     * Alias de vista que comparten estado activo con una entrada del catálogo.
     *
     * FUENTE ÚNICA de la regla de "activo": la consume el panel contextual a
     * través de self::isActiveView(). El runtime JavaScript de
     * views/sidebar_clickup.php replica estos mismos alias para reevaluar el
     * activo tras un swap HTMX sin volver al servidor.
     */
    public const ACTIVE_VIEW_ALIASES = [
        'gestion' => ['gestion', 'propuestas_presupuestos'],
        'formularios_submissions' => ['formularios_submissions', 'formularios_manage', 'formularios_builder'],
    ];

    /**
     * Grupos fijos del shell: un botón del rail y un menú del panel por
     * entrada. ÚNICO sitio donde se declara un grupo del "núcleo" (CRM
     * básico). `label` da el nombre del botón y de la cabecera del panel;
     * `icon` es una clave del catálogo de iconos ya existente —primero
     * `LineMdSidebarIcons::forView()`, si no
     * `GestorModulos::obtenerCatalogoIconosSidebar()`—, la misma resolución que
     * usa cualquier entrada del sidebar, de modo que un grupo nunca dibuja un
     * SVG propio; `order` fija la posición en el rail; `family` distingue
     * `core` (CRM básico) de `collateral` (auxiliar: grupos de administrador,
     * módulos externos y "Más"), dato que consume el separador de la propia
     * sección (self::buildContextSections(), campo `divider_before`) y nunca
     * el markup del rail (views/partials/sidebar_clickup_rail.php).
     *
     * Lote "3 pines oficiales" (2026-09): el núcleo deja de ser el CRM básico
     * de cuatro áreas (Espacios/Comercial/Finanzas/Soporte, heredado de
     * referencias/dashboard.html) para ser exactamente tres pines de
     * ONBOARDING del framework -Panel, Espacios, Finanzas-. `comercial` y
     * `soporte` desaparecen como grupos propios: Clientes, Prospectos,
     * Tickets, Conocimiento, Formularios recibidos y Reservas se reparten
     * ahora en Espacios (CONTEXT_SECTION_BY_VIEW), junto al resto de
     * superficies de trabajo compartido. Lo que antes crecía el rail con
     * quince entradas de un negocio ajeno (p.ej. un taller de vehículos
     * viendo Clientes/Prospectos/Agenda del CRM antes que su propio taller)
     * ahora lo hacen los módulos externos, por debajo del primer separador:
     * el rail vuelve a ser un onboarding de tres pines, no un mapa completo
     * del CRM.
     *
     * Lote "un solo pin de CRM" (2026-09, mismo día, decisión explícita del
     * usuario que sustituye al intento intermedio de dos pines): Panel,
     * Espacios y Finanzas se funden en UN ÚNICO grupo núcleo, clave `crm`.
     * Palabras del usuario: "la casa hoy puede englobar todos los menús del
     * CRM, incluyendo gestión, y así el CRM sólo nace con un único icono
     * base, con sus menús de acceso a cada zona; luego cada módulo con más de
     * 1 submenú se monta en el sidebar, y si tiene un único menú, en Más".
     * Con un cliente típico instalando 3-4 módulos propios, el rail queda en
     * 5-6 botones -un pin de CRM más sus módulos-, no en un mapa de 3-4 áreas
     * genéricas del framework antes de llegar a lo suyo: eso es el "problema
     * del onboarding" que este lote resuelve.
     *
     * Etiqueta y clave: `crm`/'CRM', no una resurrección de `panel` ni de
     * `espacios`. Se reutiliza la palabra "CRM" porque YA es la etiqueta de
     * un desplegable existente para este mismo conjunto de vistas -el
     * disparador "CRM" de la topbar (views/partials/core_workspace_context_nav.php,
     * $workspace_core_candidates: Informes, Clientes, Prospectos, Tareas,
     * Agenda, Intranet, Pizarras, Notas, Formularios, Conocimiento, Gestión,
     * Presupuestos-, prácticamente el mismo lote que agrupa este único pin
     * del rail-, así que no es una taxonomía nueva. Su icono es la casa
     * (glifo 'home', vía LineMdSidebarIcons::VIEW_ICONS['dashboard']): es el
     * icono que el usuario llama "la casa" y el que ya tenía Dashboard como
     * vista más reconocible del grupo.
     *
     * Los grupos de módulo (`_sidebar_group_title`, personalización de
     * administrador desde configuracion_sidebar) se insertan dinámicamente en
     * self::CUSTOM_GROUP_ORDER, tras el núcleo, conservando su orden de
     * aparición y usando self::CONTEXT_SECTION_GROUP_ICON; su `family` pasa a
     * `collateral` (antes `core`, ver self::buildContextSections()) así que
     * bajan a vivir bajo el primer separador, con los módulos externos, y
     * desbordan a "Más" igual que ellos -el bloque núcleo queda siempre en
     * exactamente UN botón-. Los botones propios de un módulo externo con
     * 2+ entradas se insertan después, en self::MODULE_GROUP_ORDER_BASE + su
     * orden alfabético por etiqueta visible (ver self::buildContextSections()).
     */
    public const CONTEXT_SECTION_GROUPS = [
        'crm' => ['label' => 'CRM', 'icon' => 'dashboard', 'order' => 20, 'family' => 'core'],
    ];

    /**
     * Icono DESEADO de un grupo de módulo declarado por `_sidebar_group_title`.
     * Con dos o más grupos de administrador, self::assignUniqueAreaIcons()
     * reasigna el sobrante a un glifo libre del catálogo -nunca uno
     * reservado a un grupo núcleo (self::reservedAreaGlyphs()), determinista
     * y estable (CRMUI-020h)-: esta constante es sólo el punto de partida,
     * no el icono final garantizado.
     */
    public const CONTEXT_SECTION_GROUP_ICON = 'folder';

    /**
     * Icono DESEADO del botón propio de un módulo externo cuando su manifiesto
     * no declara `icon` a nivel de módulo Y ninguna de sus entradas declara
     * icon_key. Mismo matiz que CONTEXT_SECTION_GROUP_ICON:
     * self::assignUniqueAreaIcons() puede sustituirlo si colisiona.
     *
     * Desde el lote "icono identificativo por módulo" es el ÚLTIMO recurso: la
     * vía normal es el campo `icon` del manifiesto ($module_icons de
     * self::buildContextSections()).
     */
    public const MODULE_GROUP_ICON = 'file-document';

    /** Clave y etiqueta del grupo de desbordamiento, siempre el último del rail. */
    public const OVERFLOW_GROUP_KEY = 'mas';
    public const OVERFLOW_GROUP_LABEL = 'Más';
    public const OVERFLOW_GROUP_ICON = 'more';

    /** Tope de botones del rail (grupos núcleo + módulos + "Más" incluido). */
    public const RAIL_GROUP_LIMIT = 8;

    /** Posición de los grupos personalizados por admin: tras el núcleo (20), antes de un módulo (100+). */
    private const CUSTOM_GROUP_ORDER = 55;

    /** Base de orden de los botones propios de módulo: siempre tras el núcleo. */
    private const MODULE_GROUP_ORDER_BASE = 100;

    /**
     * Mapa vista → grupo. ÚNICO sitio donde se declara la taxonomía del núcleo
     * (CRM básico): ni el rail ni el panel pueden inventar grupos ni
     * repartos. Sólo cubre vistas Core (`crm_core`); las de un módulo externo
     * se reparten por umbral de entradas, no por este mapa.
     *
     * Una vista Core sin entrada aquí cae en `crm` (reserva, más abajo en
     * buildContextSections()), así que ninguna entrada visible del catálogo
     * puede perderse.
     *
     * Lote "3 pines oficiales" (2026-09): `comercial` y `soporte` desaparecen
     * como grupos propios (ver CONTEXT_SECTION_GROUPS); Clientes, Prospectos,
     * Tickets, Conocimiento, Formularios recibidos y Reservas -que vivían en
     * Comercial y en Soporte- se reasignan a `espacios`, junto al resto de
     * superficies de trabajo compartido del CRM básico.
     *
     * Lote "un solo pin de CRM" (2026-09, mismo día): Panel, Espacios y
     * Finanzas se funden en el único grupo núcleo `crm` (CONTEXT_SECTION_GROUPS).
     * `dashboard` -que en el intento intermedio de este mismo lote quedaba
     * excluido del todo, con el logo como único acceso- entra aquí también:
     * decisión explícita del usuario de que Dashboard sea además una entrada
     * más de NAVEGACIÓN dentro de `crm`, junto al resto de vistas de stock.
     * El logo sigue navegando al Dashboard (views/partials/sidebar_clickup_rail.php)
     * como atajo directo: la duplicación -logo y entrada de lista llevan al
     * mismo sitio- es deliberada, no un descuido.
     *
     * `gestion` ("Gestión y finanzas") es la vista real que resuelve
     * Propuestas, Facturación y Gastos como pestañas por `$_GET['section']`
     * (views/gestion.php); por eso vive en `crm` igual que el resto -ya no
     * tiene un grupo `finanzas` propio-. Finanzas y sus tres secciones
     * (Presupuestos, Facturas, Gastos) con permisos propios son el lote
     * siguiente: aquí `gestion` sigue siendo su única entrada.
     * `propuestas_presupuestos` y `gastos` NO son entradas propias del
     * catálogo -la segunda ni siquiera llega a obtenerNavegacionModular(),
     * tiene `menu => false` en el manifiesto core- así que no se declaran
     * aquí: una clave muerta en este mapa no pinta nada y sólo produce un
     * cubo de sección vacío que buildContextSections() descarta en silencio.
     *
     * `informes` vive en `crm` (CRMUI-053, sin cambio de fondo en este lote,
     * sólo cambia la clave del grupo que lo aloja): es parte de los módulos
     * base del CRM, no un área propia.
     */
    public const CONTEXT_SECTION_BY_VIEW = [
        'dashboard' => 'crm',
        'calendario' => 'crm',
        'tareas' => 'crm',
        'notas' => 'crm',
        'whiteboards' => 'crm',
        'intranet' => 'crm',
        'media' => 'crm',
        'informes' => 'crm',
        'clientes' => 'crm',
        'prospectos' => 'crm',
        'gestion' => 'crm',
        'tickets' => 'crm',
        'knowledge' => 'crm',
        'formularios_submissions' => 'crm',
        'booking_panel' => 'crm',
    ];

    /**
     * Regla de "vista activa" compartida por el rail y el panel contextual.
     */
    public static function isActiveView(string $viewId, string $activeView): bool
    {
        $viewId = strtolower(trim($viewId));
        $activeView = strtolower(trim($activeView));
        if ($viewId === '' || $activeView === '') {
            return false;
        }
        if ($viewId === $activeView) {
            return true;
        }

        return in_array($activeView, self::ACTIVE_VIEW_ALIASES[$viewId] ?? [], true);
    }

    /**
     * Reparto del catálogo ya resuelto en los grupos del shell.
     *
     * Cada grupo devuelto pinta un botón del rail y un menú del panel. Un grupo
     * sin entradas visibles NO se devuelve, así que tampoco pinta botón: el
     * filtrado por permisos ya viene hecho en el catálogo de entrada.
     *
     * No consulta la base de datos ni recalcula catálogo ni permisos:
     * recibe el resultado de buildNavigation() y loadMetrics() y sólo agrupa.
     *
     * Ninguna entrada tiene sección propia por estar en el rail: participa
     * como una más de su grupo temático, igual que cualquier otra (el grupo
     * espejo de pines se retiró en CRMUI-020e y la personalización entera
     * después). Las secciones devueltas forman una partición exacta de
     * $main_items ∪ $more_items ∪ $sidebar_mounts: toda entrada visible
     * aterriza en un único grupo, `dashboard` incluida -entra en `crm` como
     * cualquier otra vista de stock (CONTEXT_SECTION_BY_VIEW); el logo de
     * marca (.crm-brand-logo, views/partials/sidebar_clickup_rail.php) es un
     * atajo adicional al mismo destino, no su sustituto-.
     *
     * Reparto de cada entrada, en este orden de precedencia:
     * 1. Grupo personalizado por administrador (`_sidebar_group_title`,
     *    configuracion_sidebar): se respeta tal cual, sea Core o módulo.
     * 2. Vista Core (`slug` vacío o `crm_core`): self::CONTEXT_SECTION_BY_VIEW,
     *    con `crm` de reserva (CRMUI-053: el grupo `colateral` -sólo
     *    Informes- se retiró; Informes ya está mapeado a `crm`, así que
     *    la reserva sólo protege una vista Core futura sin mapa explícito).
     * 3. Vista o mount de un módulo externo con 2 o más entradas propias
     *    (vistas de menú + mounts `sidebar.main`, contadas por `slug`): botón
     *    propio, con la etiqueta de GestorModulos::obtenerNombresModulos() y el
     *    icon_key de su primera entrada. Estos botones se ordenan entre sí
     *    alfabéticamente por esa misma etiqueta visible -no por `slug` ni por
     *    orden de aparición en el catálogo- vía Collator('es_ES').
     * 4. Vista o mount de un módulo externo con una sola entrada: pasa al
     *    grupo de desbordamiento "Más", etiquetada con el nombre del módulo
     *    (`_panel_subgroup`) para no mezclarse con otros módulos sueltos.
     *
     * Tope del rail: self::RAIL_GROUP_LIMIT botones. El núcleo -exactamente
     * el único grupo `crm` (self::CONTEXT_SECTION_GROUPS)- nunca desborda: su
     * `order` (20) es siempre menor que el de un grupo de administrador
     * (self::CUSTOM_GROUP_ORDER = 55) o un botón de módulo
     * (self::MODULE_GROUP_ORDER_BASE = 100+), así que un recorte por tope
     * sólo puede afectar a grupos de administrador y módulos -nunca al
     * núcleo-, siempre los últimos por ese orden, que pasan a "Más" igual que
     * los módulos de una sola entrada. Con un solo pin de núcleo quedan siete
     * huecos (self::RAIL_GROUP_LIMIT - 1) para módulos y grupos de
     * administrador antes de desbordar a "Más".
     *
     * Cada sección devuelta trae además `divider_before` (bool): lo decide
     * este método, no el markup (views/partials/sidebar_clickup_rail.php sólo
     * lo lee). Como mucho dos secciones lo traen a `true` en toda la lista:
     * la primera sección `family: collateral` (separa el bloque núcleo de
     * grupos de administrador/módulos externos) y "Más" (separa el
     * desbordamiento de lo que sí cupo) -la misma sección si "Más" resulta
     * ser la primera colateral, así que nunca son más de dos separadores.
     *
     * @param list<array<string,mixed>> $main_items     entradas del rail (incluye Dashboard)
     * @param list<array<string,mixed>> $more_items     resto del catálogo raíz
     * @param list<array<string,mixed>> $sidebar_mounts montajes `sidebar.main`, ya filtrados por ruta real
     * @param array<string,array<string,mixed>> $kpis_reales
     * @param array<string,int> $sidebar_badges
     * @param array<string,string> $module_names slug => nombre visible (GestorModulos::obtenerNombresModulos())
     * @param array<string,string> $iconos_menu catálogo heredado de iconos
     *        (GestorModulos::obtenerCatalogoIconosSidebar(), ya resuelto por el
     *        llamador, sin consulta nueva). CRMUI-020h lo usa sólo para saber
     *        si un icono deseado resuelve fuera de la familia Line MD -y por
     *        tanto cuenta como "sin icono real" a efectos de unicidad-, nunca
     *        para pintar: eso lo sigue haciendo la vista.
     * @param array<string,string> $module_icons slug => clave de icono
     *        declarada por el propio módulo en su manifiesto
     *        (GestorModulos::obtenerIconosModulos(), campo `icon` a nivel de
     *        módulo). Es el icono DESEADO del pin de ese módulo y gana al
     *        icon_key de sus entradas; un slug ausente -o con cadena vacía-
     *        deja el comportamiento anterior intacto, así que un módulo de
     *        terceros sin el campo sigue cayendo en el reparto automático.
     *        Como cualquier otro icono deseado, self::assignUniqueAreaIcons()
     *        puede sustituirlo si colisiona con otra sección o si no resuelve.
     * @return list<array{key: string, label: string, icon: string, family: string, divider_before: bool, items: list<array<string,mixed>>}>
     */
    public static function buildContextSections(
        array $main_items,
        array $more_items,
        array $sidebar_mounts,
        array $kpis_reales,
        array $sidebar_badges,
        array $module_names = [],
        array $iconos_menu = [],
        array $module_icons = []
    ): array {
        $decorate = static function (array $entry, bool $isMount) use ($kpis_reales, $sidebar_badges): array {
            $viewId = strtolower(trim((string) ($entry['view'] ?? '')));
            $entry['view'] = $viewId;
            $entry['_panel_is_mount'] = $isMount;
            $entry['_panel_badge'] = (int) ($sidebar_badges[$viewId] ?? 0);
            $entry['_panel_count'] = isset($kpis_reales[$viewId]['v2'])
                ? (int) $kpis_reales[$viewId]['v2']
                : null;

            return $entry;
        };

        $moduleLabel = static function (string $slug) use ($module_names): string {
            $slug = strtolower(trim($slug));
            $label = trim((string) ($module_names[$slug] ?? ''));
            if ($label !== '') {
                return $label;
            }

            return $slug === '' ? 'Módulo' : ucwords(str_replace(['_', '-'], ' ', $slug));
        };

        // Aplana los montajes sidebar.main al mismo formato que una entrada de
        // catálogo. Requiere `path` (ruta real ya resuelta y validada por el
        // llamador, igual que topbar.actions): un montaje sin ruta no cuenta
        // ni se pinta, en vez de fingir una entrada muerta.
        $mountEntries = [];
        foreach ($sidebar_mounts as $mount) {
            $mountId = strtolower(trim((string) ($mount['id'] ?? '')));
            $mountSlug = strtolower(trim((string) ($mount['slug'] ?? '')));
            $mountPath = trim((string) ($mount['path'] ?? ''));
            if ($mountId === '' || $mountSlug === '' || $mountPath === '') {
                continue;
            }
            $mountEntries[] = [
                'view' => $mountId,
                'title' => (string) ($mount['title'] ?? $mountId),
                'slug' => $mountSlug,
                'icon_key' => '',
                'is_core' => false,
                '_panel_mount_path' => $mountPath,
            ];
        }

        // Pasada 1: cuenta las entradas propias (sin grupo de administrador) de
        // cada módulo externo, vistas de menú + mounts, para decidir el umbral.
        $moduleCount = [];
        foreach (array_merge($main_items, $more_items, $mountEntries) as $entry) {
            $viewId = strtolower(trim((string) ($entry['view'] ?? '')));
            if ($viewId === '') {
                continue;
            }
            if (trim((string) ($entry['_sidebar_group_title'] ?? '')) !== '') {
                continue;
            }
            $slug = strtolower(trim((string) ($entry['slug'] ?? '')));
            $isCore = $slug === '' || $slug === 'crm_core' || !empty($entry['is_core']);
            if ($isCore) {
                continue;
            }
            $moduleCount[$slug] = ($moduleCount[$slug] ?? 0) + 1;
        }

        // Pasada 2: reparte cada entrada en su bucket definitivo.
        $buckets = [];
        foreach (array_keys(self::CONTEXT_SECTION_GROUPS) as $sectionKey) {
            $buckets[$sectionKey] = [];
        }
        $groupLabels = [];
        $moduleBuckets = [];
        $moduleOrder = [];
        $singleEntries = [];

        foreach ([[$main_items, false], [$more_items, false], [$mountEntries, true]] as [$source, $isMount]) {
            foreach ($source as $entry) {
                $viewId = strtolower(trim((string) ($entry['view'] ?? '')));
                if ($viewId === '') {
                    continue;
                }
                $decorated = $decorate($entry, $isMount);
                $groupTitle = trim((string) ($entry['_sidebar_group_title'] ?? ''));
                if ($groupTitle !== '') {
                    $sectionKey = 'grupo:' . $groupTitle;
                    $groupLabels[$sectionKey] = $groupTitle;
                    if (!isset($buckets[$sectionKey])) {
                        $buckets[$sectionKey] = [];
                    }
                    $buckets[$sectionKey][] = $decorated;
                    continue;
                }

                $slug = strtolower(trim((string) ($entry['slug'] ?? '')));
                $isCore = $slug === '' || $slug === 'crm_core' || !empty($entry['is_core']);
                if ($isCore) {
                    $sectionKey = self::CONTEXT_SECTION_BY_VIEW[$viewId] ?? 'crm';
                    if (!isset($buckets[$sectionKey])) {
                        $buckets[$sectionKey] = [];
                    }
                    $buckets[$sectionKey][] = $decorated;
                    continue;
                }

                if (($moduleCount[$slug] ?? 0) >= 2) {
                    if (!isset($moduleBuckets[$slug])) {
                        $moduleBuckets[$slug] = [];
                    }
                    $moduleBuckets[$slug][] = $decorated;
                    continue;
                }

                $decorated['_panel_subgroup'] = $moduleLabel($slug);
                $singleEntries[] = $decorated;
            }
        }

        // Orden de los botones propios de módulo: alfabético por la ETIQUETA
        // VISIBLE ($moduleLabel($slug), alimentada por
        // GestorModulos::obtenerNombresModulos()), no por el slug ni por el
        // orden de aparición en el catálogo. El usuario lee "Broker
        // hipotecario", no `broker_hipotecario`, así que el orden del rail
        // debe seguir lo que lee, no un detalle interno de instalación.
        // Collator('es_ES') es el camino principal: ext-intl está instalado
        // en la imagen de producción (Dockerfile) junto a pdo_mysql,
        // mbstring, zip, gd, redis y opcache. Respaldo defensivo por si algún
        // runtime careciera de ext-intl (no es el caso verificado, pero un
        // entorno local o de CI podría no tenerlo): transliterar a ASCII y
        // comparar sin distinguir mayúsculas, en vez de romper con un Error
        // por clase inexistente o caer en el orden crudo de bytes UTF-8 (que
        // dejaría "Álbum" después de "Zeta").
        $moduleSlugsInOrder = array_keys($moduleBuckets);
        if (class_exists('Collator')) {
            $moduleLabelCollator = new \Collator('es_ES');
            usort($moduleSlugsInOrder, static function (string $a, string $b) use ($moduleLabelCollator, $moduleLabel): int {
                return $moduleLabelCollator->compare($moduleLabel($a), $moduleLabel($b));
            });
        } else {
            usort($moduleSlugsInOrder, static function (string $a, string $b) use ($moduleLabel): int {
                $labelA = $moduleLabel($a);
                $labelB = $moduleLabel($b);
                $asciiA = (string) @iconv('UTF-8', 'ASCII//TRANSLIT', $labelA);
                $asciiB = (string) @iconv('UTF-8', 'ASCII//TRANSLIT', $labelB);
                $cmp = strcasecmp($asciiA !== '' ? $asciiA : $labelA, $asciiB !== '' ? $asciiB : $labelB);
                return $cmp !== 0 ? $cmp : strcasecmp($labelA, $labelB);
            });
        }
        $moduleOrder = [];
        foreach ($moduleSlugsInOrder as $moduleSeq => $moduleSlug) {
            $moduleOrder[$moduleSlug] = $moduleSeq;
        }

        // El orden del rail lo manda `order` del mapa de grupos; los grupos de
        // administrador comparten self::CUSTOM_GROUP_ORDER y se ordenan entre sí
        // por aparición (asort es estable desde PHP 8.0). Los botones propios de
        // módulo van siempre después del núcleo, ya en orden alfabético.
        $order = [];
        foreach (self::CONTEXT_SECTION_GROUPS as $sectionKey => $group) {
            $order[$sectionKey] = (int) $group['order'];
        }
        foreach (array_keys($groupLabels) as $sectionKey) {
            $order[$sectionKey] = self::CUSTOM_GROUP_ORDER;
        }
        foreach ($moduleOrder as $slug => $seq) {
            $order['module:' . $slug] = self::MODULE_GROUP_ORDER_BASE + $seq;
        }
        asort($order, SORT_NUMERIC);
        $sequence = array_keys($order);

        $primary = [];
        foreach ($sequence as $sectionKey) {
            if (str_starts_with($sectionKey, 'module:')) {
                $slug = substr($sectionKey, 7);
                $items = $moduleBuckets[$slug] ?? [];
                if ($items === []) {
                    continue;
                }
                // Precedencia del icono del pin de un módulo:
                //
                // 1. `icon` del MANIFIESTO, a nivel de módulo ($module_icons,
                //    GestorModulos::obtenerIconosModulos()). Es lo que el
                //    módulo declara sobre SÍ MISMO, así que manda sobre
                //    cualquier icono de vista.
                // 2. El icon_key de su primera entrada que lo declare
                //    (comportamiento anterior, intacto para los módulos de
                //    terceros que no traen el campo nuevo).
                // 3. self::MODULE_GROUP_ICON.
                //
                // La clave declarada NO se valida aquí contra ningún catálogo:
                // si no resuelve, self::assignUniqueAreaIcons() ya la trata
                // como 'default' y la manda al fondo de reserva, que es
                // exactamente lo que hoy le pasa a un icon_key desconocido.
                $icon = self::MODULE_GROUP_ICON;
                foreach ($items as $moduleItem) {
                    $moduleIcon = trim((string) ($moduleItem['icon_key'] ?? ''));
                    if ($moduleIcon !== '') {
                        $icon = $moduleIcon;
                        break;
                    }
                }
                $manifestIcon = strtolower(trim((string) ($module_icons[$slug] ?? '')));
                if ($manifestIcon !== '') {
                    $icon = $manifestIcon;
                }
                $primary[] = [
                    'key' => $sectionKey,
                    'label' => $moduleLabel($slug),
                    'icon' => $icon,
                    'family' => 'collateral',
                    'items' => $items,
                ];
                continue;
            }

            $items = $buckets[$sectionKey] ?? [];
            if ($items === []) {
                continue;
            }
            $isCustomGroup = isset($groupLabels[$sectionKey]);
            $primary[] = [
                'key' => $sectionKey,
                'label' => $isCustomGroup
                    ? $groupLabels[$sectionKey]
                    : (string) (self::CONTEXT_SECTION_GROUPS[$sectionKey]['label'] ?? $sectionKey),
                'icon' => $isCustomGroup
                    ? self::CONTEXT_SECTION_GROUP_ICON
                    : (string) (self::CONTEXT_SECTION_GROUPS[$sectionKey]['icon'] ?? self::CONTEXT_SECTION_GROUP_ICON),
                // Decisión del usuario (lote "3 pines oficiales"): un grupo
                // personalizado de administrador ya no es núcleo. Antes tenía
                // `family: 'core'` y se pintaba arriba, junto a los pines del
                // CRM, consumiendo cupo del tope; ahora baja a `collateral`,
                // debajo del primer separador, junto a los módulos externos,
                // y desborda a "Más" como ellos. Así el bloque núcleo del
                // rail es siempre exactamente Espacios + Finanzas (lote
                // "logo = inicio": `panel` se retiró también).
                'family' => $isCustomGroup
                    ? 'collateral'
                    : (string) (self::CONTEXT_SECTION_GROUPS[$sectionKey]['family'] ?? 'core'),
                'items' => $items,
            ];
        }

        // Tope de self::RAIL_GROUP_LIMIT botones. Si hay que recortar o ya hay
        // módulos de una sola entrada, "Más" ocupa el último hueco; el resto de
        // los módulos que no caben (siempre los últimos por orden de catálogo,
        // nunca el núcleo) desbordan a "Más" con su grupo original como
        // subcabecera, en una sección separada de los módulos sueltos.
        $needsOverflow = $singleEntries !== [] || count($primary) > self::RAIL_GROUP_LIMIT;
        $budget = $needsOverflow ? self::RAIL_GROUP_LIMIT - 1 : self::RAIL_GROUP_LIMIT;
        $visible = $primary;
        $overflow = [];
        if (count($primary) > $budget) {
            $visible = array_slice($primary, 0, $budget);
            $overflow = array_slice($primary, $budget);
        }

        $sections = $visible;
        if ($needsOverflow) {
            $overflowItems = [];
            foreach ($overflow as $overflowSection) {
                foreach ($overflowSection['items'] as $overflowItem) {
                    $overflowItem['_panel_subgroup'] = $overflowSection['label'];
                    $overflowItems[] = $overflowItem;
                }
            }
            foreach ($singleEntries as $singleItem) {
                $overflowItems[] = $singleItem;
            }
            $sections[] = [
                'key' => self::OVERFLOW_GROUP_KEY,
                'label' => self::OVERFLOW_GROUP_LABEL,
                'icon' => self::OVERFLOW_GROUP_ICON,
                'family' => 'collateral',
                'items' => $overflowItems,
            ];
        }

        // Separadores: el SERVICIO decide dónde va uno, el markup sólo lee
        // `divider_before` (views/partials/sidebar_clickup_rail.php). Antes el
        // partial inferÍa el separador comparando `family` entre secciones
        // consecutivas: eso pinta bien el corte entre el núcleo y todo lo
        // colateral, pero no el de antes de "Más", porque los módulos y "Más"
        // comparten la misma familia y por tanto nunca hay cambio de familia
        // entre ellos. Máximo dos separadores, con independencia del número
        // de módulos instalados:
        // 1. Antes de la PRIMERA sección colateral (el primer grupo de
        //    administrador o módulo externo que sigue al núcleo
        //    Espacios/Finanzas) — separa el bloque fijo del CRM del resto.
        // 2. Antes de "Más" — separa los módulos que sí caben en el rail del
        //    desbordamiento. Si "Más" resulta ser la propia primera sección
        //    colateral (ningún grupo de administrador ni módulo con botón
        //    propio antes de ella, sólo módulos de una entrada que desbordan
        //    directos), las dos reglas marcan la MISMA sección: el booleano
        //    sigue siendo uno solo, así que se pinta un único separador, no
        //    dos pegados sin nada entre medias.
        $firstCollateralDividerAssigned = false;
        foreach ($sections as $sectionIndex => $sectionRow) {
            $sectionIsCollateral = (string) ($sectionRow['family'] ?? 'core') === 'collateral';
            $dividerBefore = false;
            if ($sectionIsCollateral && !$firstCollateralDividerAssigned) {
                $dividerBefore = true;
                $firstCollateralDividerAssigned = true;
            }
            if ($sectionRow['key'] === self::OVERFLOW_GROUP_KEY) {
                $dividerBefore = true;
            }
            $sections[$sectionIndex]['divider_before'] = $dividerBefore;
        }

        // CRMUI-020h: ningún botón del rail puede compartir glifo con otro. El
        // tope de self::RAIL_GROUP_LIMIT ya deja $sections dentro del catálogo
        // de glifos disponibles (80 > 8), así que no hace falta un SVG nuevo.
        $sections = self::assignUniqueAreaIcons($sections, $iconos_menu);

        // El orden es el natural del catálogo. La reordenación por usuario
        // (CRMUI-020h) se retiró con el resto de la personalización del
        // sidebar; "Más" sigue quedando al final por construcción, porque es
        // desbordamiento estructural y se añade el último.

        return $sections;
    }

    /**
     * Catálogo, jerarquía padre/hijo y reparto entre rail y panel "Más".
     *
     * @param list<array<string,mixed>> $menu_modular            catálogo ya filtrado por GestorModulos
     * @param array<string,int>         $sidebar_core_default_order
     * @param list<string>              $sidebar_core_main_views  vistas del rail declaradas
     *        por el catálogo del core; la membresía real es su intersección con
     *        las entradas raíz visibles para el grupo. No hay pines de usuario.
     * @return array{
     *     menu_modular: list<array<string,mixed>>,
     *     root_entries: list<array<string,mixed>>,
     *     children_by_parent: array<string,list<array<string,mixed>>>,
     *     root_entries_by_view: array<string,array<string,mixed>>,
     *     dashboard_entry: array<string,mixed>|null,
     *     rail_views: list<string>,
     *     main_items: list<array<string,mixed>>,
     *     main_views_lookup: array<string,bool>,
     *     more_items: list<array<string,mixed>>
     * }
     */
    public static function buildNavigation(
        array $menu_modular,
        array $sidebar_core_default_order,
        array $sidebar_core_main_views
    ): array {
        $menu_index = [];
        foreach ($menu_modular as $idx => $entry) {
            $viewId = (string) ($entry['view'] ?? '');
            if ($viewId === '') continue;
            $menu_modular[$idx]['_seq'] = $idx;
            $menu_index[$viewId] = true;
        }

        $root_entries = [];
        $children_by_parent = [];
        foreach ($menu_modular as $entry) {
            $viewId = (string) ($entry['view'] ?? '');
            if ($viewId === '') continue;
            $parentView = strtolower(trim((string) ($entry['parent_view'] ?? '')));
            if ($parentView === '' || !isset($menu_index[$parentView]) || $parentView === $viewId) {
                $root_entries[] = $entry;
            } else {
                if (!isset($children_by_parent[$parentView])) {
                    $children_by_parent[$parentView] = [];
                }
                $children_by_parent[$parentView][] = $entry;
            }
        }

        usort($root_entries, static function (array $a, array $b) use ($sidebar_core_default_order): int {
            $va = (string) ($a['view'] ?? '');
            $vb = (string) ($b['view'] ?? '');
            $ra = $sidebar_core_default_order[$va] ?? null;
            $rb = $sidebar_core_default_order[$vb] ?? null;
            if ($ra !== null && $rb !== null) return $ra <=> $rb;
            if ($ra !== null) return -1;
            if ($rb !== null) return 1;
            return ((int) ($a['_seq'] ?? 0)) <=> ((int) ($b['_seq'] ?? 0));
        });

        // MD4-500: el catálogo raíz ya no excluye ninguna superficie de
        // productividad. Tareas, Pizarras, Notas, Intranet, Formularios
        // recibidos y Conocimiento son vistas sueltas y aterrizan en su grupo
        // como cualquier otra entrada visible.

        $root_entries_by_view = [];
        $dashboard_entry = null;
        foreach ($root_entries as $entry) {
            $entryViewId = strtolower(trim((string) ($entry['view'] ?? '')));
            if ($entryViewId === '') {
                continue;
            }
            $root_entries_by_view[$entryViewId] = $entry;
            if ($entryViewId === 'dashboard') {
                $dashboard_entry = $entry;
            }
        }

        // La membresía del rail la decide el CATÁLOGO, no el usuario. De
        // $sidebar_core_main_views -ya filtrado por catálogo instalado y
        // permisos del grupo en el llamador- sobreviven las vistas que
        // existen como entrada raíz visible; Dashboard encabeza el rail
        // siempre y por eso nunca aparece en esta lista. La personalización
        // del sidebar (pines por usuario, arrastre, "aplicar a todos") se
        // retiró por completo: aquí no se lee ninguna preferencia guardada.
        $rail_views = [];
        $rail_seen = [];
        foreach ($sidebar_core_main_views as $candidateViewId) {
            $candidate = strtolower(trim((string) $candidateViewId));
            if ($candidate === '' || $candidate === 'dashboard' || isset($rail_seen[$candidate])) {
                continue;
            }
            if (!isset($root_entries_by_view[$candidate])) {
                continue;
            }
            $rail_seen[$candidate] = true;
            $rail_views[] = $candidate;
        }

        $main_items = [];
        if (is_array($dashboard_entry)) {
            $main_items[] = $dashboard_entry;
        }
        foreach ($rail_views as $railViewId) {
            $main_items[] = $root_entries_by_view[$railViewId];
        }
        $main_views_lookup = [];
        foreach ($main_items as $entry) {
            $main_views_lookup[(string) ($entry['view'] ?? '')] = true;
        }
        $more_items = [];
        foreach ($root_entries as $entry) {
            $viewId = (string) ($entry['view'] ?? '');
            if ($viewId === '' || isset($main_views_lookup[$viewId])) {
                continue;
            }


            $children = $children_by_parent[$viewId] ?? [];
            $rawUrl = trim((string) ($entry['url'] ?? ''));
            $isPlaceholderGroup = !empty($children)
                && ($rawUrl === '#' || (($entry['is_custom'] ?? false) && $rawUrl === ''));

            if ($isPlaceholderGroup) {
                foreach ($children as $child) {
                    $child['_sidebar_group_title'] = (string) ($entry['title'] ?? $viewId);
                    $more_items[] = $child;
                }
                continue;
            }

            $more_items[] = $entry;
        }

        return [
            // $menu_modular se devuelve porque el bloque le añade '_seq' y ese
            // array sigue en el scope de admin.php para core_workspace_context_nav.php.
            'menu_modular' => $menu_modular,
            'root_entries' => $root_entries,
            'children_by_parent' => $children_by_parent,
            'root_entries_by_view' => $root_entries_by_view,
            'dashboard_entry' => $dashboard_entry,
            'rail_views' => $rail_views,
            'main_items' => $main_items,
            'main_views_lookup' => $main_views_lookup,
            'more_items' => $more_items,
        ];
    }

    /**
     * Contadores, recientes y badges del sidebar.
     *
     * Una sola pasada por render, cacheada 15 s por grupo bajo
     * sidebar_clickup:metrics:v2:group:{gid}. Ningún consumidor puede lanzar
     * una segunda tanda de consultas: debe reutilizar este resultado.
     *
     * @return array{
     *     recent_by_view: array<string,list<array<string,mixed>>>,
     *     kpis_reales: array<string,array<string,mixed>>,
     *     sidebar_badges: array<string,int>,
     *     ticketsUnreadForStaff: int
     * }
     */
    public static function loadMetrics(?PDO $pdo, $current_group_id, $current_user_id): array
    {
        $recent_by_view = [
            'clientes' => [],
            'prospectos' => [],
            'tareas' => [],
            'notas' => [],
            'whiteboards' => [],
            'calendario' => [],
            'booking_panel' => [],
            'tickets' => [],
            'media' => [],
            'intranet' => [],
            'knowledge' => [],
            'formularios_submissions' => [],
            'gestion' => [],
        ];
        // 'l2' describe lo que 'v2' realmente cuenta -es lo único que
        // views/partials/sidebar_clickup_panel.php pinta junto a cada entrada
        // ($entry['_panel_count'], ver buildContextSections())-. Para
        // Clientes, Prospectos, Tareas, Tickets, Notas, Medios, Pizarras,
        // Intranet, Formularios y Gestión, 'v2' es el total sin filtrar por
        // estado: "Total". Calendario y Agenda acumulan para siempre, así que
        // ahí 'v2' es lo vigente desde hoy en adelante (incluye hoy, sin
        // límite superior): "Desde hoy". 'v1' y 'l1' no llegan a ningún
        // consumidor (ni el panel ni ninguna otra vista los lee); se
        // conservan documentados por si una superficie futura los necesita.
        $kpis_reales = [
            'clientes' => ['v1' => 0, 'v2' => 0, 'l1' => 'Nuevos', 'l2' => 'Total'],
            'prospectos' => ['v1' => 0, 'v2' => 0, 'l1' => 'Hot', 'l2' => 'Total'],
            'tareas' => ['v1' => 0, 'v2' => 0, 'l1' => 'Para hoy', 'l2' => 'Total'],
            'tickets' => ['v1' => 0, 'v2' => 0, 'l1' => 'Abiertos', 'l2' => 'Total'],
            'calendario' => ['v1' => 0, 'v2' => 0, 'l1' => 'Próximos', 'l2' => 'Desde hoy'],
            'booking_panel' => ['v1' => 0, 'v2' => 0, 'l1' => 'Hoy', 'l2' => 'Desde hoy'],
            'notas' => ['v1' => 0, 'v2' => 0, 'l1' => 'Recientes', 'l2' => 'Total'],
            'whiteboards' => ['v1' => 0, 'v2' => 0, 'l1' => 'Activas', 'l2' => 'Total'],
            'media' => ['v1' => 0, 'v2' => 0, 'l1' => '30d', 'l2' => 'Total'],
            'intranet' => ['v1' => 0, 'v2' => 0, 'l1' => 'Publicadas', 'l2' => 'Total'],
            'knowledge' => ['v1' => 0, 'v2' => 0, 'l1' => 'Páginas', 'l2' => 'Libros'],
            'formularios_submissions' => ['v1' => 0, 'v2' => 0, 'l1' => 'Formularios', 'l2' => 'Total'],
            'gestion' => ['v1' => 0, 'v2' => 0, 'l1' => 'Propuestas', 'l2' => 'Total'],
        ];
        $ticketsUnreadForStaff = isset($current_user_id) ? tickets_unread_count_for_user_cached($pdo, (int) $current_user_id) : 0;
        $sidebar_badges = [
            'tickets' => $ticketsUnreadForStaff,
            'booking_panel' => 0,
        ];

        $sidebarMetricsCacheKey = 'sidebar_clickup:metrics:v2:group:' . (int) ($current_group_id ?? 0);
        $sidebarMetricsCached = false;
        try {
            $sidebarMetrics = app_cache()->get($sidebarMetricsCacheKey);
            if (
                is_array($sidebarMetrics)
                && isset($sidebarMetrics['recent'], $sidebarMetrics['kpis'], $sidebarMetrics['badges'])
                && is_array($sidebarMetrics['recent'])
                && is_array($sidebarMetrics['kpis'])
                && is_array($sidebarMetrics['badges'])
            ) {
                $recent_by_view = $sidebarMetrics['recent'];
                $kpis_reales = $sidebarMetrics['kpis'];
                $sidebar_badges = array_replace($sidebar_badges, $sidebarMetrics['badges']);
                $sidebarMetricsCached = true;
            }
        } catch (Throwable $e) {
            // La navegación no debe depender de que Redis o la caché estén disponibles.
        }

        if (!$sidebarMetricsCached) {
        try {
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'clients')) {
                $st = $pdo->query("SELECT id, name FROM clients ORDER BY id DESC LIMIT 5");
                $recent_by_view['clientes'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                // KPIs Clientes
                $stKpi1 = $pdo->query("SELECT COUNT(*) FROM clients WHERE created_at >= " . (DB_DRIVER === 'sqlite' ? "date('now', '-30 days')" : "DATE_SUB(NOW(), INTERVAL 30 DAY)"));
                $stKpi2 = $pdo->query("SELECT COUNT(*) FROM clients");
                $kpis_reales['clientes']['v1'] = $stKpi1 ? $stKpi1->fetchColumn() : 0;
                $kpis_reales['clientes']['v2'] = $stKpi2 ? $stKpi2->fetchColumn() : 0;
            }
        } catch (Throwable $e) {}
        try {
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'prospects')) {
                $driver = strtolower((string) DB_DRIVER);
                if (function_exists('column_exists') && column_exists($pdo, DB_DRIVER, 'prospects', 'name')) {
                    if ($driver === 'sqlite') {
                        $st = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(name),''), NULLIF(TRIM(email),''), NULLIF(TRIM(phone),''), ('#' || id)) AS name FROM prospects ORDER BY id DESC LIMIT 5");
                    } else {
                        $st = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(name),''), NULLIF(TRIM(email),''), NULLIF(TRIM(phone),''), CONCAT('#', id)) AS name FROM prospects ORDER BY id DESC LIMIT 5");
                    }
                } else {
                    if ($driver === 'sqlite') {
                        $st = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(email),''), NULLIF(TRIM(phone),''), ('#' || id)) AS name FROM prospects ORDER BY id DESC LIMIT 5");
                    } else {
                        $st = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(email),''), NULLIF(TRIM(phone),''), CONCAT('#', id)) AS name FROM prospects ORDER BY id DESC LIMIT 5");
                    }
                }
                $recent_by_view['prospectos'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                // KPIs Prospectos
                $stKpi1 = $pdo->query("SELECT COUNT(*) FROM prospects WHERE status = 'hot'");
                $stKpi2 = $pdo->query("SELECT COUNT(*) FROM prospects");
                $kpis_reales['prospectos']['v1'] = $stKpi1 ? $stKpi1->fetchColumn() : 0;
                $kpis_reales['prospectos']['v2'] = $stKpi2 ? $stKpi2->fetchColumn() : 0;
            }
        } catch (Throwable $e) {}
        try {
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'tasks')) {
                $st = $pdo->query("SELECT id, title FROM tasks ORDER BY COALESCE(updated_at, created_at) DESC LIMIT 5");
                $recent_by_view['tareas'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                // KPIs Tareas
                $tasksOpenWhere = "COALESCE(NULLIF(LOWER(status), ''), 'por_hacer') NOT IN ('completed', 'completada', 'realizada')";
                $taskDueColumn = 'due_date';
                if (function_exists('column_exists') && column_exists($pdo, DB_DRIVER, 'tasks', 'due_at')) {
                    $taskDueColumn = 'due_at';
                } elseif (!(function_exists('column_exists') && column_exists($pdo, DB_DRIVER, 'tasks', 'due_date'))) {
                    $taskDueColumn = '';
                }
                $todayWhere = '';
                if ($taskDueColumn !== '') {
                    $driver = strtolower((string) DB_DRIVER);
                    $todayWhere = $driver === 'sqlite'
                        ? " AND DATE({$taskDueColumn}) = DATE('now')"
                        : " AND DATE({$taskDueColumn}) = CURDATE()";
                }
                // v2 es el número que views/partials/sidebar_clickup_panel.php
                // pinta junto a la entrada "Tareas": el usuario lo lee como
                // "cuántas tareas hay dentro", no como "cuántas ya terminé".
                // Antes contaba sólo tareas completadas; ahora es el total de
                // la tabla, sin filtrar por estado, igual que
                // ya hace la lista de recientes de arriba (sin WHERE).
                $stKpi1 = $pdo->query("SELECT COUNT(*) FROM tasks WHERE {$tasksOpenWhere}{$todayWhere}");
                $stKpi2 = $pdo->query('SELECT COUNT(*) FROM tasks');
                $kpis_reales['tareas']['v1'] = $stKpi1 ? $stKpi1->fetchColumn() : 0;
                $kpis_reales['tareas']['v2'] = $stKpi2 ? $stKpi2->fetchColumn() : 0;
            }
        } catch (Throwable $e) {}
        try {
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'mod_tickets')) {
                $stRecent = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(subject), ''), NULLIF(TRIM(guest_name), ''), NULLIF(TRIM(guest_email), ''), CONCAT('#', id)) AS title FROM mod_tickets ORDER BY updated_at DESC, id DESC LIMIT 5");
                if (strtolower((string) DB_DRIVER) === 'sqlite') {
                    $stRecent = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(subject), ''), NULLIF(TRIM(guest_name), ''), NULLIF(TRIM(guest_email), ''), ('#' || id)) AS title FROM mod_tickets ORDER BY updated_at DESC, id DESC LIMIT 5");
                }
                $recent_by_view['tickets'] = $stRecent ? ($stRecent->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                // v2 alimenta el mismo _panel_count que Tareas: antes contaba
                // sólo tickets cerrados, ahora es el total de mod_tickets sin
                // filtrar por estado, igual que la lista de recientes de
                // arriba (sin WHERE). El badge de no leídos (sidebar_badges,
                // tickets_unread_count_for_user_cached()) es un mecanismo
                // aparte y no depende de v1/v2.
                $stKpi1 = $pdo->query("SELECT COUNT(*) FROM mod_tickets WHERE status = 'open'");
                $stKpi2 = $pdo->query('SELECT COUNT(*) FROM mod_tickets');
                $kpis_reales['tickets']['v1'] = $stKpi1 ? $stKpi1->fetchColumn() : 0;
                $kpis_reales['tickets']['v2'] = $stKpi2 ? $stKpi2->fetchColumn() : 0;
            }
        } catch (Throwable $e) {}
        try {
            // KPI Calendario ('Desde hoy'): cuenta eventos NATIVOS
            // (core_calendar_events) que siguen vigentes desde hoy en
            // adelante -es decir, cuyo rango no ha terminado antes de hoy
            // 00:00 (mismo cálculo en PHP que actions/dashboard/stats.php
            // con strtotime('today 00:00:00') para no depender de dialecto
            // SQL)-, sin límite superior: Calendario acumula para siempre, así
            // que un total absoluto sería un número de miles que no informa;
            // "lo que hay dentro" se lee aquí como lo que sigue vigente, no
            // como todo el histórico. Un evento que empezó ayer y termina hoy
            // sigue contando (end_at >= hoy 00:00), igual que uno futuro sin
            // límite de fecha. Deliberadamente NO reproduce
            // calendar_fetch_events_canonical() (tareas, reservas, tickets y
            // otros módulos fusionados en src/Calendar/calendar_events.php):
            // esa fusión dispara consultas por cada módulo instalado y este
            // contador corre en cada pintado del sidebar, así que se queda en
            // la tabla propia del calendario -la misma fuente de la que ya
            // viven las citas "core_calendar" nativas- en vez de multiplicar
            // el coste.
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'core_calendar_events')) {
                $todayStartTs = strtotime('today 00:00:00');
                if ($todayStartTs !== false) {
                    $fromTodayParams = [
                        ':today_start' => date('Y-m-d H:i:s', $todayStartTs),
                    ];
                    // Un evento con visibility_scope = 'private' sólo cuenta
                    // si el usuario actual es su propietario o participante:
                    // mismo criterio que calendar_event_is_visible_to_user()
                    // en src/Calendar/calendar_events.php. La columna es
                    // opcional (instalaciones antiguas no la tienen), igual
                    // que ya la trata src/Application/Service/CalendarService.php.
                    $hasVisibilityScope = function_exists('column_exists') && column_exists($pdo, DB_DRIVER, 'core_calendar_events', 'visibility_scope');
                    // Sin la columna (instalación antigua) no existe el
                    // concepto de evento privado: no se puede filtrar por
                    // ella sin romper la consulta contra ese esquema.
                    $privacyWhere = $hasVisibilityScope ? "COALESCE(visibility_scope, 'shared') <> 'private'" : '1=1';
                    $viewerId = isset($current_user_id) ? (int) $current_user_id : 0;
                    if ($hasVisibilityScope && $viewerId > 0) {
                        $participantsClause = '';
                        if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'core_calendar_event_participants')) {
                            $participantsClause = ' OR id IN (SELECT event_id FROM core_calendar_event_participants WHERE user_id = :viewer_id_participant)';
                            $fromTodayParams[':viewer_id_participant'] = $viewerId;
                        }
                        $privacyWhere = "({$privacyWhere} OR owner_user_id = :viewer_id_owner{$participantsClause})";
                        $fromTodayParams[':viewer_id_owner'] = $viewerId;
                    }
                    $stmtFromToday = $pdo->prepare("
                        SELECT COUNT(*) FROM core_calendar_events
                        WHERE end_at >= :today_start AND {$privacyWhere}
                    ");
                    $stmtFromToday->execute($fromTodayParams);
                    $kpis_reales['calendario']['v2'] = (int) ($stmtFromToday->fetchColumn() ?: 0);
                }
            }
        } catch (Throwable $e) {}
        try {
            // v2 ('Desde hoy'): Agenda acumula para siempre igual que
            // Calendario, así que "lo que hay dentro" también se lee aquí
            // como lo vigente desde hoy en adelante, sin límite superior -no
            // como el total absoluto ni como sólo los próximos 7 días-. Antes
            // el hueco era doble: excluía hoy (DATE(...) > hoy) Y cortaba en
            // +7 días; ahora hoy cuenta y no hay límite superior. El badge de
            // "hoy" (sidebar_badges['booking_panel'], $todayCount) es un
            // mecanismo aparte con su propia consulta y no cambia aquí.
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'booking_reservations')) {
                $driver = strtolower((string) DB_DRIVER);
                $activeWhere = "COALESCE(NULLIF(LOWER(status), ''), 'pending') NOT IN ('cancelled', 'canceled', 'completed', 'done')";
                $todayExpr = $driver === 'sqlite' ? "DATE(starts_at) = DATE('now')" : "DATE(starts_at) = CURDATE()";
                $fromTodayExpr = $driver === 'sqlite'
                    ? "DATE(starts_at) >= DATE('now')"
                    : "DATE(starts_at) >= CURDATE()";
                $st = $pdo->query("SELECT id, title FROM booking_reservations ORDER BY starts_at DESC LIMIT 5");
                $recent_by_view['booking_panel'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                $stToday = $pdo->query("SELECT COUNT(*) FROM booking_reservations WHERE {$activeWhere} AND {$todayExpr}");
                $stFromToday = $pdo->query("SELECT COUNT(*) FROM booking_reservations WHERE {$activeWhere} AND {$fromTodayExpr}");
                $todayCount = (int) ($stToday ? $stToday->fetchColumn() : 0);
                $fromTodayCount = (int) ($stFromToday ? $stFromToday->fetchColumn() : 0);
                $kpis_reales['booking_panel']['v1'] = $todayCount;
                $kpis_reales['booking_panel']['v2'] = $fromTodayCount;
                $sidebar_badges['booking_panel'] = $todayCount;
            } elseif (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'mod_booking_appointments')) {
                $driver = strtolower((string) DB_DRIVER);
                $activeWhere = "COALESCE(NULLIF(LOWER(status), ''), 'pending') NOT IN ('cancelled', 'canceled', 'completed', 'done')";
                $todayExpr = $driver === 'sqlite' ? "DATE(appointment_date) = DATE('now')" : "DATE(appointment_date) = CURDATE()";
                $fromTodayExpr = $driver === 'sqlite'
                    ? "DATE(appointment_date) >= DATE('now')"
                    : "DATE(appointment_date) >= CURDATE()";
                $st = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(guest_name), ''), NULLIF(TRIM(guest_email), ''), CONCAT('#', id)) AS title FROM mod_booking_appointments ORDER BY appointment_date DESC, appointment_time DESC LIMIT 5");
                if ($driver === 'sqlite') {
                    $st = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(guest_name), ''), NULLIF(TRIM(guest_email), ''), ('#' || id)) AS title FROM mod_booking_appointments ORDER BY appointment_date DESC, appointment_time DESC LIMIT 5");
                }
                $recent_by_view['booking_panel'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                $stToday = $pdo->query("SELECT COUNT(*) FROM mod_booking_appointments WHERE {$activeWhere} AND {$todayExpr}");
                $stFromToday = $pdo->query("SELECT COUNT(*) FROM mod_booking_appointments WHERE {$activeWhere} AND {$fromTodayExpr}");
                $todayCount = (int) ($stToday ? $stToday->fetchColumn() : 0);
                $fromTodayCount = (int) ($stFromToday ? $stFromToday->fetchColumn() : 0);
                $kpis_reales['booking_panel']['v1'] = $todayCount;
                $kpis_reales['booking_panel']['v2'] = $fromTodayCount;
                $sidebar_badges['booking_panel'] = $todayCount;
            }
        } catch (Throwable $e) {}
        try {
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'core_media')) {
                $driver = strtolower((string) DB_DRIVER);
                if ($driver === 'sqlite') {
                    $st = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(original_name), ''), filename) AS title FROM core_media ORDER BY COALESCE(datetime(created_at), datetime('now')) DESC LIMIT 5");
                    $stRecent = $pdo->query("SELECT COUNT(*) FROM core_media WHERE DATE(created_at) >= DATE('now', '-30 day')");
                } else {
                    $st = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(original_name), ''), filename) AS title FROM core_media ORDER BY COALESCE(created_at, NOW()) DESC LIMIT 5");
                    $stRecent = $pdo->query("SELECT COUNT(*) FROM core_media WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
                }
                $stTotal = $pdo->query("SELECT COUNT(*) FROM core_media");
                $recent_by_view['media'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                $kpis_reales['media']['v1'] = (int) ($stRecent ? $stRecent->fetchColumn() : 0);
                $kpis_reales['media']['v2'] = (int) ($stTotal ? $stTotal->fetchColumn() : 0);
            }
        } catch (Throwable $e) {}
        try {
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'core_intranet_posts')) {
                $driver = strtolower((string) DB_DRIVER);
                $st = $pdo->query("SELECT id, title, status FROM core_intranet_posts WHERE status IN ('published','draft') ORDER BY COALESCE(published_at, updated_at) DESC, id DESC LIMIT 5");
                $recent_by_view['intranet'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                // v2 era sólo borradores; ahora es el total de la tabla, sin
                // filtrar por estado. 'published' y 'draft' son los únicos
                // valores de status que existe (ver el WHERE de la lista de
                // recientes de arriba), así que el total sin filtro no
                // introduce ninguna fila que esa misma lista ya no tratara
                // como existente.
                $stPublished = $pdo->query("SELECT COUNT(*) FROM core_intranet_posts WHERE status = 'published'");
                $stTotal = $pdo->query('SELECT COUNT(*) FROM core_intranet_posts');
                $kpis_reales['intranet']['v1'] = (int) ($stPublished ? $stPublished->fetchColumn() : 0);
                $kpis_reales['intranet']['v2'] = (int) ($stTotal ? $stTotal->fetchColumn() : 0);
            }
        } catch (Throwable $e) {}
        try {
            $knowledgeTablesReady = function_exists('table_exists')
                && table_exists($pdo, DB_DRIVER, 'knowledge_pages')
                && table_exists($pdo, DB_DRIVER, 'knowledge_books');
            if ($knowledgeTablesReady && !function_exists('knowledge_bootstrap_schema')) {
                require_once dirname(__DIR__, 2) . '/actions/knowledge/_knowledge_utils.php';
            }
            if ($knowledgeTablesReady && function_exists('knowledge_bootstrap_schema')) {
                knowledge_bootstrap_schema($pdo);
                $st = $pdo->query("
                    SELECT kp.id, kp.title, kb.title AS book_title
                    FROM knowledge_pages kp
                    INNER JOIN knowledge_books kb ON kb.id = kp.book_id
                    ORDER BY COALESCE(kp.updated_at, kp.created_at) DESC, kp.id DESC
                    LIMIT 5
                ");
                $recent_by_view['knowledge'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                $stPages = $pdo->query("SELECT COUNT(*) FROM knowledge_pages");
                $stBooks = $pdo->query("SELECT COUNT(*) FROM knowledge_books");
                $kpis_reales['knowledge']['v1'] = (int) ($stPages ? $stPages->fetchColumn() : 0);
                $kpis_reales['knowledge']['v2'] = (int) ($stBooks ? $stBooks->fetchColumn() : 0);
            }
        } catch (Throwable $e) {}
        try {
            $gestionGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'core_proposals') && table_exists($pdo, DB_DRIVER, 'core_budgets')) {
                $stProposals = $pdo->prepare("SELECT id, title, 'proposal' AS item_type FROM core_proposals WHERE group_id = :gid ORDER BY id DESC LIMIT 3");
                $stProposals->execute([':gid' => $gestionGroupId]);
                $proposalRecent = $stProposals->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $stBudgets = $pdo->prepare("SELECT id, title, 'budget' AS item_type FROM core_budgets WHERE group_id = :gid ORDER BY id DESC LIMIT 3");
                $stBudgets->execute([':gid' => $gestionGroupId]);
                $budgetRecent = $stBudgets->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $recent_by_view['gestion'] = array_slice(array_merge($proposalRecent, $budgetRecent), 0, 5);
                $stProposalCount = $pdo->prepare("SELECT COUNT(*) FROM core_proposals WHERE group_id = :gid");
                $stProposalCount->execute([':gid' => $gestionGroupId]);
                $stBudgetCount = $pdo->prepare("SELECT COUNT(*) FROM core_budgets WHERE group_id = :gid");
                $stBudgetCount->execute([':gid' => $gestionGroupId]);
                $proposalCount = (int) ($stProposalCount->fetchColumn() ?: 0);
                $budgetCount = (int) ($stBudgetCount->fetchColumn() ?: 0);
                $kpis_reales['gestion']['v1'] = $proposalCount;
                // v2 era sólo presupuestos; la vista propuestas_presupuestos.php
                // lista propuestas Y presupuestos juntos (recent_by_view['gestion']
                // ya los fusiona arriba), así que "todo lo que hay dentro" es la
                // suma de ambos, no sólo uno de los dos tipos. Sin consulta
                // nueva: reutiliza los dos COUNT ya calculados para las listas
                // de recientes de esta misma sección.
                $kpis_reales['gestion']['v2'] = $proposalCount + $budgetCount;
            }
        } catch (Throwable $e) {}
        try {
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'core_notes')) {
                $st = $pdo->query("SELECT id, title, 'core' AS item_type FROM core_notes ORDER BY COALESCE(updated_at, created_at) DESC LIMIT 5");
                $recent_by_view['notas'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                // KPI Notas: mismo alcance que la lista de recientes de arriba
                // (sin WHERE, sin filtro de grupo/propietario) porque
                // views/notas.php tampoco filtra core_notes por grupo ni
                // propietario -es un tablón compartido-, así que el total no
                // añade una fuga que la propia lista de recientes no tuviera ya.
                $stCount = $pdo->query('SELECT COUNT(*) FROM core_notes');
                $kpis_reales['notas']['v2'] = (int) ($stCount ? $stCount->fetchColumn() : 0);
            }
        } catch (Throwable $e) {}
        try {
            if (empty($recent_by_view['notas']) && function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'client_notes')) {
                $driver = strtolower((string) DB_DRIVER);
                if ($driver === 'sqlite') {
                    $st = $pdo->query("SELECT id, substr(COALESCE(note,''),1,120) AS title, 'client_note' AS item_type FROM client_notes ORDER BY COALESCE(datetime(created_at), datetime('now')) DESC LIMIT 5");
                } else {
                    $st = $pdo->query("SELECT id, LEFT(COALESCE(note,''),120) AS title, 'client_note' AS item_type FROM client_notes ORDER BY COALESCE(created_at, NOW()) DESC LIMIT 5");
                }
                $recent_by_view['notas'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                // El fallback legacy sustituye también el total: si core_notes
                // no tenía filas, el número junto a "Notas" debe reflejar la
                // fuente que sí las tiene, igual que ya hace con los recientes.
                $stCount = $pdo->query('SELECT COUNT(*) FROM client_notes');
                $kpis_reales['notas']['v2'] = (int) ($stCount ? $stCount->fetchColumn() : 0);
            }
        } catch (Throwable $e) {}
        try {
            // Las tablas reales del módulo Formularios son mod_form_submissions
            // y mod_forms (src/Forms/lib.php, actions/formularios/*.php): las
            // consultas de aquí apuntaban a form_submissions/forms -que nunca
            // han existido-, así que table_exists() siempre fallaba en
            // silencio y el contador se quedaba en el 0 inicial pase lo que
            // pase en la base de datos. submitter_name/submitter_email/
            // source_label son las columnas reales de mod_form_submissions
            // (no existe `subject`); deleted_at IS NULL replica el filtro de
            // formularios_get_submissions()/formularios_get_form_options()
            // en src/Forms/lib.php para no contar respuestas o formularios
            // que esa misma vista ya trata como borrados.
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'mod_form_submissions')) {
                $stRecent = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(submitter_name), ''), NULLIF(TRIM(submitter_email), ''), NULLIF(TRIM(source_label), ''), CONCAT('#', id)) AS title FROM mod_form_submissions WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 5");
                if (strtolower((string) DB_DRIVER) === 'sqlite') {
                    $stRecent = $pdo->query("SELECT id, COALESCE(NULLIF(TRIM(submitter_name), ''), NULLIF(TRIM(submitter_email), ''), NULLIF(TRIM(source_label), ''), ('#' || id)) AS title FROM mod_form_submissions WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 5");
                }
                $recent_by_view['formularios_submissions'] = $stRecent ? ($stRecent->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                $stSubmissions = $pdo->query("SELECT COUNT(*) FROM mod_form_submissions WHERE deleted_at IS NULL");
                $stForms = (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'mod_forms'))
                    ? $pdo->query("SELECT COUNT(*) FROM mod_forms WHERE deleted_at IS NULL")
                    : null;
                // v2 alimenta el badge de la entrada 'formularios_submissions',
                // que abre precisamente el listado de respuestas (ver
                // recent_by_view justo arriba): el número junto al botón debe
                // contar respuestas, no formularios -eran los papeles
                // invertidos-. v1 pasa a llevar el total de formularios.
                $kpis_reales['formularios_submissions']['v1'] = (int) ($stForms ? $stForms->fetchColumn() : 0);
                $kpis_reales['formularios_submissions']['v2'] = (int) ($stSubmissions ? $stSubmissions->fetchColumn() : 0);
            }
        } catch (Throwable $e) {}

        try {
            if (function_exists('table_exists') && table_exists($pdo, DB_DRIVER, 'core_whiteboards')) {
                $st = $pdo->query("SELECT id, title FROM core_whiteboards ORDER BY COALESCE(updated_at, created_at) DESC LIMIT 5");
                $recent_by_view['whiteboards'] = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                $stCount = $pdo->query("SELECT COUNT(*) FROM core_whiteboards");
                $whiteboardsCount = (int) ($stCount ? $stCount->fetchColumn() : 0);
                $kpis_reales['whiteboards']['v1'] = $whiteboardsCount;
                $kpis_reales['whiteboards']['v2'] = $whiteboardsCount;
            }
        } catch (Throwable $e) {}

        // MD4-500 retiró el agregado `espacios`: sin vista contenedora nadie
        // consume esos recientes ni esos KPI. Cada una de las seis superficies
        // ya publica los suyos por separado, unas líneas más arriba.

            try {
                app_cache()->set($sidebarMetricsCacheKey, [
                    'recent' => $recent_by_view,
                    'kpis' => $kpis_reales,
                    'badges' => [
                        'booking_panel' => (int) ($sidebar_badges['booking_panel'] ?? 0),
                    ],
                ], 15);
            } catch (Throwable $e) {
                // Si falla la caché, los datos recién calculados siguen siendo válidos para esta respuesta.
            }
        }

        return [
            'recent_by_view' => $recent_by_view,
            'kpis_reales' => $kpis_reales,
            'sidebar_badges' => $sidebar_badges,
            'ticketsUnreadForStaff' => $ticketsUnreadForStaff,
        ];
    }

    /**
     * Identidad del glifo que un icono DESEADO acaba dibujando, con la MISMA
     * precedencia que la vista usa para renderizar
     * ($clickupGroupIcon/$clickupEntryIcon en views/sidebar_clickup.php):
     * primero LineMdSidebarIcons (familia local, animada), si no el catálogo
     * heredado de GestorModulos::obtenerCatalogoIconosSidebar(). No es un
     * segundo resolutor de SVG -no dibuja nada, no conoce rutas de path-: sólo
     * necesita saber SI dos claves acabarían pintando el mismo glifo, para que
     * self::assignUniqueAreaIcons() pueda decidirlo sin duplicar la cadena de
     * resolución.
     *
     * 'default' identifica tanto una clave vacía como una que no resuelve en
     * ninguno de los dos catálogos: en la vista eso cae en el icono genérico
     * de tres barras, así que dos áreas en ese caso SIEMPRE colisionan -y una
     * sola, sin colisión, sigue mereciendo un glifo real, no el genérico-.
     *
     * @param array<string,string> $iconosMenu
     */
    private static function resolveIconIdentity(string $iconKey, array $iconosMenu): string
    {
        $iconKey = strtolower(trim($iconKey));
        if ($iconKey === '') {
            return 'default';
        }

        $glyph = LineMdSidebarIcons::glyphKeyFor($iconKey);
        if ($glyph !== null) {
            return 'linemd:' . $glyph;
        }

        if (isset($iconosMenu[$iconKey])) {
            return 'legacy:' . $iconKey;
        }

        return 'default';
    }

    /**
     * Glifos reservados a los grupos NÚCLEO del rail (self::CONTEXT_SECTION_GROUPS:
     * un único grupo, `crm`, glifo 'home' -desde el lote "un solo pin de
     * CRM"; el lote "3 pines oficiales" tuvo Panel, Espacios, Finanzas, y
     * antes de ése Espacios, Comercial, Finanzas, Soporte-). Con un solo
     * grupo núcleo, `folder` (antes de Espacios), `briefcase`/'gestion' (antes
     * de Finanzas) y los glifos de los grupos ya retirados (Comercial,
     * Soporte) vuelven al fondo común de self::fallbackIconPool(): sólo un
     * módulo o grupo de administrador puede "ganarlos" por resolución directa
     * de su propio manifiesto (ver nota más abajo), nunca por reparto
     * automático de colisión, y ninguno de ellos colisiona ya con un área de
     * primer nivel que ya no existe como grupo propio.
     * CRMUI-020h excluye 'home' de self::fallbackIconPool(): el defecto real
     * que motivó esta reserva fue 'home' -la identidad de Espacios, entonces
     * el CRM básico entero- cayendo por reparto automático en un módulo de
     * captación de vehículos, sólo porque 'home' es el primer glifo libre del
     * catálogo cuando nada más lo reclama antes. Un área de primer nivel no
     * puede perder su icono por el simple orden de declaración del catálogo
     * de glifos.
     *
     * Se derivan de CONTEXT_SECTION_GROUPS -nunca se declaran por
     * separado-, así que un cambio futuro en el icono de un grupo núcleo no
     * puede desincronizar la reserva.
     *
     * Nota: la reserva sólo aplica al FALLBACK (self::fallbackIconPool()), no
     * a la resolución directa. Si el manifiesto de un módulo resuelve, sin
     * colisión, al mismo glifo que el grupo núcleo -p.ej. 'home' cuando `crm`
     * no tiene entradas visibles en este catálogo-, esa resolución viene de
     * su propio manifiesto (CRMUI-020h, requisito 1) y se conserva: la
     * reserva impide que el ALGORITMO la ELIJA para desambiguar, no que un
     * módulo resuelva ahí por su cuenta.
     *
     * @return list<string> glifos (no claves de self::CONTEXT_SECTION_GROUPS)
     */
    public static function reservedAreaGlyphs(): array
    {
        $reserved = [];
        foreach (self::CONTEXT_SECTION_GROUPS as $group) {
            $glyph = LineMdSidebarIcons::glyphKeyFor((string) ($group['icon'] ?? ''));
            if ($glyph !== null) {
                $reserved[$glyph] = true;
            }
        }

        return array_keys($reserved);
    }

    /**
     * Catálogo de glifos elegibles para el FALLBACK automático (colisión, o
     * icono deseado que no resuelve en ningún catálogo), excluidos siempre
     * los reservados a un grupo núcleo (self::reservedAreaGlyphs()).
     *
     * Además de esa exclusión dura, ordena los candidatos: primero los
     * glifos sin carga semántica fuerte -contenedor, documento, edición,
     * imagen, libro, fichero, menú, lista de tareas-, y al final los que
     * evocan un concepto concreto sin ser de un grupo núcleo -'account-add'
     * (alta de contacto), 'calendar' (agenda)-. No se excluyen del todo: con
     * self::RAIL_GROUP_LIMIT = 8 y 1 solo glifo reservado ('home', del único
     * grupo núcleo `crm`), sólo hace falta que el fallback alcance para
     * módulos y grupos de administrador sin icono resoluble o en colisión
     * entre sí (hasta 7, el resto del tope una vez descontado el núcleo);
     * orden de preferencia primero, exclusión total después de agotarlos, en
     * vez de perder cobertura o inventar un SVG.
     *
     * Cualquier glifo del catálogo que este método no clasifique
     * explícitamente -uno añadido más adelante a LineMdSidebarIcons- entra al
     * final, nunca se pierde en silencio.
     *
     * @return list<string>
     */
    private static function fallbackIconPool(): array
    {
        $reserved = array_flip(self::reservedAreaGlyphs());
        $preferredNeutral = ['folder', 'document', 'edit', 'image', 'book', 'file-document', 'menu', 'clipboard-check'];
        $deprioritized = ['account-add', 'calendar'];

        $pool = [];
        foreach (array_merge($preferredNeutral, $deprioritized) as $glyph) {
            if (!isset($reserved[$glyph])) {
                $pool[] = $glyph;
            }
        }
        foreach (LineMdSidebarIcons::glyphKeys() as $glyph) {
            if (!isset($reserved[$glyph]) && !in_array($glyph, $pool, true)) {
                $pool[] = $glyph;
            }
        }

        return $pool;
    }

    /**
     * Garantiza que ningún botón del rail comparte glifo con otro (CRMUI-020h).
     *
     * Recorre $sections en su orden final -núcleo primero, módulos después,
     * "Más" al cierre, el mismo orden que ya decide el resto del método- y,
     * por cada sección, calcula la identidad de su icono deseado
     * (self::resolveIconIdentity()). Si esa identidad ya la usó una sección
     * anterior -colisión real, incluida la trivial de dos claves que ambas
     * caen en 'default'-, o si la clave deseada no resuelve en absoluto
     * ('default' en solitario, p.ej. un módulo cuyo icon_key no está en
     * ningún catálogo), sustituye el icono por el primer glifo LIBRE de
     * self::fallbackIconPool() -nunca uno reservado a un grupo núcleo, nunca
     * un SVG nuevo-. Si ya resuelve y no colisiona, se conserva tal cual: la
     * reasignación es la excepción, no la regla.
     *
     * Determinista y estable: el resultado depende sólo del CONTENIDO y del
     * ORDEN de $sections -ambos ya fijados antes de esta pasada por el resto
     * del método, sin aleatoriedad ni reloj- y del catálogo de glifos
     * instalado, así que el mismo catálogo produce siempre el mismo reparto,
     * y una sección nueva al final de la lista nunca desplaza el icono ya
     * asignado a una anterior.
     *
     * @param list<array{key:string,label:string,icon:string,family:string,divider_before:bool,items:list<array<string,mixed>>}> $sections
     * @param array<string,string> $iconosMenu
     * @return list<array{key:string,label:string,icon:string,family:string,divider_before:bool,items:list<array<string,mixed>>}>
     */
    private static function assignUniqueAreaIcons(array $sections, array $iconosMenu): array
    {
        $pool = self::fallbackIconPool();
        $used = [];

        foreach ($sections as $index => $section) {
            $desiredIcon = (string) ($section['icon'] ?? '');
            $identity = self::resolveIconIdentity($desiredIcon, $iconosMenu);

            if ($identity !== 'default' && !isset($used[$identity])) {
                $used[$identity] = true;
                continue;
            }

            foreach ($pool as $candidate) {
                $candidateIdentity = 'linemd:' . $candidate;
                if (!isset($used[$candidateIdentity])) {
                    $sections[$index]['icon'] = $candidate;
                    $used[$candidateIdentity] = true;
                    continue 2;
                }
            }

            // Catálogo agotado: sólo puede ocurrir con menos glifos que
            // self::RAIL_GROUP_LIMIT (8) botones, y el catálogo local declara
            // 80. Se conserva el icono deseado -colisión visible antes que un
            // fallo- y queda para ampliar el catálogo si algún día ocurre.
            $used[$identity] = true;
        }

        return $sections;
    }
}
