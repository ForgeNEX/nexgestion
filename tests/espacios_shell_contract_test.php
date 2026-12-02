<?php

declare(strict_types=1);

/**
 * MD4-500 retiró Espacios como contenedor: las seis áreas que alojaba
 * (`tareas`, `whiteboards`, `notas`, `intranet`, `formularios_submissions`,
 * `knowledge`) volvieron a ser vistas sueltas de primer nivel. Este fichero
 * fijaba el shell (`views/espacios.php`), que ya no existe.
 *
 * La propiedad que protegía —que las vistas alojadas siguen siendo
 * alcanzables y que el shell no las rompía— se protege ahora en el modelo
 * nuevo comprobando que:
 *  - las seis vistas existen y son alcanzables como vistas sueltas de primer
 *    nivel, con su permiso conservado;
 *  - las URLs históricas `view=espacios&area=…` resuelven vía
 *    src/UI/EspaciosLegacyRoutes.php al mismo destino, conservando el resto
 *    de parámetros;
 *  - no queda markup, JS ni CSS huérfano del contenedor retirado.
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§5).
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. El contenedor no existe; el alias de compatibilidad sí.
 * ---------------------------------------------------------------------- */

$assert(!is_file($baseDir . '/views/espacios.php'), 'MD4-500: views/espacios.php ya no existe; Espacios no es un contenedor.');

$legacyRoutesPath = $baseDir . '/src/UI/EspaciosLegacyRoutes.php';
$assert(is_file($legacyRoutesPath), 'src/UI/EspaciosLegacyRoutes.php existe: es el único sitio donde vive el alias histórico.');
require_once $legacyRoutesPath;
require_once $baseDir . '/src/UI/ClickupSidebarCatalog.php';

$legacyClass = \App\UI\EspaciosLegacyRoutes::class;
$hasLegacyClass = class_exists($legacyClass);
$assert($hasLegacyClass, 'App\\UI\\EspaciosLegacyRoutes se carga correctamente.');

$formerlyHostedViews = [
    'tareas' => 'tareas',
    'pizarras' => 'whiteboards',
    'notas' => 'notas',
    'anuncios' => 'intranet',
    'formularios' => 'formularios_submissions',
    'conocimiento' => 'knowledge',
];
$formerlyHostedPermissions = [
    'tareas' => ['crm_core', 'tareas.ver'],
    'pizarras' => ['crm_core', 'whiteboards.ver'],
    'notas' => ['crm_core', 'notas.ver'],
    'anuncios' => ['crm_core', 'intranet.ver'],
    'formularios' => ['formularios', 'formularios_submissions.ver'],
    'conocimiento' => ['crm_core', 'knowledge.ver'],
];

if ($hasLegacyClass) {
    $assert(
        $legacyClass::AREA_VIEWS === $formerlyHostedViews,
        'EspaciosLegacyRoutes::AREA_VIEWS mapea las seis áreas históricas a sus vistas sueltas equivalentes.'
    );
    $assert(
        $legacyClass::AREA_PERMISSIONS === $formerlyHostedPermissions,
        'EspaciosLegacyRoutes::AREA_PERMISSIONS conserva el permiso exacto que exigía cada área dentro del contenedor: nadie gana ni pierde acceso.'
    );
    $assert(
        $legacyClass::FALLBACK_VIEW === 'dashboard',
        'Sin ningún área autorizada, el alias cae al Dashboard global en vez de a una pantalla vacía.'
    );
}

/* -------------------------------------------------------------------------
 * 2. Reachability: las seis vistas existen sueltas, con su permiso.
 * ---------------------------------------------------------------------- */

$registry = (string) file_get_contents($baseDir . '/src/Modulos/GestorModulos.php');

$standaloneViewDeclarations = [
    'tareas' => "['id' => 'tareas', 'title' => 'Tareas', 'menu' => true,",
    'whiteboards' => "['id' => 'whiteboards', 'title' => 'Pizarra', 'menu' => true,",
    'notas' => "['id' => 'notas', 'title' => 'Notas', 'menu' => true,",
    'intranet' => "['id' => 'intranet', 'title' => 'Intranet', 'menu' => true,",
    'knowledge' => "['id' => 'knowledge', 'title' => 'Conocimiento', 'menu' => true,",
];
foreach ($standaloneViewDeclarations as $viewId => $needle) {
    $assert(
        str_contains($registry, $needle) && str_contains($registry, "'permissions' => ['ver'"),
        "GestorModulos declara '{$viewId}' como vista suelta de menú (menu => true), alcanzable de primer nivel."
    );
}
// formularios_submissions vive en el módulo 'formularios', con entrada propia.
$assert(
    str_contains($registry, "'id' => 'formularios_submissions',")
        && str_contains($registry, "'title' => 'Formularios',")
        && str_contains($registry, "'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'gestionar'],"),
    "GestorModulos declara 'formularios_submissions' como vista suelta del módulo formularios, con permiso 'ver'."
);

