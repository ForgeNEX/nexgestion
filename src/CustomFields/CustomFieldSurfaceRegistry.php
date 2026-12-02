<?php

declare(strict_types=1);

namespace App\CustomFields;

// Explicito y no por autocarga: las vistas de campos entran por `require_once`
// -asi carga tambien `CustomFieldService`-, y en ese camino no hay garantia de
// que el autoload de Composer haya visto ya `DataPort`.
require_once __DIR__ . '/../DataPort/DataPortRegistry.php';

use App\DataPort\DataPortRegistry;
use PDO;
use Throwable;

/**
 * EL REGISTRO DE SUPERFICIES: QUIEN ES EDITABLE EN LA ZONA DE CAMPOS.
 *
 * ---------------------------------------------------------------------------
 * ADHESION POR CONTRATO, NO DESCUBRIMIENTO
 * ---------------------------------------------------------------------------
 * El lote 1 DERIVABA la lista: las dos pilotos mas todo `entity_type` que ya
 * tuviera definiciones en `custom_field_definitions`. Eso es descubrimiento, y
 * falla por los dos lados:
 *
 *   - Una entidad entra en el disenador POR ACCIDENTE en cuanto alguien le crea
 *     un campo por otra via -un INSERT, una migracion de modulo, la fase
 *     agentica-. Nadie la eligio.
 *   - Una entidad que SI queremos ofrecer no puede aparecer hasta que YA tenga
 *     campos, que es exactamente al reves de como se estrena una superficie.
 *
 * Aqui una superficie es editable PORQUE ESTA DECLARADA. Tener datos no da
 * derecho a aparecer, y no tenerlos no lo quita.
 *
 * ---------------------------------------------------------------------------
 * DOS VIAS DE ALTA, UN SOLO REGISTRO
 * ---------------------------------------------------------------------------
 *   CORE    `self::CORE_SURFACES`, aqui abajo. Tres por defecto: Clientes,
 *           Prospectos y Formularios.
 *   MODULO  la clave `custom_field_surfaces` de su `manifest.json`, normalizada
 *           por `normalizeManifestKey()` -este mismo fichero- y servida por
 *           `GestorModulos::obtenerSuperficiesCamposPersonalizados()`.
 *
 * Las dos desembocan en `surfaces()`. No hay un segundo origen que mantener en
 * paralelo, que es el fallo que este plan existe para no repetir: hoy hay SEIS
 * sistemas de campos dinamicos en este CRM porque cada equipo escribio su
 * propia lista.
 *
 * ---------------------------------------------------------------------------
 * QUE LLEVA CADA ENTRADA, Y POR QUE ESO
 * ---------------------------------------------------------------------------
 * Nada esta aqui por simetria: cada clave la consume alguien hoy.
 *
 *   `entity_type`       la clave con la que `CustomFieldService` filtra
 *                       definiciones y valores. Es el identificador real.
 *   `label`             lo que se lee en el conmutador de la zona. Cuando
 *                       `DataPortRegistry` ya declara la etiqueta de esa tabla
 *                       se toma de alli, para no abrir un segundo catalogo de
 *                       nombres.
 *   `table`             de donde se leen los CAMPOS FIJOS, que es lo que evita
 *                       que alguien cree un `telefono_2` sin ver que `phone` ya
 *                       existe. Sin tabla no hay referencia en gris.
 *   `identity_column`   la columna con la que se identifica una fila. Es el
 *                       valor que acaba en `custom_field_values.entity_id`, y
 *                       tambien lo que permite marcar esa columna como
 *                       intocable en la tira de campos fijos. Hoy es `id` en
 *                       todas, pero estaba IMPLICITO en cada llamador
 *                       (`$client['id']`, `$prospect['id']`) y no declarado en
 *                       ningun sitio; un modulo con clave primaria distinta no
 *                       tenia como decirlo.
 *   `permission_module` +
 *   `permission`        el permiso que protege la superficie. Son DOS piezas
 *                       porque `tienePermiso()` recibe dos: modulo y clave. Los
 *                       campos de Clientes los gobierna
 *                       `crm_core/configuracion_campos.gestionar`; los de un
 *                       modulo de nomina, el permiso de ese modulo. Un permiso
 *                       unico para toda la zona no sabe distinguirlos.
 *   `storage`           donde viven los campos de esa superficie. Este plan
 *                       decidio NO fundir las dos persistencias -formularios es
 *                       esquema versionado con respuesta congelada; un campo de
 *                       entidad es valor vivo-, asi que la zona tiene que saber
 *                       cual esta gobernando o pintaria una consola EAV vacia
 *                       delante de un formulario.
 *   `renders_at`        los `id` de vista donde se rinden sus valores. Es la
 *                       respuesta a "¿donde va a aparecer este campo?", que es
 *                       la primera pregunta de quien lo crea, y en un modulo se
 *                       valida contra sus `views[]` declaradas: un id inventado
 *                       se rechaza en vez de pintar un destino que no existe.
 *   `origin` +
 *   `owner_module_slug` de que via entro. `owner_module_slug` es ademas la
 *                       columna con la que `deleteDefinitionsOwnedByModule()`
 *                       limpia al desinstalar.
 *   `definitions`       cuantas definiciones tiene hoy. Es el contador del
 *                       conmutador. NO decide si aparece: una superficie
 *                       declarada con cero campos se lista igual.
 *
 * ---------------------------------------------------------------------------
 * LO QUE SIGUE SIN TENER DUENO
 * ---------------------------------------------------------------------------
 * La ETIQUETA HUMANA de un campo fijo. En este repositorio no existe ningun
 * catalogo declarativo `columna => etiqueta` de los campos nativos de clientes
 * ni de prospectos; lo mas cercano son las cabeceras de
 * `CsvDataPortManager::exportClients()`, que emiten el nombre de columna crudo.
 * Asi que la referencia en gris ensena LA COLUMNA Y SU TIPO, que es verdad sin
 * inventar nada y es justo lo que evita la colision de claves.
 */
