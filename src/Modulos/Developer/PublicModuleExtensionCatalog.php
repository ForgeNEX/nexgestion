<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

/**
 * Deliberately public UI assets and extension points for tenant modules.
 *
 * This is a compatibility contract, not an inventory of every dependency
 * present in the repository. Entries marked restricted or unavailable are
 * published so an external agent does not guess that a local vendor folder is
 * a supported module API.
 */
final class PublicModuleExtensionCatalog
{
    /** @return array<int, array<string, mixed>> */
    public static function assets(): array
    {
        return [
            self::asset('alpinejs', 'Alpine.js', 'public', 'global', 'window.Alpine', 'Interactividad declarativa ligera en fragmentos HTMX; registrar factories idempotentes.'),
            self::asset('auto-animate', 'AutoAnimate', 'public', 'wrapper', 'CoreAutoAnimate', 'Transiciones de listas; usar el wrapper del core.'),
            self::asset('canvas-confetti', 'canvas-confetti', 'public', 'asset_loader', 'CoreConfetti', 'Celebración puntual accesible; usar el wrapper del core.', 'confetti'),
            self::asset('core-qr', 'Core QR', 'public', 'asset_loader', 'CoreQr', 'Render de QR local.', 'qr'),
            self::asset('echarts', 'Apache ECharts', 'public', 'asset_loader', 'window.echarts', 'Único runtime de gráficas permitido.', 'echarts'),
            self::asset('editorjs', 'EditorJS', 'public', 'wrapper', 'CoreRichEditor', 'Edición de bloques; no cargar vendor ni CDN.', 'editorjs'),
            self::asset('filepond', 'FilePond', 'public', 'wrapper', 'CoreFilePond', 'Subidas a través del runtime de medios.', 'filepond'),
            self::asset('flatpickr', 'Flatpickr', 'public', 'wrapper', 'CoreDatepicker', 'Fechas y rangos localizados.', 'flatpickr'),
            self::asset('fullcalendar', 'FullCalendar', 'public', 'asset_loader', 'window.FullCalendar', 'Calendarios de vista; los eventos de dominio se proyectan por calendar.providers.', 'fullCalendar'),
            self::asset('gridstack', 'GridStack.js', 'public', 'asset_loader', 'window.GridStack', 'Grid interactivo; no sustituye layout.widgets.', 'gridstack'),
            self::asset('imask', 'IMask', 'public', 'wrapper', 'CoreMask', 'Máscaras y normalización de entradas.', 'imask'),
            self::asset('leaflet', 'Leaflet', 'public', 'wrapper', 'CoreGeoMap', 'Mapas mediante wrapper y carga local.', 'geo'),
            self::asset('lucide', 'Lucide Icons', 'public', 'global', 'CoreIcons', 'Iconos del shell; usar CoreIcons para el ciclo de render.'),
            self::asset('motion-one', 'Motion One', 'public', 'wrapper', 'CoreMotion', 'Animación accesible y reducida cuando corresponde.', 'motion'),
            self::asset('pineui', 'PineUI', 'public', 'wrapper', 'CorePines', 'Toasts, overlays, tabs y selects del shell; no usar PineUI raw.', null),
            self::asset('pwa', 'PWA del CRM', 'public', 'runtime_contract', null, 'El módulo convive con el runtime PWA existente; no registra otro service worker.'),
            self::asset('signature-pad', 'signature_pad', 'restricted', 'none', null, 'Existe vendor local, pero no hay contrato público de módulo ni loader estable.'),
            self::asset('spa', 'SPA/HTMX del CRM', 'public', 'runtime_contract', null, 'Inicializar de forma idempotente tras swaps HTMX; no crear una SPA paralela.'),
            self::asset('splitjs', 'split.js', 'public', 'wrapper', 'CoreSplit', 'Paneles divididos mediante wrapper del core.'),
            self::asset('tabulator', 'Tabulator', 'public', 'asset_loader', 'window.Tabulator', 'Tablas avanzadas con carga local.', 'tabulator'),
            self::asset('tagify', 'Tagify', 'public', 'wrapper', 'CoreTagify', 'Etiquetas y selección múltiple; no cargar vendor directamente.'),
            self::asset('tailwind', 'Tailwind CSS', 'public', 'shell', null, 'Usar tokens y clases permitidas por la guía UI; no compilar ni incluir Tailwind propio.'),
            self::asset('three', 'Three.js', 'public', 'wrapper', 'CoreThree', 'Visualización 3D bajo demanda mediante wrapper.', 'three'),
            self::asset('cal-heatmap', 'cal-heatmap', 'restricted', 'none', null, 'Vendor local sin API pública de módulos.'),
            self::asset('elfinder', 'elFinder', 'restricted', 'none', null, 'Integrado en producto; los módulos usan el contrato de Medios, no elFinder directo.'),
            self::asset('excalidraw', 'Excalidraw', 'restricted', 'none', null, 'Bundle de whiteboards del producto, sin loader ni contrato genérico de módulo.'),
            self::asset('grapesjs', 'GrapesJS', 'restricted', 'none', null, 'Vendor de producto sin contrato público de módulo.'),
            self::asset('listjs', 'List.js', 'unavailable', 'none', null, 'No está empaquetado como capacidad pública del runtime.'),
            self::asset('retejs', 'Rete.js', 'unavailable', 'none', null, 'No está empaquetado como capacidad pública del runtime.'),
            self::asset('tiptap', 'Tiptap', 'restricted', 'none', null, 'Dependencia de build sin API ni bundle público de módulos.'),
            self::asset('virtual-select', 'Virtual Select', 'unavailable', 'none', null, 'No está expuesto; usar CoreSelect o CoreTagify.'),
        ];
    }

