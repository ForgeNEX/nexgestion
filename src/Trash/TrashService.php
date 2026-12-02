<?php

declare(strict_types=1);

namespace App\Trash;

use PDO;
use Throwable;

final class TrashService
{
    private PDO $pdo;
    private string $driver;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }

    public function trash(string $entityType, int $entityId, int $actorId = 0): array
    {
        $entityType = strtolower(trim($entityType));
        $config = $this->entityConfig($entityType);
        if ($config === null || $entityId <= 0) {
            return ['ok' => false, 'error' => 'Entidad no válida para papelera.'];
        }

        try {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $ownTx = true;
            } else {
                $ownTx = false;
            }

            $row = $this->fetchRow($config['table'], $config['id_column'], $entityId);
            if (!$row) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'error' => 'El elemento no existe o ya fue eliminado.'];
            }

            $check = $this->pdo->prepare('SELECT id FROM core_trash_items WHERE entity_type = :type AND entity_id = :entity_id AND status = :status LIMIT 1');
            $check->execute([':type' => $entityType, ':entity_id' => $entityId, ':status' => 'trashed']);
            if ((int) ($check->fetchColumn() ?: 0) > 0) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'error' => 'El elemento ya está en la papelera.'];
            }

            $snapshot = [
                'entity_type' => $entityType,
                'table' => $config['table'],
                'id_column' => $config['id_column'],
                'row' => $row,
                'relations' => $this->fetchRelations($entityType, $entityId),
            ];
            $title = trim((string) ($row[$config['title_column']] ?? ''));
            if ($title === '') {
                $title = strtoupper($entityType) . ' #' . $entityId;
            }

            $insert = $this->pdo->prepare('
                INSERT INTO core_trash_items
                    (entity_type, entity_id, title, snapshot_json, deleted_by_user_id, deleted_at, status)
                VALUES
                    (:entity_type, :entity_id, :title, :snapshot_json, :deleted_by_user_id, CURRENT_TIMESTAMP, :status)
            ');
            $insert->execute([
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
                ':title' => $title,
                ':snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':deleted_by_user_id' => $actorId > 0 ? $actorId : null,
                ':status' => 'trashed',
            ]);

            $delete = $this->pdo->prepare('DELETE FROM ' . $config['table'] . ' WHERE ' . $config['id_column'] . ' = :id');
            $delete->execute([':id' => $entityId]);
            if ((int) $delete->rowCount() <= 0) {
                throw new \RuntimeException('No se pudo eliminar la entidad de origen.');
            }

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if (isset($ownTx) && $ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[trash.trash] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo enviar el elemento a la papelera.'];
        }
    }

    public function restore(int $trashId): array
    {
        if ($trashId <= 0) {
            return ['ok' => false, 'error' => 'Elemento de papelera no válido.'];
        }

        try {
            $item = $this->fetchTrashItem($trashId);
            if (!$item || (string) ($item['status'] ?? '') !== 'trashed') {
                return ['ok' => false, 'error' => 'El elemento ya no está disponible para restaurar.'];
            }

            $snapshot = json_decode((string) ($item['snapshot_json'] ?? ''), true);
            if (!is_array($snapshot) || !is_array($snapshot['row'] ?? null)) {
                return ['ok' => false, 'error' => 'Snapshot inválido para restauración.'];
            }

            $entityType = strtolower((string) ($item['entity_type'] ?? ''));
            $config = $this->entityConfig($entityType);
            if ($config === null) {
                return ['ok' => false, 'error' => 'Entidad no soportada para restauración.'];
            }

            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $ownTx = true;
            } else {
                $ownTx = false;
            }

            $row = (array) $snapshot['row'];
            $exists = $this->fetchRow($config['table'], $config['id_column'], (int) ($row[$config['id_column']] ?? 0));
            if ($exists) {
                if ($ownTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return ['ok' => false, 'error' => 'Ya existe un registro activo con ese ID.'];
            }

            $restored = $this->restoreBaseRow($config['table'], $row, $entityType);
            if (!$restored) {
                throw new \RuntimeException('No se pudo restaurar el registro principal.');
            }

            $this->restoreRelations($entityType, $snapshot['relations'] ?? []);

            $upd = $this->pdo->prepare('UPDATE core_trash_items SET status = :status, restored_at = CURRENT_TIMESTAMP WHERE id = :id');
            $upd->execute([':status' => 'restored', ':id' => $trashId]);

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if (isset($ownTx) && $ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[trash.restore] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo restaurar el elemento.'];
        }
    }

    public function purge(int $trashId): array
    {
        if ($trashId <= 0) {
            return ['ok' => false, 'error' => 'Elemento de papelera no válido.'];
        }
        try {
            $stmt = $this->pdo->prepare('UPDATE core_trash_items SET status = :status, purged_at = CURRENT_TIMESTAMP WHERE id = :id AND status = :current');
            $stmt->execute([':status' => 'purged', ':id' => $trashId, ':current' => 'trashed']);
            if ((int) $stmt->rowCount() <= 0) {
                return ['ok' => false, 'error' => 'El elemento ya no está disponible para eliminar.'];
            }
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            error_log('[trash.purge] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo eliminar el elemento para siempre.'];
        }
    }

    public function purgeAll(?string $entityType = null): array
    {
        try {
            if ($entityType !== null && $entityType !== '') {
                $stmt = $this->pdo->prepare('UPDATE core_trash_items SET status = :status, purged_at = CURRENT_TIMESTAMP WHERE status = :current AND entity_type = :entity_type');
                $stmt->execute([':status' => 'purged', ':current' => 'trashed', ':entity_type' => strtolower($entityType)]);
            } else {
                $stmt = $this->pdo->prepare('UPDATE core_trash_items SET status = :status, purged_at = CURRENT_TIMESTAMP WHERE status = :current');
                $stmt->execute([':status' => 'purged', ':current' => 'trashed']);
            }
            return ['ok' => true, 'error' => null, 'affected' => (int) $stmt->rowCount()];
        } catch (Throwable $e) {
            error_log('[trash.purge_all] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo vaciar la papelera.'];
        }
    }

    public function purgeRange(?string $entityType, ?string $fromDate, ?string $toDate): array
    {
        $entityType = $entityType !== null ? strtolower(trim($entityType)) : null;
        $fromDate = trim((string) $fromDate);
        $toDate = trim((string) $toDate);

        if ($fromDate === '' || $toDate === '') {
            return ['ok' => false, 'error' => 'Debes indicar fecha inicial y final.'];
        }

        $fromTs = strtotime($fromDate . ' 00:00:00');
        $toTs = strtotime($toDate . ' 23:59:59');
        if ($fromTs === false || $toTs === false || $fromTs > $toTs) {
            return ['ok' => false, 'error' => 'El rango de fechas no es válido.'];
        }

        try {
            $sql = 'UPDATE core_trash_items SET status = :status, purged_at = CURRENT_TIMESTAMP WHERE status = :current AND deleted_at BETWEEN :from_date AND :to_date';
            $params = [
                ':status' => 'purged',
                ':current' => 'trashed',
                ':from_date' => date('Y-m-d H:i:s', $fromTs),
                ':to_date' => date('Y-m-d H:i:s', $toTs),
            ];
            if ($entityType !== null && $entityType !== '') {
                $sql .= ' AND entity_type = :entity_type';
                $params[':entity_type'] = $entityType;
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return ['ok' => true, 'error' => null, 'affected' => (int) $stmt->rowCount()];
        } catch (Throwable $e) {
            error_log('[trash.purge_range] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo vaciar la papelera por rango.'];
        }
    }

    public function countTrashed(?string $entityType = null, ?string $fromDate = null, ?string $toDate = null): int
    {
        $sql = 'SELECT COUNT(*) FROM core_trash_items WHERE status = :status';
        $params = [':status' => 'trashed'];
        $this->appendTrashFilters($sql, $params, $entityType, $fromDate, $toDate);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    public function countEntityKinds(?string $entityType = null, ?string $fromDate = null, ?string $toDate = null): int
    {
        $sql = 'SELECT COUNT(DISTINCT entity_type) FROM core_trash_items WHERE status = :status';
        $params = [':status' => 'trashed'];
        $this->appendTrashFilters($sql, $params, $entityType, $fromDate, $toDate);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    public function listTrashed(?string $entityType = null, int $limit = 250): array
    {
        $limit = max(1, min(1000, $limit));
        $sql = 'SELECT id, entity_type, entity_id, title, deleted_at FROM core_trash_items WHERE status = :status';
        $params = [':status' => 'trashed'];
        if ($entityType !== null && $entityType !== '') {
            $sql .= ' AND entity_type = :entity_type';
            $params[':entity_type'] = strtolower(trim($entityType));
        }
        $sql .= ' ORDER BY deleted_at DESC, id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function listTrashedPage(?string $entityType = null, int $limit = 25, int $offset = 0, ?string $fromDate = null, ?string $toDate = null): array
    {
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $sql = 'SELECT id, entity_type, entity_id, title, deleted_at FROM core_trash_items WHERE status = :status';
        $params = [':status' => 'trashed'];
        $this->appendTrashFilters($sql, $params, $entityType, $fromDate, $toDate);
        $sql .= ' ORDER BY deleted_at DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function appendTrashFilters(string &$sql, array &$params, ?string $entityType, ?string $fromDate, ?string $toDate): void
    {
        $entityType = $entityType !== null ? strtolower(trim($entityType)) : null;
        if ($entityType !== null && $entityType !== '') {
            $sql .= ' AND entity_type = :entity_type';
            $params[':entity_type'] = $entityType;
        }

        $fromDate = trim((string) $fromDate);
        if ($fromDate !== '') {
            $fromTs = strtotime($fromDate . ' 00:00:00');
            if ($fromTs !== false) {
                $sql .= ' AND deleted_at >= :from_date';
                $params[':from_date'] = date('Y-m-d H:i:s', $fromTs);
            }
        }

        $toDate = trim((string) $toDate);
        if ($toDate !== '') {
            $toTs = strtotime($toDate . ' 23:59:59');
            if ($toTs !== false) {
                $sql .= ' AND deleted_at <= :to_date';
                $params[':to_date'] = date('Y-m-d H:i:s', $toTs);
            }
        }
    }

    private function entityConfig(string $entityType): ?array
    {
        $map = [
            'client' => ['table' => 'clients', 'id_column' => 'id', 'title_column' => 'name'],
            'prospect' => ['table' => 'prospects', 'id_column' => 'id', 'title_column' => 'name'],
            'task' => ['table' => 'tasks', 'id_column' => 'id', 'title_column' => 'title'],
            'note' => ['table' => 'core_notes', 'id_column' => 'id', 'title_column' => 'title'],
            'ticket' => ['table' => 'mod_tickets', 'id_column' => 'id', 'title_column' => 'subject'],
            'calendar_event' => ['table' => 'core_calendar_events', 'id_column' => 'id', 'title_column' => 'title'],
        ];
        return $map[$entityType] ?? null;
    }

    private function fetchRow(string $table, string $idColumn, int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . $table . ' WHERE ' . $idColumn . ' = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function fetchTrashItem(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM core_trash_items WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function fetchRelations(string $entityType, int $entityId): array
    {
        if ($entityType === 'calendar_event' && $this->tableExists('core_calendar_event_participants')) {
            $stmt = $this->pdo->prepare('SELECT * FROM core_calendar_event_participants WHERE event_id = :id');
            $stmt->execute([':id' => $entityId]);
            return ['core_calendar_event_participants' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []];
        }
        if ($entityType === 'ticket' && $this->tableExists('mod_ticket_messages')) {
            $stmt = $this->pdo->prepare('SELECT * FROM mod_ticket_messages WHERE ticket_id = :id');
            $stmt->execute([':id' => $entityId]);
            return ['mod_ticket_messages' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []];
        }
        return [];
    }

    private function restoreRelations(string $entityType, $relations): void
    {
        if (!is_array($relations)) {
            return;
        }
        if ($entityType === 'calendar_event') {
            $rows = is_array($relations['core_calendar_event_participants'] ?? null) ? $relations['core_calendar_event_participants'] : [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $this->insertRowIgnoringErrors('core_calendar_event_participants', $row);
            }
            return;
        }
        if ($entityType === 'ticket') {
            $rows = is_array($relations['mod_ticket_messages'] ?? null) ? $relations['mod_ticket_messages'] : [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $this->insertRowIgnoringErrors('mod_ticket_messages', $row);
            }
        }
    }

    private function restoreBaseRow(string $table, array $row, string $entityType): bool
    {
        $columns = $this->tableColumns($table);
        if (empty($columns)) {
            return false;
        }
        $payload = [];
        foreach ($row as $key => $value) {
            if (in_array((string) $key, $columns, true)) {
                $payload[(string) $key] = $value;
            }
        }
        if (empty($payload)) {
            return false;
        }

        if ($this->insertRowIgnoringErrors($table, $payload)) {
            return true;
        }

        foreach ($this->nullableRelationColumns($entityType) as $col) {
            if (array_key_exists($col, $payload)) {
                $payload[$col] = null;
            }
        }
        return $this->insertRowIgnoringErrors($table, $payload);
    }

    private function insertRowIgnoringErrors(string $table, array $row): bool
    {
        if (empty($row)) {
            return false;
        }
        $cols = array_keys($row);
        $named = array_map(static fn (string $c): string => ':' . $c, $cols);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', $named) . ')';
        try {
            $stmt = $this->pdo->prepare($sql);
            foreach ($row as $k => $v) {
                $stmt->bindValue(':' . $k, $v);
            }
            $stmt->execute();
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function nullableRelationColumns(string $entityType): array
    {
        return match ($entityType) {
            'task' => ['client_id', 'prospect_id', 'assigned_to_user_id', 'created_by_user_id', 'project_id', 'source_client_id', 'source_prospect_id'],
            'note' => ['client_id', 'prospect_id', 'task_id', 'created_by_user_id'],
            'ticket' => ['client_id', 'created_by_user_id'],
            'calendar_event' => ['client_id', 'prospect_id', 'owner_user_id'],
            'prospect' => ['client_id', 'converted_client_id'],
            'client' => ['converted_from_prospect_id'],
            default => [],
        };
    }

    private function tableExists(string $table): bool
    {
        if ($this->driver === 'sqlite') {
            $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
        $stmt->execute([':name' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function tableColumns(string $table): array
    {
        if ($this->driver === 'sqlite') {
            $stmt = $this->pdo->query('PRAGMA table_info(' . $table . ')');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            $out = [];
            foreach ($rows as $row) {
                $name = (string) ($row['name'] ?? '');
                if ($name !== '') {
                    $out[] = $name;
                }
            }
            return $out;
        }
        $stmt = $this->pdo->prepare("
            SELECT column_name
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
              AND table_name = :table
        ");
        $stmt->execute([':table' => $table]);
        return array_values(array_map(static fn ($v): string => (string) $v, $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
    }
}
