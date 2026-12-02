<?php

declare(strict_types=1);

/**
 * RECORRIDO DE LA FASE 1: SECCIONES, VALIDACION Y FICHERO.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTA PRUEBA APLICA LAS MIGRACIONES DE VERDAD
 * ---------------------------------------------------------------------------
 * En esta serie ya han pasado pruebas por el motivo equivocado: armar el
 * esquema a mano dentro del propio fichero de prueba mide lo que la prueba
 * escribio, no lo que la migracion hace. Y la pregunta central de este lote es
 * precisamente "¿que le pasa a una base VIVA cuando la migracion entra?".
 *
 * Asi que aqui el esquema lo construye `MigrationRunner` a partir de los
 * FICHEROS REALES de `db/migrations/sqlite/`, y en dos tiempos:
 *
 *   1. Se aplica SOLO la migracion 20260428_000027 -el almacen de campos tal y
 *      como esta hoy en produccion- y se siembran una definicion y su valor.
 *      Eso es "los datos que ya habia".
 *   2. Se aplica 20260817_000204 encima. Todo lo que se comprueba despues se
 *      comprueba sobre esos datos sembrados ANTES de que existiera la columna.
 *
 * Y se aplica DOS VECES, porque una migracion que no es idempotente rompe el
 * segundo arranque del contenedor y no el primero.
 *
 * NO se toca la base de datos real: `sqlite::memory:` y punto.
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
require_once $baseDir . '/src/Database/SchemaMetadataCache.php';
require_once $baseDir . '/src/Database/MigrationRunner.php';

use App\CustomFields\CustomFieldService;
use App\Database\MigrationRunner;

/* -------------------------------------------------------------------------
 * Dos carpetas de migracion: "antes" trae solo el almacen de hoy; "despues"
 * anade la de este lote. Son COPIAS de los ficheros reales, no un texto
 * escrito aqui: si la migracion cambia, esta prueba cambia con ella.
 * ---------------------------------------------------------------------- */

$tmpRoot = sys_get_temp_dir() . '/custom_field_sections_' . bin2hex(random_bytes(6));
@mkdir($tmpRoot . '/antes/sqlite', 0775, true);
@mkdir($tmpRoot . '/despues/sqlite', 0775, true);

$baseMigration = '20260428_000027_add_custom_fields_platform.sql';
$lotMigration = '20260817_000204_add_custom_field_sections_and_validation.sql';
foreach ([$baseMigration, $lotMigration] as $index => $file) {
    $source = $baseDir . '/db/migrations/sqlite/' . $file;
    if (!is_file($source)) {
        echo '[FAIL] Falta la migración real ' . $file . PHP_EOL;
        exit(1);
    }
    if ($index === 0) {
        copy($source, $tmpRoot . '/antes/sqlite/' . $file);
    }
    copy($source, $tmpRoot . '/despues/sqlite/' . $file);
}

$cleanup = static function (string $dir) use (&$cleanup): void {
    foreach ((array) glob($dir . '/*') as $entry) {
        is_dir($entry) ? $cleanup($entry) : @unlink($entry);
    }
    @rmdir($dir);
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/* =========================================================================
 * ANTES: una base como la de hoy, con datos.
 * ====================================================================== */

echo '--- Antes de la migración: el almacén de hoy, con datos dentro ---' . PHP_EOL;

MigrationRunner::applyPending($pdo, 'sqlite', $tmpRoot . '/antes');

$columnsBefore = array_map(
    static fn (array $row): string => (string) $row['name'],
    $pdo->query('PRAGMA table_info(custom_field_definitions)')->fetchAll(PDO::FETCH_ASSOC) ?: []
);
$assert(!in_array('section_key', $columnsBefore, true), 'De partida NO existe `section_key`: la base es la de hoy.');

$heredada = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'preferencia_contacto',
    'label' => 'Preferencia de contacto',
    'field_type' => 'text',
    'is_active' => 1,
    'sort_order' => 10,
]);
$assert(($heredada['ok'] ?? false) === true, 'Una definición se da de alta con el almacén de hoy, sin tocar nada nuevo.');
$assert(
    (CustomFieldService::saveEntityValues($pdo, 'client', 7, ['preferencia_contacto' => 'Email'])['ok'] ?? false) === true,
    'Y su valor se guarda igual que siempre.'
);
$assert(
    (CustomFieldService::getEntityValues($pdo, 'client', 7)['preferencia_contacto'] ?? '') === 'Email',
    'El valor sembrado se lee antes de migrar.'
);

/* =========================================================================
 * LA MIGRACION, Y LO QUE NO PUEDE ROMPER.
 * ====================================================================== */

