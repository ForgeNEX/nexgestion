<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Notifications;

use PDO;
use Throwable;

/**
 * Envía FCM HTTP v1 sin exponer la cuenta de servicio a clientes móviles.
 * Las credenciales viven exclusivamente en el secreto montado del tenant.
 */
final class FcmPushService
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** @var array{access_token:string,expires_at:int}|null */
    private static ?array $accessToken = null;

    public function __construct(private PDO $pdo) {}

    public function isConfigured(): bool
    {
        $credentials = $this->credentials();
        return is_array($credentials)
            && trim((string) ($credentials['project_id'] ?? '')) !== ''
            && trim((string) ($credentials['client_email'] ?? '')) !== ''
            && trim((string) ($credentials['private_key'] ?? '')) !== '';
    }

    /**
     * @return array{ok:bool,sent:int,failed:int}
     */
    public function sendToUser(int $userId, array $payload, string $audience = 'staff'): array
    {
        $devices = $this->getUserDevices($userId, $audience);
        if ($devices === [] || !$this->isConfigured()) {
            return ['ok' => true, 'sent' => 0, 'failed' => 0];
        }

        $sent = 0;
        $failed = 0;
        foreach ($devices as $device) {
            $result = $this->sendToToken((string) $device['token'], $payload);
            if ($result['ok']) {
                $sent++;
                $this->touchDevice((int) $device['id']);
                continue;
            }

            $failed++;
            if ($result['deactivate']) {
                $this->deactivateDevice((int) $device['id']);
            }
        }

        return ['ok' => $failed === 0, 'sent' => $sent, 'failed' => $failed];
    }

    /** @return array<int,array{id:int,token:string}> */
    private function getUserDevices(int $userId, string $audience): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare('SELECT id, token FROM mobile_push_devices WHERE user_id = :user_id AND audience = :audience AND is_active = 1 ORDER BY id DESC');
            $stmt->execute([':user_id' => $userId, ':audience' => $audience]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array{ok:bool,deactivate:bool} */
    private function sendToToken(string $token, array $payload): array
    {
        $credentials = $this->credentials();
        if (!is_array($credentials) || $token === '') {
            return ['ok' => false, 'deactivate' => false];
        }

        try {
            $accessToken = $this->accessToken($credentials);
            $title = trim((string) ($payload['title'] ?? 'Notificación CRM'));
            $body = trim((string) ($payload['body'] ?? ''));
            $data = [];
            foreach ((array) ($payload['data'] ?? []) as $key => $value) {
                if (is_scalar($value) && (string) $key !== '') {
                    $data[(string) $key] = (string) $value;
                }
            }
            $data['href'] = trim((string) ($payload['href'] ?? $data['href'] ?? ''));
            $data['type'] = trim((string) ($payload['type'] ?? $data['type'] ?? 'info'));

            $message = [
                'token' => $token,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => $data,
                'android' => [
                    'priority' => 'HIGH',
                    'notification' => ['channel_id' => 'crm_alerts'],
                ],
                'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
            ];
            $response = $this->httpRequest(
                'https://fcm.googleapis.com/v1/projects/' . rawurlencode((string) $credentials['project_id']) . '/messages:send',
                json_encode(['message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ['Authorization: Bearer ' . $accessToken, 'Content-Type: application/json']
            );
            if ($response['status'] >= 200 && $response['status'] < 300) {
                return ['ok' => true, 'deactivate' => false];
            }

            $reason = (string) ($response['body'] ?? '');
            $deactivate = str_contains($reason, 'UNREGISTERED') || str_contains($reason, 'registration-token-not-registered');
            $this->logFailure('FCM delivery failed', ['status' => $response['status'], 'deactivate' => $deactivate]);
            return ['ok' => false, 'deactivate' => $deactivate];
        } catch (Throwable $e) {
            $this->logFailure('FCM delivery exception', ['error' => $e->getMessage()]);
            return ['ok' => false, 'deactivate' => false];
        }
    }

    /** @param array<string,mixed> $credentials */
    private function accessToken(array $credentials): string
    {
        if (self::$accessToken !== null && self::$accessToken['expires_at'] > time() + 60) {
            return self::$accessToken['access_token'];
        }

        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']) ?: '{}');
        $claims = $this->base64Url(json_encode([
            'iss' => (string) $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_UNESCAPED_SLASHES) ?: '{}');
        $unsigned = $header . '.' . $claims;
        $signature = '';
        if (openssl_sign($unsigned, $signature, (string) $credentials['private_key'], OPENSSL_ALGO_SHA256) !== true) {
            throw new \RuntimeException('No se pudo firmar la credencial FCM.');
        }
        $assertion = $unsigned . '.' . $this->base64Url($signature);
        $response = $this->httpRequest(self::TOKEN_URL, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion,
        ]), ['Content-Type: application/x-www-form-urlencoded']);
        $body = json_decode((string) $response['body'], true);
        $token = is_array($body) ? trim((string) ($body['access_token'] ?? '')) : '';
        if ($response['status'] < 200 || $response['status'] >= 300 || $token === '') {
            throw new \RuntimeException('No se pudo obtener el token de acceso FCM.');
        }
        self::$accessToken = ['access_token' => $token, 'expires_at' => $now + max(60, (int) ($body['expires_in'] ?? 3600))];
        return $token;
    }

    /** @return array{status:int,body:string} */
    private function httpRequest(string $url, string $body, array $headers): array
    {
        $curl = curl_init($url);
        if ($curl === false) {
            throw new \RuntimeException('cURL no disponible para FCM.');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($response === false) {
            throw new \RuntimeException('FCM no respondió: ' . $error);
        }
        return ['status' => $status, 'body' => (string) $response];
    }

    /** @return array<string,mixed>|null */
    private function credentials(): ?array
    {
        $configured = trim((string) app_env('FIREBASE_SERVICE_ACCOUNT_PATH', ''));
        $paths = array_values(array_unique(array_filter([$configured, '/run/secrets/firebase-service-account.json'])));
        foreach ($paths as $path) {
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }

    private function deactivateDevice(int $id): void
    {
        $this->updateDevice($id, 'is_active = 0');
    }

    private function touchDevice(int $id): void
    {
        $this->updateDevice($id, 'last_seen_at = CURRENT_TIMESTAMP');
    }

    private function updateDevice(int $id, string $set): void
    {
        if ($id <= 0) return;
        try {
            $stmt = $this->pdo->prepare("UPDATE mobile_push_devices SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $stmt->execute([':id' => $id]);
        } catch (Throwable) {
        }
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function logFailure(string $message, array $context): void
    {
        if (function_exists('app_log')) {
            app_log()->warning($message, $context);
        }
    }
}
