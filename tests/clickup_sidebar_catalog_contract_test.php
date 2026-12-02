<?php

declare(strict_types=1);

/**
 * Contrato de la fase de datos del sidebar ClickUp — src/UI/ClickupSidebarCatalog.php.
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§5 y §7).
 * Lote: CRMUI-020a del plan
 * PROMPTS/planes/activos/plan-mini-dashboard-core-cuatro-bloques.md
 *
 * Fija que el catálogo (jerarquía, pines, reparto rail/"Más") y los contadores
 * se resuelven en UN solo servicio reutilizable, que la vista lo consume sin
 * duplicar el cálculo, y que lo que no se movió (acentos Theme V2, mapas
 * estáticos y $renderItem) sigue viviendo en views/sidebar_clickup.php.
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$servicePath = $baseDir . '/src/UI/ClickupSidebarCatalog.php';
$viewPath = $baseDir . '/views/sidebar_clickup.php';

$service = is_file($servicePath) ? (string) file_get_contents($servicePath) : '';
$view = (string) file_get_contents($viewPath);

$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. El servicio existe y expone exactamente los dos métodos del contrato.
 * ---------------------------------------------------------------------- */

$assert(is_file($servicePath), 'src/UI/ClickupSidebarCatalog.php existe.');
$assert(
    str_contains($service, 'namespace App\\UI;')
        && str_contains($service, 'final class ClickupSidebarCatalog'),
    'El servicio conserva el namespace App\\UI y la convención final class del resto de src/UI/.'
);

if (is_file($servicePath)) {
    require_once $servicePath;
}

$hasClass = class_exists(\App\UI\ClickupSidebarCatalog::class);
$assert($hasClass, 'La clase App\\UI\\ClickupSidebarCatalog se carga con require_once.');

if ($hasClass) {
    foreach (['buildNavigation', 'loadMetrics'] as $method) {
        $exists = method_exists(\App\UI\ClickupSidebarCatalog::class, $method);
        $assert($exists, 'ClickupSidebarCatalog::' . $method . '() existe.');
        if ($exists) {
            $reflection = new ReflectionMethod(\App\UI\ClickupSidebarCatalog::class, $method);
            $assert(
                $reflection->isPublic() && $reflection->isStatic(),
                'ClickupSidebarCatalog::' . $method . '() es público y estático.'
            );
        }
    }
}

/* -------------------------------------------------------------------------
 * 2. La vista invoca el servicio una sola vez por método.
 * ---------------------------------------------------------------------- */

$assert(
    str_contains($view, "require_once __DIR__ . '/../src/UI/ClickupSidebarCatalog.php';")
        && str_contains($view, 'use App\\UI\\ClickupSidebarCatalog;'),
    'La vista carga el servicio con un require_once explícito.'
);
$assert(
    substr_count($view, 'ClickupSidebarCatalog::buildNavigation(') === 1,
    'La vista resuelve el catálogo con una única llamada a buildNavigation().'
);
$assert(
    substr_count($view, 'ClickupSidebarCatalog::loadMetrics(') === 1,
    'La vista resuelve los contadores con una única llamada a loadMetrics(): no hay segunda tanda de consultas.'
);

/* -------------------------------------------------------------------------
 * 3. El cálculo ya no está duplicado en la vista: vive sólo en el servicio.
 * ---------------------------------------------------------------------- */

$movedToService = [
    '$menu_index[$viewId] = true;' => 'la indexación del catálogo modular',
    'usort($root_entries, static function (array $a, array $b)' => 'la ordenación por $sidebar_core_default_order',
    'app_cache()->set($sidebarMetricsCacheKey' => 'la escritura de la caché de contadores',
    "table_exists(\$pdo, DB_DRIVER, 'mod_tickets')" => 'las consultas de contadores',
    'tickets_unread_count_for_user_cached(' => 'el contador de tickets sin leer',
];
foreach ($movedToService as $needle => $what) {
    $assert(
        !str_contains($view, $needle) && str_contains($service, $needle),
        'Una sola fuente para ' . $what . ': está en el servicio y ya no en la vista.'
    );
}

// La clave de caché es un caso aparte: tests/core_shell_contract_test.php la
// busca literalmente dentro de la vista, así que allí sólo puede quedar como
// comentario. El dueño ejecutable es el servicio.
$cacheKeyLiteral = "\$sidebarMetricsCacheKey = 'sidebar_clickup:metrics:v2:group:'";
$cacheKeyViewLines = array_values(array_filter(
    explode("\n", $view),
    static fn (string $line): bool => str_contains($line, $cacheKeyLiteral)
));
$cacheKeyOnlyDocumented = $cacheKeyViewLines !== [] && array_filter(
    $cacheKeyViewLines,
    static fn (string $line): bool => !str_starts_with(ltrim($line), '//')
) === [];
$assert(
    str_contains($service, $cacheKeyLiteral) && $cacheKeyOnlyDocumented,
    'La clave de caché de contadores se calcula sólo en el servicio; en la vista queda únicamente documentada en comentario.'
);

/* -------------------------------------------------------------------------
 * 4. La superficie de datos que consume el render sigue disponible.
 * ---------------------------------------------------------------------- */

foreach (['$main_items', '$more_items', '$kpis_reales', '$sidebar_badges'] as $contractVar) {
    $assert(
        str_contains($view, $contractVar . ' = ['),
        'La vista declara ' . $contractVar . ', variable de contrato del shell (CONTRATO_CORE_SHELL §5).'
    );
}
$assert(
    substr_count($view, 'extract(ClickupSidebarCatalog::') === 2,
    'Ambos bloques se reinyectan en el scope de la vista conservando los nombres de variable actuales.'
);
$assert(
    str_contains($view, '$menu_modular = $gestor_modulos->obtenerNavegacionModular($current_group_id);')
        && substr_count($view, 'obtenerNavegacionModular(') === 1
        && str_contains($service, "'menu_modular' => \$menu_modular,"),
    '$menu_modular se calcula una sola vez y el servicio lo devuelve para que siga en scope tras el include (core_workspace_context_nav.php).'
);

/* -------------------------------------------------------------------------
 * 5. Lo que NO se movió sigue en la vista.
 * ---------------------------------------------------------------------- */

