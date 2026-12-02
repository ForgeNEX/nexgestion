<?php

declare(strict_types=1);

/**
 * RECORRIDO: LO QUE SE DISEÑA EN LA ZONA SE PINTA EN LA FICHA.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTA PRUEBA Y NO UNA DE CADENAS
 * ---------------------------------------------------------------------------
 * En esta serie ya han pasado pruebas por el motivo equivocado. Aqui no se
 * busca texto dentro de un fichero: se crean definiciones con el SERVICIO real,
 * se guardan valores con el servicio real, se rinde la ZONA real
 * (`views/configuracion_campos.php`) y se rinde el RENDIZADOR real de la ficha
 * (`views/partials/custom_field_profile_values.php`) con la salida real de
 * `groupBySection()` + `getEntityValues()`.
 *
 * Las dos afirmaciones que importan, y que son las dos mitades del encargo:
 *
 *   1. La ADHESION ES POR CONTRATO. Una entidad que NO esta declarada como
 *      superficie no aparece en la zona aunque tenga definiciones dentro.
 *   2. LO DISEÑADO SE PINTA. Cambiar la seccion, su etiqueta o el orden en la
 *      zona cambia lo que la ficha rinde, sin tocar el marcado de la ficha.
 *
 * El esquema sale de las MIGRACIONES REALES, no de un CREATE TABLE escrito
 * aqui: si la migracion cambia, esta prueba cambia con ella.
 */

$baseDir = dirname(__DIR__);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] SQLite PDO no está disponible." . PHP_EOL;
    exit(0);
}

require_once $baseDir . '/src/CustomFields/CustomFieldService.php';
require_once $baseDir . '/src/CustomFields/CustomFieldSurfaceRegistry.php';

use App\CustomFields\CustomFieldService;
use App\CustomFields\CustomFieldSurfaceRegistry;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach ([
    '20260428_000027_add_custom_fields_platform.sql',
    '20260817_000204_add_custom_field_sections_and_validation.sql',
] as $migration) {
    $path = $baseDir . '/db/migrations/sqlite/' . $migration;
    if (!is_file($path)) {
        echo '[FAIL] Falta la migración real ' . $migration . PHP_EOL;
        exit(1);
    }
    $pdo->exec((string) file_get_contents($path));
}

// Las dos tablas de entidad: de ahi salen los campos fijos que la zona pinta en
// gris, y `core_media` es donde vive el fichero al que apunta un campo `file`.
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT)');
$pdo->exec('CREATE TABLE core_media (id INTEGER PRIMARY KEY AUTOINCREMENT, filename TEXT)');
$pdo->exec("INSERT INTO core_media (id, filename) VALUES (77, 'contrato.pdf')");
$pdo->exec("INSERT INTO prospects (id, name) VALUES (5, 'Prospecto de prueba')");

$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
require_once $baseDir . '/helpers.php';

/* =========================================================================
 * PASO 1 — Se diseñan campos de prospecto DESDE EL SERVICIO que usa la accion.
 * ====================================================================== */

echo '--- Se diseñan los campos del prospecto ---' . PHP_EOL;

$disenar = static function (array $payload) use ($pdo, $assert): array {
    $result = CustomFieldService::upsertDefinition($pdo, $payload + ['entity_type' => 'prospect']);
    $assert(($result['ok'] ?? false) === true, 'Alta de `' . (string) $payload['field_key'] . '`: ' . (string) ($result['error'] ?? 'ok'));

    return $result;
};

$disenar(['field_key' => 'sector', 'label' => 'Sector', 'field_type' => 'text', 'sort_order' => 20, 'section_key' => 'general', 'is_active' => 1]);
$disenar(['field_key' => 'canales', 'label' => 'Canales', 'field_type' => 'multiselect', 'options_json' => '["Web","Feria"]', 'sort_order' => 10, 'section_key' => 'comercial', 'is_active' => 1]);
$disenar(['field_key' => 'presupuesto_cerrado', 'label' => 'Presupuesto cerrado', 'field_type' => 'bool', 'sort_order' => 20, 'section_key' => 'comercial', 'is_active' => 1]);
$disenar(['field_key' => 'contrato', 'label' => 'Contrato firmado', 'field_type' => 'file', 'sort_order' => 30, 'section_key' => 'comercial', 'is_active' => 1]);
$disenar(['field_key' => 'sin_valor', 'label' => 'Sin rellenar', 'field_type' => 'text', 'sort_order' => 40, 'section_key' => 'comercial', 'is_active' => 1]);
$apagado = $disenar(['field_key' => 'retirado', 'label' => 'Retirado', 'field_type' => 'text', 'sort_order' => 1, 'section_key' => 'general', 'is_active' => 0]);

