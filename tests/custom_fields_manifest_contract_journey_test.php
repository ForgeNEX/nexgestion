<?php

declare(strict_types=1);

/**
 * RECORRIDO DE LA FASE 4: UN MODULO DA DE ALTA SUS CAMPOS DESDE EL MANIFIESTO.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTA PRUEBA MONTA UN CRM Y NO COMPRUEBA CADENAS
 * ---------------------------------------------------------------------------
 * `modulos_zip_lifecycle_test.php` demuestra el defecto contrario: lee el
 * fuente como texto y pasaria aunque el camino no instalase nada. Aqui el
 * recorrido es entero y con las piezas reales:
 *
 *   manifest.json ESCRITO EN DISCO
 *     -> `GestorModulos` lo lee y lo normaliza
 *     -> `sincronizar()` lo aplica sobre la base
 *     -> `CustomFieldService::getSectionedDefinitions()` lo devuelve
 *
 * El esquema de campos lo construye `MigrationRunner` con los FICHEROS REALES
 * de `db/migrations/sqlite/`, no un `CREATE TABLE` escrito aqui: una prueba que
 * se fabrica su propio esquema mide lo que la prueba escribio.
 *
 * ---------------------------------------------------------------------------
 * EL ARBOL ESPEJO ES OBLIGATORIO
 * ---------------------------------------------------------------------------
 * `sincronizar()` escribe dispatchers publicos bajo su `rootPath` y purga los
 * que sobran. Apuntar el gestor a la raiz del repositorio BORRA modulos
 * versionados. Todo pasa en un directorio temporal propio.
 */

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "custom_fields_manifest_contract_journey_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$baseDir = dirname(__DIR__);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/src/CustomFields/CustomFieldService.php';
require_once $baseDir . '/src/CustomFields/CustomFieldSurfaceRegistry.php';
require_once $baseDir . '/src/Database/SchemaMetadataCache.php';
require_once $baseDir . '/src/Database/MigrationRunner.php';

if (!function_exists('app_env')) {
    function app_env(string $key, $default = null)
    {
        return $GLOBALS['__cf_manifest_env'][$key] ?? $default;
    }
}
$GLOBALS['__cf_manifest_env'] = ['MODULES_CUSTOM_PATH' => 'modules_custom'];

use App\CustomFields\CustomFieldService;
use App\CustomFields\CustomFieldSurfaceRegistry;
use App\Database\MigrationRunner;
use App\Modulos\GestorModulos;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$borrarArbol = static function (string $ruta) use (&$borrarArbol): void {
    if (is_link($ruta) || (!is_dir($ruta) && file_exists($ruta))) {
        @unlink($ruta);
        return;
    }
    if (!is_dir($ruta)) {
        return;
    }
    foreach (scandir($ruta) ?: [] as $entrada) {
        if ($entrada === '.' || $entrada === '..') {
            continue;
        }
        $borrarArbol($ruta . DIRECTORY_SEPARATOR . $entrada);
    }
    @rmdir($ruta);
};

$tmpRoot = sys_get_temp_dir() . '/nex_cf_manifest_' . bin2hex(random_bytes(6));
mkdir($tmpRoot, 0775, true);

/* -------------------------------------------------------------------------
 * Copias de las migraciones REALES de campos. Si la migracion cambia, esta
 * prueba cambia con ella.
 * ---------------------------------------------------------------------- */
$migrationsDir = $tmpRoot . '/migrations/sqlite';
mkdir($migrationsDir, 0775, true);
foreach ([
    '20260428_000027_add_custom_fields_platform.sql',
    '20260817_000204_add_custom_field_sections_and_validation.sql',
    // La columna que separa «lo apago la baja» de «lo apago una persona». Sin
    // ella la reinstalacion no puede saber que reactivar; con ella, el recorrido
    // de la seccion 6 se cierra entero.
    '20260910_000205_add_custom_field_uninstall_deactivation.sql',
] as $file) {
    $source = $baseDir . '/db/migrations/sqlite/' . $file;
    if (!is_file($source)) {
        echo '[FAIL] Falta la migración real ' . $file . PHP_EOL;
        exit(1);
    }
    copy($source, $migrationsDir . '/' . $file);
}

/** Arbol espejo aislado: nunca la raiz del repositorio. */
$nuevoEspejo = static function () use ($tmpRoot): string {
    $root = $tmpRoot . '/espejo_' . bin2hex(random_bytes(5));
    mkdir($root . '/modules', 0775, true);
    mkdir($root . '/modules_custom', 0775, true);
    return $root;
};

