<?php
declare(strict_types=1);

namespace App\Agent;

use App\Application\Service\CalendarService;
use App\Application\Service\BookingService;
use App\Api\Settings;
use App\Application\Service\ClientService;
use App\Application\Service\CommercialDocumentService;
use App\Application\Service\ExpenseService;
use App\Application\Service\OutboundEmailService;
use App\Media\MediaLibrary;
use App\Forms\FormsDomainService;
use App\Mail\EmailAttachmentService;
use App\Mail\MailMonitoringService;
use App\Mail\MailThreadMutationService;
use App\Knowledge\KnowledgeDomainService;
use App\Extracciones\ExtractionService;
use App\Application\Service\ProspectService;
use App\Application\Service\TicketService;
use App\Application\Service\TaskService;
use App\Agent\AgentCoreChatService;
use App\Agent\AgentScopeResolver;
use PDO;
use Throwable;

require_once __DIR__ . '/../../actions/tareas/_task_utils.php';
require_once __DIR__ . '/../../actions/notas/_note_utils.php';
require_once __DIR__ . '/../../actions/mensajes/_dispatch_utils.php';
require_once __DIR__ . '/../Audit/audit.php';

class AgentActionService
{
    private ?CalendarService $calendarService = null;
    private ?BookingService $bookingService = null;
    private ?ProspectService $prospectService = null;
    private ?ClientService $clientService = null;
    private ?TicketService $ticketService = null;
    private ?CommercialDocumentService $commercialDocumentService = null;
    private ?MediaLibrary $mediaLibrary = null;
    private ?ExpenseService $expenseService = null;
    private ?OutboundEmailService $outboundEmailService = null;
    private ?FormsDomainService $formsDomainService = null;
    private ?KnowledgeDomainService $knowledgeDomainService = null;
    private ?ExtractionService $extractionService = null;
    private ?TaskService $taskService = null;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function execute(string $actionId, array $payload): array
    {
        $actionId = strtolower(trim($actionId));
        $result = match ($actionId) {
            'summarize_corechat_topic' => $this->summarizeCoreChatTopic($payload),
            'post_corechat_message' => $this->postCoreChatMessage($payload),
            'post_corechat_topic_summary' => $this->postCoreChatTopicSummary($payload),
            'create_corechat_channel' => $this->createCoreChatChannel($payload),
            'rename_corechat_channel' => $this->renameCoreChatChannel($payload),
            'archive_corechat_channel' => $this->archiveCoreChatChannel($payload),
            'delete_corechat_channel' => $this->deleteCoreChatChannel($payload),
            'create_corechat_topic' => $this->createCoreChatTopic($payload),
            'rename_corechat_topic' => $this->renameCoreChatTopic($payload),
            'archive_corechat_topic' => $this->archiveCoreChatTopic($payload),
            'delete_corechat_topic' => $this->deleteCoreChatTopic($payload),
            'move_corechat_topic' => $this->moveCoreChatTopic($payload),
            'set_corechat_topic_status' => $this->setCoreChatTopicStatus($payload),
            'set_corechat_topic_follow_mode' => $this->setCoreChatTopicFollowMode($payload),
            'create_corechat_task' => $this->createCoreChatTask($payload),
            'edit_corechat_message' => $this->editCoreChatMessage($payload),
            'delete_corechat_message' => $this->deleteCoreChatMessage($payload),
            'support_corechat_message' => $this->supportCoreChatMessage($payload),
            'favorite_corechat_message' => $this->favoriteCoreChatMessage($payload),
            'run_corechat_command' => $this->runCoreChatCommand($payload),
            'list_mail_threads' => $this->listMailThreads($payload),
            'read_mail_thread' => $this->readMailThread($payload),
            'read_mail_message' => $this->readMailMessage($payload),
            'read_mail_attachment' => $this->readMailAttachment($payload),
            'reply_mail_thread' => $this->replyMailThread($payload),
            'forward_mail_message' => $this->forwardMailMessage($payload),
            'assign_mail_thread' => $this->assignMailThread($payload),
            'link_mail_thread_to_entity' => $this->linkMailThreadToEntity($payload),
            'convert_mail_thread_to_ticket' => $this->convertMailThreadToTicket($payload),
            'link_mail_message_to_entity' => $this->linkMailMessageToEntity($payload),
            'convert_mail_message_to_ticket' => $this->convertMailMessageToTicket($payload),
            'create_and_send_proposal' => $this->createAndSendCommercialDocument('proposal', 'create_and_send_proposal', $payload),
            'create_and_send_budget' => $this->createAndSendCommercialDocument('budget', 'create_and_send_budget', $payload),
            'convert_proposal_to_budget_and_send' => $this->convertProposalToBudgetAndSend($payload),
            'convert_proposal_to_budget' => $this->convertProposalToBudget($payload),
            'create_proposal' => $this->createCommercialDocument('proposal', 'create_proposal', $payload),
            'create_budget' => $this->createCommercialDocument('budget', 'create_budget', $payload),
            'list_commercial_documents' => $this->listCommercialDocuments($payload),
            'read_commercial_document' => $this->readCommercialDocument($payload),
            'list_expenses' => $this->listExpenses($payload),
            'read_expense' => $this->readExpense($payload),
            'create_expense' => $this->createExpense($payload),
            'update_expense' => $this->updateExpense($payload),
            'delete_expense' => $this->deleteExpense($payload),
            'update_commercial_document_status' => $this->updateCommercialDocumentStatus($payload),
            'send_commercial_document' => $this->sendCommercialDocument($payload),
            'send_followup_email_and_log_interaction' => $this->sendFollowupEmailAndLogInteraction($payload),
            'send_email' => $this->sendEmail($payload),
            'list_campaigns' => $this->listCampaigns($payload),
            'read_campaign' => $this->readCampaign($payload),
            'create_campaign' => $this->createCampaign($payload),
            'update_campaign' => $this->updateCampaign($payload),
            'dispatch_campaign' => $this->dispatchCampaign($payload),
            'pause_campaign' => $this->controlCampaign($payload, 'pause'),
            'resume_campaign' => $this->controlCampaign($payload, 'resume'),
            'cancel_campaign' => $this->controlCampaign($payload, 'cancel'),
            'read_campaign_deliveries' => $this->readCampaignDeliveries($payload),
            'read_campaign_events' => $this->readCampaignEvents($payload),
            'list_form_templates' => $this->listFormTemplates($payload),
            'list_forms' => $this->listForms($payload),
            'read_form' => $this->readForm($payload),
            'create_form' => $this->createForm($payload),
            'update_form' => $this->updateForm($payload),
            'delete_form' => $this->deleteForm($payload),
            'duplicate_form' => $this->duplicateForm($payload),
            'publish_form' => $this->publishForm($payload),
            'create_form_public_link' => $this->createFormPublicLink($payload),
            'list_form_submissions' => $this->listFormSubmissions($payload),
            'read_form_submission' => $this->readFormSubmission($payload),
            'update_form_submission' => $this->updateFormSubmission($payload),
            'link_form_submission_entity' => $this->linkFormSubmissionEntity($payload),
            'list_knowledge_books' => $this->listKnowledgeBooks($payload),
            'read_knowledge_book' => $this->readKnowledgeBook($payload),
            'create_knowledge_book' => $this->createKnowledgeBook($payload),
            'update_knowledge_book' => $this->updateKnowledgeBook($payload),
            'delete_knowledge_book' => $this->deleteKnowledgeBook($payload),
            'save_knowledge_book_members' => $this->saveKnowledgeBookMembers($payload),
            'publish_knowledge_book_portal' => $this->publishKnowledgeBookPortal($payload),
            'list_knowledge_articles' => $this->listKnowledgeArticles($payload),
            'read_knowledge_article' => $this->readKnowledgeArticle($payload),
            'create_knowledge_article' => $this->createKnowledgeArticle($payload),
            'update_knowledge_article' => $this->updateKnowledgeArticle($payload),
            'delete_knowledge_article' => $this->deleteKnowledgeArticle($payload),
            'save_knowledge_article_members' => $this->saveKnowledgeArticleMembers($payload),
            'publish_knowledge_article_portal' => $this->publishKnowledgeArticlePortal($payload),
            'list_knowledge_pages' => $this->listKnowledgePages($payload),
            'read_knowledge_page' => $this->readKnowledgePage($payload),
            'create_knowledge_page' => $this->createKnowledgePage($payload),
            'update_knowledge_page' => $this->updateKnowledgePage($payload),
            'publish_knowledge_page' => $this->publishKnowledgePage($payload),
            'delete_knowledge_page' => $this->deleteKnowledgePage($payload),
            'save_knowledge_page_steps' => $this->saveKnowledgePageSteps($payload),
            'save_knowledge_page_tags' => $this->saveKnowledgePageTags($payload),
            'update_knowledge_page_order' => $this->updateKnowledgePageOrder($payload),
            'list_knowledge_page_revisions' => $this->listKnowledgePageRevisions($payload),
            'restore_knowledge_page_revision' => $this->restoreKnowledgePageRevision($payload),
            'upload_knowledge_page_attachment' => $this->uploadKnowledgePageAttachment($payload),
            'read_knowledge_page_attachment' => $this->readKnowledgePageAttachment($payload),
            'list_extractions' => $this->listExtractions($payload),
            'read_extraction' => $this->readExtraction($payload),
            'update_extraction' => $this->updateExtraction($payload),
            'register_extraction_contact_attempt' => $this->registerExtractionContactAttempt($payload),
            'create_client' => $this->createClient($payload),
            'read_client' => $this->readClient($payload),
            'assign_client_tag' => $this->assignClientTag($payload),
            'unassign_client_tag' => $this->unassignClientTag($payload),
            'assign_client_staff' => $this->assignClientStaff($payload),
            'unassign_client_staff' => $this->unassignClientStaff($payload),
            'create_prospect' => $this->createProspect($payload),
            'read_prospect' => $this->readProspect($payload),
            'assign_prospect_label' => $this->assignProspectLabel($payload),
            'unassign_prospect_label' => $this->unassignProspectLabel($payload),
            'update_prospect_followup' => $this->updateProspectFollowup($payload),
            'convert_prospect_and_create_task' => $this->convertProspectAndCreateTask($payload),
            'create_task' => $this->createTask($payload),
            'read_task_subtasks' => $this->readTaskSubtasks($payload),
            'create_task_subtask' => $this->createTaskSubtask($payload),
            'update_task_subtask' => $this->updateTaskSubtask($payload),
            'read_task_thread' => $this->readTaskThread($payload),
            'post_task_thread_message' => $this->postTaskThreadMessage($payload),
            'update_task_due_date' => $this->updateTaskDueDate($payload),
            'update_task_status' => $this->updateTaskStatus($payload),
            'create_note' => $this->createNote($payload),
            'list_media_by_entity' => $this->listMediaByEntity($payload),
            'read_media' => $this->readMedia($payload),
            'upload_media' => $this->uploadMedia($payload),
            'unlink_media' => $this->unlinkMedia($payload),
            'delete_media' => $this->deleteMedia($payload),
            'create_calendar_event' => $this->createCalendarEvent($payload),
            'read_calendar_event' => $this->readCalendarEvent($payload),
            'update_calendar_event' => $this->updateCalendarEvent($payload),
            'move_calendar_event' => $this->moveCalendarEvent($payload),
            'resize_calendar_event' => $this->resizeCalendarEvent($payload),
            'invite_event_participants' => $this->inviteEventParticipants($payload),
            'list_booking_appointments' => $this->listBookingAppointments($payload),
            'read_booking_appointment' => $this->readBookingAppointment($payload),
            'create_booking_appointment' => $this->createBookingAppointment($payload),
            'update_booking_appointment' => $this->updateBookingAppointment($payload),
            'delete_booking_appointment' => $this->deleteBookingAppointment($payload),
            'update_booking_appointment_status' => $this->updateBookingAppointmentStatus($payload),
            'move_booking_appointment' => $this->moveBookingAppointment($payload),
            'resize_booking_appointment' => $this->resizeBookingAppointment($payload),
            'read_booking_slots' => $this->readBookingSlots($payload),
            'move_prospect_stage' => $this->moveProspectStage($payload),
            'convert_prospect' => $this->convertProspect($payload),
            'log_interaction' => $this->logInteraction($payload),
            'reply_and_close_ticket' => $this->replyAndCloseTicket($payload),
            'reply_ticket' => $this->replyTicket($payload),
            'close_ticket' => $this->closeTicket($payload),
            'reopen_ticket' => $this->reopenTicket($payload),
            'read_ticket' => $this->readTicket($payload),
            'update_ticket_meta' => $this->updateTicketMeta($payload),
            'assign_ticket_tag' => $this->assignTicketTag($payload),
            'unassign_ticket_tag' => $this->unassignTicketTag($payload),
            default => $this->error('Acción agentica no soportada.', 404),
        };

        if (($result['ok'] ?? false) === true) {
            $result = $this->applyOperationProtocol($actionId, $payload, $result);
        }

        return $result;
    }

    private function listFormTemplates(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:read'])) {
            return $this->forbidden('Scope requerido: forms:read');
        }

