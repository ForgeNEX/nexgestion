<?php

declare(strict_types=1);

namespace App\Application\Service;

use App\Auth\TenantOwnerResolver;
use App\Modulos\GestorModulos;
use PDO;
use Throwable;

/**
 * Handles the irreversible part of a user lifecycle change.
 *
 * A user is never removed before references to that user have been moved to
 * another existing user. The operation is deliberately transactional so a
 * failed reference update leaves the original account intact.
 */
final class UserLifecycleService
{
    /**
     * Tables whose user reference is also part of a business uniqueness key.
     * Duplicate assignments are merged by keeping the destination row.
     *
     * @var array<string, array{column:string, keys:list<string>}>
     */
    private const UNIQUE_REFERENCE_KEYS = [
        'task_assignments' => ['column' => 'user_id', 'keys' => ['task_id']],
        'core_note_assignments' => ['column' => 'user_id', 'keys' => ['note_id']],
        'core_calendar_event_participants' => ['column' => 'user_id', 'keys' => ['event_id']],
        'ticket_staff_reads' => ['column' => 'user_id', 'keys' => ['ticket_id']],
        'chat_channel_members' => ['column' => 'user_id', 'keys' => ['channel_id']],
        'chat_topic_followers' => ['column' => 'user_id', 'keys' => ['topic_id']],
        'user_settings' => ['column' => 'user_id', 'keys' => ['setting_key']],
        'core_layouts' => [
            'column' => 'user_id',
            'keys' => ['scope', 'scope_entity_id', 'group_id', 'breakpoint'],
        ],
        'core_intranet_layouts' => [
            'column' => 'user_id',
            'keys' => ['scope_key', 'group_id'],
        ],
        'core_whiteboard_participants' => ['column' => 'user_id', 'keys' => ['whiteboard_id']],
        'push_subscriptions' => ['column' => 'user_id', 'keys' => ['endpoint']],
        'knowledge_book_members' => ['column' => 'user_id', 'keys' => ['book_id']],
        'knowledge_article_members' => ['column' => 'user_id', 'keys' => ['article_id']],
    ];

    /**
     * Foreign-key-free user columns used by existing core tables and newer
     * optional modules. Foreign keys are discovered separately at runtime.
     *
     * @var list<string>
     */
    private const COMMON_USER_COLUMNS = [
        'user_id',
        'created_by_user_id',
        'updated_by_user_id',
        'owner_user_id',
        'assigned_user_id',
        'assigned_to_user_id',
        'default_assigned_user_id',
        'staff_id',
        'actor_user_id',
        'deleted_by_user_id',
        'uploaded_by',
        'uploaded_by_user_id',
        'created_by',
        'updated_by',
        'requested_by_user_id',
        'resolved_by_user_id',
        'reviewed_by_user_id',
        'completed_by_user_id',
        'published_by_user_id',
        'granted_by_user_id',
        'saved_by_user_id',
        'edited_by_user_id',
        'mentioned_user_id',
        'shared_by_user_id',
        'sender_user_id',
        'sent_by_user_id',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly ?GestorModulos $moduleManager = null
    ) {
    }

