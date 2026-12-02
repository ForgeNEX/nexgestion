<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_export — exporta el listado de captaciones.
 *
 * POST desde el menú Exportar del panel (cv_export_menu) o desde la barra de
 * acciones masivas (ids[] con la selección):
 *   · formato   → csv | xls (XLSX real, cv_export_emit) | pdf (cv_pdf_shell)
 *   · periodo   → cv_export_period: mes / año / rango / «todo o filtros actuales»
 *                 (se aplica sobre la fecha de captación, created_at)
 *   · filtros   → los MISMOS nombres del listado (q, estado, com, plat, tipo,
 *                 prov, marca, prio, fd, fh, pmin, pmax, doc, sc, pa, arch)
 *   · columnas  → cols[] con las columnas visibles del listado
 *
 * Emite su propio body y hace `return;` (no-array): nunca devuelve JSON además
 * del fichero (§1.2).
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

// ── Catálogo de columnas exportables ────────────────────────────────────────
if (!function_exists('cv_export_columnas')) {
    /** clave => ['label' => …, 'valor' => fn(array $c): string]. */
    function cv_export_columnas(): array {
        return [
            'matricula'    => ['label' => 'Matrícula',        'valor' => fn(array $c) => (string)($c['matricula'] ?? '')],
            'vin'          => ['label' => 'Bastidor',         'valor' => fn(array $c) => (string)($c['vin'] ?? '')],
            'vehiculo'     => ['label' => 'Vehículo',         'valor' => fn(array $c) => trim((string)($c['marca'] ?? '') . ' ' . (string)($c['modelo'] ?? ''))],
            'version'      => ['label' => 'Versión',          'valor' => fn(array $c) => (string)($c['version'] ?? '')],
            'anio'         => ['label' => 'Año',              'valor' => fn(array $c) => $c['anio'] ? (string)(int)$c['anio'] : ''],
            'km'           => ['label' => 'Km',               'valor' => fn(array $c) => cv_km($c['km'])],
            'precio'       => ['label' => 'Precio pedido',    'valor' => fn(array $c) => cv_money($c['precio_pedido'])],
            'acordado'     => ['label' => 'Precio acordado',  'valor' => fn(array $c) => cv_money($c['precio_final'])],
            'valoracion'   => ['label' => 'Valoración interna', 'valor' => fn(array $c) => cv_money($c['valoracion_interna'])],
            'margen'       => ['label' => 'Margen estimado',  'valor' => function (array $c) { $m = cv_margen($c); return $m === null ? '' : cv_money($m); }],
            'plataforma'   => ['label' => 'Plataforma',       'valor' => fn(array $c) => cv_opt_label('plataforma', (string)($c['plataforma'] ?? ''), '')],
            'tipo'         => ['label' => 'Tipo de captación', 'valor' => fn(array $c) => cv_opt_label('tipo_adquisicion', (string)($c['tipo_adquisicion'] ?? ''), '')],
            'comercial'    => ['label' => 'Comercial',        'valor' => fn(array $c) => (string)($c['comercial_nombre'] ?? '')],
            'estado'       => ['label' => 'Estado',           'valor' => fn(array $c) => cv_opt_label('estado', (string)($c['estado'] ?? ''), '')],
            'prioridad'    => ['label' => 'Prioridad',        'valor' => fn(array $c) => cv_opt_label('prioridad', (string)($c['prioridad'] ?? ''), '')],
            'propietario'  => ['label' => 'Propietario',      'valor' => fn(array $c) => (string)($c['prop_nombre'] ?? '')],
            'telefono'     => ['label' => 'Teléfono',         'valor' => fn(array $c) => (string)($c['prop_tel1'] ?? '')],
            'email'        => ['label' => 'Email',            'valor' => fn(array $c) => (string)($c['prop_email'] ?? '')],
            'provincia'    => ['label' => 'Provincia',        'valor' => fn(array $c) => (string)($c['provincia'] ?? '')],
            'poblacion'    => ['label' => 'Población',        'valor' => fn(array $c) => (string)($c['poblacion'] ?? '')],
            'documentacion' => ['label' => 'Documentación',   'valor' => fn(array $c) => cv_doc_progreso((int)$c['id'])['pct'] . ' %'],
            'contacto'     => ['label' => 'Último contacto',  'valor' => fn(array $c) => cv_date_es($c['ultimo_contacto_at'])],
            'captacion'    => ['label' => 'Fecha de captación', 'valor' => fn(array $c) => cv_date_es($c['created_at'])],
            'modificacion' => ['label' => 'Última modificación', 'valor' => fn(array $c) => cv_date_es($c['updated_at'] ?: $c['created_at'])],
            'archivado'    => ['label' => 'Archivada el',     'valor' => fn(array $c) => cv_date_es($c['archivado_en'])],
        ];
    }
}