        return $this->success('list_form_templates', 'form_template', null, [
            'items' => $this->formsDomain()->listTemplates(),
            '_canonical_url' => '/api/v1/forms/templates',
            '_preview_url' => '/admin.php?view=formularios_manage',
            '_ui_visible_in' => ['formularios'],
        ]);
    }

    private function listForms(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:read'])) {
            return $this->forbidden('Scope requerido: forms:read');
        }

        $result = $this->formsDomain()->listForms([
            'q' => (string) ($payload['q'] ?? ''),
            'status' => (string) ($payload['status'] ?? ''),
            'owner_user_id' => (int) ($payload['owner_user_id'] ?? 0),
            'page' => (int) ($payload['page'] ?? 1),
            'limit' => (int) ($payload['limit'] ?? 25),
        ]);

        return $this->success('list_forms', 'form', null, [
            'items' => $result['items'],
            'total' => (int) ($result['total'] ?? 0),
            'page' => (int) ($result['page'] ?? 1),
            'pages' => (int) ($result['pages'] ?? 1),
            'limit' => (int) ($result['limit'] ?? 25),
            '_canonical_url' => '/api/v1/forms',
            '_preview_url' => '/admin.php?view=formularios_manage',
            '_ui_visible_in' => ['formularios'],
        ]);
    }

    private function readForm(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:read'])) {
            return $this->forbidden('Scope requerido: forms:read');
        }
        $formId = max(0, (int) ($payload['form_id'] ?? $payload['id'] ?? 0));
        $form = $this->formsDomain()->getForm($formId);
        if (!$form) {
            return $this->error('Formulario no encontrado.', 404);
        }
        return $this->success('read_form', 'form', $formId, array_merge($form, [
            '_canonical_url' => '/api/v1/forms/' . $formId,
            '_preview_url' => '/admin.php?view=formularios_builder&id=' . $formId,
            '_ui_visible_in' => ['formularios'],
        ]));
    }

    private function createForm(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:write'])) {
            return $this->forbidden('Scope requerido: forms:write');
        }
        $result = $this->formsDomain()->createForm($payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo crear el formulario.'), (int) ($result['status'] ?? 400));
        }
        $formId = (int) (($result['data']['id'] ?? 0));
        return $this->success('create_form', 'form', $formId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/forms/' . $formId,
            '_preview_url' => '/admin.php?view=formularios_builder&id=' . $formId,
            '_ui_visible_in' => ['formularios'],
        ]), (int) ($result['status'] ?? 201));
    }

    private function updateForm(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:write'])) {
            return $this->forbidden('Scope requerido: forms:write');
        }
        $formId = max(0, (int) ($payload['form_id'] ?? $payload['id'] ?? 0));
        $result = $this->formsDomain()->updateForm($formId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el formulario.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('update_form', 'form', $formId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/forms/' . $formId,
            '_preview_url' => '/admin.php?view=formularios_builder&id=' . $formId,
            '_ui_visible_in' => ['formularios'],
        ]));
    }

    private function deleteForm(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:write'])) {
            return $this->forbidden('Scope requerido: forms:write');
        }
        $formId = max(0, (int) ($payload['form_id'] ?? $payload['id'] ?? 0));
        $result = $this->formsDomain()->deleteForm($formId, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo eliminar el formulario.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('delete_form', 'form', $formId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/forms/' . $formId,
            '_preview_url' => '/admin.php?view=formularios_manage',
            '_ui_visible_in' => ['formularios'],
        ]));
    }

    private function duplicateForm(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:write'])) {
            return $this->forbidden('Scope requerido: forms:write');
        }
        $formId = max(0, (int) ($payload['form_id'] ?? $payload['id'] ?? 0));
        $result = $this->formsDomain()->duplicateForm($formId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo duplicar el formulario.'), (int) ($result['status'] ?? 400));
        }
        $newFormId = (int) (($result['data']['id'] ?? 0));
        return $this->success('duplicate_form', 'form', $newFormId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/forms/' . $newFormId,
            '_preview_url' => '/admin.php?view=formularios_builder&id=' . $newFormId,
            '_ui_visible_in' => ['formularios'],
        ]), (int) ($result['status'] ?? 201));
    }

    private function publishForm(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:publish'])) {
            return $this->forbidden('Scope requerido: forms:publish');
        }
        $formId = max(0, (int) ($payload['form_id'] ?? $payload['id'] ?? 0));
        $result = $this->formsDomain()->publishForm($formId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo publicar el formulario.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('publish_form', 'form', $formId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/forms/' . $formId . '/publish',
            '_preview_url' => '/admin.php?view=formularios_builder&id=' . $formId,
            '_ui_visible_in' => ['formularios'],
        ]));
    }

    private function createFormPublicLink(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:publish'])) {
            return $this->forbidden('Scope requerido: forms:publish');
        }
        $formId = max(0, (int) ($payload['form_id'] ?? $payload['id'] ?? 0));
        $result = $this->formsDomain()->createPublicLink($formId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo crear el enlace público.'), (int) ($result['status'] ?? 400));
        }
        $linkId = (int) (($result['data']['id'] ?? 0));
        return $this->success('create_form_public_link', 'form_public_link', $linkId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/forms/' . $formId . '/public-links',
            '_preview_url' => '/admin.php?view=formularios_manage',
            '_ui_visible_in' => ['formularios'],
        ]), (int) ($result['status'] ?? 201));
    }

    private function listFormSubmissions(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:responses:read'])) {
            return $this->forbidden('Scope requerido: forms:responses:read');
        }
        $result = $this->formsDomain()->listSubmissions([
            'form_id' => (int) ($payload['form_id'] ?? 0),
            'q' => (string) ($payload['q'] ?? ''),
            'status' => (string) ($payload['status'] ?? ''),
            'assigned_user_id' => (int) ($payload['assigned_user_id'] ?? 0),
            'client_id' => (int) ($payload['client_id'] ?? 0),
            'prospect_id' => (int) ($payload['prospect_id'] ?? 0),
            'relation_status' => (string) ($payload['relation_status'] ?? ''),
            'page' => (int) ($payload['page'] ?? 1),
            'limit' => (int) ($payload['limit'] ?? 25),
        ]);
        return $this->success('list_form_submissions', 'form_submission', null, [
            'items' => $result['items'],
            'total' => (int) ($result['total'] ?? 0),
            'page' => (int) ($result['page'] ?? 1),
            'pages' => (int) ($result['pages'] ?? 1),
            'limit' => (int) ($result['limit'] ?? 25),
            '_canonical_url' => '/api/v1/form-submissions',
            '_preview_url' => '/admin.php?view=formularios_submissions',
            '_ui_visible_in' => ['formularios'],
        ]);
    }

    private function readFormSubmission(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:responses:read'])) {
            return $this->forbidden('Scope requerido: forms:responses:read');
        }
        $submissionId = max(0, (int) ($payload['submission_id'] ?? $payload['id'] ?? 0));
        $submission = $this->formsDomain()->getSubmission($submissionId);
        if (!$submission) {
            return $this->error('Envío no encontrado.', 404);
        }
        return $this->success('read_form_submission', 'form_submission', $submissionId, array_merge($submission, [
            '_canonical_url' => '/api/v1/form-submissions/' . $submissionId,
            '_preview_url' => '/admin.php?view=formularios_submissions',
            '_ui_visible_in' => ['formularios'],
        ]));
    }

    private function updateFormSubmission(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:responses:write'])) {
            return $this->forbidden('Scope requerido: forms:responses:write');
        }
        $submissionId = max(0, (int) ($payload['submission_id'] ?? $payload['id'] ?? 0));
        $result = $this->formsDomain()->updateSubmission($submissionId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el envío.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('update_form_submission', 'form_submission', $submissionId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/form-submissions/' . $submissionId,
            '_preview_url' => '/admin.php?view=formularios_submissions',
            '_ui_visible_in' => ['formularios'],
        ]));
    }

    private function linkFormSubmissionEntity(array $payload): array
    {
        if (!$this->hasAllScopes(['forms:responses:write'])) {
            return $this->forbidden('Scope requerido: forms:responses:write');
        }
        $submissionId = max(0, (int) ($payload['submission_id'] ?? $payload['id'] ?? 0));
        $result = $this->formsDomain()->linkSubmissionEntity(
            $submissionId,
            (string) ($payload['entity_type'] ?? ''),
            (int) ($payload['entity_id'] ?? 0),
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo vincular el envío.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('link_form_submission_entity', 'form_submission', $submissionId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/form-submissions/' . $submissionId . '/link',
            '_preview_url' => '/admin.php?view=formularios_submissions',
            '_ui_visible_in' => ['formularios', 'clientes', 'prospectos'],
        ]));
    }

    private function listKnowledgeBooks(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:read'])) {
            return $this->forbidden('Scope requerido: knowledge:read');
        }

        return $this->success('list_knowledge_books', 'knowledge_book', null, [
            'items' => $this->knowledgeDomain()->listBooks([
                'q' => (string) ($payload['q'] ?? ''),
                'status' => (string) ($payload['status'] ?? ''),
                'visibility' => (string) ($payload['visibility'] ?? ''),
            ]),
            '_canonical_url' => '/api/v1/knowledge/books',
            '_preview_url' => '/admin.php?view=knowledge&modo=lista',
            '_ui_visible_in' => ['knowledge'],
        ]);
    }

    private function readKnowledgeBook(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:read'])) {
            return $this->forbidden('Scope requerido: knowledge:read');
        }
        $bookId = max(0, (int) ($payload['book_id'] ?? $payload['id'] ?? 0));
        $book = $this->knowledgeDomain()->getBook($bookId);
        if (!$book) {
            return $this->error('Biblioteca de conocimiento no encontrada.', 404);
        }
        return $this->success('read_knowledge_book', 'knowledge_book', $bookId, array_merge($book, [
            '_canonical_url' => '/api/v1/knowledge/books/' . $bookId,
            '_preview_url' => '/admin.php?view=knowledge&modo=lista&book_id=' . $bookId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function createKnowledgeBook(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $result = $this->knowledgeDomain()->createBook($payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo crear la biblioteca.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('create_knowledge_book', 'knowledge_book', (int) (($result['data']['id'] ?? 0)), array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/books/' . (int) (($result['data']['id'] ?? 0)),
            '_preview_url' => '/admin.php?view=knowledge&modo=lista&book_id=' . (int) (($result['data']['id'] ?? 0)),
            '_ui_visible_in' => ['knowledge'],
        ]), (int) ($result['status'] ?? 201));
    }

    private function updateKnowledgeBook(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $bookId = max(0, (int) ($payload['book_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->updateBook($bookId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar la biblioteca.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('update_knowledge_book', 'knowledge_book', $bookId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/books/' . $bookId,
            '_preview_url' => '/admin.php?view=knowledge&modo=lista&book_id=' . $bookId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function deleteKnowledgeBook(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $bookId = max(0, (int) ($payload['book_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->deleteBook($bookId, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo eliminar la biblioteca.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('delete_knowledge_book', 'knowledge_book', $bookId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/books/' . $bookId,
            '_preview_url' => '/admin.php?view=knowledge&modo=lista',
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function saveKnowledgeBookMembers(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $bookId = max(0, (int) ($payload['book_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->saveBookMembers($bookId, (array) ($payload['member_ids'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudieron guardar los miembros de la biblioteca.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('save_knowledge_book_members', 'knowledge_book', $bookId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/books/' . $bookId . '/members',
            '_preview_url' => '/admin.php?view=knowledge&modo=lista&book_id=' . $bookId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function publishKnowledgeBookPortal(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:publish'])) {
            return $this->forbidden('Scope requerido: knowledge:publish');
        }
        $bookId = max(0, (int) ($payload['book_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->saveBookPortalAccess($bookId, (array) ($payload['client_ids'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo publicar la biblioteca.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('publish_knowledge_book_portal', 'knowledge_book', $bookId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/books/' . $bookId . '/portal-access',
            '_preview_url' => '/admin.php?view=knowledge&modo=lista&book_id=' . $bookId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function listKnowledgeArticles(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:read'])) {
            return $this->forbidden('Scope requerido: knowledge:read');
        }

        return $this->success('list_knowledge_articles', 'knowledge_article', null, [
            'items' => $this->knowledgeDomain()->listArticles([
                'q' => (string) ($payload['q'] ?? ''),
                'status' => (string) ($payload['status'] ?? ''),
                'visibility' => (string) ($payload['visibility'] ?? ''),
                'book_id' => (int) ($payload['book_id'] ?? 0),
            ]),
            '_canonical_url' => '/api/v1/knowledge/articles',
            '_preview_url' => '/admin.php?view=knowledge&modo=lista',
            '_ui_visible_in' => ['knowledge'],
        ]);
    }

    private function readKnowledgeArticle(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:read'])) {
            return $this->forbidden('Scope requerido: knowledge:read');
        }
        $articleId = max(0, (int) ($payload['article_id'] ?? $payload['id'] ?? 0));
        $article = $this->knowledgeDomain()->getArticle($articleId);
        if (!$article) {
            return $this->error('Artículo de conocimiento no encontrado.', 404);
        }
        return $this->success('read_knowledge_article', 'knowledge_article', $articleId, array_merge($article, [
            '_canonical_url' => '/api/v1/knowledge/articles/' . $articleId,
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&article_id=' . $articleId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function createKnowledgeArticle(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $result = $this->knowledgeDomain()->createArticle($payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo crear el artículo.'), (int) ($result['status'] ?? 400));
        }
        $articleId = (int) (($result['data']['id'] ?? 0));
        return $this->success('create_knowledge_article', 'knowledge_article', $articleId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/articles/' . $articleId,
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&article_id=' . $articleId,
            '_ui_visible_in' => ['knowledge'],
        ]), (int) ($result['status'] ?? 201));
    }

    private function updateKnowledgeArticle(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $articleId = max(0, (int) ($payload['article_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->updateArticle($articleId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el artículo.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('update_knowledge_article', 'knowledge_article', $articleId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/articles/' . $articleId,
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&article_id=' . $articleId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function deleteKnowledgeArticle(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $articleId = max(0, (int) ($payload['article_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->deleteArticle($articleId, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo eliminar el artículo.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('delete_knowledge_article', 'knowledge_article', $articleId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/articles/' . $articleId,
            '_preview_url' => '/admin.php?view=knowledge&modo=lista',
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function saveKnowledgeArticleMembers(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $articleId = max(0, (int) ($payload['article_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->saveArticleMembers($articleId, (array) ($payload['member_ids'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudieron guardar los miembros del artículo.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('save_knowledge_article_members', 'knowledge_article', $articleId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/articles/' . $articleId . '/members',
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&article_id=' . $articleId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function publishKnowledgeArticlePortal(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:publish'])) {
            return $this->forbidden('Scope requerido: knowledge:publish');
        }
        $articleId = max(0, (int) ($payload['article_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->saveArticlePortalAccess($articleId, (array) ($payload['client_ids'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo publicar el artículo.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('publish_knowledge_article_portal', 'knowledge_article', $articleId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/articles/' . $articleId . '/portal-access',
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&article_id=' . $articleId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function listKnowledgePages(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:read'])) {
            return $this->forbidden('Scope requerido: knowledge:read');
        }

        return $this->success('list_knowledge_pages', 'knowledge_page', null, [
            'items' => $this->knowledgeDomain()->listPages([
                'q' => (string) ($payload['q'] ?? ''),
                'status' => (string) ($payload['status'] ?? ''),
                'visibility' => (string) ($payload['visibility'] ?? ''),
                'book_id' => (int) ($payload['book_id'] ?? 0),
                'article_id' => (int) ($payload['article_id'] ?? 0),
                'tag' => (string) ($payload['tag'] ?? ''),
            ]),
            '_canonical_url' => '/api/v1/knowledge/pages',
            '_preview_url' => '/admin.php?view=knowledge&modo=lista',
            '_ui_visible_in' => ['knowledge'],
        ]);
    }

    private function readKnowledgePage(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:read'])) {
            return $this->forbidden('Scope requerido: knowledge:read');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $page = $this->knowledgeDomain()->getPage($pageId);
        if (!$page) {
            return $this->error('Página de conocimiento no encontrada.', 404);
        }
        return $this->success('read_knowledge_page', 'knowledge_page', $pageId, array_merge($page, [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId,
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function createKnowledgePage(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $result = $this->knowledgeDomain()->createPage($payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo crear la página.'), (int) ($result['status'] ?? 400));
        }
        $pageId = (int) (($result['data']['id'] ?? 0));
        return $this->success('create_knowledge_page', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId,
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]), (int) ($result['status'] ?? 201));
    }

    private function updateKnowledgePage(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->updatePage($pageId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar la página.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('update_knowledge_page', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId,
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function publishKnowledgePage(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:publish'])) {
            return $this->forbidden('Scope requerido: knowledge:publish');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->publishPage(
            $pageId,
            (string) ($payload['publication_note'] ?? ''),
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo publicar la revisión.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('publish_knowledge_page', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId,
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function deleteKnowledgePage(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->deletePage($pageId, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo eliminar la página.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('delete_knowledge_page', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId,
            '_preview_url' => '/admin.php?view=knowledge&modo=lista',
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function saveKnowledgePageSteps(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->savePageSteps($pageId, (array) ($payload['steps'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudieron guardar los pasos.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('save_knowledge_page_steps', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId . '/steps',
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function saveKnowledgePageTags(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $tags = $payload['tags'] ?? [];
        if (is_string($tags)) {
            $tags = preg_split('/\s*,\s*/', $tags) ?: [];
        }
        $result = $this->knowledgeDomain()->savePageTags($pageId, (array) $tags, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudieron guardar los tags.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('save_knowledge_page_tags', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId . '/tags',
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function updateKnowledgePageOrder(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $sortOrder = (int) ($payload['sort_order'] ?? 0);
        $result = $this->knowledgeDomain()->updatePageOrder($pageId, $sortOrder, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el orden de la página.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('update_knowledge_page_order', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId . '/order',
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function listKnowledgePageRevisions(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:read'])) {
            return $this->forbidden('Scope requerido: knowledge:read');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        if ($pageId <= 0) {
            return $this->error('page_id es obligatorio para listar las revisiones de una página.', 422, 'agent_action_validation_error');
        }
        $result = $this->knowledgeDomain()->listPageRevisions($pageId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudieron leer las revisiones.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('list_knowledge_page_revisions', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId . '/revisions',
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function restoreKnowledgePageRevision(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $revisionId = max(0, (int) ($payload['revision_id'] ?? 0));
        $result = $this->knowledgeDomain()->restorePageRevision($pageId, $revisionId, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo restaurar la revisión.'), (int) ($result['status'] ?? 400));
        }
        return $this->success('restore_knowledge_page_revision', 'knowledge_page', $pageId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId . '/revisions/' . $revisionId . '/restore',
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function uploadKnowledgePageAttachment(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:write'])) {
            return $this->forbidden('Scope requerido: knowledge:write');
        }
        $pageId = max(0, (int) ($payload['page_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->uploadPageAttachmentFromBase64(
            $pageId,
            (string) ($payload['filename'] ?? $payload['original_name'] ?? ''),
            (string) ($payload['content_base64'] ?? ''),
            array_key_exists('mime_type', $payload) ? (string) $payload['mime_type'] : null,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo subir el adjunto.'), (int) ($result['status'] ?? 400));
        }
        $attachmentId = (int) (($result['data']['id'] ?? 0));
        return $this->success('upload_knowledge_page_attachment', 'knowledge_page_attachment', $attachmentId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/pages/' . $pageId . '/attachments',
            '_preview_url' => '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId,
            '_ui_visible_in' => ['knowledge'],
        ]), (int) ($result['status'] ?? 201));
    }

    private function readKnowledgePageAttachment(array $payload): array
    {
        if (!$this->hasAllScopes(['knowledge:read'])) {
            return $this->forbidden('Scope requerido: knowledge:read');
        }
        $attachmentId = max(0, (int) ($payload['attachment_id'] ?? $payload['id'] ?? 0));
        $result = $this->knowledgeDomain()->attachmentDownloadPayload($attachmentId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo leer el adjunto.'), (int) ($result['status'] ?? 400));
        }
        $pageId = (int) (($result['data']['page_id'] ?? 0));
        return $this->success('read_knowledge_page_attachment', 'knowledge_page_attachment', $attachmentId, array_merge((array) ($result['data'] ?? []), [
            '_canonical_url' => '/api/v1/knowledge/attachments/' . $attachmentId,
            '_preview_url' => $pageId > 0 ? '/admin.php?view=knowledge&modo=leer&page_id=' . $pageId : '/admin.php?view=knowledge&modo=lista',
            '_ui_visible_in' => ['knowledge'],
        ]));
    }

    private function createClient(array $payload): array
    {
        if (!$this->hasAllScopes(['clients:write'])) {
            return $this->forbidden('Scope requerido: clients:write');
        }

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            return $this->error('name es obligatorio.', 422);
        }

        $fields = [
            'name',
            'client_type',
            'lifecycle_stage',
            'email',
            'phone',
            'address',
            'zip_code',
            'city',
            'province',
            'dni',
            'lead_source',
            'lead_notes',
        ];
        $data = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $payload)) {
                $value = is_string($payload[$field] ?? null) ? trim((string) $payload[$field]) : $payload[$field];
                $data[$field] = $value !== '' ? $value : null;
            }
        }
        $data['name'] = $name;
        $data['client_type'] = in_array((string) ($data['client_type'] ?? 'persona'), ['persona', 'empresa'], true)
            ? (string) ($data['client_type'] ?? 'persona')
            : 'persona';
        $data['lifecycle_stage'] = trim((string) ($data['lifecycle_stage'] ?? 'cliente')) !== ''
            ? trim((string) ($data['lifecycle_stage'] ?? 'cliente'))
            : 'cliente';
        $data = $this->normalizeCreatePayload('clients', $data);

        if (!empty($data['email']) && !filter_var((string) $data['email'], FILTER_VALIDATE_EMAIL)) {
            return $this->error('email no es válido.', 422);
        }
        if (!empty($data['email']) && $this->recordExistsByField('clients', 'email', (string) $data['email'])) {
            return $this->error('Ya existe un cliente con ese correo.', 409);
        }
        if (!empty($data['dni']) && $this->recordExistsByField('clients', 'dni', (string) $data['dni'])) {
            return $this->error('Ya existe un cliente con ese DNI/NIE.', 409);
        }
        if ($data === [] || !isset($data['name'])) {
            return $this->error('La tabla clients no admite los campos mínimos esperados para crear clientes.', 500);
        }

        try {
            $cols = implode(', ', array_keys($data));
            $places = implode(', ', array_map(static fn(string $key): string => ':' . $key, array_keys($data)));
            $stmt = $this->pdo->prepare("INSERT INTO clients ({$cols}) VALUES ({$places})");
            $stmt->execute($data);
            $clientId = (int) $this->pdo->lastInsertId();
        } catch (Throwable $e) {
            return $this->mapCreateException($e, 'cliente');
        }
        $row = $this->fetchRow('clients', $clientId);

        if (function_exists('app_webhook')) {
            app_webhook()->fire('client.created', $row);
        }

        return $this->success('create_client', 'client', $clientId, $row, 201);
    }

    private function createProspect(array $payload): array
    {
        if (!$this->hasAllScopes(['prospects:write'])) {
            return $this->forbidden('Scope requerido: prospects:write');
        }

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            return $this->error('name es obligatorio.', 422);
        }

        $fields = [
            'name',
            'prospect_type',
            'status',
            'source',
            'email',
            'phone',
            'address',
            'zip_code',
            'city',
            'province',
            'dni',
            'notes',
        ];
        $data = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $payload)) {
                $value = is_string($payload[$field] ?? null) ? trim((string) $payload[$field]) : $payload[$field];
                $data[$field] = $value !== '' ? $value : null;
            }
        }
        $data['name'] = $name;
        $data['prospect_type'] = in_array((string) ($data['prospect_type'] ?? 'persona'), ['persona', 'empresa'], true)
            ? (string) ($data['prospect_type'] ?? 'persona')
            : 'persona';
        $data['status'] = trim((string) ($data['status'] ?? 'nuevo')) !== ''
            ? trim((string) ($data['status'] ?? 'nuevo'))
            : 'nuevo';
        $data = $this->normalizeCreatePayload('prospects', $data);

        if (!empty($data['email']) && !filter_var((string) $data['email'], FILTER_VALIDATE_EMAIL)) {
            return $this->error('email no es válido.', 422);
        }
        if (!empty($data['email']) && $this->recordExistsByField('prospects', 'email', (string) $data['email'])) {
            return $this->error('Ya existe un prospecto con ese correo.', 409);
        }
        if (!empty($data['dni']) && $this->recordExistsByField('prospects', 'dni', (string) $data['dni'])) {
            return $this->error('Ya existe un prospecto con ese DNI/NIE.', 409);
        }
        if ($data === [] || !isset($data['name'])) {
            return $this->error('La tabla prospects no admite los campos mínimos esperados para crear prospectos.', 500);
        }

        try {
            $cols = implode(', ', array_keys($data));
            $places = implode(', ', array_map(static fn(string $key): string => ':' . $key, array_keys($data)));
            $stmt = $this->pdo->prepare("INSERT INTO prospects ({$cols}) VALUES ({$places})");
            $stmt->execute($data);
            $prospectId = (int) $this->pdo->lastInsertId();
        } catch (Throwable $e) {
            return $this->mapCreateException($e, 'prospecto');
        }
        $row = $this->fetchRow('prospects', $prospectId);

        if (function_exists('app_webhook')) {
            app_webhook()->fire('prospect.created', $row);
        }

        return $this->success('create_prospect', 'prospect', $prospectId, $row, 201);
    }

    private function readClient(array $payload): array
    {
        if (!$this->hasAllScopes(['clients:read'])) {
            return $this->forbidden('Scope requerido: clients:read');
        }
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        if ($clientId <= 0) {
            return $this->error('client_id es obligatorio.', 422);
        }

        $result = $this->clientService()->fetchClientDetail($clientId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo leer el cliente.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('read_client', 'client', $clientId, $result['data'] ?? [], 200);
    }

    private function assignClientTag(array $payload): array
    {
        if (!$this->hasAllScopes(['clients:write'])) {
            return $this->forbidden('Scope requerido: clients:write');
        }
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $tagId = max(0, (int) ($payload['tag_id'] ?? 0));
        $newTagName = trim((string) ($payload['new_tag_name'] ?? ''));
        if ($clientId <= 0 || ($tagId <= 0 && $newTagName === '')) {
            return $this->error('client_id y tag_id o new_tag_name son obligatorios.', 422);
        }

        $result = $this->clientService()->assignTag(
            $clientId,
            $tagId,
            $newTagName,
            (string) ($payload['new_tag_color'] ?? '#3B82F6')
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo asignar la etiqueta.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('assign_client_tag', 'client', $clientId, $result['data'] ?? [], 200);
    }

    private function unassignClientTag(array $payload): array
    {
        if (!$this->hasAllScopes(['clients:write'])) {
            return $this->forbidden('Scope requerido: clients:write');
        }
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $tagId = max(0, (int) ($payload['tag_id'] ?? 0));
        if ($clientId <= 0 || $tagId <= 0) {
            return $this->error('client_id y tag_id son obligatorios.', 422);
        }

        $result = $this->clientService()->unassignTag($clientId, $tagId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo quitar la etiqueta.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('unassign_client_tag', 'client', $clientId, $result['data'] ?? [], 200);
    }

    private function assignClientStaff(array $payload): array
    {
        if (!$this->hasAllScopes(['clients:write'])) {
            return $this->forbidden('Scope requerido: clients:write');
        }
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $userId = max(0, (int) ($payload['user_id'] ?? 0));
        if ($clientId <= 0 || $userId <= 0) {
            return $this->error('client_id y user_id son obligatorios.', 422);
        }

        $result = $this->clientService()->assignStaff(
            $clientId,
            $userId,
            (string) ($payload['role_label'] ?? ''),
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo asignar el responsable.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('assign_client_staff', 'client', $clientId, $result['data'] ?? [], 200);
    }

    private function unassignClientStaff(array $payload): array
    {
        if (!$this->hasAllScopes(['clients:write'])) {
            return $this->forbidden('Scope requerido: clients:write');
        }
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $userId = max(0, (int) ($payload['user_id'] ?? 0));
        if ($clientId <= 0 || $userId <= 0) {
            return $this->error('client_id y user_id son obligatorios.', 422);
        }

        $result = $this->clientService()->unassignStaff($clientId, $userId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo retirar el responsable.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('unassign_client_staff', 'client', $clientId, $result['data'] ?? [], 200);
    }

    private function readProspect(array $payload): array
    {
        if (!$this->hasAllScopes(['prospects:read'])) {
            return $this->forbidden('Scope requerido: prospects:read');
        }
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        if ($prospectId <= 0) {
            return $this->error('prospect_id es obligatorio.', 422);
        }

        $result = $this->prospectService()->fetchProspectDetail($prospectId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo leer el prospecto.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('read_prospect', 'prospect', $prospectId, $result['data'] ?? [], 200);
    }

    private function assignProspectLabel(array $payload): array
    {
        if (!$this->hasAllScopes(['prospects:write'])) {
            return $this->forbidden('Scope requerido: prospects:write');
        }
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $labelId = max(0, (int) ($payload['label_id'] ?? 0));
        if ($prospectId <= 0 || $labelId <= 0) {
            return $this->error('prospect_id y label_id son obligatorios.', 422);
        }

        $result = $this->prospectService()->assignLabel($prospectId, $labelId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo asignar la etiqueta.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('assign_prospect_label', 'prospect', $prospectId, $result['data'] ?? [], 200);
    }

    private function unassignProspectLabel(array $payload): array
    {
        if (!$this->hasAllScopes(['prospects:write'])) {
            return $this->forbidden('Scope requerido: prospects:write');
        }
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $labelId = max(0, (int) ($payload['label_id'] ?? 0));
        if ($prospectId <= 0 || $labelId <= 0) {
            return $this->error('prospect_id y label_id son obligatorios.', 422);
        }

        $result = $this->prospectService()->unassignLabel($prospectId, $labelId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo quitar la etiqueta.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('unassign_prospect_label', 'prospect', $prospectId, $result['data'] ?? [], 200);
    }

    private function updateProspectFollowup(array $payload): array
    {
        if (!$this->hasAllScopes(['prospects:write'])) {
            return $this->forbidden('Scope requerido: prospects:write');
        }
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $status = trim((string) ($payload['status'] ?? ''));
        if ($prospectId <= 0 || $status === '') {
            return $this->error('prospect_id y status son obligatorios.', 422);
        }

        $result = $this->prospectService()->updateFollowupStatus($prospectId, $status);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el seguimiento.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('update_prospect_followup', 'prospect', $prospectId, $result['data'] ?? [], 200);
    }

    private function createTask(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:write'])) {
            return $this->forbidden('Scope requerido: tasks:write');
        }

        $result = $this->taskService()->create($payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo crear la tarea.'), (int) ($result['status'] ?? 500));
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $taskId = (int) ($data['task_id'] ?? 0);

        return $this->success('create_task', 'task', $taskId, [
            ...$data,
        ], 201);
    }

    private function readTaskSubtasks(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:read'])) {
            return $this->forbidden('Scope requerido: tasks:read');
        }
        $taskId = max(0, (int) ($payload['task_id'] ?? 0));
        if ($taskId <= 0) {
            return $this->error('task_id es obligatorio.', 422);
        }

        $result = $this->taskService()->fetchSubtasks($taskId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudieron leer las subtareas.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('read_task_subtasks', 'task', $taskId, $result['data'] ?? [], 200);
    }

    private function createTaskSubtask(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:write'])) {
            return $this->forbidden('Scope requerido: tasks:write');
        }
        $taskId = max(0, (int) ($payload['task_id'] ?? 0));
        $title = trim((string) ($payload['title'] ?? ''));
        if ($taskId <= 0 || $title === '') {
            return $this->error('task_id y title son obligatorios.', 422);
        }

        $result = $this->taskService()->createSubtask(
            $taskId,
            $title,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo crear la subtarea.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('create_task_subtask', 'task', $taskId, $result['data'] ?? [], 201);
    }

    private function updateTaskSubtask(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:write'])) {
            return $this->forbidden('Scope requerido: tasks:write');
        }
        $taskId = max(0, (int) ($payload['task_id'] ?? 0));
        $subtaskId = max(0, (int) ($payload['subtask_id'] ?? 0));
        if ($taskId <= 0 || $subtaskId <= 0) {
            return $this->error('task_id y subtask_id son obligatorios.', 422);
        }

        $isDone = array_key_exists('checked', $payload)
            ? filter_var($payload['checked'], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
            : null;
        $title = array_key_exists('title', $payload) ? (string) ($payload['title'] ?? '') : null;
        $result = $this->taskService()->updateSubtask(
            $taskId,
            $subtaskId,
            $isDone,
            $title,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar la subtarea.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('update_task_subtask', 'task', $taskId, $result['data'] ?? [], 200);
    }

    private function readTaskThread(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:read'])) {
            return $this->forbidden('Scope requerido: tasks:read');
        }
        $taskId = max(0, (int) ($payload['task_id'] ?? 0));
        if ($taskId <= 0) {
            return $this->error('task_id es obligatorio.', 422);
        }

        $result = $this->taskService()->fetchThreadMessages(
            $taskId,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo leer el hilo de la tarea.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('read_task_thread', 'task', $taskId, $result['data'] ?? [], 200);
    }

    private function postTaskThreadMessage(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:write'])) {
            return $this->forbidden('Scope requerido: tasks:write');
        }
        $taskId = max(0, (int) ($payload['task_id'] ?? 0));
        $message = trim((string) ($payload['message'] ?? ''));
        if ($taskId <= 0 || $message === '') {
            return $this->error('task_id y message son obligatorios.', 422);
        }

        $result = $this->taskService()->postThreadMessage(
            $taskId,
            (int) ($this->apiKey['user_id'] ?? 0),
            $message
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo publicar el mensaje.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('post_task_thread_message', 'task', $taskId, $result['data'] ?? [], 201);
    }

    private function updateTaskDueDate(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:write'])) {
            return $this->forbidden('Scope requerido: tasks:write');
        }
        $taskId = max(0, (int) ($payload['task_id'] ?? 0));
        if ($taskId <= 0 || !array_key_exists('due_at', $payload)) {
            return $this->error('task_id y due_at son obligatorios.', 422);
        }

        $result = $this->taskService()->updateDueDate(
            $taskId,
            $payload['due_at'] !== null ? (string) $payload['due_at'] : null,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el vencimiento.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('update_task_due_date', 'task', $taskId, $result['data'] ?? [], 200);
    }

    private function updateTaskStatus(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:write'])) {
            return $this->forbidden('Scope requerido: tasks:write');
        }
        $taskId = max(0, (int) ($payload['task_id'] ?? 0));
        $status = trim((string) ($payload['status'] ?? ''));
        if ($taskId <= 0 || $status === '') {
            return $this->error('task_id y status son obligatorios.', 422);
        }

        $result = $this->taskService()->updateStatus(
            $taskId,
            $status,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el estado de la tarea.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('update_task_status', 'task', $taskId, $result['data'] ?? [], 200);
    }

    private function createNote(array $payload): array
    {
        if (!$this->hasAllScopes(['notes:write'])) {
            return $this->forbidden('Scope requerido: notes:write');
        }

        $title = trim((string) ($payload['title'] ?? ''));
        $content = trim((string) ($payload['content'] ?? ''));
        if ($title === '' || $content === '') {
            return $this->error('title y content son obligatorios.', 422);
        }

        $category = trim((string) ($payload['category'] ?? 'General'));
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $taskId = max(0, (int) ($payload['task_id'] ?? 0));
        $mediaId = max(0, (int) ($payload['media_id'] ?? 0));
        $sourceRef = trim((string) ($payload['source_ref'] ?? ''));
        $mediaIds = notas_parse_media_ids($payload['media_ids'] ?? []);
        if ($mediaId > 0 && !in_array($mediaId, $mediaIds, true)) {
            $mediaIds[] = $mediaId;
        }
        $tags = notas_parse_tags($payload['tags'] ?? []);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO core_notes (
                    title, content, category, source_type, source_module, source_ref, is_editable,
                    client_id, prospect_id, task_id, media_id, created_by_user_id
                ) VALUES (
                    :title, :content, :category, 'agent', 'agent_api', :source_ref, 1,
                    :client_id, :prospect_id, :task_id, :media_id, :created_by_user_id
                )
            ");
            $stmt->execute([
                ':title' => $title,
                ':content' => $content,
                ':category' => $category !== '' ? $category : 'General',
                ':source_ref' => $sourceRef !== '' ? $sourceRef : null,
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                ':task_id' => $taskId > 0 ? $taskId : null,
                ':media_id' => $mediaId > 0 ? $mediaId : null,
                ':created_by_user_id' => (int) ($this->apiKey['user_id'] ?? 0) > 0 ? (int) $this->apiKey['user_id'] : null,
            ]);
            $noteId = (int) $this->pdo->lastInsertId();
            notas_sync_tags($this->pdo, $noteId, $tags);
            notas_sync_media_links($this->pdo, $noteId, $mediaIds);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->error('No se pudo crear la nota: ' . $e->getMessage(), 500);
        }

        return $this->success('create_note', 'note', $noteId, [
            'client_id' => $clientId > 0 ? $clientId : null,
            'prospect_id' => $prospectId > 0 ? $prospectId : null,
            'task_id' => $taskId > 0 ? $taskId : null,
            'tags' => $tags,
        ], 201);
    }

    private function createCalendarEvent(array $payload): array
    {
        if (!$this->hasAllScopes(['calendar:write'])) {
            return $this->forbidden('Scope requerido: calendar:write');
        }
        $result = $this->calendarService()->createEvent($payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $eventId = (int) ($data['id'] ?? 0);
        return $this->success('create_calendar_event', 'calendar_event', $eventId, $data, 201);
    }

    private function readCalendarEvent(array $payload): array
    {
        if (!$this->hasAllScopes(['calendar:read'])) {
            return $this->forbidden('Scope requerido: calendar:read');
        }
        $eventId = max(0, (int) ($payload['event_id'] ?? 0));
        if ($eventId <= 0) {
            return $this->error('event_id es obligatorio.', 422);
        }

        $result = $this->calendarService()->fetchEventDetail(
            $eventId,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo leer el evento.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('read_calendar_event', 'calendar_event', $eventId, $result['data'] ?? [], 200);
    }

    private function updateCalendarEvent(array $payload): array
    {
        if (!$this->hasAllScopes(['calendar:write'])) {
            return $this->forbidden('Scope requerido: calendar:write');
        }
        $eventId = max(0, (int) ($payload['event_id'] ?? 0));
        if ($eventId <= 0) {
            return $this->error('event_id es obligatorio.', 422);
        }

        $result = $this->calendarService()->updateEvent(
            $eventId,
            $payload,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el evento.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('update_calendar_event', 'calendar_event', $eventId, $result['data'] ?? [], 200);
    }

    private function moveCalendarEvent(array $payload): array
    {
        if (!$this->hasAllScopes(['calendar:write'])) {
            return $this->forbidden('Scope requerido: calendar:write');
        }
        $eventId = max(0, (int) ($payload['event_id'] ?? 0));
        $startAt = trim((string) ($payload['start_at'] ?? ''));
        if ($eventId <= 0 || $startAt === '') {
            return $this->error('event_id y start_at son obligatorios.', 422);
        }

        $result = $this->calendarService()->moveEvent($eventId, $startAt);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo mover el evento.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('move_calendar_event', 'calendar_event', $eventId, $result['data'] ?? [], 200);
    }

    private function resizeCalendarEvent(array $payload): array
    {
        if (!$this->hasAllScopes(['calendar:write'])) {
            return $this->forbidden('Scope requerido: calendar:write');
        }
        $eventId = max(0, (int) ($payload['event_id'] ?? 0));
        $deltaMinutes = (int) ($payload['delta_minutes'] ?? 0);
        if ($eventId <= 0 || ($deltaMinutes === 0 && !isset($payload['start_at'], $payload['end_at']))) {
            return $this->error('event_id y un cambio temporal son obligatorios.', 422);
        }

        $result = $this->calendarService()->resizeEvent(
            $eventId,
            $deltaMinutes,
            isset($payload['start_at']) ? (string) $payload['start_at'] : null,
            isset($payload['end_at']) ? (string) $payload['end_at'] : null
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo redimensionar el evento.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('resize_calendar_event', 'calendar_event', $eventId, $result['data'] ?? [], 200);
    }

    private function inviteEventParticipants(array $payload): array
    {
        if (!$this->hasAllScopes(['calendar:write'])) {
            return $this->forbidden('Scope requerido: calendar:write');
        }
        $eventId = max(0, (int) ($payload['event_id'] ?? 0));
        if ($eventId <= 0) {
            return $this->error('event_id es obligatorio.', 422);
        }
        $options = [
            'targets' => $payload['targets'] ?? [],
            'force' => (bool) filter_var($payload['force'] ?? false, FILTER_VALIDATE_BOOL),
        ];
        $result = $this->calendarService()->sendEventInvitations($eventId, $options, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('invite_event_participants', 'calendar_delivery', $eventId, $result['data'] ?? [], 200);
    }

    private function listBookingAppointments(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:read'])) {
            return $this->forbidden('Scope requerido: booking:read');
        }
        try {
            $result = $this->bookingService()->listAppointments($payload);
        } catch (Throwable $exception) {
            $this->logActionException('list_booking_appointments', $exception);
            return $this->error('No se pudieron listar las citas de booking.', 500, 'agent_action_upstream_error');
        }
        if (!($result['ok'] ?? false)) {
            return $this->error(
                (string) ($result['error'] ?? 'No se pudieron listar las citas de booking.'),
                (int) ($result['status'] ?? 500),
                isset($result['error_code']) ? (string) $result['error_code'] : null
            );
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $data['_canonical_url'] = '/api/v1/booking/appointments';
        $data['_ui_visible_in'] = ['booking_panel', 'calendario'];
        return $this->success('list_booking_appointments', 'booking_appointment', null, $data, 200);
    }

    private function readBookingAppointment(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:read'])) {
            return $this->forbidden('Scope requerido: booking:read');
        }
        $appointmentId = max(0, (int) ($payload['appointment_id'] ?? $payload['id'] ?? 0));
        if ($appointmentId <= 0) {
            return $this->error('appointment_id es obligatorio.', 422);
        }
        $result = $this->bookingService()->fetchAppointmentDetail($appointmentId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo leer la cita de booking.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('read_booking_appointment', 'booking_appointment', $appointmentId, $result['data'] ?? [], 200);
    }

    private function createBookingAppointment(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:write'])) {
            return $this->forbidden('Scope requerido: booking:write');
        }
        $result = $this->bookingService()->createAppointment($payload, false);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo crear la cita de booking.'), (int) ($result['status'] ?? 500));
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return $this->success('create_booking_appointment', 'booking_appointment', (int) ($data['id'] ?? 0), $data, 201);
    }

    private function updateBookingAppointment(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:write'])) {
            return $this->forbidden('Scope requerido: booking:write');
        }
        $appointmentId = max(0, (int) ($payload['appointment_id'] ?? $payload['id'] ?? 0));
        if ($appointmentId <= 0) {
            return $this->error('appointment_id es obligatorio.', 422);
        }
        $result = $this->bookingService()->updateAppointment($appointmentId, $payload);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar la cita de booking.'), (int) ($result['status'] ?? 500));
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return $this->success('update_booking_appointment', 'booking_appointment', $appointmentId, $data, 200);
    }

    private function deleteBookingAppointment(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:write'])) {
            return $this->forbidden('Scope requerido: booking:write');
        }
        $appointmentId = max(0, (int) ($payload['appointment_id'] ?? $payload['id'] ?? 0));
        if ($appointmentId <= 0) {
            return $this->error('appointment_id es obligatorio.', 422);
        }
        $result = $this->bookingService()->deleteAppointment($appointmentId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo eliminar la cita de booking.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('delete_booking_appointment', 'booking_appointment', $appointmentId, $result['data'] ?? [], 200);
    }

    private function updateBookingAppointmentStatus(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:write'])) {
            return $this->forbidden('Scope requerido: booking:write');
        }
        $appointmentId = max(0, (int) ($payload['appointment_id'] ?? $payload['id'] ?? 0));
        $status = strtolower(trim((string) ($payload['status'] ?? '')));
        if ($appointmentId <= 0 || $status === '') {
            return $this->error('appointment_id y status son obligatorios.', 422);
        }
        $result = $this->bookingService()->setAppointmentStatus($appointmentId, $status);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el estado de la cita.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('update_booking_appointment_status', 'booking_appointment', $appointmentId, $result['data'] ?? [], 200);
    }

    private function moveBookingAppointment(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:write'])) {
            return $this->forbidden('Scope requerido: booking:write');
        }
        $appointmentId = max(0, (int) ($payload['appointment_id'] ?? $payload['id'] ?? 0));
        $startAt = trim((string) ($payload['start_at'] ?? ''));
        if ($appointmentId <= 0 || $startAt === '') {
            return $this->error('appointment_id y start_at son obligatorios.', 422);
        }
        $result = $this->bookingService()->moveAppointment($appointmentId, $startAt);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo mover la cita de booking.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('move_booking_appointment', 'booking_appointment', $appointmentId, $result['data'] ?? [], 200);
    }

    private function resizeBookingAppointment(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:write'])) {
            return $this->forbidden('Scope requerido: booking:write');
        }
        $appointmentId = max(0, (int) ($payload['appointment_id'] ?? $payload['id'] ?? 0));
        $deltaMinutes = (int) ($payload['delta_minutes'] ?? 0);
        $startAt = isset($payload['start_at']) ? (string) $payload['start_at'] : null;
        $endAt = isset($payload['end_at']) ? (string) $payload['end_at'] : null;
        if ($appointmentId <= 0 || $deltaMinutes === 0) {
            return $this->error('appointment_id y delta_minutes son obligatorios.', 422);
        }
        $result = $this->bookingService()->resizeAppointment($appointmentId, $deltaMinutes, $startAt, $endAt);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo redimensionar la cita de booking.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('resize_booking_appointment', 'booking_appointment', $appointmentId, $result['data'] ?? [], 200);
    }

    private function readBookingSlots(array $payload): array
    {
        if (!$this->hasAllScopes(['booking:read'])) {
            return $this->forbidden('Scope requerido: booking:read');
        }
        $date = trim((string) ($payload['date'] ?? ''));
        $serviceId = max(0, (int) ($payload['service_id'] ?? 0));
        if ($date === '' || $serviceId <= 0) {
            return $this->error('date y service_id son obligatorios.', 422);
        }
        $result = $this->bookingService()->availableSlots(
            $date,
            $serviceId,
            max(1, (int) ($payload['party_size'] ?? 1)),
            max(0, (int) ($payload['preferred_group_id'] ?? $payload['group_id'] ?? 0))
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudieron consultar los huecos de booking.'), (int) ($result['status'] ?? 500));
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $data['_canonical_url'] = '/api/v1/booking/slots';
        $data['_ui_visible_in'] = ['booking_panel', 'calendario'];
        return $this->success('read_booking_slots', 'booking_slot', null, $data, 200);
    }

    private function moveProspectStage(array $payload): array
    {
        if (!$this->hasAllScopes(['prospects:write'])) {
            return $this->forbidden('Scope requerido: prospects:write');
        }
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        $status = trim((string) ($payload['status'] ?? ''));
        if ($prospectId <= 0 || $status === '') {
            return $this->error('prospect_id y status son obligatorios.', 422);
        }
        $result = $this->prospectService()->updateFollowupStatus($prospectId, $status);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('move_prospect_stage', 'prospect', $prospectId, $result['data'] ?? [], 200);
    }

    private function convertProspect(array $payload): array
    {
        if (!$this->hasAllScopes(['prospects:write'])) {
            return $this->forbidden('Scope requerido: prospects:write');
        }
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        if ($prospectId <= 0) {
            return $this->error('prospect_id es obligatorio.', 422);
        }
        $result = $this->prospectService()->convert($prospectId, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $clientId = (int) ($data['client_id'] ?? 0);
        return $this->success('convert_prospect', 'client', $clientId, $data, 200);
    }

    private function convertProspectAndCreateTask(array $payload): array
    {
        if (!$this->hasAllScopes(['prospects:write'])) {
            return $this->forbidden('Scope requerido: prospects:write');
        }
        if (!$this->hasAllScopes(['tasks:write'])) {
            return $this->forbidden('Scope requerido: tasks:write');
        }

        $convertResult = $this->convertProspect($payload);
        if (!($convertResult['ok'] ?? false)) {
            return $convertResult;
        }

        $clientId = (int) (($convertResult['data']['entity_id'] ?? 0));
        if ($clientId <= 0) {
            return $this->error('No se pudo resolver el client_id tras la conversión.', 500);
        }

        $taskPayload = [
            'title' => trim((string) ($payload['task_title'] ?? $payload['title'] ?? 'Seguimiento comercial')),
            'description' => trim((string) ($payload['task_description'] ?? $payload['description'] ?? '')),
            'status' => (string) ($payload['task_status'] ?? 'por_hacer'),
            'priority' => (string) ($payload['task_priority'] ?? 'media'),
            'start_at' => (string) ($payload['task_start_at'] ?? ''),
            'due_at' => (string) ($payload['task_due_at'] ?? ''),
            'client_id' => $clientId,
            'category_id' => (int) ($payload['task_category_id'] ?? 0),
            'assignee_ids' => $payload['task_assignee_ids'] ?? [],
        ];
        $taskResult = $this->createTask($taskPayload);
        if (!($taskResult['ok'] ?? false)) {
            return $taskResult;
        }

        return $this->success('convert_prospect_and_create_task', 'client', $clientId, [
            'client' => $convertResult['data']['payload'] ?? [],
            'task' => $taskResult['data']['payload'] ?? [],
            'task_entity_id' => (int) ($taskResult['data']['entity_id'] ?? 0),
            '_canonical_url' => '/api/v1/clients/' . $clientId,
            '_preview_url' => '/router.php?view=clientes&modo=detalle&id=' . $clientId,
            '_ui_visible_in' => ['prospectos', 'clientes', 'tareas'],
        ], 201);
    }

    private function logInteraction(array $payload): array
    {
        $entityType = strtolower(trim((string) ($payload['entity_type'] ?? '')));
        $entityId = max(0, (int) ($payload['entity_id'] ?? 0));
        if (!in_array($entityType, ['client', 'prospect'], true) || $entityId <= 0) {
            return $this->error('entity_type debe ser client|prospect y entity_id debe ser válido.', 422);
        }

        if ($entityType === 'client') {
            if (!$this->hasAllScopes(['clients:write'])) {
                return $this->forbidden('Scope requerido: clients:write');
            }
            $result = $this->clientService()->addInteraction($entityId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        } else {
            if (!$this->hasAllScopes(['prospects:write'])) {
                return $this->forbidden('Scope requerido: prospects:write');
            }
            $result = $this->prospectService()->addInteraction($entityId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        }

        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $interactionId = (int) ($data['interaction_id'] ?? 0);
        $warnings = [];
        if ($interactionId <= 0) {
            $warnings[] = 'No se devolvió interaction_id explícito.';
        }

        if ($interactionId > 0) {
            $data['_canonical_url'] = $entityType === 'client'
                ? '/api/v1/clients/' . $entityId . '/interactions/' . $interactionId
                : '/api/v1/prospects/' . $entityId . '/interactions/' . $interactionId;
        }
        $data['_ui_visible_in'] = [$entityType === 'client' ? 'clientes' : 'prospectos'];

        return $this->success('log_interaction', 'interaction', $interactionId, $data, 201, $warnings);
    }

    private function replyTicket(array $payload): array
    {
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }
        $ticketId = max(0, (int) ($payload['ticket_id'] ?? 0));
        $message = trim((string) ($payload['message'] ?? ''));
        if ($ticketId <= 0 || $message === '') {
            return $this->error('ticket_id y message son obligatorios.', 422);
        }
        $result = $this->ticketService()->reply($ticketId, $message, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $ticketData = is_array($result['data'] ?? null) ? $result['data'] : [];
        $profileTrace = $this->recordTicketReplyInteraction($ticketId, $message, $ticketData);
        $ticketData['profile_activity'] = $profileTrace;
        return $this->success('reply_ticket', 'ticket', $ticketId, $ticketData, 200, $profileTrace['status'] === 'warning' ? [(string) ($profileTrace['reason'] ?? 'No se pudo registrar la actividad del perfil.')] : []);
    }

    private function replyAndCloseTicket(array $payload): array
    {
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }

        $ticketId = max(0, (int) ($payload['ticket_id'] ?? 0));
        $message = trim((string) ($payload['message'] ?? ''));
        if ($ticketId <= 0 || $message === '') {
            return $this->error('ticket_id y message son obligatorios.', 422);
        }

        $replyResult = $this->ticketService()->reply($ticketId, $message, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($replyResult['ok'] ?? false)) {
            return $replyResult;
        }

        $closeResult = $this->ticketService()->close($ticketId);
        if (!($closeResult['ok'] ?? false)) {
            return $closeResult;
        }

        $replyData = is_array($replyResult['data'] ?? null) ? $replyResult['data'] : [];
        $closeData = is_array($closeResult['data'] ?? null) ? $closeResult['data'] : [];
        $profileTrace = $this->recordTicketReplyInteraction($ticketId, $message, $replyData);

        return $this->success('reply_and_close_ticket', 'ticket', $ticketId, [
            'ticket_id' => $ticketId,
            'reply' => $replyData,
            'close' => $closeData,
            'profile_activity' => $profileTrace,
            'status' => 'closed',
            '_canonical_url' => '/api/v1/tickets/' . $ticketId,
            '_preview_url' => '/admin.php?view=tickets',
            '_ui_visible_in' => ['tickets'],
        ], 200, $profileTrace['status'] === 'warning' ? [(string) ($profileTrace['reason'] ?? 'No se pudo registrar la actividad del perfil.')] : []);
    }

    private function recordTicketReplyInteraction(int $ticketId, string $message, array $ticketData): array
    {
        $clientId = max(0, (int) ($ticketData['client_id'] ?? 0));
        $prospectId = max(0, (int) ($ticketData['prospect_id'] ?? 0));
        $entityType = $clientId > 0 ? 'client' : ($prospectId > 0 ? 'prospect' : '');
        $entityId = $clientId > 0 ? $clientId : $prospectId;
        if ($entityType === '' || $entityId <= 0) {
            return [
                'status' => 'skipped',
                'reason' => 'El ticket no tiene cliente o lead vinculado.',
            ];
        }

        $requiredScope = $entityType === 'client' ? 'clients:write' : 'prospects:write';
        if (!$this->hasAllScopes([$requiredScope])) {
            return [
                'status' => 'warning',
                'reason' => 'La respuesta se guardó en el ticket, pero falta el scope ' . $requiredScope . ' para reflejarla en el perfil.',
            ];
        }

        $subject = trim((string) ($ticketData['subject'] ?? 'Ticket #' . $ticketId));
        $excerpt = trim((string) preg_replace('/\s+/u', ' ', $message));
        if (mb_strlen($excerpt, 'UTF-8') > 240) {
            $excerpt = mb_substr($excerpt, 0, 237, 'UTF-8') . '…';
        }
        $interactionResult = $this->logInteraction([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'interaction_type' => 'email',
            'outcome' => 'contactado',
            'summary' => 'Hermes respondió al ticket «' . $subject . '»' . ($excerpt !== '' ? ': ' . $excerpt : '.'),
            'source' => 'agent_ticket_reply',
            'source_entity_type' => 'ticket_message',
            'source_entity_id' => max(0, (int) ($ticketData['ticket_message_id'] ?? 0)),
            'source_parent_type' => 'ticket',
            'source_parent_id' => $ticketId,
            'source_ref' => 'ticket:' . $ticketId . ':message:' . max(0, (int) ($ticketData['ticket_message_id'] ?? 0)),
        ]);
        if (!($interactionResult['ok'] ?? false)) {
            return [
                'status' => 'warning',
                'reason' => 'La respuesta se guardó en el ticket, pero no se pudo registrar la interacción del perfil: ' . (string) ($interactionResult['error'] ?? 'error desconocido'),
            ];
        }

        return [
            'status' => 'recorded',
            'interaction_id' => (int) ($interactionResult['data']['entity_id'] ?? 0),
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'ticket_id' => $ticketId,
        ];
    }

    private function closeTicket(array $payload): array
    {
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }
        $ticketId = max(0, (int) ($payload['ticket_id'] ?? 0));
        if ($ticketId <= 0) {
            return $this->error('ticket_id es obligatorio.', 422);
        }
        $result = $this->ticketService()->close($ticketId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('close_ticket', 'ticket', $ticketId, $result['data'] ?? [], 200);
    }

    private function reopenTicket(array $payload): array
    {
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }
        $ticketId = max(0, (int) ($payload['ticket_id'] ?? 0));
        if ($ticketId <= 0) {
            return $this->error('ticket_id es obligatorio.', 422);
        }
        $result = $this->ticketService()->reopen($ticketId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('reopen_ticket', 'ticket', $ticketId, $result['data'] ?? [], 200);
    }

    private function readTicket(array $payload): array
    {
        if (!$this->hasAllScopes(['tickets:read'])) {
            return $this->forbidden('Scope requerido: tickets:read');
        }
        $ticketId = max(0, (int) ($payload['ticket_id'] ?? 0));
        if ($ticketId <= 0) {
            return $this->error('ticket_id es obligatorio.', 422);
        }

        $result = $this->ticketService()->fetchTicketDetail($ticketId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo leer el ticket.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('read_ticket', 'ticket', $ticketId, $result['data'] ?? [], 200);
    }

    private function updateTicketMeta(array $payload): array
    {
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }
        $ticketId = max(0, (int) ($payload['ticket_id'] ?? 0));
        if ($ticketId <= 0) {
            return $this->error('ticket_id es obligatorio.', 422);
        }

        $result = $this->ticketService()->updateMeta(
            $ticketId,
            $payload,
            (int) ($this->apiKey['user_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el ticket.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('update_ticket_meta', 'ticket', $ticketId, $result['data'] ?? [], 200);
    }

    private function assignTicketTag(array $payload): array
    {
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }
        $ticketId = max(0, (int) ($payload['ticket_id'] ?? 0));
        $tagId = max(0, (int) ($payload['tag_id'] ?? 0));
        if ($ticketId <= 0 || $tagId <= 0) {
            return $this->error('ticket_id y tag_id son obligatorios.', 422);
        }

        $result = $this->ticketService()->assignTag($ticketId, $tagId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo asignar la etiqueta.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('assign_ticket_tag', 'ticket', $ticketId, $result['data'] ?? [], 200);
    }

    private function unassignTicketTag(array $payload): array
    {
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }
        $ticketId = max(0, (int) ($payload['ticket_id'] ?? 0));
        $tagId = max(0, (int) ($payload['tag_id'] ?? 0));
        if ($ticketId <= 0 || $tagId <= 0) {
            return $this->error('ticket_id y tag_id son obligatorios.', 422);
        }

        $result = $this->ticketService()->unassignTag($ticketId, $tagId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo quitar la etiqueta.'), (int) ($result['status'] ?? 500));
        }
        return $this->success('unassign_ticket_tag', 'ticket', $ticketId, $result['data'] ?? [], 200);
    }

    private function listCommercialDocuments(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:read'])) {
            return $this->forbidden('Scope requerido: commercial_documents:read');
        }

        $result = $this->commercialDocumentService()->list([
            'group_id' => $this->commercialGroupId(),
            'document_type' => (string) ($payload['document_type'] ?? $payload['type'] ?? ''),
            'status' => (string) ($payload['status'] ?? ''),
            'q' => (string) ($payload['q'] ?? ''),
            'client_id' => (int) ($payload['client_id'] ?? 0),
            'prospect_id' => (int) ($payload['prospect_id'] ?? 0),
            'page' => (int) ($payload['page'] ?? 1),
            'limit' => (int) ($payload['limit'] ?? 25),
        ]);

        return $this->success('list_commercial_documents', 'commercial_document', null, [
            'items' => $result['items'] ?? [],
            'total' => (int) ($result['total'] ?? 0),
            'page' => (int) ($result['page'] ?? 1),
            'pages' => (int) ($result['pages'] ?? 1),
            '_canonical_url' => '/api/v1/commercial-documents',
            '_preview_url' => '/router.php?view=propuestas_presupuestos',
            '_ui_visible_in' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
        ], 200);
    }

    private function readCommercialDocument(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:read'])) {
            return $this->forbidden('Scope requerido: commercial_documents:read');
        }

        $documentType = strtolower(trim((string) ($payload['document_type'] ?? $payload['type'] ?? '')));
        $documentId = max(0, (int) ($payload['document_id'] ?? $payload['id'] ?? 0));
        if ($documentType === '' || $documentId <= 0) {
            return $this->error('document_type y document_id son obligatorios.', 422);
        }

        $result = $this->commercialDocumentService()->show($documentType, $documentId, $this->commercialGroupId());
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo leer el documento comercial.'), (int) ($result['status'] ?? 500));
        }

        return $this->success('read_commercial_document', $documentType, $documentId, $result['data'] ?? [], 200);
    }

    private function listMediaByEntity(array $payload): array
    {
        if (!$this->hasAllScopes(['media:read'])) {
            return $this->forbidden('Scope requerido: media:read');
        }

        $entityType = trim((string) ($payload['entity_type'] ?? ''));
        $entityId = max(0, (int) ($payload['entity_id'] ?? 0));
        if ($entityType === '' || $entityId <= 0) {
            return $this->error('entity_type y entity_id son obligatorios.', 422);
        }

        $items = [];
        foreach ($this->mediaLibrary()->listByEntity($entityType, $entityId, (int) ($payload['limit'] ?? 100)) as $media) {
            $items[] = $this->mediaRowForAgent($media);
        }

        return $this->success('list_media_by_entity', 'media', null, [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'items' => $items,
            'count' => count($items),
        ], 200);
    }

    private function readMedia(array $payload): array
    {
        if (!$this->hasAllScopes(['media:read'])) {
            return $this->forbidden('Scope requerido: media:read');
        }

        $mediaId = max(0, (int) ($payload['media_id'] ?? $payload['id'] ?? 0));
        if ($mediaId <= 0) {
            return $this->error('media_id es obligatorio.', 422);
        }

        $media = $this->mediaLibrary()->findById($mediaId);
        if (!is_array($media)) {
            return $this->error('Medio no encontrado.', 404);
        }

        return $this->success('read_media', 'media', $mediaId, $this->mediaRowForAgent($media), 200);
    }

    private function uploadMedia(array $payload): array
    {
        if (!$this->hasAllScopes(['media:write'])) {
            return $this->forbidden('Scope requerido: media:write');
        }

        $uploadedBy = max(0, (int) ($this->apiKey['user_id'] ?? 0));
        $originalName = trim((string) ($payload['original_name'] ?? $payload['name'] ?? ''));
        $encoded = trim((string) ($payload['content_base64'] ?? $payload['data_base64'] ?? ''));
        if ($uploadedBy <= 0 || $originalName === '' || $encoded === '') {
            return $this->error('original_name, content_base64 y un usuario agente son obligatorios.', 422);
        }

        if (preg_match('/^data:[^;]+;base64,/i', $encoded) === 1) {
            $encoded = (string) preg_replace('/^data:[^;]+;base64,/i', '', $encoded);
        }
        $encoded = str_replace(["\r", "\n", "\t", ' '], '', $encoded);
        $content = base64_decode($encoded, true);
        if (!is_string($content) || $content === '') {
            return $this->error('content_base64 no contiene un archivo válido.', 422);
        }
        if (strlen($content) > 10485760) {
            return $this->error('El archivo excede el máximo permitido de 10 MB.', 422);
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'crm_media_agent_');
        if (!is_string($tmpFile) || $tmpFile === '' || file_put_contents($tmpFile, $content) !== strlen($content)) {
            if (is_string($tmpFile) && $tmpFile !== '' && is_file($tmpFile)) {
                @unlink($tmpFile);
            }
            return $this->error('No se pudo preparar el archivo para MediaLibrary.', 500);
        }

        $entityType = trim((string) ($payload['entity_type'] ?? ''));
        $entityId = max(0, (int) ($payload['entity_id'] ?? 0));
        $options = [
            'uploaded_by' => $uploadedBy,
            'allow_local_tmp' => true,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'access_scope' => (string) ($payload['access_scope'] ?? 'owner_admin'),
        ];
        $safeEntityType = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $entityType), '_-');
        if ($safeEntityType !== '' && $entityId > 0) {
            $options['relative_dir'] = 'uploads/media/' . $safeEntityType . '/' . $entityId;
        }

        try {
            $result = $this->mediaLibrary()->upload([
                'tmp_name' => $tmpFile,
                'name' => $originalName,
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($content),
            ], $options);
        } catch (Throwable $e) {
            return $this->error('No se pudo subir el medio al core.', 500);
        } finally {
            if (is_file($tmpFile)) {
                @unlink($tmpFile);
            }
        }

        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo registrar el medio.'), 422);
        }

        $media = is_array($result['media'] ?? null) ? $result['media'] : [];
        $mediaId = (int) ($media['id'] ?? 0);
        $this->auditMediaMutation('upload', $mediaId, $media);
        return $this->success('upload_media', 'media', $mediaId, $this->mediaRowForAgent($media), 201);
    }

    private function unlinkMedia(array $payload): array
    {
        if (!$this->hasAllScopes(['media:write'])) {
            return $this->forbidden('Scope requerido: media:write');
        }

        $mediaId = max(0, (int) ($payload['media_id'] ?? $payload['id'] ?? 0));
        $entityType = trim((string) ($payload['entity_type'] ?? ''));
        $entityId = max(0, (int) ($payload['entity_id'] ?? 0));
        if ($mediaId <= 0 || $entityType === '' || $entityId <= 0) {
            return $this->error('media_id, entity_type y entity_id son obligatorios.', 422);
        }

        $result = $this->mediaLibrary()->unlinkFromEntity($mediaId, $entityType, $entityId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo desvincular el medio.'), (int) ($result['status'] ?? 500));
        }

        $this->auditMediaMutation('unlink', $mediaId, [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'changed' => (bool) ($result['changed'] ?? false),
        ]);
        return $this->success('unlink_media', 'media', $mediaId, [
            'media' => $this->mediaRowForAgent((array) ($result['media'] ?? [])),
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'changed' => (bool) ($result['changed'] ?? false),
        ], 200);
    }

    private function deleteMedia(array $payload): array
    {
        if (!$this->hasAllScopes(['media:write'])) {
            return $this->forbidden('Scope requerido: media:write');
        }

        $mediaId = max(0, (int) ($payload['media_id'] ?? $payload['id'] ?? 0));
        if ($mediaId <= 0) {
            return $this->error('media_id es obligatorio.', 422);
        }

        $media = $this->mediaLibrary()->findById($mediaId);
        if (!is_array($media)) {
            return $this->error('Medio no encontrado.', 404);
        }
        $result = $this->mediaLibrary()->delete($mediaId);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo eliminar el medio.'), (int) ($result['status'] ?? 500));
        }

        $this->auditMediaMutation('delete', $mediaId, [
            'original_name' => (string) ($media['original_name'] ?? ''),
            'mime_type' => (string) ($media['mime_type'] ?? ''),
            'entity_type' => (string) ($media['entity_type'] ?? ''),
            'entity_id' => (int) ($media['entity_id'] ?? 0),
        ]);
        return $this->success('delete_media', 'media', $mediaId, [
            'id' => $mediaId,
            'deleted' => true,
            'original_name' => (string) ($media['original_name'] ?? ''),
        ], 200);
    }

    private function mediaRowForAgent(array $media): array
    {
        $mediaId = max(0, (int) ($media['id'] ?? 0));
        $row = [
            'id' => $mediaId,
            'filename' => (string) ($media['filename'] ?? ''),
            'original_name' => (string) ($media['original_name'] ?? ''),
            'mime_type' => (string) ($media['mime_type'] ?? ''),
            'size' => (int) ($media['size'] ?? 0),
            'entity_type' => (string) ($media['entity_type'] ?? ''),
            'entity_id' => (int) ($media['entity_id'] ?? 0),
            'access_scope' => (string) ($media['access_scope'] ?? 'owner_admin'),
            'uploaded_by' => (int) ($media['uploaded_by'] ?? 0),
            'created_at' => (string) ($media['created_at'] ?? ''),
            'thumbnail_path' => (string) ($media['thumbnail_path'] ?? ''),
            'download_url' => $mediaId > 0 ? '/router.php?view=media&action=download&id=' . $mediaId : '',
        ];
        if ($row['thumbnail_path'] !== '' && $mediaId > 0) {
            $row['thumbnail_url'] = $row['download_url'];
        }
        return $row;
    }

    private function auditMediaMutation(string $action, int $mediaId, array $metadata): void
    {
        if ($mediaId <= 0 || !function_exists('audit_write')) {
            return;
        }
        audit_write($this->pdo, [
            'actor_type' => 'agent',
            'actor_user_id' => max(0, (int) ($this->apiKey['user_id'] ?? 0)),
            'actor_label' => (string) ($this->apiKey['key_prefix'] ?? 'agent'),
            'event_type' => 'object_action',
            'event_name' => 'agent.media.' . strtolower(trim($action)),
            'resource_type' => 'media',
            'resource_id' => (string) $mediaId,
            'metadata' => $metadata,
        ]);
    }

    private function createCommercialDocument(string $documentType, string $actionId, array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }

        $result = $this->commercialDocumentService()->create($documentType, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return $this->success($actionId, $documentType, (int) ($data['id'] ?? 0), $data, (int) ($result['status'] ?? 201));
    }

    private function listExpenses(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:read'])) {
            return $this->forbidden('Scope requerido: commercial_documents:read');
        }
        $result = $this->expenseService()->list($this->expenseGroupId(), $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('list_expenses', 'expense', null, [
            'items' => $result['items'] ?? [],
            'total' => $result['total'] ?? 0,
            'page' => $result['page'] ?? 1,
            'pages' => $result['pages'] ?? 1,
            '_canonical_url' => '/api/v1/expenses',
            '_preview_url' => '/router.php?view=gestion&section=gastos&mode=list',
            '_ui_visible_in' => ['gestion'],
        ], 200);
    }

    private function readExpense(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:read'])) {
            return $this->forbidden('Scope requerido: commercial_documents:read');
        }
        $expenseId = max(0, (int) ($payload['expense_id'] ?? 0));
        if ($expenseId <= 0) {
            return $this->error('expense_id es obligatorio.', 422);
        }
        $result = $this->expenseService()->show($this->expenseGroupId(), $expenseId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('read_expense', 'expense', $expenseId, (array) ($result['data'] ?? []), 200);
    }

    private function createExpense(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }
        $result = $this->expenseService()->create($this->expenseGroupId(), $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $data = (array) ($result['data'] ?? []);
        $first = is_array($data['items'][0] ?? null) ? $data['items'][0] : $data;
        return $this->success('create_expense', 'expense', (int) ($first['id'] ?? 0), $data, (int) ($result['status'] ?? 201));
    }

    private function updateExpense(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }
        $expenseId = max(0, (int) ($payload['expense_id'] ?? 0));
        if ($expenseId <= 0) {
            return $this->error('expense_id es obligatorio.', 422);
        }
        unset($payload['expense_id']);
        $result = $this->expenseService()->update($this->expenseGroupId(), $expenseId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('update_expense', 'expense', $expenseId, (array) ($result['data'] ?? []), 200);
    }

    private function deleteExpense(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }
        $expenseId = max(0, (int) ($payload['expense_id'] ?? 0));
        if ($expenseId <= 0) {
            return $this->error('expense_id es obligatorio.', 422);
        }
        $result = $this->expenseService()->delete($this->expenseGroupId(), $expenseId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('delete_expense', 'expense', $expenseId, (array) ($result['data'] ?? []), 200);
    }

    private function convertProposalToBudget(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }

        $proposalId = max(0, (int) ($payload['proposal_id'] ?? 0));
        if ($proposalId <= 0) {
            return $this->error('proposal_id es obligatorio.', 422);
        }

        $result = $this->commercialDocumentService()->convertProposalToBudget($proposalId, $payload, (int) ($this->apiKey['user_id'] ?? 0), $this->commercialGroupId());
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return $this->success('convert_proposal_to_budget', 'budget', (int) ($data['id'] ?? 0), $data, (int) ($result['status'] ?? 201));
    }

    private function updateCommercialDocumentStatus(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }

        $documentType = strtolower(trim((string) ($payload['document_type'] ?? '')));
        $documentId = max(0, (int) ($payload['document_id'] ?? 0));
        $status = trim((string) ($payload['status'] ?? ''));
        if ($documentType === '' || $documentId <= 0 || $status === '') {
            return $this->error('document_type, document_id y status son obligatorios.', 422);
        }

        $result = $this->commercialDocumentService()->update($documentType, $documentId, ['status' => $status], (int) ($this->apiKey['user_id'] ?? 0), $this->commercialGroupId());
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return $this->success('update_commercial_document_status', (string) ($data['document_type'] ?? $documentType), $documentId, $data, (int) ($result['status'] ?? 200));
    }

    private function sendCommercialDocument(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }
        if (!$this->hasAllScopes(['emails:send'])) {
            return $this->forbidden('Scope requerido: emails:send');
        }

        $documentType = strtolower(trim((string) ($payload['document_type'] ?? '')));
        $documentId = max(0, (int) ($payload['document_id'] ?? 0));
        if ($documentType === '' || $documentId <= 0) {
            return $this->error('document_type y document_id son obligatorios.', 422);
        }

        $result = $this->commercialDocumentService()->sendByEmail($documentType, $documentId, $payload, (int) ($this->apiKey['user_id'] ?? 0), $this->commercialGroupId());
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return $this->success('send_commercial_document', (string) ($data['document_type'] ?? $documentType), $documentId, $data, (int) ($result['status'] ?? 200));
    }

    private function sendEmail(array $payload): array
    {
        if (!$this->hasAllScopes(['emails:send'])) {
            return $this->forbidden('Scope requerido: emails:send');
        }

        $result = $this->outboundEmailService()->send($payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $logId = max(0, (int) ($data['log_id'] ?? 0));
        return $this->success('send_email', $logId > 0 ? 'email_log' : 'email_delivery', $logId, $data, (int) ($result['status'] ?? 201));
    }

    private function listCampaigns(array $payload): array
    {
        if (!$this->hasAllScopes(['campaigns:read'])) {
            return $this->forbidden('Scope requerido: campaigns:read');
        }

        $page = max(1, (int) ($payload['page'] ?? 1));
        $limit = min(100, max(1, (int) ($payload['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        $status = strtolower(trim((string) ($payload['status'] ?? '')));
        $provider = strtolower(trim((string) ($payload['provider'] ?? '')));
        $search = trim((string) ($payload['q'] ?? ''));

        $where = ['1=1'];
        $params = [];
        if ($status !== '') {
            $where[] = 'LOWER(TRIM(COALESCE(c.status, \'\'))) = :status';
            $params[':status'] = $status;
        }
        if ($provider !== '') {
            $where[] = 'LOWER(TRIM(COALESCE(c.delivery_provider, \'\'))) = :provider';
            $params[':provider'] = $provider;
        }
        if ($search !== '') {
            $where[] = 'LOWER(COALESCE(c.subject, \'\')) LIKE LOWER(:q)';
            $params[':q'] = '%' . $search . '%';
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM email_campaigns c WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT
                c.*,
                COALESCE(d.total_deliveries, 0) AS total_deliveries,
                COALESCE(d.sent_deliveries, 0) AS sent_deliveries,
                COALESCE(d.failed_deliveries, 0) AS failed_deliveries,
                COALESCE(d.pending_deliveries, 0) AS pending_deliveries
            FROM email_campaigns c
            LEFT JOIN (
                SELECT
                    campaign_id,
                    COUNT(*) AS total_deliveries,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_deliveries,
                    SUM(CASE WHEN status IN ('failed', 'cancelled') THEN 1 ELSE 0 END) AS failed_deliveries,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_deliveries
                FROM email_campaign_deliveries
                GROUP BY campaign_id
            ) d ON d.campaign_id = c.id
            WHERE {$whereSql}
            ORDER BY COALESCE(c.scheduled_at, c.created_at) DESC, c.id DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map(fn(array $row): array => $this->decorateCampaignRow($row), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);

        return $this->success('list_campaigns', 'email_campaign', null, [
            'items' => $items,
            'count' => count($items),
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil(max(1, $total) / $limit),
            '_canonical_url' => '/api/v1/campaigns',
            '_preview_url' => '/router.php?view=mensajes',
            '_ui_visible_in' => ['mensajes', 'clientes', 'prospectos'],
        ], 200);
    }

    private function readCampaign(array $payload): array
    {
        if (!$this->hasAllScopes(['campaigns:read'])) {
            return $this->forbidden('Scope requerido: campaigns:read');
        }

        $campaignId = max(0, (int) ($payload['campaign_id'] ?? 0));
        if ($campaignId <= 0) {
            return $this->error('campaign_id es obligatorio.', 422);
        }

        $campaign = $this->fetchCampaignRow($campaignId);
        if ($campaign === null) {
            return $this->error('Campaña no encontrada.', 404);
        }

        $include = strtolower(trim((string) ($payload['include'] ?? '')));
        $data = $this->decorateCampaignRow($campaign);
        if (in_array($include, ['all', 'deliveries'], true)) {
            $data['deliveries'] = $this->fetchCampaignDeliveriesData($campaignId);
        }
        if (in_array($include, ['all', 'events'], true)) {
            $data['events'] = $this->fetchCampaignEventsData($campaignId);
        }

        return $this->success('read_campaign', 'email_campaign', $campaignId, $data, 200);
    }

    private function createCampaign(array $payload): array
    {
        if (!$this->hasAllScopes(['campaigns:write'])) {
            return $this->forbidden('Scope requerido: campaigns:write');
        }

        $subject = trim((string) ($payload['subject'] ?? ''));
        $content = trim((string) ($payload['content'] ?? ''));
        if ($subject === '' || $content === '') {
            return $this->error('subject y content son obligatorios.', 422);
        }

        $filters = $this->buildCampaignFilters($payload);
        $templateId = max(0, (int) ($payload['template_id'] ?? 0));
        $provider = $this->normalizeCampaignProvider((string) ($payload['delivery_provider'] ?? 'default'));
        $dripRate = min(60, max(1, (int) ($payload['drip_rate'] ?? 5)));
        $dispatchNow = $this->isTruthy($payload['dispatch_now'] ?? false);
        $scheduledAt = $this->normalizeActionDatetime((string) ($payload['scheduled_at'] ?? ''));
        if ($dispatchNow) {
            $scheduledAt = null;
        }
        $status = $scheduledAt !== null ? 'scheduled' : 'draft';

        $filtersJson = json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($filtersJson) || $filtersJson === '') {
            $filtersJson = '{}';
        }

        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO email_campaigns (
                    subject, content, filters, attachments, status, drip_rate, scheduled_at,
                    template_id, template_snapshot_subject, template_snapshot_content, delivery_provider
                ) VALUES (
                    :subject, :content, :filters, :attachments, :status, :drip_rate, :scheduled_at,
                    :template_id, :template_snapshot_subject, :template_snapshot_content, :delivery_provider
                )
            ');
            $stmt->execute([
                ':subject' => $subject,
                ':content' => $content,
                ':filters' => $filtersJson,
                ':attachments' => '[]',
                ':status' => $status,
                ':drip_rate' => $dripRate,
                ':scheduled_at' => $scheduledAt,
                ':template_id' => $templateId > 0 ? $templateId : null,
                ':template_snapshot_subject' => $subject,
                ':template_snapshot_content' => $content,
                ':delivery_provider' => $provider,
            ]);
        } catch (Throwable) {
            $stmt = $this->pdo->prepare('
                INSERT INTO email_campaigns (subject, content, filters, attachments, status, drip_rate, scheduled_at)
                VALUES (:subject, :content, :filters, :attachments, :status, :drip_rate, :scheduled_at)
            ');
            $stmt->execute([
                ':subject' => $subject,
                ':content' => $content,
                ':filters' => $filtersJson,
                ':attachments' => '[]',
                ':status' => $status,
                ':drip_rate' => $dripRate,
                ':scheduled_at' => $scheduledAt,
            ]);
        }

        $campaignId = (int) $this->pdo->lastInsertId();
        if ($dispatchNow) {
            $dispatch = mensajes_dispatch_campaign($this->pdo, $campaignId);
            if (!($dispatch['ok'] ?? false)) {
                return $this->error((string) ($dispatch['error'] ?? 'No se pudo despachar la campaña.'), 422);
            }
        }

        $campaign = $this->fetchCampaignRow($campaignId);
        return $this->success('create_campaign', 'email_campaign', $campaignId, $campaign ? $this->decorateCampaignRow($campaign) : ['id' => $campaignId], 201);
    }

    private function updateCampaign(array $payload): array
    {
        if (!$this->hasAllScopes(['campaigns:write'])) {
            return $this->forbidden('Scope requerido: campaigns:write');
        }

        $campaignId = max(0, (int) ($payload['campaign_id'] ?? 0));
        if ($campaignId <= 0) {
            return $this->error('campaign_id es obligatorio.', 422);
        }

        $current = $this->fetchCampaignRow($campaignId);
        if ($current === null) {
            return $this->error('Campaña no encontrada.', 404);
        }

        $sets = [];
        $params = [':id' => $campaignId];
        if (array_key_exists('subject', $payload)) {
            $subject = trim((string) ($payload['subject'] ?? ''));
            if ($subject === '') {
                return $this->error('subject no puede quedar vacío.', 422);
            }
            $sets[] = 'subject = :subject';
            $params[':subject'] = $subject;
            if ($this->hasColumn('email_campaigns', 'template_snapshot_subject')) {
                $sets[] = 'template_snapshot_subject = :template_snapshot_subject';
                $params[':template_snapshot_subject'] = $subject;
            }
        }
        if (array_key_exists('content', $payload)) {
            $content = trim((string) ($payload['content'] ?? ''));
            if ($content === '') {
                return $this->error('content no puede quedar vacío.', 422);
            }
            $sets[] = 'content = :content';
            $params[':content'] = $content;
            if ($this->hasColumn('email_campaigns', 'template_snapshot_content')) {
                $sets[] = 'template_snapshot_content = :template_snapshot_content';
                $params[':template_snapshot_content'] = $content;
            }
        }
        if (
            array_key_exists('filters', $payload)
            || array_key_exists('filter_province', $payload)
            || array_key_exists('filter_city', $payload)
            || array_key_exists('province', $payload)
            || array_key_exists('city', $payload)
            || array_key_exists('tags', $payload)
            || array_key_exists('template_key', $payload)
            || array_key_exists('delivery_provider', $payload)
        ) {
            $filters = $this->buildCampaignFilters($payload, is_array($current['filters_decoded'] ?? null) ? $current['filters_decoded'] : []);
            $encodedFilters = json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $sets[] = 'filters = :filters';
            $params[':filters'] = is_string($encodedFilters) && $encodedFilters !== '' ? $encodedFilters : '{}';
        }
        if (array_key_exists('drip_rate', $payload)) {
            $sets[] = 'drip_rate = :drip_rate';
            $params[':drip_rate'] = min(60, max(1, (int) ($payload['drip_rate'] ?? 5)));
        }
        if (array_key_exists('scheduled_at', $payload)) {
            $sets[] = 'scheduled_at = :scheduled_at';
            $params[':scheduled_at'] = $this->normalizeActionDatetime((string) ($payload['scheduled_at'] ?? ''));
        }
        if (array_key_exists('status', $payload)) {
            $nextStatus = strtolower(trim((string) ($payload['status'] ?? '')));
            if (!in_array($nextStatus, ['draft', 'scheduled', 'paused'], true)) {
                return $this->error('status inválido para edición directa.', 422);
            }
            $sets[] = 'status = :status';
            $params[':status'] = $nextStatus;
        }
        if (array_key_exists('delivery_provider', $payload) && $this->hasColumn('email_campaigns', 'delivery_provider')) {
            $sets[] = 'delivery_provider = :delivery_provider';
            $params[':delivery_provider'] = $this->normalizeCampaignProvider((string) ($payload['delivery_provider'] ?? 'default'));
        }
        if (array_key_exists('template_id', $payload) && $this->hasColumn('email_campaigns', 'template_id')) {
            $sets[] = 'template_id = :template_id';
            $params[':template_id'] = max(0, (int) ($payload['template_id'] ?? 0)) ?: null;
        }
        if ($sets === []) {
            return $this->error('No se enviaron cambios.', 422);
        }

        $stmt = $this->pdo->prepare('UPDATE email_campaigns SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $stmt->execute($params);

        $campaign = $this->fetchCampaignRow($campaignId);
        return $this->success('update_campaign', 'email_campaign', $campaignId, $campaign ? $this->decorateCampaignRow($campaign) : ['id' => $campaignId], 200);
    }

    private function dispatchCampaign(array $payload): array
    {
        if (!$this->hasAllScopes(['campaigns:write'])) {
            return $this->forbidden('Scope requerido: campaigns:write');
        }

        $campaignId = max(0, (int) ($payload['campaign_id'] ?? 0));
        if ($campaignId <= 0) {
            return $this->error('campaign_id es obligatorio.', 422);
        }

        $dispatch = mensajes_dispatch_campaign($this->pdo, $campaignId);
        if (!($dispatch['ok'] ?? false)) {
            return $this->error((string) ($dispatch['error'] ?? 'No se pudo despachar la campaña.'), 422);
        }

        return $this->success('dispatch_campaign', 'email_campaign', $campaignId, [
            'campaign_id' => $campaignId,
            'queued_recipients' => (int) ($dispatch['queued_recipients'] ?? 0),
            'status' => (string) ($dispatch['status'] ?? 'processing'),
        ], 200);
    }

    private function controlCampaign(array $payload, string $operation): array
    {
        if (!$this->hasAllScopes(['campaigns:write'])) {
            return $this->forbidden('Scope requerido: campaigns:write');
        }

        $campaignId = max(0, (int) ($payload['campaign_id'] ?? 0));
        if ($campaignId <= 0) {
            return $this->error('campaign_id es obligatorio.', 422);
        }

        $result = mensajes_campaign_control($this->pdo, $campaignId, $operation);
        if (!($result['ok'] ?? false)) {
            return $this->error((string) ($result['error'] ?? 'No se pudo operar la campaña.'), 422);
        }

        return $this->success($operation . '_campaign', 'email_campaign', $campaignId, [
            'campaign_id' => $campaignId,
            'status' => (string) ($result['status'] ?? ''),
            'result_type' => (string) ($result['result_type'] ?? 'campaign_updated'),
        ], 200);
    }

    private function readCampaignDeliveries(array $payload): array
    {
        if (!$this->hasAllScopes(['campaigns:read'])) {
            return $this->forbidden('Scope requerido: campaigns:read');
        }

        $campaignId = max(0, (int) ($payload['campaign_id'] ?? 0));
        if ($campaignId <= 0) {
            return $this->error('campaign_id es obligatorio.', 422);
        }
        if ($this->fetchCampaignRow($campaignId) === null) {
            return $this->error('Campaña no encontrada.', 404);
        }

        return $this->success('read_campaign_deliveries', 'email_campaign_delivery', $campaignId, [
            'campaign_id' => $campaignId,
            'items' => $this->fetchCampaignDeliveriesData($campaignId),
        ], 200);
    }

    private function readCampaignEvents(array $payload): array
    {
        if (!$this->hasAllScopes(['campaigns:read'])) {
            return $this->forbidden('Scope requerido: campaigns:read');
        }

        $campaignId = max(0, (int) ($payload['campaign_id'] ?? 0));
        if ($campaignId <= 0) {
            return $this->error('campaign_id es obligatorio.', 422);
        }
        if ($this->fetchCampaignRow($campaignId) === null) {
            return $this->error('Campaña no encontrada.', 404);
        }

        return $this->success('read_campaign_events', 'email_campaign_event', $campaignId, [
            'campaign_id' => $campaignId,
            'items' => $this->fetchCampaignEventsData($campaignId),
        ], 200);
    }

    private function listMailThreads(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:read'])) {
            return $this->forbidden('Scope requerido: mailboxes:read');
        }

        $result = (new MailMonitoringService($this->pdo))->listThreads([
            'page' => (int) ($payload['page'] ?? 1),
            'limit' => (int) ($payload['limit'] ?? 25),
            'mailbox_id' => (int) ($payload['mailbox_id'] ?? 0),
            'status' => (string) ($payload['status'] ?? ''),
            'needs_reply' => $payload['needs_reply'] ?? null,
            'entity_type' => (string) ($payload['entity_type'] ?? ''),
            'entity_id' => (int) ($payload['entity_id'] ?? 0),
            'q' => (string) ($payload['q'] ?? ''),
        ]);

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Hilos de correo',
            'data' => [
                'entity_type' => 'mailbox_collection',
                'entity_id' => null,
                'payload' => $result,
                'canonical_url' => '/api/v1/mail/threads',
                'preview_url' => '/router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard',
                'ui_visible_in' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
            ],
        ];
    }

    private function readMailThread(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:read'])) {
            return $this->forbidden('Scope requerido: mailboxes:read');
        }

        $threadId = max(0, (int) ($payload['thread_id'] ?? 0));
        if ($threadId <= 0) {
            return $this->error('thread_id es obligatorio.', 422);
        }

        $monitoring = new MailMonitoringService($this->pdo);
        $thread = $monitoring->getThreadDetail($threadId);
        if ($thread === null) {
            return $this->error('Hilo de correo no encontrado.', 404);
        }

        $messages = $monitoring->getThreadMessages($threadId, (int) ($payload['messages_limit'] ?? 80));
        $includeAttachmentContent = $this->toBoolean($payload['include_attachment_content'] ?? false);
        $attachmentMaxBytes = $this->normalizeAgentAttachmentMaxBytes($payload['attachment_max_bytes'] ?? null);

        return $this->success('read_mail_thread', 'mail_thread', $threadId, [
            'thread' => $thread,
            'messages' => $this->normalizeMailThreadMessagesForAgent($messages, $includeAttachmentContent, $attachmentMaxBytes),
        ], 200);
    }

    private function replyMailThread(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:reply'])) {
            return $this->forbidden('Scope requerido: mailboxes:reply');
        }

        $threadId = max(0, (int) ($payload['thread_id'] ?? 0));
        if ($threadId <= 0) {
            return $this->error('thread_id es obligatorio.', 422);
        }

        $monitoring = new MailMonitoringService($this->pdo);
        $thread = $monitoring->getThreadDetail($threadId);
        if ($thread === null) {
            return $this->error('Hilo de correo no encontrado.', 404);
        }

        $messages = $monitoring->getThreadMessages($threadId, 120);
        $contact = $monitoring->getLatestInboundContact($threadId);
        if ($contact === null || ($contact['email'] ?? '') === '') {
            return $this->error('El hilo no tiene remitente entrante utilizable para responder.', 422);
        }

        $subject = trim((string) ($payload['subject'] ?? ($thread['subject'] ?? '')));
        if ($subject === '') {
            return $this->error('No se pudo resolver el asunto del hilo.', 422);
        }
        if (!preg_match('/^re:/i', $subject)) {
            $subject = 'Re: ' . $subject;
        }

        $replyPayload = $payload;
        $replyPayload['thread_id'] = $threadId;
        $replyPayload['to_email'] = trim((string) ($payload['to_email'] ?? ($contact['email'] ?? '')));
        $replyPayload['to_name'] = trim((string) ($payload['to_name'] ?? ($contact['name'] ?? '')));
        $replyPayload['subject'] = $subject;
        $replyPayload['source'] = trim((string) ($payload['source'] ?? 'ai')) !== '' ? (string) ($payload['source'] ?? 'ai') : 'ai';
        $replyPayload['in_reply_to'] = trim((string) ($contact['message_id'] ?? ''));
        $replyPayload['references'] = array_values(array_filter(array_map(
            static fn(array $message): string => trim((string) ($message['message_id'] ?? '')),
            $messages
        )));

        $primaryEntityType = strtolower(trim((string) ($thread['primary_entity_type'] ?? '')));
        $primaryEntityId = max(0, (int) ($thread['primary_entity_id'] ?? 0));
        if ($primaryEntityType === 'client') {
            $replyPayload['client_id'] = $primaryEntityId;
        } elseif ($primaryEntityType === 'prospect') {
            $replyPayload['prospect_id'] = $primaryEntityId;
        } elseif (in_array($primaryEntityType, ['proposal', 'budget'], true)) {
            $replyPayload['commercial_document_type'] = $primaryEntityType;
            $replyPayload['commercial_document_id'] = $primaryEntityId;
        }

        $result = $this->outboundEmailService()->send($replyPayload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return $this->success('reply_mail_thread', 'mail_thread', $threadId, [
            'thread' => $monitoring->getThreadDetail($threadId),
            'messages' => $monitoring->getThreadMessages($threadId, 120),
            'reply' => $data,
        ], (int) ($result['status'] ?? 201));
    }

    private function readMailMessage(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:read'])) {
            return $this->forbidden('Scope requerido: mailboxes:read');
        }

        $messageId = max(0, (int) ($payload['message_id'] ?? $payload['id'] ?? 0));
        if ($messageId <= 0) {
            return $this->error('message_id es obligatorio.', 422);
        }

        $message = (new MailMonitoringService($this->pdo))->getMessageDetail($messageId);
        if ($message === null) {
            return $this->error('Mensaje de correo no encontrado.', 404);
        }

        $includeAttachmentContent = $this->toBoolean($payload['include_attachment_content'] ?? false);
        $attachmentMaxBytes = $this->normalizeAgentAttachmentMaxBytes($payload['attachment_max_bytes'] ?? null);

        return $this->success(
            'read_mail_message',
            'mail_message',
            $messageId,
            $this->normalizeMailMessageForAgent($message, $includeAttachmentContent, $attachmentMaxBytes),
            200
        );
    }

    private function readMailAttachment(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:read'])) {
            return $this->forbidden('Scope requerido: mailboxes:read');
        }

        $attachmentId = max(0, (int) ($payload['attachment_id'] ?? $payload['id'] ?? 0));
        if ($attachmentId <= 0) {
            return $this->error('attachment_id es obligatorio.', 422);
        }

        $attachment = $this->emailAttachmentService()->findById($attachmentId);
        if ($attachment === null) {
            return $this->error('Adjunto de correo no encontrado.', 404);
        }

        $includeContent = $this->toBoolean($payload['include_content'] ?? false);
        $maxBytes = $this->normalizeAgentAttachmentMaxBytes($payload['max_bytes'] ?? null);

        return $this->success(
            'read_mail_attachment',
            'mail_attachment',
            $attachmentId,
            $this->normalizeMailAttachmentForAgent($attachment, $includeContent, $maxBytes),
            200
        );
    }

    private function forwardMailMessage(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:reply'])) {
            return $this->forbidden('Scope requerido: mailboxes:reply');
        }

        $messageId = max(0, (int) ($payload['message_id'] ?? $payload['id'] ?? 0));
        if ($messageId <= 0) {
            return $this->error('message_id es obligatorio.', 422);
        }

        $message = (new MailMonitoringService($this->pdo))->getMessageDetail($messageId);
        if ($message === null) {
            return $this->error('Mensaje de correo no encontrado.', 404);
        }

        $toEmail = trim((string) ($payload['to_email'] ?? ''));
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return $this->error('to_email es obligatorio y debe ser válido.', 422);
        }

        $toName = trim((string) ($payload['to_name'] ?? ''));
        $source = trim((string) ($payload['source'] ?? 'ai')) !== '' ? (string) ($payload['source'] ?? 'ai') : 'ai';
        $subject = trim((string) ($payload['subject'] ?? ''));
        if ($subject === '') {
            $subject = trim((string) ($message['subject'] ?? ''));
        }
        if ($subject === '') {
            $subject = 'Mensaje reenviado';
        }
        if (!preg_match('/^fwd:/i', $subject)) {
            $subject = 'Fwd: ' . $subject;
        }

        $forwardPayload = $payload;
        $forwardPayload['to_email'] = $toEmail;
        $forwardPayload['to_name'] = $toName;
        $forwardPayload['subject'] = $subject;
        $forwardPayload['source'] = $source;
        $forwardPayload['text_body'] = $this->buildForwardTextBody($message, $payload);
        $forwardPayload['html_body'] = $this->buildForwardHtmlBody($message, $payload);
        $forwardPayload['attachment_ids'] = $this->resolveForwardAttachmentIds($message, $payload);

        $primaryEntityType = strtolower(trim((string) ($message['primary_entity_type'] ?? '')));
        $primaryEntityId = max(0, (int) ($message['primary_entity_id'] ?? 0));
        if ($primaryEntityType === 'client') {
            $forwardPayload['client_id'] = $primaryEntityId;
        } elseif ($primaryEntityType === 'prospect') {
            $forwardPayload['prospect_id'] = $primaryEntityId;
        } elseif (in_array($primaryEntityType, ['proposal', 'budget'], true)) {
            $forwardPayload['commercial_document_type'] = $primaryEntityType;
            $forwardPayload['commercial_document_id'] = $primaryEntityId;
        }

        $result = $this->outboundEmailService()->send($forwardPayload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        return $this->success(
            'forward_mail_message',
            'mail_message',
            $messageId,
            [
                'source_message' => $this->normalizeMailMessageForAgent($message, false, 262144),
                'forward' => is_array($result['data'] ?? null) ? $result['data'] : [],
            ],
            (int) ($result['status'] ?? 201)
        );
    }

    private function assignMailThread(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:manage'])) {
            return $this->forbidden('Scope requerido: mailboxes:manage');
        }
        $threadId = max(0, (int) ($payload['thread_id'] ?? 0));
        if ($threadId <= 0) {
            return $this->error('thread_id es obligatorio.', 422);
        }

        $result = $this->mailThreadMutationService()->assignThread($threadId, (int) ($payload['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('assign_mail_thread', 'mail_thread', $threadId, $result['data'] ?? [], (int) ($result['status'] ?? 200));
    }

    private function linkMailThreadToEntity(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:manage'])) {
            return $this->forbidden('Scope requerido: mailboxes:manage');
        }
        $threadId = max(0, (int) ($payload['thread_id'] ?? 0));
        if ($threadId <= 0) {
            return $this->error('thread_id es obligatorio.', 422);
        }

        $result = $this->mailThreadMutationService()->linkThreadToEntity(
            $threadId,
            (string) ($payload['entity_type'] ?? ''),
            (int) ($payload['entity_id'] ?? 0)
        );
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('link_mail_thread_to_entity', 'mail_thread', $threadId, $result['data'] ?? [], (int) ($result['status'] ?? 200));
    }

    private function convertMailThreadToTicket(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:manage'])) {
            return $this->forbidden('Scope requerido: mailboxes:manage');
        }
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }
        $threadId = max(0, (int) ($payload['thread_id'] ?? 0));
        if ($threadId <= 0) {
            return $this->error('thread_id es obligatorio.', 422);
        }

        $result = $this->mailThreadMutationService()->convertThreadToTicket($threadId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $ticket = is_array(($result['data'] ?? [])['ticket'] ?? null) ? ($result['data'] ?? [])['ticket'] : [];
        $ticketId = max(0, (int) ($ticket['id'] ?? 0));
        return $this->success('convert_mail_thread_to_ticket', 'ticket', $ticketId, $result['data'] ?? [], (int) ($result['status'] ?? 201));
    }

    private function linkMailMessageToEntity(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:manage'])) {
            return $this->forbidden('Scope requerido: mailboxes:manage');
        }
        $messageId = max(0, (int) ($payload['message_id'] ?? $payload['id'] ?? 0));
        if ($messageId <= 0) {
            return $this->error('message_id es obligatorio.', 422);
        }

        $result = $this->mailThreadMutationService()->linkMessageToEntity(
            $messageId,
            (string) ($payload['entity_type'] ?? ''),
            (int) ($payload['entity_id'] ?? 0),
            in_array(strtolower(trim((string) ($payload['set_primary'] ?? '0'))), ['1', 'true', 'yes', 'on', 'si'], true)
        );
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        return $this->success('link_mail_message_to_entity', 'mail_message', $messageId, $result['data'] ?? [], (int) ($result['status'] ?? 200));
    }

    private function convertMailMessageToTicket(array $payload): array
    {
        if (!$this->hasAllScopes(['mailboxes:manage'])) {
            return $this->forbidden('Scope requerido: mailboxes:manage');
        }
        if (!$this->hasAllScopes(['tickets:write'])) {
            return $this->forbidden('Scope requerido: tickets:write');
        }

        $messageId = max(0, (int) ($payload['message_id'] ?? $payload['id'] ?? 0));
        if ($messageId <= 0) {
            return $this->error('message_id es obligatorio.', 422);
        }

        $result = $this->mailThreadMutationService()->convertMessageToTicket($messageId, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $ticket = is_array(($result['data'] ?? [])['ticket'] ?? null) ? ($result['data'] ?? [])['ticket'] : [];
        $ticketId = max(0, (int) ($ticket['id'] ?? 0));
        return $this->success('convert_mail_message_to_ticket', 'ticket', $ticketId, $result['data'] ?? [], (int) ($result['status'] ?? 201));
    }

    private function summarizeCoreChatTopic(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:read'])) {
            return $this->forbidden('Scope requerido: corechat:read');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->summarizeTopic($topicId, [
            'limit' => (int) ($payload['limit'] ?? 12),
        ]);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('summarize_corechat_topic', 'corechat_topic', $topicId, $result['data'] ?? [], 200);
    }

    private function postCoreChatMessage(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:write'])) {
            return $this->forbidden('Scope requerido: corechat:write');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->postMessage($topicId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $message = is_array(($result['data']['message'] ?? null)) ? $result['data']['message'] : [];
        return $this->success('post_corechat_message', 'corechat_message', (int) ($message['id'] ?? 0), $result['data'] ?? [], 201);
    }

    private function postCoreChatTopicSummary(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:write'])) {
            return $this->forbidden('Scope requerido: corechat:write');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->postTopicSummary($topicId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $message = is_array(($result['data']['message'] ?? null)) ? $result['data']['message'] : [];
        return $this->success('post_corechat_topic_summary', 'corechat_message', (int) ($message['id'] ?? 0), $result['data'] ?? [], 201);
    }

    private function createCoreChatChannel(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $result = $this->coreChatService()->createChannel($payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $channel = is_array(($result['data']['channel'] ?? null)) ? $result['data']['channel'] : [];
        return $this->success('create_corechat_channel', 'corechat_channel', (int) ($channel['id'] ?? 0), $result['data'] ?? [], 201);
    }

    private function renameCoreChatChannel(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $channelId = max(0, (int) ($payload['channel_id'] ?? $payload['id'] ?? 0));
        if ($channelId <= 0) {
            return $this->error('channel_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->renameChannel($channelId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $channel = is_array(($result['data']['channel'] ?? null)) ? $result['data']['channel'] : [];
        return $this->success('rename_corechat_channel', 'corechat_channel', (int) ($channel['id'] ?? $channelId), $result['data'] ?? [], 200);
    }

    private function archiveCoreChatChannel(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $channelId = max(0, (int) ($payload['channel_id'] ?? $payload['id'] ?? 0));
        if ($channelId <= 0) {
            return $this->error('channel_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->archiveChannel($channelId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('archive_corechat_channel', 'corechat_channel', $channelId, $result['data'] ?? [], 200);
    }

    private function deleteCoreChatChannel(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $channelId = max(0, (int) ($payload['channel_id'] ?? $payload['id'] ?? 0));
        if ($channelId <= 0) {
            return $this->error('channel_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->deleteChannel($channelId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('delete_corechat_channel', 'corechat_channel', $channelId, $result['data'] ?? [], 200);
    }

    private function createCoreChatTopic(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $result = $this->coreChatService()->createTopic($payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $topic = is_array(($result['data']['topic'] ?? null)) ? $result['data']['topic'] : [];
        return $this->success('create_corechat_topic', 'corechat_topic', (int) ($topic['id'] ?? 0), $result['data'] ?? [], 201);
    }

    private function renameCoreChatTopic(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? $payload['id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->renameTopic($topicId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $topic = is_array(($result['data']['topic'] ?? null)) ? $result['data']['topic'] : [];
        return $this->success('rename_corechat_topic', 'corechat_topic', (int) ($topic['id'] ?? $topicId), $result['data'] ?? [], 200);
    }

    private function archiveCoreChatTopic(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? $payload['id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->archiveTopic($topicId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('archive_corechat_topic', 'corechat_topic', $topicId, $result['data'] ?? [], 200);
    }

    private function deleteCoreChatTopic(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? $payload['id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->deleteTopic($topicId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('delete_corechat_topic', 'corechat_topic', $topicId, $result['data'] ?? [], 200);
    }

    private function moveCoreChatTopic(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:admin'])) {
            return $this->forbidden('Scope requerido: corechat:admin');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? $payload['id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->moveTopic($topicId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('move_corechat_topic', 'corechat_topic', $topicId, $result['data'] ?? [], 200);
    }

    private function setCoreChatTopicStatus(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:write'])) {
            return $this->forbidden('Scope requerido: corechat:write');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? $payload['id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->setTopicStatus($topicId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('set_corechat_topic_status', 'corechat_topic', $topicId, $result['data'] ?? [], 200);
    }

    private function setCoreChatTopicFollowMode(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:write'])) {
            return $this->forbidden('Scope requerido: corechat:write');
        }
        $topicId = max(0, (int) ($payload['topic_id'] ?? $payload['id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->setTopicFollowMode($topicId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('set_corechat_topic_follow_mode', 'corechat_topic', $topicId, $result['data'] ?? [], 200);
    }

    private function createCoreChatTask(array $payload): array
    {
        if (!$this->hasAllScopes(['tasks:write'])) {
            return $this->forbidden('Scope requerido: tasks:write');
        }
        if (!$this->hasAllScopes(['corechat:write'])) {
            return $this->forbidden('Scope requerido: corechat:write');
        }

        $topicId = max(0, (int) ($payload['topic_id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }

        $taskResult = $this->createTask($payload);
        if (!($taskResult['ok'] ?? false)) {
            return $taskResult;
        }

        $taskData = is_array($taskResult['data']['payload'] ?? null) ? $taskResult['data']['payload'] : [];
        $taskId = max(0, (int) ($taskResult['data']['entity_id'] ?? 0));
        if ($taskId <= 0) {
            return $this->error('No se pudo resolver el task_id creado.', 500);
        }

        $title = trim((string) ($payload['title'] ?? ''));
        $assigneeIds = tareas_parse_int_list($payload['assignee_ids'] ?? []);
        $messageText = trim((string) ($payload['chat_message'] ?? ''));
        if ($messageText === '') {
            $messageText = 'Tarea creada desde CoreChat.';
            if ($title !== '') {
                $messageText .= ' ' . $title;
            }
        }

        $mentions = [[
            'entity_type' => 'task',
            'entity_id' => $taskId,
        ]];
        foreach ($assigneeIds as $userId) {
            $mentions[] = [
                'kind' => 'user',
                'user_id' => $userId,
            ];
        }

        $chatPayload = [
            'text' => $messageText,
            'mentions' => $mentions,
            'hashtags' => $payload['hashtags'] ?? [],
            'reply_to_message_id' => isset($payload['reply_to_message_id']) ? (int) $payload['reply_to_message_id'] : null,
        ];
        $chatResult = $this->coreChatService()->postMessage($topicId, $chatPayload);

        $warnings = [];
        $chatMessage = [];
        if ($chatResult['ok'] ?? false) {
            $chatMessage = is_array($chatResult['data']['message'] ?? null) ? $chatResult['data']['message'] : [];
        } else {
            $warnings[] = (string) ($chatResult['error'] ?? 'La tarea se creó pero no se pudo publicar el mensaje en CoreChat.');
        }

        return $this->success('create_corechat_task', 'task', $taskId, [
            'task' => array_merge(['id' => $taskId], $taskData),
            'topic_id' => $topicId,
            'chat_message' => $chatMessage,
            'chat_posted' => ($chatResult['ok'] ?? false) === true,
            '_canonical_url' => '/api/v1/tasks/' . $taskId,
            '_preview_url' => '/admin.php?view=corechat',
            '_ui_visible_in' => ['corechat', 'tareas', 'calendario'],
        ], 201, $warnings);
    }

    private function editCoreChatMessage(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:write'])) {
            return $this->forbidden('Scope requerido: corechat:write');
        }
        $messageId = max(0, (int) ($payload['message_id'] ?? $payload['id'] ?? 0));
        if ($messageId <= 0) {
            return $this->error('message_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->updateMessage($messageId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $message = is_array(($result['data']['message'] ?? null)) ? $result['data']['message'] : [];
        return $this->success('edit_corechat_message', 'corechat_message', (int) ($message['id'] ?? $messageId), $result['data'] ?? [], 200);
    }

    private function deleteCoreChatMessage(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:write'])) {
            return $this->forbidden('Scope requerido: corechat:write');
        }
        $messageId = max(0, (int) ($payload['message_id'] ?? $payload['id'] ?? 0));
        if ($messageId <= 0) {
            return $this->error('message_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->deleteMessage($messageId);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        return $this->success('delete_corechat_message', 'corechat_message', $messageId, $result['data'] ?? [], 200);
    }

    private function supportCoreChatMessage(array $payload): array
    {
        if (!$this->hasAllScopes(['corechat:write'])) {
            return $this->forbidden('Scope requerido: corechat:write');
        }
        $messageId = max(0, (int) ($payload['message_id'] ?? $payload['id'] ?? 0));
        if ($messageId <= 0) {
            return $this->error('message_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->setMessageSupport($messageId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $message = is_array(($result['data']['message'] ?? null)) ? $result['data']['message'] : [];
        return $this->success('support_corechat_message', 'corechat_message', (int) ($message['id'] ?? $messageId), $result['data'] ?? [], 200);
    }

    private function favoriteCoreChatMessage(array $payload): array
    {
        if (!$this->hasAllScopes(['agent:memory:write'])) {
            return $this->forbidden('Scope requerido: agent:memory:write');
        }
        $messageId = max(0, (int) ($payload['message_id'] ?? $payload['id'] ?? 0));
        if ($messageId <= 0) {
            return $this->error('message_id es obligatorio.', 422);
        }
        $result = $this->coreChatService()->setMessageFavorite($messageId, $payload);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $message = is_array(($result['data']['message'] ?? null)) ? $result['data']['message'] : [];
        return $this->success('favorite_corechat_message', 'corechat_message', (int) ($message['id'] ?? $messageId), $result['data'] ?? [], 200);
    }

    private function runCoreChatCommand(array $payload): array
    {
        if (!$this->hasAllScopes(['agent:memory:write'])) {
            return $this->forbidden('Scope requerido: agent:memory:write');
        }

        $topicId = max(0, (int) ($payload['topic_id'] ?? 0));
        if ($topicId <= 0) {
            return $this->error('topic_id es obligatorio.', 422);
        }

        $command = strtolower(trim((string) ($payload['command'] ?? '')));
        if ($command === '') {
            return $this->error('command es obligatorio.', 422);
        }

        return match ($command) {
            'resolve_topic' => $this->setCoreChatTopicStatus([
                'topic_id' => $topicId,
                'status' => 'resolved',
            ]),
            'archive_topic' => $this->archiveCoreChatTopic([
                'topic_id' => $topicId,
            ]),
            'watch_topic' => $this->setCoreChatTopicFollowMode([
                'topic_id' => $topicId,
                'follow_mode' => 'watching',
            ]),
            'mute_topic' => $this->setCoreChatTopicFollowMode([
                'topic_id' => $topicId,
                'follow_mode' => 'muted',
            ]),
            'post_summary' => $this->postCoreChatTopicSummary(array_merge($payload, [
                'topic_id' => $topicId,
            ])),
            'create_task' => $this->createCoreChatTask(array_merge($payload, [
                'topic_id' => $topicId,
            ])),
            default => $this->error('Comando CoreChat no soportado.', 404),
        };
    }

    private function sendFollowupEmailAndLogInteraction(array $payload): array
    {
        if (!$this->hasAllScopes(['emails:send'])) {
            return $this->forbidden('Scope requerido: emails:send');
        }

        $entityType = '';
        $entityId = 0;
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        if ($clientId > 0) {
            if (!$this->hasAllScopes(['clients:write'])) {
                return $this->forbidden('Scope requerido: clients:write');
            }
            $entityType = 'client';
            $entityId = $clientId;
        } elseif ($prospectId > 0) {
            if (!$this->hasAllScopes(['prospects:write'])) {
                return $this->forbidden('Scope requerido: prospects:write');
            }
            $entityType = 'prospect';
            $entityId = $prospectId;
        } else {
            return $this->error('Debes indicar client_id o prospect_id para registrar la interacción.', 422);
        }

        $emailPayload = $payload;
        $emailPayload['log_as_interaction'] = false;
        $emailResult = $this->sendEmail($emailPayload);
        if (!($emailResult['ok'] ?? false)) {
            return $emailResult;
        }

        $interactionPayload = [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'interaction_type' => (string) ($payload['interaction_type'] ?? 'email'),
            'outcome' => (string) ($payload['interaction_outcome'] ?? 'sent'),
            'summary' => trim((string) ($payload['interaction_summary'] ?? $payload['summary'] ?? ('Email enviado: ' . (string) ($payload['subject'] ?? 'sin asunto')))),
            'next_step' => (string) ($payload['next_step'] ?? ''),
            'next_step_at' => (string) ($payload['next_step_at'] ?? ''),
            'source' => (string) ($payload['source'] ?? 'agent_followup'),
        ];
        $interactionResult = $this->logInteraction($interactionPayload);
        if (!($interactionResult['ok'] ?? false)) {
            return $interactionResult;
        }

        return $this->success('send_followup_email_and_log_interaction', 'interaction', (int) ($interactionResult['data']['entity_id'] ?? 0), [
            'email' => $emailResult['data']['payload'] ?? [],
            'interaction' => $interactionResult['data']['payload'] ?? [],
            'context_entity_type' => $entityType,
            'context_entity_id' => $entityId,
            '_canonical_url' => (string) ($interactionResult['data']['canonical_url'] ?? '/api/v1/capabilities'),
            '_preview_url' => $entityType === 'client'
                ? '/router.php?view=clientes&modo=detalle&id=' . $entityId
                : '/router.php?view=calendario&action=preview_prospect&id=' . $entityId,
            '_ui_visible_in' => [$entityType === 'client' ? 'clientes' : 'prospectos'],
        ], 201);
    }

    private function createAndSendCommercialDocument(string $documentType, string $actionId, array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }
        if (!$this->hasAllScopes(['emails:send'])) {
            return $this->forbidden('Scope requerido: emails:send');
        }

        $createResult = $this->commercialDocumentService()->create($documentType, $payload, (int) ($this->apiKey['user_id'] ?? 0));
        if (!($createResult['ok'] ?? false)) {
            return $createResult;
        }

        $documentData = is_array($createResult['data'] ?? null) ? $createResult['data'] : [];
        $documentId = (int) ($documentData['id'] ?? 0);
        if ($documentId <= 0) {
            return $this->error('No se pudo obtener el ID del documento creado.', 500);
        }

        $sendPayload = $payload;
        $sendPayload['document_type'] = $documentType;
        $sendPayload['document_id'] = $documentId;

        $sendResult = $this->commercialDocumentService()->sendByEmail($documentType, $documentId, $sendPayload, (int) ($this->apiKey['user_id'] ?? 0), $this->commercialGroupId());
        if (!($sendResult['ok'] ?? false)) {
            return $sendResult;
        }

        $sendData = is_array($sendResult['data'] ?? null) ? $sendResult['data'] : [];

        return $this->success($actionId, $documentType, $documentId, [
            'document' => $documentData,
            'delivery' => $sendData,
            'document_type' => $documentType,
            '_canonical_url' => '/api/v1/commercial-documents/' . $documentType . '/' . $documentId,
            '_preview_url' => '/router.php?view=propuestas_presupuestos',
            '_ui_visible_in' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
        ], 201);
    }

    private function convertProposalToBudgetAndSend(array $payload): array
    {
        if (!$this->hasAllScopes(['commercial_documents:write'])) {
            return $this->forbidden('Scope requerido: commercial_documents:write');
        }
        if (!$this->hasAllScopes(['emails:send'])) {
            return $this->forbidden('Scope requerido: emails:send');
        }

        $convertResult = $this->convertProposalToBudget($payload);
        if (!($convertResult['ok'] ?? false)) {
            return $convertResult;
        }

        $budgetId = (int) ($convertResult['data']['entity_id'] ?? 0);
        if ($budgetId <= 0) {
            return $this->error('No se pudo resolver el budget_id tras la conversión.', 500);
        }

        $sendPayload = $payload;
        $sendPayload['document_type'] = 'budget';
        $sendPayload['document_id'] = $budgetId;
        $sendResult = $this->sendCommercialDocument($sendPayload);
        if (!($sendResult['ok'] ?? false)) {
            return $sendResult;
        }

        return $this->success('convert_proposal_to_budget_and_send', 'budget', $budgetId, [
            'budget' => $convertResult['data']['payload'] ?? [],
            'delivery' => $sendResult['data']['payload'] ?? [],
            '_canonical_url' => '/api/v1/commercial-documents/budget/' . $budgetId,
            '_preview_url' => '/router.php?view=propuestas_presupuestos',
            '_ui_visible_in' => ['propuestas_presupuestos', 'clientes', 'prospectos'],
        ], 201);
    }

    private function fetchCampaignRow(int $campaignId): ?array
    {
        if ($campaignId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                c.*,
                COALESCE(d.total_deliveries, 0) AS total_deliveries,
                COALESCE(d.sent_deliveries, 0) AS sent_deliveries,
                COALESCE(d.failed_deliveries, 0) AS failed_deliveries,
                COALESCE(d.pending_deliveries, 0) AS pending_deliveries
            FROM email_campaigns c
            LEFT JOIN (
                SELECT
                    campaign_id,
                    COUNT(*) AS total_deliveries,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_deliveries,
                    SUM(CASE WHEN status IN ('failed', 'cancelled') THEN 1 ELSE 0 END) AS failed_deliveries,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_deliveries
                FROM email_campaign_deliveries
                GROUP BY campaign_id
            ) d ON d.campaign_id = c.id
            WHERE c.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $campaignId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $row['filters_decoded'] = mensajes_parse_campaign_filters((string) ($row['filters'] ?? ''));
        return $row;
    }

    private function fetchCampaignDeliveriesData(int $campaignId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                id, campaign_id, recipient_name, recipient_email, status, attempts, last_error,
                provider_key, provider_message_id, provider_trace_summary, provider_response_json,
                sent_at, created_at, updated_at
            FROM email_campaign_deliveries
            WHERE campaign_id = :campaign_id
            ORDER BY id DESC
            LIMIT 250
        ");
        $stmt->execute([':campaign_id' => $campaignId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchCampaignEventsData(int $campaignId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                id, delivery_id, campaign_id, recipient_email, provider_key, provider_message_id,
                event_key, event_fingerprint, event_at, payload_json, summary, created_at
            FROM email_campaign_delivery_events
            WHERE campaign_id = :campaign_id
            ORDER BY COALESCE(event_at, created_at) DESC, id DESC
            LIMIT 250
        ");
        $stmt->execute([':campaign_id' => $campaignId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function decorateCampaignRow(array $row): array
    {
        $filters = mensajes_parse_campaign_filters((string) ($row['filters'] ?? ''));
        $attachments = json_decode((string) ($row['attachments'] ?? '[]'), true);
        if (!is_array($attachments)) {
            $attachments = [];
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'subject' => (string) ($row['subject'] ?? ''),
            'content' => (string) ($row['content'] ?? ''),
            'status' => strtolower(trim((string) ($row['status'] ?? 'draft'))),
            'drip_rate' => (int) ($row['drip_rate'] ?? 0),
            'scheduled_at' => $row['scheduled_at'] ?? null,
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
            'delivery_provider' => strtolower(trim((string) ($row['delivery_provider'] ?? ($filters['delivery_provider'] ?? 'default')))),
            'template_id' => isset($row['template_id']) ? ((int) $row['template_id'] ?: null) : null,
            'template_snapshot_subject' => $row['template_snapshot_subject'] ?? null,
            'template_snapshot_content' => $row['template_snapshot_content'] ?? null,
            'filters' => $filters,
            'attachments' => $attachments,
            'audience_estimate' => count(mensajes_build_recipients($this->pdo, $filters)),
            'delivery_totals' => [
                'total' => (int) ($row['total_deliveries'] ?? 0),
                'sent' => (int) ($row['sent_deliveries'] ?? 0),
                'failed' => (int) ($row['failed_deliveries'] ?? 0),
                'pending' => (int) ($row['pending_deliveries'] ?? 0),
            ],
            '_canonical_url' => '/api/v1/campaigns/' . (int) ($row['id'] ?? 0),
            '_preview_url' => '/router.php?view=mensajes',
            '_ui_visible_in' => ['mensajes', 'clientes', 'prospectos'],
        ];
    }

    private function buildCampaignFilters(array $payload, array $base = []): array
    {
        $filters = is_array($payload['filters'] ?? null) ? $payload['filters'] : $base;

        if (array_key_exists('filter_province', $payload) || array_key_exists('province', $payload)) {
            $filters['province'] = trim((string) ($payload['filter_province'] ?? $payload['province'] ?? ''));
        }
        if (array_key_exists('filter_city', $payload) || array_key_exists('city', $payload)) {
            $filters['city'] = trim((string) ($payload['filter_city'] ?? $payload['city'] ?? ''));
        }
        if (array_key_exists('template_key', $payload)) {
            $template = strtolower(trim((string) ($payload['template_key'] ?? 'standard')));
            $filters['template'] = in_array($template, ['standard', 'offer', 'newsletter'], true) ? $template : 'standard';
        } elseif (!isset($filters['template'])) {
            $filters['template'] = 'standard';
        }

        if (array_key_exists('delivery_provider', $payload)) {
            $filters['delivery_provider'] = $this->normalizeCampaignProvider((string) ($payload['delivery_provider'] ?? 'default'));
        } elseif (!isset($filters['delivery_provider'])) {
            $filters['delivery_provider'] = 'default';
        }

        $tags = $payload['tags'] ?? ($filters['tags'] ?? []);
        $normalizedTags = [];
        if (is_array($tags)) {
            foreach ($tags as $tag) {
                $value = strtolower(trim((string) $tag));
                if ($value !== '') {
                    $normalizedTags[$value] = $value;
                }
            }
        }
        $filters['tags'] = array_values($normalizedTags);

        return $filters;
    }

    private function normalizeCampaignProvider(string $value): string
    {
        $value = strtolower(trim($value));
        return in_array($value, ['default', 'brevo'], true) ? $value : 'default';
    }

    private function success(string $action, string $entityType, ?int $entityId, array $data, int $status = 200, array $warnings = []): array
    {
        $canonicalUrl = is_string($data['_canonical_url'] ?? null) && trim((string) $data['_canonical_url']) !== ''
            ? trim((string) $data['_canonical_url'])
            : $this->canonicalUrl($entityType, $entityId);
        $previewUrl = array_key_exists('_preview_url', $data)
            ? (is_string($data['_preview_url']) && trim((string) $data['_preview_url']) !== '' ? trim((string) $data['_preview_url']) : null)
            : $this->previewUrl($entityType, $entityId);
        $uiVisibleIn = is_array($data['_ui_visible_in'] ?? null)
            ? array_values(array_map('strval', (array) $data['_ui_visible_in']))
            : $this->uiVisibleIn($entityType);
        unset($data['_canonical_url'], $data['_preview_url'], $data['_ui_visible_in']);

        return [
            'ok' => true,
            'status' => $status,
            'action' => $action,
            'message' => (string) ($data['message'] ?? 'OK'),
            'data' => [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'canonical_url' => $canonicalUrl,
                'preview_url' => $previewUrl,
                'ui_visible_in' => $uiVisibleIn,
                'warnings' => $warnings,
                'payload' => $data,
            ],
        ];
    }

    private function error(string $message, int $status, ?string $errorCode = null): array
    {
        $result = ['ok' => false, 'status' => $status, 'error' => $message];
        if ($errorCode !== null && trim($errorCode) !== '') {
            $result['error_code'] = trim($errorCode);
        }
        return $result;
    }

    private function forbidden(string $message): array
    {
        return $this->error($message, 403, 'agent_action_forbidden');
    }

    private function logActionException(string $action, Throwable $exception): void
    {
        $message = trim((string) preg_replace('/\s+/', ' ', $exception->getMessage()));
        if ($message !== '') {
            $message = function_exists('mb_substr') ? mb_substr($message, 0, 240) : substr($message, 0, 240);
        }
        error_log('agent_action_exception action=' . $action
            . ' exception=' . get_class($exception)
            . ($message !== '' ? ' message=' . $message : ''));
    }

    private function extractionsReadEnabled(): bool
    {
        $settings = Settings::loadExtractionIntegration($this->pdo);
        return !empty($settings['is_enabled']) && !empty($settings['can_read_records']);
    }

    private function applyOperationProtocol(string $actionId, array $payload, array $result): array
    {
        $protocol = AgentOperationProtocolRegistry::forAction($actionId);
        if ($protocol === null) {
            return $result;
        }

        $context = $this->resolveProtocolContext($payload, $result);
        $trace = [
            'protocol_id' => (string) ($protocol['id'] ?? ''),
            'title' => (string) ($protocol['title'] ?? ''),
            'domains' => array_values(array_map('strval', (array) ($protocol['domains'] ?? []))),
            'preflight_reads' => array_values(array_map('strval', (array) ($protocol['preflight_reads'] ?? []))),
            'coherence_rules' => array_values(array_map('strval', (array) ($protocol['coherence_rules'] ?? []))),
            'steps' => [],
        ];

        $warnings = is_array($result['data']['warnings'] ?? null) ? array_values($result['data']['warnings']) : [];
        foreach ((array) ($protocol['post_actions'] ?? []) as $step) {
            if (!is_array($step)) {
                continue;
            }
            $stepId = strtolower(trim((string) ($step['id'] ?? '')));
            if ($stepId === '') {
                continue;
            }

            $stepTrace = match ($stepId) {
                'write_note' => $this->applyProtocolNote($actionId, $payload, $result, $context, $step),
                'log_interaction' => $this->applyProtocolInteraction($actionId, $payload, $result, $context, $step),
                'create_followup_task' => $this->applyProtocolFollowupTask($actionId, $payload, $result, $context, $step),
                'write_agent_memory_outcome' => [
                    'id' => 'write_agent_memory_outcome',
                    'mode' => (string) ($step['mode'] ?? 'native'),
                    'status' => 'native',
                    'message' => 'El outcome de la acción se persiste vía Agent API en memoria remota al finalizar la ejecución.',
                ],
                default => [
                    'id' => $stepId,
                    'mode' => (string) ($step['mode'] ?? 'best_effort'),
                    'status' => 'skipped',
                    'reason' => 'Paso de protocolo no implementado.',
                ],
            };

            if (($stepTrace['status'] ?? '') === 'warning' && trim((string) ($stepTrace['reason'] ?? '')) !== '') {
                $warnings[] = (string) $stepTrace['reason'];
            }
            if (($stepTrace['task_id'] ?? 0) > 0) {
                $context['task_id'] = max((int) ($context['task_id'] ?? 0), (int) $stepTrace['task_id']);
            }
            $trace['steps'][] = $stepTrace;
        }

        $result['data']['warnings'] = array_values(array_unique(array_map('strval', $warnings)));
        $payloadData = is_array($result['data']['payload'] ?? null) ? $result['data']['payload'] : [];
        $payloadData['protocol_trace'] = $trace;
        $result['data']['payload'] = $payloadData;

        return $result;
    }

    private function applyProtocolNote(string $actionId, array $payload, array $result, array $context, array $step): array
    {
        if (!$this->protocolFlagEnabled($payload, 'protocol_write_note', true)) {
            return [
                'id' => 'write_note',
                'mode' => (string) ($step['mode'] ?? 'best_effort'),
                'status' => 'skipped',
                'reason' => 'Desactivado explícitamente por payload.',
            ];
        }
        if (!$this->hasAllScopes(['notes:write'])) {
            return [
                'id' => 'write_note',
                'mode' => (string) ($step['mode'] ?? 'best_effort'),
                'status' => 'warning',
                'reason' => 'Scope notes:write no disponible.',
            ];
        }
        $requiresProfileEntity = (bool) ($step['requires_profile_entity'] ?? false);
        if (($context['client_id'] ?? 0) <= 0 && ($context['prospect_id'] ?? 0) <= 0 && ($requiresProfileEntity || ($context['task_id'] ?? 0) <= 0)) {
            return [
                'id' => 'write_note',
                'mode' => (string) ($step['mode'] ?? 'best_effort'),
                'status' => 'warning',
                'reason' => $requiresProfileEntity
                    ? 'No se pudo resolver un cliente o prospecto para dejar la actividad en su perfil.'
                    : 'No hay entidad enlazable para dejar nota operativa.',
            ];
        }

        $notePayload = [
            'title' => trim((string) ($payload['protocol_note_title'] ?? $this->protocolNoteTitle($actionId, $context))),
            'content' => trim((string) ($payload['protocol_note_content'] ?? $this->protocolNoteContent($actionId, $result, $context))),
            'category' => trim((string) ($payload['protocol_note_category'] ?? 'Agente IA')),
            'client_id' => (int) ($context['client_id'] ?? 0),
            'prospect_id' => (int) ($context['prospect_id'] ?? 0),
            'task_id' => (int) ($context['task_id'] ?? 0),
            'tags' => $this->protocolTags($actionId, $payload),
            'source_ref' => $this->protocolSourceRef($actionId, $context),
        ];
        $noteResult = $this->createNote($notePayload);
        if (!($noteResult['ok'] ?? false)) {
            return [
                'id' => 'write_note',
                'mode' => (string) ($step['mode'] ?? 'best_effort'),
                'status' => 'warning',
                'reason' => 'No se pudo registrar nota operativa: ' . (string) ($noteResult['error'] ?? 'error desconocido'),
            ];
        }

        return [
            'id' => 'write_note',
            'mode' => (string) ($step['mode'] ?? 'best_effort'),
            'status' => 'performed',
            'note_id' => (int) ($noteResult['data']['entity_id'] ?? 0),
        ];
    }

    private function applyProtocolInteraction(string $actionId, array $payload, array $result, array $context, array $step): array
    {
        $mode = (string) ($step['mode'] ?? 'best_effort');
        if ($mode === 'native_or_explicit') {
            return [
                'id' => 'log_interaction',
                'mode' => $mode,
                'status' => 'native',
                'message' => 'La interacción se resuelve por el servicio nativo de envío o por la propia acción compuesta.',
            ];
        }
        if (!$this->protocolFlagEnabled($payload, 'protocol_log_interaction', true)) {
            return [
                'id' => 'log_interaction',
                'mode' => $mode,
                'status' => 'skipped',
                'reason' => 'Desactivado explícitamente por payload.',
            ];
        }

        $entityType = '';
        $entityId = 0;
        if (($context['client_id'] ?? 0) > 0) {
            $entityType = 'client';
            $entityId = (int) $context['client_id'];
        } elseif (($context['prospect_id'] ?? 0) > 0) {
            $entityType = 'prospect';
            $entityId = (int) $context['prospect_id'];
        }

        if ($entityType === '' || $entityId <= 0) {
            return [
                'id' => 'log_interaction',
                'mode' => $mode,
                'status' => 'skipped',
                'reason' => 'No hay cliente o prospecto vinculado para registrar interacción.',
            ];
        }

        $interactionPayload = [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'interaction_type' => (string) ($payload['protocol_interaction_type'] ?? 'general'),
            'outcome' => (string) ($payload['protocol_interaction_outcome'] ?? 'completed'),
            'summary' => trim((string) ($payload['protocol_interaction_summary'] ?? $this->protocolInteractionSummary($actionId, $result))),
            'source' => 'agent_protocol:' . $actionId,
        ];
        $interactionResult = $this->logInteraction($interactionPayload);
        if (!($interactionResult['ok'] ?? false)) {
            return [
                'id' => 'log_interaction',
                'mode' => $mode,
                'status' => 'warning',
                'reason' => 'No se pudo registrar interacción operativa: ' . (string) ($interactionResult['error'] ?? 'error desconocido'),
            ];
        }

        $interactionId = (int) ($interactionResult['data']['entity_id'] ?? 0);
        $taskId = 0;
        if ($interactionId > 0 && $this->protocolShouldCreateTaskFromInteraction($payload)) {
            $taskId = $this->protocolInteractionToTask($entityType, $entityId, $interactionId);
        }

        return [
            'id' => 'log_interaction',
            'mode' => $mode,
            'status' => 'performed',
            'interaction_id' => $interactionId,
            'task_id' => $taskId > 0 ? $taskId : null,
            'task_origin' => $taskId > 0 ? 'interaction_to_task' : null,
        ];
    }

    private function applyProtocolFollowupTask(string $actionId, array $payload, array $result, array $context, array $step): array
    {
        $mode = (string) ($step['mode'] ?? 'conditional');
        $requested = $this->protocolFlagEnabled($payload, 'protocol_create_followup_task', false);
        $nextStep = trim((string) ($payload['next_step'] ?? ''));
        if (!$requested && $nextStep === '') {
            return [
                'id' => 'create_followup_task',
                'mode' => $mode,
                'status' => 'skipped',
                'reason' => 'No hay next_step ni solicitud explícita de tarea de seguimiento.',
            ];
        }
        if (!$this->hasAllScopes(['tasks:write'])) {
            return [
                'id' => 'create_followup_task',
                'mode' => $mode,
                'status' => 'skipped',
                'reason' => 'Scope tasks:write no disponible.',
            ];
        }
        if (($context['client_id'] ?? 0) <= 0 && ($context['prospect_id'] ?? 0) <= 0) {
            return [
                'id' => 'create_followup_task',
                'mode' => $mode,
                'status' => 'skipped',
                'reason' => 'No hay cliente o prospecto vinculado para crear seguimiento.',
            ];
        }
        if (($context['task_id'] ?? 0) > 0) {
            return [
                'id' => 'create_followup_task',
                'mode' => $mode,
                'status' => 'skipped',
                'reason' => 'Ya existe una tarea de seguimiento generada en un paso previo del protocolo.',
                'task_id' => (int) $context['task_id'],
            ];
        }

        $taskPayload = [
            'title' => trim((string) ($payload['protocol_task_title'] ?? $this->protocolTaskTitle($actionId, $payload, $context))),
            'description' => trim((string) ($payload['protocol_task_description'] ?? $this->protocolTaskDescription($actionId, $payload, $result, $context))),
            'status' => 'por_hacer',
            'priority' => trim((string) ($payload['protocol_task_priority'] ?? 'media')),
            'start_at' => '',
            'due_at' => trim((string) ($payload['protocol_task_due_at'] ?? $payload['next_step_at'] ?? '')),
            'client_id' => (int) ($context['client_id'] ?? 0),
            'prospect_id' => (int) ($context['prospect_id'] ?? 0),
            'assignee_ids' => $payload['protocol_task_assignee_ids'] ?? ($payload['task_assignee_ids'] ?? ($payload['assignee_ids'] ?? [])),
        ];

        $taskResult = $this->createTask($taskPayload);
        if (!($taskResult['ok'] ?? false)) {
            return [
                'id' => 'create_followup_task',
                'mode' => $mode,
                'status' => 'warning',
                'reason' => 'No se pudo crear tarea de seguimiento: ' . (string) ($taskResult['error'] ?? 'error desconocido'),
            ];
        }

        return [
            'id' => 'create_followup_task',
            'mode' => $mode,
            'status' => 'performed',
            'task_id' => (int) ($taskResult['data']['entity_id'] ?? 0),
        ];
    }

    private function protocolShouldCreateTaskFromInteraction(array $payload): bool
    {
        if (!$this->hasAllScopes(['tasks:write'])) {
            return false;
        }

        $requested = $this->protocolFlagEnabled($payload, 'protocol_create_followup_task', false);
        $nextStep = trim((string) ($payload['next_step'] ?? ''));
        return $requested || $nextStep !== '';
    }

    private function protocolInteractionToTask(string $entityType, int $entityId, int $interactionId): int
    {
        if ($interactionId <= 0 || $entityId <= 0) {
            return 0;
        }

        $result = $entityType === 'client'
            ? $this->clientService()->interactionToTask($entityId, $interactionId, (int) ($this->apiKey['user_id'] ?? 0))
            : $this->prospectService()->interactionToTask($entityId, $interactionId, (int) ($this->apiKey['user_id'] ?? 0));

        if (!($result['ok'] ?? false)) {
            return 0;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        return max(0, (int) ($data['task_id'] ?? 0));
    }

    private function resolveProtocolContext(array $payload, array $result): array
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $resultPayload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
        $entityType = strtolower(trim((string) ($data['entity_type'] ?? '')));
        $entityId = max(0, (int) ($data['entity_id'] ?? 0));
        $context = [
            'result_entity_type' => $entityType,
            'result_entity_id' => $entityId,
            'topic_id' => max(0, (int) ($payload['topic_id'] ?? 0)),
            'thread_id' => max(0, (int) ($payload['thread_id'] ?? ($resultPayload['thread_id'] ?? 0))),
            'message_id' => max(0, (int) ($payload['message_id'] ?? ($resultPayload['message_id'] ?? 0))),
            'channel_id' => 0,
            'corechat_topic_title' => '',
            'client_id' => 0,
            'prospect_id' => 0,
            'task_id' => 0,
            'ticket_id' => 0,
            'ticket_subject' => '',
            'ticket_status' => '',
            'document_type' => in_array($entityType, ['proposal', 'budget'], true) ? $entityType : strtolower(trim((string) ($payload['document_type'] ?? ''))),
            'document_id' => in_array($entityType, ['proposal', 'budget'], true) ? $entityId : max(0, (int) ($payload['document_id'] ?? 0)),
        ];

        foreach (['client_id', 'prospect_id', 'task_id'] as $field) {
            $context[$field] = max(0, (int) (
                $payload[$field]
                ?? $resultPayload[$field]
                ?? ($resultPayload['document'][$field] ?? 0)
                ?? ($resultPayload['delivery'][$field] ?? 0)
                ?? 0
            ));
        }

        $explicitEntityType = strtolower(trim((string) ($payload['entity_type'] ?? '')));
        $explicitEntityId = max(0, (int) ($payload['entity_id'] ?? 0));
        if ($explicitEntityType === 'client' && $explicitEntityId > 0) {
            $context['client_id'] = max($context['client_id'], $explicitEntityId);
        } elseif ($explicitEntityType === 'prospect' && $explicitEntityId > 0) {
            $context['prospect_id'] = max($context['prospect_id'], $explicitEntityId);
        }

        if ($entityType === 'task' && $entityId > 0) {
            $context['task_id'] = $entityId;
        }
        if ($entityType === 'ticket' && $entityId > 0) {
            $context['ticket_id'] = $entityId;
        }

        if (($resultPayload['task_entity_id'] ?? 0) > 0) {
            $context['task_id'] = max($context['task_id'], (int) $resultPayload['task_entity_id']);
        }
        if (($resultPayload['topic_id'] ?? 0) > 0) {
            $context['topic_id'] = max($context['topic_id'], (int) $resultPayload['topic_id']);
        }
        if (($resultPayload['thread_id'] ?? 0) > 0) {
            $context['thread_id'] = max($context['thread_id'], (int) $resultPayload['thread_id']);
        }
        if (($resultPayload['message_id'] ?? 0) > 0) {
            $context['message_id'] = max($context['message_id'], (int) $resultPayload['message_id']);
        }
        if (($resultPayload['channel_id'] ?? 0) > 0) {
            $context['channel_id'] = max($context['channel_id'], (int) $resultPayload['channel_id']);
        }
        if (($payload['ticket_id'] ?? 0) > 0) {
            $context['ticket_id'] = max($context['ticket_id'], (int) $payload['ticket_id']);
        }

        if (($context['thread_id'] ?? 0) > 0) {
            $thread = (new MailMonitoringService($this->pdo))->getThreadDetail((int) $context['thread_id']);
            if (is_array($thread)) {
                $primaryType = strtolower(trim((string) ($thread['primary_entity_type'] ?? '')));
                $primaryId = max(0, (int) ($thread['primary_entity_id'] ?? 0));
                if ($primaryType === 'client') {
                    $context['client_id'] = max($context['client_id'], $primaryId);
                } elseif ($primaryType === 'prospect') {
                    $context['prospect_id'] = max($context['prospect_id'], $primaryId);
                }
            }
        }

        if (($context['message_id'] ?? 0) > 0) {
            $message = (new MailMonitoringService($this->pdo))->getMessageDetail((int) $context['message_id']);
            if (is_array($message)) {
                $primaryType = strtolower(trim((string) ($message['primary_entity_type'] ?? '')));
                $primaryId = max(0, (int) ($message['primary_entity_id'] ?? 0));
                if ($primaryType === 'client') {
                    $context['client_id'] = max($context['client_id'], $primaryId);
                } elseif ($primaryType === 'prospect') {
                    $context['prospect_id'] = max($context['prospect_id'], $primaryId);
                }
                $context['thread_id'] = max($context['thread_id'], (int) ($message['thread_id'] ?? 0));
            }
        }

        if (($context['client_id'] <= 0 && $context['prospect_id'] <= 0)
            && $context['document_type'] !== ''
            && $context['document_id'] > 0
        ) {
            $documentResult = $this->commercialDocumentService()->show($context['document_type'], $context['document_id'], $this->commercialGroupId());
            if (($documentResult['ok'] ?? false) === true && is_array($documentResult['data'] ?? null)) {
                $documentData = $documentResult['data'];
                $context['client_id'] = max($context['client_id'], (int) ($documentData['client_id'] ?? 0));
                $context['prospect_id'] = max($context['prospect_id'], (int) ($documentData['prospect_id'] ?? 0));
            }
        }

        if ($context['ticket_id'] > 0) {
            $ticketResult = $this->ticketService()->fetchTicketDetail($context['ticket_id']);
            if (($ticketResult['ok'] ?? false) === true && is_array($ticketResult['data'] ?? null)) {
                $ticketData = $ticketResult['data'];
                $context['client_id'] = max($context['client_id'], (int) ($ticketData['client_id'] ?? 0));
                $context['prospect_id'] = max($context['prospect_id'], (int) ($ticketData['prospect_id'] ?? 0));
                $context['ticket_subject'] = trim((string) ($ticketData['subject'] ?? ''));
                $context['ticket_status'] = trim((string) ($ticketData['status'] ?? ''));
            }
        }

        if ($context['topic_id'] > 0) {
            $context = $this->enrichProtocolContextFromCoreChat($context);
        }

        return $context;
    }

    private function enrichProtocolContextFromCoreChat(array $context): array
    {
        $topicId = max(0, (int) ($context['topic_id'] ?? 0));
        if ($topicId <= 0) {
            return $context;
        }

        $topicResult = $this->coreChatService()->topicDetail($topicId);
        if (($topicResult['ok'] ?? false) !== true || !is_array($topicResult['data'] ?? null)) {
            return $context;
        }

        $detail = $topicResult['data'];
        $topic = is_array($detail['topic'] ?? null) ? $detail['topic'] : [];
        $channel = is_array($detail['channel'] ?? null) ? $detail['channel'] : [];

        $context['channel_id'] = max((int) ($context['channel_id'] ?? 0), (int) ($channel['id'] ?? 0));
        $context['corechat_topic_title'] = trim((string) ($topic['title'] ?? ($context['corechat_topic_title'] ?? '')));
        $context['client_id'] = max((int) ($context['client_id'] ?? 0), (int) ($topic['shared_client_id'] ?? 0));

        foreach ((array) ($detail['context_entities'] ?? []) as $entity) {
            if (!is_array($entity)) {
                continue;
            }
            $entityType = strtolower(trim((string) ($entity['entity_type'] ?? '')));
            $entityId = max(0, (int) ($entity['entity_id'] ?? 0));
            if ($entityType === '' || $entityId <= 0) {
                continue;
            }

            if ($entityType === 'client' && ($context['client_id'] ?? 0) <= 0) {
                $context['client_id'] = $entityId;
            } elseif ($entityType === 'prospect' && ($context['prospect_id'] ?? 0) <= 0) {
                $context['prospect_id'] = $entityId;
            } elseif ($entityType === 'task' && ($context['task_id'] ?? 0) <= 0) {
                $context['task_id'] = $entityId;
            } elseif ($entityType === 'ticket' && ($context['ticket_id'] ?? 0) <= 0) {
                $context['ticket_id'] = $entityId;
            } elseif (in_array($entityType, ['proposal', 'budget'], true) && ($context['document_id'] ?? 0) <= 0) {
                $context['document_type'] = $entityType;
                $context['document_id'] = $entityId;
            }
        }

        return $context;
    }

    private function protocolFlagEnabled(array $payload, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $payload)) {
            return $default;
        }

        $value = $payload[$key];
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on', 'si'], true);
    }

    private function protocolNoteTitle(string $actionId, array $context): string
    {
        return match ($actionId) {
            'create_client' => 'Alta de cliente registrada por agente',
            'create_prospect' => 'Alta de prospecto registrada por agente',
            'convert_prospect' => 'Conversión de prospecto registrada por agente',
            'move_prospect_stage' => 'Cambio de etapa registrado por agente',
            'create_task', 'convert_prospect_and_create_task' => 'Seguimiento operativo creado por agente',
            'send_email', 'send_followup_email_and_log_interaction' => 'Correo registrado por agente',
            'create_campaign', 'update_campaign', 'dispatch_campaign', 'pause_campaign', 'resume_campaign', 'cancel_campaign'
                => 'Campaña registrada por agente',
            'reply_mail_thread' => 'Respuesta de correo registrada por agente',
            'assign_mail_thread' => 'Asignación de hilo registrada por agente',
            'link_mail_thread_to_entity' => 'Enlace de hilo registrado por agente',
            'convert_mail_thread_to_ticket' => 'Conversión de hilo a ticket registrada por agente',
            'read_mail_thread' => 'Revisión de hilo de correo registrada por agente',
            'read_mail_message' => 'Lectura de mensaje de correo registrada por agente',
            'read_mail_attachment' => 'Revisión de adjunto de correo registrada por agente',
            'link_mail_message_to_entity' => 'Enlace de mensaje registrado por agente',
            'convert_mail_message_to_ticket' => 'Conversión de mensaje a ticket registrada por agente',
            'read_ticket' => 'Revisión de ticket registrada por agente',
            'close_ticket' => 'Cierre de ticket registrado por agente',
            'reopen_ticket' => 'Reapertura de ticket registrada por agente',
            'update_ticket_meta' => 'Actualización de ticket registrada por agente',
            'assign_ticket_tag' => 'Etiqueta de ticket actualizada por agente',
            'unassign_ticket_tag' => 'Etiqueta de ticket retirada por agente',
            'assign_client_tag', 'unassign_client_tag' => 'Cambio de etiquetas del cliente registrado por agente',
            'assign_client_staff', 'unassign_client_staff' => 'Cambio de responsables del cliente registrado por agente',
            'assign_prospect_label', 'unassign_prospect_label' => 'Cambio de etiquetas del prospecto registrado por agente',
            'update_prospect_followup' => 'Actualización de seguimiento del prospecto registrada por agente',
            'create_and_send_proposal', 'create_and_send_budget', 'convert_proposal_to_budget_and_send', 'send_commercial_document'
                => 'Envío comercial registrado por agente',
            'post_corechat_message', 'post_corechat_topic_summary' => 'Actividad de CoreChat registrada por agente',
            'create_corechat_task' => 'Tarea originada desde CoreChat',
            'run_corechat_command' => 'Comando de CoreChat ejecutado por agente',
            default => 'Actividad operativa registrada por agente',
        };
    }

    private function protocolTaskTitle(string $actionId, array $payload, array $context): string
    {
        $nextStep = trim((string) ($payload['next_step'] ?? ''));
        $ticketSubject = trim((string) ($context['ticket_subject'] ?? ''));
        if ($nextStep !== '') {
            return mb_substr('Seguimiento: ' . $nextStep, 0, 180, 'UTF-8');
        }

        return match ($actionId) {
            'reply_ticket', 'reply_and_close_ticket', 'close_ticket', 'reopen_ticket'
                => 'Seguimiento ticket' . ($ticketSubject !== '' ? ': ' . $ticketSubject : ''),
            'create_and_send_proposal', 'create_and_send_budget', 'convert_proposal_to_budget_and_send', 'send_commercial_document'
                => 'Seguimiento comercial pendiente',
            'create_campaign', 'update_campaign', 'dispatch_campaign', 'pause_campaign', 'resume_campaign', 'cancel_campaign'
                => 'Seguimiento de campaña email',
            'send_email', 'send_followup_email_and_log_interaction'
                => 'Seguimiento de correo enviado',
            'reply_mail_thread'
                => 'Seguimiento de hilo de correo enviado',
            'assign_mail_thread'
                => 'Revisión de asignación de buzón',
            'link_mail_thread_to_entity'
                => 'Revisión de vinculación CRM del hilo',
            'convert_mail_thread_to_ticket'
                => 'Seguimiento de ticket creado desde correo',
            'read_mail_message'
                => 'Seguimiento de lectura puntual de correo',
            'link_mail_message_to_entity'
                => 'Revisión de vinculación CRM del mensaje',
            'convert_mail_message_to_ticket'
                => 'Seguimiento de ticket creado desde mensaje de correo',
            'move_prospect_stage', 'convert_prospect', 'create_prospect', 'create_client'
                => 'Seguimiento CRM pendiente',
            default => 'Seguimiento operativo pendiente',
        };
    }

    private function protocolTaskDescription(string $actionId, array $payload, array $result, array $context): string
    {
        $summary = $this->protocolInteractionSummary($actionId, $result);
        $parts = [$summary];
        $nextStep = trim((string) ($payload['next_step'] ?? ''));
        if ($nextStep !== '') {
            $parts[] = 'Siguiente paso solicitado: ' . $nextStep;
        }
        if (($context['ticket_id'] ?? 0) > 0) {
            $parts[] = 'Ticket origen: #' . (int) $context['ticket_id'];
        }
        if (($context['document_type'] ?? '') !== '' && ($context['document_id'] ?? 0) > 0) {
            $parts[] = 'Documento origen: ' . (string) $context['document_type'] . ' #' . (int) $context['document_id'];
        }
        if (($context['topic_id'] ?? 0) > 0) {
            $parts[] = 'Topic origen: #' . (int) $context['topic_id']
                . (trim((string) ($context['corechat_topic_title'] ?? '')) !== '' ? ' · ' . trim((string) ($context['corechat_topic_title'] ?? '')) : '');
        }

        return implode("\n", $parts);
    }

    private function protocolNoteContent(string $actionId, array $result, array $context): string
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
        $summary = $this->protocolInteractionSummary($actionId, $result);
        $canonicalUrl = trim((string) ($data['canonical_url'] ?? ''));
        $lines = [
            $summary,
            'Acción: ' . $actionId,
        ];
        if (($context['document_type'] ?? '') !== '' && ($context['document_id'] ?? 0) > 0) {
            $lines[] = 'Documento: ' . (string) $context['document_type'] . ' #' . (int) $context['document_id'];
        }
        if (($context['topic_id'] ?? 0) > 0) {
            $lines[] = 'CoreChat topic: #' . (int) $context['topic_id']
                . (trim((string) ($context['corechat_topic_title'] ?? '')) !== '' ? ' · ' . trim((string) ($context['corechat_topic_title'] ?? '')) : '');
        }
        if (($payload['status'] ?? '') !== '') {
            $lines[] = 'Estado: ' . (string) $payload['status'];
        }
        if ($canonicalUrl !== '') {
            $lines[] = 'Referencia API: ' . $canonicalUrl;
        }

        return implode("\n", $lines);
    }

    private function protocolInteractionSummary(string $actionId, array $result): string
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];

        return match ($actionId) {
            'move_prospect_stage' => 'Se actualizó la etapa de seguimiento del prospecto a ' . (string) ($payload['status'] ?? 'estado operativo actualizado') . '.',
            'send_email', 'send_followup_email_and_log_interaction' => 'Se registró un correo saliente gestionado por el agente.',
            'reply_mail_thread' => 'Se respondió un hilo de correo usando el runtime SMTP del CRM.',
            'read_mail_thread' => 'Se revisó un hilo de correo vinculado al perfil.',
            'read_mail_message' => 'Se revisó un mensaje de correo vinculado al perfil.',
            'read_mail_attachment' => 'Se revisó un adjunto de correo vinculado al perfil.',
            'assign_mail_thread' => 'Se actualizó la asignación operativa del hilo de correo.',
            'link_mail_thread_to_entity' => 'Se vinculó el hilo de correo con una entidad principal del CRM.',
            'convert_mail_thread_to_ticket' => 'Se creó un ticket de soporte a partir del hilo de correo.',
            'link_mail_message_to_entity' => 'Se vinculó un mensaje concreto de correo con una entidad del CRM.',
            'convert_mail_message_to_ticket' => 'Se creó un ticket a partir del mensaje y su hilo asociado.',
            'read_ticket' => 'Se revisó un ticket vinculado al perfil.',
            'close_ticket' => 'Se cerró un ticket vinculado al perfil.',
            'reopen_ticket' => 'Se reabrió un ticket vinculado al perfil.',
            'update_ticket_meta' => 'Se actualizaron los datos operativos de un ticket vinculado al perfil.',
            'assign_ticket_tag' => 'Se asignó una etiqueta a un ticket vinculado al perfil.',
            'unassign_ticket_tag' => 'Se retiró una etiqueta de un ticket vinculado al perfil.',
            'assign_client_tag', 'unassign_client_tag', 'assign_client_staff', 'unassign_client_staff',
            'assign_prospect_label', 'unassign_prospect_label', 'update_prospect_followup'
                => 'Se actualizó el contexto operativo del perfil.',
            'create_and_send_proposal' => 'Se creó y envió una propuesta comercial desde el CRM.',
            'create_and_send_budget' => 'Se creó y envió un presupuesto comercial desde el CRM.',
            'convert_proposal_to_budget_and_send' => 'Se convirtió una propuesta en presupuesto y se envió al destinatario previsto.',
            'send_commercial_document' => 'Se envió un documento comercial existente desde el CRM.',
            'create_campaign' => 'Se creó una campaña de comunicaciones lista para segmentación y envío.',
            'update_campaign' => 'Se actualizó la configuración operativa de una campaña existente.',
            'dispatch_campaign' => 'Se despachó una campaña respetando filtros, consentimiento y supresiones.',
            'pause_campaign' => 'Se pausó una campaña activa o programada.',
            'resume_campaign' => 'Se reanudó una campaña pausada.',
            'cancel_campaign' => 'Se canceló una campaña y se detuvieron entregas pendientes cuando aplicaba.',
            'create_task' => 'Se creó una tarea operativa de seguimiento.',
            'convert_prospect_and_create_task' => 'Se convirtió el prospecto y se dejó creada una tarea de seguimiento.',
            'create_client' => 'Se dio de alta un nuevo cliente en el CRM.',
            'create_prospect' => 'Se dio de alta un nuevo prospecto en el CRM.',
            'convert_prospect' => 'Se convirtió un prospecto a cliente en el CRM.',
            'post_corechat_message' => 'Se publicó una respuesta operativa del agente en CoreChat.',
            'post_corechat_topic_summary' => 'Se publicó un resumen operativo del topic en CoreChat.',
            'create_corechat_task' => 'Se creó una tarea desde CoreChat manteniendo continuidad conversacional.',
            'run_corechat_command' => 'Se ejecutó un comando operativo de CoreChat desde el agente.',
            default => 'Se ejecutó la acción ' . $actionId . ' con trazabilidad protocolizada.',
        };
    }

    private function protocolTags(string $actionId, array $payload): array
    {
        $tags = ['agent', 'protocol', str_replace('_', '-', strtolower(trim($actionId)))];
        foreach ((array) ($payload['protocol_note_tags'] ?? []) as $tag) {
            $normalized = strtolower(trim((string) $tag));
            if ($normalized !== '') {
                $tags[] = $normalized;
            }
        }

        return array_values(array_unique($tags));
    }

    private function protocolSourceRef(string $actionId, array $context): string
    {
        $originType = '';
        $originId = 0;
        foreach ([
            'ticket' => 'ticket_id',
            'mail_thread' => 'thread_id',
            'mail_message' => 'message_id',
            'topic' => 'topic_id',
            'document' => 'document_id',
        ] as $candidateType => $candidateField) {
            $candidateId = max(0, (int) ($context[$candidateField] ?? 0));
            if ($candidateId > 0) {
                $originType = $candidateType;
                $originId = $candidateId;
                break;
            }
        }

        if ($originType === '') {
            $originType = ((int) ($context['client_id'] ?? 0)) > 0
                ? 'client'
                : (((int) ($context['prospect_id'] ?? 0)) > 0 ? 'prospect' : 'context');
            $originId = $originType === 'client'
                ? (int) ($context['client_id'] ?? 0)
                : ($originType === 'prospect' ? (int) ($context['prospect_id'] ?? 0) : 0);
        }

        return 'agent:' . strtolower(trim($actionId)) . ':' . $originType . ':' . $originId;
    }

    private function hasAllScopes(array $required): bool
    {
        return AgentScopeResolver::hasAllScopes(
            is_array($this->apiKey['scopes'] ?? null) ? $this->apiKey['scopes'] : [],
            $required
        );
    }

    private function normalizeMailThreadMessagesForAgent(array $messages, bool $includeAttachmentContent, int $attachmentMaxBytes): array
    {
        return array_values(array_map(
            fn(array $message): array => $this->normalizeMailMessageForAgent($message, $includeAttachmentContent, $attachmentMaxBytes),
            array_values(array_filter($messages, static fn($message): bool => is_array($message)))
        ));
    }

    private function normalizeMailMessageForAgent(array $message, bool $includeAttachmentContent, int $attachmentMaxBytes): array
    {
        $attachments = [];
        foreach ((array) ($message['attachments'] ?? []) as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            $attachments[] = $this->normalizeMailAttachmentForAgent($attachment, $includeAttachmentContent, $attachmentMaxBytes);
        }

        $message['attachments'] = $attachments;
        $message['attachment_count'] = count($attachments);
        return $message;
    }

    private function normalizeMailAttachmentForAgent(array $attachment, bool $includeContent, int $maxBytes): array
    {
        $mimeType = strtolower(trim((string) ($attachment['mime_type'] ?? 'application/octet-stream')));
        $sizeBytes = max(0, (int) ($attachment['size_bytes'] ?? 0));
        $canInlineContent = $this->agentCanInlineAttachmentContent($mimeType, $sizeBytes, $maxBytes);

        $normalized = $attachment;
        $normalized['agent_content_policy'] = $canInlineContent
            ? 'inline_on_demand'
            : 'metadata_only';
        $normalized['agent_can_inline_content'] = $canInlineContent;
        $normalized['agent_content_included'] = false;
        $normalized['agent_max_inline_bytes'] = $canInlineContent ? $maxBytes : 0;

        if (!$includeContent || !$canInlineContent) {
            return $normalized;
        }

        $content = $this->emailAttachmentService()->loadContent($attachment, $maxBytes);
        if ($content === null) {
            $normalized['agent_content_policy'] = 'metadata_only';
            $normalized['agent_can_inline_content'] = false;
            return $normalized;
        }

        $normalized['content'] = base64_encode($content);
        $normalized['content_encoding'] = 'base64';
        $normalized['agent_content_included'] = true;
        return $normalized;
    }

    private function agentCanInlineAttachmentContent(string $mimeType, int $sizeBytes, int $maxBytes): bool
    {
        if ($sizeBytes <= 0 || $sizeBytes > $maxBytes) {
            return false;
        }

        if (str_starts_with($mimeType, 'text/')) {
            return true;
        }

        return in_array($mimeType, [
            'application/json',
            'application/xml',
            'text/xml',
            'image/png',
            'image/jpeg',
            'image/webp',
            'image/gif',
        ], true);
    }

    private function normalizeAgentAttachmentMaxBytes(mixed $value): int
    {
        $maxBytes = max(65536, (int) $value);
        return min($maxBytes, 524288);
    }

    private function toBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on', 'si'], true);
    }

    private function resolveForwardAttachmentIds(array $message, array $payload): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($value): int => max(0, (int) $value),
            (array) ($payload['attachment_ids'] ?? [])
        ))));

        if (!$this->toBoolean($payload['include_original_attachments'] ?? true)) {
            return $ids;
        }

        foreach ((array) ($message['attachments'] ?? []) as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            $attachmentId = max(0, (int) ($attachment['id'] ?? 0));
            if ($attachmentId > 0) {
                $ids[] = $attachmentId;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    private function buildForwardTextBody(array $message, array $payload): string
    {
        $intro = trim((string) ($payload['text_body'] ?? $payload['body'] ?? ''));
        $parts = [];
        if ($intro !== '') {
            $parts[] = $intro;
            $parts[] = '';
        }

        $parts[] = '---------- Mensaje reenviado ----------';
        $parts[] = 'De: ' . trim((string) ($message['from_name'] ?? '')) . ($this->forwardHasFromEmail($message) ? ' <' . trim((string) ($message['from_email'] ?? '')) . '>' : '');
        $parts[] = 'Fecha: ' . trim((string) ($message['received_at'] ?? $message['sent_at'] ?? ''));
        $parts[] = 'Asunto: ' . trim((string) ($message['subject'] ?? ''));
        $parts[] = 'Para: ' . $this->forwardRecipientsLabel((array) ($message['to'] ?? []));
        $parts[] = '';
        $parts[] = trim((string) ($message['text_body'] ?? strip_tags((string) ($message['html_body'] ?? ''))));

        return trim(implode("\n", $parts));
    }

    private function buildForwardHtmlBody(array $message, array $payload): string
    {
        $intro = trim((string) ($payload['html_body'] ?? ''));
        if ($intro === '') {
            $textIntro = trim((string) ($payload['text_body'] ?? $payload['body'] ?? ''));
            $intro = $textIntro !== '' ? nl2br(htmlspecialchars($textIntro, ENT_QUOTES, 'UTF-8')) : '';
        }

        $originalHtml = trim((string) ($message['html_body'] ?? ''));
        if ($originalHtml === '') {
            $originalHtml = nl2br(htmlspecialchars(
                trim((string) ($message['text_body'] ?? '')),
                ENT_QUOTES,
                'UTF-8'
            ));
        }

        $meta = [
            'De: ' . htmlspecialchars(trim((string) ($message['from_name'] ?? '')), ENT_QUOTES, 'UTF-8')
                . ($this->forwardHasFromEmail($message) ? ' &lt;' . htmlspecialchars(trim((string) ($message['from_email'] ?? '')), ENT_QUOTES, 'UTF-8') . '&gt;' : ''),
            'Fecha: ' . htmlspecialchars(trim((string) ($message['received_at'] ?? $message['sent_at'] ?? '')), ENT_QUOTES, 'UTF-8'),
            'Asunto: ' . htmlspecialchars(trim((string) ($message['subject'] ?? '')), ENT_QUOTES, 'UTF-8'),
            'Para: ' . htmlspecialchars($this->forwardRecipientsLabel((array) ($message['to'] ?? [])), ENT_QUOTES, 'UTF-8'),
        ];

        $html = '';
        if ($intro !== '') {
            $html .= '<div>' . $intro . '</div><br>';
        }
        $html .= '<div style="border-top:1px solid #d7dbe7;padding-top:12px">';
        $html .= '<strong>Mensaje reenviado</strong><br>';
        $html .= implode('<br>', $meta);
        $html .= '<br><br>' . $originalHtml;
        $html .= '</div>';

        return $html;
    }

    private function forwardRecipientsLabel(array $recipients): string
    {
        $labels = [];
        foreach ($recipients as $recipient) {
            if (!is_array($recipient)) {
                continue;
            }
            $email = trim((string) ($recipient['email'] ?? ''));
            $name = trim((string) ($recipient['name'] ?? ''));
            if ($email === '' && $name === '') {
                continue;
            }
            $labels[] = $name !== '' && $email !== '' ? ($name . ' <' . $email . '>') : ($email !== '' ? $email : $name);
        }

        return $labels !== [] ? implode(', ', $labels) : '';
    }

    private function forwardHasFromEmail(array $message): bool
    {
        return trim((string) ($message['from_email'] ?? '')) !== '';
    }

    private function canonicalUrl(string $entityType, ?int $entityId): ?string
    {
        if ($entityId === null || $entityId <= 0) {
            return null;
        }

        return match ($entityType) {
            'client' => '/api/v1/clients/' . $entityId,
            'task' => '/api/v1/tasks/' . $entityId,
            'note' => '/api/v1/notes/' . $entityId,
            'email_campaign' => '/api/v1/campaigns/' . $entityId,
            'email_campaign_delivery' => '/api/v1/campaigns/' . $entityId . '/deliveries',
            'email_campaign_event' => '/api/v1/campaigns/' . $entityId . '/events',
            'corechat_channel' => '/api/v1/agent/corechat/bootstrap?channel_id=' . $entityId,
            'corechat_topic' => '/api/v1/agent/corechat/topics/' . $entityId,
            'corechat_message' => '/api/v1/agent/corechat/topics/' . $entityId,
            'calendar_event', 'calendar_delivery' => '/api/v1/calendar/events/' . $entityId,
            'prospect' => '/api/v1/prospects/' . $entityId,
            'ticket' => '/api/v1/tickets/' . $entityId,
            'proposal', 'budget', 'commercial_document' => '/api/v1/commercial-documents/' . $entityType . '/' . $entityId,
            'expense' => '/api/v1/expenses/' . $entityId,
            'interaction' => '/api/v1/capabilities',
            'email_log' => '/api/v1/emails/logs/' . $entityId,
            'email_delivery' => '/api/v1/emails/send',
            'mail_thread' => '/api/v1/mail/threads/' . $entityId,
            'mail_message' => '/api/v1/mail/messages/' . $entityId,
            'mail_attachment' => '/api/v1/mail/attachments/' . $entityId,
            'form' => '/api/v1/forms/' . $entityId,
            'form_public_link' => '/api/v1/capabilities',
            'form_submission' => '/api/v1/form-submissions/' . $entityId,
            'form_template' => '/api/v1/forms/templates',
            'knowledge_book' => '/api/v1/knowledge/books/' . $entityId,
            'knowledge_article' => '/api/v1/knowledge/articles/' . $entityId,
            'knowledge_page' => '/api/v1/knowledge/pages/' . $entityId,
            default => '/api/v1/capabilities',
        };
    }

    private function previewUrl(string $entityType, ?int $entityId): ?string
    {
        if ($entityId === null || $entityId <= 0) {
            return null;
        }

        return match ($entityType) {
            'client' => '/router.php?view=clientes&modo=detalle&id=' . $entityId,
            'task' => '/router.php?view=calendario&action=preview_task&id=' . $entityId,
            'note' => '/router.php?view=calendario&action=preview_note&id=' . $entityId,
            'email_campaign', 'email_campaign_delivery', 'email_campaign_event' => '/router.php?view=mensajes',
            'corechat_channel', 'corechat_topic', 'corechat_message' => '/admin.php?view=corechat',
            'calendar_event', 'calendar_delivery' => '/router.php?view=calendario&action=preview_event&id=' . $entityId,
            'prospect' => '/router.php?view=calendario&action=preview_prospect&id=' . $entityId,
            'ticket' => '/admin.php?view=tickets',
            'proposal', 'budget', 'commercial_document' => '/router.php?view=propuestas_presupuestos',
            'expense' => '/router.php?view=gestion&section=gastos&mode=list',
            'email_log', 'email_delivery' => '/router.php?view=propuestas_presupuestos',
            'mail_thread' => '/router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard',
            'mail_message' => '/router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard',
            'mail_attachment' => '/router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard',
            'form', 'form_template', 'form_public_link' => '/admin.php?view=formularios_manage',
            'form_submission' => '/admin.php?view=formularios_submissions',
            'knowledge_book' => '/admin.php?view=knowledge&modo=lista',
            'knowledge_article' => '/admin.php?view=knowledge&modo=lista',
            'knowledge_page' => '/admin.php?view=knowledge&modo=leer&page_id=' . $entityId,
            'knowledge_page_attachment' => '/admin.php?view=knowledge&modo=lista',
            default => null,
        };
    }

    private function uiVisibleIn(string $entityType): array
    {
        return match ($entityType) {
            'client' => ['clientes'],
            'task' => ['tareas', 'calendario'],
            'note' => ['notas', 'calendario'],
            'email_campaign', 'email_campaign_delivery', 'email_campaign_event' => ['mensajes', 'clientes', 'prospectos'],
            'corechat_channel', 'corechat_topic', 'corechat_message' => ['corechat'],
            'calendar_event', 'calendar_delivery' => ['calendario'],
            'prospect' => ['prospectos'],
            'ticket' => ['tickets'],
            'interaction' => ['clientes', 'prospectos'],
            'proposal', 'budget', 'commercial_document' => ['propuestas_presupuestos'],
            'expense' => ['gestion'],
            'email_log' => ['clientes', 'prospectos', 'propuestas_presupuestos'],
            'email_delivery' => ['clientes', 'prospectos', 'propuestas_presupuestos'],
            'mail_thread' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
            'mail_message' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
            'mail_attachment' => ['configuracion_general', 'clientes', 'prospectos', 'propuestas_presupuestos'],
            'form', 'form_submission', 'form_template', 'form_public_link' => ['formularios'],
            'knowledge_book', 'knowledge_article', 'knowledge_page', 'knowledge_page_attachment' => ['knowledge'],
            default => [],
        };
    }

    private function formsDomain(): FormsDomainService
    {
        if ($this->formsDomainService === null) {
            $this->formsDomainService = new FormsDomainService($this->pdo);
        }

        return $this->formsDomainService;
    }

    private function knowledgeDomain(): KnowledgeDomainService
    {
        if ($this->knowledgeDomainService === null) {
            $canManage = $this->hasAllScopes(['knowledge:write']) || $this->hasAllScopes(['knowledge:publish']);
            $this->knowledgeDomainService = new KnowledgeDomainService(
                $this->pdo,
                (int) ($this->apiKey['user_id'] ?? 0),
                $canManage,
            );
        }

        return $this->knowledgeDomainService;
    }

    private function emailAttachmentService(): EmailAttachmentService
    {
        return new EmailAttachmentService($this->pdo);
    }

    private function fetchRow(string $table, int $id): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['id' => $id];
    }

    private function normalizeCreatePayload(string $table, array $data): array
    {
        $columns = $this->tableColumns($table);
        if ($columns === []) {
            return $data;
        }

        $normalized = [];
        foreach ($data as $field => $value) {
            if (isset($columns[$field])) {
                $normalized[$field] = $value;
            }
        }

        foreach (['created_at', 'updated_at'] as $timestampField) {
            if (isset($columns[$timestampField]) && !array_key_exists($timestampField, $normalized)) {
                $normalized[$timestampField] = date('Y-m-d H:i:s');
            }
        }

        return $normalized;
    }

    private function tableColumns(string $table): array
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $columns = [];
        try {
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query("PRAGMA table_info({$table})");
                foreach ($stmt?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $name = (string) ($row['name'] ?? '');
                    if ($name !== '') {
                        $columns[$name] = true;
                    }
                }
            } else {
                $stmt = $this->pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
                $stmt->execute([':table' => $table]);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $name) {
                    $name = (string) $name;
                    if ($name !== '') {
                        $columns[$name] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('agent tableColumns error: ' . $e->getMessage());
        }

        return $cache[$table] = $columns;
    }

    private function hasColumn(string $table, string $column): bool
    {
        return isset($this->tableColumns($table)[trim($column)]);
    }

    private function normalizeActionDatetime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $dt = \DateTime::createFromFormat('Y-m-d\TH:i', $value);
        if (!$dt instanceof \DateTime) {
            $ts = strtotime($value);
            if ($ts !== false) {
                $dt = new \DateTime('@' . $ts);
                $dt->setTimezone(new \DateTimeZone(date_default_timezone_get()));
            }
        }

        return $dt instanceof \DateTime ? $dt->format('Y-m-d H:i:s') : null;
    }

    private function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on', 'si'], true);
    }

    private function recordExistsByField(string $table, string $field, string $value): bool
    {
        $value = trim($value);
        if ($value === '' || !isset($this->tableColumns($table)[$field])) {
            return false;
        }

        $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE LOWER({$field}) = LOWER(:value) LIMIT 1");
        $stmt->execute([':value' => $value]);
        return (bool) $stmt->fetchColumn();
    }

    private function mapCreateException(Throwable $e, string $resource): array
    {
        $message = strtolower($e->getMessage());
        error_log($resource . ' create agent error: ' . $e->getMessage());

        if (str_contains($message, 'duplicate') || str_contains($message, 'unique')) {
            return $this->error('Ya existe un registro con uno de los identificadores únicos enviados.', 409);
        }
        if (str_contains($message, 'unknown column') || str_contains($message, 'has no column named')) {
            return $this->error('La instalación no tiene todavía todas las columnas esperadas para esta operación.', 500);
        }
        if (str_contains($message, 'cannot be null') || str_contains($message, 'not null')) {
            return $this->error('Faltan campos requeridos por la base de datos para crear el registro.', 422);
        }

        return $this->error('No se pudo crear el ' . $resource . '.', 500);
    }

    private function listExtractions(array $payload): array
    {
        if (!$this->hasAllScopes(['extractions:read'])) {
            return $this->forbidden('Scope requerido: extractions:read');
        }
        if (!$this->extractionsReadEnabled()) {
            return $this->error('El acceso externo de extracciones no está habilitado.', 403, 'agent_action_forbidden');
        }
        try {
            $data = $this->extractionService()->list($payload);
        } catch (Throwable $exception) {
            $this->logActionException('list_extractions', $exception);
            return $this->error('No se pudieron listar las extracciones.', 500, 'agent_action_upstream_error');
        }
        return $this->success('list_extractions', 'extraction', null, array_merge($data, [
            '_canonical_url' => '/api/v1/extractions',
            '_preview_url' => '/admin.php?view=extracciones&modo=lista',
            '_ui_visible_in' => ['extracciones'],
        ]));
    }

    private function readExtraction(array $payload): array
    {
        if (!$this->hasAllScopes(['extractions:read'])) {
            return $this->forbidden('Scope requerido: extractions:read');
        }
        $recordId = max(0, (int) ($payload['record_id'] ?? $payload['id'] ?? 0));
        $record = $this->extractionService()->detail($recordId);
        if ($record === null) {
            return $this->error('Extracción no encontrada.', 404);
        }
        return $this->success('read_extraction', 'extraction', $recordId, array_merge($record, [
            '_canonical_url' => '/api/v1/extractions/' . $recordId,
            '_preview_url' => '/admin.php?view=extracciones&modo=lista',
            '_ui_visible_in' => ['extracciones'],
        ]));
    }

    private function updateExtraction(array $payload): array
    {
        if (!$this->hasAllScopes(['extractions:write'])) {
            return $this->forbidden('Scope requerido: extractions:write');
        }
        $recordId = max(0, (int) ($payload['record_id'] ?? $payload['id'] ?? 0));
        try {
            $record = $this->extractionService()->update($recordId, $payload, (string) ($this->apiKey['key_prefix'] ?? 'agent'));
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success('update_extraction', 'extraction', $recordId, array_merge($record, [
            '_canonical_url' => '/api/v1/extractions/' . $recordId,
            '_preview_url' => '/admin.php?view=extracciones&modo=lista',
            '_ui_visible_in' => ['extracciones'],
        ]));
    }

    private function registerExtractionContactAttempt(array $payload): array
    {
        if (!$this->hasAllScopes(['extractions:write'])) {
            return $this->forbidden('Scope requerido: extractions:write');
        }
        $recordId = max(0, (int) ($payload['record_id'] ?? $payload['id'] ?? 0));
        try {
            $record = $this->extractionService()->registerContactAttempt($recordId, $payload, (string) ($this->apiKey['key_prefix'] ?? 'agent'));
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success('register_extraction_contact_attempt', 'extraction', $recordId, array_merge($record, [
            '_canonical_url' => '/api/v1/extractions/' . $recordId,
            '_preview_url' => '/admin.php?view=extracciones&modo=lista',
            '_ui_visible_in' => ['extracciones'],
        ]));
    }

    private function extractionService(): ExtractionService
    {
        if ($this->extractionService === null) {
            $this->extractionService = new ExtractionService($this->pdo);
        }
        return $this->extractionService;
    }

    private function taskService(): TaskService
    {
        if ($this->taskService === null) {
            $this->taskService = new TaskService($this->pdo);
        }
        return $this->taskService;
    }

    private function calendarService(): CalendarService
    {
        if ($this->calendarService === null) {
            $this->calendarService = new CalendarService($this->pdo);
        }
        return $this->calendarService;
    }

    private function prospectService(): ProspectService
    {
        if ($this->prospectService === null) {
            $this->prospectService = new ProspectService($this->pdo);
        }
        return $this->prospectService;
    }

    private function clientService(): ClientService
    {
        if ($this->clientService === null) {
            $this->clientService = new ClientService($this->pdo);
        }
        return $this->clientService;
    }

    private function ticketService(): TicketService
    {
        if ($this->ticketService === null) {
            $this->ticketService = new TicketService($this->pdo);
        }
        return $this->ticketService;
    }

    private function commercialDocumentService(): CommercialDocumentService
    {
        if ($this->commercialDocumentService === null) {
            $this->commercialDocumentService = new CommercialDocumentService($this->pdo);
        }
        return $this->commercialDocumentService;
    }

    private function mediaLibrary(): MediaLibrary
    {
        if ($this->mediaLibrary === null) {
            $this->mediaLibrary = new MediaLibrary($this->pdo, dirname(__DIR__, 2));
        }
        return $this->mediaLibrary;
    }

    private function expenseService(): ExpenseService
    {
        if ($this->expenseService === null) {
            $this->expenseService = new ExpenseService($this->pdo);
        }
        return $this->expenseService;
    }

    private function expenseGroupId(): int
    {
        return $this->expenseService()->groupIdForActor((int) ($this->apiKey['user_id'] ?? 0));
    }

    private function commercialGroupId(): int
    {
        return $this->commercialDocumentService()->groupIdForActor((int) ($this->apiKey['user_id'] ?? 0));
    }

    private function outboundEmailService(): OutboundEmailService
    {
        if ($this->outboundEmailService === null) {
            $this->outboundEmailService = new OutboundEmailService($this->pdo);
        }
        return $this->outboundEmailService;
    }

    private function mailThreadMutationService(): MailThreadMutationService
    {
        return new MailThreadMutationService($this->pdo);
    }

    private function coreChatService(): AgentCoreChatService
    {
        return new AgentCoreChatService($this->pdo, $this->apiKey);
    }

    private function bookingService(): BookingService
    {
        if ($this->bookingService === null) {
            $this->bookingService = new BookingService($this->pdo);
        }
        return $this->bookingService;
    }
}
