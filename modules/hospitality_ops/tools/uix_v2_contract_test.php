<?php

declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$targets = [
    'limpieza' => 'limpieza.php',
    'bloqueos' => 'bloqueos.php',
    'habitaciones' => 'habitaciones.php',
    'cobros' => 'cobros.php',
    'estancias' => 'estancias.php',
    'comunicaciones' => 'comunicaciones.php',
];

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
};

foreach ($targets as $name => $file) {
    $path = $moduleRoot . '/views/' . $file;
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('No se pudo leer ' . $path . '.');
    }

    $assert(str_contains($source, 'module_hero.php'), $name . ' compone ModuleHero.');
    $assert(str_contains($source, 'data-core-select-engine="native"'), $name . ' declara el motor nativo CoreSelect.');
    $assert(str_contains($source, "new ListDefinition("), $name . ' declara CoreList v2.');
    $assert(str_contains($source, "contractVersion: 'v2'"), $name . ' usa el contrato CoreList v2.');
    $assert(str_contains($source, 'core_list_complete.php'), $name . ' delega el chrome al compositor CoreList.');
    if (!in_array($name, ['habitaciones', 'estancias'], true)) {
        $assert(str_contains($source, 'data-core-list-row'), $name . ' expone filas semánticas CoreList.');
    }
    $assert(!str_contains($source, '<table class='), $name . ' no conserva armazón de tabla vanilla.');
}

foreach (['bloqueos', 'limpieza', 'cobros', 'estancias'] as $name) {
    $source = (string) file_get_contents($moduleRoot . '/views/' . $targets[$name]);
    $assert(str_contains($source, 'ListSearch::server('), $name . ' activa la búsqueda contractual de CoreList.');
    $assert(str_contains($source, 'new ListSort('), $name . ' activa el orden contractual de CoreList.');
    $assert(str_contains($source, 'ListPagination::paged('), $name . ' activa la paginación contractual de CoreList.');
    $assert(str_contains($source, 'hover:bg-neutral/50'), $name . ' ofrece respuesta visual al recorrer filas.');
}

$habitacionesColumns = (string) file_get_contents($moduleRoot . '/views/habitaciones.php');
$assert(str_contains($habitacionesColumns, "\$coreListRowsMode = 'columns'"), 'habitaciones adopta la estrategia declarativa columns.');
$assert(!str_contains($habitacionesColumns, '<tr data-core-list-row'), 'habitaciones no compone filas HTML locales.');
$assert(str_contains($habitacionesColumns, 'ListColumn::meta(') && str_contains($habitacionesColumns, 'ListAction('), 'habitaciones reutiliza celdas y acciones declarativas de CoreList.');

$estanciasColumns = (string) file_get_contents($moduleRoot . '/views/estancias.php');
$estanciasReservationList = substr($estanciasColumns, (int) strpos($estanciasColumns, "'hospitality-stays'"));
$assert(str_contains($estanciasColumns, "\$coreListRowsMode = 'columns'"), 'estancias adopta la estrategia declarativa columns.');
$assert(!str_contains($estanciasReservationList, '<tr data-core-list-row'), 'el listado de reservas no compone filas HTML locales.');
$assert(str_contains($estanciasColumns, 'ListAction::post(') && str_contains($estanciasColumns, "new ListAction('detail'") && str_contains($estanciasColumns, "new ListAction('edit'"), 'estancias declara navegación y mutaciones de reserva mediante acciones CoreList.');

foreach (['bloqueos', 'habitaciones'] as $name) {
    $source = file_get_contents($moduleRoot . '/views/' . $targets[$name]);
    $assert(is_string($source) && str_contains($source, 'data-core-pines-modal-root="1"'), $name . ' compone formularios contextuales con CorePines.');
    $assert(is_string($source) && str_contains($source, 'core-pines-modal__body'), $name . ' declara cuerpo desplazable CorePines.');
    $assert(is_string($source) && str_contains($source, 'core-pines-modal__footer'), $name . ' mantiene acciones visibles en el pie modal.');
}

