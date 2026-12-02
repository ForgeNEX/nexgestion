<?php
declare(strict_types=1);

function coaching_current_user_id(): int
{
    return (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
}

function coaching_catalogs(): array
{
    return [
        'types' => [
            'personal' => ['label' => 'Personal', 'accent' => 'special'],
            'empresarial' => ['label' => 'Empresarial', 'accent' => 'info'],
            'equipo' => ['label' => 'Equipo', 'accent' => 'success'],
        ],
        'statuses' => [
            'active' => ['label' => 'Activo', 'accent' => 'success'],
            'paused' => ['label' => 'En pausa', 'accent' => 'warning'],
            'closed' => ['label' => 'Cerrado', 'accent' => 'neutral'],
        ],
        'goal_statuses' => [
            'active' => ['label' => 'En marcha', 'accent' => 'info'],
            'blocked' => ['label' => 'Bloqueado', 'accent' => 'warning'],
            'done' => ['label' => 'Conseguido', 'accent' => 'success'],
        ],
        'action_statuses' => [
            'pending' => ['label' => 'Pendiente', 'accent' => 'neutral'],
            'in_progress' => ['label' => 'En curso', 'accent' => 'info'],
            'blocked' => ['label' => 'Bloqueada', 'accent' => 'warning'],
            'completed' => ['label' => 'Completada', 'accent' => 'success'],
        ],
        'session_statuses' => [
            'scheduled' => ['label' => 'Programada', 'accent' => 'info'],
            'completed' => ['label' => 'Realizada', 'accent' => 'success'],
            'cancelled' => ['label' => 'Cancelada', 'accent' => 'neutral'],
            'rescheduled' => ['label' => 'Reprogramada', 'accent' => 'warning'],
        ],
    ];
}

function coaching_escape(string $value): string
{
    return function_exists('s') ? s($value) : htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function coaching_client_options(PDO $pdo): array
{
    try {
        $stmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 200');
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function coaching_user_options(PDO $pdo): array
{
    try {
        $stmt = $pdo->query('SELECT id, name FROM users ORDER BY name ASC LIMIT 200');
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function coaching_normalize_progress(mixed $value): int
{
    return max(0, min(100, (int) $value));
}

function coaching_format_date(?string $value): string
{
    if (!$value) {
        return 'Sin fecha';
    }
    $timestamp = strtotime($value);
    return $timestamp === false ? 'Sin fecha' : date('d/m/Y', $timestamp);
}

function coaching_format_datetime(?string $value): string
{
    if (!$value) {
        return 'Sin fecha';
    }
    $timestamp = strtotime($value);
    return $timestamp === false ? 'Sin fecha' : date('d/m/Y H:i', $timestamp);
}

function coaching_table_exists(PDO $pdo, string $table): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return false;
    }
    try {
        if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
            $stmt->execute([$table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function coaching_ensure_phase_two_schema(PDO $pdo): void
{
    static $ready = [];
    $connectionId = spl_object_id($pdo);
    if (isset($ready[$connectionId]) || coaching_table_exists($pdo, 'coaching_checkins')) {
        $ready[$connectionId] = true;
        return;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $sql = $driver === 'sqlite'
        ? "CREATE TABLE IF NOT EXISTS coaching_checkins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            engagement_id INTEGER NOT NULL,
            session_id INTEGER NULL,
            form_id INTEGER NOT NULL,
            public_link_id INTEGER NULL,
            title TEXT NOT NULL,
            checkin_type TEXT NOT NULL DEFAULT 'weekly',
            due_at TEXT NULL,
            created_by_user_id INTEGER NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (engagement_id) REFERENCES coaching_engagements(id) ON DELETE CASCADE,
            FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE SET NULL
        )"
        : "CREATE TABLE IF NOT EXISTS coaching_checkins (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            engagement_id INT UNSIGNED NOT NULL,
            session_id INT UNSIGNED NULL,
            form_id INT UNSIGNED NOT NULL,
            public_link_id INT UNSIGNED NULL,
            title VARCHAR(190) NOT NULL,
            checkin_type VARCHAR(40) NOT NULL DEFAULT 'weekly',
            due_at DATETIME NULL,
            created_by_user_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_coaching_checkins_engagement (engagement_id),
            KEY idx_coaching_checkins_form (form_id),
            CONSTRAINT fk_coaching_checkins_engagement FOREIGN KEY (engagement_id) REFERENCES coaching_engagements(id) ON DELETE CASCADE,
            CONSTRAINT fk_coaching_checkins_session FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    try {
        $pdo->exec($sql);
        if ($driver === 'sqlite') {
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_coaching_checkins_engagement ON coaching_checkins(engagement_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_coaching_checkins_form ON coaching_checkins(form_id)');
        }
        $ready[$connectionId] = true;
    } catch (Throwable $e) {
        error_log('coaching phase two schema: ' . $e->getMessage());
    }
}

function coaching_column_exists(PDO $pdo, string $table, string $column): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table . $column)) {
        return false;
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $pdo->query('PRAGMA table_info("' . str_replace('"', '""', $table) . '")');
            foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
                if ((string) ($row['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function coaching_ensure_phase_three_schema(PDO $pdo): void
{
    static $ready = [];
    $connectionId = spl_object_id($pdo);
    if (isset($ready[$connectionId])) {
        return;
    }
    coaching_ensure_phase_two_schema($pdo);
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $columnDefinitions = [
        'coaching_sessions' => [
            'agenda' => $driver === 'sqlite' ? 'TEXT NULL' : 'TEXT NULL',
            'private_notes' => 'TEXT NULL',
            'shared_summary' => 'TEXT NULL',
            'decisions' => 'TEXT NULL',
            'next_steps' => 'TEXT NULL',
            'session_rating' => $driver === 'sqlite' ? 'INTEGER NULL' : 'TINYINT UNSIGNED NULL',
            'attendance_status' => $driver === 'sqlite' ? "TEXT NOT NULL DEFAULT 'pending'" : "VARCHAR(40) NOT NULL DEFAULT 'pending'",
            'completed_at' => $driver === 'sqlite' ? 'TEXT NULL' : 'DATETIME NULL',
        ],
        'coaching_checkins' => [
            'form_version_id' => $driver === 'sqlite' ? 'INTEGER NULL' : 'INT UNSIGNED NULL',
        ],
    ];
    try {
        foreach ($columnDefinitions as $table => $columns) {
            if (!coaching_table_exists($pdo, $table)) {
                continue;
            }
            foreach ($columns as $column => $definition) {
                if (!coaching_column_exists($pdo, $table, $column)) {
                    $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
                }
            }
        }

        if (!coaching_table_exists($pdo, 'coaching_actions')) {
            $sql = $driver === 'sqlite'
                ? "CREATE TABLE IF NOT EXISTS coaching_actions (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    engagement_id INTEGER NOT NULL,
                    goal_id INTEGER NULL,
                    session_id INTEGER NULL,
                    task_id INTEGER NULL,
                    title TEXT NOT NULL,
                    description TEXT NULL,
                    status TEXT NOT NULL DEFAULT 'pending',
                    priority TEXT NOT NULL DEFAULT 'medium',
                    due_at TEXT NULL,
                    owner_user_id INTEGER NULL,
                    completed_at TEXT NULL,
                    created_by_user_id INTEGER NULL,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (engagement_id) REFERENCES coaching_engagements(id) ON DELETE CASCADE,
                    FOREIGN KEY (goal_id) REFERENCES coaching_goals(id) ON DELETE SET NULL,
                    FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE SET NULL
                )"
                : "CREATE TABLE IF NOT EXISTS coaching_actions (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    engagement_id INT UNSIGNED NOT NULL,
                    goal_id INT UNSIGNED NULL,
                    session_id INT UNSIGNED NULL,
                    task_id INT UNSIGNED NULL,
                    title VARCHAR(190) NOT NULL,
                    description TEXT NULL,
                    status VARCHAR(40) NOT NULL DEFAULT 'pending',
                    priority VARCHAR(20) NOT NULL DEFAULT 'medium',
                    due_at DATETIME NULL,
                    owner_user_id INT UNSIGNED NULL,
                    completed_at DATETIME NULL,
                    created_by_user_id INT UNSIGNED NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    CONSTRAINT fk_coaching_actions_engagement FOREIGN KEY (engagement_id) REFERENCES coaching_engagements(id) ON DELETE CASCADE,
                    CONSTRAINT fk_coaching_actions_goal FOREIGN KEY (goal_id) REFERENCES coaching_goals(id) ON DELETE SET NULL,
                    CONSTRAINT fk_coaching_actions_session FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            $pdo->exec($sql);
        }
        if ($driver === 'sqlite') {
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_coaching_actions_engagement ON coaching_actions(engagement_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_coaching_actions_goal ON coaching_actions(goal_id)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_coaching_actions_status_due ON coaching_actions(status, due_at)');
        } else {
            foreach ([
                'idx_coaching_actions_engagement' => 'engagement_id',
                'idx_coaching_actions_goal' => 'goal_id',
                'idx_coaching_actions_status_due' => 'status, due_at',
            ] as $index => $columns) {
                try {
                    $pdo->exec('CREATE INDEX ' . $index . ' ON coaching_actions (' . $columns . ')');
                } catch (Throwable) {
                    // El instalador puede haber creado ya el índice.
                }
            }
        }
        $ready[$connectionId] = true;
    } catch (Throwable $e) {
        error_log('coaching phase three schema: ' . $e->getMessage());
    }
}

function coaching_get_actions(PDO $pdo, int $engagementId): array
{
    coaching_ensure_phase_three_schema($pdo);
    if ($engagementId <= 0 || !coaching_table_exists($pdo, 'coaching_actions')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT a.*, g.title AS goal_title, s.title AS session_title, u.name AS owner_name,
                    t.status AS task_status
               FROM coaching_actions a
               LEFT JOIN coaching_goals g ON g.id = a.goal_id
               LEFT JOIN coaching_sessions s ON s.id = a.session_id
               LEFT JOIN users u ON u.id = a.owner_user_id
               LEFT JOIN tasks t ON t.id = a.task_id
              WHERE a.engagement_id = ?
              ORDER BY CASE a.status WHEN \'blocked\' THEN 0 WHEN \'pending\' THEN 1 WHEN \'in_progress\' THEN 2 ELSE 3 END,
                       CASE WHEN a.due_at IS NULL THEN 1 ELSE 0 END, a.due_at, a.id DESC'
        );
        $stmt->execute([$engagementId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function coaching_get_checkin_comparison(PDO $pdo, int $checkinId): array
{
    coaching_ensure_phase_three_schema($pdo);
    if ($checkinId <= 0 || !coaching_table_exists($pdo, 'coaching_checkins') || !coaching_table_exists($pdo, 'mod_form_submissions')) {
        return ['responses' => 0, 'baseline' => null, 'latest' => null, 'metrics' => [], 'score_delta' => null];
    }
    try {
        $checkinStmt = $pdo->prepare('SELECT public_link_id FROM coaching_checkins WHERE id = ? LIMIT 1');
        $checkinStmt->execute([$checkinId]);
        $publicLinkId = (int) ($checkinStmt->fetchColumn() ?: 0);
        if ($publicLinkId <= 0) {
            return ['responses' => 0, 'baseline' => null, 'latest' => null, 'metrics' => [], 'score_delta' => null];
        }
        $stmt = $pdo->prepare('SELECT id, form_version_id, answers_json, schema_snapshot_json, submitted_at, updated_at FROM mod_form_submissions WHERE public_link_id = ? AND deleted_at IS NULL ORDER BY COALESCE(submitted_at, updated_at) ASC, id ASC');
        $stmt->execute([$publicLinkId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$rows) {
            return ['responses' => 0, 'baseline' => null, 'latest' => null, 'metrics' => [], 'score_delta' => null];
        }
        $decode = static function (array $row): array {
            $answers = json_decode((string) ($row['answers_json'] ?? '{}'), true);
            $schema = json_decode((string) ($row['schema_snapshot_json'] ?? '[]'), true);
            $labels = [];
            foreach (is_array($schema) ? $schema : [] as $field) {
                if (is_array($field) && (string) ($field['name'] ?? '') !== '') {
                    $labels[(string) $field['name']] = (string) ($field['label'] ?? $field['name']);
                }
            }
            $values = [];
            foreach (is_array($answers) ? $answers : [] as $key => $value) {
                if (is_array($value) || !is_numeric($value)) {
                    continue;
                }
                $number = (float) $value;
                if ($number < 0 || $number > 100) {
                    continue;
                }
                $values[(string) $key] = ['label' => $labels[(string) $key] ?? (string) $key, 'value' => $number];
            }
            $score = $values ? array_sum(array_column($values, 'value')) / count($values) : null;
            return ['id' => (int) ($row['id'] ?? 0), 'form_version_id' => (int) ($row['form_version_id'] ?? 0), 'submitted_at' => (string) ($row['submitted_at'] ?? $row['updated_at'] ?? ''), 'values' => $values, 'score' => $score];
        };
        $baseline = $decode($rows[0]);
        $latest = $decode($rows[count($rows) - 1]);
        $keys = array_merge(array_keys($baseline['values']), array_keys($latest['values']));
        $keys = array_values(array_unique($keys));
        $metrics = [];
        foreach ($keys as $key) {
            if (!isset($baseline['values'][$key], $latest['values'][$key])) {
                continue;
            }
            $metrics[] = ['key' => $key, 'label' => $latest['values'][$key]['label'], 'baseline' => $baseline['values'][$key]['value'], 'latest' => $latest['values'][$key]['value'], 'delta' => $latest['values'][$key]['value'] - $baseline['values'][$key]['value']];
        }
        return ['responses' => count($rows), 'baseline' => $baseline, 'latest' => $latest, 'metrics' => $metrics, 'score_delta' => $baseline['score'] !== null && $latest['score'] !== null ? $latest['score'] - $baseline['score'] : null];
    } catch (Throwable $e) {
        return ['responses' => 0, 'baseline' => null, 'latest' => null, 'metrics' => [], 'score_delta' => null];
    }
}

function coaching_get_form_options(PDO $pdo): array
{
    if (!coaching_table_exists($pdo, 'mod_forms')) {
        return [];
    }
    try {
        require_once dirname(__DIR__, 3) . '/src/Forms/lib.php';
        return function_exists('formularios_get_forms') ? formularios_get_forms($pdo) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function coaching_get_checkins(PDO $pdo, int $engagementId): array
{
    coaching_ensure_phase_three_schema($pdo);
    if ($engagementId <= 0 || !coaching_table_exists($pdo, 'coaching_checkins')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT ch.*, f.name AS form_name, pl.token AS public_token,
                (SELECT COUNT(*) FROM mod_form_submissions sub
                 WHERE sub.public_link_id = ch.public_link_id AND sub.deleted_at IS NULL) AS response_count,
                (SELECT sub.id FROM mod_form_submissions sub
                 WHERE sub.public_link_id = ch.public_link_id AND sub.deleted_at IS NULL
                 ORDER BY COALESCE(sub.updated_at, sub.submitted_at) DESC, sub.id DESC LIMIT 1) AS latest_submission_id,
                (SELECT COALESCE(sub.submitted_at, sub.updated_at) FROM mod_form_submissions sub
                 WHERE sub.public_link_id = ch.public_link_id AND sub.deleted_at IS NULL
                 ORDER BY COALESCE(sub.updated_at, sub.submitted_at) DESC, sub.id DESC LIMIT 1) AS latest_response_at
             FROM coaching_checkins ch
             LEFT JOIN mod_forms f ON f.id = ch.form_id
             LEFT JOIN mod_form_public_links pl ON pl.id = ch.public_link_id
             WHERE ch.engagement_id = ?
             ORDER BY CASE WHEN ch.due_at IS NULL THEN 1 ELSE 0 END, ch.due_at ASC, ch.id DESC"
        );
        $stmt->execute([$engagementId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['comparison'] = coaching_get_checkin_comparison($pdo, (int) ($row['id'] ?? 0));
        }
        unset($row);
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function coaching_get_notes(PDO $pdo, int $engagementId): array
{
    if ($engagementId <= 0 || !coaching_table_exists($pdo, 'core_notes')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare("SELECT id, title, content, category, created_at, updated_at FROM core_notes WHERE source_type = 'external' AND source_module = 'coaching' AND source_ref = ? ORDER BY COALESCE(updated_at, created_at) DESC, id DESC LIMIT 20");
        $stmt->execute(['engagement:' . $engagementId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function coaching_get_media(PDO $pdo, int $engagementId): array
{
    if ($engagementId <= 0 || !coaching_table_exists($pdo, 'core_media') || !function_exists('app_media')) {
        return [];
    }
    try {
        return app_media()->listByEntity('coaching_engagement', $engagementId, 20);
    } catch (Throwable $e) {
        return [];
    }
}