    /** @return array<string, mixed> */
    private static function asset(string $id, string $name, string $availability, string $integration, ?string $api, string $rule, ?string $loaderKey = null): array
    {
        $public = $availability === 'public';
        return array_filter([
            'id' => $id,
            'name' => $name,
            'version' => 1,
            'availability' => $availability,
            'integration' => $integration,
            'api' => $api,
            'loader_key' => $loaderKey,
            'rule' => $rule,
            'input' => $public ? self::assetInput($integration, $loaderKey) : ['supported' => false],
            'output' => $public ? ['api' => $api, 'loader_key' => $loaderKey] : ['api' => null],
            'lifecycle' => self::assetLifecycle($integration, $public),
            'permission' => 'El asset no concede acceso: la vista, action o mount que lo use debe estar autorizado por el manifiesto.',
            'cardinality' => $integration === 'global' ? 'Una disponibilidad global del shell; no cargar ni inicializar duplicados.' : 'Una instancia por root de módulo cuando la primitive lo requiera.',
            'idempotency' => $public ? 'La inicialización debe ser segura tras cada swap HTMX y no duplicar listeners o instancias.' : 'No aplicable: el asset no es una API de módulo.',
            'error_policy' => $public ? 'Si la carga o la primitive falla, mostrar feedback del módulo y no usar CDN, vendor copiado ni fallback no publicado.' : 'Rechazar su uso; no sustituirlo por CDN, vendor copiado o acceso a internals.',
            'example' => self::assetExample($integration, $api, $loaderKey, $public),
            'incompatibilities' => $public ? ['No CDN.', 'No copiar vendor dentro del módulo.', 'No usar una API raw si el contrato exige wrapper.'] : ['No es una capacidad pública de módulo.'],
        ], static fn(mixed $value): bool => $value !== null);
    }

    /** @return array<string, mixed> */
    private static function assetInput(string $integration, ?string $loaderKey): array
    {
        return match ($integration) {
            'asset_loader' => ['loader' => 'window.CRMAssetLoader.load', 'loader_key' => $loaderKey],
            'wrapper' => ['root' => 'Root del fragmento declarado; usar el wrapper público indicado por api.'],
            'global' => ['runtime' => 'El shell ya publica la API; no incluir scripts.'],
            'shell' => ['runtime' => 'Tokens y clases del shell ya disponibles.'],
            'runtime_contract' => ['runtime' => 'Convivir con el runtime existente sin registrarlo de nuevo.'],
            default => [],
        };
    }