// Ninguna de las seis perdió su permiso: cada entrada declara 'ver' entre sus
// permisos, la misma condición que exigía Espacios para dejarla entrar.
foreach (array_unique(array_values($formerlyHostedViews)) as $viewId) {
    $pattern = '/\[\s*\'id\'\s*=>\s*\'' . preg_quote($viewId, '/') . '\'.*?\'permissions\'\s*=>\s*\[([^\]]*)\]/s';
    $matched = (bool) preg_match($pattern, $registry, $matches);
    $hasVer = $matched && preg_match('/(^|,)\s*\'ver\'\s*(,|$)/', $matches[1]);
    $assert(
        $matched && $hasVer,
        "La vista '{$viewId}' conserva el permiso 'ver' en su registro de GestorModulos."
    );
}

/* -------------------------------------------------------------------------
 * 3. Cada vista antes alojada conserva su grupo en el catálogo del sidebar.
 * ---------------------------------------------------------------------- */

$catalogGroupless = [];
foreach (array_unique(array_values($formerlyHostedViews)) as $viewId) {
    if (!isset(\App\UI\ClickupSidebarCatalog::CONTEXT_SECTION_BY_VIEW[$viewId])) {
        $catalogGroupless[] = $viewId;
    }
}
$assert(
    $catalogGroupless === [],
    'Las seis vistas antes alojadas en Espacios siguen teniendo grupo propio en ClickupSidebarCatalog::CONTEXT_SECTION_BY_VIEW. Sin grupo: ' . implode(', ', $catalogGroupless) . '.'
);

/* -------------------------------------------------------------------------
 * 4. La constante de exclusión retirada no debe reaparecer.
 * ---------------------------------------------------------------------- */

// La clase que alojaba esa constante -src/UI/ClickupSidebarPins.php- se borró
// entera al retirar la personalización del sidebar, así que la exclusión no
// puede reaparecer ni ahí ni en el servicio que la sustituye.
$assert(
    !is_file($baseDir . '/src/UI/ClickupSidebarPins.php')
        && !str_contains(
            (string) file_get_contents($baseDir . '/src/UI/ClickupSidebarCatalog.php'),
            'ESPACIOS_PARTICIPANT_VIEWS'
        ),
    'ESPACIOS_PARTICIPANT_VIEWS no reaparece: el mecanismo de exclusión sigue retirado y su clase ya no existe.'
);

/* -------------------------------------------------------------------------
 * 5. Comportamiento de EspaciosLegacyRoutes::resolve() e isLegacyView().
 * ---------------------------------------------------------------------- */

if ($hasLegacyClass) {
    $assert(
        $legacyClass::isLegacyView('espacios')
            && $legacyClass::isLegacyView(' ESPACIOS ')
            && !$legacyClass::isLegacyView('tareas')
            && !$legacyClass::isLegacyView(''),
        'isLegacyView() reconoce "espacios" sin distinguir mayúsculas ni espacios, y sólo esa vista.'
    );

    $allowAll = static fn (string $slug, string $permission): bool => true;
    $allowNone = static fn (string $slug, string $permission): bool => false;

    // 5a. Cada área histórica resuelve a su vista suelta, conservando el
    // resto de parámetros y descartando los parámetros propios del
    // contenedor.
    foreach ($formerlyHostedViews as $area => $expectedView) {
        if ($area === 'formularios') {
            continue; // Caso especial: depende de `modo`, cubierto abajo.
        }
        $result = $legacyClass::resolve(
            ['view' => 'espacios', 'area' => $area, 'espacios_embed' => '1', 'foo' => 'bar', 'id' => '42'],
            $allowAll
        );
        $assert(
            $result['view'] === $expectedView
                && $result['query']['view'] === $expectedView
                && $result['query']['foo'] === 'bar'
                && $result['query']['id'] === '42'
                && !isset($result['query']['area'])
                && !isset($result['query']['espacios_embed']),
            "resolve() lleva view=espacios&area={$area} a '{$expectedView}', conservando otros parámetros y descartando los del contenedor."
        );
    }

    // 5b. `formularios` cambia de vista según `modo` (pestaña del
    // contenedor), sin propagar `modo` a la vista suelta.
    $formsCases = [
        '' => 'formularios_submissions',
        'gestionar' => 'formularios_manage',
        'builder' => 'formularios_builder',
    ];
    foreach ($formsCases as $modo => $expectedView) {
        $query = ['view' => 'espacios', 'area' => 'formularios'];
        if ($modo !== '') {
            $query['modo'] = $modo;
        }
        $result = $legacyClass::resolve($query, $allowAll);
        $assert(
            $result['view'] === $expectedView && !isset($result['query']['modo']),
            "resolve() lleva view=espacios&area=formularios&modo={$modo} a '{$expectedView}' sin propagar 'modo'."
        );
    }

    // 5c. Un área sin permiso cae a la primera área visible del usuario.
    $onlyNotas = static fn (string $slug, string $permission): bool => $permission === 'notas.ver';
    $result = $legacyClass::resolve(['view' => 'espacios', 'area' => 'formularios'], $onlyNotas);
    $assert(
        $result['view'] === 'notas',
        'Un área sin permiso cae a la primera área visible del usuario, no a un 404 ni a la solicitada sin permiso.'
    );

    // 5d. Sin ningún área autorizada, el alias cae al Dashboard global.
    $result = $legacyClass::resolve(['view' => 'espacios', 'area' => 'tareas'], $allowNone);
    $assert(
        $result['view'] === 'dashboard' && $result['query']['view'] === 'dashboard',
        'Sin ninguna área autorizada, el alias cae al Dashboard global en vez de una pantalla vacía.'
    );

    // 5e. Sin `area`, cae a la primera área visible del usuario (orden de
    // AREA_VIEWS).
    $result = $legacyClass::resolve(['view' => 'espacios'], $allowAll);
    $assert(
        $result['view'] === 'tareas',
        'Sin `area`, el alias aterriza en la primera área visible del usuario según el orden histórico de Espacios.'
    );
}