$assert(
    str_contains($view, "\$v2_icon_mode === 'palette'")
        && str_contains($view, '$accent_by_view[$viewId] ?? $sidebar_default_accent'),
    'Los acentos Theme V2 siguen resolviéndose en la vista (los exige tests/themes_contract_test.php).'
);
// CRMUI-020d retiró $renderItem, $quick_links y $flyout_bg_icon con los flyouts
// y el bloque "Más". Lo que se comprueba ahora es la misma frontera: la vista
// sigue componiendo la presentación (destino, acento e icono de cada grupo) y el
// servicio sigue sin renderizar.
$assert(
    str_contains($view, '$clickupEntryLink = function (array $entry): array')
        && str_contains($view, '$clickupGroupIcon = function (string $iconKey)')
        && str_contains($view, '$clickupGroupAccent = function (array $groupItems)'),
    'La composición de presentación (destino, icono y acento) sigue en la vista: el servicio no renderiza markup.'
);
$assert(
    !str_contains($view, '$renderItem = function')
        && !str_contains($view, '$quick_links = [')
        && !str_contains($view, '$flyout_bg_icon = ['),
    'Los mapas y el renderer que sólo servían a los flyouts y al bloque "Más" desaparecieron con ellos, sin restos muertos.'
);
// MD4-500 retiró Espacios como contenedor y con él la exclusión de vistas
// alojadas (ESPACIOS_PARTICIPANT_VIEWS). La propiedad que protegía —que
// ninguna entrada del catálogo se pierde y que toda vista tiene grupo— la
// garantiza ahora CONTEXT_SECTION_BY_VIEW: las seis vistas que antes alojaba
// el contenedor deben seguir teniendo un grupo asignado, ya como vistas
// sueltas de primer nivel.
$formerlyHostedViews = ['tareas', 'whiteboards', 'notas', 'intranet', 'formularios_submissions', 'knowledge'];
$formerlyHostedWithoutGroup = array_values(array_filter(
    $formerlyHostedViews,
    static fn (string $viewId): bool => !isset(\App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_BY_VIEW[$viewId])
));
$assert(
    $formerlyHostedWithoutGroup === [],
    'Las vistas antes alojadas en Espacios siguen teniendo grupo propio en CONTEXT_SECTION_BY_VIEW. Sin grupo: ' . implode(', ', $formerlyHostedWithoutGroup) . '.'
);
$assert(
    !str_contains($service, '<?php echo') && !str_contains($service, 'class="clickup-'),
    'El servicio no contiene markup: la frontera datos/render se mantiene.'
);

/* -------------------------------------------------------------------------
 * 6. Comportamiento: forma del resultado de los dos métodos.
 * ---------------------------------------------------------------------- */

if (!$hasClass) {
    echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
    exit($failures > 0 ? 1 : 0);
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo '[SKIP] Comprobación de comportamiento: pdo_sqlite no disponible.' . PHP_EOL;
    echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
    exit($failures > 0 ? 1 : 0);
}

require_once $baseDir . '/src/Tickets/ticket_reads.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE user_settings (
    user_id INTEGER NOT NULL,
    setting_key TEXT NOT NULL,
    setting_value TEXT NOT NULL,
    created_at TEXT NULL,
    updated_at TEXT NULL,
    UNIQUE(user_id, setting_key)
)');
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT NOT NULL)');
$pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Admin')");

$menuModular = [
    ['view' => 'clientes', 'title' => 'Clientes', 'url' => ''],
    ['view' => 'dashboard', 'title' => 'Dashboard', 'url' => ''],
    ['view' => 'tareas', 'title' => 'Tareas', 'url' => ''],
    ['view' => 'tickets', 'title' => 'Tickets', 'url' => ''],
    ['view' => 'gestion', 'title' => 'Gestión', 'url' => ''],
    ['view' => 'modulo_grupo', 'title' => 'Grupo', 'url' => '#', 'is_custom' => true],
    ['view' => 'modulo_hijo', 'title' => 'Hijo', 'url' => 'router.php?view=modulo_hijo', 'parent_view' => 'modulo_grupo'],
];

// La membresía del rail la fija el catálogo: estas dos vistas están
// instaladas y visibles, así que suben al rail; el resto cae en "Más". Ya no
// hay preferencia de usuario que consultar.
$navigation = \App\UI\ClickupSidebarCatalog::buildNavigation(
    $menuModular,
    ['dashboard' => 10, 'clientes' => 30, 'tickets' => 80, 'gestion' => 110],
    ['tickets', 'gestion']
);

$navigationKeys = [
    'menu_modular', 'root_entries', 'children_by_parent', 'root_entries_by_view',
    'dashboard_entry', 'rail_views', 'main_items',
    'main_views_lookup', 'more_items',
];
$assert(
    array_keys($navigation) === $navigationKeys,
    'buildNavigation() devuelve las claves del contrato: ' . implode(', ', $navigationKeys) . '.'
);
$assert(
    array_column($navigation['main_items'], 'view') === ['dashboard', 'tickets', 'gestion'],
    'El rail antepone Dashboard y respeta el orden declarado por el catálogo.'
);
$assert(
    in_array('tareas', array_column($navigation['root_entries'], 'view'), true),
    'MD4-500: Tareas ya no está excluida del catálogo raíz; es una vista suelta más, como cualquier otra.'
);
$assert(
    array_column($navigation['more_items'], 'view') === ['clientes', 'tareas', 'modulo_hijo'],
    'El panel "Más" expande los grupos contenedores en sus hijos, conserva el resto de raíces fuera del rail y ya no excluye Tareas.'
);
$assert(
    ($navigation['children_by_parent']['modulo_grupo'][0]['view'] ?? '') === 'modulo_hijo'
        && ($navigation['dashboard_entry']['view'] ?? '') === 'dashboard'
        && ($navigation['menu_modular'][0]['_seq'] ?? null) === 0,
    'La jerarquía padre/hijo, la entrada Dashboard y el orden original (_seq) se conservan.'
);
$assert(
    $navigation['rail_views'] === ['tickets', 'gestion'],
    'rail_views es la intersección del catálogo declarado con las raíces visibles, sin Dashboard -que encabeza el rail aparte-. Obtenido: ' . implode(', ', $navigation['rail_views']) . '.'
);
$assert(
    \App\UI\ClickupSidebarCatalog::buildNavigation(
        $menuModular,
        ['dashboard' => 10],
        ['tickets', 'no_instalada', 'dashboard', 'tickets']
    )['rail_views'] === ['tickets'],
    'Una vista declarada que no existe en el catálogo instalado, Dashboard y los duplicados no llegan al rail.'
);

$metrics = \App\UI\ClickupSidebarCatalog::loadMetrics($pdo, 0, 0);
$assert(
    array_keys($metrics) === ['recent_by_view', 'kpis_reales', 'sidebar_badges', 'ticketsUnreadForStaff'],
    'loadMetrics() devuelve recent_by_view, kpis_reales, sidebar_badges y ticketsUnreadForStaff.'
);
$assert(
    isset($metrics['kpis_reales']['clientes']['l1'], $metrics['sidebar_badges']['tickets'], $metrics['sidebar_badges']['booking_panel'])
        && $metrics['ticketsUnreadForStaff'] === 0,
    'Sin tablas ni caché disponibles, loadMetrics() degrada a los esqueletos con etiquetas y badges a cero.'
);
$recentSurfaces = array_keys($metrics['recent_by_view']);
$kpiSurfaces = array_keys($metrics['kpis_reales']);
sort($recentSurfaces);
sort($kpiSurfaces);
$assert(
    $recentSurfaces === $kpiSurfaces
        && count($recentSurfaces) === 13
        && !isset($metrics['kpis_reales']['espacios']),
    'MD4-500: Recientes y KPIs cubren las mismas 13 superficies; el agregado `espacios` desapareció con el contenedor.'
);

