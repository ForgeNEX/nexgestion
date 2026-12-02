<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Api\Resources;

use App\Api\{Auth, Response};
use App\Modulos\ModuleApiRegistry;
use App\Webhook\CoreWebhookService;
use PDO;

class WebhooksResource
{
    public function __construct(
        private PDO   $pdo,
        private array $apiKey
    ) {}

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'webhooks:read');

        $stmt = $this->pdo->prepare("
            SELECT id, name, url, events, is_active, created_at, last_triggered_at
            FROM webhook_endpoints
            WHERE created_by = :uid
            ORDER BY created_at DESC
        ");
        $stmt->execute([':uid' => $this->apiKey['user_id']]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['events'] = json_decode((string)($row['events'] ?? '[]'), true) ?? [];
        }

        Response::collection($rows);
    }

    public function show(int $id): never
    {
        Auth::requireScope($this->apiKey, 'webhooks:read');

        $row = $this->fetchEndpoint($id);
        if (!$row) {
            Response::notFound('Webhook');
        }

        $row['events'] = json_decode((string)($row['events'] ?? '[]'), true) ?? [];
        unset($row['secret']);

        // Últimas 10 entregas
        $delivStmt = $this->pdo->prepare("
            SELECT id, event, status, response_code, attempts, created_at
            FROM webhook_deliveries
            WHERE endpoint_id = :eid
            ORDER BY created_at DESC
            LIMIT 10
        ");
        $delivStmt->execute([':eid' => $id]);
        $row['recent_deliveries'] = $delivStmt->fetchAll(PDO::FETCH_ASSOC);

        Response::ok($row);
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'webhooks:write');

        $body   = $this->jsonBody();
        $name   = trim((string)($body['name'] ?? ''));
        $url    = trim((string)($body['url']  ?? ''));
        $events = $body['events'] ?? [];

        if ($name === '') {
            Response::validation('Error de validación', [['field' => 'name', 'message' => 'El campo name es obligatorio']]);
        }
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            Response::validation('Error de validación', [['field' => 'url', 'message' => 'URL inválida']]);
        }
        if (!is_array($events) || empty($events)) {
            Response::validation('Error de validación', [['field' => 'events', 'message' => 'Debes suscribir al menos un evento']]);
        }

        $invalid = array_diff($events, $this->allowedEventNames());
        if (!empty($invalid)) {
            Response::validation('Error de validación', [['field' => 'events', 'message' => 'Eventos no válidos: ' . implode(', ', $invalid)]]);
        }

        $secret = bin2hex(random_bytes(32)); // 64-char signing secret

        $stmt = $this->pdo->prepare("
            INSERT INTO webhook_endpoints (name, url, secret, events, created_by)
            VALUES (:name, :url, :secret, :events, :uid)
        ");
        $stmt->execute([
            ':name'   => $name,
            ':url'    => $url,
            ':secret' => $secret,
            ':events' => json_encode($events),
            ':uid'    => $this->apiKey['user_id'],
        ]);
        $id  = (int) $this->pdo->lastInsertId();
        $row = $this->fetchEndpoint($id);
        $row['events'] = $events;
        $row['secret'] = $secret; // sólo se muestra en la creación

        Response::created($row, 'Webhook registrado. Guarda el secret, no se mostrará de nuevo.');
    }

    public function update(int $id): never
    {
        Auth::requireScope($this->apiKey, 'webhooks:write');

        $current = $this->fetchEndpoint($id);
        if (!$current) {
            Response::notFound('Webhook');
        }

        $body = $this->jsonBody();
        $name = trim((string) ($body['name'] ?? ($current['name'] ?? '')));
        $url = trim((string) ($body['url'] ?? ($current['url'] ?? '')));
        $events = $body['events'] ?? json_decode((string) ($current['events'] ?? '[]'), true);
        $isActive = array_key_exists('is_active', $body) ? ((int) ($body['is_active'] ?? 0) === 1 ? 1 : 0) : (int) ($current['is_active'] ?? 1);

        if ($name === '') {
            Response::validation('Error de validación', [['field' => 'name', 'message' => 'El campo name es obligatorio']]);
        }
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            Response::validation('Error de validación', [['field' => 'url', 'message' => 'URL inválida']]);
        }
        if (!is_array($events) || $events === []) {
            Response::validation('Error de validación', [['field' => 'events', 'message' => 'Debes suscribir al menos un evento']]);
        }

        $invalid = array_diff($events, $this->allowedEventNames());
        if (!empty($invalid)) {
            Response::validation('Error de validación', [['field' => 'events', 'message' => 'Eventos no válidos: ' . implode(', ', $invalid)]]);
        }

        $stmt = $this->pdo->prepare("
            UPDATE webhook_endpoints
            SET name = :name,
                url = :url,
                events = :events,
                is_active = :is_active,
                consecutive_failures = CASE WHEN :is_active = 1 THEN 0 ELSE consecutive_failures END,
                suspended_until = CASE WHEN :is_active = 1 THEN NULL ELSE suspended_until END,
                last_error = CASE WHEN :is_active = 1 THEN NULL ELSE last_error END
            WHERE id = :id AND created_by = :uid
        ");
        $stmt->execute([
            ':name' => $name,
            ':url' => $url,
            ':events' => json_encode(array_values($events), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':is_active' => $isActive,
            ':id' => $id,
            ':uid' => $this->apiKey['user_id'],
        ]);

        $row = $this->fetchEndpoint($id);
        if (!$row) {
            Response::notFound('Webhook');
        }
        $row['events'] = json_decode((string) ($row['events'] ?? '[]'), true) ?? [];
        unset($row['secret']);
        Response::ok($row, 'Webhook actualizado');
    }

    public function destroy(int $id): never
    {
        Auth::requireScope($this->apiKey, 'webhooks:write');

        $row = $this->fetchEndpoint($id);
        if (!$row) {
            Response::notFound('Webhook');
        }

        $this->pdo->prepare("DELETE FROM webhook_endpoints WHERE id = :id")->execute([':id' => $id]);

        Response::ok(null, 'Webhook eliminado');
    }

    public function test(int $id): never
    {
        Auth::requireScope($this->apiKey, 'webhooks:write');

        $row = $this->fetchEndpoint($id);
        if (!$row) {
            Response::notFound('Webhook');
        }

        $payload = [
            'message' => 'Webhook test desde CRM NEXGestión',
            'endpoint_id' => $id,
            'tested_at' => date(DATE_ATOM),
        ];

        $result = app_webhook()->deliverNow(
            (string) $row['url'],
            (string) $row['secret'],
            'test',
            $payload
        );

        Response::ok($result, $result['ok'] ? 'Test enviado correctamente' : 'Test enviado con error');
    }

    private function fetchEndpoint(int $id): array|false
    {
        $stmt = $this->pdo->prepare("
            SELECT id, name, url, secret, events, is_active, created_by, created_at, last_triggered_at,
                   consecutive_failures, suspended_until, last_error
            FROM webhook_endpoints
            WHERE id = :id AND created_by = :uid
            LIMIT 1
        ");
        $stmt->execute([':id' => $id, ':uid' => $this->apiKey['user_id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /** @return array<int, string> */
    private function allowedEventNames(): array
    {
        try {
            $moduleEvents = (new ModuleApiRegistry($this->pdo, dirname(__DIR__, 2)))->outboundWebhookEvents();
        } catch (\Throwable) {
            $moduleEvents = [];
        }
        return array_values(array_unique(array_merge(CoreWebhookService::allowedEventNames(), array_keys($moduleEvents))));
    }

    private function jsonBody(): array
    {
        $raw     = file_get_contents('php://input');
        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
