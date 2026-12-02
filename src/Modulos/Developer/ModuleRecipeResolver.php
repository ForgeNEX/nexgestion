<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use RuntimeException;

/** Resolves the reviewed public recipe an agent must follow before mutating a module workspace. */
final class ModuleRecipeResolver
{
    /** @return array<int, string> */
    public static function profiles(): array
    {
        return [
            'staff_crud', 'dashboard_charts', 'entity_profile_extension', 'calendar_provider',
            'settings_module', 'media_module', 'module_api_provider', 'hybrid_custom',
        ];
    }

    /** @return array<string,mixed> */
    public function resolve(string $profile, array $capabilities = []): array
    {
        $profile = strtolower(trim($profile));
        if (!in_array($profile, self::profiles(), true)) {
            throw new RuntimeException('Perfil de module_spec no reconocido.');
        }

        $requestedCapabilities = [];
        foreach ($capabilities as $capability) {
            if (!is_string($capability) || trim($capability) === '') {
                throw new RuntimeException('capabilities debe contener únicamente identificadores no vacíos.');
            }
            $requestedCapabilities[] = strtolower(trim($capability));
        }

        $base = [
            'profile' => $profile,
            'requested_capabilities' => array_values(array_unique($requestedCapabilities)),
            'module_spec_contract' => 'crm://developer/contracts/module.spec',
            'required_tools' => ['scaffold_module', 'get_module', 'read_module_file', 'write_module_file', 'validate_module'],
            'limits' => [
                'no_core_source_or_paths' => true,
                'no_router_or_dispatcher' => true,
                'no_cdn_or_vendor_copy' => true,
                'manual_installation_and_activation' => true,
            ],
        ];

        $capabilityPlan = self::capabilityPlan($base['requested_capabilities']);
        $base['resolved_capabilities'] = $capabilityPlan['resolved_capabilities'];
        $base['unsupported_capabilities'] = $capabilityPlan['unsupported_capabilities'];

        if (!in_array($profile, ModuleSpecNormalizer::GENERATED_PROFILES, true)) {
            $guided = self::guidedProfile($profile);
            $guided['required_resources'] = self::mergeResources((array) ($guided['required_resources'] ?? []), $capabilityPlan['resources']);
            $guided['acceptance'] = array_values(array_merge((array) ($guided['acceptance'] ?? []), $capabilityPlan['acceptance']));
            return $base + $guided;
        }

        if ($profile === 'dashboard_charts') {
            return $base + [
                'status' => 'generated_workspace',
                'required_resources' => self::mergeResources([
                    'crm://developer/contracts/module.assets',
                    'crm://developer/contracts/module.data',
                    'crm://developer/contracts/module.hooks',
                    'crm://developer/contracts/module.manifest',
                    'crm://developer/contracts/module.ui',
                    'crm://developer/guides/hooks-and-mounts',
                    'crm://developer/guides/integration',
                    'crm://developer/guides/ui-stack',
                ], $capabilityPlan['resources']),
                'extension_points' => ['dashboard.widgets', 'sidebar.main'],
                'workspace_files' => self::workspaceFiles('dashboard_charts'),
                'workspace_files_removed' => self::templatePiecesRemoved('dashboard_charts'),
                'acceptance' => array_merge([
                    'module_spec declara chart.type (bar|line|donut), chart.dimension -un field propio text/select/date/datetime- y chart.measure (count, o sum de un field integer/decimal).',
                    'No se agrupa por una relación: mostraría ids crudos y resolver sus etiquetas exigiría consultar entidades del core desde un widget.',
                    'El widget carga ECharts por su loader público y monta de nuevo sólo dentro de su root tras cada swap HTMX; ni CDN, ni vendor copiado, ni una segunda librería de gráficas.',
                    'El widget acompaña al acceso de sidebar, no lo sustituye: un resumen sin sitio donde mantener sus datos es un dashboard paralelo.',
                    'validate_module debe terminar sin errores antes de la instalación manual desde Módulos.',
                ], $capabilityPlan['acceptance']),
            ];
        }

        if ($profile === 'entity_profile_extension') {
            return $base + [
                'status' => 'generated_workspace',
                'required_resources' => self::mergeResources([
                    'crm://developer/contracts/module.core-capabilities',
                    'crm://developer/contracts/module.data',
                    'crm://developer/contracts/module.hooks',
                    'crm://developer/contracts/module.manifest',
                    'crm://developer/contracts/module.relations',
                    'crm://developer/contracts/module.ui',
                    'crm://developer/guides/core-capabilities',
                    'crm://developer/guides/hooks-and-mounts',
                    'crm://developer/guides/integration',
                    'crm://developer/guides/ui-stack',
                ], $capabilityPlan['resources']),
                'extension_points' => ['client.profile.panels', 'prospect.profile.panels'],
                'workspace_files' => self::workspaceFiles('entity_profile_extension'),
                'workspace_files_removed' => self::templatePiecesRemoved('entity_profile_extension'),
                'acceptance' => array_merge([
                    'module_spec declara host.target=client|prospect; el dueño NO es un campo del formulario: lo entrega el contexto del point.',
                    'El panel es de lectura y enlaza a la vista propia con el dueño preseleccionado; una action lanzada desde un mount no tiene dónde devolver su resultado.',
                    'El dueño se persiste como relación -sólo el id- y la action lo vuelve a resolver con ModuleEntityRelationService antes de guardar.',
                    'El módulo de ficha no lleva acceso de sidebar: su panel lo sustituye.',
                    'validate_module debe terminar sin errores antes de la instalación manual desde Módulos.',
                ], $capabilityPlan['acceptance']),
            ];
        }

        return $base + [
            'status' => 'generated_workspace',
            'required_resources' => self::mergeResources([
                'crm://developer/contracts/module.data',
                'crm://developer/contracts/module.manifest',
                'crm://developer/contracts/module.relations',
                'crm://developer/contracts/module.ui',
                'crm://developer/examples/crud-module',
                'crm://developer/guides/ui-stack',
                'crm://developer/guides/integration',
            ], $capabilityPlan['resources']),
            /*
             * LO QUE EL BACKEND DEJA DE VERDAD, no una lista escrita a mano.
             * Las rutas generadas salen del propio generador y las heredadas
             * del scaffold se declaran aparte, con `{slug}` donde el nombre
             * lo decide el modulo. La lista anterior nombraba tres archivos de
             * la receta de servicios que la generacion BORRA, asi que un
             * agente que la siguiera iba a buscar archivos inexistentes.
             */
            'workspace_files' => self::workspaceFiles('staff_crud'),
            'workspace_files_removed' => self::templatePiecesRemoved('staff_crud'),
            'acceptance' => [
                'scaffold_module con profile=staff_crud y module_spec genera los archivos coordinados; inspeccionarlos antes de editarlos.',
                'Usar $pdo ya entregado por router en vistas y actions; lib.php recibe PDO tipado.',
                'Conservar guard, ambos instaladores, navegación HTMX y respuestas de action.',
                'Usar CoreList/CoreForm/CoreAction/CorePines y data-action-feedback, nunca una alternativa HTML/CSS plana.',
                'Para relation usar únicamente target client|prospect, CoreEntitySelect y ModuleEntityRelationService; no consultar tablas core ni enviar un token al navegador.',
                'validate_module debe terminar sin errores antes de la instalación manual desde Módulos.',
                ...$capabilityPlan['acceptance'],
            ],
        ];
    }

