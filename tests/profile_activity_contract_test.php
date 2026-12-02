<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$service = (string) file_get_contents($root . '/src/Application/Service/ProfileActivityService.php');
$hub = (string) file_get_contents($root . '/views/partials/profile_activity_hub.php');
$collectionStyles = (string) file_get_contents($root . '/views/partials/profile_collection_styles.php');
$pagination = (string) file_get_contents($root . '/views/partials/profile_pagination.php');
$mailThreadsPanel = (string) file_get_contents($root . '/views/partials/entity_mail_threads_panel.php');
$bookingClientMount = (string) file_get_contents($root . '/mounts/booking_client_panel.php');
$mailMonitoring = (string) file_get_contents($root . '/src/Mail/MailMonitoringService.php');
$clientRepository = (string) file_get_contents($root . '/src/Infrastructure/Repository/ClientRepository.php');
$clientView = (string) file_get_contents($root . '/views/partials/clientes/detalle.php');
$prospectView = (string) file_get_contents($root . '/views/prospectos.php');
$ticketsView = (string) file_get_contents($root . '/views/tickets.php');
$tasksView = (string) file_get_contents($root . '/views/tareas.php');
$agent = (string) file_get_contents($root . '/src/Agent/AgentActionService.php');
$agentProtocols = (string) file_get_contents($root . '/src/Agent/AgentOperationProtocolRegistry.php');
$agentWorkspace = (string) file_get_contents($root . '/src/Agent/AgentWorkspaceService.php');
$clientService = (string) file_get_contents($root . '/src/Application/Service/ClientService.php');
$prospectService = (string) file_get_contents($root . '/src/Application/Service/ProspectService.php');
$sqliteMigration = (string) file_get_contents($root . '/db/migrations/sqlite/20260807_000139_add_crm_interaction_source_refs.sql');
$mysqlMigration = (string) file_get_contents($root . '/db/migrations/mysql/20260807_000139_add_crm_interaction_source_refs.sql');