/* -------------------------------------------------------------------------
 * 7. Modelo de secciones del panel contextual (CRMUI-020c, reorganizado en
 * CRMUI-020e: núcleo CRM básico + Colateral, botón propio de módulo con 2+
 * entradas, "Más" para módulos sueltos y desbordamiento del núcleo).
 *
 * Lote "un solo pin de CRM" (2026-09): el núcleo se funde en UN ÚNICO grupo,
 * clave `crm`. Los lotes intermedios del mismo día -"3 pines oficiales"
 * (Panel/Espacios/Finanzas) y el intento de "logo = inicio" con dos pines
 * (Espacios/Finanzas)- quedan superados por esta decisión final del usuario:
 * "la casa hoy puede englobar todos los menús del CRM, incluyendo gestión, y
 * así el CRM sólo nace con un único icono base". Los grupos de administrador
 * bajan a `family: collateral` junto a los módulos externos; los botones
 * propios de módulo se ordenan alfabéticamente por su etiqueta visible, no
 * por aparición en el catálogo.
 *
 * El panel no inventa taxonomía en el markup: el mapa vista → sección y la
 * regla de "activo" viven aquí, y el reparto se hace sobre el catálogo YA
 * resuelto, sin una segunda consulta.
 * ---------------------------------------------------------------------- */

$assert(
    str_contains($service, 'public const CONTEXT_SECTION_BY_VIEW')
        && str_contains($service, 'public const CONTEXT_SECTION_GROUPS')
        && str_contains($service, 'public const ACTIVE_VIEW_ALIASES'),
    'La taxonomía de grupos y los alias de activo se declaran una sola vez, como constantes del servicio.'
);
$assert(
    array_keys(\App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS) === ['crm'],
    'Lote "un solo pin de CRM": el núcleo es EXACTAMENTE un grupo, clave `crm`. Panel, Espacios y Finanzas -grupos núcleo de lotes anteriores del mismo día- se funden en él; ninguno sobrevive como grupo propio.'
);
$assert(
    \App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS['crm']['label'] === 'CRM'
        && \App\UI\LineMdSidebarIcons::glyphKeyFor((string) \App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS['crm']['icon']) === 'home',
    'El único grupo núcleo se etiqueta "CRM" -reutiliza la etiqueta ya existente del desplegable homónimo de la topbar (views/partials/core_workspace_context_nav.php), no una taxonomía nueva- y su icono es la casa (glifo "home"), la que el usuario llama "la casa".'
);
// CRMUI-020d: el mapa de grupos es también el que da icono y orden al rail.
// CRMUI-020e añade `family` (core/collateral) para el separador visual del
// rail. Sin las cuatro claves un grupo no podría pintarse sin markup nuevo.
$groupsWithoutMetadata = [];
foreach (\App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS as $groupKey => $groupMeta) {
    $hasLabel = is_string($groupMeta['label'] ?? null) && trim((string) $groupMeta['label']) !== '';
    $hasIcon = is_string($groupMeta['icon'] ?? null) && trim((string) $groupMeta['icon']) !== '';
    $hasOrder = is_int($groupMeta['order'] ?? null);
    $hasFamily = in_array($groupMeta['family'] ?? null, ['core', 'collateral'], true);
    if (!$hasLabel || !$hasIcon || !$hasOrder || !$hasFamily) {
        $groupsWithoutMetadata[] = (string) $groupKey;
    }
}
$assert(
    $groupsWithoutMetadata === [],
    'Cada grupo declara etiqueta, icono, orden y familia en el mismo sitio. Sin metadatos: ' . implode(', ', $groupsWithoutMetadata) . '.'
);
$assert(
    \App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS['crm']['family'] === 'core',
    '`crm` es el único núcleo. La familia auxiliar `collateral` sigue existiendo (grupos de administrador, módulos externos y "Más"), pero ya no tiene un segundo grupo núcleo con el que compartir el bloque fijo: Panel, Espacios y Finanzas -grupos núcleo de lotes anteriores del mismo día- se fundieron en `crm`.'
);
$assert(
    isset(\App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_BY_VIEW['informes'])
        && \App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_BY_VIEW['informes'] === 'crm'
        && !isset(\App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS['colateral']),
    'CRMUI-053: el grupo Colateral -que sólo alojaba Informes- se retiró; Informes vive en `crm`, el único grupo núcleo, un módulo base del CRM.'
);
$assert(
    !str_contains($service, '<svg')
        && !str_contains($service, '<path'),
    'El mapa de grupos elige una clave del catálogo de iconos existente: el servicio no dibuja ningún SVG.'
);

$assert(
    \App\UI\ClickupSidebarCatalog::isActiveView('clientes', 'clientes')
        && \App\UI\ClickupSidebarCatalog::isActiveView('gestion', 'propuestas_presupuestos')
        && \App\UI\ClickupSidebarCatalog::isActiveView('formularios_submissions', 'formularios_builder')
        && !\App\UI\ClickupSidebarCatalog::isActiveView('clientes', 'prospectos')
        && !\App\UI\ClickupSidebarCatalog::isActiveView('', 'clientes'),
    'isActiveView() reproduce la regla del rail, alias de gestión y formularios incluidos.'
);

/* -- 7.1 Núcleo + admin + umbral de módulo (2+ entradas propio, mounts cuentan) -- */

$sectionMoreItems = array_merge(
    $navigation['more_items'],
    [
        ['view' => 'informes', 'title' => 'Informes', 'url' => ''],
        ['view' => 'taller_a', 'title' => 'Taller A', 'url' => '', 'slug' => 'taller_test', 'is_core' => false],
        ['view' => 'taller_b', 'title' => 'Taller B', 'url' => '', 'slug' => 'taller_test', 'is_core' => false, 'icon_key' => 'glifo_inexistente'],
        ['view' => 'fichador_panel', 'title' => 'Fichador', 'url' => '', 'slug' => 'fichador_test', 'is_core' => false],
        ['view' => 'flota_panel', 'title' => 'Flota', 'url' => '', 'slug' => 'flota_test', 'is_core' => false],
    ]
);
$sectionMounts = [
    ['id' => 'flota_mount', 'title' => 'Flota · acceso directo', 'slug' => 'flota_test', 'path' => __FILE__],
];
$moduleNames = [
    'taller_test' => 'Taller de pruebas',
    'fichador_test' => 'Fichador de pruebas',
    'flota_test' => 'Flota de pruebas',
];
$sections = \App\UI\ClickupSidebarCatalog::buildContextSections(
    $navigation['main_items'],
    $sectionMoreItems,
    $sectionMounts,
    ['tickets' => ['v1' => 1, 'v2' => 7]],
    ['tickets' => 3],
    $moduleNames
);
$sectionKeys = array_column($sections, 'key');

$assert(
    $sectionKeys === ['crm', 'grupo:Grupo', 'module:flota_test', 'module:taller_test', 'mas'],
    'El único núcleo (`crm`) precede a los grupos de administrador y a los botones propios de módulo; el grupo de administrador ("grupo:Grupo") baja con los externos y precede a los módulos por self::CUSTOM_GROUP_ORDER; los botones de módulo se ordenan alfabéticamente por etiqueta visible -"Flota de pruebas" antes que "Taller de pruebas"-, no por aparición en el catálogo; "Más" cierra el rail. Obtenido: ' . implode(', ', $sectionKeys) . '.'
);

$sectionsByKeyForFinanzas = [];
foreach ($sections as $section) {
    $sectionsByKeyForFinanzas[$section['key']] = $section;
}
$assert(
    isset($sectionsByKeyForFinanzas['crm'])
        && $sectionsByKeyForFinanzas['crm']['items'] !== []
        && in_array('gestion', array_column($sectionsByKeyForFinanzas['crm']['items'], 'view'), true),
    'buildContextSections() -no un literal del fichero- prueba que `crm` llega con al menos una entrada y que `gestion` ("Gestión y finanzas": Propuestas/Facturación/Gastos por pestaña) aterriza ahí, junto al resto del CRM básico -ya no en un grupo Finanzas propio-.'
);