/** Base minima del CRM + el almacen de campos, por migracion real. */
$nuevaPdo = static function () use ($migrationsDir): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, description TEXT)');
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER)');
    $pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
    $pdo->exec('CREATE TABLE modules (slug TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT, version TEXT NOT NULL DEFAULT \'1.0.0\', is_core INTEGER NOT NULL DEFAULT 0, installed INTEGER NOT NULL DEFAULT 1, enabled INTEGER NOT NULL DEFAULT 0, metadata TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE module_group_access (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, can_access INTEGER NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, group_id))');
    $pdo->exec('CREATE TABLE module_group_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, permission_key TEXT NOT NULL, is_allowed INTEGER NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, group_id, permission_key))');
    $pdo->exec('CREATE TABLE public_route_aliases (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, endpoint_id TEXT NOT NULL, title TEXT NOT NULL, target_file TEXT NOT NULL, methods TEXT NOT NULL DEFAULT \'GET\', alias_path TEXT NOT NULL UNIQUE, is_enabled INTEGER NOT NULL DEFAULT 1, is_iframe_enabled INTEGER NOT NULL DEFAULT 1, iframe_height INTEGER NOT NULL DEFAULT 820, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, endpoint_id))');
    $pdo->exec("INSERT INTO groups (name) VALUES ('Administrador'), ('Consulta')");
    MigrationRunner::applyPending($pdo, 'sqlite', dirname($migrationsDir));
    return $pdo;
};

/**
 * El modulo de la prueba: declara SU superficie, SUS secciones y SUS campos.
 * Es la forma que la documentacion promete a un desarrollador externo.
 *
 * @param array<string,mixed> $override
 * @return array<string,mixed>
 */
$manifiesto = static function (array $override = []): array {
    return array_merge([
        'slug' => 'demo_nomina',
        'name' => 'Demo Nómina',
        'description' => 'Módulo de prueba de la fase 4',
        'version' => '1.0.0',
        'enabled_by_default' => false,
        'views' => [[
            'id' => 'nomina_panel',
            'title' => 'Panel de nómina',
            'file' => 'panel.php',
            'menu' => true,
            'permissions' => ['ver', 'gestionar'],
        ]],
        'actions' => [[
            'id' => 'guardar',
            'view' => 'nomina_panel',
            'file' => 'guardar.php',
            'permission' => 'nomina_panel.gestionar',
            'methods' => ['POST'],
        ]],
        'custom_field_surfaces' => [[
            'entity_type' => 'nomina_empleado',
            'label' => 'Empleados de nómina',
            'table' => 'demo_nomina_empleados',
            'identity_column' => 'id',
            'permission' => 'nomina_panel.gestionar',
            'renders_at' => ['nomina_panel'],
        ]],
        'custom_field_sections' => [
            [
                'entity_type' => 'nomina_empleado',
                'section_key' => 'contrato',
                'label' => 'Datos de contrato',
                'order' => 10,
            ],
            [
                'entity_type' => 'client',
                'section_key' => 'facturacion_nomina',
                'label' => 'Facturación de nómina',
                'order' => 30,
            ],
        ],
        'custom_fields' => [
            [
                'entity_type' => 'nomina_empleado',
                'field_key' => 'convenio',
                'label' => 'Convenio aplicable',
                'field_type' => 'select',
                'options' => ['General', 'Metal', 'Hostelería'],
                'required' => true,
                'section_key' => 'contrato',
                'order' => 10,
            ],
            [
                'entity_type' => 'nomina_empleado',
                'field_key' => 'antiguedad_meses',
                'label' => 'Antigüedad (meses)',
                'field_type' => 'integer',
                'validation' => ['min' => 0, 'max' => 600],
                'section_key' => 'contrato',
                'order' => 20,
            ],
            [
                'entity_type' => 'client',
                'field_key' => 'centro_coste_nomina',
                'label' => 'Centro de coste de nómina',
                'field_type' => 'text',
                'validation' => ['max_length' => 40],
                'settings' => ['placeholder' => 'CC-0001'],
                'section_key' => 'facturacion_nomina',
                'order' => 40,
            ],
        ],
    ], $override);
};

/**
 * @param array<string,mixed> $manifest
 */
