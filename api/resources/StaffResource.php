<?php
namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Api\StaffCapabilities;
use App\Api\StaffSession;
use App\Application\Service\CommercialDocumentService;
use App\Application\Service\ContactCreationService;
use App\Application\Service\BookingService;
use App\Application\Service\CalendarService;
use App\Forms\FormsDomainService;
use App\Application\Service\TicketService;
use PDO;

require_once __DIR__ . '/../../actions/tareas/_task_utils.php';
require_once __DIR__ . '/../../actions/notas/_note_utils.php';
require_once __DIR__ . '/../../src/Application/Service/CalendarService.php';
require_once __DIR__ . '/../../actions/corechat/_common.php';
require_once __DIR__ . '/../StaffCapabilities.php';

class StaffResource
{
    private ?StaffCapabilities $capabilities = null;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function login(): never
    {
        // Auth::requireScope($this->apiKey, 'staff:mobile');
        $body = $this->jsonBody();
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $otp = trim((string) ($body['otp'] ?? ''));
        $payload = StaffSession::login($this->pdo, $this->apiKey, $email, $password, $otp);
        Response::ok($payload, 'Sesión staff iniciada');
    }

    public function me(): never
    {
        // Auth::requireScope($this->apiKey, 'staff:mobile');
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $avatar = user_avatar_choice(
            (string) ($session['avatar_style'] ?? ''),
            (string) ($session['avatar_seed'] ?? ''),
            (string) (($session['email'] ?? '') ?: ($session['name'] ?? 'usuario')),
        );
        $tenant = $this->tenantPresentation();
        Response::ok([
            'id' => (int) ($session['user_id'] ?? 0),
            'group_id' => (int) ($session['group_id'] ?? 0),
            'name' => (string) ($session['name'] ?? ''),
            'email' => (string) ($session['email'] ?? ''),
            'avatar_url' => user_avatar_url($avatar['style'], $avatar['seed'], 128),
            'expires_at' => (int) ($session['expires_at'] ?? 0),
            'capabilities' => $this->staffCapabilities()->all($session),
            'tenant' => $tenant,
        ]);
    }

    /** Renueva la presencia de la sesión staff abierta desde la app móvil. */
    public function heartbeat(): never
    {
        Response::ok(StaffSession::heartbeat($this->pdo, $this->apiKey), 'Presencia móvil renovada');
    }

    /** Registra o renueva el dispositivo FCM de la sesión staff actual. */
    public function registerPushDevice(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $userId = (int) ($session['user_id'] ?? 0);
        if ($userId <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        if (!$this->tableExists('mobile_push_devices')) {
            Response::error('El tenant todavía no tiene disponible el canal de notificaciones móviles.', 503);
        }

        $body = $this->jsonBody();
        $token = trim((string) ($body['token'] ?? ''));
        $platform = strtolower(trim((string) ($body['platform'] ?? 'android')));
        $deviceId = mb_substr(trim((string) ($body['device_id'] ?? '')), 0, 191, 'UTF-8');
        $appVersion = mb_substr(trim((string) ($body['app_version'] ?? '')), 0, 80, 'UTF-8');
        if (mb_strlen($token, '8bit') < 20 || mb_strlen($token, '8bit') > 4096) {
            Response::validation('El token de notificaciones no es válido.');
        }
        if (!in_array($platform, ['android', 'ios'], true)) {
            Response::validation('La plataforma de notificaciones no es válida.');
        }

        $tokenHash = hash('sha256', $token);
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare('INSERT INTO mobile_push_devices (user_id, audience, platform, token, token_hash, device_id, app_version, is_active, last_seen_at, created_at, updated_at) VALUES (:user_id, :audience, :platform, :token, :token_hash, :device_id, :app_version, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(token_hash) DO UPDATE SET user_id = excluded.user_id, audience = excluded.audience, platform = excluded.platform, token = excluded.token, device_id = excluded.device_id, app_version = excluded.app_version, is_active = 1, last_seen_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP');
        } else {
            $stmt = $this->pdo->prepare('INSERT INTO mobile_push_devices (user_id, audience, platform, token, token_hash, device_id, app_version, is_active, last_seen_at) VALUES (:user_id, :audience, :platform, :token, :token_hash, :device_id, :app_version, 1, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), audience = VALUES(audience), platform = VALUES(platform), token = VALUES(token), device_id = VALUES(device_id), app_version = VALUES(app_version), is_active = 1, last_seen_at = CURRENT_TIMESTAMP');
        }
        $stmt->execute([
            ':user_id' => $userId,
            ':audience' => 'staff',
            ':platform' => $platform,
            ':token' => $token,
            ':token_hash' => $tokenHash,
            ':device_id' => $deviceId !== '' ? $deviceId : null,
            ':app_version' => $appVersion !== '' ? $appVersion : null,
        ]);

        Response::ok(['registered' => true, 'platform' => $platform], 'Notificaciones móviles activadas');
    }

    /** Revoca exclusivamente el token que pertenece al staff autenticado. */
    public function unregisterPushDevice(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $userId = (int) ($session['user_id'] ?? 0);
        $token = trim((string) ($this->jsonBody()['token'] ?? ''));
        if ($userId <= 0 || $token === '' || !$this->tableExists('mobile_push_devices')) {
            Response::ok(['unregistered' => false]);
        }

        $stmt = $this->pdo->prepare('UPDATE mobile_push_devices SET is_active = 0, updated_at = CURRENT_TIMESTAMP WHERE user_id = :user_id AND audience = :audience AND token_hash = :token_hash');
        $stmt->execute([
            ':user_id' => $userId,
            ':audience' => 'staff',
            ':token_hash' => hash('sha256', $token),
        ]);
        Response::ok(['unregistered' => $stmt->rowCount() > 0]);
    }