$expectedViews = [];
foreach (array_merge($navigation['main_items'], $sectionMoreItems) as $entry) {
    $expectedViews[(string) $entry['view']] = true;
}
foreach ($sectionMounts as $mount) {
    $expectedViews[(string) $mount['id']] = true;
}
$placedViews = [];
foreach ($sections as $section) {
    foreach ($section['items'] as $item) {
        $placedViews[] = (string) $item['view'];
    }
}
$lostViews = array_diff(array_keys($expectedViews), $placedViews);
$assert(
    $lostViews === [],
    'Ninguna entrada visible del catálogo se pierde: todas aterrizan en alguna sección. Perdidas: ' . implode(', ', $lostViews) . '.'
);
$assert(
    count($placedViews) === count(array_unique($placedViews))
        && count($placedViews) === count($expectedViews),
    'Las secciones son una partición exacta: cada entrada del catálogo aparece exactamente una vez (sin grupo espejo de pines, CRMUI-020e).'
);
// Un grupo devuelto pinta botón; uno vacío no se devuelve y por tanto no lo pinta.
$sectionsWithoutIcon = [];
foreach ($sections as $section) {
    if (!isset($section['icon']) || trim((string) $section['icon']) === '' || $section['items'] === []) {
        $sectionsWithoutIcon[] = (string) $section['key'];
    }
}
$assert(
    $sectionsWithoutIcon === [] && in_array('crm', $sectionKeys, true),
    'Todo grupo devuelto trae icono y al menos una entrada; `crm` -con `gestion` colgando de él, junto al resto del núcleo- pinta botón. Defectuosos: ' . implode(', ', $sectionsWithoutIcon) . '.'
);

$sectionsByKey = [];
foreach ($sections as $section) {
    $sectionsByKey[$section['key']] = $section;
}
$assert(
    !isset($sectionsByKey['colateral']),
    'CRMUI-053: el grupo Colateral se retiró; ninguna sección del reparto lo usa ya como clave.'
);
$assert(
    isset($sectionsByKey['crm'])
        && in_array('informes', array_column($sectionsByKey['crm']['items'], 'view'), true),
    'CRMUI-053: una vista Core sin entrada propia en el mapa cae en `crm` (reserva); Informes -antes en el grupo Colateral retirado- aterriza ahí, en vez de desaparecer.'
);
$assert(
    $sectionsByKey['grupo:Grupo']['label'] === 'Grupo'
        && array_column($sectionsByKey['grupo:Grupo']['items'], 'view') === ['modulo_hijo']
        && ($sectionsByKey['grupo:Grupo']['family'] ?? '') === 'collateral',
    'Los grupos de administrador reutilizan _sidebar_group_title como sección, sin tocarlo, y bajan con los externos (family: collateral) -decisión del usuario en el lote "3 pines oficiales", que sigue en pie-: ya no consumen cupo del bloque núcleo.'
);
// Lote "un solo pin de CRM": el núcleo pasa a un único grupo con icono 'home'
// (la casa), así que 'folder' -self::CONTEXT_SECTION_GROUP_ICON, el icono
// DESEADO por defecto de un grupo de administrador- deja de colisionar con
// el núcleo (antes colisionaba con Espacios, que en el lote "3 pines
// oficiales" también pedía 'folder'). Con un solo grupo de administrador en
// el catálogo, ya NO hay colisión: assignUniqueAreaIcons() conserva 'folder'
// tal cual, sin reasignar. Es el cambio de icono que confirma
// self::reservedAreaGlyphs() reducido a un solo glifo ('home'): 'folder' y
// 'briefcase' vuelven al fondo común de self::fallbackIconPool().
$assert(
    $sectionsByKey['grupo:Grupo']['icon'] === \App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUP_ICON
        && $sectionsByKey['grupo:Grupo']['icon'] !== $sectionsByKey['crm']['icon'],
    'Un único grupo de administrador YA NO colisiona con el núcleo -que pide "home", no "folder"-: conserva su icono deseado ("folder") sin reasignar. Recibido: ' . (string) $sectionsByKey['grupo:Grupo']['icon'] . '.'
);
$assert(
    array_column($sectionsByKey['module:taller_test']['items'], 'view') === ['taller_a', 'taller_b']
        && $sectionsByKey['module:taller_test']['label'] === 'Taller de pruebas'
        && $sectionsByKey['module:taller_test']['family'] === 'collateral',
    'Un módulo externo con 2 o más vistas de menú monta su propio botón, etiquetado por su nombre real.'
);
// CRMUI-020h: 'glifo_inexistente' (icon_key de taller_b, la única entrada del
// módulo que lo declara) no resuelve en ningún catálogo -ni Line MD ni el
// heredado, que este caso no recibe-, así que en vez de quedarse con él -que
// la vista pintaría con el icono genérico de tres barras, indistinguible de
// cualquier otro módulo sin resolver- se asigna un glifo real y libre de
// Line MD.
//
// El caso usaba 'car' como ejemplo de clave sin resolver. Dejó de servir en
// el lote "icono identificativo por módulo": 'car' es ya un glifo REAL del
// catálogo (LineMdSidebarIcons::paths()), precisamente para que un módulo de
// vehículos pueda declararlo, así que hoy se conserva en vez de reasignarse.
// Lo que prueba este caso -clave desconocida ⇒ glifo real y libre- no ha
// cambiado; sólo hacía falta una clave que de verdad siga sin existir.
$assert(
    $sectionsByKey['module:taller_test']['icon'] !== 'glifo_inexistente'
        && \App\UI\LineMdSidebarIcons::glyphKeyFor($sectionsByKey['module:taller_test']['icon']) !== null,
    'El icono de un módulo cuyo icon_key no resuelve en ningún catálogo se sustituye por un glifo real de Line MD, nunca por el icono genérico compartido.'
);
$assert(
    array_column($sectionsByKey['module:flota_test']['items'], 'view') === ['flota_panel', 'flota_mount']
        && ($sectionsByKey['module:flota_test']['items'][1]['_panel_is_mount'] ?? false) === true
        && ($sectionsByKey['module:flota_test']['items'][1]['_panel_mount_path'] ?? '') === __FILE__
        && $sectionsByKey['module:flota_test']['icon'] === \App\UI\ClickupSidebarCatalog::MODULE_GROUP_ICON,
    'Una vista de menú y un montaje sidebar.main del MISMO módulo suman entradas para el umbral (1+1=2): botón propio, con el montaje listo para incluirse por su ruta real.'
);
$assert(
    ($sectionsByKey['mas']['label'] ?? '') === \App\UI\ClickupSidebarCatalog::OVERFLOW_GROUP_LABEL
        && ($sectionsByKey['mas']['family'] ?? '') === 'collateral'
        && array_column($sectionsByKey['mas']['items'], 'view') === ['fichador_panel']
        && ($sectionsByKey['mas']['items'][0]['_panel_subgroup'] ?? '') === 'Fichador de pruebas',
    'Un módulo externo con una sola entrada no monta botón propio: cae en "Más", separado por su nombre en _panel_subgroup.'
);

