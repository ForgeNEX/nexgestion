<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\PortalSession;
use App\Api\Response;
use PDO;

require_once __DIR__ . '/../../actions/knowledge/_knowledge_utils.php';
require_once __DIR__ . '/../../actions/corechat/_common.php';
require_once __DIR__ . '/../../src/Tickets/ticket_notifications.php';
require_once __DIR__ . '/../../src/Tickets/ticket_message_renderer.php';
require_once __DIR__ . '/../../src/Mail/system_mail_template.php';

final class PortalResource
{
    public function __construct(private PDO $pdo)
    {
    }

    public function login(): never
    {
        $body = $this->jsonBody();
        Response::ok(PortalSession::login($this->pdo, (string) ($body['email'] ?? ''), (string) ($body['password'] ?? ''), (string) ($body['otp'] ?? '')), 'Sesión de portal iniciada');
    }

    public function me(): never
    {
        $session = PortalSession::requireClient();
        Response::ok([
            'id' => (int) ($session['client_id'] ?? 0),
            'name' => (string) ($session['name'] ?? ''),
            'email' => (string) ($session['email'] ?? ''),
            'expires_at' => (int) ($session['expires_at'] ?? 0),
            'audience' => 'portal',
        ]);
    }

    public function logout(): never
    {
        PortalSession::logout();
        Response::ok([], 'Sesión de portal cerrada');
    }

    public function summary(): never
    {
        $session = PortalSession::requireClient();
        $clientId = (int) ($session['client_id'] ?? 0);

        $tickets = $this->ticketCounters($clientId);
        $upcomingMeetings = 0;
        try {
            $stmt = $this->pdo->prepare("\n                SELECT COUNT(*)\n                FROM core_calendar_events\n                WHERE event_type = 'meeting'\n                  AND client_id = :client_id\n                  AND start_at >= CURRENT_TIMESTAMP\n            ");
            $stmt->execute([':client_id' => $clientId]);
            $upcomingMeetings = (int) $stmt->fetchColumn();
        } catch (\Throwable $exception) {
            error_log('Portal mobile summary meetings error: ' . $exception->getMessage());
        }

        Response::ok([
            'tickets' => $tickets,
            'upcoming_meetings' => $upcomingMeetings,
        ]);
    }

