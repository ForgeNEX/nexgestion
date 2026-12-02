<?php
/**
 * GOOGLE BUSINESS · Acción listing_export — exporta el listado de fichas
 * (CSV/Excel/PDF vía gb_export_emit) respetando los filtros del listado
 * (q, cliente, estado, comp, metodo) y el periodo del menú Exportar
 * (gb_export_period sobre created_at). Emite su propio body → return; (no-array).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listings.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

$estados = gb_estados_listing();
$metodos = gb_metodos_conexion();

// ── Filtros (mismos nombres que el listado) ─────────────────────────────────
$where = 'l.deleted_at IS NULL'; $params = []; $desc = [];

$q = trim((string)($_POST['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (l.nombre LIKE ? OR l.direccion LIKE ? OR l.categoria_principal LIKE ? OR c.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    $desc[] = 'búsqueda «' . $q . '»';
}
$fCliente = (int)($_POST['cliente'] ?? 0);
if ($fCliente > 0) { $where .= ' AND l.cliente_id = ?'; $params[] = $fCliente; $desc[] = 'cliente ' . gb_client_name($fCliente); }
$fEstado = trim((string)($_POST['estado'] ?? ''));
if ($fEstado !== '' && isset($estados[$fEstado])) { $where .= ' AND l.estado = ?'; $params[] = $fEstado; $desc[] = 'estado ' . $estados[$fEstado]['label']; }
$fComp = trim((string)($_POST['comp'] ?? ''));
$compSql = ['baja' => 'l.completitud < 50', 'media' => 'l.completitud >= 50 AND l.completitud < 80', 'alta' => 'l.completitud >= 80'];
if ($fComp !== '' && isset($compSql[$fComp])) { $where .= ' AND ' . $compSql[$fComp]; $desc[] = 'completitud ' . $fComp; }
$fMetodo = trim((string)($_POST['metodo'] ?? ''));
if ($fMetodo !== '' && isset($metodos[$fMetodo])) { $where .= ' AND cu.metodo = ?'; $params[] = $fMetodo; $desc[] = 'conexión ' . $metodos[$fMetodo]['label']; }

[$desde, $hasta, $periodoDesc] = gb_export_period($_POST);
if ($desde !== null) { $where .= ' AND l.created_at >= ?'; $params[] = $desde . ' 00:00:00'; }
if ($hasta !== null) { $where .= ' AND l.created_at <= ?'; $params[] = $hasta . ' 23:59:59'; }
$desc[] = $periodoDesc;

$st = $pdo->prepare("SELECT l.*, c.name AS cliente_nombre, cu.nombre AS cuenta_nombre, cu.metodo AS cuenta_metodo
                       FROM gb_listings l
                       LEFT JOIN clients c ON c.id = l.cliente_id
                       LEFT JOIN gb_cuentas cu ON cu.id = l.cuenta_id
                      WHERE $where ORDER BY l.nombre");
$st->execute($params);
$rowsDb = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$header = ['Negocio', 'Cuenta', 'Método conexión', 'Cliente CRM', 'Categoría', 'Dirección', 'Teléfono', 'Web',
           'Estado', 'Verificada', 'Completitud %', 'Tono marca', 'Modo IA', 'Creada', 'Actualizada'];
$rows = [];
foreach ($rowsDb as $r) {
    $rows[] = [
        (string)$r['nombre'],
        (string)($r['cuenta_nombre'] ?? '—'),
        $metodos[$r['cuenta_metodo'] ?? '']['label'] ?? (string)($r['cuenta_metodo'] ?? '—'),
        (string)($r['cliente_nombre'] ?? '—'),
        (string)($r['categoria_principal'] ?? '—'),
        (string)($r['direccion'] ?? '—'),
        (string)($r['telefono'] ?? '—'),
        (string)($r['web'] ?? '—'),
        $estados[$r['estado']]['label'] ?? (string)$r['estado'],
        (int)$r['verificado'] === 1 ? 'Sí' : 'No',
        (string)(int)$r['completitud'],
        gb_tonos_marca()[$r['tono_marca'] ?? '']['label'] ?? (string)$r['tono_marca'],
        (string)$r['modo_ia'],
        gb_date_es($r['created_at'] ?? null),
        gb_date_es($r['updated_at'] ?? null),
    ];
}

$format = (string)($_POST['format'] ?? 'csv');
gb_export_emit($format, 'fichas_google_' . date('Ymd_His'), $header, $rows, [
    'title'       => 'Fichas de Google Business Profile',
    'filters'     => implode(' · ', array_filter($desc)),
    'orientation' => 'landscape',
]);
return;
