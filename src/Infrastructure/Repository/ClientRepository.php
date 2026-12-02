<?php
declare(strict_types=1);

namespace App\Infrastructure\Repository;

use PDO;

final class ClientRepository
{
    /** @var array<string, bool> */
    private array $taskColumnCache = [];

    public function __construct(private PDO $pdo)
    {
    }

    public function findById(int $clientId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT c.* FROM clients c WHERE c.id = :client_id LIMIT 1');
        $stmt->execute([':client_id' => $clientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function fetchTaskSummary(int $clientId): array
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN LOWER(COALESCE(status, '')) IN ('completada', 'realizada') THEN 1 ELSE 0 END) AS completadas, SUM(CASE WHEN LOWER(COALESCE(status, '')) NOT IN ('completada', 'realizada') THEN 1 ELSE 0 END) AS pendientes FROM tasks WHERE client_id = :client_id");
        $stmt->execute([':client_id' => $clientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : ['total' => 0, 'completadas' => 0, 'pendientes' => 0];
    }

    public function fetchRecentTasks(int $clientId, int $limit = 12): array
    {
        $selectFields = ['id', 'title', 'description', 'status', 'priority', 'due_at', 'created_at'];
        if ($this->taskColumnExists('source_type')) {
            $selectFields[] = 'source_type';
        }
        if ($this->taskColumnExists('source_id')) {
            $selectFields[] = 'source_id';
        }
        $stmt = $this->pdo->prepare(
            'SELECT ' . implode(', ', $selectFields)
            . ' FROM tasks WHERE client_id = :client_id'
            . ' ORDER BY CASE WHEN due_at IS NULL THEN 1 ELSE 0 END ASC, due_at ASC, created_at DESC LIMIT :limit'
        );
        $stmt->bindValue(':client_id', $clientId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function countTasksForClient(int $clientId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM tasks WHERE client_id = :client_id');
        $stmt->execute([':client_id' => $clientId]);
        return max(0, (int) $stmt->fetchColumn());
    }

    public function fetchTasksPage(int $clientId, int $page = 1, int $perPage = 8): array
    {
        $selectFields = ['id', 'title', 'description', 'status', 'priority', 'due_at', 'created_at'];
        if ($this->taskColumnExists('source_type')) {
            $selectFields[] = 'source_type';
        }
        if ($this->taskColumnExists('source_id')) {
            $selectFields[] = 'source_id';
        }
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare(
            'SELECT ' . implode(', ', $selectFields)
            . ' FROM tasks WHERE client_id = :client_id'
            . ' ORDER BY CASE WHEN due_at IS NULL THEN 1 ELSE 0 END ASC, due_at ASC, created_at DESC'
            . ' LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':client_id', $clientId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchProspectConversions(int $clientId, int $limit = 10): array
    {
        $stmt = $this->pdo->prepare("SELECT id, name, source, status, converted_at, created_at FROM prospects WHERE converted_client_id = :client_id ORDER BY converted_at DESC, created_at DESC LIMIT :limit");
        $stmt->bindValue(':client_id', $clientId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchRepresentativesForCompany(int $clientId): array
    {
        $stmt = $this->pdo->prepare('SELECT p.id, p.name, p.email, p.phone FROM client_representatives cr INNER JOIN clients p ON p.id = cr.representative_client_id WHERE cr.company_client_id = :client_id ORDER BY p.name ASC');
        $stmt->execute([':client_id' => $clientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchCompaniesForRepresentative(int $clientId): array
    {
        $stmt = $this->pdo->prepare('SELECT c.id, c.name, c.email, c.phone FROM client_representatives cr INNER JOIN clients c ON c.id = cr.company_client_id WHERE cr.representative_client_id = :client_id ORDER BY c.name ASC');
        $stmt->execute([':client_id' => $clientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchClientNotes(int $clientId, int $limit = 20): array
    {
        $stmt = $this->pdo->prepare("SELECT cn.id, cn.note, cn.media_id, cn.created_at, u.name AS user_name, u.email AS user_email, u.avatar_style, u.avatar_seed FROM client_notes cn LEFT JOIN users u ON u.id = cn.user_id WHERE cn.client_id = :client_id ORDER BY cn.created_at DESC LIMIT :limit");
        $stmt->bindValue(':client_id', $clientId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchClientInteractions(int $clientId, int $limit = 25): array
    {
        $stmt = $this->pdo->prepare("SELECT ci.id, ci.interaction_type, ci.outcome, ci.summary, ci.next_step, ci.next_step_at, ci.source, ci.created_at, u.name AS user_name FROM crm_interactions ci LEFT JOIN users u ON u.id = ci.created_by_user_id WHERE ci.client_id = :client_id ORDER BY ci.created_at DESC LIMIT :limit");
        $stmt->bindValue(':client_id', $clientId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchStaffAssignments(int $clientId): array
    {
        $stmt = $this->pdo->prepare('SELECT csa.id, csa.role_label, csa.created_at, u.id AS user_id, u.name AS user_name, u.email AS user_email FROM client_staff_assignments csa INNER JOIN users u ON u.id = csa.user_id WHERE csa.client_id = :client_id ORDER BY u.name ASC');
        $stmt->execute([':client_id' => $clientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchClientTags(int $clientId): array
    {
        $stmt = $this->pdo->prepare('SELECT cta.id AS assignment_id, ct.id AS tag_id, ct.name, ct.color FROM client_tag_assignments cta INNER JOIN client_tags ct ON ct.id = cta.tag_id WHERE cta.client_id = :client_id ORDER BY ct.name ASC');
        $stmt->execute([':client_id' => $clientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchAllUsersBasic(): array
    {
        $stmt = $this->pdo->query('SELECT id, name, email FROM users ORDER BY name ASC');
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    public function fetchAllClientTags(): array
    {
        $stmt = $this->pdo->query('SELECT id, name, color FROM client_tags ORDER BY name ASC');
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    public function fetchRecentCampaigns(int $limit = 200): array
    {
        $stmt = $this->pdo->prepare('SELECT id, subject, filters, status, scheduled_at, created_at FROM email_campaigns ORDER BY created_at DESC LIMIT :limit');
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchHealthScore(int $clientId): int
    {
        $stmt = $this->pdo->prepare('SELECT score FROM client_health_snapshots WHERE client_id = :client_id ORDER BY calculated_at DESC LIMIT 1');
        $stmt->execute([':client_id' => $clientId]);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    public function countByWhere(string $whereSql, array $params): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM clients c' . $whereSql);
        foreach ($params as $key => $value) {
            $stmt->bindValue((string) $key, $value);
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public function fetchClientsBySql(string $sql, array $params, ?int $limit = null, ?int $offset = null, ?string $cursorCreatedAt = null, ?int $cursorId = null): array
    {
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue((string) $key, $value);
        }
        if ($limit !== null) {
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        }
        if ($offset !== null) {
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        }
        if ($cursorCreatedAt !== null) {
            $stmt->bindValue(':cursor_created_at', $cursorCreatedAt);
        }
        if ($cursorId !== null) {
            $stmt->bindValue(':cursor_id', $cursorId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchRepresentativesByCompanyIds(array $clientIds): array
    {
        if (empty($clientIds)) { return []; }
        $ph = $this->placeholders(count($clientIds));
        $stmt = $this->pdo->prepare("SELECT cr.company_client_id, p.id AS representative_id, p.name AS representative_name, p.client_type AS representative_client_type, p.dni AS representative_dni, p.email AS representative_email, p.phone AS representative_phone, p.address AS representative_address, p.zip_code AS representative_zip_code, p.city AS representative_city, p.province AS representative_province, p.created_at AS representative_created_at FROM client_representatives cr INNER JOIN clients p ON p.id = cr.representative_client_id WHERE cr.company_client_id IN ($ph) ORDER BY p.name ASC");
        $stmt->execute(array_values($clientIds));
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchPortalAccountsByClientIds(array $clientIds): array
    {
        if (empty($clientIds)) { return []; }
        $ph = $this->placeholders(count($clientIds));
        $stmt = $this->pdo->prepare("SELECT client_id, login_email, is_active, last_login_at FROM client_portal_accounts WHERE client_id IN ($ph)");
        $stmt->execute(array_values($clientIds));
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchTagAssignmentsByClientIds(array $clientIds): array
    {
        if (empty($clientIds)) { return []; }
        $ph = $this->placeholders(count($clientIds));
        $stmt = $this->pdo->prepare("SELECT cta.client_id, cta.id AS assignment_id, ct.id AS tag_id, ct.name AS tag_name, ct.color AS tag_color FROM client_tag_assignments cta INNER JOIN client_tags ct ON ct.id = cta.tag_id WHERE cta.client_id IN ($ph) ORDER BY ct.name ASC");
        $stmt->execute(array_values($clientIds));
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchLastInteractionsByClientIds(array $clientIds): array
    {
        if (empty($clientIds)) { return []; }
        $ph = $this->placeholders(count($clientIds));
        $stmt = $this->pdo->prepare("SELECT ci.client_id, MAX(ci.created_at) AS last_interaction_at FROM crm_interactions ci WHERE ci.client_id IN ($ph) GROUP BY ci.client_id");
        $stmt->execute(array_values($clientIds));
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchTaskAlertsByClientIds(array $clientIds): array
    {
        if (empty($clientIds)) { return []; }
        $ph = $this->placeholders(count($clientIds));
        $stmt = $this->pdo->prepare("SELECT t.client_id, COUNT(*) AS open_tasks, MIN(t.due_at) AS next_due_at FROM tasks t WHERE t.client_id IN ($ph) AND LOWER(COALESCE(t.status, '')) NOT IN ('realizada', 'completada') GROUP BY t.client_id");
        $stmt->execute(array_values($clientIds));
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchHealthByClientIds(array $clientIds): array
    {
        if (empty($clientIds)) { return []; }
        $ph = $this->placeholders(count($clientIds));
        $stmt = $this->pdo->prepare("SELECT chs.client_id, chs.score FROM client_health_snapshots chs INNER JOIN (SELECT client_id, MAX(calculated_at) AS max_calc FROM client_health_snapshots WHERE client_id IN ($ph) GROUP BY client_id) latest ON latest.client_id = chs.client_id AND latest.max_calc = chs.calculated_at");
        $stmt->execute(array_values($clientIds));
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function fetchFilterTagOptions(): array
    {
        $stmt = $this->pdo->query('SELECT ct.id, ct.name, ct.color, COUNT(cta.client_id) AS usage_total FROM client_tags ct LEFT JOIN client_tag_assignments cta ON cta.tag_id = ct.id GROUP BY ct.id, ct.name, ct.color ORDER BY ct.name ASC');
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    public function fetchRepresentativeOptions(): array
    {
        $stmt = $this->pdo->query("SELECT id, name, email FROM clients WHERE client_type = 'persona' ORDER BY name ASC");
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    public function fetchAddressSuggestions(int $limit = 150): array
    {
        $stmt = $this->pdo->prepare("SELECT address, zip_code, city, province, country, COUNT(*) AS usage_total FROM clients WHERE COALESCE(TRIM(address), '') <> '' GROUP BY address, zip_code, city, province, country ORDER BY usage_total DESC, address ASC LIMIT :limit");
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function placeholders(int $count): string
    {
        return implode(',', array_fill(0, max(1, $count), '?'));
    }

    private function taskColumnExists(string $column): bool
    {
        $column = strtolower(trim($column));
        if ($column === '') {
            return false;
        }
        if (array_key_exists($column, $this->taskColumnCache)) {
            return $this->taskColumnCache[$column];
        }

        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query('PRAGMA table_info(tasks)');
                $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                foreach ($rows as $row) {
                    $name = strtolower(trim((string) ($row['name'] ?? '')));
                    if ($name === $column) {
                        $this->taskColumnCache[$column] = true;
                        return true;
                    }
                }
                $this->taskColumnCache[$column] = false;
                return false;
            }

            $stmt = $this->pdo->prepare('SHOW COLUMNS FROM tasks LIKE :col');
            $stmt->execute([':col' => $column]);
            $exists = (bool) $stmt->fetch(PDO::FETCH_ASSOC);
            $this->taskColumnCache[$column] = $exists;
            return $exists;
        } catch (\Throwable) {
            $this->taskColumnCache[$column] = false;
            return false;
        }
    }
}