$escribirModulo = static function (string $root, array $manifest): string {
    $slug = (string) $manifest['slug'];
    $carpeta = $root . '/modules/' . $slug;
    mkdir($carpeta . '/views', 0775, true);
    mkdir($carpeta . '/actions', 0775, true);
    mkdir($carpeta . '/db', 0775, true);
    // `instalarModulo()` exige el script de instalacion del driver -y en modo
    // estricto: sin el no marca el modulo como instalado-. Es la tabla de la
    // superficie que el manifiesto declara, asi que tambien es lo que un modulo
    // real trae.
    file_put_contents(
        $carpeta . '/db/install.sqlite.sql',
        "CREATE TABLE IF NOT EXISTS demo_nomina_empleados (id INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL);\n"
    );
    file_put_contents($carpeta . '/db/uninstall.sqlite.sql', "DROP TABLE IF EXISTS demo_nomina_empleados;\n");
    $manifest['install_sql_sqlite'] = 'db/install.sqlite.sql';
    $manifest['uninstall_sql_sqlite'] = 'db/uninstall.sqlite.sql';
    file_put_contents(
        $carpeta . '/manifest.json',
        (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );
    file_put_contents($carpeta . '/views/panel.php', "<?php // vista de prueba\n");
    file_put_contents($carpeta . '/actions/guardar.php', "<?php // accion de prueba\n");
    return $carpeta;
};

/* =========================================================================
 * 1. EL RECORRIDO FELIZ: manifiesto en disco -> definiciones consultables.
 * ====================================================================== */

echo '--- Un módulo instalado da de alta sus campos al sincronizar ---' . PHP_EOL;

$root = $nuevoEspejo();
$escribirModulo($root, $manifiesto());
$pdo = $nuevaPdo();
$gestor = new GestorModulos($pdo, $root);

// Antes de instalarlo NO debe sembrar nada: un módulo presente en disco pero
// sin instalar no toca la base.
$gestor->sincronizar();
$assert(
    CustomFieldService::getDefinitions($pdo, 'nomina_empleado', false) === [],
    'Un módulo presente en disco pero SIN instalar no da de alta ninguna definición.'
);

$instalacion = $gestor->instalarModulo('demo_nomina', true, 1);
$assert(($instalacion['ok'] ?? false) === true, 'El módulo se instala: ' . (string) ($instalacion['error'] ?? ''));

$empleado = CustomFieldService::getDefinitions($pdo, 'nomina_empleado', false);
$assert(count($empleado) === 2, 'Su superficie propia recibe las dos definiciones declaradas (recibió ' . count($empleado) . ').');

$convenio = null;
foreach ($empleado as $definition) {
    if (($definition['field_key'] ?? '') === 'convenio') {
        $convenio = $definition;
    }
}
$assert(is_array($convenio), 'La definición `convenio` es consultable por el servicio, no solo una fila.');
$assert(($convenio['label'] ?? '') === 'Convenio aplicable', 'Con la etiqueta que declara el manifiesto.');
$assert(($convenio['field_type'] ?? '') === 'select', 'Y con su tipo, sin degradarse a `text`.');
$assert(($convenio['options'] ?? []) === ['General', 'Metal', 'Hostelería'], '`options` llega como lista, no como cadena con JSON dentro.');
$assert(($convenio['is_required'] ?? false) === true, '`required: true` se traduce a la obligatoriedad del almacén.');
$assert(($convenio['section_key'] ?? '') === 'contrato', 'La definición cae en la sección que nombra, no en `general`.');
$assert(($convenio['owner_module_slug'] ?? '') === 'demo_nomina', 'Y su propietario es el módulo, que es por donde limpia la desinstalación.');

$antiguedad = null;
foreach ($empleado as $definition) {
    if (($definition['field_key'] ?? '') === 'antiguedad_meses') {
        $antiguedad = $definition;
    }
}
// La comparacion es NUMERICA y no estricta a proposito, y la primera version de
// esta prueba se equivoco: `normalizeValidationForStorage()` normaliza las cotas
// a `float` en memoria, pero lo que se guarda es su `json_encode` -«600», sin
// parte decimal- y lo que `getDefinitions()` devuelve es el `json_decode` de
// eso, o sea `int`. El almacen manda; la expectativa se ajusta a el. Da igual
// para los dos consumidores: `validateNormalizedValue()` compara con `<`/`>` y
// `validationHtmlAttributes()` hace `(float)` antes de emitir.
$reglas = $antiguedad['validation'] ?? [];
$assert(
    count($reglas) === 2 && (float) ($reglas['min'] ?? -1) === 0.0 && (float) ($reglas['max'] ?? -1) === 600.0,
    'La validación declarativa viaja entera al almacén: ' . json_encode($reglas)
);

$cliente = CustomFieldService::getDefinitions($pdo, 'client', false);
$assert(count($cliente) === 1, 'Y la superficie EAV del core también, que es el caso de `energia` (recibió ' . count($cliente) . ').');
$assert(($cliente[0]['settings']['placeholder'] ?? '') === 'CC-0001', '`settings` llega como objeto.');

// La seccion declarada tiene fila y etiqueta propia; la no declarada no existe.
$secciones = CustomFieldService::getSections($pdo, 'nomina_empleado');
$assert(isset($secciones['contrato']), 'La sección declarada recibe su fila de metadato.');
$assert(($secciones['contrato']['label'] ?? '') === 'Datos de contrato', 'Con la etiqueta del manifiesto, no la derivada de la clave.');
$assert(
    (CustomFieldService::getSections($pdo, 'client')['facturacion_nomina']['label'] ?? '') === 'Facturación de nómina',
    'También la sección declarada sobre una superficie del core.'
);

// Y el valor se guarda de verdad: una definición que no admite valor sería
// exactamente el defecto silencioso que esta serie persigue.
$guardado = CustomFieldService::saveEntityValues($pdo, 'nomina_empleado', 3, [
    'convenio' => 'Metal',
    'antiguedad_meses' => '18',
]);
$assert(($guardado['ok'] ?? false) === true, 'Un valor se guarda contra la definición declarada: ' . implode(' ', (array) ($guardado['errors'] ?? [])));
$assert(
    (CustomFieldService::getEntityValues($pdo, 'nomina_empleado', 3)['convenio'] ?? '') === 'Metal',
    'Y se lee de vuelta. El campo declarado por manifiesto NO es decorativo.'
);

/* =========================================================================
 * 2. IDEMPOTENCIA: sincronizar otra vez ni duplica ni pisa.
 * ====================================================================== */

echo PHP_EOL . '--- La segunda sincronización no duplica ni pisa lo personalizado ---' . PHP_EOL;

// El administrador personaliza dos cosas encima de un campo del módulo.
$pdo->prepare('UPDATE custom_field_definitions SET label = :label, is_active = 0 WHERE field_key = :key')
    ->execute([':label' => 'Convenio (renombrado a mano)', ':key' => 'convenio']);

$gestor->sincronizar(true);
$gestor->sincronizar(true);

$empleadoOtraVez = CustomFieldService::getDefinitions($pdo, 'nomina_empleado', false);
$assert(count($empleadoOtraVez) === 2, 'Tres sincronizaciones dejan DOS definiciones, no seis (hay ' . count($empleadoOtraVez) . ').');

$convenioOtraVez = null;
foreach ($empleadoOtraVez as $definition) {
    if (($definition['field_key'] ?? '') === 'convenio') {
        $convenioOtraVez = $definition;
    }
}
$assert(
    ($convenioOtraVez['label'] ?? '') === 'Convenio (renombrado a mano)',
    'La etiqueta que cambió el administrador SOBREVIVE: el módulo crea, no actualiza.'
);
$assert(
    ($convenioOtraVez['is_active'] ?? true) === false,
    'Y el campo que el administrador APAGÓ no se vuelve a encender solo.'
);

$pdo->prepare('UPDATE custom_field_sections SET label = :label WHERE section_key = :key')
    ->execute([':label' => 'Contrato (a mano)', ':key' => 'contrato']);
$gestor->sincronizar(true);
$assert(
    (CustomFieldService::getSections($pdo, 'nomina_empleado')['contrato']['label'] ?? '') === 'Contrato (a mano)',
    'La etiqueta de sección que cambió el administrador también sobrevive.'
);

/* =========================================================================
 * 3. LA SUPERFICIE QUE NO LE CORRESPONDE.
 * ====================================================================== */

echo PHP_EOL . '--- Un módulo no puede sembrar en una superficie ajena ---' . PHP_EOL;

$permitidas = CustomFieldSurfaceRegistry::manifestEntityTypeWhitelist([
    ['entity_type' => 'nomina_empleado'],
]);
$assert(in_array('client', $permitidas, true), 'La lista permitida incluye `client`: el caso real de `energia`.');
$assert(in_array('prospect', $permitidas, true), 'Y `prospect`.');
$assert(!in_array('form', $permitidas, true), '`form` NO: su esquema vive en `mod_form_versions`, no en el almacén EAV.');

foreach ([
    'form' => 'una superficie del core con OTRO almacén',
    'col_colaborador' => 'la superficie de otro módulo',
    'inventada' => 'un entity_type que nadie declaró',
] as $entityType => $titulo) {
    $rechazo = CustomFieldService::normalizeManifestDefinitions(
        [[
            'entity_type' => $entityType,
            'field_key' => 'colado',
            'label' => 'Campo colado',
            'field_type' => 'text',
        ]],
        'demo_nomina',
        $permitidas
    );
    $assert($rechazo['definitions'] === [], "Se rechaza {$titulo} (`{$entityType}`).");
    $assert(
        str_contains(implode(' ', $rechazo['errors']), 'no es una superficie que este modulo pueda gobernar'),
        "Y el rechazo de `{$entityType}` dice por qué, en vez de callarse."
    );
}

// El recorrido completo del rechazo: un manifiesto asi, en disco, no siembra.
$rootAjeno = $nuevoEspejo();
$escribirModulo($rootAjeno, $manifiesto([
    'slug' => 'demo_intruso',
    'name' => 'Demo Intruso',
    'custom_field_surfaces' => [],
    'custom_field_sections' => [],
    'custom_fields' => [[
        'entity_type' => 'nomina_empleado',
        'field_key' => 'colado',
        'label' => 'Campo colado',
        'field_type' => 'text',
    ]],
]));
$pdoAjeno = $nuevaPdo();
$gestorAjeno = new GestorModulos($pdoAjeno, $rootAjeno);
$instalacionAjena = $gestorAjeno->instalarModulo('demo_intruso', true, 1);
$assert(($instalacionAjena['ok'] ?? false) === true, 'El módulo intruso SÍ se instala: un campo mal declarado no tumba el paquete entero.');
$assert(
    CustomFieldService::getDefinitions($pdoAjeno, 'nomina_empleado', false) === [],
    'Pero NO siembra nada en la superficie de otro módulo.'
);

/* =========================================================================
 * 4. TODO O NADA, Y LA TRAMPA DE IDENTIDAD.
 * ====================================================================== */

echo PHP_EOL . '--- Un manifiesto mal formado no se aplica a medias ---' . PHP_EOL;

$mezcla = CustomFieldService::normalizeManifestDefinitions(
    [
        ['entity_type' => 'client', 'field_key' => 'bueno', 'label' => 'Campo bueno', 'field_type' => 'text'],
        ['entity_type' => 'client', 'field_key' => 'malo', 'label' => 'Campo malo', 'field_type' => 'checkbox'],
    ],
    'demo_nomina',
    $permitidas
);
$assert($mezcla['definitions'] === [], 'Con UNA entrada inválida no se aplica NINGUNA: media declaración no se instala.');
$assert(
    str_contains(implode(' ', $mezcla['errors']), '`field_type` `checkbox` no existe'),
    'Y el tipo desconocido se NOMBRA en vez de degradarse a `text` en silencio.'
);

$sinOpciones = CustomFieldService::normalizeManifestDefinitions(
    [['entity_type' => 'client', 'field_key' => 'x', 'label' => 'X', 'field_type' => 'select']],
    'demo_nomina',
    $permitidas
);
$assert(
    str_contains(implode(' ', $sinOpciones['errors']), 'sin `options`'),
    'Un `select` sin opciones se rechaza: se pintaría vacío y nadie lo diría.'
);

$reglaImposible = CustomFieldService::normalizeManifestDefinitions(
    [['entity_type' => 'client', 'field_key' => 'x', 'label' => 'X', 'field_type' => 'date', 'validation' => ['max_length' => 4]]],
    'demo_nomina',
    $permitidas
);
$assert(
    str_contains(implode(' ', $reglaImposible['errors']), 'no admite reglas de validación'),
    'Una regla que el tipo no admite se rechaza con el MISMO criterio que la consola.'
);

$duplicada = CustomFieldService::normalizeManifestDefinitions(
    [
        ['entity_type' => 'client', 'field_key' => 'repetida', 'label' => 'A', 'field_type' => 'text'],
        ['entity_type' => 'client', 'field_key' => 'repetida', 'label' => 'B', 'field_type' => 'text'],
    ],
    'demo_nomina',
    $permitidas
);
$assert(
    str_contains(implode(' ', $duplicada['errors']), 'clave unica'),
    'Dos entradas con la misma clave se rechazan: el índice único sólo admite una.'
);

// La identidad la decide `upsertDefinition()` contra la fila almacenada, asi
// que el normalizador la deja pasar y el alta la rechaza. Es el caso VIVO de
// `energia`, que hoy siembra estas tres con INSERT crudo.
foreach (['iban_cliente', 'nacionalidad', 'tipo_documento_identidad'] as $identityKey) {
    $normalizada = CustomFieldService::normalizeManifestDefinitions(
        [['entity_type' => 'client', 'field_key' => $identityKey, 'label' => $identityKey, 'field_type' => 'text']],
        'demo_nomina',
        $permitidas
    );
    $assert(count($normalizada['definitions']) === 1, "`{$identityKey}` pasa el normalizador puro (la identidad necesita la base).");
    $alta = CustomFieldService::upsertDefinition($pdo, $normalizada['definitions'][0]);
    $assert(($alta['ok'] ?? true) === false, "Pero `{$identityKey}` NO se da de alta: la gestiona el perfil de identidad del core.");
}

/* =========================================================================
 * 5. EL CHOQUE DE PROPIETARIO.
 * ====================================================================== */

echo PHP_EOL . '--- Una clave que ya es de otro no se adopta ni se calla ---' . PHP_EOL;

CustomFieldService::upsertDefinition($pdo, [
    'owner_module_slug' => 'crm_core',
    'entity_type' => 'client',
    'field_key' => 'clave_disputada',
    'label' => 'Campo del core',
    'field_type' => 'text',
]);

$plan = CustomFieldService::planManifestDefinitions($pdo, [[
    'owner_module_slug' => 'demo_nomina',
    'entity_type' => 'client',
    'field_key' => 'clave_disputada',
    'label' => 'Campo del módulo',
    'field_type' => 'text',
    'is_required' => 0,
    'is_active' => 1,
    'sort_order' => 100,
    'options_json' => '',
    'settings_json' => '',
    'validation_json' => '',
    'section_key' => 'general',
]]);
$assert($plan['missing'] === [], 'Una clave que ya existe con otro dueño NO se da de alta.');
$assert(count($plan['conflicts']) === 1, 'Y se reporta como choque, no como silencio.');
$assert(
    str_contains($plan['conflicts'][0], 'pertenece a `crm_core`'),
    'El choque nombra al dueño real: ' . ($plan['conflicts'][0] ?? '')
);
$assert(
    (CustomFieldService::getDefinitions($pdo, 'client', false) !== []),
    'Y la definición del core sigue intacta.'
);

/* =========================================================================
 * 6. LA BAJA HONRA LO QUE EL USUARIO PIDIO.
 *
 * -------------------------------------------------------------------------
 * ESTA SECCION CAMBIO DE SIGNO, Y ESE ES EL PUNTO
 * -------------------------------------------------------------------------
 * Hasta este lote caracterizaba el defecto: `desinstalarModulo()` llamaba a
 * `deleteDefinitionsOwnedByModule()` FUERA del `if ($purgeData)`, asi que la
 * baja borraba definiciones Y valores incluso con `purgeData: false`. La
 * cabecera de entonces decia «NO se cambia aqui: se PINTA». Se ha tocado, y
 * estas afirmaciones son ahora las contrarias: fijan la semantica nueva.
 *
 *   purgar     -> se borra todo, incluidas las secciones que se quedan sin
 *                 ningun campo.
 *   conservar  -> las definiciones se DESACTIVAN, los valores NO se tocan, y
 *                 REINSTALAR las vuelve a encender con el valor del usuario
 *                 dentro. Ese viaje completo es lo unico que demuestra que
 *                 «conservar» conserva de verdad.
 *
 * Y la linea que NO se cruza: un campo que una PERSONA apago a mano no se
 * reenciende al reinstalar. La regla de la fase 4 -«el modulo crea, nunca
 * actualiza», y no toca `is_active`- sigue intacta; lo que la baja mueve es la
 * marca `deactivated_by_uninstall`, no la regla.
 * ====================================================================== */

echo PHP_EOL . '--- La baja que CONSERVA datos desactiva, no borra ---' . PHP_EOL;

$rootBaja = $nuevoEspejo();
$escribirModulo($rootBaja, $manifiesto(['slug' => 'demo_baja', 'name' => 'Demo Baja']));
$pdoBaja = $nuevaPdo();
$gestorBaja = new GestorModulos($pdoBaja, $rootBaja);
$gestorBaja->instalarModulo('demo_baja', true, 1);
CustomFieldService::saveEntityValues($pdoBaja, 'nomina_empleado', 9, ['convenio' => 'General']);
$assert(
    (CustomFieldService::getEntityValues($pdoBaja, 'nomina_empleado', 9)['convenio'] ?? '') === 'General',
    'Hay un valor de usuario dentro del campo que sembró el módulo.',
);

$idsAntes = array_column(CustomFieldService::getDefinitions($pdoBaja, 'nomina_empleado', false), 'id', 'field_key');
$assert($idsAntes !== [], 'Y las definiciones del módulo están dadas de alta antes de la baja.');

/*
 * El manifiesto siembra en DOS superficies: `nomina_empleado` y `client`. Los
 * recuentos que devuelve la baja son POR MODULO, no por superficie, así que se
 * cuenta lo que el módulo posee de verdad y no lo que se ve en una sola ficha.
 */
$contarDelModulo = static function (PDO $pdo, string $slug): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM custom_field_definitions WHERE owner_module_slug = :slug');
    $stmt->execute([':slug' => $slug]);
    return (int) $stmt->fetchColumn();
};
$totalDelModulo = $contarDelModulo($pdoBaja, 'demo_baja');
$assert(
    $totalDelModulo === count($idsAntes) + 1,
    'El módulo posee ' . $totalDelModulo . ' definiciones: las ' . count($idsAntes) . ' de `nomina_empleado` y una de `client`.'
);

