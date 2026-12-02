<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// src/Auth/client_portal_accounts.php - utilidades de cuentas del portal cliente
function client_portal_fetch_clients(PDO $pdo, ?int $onlyClientId = null): array
{
    if ($onlyClientId !== null && $onlyClientId > 0) {
        $stmt = $pdo->prepare('
            SELECT id, name, first_name, last_name1, last_name2, email, client_type, lifecycle_stage
            FROM clients
            WHERE id = :id
              AND lifecycle_stage = :stage
              AND client_type = :client_type
            LIMIT 1
        ');
        $stmt->execute([
            ':id' => $onlyClientId,
            ':stage' => 'cliente',
            ':client_type' => 'persona',
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? [$row] : [];
    }

    $stmt = $pdo->prepare('
        SELECT id, name, first_name, last_name1, last_name2, email, client_type, lifecycle_stage
        FROM clients
        WHERE lifecycle_stage = :stage
          AND client_type = :client_type
        ORDER BY name ASC
    ');
    $stmt->execute([
        ':stage' => 'cliente',
        ':client_type' => 'persona',
    ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function client_portal_sync_accounts_from_clients(PDO $pdo, ?int $onlyClientId = null): array
{
    if ($onlyClientId !== null && $onlyClientId > 0) {
        $cleanupOne = $pdo->prepare('
            DELETE FROM client_portal_accounts
            WHERE client_id = :client_id
              AND EXISTS (
                  SELECT 1
                  FROM clients c
                  WHERE c.id = client_portal_accounts.client_id
                    AND (c.lifecycle_stage <> :stage OR c.client_type <> :client_type)
              )
        ');
        $cleanupOne->execute([
            ':client_id' => $onlyClientId,
            ':stage' => 'cliente',
            ':client_type' => 'persona',
        ]);
    } else {
        $cleanupAll = $pdo->prepare('
            DELETE FROM client_portal_accounts
            WHERE client_id IN (
                SELECT c.id
                FROM clients c
                WHERE c.lifecycle_stage <> :stage
                   OR c.client_type <> :client_type
            )
        ');
        $cleanupAll->execute([
            ':stage' => 'cliente',
            ':client_type' => 'persona',
        ]);
    }

    $clients = client_portal_fetch_clients($pdo, $onlyClientId);
    if (empty($clients)) {
        return ['created' => 0, 'updated' => 0, 'skipped' => 0];
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $hasLegacyLoginUsername = function_exists('column_exists')
        && column_exists($pdo, $driver, 'client_portal_accounts', 'login_username');
    $selectAccount = $pdo->prepare('SELECT id, login_email, is_active FROM client_portal_accounts WHERE client_id = :client_id LIMIT 1');
    $insertAccount = $pdo->prepare($hasLegacyLoginUsername ? '
        INSERT INTO client_portal_accounts (
            client_id, login_email, login_username, password_hash, is_active, created_by_user_id, created_at, updated_at
        ) VALUES (
            :client_id, :login_email, :login_username, :password_hash, 1, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
    ' : '
        INSERT INTO client_portal_accounts (
            client_id, login_email, password_hash, is_active, created_by_user_id, created_at, updated_at
        ) VALUES (
            :client_id, :login_email, :password_hash, 1, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
    ');
    $updateEmail = $pdo->prepare($hasLegacyLoginUsername ? '
        UPDATE client_portal_accounts
        SET login_email = :login_email,
            login_username = :login_username,
            is_active = 1,
            updated_at = CURRENT_TIMESTAMP
        WHERE client_id = :client_id
    ' : '
        UPDATE client_portal_accounts
        SET login_email = :login_email,
            is_active = 1,
            updated_at = CURRENT_TIMESTAMP
        WHERE client_id = :client_id
    ');

    $created = 0;
    $updated = 0;
    $skipped = 0;

    foreach ($clients as $client) {
        $clientId = (int) ($client['id'] ?? 0);
        if ($clientId <= 0) {
            $skipped++;
            continue;
        }

        $email = strtolower(trim((string) ($client['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $skipped++;
            continue;
        }
        $selectAccount->execute([':client_id' => $clientId]);
        $account = $selectAccount->fetch(PDO::FETCH_ASSOC);
        if (!$account) {
            $randomPassword = bin2hex(random_bytes(12));
            $insertParams = [
                ':client_id' => $clientId,
                ':login_email' => $email,
                ':password_hash' => password_hash($randomPassword, PASSWORD_DEFAULT),
            ];
            if ($hasLegacyLoginUsername) {
                $insertParams[':login_username'] = $email;
            }
            $insertAccount->execute($insertParams);
            $created++;
            continue;
        }

        $currentEmail = strtolower(trim((string) ($account['login_email'] ?? '')));
        if ($currentEmail !== $email || !(bool) ($account['is_active'] ?? false)) {
            $updateParams = [
                ':client_id' => $clientId,
                ':login_email' => $email,
            ];
            if ($hasLegacyLoginUsername) {
                $updateParams[':login_username'] = $email;
            }
            $updateEmail->execute($updateParams);
            $updated++;
        }
    }

    return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped];
}

function client_portal_toggle_login(PDO $pdo, int $clientId, bool $isActive): array
{
    if ($clientId <= 0) {
        return ['ok' => false, 'error' => 'Cliente inválido.'];
    }

    client_portal_sync_accounts_from_clients($pdo, $clientId);

    $stmt = $pdo->prepare('
        UPDATE client_portal_accounts
        SET is_active = :is_active,
            updated_at = CURRENT_TIMESTAMP
        WHERE client_id = :client_id
    ');
    $stmt->execute([
        ':is_active' => $isActive ? 1 : 0,
        ':client_id' => $clientId,
    ]);

    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se encontró cuenta de portal para este cliente.'];
    }

    return ['ok' => true];
}

function client_portal_set_manual_password(PDO $pdo, int $clientId, string $newPassword): array
{
    if ($clientId <= 0) {
        return ['ok' => false, 'error' => 'Cliente inválido.'];
    }
    if (mb_strlen($newPassword) < 8) {
        return ['ok' => false, 'error' => 'La contraseña debe tener al menos 8 caracteres.'];
    }

    client_portal_sync_accounts_from_clients($pdo, $clientId);

    $stmt = $pdo->prepare('
        UPDATE client_portal_accounts
        SET password_hash = :password_hash,
            updated_at = CURRENT_TIMESTAMP
        WHERE client_id = :client_id
    ');
    $stmt->execute([
        ':password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
        ':client_id' => $clientId,
    ]);

    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se encontró cuenta de portal para este cliente.'];
    }

    $hestiaWarning = '';
    $hestiaSyncFile = dirname(__DIR__, 2) . '/modules/hestiacp/lib/password_sync.php';
    if (is_file($hestiaSyncFile)) {
        require_once $hestiaSyncFile;
        if (function_exists('hestia_sync_client_password')) {
            try {
                $syncRes = hestia_sync_client_password($pdo, $clientId, $newPassword);
                if (!($syncRes['ok'] ?? false) && (int) ($syncRes['failed'] ?? 0) > 0) {
                    $hestiaWarning = (string) ($syncRes['error'] ?? 'No se pudo sincronizar la clave con Hestia.');
                }
            } catch (Throwable $e) {
                $hestiaWarning = 'No se pudo sincronizar la clave con Hestia.';
            }
        }
    }

    return ['ok' => true, 'warning' => $hestiaWarning];
}