    /**
     * Lista reducida de miembros activos del mismo grupo para asignaciones
     * rápidas. Nunca sustituye la gestión de usuarios o permisos del CRM.
     */
    public function members(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $resource = strtolower(trim((string) ($_GET['for'] ?? '')));
        if (!in_array($resource, ['tasks', 'notes', 'calendar'], true)) {
            Response::validation('Indica el contexto de asignación.');
        }
        $this->staffCapabilities()->require($session, $resource, 'create');

        $groupId = (int) ($session['group_id'] ?? 0);
        if ($groupId <= 0) {
            Response::json(['ok' => true, 'items' => [], 'count' => 0]);
        }
        $stmt = $this->pdo->prepare('SELECT id, name, email FROM users WHERE status = :status AND group_id = :group_id ORDER BY name ASC, id ASC');
        $stmt->execute([':status' => 'active', ':group_id' => $groupId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        Response::json(['ok' => true, 'items' => $items, 'count' => count($items)]);
    }

    private function tenantPresentation(): array
    {
        try {
            $stmt = $this->pdo->query("SELECT `key`, `value` FROM settings WHERE `key` IN ('business_name', 'business_city', 'business_address', 'business_logo_path')");
            $settings = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $settings[(string) ($row['key'] ?? '')] = trim((string) ($row['value'] ?? ''));
            }
            $logoPath = (string) ($settings['business_logo_path'] ?? '');
            return [
                'name' => (string) ($settings['business_name'] ?? ''),
                'city' => (string) (($settings['business_city'] ?? '') ?: ($settings['business_address'] ?? '')),
                'logo_url' => $logoPath !== '' ? app_absolute_url($logoPath, $this->pdo) : '',
            ];
        } catch (\Throwable) {
            return ['name' => '', 'city' => '', 'logo_url' => ''];
        }
    }

    public function tasks(): never
    {
        // Auth::requireScope($this->apiKey, 'staff:mobile');
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, 'tasks', 'read');

        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 30)));
        $whereDone = "LOWER(COALESCE(t.status,'')) IN ('realizada','completada')";
        $assignWhere = $this->taskScopeSql('t', ':task_creator_id', ':task_assignee_id');

        $hasSteps = $this->tableExists('task_steps');
        $stepSelect = $hasSteps
            ? ', t.step_id, ts.slug AS step_slug, ts.name AS step_name'
            : ', NULL AS step_id, NULL AS step_slug, NULL AS step_name';
        $stepJoin = $hasSteps ? 'LEFT JOIN task_steps ts ON ts.id = t.step_id' : '';
        $sql = "
            SELECT DISTINCT t.id, t.title, t.description, t.status, t.priority, t.start_at, t.due_at, t.created_at, t.updated_at{$stepSelect}
            FROM tasks t
            {$stepJoin}
            WHERE {$assignWhere}
            ORDER BY
                CASE WHEN {$whereDone} THEN 1 ELSE 0 END ASC,
                COALESCE(t.due_at, t.start_at, t.created_at) ASC,
                t.id DESC
            LIMIT :limit
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':task_creator_id', $uid, PDO::PARAM_INT);
        $stmt->bindValue(':task_assignee_id', $uid, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $taskId = (int) ($row['id'] ?? 0);
            $row['labels'] = $this->staffTaskLabels($taskId);
            $row['assignees'] = $this->staffTaskAssignees($taskId);
        }
        unset($row);

        Response::json([
            'ok' => true,
            'items' => $rows,
            'count' => count($rows),
            'steps' => $this->staffTaskSteps(),
        ]);
    }

    public function tickets(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, 'tickets', 'read');

        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 30)));
        $sql = "
            SELECT t.id, t.subject AS title, t.status, t.priority, t.created_at, t.updated_at, c.name AS client_name, t.guest_name
            FROM mod_tickets t
            LEFT JOIN clients c ON c.id = t.client_id
            ORDER BY t.updated_at DESC
            LIMIT :limit
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        Response::json(['ok' => true, 'items' => $rows, 'count' => count($rows)]);
    }

    public function ticketShow(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'tickets', 'read');
        if ($id <= 0) {
            Response::notFound('Ticket');
        }
        $result = (new TicketService($this->pdo))->fetchTicketDetail($id);
        if (!($result['ok'] ?? false) || !is_array($result['data'] ?? null)) {
            Response::notFound('Ticket');
        }
        Response::json(['ok' => true, 'data' => $result['data']]);
    }

    public function clients(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'clients', 'read');
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 50)));
        $q = trim((string) ($_GET['q'] ?? ''));
        $sql = 'SELECT id, name, dni, client_type, lifecycle_stage, email, phone, city, province, created_at FROM clients';
        $params = [];
        if ($q !== '') {
            $sql .= ' WHERE name LIKE :q OR email LIKE :q OR phone LIKE :q';
            $params[':q'] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY created_at DESC LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        Response::json(['ok' => true, 'items' => $items, 'count' => count($items)]);
    }

    public function prospects(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'prospects', 'read');
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 50)));
        $q = trim((string) ($_GET['q'] ?? ''));
        $sql = 'SELECT id, name, prospect_type, status, email, phone, source, city, province, created_at FROM prospects';
        $params = [];
        if ($q !== '') {
            $sql .= ' WHERE name LIKE :q OR email LIKE :q OR phone LIKE :q';
            $params[':q'] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY created_at DESC LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        Response::json(['ok' => true, 'items' => $items, 'count' => count($items)]);
    }

    public function clientStore(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'clients', 'create');
        $this->respondStaffCreation(
            (new ContactCreationService($this->pdo))->createClient($this->jsonBody()),
            'Cliente creado',
        );
    }

    public function prospectStore(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'prospects', 'create');
        $this->respondStaffCreation(
            (new ContactCreationService($this->pdo))->createProspect($this->jsonBody()),
            'Prospecto creado',
        );
    }

    public function forms(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'forms', 'read');
        $result = (new FormsDomainService($this->pdo))->listForms([
            'page' => (int) ($_GET['page'] ?? 1),
            'limit' => min(100, max(1, (int) ($_GET['limit'] ?? 50))),
            'q' => (string) ($_GET['q'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
        ]);
        $items = is_array($result['items'] ?? null) ? $result['items'] : [];
        Response::json([
            'ok' => true,
            'items' => $items,
            'count' => count($items),
            'total' => (int) ($result['total'] ?? count($items)),
        ]);
    }

    public function bookings(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'bookings', 'read');
        try {
            $result = (new BookingService($this->pdo))->listAppointments([
                'page' => (int) ($_GET['page'] ?? 1),
                'limit' => min(100, max(1, (int) ($_GET['limit'] ?? 50))),
                'date_from' => (string) ($_GET['date_from'] ?? ''),
                'date_to' => (string) ($_GET['date_to'] ?? ''),
                'q' => (string) ($_GET['q'] ?? ''),
                'status' => (string) ($_GET['status'] ?? ''),
            ]);
        } catch (\Throwable) {
            Response::error('El módulo de citas y reservas no está disponible.', 503);
        }
        if (!($result['ok'] ?? false)) {
            Response::error((string) ($result['error'] ?? 'No se pudieron cargar las reservas.'), (int) ($result['status'] ?? 503));
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        Response::json([
            'ok' => true,
            'items' => $items,
            'count' => count($items),
            'total' => (int) ($data['total'] ?? count($items)),
        ]);
    }

    public function clientShow(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'clients', 'read');
        $this->respondStaffRecord('clients', $id, 'Cliente');
    }

    public function prospectShow(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'prospects', 'read');
        $this->respondStaffRecord('prospects', $id, 'Prospecto');
    }

    public function entityContext(string $type, int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $userId = (int) ($session['user_id'] ?? 0);
        $resource = $type === 'client' ? 'clients' : ($type === 'prospect' ? 'prospects' : '');
        if ($resource === '' || $id <= 0) {
            Response::notFound('Ficha');
        }
        if ($userId <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, $resource, 'read');

        $table = $type === 'client' ? 'clients' : 'prospects';
        $relation = $type === 'client' ? 'client_id' : 'prospect_id';
        if (!$this->entityExists($table, $id)) {
            Response::notFound($type === 'client' ? 'Cliente' : 'Prospecto');
        }

        $capabilities = $this->staffCapabilities()->all($session);
        $data = [
            'tasks' => [],
            'notes' => [],
            'tickets' => [],
            'form_submissions' => [],
            'bookings' => [],
        ];

        if (($capabilities['tasks']['read'] ?? false) === true) {
            $scope = $this->taskScopeSql('t', ':task_creator_id', ':task_assignee_id');
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT t.id, t.title, t.status, t.priority, t.due_at, t.updated_at
                FROM tasks t
                WHERE t.{$relation} = :entity_id AND {$scope}
                ORDER BY COALESCE(t.due_at, t.updated_at, t.created_at) ASC, t.id DESC
                LIMIT 8
            ");
            $stmt->execute([
                ':entity_id' => $id,
                ':task_creator_id' => $userId,
                ':task_assignee_id' => $userId,
            ]);
            $data['tasks'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        if (($capabilities['notes']['read'] ?? false) === true) {
            $stmt = $this->pdo->prepare("
                SELECT id, title, category, created_at, updated_at
                FROM core_notes
                WHERE {$relation} = :entity_id AND created_by_user_id = :user_id
                ORDER BY COALESCE(updated_at, created_at) DESC, id DESC
                LIMIT 8
            ");
            $stmt->execute([':entity_id' => $id, ':user_id' => $userId]);
            $data['notes'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        if ($type === 'client' && ($capabilities['tickets']['read'] ?? false) === true) {
            $stmt = $this->pdo->prepare('
                SELECT id, subject AS title, status, priority, updated_at
                FROM mod_tickets
                WHERE client_id = :entity_id
                ORDER BY updated_at DESC, id DESC
                LIMIT 8
            ');
            $stmt->execute([':entity_id' => $id]);
            $data['tickets'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        if (($capabilities['forms']['read'] ?? false) === true) {
            $filters = [
                'page' => 1,
                'limit' => 8,
            ];
            $filters[$relation] = $id;
            $result = (new FormsDomainService($this->pdo))->listSubmissions($filters);
            $data['form_submissions'] = is_array($result['items'] ?? null)
                ? $result['items']
                : [];
        }

        if ($type === 'client' && ($capabilities['bookings']['read'] ?? false) === true) {
            try {
                $result = (new BookingService($this->pdo))->listAppointments([
                    'client_id' => $id,
                    'page' => 1,
                    'limit' => 8,
                    'sort' => 'date_desc',
                ]);
                $bookingData = is_array($result['data'] ?? null) ? $result['data'] : [];
                $data['bookings'] = ($result['ok'] ?? false) && is_array($bookingData['items'] ?? null)
                    ? $bookingData['items']
                    : [];
            } catch (\Throwable $e) {
                error_log('staff entity context bookings: ' . $e->getMessage());
            }
        }

        Response::json(['ok' => true, 'data' => $data]);
    }

    public function formSubmissions(int $formId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'forms', 'read');
        $result = (new FormsDomainService($this->pdo))->listSubmissions([
            'form_id' => $formId,
            'page' => (int) ($_GET['page'] ?? 1),
            'limit' => min(100, max(1, (int) ($_GET['limit'] ?? 50))),
            'q' => (string) ($_GET['q'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
        ]);
        $items = is_array($result['items'] ?? null) ? $result['items'] : [];
        Response::json([
            'ok' => true,
            'items' => $items,
            'count' => count($items),
            'total' => (int) ($result['total'] ?? count($items)),
        ]);
    }

    public function formSubmissionShow(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'forms', 'read');
        $submission = (new FormsDomainService($this->pdo))->getSubmission($id);
        if (!is_array($submission)) {
            Response::notFound('Envío de formulario');
        }
        Response::json(['ok' => true, 'data' => $submission]);
    }

    public function bookingShow(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'bookings', 'read');
        try {
            $result = (new BookingService($this->pdo))->fetchAppointmentDetail($id);
        } catch (\Throwable) {
            Response::error('El módulo de citas y reservas no está disponible.', 503);
        }
        if (!($result['ok'] ?? false)) {
            Response::error((string) ($result['error'] ?? 'No se pudo cargar la cita.'), (int) ($result['status'] ?? 503));
        }
        Response::json(['ok' => true, 'data' => $result['data'] ?? []]);
    }

    public function completeTask(int $id): never
    {
        // Auth::requireScope($this->apiKey, 'staff:mobile');
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0 || $id <= 0) {
            Response::validation('Parámetros inválidos');
        }
        $this->staffCapabilities()->require($session, 'tasks', 'complete');

        $exists = $this->pdo->prepare('SELECT id, created_by_user_id FROM tasks WHERE id = :id LIMIT 1');
        $exists->execute([':id' => $id]);
        $task = $exists->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$task) {
            Response::notFound('Tarea');
        }

        if (!$this->canAccessTask($uid, $id, (int) ($task['created_by_user_id'] ?? 0))) {
            Response::forbidden('No puedes completar esta tarea');
        }

        $status = 'realizada';
        $stepId = tareas_resolver_step_id_por_status($this->pdo, $status);
        $stmt = $this->pdo->prepare('UPDATE tasks SET status = :status, step_id = :step_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([
            ':status' => $status,
            ':step_id' => $stepId > 0 ? $stepId : null,
            ':id' => $id,
        ]);
        Response::ok(['id' => $id, 'status' => $status, 'step_id' => $stepId > 0 ? $stepId : null], 'Tarea completada');
    }

    public function moveTaskToStep(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $userId = (int) ($session['user_id'] ?? 0);
        $this->staffCapabilities()->require($session, 'tasks', 'move');
        $body = $this->jsonBody();
        $stepId = (int) ($body['step_id'] ?? 0);
        if ($userId <= 0 || $id <= 0 || $stepId <= 0) {
            Response::validation('Tarea o etapa inválida.');
        }
        $taskStmt = $this->pdo->prepare('SELECT id, created_by_user_id FROM tasks WHERE id = :id LIMIT 1');
        $taskStmt->execute([':id' => $id]);
        $task = $taskStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($task)) {
            Response::notFound('Tarea');
        }
        if (!$this->canAccessTask($userId, $id, (int) ($task['created_by_user_id'] ?? 0))) {
            Response::forbidden('No puedes mover esta tarea.');
        }
        $stepStmt = $this->pdo->prepare('SELECT id, slug, name FROM task_steps WHERE id = :id AND is_active = 1 LIMIT 1');
        $stepStmt->execute([':id' => $stepId]);
        $step = $stepStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($step)) {
            Response::validation('La etapa seleccionada no está activa.');
        }
        $status = trim((string) ($step['slug'] ?? ''));
        if ($status === '') {
            Response::validation('La etapa seleccionada no tiene un estado válido.');
        }
        $update = $this->pdo->prepare('UPDATE tasks SET step_id = :step_id, status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $update->execute([':step_id' => $stepId, ':status' => $status, ':id' => $id]);
        Response::ok([
            'id' => $id,
            'step_id' => $stepId,
            'step_name' => (string) ($step['name'] ?? ''),
            'status' => $status,
        ], 'Tarea movida');
    }

    public function storeTask(): never
    {
        // Auth::requireScope($this->apiKey, 'staff:mobile');
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, 'tasks', 'create');

        $body = $this->jsonBody();
        $title = trim((string) ($body['title'] ?? ''));
        $description = trim((string) ($body['description'] ?? ''));
        $status = tareas_normalizar_estado((string) ($body['status'] ?? 'por_hacer'));
        $priority = tareas_valor_en_lista(strtolower(trim((string) ($body['priority'] ?? 'media'))), ['baja', 'media', 'alta'], 'media');
        $startAt = tareas_parse_datetime((string) ($body['start_at'] ?? ''));
        $dueAt = tareas_parse_datetime((string) ($body['due_at'] ?? ''));
        $clientId = max(0, (int) ($body['client_id'] ?? 0));
        $prospectId = max(0, (int) ($body['prospect_id'] ?? 0));
        $categoryId = max(0, (int) ($body['category_id'] ?? 0));
        $assigneeIds = $this->validatedStaffMemberIds($body['assignee_ids'] ?? [], (int) ($session['group_id'] ?? 0));
        
        if ($title === '') {
            Response::validation('El título es requerido');
        }
        $relationError = tareas_validar_relaciones($this->pdo, $prospectId, $clientId);
        if ($relationError !== null) {
            Response::validation($relationError);
        }
        if ($categoryId > 0 && !tareas_entity_exists($this->pdo, 'task_categories', $categoryId)) {
            Response::validation('La categoría seleccionada no existe.');
        }
        $stepId = tareas_resolver_step_id_por_status($this->pdo, $status);
        if ($stepId <= 0) {
            Response::validation('No hay pasos de tareas configurados.');
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO tasks (
                title, description, status, priority, start_at, due_at,
                client_id, prospect_id, category_id, step_id,
                created_by_user_id, created_at, updated_at
            )
            VALUES (
                :title, :description, :status, :priority, :start_at, :due_at,
                :client_id, :prospect_id, :category_id, :step_id,
                :uid, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        $this->pdo->beginTransaction();
        $stmt->execute([
            ':title' => $title,
            ':description' => $description !== '' ? $description : null,
            ':status' => $status,
            ':priority' => $priority,
            ':start_at' => $startAt,
            ':due_at' => $dueAt,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':category_id' => $categoryId > 0 ? $categoryId : null,
            ':step_id' => $stepId,
            ':uid' => $uid,
        ]);
        
        $taskId = (int) $this->pdo->lastInsertId();
        tareas_sync_asignados($this->pdo, $taskId, $assigneeIds);
        $this->pdo->commit();

        Response::ok([
            'id' => $taskId,
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'priority' => $priority,
            'start_at' => $startAt,
            'due_at' => $dueAt,
            'client_id' => $clientId,
            'prospect_id' => $prospectId,
            'category_id' => $categoryId,
            'step_id' => $stepId,
            'assignees' => $this->staffTaskAssignees($taskId),
        ], 'Tarea creada exitosamente');
    }

    public function updateTask(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $userId = (int) ($session['user_id'] ?? 0);
        $this->staffCapabilities()->require($session, 'tasks', 'update');
        $body = $this->jsonBody();
        $title = trim((string) ($body['title'] ?? ''));
        $description = trim((string) ($body['description'] ?? ''));
        $priority = tareas_valor_en_lista(strtolower(trim((string) ($body['priority'] ?? 'media'))), ['baja', 'media', 'alta'], 'media');
        $startAt = tareas_parse_datetime((string) ($body['start_at'] ?? ''));
        $dueAt = tareas_parse_datetime((string) ($body['due_at'] ?? ''));
        $hasAssignees = array_key_exists('assignee_ids', $body);
        $assigneeIds = $hasAssignees
            ? $this->validatedStaffMemberIds($body['assignee_ids'], (int) ($session['group_id'] ?? 0))
            : [];
        if ($id <= 0 || $userId <= 0 || $title === '') Response::validation('Título de tarea inválido.');
        $stmt = $this->pdo->prepare('SELECT created_by_user_id FROM tasks WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $creatorId = (int) ($stmt->fetchColumn() ?: 0);
        if ($creatorId <= 0) Response::notFound('Tarea');
        if (!$this->canAccessTask($userId, $id, $creatorId)) Response::forbidden('No puedes editar esta tarea.');
        $update = $this->pdo->prepare('UPDATE tasks SET title = :title, description = :description, priority = :priority, start_at = :start_at, due_at = :due_at, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $update->execute([':title' => $title, ':description' => $description !== '' ? $description : null, ':priority' => $priority, ':start_at' => $startAt, ':due_at' => $dueAt, ':id' => $id]);
        if ($hasAssignees) {
            tareas_sync_asignados($this->pdo, $id, $assigneeIds);
        }
        Response::ok(['id' => $id, 'title' => $title, 'description' => $description, 'priority' => $priority, 'start_at' => $startAt, 'due_at' => $dueAt, 'assignees' => $this->staffTaskAssignees($id)], 'Tarea actualizada');
    }

    public function noteStore(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, 'notes', 'create');

        $body = $this->jsonBody();
        $title = trim((string) ($body['title'] ?? ''));
        $content = trim((string) ($body['content'] ?? ''));
        $category = trim((string) ($body['category'] ?? 'General'));
        $clientId = max(0, (int) ($body['client_id'] ?? 0));
        $prospectId = max(0, (int) ($body['prospect_id'] ?? 0));
        $taskId = max(0, (int) ($body['task_id'] ?? 0));
        $assigneeIds = $this->validatedStaffMemberIds($body['assignee_ids'] ?? [], (int) ($session['group_id'] ?? 0));

        if ($title === '' || $content === '') {
            Response::validation('title y content son obligatorios');
        }
        if ($category === '') {
            $category = 'General';
        }
        if ($clientId > 0 && !$this->entityExists('clients', $clientId)) {
            Response::validation('El cliente indicado no existe.');
        }
        if ($prospectId > 0 && !$this->entityExists('prospects', $prospectId)) {
            Response::validation('El prospecto indicado no existe.');
        }
        if ($taskId > 0 && !$this->entityExists('tasks', $taskId)) {
            Response::validation('La tarea indicada no existe.');
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO core_notes (
                title, content, category, source_type, source_module, source_ref, is_editable,
                client_id, prospect_id, task_id, created_by_user_id
            )
            VALUES (
                :title, :content, :category, 'manual', 'staff_app', NULL, 1,
                :client_id, :prospect_id, :task_id, :created_by_user_id
            )
        ");
        $this->pdo->beginTransaction();
        $stmt->execute([
            ':title' => $title,
            ':content' => $content,
            ':category' => $category,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':task_id' => $taskId > 0 ? $taskId : null,
            ':created_by_user_id' => $uid,
        ]);

        $noteId = (int) $this->pdo->lastInsertId();
        notas_sync_asignados($this->pdo, $noteId, $assigneeIds);
        $this->pdo->commit();

        Response::created([
            'id' => $noteId,
            'title' => $title,
            'content' => $content,
            'category' => $category,
            'client_id' => $clientId,
            'prospect_id' => $prospectId,
            'task_id' => $taskId,
            'assignees' => $this->staffNoteAssignees($noteId),
        ], 'Nota creada');
    }

    public function notes(): never
    {
        // Auth::requireScope($this->apiKey, 'staff:mobile');
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, 'notes', 'read');

        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 30)));
        
        $hasJson = false;
        try {
            $this->pdo->query("SELECT content_json FROM core_notes LIMIT 1");
            $hasJson = true;
        } catch (\Exception $e) {}
        
        $jsonCol = $hasJson ? ', n.content_json' : '';
        
        $assignmentScope = $this->tableExists('core_note_assignments')
            ? ' OR EXISTS (SELECT 1 FROM core_note_assignments na WHERE na.note_id = n.id AND na.user_id = :assigned_user_id)'
            : '';
        $sql = "
            SELECT n.id, n.title, n.content{$jsonCol}, n.category, n.created_at, n.updated_at
            FROM core_notes n
            WHERE (n.created_by_user_id = :user_id{$assignmentScope})
            ORDER BY n.created_at DESC
            LIMIT :limit
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':user_id', $uid, PDO::PARAM_INT);
        if ($assignmentScope !== '') {
            $stmt->bindValue(':assigned_user_id', $uid, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['assignees'] = $this->staffNoteAssignees((int) ($row['id'] ?? 0));
        }
        unset($row);
        Response::json(['ok' => true, 'items' => $rows, 'count' => count($rows)]);
    }

    public function noteShow(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, 'notes', 'read');

        $hasJson = false;
        try {
            $this->pdo->query("SELECT content_json FROM core_notes LIMIT 1");
            $hasJson = true;
        } catch (\Exception $e) {}
        
        $jsonCol = $hasJson ? ', content_json' : '';

        $stmt = $this->pdo->prepare("SELECT id, title, content{$jsonCol}, category, created_at, updated_at, created_by_user_id FROM core_notes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || !$this->canAccessNote($uid, $id, (int) ($row['created_by_user_id'] ?? 0))) {
            Response::notFound('Nota no encontrada');
        }
        $row['assignees'] = $this->staffNoteAssignees($id);
        unset($row['created_by_user_id']);
        Response::json(['ok' => true, 'data' => $row]);
    }

    public function noteUpdate(int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, 'notes', 'update');

        $exists = $this->pdo->prepare('SELECT created_by_user_id FROM core_notes WHERE id = :id LIMIT 1');
        $exists->execute([':id' => $id]);
        $creatorId = (int) ($exists->fetchColumn() ?: 0);
        if ($creatorId <= 0 || !$this->canAccessNote($uid, $id, $creatorId)) {
            Response::notFound('Nota no encontrada');
        }

        $hasJson = false;
        try {
            $this->pdo->query("SELECT content_json FROM core_notes LIMIT 1");
            $hasJson = true;
        } catch (\Exception $e) {}

        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $sets = [];
        $params = [':id' => $id];

        if (isset($input['title'])) {
            $sets[] = "title = :title";
            $params[':title'] = $input['title'];
        }
        if (isset($input['content'])) {
            $sets[] = "content = :content";
            $params[':content'] = $input['content'];
        }
        if (isset($input['content_json']) && $hasJson) {
            $sets[] = "content_json = :content_json";
            $params[':content_json'] = $input['content_json'];
        }
        if (isset($input['category'])) {
            $sets[] = "category = :category";
            $params[':category'] = $input['category'];
        }
        if (array_key_exists('assignee_ids', $input)) {
            $assigneeIds = $this->validatedStaffMemberIds($input['assignee_ids'], (int) ($session['group_id'] ?? 0));
        }

        if (empty($sets) && !isset($assigneeIds)) {
            Response::badRequest('No hay campos para actualizar');
        }

        if ($sets !== []) {
            $sets[] = "updated_at = " . $this->nowExpression();
            $stmt = $this->pdo->prepare('UPDATE core_notes SET ' . implode(', ', $sets) . ' WHERE id = :id');
            $stmt->execute($params);
        }
        if (isset($assigneeIds)) {
            notas_sync_asignados($this->pdo, $id, $assigneeIds);
        }

        Response::json(['ok' => true, 'message' => 'Nota actualizada', 'id' => $id]);
    }

    public function calendar(): never
    {
        // Auth::requireScope($this->apiKey, 'staff:mobile');
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $this->staffCapabilities()->require($session, 'calendar', 'read');

        $start = new \DateTimeImmutable('today 00:00:00');
        $end = $start->modify('+7 days');
        $startSql = $start->format('Y-m-d H:i:s');
        $endSql = $end->format('Y-m-d H:i:s');

        $items = [];
        if ($this->tableExists('core_calendar_events')) {
            $visibilityScope = '';
            $hasParticipants = $this->tableExists('core_calendar_event_participants');
            if ($this->tableHasColumn('core_calendar_events', 'visibility_scope')) {
                $participantScope = $hasParticipants
                    ? ' OR EXISTS (SELECT 1 FROM core_calendar_event_participants cep WHERE cep.event_id = e.id AND cep.user_id = :calendar_event_participant_id)'
                    : '';
                $visibilityScope = " AND (COALESCE(e.visibility_scope, 'shared') <> 'private' OR e.owner_user_id = :calendar_event_owner_id{$participantScope})";
            }
            $sql = "
                SELECT DISTINCT e.id, e.title, e.start_at, e.end_at, e.event_type
                FROM core_calendar_events e
                WHERE e.start_at < :end_at
                  AND e.end_at >= :start_at
                  {$visibilityScope}
                ORDER BY e.start_at ASC
                LIMIT 100
            ";
            $stmt = $this->pdo->prepare($sql);
            $params = [':start_at' => $startSql, ':end_at' => $endSql];
            if ($visibilityScope !== '') {
                $params[':calendar_event_owner_id'] = $uid;
                if ($hasParticipants) {
                    $params[':calendar_event_participant_id'] = $uid;
                }
            }
            $stmt->execute($params);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $items[] = [
                    'id' => 'event:' . (int) ($row['id'] ?? 0),
                    'title' => (string) ($row['title'] ?? ''),
                    'start_at' => (string) ($row['start_at'] ?? ''),
                    'end_at' => (string) ($row['end_at'] ?? ''),
                    'type' => (string) ($row['event_type'] ?? 'event'),
                ];
            }
        }

        $assignWhere = $this->taskScopeSql('t', ':calendar_task_creator_id', ':calendar_task_assignee_id');
        $sqlTasks = "
            SELECT DISTINCT t.id, t.title, t.start_at, t.due_at, t.status
            FROM tasks t
            WHERE {$assignWhere}
              AND COALESCE(t.due_at, t.start_at) IS NOT NULL
              AND COALESCE(t.due_at, t.start_at) >= :start_at
              AND COALESCE(t.due_at, t.start_at) < :end_at
            ORDER BY COALESCE(t.due_at, t.start_at) ASC
            LIMIT 100
        ";
        $stmtTasks = $this->pdo->prepare($sqlTasks);
        $stmtTasks->execute([
            ':start_at' => $startSql,
            ':end_at' => $endSql,
            ':calendar_task_creator_id' => $uid,
            ':calendar_task_assignee_id' => $uid,
        ]);
        foreach (($stmtTasks->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $at = (string) (($row['due_at'] ?? '') !== '' ? $row['due_at'] : ($row['start_at'] ?? ''));
            $items[] = [
                'id' => 'task:' . (int) ($row['id'] ?? 0),
                'title' => (string) ($row['title'] ?? ''),
                'start_at' => $at,
                'end_at' => $at,
                'type' => 'task',
                'status' => (string) ($row['status'] ?? ''),
            ];
        }

        usort($items, static function (array $a, array $b): int {
            return strcmp((string) ($a['start_at'] ?? ''), (string) ($b['start_at'] ?? ''));
        });

        Response::json(['ok' => true, 'items' => $items, 'count' => count($items)]);
    }

    public function storeCalendarEvent(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $userId = (int) ($session['user_id'] ?? 0);
        $this->staffCapabilities()->require($session, 'calendar', 'create');
        if ($userId <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }
        $body = $this->jsonBody();
        $body['staff_user_ids'] = $this->validatedStaffMemberIds($body['staff_user_ids'] ?? [], (int) ($session['group_id'] ?? 0));
        // El companion solo crea eventos operativos compartidos; la configuración
        // avanzada de avisos, recurrencias e invitaciones se mantiene en el CRM.
        $body['visibility_scope'] = 'shared';
        $body['notify_policy'] = 'staff_only';
        $result = (new CalendarService($this->pdo))->createEvent($body, $userId);
        if (!($result['ok'] ?? false)) {
            Response::error((string) ($result['error'] ?? 'No se pudo crear el evento.'), (int) ($result['status'] ?? 422), (array) ($result['data'] ?? []));
        }
        Response::created((array) ($result['data'] ?? []), (string) ($result['message'] ?? 'Evento creado'));
    }

    public function calendarItemShow(string $type, int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $userId = (int) ($session['user_id'] ?? 0);
        $this->staffCapabilities()->require($session, 'calendar', 'read');
        if ($id <= 0) {
            Response::notFound('Elemento de agenda');
        }
        if ($type === 'event' && $this->tableExists('core_calendar_events')) {
            $stmt = $this->pdo->prepare('SELECT * FROM core_calendar_events WHERE id = :id LIMIT 1');
        } elseif ($type === 'task') {
            $stmt = $this->pdo->prepare('SELECT * FROM tasks WHERE id = :id LIMIT 1');
        } else {
            Response::notFound('Elemento de agenda');
        }
        $stmt->execute([':id' => $id]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($record)) {
            Response::notFound('Elemento de agenda');
        }
        if ($type === 'task' && !$this->canAccessTask($userId, $id, (int) ($record['created_by_user_id'] ?? 0))) {
            Response::forbidden('No tienes permiso para abrir esta tarea.');
        }
        if ($type === 'event' && !$this->canAccessCalendarEvent($userId, $record)) {
            Response::forbidden('No tienes permiso para abrir este evento.');
        }
        unset($record['created_by_user_id']);
        Response::json(['ok' => true, 'data' => $record]);
    }

    public function commercialDocuments(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'proposals', 'read');

        $result = $this->commercialDocumentsService()->list([
            'group_id' => (int) ($session['group_id'] ?? 0),
            'document_type' => (string) ($_GET['document_type'] ?? $_GET['type'] ?? 'budget'),
            'status' => (string) ($_GET['status'] ?? ''),
            'q' => (string) ($_GET['q'] ?? ''),
            'client_id' => (int) ($_GET['client_id'] ?? 0),
            'prospect_id' => (int) ($_GET['prospect_id'] ?? 0),
            'page' => (int) ($_GET['page'] ?? 1),
            'limit' => (int) ($_GET['limit'] ?? 25),
        ]);

        Response::json([
            'ok' => true,
            'items' => $result['items'],
            'count' => count($result['items']),
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
        ]);
    }

    public function coreChatBootstrap(int $channelId = 0): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'read');
        $viewer = $this->coreChatViewer($session);
        $payload = \corechat_bootstrap_payload(
            $this->pdo,
            $viewer,
            $channelId > 0 ? $channelId : (int) ($_GET['channel_id'] ?? 0),
            (int) ($_GET['topic_id'] ?? 0)
        );
        Response::json($payload);
    }

    public function coreChatTopic(int $topicId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'read');
        $payload = \corechat_topic_detail_payload($this->pdo, $this->coreChatViewer($session), $topicId);
        if (!($payload['ok'] ?? false)) {
            Response::forbidden((string) ($payload['error'] ?? 'No tienes acceso a este topic.'));
        }
        Response::json($payload);
    }

    public function coreChatCreateTopic(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'post');
        $body = $this->jsonBody();
        $channelId = (int) ($body['channel_id'] ?? 0);
        $title = trim((string) ($body['title'] ?? ''));
        if ($channelId <= 0) {
            Response::validation('Selecciona un canal para abrir la conversación.');
        }
        if ($title === '') {
            Response::validation('Indica el asunto de la conversación.');
        }

        $result = \corechat_create_topic(
            $this->pdo,
            $this->coreChatViewer($session),
            $channelId,
            $title,
        );
        if (!($result['ok'] ?? false)) {
            Response::forbidden((string) ($result['error'] ?? 'No se pudo crear la conversación.'));
        }
        Response::json($result, 201);
    }

    public function coreChatPostMessage(int $topicId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'post');
        $body = $this->jsonBody();
        $text = trim((string) ($body['message'] ?? ''));
        if ($text === '') {
            Response::validation('Indica un mensaje para publicar.');
        }

        $document = [
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [[
                    'type' => 'text',
                    'text' => $text,
                ]],
            ]],
        ];
        $result = \corechat_post_message($this->pdo, $this->coreChatViewer($session), $topicId, $document);
        if (!($result['ok'] ?? false)) {
            Response::forbidden((string) ($result['error'] ?? 'No se pudo publicar el mensaje.'));
        }
        Response::json($result, 201);
    }

    public function coreChatReference(string $type, int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'read');
        $this->chatReference($type, $id);
    }

    public function chatSnapshot(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'read');
        $groupId = (int) ($session['group_id'] ?? 0);
        $userId = (int) ($session['user_id'] ?? 0);
        if ($groupId <= 0) {
            Response::json(['ok' => true, 'people' => [], 'channels' => []]);
        }

        $people = $this->pdo->prepare('SELECT id, name, email FROM users WHERE status = :status AND group_id = :group_id AND id <> :user_id ORDER BY name ASC');
        $people->execute([':status' => 'active', ':group_id' => $groupId, ':user_id' => $userId]);
        $channels = $this->pdo->prepare('SELECT id, name, group_id, is_announcement_board FROM mod_chat_channels WHERE is_active = 1 AND (group_id IS NULL OR group_id = 0 OR group_id = :group_id) ORDER BY is_announcement_board ASC, name ASC');
        $channels->execute([':group_id' => $groupId]);

        Response::json([
            'ok' => true,
            'people' => $people->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'channels' => $channels->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ]);
    }

    public function chatConversation(int $conversationId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'read');
        $userId = (int) ($session['user_id'] ?? 0);
        $participant = $this->pdo->prepare('SELECT id FROM mod_chat_participants WHERE conversation_id = :conversation_id AND user_id = :user_id LIMIT 1');
        $participant->execute([':conversation_id' => $conversationId, ':user_id' => $userId]);
        if (!(int) $participant->fetchColumn()) {
            Response::forbidden('Sin acceso a la conversación.');
        }
        $messages = $this->pdo->prepare('SELECT m.id, m.message_text, m.created_at, m.sender_user_id, u.name AS sender_name FROM mod_chat_messages m INNER JOIN users u ON u.id = m.sender_user_id WHERE m.conversation_id = :conversation_id ORDER BY m.id DESC LIMIT 80');
        $messages->execute([':conversation_id' => $conversationId]);
        $items = $this->attachChatReferences(array_reverse($messages->fetchAll(PDO::FETCH_ASSOC) ?: []), $session);
        Response::json(['ok' => true, 'items' => $items]);
    }

    public function chatDirectConversation(int $targetUserId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'read');
        $userId = (int) ($session['user_id'] ?? 0);
        $groupId = (int) ($session['group_id'] ?? 0);
        if ($userId <= 0 || $targetUserId <= 0 || $targetUserId === $userId) {
            Response::validation('Conversación directa no válida.');
        }
        $target = $this->pdo->prepare('SELECT id FROM users WHERE id = :id AND status = :status AND group_id = :group_id LIMIT 1');
        $target->execute([':id' => $targetUserId, ':status' => 'active', ':group_id' => $groupId]);
        if (!(int) $target->fetchColumn()) {
            Response::forbidden('Sin acceso a este contacto.');
        }
        $a = min($userId, $targetUserId);
        $b = max($userId, $targetUserId);
        $conversation = $this->pdo->prepare("SELECT c.id FROM mod_chat_conversations c INNER JOIN mod_chat_participants p1 ON p1.conversation_id = c.id AND p1.user_id = ? INNER JOIN mod_chat_participants p2 ON p2.conversation_id = c.id AND p2.user_id = ? WHERE c.conversation_type = 'dm' LIMIT 1");
        $conversation->execute([$a, $b]);
        $conversationId = (int) ($conversation->fetchColumn() ?: 0);
        if ($conversationId <= 0) {
            Response::json(['ok' => true, 'conversation_id' => null, 'items' => []]);
        }
        $messages = $this->pdo->prepare('SELECT m.id, m.message_text, m.created_at, m.sender_user_id, u.name AS sender_name FROM mod_chat_messages m INNER JOIN users u ON u.id = m.sender_user_id WHERE m.conversation_id = :conversation_id ORDER BY m.id DESC LIMIT 80');
        $messages->execute([':conversation_id' => $conversationId]);
        Response::json([
            'ok' => true,
            'conversation_id' => $conversationId,
            'items' => $this->attachChatReferences(array_reverse($messages->fetchAll(PDO::FETCH_ASSOC) ?: []), $session),
        ]);
    }

    public function chatChannel(int $channelId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'read');
        $groupId = (int) ($session['group_id'] ?? 0);
        $userId = (int) ($session['user_id'] ?? 0);
        $channel = $this->pdo->prepare('SELECT id FROM mod_chat_channels WHERE id = :id AND is_active = 1 AND (group_id IS NULL OR group_id = 0 OR group_id = :group_id) LIMIT 1');
        $channel->execute([':id' => $channelId, ':group_id' => $groupId]);
        if (!(int) $channel->fetchColumn()) {
            Response::forbidden('Sin acceso al canal.');
        }
        $conversation = $this->pdo->prepare("SELECT id FROM mod_chat_conversations WHERE conversation_type = 'channel' AND channel_id = :channel_id LIMIT 1");
        $conversation->execute([':channel_id' => $channelId]);
        $conversationId = (int) ($conversation->fetchColumn() ?: 0);
        if ($conversationId <= 0) {
            Response::json(['ok' => true, 'conversation_id' => null, 'items' => []]);
        }
        $messages = $this->pdo->prepare('SELECT m.id, m.message_text, m.created_at, m.sender_user_id, u.name AS sender_name FROM mod_chat_messages m INNER JOIN users u ON u.id = m.sender_user_id WHERE m.conversation_id = :conversation_id ORDER BY m.id DESC LIMIT 80');
        $messages->execute([':conversation_id' => $conversationId]);
        $items = $this->attachChatReferences(array_reverse($messages->fetchAll(PDO::FETCH_ASSOC) ?: []), $session);
        $participantSql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "INSERT OR IGNORE INTO mod_chat_participants (conversation_id, user_id, role) VALUES (:conversation_id, :user_id, 'member')"
            : "INSERT IGNORE INTO mod_chat_participants (conversation_id, user_id, role) VALUES (:conversation_id, :user_id, 'member')";
        $participant = $this->pdo->prepare($participantSql);
        $participant->execute([':conversation_id' => $conversationId, ':user_id' => $userId]);
        Response::json(['ok' => true, 'conversation_id' => $conversationId, 'items' => $items]);
    }

    public function chatDirectMessage(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'dm');
        $body = $this->jsonBody();
        $userId = (int) ($session['user_id'] ?? 0);
        $groupId = (int) ($session['group_id'] ?? 0);
        $targetUserId = (int) ($body['target_user_id'] ?? 0);
        $message = trim((string) ($body['message'] ?? ''));
        if ($userId <= 0 || $targetUserId <= 0 || $targetUserId === $userId || $message === '') {
            Response::validation('Indica un destinatario y un mensaje.');
        }

        // Los DMs móviles se limitan al mismo grupo, como el listado de contactos.
        $target = $this->pdo->prepare('SELECT id FROM users WHERE id = :id AND status = :status AND group_id = :group_id LIMIT 1');
        $target->execute([':id' => $targetUserId, ':status' => 'active', ':group_id' => $groupId]);
        if (!(int) $target->fetchColumn()) {
            Response::forbidden('No puedes iniciar una conversación con este usuario.');
        }

        $conversationId = $this->ensureChatDirectConversation($userId, $targetUserId);
        $messageId = $this->storeChatMessage($conversationId, $userId, $message, $body['references'] ?? []);
        Response::json(['ok' => true, 'conversation_id' => $conversationId, 'message' => $this->chatMessageById($messageId, $session)], 201);
    }

    public function chatChannelMessage(int $channelId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'chat', 'channels');
        $body = $this->jsonBody();
        $userId = (int) ($session['user_id'] ?? 0);
        $groupId = (int) ($session['group_id'] ?? 0);
        $message = trim((string) ($body['message'] ?? ''));
        if ($userId <= 0 || $channelId <= 0 || $message === '') {
            Response::validation('Indica un mensaje para publicar.');
        }
        $channel = $this->pdo->prepare('SELECT id FROM mod_chat_channels WHERE id = :id AND is_active = 1 AND (group_id IS NULL OR group_id = 0 OR group_id = :group_id) LIMIT 1');
        $channel->execute([':id' => $channelId, ':group_id' => $groupId]);
        if (!(int) $channel->fetchColumn()) {
            Response::forbidden('No puedes publicar en este canal.');
        }

        $conversationId = $this->ensureChatChannelConversation($channelId, $userId);
        $messageId = $this->storeChatMessage($conversationId, $userId, $message, $body['references'] ?? []);
        Response::json(['ok' => true, 'conversation_id' => $conversationId, 'message' => $this->chatMessageById($messageId, $session)], 201);
    }

    public function chatReference(string $type, int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        if ($id <= 0 || !$this->canReadChatReference($session, $type)) {
            Response::forbidden('No tienes permiso para abrir esta referencia.');
        }

        if ($type === 'budget') {
            $result = $this->commercialDocumentsService()->show('budget', $id, (int) ($session['group_id'] ?? 0));
            if (!($result['ok'] ?? false)) {
                $this->respondCommercialDocument($result);
            }
            Response::json(['ok' => true, 'data' => $result['data'] ?? []]);
        }

        if ($type === 'task') {
            $stmt = $this->pdo->prepare('SELECT id, title, description, status, priority, start_at, due_at, created_at, updated_at, created_by_user_id FROM tasks WHERE id = :id LIMIT 1');
        } elseif ($type === 'note') {
            $stmt = $this->pdo->prepare('SELECT id, title, content, category, created_at, updated_at, created_by_user_id FROM core_notes WHERE id = :id LIMIT 1');
        } elseif ($type === 'calendar_event' && $this->tableExists('core_calendar_events')) {
            $stmt = $this->pdo->prepare('SELECT id, title, description, event_type, start_at, end_at, created_at, updated_at FROM core_calendar_events WHERE id = :id LIMIT 1');
        } else {
            Response::notFound('Referencia');
        }
        $stmt->execute([':id' => $id]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$data) {
            Response::notFound('Referencia');
        }
        $userId = (int) ($session['user_id'] ?? 0);
        if ($type === 'task' && !$this->canAccessTask($userId, $id, (int) ($data['created_by_user_id'] ?? 0))) {
            Response::forbidden('No tienes permiso para abrir esta tarea.');
        }
        if ($type === 'note' && (int) ($data['created_by_user_id'] ?? 0) !== $userId) {
            Response::forbidden('No tienes permiso para abrir esta nota.');
        }
        unset($data['created_by_user_id']);
        Response::json(['ok' => true, 'data' => $data]);
    }

    public function commercialDocumentShow(string $type, int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'proposals', 'read');
        $this->respondCommercialDocument($this->commercialDocumentsService()->show($type, $id, (int) ($session['group_id'] ?? 0)));
    }

    public function commercialDocumentStore(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'proposals', 'write');
        $body = $this->jsonBody();
        $type = (string) ($body['document_type'] ?? $body['type'] ?? 'budget');
        $this->respondCommercialDocument(
            $this->commercialDocumentsService()->create($type, $body, (int) ($session['user_id'] ?? 0)),
            true,
        );
    }

    public function commercialDocumentUpdate(string $type, int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'proposals', 'write');
        $this->respondCommercialDocument(
            $this->commercialDocumentsService()->update($type, $id, $this->jsonBody(), (int) ($session['user_id'] ?? 0), (int) ($session['group_id'] ?? 0)),
        );
    }

    public function commercialDocumentSendEmail(string $type, int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'proposals', 'write');
        $this->respondCommercialDocument(
            $this->commercialDocumentsService()->sendByEmail(
                $type,
                $id,
                $this->jsonBody(),
                (int) ($session['user_id'] ?? 0),
                (int) ($session['group_id'] ?? 0),
            ),
        );
    }

    public function commercialDocumentPdf(string $type, int $id): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'proposals', 'read');
        $result = $this->commercialDocumentsService()->generatePdf($type, $id, (int) ($session['group_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            $this->respondCommercialDocument($result);
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        Response::pdf((string) ($data['contents'] ?? ''), (string) ($data['filename'] ?? 'documento.pdf'));
    }

    public function importExtractions(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'extractions', 'write');
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }

        $body = $this->jsonBody();
        $records = $body['records'] ?? null;
        if (!is_array($records) || $records === []) {
            Response::validation('Debes enviar al menos un registro para importar.');
        }

        $this->ensureExtractionTables();

        $sourceApp = trim((string) ($body['source_app'] ?? 'nexgestion_extraccion_leads'));
        $batchUid = trim((string) ($body['batch_uid'] ?? ''));
        $batchName = trim((string) ($body['batch_name'] ?? ''));
        $queryText = trim((string) ($body['query'] ?? ''));
        $staffName = trim((string) ($session['name'] ?? ($body['staff_name'] ?? '')));
        if ($batchUid === '') {
            $batchUid = sha1($sourceApp . '|' . microtime(true) . '|' . random_int(1, PHP_INT_MAX));
        }
        if ($batchName === '') {
            $batchName = 'Extracción ' . date('Y-m-d H:i:s');
        }
        if ($queryText === '') {
            $queryText = $batchName;
        }

        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        try {
            $this->pdo->beginTransaction();

            $batchLookup = $this->pdo->prepare("SELECT id FROM core_extraction_batches WHERE batch_uid = :batch_uid LIMIT 1");
            $batchLookup->execute([':batch_uid' => $batchUid]);
            $existingBatchId = (int) ($batchLookup->fetchColumn() ?: 0);

            if ($existingBatchId > 0) {
                $batchUpdate = $this->pdo->prepare("
                    UPDATE core_extraction_batches
                    SET source_app = :source_app,
                        batch_name = :batch_name,
                        query_text = :query_text,
                        total_records = :total_records,
                        created_by_staff_id = :staff_id,
                        created_by_staff_name = :staff_name,
                        status = 'received',
                        raw_payload_json = :raw_payload_json,
                        updated_at = {$this->nowExpression()}
                    WHERE id = :id
                ");
                $batchUpdate->execute([
                    ':source_app' => $sourceApp,
                    ':batch_name' => $batchName,
                    ':query_text' => $queryText,
                    ':total_records' => count($records),
                    ':staff_id' => $uid,
                    ':staff_name' => $staffName,
                    ':raw_payload_json' => json_encode($body, $jsonFlags),
                    ':id' => $existingBatchId,
                ]);
                $batchId = $existingBatchId;
            } else {
                $batchInsert = $this->pdo->prepare("
                    INSERT INTO core_extraction_batches (
                        batch_uid, source_app, batch_name, query_text, total_records,
                        created_by_staff_id, created_by_staff_name, status,
                        raw_payload_json, created_at, updated_at
                    ) VALUES (
                        :batch_uid, :source_app, :batch_name, :query_text, :total_records,
                        :staff_id, :staff_name, 'received',
                        :raw_payload_json, {$this->nowExpression()}, {$this->nowExpression()}
                    )
                ");
                $batchInsert->execute([
                    ':batch_uid' => $batchUid,
                    ':source_app' => $sourceApp,
                    ':batch_name' => $batchName,
                    ':query_text' => $queryText,
                    ':total_records' => count($records),
                    ':staff_id' => $uid,
                    ':staff_name' => $staffName,
                    ':raw_payload_json' => json_encode($body, $jsonFlags),
                ]);
                $batchId = (int) $this->pdo->lastInsertId();
            }

            $recordInsert = $this->pdo->prepare("
                INSERT INTO core_extraction_records (
                    batch_id, external_hash, business_name, address, website,
                    phone_number, reviews_count, reviews_average, place_type,
                    store_shopping, in_store_pickup, store_delivery, opens_at,
                    introduction, emails_json, image_path, source_payload_json,
                    status, created_at, updated_at
                ) VALUES (
                    :batch_id, :external_hash, :business_name, :address, :website,
                    :phone_number, :reviews_count, :reviews_average, :place_type,
                    :store_shopping, :in_store_pickup, :store_delivery, :opens_at,
                    :introduction, :emails_json, :image_path, :source_payload_json,
                    'pending_review', {$this->nowExpression()}, {$this->nowExpression()}
                )
            ");
            $recordLookup = $this->pdo->prepare("
                SELECT id FROM core_extraction_records
                WHERE batch_id = :batch_id AND external_hash = :external_hash
                LIMIT 1
            ");
            $recordUpdate = $this->pdo->prepare("
                UPDATE core_extraction_records
                SET business_name = :business_name,
                    address = :address,
                    website = :website,
                    phone_number = :phone_number,
                    reviews_count = :reviews_count,
                    reviews_average = :reviews_average,
                    place_type = :place_type,
                    store_shopping = :store_shopping,
                    in_store_pickup = :in_store_pickup,
                    store_delivery = :store_delivery,
                    opens_at = :opens_at,
                    introduction = :introduction,
                    emails_json = :emails_json,
                    image_path = :image_path,
                    source_payload_json = :source_payload_json,
                    updated_at = {$this->nowExpression()}
                WHERE id = :id
            ");

            $importedCount = 0;
            foreach ($records as $record) {
                if (!is_array($record)) {
                    continue;
                }
                $externalHash = trim((string) ($record['external_hash'] ?? ''));
                $name = trim((string) ($record['name'] ?? ''));
                $address = trim((string) ($record['address'] ?? ''));
                $website = trim((string) ($record['website'] ?? ''));
                $phone = trim((string) ($record['phone_number'] ?? ''));
                if ($externalHash === '') {
                    $externalHash = sha1(strtolower($name . '|' . $address . '|' . $website . '|' . $phone));
                }

                $emails = $record['emails'] ?? [];
                if (!is_array($emails)) {
                    $emails = array_values(array_filter(array_map('trim', explode(',', (string) $emails))));
                }

                $recordParams = [
                    ':batch_id' => $batchId,
                    ':external_hash' => $externalHash,
                    ':business_name' => $name,
                    ':address' => $address,
                    ':website' => $website,
                    ':phone_number' => $phone,
                    ':reviews_count' => (int) ($record['reviews_count'] ?? 0),
                    ':reviews_average' => (float) ($record['reviews_average'] ?? 0),
                    ':place_type' => trim((string) ($record['place_type'] ?? '')),
                    ':store_shopping' => trim((string) ($record['store_shopping'] ?? '')),
                    ':in_store_pickup' => trim((string) ($record['in_store_pickup'] ?? '')),
                    ':store_delivery' => trim((string) ($record['store_delivery'] ?? '')),
                    ':opens_at' => trim((string) ($record['opens_at'] ?? '')),
                    ':introduction' => trim((string) ($record['introduction'] ?? '')),
                    ':emails_json' => json_encode(array_values(array_unique($emails)), $jsonFlags),
                    ':image_path' => trim((string) ($record['image_path'] ?? '')),
                    ':source_payload_json' => json_encode($record, $jsonFlags),
                ];

                $recordLookup->execute([
                    ':batch_id' => $batchId,
                    ':external_hash' => $externalHash,
                ]);
                $existingRecordId = (int) ($recordLookup->fetchColumn() ?: 0);

                if ($existingRecordId > 0) {
                    $recordUpdate->execute($recordParams + [':id' => $existingRecordId]);
                } else {
                    $recordInsert->execute($recordParams);
                }
                $importedCount++;
            }

            if ($importedCount <= 0) {
                $this->pdo->rollBack();
                Response::validation('No se encontró ningún registro válido para importar.');
            }

            $batchUpdate = $this->pdo->prepare("
                UPDATE core_extraction_batches
                SET total_records = :total_records,
                    updated_at = {$this->nowExpression()}
                WHERE id = :id
            ");
            $batchUpdate->execute([
                ':total_records' => $importedCount,
                ':id' => $batchId,
            ]);

            $this->pdo->commit();

            Response::created([
                'batch_id' => $batchId,
                'batch_uid' => $batchUid,
                'batch_name' => $batchName,
                'imported_count' => $importedCount,
            ], 'Extracción recibida en el CRM');
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Response::error('No se pudo importar la extracción: ' . $e->getMessage(), 500);
        }
    }

    public function uploadExtractionImage(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'extractions', 'write');
        $uid = (int) ($session['user_id'] ?? 0);
        if ($uid <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }

        $this->ensureExtractionTables();

        $batchUid = trim((string) ($_POST['batch_uid'] ?? ''));
        $externalHash = trim((string) ($_POST['external_hash'] ?? ''));
        if ($batchUid === '' || $externalHash === '') {
            Response::validation('Debes indicar batch_uid y external_hash.');
        }
        if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
            Response::validation('Debes adjuntar una imagen.');
        }

        $upload = $_FILES['image'];
        $tmpName = (string) ($upload['tmp_name'] ?? '');
        $errorCode = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK || $tmpName === '' || !is_uploaded_file($tmpName)) {
            Response::validation('La imagen adjunta no es válida.');
        }

        $batchStmt = $this->pdo->prepare('SELECT id FROM core_extraction_batches WHERE batch_uid = :batch_uid LIMIT 1');
        $batchStmt->execute([':batch_uid' => $batchUid]);
        $batchId = (int) ($batchStmt->fetchColumn() ?: 0);
        if ($batchId <= 0) {
            Response::notFound('Lote de extracción');
        }

        $recordStmt = $this->pdo->prepare('SELECT id FROM core_extraction_records WHERE batch_id = :batch_id AND external_hash = :external_hash LIMIT 1');
        $recordStmt->execute([
            ':batch_id' => $batchId,
            ':external_hash' => $externalHash,
        ]);
        $recordId = (int) ($recordStmt->fetchColumn() ?: 0);
        if ($recordId <= 0) {
            Response::notFound('Registro de extracción');
        }

        $originalName = trim((string) ($upload['name'] ?? 'image'));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($extension, $allowed, true)) {
            $extension = 'jpg';
        }

        $rootPath = dirname(__DIR__, 2);
        $relativeDir = 'uploads/extractions/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $batchUid);
        $absoluteDir = $rootPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
            Response::error('No se pudo preparar el directorio de imágenes.', 500);
        }

        $fileName = $externalHash . '.' . $extension;
        $absolutePath = $absoluteDir . DIRECTORY_SEPARATOR . $fileName;
        $relativePath = $relativeDir . '/' . $fileName;
        if (!move_uploaded_file($tmpName, $absolutePath)) {
            Response::error('No se pudo guardar la imagen en el servidor.', 500);
        }

        $updateStmt = $this->pdo->prepare("
            UPDATE core_extraction_records
            SET image_path = :image_path,
                updated_at = {$this->nowExpression()}
            WHERE id = :id
        ");
        $updateStmt->execute([
            ':image_path' => $relativePath,
            ':id' => $recordId,
        ]);

        Response::ok([
            'batch_id' => $batchId,
            'record_id' => $recordId,
            'image_path' => $relativePath,
        ], 'Imagen de extracción subida');
    }

    private function staffCapabilities(): StaffCapabilities
    {
        return $this->capabilities ??= new StaffCapabilities($this->pdo);
    }

    private function commercialDocumentsService(): CommercialDocumentService
    {
        return new CommercialDocumentService($this->pdo);
    }

    /** @param array<int, array<string, mixed>> $items */
    private function attachChatReferences(array $items, array $session): array
    {
        if ($items === [] || !$this->tableExists('mod_chat_message_references')) {
            return $items;
        }
        $ids = array_values(array_filter(array_map(static fn(array $item): int => (int) ($item['id'] ?? 0), $items)));
        if ($ids === []) {
            return $items;
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $references = $this->pdo->prepare("SELECT message_id, entity_type, entity_id FROM mod_chat_message_references WHERE message_id IN ({$placeholders}) ORDER BY id ASC");
        $references->execute($ids);
        $byMessage = [];
        foreach ($references->fetchAll(PDO::FETCH_ASSOC) ?: [] as $reference) {
            $type = (string) $reference['entity_type'];
            if ($this->canReadChatReference($session, $type)) {
                $byMessage[(int) $reference['message_id']][] = [
                    'entity_type' => $type,
                    'entity_id' => (int) $reference['entity_id'],
                ];
            }
        }
        foreach ($items as &$item) {
            $item['references'] = $byMessage[(int) ($item['id'] ?? 0)] ?? [];
        }
        unset($item);
        return $items;
    }

    private function ensureChatDirectConversation(int $userA, int $userB): int
    {
        $a = min($userA, $userB);
        $b = max($userA, $userB);
        $existing = $this->pdo->prepare("SELECT c.id FROM mod_chat_conversations c INNER JOIN mod_chat_participants p1 ON p1.conversation_id = c.id AND p1.user_id = ? INNER JOIN mod_chat_participants p2 ON p2.conversation_id = c.id AND p2.user_id = ? WHERE c.conversation_type = 'dm' LIMIT 1");
        $existing->execute([$a, $b]);
        $conversationId = (int) ($existing->fetchColumn() ?: 0);
        if ($conversationId > 0) {
            return $conversationId;
        }
        $insert = $this->pdo->prepare("INSERT INTO mod_chat_conversations (conversation_type, created_by) VALUES ('dm', ?)");
        $insert->execute([$userA]);
        $conversationId = (int) $this->pdo->lastInsertId();
        $participant = $this->pdo->prepare("INSERT INTO mod_chat_participants (conversation_id, user_id, role) VALUES (?, ?, 'member')");
        $participant->execute([$conversationId, $a]);
        $participant->execute([$conversationId, $b]);
        return $conversationId;
    }

    private function ensureChatChannelConversation(int $channelId, int $userId): int
    {
        $existing = $this->pdo->prepare("SELECT id FROM mod_chat_conversations WHERE conversation_type = 'channel' AND channel_id = :channel_id LIMIT 1");
        $existing->execute([':channel_id' => $channelId]);
        $conversationId = (int) ($existing->fetchColumn() ?: 0);
        if ($conversationId <= 0) {
            $insert = $this->pdo->prepare("INSERT INTO mod_chat_conversations (conversation_type, channel_id, created_by) VALUES ('channel', ?, ?)");
            $insert->execute([$channelId, $userId]);
            $conversationId = (int) $this->pdo->lastInsertId();
        }
        $participantSql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "INSERT OR IGNORE INTO mod_chat_participants (conversation_id, user_id, role) VALUES (?, ?, 'member')"
            : "INSERT IGNORE INTO mod_chat_participants (conversation_id, user_id, role) VALUES (?, ?, 'member')";
        $this->pdo->prepare($participantSql)->execute([$conversationId, $userId]);
        return $conversationId;
    }

    private function storeChatMessage(int $conversationId, int $senderUserId, string $message, mixed $rawReferences): int
    {
        $insert = $this->pdo->prepare("INSERT INTO mod_chat_messages (conversation_id, sender_user_id, message_text, message_type) VALUES (?, ?, ?, 'text')");
        $insert->execute([$conversationId, $senderUserId, $message]);
        $messageId = (int) $this->pdo->lastInsertId();
        $markRead = $this->pdo->prepare('UPDATE mod_chat_participants SET last_read_message_id = :message_id WHERE conversation_id = :conversation_id AND user_id = :user_id');
        $markRead->execute([':message_id' => $messageId, ':conversation_id' => $conversationId, ':user_id' => $senderUserId]);
        $this->storeChatReferences($messageId, $rawReferences);
        return $messageId;
    }

    private function storeChatReferences(int $messageId, mixed $rawReferences): void
    {
        if (!$this->tableExists('mod_chat_message_references') || !is_array($rawReferences)) {
            return;
        }
        $allowed = ['task', 'note', 'budget', 'calendar_event'];
        $sql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT OR IGNORE INTO mod_chat_message_references (message_id, entity_type, entity_id) VALUES (?, ?, ?)'
            : 'INSERT IGNORE INTO mod_chat_message_references (message_id, entity_type, entity_id) VALUES (?, ?, ?)';
        $insert = $this->pdo->prepare($sql);
        foreach (array_slice($rawReferences, 0, 8) as $reference) {
            if (!is_array($reference)) {
                continue;
            }
            $type = strtolower(trim((string) ($reference['entity_type'] ?? '')));
            $id = (int) ($reference['entity_id'] ?? 0);
            if ($id > 0 && in_array($type, $allowed, true)) {
                $insert->execute([$messageId, $type, $id]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function chatMessageById(int $messageId, array $session): array
    {
        $message = $this->pdo->prepare('SELECT m.id, m.message_text, m.created_at, m.sender_user_id, u.name AS sender_name FROM mod_chat_messages m INNER JOIN users u ON u.id = m.sender_user_id WHERE m.id = :id LIMIT 1');
        $message->execute([':id' => $messageId]);
        return $this->attachChatReferences([$message->fetch(PDO::FETCH_ASSOC) ?: []], $session)[0] ?? [];
    }

    private function canReadChatReference(array $session, string $type): bool
    {
        $capabilities = $this->staffCapabilities()->all($session);
        return match ($type) {
            'task' => (bool) ($capabilities['tasks']['read'] ?? false),
            'note' => (bool) ($capabilities['notes']['read'] ?? false),
            'budget' => (bool) ($capabilities['proposals']['read'] ?? false),
            'calendar_event' => (bool) ($capabilities['calendar']['read'] ?? false),
            default => false,
        };
    }

    /** @param array<string, mixed> $result */
    private function respondCommercialDocument(array $result, bool $created = false): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'Documento comercial no disponible.');
            if ($status === 404) {
                Response::notFound('Documento comercial');
            }
            if ($status === 422) {
                Response::validation($message);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        Response::json([
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'OK'),
            'data' => $result['data'] ?? null,
        ], (int) ($result['status'] ?? ($created ? 201 : 200)));
    }

    /** @param array<string,mixed> $result */
    private function respondStaffCreation(array $result, string $message): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $error = (string) ($result['error'] ?? 'No se pudo crear el registro.');
            if ($status === 422) {
                Response::validation($error);
            }
            Response::error($error, $status >= 400 ? $status : 400);
        }
        Response::json([
            'ok' => true,
            'message' => $message,
            'data' => $result['data'] ?? null,
        ], 201);
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function tableExists(string $table): bool
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name');
        $stmt->execute([':name' => $table]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    private function tableHasColumn(string $table, string $column): bool
    {
        if (!$this->tableExists($table)) {
            return false;
        }
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->query("PRAGMA table_info({$table})");
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                if (strcasecmp((string) ($row['name'] ?? ''), $column) === 0) {
                    return true;
                }
            }
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column');
        $stmt->execute([':table' => $table, ':column' => $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function entityExists(string $table, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        if (!in_array($table, ['clients', 'prospects', 'tasks'], true)) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    private function respondStaffRecord(string $table, int $id, string $label): never
    {
        if ($id <= 0 || !in_array($table, ['clients', 'prospects'], true)) {
            Response::notFound($label);
        }
        $stmt = $this->pdo->prepare("SELECT * FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($record)) {
            Response::notFound($label);
        }

        foreach (array_keys($record) as $key) {
            if (preg_match('/(?:password|secret|token|api_?key|reset)/i', (string) $key) === 1) {
                unset($record[$key]);
            }
        }
        Response::json(['ok' => true, 'data' => $record]);
    }

    /** @param array<string, mixed> $session */
    private function coreChatViewer(array $session): array
    {
        $userId = (int) ($session['user_id'] ?? 0);
        if ($userId <= 0) {
            Response::unauthorized('Sesión staff inválida');
        }

        $stmt = $this->pdo->prepare('SELECT u.*, g.name AS group_name FROM users u LEFT JOIN groups g ON g.id = u.group_id WHERE u.id = :id AND u.status = :status LIMIT 1');
        $stmt->execute([':id' => $userId, ':status' => 'active']);
        $viewer = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($viewer)) {
            Response::unauthorized('Usuario staff no disponible.');
        }
        return $viewer;
    }

    private function taskScopeSql(string $taskAlias, string $creatorParameter, string $assigneeParameter): string
    {
        $scope = "{$taskAlias}.created_by_user_id = {$creatorParameter}";
        if ($this->tableExists('task_assignments')) {
            $scope .= " OR EXISTS (SELECT 1 FROM task_assignments staff_task_assignment WHERE staff_task_assignment.task_id = {$taskAlias}.id AND staff_task_assignment.user_id = {$assigneeParameter})";
        }
        return "({$scope})";
    }

    private function canAccessTask(int $userId, int $taskId, int $creatorId): bool
    {
        if ($userId <= 0 || $taskId <= 0) {
            return false;
        }
        if ($creatorId === $userId) {
            return true;
        }
        if (!$this->tableExists('task_assignments')) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT 1 FROM task_assignments WHERE task_id = :task_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([':task_id' => $taskId, ':user_id' => $userId]);
        return (bool) $stmt->fetchColumn();
    }

    private function canAccessNote(int $userId, int $noteId, int $creatorId): bool
    {
        if ($userId <= 0 || $noteId <= 0) {
            return false;
        }
        if ($creatorId === $userId) {
            return true;
        }
        if (!$this->tableExists('core_note_assignments')) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT 1 FROM core_note_assignments WHERE note_id = :note_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([':note_id' => $noteId, ':user_id' => $userId]);
        return (bool) $stmt->fetchColumn();
    }

    private function canAccessCalendarEvent(int $userId, array $event): bool
    {
        if ($userId <= 0 || !$this->tableHasColumn('core_calendar_events', 'visibility_scope')) {
            return $userId > 0;
        }
        if (strtolower(trim((string) ($event['visibility_scope'] ?? 'shared'))) !== 'private') {
            return true;
        }
        if ((int) ($event['owner_user_id'] ?? 0) === $userId) {
            return true;
        }
        if (!$this->tableExists('core_calendar_event_participants')) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT 1 FROM core_calendar_event_participants WHERE event_id = :event_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([':event_id' => (int) ($event['id'] ?? 0), ':user_id' => $userId]);
        return (bool) $stmt->fetchColumn();
    }

    private function validatedStaffMemberIds(mixed $rawIds, int $groupId): array
    {
        $values = is_array($rawIds) ? $rawIds : preg_split('/[\\s,;]+/u', trim((string) $rawIds));
        $requested = [];
        foreach ((array) $values as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $requested[$id] = $id;
            }
        }
        if ($requested === []) {
            return [];
        }
        if ($groupId <= 0) {
            Response::validation('No se pudo validar el grupo de trabajo.');
        }
        $placeholders = implode(',', array_fill(0, count($requested), '?'));
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE status = 'active' AND group_id = ? AND id IN ({$placeholders})");
        $stmt->execute([$groupId, ...array_values($requested)]);
        $valid = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if (count($valid) !== count($requested)) {
            Response::validation('Algún miembro ya no está disponible en este equipo. Actualiza la lista e inténtalo de nuevo.');
        }
        return $valid;
    }

    private function staffTaskSteps(): array
    {
        if (!$this->tableExists('task_steps')) {
            return [];
        }
        $stmt = $this->pdo->query('SELECT id, slug, name, sort_order FROM task_steps WHERE is_active = 1 ORDER BY sort_order ASC, id ASC');
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function staffTaskLabels(int $taskId): array
    {
        if ($taskId <= 0 || !$this->tableExists('task_label_assignments') || !$this->tableExists('task_labels')) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT tl.id, tl.name, tl.color FROM task_label_assignments tla INNER JOIN task_labels tl ON tl.id = tla.label_id WHERE tla.task_id = :task_id ORDER BY tl.name ASC');
        $stmt->execute([':task_id' => $taskId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function staffTaskAssignees(int $taskId): array
    {
        if ($taskId <= 0 || !$this->tableExists('task_assignments')) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT u.id, u.name, u.email FROM task_assignments ta INNER JOIN users u ON u.id = ta.user_id WHERE ta.task_id = :task_id ORDER BY u.name ASC');
        $stmt->execute([':task_id' => $taskId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function staffNoteAssignees(int $noteId): array
    {
        if ($noteId <= 0 || !$this->tableExists('core_note_assignments')) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT u.id, u.name, u.email FROM core_note_assignments na INNER JOIN users u ON u.id = na.user_id WHERE na.note_id = :note_id ORDER BY u.name ASC');
        $stmt->execute([':note_id' => $noteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function nowExpression(): string
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'CURRENT_TIMESTAMP'
            : 'NOW()';
    }

    private function ensureExtractionTables(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS core_extraction_batches (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    batch_uid TEXT UNIQUE,
                    source_app TEXT DEFAULT 'nexgestion_extraccion_leads',
                    batch_name TEXT DEFAULT '',
                    query_text TEXT DEFAULT '',
                    total_records INTEGER DEFAULT 0,
                    created_by_staff_id INTEGER DEFAULT 0,
                    created_by_staff_name TEXT DEFAULT '',
                    status TEXT DEFAULT 'received',
                    raw_payload_json TEXT DEFAULT '',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS core_extraction_records (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    batch_id INTEGER NOT NULL,
                    external_hash TEXT DEFAULT '',
                    business_name TEXT DEFAULT '',
                    address TEXT DEFAULT '',
                    website TEXT DEFAULT '',
                    phone_number TEXT DEFAULT '',
                    reviews_count INTEGER DEFAULT 0,
                    reviews_average REAL DEFAULT 0,
                    place_type TEXT DEFAULT '',
                    store_shopping TEXT DEFAULT '',
                    in_store_pickup TEXT DEFAULT '',
                    store_delivery TEXT DEFAULT '',
                    opens_at TEXT DEFAULT '',
                    introduction TEXT DEFAULT '',
                    emails_json TEXT DEFAULT '',
                    image_path TEXT DEFAULT '',
                    source_payload_json TEXT DEFAULT '',
                    status TEXT DEFAULT 'pending_review',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_extraction_batches_uid ON core_extraction_batches(batch_uid)");
            $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_extraction_records_batch ON core_extraction_records(batch_id)");
            $columns = [];
            $stmt = $this->pdo->query("PRAGMA table_info(core_extraction_records)");
            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $columnRow) {
                $columns[] = strtolower((string) ($columnRow['name'] ?? ''));
            }
            if (!in_array('qualification_status', $columns, true)) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN qualification_status TEXT DEFAULT 'pendiente'");
            }
            if (!in_array('priority_level', $columns, true)) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN priority_level TEXT DEFAULT 'media'");
            }
            if (!in_array('quick_note', $columns, true)) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN quick_note TEXT DEFAULT ''");
            }
            if (!in_array('tags_text', $columns, true)) {
                $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN tags_text TEXT DEFAULT ''");
            }
            return;
        }

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS core_extraction_batches (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                batch_uid VARCHAR(100) NOT NULL UNIQUE,
                source_app VARCHAR(120) NOT NULL DEFAULT 'nexgestion_extraccion_leads',
                batch_name VARCHAR(255) NOT NULL DEFAULT '',
                query_text VARCHAR(255) NOT NULL DEFAULT '',
                total_records INT NOT NULL DEFAULT 0,
                created_by_staff_id INT NOT NULL DEFAULT 0,
                created_by_staff_name VARCHAR(190) NOT NULL DEFAULT '',
                status VARCHAR(50) NOT NULL DEFAULT 'received',
                raw_payload_json LONGTEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS core_extraction_records (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                batch_id INT UNSIGNED NOT NULL,
                external_hash VARCHAR(100) NOT NULL DEFAULT '',
                business_name VARCHAR(255) NOT NULL DEFAULT '',
                address TEXT NULL,
                website VARCHAR(255) NOT NULL DEFAULT '',
                phone_number VARCHAR(100) NOT NULL DEFAULT '',
                reviews_count INT NOT NULL DEFAULT 0,
                reviews_average DECIMAL(6,2) NOT NULL DEFAULT 0,
                place_type VARCHAR(190) NOT NULL DEFAULT '',
                store_shopping VARCHAR(190) NOT NULL DEFAULT '',
                in_store_pickup VARCHAR(190) NOT NULL DEFAULT '',
                store_delivery VARCHAR(190) NOT NULL DEFAULT '',
                opens_at VARCHAR(190) NOT NULL DEFAULT '',
                introduction LONGTEXT NULL,
                emails_json LONGTEXT NULL,
                image_path TEXT NULL,
                source_payload_json LONGTEXT NULL,
                status VARCHAR(50) NOT NULL DEFAULT 'pending_review',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_extraction_records_batch (batch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $columns = [];
        $stmt = $this->pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'core_extraction_records'");
        $stmt->execute();
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $columnRow) {
            $columns[] = strtolower((string) ($columnRow['COLUMN_NAME'] ?? ''));
        }
        if (!in_array('qualification_status', $columns, true)) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN qualification_status VARCHAR(30) NOT NULL DEFAULT 'pendiente'");
        }
        if (!in_array('priority_level', $columns, true)) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN priority_level VARCHAR(20) NOT NULL DEFAULT 'media'");
        }
        if (!in_array('quick_note', $columns, true)) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN quick_note TEXT NULL");
        }
        if (!in_array('tags_text', $columns, true)) {
            $this->pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN tags_text TEXT NULL");
        }
    }
}