echo PHP_EOL . '--- La migración entra sobre esos datos ---' . PHP_EOL;

MigrationRunner::applyPending($pdo, 'sqlite', $tmpRoot . '/despues');

$columnsAfter = array_map(
    static fn (array $row): string => (string) $row['name'],
    $pdo->query('PRAGMA table_info(custom_field_definitions)')->fetchAll(PDO::FETCH_ASSOC) ?: []
);
$assert(in_array('section_key', $columnsAfter, true), 'Ahora existe `section_key`.');
$assert(in_array('validation_json', $columnsAfter, true), 'Y `validation_json`.');

$definitionsAfter = CustomFieldService::getDefinitions($pdo, 'client', false);
$assert(count($definitionsAfter) === 1, 'La definición que ya existía sigue ahí: la migración no pierde filas.');
$assert(
    ($definitionsAfter[0]['section_key'] ?? '') === CustomFieldService::DEFAULT_SECTION_KEY,
    'Y queda en la sección por defecto `general`, que es el relleno evidente y reversible.'
);
$assert(($definitionsAfter[0]['validation'] ?? null) === [], 'Sin ninguna regla: una definición heredada no gana validación por sorpresa.');
$assert(
    (CustomFieldService::getEntityValues($pdo, 'client', 7)['preferencia_contacto'] ?? '') === 'Email',
    'EL VALOR QUE YA ESTABA SE SIGUE LEYENDO IGUAL tras la migración.'
);

// Y se sigue pudiendo ESCRIBIR, que es la mitad que un `SELECT` no demuestra.
$assert(
    (CustomFieldService::saveEntityValues($pdo, 'client', 7, ['preferencia_contacto' => 'Teléfono'])['ok'] ?? false) === true,
    'Una definición heredada se sigue guardando después de la migración.'
);
$assert(
    (CustomFieldService::getEntityValues($pdo, 'client', 7)['preferencia_contacto'] ?? '') === 'Teléfono',
    'Y el valor nuevo se lee de vuelta.'
);

// Editar la definición heredada tampoco la mueve de sitio ni le inventa reglas.
$assert(
    (CustomFieldService::upsertDefinition($pdo, [
        'id' => (int) $definitionsAfter[0]['id'],
        'entity_type' => 'client',
        'field_key' => 'preferencia_contacto',
        'label' => 'Preferencia de contacto',
        'field_type' => 'text',
        'is_active' => 1,
        'sort_order' => 10,
    ])['ok'] ?? false) === true,
    'La definición heredada se sigue editando con el mismo POST de siempre, sin `section_key`.'
);
$assert(
    (CustomFieldService::getDefinitions($pdo, 'client', false)[0]['section_key'] ?? '') === CustomFieldService::DEFAULT_SECTION_KEY,
    'Y un POST sin `section_key` la deja donde estaba, no la manda a una sección inventada.'
);

/* -------------------------------------------------------------------------
 * LA MIGRACION, DOS VECES.
 * ---------------------------------------------------------------------- */

MigrationRunner::applyPending($pdo, 'sqlite', $tmpRoot . '/despues');
$assert(
    count(CustomFieldService::getDefinitions($pdo, 'client', false)) === 1,
    'La migración aplicada dos veces no rompe ni duplica nada.'
);
$assert(
    (CustomFieldService::getEntityValues($pdo, 'client', 7)['preferencia_contacto'] ?? '') === 'Teléfono',
    'Y el valor sigue intacto tras la segunda pasada.'
);

// La segunda pasada de verdad se EJECUTA sobre una conexión nueva, que es el
// caso real: cada arranque abre su PDO y vuelve a mirar `schema_migrations`.
$pdoOtro = new PDO('sqlite::memory:');
$pdoOtro->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
MigrationRunner::applyPending($pdoOtro, 'sqlite', $tmpRoot . '/despues');
MigrationRunner::applyPending($pdoOtro, 'sqlite', $tmpRoot . '/despues');
$assert(
    (int) $pdoOtro->query("SELECT COUNT(*) FROM schema_migrations WHERE status = 'failed'")->fetchColumn() === 0,
    'Sobre una base nueva, dos pasadas seguidas no dejan ninguna migración en estado `failed`.'
);

/* =========================================================================
 * LA CLAVE UNICA: LA MISMA CLAVE EN DOS SECCIONES.
 * ====================================================================== */

echo PHP_EOL . '--- Dos secciones, la misma clave ---' . PHP_EOL;