    public function tickets(): never
    {
        $session = PortalSession::requireClient();
        $clientId = (int) ($session['client_id'] ?? 0);
        $status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
        $allowedStatuses = ['all', 'open', 'answered_staff', 'answered_customer', 'closed'];
        if (!in_array($status, $allowedStatuses, true)) {
            Response::validation('El estado de ticket no es válido.');
        }

        $sql = "\n            SELECT id, subject, status, priority, created_at, updated_at\n            FROM mod_tickets\n            WHERE client_id = :client_id\n        ";
        $params = [':client_id' => $clientId];
        if ($status !== 'all') {
            $sql .= ' AND status = :status';
            $params[':status'] = $status;
        }
        $sql .= ' ORDER BY updated_at DESC, id DESC LIMIT 100';

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $items = array_map(static fn(array $ticket): array => [
                'id' => (int) ($ticket['id'] ?? 0),
                'title' => trim((string) ($ticket['subject'] ?? 'Ticket sin asunto')),
                'status' => strtolower(trim((string) ($ticket['status'] ?? 'open'))),
                'priority' => strtolower(trim((string) ($ticket['priority'] ?? 'normal'))),
                'created_at' => (string) ($ticket['created_at'] ?? ''),
                'updated_at' => (string) ($ticket['updated_at'] ?? ''),
            ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (\Throwable $exception) {
            error_log('Portal mobile tickets error: ' . $exception->getMessage());
            $items = [];
        }

        Response::ok([
            'items' => $items,
            'counters' => $this->ticketCounters($clientId),
        ]);
    }

    public function ticketShow(int $ticketId): never
    {
        $session = PortalSession::requireClient();
        $clientId = (int) ($session['client_id'] ?? 0);
        if ($ticketId <= 0) {
            Response::notFound('Ticket');
        }

        $stmt = $this->pdo->prepare("\n            SELECT id, subject, status, priority, created_at, updated_at\n            FROM mod_tickets\n            WHERE id = :id AND client_id = :client_id\n            LIMIT 1\n        ");
        $stmt->execute([':id' => $ticketId, ':client_id' => $clientId]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($ticket)) {
            Response::notFound('Ticket');
        }

        $messages = $this->pdo->prepare("\n            SELECT id, message, is_staff_reply, created_at\n            FROM mod_ticket_messages\n            WHERE ticket_id = :ticket_id\n            ORDER BY created_at ASC, id ASC\n        ");
        $messages->execute([':ticket_id' => $ticketId]);

        Response::ok([
            'id' => (int) ($ticket['id'] ?? 0),
            'title' => trim((string) ($ticket['subject'] ?? 'Ticket sin asunto')),
            'status' => strtolower(trim((string) ($ticket['status'] ?? 'open'))),
            'priority' => strtolower(trim((string) ($ticket['priority'] ?? 'normal'))),
            'created_at' => (string) ($ticket['created_at'] ?? ''),
            'updated_at' => (string) ($ticket['updated_at'] ?? ''),
            'messages' => array_map(static fn(array $message): array => [
                'id' => (int) ($message['id'] ?? 0),
                'message' => (string) ($message['message'] ?? ''),
                'message_text' => tickets_render_message_text((string) ($message['message'] ?? '')),
                'is_staff_reply' => (bool) ($message['is_staff_reply'] ?? false),
                'created_at' => (string) ($message['created_at'] ?? ''),
            ], $messages->fetchAll(PDO::FETCH_ASSOC) ?: []),
        ]);
    }

    public function ticketCreate(): never
    {
        $session = PortalSession::requireClient();
        $body = $this->jsonBody();
        $subject = trim((string) ($body['subject'] ?? ''));
        $message = trim((string) ($body['message'] ?? ''));
        $priority = strtolower(trim((string) ($body['priority'] ?? 'normal')));
        if (mb_strlen($subject, 'UTF-8') < 3 || mb_strlen($subject, 'UTF-8') > 180 || $message === '' || mb_strlen($message, 'UTF-8') > 4000) {
            Response::validation('El asunto debe tener entre 3 y 180 caracteres y el mensaje hasta 4000.');
        }
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
            Response::validation('La prioridad del ticket no es válida.');
        }
        $clientId = (int) ($session['client_id'] ?? 0);
        $prospectId = $this->service()->ensureProspectForContact(
            (string) ($session['name'] ?? ''),
            (string) ($session['email'] ?? ''),
            '',
            $clientId,
            'Portal'
        );
        try {
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare("INSERT INTO mod_tickets (client_id, prospect_id, guest_name, guest_email, subject, department, priority, status, source, created_at, updated_at) VALUES (:client_id, :prospect_id, :name, :email, :subject, 'Portal', :priority, 'open', 'Portal', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            $stmt->execute([':client_id' => $clientId, ':prospect_id' => $prospectId > 0 ? $prospectId : null, ':name' => (string) ($session['name'] ?? ''), ':email' => (string) ($session['email'] ?? ''), ':subject' => $subject, ':priority' => $priority]);
            $ticketId = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply, created_at) VALUES (:ticket_id, NULL, :message, 0, CURRENT_TIMESTAMP)')
                ->execute([':ticket_id' => $ticketId, ':message' => $message]);
            $this->pdo->commit();
            tickets_notify_new_from_client($this->pdo, $ticketId, $subject, (string) ($session['name'] ?? ''), (string) ($session['email'] ?? ''));
            $this->evaluateTicketTrigger('ticket.created', $ticketId, $clientId, $prospectId, $subject, $message, 'open', $session);
            Response::created(['id' => $ticketId], 'Ticket creado');
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Portal mobile ticket create error: ' . $exception->getMessage());
            Response::error('No se pudo crear el ticket.', 500);
        }
    }

    public function ticketPostMessage(int $ticketId): never
    {
        $session = PortalSession::requireClient();
        $body = $this->jsonBody();
        $message = trim((string) ($body['message'] ?? ''));
        if ($ticketId <= 0) Response::notFound('Ticket');
        if ($message === '' || mb_strlen($message, 'UTF-8') > 4000) Response::validation('El mensaje debe tener entre 1 y 4000 caracteres.');
        $clientId = (int) ($session['client_id'] ?? 0);
        $stmt = $this->pdo->prepare('SELECT subject, status, prospect_id FROM mod_tickets WHERE id = :id AND client_id = :client_id LIMIT 1');
        $stmt->execute([':id' => $ticketId, ':client_id' => $clientId]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($ticket)) Response::notFound('Ticket');
        if (strtolower((string) ($ticket['status'] ?? '')) === 'closed') Response::error('El ticket está cerrado.', 422);
        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare('INSERT INTO mod_ticket_messages (ticket_id, user_id, message, is_staff_reply, created_at) VALUES (:ticket_id, NULL, :message, 0, CURRENT_TIMESTAMP)')->execute([':ticket_id' => $ticketId, ':message' => $message]);
            $this->pdo->prepare("UPDATE mod_tickets SET status = 'answered_customer', updated_at = CURRENT_TIMESTAMP WHERE id = :id AND client_id = :client_id")->execute([':id' => $ticketId, ':client_id' => $clientId]);
            $this->pdo->commit();
            tickets_notify_client_reply($this->pdo, $ticketId, (string) ($ticket['subject'] ?? ''), (string) ($session['name'] ?? ''), (string) ($session['email'] ?? ''));
            $this->evaluateTicketTrigger('ticket.customer_replied', $ticketId, $clientId, (int) ($ticket['prospect_id'] ?? 0), (string) ($ticket['subject'] ?? ''), $message, 'answered_customer', $session);
            $this->evaluateTicketTrigger('ticket.status_changed', $ticketId, $clientId, (int) ($ticket['prospect_id'] ?? 0), (string) ($ticket['subject'] ?? ''), $message, 'answered_customer', $session);
            Response::created(['id' => $ticketId], 'Respuesta enviada');
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Portal mobile ticket reply error: ' . $exception->getMessage());
            Response::error('No se pudo enviar la respuesta.', 500);
        }
    }