// `purgeData: false` es el usuario diciendo «conserva mis datos».
$baja = $gestorBaja->desinstalarModulo('demo_baja', false);
$assert(($baja['ok'] ?? false) === true, 'El módulo se desinstala conservando datos: ' . (string) ($baja['error'] ?? ''));

$trasBaja = CustomFieldService::getDefinitions($pdoBaja, 'nomina_empleado', false);
$assert(
    count($trasBaja) === count($idsAntes),
    'La baja que conserva datos NO borra ninguna definición: siguen las ' . count($idsAntes) . ' (hay ' . count($trasBaja) . ').'
);
$assert(
    CustomFieldService::getDefinitions($pdoBaja, 'nomina_empleado', true) === [],
    'Pero ninguna queda ACTIVA: la ficha deja de pintarlas, que es lo que significa dar de baja el módulo.'
);
$assert(
    array_column($trasBaja, 'id', 'field_key') === $idsAntes,
    'Y conservan su `id`, que es de donde cuelga `custom_field_values.field_id`: por eso los valores sobreviven.'
);
$assert(
    (CustomFieldService::getEntityValues($pdoBaja, 'nomina_empleado', 9)['convenio'] ?? '') === 'General',
    'EL VALOR DEL USUARIO SIGUE AHÍ. Antes la baja se lo llevaba por delante.',
);
$assert(
    (string) ($baja['custom_fields_cleaned']['demo_baja']['mode'] ?? '') === 'deactivated',
    'El recuento distingue el modo: `deactivated`, no `purged`.'
);
$assert(
    (int) ($baja['custom_fields_cleaned']['demo_baja']['definitions_deactivated'] ?? 0) === $totalDelModulo,
    'Y cuenta las ' . $totalDelModulo . ' definiciones desactivadas, no unas borradas que ya no hay.'
);
$assert(
    (int) ($baja['custom_fields_cleaned']['demo_baja']['values_deleted'] ?? -1) === 0,
    'Con cero valores borrados, dicho explícitamente.'
);

