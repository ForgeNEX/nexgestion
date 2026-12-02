<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Application\Service\CalendarService;
use App\Cache\StaleResponseCache;
use App\Modulos\GestorModulos;
use DateTimeImmutable;
use PDO;

require_once __DIR__ . '/../../src/Calendar/calendar_events.php';

class CalendarResource
{
    private ?CalendarService $service = null;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {}

    public function events(): never
    {
        Auth::requireScope($this->apiKey, 'calendar:read');

        $startRaw = trim((string) ($_GET['start'] ?? ''));
        $endRaw = trim((string) ($_GET['end'] ?? ''));
        $scope = strtolower(trim((string) ($_GET['scope'] ?? 'global')));
        $scopeId = (int) ($_GET['scope_id'] ?? 0);
        $type = strtolower(trim((string) ($_GET['type'] ?? '')));
        $limit = min(500, max(1, (int) ($_GET['limit'] ?? 200)));
        $sources = $this->parseCsvList((string) ($_GET['sources'] ?? ''));

        $rangeStart = $this->parseDate($startRaw) ?? new DateTimeImmutable('first day of this month 00:00:00');
        $rangeEnd = $this->parseDate($endRaw) ?? new DateTimeImmutable('last day of this month 23:59:59');
        if ($rangeEnd < $rangeStart) {
            Response::validation('Error de validación', [['field' => 'end', 'message' => 'La fecha final no puede ser anterior al inicio']]);
        }

        $cacheKey = $this->eventsCacheKey($rangeStart, $rangeEnd, $scope, $scopeId, $type, $limit, $sources);
        $payload = StaleResponseCache::remember(
            $cacheKey,
            10,
            60,
            function () use ($rangeStart, $rangeEnd, $scope, $scopeId, $type, $limit, $sources): array {
                $manager = null;
                try {
                    $manager = new GestorModulos($this->pdo, dirname(__DIR__, 2));
                } catch (\Throwable) {
                    $manager = null;
                }

                $events = calendar_fetch_events_canonical(
                    $this->pdo,
                    $manager,
                    $rangeStart,
                    $rangeEnd,
                    null,
                    [
                        'scope' => $scope,
                        'scope_id' => $scopeId,
                        'sources' => $sources,
                    ]
                );

                $items = [];
                foreach ($events as $event) {
                    if ($type !== '' && strtolower((string) ($event['type'] ?? '')) !== $type) {
                        continue;
                    }
                    $items[] = $this->serializeEvent($event);
                    if (count($items) >= $limit) {
                        break;
                    }
                }

                return [
                    'range' => [
                        'start' => $rangeStart->format(DATE_ATOM),
                        'end' => $rangeEnd->format(DATE_ATOM),
                    ],
                    'filters' => [
                        'scope' => $scope,
                        'scope_id' => $scopeId,
                        'type' => $type !== '' ? $type : null,
                        'sources' => $sources,
                    ],
                    'items' => $items,
                    'count' => count($items),
                ];
            }
        );

        Response::ok($payload, 'Eventos de calendario');
    }

    public function show(int $id): never
    {
        Auth::requireScope($this->apiKey, 'calendar:read');
        $result = $this->service()->fetchEventDetail($id);
        $this->respondServiceResult($result, 'Evento de calendario', true);
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'calendar:write');
        $result = $this->service()->createEvent($this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Evento de calendario', true, 201, true);
    }

