<?php
/**
 * Endpoint público — API REST del módulo.
 * Alias canónico: gpc/api/v1
 *
 * Rutas soportadas (todas requieren X-API-Key o ?api_key=):
 *   GET    /gpc/api/v1/prospects?page=1&size=50&section=PROSPECTS&sector=ID&q=&score=
 *   GET    /gpc/api/v1/prospects/{id}
 *   POST   /gpc/api/v1/prospects          (body JSON con campos del prospecto)
 *   PATCH  /gpc/api/v1/prospects/{id}     (body JSON con campos a actualizar)
 *   DELETE /gpc/api/v1/prospects/{id}
 *   GET    /gpc/api/v1/sectors
 *   GET    /gpc/api/v1/clients
 *   GET    /gpc/api/v1/health             (ping sin auth)
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../views/_helpers.php';
require_once __DIR__ . '/../actions/_common.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$path = trim((string)($_GET['path'] ?? ''), '/');
$parts = $path === '' ? [] : explode('/', $path);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$resource = $parts[0] ?? '';
$id = isset($parts[1]) ? (int)$parts[1] : 0;

function gpc_api_send(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function gpc_api_read_json(): array {
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') return $_POST ?: [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

// ── Health sin auth ─────────────────────────────────────────────────────────
if ($resource === 'health') {
    gpc_api_send(200, ['ok' => true, 'module' => 'gestion_prospectos_clientes', 'ts' => date('c')]);
}

// ── Autenticación ──────────────────────────────────────────────────────────
$expected = (string)gpc_get_setting($pdo, 'api_key', '');
$provided = (string)($_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? '');
if ($expected === '') {
    gpc_api_send(503, ['ok' => false, 'error' => 'API no inicializada. Genera una API key desde Configuración → General.']);
}
if (!hash_equals($expected, $provided)) {
    gpc_api_send(401, ['ok' => false, 'error' => 'API key inválida o ausente. Envía X-API-Key.']);
}

// ── Dispatcher ─────────────────────────────────────────────────────────────
try {
    switch ($resource) {
        case 'prospects':
            if ($method === 'GET' && $id === 0) gpc_api_prospects_list($pdo);
            if ($method === 'GET' && $id > 0)   gpc_api_prospects_get($pdo, $id);
            if ($method === 'POST')             gpc_api_prospects_create($pdo);
            if ($method === 'PATCH' && $id > 0) gpc_api_prospects_update($pdo, $id);
            if ($method === 'DELETE' && $id > 0)gpc_api_prospects_delete($pdo, $id);
            gpc_api_send(405, ['ok' => false, 'error' => 'Método no permitido.']);
        case 'sectors':
            if ($method !== 'GET') gpc_api_send(405, ['ok' => false, 'error' => 'Solo GET.']);
            gpc_api_send(200, ['ok' => true, 'data' => gpc_sectors($pdo, true)]);
        case 'clients':
            if ($method !== 'GET') gpc_api_send(405, ['ok' => false, 'error' => 'Solo GET.']);
            $rows = $pdo->query("SELECT c.id, c.prospect_id, c.name, c.company, c.email, c.phone, c.sector_id, s.name AS sector_name, c.registered_at
                                 FROM mod_gpc_clients c
                                 LEFT JOIN mod_gpc_sectors s ON s.id = c.sector_id
                                 ORDER BY c.id DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            gpc_api_send(200, ['ok' => true, 'data' => $rows]);
        default:
            gpc_api_send(404, ['ok' => false, 'error' => 'Recurso no encontrado.', 'available' => ['health','prospects','sectors','clients']]);
    }
} catch (Throwable $e) {
    gpc_api_send(500, ['ok' => false, 'error' => 'Error interno: ' . $e->getMessage()]);
}

// ── Handlers de prospects ──────────────────────────────────────────────────

function gpc_api_prospects_list(PDO $pdo): void {
    $page  = max(1, (int)($_GET['page'] ?? 1));
    $size  = min(200, max(1, (int)($_GET['size'] ?? 50)));
    $where = []; $params = [];
    foreach (['section' => 'p.section = ?', 'status' => 'p.status = ?', 'lead_score' => 'p.lead_score = ?'] as $k => $exp) {
        if (!empty($_GET[$k])) { $where[] = $exp; $params[] = (string)$_GET[$k]; }
    }
    if (!empty($_GET['sector'])) { $where[] = 'p.sector_id = ?'; $params[] = (int)$_GET['sector']; }
    if (!empty($_GET['q'])) {
        $where[] = "(p.name LIKE ? OR p.company_name LIKE ? OR p.email LIKE ?)";
        $like = '%' . (string)$_GET['q'] . '%'; array_push($params, $like, $like, $like);
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $totalSt = $pdo->prepare("SELECT COUNT(*) FROM mod_gpc_prospects p $whereSql");
    $totalSt->execute($params);
    $total = (int)$totalSt->fetchColumn();
    $offset = ($page - 1) * $size;

    $sql = "SELECT p.id, p.type, p.name, p.company_name, p.mobile_phone, p.email, p.province,
                   p.section, p.status, p.lead_score, p.next_action_date, p.created_at,
                   s.name AS sector_name
            FROM mod_gpc_prospects p
            LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
            $whereSql
            ORDER BY p.id DESC
            LIMIT $size OFFSET $offset";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    gpc_api_send(200, ['ok' => true, 'data' => $rows, 'page' => $page, 'size' => $size, 'total' => $total]);
}

function gpc_api_prospects_get(PDO $pdo, int $id): void {
    $st = $pdo->prepare("SELECT p.*, s.name AS sector_name FROM mod_gpc_prospects p
                         LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id WHERE p.id = ? LIMIT 1");
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) gpc_api_send(404, ['ok' => false, 'error' => 'Prospecto no encontrado.']);
    $row['tags'] = gpc_tags_for_prospect($pdo, $id);
    $row['assignments'] = gpc_assignments_for($pdo, $id);
    gpc_api_send(200, ['ok' => true, 'data' => $row]);
}

function gpc_api_prospects_create(PDO $pdo): void {
    $b = gpc_api_read_json();
    $name = trim((string)($b['name'] ?? ''));
    if ($name === '') gpc_api_send(422, ['ok' => false, 'error' => 'name es obligatorio']);
    $email = (string)($b['email'] ?? '');
    if (!gpc_valid_email($email)) gpc_api_send(422, ['ok' => false, 'error' => 'email inválido']);
    $type = strtoupper((string)($b['type'] ?? 'COMPANY'));
    if (!in_array($type, ['COMPANY','PERSON','FREELANCER'], true)) $type = 'COMPANY';
    $prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
    $province = trim((string)($b['province'] ?? '')) ?: null;
    $geo = gpc_geocode_from_province($province);
    $pdo->prepare("INSERT INTO mod_gpc_prospects
        (type, name, company_name, mobile_phone, landline_phone, email, address, province, website,
         sector_id, subsector_id, latitude, longitude, section, status, source, lead_score, next_action_date, notes)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([
            $type, $name,
            trim((string)($b['company_name'] ?? '')) ?: null,
            gpc_normalize_phone((string)($b['mobile_phone'] ?? ''), $prefix),
            gpc_normalize_phone((string)($b['landline_phone'] ?? ''), $prefix),
            $email ?: null,
            trim((string)($b['address'] ?? '')) ?: null,
            $province,
            gpc_normalize_url((string)($b['website'] ?? '')),
            (int)($b['sector_id']    ?? 0) ?: null,
            (int)($b['subsector_id'] ?? 0) ?: null,
            $geo['lat'] ?? null,
            $geo['lng'] ?? null,
            'PROSPECTS', 'NUEVO', 'api',
            in_array(($b['lead_score'] ?? 'cold'), ['hot','warm','cold'], true) ? ($b['lead_score'] ?? 'cold') : 'cold',
            trim((string)($b['next_action_date'] ?? '')) ?: null,
            trim((string)($b['notes'] ?? '')) ?: null,
        ]);
    $id = (int)$pdo->lastInsertId();
    gpc_log_event($pdo, $id, 'created', 'Creado vía API REST', ['source' => 'api']);
    gpc_api_send(201, ['ok' => true, 'data' => ['id' => $id]]);
}

function gpc_api_prospects_update(PDO $pdo, int $id): void {
    $b = gpc_api_read_json();
    if (!$b) gpc_api_send(422, ['ok' => false, 'error' => 'body vacío']);

    // Whitelist
    $allowed = ['name','company_name','mobile_phone','landline_phone','email','address','province','website',
                'sector_id','subsector_id','lead_score','next_action_date','notes','status','section'];
    $sets = []; $params = [];
    $prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
    foreach ($b as $k => $v) {
        if (!in_array($k, $allowed, true)) continue;
        if ($k === 'email' && !gpc_valid_email((string)$v)) gpc_api_send(422, ['ok' => false, 'error' => 'email inválido']);
        if ($k === 'mobile_phone' || $k === 'landline_phone') $v = gpc_normalize_phone((string)$v, $prefix);
        if ($k === 'website') $v = gpc_normalize_url((string)$v);
        if ($k === 'sector_id' || $k === 'subsector_id') $v = (int)$v ?: null;
        $sets[] = "$k = ?";
        $params[] = $v;
    }
    if (!$sets) gpc_api_send(422, ['ok' => false, 'error' => 'sin campos válidos']);
    $params[] = $id;
    $sql = "UPDATE mod_gpc_prospects SET " . implode(',', $sets) . ", updated_at = CURRENT_TIMESTAMP WHERE id = ?";
    $pdo->prepare($sql)->execute($params);
    gpc_log_event($pdo, $id, 'updated', 'Actualizado vía API REST');
    gpc_api_send(200, ['ok' => true, 'id' => $id]);
}

function gpc_api_prospects_delete(PDO $pdo, int $id): void {
    $pdo->prepare('DELETE FROM mod_gpc_prospect_tags WHERE prospect_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_history       WHERE prospect_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_custom_values WHERE prospect_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_assignments   WHERE prospect_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_prospects     WHERE id = ?')->execute([$id]);
    gpc_api_send(200, ['ok' => true]);
}