// Desactivadas, no dormidas a medias: la sincronización de un módulo que ya no
// está instalado no las vuelve a encender por su cuenta.
$gestorBaja->sincronizar(true);
$assert(
    CustomFieldService::getDefinitions($pdoBaja, 'nomina_empleado', true) === [],
    'Sincronizar con el módulo dado de baja NO reenciende nada: la reconciliación sólo mira módulos instalados.'
);

echo PHP_EOL . '--- Y REINSTALAR devuelve el campo con el valor dentro ---' . PHP_EOL;

$reinstala = $gestorBaja->instalarModulo('demo_baja', true, 1);
$assert(($reinstala['ok'] ?? false) === true, 'El módulo se reinstala: ' . (string) ($reinstala['error'] ?? ''));

$trasAlta = CustomFieldService::getDefinitions($pdoBaja, 'nomina_empleado', true);
$assert(
    count($trasAlta) === count($idsAntes),
    'Al reinstalar vuelven a estar ACTIVAS las ' . count($idsAntes) . ' definiciones (hay ' . count($trasAlta) . ').'
);
$assert(
    array_column($trasAlta, 'id', 'field_key') === $idsAntes,
    'Y son LAS MISMAS filas, no unas nuevas: mismo `id`.'
);
$assert(
    (CustomFieldService::getEntityValues($pdoBaja, 'nomina_empleado', 9)['convenio'] ?? '') === 'General',
    'EL RECORRIDO COMPLETO: baja conservando -> reinstalar -> el valor del usuario sigue ahí.',
);

