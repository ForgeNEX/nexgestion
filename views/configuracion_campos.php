<?php

declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../src/CustomFields/CustomFieldService.php';
require_once __DIR__ . '/../src/CustomFields/CustomFieldSurfaceRegistry.php';
require_once __DIR__ . '/partials/config_ui.php';

use App\CustomFields\CustomFieldService;
use App\CustomFields\CustomFieldSurfaceRegistry;

/*
 * LA ZONA DE CAMPOS. Un sitio donde se disenan los campos de TODO.
 *
 * Antes esta vista era la consola de UNA entidad: `entity_type` viajaba en un
 * `<input type="hidden" value="client">` y el titulo decia "Entidad clientes".
 * Ahora la entidad se ELIGE, y las que se pueden elegir las DECLARA
 * `CustomFieldSurfaceRegistry`: una superficie aparece porque esta en el
 * registro, no porque tenga datos. Esta vista no anade ni quita a esa lista.
 *
 * Lo que NO cambia, y es deliberado: la ruta sigue siendo
 * `router.php?view=configuracion_campos&action=save|delete`, y el POST sigue
 * llevando exactamente los mismos nombres que lee
 * `actions/configuracion_campos/save.php`. `entity_type` sigue siendo un
 * `<input type="hidden">` dentro de cada formulario; lo que cambia es que su
 * valor ya no es el literal `client` sino la superficie elegida.
 *
 * `from` y `entity_type` viajan tambien en la QUERY de la accion. Sin eso, al
 * volver a incluirse la vista tras un POST se perdia la superficie -y ya se
 * perdia el destino HTMX: guardar desde Clientes dejaba los formularios
 * apuntando a `#config-seccion`, que en ese contexto no existe-.
 */

$customFieldsSource = strtolower(trim((string) ($_GET['from'] ?? $_POST['from'] ?? '')));
if ($customFieldsSource !== '' && preg_match('/^[a-z_]+$/', $customFieldsSource) !== 1) {
    $customFieldsSource = '';
}
$customFieldsHxTarget = $customFieldsSource === 'clientes' || $customFieldsSource === 'prospectos' || $customFieldsSource === 'formularios'
    ? '#main-content'
    : '#config-seccion';

$custom_fields_action_ok = null;
$custom_fields_action_error = null;
if (isset($custom_fields_action_result) && is_array($custom_fields_action_result)) {
    $custom_fields_action_ok = (bool) ($custom_fields_action_result['ok'] ?? false);
    $custom_fields_action_error = $custom_fields_action_result['error'] ?? null;
}

/*
 * LAS DOS VIAS DE ALTA, LEIDAS AQUI COMO UNA SOLA LISTA.
 *
 * Las superficies del core las declara `CustomFieldSurfaceRegistry`; las de
 * modulo llegan de su `manifest.json` a traves del gestor. La vista no decide
 * quien aparece: solo junta las dos vias y pinta lo que el registro devuelve.
 *
 * El gestor puede no estar disponible -esta vista se rinde tambien fuera del
 * router, en la prueba de recorrido-. En ese caso quedan las del core, que es
 * exactamente lo que habia antes de que existiera la via de modulo.
 */
