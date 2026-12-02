<?php
require_once __DIR__ . '/../../../db.php';
require_once dirname(__DIR__, 3) . '/helpers.php';
require_once dirname(__DIR__, 3) . '/auth.php';
require_once dirname(__DIR__, 3) . '/src/Modulos/GestorModulos.php';

if (!function_exists('energia_action_fail')) {
    function energia_action_fail(int $status, string $message): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('energia_action_caller_file')) {
    function energia_action_caller_file(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = str_replace('\\', '/', (string)($frame['file'] ?? ''));
            if ($file === '') {
                continue;
            }
            if (preg_match('~/modules/energia/actions/[^/]+\.php$~', $file) && !str_ends_with($file, '/_common.php')) {
                return $file;
            }
        }
        return null;
    }
}

$energiaCommonOwnsActionBootstrap = !function_exists('energia_action_bootstrap');
if ($energiaCommonOwnsActionBootstrap) {
    function energia_action_bootstrap(): ?array
    {
        static $boot = false;
        if (is_array($boot)) {
            return $boot;
        }
        if ($boot === null) {
            return null;
        }

        $caller = energia_action_caller_file();
        if ($caller === null) {
            $boot = null;
            return null;
        }

        $actionId = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));
        if ($actionId === '') {
            energia_action_fail(403, 'Acceso directo no permitido.');
        }

        $manifestPath = dirname(__DIR__) . '/manifest.json';
        $manifest = @json_decode((string)@file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            energia_action_fail(500, 'Manifest del modulo no disponible.');
        }

        $callerBasename = basename($caller);
        $actionMeta = null;
        foreach ((array)($manifest['actions'] ?? []) as $candidate) {
            if (($candidate['id'] ?? '') === $actionId || ($candidate['file'] ?? '') === $callerBasename) {
                $actionMeta = $candidate;
                if (($candidate['id'] ?? '') === $actionId) {
                    break;
                }
            }
        }
        if (!is_array($actionMeta) || ($actionMeta['file'] ?? '') !== $callerBasename) {
            energia_action_fail(403, 'Accion no autorizada.');
        }

        $allowedMethods = array_values(array_filter(array_map('strtoupper', (array)($actionMeta['methods'] ?? ['GET']))));
        $requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($requestMethod, $allowedMethods, true)) {
            energia_action_fail(405, 'Metodo no permitido.');
        }

        if (in_array($requestMethod, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !app_verify_same_origin_request()) {
            energia_action_fail(403, 'Solicitud bloqueada por politica CSRF/origen.');
        }

        $user = auth_get_current_user();
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            energia_action_fail(401, 'Sesion no valida.');
        }

        $slug = (string)($manifest['slug'] ?? 'energia');
        $permission = trim((string)($actionMeta['permission'] ?? ''));
        $gestor = new GestorModulos($GLOBALS['pdo'] ?? null);
        if ($permission !== '' && !$gestor->tienePermiso($slug, $permission, (int)($user['group_id'] ?? 0))) {
            energia_action_fail(403, 'Sin permisos para ejecutar esta accion.');
        }

        $boot = [
            'ok' => true,
            'user' => $user,
            'user_id' => $userId,
            'action_id' => (string)($actionMeta['id'] ?? $actionId),
            'permission' => $permission,
            'methods' => $allowedMethods,
            'caller' => $callerBasename,
        ];
        return $boot;
    }
}

$energiaActionGuard = $energiaCommonOwnsActionBootstrap ? energia_action_bootstrap() : null;

function energia_service_keys(): array
{
    return ['electricidad', 'gas', 'caes', 'movil', 'fibra', 'alarmas', 'mixto'];
}

/** Los contratos mixtos combinan dos tarifas; no constituyen una tarifa independiente. */
function energia_tariff_service_keys(): array
{
    return array_values(array_filter(energia_service_keys(), static fn(string $service): bool => $service !== 'mixto'));
}

/**
 * Una gerencia sin catálogo configurado conserva compatibilidad con contratos
 * históricos. En cuanto se asigna al menos una comercializadora, el catálogo
 * pasa a ser restrictivo para impedir operaciones fuera de su subgrupo.
 */
function energia_gerencia_allows_comercializadora(PDO $pdo, ?int $gerenciaId, ?int $comercializadoraId): bool
{
    $gerenciaId = (int) $gerenciaId;
    $comercializadoraId = (int) $comercializadoraId;
    if ($gerenciaId <= 0 || $comercializadoraId <= 0 || !energia_table_exists($pdo, 'mod_energia_gerencia_comercializadoras')) {
        return true;
    }
    try {
        $scopeStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_energia_gerencia_comercializadoras WHERE gerencia_id = ?');
        $scopeStmt->execute([$gerenciaId]);
        if ((int) $scopeStmt->fetchColumn() === 0) {
            return true;
        }
        $allowedStmt = $pdo->prepare('SELECT 1 FROM mod_energia_gerencia_comercializadoras WHERE gerencia_id = ? AND comercializadora_id = ? LIMIT 1');
        $allowedStmt->execute([$gerenciaId, $comercializadoraId]);
        return (bool) $allowedStmt->fetchColumn();
    } catch (Throwable $e) {
        // Ante una instalación anterior sin la tabla de relación no se debe
        // impedir la operativa; el instalador/migración crea la tabla actual.
        return true;
    }
}

function energia_service_labels(): array
{
    return [
        'electricidad' => 'Luz',
        'gas' => 'Gas',
        'caes' => 'CAES',
        'movil' => 'Movil',
        'fibra' => 'Fibra',
        'alarmas' => 'Alarmas',
        'mixto' => 'Dual / Mixto',
    ];
}

function energia_contract_document_entity_type(): string
{
    return 'contract';
}

/** Comprobación portable de tablas para instalaciones MySQL y SQLite. */
function energia_table_exists(PDO $pdo, string $table): bool
{
    $table = trim($table);
    if ($table === '' || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return false;
    }
    try {
        if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
            $stmt->execute([$table]);
            return (bool) $stmt->fetchColumn();
        }
        // SHOW TABLES LIKE no admite placeholders con prepares nativos de
        // MySQL/MariaDB. information_schema sí, y evita que una instalación
        // correcta se interprete como si no tuviera tablas.
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Devuelve la configuración de comisión activa más específica para un contrato.
 * Una tarifa concreta prevalece sobre la regla general de su comercializadora.
 * No calcula ni modifica liquidaciones: solo resuelve el catálogo vigente.
 */
function energia_commission_catalog_match(PDO $pdo, ?int $comercializadoraId, ?int $tarifaId): ?array
{
    if (!$comercializadoraId || $comercializadoraId <= 0 || !energia_table_exists($pdo, 'mod_energia_comisiones_config')) {
        return null;
    }
    try {
        $stmt = $pdo->prepare('SELECT id, comercializadora_id, tarifa_id, importe_bruto_iberlux FROM mod_energia_comisiones_config WHERE activa = 1 AND comercializadora_id = ? AND (tarifa_id = ? OR tarifa_id IS NULL) ORDER BY CASE WHEN tarifa_id = ? THEN 0 ELSE 1 END, id DESC LIMIT 1');
        $stmt->execute([$comercializadoraId, $tarifaId, $tarifaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    } catch (Throwable $e) {
        error_log('[energia] commission catalog match: ' . $e->getMessage());
        return null;
    }
}

/**
 * Lectura explicable de las reglas Iberlux para un contrato y un mes.
 * Es una previsualización económica: las liquidaciones ya materializadas son
 * snapshots y nunca se reescriben desde aquí.
 */
function energia_commission_policy_preview(PDO $pdo, array $contract, ?string $period = null): array
{
    $period = is_string($period) && preg_match('/^\d{4}-\d{2}$/', $period) ? $period : date('Y-m');
    $data = json_decode((string) ($contract['datos_json'] ?? ''), true);
    $data = is_array($data) ? $data : [];
    $hasMaintenance = strtolower(trim((string) ($data['mantenimiento'] ?? 'si'))) !== 'no';
    $carrierId = (int) ($contract['comercializadora_id'] ?? 0);
    $tariffId = (string) ($contract['servicio'] ?? '') === 'gas'
        ? (int) ($contract['tarifa_gas_id'] ?? 0)
        : (int) ($contract['tarifa_id'] ?? 0);
    $gross = round((float) ($contract['comision_estimada'] ?? 0) + (float) ($contract['bonus_estimado'] ?? 0), 2);
    $result = [
        'periodo' => $period,
        'bruto_contrato' => $gross,
        'mantenimiento_activo' => $hasMaintenance,
        'reglas' => [],
        'reglas_total' => 0.0,
        'objetivo' => null,
        'objetivo_total' => 0.0,
        'contratos_periodo' => 0,
    ];
    if (!energia_table_exists($pdo, 'mod_energia_comisiones_reglas')) {
        return $result;
    }

    try {
        $stmt = $pdo->prepare('SELECT * FROM mod_energia_comisiones_reglas WHERE activo = 1 AND ((comercializadora_id = ? AND tarifa_id = ?) OR (comercializadora_id = ? AND tarifa_id IS NULL) OR (comercializadora_id IS NULL AND tarifa_id IS NULL)) ORDER BY (tarifa_id IS NULL) ASC, (comercializadora_id IS NULL) ASC, id ASC');
        $stmt->execute([$carrierId, $tariffId, $carrierId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $rule) {
            $beneficiaryType = strtolower(trim((string) ($rule['beneficiario_tipo'] ?? '')));
            $applies = ($beneficiaryType === 'usuario' && (int) ($rule['beneficiario_user_id'] ?? 0) === (int) ($contract['owner_user_id'] ?? 0))
                || ($beneficiaryType === 'gerencia' && (int) ($rule['beneficiario_gerencia_id'] ?? 0) === (int) ($contract['gerencia_id'] ?? 0));
            if (!$applies || strtolower((string) ($rule['tipo_calculo'] ?? '')) === 'objetivos') {
                continue;
            }
            $type = strtolower((string) ($rule['tipo_calculo'] ?? 'fijo'));
            $value = (float) ($rule['valor'] ?? 0);
            $amount = $type === 'porcentaje' ? round($gross * ($value / 100), 2) : round($value + ($hasMaintenance && $rule['valor_mant'] !== null ? (float) $rule['valor_mant'] : 0), 2);
            $result['reglas'][] = [
                'id' => (int) ($rule['id'] ?? 0),
                'beneficiario_tipo' => $beneficiaryType,
                'tipo_calculo' => $type,
                'importe' => $amount,
                'mantenimiento' => $hasMaintenance && $rule['valor_mant'] !== null ? (float) $rule['valor_mant'] : 0.0,
            ];
            $result['reglas_total'] += $amount;
        }
        $result['reglas_total'] = round($result['reglas_total'], 2);

        if (!energia_table_exists($pdo, 'mod_energia_comisiones_objetivos') || (int) ($contract['owner_user_id'] ?? 0) <= 0) {
            return $result;
        }
        $start = $period . '-01';
        $end = date('Y-m-t', strtotime($start));
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_energia_contratos WHERE owner_user_id = ? AND estado = "activo" AND fecha_alta >= ? AND fecha_alta <= ? AND ' . energia_contract_active_where($pdo, ''));
        $countStmt->execute([(int) $contract['owner_user_id'], $start, $end]);
        $count = (int) $countStmt->fetchColumn();
        $result['contratos_periodo'] = $count;
        if ($count <= 0) {
            return $result;
        }
        $supportsObjectiveGerencia = energia_table_has_column($pdo, 'mod_energia_comisiones_objetivos', 'gerencia_id');
        $objectiveSql = 'SELECT * FROM mod_energia_comisiones_objetivos WHERE activo = 1 AND contratos_desde <= ? AND (contratos_hasta IS NULL OR contratos_hasta >= ?)';
        $objectiveParams = [$count, $count];
        if ($supportsObjectiveGerencia) {
            $objectiveSql .= ' AND (gerencia_id = ? OR gerencia_id IS NULL) ORDER BY CASE WHEN gerencia_id = ? THEN 0 ELSE 1 END, contratos_desde DESC, id DESC LIMIT 1';
            $objectiveParams[] = (int) ($contract['gerencia_id'] ?? 0);
            $objectiveParams[] = (int) ($contract['gerencia_id'] ?? 0);
        } else {
            $objectiveSql .= ' ORDER BY contratos_desde DESC, id DESC LIMIT 1';
        }
        $objectiveStmt = $pdo->prepare($objectiveSql);
        $objectiveStmt->execute($objectiveParams);
        $objective = $objectiveStmt->fetch(PDO::FETCH_ASSOC);
        if (!$objective) {
            return $result;
        }
        $base = max((float) $objective['importe_garantizado'], $count * (float) $objective['comision_por_contrato']);
        $maintenanceCountStmt = $pdo->prepare('SELECT datos_json FROM mod_energia_contratos WHERE owner_user_id = ? AND estado = "activo" AND fecha_alta >= ? AND fecha_alta <= ? AND ' . energia_contract_active_where($pdo, ''));
        $maintenanceCountStmt->execute([(int) $contract['owner_user_id'], $start, $end]);
        $maintenanceCount = 0;
        foreach ($maintenanceCountStmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $contractData) {
            $rowData = json_decode((string) $contractData, true);
            if (!is_array($rowData) || strtolower(trim((string) ($rowData['mantenimiento'] ?? 'si'))) !== 'no') {
                $maintenanceCount++;
            }
        }
        $maintenanceBonus = $objective['bonus_mant'] !== null ? $maintenanceCount * (float) $objective['bonus_mant'] : 0.0;
        $result['objetivo'] = [
            'id' => (int) $objective['id'],
            'gerencia_id' => (int) ($objective['gerencia_id'] ?? 0),
            'descripcion' => (string) ($objective['descripcion'] ?? ''),
            'importe_garantizado' => (float) $objective['importe_garantizado'],
            'comision_por_contrato' => (float) $objective['comision_por_contrato'],
            'bonus_mant' => $objective['bonus_mant'] !== null ? (float) $objective['bonus_mant'] : null,
            'mantenimientos' => $maintenanceCount,
        ];
        $result['objetivo_total'] = round($base + $maintenanceBonus, 2);
    } catch (Throwable $e) {
        error_log('[energia] commission policy preview: ' . $e->getMessage());
    }
    return $result;
}

function energia_db_has_tables(PDO $pdo): bool
{
    return energia_table_exists($pdo, 'mod_energia_contratos');
}

function energia_contract_active_where(PDO $pdo, string $alias = 'c'): string
{
    if (!energia_table_has_column($pdo, 'mod_energia_contratos', 'deleted_at')) {
        return '1=1';
    }
    $alias = trim($alias);
    $prefix = $alias !== '' ? $alias . '.' : '';
    return $prefix . 'deleted_at IS NULL';
}

function energia_contract_archived_where(PDO $pdo, string $alias = 'c'): string
{
    if (!energia_table_has_column($pdo, 'mod_energia_contratos', 'deleted_at')) {
        return '1=0';
    }
    $alias = trim($alias);
    $prefix = $alias !== '' ? $alias . '.' : '';
    return $prefix . 'deleted_at IS NOT NULL';
}

function energia_contract_unblocked_where(PDO $pdo, string $alias = 'c'): string
{
    if (!energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado')) {
        return '1=1';
    }
    $alias = trim($alias);
    $prefix = $alias !== '' ? $alias . '.' : '';
    return 'COALESCE(' . $prefix . 'bloqueado, 0) = 0';
}

function energia_normalize_supply_code(?string $value): string
{
    $value = strtoupper(trim((string) $value));
    return preg_replace('/[^A-Z0-9]/', '', $value) ?? '';
}

/** Devuelve un IBAN sin separadores para persistirlo y compararlo de forma estable. */
function energia_normalize_iban(?string $value): string
{
    return energia_normalize_supply_code($value);
}

/**
 * Comprueba el checksum MOD-97 de un IBAN. Un valor vacío es admisible porque
 * hay contratos sin domiciliación; la obligatoriedad pertenece al flujo que
 * la requiera. España sí exige su longitud exacta de 24 caracteres.
 */
function energia_iban_is_valid(?string $value): bool
{
    $iban = energia_normalize_iban($value);
    if ($iban === '') {
        return true;
    }
    if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban)) {
        return false;
    }
    if (str_starts_with($iban, 'ES') && strlen($iban) !== 24) {
        return false;
    }

    $remainder = 0;
    $rearranged = substr($iban, 4) . substr($iban, 0, 4);
    foreach (str_split($rearranged) as $character) {
        $digits = ctype_alpha($character) ? (string) (ord($character) - 55) : $character;
        foreach (str_split($digits) as $digit) {
            $remainder = (($remainder * 10) + (int) $digit) % 97;
        }
    }
    return $remainder === 1;
}

/** Regla de captura de Iberlux: ES + 18-20 caracteres alfanuméricos en total. */
function energia_cups_is_valid(?string $value): bool
{
    $cups = energia_normalize_supply_code($value);
    if ($cups === '') {
        return true;
    }

    return str_starts_with($cups, 'ES')
        && strlen($cups) >= 18
        && strlen($cups) <= 20;
}

/** Iberlux registra la potencia eléctrica con tres decimales (p. ej. 4.600). */
function energia_normalize_power(?string $value): string
{
    return str_replace(',', '.', preg_replace('/\s+/', '', trim((string) $value)) ?? '');
}

function energia_power_is_valid(?string $value): bool
{
    return (bool) preg_match('/^\d+\.\d{3}$/', energia_normalize_power($value));
}

/** Dirección geocodificada para que el contrato pueda situarse con certeza en Leaflet. */
function energia_supply_coordinates_are_valid(?string $latitude, ?string $longitude): bool
{
    if (!is_numeric($latitude) || !is_numeric($longitude)) {
        return false;
    }
    $lat = (float) $latitude;
    $lon = (float) $longitude;
    return $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180;
}

/**
 * Equivalente servidor de la tabla CTE usada por Iberlux. La ciudad tiene
 * prioridad sobre la provincia para que una dirección validada sea estable.
 */
function energia_cte_zone_for_location(?string $city, ?string $province): string
{
    $zones = [
        'almeria'=>'A4','cadiz'=>'A3','huelva'=>'A3','malaga'=>'A3','murcia'=>'B3','alicante'=>'B4','castellon'=>'B3','valencia'=>'B3','las palmas'=>'A3','santa cruz de tenerife'=>'A3',
        'sevilla'=>'A4','cordoba'=>'B4','jaen'=>'C3','granada'=>'B3','badajoz'=>'B4','caceres'=>'B4','toledo'=>'B4','ciudad real'=>'B4','barcelona'=>'C2','tarragona'=>'B3','girona'=>'C2',
        'zaragoza'=>'B3','huesca'=>'D3','teruel'=>'D2','lleida'=>'C3','lerida'=>'C3','baleares'=>'B3','palma'=>'B3','illes balears'=>'B3','albacete'=>'D1','cuenca'=>'D1','la rioja'=>'D1','logrono'=>'D1',
        'navarra'=>'D1','pamplona'=>'D1','alava'=>'E1','vitoria'=>'E1','vitoria gasteiz'=>'E1','guipuzcoa'=>'D1','gipuzkoa'=>'D1','san sebastian'=>'D1','vizcaya'=>'C1','bizkaia'=>'C1','bilbao'=>'C1',
        'cantabria'=>'C1','santander'=>'C1','asturias'=>'C1','oviedo'=>'C1','a coruna'=>'C1','la coruna'=>'C1','coruna'=>'C1','pontevedra'=>'C2','lugo'=>'D1','ourense'=>'D2','orense'=>'D2',
        'madrid'=>'D3','segovia'=>'D2','avila'=>'E1','burgos'=>'D1','soria'=>'E1','valladolid'=>'D2','palencia'=>'D2','salamanca'=>'D2','zamora'=>'D2','leon'=>'D2','ceuta'=>'A3','melilla'=>'A3',
    ];
    $normalize = static function (?string $value): string {
        $raw = (string) $value;
        $value = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
        $value = trim($value);
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        return trim((string) preg_replace('/[^a-z\s]/', '', $ascii === false ? $value : $ascii));
    };
    foreach ([$city, $province] as $location) {
        $key = $normalize($location);
        if ($key !== '' && isset($zones[$key])) {
            return $zones[$key];
        }
    }
    return '';
}

function energia_duplicate_candidates(array $contractData): array
{
    $result = [];
    foreach ([
        'cups' => 'CUPS luz',
        'cups_gas' => 'CUPS gas',
        'cliente_doc' => 'Documento titular',
    ] as $field => $label) {
        $normalized = energia_normalize_supply_code((string) ($contractData[$field] ?? ''));
        if ($normalized === '') {
            continue;
        }
        $result[$field] = [
            'label' => $label,
            'normalized' => $normalized,
        ];
    }
    return $result;
}

function energia_find_duplicate_contracts(PDO $pdo, array $contractData, int $excludeId = 0): array
{
    if (!energia_db_has_tables($pdo)) {
        return [];
    }
    $candidates = energia_duplicate_candidates($contractData);
    if ($candidates === []) {
        return [];
    }

    $where = [];
    $params = [];
    foreach ($candidates as $field => $meta) {
        $where[] = 'REPLACE(REPLACE(UPPER(COALESCE(' . $field . ', "")), " ", ""), "-", "") = ?';
        $params[] = $meta['normalized'];
    }
    if ($where === []) {
        return [];
    }

    $sql = '
        SELECT id, contrato_ref, cliente_nombre, cups, cups_gas, estado, bloqueado
        FROM mod_energia_contratos
        WHERE (' . implode(' OR ', $where) . ')
          AND ' . energia_contract_active_where($pdo, '') . '
          AND ' . energia_contract_unblocked_where($pdo, '') . '
    ';
    if ($excludeId > 0) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    $sql .= ' ORDER BY updated_at DESC, id DESC LIMIT 10';

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }

    $duplicates = [];
    foreach ($rows as $row) {
        $matchedBy = [];
        $existingCodes = [
            'cups' => energia_normalize_supply_code((string) ($row['cups'] ?? '')),
            'cups_gas' => energia_normalize_supply_code((string) ($row['cups_gas'] ?? '')),
            'cliente_doc' => energia_normalize_supply_code((string) ($row['cliente_doc'] ?? '')),
        ];
        foreach ($candidates as $field => $meta) {
            if (($existingCodes[$field] ?? '') === $meta['normalized']) {
                $matchedBy[] = $meta['label'];
            }
        }
        if ($matchedBy === []) {
            continue;
        }
        $row['matched_by'] = array_values(array_unique($matchedBy));
        $duplicates[] = $row;
    }

    return $duplicates;
}

function energia_duplicate_summary(array $duplicates): string
{
    if ($duplicates === []) {
        return '';
    }
    $parts = [];
    foreach ($duplicates as $duplicate) {
        $ref = trim((string) ($duplicate['contrato_ref'] ?? ''));
        $client = trim((string) ($duplicate['cliente_nombre'] ?? ''));
        $matched = implode(', ', (array) ($duplicate['matched_by'] ?? []));
        $parts[] = ($ref !== '' ? $ref : ('Contrato #' . (int) ($duplicate['id'] ?? 0))) . ($client !== '' ? (' · ' . $client) : '') . ($matched !== '' ? (' [' . $matched . ']') : '');
    }
    return implode(' | ', $parts);
}

function energia_contract_document_rows_from_paths(array $paths): array
{
    $rows = [];
    foreach ($paths as $path) {
        $path = trim((string) $path);
        if ($path === '') {
            continue;
        }
        $rows[] = [
            'id' => 0,
            'original_name' => basename($path),
            'filename' => basename($path),
            'mime_type' => '',
            'size' => 0,
            'path' => $path,
            'created_at' => '',
            'is_legacy' => true,
        ];
    }
    return $rows;
}

/**
 * ElFinder permite añadir archivos directamente a la carpeta contextual del
 * contrato. Esos archivos no siempre pasan por MediaLibrary, por lo que no
 * necesariamente tendrán una fila previa en core_media. La ficha del
 * contrato debe seguir mostrando el expediente real, no solo su índice.
 *
 * @return array<int,array<string,mixed>>
 */
function energia_contract_elfinder_document_rows(int $contractId, int $limit = 100): array
{
    if ($contractId <= 0) {
        return [];
    }

    $relativeRoot = app_module_upload_relative_dir('energia', 'contract/' . $contractId);
    $root = app_module_upload_dir('energia', 'contract/' . $contractId);
    $realRoot = realpath($root);
    if (!is_string($realRoot) || $realRoot === '' || !is_dir($realRoot)) {
        return [];
    }

    $rows = [];
    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $realFile = $file->getRealPath();
            if (!is_string($realFile) || $realFile === '' || !str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($realFile, strlen($realRoot) + 1));
            if ($relative === '' || str_starts_with($relative, '.')) {
                continue;
            }
            $mime = function_exists('mime_content_type') ? (string) (@mime_content_type($realFile) ?: '') : '';
            $rows[] = [
                'id' => 0,
                'original_name' => $file->getFilename(),
                'filename' => $file->getFilename(),
                'mime_type' => $mime,
                'size' => max(0, (int) $file->getSize()),
                'path' => $relativeRoot . '/' . $relative,
                'created_at' => date('Y-m-d H:i:s', max(0, (int) $file->getMTime())),
                'is_legacy' => false,
                'is_elfinder_file' => true,
            ];
            if (count($rows) >= max(1, min(200, $limit))) {
                break;
            }
        }
    } catch (Throwable $e) {
        return [];
    }

    usort($rows, static fn(array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
    return $rows;
}

function energia_contract_documents(PDO $pdo, int $contractId, array $legacyData = [], int $limit = 25): array
{
    $documents = [];
    $seenPaths = [];
    if ($contractId > 0 && energia_table_exists($pdo, 'core_media')) {
        try {
            $limit = max(1, min(100, $limit));
            $stmt = $pdo->prepare('
                SELECT id, original_name, filename, mime_type, size, path, created_at
                FROM core_media
                WHERE entity_type IN (?, ?) AND entity_id = ?
                ORDER BY created_at DESC, id DESC
                LIMIT ' . $limit
            );
            // `energia_contract` fue el contexto del cargador anterior. Se
            // conserva solo para que los expedientes existentes no pierdan
            // visibilidad al pasar a la carpeta estándar `contract/<id>`.
            $stmt->execute([energia_contract_document_entity_type(), 'energia_contract', $contractId]);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $path = trim((string) ($row['path'] ?? ''));
                if ($path !== '') {
                    $seenPaths[$path] = true;
                }
                $row['is_legacy'] = false;
                $row['is_elfinder_file'] = false;
                $documents[] = $row;
            }
        } catch (Throwable $e) {
        }
    }

    $legacyPaths = [];
    if (isset($legacyData['documentos']) && is_array($legacyData['documentos'])) {
        $legacyPaths = array_values(array_filter(array_map(static fn($value): string => trim((string) $value), $legacyData['documentos']), static fn(string $value): bool => $value !== ''));
    }
    if ($legacyPaths !== []) {
        foreach (energia_contract_document_rows_from_paths($legacyPaths) as $row) {
            $path = trim((string) ($row['path'] ?? ''));
            if ($path !== '' && isset($seenPaths[$path])) {
                continue;
            }
            if ($path !== '') {
                $seenPaths[$path] = true;
            }
            $documents[] = $row;
        }
    }

    foreach (energia_contract_elfinder_document_rows($contractId, $limit) as $row) {
        $path = trim((string) ($row['path'] ?? ''));
        if ($path === '' || isset($seenPaths[$path])) {
            continue;
        }
        $seenPaths[$path] = true;
        $documents[] = $row;
    }

    usort($documents, static fn(array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

    return array_slice($documents, 0, max(1, min(100, $limit)));
}

function energia_register_contract_media(PDO $pdo, int $contractId, array $documents, ?int $actorUserId = null): void
{
    if ($contractId <= 0 || $documents === [] || !energia_table_exists($pdo, 'core_media')) {
        return;
    }
    try {
        $stmt = $pdo->prepare('
            INSERT INTO core_media (
                filename,
                original_name,
                mime_type,
                size,
                path,
                thumbnail_path,
                uploaded_by,
                entity_type,
                entity_id,
                access_scope,
                created_at
            ) VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, CURRENT_TIMESTAMP)
        ');
        foreach ($documents as $document) {
            $path = trim((string) ($document['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $stmt->execute([
                trim((string) ($document['filename'] ?? basename($path))) ?: basename($path),
                trim((string) ($document['original_name'] ?? basename($path))) ?: basename($path),
                trim((string) ($document['mime_type'] ?? 'application/octet-stream')) ?: 'application/octet-stream',
                max(0, (int) ($document['size'] ?? 0)),
                $path,
                $actorUserId,
                energia_contract_document_entity_type(),
                $contractId,
                'owner_admin',
            ]);
        }
    } catch (Throwable $e) {
        error_log('[energia] register contract media: ' . $e->getMessage());
    }
}

/**
 * Normaliza los adjuntos multipart de FilePond antes de crear el expediente.
 * FilePond usa storeAsFile, por lo que el servidor conserva la validación y
 * decide el destino definitivo tras obtener el ID del contrato.
 *
 * @return array<int,array<string,mixed>>
 */
function energia_pending_contract_uploads(mixed $rawFiles): array
{
    if (!is_array($rawFiles) || !is_array($rawFiles['name'] ?? null)) {
        return [];
    }
    $names = (array) ($rawFiles['name'] ?? []);
    $tmpNames = (array) ($rawFiles['tmp_name'] ?? []);
    $errors = (array) ($rawFiles['error'] ?? []);
    $sizes = (array) ($rawFiles['size'] ?? []);
    $types = (array) ($rawFiles['type'] ?? []);
    if (count($names) > 10) {
        throw new RuntimeException('Puedes adjuntar un máximo de 10 documentos al crear el contrato.');
    }

    $files = [];
    foreach ($names as $index => $name) {
        $name = trim((string) $name);
        $error = (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE || $name === '') {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Uno de los documentos no se pudo subir correctamente.');
        }
        $tmpName = (string) ($tmpNames[$index] ?? '');
        $size = (int) ($sizes[$index] ?? 0);
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new RuntimeException('Se detectó un documento temporal inválido.');
        }
        if ($size <= 0 || $size > 15 * 1024 * 1024) {
            throw new RuntimeException('Cada documento debe pesar entre 1 byte y 15 MB.');
        }
        $files[] = [
            'name' => $name,
            'tmp_name' => $tmpName,
            'error' => $error,
            'size' => $size,
            'type' => (string) ($types[$index] ?? ''),
        ];
    }
    return $files;
}

/**
 * Mueve los adjuntos validados a uploads/media/contract/<id>, la misma ruta
 * que bloquea elFinder al abrir el expediente, y los registra en core_media.
 * Si falla alguno, elimina los ya guardados para no dejar media huérfana.
 *
 * @param array<int,array<string,mixed>> $pendingFiles
 * @return array<int,array<string,mixed>>
 */
function energia_store_new_contract_uploads(PDO $pdo, int $contractId, array $pendingFiles, ?int $actorUserId): array
{
    if ($pendingFiles === []) {
        return [];
    }
    if ($contractId <= 0 || !energia_table_exists($pdo, 'core_media')) {
        throw new RuntimeException('No se puede preparar la carpeta documental del contrato.');
    }
    require_once dirname(__DIR__, 3) . '/src/Media/MediaLibrary.php';
    $library = new \App\Media\MediaLibrary($pdo, dirname(__DIR__, 3));
    $stored = [];
    try {
        foreach ($pendingFiles as $file) {
            $result = $library->upload($file, [
                'uploaded_by' => (int) $actorUserId,
                'entity_type' => energia_contract_document_entity_type(),
                'entity_id' => $contractId,
                'access_scope' => 'owner_admin',
                'max_size' => 15 * 1024 * 1024,
                'relative_dir' => app_module_upload_relative_dir('energia', 'contract/' . $contractId),
            ]);
            if (empty($result['ok']) || !is_array($result['media'] ?? null)) {
                throw new RuntimeException((string) ($result['error'] ?? 'No se pudo guardar uno de los documentos.'));
            }
            $stored[] = $result['media'];
        }
        return $stored;
    } catch (Throwable $e) {
        foreach ($stored as $media) {
            $path = trim((string) ($media['path'] ?? ''));
            if ($path !== '') {
                $library->deletePath($path);
            }
            $mediaId = (int) ($media['id'] ?? 0);
            if ($mediaId > 0) {
                $delete = $pdo->prepare('DELETE FROM core_media WHERE id = ?');
                $delete->execute([$mediaId]);
            }
        }
        throw $e;
    }
}

function energia_create_duplicate_review(PDO $pdo, int $contratoId, array $duplicates, ?int $actorId = null, string $notes = ''): void
{
    if ($contratoId <= 0 || $duplicates === [] || !energia_db_has_tables($pdo)) {
        return;
    }
    try {
        $stmt = $pdo->prepare('
            INSERT INTO mod_energia_desbloqueos (contrato_id, contrato_duplicado_id, criterio, valor_detectado, estado, notas_solicitud, created_by)
            VALUES (?, ?, ?, ?, "pendiente", ?, ?)
        ');
        foreach ($duplicates as $duplicate) {
            $matchedBy = (array) ($duplicate['matched_by'] ?? []);
            $criterion = implode(', ', $matchedBy);
            $valueDetected = '';
            if (in_array('CUPS luz', $matchedBy, true)) {
                $valueDetected = energia_normalize_supply_code((string) ($duplicate['cups'] ?? ''));
            } elseif (in_array('CUPS gas', $matchedBy, true)) {
                $valueDetected = energia_normalize_supply_code((string) ($duplicate['cups_gas'] ?? ''));
            } elseif (in_array('Documento titular', $matchedBy, true)) {
                $valueDetected = energia_normalize_supply_code((string) ($duplicate['cliente_doc'] ?? ''));
            }
            $stmt->execute([
                $contratoId,
                (int) ($duplicate['id'] ?? 0),
                $criterion !== '' ? $criterion : 'CUPS duplicado',
                $valueDetected !== '' ? $valueDetected : null,
                $notes !== '' ? $notes : null,
                $actorId,
            ]);
        }
    } catch (Throwable $e) {
        error_log('[energia] duplicate review: ' . $e->getMessage());
    }
}

function energia_resolve_pending_duplicate_reviews(PDO $pdo, int $contratoId, string $state = 'rechazado', ?int $actorId = null, string $notes = ''): void
{
    if ($contratoId <= 0 || !energia_db_has_tables($pdo)) {
        return;
    }
    try {
        $stmt = $pdo->prepare('
            UPDATE mod_energia_desbloqueos
            SET estado = ?, notas_revision = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP
            WHERE contrato_id = ? AND estado = "pendiente"
        ');
        $stmt->execute([
            in_array($state, ['aprobado', 'rechazado'], true) ? $state : 'rechazado',
            $notes !== '' ? $notes : null,
            $actorId,
            $contratoId,
        ]);
    } catch (Throwable $e) {
        error_log('[energia] resolve duplicate reviews: ' . $e->getMessage());
    }
}

function energia_contract_purge_guard(PDO $pdo, int $contratoId): array
{
    $result = [
        'allowed' => false,
        'reason' => 'Contrato invalido.',
        'liquidacion_items' => 0,
    ];
    if ($contratoId <= 0 || !energia_db_has_tables($pdo)) {
        return $result;
    }
    if (!energia_table_has_column($pdo, 'mod_energia_contratos', 'deleted_at')) {
        $result['reason'] = 'La purga permanente requiere archivado lógico activo.';
        return $result;
    }

    try {
        $contractStmt = $pdo->prepare('SELECT id FROM mod_energia_contratos WHERE id = ? AND ' . energia_contract_archived_where($pdo, '') . ' LIMIT 1');
        $contractStmt->execute([$contratoId]);
        if (!$contractStmt->fetchColumn()) {
            $result['reason'] = 'Solo se pueden purgar contratos archivados.';
            return $result;
        }

        $liquidacionItems = 0;
        try {
            $itemsStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_energia_liquidacion_items WHERE contrato_id = ?');
            $itemsStmt->execute([$contratoId]);
            $liquidacionItems = (int) $itemsStmt->fetchColumn();
        } catch (Throwable $e) {
            $liquidacionItems = 0;
        }
        $result['liquidacion_items'] = $liquidacionItems;
        if ($liquidacionItems > 0) {
            $result['reason'] = 'No se puede purgar: el contrato ya participa en liquidaciones historicas.';
            return $result;
        }

        $result['allowed'] = true;
        $result['reason'] = '';
    } catch (Throwable $e) {
        $result['reason'] = 'No se pudo validar la purga del contrato.';
    }

    return $result;
}

function energia_sync_client_from_contract(PDO $pdo, array $contractData, array $extraData = [], int $preferredClientId = 0): ?int
{
    if (!energia_table_has_column($pdo, 'clients', 'id')) {
        return $preferredClientId > 0 ? $preferredClientId : null;
    }

    $clientName = trim((string) ($contractData['cliente_nombre'] ?? ''));
    if ($clientName === '') {
        return $preferredClientId > 0 ? $preferredClientId : null;
    }

    $documentColumn = energia_table_has_column($pdo, 'clients', 'document_id')
        ? 'document_id'
        : (energia_table_has_column($pdo, 'clients', 'dni') ? 'dni' : '');
    $normalizedDoc = energia_normalize_supply_code((string) ($contractData['cliente_doc'] ?? ''));
    $address = trim((string) ($extraData['dir_suministro_1'] ?? ''));
    $zipCode = trim((string) ($extraData['cp'] ?? ''));
    $city = trim((string) ($extraData['ciudad'] ?? ''));
    $province = trim((string) ($extraData['provincia'] ?? ''));
    $country = energia_table_has_column($pdo, 'clients', 'country') ? 'España' : '';

    try {
        $targetClient = null;
        if ($preferredClientId > 0) {
            $preferredStmt = $pdo->prepare('SELECT * FROM clients WHERE id = ? LIMIT 1');
            $preferredStmt->execute([$preferredClientId]);
            $row = $preferredStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $targetClient = $row;
            }
        }

        if (!is_array($targetClient) && $normalizedDoc !== '' && $documentColumn !== '') {
            $docStmt = $pdo->prepare('
                SELECT *
                FROM clients
                WHERE UPPER(REPLACE(REPLACE(COALESCE(' . $documentColumn . ', ""), " ", ""), "-", "")) = ?
                ORDER BY id ASC
                LIMIT 1
            ');
            $docStmt->execute([$normalizedDoc]);
            $row = $docStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $targetClient = $row;
            }
        }

        if (!is_array($targetClient)) {
            $nameStmt = $pdo->prepare('SELECT * FROM clients WHERE LOWER(name) = LOWER(?) ORDER BY id ASC LIMIT 1');
            $nameStmt->execute([$clientName]);
            $row = $nameStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $targetClient = $row;
            }
        }

        if (is_array($targetClient)) {
            $updateMap = [];
            if ($documentColumn !== '' && $normalizedDoc !== '' && trim((string) ($targetClient[$documentColumn] ?? '')) === '') {
                $updateMap[$documentColumn] = trim((string) ($contractData['cliente_doc'] ?? ''));
            }
            if (energia_table_has_column($pdo, 'clients', 'address') && $address !== '' && trim((string) ($targetClient['address'] ?? '')) === '') {
                $updateMap['address'] = $address;
            }
            if (energia_table_has_column($pdo, 'clients', 'zip_code') && $zipCode !== '' && trim((string) ($targetClient['zip_code'] ?? '')) === '') {
                $updateMap['zip_code'] = $zipCode;
            }
            if (energia_table_has_column($pdo, 'clients', 'city') && $city !== '' && trim((string) ($targetClient['city'] ?? '')) === '') {
                $updateMap['city'] = $city;
            }
            if (energia_table_has_column($pdo, 'clients', 'province') && $province !== '' && trim((string) ($targetClient['province'] ?? '')) === '') {
                $updateMap['province'] = $province;
            }
            if (energia_table_has_column($pdo, 'clients', 'country') && $country !== '' && trim((string) ($targetClient['country'] ?? '')) === '') {
                $updateMap['country'] = $country;
            }
            if ($updateMap !== []) {
                $set = [];
                $params = [];
                foreach ($updateMap as $column => $value) {
                    $set[] = $column . ' = ?';
                    $params[] = $value;
                }
                $params[] = (int) ($targetClient['id'] ?? 0);
                $updateStmt = $pdo->prepare('UPDATE clients SET ' . implode(', ', $set) . ' WHERE id = ?');
                $updateStmt->execute($params);
            }
            return (int) ($targetClient['id'] ?? 0) > 0 ? (int) $targetClient['id'] : null;
        }

        $insertMap = ['name' => $clientName];
        if (energia_table_has_column($pdo, 'clients', 'client_type')) {
            $insertMap['client_type'] = 'persona';
        }
        if ($documentColumn !== '' && $normalizedDoc !== '') {
            $insertMap[$documentColumn] = trim((string) ($contractData['cliente_doc'] ?? ''));
        }
        if (energia_table_has_column($pdo, 'clients', 'address') && $address !== '') {
            $insertMap['address'] = $address;
        }
        if (energia_table_has_column($pdo, 'clients', 'zip_code') && $zipCode !== '') {
            $insertMap['zip_code'] = $zipCode;
        }
        if (energia_table_has_column($pdo, 'clients', 'city') && $city !== '') {
            $insertMap['city'] = $city;
        }
        if (energia_table_has_column($pdo, 'clients', 'province') && $province !== '') {
            $insertMap['province'] = $province;
        }
        if (energia_table_has_column($pdo, 'clients', 'country') && $country !== '') {
            $insertMap['country'] = $country;
        }

        $columns = array_keys($insertMap);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $insertStmt = $pdo->prepare('INSERT INTO clients (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')');
        $insertStmt->execute(array_values($insertMap));
        $newId = (int) $pdo->lastInsertId();
        return $newId > 0 ? $newId : null;
    } catch (Throwable $e) {
        error_log('[energia] sync client: ' . $e->getMessage());
        return $preferredClientId > 0 ? $preferredClientId : null;
    }
}

function energia_duplicate_reviews_snapshot(PDO $pdo, array $filters = [], int $limit = 5): array
{
    $snapshot = [
        'pending_count' => 0,
        'items' => [],
    ];
    if (
        !energia_db_has_tables($pdo)
        || !energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado')
        || !energia_table_has_column($pdo, 'mod_energia_desbloqueos', 'estado')
    ) {
        return $snapshot;
    }

    try {
        $roleFilters = energia_contract_role_filters($pdo, $filters);
        $accessScope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_duplicate_snapshot_access');
        $where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []));
        $params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []));
        $where[] = 'd.estado = :estado_pendiente';
        $where[] = energia_contract_active_where($pdo, 'c');
        $where[] = 'COALESCE(c.bloqueado, 0) = 1';
        $whereSql = ' WHERE ' . implode(' AND ', $where);
        $baseFrom = '
            FROM mod_energia_desbloqueos d
            INNER JOIN mod_energia_contratos c ON c.id = d.contrato_id
            LEFT JOIN mod_energia_contratos cd ON cd.id = d.contrato_duplicado_id
            LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
        ';
        $params[':estado_pendiente'] = 'pendiente';

        $countStmt = $pdo->prepare('SELECT COUNT(*) ' . $baseFrom . $whereSql);
        $countStmt->execute($params);
        $snapshot['pending_count'] = (int) $countStmt->fetchColumn();

        $limit = max(1, min(20, $limit));
        $itemsStmt = $pdo->prepare('
            SELECT d.id, d.contrato_id, d.contrato_duplicado_id, d.criterio, d.valor_detectado, d.created_at,
                   c.contrato_ref, c.cliente_nombre, c.estado, c.gerencia_id,
                   cd.contrato_ref AS contrato_duplicado_ref,
                   cd.cliente_nombre AS contrato_duplicado_cliente
            ' . $baseFrom . $whereSql . '
            ORDER BY d.created_at DESC, d.id DESC
            LIMIT ' . $limit);
        $itemsStmt->execute($params);
        $snapshot['items'] = $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $actorId = (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
        $groupId = (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0);
        if ($actorId > 0) {
            foreach ($snapshot['items'] as &$item) {
                $duplicateId = (int) ($item['contrato_duplicado_id'] ?? 0);
                if ($duplicateId > 0 && !energia_contract_is_accessible($pdo, $duplicateId, $actorId, $groupId ?: null, true)) {
                    $item['contrato_duplicado_ref'] = 'Contrato fuera de tu alcance';
                    $item['contrato_duplicado_cliente'] = '';
                }
            }
            unset($item);
        }
    } catch (Throwable $e) {
    }

    return $snapshot;
}