echo PHP_EOL . '--- Lo que apagó una persona no lo reenciende una reinstalación ---' . PHP_EOL;

/*
 * El choque real entre dos reglas legitimas, resuelto con una marca y no
 * relajando ninguna. Se apaga `antiguedad_meses` A MANO, con el módulo
 * instalado, y despues se hace el viaje entero. `convenio` -que apagara la
 * baja- vuelve; `antiguedad_meses` no.
 */
$aMano = CustomFieldService::upsertDefinition($pdoBaja, [
    'id' => (int) $idsAntes['antiguedad_meses'],
    'owner_module_slug' => 'demo_baja',
    'entity_type' => 'nomina_empleado',
    'field_key' => 'antiguedad_meses',
    'label' => 'Antigüedad (meses)',
    'field_type' => 'integer',
    'is_active' => 0,
    'section_key' => 'contrato',
]);
$assert(($aMano['ok'] ?? false) === true, 'El administrador apaga un campo a mano: ' . (string) ($aMano['error'] ?? ''));
$assert(
    !in_array('antiguedad_meses', array_column(CustomFieldService::getDefinitions($pdoBaja, 'nomina_empleado', true), 'field_key'), true),
    'Y queda apagado.'
);

$bajaDos = $gestorBaja->desinstalarModulo('demo_baja', false);
$assert(($bajaDos['ok'] ?? false) === true, 'Segunda baja conservando datos: ' . (string) ($bajaDos['error'] ?? ''));
$assert(
    (int) ($bajaDos['custom_fields_cleaned']['demo_baja']['definitions_deactivated'] ?? 0) === $totalDelModulo - 1,
    'La baja sólo marca lo que estaba encendido: ' . ($totalDelModulo - 1) . ' definiciones, no ' . $totalDelModulo . '.'
);