/*
 * DECISION DE ESTE LOTE, dicha en la prueba para que no se pierda: la clave
 * unica `(entity_type, field_key)` SE QUEDA. El almacen del core esta
 * direccionado POR CLAVE -el `name` del control, el mapa de `saveEntityValues()`,
 * el de `getEntityValues()`, el JSON de `data-custom-fields` y el JavaScript del
 * listado-, asi que dos definiciones con la misma clave caerian en UNA sola
 * casilla del POST y una de las dos se perderia en silencio. La seccion agrupa;
 * no re-direcciona.
 *
 * Se comprueba las dos mitades: que se rechaza, y que el rechazo NO se traga el
 * campo que ya estaba.
 */
$assert(
    (CustomFieldService::upsertDefinition($pdo, [
        'entity_type' => 'client',
        'field_key' => 'telefono_extra',
        'label' => 'Teléfono adicional',
        'field_type' => 'tel',
        'section_key' => 'contacto',
        'is_active' => 1,
    ])['ok'] ?? false) === true,
    'Una clave nueva en una sección nueva entra sin problema.'
);

/*
 * ESTA AFIRMACION PASABA POR EL MOTIVO EQUIVOCADO. El `try/catch` que habia aqui
 * trataba una PDOException del indice unico como si fuera un rechazo del
 * servicio: se cumplia "se rechaza", pero en pantalla el usuario leia el mensaje
 * generico del `catch` de la accion. Ahora el servicio lo comprueba y lo DICE,
 * asi que la prueba exige el mensaje y ya no acepta la excepcion.
 */
$duplicada = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'telefono_extra',
    'label' => 'Teléfono de facturación',
    'field_type' => 'tel',
    'section_key' => 'facturacion',
    'is_active' => 1,
]);
$assert(($duplicada['ok'] ?? true) === false, 'La MISMA clave en otra sección se rechaza: la clave sigue siendo única por entidad.');
$assert(
    str_contains((string) ($duplicada['error'] ?? ''), '`telefono_extra`'),
    'Y el rechazo NOMBRA la clave: sin eso el usuario sólo ve "No se pudieron guardar los campos personalizados".'
);

$telefonos = array_values(array_filter(
    CustomFieldService::getDefinitions($pdo, 'client', false),
    static fn (array $d): bool => (string) $d['field_key'] === 'telefono_extra'
));
$assert(count($telefonos) === 1, 'Y el rechazo deja UNA sola definición: no se ha escrito la segunda a medias.');
$assert(($telefonos[0]['section_key'] ?? '') === 'contacto', 'La que ya estaba conserva su sección.');

/* =========================================================================
 * SECCIONES: AGRUPAN, Y LA TABLA ES METADATO.
 * ====================================================================== */

echo PHP_EOL . '--- Las secciones agrupan; su tabla sólo pone etiqueta y orden ---' . PHP_EOL;

$grupos = CustomFieldService::getSectionedDefinitions($pdo, 'client', false);
$clavesGrupo = array_map(static fn (array $g): string => (string) $g['section_key'], $grupos);
$assert($clavesGrupo === ['general', 'contacto'], 'Sin ninguna sección declarada, `general` va primero: el orden de hoy se conserva. -> ' . implode(',', $clavesGrupo));
$assert(
    ($grupos[1]['label'] ?? '') === 'Contacto',
    'Una sección sin fila declarada se pinta igual, con la etiqueta derivada de su clave.'
);
$assert(($grupos[1]['declared'] ?? true) === false, 'Y se sabe que no está declarada, para poder decirlo en pantalla.');

$assert(
    (CustomFieldService::upsertSection($pdo, [
        'entity_type' => 'client',
        'section_key' => 'contacto',
        'label' => 'Vías de contacto',
        'sort_order' => -5,
    ])['ok'] ?? false) === true,
    'Declarar la sección le da etiqueta y orden propios.'
);
$grupos = CustomFieldService::getSectionedDefinitions($pdo, 'client', false);
$assert(
    array_map(static fn (array $g): string => (string) $g['section_key'], $grupos) === ['contacto', 'general'],
    'Y el orden declarado manda: renombrar y reordenar NO toca ninguna definición.'
);
$assert(($grupos[0]['label'] ?? '') === 'Vías de contacto', 'La etiqueta declarada es la que se pinta.');

$assert(
    (CustomFieldService::deleteSection($pdo, 'client', 'contacto')['ok'] ?? false) === true,
    'Retirar la sección retira su etiqueta.'
);
$telefonoTrasBorrar = array_values(array_filter(
    CustomFieldService::getDefinitions($pdo, 'client', false),
    static fn (array $d): bool => (string) $d['field_key'] === 'telefono_extra'
));
$assert(count($telefonoTrasBorrar) === 1, 'BORRAR METADATO NO PIERDE UN CAMPO: la definición sigue ahí.');
$assert(($telefonoTrasBorrar[0]['section_key'] ?? '') === 'contacto', 'Con su `section_key` intacto.');