if (!function_exists('cv_export_ids_doc_completa')) {
    /** Ids con el checklist de documentación completo (mismo criterio que el panel). */
    function cv_export_ids_doc_completa(PDO $pdo): array {
        try {
            $total = (int)$pdo->query('SELECT COUNT(*) FROM cv_doc_items WHERE oculto = 0')->fetchColumn();
            if ($total <= 0) {
                return array_map('intval', $pdo->query('SELECT id FROM cv_captaciones WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) ?: []);
            }
            $st = $pdo->query("SELECT d.captacion_id AS cid, COUNT(*) AS n
                                 FROM cv_documentos d
                                 JOIN cv_doc_items i ON i.clave = d.item_clave AND i.oculto = 0
                                WHERE d.entregado = 1
                                  AND (i.adjunto_obligatorio = 0 OR (d.path IS NOT NULL AND d.path <> ''))
                                GROUP BY d.captacion_id");
            $ids = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) if ((int)$r['n'] >= $total) $ids[] = (int)$r['cid'];
            return $ids;
        } catch (Throwable $e) { return []; }
    }
}

if (!function_exists('cv_export_ids_riesgo_archivo')) {
    /** Ids a punto de archivarse (umbral configurable por estado → se resuelve en PHP). */
    function cv_export_ids_riesgo_archivo(PDO $pdo): array {
        $preaviso = max(1, (int)cv_setting_get('cv_archivo_preaviso_dias', 3));
        try {
            $filas = $pdo->query("SELECT id, estado, ultima_actividad, updated_at, created_at, archivado_en
                                    FROM cv_captaciones
                                   WHERE deleted_at IS NULL AND archivado_en IS NULL
                                     AND estado NOT IN ('comprada','rechazada','archivada')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { return []; }
        $ids = [];
        foreach ($filas as $f) {
            $d = cv_dias_para_archivo($f);
            if ($d !== null && $d <= $preaviso) $ids[] = (int)$f['id'];
        }
        return $ids;
    }
}

// ── Selección explícita (acciones masivas) vs filtros del listado ───────────
$ids = [];
foreach ((array)($_POST['ids'] ?? []) as $rawId) {
    $n = (int)$rawId;
    if ($n > 0) $ids[] = $n;
}
$ids = array_values(array_unique($ids));

$where = 'c.deleted_at IS NULL'; $params = []; $filtrosTxt = [];

// Mismo ámbito que el listado del panel: un comercial solo exporta SUS
// captaciones (también cuando manda una selección manual de ids). Se añade
// aquí, antes que ningún otro filtro, para que el orden de los parámetros
// siga coincidiendo con el de los interrogantes de la consulta.
if (!cv_es_admin()) {
    $where .= ' AND c.comercial_id = ?';
    $params[] = cv_current_user_id();
    $filtrosTxt[] = 'Solo mis captaciones';
}

if ($ids) {
    $where .= ' AND c.id IN (' . implode(',', $ids) . ')';
    $filtrosTxt[] = 'Selección manual de ' . count($ids) . ' captacion' . (count($ids) === 1 ? '' : 'es');
} else {
    // Periodo (sobre la fecha de captación)
    [$pFrom, $pTo, $pDesc] = cv_export_period($_POST);
    $filtrosTxt[] = $pDesc;
    if ($pFrom !== null) { $where .= ' AND c.created_at >= ?'; $params[] = $pFrom . ' 00:00:00'; }
    if ($pTo   !== null) { $where .= ' AND c.created_at <= ?'; $params[] = $pTo . ' 23:59:59'; }

    $q = trim((string)($_POST['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $q . '%';
        $or   = ['c.matricula LIKE ?', 'c.marca LIKE ?', 'c.modelo LIKE ?', 'c.prop_nombre LIKE ?', 'c.prop_tel1 LIKE ?', 'c.prop_tel2 LIKE ?'];
        $bind = [$like, $like, $like, $like, $like, $like];
        $matN = cv_norm_matricula($q);
        if ($matN !== '') {
            $or[] = 'c.matricula_norm LIKE ?';  $bind[] = '%' . $matN . '%';
            $or[] = 'c.matricula_fuzzy LIKE ?'; $bind[] = '%' . cv_fuzzy_matricula($q) . '%';
        }
        $telN = cv_norm_tel($q);
        if ($telN !== '' && strlen($telN) >= 3) {
            $or[] = 'c.prop_tel1_norm LIKE ?'; $bind[] = '%' . $telN . '%';
            $or[] = 'c.prop_tel2_norm LIKE ?'; $bind[] = '%' . $telN . '%';
        }
        $nomN = cv_norm_nombre($q);
        if ($nomN !== '') { $or[] = 'c.prop_nombre_norm LIKE ?'; $bind[] = '%' . $nomN . '%'; }
        $where .= ' AND (' . implode(' OR ', $or) . ')';
        foreach ($bind as $b) $params[] = $b;
        $filtrosTxt[] = 'Búsqueda «' . $q . '»';
    }

    $estado = trim((string)($_POST['estado'] ?? ''));
    $noActivos = ['comprada', 'rechazada', 'archivada', 'liberada'];
    if ($estado === '_activas') {
        $where .= ' AND c.archivado_en IS NULL AND c.estado NOT IN (' . implode(',', array_fill(0, count($noActivos), '?')) . ')';
        foreach ($noActivos as $e) $params[] = $e;
        $filtrosTxt[] = 'Solo activas';
    } elseif ($estado !== '' && cv_opt('estado', $estado)) {
        $where .= ' AND c.estado = ?'; $params[] = $estado;
        $filtrosTxt[] = 'Estado: ' . cv_opt_label('estado', $estado);
    }

    foreach ([
        ['com',   'c.comercial_id',      'Comercial'],
        ['plat',  'c.plataforma',        'Plataforma'],
        ['tipo',  'c.tipo_adquisicion',  'Tipo'],
        ['prov',  'c.provincia',         'Provincia'],
        ['marca', 'c.marca',             'Marca'],
        ['prio',  'c.prioridad',         'Prioridad'],
    ] as [$key, $col, $etiqueta]) {
        $v = trim((string)($_POST[$key] ?? ''));
        if ($v === '') continue;
        $where .= " AND $col = ?"; $params[] = $key === 'com' ? (int)$v : $v;
        $legible = match ($key) {
            'com'   => cv_user_name((int)$v),
            'plat'  => cv_opt_label('plataforma', $v),
            'tipo'  => cv_opt_label('tipo_adquisicion', $v),
            'prio'  => cv_opt_label('prioridad', $v),
            default => $v,
        };
        $filtrosTxt[] = $etiqueta . ': ' . $legible;
    }

    $fd = trim((string)($_POST['fd'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fd)) {
        $where .= ' AND c.created_at >= ?'; $params[] = $fd . ' 00:00:00';
        $filtrosTxt[] = 'Captada desde ' . cv_date_es($fd);
    }
    $fh = trim((string)($_POST['fh'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fh)) {
        $where .= ' AND c.created_at <= ?'; $params[] = $fh . ' 23:59:59';
        $filtrosTxt[] = 'Captada hasta ' . cv_date_es($fh);
    }
    $pmin = cv_dec($_POST['pmin'] ?? '');
    if ($pmin !== null) { $where .= ' AND c.precio_pedido >= ?'; $params[] = $pmin; $filtrosTxt[] = 'Precio ≥ ' . cv_money($pmin); }
    $pmax = cv_dec($_POST['pmax'] ?? '');
    if ($pmax !== null) { $where .= ' AND c.precio_pedido <= ?'; $params[] = $pmax; $filtrosTxt[] = 'Precio ≤ ' . cv_money($pmax); }

    $doc = trim((string)($_POST['doc'] ?? ''));
    if ($doc === 'completa' || $doc === 'incompleta') {
        $lista = cv_export_ids_doc_completa($pdo);
        $in    = $lista ? implode(',', $lista) : '0';
        $where .= $doc === 'completa' ? " AND c.id IN ($in)" : " AND c.id NOT IN ($in)";
        $filtrosTxt[] = 'Documentación ' . $doc;
    }
    if ((string)($_POST['sc'] ?? '') === '1') {
        $where .= ' AND (c.ultimo_contacto_at IS NULL OR c.ultimo_contacto_at < ?)';
        $params[] = date('Y-m-d H:i:s', strtotime(cv_now()) - 7 * 86400);
        $filtrosTxt[] = 'Sin contacto > 7 días';
    }
    if ((string)($_POST['pa'] ?? '') === '1') {
        $riesgo = cv_export_ids_riesgo_archivo($pdo);
        $where .= ' AND c.id IN (' . ($riesgo ? implode(',', $riesgo) : '0') . ')';
        $filtrosTxt[] = 'A punto de archivarse';
    }
    if ((string)($_POST['arch'] ?? '') !== '1' && $estado !== 'archivada') {
        $where .= " AND c.archivado_en IS NULL AND c.estado <> 'archivada'";
    } else {
        $filtrosTxt[] = 'Incluye archivadas';
    }
}

// ── Columnas seleccionadas (por defecto, todas) ─────────────────────────────
$catalogo = cv_export_columnas();
$cols = [];
foreach ((array)($_POST['cols'] ?? []) as $ck) {
    $ck = (string)$ck;
    if (isset($catalogo[$ck]) && !in_array($ck, $cols, true)) $cols[] = $ck;
}
if (!$cols) $cols = array_keys($catalogo);

// ── Datos ───────────────────────────────────────────────────────────────────
try {
    $st = $pdo->prepare("SELECT c.* FROM cv_captaciones c WHERE $where ORDER BY c.created_at DESC, c.id DESC");
    $st->execute($params);
    $captaciones = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $captaciones = [];
}

$header = [];
foreach ($cols as $ck) $header[] = $catalogo[$ck]['label'];

$rows = [];
foreach ($captaciones as $c) {
    $fila = [];
    foreach ($cols as $ck) {
        $v = ($catalogo[$ck]['valor'])($c);
        $fila[] = $v === '—' ? '' : (string)$v;
    }
    $rows[] = $fila;
}

$format = in_array((string)($_POST['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)$_POST['format'] : 'csv';

cv_export_emit($format, 'captaciones_' . cv_now('Ymd_His'), $header, $rows, [
    'title'       => 'Captaciones de vehículos (' . count($rows) . ')',
    'filters'     => implode(' · ', $filtrosTxt),
    'orientation' => count($cols) > 8 ? 'landscape' : 'portrait',
]);
return;
