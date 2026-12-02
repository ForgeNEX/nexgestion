<?php
/**
 * MOD-20 · IMPORTACIÓN / EXPORTACIÓN — lógica compartida.
 * Catálogo de entidades importables (clientes, pólizas, prospectos), mapeo de
 * cabeceras del CSV por alias, parseo/validación por fila e inserción con
 * resolución de referencias (compañía por nombre, cliente por NIF), auditoría y
 * origen='importacion'. Lo usan imp_template / imp_preview / imp_commit /
 * imp_errors y también el export genérico imp_export.
 */
require_once __DIR__ . '/helpers.php';

/** Entidades importables y su definición de columnas. */
function cs_import_entities(): array {
    return [
        'clientes' => [
            'label' => 'Clientes', 'table' => 'cs_clients', 'icon' => 'users', 'audit' => 'clientes',
            'columns' => [
                'client_type'  => ['label' => 'Tipo (particular/empresa)', 'aliases' => ['tipo', 'tipo cliente', 'client type']],
                'first_name'   => ['label' => 'Nombre',        'aliases' => ['nombre', 'first name']],
                'last_name'    => ['label' => 'Apellidos',     'aliases' => ['apellidos', 'last name']],
                'company_name' => ['label' => 'Razon social',  'aliases' => ['razon social', 'empresa', 'company name']],
                'nif'          => ['label' => 'NIF/CIF',        'aliases' => ['nif', 'cif', 'dni', 'nie', 'nif/cif']],
                'email'        => ['label' => 'Email',          'aliases' => ['email', 'correo', 'e-mail']],
                'phone_mobile' => ['label' => 'Telefono',       'aliases' => ['telefono', 'movil', 'phone', 'telefono movil']],
                'province'     => ['label' => 'Provincia',      'aliases' => ['provincia', 'province']],
                'status'       => ['label' => 'Estado (activo/inactivo/potencial)', 'aliases' => ['estado', 'status']],
            ],
            'sample' => ['particular', 'Juan', 'García López', '', '12345678Z', 'juan@example.com', '600112233', 'Sevilla', 'activo'],
        ],
        'polizas' => [
            'label' => 'Pólizas', 'table' => 'cs_polizas', 'icon' => 'shield', 'audit' => 'polizas',
            'columns' => [
                'policy_number'   => ['label' => 'Numero de poliza', 'aliases' => ['numero de poliza', 'numero poliza', 'poliza', 'policy number', 'n poliza']],
                'insurance_type'  => ['label' => 'Ramo/tipo',         'aliases' => ['tipo', 'ramo', 'tipo de seguro', 'insurance type']],
                'company_name'    => ['label' => 'Compañia',          'aliases' => ['compania', 'aseguradora', 'company']],
                'nif'             => ['label' => 'NIF del cliente',    'aliases' => ['nif', 'nif cliente', 'cif', 'dni', 'nif del cliente']],
                'start_date'      => ['label' => 'Fecha inicio (DD/MM/AAAA)', 'aliases' => ['fecha inicio', 'inicio', 'start date', 'efecto']],
                'end_date'        => ['label' => 'Fecha fin (DD/MM/AAAA)',    'aliases' => ['fecha fin', 'vencimiento', 'end date', 'fin']],
                'premium_annual'  => ['label' => 'Prima anual',       'aliases' => ['prima', 'prima anual', 'premium', 'importe']],
                'status'          => ['label' => 'Estado (activa/pendiente/…)', 'aliases' => ['estado', 'status']],
            ],
            'sample' => ['POL-2026-0001', 'auto', 'Mapfre', '12345678Z', '01/01/2026', '31/12/2026', '540,00', 'activa'],
        ],
        'prospectos' => [
            'label' => 'Prospectos', 'table' => 'cs_prospectos', 'icon' => 'trending-up', 'audit' => 'prospectos',
            'columns' => [
                'first_name'        => ['label' => 'Nombre',        'aliases' => ['nombre', 'first name']],
                'last_name'         => ['label' => 'Apellidos',     'aliases' => ['apellidos', 'last name']],
                'company_name'      => ['label' => 'Empresa',       'aliases' => ['empresa', 'razon social', 'company']],
                'email'             => ['label' => 'Email',          'aliases' => ['email', 'correo', 'e-mail']],
                'phone'             => ['label' => 'Telefono',       'aliases' => ['telefono', 'movil', 'phone']],
                'origin'            => ['label' => 'Origen (web/referido/…)', 'aliases' => ['origen', 'origin', 'fuente']],
                'insurance_type'    => ['label' => 'Tipo de seguro', 'aliases' => ['tipo', 'ramo', 'tipo de seguro', 'interes']],
                'estimated_premium' => ['label' => 'Prima estimada', 'aliases' => ['prima', 'prima estimada', 'importe']],
                'stage'             => ['label' => 'Etapa (lead/contactado/…)', 'aliases' => ['etapa', 'stage', 'fase']],
            ],
            'sample' => ['Lucía', 'Fernández', '', 'lucia@example.com', '655667788', 'web', 'salud', '900,00', 'lead'],
        ],
    ];
}

