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

require_once $root . '/src/Agent/AgentManifestRegistry.php';

$reflection = new ReflectionClass(App\Agent\AgentManifestRegistry::class);
$registry = $reflection->newInstanceWithoutConstructor();
$definitionsMethod = $reflection->getMethod('coreActionDefinitions');
$definitions = $definitionsMethod->invoke($registry);
$byId = [];
foreach ($definitions as $definition) {
    if (is_array($definition) && trim((string) ($definition['id'] ?? '')) !== '') {
        $byId[(string) $definition['id']] = $definition;
    }
}

$actionSource = (string) file_get_contents($root . '/src/Agent/AgentActionService.php');

$expected = [
    'read_task_subtasks' => ['tasks:read', 'taskService()->fetchSubtasks'],
    'create_task_subtask' => ['tasks:write', 'taskService()->createSubtask'],
    'update_task_subtask' => ['tasks:write', 'taskService()->updateSubtask'],
    'read_task_thread' => ['tasks:read', 'taskService()->fetchThreadMessages'],
    'post_task_thread_message' => ['tasks:write', 'taskService()->postThreadMessage'],
    'update_task_due_date' => ['tasks:write', 'taskService()->updateDueDate'],
    'update_task_status' => ['tasks:write', 'taskService()->updateStatus'],
    'read_calendar_event' => ['calendar:read', 'calendarService()->fetchEventDetail'],
    'update_calendar_event' => ['calendar:write', 'calendarService()->updateEvent'],
    'move_calendar_event' => ['calendar:write', 'calendarService()->moveEvent'],
    'resize_calendar_event' => ['calendar:write', 'calendarService()->resizeEvent'],
    'read_ticket' => ['tickets:read', 'ticketService()->fetchTicketDetail'],
    'update_ticket_meta' => ['tickets:write', 'ticketService()->updateMeta'],
    'assign_ticket_tag' => ['tickets:write', 'ticketService()->assignTag'],
    'unassign_ticket_tag' => ['tickets:write', 'ticketService()->unassignTag'],
    'read_client' => ['clients:read', 'clientService()->fetchClientDetail'],
    'assign_client_tag' => ['clients:write', 'clientService()->assignTag'],
    'unassign_client_tag' => ['clients:write', 'clientService()->unassignTag'],
    'assign_client_staff' => ['clients:write', 'clientService()->assignStaff'],
    'unassign_client_staff' => ['clients:write', 'clientService()->unassignStaff'],
    'read_prospect' => ['prospects:read', 'prospectService()->fetchProspectDetail'],
    'assign_prospect_label' => ['prospects:write', 'prospectService()->assignLabel'],
    'unassign_prospect_label' => ['prospects:write', 'prospectService()->unassignLabel'],
    'update_prospect_followup' => ['prospects:write', 'prospectService()->updateFollowupStatus'],
    'list_booking_appointments' => ['booking:read', 'bookingService()->listAppointments'],
    'read_booking_appointment' => ['booking:read', 'bookingService()->fetchAppointmentDetail'],
    'create_booking_appointment' => ['booking:write', 'bookingService()->createAppointment'],
    'update_booking_appointment' => ['booking:write', 'bookingService()->updateAppointment'],
    'delete_booking_appointment' => ['booking:write', 'bookingService()->deleteAppointment'],
    'update_booking_appointment_status' => ['booking:write', 'bookingService()->setAppointmentStatus'],
    'move_booking_appointment' => ['booking:write', 'bookingService()->moveAppointment'],
    'resize_booking_appointment' => ['booking:write', 'bookingService()->resizeAppointment'],
    'read_booking_slots' => ['booking:read', 'bookingService()->availableSlots'],
    'list_commercial_documents' => ['commercial_documents:read', 'commercialDocumentService()->list'],
    'read_commercial_document' => ['commercial_documents:read', 'commercialDocumentService()->show'],
    'list_media_by_entity' => ['media:read', 'mediaLibrary()->listByEntity'],
    'read_media' => ['media:read', 'mediaLibrary()->findById'],
    'upload_media' => ['media:write', 'mediaLibrary()->upload'],
    'unlink_media' => ['media:write', 'mediaLibrary()->unlinkFromEntity'],
    'delete_media' => ['media:write', 'mediaLibrary()->delete'],
]; 

foreach ($expected as $actionId => [$scope, $serviceCall]) {
    $definition = $byId[$actionId] ?? null;
    $assert(is_array($definition), 'El catálogo declara ' . $actionId . '.');
    $assert(
        is_array($definition) && in_array($scope, (array) ($definition['required_scopes'] ?? []), true),
        $actionId . ' declara el scope ' . $scope . '.'
    );
    $assert(str_contains($actionSource, "'" . $actionId . "' => \$this->"), 'El dispatcher ejecuta ' . $actionId . '.');
    $assert(str_contains($actionSource, $serviceCall), $actionId . ' reutiliza ' . $serviceCall . '.');
}

$assert(
    str_contains($actionSource, "'read_task_subtasks'")
        && str_contains($actionSource, "'read_calendar_event'"),
    'La primera ampliación conserva superficies de lectura antes de mutar.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