    /** Piezas de la receta de servicios que la generacion retira del arbol. */
    private const TEMPLATE_PIECES_REMOVED = [
        'actions/create_servicio.php',
        'actions/update_servicio.php',
        'actions/save_ajustes.php',
        'views/servicios.php',
        'views/ajustes.php',
        'tools/{slug}_render_test.php',
    ];

    /**
     * El arbol COMPLETO del scaffold canonico, que es lo que recibe un perfil
     * guiado. Se declaraba como `['manifest.json', 'README.md']`, dos de
     * dieciocho: un agente que leyera la receta de un perfil guiado no sabia
     * que ya tenia guard, actions, vista, mount, los cuatro SQL y su propio
     * trinquete. Una prueba lo compara con un scaffold real.
     */
    private const TEMPLATE_CANONICAL_FILES = [
        'CHANGELOG.md',
        'README.md',
        'actions/_guard.php',
        'actions/create_servicio.php',
        'actions/save_ajustes.php',
        'actions/update_servicio.php',
        'db/install.mysql.sql',
        'db/install.sqlite.sql',
        'db/uninstall.mysql.sql',
        'db/uninstall.sqlite.sql',
        'lib.php',
        'manifest.json',
        'mounts/sidebar_link.php',
        'tools/{slug}_contract_test.php',
        'tools/{slug}_render_test.php',
        'views/ajustes.php',
        'views/partials/section_nav.php',
        'views/servicios.php',
    ];

    /** Piezas del scaffold canonico que sobreviven a la generacion. */
    private const TEMPLATE_PIECES_RETAINED = [
        'README.md',
        'CHANGELOG.md',
        'actions/_guard.php',
        'views/partials/section_nav.php',
        'tools/{slug}_contract_test.php',
    ];

