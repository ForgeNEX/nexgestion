<?php

declare(strict_types=1);

if (!function_exists('prospect_ads_google_allowed_prospect_statuses')) {
    function prospect_ads_google_allowed_prospect_statuses(): array
    {
        return ['nuevo', 'contactado', 'calificado', 'descartado'];
    }
}

if (!function_exists('prospect_ads_google_generate_key')) {
    function prospect_ads_google_generate_key(): array
    {
        $body = bin2hex(random_bytes(20));
        $key = 'gads_' . $body;
        return [
            'key' => $key,
            'prefix' => substr($body, 0, 10),
            'hash' => hash('sha256', $key),
        ];
    }
}

if (!function_exists('prospect_ads_google_base_url')) {
    function prospect_ads_google_base_url(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return '';
        }
        return $scheme . '://' . $host . rtrim(app_base_path(), '/');
    }
}

if (!function_exists('prospect_ads_google_webhook_url')) {
    function prospect_ads_google_webhook_url(): string
    {
        return rtrim(prospect_ads_google_base_url(), '/') . '/api/v1/integrations/google-ads/lead';
    }
}

if (!function_exists('prospect_ads_google_ensure_tables')) {
    function prospect_ads_google_ensure_tables(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $isSqlite = $driver === 'sqlite';

        if ($isSqlite) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS core_ads_lead_sources (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                provider TEXT NOT NULL DEFAULT 'google_ads',
                name TEXT NOT NULL,
                webhook_key_prefix TEXT NULL,
                webhook_key_hash TEXT NULL,
                google_form_id TEXT NULL,
                google_campaign_id TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                auto_create INTEGER NOT NULL DEFAULT 1,
                default_prospect_status TEXT NOT NULL DEFAULT 'nuevo',
                default_tags_text TEXT NULL,
                notes TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )");
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_core_ads_lead_sources_key_hash ON core_ads_lead_sources(webhook_key_hash)");

            $pdo->exec("CREATE TABLE IF NOT EXISTS core_ads_leads_inbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                source_id INTEGER NULL,
                provider TEXT NOT NULL DEFAULT 'google_ads',
                lead_external_id TEXT NULL,
                external_form_id TEXT NULL,
                external_campaign_id TEXT NULL,
                google_key_prefix TEXT NULL,
                is_test INTEGER NOT NULL DEFAULT 0,
                lead_submit_time TEXT NULL,
                lead_stage TEXT NULL,
                lead_source TEXT NULL,
                full_name TEXT NULL,
                first_name TEXT NULL,
                last_name TEXT NULL,
                email TEXT NULL,
                phone TEXT NULL,
                company_name TEXT NULL,
                job_title TEXT NULL,
                street_address TEXT NULL,
                city TEXT NULL,
                region TEXT NULL,
                postal_code TEXT NULL,
                country TEXT NULL,
                gcl_id TEXT NULL,
                raw_payload_json TEXT NOT NULL DEFAULT '{}',
                normalized_json TEXT NOT NULL DEFAULT '{}',
                inbox_status TEXT NOT NULL DEFAULT 'pending',
                prospect_id INTEGER NULL,
                error_message TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(provider, lead_external_id)
            )");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_core_ads_leads_inbox_source_status ON core_ads_leads_inbox(source_id, inbox_status)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_core_ads_leads_inbox_prospect ON core_ads_leads_inbox(prospect_id)");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS core_ads_lead_sources (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                provider VARCHAR(40) NOT NULL DEFAULT 'google_ads',
                name VARCHAR(180) NOT NULL,
                webhook_key_prefix VARCHAR(32) NULL,
                webhook_key_hash VARCHAR(64) NULL,
                google_form_id VARCHAR(80) NULL,
                google_campaign_id VARCHAR(80) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                auto_create TINYINT(1) NOT NULL DEFAULT 1,
                default_prospect_status VARCHAR(20) NOT NULL DEFAULT 'nuevo',
                default_tags_text TEXT NULL,
                notes TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_core_ads_lead_sources_key_hash (webhook_key_hash)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $pdo->exec("CREATE TABLE IF NOT EXISTS core_ads_leads_inbox (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                source_id INT UNSIGNED NULL,
                provider VARCHAR(40) NOT NULL DEFAULT 'google_ads',
                lead_external_id VARCHAR(120) NULL,
                external_form_id VARCHAR(80) NULL,
                external_campaign_id VARCHAR(80) NULL,
                google_key_prefix VARCHAR(32) NULL,
                is_test TINYINT(1) NOT NULL DEFAULT 0,
                lead_submit_time VARCHAR(40) NULL,
                lead_stage VARCHAR(80) NULL,
                lead_source VARCHAR(80) NULL,
                full_name VARCHAR(190) NULL,
                first_name VARCHAR(120) NULL,
                last_name VARCHAR(120) NULL,
                email VARCHAR(190) NULL,
                phone VARCHAR(60) NULL,
                company_name VARCHAR(190) NULL,
                job_title VARCHAR(190) NULL,
                street_address VARCHAR(255) NULL,
                city VARCHAR(120) NULL,
                region VARCHAR(120) NULL,
                postal_code VARCHAR(40) NULL,
                country VARCHAR(120) NULL,
                gcl_id VARCHAR(190) NULL,
                raw_payload_json LONGTEXT NOT NULL,
                normalized_json LONGTEXT NOT NULL,
                inbox_status VARCHAR(30) NOT NULL DEFAULT 'pending',
                prospect_id INT UNSIGNED NULL,
                error_message TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_core_ads_leads_ext (provider, lead_external_id),
                KEY idx_core_ads_leads_source_status (source_id, inbox_status),
                KEY idx_core_ads_leads_prospect (prospect_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        $done = true;
    }
}

if (!function_exists('prospect_ads_google_normalize_payload')) {
    function prospect_ads_google_normalize_payload(array $payload): array
    {
        $cols = [];
        foreach ((array) ($payload['user_column_data'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $columnId = strtoupper(trim((string) ($row['column_id'] ?? '')));
            if ($columnId === '') {
                continue;
            }
            $cols[$columnId] = trim((string) ($row['string_value'] ?? ''));
        }

        $firstName = trim((string) ($cols['FIRST_NAME'] ?? ''));
        $lastName = trim((string) ($cols['LAST_NAME'] ?? ''));
        $fullName = trim((string) ($cols['FULL_NAME'] ?? trim($firstName . ' ' . $lastName)));
        if ($fullName === '') {
            $fullName = trim((string) ($cols['COMPANY_NAME'] ?? 'Lead Google Ads'));
        }

        return [
            'lead_external_id' => trim((string) ($payload['lead_id'] ?? '')),
            'external_form_id' => trim((string) ($payload['form_id'] ?? '')),
            'external_campaign_id' => trim((string) ($payload['campaign_id'] ?? '')),
            'google_key' => trim((string) ($payload['google_key'] ?? '')),
            'google_key_prefix' => substr(trim((string) ($payload['google_key'] ?? '')), 0, 15),
            'is_test' => !empty($payload['is_test']) ? 1 : 0,
            'lead_submit_time' => trim((string) ($payload['lead_submit_time'] ?? '')),
            'lead_stage' => trim((string) ($payload['lead_stage'] ?? '')),
            'lead_source' => trim((string) ($payload['lead_source'] ?? '')),
            'gcl_id' => trim((string) ($payload['gcl_id'] ?? '')),
            'full_name' => $fullName,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => strtolower(trim((string) (($cols['EMAIL'] ?? '') !== '' ? $cols['EMAIL'] : ($cols['WORK_EMAIL'] ?? '')))),
            'phone' => trim((string) (($cols['PHONE_NUMBER'] ?? '') !== '' ? $cols['PHONE_NUMBER'] : ($cols['WORK_PHONE'] ?? ''))),
            'company_name' => trim((string) ($cols['COMPANY_NAME'] ?? '')),
            'job_title' => trim((string) ($cols['JOB_TITLE'] ?? '')),
            'street_address' => trim((string) ($cols['STREET_ADDRESS'] ?? '')),
            'city' => trim((string) ($cols['CITY'] ?? '')),
            'region' => trim((string) ($cols['REGION'] ?? '')),
            'postal_code' => trim((string) ($cols['POSTAL_CODE'] ?? '')),
            'country' => trim((string) ($cols['COUNTRY'] ?? '')),
            'user_fields' => $cols,
        ];
    }
}

if (!function_exists('prospect_ads_google_source_by_key')) {
    function prospect_ads_google_source_by_key(PDO $pdo, string $googleKey, string $formId = '', string $campaignId = ''): ?array
    {
        prospect_ads_google_ensure_tables($pdo);
        $hash = hash('sha256', $googleKey);
        $stmt = $pdo->prepare("SELECT * FROM core_ads_lead_sources WHERE provider = 'google_ads' AND webhook_key_hash = :hash AND is_active = 1 ORDER BY id DESC");
        $stmt->execute([':hash' => $hash]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $sourceForm = trim((string) ($row['google_form_id'] ?? ''));
            $sourceCampaign = trim((string) ($row['google_campaign_id'] ?? ''));
            if ($sourceForm !== '' && $formId !== '' && $sourceForm !== $formId) {
                continue;
            }
            if ($sourceCampaign !== '' && $campaignId !== '' && $sourceCampaign !== $campaignId) {
                continue;
            }
            return $row;
        }
        return null;
    }
}

if (!function_exists('prospect_ads_google_parse_tags')) {
    function prospect_ads_google_parse_tags(string $raw): array
    {
        $parts = preg_split('/[,\n;]+/', $raw) ?: [];
        $tags = [];
        foreach ($parts as $part) {
            $tag = trim((string) $part);
            if ($tag === '') {
                continue;
            }
            $tags[mb_strtolower($tag, 'UTF-8')] = $tag;
        }
        return array_values($tags);
    }
}

if (!function_exists('prospect_ads_google_ensure_labels')) {
    function prospect_ads_google_ensure_labels(PDO $pdo, array $tags): array
    {
        $ids = [];
        $select = $pdo->prepare('SELECT id FROM prospect_labels WHERE LOWER(name) = LOWER(:name) LIMIT 1');
        $insert = $pdo->prepare('INSERT INTO prospect_labels (name, color) VALUES (:name, :color)');
        foreach ($tags as $tag) {
            $tag = trim((string) $tag);
            if ($tag === '') {
                continue;
            }
            $select->execute([':name' => $tag]);
            $id = (int) ($select->fetchColumn() ?: 0);
            if ($id <= 0) {
                $insert->execute([':name' => $tag, ':color' => '#2563EB']);
                $id = (int) $pdo->lastInsertId();
            }
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
    }
}

if (!function_exists('prospect_ads_google_create_prospect_from_inbox')) {
    function prospect_ads_google_create_prospect_from_inbox(PDO $pdo, int $leadId): array
    {
        prospect_ads_google_ensure_tables($pdo);
        $stmt = $pdo->prepare("SELECT l.*, s.name AS source_name, s.default_prospect_status, s.default_tags_text FROM core_ads_leads_inbox l LEFT JOIN core_ads_lead_sources s ON s.id = l.source_id WHERE l.id = :id LIMIT 1");
        $stmt->execute([':id' => $leadId]);
        $lead = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$lead) {
            return ['ok' => false, 'error' => 'Lead publicitario no encontrado.'];
        }
        if ((string) ($lead['inbox_status'] ?? '') === 'discarded') {
            return ['ok' => false, 'error' => 'El lead está descartado.'];
        }
        if ((int) ($lead['prospect_id'] ?? 0) > 0 && (string) ($lead['inbox_status'] ?? '') === 'prospect_created') {
            return ['ok' => true, 'prospect_id' => (int) $lead['prospect_id'], 'status' => 'existing'];
        }

        $email = strtolower(trim((string) ($lead['email'] ?? '')));
        $phone = trim((string) ($lead['phone'] ?? ''));
        if ($email !== '') {
            $dup = $pdo->prepare('SELECT id FROM prospects WHERE email = :email LIMIT 1');
            $dup->execute([':email' => $email]);
            $existingId = (int) ($dup->fetchColumn() ?: 0);
            if ($existingId > 0) {
                $pdo->prepare("UPDATE core_ads_leads_inbox SET prospect_id = :prospect_id, inbox_status = 'duplicate', error_message = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                    ->execute([':prospect_id' => $existingId, ':id' => $leadId]);
                return ['ok' => true, 'prospect_id' => $existingId, 'status' => 'duplicate'];
            }
        }
        if ($phone !== '') {
            $dup = $pdo->prepare('SELECT id FROM prospects WHERE phone = :phone LIMIT 1');
            $dup->execute([':phone' => $phone]);
            $existingId = (int) ($dup->fetchColumn() ?: 0);
            if ($existingId > 0) {
                $pdo->prepare("UPDATE core_ads_leads_inbox SET prospect_id = :prospect_id, inbox_status = 'duplicate', error_message = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                    ->execute([':prospect_id' => $existingId, ':id' => $leadId]);
                return ['ok' => true, 'prospect_id' => $existingId, 'status' => 'duplicate'];
            }
        }

        $status = strtolower(trim((string) ($lead['default_prospect_status'] ?? 'nuevo')));
        if (!in_array($status, prospect_ads_google_allowed_prospect_statuses(), true)) {
            $status = 'nuevo';
        }
        $sourceName = trim((string) ($lead['source_name'] ?? 'Google Ads'));
        $leadSource = 'google_ads';
        if ($sourceName !== '') {
            $leadSource .= ':' . $sourceName;
        }
        $notes = ['Lead recibido desde Google Ads.'];
        if (trim((string) ($lead['external_campaign_id'] ?? '')) !== '') {
            $notes[] = 'Campaign ID: ' . trim((string) $lead['external_campaign_id']);
        }
        if (trim((string) ($lead['external_form_id'] ?? '')) !== '') {
            $notes[] = 'Form ID: ' . trim((string) $lead['external_form_id']);
        }
        if (trim((string) ($lead['gcl_id'] ?? '')) !== '') {
            $notes[] = 'GCLID: ' . trim((string) $lead['gcl_id']);
        }

        $prospectType = trim((string) ($lead['company_name'] ?? '')) !== '' ? 'empresa' : 'persona';
        $insert = $pdo->prepare("INSERT INTO prospects (name, prospect_type, email, phone, address, zip_code, city, province, source, status, notes) VALUES (:name, :prospect_type, :email, :phone, :address, :zip_code, :city, :province, :source, :status, :notes)");
        $insert->execute([
            ':name' => trim((string) ($lead['full_name'] ?? '')) !== '' ? trim((string) $lead['full_name']) : 'Lead Google Ads',
            ':prospect_type' => $prospectType,
            ':email' => $email !== '' ? $email : null,
            ':phone' => $phone !== '' ? $phone : null,
            ':address' => trim((string) ($lead['street_address'] ?? '')) !== '' ? trim((string) $lead['street_address']) : null,
            ':zip_code' => trim((string) ($lead['postal_code'] ?? '')) !== '' ? trim((string) $lead['postal_code']) : null,
            ':city' => trim((string) ($lead['city'] ?? '')) !== '' ? trim((string) $lead['city']) : null,
            ':province' => trim((string) ($lead['region'] ?? '')) !== '' ? trim((string) $lead['region']) : null,
            ':source' => $leadSource,
            ':status' => $status,
            ':notes' => implode("\n", $notes),
        ]);
        $prospectId = (int) $pdo->lastInsertId();

        $tags = ['Google Ads'];
        $tags = array_merge($tags, prospect_ads_google_parse_tags((string) ($lead['default_tags_text'] ?? '')));
        $labelIds = prospect_ads_google_ensure_labels($pdo, $tags);
        if ($labelIds !== []) {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            $assign = $driver === 'sqlite'
                ? $pdo->prepare('INSERT OR IGNORE INTO prospect_label_assignments (prospect_id, label_id) VALUES (:prospect_id, :label_id)')
                : $pdo->prepare('INSERT INTO prospect_label_assignments (prospect_id, label_id) VALUES (:prospect_id, :label_id) ON DUPLICATE KEY UPDATE label_id = label_id');
            foreach ($labelIds as $labelId) {
                $assign->execute([':prospect_id' => $prospectId, ':label_id' => $labelId]);
            }
        }

        $pdo->prepare("UPDATE core_ads_leads_inbox SET prospect_id = :prospect_id, inbox_status = 'prospect_created', error_message = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
            ->execute([':prospect_id' => $prospectId, ':id' => $leadId]);

        return ['ok' => true, 'prospect_id' => $prospectId, 'status' => 'created'];
    }
}

if (!function_exists('prospect_ads_google_ingest_payload')) {
    function prospect_ads_google_ingest_payload(PDO $pdo, array $payload): array
    {
        prospect_ads_google_ensure_tables($pdo);
        $normalized = prospect_ads_google_normalize_payload($payload);
        $googleKey = trim((string) ($normalized['google_key'] ?? ''));
        if ($googleKey === '') {
            return ['ok' => false, 'code' => 422, 'error' => 'google_key es obligatorio.'];
        }

        $source = prospect_ads_google_source_by_key(
            $pdo,
            $googleKey,
            trim((string) ($normalized['external_form_id'] ?? '')),
            trim((string) ($normalized['external_campaign_id'] ?? ''))
        );
        if (!$source) {
            return ['ok' => false, 'code' => 403, 'error' => 'Fuente Google Ads no válida o inactiva.'];
        }

        $leadExternalId = trim((string) ($normalized['lead_external_id'] ?? ''));
        if ($leadExternalId === '') {
            return ['ok' => false, 'code' => 422, 'error' => 'lead_id es obligatorio.'];
        }

        $payloadForStorage = $payload;
        if (array_key_exists('google_key', $payloadForStorage)) {
            $payloadForStorage['google_key'] = '[redacted]';
        }
        $normalizedForStorage = $normalized;
        $normalizedForStorage['google_key'] = '[redacted]';
        $payloadJson = json_encode($payloadForStorage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $normalizedJson = json_encode($normalizedForStorage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $existingStmt = $pdo->prepare('SELECT id FROM core_ads_leads_inbox WHERE provider = :provider AND lead_external_id = :lead_external_id LIMIT 1');
        $existingStmt->execute([':provider' => 'google_ads', ':lead_external_id' => $leadExternalId]);
        $existingId = (int) ($existingStmt->fetchColumn() ?: 0);

        $params = [
            ':source_id' => (int) ($source['id'] ?? 0) > 0 ? (int) $source['id'] : null,
            ':external_form_id' => $normalized['external_form_id'] !== '' ? $normalized['external_form_id'] : null,
            ':external_campaign_id' => $normalized['external_campaign_id'] !== '' ? $normalized['external_campaign_id'] : null,
            ':google_key_prefix' => $normalized['google_key_prefix'] !== '' ? $normalized['google_key_prefix'] : null,
            ':is_test' => (int) ($normalized['is_test'] ?? 0),
            ':lead_submit_time' => $normalized['lead_submit_time'] !== '' ? $normalized['lead_submit_time'] : null,
            ':lead_stage' => $normalized['lead_stage'] !== '' ? $normalized['lead_stage'] : null,
            ':lead_source' => $normalized['lead_source'] !== '' ? $normalized['lead_source'] : null,
            ':full_name' => $normalized['full_name'] !== '' ? $normalized['full_name'] : null,
            ':first_name' => $normalized['first_name'] !== '' ? $normalized['first_name'] : null,
            ':last_name' => $normalized['last_name'] !== '' ? $normalized['last_name'] : null,
            ':email' => $normalized['email'] !== '' ? $normalized['email'] : null,
            ':phone' => $normalized['phone'] !== '' ? $normalized['phone'] : null,
            ':company_name' => $normalized['company_name'] !== '' ? $normalized['company_name'] : null,
            ':job_title' => $normalized['job_title'] !== '' ? $normalized['job_title'] : null,
            ':street_address' => $normalized['street_address'] !== '' ? $normalized['street_address'] : null,
            ':city' => $normalized['city'] !== '' ? $normalized['city'] : null,
            ':region' => $normalized['region'] !== '' ? $normalized['region'] : null,
            ':postal_code' => $normalized['postal_code'] !== '' ? $normalized['postal_code'] : null,
            ':country' => $normalized['country'] !== '' ? $normalized['country'] : null,
            ':gcl_id' => $normalized['gcl_id'] !== '' ? $normalized['gcl_id'] : null,
            ':raw_payload_json' => $payloadJson,
            ':normalized_json' => $normalizedJson,
        ];

        if ($existingId > 0) {
            $pdo->prepare("UPDATE core_ads_leads_inbox
                SET source_id = :source_id,
                    external_form_id = :external_form_id,
                    external_campaign_id = :external_campaign_id,
                    google_key_prefix = :google_key_prefix,
                    is_test = :is_test,
                    lead_submit_time = :lead_submit_time,
                    lead_stage = :lead_stage,
                    lead_source = :lead_source,
                    full_name = :full_name,
                    first_name = :first_name,
                    last_name = :last_name,
                    email = :email,
                    phone = :phone,
                    company_name = :company_name,
                    job_title = :job_title,
                    street_address = :street_address,
                    city = :city,
                    region = :region,
                    postal_code = :postal_code,
                    country = :country,
                    gcl_id = :gcl_id,
                    raw_payload_json = :raw_payload_json,
                    normalized_json = :normalized_json,
                    error_message = NULL,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id")
                ->execute($params + [':id' => $existingId]);
            $leadId = $existingId;
        } else {
            $pdo->prepare("INSERT INTO core_ads_leads_inbox (
                    source_id, provider, lead_external_id, external_form_id, external_campaign_id, google_key_prefix,
                    is_test, lead_submit_time, lead_stage, lead_source, full_name, first_name, last_name, email,
                    phone, company_name, job_title, street_address, city, region, postal_code, country, gcl_id,
                    raw_payload_json, normalized_json, inbox_status, prospect_id, error_message
                ) VALUES (
                    :source_id, 'google_ads', :lead_external_id, :external_form_id, :external_campaign_id, :google_key_prefix,
                    :is_test, :lead_submit_time, :lead_stage, :lead_source, :full_name, :first_name, :last_name, :email,
                    :phone, :company_name, :job_title, :street_address, :city, :region, :postal_code, :country, :gcl_id,
                    :raw_payload_json, :normalized_json, 'pending', NULL, NULL
                )")
                ->execute($params + [':lead_external_id' => $leadExternalId]);
            $leadId = (int) $pdo->lastInsertId();
        }

        $result = ['ok' => true, 'lead_id' => $leadId, 'source_id' => (int) ($source['id'] ?? 0), 'prospect_id' => 0, 'sync_status' => 'pending'];
        if ((int) ($normalized['is_test'] ?? 0) !== 1 && (int) ($source['auto_create'] ?? 0) === 1) {
            $created = prospect_ads_google_create_prospect_from_inbox($pdo, $leadId);
            if (!empty($created['ok'])) {
                $result['prospect_id'] = (int) ($created['prospect_id'] ?? 0);
                $result['sync_status'] = (string) ($created['status'] ?? 'pending');
            } else {
                $pdo->prepare("UPDATE core_ads_leads_inbox SET inbox_status = 'error', error_message = :error, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                    ->execute([':error' => (string) ($created['error'] ?? 'No se pudo crear el prospecto.'), ':id' => $leadId]);
                $result['sync_status'] = 'error';
                $result['error'] = (string) ($created['error'] ?? 'No se pudo crear el prospecto.');
            }
        }

        return $result;
    }
}
