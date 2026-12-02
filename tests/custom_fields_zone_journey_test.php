<?php

declare(strict_types=1);

/**
 * RECORRIDO DE LA ZONA DE CAMPOS.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTA PRUEBA RINDE LA VISTA Y NO BUSCA CADENAS EN EL FICHERO
 * ---------------------------------------------------------------------------
 * En esta serie ya han pasado pruebas por el motivo equivocado: comprobar que
 * un fichero CONTIENE un trozo de texto no demuestra que la pantalla funcione,
 * porque el texto puede estar dentro de una rama que nunca se ejecuta. Asi que
 * aqui se INCLUYE `views/configuracion_campos.php` de verdad, con un PDO real
 * de SQLite en memoria, y se mira el HTML que sale.
 *
 * `db.php` no abre ninguna conexion: tiene una guarda de reentrada -si
 * `$GLOBALS['pdo']` ya es un PDO y `nexgestion_db_bootstrapped` esta puesto,
 * hace `return` en la linea 17-. Esa es la unica puerta que se usa aqui. NO se
 * toca la base de datos real.
 *
 * Cubre las dos mitades del lote que se ven en pantalla:
 *
 *   TAREA 2  el listado deja de volcar lo que nadie pide, y lo que SI dependia
 *            de ese volcado -la precarga del modal- sigue entero.
 *   TAREA 3  la zona lista las superficies, cambia de una a otra, y pinta los
 *            campos fijos junto a los personalizados.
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

/* -------------------------------------------------------------------------
 * Esquema minimo: las dos tablas de campos y las dos tablas de entidad, que
 * son de donde salen los campos fijos.
 * ---------------------------------------------------------------------- */

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE custom_field_definitions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_module_slug TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    field_key TEXT NOT NULL,
    label TEXT NOT NULL,
    field_type TEXT NOT NULL,
    is_required INTEGER NOT NULL DEFAULT 0,
    options_json TEXT,
    settings_json TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_at TEXT,
    updated_at TEXT
)');
$pdo->exec('CREATE TABLE custom_field_values (
    field_id INTEGER NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    value_text TEXT,
    value_number REAL,
    value_date TEXT,
    value_datetime TEXT,
    value_json TEXT,
    created_at TEXT,
    updated_at TEXT,
    PRIMARY KEY (field_id, entity_type, entity_id)
)');
$pdo->exec('CREATE TABLE clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT,
    email TEXT,
    phone TEXT,
    dni TEXT,
    document_type TEXT,
    nationality TEXT,
    iban TEXT
)');
$pdo->exec('CREATE TABLE prospects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT,
    email TEXT,
    phone TEXT,
    status TEXT
)');

