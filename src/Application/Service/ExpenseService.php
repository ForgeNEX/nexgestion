<?php
declare(strict_types=1);

namespace App\Application\Service;

require_once dirname(__DIR__, 2) . '/Billing/DocumentTemplateSnapshot.php';

use DateTimeImmutable;
use PDO;
use Throwable;

final class ExpenseService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function groupIdForActor(int $actorUserId): int
    {
        if ($actorUserId <= 0) {
            return 0;
        }

        $stmt = $this->pdo->prepare('SELECT group_id FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $actorUserId]);
        return max(0, (int) $stmt->fetchColumn());
    }

    public function list(int $groupId, array $filters = []): array
    {
        if ($groupId <= 0) {
            return $this->error('No se pudo resolver el espacio de trabajo.', 403);
        }

        $page = max(1, (int) ($filters['page'] ?? 1));
        $limit = min(100, max(1, (int) ($filters['limit'] ?? 25)));
        $params = [':group_id' => $groupId];
        $where = ['e.group_id = :group_id'];
        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $where[] = '(e.title LIKE :search OR e.category LIKE :search OR e.description LIKE :search)';
            $params[':search'] = '%' . $search . '%';
        }
        foreach (['category', 'currency'] as $field) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $where[] = 'e.' . $field . ' = :' . $field;
                $params[':' . $field] = $value;
            }
        }
        foreach (['client_id', 'prospect_id'] as $field) {
            $value = max(0, (int) ($filters[$field] ?? 0));
            if ($value > 0) {
                $where[] = 'e.' . $field . ' = :' . $field;
                $params[':' . $field] = $value;
            }
        }
        $dateFrom = $this->normalizeDate((string) ($filters['date_from'] ?? ''), true);
        $dateTo = $this->normalizeDate((string) ($filters['date_to'] ?? ''), true);
        if ($dateFrom !== null) {
            $where[] = 'e.expense_date >= :date_from';
            $params[':date_from'] = $dateFrom;
        }
        if ($dateTo !== null) {
            $where[] = 'e.expense_date <= :date_to';
            $params[':date_to'] = $dateTo;
        }
        $whereSql = implode(' AND ', $where);
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM core_expenses e WHERE {$whereSql}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $this->pdo->prepare("SELECT e.*, c.name AS client_name, p.name AS prospect_name, u.name AS creator_name
            FROM core_expenses e
            LEFT JOIN clients c ON c.id = e.client_id
            LEFT JOIN prospects p ON p.id = e.prospect_id
            LEFT JOIN users u ON u.id = e.created_by_user_id
            WHERE {$whereSql}
            ORDER BY e.expense_date DESC, e.id DESC
            LIMIT :limit OFFSET :offset");
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'ok' => true,
            'status' => 200,
            'items' => array_map(fn(array $row): array => $this->decorate($row), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil(max(1, $total) / $limit)),
        ];
    }

    public function show(int $groupId, int $expenseId): array
    {
        if ($groupId <= 0 || $expenseId <= 0) {
            return $this->error('Gasto no válido.', 422);
        }
        $stmt = $this->pdo->prepare('SELECT e.*, c.name AS client_name, p.name AS prospect_name, u.name AS creator_name
            FROM core_expenses e
            LEFT JOIN clients c ON c.id = e.client_id
            LEFT JOIN prospects p ON p.id = e.prospect_id
            LEFT JOIN users u ON u.id = e.created_by_user_id
            WHERE e.id = :id AND e.group_id = :group_id LIMIT 1');
        $stmt->execute([':id' => $expenseId, ':group_id' => $groupId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return $this->error('Gasto no encontrado.', 404);
        }
        $data = $this->decorate($row);
        $data['lines'] = $this->lines($expenseId);
        return ['ok' => true, 'status' => 200, 'data' => $data];
    }

    public function create(int $groupId, array $payload, int $actorUserId): array
    {
        if ($groupId <= 0 || $actorUserId <= 0) {
            return $this->error('Sesión inválida para operar gastos.', 403);
        }
        $lines = $payload['lines'] ?? null;
        if (is_array($lines)) {
            return $this->createBatch($groupId, $payload, $actorUserId, $lines);
        }
        $prepared = $this->prepareExpense($payload, $groupId);
        if (!($prepared['ok'] ?? false)) {
            return $prepared;
        }
        try {
            $this->pdo->beginTransaction();
            $id = $this->insert($groupId, $prepared['data'], $actorUserId);
            $this->insertLine($id, 0, $prepared['data']);
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->error('No se pudo registrar el gasto.', 500);
        }
        $result = $this->show($groupId, $id);
        $result['message'] = 'Gasto registrado.';
        $result['status'] = 201;
        return $result;
    }

    public function update(int $groupId, int $expenseId, array $payload, int $actorUserId): array
    {
        if ($expenseId <= 0) {
            return $this->error('Gasto no válido.', 422);
        }
        $existing = $this->show($groupId, $expenseId);
        if (!($existing['ok'] ?? false)) {
            return $existing;
        }
        $prepared = $this->prepareExpense(array_replace((array) ($existing['data'] ?? []), $payload), $groupId);
        if (!($prepared['ok'] ?? false)) {
            return $prepared;
        }
        $data = $prepared['data'];
        $rawLines = isset($payload['lines']) && is_array($payload['lines'])
            ? $payload['lines']
            : [[
                'title' => $data['title'],
                'category' => $data['category'],
                'amount' => $data['amount'],
                'currency' => $data['currency'],
            ]];
        $preparedLines = $this->prepareLines($rawLines, $groupId);
        if (!($preparedLines['ok'] ?? false)) {
            return $preparedLines;
        }
        $data['amount'] = $preparedLines['total'];
        $data['currency'] = $preparedLines['currency'];
        try {
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('UPDATE core_expenses SET title = :title, description = :description, category = :category, tags_json = :tags_json, amount = :amount, currency = :currency, expense_date = :expense_date, client_id = :client_id, prospect_id = :prospect_id, updated_by_user_id = :actor WHERE id = :id AND group_id = :group_id');
            $stmt->execute($this->writeParams($data, $groupId, $actorUserId) + [':id' => $expenseId]);
            $this->replacePreparedLines($expenseId, $preparedLines['lines']);
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->error('No se pudo actualizar el gasto.', 500);
        }
        $result = $this->show($groupId, $expenseId);
        $result['message'] = 'Gasto actualizado.';
        return $result;
    }

    public function delete(int $groupId, int $expenseId): array
    {
        if ($groupId <= 0 || $expenseId <= 0) {
            return $this->error('Gasto no válido.', 422);
        }
        $stmt = $this->pdo->prepare('DELETE FROM core_expenses WHERE id = :id AND group_id = :group_id');
        $stmt->execute([':id' => $expenseId, ':group_id' => $groupId]);
        return $stmt->rowCount() > 0
            ? ['ok' => true, 'status' => 200, 'message' => 'Gasto eliminado.', 'data' => ['id' => $expenseId]]
            : $this->error('Gasto no encontrado.', 404);
    }

    private function createBatch(int $groupId, array $payload, int $actorUserId, array $lines): array
    {
        if ($lines === []) {
            return $this->error('Añade al menos una línea de gasto.', 422);
        }
        $shared = $payload;
        unset($shared['lines']);
        $preparedLines = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                return $this->error('Cada línea de gasto debe ser un objeto.', 422);
            }
            $prepared = $this->prepareExpense(array_replace($shared, $line), $groupId);
            if (!($prepared['ok'] ?? false)) {
                return $prepared;
            }
            $preparedLines[] = $prepared['data'];
        }
        $normalizedLines = $this->normalizePreparedLines($preparedLines);
        if (!($normalizedLines['ok'] ?? false)) {
            return $normalizedLines;
        }
        try {
            $this->pdo->beginTransaction();
            $header = $preparedLines[0];
            $header['amount'] = $normalizedLines['total'];
            $header['currency'] = $normalizedLines['currency'];
            $expenseId = $this->insert($groupId, $header, $actorUserId);
            foreach ($preparedLines as $position => $line) {
                $this->insertLine($expenseId, (int) $position, $line);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->error('No se pudieron registrar los gastos.', 500);
        }
        $result = $this->show($groupId, $expenseId);
        $result['status'] = 201;
        $result['message'] = 'Gasto registrado con ' . count($preparedLines) . ' conceptos.';
        return $result;
    }

    private function insert(int $groupId, array $data, int $actorUserId): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO core_expenses (group_id, title, description, category, tags_json, template_snapshot_json, amount, currency, expense_date, client_id, prospect_id, created_by_user_id, updated_by_user_id) VALUES (:group_id, :title, :description, :category, :tags_json, :template_snapshot_json, :amount, :currency, :expense_date, :client_id, :prospect_id, :created_by, :updated_by)');
        $stmt->execute($this->insertParams($data, $groupId, $actorUserId) + [':template_snapshot_json' => \DocumentTemplateSnapshot::freeze($this->pdo)]);
        return (int) $this->pdo->lastInsertId();
    }

    private function insertLine(int $expenseId, int $position, array $data): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO core_expense_lines (expense_id, position, title, category, amount, currency) VALUES (:expense_id, :position, :title, :category, :amount, :currency)');
        $stmt->execute([':expense_id' => $expenseId, ':position' => $position, ':title' => $data['title'], ':category' => $data['category'], ':amount' => $data['amount'], ':currency' => $data['currency']]);
    }

    private function replacePreparedLines(int $expenseId, array $lines): void
    {
        $this->pdo->prepare('DELETE FROM core_expense_lines WHERE expense_id = :expense_id')->execute([':expense_id' => $expenseId]);
        foreach ($lines as $position => $line) {
            $this->insertLine($expenseId, (int) $position, $line);
        }
    }

    private function prepareLines(array $lines, int $groupId): array
    {
        if ($lines === []) {
            return $this->error('Añade al menos una línea de gasto.', 422);
        }
        $preparedLines = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                return $this->error('Línea de gasto inválida.', 422);
            }
            $prepared = $this->prepareExpense(array_replace($line, ['expense_date' => '2000-01-01']), $groupId);
            if (!($prepared['ok'] ?? false)) {
                return $prepared;
            }
            $preparedLines[] = $prepared['data'];
        }
        return $this->normalizePreparedLines($preparedLines);
    }

    private function normalizePreparedLines(array $lines): array
    {
        if ($lines === []) {
            return $this->error('Añade al menos una línea de gasto.', 422);
        }
        $currency = (string) ($lines[0]['currency'] ?? 'EUR');
        $total = 0.0;
        foreach ($lines as $line) {
            if ((string) ($line['currency'] ?? '') !== $currency) {
                return $this->error('Todas las líneas de un gasto deben usar la misma moneda.', 422);
            }
            $total += (float) ($line['amount'] ?? 0);
        }
        return [
            'ok' => true,
            'lines' => $lines,
            'total' => round($total, 2),
            'currency' => $currency,
        ];
    }

    private function lines(int $expenseId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT id, position, title, category, amount, currency FROM core_expense_lines WHERE expense_id = :expense_id ORDER BY position, id');
            $stmt->execute([':expense_id' => $expenseId]);
            return array_map(static fn(array $line): array => ['id' => (int) $line['id'], 'position' => (int) $line['position'], 'title' => (string) $line['title'], 'category' => (string) $line['category'], 'amount' => (float) $line['amount'], 'currency' => (string) $line['currency']], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable) { return []; }
    }

    private function prepareExpense(array $payload, int $groupId): array
    {
        $title = mb_substr(trim((string) ($payload['title'] ?? '')), 0, 190);
        $category = mb_substr(trim((string) ($payload['category'] ?? 'General')), 0, 80) ?: 'General';
        $currency = strtoupper(mb_substr(trim((string) ($payload['currency'] ?? 'EUR')), 0, 12)) ?: 'EUR';
        $amount = round($this->parseAmount($payload['amount'] ?? 0), 2);
        $date = $this->normalizeDate((string) ($payload['expense_date'] ?? ''), false);
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        if ($title === '') {
            return $this->error('title es obligatorio.', 422);
        }
        if ($amount <= 0) {
            return $this->error('amount debe ser mayor que cero.', 422);
        }
        if ($date === null) {
            return $this->error('expense_date debe usar el formato YYYY-MM-DD.', 422);
        }
        if ($clientId > 0 && $prospectId > 0) {
            return $this->error('Solo puedes vincular cliente o prospecto, no ambos.', 422);
        }
        if ($clientId > 0 && !$this->entityExistsForGroup('clients', $clientId, $groupId)) {
            return $this->error('El cliente indicado no pertenece al espacio de trabajo.', 422);
        }
        if ($prospectId > 0 && !$this->entityExistsForGroup('prospects', $prospectId, $groupId)) {
            return $this->error('El prospecto indicado no pertenece al espacio de trabajo.', 422);
        }
        return ['ok' => true, 'data' => [
            'title' => $title,
            'description' => trim((string) ($payload['description'] ?? '')) ?: null,
            'category' => $category,
            'tags_json' => $this->tagsJson($payload['tags'] ?? []),
            'amount' => $amount,
            'currency' => $currency,
            'expense_date' => $date,
            'client_id' => $clientId ?: null,
            'prospect_id' => $prospectId ?: null,
        ]];
    }

    private function writeParams(array $data, int $groupId, int $actorUserId): array
    {
        return [':group_id' => $groupId, ':title' => $data['title'], ':description' => $data['description'], ':category' => $data['category'], ':tags_json' => $data['tags_json'], ':amount' => $data['amount'], ':currency' => $data['currency'], ':expense_date' => $data['expense_date'], ':client_id' => $data['client_id'], ':prospect_id' => $data['prospect_id'], ':actor' => $actorUserId];
    }

    private function insertParams(array $data, int $groupId, int $actorUserId): array
    {
        $params = $this->writeParams($data, $groupId, $actorUserId);
        unset($params[':actor']);
        $params[':created_by'] = $actorUserId;
        $params[':updated_by'] = $actorUserId;
        return $params;
    }

    private function entityExistsForGroup(string $table, int $entityId, int $groupId): bool
    {
        try {
            $stmt = $this->pdo->prepare("SELECT 1 FROM {$table} WHERE id = :id AND group_id = :group_id LIMIT 1");
            $stmt->execute([':id' => $entityId, ':group_id' => $groupId]);
            if ((bool) $stmt->fetchColumn()) {
                return true;
            }
            $scoped = $this->pdo->query("SELECT COUNT(*) FROM {$table} WHERE group_id IS NOT NULL AND group_id <> 0")?->fetchColumn();
            if ((int) $scoped > 0) {
                return false;
            }
        } catch (Throwable) {
            // Tenants con el esquema anterior a group_id: mantiene la
            // compatibilidad del flujo nativo de Gastos.
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $entityId]);
        return (bool) $stmt->fetchColumn();
    }

    private function decorate(array $row): array
    {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['group_id'] = (int) ($row['group_id'] ?? 0);
        $row['amount'] = (float) ($row['amount'] ?? 0);
        $row['client_id'] = $row['client_id'] !== null ? (int) $row['client_id'] : null;
        $row['prospect_id'] = $row['prospect_id'] !== null ? (int) $row['prospect_id'] : null;
        $tags = json_decode((string) ($row['tags_json'] ?? '[]'), true);
        $row['tags'] = is_array($tags) ? array_values(array_filter(array_map('strval', $tags))) : [];
        unset($row['tags_json']);
        return $row;
    }

    private function normalizeDate(string $value, bool $nullable): ?string
    {
        $value = trim($value);
        if ($value === '' && $nullable) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function parseAmount(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return 0.0;
        }
        $raw = preg_replace('/[^0-9,.-]+/', '', $raw) ?? '';
        $hasComma = str_contains($raw, ',');
        $hasDot = str_contains($raw, '.');
        if ($hasComma && $hasDot) {
            if (strrpos($raw, ',') > strrpos($raw, '.')) {
                $raw = str_replace('.', '', $raw);
                $raw = str_replace(',', '.', $raw);
            } else {
                $raw = str_replace(',', '', $raw);
            }
        } elseif ($hasComma) {
            $raw = str_replace(',', '.', $raw);
        }
        return is_numeric($raw) ? (float) $raw : 0.0;
    }

    private function tagsJson(mixed $raw): ?string
    {
        $values = is_array($raw) ? $raw : preg_split('/\s*,\s*/', (string) $raw);
        $tags = [];
        foreach ((array) $values as $value) {
            $tag = mb_substr(trim((string) $value), 0, 60);
            if ($tag !== '' && !in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }
        }
        return $tags === [] ? null : (string) json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function error(string $message, int $status): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $message];
    }
}