/* =========================================================================
 * VALIDACION.
 * ====================================================================== */

echo PHP_EOL . '--- La validación rechaza lo que debe, y sólo eso ---' . PHP_EOL;

$assert(
    (CustomFieldService::upsertDefinition($pdo, [
        'entity_type' => 'client',
        'field_key' => 'codigo_interno',
        'label' => 'Código interno',
        'field_type' => 'text',
        'section_key' => 'general',
        'validation_json' => '{"min_length":3,"max_length":8,"pattern":"[A-Z]{2}[0-9]+"}',
        'is_active' => 1,
    ])['ok'] ?? false) === true,
    'Una definición con reglas aplicables a su tipo se guarda.'
);

$reglaMala = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'acepta_publicidad',
    'label' => 'Acepta publicidad',
    'field_type' => 'bool',
    'validation_json' => '{"max_length":3}',
    'is_active' => 1,
]);
$assert(($reglaMala['ok'] ?? true) === false, 'Una regla sobre un tipo que no la admite se RECHAZA con su motivo, en vez de guardarse sin hacer nada.');
$assert(str_contains((string) ($reglaMala['error'] ?? ''), 'bool'), 'Y el mensaje nombra el tipo. -> ' . (string) ($reglaMala['error'] ?? ''));

$reglaInventada = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'otro_codigo',
    'label' => 'Otro código',
    'field_type' => 'text',
    'validation_json' => '{"maxlength":8}',
    'is_active' => 1,
]);
$assert(($reglaInventada['ok'] ?? true) === false, 'Una regla mal escrita se rechaza en vez de ignorarse: la clave que falla en silencio es el defecto que este plan persigue.');

$patronRoto = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'patron_roto',
    'label' => 'Patrón roto',
    'field_type' => 'text',
    'validation_json' => '{"pattern":"[a-z"}',
    'is_active' => 1,
]);
$assert(($patronRoto['ok'] ?? true) === false, 'Un patrón que no compila se rechaza AL CREAR la definición, no al guardar la ficha de un cliente.');

// Ahora el recorrido de guardado, que es lo que se ve.
$assert(
    (CustomFieldService::saveEntityValues($pdo, 'client', 7, ['codigo_interno' => 'AB1234'])['ok'] ?? false) === true,
    'Un valor que cumple las reglas se guarda.'
);
$assert(
    (CustomFieldService::getEntityValues($pdo, 'client', 7)['codigo_interno'] ?? '') === 'AB1234',
    'Y se lee de vuelta.'
);

$corto = CustomFieldService::saveEntityValues($pdo, 'client', 7, ['codigo_interno' => 'A']);
$assert(($corto['ok'] ?? true) === false, 'Un valor por debajo de `min_length` se rechaza.');
$largo = CustomFieldService::saveEntityValues($pdo, 'client', 7, ['codigo_interno' => 'AB123456789']);
$assert(($largo['ok'] ?? true) === false, 'Y uno por encima de `max_length`.');
$feo = CustomFieldService::saveEntityValues($pdo, 'client', 7, ['codigo_interno' => 'abcd']);
$assert(($feo['ok'] ?? true) === false, 'Y uno que no cumple el patrón.');
$assert(
    (CustomFieldService::getEntityValues($pdo, 'client', 7)['codigo_interno'] ?? '') === 'AB1234',
    'NINGUNO de los tres rechazos dejó escritura a medias: el valor bueno sigue ahí.');

/*
 * LA MITAD QUE IMPORTA MAS: la validacion no puede rechazar lo que ya se
 * guardaba. Una definicion sin reglas -que es COMO ESTAN TODAS las que ya
 * existian, porque `validation_json` nace nula- recorre exactamente el camino
 * de antes.
 */
$assert(
    (CustomFieldService::saveEntityValues($pdo, 'client', 7, ['preferencia_contacto' => 'x'])['ok'] ?? false) === true,
    'Un valor de una sola letra en un campo SIN reglas se sigue guardando: la validación no rechaza lo que ya se guardaba.'
);
$assert(
    (CustomFieldService::saveEntityValues($pdo, 'client', 7, ['preferencia_contacto' => str_repeat('a', 4000)])['ok'] ?? false) === true,
    'Y tampoco un valor larguísimo: sin reglas declaradas no hay cota que aplicar.'
);
$assert(
    (CustomFieldService::saveEntityValues($pdo, 'client', 7, ['codigo_interno' => ''])['ok'] ?? false) === true,
    'Vaciar un campo CON reglas sigue siendo posible: el vacío lo gobierna `is_required`, no la validación.'
);
$assert(
    !isset(CustomFieldService::getEntityValues($pdo, 'client', 7)['codigo_interno']),
    'Y el vaciado borra de verdad.'
);