$ticketsItem = null;
foreach ($sectionsByKey['crm']['items'] as $item) {
    if (($item['view'] ?? '') === 'tickets') {
        $ticketsItem = $item;
    }
}
$assert(
    is_array($ticketsItem)
        && $ticketsItem['_panel_badge'] === 3
        && $ticketsItem['_panel_count'] === 7,
    'Los contadores del panel se derivan de $sidebar_badges y $kpis_reales ya calculados: buildContextSections() no consulta nada.'
);

/* -------------------------------------------------------------------------
 * 7.3 CRMUI-020h: icono único por área, determinista, y sin referencias
 * rotas al catálogo de iconos. El reparto de 7.1 (panel, espacios, finanzas,
 * grupo:Grupo, module:flota_test, module:taller_test, mas) es exactamente el
 * escenario con colisiones reales usado arriba.
 * ---------------------------------------------------------------------- */

$sectionIconIdentities = [];
foreach ($sections as $section) {
    $iconKey = (string) ($section['icon'] ?? '');
    $glyph = \App\UI\LineMdSidebarIcons::glyphKeyFor($iconKey);
    $sectionIconIdentities[] = $glyph !== null ? ('linemd:' . $glyph) : ('legacy:' . strtolower($iconKey));
}
$assert(
    count($sectionIconIdentities) === count(array_unique($sectionIconIdentities)),
    'Ningún área del rail comparte glifo con otra, con un catálogo realista de núcleo + grupo de administrador + módulos (taller_test, sin icon_key resoluble, se reasigna). Identidades: ' . implode(', ', $sectionIconIdentities) . '.'
);
$assert(
    !in_array('chart', array_column($sections, 'icon'), true),
    'CRMUI-020h corrigió la referencia rota a "chart": ningún área del rail la usa.'
);

// Determinista y estable: mismo catálogo de entrada -mismo orden, mismo
// contenido- produce siempre el mismo reparto de iconos, sin aleatoriedad.
$sectionsAgain = \App\UI\ClickupSidebarCatalog::buildContextSections(
    $navigation['main_items'],
    $sectionMoreItems,
    $sectionMounts,
    ['tickets' => ['v1' => 1, 'v2' => 7]],
    ['tickets' => 3],
    $moduleNames
);
$assert(
    array_column($sections, 'icon') === array_column($sectionsAgain, 'icon'),
    'El reparto de iconos es determinista: la misma llamada, dos veces, asigna exactamente los mismos iconos en el mismo orden.'
);

// CRMUI-020h (corrección en vivo): 'home' es un glifo RESERVADO: el reparto
// automático nunca puede reasignarlo a otra área, ni siquiera cuando todo lo
// demás en la lista de candidatos está libre. Reproduce el defecto real que
// motivó la reserva: un módulo externo (p.ej. captación de vehículos) cuyo
// icon_key ('directions_car') no resuelve en ningún catálogo -ni Line MD ni
// el heredado- no puede "heredar" la casa del único núcleo sólo porque
// 'home' sería, si no, el primer glifo libre.
// Lote "un solo pin de CRM": con Panel, Espacios y Finanzas fundidos en
// `crm`, la reserva baja de tres glifos a uno solo -'home'-. 'folder' (antes
// de Espacios) y 'briefcase' (antes de Finanzas) vuelven al fondo común de
// self::fallbackIconPool(): la aserción de arriba (icono de "grupo:Grupo")
// ya lo demuestra con un caso real.
$reservedGlyphs = \App\UI\ClickupSidebarCatalog::reservedAreaGlyphs();
$assert(
    $reservedGlyphs === ['home'],
    'El único grupo núcleo (`crm`) reserva exactamente el glifo "home", derivado de CONTEXT_SECTION_GROUPS. Obtenido: ' . implode(', ', $reservedGlyphs) . '.'
);

// 'dashboard' llega en $main_items (no en $more_items): es la única forma en
// que una vista Core aterriza en `crm` con este catálogo real -Dashboard
// encabeza siempre el rail, ver buildNavigation()-.
$captacionMainItems = [
    ['view' => 'dashboard', 'title' => 'Dashboard', 'url' => ''],
];
$captacionMoreItems = [
    ['view' => 'capt_a', 'title' => 'Captación A', 'url' => '', 'slug' => 'captacion_test', 'is_core' => false, 'icon_key' => 'directions_car'],
    ['view' => 'capt_b', 'title' => 'Captación B', 'url' => '', 'slug' => 'captacion_test', 'is_core' => false],
];
$captacionSections = \App\UI\ClickupSidebarCatalog::buildContextSections(
    $captacionMainItems,
    $captacionMoreItems,
    [],
    [],
    [],
    ['captacion_test' => 'Captación de vehículos de pruebas']
);
$captacionByKey = [];
foreach ($captacionSections as $captacionSection) {
    $captacionByKey[$captacionSection['key']] = $captacionSection;
}
$assert(
    \App\UI\LineMdSidebarIcons::glyphKeyFor((string) ($captacionByKey['crm']['icon'] ?? '')) === 'home',
    '`crm` -que aloja Dashboard, el pin que de verdad es el inicio- es quien pinta la casa: su icono resuelve a "home".'
);
$assert(
    !in_array(
        \App\UI\LineMdSidebarIcons::glyphKeyFor((string) ($captacionByKey['module:captacion_test']['icon'] ?? '')),
        $reservedGlyphs,
        true
    ),
    'Un módulo cuyo icon_key no resuelve en ningún catálogo (icon_key "directions_car", como captacion_vehiculos en producción) nunca recibe un glifo reservado al grupo núcleo -"home"-, aunque estuviera libre. Recibido: ' . (string) ($captacionByKey['module:captacion_test']['icon'] ?? '') . '.'
);

// Unicidad Y reserva juntas: ningún área comparte glifo (como ya se prueba
// arriba) y, además, ninguna sección salvo `crm` puede acabar en "home".
$captacionIconsExceptCrm = [];
foreach ($captacionSections as $captacionSection) {
    if ($captacionSection['key'] !== 'crm') {
        $captacionIconsExceptCrm[] = \App\UI\LineMdSidebarIcons::glyphKeyFor((string) $captacionSection['icon']);
    }
}
$assert(
    !in_array('home', $captacionIconsExceptCrm, true),
    '"home" no aparece en ninguna sección salvo `crm`: la reserva y la unicidad se cumplen juntas, no una a costa de la otra.'
);

// La reserva sigue activa aunque el núcleo no tenga presencia en este
// catálogo aislado: varios módulos que colisionan entre sí (ninguno resuelve)
// tampoco pueden "caer" en "home" por reparto automático, aunque esté libre
// por no haber ningún grupo núcleo en este catálogo.
$multiCollisionMoreItems = [];
for ($collisionIndex = 1; $collisionIndex <= 5; $collisionIndex++) {
    $collisionSlug = 'colisiona' . $collisionIndex;
    $multiCollisionMoreItems[] = ['view' => $collisionSlug . '_a', 'title' => 'A', 'url' => '', 'slug' => $collisionSlug, 'is_core' => false, 'icon_key' => 'inexistente'];
    $multiCollisionMoreItems[] = ['view' => $collisionSlug . '_b', 'title' => 'B', 'url' => '', 'slug' => $collisionSlug, 'is_core' => false];
}
$multiCollisionSections = \App\UI\ClickupSidebarCatalog::buildContextSections([], $multiCollisionMoreItems, [], [], []);
$multiCollisionIcons = array_map(
    static fn (string $iconKey): ?string => \App\UI\LineMdSidebarIcons::glyphKeyFor($iconKey),
    array_column($multiCollisionSections, 'icon')
);
$assert(
    count(array_intersect($multiCollisionIcons, $reservedGlyphs)) === 0
        && count($multiCollisionIcons) === count(array_unique($multiCollisionIcons)),
    'Varios módulos sin icono resoluble, todos en colisión entre sí, se reparten glifos únicos y NINGUNO recibe el glifo reservado al grupo núcleo ("home"), aunque esté libre por no haber grupo núcleo en este catálogo. Obtenidos: ' . implode(', ', $multiCollisionIcons) . '.'
);

