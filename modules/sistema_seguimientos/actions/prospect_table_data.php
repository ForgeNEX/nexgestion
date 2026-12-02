<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Devuelve los prospectos en formato compatible con Tabulator paginación remota:
 *   { last_page: N, last_row: TOTAL, data: [...] }
 *
 * Acepta: page, size, sort, sort_dir, filter[campo] (filtros por columna),
 * además de los filtros globales heredados del querystring de gpc_prospects.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');

$page = max(1, (int)($_GET['page'] ?? 1));
$size = min(500, max(1, (int)($_GET['size'] ?? 25)));
$sortRaw = (string)($_GET['sort'] ?? 'id');
$sortDir = strtoupper((string)($_GET['sort_dir'] ?? 'desc')) === 'ASC' ? 'ASC' : 'DESC';

// Whitelist de columnas ordenables
$sortMap = [
    'id' => 'p.id', 'name' => 'p.name', 'company_name' => 'p.company_name',
    'mobile_phone' => 'p.mobile_phone', 'email' => 'p.email', 'sector_name' => 's.name',
    'subsector_name' => 'ss.name', 'section' => 'p.section', 'lead_score' => 'p.lead_score',
    'next_action_date' => 'p.next_action_date', 'created_at' => 'p.created_at',
];
$sortCol = $sortMap[$sortRaw] ?? 'p.id';

$where = []; $params = [];

// Filtros heredados del querystring de gpc_prospects
$q        = trim((string)($_GET['q'] ?? ''));
$fSector  = (int)($_GET['sector'] ?? 0);
$fSub     = (int)($_GET['sub'] ?? 0);
$fTag     = (int)($_GET['tag'] ?? 0);
$fScore   = (string)($_GET['score'] ?? '');
$fSection = (string)($_GET['section'] ?? 'ALL');
if ($fSection !== '' && $fSection !== 'ALL') { $where[] = "p.section = ?"; $params[] = $fSection; }
if ($q !== '') {
    $where[] = "(p.name LIKE ? OR p.company_name LIKE ? OR p.email LIKE ? OR p.mobile_phone LIKE ?)";
    $like = '%' . $q . '%'; array_push($params, $like, $like, $like, $like);
}
if ($fSector > 0) { $where[] = "p.sector_id = ?";    $params[] = $fSector; }
if ($fSub > 0)    { $where[] = "p.subsector_id = ?"; $params[] = $fSub; }
if ($fScore !== ''){ $where[] = "p.lead_score = ?"; $params[] = $fScore; }
if ($fTag > 0)    {
    $where[] = "EXISTS (SELECT 1 FROM mod_gpc_prospect_tags pt WHERE pt.prospect_id = p.id AND pt.tag_id = ?)";
    $params[] = $fTag;
}

// Filtros por columna (Tabulator envía filter[0][field]=name&filter[0][value]=...)
// Soportamos también filter[name]=valor de forma directa.
$columnFilters = (array)($_GET['filter'] ?? []);
foreach ($columnFilters as $key => $val) {
    if (is_array($val)) {
        // Formato Tabulator: filter[0]={field:..., value:...}
        $field = (string)($val['field'] ?? '');
        $value = (string)($val['value'] ?? '');
    } else {
        $field = (string)$key;
        $value = (string)$val;
    }
    if ($field === '' || $value === '') continue;
    if (!isset($sortMap[$field])) continue;
    $col = $sortMap[$field];
    if (in_array($field, ['section','lead_score'], true)) {
        $where[] = "$col = ?";
        $params[] = $value;
    } else {
        $where[] = "$col LIKE ?";
        $params[] = '%' . $value . '%';
    }
}

gpc_apply_sector_filter($pdo, $where, $params, 'p.');
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

try {
    $totalSt = $pdo->prepare("SELECT COUNT(*) FROM mod_gpc_prospects p
                              LEFT JOIN mod_gpc_sectors s  ON s.id  = p.sector_id
                              LEFT JOIN mod_gpc_sectors ss ON ss.id = p.subsector_id
                              $whereSql");
    $totalSt->execute($params);
    $total = (int)$totalSt->fetchColumn();
    $lastPage = max(1, (int)ceil($total / $size));
    $offset = ($page - 1) * $size;

    $sql = "SELECT p.id, p.type, p.name, p.company_name, p.mobile_phone, p.email, p.province,
                   p.section, p.status, p.lead_score, p.next_action_date, p.created_at, p.last_contact_at,
                   s.name AS sector_name, ss.name AS subsector_name
            FROM mod_gpc_prospects p
            LEFT JOIN mod_gpc_sectors s  ON s.id  = p.sector_id
            LEFT JOIN mod_gpc_sectors ss ON ss.id = p.subsector_id
            $whereSql
            ORDER BY $sortCol $sortDir
            LIMIT $size OFFSET $offset";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    echo json_encode([
        'last_page' => $lastPage,
        'last_row'  => $total,
        'data'      => $rows,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['last_page' => 1, 'last_row' => 0, 'data' => [], 'error' => $e->getMessage()]);
}
exit;