function energia_parse_retrocomision_days(?string $value): ?int
{
    $value = strtolower(trim((string) $value));
    if ($value === '' || in_array($value, ['sin_periodo', 'sin periodo', 'sin retro', 'no'], true)) {
        return null;
    }
    if (ctype_digit($value)) {
        $days = (int) $value;
        return $days > 0 ? $days : null;
    }
    if (preg_match('/(\d+)\s*(dia|dias|d)\b/u', $value, $matches)) {
        return max(1, (int) ($matches[1] ?? 0));
    }
    if (preg_match('/(\d+)\s*(mes|meses|m)\b/u', $value, $matches)) {
        return max(1, (int) ($matches[1] ?? 0)) * 30;
    }
    if (preg_match('/(\d+)\s*(ano|anos|año|años|y)\b/u', $value, $matches)) {
        return max(1, (int) ($matches[1] ?? 0)) * 365;
    }
    return null;
}

function energia_contract_renewal_base_date(array $contractRow): ?string
{
    foreach (['fecha_activacion', 'fecha_alta', 'created_at'] as $field) {
        $value = trim((string) ($contractRow[$field] ?? ''));
        if ($value !== '') {
            return substr($value, 0, 10);
        }
    }
    return null;
}

function energia_contract_renewal_due_meta(array $contractRow): ?array
{
    $datos = json_decode((string) ($contractRow['datos_json'] ?? ''), true);
    $datos = is_array($datos) ? $datos : [];

    // La fecha comercial declarada es la fuente de verdad. El cálculo por
    // retrocomisión se conserva como compatibilidad para el histórico previo.
    $commercialDueRaw = trim((string) ($datos['fecha_vencimiento_comercial'] ?? ''));
    if ($commercialDueRaw !== '') {
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $due = DateTimeImmutable::createFromFormat('!' . $format, $commercialDueRaw);
            $errors = DateTimeImmutable::getLastErrors();
            if ($due instanceof DateTimeImmutable && ($errors === false || ((int) ($errors['warning_count'] ?? 0) === 0 && (int) ($errors['error_count'] ?? 0) === 0))) {
                $today = new DateTimeImmutable(date('Y-m-d'));
                $daysRemaining = (int) $today->diff($due)->format('%r%a');
                return [
                    'source' => 'fecha_comercial',
                    'source_label' => 'Vencimiento comercial',
                    'retro_raw' => '',
                    'retro_days' => null,
                    'base_date' => null,
                    'due_date' => $due->format('Y-m-d'),
                    'days_remaining' => $daysRemaining,
                    'is_overdue' => $daysRemaining < 0,
                ];
            }
        }
    }

    $retroRaw = trim((string) ($datos['retrocomision'] ?? ''));
    $retroDays = energia_parse_retrocomision_days($retroRaw);
    if ($retroDays === null) {
        return null;
    }

    $baseDate = energia_contract_renewal_base_date($contractRow);
    if ($baseDate === null) {
        return null;
    }

    try {
        $base = new DateTimeImmutable($baseDate);
        $due = $base->modify('+' . $retroDays . ' days');
        $today = new DateTimeImmutable(date('Y-m-d'));
        $daysRemaining = (int) $today->diff($due)->format('%r%a');
        return [
            'source' => 'retrocomision',
            'source_label' => 'Estimado por retrocomisión',
            'retro_raw' => $retroRaw !== '' ? $retroRaw : ($retroDays . ' dias'),
            'retro_days' => $retroDays,
            'base_date' => $base->format('Y-m-d'),
            'due_date' => $due->format('Y-m-d'),
            'days_remaining' => $daysRemaining,
            'is_overdue' => $daysRemaining < 0,
        ];
    } catch (Throwable $e) {
        return null;
    }
}

function energia_contract_renewal_links(PDO $pdo, int $contratoId): array
{
    $result = [
        'supported' => energia_table_has_column($pdo, 'mod_energia_contratos', 'renewed_from_contract_id'),
        'parent' => null,
        'children' => [],
    ];
    if (!$result['supported'] || $contratoId <= 0 || !energia_db_has_tables($pdo)) {
        return $result;
    }

    try {
        $parentAccess = energia_contract_context_scope($pdo, [], 'p', 'energia_renewal_parent_access');
        $parentWhere = array_merge(['c.id = :energia_renewal_source_id'], (array) ($parentAccess['where'] ?? []));
        $parentParams = array_merge([':energia_renewal_source_id' => $contratoId], (array) ($parentAccess['params'] ?? []));
        $parentStmt = $pdo->prepare('
            SELECT p.id, p.contrato_ref, p.estado, p.cliente_nombre, p.fecha_alta, p.fecha_activacion
            FROM mod_energia_contratos c
            INNER JOIN mod_energia_contratos p ON p.id = c.renewed_from_contract_id
            WHERE ' . implode(' AND ', $parentWhere) . '
            LIMIT 1
        ');
        $parentStmt->execute($parentParams);
        $parent = $parentStmt->fetch(PDO::FETCH_ASSOC);
        $result['parent'] = is_array($parent) ? $parent : null;
    } catch (Throwable $e) {
        $result['parent'] = null;
    }

    try {
        $childAccess = energia_contract_context_scope($pdo, [], 'ch', 'energia_renewal_child_access');
        $childWhere = array_merge(['ch.renewed_from_contract_id = :energia_renewal_parent_id'], (array) ($childAccess['where'] ?? []));
        $childParams = array_merge([':energia_renewal_parent_id' => $contratoId], (array) ($childAccess['params'] ?? []));
        $childrenStmt = $pdo->prepare('
            SELECT ch.id, ch.contrato_ref, ch.estado, ch.cliente_nombre, ch.fecha_alta, ch.fecha_activacion
            FROM mod_energia_contratos ch
            WHERE ' . implode(' AND ', $childWhere) . '
            ORDER BY COALESCE(ch.fecha_activacion, ch.fecha_alta, ch.created_at) DESC, ch.id DESC
            LIMIT 20
        ');
        $childrenStmt->execute($childParams);
        $result['children'] = $childrenStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $result['children'] = [];
    }

    return $result;
}

function energia_contract_active_child_renewal_map(PDO $pdo, array $contractIds): array
{
    $map = [];
    $contractIds = array_values(array_unique(array_map(static fn($value): int => (int) $value, $contractIds)));
    $contractIds = array_values(array_filter($contractIds, static fn(int $value): bool => $value > 0));
    if ($contractIds === [] || !energia_table_has_column($pdo, 'mod_energia_contratos', 'renewed_from_contract_id')) {
        return $map;
    }

    try {
        $placeholders = [];
        $params = [];
        foreach ($contractIds as $index => $contractId) {
            $placeholder = ':energia_renewal_map_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $contractId;
        }
        $childAccess = energia_contract_context_scope($pdo, [], 'ch', 'energia_renewal_map_access');
        $where = array_merge([
            'ch.renewed_from_contract_id IN (' . implode(',', $placeholders) . ')',
            energia_contract_active_where($pdo, 'ch'),
            'COALESCE(ch.fecha_baja, "") = ""',
            'COALESCE(ch.fecha_cancelacion, "") = ""',
        ], (array) ($childAccess['where'] ?? []));
        $params = array_merge($params, (array) ($childAccess['params'] ?? []));
        $stmt = $pdo->prepare('
            SELECT ch.renewed_from_contract_id, COUNT(*) AS total, MAX(ch.id) AS latest_contract_id
            FROM mod_energia_contratos ch
            WHERE ' . implode(' AND ', $where) . '
            GROUP BY ch.renewed_from_contract_id
        ');
        $stmt->execute($params);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $parentId = (int) ($row['renewed_from_contract_id'] ?? 0);
            if ($parentId <= 0) {
                continue;
            }
            $map[$parentId] = [
                'count' => (int) ($row['total'] ?? 0),
                'latest_contract_id' => (int) ($row['latest_contract_id'] ?? 0),
            ];
        }
    } catch (Throwable $e) {
        return [];
    }

    return $map;
}

function energia_vencimientos_snapshot(PDO $pdo, array $filters = [], int $page = 1, int $perPage = 25): array
{
    $snapshot = [
        'summary' => [
            'vencidos' => 0,
            'vencen_30' => 0,
            'vencen_60' => 0,
            'con_vencimiento_comercial' => 0,
            'con_retro' => 0,
            'ya_renovados' => 0,
            'pendientes_renovar' => 0,
        ],
        'rows' => [],
        'pagination' => [
            'page' => 1,
            'per_page' => max(1, $perPage),
            'total_rows' => 0,
            'total_pages' => 1,
        ],
    ];
    if (!energia_db_has_tables($pdo)) {
        return $snapshot;
    }

    $roleFilters = energia_contract_role_filters($pdo, $filters);
    $accessScope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_renewals_snapshot_access');
    $where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []));
    $params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []));
    $where[] = energia_contract_active_where($pdo, 'c');
    $where[] = 'COALESCE(c.fecha_baja, "") = ""';
    $where[] = 'COALESCE(c.fecha_cancelacion, "") = ""';

    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(c.contrato_ref LIKE :q OR c.cliente_nombre LIKE :q OR COALESCE(c.cliente_doc, "") LIKE :q OR COALESCE(c.cups, "") LIKE :q OR COALESCE(c.cups_gas, "") LIKE :q)';
        $params[':q'] = '%' . $q . '%';
    }
    $service = trim((string) ($filters['servicio'] ?? ''));
    if ($service !== '') {
        $where[] = 'c.servicio = :servicio_venc';
        $params[':servicio_venc'] = $service;
    }
    $estado = trim((string) ($filters['estado'] ?? ''));
    if ($estado !== '') {
        $where[] = 'c.estado = :estado_venc';
        $params[':estado_venc'] = $estado;
    }
    $clientId = (int) ($filters['client_id'] ?? 0);
    if ($clientId > 0) {
        $where[] = 'c.client_id = :client_id_venc';
        $params[':client_id_venc'] = $clientId;
    }
    $comercializadoraId = (int) ($filters['comercializadora_id'] ?? 0);
    if ($comercializadoraId > 0) {
        $where[] = 'c.comercializadora_id = :comercializadora_id_venc';
        $params[':comercializadora_id_venc'] = $comercializadoraId;
    }
    $scope = strtolower(trim((string) ($filters['scope'] ?? 'vencidos')));
    $renewalStatus = strtolower(trim((string) ($filters['renewal_status'] ?? 'todos')));

    try {
        $sql = '
            SELECT c.id, c.client_id, c.contrato_ref, c.cliente_nombre, c.cliente_doc, c.cups, c.cups_gas, c.servicio, c.estado,
                   c.comercializadora_id, c.gerencia_id, c.owner_user_id, c.fecha_alta, c.fecha_activacion, c.fecha_baja, c.fecha_cancelacion,
                   c.datos_json, co.nombre AS comercializadora_nombre, g.nombre AS gerencia_nombre, ou.name AS comercial_nombre
            FROM mod_energia_contratos c
            LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
            LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
            LEFT JOIN users ou ON ou.id = c.owner_user_id
        ';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY c.fecha_activacion DESC, c.fecha_alta DESC, c.id DESC LIMIT 1000';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return $snapshot;
    }

    $activeRenewalMap = energia_contract_active_child_renewal_map($pdo, array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $rows));
    $decorated = [];
    foreach ($rows as $row) {
        $meta = energia_contract_renewal_due_meta($row);
        if ($meta === null) {
            continue;
        }
        if (($meta['source'] ?? '') === 'fecha_comercial') {
            $snapshot['summary']['con_vencimiento_comercial']++;
        } else {
            $snapshot['summary']['con_retro']++;
        }
        $renewalChild = $activeRenewalMap[(int) ($row['id'] ?? 0)] ?? ['count' => 0, 'latest_contract_id' => 0];
        $row['renewal_chain'] = [
            'has_active_child' => (int) ($renewalChild['count'] ?? 0) > 0,
            'active_child_count' => (int) ($renewalChild['count'] ?? 0),
            'latest_child_contract_id' => (int) ($renewalChild['latest_contract_id'] ?? 0),
        ];
        if (!empty($row['renewal_chain']['has_active_child'])) {
            $snapshot['summary']['ya_renovados']++;
        } else {
            $snapshot['summary']['pendientes_renovar']++;
        }
        $daysRemaining = (int) ($meta['days_remaining'] ?? 0);
        if ($daysRemaining < 0) {
            $snapshot['summary']['vencidos']++;
        } elseif ($daysRemaining <= 30) {
            $snapshot['summary']['vencen_30']++;
        } elseif ($daysRemaining <= 60) {
            $snapshot['summary']['vencen_60']++;
        }

        $include = match ($scope) {
            '30', 'vencen_30' => $daysRemaining >= 0 && $daysRemaining <= 30,
            '60', 'vencen_60' => $daysRemaining >= 31 && $daysRemaining <= 60,
            'todos' => true,
            default => $daysRemaining < 0,
        };
        $includeByRenewal = match ($renewalStatus) {
            'pendientes' => empty($row['renewal_chain']['has_active_child']),
            'renovados' => !empty($row['renewal_chain']['has_active_child']),
            default => true,
        };
        if (!$include || !$includeByRenewal) {
            continue;
        }

        $row['renewal'] = $meta;
        $decorated[] = $row;
    }

    usort($decorated, static function (array $a, array $b): int {
        $ad = (int) (($a['renewal']['days_remaining'] ?? 0));
        $bd = (int) (($b['renewal']['days_remaining'] ?? 0));
        if ($ad === $bd) {
            return strcmp((string) ($a['cliente_nombre'] ?? ''), (string) ($b['cliente_nombre'] ?? ''));
        }
        return $ad <=> $bd;
    });

    $perPage = max(1, min(1000, $perPage));
    $page = max(1, $page);
    $totalRows = count($decorated);
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $snapshot['rows'] = array_slice($decorated, $offset, $perPage);
    $snapshot['pagination'] = [
        'page' => $page,
        'per_page' => $perPage,
        'total_rows' => $totalRows,
        'total_pages' => $totalPages,
    ];

    return $snapshot;
}

function energia_renewal_alert_snapshot(PDO $pdo, array $filters = [], ?int $leadDays = null, int $limit = 25): array
{
    $settings = energia_renewal_alert_settings($pdo);
    $leadDays = $leadDays === null ? (int) ($settings['lead_days'] ?? 30) : max(0, $leadDays);
    $limit = max(1, min(1000, $limit));
    $base = energia_vencimientos_snapshot($pdo, $filters + [
        'scope' => 'todos',
        'renewal_status' => 'pendientes',
    ], 1, 1000);

    $alerts = [];
    $overdue = 0;
    $dueWithinWindow = 0;
    foreach (($base['rows'] ?? []) as $row) {
        $meta = is_array($row['renewal'] ?? null) ? $row['renewal'] : [];
        $daysRemaining = (int) ($meta['days_remaining'] ?? 0);
        if ($daysRemaining < 0) {
            $overdue++;
            $alerts[] = $row;
            continue;
        }
        if ($daysRemaining <= $leadDays) {
            $dueWithinWindow++;
            $alerts[] = $row;
        }
    }

    usort($alerts, static function (array $a, array $b): int {
        $ad = (int) (($a['renewal']['days_remaining'] ?? 0));
        $bd = (int) (($b['renewal']['days_remaining'] ?? 0));
        if ($ad === $bd) {
            return strcmp((string) ($a['cliente_nombre'] ?? ''), (string) ($b['cliente_nombre'] ?? ''));
        }
        return $ad <=> $bd;
    });

    return [
        'settings' => $settings,
        'summary' => [
            'lead_days' => $leadDays,
            'enabled' => !empty($settings['enabled']),
            'pending_total' => (int) (($base['summary']['pendientes_renovar'] ?? 0)),
            'overdue' => $overdue,
            'due_within_window' => $dueWithinWindow,
            'alert_total' => count($alerts),
        ],
        'rows' => array_slice($alerts, 0, $limit),
    ];
}