    /**
     * CAPACIDADES QUE CAMBIAN LA RECETA. Una capability que no anade contrato,
     * punto de extension ni criterio no es una capability: es texto repetido.
     * Las cuatro publicadas aqui son las que el hito declara; cualquier otra
     * se devuelve en `requested_capabilities` y se anuncia como no reconocida,
     * para que el agente no la de por soportada.
     */
    private const CAPABILITIES = [
        'relations.client' => [
            'resources' => ['crm://developer/contracts/module.relations'],
            'acceptance' => 'Una relacion a cliente se declara en module_spec con type=relation y target=client; el modulo guarda solo el id en su tabla y la action lo vuelve a resolver con ModuleEntityRelationService.',
        ],
        'relations.prospect' => [
            'resources' => ['crm://developer/contracts/module.relations'],
            'acceptance' => 'Una relacion a prospecto se declara con target=prospect; un prospecto convertido son DOS contextos distintos, nunca una consulta implicita al cliente resultante.',
        ],
        'mount.client_profile' => [
            'resources' => ['crm://developer/contracts/module.hooks', 'crm://developer/guides/integration'],
            'extension_point' => 'client.profile.panels',
            'context' => ['module_mount_client_id'],
            'acceptance' => 'Un panel en la ficha de cliente se monta en client.profile.panels y lee module_mount_client_id del contexto; no consulta tablas core ni recibe el id por la URL.',
        ],
        'mount.prospect_profile' => [
            'resources' => ['crm://developer/contracts/module.hooks', 'crm://developer/guides/integration'],
            'extension_point' => 'prospect.profile.panels',
            // El point entrega TAMBIEN el id del cliente cuando el prospecto
            // ya se convirtio: son dos contextos, no una conversion implicita.
            'context' => ['module_mount_prospect_id', 'module_mount_client_id'],
            'acceptance' => 'Un panel en la ficha de prospecto se monta en prospect.profile.panels y lee module_mount_prospect_id; la conversion a cliente no traslada el panel por si sola.',
        ],
    ];

    /**
     * @param list<string> $base
     * @param list<string> $extra
     * @return list<string>
     */
    private static function mergeResources(array $base, array $extra): array
    {
        $merged = array_values(array_unique(array_merge($base, $extra)));
        sort($merged, SORT_STRING);
        return $merged;
    }

    /** @return list<string> */
    private static function workspaceFiles(string $profile): array
    {
        $files = array_merge(ModuleSpecWorkspaceGenerator::generatedPaths($profile), self::TEMPLATE_PIECES_RETAINED);
        sort($files, SORT_STRING);
        return array_values(array_unique($files));
    }

    /** @return list<string> */
    private static function templatePiecesRemoved(string $profile): array
    {
        $removed = self::TEMPLATE_PIECES_REMOVED;
        if ($profile === 'entity_profile_extension') {
            $removed[] = 'mounts/sidebar_link.php';
        }
        sort($removed, SORT_STRING);
        return array_values($removed);
    }

    /**
     * Lo que cada capacidad pedida anade a la receta.
     *
     * @param list<string> $capabilities
     * @return array<string,mixed>
     */
    private static function capabilityPlan(array $capabilities): array
    {
        $resources = [];
        $acceptance = [];
        $resolved = [];
        $unknown = [];
        foreach (array_unique($capabilities) as $capability) {
            if (!isset(self::CAPABILITIES[$capability])) {
                $unknown[] = $capability;
                continue;
            }
            $entry = self::CAPABILITIES[$capability];
            $resources = array_merge($resources, $entry['resources']);
            $acceptance[] = $entry['acceptance'];
            $resolved[$capability] = array_diff_key($entry, ['acceptance' => null]);
        }
        return [
            'resources' => $resources,
            'acceptance' => $acceptance,
            'resolved_capabilities' => $resolved,
            'unsupported_capabilities' => array_values($unknown),
        ];
    }

    /** @return array<string, mixed> */
    private static function guidedProfile(string $profile): array
    {
        $baseline = [
            'status' => 'guided_workspace',
            'generation' => ['available' => false, 'rule' => 'Este profile aún parte del scaffold canónico sin module_spec; adaptar sólo sus archivos dentro del workspace y no inventar generador, router o acceso al core.'],
            'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/rules/modules', 'crm://developer/guides/integration'],
            'workspace_files' => self::TEMPLATE_CANONICAL_FILES,
            'acceptance' => ['Leer todos los recursos específicos antes de scaffold_module.', 'Partir del scaffold canónico sin profile/module_spec y adaptar sólo el workspace del tenant.', 'Ejecutar validate_module antes de la instalación manual desde Módulos.'],
        ];