$estanciasSource = (string) file_get_contents($moduleRoot . '/views/estancias.php');
$assert(str_contains($estanciasSource, 'data-hospitality-reservation-workspace="1"'), 'estancias compone el alta y edición en un espacio de trabajo integrado.');
$assert(str_contains($estanciasSource, 'hospitality-reservation-workspace-grid'), 'estancias distribuye formulario y calendario auxiliar en dos columnas amplias.');
$assert(!str_contains($estanciasSource, 'hospitality-stay-form-modal') && !str_contains($estanciasSource, 'data-core-pines-modal-root="1"'), 'estancias no encierra el planificador de reservas en un modal flotante.');
$assert(str_contains($estanciasSource, 'open_detail') && str_contains($estanciasSource, 'Ficha operativa'), 'estancias expone una ficha operativa de la reserva desde la lista.');
$assert(str_contains($estanciasSource, 'hospitality-reservation-detail-template') && str_contains($estanciasSource, 'openSlideover'), 'estancias monta la ficha operativa en el slideover contractual de CorePines.');
$assert(str_contains($estanciasSource, 'data-core-pines-tooltip="1"') && str_contains($estanciasSource, 'Abrir perfil CRM del huésped'), 'estancias ofrece tooltip CorePines para el contexto CRM del huésped.');
$assert(str_contains($estanciasSource, 'hospitality_ops_estancias.ver_codigo_acceso') && str_contains($estanciasSource, 'Código protegido'), 'estancias protege el PIN TTLock con el permiso granular de acceso.');
$assert(str_contains($estanciasSource, 'data-hospitality-copy') && str_contains($estanciasSource, 'wa.me/') && str_contains($estanciasSource, 'send_reservation_access_message'), 'estancias permite copiar instrucciones, abrir WhatsApp y enviar correo desde la ficha protegida.');

$accesos = (string) file_get_contents($moduleRoot . '/views/accesos.php');
$assert(str_contains($accesos, 'data-core-select-engine="native"'), 'accesos declara el motor nativo CoreSelect.');
$assert(substr_count($accesos, 'new ListDefinition(') >= 3, 'accesos compone dispositivos, credenciales y bitácora con CoreList v2.');
$assert(substr_count($accesos, "contractVersion: 'v2'") >= 3, 'accesos declara contratos CoreList v2 para sus listas estándar.');
$assert(substr_count($accesos, 'core_list_complete.php') >= 3, 'accesos delega las listas estándar al compositor CoreList.');
$assert(str_contains($accesos, 'hospitality-access-device-modal') && str_contains($accesos, 'hospitality-access-credential-modal'), 'accesos compone formularios estándar con CorePines.');
$assert(str_contains($accesos, 'create_access_device') && str_contains($accesos, 'update_access_device') && str_contains($accesos, 'delete_access_device'), 'accesos conserva alta, edición y eliminación de dispositivos.');
$assert(str_contains($accesos, "new ListColumn('unit', 'Unidad de referencia'") && str_contains($accesos, "new ListColumn('role', 'Tramo'") && str_contains($accesos, 'hx-confirm='), 'accesos aclara la referencia local, muestra el tramo y confirma su eliminación desde CoreList v2.');
$assert(str_contains($accesos, 'create_access_credential') && str_contains($accesos, 'revoke_access_credential'), 'accesos conserva alta y revocación de credenciales.');
$assert(str_contains($accesos, "'hospitality_ops_accesos.gestionar'") && str_contains($accesos, '$canManageAccess'), 'accesos oculta mutaciones según el mismo permiso gestionar que usan manifest y guards.');
$assert(substr_count($accesos, 'ui_field_classes(') >= 25, 'accesos adopta ui_field_classes() en los formularios y filtros nativos.');
$assert(substr_count($accesos, 'ui_button_classes(') >= 12, 'accesos adopta ui_button_classes() en los enlaces y acciones de formulario.');
$assert(!str_contains($accesos, 'onsubmit="return confirm('), 'accesos no duplica la confirmación HTMX con window.confirm().');
$assert(substr_count($accesos, 'ListPagination::paged(') >= 3, 'accesos pagina paquetes, cerraduras y credenciales de forma independiente.');
$assert(str_contains($accesos, "&access_tab=cerraduras', \$baseAdminUrl . '&access_tab=cerraduras"), 'la lista de cerraduras conserva su subvista durante la navegación HTMX.');
$assert(str_contains($accesos, "&access_tab=configuracion', \$baseAdminUrl . '&access_tab=configuracion"), 'la bitácora conserva Configuración durante la navegación HTMX.');