// Cotas numericas.
$assert(
    (CustomFieldService::upsertDefinition($pdo, [
        'entity_type' => 'client',
        'field_key' => 'descuento',
        'label' => 'Descuento',
        'field_type' => 'integer',
        'validation_json' => '{"min":0,"max":50}',
        'is_active' => 1,
    ])['ok'] ?? false) === true,
    'Un tipo numérico admite `min` y `max`.'
);
$assert((CustomFieldService::saveEntityValues($pdo, 'client', 7, ['descuento' => '20'])['ok'] ?? false) === true, 'Un número dentro de la cota se guarda.');
$assert((CustomFieldService::saveEntityValues($pdo, 'client', 7, ['descuento' => '80'])['ok'] ?? true) === false, 'Y uno por encima se rechaza.');
$assert(((int) (CustomFieldService::getEntityValues($pdo, 'client', 7)['descuento'] ?? 0)) === 20, 'El valor bueno sobrevive al rechazo.');

/* =========================================================================
 * EL TIPO `file`.
 * ====================================================================== */

echo PHP_EOL . '--- Un campo de fichero guarda y recupera su referencia ---' . PHP_EOL;

$pdo->exec('CREATE TABLE core_media (id INTEGER PRIMARY KEY AUTOINCREMENT, original_name TEXT)');
$pdo->exec("INSERT INTO core_media (original_name) VALUES ('contrato-firmado.pdf')");
$mediaId = (int) $pdo->lastInsertId();

$assert(
    (CustomFieldService::upsertDefinition($pdo, [
        'entity_type' => 'client',
        'field_key' => 'contrato_firmado',
        'label' => 'Contrato firmado',
        'field_type' => 'file',
        'section_key' => 'documentos',
        'is_active' => 1,
    ])['ok'] ?? false) === true,
    'El tipo `file` existe: la definición se crea.'
);
$assert(
    (CustomFieldService::saveEntityValues($pdo, 'client', 7, ['contrato_firmado' => (string) $mediaId])['ok'] ?? false) === true,
    'Se guarda la referencia al archivo.'
);
$leido = CustomFieldService::getEntityValues($pdo, 'client', 7)['contrato_firmado'] ?? null;
$assert($leido === $mediaId, 'Y SE RECUPERA la misma referencia, como entero. -> ' . var_export($leido, true));

$huerfano = CustomFieldService::saveEntityValues($pdo, 'client', 7, ['contrato_firmado' => '99999']);
$assert(($huerfano['ok'] ?? true) === false, 'Una referencia a un archivo que no existe se rechaza: no se guarda apuntando a nada.');
$assert(
    (CustomFieldService::getEntityValues($pdo, 'client', 7)['contrato_firmado'] ?? null) === $mediaId,
    'Y la referencia buena sigue en su sitio.'
);
$assert(
    (CustomFieldService::saveEntityValues($pdo, 'client', 7, ['contrato_firmado' => ''])['ok'] ?? false) === true
        && !isset(CustomFieldService::getEntityValues($pdo, 'client', 7)['contrato_firmado']),
    'Y se puede soltar el archivo dejando el campo vacío.'
);