// Nota de alcance: la reserva protege el FALLBACK -lo que el algoritmo elige
// por su cuenta-, no la resolución directa. Si el manifiesto de un módulo o
// grupo de administrador resuelve, SIN colisión, al mismo glifo que tenía un
// grupo núcleo retirado (p.ej. 'folder', que llevaba Espacios antes de este
// lote), esa resolución se conserva -CRMUI-020h, requisito 1-: el caso de
// "grupo:Grupo" en 7.1, arriba, ya lo demuestra con 'folder' desde que dejó
// de colisionar con el núcleo.

// CRMUI-020h (corrección en vivo): dos grupos de ADMINISTRADOR -no un módulo,
// no Espacios- que colisionan entre sí (ambos parten de
// CONTEXT_SECTION_GROUP_ICON = 'folder') también se reparten sin duplicar,
// aislado del resto del catálogo para que el resultado no dependa de qué
// glifo esté libre en un escenario más grande.
$twoAdminGroupsMoreItems = [
    ['view' => 'admin_a_child', 'title' => 'Admin A Child', 'url' => '', '_sidebar_group_title' => 'Grupo Admin A'],
    ['view' => 'admin_b_child', 'title' => 'Admin B Child', 'url' => '', '_sidebar_group_title' => 'Grupo Admin B'],
];
$twoAdminGroupsSections = \App\UI\ClickupSidebarCatalog::buildContextSections([], $twoAdminGroupsMoreItems, [], [], []);
$twoAdminGroupsIcons = array_column($twoAdminGroupsSections, 'icon');
$assert(
    count($twoAdminGroupsSections) === 2
        && $twoAdminGroupsIcons[0] === \App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUP_ICON
        && $twoAdminGroupsIcons[1] !== \App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUP_ICON
        && $twoAdminGroupsIcons[0] !== $twoAdminGroupsIcons[1],
    'Dos grupos de administrador que colisionan entre sí (mismo icono deseado por defecto) se reparten sin duplicar: el primero por orden de catálogo conserva el icono declarado, el segundo se reasigna. Obtenidos: ' . implode(', ', $twoAdminGroupsIcons) . '.'
);

// Ninguna de las claves declaradas en el propio servicio -las que arrancan
// el reparto antes de cualquier colisión- puede quedar sin resolver: es el
// defecto exacto que motivó este lote ('chart' no existía en ningún catálogo
// Line MD).
$declaredIconGaps = [];
foreach (\App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS as $groupKey => $groupMeta) {
    if (\App\UI\LineMdSidebarIcons::glyphKeyFor((string) $groupMeta['icon']) === null) {
        $declaredIconGaps[] = $groupKey;
    }
}
foreach ([
    \App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_GROUP_ICON => 'CONTEXT_SECTION_GROUP_ICON',
    \App\UI\ClickupSidebarCatalog::MODULE_GROUP_ICON => 'MODULE_GROUP_ICON',
    \App\UI\ClickupSidebarCatalog::OVERFLOW_GROUP_ICON => 'OVERFLOW_GROUP_ICON',
] as $declaredIcon => $declaredIconLabel) {
    if (\App\UI\LineMdSidebarIcons::glyphKeyFor((string) $declaredIcon) === null) {
        $declaredIconGaps[] = $declaredIconLabel;
    }
}
$assert(
    $declaredIconGaps === [],
    'Todo icono DESEADO declarado por el propio servicio -grupos núcleo, grupo de administrador, módulo sin icon_key y "Más"- resuelve en la familia Line MD, sin depender de la reasignación por colisión. Sin resolver: ' . implode(', ', $declaredIconGaps) . '.'
);

// El icono de un módulo sale de su manifiesto cuando SÍ resuelve: catálogo
// aislado -sin núcleo ni otros módulos con los que colisionar- para que el
// resultado esperado no dependa de qué glifo haya libre en un escenario más
// grande. icon_key='account-add' es un glifo real de Line MD.
$manifestOnlyMoreItems = [
    ['view' => 'crm_a', 'title' => 'CRM A', 'url' => '', 'slug' => 'crm_ext_test', 'is_core' => false, 'icon_key' => 'account-add'],
    ['view' => 'crm_b', 'title' => 'CRM B', 'url' => '', 'slug' => 'crm_ext_test', 'is_core' => false],
];
$manifestSections = \App\UI\ClickupSidebarCatalog::buildContextSections(
    [],
    $manifestOnlyMoreItems,
    [],
    [],
    [],
    ['crm_ext_test' => 'CRM externo de pruebas']
);
$manifestSectionsByKey = [];
foreach ($manifestSections as $manifestSection) {
    $manifestSectionsByKey[$manifestSection['key']] = $manifestSection;
}
$assert(
    ($manifestSectionsByKey['module:crm_ext_test']['icon'] ?? '') === 'account-add',
    'El icono de un módulo sale de su manifiesto (icon_key de su primera entrada) cuando resuelve y no colisiona con ninguna otra área: no se reasigna sin motivo.'
);

// El catálogo heredado (GestorModulos::obtenerCatalogoIconosSidebar()) sigue
// contando para decidir si dos áreas colisionan, aunque no sea Line MD: dos
// módulos con el MISMO icon_key heredado ('users', fuera de la familia local)
// no pueden compartir glifo tampoco.
$legacyIconosMenu = ['users' => '<path/>', 'briefcase' => '<path/>'];
$legacyCollisionMoreItems = [
    ['view' => 'leg_a', 'title' => 'Legacy A', 'url' => '', 'slug' => 'legacy_one', 'is_core' => false, 'icon_key' => 'users'],
    ['view' => 'leg_a2', 'title' => 'Legacy A2', 'url' => '', 'slug' => 'legacy_one', 'is_core' => false],
    ['view' => 'leg_b', 'title' => 'Legacy B', 'url' => '', 'slug' => 'legacy_two', 'is_core' => false, 'icon_key' => 'users'],
    ['view' => 'leg_b2', 'title' => 'Legacy B2', 'url' => '', 'slug' => 'legacy_two', 'is_core' => false],
];
$legacySections = \App\UI\ClickupSidebarCatalog::buildContextSections(
    [],
    $legacyCollisionMoreItems,
    [],
    [],
    [],
    ['legacy_one' => 'Legacy Uno', 'legacy_two' => 'Legacy Dos'],
    $legacyIconosMenu
);
$legacySectionIcons = array_column($legacySections, 'icon');
$assert(
    count($legacySectionIcons) === count(array_unique($legacySectionIcons)),
    'Dos módulos con el mismo icon_key heredado (fuera de la familia Line MD, vía $iconos_menu) tampoco comparten glifo: uno de los dos se reasigna.'
);

/* -------------------------------------------------------------------------
 * 7.4 El orden de las áreas del rail es el natural del catálogo.
 * ---------------------------------------------------------------------- */