$insertDefinition = $pdo->prepare('INSERT INTO custom_field_definitions
    (owner_module_slug, entity_type, field_key, label, field_type, is_required, options_json, settings_json, is_active, sort_order, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');

// Vigente y activo: es el unico que el modal rinde y el unico que debe bajar al HTML.
$insertDefinition->execute(['crm_core', 'client', 'preferencia_contacto', 'Preferencia de contacto', 'select', '["Email","Telefono"]', '{}', 1, 10]);
$definitionActiveId = (int) $pdo->lastInsertId();
// Retirado: su valor sigue en la tabla, pero ya no se pinta en ningun formulario.
$insertDefinition->execute(['crm_core', 'client', 'campo_retirado', 'Campo retirado', 'text', null, '{}', 0, 20]);
$definitionInactiveId = (int) $pdo->lastInsertId();
// Identidad heredada: el dato sensible que CORE_CAPABILITIES.md promete no volcar.
$insertDefinition->execute(['energia', 'client', 'iban_cliente', 'IBAN habitual del cliente', 'text', null, '{}', 1, 30]);
$definitionIdentityId = (int) $pdo->lastInsertId();
// Una superficie de PROSPECTOS, para poder cambiar de una a otra.
$insertDefinition->execute(['crm_core', 'prospect', 'canal_origen', 'Canal de origen', 'text', null, '{}', 1, 10]);

$insertValue = $pdo->prepare('INSERT INTO custom_field_values (field_id, entity_type, entity_id, value_text, created_at, updated_at)
    VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
$insertValue->execute([$definitionActiveId, 'client', 5, 'Email']);
$insertValue->execute([$definitionInactiveId, 'client', 5, 'valor viejo']);
$insertValue->execute([$definitionIdentityId, 'client', 5, 'ES9121000418450200051332']);

/* =========================================================================
 * TAREA 2 -- el volcado del listado se acota, sin perder lo que se usaba.
 * ====================================================================== */

echo PHP_EOL . '--- TAREA 2: el volcado del listado ---' . PHP_EOL;

// Primero se CARACTERIZA lo que hacia antes. Si esta linea deja de ser cierta,
// es que `getValuesMapForEntityIds` cambio y esta prueba mide otra cosa.
$rawMap = CustomFieldService::getValuesMapForEntityIds($pdo, 'client', [5]);
$assert(count($rawMap[5] ?? []) === 3, 'De partida el mapa crudo trae los TRES valores, incluidos el retirado y el IBAN.');
$assert(isset($rawMap[5]['iban_cliente']), 'Y ese mapa crudo incluye el IBAN: es exactamente el volcado que habia que cerrar.');

// Ahora el acotado, con las MISMAS definiciones que usa la vista para pintar.
$renderedDefinitions = CustomFieldService::getDefinitions($pdo, 'client', true);
$restricted = CustomFieldService::restrictValuesMapToRenderedDefinitions($rawMap, $renderedDefinitions);

$assert(!isset($restricted[5]['iban_cliente']), 'El IBAN heredado YA NO baja al HTML de la fila.');
$assert(!isset($restricted[5]['campo_retirado']), 'El valor de una definicion desactivada tampoco baja: nadie lo pedia.');
$assert(($restricted[5]['preferencia_contacto'] ?? '') === 'Email', 'LO QUE SI SE USABA SIGUE: el valor que precarga el modal viaja intacto.');
$assert(count($restricted[5] ?? []) === 1, 'Baja exactamente un valor: el unico que el formulario rinde.');

// La precarga del modal lee por CLAVE DE CONTROL: todo control `custom_fields[k]`
// que el formulario pinta tiene que encontrar su clave en el mapa acotado, o la
// edicion se rompe. Esto es lo que comprueba que no se ha roto la funcion.
$renderedKeys = array_map(static fn (array $d): string => (string) $d['field_key'], $renderedDefinitions);
$renderedKeys = array_values(array_filter($renderedKeys, static fn (string $k): bool => CustomFieldService::identityKind(['field_key' => $k]) === ''));
$missing = [];
foreach (array_keys($restricted[5] ?? []) as $keptKey) {
    if (!in_array((string) $keptKey, $renderedKeys, true)) {
        $missing[] = (string) $keptKey;
    }
}
$assert($missing === [], 'Todo lo que baja tiene un control que lo lee; no queda dato huerfano en el marcado.');

// El JSON que se imprime en el atributo ya no contiene el numero de cuenta.
$rowJson = (string) json_encode($restricted[5] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$assert(!str_contains($rowJson, 'ES9121000418450200051332'), 'El IBAN no aparece en el JSON que se escribe en `data-custom-fields`.');
$assert(str_contains($rowJson, 'preferencia_contacto'), 'Y el JSON conserva lo que el modal necesita.');

/* =========================================================================
 * TAREA 3 -- la zona: superficies, cambio de superficie, fijos y personalizados.
 * ====================================================================== */

echo PHP_EOL . '--- TAREA 3: la zona ---' . PHP_EOL;

/* -------------------------------------------------------------------------
 * EL REGISTRO: UNA SUPERFICIE APARECE PORQUE ESTA DECLARADA.
 * ---------------------------------------------------------------------- */

$surfaces = CustomFieldSurfaceRegistry::surfaces($pdo);
$surfaceTypes = array_map(static fn (array $s): string => (string) $s['entity_type'], $surfaces);
$assert(
    $surfaceTypes === ['client', 'prospect', 'form'],
    'Por defecto el registro sirve TRES superficies -Clientes, Prospectos y Formularios- y ninguna mas. -> ' . implode(',', $surfaceTypes)
);

// Formularios NO tiene ni una sola definicion en `custom_field_definitions` y
// aun asi esta: declarada basta, tener datos no hace falta.
$formSurface = CustomFieldSurfaceRegistry::surface($pdo, 'form');
$assert(is_array($formSurface) && (int) $formSurface['definitions'] === 0, 'Una superficie declarada sin ninguna definicion aparece igual.');
$assert(($formSurface['storage'] ?? '') === CustomFieldSurfaceRegistry::STORAGE_FORM_SCHEMA, 'Y declara que su almacen NO es el de campos de entidad.');

// Cada entrada trae lo que el disenador necesita para poder trabajar.
$clientSurface = CustomFieldSurfaceRegistry::surface($pdo, 'client');
foreach (['entity_type', 'label', 'table', 'identity_column', 'permission_module', 'permission', 'storage', 'renders_at'] as $requiredKey) {
    $assert(isset($clientSurface[$requiredKey]) && $clientSurface[$requiredKey] !== '', "La entrada declara `{$requiredKey}`.");
}
$assert(($clientSurface['table'] ?? '') === 'clients' && ($clientSurface['identity_column'] ?? '') === 'id', 'Tabla y columna de identidad son explicitas, no implicitas en cada llamador.');
$assert(($clientSurface['permission_module'] ?? '') === 'crm_core' && ($clientSurface['permission'] ?? '') === 'configuracion_campos.gestionar', 'Clientes conserva EXACTAMENTE el permiso con el que se gateaba la zona: no cambia nada para quien ya entraba.');
$assert(($formSurface['permission'] ?? '') !== ($clientSurface['permission'] ?? ''), 'Y Formularios lleva el suyo: el permiso lo decide la superficie, no la zona.');
$assert(in_array('clientes', (array) ($clientSurface['renders_at'] ?? []), true), 'La entrada dice DONDE se rinden sus valores.');

// La entidad de modulo que el lote 1 listaba por descubrimiento: sigue teniendo
// su definicion, y ya NO entra en el registro por tenerla.
$insertDefinition->execute(['colaboradores', 'collaborator', 'especialidad', 'Especialidad', 'text', null, '{}', 1, 10]);
$assert(CustomFieldSurfaceRegistry::surface($pdo, 'collaborator') === null, 'Una entidad NO declarada no entra en el registro aunque tenga definiciones.');
$undeclared = CustomFieldSurfaceRegistry::undeclaredEntityTypes($pdo);
$assert(($undeclared['collaborator'] ?? 0) === 1, 'Pero el registro la CUENTA, para que la zona pueda decirlo en vez de hacer desaparecer datos en silencio.');

// Un `entity_type` que no existe no deja la pantalla en blanco.
$assert(CustomFieldSurfaceRegistry::resolveEntityType($pdo, 'no_existe') === 'client', 'Una superficie inventada por la URL cae a la primera declarada.');
$assert(CustomFieldSurfaceRegistry::resolveEntityType($pdo, 'prospect') === 'prospect', 'Y una superficie valida se respeta.');
$assert(CustomFieldSurfaceRegistry::resolveEntityType($pdo, 'collaborator') === 'client', 'Una entidad con definiciones pero sin declarar tampoco se puede abrir por URL.');

/* =========================================================================
 * LA SEGUNDA VIA DE ALTA: EL MANIFIESTO DEL MODULO.
 * ====================================================================== */

echo PHP_EOL . '--- La clave `custom_field_surfaces` del manifiesto ---' . PHP_EOL;

$moduleViewIds = ['colaboradores_perfil' => true, 'col_section_settings' => true];
$goodDeclaration = [[
    'entity_type' => 'collaborator',
    'label' => 'Colaboradores',
    'table' => 'col_colaboradores',
    'identity_column' => 'id',
    'permission' => 'col_section_settings.gestionar',
    'renders_at' => ['colaboradores_perfil'],
]];

$goodResult = CustomFieldSurfaceRegistry::normalizeManifestKey($goodDeclaration, 'colaboradores', $moduleViewIds);
$assert($goodResult['errors'] === [], 'Una declaracion correcta no produce ningun motivo de rechazo.');
$assert(count($goodResult['surfaces']) === 1, 'Y aporta su superficie.');
$assert(($goodResult['surfaces'][0]['permission_module'] ?? '') === 'colaboradores', 'El permiso de una superficie de modulo se comprueba contra SU modulo, no contra crm_core.');

// Las dos vias desembocan en el MISMO registro.
$withModule = CustomFieldSurfaceRegistry::surfaces($pdo, $goodResult['surfaces']);
$withModuleTypes = array_map(static fn (array $s): string => (string) $s['entity_type'], $withModule);
$assert(in_array('collaborator', $withModuleTypes, true), 'La superficie declarada por el modulo entra en el mismo registro que las del core.');
$assert(CustomFieldSurfaceRegistry::undeclaredEntityTypes($pdo, $goodResult['surfaces']) === [], 'Y deja de contarse como entidad huerfana: ya tiene quien la declare.');

/* -------------------------------------------------------------------------
 * DECLARARLA MAL SE NOTA. Esta es la mitad que el resto del manifiesto NO
 * hace: una vista sin `permissions` desaparece sin un solo registro de error.
 * ---------------------------------------------------------------------- */

$badCases = [
    'no es una lista' => ['raw' => ['entity_type' => 'x'], 'views' => $moduleViewIds],
    'lista vacia' => ['raw' => [], 'views' => $moduleViewIds],
    'entity_type invalido' => ['raw' => [['entity_type' => 'Colaborador-1', 'label' => 'X', 'table' => 't', 'permission' => 'col_section_settings.gestionar', 'renders_at' => ['colaboradores_perfil']]], 'views' => $moduleViewIds],
    'pisa una superficie del core' => ['raw' => [['entity_type' => 'client', 'label' => 'X', 'table' => 't', 'permission' => 'col_section_settings.gestionar', 'renders_at' => ['colaboradores_perfil']]], 'views' => $moduleViewIds],
    'sin label' => ['raw' => [['entity_type' => 'collaborator', 'table' => 't', 'permission' => 'col_section_settings.gestionar', 'renders_at' => ['colaboradores_perfil']]], 'views' => $moduleViewIds],
    'sin tabla' => ['raw' => [['entity_type' => 'collaborator', 'label' => 'X', 'permission' => 'col_section_settings.gestionar', 'renders_at' => ['colaboradores_perfil']]], 'views' => $moduleViewIds],
    'permiso con guion' => ['raw' => [['entity_type' => 'collaborator', 'label' => 'X', 'table' => 't', 'permission' => 'col-section.gestionar', 'renders_at' => ['colaboradores_perfil']]], 'views' => $moduleViewIds],
    'permiso de una vista no declarada' => ['raw' => [['entity_type' => 'collaborator', 'label' => 'X', 'table' => 't', 'permission' => 'inventada.gestionar', 'renders_at' => ['colaboradores_perfil']]], 'views' => $moduleViewIds],
    'renders_at ausente' => ['raw' => [['entity_type' => 'collaborator', 'label' => 'X', 'table' => 't', 'permission' => 'col_section_settings.gestionar']], 'views' => $moduleViewIds],
    'renders_at a una vista inventada' => ['raw' => [['entity_type' => 'collaborator', 'label' => 'X', 'table' => 't', 'permission' => 'col_section_settings.gestionar', 'renders_at' => ['no_existe']]], 'views' => $moduleViewIds],
];

foreach ($badCases as $caseName => $case) {
    $badResult = CustomFieldSurfaceRegistry::normalizeManifestKey($case['raw'], 'colaboradores', $case['views']);
    $assert($badResult['surfaces'] === [], "Se rechaza: {$caseName}.");
    $assert($badResult['errors'] !== [], "Y NO en silencio: {$caseName} sale con su motivo.");
}

// El motivo no es generico: dice que pasa y por que importa.
$permissionCase = CustomFieldSurfaceRegistry::normalizeManifestKey(
    $badCases['permiso de una vista no declarada']['raw'],
    'colaboradores',
    $moduleViewIds
);
$assert(
    str_contains(implode(' ', $permissionCase['errors']), 'denegada'),
    'El motivo explica la consecuencia real -esa clave no recibe fila y queda denegada-, no solo que es invalida.'
);

// El cargador de modulos llama a este mismo normalizador.
$gestorSource = (string) file_get_contents($baseDir . '/src/Modulos/GestorModulos.php');
$assert(str_contains($gestorSource, 'normalizarSuperficiesCamposPersonalizados'), 'El cargador de manifiestos lee la clave.');
$assert(str_contains($gestorSource, 'CustomFieldSurfaceRegistry::normalizeManifestKey'), 'Y aplica el MISMO criterio que la prueba y el validador, no uno propio.');
$assert(str_contains($gestorSource, "error_log(\n                '[modulos] '") || str_contains($gestorSource, 'La superficie NO aparecera en la zona de campos'), 'Cada rechazo se escribe en el log del servidor.');

$validatorSource = (string) file_get_contents($baseDir . '/scripts/validate_module_manifests.php');
$assert(str_contains($validatorSource, 'CustomFieldSurfaceRegistry::normalizeManifestKey'), 'Y el validador de manifiestos lo comprueba antes de que llegue a produccion.');

/* =========================================================================
 * EL PERMISO DE CADA SUPERFICIE SE RESPETA.
 * ====================================================================== */

echo PHP_EOL . '--- El permiso lo decide la superficie ---' . PHP_EOL;

$allowAll = static fn (string $m, string $p): bool => true;
$onlyCoreFields = static fn (string $m, string $p): bool => $m === 'crm_core' && $p === 'configuracion_campos.gestionar';

$assert(CustomFieldSurfaceRegistry::canManage($clientSurface, $onlyCoreFields), 'Quien tiene el permiso de campos del core gestiona Clientes.');
$assert(!CustomFieldSurfaceRegistry::canManage($formSurface, $onlyCoreFields), 'Y NO gestiona por eso Formularios, que declara otro permiso.');
$assert(!CustomFieldSurfaceRegistry::canManage($goodResult['surfaces'][0], $onlyCoreFields), 'Ni los campos de un modulo, que declara el suyo.');
$assert(CustomFieldSurfaceRegistry::canManage($goodResult['surfaces'][0], $allowAll), 'Con el permiso del modulo, si.');
$assert(!CustomFieldSurfaceRegistry::canManage(['permission_module' => '', 'permission' => ''], $onlyCoreFields), 'Una superficie sin permiso declarado falla cerrado.');

/* -------------------------------------------------------------------------
 * EL RENDER DE VERDAD.
 * ---------------------------------------------------------------------- */

$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;

require_once $baseDir . '/helpers.php';

/**
 * Doble del gestor: la vista solo le pide `tienePermiso()` y las superficies
 * declaradas por modulo. No se instancia `GestorModulos` a proposito -en
 * contexto web sincroniza el arbol de modulos-.
 */
$makeGestor = static function (callable $can, array $moduleSurfaces = []): object {
    return new class ($can, $moduleSurfaces) {
        /** @var callable */
        private $can;
        /** @var array<int,array<string,mixed>> */
        private array $moduleSurfaces;

        public function __construct(callable $can, array $moduleSurfaces)
        {
            $this->can = $can;
            $this->moduleSurfaces = $moduleSurfaces;
        }

        public function tienePermiso(string $moduleSlug, string $permissionKey, ?int $groupId = null): bool
        {
            return (bool) ($this->can)($moduleSlug, $permissionKey);
        }

        public function obtenerSuperficiesCamposPersonalizados(?int $groupId = null): array
        {
            return $this->moduleSurfaces;
        }
    };
};

$renderZone = static function (string $entityType, ?object $gestor = null) use ($baseDir, $pdo): string {
    $GLOBALS['pdo'] = $pdo;
    $GLOBALS['nexgestion_db_bootstrapped'] = true;
    $_GET = ['view' => 'configuracion_campos', 'entity_type' => $entityType];
    $_POST = [];
    // La vista lee `$gestor_modulos` y `$current_group_id` de su propio ambito,
    // que es como se los pasa el router.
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

$htmlClient = $renderZone('client');
$assert(!str_starts_with($htmlClient, '__ERROR__'), 'La zona se rinde sin excepcion para Clientes.' . (str_starts_with($htmlClient, '__ERROR__') ? ' -> ' . $htmlClient : ''));
$assert(trim($htmlClient) !== '', 'Y devuelve marcado, no una pantalla vacia.');

// Superficies navegables: las tres declaradas aparecen como accesos.
$assert(str_contains($htmlClient, 'data-custom-field-surface="client"'), 'Pinta el acceso a la superficie Clientes.');
$assert(str_contains($htmlClient, 'data-custom-field-surface="prospect"'), 'Pinta el acceso a la superficie Prospectos: se puede cambiar de una a otra.');
$assert(str_contains($htmlClient, 'data-custom-field-surface="form"'), 'Y el de Formularios, que es la tercera por defecto.');
$assert(!str_contains($htmlClient, 'data-custom-field-surface="collaborator"'), 'La entidad con definiciones y sin declarar NO aparece en la zona.');
$assert(str_contains($htmlClient, 'entity_type=prospect'), 'Y ese acceso lleva la superficie en la URL, asi que abre la zona ya filtrada.');

// Lo que se deja fuera se DICE, con su cifra.
$assert(str_contains($htmlClient, 'collaborator (1)'), 'La zona avisa de la entidad con campos que se queda fuera del registro, con su numero de definiciones.');

// Lo que el registro declara de la superficie elegida, a la vista.
$assert(str_contains($htmlClient, 'clients') && str_contains($htmlClient, 'configuracion_campos.gestionar'), 'Pinta la tabla y el permiso que declara el registro.');
$assert(str_contains($htmlClient, '>identidad<'), 'Y marca cual de las columnas fijas es la de identidad.');

// Los fijos, en gris y de solo lectura.
$assert(str_contains($htmlClient, 'Campos fijos'), 'Muestra el bloque de campos fijos.');
$assert(str_contains($htmlClient, '>phone<') && str_contains($htmlClient, '>email<'), 'Y pinta las columnas nativas reales de la tabla.');

// Los personalizados, editables.
$assert(str_contains($htmlClient, 'name="field_key"'), 'Los personalizados siguen siendo editables: el formulario conserva `field_key`.');
/*
 * LA CLAVE YA NO VIAJA EN UN `value=` DE LA LISTA, Y ESO ES EL CAMBIO.
 *
 * Hasta el disenador, cada definicion se pintaba como un formulario entero
 * desplegado, asi que su clave aparecia como `value="preferencia_contacto"` en
 * el `<input name="field_key">` de esa fila. Ahora la lista es una lista: la
 * fila declara su clave en `data-custom-field-key` y el unico `field_key`
 * editable de la pantalla es el del modal, que se rellena al abrirlo. Se
 * comprueba lo que el marcado dice de verdad -que la definicion vigente esta
 * listada y que su edicion lleva su clave-, no la forma que tenia antes.
 */
$assert(str_contains($htmlClient, 'data-custom-field-key="preferencia_contacto"'), 'Y lista la definicion vigente de Clientes.');
$assert(str_contains($htmlClient, '&quot;field_key&quot;:&quot;preferencia_contacto&quot;'), 'Y el boton de editar de esa fila lleva su clave al formulario del modal.');
$assert(str_contains($htmlClient, 'value="client"'), 'El `entity_type` que viaja en el POST es el de la superficie elegida.');

// El contrato de la ruta y del POST no se ha movido.
$assert(str_contains($htmlClient, 'router.php?view=configuracion_campos&amp;action=save'), 'La ruta de guardado no cambia.');
$assert(str_contains($htmlClient, 'name="options_json"') && str_contains($htmlClient, 'name="settings_json"'), 'Los nombres del POST siguen siendo los que lee la accion.');

// Todo campo escrito por la zona pasa por la primitiva.
$assert(str_contains($htmlClient, 'ui-field'), 'Los campos de la zona pasan por `ui_field_classes()`.');

// CAMBIO DE SUPERFICIE: la misma pantalla, otra entidad.
$htmlProspect = $renderZone('prospect');
$assert(!str_starts_with($htmlProspect, '__ERROR__'), 'La zona se rinde tambien para Prospectos.' . (str_starts_with($htmlProspect, '__ERROR__') ? ' -> ' . $htmlProspect : ''));
$assert(str_contains($htmlProspect, 'data-custom-field-key="canal_origen"'), 'Al cambiar de superficie aparecen los campos de Prospectos.');
$assert(!str_contains($htmlProspect, 'preferencia_contacto'), 'Y desaparecen los de Clientes: la seleccion es real, no decorativa.');
$assert(str_contains($htmlProspect, 'name="entity_type" value="prospect"'), 'El POST de Prospectos lleva su propio `entity_type`.');
$assert(str_contains($htmlProspect, '>status<'), 'Los campos fijos tambien cambian con la superficie.');
$assert(!str_contains($htmlProspect, '>dni<'), 'Y ya no se ven los fijos de la otra tabla.');

// FORMULARIOS: declarada, listada, y honesta sobre su almacen.
$htmlForm = $renderZone('form');
$assert(!str_starts_with($htmlForm, '__ERROR__'), 'La zona se rinde para Formularios.' . (str_starts_with($htmlForm, '__ERROR__') ? ' -> ' . $htmlForm : ''));
$assert(str_contains($htmlForm, 'Otro almac'), 'Formularios dice que sus campos viven en otro almacen.');
$assert(!str_contains($htmlForm, 'name="field_key"'), 'Y NO pinta la consola de campos de entidad, que ahi escribiria donde nadie lee.');

// UNA SUPERFICIE DE MODULO, declarada en su manifiesto y sin ninguna definicion.
$pdo->exec("DELETE FROM custom_field_definitions WHERE entity_type = 'collaborator'");
$gestorConModulo = $makeGestor($allowAll, $goodResult['surfaces']);
$htmlModule = $renderZone('collaborator', $gestorConModulo);
$assert(!str_starts_with($htmlModule, '__ERROR__'), 'La zona se rinde para una superficie declarada por un modulo.' . (str_starts_with($htmlModule, '__ERROR__') ? ' -> ' . $htmlModule : ''));
$assert(str_contains($htmlModule, 'data-custom-field-surface="collaborator"'), 'Una superficie declarada por manifiesto SIN ninguna definicion aparece igual.');
$assert(str_contains($htmlModule, 'name="entity_type" value="collaborator"'), 'Y es editable: el POST lleva su `entity_type`.');
$assert(str_contains($htmlModule, 'col_colaboradores'), 'La zona sabe contra que tabla escribe porque el manifiesto se lo dijo.');

// EL PERMISO, EN PANTALLA.
$htmlSinPermiso = $renderZone('client', $makeGestor(static fn (string $m, string $p): bool => false));
$assert(str_contains($htmlSinPermiso, 'lo lectura') || str_contains($htmlSinPermiso, 'Sólo lectura'), 'Sin el permiso de la superficie la zona queda en solo lectura.');
$assert(!str_contains($htmlSinPermiso, 'name="field_key"'), 'Y no se pinta ni un formulario de alta o edicion.');

$htmlConPermiso = $renderZone('client', $makeGestor($onlyCoreFields));
$assert(str_contains($htmlConPermiso, 'name="field_key"'), 'Con el permiso declarado por la superficie, se edita como siempre.');

$htmlModuloSinPermiso = $renderZone('collaborator', $makeGestor($onlyCoreFields, $goodResult['surfaces']));
$assert(!str_contains($htmlModuloSinPermiso, 'name="field_key"'), 'El permiso de campos del core NO abre los campos de un modulo.');

// La puerta del servidor: el router comprueba el permiso de la superficie.
$routerSource = (string) file_get_contents($baseDir . '/router.php');
$assert(str_contains($routerSource, 'CustomFieldSurfaceRegistry::canManage'), 'Y el POST del router aplica la misma regla, que es la puerta que protege el dato.');
$saveSource = (string) file_get_contents($baseDir . '/actions/configuracion_campos/save.php');
$assert(str_contains($saveSource, 'CustomFieldSurfaceRegistry::surface'), 'La accion de guardado rechaza un `entity_type` que no este en el registro.');

/* =========================================================================
 * EL ORDEN DE LA ZONA, QUE ES EL DEFECTO QUE ESTE LOTE VIENE A ARREGLAR.
 *
 * Hasta aqui la pantalla ponia el formulario de alta -siempre desplegado, con
 * tres areas de JSON crudo- DELANTE, y la lista de lo que ya existe detras y
 * en gris. Estas afirmaciones miden el orden del documento, no la intencion:
 * lo primero que aparece es la lista, y el alta vive detras de un boton y del
 * contrato de modal que el CRM ya tiene.
 * ====================================================================== */

echo PHP_EOL . '--- La lista primero, el alta detras de un boton ---' . PHP_EOL;

$zonaCliente = $renderZone('client');

$posicionFila = strpos($zonaCliente, 'data-custom-field-row=');
$posicionModal = strpos($zonaCliente, 'id="custom-field-designer-modal"');
$posicionAlta = strpos($zonaCliente, 'name="field_key"');
$assert($posicionFila !== false, 'La lista de campos existentes se pinta.');
$assert($posicionModal !== false, 'Y el alta vive en una superficie propia.');
$assert(
    $posicionFila < $posicionAlta,
    'LO QUE IMPORTA VA PRIMERO: la lista aparece antes que cualquier control de alta o edicion.'
);
$assert($posicionFila < $posicionModal, 'El modal se declara despues de la lista, no delante de ella.');

// UN solo formulario de campo en toda la pantalla. Antes habia uno de alta mas
// uno por definicion, que es la duplicacion que hacia larga la pantalla.
$assert(
    substr_count($zonaCliente, 'name="field_key"') === 1,
    'Hay UN formulario de campo, no uno de alta mas uno por definicion. -> ' . substr_count($zonaCliente, 'name="field_key"')
);

// El boton primario, en la cabecera de la lista.
$assert(str_contains($zonaCliente, 'data-custom-field-create="1"'), 'La creacion entra por un boton primario, no por un formulario desplegado.');

/*
 * EL MODAL ES EL QUE YA EXISTE. No se inventa uno: se declara con el mismo
 * contrato `data-core-pines-modal-root` que usan el selector de medios
 * (`views/partials/media_picker_modal.php`) y los dos dialogos de gastos, que
 * es lo que le da fondo, foco atrapado, cierre por Escape y -lo que importa
 * aqui- cierre automatico antes de un intercambio de HTMX.
 */
$assert(str_contains($zonaCliente, 'data-core-pines-modal-root="1"'), 'Reutiliza el contrato de modal del CRM.');
$assert(str_contains($zonaCliente, 'core-pines-modal--settings'), 'Con la variante de ajustes, como los demas formularios en modal.');
$assert(str_contains($zonaCliente, 'data-core-pines-modal-close="1"'), 'Y su cierre es el del contrato, no uno propio.');

/*
 * EL CONTRATO DEL POST NO SE MUEVE. Los controles nuevos COMPONEN el mismo
 * JSON que antes se tecleaba; los nombres que lee
 * `actions/configuracion_campos/save.php` siguen estando, y una sola vez.
 */
foreach (['id', 'owner_module_slug', 'entity_type', 'field_key', 'label', 'field_type', 'is_required', 'is_active', 'sort_order', 'options_json', 'settings_json', 'section_key', 'validation_json'] as $campoDelPost) {
    $assert(
        str_contains($zonaCliente, 'name="' . $campoDelPost . '"'),
        'El POST del disenador conserva `' . $campoDelPost . '`.'
    );
}

// El JSON crudo NO desaparece: baja a «Avanzado» como via de escape.
$assert(str_contains($zonaCliente, 'Avanzado'), 'El JSON crudo sigue disponible en el apartado avanzado.');
$assert(str_contains($zonaCliente, 'name="options_json"'), 'Y sigue siendo el campo del POST, no una copia decorativa.');

// Reordenar es una accion de la lista, con su propia ruta.
$assert(str_contains($zonaCliente, 'action=reorder'), 'El orden se cambia desde la lista, con su propia accion.');
$assert(str_contains($zonaCliente, 'name="direction"'), 'Que dice hacia donde se mueve.');

// La zona no trae hoja suelta: su piel sale de las primitivas que ya existen.
$assert(!str_contains($zonaCliente, '<style'), 'La zona no declara ninguna hoja de estilo suelta.');
$assert(str_contains($zonaCliente, 'ui-btn'), 'Sus botones pasan por `ui_button_classes()`.');

/*
 * EL VACIO INVITA. Antes era una linea gris al final de la pantalla que solo
 * constataba; ahora lleva el mismo boton que la cabecera.
 */
$zonaVacia = $renderZone('collaborator', $gestorConModulo);
$assert(
    str_contains($zonaVacia, 'Todavía no hay ningún campo'),
    'Una superficie sin campos invita a crear el primero.'
);
$assert(
    substr_count($zonaVacia, 'data-custom-field-create="1"') === 2,
    'Con el MISMO boton de la cabecera, tambien dentro del vacio. -> ' . substr_count($zonaVacia, 'data-custom-field-create="1"')
);
$assert(
    !str_contains($zonaVacia, 'No hay campos personalizados definidos para'),
    'Y la linea gris que solo constataba ya no es lo que se lee.'
);

echo PHP_EOL;
exit($failures === 0 ? 0 : 1);
