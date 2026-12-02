<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Booking\BookingProfileManager;
use App\Booking\BookingResourceService;
use App\Application\Service\BookingService;
use PDO;
use Throwable;

class BookingResource
{
    private ?BookingService $service = null;
    private ?BookingProfileManager $profileManager = null;
    private ?BookingResourceService $resourceService = null;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function services(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        $this->ensureTables();
        $onlyActive = filter_var($_GET['active_only'] ?? false, FILTER_VALIDATE_BOOL);
        $result = $this->service()->listServices($onlyActive);
        $this->respondServiceResult($result, 'Servicio booking', false);
    }

    public function storeService(): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $result = $this->service()->saveService(0, $this->jsonBody());
        $this->respondServiceResult($result, 'Servicio booking', true, 201);
    }

    public function updateService(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $result = $this->service()->saveService($id, $this->jsonBody());
        $this->respondServiceResult($result, 'Servicio booking', true);
    }

    public function deleteService(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $result = $this->service()->deleteService($id);
        $this->respondServiceResult($result, 'Servicio booking', true);
    }

    public function settings(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        $this->ensureTables();
        $result = $this->service()->fetchSettings();
        if ($result['ok'] ?? false) {
            $data = (array) ($result['data'] ?? []);
            $data['restaurant_turnover_minutes'] = $this->restaurantTurnoverMinutes();
            $result['data'] = $data;
        }
        $this->respondServiceResult($result, 'Ajustes booking', false);
    }

    public function profile(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        Response::ok($this->profileManager()->getProfilePayload(), 'Perfil booking');
    }

    public function capabilities(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        Response::ok($this->profileManager()->getCapabilitiesPayload(), 'Capacidades booking');
    }

    public function updateProfile(): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        try {
            $saved = $this->profileManager()->saveSettings($this->jsonBody());
            Response::ok($saved, 'Perfil booking guardado');
        } catch (\InvalidArgumentException $e) {
            Response::validation($e->getMessage(), [['field' => 'profile', 'message' => $e->getMessage()]]);
        }
    }

    public function updateSettings(): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $body = $this->jsonBody();
        $turnoverMinutes = array_key_exists('restaurant_turnover_minutes', $body) ? (int) ($body['restaurant_turnover_minutes'] ?? 15) : null;
        $result = $this->service()->updateSettings($body);
        if (($result['ok'] ?? false) && $turnoverMinutes !== null) {
            $this->saveRestaurantTurnoverMinutes($turnoverMinutes);
            $data = (array) ($result['data'] ?? []);
            $data['restaurant_turnover_minutes'] = $this->restaurantTurnoverMinutes();
            $result['data'] = $data;
        }
        $this->respondServiceResult($result, 'Ajustes booking', true);
    }

    public function appointments(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        try {
            $this->ensureTables();
            $result = $this->service()->listAppointments($_GET);
        } catch (Throwable) {
            Response::error('No se pudieron listar las citas de booking.', 500, [], 'booking_appointments_internal_error');
        }
        $this->respondServiceResult($result, 'Cita booking', false);
    }

    public function showAppointment(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        $this->ensureTables();
        $result = $this->service()->fetchAppointmentDetail($id);
        $this->respondServiceResult($result, 'Cita booking', false);
    }

    public function storeAppointment(): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $result = $this->service()->createAppointment($this->jsonBody(), false);
        $this->respondServiceResult($result, 'Cita booking', true, 201);
    }

    public function updateAppointment(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $result = $this->service()->updateAppointment($id, $this->jsonBody());
        $this->respondServiceResult($result, 'Cita booking', true);
    }

    public function deleteAppointment(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $result = $this->service()->deleteAppointment($id);
        $this->respondServiceResult($result, 'Cita booking', true);
    }

    public function updateAppointmentStatus(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $body = $this->jsonBody();
        $result = $this->service()->setAppointmentStatus($id, (string) ($body['status'] ?? ''));
        $this->respondServiceResult($result, 'Cita booking', true);
    }

    public function moveAppointment(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $body = $this->jsonBody();
        $result = $this->service()->moveAppointment($id, (string) ($body['start_at'] ?? ''));
        $this->respondServiceResult($result, 'Cita booking', true);
    }

    public function resizeAppointment(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $this->ensureTables();
        $body = $this->jsonBody();
        $result = $this->service()->resizeAppointment(
            $id,
            (int) ($body['delta_minutes'] ?? 0),
            isset($body['start_at']) ? (string) $body['start_at'] : null,
            isset($body['end_at']) ? (string) $body['end_at'] : null
        );
        $this->respondServiceResult($result, 'Cita booking', true);
    }

    public function groups(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        $profile = trim((string) ($_GET['profile'] ?? 'restaurant')) ?: 'restaurant';
        $onlyActive = filter_var($_GET['active_only'] ?? false, FILTER_VALIDATE_BOOL);
        $result = $this->resourceService()->listGroups($profile, $onlyActive);
        $this->respondServiceResult($result, 'Grupos booking', false);
    }

    public function storeGroup(): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $result = $this->resourceService()->saveGroup(0, $this->jsonBody());
        $this->respondServiceResult($result, 'Grupo booking', true, 201);
    }

    public function updateGroup(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $result = $this->resourceService()->saveGroup($id, $this->jsonBody());
        $this->respondServiceResult($result, 'Grupo booking', true);
    }

    public function deleteGroup(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $result = $this->resourceService()->deleteGroup($id);
        $this->respondServiceResult($result, 'Grupo booking', true);
    }

    public function resources(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        $profile = trim((string) ($_GET['profile'] ?? 'restaurant')) ?: 'restaurant';
        $onlyActive = filter_var($_GET['active_only'] ?? false, FILTER_VALIDATE_BOOL);
        $result = $this->resourceService()->listResources($profile, $onlyActive);
        $this->respondServiceResult($result, 'Recursos booking', false);
    }

    public function storeResource(): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $result = $this->resourceService()->saveResource(0, $this->jsonBody());
        $this->respondServiceResult($result, 'Recurso booking', true, 201);
    }

    public function updateResource(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $result = $this->resourceService()->saveResource($id, $this->jsonBody());
        $this->respondServiceResult($result, 'Recurso booking', true);
    }

    public function deleteResource(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $result = $this->resourceService()->deleteResource($id);
        $this->respondServiceResult($result, 'Recurso booking', true);
    }

    public function assignResource(int $id): never
    {
        Auth::requireScope($this->apiKey, 'booking:write');
        $body = $this->jsonBody();
        $result = $this->resourceService()->assignReservationResource($id, (int) ($body['resource_id'] ?? 0));
        $this->respondServiceResult($result, 'Asignacion booking', true);
    }

    public function diary(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        $date = trim((string) ($_GET['date'] ?? ''));
        $profile = trim((string) ($_GET['profile'] ?? 'restaurant')) ?: 'restaurant';
        $result = $this->resourceService()->fetchDiary($date, $profile);
        $this->respondServiceResult($result, 'Diario booking', false);
    }

    public function slots(): never
    {
        Auth::requireScope($this->apiKey, 'booking:read');
        $this->ensureTables();
        $date = trim((string) ($_GET['date'] ?? ''));
        $serviceId = (int) ($_GET['service_id'] ?? 0);
        $partySize = max(1, (int) ($_GET['party_size'] ?? 1));
        $preferredGroupId = max(0, (int) ($_GET['group_id'] ?? $_GET['preferred_group_id'] ?? 0));
        $result = $this->service()->availableSlots($date, $serviceId, $partySize, $preferredGroupId);
        $this->respondServiceResult($result, 'Slots booking', true);
    }

    private function ensureTables(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $sql = "SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1";
        } else {
            $sql = "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table LIMIT 1";
        }

        foreach (['mod_booking_settings', 'mod_booking_services', 'mod_booking_appointments'] as $table) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':table' => $table]);
            if (!(bool) $stmt->fetchColumn()) {
                Response::error('El módulo Booking no está instalado o activo en base de datos', 503);
            }
        }
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ($_POST ?: []);
    }

    private function service(): BookingService
    {
        if ($this->service === null) {
            $this->service = new BookingService($this->pdo);
        }
        return $this->service;
    }

    private function profileManager(): BookingProfileManager
    {
        if ($this->profileManager === null) {
            $this->profileManager = new BookingProfileManager($this->pdo);
        }
        return $this->profileManager;
    }

    private function resourceService(): BookingResourceService
    {
        if ($this->resourceService === null) {
            $this->resourceService = new BookingResourceService($this->pdo);
        }
        return $this->resourceService;
    }

    private function restaurantTurnoverMinutes(): int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
            $stmt->execute([':key' => 'booking_restaurant_turnover_minutes']);
            $raw = $stmt->fetchColumn();
            if (is_string($raw) || is_numeric($raw)) {
                return max(0, min(120, (int) $raw));
            }
        } catch (\Throwable) {
        }

        return 15;
    }

    private function saveRestaurantTurnoverMinutes(int $minutes): void
    {
        $minutes = max(0, min(120, $minutes));
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = '
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ';
        if ($driver === 'sqlite') {
            $sql = '
                INSERT INTO settings (`key`, `value`)
                VALUES (:key, :value)
                ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
            ';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':key' => 'booking_restaurant_turnover_minutes',
            ':value' => (string) $minutes,
        ]);
    }

    private function respondServiceResult(array $result, string $resource, bool $allowValidation, int $successStatus = 200): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? ($resource . ' no disponible'));
            if ($status === 404) {
                Response::notFound($resource);
            }
            if ($allowValidation && $status === 422) {
                $extra = $result['data'] ?? [];
                $errors = [['field' => '*', 'message' => $message]];
                if (is_array($extra)) {
                    foreach ($extra as $key => $value) {
                        if (is_scalar($value) && $value !== '') {
                            $errors[] = ['field' => (string) $key, 'message' => (string) $value];
                        }
                    }
                }
                Response::validation($message, $errors);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        if ($successStatus === 201) {
            Response::created($result['data'] ?? null, (string) ($result['message'] ?? 'OK'));
        }
        Response::ok($result['data'] ?? null, (string) ($result['message'] ?? 'OK'));
    }
}