final class CustomFieldSurfaceRegistry
{
    /** Sus campos viven en `custom_field_definitions` + `custom_field_values`. */
    public const STORAGE_CUSTOM_FIELDS = 'custom_fields';

    /**
     * Sus campos viven en el `schema_json` versionado de `mod_form_versions`.
     * La zona los lista, pero NO los edita con la consola EAV: son otro almacen.
     */
    public const STORAGE_FORM_SCHEMA = 'form_schema';

    /** Patron de identificador, el mismo que usa `GestorModulos`. */
    private const PATRON_IDENTIFICADOR = '/^[a-z0-9_]+$/';

    /** Patron de clave de permiso, el mismo con el que se siembran las filas. */
    private const PATRON_CLAVE_PERMISO = '/^[a-z0-9_]+\.[a-z0-9_]+$/';

    /**
     * LAS SUPERFICIES DEL CORE. Declaradas, no derivadas.
     *
     * Por defecto Clientes, Prospectos y Formularios, que es lo que el usuario
     * fijo. Anadir Tareas o cualquier otra es anadir una entrada aqui -y sus
     * dos superficies de render-, no esperar a que alguien le cree un campo.
     */
    private const CORE_SURFACES = [
        'client' => [
            'label' => 'Clientes',
            'table' => 'clients',
            'identity_column' => 'id',
            'permission_module' => 'crm_core',
            'permission' => 'configuracion_campos.gestionar',
            'storage' => self::STORAGE_CUSTOM_FIELDS,
            'renders_at' => ['clientes'],
        ],
        'prospect' => [
            'label' => 'Prospectos',
            'table' => 'prospects',
            'identity_column' => 'id',
            'permission_module' => 'crm_core',
            'permission' => 'configuracion_campos.gestionar',
            'storage' => self::STORAGE_CUSTOM_FIELDS,
            'renders_at' => ['prospectos'],
        ],
        // Formularios entra por decision del usuario y con su permiso propio:
        // quien gestiona los campos de Clientes no es necesariamente quien
        // construye formularios publicos. Su almacen es OTRO -esquema
        // versionado-, y la zona lo dice en vez de fingir una consola EAV.
        'form' => [
            'label' => 'Formularios',
            'table' => 'mod_forms',
            'identity_column' => 'id',
            'permission_module' => 'formularios',
            'permission' => 'formularios_builder.gestionar',
            'storage' => self::STORAGE_FORM_SCHEMA,
            'renders_at' => ['formularios_submissions'],
        ],
    ];