$customFieldsModuleSurfaces = [];
$customFieldsPermissionChecker = null;
if (isset($gestor_modulos) && is_object($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
    $customFieldsGroupId = isset($current_group_id) ? (int) $current_group_id : null;
    $customFieldsPermissionChecker = static function (string $moduleSlug, string $permissionKey) use ($gestor_modulos, $customFieldsGroupId): bool {
        return (bool) $gestor_modulos->tienePermiso($moduleSlug, $permissionKey, $customFieldsGroupId);
    };
    if (method_exists($gestor_modulos, 'obtenerSuperficiesCamposPersonalizados')) {
        try {
            $customFieldsModuleSurfaces = $gestor_modulos->obtenerSuperficiesCamposPersonalizados($customFieldsGroupId);
        } catch (Throwable $e) {
            $customFieldsModuleSurfaces = [];
        }
    }
}

$customFieldsSurfaces = [];
$customFieldsEntityType = '';
$customFieldsSurface = null;
$customFieldsUndeclared = [];
$definitions = [];
$customFieldsSections = [];
$customFieldsGrouped = [];
try {
    // El registro se arma UNA vez y todo lo demas se resuelve sobre ese array:
    // preguntarlo tres veces repetiria el `GROUP BY` de las definiciones.
    $customFieldsSurfaces = CustomFieldSurfaceRegistry::surfaces($pdo, $customFieldsModuleSurfaces);
    $customFieldsEntityType = CustomFieldSurfaceRegistry::resolveEntityTypeFrom(
        $customFieldsSurfaces,
        (string) ($_POST['entity_type'] ?? $_GET['entity_type'] ?? '')
    );
    $customFieldsSurface = $customFieldsEntityType !== ''
        ? CustomFieldSurfaceRegistry::surfaceFrom($customFieldsSurfaces, $customFieldsEntityType)
        : null;
    $customFieldsUndeclared = CustomFieldSurfaceRegistry::undeclaredEntityTypesFrom($pdo, $customFieldsSurfaces);
    if ($customFieldsEntityType !== '') {
        $definitions = CustomFieldService::getDefinitions($pdo, $customFieldsEntityType, false);
        /*
         * LAS SECCIONES: UNA CONSULTA MAS, NO UNA POR SECCION.
         *
         * `getSections()` trae las DECLARADAS -etiqueta y orden- y la agrupacion
         * es una funcion pura sobre las definiciones que ya estan en memoria. Una
         * seccion sin fila declarada se pinta igual, con la etiqueta derivada de
         * su clave: la tabla es metadato, no el registro de existencia.
         */
        $customFieldsSections = CustomFieldService::getSections($pdo, $customFieldsEntityType);
        $customFieldsGrouped = CustomFieldService::groupBySection($definitions, $customFieldsSections, true);
    }
} catch (Throwable $e) {
    $custom_fields_action_error = 'No se pudieron cargar los campos personalizados (falta migración 20260428_000027 o hubo error de DB).';
}

/*
 * EL PERMISO LO DECIDE LA SUPERFICIE, NO LA ZONA.
 *
 * Clientes y Prospectos declaran `crm_core/configuracion_campos.gestionar`, que
 * es el permiso que gateaba la zona entera hasta ahora: para ellos no cambia
 * nada. Formularios declara el suyo, y un modulo el de su propia vista. Sin
 * comprobador disponible se conserva el comportamiento anterior -la puerta real
 * la sigue poniendo el router en el POST-.
 */
$customFieldsCanManage = is_array($customFieldsSurface)
    && CustomFieldSurfaceRegistry::canManage($customFieldsSurface, $customFieldsPermissionChecker);
$customFieldsStorage = (string) ($customFieldsSurface['storage'] ?? CustomFieldSurfaceRegistry::STORAGE_CUSTOM_FIELDS);
$customFieldsIsEavSurface = $customFieldsStorage === CustomFieldSurfaceRegistry::STORAGE_CUSTOM_FIELDS;

$customFieldsFixed = [];
try {
    $customFieldsFixed = CustomFieldSurfaceRegistry::fixedFields($pdo, $customFieldsSurface['table'] ?? null);
} catch (Throwable $e) {
    $customFieldsFixed = [];
}

/** Claves fijas de la superficie: sirven para avisar de una colisión antes de crearla. */
$customFieldsFixedKeys = [];
foreach ($customFieldsFixed as $customFieldsFixedRow) {
    $customFieldsFixedKeys[(string) $customFieldsFixedRow['column']] = true;
}

// La lista la sirve el servicio, que es quien la aplica: copiada aqui, un tipo
// nuevo en `SUPPORTED_TYPES` no aparecia en el desplegable y uno retirado se
// seguia ofreciendo, degradandose a `text` sin decirlo.
$fieldTypeOptions = CustomFieldService::supportedTypes();

/*
 * EL TEXTO DE LA VALIDACION, UNA SOLA VEZ.
 *
 * Lo escriben tres sitios de esta vista -alta, edicion y el resumen-. Un solo
 * texto evita que uno de los tres se quede diciendo lo que ya no es verdad, que
 * es como empiezan los seis vocabularios que este plan viene a deshacer.
 */
$customFieldsValidationHelp = 'Objeto JSON con las reglas del campo. `text`, `textarea`, `email`, `tel` y `url` admiten '
    . '`min_length`, `max_length` y `pattern`; `number` e `integer` admiten `min` y `max`. El resto de tipos no admite '
    . 'ninguna y una regla sobre ellos se rechaza con su motivo, en vez de aceptarse y no hacer nada. Vacío = sin reglas, '
    . 'que es como quedaron todos los campos que ya existían.';

/** Claves de seccion que ya se usan: alimentan la lista de sugerencias del alta. */
$customFieldsSectionKeys = [];
foreach ($customFieldsGrouped as $customFieldsGroupRow) {
    $customFieldsSectionKeys[(string) $customFieldsGroupRow['section_key']] = (string) $customFieldsGroupRow['label'];
}
if (!isset($customFieldsSectionKeys[CustomFieldService::DEFAULT_SECTION_KEY])) {
    $customFieldsSectionKeys[CustomFieldService::DEFAULT_SECTION_KEY] = CustomFieldService::DEFAULT_SECTION_LABEL;
}
$definitionsTotal = count($definitions);
$activeDefinitionsTotal = count(array_filter($definitions, static fn (array $def): bool => !empty($def['is_active'])));
$requiredDefinitionsTotal = count(array_filter($definitions, static fn (array $def): bool => !empty($def['is_required'])));
$customFieldsSurfaceLabel = (string) ($customFieldsSurface['label'] ?? $customFieldsEntityType);

/** Query de la acción: conserva superficie y procedencia a través del POST. */
$customFieldsActionUrl = static function (string $action) use ($customFieldsEntityType, $customFieldsSource): string {
    $query = ['view' => 'configuracion_campos', 'action' => $action, 'entity_type' => $customFieldsEntityType];
    if ($customFieldsSource !== '') {
        $query['from'] = $customFieldsSource;
    }

    return 'router.php?' . http_build_query($query);
};

$moduleHeroTitle = 'CAMPOS PERSONALIZADOS';
$moduleHeroDescription = 'Elige la superficie y define su estructura adicional sin tocar el core del formulario ni saturar el layout operativo.';
$moduleHeroActionsHtml = '';
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
?>

<div class="mt-4 space-y-6">

    <div class="bg-surface border border-secondary/10 rounded-[1.75rem] p-6 space-y-4 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">
        <div class="flex items-center gap-2">
            <h3 class="text-xl font-display font-bold text-primary uppercase">Superficie</h3>
            <?php echo crm_config_ui_tooltip('Una superficie es cada sitio del CRM donde se pueden añadir campos propios. Clientes, Prospectos y Formularios vienen de serie, y un módulo puede aportar la suya al instalarse. Aparece aquí aunque todavía no tenga ningún campo.'); ?>
        </div>

        <?php if ($customFieldsSurfaces === []): ?>
            <p class="label-mono text-[10px] text-secondary">No hay superficies con campos disponibles.</p>
        <?php else: ?>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($customFieldsSurfaces as $surface): ?>
                    <?php
                    $surfaceEntityType = (string) $surface['entity_type'];
                    $surfaceIsActive = $surfaceEntityType === $customFieldsEntityType;
                    $surfaceQuery = ['view' => 'configuracion_campos', 'entity_type' => $surfaceEntityType];
                    if ($customFieldsSource !== '') {
                        $surfaceQuery['from'] = $customFieldsSource;
                    }
                    $surfacePushQuery = $customFieldsHxTarget === '#main-content'
                        ? ['view' => 'configuracion_campos', 'entity_type' => $surfaceEntityType]
                        : ['view' => 'configuracion', 'section' => 'configuracion_campos', 'entity_type' => $surfaceEntityType];
                    ?>
                    <button
                        type="button"
                        data-custom-field-surface="<?php echo s($surfaceEntityType); ?>"
                        hx-get="<?php echo s('router.php?' . http_build_query($surfaceQuery)); ?>"
                        hx-target="<?php echo s($customFieldsHxTarget); ?>"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s('admin.php?' . http_build_query($surfacePushQuery)); ?>"
                        <?php echo ui_selected_attribute($surfaceIsActive, 'current'); ?>
                        class="<?php echo ui_button_classes('secondary', 'md'); ?> <?php echo ui_selectable_classes('chip'); ?>"
                    >
                        <span><?php echo s((string) $surface['label']); ?></span>
                        <?php if (($surface['storage'] ?? '') === CustomFieldSurfaceRegistry::STORAGE_CUSTOM_FIELDS): ?>
                            <span class="<?php echo ui_badge_skin_classes('neutral'); ?> rounded-full px-2 py-0.5 label-mono text-[9px]"><?php echo (int) $surface['definitions']; ?></span>
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (is_array($customFieldsSurface)): ?>
            <?php
            /*
             * LO QUE EL REGISTRO DECLARA DE ESTA SUPERFICIE, a la vista.
             *
             * No es adorno: es lo que responde las tres preguntas de quien va a
             * crear un campo aqui -contra que tabla escribe, quien puede
             * hacerlo, y donde va a aparecer el valor-. Se muestra el
             * identificador crudo y no una etiqueta inventada, por el mismo
             * motivo que los campos fijos: no existe catalogo de etiquetas y
             * fabricar uno seria abrir otro origen.
             */
            $customFieldsRendersAt = array_values(array_filter(array_map(
                static fn ($view): string => trim((string) $view),
                (array) ($customFieldsSurface['renders_at'] ?? [])
            )));
            ?>
            <dl class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                <div>
                    <dt class="label-mono text-[9px] text-secondary/70 uppercase">Tabla · identidad</dt>
                    <dd class="label-mono text-[10px] text-primary">
                        <?php echo s((string) ($customFieldsSurface['table'] ?? '—')); ?>.<?php echo s((string) ($customFieldsSurface['identity_column'] ?? 'id')); ?>
                    </dd>
                </div>
                <div>
                    <dt class="label-mono text-[9px] text-secondary/70 uppercase">Permiso</dt>
                    <dd class="label-mono text-[10px] text-primary">
                        <?php echo s((string) ($customFieldsSurface['permission_module'] ?? '')); ?>/<?php echo s((string) ($customFieldsSurface['permission'] ?? '')); ?>
                    </dd>
                </div>
                <div>
                    <dt class="label-mono text-[9px] text-secondary/70 uppercase">Se rinde en</dt>
                    <dd class="label-mono text-[10px] text-primary">
                        <?php echo $customFieldsRendersAt === [] ? '—' : s(implode(' · ', $customFieldsRendersAt)); ?>
                    </dd>
                </div>
                <div>
                    <dt class="label-mono text-[9px] text-secondary/70 uppercase">Declarada por</dt>
                    <dd class="label-mono text-[10px] text-primary">
                        <?php echo ($customFieldsSurface['origin'] ?? '') === 'core' ? 'el core' : s((string) ($customFieldsSurface['owner_module_slug'] ?? 'módulo')); ?>
                    </dd>
                </div>
            </dl>
        <?php endif; ?>

        <?php if ($customFieldsUndeclared !== []): ?>
            <?php
            /*
             * LOS DATOS QUE YA NO SE VEN, DICHOS CON SU CIFRA.
             *
             * Hasta el lote 1 la zona listaba toda entidad con definiciones. Al
             * pasar a adhesion por contrato esas entidades dejan de aparecer, y
             * hacerlo en silencio seria hacer desaparecer datos de la pantalla
             * de alguien. Las definiciones y sus valores siguen intactos: lo que
             * falta es la declaracion.
             */
            $customFieldsUndeclaredTotal = array_sum($customFieldsUndeclared);
            $customFieldsUndeclaredList = [];
            foreach ($customFieldsUndeclared as $undeclaredType => $undeclaredCount) {
                $customFieldsUndeclaredList[] = $undeclaredType . ' (' . (int) $undeclaredCount . ')';
            }
            ?>
            <p class="<?php echo ui_field_help_classes(); ?> text-amber-700">
                Hay <?php echo (int) $customFieldsUndeclaredTotal; ?> definición(es) en
                <?php echo (int) count($customFieldsUndeclared); ?> entidad(es) que NO están declaradas como superficie
                y por eso no se gobiernan aquí: <?php echo s(implode(', ', $customFieldsUndeclaredList)); ?>.
                Sus datos siguen intactos; para volver a verlas hay que declararlas en el registro del core o en el
                `manifest.json` del módulo que las creó.
            </p>
        <?php endif; ?>
    </div>

    <?php if (!$customFieldsIsEavSurface): ?>
        <?php
        /*
         * UNA SUPERFICIE CON OTRO ALMACEN, DICHA COMO ES.
         *
         * Este plan decidio no fundir las dos persistencias: un formulario
         * publico es esquema VERSIONADO con la respuesta congelada junto a su
         * `schema_snapshot_json`, y un campo de entidad es un valor VIVO que se
         * actualiza. Pintar aqui la consola EAV para Formularios ensenaria una
         * lista siempre vacia y un boton que escribe donde nadie lee. Asi que la
         * zona la lista -es una superficie declarada, con su permiso propio- y
         * manda al sitio donde hoy se editan de verdad sus campos.
         */
        ?>
        <div class="bg-surface border border-secondary/10 rounded-[1.75rem] p-6 space-y-4 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">
            <div class="flex items-center gap-2">
                <h3 class="text-xl font-display font-bold text-primary uppercase">Otro almacén · <?php echo s($customFieldsSurfaceLabel); ?></h3>
                <?php echo crm_config_ui_tooltip('Los campos de un formulario se guardan con el propio formulario, no en el catálogo común, y es a propósito: una respuesta enviada hace seis meses tiene que seguir viéndose tal y como se envió, aunque el formulario haya cambiado.'); ?>
            </div>
            <p class="<?php echo ui_field_help_classes(); ?>">
                Sus campos se diseñan por formulario y quedan congelados con cada respuesta, así que no se gobiernan
                con la consola de campos de entidad. El constructor sigue siendo su sitio hasta que el diseñador
                visual lo hospede.
            </p>
            <?php if ($customFieldsCanManage): ?>
                <div>
                    <a href="admin.php?view=formularios_manage" class="<?php echo ui_button_classes('primary', 'md'); ?>">Ir a Formularios</a>
                </div>
            <?php else: ?>
                <p class="<?php echo ui_field_help_classes(); ?>">
                    No tienes el permiso que protege esta superficie
                    (<?php echo s((string) ($customFieldsSurface['permission_module'] ?? '')); ?>/<?php echo s((string) ($customFieldsSurface['permission'] ?? '')); ?>).
                </p>
            <?php endif; ?>
        </div>
    <?php else: ?>

    <?php
    /*
     * ------------------------------------------------------------------
     * EL ORDEN DE LA ZONA, DEL REVES DE COMO ESTABA
     * ------------------------------------------------------------------
     * Hasta aqui la pantalla ponia PRIMERO el formulario de alta -siempre
     * desplegado, con tres areas de JSON crudo- y dejaba la lista de campos
     * existentes al final, en gris y en cuerpo 10. Lo que importa -lo que ya
     * hay- se leia como pie de pagina, y lo que se usa de vez en cuando
     * ocupaba la pantalla entera.
     *
     * Ahora la LISTA es el contenido, el alta vive detras de un boton y de un
     * modal -el mismo contrato `core-pines-modal` que ya usan el selector de
     * medios y los dos dialogos de gastos-, y la edicion de un campo entra por
     * esa misma superficie en vez de por un formulario desplegado por fila.
     *
     * LO QUE NO CAMBIA, Y ES DELIBERADO: la ruta sigue siendo
     * `router.php?view=configuracion_campos&action=save|delete`, y el POST
     * sigue llevando `field_key`, `label`, `field_type`, `is_required`,
     * `is_active`, `sort_order`, `options_json`, `settings_json`,
     * `section_key` y `validation_json` con esos nombres exactos. Los
     * controles nuevos no son un contrato nuevo: COMPONEN el mismo JSON que
     * antes se tecleaba a mano, y el JSON crudo sigue ahi, en «Avanzado»,
     * como via de escape para quien ya lo usaba.
     */

    /*
     * EL ORDEN DEL CAMPO NUEVO SE CALCULA, NO SE TECLEA. Va al final, que es
     * lo unico que un usuario espera al anadir. Reordenar es otra accion y
     * vive en la lista, donde se ve el resultado.
     */
    $customFieldsNextOrder = 100;
    foreach ($definitions as $customFieldsOrderRow) {
        $customFieldsNextOrder = max($customFieldsNextOrder, (int) ($customFieldsOrderRow['sort_order'] ?? 100));
    }
    $customFieldsNextOrder += 10;

    /*
     * QUE ADMITE CADA TIPO: UNA SOLA FUENTE, LA DEL SERVICIO.
     *
     * `validationRulesForType()` es la MISMA funcion que
     * `normalizeValidationForStorage()` consulta al guardar, y `optionTypes()`
     * la misma constante que usa el normalizador de manifiestos. Copiar aqui
     * las dos listas habria dado una pantalla que ofrece una regla que el
     * servidor rechaza -o que esconde una que si admite-, que es justo el
     * defecto que el texto de ayuda de esta vista ya evitaba escribiendose una
     * sola vez.
     */
    $customFieldsRulesByType = [];
    foreach ($fieldTypeOptions as $customFieldsTypeOpt) {
        $customFieldsRulesByType[$customFieldsTypeOpt] = CustomFieldService::validationRulesForType($customFieldsTypeOpt);
    }
    $customFieldsOptionTypes = CustomFieldService::optionTypes();

    /** Secciones ofrecidas en el desplegable: las que ya existen, mas `general`. */
    $customFieldsSectionChoices = [];
    foreach ($customFieldsSectionKeys as $customFieldsChoiceKey => $customFieldsChoiceLabel) {
        $customFieldsSectionChoices[] = [
            'key' => (string) $customFieldsChoiceKey,
            'label' => (string) $customFieldsChoiceLabel,
        ];
    }

    /*
     * UN GUARDADO QUE FALLA NO PIERDE LO ESCRITO.
     *
     * El POST vuelve a incluir esta vista, asi que sin esto el modal se
     * rendiria cerrado y vacio y el usuario tendria que volver a componer el
     * campo entero para leer el motivo del rechazo. Con esto, la superficie se
     * reabre con lo que se envio y el error arriba. El servidor sigue siendo
     * la autoridad: aqui no se valida nada, solo se conserva.
     */
    $customFieldsReopen = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST'
        && strtolower(trim((string) ($_GET['action'] ?? ''))) === 'save'
        && is_string($custom_fields_action_error)
        && trim($custom_fields_action_error) !== '';

    $customFieldsSeed = [
        'id' => 0,
        'owner_module_slug' => 'crm_core',
        'field_key' => '',
        'label' => '',
        'field_type' => 'text',
        'is_required' => false,
        'is_active' => true,
        'sort_order' => $customFieldsNextOrder,
        'section_key' => CustomFieldService::DEFAULT_SECTION_KEY,
        'options_json' => '',
        'settings_json' => '',
        'validation_json' => '',
    ];
    if ($customFieldsReopen) {
        $customFieldsSeed = [
            'id' => (int) ($_POST['id'] ?? 0),
            'owner_module_slug' => (string) ($_POST['owner_module_slug'] ?? 'crm_core'),
            'field_key' => (string) ($_POST['field_key'] ?? ''),
            'label' => (string) ($_POST['label'] ?? ''),
            'field_type' => (string) ($_POST['field_type'] ?? 'text'),
            'is_required' => isset($_POST['is_required']),
            'is_active' => isset($_POST['is_active']),
            'sort_order' => (int) ($_POST['sort_order'] ?? $customFieldsNextOrder),
            'section_key' => (string) ($_POST['section_key'] ?? CustomFieldService::DEFAULT_SECTION_KEY),
            'options_json' => (string) ($_POST['options_json'] ?? ''),
            'settings_json' => (string) ($_POST['settings_json'] ?? ''),
            'validation_json' => (string) ($_POST['validation_json'] ?? ''),
        ];
    }

    /** Un solo codificador: mismas banderas en los cinco sitios que bajan JSON al atributo. */
    $customFieldsJson = static function ($value): string {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };
    ?>

    <?php
    /*
     * LA RAIZ DE ALPINE ES ESTE ENVOLTORIO, y el modal vive DENTRO.
     *
     * `CorePines.openModal()` MUEVE la raiz del modal a `document.body` al
     * abrirlo (`portalModalRoot`) y la devuelve a su sitio al cerrarlo. Alpine
     * 3.14 no destruye un nodo que se quita y se vuelve a poner en el mismo
     * lote de mutaciones -`for (let o of removidos) anadidos.has(o) || ...`-,
     * y el ambito de cada directiva se capturo al inicializar, asi que el
     * `x-model` del modal sigue apuntando a este `x-data` desde el `body`.
     *
     * Todo el estado es LOCAL: ni un escuchador de `document` ni de `window`.
     * Tras un intercambio de HTMX este nodo se rinde de nuevo y Alpine lo
     * inicializa otra vez desde cero, que es lo que hace el reinicio seguro.
     */
    ?>
    <div
        class="space-y-6"
        x-data='{
            modo: "alta",
            claveTocada: false,
            proximoOrden: <?php echo (int) $customFieldsNextOrder; ?>,
            tiposConOpciones: <?php echo s($customFieldsJson($customFieldsOptionTypes)); ?>,
            reglasPorTipo: <?php echo s($customFieldsJson($customFieldsRulesByType)); ?>,
            seccionesConocidas: <?php echo s($customFieldsJson($customFieldsSectionChoices)); ?>,
            seccionPorDefecto: <?php echo s($customFieldsJson(CustomFieldService::DEFAULT_SECTION_KEY)); ?>,
            seccionElegida: <?php echo s($customFieldsJson(CustomFieldService::DEFAULT_SECTION_KEY)); ?>,
            nuevaOpcion: "",
            opciones: [],
            reglas: { min_length: "", max_length: "", pattern: "", min: "", max: "" },
            ajustePlaceholder: "",
            campo: <?php echo s($customFieldsJson($customFieldsSeed)); ?>,

            init() {
                this.modo = this.campo.id > 0 ? "editar" : "alta";
                this.claveTocada = this.modo === "editar";
                this.refrescaDesdeCrudo();
                this.eligeSeccion();
                <?php if ($customFieldsReopen): ?>this.$nextTick(() => this.abre());<?php endif; ?>
            },

            abre() {
                const raiz = this.$refs.modalCampo;
                if (!raiz) { return; }
                if (window.CorePines && typeof window.CorePines.openModal === "function") {
                    window.CorePines.openModal(raiz, { initialFocus: "[data-campo-etiqueta]" });
                    return;
                }
                raiz.hidden = false;
                raiz.setAttribute("aria-hidden", "false");
                raiz.classList.add("is-open");
            },

            abrirAlta() {
                this.modo = "alta";
                this.claveTocada = false;
                this.campo = {
                    id: 0,
                    owner_module_slug: "crm_core",
                    field_key: "",
                    label: "",
                    field_type: "text",
                    is_required: false,
                    is_active: true,
                    sort_order: this.proximoOrden,
                    section_key: this.seccionPorDefecto,
                    options_json: "",
                    settings_json: "",
                    validation_json: ""
                };
                this.nuevaOpcion = "";
                this.refrescaDesdeCrudo();
                this.eligeSeccion();
                this.abre();
            },

            abrirEdicion(datos) {
                this.modo = "editar";
                this.claveTocada = true;
                this.campo = Object.assign({}, this.campo, datos);
                this.nuevaOpcion = "";
                this.refrescaDesdeCrudo();
                this.eligeSeccion();
                this.abre();
            },

            refrescaDesdeCrudo() {
                this.listaDesdeCrudo();
                this.reglasDesdeCrudo();
                this.ajustesDesdeCrudo();
            },

            /* --- la clave se deriva de la etiqueta, y deja de derivarse en cuanto alguien la toca --- */
            aClave(texto) {
                return String(texto == null ? "" : texto)
                    .normalize("NFD").replace(/[\u0300-\u036f]/g, "")
                    .toLowerCase().replace(/[^a-z0-9]+/g, "_")
                    .replace(/^_+/, "").replace(/_+$/, "").slice(0, 60);
            },
            saneaClave(texto) {
                return String(texto == null ? "" : texto)
                    .normalize("NFD").replace(/[\u0300-\u036f]/g, "")
                    .toLowerCase().replace(/[^a-z0-9_]+/g, "_").slice(0, 60);
            },
            derivaClave() {
                if (this.modo !== "alta" || this.claveTocada) { return; }
                this.campo.field_key = this.aClave(this.campo.label);
            },

            /* --- opciones: una lista, no un array JSON tecleado --- */
            usaOpciones() { return this.tiposConOpciones.indexOf(this.campo.field_type) !== -1; },
            listaDesdeCrudo() {
                const crudo = String(this.campo.options_json || "").trim();
                if (crudo === "") { this.opciones = []; return; }
                try {
                    const leido = JSON.parse(crudo);
                    this.opciones = Array.isArray(leido) ? leido.map((x) => String(x)) : [];
                } catch (e) { this.opciones = []; }
            },
            vuelcaLista() {
                this.campo.options_json = this.opciones.length ? JSON.stringify(this.opciones) : "";
            },
            anadeOpcion() {
                const valor = String(this.nuevaOpcion || "").trim();
                if (valor === "" || this.opciones.indexOf(valor) !== -1) { return; }
                this.opciones.push(valor);
                this.nuevaOpcion = "";
                this.vuelcaLista();
            },
            quitaOpcion(indice) { this.opciones.splice(indice, 1); this.vuelcaLista(); },

            /* --- validacion: controles, y solo los que el tipo admite --- */
            reglasAdmitidas() { return this.reglasPorTipo[this.campo.field_type] || []; },
            admite(regla) { return this.reglasAdmitidas().indexOf(regla) !== -1; },
            reglasDesdeCrudo() {
                const base = { min_length: "", max_length: "", pattern: "", min: "", max: "" };
                const crudo = String(this.campo.validation_json || "").trim();
                if (crudo !== "") {
                    try {
                        const leido = JSON.parse(crudo);
                        if (leido && typeof leido === "object" && !Array.isArray(leido)) {
                            Object.keys(base).forEach((clave) => {
                                if (leido[clave] !== undefined && leido[clave] !== null) { base[clave] = String(leido[clave]); }
                            });
                        }
                    } catch (e) {}
                }
                this.reglas = base;
            },
            vuelcaReglas() {
                const salida = {};
                this.reglasAdmitidas().forEach((clave) => {
                    const valor = String(this.reglas[clave] == null ? "" : this.reglas[clave]).trim();
                    if (valor === "") { return; }
                    salida[clave] = clave === "pattern" ? valor : Number(valor);
                });
                this.campo.validation_json = Object.keys(salida).length ? JSON.stringify(salida) : "";
            },

            /* --- ajustes: el placeholder, sin tocar lo demas que hubiera dentro --- */
            ajustesDesdeCrudo() {
                this.ajustePlaceholder = "";
                const crudo = String(this.campo.settings_json || "").trim();
                if (crudo === "") { return; }
                try {
                    const leido = JSON.parse(crudo);
                    if (leido && typeof leido === "object" && !Array.isArray(leido)
                        && leido.placeholder !== undefined && leido.placeholder !== null) {
                        this.ajustePlaceholder = String(leido.placeholder);
                    }
                } catch (e) {}
            },
            vuelcaAjustes() {
                let base = {};
                const crudo = String(this.campo.settings_json || "").trim();
                if (crudo !== "") {
                    try {
                        const leido = JSON.parse(crudo);
                        if (!leido || typeof leido !== "object" || Array.isArray(leido)) { return; }
                        base = leido;
                    } catch (e) { return; }
                }
                const texto = String(this.ajustePlaceholder || "").trim();
                if (texto === "") { delete base.placeholder; } else { base.placeholder = texto; }
                this.campo.settings_json = Object.keys(base).length ? JSON.stringify(base) : "";
            },

            /* --- el tipo manda: al cambiarlo se retira lo que ese tipo no admite --- */
            cambiaTipo() {
                if (!this.usaOpciones()) { this.opciones = []; this.vuelcaLista(); }
                this.vuelcaReglas();
            },

            /* --- seccion: se elige, o se nombra una nueva --- */
            eligeSeccion() {
                const clave = String(this.campo.section_key || "");
                this.seccionElegida = this.seccionesConocidas.some((fila) => fila.key === clave) ? clave : "__nueva__";
            },
            cambiaSeccion() {
                this.campo.section_key = this.seccionElegida === "__nueva__" ? "" : this.seccionElegida;
            }
        }'
    >

    <div class="bg-surface border border-secondary/10 rounded-[1.75rem] p-6 space-y-5 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-center gap-2">
                <h3 class="text-xl font-display font-bold text-primary uppercase">Campos personalizados &middot; <?php echo s($customFieldsSurfaceLabel); ?></h3>
                <?php echo crm_config_ui_tooltip('Estás editando los campos de ' . $customFieldsSurfaceLabel . '. Cada superficie es independiente: un campo con el mismo nombre en Clientes y en Prospectos son dos campos distintos, con dos valores distintos.'); ?>
            </div>
            <?php if ($customFieldsEntityType !== '' && $customFieldsCanManage): ?>
                <button type="button" data-custom-field-create="1" @click="abrirAlta()" class="<?php echo ui_button_classes('primary', 'md'); ?>">Añadir campo</button>
            <?php endif; ?>
        </div>

        <?php if ($custom_fields_action_ok === true): ?>
            <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
                <p class="label-mono text-[10px] text-emerald-700">Cambios guardados.</p>
            </div>
        <?php elseif (is_string($custom_fields_action_error) && trim($custom_fields_action_error) !== ''): ?>
            <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
                <p class="label-mono text-[10px] text-red-700"><?php echo s($custom_fields_action_error); ?></p>
            </div>
        <?php endif; ?>

        <?php if ($customFieldsEntityType === ''): ?>
            <p class="label-mono text-[10px] text-secondary">Elige una superficie para definir sus campos.</p>
        <?php elseif (!$customFieldsCanManage): ?>
            <?php
            /*
             * SIN EL PERMISO DE ESTA SUPERFICIE: se lee, no se escribe.
             *
             * Antes la zona entera se gateaba con un unico permiso, asi que quien
             * podia entrar podia escribir en TODAS las superficies. Ahora el permiso
             * lo declara cada una: quien gestiona los campos de Clientes no gestiona
             * por eso los de un modulo de nomina. El router aplica la misma regla en
             * el POST, que es la puerta que de verdad protege el dato.
             */
            ?>
            <p class="<?php echo ui_field_help_classes(); ?>">
                Sólo lectura: esta superficie la protege
                <?php echo s((string) ($customFieldsSurface['permission_module'] ?? '')); ?>/<?php echo s((string) ($customFieldsSurface['permission'] ?? '')); ?>,
                y este grupo no lo tiene.
            </p>
            <?php if ($definitions === []): ?>
                <p class="label-mono text-[10px] text-secondary">No hay campos personalizados definidos para <?php echo s($customFieldsSurfaceLabel); ?>.</p>
            <?php else: ?>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($definitions as $def): ?>
                        <span class="inline-flex items-center gap-2 rounded-full border border-secondary/15 bg-neutral/40 px-3 py-1.5 opacity-70">
                            <span class="label-mono text-[10px] text-secondary"><?php echo s((string) ($def['field_key'] ?? '')); ?></span>
                            <span class="label-mono text-[9px] text-secondary/70"><?php echo s((string) ($def['field_type'] ?? 'text')); ?></span>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php elseif ($definitions === []): ?>
            <?php
            /*
             * EL VACIO INVITA EN VEZ DE CONSTATAR.
             *
             * Antes esto era una linea gris de cuerpo 10 -«no hay campos
             * personalizados definidos para clientes»- al FINAL de la pantalla,
             * debajo del formulario. Decia la verdad y no servia para nada: el
             * unico camino a crear el primero estaba arriba y era el formulario
             * entero. Ahora el vacio lleva el MISMO boton que la cabecera.
             */
            ?>
            <div class="border border-secondary/10 rounded-[1.5rem] bg-surface/70 px-6 py-10 text-center space-y-3">
                <p class="text-sm font-display font-bold text-primary uppercase">Todavía no hay ningún campo</p>
                <p class="<?php echo ui_field_help_classes(); ?> mx-auto max-w-md">
                    Un campo personalizado añade un dato propio a la ficha de <?php echo s($customFieldsSurfaceLabel); ?>
                    sin tocar las columnas nativas. Se le pone nombre, se elige qué tipo de dato guarda y aparece
                    en la ficha.
                </p>
                <div class="flex justify-center">
                    <button type="button" data-custom-field-create="1" @click="abrirAlta()" class="<?php echo ui_button_classes('primary', 'md'); ?>">Añadir el primer campo</button>
                </div>
            </div>
        <?php else: ?>
            <div class="space-y-6">
                <?php foreach ($customFieldsGrouped as $customFieldsListGroup): ?>
                <?php if ($customFieldsListGroup['definitions'] === []) { continue; } ?>
                <?php $customFieldsGroupTotal = count($customFieldsListGroup['definitions']); ?>
                <section class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <h4 class="text-sm font-display font-bold text-primary uppercase"><?php echo s((string) $customFieldsListGroup['label']); ?></h4>
                        <span class="label-mono text-[9px] text-secondary/70"><?php echo s((string) $customFieldsListGroup['section_key']); ?></span>
                        <?php if (!$customFieldsListGroup['declared']): ?>
                            <span class="<?php echo ui_badge_skin_classes('neutral'); ?> rounded-full px-2 py-0.5 label-mono text-[9px]">sin declarar</span>
                        <?php endif; ?>
                    </div>
                    <?php foreach ($customFieldsListGroup['definitions'] as $customFieldsRowIndex => $def): ?>
                        <?php
                        $defId = (int) ($def['id'] ?? 0);
                        $defKey = (string) ($def['field_key'] ?? '');
                        $defIdentityKind = CustomFieldService::identityKind($def);
                        $defCollidesWithFixed = $defKey !== '' && isset($customFieldsFixedKeys[$defKey]);
                        $defPayload = [
                            'id' => $defId,
                            'owner_module_slug' => (string) ($def['owner_module_slug'] ?? 'crm_core'),
                            'field_key' => $defKey,
                            'label' => (string) ($def['label'] ?? ''),
                            'field_type' => (string) ($def['field_type'] ?? 'text'),
                            'is_required' => !empty($def['is_required']),
                            'is_active' => !empty($def['is_active']),
                            'sort_order' => (int) ($def['sort_order'] ?? 100),
                            'section_key' => (string) ($def['section_key'] ?? CustomFieldService::DEFAULT_SECTION_KEY),
                            'options_json' => (string) ($def['options_json'] ?? ''),
                            'settings_json' => (string) ($def['settings_json'] ?? ''),
                            'validation_json' => (string) ($def['validation_json'] ?? ''),
                        ];
                        ?>
                        <article
                            data-custom-field-row="<?php echo $defId; ?>"
                            data-custom-field-key="<?php echo s($defKey); ?>"
                            class="border border-secondary/10 rounded-[1.25rem] px-4 py-3 bg-surface/70 flex flex-wrap items-center gap-3"
                        >
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-display font-bold text-primary"><?php echo s((string) ($def['label'] ?? $defKey)); ?></span>
                                    <span class="<?php echo ui_badge_classes('neutral', 'soft', 'sm', true); ?>"><?php echo s((string) ($def['field_type'] ?? 'text')); ?></span>
                                    <?php if (!empty($def['is_required'])): ?>
                                        <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm', true); ?>">obligatorio</span>
                                    <?php endif; ?>
                                    <?php if (empty($def['is_active'])): ?>
                                        <span class="<?php echo ui_badge_classes('neutral', 'soft', 'sm', true); ?>">inactivo</span>
                                    <?php endif; ?>
                                </div>
                                <p class="label-mono text-[9px] text-secondary/70">
                                    <?php echo s($defKey); ?>
                                    <?php if ((string) ($def['owner_module_slug'] ?? 'crm_core') !== 'crm_core'): ?>
                                        &middot; lo declara <?php echo s((string) $def['owner_module_slug']); ?>
                                    <?php endif; ?>
                                </p>
                                <?php if ($defIdentityKind !== '' || $defCollidesWithFixed): ?>
                                    <p class="<?php echo ui_field_help_classes('sm'); ?> text-red-700">
                                        <?php if ($defIdentityKind !== ''): ?>
                                            Definición heredada: su clave o etiqueta se leen como identidad del core, así que su valor
                                            NO se guarda al editar la ficha. Renómbrala o elimínala.
                                        <?php else: ?>
                                            Esta clave coincide con una columna fija de la superficie. El valor personalizado y el
                                            nativo son dos datos distintos con el mismo nombre.
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <?php
                                /*
                                 * REORDENAR ESCRIBE VARIAS FILAS, y por eso es una accion propia
                                 * y no un numero en el formulario: `sort_order` vale 100 en toda
                                 * definicion creada con la pantalla anterior, y con empates el
                                 * desempate lo pone el `id`. `moveDefinition()` renumera la
                                 * seccion entera en una transaccion; el motivo largo esta en el
                                 * servicio.
                                 */
                                ?>
                                <?php foreach ([['up', 'Subir', '&uarr;', $customFieldsRowIndex === 0], ['down', 'Bajar', '&darr;', $customFieldsRowIndex === $customFieldsGroupTotal - 1]] as $customFieldsMove): ?>
                                    <form
                                        hx-post="<?php echo s($customFieldsActionUrl('reorder')); ?>"
                                        hx-target="<?php echo s($customFieldsHxTarget); ?>"
                                        hx-swap="innerHTML"
                                        class="inline-flex"
                                    >
                                        <input type="hidden" name="entity_type" value="<?php echo s($customFieldsEntityType); ?>">
                                        <input type="hidden" name="id" value="<?php echo $defId; ?>">
                                        <input type="hidden" name="direction" value="<?php echo s($customFieldsMove[0]); ?>">
                                        <?php if ($customFieldsSource !== ''): ?><input type="hidden" name="from" value="<?php echo s($customFieldsSource); ?>"><?php endif; ?>
                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" aria-label="<?php echo s($customFieldsMove[1] . ' ' . ($def['label'] ?? $defKey)); ?>" <?php echo $customFieldsMove[3] ? 'disabled' : ''; ?>><?php echo $customFieldsMove[2]; ?></button>
                                    </form>
                                <?php endforeach; ?>
                                <button type="button" @click="abrirEdicion(<?php echo s($customFieldsJson($defPayload)); ?>)" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Editar</button>
                                <button
                                    type="button"
                                    class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                                    onclick="if(confirm('¿Eliminar campo personalizado?')) { var card = this.closest('article'); if (!card) return; var deleteForm = card.querySelector('form[data-custom-field-delete]'); if (deleteForm && typeof deleteForm.requestSubmit === 'function') { deleteForm.requestSubmit(); } }"
                                >Eliminar</button>
                            </div>
                            <form data-custom-field-delete="1" hx-post="<?php echo s($customFieldsActionUrl('delete')); ?>" hx-target="<?php echo s($customFieldsHxTarget); ?>" hx-swap="innerHTML" class="hidden">
                                <input type="hidden" name="id" value="<?php echo $defId; ?>">
                                <input type="hidden" name="entity_type" value="<?php echo s($customFieldsEntityType); ?>">
                                <?php if ($customFieldsSource !== ''): ?><input type="hidden" name="from" value="<?php echo s($customFieldsSource); ?>"><?php endif; ?>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <?php echo crm_config_ui_stat_card('Definiciones', (string) $definitionsTotal, 'Campos personalizados registrados para ' . $customFieldsSurfaceLabel . '.'); ?>
        <?php echo crm_config_ui_stat_card('Activos', (string) $activeDefinitionsTotal, 'Se muestran en los formularios operativos.', $activeDefinitionsTotal > 0 ? 'text-tertiary' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Obligatorios', (string) $requiredDefinitionsTotal, 'Validación forzada al guardar la ficha.', $requiredDefinitionsTotal > 0 ? 'text-primary' : 'text-secondary'); ?>
    </div>

<?php if ($customFieldsEntityType !== '' && $customFieldsCanManage): ?>
    <div class="bg-surface border border-secondary/10 rounded-[1.75rem] p-6 space-y-4 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">
        <div class="flex items-center gap-2">
            <h3 class="text-xl font-display font-bold text-secondary uppercase">Secciones</h3>
            <?php echo crm_config_ui_tooltip('Una sección EXISTE porque un campo la nombra; esta tabla sólo le pone etiqueta y orden, y nada más. Por eso retirar una sección de aquí no mueve ni pierde ningún campo: los que la nombran siguen en su sitio y pasan a mostrarse con la etiqueta derivada de su clave. Para dejar de mostrar un campo se desactiva EL CAMPO, no su sección. Es el modelo que ya usan colaboradores, docuinmo y gestión documental, que pagan las dos piezas: la columna en la definición y la tabla con la etiqueta.'); ?>
        </div>

        <?php if ($customFieldsGrouped === []): ?>
            <p class="label-mono text-[10px] text-secondary">Todavía no hay ninguna sección: aparecerán en cuanto un campo nombre una.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($customFieldsGrouped as $customFieldsGroup): ?>
                    <?php $groupKey = (string) $customFieldsGroup['section_key']; ?>
                    <form
                        hx-post="<?php echo s($customFieldsActionUrl('section_save')); ?>"
                        hx-target="<?php echo s($customFieldsHxTarget); ?>"
                        hx-swap="innerHTML"
                        class="grid grid-cols-1 xl:grid-cols-12 gap-3 items-end border border-secondary/10 rounded-[1.25rem] p-4 bg-surface/70"
                    >
                        <input type="hidden" name="entity_type" value="<?php echo s($customFieldsEntityType); ?>">
                        <input type="hidden" name="section_key" value="<?php echo s($groupKey); ?>">
                        <?php if ($customFieldsSource !== ''): ?><input type="hidden" name="from" value="<?php echo s($customFieldsSource); ?>"><?php endif; ?>
                        <div class="xl:col-span-3 min-w-0">
                            <label for="custom-field-section-key-<?php echo s($groupKey); ?>" class="<?php echo ui_field_label_classes('sm'); ?>">Clave</label>
                            <input id="custom-field-section-key-<?php echo s($groupKey); ?>" type="text" readonly value="<?php echo s($groupKey); ?>" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                        </div>
                        <div class="xl:col-span-4 min-w-0">
                            <label for="custom-field-section-label-<?php echo s($groupKey); ?>" class="<?php echo ui_field_label_classes('sm'); ?>">Etiqueta</label>
                            <input id="custom-field-section-label-<?php echo s($groupKey); ?>" type="text" name="section_label" required value="<?php echo s((string) $customFieldsGroup['label']); ?>" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                        </div>
                        <div class="xl:col-span-2 min-w-0">
                            <label for="custom-field-section-order-<?php echo s($groupKey); ?>" class="<?php echo ui_field_label_classes('sm'); ?>">Orden</label>
                            <input id="custom-field-section-order-<?php echo s($groupKey); ?>" type="number" name="section_sort_order" value="<?php echo (int) $customFieldsGroup['sort_order']; ?>" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                        </div>
                        <div class="xl:col-span-3 flex flex-wrap items-center gap-3">
                            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>"><?php echo $customFieldsGroup['declared'] ? 'Guardar' : 'Declarar'; ?></button>
                            <span class="label-mono text-[9px] text-secondary/70"><?php echo (int) count($customFieldsGroup['definitions']); ?> campo(s)</span>
                        </div>
                    </form>
                <?php endforeach; ?>
            </div>
            <p class="<?php echo ui_field_help_classes(); ?>">
                Una sección sin declarar se muestra igual, con la etiqueta derivada de su clave; declararla sólo le da
                etiqueta y orden propios. La clave de un campo se cambia en el campo, no aquí.
            </p>
        <?php endif; ?>
    </div>
<?php endif; ?>

    <?php if ($customFieldsFixed !== []): ?>
        <div class="bg-surface border border-secondary/10 rounded-[1.75rem] p-6 space-y-4 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">
            <div class="flex items-center gap-2">
                <h3 class="text-xl font-display font-bold text-secondary uppercase">Campos fijos</h3>
                <?php echo crm_config_ui_tooltip('Referencia de sólo lectura: son las columnas reales de la tabla `' . (string) ($customFieldsSurface['table'] ?? '') . '`, leídas del esquema vivo. Se muestran para que no crees un campo personalizado que duplica uno que ya existe. Moverlos, renombrarlos u ocultarlos es otro trabajo: aquí no se tocan.'); ?>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($customFieldsFixed as $fixedField): ?>
                    <?php $fixedIsIdentity = (string) $fixedField['column'] === (string) ($customFieldsSurface['identity_column'] ?? 'id'); ?>
                    <span class="inline-flex items-center gap-2 rounded-full border border-secondary/15 bg-neutral/40 px-3 py-1.5 opacity-70">
                        <span class="label-mono text-[10px] text-secondary"><?php echo s((string) $fixedField['column']); ?></span>
                        <span class="label-mono text-[9px] text-secondary/70"><?php echo s((string) $fixedField['type']); ?></span>
                        <?php if ($fixedIsIdentity): ?>
                            <span class="<?php echo ui_badge_skin_classes('neutral'); ?> rounded-full px-2 py-0.5 label-mono text-[9px]">identidad</span>
                        <?php endif; ?>
                    </span>
                <?php endforeach; ?>
            </div>
            <p class="<?php echo ui_field_help_classes(); ?>">
                <?php echo (int) count($customFieldsFixed); ?> columnas nativas. No existe todavía un catálogo de
                etiquetas para ellas, así que se muestra el nombre de columna tal cual: es lo que evita la colisión
                con una clave personalizada, y es verdad sin inventar nada.
            </p>
        </div>
    <?php endif; ?>

<?php if ($customFieldsEntityType !== '' && $customFieldsCanManage): ?>
    <?php
    /*
     * LA SUPERFICIE DE ALTA Y EDICION: UN SOLO MODAL PARA LOS DOS CAMINOS.
     *
     * Dos formularios distintos -uno de alta y uno por fila- eran dos sitios
     * donde el mismo campo podia acabar diciendo cosas distintas, y es lo que
     * hacia esta pantalla hasta ahora: 23 controles de alta arriba y otros
     * tantos por cada definicion de la lista. Con un solo formulario, lo que
     * se compone al crear y lo que se compone al editar es literalmente el
     * mismo marcado; lo unico que cambia es el `id` que viaja en el POST.
     */
    ?>
    <div
        x-ref="modalCampo"
        id="custom-field-designer-modal"
        data-core-pines-modal-root="1"
        data-core-pines-modal-variant="settings"
        hidden
        aria-hidden="true"
        class="core-pines-modal core-pines-modal--settings core-pines-modal--wide"
    >
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="custom-field-designer-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow"><?php echo s($customFieldsSurfaceLabel); ?></p>
                        <h3 id="custom-field-designer-title" class="core-pines-modal__title" x-text="modo === 'editar' ? 'Editar campo' : 'Nuevo campo'">Nuevo campo</h3>
                        <p class="core-pines-modal__description">Ponle nombre, elige qué tipo de dato guarda y dónde aparece en la ficha.</p>
                    </div>
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar diseñador de campo">Cerrar</button>
                </header>

                <form
                    hx-post="<?php echo s($customFieldsActionUrl('save')); ?>"
                    hx-target="<?php echo s($customFieldsHxTarget); ?>"
                    hx-swap="innerHTML"
                    class="core-pines-modal__form"
                >
                    <input type="hidden" name="id" :value="campo.id">
                    <input type="hidden" name="owner_module_slug" :value="campo.owner_module_slug">
                    <input type="hidden" name="entity_type" value="<?php echo s($customFieldsEntityType); ?>">
                    <?php if ($customFieldsSource !== ''): ?><input type="hidden" name="from" value="<?php echo s($customFieldsSource); ?>"><?php endif; ?>

                    <div class="core-pines-modal__body grid-cols-1 sm:grid-cols-2">
                        <div class="core-pines-modal__field sm:col-span-2">
                            <label for="custom-field-designer-label">Nombre del campo</label>
                            <input id="custom-field-designer-label" data-campo-etiqueta="1" type="text" name="label" required maxlength="190" placeholder="Preferencia de contacto" x-model="campo.label" @input="derivaClave()" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                            <p class="<?php echo ui_field_help_classes('sm'); ?>">
                                Es lo que se lee en la ficha. La clave técnica se deriva de aquí:
                                <span class="label-mono" x-text="campo.field_key || '—'"></span>
                            </p>
                        </div>

                        <div class="core-pines-modal__field">
                            <label for="custom-field-designer-type">Tipo de dato</label>
                            <select id="custom-field-designer-type" name="field_type" x-model="campo.field_type" @change="cambiaTipo()" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                <?php foreach ($fieldTypeOptions as $fieldTypeOpt): ?>
                                    <option value="<?php echo s($fieldTypeOpt); ?>"><?php echo s($fieldTypeOpt); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="core-pines-modal__field">
                            <label for="custom-field-designer-section">Sección de la ficha</label>
                            <select id="custom-field-designer-section" x-model="seccionElegida" @change="cambiaSeccion()" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                <?php foreach ($customFieldsSectionChoices as $customFieldsChoice): ?>
                                    <option value="<?php echo s($customFieldsChoice['key']); ?>"><?php echo s($customFieldsChoice['label']); ?></option>
                                <?php endforeach; ?>
                                <option value="__nueva__">Crear una sección nueva…</option>
                            </select>
                            <p class="<?php echo ui_field_help_classes('sm'); ?>">
                                La sección agrupa los campos en la ficha y es metadato opcional: existe porque un campo la
                                nombra. Retirarla del bloque «Secciones» no mueve ni pierde ningún campo.
                            </p>
                        </div>

                        <div class="core-pines-modal__field sm:col-span-2" x-show="seccionElegida === '__nueva__'">
                            <label for="custom-field-designer-section-new">Nombre de la sección nueva</label>
                            <input id="custom-field-designer-section-new" type="text" name="section_key" pattern="[a-z0-9_]+" placeholder="documentos" x-model="campo.section_key" @input="campo.section_key = saneaClave(campo.section_key)" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                            <p class="<?php echo ui_field_help_classes('sm'); ?>">Vacía significa `general`, que es donde quedaron todos los campos que ya existían.</p>
                        </div>

                        <div class="core-pines-modal__field sm:col-span-2">
                            <label for="custom-field-designer-placeholder">Texto de ayuda dentro del control</label>
                            <input id="custom-field-designer-placeholder" type="text" maxlength="190" placeholder="Ej. Escribe aquí…" x-model="ajustePlaceholder" @input="vuelcaAjustes()" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>

                        <?php
                        /*
                         * LAS DOS CASILLAS ENTRAN POR EL PATRON DE ELECCION DEL MODAL.
                         * `mountChoiceCompatibility()` marca toda casilla del cuerpo que
                         * viva dentro de un `<label>` y le da la fila con borde que ya
                         * usan los demas ajustes; la caja de 18 px la sigue poniendo la
                         * primitiva -`:not(.ui-field)` aparta la piel heredada-. `m-0`
                         * va al lado porque la primitiva no emite margen y el navegador
                         * si, que es lo que descuadraria la rejilla de dos columnas.
                         */
                        ?>
                        <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label for="custom-field-designer-required">
                                <input id="custom-field-designer-required" type="checkbox" name="is_required" value="1" x-model="campo.is_required" class="m-0 <?php echo ui_field_classes('choice'); ?>">
                                <span><strong>Obligatorio</strong><small>No se puede guardar la ficha sin rellenarlo.</small></span>
                            </label>
                            <label for="custom-field-designer-active">
                                <input id="custom-field-designer-active" type="checkbox" name="is_active" value="1" x-model="campo.is_active" class="m-0 <?php echo ui_field_classes('choice'); ?>">
                                <span><strong>Activo</strong><small>Se pinta en la ficha. Apagarlo no borra ningún valor.</small></span>
                            </label>
                        </div>

                        <?php
                        /*
                         * LAS OPCIONES SOLO EXISTEN DONDE EL CONTROL LAS PINTA.
                         * `tiposConOpciones` sale de `CustomFieldService::optionTypes()`,
                         * la misma constante que usa el normalizador de manifiestos y que
                         * decide el desplegable de `custom_field_control.php`.
                         */
                        ?>
                        <div class="core-pines-modal__field sm:col-span-2" x-show="usaOpciones()">
                            <label for="custom-field-designer-option">Opciones que se pueden elegir</label>
                            <div class="flex flex-wrap items-center gap-2">
                                <input id="custom-field-designer-option" type="text" maxlength="190" placeholder="Email" x-model="nuevaOpcion" @keydown.enter.prevent="anadeOpcion()" class="core-pines-modal__input <?php echo ui_field_classes('text', 'md', 'auto'); ?> flex-1 min-w-[12rem]">
                                <button type="button" @click="anadeOpcion()" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Añadir opción</button>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="(opcion, indice) in opciones" :key="indice">
                                    <span class="inline-flex items-center gap-2 rounded-full border border-secondary/15 bg-neutral/40 px-3 py-1.5">
                                        <span class="label-mono text-[10px] text-secondary" x-text="opcion"></span>
                                        <button type="button" @click="quitaOpcion(indice)" :aria-label="'Quitar ' + opcion" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">&times;</button>
                                    </span>
                                </template>
                            </div>
                            <p class="<?php echo ui_field_help_classes('sm'); ?>" x-show="opciones.length === 0">Un `select` o un `multiselect` sin opciones se pintaría sin nada que elegir.</p>
                        </div>

                        <?php
                        /*
                         * LAS REGLAS QUE EL TIPO ADMITE, Y NINGUNA MAS.
                         * `reglasPorTipo` se construye llamando a
                         * `CustomFieldService::validationRulesForType()` tipo a tipo: es
                         * la MISMA funcion que `normalizeValidationForStorage()` consulta
                         * al guardar, asi que la pantalla no puede ofrecer una regla que
                         * el servidor vaya a rechazar. El rechazo del servidor sigue
                         * intacto: esto ayuda, no releva.
                         */
                        ?>
                        <div class="core-pines-modal__field sm:col-span-2" x-show="reglasAdmitidas().length > 0">
                            <p class="<?php echo ui_field_label_classes(); ?>">Reglas de validación</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div x-show="admite('min_length')">
                                    <label for="custom-field-designer-min-length" class="<?php echo ui_field_label_classes('sm'); ?>">Longitud mínima</label>
                                    <input id="custom-field-designer-min-length" type="number" min="0" step="1" x-model="reglas.min_length" @input="vuelcaReglas()" class="core-pines-modal__input <?php echo ui_field_classes('text', 'sm'); ?>">
                                </div>
                                <div x-show="admite('max_length')">
                                    <label for="custom-field-designer-max-length" class="<?php echo ui_field_label_classes('sm'); ?>">Longitud máxima</label>
                                    <input id="custom-field-designer-max-length" type="number" min="0" step="1" x-model="reglas.max_length" @input="vuelcaReglas()" class="core-pines-modal__input <?php echo ui_field_classes('text', 'sm'); ?>">
                                </div>
                                <div x-show="admite('min')">
                                    <label for="custom-field-designer-min" class="<?php echo ui_field_label_classes('sm'); ?>">Valor mínimo</label>
                                    <input id="custom-field-designer-min" type="number" step="any" x-model="reglas.min" @input="vuelcaReglas()" class="core-pines-modal__input <?php echo ui_field_classes('text', 'sm'); ?>">
                                </div>
                                <div x-show="admite('max')">
                                    <label for="custom-field-designer-max" class="<?php echo ui_field_label_classes('sm'); ?>">Valor máximo</label>
                                    <input id="custom-field-designer-max" type="number" step="any" x-model="reglas.max" @input="vuelcaReglas()" class="core-pines-modal__input <?php echo ui_field_classes('text', 'sm'); ?>">
                                </div>
                                <div class="sm:col-span-2" x-show="admite('pattern')">
                                    <label for="custom-field-designer-pattern" class="<?php echo ui_field_label_classes('sm'); ?>">Patrón (expresión regular, sin delimitadores)</label>
                                    <input id="custom-field-designer-pattern" type="text" placeholder="[A-Z]{2}[0-9]{4}" x-model="reglas.pattern" @input="vuelcaReglas()" class="core-pines-modal__input <?php echo ui_field_classes('text', 'sm', 'block', 'mono'); ?>">
                                </div>
                            </div>
                            <p class="<?php echo ui_field_help_classes('sm'); ?>"><?php echo s($customFieldsValidationHelp); ?></p>
                        </div>

                        <?php
                        /*
                         * EL JSON NO SE ELIMINA: BAJA A «AVANZADO».
                         *
                         * Estas tres cajas SON los campos del POST -`options_json`,
                         * `settings_json` y `validation_json`, con esos nombres-. Los
                         * controles de arriba no las sustituyen: las ESCRIBEN. Por eso
                         * quien ya componia el JSON a mano lo sigue pudiendo hacer, y
                         * por eso lo que se envia es byte a byte lo mismo que antes.
                         *
                         * `<details>` y no `x-show`: el contenido plegado sigue en el
                         * formulario y sigue viajando en el POST, que es justo lo que
                         * hace falta aqui.
                         */
                        ?>
                        <details class="sm:col-span-2 border border-secondary/10 rounded-[1.25rem] p-4">
                            <summary class="label-mono text-[10px] text-secondary uppercase cursor-pointer">Avanzado</summary>
                            <div class="mt-3 space-y-3">
                                <div>
                                    <label for="custom-field-designer-key" class="<?php echo ui_field_label_classes('sm'); ?>">Clave técnica (`field_key`)</label>
                                    <input id="custom-field-designer-key" type="text" name="field_key" pattern="[a-z0-9_]+" x-model="campo.field_key" @input="claveTocada = true; campo.field_key = saneaClave(campo.field_key)" class="<?php echo ui_field_classes('text', 'sm', 'block', 'mono'); ?>">
                                    <p class="<?php echo ui_field_help_classes('sm'); ?>">
                                        Es la dirección del dato en el almacén y es única por superficie. Se deriva del nombre
                                        mientras nadie la toque. La clave no puede repetir una columna fija de la superficie, y no
                                        puede leerse como tipo de documento, nacionalidad ni IBAN: esos tres los gestiona el perfil
                                        de identidad del core en columna propia, y un campo personalizado con ese nombre se
                                        pintaría sin llegar a guardar su valor.
                                    </p>
                                    <p class="<?php echo ui_field_help_classes('sm'); ?>" x-show="modo === 'editar'">
                                        Renombrar un campo que ya existe CONSERVA sus valores -viven atados al identificador de la
                                        definición, no a la clave-, pero si lo declaró un módulo, la próxima sincronización de ese
                                        módulo volverá a crear la clave antigua como un campo aparte.
                                    </p>
                                </div>
                                <div>
                                    <label for="custom-field-designer-order" class="<?php echo ui_field_label_classes('sm'); ?>">Orden dentro de la sección</label>
                                    <input id="custom-field-designer-order" type="number" name="sort_order" min="0" step="1" x-model="campo.sort_order" class="<?php echo ui_field_classes('text', 'sm', 'block', 'mono'); ?>">
                                    <p class="<?php echo ui_field_help_classes('sm'); ?>">
                                        Un campo nuevo se añade al final y las flechas de la lista renumeran la sección entera,
                                        así que este número no hace falta para nada corriente. Sigue aquí, y sigue viajando como
                                        `sort_order`, por el mismo motivo que el JSON crudo: quien ya lo usaba no pierde nada.
                                    </p>
                                </div>
                                <div>
                                    <label for="custom-field-designer-options-json" class="<?php echo ui_field_label_classes('sm'); ?>">Opciones (JSON)</label>
                                    <textarea id="custom-field-designer-options-json" name="options_json" rows="2" placeholder='["opcion_1","opcion_2"]' x-model="campo.options_json" @input="listaDesdeCrudo()" class="<?php echo ui_field_classes('textarea', 'sm', 'block', 'mono'); ?>"></textarea>
                                </div>
                                <div>
                                    <label for="custom-field-designer-settings-json" class="<?php echo ui_field_label_classes('sm'); ?>">Ajustes (JSON)</label>
                                    <textarea id="custom-field-designer-settings-json" name="settings_json" rows="2" placeholder='{"placeholder":"Texto..."}' x-model="campo.settings_json" @input="ajustesDesdeCrudo()" class="<?php echo ui_field_classes('textarea', 'sm', 'block', 'mono'); ?>"></textarea>
                                </div>
                                <div>
                                    <label for="custom-field-designer-validation-json" class="<?php echo ui_field_label_classes('sm'); ?>">Validación (JSON)</label>
                                    <textarea id="custom-field-designer-validation-json" name="validation_json" rows="2" placeholder='{"max_length":40}' x-model="campo.validation_json" @input="reglasDesdeCrudo()" class="<?php echo ui_field_classes('textarea', 'sm', 'block', 'mono'); ?>"></textarea>
                                    <p class="<?php echo ui_field_help_classes('sm'); ?>"><?php echo s($customFieldsValidationHelp); ?></p>
                                </div>
                            </div>
                        </details>
                    </div>

                    <footer class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>" x-text="modo === 'editar' ? 'Guardar cambios' : 'Crear campo'">Crear campo</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>
<?php endif; ?>

    </div>

    <?php endif; ?>
</div>