    public function meetings(): never
    {
        $session = PortalSession::requireClient();
        $stmt = $this->pdo->prepare("SELECT id, title, description, location, start_at, end_at FROM core_calendar_events WHERE event_type = 'meeting' AND client_id = :client_id AND start_at >= CURRENT_TIMESTAMP ORDER BY start_at ASC, id ASC LIMIT 100");
        $stmt->execute([':client_id' => (int) ($session['client_id'] ?? 0)]);
        Response::ok(['items' => array_map(fn(array $row): array => $this->meetingPayload($row), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])]);
    }

    public function meetingShow(int $meetingId): never
    {
        $session = PortalSession::requireClient();
        $stmt = $this->pdo->prepare("SELECT id, title, description, location, start_at, end_at FROM core_calendar_events WHERE id = :id AND event_type = 'meeting' AND client_id = :client_id LIMIT 1");
        $stmt->execute([':id' => $meetingId, ':client_id' => (int) ($session['client_id'] ?? 0)]);
        $meeting = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($meeting)) Response::notFound('Reunión');
        Response::ok($this->meetingPayload($meeting));
    }

    /**
     * El portal lee las tablas de conocimiento, pero quien las prepara es
     * `KnowledgeDomainService`. Mientras `api/index.php` construia los 33
     * recursos en cada peticion, el constructor de `KnowledgeResource` lo hacia
     * por casualidad; construyendolos bajo demanda ese efecto ya no llega solo,
     * asi que el portal lo pide donde de verdad lo necesita. La funcion se
     * autoprotege con un estatico y no hace nada bajo SAPI web con
     * `CRM_INSTALLED`, de modo que el coste real es cero.
     */
    private function asegurarEsquemaConocimiento(): void
    {
        knowledge_bootstrap_schema($this->pdo);
    }

    public function knowledgePages(): never
    {
        $this->asegurarEsquemaConocimiento();
        $session = PortalSession::requireClient();
        $clientId = (int) ($session['client_id'] ?? 0);
        $search = trim((string) ($_GET['search'] ?? ''));
        if (mb_strlen($search, 'UTF-8') > 120) {
            Response::validation('La búsqueda es demasiado larga.');
        }

        try {
            $pages = knowledge_fetch_portal_pages($this->pdo, $clientId, ['search' => $search]);
        } catch (\Throwable $exception) {
            error_log('Portal mobile knowledge list error: ' . $exception->getMessage());
            $pages = [];
        }

        $items = array_map(static fn(array $page): array => [
            'id' => (int) ($page['id'] ?? 0),
            'title' => trim((string) ($page['title'] ?? 'Página')),
            'summary' => trim((string) ($page['summary'] ?? '')),
            'book_title' => trim((string) ($page['book_title'] ?? '')),
            'article_title' => trim((string) ($page['article_title'] ?? '')),
            'updated_at' => (string) ($page['updated_at'] ?? ''),
        ], array_slice($pages, 0, 100));

        Response::ok(['items' => $items]);
    }

    public function knowledgePage(int $pageId): never
    {
        $this->asegurarEsquemaConocimiento();
        $session = PortalSession::requireClient();
        $clientId = (int) ($session['client_id'] ?? 0);
        if ($pageId <= 0) {
            Response::notFound('Página');
        }

        try {
            if (!knowledge_client_can_access_page($this->pdo, $clientId, $pageId)) {
                Response::notFound('Página');
            }
            $pages = knowledge_fetch_portal_pages($this->pdo, $clientId);
            $page = null;
            foreach ($pages as $candidate) {
                if ((int) ($candidate['id'] ?? 0) === $pageId) {
                    $page = $candidate;
                    break;
                }
            }
            if (!is_array($page)) {
                Response::notFound('Página');
            }
            $steps = knowledge_fetch_page_steps($this->pdo, $pageId);
        } catch (\Throwable $exception) {
            error_log('Portal mobile knowledge page error: ' . $exception->getMessage());
            Response::notFound('Página');
        }

        Response::ok([
            'id' => $pageId,
            'title' => trim((string) ($page['title'] ?? 'Página')),
            'summary' => trim((string) ($page['summary'] ?? '')),
            'content_text' => trim((string) ($page['content_text'] ?? '')),
            'book_title' => trim((string) ($page['book_title'] ?? '')),
            'article_title' => trim((string) ($page['article_title'] ?? '')),
            'steps' => array_map(static fn(array $step): array => [
                'id' => (int) ($step['id'] ?? 0),
                'title' => trim((string) ($step['title'] ?? 'Paso')),
                'body' => trim((string) ($step['body'] ?? '')),
                'sort_order' => (int) ($step['sort_order'] ?? 0),
            ], $steps),
        ]);
    }

    public function chatTopics(): never
    {
        $session = PortalSession::requireClient();
        $status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
        if (!in_array($status, ['all', 'open', 'resolved', 'archived'], true)) {
            Response::validation('El estado de conversación no es válido.');
        }
        try {
            $items = corechat_fetch_topics_for_client($this->pdo, (int) ($session['client_id'] ?? 0), $status);
        } catch (\Throwable $exception) {
            error_log('Portal mobile chat topics error: ' . $exception->getMessage());
            $items = [];
        }
        Response::ok(['items' => $items]);
    }

    public function chatTopic(int $topicId): never
    {
        $session = PortalSession::requireClient();
        if ($topicId <= 0) {
            Response::notFound('Conversación');
        }
        $payload = corechat_fetch_client_topic_payload($this->pdo, (int) ($session['client_id'] ?? 0), $topicId);
        if (!($payload['ok'] ?? false)) {
            Response::notFound('Conversación');
        }
        unset($payload['ok']);
        Response::ok($payload);
    }

    public function chatPostMessage(int $topicId): never
    {
        $session = PortalSession::requireClient();
        if ($topicId <= 0) {
            Response::notFound('Conversación');
        }
        $body = $this->jsonBody();
        $message = trim((string) ($body['message'] ?? ''));
        if ($message === '' || mb_strlen($message, 'UTF-8') > 4000) {
            Response::validation('El mensaje debe tener entre 1 y 4000 caracteres.');
        }
        $result = corechat_post_client_message(
            $this->pdo,
            [
                'id' => (int) ($session['client_id'] ?? 0),
                'name' => (string) ($session['name'] ?? ''),
                'email' => (string) ($session['email'] ?? ''),
            ],
            $topicId,
            corechat_build_paragraph_doc_from_text($message)
        );
        if (!($result['ok'] ?? false)) {
            Response::error((string) ($result['error'] ?? 'No se pudo enviar el mensaje.'), 422);
        }
        unset($result['ok']);
        Response::created($result, 'Mensaje enviado');
    }

    public function budgets(): never
    {
        $session = PortalSession::requireClient();
        $stmt = $this->pdo->prepare("\n            SELECT id, title, document_label, status, total, currency, valid_until, created_at, updated_at\n            FROM core_budgets\n            WHERE client_id = :client_id\n            ORDER BY updated_at DESC, id DESC\n            LIMIT 100\n        ");
        try {
            $stmt->execute([':client_id' => (int) ($session['client_id'] ?? 0)]);
            $items = array_map(static fn(array $row): array => [
                'id' => (int) ($row['id'] ?? 0),
                'title' => trim((string) ($row['title'] ?? 'Presupuesto')),
                'label' => trim((string) ($row['document_label'] ?? 'Presupuesto')),
                'status' => strtolower(trim((string) ($row['status'] ?? 'draft'))),
                'total' => (float) ($row['total'] ?? 0),
                'currency' => (string) ($row['currency'] ?? 'EUR'),
                'valid_until' => (string) ($row['valid_until'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (\Throwable $exception) {
            error_log('Portal mobile budgets error: ' . $exception->getMessage());
            $items = [];
        }
        Response::ok(['items' => $items]);
    }

    public function budgetShow(int $budgetId): never
    {
        $session = PortalSession::requireClient();
        if ($budgetId <= 0) {
            Response::notFound('Presupuesto');
        }
        $clientId = (int) ($session['client_id'] ?? 0);
        $stmt = $this->pdo->prepare("\n            SELECT id, title, document_label, status, total, currency, valid_until, description, footer_terms, created_at, updated_at\n            FROM core_budgets\n            WHERE id = :id AND client_id = :client_id\n            LIMIT 1\n        ");
        $stmt->execute([':id' => $budgetId, ':client_id' => $clientId]);
        $budget = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($budget)) {
            Response::notFound('Presupuesto');
        }
        $itemsStmt = $this->pdo->prepare('SELECT concept, qty, unit_price, tax_percent, line_discount_pct, line_discount_amount, line_total FROM core_budget_items WHERE budget_id = :budget_id ORDER BY sort_order ASC, id ASC');
        $itemsStmt->execute([':budget_id' => $budgetId]);
        Response::ok([
            'id' => $budgetId,
            'title' => trim((string) ($budget['title'] ?? 'Presupuesto')),
            'label' => trim((string) ($budget['document_label'] ?? 'Presupuesto')),
            'status' => strtolower(trim((string) ($budget['status'] ?? 'draft'))),
            'total' => (float) ($budget['total'] ?? 0),
            'currency' => (string) ($budget['currency'] ?? 'EUR'),
            'valid_until' => (string) ($budget['valid_until'] ?? ''),
            'description' => trim((string) ($budget['description'] ?? '')),
            'footer_terms' => trim((string) ($budget['footer_terms'] ?? '')),
            'items' => array_map(static fn(array $item): array => [
                'concept' => (string) ($item['concept'] ?? ''),
                'qty' => (float) ($item['qty'] ?? 0),
                'unit_price' => (float) ($item['unit_price'] ?? 0),
                'tax_percent' => (float) ($item['tax_percent'] ?? 0),
                'line_total' => (float) ($item['line_total'] ?? 0),
            ], $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []),
        ]);
    }

    public function budgetDecision(int $budgetId): never
    {
        $session = PortalSession::requireClient();
        $body = $this->jsonBody();
        $decision = strtolower(trim((string) ($body['decision'] ?? '')));
        if (!in_array($decision, ['accept', 'reject'], true)) Response::validation('La decisión no es válida.');
        $clientId = (int) ($session['client_id'] ?? 0);
        $stmt = $this->pdo->prepare('SELECT id, title, document_label, status FROM core_budgets WHERE id = :id AND client_id = :client_id LIMIT 1');
        $stmt->execute([':id' => $budgetId, ':client_id' => $clientId]);
        $budget = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($budget)) Response::notFound('Presupuesto');
        if (strtolower(trim((string) ($budget['status'] ?? ''))) !== 'sent') Response::error('Solo se pueden aceptar o rechazar presupuestos enviados.', 422);
        $status = $decision === 'accept' ? 'accepted' : 'rejected';
        $this->pdo->prepare('UPDATE core_budgets SET status = :status, updated_by_user_id = 0, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND client_id = :client_id')
            ->execute([':status' => $status, ':id' => $budgetId, ':client_id' => $clientId]);
        $label = trim((string) ($budget['document_label'] ?? '')) ?: 'Presupuesto';
        $title = trim((string) ($budget['title'] ?? ''));
        $clientName = trim((string) ($session['name'] ?? '')) ?: 'Cliente';
        $action = $status === 'accepted' ? 'aceptado' : 'rechazado';
        $descriptor = $label . ' #' . $budgetId . ($title !== '' ? ' (' . $title . ')' : '');
        $message = $clientName . ' ha ' . $action . ' ' . mb_strtolower($descriptor, 'UTF-8') . '.';
        $href = 'router.php?view=propuestas_presupuestos&budget_id=' . $budgetId;
        foreach (tickets_admin_recipients($this->pdo) as $recipient) {
            if ((int) ($recipient['id'] ?? 0) > 0) core_notify((int) $recipient['id'], $message, $status === 'accepted' ? 'success' : 'warning', $href, ['source' => 'portal_budget_status', 'entity_type' => 'budget', 'entity_id' => $budgetId, 'budget_id' => $budgetId, 'client_id' => $clientId]);
            $email = strtolower(trim((string) ($recipient['email'] ?? '')));
            if ($email !== '') {
                $mailSubject = '[' . APP_NAME . '] ' . $label . ' ' . $action . ' por cliente';
                $mailText = $message . "\n\nCliente: " . $clientName . "\n" . $label . ': #' . $budgetId . ($title !== '' ? ' - ' . $title : '') . "\nAcceso: " . $href;
                $mailHtml = system_mail_render($this->pdo, [
                    'eyebrow' => 'Portal cliente',
                    'title' => $label . ' ' . $action,
                    'lead' => $message,
                    'accent' => $status === 'accepted' ? '#16a34a' : '#d97706',
                    'accent_soft' => $status === 'accepted' ? '#f0fdf4' : '#fffbeb',
                    'summary_rows' => [
                        ['label' => 'Cliente', 'value' => $clientName],
                        ['label' => $label, 'value' => '#' . $budgetId . ($title !== '' ? ' · ' . $title : '')],
                        ['label' => 'Decisión', 'value' => $action],
                    ],
                    'cta_label' => 'Abrir en el CRM',
                    'cta_url' => app_absolute_url($href, $this->pdo),
                    'footer_text' => 'Esta notificación se ha generado desde el portal del cliente.',
                ]);
                tickets_send_mail_safe($this->pdo, $email, $mailSubject, $mailText, (string) ($recipient['name'] ?? 'Staff'), $mailHtml);
            }
        }
        Response::ok(['id' => $budgetId, 'status' => $status], $status === 'accepted' ? 'Presupuesto aceptado' : 'Presupuesto rechazado');
    }

    /** @param array<string,mixed> $meeting @return array<string,mixed> */
    private function meetingPayload(array $meeting): array
    {
        $description = (string) ($meeting['description'] ?? '');
        $marker = '[[MEETING_META]]';
        $markerPosition = mb_strpos($description, $marker, 0, 'UTF-8');
        if ($markerPosition !== false) $description = trim(mb_substr($description, 0, $markerPosition, 'UTF-8'));
        return ['id' => (int) ($meeting['id'] ?? 0), 'title' => trim((string) ($meeting['title'] ?? 'Reunión')), 'description' => $description, 'location' => trim((string) ($meeting['location'] ?? '')), 'start_at' => (string) ($meeting['start_at'] ?? ''), 'end_at' => (string) ($meeting['end_at'] ?? '')];
    }

    /** @param array<string,mixed> $session */
    private function evaluateTicketTrigger(string $event, int $ticketId, int $clientId, int $prospectId, string $subject, string $message, string $status, array $session): void
    {
        try {
            $engine = new \App\Triggers\TriggerEngine($this->pdo);
            $engine->evaluate($event, ['ticket_id' => $ticketId, 'ticket' => ['id' => $ticketId, 'subject' => $subject, 'status' => $status, 'client_id' => $clientId, 'prospect_id' => $prospectId, 'guest_name' => (string) ($session['name'] ?? ''), 'guest_email' => (string) ($session['email'] ?? '')], 'client_id' => $clientId, 'prospect_id' => $prospectId, 'ticket_subject' => $subject, 'ticket_message' => $message, 'ticket_status' => $status, 'ticket_client_email' => (string) ($session['email'] ?? ''), 'ticket_client_name' => (string) ($session['name'] ?? '')]);
        } catch (\Throwable $exception) {
            error_log('Portal mobile trigger ' . $event . ' error: ' . $exception->getMessage());
        }
    }

    /** @return array{all:int,open:int,answered_staff:int,answered_customer:int,closed:int} */
    private function ticketCounters(int $clientId): array
    {
        $counters = ['all' => 0, 'open' => 0, 'answered_staff' => 0, 'answered_customer' => 0, 'closed' => 0];
        try {
            $stmt = $this->pdo->prepare('SELECT status, COUNT(*) AS total FROM mod_tickets WHERE client_id = :client_id GROUP BY status');
            $stmt->execute([':client_id' => $clientId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $status = strtolower(trim((string) ($row['status'] ?? 'open')));
                if (!array_key_exists($status, $counters) || $status === 'all') {
                    $status = 'open';
                }
                $count = (int) ($row['total'] ?? 0);
                $counters[$status] += $count;
                $counters['all'] += $count;
            }
        } catch (\Throwable $exception) {
            error_log('Portal mobile ticket counters error: ' . $exception->getMessage());
        }
        return $counters;
    }

    /** @return array<string,mixed> */
    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $decoded = json_decode(is_string($raw) ? $raw : '', true);
        return is_array($decoded) ? $decoded : [];
    }
}
