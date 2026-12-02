<?php

function formularios_db_driver(PDO $pdo): string
{
    return strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
}

function formularios_table_exists(PDO $pdo, string $table): bool
{
    $driver = formularios_db_driver($pdo);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
        $stmt->execute([':name' => $table]);
        return (bool) $stmt->fetchColumn();
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
    $stmt->execute([':name' => $table]);
    return ((int) $stmt->fetchColumn()) > 0;
}

function formularios_column_exists(PDO $pdo, string $table, string $column): bool
{
    $driver = formularios_db_driver($pdo);
    if ($driver === 'sqlite') {
        $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($rows as $row) {
            if ((string) ($row['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name");
    $stmt->execute([
        ':table_name' => $table,
        ':column_name' => $column,
    ]);
    return ((int) $stmt->fetchColumn()) > 0;
}

function formularios_ensure_runtime_columns(PDO $pdo): void
{
    static $ensuredConnections = [];
    $connectionId = spl_object_id($pdo);
    if (isset($ensuredConnections[$connectionId])) {
        return;
    }
    $ensuredConnections[$connectionId] = true;

    $driver = formularios_db_driver($pdo);

    if (formularios_table_exists($pdo, 'mod_forms') && !formularios_column_exists($pdo, 'mod_forms', 'owner_user_id')) {
        $pdo->exec($driver === 'sqlite'
            ? 'ALTER TABLE mod_forms ADD COLUMN owner_user_id INTEGER NULL'
            : 'ALTER TABLE mod_forms ADD COLUMN owner_user_id INT NULL AFTER status');
    }

    if (formularios_table_exists($pdo, 'mod_form_submissions') && !formularios_column_exists($pdo, 'mod_form_submissions', 'assigned_user_id')) {
        $pdo->exec($driver === 'sqlite'
            ? 'ALTER TABLE mod_form_submissions ADD COLUMN assigned_user_id INTEGER NULL'
            : 'ALTER TABLE mod_form_submissions ADD COLUMN assigned_user_id INT NULL AFTER prospect_id');
    }

    if (formularios_table_exists($pdo, 'mod_form_submissions') && !formularios_column_exists($pdo, 'mod_form_submissions', 'updated_at')) {
        $pdo->exec($driver === 'sqlite'
            ? "ALTER TABLE mod_form_submissions ADD COLUMN updated_at TEXT NULL"
            : 'ALTER TABLE mod_form_submissions ADD COLUMN updated_at DATETIME NULL AFTER submitted_at');
        $pdo->exec("UPDATE mod_form_submissions SET updated_at = submitted_at WHERE updated_at IS NULL");
    }

    if (formularios_table_exists($pdo, 'mod_form_submissions') && !formularios_column_exists($pdo, 'mod_form_submissions', 'calendar_event_id')) {
        $pdo->exec($driver === 'sqlite'
            ? 'ALTER TABLE mod_form_submissions ADD COLUMN calendar_event_id INTEGER NULL'
            : 'ALTER TABLE mod_form_submissions ADD COLUMN calendar_event_id INT NULL AFTER assigned_user_id');
    }

    if (formularios_table_exists($pdo, 'mod_form_submissions') && !formularios_column_exists($pdo, 'mod_form_submissions', 'pdf_path')) {
        $pdo->exec($driver === 'sqlite'
            ? 'ALTER TABLE mod_form_submissions ADD COLUMN pdf_path TEXT NULL'
            : 'ALTER TABLE mod_form_submissions ADD COLUMN pdf_path VARCHAR(500) NULL AFTER status');
    }

    if (formularios_table_exists($pdo, 'mod_form_submissions') && !formularios_column_exists($pdo, 'mod_form_submissions', 'pdf_generated_at')) {
        $pdo->exec($driver === 'sqlite'
            ? 'ALTER TABLE mod_form_submissions ADD COLUMN pdf_generated_at TEXT NULL'
            : 'ALTER TABLE mod_form_submissions ADD COLUMN pdf_generated_at DATETIME NULL AFTER pdf_path');
    }
}

function formularios_ensure_schema(PDO $pdo): void
{
    static $booted = false;
    if ($booted) {
        return;
    }
    $booted = true;

    // The schema is defensive bootstrap work, not part of the list rendering path.
    // Cache a successful check per session so HTMX navigation does not repeatedly
    // query information_schema or seed defaults already present in the database.
    $sessionKey = 'formularios_schema_ready_v2';
    $sessionTtl = 21600;
    $sessionReadyAt = isset($_SESSION) ? (int) ($_SESSION[$sessionKey] ?? 0) : 0;
    if ($sessionReadyAt > (time() - $sessionTtl)) {
        return;
    }

    formularios_ensure_runtime_columns($pdo);

    $templates = [
        [
            'slug' => 'contacto-general',
            'name' => 'Contacto general',
            'description' => 'Plantilla simple para recibir consultas de invitados.',
            'schema' => formularios_default_contact_template_schema(),
        ],
        [
            'slug' => 'solicitud-presupuesto',
            'name' => 'Solicitud de presupuesto',
            'description' => 'Recoge contexto básico antes de preparar una propuesta.',
            'schema' => [
                ['id' => 'f_intro', 'type' => 'info', 'label' => 'Solicitud de presupuesto', 'content' => 'Cuéntanos qué necesitas y te responderemos lo antes posible.', 'required' => false],
                ['id' => 'f_name', 'type' => 'text', 'label' => 'Nombre completo', 'name' => 'nombre_completo', 'placeholder' => 'Escribe tu nombre', 'help_text' => '', 'required' => true, 'options' => []],
                ['id' => 'f_email', 'type' => 'email', 'label' => 'Correo electrónico', 'name' => 'email', 'placeholder' => 'tu@email.com', 'help_text' => '', 'required' => true, 'options' => []],
                ['id' => 'f_phone', 'type' => 'phone', 'label' => 'Teléfono', 'name' => 'telefono', 'placeholder' => '600 000 000', 'help_text' => '', 'required' => false, 'options' => []],
                ['id' => 'f_service', 'type' => 'select', 'label' => 'Servicio de interés', 'name' => 'servicio', 'placeholder' => '', 'help_text' => '', 'required' => true, 'options' => ['Consultoría', 'Soporte', 'Implantación', 'Otro']],
                ['id' => 'f_message', 'type' => 'textarea', 'label' => 'Qué necesitas', 'name' => 'necesidad', 'placeholder' => 'Explica brevemente el caso', 'help_text' => '', 'required' => true, 'options' => []],
            ],
        ],
        [
            'slug' => 'alta-lead',
            'name' => 'Alta de lead',
            'description' => 'Plantilla ligera para captar leads con mínimos datos.',
            'schema' => [
                ['id' => 'f_name', 'type' => 'text', 'label' => 'Nombre', 'name' => 'nombre', 'placeholder' => 'Nombre y apellidos', 'help_text' => '', 'required' => true, 'options' => []],
                ['id' => 'f_email', 'type' => 'email', 'label' => 'Email', 'name' => 'email', 'placeholder' => 'correo@dominio.com', 'help_text' => '', 'required' => true, 'options' => []],
                ['id' => 'f_phone', 'type' => 'phone', 'label' => 'Teléfono', 'name' => 'telefono', 'placeholder' => '', 'help_text' => '', 'required' => false, 'options' => []],
                ['id' => 'f_origin', 'type' => 'select', 'label' => 'Cómo nos conociste', 'name' => 'origen', 'placeholder' => '', 'help_text' => '', 'required' => false, 'options' => ['Web', 'Recomendación', 'Redes sociales', 'Evento', 'Otro']],
            ],
        ],
    ];

    if (formularios_table_exists($pdo, 'mod_form_templates')) {
        $stmt = $pdo->prepare('SELECT id FROM mod_form_templates WHERE slug = :slug LIMIT 1');
        $insert = $pdo->prepare('INSERT INTO mod_form_templates (name, slug, description, schema_json, is_system, created_at) VALUES (:name, :slug, :description, :schema_json, 1, CURRENT_TIMESTAMP)');
        foreach ($templates as $template) {
            $stmt->execute([':slug' => $template['slug']]);
            if ($stmt->fetchColumn()) {
                continue;
            }
            $insert->execute([
                ':name' => $template['name'],
                ':slug' => $template['slug'],
                ':description' => $template['description'],
                ':schema_json' => json_encode($template['schema'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }
    }

    formularios_seed_submission_statuses($pdo);

    if (isset($_SESSION)) {
        $_SESSION[$sessionKey] = time();
    }
}

function formularios_default_submission_status_seed(): array
{
    return [
        ['key' => 'received', 'label' => 'Recibido', 'color' => '#0ea5e9', 'sort_order' => 10, 'is_default' => true, 'is_system' => true],
        ['key' => 'reviewed', 'label' => 'Revisado', 'color' => '#10b981', 'sort_order' => 20, 'is_default' => false, 'is_system' => true],
        ['key' => 'archived', 'label' => 'Archivado', 'color' => '#f59e0b', 'sort_order' => 30, 'is_default' => false, 'is_system' => true],
    ];
}

function formularios_seed_submission_statuses(PDO $pdo): void
{
    formularios_ensure_runtime_columns($pdo);
    if (!formularios_table_exists($pdo, 'mod_form_submission_statuses')) {
        return;
    }

    $existing = [];
    $stmt = $pdo->query('SELECT status_key FROM mod_form_submission_statuses');
    foreach (($stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : []) as $row) {
        $key = trim((string) ($row['status_key'] ?? ''));
        if ($key !== '') {
            $existing[$key] = true;
        }
    }

    $insert = $pdo->prepare('
        INSERT INTO mod_form_submission_statuses (status_key, label, color, sort_order, is_default, is_system, created_at, updated_at)
        VALUES (:status_key, :label, :color, :sort_order, :is_default, :is_system, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');

    foreach (formularios_default_submission_status_seed() as $status) {
        if (isset($existing[$status['key']])) {
            continue;
        }
        $insert->execute([
            ':status_key' => $status['key'],
            ':label' => $status['label'],
            ':color' => $status['color'],
            ':sort_order' => (int) $status['sort_order'],
            ':is_default' => !empty($status['is_default']) ? 1 : 0,
            ':is_system' => !empty($status['is_system']) ? 1 : 0,
        ]);
    }

    try {
        $defaultCount = (int) ($pdo->query('SELECT COUNT(*) FROM mod_form_submission_statuses WHERE is_default = 1')->fetchColumn() ?: 0);
        if ($defaultCount <= 0) {
            $pdo->exec("UPDATE mod_form_submission_statuses SET is_default = CASE WHEN status_key = 'received' THEN 1 ELSE 0 END");
        }
    } catch (Throwable) {
    }
}

function formularios_sanitize_status_key(string $key): string
{
    $key = trim(mb_strtolower($key));
    $key = preg_replace('/[^a-z0-9_\\-]+/', '_', $key) ?? '';
    $key = trim($key, '_-');
    return $key;
}

function formularios_normalize_hex_color(string $color, string $fallback = '#0ea5e9'): string
{
    $color = trim($color);
    if ($color === '') {
        return $fallback;
    }
    if ($color[0] !== '#') {
        $color = '#' . $color;
    }
    return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color) === 1 ? strtolower($color) : $fallback;
}

function formularios_hex_to_rgba(string $hex, float $alpha = 1): string
{
    $hex = formularios_normalize_hex_color($hex);
    $raw = ltrim($hex, '#');
    if (strlen($raw) === 3) {
        $raw = $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
    }
    $r = hexdec(substr($raw, 0, 2));
    $g = hexdec(substr($raw, 2, 2));
    $b = hexdec(substr($raw, 4, 2));
    $alpha = max(0, min(1, $alpha));
    return sprintf('rgba(%d, %d, %d, %.3f)', $r, $g, $b, $alpha);
}

function formularios_get_submission_status_rows(PDO $pdo): array
{
    formularios_ensure_schema($pdo);
    $stmt = $pdo->query('SELECT * FROM mod_form_submission_statuses ORDER BY sort_order ASC, id ASC');
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function formularios_get_submission_statuses(PDO $pdo): array
{
    $rows = formularios_get_submission_status_rows($pdo);
    $options = [];
    foreach ($rows as $row) {
        $key = trim((string) ($row['status_key'] ?? ''));
        if ($key === '') {
            continue;
        }
        $color = formularios_normalize_hex_color((string) ($row['color'] ?? '#0ea5e9'));
        $options[$key] = [
            'id' => (int) ($row['id'] ?? 0),
            'key' => $key,
            'label' => trim((string) ($row['label'] ?? $key)),
            'color' => $color,
            'sort_order' => (int) ($row['sort_order'] ?? 100),
            'is_default' => (int) ($row['is_default'] ?? 0) === 1,
            'is_system' => (int) ($row['is_system'] ?? 0) === 1,
            'bg' => formularios_hex_to_rgba($color, 0.12),
            'border' => formularios_hex_to_rgba($color, 0.26),
        ];
    }

    if ($options === []) {
        foreach (formularios_default_submission_status_seed() as $status) {
            $color = formularios_normalize_hex_color((string) $status['color']);
            $options[$status['key']] = [
                'id' => 0,
                'key' => $status['key'],
                'label' => $status['label'],
                'color' => $color,
                'sort_order' => (int) $status['sort_order'],
                'is_default' => !empty($status['is_default']),
                'is_system' => !empty($status['is_system']),
                'bg' => formularios_hex_to_rgba($color, 0.12),
                'border' => formularios_hex_to_rgba($color, 0.26),
            ];
        }
    }

    return $options;
}

function formularios_default_submission_status_key(PDO $pdo): string
{
    foreach (formularios_get_submission_statuses($pdo) as $key => $meta) {
        if (!empty($meta['is_default'])) {
            return $key;
        }
    }
    return 'received';
}

function formularios_save_submission_statuses(PDO $pdo, array $items): array
{
    formularios_ensure_schema($pdo);
    if (!formularios_table_exists($pdo, 'mod_form_submission_statuses')) {
        return ['ok' => false, 'error' => 'Tabla de estados no disponible.'];
    }

    $normalized = [];
    foreach ($items as $index => $item) {
        if (!is_array($item)) {
            continue;
        }
        $key = formularios_sanitize_status_key((string) ($item['key'] ?? ''));
        $label = trim((string) ($item['label'] ?? ''));
        if ($key === '' || $label === '') {
            continue;
        }
        $normalized[$key] = [
            'key' => $key,
            'label' => $label,
            'color' => formularios_normalize_hex_color((string) ($item['color'] ?? '#0ea5e9')),
            'sort_order' => ($index + 1) * 10,
            'is_default' => !empty($item['is_default']),
        ];
    }

    if ($normalized === []) {
        return ['ok' => false, 'error' => 'Debes definir al menos un estado.'];
    }

    $defaultKey = null;
    foreach ($normalized as $key => $item) {
        if ($item['is_default']) {
            $defaultKey = $key;
            break;
        }
    }
    if ($defaultKey === null) {
        $defaultKey = array_key_first($normalized);
        if ($defaultKey !== null) {
            $normalized[$defaultKey]['is_default'] = true;
        }
    }

    $existingRows = formularios_get_submission_status_rows($pdo);
    $existingByKey = [];
    foreach ($existingRows as $row) {
        $existingByKey[(string) ($row['status_key'] ?? '')] = $row;
    }

    $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare('
            INSERT INTO mod_form_submission_statuses (status_key, label, color, sort_order, is_default, is_system, created_at, updated_at)
            VALUES (:status_key, :label, :color, :sort_order, :is_default, :is_system, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');
        $update = $pdo->prepare('
            UPDATE mod_form_submission_statuses
            SET label = :label,
                color = :color,
                sort_order = :sort_order,
                is_default = :is_default,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');

        foreach ($normalized as $key => $item) {
            $existing = $existingByKey[$key] ?? null;
            if ($existing) {
                $update->execute([
                    ':label' => $item['label'],
                    ':color' => $item['color'],
                    ':sort_order' => $item['sort_order'],
                    ':is_default' => $item['is_default'] ? 1 : 0,
                    ':id' => (int) ($existing['id'] ?? 0),
                ]);
                continue;
            }
            $insert->execute([
                ':status_key' => $key,
                ':label' => $item['label'],
                ':color' => $item['color'],
                ':sort_order' => $item['sort_order'],
                ':is_default' => $item['is_default'] ? 1 : 0,
                ':is_system' => 0,
            ]);
        }

        foreach ($existingRows as $row) {
            $key = (string) ($row['status_key'] ?? '');
            if ($key !== '' && !isset($normalized[$key])) {
                $pdo->prepare('DELETE FROM mod_form_submission_statuses WHERE id = :id')->execute([
                    ':id' => (int) ($row['id'] ?? 0),
                ]);
            }
        }

        $pdo->exec("UPDATE mod_form_submission_statuses SET is_default = CASE WHEN status_key = " . $pdo->quote((string) $defaultKey) . " THEN 1 ELSE 0 END");
        if (!isset($normalized['received'])) {
            $newDefault = (string) $defaultKey;
            $stmt = $pdo->prepare('UPDATE mod_form_submissions SET status = :next_status WHERE status NOT IN (SELECT status_key FROM mod_form_submission_statuses)');
            $stmt->execute([':next_status' => $newDefault]);
        } else {
            $stmt = $pdo->prepare('UPDATE mod_form_submissions SET status = :next_status WHERE status NOT IN (SELECT status_key FROM mod_form_submission_statuses)');
            $stmt->execute([':next_status' => (string) $defaultKey]);
        }

        $pdo->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function formularios_default_automation_rule(): array
{
    return [
        'link_existing_client' => true,
        'link_existing_prospect' => true,
        'create_prospect_if_missing' => true,
        'default_assigned_user_id' => 0,
        'default_status_key' => '',
    ];
}

function formularios_get_automation_rule(PDO $pdo, int $formId): array
{
    $rule = formularios_default_automation_rule();
    if ($formId <= 0 || !formularios_table_exists($pdo, 'mod_form_automation_rules')) {
        return $rule;
    }

    $stmt = $pdo->prepare('SELECT * FROM mod_form_automation_rules WHERE form_id = :form_id LIMIT 1');
    $stmt->execute([':form_id' => $formId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return $rule;
    }

    $rule['link_existing_client'] = (int) ($row['link_existing_client'] ?? 1) === 1;
    $rule['link_existing_prospect'] = (int) ($row['link_existing_prospect'] ?? 1) === 1;
    $rule['create_prospect_if_missing'] = (int) ($row['create_prospect_if_missing'] ?? 1) === 1;
    $rule['default_assigned_user_id'] = (int) ($row['default_assigned_user_id'] ?? 0);
    $rule['default_status_key'] = trim((string) ($row['default_status_key'] ?? ''));
    return $rule;
}

function formularios_save_automation_rule(PDO $pdo, int $formId, array $rule): void
{
    formularios_ensure_schema($pdo);
    if ($formId <= 0 || !formularios_table_exists($pdo, 'mod_form_automation_rules')) {
        return;
    }

    $defaults = formularios_default_automation_rule();
    $merged = array_merge($defaults, $rule);
    $allowedStatusKeys = array_keys(formularios_get_submission_statuses($pdo));
    $statusKey = formularios_sanitize_status_key((string) ($merged['default_status_key'] ?? ''));
    if ($statusKey !== '' && !in_array($statusKey, $allowedStatusKeys, true)) {
        $statusKey = '';
    }

    $driver = formularios_db_driver($pdo);
    if ($driver === 'sqlite') {
        $sql = '
            INSERT INTO mod_form_automation_rules (
                form_id, link_existing_client, link_existing_prospect, create_prospect_if_missing,
                default_assigned_user_id, default_status_key, created_at, updated_at
            ) VALUES (
                :form_id, :link_existing_client, :link_existing_prospect, :create_prospect_if_missing,
                :default_assigned_user_id, :default_status_key, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
            ON CONFLICT(form_id) DO UPDATE SET
                link_existing_client = excluded.link_existing_client,
                link_existing_prospect = excluded.link_existing_prospect,
                create_prospect_if_missing = excluded.create_prospect_if_missing,
                default_assigned_user_id = excluded.default_assigned_user_id,
                default_status_key = excluded.default_status_key,
                updated_at = CURRENT_TIMESTAMP
        ';
    } else {
        $sql = '
            INSERT INTO mod_form_automation_rules (
                form_id, link_existing_client, link_existing_prospect, create_prospect_if_missing,
                default_assigned_user_id, default_status_key, created_at, updated_at
            ) VALUES (
                :form_id, :link_existing_client, :link_existing_prospect, :create_prospect_if_missing,
                :default_assigned_user_id, :default_status_key, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
            ON DUPLICATE KEY UPDATE
                link_existing_client = VALUES(link_existing_client),
                link_existing_prospect = VALUES(link_existing_prospect),
                create_prospect_if_missing = VALUES(create_prospect_if_missing),
                default_assigned_user_id = VALUES(default_assigned_user_id),
                default_status_key = VALUES(default_status_key),
                updated_at = CURRENT_TIMESTAMP
        ';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':form_id' => $formId,
        ':link_existing_client' => !empty($merged['link_existing_client']) ? 1 : 0,
        ':link_existing_prospect' => !empty($merged['link_existing_prospect']) ? 1 : 0,
        ':create_prospect_if_missing' => !empty($merged['create_prospect_if_missing']) ? 1 : 0,
        ':default_assigned_user_id' => (int) ($merged['default_assigned_user_id'] ?? 0) > 0 ? (int) $merged['default_assigned_user_id'] : null,
        ':default_status_key' => $statusKey !== '' ? $statusKey : null,
    ]);
}

function formularios_slugify(string $value): string
{
    $value = trim(mb_strtolower($value));
    $value = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value) ?? '';
    $value = trim($value, '-');
    return $value;
}

function formularios_unique_slug(PDO $pdo, string $baseSlug, int $excludeId): string
{
    $slug = $baseSlug !== '' ? $baseSlug : 'formulario';
    $candidate = $slug;
    $i = 2;
    while (true) {
        $sql = 'SELECT id FROM mod_forms WHERE slug = :slug AND deleted_at IS NULL';
        $params = [':slug' => $candidate];
        if ($excludeId > 0) {
            $sql .= ' AND id <> :id';
            $params[':id'] = $excludeId;
        }
        $stmt = $pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        if (!$stmt->fetchColumn()) {
            return $candidate;
        }
        $candidate = $slug . '-' . $i;
        $i++;
    }
}

function formularios_default_contact_template_schema(): array
{
    return [
        ['id' => 'f_intro', 'type' => 'info', 'label' => 'Contacto', 'content' => 'Déjanos tus datos y te responderemos cuanto antes.', 'required' => false],
        ['id' => 'f_name', 'type' => 'text', 'label' => 'Nombre completo', 'name' => 'nombre_completo', 'placeholder' => 'Escribe tu nombre', 'help_text' => '', 'required' => true, 'options' => []],
        ['id' => 'f_email', 'type' => 'email', 'label' => 'Correo electrónico', 'name' => 'email', 'placeholder' => 'correo@dominio.com', 'help_text' => '', 'required' => true, 'options' => []],
        ['id' => 'f_phone', 'type' => 'phone', 'label' => 'Teléfono', 'name' => 'telefono', 'placeholder' => '', 'help_text' => '', 'required' => false, 'options' => []],
        ['id' => 'f_message', 'type' => 'textarea', 'label' => 'Mensaje', 'name' => 'mensaje', 'placeholder' => 'Cuéntanos en qué podemos ayudarte', 'help_text' => '', 'required' => true, 'options' => []],
    ];
}

function formularios_questions_per_page(): int
{
    return 4;
}

function formularios_decode_schema(string $schemaJson): ?array
{
    if ($schemaJson === '') {
        return [];
    }
    $decoded = json_decode($schemaJson, true);
    if (!is_array($decoded)) {
        return null;
    }
    return formularios_normalize_schema($decoded);
}

function formularios_normalize_option_label(mixed $option): string
{
    if (is_string($option) || is_int($option) || is_float($option)) {
        return trim((string) $option);
    }

    if (is_bool($option)) {
        return $option ? 'Sí' : 'No';
    }

    if (!is_array($option)) {
        return '';
    }

    foreach (['label', 'value', 'text', 'name', 'title'] as $key) {
        $value = $option[$key] ?? null;
        if (is_string($value) || is_int($value) || is_float($value)) {
            $label = trim((string) $value);
            if ($label !== '') {
                return $label;
            }
        }
    }

    foreach ($option as $value) {
        $label = formularios_normalize_option_label($value);
        if ($label !== '') {
            return $label;
        }
    }

    return '';
}

function formularios_normalize_options(mixed $options): array
{
    if (is_string($options)) {
        $trimmed = trim($options);
        if ($trimmed === '') {
            return [];
        }

        if (($trimmed[0] ?? '') === '[' || ($trimmed[0] ?? '') === '{') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $options = $decoded;
            }
        }

        if (!is_array($options)) {
            $separator = preg_match('/[\r\n;]/', $trimmed) === 1 ? '/[\r\n;]+/' : null;
            $options = $separator !== null ? preg_split($separator, $trimmed) : [$trimmed];
        }
    }

    if (!is_array($options)) {
        return [];
    }

    return array_values(array_filter(
        array_map(static fn(mixed $item): string => formularios_normalize_option_label($item), $options),
        static fn(string $item): bool => $item !== ''
    ));
}

function formularios_normalize_schema(array $schema): array
{
    $allHavePage = true;
    foreach ($schema as $field) {
        if (!is_array($field) || (int) ($field['page'] ?? 0) <= 0) {
            $allHavePage = false;
            break;
        }
    }

    $normalized = [];
    $autoPage = 1;
    $autoQuestionsInPage = 0;
    foreach ($schema as $index => $field) {
        if (!is_array($field)) {
            continue;
        }
        $type = trim((string) ($field['type'] ?? 'text'));
        if (!in_array($type, formularios_field_type_keys(), true)) {
            $type = 'text';
        }
        $name = trim((string) ($field['name'] ?? ''));
        if ($name === '') {
            $name = 'campo_' . ($index + 1);
        }
        $options = formularios_normalize_options($field['options'] ?? []);
        $page = (int) ($field['page'] ?? 0);
        if ($page <= 0) {
            if ($allHavePage) {
                $page = 1;
            } else {
                $page = $autoPage;
                if (formularios_is_question_field($type)) {
                    $autoQuestionsInPage++;
                    if ($autoQuestionsInPage >= formularios_questions_per_page()) {
                        $autoPage++;
                        $autoQuestionsInPage = 0;
                    }
                }
            }
        } else {
            $page = max(1, $page);
        }
        $normalized[] = [
            'id' => trim((string) ($field['id'] ?? 'f_' . bin2hex(random_bytes(4)))),
            'type' => $type,
            'label' => trim((string) ($field['label'] ?? ucfirst(str_replace('_', ' ', $name)))),
            'name' => formularios_slugify(str_replace('-', '_', $name)),
            'placeholder' => trim((string) ($field['placeholder'] ?? '')),
            'help_text' => trim((string) ($field['help_text'] ?? '')),
            'content' => trim((string) ($field['content'] ?? '')),
            'required' => !empty($field['required']),
            'page' => $page,
            'options' => $options,
        ];
    }
    return $normalized;
}

function formularios_is_question_field(string $type): bool
{
    return !in_array($type, ['info', 'divider'], true);
}

function formularios_field_types(): array
{
    return [
        'text' => ['label' => 'Texto corto', 'icon' => 'text'],
        'textarea' => ['label' => 'Texto largo', 'icon' => 'align-left'],
        'email' => ['label' => 'Correo electrónico', 'icon' => 'mail'],
        'phone' => ['label' => 'Teléfono', 'icon' => 'phone'],
        'number' => ['label' => 'Número', 'icon' => 'hash'],
        'date' => ['label' => 'Fecha', 'icon' => 'calendar-days'],
        'select' => ['label' => 'Lista desplegable', 'icon' => 'list'],
        'radio' => ['label' => 'Selección única', 'icon' => 'circle-dot'],
        'checkbox' => ['label' => 'Casillas de verificación', 'icon' => 'check-square'],
        'info' => ['label' => 'Texto informativo', 'icon' => 'info'],
        'divider' => ['label' => 'Separador', 'icon' => 'minus'],
    ];
}

function formularios_field_type_keys(): array
{
    return array_keys(formularios_field_types());
}

function formularios_get_templates(PDO $pdo): array
{
    formularios_ensure_schema($pdo);
    $stmt = $pdo->query('SELECT * FROM mod_form_templates ORDER BY is_system DESC, name ASC');
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function formularios_find_template_by_slug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM mod_form_templates WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function formularios_get_form(PDO $pdo, int $id): ?array
{
    formularios_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM mod_forms WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return null;
    }
    $row['automation_rule'] = formularios_get_automation_rule($pdo, (int) ($row['id'] ?? 0));
    return $row;
}

function formularios_get_latest_version(PDO $pdo, int $formId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM mod_form_versions WHERE form_id = :form_id ORDER BY version_number DESC, id DESC LIMIT 1');
    $stmt->execute([':form_id' => $formId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function formularios_get_latest_published_version(PDO $pdo, int $formId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM mod_form_versions WHERE form_id = :form_id AND is_published = 1 ORDER BY version_number DESC, id DESC LIMIT 1');
    $stmt->execute([':form_id' => $formId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function formularios_create_version(PDO $pdo, int $formId, array $schema, bool $publish, int $userId): int
{
    $latest = formularios_get_latest_version($pdo, $formId);
    $versionNumber = (int) ($latest['version_number'] ?? 0) + 1;
    if ($publish) {
        $pdo->prepare('UPDATE mod_form_versions SET is_published = 0 WHERE form_id = :form_id')->execute([':form_id' => $formId]);
    }
    $stmt = $pdo->prepare('INSERT INTO mod_form_versions (form_id, version_number, schema_json, is_published, published_at, created_by, created_at) VALUES (:form_id, :version_number, :schema_json, :is_published, :published_at, :created_by, CURRENT_TIMESTAMP)');
    $stmt->execute([
        ':form_id' => $formId,
        ':version_number' => $versionNumber,
        ':schema_json' => json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':is_published' => $publish ? 1 : 0,
        ':published_at' => $publish ? date('Y-m-d H:i:s') : null,
        ':created_by' => $userId > 0 ? $userId : null,
    ]);
    return (int) $pdo->lastInsertId();
}

function formularios_sync_default_public_link(PDO $pdo, int $formId, int $versionId, int $userId): void
{
    $stmt = $pdo->prepare("SELECT * FROM mod_form_public_links WHERE form_id = :form_id AND source_label = :source_label ORDER BY id ASC LIMIT 1");
    $stmt->execute([
        ':form_id' => $formId,
        ':source_label' => 'General',
    ]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($existing)) {
        $update = $pdo->prepare('UPDATE mod_form_public_links SET form_version_id = :version_id, status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $update->execute([
            ':version_id' => $versionId,
            ':status' => 'active',
            ':id' => (int) $existing['id'],
        ]);
        return;
    }

    formularios_create_public_link($pdo, $formId, $versionId, [
        'source_label' => 'General',
        'created_by' => $userId > 0 ? $userId : null,
    ]);
}

function formularios_create_public_link(PDO $pdo, int $formId, int $versionId, array $data = []): array
{
    $token = bin2hex(random_bytes(24));
    $stmt = $pdo->prepare('INSERT INTO mod_form_public_links (form_id, form_version_id, token, status, source_label, expires_at, max_submissions, submission_count, created_by, created_at, updated_at) VALUES (:form_id, :version_id, :token, :status, :source_label, :expires_at, :max_submissions, 0, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $stmt->execute([
        ':form_id' => $formId,
        ':version_id' => $versionId,
        ':token' => $token,
        ':status' => $data['status'] ?? 'active',
        ':source_label' => $data['source_label'] ?? null,
        ':expires_at' => $data['expires_at'] ?? null,
        ':max_submissions' => $data['max_submissions'] ?? null,
        ':created_by' => $data['created_by'] ?? null,
    ]);

    $link = [
        'id' => (int) $pdo->lastInsertId(),
        'form_id' => $formId,
        'form_version_id' => $versionId,
        'token' => $token,
        'status' => (string) ($data['status'] ?? 'active'),
        'source_label' => (string) ($data['source_label'] ?? ''),
        'expires_at' => (string) ($data['expires_at'] ?? ''),
        'max_submissions' => isset($data['max_submissions']) ? (int) $data['max_submissions'] : null,
        'submission_count' => 0,
        'created_by' => (int) ($data['created_by'] ?? 0),
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ];

    formularios_fire_webhook_event('form.public_link.created', [
        'form' => formularios_webhook_form_payload($pdo, $formId),
        'public_link' => formularios_webhook_public_link_payload($pdo, $link),
    ]);

    return $link;
}

function formularios_public_base_url(?PDO $pdo = null): ?string
{
    if (function_exists('app_env')) {
        $env = trim((string) app_env('CRM_PUBLIC_BASE_URL', ''));
        if ($env !== '') {
            if (!str_starts_with(strtolower($env), 'http://') && !str_starts_with(strtolower($env), 'https://')) {
                $env = 'https://' . $env;
            }
            if (filter_var($env, FILTER_VALIDATE_URL)) {
                return rtrim($env, '/');
            }
        }
    }

    if ($pdo instanceof PDO) {
        try {
            $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'crm_public_base_url' LIMIT 1");
            $stmt->execute();
            $value = trim((string) ($stmt->fetchColumn() ?: ''));
            if ($value !== '') {
                if (!str_starts_with(strtolower($value), 'http://') && !str_starts_with(strtolower($value), 'https://')) {
                    $value = 'https://' . $value;
                }
                if (filter_var($value, FILTER_VALIDATE_URL)) {
                    return rtrim($value, '/');
                }
            }
        } catch (Throwable) {
        }
    }

    $host = trim((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== '') {
        $host = trim(explode(',', $host)[0]);
        $scheme = 'http';
        $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if (in_array($forwardedProto, ['http', 'https'], true)) {
            $scheme = $forwardedProto;
        } else {
            $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
            $scheme = ($https !== '' && $https !== 'off' && $https !== '0') ? 'https' : 'http';
            $requestScheme = strtolower(trim((string) ($_SERVER['REQUEST_SCHEME'] ?? '')));
            if (in_array($requestScheme, ['http', 'https'], true)) {
                $scheme = $requestScheme;
            }
        }

        if (function_exists('app_base_path')) {
            return $scheme . '://' . $host . rtrim(app_base_path(), '/');
        }

        return $scheme . '://' . $host;
    }

    if (function_exists('app_public_base_url')) {
        return app_public_base_url($pdo);
    }

    return null;
}

function formularios_public_url(string $token): string
{
    $relative = 'router.php?public_alias=formularios/form&token=' . rawurlencode($token);
    if (function_exists('app_public_base_url') && function_exists('app_path')) {
        global $pdo;
        $base = formularios_public_base_url($pdo instanceof PDO ? $pdo : null);
        if (is_string($base) && $base !== '') {
            return rtrim($base, '/') . '/router.php?public_alias=formularios/form&token=' . rawurlencode($token);
        }
        return app_path($relative);
    }
    if (function_exists('app_path')) {
        return app_path($relative);
    }
    return $relative;
}

function formularios_public_embed_iframe_html(string $publicUrl, string $title = 'Formulario', int $minHeight = 920): string
{
    $publicUrl = trim($publicUrl);
    if ($publicUrl === '') {
        return '';
    }

    $title = trim($title) !== '' ? trim($title) : 'Formulario';
    $minHeight = max(480, $minHeight);

    return '<iframe'
        . ' src="' . htmlspecialchars($publicUrl, ENT_QUOTES, 'UTF-8') . '"'
        . ' title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"'
        . ' loading="lazy"'
        . ' referrerpolicy="strict-origin-when-cross-origin"'
        . ' style="width:100%;min-height:' . $minHeight . 'px;border:0;border-radius:18px;overflow:hidden;background:#ffffff;"'
        . '></iframe>';
}

function formularios_public_embed_php_snippet(string $publicUrl, string $title = 'Formulario', int $minHeight = 920): string
{
    $publicUrl = trim($publicUrl);
    if ($publicUrl === '') {
        return '';
    }

    $title = trim($title) !== '' ? trim($title) : 'Formulario';
    $minHeight = max(480, $minHeight);

    return "<?php\n"
        . "\$formUrl = '" . addslashes($publicUrl) . "';\n"
        . "?>\n"
        . '<iframe'
        . ' src="<?php echo htmlspecialchars($formUrl, ENT_QUOTES, \'UTF-8\'); ?>"'
        . ' title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"'
        . ' loading="lazy"'
        . ' referrerpolicy="strict-origin-when-cross-origin"'
        . ' style="width:100%;min-height:' . $minHeight . 'px;border:0;border-radius:18px;overflow:hidden;background:#ffffff;"'
        . '></iframe>';
}

function formularios_public_embed_js_snippet(string $publicUrl, string $title = 'Formulario', int $minHeight = 920, string $containerId = 'crm-formulario-embed'): string
{
    $publicUrl = trim($publicUrl);
    if ($publicUrl === '') {
        return '';
    }

    $title = trim($title) !== '' ? trim($title) : 'Formulario';
    $minHeight = max(480, $minHeight);
    $containerId = preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim($containerId)) ?: 'crm-formulario-embed';

    return '<div id="' . htmlspecialchars($containerId, ENT_QUOTES, 'UTF-8') . '"></div>' . "\n"
        . "<script>\n"
        . "(function () {\n"
        . "  var root = document.getElementById(" . json_encode($containerId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ");\n"
        . "  if (!root) return;\n"
        . "  var iframe = document.createElement('iframe');\n"
        . "  iframe.src = " . json_encode($publicUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n"
        . "  iframe.title = " . json_encode($title, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n"
        . "  iframe.loading = 'lazy';\n"
        . "  iframe.referrerPolicy = 'strict-origin-when-cross-origin';\n"
        . "  iframe.style.width = '100%';\n"
        . "  iframe.style.minHeight = '" . $minHeight . "px';\n"
        . "  iframe.style.border = '0';\n"
        . "  iframe.style.borderRadius = '18px';\n"
        . "  iframe.style.overflow = 'hidden';\n"
        . "  iframe.style.background = '#ffffff';\n"
        . "  root.appendChild(iframe);\n"
        . "})();\n"
        . "</script>";
}

function formularios_get_forms(PDO $pdo): array
{
    formularios_ensure_schema($pdo);
    $sql = "
        SELECT
            f.*,
            COALESCE(owner_user.name, creator_user.name, updater_user.name, 'Sin asignar') AS owner_name,
            (
                SELECT COUNT(*)
                FROM mod_form_submissions s
                WHERE s.form_id = f.id AND s.deleted_at IS NULL
            ) AS submissions_count,
            (
                SELECT MAX(s.submitted_at)
                FROM mod_form_submissions s
                WHERE s.form_id = f.id AND s.deleted_at IS NULL
            ) AS last_submission_at
        FROM mod_forms f
        LEFT JOIN users owner_user ON owner_user.id = f.owner_user_id
        LEFT JOIN users creator_user ON creator_user.id = f.created_by
        LEFT JOIN users updater_user ON updater_user.id = f.updated_by
        WHERE f.deleted_at IS NULL
        ORDER BY f.updated_at DESC, f.id DESC
    ";
    $stmt = $pdo->query($sql);
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

/**
 * Lightweight list for selectors. Avoids form metrics and user joins on the
 * submissions inbox, where only the id and visible name are required.
 */
function formularios_get_form_options(PDO $pdo): array
{
    formularios_ensure_schema($pdo);
    $stmt = $pdo->query('SELECT id, name FROM mod_forms WHERE deleted_at IS NULL ORDER BY name ASC, id DESC');
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function formularios_get_public_links(PDO $pdo, int $formId): array
{
    $stmt = $pdo->prepare('SELECT * FROM mod_form_public_links WHERE form_id = :form_id ORDER BY id DESC');
    $stmt->execute([':form_id' => $formId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function formularios_get_submissions(PDO $pdo, array $filters = []): array
{
    formularios_ensure_schema($pdo);
    $where = ['s.deleted_at IS NULL'];
    $params = [];
    $includePayload = !array_key_exists('include_payload', $filters) || !empty($filters['include_payload']);
    $submissionFields = $includePayload
        ? 's.*'
        : 's.id, s.form_id, s.client_id, s.prospect_id, s.assigned_user_id, s.status, s.submitter_name, s.submitter_email, s.source_label, s.summary_json, s.relation_status, s.pdf_path, s.submitted_at, s.updated_at';

    if (!empty($filters['form_id'])) {
        $where[] = 's.form_id = :form_id';
        $params[':form_id'] = (int) $filters['form_id'];
    }
    if (!empty($filters['client_id'])) {
        $where[] = 's.client_id = :client_id';
        $params[':client_id'] = (int) $filters['client_id'];
    }
    if (!empty($filters['prospect_id'])) {
        $where[] = 's.prospect_id = :prospect_id';
        $params[':prospect_id'] = (int) $filters['prospect_id'];
    }
    if (!empty($filters['status'])) {
        $where[] = 's.status = :status';
        $params[':status'] = trim((string) $filters['status']);
    }
    if (!empty($filters['assigned_user_id'])) {
        $where[] = 's.assigned_user_id = :assigned_user_id';
        $params[':assigned_user_id'] = (int) $filters['assigned_user_id'];
    }

    $sql = "
        SELECT
            " . $submissionFields . ",
            f.name AS form_name,
            c.name AS client_name,
            p.name AS prospect_name,
            assignee.name AS assigned_user_name
        FROM mod_form_submissions s
        INNER JOIN mod_forms f ON f.id = s.form_id
        LEFT JOIN clients c ON c.id = s.client_id
        LEFT JOIN prospects p ON p.id = s.prospect_id
        LEFT JOIN users assignee ON assignee.id = s.assigned_user_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY COALESCE(s.updated_at, s.submitted_at) DESC, s.id DESC
        LIMIT 300
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function formularios_permissions(PDO $pdo, ?array $currentUser = null, ?\App\Modulos\GestorModulos $gestor = null): array
{
    static $cache = [];

    if ($currentUser === null && isset($GLOBALS['current_user']) && is_array($GLOBALS['current_user'])) {
        $currentUser = $GLOBALS['current_user'];
    }
    if ($currentUser === null && function_exists('auth_get_current_user')) {
        $currentUser = auth_get_current_user($pdo);
    }

    $userId = (int) ($currentUser['id'] ?? 0);
    $groupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
    $cacheKey = spl_object_id($pdo) . ':' . $userId . ':' . (string) $groupId . ':' . ($gestor instanceof \App\Modulos\GestorModulos ? 'shared' : 'local');
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';
    if (!$gestor instanceof \App\Modulos\GestorModulos) {
        $sharedGestor = $GLOBALS['gestor_modulos'] ?? null;
        $gestor = $sharedGestor instanceof \App\Modulos\GestorModulos
            ? $sharedGestor
            : new \App\Modulos\GestorModulos($pdo, dirname(__DIR__, 2));
    }
    $moduleAccess = $gestor->isModuleEnabled('formularios') && $gestor->puedeAccederModulo('formularios', $groupId);

    $allow = static function (string $permissionKey) use ($gestor, $moduleAccess, $groupId): bool {
        return $moduleAccess && $gestor->tienePermiso('formularios', $permissionKey, $groupId);
    };

    return $cache[$cacheKey] = [
        'module_access' => $moduleAccess,
        'manage_view' => $allow('formularios_manage.ver'),
        'manage_create' => $allow('formularios_manage.crear'),
        'manage_edit' => $allow('formularios_manage.editar'),
        'manage_delete' => $allow('formularios_manage.eliminar'),
        'manage_gestionar' => $allow('formularios_manage.gestionar'),
        'builder_view' => $allow('formularios_builder.ver'),
        'builder_create' => $allow('formularios_builder.crear'),
        'builder_edit' => $allow('formularios_builder.editar'),
        'builder_gestionar' => $allow('formularios_builder.gestionar'),
        'submissions_view' => $allow('formularios_submissions.ver'),
        'submissions_create' => $allow('formularios_submissions.crear'),
        'submissions_edit' => $allow('formularios_submissions.editar'),
        'submissions_delete' => $allow('formularios_submissions.eliminar'),
        'submissions_gestionar' => $allow('formularios_submissions.gestionar'),
    ];
}

function formularios_find_submission(PDO $pdo, int $submissionId): ?array
{
    formularios_ensure_schema($pdo);
    if ($submissionId <= 0) {
        return null;
    }

    $sql = "
        SELECT
            s.*,
            f.name AS form_name,
            f.slug AS form_slug,
            c.name AS client_name,
            p.name AS prospect_name,
            assignee.name AS assigned_user_name
        FROM mod_form_submissions s
        INNER JOIN mod_forms f ON f.id = s.form_id
        LEFT JOIN clients c ON c.id = s.client_id
        LEFT JOIN prospects p ON p.id = s.prospect_id
        LEFT JOIN users assignee ON assignee.id = s.assigned_user_id
        WHERE s.id = :id
          AND s.deleted_at IS NULL
        LIMIT 1
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $submissionId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function formularios_fire_webhook_event(string $event, array $payload): void
{
    $event = strtolower(trim($event));
    if ($event === '' || !function_exists('app_webhook')) {
        return;
    }

    try {
        app_webhook()->fire($event, $payload);
    } catch (Throwable $e) {
        error_log('formularios webhook error [' . $event . ']: ' . $e->getMessage());
    }
}

function formularios_webhook_public_link_payload(PDO $pdo, array $link): array
{
    $linkId = (int) ($link['id'] ?? 0);
    $formId = (int) ($link['form_id'] ?? 0);
    $versionId = (int) ($link['form_version_id'] ?? 0);
    $token = (string) ($link['token'] ?? '');

    return [
        'id' => $linkId,
        'form_id' => $formId,
        'form_version_id' => $versionId,
        'token' => $token,
        'public_url' => $token !== '' ? formularios_public_url($token) : '',
        'status' => (string) ($link['status'] ?? 'active'),
        'source_label' => (string) ($link['source_label'] ?? ''),
        'expires_at' => (string) ($link['expires_at'] ?? ''),
        'max_submissions' => isset($link['max_submissions']) ? (int) $link['max_submissions'] : null,
        'submission_count' => (int) ($link['submission_count'] ?? 0),
        'created_by' => (int) ($link['created_by'] ?? 0),
        'created_at' => (string) ($link['created_at'] ?? ''),
        'updated_at' => (string) ($link['updated_at'] ?? ''),
    ];
}

function formularios_webhook_form_payload(PDO $pdo, int $formId): array
{
    $form = formularios_get_form($pdo, $formId);
    if (!$form) {
        return [];
    }

    $latestVersion = formularios_get_latest_version($pdo, $formId);
    $latestPublishedVersion = formularios_get_latest_published_version($pdo, $formId);
    $publicLinks = array_map(static fn(array $row): array => formularios_webhook_public_link_payload($pdo, $row), formularios_get_public_links($pdo, $formId));

    return [
        'id' => (int) ($form['id'] ?? 0),
        'name' => (string) ($form['name'] ?? ''),
        'slug' => (string) ($form['slug'] ?? ''),
        'description' => (string) ($form['description'] ?? ''),
        'status' => (string) ($form['status'] ?? 'draft'),
        'owner_user_id' => (int) ($form['owner_user_id'] ?? 0),
        'owner_name' => (string) ($form['owner_name'] ?? ''),
        'created_by' => (int) ($form['created_by'] ?? 0),
        'updated_by' => (int) ($form['updated_by'] ?? 0),
        'created_at' => (string) ($form['created_at'] ?? ''),
        'updated_at' => (string) ($form['updated_at'] ?? ''),
        'submissions_count' => (int) ($form['submissions_count'] ?? 0),
        'last_submission_at' => (string) ($form['last_submission_at'] ?? ''),
        'latest_version' => $latestVersion ? [
            'id' => (int) ($latestVersion['id'] ?? 0),
            'version_number' => (int) ($latestVersion['version_number'] ?? 0),
            'is_published' => !empty($latestVersion['is_published']),
            'published_at' => (string) ($latestVersion['published_at'] ?? ''),
            'created_by' => (int) ($latestVersion['created_by'] ?? 0),
            'created_at' => (string) ($latestVersion['created_at'] ?? ''),
            'schema' => formularios_decode_schema((string) ($latestVersion['schema_json'] ?? '[]')) ?? [],
        ] : null,
        'latest_published_version' => $latestPublishedVersion ? [
            'id' => (int) ($latestPublishedVersion['id'] ?? 0),
            'version_number' => (int) ($latestPublishedVersion['version_number'] ?? 0),
            'published_at' => (string) ($latestPublishedVersion['published_at'] ?? ''),
            'created_by' => (int) ($latestPublishedVersion['created_by'] ?? 0),
            'created_at' => (string) ($latestPublishedVersion['created_at'] ?? ''),
            'schema' => formularios_decode_schema((string) ($latestPublishedVersion['schema_json'] ?? '[]')) ?? [],
        ] : null,
        'public_links' => $publicLinks,
        'admin_url' => 'admin.php?view=formularios_builder&id=' . (int) ($form['id'] ?? 0),
    ];
}

function formularios_webhook_submission_payload(PDO $pdo, int $submissionId): array
{
    $submission = formularios_find_submission($pdo, $submissionId);
    if (!$submission) {
        return [];
    }

    $schema = json_decode((string) ($submission['schema_snapshot_json'] ?? '[]'), true);
    $schema = is_array($schema) ? $schema : [];
    $answers = json_decode((string) ($submission['answers_json'] ?? '{}'), true);
    $answers = is_array($answers) ? $answers : [];
    $summary = json_decode((string) ($submission['summary_json'] ?? '{}'), true);
    $summary = is_array($summary) ? $summary : [];
    $publicLink = null;

    if ((int) ($submission['public_link_id'] ?? 0) > 0) {
        try {
            $stmt = $pdo->prepare('SELECT * FROM mod_form_public_links WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => (int) $submission['public_link_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $publicLink = formularios_webhook_public_link_payload($pdo, $row);
            }
        } catch (Throwable) {
        }
    }

    $answerItems = [];
    foreach ($schema as $field) {
        if (!is_array($field)) {
            continue;
        }
        $name = (string) ($field['name'] ?? '');
        if ($name === '' && !in_array((string) ($field['type'] ?? ''), ['info', 'divider'], true)) {
            continue;
        }
        $answerItems[] = [
            'id' => (string) ($field['id'] ?? ''),
            'type' => (string) ($field['type'] ?? 'text'),
            'label' => (string) ($field['label'] ?? ''),
            'name' => $name,
            'required' => !empty($field['required']),
            'value' => $name !== '' ? ($answers[$name] ?? null) : null,
        ];
    }

    $pdf = formularios_generate_submission_pdf($pdo, $submissionId, false);

    return [
        'id' => (int) ($submission['id'] ?? 0),
        'form_id' => (int) ($submission['form_id'] ?? 0),
        'form_name' => (string) ($submission['form_name'] ?? ''),
        'form_slug' => (string) ($submission['form_slug'] ?? ''),
        'form_version_id' => (int) ($submission['form_version_id'] ?? 0),
        'public_link_id' => (int) ($submission['public_link_id'] ?? 0),
        'public_link' => $publicLink,
        'submitter_name' => (string) ($submission['submitter_name'] ?? ''),
        'submitter_email' => (string) ($submission['submitter_email'] ?? ''),
        'submitter_phone' => (string) ($submission['submitter_phone'] ?? ''),
        'client_id' => (int) ($submission['client_id'] ?? 0),
        'client_name' => (string) ($submission['client_name'] ?? ''),
        'prospect_id' => (int) ($submission['prospect_id'] ?? 0),
        'prospect_name' => (string) ($submission['prospect_name'] ?? ''),
        'assigned_user_id' => (int) ($submission['assigned_user_id'] ?? 0),
        'assigned_user_name' => (string) ($submission['assigned_user_name'] ?? ''),
        'calendar_event_id' => (int) ($submission['calendar_event_id'] ?? 0),
        'relation_status' => (string) ($submission['relation_status'] ?? 'unmatched'),
        'source_label' => (string) ($submission['source_label'] ?? ''),
        'status' => (string) ($submission['status'] ?? 'received'),
        'submitted_at' => (string) ($submission['submitted_at'] ?? ''),
        'updated_at' => (string) ($submission['updated_at'] ?? ''),
        'referrer_url' => (string) ($submission['referrer_url'] ?? ''),
        'landing_url' => (string) ($submission['landing_url'] ?? ''),
        'user_agent' => (string) ($submission['user_agent'] ?? ''),
        'ip_hash' => (string) ($submission['ip_hash'] ?? ''),
        'summary' => $summary,
        'answers' => $answers,
        'answer_items' => $answerItems,
        'pdf' => [
            'path' => (string) ($pdf['path'] ?? ($submission['pdf_path'] ?? '')),
            'url' => (string) ($pdf['url'] ?? ''),
            'generated_at' => (string) ($pdf['generated_at'] ?? ($submission['pdf_generated_at'] ?? '')),
        ],
        'admin_url' => formularios_notification_admin_url($pdo, (int) ($submission['id'] ?? 0)),
    ];
}

function formularios_find_public_link(PDO $pdo, string $token): ?array
{
    formularios_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM mod_form_public_links WHERE token = :token LIMIT 1');
    $stmt->execute([':token' => $token]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function formularios_find_version(PDO $pdo, int $versionId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM mod_form_versions WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $versionId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function formularios_normalize_email(string $email): string
{
    return mb_strtolower(trim($email));
}

function formularios_match_entity_by_email(PDO $pdo, string $email, bool $allowClient = true, bool $allowProspect = true): array
{
    $email = formularios_normalize_email($email);
    if ($email === '') {
        return ['client_id' => null, 'prospect_id' => null, 'relation_status' => 'unmatched'];
    }

    if ($allowClient) {
        $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = :email LIMIT 2');
        $clientStmt->execute([':email' => $email]);
        $clientRows = $clientStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (count($clientRows) === 1) {
            return ['client_id' => (int) $clientRows[0]['id'], 'prospect_id' => null, 'relation_status' => 'matched_client'];
        }
        if (count($clientRows) > 1) {
            return ['client_id' => null, 'prospect_id' => null, 'relation_status' => 'needs_review'];
        }
    }

    if ($allowProspect) {
        $prospectStmt = $pdo->prepare('SELECT id FROM prospects WHERE LOWER(email) = :email LIMIT 2');
        $prospectStmt->execute([':email' => $email]);
        $prospectRows = $prospectStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (count($prospectRows) === 1) {
            return ['client_id' => null, 'prospect_id' => (int) $prospectRows[0]['id'], 'relation_status' => 'matched_prospect'];
        }
        if (count($prospectRows) > 1) {
            return ['client_id' => null, 'prospect_id' => null, 'relation_status' => 'needs_review'];
        }
    }

    return ['client_id' => null, 'prospect_id' => null, 'relation_status' => 'unmatched'];
}

function formularios_resolve_submission_entity(PDO $pdo, array $summary, array $automationRule = []): array
{
    $automationRule = array_merge(formularios_default_automation_rule(), $automationRule);
    $email = formularios_normalize_email((string) ($summary['email'] ?? ''));
    $match = formularios_match_entity_by_email(
        $pdo,
        $email,
        !empty($automationRule['link_existing_client']),
        !empty($automationRule['link_existing_prospect'])
    );
    if ($match['client_id'] !== null || $match['prospect_id'] !== null || $match['relation_status'] !== 'unmatched') {
        return $match;
    }

    if ($email === '' || empty($automationRule['create_prospect_if_missing'])) {
        return $match;
    }

    $name = trim((string) ($summary['name'] ?? ''));
    if ($name === '') {
        $name = $email;
    }
    $phone = trim((string) ($summary['phone'] ?? ''));

    $stmt = $pdo->prepare("
        INSERT INTO prospects (name, prospect_type, email, phone, status)
        VALUES (:name, 'persona', :email, :phone, 'nuevo')
    ");
    $stmt->execute([
        ':name' => $name,
        ':email' => $email,
        ':phone' => $phone !== '' ? $phone : null,
    ]);

    return [
        'client_id' => null,
        'prospect_id' => (int) $pdo->lastInsertId(),
        'relation_status' => 'created_prospect',
    ];
}

function formularios_extract_submission_summary(array $schema, array $answers): array
{
    $summary = [
        'name' => '',
        'email' => '',
        'phone' => '',
    ];

    foreach ($schema as $field) {
        if (!is_array($field)) {
            continue;
        }
        $name = (string) ($field['name'] ?? '');
        $type = (string) ($field['type'] ?? 'text');
        $value = $answers[$name] ?? null;
        if (is_array($value)) {
            $value = implode(', ', array_map(static fn($item): string => trim((string) $item), $value));
        }
        $value = trim((string) $value);
        if ($value === '') {
            continue;
        }

        if ($type === 'email' && $summary['email'] === '') {
            $summary['email'] = $value;
            continue;
        }
        if ($type === 'phone' && $summary['phone'] === '') {
            $summary['phone'] = $value;
            continue;
        }
        $label = mb_strtolower((string) ($field['label'] ?? ''));
        $fieldName = mb_strtolower($name);
        if ($summary['name'] === '' && ($type === 'text' || $type === 'textarea') && (str_contains($label, 'nombre') || str_contains($fieldName, 'nombre') || str_contains($fieldName, 'name'))) {
            $summary['name'] = $value;
        }
    }

    return $summary;
}

function formularios_store_submission(PDO $pdo, array $link, array $version, array $schema, array $answers): int
{
    $automationRule = formularios_get_automation_rule($pdo, (int) ($link['form_id'] ?? 0));
    $summary = formularios_extract_submission_summary($schema, $answers);
    $match = formularios_resolve_submission_entity($pdo, $summary, $automationRule);
    $defaultStatus = trim((string) ($automationRule['default_status_key'] ?? ''));
    if ($defaultStatus === '' || !array_key_exists($defaultStatus, formularios_get_submission_statuses($pdo))) {
        $defaultStatus = formularios_default_submission_status_key($pdo);
    }
    $defaultAssignedUserId = (int) ($automationRule['default_assigned_user_id'] ?? 0);

    $stmt = $pdo->prepare('
        INSERT INTO mod_form_submissions (
            form_id, form_version_id, public_link_id, schema_snapshot_json, answers_json, summary_json,
            submitter_name, submitter_email, submitter_phone, client_id, prospect_id, assigned_user_id, relation_status,
            source_label, referrer_url, landing_url, user_agent, ip_hash, status, submitted_at, updated_at
        ) VALUES (
            :form_id, :form_version_id, :public_link_id, :schema_snapshot_json, :answers_json, :summary_json,
            :submitter_name, :submitter_email, :submitter_phone, :client_id, :prospect_id, :assigned_user_id, :relation_status,
            :source_label, :referrer_url, :landing_url, :user_agent, :ip_hash, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
    ');
    $stmt->execute([
        ':form_id' => (int) $link['form_id'],
        ':form_version_id' => (int) $version['id'],
        ':public_link_id' => (int) $link['id'],
        ':schema_snapshot_json' => json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':answers_json' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':summary_json' => json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':submitter_name' => $summary['name'] !== '' ? $summary['name'] : null,
        ':submitter_email' => $summary['email'] !== '' ? formularios_normalize_email($summary['email']) : null,
        ':submitter_phone' => $summary['phone'] !== '' ? $summary['phone'] : null,
        ':client_id' => $match['client_id'],
        ':prospect_id' => $match['prospect_id'],
        ':assigned_user_id' => $defaultAssignedUserId > 0 ? $defaultAssignedUserId : null,
        ':relation_status' => $match['relation_status'],
        ':source_label' => $link['source_label'] ?? null,
        ':referrer_url' => (string) ($_SERVER['HTTP_REFERER'] ?? '') !== '' ? (string) $_SERVER['HTTP_REFERER'] : null,
        ':landing_url' => (string) ($_SERVER['REQUEST_URI'] ?? '') !== '' ? (string) $_SERVER['REQUEST_URI'] : null,
        ':user_agent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? '') !== '' ? (string) $_SERVER['HTTP_USER_AGENT'] : null,
        ':ip_hash' => formularios_hash_ip((string) ($_SERVER['REMOTE_ADDR'] ?? '')),
        ':status' => $defaultStatus,
    ]);

    $pdo->prepare('UPDATE mod_form_public_links SET submission_count = submission_count + 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([
        ':id' => (int) $link['id'],
    ]);

    $submissionId = (int) $pdo->lastInsertId();
    try {
        formularios_generate_submission_pdf($pdo, $submissionId, true);
    } catch (Throwable $e) {
        error_log('formularios pdf submission error: ' . $e->getMessage());
    }
    try {
        formularios_notify_new_submission($pdo, $submissionId);
        // La notificación general llega a quienes tienen acceso al módulo. Si la
        // regla automática apunta a otro usuario, avísalo de forma explícita para
        // que una asignación válida nunca quede silenciosa.
        if ($defaultAssignedUserId > 0) {
            $staffRecipientIds = array_map(
                static fn(array $recipient): int => (int) ($recipient['id'] ?? 0),
                formularios_notification_staff_recipients($pdo)
            );
            if (!in_array($defaultAssignedUserId, $staffRecipientIds, true)) {
                formularios_notify_submission_assigned($pdo, $submissionId, $defaultAssignedUserId);
            }
        }
    } catch (Throwable $e) {
        error_log('formularios notify submission error: ' . $e->getMessage());
    }
    try {
        formularios_register_submission_calendar_event($pdo, $submissionId);
    } catch (Throwable $e) {
        error_log('formularios calendar submission error: ' . $e->getMessage());
    }

    formularios_fire_webhook_event('form.submission.created', [
        'submission' => formularios_webhook_submission_payload($pdo, $submissionId),
        'form' => formularios_webhook_form_payload($pdo, (int) ($link['form_id'] ?? 0)),
    ]);

    return $submissionId;
}

function formularios_hash_ip(string $ip): ?string
{
    $ip = trim($ip);
    if ($ip === '') {
        return null;
    }
    return hash('sha256', $ip);
}

function formularios_validate_public_answers(array $schema, array $source): array
{
    $errors = [];
    $answers = [];
    foreach ($schema as $field) {
        if (!is_array($field)) {
            continue;
        }
        $type = (string) ($field['type'] ?? 'text');
        $name = (string) ($field['name'] ?? '');
        if ($name === '' || in_array($type, ['info', 'divider'], true)) {
            continue;
        }
        $rawValue = $source[$name] ?? null;
        $value = is_array($rawValue) ? array_map(static fn($item): string => trim((string) $item), $rawValue) : trim((string) $rawValue);
        $required = !empty($field['required']);
        $empty = is_array($value) ? $value === [] : $value === '';
        if ($required && $empty) {
            $errors[$name] = 'Este campo es obligatorio.';
            continue;
        }
        if (!is_array($value) && $value !== '') {
            if ($type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$name] = 'Introduce un email válido.';
                continue;
            }
            if ($type === 'number' && !is_numeric($value)) {
                $errors[$name] = 'Introduce un número válido.';
                continue;
            }
        }
        $answers[$name] = $value;
    }
    return [$answers, $errors];
}

function formularios_submission_relation_meta(array $submission): array
{
    $label = 'Sin vincular';
    $class = ui_badge_classes('neutral', 'soft', 'md', true);

    if ((int) ($submission['client_id'] ?? 0) > 0) {
        $label = 'Cliente · ' . (string) ($submission['client_name'] ?? ('#' . $submission['client_id']));
        $class = ui_badge_classes('success', 'soft', 'md', true);
    } elseif ((int) ($submission['prospect_id'] ?? 0) > 0) {
        $label = 'Prospecto · ' . (string) ($submission['prospect_name'] ?? ('#' . $submission['prospect_id']));
        $class = ui_badge_classes('info', 'soft', 'md', true);
    } elseif ((string) ($submission['relation_status'] ?? '') === 'needs_review') {
        $label = 'Revisión';
        $class = ui_badge_classes('warning', 'soft', 'md', true);
    }

    return [
        'label' => $label,
        'class' => $class,
    ];
}

function formularios_notification_admin_url(PDO $pdo, int $submissionId = 0): string
{
    $relative = 'admin.php?view=formularios_submissions';
    if ($submissionId > 0) {
        $relative .= '&submission_id=' . $submissionId;
    }

    if (function_exists('app_absolute_url')) {
        return app_absolute_url($relative, $pdo);
    }

    return $relative;
}

function formularios_notification_submission_snapshot(PDO $pdo, int $submissionId): array
{
    $row = formularios_find_submission($pdo, $submissionId);
    if (!is_array($row) || $row === []) {
        return [];
    }

    $summary = json_decode((string) ($row['summary_json'] ?? '{}'), true);
    if (!is_array($summary)) {
        $summary = [];
    }

    $submitterName = trim((string) ($summary['name'] ?? ''));
    if ($submitterName === '') {
        $submitterName = trim((string) ($row['submitter_name'] ?? ''));
    }

    $submitterEmail = trim((string) ($summary['email'] ?? ''));
    if ($submitterEmail === '') {
        $submitterEmail = trim((string) ($row['submitter_email'] ?? ''));
    }

    return [
        'id' => (int) ($row['id'] ?? 0),
        'form_id' => (int) ($row['form_id'] ?? 0),
        'form_name' => trim((string) ($row['form_name'] ?? 'Formulario')),
        'status' => trim((string) ($row['status'] ?? 'received')),
        'source_label' => trim((string) ($row['source_label'] ?? '')),
        'submitter_name' => $submitterName,
        'submitter_email' => $submitterEmail,
        'submitted_at' => trim((string) ($row['submitted_at'] ?? '')),
        'assigned_user_name' => trim((string) ($row['assigned_user_name'] ?? '')),
        'client_name' => trim((string) ($row['client_name'] ?? '')),
        'prospect_name' => trim((string) ($row['prospect_name'] ?? '')),
    ];
}

function formularios_notification_staff_recipients(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("
            SELECT u.id, u.name, u.email, u.group_id
            FROM users u
            WHERE u.email IS NOT NULL
              AND TRIM(u.email) <> ''
              AND (u.status IS NULL OR LOWER(TRIM(u.status)) <> 'inactivo')
            ORDER BY u.id ASC
        ");
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable) {
        return [];
    }

    $out = [];
    foreach ($rows as $row) {
        $userId = (int) ($row['id'] ?? 0);
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($userId <= 0 || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $permissions = formularios_permissions($pdo, [
            'id' => $userId,
            'group_id' => isset($row['group_id']) ? (int) $row['group_id'] : null,
        ]);
        if (
            !$permissions['submissions_view']
            && !$permissions['submissions_edit']
            && !$permissions['submissions_delete']
            && !$permissions['submissions_gestionar']
        ) {
            continue;
        }

        $out[$userId] = [
            'id' => $userId,
            'name' => trim((string) ($row['name'] ?? 'Staff')),
            'email' => $email,
        ];
    }

    return array_values($out);
}

function formularios_outbound_email_enabled(): bool
{
    $flag = '';
    if (function_exists('app_env')) {
        $flag = trim((string) app_env('CRM_DISABLE_OUTBOUND_EMAIL', '0'));
    }
    if ($flag === '') {
        $flag = trim((string) getenv('CRM_DISABLE_OUTBOUND_EMAIL'));
    }

    return !in_array(strtolower($flag), ['1', 'true', 'yes', 'on'], true);
}

function formularios_log_mail_event(string $level, string $message, array $context = []): void
{
    if (function_exists('app_log')) {
        try {
            app_log()->log($level, $message, $context);
            return;
        } catch (Throwable) {
        }
    }

    $suffix = $context !== [] ? ' | ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
    error_log('[forms-mail][' . strtoupper($level) . '] ' . $message . $suffix);
}

function formularios_send_mail_safe(PDO $pdo, string $toEmail, string $subject, string $textBody, ?string $toName = null, ?string $htmlBody = null): void
{
    if (!formularios_outbound_email_enabled()) {
        formularios_log_mail_event('info', 'Correo saliente desactivado; no se encola notificación de formulario.', [
            'to_email' => $toEmail,
            'subject' => $subject,
        ]);
        return;
    }

    require_once dirname(__DIR__, 2) . '/src/Mail/smtp_mailer.php';

    if (function_exists('smtp_mailer_is_available') && !smtp_mailer_is_available($pdo)) {
        formularios_log_mail_event('warning', 'SMTP no disponible; no se envía notificación de formulario.', [
            'to_email' => $toEmail,
            'subject' => $subject,
        ]);
        return;
    }

    try {
        $result = smtp_mailer_transactional_send($pdo, $toEmail, $subject, $textBody, $htmlBody, $toName);
        if (!($result['ok'] ?? false)) {
            formularios_log_mail_event('error', 'No se pudo enviar notificación de formulario.', [
                'to_email' => $toEmail,
                'subject' => $subject,
                'error' => (string) ($result['error'] ?? 'unknown'),
            ]);
            return;
        }

        formularios_log_mail_event('info', 'Notificación de formulario aceptada por SMTP.', [
            'to_email' => $toEmail,
            'subject' => $subject,
            'message_id' => (string) ($result['message_id'] ?? ''),
        ]);
    } catch (Throwable $e) {
        formularios_log_mail_event('error', 'Excepción al enviar notificación de formulario.', [
            'to_email' => $toEmail,
            'subject' => $subject,
            'error' => $e->getMessage(),
        ]);
    }
}

function formularios_build_staff_submission_email_body(PDO $pdo, int $submissionId): string
{
    $snapshot = formularios_notification_submission_snapshot($pdo, $submissionId);
    if ($snapshot === []) {
        return 'Se ha recibido una nueva respuesta de formulario en el CRM.';
    }

    $relation = $snapshot['client_name'] !== ''
        ? 'Cliente: ' . $snapshot['client_name']
        : ($snapshot['prospect_name'] !== '' ? 'Prospecto: ' . $snapshot['prospect_name'] : 'Sin vincular');

    $lines = [
        'Se ha recibido una nueva respuesta de formulario en el CRM.',
        '',
        'Datos de la respuesta',
        '-------------------',
        'ID: #' . (int) ($snapshot['id'] ?? 0),
        'Formulario: ' . (string) ($snapshot['form_name'] ?? 'Formulario'),
        'Remitente: ' . ((string) ($snapshot['submitter_name'] ?? '') !== '' ? (string) $snapshot['submitter_name'] : 'Sin nombre'),
        'Correo: ' . ((string) ($snapshot['submitter_email'] ?? '') !== '' ? (string) $snapshot['submitter_email'] : 'Sin correo'),
        'Procedencia: ' . ((string) ($snapshot['source_label'] ?? '') !== '' ? (string) $snapshot['source_label'] : 'General'),
        $relation,
        'Asignado: ' . ((string) ($snapshot['assigned_user_name'] ?? '') !== '' ? (string) $snapshot['assigned_user_name'] : 'Sin asignar'),
        '',
        'Abrir respuestas:',
        formularios_notification_admin_url($pdo, (int) ($snapshot['id'] ?? 0)),
    ];

    return implode("\n", $lines);
}

function formularios_build_staff_submission_email_html(PDO $pdo, int $submissionId): string
{
    require_once dirname(__DIR__, 2) . '/src/Mail/system_mail_template.php';

    $snapshot = formularios_notification_submission_snapshot($pdo, $submissionId);
    $relationValue = 'Sin vincular';
    if ((string) ($snapshot['client_name'] ?? '') !== '') {
        $relationValue = 'Cliente: ' . (string) ($snapshot['client_name'] ?? '');
    } elseif ((string) ($snapshot['prospect_name'] ?? '') !== '') {
        $relationValue = 'Prospecto: ' . (string) ($snapshot['prospect_name'] ?? '');
    }

    return system_mail_render($pdo, [
        'eyebrow' => 'Formularios CRM',
        'title' => 'Nueva respuesta recibida',
        'lead' => 'Se ha registrado una nueva respuesta pública y ya está disponible en la bandeja de formularios del CRM.',
        'accent' => '#0f766e',
        'accent_soft' => '#ecfdf5',
        'cta_label' => 'Abrir respuestas en el CRM',
        'cta_url' => formularios_notification_admin_url($pdo, (int) ($snapshot['id'] ?? 0)),
        'summary_rows' => [
            ['label' => 'Respuesta', 'value' => '#' . (int) ($snapshot['id'] ?? 0)],
            ['label' => 'Formulario', 'value' => (string) ($snapshot['form_name'] ?? 'Formulario')],
            ['label' => 'Remitente', 'value' => (string) (($snapshot['submitter_name'] ?? '') !== '' ? $snapshot['submitter_name'] : 'Sin nombre')],
            ['label' => 'Correo', 'value' => (string) (($snapshot['submitter_email'] ?? '') !== '' ? $snapshot['submitter_email'] : 'Sin correo')],
            ['label' => 'Procedencia', 'value' => (string) (($snapshot['source_label'] ?? '') !== '' ? $snapshot['source_label'] : 'General')],
            ['label' => 'Relación', 'value' => $relationValue],
            ['label' => 'Asignado', 'value' => (string) (($snapshot['assigned_user_name'] ?? '') !== '' ? $snapshot['assigned_user_name'] : 'Sin asignar')],
        ],
        'footer_text' => 'Revisa la respuesta, clasifícala y vincúlala si hace falta.',
    ]);
}

function formularios_notify_new_submission(PDO $pdo, int $submissionId): void
{
    if ($submissionId <= 0) {
        return;
    }

    $snapshot = formularios_notification_submission_snapshot($pdo, $submissionId);
    if ($snapshot === []) {
        return;
    }

    $href = 'router.php?view=formularios_submissions';
    $message = 'Nueva respuesta en "' . (string) ($snapshot['form_name'] ?? 'Formulario') . '"';
    $meta = [
        'module' => 'formularios',
        'entity_type' => 'form_submission',
        'entity_id' => (int) ($snapshot['id'] ?? 0),
        'form_id' => (int) ($snapshot['form_id'] ?? 0),
        'submitted_at' => (string) ($snapshot['submitted_at'] ?? ''),
        'source' => 'forms:submission_received',
        // Este flujo ya encola el correo detallado de la respuesta.
        'skip_email' => true,
    ];

    foreach (formularios_notification_staff_recipients($pdo) as $recipient) {
        if (function_exists('core_notify')) {
            core_notify((int) ($recipient['id'] ?? 0), $message, 'info', $href, $meta);
        }

        formularios_send_mail_safe(
            $pdo,
            (string) ($recipient['email'] ?? ''),
            '[' . APP_NAME . '] Nueva respuesta de formulario | ' . (string) ($snapshot['form_name'] ?? 'Formulario'),
            formularios_build_staff_submission_email_body($pdo, $submissionId),
            (string) ($recipient['name'] ?? 'Staff'),
            formularios_build_staff_submission_email_html($pdo, $submissionId)
        );
    }
}

function formularios_find_user_email(PDO $pdo, int $userId): string
{
    if ($userId <= 0) {
        return '';
    }

    try {
        $stmt = $pdo->prepare('SELECT email FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $email = strtolower(trim((string) ($stmt->fetchColumn() ?: '')));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    } catch (Throwable) {
        return '';
    }
}

function formularios_find_user_name(PDO $pdo, int $userId): string
{
    if ($userId <= 0) {
        return '';
    }

    try {
        $stmt = $pdo->prepare('SELECT name FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        return trim((string) ($stmt->fetchColumn() ?: ''));
    } catch (Throwable) {
        return '';
    }
}

function formularios_notify_submission_assigned(PDO $pdo, int $submissionId, int $assignedUserId, int $actorUserId = 0): void
{
    if ($submissionId <= 0 || $assignedUserId <= 0) {
        return;
    }

    $snapshot = formularios_notification_submission_snapshot($pdo, $submissionId);
    if ($snapshot === []) {
        return;
    }

    $href = 'router.php?view=formularios_submissions';
    $actorName = $actorUserId > 0 ? formularios_find_user_name($pdo, $actorUserId) : '';
    $message = $actorName !== ''
        ? $actorName . ' te asignó una respuesta de "' . (string) ($snapshot['form_name'] ?? 'Formulario') . '"'
        : 'Se te asignó una respuesta de "' . (string) ($snapshot['form_name'] ?? 'Formulario') . '"';

    if (function_exists('core_notify')) {
        core_notify($assignedUserId, $message, 'info', $href, [
            'module' => 'formularios',
            'entity_type' => 'form_submission',
            'entity_id' => (int) ($snapshot['id'] ?? 0),
            'form_id' => (int) ($snapshot['form_id'] ?? 0),
            'source' => 'forms:submission_assigned',
            // A continuación se encola el correo detallado de asignación.
            'skip_email' => true,
        ]);
    }

    $email = formularios_find_user_email($pdo, $assignedUserId);
    if ($email === '') {
        return;
    }

    $assigneeName = formularios_find_user_name($pdo, $assignedUserId);
    $text = "Se te ha asignado una respuesta de formulario.\n\n"
        . 'Formulario: ' . (string) ($snapshot['form_name'] ?? 'Formulario') . "\n"
        . 'Remitente: ' . ((string) ($snapshot['submitter_name'] ?? '') !== '' ? (string) $snapshot['submitter_name'] : 'Sin nombre') . "\n"
        . 'Correo: ' . ((string) ($snapshot['submitter_email'] ?? '') !== '' ? (string) $snapshot['submitter_email'] : 'Sin correo') . "\n\n"
        . 'Abrir: ' . formularios_notification_admin_url($pdo, (int) ($snapshot['id'] ?? 0));

    $html = formularios_build_staff_submission_email_html($pdo, $submissionId);
    formularios_send_mail_safe(
        $pdo,
        $email,
        '[' . APP_NAME . '] Se te ha asignado una respuesta de formulario',
        $text,
        $assigneeName !== '' ? $assigneeName : null,
        $html
    );
}

function formularios_sync_submission_calendar_assignment(PDO $pdo, int $submissionId, ?int $assignedUserId): void
{
    $submission = formularios_find_submission($pdo, $submissionId);
    if (!$submission) {
        return;
    }

    $calendarEventId = (int) ($submission['calendar_event_id'] ?? 0);
    if ($calendarEventId <= 0) {
        return;
    }

    $assignedUserId = $assignedUserId !== null ? max(0, $assignedUserId) : 0;

    try {
        $driver = formularios_db_driver($pdo);
        $hasParticipants = formularios_table_exists($pdo, 'core_calendar_event_participants');
        if ($hasParticipants) {
            $pdo->prepare('DELETE FROM core_calendar_event_participants WHERE event_id = :event_id')->execute([
                ':event_id' => $calendarEventId,
            ]);

            if ($assignedUserId > 0) {
                $sql = $driver === 'sqlite'
                    ? 'INSERT INTO core_calendar_event_participants (event_id, user_id, role_label, created_at) VALUES (:event_id, :user_id, :role_label, CURRENT_TIMESTAMP)'
                    : 'INSERT INTO core_calendar_event_participants (event_id, user_id, role_label, created_at) VALUES (:event_id, :user_id, :role_label, CURRENT_TIMESTAMP)';
                $pdo->prepare($sql)->execute([
                    ':event_id' => $calendarEventId,
                    ':user_id' => $assignedUserId,
                    ':role_label' => 'Responsable',
                ]);
            }
        }

        if (formularios_table_exists($pdo, 'core_calendar_events') && formularios_column_exists($pdo, 'core_calendar_events', 'owner_user_id')) {
            $pdo->prepare('UPDATE core_calendar_events SET owner_user_id = :owner_user_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([
                ':owner_user_id' => $assignedUserId > 0 ? $assignedUserId : null,
                ':id' => $calendarEventId,
            ]);
        }
    } catch (Throwable $e) {
        error_log('formularios sync calendar assignment error: ' . $e->getMessage());
    }
}

function formularios_register_submission_calendar_event(PDO $pdo, int $submissionId): ?int
{
    if ($submissionId <= 0) {
        return null;
    }

    $submission = formularios_find_submission($pdo, $submissionId);
    if (!$submission) {
        return null;
    }

    $existingEventId = (int) ($submission['calendar_event_id'] ?? 0);
    if ($existingEventId > 0) {
        return $existingEventId;
    }

    if (!class_exists(\App\Application\Service\CalendarService::class)) {
        require_once dirname(__DIR__) . '/Application/Service/CalendarService.php';
    }

    $submittedAt = trim((string) ($submission['submitted_at'] ?? ''));
    if ($submittedAt === '') {
        $submittedAt = date('Y-m-d H:i:s');
    }

    $submitterName = trim((string) ($submission['submitter_name'] ?? ''));
    if ($submitterName === '') {
        $submitterName = trim((string) ($submission['submitter_email'] ?? 'Invitado'));
    }

    $descriptionParts = [
        'Nueva respuesta recibida desde un formulario público.',
        'Formulario: ' . (string) ($submission['form_name'] ?? 'Formulario'),
        'Remitente: ' . ($submitterName !== '' ? $submitterName : 'Sin nombre'),
        'Correo: ' . ((string) ($submission['submitter_email'] ?? '') !== '' ? (string) ($submission['submitter_email'] ?? '') : 'Sin correo'),
        'Procedencia: ' . ((string) ($submission['source_label'] ?? '') !== '' ? (string) ($submission['source_label'] ?? '') : 'General'),
    ];

    $payload = [
        'event_type' => 'note',
        'title' => 'Formulario recibido: ' . (string) ($submission['form_name'] ?? 'Formulario'),
        'description' => implode("\n", $descriptionParts),
        'start_at' => $submittedAt,
        'end_at' => date('Y-m-d H:i:s', strtotime($submittedAt . ' +1 hour') ?: time() + 3600),
        'color' => 'blue',
        'client_id' => (int) ($submission['client_id'] ?? 0),
        'prospect_id' => (int) ($submission['prospect_id'] ?? 0),
        'visibility_scope' => 'shared',
        'participant_ids' => (int) ($submission['assigned_user_id'] ?? 0) > 0 ? [(int) $submission['assigned_user_id']] : [],
    ];

    try {
        $service = new \App\Application\Service\CalendarService($pdo);
        $result = $service->createEvent($payload, (int) ($submission['assigned_user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            return null;
        }

        $calendarEventId = (int) (($result['data']['id'] ?? 0) ?: ($result['id'] ?? 0));
        if ($calendarEventId <= 0) {
            return null;
        }

        $pdo->prepare('UPDATE mod_form_submissions SET calendar_event_id = :calendar_event_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([
            ':calendar_event_id' => $calendarEventId,
            ':id' => $submissionId,
        ]);

        return $calendarEventId;
    } catch (Throwable $e) {
        error_log('formularios create calendar event error: ' . $e->getMessage());
        return null;
    }
}

function formularios_get_client_context_submissions(PDO $pdo, int $clientId): array
{
    $clientId = max(0, $clientId);
    if ($clientId <= 0) {
        return [];
    }

    $submissions = formularios_get_submissions($pdo, ['client_id' => $clientId]);

    try {
        $stmt = $pdo->prepare('SELECT converted_from_prospect_id FROM clients WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $clientId]);
        $convertedFromProspectId = (int) ($stmt->fetchColumn() ?: 0);
        if ($convertedFromProspectId > 0) {
            $prospectSubmissions = formularios_get_submissions($pdo, ['prospect_id' => $convertedFromProspectId]);
            $byId = [];
            foreach (array_merge($submissions, $prospectSubmissions) as $submission) {
                $submissionId = (int) ($submission['id'] ?? 0);
                if ($submissionId > 0) {
                    $byId[$submissionId] = $submission;
                }
            }
            $submissions = array_values($byId);
            usort($submissions, static function (array $a, array $b): int {
                $left = (string) ($a['updated_at'] ?? $a['submitted_at'] ?? '');
                $right = (string) ($b['updated_at'] ?? $b['submitted_at'] ?? '');
                return strcmp($right, $left);
            });
        }
    } catch (Throwable) {
    }

    return $submissions;
}

/**
 * Los tres estados de un formulario, con su tono y las dos formas de vestirlo.
 *
 * UN SOLO SITIO DECIDE EL COLOR. El listado pinta el mismo estado de dos
 * maneras segun el permiso: una insignia de solo lectura y una pildora
 * desplegable. La insignia ya salia de aqui; la pildora repetia los tres
 * colores a mano en el `<style>` de `views/formularios/manage.php`
 * -`rgba(148,163,184,.12)`, `rgba(16,185,129,.12)`, `rgba(245,158,11,.12)`-,
 * asi que el mismo formulario se veia de dos colores distintos segun quien lo
 * mirara y cambiar el tono exigia tocar dos ficheros.
 *
 *   `tone`   el tono semantico, que es el dato.
 *   `class`  la insignia entera -piel Y geometria- para el `<span>` de solo
 *            lectura.
 *   `skin`   SOLO el color, para el marcado que ya trae su propia caja. La
 *            pildora desplegable mide 152 px de ancho minimo y es una capsula
 *            de 10 px en versalitas: esa geometria se queda en la vista, tal
 *            y como pide `ui_badge_skin_classes()`.
 */
function formularios_form_status_options(): array
{
    $estados = [
        'draft' => ['label' => 'Borrador', 'tone' => 'slate'],
        'published' => ['label' => 'Publicado', 'tone' => 'emerald'],
        'archived' => ['label' => 'Archivado', 'tone' => 'amber'],
    ];

    $opciones = [];
    foreach ($estados as $clave => $estado) {
        $opciones[$clave] = [
            'label' => $estado['label'],
            'tone' => $estado['tone'],
            'class' => ui_badge_classes($estado['tone'], 'soft', 'sm'),
            'skin' => ui_badge_skin_classes($estado['tone'], 'soft'),
        ];
    }

    return $opciones;
}

function formularios_submission_status_options(?PDO $pdo = null): array
{
    if ($pdo instanceof PDO) {
        return formularios_get_submission_statuses($pdo);
    }

    $options = [];
    foreach (formularios_default_submission_status_seed() as $status) {
        $color = formularios_normalize_hex_color((string) $status['color']);
        $options[$status['key']] = [
            'id' => 0,
            'key' => $status['key'],
            'label' => $status['label'],
            'color' => $color,
            'sort_order' => (int) $status['sort_order'],
            'is_default' => !empty($status['is_default']),
            'is_system' => !empty($status['is_system']),
            'bg' => formularios_hex_to_rgba($color, 0.12),
            'border' => formularios_hex_to_rgba($color, 0.26),
        ];
    }
    return $options;
}

function formularios_business_identity(PDO $pdo): array
{
    $keys = ['business_name', 'business_email', 'business_phone'];
    $params = [];
    foreach ($keys as $index => $key) {
        $params[':k' . $index] = $key;
    }

    $data = [
        'business_name' => 'Tu negocio',
        'business_email' => '',
        'business_phone' => '',
    ];

    try {
        $stmt = $pdo->prepare('SELECT `key`, `value` FROM settings WHERE `key` IN (' . implode(', ', array_keys($params)) . ')');
        $stmt->execute($params);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $key = (string) ($row['key'] ?? '');
            if ($key !== '' && array_key_exists($key, $data)) {
                $value = trim((string) ($row['value'] ?? ''));
                if ($value !== '') {
                    $data[$key] = $value;
                }
            }
        }
    } catch (Throwable) {
    }

    return $data;
}

function formularios_build_public_invitation_email(PDO $pdo, array $form, string $publicUrl): array
{
    require_once dirname(__DIR__) . '/Mail/system_mail_template.php';

    $identity = formularios_business_identity($pdo);
    $businessName = trim((string) ($identity['business_name'] ?? 'Tu negocio'));
    $businessEmail = trim((string) ($identity['business_email'] ?? ''));
    $businessPhone = trim((string) ($identity['business_phone'] ?? ''));
    $formName = trim((string) ($form['name'] ?? 'Formulario'));
    $description = trim((string) ($form['description'] ?? ''));
    $subject = $businessName . ' te ha enviado un formulario';
    $textBody = "Hola,\n\n" .
        $businessName . " te ha enviado el formulario \"" . $formName . "\".\n\n" .
        ($description !== '' ? ($description . "\n\n") : '') .
        "Puedes completarlo desde este enlace:\n" .
        $publicUrl . "\n\n" .
        "Gracias.";

    $summaryRows = [
        ['label' => 'Formulario', 'value' => $formName !== '' ? $formName : 'Formulario'],
    ];
    if ($businessEmail !== '') {
        $summaryRows[] = ['label' => 'Email', 'value' => $businessEmail];
    }
    if ($businessPhone !== '') {
        $summaryRows[] = ['label' => 'Teléfono', 'value' => $businessPhone];
    }

    $htmlBody = system_mail_render($pdo, [
        'app_name' => $businessName !== '' ? $businessName : 'CRM',
        'eyebrow' => 'Formulario compartido',
        'title' => $businessName !== '' ? $businessName : 'Nuevo formulario',
        'lead' => 'Te han enviado un formulario para completar desde un enlace público seguro.',
        'intro_html' => ($description !== ''
            ? nl2br(system_mail_escape($description))
            : 'Pulsa en el botón para abrir el formulario y registrar tu respuesta.'),
        'cta_label' => 'Rellenar formulario',
        'cta_url' => $publicUrl,
        'secondary_cta_label' => 'Abrir enlace',
        'secondary_cta_url' => $publicUrl,
        'summary_rows' => $summaryRows,
        'badges' => [$formName !== '' ? $formName : 'Formulario'],
        'footer_text' => 'Este correo contiene un acceso directo al formulario público del CRM.',
    ]);

    return [
        'subject' => $subject,
        'text_body' => $textBody,
        'html_body' => $htmlBody,
    ];
}

function formularios_get_staff_users(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id, name, email FROM users ORDER BY name ASC');
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function formularios_update_form_meta(PDO $pdo, int $formId, array $payload): bool
{
    formularios_ensure_schema($pdo);
    if ($formId <= 0) {
        return false;
    }

    $allowedStatus = array_keys(formularios_form_status_options());
    $status = trim((string) ($payload['status'] ?? ''));
    $ownerUserId = isset($payload['owner_user_id']) ? (int) $payload['owner_user_id'] : null;
    $updatedBy = isset($payload['updated_by']) ? (int) $payload['updated_by'] : null;

    if ($status !== '' && !in_array($status, $allowedStatus, true)) {
        return false;
    }

    $stmt = $pdo->prepare('
        UPDATE mod_forms
        SET status = COALESCE(:status, status),
            owner_user_id = :owner_user_id,
            updated_by = :updated_by,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ');

    return $stmt->execute([
        ':status' => $status !== '' ? $status : null,
        ':owner_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
        ':updated_by' => $updatedBy > 0 ? $updatedBy : null,
        ':id' => $formId,
    ]);
}

function formularios_update_submission_meta(PDO $pdo, int $submissionId, array $payload, int $actorUserId = 0): bool
{
    formularios_ensure_schema($pdo);
    if ($submissionId <= 0) {
        return false;
    }

    $current = formularios_find_submission($pdo, $submissionId);
    if (!$current) {
        return false;
    }

    $allowedStatus = array_keys(formularios_submission_status_options($pdo));
    $statusProvided = array_key_exists('status', $payload);
    $assignedProvided = array_key_exists('assigned_user_id', $payload);
    $status = $statusProvided ? trim((string) ($payload['status'] ?? '')) : '';
    $assignedUserId = $assignedProvided ? (int) ($payload['assigned_user_id'] ?? 0) : null;

    if ($status !== '' && !in_array($status, $allowedStatus, true)) {
        return false;
    }

    if (!$statusProvided && !$assignedProvided) {
        return true;
    }

    $setParts = ['updated_at = CURRENT_TIMESTAMP'];
    $params = [':id' => $submissionId];

    $previousAssignedUserId = (int) ($current['assigned_user_id'] ?? 0);
    $nextAssignedUserId = $previousAssignedUserId;

    if ($statusProvided) {
        $setParts[] = 'status = :status';
        $params[':status'] = $status !== '' ? $status : (string) ($current['status'] ?? 'received');
    }

    if ($assignedProvided) {
        $setParts[] = 'assigned_user_id = :assigned_user_id';
        $params[':assigned_user_id'] = $assignedUserId > 0 ? $assignedUserId : null;
        $nextAssignedUserId = $assignedUserId > 0 ? $assignedUserId : 0;
    }

    $stmt = $pdo->prepare('UPDATE mod_form_submissions SET ' . implode(', ', $setParts) . ' WHERE id = :id');
    $ok = $stmt->execute($params);
    if (!$ok) {
        return false;
    }

    if ($assignedProvided) {
        formularios_sync_submission_calendar_assignment($pdo, $submissionId, $nextAssignedUserId > 0 ? $nextAssignedUserId : null);
        if ($nextAssignedUserId > 0 && $nextAssignedUserId !== $previousAssignedUserId) {
            formularios_notify_submission_assigned($pdo, $submissionId, $nextAssignedUserId, $actorUserId);
            formularios_fire_webhook_event('form.submission.assigned', [
                'submission' => formularios_webhook_submission_payload($pdo, $submissionId),
                'actor_user_id' => $actorUserId,
                'previous_assigned_user_id' => $previousAssignedUserId > 0 ? $previousAssignedUserId : null,
                'assigned_user_id' => $nextAssignedUserId,
            ]);
        }
    }

    formularios_fire_webhook_event('form.submission.updated', [
        'submission' => formularios_webhook_submission_payload($pdo, $submissionId),
        'actor_user_id' => $actorUserId,
        'changes' => [
            'status' => $statusProvided ? ($params[':status'] ?? (string) ($current['status'] ?? 'received')) : null,
            'assigned_user_id' => $assignedProvided ? ($nextAssignedUserId > 0 ? $nextAssignedUserId : null) : null,
        ],
    ]);

    return true;
}

function formularios_link_submission_entity(PDO $pdo, int $submissionId, string $entityType, int $entityId, int $actorUserId = 0): bool
{
    formularios_ensure_schema($pdo);

    if ($submissionId <= 0 || $entityId <= 0) {
        return false;
    }

    $submission = formularios_find_submission($pdo, $submissionId);
    if (!$submission) {
        return false;
    }

    $entityType = strtolower(trim($entityType));
    if ($entityType === 'client') {
        $check = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
        $check->execute([':id' => $entityId]);
        if (!$check->fetchColumn()) {
            return false;
        }
        $stmt = $pdo->prepare('
            UPDATE mod_form_submissions
            SET client_id = :entity_id,
                prospect_id = NULL,
                relation_status = :relation_status,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $ok = $stmt->execute([
            ':id' => $submissionId,
            ':entity_id' => $entityId,
            ':relation_status' => 'linked_client',
        ]);
        if ($ok) {
            formularios_fire_webhook_event('form.submission.linked', [
                'submission' => formularios_webhook_submission_payload($pdo, $submissionId),
                'actor_user_id' => $actorUserId,
                'entity_type' => 'client',
                'entity_id' => $entityId,
            ]);
        }
        return $ok;
    }

    if ($entityType === 'prospect') {
        $check = $pdo->prepare('SELECT id FROM prospects WHERE id = :id LIMIT 1');
        $check->execute([':id' => $entityId]);
        if (!$check->fetchColumn()) {
            return false;
        }
        $stmt = $pdo->prepare('
            UPDATE mod_form_submissions
            SET prospect_id = :entity_id,
                client_id = NULL,
                relation_status = :relation_status,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $ok = $stmt->execute([
            ':id' => $submissionId,
            ':entity_id' => $entityId,
            ':relation_status' => 'linked_prospect',
        ]);
        if ($ok) {
            formularios_fire_webhook_event('form.submission.linked', [
                'submission' => formularios_webhook_submission_payload($pdo, $submissionId),
                'actor_user_id' => $actorUserId,
                'entity_type' => 'prospect',
                'entity_id' => $entityId,
            ]);
        }
        return $ok;
    }

    return false;
}

function formularios_render_answer_value(string $type, $value, array $field = []): string
{
    if (is_array($value)) {
        $items = array_values(array_filter(array_map(static fn($item): string => trim((string) $item), $value), static fn(string $item): bool => $item !== ''));
        if ($items === []) {
            return '<span class="text-slate-400">Sin respuesta</span>';
        }
        $html = '<div class="flex flex-wrap gap-2">';
        foreach ($items as $item) {
            $html .= '<span class="' . ui_badge_classes('neutral', 'soft', 'lg', true) . '">' . htmlspecialchars($item) . '</span>';
        }
        $html .= '</div>';
        return $html;
    }

    $text = trim((string) $value);
    if ($text === '') {
        return '<span class="text-slate-400">Sin respuesta</span>';
    }

    return match ($type) {
        'textarea' => '<div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm text-slate-700 whitespace-pre-wrap">' . nl2br(htmlspecialchars($text)) . '</div>',
        'email' => '<a class="text-sm font-medium text-indigo-700 hover:text-indigo-900" href="mailto:' . htmlspecialchars($text) . '">' . htmlspecialchars($text) . '</a>',
        'phone' => '<a class="text-sm font-medium text-indigo-700 hover:text-indigo-900" href="tel:' . htmlspecialchars($text) . '">' . htmlspecialchars($text) . '</a>',
        default => '<p class="text-sm text-slate-800">' . htmlspecialchars($text) . '</p>',
    };
}

function formularios_render_submission_detail_html(array $submission): string
{
    $schema = json_decode((string) ($submission['schema_snapshot_json'] ?? '[]'), true);
    if (!is_array($schema)) {
        $schema = [];
    }
    $answers = json_decode((string) ($submission['answers_json'] ?? '{}'), true);
    if (!is_array($answers)) {
        $answers = [];
    }
    $summary = json_decode((string) ($submission['summary_json'] ?? '{}'), true);
    if (!is_array($summary)) {
        $summary = [];
    }

    $relation = formularios_submission_relation_meta($submission);

    ob_start();
    ?>
    <div class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="label-mono text-[10px] text-secondary uppercase">Respuesta recibida</p>
                    <h3 class="text-xl font-bold text-primary mt-2"><?php echo htmlspecialchars((string) ($submission['form_name'] ?? 'Formulario')); ?></h3>
                    <p class="text-sm text-secondary mt-2"><?php echo htmlspecialchars((string) ($submission['submitted_at'] ?? '')); ?></p>
                </div>
                <span class="<?php echo htmlspecialchars($relation['class']); ?>">
                    <?php echo htmlspecialchars($relation['label']); ?>
                </span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-5">
                <article class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Nombre</p>
                    <p class="text-sm font-medium text-primary mt-2"><?php echo htmlspecialchars((string) (($summary['name'] ?? '') !== '' ? $summary['name'] : ($submission['submitter_name'] ?? '---'))); ?></p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Email</p>
                    <p class="text-sm font-medium text-primary mt-2"><?php echo htmlspecialchars((string) ($submission['submitter_email'] ?? '---')); ?></p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Procedencia</p>
                    <p class="text-sm font-medium text-primary mt-2"><?php echo htmlspecialchars((string) (($submission['source_label'] ?? '') !== '' ? $submission['source_label'] : 'General')); ?></p>
                </article>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 space-y-4">
            <div>
                <p class="label-mono text-[10px] text-secondary uppercase">Respuestas</p>
                <h4 class="text-lg font-semibold text-primary mt-2">Detalle del envío</h4>
            </div>
            <div class="space-y-4">
                <?php foreach ($schema as $field): ?>
                    <?php
                    if (!is_array($field)) {
                        continue;
                    }
                    $type = (string) ($field['type'] ?? 'text');
                    if ($type === 'divider') {
                        ?>
                        <div class="pt-2">
                            <p class="text-base font-semibold text-primary"><?php echo htmlspecialchars((string) ($field['label'] ?? 'Sección')); ?></p>
                            <div class="h-px bg-slate-200 mt-2"></div>
                        </div>
                        <?php
                        continue;
                    }
                    if ($type === 'info') {
                        ?>
                        <div class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                            <?php echo nl2br(htmlspecialchars((string) ($field['content'] ?? ''))); ?>
                        </div>
                        <?php
                        continue;
                    }
                    $fieldName = (string) ($field['name'] ?? '');
                    $value = $fieldName !== '' ? ($answers[$fieldName] ?? null) : null;
                    ?>
                    <article class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-primary"><?php echo htmlspecialchars((string) ($field['label'] ?? 'Campo')); ?></p>
                                <?php if ((string) ($field['help_text'] ?? '') !== ''): ?>
                                    <p class="text-xs text-secondary mt-1"><?php echo htmlspecialchars((string) $field['help_text']); ?></p>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($field['required'])): ?>
                                <span class="<?php echo ui_badge_classes('danger', 'soft', 'md'); ?>">Obligatorio</span>
                            <?php endif; ?>
                        </div>
                        <div class="mt-3">
                            <?php echo formularios_render_answer_value($type, $value, $field); ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5">
            <p class="label-mono text-[10px] text-secondary uppercase">Trazabilidad</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-4">
                <article class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Estado de relación</p>
                    <p class="text-sm font-medium text-primary mt-2"><?php echo htmlspecialchars((string) ($submission['relation_status'] ?? 'unmatched')); ?></p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">User agent</p>
                    <p class="text-sm text-slate-700 mt-2 break-words"><?php echo htmlspecialchars((string) (($submission['user_agent'] ?? '') !== '' ? $submission['user_agent'] : '---')); ?></p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Landing</p>
                    <p class="text-sm text-slate-700 mt-2 break-words"><?php echo htmlspecialchars((string) (($submission['landing_url'] ?? '') !== '' ? $submission['landing_url'] : '---')); ?></p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Referrer</p>
                    <p class="text-sm text-slate-700 mt-2 break-words"><?php echo htmlspecialchars((string) (($submission['referrer_url'] ?? '') !== '' ? $submission['referrer_url'] : '---')); ?></p>
                </article>
            </div>
        </section>
    </div>
    <?php

    return (string) ob_get_clean();
}

function formularios_pdf_safe_text(mixed $value): string
{
    if (is_array($value)) {
        $parts = array_values(array_filter(array_map(static fn($item): string => trim((string) $item), $value), static fn(string $item): bool => $item !== ''));
        return implode(', ', $parts);
    }
    if (is_bool($value)) {
        return $value ? 'Si' : 'No';
    }
    if ($value === null) {
        return '';
    }
    return trim((string) $value);
}

function formularios_pdf_normalize_line(string $line): string
{
    $line = str_replace(["\r\n", "\r"], "\n", $line);
    $line = preg_replace('/\s+/u', ' ', $line) ?? $line;
    $line = trim($line);
    if ($line === '') {
        return '';
    }

    $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $line);
    if (!is_string($converted) || $converted === '') {
        $converted = preg_replace('/[^\x20-\x7E]/', '', $line) ?? '';
    }

    return trim($converted);
}

function formularios_pdf_wrap_text(string $text, int $maxChars = 92): array
{
    $text = trim($text);
    if ($text === '') {
        return [''];
    }

    $paragraphs = preg_split("/\n+/", str_replace(["\r\n", "\r"], "\n", $text)) ?: [$text];
    $lines = [];
    foreach ($paragraphs as $paragraph) {
        $clean = formularios_pdf_normalize_line($paragraph);
        if ($clean === '') {
            $lines[] = '';
            continue;
        }

        $current = '';
        foreach (preg_split('/\s+/', $clean) ?: [] as $word) {
            if ($current === '') {
                $current = $word;
                continue;
            }
            if (strlen($current . ' ' . $word) <= $maxChars) {
                $current .= ' ' . $word;
                continue;
            }
            $lines[] = $current;
            $current = $word;
        }
        if ($current !== '') {
            $lines[] = $current;
        }
    }

    return $lines === [] ? [''] : $lines;
}

function formularios_pdf_escape(string $value): string
{
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
}

function formularios_build_submission_pdf_lines(array $submission): array
{
    $schema = json_decode((string) ($submission['schema_snapshot_json'] ?? '[]'), true);
    if (!is_array($schema)) {
        $schema = [];
    }
    $answers = json_decode((string) ($submission['answers_json'] ?? '{}'), true);
    if (!is_array($answers)) {
        $answers = [];
    }
    $summary = json_decode((string) ($submission['summary_json'] ?? '{}'), true);
    if (!is_array($summary)) {
        $summary = [];
    }

    $lines = [];
    $lines[] = strtoupper(formularios_pdf_normalize_line((string) ($submission['form_name'] ?? 'Formulario')));
    $lines[] = 'Respuesta #' . (int) ($submission['id'] ?? 0);
    $lines[] = 'Fecha: ' . formularios_pdf_normalize_line((string) ($submission['submitted_at'] ?? ''));
    $lines[] = 'Remitente: ' . formularios_pdf_normalize_line((string) (($summary['name'] ?? '') !== '' ? $summary['name'] : ($submission['submitter_name'] ?? 'Sin nombre')));
    $lines[] = 'Correo: ' . formularios_pdf_normalize_line((string) ($submission['submitter_email'] ?? 'Sin correo'));
    $lines[] = 'Procedencia: ' . formularios_pdf_normalize_line((string) (($submission['source_label'] ?? '') !== '' ? $submission['source_label'] : 'General'));
    $lines[] = 'Asignado a: ' . formularios_pdf_normalize_line((string) ($submission['assigned_user_name'] ?? 'Sin asignar'));
    if ((int) ($submission['client_id'] ?? 0) > 0) {
        $lines[] = 'Relacion CRM: Cliente - ' . formularios_pdf_normalize_line((string) ($submission['client_name'] ?? ''));
    } elseif ((int) ($submission['prospect_id'] ?? 0) > 0) {
        $lines[] = 'Relacion CRM: Prospecto - ' . formularios_pdf_normalize_line((string) ($submission['prospect_name'] ?? ''));
    } else {
        $lines[] = 'Relacion CRM: Sin vincular';
    }
    $lines[] = '';
    $lines[] = 'PREGUNTAS Y RESPUESTAS';
    $lines[] = '';

    foreach ($schema as $field) {
        if (!is_array($field)) {
            continue;
        }
        $type = strtolower(trim((string) ($field['type'] ?? 'text')));
        if ($type === 'divider') {
            $lines[] = '--- ' . formularios_pdf_normalize_line((string) ($field['label'] ?? 'Seccion')) . ' ---';
            $lines[] = '';
            continue;
        }
        if ($type === 'info') {
            $content = formularios_pdf_normalize_line((string) ($field['content'] ?? ''));
            if ($content !== '') {
                $lines[] = '[INFO] ' . $content;
                $lines[] = '';
            }
            continue;
        }

        $name = (string) ($field['name'] ?? '');
        $label = formularios_pdf_normalize_line((string) ($field['label'] ?? 'Campo'));
        $value = $name !== '' ? ($answers[$name] ?? null) : null;
        $valueText = formularios_pdf_safe_text($value);
        if ($valueText === '') {
            $valueText = 'Sin respuesta';
        }

        $lines[] = $label . (!empty($field['required']) ? ' *' : '');
        $help = formularios_pdf_normalize_line((string) ($field['help_text'] ?? ''));
        if ($help !== '') {
            $lines[] = 'Ayuda: ' . $help;
        }
        foreach (formularios_pdf_wrap_text(formularios_pdf_normalize_line($valueText)) as $wrappedLine) {
            $lines[] = '  ' . $wrappedLine;
        }
        $lines[] = '';
    }

    return $lines;
}

function formularios_render_submission_pdf_binary(array $submission): string
{
    $lines = formularios_build_submission_pdf_lines($submission);
    $pageLineLimit = 48;
    $chunks = array_chunk($lines, $pageLineLimit);
    if ($chunks === []) {
        $chunks = [['Formulario sin contenido']];
    }

    $objects = [];
    $pageIds = [];
    $contentIds = [];
    $nextId = 1;
    $catalogId = $nextId++;
    $pagesId = $nextId++;

    foreach ($chunks as $chunk) {
        $pageIds[] = $nextId++;
        $contentIds[] = $nextId++;
    }

    $fontId = $nextId++;
    $objects[$catalogId] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';
    $objects[$pagesId] = '<< /Type /Pages /Count ' . count($pageIds) . ' /Kids [ ' . implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $pageIds)) . ' ] >>';

    foreach ($chunks as $index => $chunk) {
        $contentLines = ['BT', '/F1 11 Tf', '14 TL', '42 800 Td'];
        foreach ($chunk as $lineIndex => $line) {
            $safe = formularios_pdf_escape(formularios_pdf_normalize_line((string) $line));
            if ($lineIndex > 0) {
                $contentLines[] = 'T*';
            }
            $contentLines[] = '(' . $safe . ') Tj';
        }
        $contentLines[] = 'ET';
        $contentStream = implode("\n", $contentLines);
        $objects[$contentIds[$index]] = '<< /Length ' . strlen($contentStream) . " >>\nstream\n" . $contentStream . "\nendstream";
        $objects[$pageIds[$index]] = '<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ' . $fontId . ' 0 R >> >> /Contents ' . $contentIds[$index] . ' 0 R >>';
    }

    $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
    ksort($objects);

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $maxId = max(array_keys($objects));
    $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= $maxId; $i++) {
        $pdf .= sprintf('%010d 00000 n ', (int) ($offsets[$i] ?? 0)) . "\n";
    }
    $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root " . $catalogId . " 0 R >>\n";
    $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";

    return $pdf;
}

function formularios_submission_pdf_relative_path(int $submissionId): string
{
    return 'uploads/formularios/' . date('Y') . '/' . date('m') . '/submission-' . $submissionId . '.pdf';
}

function formularios_submission_pdf_url(string $relativePath, ?PDO $pdo = null): string
{
    $relativePath = ltrim(trim($relativePath), '/');
    return $relativePath !== '' ? app_absolute_url($relativePath, $pdo) : '';
}

function formularios_generate_submission_pdf(PDO $pdo, int $submissionId, bool $force = false): ?array
{
    formularios_ensure_schema($pdo);
    $submission = formularios_find_submission($pdo, $submissionId);
    if (!$submission) {
        return null;
    }

    $existingPath = trim((string) ($submission['pdf_path'] ?? ''));
    $projectRoot = dirname(__DIR__, 2);
    if (!$force && $existingPath !== '' && is_file($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $existingPath))) {
        return [
            'path' => $existingPath,
            'url' => formularios_submission_pdf_url($existingPath, $pdo),
        ];
    }

    require_once dirname(__DIR__) . '/Storage/StorageManager.php';

    $relativePath = formularios_submission_pdf_relative_path($submissionId);
    $tmpPath = tempnam(sys_get_temp_dir(), 'frm_pdf_');
    if (!is_string($tmpPath) || $tmpPath === '') {
        return null;
    }

    try {
        $binary = formularios_render_submission_pdf_binary($submission);
        if (file_put_contents($tmpPath, $binary) === false) {
            @unlink($tmpPath);
            return null;
        }

        $storage = new \App\Storage\StorageManager($pdo, $projectRoot);
        if (!$storage->driver()->storeUploadedFile($tmpPath, $relativePath, false)) {
            @unlink($tmpPath);
            return null;
        }

        $stmt = $pdo->prepare('UPDATE mod_form_submissions SET pdf_path = :pdf_path, pdf_generated_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([
            ':pdf_path' => $relativePath,
            ':id' => $submissionId,
        ]);

        return [
            'path' => $relativePath,
            'url' => formularios_submission_pdf_url($relativePath, $pdo),
        ];
    } catch (Throwable $e) {
        @unlink($tmpPath);
        error_log('formularios pdf generation error: ' . $e->getMessage());
        return null;
    }
}