    /**
     * Superficies que la zona puede gobernar: las del core mas las declaradas
     * por modulo.
     *
     * @param array<int,array<string,mixed>> $moduleSurfaces salida de
     *        `GestorModulos::obtenerSuperficiesCamposPersonalizados()`
     * @return array<int,array<string,mixed>>
     */
    public static function surfaces(PDO $pdo, array $moduleSurfaces = []): array
    {
        $counts = self::definitionCountsByEntityType($pdo);

        $surfaces = [];
        foreach (self::CORE_SURFACES as $entityType => $declared) {
            $surfaces[$entityType] = [
                'entity_type' => $entityType,
                'label' => self::coreSurfaceLabel((string) $declared['table'], (string) $declared['label']),
                'table' => (string) $declared['table'],
                'identity_column' => (string) $declared['identity_column'],
                'permission_module' => (string) $declared['permission_module'],
                'permission' => (string) $declared['permission'],
                'storage' => (string) $declared['storage'],
                'renders_at' => array_values((array) $declared['renders_at']),
                'origin' => 'core',
                'owner_module_slug' => 'crm_core',
                'definitions' => (int) ($counts[$entityType] ?? 0),
            ];
        }

        foreach ($moduleSurfaces as $declared) {
            if (!is_array($declared)) {
                continue;
            }
            $entityType = strtolower(trim((string) ($declared['entity_type'] ?? '')));
            if ($entityType === '' || isset($surfaces[$entityType])) {
                // Una superficie del core NO se puede pisar desde un manifiesto:
                // cambiaria la tabla o el permiso de Clientes desde fuera.
                continue;
            }
            $surfaces[$entityType] = [
                'entity_type' => $entityType,
                'label' => (string) ($declared['label'] ?? $entityType),
                'table' => (string) ($declared['table'] ?? ''),
                'identity_column' => (string) ($declared['identity_column'] ?? 'id'),
                'permission_module' => (string) ($declared['permission_module'] ?? ''),
                'permission' => (string) ($declared['permission'] ?? ''),
                'storage' => self::STORAGE_CUSTOM_FIELDS,
                'renders_at' => array_values((array) ($declared['renders_at'] ?? [])),
                'origin' => 'module',
                'owner_module_slug' => (string) ($declared['owner_module_slug'] ?? ''),
                'definitions' => (int) ($counts[$entityType] ?? 0),
            ];
        }

        return array_values($surfaces);
    }

    /**
     * @param array<int,array<string,mixed>> $moduleSurfaces
     * @return array<string,mixed>|null
     */
    public static function surface(PDO $pdo, string $entityType, array $moduleSurfaces = []): ?array
    {
        return self::surfaceFrom(self::surfaces($pdo, $moduleSurfaces), $entityType);
    }

    /**
     * La misma busqueda sobre una lista ya resuelta.
     *
     * La vista arma el registro UNA vez y luego resuelve superficie elegida y
     * respaldo sobre ese array. Sin esto cada pregunta repetia el `GROUP BY` de
     * `custom_field_definitions`, y la zona hacia cinco consultas donde bastan
     * dos.
     *
     * @param array<int,array<string,mixed>> $surfaces
     * @return array<string,mixed>|null
     */
    public static function surfaceFrom(array $surfaces, string $entityType): ?array
    {
        $entityType = strtolower(trim($entityType));
        foreach ($surfaces as $surface) {
            if ((string) ($surface['entity_type'] ?? '') === $entityType) {
                return $surface;
            }
        }

        return null;
    }

    /**
     * `entity_type` con el que abrir la zona, validado contra el registro.
     *
     * Sustituye al `<input type="hidden" value="client">` que cableaba la
     * consola. Cae a la primera superficie declarada -no a un literal- para que
     * un `entity_type` inventado por la URL no pinte una pantalla vacia sin
     * decir nada.
     *
     * @param array<int,array<string,mixed>> $moduleSurfaces
     */
    public static function resolveEntityType(PDO $pdo, string $requested, array $moduleSurfaces = []): string
    {
        return self::resolveEntityTypeFrom(self::surfaces($pdo, $moduleSurfaces), $requested);
    }