function energia_pending_payouts_snapshot(PDO $pdo, array $filters = [], int $limit = 5): array
{
    $snapshot = [
        'summary' => [
            'cerradas' => 0,
            'aprobadas' => 0,
            'importe_pendiente' => 0.0,
            'importe_por_aprobar' => 0.0,
            'importe_aprobado' => 0.0,
        ],
        'items' => [],
    ];
    if (!energia_db_has_tables($pdo)) {
        return $snapshot;
    }

    $limit = max(1, min(20, $limit));
    $directorUserId = (int) ($filters['director_user_id'] ?? 0);
    $managerUserId = (int) ($filters['manager_user_id'] ?? 0);
    $ownerUserId = (int) ($filters['owner_user_id'] ?? 0);
    $carrierId = (int) ($filters['comercializadora_id'] ?? 0);

    $accessScope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_pending_payouts_access');
    $where = array_merge(["l.estado IN ('cerrada', 'aprobada')"], (array) ($accessScope['where'] ?? []));
    $params = (array) ($accessScope['params'] ?? []);
    $importeExpr = 'i.importe_comercial';
    if ($directorUserId > 0) {
        $where[] = 'i.director_user_id = :director_user_id';
        $params[':director_user_id'] = $directorUserId;
        $importeExpr = 'i.importe_director';
    } elseif ($managerUserId > 0) {
        $where[] = 'i.manager_user_id = :manager_user_id';
        $params[':manager_user_id'] = $managerUserId;
        $importeExpr = 'i.importe_gerente';
    } elseif ($ownerUserId > 0) {
        $where[] = 'i.owner_user_id = :owner_user_id';
        $params[':owner_user_id'] = $ownerUserId;
        $importeExpr = 'i.importe_comercial';
    } else {
        $importeExpr = 'i.importe_comercial + COALESCE(i.importe_gerente, 0) + COALESCE(i.importe_director, 0)';
    }
    if ($carrierId > 0) {
        $where[] = 'c.comercializadora_id = :comercializadora_id';
        $params[':comercializadora_id'] = $carrierId;
    }

    try {
        $sql = "
            SELECT l.id AS liquidacion_id, l.periodo, l.estado,
                   COUNT(i.id) AS lineas,
                   SUM({$importeExpr}) AS importe_scope,
                   SUM(CASE WHEN i.tipo_linea = 'recuperacion' THEN 1 ELSE 0 END) AS recoveries_count
            FROM mod_energia_liquidacion_items i
            INNER JOIN mod_energia_liquidaciones l ON l.id = i.liquidacion_id
            INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
            WHERE " . implode(' AND ', $where) . "
            GROUP BY l.id, l.periodo, l.estado
            ORDER BY l.periodo DESC, l.id DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as $row) {
            $estado = trim((string) ($row['estado'] ?? ''));
            $importe = round((float) ($row['importe_scope'] ?? 0), 2);
            if ($estado === 'cerrada') {
                $snapshot['summary']['cerradas']++;
                $snapshot['summary']['importe_por_aprobar'] += $importe;
            } elseif ($estado === 'aprobada') {
                $snapshot['summary']['aprobadas']++;
                $snapshot['summary']['importe_aprobado'] += $importe;
            }
            $snapshot['summary']['importe_pendiente'] += $importe;
            $snapshot['items'][] = [
                'liquidacion_id' => (int) ($row['liquidacion_id'] ?? 0),
                'periodo' => (string) ($row['periodo'] ?? ''),
                'estado' => $estado,
                'lineas' => (int) ($row['lineas'] ?? 0),
                'recoveries_count' => (int) ($row['recoveries_count'] ?? 0),
                'importe_scope' => $importe,
            ];
        }
        $snapshot['summary']['importe_pendiente'] = round((float) $snapshot['summary']['importe_pendiente'], 2);
        $snapshot['summary']['importe_por_aprobar'] = round((float) $snapshot['summary']['importe_por_aprobar'], 2);
        $snapshot['summary']['importe_aprobado'] = round((float) $snapshot['summary']['importe_aprobado'], 2);
        $snapshot['items'] = array_slice($snapshot['items'], 0, $limit);
    } catch (Throwable $e) {
        return $snapshot;
    }

    return $snapshot;
}

function energia_liquidacion_default_percentages(PDO $pdo): array
{
    $defaults = [
        'pct_empresa' => 40.0,
        'pct_gerencia' => 20.0,
        'pct_comercial' => 40.0,
    ];
    if (!energia_db_has_tables($pdo)) {
        return $defaults;
    }

    try {
        if (energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'pct_empresa')) {
            $stmt = $pdo->query("
                SELECT i.pct_empresa, i.pct_gerencia, i.pct_comercial
                FROM mod_energia_liquidacion_items i
                INNER JOIN mod_energia_liquidaciones l ON l.id = i.liquidacion_id
                ORDER BY l.periodo DESC, l.id DESC, i.id ASC
                LIMIT 1
            ");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
            if (is_array($row)) {
                $defaults['pct_empresa'] = round((float) ($row['pct_empresa'] ?? 40), 2);
                $defaults['pct_gerencia'] = round((float) ($row['pct_gerencia'] ?? 20), 2);
                $defaults['pct_comercial'] = round((float) ($row['pct_comercial'] ?? 40), 2);
            }
        }
    } catch (Throwable $e) {
        return $defaults;
    }

    return $defaults;
}