$guardado = CustomFieldService::saveEntityValues($pdo, 'prospect', 5, [
    'sector' => 'Industrial',
    'canales' => ['Web', 'Feria'],
    'presupuesto_cerrado' => '1',
    'contrato' => '77',
]);
$assert(($guardado['ok'] ?? false) === true, 'Los valores del prospecto 5 se guardan con el servicio real: ' . (string) ($guardado['error'] ?? 'ok'));

/* =========================================================================
 * PASO 2 — La ficha: el renderizador real, con la agrupacion real.
 * ====================================================================== */

echo PHP_EOL . '--- La ficha rinde lo diseñado ---' . PHP_EOL;

$renderFicha = static function (string $entityType, int $entityId) use ($baseDir, $pdo): string {
    $custom_field_profile_groups = CustomFieldService::groupBySection(
        CustomFieldService::getDefinitions($pdo, $entityType, true),
        CustomFieldService::getSections($pdo, $entityType)
    );
    $custom_field_profile_values = CustomFieldService::getEntityValues($pdo, $entityType, $entityId);
    ob_start();
    include $baseDir . '/views/partials/custom_field_profile_values.php';

    return (string) ob_get_clean();
};

$ficha = $renderFicha('prospect', 5);

$assert(str_contains($ficha, 'Sector') && str_contains($ficha, 'Industrial'), 'El valor de un campo de texto se ve en la ficha.');
$assert(str_contains($ficha, 'Web, Feria'), 'Un `multiselect` se lee como lista, no como JSON crudo.');
$assert(str_contains($ficha, 'Sí'), 'Un `bool` guardado se lee como Sí.');
$assert(str_contains($ficha, 'router.php?view=media&amp;action=download&amp;id=77') && str_contains($ficha, 'Archivo #77'), 'Un campo `file` sale como enlace de descarga a su fila de `core_media`.');
$assert(str_contains($ficha, '---'), 'Un campo sin valor se dice con un guion, no se esconde: el hueco es el dato.');
$assert(!str_contains($ficha, 'Retirado'), 'Un campo DESACTIVADO en la zona desaparece de la ficha.');

/* La seccion y el orden salen de la agrupacion, no del marcado. */
$posGeneral = strpos($ficha, 'General');
$posComercial = strpos($ficha, 'Comercial');
$assert($posGeneral !== false && $posComercial !== false, 'Con dos secciones, las dos llevan encabezado.');
$assert($posGeneral !== false && $posComercial !== false && $posGeneral < $posComercial, '`general` va primero: es donde la migración dejó lo que ya existía.');
$assert(strpos($ficha, 'Canales') < strpos($ficha, 'Presupuesto cerrado'), 'Dentro de una sección manda `sort_order`.');

/* =========================================================================
 * PASO 3 — Se rediseña en la zona; la ficha lo acusa sin tocar su marcado.
 * ====================================================================== */

echo PHP_EOL . '--- Se rediseña, y la ficha cambia con ello ---' . PHP_EOL;

// La seccion se DECLARA: gana etiqueta y orden propios. Es lo que hace el POST
// `action=section_save` de la zona, por la misma via.
$declarada = CustomFieldService::upsertSection($pdo, [
    'entity_type' => 'prospect',
    'section_key' => 'comercial',
    'label' => 'Ficha comercial',
    'sort_order' => -5,
]);
$assert(($declarada['ok'] ?? false) === true, 'La sección se declara con etiqueta y orden: ' . (string) ($declarada['error'] ?? 'ok'));

