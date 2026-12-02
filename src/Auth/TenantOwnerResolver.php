<?php

declare(strict_types=1);

namespace App\Auth;

use App\Modulos\GestorModulos;
use PDO;
use Throwable;

/** Resuelve el administrador principal de un tenant de forma consistente. */
final class TenantOwnerResolver
{
    public static function primaryAdminUserId(PDO $pdo, ?GestorModulos $moduleManager = null): int
    {
        try {
            $groupRows = $pdo->query('SELECT id FROM groups')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $groupIds = array_values(array_filter(array_map('intval', $groupRows), static fn (int $id): bool => $id > 0));
            if ($groupIds === []) {
                return (int) ($pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')?->fetchColumn() ?: 0);
            }

            $adminGroupIds = [];
            if ($moduleManager !== null) {
                $adminGroupIds = $moduleManager->obtenerIdsGruposAdministrativos($groupIds);
            }
            if ($adminGroupIds === []) {
                $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
                $stmt = $pdo->prepare("SELECT id FROM groups WHERE id IN ($placeholders) AND LOWER(TRIM(name)) IN ('administrador', 'admin', 'administrator')");
                $stmt->execute($groupIds);
                $adminGroupIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            }
            $adminGroupIds = array_values(array_unique(array_filter(array_map('intval', $adminGroupIds), static fn (int $id): bool => $id > 0)));
            if ($adminGroupIds === []) {
                return (int) ($pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')?->fetchColumn() ?: 0);
            }

            $placeholders = implode(',', array_fill(0, count($adminGroupIds), '?'));
            $stmt = $pdo->prepare("SELECT id FROM users WHERE group_id IN ($placeholders) ORDER BY created_at ASC, id ASC LIMIT 1");
            $stmt->execute($adminGroupIds);
            return (int) ($stmt->fetchColumn() ?: 0);
        } catch (Throwable) {
            return 0;
        }
    }
}