// La referencia no se guarda EN NINGUN sitio nuevo: viaja por el carril numérico
// que el almacén ya tenía.
CustomFieldService::saveEntityValues($pdo, 'client', 7, ['contrato_firmado' => (string) $mediaId]);
$fila = $pdo->query("SELECT v.value_number, v.value_text FROM custom_field_values v
    INNER JOIN custom_field_definitions d ON d.id = v.field_id
    WHERE d.field_key = 'contrato_firmado'")->fetch(PDO::FETCH_ASSOC);
$assert(
    (int) ($fila['value_number'] ?? 0) === $mediaId && ($fila['value_text'] ?? null) === null,
    'La referencia vive en `value_number`: ni una columna nueva ni un segundo sistema de ficheros.'
);

/* =========================================================================
 * LA PANTALLA: la zona rinde secciones, validación y el tipo nuevo.
 * ====================================================================== */

echo PHP_EOL . '--- La zona, rendida de verdad ---' . PHP_EOL;

require_once $baseDir . '/src/CustomFields/CustomFieldSurfaceRegistry.php';
$pdo->exec('CREATE TABLE IF NOT EXISTS clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT)');

// `db.php` NO abre ninguna conexión: tiene guarda de reentrada -si
// `$GLOBALS['pdo']` ya es un PDO y la bandera está puesta, hace `return`-. Es la
// única puerta que se usa aquí, y `helpers.php` es de donde sale `s()`.
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
require_once $baseDir . '/helpers.php';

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

$renderZone = static function (string $entityType) use ($baseDir, $pdo, $gestor): string {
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

$html = $renderZone('client');
$assert(!str_starts_with($html, '__ERROR__'), 'La zona se rinde sin excepción.' . (str_starts_with($html, '__ERROR__') ? ' -> ' . $html : ''));
$assert(str_contains($html, 'name="section_key"'), 'El formulario de campo lleva la sección en el POST.');
$assert(str_contains($html, 'name="validation_json"'), 'Y las reglas de validación.');
$assert(str_contains($html, '>file<'), 'El catálogo de tipos ofrece `file`.');
$assert(str_contains($html, 'Secciones'), 'La zona pinta el bloque de secciones.');
$assert(str_contains($html, 'name="section_label"'), 'Con su etiqueta editable.');
$assert(str_contains($html, 'action=section_save'), 'Y su ruta propia, que pasa por el mismo permiso que los campos.');
$assert(str_contains($html, 'Documentos'), 'Una sección sólo nombrada por un campo aparece igual, con su etiqueta derivada.');
$assert(str_contains($html, 'router.php?view=configuracion_campos&amp;action=save'), 'La ruta de guardado de campos NO cambia.');
$assert(str_contains($html, 'name="options_json"') && str_contains($html, 'name="settings_json"'), 'Ni los nombres que ya viajaban en el POST.');

/* -------------------------------------------------------------------------
 * EL CONTROL: la firma del formulario donde se rinden los campos.
 * ---------------------------------------------------------------------- */

$renderControl = static function (array $definition) use ($baseDir): string {
    $custom_field_definition = $definition;
    $custom_field_entity = 'client';
    $custom_field_identity_kind = '';
    ob_start();
    include $baseDir . '/views/partials/custom_field_control.php';

    return (string) ob_get_clean();
};

$defsCliente = [];
foreach (CustomFieldService::getDefinitions($pdo, 'client', false) as $definition) {
    $defsCliente[(string) $definition['field_key']] = $definition;
}

$htmlCodigo = $renderControl($defsCliente['codigo_interno']);
$assert(str_contains($htmlCodigo, 'name="custom_fields[codigo_interno]"'), 'LA FIRMA NO SE MUEVE: el control sigue emitiendo `custom_fields[<clave>]`.');
$assert(str_contains($htmlCodigo, 'minlength="3"') && str_contains($htmlCodigo, 'maxlength="8"'), 'Y las reglas llegan al navegador, para que el aviso no espere al POST.');
$assert(str_contains($htmlCodigo, 'ui-field'), 'El control pasa por `ui_field_classes()`.');

$htmlSinReglas = $renderControl($defsCliente['preferencia_contacto']);
$assert(
    !str_contains($htmlSinReglas, 'minlength=') && !str_contains($htmlSinReglas, 'pattern='),
    'Un campo SIN reglas se rinde sin un solo atributo de más: el marcado heredado no cambia.'
);

$htmlFichero = $renderControl($defsCliente['contrato_firmado']);
$assert(str_contains($htmlFichero, 'name="custom_fields[contrato_firmado]"'), 'El campo de fichero viaja bajo el MISMO nombre: un escalar, como los demás.');
$assert(str_contains($htmlFichero, 'coreOpenMediaPicker'), 'Y se rellena con el selector de Medios que ya existe, sin endpoint nuevo.');
$assert(!str_contains($htmlFichero, 'type="hidden" name="custom_fields[contrato_firmado]"'), 'NO es un `hidden`: `applyCustomFields()` los salta, y la referencia se borraría en cada edición.');
$assert(str_contains($htmlFichero, 'ui-field'), 'El campo de fichero también pasa por la primitiva.');

/* =========================================================================
 * EL RECORRIDO DEL DISENADOR: lo compuesto con controles acaba guardado
 * IGUAL que lo que antes se tecleaba a mano.
 *
 * La pantalla dejo de pedir tres objetos JSON crudos y pasa a componerlos
 * con controles -una lista de opciones, cuatro cotas y un patron, un
 * `placeholder`-. Esta seccion existe para que eso sea una afirmacion
 * comprobada y no una intencion: se guardan EXACTAMENTE las cadenas que
 * `JSON.stringify` produce en el navegador para esos controles, y se
 * comprueba que el almacen las acepta igual y que el renderizador de la
 * ficha las pinta.
 * ====================================================================== */

echo PHP_EOL . '--- Lo compuesto con controles se guarda igual que lo tecleado ---' . PHP_EOL;

// `JSON.stringify(["Email","Telefono"])` en el navegador, byte a byte.
$compuesto = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'canal_preferido',
    'label' => 'Canal preferido',
    'field_type' => 'select',
    'section_key' => 'contacto',
    'options_json' => '["Email","Teléfono"]',
    'settings_json' => '{"placeholder":"Elige un canal"}',
    'is_active' => 1,
]);
$assert(($compuesto['ok'] ?? false) === true, 'Lo que compone el editor de opciones se guarda sin tocar el contrato del POST.');

