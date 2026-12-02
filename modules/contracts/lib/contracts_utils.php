<?php

if (!function_exists('contracts_table_exists')) {
    function contracts_table_exists(PDO $pdo): bool
    {
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'mysql') {
                $stmt = $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'mod_contracts' LIMIT 1");
                return (bool) ($stmt ? $stmt->fetchColumn() : false);
            }
            if ($driver === 'sqlite') {
                $stmt = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'mod_contracts' LIMIT 1");
                return (bool) ($stmt ? $stmt->fetchColumn() : false);
            }
        } catch (Throwable $e) {
            return false;
        }

        return false;
    }

}

if (!function_exists('contracts_module_is_installed')) {
    function contracts_module_is_installed(PDO $pdo): bool
    {
        try {
            $stmt = $pdo->prepare('SELECT installed FROM modules WHERE slug = ? LIMIT 1');
            $stmt->execute(['contracts']);
            $installed = $stmt->fetchColumn();
            return $installed !== false && (int) $installed === 1;
        } catch (Throwable $e) {
            try {
                $stmt = $pdo->prepare('SELECT 1 FROM modules WHERE slug = ? LIMIT 1');
                $stmt->execute(['contracts']);
                return (bool) $stmt->fetchColumn();
            } catch (Throwable $fallbackError) {
                return false;
            }
        }
    }

}