    /**
     * @param array<int,array<string,mixed>> $surfaces
     */
    public static function resolveEntityTypeFrom(array $surfaces, string $requested): string
    {
        if ($surfaces === []) {
            return '';
        }

        return self::surfaceFrom($surfaces, $requested) !== null
            ? strtolower(trim($requested))
            : (string) $surfaces[0]['entity_type'];
    }

    /**
     * ¿Puede este usuario GESTIONAR los campos de esta superficie?
     *
     * `$can` recibe modulo y clave de permiso y devuelve el veredicto; en la
     * aplicacion es `$gestor_modulos->tienePermiso(...)`. Se pasa como callable
     * y no como objeto a proposito: el registro no depende de `GestorModulos`
     * -que en contexto web sincroniza el arbol de modulos- y la prueba puede
     * ejercer el contrato con un doble.
     *
     * Con `$can` a null se devuelve `true`: es el caso de un render sin gestor
     * disponible, donde la puerta real la sigue poniendo el router. Fallar
     * cerrado ahi dejaria la zona en blanco sin que nadie lo haya denegado.
     *
     * @param array<string,mixed> $surface
     */
    public static function canManage(array $surface, ?callable $can): bool
    {
        if ($can === null) {
            return true;
        }
        $module = strtolower(trim((string) ($surface['permission_module'] ?? '')));
        $permission = strtolower(trim((string) ($surface['permission'] ?? '')));
        if ($module === '' || $permission === '') {
            return false;
        }

        return (bool) $can($module, $permission);
    }

    /**
     * Campos fijos de una superficie, leidos del esquema vivo.
     *
     * @return array<int,array{column:string,type:string,nullable:bool}>
     */
    public static function fixedFields(PDO $pdo, ?string $table): array
    {
        $table = strtolower(trim((string) $table));
        if ($table === '' || preg_match('/^[a-z0-9_]+$/', $table) !== 1) {
            return [];
        }

        try {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                // PRAGMA no admite parametro enlazado; la tabla ya paso el patron
                // `^[a-z0-9_]+$` de arriba, asi que no hay superficie de inyeccion.
                $rows = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $fields = [];
                foreach ($rows as $row) {
                    $column = strtolower(trim((string) ($row['name'] ?? '')));
                    if ($column === '') {
                        continue;
                    }
                    $fields[] = [
                        'column' => $column,
                        'type' => strtolower(trim((string) ($row['type'] ?? ''))),
                        'nullable' => (int) ($row['notnull'] ?? 0) === 0,
                    ];
                }

                return $fields;
            }

            $stmt = $pdo->prepare(
                'SELECT column_name, data_type, is_nullable
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = :table
                 ORDER BY ordinal_position ASC'
            );
            $stmt->execute([':table' => $table]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }

        $fields = [];
        foreach ($rows as $row) {
            $column = strtolower(trim((string) ($row['column_name'] ?? $row['COLUMN_NAME'] ?? '')));
            if ($column === '') {
                continue;
            }
            $fields[] = [
                'column' => $column,
                'type' => strtolower(trim((string) ($row['data_type'] ?? $row['DATA_TYPE'] ?? ''))),
                'nullable' => strtoupper(trim((string) ($row['is_nullable'] ?? $row['IS_NULLABLE'] ?? 'YES'))) === 'YES',
            ];
        }

        return $fields;
    }

    /**
     * `entity_type` que tienen definiciones y NO estan declarados en el registro.
     *
     * Existe para que la zona pueda DECIRLO en pantalla en vez de hacer
     * desaparecer los datos de alguien sin aviso: hasta el lote 1 esas entidades
     * se listaban por descubrimiento, y al cerrar la puerta dejan de verse. Sus
     * definiciones y sus valores siguen intactos en la base; lo que se pierde es
     * la consola, y se recupera declarando la superficie.
     *
     * @param array<int,array<string,mixed>> $moduleSurfaces
     * @return array<string,int> entity_type => numero de definiciones
     */
    public static function undeclaredEntityTypes(PDO $pdo, array $moduleSurfaces = []): array
    {
        return self::undeclaredEntityTypesFrom($pdo, self::surfaces($pdo, $moduleSurfaces));
    }