$assert(str_contains($service, 'class ProfileActivityService'), 'Existe el read model común de actividad de perfil.');
$assert(str_contains($service, 'FROM core_notes') && str_contains($service, 'FROM crm_interactions'), 'El read model combina notas core e interacciones.');
$assert(str_contains($hub, 'Centro de actividad'), 'La parcial publica el Centro de actividad.');
$assert(str_contains($hub, "'note' => 'Notas'") && str_contains($hub, "'interaction' => 'Interacciones'"), 'El hub ofrece filtros de notas e interacciones.');
$assert(str_contains($clientView, "profile_activity_hub.php") && !str_contains($clientView, "'activity_hub' => 'Centro de actividad'"), 'Cliente 360 monta la actividad en pestañas y no como widget obligatorio.');
$assert(str_contains($clientView, "'notas' => 'Notas'") && str_contains($clientView, "'interacciones' => 'Interacciones'"), 'Cliente 360 ofrece pestañas estables de Notas e Interacciones.');
$assert(str_contains($clientView, "\$profile_activity_mode = 'notes'") && str_contains($clientView, "\$profile_activity_mode = 'interactions'"), 'Cada pestaña filtra su tipo de actividad sin mezclar notas e interacciones.');
$assert(str_contains($clientView, 'data-client-interaction-open="1"') && str_contains($clientView, 'id="client-open-interaction-modal"'), 'El CTA del hero abre la interacción desde el contexto del perfil.');
$assert(str_contains($clientView, "include __DIR__ . '/../module_hero.php';") && str_contains($clientView, "'client-profile-hero'"), 'Cliente 360 reutiliza el core hero para contener sus acciones.');
$assert(str_contains($clientView, 'data-client-open-dialog="tags"') && str_contains($clientView, 'data-client-open-dialog="staff"') && str_contains($clientView, 'id="client-sidebar-media"'), 'Las acciones auxiliares quedan bajo el nombre del perfil.');
$assert(!str_contains($clientView, 'id="client-sidebar-interaction"'), 'La interacción deja de duplicarse como botón lateral.');
$assert(str_contains($clientView, 'clientProfileDialogsBound') && str_contains($clientView, '[data-client-interaction-open="1"], #client-open-interaction-modal'), 'Los diálogos usan binding delegado y sobreviven a swaps HTMX.');
$assert(str_contains($prospectView, "profile_activity_hub.php") && str_contains($prospectView, "'notas' => 'Notas'") && str_contains($prospectView, "'interacciones' => 'Interacciones'"), 'Prospecto 360 reutiliza el hub común dentro de las pestañas de perfil.');
$assert(str_contains($prospectView, "id=\"prospect-360-tabs\"") && str_contains($prospectView, "prospect_360_tabs"), 'Lead 360 expone las pestañas superiores y su hook modular como Cliente 360.');
$assert(str_contains($prospectView, "if (\$prospect_tab === 'vista_general')") && str_contains($prospectView, "if (\$prospect_tab !== 'vista_general')"), 'Las pestañas se aíslan estructuralmente de los widgets de Vista General al cambiar de sección.');
$assert(!str_contains($prospectView, 'id="prospect-profile-connections"'), 'Lead 360 no duplica las conexiones en un bloque lateral ajeno al patrón de Cliente 360.');
$assert(str_contains($prospectView, "include __DIR__ . '/partials/module_hero.php';") && str_contains($prospectView, 'id="prospect-open-interaction-modal"'), 'Lead 360 reutiliza el core hero y expone su CTA de interacción.');
$assert(str_contains($prospectView, "id=\"prospect-360-tabs\"") && str_contains($prospectView, "profile_activity_hub.php"), 'Lead 360 mantiene sus conexiones en navegación y actividad de perfil.');
$assert(str_contains($prospectView, 'view=tareas&modo=lista&prospect_id=') && str_contains($prospectView, 'view=notas&modo=lista&prospect_id=') && str_contains($prospectView, 'view=tickets&modo=lista&prospect_id='), 'Las conexiones del Lead apuntan a tareas, notas y tickets filtrados por prospecto.');
$assert(str_contains($prospectView, '$detail_ticket_summary') && str_contains($prospectView, 'FROM mod_tickets'), 'Lead 360 resume los tickets vinculados, incluidos los de un cliente convertido.');
$assert(str_contains($ticketsView, '$ticketProspectFilter') && str_contains($ticketsView, 't.prospect_id = :prospect_filter'), 'El listado de tickets aplica el filtro de prospecto.');
$assert(str_contains($tasksView, '$prospectFilter') && str_contains($tasksView, 't.prospect_id = :prospect_filter_value'), 'El listado de tareas aplica el filtro de prospecto.');
$assert(str_contains($clientService, "str_starts_with(\$source, 'agent')") && str_contains($prospectService, "str_starts_with(\$source, 'agent')"), 'Cliente y prospecto conservan procedencias agenticas.');
$assert(str_contains($agent, "'source' => 'agent_ticket_reply'") && str_contains($agent, "recordTicketReplyInteraction"), 'Las respuestas agenticas de tickets proyectan actividad al perfil.');
$assert(str_contains($agentProtocols, "'crm_profile_operations'") && str_contains($agentProtocols, "'read_mail_thread'") && str_contains($agentProtocols, "'read_mail_attachment'") && str_contains($agentProtocols, "'read_ticket'") && str_contains($agentProtocols, "'update_ticket_meta'") && str_contains($agentProtocols, "'update_prospect_followup'"), 'Las revisiones y mutaciones operativas tienen protocolo explícito de actividad del perfil.');
$assert(str_contains($agent, "'source_ref' => \$this->protocolSourceRef(\$actionId, \$context)") && str_contains($agent, "'prospect_id'] = max(\$context['prospect_id'], (int) (\$ticketData['prospect_id'] ?? 0))"), 'Las notas agenticas conservan referencia de origen y resuelven también tickets ligados a prospectos.');
$assert(str_contains($service, 'buildNoteSourceLink') && str_contains($service, 'n.source_ref'), 'Las notas agenticas pueden enlazar al ticket o correo de origen desde el perfil.');
$assert(str_contains($service, 'category_color') && str_contains($service, 'core_note_categories') && str_contains($service, '#FDE68A'), 'Las notas de perfil exponen el color gestionado o el fallback visual del módulo Notas.');
$assert(str_contains($service, 'interaction_type') && str_contains($service, 'interaction_color') && str_contains($service, 'interactionColor'), 'Las interacciones de perfil exponen su tipo y color semántico desde el read model común.');
$assert(str_contains($service, 'countNotes') && str_contains($service, 'fetchNotesPage') && str_contains($service, 'countInteractions') && str_contains($service, 'fetchInteractionsPage'), 'El read model de perfil ofrece conteo y páginas server-side para notas e interacciones.');
$assert(str_contains($hub, 'profile-note-card') && str_contains($hub, 'data-profile-note-trigger="1"') && str_contains($hub, 'data-profile-note-surface="1"'), 'Las notas del perfil se presentan como tarjetas horizontales interactivas y sticky.');
$assert(str_contains($hub, 'profile-collection-card') && str_contains($hub, 'itemInteractionColor') && !str_contains($hub, 'data-profile-interaction-trigger'), 'Las interacciones del perfil reutilizan tarjetas coloreadas sin añadir modal por elemento.');
$assert(str_contains($hub, 'profile_pagination.php') && str_contains($hub, 'profileActivityPages'), 'El hub de actividad muestra paginación cuando la colección supera una página.');
$assert(str_contains($pagination, 'profile_page') && str_contains($pagination, 'hx-get') && str_contains($pagination, 'aria-label="Paginación'), 'El paginador común conserva navegación HTMX y semántica accesible.');
$assert(str_contains($collectionStyles, 'profile_collection_color') && str_contains($collectionStyles, 'profile-collection-card') && str_contains($collectionStyles, 'prefers-reduced-motion'), 'Las listas de perfil comparten una paleta server-side y respetan movimiento reducido.');
$assert(str_contains($clientView, 'profile_collection_styles.php') && str_contains($clientView, 'profile_collection_color') && str_contains($clientView, 'profile-collection-card'), 'Las tareas del cliente usan el tratamiento visual común y conservan el cambio de estado.');
$assert(str_contains($prospectView, 'profile_collection_styles.php') && str_contains($prospectView, 'profile_collection_color') && str_contains($prospectView, 'profile-collection-card'), 'Las tareas del prospecto usan el mismo tratamiento visual común.');
$assert(str_contains($bookingClientMount, 'profile_collection_styles.php') && str_contains($bookingClientMount, "profile_collection_color('appointment'") && str_contains($bookingClientMount, 'profile-collection-card'), 'El historial real de citas de Booking usa la misma superficie visual y colorea por estado.');
$assert(str_contains($clientView, 'fetchTasksPage') && str_contains($clientView, 'profile_pagination.php') && str_contains($clientView, "profile_collection_color('campaign'"), 'Cliente 360 pagina tareas y campañas y colorea la pestaña de campañas.');
$assert(str_contains($prospectView, 'LIMIT :limit OFFSET :offset') && str_contains($prospectView, 'profile_pagination.php') && str_contains($prospectView, "profile_collection_color('campaign'"), 'Lead 360 pagina tareas y campañas y colorea la pestaña de campañas.');
$assert(str_contains($prospectView, '$detail_tickets') && str_contains($prospectView, 'ticketStatusText') && str_contains($prospectView, "profile_pagination_label = 'tickets'"), 'Lead 360 muestra tickets identificables en lista con estado y paginación.');
$assert(str_contains($mailThreadsPanel, "'page' => \$mailThreadsPanelPage") && str_contains($mailThreadsPanel, 'profile-collection-card') && str_contains($mailThreadsPanel, 'profile_pagination.php'), 'La pestaña Correos pagina hilos y los colorea por estado o respuesta pendiente.');
$assert(str_contains($mailMonitoring, '$page = min($page, $pages)') && str_contains($mailMonitoring, 'LIMIT :limit OFFSET :offset'), 'El servicio de correo limita páginas fuera de rango antes de consultar.');
$assert(str_contains($clientRepository, 'countTasksForClient') && str_contains($clientRepository, 'fetchTasksPage') && str_contains($clientRepository, 'LIMIT :limit OFFSET :offset'), 'El repositorio de clientes ofrece tareas paginadas sin perder compatibilidad con el listado reciente.');
$assert(str_contains($bookingClientMount, 'LIMIT {$bookingPerPage} OFFSET {$offset}') && str_contains($bookingClientMount, 'profile_pagination.php'), 'Booking pagina citas del cliente y conserva el mount como widget independiente.');
$assert(str_contains($hub, 'showModal') && str_contains($hub, 'textContent') && str_contains($hub, 'aria-haspopup="dialog"'), 'El nombre de cada nota abre un modal accesible sin interpretar HTML del contenido.');
$assert(str_contains($service, 'source_entity_type') && str_contains($service, 'buildSourceLink'), 'El read model expone el origen navegable de cada interacción.');
$assert(str_contains($hub, 'data-mail-thread-open="1"') && str_contains($hub, 'source_url'), 'El hub permite abrir el correo o ticket de origen.');
$assert(str_contains($agentWorkspace, 'source_parent_type') && str_contains($agentWorkspace, 'source_ref'), 'Agentico recibe las referencias de origen al leer interacciones.');
$assert(str_contains($sqliteMigration, 'source_parent_id') && str_contains($sqliteMigration, 'idx_crm_interactions_source_entity'), 'SQLite incorpora referencias de origen e índices.');
$assert(str_contains($mysqlMigration, 'source_ref') && str_contains($mysqlMigration, 'idx_crm_interactions_source_parent'), 'MySQL incorpora referencias de origen e índices.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