if (!function_exists('contracts_ensure_schema')) {
    function contracts_ensure_schema(PDO $pdo): void
    {
        if (!contracts_table_exists($pdo)) {
            return;
        }

        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'mysql') {
            $cols = [];
            $st = $pdo->query('SHOW COLUMNS FROM mod_contracts');
            foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                $cols[strtolower((string) ($row['Field'] ?? ''))] = true;
            }
            $missingSql = [];
            if (!isset($cols['signer_email'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signer_email VARCHAR(190) NULL AFTER signer_name";
            if (!isset($cols['content_json'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN content_json LONGTEXT NULL AFTER content";
            if (!isset($cols['template_key'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN template_key VARCHAR(80) NOT NULL DEFAULT 'marco_colaboracion_v1' AFTER content_json";
            if (!isset($cols['html_template'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN html_template LONGTEXT NULL AFTER signature_data";
            if (!isset($cols['signed_html_snapshot'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signed_html_snapshot LONGTEXT NULL AFTER html_template";
            if (!isset($cols['signature_token_hash'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_token_hash CHAR(64) NULL AFTER signed_html_snapshot";
            if (!isset($cols['valid_until'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN valid_until DATE NULL AFTER amount";
            if (!isset($cols['signature_token_expires_at'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_token_expires_at DATETIME NULL AFTER signature_token_hash";
            if (!isset($cols['signature_token_created_at'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_token_created_at DATETIME NULL AFTER signature_token_expires_at";
            if (!isset($cols['signature_failed_attempts'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_failed_attempts INT UNSIGNED NOT NULL DEFAULT 0 AFTER signature_token_created_at";
            if (!isset($cols['signature_last_attempt_at'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_last_attempt_at DATETIME NULL AFTER signature_failed_attempts";
            foreach ($missingSql as $sql) {
                $pdo->exec($sql);
            }
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mod_contracts_sign_token ON mod_contracts(signature_token_hash)");
            return;
        }

        if ($driver === 'sqlite') {
            $cols = [];
            $st = $pdo->query("PRAGMA table_info(mod_contracts)");
            foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                $cols[strtolower((string) ($row['name'] ?? ''))] = true;
            }
            $missingSql = [];
            if (!isset($cols['signer_email'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signer_email TEXT NULL";
            if (!isset($cols['content_json'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN content_json TEXT NULL";
            if (!isset($cols['template_key'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN template_key TEXT NOT NULL DEFAULT 'marco_colaboracion_v1'";
            if (!isset($cols['html_template'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN html_template TEXT NULL";
            if (!isset($cols['signed_html_snapshot'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signed_html_snapshot TEXT NULL";
            if (!isset($cols['signature_token_hash'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_token_hash TEXT NULL";
            if (!isset($cols['valid_until'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN valid_until TEXT NULL";
            if (!isset($cols['signature_token_expires_at'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_token_expires_at TEXT NULL";
            if (!isset($cols['signature_token_created_at'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_token_created_at TEXT NULL";
            if (!isset($cols['signature_failed_attempts'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_failed_attempts INTEGER NOT NULL DEFAULT 0";
            if (!isset($cols['signature_last_attempt_at'])) $missingSql[] = "ALTER TABLE mod_contracts ADD COLUMN signature_last_attempt_at TEXT NULL";
            foreach ($missingSql as $sql) {
                $pdo->exec($sql);
            }
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mod_contracts_sign_token ON mod_contracts(signature_token_hash)");
        }
    }
}

if (!function_exists('contracts_signature_policy')) {
    /**
     * @return array{max_failed_attempts:int,rate_get_ip:int,rate_get_token:int,rate_post_token:int,window_seconds:int}
     */
    function contracts_signature_policy(PDO $pdo): array
    {
        $defaults = [
            'max_failed_attempts' => 5,
            'rate_get_ip' => 80,
            'rate_get_token' => 40,
            'rate_post_token' => 8,
            'window_seconds' => 300,
        ];
        try {
            $keys = [
                'contracts_sign_max_failed_attempts',
                'contracts_sign_rate_get_ip',
                'contracts_sign_rate_get_token',
                'contracts_sign_rate_post_token',
                'contracts_sign_rate_window_seconds',
            ];
            $in = "'" . implode("','", $keys) . "'";
            $st = $pdo->query("SELECT `key`, `value` FROM settings WHERE `key` IN ($in)");
            $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                $k = (string) ($row['key'] ?? '');
                $v = (int) ($row['value'] ?? 0);
                if ($v <= 0) continue;
                if ($k === 'contracts_sign_max_failed_attempts') $defaults['max_failed_attempts'] = $v;
                if ($k === 'contracts_sign_rate_get_ip') $defaults['rate_get_ip'] = $v;
                if ($k === 'contracts_sign_rate_get_token') $defaults['rate_get_token'] = $v;
                if ($k === 'contracts_sign_rate_post_token') $defaults['rate_post_token'] = $v;
                if ($k === 'contracts_sign_rate_window_seconds') $defaults['window_seconds'] = $v;
            }
        } catch (Throwable $e) {
        }
        $defaults['max_failed_attempts'] = max(1, $defaults['max_failed_attempts']);
        $defaults['rate_get_ip'] = max(10, $defaults['rate_get_ip']);
        $defaults['rate_get_token'] = max(5, $defaults['rate_get_token']);
        $defaults['rate_post_token'] = max(2, $defaults['rate_post_token']);
        $defaults['window_seconds'] = max(60, $defaults['window_seconds']);
        return $defaults;
    }
}

if (!function_exists('contracts_build_public_base_url')) {
    function contracts_build_public_base_url(PDO $pdo): ?string
    {
        try {
            $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'business_website' LIMIT 1");
            $stmt->execute();
            $website = trim((string) ($stmt->fetchColumn() ?: ''));
            if ($website !== '') {
                if (!str_starts_with(strtolower($website), 'http://') && !str_starts_with(strtolower($website), 'https://')) {
                    $website = 'https://' . $website;
                }
                if (filter_var($website, FILTER_VALIDATE_URL)) {
                    return rtrim($website, '/');
                }
            }
        } catch (Throwable $e) {}

        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return null;
        }
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        $scheme = ($https !== '' && $https !== 'off') ? 'https' : 'http';
        return $scheme . '://' . $host . rtrim(app_base_path(), '/');
    }
}

if (!function_exists('contracts_render_signed_html')) {
    function contracts_format_spanish_date($value): string
    {
        $ts = is_numeric($value) ? (int) $value : strtotime((string) $value);
        if (!$ts) $ts = time();
        $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $m = (int) date('n', $ts);
        $month = $months[max(1, min(12, $m)) - 1];
        return date('d', $ts) . ' de ' . $month . ' de ' . date('Y', $ts);
    }

    function contracts_normalize_body_html(string $bodyHtml): string
    {
        $body = trim($bodyHtml);
        if ($body === '') return '<p>Sin contenido.</p>';
        if (preg_match('/<\/?[a-z][\s\S]*>/i', $body) === 1) return $body;
        $escaped = htmlspecialchars($body, ENT_QUOTES, 'UTF-8');
        $parts = preg_split('/\R{2,}/u', $escaped) ?: [];
        $blocks = [];
        foreach ($parts as $part) {
            $p = trim((string) $part);
            if ($p === '') continue;
            $blocks[] = '<p>' . nl2br($p, false) . '</p>';
        }
        return $blocks !== [] ? implode("\n", $blocks) : '<p>Sin contenido.</p>';
    }

    /**
     * @return array<string,string>
     */
    function contracts_load_company_profile(PDO $pdo): array
    {
        $defaults = [
            'business_name' => 'NOMBRE EMPRESA',
            'business_legal_name' => 'NOMBRE EMPRESA S.L.',
            'business_tax_id' => 'B00000000',
            'business_address' => 'Dirección empresa',
            'business_city' => 'Ciudad',
            'business_country' => 'España',
            'business_legal_rep_1' => 'Representante Legal 1',
            'business_legal_rep_2' => 'Representante Legal 2',
        ];
        try {
            $keys = array_keys($defaults);
            $in = "'" . implode("','", $keys) . "'";
            $st = $pdo->query("SELECT `key`, `value` FROM settings WHERE `key` IN ($in)");
            $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                $k = (string) ($row['key'] ?? '');
                if ($k !== '' && array_key_exists($k, $defaults)) {
                    $v = trim((string) ($row['value'] ?? ''));
                    if ($v !== '') $defaults[$k] = $v;
                }
            }
        } catch (Throwable $e) {}
        return $defaults;
    }

    function contracts_build_reference(array $contract): string
    {
        $id = (int) ($contract['id'] ?? 0);
        $year = date('Y');
        return ($id > 0 ? (string) $id : 'BORRADOR') . '/' . $year;
    }

    /**
     * @param array<string,mixed> $contract
     */
    function contracts_render_contract_document(PDO $pdo, array $contract, string $bodyHtml = ''): string
    {
        $company = contracts_load_company_profile($pdo);
        $clientName = trim((string) ($contract['client_name'] ?? $contract['client_label'] ?? 'Cliente'));
        if ($clientName === '') $clientName = 'Cliente';
        $clientIdNum = trim((string) ($contract['client_dni'] ?? $contract['client_nif'] ?? $contract['dni'] ?? '00000000X'));
        $clientAddress = trim((string) ($contract['client_address'] ?? $contract['address'] ?? 'Dirección colaborador'));
        $title = trim((string) ($contract['title'] ?? 'Contrato Marco de Colaboración'));
        $createdAt = trim((string) ($contract['created_at'] ?? date('Y-m-d H:i:s')));
        $dateTs = strtotime($createdAt) ?: time();
        $dateLong = contracts_format_spanish_date($dateTs);
        $city = trim((string) ($company['business_city'] ?? 'Ciudad'));
        $ref = contracts_build_reference($contract);
        $repOne = trim((string) ($company['business_legal_rep_1'] ?? 'Representante Legal 1'));
        $repTwo = trim((string) ($company['business_legal_rep_2'] ?? 'Representante Legal 2'));
        $body = contracts_normalize_body_html($bodyHtml);
        return '<article style="font-family:DejaVu Sans,Arial,sans-serif;color:#0f172a;line-height:1.62;font-size:12.5px">'
            . '<header style="border-bottom:1px solid #dbe2ea;padding-bottom:12px;margin-bottom:14px">'
            . '<h1 style="margin:0;font-size:20px;letter-spacing:.3px;">' . htmlspecialchars((string) ($company['business_legal_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</h1>'
            . '<p style="margin:6px 0 0;font-size:16px;font-weight:700;">CONTRATO MARCO DE COLABORACIÓN</p>'
            . '<p style="margin:6px 0 0;color:#334155;">REF: ' . htmlspecialchars($ref, ENT_QUOTES, 'UTF-8') . ' · Fecha: ' . htmlspecialchars($dateLong, ENT_QUOTES, 'UTF-8') . ' · Versión: 2.0 IA Legal</p>'
            . '</header>'
            . '<section style="margin-bottom:12px"><p style="margin:0 0 8px;font-weight:700">CONTRATO MARCO DE COLABORACIÓN EMPRESARIAL</p>'
            . '<p style="margin:0 0 8px">Prestación de Servicios, gestión operativa y modelos de éxito comercial.</p>'
            . '<p style="margin:0">En ' . htmlspecialchars($city, ENT_QUOTES, 'UTF-8') . ', a ' . htmlspecialchars($dateLong, ENT_QUOTES, 'UTF-8') . '.</p></section>'
            . '<section style="margin-bottom:12px"><p style="margin:0 0 8px;font-weight:700">REUNIDOS</p>'
            . '<p style="margin:0 0 8px"><strong>DE UNA PARTE:</strong> ' . htmlspecialchars((string) ($company['business_legal_name'] ?? ''), ENT_QUOTES, 'UTF-8')
            . ', con CIF ' . htmlspecialchars((string) ($company['business_tax_id'] ?? ''), ENT_QUOTES, 'UTF-8')
            . ', con domicilio en ' . htmlspecialchars((string) ($company['business_address'] ?? ''), ENT_QUOTES, 'UTF-8') . ' (en adelante, "la Compañía").</p>'
            . '<p style="margin:0 0 8px"><strong>DE OTRA PARTE:</strong> ' . htmlspecialchars($clientName, ENT_QUOTES, 'UTF-8')
            . ', con NIF/NIE/CIF ' . htmlspecialchars($clientIdNum, ENT_QUOTES, 'UTF-8')
            . ', con domicilio en ' . htmlspecialchars($clientAddress, ENT_QUOTES, 'UTF-8') . ' (en adelante, "el Colaborador/Cliente").</p>'
            . '<p style="margin:0">Ambas partes se reconocen la capacidad legal necesaria para obligarse y, al efecto:</p></section>'
            . '<section style="margin-bottom:16px">' . $body . '</section>'
            . '<section style="margin-top:18px">'
            . '<p style="margin:0 0 14px">Y en prueba de conformidad con todo lo acordado, las Partes firman el presente documento por duplicado en el lugar y fecha indicados en el encabezamiento.</p>'
            . '<table style="width:100%;border-collapse:separate;border-spacing:0 0;">'
            . '<tr>'
            . '<td style="width:48%;vertical-align:top;border:1px solid #dbe2ea;border-radius:10px;padding:12px;">'
            . '<p style="margin:0 0 6px;font-weight:700;color:#1f2b8f">POR ' . htmlspecialchars((string) ($company['business_legal_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p style="margin:0 0 46px;color:#334155">Representación legal mancomunada</p>'
            . '<p style="border-top:1px solid #cbd5e1;margin:0;padding-top:8px;"><strong>Fdo:</strong> ' . htmlspecialchars($repOne . ' / ' . $repTwo, ENT_QUOTES, 'UTF-8') . '<br><strong>Fecha:</strong> ' . htmlspecialchars($dateLong, ENT_QUOTES, 'UTF-8') . '</p>'
            . '</td>'
            . '<td style="width:4%"></td>'
            . '<td style="width:48%;vertical-align:top;border:1px solid #dbe2ea;border-radius:10px;padding:12px;">'
            . '<p style="margin:0 0 6px;font-weight:700;color:#1f2b8f">POR EL COLABORADOR</p>'
            . '<p style="margin:0 0 46px;color:#334155">' . htmlspecialchars($clientName, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p style="border-top:1px solid #cbd5e1;margin:0;padding-top:8px;"><strong>Fdo:</strong> ' . htmlspecialchars($clientName, ENT_QUOTES, 'UTF-8') . '<br><strong>Fecha:</strong> ' . htmlspecialchars($dateLong, ENT_QUOTES, 'UTF-8') . '</p>'
            . '</td>'
            . '</tr>'
            . '</table>'
            . '</section>'
            . '</article>';
    }

    /**
     * @param array<string,mixed> $contract
     */
    function contracts_render_signed_html(array $contract): string
    {
        $title = htmlspecialchars((string) ($contract['title'] ?? 'Contrato'), ENT_QUOTES, 'UTF-8');
        $signer = htmlspecialchars((string) ($contract['signer_name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $signedAt = htmlspecialchars((string) ($contract['signed_at'] ?? ''), ENT_QUOTES, 'UTF-8');
        $ip = htmlspecialchars((string) ($contract['signer_ip'] ?? ''), ENT_QUOTES, 'UTF-8');
        $body = trim((string) ($contract['signed_html_snapshot'] ?? ''));
        if ($body === '') $body = trim((string) ($contract['html_template'] ?? ''));
        if ($body === '') $body = trim((string) ($contract['content'] ?? ''));
        if ($body === '') $body = '<p>Sin contenido.</p>';
        $signatureData = trim((string) ($contract['signature_data'] ?? ''));
        $signatureImg = '';
        if ($signatureData !== '' && str_starts_with($signatureData, 'data:image/')) {
            $signatureImg = '<img src="' . htmlspecialchars($signatureData, ENT_QUOTES, 'UTF-8') . '" style="max-width:340px;max-height:120px;" alt="Firma">';
        }

        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><style>'
            . 'body{font-family:DejaVu Sans,Arial,sans-serif;color:#111827;font-size:12px;line-height:1.5}'
            . '.wrap{padding:18px}.meta{margin-bottom:16px}.meta h1{font-size:18px;margin:0 0 8px}'
            . '.meta p{margin:2px 0;color:#374151}.content{border:1px solid #d1d5db;padding:14px;border-radius:8px}'
            . '.sig{margin-top:20px;border-top:1px solid #d1d5db;padding-top:10px}'
            . '.sig small{color:#6b7280;display:block;margin-top:6px}'
            . '</style></head><body><div class="wrap">'
            . '<section class="meta"><h1>' . $title . '</h1><p>Firmante: ' . $signer . '</p><p>Fecha firma: ' . $signedAt . '</p><p>IP: ' . $ip . '</p></section>'
            . '<section class="content">' . $body . '</section>'
            . '<section class="sig"><strong>Firma digital</strong><div>' . $signatureImg . '</div></section>'
            . '</div></body></html>';
    }
}

if (!function_exists('contracts_resolve_uploader_user_id')) {
    function contracts_resolve_uploader_user_id(PDO $pdo): int
    {
        $sessionId = (int) ($_SESSION['user_id'] ?? 0);
        if ($sessionId > 0) return $sessionId;
        try {
            $id = (int) ($pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
            if ($id > 0) return $id;
        } catch (Throwable $e) {
        }
        return 1;
    }
}

if (!function_exists('contracts_ensure_signed_pdf_media')) {
    /**
     * @param array<string,mixed> $contract
     * @return array{ok:bool,media_id?:int,error?:string}
     */
    function contracts_ensure_signed_pdf_media(PDO $pdo, array $contract): array
    {
        $contractId = (int) ($contract['id'] ?? 0);
        if ($contractId <= 0) {
            return ['ok' => false, 'error' => 'Contrato inválido para PDF firmado.'];
        }
        $signedName = 'Contrato firmado #' . $contractId . '.pdf';
        try {
            $q = $pdo->prepare("
                SELECT id
                FROM core_media
                WHERE entity_type = 'contract'
                  AND entity_id = ?
                  AND mime_type = 'application/pdf'
                  AND original_name = ?
                ORDER BY id DESC
                LIMIT 1
            ");
            $q->execute([$contractId, $signedName]);
            $existingId = (int) ($q->fetchColumn() ?: 0);
            if ($existingId > 0) return ['ok' => true, 'media_id' => $existingId];

            $body = trim((string) ($contract['signed_html_snapshot'] ?? ''));
            if ($body === '') $body = trim((string) ($contract['html_template'] ?? ''));
            if ($body === '') $body = trim((string) ($contract['content'] ?? ''));
            $fullDoc = contracts_render_contract_document($pdo, $contract, $body);
            $contractForSigned = $contract;
            $contractForSigned['signed_html_snapshot'] = $fullDoc;
            $pdfHtml = contracts_render_signed_html($contractForSigned);
            $pdfBin = (new \App\Pdf\PdfRenderer())->render($pdfHtml, 'A4', 'portrait');
            if ($pdfBin === '') return ['ok' => false, 'error' => 'No se pudo generar el PDF firmado.'];

            $tmp = tempnam(sys_get_temp_dir(), 'ctr_sign_');
            if (!is_string($tmp) || $tmp === '') return ['ok' => false, 'error' => 'No se pudo preparar archivo temporal.'];
            file_put_contents($tmp, $pdfBin);

            $library = new \App\Media\MediaLibrary($pdo, dirname(__DIR__, 3));
            $uploadedBy = contracts_resolve_uploader_user_id($pdo);
            $up = $library->upload([
                'tmp_name' => $tmp,
                'name' => $signedName,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($tmp) ?: strlen($pdfBin),
            ], [
                'uploaded_by' => $uploadedBy,
                'entity_type' => 'contract',
                'entity_id' => $contractId,
                'access_scope' => 'owner_admin',
                'allow_local_tmp' => true,
                'max_size' => 15 * 1024 * 1024,
            ]);
            @unlink($tmp);
            if (!($up['ok'] ?? false)) {
                return ['ok' => false, 'error' => (string) ($up['error'] ?? 'No se pudo registrar el PDF firmado.')];
            }
            $mediaId = (int) (($up['media']['id'] ?? 0));
            if ($mediaId <= 0) return ['ok' => false, 'error' => 'No se pudo obtener el ID del PDF firmado.'];
            return ['ok' => true, 'media_id' => $mediaId];
        } catch (Throwable $e) {
            error_log('contracts_ensure_signed_pdf_media: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Error interno al generar PDF firmado.'];
        }
    }
}