$compuestoDefs = [];
foreach (CustomFieldService::getDefinitions($pdo, 'client', false) as $definicion) {
    $compuestoDefs[(string) $definicion['field_key']] = $definicion;
}
$assert(
    ($compuestoDefs['canal_preferido']['options'] ?? []) === ['Email', 'Teléfono'],
    'Y vuelve a salir del almacen como la MISMA lista, no como una cadena.'
);
$htmlCanal = $renderControl($compuestoDefs['canal_preferido']);
$assert(
    str_contains($htmlCanal, '<option value="Email">') && str_contains($htmlCanal, '<option value="Teléfono">'),
    'LO GUARDADO SE VE: las dos opciones llegan al control de la ficha.'
);
$assert(
    str_contains($htmlCanal, 'name="custom_fields[canal_preferido]"'),
    'Con la firma de siempre: `custom_fields[<clave>]`.'
);

// `JSON.stringify({max_length: 40})` de los controles de cotas.
$compuestoRegla = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'apodo',
    'label' => 'Apodo',
    'field_type' => 'text',
    'section_key' => 'general',
    'validation_json' => '{"max_length":40}',
    'settings_json' => '{"placeholder":"Como le llaman"}',
    'is_active' => 1,
]);
$assert(($compuestoRegla['ok'] ?? false) === true, 'Lo que componen los controles de validacion tambien se guarda.');
$defsTrasRegla = [];
foreach (CustomFieldService::getDefinitions($pdo, 'client', false) as $definicion) {
    $defsTrasRegla[(string) $definicion['field_key']] = $definicion;
}
$htmlApodo = $renderControl($defsTrasRegla['apodo']);
$assert(str_contains($htmlApodo, 'maxlength="40"'), 'Y la cota llega al navegador como atributo, no como texto de ayuda.');
$assert(str_contains($htmlApodo, 'placeholder="Como le llaman"'), 'El `placeholder` compuesto en el control de texto se ve en la ficha.');

/*
 * EL SERVIDOR NO SE RELAJA PORQUE EL CLIENTE AYUDE. La pantalla ya solo
 * ensena las reglas que el tipo admite -y las retira al cambiar de tipo-,
 * pero eso es ayuda, no permiso: un POST con una regla inaplicable se sigue
 * rechazando con su motivo, que es lo unico que protege el dato.
 */
$assert(
    (CustomFieldService::upsertDefinition($pdo, [
        'entity_type' => 'client',
        'field_key' => 'apodo_roto',
        'label' => 'Apodo roto',
        'field_type' => 'bool',
        'validation_json' => '{"max_length":40}',
        'is_active' => 1,
    ])['ok'] ?? true) === false,
    'Una regla inaplicable al tipo se sigue rechazando en el servidor.'
);

/*
 * LA FUENTE DE QUE TIPOS ADMITEN OPCIONES ES UNA SOLA. La pantalla decide si
 * ensena el editor de opciones con `optionTypes()`, que es la misma constante
 * que el normalizador de manifiestos usa para exigir `options`.
 */
$assert(CustomFieldService::optionTypes() === ['select', 'multiselect'], 'El servicio publica los tipos que admiten opciones.');
$assert(
    CustomFieldService::typeUsesOptions('multiselect') && !CustomFieldService::typeUsesOptions('text'),
    'Y responde por tipo, normalizando antes de mirar.'
);
$manifiestoSinOpciones = CustomFieldService::normalizeManifestDefinitions(
    [['entity_type' => 'client', 'field_key' => 'sin_opciones', 'label' => 'Sin opciones', 'field_type' => 'select']],
    'colaboradores',
    ['client' => true]
);
$assert(
    $manifiestoSinOpciones['errors'] !== [],
    'El normalizador de manifiestos sigue exigiendo `options` a un `select`: lee la MISMA constante.'
);