$gestorBaja->instalarModulo('demo_baja', true, 1);
$activasFinales = array_column(CustomFieldService::getDefinitions($pdoBaja, 'nomina_empleado', true), 'field_key');
$assert(
    in_array('convenio', $activasFinales, true),
    'Reinstalar devuelve lo que apagó la BAJA.'
);
$assert(
    !in_array('antiguedad_meses', $activasFinales, true),
    'Y NO devuelve lo que apagó una PERSONA: la regla de la fase 4 no se relaja, se le da el dato que le faltaba.'
);

echo PHP_EOL . '--- La baja que PURGA sigue borrándolo todo, y ahora también la sección vacía ---' . PHP_EOL;

$rootPurga = $nuevoEspejo();
$escribirModulo($rootPurga, $manifiesto(['slug' => 'demo_purga', 'name' => 'Demo Purga']));
$pdoPurga = $nuevaPdo();
$gestorPurga = new GestorModulos($pdoPurga, $rootPurga);
$gestorPurga->instalarModulo('demo_purga', true, 1);
CustomFieldService::saveEntityValues($pdoPurga, 'nomina_empleado', 7, ['convenio' => 'Metal']);

$seccionesAntes = array_column(CustomFieldService::getSections($pdoPurga, 'nomina_empleado'), 'section_key');
$assert(
    in_array('contrato', $seccionesAntes, true),
    'El módulo declaró la sección `contrato` y está registrada.'
);