    /**
     * @return array{ok:bool,error:?string,transferred_references?:int}
     */
    public function deleteAndTransfer(int $sourceUserId, int $targetUserId, int $actorUserId): array
    {
        if ($sourceUserId <= 0 || $targetUserId <= 0) {
            return ['ok' => false, 'error' => 'Usuarios de origen y destino no válidos.'];
        }
        if ($sourceUserId === $targetUserId) {
            return ['ok' => false, 'error' => 'El usuario de destino debe ser diferente.'];
        }
        if ($sourceUserId === $actorUserId) {
            return ['ok' => false, 'error' => 'No puedes eliminar tu propio usuario.'];
        }

        $transactionStarted = false;
        try {
            $this->pdo->beginTransaction();
            $transactionStarted = true;

            $source = $this->fetchUser($sourceUserId, true);
            $target = $this->fetchUser($targetUserId, true);
            if ($source === null) {
                throw new UserLifecycleException('El usuario no existe o ya fue eliminado.');
            }
            if ($target === null) {
                throw new UserLifecycleException('Selecciona un usuario existente para recibir las asignaciones.');
            }

            $primaryAdminId = TenantOwnerResolver::primaryAdminUserId($this->pdo, $this->moduleManager);
            if ($primaryAdminId > 0 && $sourceUserId === $primaryAdminId) {
                throw new UserLifecycleException('El administrador principal no se puede eliminar.');
            }

            $references = $this->discoverUserReferences();
            $this->mergeKnownDuplicates($sourceUserId, $targetUserId);
            $transferred = 0;
            foreach ($references as $reference) {
                $table = $reference['table'];
                $column = $reference['column'];
                $stmt = $this->pdo->prepare(
                    'UPDATE ' . $this->identifier($table)
                    . ' SET ' . $this->identifier($column) . ' = :target'
                    . ' WHERE ' . $this->identifier($column) . ' = :source'
                );
                $stmt->execute([':target' => $targetUserId, ':source' => $sourceUserId]);
                $transferred += max(0, $stmt->rowCount());
            }

            $delete = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
            $delete->execute([':id' => $sourceUserId]);
            if ($delete->rowCount() !== 1) {
                throw new UserLifecycleException('El usuario no existe o ya fue eliminado.');
            }

            $this->pdo->commit();

            return [
                'ok' => true,
                'error' => null,
                'transferred_references' => $transferred,
            ];
        } catch (UserLifecycleException $e) {
            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('Error al transferir y eliminar usuario: ' . $e->getMessage());
            return [
                'ok' => false,
                'error' => 'No se pudo completar la transferencia. El usuario no se ha eliminado.',
            ];
        }
    }