$uixContract = (string) file_get_contents($moduleRoot . '/views/partials/uix_contract.php');
$assert(str_contains($uixContract, 'md:group-hover:opacity-100') && str_contains($uixContract, 'data-core-list-column="actions"'), 'el compositor UIX revela acciones de CoreList en hover o foco, sin ocultarlas en táctil.');
$assert(str_contains($uixContract, 'table th[data-core-list-column]') && str_contains($uixContract, "header.classList.add('px-3')"), 'el compositor UIX alinea el sangrado de cabeceras CoreList con las celdas del módulo.');

foreach (['dashboard' => 'dashboard.php', 'calendario' => 'calendario.php', 'llegadas_salidas' => 'llegadas_salidas.php'] as $name => $file) {
    $source = (string) file_get_contents($moduleRoot . '/views/' . $file);
    $assert(str_contains($source, 'module_hero.php'), $name . ' compone ModuleHero.');
    $assert(str_contains($source, 'data-core-select-engine="native"'), $name . ' declara CoreSelect nativo cuando aplica.');
    $assert(str_contains($source, 'data-theme-surface="module"'), $name . ' declara superficie tematizable ThemeV2.');
}

$limpieza = (string) file_get_contents($moduleRoot . '/views/limpieza.php');
$assert(str_contains($limpieza, 'update_clean_status'), 'limpieza conserva la acción de actualización de estado.');
$assert(str_contains($limpieza, 'return_date'), 'limpieza conserva el retorno contextual de fecha.');

$bloqueos = (string) file_get_contents($moduleRoot . '/views/bloqueos.php');
$assert(str_contains($bloqueos, 'create_block') && str_contains($bloqueos, 'update_block'), 'bloqueos conserva creación y edición.');

$habitaciones = (string) file_get_contents($moduleRoot . '/views/habitaciones.php');
$propertyModal = (string) file_get_contents($moduleRoot . '/views/partials/property_form_modal.php');
$dashboard = (string) file_get_contents($moduleRoot . '/views/dashboard.php');
$assert(str_contains($dashboard, 'partials/property_form_modal.php') && str_contains($propertyModal, 'create_property'), 'Operaciones concentra creación y edición del alojamiento.');
$assert(!str_contains($habitaciones, 'hospitality-properties'), 'habitaciones no duplica un catálogo de propiedades.');
$assert(str_contains($habitaciones, 'create_unit') && str_contains($habitaciones, 'update_unit'), 'habitaciones conserva creación y edición de unidades.');

$cobros = (string) file_get_contents($moduleRoot . '/views/cobros.php');
$assert(str_contains($cobros, 'reconcile_payment_links'), 'cobros conserva la conciliación de links.');

$estancias = (string) file_get_contents($moduleRoot . '/views/estancias.php');
$assert(str_contains($estancias, 'create_reservation') && str_contains($estancias, 'update_reservation'), 'estancias conserva alta y edición de reservas.');
$assert(str_contains($estancias, 'create_payment_link') && str_contains($estancias, 'update_payment_link_status'), 'estancias conserva operaciones de links de cobro.');
$assert(str_contains($estancias, 'complete_checkin') && str_contains($estancias, 'complete_checkout') && str_contains($estancias, 'cancel_reservation'), 'estancias conserva transiciones operativas.');

$comunicaciones = (string) file_get_contents($moduleRoot . '/views/comunicaciones.php');
$assert(str_contains($comunicaciones, 'hospitality-message-templates') && str_contains($comunicaciones, 'hospitality-message-deliveries'), 'comunicaciones conserva sus listas estándar como superficies CoreList.');
$assert(str_contains($comunicaciones, 'resend_message_delivery'), 'comunicaciones conserva el reenvío de entregas.');
$assert(str_contains($comunicaciones, "ListSearch::server('template_q'") && str_contains($comunicaciones, "ListPagination::paged([5, 10, 25]"), 'comunicaciones completa CoreList para el catálogo de plantillas.');

echo "hospitality_ops_uix_v2_contract_test: OK\n";