$purga = $gestorPurga->desinstalarModulo('demo_purga', true);
$assert(($purga['ok'] ?? false) === true, 'El módulo se desinstala purgando: ' . (string) ($purga['error'] ?? ''));
$assert(
    CustomFieldService::getDefinitions($pdoPurga, 'nomina_empleado', false) === [],
    'Purgar SÍ borra las definiciones.'
);
$assert(
    (CustomFieldService::getEntityValues($pdoPurga, 'nomina_empleado', 7)['convenio'] ?? '') === '',
    'Y los valores con ellas: eso es lo que promete el aviso.',
);
$assert(
    (string) ($purga['custom_fields_cleaned']['demo_purga']['mode'] ?? '') === 'purged',
    'El recuento lo declara como `purged`.'
);
$assert(
    !in_array('contrato', array_column(CustomFieldService::getSections($pdoPurga, 'nomina_empleado'), 'section_key'), true),
    'Y la sección que se queda SIN NINGÚN campo se retira: antes ninguna rama la borraba, ni purgando.'
);

/* =========================================================================
 * 7. EL VALIDADOR DE MANIFIESTOS APLICA EL MISMO CRITERIO.
 * ====================================================================== */

echo PHP_EOL . '--- El validador y el cargador no pueden discrepar ---' . PHP_EOL;

$validador = $baseDir . '/scripts/validate_module_manifests.php';
// Linea base de UI vacia pero VALIDA: el arbol de esta prueba no es el del
// repositorio, y medirlo contra la linea base real lo sacaria entero como
// «paquete nuevo con deuda», que seria ruido y taparia lo que si se mide aqui.
$uiBaseline = $tmpRoot . '/ui_baseline.json';
file_put_contents($uiBaseline, (string) json_encode(['modulos' => [], 'total' => 0, 'paquetes' => 0]));

$correrValidador = static function (string $modulesDir) use ($validador, $uiBaseline): array {
    $salida = [];
    $codigo = 0;
    exec(
        'php ' . escapeshellarg($validador) . ' ' . escapeshellarg($modulesDir) . ' ' . escapeshellarg($uiBaseline) . ' 2>&1',
        $salida,
        $codigo
    );
    return ['code' => $codigo, 'output' => implode("\n", $salida)];
};

$rootValido = $nuevoEspejo();
$escribirModulo($rootValido, $manifiesto());
$resultadoValido = $correrValidador($rootValido . '/modules');
$assert($resultadoValido['code'] === 0, 'El manifiesto de ejemplo de la documentación PASA el validador: ' . $resultadoValido['output']);

$rootInvalido = $nuevoEspejo();
$escribirModulo($rootInvalido, $manifiesto([
    'slug' => 'demo_roto',
    'name' => 'Demo Roto',
    'custom_fields' => [[
        'entity_type' => 'form',
        'field_key' => 'colado',
        'label' => 'Campo colado',
        'field_type' => 'checkbox',
    ]],
]));
$resultadoInvalido = $correrValidador($rootInvalido . '/modules');
$assert($resultadoInvalido['code'] !== 0, 'Un `custom_fields[]` mal formado FALLA la validación en vez de instalarse a medias.');
$assert(
    str_contains($resultadoInvalido['output'], 'checkbox') && str_contains($resultadoInvalido['output'], 'no es una superficie'),
    'Y el validador dice los DOS motivos, no sólo el primero.'
);

$rootIdentidad = $nuevoEspejo();
$escribirModulo($rootIdentidad, $manifiesto([
    'slug' => 'demo_identidad',
    'name' => 'Demo Identidad',
    'custom_field_sections' => [],
    'custom_fields' => [[
        'entity_type' => 'client',
        'field_key' => 'iban_cliente',
        'label' => 'IBAN habitual del cliente',
        'field_type' => 'text',
    ]],
]));
$resultadoIdentidad = $correrValidador($rootIdentidad . '/modules');
$assert($resultadoIdentidad['code'] !== 0, 'El validador caza la trampa de identidad ANTES de producción.');
$assert(
    str_contains($resultadoIdentidad['output'], 'perfil de identidad del core'),
    'Con el mismo mensaje que da el servicio al rechazarla.'
);

/* -------------------------------------------------------------------- */

$borrarArbol($tmpRoot);

echo PHP_EOL;
if ($failures > 0) {
    fwrite(STDERR, "custom_fields_manifest_contract_journey_test: FALLOS ({$failures})\n");
    exit(1);
}
echo "custom_fields_manifest_contract_journey_test: OK — el manifiesto llega hasta el almacén y las puertas cierran.\n";