    /**
     * @param array<int,array<string,mixed>> $surfaces
     * @return array<string,int>
     */
    public static function undeclaredEntityTypesFrom(PDO $pdo, array $surfaces): array
    {
        $declared = [];
        foreach ($surfaces as $surface) {
            $declared[(string) ($surface['entity_type'] ?? '')] = true;
        }

        $orphans = [];
        foreach (self::definitionCountsByEntityType($pdo) as $entityType => $total) {
            if (isset($declared[$entityType])) {
                continue;
            }
            $orphans[$entityType] = (int) $total;
        }

        return $orphans;
    }

    /**
     * Superficies del core cuyos campos viven en `custom_field_definitions`.
     *
     * NO son todas las del core: `form` guarda su esquema en el `schema_json`
     * versionado de `mod_form_versions`, asi que una definicion EAV apuntada
     * ahi se escribiria en una tabla que el constructor de formularios no lee
     * -se crearia sin error y no se pintaria nunca-. Por eso el filtro es por
     * `storage` y no por "ser del core".
     *
     * @return array<int,string>
     */
    public static function coreEavEntityTypes(): array
    {
        $types = [];
        foreach (self::CORE_SURFACES as $entityType => $declared) {
            if ((string) $declared['storage'] === self::STORAGE_CUSTOM_FIELDS) {
                $types[] = (string) $entityType;
            }
        }

        return $types;
    }

    /**
     * `entity_type` a los que UN modulo puede dar de alta definiciones.
     *
     * Dos conjuntos, y ninguno mas:
     *
     *   1. Las superficies EAV del core -hoy `client` y `prospect`-. Un modulo
     *      que amplia la ficha del cliente es el caso REAL y ya en produccion:
     *      `modules/energia/db/migrations/mysql/20260731_000024_*.sql` siembra
     *      cuatro definiciones sobre `client` con INSERT crudo. Cerrarle la
     *      puerta al unico precedente vivo dejaria la clave sin uso y a el en
     *      el SQL a pelo, que es justo lo que esta fase viene a retirar.
     *   2. Las superficies que el PROPIO manifiesto declara en
     *      `custom_field_surfaces[]`.
     *
     * Queda fuera, y esa es la comprobacion que importa: la superficie de OTRO
     * modulo, `form` -otro almacen, ver `coreEavEntityTypes()`- y cualquier
     * `entity_type` que nadie ha declarado. El registro decide quien existe; el
     * manifiesto no puede inventarse una entidad editable por el camino.
     *
     * @param array<int,array<string,mixed>> $ownSurfaces superficies YA
     *        normalizadas del propio manifiesto
     * @return array<int,string>
     */
    public static function manifestEntityTypeWhitelist(array $ownSurfaces): array
    {
        $allowed = self::coreEavEntityTypes();
        foreach ($ownSurfaces as $surface) {
            if (!is_array($surface)) {
                continue;
            }
            $entityType = strtolower(trim((string) ($surface['entity_type'] ?? '')));
            if ($entityType !== '' && !in_array($entityType, $allowed, true)) {
                $allowed[] = $entityType;
            }
        }

        return $allowed;
    }

    /* =====================================================================
     * LA VIA DE ALTA DEL MODULO: `custom_field_surfaces` en el manifiesto.
     * ================================================================== */

