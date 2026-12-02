<?php
/**
 * Crea o actualiza una visita inmobiliaria y su evento en el calendario del core.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../../src/Application/Service/CalendarService.php';

use App\Application\Service\CalendarService;

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$propertyId = (int) ($_POST['property_id'] ?? 0);
$visitId = (int) ($_POST['visit_id'] ?? 0);
$calendarEventId = (int) ($_POST['calendar_event_id'] ?? 0);
$clientId = max(0, (int) ($_POST['client_id'] ?? 0));
$prospectId = max(0, (int) ($_POST['prospect_id'] ?? 0));
$agentUserId = max(0, (int) ($_POST['agent_user_id'] ?? 0));
$visitorName = trim((string) ($_POST['visitor_name'] ?? ''));
$visitorEmail = trim((string) ($_POST['visitor_email'] ?? ''));
$visitorPhone = trim((string) ($_POST['visitor_phone'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'scheduled'));
$resultValue = trim((string) ($_POST['result'] ?? ''));
$feedback = trim((string) ($_POST['feedback'] ?? ''));
$rating = (int) ($_POST['rating'] ?? 0);
$startAt = trim((string) ($_POST['start_at'] ?? ''));
$endAt = trim((string) ($_POST['end_at'] ?? ''));
$location = trim((string) ($_POST['location'] ?? ''));
$reminderPolicy = trim((string) ($_POST['reminder_policy'] ?? 'inherit'));
$reminderWindows = $_POST['reminder_windows'] ?? [];
$userId = isset($current_user_id) ? (int) $current_user_id : 0;
$statusOptions = re_get_visit_status_options();
$resultOptions = re_get_visit_result_options();

if (!re_property_exists($pdo, $propertyId)) {
    return ['ok' => false, 'error' => 'El inmueble seleccionado no existe.'];
}
if (!re_table_exists($pdo, 'core_calendar_events')) {
    return ['ok' => false, 'error' => 'El calendario del core no está disponible en esta instalación.'];
}
if (!isset($statusOptions[$status])) {
    $status = 'scheduled';
}
if (!array_key_exists($resultValue, $resultOptions)) {
    $resultValue = '';
}
$rating = $rating > 0 ? max(1, min(5, $rating)) : null;
if ($clientId > 0 && $prospectId > 0) {
    $prospectId = 0;
}
if ($agentUserId <= 0) {
    $agentUserId = $userId;
}

try {
    $propertyStmt = $pdo->prepare('SELECT title, address, city FROM mod_re_properties WHERE id = :id LIMIT 1');
    $propertyStmt->execute([':id' => $propertyId]);
    $property = $propertyStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $propertyTitle = trim((string) ($property['title'] ?? 'Inmueble #' . $propertyId));
    if ($visitorName === '') {
        if ($clientId > 0) {
            $stmt = $pdo->prepare('SELECT name FROM clients WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $clientId]);
            $visitorName = trim((string) ($stmt->fetchColumn() ?: ''));
        } elseif ($prospectId > 0) {
            $stmt = $pdo->prepare('SELECT name FROM prospects WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $prospectId]);
            $visitorName = trim((string) ($stmt->fetchColumn() ?: ''));
        }
    }
    if ($visitorName === '') {
        return ['ok' => false, 'error' => 'Indica el visitante o vincula un cliente/prospecto.'];
    }
    if ($startAt === '') {
        return ['ok' => false, 'error' => 'La fecha y hora de la visita son obligatorias.'];
    }
    if ($location === '') {
        $location = trim(implode(', ', array_filter([(string) ($property['address'] ?? ''), (string) ($property['city'] ?? '')])));
    }

    $eventDescription = 'Visitante: ' . $visitorName;
    if ($visitorEmail !== '') {
        $eventDescription .= ' · ' . $visitorEmail;
    }
    if ($visitorPhone !== '') {
        $eventDescription .= ' · ' . $visitorPhone;
    }
    if ($feedback !== '') {
        $eventDescription .= "\n\nFeedback: " . $feedback;
    }

    $eventPayload = [
        'event_type' => 'meeting',
        'title' => 'Visita · ' . $propertyTitle . ' · ' . $visitorName,
        'description' => $eventDescription,
        'location' => $location,
        'start_at' => $startAt,
        'end_at' => $endAt,
        'all_day' => 0,
        'color' => 'amber',
        'client_id' => $clientId > 0 ? $clientId : 0,
        'prospect_id' => $prospectId > 0 ? $prospectId : 0,
        'context_scope' => 'module',
        'context_scope_id' => $propertyId,
        'staff_user_ids' => $agentUserId > 0 ? [$agentUserId] : [],
        'meeting_duration_minutes' => 60,
        'reminder_policy' => $reminderPolicy,
        'reminder_windows' => $reminderWindows,
        'reminder_targets' => ['assignees', 'creator'],
        'visibility_scope' => 'shared',
    ];

    $calendar = new CalendarService($pdo);
    if ($calendarEventId > 0 || $visitId > 0) {
        if ($calendarEventId <= 0) {
            $lookup = $pdo->prepare('SELECT calendar_event_id FROM mod_re_property_visits WHERE id = :id AND property_id = :property_id LIMIT 1');
            $lookup->execute([':id' => $visitId, ':property_id' => $propertyId]);
            $calendarEventId = (int) ($lookup->fetchColumn() ?: 0);
        }
        if ($calendarEventId <= 0) {
            return ['ok' => false, 'error' => 'La visita no tiene evento de calendario asociado.'];
        }
        $calendarResult = $calendar->updateEvent($calendarEventId, $eventPayload, $userId);
    } else {
        $calendarResult = $calendar->createEvent($eventPayload, $userId);
    }
    if (!($calendarResult['ok'] ?? false)) {
        return ['ok' => false, 'error' => (string) ($calendarResult['error'] ?? 'No se pudo guardar la visita en el calendario.')];
    }
    $calendarEventId = (int) (($calendarResult['data']['id'] ?? 0));
    if ($calendarEventId <= 0) {
        return ['ok' => false, 'error' => 'El calendario no devolvió un evento válido.'];
    }

    $eventStatus = match ($status) {
        'cancelled' => 'cancelled',
        'completed', 'no_show' => 'completed',
        default => 'active',
    };
    $pdo->prepare('UPDATE core_calendar_events SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([
        ':status' => $eventStatus,
        ':id' => $calendarEventId,
    ]);

    if ($visitId > 0) {
        $stmt = $pdo->prepare('
            UPDATE mod_re_property_visits
            SET calendar_event_id = :calendar_event_id, client_id = :client_id, prospect_id = :prospect_id,
                agent_user_id = :agent_user_id, visitor_name = :visitor_name, visitor_email = :visitor_email,
                visitor_phone = :visitor_phone, status = :status, result = :result, feedback = :feedback,
                rating = :rating, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND property_id = :property_id
        ');
        $stmt->execute([
            ':id' => $visitId,
            ':property_id' => $propertyId,
            ':calendar_event_id' => $calendarEventId,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':agent_user_id' => $agentUserId > 0 ? $agentUserId : null,
            ':visitor_name' => $visitorName,
            ':visitor_email' => $visitorEmail !== '' ? $visitorEmail : null,
            ':visitor_phone' => $visitorPhone !== '' ? $visitorPhone : null,
            ':status' => $status,
            ':result' => $resultValue !== '' ? $resultValue : null,
            ':feedback' => $feedback !== '' ? $feedback : null,
            ':rating' => $rating,
        ]);
    } else {
        $stmt = $pdo->prepare('
            INSERT INTO mod_re_property_visits
                (property_id, calendar_event_id, client_id, prospect_id, agent_user_id, visitor_name, visitor_email, visitor_phone, status, result, feedback, rating, created_by_user_id)
            VALUES
                (:property_id, :calendar_event_id, :client_id, :prospect_id, :agent_user_id, :visitor_name, :visitor_email, :visitor_phone, :status, :result, :feedback, :rating, :created_by_user_id)
        ');
        $stmt->execute([
            ':property_id' => $propertyId,
            ':calendar_event_id' => $calendarEventId,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':agent_user_id' => $agentUserId > 0 ? $agentUserId : null,
            ':visitor_name' => $visitorName,
            ':visitor_email' => $visitorEmail !== '' ? $visitorEmail : null,
            ':visitor_phone' => $visitorPhone !== '' ? $visitorPhone : null,
            ':status' => $status,
            ':result' => $resultValue !== '' ? $resultValue : null,
            ':feedback' => $feedback !== '' ? $feedback : null,
            ':rating' => $rating,
            ':created_by_user_id' => $userId > 0 ? $userId : null,
        ]);
        $visitId = (int) $pdo->lastInsertId();
    }

    re_record_activity($pdo, $propertyId, 'visit_updated', 'Visita actualizada', $visitorName . ' · ' . ($statusOptions[$status] ?? $status), [
        'visit_id' => $visitId,
        'calendar_event_id' => $calendarEventId,
        'status' => $status,
        'result' => $resultValue,
    ], $userId);
    $_GET['id'] = $propertyId;
    return ['ok' => true, 'id' => $propertyId, 'visit_id' => $visitId, 'message' => 'Visita guardada y sincronizada con el calendario.'];
} catch (Throwable $e) {
    error_log('Error saving real_estate visit: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la visita.'];
}