    public function update(int $id): never
    {
        Auth::requireScope($this->apiKey, 'calendar:write');
        $result = $this->service()->updateEvent($id, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Evento de calendario', true, 200, true);
    }

    public function destroy(int $id): never
    {
        Auth::requireScope($this->apiKey, 'calendar:write');
        $result = $this->service()->deleteEvent($id, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Evento de calendario', true, 200, true);
    }

    public function move(int $id): never
    {
        Auth::requireScope($this->apiKey, 'calendar:write');
        $body = $this->jsonBody();
        $result = $this->service()->moveEvent($id, (string) ($body['start_at'] ?? ''));
        $this->respondServiceResult($result, 'Evento de calendario', true, 200, true);
    }

    public function resize(int $id): never
    {
        Auth::requireScope($this->apiKey, 'calendar:write');
        $body = $this->jsonBody();
        $result = $this->service()->resizeEvent(
            $id,
            (int) ($body['delta_minutes'] ?? 0),
            isset($body['start_at']) ? (string) $body['start_at'] : null,
            isset($body['end_at']) ? (string) $body['end_at'] : null
        );
        $this->respondServiceResult($result, 'Evento de calendario', true, 200, true);
    }

    public function invite(int $id): never
    {
        Auth::requireScope($this->apiKey, 'calendar:write');
        $result = $this->service()->sendEventInvitations($id, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Invitaciones de calendario', true);
    }

    public function remind(int $id): never
    {
        Auth::requireScope($this->apiKey, 'calendar:write');
        $result = $this->service()->sendEventReminder($id, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respondServiceResult($result, 'Recordatorios de calendario', true);
    }

    private function serializeEvent(array $event): array
    {
        return [
            'id' => (string) ($event['id'] ?? ''),
            'source' => (string) ($event['source'] ?? 'core'),
            'type' => (string) ($event['type'] ?? 'event'),
            'entity_type' => (string) ($event['entity_type'] ?? ''),
            'entity_id' => (int) ($event['entity_id'] ?? 0),
            'title' => (string) ($event['title'] ?? 'Evento'),
            'start_at' => ($event['start_at'] instanceof DateTimeImmutable) ? $event['start_at']->format(DATE_ATOM) : null,
            'end_at' => ($event['end_at'] instanceof DateTimeImmutable) ? $event['end_at']->format(DATE_ATOM) : null,
            'all_day' => (bool) ($event['all_day'] ?? false),
            'timezone' => (string) ($event['timezone'] ?? date_default_timezone_get()),
            'status' => (string) ($event['status'] ?? ''),
            'color' => (string) ($event['color'] ?? 'slate'),
            'icon' => (string) ($event['icon'] ?? 'fa-circle'),
            'href' => (string) ($event['href'] ?? ''),
            'context' => (string) ($event['context'] ?? 'global'),
            'context_id' => (int) ($event['context_id'] ?? 0),
            'client_id' => (int) ($event['client_id'] ?? 0),
            'prospect_id' => (int) ($event['prospect_id'] ?? 0),
            'owner_user_id' => (int) ($event['owner_user_id'] ?? 0),
            'is_draggable' => (bool) ($event['is_draggable'] ?? false),
            'is_resizable' => (bool) ($event['is_resizable'] ?? false),
            'permissions' => is_array($event['permissions'] ?? null) ? $event['permissions'] : [],
            'meta' => is_array($event['meta'] ?? null) ? $event['meta'] : [],
        ];
    }

    private function parseDate(string $raw): ?DateTimeImmutable
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseCsvList(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/u', trim($raw)) ?: [];
        $items = [];
        foreach ($parts as $part) {
            $value = strtolower(trim((string) $part));
            if ($value !== '') {
                $items[$value] = $value;
            }
        }
        return array_values($items);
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

    private function service(): CalendarService
    {
        if ($this->service === null) {
            $this->service = new CalendarService($this->pdo);
        }
        return $this->service;
    }

    private function eventsCacheKey(
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        string $scope,
        int $scopeId,
        string $type,
        int $limit,
        array $sources
    ): string {
        $version = '1';
        if (function_exists('app_cache')) {
            try {
                $version = (string) app_cache()->get('calendar:events:version', '1');
            } catch (\Throwable) {
                // Cache is an optimization only; the event query remains authoritative.
            }
        }

        $fingerprint = implode('|', [
            $version,
            $start->format(DATE_ATOM),
            $end->format(DATE_ATOM),
            $scope,
            (string) $scopeId,
            $type,
            (string) $limit,
            implode(',', $sources),
        ]);
        return 'calendar:events:' . hash('sha256', $fingerprint);
    }

    private function invalidateEventsCache(): void
    {
        if (!function_exists('app_cache')) {
            return;
        }
        try {
            app_cache()->set('calendar:events:version', bin2hex(random_bytes(8)), 86400);
        } catch (\Throwable) {
            // The short cache TTL remains a safe fallback.
        }
    }

    private function respondServiceResult(
        array $result,
        string $resource,
        bool $allowValidation,
        int $successStatus = 200,
        bool $invalidateEventsCache = false
    ): never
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

        if ($invalidateEventsCache) {
            $this->invalidateEventsCache();
        }

        if ($successStatus === 201) {
            Response::created($result['data'] ?? null, (string) ($result['message'] ?? 'OK'));
        }
        Response::ok($result['data'] ?? null, (string) ($result['message'] ?? 'OK'));
    }
}
