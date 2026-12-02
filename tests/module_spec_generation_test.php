<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleSpecNormalizer.php';
require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleSpecSqlEmitter.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleSpecManifestEmitter.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleRecipeResolver.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleSpecWorkspaceGenerator.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleWorkspaceGuard.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleWorkspaceService.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/PublicModuleExtensionCatalog.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleValidationService.php';

use App\Modulos\Developer\ModuleRecipeResolver;
use App\Modulos\Developer\ModuleSpecWorkspaceGenerator;
use App\Modulos\Developer\PublicModuleExtensionCatalog;
use App\Modulos\Developer\ModuleSpecManifestEmitter;
use App\Modulos\Developer\ModuleSpecNormalizer;
use App\Modulos\Developer\ModuleSpecSqlEmitter;
use App\Modulos\Developer\ModuleValidationService;
use App\Modulos\Developer\ModuleWorkspaceGuard;
use App\Modulos\Developer\ModuleWorkspaceService;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$normalizer = new ModuleSpecNormalizer();
$spec = $normalizer->staffCrud([
    'version' => 1,
    'profile' => 'staff_crud',
    'entity' => [
        'singular' => 'Mantenimiento',
        'plural' => 'Mantenimientos',
        'fields' => [
            ['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'required' => true],
            ['key' => 'coste', 'label' => 'Coste', 'type' => 'decimal'],
            ['key' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['pendiente', 'cerrado']],
            ['key' => 'cliente_id', 'label' => 'Cliente', 'type' => 'relation', 'target' => 'client'],
        ],
    ],
], 'mantenimientos');

$sql = (new ModuleSpecSqlEmitter())->emit($spec);
$assert(str_contains($sql['mysql'], 'CREATE TABLE IF NOT EXISTS mantenimientos_items') && str_contains($sql['mysql'], 'coste DECIMAL(14,2) NULL') && str_contains($sql['mysql'], 'cliente_id BIGINT UNSIGNED NULL') && str_contains($sql['mysql'], 'PRIMARY KEY (id)'), 'El emisor SQL MySQL conserva tabla, tipos y clave primaria derivados del spec normalizado.');
$assert(str_contains($sql['sqlite'], 'CREATE TABLE IF NOT EXISTS mantenimientos_items') && str_contains($sql['sqlite'], 'coste NUMERIC NULL') && str_contains($sql['sqlite'], 'cliente_id INTEGER NULL') && str_contains($sql['sqlite'], 'id INTEGER PRIMARY KEY AUTOINCREMENT'), 'El emisor SQL SQLite conserva la equivalencia del driver sin interpolar entrada cruda.');

$manifest = (new ModuleSpecManifestEmitter())->emit('mantenimientos', 'Mantenimientos', $spec);
$assert(($manifest['slug'] ?? '') === 'mantenimientos' && ($manifest['views'][0]['id'] ?? '') === 'mantenimientos_items' && ($manifest['install_sql_mysql'] ?? '') === 'db/install.mysql.sql', 'El emisor de manifiesto usa el slug y ambos instaladores de la receta declarativa.');

$recipe = (new ModuleRecipeResolver())->resolve('staff_crud', ['list', 'form']);
$assert(($recipe['status'] ?? '') === 'generated_workspace' && in_array('actions/_guard.php', $recipe['workspace_files'] ?? [], true) && in_array('validate_module', $recipe['required_tools'] ?? [], true), 'La receta staff vincula los archivos, límites y validación canónicos.');
$calendarRecipe = (new ModuleRecipeResolver())->resolve('calendar_provider');
$assert(($calendarRecipe['status'] ?? '') === 'guided_workspace' && (($calendarRecipe['generation']['available'] ?? true) === false) && ($calendarRecipe['extension_points'] ?? []) === ['calendar.providers'] && in_array('crm://developer/guides/hooks-and-mounts', $calendarRecipe['required_resources'] ?? [], true), 'La receta de calendario diferencia el scaffold guiado de una generación inexistente y publica su provider real.');
$profileRecipe = (new ModuleRecipeResolver())->resolve('entity_profile_extension');
$assert(
    ($profileRecipe['status'] ?? '') === 'generated_workspace'
        && in_array('mounts/profile_panel.php', $profileRecipe['workspace_files'] ?? [], true)
        && in_array('mounts/sidebar_link.php', $profileRecipe['workspace_files_removed'] ?? [], true),
    'El perfil de panel de ficha ya se GENERA: su receta anuncia el panel y declara que el acceso de sidebar se retira.'
);
$assert(in_array('client.profile.panels', $profileRecipe['extension_points'] ?? [], true) && in_array('crm://developer/contracts/module.relations', $profileRecipe['required_resources'] ?? [], true) && in_array('crm://developer/contracts/module.core-capabilities', $profileRecipe['required_resources'] ?? [], true), 'La receta de perfiles dirige al mount contextual, los campos core y el contrato de relación autorizado.');
$apiRecipe = (new ModuleRecipeResolver())->resolve('module_api_provider');
$assert(in_array('crm://developer/contracts/module.module-api', $apiRecipe['required_resources'] ?? [], true) && in_array('ai.context.customer', $apiRecipe['extension_points'] ?? [], true), 'La receta module_api dirige a scopes públicos y contexto IA, no a actions staff implícitas.');
/*
 * LA RECETA DICE LA VERDAD SOBRE EL ARBOL. Hasta este lote anunciaba
 * `actions/create_servicio.php`, `actions/update_servicio.php` y
 * `views/servicios.php` -tres archivos que la generacion BORRA- y se callaba
 * los dos desinstaladores y el trinquete del propio modulo. Un agente que
 * siguiera la lista iba a leer archivos inexistentes en su primer intento.
 */
$generatedPaths = ModuleSpecWorkspaceGenerator::generatedPaths();
$generatedKeys = array_keys((new ModuleSpecWorkspaceGenerator())->staffCrud('mantenimientos', 'Mantenimientos', $spec));
sort($generatedPaths, SORT_STRING);
sort($generatedKeys, SORT_STRING);
$assert($generatedPaths === $generatedKeys, 'generatedPaths() enumera exactamente lo que el generador escribe.');
$assert(
    array_diff(ModuleSpecWorkspaceGenerator::generatedPaths(), $recipe['workspace_files'] ?? []) === [],
    'La receta anuncia todo lo que el generador escribe.'
);
$assert(
    array_intersect($recipe['workspace_files'] ?? [], $recipe['workspace_files_removed'] ?? []) === [],
    'La receta no anuncia ningun archivo que la generacion retira del scaffold.'
);

/*
 * LAS CAPACIDADES CAMBIAN LA RECETA. Antes se devolvian tal cual en
 * `requested_capabilities` y no anadian ni contrato ni criterio: pedirlas o no
 * pedirlas daba exactamente la misma respuesta.
 */
$sinCapacidades = (new ModuleRecipeResolver())->resolve('staff_crud');
$conPanel = (new ModuleRecipeResolver())->resolve('staff_crud', ['mount.client_profile']);
$assert(
    ($conPanel['resolved_capabilities']['mount.client_profile']['extension_point'] ?? '') === 'client.profile.panels'
        && in_array('module_mount_client_id', $conPanel['resolved_capabilities']['mount.client_profile']['context'] ?? [], true),
    'La capacidad de panel de cliente devuelve su point y la variable de contexto que lo entrega.'
);
$assert(
    count($conPanel['acceptance'] ?? []) > count($sinCapacidades['acceptance'] ?? [])
        && in_array('crm://developer/contracts/module.hooks', $conPanel['required_resources'] ?? [], true),
    'Pedir la capacidad anade contrato y criterio de aceptacion; no pedirla los deja fuera.'
);
$assert(
    (new ModuleRecipeResolver())->resolve('staff_crud', ['capacidad.inventada'])['unsupported_capabilities'] === ['capacidad.inventada'],
    'Una capacidad no publicada se declara no soportada en vez de devolverse como si lo estuviera.'
);

/*
 * Y EL POINT DECLARADO EXISTE DE VERDAD. El catalogo publico es el mismo que
 * valida `validate_module`, asi que una receta que nombre un point retirado
 * mandaria al agente a un mount que el runtime descarta.
 */
$puntosPublicos = [];
foreach (PublicModuleExtensionCatalog::extensionPoints() as $grupo) {
    foreach ($grupo as $punto) {
        $puntosPublicos[(string) ($punto['id'] ?? '')] = array_values((array) ($punto['context_variables'] ?? []));
    }
}
foreach (['mount.client_profile' => 'client.profile.panels', 'mount.prospect_profile' => 'prospect.profile.panels'] as $capacidad => $puntoEsperado) {
    $resuelta = (new ModuleRecipeResolver())->resolve('staff_crud', [$capacidad])['resolved_capabilities'][$capacidad] ?? [];
    $punto = (string) ($resuelta['extension_point'] ?? '');
    $assert(isset($puntosPublicos[$punto]), "La capacidad {$capacidad} apunta a un point publicado ({$punto}).");
    $assert(
        array_diff((array) ($resuelta['context'] ?? []), $puntosPublicos[$punto] ?? []) === [],
        "La capacidad {$capacidad} solo declara variables que su point entrega."
    );
}

try {
    (new ModuleRecipeResolver())->resolve('unknown');
    $assert(false, 'La receta rechaza perfiles no publicados.');
} catch (RuntimeException) {
    $assert(true, 'La receta rechaza perfiles no publicados.');
}

$root = sys_get_temp_dir() . '/nex_module_spec_' . bin2hex(random_bytes(6));
$custom = $root . '/modules_custom';
mkdir($custom, 0775, true);
$guard = new ModuleWorkspaceGuard($custom);
$workspace = new ModuleWorkspaceService($guard, dirname(__DIR__) . '/modules/_plantilla');
$workspaceResult = $workspace->scaffold('mantenimientos', 'Mantenimientos', [
    'version' => 1,
    'profile' => 'staff_crud',
    'entity' => [
        'singular' => 'Mantenimiento',
        'plural' => 'Mantenimientos',
        'fields' => [
            ['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'required' => true],
            ['key' => 'coste', 'label' => 'Coste', 'type' => 'decimal'],
            ['key' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['pendiente', 'cerrado']],
            ['key' => 'cliente_id', 'label' => 'Cliente', 'type' => 'relation', 'target' => 'client'],
        ],
    ],
]);
$modulePath = $custom . '/mantenimientos';

/*
 * LA COMPROBACION DURA: lo que la receta anuncia es, archivo a archivo, lo que
 * el tenant encuentra. `{slug}` es el unico comodin, y se sustituye aqui.
 */
$anunciados = array_map(
    static fn(string $ruta): string => str_replace('{slug}', 'mantenimientos', $ruta),
    (new ModuleRecipeResolver())->resolve('staff_crud')['workspace_files']
);
$reales = $workspaceResult['files'];
sort($anunciados, SORT_STRING);
sort($reales, SORT_STRING);
$assert(
    $anunciados === $reales,
    'La receta anuncia EXACTAMENTE el arbol que scaffold_module deja en el tenant.'
        . ($anunciados === $reales ? '' : ' Sobran: ' . implode(', ', array_diff($anunciados, $reales)) . ' | Faltan: ' . implode(', ', array_diff($reales, $anunciados))),
);
$assert(
    !str_contains(implode(' ', $reales), 'plantilla_') && !str_contains(implode(' ', $reales), 'plt_'),
    'Ningun archivo del arbol generado conserva el nombre del ejemplo origen.'
);
$assert(
    in_array('tools/mantenimientos_contract_test.php', $reales, true)
        && str_contains((string) file_get_contents($modulePath . '/tools/mantenimientos_contract_test.php'), 'tools/mantenimientos_contract_test.php'),
    'El trinquete del modulo se llama como el modulo, que es la ruta que el propio archivo manda ejecutar.'
);
$generatedManifest = json_decode((string) file_get_contents($modulePath . '/manifest.json'), true);
$assert(in_array('views/items.php', $workspaceResult['files'], true) && ($generatedManifest['actions'][0]['id'] ?? '') === 'create_item' && ($generatedManifest['mounts'][0]['permission'] ?? '') === 'mantenimientos_items.ver', 'scaffold_module genera manifest, actions, mount y vista del CRUD desde ModuleSpec.');
$generatedView = (string) file_get_contents($modulePath . '/views/items.php');
$assert(str_contains((string) file_get_contents($modulePath . '/actions/create_item.php'), "mantenimientos_action_bootstrap(['mantenimientos_items.gestionar'], ['POST'])") && str_contains((string) file_get_contents($modulePath . '/actions/create_item.php'), 'ModuleEntityRelationService') && str_contains($generatedView, 'data-core-entity-select') && str_contains($generatedView, 'data-core-entity-label') && str_contains($generatedView, 'ModuleEntityRelationService') && str_contains($generatedView, 'catch (\\RuntimeException)') && str_contains($generatedView, 'new ListDefinition'), 'El árbol generado conserva guard literal, relación server-side, hidratación autorizada de edición y CoreList en vez de depender de convenciones implícitas.');
$validation = (new ModuleValidationService($guard, dirname(__DIR__) . '/scripts/validate_module_manifests.php'))->validate('mantenimientos');
$assert(($validation['valid'] ?? false) === true, 'El CRUD generado pasa manifest, sintaxis y contrato semántico antes de instalarse.');
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec((string) file_get_contents($modulePath . '/db/install.sqlite.sql'));
    require $modulePath . '/lib.php';
    $entry = mantenimientos_validate(['titulo' => 'Cubierta', 'coste' => '24,50', 'estado' => 'pendiente']);
    $assert(($entry['ok'] ?? false) === true, 'La biblioteca generada normaliza los tipos declarados del ModuleSpec.');
    $optionalSelect = mantenimientos_validate(['titulo' => 'Sin estado', 'coste' => '', 'estado' => '']);
    $assert(($optionalSelect['ok'] ?? false) === true && array_key_exists('estado', $optionalSelect['data'] ?? []) && $optionalSelect['data']['estado'] === null, 'Un select no obligatorio permite el valor vacío y lo persiste como null.');
    if (($entry['ok'] ?? false) === true) {
        mantenimientos_insert($pdo, $entry['data']);
        $listed = mantenimientos_list($pdo, 'Cubierta', 'titulo_asc', 1, 10);
        $row = $listed['rows'][0] ?? [];
        $assert(($listed['total'] ?? 0) === 1 && ($row['titulo'] ?? '') === 'Cubierta' && (string) ($row['coste'] ?? '') === '24.5', 'El CRUD generado inserta y filtra datos propios mediante PDO y SQL del driver.');
        mantenimientos_update($pdo, (int) ($row['id'] ?? 0), ['titulo' => 'Cubierta revisada', 'coste' => '30.00', 'estado' => 'cerrado']);
        $updated = mantenimientos_find($pdo, (int) ($row['id'] ?? 0));
        $assert(($updated['titulo'] ?? '') === 'Cubierta revisada' && ($updated['estado'] ?? '') === 'cerrado', 'El CRUD generado edita el registro usando la misma biblioteca compartida con las actions.');
    }
}
/* -------------------------------------------------------------------------
 * PERFIL entity_profile_extension: un panel dentro de la ficha.
 *
 * Lo que este perfil tiene que demostrar es que el dueño del registro NO se
 * elige en un formulario: llega del contexto del point y se persiste como una
 * relación más, con la misma revalidación de servidor que cualquier otra.
 * ---------------------------------------------------------------------- */

$panelResult = $workspace->scaffold('avisos_ficha', 'Avisos de ficha', [
    'version' => 1,
    'profile' => 'entity_profile_extension',
    'host' => ['target' => 'client'],
    'entity' => [
        'singular' => 'Aviso',
        'plural' => 'Avisos',
        'fields' => [
            ['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'required' => true],
            ['key' => 'nota', 'label' => 'Nota', 'type' => 'textarea'],
        ],
    ],
]);
$panelPath = $custom . '/avisos_ficha';
$panelAnunciados = array_map(
    static fn(string $ruta): string => str_replace('{slug}', 'avisos_ficha', $ruta),
    (new ModuleRecipeResolver())->resolve('entity_profile_extension')['workspace_files']
);
$panelReales = $panelResult['files'];
sort($panelAnunciados, SORT_STRING);
sort($panelReales, SORT_STRING);
$assert($panelAnunciados === $panelReales, 'La receta del panel anuncia exactamente el arbol que deja scaffold_module.');
$assert(!in_array('mounts/sidebar_link.php', $panelReales, true), 'Un modulo de ficha no lleva acceso de sidebar: su panel lo sustituye.');

$panelManifest = json_decode((string) file_get_contents($panelPath . '/manifest.json'), true);
$assert(
    ($panelManifest['mounts'][0]['point'] ?? '') === 'client.profile.panels'
        && ($panelManifest['mounts'][0]['file'] ?? '') === 'profile_panel.php'
        && ($panelManifest['mounts'][0]['tab_id'] ?? '') === 'avisos_ficha'
        && count($panelManifest['mounts'] ?? []) === 1,
    'El manifiesto monta un unico panel en el point de la ficha de cliente.'
);
$panelSource = (string) file_get_contents($panelPath . '/mounts/profile_panel.php');
$assert(
    str_contains($panelSource, '$module_mount_client_id') && str_contains($panelSource, 'if ($hostId <= 0)'),
    'El panel lee el id del CONTEXTO del point y no pinta nada sin el.'
);
$assert(
    !str_contains($panelSource, 'clients') && !str_contains($panelSource, '$_GET'),
    'El panel no consulta tablas core ni recibe el dueno por la URL.'
);
$assert(
    str_contains($panelSource, 'ui_button_classes') && str_contains($panelSource, 'ui_badge_classes'),
    'El panel compone su piel con las primitivas publicas.'
);
$panelInstall = (string) file_get_contents($panelPath . '/db/install.sqlite.sql');
$assert(
    str_contains($panelInstall, 'client_id INTEGER NOT NULL') && str_contains((string) file_get_contents($panelPath . '/db/install.mysql.sql'), 'client_id BIGINT UNSIGNED NOT NULL'),
    'La columna del dueno se crea en los dos drivers como relacion obligatoria.'
);
$panelValidation = (new ModuleValidationService($guard, dirname(__DIR__) . '/scripts/validate_module_manifests.php'))->validate('avisos_ficha');
$assert(($panelValidation['valid'] ?? false) === true, 'El panel generado pasa manifest, sintaxis, contrato semantico y conformidad UI.');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $panelPdo = new PDO('sqlite::memory:');
    $panelPdo->exec($panelInstall);
    require $panelPath . '/lib.php';
    $sinDueno = avisos_ficha_validate(['titulo' => 'Revisar contrato']);
    $assert(($sinDueno['ok'] ?? true) === false, 'Sin dueno resuelto el registro se rechaza: la relacion es obligatoria y el servidor la revalida.');
    $panelPdo->exec("INSERT INTO avisos_ficha_items (client_id, titulo, nota) VALUES (7, 'Revisar contrato', 'Pendiente')");
    $panelPdo->exec("INSERT INTO avisos_ficha_items (client_id, titulo, nota) VALUES (9, 'De otra ficha', '')");
    $propios = avisos_ficha_list_by_host($panelPdo, 'client_id', 7, 5);
    $assert(count($propios) === 1 && ($propios[0]['titulo'] ?? '') === 'Revisar contrato', 'El panel lista solo los registros de SU ficha.');
    $assert(avisos_ficha_count_by_host($panelPdo, 'client_id', 7) === 1 && avisos_ficha_count_by_host($panelPdo, 'client_id', 0) === 0, 'El contador respeta la ficha y rechaza un id vacio.');
    $assert(avisos_ficha_list_by_host($panelPdo, 'columna_inventada', 7, 5) === [], 'Una columna que no pertenece al spec no llega nunca a la consulta.');
}

/* -------------------------------------------------------------------------
 * PERFIL dashboard_charts: un resumen agregado en el dashboard.
 *
 * Lo que este perfil tiene que demostrar es que el widget es una AGREGACION
 * declarada -dimension y medida-, no una consulta libre: de ahi sale el SQL,
 * de ahi sale la grafica, y por ahi no entra un nombre de columna que el spec
 * no publique.
 * ---------------------------------------------------------------------- */

$chartSpec = [
    'version' => 1,
    'profile' => 'dashboard_charts',
    'chart' => ['type' => 'donut', 'dimension' => 'estado', 'measure' => ['kind' => 'sum', 'field' => 'importe']],
    'entity' => [
        'singular' => 'Incidencia',
        'plural' => 'Incidencias',
        'fields' => [
            ['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'required' => true],
            ['key' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['abierta', 'cerrada']],
            ['key' => 'importe', 'label' => 'Importe', 'type' => 'decimal'],
        ],
    ],
];

$rechazos = [
    'un tipo de gráfica no publicado' => ['type' => 'pie', 'dimension' => 'estado', 'measure' => ['kind' => 'count']],
    'una dimensión que no es field del módulo' => ['type' => 'bar', 'dimension' => 'inventada', 'measure' => ['kind' => 'count']],
    'agrupar por un decimal' => ['type' => 'bar', 'dimension' => 'importe', 'measure' => ['kind' => 'count']],
    'sumar un campo de texto' => ['type' => 'bar', 'dimension' => 'estado', 'measure' => ['kind' => 'sum', 'field' => 'titulo']],
];
foreach ($rechazos as $motivo => $chartInvalido) {
    $intento = $chartSpec;
    $intento['chart'] = $chartInvalido;
    try {
        (new ModuleSpecNormalizer())->normalize($intento, 'incidencias_kpi');
        $assert(false, "El spec de dashboard rechaza {$motivo}.");
    } catch (RuntimeException) {
        $assert(true, "El spec de dashboard rechaza {$motivo}.");
    }
}

$chartResult = $workspace->scaffold('incidencias_kpi', 'Incidencias KPI', $chartSpec);
$chartPath = $custom . '/incidencias_kpi';
$chartAnunciados = array_map(
    static fn(string $ruta): string => str_replace('{slug}', 'incidencias_kpi', $ruta),
    (new ModuleRecipeResolver())->resolve('dashboard_charts')['workspace_files']
);
$chartReales = $chartResult['files'];
sort($chartAnunciados, SORT_STRING);
sort($chartReales, SORT_STRING);
$assert($chartAnunciados === $chartReales, 'La receta del dashboard anuncia exactamente el arbol que deja scaffold_module.');

$chartManifest = json_decode((string) file_get_contents($chartPath . '/manifest.json'), true);
$chartPoints = array_column((array) ($chartManifest['mounts'] ?? []), 'point');
$assert(
    in_array('dashboard.widgets', $chartPoints, true) && in_array('sidebar.main', $chartPoints, true),
    'El widget ACOMPANA al acceso de sidebar: un resumen sin sitio donde mantener sus datos seria un dashboard paralelo.'
);
$widgetSource = (string) file_get_contents($chartPath . '/mounts/dashboard_widget.php');
$assert(
    str_contains($widgetSource, "CRMAssetLoader.load('echarts')") && !str_contains($widgetSource, 'http'),
    'El widget pide ECharts por su loader publico y no trae ninguna URL externa.'
);
$assert(
    str_contains($widgetSource, "dataset.chartMounted") && str_contains($widgetSource, 'type="application/json"'),
    'El montaje es idempotente tras un swap y la serie viaja como dato, no interpolada dentro del script.'
);
$chartValidation = (new ModuleValidationService($guard, dirname(__DIR__) . '/scripts/validate_module_manifests.php'))->validate('incidencias_kpi');
$assert(($chartValidation['valid'] ?? false) === true, 'El modulo de dashboard generado pasa manifest, sintaxis, contrato semantico, assets y conformidad UI.');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $chartPdo = new PDO('sqlite::memory:');
    $chartPdo->exec((string) file_get_contents($chartPath . '/db/install.sqlite.sql'));
    require $chartPath . '/lib.php';
    $chartPdo->exec("INSERT INTO incidencias_kpi_items (titulo, estado, importe) VALUES ('A', 'abierta', 10.5)");
    $chartPdo->exec("INSERT INTO incidencias_kpi_items (titulo, estado, importe) VALUES ('B', 'abierta', 4.5)");
    $chartPdo->exec("INSERT INTO incidencias_kpi_items (titulo, estado, importe) VALUES ('C', 'cerrada', 2)");
    $suma = incidencias_kpi_chart_series($chartPdo, 'estado', 'sum', 'importe', 8);
    $assert($suma['labels'] === ['abierta', 'cerrada'] && $suma['values'] === [15.0, 2.0], 'La serie suma la medida declarada y agrupa por la dimension declarada.');
    $conteo = incidencias_kpi_chart_series($chartPdo, 'estado', 'count', '', 8);
    $assert($conteo['values'] === [2.0, 1.0], 'La misma serie cuenta registros cuando la medida es count.');
    $assert(
        incidencias_kpi_chart_series($chartPdo, 'columna_inventada', 'count', '', 8) === []
            && incidencias_kpi_chart_series($chartPdo, 'estado', 'sum', 'columna_inventada', 8) === [],
        'Ni la dimension ni la medida llegan a la consulta si no son fields declarados del modulo.'
    );
}

/*
 * Y LA RECETA DE UN PERFIL GUIADO TAMBIEN DICE LA VERDAD. Anunciaba dos
 * archivos de dieciocho, asi que un agente no sabia que el scaffold ya le
 * daba guard, actions, vista, mount, los cuatro SQL y su propio trinquete.
 */
$canonicalScaffold = $workspace->scaffold('guiado_canonico', 'Guiado canonico');
$canonicalAnunciados = array_map(
    static fn(string $ruta): string => str_replace('{slug}', 'guiado_canonico', $ruta),
    (new ModuleRecipeResolver())->resolve('settings_module')['workspace_files']
);
$canonicalReales = $canonicalScaffold['files'];
sort($canonicalAnunciados, SORT_STRING);
sort($canonicalReales, SORT_STRING);
$assert(
    $canonicalAnunciados === $canonicalReales,
    'La receta de un perfil guiado anuncia el arbol canonico completo que deja scaffold_module.'
        . ($canonicalAnunciados === $canonicalReales ? '' : ' Sobran: ' . implode(', ', array_diff($canonicalAnunciados, $canonicalReales)) . ' | Faltan: ' . implode(', ', array_diff($canonicalReales, $canonicalAnunciados))),
);

$cleanup = static function (string $directory) use (&$cleanup): void { foreach (scandir($directory) ?: [] as $entry) { if ($entry === '.' || $entry === '..') continue; $path = $directory . DIRECTORY_SEPARATOR . $entry; is_dir($path) && !is_link($path) ? $cleanup($path) : @unlink($path); } @rmdir($directory); };
$cleanup($root);

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "module_spec_generation_test: OK\n";