$fichaTrasDeclarar = $renderFicha('prospect', 5);
$assert(str_contains($fichaTrasDeclarar, 'Ficha comercial'), 'La ficha usa la etiqueta declarada, no la derivada de la clave.');
$assert(
    strpos($fichaTrasDeclarar, 'Ficha comercial') < strpos($fichaTrasDeclarar, 'General'),
    'Y el orden declarado adelanta la sección: lo que se ordena en la zona es lo que se ve en la ficha.'
);

// Y el orden DENTRO de la seccion, por el mismo camino: con `id`, que es lo que
// lleva el formulario de EDICION de la zona en su `<input type="hidden">`.
$idPresupuesto = 0;
foreach (CustomFieldService::getDefinitions($pdo, 'prospect', false) as $fila) {
    if ((string) $fila['field_key'] === 'presupuesto_cerrado') {
        $idPresupuesto = (int) $fila['id'];
    }
}
$assert($idPresupuesto > 0, 'El campo a reordenar se localiza por su id.');
$reordenado = CustomFieldService::upsertDefinition($pdo, [
    'id' => $idPresupuesto,
    'entity_type' => 'prospect',
    'field_key' => 'presupuesto_cerrado',
    'label' => 'Presupuesto cerrado',
    'field_type' => 'bool',
    'section_key' => 'comercial',
    'sort_order' => 1,
    'is_active' => 1,
]);
$assert(($reordenado['ok'] ?? false) === true, 'Se reordena un campo desde la zona: ' . (string) ($reordenado['error'] ?? 'ok'));
$fichaReordenada = $renderFicha('prospect', 5);
$assert(
    strpos($fichaReordenada, 'Presupuesto cerrado') < strpos($fichaReordenada, 'Canales'),
    'La ficha respeta el orden nuevo. Si esto falla, la ficha está pintando con su propia lista.'
);

// Retirar la seccion declarada NO pierde ningun campo: vuelve a la etiqueta
// derivada. Es la promesa de la fase 1, comprobada donde se ve.
$assert((CustomFieldService::deleteSection($pdo, 'prospect', 'comercial')['ok'] ?? false) === true, 'La sección declarada se retira.');
$fichaSinSeccion = $renderFicha('prospect', 5);
$assert(!str_contains($fichaSinSeccion, 'Ficha comercial'), 'La etiqueta declarada desaparece con la fila.');
$assert(str_contains($fichaSinSeccion, 'Canales') && str_contains($fichaSinSeccion, 'Presupuesto cerrado'), 'Pero NINGÚN campo se pierde: la sección es metadato, no el registro de existencia.');

/* -------------------------------------------------------------------------
 * LA CLAVE REPETIDA. Lo encontro esta prueba, no la lectura: `upsertDefinition()`
 * no comprobaba la clave y dejaba estallar `uq_custom_field_entity_key`. La
 * accion recoge la excepcion con su `catch` general, asi que en pantalla se leia
 * "No se pudieron guardar los campos personalizados", que no dice ni cual es el
 * problema ni como salir.
 * ---------------------------------------------------------------------- */

$repetida = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'prospect',
    'field_key' => 'sector',
    'label' => 'Sector otra vez',
    'field_type' => 'text',
    'section_key' => 'comercial',
    'is_active' => 1,
]);
$assert(($repetida['ok'] ?? true) === false, 'Repetir una clave se rechaza.');
$assert(
    str_contains((string) ($repetida['error'] ?? ''), '`sector`'),
    'Y el rechazo DICE la clave y la salida, en vez de estrellarse contra el índice único.'
);
$assert(
    count(array_filter(
        CustomFieldService::getDefinitions($pdo, 'prospect', false),
        static fn (array $d): bool => (string) $d['field_key'] === 'sector'
    )) === 1,
    'Sigue habiendo UNA sola definición con esa clave.'
);

$renombradoAOcupada = CustomFieldService::upsertDefinition($pdo, [
    'id' => $idPresupuesto,
    'entity_type' => 'prospect',
    'field_key' => 'sector',
    'label' => 'Presupuesto cerrado',
    'field_type' => 'bool',
    'section_key' => 'comercial',
    'is_active' => 1,
]);
$assert(($renombradoAOcupada['ok'] ?? true) === false, 'Renombrar un campo HACIA una clave ocupada también se rechaza: es el mismo choque por otro camino.');