    /**
     * Normaliza la clave `custom_field_surfaces` de un manifiesto.
     *
     * ES EL MISMO CODIGO QUE APLICAN LAS TRES PUERTAS -el cargador de modulos,
     * el validador de manifiestos y la prueba-, a proposito: un validador con
     * criterio propio aprueba manifiestos que la aplicacion rechaza, y eso es
     * peor que no validar.
     *
     * Y DEVUELVE LOS MOTIVOS. El resto de claves del manifiesto descartan en
     * silencio -una vista sin `permissions` desaparece, y con ella el modulo
     * entero, sin un solo registro de error-. Esa es la trampa documentada que
     * esta clave NO hereda: cada rechazo sale con su motivo para que el
     * cargador lo escriba en el log y el validador lo pinte en rojo.
     *
     * @param mixed $raw el valor crudo de `$manifest['custom_field_surfaces']`
     * @param array<string,bool>|array<int,string> $declaredViewIds ids de vista del manifiesto
     * @return array{surfaces:array<int,array<string,mixed>>,errors:array<int,string>}
     */
    public static function normalizeManifestKey(mixed $raw, string $ownerModuleSlug, array $declaredViewIds): array
    {
        $ownerModuleSlug = strtolower(trim($ownerModuleSlug));
        $viewIds = self::normalizeViewIdSet($declaredViewIds);

        if (!is_array($raw) || array_is_list($raw) === false) {
            return [
                'surfaces' => [],
                'errors' => ['`custom_field_surfaces` debe ser una lista de objetos.'],
            ];
        }
        if ($raw === []) {
            return [
                'surfaces' => [],
                'errors' => ['`custom_field_surfaces` esta declarada pero vacia: no aporta ninguna superficie.'],
            ];
        }

        $surfaces = [];
        $errors = [];
        $seen = [];
        foreach ($raw as $index => $entry) {
            if (!is_array($entry)) {
                $errors[] = "custom_field_surfaces[{$index}] debe ser un objeto.";
                continue;
            }
            $result = self::normalizeDeclaration($entry, $ownerModuleSlug, $viewIds);
            foreach ($result['errors'] as $error) {
                $errors[] = "custom_field_surfaces[{$index}] {$error}";
            }
            if ($result['surface'] === null) {
                continue;
            }
            $entityType = (string) $result['surface']['entity_type'];
            if (isset($seen[$entityType])) {
                $errors[] = "custom_field_surfaces[{$index}] repite `entity_type` `{$entityType}`; solo cuenta la primera.";
                continue;
            }
            $seen[$entityType] = true;
            $surfaces[] = $result['surface'];
        }

        return ['surfaces' => $surfaces, 'errors' => $errors];
    }