$assert(
    $sectionKeys === ['crm', 'grupo:Grupo', 'module:flota_test', 'module:taller_test', 'mas'],
    'El rail conserva el orden natural del catálogo: la reordenación por usuario (CRMUI-020h) se retiró con el resto de la personalización del sidebar. Obtenido: ' . implode(', ', $sectionKeys) . '.'
);
$assert(
    !method_exists(\App\UI\ClickupSidebarCatalog::class, 'applyAreaOrder')
        && !str_contains($service, 'applyAreaOrder')
        && !str_contains($service, 'ClickupSidebarPins'),
    'applyAreaOrder() y toda referencia al servicio de pines desaparecen del catálogo: ningún orden por usuario sobrevive.'
);

/* -- 7.2 Tope de 8 botones: desbordamiento estable por orden de catálogo -- */

$overflowMoreItems = [];
for ($moduleIndex = 1; $moduleIndex <= 9; $moduleIndex++) {
    $overflowSlug = 'ovf' . $moduleIndex;
    $overflowMoreItems[] = ['view' => $overflowSlug . '_a', 'title' => 'A', 'url' => '', 'slug' => $overflowSlug, 'is_core' => false];
    $overflowMoreItems[] = ['view' => $overflowSlug . '_b', 'title' => 'B', 'url' => '', 'slug' => $overflowSlug, 'is_core' => false];
}
$overflowSections = \App\UI\ClickupSidebarCatalog::buildContextSections([], $overflowMoreItems, [], [], []);
$overflowKeys = array_column($overflowSections, 'key');
$assert(
    count($overflowSections) === \App\UI\ClickupSidebarCatalog::RAIL_GROUP_LIMIT
        && $overflowKeys === ['module:ovf1', 'module:ovf2', 'module:ovf3', 'module:ovf4', 'module:ovf5', 'module:ovf6', 'module:ovf7', 'mas']
        && end($overflowKeys) === \App\UI\ClickupSidebarCatalog::OVERFLOW_GROUP_KEY,
    'Con 9 módulos de 2 entradas el rail se corta en 8 botones: los 7 primeros por orden de catálogo, "Más" absorbe el resto. Obtenido: ' . implode(', ', $overflowKeys) . '.'
);
$overflowByKey = [];
foreach ($overflowSections as $overflowSection) {
    $overflowByKey[$overflowSection['key']] = $overflowSection;
}
$assert(
    array_column($overflowByKey['mas']['items'], 'view') === ['ovf8_a', 'ovf8_b', 'ovf9_a', 'ovf9_b']
        && $overflowByKey['mas']['items'][0]['_panel_subgroup'] === 'Ovf8'
        && $overflowByKey['mas']['items'][2]['_panel_subgroup'] === 'Ovf9',
    'Los módulos que no caben en el tope llegan íntegros a "Más", agrupados bajo el nombre de su propio módulo desbordado.'
);

/* -------------------------------------------------------------------------
 * 7.5 Lote "un solo pin de CRM": comportamiento sobre la salida REAL de
 * buildContextSections() (no str_contains sobre el fichero) — tope que sólo
 * recorta módulos, orden alfabético por etiqueta visible con acentos y
 * slugs deliberadamente desordenados, exactamente dos separadores
 * declarados (con y sin desbordamiento), y grupo de administrador por
 * debajo del primer separador.
 * ---------------------------------------------------------------------- */

// -- 7.5.1: con muchos módulos externos, el único grupo núcleo sigue
// presente y sin recortar; el tope sólo puede tocar módulos. --
$manyModulesMainItems = [
    ['view' => 'dashboard', 'title' => 'Dashboard', 'url' => ''],
];
$manyModulesMoreItems = [
    ['view' => 'clientes', 'title' => 'Clientes', 'url' => ''],
    ['view' => 'gestion', 'title' => 'Gestión', 'url' => ''],
];
for ($manyModulesIndex = 1; $manyModulesIndex <= 10; $manyModulesIndex++) {
    $manyModulesSlug = 'muchos' . $manyModulesIndex;
    $manyModulesMoreItems[] = ['view' => $manyModulesSlug . '_a', 'title' => 'A', 'url' => '', 'slug' => $manyModulesSlug, 'is_core' => false];
    $manyModulesMoreItems[] = ['view' => $manyModulesSlug . '_b', 'title' => 'B', 'url' => '', 'slug' => $manyModulesSlug, 'is_core' => false];
}
$manyModulesSections = \App\UI\ClickupSidebarCatalog::buildContextSections($manyModulesMainItems, $manyModulesMoreItems, [], [], []);
$manyModulesKeys = array_column($manyModulesSections, 'key');
$assert(
    count($manyModulesSections) === \App\UI\ClickupSidebarCatalog::RAIL_GROUP_LIMIT
        && array_slice($manyModulesKeys, 0, 1) === ['crm']
        && end($manyModulesKeys) === \App\UI\ClickupSidebarCatalog::OVERFLOW_GROUP_KEY,
    'Con 10 módulos externos de 2 entradas cada uno, el rail se corta en self::RAIL_GROUP_LIMIT botones y el único núcleo (`crm`, con Dashboard/Clientes/Gestión dentro) sigue íntegro en cabeza: el recorte sólo pudo tocar módulos. Obtenido: ' . implode(', ', $manyModulesKeys) . '.'
);

// -- 7.5.2: orden alfabético por ETIQUETA VISIBLE, con acentos y slugs
// deliberadamente desordenados respecto a esa etiqueta (el slug empieza por
// 'zzz'/'mmm'/'aaa', justo al revés del alfabeto de la etiqueta que lee el
// usuario), usando Collator('es_ES') -camino principal, ext-intl instalado
// en la imagen de producción, Dockerfile:24-. -*
$alphaMoreItems = [
    ['view' => 'nandu_a', 'title' => 'A', 'url' => '', 'slug' => 'zzz_nandu', 'is_core' => false],
    ['view' => 'nandu_b', 'title' => 'B', 'url' => '', 'slug' => 'zzz_nandu', 'is_core' => false],
    ['view' => 'album_a', 'title' => 'A', 'url' => '', 'slug' => 'aaa_album', 'is_core' => false],
    ['view' => 'album_b', 'title' => 'B', 'url' => '', 'slug' => 'aaa_album', 'is_core' => false],
    ['view' => 'broker_a', 'title' => 'A', 'url' => '', 'slug' => 'mmm_broker', 'is_core' => false],
    ['view' => 'broker_b', 'title' => 'B', 'url' => '', 'slug' => 'mmm_broker', 'is_core' => false],
];
$alphaModuleNames = [
    'zzz_nandu' => 'Ñandú',
    'aaa_album' => 'Álbum',
    'mmm_broker' => 'Broker',
];
$alphaSections = \App\UI\ClickupSidebarCatalog::buildContextSections([], $alphaMoreItems, [], [], [], $alphaModuleNames);
$alphaLabels = array_column($alphaSections, 'label');
$assert(
    $alphaLabels === ['Álbum', 'Broker', 'Ñandú'],
    'Los botones de módulo se ordenan por la ETIQUETA VISIBLE (Collator es_ES), no por el slug -deliberadamente al revés del alfabeto de la etiqueta (aaa_album/mmm_broker/zzz_nandu)- ni por aparición en el catálogo (Ñandú, Álbum, Broker, en ese orden de entrada). Obtenido: ' . implode(', ', $alphaLabels) . '.'
);