/* =========================================================================
 * PASO 4 — La zona: adhesion por contrato, comprobada con datos dentro.
 * ====================================================================== */

echo PHP_EOL . '--- La zona sólo gobierna lo declarado ---' . PHP_EOL;

// Una entidad CON definiciones y SIN declaracion: el caso que el descubrimiento
// dejaba entrar por accidente.
$pdo->exec("INSERT INTO custom_field_definitions (owner_module_slug, entity_type, field_key, label, field_type, section_key) VALUES ('crm_core', 'nota', 'color', 'Color', 'text', 'general')");

$gestor = new class {
    public function tienePermiso(string $moduleSlug, string $permissionKey, ?int $groupId = null): bool
    {
        return true;
    }

    public function obtenerSuperficiesCamposPersonalizados(?int $groupId = null): array
    {
        return [];
    }
};

$renderZona = static function (string $entityType) use ($baseDir, $pdo, $gestor): string {
    $_GET = ['view' => 'configuracion_campos', 'entity_type' => $entityType];
    $_POST = [];
    $gestor_modulos = $gestor;
    $current_group_id = 1;
    ob_start();
    try {
        include $baseDir . '/views/configuracion_campos.php';
    } catch (Throwable $e) {
        ob_end_clean();

        return '__ERROR__' . $e->getMessage();
    }

    return (string) ob_get_clean();
};

$zona = $renderZona('prospect');
$assert(!str_starts_with($zona, '__ERROR__'), 'La zona se rinde sin excepción.' . (str_starts_with($zona, '__ERROR__') ? ' -> ' . $zona : ''));
$assert(str_contains($zona, 'data-custom-field-surface="prospect"'), 'Prospectos aparece: está declarada en el registro.');
$assert(str_contains($zona, 'data-custom-field-surface="form"'), 'Formularios también, con su permiso y su almacén propios.');
$assert(!str_contains($zona, 'data-custom-field-surface="nota"'), 'Y `nota` NO aparece aunque tenga definiciones: tener datos no da derecho a entrar.');
$assert(str_contains($zona, 'nota (1)'), 'Pero se dice su cifra en vez de hacerla desaparecer en silencio.');

// La superficie que declara OTRO almacen no pinta la consola EAV.
$zonaForm = $renderZona('form');
$assert(!str_starts_with($zonaForm, '__ERROR__'), 'La superficie de Formularios se rinde sin excepción.');
$assert(!str_contains($zonaForm, 'name="field_key"'), 'Formularios NO pinta la consola EAV: su esquema es versionado.');
$assert(str_contains($zonaForm, 'Ir a Formularios'), 'Manda al sitio donde hoy se editan de verdad sus campos.');

/* =========================================================================
 * PASO 5 — Las dos fichas comparten renderizador, no dos copias.
 * ====================================================================== */

echo PHP_EOL . '--- Un solo renderizador para las dos fichas ---' . PHP_EOL;

foreach ([
    'views/partials/clientes/detalle.php' => '$client_custom_groups',
    'views/prospectos.php' => '$prospect_custom_groups',
] as $file => $groupsVar) {
    $source = (string) file_get_contents($baseDir . '/' . $file);
    $assert(
        str_contains($source, 'custom_field_profile_values.php')
            && str_contains($source, '$custom_field_profile_groups = ' . $groupsVar . ';')
            && str_contains($source, '$custom_field_profile_values = '),
        $file . ' delega en el renderizador compartido con las dos variables del contrato.'
    );
}

$partial = (string) file_get_contents($baseDir . '/views/partials/custom_field_profile_values.php');
$assert(!str_contains($partial, '<style'), 'El renderizador no trae hoja suelta: su piel sale de las clases que ya existen.');

echo PHP_EOL;
if ($failures > 0) {
    echo "custom_field_profile_render_journey_test: {$failures} fallo(s)." . PHP_EOL;
    exit(1);
}
echo 'custom_field_profile_render_journey_test: OK — lo diseñado en la zona es lo que la ficha pinta.' . PHP_EOL;