/** Normaliza una cabecera: minúsculas, sin acentos, espacios colapsados. */
function cs_import_norm(string $s): string {
    $s = strtr($s, [
        'Á'=>'a','À'=>'a','Ä'=>'a','Â'=>'a','É'=>'e','È'=>'e','Ë'=>'e','Ê'=>'e','Í'=>'i','Ì'=>'i','Ï'=>'i','Î'=>'i',
        'Ó'=>'o','Ò'=>'o','Ö'=>'o','Ô'=>'o','Ú'=>'u','Ù'=>'u','Ü'=>'u','Û'=>'u','Ñ'=>'n',
        'á'=>'a','à'=>'a','ä'=>'a','â'=>'a','é'=>'e','è'=>'e','ë'=>'e','ê'=>'e','í'=>'i','ì'=>'i','ï'=>'i','î'=>'i',
        'ó'=>'o','ò'=>'o','ö'=>'o','ô'=>'o','ú'=>'u','ù'=>'u','ü'=>'u','û'=>'u','ñ'=>'n',
    ]);
    $s = strtolower(trim($s));
    return trim((string)preg_replace('/\s+/', ' ', $s));
}

/** Cabeceras del CSV → índice de columna por clave (por alias o etiqueta). */
function cs_import_map_columns(array $entity, array $headerRow): array {
    $norm = [];
    foreach ($headerRow as $i => $h) $norm[cs_import_norm((string)$h)] = $i;
    $map = [];
    foreach ($entity['columns'] as $key => $col) {
        $candidates = array_merge([cs_import_norm($col['label']), cs_import_norm($key)], array_map('cs_import_norm', $col['aliases'] ?? []));
        foreach ($candidates as $c) {
            if ($c !== '' && isset($norm[$c])) { $map[$key] = $norm[$c]; break; }
        }
    }
    return $map;
}

/** Parsea una fecha DD/MM/AAAA o ISO a Y-m-d (o null). */
function cs_import_parse_date($raw): ?string {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $raw, $m)) return sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
    $ts = strtotime($raw);
    return $ts ? date('Y-m-d', $ts) : null;
}

/** Empareja un valor libre a la clave de un catálogo cs_*_* (por clave o etiqueta). */
function cs_import_match_catalog(string $value, array $catalog, string $default): string {
    $v = cs_import_norm($value);
    if ($v === '') return $default;
    foreach ($catalog as $k => $meta) {
        $label = is_array($meta) ? ($meta['label'] ?? $k) : $meta;
        if ($v === cs_import_norm((string)$k) || $v === cs_import_norm((string)$label)) return (string)$k;
    }
    return $default;
}

/**
 * Valida y normaliza una fila (array asociativo por clave de columna) para una
 * entidad. Devuelve ['status'=>'ok'|'error'|'duplicate','reason'=>?,'data'=>[]].
 * $seen acumula claves de deduplicación dentro del propio lote.
 */
