<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;
use App\Modulos\Developer\PublicModuleExtensionCatalog;

#[McpPublicContract(
    id: 'module.ui',
    title: 'Primitivas UI del core',
    category: 'ui',
    description: 'Las superficies staff componen primitives del core en vez de recrear controles o estilos locales.',
    resourceUri: 'crm://developer/contracts/module.ui',
    // v2: el vocabulario PHP publico pasa de cuatro helpers a los diez que la
    // guia distribuible ya ensenaba, mas `ui_badge_skin_classes()`.
    version: '2',
    definition: []
)]
final class ModuleUiContract
{
    /** @return array<string, mixed> */
    public static function mcpDefinition(): array
    {
        return [
            'version' => 1,
            'partials' => ['module_hero.php', 'core_form_field.php', 'core_form_choice.php', 'core_action.php', 'core_state.php'],
            // El VOCABULARIO PHP publico, y es el mismo que ensena
            // `modules/STACK_CORE_UI.md`: la auditoria exige paridad en los dos
            // sentidos. Hasta este lote la lista tenia cuatro entradas y la guia
            // ensenaba nueve, asi que un agente externo que leyera el contrato no
            // veia ni la etiqueta del campo, ni su ayuda, ni el atributo de
            // seleccionado, ni la insignia por estado de dominio.
            'php_helpers' => [
                'ui_badge_classes',
                'ui_badge_skin_classes',
                'ui_badge_state_classes',
                'ui_button_classes',
                'ui_field_classes',
                'ui_field_help_classes',
                'ui_field_label_classes',
                'ui_render_badge',
                'ui_selectable_classes',
                'ui_selected_attribute',
            ],
            'javascript' => self::javascriptPrimitives(),
            'primitive_catalog' => self::primitiveCatalog(),
            'required_resources' => [
                'crm://developer/guides/ui-stack',
                'crm://developer/examples/crud-module',
                'crm://developer/contracts/module.relations',
            ],
            'recipe' => [
                'Antes de crear marcado staff, leer la guía UI y la vista scaffolded con read_module_file.',
                'Campos y acciones: CoreForm/CoreChoice/CoreAction cuando el control sea declarable; primitives ui_* cuando requiera composición local.',
                'Listados: CoreList v2 y su compositor; no una tabla, toolbar, búsqueda o paginación manual.',
                'Feedback y estados: data-action-feedback, empty state de CoreList y CorePines para overlays autorizados.',
                'Una relación a cliente o prospecto usa CoreEntitySelect y module.relations; nunca una consulta a tablas core ni un token en JavaScript.',
            ],
            'rule' => 'No introducir una primitiva visual paralela cuando exista una pública equivalente.',
        ];
    }