    /**
     * Una entrada declarada, con su motivo de rechazo si no vale.
     *
     * @param array<string,mixed> $entry
     * @param array<string,bool> $viewIds
     * @return array{surface:?array<string,mixed>,errors:array<int,string>}
     */
    public static function normalizeDeclaration(array $entry, string $ownerModuleSlug, array $viewIds): array
    {
        $errors = [];

        $entityType = strtolower(trim((string) ($entry['entity_type'] ?? '')));
        if (preg_match(self::PATRON_IDENTIFICADOR, $entityType) !== 1) {
            $errors[] = "`entity_type` invalido (`{$entityType}`): solo [a-z0-9_].";
        } elseif (isset(self::CORE_SURFACES[$entityType])) {
            // Dejarlo pasar permitiria cambiar desde un manifiesto la tabla o el
            // permiso de Clientes. El registro del core manda.
            $errors[] = "`entity_type` `{$entityType}` ya es una superficie del core y no se puede redeclarar.";
        }

        $label = trim((string) ($entry['label'] ?? ''));
        if ($label === '') {
            $errors[] = '`label` es obligatorio: es lo que se lee en el conmutador de la zona.';
        }

        $table = strtolower(trim((string) ($entry['table'] ?? '')));
        if (preg_match(self::PATRON_IDENTIFICADOR, $table) !== 1) {
            $errors[] = "`table` invalida (`{$table}`): sin ella la zona no puede listar los campos fijos de la superficie.";
        }

        $identityColumn = strtolower(trim((string) ($entry['identity_column'] ?? 'id')));
        if ($identityColumn === '') {
            $identityColumn = 'id';
        }
        if (preg_match(self::PATRON_IDENTIFICADOR, $identityColumn) !== 1) {
            $errors[] = "`identity_column` invalida (`{$identityColumn}`).";
        }

        $permission = strtolower(trim((string) ($entry['permission'] ?? '')));
        if (preg_match(self::PATRON_CLAVE_PERMISO, $permission) !== 1) {
            $errors[] = "`permission` invalido (`{$permission}`): el formato es `vista.accion`, sin guiones ni mayusculas.";
        } else {
            // `obtenerPermissionKeysDeManifest()` solo siembra filas para los
            // permisos derivados de `views[]`. Una clave fuera de ese conjunto
            // NUNCA recibe fila y queda denegada para siempre salvo para el
            // grupo administrador: la superficie seria invisible sin motivo.
            $permissionView = (string) strstr($permission, '.', true);
            if ($viewIds !== [] && !isset($viewIds[$permissionView])) {
                $errors[] = "`permission` `{$permission}` no pertenece a ninguna `views[].id` declarada;"
                    . ' esa clave no recibe fila de permisos y quedaria denegada siempre.';
            }
        }

        $rendersAtRaw = $entry['renders_at'] ?? null;
        $rendersAt = [];
        if (!is_array($rendersAtRaw) || $rendersAtRaw === []) {
            $errors[] = '`renders_at` debe ser una lista no vacia de `views[].id`: es donde se rinden los valores.';
        } else {
            foreach ($rendersAtRaw as $renderIndex => $renderView) {
                $renderView = strtolower(trim((string) $renderView));
                if (preg_match(self::PATRON_IDENTIFICADOR, $renderView) !== 1) {
                    $errors[] = "`renders_at[{$renderIndex}]` invalido (`{$renderView}`).";
                    continue;
                }
                if ($viewIds !== [] && !isset($viewIds[$renderView])) {
                    $errors[] = "`renders_at[{$renderIndex}]` apunta a `{$renderView}`, que no es una `views[].id` declarada.";
                    continue;
                }
                $rendersAt[] = $renderView;
            }
            if ($rendersAt === []) {
                $errors[] = '`renders_at` no deja ninguna vista valida.';
            }
        }

        if ($errors !== []) {
            return ['surface' => null, 'errors' => $errors];
        }

        return [
            'surface' => [
                'entity_type' => $entityType,
                'label' => $label,
                'table' => $table,
                'identity_column' => $identityColumn,
                'permission_module' => $ownerModuleSlug,
                'permission' => $permission,
                'storage' => self::STORAGE_CUSTOM_FIELDS,
                'renders_at' => $rendersAt,
                'origin' => 'module',
                'owner_module_slug' => $ownerModuleSlug,
            ],
            'errors' => [],
        ];
    }

    /**
     * @param array<string,bool>|array<int,string> $declaredViewIds
     * @return array<string,bool>
     */
    private static function normalizeViewIdSet(array $declaredViewIds): array
    {
        $viewIds = [];
        foreach ($declaredViewIds as $key => $value) {
            $candidate = is_string($key) ? $key : (is_string($value) ? $value : '');
            $candidate = strtolower(trim($candidate));
            if ($candidate === '') {
                continue;
            }
            $viewIds[$candidate] = true;
        }

        return $viewIds;
    }

    /**
     * @return array<string,int> entity_type => numero de definiciones
     */
    private static function definitionCountsByEntityType(PDO $pdo): array
    {
        try {
            $rows = $pdo->query(
                'SELECT entity_type, COUNT(*) AS total FROM custom_field_definitions GROUP BY entity_type'
            )->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            // Sin la migracion 20260428_000027 no hay tabla. La zona sigue
            // sirviendo las superficies declaradas -que es justo la ventaja de
            // no derivarlas de los datos- y la vista ya avisa del fallo de carga.
            return [];
        }

        $counts = [];
        foreach ($rows as $row) {
            $entityType = strtolower(trim((string) ($row['entity_type'] ?? '')));
            if ($entityType === '') {
                continue;
            }
            $counts[$entityType] = (int) ($row['total'] ?? 0);
        }

        return $counts;
    }

    private static function coreSurfaceLabel(string $table, string $fallback): string
    {
        $entity = DataPortRegistry::entity($table);
        $label = is_array($entity) ? trim((string) ($entity['label'] ?? '')) : '';

        return $label !== '' ? $label : $fallback;
    }
}