/* =========================================================================
 * REORDENAR DESDE LA LISTA.
 *
 * `sort_order` deja de teclearse en el alta, asi que el orden tiene que poder
 * cambiarse despues. El caso que hay que cubrir NO es el bonito: es el EMPATE,
 * porque toda definicion creada con la pantalla anterior salio con 100 y el
 * desempate lo pone el `id`, que no se puede elegir.
 * ====================================================================== */

echo PHP_EOL . '--- Reordenar una seccion ---' . PHP_EOL;

foreach ([['orden_uno', 'Uno'], ['orden_dos', 'Dos'], ['orden_tres', 'Tres']] as $filaOrden) {
    CustomFieldService::upsertDefinition($pdo, [
        'entity_type' => 'client',
        'field_key' => $filaOrden[0],
        'label' => $filaOrden[1],
        'field_type' => 'text',
        'section_key' => 'orden',
        'is_active' => 1,
        // Sin `sort_order`: cae al 100 por defecto, que es el empate real.
    ]);
}

$clavesDeSeccion = static function (string $sectionKey) use ($pdo): array {
    $claves = [];
    foreach (CustomFieldService::getDefinitions($pdo, 'client', false) as $definicion) {
        if ((string) $definicion['section_key'] === $sectionKey) {
            $claves[] = (string) $definicion['field_key'];
        }
    }

    return $claves;
};

$assert(
    $clavesDeSeccion('orden') === ['orden_uno', 'orden_dos', 'orden_tres'],
    'De partida los tres empatan a 100 y el orden lo decide el `id`. -> ' . implode(',', $clavesDeSeccion('orden'))
);

$idsOrden = [];
foreach (CustomFieldService::getDefinitions($pdo, 'client', false) as $definicion) {
    $idsOrden[(string) $definicion['field_key']] = (int) $definicion['id'];
}

$movida = CustomFieldService::moveDefinition($pdo, $idsOrden['orden_tres'], 'up', 'client');
$assert(($movida['ok'] ?? false) === true, 'Subir el ultimo devuelve ok.');
$assert(
    $clavesDeSeccion('orden') === ['orden_uno', 'orden_tres', 'orden_dos'],
    'Y sube UN sitio, no dos, pese al empate de partida. -> ' . implode(',', $clavesDeSeccion('orden'))
);

$ordenesTrasMover = [];
foreach (CustomFieldService::getDefinitions($pdo, 'client', false) as $definicion) {
    if ((string) $definicion['section_key'] === 'orden') {
        $ordenesTrasMover[] = (int) $definicion['sort_order'];
    }
}
$assert(
    $ordenesTrasMover === [10, 20, 30],
    'El movimiento RENUMERA la seccion: el empate se deshace y la segunda pulsacion ya no depende del `id`. -> ' . implode(',', $ordenesTrasMover)
);

CustomFieldService::moveDefinition($pdo, $idsOrden['orden_uno'], 'down', 'client');
$assert(
    $clavesDeSeccion('orden') === ['orden_tres', 'orden_uno', 'orden_dos'],
    'Bajar tambien mueve un sitio. -> ' . implode(',', $clavesDeSeccion('orden'))
);

$extremo = CustomFieldService::moveDefinition($pdo, $idsOrden['orden_tres'], 'up', 'client');
$assert(($extremo['ok'] ?? false) === true, 'Subir el primero no es un error: no hay nada que mover.');
$assert(
    $clavesDeSeccion('orden') === ['orden_tres', 'orden_uno', 'orden_dos'],
    'Y no mueve nada.'
);

// El grupo es la SECCION: mover dentro de una no toca las demas.
$contactoAntes = $clavesDeSeccion('contacto');
CustomFieldService::moveDefinition($pdo, $idsOrden['orden_dos'], 'up', 'client');
$assert($clavesDeSeccion('contacto') === $contactoAntes, 'Reordenar una seccion no toca los campos de otra.');

// La puerta: el `entity_type` del POST tiene que ser el de la fila.
$ajena = CustomFieldService::moveDefinition($pdo, $idsOrden['orden_dos'], 'up', 'prospect');
$assert(($ajena['ok'] ?? true) === false, 'No se puede reordenar una fila declarando una superficie que no es la suya.');
$assert(
    (CustomFieldService::moveDefinition($pdo, $idsOrden['orden_dos'], 'lateral', 'client')['ok'] ?? true) === false,
    'Ni con una direccion inventada.'
);

$cleanup($tmpRoot);

echo PHP_EOL;
exit($failures === 0 ? 0 : 1);
