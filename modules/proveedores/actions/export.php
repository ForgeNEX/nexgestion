<?php
/**
 * Exporta proveedores (CSV / Excel / PDF) respetando los filtros activos de la
 * lista o una selección explícita de ids (acciones masivas). El periodo del
 * panel de exportación aplica sobre la fecha de alta.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_panel.exportar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/export_helper.php';

$formato = strtolower(trim($_POST['formato'] ?? 'csv'));
$ids     = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0);

$search  = trim($_POST['search'] ?? '');
$fEstado = trim($_POST['estado'] ?? '');
$fSector = trim($_POST['sector'] ?? '');
$fCal    = trim($_POST['calificacion_min'] ?? '');
$fEtiq   = array_filter(array_map('intval', (array)($_POST['etiquetas'] ?? [])));
[$fAltaD, $fAltaH] = nx_export_periodo($_POST, trim($_POST['fecha_alta_desde'] ?? ''), trim($_POST['fecha_alta_hasta'] ?? ''));

$where  = [];
$params = [];
if ($ids) {
    $where[] = 'p.id IN (' . implode(',', $ids) . ')';
} else {
    if ($search !== '') {
        $like = "%{$search}%";
        $where[] = '(p.nombre LIKE ? OR p.nif_cif LIKE ? OR p.email LIKE ? OR p.telefono LIKE ? OR p.persona_contacto LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($fEstado !== '') { $where[] = 'p.estado = ?'; $params[] = $fEstado; }
    if ($fSector !== '') { $where[] = 'p.sector = ?'; $params[] = $fSector; }
    if ($fCal !== '')    { $where[] = 'p.calificacion >= ?'; $params[] = (int)$fCal; }
    if ($fAltaD !== '')  { $where[] = 'p.fecha_alta >= ?'; $params[] = $fAltaD; }
    if ($fAltaH !== '')  { $where[] = 'p.fecha_alta <= ?'; $params[] = $fAltaH; }
    if ($fEtiq) {
        $ph = implode(',', array_fill(0, count($fEtiq), '?'));
        $where[] = "p.id IN (SELECT proveedor_id FROM prov_proveedor_etiquetas WHERE etiqueta_id IN ({$ph}))";
        foreach ($fEtiq as $e) $params[] = $e;
    }
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $st = $pdo->prepare(
        "SELECT p.id, p.nombre, p.nif_cif, p.telefono, p.email, p.persona_contacto, p.ciudad,
                COALESCE(p.sector,'') AS sector, p.forma_pago, p.calificacion, p.estado, p.fecha_alta
         FROM prov_proveedores p {$whereSql} ORDER BY p.nombre LIMIT 10000"
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    // Etiquetas por proveedor (en bloque)
    $etiquetasProv = [];
    if ($rows) {
        $provIds = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
        foreach ($pdo->query("SELECT pe.proveedor_id, e.nombre FROM prov_proveedor_etiquetas pe JOIN prov_etiquetas e ON e.id = pe.etiqueta_id WHERE pe.proveedor_id IN ({$provIds})")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $etiquetasProv[(int)$r['proveedor_id']][] = $r['nombre'];
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al exportar proveedores.'];
}

$estadoLabels = [];
try {
    foreach ($pdo->query('SELECT slug, nombre FROM prov_estados')->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $estadoLabels[$e['slug']] = $e['nombre'];
    }
} catch (Throwable $e) {}

$filas = [];
foreach ($rows as $r) {
    $filas[] = [
        $r['nombre'],
        $r['nif_cif'] ?? '',
        $r['telefono'] ?? '',
        $r['email'] ?? '',
        $r['persona_contacto'] ?? '',
        $r['ciudad'] ?? '',
        $r['sector'],
        $estadoLabels[$r['estado']] ?? $r['estado'],
        str_repeat('★', (int)$r['calificacion']),
        substr((string)$r['fecha_alta'], 0, 10),
        implode(', ', $etiquetasProv[(int)$r['id']] ?? []),
    ];
}

nx_export_emit($formato, 'Proveedores',
    ['Nombre', 'NIF/CIF', 'Teléfono', 'Email', 'Contacto', 'Ciudad', 'Sector', 'Estado', 'Calificación', 'Fecha alta', 'Etiquetas'],
    $filas, 'proveedores', $ids ? count($ids) . ' seleccionados' : 'Filtros activos aplicados');
