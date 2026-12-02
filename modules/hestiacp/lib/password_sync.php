<?php
require_once __DIR__ . '/HestiaAPI.php';

if (!function_exists('hestia_sync_client_password')) {
    function hestia_sync_client_password(PDO $pdo, int $clientId, string $newPassword): array
    {
        $clientId = (int) $clientId;
        if ($clientId <= 0 || $newPassword === '') {
            return ['ok' => false, 'error' => 'Parámetros inválidos.'];
        }

        try {
            $stmt = $pdo->prepare('SELECT hestia_username FROM hestia_accounts WHERE client_id = :client_id ORDER BY id ASC');
            $stmt->execute([':client_id' => $clientId]);
            $usernames = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'No se pudo leer vinculación Hestia.'];
        }

        if (empty($usernames)) {
            return ['ok' => true, 'synced' => 0, 'failed' => 0, 'message' => 'Sin cuentas Hestia vinculadas.'];
        }

        $api = new HestiaAPI($pdo);
        if (!$api->isConfigured()) {
            return ['ok' => false, 'error' => 'Hestia no configurado.'];
        }
        if (!$api->isReachable()) {
            return ['ok' => false, 'error' => 'Hestia no accesible.'];
        }

        $synced = 0;
        $failed = 0;
        $errors = [];
        foreach ($usernames as $usernameRaw) {
            $username = trim((string) $usernameRaw);
            if ($username === '') {
                continue;
            }
            $res = $api->changeUserPassword($username, $newPassword);
            if ((bool) ($res['success'] ?? false)) {
                $synced++;
                try {
                    $up = $pdo->prepare('UPDATE hestia_accounts SET last_sync = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE client_id = :client_id AND hestia_username = :username');
                    $up->execute([':client_id' => $clientId, ':username' => $username]);
                } catch (Throwable $e) {
                    // noop
                }
            } else {
                $failed++;
                $errors[] = $username . ': ' . (string) ($res['error'] ?? 'error desconocido');
            }
        }

        if ($failed > 0) {
            return [
                'ok' => false,
                'synced' => $synced,
                'failed' => $failed,
                'error' => 'Falló sync en ' . $failed . ' cuenta(s): ' . implode(' | ', $errors),
            ];
        }

        return [
            'ok' => true,
            'synced' => $synced,
            'failed' => 0,
            'message' => 'Contraseña sincronizada en ' . $synced . ' cuenta(s) Hestia.',
        ];
    }
}