/* -------------------------------------------------------------------------
 * 6. admin.php y router.php resuelven la misma URL histórica al mismo
 *    destino, sin duplicar el mapa.
 * ---------------------------------------------------------------------- */

$admin = (string) file_get_contents($baseDir . '/admin.php');
$router = (string) file_get_contents($baseDir . '/router.php');

$assert(
    str_contains($admin, '\App\UI\EspaciosLegacyRoutes::isLegacyView(')
        && str_contains($admin, '\App\UI\EspaciosLegacyRoutes::resolve(')
        && str_contains($admin, "header('Location: ' . app_path('admin.php') . '?' . http_build_query(\$espaciosLegacyTarget['query']));"),
    'admin.php resuelve view=espacios[&area=…] con EspaciosLegacyRoutes y redirige a la URL canónica conservando parámetros.'
);
$assert(
    str_contains($router, '\App\UI\EspaciosLegacyRoutes::isLegacyView(')
        && str_contains($router, '\App\UI\EspaciosLegacyRoutes::resolve(')
        && str_contains($router, "\$view = \$espaciosLegacyTarget['view'];"),
    'router.php resuelve la misma URL histórica al mismo destino para la petición HTMX (fragmento).'
);
$assert(
    substr_count($admin, 'EspaciosLegacyRoutes::resolve(') === 1
        && substr_count($router, 'EspaciosLegacyRoutes::resolve(') === 1,
    'Ni admin.php ni router.php duplican la resolución: cada uno la invoca una sola vez y delega el mapa en EspaciosLegacyRoutes.'
);

/* -------------------------------------------------------------------------
 * 7. No queda markup, JS ni CSS huérfano del contenedor retirado.
 * ---------------------------------------------------------------------- */

$orphanNeedles = [
    'data-espacios-root',
    'espacios-module-content',
    'espaciosEmbedded',
    'espaciosDashboardEmbedding',
    'espacios_dashboard',
];
$surfacesToCheck = [
    'admin.php' => $admin,
    'router.php' => $router,
    'src/Modulos/GestorModulos.php' => $registry,
    'views/tareas.php' => (string) file_get_contents($baseDir . '/views/tareas.php'),
    'views/whiteboards.php' => (string) file_get_contents($baseDir . '/views/whiteboards.php'),
    'views/notas.php' => (string) file_get_contents($baseDir . '/views/notas.php'),
    'views/intranet.php' => (string) file_get_contents($baseDir . '/views/intranet.php'),
    'views/knowledge.php' => (string) file_get_contents($baseDir . '/views/knowledge.php'),
    'views/formularios/submissions.php' => (string) file_get_contents($baseDir . '/views/formularios/submissions.php'),
    'views/formularios/manage.php' => (string) file_get_contents($baseDir . '/views/formularios/manage.php'),
    'views/formularios/builder.php' => (string) file_get_contents($baseDir . '/views/formularios/builder.php'),
    'views/partials/module_hero.php' => (string) file_get_contents($baseDir . '/views/partials/module_hero.php'),
    'views/configuracion_sidebar.php' => (string) file_get_contents($baseDir . '/views/configuracion_sidebar.php'),
    'views/sidebar_clickup.php' => (string) file_get_contents($baseDir . '/views/sidebar_clickup.php'),
    'views/sidebar_menu.php' => (string) file_get_contents($baseDir . '/views/sidebar_menu.php'),
];
foreach ($surfacesToCheck as $label => $source) {
    $foundNeedles = array_values(array_filter(
        $orphanNeedles,
        static fn (string $needle): bool => str_contains($source, $needle)
    ));
    $assert(
        $foundNeedles === [],
        "{$label} no conserva restos del contenedor retirado. Encontrados: " . implode(', ', $foundNeedles) . '.'
    );
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