    /** @return array<int, string> */
    private static function javascriptPrimitives(): array
    {
        return [
            'CoreAutoAnimate', 'CoreConfetti', 'CoreDatepicker', 'CoreFilePond', 'CoreGeoMap', 'CoreIcons',
            'CoreList', 'CoreMask', 'CoreMotion', 'CorePines', 'CoreQr', 'CoreRichEditor', 'CoreSelect',
            'CoreSplit', 'CoreTagify', 'CoreThree', 'CoreEntitySelect',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function primitiveCatalog(): array
    {
        $assetsByApi = [];
        foreach (PublicModuleExtensionCatalog::assets() as $asset) {
            if (is_string($asset['api'] ?? null) && $asset['api'] !== '') {
                $assetsByApi[$asset['api']] = $asset;
            }
        }

        $primitives = [];
        foreach (self::javascriptPrimitives() as $primitive) {
            $primitives[] = isset($assetsByApi[$primitive])
                ? self::assetBackedPrimitive($primitive, $assetsByApi[$primitive])
                : self::runtimePrimitive($primitive);
        }

        return array_merge($primitives, self::serverPrimitives());
    }

    /** @param array<string, mixed> $asset @return array<string, mixed> */
    private static function assetBackedPrimitive(string $primitive, array $asset): array
    {
        return [
            'id' => $primitive,
            'version' => $asset['version'],
            'kind' => 'asset_backed',
            'required_asset' => $asset['id'],
            'input' => $asset['input'],
            'output' => $asset['output'],
            'lifecycle' => $asset['lifecycle'],
            'permission' => $asset['permission'],
            'cardinality' => $asset['cardinality'],
            'idempotency' => $asset['idempotency'],
            'error_policy' => $asset['error_policy'],
            'example' => $asset['example'],
            'incompatibilities' => $asset['incompatibilities'],
            'required_resources' => ['crm://developer/contracts/module.assets', 'crm://developer/guides/ui-stack'],
        ];
    }

    /** @return array<string, mixed> */
    private static function runtimePrimitive(string $primitive): array
    {
        return match ($primitive) {
            'CoreList' => self::primitive('CoreList', 'runtime', ['server_contract' => 'ListDefinition, ListState y ListResult; la vista incluye el compositor CoreList v2.'], ['surface' => 'Búsqueda, filtros, orden, columnas, tabla, estado vacío y paginación canónicos.'], 'El servidor compone el fragmento; el runtime se rehidrata dentro del target después de un swap HTMX.', 'La vista y action conservan sus permisos; CoreList no autoriza consultas ni mutaciones.', 'Una superficie por listado con su id/target HTMX estable.', 'Rehidratar sólo el root actualizado; no duplicar toolbar, listeners ni paginación.', 'Validar el ListDefinition y devolver el feedback HTMX del dominio; no sustituir el listado por HTML/CSS plano.', ['include' => 'views/partials/core_list_complete.php', 'rule' => 'Construir ListDefinition/ListState/ListResult y usar el compositor del scaffold.'], ['No construir tabla, buscador, toolbar o paginación manual.', 'No usar una tabla avanzada como sustituto del CoreList CRUD.'], ['crm://developer/guides/ui-stack', 'crm://developer/examples/crud-module']),
            'CoreSelect' => self::primitive('CoreSelect', 'runtime', ['markup' => '<select id="status" name="status" data-core-select>...</select>', 'source_of_truth' => 'select nativo'], ['value' => 'FormData, validación, reset y eventos nativos; PineUI sólo aporta presentación buscable.'], 'mount(root) es idempotente y se repite tras swaps HTMX; usar setValue/setOptions/sync/reset sobre el control vivo.', 'El formulario y action ya autorizados conservan acceso y validación del valor.', 'Una mejora visual por select nativo; no crear una segunda fuente de datos.', 'mount(root), setValue y setOptions son seguros para rehidratación del fragmento.', 'Mantener el select nativo si falla la mejora; no usar librerías raw ni Virtual Select.', ['markup' => '<select name="category" data-core-select data-core-select-engine="pines">...</select>'], ['No reemplazar el select nativo.', 'No usar PineUI raw ni Virtual Select.'], ['crm://developer/guides/ui-stack']),
            'CoreEntitySelect' => self::primitive('CoreEntitySelect', 'runtime', ['markup' => '<div data-core-entity-select data-core-entity-target="client" data-core-entity-name="client_id"></div>', 'targets' => ['client', 'prospect']], ['value' => 'Sólo el ID autorizado de cliente o prospecto en el campo de módulo.'], 'mount(root) se ejecuta al cargar y tras HTMX; la edición rehidrata label/secondary sólo resueltos de nuevo por servidor.', 'Requiere el permiso público del target y la sesión staff vigente; la action vuelve a resolver target/id.', 'Una relación única por root; la búsqueda remota limita resultados y no precarga el CRM.', 'mount y setValue se aplican al root recibido sin listeners globales del módulo.', 'No guardar labels ni confiar en datos del navegador; rechazar target/id no autorizado.', ['markup' => '<div data-core-entity-select data-core-entity-target="prospect" data-core-entity-name="prospect_id"></div>'], ['No consultar tablas core.', 'No incluir Bearer/API key en JavaScript.', 'No usarlo para una relación multivalor.'], ['crm://developer/contracts/module.relations', 'crm://developer/guides/ui-stack']),
            default => throw new \LogicException("Primitive UI runtime pública desconocida: {$primitive}"),
        };
    }

    /** @return array<int, array<string, mixed>> */
    private static function serverPrimitives(): array
    {
        return [
            self::primitive('CoreHero', 'server_partial', ['variables' => ['$moduleHeroTitle', '$moduleHeroKey?', '$moduleHeroDescription?', '$moduleHeroActionsHtml?']], ['surface' => 'Cabecera semántica con identidad y acciones de la vista.'], 'Se incluye una vez al inicio de una superficie staff; las acciones conservan su propio lifecycle.', 'La vista conserva permisos y rutas de cada CTA.', 'Una cabecera por superficie.', 'La inclusión no registra listeners ni modifica estado.', 'Si no existe título, no renderiza; no crear un hero paralelo.', ['include' => 'views/partials/module_hero.php'], ['No mezclar toolbar/listado dentro del hero.', 'No copiar estilos de hero locales.'], ['crm://developer/guides/ui-stack']),
            self::primitive('CoreForm', 'server_partial', ['variable' => '$coreFormField', 'types' => ['text', 'email', 'password', 'tel', 'url', 'number', 'date', 'datetime-local', 'search', 'textarea', 'select', 'custom']], ['markup' => 'Label, control nativo, ayuda, error y accesibilidad escapados.'], 'Renderizar por campo dentro de core-form-grid; el control puede rehidratarse tras HTMX.', 'El dominio conserva name, validación, endpoint y permisos.', 'Un partial por campo declarativo.', 'La entrada declarativa no añade listeners; atributos funcionales se preservan.', 'Tipos o atributos no admitidos se normalizan o ignoran; los errores de negocio vuelven mediante error.', ['include' => 'views/partials/core_form_field.php', 'variable' => '$coreFormField'], ['No añadir utilidades visuales locales.', 'No sustituir CoreSelect/CoreTagify/FilePond cuando su contrato aplique.'], ['crm://developer/guides/ui-stack']),
            self::primitive('CoreChoice', 'server_partial', ['variable' => '$coreFormChoice', 'types' => ['checkbox', 'radio'], 'variants' => ['compact', 'card']], ['markup' => 'Elección nativa accesible con label y descripción opcional.'], 'Renderizar dentro del formulario; no requiere runtime alternativo.', 'El formulario y action conservan permisos y validación.', 'Una elección por input nativo.', 'No registra listeners ni altera FormData.', 'Para tipos no admitidos usar el control contractual correspondiente.', ['include' => 'views/partials/core_form_choice.php', 'variable' => '$coreFormChoice'], ['No crear switches visuales sin input nativo.', 'No usar para catálogos complejos o relaciones.'], ['crm://developer/guides/ui-stack']),
            self::primitive('CoreAction', 'server_partial', ['variable' => '$coreAction', 'variants' => ['primary', 'secondary', 'danger', 'ghost'], 'sizes' => ['default', 'compact', 'icon']], ['markup' => 'Botón o enlace escapado con icono y semántica permitida.'], 'Se monta con la vista; HTMX y feedback pertenecen a atributos funcionales declarados.', 'El consumidor conserva href, action, CSRF y permiso.', 'Una acción por elemento visible.', 'No registra listeners; HTMX conserva su propio ciclo de vida.', 'Bloquea esquemas ejecutables en href; no inventar feedback o estilos paralelos.', ['include' => 'views/partials/core_action.php', 'variable' => '$coreAction'], ['No usar clases físicas locales.', 'No duplicar toasts por cada acción.'], ['crm://developer/guides/ui-stack']),
            self::primitive('CoreState', 'server_partial', ['variable' => '$coreState'], ['markup' => 'Estado, badge o indicador con semántica y piel del core.'], 'Renderizar junto al dato o empty state correspondiente.', 'La vista ya autorizada decide qué estado de negocio puede mostrar.', 'Una representación por dato/estado visible.', 'Renderizado puro, seguro tras swaps HTMX.', 'Usar el estado vacío de CoreList para colecciones; no codificar colores locales.', ['include' => 'views/partials/core_state.php', 'variable' => '$coreState'], ['No construir badges con estilos locales.', 'No usarlo como control de permisos.'], ['crm://developer/guides/ui-stack']),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $output
     * @param array<string, mixed> $example
     * @param array<int, string> $incompatibilities
     * @param array<int, string> $resources
     * @return array<string, mixed>
     */
    private static function primitive(string $id, string $kind, array $input, array $output, string $lifecycle, string $permission, string $cardinality, string $idempotency, string $errorPolicy, array $example, array $incompatibilities, array $resources): array
    {
        return ['id' => $id, 'version' => 1, 'kind' => $kind, 'input' => $input, 'output' => $output, 'lifecycle' => $lifecycle, 'permission' => $permission, 'cardinality' => $cardinality, 'idempotency' => $idempotency, 'error_policy' => $errorPolicy, 'example' => $example, 'incompatibilities' => $incompatibilities, 'required_resources' => $resources];
    }
}