    private static function assetLifecycle(string $integration, bool $public): string
    {
        if (!$public) return 'No disponible para el ciclo de vida de módulos.';
        return match ($integration) {
            'asset_loader' => 'Cargar de forma diferible antes de consumir la API y montar de nuevo sólo dentro del root recibido tras HTMX.',
            'wrapper' => 'El wrapper gestiona vendor y ciclo de vida; montar o remount sólo en el root del fragmento.',
            'global' => 'Disponible durante la vida del shell; no insertar scripts ni listeners globales repetidos.',
            'shell' => 'Disponible durante la vida del shell; usar tokens y clases sin compilar CSS propio.',
            'runtime_contract' => 'El core es dueño del runtime; el módulo sólo se adapta a sus swaps y eventos públicos.',
            default => 'Consultar la guía UI antes de usarlo.',
        };
    }

    /** @return array<string, mixed> */
    private static function assetExample(string $integration, ?string $api, ?string $loaderKey, bool $public): array
    {
        if (!$public) return ['supported' => false];
        if ($integration === 'asset_loader') {
            return ['before_use' => "await window.CRMAssetLoader.load('{$loaderKey}');", 'then_use' => $api ?? 'Usar la API pública documentada.'];
        }
        return ['then_use' => $api !== null ? "Usar {$api} sólo desde el root del fragmento." : 'Usar el contrato del shell sin registrar un runtime alternativo.'];
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    public static function extensionPoints(): array
    {
        return [
            'mounts' => [
                self::point('sidebar.main', 'mount', 'Acceso principal del módulo en el sidebar staff.', ['module_mount', 'module_mount_point', 'module_mount_target', 'module_mount_swap']),
                self::point('dashboard.widgets', 'mount', 'KPI o resumen compacto en el dashboard.', ['module_mount', 'module_mount_point', 'module_mount_widget_id', 'module_mount_target', 'module_mount_swap']),
                self::point('client.profile.panels', 'mount', 'Panel o pestaña contextual en el 360 de cliente.', ['module_mount', 'module_mount_point', 'module_mount_tab_id', 'module_mount_client', 'module_mount_client_id', 'module_mount_profile_pagination_url', 'module_mount_target', 'module_mount_swap']),
                self::point('prospect.profile.panels', 'mount', 'Panel o pestaña contextual del prospecto; puede informar el cliente convertido.', ['module_mount', 'module_mount_point', 'module_mount_tab_id', 'module_mount_prospect_id', 'module_mount_client_id', 'module_mount_target', 'module_mount_swap']),
                self::point('layout.widgets', 'mount', 'Widget reubicable dentro del layout de cliente.', ['module_mount', 'module_mount_point', 'module_mount_client', 'module_mount_client_id', 'module_mount_target', 'module_mount_swap']),
                self::point('admin.settings.modules', 'mount', 'Configuración administrativa real del módulo.', ['module_mount', 'module_mount_point', 'module_mount_target', 'module_mount_swap']),
                self::point('reports.catalog', 'mount', 'Entrada declarativa en el catálogo de informes.', ['module_mount', 'module_mount_point']),
                self::point('topbar.actions', 'mount', 'Acción visible de la barra superior.', ['module_mount', 'module_mount_point']),
                self::point('topbar.icons', 'mount', 'Icono de estado o acción de la barra superior.', ['module_mount', 'module_mount_point']),
            ],
            'providers' => [
                self::point('calendar.providers', 'provider', 'Proyección de eventos del módulo; limitar la consulta a month_start/month_end.', ['calendar_provider_context']),
            ],
            'hooks' => [
                self::point('after_client_create', 'hook', 'Reacción posterior a alta de cliente.', []),
                self::point('after_client_note_create', 'hook', 'Reacción posterior a nota de cliente.', []),
                self::point('after_task_create', 'hook', 'Reacción posterior a tarea real.', []),
                self::point('ai.context.customer', 'hook', 'Contexto IA compacto y accionable del cliente.', []),
                self::point('ai.context.prospect', 'hook', 'Contexto IA compacto y accionable del prospecto.', []),
                self::point('ai.context.ticket', 'hook', 'Contexto IA sobre ticket relacionado.', []),
                self::point('client.form.fields', 'hook', 'Campos declarados dentro del formulario de cliente.', []),
                self::point('client_360_tabs', 'hook', 'Contenido o señales para tabs del 360 de cliente.', []),
                self::point('client_profile_signals', 'hook', 'Señales de perfil de cliente.', []),
                self::point('dashboard_widgets', 'hook', 'Registro semántico de widgets de dashboard.', []),
                self::point('media.entity.access', 'hook', 'Decisión de acceso a medios por entidad.', []),
                self::point('module.lifecycle.collect', 'hook', 'Recolección durante ciclo de vida del módulo.', []),
                self::point('on_prospect_converted', 'hook', 'Reacción a conversión prospecto a cliente.', []),
                self::point('prospect_360_tabs', 'hook', 'Contenido o señales para tabs del 360 de prospecto.', []),
                self::point('prospect_profile_signals', 'hook', 'Señales de perfil de prospecto.', []),
                self::point('user_profile_cards', 'hook', 'Tarjetas contextuales del perfil de usuario.', []),
            ],
        ];
    }

    /** @param array<int, string> $context */
    private static function point(string $id, string $kind, string $purpose, array $context): array
    {
        $isHook = $kind === 'hook';
        return [
            'id' => $id,
            'version' => 1,
            'kind' => $kind,
            'manifest_key' => $isHook ? 'hooks[]' : 'mounts[]',
            'purpose' => $purpose,
            'context_variables' => $context,
            'input' => $isHook
                ? ['manifest_fields' => ['id', 'anchor', 'file'], 'context_variables' => $context]
                : ['manifest_fields' => ['id', 'point', 'file', 'permission?', 'order?'], 'context_variables' => $context],
            'output' => match ($kind) {
                'mount' => ['type' => 'fragment_html', 'rule' => 'Renderizar sólo dentro de la superficie core que entrega el contexto.'],
                'provider' => ['type' => 'calendar_provider_events', 'variable' => 'calendar_provider_events'],
                default => ['type' => 'side_effect_or_context_enrichment', 'rule' => 'El hook no define una respuesta HTTP ni una ruta nueva.'],
            },
            'lifecycle' => match ($kind) {
                'mount' => 'Se resuelve cuando la superficie core correspondiente se renderiza para un módulo instalado, habilitado y accesible.',
                'provider' => 'Se ejecuta al pedir eventos de calendario con month_start, month_end y PDO del tenant; es una proyección, no un calendario paralelo.',
                default => 'Se carga al disparar el anchor declarado; los callbacks se ordenan por priority y secuencia.',
            },
            'permission' => $isHook
                ? 'No otorga acceso directo: el core dispara el hook desde un flujo ya autorizado.'
                : 'El módulo debe ser accesible y, si manifest.permission se declara, GestorModulos filtra por ese permiso antes de incluir el fragmento.',
            'cardinality' => $isHook
                ? 'Un id por módulo y anchor; entradas duplicadas se rechazan en validación.'
                : 'Un id por módulo y point; entradas duplicadas se rechazan en validación.',
            'idempotency' => $isHook
                ? 'No se garantiza ejecución única: el callback debe hacer sus efectos idempotentes.'
                : 'El fragmento puede llegar tras HTMX: inicializar sólo en su root y de forma idempotente.',
            'error_policy' => match ($kind) {
                'hook' => 'El core captura el error del callback y lo registra; no debe romper el flujo que disparó el anchor.',
                'provider' => 'Un provider inválido o que falla se omite; no debe bloquear los eventos core.',
                default => 'Un mount sin acceso, inválido o no declarable no se renderiza; no crear un fallback fuera del manifest.',
            },
            'example' => $isHook
                ? ['manifest' => ['id' => 'mi_hook', 'anchor' => $id, 'file' => 'mi_hook.php']]
                : ['manifest' => ['id' => 'mi_extension', 'point' => $id, 'file' => 'mi_extension.php']],
            'incompatibilities' => $isHook
                ? ['No crear rutas, dispatchers ni respuestas HTTP desde el hook.']
                : ['No incluir la misma navegación como vista menu:true y mount sidebar.main.', 'No asumir variables fuera de context_variables.'],
        ];
    }
}