function energia_liquidacion_preview_snapshot(PDO $pdo, string $periodo, array $filters = []): array
{
    $snapshot = [
        'periodo' => $periodo,
        'has_liquidacion' => false,
        'existing_liquidacion_id' => 0,
        'existing_liquidacion_estado' => '',
        'percentages' => energia_liquidacion_default_percentages($pdo),
        'summary' => [
            'contracts_count' => 0,
            'recoveries_count' => 0,
            'total_bruto' => 0.0,
            'total_empresa' => 0.0,
            'total_gerencias' => 0.0,
            'total_directores' => 0.0,
            'total_gerentes' => 0.0,
            'total_comerciales' => 0.0,
            'total_recuperaciones' => 0.0,
            'pending_carrier_payments' => 0,
        ],
        'by_owner' => [],
        'by_carrier' => [],
    ];
    if (!energia_db_has_tables($pdo) || !preg_match('/^\d{4}-\d{2}$/', $periodo)) {
        return $snapshot;
    }

    try {
        $check = $pdo->prepare('SELECT id, estado FROM mod_energia_liquidaciones WHERE periodo = ? LIMIT 1');
        $check->execute([$periodo]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) {
            $snapshot['has_liquidacion'] = true;
            $snapshot['existing_liquidacion_id'] = (int) ($existing['id'] ?? 0);
            $snapshot['existing_liquidacion_estado'] = (string) ($existing['estado'] ?? '');
        }

        $pctEmpresa = round((float) ($snapshot['percentages']['pct_empresa'] ?? 40), 2);
        $pctComercial = round((float) ($snapshot['percentages']['pct_comercial'] ?? 40), 2);
        $start = $periodo . '-01';
        $end = date('Y-m-t', strtotime($start));
        $roleFilters = energia_contract_role_filters($pdo, $filters);
        $accessScope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_liquidation_preview_access');
        $where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []));
        $params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []));
        $carrierId = (int) ($filters['comercializadora_id'] ?? 0);
        $where[] = energia_contract_active_where($pdo, 'c');
        $where[] = 'c.estado = "activo"';
        if ($carrierId > 0) {
            $where[] = 'c.comercializadora_id = :energia_preview_carrier_id';
            $params[':energia_preview_carrier_id'] = $carrierId;
        }
        $where[] = 'c.fecha_alta >= :energia_preview_start';
        $where[] = 'c.fecha_alta <= :energia_preview_end';
        $params[':energia_preview_start'] = $start;
        $params[':energia_preview_end'] = $end;
        $hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');

        $contractsSql = '
            SELECT c.id, c.gerencia_id, c.owner_user_id, c.comercializadora_id, c.cliente_nombre, c.contrato_ref, c.comision_estimada, c.bonus_estimado, c.comision_pagada_comercializadora, c.fecha_alta, c.fecha_activacion, c.fecha_baja, c.fecha_cancelacion, c.datos_json,
                   g.distribucion_json, g.manager_user_id, ' . ($hasDirectorColumn ? 'g.director_user_id' : 'NULL') . ' AS director_user_id,
                   ou.name AS owner_nombre, co.nombre AS comercializadora_nombre
            FROM mod_energia_contratos c
            LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
            LEFT JOIN users ou ON ou.id = c.owner_user_id
            LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
            WHERE ' . implode(' AND ', $where);
        $contractsStmt = $pdo->prepare($contractsSql);
        $contractsStmt->execute($params);
        $contracts = $contractsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($contracts as $contract) {
            $breakdown = energia_liquidacion_breakdown($contract, $contract, $pctEmpresa, $pctComercial, false);
            if (abs((float) ($breakdown['ingreso_bruto'] ?? 0)) <= 0.009) {
                continue;
            }
            $snapshot['summary']['contracts_count']++;
            $snapshot['summary']['total_bruto'] += (float) ($breakdown['ingreso_bruto'] ?? 0);
            $snapshot['summary']['total_empresa'] += (float) ($breakdown['importe_empresa'] ?? 0);
            $snapshot['summary']['total_gerencias'] += (float) ($breakdown['importe_gerencia'] ?? 0);
            $snapshot['summary']['total_directores'] += (float) ($breakdown['importe_director'] ?? 0);
            $snapshot['summary']['total_gerentes'] += (float) ($breakdown['importe_gerente'] ?? 0);
            $snapshot['summary']['total_comerciales'] += (float) ($breakdown['importe_comercial'] ?? 0);

            $ownerKey = trim((string) ($contract['owner_nombre'] ?? '')) ?: 'Sin comercial';
            if (!isset($snapshot['by_owner'][$ownerKey])) {
                $snapshot['by_owner'][$ownerKey] = [
                    'owner_nombre' => $ownerKey,
                    'contracts' => 0,
                    'recoveries' => 0,
                    'gross_contracts' => 0.0,
                    'gross_recoveries' => 0.0,
                    'total' => 0.0,
                    'empresa' => 0.0,
                    'comercial' => 0.0,
                    'director' => 0.0,
                    'gerente' => 0.0,
                ];
            }
            $snapshot['by_owner'][$ownerKey]['contracts']++;
            $snapshot['by_owner'][$ownerKey]['gross_contracts'] += (float) ($breakdown['ingreso_bruto'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['total'] += (float) ($breakdown['ingreso_bruto'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['empresa'] += (float) ($breakdown['importe_empresa'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['comercial'] += (float) ($breakdown['importe_comercial'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['director'] += (float) ($breakdown['importe_director'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['gerente'] += (float) ($breakdown['importe_gerente'] ?? 0);

            $carrierKey = trim((string) ($contract['comercializadora_nombre'] ?? '')) ?: 'Sin comercializadora';
            if (!isset($snapshot['by_carrier'][$carrierKey])) {
                $snapshot['by_carrier'][$carrierKey] = [
                    'carrier_nombre' => $carrierKey,
                    'contracts' => 0,
                    'recoveries' => 0,
                    'gross_contracts' => 0.0,
                    'gross_recoveries' => 0.0,
                    'total' => 0.0,
                    'empresa' => 0.0,
                    'gerencia' => 0.0,
                    'comercial' => 0.0,
                    'pending_payment_count' => 0,
                ];
            }
            $snapshot['by_carrier'][$carrierKey]['contracts']++;
            $snapshot['by_carrier'][$carrierKey]['gross_contracts'] += (float) ($breakdown['ingreso_bruto'] ?? 0);
            $snapshot['by_carrier'][$carrierKey]['total'] += (float) ($breakdown['ingreso_bruto'] ?? 0);
            $snapshot['by_carrier'][$carrierKey]['empresa'] += (float) ($breakdown['importe_empresa'] ?? 0);
            $snapshot['by_carrier'][$carrierKey]['gerencia'] += (float) ($breakdown['importe_gerencia'] ?? 0);
            $snapshot['by_carrier'][$carrierKey]['comercial'] += (float) ($breakdown['importe_comercial'] ?? 0);
            if ((int) ($contract['comision_pagada_comercializadora'] ?? 0) !== 1) {
                $snapshot['summary']['pending_carrier_payments']++;
                $snapshot['by_carrier'][$carrierKey]['pending_payment_count']++;
            }
        }

        $recoveryWhere = $roleFilters['where'] ?? [];
        $recoveryParams = array_values($roleFilters['params'] ?? []);
        $recoveryWhere[] = energia_contract_active_where($pdo, 'c');
        if ($carrierId > 0) {
            $recoveryWhere[] = 'c.comercializadora_id = ?';
            $recoveryParams[] = $carrierId;
        }
        $recoveryWhere[] = '((c.fecha_baja >= ? AND c.fecha_baja <= ?) OR (c.fecha_cancelacion >= ? AND c.fecha_cancelacion <= ?))';
        $recoveryParams[] = $start;
        $recoveryParams[] = $end;
        $recoveryParams[] = $start;
        $recoveryParams[] = $end;
        $recoverySql = '
            SELECT c.id, c.gerencia_id, c.owner_user_id, c.comercializadora_id, c.cliente_nombre, c.contrato_ref, c.comision_estimada, c.bonus_estimado, c.comision_pagada_comercializadora, c.fecha_alta, c.fecha_activacion, c.fecha_baja, c.fecha_cancelacion, c.datos_json,
                   g.distribucion_json, g.manager_user_id, ' . ($hasDirectorColumn ? 'g.director_user_id' : 'NULL') . ' AS director_user_id,
                   ou.name AS owner_nombre, co.nombre AS comercializadora_nombre
            FROM mod_energia_contratos c
            LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
            LEFT JOIN users ou ON ou.id = c.owner_user_id
            LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
            WHERE ' . implode(' AND ', $recoveryWhere);
        $recoveryStmt = $pdo->prepare($recoverySql);
        $recoveryStmt->execute($recoveryParams);
        $recoveryContracts = $recoveryStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($recoveryContracts as $contract) {
            $datos = json_decode((string) ($contract['datos_json'] ?? ''), true);
            $retroWindow = energia_parse_retro_window((string) ($datos['retrocomision'] ?? ''));
            if ($retroWindow <= 0) {
                continue;
            }
            $cutDate = trim((string) ($contract['fecha_baja'] ?? '')) !== '' ? (string) $contract['fecha_baja'] : (string) ($contract['fecha_cancelacion'] ?? '');
            $baseDate = trim((string) ($contract['fecha_activacion'] ?? '')) !== '' ? (string) $contract['fecha_activacion'] : (string) ($contract['fecha_alta'] ?? '');
            $days = energia_days_between($baseDate, $cutDate);
            if ($days === null || $days < 0 || $days > $retroWindow) {
                continue;
            }

            $breakdown = energia_liquidacion_breakdown($contract, $contract, $pctEmpresa, $pctComercial, true);
            if (abs((float) ($breakdown['ingreso_bruto'] ?? 0)) <= 0.009) {
                continue;
            }
            $snapshot['summary']['recoveries_count']++;
            $snapshot['summary']['total_bruto'] += (float) ($breakdown['ingreso_bruto'] ?? 0);
            $snapshot['summary']['total_empresa'] += (float) ($breakdown['importe_empresa'] ?? 0);
            $snapshot['summary']['total_gerencias'] += (float) ($breakdown['importe_gerencia'] ?? 0);
            $snapshot['summary']['total_directores'] += (float) ($breakdown['importe_director'] ?? 0);
            $snapshot['summary']['total_gerentes'] += (float) ($breakdown['importe_gerente'] ?? 0);
            $snapshot['summary']['total_comerciales'] += (float) ($breakdown['importe_comercial'] ?? 0);
            $snapshot['summary']['total_recuperaciones'] += abs((float) ($breakdown['ingreso_bruto'] ?? 0));

            $ownerKey = trim((string) ($contract['owner_nombre'] ?? '')) ?: 'Sin comercial';
            if (!isset($snapshot['by_owner'][$ownerKey])) {
                $snapshot['by_owner'][$ownerKey] = [
                    'owner_nombre' => $ownerKey,
                    'contracts' => 0,
                    'recoveries' => 0,
                    'gross_contracts' => 0.0,
                    'gross_recoveries' => 0.0,
                    'total' => 0.0,
                    'empresa' => 0.0,
                    'comercial' => 0.0,
                    'director' => 0.0,
                    'gerente' => 0.0,
                ];
            }
            $snapshot['by_owner'][$ownerKey]['recoveries']++;
            $snapshot['by_owner'][$ownerKey]['gross_recoveries'] += abs((float) ($breakdown['ingreso_bruto'] ?? 0));
            $snapshot['by_owner'][$ownerKey]['total'] += (float) ($breakdown['ingreso_bruto'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['empresa'] += (float) ($breakdown['importe_empresa'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['comercial'] += (float) ($breakdown['importe_comercial'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['director'] += (float) ($breakdown['importe_director'] ?? 0);
            $snapshot['by_owner'][$ownerKey]['gerente'] += (float) ($breakdown['importe_gerente'] ?? 0);

            $carrierKey = trim((string) ($contract['comercializadora_nombre'] ?? '')) ?: 'Sin comercializadora';
            if (!isset($snapshot['by_carrier'][$carrierKey])) {
                $snapshot['by_carrier'][$carrierKey] = [
                    'carrier_nombre' => $carrierKey,
                    'contracts' => 0,
                    'recoveries' => 0,
                    'gross_contracts' => 0.0,
                    'gross_recoveries' => 0.0,
                    'total' => 0.0,
                    'empresa' => 0.0,
                    'gerencia' => 0.0,
                    'comercial' => 0.0,
                    'pending_payment_count' => 0,
                ];
            }
            $snapshot['by_carrier'][$carrierKey]['recoveries']++;
            $snapshot['by_carrier'][$carrierKey]['gross_recoveries'] += abs((float) ($breakdown['ingreso_bruto'] ?? 0));
            $snapshot['by_carrier'][$carrierKey]['total'] += (float) ($breakdown['ingreso_bruto'] ?? 0);
            $snapshot['by_carrier'][$carrierKey]['empresa'] += (float) ($breakdown['importe_empresa'] ?? 0);
            $snapshot['by_carrier'][$carrierKey]['gerencia'] += (float) ($breakdown['importe_gerencia'] ?? 0);
            $snapshot['by_carrier'][$carrierKey]['comercial'] += (float) ($breakdown['importe_comercial'] ?? 0);
        }

        foreach ($snapshot['summary'] as $key => $value) {
            if (is_float($value)) {
                $snapshot['summary'][$key] = round($value, 2);
            }
        }
        $snapshot['by_owner'] = array_values($snapshot['by_owner']);
        usort($snapshot['by_owner'], static function (array $a, array $b): int {
            return [$b['total'], $b['contracts'], $b['recoveries']] <=> [$a['total'], $a['contracts'], $a['recoveries']];
        });
        $snapshot['by_carrier'] = array_values($snapshot['by_carrier']);
        usort($snapshot['by_carrier'], static function (array $a, array $b): int {
            return [$b['total'], $b['contracts'], $b['recoveries']] <=> [$a['total'], $a['contracts'], $a['recoveries']];
        });
    } catch (Throwable $e) {
        return $snapshot;
    }

    return $snapshot;
}

function energia_last_closed_liquidacion_snapshot(PDO $pdo, string $currentPeriodo, array $filters = []): array
{
    $snapshot = [
        'found' => false,
        'liquidacion_id' => 0,
        'periodo' => '',
        'estado' => '',
        'summary' => [
            'contracts_count' => 0,
            'recoveries_count' => 0,
            'total_bruto' => 0.0,
            'total_empresa' => 0.0,
            'total_directores' => 0.0,
            'total_gerentes' => 0.0,
            'total_comerciales' => 0.0,
            'total_recuperaciones' => 0.0,
            'pending_carrier_payments' => 0,
        ],
    ];
    if (!energia_db_has_tables($pdo) || !preg_match('/^\d{4}-\d{2}$/', $currentPeriodo)) {
        return $snapshot;
    }

    $directorUserId = (int) ($filters['director_user_id'] ?? 0);
    $managerUserId = (int) ($filters['manager_user_id'] ?? 0);
    $ownerUserId = (int) ($filters['owner_user_id'] ?? 0);
    $carrierId = (int) ($filters['comercializadora_id'] ?? 0);
    $where = [
        "l.estado IN ('cerrada', 'aprobada', 'pagada')",
        'l.periodo < ?',
    ];
    $params = [$currentPeriodo];
    if ($directorUserId > 0) {
        $where[] = 'i.director_user_id = ?';
        $params[] = $directorUserId;
    }
    if ($managerUserId > 0) {
        $where[] = 'i.manager_user_id = ?';
        $params[] = $managerUserId;
    }
    if ($ownerUserId > 0) {
        $where[] = 'i.owner_user_id = ?';
        $params[] = $ownerUserId;
    }
    if ($carrierId > 0) {
        $where[] = 'c.comercializadora_id = ?';
        $params[] = $carrierId;
    }

    try {
        $sql = "
            SELECT l.id AS liquidacion_id, l.periodo, l.estado,
                   COUNT(DISTINCT CASE WHEN i.tipo_linea = 'comision' THEN i.contrato_id END) AS contracts_count,
                   SUM(CASE WHEN i.tipo_linea = 'recuperacion' THEN 1 ELSE 0 END) AS recoveries_count,
                   SUM(COALESCE(i.ingreso_bruto, 0)) AS total_bruto,
                   SUM(COALESCE(i.importe_empresa, 0)) AS total_empresa,
                   SUM(COALESCE(i.importe_director, 0)) AS total_directores,
                   SUM(COALESCE(i.importe_gerente, 0)) AS total_gerentes,
                   SUM(COALESCE(i.importe_comercial, 0)) AS total_comerciales,
                   SUM(CASE WHEN i.tipo_linea = 'recuperacion' THEN ABS(COALESCE(i.ingreso_bruto, 0)) ELSE 0 END) AS total_recuperaciones,
                   SUM(CASE WHEN COALESCE(c.comision_pagada_comercializadora, 0) <> 1 THEN 1 ELSE 0 END) AS pending_carrier_payments
            FROM mod_energia_liquidacion_items i
            INNER JOIN mod_energia_liquidaciones l ON l.id = i.liquidacion_id
            INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
            WHERE " . implode(' AND ', $where) . "
            GROUP BY l.id, l.periodo, l.estado
            ORDER BY l.periodo DESC, l.id DESC
            LIMIT 1
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($row)) {
            return $snapshot;
        }
        $snapshot['found'] = true;
        $snapshot['liquidacion_id'] = (int) ($row['liquidacion_id'] ?? 0);
        $snapshot['periodo'] = (string) ($row['periodo'] ?? '');
        $snapshot['estado'] = (string) ($row['estado'] ?? '');
        $snapshot['summary'] = [
            'contracts_count' => (int) ($row['contracts_count'] ?? 0),
            'recoveries_count' => (int) ($row['recoveries_count'] ?? 0),
            'total_bruto' => round((float) ($row['total_bruto'] ?? 0), 2),
            'total_empresa' => round((float) ($row['total_empresa'] ?? 0), 2),
            'total_directores' => round((float) ($row['total_directores'] ?? 0), 2),
            'total_gerentes' => round((float) ($row['total_gerentes'] ?? 0), 2),
            'total_comerciales' => round((float) ($row['total_comerciales'] ?? 0), 2),
            'total_recuperaciones' => round((float) ($row['total_recuperaciones'] ?? 0), 2),
            'pending_carrier_payments' => (int) ($row['pending_carrier_payments'] ?? 0),
        ];
    } catch (Throwable $e) {
        return $snapshot;
    }

    return $snapshot;
}

function energia_table_has_column(PDO $pdo, string $table, string $column): bool
{
    $table = trim($table);
    $column = trim($column);
    if (
        $table === ''
        || $column === ''
        || preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1
        || preg_match('/^[A-Za-z0-9_]+$/', $column) !== 1
    ) {
        return false;
    }
    try {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->query("PRAGMA table_info(" . $table . ")");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                if ((string) ($row['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }
        $stmt = $pdo->prepare('
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = :table_name
              AND COLUMN_NAME = :column_name
            LIMIT 1
        ');
        $stmt->execute([
            ':table_name' => $table,
            ':column_name' => $column,
        ]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function energia_new_ref(): string
{
    return 'ENE-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
}

function energia_event(PDO $pdo, int $contratoId, string $tipo, string $detalle = '', ?int $actorUserId = null, array $payload = []): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO mod_energia_eventos (contrato_id, tipo, detalle, payload_json, actor_user_id) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([
            $contratoId,
            $tipo,
            $detalle !== '' ? $detalle : null,
            $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
            $actorUserId,
        ]);
    } catch (Throwable $e) {
        error_log('[energia] evento no registrado: ' . $e->getMessage());
    }
}

function energia_contract_events(PDO $pdo, int $contratoId, int $limit = 12): array
{
    if ($contratoId <= 0) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    try {
        $sql = '
            SELECT e.id, e.contrato_id, e.tipo, e.detalle, e.payload_json, e.actor_user_id, e.created_at, u.name AS actor_name
            FROM mod_energia_eventos e
            LEFT JOIN users u ON u.id = e.actor_user_id
            WHERE e.contrato_id = ?
            ORDER BY e.created_at DESC, e.id DESC
            LIMIT ' . $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$contratoId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $payload = json_decode((string) ($row['payload_json'] ?? ''), true);
            $row['payload'] = is_array($payload) ? $payload : [];
        }
        unset($row);
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Resumen de entregas de alertas vinculadas al expediente. La notificación y
 * su canal viven en el core; Energía sólo lee la trazabilidad contextual.
 */
function energia_contract_notification_deliveries(PDO $pdo, int $contractId, int $limit = 8): array
{
    if ($contractId <= 0 || !energia_table_exists($pdo, 'notification_entities') || !energia_table_exists($pdo, 'notifications') || !energia_table_exists($pdo, 'notification_deliveries')) {
        return [];
    }
    $limit = max(1, min(30, $limit));
    try {
        $sql = "SELECT n.id, n.type, n.message, n.created_at,
                    SUM(CASE WHEN d.channel = 'in_app' THEN 1 ELSE 0 END) AS bell_count,
                    SUM(CASE WHEN d.channel = 'email' AND d.status = 'accepted' THEN 1 ELSE 0 END) AS email_accepted,
                    SUM(CASE WHEN d.channel = 'email' AND d.status = 'failed' THEN 1 ELSE 0 END) AS email_failed,
                    SUM(CASE WHEN d.channel = 'email' AND d.status IN ('sending', 'retrying') THEN 1 ELSE 0 END) AS email_pending
                FROM notification_entities ne
                INNER JOIN notifications n ON n.id = ne.notification_id
                LEFT JOIN notification_deliveries d ON d.notification_id = n.id
                WHERE ne.entity_type = 'contract' AND ne.entity_id = ?
                GROUP BY n.id, n.type, n.message, n.created_at
                ORDER BY n.created_at DESC, n.id DESC
                LIMIT " . $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$contractId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/** Etiqueta segura y legible para auditar cambios de responsables. */
function energia_user_label(PDO $pdo, int $userId): string
{
    if ($userId <= 0) {
        return 'Sin asignar';
    }
    static $labels = [];
    if (isset($labels[$userId])) {
        return $labels[$userId];
    }
    try {
        $stmt = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $label = trim((string) $stmt->fetchColumn());
        return $labels[$userId] = ($label !== '' ? $label : ('Usuario #' . $userId));
    } catch (Throwable $e) {
        return $labels[$userId] = ('Usuario #' . $userId);
    }
}

function energia_recent_activity(PDO $pdo, int $limit = 20, array $filters = []): array
{
    $limit = max(1, min(100, $limit));
    try {
        $accessScope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_activity_access');
        $activityWhere = array_merge([energia_contract_active_where($pdo, 'c')], (array) ($accessScope['where'] ?? []));
        $contractWhere = implode(' AND ', $activityWhere);
        $sql = "
            SELECT e.id, e.contrato_id, e.tipo, e.detalle, e.payload_json, e.actor_user_id, e.created_at, u.name AS actor_name,
                   c.contrato_ref, c.cliente_nombre, c.estado, c.servicio, c.gerencia_id
            FROM mod_energia_eventos e
            INNER JOIN mod_energia_contratos c ON c.id = e.contrato_id
            LEFT JOIN users u ON u.id = e.actor_user_id
            WHERE {$contractWhere}
            ORDER BY e.created_at DESC, e.id DESC
            LIMIT {$limit}
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute((array) ($accessScope['params'] ?? []));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $payload = json_decode((string) ($row['payload_json'] ?? ''), true);
            $row['payload'] = is_array($payload) ? $payload : [];
        }
        unset($row);
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function energia_event_type_label(string $tipo): string
{
    return match ($tipo) {
        'contrato_creado' => 'Contrato creado',
        'contrato_actualizado' => 'Contrato actualizado',
        'documentos_adjuntados' => 'Documentos adjuntados',
        'contrato_eliminado' => 'Contrato archivado',
        'contrato_restaurado' => 'Contrato restaurado',
        'contrato_renovado_desde' => 'Contrato renovado',
        'contrato_renovacion_generada' => 'Renovacion generada',
        'contrato_vencido_automatico' => 'Contrato vencido automáticamente',
        'cliente_crm_vinculado' => 'Cliente CRM vinculado',
        'recovery_status_actualizado' => 'Recovery actualizada',
        'recovery_aplicada_liquidacion' => 'Recovery aplicada',
        'estado_cambiado' => 'Cambio de estado',
        'incidencia_abierta' => 'Incidencia abierta',
        'incidencia_actualizada' => 'Incidencia actualizada',
        'incidencia_resuelta' => 'Incidencia resuelta',
        'etiquetas_actualizadas' => 'Etiquetas actualizadas',
        'gerencia_cambiada' => 'Cambio de gerencia',
        'comercial_reasignado' => 'Comercial reasignado',
        'fecha_activacion_actualizada' => 'Fecha de activacion',
        'fecha_baja_actualizada' => 'Fecha de baja',
        'fecha_cancelacion_actualizada' => 'Fecha de cancelacion',
        'pago_comercializadora_actualizado' => 'Pago comercializadora',
        default => ucwords(str_replace('_', ' ', $tipo)),
    };
}

function energia_event_type_tone(string $tipo): string
{
    return match ($tipo) {
        'contrato_creado' => 'emerald',
        'contrato_restaurado' => 'emerald',
        'contrato_renovado_desde' => 'emerald',
        'contrato_renovacion_generada' => 'sky',
        'contrato_vencido_automatico' => 'rose',
        'documentos_adjuntados' => 'sky',
        'contrato_eliminado' => 'rose',
        'cliente_crm_vinculado' => 'sky',
        'recovery_status_actualizado' => 'violet',
        'recovery_aplicada_liquidacion' => 'violet',
        'estado_cambiado' => 'amber',
        'incidencia_abierta' => 'rose',
        'incidencia_actualizada' => 'rose',
        'incidencia_resuelta' => 'emerald',
        'etiquetas_actualizadas' => 'violet',
        'gerencia_cambiada' => 'sky',
        'comercial_reasignado' => 'violet',
        'fecha_baja_actualizada' => 'rose',
        'fecha_cancelacion_actualizada' => 'rose',
        'pago_comercializadora_actualizado' => 'violet',
        default => 'slate',
    };
}

function energia_format_datetime(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '-';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return $value;
    }
    return date('d/m/Y H:i', $ts);
}

function energia_diff_summary(array $before, array $after, array $labels): array
{
    $changes = [];
    foreach ($labels as $key => $label) {
        $old = trim((string) ($before[$key] ?? ''));
        $new = trim((string) ($after[$key] ?? ''));
        if ($old === $new) {
            continue;
        }
        $changes[] = $label . ': ' . ($old !== '' ? $old : '-') . ' -> ' . ($new !== '' ? $new : '-');
    }
    return $changes;
}

function energia_estados(PDO $pdo): array
{
    try {
        $stmt = $pdo->query('SELECT * FROM mod_energia_estados ORDER BY activo DESC, orden ASC, id ASC');
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if ($rows) {
            return array_map(static function (array $row): array {
                return array_replace(energia_contract_transition_defaults((string) ($row['clave'] ?? '')), $row);
            }, $rows);
        }
    } catch (Throwable $e) {
    }
    return array_map(static function (array $row): array {
        return array_replace(energia_contract_transition_defaults((string) ($row['clave'] ?? '')), $row);
    }, [
        ['id' => 0, 'clave' => 'borrador', 'nombre' => 'Borrador', 'color' => null, 'orden' => 10, 'activo' => 1],
        ['id' => 0, 'clave' => 'pendiente', 'nombre' => 'Pendiente', 'color' => null, 'orden' => 20, 'activo' => 1],
        ['id' => 0, 'clave' => 'validacion', 'nombre' => 'Validacion', 'color' => null, 'orden' => 30, 'activo' => 1],
        ['id' => 0, 'clave' => 'activo', 'nombre' => 'Activo', 'color' => null, 'orden' => 40, 'activo' => 1],
        ['id' => 0, 'clave' => 'rechazado', 'nombre' => 'Rechazado', 'color' => null, 'orden' => 50, 'activo' => 1],
        ['id' => 0, 'clave' => 'cancelado', 'nombre' => 'Cancelado', 'color' => null, 'orden' => 60, 'activo' => 1],
    ]);
}

/**
 * Política de compatibilidad para instalaciones pendientes de migrar. En una
 * instalación actual estos valores viven en mod_energia_estados y pueden
 * administrarse sin volver a codificar cada pantalla.
 */
function energia_contract_transition_defaults(string $state): array
{
    $state = strtolower(trim($state));
    $incidentStates = ['incidencia', 'rechazado', 'no_viable', 'cortado', 'titular_incorrecto'];
    $urgentStates = ['incidencia', 'baja_anticipada', 'cancelado', 'rechazado', 'titular_incorrecto', 'scoring', 'cortado', 'no_viable'];
    $dateFields = [
        'activo' => 'fecha_activacion',
        'cancelado' => 'fecha_cancelacion',
        'baja_anticipada' => 'fecha_cancelacion',
        'cortado' => 'fecha_cancelacion',
    ];
    $automationEvents = [
        'activo' => 'contract.activated',
        'cancelado' => 'contract.dropped',
        'baja_anticipada' => 'contract.dropped',
        'rechazado' => 'contract.dropped',
        'no_viable' => 'contract.dropped',
        'cortado' => 'contract.dropped',
        'vencido' => 'contract.expired',
    ];
    return [
        'transition_kind' => in_array($state, $incidentStates, true) ? 'incident' : 'normal',
        'requires_motive' => in_array($state, $incidentStates, true) ? 1 : 0,
        'requires_operational_date' => isset($dateFields[$state]) ? 1 : 0,
        'operational_date_field' => $dateFields[$state] ?? null,
        'marks_urgent' => in_array($state, $urgentStates, true) ? 1 : 0,
        'allowed_when_paid' => $state === 'baja_anticipada' ? 1 : 0,
        'automation_event' => $automationEvents[$state] ?? null,
    ];
}

function energia_contract_transition_rule(PDO $pdo, string $state): ?array
{
    $state = strtolower(trim($state));
    if ($state === '') {
        return null;
    }
    foreach (energia_estados($pdo) as $definition) {
        if (strtolower(trim((string) ($definition['clave'] ?? ''))) !== $state) {
            continue;
        }
        $definition['transition_kind'] = (string) ($definition['transition_kind'] ?? 'normal') === 'incident' ? 'incident' : 'normal';
        $definition['requires_motive'] = (int) ($definition['requires_motive'] ?? 0) === 1 ? 1 : 0;
        $definition['requires_operational_date'] = (int) ($definition['requires_operational_date'] ?? 0) === 1 ? 1 : 0;
        $definition['marks_urgent'] = (int) ($definition['marks_urgent'] ?? 0) === 1 ? 1 : 0;
        $definition['allowed_when_paid'] = (int) ($definition['allowed_when_paid'] ?? 0) === 1 ? 1 : 0;
        $dateField = trim((string) ($definition['operational_date_field'] ?? ''));
        $definition['operational_date_field'] = in_array($dateField, ['fecha_alta', 'fecha_activacion', 'fecha_baja', 'fecha_cancelacion'], true) ? $dateField : null;
        $definition['automation_event'] = trim((string) ($definition['automation_event'] ?? '')) ?: null;
        return $definition;
    }
    return null;
}

function energia_contract_transition_date_is_valid(string $value): bool
{
    $value = trim($value);
    if ($value === '') {
        return false;
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $parsed instanceof DateTimeImmutable
        && $parsed->format('Y-m-d') === $value
        && ($errors === false || ((int) ($errors['warning_count'] ?? 0) === 0 && (int) ($errors['error_count'] ?? 0) === 0));
}

/**
 * Única transición de dominio para contratos. Puede participar en una
 * transacción externa (acciones masivas) y difiere las automatizaciones hasta
 * que esa transacción haya confirmado todos los cambios.
 */
function energia_transition_contract(PDO $pdo, int $contractId, string $targetState, array $options = []): array
{
    $targetState = strtolower(trim($targetState));
    $actorId = max(0, (int) ($options['actor_user_id'] ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0));
    $groupId = max(0, (int) ($options['group_id'] ?? $GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0));
    $system = !empty($options['system']);
    $ignorePaidPolicy = !empty($options['ignore_paid_policy']);
    $statusDate = trim((string) ($options['status_date'] ?? ''));
    $motive = trim((string) ($options['incident_motive'] ?? ''));
    $priority = strtolower(trim((string) ($options['incident_priority'] ?? 'media')));
    $notes = trim((string) ($options['incident_notes'] ?? ''));
    $incidentId = max(0, (int) ($options['incident_id'] ?? 0));
    $resolutionNotes = trim((string) ($options['resolution_notes'] ?? ''));
    $source = trim((string) ($options['source'] ?? 'estado')) ?: 'estado';
    $bulk = !empty($options['bulk']);
    $rule = energia_contract_transition_rule($pdo, $targetState);

    if ($contractId <= 0 || $rule === null || (int) ($rule['activo'] ?? 0) !== 1) {
        return ['ok' => false, 'error' => 'El estado seleccionado no está disponible.'];
    }
    if (!$system && !energia_contract_is_accessible($pdo, $contractId, $actorId, $groupId ?: null, false)) {
        return ['ok' => false, 'error' => 'Contrato no encontrado o fuera de tu alcance.'];
    }
    if (!in_array($priority, ['baja', 'media', 'alta', 'critica'], true)) {
        $priority = 'media';
    }

    $ownsTransaction = !$pdo->inTransaction();
    try {
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        $sql = 'SELECT * FROM mod_energia_contratos WHERE id = :id AND ' . energia_contract_active_where($pdo, '') . ' LIMIT 1';
        if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $contractId]);
        $contract = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($contract)) {
            throw new DomainException('Contrato no encontrado.');
        }

        $previousState = strtolower(trim((string) ($contract['estado'] ?? '')));
        $previousRule = energia_contract_transition_rule($pdo, $previousState) ?? energia_contract_transition_defaults($previousState);
        $stateChanged = $previousState !== $targetState;
        if ($stateChanged && !$ignorePaidPolicy && (int) ($contract['comision_pagada_comercializadora'] ?? 0) === 1 && (int) ($rule['allowed_when_paid'] ?? 0) !== 1) {
            throw new DomainException('Este contrato ya fue pagado por la comercializadora. Solo puede pasar a Baja anticipada para activar su recuperación auditada.');
        }

        $dateField = (string) ($rule['operational_date_field'] ?? '');
        if ((int) ($rule['requires_operational_date'] ?? 0) === 1) {
            if ($statusDate === '' && $dateField !== '') {
                $statusDate = trim((string) ($contract[$dateField] ?? ''));
            }
            if (!energia_contract_transition_date_is_valid($statusDate)) {
                $dateLabel = $dateField === 'fecha_activacion' ? 'fecha de activación' : 'fecha de baja o cancelación';
                throw new DomainException('Indica una ' . $dateLabel . ' válida para completar el cambio de estado.');
            }
        } elseif ($statusDate !== '' && !energia_contract_transition_date_is_valid($statusDate)) {
            throw new DomainException('La fecha operativa no es válida.');
        }

        $openIncident = null;
        if (energia_table_exists($pdo, 'mod_energia_incidencias')) {
            $incidentSql = "SELECT * FROM mod_energia_incidencias WHERE contrato_id = ? AND estado = 'abierta'";
            $incidentParams = [$contractId];
            if ($incidentId > 0) {
                $incidentSql .= ' AND id = ?';
                $incidentParams[] = $incidentId;
            }
            $incidentSql .= ' ORDER BY id DESC LIMIT 1';
            $incidentStmt = $pdo->prepare($incidentSql);
            $incidentStmt->execute($incidentParams);
            $openIncident = $incidentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ((string) ($rule['transition_kind'] ?? 'normal') === 'incident') {
            if (!energia_table_exists($pdo, 'mod_energia_incidencias')) {
                throw new DomainException('La gestión de incidencias no está disponible hasta actualizar el módulo Energía.');
            }
            if ($motive === '' && is_array($openIncident)) {
                $motive = trim((string) ($openIncident['motivo'] ?? ''));
            }
            if ((int) ($rule['requires_motive'] ?? 0) === 1 && $motive === '') {
                throw new DomainException('Indica el motivo operativo antes de mover el contrato a ' . (string) ($rule['nombre'] ?? $targetState) . '.');
            }
            if (is_array($openIncident)) {
                $incidentId = (int) ($openIncident['id'] ?? 0);
                $updateIncident = $pdo->prepare('UPDATE mod_energia_incidencias SET motivo = ?, prioridad = ?, notas = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND contrato_id = ?');
                $updateIncident->execute([$motive, $priority, $notes !== '' ? $notes : ($openIncident['notas'] ?? null), $incidentId, $contractId]);
                energia_event($pdo, $contractId, 'incidencia_actualizada', 'Incidencia actualizada: ' . $motive, $actorId, ['incidencia_id' => $incidentId, 'prioridad' => $priority, 'source' => $source]);
            } else {
                $insertIncident = $pdo->prepare("INSERT INTO mod_energia_incidencias (contrato_id, motivo, prioridad, estado, notas, opened_by_user_id) VALUES (?, ?, ?, 'abierta', ?, ?)");
                $insertIncident->execute([$contractId, $motive, $priority, $notes !== '' ? $notes : null, $actorId ?: null]);
                $incidentId = (int) $pdo->lastInsertId();
                energia_event($pdo, $contractId, 'incidencia_abierta', 'Incidencia abierta: ' . $motive, $actorId, ['incidencia_id' => $incidentId, 'prioridad' => $priority, 'source' => $source]);
            }
        } elseif (is_array($openIncident) && ($stateChanged || $incidentId > 0 || (string) ($previousRule['transition_kind'] ?? 'normal') === 'incident')) {
            $resolveSql = "UPDATE mod_energia_incidencias SET estado = 'resuelta', resolved_by_user_id = ?, resolved_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP";
            $resolveParams = [$actorId ?: null];
            if ($resolutionNotes !== '') {
                $resolveSql .= ', notas = ?';
                $resolveParams[] = $resolutionNotes;
            }
            $resolveSql .= " WHERE contrato_id = ? AND estado = 'abierta'";
            $resolveParams[] = $contractId;
            if ($incidentId > 0) {
                $resolveSql .= ' AND id = ?';
                $resolveParams[] = $incidentId;
            }
            $resolve = $pdo->prepare($resolveSql);
            $resolve->execute($resolveParams);
            if ($incidentId > 0 && $resolve->rowCount() < 1) {
                throw new DomainException('La incidencia ya no está abierta.');
            }
            if ($resolve->rowCount() > 0) {
                energia_event($pdo, $contractId, 'incidencia_resuelta', 'Incidencia resuelta; estado actualizado a ' . $targetState, $actorId, ['incidencia_id' => $incidentId ?: (int) ($openIncident['id'] ?? 0), 'to' => $targetState, 'source' => $source]);
            }
        }

        if ($stateChanged || ($statusDate !== '' && $dateField !== '')) {
            $assignments = ['estado = :estado', 'fecha_ultimo_cambio = CURRENT_TIMESTAMP'];
            $params = [':estado' => $targetState, ':id' => $contractId];
            if ($dateField !== '' && $statusDate !== '') {
                $assignments[] = $dateField . ' = :status_date';
                $params[':status_date'] = $statusDate;
            }
            if (energia_table_has_column($pdo, 'mod_energia_contratos', 'urgente_at')) {
                $assignments[] = (int) ($rule['marks_urgent'] ?? 0) === 1 ? 'urgente_at = CURRENT_TIMESTAMP' : 'urgente_at = NULL';
            }
            $update = $pdo->prepare('UPDATE mod_energia_contratos SET ' . implode(', ', $assignments) . ' WHERE id = :id AND ' . energia_contract_active_where($pdo, ''));
            $update->execute($params);
        }
        if ($stateChanged) {
            energia_event($pdo, $contractId, (string) ($options['event_type'] ?? 'estado_cambiado'), trim((string) ($options['event_detail'] ?? '')) ?: ('Estado actualizado a ' . (string) ($rule['nombre'] ?? $targetState)), $actorId, [
                'from' => $previousState,
                'to' => $targetState,
                'source' => $source,
                'bulk' => $bulk,
            ]);
        }
        if ($dateField !== '' && $statusDate !== '' && trim((string) ($contract[$dateField] ?? '')) !== $statusDate) {
            energia_event($pdo, $contractId, $dateField . '_actualizada', 'Fecha operativa actualizada a ' . $statusDate, $actorId, ['field' => $dateField, 'value' => $statusDate, 'source' => $source]);
        }

        $contract['estado'] = $targetState;
        if ($dateField !== '' && $statusDate !== '') {
            $contract[$dateField] = $statusDate;
        }
        $automationEvent = (string) ($rule['automation_event'] ?? '');
        if ((string) ($rule['transition_kind'] ?? 'normal') === 'incident') {
            $automationEvent = $priority === 'critica' ? 'contract.incident_critical' : 'contract.incident_opened';
        } elseif ($stateChanged && $automationEvent === '') {
            $automationEvent = 'contract.state_changed';
        }
        $automation = $stateChanged || (string) ($rule['transition_kind'] ?? 'normal') === 'incident'
            ? ['event' => $automationEvent, 'context' => energia_contract_automation_context($contractId, $contract, (int) ($contract['owner_user_id'] ?? 0), $actorId)]
            : null;

        if ($ownsTransaction) {
            $pdo->commit();
        }
        if ($ownsTransaction && empty($options['defer_automation']) && is_array($automation) && $automation['event'] !== '') {
            energia_emit_contract_automation($pdo, $automation['event'], $automation['context']);
        }
        return [
            'ok' => true,
            'message' => $stateChanged ? 'Estado actualizado.' : ((string) ($rule['transition_kind'] ?? 'normal') === 'incident' ? 'Incidencia guardada.' : 'El contrato ya estaba en ese estado.'),
            'changed' => $stateChanged,
            'contract' => $contract,
            'automation' => $automation,
            'incident_id' => $incidentId,
        ];
    } catch (DomainException $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[energia] contract transition failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo completar el cambio de estado.'];
    }
}

/** Normaliza estados de Iberlux sin perder el texto original en la procedencia. */
function energia_iberlux_status_key(string $legacyStatus): string
{
    $normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', $legacyStatus)));
    $map = [
        'alta' => 'activo', 'incidencia' => 'incidencia', 'baja' => 'cancelado',
        'baja anticipada' => 'baja_anticipada', 'scoring' => 'scoring',
        'no firmado' => 'no_firmado', 'en trámite' => 'en_tramite', 'en tramite' => 'en_tramite',
        'pendiente comprobación' => 'pendiente_comprobacion', 'pendiente comprobacion' => 'pendiente_comprobacion',
        'pendiente de firma' => 'pendiente_firma', 'contratado cae' => 'contratado_cae',
        'puente' => 'puente', 'contratado' => 'contratado',
        'pendiente de preevaluación' => 'pendiente_preevaluacion', 'pendiente de preevaluacion' => 'pendiente_preevaluacion',
        'no viable' => 'no_viable', 'cortado' => 'cortado',
        'pendiente documentación' => 'pendiente_documentacion', 'pendiente documentacion' => 'pendiente_documentacion',
        'titular incorrecto' => 'titular_incorrecto',
        'pendiente de verificación' => 'pendiente_verificacion', 'pendiente de verificacion' => 'pendiente_verificacion',
        'pendiente sms' => 'pendiente_sms', 'viable' => 'viable',
    ];
    return $map[$normalized] ?? 'pendiente_comprobacion';
}

/**
 * Estados que siguen requiriendo una acción comercial. Se define por
 * excepción para que una clave Iberlux nueva no desaparezca del pipeline.
 */
function energia_contract_is_open_pipeline_state(string $state): bool
{
    $state = trim($state);
    return $state !== '' && !in_array($state, ['activo', 'cancelado', 'rechazado', 'baja_anticipada', 'no_viable', 'cortado'], true);
}

/** Estados que implican una incidencia o bloqueo, en lugar de una baja normal. */
function energia_contract_is_incident_state(string $state): bool
{
    return in_array(trim($state), ['incidencia', 'rechazado', 'titular_incorrecto', 'no_viable', 'cortado'], true);
}

function energia_address_country_codes(PDO $pdo): string
{
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
        $stmt->execute([':key' => 'mod_energia_address_country_codes']);
        $value = strtolower(trim((string) $stmt->fetchColumn()));
        if ($value !== '') {
            $value = preg_replace('/[^a-z,]/', '', $value) ?? '';
            if ($value !== '') {
                return $value;
            }
        }
    } catch (Throwable $e) {
    }
    return 'es';
}

function energia_setting_value(PDO $pdo, string $key, string $default = ''): string
{
    $key = trim($key);
    if ($key === '') {
        return $default;
    }
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
        $stmt->execute([':key' => $key]);
        $value = $stmt->fetchColumn();
        if ($value === false) {
            return $default;
        }
        return trim((string) $value);
    } catch (Throwable $e) {
        return $default;
    }
}

function energia_setting_bool(PDO $pdo, string $key, bool $default = false): bool
{
    $raw = strtolower(energia_setting_value($pdo, $key, $default ? '1' : '0'));
    return in_array($raw, ['1', 'true', 'yes', 'si', 'on'], true);
}

function energia_setting_int(PDO $pdo, string $key, int $default, int $min = 0, int $max = 365): int
{
    $raw = energia_setting_value($pdo, $key, (string) $default);
    if (!is_numeric($raw)) {
        return $default;
    }
    return max($min, min($max, (int) $raw));
}

function energia_renewal_alert_settings(PDO $pdo): array
{
    return [
        'enabled' => energia_setting_bool($pdo, 'mod_energia_renewal_alerts_enabled', true),
        'lead_days' => energia_setting_int($pdo, 'mod_energia_renewal_alert_days', 30, 0, 365),
        'escalation_days' => energia_renewal_escalation_days(energia_setting_value($pdo, 'mod_energia_renewal_alert_escalation_days', '30,7,1')),
        'create_task' => energia_setting_bool($pdo, 'mod_energia_renewal_alert_create_task', true),
    ];
}

/** @return array<int,int> Días previos al vencimiento, de mayor a menor. */
function energia_renewal_escalation_days(string $raw): array
{
    $days = [];
    foreach (preg_split('/[^0-9]+/', $raw) ?: [] as $value) {
        $day = (int) $value;
        if ($day > 0 && $day <= 365) {
            $days[] = $day;
        }
    }
    $days = array_values(array_unique($days));
    rsort($days, SORT_NUMERIC);
    return $days !== [] ? $days : [30, 7, 1];
}

function energia_contract_automation_settings(PDO $pdo): array
{
    return [
        'enabled' => energia_setting_bool($pdo, 'mod_energia_contract_events_enabled', true),
        'create_task' => energia_setting_bool($pdo, 'mod_energia_contract_events_create_task', false),
        'create_note' => energia_setting_bool($pdo, 'mod_energia_contract_events_create_note', true),
        'fire_webhook' => energia_setting_bool($pdo, 'mod_energia_contract_events_fire_webhook', false),
        'notify_hierarchy' => energia_setting_bool($pdo, 'mod_energia_contract_notifications_hierarchy_enabled', true),
        'notify_admins' => energia_setting_bool($pdo, 'mod_energia_contract_notifications_admins_enabled', true),
        'email_critical' => energia_setting_bool($pdo, 'mod_energia_contract_notifications_email_critical', true),
        'auto_expire' => energia_setting_bool($pdo, 'mod_energia_contract_auto_expire_enabled', true),
        'auto_expire_status' => energia_setting_value($pdo, 'mod_energia_contract_auto_expire_status', 'vencido'),
    ];
}

/**
 * Destinatarios operativos de un expediente: comercial, jerarquía de la
 * gerencia y administradores. Se deduplican para que un director que además
 * sea administrador reciba una sola notificación.
 */
function energia_contract_notification_recipients(PDO $pdo, array $contract, ?array $settings = null): array
{
    $settings = is_array($settings) ? $settings : energia_contract_automation_settings($pdo);
    $candidateIds = [(int) ($contract['owner_user_id'] ?? 0)];
    $gerenciaId = (int) ($contract['gerencia_id'] ?? 0);

    if (!empty($settings['notify_hierarchy']) && $gerenciaId > 0 && energia_table_exists($pdo, 'mod_energia_gerencias')) {
        try {
            $hasDirector = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
            $stmt = $pdo->prepare('SELECT manager_user_id' . ($hasDirector ? ', director_user_id' : '') . ' FROM mod_energia_gerencias WHERE id = ? LIMIT 1');
            $stmt->execute([$gerenciaId]);
            $gerencia = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $candidateIds[] = (int) ($gerencia['manager_user_id'] ?? 0);
            if ($hasDirector) {
                $candidateIds[] = (int) ($gerencia['director_user_id'] ?? 0);
            }
        } catch (Throwable $e) {
            // Una jerarquía no configurada no debe bloquear el expediente.
        }
    }

    if (!empty($settings['notify_admins'])) {
        try {
            $stmt = $pdo->query("SELECT u.id
                FROM users u
                LEFT JOIN groups g ON g.id = u.group_id
                WHERE LOWER(TRIM(COALESCE(u.status, ''))) NOT IN ('inactive', 'inactivo')
                  AND LOWER(TRIM(COALESCE(g.name, ''))) IN ('administrador', 'admin', 'administrator')");
            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : []) as $userId) {
                $candidateIds[] = (int) $userId;
            }
        } catch (Throwable $e) {
            // El comercial sigue siendo destinatario aunque no exista grupo admin.
        }
    }

    $candidateIds = array_values(array_unique(array_filter($candidateIds, static fn(int $id): bool => $id > 0)));
    if ($candidateIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($candidateIds), '?'));
    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id IN ($placeholders)
            AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('inactive', 'inactivo')");
        $stmt->execute($candidateIds);
        return array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    } catch (Throwable $e) {
        return [];
    }
}

function energia_contract_notification_actions(PDO $pdo, array $context, string $message, string $notifyType = 'info', string $delivery = 'in_app', ?array $settings = null): array
{
    $settings = is_array($settings) ? $settings : energia_contract_automation_settings($pdo);
    if (empty($settings['enabled'])) {
        return [];
    }
    $delivery = $delivery === 'urgent' && !empty($settings['email_critical']) ? 'urgent' : 'in_app';
    $actions = [];
    foreach (energia_contract_notification_recipients($pdo, $context, $settings) as $userId) {
        $actions[] = [
            'type' => 'notify_bell',
            'notify_type' => $notifyType,
            'delivery' => $delivery,
            'user_id' => $userId,
            'message' => $message,
            'href' => '{{contract_href}}',
            'source' => 'energia.contract_events',
            'entity_type' => 'contract',
            'entity_id' => '{{contract_id}}',
            'email_summary_rows' => [
                ['label' => 'Contrato', 'value' => '{{contract_ref}}'],
                ['label' => 'Cliente', 'value' => '{{client_name}}'],
                ['label' => 'Servicio', 'value' => '{{service}}'],
                ['label' => 'Estado', 'value' => '{{status}}'],
            ],
            'email_detail_label' => 'Acción requerida',
            'email_detail' => 'Abre el expediente contractual para revisar el cambio y registrar el siguiente paso.',
        ];
    }
    return $actions;
}

function energia_contract_automation_context(int $contractId, array $contract, ?int $ownerUserId = null, ?int $actorUserId = null): array
{
    $service = trim((string) ($contract['servicio'] ?? ''));
    $status = trim((string) ($contract['estado'] ?? ''));
    $clientId = (int) ($contract['client_id'] ?? 0);
    $ownerUserId = $ownerUserId !== null ? max(0, $ownerUserId) : (int) ($contract['owner_user_id'] ?? 0);
    $actorUserId = $actorUserId !== null ? max(0, $actorUserId) : 0;
    $dropDate = trim((string) ($contract['fecha_baja'] ?? '')) !== '' ? (string) ($contract['fecha_baja'] ?? '') : (string) ($contract['fecha_cancelacion'] ?? '');

    return [
        'contract_id' => $contractId,
        'contract_ref' => trim((string) ($contract['contrato_ref'] ?? '')) !== '' ? (string) ($contract['contrato_ref'] ?? '') : ('Contrato #' . $contractId),
        'client_id' => $clientId > 0 ? $clientId : null,
        'client_name' => trim((string) ($contract['cliente_nombre'] ?? '')) !== '' ? (string) ($contract['cliente_nombre'] ?? '') : 'Cliente sin nombre',
        'service' => $service !== '' ? $service : 'energia',
        'status' => $status !== '' ? $status : 'borrador',
        'gerencia_id' => (int) ($contract['gerencia_id'] ?? 0) ?: null,
        'activation_at' => trim((string) ($contract['fecha_activacion'] ?? '')),
        'drop_at' => trim($dropDate),
        'owner_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
        'actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
        'contract_href' => 'router.php?view=energia_contrato_detalle&id=' . $contractId,
    ];
}

function energia_emit_contract_automation(PDO $pdo, string $eventKey, array $context, ?array $settings = null): void
{
    $settings = is_array($settings) ? $settings : energia_contract_automation_settings($pdo);
    if (empty($settings['enabled']) || !function_exists('app_module_automation')) {
        return;
    }

    $eventKey = strtolower(trim($eventKey));
    if ($eventKey === '') {
        return;
    }

    $contractId = (int) ($context['contract_id'] ?? 0);
    $context['automation_event_key'] = $contractId > 0 ? ('energia:' . $eventKey . ':' . $contractId) : '';

    $ownerUserId = (int) ($context['owner_user_id'] ?? 0);
    $clientId = (int) ($context['client_id'] ?? 0);
    $actions = [];

    if ($eventKey === 'contract.created') {
        $actions = array_merge($actions, energia_contract_notification_actions($pdo, $context, 'Contrato creado: {{contract_ref}} ({{client_name}})', 'success', 'in_app', $settings));
        if (!empty($settings['create_note']) && $clientId > 0) {
            $actions[] = [
                'type' => 'create_note',
                'title' => 'Contrato energia creado',
                'content' => 'Se ha creado el contrato {{contract_ref}} para {{client_name}} con servicio {{service}} y estado {{status}}.',
                'category' => 'Energia',
                'client_id' => $clientId,
                'created_by_user_id' => (int) ($context['owner_user_id'] ?? 0) ?: null,
                'source_module' => 'energia',
                'source_ref' => 'contract:{{contract_id}}:created',
            ];
        }
        if (!empty($settings['fire_webhook'])) {
            $actions[] = [
                'type' => 'fire_webhook',
                'event' => 'energia.contract.created',
                'payload' => [
                    'module' => 'energia',
                    'event' => 'contract.created',
                    'contract_id' => (int) ($context['contract_id'] ?? 0),
                    'contract_ref' => (string) ($context['contract_ref'] ?? ''),
                    'client_id' => (int) ($context['client_id'] ?? 0),
                    'client_name' => (string) ($context['client_name'] ?? ''),
                    'service' => (string) ($context['service'] ?? ''),
                    'status' => (string) ($context['status'] ?? ''),
                    'activation_at' => (string) ($context['activation_at'] ?? ''),
                    'drop_at' => (string) ($context['drop_at'] ?? ''),
                    'owner_user_id' => (int) ($context['owner_user_id'] ?? 0),
                    'actor_user_id' => (int) ($context['actor_user_id'] ?? 0),
                    'href' => (string) ($context['contract_href'] ?? ''),
                ],
            ];
        }
    } elseif ($eventKey === 'contract.activated') {
        $actions = array_merge($actions, energia_contract_notification_actions($pdo, $context, 'Contrato activado: {{contract_ref}} ({{client_name}})', 'success', 'in_app', $settings));
        if (!empty($settings['create_task'])) {
            $actions[] = [
                'type' => 'create_task',
                'title' => 'Revisar post-activacion {{contract_ref}}',
                'description' => 'Cliente: {{client_name}} · Servicio: {{service}} · Activacion: {{activation_at}}',
                'status' => 'por_hacer',
                'priority' => 'media',
                'due_at' => '{{activation_at}}',
                'client_id' => $clientId > 0 ? $clientId : null,
                'created_by_user_id' => (int) ($context['owner_user_id'] ?? 0) ?: null,
                'source_type' => 'automation_energia_contract_activated',
                'source_id' => (int) ($context['contract_id'] ?? 0),
                'existing_task_policy' => 'escalate',
                'escalation_due_minutes' => 1440,
            ];
        }
        if (!empty($settings['create_note']) && $clientId > 0) {
            $actions[] = [
                'type' => 'create_note',
                'title' => 'Contrato energia activado',
                'content' => 'El contrato {{contract_ref}} ha quedado activado para {{client_name}}. Servicio: {{service}}.',
                'category' => 'Energia',
                'client_id' => $clientId,
                'created_by_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
                'source_module' => 'energia',
                'source_ref' => 'contract:{{contract_id}}:activated',
            ];
        }
        if (!empty($settings['fire_webhook'])) {
            $actions[] = [
                'type' => 'fire_webhook',
                'event' => 'energia.contract.activated',
                'payload' => [
                    'module' => 'energia',
                    'event' => 'contract.activated',
                    'contract_id' => (int) ($context['contract_id'] ?? 0),
                    'contract_ref' => (string) ($context['contract_ref'] ?? ''),
                    'client_id' => (int) ($context['client_id'] ?? 0),
                    'client_name' => (string) ($context['client_name'] ?? ''),
                    'service' => (string) ($context['service'] ?? ''),
                    'status' => (string) ($context['status'] ?? ''),
                    'activation_at' => (string) ($context['activation_at'] ?? ''),
                    'owner_user_id' => (int) ($context['owner_user_id'] ?? 0),
                    'actor_user_id' => (int) ($context['actor_user_id'] ?? 0),
                    'href' => (string) ($context['contract_href'] ?? ''),
                ],
            ];
        }
    } elseif ($eventKey === 'contract.dropped') {
        $actions = array_merge($actions, energia_contract_notification_actions($pdo, $context, 'Contrato en baja o cancelación: {{contract_ref}} ({{client_name}})', 'warning', 'urgent', $settings));
        if (!empty($settings['create_task'])) {
            $actions[] = [
                'type' => 'create_task',
                'title' => 'Gestionar baja o cancelacion {{contract_ref}}',
                'description' => 'Cliente: {{client_name}} · Servicio: {{service}} · Fecha: {{drop_at}}',
                'status' => 'por_hacer',
                'priority' => 'alta',
                'due_at' => '{{drop_at}}',
                'client_id' => $clientId > 0 ? $clientId : null,
                'created_by_user_id' => (int) ($context['owner_user_id'] ?? 0) ?: null,
                'source_type' => 'automation_energia_contract_dropped',
                'source_id' => (int) ($context['contract_id'] ?? 0),
                'existing_task_policy' => 'escalate',
                'escalation_due_minutes' => 1440,
            ];
        }
        if (!empty($settings['create_note']) && $clientId > 0) {
            $actions[] = [
                'type' => 'create_note',
                'title' => 'Contrato energia en baja o cancelacion',
                'content' => 'El contrato {{contract_ref}} entra en flujo de baja/cancelacion para {{client_name}}. Fecha: {{drop_at}}.',
                'category' => 'Energia',
                'client_id' => $clientId,
                'created_by_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
                'source_module' => 'energia',
                'source_ref' => 'contract:{{contract_id}}:dropped',
            ];
        }
        if (!empty($settings['fire_webhook'])) {
            $actions[] = [
                'type' => 'fire_webhook',
                'event' => 'energia.contract.dropped',
                'payload' => [
                    'module' => 'energia',
                    'event' => 'contract.dropped',
                    'contract_id' => (int) ($context['contract_id'] ?? 0),
                    'contract_ref' => (string) ($context['contract_ref'] ?? ''),
                    'client_id' => (int) ($context['client_id'] ?? 0),
                    'client_name' => (string) ($context['client_name'] ?? ''),
                    'service' => (string) ($context['service'] ?? ''),
                    'status' => (string) ($context['status'] ?? ''),
                    'drop_at' => (string) ($context['drop_at'] ?? ''),
                    'owner_user_id' => (int) ($context['owner_user_id'] ?? 0),
                    'actor_user_id' => (int) ($context['actor_user_id'] ?? 0),
                    'href' => (string) ($context['contract_href'] ?? ''),
                ],
            ];
        }
    } elseif ($eventKey === 'contract.state_changed') {
        $actions = array_merge($actions, energia_contract_notification_actions($pdo, $context, 'Estado actualizado en {{contract_ref}}: {{status}}', 'info', 'in_app', $settings));
        if (!empty($settings['create_note']) && $clientId > 0) {
            $actions[] = [
                'type' => 'create_note',
                'title' => 'Contrato energia cambia de estado',
                'content' => 'El contrato {{contract_ref}} de {{client_name}} cambia a estado {{status}}.',
                'category' => 'Energia',
                'client_id' => $clientId,
                'created_by_user_id' => (int) ($context['owner_user_id'] ?? 0) ?: null,
                'source_module' => 'energia',
                'source_ref' => 'contract:{{contract_id}}:state_changed',
            ];
        }
        if (!empty($settings['fire_webhook'])) {
            $actions[] = [
                'type' => 'fire_webhook',
                'event' => 'energia.contract.state_changed',
                'payload' => [
                    'module' => 'energia',
                    'event' => 'contract.state_changed',
                    'contract_id' => (int) ($context['contract_id'] ?? 0),
                    'contract_ref' => (string) ($context['contract_ref'] ?? ''),
                    'client_id' => (int) ($context['client_id'] ?? 0),
                    'client_name' => (string) ($context['client_name'] ?? ''),
                    'service' => (string) ($context['service'] ?? ''),
                    'status' => (string) ($context['status'] ?? ''),
                    'owner_user_id' => (int) ($context['owner_user_id'] ?? 0),
                    'actor_user_id' => (int) ($context['actor_user_id'] ?? 0),
                    'href' => (string) ($context['contract_href'] ?? ''),
                ],
            ];
        }
    } elseif ($eventKey === 'contract.expired') {
        $actions = array_merge($actions, energia_contract_notification_actions($pdo, $context, 'Contrato vencido: {{contract_ref}} ({{client_name}})', 'warning', 'urgent', $settings));
    } elseif ($eventKey === 'contract.incident_critical') {
        $actions = array_merge($actions, energia_contract_notification_actions($pdo, $context, 'Incidencia crítica en {{contract_ref}} ({{client_name}})', 'error', 'urgent', $settings));
    } elseif ($eventKey === 'contract.incident_opened') {
        $actions = array_merge($actions, energia_contract_notification_actions($pdo, $context, 'Incidencia abierta en {{contract_ref}} ({{client_name}})', 'warning', 'in_app', $settings));
    }

    if ($actions === []) {
        return;
    }

    try {
        app_module_automation()->executeActions($actions, $context);
    } catch (Throwable $e) {
        error_log('[energia] contract automation "' . $eventKey . '" failed: ' . $e->getMessage());
    }
}

/**
 * Convierte en vencido un contrato cuya fecha comercial ya pasó. La regla no
 * existe en Iberlux: allí "Vencidos" es una bandeja calculada. En Nexgestión
 * se hace explícita, pero sólo para contratos ya contratados/activos y sin una
 * renovación activa que los sustituya.
 */
function energia_mark_contract_expired(PDO $pdo, array $contract, bool $hasActiveRenewal = false): bool
{
    $settings = energia_contract_automation_settings($pdo);
    $contractId = (int) ($contract['id'] ?? 0);
    $currentStatus = strtolower(trim((string) ($contract['estado'] ?? '')));
    $targetStatus = strtolower(trim((string) ($settings['auto_expire_status'] ?? 'vencido')));
    if ($contractId <= 0 || empty($settings['auto_expire']) || $hasActiveRenewal || $currentStatus === $targetStatus) {
        return false;
    }
    // Nunca convertir automáticamente incidencias, bajas, rechazos o
    // expedientes todavía en tramitación: una fecha vencida no debe tapar una
    // situación operativa más importante.
    if (!in_array($currentStatus, ['activo', 'contratado', 'contratado_cae'], true)) {
        return false;
    }
    $targetDefinition = energia_contract_transition_rule($pdo, $targetStatus);
    if (!is_array($targetDefinition) || (int) ($targetDefinition['activo'] ?? 0) !== 1) {
        return false;
    }
    $result = energia_transition_contract($pdo, $contractId, $targetStatus, [
        'actor_user_id' => 0,
        'system' => true,
        'ignore_paid_policy' => true,
        'source' => 'energia.lifecycle',
        'event_type' => 'contrato_vencido_automatico',
        'event_detail' => 'Estado actualizado automáticamente a vencido por fecha comercial.',
    ]);
    return !empty($result['ok']) && !empty($result['changed']);
}

function energia_service_fields_defaults(): array
{
    return [
        'electricidad' => [],
        'gas' => [],
        'caes' => [],
        'movil' => [
            ['key' => 'operador_actual', 'label' => 'Operador actual', 'type' => 'text', 'required' => false, 'metric' => true],
            ['key' => 'portabilidad', 'label' => 'Portabilidad', 'type' => 'select', 'options' => ['si', 'no'], 'required' => true, 'metric' => true],
        ],
        'fibra' => [
            ['key' => 'tecnologia_fibra', 'label' => 'Tecnología', 'type' => 'select', 'options' => ['ftth', 'hfc', 'adsl'], 'required' => true, 'metric' => true],
            ['key' => 'velocidad_mb', 'label' => 'Velocidad (Mb)', 'type' => 'number', 'required' => false, 'metric' => true],
        ],
        'mixto' => [
            ['key' => 'combina_servicios', 'label' => 'Combina servicios', 'type' => 'text', 'required' => true, 'metric' => true],
        ],
    ];
}

function energia_service_fields_config(PDO $pdo): array
{
    $defaults = energia_service_fields_defaults();
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
        $stmt->execute([':key' => 'mod_energia_service_fields_json']);
        $raw = trim((string) $stmt->fetchColumn());
        if ($raw === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        $cfg = [];
        foreach (energia_service_keys() as $service) {
            $rows = $decoded[$service] ?? [];
            if (!is_array($rows)) {
                $cfg[$service] = $defaults[$service] ?? [];
                continue;
            }
            $clean = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $key = strtolower(trim((string) ($row['key'] ?? '')));
                if ($key === '' || !preg_match('/^[a-z0-9_]{2,50}$/', $key)) {
                    continue;
                }
                $type = strtolower(trim((string) ($row['type'] ?? 'text')));
                if (!in_array($type, ['text', 'number', 'select', 'textarea', 'date'], true)) {
                    $type = 'text';
                }
                $item = [
                    'key' => $key,
                    'label' => trim((string) ($row['label'] ?? $key)),
                    'type' => $type,
                    'required' => !empty($row['required']),
                    'metric' => array_key_exists('metric', $row) ? !empty($row['metric']) : true,
                ];
                if ($type === 'select') {
                    $opts = $row['options'] ?? [];
                    if (!is_array($opts)) {
                        $opts = [];
                    }
                    $item['options'] = array_values(array_filter(array_map(static fn($v): string => trim((string) $v), $opts), static fn($v): bool => $v !== ''));
                }
                $clean[] = $item;
            }
            $cfg[$service] = $clean;
        }
        return $cfg;
    } catch (Throwable $e) {
        return $defaults;
    }
}

function energia_calculator_defaults(): array
{
    return [
        'electricidad' => [
            'saving_percent' => 12,
            'power_price_year' => 42,
            'energy_price_kwh' => 0.145,
        ],
        'gas' => [
            'saving_percent' => 9,
            'fixed_price_year' => 84,
            'energy_price_kwh' => 0.071,
        ],
        'caes' => [
            'saving_percent' => 18,
        ],
        'movil' => [
            'saving_percent' => 14,
            'monthly_target' => 29.90,
        ],
        'fibra' => [
            'saving_percent' => 16,
            'monthly_target' => 24.90,
        ],
        'mixto' => [
            'saving_percent' => 11,
            'power_price_year' => 42,
            'energy_price_kwh' => 0.145,
            'fixed_price_year' => 84,
            'gas_price_kwh' => 0.071,
        ],
    ];
}

function energia_calculator_config(PDO $pdo): array
{
    $defaults = energia_calculator_defaults();
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
        $stmt->execute([':key' => 'mod_energia_calculator_json']);
        $raw = trim((string) $stmt->fetchColumn());
        if ($raw === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        $cfg = $defaults;
        foreach ($decoded as $service => $values) {
            if (!isset($cfg[$service]) || !is_array($values)) {
                continue;
            }
            foreach ($values as $key => $value) {
                if (!is_scalar($value)) {
                    continue;
                }
                $cfg[$service][$key] = is_numeric($value) ? (float) $value : trim((string) $value);
            }
        }
        return $cfg;
    } catch (Throwable $e) {
        return $defaults;
    }
}

function energia_calculator_simulation(string $service, array $inputs, array $config): array
{
    $service = in_array($service, energia_service_keys(), true) ? $service : 'electricidad';
    $serviceCfg = is_array($config[$service] ?? null) ? $config[$service] : [];
    $currentAnnual = round(max(0, (float) ($inputs['current_annual_cost'] ?? 0)), 2);
    if ($currentAnnual <= 0) {
        $currentAnnual = round(max(0, (float) ($inputs['current_monthly_bill'] ?? 0)) * 12, 2);
    }

    $simulatedAnnual = null;
    $notes = [];
    if (($service === 'electricidad' || $service === 'mixto') && (float) ($inputs['consumo_anual_kwh'] ?? 0) > 0) {
        $power = max(0, (float) ($inputs['potencia'] ?? 0));
        $kwh = max(0, (float) ($inputs['consumo_anual_kwh'] ?? 0));
        $powerPriceYear = max(0, (float) ($serviceCfg['power_price_year'] ?? 0));
        $energyPrice = max(0, (float) ($serviceCfg['energy_price_kwh'] ?? 0));
        $simulatedAnnual = round(($power * $powerPriceYear) + ($kwh * $energyPrice), 2);
        $notes[] = 'Simulacion por potencia y consumo electrico.';
    } elseif ($service === 'gas' && (float) ($inputs['consumo_gas_kwh'] ?? 0) > 0) {
        $kwh = max(0, (float) ($inputs['consumo_gas_kwh'] ?? 0));
        $fixedPriceYear = max(0, (float) ($serviceCfg['fixed_price_year'] ?? 0));
        $energyPrice = max(0, (float) ($serviceCfg['energy_price_kwh'] ?? ($serviceCfg['gas_price_kwh'] ?? 0)));
        $simulatedAnnual = round($fixedPriceYear + ($kwh * $energyPrice), 2);
        $notes[] = 'Simulacion por termino fijo y consumo gas.';
    } elseif (($service === 'movil' || $service === 'fibra') && (float) ($serviceCfg['monthly_target'] ?? 0) > 0) {
        $simulatedAnnual = round(max(0, (float) $serviceCfg['monthly_target']) * 12, 2);
        $notes[] = 'Simulacion por cuota objetivo mensual.';
    }

    $savingPercent = max(0, (float) ($serviceCfg['saving_percent'] ?? 0));
    if (($simulatedAnnual === null || $simulatedAnnual <= 0) && $currentAnnual > 0 && $savingPercent > 0) {
        $simulatedAnnual = round($currentAnnual * (1 - ($savingPercent / 100)), 2);
        $notes[] = 'Simulacion por porcentaje de ahorro de referencia.';
    }

    if ($simulatedAnnual === null) {
        $simulatedAnnual = 0.0;
    }

    $annualSaving = round($currentAnnual - $simulatedAnnual, 2);
    $monthlySaving = round($annualSaving / 12, 2);
    $savingRatio = $currentAnnual > 0 ? round(($annualSaving / $currentAnnual) * 100, 2) : 0.0;

    return [
        'service' => $service,
        'current_annual' => $currentAnnual,
        'simulated_annual' => $simulatedAnnual,
        'annual_saving' => $annualSaving,
        'monthly_saving' => $monthlySaving,
        'saving_ratio' => $savingRatio,
        'notes' => $notes,
        'config' => $serviceCfg,
    ];
}

function energia_parse_percentage(mixed $value, float $default = 0.0): float
{
    $num = is_numeric($value) ? (float) $value : $default;
    return round(max(0, min(100, $num)), 2);
}

function energia_parse_retro_window(string $value): int
{
    $value = strtolower(trim($value));
    if ($value === '' || $value === 'sin_periodo') {
        return 0;
    }
    if (preg_match('/(\d{1,4})/', $value, $m)) {
        return max(0, (int) $m[1]);
    }
    return 0;
}

function energia_days_between(?string $from, ?string $to): ?int
{
    $fromTs = strtotime((string) $from);
    $toTs = strtotime((string) $to);
    if ($fromTs === false || $toTs === false) {
        return null;
    }
    return (int) floor(($toTs - $fromTs) / 86400);
}

function energia_format_short_date(?string $date): string
{
    $ts = strtotime((string) $date);
    if ($ts === false) {
        return '';
    }
    static $days = ['Dom', 'Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab'];
    static $months = ['','Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
    $dayIndex = (int) date('w', $ts);
    $monthIndex = (int) date('n', $ts);
    return $days[$dayIndex] . ' ' . date('d', $ts) . ' ' . ($months[$monthIndex] ?? date('m', $ts));
}

function energia_liquidacion_schedule(string $periodo): array
{
    $schedule = [
        'periodo' => $periodo,
        'payout_at' => null,
        'cutoff_at' => null,
        'payout_label' => '',
        'cutoff_label' => '',
    ];
    if (!preg_match('/^(\d{4})-(\d{2})$/', $periodo, $m)) {
        return $schedule;
    }
    $year = (int) $m[1];
    $month = (int) $m[2];
    if ($year <= 0 || $month < 1 || $month > 12) {
        return $schedule;
    }
    try {
        $base = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $dow = (int) $base->format('N');
        $daysToFirstFriday = $dow <= 5 ? (5 - $dow) : (12 - $dow);
        $firstFriday = $base->modify('+' . $daysToFirstFriday . ' days');
        $thirdFriday = $firstFriday->modify('+14 days');
        $cutoff = $thirdFriday->modify('-1 day');
        $schedule['payout_at'] = $thirdFriday->format('Y-m-d');
        $schedule['cutoff_at'] = $cutoff->format('Y-m-d');
        $schedule['payout_label'] = energia_format_short_date($schedule['payout_at']);
        $schedule['cutoff_label'] = energia_format_short_date($schedule['cutoff_at']);
    } catch (Throwable $e) {
        return $schedule;
    }
    return $schedule;
}

function energia_gerencia_distribution(array $gerencia): array
{
    $dist = json_decode((string) ($gerencia['distribucion_json'] ?? ''), true);
    if (!is_array($dist)) {
        $dist = [];
    }
    $gerenciaPct = energia_parse_percentage($dist['gerencia_pct'] ?? 20, 20);
    $directorSplit = energia_parse_percentage($dist['director_pct'] ?? 30, 30);
    $gerenteSplit = energia_parse_percentage($dist['gerente_pct'] ?? 70, 70);
    $splitTotal = $directorSplit + $gerenteSplit;
    if ($splitTotal <= 0) {
        $directorSplit = 30.0;
        $gerenteSplit = 70.0;
        $splitTotal = 100.0;
    }
    return [
        'gerencia_pct' => $gerenciaPct,
        'director_split_pct' => round(($directorSplit / $splitTotal) * 100, 2),
        'gerente_split_pct' => round(($gerenteSplit / $splitTotal) * 100, 2),
    ];
}

function energia_liquidacion_breakdown(array $contract, array $gerencia, float $pctEmpresa, float $pctComercial, bool $isRecovery = false): array
{
    $brutoBase = round((float) ($contract['comision_estimada'] ?? 0) + (float) ($contract['bonus_estimado'] ?? 0), 2);
    $sign = $isRecovery ? -1.0 : 1.0;
    $ingresoBruto = round($brutoBase * $sign, 2);
    $dist = energia_gerencia_distribution($gerencia);
    $pctGerencia = $dist['gerencia_pct'];
    $importeEmpresa = round($ingresoBruto * ($pctEmpresa / 100), 2);
    $importeGerencia = round($ingresoBruto * ($pctGerencia / 100), 2);
    $importeComercial = round($ingresoBruto * ($pctComercial / 100), 2);
    $importeDirector = round($importeGerencia * ($dist['director_split_pct'] / 100), 2);
    $importeGerente = round($importeGerencia - $importeDirector, 2);
    $managerUserId = (int) ($gerencia['manager_user_id'] ?? 0);
    $ownerUserId = (int) ($contract['owner_user_id'] ?? 0);
    $managerScope = 'sin_gerente';
    $importeGerenteVentaPropia = 0.0;
    $importeGerenteEquipo = 0.0;

    if ($managerUserId > 0) {
        if ($ownerUserId > 0 && $ownerUserId === $managerUserId) {
            $managerScope = 'venta_propia';
            $importeGerenteVentaPropia = $importeGerente;
        } else {
            $managerScope = 'equipo';
            $importeGerenteEquipo = $importeGerente;
        }
    }

    return [
        'ingreso_bruto' => $ingresoBruto,
        'pct_gerencia' => $pctGerencia,
        'importe_empresa' => $importeEmpresa,
        'importe_gerencia' => $importeGerencia,
        'importe_director' => $importeDirector,
        'importe_gerente' => $importeGerente,
        'gerente_scope' => $managerScope,
        'importe_gerente_venta_propia' => round($importeGerenteVentaPropia, 2),
        'importe_gerente_equipo' => round($importeGerenteEquipo, 2),
        'importe_comercial' => $importeComercial,
    ];
}

function energia_rebuild_liquidacion(PDO $pdo, int $liquidacionId, array $options = []): array
{
    if ($liquidacionId <= 0 || !energia_db_has_tables($pdo)) {
        return ['ok' => false, 'error' => 'Liquidacion invalida.'];
    }
    $liqStmt = $pdo->prepare('SELECT * FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
    $liqStmt->execute([$liquidacionId]);
    $liq = $liqStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    if ($liq === []) {
        return ['ok' => false, 'error' => 'Liquidacion no encontrada.'];
    }
    $periodo = trim((string) ($liq['periodo'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) {
        return ['ok' => false, 'error' => 'Periodo invalido.'];
    }
    $defaults = energia_liquidacion_default_percentages($pdo);
    $percentagesStmt = $pdo->prepare("
        SELECT pct_empresa, pct_gerencia, pct_comercial
        FROM mod_energia_liquidacion_items
        WHERE liquidacion_id = ?
        ORDER BY id ASC
        LIMIT 1
    ");
    $percentagesStmt->execute([$liquidacionId]);
    $storedPercentages = $percentagesStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $pctEmpresa = round((float) ($options['pct_empresa'] ?? $storedPercentages['pct_empresa'] ?? $defaults['pct_empresa'] ?? 40), 2);
    $pctComercial = round((float) ($options['pct_comercial'] ?? $storedPercentages['pct_comercial'] ?? $defaults['pct_comercial'] ?? 40), 2);
    $pctGerenciaFallback = round((float) ($options['pct_gerencia'] ?? $storedPercentages['pct_gerencia'] ?? $defaults['pct_gerencia'] ?? 20), 2);
    $sum = round($pctEmpresa + $pctGerenciaFallback + $pctComercial, 2);
    if (abs($sum - 100.00) > 0.01) {
        return ['ok' => false, 'error' => 'Los porcentajes base deben sumar 100.'];
    }

    $existingItemsStmt = $pdo->prepare("
        SELECT id, contrato_id, tipo_linea, motivo_ajuste, recovery_status, recovery_notes, recovery_resolved_at
        FROM mod_energia_liquidacion_items
        WHERE liquidacion_id = ?
        ORDER BY id ASC
    ");
    $existingItemsStmt->execute([$liquidacionId]);
    $existingItems = $existingItemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $existingRecoveryMap = [];
    $hadRecoveryRows = false;
    foreach ($existingItems as $existingItem) {
        if ((string) ($existingItem['tipo_linea'] ?? 'comision') !== 'recuperacion') {
            continue;
        }
        $hadRecoveryRows = true;
        $existingRecoveryMap[(int) ($existingItem['contrato_id'] ?? 0)] = $existingItem;
    }
    $includeRecoveries = array_key_exists('include_recoveries', $options) ? (bool) $options['include_recoveries'] : $hadRecoveryRows;
    $markRecoveriesApplied = array_key_exists('mark_recoveries_applied', $options)
        ? (bool) $options['mark_recoveries_applied']
        : ((string) ($liq['estado'] ?? 'borrador') === 'pagada');

    if (!energia_table_has_column($pdo, 'mod_energia_liquidaciones', 'total_directores')
        || !energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'tipo_linea')
        || !energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'recovery_status')) {
        return ['ok' => false, 'error' => 'La liquidación avanzada no está disponible temporalmente.'];
    }
    $hasManagerSplit = energia_table_has_column($pdo, 'mod_energia_liquidaciones', 'total_venta_propia_gerente')
        && energia_table_has_column($pdo, 'mod_energia_liquidaciones', 'total_equipo_gerente')
        && energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'gerente_scope')
        && energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'importe_gerente_venta_propia')
        && energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'importe_gerente_equipo');
    $hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
    $start = $periodo . '-01';
    $end = date('Y-m-t', strtotime($start));

    $pdo->prepare('DELETE FROM mod_energia_liquidacion_items WHERE liquidacion_id = ?')->execute([$liquidacionId]);

    $contractsSql = '
        SELECT c.id, c.gerencia_id, c.owner_user_id, c.estado, c.comision_estimada, c.bonus_estimado, c.fecha_alta, c.fecha_activacion, c.fecha_baja, c.fecha_cancelacion, c.datos_json,
               g.distribucion_json, g.manager_user_id, ' . ($hasDirectorColumn ? 'g.director_user_id' : 'NULL') . ' AS director_user_id
        FROM mod_energia_contratos c
        LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
        WHERE ' . energia_contract_active_where($pdo, 'c') . ' AND c.estado = "activo" AND c.fecha_alta >= ? AND c.fecha_alta <= ?
    ';
    $contractsStmt = $pdo->prepare($contractsSql);
    $contractsStmt->execute([$start, $end]);
    $contracts = $contractsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $totalBruto = 0.0;
    $totalEmpresa = 0.0;
    $totalGerencia = 0.0;
    $totalDirector = 0.0;
    $totalGerente = 0.0;
    $totalComercial = 0.0;
    $totalRecuperaciones = 0.0;
    $totalGerenteVentaPropia = 0.0;
    $totalGerenteEquipo = 0.0;
    $comisionLines = 0;
    $recoveryLines = 0;

    $itemSql = 'INSERT INTO mod_energia_liquidacion_items (liquidacion_id, contrato_id, gerencia_id, director_user_id, manager_user_id, owner_user_id, tipo_linea, motivo_ajuste, recovery_status, recovery_notes, recovery_resolved_at, ingreso_bruto, pct_empresa, pct_gerencia, pct_comercial, importe_empresa, importe_gerencia, importe_director, importe_gerente';
    if ($hasManagerSplit) {
        $itemSql .= ', gerente_scope, importe_gerente_venta_propia, importe_gerente_equipo';
    }
    $itemSql .= ', importe_comercial) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?';
    if ($hasManagerSplit) {
        $itemSql .= ', ?, ?, ?';
    }
    $itemSql .= ', ?)';
    $itemStmt = $pdo->prepare($itemSql);

    foreach ($contracts as $contract) {
        $breakdown = energia_liquidacion_breakdown($contract, $contract, $pctEmpresa, $pctComercial, false);
        if (abs((float) ($breakdown['ingreso_bruto'] ?? 0)) <= 0.009) {
            continue;
        }
        $params = [
            $liquidacionId,
            (int) $contract['id'],
            $contract['gerencia_id'] !== null ? (int) $contract['gerencia_id'] : null,
            isset($contract['director_user_id']) && $contract['director_user_id'] !== null ? (int) $contract['director_user_id'] : null,
            $contract['manager_user_id'] !== null ? (int) $contract['manager_user_id'] : null,
            $contract['owner_user_id'] !== null ? (int) $contract['owner_user_id'] : null,
            'comision',
            null,
            null,
            null,
            null,
            $breakdown['ingreso_bruto'],
            $pctEmpresa,
            $breakdown['pct_gerencia'],
            $pctComercial,
            $breakdown['importe_empresa'],
            $breakdown['importe_gerencia'],
            $breakdown['importe_director'],
            $breakdown['importe_gerente'],
        ];
        if ($hasManagerSplit) {
            $params[] = $breakdown['gerente_scope'];
            $params[] = $breakdown['importe_gerente_venta_propia'];
            $params[] = $breakdown['importe_gerente_equipo'];
        }
        $params[] = $breakdown['importe_comercial'];
        $itemStmt->execute($params);

        $comisionLines++;
        $totalBruto += (float) $breakdown['ingreso_bruto'];
        $totalEmpresa += (float) $breakdown['importe_empresa'];
        $totalGerencia += (float) $breakdown['importe_gerencia'];
        $totalDirector += (float) $breakdown['importe_director'];
        $totalGerente += (float) $breakdown['importe_gerente'];
        $totalGerenteVentaPropia += (float) ($breakdown['importe_gerente_venta_propia'] ?? 0);
        $totalGerenteEquipo += (float) ($breakdown['importe_gerente_equipo'] ?? 0);
        $totalComercial += (float) $breakdown['importe_comercial'];
    }

    if ($includeRecoveries) {
        $recoverySql = '
            SELECT c.id, c.gerencia_id, c.owner_user_id, c.comision_estimada, c.bonus_estimado, c.fecha_alta, c.fecha_activacion, c.fecha_baja, c.fecha_cancelacion, c.datos_json,
                   g.distribucion_json, g.manager_user_id, ' . ($hasDirectorColumn ? 'g.director_user_id' : 'NULL') . ' AS director_user_id
            FROM mod_energia_contratos c
            LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
            WHERE ' . energia_contract_active_where($pdo, 'c') . ' AND ((c.fecha_baja >= ? AND c.fecha_baja <= ?) OR (c.fecha_cancelacion >= ? AND c.fecha_cancelacion <= ?))
        ';
        $recoveryStmt = $pdo->prepare($recoverySql);
        $recoveryStmt->execute([$start, $end, $start, $end]);
        $recoveryContracts = $recoveryStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($recoveryContracts as $contract) {
            $datos = json_decode((string) ($contract['datos_json'] ?? ''), true);
            $retroWindow = energia_parse_retro_window((string) ($datos['retrocomision'] ?? ''));
            if ($retroWindow <= 0) {
                continue;
            }
            $cutDate = trim((string) ($contract['fecha_baja'] ?? '')) !== '' ? (string) $contract['fecha_baja'] : (string) ($contract['fecha_cancelacion'] ?? '');
            $baseDate = trim((string) ($contract['fecha_activacion'] ?? '')) !== '' ? (string) $contract['fecha_activacion'] : (string) ($contract['fecha_alta'] ?? '');
            $days = energia_days_between($baseDate, $cutDate);
            if ($days === null || $days < 0 || $days > $retroWindow) {
                continue;
            }
            $breakdown = energia_liquidacion_breakdown($contract, $contract, $pctEmpresa, $pctComercial, true);
            if (abs((float) ($breakdown['ingreso_bruto'] ?? 0)) <= 0.009) {
                continue;
            }
            $existingRecovery = $existingRecoveryMap[(int) ($contract['id'] ?? 0)] ?? [];
            $recoveryStatus = trim((string) ($existingRecovery['recovery_status'] ?? ''));
            if ($recoveryStatus === '') {
                $recoveryStatus = $markRecoveriesApplied ? 'aplicada' : 'pendiente';
            }
            $recoveryNotes = trim((string) ($existingRecovery['recovery_notes'] ?? ''));
            if ($recoveryNotes === '') {
                $recoveryNotes = $markRecoveriesApplied ? 'Recovery reaplicada al recalcular una liquidacion ya pagada.' : 'Generada automaticamente en liquidacion del periodo.';
            }
            $recoveryResolvedAt = trim((string) ($existingRecovery['recovery_resolved_at'] ?? ''));
            if ($recoveryResolvedAt === '' && $recoveryStatus !== 'pendiente') {
                $recoveryResolvedAt = date('Y-m-d H:i:s');
            }

            $params = [
                $liquidacionId,
                (int) $contract['id'],
                $contract['gerencia_id'] !== null ? (int) $contract['gerencia_id'] : null,
                isset($contract['director_user_id']) && $contract['director_user_id'] !== null ? (int) $contract['director_user_id'] : null,
                $contract['manager_user_id'] !== null ? (int) $contract['manager_user_id'] : null,
                $contract['owner_user_id'] !== null ? (int) $contract['owner_user_id'] : null,
                'recuperacion',
                'Baja anticipada dentro de ' . $retroWindow . ' dias',
                $recoveryStatus,
                $recoveryNotes,
                $recoveryResolvedAt !== '' ? $recoveryResolvedAt : null,
                $breakdown['ingreso_bruto'],
                $pctEmpresa,
                $breakdown['pct_gerencia'],
                $pctComercial,
                $breakdown['importe_empresa'],
                $breakdown['importe_gerencia'],
                $breakdown['importe_director'],
                $breakdown['importe_gerente'],
            ];
            if ($hasManagerSplit) {
                $params[] = $breakdown['gerente_scope'];
                $params[] = $breakdown['importe_gerente_venta_propia'];
                $params[] = $breakdown['importe_gerente_equipo'];
            }
            $params[] = $breakdown['importe_comercial'];
            $itemStmt->execute($params);

            $recoveryLines++;
            $totalBruto += (float) $breakdown['ingreso_bruto'];
            $totalEmpresa += (float) $breakdown['importe_empresa'];
            $totalGerencia += (float) $breakdown['importe_gerencia'];
            $totalDirector += (float) $breakdown['importe_director'];
            $totalGerente += (float) $breakdown['importe_gerente'];
            $totalGerenteVentaPropia += (float) ($breakdown['importe_gerente_venta_propia'] ?? 0);
            $totalGerenteEquipo += (float) ($breakdown['importe_gerente_equipo'] ?? 0);
            $totalComercial += (float) $breakdown['importe_comercial'];
            $totalRecuperaciones += abs((float) $breakdown['ingreso_bruto']);
        }
    }

    if ($hasManagerSplit) {
        $upd = $pdo->prepare('UPDATE mod_energia_liquidaciones SET total_bruto=?, total_empresa=?, total_gerencias=?, total_directores=?, total_gerentes=?, total_venta_propia_gerente=?, total_equipo_gerente=?, total_comerciales=?, total_recuperaciones=? WHERE id=?');
        $upd->execute([
            round($totalBruto, 2),
            round($totalEmpresa, 2),
            round($totalGerencia, 2),
            round($totalDirector, 2),
            round($totalGerente, 2),
            round($totalGerenteVentaPropia, 2),
            round($totalGerenteEquipo, 2),
            round($totalComercial, 2),
            round($totalRecuperaciones, 2),
            $liquidacionId,
        ]);
    } else {
        $upd = $pdo->prepare('UPDATE mod_energia_liquidaciones SET total_bruto=?, total_empresa=?, total_gerencias=?, total_directores=?, total_gerentes=?, total_comerciales=?, total_recuperaciones=? WHERE id=?');
        $upd->execute([
            round($totalBruto, 2),
            round($totalEmpresa, 2),
            round($totalGerencia, 2),
            round($totalDirector, 2),
            round($totalGerente, 2),
            round($totalComercial, 2),
            round($totalRecuperaciones, 2),
            $liquidacionId,
        ]);
    }

    return [
        'ok' => true,
        'liquidacion_id' => $liquidacionId,
        'periodo' => $periodo,
        'estado' => (string) ($liq['estado'] ?? 'borrador'),
        'percentages' => [
            'pct_empresa' => $pctEmpresa,
            'pct_gerencia' => $pctGerenciaFallback,
            'pct_comercial' => $pctComercial,
        ],
        'include_recoveries' => $includeRecoveries,
        'mark_recoveries_applied' => $markRecoveriesApplied,
        'counts' => [
            'comisiones' => $comisionLines,
            'recoveries' => $recoveryLines,
            'lineas' => $comisionLines + $recoveryLines,
        ],
        'totals' => [
            'total_bruto' => round($totalBruto, 2),
            'total_empresa' => round($totalEmpresa, 2),
            'total_gerencias' => round($totalGerencia, 2),
            'total_directores' => round($totalDirector, 2),
            'total_gerentes' => round($totalGerente, 2),
            'total_venta_propia_gerente' => round($totalGerenteVentaPropia, 2),
            'total_equipo_gerente' => round($totalGerenteEquipo, 2),
            'total_comerciales' => round($totalComercial, 2),
            'total_recuperaciones' => round($totalRecuperaciones, 2),
        ],
    ];
}

function energia_recalculate_materialized_liquidacion(PDO $pdo, int $liquidacionId, ?int $actorUserId = null, array $options = []): array
{
    if ($liquidacionId <= 0 || !energia_db_has_tables($pdo)) {
        return ['ok' => false, 'error' => 'Liquidacion invalida.'];
    }
    $headerStmt = $pdo->prepare('SELECT * FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
    $headerStmt->execute([$liquidacionId]);
    $liq = $headerStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    if ($liq === []) {
        return ['ok' => false, 'error' => 'Liquidacion no encontrada.'];
    }
    $estado = (string) ($liq['estado'] ?? 'borrador');
    if (!in_array($estado, ['cerrada', 'aprobada', 'pagada'], true)) {
        return ['ok' => false, 'error' => 'Solo se pueden recalcular liquidaciones ya materializadas.'];
    }
    $contextNote = trim((string) ($options['context_note'] ?? ''));
    $actionCode = trim((string) ($options['action_code'] ?? ''));
    if ($actionCode === '') {
        $actionCode = 'recalculate_liquidacion';
    }

    $pdo->beginTransaction();
    try {
        $rebuild = energia_rebuild_liquidacion($pdo, $liquidacionId, [
            'mark_recoveries_applied' => $estado === 'pagada',
        ]);
        if (empty($rebuild['ok'])) {
            throw new RuntimeException((string) ($rebuild['error'] ?? 'No se pudo recalcular la liquidacion.'));
        }

        $runtimeSnapshot = energia_liquidacion_runtime_snapshot($pdo, $liquidacionId);
        $preflight = (array) ($runtimeSnapshot['preflight'] ?? []);
        $executionSummary = (array) ($runtimeSnapshot['execution_summary'] ?? []);
        if (empty($preflight['ok'])) {
            $parts = [];
            $coverageIssues = (int) ($preflight['counts']['comerciales_sin_cobertura'] ?? 0);
            $integrityIssues = (int) ($preflight['counts']['integridad_bloqueos'] ?? 0);
            if ($coverageIssues > 0) {
                $parts[] = $coverageIssues . ' comerciales sin cobertura en la jerarquia de la liquidacion';
            }
            if ($integrityIssues > 0) {
                $parts[] = $integrityIssues . ' bloqueos de integridad economica';
            }
            $message = 'Recalculo bloqueado: ' . ($parts !== [] ? implode(' · ', $parts) : 'revisa la liquidacion antes de consolidarla otra vez.');
            energia_log_liquidacion_execution($pdo, [
                'liquidacion_id' => $liquidacionId,
                'action_code' => $actionCode,
                'result_status' => 'blocked',
                'actor_user_id' => $actorUserId,
                'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
                'preflight_snapshot' => $preflight,
                'summary_snapshot' => $executionSummary,
                'notes' => trim($message . ($contextNote !== '' ? ' · ' . $contextNote : '')),
            ]);
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => $message, 'estado' => $estado];
        }

        $pdo->commit();
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $liquidacionId,
            'action_code' => $actionCode,
            'result_status' => 'ok',
            'actor_user_id' => $actorUserId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => trim('Liquidacion recalculada conservando estado ' . $estado . '.' . ($contextNote !== '' ? ' · ' . $contextNote : '')),
        ]);
        return [
            'ok' => true,
            'message' => 'Liquidacion recalculada correctamente.',
            'estado' => $estado,
            'counts' => (array) ($rebuild['counts'] ?? []),
            'totals' => (array) ($rebuild['totals'] ?? []),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $liquidacionId,
            'action_code' => $actionCode,
            'result_status' => 'error',
            'actor_user_id' => $actorUserId,
            'logic_version' => energia_liquidacion_logic_version(),
            'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
            'summary_snapshot' => isset($executionSummary) && is_array($executionSummary) ? $executionSummary : [],
            'notes' => trim('No se pudo recalcular la liquidacion: ' . $e->getMessage() . ($contextNote !== '' ? ' · ' . $contextNote : '')),
        ]);
        return ['ok' => false, 'error' => 'No se pudo recalcular la liquidacion.', 'estado' => $estado];
    }
}

function energia_operaciones_snapshot(PDO $pdo, array $filters = []): array
{
    $snapshot = [
        'kpis' => [
            'contratos' => 0,
            'activos' => 0,
            'pendientes' => 0,
            'incidencias' => 0,
            'bajas_mes' => 0,
            'cancelaciones_mes' => 0,
            'pagos_pendientes' => 0,
            'recoveries_pendientes' => 0,
            'recoveries_aplicadas' => 0,
            'desbloqueos_pendientes' => 0,
            'vencimientos_vencidos' => 0,
            'vencimientos_30' => 0,
            'vencimientos_renovados' => 0,
            'renovaciones_pendientes' => 0,
            'ingreso_estimado' => 0.0,
        ],
        'by_state' => [],
        'by_service' => [],
        'gerencias' => [],
        'activity' => [],
        'bajas' => [],
        'recoveries' => [],
        'duplicate_reviews' => [],
        'renewal_alerts' => [],
        'renewal_alert_summary' => [
            'enabled' => false,
            'lead_days' => 30,
            'pending_total' => 0,
            'overdue' => 0,
            'due_within_window' => 0,
            'alert_total' => 0,
        ],
    ];

    try {
        $roleFilters = energia_contract_role_filters($pdo, $filters);
        $accessScope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_operations_access');
        $periodFilters = energia_contract_period_filters($filters, 'c');
        $hasDirectorColumn = (bool) ($roleFilters['has_director_column'] ?? false);
        $hasRecoveryAudit = energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'recovery_status');
        $duplicateReviews = energia_duplicate_reviews_snapshot($pdo, $filters, 6);
        $snapshot['activity'] = energia_recent_activity($pdo, 12, $filters);
        $snapshot['kpis']['desbloqueos_pendientes'] = (int) ($duplicateReviews['pending_count'] ?? 0);
        $renewalSnapshot = energia_vencimientos_snapshot($pdo, $filters + ['scope' => 'todos'], 1, 1000);
        $renewalAlerts = energia_renewal_alert_snapshot($pdo, $filters, null, 8);
        $snapshot['kpis']['vencimientos_vencidos'] = (int) ($renewalSnapshot['summary']['vencidos'] ?? 0);
        $snapshot['kpis']['vencimientos_30'] = (int) ($renewalSnapshot['summary']['vencen_30'] ?? 0);
        $snapshot['kpis']['vencimientos_renovados'] = (int) ($renewalSnapshot['summary']['ya_renovados'] ?? 0);
        $snapshot['kpis']['renovaciones_pendientes'] = (int) ($renewalSnapshot['summary']['pendientes_renovar'] ?? 0);
        $snapshot['duplicate_reviews'] = (array) ($duplicateReviews['items'] ?? []);
        $snapshot['renewal_alerts'] = (array) ($renewalAlerts['rows'] ?? []);
        $snapshot['renewal_alert_summary'] = (array) ($renewalAlerts['summary'] ?? $snapshot['renewal_alert_summary']);
        $where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []), (array) ($periodFilters['where'] ?? []));
        $params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []), (array) ($periodFilters['params'] ?? []));
        $directorUserId = (int) ($filters['director_user_id'] ?? 0);
        $managerUserId = (int) ($filters['manager_user_id'] ?? 0);
        $ownerUserId = (int) ($filters['owner_user_id'] ?? 0);
        $where[] = energia_contract_active_where($pdo, 'c');
        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $rowsStmt = $pdo->prepare("
            SELECT c.id, c.contrato_ref, c.cliente_nombre, c.servicio, c.estado, c.gerencia_id, c.owner_user_id,
                   c.comision_estimada, c.bonus_estimado, c.comision_pagada_comercializadora,
                   c.fecha_alta, c.fecha_activacion, c.fecha_baja, c.fecha_cancelacion,
                   g.nombre AS gerencia_nombre,
                   " . ($hasDirectorColumn ? "du.name" : "NULL") . " AS director_nombre,
                   mu.name AS gerente_nombre
            FROM mod_energia_contratos c
            LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
            " . ($hasDirectorColumn ? "LEFT JOIN users du ON du.id = g.director_user_id" : "") . "
            LEFT JOIN users mu ON mu.id = g.manager_user_id
            {$whereSql}
            ORDER BY c.fecha_ultimo_cambio DESC, c.id DESC
        ");
        $rowsStmt->execute($params);
        $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stateCounts = [];
        $serviceCounts = [];
        $gerenciaMap = [];
        $monthStart = date('Y-m-01');
        foreach ($rows as $row) {
            $snapshot['kpis']['contratos']++;
            $estado = (string) ($row['estado'] ?? '');
            $servicio = (string) ($row['servicio'] ?? 'electricidad');
            $gerenciaId = (int) ($row['gerencia_id'] ?? 0);
            $gerenciaLabel = trim((string) ($row['gerencia_nombre'] ?? '')) ?: 'Sin gerencia';
            $ingreso = (float) ($row['comision_estimada'] ?? 0) + (float) ($row['bonus_estimado'] ?? 0);
            $snapshot['kpis']['ingreso_estimado'] += $ingreso;

            $stateCounts[$estado] = ($stateCounts[$estado] ?? 0) + 1;
            $serviceCounts[$servicio] = ($serviceCounts[$servicio] ?? 0) + 1;

            if (!isset($gerenciaMap[$gerenciaId])) {
                $gerenciaMap[$gerenciaId] = [
                    'id' => $gerenciaId,
                    'nombre' => $gerenciaLabel,
                    'director_nombre' => trim((string) ($row['director_nombre'] ?? '')),
                    'gerente_nombre' => trim((string) ($row['gerente_nombre'] ?? '')),
                    'contratos' => 0,
                    'activos' => 0,
                    'pendientes' => 0,
                    'ingreso' => 0.0,
                ];
            }
            $gerenciaMap[$gerenciaId]['contratos']++;
            $gerenciaMap[$gerenciaId]['ingreso'] += $ingreso;

            if ($estado === 'activo') {
                $snapshot['kpis']['activos']++;
                $gerenciaMap[$gerenciaId]['activos']++;
            }
            if (energia_contract_is_open_pipeline_state($estado)) {
                $snapshot['kpis']['pendientes']++;
                $gerenciaMap[$gerenciaId]['pendientes']++;
            }
            if (energia_contract_is_incident_state($estado)) {
                $snapshot['kpis']['incidencias']++;
            }
            if ((int) ($row['comision_pagada_comercializadora'] ?? 0) !== 1 && $estado === 'activo') {
                $snapshot['kpis']['pagos_pendientes']++;
            }
            $fechaBaja = trim((string) ($row['fecha_baja'] ?? ''));
            $fechaCancelacion = trim((string) ($row['fecha_cancelacion'] ?? ''));
            if ($fechaBaja !== '' && $fechaBaja >= $monthStart) {
                $snapshot['kpis']['bajas_mes']++;
            }
            if ($fechaCancelacion !== '' && $fechaCancelacion >= $monthStart) {
                $snapshot['kpis']['cancelaciones_mes']++;
            }
            if ($fechaBaja !== '' || $fechaCancelacion !== '') {
                $snapshot['bajas'][] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'contrato_ref' => (string) ($row['contrato_ref'] ?? ''),
                    'cliente_nombre' => (string) ($row['cliente_nombre'] ?? ''),
                    'estado' => $estado,
                    'servicio' => $servicio,
                    'gerencia_nombre' => $gerenciaLabel,
                    'fecha_baja' => $fechaBaja,
                    'fecha_cancelacion' => $fechaCancelacion,
                ];
            }
        }

        arsort($stateCounts);
        arsort($serviceCounts);
        usort($snapshot['bajas'], static function (array $a, array $b): int {
            $fa = trim((string) ($a['fecha_baja'] ?: $a['fecha_cancelacion']));
            $fb = trim((string) ($b['fecha_baja'] ?: $b['fecha_cancelacion']));
            return strcmp($fb, $fa);
        });

        $gerencias = array_values($gerenciaMap);
        usort($gerencias, static function (array $a, array $b): int {
            return [$b['contratos'], $b['activos']] <=> [$a['contratos'], $a['activos']];
        });

        $snapshot['by_state'] = $stateCounts;
        $snapshot['by_service'] = $serviceCounts;
        $snapshot['gerencias'] = array_slice($gerencias, 0, 8);
        $snapshot['bajas'] = array_slice($snapshot['bajas'], 0, 10);
        $snapshot['kpis']['ingreso_estimado'] = round((float) $snapshot['kpis']['ingreso_estimado'], 2);

        if ($hasRecoveryAudit) {
            $recoveryWhere = [];
            $recoveryParams = [];
            if ($directorUserId > 0 && $hasDirectorColumn) {
                $recoveryWhere[] = 'i.director_user_id = ?';
                $recoveryParams[] = $directorUserId;
            }
            if ($managerUserId > 0) {
                $recoveryWhere[] = 'i.manager_user_id = ?';
                $recoveryParams[] = $managerUserId;
            }
            if ($ownerUserId > 0) {
                $recoveryWhere[] = 'i.owner_user_id = ?';
                $recoveryParams[] = $ownerUserId;
            }
            $recoveryWhereSql = $recoveryWhere ? (' AND ' . implode(' AND ', $recoveryWhere)) : '';
            $recoveryStmt = $pdo->prepare("
                SELECT i.id, i.contrato_id, i.liquidacion_id, i.recovery_status, i.recovery_notes, i.recovery_resolved_at, i.motivo_ajuste,
                       i.ingreso_bruto, l.periodo, c.contrato_ref, c.cliente_nombre
                FROM mod_energia_liquidacion_items i
                INNER JOIN mod_energia_liquidaciones l ON l.id = i.liquidacion_id
                INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
                WHERE i.tipo_linea = 'recuperacion'
                {$recoveryWhereSql}
                ORDER BY COALESCE(i.recovery_resolved_at, i.created_at) DESC, i.id DESC
                LIMIT 20
            ");
            $recoveryStmt->execute($recoveryParams);
            $recoveryRows = $recoveryStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($recoveryRows as $row) {
                $status = trim((string) ($row['recovery_status'] ?? '')) ?: 'pendiente';
                if ($status === 'pendiente') {
                    $snapshot['kpis']['recoveries_pendientes']++;
                } elseif ($status === 'aplicada') {
                    $snapshot['kpis']['recoveries_aplicadas']++;
                }
            }
            $snapshot['recoveries'] = $recoveryRows;
        }
    } catch (Throwable $e) {
    }

    return $snapshot;
}

function energia_contract_recoveries(PDO $pdo, int $contratoId, int $limit = 10): array
{
    if ($contratoId <= 0 || !energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'recovery_status')) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    try {
        $sql = "
            SELECT i.id, i.liquidacion_id, i.recovery_status, i.recovery_notes, i.recovery_resolved_at, i.motivo_ajuste,
                   i.ingreso_bruto, l.periodo, l.estado AS liquidacion_estado, i.created_at
            FROM mod_energia_liquidacion_items i
            INNER JOIN mod_energia_liquidaciones l ON l.id = i.liquidacion_id
            WHERE i.contrato_id = ? AND i.tipo_linea = 'recuperacion'
            ORDER BY COALESCE(i.recovery_resolved_at, i.created_at) DESC, i.id DESC
            LIMIT {$limit}
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$contratoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function energia_liquidacion_asientos_preview_rows(array $rows): array
{
    $preview = [
        'rows' => [],
        'summary' => [
            'total_debe' => 0.0,
            'total_haber' => 0.0,
            'difference' => 0.0,
            'lines' => 0,
        ],
        'by_account' => [],
    ];

    foreach ($rows as $r) {
        if (!is_array($r)) {
            continue;
        }
        $liquidacionId = (int) ($r['liquidacion_id'] ?? 0);
        $lineId = (int) ($r['id'] ?? 0);
        $periodo = (string) ($r['periodo'] ?? 'periodo');
        $safePeriodo = preg_replace('/[^0-9\-]/', '', $periodo);
        $fecha = $safePeriodo !== '' ? ($safePeriodo . '-01') : null;
        $ref = 'ENE-LIQ-' . $liquidacionId . '-' . $lineId;
        $concepto = ((string) ($r['tipo_linea'] ?? 'comision') === 'recuperacion' ? 'Recuperacion energia ' : 'Liquidacion energia ') . $periodo;
        if ((string) ($r['tipo_linea'] ?? 'comision') === 'recuperacion' && trim((string) ($r['recovery_status'] ?? '')) !== '') {
            $concepto .= ' [' . trim((string) $r['recovery_status']) . ']';
        }
        if (trim((string) ($r['gerente_scope'] ?? '')) !== '') {
            $concepto .= ' {' . trim((string) $r['gerente_scope']) . '}';
        }

        $ingreso = round((float) ($r['ingreso_bruto'] ?? 0), 2);
        $emp = round((float) ($r['importe_empresa'] ?? 0), 2);
        $ger = round((float) ($r['importe_gerencia'] ?? 0), 2);
        $com = round((float) ($r['importe_comercial'] ?? 0), 2);

        $cuentaIngreso = trim((string) ($r['cuenta_ingreso'] ?? '')) ?: '700000';
        $cuentaEmpresa = trim((string) ($r['cuenta_empresa'] ?? '')) ?: '705000';
        $cuentaGerencia = trim((string) ($r['cuenta_gerencia'] ?? '')) ?: '410000';
        $cuentaComercial = trim((string) ($r['cuenta_comercial'] ?? '')) ?: '465000';

        $candidateRows = [
            [
                'fecha' => $fecha,
                'asiento_ref' => $ref,
                'concepto' => $concepto,
                'cuenta' => $cuentaIngreso,
                'debe' => $ingreso,
                'haber' => 0.0,
                'contrato_ref' => (string) ($r['contrato_ref'] ?? ''),
                'cliente' => (string) ($r['cliente_nombre'] ?? ''),
                'servicio' => (string) ($r['servicio'] ?? ''),
                'comercializadora' => (string) ($r['comercializadora_nombre'] ?? ''),
            ],
        ];
        if ($emp > 0) {
            $candidateRows[] = [
                'fecha' => $fecha,
                'asiento_ref' => $ref,
                'concepto' => $concepto,
                'cuenta' => $cuentaEmpresa,
                'debe' => 0.0,
                'haber' => $emp,
                'contrato_ref' => (string) ($r['contrato_ref'] ?? ''),
                'cliente' => (string) ($r['cliente_nombre'] ?? ''),
                'servicio' => (string) ($r['servicio'] ?? ''),
                'comercializadora' => (string) ($r['comercializadora_nombre'] ?? ''),
            ];
        }
        if ($ger > 0) {
            $candidateRows[] = [
                'fecha' => $fecha,
                'asiento_ref' => $ref,
                'concepto' => $concepto,
                'cuenta' => $cuentaGerencia,
                'debe' => 0.0,
                'haber' => $ger,
                'contrato_ref' => (string) ($r['contrato_ref'] ?? ''),
                'cliente' => (string) ($r['cliente_nombre'] ?? ''),
                'servicio' => (string) ($r['servicio'] ?? ''),
                'comercializadora' => (string) ($r['comercializadora_nombre'] ?? ''),
            ];
        }
        if ($com > 0) {
            $candidateRows[] = [
                'fecha' => $fecha,
                'asiento_ref' => $ref,
                'concepto' => $concepto,
                'cuenta' => $cuentaComercial,
                'debe' => 0.0,
                'haber' => $com,
                'contrato_ref' => (string) ($r['contrato_ref'] ?? ''),
                'cliente' => (string) ($r['cliente_nombre'] ?? ''),
                'servicio' => (string) ($r['servicio'] ?? ''),
                'comercializadora' => (string) ($r['comercializadora_nombre'] ?? ''),
            ];
        }

        foreach ($candidateRows as $entry) {
            $preview['rows'][] = $entry;
            $preview['summary']['total_debe'] += (float) ($entry['debe'] ?? 0);
            $preview['summary']['total_haber'] += (float) ($entry['haber'] ?? 0);
            $preview['summary']['lines']++;

            $accountKey = (string) ($entry['cuenta'] ?? '');
            if (!isset($preview['by_account'][$accountKey])) {
                $preview['by_account'][$accountKey] = [
                    'cuenta' => $accountKey,
                    'debe' => 0.0,
                    'haber' => 0.0,
                    'lines' => 0,
                ];
            }
            $preview['by_account'][$accountKey]['debe'] += (float) ($entry['debe'] ?? 0);
            $preview['by_account'][$accountKey]['haber'] += (float) ($entry['haber'] ?? 0);
            $preview['by_account'][$accountKey]['lines']++;
        }
    }

    $preview['summary']['total_debe'] = round((float) $preview['summary']['total_debe'], 2);
    $preview['summary']['total_haber'] = round((float) $preview['summary']['total_haber'], 2);
    $preview['summary']['difference'] = round((float) $preview['summary']['total_debe'] - (float) $preview['summary']['total_haber'], 2);
    $preview['by_account'] = array_values($preview['by_account']);
    usort($preview['by_account'], static function (array $a, array $b): int {
        return [$b['debe'] + $b['haber'], $b['lines']] <=> [$a['debe'] + $a['haber'], $a['lines']];
    });

    return $preview;
}

function energia_liquidacion_integrity_snapshot(array $liquidacion, array $items, array $asientosPreview): array
{
    $snapshot = [
        'header' => [
            'total_bruto' => round((float) ($liquidacion['total_bruto'] ?? 0), 2),
            'total_empresa' => round((float) ($liquidacion['total_empresa'] ?? 0), 2),
            'total_gerencias' => round((float) ($liquidacion['total_gerencias'] ?? 0), 2),
            'total_directores' => round((float) ($liquidacion['total_directores'] ?? 0), 2),
            'total_gerentes' => round((float) ($liquidacion['total_gerentes'] ?? 0), 2),
            'total_venta_propia_gerente' => round((float) ($liquidacion['total_venta_propia_gerente'] ?? 0), 2),
            'total_equipo_gerente' => round((float) ($liquidacion['total_equipo_gerente'] ?? 0), 2),
            'total_comerciales' => round((float) ($liquidacion['total_comerciales'] ?? 0), 2),
            'total_recuperaciones' => round((float) ($liquidacion['total_recuperaciones'] ?? 0), 2),
        ],
        'computed' => [
            'total_bruto' => 0.0,
            'total_empresa' => 0.0,
            'total_gerencias' => 0.0,
            'total_directores' => 0.0,
            'total_gerentes' => 0.0,
            'total_venta_propia_gerente' => 0.0,
            'total_equipo_gerente' => 0.0,
            'total_comerciales' => 0.0,
            'total_recuperaciones' => 0.0,
            'recoveries_pending' => 0,
            'recoveries_applied' => 0,
            'recoveries_condoned' => 0,
            'pending_carrier_payments' => 0,
            'missing_account_assignments' => 0,
            'items' => count($items),
        ],
        'differences' => [],
        'is_consistent' => true,
    ];

    $pendingCarrierContracts = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $snapshot['computed']['total_bruto'] += (float) ($item['ingreso_bruto'] ?? 0);
        $snapshot['computed']['total_empresa'] += (float) ($item['importe_empresa'] ?? 0);
        $snapshot['computed']['total_gerencias'] += (float) ($item['importe_gerencia'] ?? 0);
        $snapshot['computed']['total_directores'] += (float) ($item['importe_director'] ?? 0);
        $snapshot['computed']['total_gerentes'] += (float) ($item['importe_gerente'] ?? 0);
        $snapshot['computed']['total_venta_propia_gerente'] += (float) ($item['importe_gerente_venta_propia'] ?? 0);
        $snapshot['computed']['total_equipo_gerente'] += (float) ($item['importe_gerente_equipo'] ?? 0);
        $snapshot['computed']['total_comerciales'] += (float) ($item['importe_comercial'] ?? 0);
        if ((string) ($item['tipo_linea'] ?? 'comision') === 'recuperacion') {
            $snapshot['computed']['total_recuperaciones'] += abs((float) ($item['ingreso_bruto'] ?? 0));
            $status = trim((string) ($item['recovery_status'] ?? '')) ?: 'pendiente';
            if ($status === 'aplicada') {
                $snapshot['computed']['recoveries_applied']++;
            } elseif ($status === 'condonada') {
                $snapshot['computed']['recoveries_condoned']++;
            } else {
                $snapshot['computed']['recoveries_pending']++;
            }
        }
        if ((int) ($item['comision_pagada_comercializadora'] ?? 0) !== 1) {
            $pendingCarrierContracts[(int) ($item['contrato_id'] ?? 0)] = true;
        }
        foreach (['cuenta_ingreso', 'cuenta_empresa', 'cuenta_gerencia', 'cuenta_comercial'] as $field) {
            if (trim((string) ($item[$field] ?? '')) === '') {
                $snapshot['computed']['missing_account_assignments']++;
            }
        }
    }
    $snapshot['computed']['pending_carrier_payments'] = count($pendingCarrierContracts);
    foreach ($snapshot['computed'] as $key => $value) {
        if (is_float($value)) {
            $snapshot['computed'][$key] = round($value, 2);
        }
    }

    foreach (['total_bruto', 'total_empresa', 'total_gerencias', 'total_directores', 'total_gerentes', 'total_venta_propia_gerente', 'total_equipo_gerente', 'total_comerciales', 'total_recuperaciones'] as $key) {
        $delta = round((float) ($snapshot['header'][$key] ?? 0) - (float) ($snapshot['computed'][$key] ?? 0), 2);
        $snapshot['differences'][$key] = $delta;
        if (abs($delta) > 0.009) {
            $snapshot['is_consistent'] = false;
        }
    }

    $asientoDifference = round((float) ($asientosPreview['summary']['difference'] ?? 0), 2);
    $snapshot['differences']['asiento_difference'] = $asientoDifference;
    if (abs($asientoDifference) > 0.009) {
        $snapshot['is_consistent'] = false;
    }

    return $snapshot;
}

function energia_liquidacion_detail_snapshot(array $items): array
{
    $snapshot = [
        'summary' => [
            'comision' => ['count' => 0, 'bruto' => 0.0],
            'recuperacion' => ['count' => 0, 'bruto' => 0.0],
        ],
        'by_owner' => [],
        'by_carrier' => [],
        'manager_buckets' => [
            'venta_propia' => ['count' => 0, 'importe' => 0.0],
            'equipo' => ['count' => 0, 'importe' => 0.0],
        ],
    ];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $type = (string) ($item['tipo_linea'] ?? 'comision');
        if (!isset($snapshot['summary'][$type])) {
            $snapshot['summary'][$type] = ['count' => 0, 'bruto' => 0.0];
        }
        $snapshot['summary'][$type]['count']++;
        $snapshot['summary'][$type]['bruto'] += (float) ($item['ingreso_bruto'] ?? 0);

        $ownerKey = trim((string) ($item['owner_nombre'] ?? '')) ?: 'Sin comercial';
        if (!isset($snapshot['by_owner'][$ownerKey])) {
            $snapshot['by_owner'][$ownerKey] = [
                'owner' => $ownerKey,
                'lineas' => 0,
                'comisiones' => 0,
                'recoveries' => 0,
                'recovery_pendientes' => 0,
                'recovery_aplicadas' => 0,
                'recovery_condonadas' => 0,
                'bruto_comisiones' => 0.0,
                'bruto_recoveries' => 0.0,
                'neto' => 0.0,
                'empresa' => 0.0,
                'director' => 0.0,
                'gerente' => 0.0,
                'gerente_venta_propia' => 0.0,
                'gerente_equipo' => 0.0,
                'comercial' => 0.0,
            ];
        }

        $snapshot['by_owner'][$ownerKey]['lineas']++;
        $snapshot['by_owner'][$ownerKey]['neto'] += (float) ($item['ingreso_bruto'] ?? 0);
        if ($type === 'recuperacion') {
            $snapshot['by_owner'][$ownerKey]['recoveries']++;
            $snapshot['by_owner'][$ownerKey]['bruto_recoveries'] += abs((float) ($item['ingreso_bruto'] ?? 0));
            $recoveryStatus = trim((string) ($item['recovery_status'] ?? '')) ?: 'pendiente';
            if ($recoveryStatus === 'aplicada') {
                $snapshot['by_owner'][$ownerKey]['recovery_aplicadas']++;
            } elseif ($recoveryStatus === 'condonada') {
                $snapshot['by_owner'][$ownerKey]['recovery_condonadas']++;
            } else {
                $snapshot['by_owner'][$ownerKey]['recovery_pendientes']++;
            }
        } else {
            $snapshot['by_owner'][$ownerKey]['comisiones']++;
            $snapshot['by_owner'][$ownerKey]['bruto_comisiones'] += (float) ($item['ingreso_bruto'] ?? 0);
        }
        $snapshot['by_owner'][$ownerKey]['empresa'] += (float) ($item['importe_empresa'] ?? 0);
        $snapshot['by_owner'][$ownerKey]['director'] += (float) ($item['importe_director'] ?? 0);
        $snapshot['by_owner'][$ownerKey]['gerente'] += (float) ($item['importe_gerente'] ?? 0);
        $snapshot['by_owner'][$ownerKey]['gerente_venta_propia'] += (float) ($item['importe_gerente_venta_propia'] ?? 0);
        $snapshot['by_owner'][$ownerKey]['gerente_equipo'] += (float) ($item['importe_gerente_equipo'] ?? 0);
        $snapshot['by_owner'][$ownerKey]['comercial'] += (float) ($item['importe_comercial'] ?? 0);

        $managerScope = (string) ($item['gerente_scope'] ?? '');
        if (isset($snapshot['manager_buckets'][$managerScope])) {
            $snapshot['manager_buckets'][$managerScope]['count']++;
            $snapshot['manager_buckets'][$managerScope]['importe'] += (float) ($item['importe_gerente'] ?? 0);
        }

        $carrierKey = trim((string) ($item['comercializadora_nombre'] ?? '')) ?: 'Sin comercializadora';
        if (!isset($snapshot['by_carrier'][$carrierKey])) {
            $snapshot['by_carrier'][$carrierKey] = [
                'carrier_id' => (int) ($item['comercializadora_id'] ?? 0),
                'nombre' => $carrierKey,
                'lineas' => 0,
                'contratos' => [],
                'neto' => 0.0,
                'empresa' => 0.0,
                'gerencia' => 0.0,
                'comercial' => 0.0,
                'recoveries' => 0,
                'pending_payment_contracts' => [],
                'missing_accounts' => [],
            ];
        }
        $snapshot['by_carrier'][$carrierKey]['lineas']++;
        $snapshot['by_carrier'][$carrierKey]['contratos'][(int) ($item['contrato_id'] ?? 0)] = true;
        $snapshot['by_carrier'][$carrierKey]['neto'] += (float) ($item['ingreso_bruto'] ?? 0);
        $snapshot['by_carrier'][$carrierKey]['empresa'] += (float) ($item['importe_empresa'] ?? 0);
        $snapshot['by_carrier'][$carrierKey]['gerencia'] += (float) ($item['importe_gerencia'] ?? 0);
        $snapshot['by_carrier'][$carrierKey]['comercial'] += (float) ($item['importe_comercial'] ?? 0);
        if ($type === 'recuperacion') {
            $snapshot['by_carrier'][$carrierKey]['recoveries']++;
        }
        if ((int) ($item['comision_pagada_comercializadora'] ?? 0) !== 1) {
            $snapshot['by_carrier'][$carrierKey]['pending_payment_contracts'][(int) ($item['contrato_id'] ?? 0)] = true;
        }
        foreach ([
            'cuenta_ingreso' => 'ingreso',
            'cuenta_empresa' => 'empresa',
            'cuenta_gerencia' => 'gerencia',
            'cuenta_comercial' => 'comercial',
        ] as $accountField => $accountLabel) {
            if (trim((string) ($item[$accountField] ?? '')) === '') {
                $snapshot['by_carrier'][$carrierKey]['missing_accounts'][$accountLabel] = true;
            }
        }
    }

    foreach ($snapshot['summary'] as &$summaryRow) {
        $summaryRow['bruto'] = round((float) ($summaryRow['bruto'] ?? 0), 2);
    }
    unset($summaryRow);

    foreach ($snapshot['manager_buckets'] as &$managerBucket) {
        $managerBucket['importe'] = round((float) ($managerBucket['importe'] ?? 0), 2);
    }
    unset($managerBucket);

    foreach ($snapshot['by_owner'] as &$ownerRow) {
        $ownerRow['neto'] = round((float) ($ownerRow['neto'] ?? 0), 2);
        $ownerRow['empresa'] = round((float) ($ownerRow['empresa'] ?? 0), 2);
        $ownerRow['director'] = round((float) ($ownerRow['director'] ?? 0), 2);
        $ownerRow['gerente'] = round((float) ($ownerRow['gerente'] ?? 0), 2);
        $ownerRow['gerente_venta_propia'] = round((float) ($ownerRow['gerente_venta_propia'] ?? 0), 2);
        $ownerRow['gerente_equipo'] = round((float) ($ownerRow['gerente_equipo'] ?? 0), 2);
        $ownerRow['comercial'] = round((float) ($ownerRow['comercial'] ?? 0), 2);
        $ownerRow['bruto_comisiones'] = round((float) ($ownerRow['bruto_comisiones'] ?? 0), 2);
        $ownerRow['bruto_recoveries'] = round((float) ($ownerRow['bruto_recoveries'] ?? 0), 2);
    }
    unset($ownerRow);
    uasort($snapshot['by_owner'], static function (array $a, array $b): int {
        return [$b['comercial'], $b['neto'], $b['lineas']] <=> [$a['comercial'], $a['neto'], $a['lineas']];
    });

    foreach ($snapshot['by_carrier'] as &$carrierRow) {
        $carrierRow['contracts_count'] = count((array) ($carrierRow['contratos'] ?? []));
        $carrierRow['pending_payment_count'] = count((array) ($carrierRow['pending_payment_contracts'] ?? []));
        $carrierRow['missing_accounts_count'] = count((array) ($carrierRow['missing_accounts'] ?? []));
        $carrierRow['missing_accounts_list'] = implode(', ', array_keys((array) ($carrierRow['missing_accounts'] ?? [])));
        $carrierRow['neto'] = round((float) ($carrierRow['neto'] ?? 0), 2);
        $carrierRow['empresa'] = round((float) ($carrierRow['empresa'] ?? 0), 2);
        $carrierRow['gerencia'] = round((float) ($carrierRow['gerencia'] ?? 0), 2);
        $carrierRow['comercial'] = round((float) ($carrierRow['comercial'] ?? 0), 2);
    }
    unset($carrierRow);
    uasort($snapshot['by_carrier'], static function (array $a, array $b): int {
        return [$b['neto'], $b['contracts_count'], $b['lineas']] <=> [$a['neto'], $a['contracts_count'], $a['lineas']];
    });

    return $snapshot;
}

function energia_liquidacion_reviews(PDO $pdo, int $liquidacionId, int $limit = 12): array
{
    if ($liquidacionId <= 0 || !energia_db_has_tables($pdo) || !energia_table_exists($pdo, 'mod_energia_liquidacion_revisiones')) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    try {
        $sql = "
            SELECT r.id, r.liquidacion_id, r.notes, r.preflight_snapshot_json,
                   " . (energia_table_has_column($pdo, 'mod_energia_liquidacion_revisiones', 'summary_snapshot_json') ? 'r.summary_snapshot_json,' : "NULL AS summary_snapshot_json,") . "
                   r.actor_user_id, r.created_at, u.name AS actor_name
            FROM mod_energia_liquidacion_revisiones r
            LEFT JOIN users u ON u.id = r.actor_user_id
            WHERE r.liquidacion_id = ?
            ORDER BY r.created_at DESC, r.id DESC
            LIMIT {$limit}
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$liquidacionId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $snapshot = [];
            $summarySnapshot = [];
            $raw = trim((string) ($row['preflight_snapshot_json'] ?? ''));
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $snapshot = $decoded;
                }
            }
            $rawSummary = trim((string) ($row['summary_snapshot_json'] ?? ''));
            if ($rawSummary !== '') {
                $decoded = json_decode($rawSummary, true);
                if (is_array($decoded)) {
                    $summarySnapshot = $decoded;
                }
            }
            $row['preflight_snapshot'] = $snapshot;
            $row['summary_snapshot'] = $summarySnapshot;
        }
        unset($row);
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function energia_liquidacion_historical_assist(PDO $pdo, array $header, array $detailSnapshot = [], array $asientosPreview = []): array
{
    $result = [
        'previous_period' => '',
        'previous_liquidacion_id' => 0,
        'top_owner' => [],
        'top_carrier' => [],
        'top_account' => [],
    ];
    $currentPeriodo = trim((string) ($header['periodo'] ?? ''));
    if ($currentPeriodo === '' || !preg_match('/^\d{4}-\d{2}$/', $currentPeriodo) || !energia_db_has_tables($pdo)) {
        return $result;
    }

    $previous = energia_last_closed_liquidacion_snapshot($pdo, $currentPeriodo, []);
    $previousId = (int) ($previous['liquidacion_id'] ?? 0);
    if (empty($previous['found']) || $previousId <= 0) {
        return $result;
    }
    $result['previous_period'] = (string) ($previous['periodo'] ?? '');
    $result['previous_liquidacion_id'] = $previousId;

    try {
        $stmt = $pdo->prepare("
            SELECT i.*, c.contrato_ref, c.cliente_nombre, c.servicio, c.comision_pagada_comercializadora, c.fecha_pago_comercializadora,
                   g.nombre AS gerencia_nombre, co.id AS comercializadora_id, co.nombre AS comercializadora_nombre,
                   co.cuenta_ingreso, co.cuenta_empresa, co.cuenta_gerencia, co.cuenta_comercial,
                   ou.name AS owner_nombre, du.name AS director_nombre, mu.name AS gerente_nombre
            FROM mod_energia_liquidacion_items i
            INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
            LEFT JOIN mod_energia_gerencias g ON g.id = i.gerencia_id
            LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
            LEFT JOIN users ou ON ou.id = i.owner_user_id
            LEFT JOIN users du ON du.id = i.director_user_id
            LEFT JOIN users mu ON mu.id = i.manager_user_id
            WHERE i.liquidacion_id = ?
            ORDER BY CASE WHEN i.tipo_linea = 'recuperacion' THEN 1 ELSE 0 END ASC, i.id ASC
        ");
        $stmt->execute([$previousId]);
        $previousItems = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($previousItems === []) {
            return $result;
        }
        $previousDetail = energia_liquidacion_detail_snapshot($previousItems);
        $previousAsientos = energia_liquidacion_asientos_preview_rows($previousItems);

        $currentOwnerMap = [];
        foreach ((array) ($detailSnapshot['by_owner'] ?? []) as $row) {
            $key = trim((string) ($row['owner'] ?? ''));
            if ($key !== '') {
                $currentOwnerMap[$key] = $row;
            }
        }
        $previousOwnerMap = [];
        foreach ((array) ($previousDetail['by_owner'] ?? []) as $row) {
            $key = trim((string) ($row['owner'] ?? ''));
            if ($key !== '') {
                $previousOwnerMap[$key] = $row;
            }
        }
        $ownerRows = [];
        foreach (array_values(array_unique(array_merge(array_keys($currentOwnerMap), array_keys($previousOwnerMap)))) as $name) {
            $current = (array) ($currentOwnerMap[$name] ?? []);
            $past = (array) ($previousOwnerMap[$name] ?? []);
            $ownerRows[] = [
                'owner' => $name,
                'delta_comercial' => round((float) ($current['comercial'] ?? 0) - (float) ($past['comercial'] ?? 0), 2),
                'delta_neto' => round((float) ($current['neto'] ?? 0) - (float) ($past['neto'] ?? 0), 2),
                'delta_recoveries' => (int) ($current['recoveries'] ?? 0) - (int) ($past['recoveries'] ?? 0),
            ];
        }
        usort($ownerRows, static function (array $a, array $b): int {
            return [abs((float) ($b['delta_comercial'] ?? 0)), abs((float) ($b['delta_neto'] ?? 0))]
                <=> [abs((float) ($a['delta_comercial'] ?? 0)), abs((float) ($a['delta_neto'] ?? 0))];
        });
        $result['top_owner'] = (array) ($ownerRows[0] ?? []);

        $currentCarrierMap = [];
        foreach ((array) ($detailSnapshot['by_carrier'] ?? []) as $row) {
            $key = trim((string) ($row['nombre'] ?? ''));
            if ($key !== '') {
                $currentCarrierMap[$key] = $row;
            }
        }
        $previousCarrierMap = [];
        foreach ((array) ($previousDetail['by_carrier'] ?? []) as $row) {
            $key = trim((string) ($row['nombre'] ?? ''));
            if ($key !== '') {
                $previousCarrierMap[$key] = $row;
            }
        }
        $carrierRows = [];
        foreach (array_values(array_unique(array_merge(array_keys($currentCarrierMap), array_keys($previousCarrierMap)))) as $name) {
            $current = (array) ($currentCarrierMap[$name] ?? []);
            $past = (array) ($previousCarrierMap[$name] ?? []);
            $carrierRows[] = [
                'nombre' => $name,
                'delta_neto' => round((float) ($current['neto'] ?? 0) - (float) ($past['neto'] ?? 0), 2),
                'delta_contracts' => (int) ($current['contracts_count'] ?? 0) - (int) ($past['contracts_count'] ?? 0),
                'delta_recoveries' => (int) ($current['recoveries'] ?? 0) - (int) ($past['recoveries'] ?? 0),
                'delta_pending_payments' => (int) ($current['pending_payment_count'] ?? 0) - (int) ($past['pending_payment_count'] ?? 0),
            ];
        }
        usort($carrierRows, static function (array $a, array $b): int {
            return [abs((float) ($b['delta_neto'] ?? 0)), abs((int) ($b['delta_pending_payments'] ?? 0))]
                <=> [abs((float) ($a['delta_neto'] ?? 0)), abs((int) ($a['delta_pending_payments'] ?? 0))];
        });
        $result['top_carrier'] = (array) ($carrierRows[0] ?? []);

        $currentAccountMap = [];
        foreach ((array) ($asientosPreview['by_account'] ?? []) as $row) {
            $key = trim((string) ($row['cuenta'] ?? ''));
            if ($key !== '') {
                $currentAccountMap[$key] = $row;
            }
        }
        $previousAccountMap = [];
        foreach ((array) ($previousAsientos['by_account'] ?? []) as $row) {
            $key = trim((string) ($row['cuenta'] ?? ''));
            if ($key !== '') {
                $previousAccountMap[$key] = $row;
            }
        }
        $accountRows = [];
        foreach (array_values(array_unique(array_merge(array_keys($currentAccountMap), array_keys($previousAccountMap)))) as $name) {
            $current = (array) ($currentAccountMap[$name] ?? []);
            $past = (array) ($previousAccountMap[$name] ?? []);
            $currentBalance = round((float) ($current['debe'] ?? 0) - (float) ($current['haber'] ?? 0), 2);
            $pastBalance = round((float) ($past['debe'] ?? 0) - (float) ($past['haber'] ?? 0), 2);
            $accountRows[] = [
                'cuenta' => $name,
                'delta_balance' => round($currentBalance - $pastBalance, 2),
                'delta_lines' => (int) ($current['lines'] ?? 0) - (int) ($past['lines'] ?? 0),
            ];
        }
        usort($accountRows, static function (array $a, array $b): int {
            return [abs((float) ($b['delta_balance'] ?? 0)), abs((int) ($b['delta_lines'] ?? 0))]
                <=> [abs((float) ($a['delta_balance'] ?? 0)), abs((int) ($a['delta_lines'] ?? 0))];
        });
        $result['top_account'] = (array) ($accountRows[0] ?? []);
    } catch (Throwable $e) {
        return $result;
    }

    return $result;
}

function energia_liquidacion_execution_summary(array $preflight, array $detailSnapshot = [], array $integrity = [], array $asientosPreview = [], array $historical = [], array $issueResolutionSummary = []): array
{
    return [
        'counts' => (array) ($preflight['counts'] ?? []),
        'detail_summary' => (array) ($detailSnapshot['summary'] ?? []),
        'integrity' => [
            'header' => (array) ($integrity['header'] ?? []),
            'computed' => (array) ($integrity['computed'] ?? []),
            'differences' => (array) ($integrity['differences'] ?? []),
        ],
        'asientos' => [
            'summary' => (array) ($asientosPreview['summary'] ?? []),
            'by_account' => array_slice(array_values((array) ($asientosPreview['by_account'] ?? [])), 0, 12),
        ],
        'historical' => (array) $historical,
        'issue_resolution_summary' => (array) $issueResolutionSummary,
    ];
}

function energia_liquidacion_runtime_snapshot(PDO $pdo, int $liquidacionId, ?array $header = null): array
{
    if ($liquidacionId <= 0 || !energia_db_has_tables($pdo)) {
        return [
            'header' => [],
            'items' => [],
            'preflight' => [],
            'asientos_preview' => [],
            'detail_snapshot' => [],
            'integrity' => [],
            'execution_summary' => [],
        ];
    }
    $liq = is_array($header) ? $header : [];
    if ($liq === []) {
        $liqStmt = $pdo->prepare('SELECT * FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
        $liqStmt->execute([$liquidacionId]);
        $liq = $liqStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    $itemsStmt = $pdo->prepare('SELECT * FROM mod_energia_liquidacion_items WHERE liquidacion_id = ? ORDER BY id ASC');
    $itemsStmt->execute([$liquidacionId]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $preflight = energia_liquidacion_preflight($pdo, $liquidacionId);
    $asientosPreview = energia_liquidacion_asientos_preview_rows($items);
    $detailSnapshot = energia_liquidacion_detail_snapshot($items);
    $integrity = energia_liquidacion_integrity_snapshot($liq, $items, $asientosPreview);
    $historical = energia_liquidacion_historical_assist($pdo, $liq, $detailSnapshot, $asientosPreview);
    $issueResolutions = energia_liquidacion_issue_resolutions($pdo, $liquidacionId);
    $pendingRecoveryItems = array_values(array_filter($items, static function (array $item): bool {
        return (string) ($item['tipo_linea'] ?? 'comision') === 'recuperacion'
            && (trim((string) ($item['recovery_status'] ?? '')) === '' || trim((string) ($item['recovery_status'] ?? '')) === 'pendiente');
    }));
    $imbalancedAccounts = array_values(array_filter((array) ($asientosPreview['by_account'] ?? []), static function (array $row): bool {
        return abs((float) (($row['debe'] ?? 0) - ($row['haber'] ?? 0))) > 0.009;
    }));
    $issueResolutionSummary = energia_liquidacion_issue_resolution_summary($issueResolutions, [
        'by_carrier' => (array) ($detailSnapshot['by_carrier'] ?? []),
        'pending_recovery_items' => $pendingRecoveryItems,
        'can_manage_carriers' => false,
        'imbalanced_accounts' => $imbalancedAccounts,
        'top_owner_drift' => (array) ($historical['top_owner'] ?? []),
        'top_carrier_drift' => (array) ($historical['top_carrier'] ?? []),
        'top_account_drift' => (array) ($historical['top_account'] ?? []),
    ]);

    return [
        'header' => $liq,
        'items' => $items,
        'preflight' => $preflight,
        'asientos_preview' => $asientosPreview,
        'detail_snapshot' => $detailSnapshot,
        'integrity' => $integrity,
        'execution_summary' => energia_liquidacion_execution_summary($preflight, $detailSnapshot, $integrity, $asientosPreview, $historical, $issueResolutionSummary),
    ];
}

function energia_log_liquidacion_execution(PDO $pdo, array $payload): bool
{
    if (!energia_db_has_tables($pdo) || !energia_table_exists($pdo, 'mod_energia_liquidacion_ejecuciones')) {
        return false;
    }
    $liquidacionId = (int) ($payload['liquidacion_id'] ?? 0);
    if ($liquidacionId <= 0) {
        return false;
    }
    $actionCode = trim((string) ($payload['action_code'] ?? ''));
    if ($actionCode === '') {
        $actionCode = 'close_liquidacion';
    }
    $resultStatus = trim((string) ($payload['result_status'] ?? 'ok'));
    if (!in_array($resultStatus, ['ok', 'blocked', 'error'], true)) {
        $resultStatus = 'error';
    }
    $logicVersion = trim((string) ($payload['logic_version'] ?? ''));
    if ($logicVersion === '') {
        $logicVersion = energia_liquidacion_logic_version();
    }
    $preflight = (array) ($payload['preflight_snapshot'] ?? []);
    $summary = (array) ($payload['summary_snapshot'] ?? []);
    $notes = trim((string) ($payload['notes'] ?? ''));
    $actorUserId = isset($payload['actor_user_id']) && (int) $payload['actor_user_id'] > 0 ? (int) $payload['actor_user_id'] : null;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO mod_energia_liquidacion_ejecuciones (
                liquidacion_id,
                action_code,
                result_status,
                actor_user_id,
                logic_version,
                preflight_ok,
                preflight_snapshot_json,
                summary_snapshot_json,
                notes,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
        ");
        return $stmt->execute([
            $liquidacionId,
            $actionCode,
            $resultStatus,
            $actorUserId,
            $logicVersion,
            !empty($preflight['ok']) ? 1 : 0,
            $preflight !== [] ? json_encode($preflight, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $summary !== [] ? json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $notes !== '' ? $notes : null,
        ]);
    } catch (Throwable $e) {
        return false;
    }
}

function energia_liquidacion_executions(PDO $pdo, int $liquidacionId, int $limit = 12): array
{
    if ($liquidacionId <= 0 || !energia_db_has_tables($pdo) || !energia_table_exists($pdo, 'mod_energia_liquidacion_ejecuciones')) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    try {
        $sql = "
            SELECT e.id, e.liquidacion_id, e.action_code, e.result_status, e.actor_user_id, e.logic_version, e.preflight_ok,
                   e.preflight_snapshot_json, e.summary_snapshot_json, e.notes, e.created_at, u.name AS actor_name
            FROM mod_energia_liquidacion_ejecuciones e
            LEFT JOIN users u ON u.id = e.actor_user_id
            WHERE e.liquidacion_id = ?
            ORDER BY e.created_at DESC, e.id DESC
            LIMIT {$limit}
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$liquidacionId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $preflightSnapshot = [];
            $summarySnapshot = [];
            $rawPreflight = trim((string) ($row['preflight_snapshot_json'] ?? ''));
            if ($rawPreflight !== '') {
                $decoded = json_decode($rawPreflight, true);
                if (is_array($decoded)) {
                    $preflightSnapshot = $decoded;
                }
            }
            $rawSummary = trim((string) ($row['summary_snapshot_json'] ?? ''));
            if ($rawSummary !== '') {
                $decoded = json_decode($rawSummary, true);
                if (is_array($decoded)) {
                    $summarySnapshot = $decoded;
                }
            }
            $row['preflight_snapshot'] = $preflightSnapshot;
            $row['summary_snapshot'] = $summarySnapshot;
        }
        unset($row);
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function energia_liquidacion_issue_resolutions(PDO $pdo, int $liquidacionId): array
{
    if ($liquidacionId <= 0 || !energia_db_has_tables($pdo) || !energia_table_exists($pdo, 'mod_energia_liquidacion_issue_resolutions')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare("
            SELECT r.id, r.liquidacion_id, r.issue_code, r.issue_scope, r.issue_label, r.status, r.notes, r.resolved_by, r.resolved_at, r.updated_at,
                   u.name AS resolved_by_name
            FROM mod_energia_liquidacion_issue_resolutions r
            LEFT JOIN users u ON u.id = r.resolved_by
            WHERE r.liquidacion_id = ?
            ORDER BY r.issue_scope ASC, r.issue_code ASC
        ");
        $stmt->execute([$liquidacionId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $map = [];
        foreach ($rows as $row) {
            $map[(string) ($row['issue_code'] ?? '')] = $row;
        }
        return $map;
    } catch (Throwable $e) {
        return [];
    }
}

function energia_liquidacion_issue_context_from_focus(string $focusType, string $focusValue = '', string $focusAux = '', bool $usePrevious = false, ?callable $currentUrlBuilder = null, ?callable $previousUrlBuilder = null): array
{
    $focusType = trim($focusType);
    $focusValue = trim($focusValue);
    $focusAux = trim($focusAux);
    $lineUrlBuilder = $usePrevious ? $previousUrlBuilder : $currentUrlBuilder;
    if ($focusType === 'carrier' && $focusValue !== '' && is_callable($lineUrlBuilder)) {
        $url = (string) $lineUrlBuilder(['line_carrier' => $focusValue, 'line_page' => 1]);
        return $url !== '' ? ['url' => $url, 'label' => $usePrevious ? 'Abrir anterior' : 'Abrir carrier'] : [];
    }
    if ($focusType === 'carrier_pending' && (int) $focusValue > 0) {
        return [
            'url' => 'router.php?view=energia_contratos&modo=lista&carrier_payment_pending=1&carrier_id=' . (int) $focusValue,
            'label' => 'Pendientes carrier',
        ];
    }
    if ($focusType === 'owner_recoveries' && $focusValue !== '' && is_callable($lineUrlBuilder)) {
        $url = (string) $lineUrlBuilder(['line_owner' => $focusValue, 'line_type' => 'recuperacion', 'line_page' => 1]);
        return $url !== '' ? ['url' => $url, 'label' => $usePrevious ? 'Recoveries anterior' : 'Recoveries actual'] : [];
    }
    if ($focusType === 'account' && $focusValue !== '' && is_callable($lineUrlBuilder)) {
        $url = (string) $lineUrlBuilder(['account_focus' => $focusValue, 'line_page' => 1]);
        return $url !== '' ? ['url' => $url, 'label' => $usePrevious ? 'Abrir anterior' : 'Enfocar cuenta'] : [];
    }
    if ($focusType === 'contract' && (int) $focusValue > 0) {
        return [
            'url' => 'router.php?view=energia_contrato_form&id=' . (int) $focusValue,
            'label' => 'Abrir contrato',
        ];
    }
    if ($focusType === 'recoveries' && is_callable($lineUrlBuilder)) {
        $url = (string) $lineUrlBuilder(['line_type' => 'recuperacion', 'line_page' => 1]);
        return $url !== '' ? ['url' => $url, 'label' => 'Abrir recoveries'] : [];
    }
    if ($focusType === 'carriers_catalog') {
        return [
            'url' => 'router.php?view=energia_comercializadoras',
            'label' => 'Abrir comercializadoras',
        ];
    }

    return [];
}

function energia_liquidacion_issue_history_context(string $issueCode, array $context = []): array
{
    $byCarrier = (array) ($context['by_carrier'] ?? []);
    $pendingRecoveryItems = array_values((array) ($context['pending_recovery_items'] ?? []));
    $canManageCarriers = !empty($context['can_manage_carriers']);
    $imbalancedAccounts = array_values((array) ($context['imbalanced_accounts'] ?? []));
    $topOwnerDrift = (array) ($context['top_owner_drift'] ?? []);
    $topCarrierDrift = (array) ($context['top_carrier_drift'] ?? []);
    $topAccountDrift = (array) ($context['top_account_drift'] ?? []);
    $currentUrlBuilder = isset($context['current_url_builder']) && is_callable($context['current_url_builder']) ? $context['current_url_builder'] : null;
    $previousUrlBuilder = isset($context['previous_url_builder']) && is_callable($context['previous_url_builder']) ? $context['previous_url_builder'] : null;

    if ($issueCode === 'missing_account_assignments') {
        if (trim((string) ($topCarrierDrift['nombre'] ?? '')) !== '') {
            $result = [
                'focus_type' => 'carrier',
                'focus_value' => (string) ($topCarrierDrift['nombre'] ?? ''),
            ] + energia_liquidacion_issue_context_from_focus('carrier', (string) ($topCarrierDrift['nombre'] ?? ''), '', false, $currentUrlBuilder, $previousUrlBuilder);
            $previous = energia_liquidacion_issue_context_from_focus('carrier', (string) ($topCarrierDrift['nombre'] ?? ''), '', true, $currentUrlBuilder, $previousUrlBuilder);
            if ($previous !== []) {
                $result['previous_url'] = (string) ($previous['url'] ?? '');
                $result['previous_label'] = (string) ($previous['label'] ?? 'Abrir anterior');
                $result['previous_focus_type'] = 'carrier';
                $result['previous_focus_value'] = (string) ($topCarrierDrift['nombre'] ?? '');
            }
            return $result;
        }
        foreach ($byCarrier as $carrierRow) {
            if ((int) ($carrierRow['missing_accounts_count'] ?? 0) > 0 && trim((string) ($carrierRow['nombre'] ?? '')) !== '') {
                return [
                    'focus_type' => 'carrier',
                    'focus_value' => (string) ($carrierRow['nombre'] ?? ''),
                ] + energia_liquidacion_issue_context_from_focus('carrier', (string) ($carrierRow['nombre'] ?? ''), '', false, $currentUrlBuilder, $previousUrlBuilder);
            }
        }
        if ($canManageCarriers) {
            return [
                'focus_type' => 'carriers_catalog',
            ] + energia_liquidacion_issue_context_from_focus('carriers_catalog', '', '', false, $currentUrlBuilder, $previousUrlBuilder);
        }
    } elseif ($issueCode === 'pending_carrier_payments') {
        if ((int) ($topCarrierDrift['carrier_id'] ?? 0) > 0) {
            return [
                'focus_type' => 'carrier_pending',
                'focus_value' => (string) ((int) ($topCarrierDrift['carrier_id'] ?? 0)),
                'focus_aux' => (string) ($topCarrierDrift['nombre'] ?? ''),
            ] + energia_liquidacion_issue_context_from_focus('carrier_pending', (string) ((int) ($topCarrierDrift['carrier_id'] ?? 0)), (string) ($topCarrierDrift['nombre'] ?? ''), false, $currentUrlBuilder, $previousUrlBuilder);
        }
        foreach ($byCarrier as $carrierRow) {
            if ((int) ($carrierRow['pending_payment_count'] ?? 0) > 0 && (int) ($carrierRow['carrier_id'] ?? 0) > 0) {
                return [
                    'focus_type' => 'carrier_pending',
                    'focus_value' => (string) ((int) ($carrierRow['carrier_id'] ?? 0)),
                    'focus_aux' => (string) ($carrierRow['nombre'] ?? ''),
                ] + energia_liquidacion_issue_context_from_focus('carrier_pending', (string) ((int) ($carrierRow['carrier_id'] ?? 0)), (string) ($carrierRow['nombre'] ?? ''), false, $currentUrlBuilder, $previousUrlBuilder);
            }
        }
        if (trim((string) ($topCarrierDrift['nombre'] ?? '')) !== '') {
            return [
                'focus_type' => 'carrier',
                'focus_value' => (string) ($topCarrierDrift['nombre'] ?? ''),
            ] + energia_liquidacion_issue_context_from_focus('carrier', (string) ($topCarrierDrift['nombre'] ?? ''), '', false, $currentUrlBuilder, $previousUrlBuilder);
        }
    } elseif ($issueCode === 'recoveries_pending') {
        if (trim((string) ($topOwnerDrift['owner'] ?? '')) !== '') {
            $result = [
                'focus_type' => 'owner_recoveries',
                'focus_value' => (string) ($topOwnerDrift['owner'] ?? ''),
            ] + energia_liquidacion_issue_context_from_focus('owner_recoveries', (string) ($topOwnerDrift['owner'] ?? ''), '', false, $currentUrlBuilder, $previousUrlBuilder);
            $previous = energia_liquidacion_issue_context_from_focus('owner_recoveries', (string) ($topOwnerDrift['owner'] ?? ''), '', true, $currentUrlBuilder, $previousUrlBuilder);
            if ($previous !== []) {
                $result['previous_url'] = (string) ($previous['url'] ?? '');
                $result['previous_label'] = (string) ($previous['label'] ?? 'Recoveries anterior');
                $result['previous_focus_type'] = 'owner_recoveries';
                $result['previous_focus_value'] = (string) ($topOwnerDrift['owner'] ?? '');
            }
            return $result;
        }
        if ($pendingRecoveryItems !== []) {
            $firstRecovery = (array) $pendingRecoveryItems[array_key_first($pendingRecoveryItems)];
            if ((int) ($firstRecovery['contrato_id'] ?? 0) > 0) {
                return [
                    'focus_type' => 'contract',
                    'focus_value' => (string) ((int) ($firstRecovery['contrato_id'] ?? 0)),
                ] + energia_liquidacion_issue_context_from_focus('contract', (string) ((int) ($firstRecovery['contrato_id'] ?? 0)), '', false, $currentUrlBuilder, $previousUrlBuilder);
            }
        }
        return [
            'focus_type' => 'recoveries',
        ] + energia_liquidacion_issue_context_from_focus('recoveries', '', '', false, $currentUrlBuilder, $previousUrlBuilder);
    } elseif ($issueCode === 'asiento_difference') {
        if (trim((string) ($topAccountDrift['cuenta'] ?? '')) !== '') {
            $result = [
                'focus_type' => 'account',
                'focus_value' => (string) ($topAccountDrift['cuenta'] ?? ''),
            ] + energia_liquidacion_issue_context_from_focus('account', (string) ($topAccountDrift['cuenta'] ?? ''), '', false, $currentUrlBuilder, $previousUrlBuilder);
            $previous = energia_liquidacion_issue_context_from_focus('account', (string) ($topAccountDrift['cuenta'] ?? ''), '', true, $currentUrlBuilder, $previousUrlBuilder);
            if ($previous !== []) {
                $result['previous_url'] = (string) ($previous['url'] ?? '');
                $result['previous_label'] = (string) ($previous['label'] ?? 'Abrir anterior');
                $result['previous_focus_type'] = 'account';
                $result['previous_focus_value'] = (string) ($topAccountDrift['cuenta'] ?? '');
            }
            return $result;
        }
        if ($imbalancedAccounts !== []) {
            $firstAccount = (array) $imbalancedAccounts[0];
            if (trim((string) ($firstAccount['cuenta'] ?? '')) !== '') {
                return [
                    'focus_type' => 'account',
                    'focus_value' => (string) ($firstAccount['cuenta'] ?? ''),
                ] + energia_liquidacion_issue_context_from_focus('account', (string) ($firstAccount['cuenta'] ?? ''), '', false, $currentUrlBuilder, $previousUrlBuilder);
            }
        }
    }

    return [];
}

function energia_liquidacion_issue_resolution_summary(array $issueResolutions, array $context = []): array
{
    $summary = [
        'counts' => [
            'total' => 0,
            'pendiente' => 0,
            'resuelta' => 0,
            'asumida' => 0,
            'blocking' => 0,
            'warning' => 0,
        ],
        'items' => [],
    ];
    foreach ($issueResolutions as $issueCode => $resolution) {
        if (!is_array($resolution)) {
            continue;
        }
        $summary['counts']['total']++;
        $status = strtolower(trim((string) ($resolution['status'] ?? 'pendiente'))) ?: 'pendiente';
        if (isset($summary['counts'][$status])) {
            $summary['counts'][$status]++;
        }
        $scope = strtolower(trim((string) ($resolution['issue_scope'] ?? 'warning'))) ?: 'warning';
        if (isset($summary['counts'][$scope])) {
            $summary['counts'][$scope]++;
        }
        $issueContext = energia_liquidacion_issue_history_context((string) $issueCode, $context);
        $summary['items'][] = [
            'issue_code' => (string) $issueCode,
            'issue_label' => trim((string) ($resolution['issue_label'] ?? '')),
            'issue_scope' => $scope,
            'status' => $status,
            'resolved_by_name' => trim((string) ($resolution['resolved_by_name'] ?? '')),
            'resolved_at' => trim((string) ($resolution['resolved_at'] ?? '')),
            'current_context' => [
                'label' => trim((string) ($issueContext['label'] ?? '')),
                'url' => trim((string) ($issueContext['url'] ?? '')),
                'focus_type' => trim((string) ($issueContext['focus_type'] ?? '')),
                'focus_value' => trim((string) ($issueContext['focus_value'] ?? '')),
                'focus_aux' => trim((string) ($issueContext['focus_aux'] ?? '')),
            ],
            'previous_context' => [
                'label' => trim((string) ($issueContext['previous_label'] ?? '')),
                'url' => trim((string) ($issueContext['previous_url'] ?? '')),
                'focus_type' => trim((string) ($issueContext['previous_focus_type'] ?? '')),
                'focus_value' => trim((string) ($issueContext['previous_focus_value'] ?? '')),
                'focus_aux' => trim((string) ($issueContext['previous_focus_aux'] ?? '')),
            ],
        ];
    }
    usort($summary['items'], static function (array $a, array $b): int {
        return [$a['status'] ?? '', $a['issue_scope'] ?? '', $a['issue_label'] ?? '']
            <=> [$b['status'] ?? '', $b['issue_scope'] ?? '', $b['issue_label'] ?? ''];
    });
    $summary['items'] = array_slice($summary['items'], 0, 8);

    return $summary;
}

function energia_people_filters(PDO $pdo): array
{
    $result = [
        'directores' => [],
        'gerentes' => [],
        'comerciales' => [],
    ];
    try {
        $accessScope = energia_contract_context_scope($pdo, [], 'c', 'energia_people_access');
        $accessWhere = (array) ($accessScope['where'] ?? []);
        $accessParams = (array) ($accessScope['params'] ?? []);
        $activeWhere = energia_contract_active_where($pdo, 'c');
        if (energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id')) {
            $where = array_merge(['g.director_user_id IS NOT NULL', $activeWhere], $accessWhere);
            $stmt = $pdo->prepare("
                SELECT DISTINCT u.id, u.name
                FROM mod_energia_gerencias g
                INNER JOIN users u ON u.id = g.director_user_id
                INNER JOIN mod_energia_contratos c ON c.gerencia_id = g.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY u.name ASC
            ");
            $stmt->execute($accessParams);
            $result['directores'] = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        }
        $where = array_merge(['g.manager_user_id IS NOT NULL', $activeWhere], $accessWhere);
        $stmt = $pdo->prepare("
            SELECT DISTINCT u.id, u.name
            FROM mod_energia_gerencias g
            INNER JOIN users u ON u.id = g.manager_user_id
            INNER JOIN mod_energia_contratos c ON c.gerencia_id = g.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY u.name ASC
        ");
        $stmt->execute($accessParams);
        $result['gerentes'] = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $where = array_merge(['c.owner_user_id IS NOT NULL', $activeWhere], $accessWhere);
        $stmt = $pdo->prepare("
            SELECT DISTINCT u.id, u.name
            FROM mod_energia_contratos c
            INNER JOIN users u ON u.id = c.owner_user_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY u.name ASC
        ");
        $stmt->execute($accessParams);
        $result['comerciales'] = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
    }
    return $result;
}

function energia_contract_role_filters(PDO $pdo, array $filters = []): array
{
    $hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
    $where = [];
    $params = [];

    $directorUserId = (int) ($filters['director_user_id'] ?? 0);
    $managerUserId = (int) ($filters['manager_user_id'] ?? 0);
    $ownerUserId = (int) ($filters['owner_user_id'] ?? 0);

    if ($directorUserId > 0 && $hasDirectorColumn) {
        $where[] = 'g.director_user_id = :director_user_id';
        $params[':director_user_id'] = $directorUserId;
    }
    if ($managerUserId > 0) {
        $where[] = 'g.manager_user_id = :manager_user_id';
        $params[':manager_user_id'] = $managerUserId;
    }
    if ($ownerUserId > 0) {
        $where[] = 'c.owner_user_id = :owner_user_id';
        $params[':owner_user_id'] = $ownerUserId;
    }

    return [
        'has_director_column' => $hasDirectorColumn,
        'where' => $where,
        'params' => $params,
    ];
}

/**
 * Comprueba un permiso granular solo cuando existe una concesion explicita.
 *
 * GestorModulos mantiene compatibilidad permisiva con permisos antiguos que no
 * figuran todavia en base de datos. Un permiso de alcance no puede heredar ese
 * comportamiento: su ausencia debe cerrar el acceso global, nunca abrirlo.
 */
function energia_group_has_explicit_permission(PDO $pdo, ?int $groupId, string $permissionKey): bool
{
    $groupId = (int) ($groupId ?? 0);
    $permissionKey = strtolower(trim($permissionKey));
    if ($groupId <= 0 || $permissionKey === '' || !energia_table_exists($pdo, 'module_group_permissions')) {
        return false;
    }

    try {
        $stmt = $pdo->prepare('
            SELECT is_allowed
            FROM module_group_permissions
            WHERE module_slug = :module_slug
              AND group_id = :group_id
              AND permission_key = :permission_key
            LIMIT 1
        ');
        $stmt->execute([
            ':module_slug' => 'energia',
            ':group_id' => $groupId,
            ':permission_key' => $permissionKey,
        ]);
        $value = $stmt->fetchColumn();
        return $value !== false && (int) $value === 1;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Alcance inmutable de contratos para el usuario autenticado.
 *
 * - ver_todos concedido explicitamente: todos los contratos.
 * - director o gerente real de una gerencia: cartera propia y de su equipo.
 * - cualquier otro caso: exclusivamente cartera propia.
 *
 * Los filtros recibidos por HTTP se aplican despues y solo pueden estrechar
 * este conjunto. La expresion no depende de JOINs opcionales de la vista.
 *
 * @return array{where:array<int,string>,params:array<string,int>,scope:string,label:string}
 */
function energia_contract_access_scope(
    PDO $pdo,
    int $userId,
    ?int $groupId = null,
    string $contractAlias = 'c',
    string $parameterPrefix = 'energia_access'
): array {
    $contractAlias = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $contractAlias) ? $contractAlias : 'c';
    $parameterPrefix = preg_replace('/[^A-Za-z0-9_]/', '', $parameterPrefix) ?: 'energia_access';
    $ownerParameter = ':' . $parameterPrefix . '_owner_user_id';

    if ($userId <= 0 || !energia_table_exists($pdo, 'mod_energia_contratos')) {
        return [
            'where' => ['1 = 0'],
            'params' => [],
            'scope' => 'none',
            'label' => 'Sin acceso',
        ];
    }

    if (energia_group_has_explicit_permission($pdo, $groupId, 'energia_contratos.ver_todos')) {
        return [
            'where' => [],
            'params' => [],
            'scope' => 'global',
            'label' => 'Vista global',
        ];
    }

    $isDirector = false;
    $isManager = false;
    $hasGerencias = energia_table_exists($pdo, 'mod_energia_gerencias');
    $hasDirectorColumn = $hasGerencias && energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
    $hasManagerColumn = $hasGerencias && energia_table_has_column($pdo, 'mod_energia_gerencias', 'manager_user_id');

    try {
        if ($hasDirectorColumn) {
            $stmt = $pdo->prepare('SELECT 1 FROM mod_energia_gerencias WHERE director_user_id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $isDirector = (bool) $stmt->fetchColumn();
        }
        if ($hasManagerColumn) {
            $stmt = $pdo->prepare('SELECT 1 FROM mod_energia_gerencias WHERE manager_user_id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $isManager = (bool) $stmt->fetchColumn();
        }
    } catch (Throwable $e) {
        $isDirector = false;
        $isManager = false;
    }

    if ($isDirector || $isManager) {
        $relations = [];
        $params = [$ownerParameter => $userId];
        if ($hasDirectorColumn) {
            $directorParameter = ':' . $parameterPrefix . '_director_user_id';
            $relations[] = 'energia_scope_g.director_user_id = ' . $directorParameter;
            $params[$directorParameter] = $userId;
        }
        if ($hasManagerColumn) {
            $managerParameter = ':' . $parameterPrefix . '_manager_user_id';
            $relations[] = 'energia_scope_g.manager_user_id = ' . $managerParameter;
            $params[$managerParameter] = $userId;
        }
        $teamCondition = $relations === []
            ? '1 = 0'
            : 'EXISTS (SELECT 1 FROM mod_energia_gerencias energia_scope_g WHERE energia_scope_g.id = ' . $contractAlias . '.gerencia_id AND (' . implode(' OR ', $relations) . '))';

        return [
            'where' => ['(' . $contractAlias . '.owner_user_id = ' . $ownerParameter . ' OR ' . $teamCondition . ')'],
            'params' => $params,
            'scope' => $isDirector ? 'director' : 'manager',
            'label' => $isDirector ? 'Tu direccion' : 'Tus gerencias',
        ];
    }

    return [
        'where' => [$contractAlias . '.owner_user_id = ' . $ownerParameter],
        'params' => [$ownerParameter => $userId],
        'scope' => 'owner',
        'label' => 'Tu cartera',
    ];
}

function energia_contract_is_accessible(
    PDO $pdo,
    int $contractId,
    int $userId,
    ?int $groupId = null,
    bool $includeArchived = true
): bool {
    if ($contractId <= 0) {
        return false;
    }
    $scope = energia_contract_access_scope($pdo, $userId, $groupId, 'c', 'energia_access_check');
    $where = array_merge(['c.id = :energia_access_contract_id'], (array) ($scope['where'] ?? []));
    if (!$includeArchived) {
        $where[] = energia_contract_active_where($pdo, 'c');
    }
    $params = array_merge(
        [':energia_access_contract_id' => $contractId],
        (array) ($scope['params'] ?? [])
    );

    try {
        $stmt = $pdo->prepare('SELECT 1 FROM mod_energia_contratos c WHERE ' . implode(' AND ', $where) . ' LIMIT 1');
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Resuelve el alcance del usuario autenticado para snapshots reutilizables.
 * En procesos internos sin sesion conserva alcance de sistema; en una peticion
 * autenticada nunca acepta que los parametros HTTP suplanten al actor real.
 */
function energia_contract_context_scope(PDO $pdo, array $filters, string $alias, string $prefix): array
{
    $sessionUserId = (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
    $sessionGroupId = (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0);
    $userId = $sessionUserId > 0 ? $sessionUserId : (int) ($filters['_access_user_id'] ?? 0);
    $groupId = $sessionGroupId > 0 ? $sessionGroupId : (int) ($filters['_access_group_id'] ?? 0);
    if ($userId <= 0) {
        return ['where' => [], 'params' => [], 'scope' => 'system', 'label' => 'Proceso de sistema'];
    }
    return energia_contract_access_scope($pdo, $userId, $groupId ?: null, $alias, $prefix);
}

function energia_contract_period_filters(array $filters = [], string $alias = 'c'): array
{
    $column = trim($alias) !== '' ? trim($alias) . '.fecha_alta' : 'fecha_alta';
    $where = [];
    $params = [];
    $desde = trim((string) ($filters['desde'] ?? $filters['energia-desde'] ?? ''));
    $hasta = trim((string) ($filters['hasta'] ?? $filters['energia-hasta'] ?? ''));

    if ($desde !== '') {
        $where[] = $column . ' >= :fecha_desde';
        $params[':fecha_desde'] = $desde;
    }
    if ($hasta !== '') {
        $where[] = $column . ' <= :fecha_hasta';
        $params[':fecha_hasta'] = $hasta;
    }

    return [
        'desde' => $desde,
        'hasta' => $hasta,
        'where' => $where,
        'params' => $params,
    ];
}

function energia_default_scope_filters(PDO $pdo, int $userId, ?int $groupId = null): array
{
    $result = [
        'filters' => [],
        'label' => 'Vista global',
        'scope' => 'global',
    ];
    if ($userId <= 0 || !energia_db_has_tables($pdo)) {
        return $result;
    }

    if (energia_group_has_explicit_permission($pdo, $groupId, 'energia_contratos.ver_todos')) {
        return $result;
    }

    try {
        $hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
        if ($hasDirectorColumn) {
            $directorStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_energia_gerencias WHERE director_user_id = ?');
            $directorStmt->execute([$userId]);
            if ((int) $directorStmt->fetchColumn() > 0) {
                return [
                    'filters' => ['director_user_id' => $userId],
                    'label' => 'Tu dirección',
                    'scope' => 'director',
                ];
            }
        }

        $managerStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_energia_gerencias WHERE manager_user_id = ?');
        $managerStmt->execute([$userId]);
        if ((int) $managerStmt->fetchColumn() > 0) {
            return [
                'filters' => ['manager_user_id' => $userId],
                'label' => 'Tus gerencias',
                'scope' => 'manager',
            ];
        }

        return [
            'filters' => ['owner_user_id' => $userId],
            'label' => 'Tu cartera',
            'scope' => 'owner',
        ];
    } catch (Throwable $e) {
        return [
            'filters' => ['owner_user_id' => $userId],
            'label' => 'Tu cartera',
            'scope' => 'owner',
        ];
    }
}

function energia_liquidacion_logic_version(): string
{
    return 'energia-liquidaciones-v2-preflight-20260703';
}

function energia_liquidacion_preflight(PDO $pdo, int $liquidacionId): array
{
    $result = [
        'ok' => true,
        'blocking' => [
            'comerciales_sin_cobertura' => [],
            'integridad_economica' => [],
        ],
        'warnings' => [
            'contratos_sin_gerencia' => [],
            'contratos_sin_comercial' => [],
            'gerencias_sin_gerente' => [],
            'gerencias_sin_director' => [],
            'integridad_operativa' => [],
        ],
        'counts' => [
            'lineas' => 0,
            'comerciales_sin_cobertura' => 0,
            'contratos_sin_gerencia' => 0,
            'contratos_sin_comercial' => 0,
            'gerencias_sin_gerente' => 0,
            'gerencias_sin_director' => 0,
            'integridad_bloqueos' => 0,
            'integridad_avisos' => 0,
            'missing_account_assignments' => 0,
            'recoveries_pendientes' => 0,
            'pending_carrier_payments' => 0,
        ],
        'metadata' => [
            'logic_version' => energia_liquidacion_logic_version(),
            'dataset_signature' => null,
            'integrity' => null,
        ],
    ];
    if ($liquidacionId <= 0 || !energia_db_has_tables($pdo)) {
        return $result;
    }

    try {
        $headerStmt = $pdo->prepare('SELECT * FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
        $headerStmt->execute([$liquidacionId]);
        $liquidacion = $headerStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $rowsStmt = $pdo->prepare("
            SELECT i.id, i.contrato_id, i.gerencia_id, i.owner_user_id, i.manager_user_id, i.director_user_id,
                   i.tipo_linea, i.ingreso_bruto, i.importe_empresa, i.importe_gerencia, i.importe_director,
                   i.importe_gerente, i.importe_gerente_venta_propia, i.importe_gerente_equipo, i.importe_comercial,
                   i.recovery_status, c.contrato_ref, c.cliente_nombre, c.comision_pagada_comercializadora,
                   g.nombre AS gerencia_nombre, co.cuenta_ingreso, co.cuenta_empresa, co.cuenta_gerencia, co.cuenta_comercial
            FROM mod_energia_liquidacion_items i
            INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id
            LEFT JOIN mod_energia_gerencias g ON g.id = i.gerencia_id
            LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
            WHERE i.liquidacion_id = ?
            ORDER BY i.id ASC
        ");
        $rowsStmt->execute([$liquidacionId]);
        $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result['counts']['lineas'] = count($rows);

        $membershipMap = [];
        $memberStmt = $pdo->prepare('SELECT gerencia_id, user_id FROM mod_energia_gerencia_miembros');
        $memberStmt->execute();
        foreach (($memberStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $memberRow) {
            $gerenciaId = (int) ($memberRow['gerencia_id'] ?? 0);
            $userId = (int) ($memberRow['user_id'] ?? 0);
            if ($gerenciaId <= 0 || $userId <= 0) {
                continue;
            }
            $membershipMap[$gerenciaId][$userId] = true;
        }

        $signatureRows = [];
        $warnGerenciaManager = [];
        $warnGerenciaDirector = [];
        foreach ($rows as $row) {
            $itemId = (int) ($row['id'] ?? 0);
            $contratoId = (int) ($row['contrato_id'] ?? 0);
            $gerenciaId = (int) ($row['gerencia_id'] ?? 0);
            $ownerUserId = (int) ($row['owner_user_id'] ?? 0);
            $managerUserId = (int) ($row['manager_user_id'] ?? 0);
            $directorUserId = (int) ($row['director_user_id'] ?? 0);
            $contratoRef = trim((string) ($row['contrato_ref'] ?? ''));
            $clienteNombre = trim((string) ($row['cliente_nombre'] ?? ''));
            $gerenciaNombre = trim((string) ($row['gerencia_nombre'] ?? ''));

            $signatureRows[] = implode(':', [$itemId, $contratoId, $gerenciaId, $ownerUserId, $managerUserId, $directorUserId]);

            if ($gerenciaId <= 0) {
                $result['warnings']['contratos_sin_gerencia'][$contratoId] = [
                    'contrato_id' => $contratoId,
                    'contrato_ref' => $contratoRef,
                    'cliente_nombre' => $clienteNombre,
                ];
            }
            if ($ownerUserId <= 0) {
                $result['warnings']['contratos_sin_comercial'][$contratoId] = [
                    'contrato_id' => $contratoId,
                    'contrato_ref' => $contratoRef,
                    'cliente_nombre' => $clienteNombre,
                ];
            }
            if ($gerenciaId > 0 && $managerUserId <= 0) {
                $warnGerenciaManager[$gerenciaId] = [
                    'gerencia_id' => $gerenciaId,
                    'gerencia_nombre' => $gerenciaNombre !== '' ? $gerenciaNombre : ('Gerencia #' . $gerenciaId),
                ];
            }
            if ($gerenciaId > 0 && $directorUserId <= 0) {
                $warnGerenciaDirector[$gerenciaId] = [
                    'gerencia_id' => $gerenciaId,
                    'gerencia_nombre' => $gerenciaNombre !== '' ? $gerenciaNombre : ('Gerencia #' . $gerenciaId),
                ];
            }

            $covered = false;
            if ($ownerUserId > 0 && $gerenciaId > 0) {
                if ($ownerUserId === $managerUserId || $ownerUserId === $directorUserId) {
                    $covered = true;
                } elseif (!empty($membershipMap[$gerenciaId][$ownerUserId])) {
                    $covered = true;
                }
            }
            if (!$covered) {
                $result['blocking']['comerciales_sin_cobertura'][$contratoId] = [
                    'contrato_id' => $contratoId,
                    'contrato_ref' => $contratoRef,
                    'cliente_nombre' => $clienteNombre,
                    'gerencia_id' => $gerenciaId,
                    'gerencia_nombre' => $gerenciaNombre,
                    'owner_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
                ];
            }
        }

        $result['warnings']['gerencias_sin_gerente'] = $warnGerenciaManager;
        $result['warnings']['gerencias_sin_director'] = $warnGerenciaDirector;
        $result['counts']['comerciales_sin_cobertura'] = count($result['blocking']['comerciales_sin_cobertura']);
        $result['counts']['contratos_sin_gerencia'] = count($result['warnings']['contratos_sin_gerencia']);
        $result['counts']['contratos_sin_comercial'] = count($result['warnings']['contratos_sin_comercial']);
        $result['counts']['gerencias_sin_gerente'] = count($result['warnings']['gerencias_sin_gerente']);
        $result['counts']['gerencias_sin_director'] = count($result['warnings']['gerencias_sin_director']);

        if (is_array($liquidacion)) {
            $asientosPreview = energia_liquidacion_asientos_preview_rows($rows);
            $integrity = energia_liquidacion_integrity_snapshot($liquidacion, $rows, $asientosPreview);
            $result['metadata']['integrity'] = $integrity;

            $differenceLabels = [
                'total_bruto' => 'Descuadre entre cabecera y lineas en total bruto',
                'total_empresa' => 'Descuadre entre cabecera y lineas en total empresa',
                'total_gerencias' => 'Descuadre entre cabecera y lineas en total gerencias',
                'total_directores' => 'Descuadre entre cabecera y lineas en total directores',
                'total_gerentes' => 'Descuadre entre cabecera y lineas en total gerentes',
                'total_venta_propia_gerente' => 'Descuadre en reparto de gerente por venta propia',
                'total_equipo_gerente' => 'Descuadre en reparto de gerente por equipo',
                'total_comerciales' => 'Descuadre entre cabecera y lineas en total comerciales',
                'total_recuperaciones' => 'Descuadre entre cabecera y lineas en recoveries',
                'asiento_difference' => 'El preview contable no cuadra entre debe y haber',
            ];
            foreach ($differenceLabels as $key => $label) {
                $delta = round((float) ($integrity['differences'][$key] ?? 0), 2);
                if (abs($delta) <= 0.009) {
                    continue;
                }
                $result['blocking']['integridad_economica'][$key] = [
                    'code' => $key,
                    'label' => $label,
                    'delta' => $delta,
                ];
            }

            $missingAccountAssignments = (int) ($integrity['computed']['missing_account_assignments'] ?? 0);
            $recoveriesPendientes = (int) ($integrity['computed']['recoveries_pending'] ?? 0);
            $pendingCarrierPayments = (int) ($integrity['computed']['pending_carrier_payments'] ?? 0);

            if ($missingAccountAssignments > 0) {
                $result['blocking']['integridad_economica']['missing_account_assignments'] = [
                    'code' => 'missing_account_assignments',
                    'label' => 'Faltan asignaciones contables en comercializadoras',
                    'count' => $missingAccountAssignments,
                ];
            }
            if ($recoveriesPendientes > 0) {
                $result['warnings']['integridad_operativa']['recoveries_pending'] = [
                    'code' => 'recoveries_pending',
                    'label' => 'Recoveries pendientes de aplicar o condonar',
                    'count' => $recoveriesPendientes,
                ];
            }
            if ($pendingCarrierPayments > 0) {
                $result['warnings']['integridad_operativa']['pending_carrier_payments'] = [
                    'code' => 'pending_carrier_payments',
                    'label' => 'Contratos pendientes de pago por comercializadora',
                    'count' => $pendingCarrierPayments,
                ];
            }

            $result['counts']['integridad_bloqueos'] = count($result['blocking']['integridad_economica']);
            $result['counts']['integridad_avisos'] = count($result['warnings']['integridad_operativa']);
            $result['counts']['missing_account_assignments'] = $missingAccountAssignments;
            $result['counts']['recoveries_pendientes'] = $recoveriesPendientes;
            $result['counts']['pending_carrier_payments'] = $pendingCarrierPayments;
        }

        $result['ok'] = $result['counts']['comerciales_sin_cobertura'] === 0
            && $result['counts']['integridad_bloqueos'] === 0;
        sort($signatureRows);
        $result['metadata']['dataset_signature'] = sha1(energia_liquidacion_logic_version() . '|' . implode('|', $signatureRows));
    } catch (Throwable $e) {
    }

    return $result;
}

function energia_user_can_manage_gerencia(PDO $pdo, int $gerenciaId, int $userId): bool
{
    if ($gerenciaId <= 0 || $userId <= 0 || !energia_db_has_tables($pdo)) {
        return false;
    }
    try {
        $hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
        $sql = 'SELECT manager_user_id' . ($hasDirectorColumn ? ', director_user_id' : '') . ' FROM mod_energia_gerencias WHERE id = ? LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$gerenciaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }
        if ((int) ($row['manager_user_id'] ?? 0) === $userId) {
            return true;
        }
        if ($hasDirectorColumn && (int) ($row['director_user_id'] ?? 0) === $userId) {
            return true;
        }
    } catch (Throwable $e) {
    }
    return false;
}

function energia_gerencia_default_group_id(PDO $pdo, int $gerenciaId): ?int
{
    if ($gerenciaId <= 0 || !energia_db_has_tables($pdo)) {
        return null;
    }
    try {
        $stmt = $pdo->prepare("
            SELECT u.group_id, COUNT(*) AS total
            FROM mod_energia_gerencia_miembros gm
            INNER JOIN users u ON u.id = gm.user_id
            WHERE gm.gerencia_id = ? AND u.group_id IS NOT NULL
            GROUP BY u.group_id
            ORDER BY total DESC, u.group_id ASC
            LIMIT 1
        ");
        $stmt->execute([$gerenciaId]);
        $value = $stmt->fetchColumn();
        if ($value !== false && $value !== null && (int) $value > 0) {
            return (int) $value;
        }
    } catch (Throwable $e) {
    }
    return null;
}

function energia_responsable_dashboard(PDO $pdo, array $filters = []): array
{
    $result = [
        'directores' => [],
        'gerentes' => [],
        'comerciales' => [],
    ];
    try {
        $roleFilters = energia_contract_role_filters($pdo, $filters);
        $accessScope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_responsibles_access');
        $periodFilters = energia_contract_period_filters($filters, 'c');
        $hasDirectorColumn = (bool) ($roleFilters['has_director_column'] ?? false);
        $where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []), (array) ($periodFilters['where'] ?? []));
        $params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []), (array) ($periodFilters['params'] ?? []));
        $where[] = energia_contract_active_where($pdo, 'c');
        $whereSql = ' WHERE ' . implode(' AND ', $where);

        if ($hasDirectorColumn) {
            $stmt = $pdo->prepare("
                SELECT g.director_user_id AS user_id, COALESCE(u.name, 'Sin director') AS nombre,
                       COUNT(c.id) AS contratos, SUM(c.comision_estimada + c.bonus_estimado) AS bruto
                FROM mod_energia_contratos c
                LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
                LEFT JOIN users u ON u.id = g.director_user_id
                {$whereSql}
                GROUP BY g.director_user_id, u.name
                ORDER BY bruto DESC, contratos DESC
            ");
            $stmt->execute($params);
            $result['directores'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        $stmt = $pdo->prepare("
            SELECT g.manager_user_id AS user_id, COALESCE(u.name, 'Sin gerente') AS nombre,
                   COUNT(c.id) AS contratos, SUM(c.comision_estimada + c.bonus_estimado) AS bruto
            FROM mod_energia_contratos c
            LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
            LEFT JOIN users u ON u.id = g.manager_user_id
            {$whereSql}
            GROUP BY g.manager_user_id, u.name
            ORDER BY bruto DESC, contratos DESC
        ");
        $stmt->execute($params);
        $result['gerentes'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmt = $pdo->prepare("
            SELECT c.owner_user_id AS user_id, COALESCE(u.name, 'Sin comercial') AS nombre,
                   COUNT(c.id) AS contratos, SUM(c.comision_estimada + c.bonus_estimado) AS bruto
            FROM mod_energia_contratos c
            LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
            LEFT JOIN users u ON u.id = c.owner_user_id
            {$whereSql}
            GROUP BY c.owner_user_id, u.name
            ORDER BY bruto DESC, contratos DESC
        ");
        $stmt->execute($params);
        $result['comerciales'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }
    return $result;
}