    /** @return array<string, mixed>|null */
    private function fetchUser(int $userId, bool $lock): ?array
    {
        $sql = 'SELECT id, group_id, created_at FROM users WHERE id = :id LIMIT 1';
        if ($lock && $this->driver() === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array{table:string,column:string}>
     */
    private function discoverUserReferences(): array
    {
        $references = [];
        $seen = [];

        foreach ($this->foreignKeyReferences() as $reference) {
            $key = $reference['table'] . '.' . $reference['column'];
            $seen[$key] = true;
            $references[] = $reference;
        }

        foreach ($this->tableNames() as $table) {
            if ($table === 'users' || str_starts_with($table, 'sqlite_')) {
                continue;
            }
            foreach ($this->columns($table) as $column) {
                if (!in_array($column, self::COMMON_USER_COLUMNS, true)) {
                    continue;
                }
                $key = $table . '.' . $column;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $references[] = ['table' => $table, 'column' => $column];
            }
        }

        return $references;
    }

    /** @return list<array{table:string,column:string}> */
    private function foreignKeyReferences(): array
    {
        $references = [];
        if ($this->driver() === 'sqlite') {
            foreach ($this->tableNames() as $table) {
                if ($table === 'users') {
                    continue;
                }
                $stmt = $this->pdo->query('PRAGMA foreign_key_list(' . $this->identifier($table) . ')');
                foreach ($stmt?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $foreignKey) {
                    if ((string) ($foreignKey['table'] ?? '') === 'users' && (string) ($foreignKey['to'] ?? '') === 'id') {
                        $column = (string) ($foreignKey['from'] ?? '');
                        if ($this->isSafeIdentifier($column)) {
                            $references[] = ['table' => $table, 'column' => $column];
                        }
                    }
                }
            }
            return $references;
        }

        $stmt = $this->pdo->query(
            "SELECT TABLE_NAME, COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND REFERENCED_TABLE_NAME = 'users'
               AND REFERENCED_COLUMN_NAME = 'id'"
        );
        foreach ($stmt?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $reference) {
            $table = (string) ($reference['TABLE_NAME'] ?? '');
            $column = (string) ($reference['COLUMN_NAME'] ?? '');
            if ($table !== 'users' && $this->isSafeIdentifier($table) && $this->isSafeIdentifier($column)) {
                $references[] = ['table' => $table, 'column' => $column];
            }
        }
        return $references;
    }

    private function mergeKnownDuplicates(int $sourceUserId, int $targetUserId): void
    {
        $operator = $this->driver() === 'mysql' ? '<=>' : 'IS';
        foreach (self::UNIQUE_REFERENCE_KEYS as $table => $definition) {
            $column = $definition['column'];
            $keys = $definition['keys'];
            if (!$this->tableExists($table) || !$this->columnExists($table, $column)) {
                continue;
            }
            $availableKeys = array_values(array_filter($keys, fn (string $key): bool => $this->columnExists($table, $key)));
            if (count($availableKeys) !== count($keys)) {
                continue;
            }

            $sourceStmt = $this->pdo->prepare(
                'SELECT ' . implode(', ', array_map([$this, 'identifier'], $availableKeys))
                . ' FROM ' . $this->identifier($table)
                . ' WHERE ' . $this->identifier($column) . ' = :source'
            );
            $sourceStmt->execute([':source' => $sourceUserId]);
            $sourceRows = $sourceStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $targetStmt = $this->pdo->prepare(
                'SELECT ' . implode(', ', array_map([$this, 'identifier'], $availableKeys))
                . ' FROM ' . $this->identifier($table)
                . ' WHERE ' . $this->identifier($column) . ' = :target'
            );
            $targetStmt->execute([':target' => $targetUserId]);
            $targetSignatures = [];
            foreach ($targetStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $targetSignatures[$this->rowSignature($row, $availableKeys)] = true;
            }

            foreach ($sourceRows as $row) {
                if (!isset($targetSignatures[$this->rowSignature($row, $availableKeys)])) {
                    continue;
                }
                $conditions = [$this->identifier($column) . ' = :source'];
                $params = [':source' => $sourceUserId];
                foreach ($availableKeys as $index => $key) {
                    $placeholder = ':key_' . $index;
                    $conditions[] = $this->identifier($key) . ' ' . $operator . ' ' . $placeholder;
                    $params[$placeholder] = $row[$key] ?? null;
                }
                $delete = $this->pdo->prepare(
                    'DELETE FROM ' . $this->identifier($table) . ' WHERE ' . implode(' AND ', $conditions)
                );
                $delete->execute($params);
            }
        }
    }

    /** @param list<string> $keys */
    private function rowSignature(array $row, array $keys): string
    {
        $values = [];
        foreach ($keys as $key) {
            $value = $row[$key] ?? null;
            $values[] = $value === null ? ['null'] : ['value', (string) $value];
        }
        return (string) json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return list<string> */
    private function tableNames(): array
    {
        if ($this->driver() === 'sqlite') {
            $stmt = $this->pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
            return array_values(array_filter(array_map('strval', $stmt?->fetchAll(PDO::FETCH_COLUMN) ?: []), [$this, 'isSafeIdentifier']));
        }
        $stmt = $this->pdo->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        return array_values(array_filter(array_map('strval', $stmt?->fetchAll(PDO::FETCH_COLUMN) ?: []), [$this, 'isSafeIdentifier']));
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        if ($this->driver() === 'sqlite') {
            $stmt = $this->pdo->query('PRAGMA table_info(' . $this->identifier($table) . ')');
            return array_values(array_filter(array_map(
                static fn (array $row): string => (string) ($row['name'] ?? ''),
                $stmt?->fetchAll(PDO::FETCH_ASSOC) ?: []
            ), [$this, 'isSafeIdentifier']));
        }
        $stmt = $this->pdo->prepare(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        $stmt->execute([':table' => $table]);
        return array_values(array_filter(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []), [$this, 'isSafeIdentifier']));
    }

    private function tableExists(string $table): bool
    {
        return in_array($table, $this->tableNames(), true);
    }

    private function columnExists(string $table, string $column): bool
    {
        return in_array($column, $this->columns($table), true);
    }

    private function driver(): string
    {
        return strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }

    private function isSafeIdentifier(string $identifier): bool
    {
        return $identifier !== '' && preg_match('/^[A-Za-z0-9_]+$/', $identifier) === 1;
    }

    private function identifier(string $identifier): string
    {
        if (!$this->isSafeIdentifier($identifier)) {
            throw new UserLifecycleException('Referencia de esquema no válida.');
        }
        return $this->driver() === 'mysql' ? '`' . $identifier . '`' : '"' . $identifier . '"';
    }
}

final class UserLifecycleException extends \RuntimeException
{
}
