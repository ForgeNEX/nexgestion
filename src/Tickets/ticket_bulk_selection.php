<?php
declare(strict_types=1);

require_once __DIR__ . '/ticket_reads.php';

/**
 * Resuelve la selección de una acción masiva de Tickets.
 *
 * Para `page` se aceptan exclusivamente IDs explícitos. Para `filtered` se
 * reconstruye la consulta con filtros normalizados; nunca se acepta una lista
 * de IDs ilimitada generada por el navegador como sustituto de esa consulta.
 *
 * @param array<string, mixed> $payload
 * @return array{scope: 'page'|'filtered', ids: list<int>}
 */
function tickets_bulk_selection_from_payload(PDO $pdo, array $payload, int $actorUserId): array
{
    $scope = strtolower(trim((string) ($payload['scope'] ?? 'page')));
    if (!in_array($scope, ['page', 'filtered'], true)) {
        throw new InvalidArgumentException('El alcance de la acción masiva no es válido.');
    }

    if ($scope === 'page') {
        return ['scope' => 'page', 'ids' => tickets_bulk_explicit_ids($payload)];
    }

    $rawFilters = $payload['filters'] ?? null;
    if (!is_string($rawFilters) || trim($rawFilters) === '') {
        throw new InvalidArgumentException('La selección filtrada requiere sus filtros declarados.');
    }
    $filters = json_decode($rawFilters, true);
    if (!is_array($filters)) {
        throw new InvalidArgumentException('Los filtros de la selección masiva no son válidos.');
    }

    return [
        'scope' => 'filtered',
        'ids' => tickets_bulk_filtered_ids($pdo, $filters, $actorUserId),
    ];
}

/** @param array<string, mixed> $payload @return list<int> */
function tickets_bulk_explicit_ids(array $payload): array
{
    $ids = [];
    $singleId = (int) ($payload['id'] ?? 0);
    if ($singleId > 0) {
        $ids[] = $singleId;
    }
    $csvIds = trim((string) ($payload['ids'] ?? ''));
    if ($csvIds !== '') {
        foreach (explode(',', $csvIds) as $rawId) {
            $id = (int) trim($rawId);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
    }
    if (isset($payload['ids']) && is_array($payload['ids'])) {
        foreach ($payload['ids'] as $rawId) {
            $id = (int) $rawId;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
    }

    return array_values(array_unique($ids));
}

/** @param array<string, mixed> $filters @return list<int> */
function tickets_bulk_filtered_ids(PDO $pdo, array $filters, int $actorUserId): array
{
    $search = trim((string) ($filters['q'] ?? ''));
    $status = strtolower(trim((string) ($filters['status_filter'] ?? '')));
    $dateFrom = trim((string) ($filters['date_from'] ?? ''));
    $dateTo = trim((string) ($filters['date_to'] ?? ''));
    $unreadOnly = (string) ($filters['unread_only'] ?? '') === '1';
    $prospectId = max(0, (int) ($filters['prospect_id'] ?? 0));
    $clientId = max(0, (int) ($filters['client_id'] ?? 0));
    $tagIds = $filters['tag_ids'] ?? [];
    if (!is_array($tagIds)) {
        $tagIds = [$tagIds];
    }
    $tagIds = array_values(array_unique(array_filter(
        array_map(static fn(mixed $value): int => (int) $value, $tagIds),
        static fn(int $id): bool => $id > 0
    )));

    if (!in_array($status, ['', 'open', 'answered_customer', 'answered_staff', 'closed'], true)) {
        $status = '';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) !== 1) {
        $dateFrom = '';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) !== 1) {
        $dateTo = '';
    }

    $hasProspectColumn = false;
    try {
        $pdo->query('SELECT prospect_id FROM mod_tickets LIMIT 1');
        $hasProspectColumn = true;
    } catch (Throwable) {
        $hasProspectColumn = false;
    }
    $readsEnabled = $actorUserId > 0 && tickets_reads_table_exists($pdo);
    $where = [];
    $parameters = [];
    if ($search !== '') {
        $where[] = '(t.subject LIKE :q_subject OR t.guest_name LIKE :q_guest_name OR t.guest_email LIKE :q_guest_email OR t.guest_phone LIKE :q_guest_phone OR c.name LIKE :q_client_name OR c.email LIKE :q_client_email OR c.phone LIKE :q_client_phone)';
        $pattern = '%' . $search . '%';
        foreach (['subject', 'guest_name', 'guest_email', 'guest_phone', 'client_name', 'client_email', 'client_phone'] as $field) {
            $parameters[':q_' . $field] = $pattern;
        }
    }
    if ($status !== '') {
        $where[] = 't.status = :status_filter';
        $parameters[':status_filter'] = $status;
    }
    if ($dateFrom !== '') {
        $where[] = 'DATE(t.created_at) >= :date_from';
        $parameters[':date_from'] = $dateFrom;
    }
    if ($dateTo !== '') {
        $where[] = 'DATE(t.created_at) <= :date_to';
        $parameters[':date_to'] = $dateTo;
    }
    if ($unreadOnly && $readsEnabled) {
        $where[] = '(r.read_at IS NULL OR t.updated_at > r.read_at)';
    }
    if ($prospectId > 0 && $hasProspectColumn && $clientId > 0) {
        $where[] = '(t.prospect_id = :prospect_filter OR t.client_id = :client_filter)';
        $parameters[':prospect_filter'] = $prospectId;
        $parameters[':client_filter'] = $clientId;
    } elseif ($prospectId > 0 && $hasProspectColumn) {
        $where[] = 't.prospect_id = :prospect_filter';
        $parameters[':prospect_filter'] = $prospectId;
    } elseif ($clientId > 0) {
        $where[] = 't.client_id = :client_filter';
        $parameters[':client_filter'] = $clientId;
    }
    foreach ($tagIds as $index => $tagId) {
        $parameter = ':tag_filter_' . $index;
        $where[] = 'EXISTS (SELECT 1 FROM ticket_tag_assignments tag_filter_' . $index . ' WHERE tag_filter_' . $index . '.ticket_id = t.id AND tag_filter_' . $index . '.tag_id = ' . $parameter . ')';
        $parameters[$parameter] = $tagId;
    }

    $sql = 'SELECT t.id FROM mod_tickets t LEFT JOIN clients c ON t.client_id = c.id';
    if ($readsEnabled) {
        $sql .= ' LEFT JOIN ticket_staff_reads r ON r.ticket_id = t.id AND r.user_id = :read_user_id';
        $parameters[':read_user_id'] = $actorUserId;
    }
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY t.id ASC';

    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return array_values(array_unique(array_filter(
        array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: []),
        static fn(int $id): bool => $id > 0
    )));
}