function cs_import_validate_row(PDO $pdo, string $entityKey, array $row, array &$seen): array {
    $d = array_map(fn($v) => trim((string)$v), $row);

    if ($entityKey === 'clientes') {
        $d['client_type'] = cs_import_match_catalog($d['client_type'] ?? '', cs_client_types(), 'particular');
        $d['status']      = cs_import_match_catalog($d['status'] ?? '', cs_client_statuses(), 'activo');
        $nameOk = ($d['client_type'] === 'empresa') ? ($d['company_name'] ?? '') !== '' : (($d['first_name'] ?? '') !== '' || ($d['last_name'] ?? '') !== '');
        if (!$nameOk) return ['status' => 'error', 'reason' => 'Falta el nombre / razón social.', 'data' => $d];
        $nif = strtoupper(trim((string)($d['nif'] ?? '')));
        if ($nif !== '' && !cs_nif_valid($nif)) return ['status' => 'error', 'reason' => 'NIF/CIF con formato inválido: ' . $nif, 'data' => $d];
        if ($nif !== '') {
            $d['nif'] = $nif;
            if (isset($seen['nif'][$nif])) return ['status' => 'duplicate', 'reason' => 'NIF duplicado dentro del archivo.', 'data' => $d];
            $st = $pdo->prepare('SELECT COUNT(*) FROM cs_clients WHERE nif = ? AND deleted_at IS NULL');
            $st->execute([$nif]);
            if ((int)$st->fetchColumn() > 0) return ['status' => 'duplicate', 'reason' => 'Ya existe un cliente con ese NIF.', 'data' => $d];
            $seen['nif'][$nif] = true;
        }
        return ['status' => 'ok', 'data' => $d];
    }

    if ($entityKey === 'polizas') {
        $num = trim((string)($d['policy_number'] ?? ''));
        if ($num === '') return ['status' => 'error', 'reason' => 'Falta el número de póliza.', 'data' => $d];
        if (isset($seen['num'][$num])) return ['status' => 'duplicate', 'reason' => 'Número de póliza duplicado en el archivo.', 'data' => $d];
        $st = $pdo->prepare('SELECT COUNT(*) FROM cs_polizas WHERE policy_number = ? AND deleted_at IS NULL');
        $st->execute([$num]);
        if ((int)$st->fetchColumn() > 0) return ['status' => 'duplicate', 'reason' => 'Ya existe una póliza con ese número.', 'data' => $d];
        $seen['num'][$num] = true;
        $d['insurance_type'] = cs_import_match_catalog($d['insurance_type'] ?? '', cs_insurance_types(), 'otros');
        $d['status']         = cs_import_match_catalog($d['status'] ?? '', cs_policy_statuses(), 'activa');
        $d['start_date']     = cs_import_parse_date($d['start_date'] ?? '');
        $d['end_date']       = cs_import_parse_date($d['end_date'] ?? '');
        $d['premium_annual'] = cs_dec($d['premium_annual'] ?? '');
        // Resolver compañía por nombre y cliente por NIF (best-effort)
        $d['company_id'] = null; $d['company_name_cache'] = $d['company_name'] ?? null;
        if (($d['company_name'] ?? '') !== '') {
            $st = $pdo->prepare('SELECT id, name FROM cs_companies WHERE deleted_at IS NULL AND (name LIKE ? OR short_name LIKE ?) LIMIT 1');
            $st->execute(['%' . $d['company_name'] . '%', '%' . $d['company_name'] . '%']);
            if ($c = $st->fetch()) { $d['company_id'] = (int)$c['id']; $d['company_name_cache'] = $c['name']; }
        }
        $d['client_id'] = null; $d['client_name_cache'] = null;
        if (($d['nif'] ?? '') !== '') {
            $st = $pdo->prepare('SELECT * FROM cs_clients WHERE nif = ? AND deleted_at IS NULL LIMIT 1');
            $st->execute([strtoupper(trim((string)$d['nif']))]);
            if ($c = $st->fetch()) { $d['client_id'] = (int)$c['id']; $d['client_name_cache'] = cs_client_name($c); }
        }
        return ['status' => 'ok', 'data' => $d];
    }

    if ($entityKey === 'prospectos') {
        $nameOk = ($d['first_name'] ?? '') !== '' || ($d['last_name'] ?? '') !== '' || ($d['company_name'] ?? '') !== '';
        if (!$nameOk && ($d['email'] ?? '') === '') return ['status' => 'error', 'reason' => 'Falta nombre y email.', 'data' => $d];
        $email = strtolower(trim((string)($d['email'] ?? '')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['status' => 'error', 'reason' => 'Email inválido: ' . $email, 'data' => $d];
        if ($email !== '') {
            $d['email'] = $email;
            if (isset($seen['email'][$email])) return ['status' => 'duplicate', 'reason' => 'Email duplicado en el archivo.', 'data' => $d];
            $st = $pdo->prepare('SELECT COUNT(*) FROM cs_prospectos WHERE email = ? AND deleted_at IS NULL');
            $st->execute([$email]);
            if ((int)$st->fetchColumn() > 0) return ['status' => 'duplicate', 'reason' => 'Ya existe un prospecto con ese email.', 'data' => $d];
            $seen['email'][$email] = true;
        }
        $d['origin']            = cs_import_match_catalog($d['origin'] ?? '', cs_prospect_origins(), 'web');
        $d['stage']             = cs_import_match_catalog($d['stage'] ?? '', cs_prospect_stages(), 'lead');
        $d['insurance_type']    = ($d['insurance_type'] ?? '') !== '' ? cs_import_match_catalog($d['insurance_type'], cs_insurance_types(), 'otros') : null;
        $d['estimated_premium'] = cs_dec($d['estimated_premium'] ?? '');
        return ['status' => 'ok', 'data' => $d];
    }

    return ['status' => 'error', 'reason' => 'Entidad no soportada.', 'data' => $d];
}

/** Inserta una fila ya validada. Devuelve el nuevo id. */
function cs_import_insert(PDO $pdo, string $entityKey, array $d): int {
    if ($entityKey === 'clientes') {
        $pdo->prepare('INSERT INTO cs_clients (client_type, first_name, last_name, company_name, nif, email, phone_mobile, province, status, origin)
                       VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$d['client_type'], $d['first_name'] ?: null, $d['last_name'] ?: null, $d['company_name'] ?: null,
                       ($d['nif'] ?? '') ?: null, ($d['email'] ?? '') ?: null, ($d['phone_mobile'] ?? '') ?: null,
                       ($d['province'] ?? '') ?: null, $d['status'], 'importacion']);
        $id = (int)$pdo->lastInsertId();
        cs_audit('clientes', $id, 'importar');
        return $id;
    }
    if ($entityKey === 'polizas') {
        $pdo->prepare('INSERT INTO cs_polizas (policy_number, insurance_type, company_id, company_name_cache, client_id, client_name_cache, start_date, end_date, premium_annual, premium_amount, status, origin)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$d['policy_number'], $d['insurance_type'], $d['company_id'], $d['company_name_cache'],
                       $d['client_id'], $d['client_name_cache'], $d['start_date'], $d['end_date'],
                       $d['premium_annual'], $d['premium_annual'], $d['status'], 'importacion']);
        $id = (int)$pdo->lastInsertId();
        cs_audit('polizas', $id, 'importar');
        return $id;
    }
    if ($entityKey === 'prospectos') {
        $stage = $d['stage'] ?? 'lead';
        $prob  = cs_prospect_stages()[$stage]['prob'] ?? 0;
        $lead  = cs_number('LEAD', 'cs_prospectos', 'lead_number');
        $score = cs_lead_score(['email' => $d['email'] ?? '', 'phone' => $d['phone'] ?? '', 'estimated_premium' => $d['estimated_premium'] ?? 0, 'origin' => $d['origin'] ?? '']);
        $pdo->prepare("INSERT INTO cs_prospectos (lead_number, first_name, last_name, company_name, email, phone, origin, insurance_type, estimated_premium, stage, probability, score, stage_changed_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP)")
            ->execute([$lead, $d['first_name'] ?: null, $d['last_name'] ?: null, $d['company_name'] ?: null,
                       ($d['email'] ?? '') ?: null, ($d['phone'] ?? '') ?: null, $d['origin'], $d['insurance_type'],
                       $d['estimated_premium'], $stage, $prob, $score]);
        $id = (int)$pdo->lastInsertId();
        cs_audit('prospectos', $id, 'importar');
        return $id;
    }
    return 0;
}

/** Detecta el separador de un CSV (; o ,) a partir de una línea de muestra. */
function cs_import_delimiter(string $line): string {
    return substr_count($line, ';') >= substr_count($line, ',') ? ';' : ',';
}

/** Ruta del fichero temporal de un lote de importación. */
function cs_import_tmp_path(string $token): string {
    $token = preg_replace('/[^a-zA-Z0-9_]/', '', $token);
    return cs_storage_dir() . '/import_' . $token . '.json';
}