        return array_replace($baseline, match ($profile) {
            'dashboard_charts' => [
                'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/contracts/module.hooks', 'crm://developer/contracts/module.assets', 'crm://developer/contracts/module.ui', 'crm://developer/guides/hooks-and-mounts', 'crm://developer/guides/ui-stack'],
                'extension_points' => ['dashboard.widgets'],
                'acceptance' => ['El widget es compacto, funciona sin una ficha abierta y enlaza a una vista declarada para el detalle.', 'Para gráficas usar únicamente ECharts mediante module.assets; no cargar CDN ni crear dashboard paralelo.'],
            ],
            'entity_profile_extension' => [
                'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/contracts/module.core-capabilities', 'crm://developer/contracts/module.hooks', 'crm://developer/contracts/module.relations', 'crm://developer/contracts/module.ui', 'crm://developer/guides/core-capabilities', 'crm://developer/guides/hooks-and-mounts', 'crm://developer/guides/ui-stack'],
                'extension_points' => ['client.profile.panels', 'prospect.profile.panels', 'layout.widgets'],
                'acceptance' => ['Elegir sólo los panels de cliente/prospecto necesarios y consumir exactamente sus variables de contexto publicadas.', 'Una relación persiste únicamente el ID propio validado por module.relations; no consulta tablas core ni conserva labels.'],
            ],
            'calendar_provider' => [
                'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/contracts/module.core-capabilities', 'crm://developer/contracts/module.hooks', 'crm://developer/contracts/module.data', 'crm://developer/guides/core-capabilities', 'crm://developer/guides/hooks-and-mounts', 'crm://developer/guides/integration'],
                'extension_points' => ['calendar.providers'],
                'acceptance' => ['Proyectar sólo eventos propios dentro de month_start/month_end; calendar.providers no es un almacén ni crea tareas falsas.', 'Mantener la propiedad de datos en tablas propias y declarar las vistas/actions que permitan navegar al detalle.'],
            ],
            'settings_module' => [
                'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/contracts/module.hooks', 'crm://developer/contracts/module.ui', 'crm://developer/guides/hooks-and-mounts', 'crm://developer/guides/ui-stack'],
                'extension_points' => ['admin.settings.modules'],
                'acceptance' => ['Usar admin.settings.modules sólo para configuración administrativa real; no sustituye la navegación funcional del módulo.', 'Los campos y acciones reutilizan CoreForm/CoreAction y conservan CSRF, permiso y feedback HTMX.'],
            ],
            'media_module' => [
                'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/contracts/module.runtime', 'crm://developer/contracts/module.rules', 'crm://developer/contracts/module.ui', 'crm://developer/guides/media', 'crm://developer/guides/ui-stack'],
                'extension_points' => ['media.entity.access'],
                'acceptance' => ['Los ficheros persistentes usan el runtime de medios público; no viven en el directorio reemplazable del módulo.', 'FilePond o el selector de medios se consumen por su contrato; no crear storage, endpoint o vendor paralelo.'],
            ],
            'module_api_provider' => [
                'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/contracts/module.module-api', 'crm://developer/contracts/module.agent-runtime', 'crm://developer/contracts/module.rules', 'crm://developer/guides/module-api', 'crm://developer/guides/agent-runtime'],
                'extension_points' => ['ai.context.customer', 'ai.context.prospect', 'ai.context.ticket'],
                'acceptance' => ['Declarar sólo scopes y operaciones module_api que el módulo necesita; las actions staff no se promocionan a API por defecto.', 'El contexto IA resume negocio, riesgo y siguiente acción; no vuelca tablas, prompts internos ni secretos.'],
            ],
            'hybrid_custom' => [
                'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/contracts/module.communications', 'crm://developer/contracts/module.core-capabilities', 'crm://developer/contracts/module.data', 'crm://developer/contracts/module.hooks', 'crm://developer/contracts/module.ui', 'crm://developer/contracts/module.assets', 'crm://developer/guides/communications', 'crm://developer/guides/integration', 'crm://developer/guides/ui-stack', 'crm://developer/guides/core-capabilities'],
                'extension_points' => [],
                'acceptance' => ['Descomponer la intención en contracts y extension points públicos antes de escribir; hybrid_custom no omite manifiesto, scripts por driver ni validate_module.', 'Si la necesidad no aparece en el catálogo público, detenerse y solicitar una ampliación del contrato en vez de inferir internals.'],
            ],
            default => throw new RuntimeException('Perfil guiado de module_spec no reconocido.'),
        });
    }
}