// -- 7.5.3: exactamente dos separadores declarados CON desbordamiento -- el
// escenario de 7.1 (núcleo + grupo de administrador + dos módulos con botón
// propio + "Más") es el caso realista con las tres piezas a la vez.
$dividerFlags = array_column($sections, 'divider_before');
$dividerCount = count(array_filter($dividerFlags));
$dividerByKey = array_combine(array_column($sections, 'key'), $dividerFlags);
$assert(
    $dividerCount === 2
        && $dividerByKey['grupo:Grupo'] === true
        && $dividerByKey['mas'] === true
        && $dividerByKey['crm'] === false
        && $dividerByKey['module:flota_test'] === false
        && $dividerByKey['module:taller_test'] === false,
    'Con desbordamiento, buildContextSections() declara EXACTAMENTE dos separadores: uno antes de la primera sección colateral (el grupo de administrador, que baja con los externos) y otro antes de "Más" -nunca en el núcleo ni entre dos módulos-. Recibido: ' . json_encode($dividerByKey) . '.'
);
// El mismo par de reglas en un catálogo sin grupos de administrador (7.2:
// nueve módulos de 2 entradas, sin núcleo): la primera sección colateral es
// directamente el primer módulo por orden alfabético, y "Más" sigue trayendo
// el segundo separador.
$overflowDividerByKey = array_combine(array_column($overflowSections, 'key'), array_column($overflowSections, 'divider_before'));
$assert(
    array_sum(array_map('intval', $overflowDividerByKey)) === 2
        && $overflowDividerByKey['module:ovf1'] === true
        && $overflowDividerByKey['mas'] === true,
    'Con desbordamiento y SIN grupos núcleo ni de administrador en el catálogo, sigue habiendo exactamente dos separadores: antes del primer módulo con botón propio y antes de "Más". Recibido: ' . json_encode($overflowDividerByKey) . '.'
);

// -- 7.5.4: exactamente UN separador declarado SIN desbordamiento -- un
// grupo de administrador y un módulo de 2 entradas caben de sobra en el
// tope: no hay "Más", así que sólo puede haber un separador (núcleo →
// colateral), nunca dos.
$noOverflowMoreItems = [
    ['view' => 'sin_desborde_child', 'title' => 'Hijo', 'url' => '', '_sidebar_group_title' => 'Grupo sin desborde'],
    ['view' => 'nod_a', 'title' => 'A', 'url' => '', 'slug' => 'nod_test', 'is_core' => false],
    ['view' => 'nod_b', 'title' => 'B', 'url' => '', 'slug' => 'nod_test', 'is_core' => false],
];
$noOverflowSections = \App\UI\ClickupSidebarCatalog::buildContextSections(
    [['view' => 'dashboard', 'title' => 'Dashboard', 'url' => '']],
    $noOverflowMoreItems,
    [],
    [],
    [],
    ['nod_test' => 'Sin desborde de pruebas']
);
$noOverflowKeys = array_column($noOverflowSections, 'key');
$noOverflowDividerCount = count(array_filter(array_column($noOverflowSections, 'divider_before')));
$assert(
    !in_array(\App\UI\ClickupSidebarCatalog::OVERFLOW_GROUP_KEY, $noOverflowKeys, true)
        && $noOverflowDividerCount === 1,
    'Sin desbordamiento, "Más" no se genera -ni pinta su separador- y sólo queda el separador núcleo → colateral: exactamente uno, no dos. Claves: ' . implode(', ', $noOverflowKeys) . '; separadores: ' . $noOverflowDividerCount . '.'
);

// -- 7.5.5: sin ninguna sección colateral, cero separadores. --
$onlyCoreSections = \App\UI\ClickupSidebarCatalog::buildContextSections(
    [['view' => 'dashboard', 'title' => 'Dashboard', 'url' => '']],
    [['view' => 'clientes', 'title' => 'Clientes', 'url' => ''], ['view' => 'gestion', 'title' => 'Gestión', 'url' => '']],
    [],
    [],
    []
);
$assert(
    count(array_filter(array_column($onlyCoreSections, 'divider_before'))) === 0,
    'Con sólo el núcleo (sin grupos de administrador ni módulos externos), ningún separador se declara: no hay nada que separar del bloque del CRM.'
);

// -- 7.5.6: el grupo de administrador cae por debajo del primer separador,
// no arriba: su family es `collateral` (no `core`, decisión del usuario) y
// es precisamente la sección que trae el primer separador -nunca el núcleo-.
$assert(
    $sectionsByKey['grupo:Grupo']['family'] === 'collateral'
        && $sectionsByKey['crm']['family'] === 'core'
        && $dividerByKey['grupo:Grupo'] === true,
    'El grupo de administrador ("Grupo") baja con los externos -family: collateral- y es la sección que trae el separador de entrada al bloque colateral; el único núcleo (`crm`) permanece `core` y sin separador propio.'
);

/* -------------------------------------------------------------------------
 * 7.6 Lote "un solo pin de CRM": comportamiento sobre la salida REAL de
 * buildContextSections() -no un literal de CONTEXT_SECTION_BY_VIEW- con las
 * quince vistas de stock del CRM básico. Exactamente un grupo núcleo; toda
 * vista de stock aterriza en él, ninguna queda huérfana ni se reparte en un
 * segundo grupo por accidente.
 * ---------------------------------------------------------------------- */
$stockCoreViews = [
    'dashboard', 'calendario', 'tareas', 'notas', 'whiteboards', 'intranet',
    'media', 'informes', 'clientes', 'prospectos', 'gestion', 'tickets',
    'knowledge', 'formularios_submissions', 'booking_panel',
];
$stockMainItems = [];
$stockMoreItems = [];
foreach ($stockCoreViews as $stockViewIndex => $stockViewId) {
    $stockEntry = ['view' => $stockViewId, 'title' => ucfirst($stockViewId), 'url' => ''];
    if ($stockViewIndex === 0) {
        // Dashboard encabeza siempre $main_items (buildNavigation()); el
        // resto de vistas de stock son raíces sueltas del catálogo, como
        // llegarían por $more_items en un catálogo real.
        $stockMainItems[] = $stockEntry;
        continue;
    }
    $stockMoreItems[] = $stockEntry;
}
$stockSections = \App\UI\ClickupSidebarCatalog::buildContextSections($stockMainItems, $stockMoreItems, [], [], []);
$assert(
    count($stockSections) === 1 && ($stockSections[0]['key'] ?? '') === 'crm',
    'Con sólo las quince vistas de stock del CRM básico (sin módulos ni grupos de administrador), buildContextSections() devuelve EXACTAMENTE un grupo núcleo, clave `crm`. Obtenido: ' . implode(', ', array_column($stockSections, 'key')) . '.'
);
$stockPlacedViews = array_column($stockSections[0]['items'] ?? [], 'view');
sort($stockPlacedViews);
$stockExpectedViews = $stockCoreViews;
sort($stockExpectedViews);
$assert(
    $stockPlacedViews === $stockExpectedViews,
    'Las quince vistas de stock aterrizan TODAS en el único grupo `crm`, ninguna queda huérfana ni se reparte en un segundo grupo. Obtenido: ' . implode(', ', $stockPlacedViews) . '.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
