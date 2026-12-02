<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Panel de captaciones (capt_panel).
 *
 * Listado dual kanban ⇄ tabla (conmutador Alpine persistido en localStorage
 * `cvVista`, kanban por defecto), KPIs clicables calculados con los filtros
 * activos MENOS el que impone cada tarjeta, búsqueda en tiempo real por
 * matrícula (normalizada), teléfono (normalizado), propietario, marca y modelo,
 * filtros completos con chips, orden por columna, paginación y acciones
 * masivas. Las captaciones archivadas aparecen SIEMPRE: o dentro del listado
 * (filtro «Incluir archivadas») o en la sección «En archivo» del final.
 *
 * `?partial=table` re-renderiza solo #cv-panel-region (la búsqueda no pierde el
 * foco porque el formulario de filtros vive FUERA de la región).
 *
 * Kanban: una columna por estado de cv_estados_kanban(), cabecera con recuento
 * y suma de precio pedido, tarjetas arrastrables con drag & drop HTML5 nativo
 * (sin librerías) que llaman a captacion_estado por cvPost y revierten
 * visualmente si el servidor rechaza el movimiento.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';

// ── Enlaces directos a las pantallas internas ───────────────────────────────
// El core solo sirve como PÁGINA COMPLETA las vistas que son entrada de menú:
// pedir `capt_ficha` o `capt_form` por URL (un marcador, un enlace compartido,
// un F5) acaba en el Dashboard. `capt_panel` sí es entrada de menú, así que
// hace de puerta: con `ir=<pantalla>` (y `open=<id>` cuando hace falta)
// renderiza esa pantalla en su lugar. La navegación interna por HTMX no cambia;
// esto es lo que permite que una ficha tenga URL que se pueda compartir.
//
// El permiso se sigue comprobando con el de la vista REAL: se reescribe
// `$_GET['view']` antes de incluirla y su propio `cv_require()` hace el resto.
$cvDestinos = [
    'ficha'      => ['capt_ficha',      'ficha.php'],
    'form'       => ['capt_form',       'form.php'],
    'archivo'    => ['capt_archivo',    'archivo.php'],
    'dashboard'  => ['capt_dashboard',  'dashboard.php'],
    'metrica_admin'     => ['metrica_admin',     'metrica_admin.php'],
    'metrica_comercial' => ['metrica_comercial', 'metrica_comercial.php'],
    'ranking'    => ['capt_ranking',    'ranking.php'],
    'importar'   => ['capt_importar',   'importar.php'],
    'scrapeados' => ['capt_scrapeados', 'scrapeados.php'],
    'config'     => ['capt_config',     'config.php'],
];
$cvIr   = trim((string)($_GET['ir'] ?? ''));
$cvOpen = (int)($_GET['open'] ?? 0);
if ($cvIr === '' && $cvOpen > 0) $cvIr = 'ficha';         // ?open=12 → su ficha
if ($cvIr !== '' && isset($cvDestinos[$cvIr]) && ($_GET['partial'] ?? '') === '') {
    [$cvVista, $cvFichero] = $cvDestinos[$cvIr];
    $_GET['view'] = $cvVista;
    if ($cvOpen > 0) $_GET['id'] = $cvOpen;
    // `ir`/`open` ya han cumplido: fuera de $_GET antes de renderizar, porque
    // cv_qs() construye TODOS los enlaces internos a partir de $_GET y se los
    // llevaría pegados a cada uno.
    unset($_GET['ir'], $_GET['open']);
    require __DIR__ . '/' . $cvFichero;
    return;
}
// Si no despachan a ninguna parte (destino desconocido, o una recarga parcial
// de la región), tampoco deben viajar pegados a los enlaces del panel.
unset($_GET['ir'], $_GET['open']);

cv_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$pdo     = $GLOBALS['pdo'];

$esAdmin = cv_es_admin();
$miId    = cv_current_user_id();
$vm = ($_GET['vm'] ?? '') === 'tabla' ? 'tabla' : ((($_GET['vm'] ?? '') === 'kanban') ? 'kanban' : '');
// `vm` (kanban|tabla) acompaña SIEMPRE a la URL de la región recargable: si solo
// dependiera de localStorage, cualquier recarga posterior a una acción volvería
// al kanban cuando el navegador no puede guardar la preferencia.
$urlFn   = fn(array $over = [], array $remove = []) => cv_qs(['partial' => 'table'] + ($vm !== '' ? ['vm' => $vm] : []) + $over, $remove);

$estadosKanban = cv_estados_kanban();
$estadosTodos  = cv_opciones('estado');
$plataformas   = cv_opciones('plataforma');
$tipos         = cv_opciones('tipo_adquisicion');
$prioridades   = cv_opciones('prioridad');
$motivos       = cv_opciones('motivo_rechazo');

// Estados que NO cuentan como «activa» (cerrados o fuera de circulación).
$estadosNoActivos = ['comprada', 'rechazada', 'archivada', 'liberada'];

/**
 * Ids de captaciones a punto de archivarse (o ya archivables): el umbral es
 * configurable por estado, así que se resuelve en PHP con el motor
 * (cv_dias_para_archivo) en vez de intentar expresarlo en SQL portable.
 */
if (!function_exists('cv_panel_ids_riesgo_archivo')) {
    function cv_panel_ids_riesgo_archivo(PDO $pdo): array {
        $preaviso = max(1, (int)cv_setting_get('cv_archivo_preaviso_dias', 3));
        try {
            $st = $pdo->query("SELECT id, estado, ultima_actividad, updated_at, created_at, archivado_en
                                 FROM cv_captaciones
                                WHERE deleted_at IS NULL AND archivado_en IS NULL
                                  AND estado NOT IN ('comprada','rechazada','archivada')");
            $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { return []; }
        $ids = [];
        foreach ($filas as $f) {
            $d = cv_dias_para_archivo($f);
            if ($d !== null && $d <= $preaviso) $ids[] = (int)$f['id'];
        }
        return $ids;
    }
}

/** Ids con el checklist de documentación completo (todos los ítems visibles). */
if (!function_exists('cv_panel_ids_doc_completa')) {
    function cv_panel_ids_doc_completa(PDO $pdo): array {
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
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                if ((int)$r['n'] >= $total) $ids[] = (int)$r['cid'];
            }
            return $ids;
        } catch (Throwable $e) { return []; }
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// FILTROS → WHERE del listado + WHERE paralelo de los KPIs
// ═══════════════════════════════════════════════════════════════════════════
// $where  → lo que ve el listado (con TODOS los filtros).
// $kpiWhere → los mismos filtros MENOS los que cada KPI impone por su cuenta
//             (estado, rango de fechas, «sin contacto» y «a punto de archivarse»).

// Las filas de la bandeja «Scrapeados» (asignacion_pendiente = 1) NO son
// captaciones en curso: no salen aquí ni cuentan en los KPIs hasta que alguien
// las asigne o pulse «Pasar a captación» (cv_sql_no_pendiente).
$noPend   = cv_sql_no_pendiente('c');
$where    = 'c.deleted_at IS NULL AND ' . $noPend; $params = []; $chips = [];
$kpiWhere = 'c.deleted_at IS NULL AND ' . $noPend; $kpiParams = [];
$addAmbos = function (string $sql, array $bind) use (&$where, &$params, &$kpiWhere, &$kpiParams): void {
    $where    .= ' AND ' . $sql; foreach ($bind as $b) $params[]    = $b;
    $kpiWhere .= ' AND ' . $sql; foreach ($bind as $b) $kpiParams[] = $b;
};

// ── ÁMBITO POR USUARIO ──────────────────────────────────────────────────────
// Un comercial solo ve SUS captaciones: las que da de alta él (captacion_save
// sella `comercial_id` con el usuario que crea) y las que se le asignan desde
// la bandeja «Scrapeados» (scrapeados_asignar sella el mismo campo). Va en
// $addAmbos, así que alcanza a la tabla, al kanban, a la sección «En archivo»
// y a los KPIs de la cabecera: cada uno ve sus propias métricas.
// El administrador no lleva este filtro y sigue viendo a todos, con el
// desplegable «Comercial» para mirar a cada uno por separado.
if (!$esAdmin) {
    $addAmbos('c.comercial_id = ?', [$miId]);
}

// ── Búsqueda (matrícula normalizada, teléfono normalizado, propietario, marca, modelo)
$q = trim((string)($_GET['q'] ?? ''));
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
    $addAmbos('(' . implode(' OR ', $or) . ')', $bind);
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}

// ── Estado (con el pseudo-valor «_activas» que usa el KPI de captaciones vivas)
$estado = trim((string)($_GET['estado'] ?? ''));
if ($estado === '_activas') {
    $ph = implode(',', array_fill(0, count($estadosNoActivos), '?'));
    $where .= " AND c.archivado_en IS NULL AND c.estado NOT IN ($ph)";
    foreach ($estadosNoActivos as $e) $params[] = $e;
    $chips[] = ['k' => 'estado', 'label' => 'Solo activas'];
} elseif ($estado !== '' && isset($estadosTodos[$estado])) {
    $where .= ' AND c.estado = ?'; $params[] = $estado;
    $chips[] = ['k' => 'estado', 'label' => 'Estado: ' . $estadosTodos[$estado]['etiqueta']];
} else {
    $estado = '';
}

// ── Comercial (solo el administrador elige de quién ve las captaciones: para
//    los demás el ámbito ya está fijado arriba y el parámetro se ignora).
$comercial = trim((string)($_GET['com'] ?? ''));
if ($esAdmin && $comercial !== '' && ctype_digit($comercial)) {
    $addAmbos('c.comercial_id = ?', [(int)$comercial]);
    $chips[] = ['k' => 'com', 'label' => 'Comercial: ' . cv_user_name((int)$comercial)];
} else {
    $comercial = '';
}

// ── Plataforma de origen
$plataforma = trim((string)($_GET['plat'] ?? ''));
if ($plataforma !== '' && isset($plataformas[$plataforma])) {
    $addAmbos('c.plataforma = ?', [$plataforma]);
    $chips[] = ['k' => 'plat', 'label' => 'Plataforma: ' . $plataformas[$plataforma]['etiqueta']];
} else {
    $plataforma = '';
}

// ── Tipo de captación
$tipo = trim((string)($_GET['tipo'] ?? ''));
if ($tipo !== '' && isset($tipos[$tipo])) {
    $addAmbos('c.tipo_adquisicion = ?', [$tipo]);
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . $tipos[$tipo]['etiqueta']];
} else {
    $tipo = '';
}

// ── Provincia
$provincia = trim((string)($_GET['prov'] ?? ''));
if ($provincia !== '') {
    $addAmbos('c.provincia = ?', [$provincia]);
    $chips[] = ['k' => 'prov', 'label' => 'Provincia: ' . $provincia];
}

// ── Marca
$marca = trim((string)($_GET['marca'] ?? ''));
if ($marca !== '') {
    $addAmbos('c.marca = ?', [$marca]);
    $chips[] = ['k' => 'marca', 'label' => 'Marca: ' . $marca];
}

// ── Prioridad
$prioridad = trim((string)($_GET['prio'] ?? ''));
if ($prioridad !== '' && isset($prioridades[$prioridad])) {
    $addAmbos('c.prioridad = ?', [$prioridad]);
    $chips[] = ['k' => 'prio', 'label' => 'Prioridad: ' . $prioridades[$prioridad]['etiqueta']];
} else {
    $prioridad = '';
}

// ── Rango de fechas de captación (created_at). Lo imponen los KPIs de periodo.
$fd = trim((string)($_GET['fd'] ?? ''));
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fd)) {
    $where .= ' AND c.created_at >= ?'; $params[] = $fd . ' 00:00:00';
    $chips[] = ['k' => 'fd', 'label' => 'Desde ' . cv_date_es($fd)];
} else { $fd = ''; }
$fh = trim((string)($_GET['fh'] ?? ''));
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fh)) {
    $where .= ' AND c.created_at <= ?'; $params[] = $fh . ' 23:59:59';
    $chips[] = ['k' => 'fh', 'label' => 'Hasta ' . cv_date_es($fh)];
} else { $fh = ''; }

// ── Rango de precio pedido
$pmin = cv_dec($_GET['pmin'] ?? '');
if ($pmin !== null) {
    $addAmbos('c.precio_pedido >= ?', [$pmin]);
    $chips[] = ['k' => 'pmin', 'label' => 'Precio ≥ ' . cv_money($pmin)];
}
$pmax = cv_dec($_GET['pmax'] ?? '');
if ($pmax !== null) {
    $addAmbos('c.precio_pedido <= ?', [$pmax]);
    $chips[] = ['k' => 'pmax', 'label' => 'Precio ≤ ' . cv_money($pmax)];
}

// ── Estado de la documentación (checklist completo / incompleto)
$doc = trim((string)($_GET['doc'] ?? ''));
if ($doc === 'completa' || $doc === 'incompleta') {
    $idsDoc = cv_panel_ids_doc_completa($pdo);
    $lista  = $idsDoc ? implode(',', $idsDoc) : '0';
    $sql    = $doc === 'completa' ? "c.id IN ($lista)" : "c.id NOT IN ($lista)";
    $addAmbos($sql, []);
    $chips[] = ['k' => 'doc', 'label' => 'Documentación ' . ($doc === 'completa' ? 'completa' : 'incompleta')];
} else { $doc = ''; }

// ── Sin contacto > 7 días (KPI: no entra en $kpiWhere)
$sinContacto = ($_GET['sc'] ?? '') === '1';
if ($sinContacto) {
    // Mismas condiciones que el KPI (solo captaciones vivas: una comprada o
    // rechazada no «lleva sin contacto»), o el número del indicador y el de la
    // lista al pulsarlo no cuadraban.
    $limite = date('Y-m-d H:i:s', strtotime(cv_now()) - 7 * 86400);
    $phSc = implode(',', array_fill(0, count($estadosNoActivos), '?'));
    $where .= " AND c.archivado_en IS NULL AND c.estado NOT IN ($phSc)"
            . ' AND (c.ultimo_contacto_at IS NULL OR c.ultimo_contacto_at < ?)';
    foreach ($estadosNoActivos as $e) $params[] = $e;
    $params[] = $limite;
    $chips[] = ['k' => 'sc', 'label' => 'Sin contacto > 7 días'];
}

// ── Contactos duplicados YA GUARDADOS ───────────────────────────────────────
// Los controles impiden crear duplicados nuevos, pero en los datos pueden
// convivir teléfonos repetidos de antes (importaciones antiguas, altas previas
// a los controles). Se agrupan por teléfono normalizado sobre TODAS las filas
// vivas —incluidas archivadas, liberadas y la bandeja Scrapeados— para poder
// avisar y dejar verlos; el listado luego muestra los que caen en su ámbito.
$dupIds = []; $dupTelefonos = 0;
try {
    $dupSt = $pdo->query("SELECT prop_tel1_norm AS tel, COUNT(*) AS n
                            FROM cv_captaciones
                           WHERE deleted_at IS NULL AND prop_tel1_norm IS NOT NULL AND prop_tel1_norm <> ''
                           GROUP BY prop_tel1_norm HAVING COUNT(*) > 1");
    $telsDup = array_column($dupSt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'tel');
    $dupTelefonos = count($telsDup);
    foreach (array_chunk($telsDup, 400) as $trozo) {
        $in = implode(',', array_fill(0, count($trozo), '?'));
        $st = $pdo->prepare("SELECT id FROM cv_captaciones
                              WHERE deleted_at IS NULL
                                AND (prop_tel1_norm IN ($in) OR prop_tel2_norm IN ($in))");
        $st->execute(array_merge($trozo, $trozo));
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $did) $dupIds[] = (int)$did;
    }
    $dupIds = array_values(array_unique($dupIds));
    // El aviso y la tarjeta deben contar solo lo que ese usuario puede abrir:
    // a un comercial no le sirve —ni debe verlo— un duplicado de otro.
    if (!$esAdmin && $dupIds) {
        $in = implode(',', array_fill(0, count($dupIds), '?'));
        $st = $pdo->prepare("SELECT id, prop_tel1_norm FROM cv_captaciones
                              WHERE id IN ($in) AND comercial_id = ?");
        $st->execute(array_merge($dupIds, [$miId]));
        $filasMias = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $dupIds = array_map(fn($r) => (int)$r['id'], $filasMias);
        $dupTelefonos = count(array_unique(array_filter(array_column($filasMias, 'prop_tel1_norm'))));
    }
} catch (Throwable $e) { $dupIds = []; $dupTelefonos = 0; }
$dupTotal = count($dupIds);

// ── Solo contactos duplicados (filtro del aviso: no entra en $kpiWhere)
$soloDup = ($_GET['dup'] ?? '') === '1';
if ($soloDup) {
    $where .= ' AND c.id IN (' . ($dupIds ? implode(',', $dupIds) : '0') . ')';
    $chips[] = ['k' => 'dup', 'label' => 'Solo contactos duplicados'];
}

// ── A punto de archivarse (KPI: no entra en $kpiWhere)
$porArchivar = ($_GET['pa'] ?? '') === '1';
if ($porArchivar) {
    $idsPa = cv_panel_ids_riesgo_archivo($pdo);
    $where .= ' AND c.id IN (' . ($idsPa ? implode(',', $idsPa) : '0') . ')';
    $chips[] = ['k' => 'pa', 'label' => 'A punto de archivarse'];
}

// ── Incluir archivadas dentro del listado principal
$incArch = ($_GET['arch'] ?? '') === '1';
$whereListado = $where;
if (!$incArch && $estado !== 'archivada') {
    $whereListado .= " AND c.archivado_en IS NULL AND c.estado <> 'archivada'";
} elseif ($incArch) {
    $chips[] = ['k' => 'arch', 'label' => 'Incluye archivadas'];
}

// ═══════════════════════════════════════════════════════════════════════════
// ORDEN · PAGINACIÓN · DATOS
// ═══════════════════════════════════════════════════════════════════════════
$sortMap = [
    'propietario'  => 'c.prop_nombre',
    'telefono'     => 'c.prop_tel1',
    'matricula'    => 'c.matricula',
    'vehiculo'     => 'c.marca',
    'anio'         => 'c.anio',
    'km'           => 'c.km',
    'precio'       => 'c.precio_pedido',
    'acordado'     => 'c.precio_final',
    'plataforma'   => 'c.plataforma',
    'comercial'    => 'c.comercial_nombre',
    'estado'       => 'c.estado',
    'captacion'    => 'c.created_at',
    'modificacion' => 'c.updated_at',
];
[$sortCol, $sortDir] = cv_sort(array_keys($sortMap), 'captacion', 'desc');
$orderBy = $sortMap[$sortCol] . ' ' . ($sortDir === 'asc' ? 'ASC' : 'DESC');

$selectCols = 'c.*, (SELECT f.id FROM cv_fotos f WHERE f.captacion_id = c.id
                      ORDER BY f.es_principal DESC, f.orden, f.id LIMIT 1) AS foto_id';

$perPage = cv_per_page(25);
$countSt = $pdo->prepare("SELECT COUNT(*) FROM cv_captaciones c WHERE $whereListado");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = cv_paginate($total, $perPage);

$st = $pdo->prepare("SELECT $selectCols FROM cv_captaciones c
                      WHERE $whereListado ORDER BY $orderBy, c.id DESC
                      LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// ── Kanban: agregados por estado + tarjetas (una sola consulta, se reparte en PHP)
$kanbanAgg = [];
foreach (array_keys($estadosKanban) as $k) $kanbanAgg[$k] = ['n' => 0, 'importe' => 0.0];
if ($estadosKanban) {
    $ph = implode(',', array_fill(0, count($estadosKanban), '?'));
    $aggSt = $pdo->prepare("SELECT c.estado AS e, COUNT(*) AS n, COALESCE(SUM(c.precio_pedido),0) AS imp
                              FROM cv_captaciones c
                             WHERE $whereListado AND c.estado IN ($ph)
                             GROUP BY c.estado");
    $aggSt->execute(array_merge($params, array_keys($estadosKanban)));
    foreach ($aggSt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $kanbanAgg[(string)$r['e']] = ['n' => (int)$r['n'], 'importe' => (float)$r['imp']];
    }
}
// Estados vivos SIN columna en el tablero (p. ej. «liberada»): sin una columna
// que los recoja, esas captaciones salen en la tabla pero desaparecen del
// kanban y la suma de columnas no cuadra con el total del listado.
$otrosAgg  = ['n' => 0, 'importe' => 0.0];
$otrosRows = [];
if ($estadosKanban) {
    $phK = implode(',', array_fill(0, count($estadosKanban), '?'));
    try {
        $oSt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(c.precio_pedido),0) AS imp
                                FROM cv_captaciones c
                               WHERE $whereListado AND c.estado NOT IN ($phK)");
        $oSt->execute(array_merge($params, array_keys($estadosKanban)));
        $r = $oSt->fetch(PDO::FETCH_ASSOC) ?: [];
        $otrosAgg = ['n' => (int)($r['n'] ?? 0), 'importe' => (float)($r['imp'] ?? 0)];
    } catch (Throwable $e) { $otrosAgg = ['n' => 0, 'importe' => 0.0]; }
}

$kanbanMax  = 40;                       // tarjetas visibles por columna
$kanbanRows = [];
foreach (array_keys($estadosKanban) as $k) $kanbanRows[$k] = [];
if ($estadosKanban) {
    $ph = implode(',', array_fill(0, count($estadosKanban), '?'));
    // Sin filtrar por estado: los que no tienen columna caen en «Otros estados»
    // (si no, desaparecen del tablero aunque estén en la lista).
    $kSt = $pdo->prepare("SELECT $selectCols FROM cv_captaciones c
                           WHERE $whereListado
                           ORDER BY $orderBy, c.id DESC LIMIT 600");
    $kSt->execute($params);
    foreach ($kSt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $e = (string)$r['estado'];
        if (!isset($kanbanRows[$e])) { if (count($otrosRows) < $kanbanMax) $otrosRows[] = $r; continue; }
        if (count($kanbanRows[$e]) >= $kanbanMax) continue;
        $kanbanRows[$e][] = $r;
    }
}

// ── Sección «En archivo» (siempre visible salvo que ya estén en el listado)
$archRows = []; $archTotal = 0;
if (!$incArch && $estado !== 'archivada') {
    $whereArch = $where . " AND (c.archivado_en IS NOT NULL OR c.estado = 'archivada')";
    $aSt = $pdo->prepare("SELECT COUNT(*) FROM cv_captaciones c WHERE $whereArch");
    $aSt->execute($params);
    $archTotal = (int)$aSt->fetchColumn();
    if ($archTotal > 0) {
        $aSt = $pdo->prepare("SELECT $selectCols FROM cv_captaciones c WHERE $whereArch
                               ORDER BY c.archivado_en DESC, c.id DESC LIMIT 10");
        $aSt->execute($params);
        $archRows = $aSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

// ── Aviso «Ya registrado» (teléfono repetido) ───────────────────────────────
// Mismo motor y mismo chip que en la bandeja de Scrapeados: se resuelve de una
// vez para todo lo que se va a pintar (tabla, tarjetas del tablero y la
// sección «En archivo») en vez de consultar fila a fila.
$paraDup = $rows;
foreach ($kanbanRows as $colRows) foreach ($colRows as $rDup) $paraDup[] = $rDup;
foreach ($otrosRows as $rDup) $paraDup[] = $rDup;
foreach ($archRows  as $rDup) $paraDup[] = $rDup;
$dupAviso = cv_dup_tel_marcar($paraDup);

// ── Liberadas sin dueño (acceso rápido): recuento GLOBAL, sin los filtros del
//    listado. Es el contrapeso de «liberar»: la captación sale de la lista
//    filtrada en la que estaba y el usuario necesita un sitio evidente donde
//    encontrarla otra vez.
//    Se cuenta dentro del ámbito del usuario: a un comercial se le ofrecen las
//    que puede ver (las suyas liberadas), no las de toda la empresa, o el
//    acceso rápido llevaría a una lista vacía.
$libTotal = 0;
try {
    $sqlLib = "SELECT COUNT(*) FROM cv_captaciones
                WHERE deleted_at IS NULL AND archivado_en IS NULL
                  AND (estado = 'liberada' OR liberado_en IS NOT NULL)";
    if (!$esAdmin) {
        $st = $pdo->prepare($sqlLib . ' AND comercial_id = ?');
        $st->execute([$miId]);
        $libTotal = (int)$st->fetchColumn();
    } else {
        $libTotal = (int)$pdo->query($sqlLib)->fetchColumn();
    }
} catch (Throwable $e) { $libTotal = 0; }

// ═══════════════════════════════════════════════════════════════════════════
// KPIs (mismos filtros, MENOS el que impone cada tarjeta)
// ═══════════════════════════════════════════════════════════════════════════
$kpiCount = function (string $extraSql = '', array $extraParams = []) use ($pdo, $kpiWhere, $kpiParams): int {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM cv_captaciones c WHERE $kpiWhere$extraSql");
        $st->execute(array_merge($kpiParams, $extraParams));
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
};
$kpiSum = function (string $col, string $extraSql = '', array $extraParams = []) use ($pdo, $kpiWhere, $kpiParams): float {
    try {
        $st = $pdo->prepare("SELECT COALESCE(SUM($col),0) FROM cv_captaciones c WHERE $kpiWhere$extraSql");
        $st->execute(array_merge($kpiParams, $extraParams));
        return (float)$st->fetchColumn();
    } catch (Throwable $e) { return 0.0; }
};

$mesIni = cv_now('Y-m') . '-01';
$mesFin = date('Y-m-t', strtotime($mesIni));
$periodoSql   = ' AND c.created_at >= ? AND c.created_at <= ?';
$periodoBind  = [$mesIni . ' 00:00:00', $mesFin . ' 23:59:59'];
$periodoLabel = 'mes de ' . cv_now('m/Y');

$phNo = implode(',', array_fill(0, count($estadosNoActivos), '?'));
$kNuevas    = $kpiCount($periodoSql, $periodoBind);
$kActivas   = $kpiCount(" AND c.archivado_en IS NULL AND c.estado NOT IN ($phNo)", $estadosNoActivos);
$kCompradas = $kpiCount(" AND c.estado = 'comprada'" . $periodoSql, $periodoBind);
$kCompImp   = $kpiSum('c.precio_final', " AND c.estado = 'comprada'" . $periodoSql, $periodoBind);

$limite7   = date('Y-m-d H:i:s', strtotime(cv_now()) - 7 * 86400);
$kSinCont  = $kpiCount(" AND c.archivado_en IS NULL AND c.estado NOT IN ($phNo)
                         AND (c.ultimo_contacto_at IS NULL OR c.ultimo_contacto_at < ?)",
                       array_merge($estadosNoActivos, [$limite7]));

$idsRiesgo = cv_panel_ids_riesgo_archivo($pdo);
$kPorArch  = $idsRiesgo ? $kpiCount(' AND c.id IN (' . implode(',', $idsRiesgo) . ')') : 0;

// Intentos bloqueados del mes: los del propio usuario si no es administrador.
$kDupMes = 0;
try {
    $sqlDup = 'SELECT COUNT(*) FROM cv_duplicados
                WHERE resultado = ? AND created_at >= ? AND created_at <= ?';
    $bindDup = ['bloqueado', $mesIni . ' 00:00:00', $mesFin . ' 23:59:59'];
    if (!$esAdmin) { $sqlDup .= ' AND usuario_id = ?'; $bindDup[] = $miId; }
    $dSt = $pdo->prepare($sqlDup);
    $dSt->execute($bindDup);
    $kDupMes = (int)$dSt->fetchColumn();
} catch (Throwable $e) { $kDupMes = 0; }

$hayFiltros  = $q !== '' || $comercial !== '' || $plataforma !== '' || $tipo !== ''
            || $provincia !== '' || $marca !== '' || $prioridad !== '' || $pmin !== null || $pmax !== null || $doc !== '';
$kpiNota     = $hayFiltros ? 'con los filtros activos' : null;

// Catálogos para los desplegables de filtro
$marcas = $pdo->query("SELECT DISTINCT marca FROM cv_captaciones WHERE deleted_at IS NULL AND marca IS NOT NULL AND marca <> '' ORDER BY marca")->fetchAll(PDO::FETCH_COLUMN) ?: [];
$provincias = $pdo->query("SELECT DISTINCT provincia FROM cv_captaciones WHERE deleted_at IS NULL AND provincia IS NOT NULL AND provincia <> '' ORDER BY provincia")->fetchAll(PDO::FETCH_COLUMN) ?: [];
$comerciales = $pdo->query("SELECT DISTINCT comercial_id, comercial_nombre FROM cv_captaciones
                             WHERE deleted_at IS NULL AND comercial_id IS NOT NULL AND comercial_id > 0
                             ORDER BY comercial_nombre")->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Filtros actuales → hidden del menú Exportar (mismos nombres que el listado)
$filtrosActuales = [];
foreach (['q', 'estado', 'com', 'plat', 'tipo', 'prov', 'marca', 'prio', 'fd', 'fh', 'pmin', 'pmax', 'doc', 'sc', 'pa', 'arch', 'dup'] as $fk) {
    $v = trim((string)($_GET[$fk] ?? ''));
    if ($v !== '') $filtrosActuales[$fk] = $v;
}
// Columnas visibles del listado → selección de columnas de la exportación
$columnasVisibles = ['matricula', 'vehiculo', 'anio', 'km', 'precio', 'acordado', 'plataforma',
                     'comercial', 'estado', 'prioridad', 'propietario', 'telefono', 'provincia',
                     'tipo', 'captacion', 'modificacion'];
$filtrosActuales['cols'] = $columnasVisibles;

// ═══════════════════════════════════════════════════════════════════════════
// FRAGMENTOS REUTILIZADOS
// ═══════════════════════════════════════════════════════════════════════════
$fichaUrl = fn(array $r) => 'router.php?view=capt_ficha&id=' . (int)$r['id'];
$editUrl  = fn(array $r) => 'router.php?view=capt_form&id=' . (int)$r['id'];

/** Menú de acciones por fila (respeta cv_puede_editar y cv_es_admin). */
$accionesFila = function (array $r) use ($esAdmin, $fichaUrl, $editUrl): string {
    $id      = (int)$r['id'];
    $puede   = cv_puede_editar($r);
    $liberada = !empty($r['liberado_en']) || (string)($r['estado'] ?? '') === 'liberada';
    $deOtro  = (int)($r['comercial_id'] ?? 0) > 0 && (int)$r['comercial_id'] !== cv_current_user_id();
    $archivada = !empty($r['archivado_en']) || (string)($r['estado'] ?? '') === 'archivada';
    $label   = cv_captacion_label($r);
    $it = function (string $icon, string $texto, string $attrs, string $color = 'text-slate-600'): string {
        return '<button type="button" ' . $attrs . ' class="w-full flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-[12.5px] ' . $color . ' hover:bg-slate-50 text-left">'
             . '<i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5"></i>' . s($texto) . '</button>';
    };
    $h = '<div class="cv-pop" style="position:relative">'
       . '<button type="button" data-cv-pop-btn aria-haspopup="true" aria-expanded="false" title="Acciones"
                  class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300">
            <i data-lucide="ellipsis-vertical" class="w-3.5 h-3.5"></i></button>'
       . '<div data-cv-pop-panel hidden class="cv-pop-panel w-56 rounded-xl border border-slate-200 p-1.5">';
    $h .= '<a href="' . s($fichaUrl($r)) . '" hx-get="' . s($fichaUrl($r)) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
              class="w-full flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-[12.5px] text-slate-600 hover:bg-slate-50">
              <i data-lucide="eye" class="w-3.5 h-3.5"></i>Ver ficha</a>';
    if ($puede) {
        $h .= '<a href="' . s($editUrl($r)) . '" hx-get="' . s($editUrl($r)) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                  class="w-full flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-[12.5px] text-slate-600 hover:bg-slate-50">
                  <i data-lucide="square-pen" class="w-3.5 h-3.5"></i>Editar</a>';
    }
    if (!$archivada && $puede) {
        $h .= $it('archive', 'Archivar', 'onclick="cvPanelArchivar(' . $id . ', \'' . s(addslashes($label)) . '\')"');
    }
    if ($liberada) {
        $h .= $it('hand', 'Reclamar', 'onclick="cvPanelReclamar(' . $id . ', \'' . s(addslashes($label)) . '\')"', 'text-emerald-700');
    }
    if ($deOtro && !$liberada) {
        $h .= $it('git-pull-request-arrow', 'Solicitar traspaso', 'onclick="cvPanelTraspaso(' . $id . ', \'' . s(addslashes($label)) . '\')"', 'text-indigo-700');
    }
    if ($esAdmin && !$liberada && !$archivada) {
        $h .= $it('unlock', 'Liberar captación', 'onclick="cvPanelLiberar(' . $id . ', \'' . s(addslashes($label)) . '\')"', 'text-amber-700');
    }
    if ($esAdmin) {
        $h .= '<div class="border-t border-slate-100 my-1"></div>'
            . $it('trash-2', 'Eliminar', 'onclick="cvPanelEliminar(' . $id . ', \'' . s(addslashes($label)) . '\')"', 'text-red-600');
    }
    return $h . '</div></div>';
};

// ═══════════════════════════════════════════════════════════════════════════
// REGIÓN RECARGABLE
// ═══════════════════════════════════════════════════════════════════════════
ob_start(); ?>
<div id="cv-panel-region" data-url="<?= s($urlFn()) ?>"
     x-data="{ vista: (function(){ var u = <?= s(json_encode($vm)) ?>; if (u) return u;
                         try { return localStorage.getItem('cvVista') || 'kanban'; } catch (e) { return 'kanban'; } })(),
               setVista(n) {
                 this.vista = n;
                 try { localStorage.setItem('cvVista', n); } catch (e) {}
                 // Se sella también en la URL de la región para que sobreviva a
                 // las recargas aunque localStorage no esté disponible.
                 try {
                   var reg = document.getElementById('cv-panel-region');
                   if (reg) { var u = reg.getAttribute('data-url') || '';
                     u = u.replace(/([&?])vm=[^&]*/, '$1').replace(/&&+/g, '&').replace(/\?&/, '?').replace(/[&?]$/, '');
                     reg.setAttribute('data-url', u + (u.indexOf('?') === -1 ? '?' : '&') + 'vm=' + n); }
                 } catch (e) {}
               } }">

  <?php
  echo '<div id="cv-guide-kpis">' . cv_kpis([
      ['label' => 'Nuevas del ' . $periodoLabel, 'value' => $kNuevas, 'color' => 'sky', 'icon' => 'sparkles',
       'url' => $urlFn(['fd' => $mesIni, 'fh' => $mesFin, 'p' => 1], ['estado', 'sc', 'pa']), 'sub' => $kpiNota],
      ['label' => 'Activas', 'value' => $kActivas, 'color' => 'indigo', 'icon' => 'crosshair',
       'url' => $urlFn(['estado' => '_activas', 'p' => 1], ['fd', 'fh', 'sc', 'pa']), 'sub' => $kpiNota],
      ['label' => 'Compradas del ' . $periodoLabel, 'value' => $kCompradas, 'color' => 'emerald', 'icon' => 'handshake',
       'url' => $urlFn(['estado' => 'comprada', 'fd' => $mesIni, 'fh' => $mesFin, 'p' => 1], ['sc', 'pa']),
       'sub' => cv_money($kCompImp) . ' cerrados'],
      ['label' => 'Sin contacto > 7 días', 'value' => $kSinCont, 'color' => 'amber', 'icon' => 'phone-off',
       'url' => $urlFn(['sc' => 1, 'p' => 1], ['estado', 'fd', 'fh', 'pa']), 'sub' => $kpiNota],
      ['label' => 'A punto de archivarse', 'value' => $kPorArch, 'color' => 'orange', 'icon' => 'alarm-clock',
       'url' => $urlFn(['pa' => 1, 'p' => 1], ['estado', 'fd', 'fh', 'sc']), 'sub' => 'preaviso de inactividad'],
      // Contactos duplicados YA guardados. Antes esta tarjeta contaba los
      // intentos bloqueados del mes y solo era pulsable para administradores
      // (llevaba a Configuración), así que un comercial no podía ver NADA de
      // los duplicados. Ahora muestra los que de verdad conviven en los datos y
      // la pulsa cualquiera: filtra el listado por ellos.
      ['label' => 'Contactos duplicados', 'value' => $dupTotal, 'color' => 'red', 'icon' => 'copy-x',
       'url' => $urlFn(['dup' => 1, 'p' => 1], ['estado', 'fd', 'fh', 'sc', 'pa']),
       'sub' => $dupTotal > 0
                ? $dupTelefonos . ' teléfono' . ($dupTelefonos === 1 ? '' : 's') . ' repetido' . ($dupTelefonos === 1 ? '' : 's')
                : ($kDupMes > 0 ? $kDupMes . ' intentos bloqueados en el ' . $periodoLabel : 'sin repetidos')],
  ], '#cv-panel-region', 'outerHTML') . '</div>';
  ?>

  <?php if ($dupTotal > 0 && !$soloDup): /* Aviso de duplicados ya guardados: el
        motor impide crear nuevos, pero los que ya conviven en los datos no se
        veían por ningún sitio. Se avisa aquí y se pueden listar con un clic. */ ?>
  <div class="rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 mb-3 flex flex-wrap items-center justify-between gap-2">
    <p class="text-[12.5px] text-red-800 flex items-start gap-2">
      <i data-lucide="copy-x" class="w-4 h-4 mt-0.5 shrink-0"></i>
      <span>Hay <strong><?= (int)$dupTelefonos ?></strong> teléfono<?= $dupTelefonos === 1 ? '' : 's' ?>
        repetido<?= $dupTelefonos === 1 ? '' : 's' ?> en <strong><?= (int)$dupTotal ?></strong> captaciones:
        el mismo propietario está dado de alta más de una vez.</span>
    </p>
    <a href="#" hx-get="<?= s($urlFn(['dup' => 1, 'p' => 1], ['estado', 'fd', 'fh', 'sc', 'pa'])) ?>"
       hx-target="#cv-panel-region" hx-swap="outerHTML"
       class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?> inline-flex shrink-0">
      <i data-lucide="search" class="w-3.5 h-3.5"></i>Ver los duplicados</a>
  </div>
  <?php endif; ?>

  <?= cv_chips($chips, $urlFn, '#cv-panel-region', 'router.php?view=capt_panel') ?>

  <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
    <p class="text-[12px] text-secondary flex flex-wrap items-center gap-x-1.5 gap-y-1">
      <span><?= $total ?> <?= $total === 1 ? 'captación' : 'captaciones' ?> en el resultado</span><?php if (!$incArch && $archTotal > 0): ?>
      · <span class="text-blue-700 font-semibold"><?= $archTotal ?> en archivo</span><?php endif; ?>
      <?php if ($libTotal > 0): /* Acceso rápido a las liberadas: al liberar una captación
                                   deja de encajar con casi cualquier filtro de estado y sin
                                   esta entrada el usuario cree que se ha perdido. */ ?>
      · <a href="#" id="cv-guide-liberadas"
           hx-get="<?= s($urlFn(['estado' => 'liberada', 'p' => 1], ['sc', 'pa', 'arch'])) ?>"
           hx-target="#cv-panel-region" hx-swap="outerHTML"
           title="Captaciones liberadas: no las lleva ningún comercial y cualquiera puede reclamarlas"
           class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full border border-zinc-300 bg-zinc-50 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100">
          <i data-lucide="unlock" class="w-3 h-3"></i><?= $libTotal ?> liberada<?= $libTotal === 1 ? '' : 's' ?> sin dueño</a>
      <?php endif; ?>
    </p>
    <div id="cv-guide-vista" class="ui-selectable-track inline-flex rounded-lg border border-slate-300 p-0.5 overflow-hidden">
      <button type="button" @click="setVista('kanban')"
              :aria-pressed="vista === 'kanban'"
              class="<?= htmlspecialchars(ui_selectable_classes('segment'), ENT_QUOTES) ?> inline-flex items-center gap-1.5 px-2.5 py-1.5 text-[12px] rounded-md"
              title="Vista kanban">
        <i data-lucide="columns-3" class="w-3.5 h-3.5"></i>Kanban</button>
      <button type="button" @click="setVista('tabla')"
              :aria-pressed="vista === 'tabla'"
              class="<?= htmlspecialchars(ui_selectable_classes('segment'), ENT_QUOTES) ?> inline-flex items-center gap-1.5 px-2.5 py-1.5 text-[12px] rounded-md"
              title="Vista de tabla">
        <i data-lucide="table-2" class="w-3.5 h-3.5"></i>Tabla</button>
    </div>
  </div>

  <!-- ── Barra de acciones masivas (la gobierna cv_shared_js: #cv-bulk-bar,
       #cv-bulk-count y .cv-row-check) ────────────────────────────────────── -->
  <div id="cv-bulk-bar" class="hidden gap-2 mb-2 px-3 py-2 rounded-xl border border-indigo-200 bg-indigo-50">
    <span class="text-[12px] font-semibold text-indigo-800">
      <span id="cv-bulk-count">0</span> seleccionadas</span>
    <div class="flex flex-wrap items-center gap-1.5 ml-auto">
      <button type="button" onclick="cvBulkEstado()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="repeat" class="w-3.5 h-3.5"></i>Cambiar estado</button>
      <button type="button" onclick="cvBulkPrioridad()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="flag" class="w-3.5 h-3.5"></i>Cambiar prioridad</button>
      <button type="button" onclick="cvBulkArchivar()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="archive" class="w-3.5 h-3.5"></i>Archivar</button>
      <button type="button" onclick="cvBulkExport()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="download" class="w-3.5 h-3.5"></i>Exportar selección</button>
    </div>
  </div>

  <!-- ── Vista kanban ─────────────────────────────────────────────────────── -->
  <div id="cv-guide-kanban" x-show="vista === 'kanban'" x-cloak>
    <div class="flex gap-3 overflow-x-auto pb-2" style="scroll-snap-type:x proximity">
      <?php foreach ($estadosKanban as $ek => $eo):
        $agg = $kanbanAgg[$ek] ?? ['n' => 0, 'importe' => 0.0];
        $col = cv_color_classes((string)($eo['color'] ?: 'slate')); ?>
      <div data-cv-col="<?= s($ek) ?>" class="shrink-0 rounded-xl border border-slate-200 bg-slate-50/70"
           style="width:270px;scroll-snap-align:start">
        <div class="flex items-center justify-between gap-2 px-3 py-2 border-b border-slate-200 rounded-t-xl <?= s($col['badge']) ?>">
          <p class="text-[12px] font-bold flex items-center gap-1.5 truncate">
            <?php if (!empty($eo['icono'])): ?><i data-lucide="<?= s((string)$eo['icono']) ?>" class="w-3.5 h-3.5"></i><?php endif; ?>
            <?= s((string)$eo['etiqueta']) ?></p>
          <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-full bg-white/70" data-cv-col-count="<?= s($ek) ?>"><?= (int)$agg['n'] ?></span>
        </div>
        <p class="px-3 py-1 text-[10.5px] font-semibold text-slate-500 border-b border-slate-200 bg-white/60"
           data-cv-col-sum="<?= s($ek) ?>" data-cv-sum-val="<?= s((string)round($agg['importe'], 2)) ?>"><?= s(cv_money($agg['importe'])) ?> pedido</p>
        <div data-cv-cards class="p-2 flex flex-col gap-2" style="min-height:120px;max-height:62vh;overflow-y:auto">
          <?php if (!$kanbanRows[$ek]): ?>
            <p class="text-[11px] text-slate-400 text-center py-4">Sin captaciones</p>
          <?php endif; ?>
          <?php foreach ($kanbanRows[$ek] as $r):
            $puede = cv_puede_editar($r); ?>
          <div data-cv-card data-cv-id="<?= (int)$r['id'] ?>" data-cv-estado="<?= s($ek) ?>"
               data-cv-precio="<?= s((string)(float)($r['precio_pedido'] ?? 0)) ?>"
               <?= $puede ? 'draggable="true"' : '' ?>
               class="cv-card rounded-xl bg-white border border-slate-200 overflow-hidden <?= $puede ? 'cursor-grab' : '' ?>">
            <a href="<?= s($fichaUrl($r)) ?>" hx-get="<?= s($fichaUrl($r)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
               class="cv-card-media border-b border-slate-200">
              <?php if (!empty($r['foto_id'])): ?>
              <img src="<?= s(cv_foto_url((int)$r['foto_id'])) ?>" alt="<?= s(cv_captacion_label($r)) ?>" loading="lazy">
              <?php else: ?>
              <span><i data-lucide="car-front" class="w-8 h-8 text-slate-400"></i></span>
              <?php endif; ?>
            </a>
            <div class="p-2.5 flex flex-col gap-1">
              <div class="flex items-center justify-between gap-1.5">
                <span class="inline-flex items-center gap-1.5 min-w-0">
                  <?= cv_semaforo_dot($r) ?>
                  <a href="<?= s($fichaUrl($r)) ?>" hx-get="<?= s($fichaUrl($r)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                     class="font-mono text-[12px] font-bold text-indigo-700 hover:underline truncate"><?= s((string)($r['matricula'] ?: '#' . (int)$r['id'])) ?></a>
                </span>
                <?php /* Ver · Editar · Eliminar arriba a la derecha. Mismas acciones y
                         permisos que el menú de la tabla (eliminar exige administrador).
                         `shrink-0` para que no los aplaste una matrícula larga. */ ?>
                <span class="inline-flex items-center gap-1 shrink-0">
                  <?php if (!empty($r['plataforma'])): ?>
                  <i data-lucide="<?= s(cv_opt_icon('plataforma', (string)$r['plataforma']) ?? 'globe') ?>" class="w-3.5 h-3.5 text-slate-400 mr-0.5"
                     title="<?= s(cv_opt_label('plataforma', (string)$r['plataforma'])) ?>"></i>
                  <?php endif; ?>
                  <a href="<?= s($fichaUrl($r)) ?>" hx-get="<?= s($fichaUrl($r)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                     title="Ver ficha" aria-label="Ver ficha"
                     class="inline-flex items-center justify-center w-6 h-6 rounded-md border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300">
                    <i data-lucide="eye" class="w-3 h-3"></i></a>
                  <?php if ($puede): ?>
                  <a href="<?= s($editUrl($r)) ?>" hx-get="<?= s($editUrl($r)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                     title="Editar" aria-label="Editar"
                     class="inline-flex items-center justify-center w-6 h-6 rounded-md border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300">
                    <i data-lucide="square-pen" class="w-3 h-3"></i></a>
                  <?php endif; ?>
                  <?php if ($esAdmin): ?>
                  <button type="button" title="Eliminar" aria-label="Eliminar"
                          onclick="cvPanelEliminar(<?= (int)$r['id'] ?>, <?= s(json_encode(cv_captacion_label($r))) ?>)"
                          class="inline-flex items-center justify-center w-6 h-6 rounded-md border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300">
                    <i data-lucide="trash-2" class="w-3 h-3"></i></button>
                  <?php endif; ?>
                </span>
              </div>
              <p class="text-[12.5px] font-semibold text-primary truncate"><?= s(trim((string)$r['marca'] . ' ' . (string)$r['modelo']) ?: '—') ?></p>
              <?php /* Propietario y teléfono a primera vista, igual que en la tabla. */ ?>
              <?php if (!empty($r['prop_nombre'])): ?>
              <p class="text-[11.5px] text-secondary truncate flex items-center gap-1">
                <i data-lucide="user" class="w-3 h-3 shrink-0"></i><?= s((string)$r['prop_nombre']) ?></p>
              <?php endif; ?>
              <?php $telK = trim((string)($r['prop_tel1'] ?? '')); if ($telK !== ''): ?>
              <a href="tel:<?= s(cv_norm_tel($telK)) ?>" hx-boost="false"
                 class="text-[11.5px] font-mono text-primary hover:text-indigo-700 hover:underline flex items-center gap-1 truncate">
                <i data-lucide="phone" class="w-3 h-3 shrink-0"></i><?= s($telK) ?></a>
              <?php endif; ?>
              <?php if (!empty($dupAviso[(int)$r['id']])): /* mismo aviso que en Scrapeados */ ?>
              <div><?= cv_dup_chip((int)$r['id'], (string)($r['prop_tel1'] ?? ''), (string)($r['prop_tel2'] ?? ''), 'sm') ?></div>
              <?php endif; ?>
              <div class="flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-[10.5px] text-secondary">
                <?php if (!empty($r['anio'])): ?><span class="inline-flex items-center gap-1"><i data-lucide="calendar" class="w-3 h-3"></i><?= (int)$r['anio'] ?></span><?php endif; ?>
                <?php if ($r['km'] !== null && $r['km'] !== ''): ?><span class="inline-flex items-center gap-1"><i data-lucide="gauge" class="w-3 h-3"></i><?= s(cv_km($r['km'])) ?></span><?php endif; ?>
              </div>
              <div class="flex items-center justify-between gap-1.5 mt-0.5">
                <p class="text-[13.5px] font-bold text-primary"><?= s(cv_money($r['precio_pedido'])) ?></p>
                <?php if (!empty($r['comercial_nombre'])): ?><?= cv_avatar((string)$r['comercial_nombre'], 'w-5 h-5') ?><?php endif; ?>
              </div>
              <div class="flex items-center gap-1 flex-wrap">
                <span data-cv-chip><?= cv_opt_badge('estado', (string)$r['estado']) ?></span>
                <?= cv_inactividad_chip($r) ?>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
          <?php if ($agg['n'] > count($kanbanRows[$ek])): ?>
          <p class="text-[10.5px] text-slate-400 text-center py-1">+<?= $agg['n'] - count($kanbanRows[$ek]) ?> más · usa los filtros o la vista de tabla</p>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>

      <?php if ($otrosAgg['n'] > 0): /* Columna de recogida: estados vivos sin columna propia (liberadas y
                                        cualquier estado que el admin oculte del tablero). No admite soltar
                                        tarjetas: solo evita que desaparezcan del kanban. */ ?>
      <div class="shrink-0 rounded-xl border border-dashed border-slate-300 bg-slate-50/70"
           style="width:270px;scroll-snap-align:start">
        <div class="flex items-center justify-between gap-2 px-3 py-2 border-b border-slate-200 rounded-t-xl bg-slate-200 text-slate-700">
          <p class="text-[12px] font-bold flex items-center gap-1.5 truncate">
            <i data-lucide="inbox" class="w-3.5 h-3.5"></i>Otros estados</p>
          <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-full bg-white/70"><?= (int)$otrosAgg['n'] ?></span>
        </div>
        <p class="px-3 py-1 text-[10.5px] font-semibold text-slate-500 border-b border-slate-200 bg-white/60"><?= s(cv_money($otrosAgg['importe'])) ?> pedido</p>
        <div class="p-2 flex flex-col gap-2" style="min-height:120px;max-height:62vh;overflow-y:auto">
          <?php foreach ($otrosRows as $r): ?>
          <a href="router.php?view=capt_ficha&id=<?= (int)$r['id'] ?>"
             hx-get="router.php?view=capt_ficha&id=<?= (int)$r['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
             class="cv-card block rounded-xl bg-white border border-slate-200 p-2.5 hover:border-indigo-300">
            <p class="text-[12px] font-bold text-primary truncate"><?= s(cv_captacion_label($r)) ?></p>
            <p class="text-[11px] text-secondary truncate mt-0.5"><?= s((string)($r['prop_nombre'] ?? '')) ?></p>
            <p class="mt-1"><?= cv_estado_badge((string)($r['estado'] ?? '')) ?></p>
          </a>
          <?php endforeach; ?>
          <?php if ($otrosAgg['n'] > count($otrosRows)): ?>
          <p class="text-[10.5px] text-slate-400 text-center py-1">+<?= $otrosAgg['n'] - count($otrosRows) ?> más</p>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
    <p class="text-[11px] text-secondary mt-1.5 flex items-center gap-1.5">
      <i data-lucide="move" class="w-3.5 h-3.5"></i>Arrastra una tarjeta a otra columna para cambiar su estado.<?php if ($otrosAgg['n'] > 0): ?>
      «Otros estados» recoge las liberadas y las que no tienen columna propia: se abren, pero no se arrastran.<?php endif; ?></p>
  </div>

  <!-- ── Vista tabla ──────────────────────────────────────────────────────── -->
  <div id="cv-guide-tabla" x-show="vista === 'tabla'" x-cloak class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-900 border-b border-slate-700"><tr>
          <th class="px-3 py-2 text-left"><input type="checkbox" data-cv-check-all title="Seleccionar todo" class="<?= htmlspecialchars(ui_field_classes('choice', 'md', 'auto'), ENT_QUOTES) ?>"></th>
          <?= cv_th_plain('') ?>
          <?= cv_th('propietario', 'Propietario', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('telefono', 'Teléfono', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('matricula', 'Matrícula', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('vehiculo', 'Vehículo', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('anio', 'Año', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('km', 'Km', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('precio', 'Precio pedido', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('acordado', 'Precio acordado', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('plataforma', 'Plataforma', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('comercial', 'Comercial', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('captacion', 'Captación', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th('modificacion', 'Modificada', $sortCol, $sortDir, $urlFn, '#cv-panel-region') ?>
          <?= cv_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$rows) echo cv_empty(16, 'No hay captaciones que coincidan con los filtros.', 'crosshair'); ?>
          <?php foreach ($rows as $r): ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2"><input type="checkbox" class="cv-row-check <?= htmlspecialchars(ui_field_classes('choice', 'md', 'auto'), ENT_QUOTES) ?>" value="<?= (int)$r['id'] ?>"></td>
            <td class="px-3 py-2"><?= cv_semaforo_dot($r) ?></td>
            <td class="px-3 py-2">
              <a href="<?= s($fichaUrl($r)) ?>" hx-get="<?= s($fichaUrl($r)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 class="font-semibold text-primary hover:text-indigo-700 hover:underline block truncate" style="max-width:190px"
                 title="<?= s((string)($r['prop_nombre'] ?? '')) ?>"><?= s((string)($r['prop_nombre'] ?: '—')) ?></a>
              <?php if (!empty($r['poblacion']) || !empty($r['provincia'])): ?>
              <p class="text-[11px] text-secondary truncate" style="max-width:190px"><?= s(trim((string)($r['poblacion'] ?? '') . ' ' . (string)($r['provincia'] ?? ''))) ?></p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php $tel = trim((string)($r['prop_tel1'] ?? '')); if ($tel !== ''): ?>
              <a href="tel:<?= s(cv_norm_tel($tel)) ?>" hx-boost="false"
                 class="font-mono text-[12.5px] text-primary hover:text-indigo-700 hover:underline"><?= s($tel) ?></a>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
              <?php if (!empty($dupAviso[(int)$r['id']])): /* mismo aviso que en Scrapeados */ ?>
              <div class="mt-0.5"><?= cv_dup_chip((int)$r['id'], (string)($r['prop_tel1'] ?? ''), (string)($r['prop_tel2'] ?? '')) ?></div>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <a href="<?= s($fichaUrl($r)) ?>" hx-get="<?= s($fichaUrl($r)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 class="font-mono text-[12.5px] font-bold text-indigo-700 hover:underline"><?= s((string)($r['matricula'] ?: '#' . (int)$r['id'])) ?></a>
              <?php $chipInact = cv_inactividad_chip($r); if ($chipInact !== ''): ?><div class="mt-0.5"><?= $chipInact ?></div><?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <p class="font-semibold text-primary"><?= s(trim((string)$r['marca'] . ' ' . (string)$r['modelo']) ?: '—') ?></p>
            </td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= !empty($r['anio']) ? (int)$r['anio'] : '—' ?></td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(cv_km($r['km'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap font-semibold text-primary"><?= s(cv_money($r['precio_pedido'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-emerald-700 font-semibold"><?= s(cv_money($r['precio_final'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= cv_opt_badge('plataforma', (string)($r['plataforma'] ?? '')) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (!empty($r['comercial_nombre'])): ?>
              <span class="inline-flex items-center gap-1.5 text-[12px] font-medium text-primary">
                <?= cv_avatar((string)$r['comercial_nombre'], 'w-5 h-5') ?><?= s((string)$r['comercial_nombre']) ?></span>
              <?php else: ?><span class="text-secondary text-xs">Sin asignar</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap"><?= cv_opt_badge('estado', (string)($r['estado'] ?? '')) ?></td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap text-[12px]"><?= s(cv_date_es($r['created_at'])) ?></td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap text-[12px]"><?= s(cv_ago($r['updated_at'] ?: $r['created_at'])) ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap"><?= $accionesFila($r) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= cv_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cv-panel-region', 'captaciones') ?>
  </div>

  <!-- ── Sección «En archivo» (siempre al final salvo que se incluyan arriba) ── -->
  <?php if ($archRows): ?>
  <div id="cv-guide-archivo" class="mt-4 bg-surface rounded-xl border border-blue-200 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 border-b border-blue-100 bg-blue-50/70">
      <p class="text-[12.5px] font-bold text-blue-800 flex items-center gap-1.5">
        <i data-lucide="archive" class="w-4 h-4"></i>En archivo
        <span class="px-1.5 py-0.5 rounded-full bg-white text-[10.5px] font-bold text-blue-700"><?= $archTotal ?></span></p>
      <div class="flex items-center gap-1.5">
        <a href="#" hx-get="<?= s($urlFn(['arch' => 1, 'p' => 1], [])) ?>" hx-target="#cv-panel-region" hx-swap="outerHTML"
           class="text-[11.5px] text-blue-700 hover:underline">Subirlas al listado</a>
        <a href="router.php?view=capt_archivo" hx-get="router.php?view=capt_archivo" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
           class="text-[11.5px] text-blue-700 hover:underline">Ver archivo completo →</a>
      </div>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <tbody>
          <?php foreach ($archRows as $r): ?>
          <tr class="border-b border-slate-100 hover:bg-blue-50/40 transition-colors">
            <td class="px-3 py-2 w-6"><?= cv_semaforo_dot($r) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <a href="<?= s($fichaUrl($r)) ?>" hx-get="<?= s($fichaUrl($r)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 class="font-mono text-[12.5px] font-bold text-blue-700 hover:underline"><?= s((string)($r['matricula'] ?: '#' . (int)$r['id'])) ?></a>
            </td>
            <td class="px-3 py-2"><span class="font-semibold text-primary"><?= s(trim((string)$r['marca'] . ' ' . (string)$r['modelo']) ?: '—') ?></span>
              <?php if (!empty($dupAviso[(int)$r['id']])): ?>
              <div class="mt-0.5"><?= cv_dup_chip((int)$r['id'], (string)($r['prop_tel1'] ?? ''), (string)($r['prop_tel2'] ?? ''), 'sm') ?></div>
              <?php endif; ?></td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap text-[12px]"><?= s(cv_money($r['precio_pedido'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-[12px] text-secondary">
              Archivada el <?= s(cv_date_es($r['archivado_en'])) ?>
              · <?= s((string)$r['archivado_tipo'] === 'manual' ? 'manual' : 'por inactividad') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= !empty($r['comercial_nombre']) ? cv_avatar((string)$r['comercial_nombre'], 'w-5 h-5') : '' ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap"><?= $accionesFila($r) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo cv_flash_toast($flash) . cv_saved_toast();
?>
<div data-module-root="captacion_vehiculos" hx-history="false">
  <style>
    [x-cloak]{display:none !important}
    /* La barra de selección múltiple la enseña/oculta cv_shared_js con la clase
       `hidden`; el display propio se fija aquí para no depender de que el
       Tailwind compilado del core incluya `flex` junto a `hidden`. */
    #cv-bulk-bar{display:none}
    #cv-bulk-bar:not(.hidden){display:flex;flex-wrap:wrap;align-items:center}
  </style>
  <?php
  $botonera = '<span id="cv-guide-nueva">' . cv_btn('router.php?view=capt_form', 'plus', 'Nueva captación') . '</span>'
            . '<span id="cv-guide-scrapeados">' . cv_btn('router.php?view=capt_scrapeados', 'inbox', 'Scrapeados', 'secondary') . '</span>'
            . cv_btn('router.php?view=capt_archivo', 'archive', 'Archivadas', 'secondary')
            . cv_btn_panel_metricas()
            . cv_btn('router.php?view=capt_ranking', 'trophy', 'Ranking', 'secondary')
            . '<span id="cv-guide-exportar">' . cv_export_menu('router.php?view=capt_panel&action=captacion_export', $filtrosActuales) . '</span>';
  if ($esAdmin) {
      $botonera .= '<span id="cv-guide-config"><a href="router.php?view=capt_config" hx-get="router.php?view=capt_config" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                      title="Configuración de captación" class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-300 bg-surface text-slate-500 hover:text-indigo-600 hover:border-indigo-300">
                      <i data-lucide="settings-2" class="w-4 h-4"></i></a></span>';
  }
  $botonera .= cv_guide_button('panel');
  echo cv_page_header('crosshair', 'Captaciones de vehículos',
      $esAdmin
        ? 'Oportunidades de compra de todos los comerciales: bloqueo por comercial, detección de duplicados y archivado automático'
        : 'Tus captaciones: las que das de alta y las que se te asignan desde Scrapeados, con tus propias métricas',
      $botonera);
  ?>

  <!-- Filtros FUERA de la región recargable: la búsqueda en vivo no pierde el
       foco. Sin el modificador `changed` (algunas versiones de htmx lo evalúan
       contra el <form>, que no tiene value, y cancelarían el evento) y con
       hx-sync=this:replace para que una pulsación nueva cancele la anterior.
       Sin hidden `view`: ya viaja en la URL del hx-get y se duplicaría. -->
  <form id="cv-panel-filters" hx-get="router.php?view=capt_panel" hx-target="#cv-panel-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input delay:400ms"
        hx-sync="this:replace"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1" style="min-width:230px">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <!-- padding-left inline: el Tailwind compilado del core no incluye pl-8 -->
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Matrícula, teléfono, propietario, marca o modelo…"
             style="padding-left:2.25rem"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pr-3">
    </div>
    <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <option value="_activas" <?= $estado === '_activas' ? 'selected' : '' ?>>Solo activas</option>
      <?php foreach ($estadosTodos as $ek => $eo): ?>
      <option value="<?= s($ek) ?>" <?= $estado === $ek ? 'selected' : '' ?>><?= s((string)$eo['etiqueta']) ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($esAdmin): /* Solo dirección elige comercial: el resto ve siempre el suyo. */ ?>
    <select name="com" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Comercial: todos</option>
      <?php foreach ($comerciales as $cm): ?>
      <option value="<?= (int)$cm['comercial_id'] ?>" <?= $comercial === (string)(int)$cm['comercial_id'] ? 'selected' : '' ?>>
        <?= s((string)($cm['comercial_nombre'] ?: cv_user_name((int)$cm['comercial_id']))) ?></option>
      <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <select name="plat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Plataforma: todas</option>
      <?php foreach ($plataformas as $pk => $po): ?>
      <option value="<?= s($pk) ?>" <?= $plataforma === $pk ? 'selected' : '' ?>><?= s((string)$po['etiqueta']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo: todos</option>
      <?php foreach ($tipos as $tk => $to): ?>
      <option value="<?= s($tk) ?>" <?= $tipo === $tk ? 'selected' : '' ?>><?= s((string)$to['etiqueta']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="prov" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Provincia: todas</option>
      <?php foreach ($provincias as $pv): ?>
      <option value="<?= s((string)$pv) ?>" <?= $provincia === (string)$pv ? 'selected' : '' ?>><?= s((string)$pv) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="marca" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Marca: todas</option>
      <?php foreach ($marcas as $mk): ?>
      <option value="<?= s((string)$mk) ?>" <?= $marca === (string)$mk ? 'selected' : '' ?>><?= s((string)$mk) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="prio" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Prioridad: todas</option>
      <?php foreach ($prioridades as $pk => $po): ?>
      <option value="<?= s($pk) ?>" <?= $prioridad === $pk ? 'selected' : '' ?>><?= s((string)$po['etiqueta']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="doc" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>" title="Estado del checklist de documentación">
      <option value="">Documentación: toda</option>
      <option value="completa" <?= $doc === 'completa' ? 'selected' : '' ?>>Completa</option>
      <option value="incompleta" <?= $doc === 'incompleta' ? 'selected' : '' ?>>Incompleta</option>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">Captada
      <input type="date" name="fd" value="<?= s($fd) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" title="Captada desde">
      –
      <input type="date" name="fh" value="<?= s($fh) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" title="Captada hasta">
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">€
      <input type="number" name="pmin" value="<?= s((string)($_GET['pmin'] ?? '')) ?>" placeholder="mín" min="0" step="100" style="width:5.5rem" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" title="Precio pedido mínimo">
      –
      <input type="number" name="pmax" value="<?= s((string)($_GET['pmax'] ?? '')) ?>" placeholder="máx" min="0" step="100" style="width:5.5rem" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" title="Precio pedido máximo">
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
      <input type="checkbox" name="arch" value="1" <?= $incArch ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>">Incluir archivadas
    </label>
    <?php if ($sinContacto): ?><input type="hidden" name="sc" value="1"><?php endif; ?>
    <?php if ($porArchivar): ?><input type="hidden" name="pa" value="1"><?php endif; ?>
  </form>

  <!-- Aviso persistente de resultado (lo pinta cvPanelAviso desde JS): vive
       FUERA de la región recargable para sobrevivir al swap que sigue a liberar
       o eliminar, que es justo cuando la fila desaparece de la lista. -->
  <div id="cv-panel-aviso" class="mb-3"></div>

  <div id="cv-pick-modal" data-core-pines-modal-root="1" data-core-pines-modal-dismissible="true"
       data-core-form-compat="off" hidden aria-hidden="true" class="core-pines-modal">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="cv-pick-title"
               aria-describedby="cv-pick-description" tabindex="-1"
               data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="flex items-start justify-between gap-3 px-5 py-4 border-b border-secondary/15">
          <div class="min-w-0">
            <h2 id="cv-pick-title" class="text-lg font-bold text-primary"></h2>
            <p id="cv-pick-description" class="mt-1 text-sm text-secondary"></p>
          </div>
        </header>
        <div class="core-pines-modal__body px-5 py-4">
          <div id="cv-pick-explanation" class="mb-3 text-sm text-secondary"></div>
          <div id="cv-pick-control"></div>
          <p id="cv-pick-note" class="mt-2 text-xs text-secondary" hidden></p>
        </div>
        <footer class="flex justify-end gap-2 px-5 py-4 border-t border-secondary/15">
          <button type="button" data-core-pines-modal-close="1" data-cv-pick-cancel
                  class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button>
          <button type="button" data-cv-pick-ok
                  class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Continuar</button>
        </footer>
      </section>
    </div>
  </div>

  <?= $regionHtml ?>
</div>

<script data-fragment-script="cv-guide-steps-panel">
window.cvGuideSteps = window.cvGuideSteps || {};
window.cvGuideSteps.panel = [
  { sel: null, title: 'Captaciones de vehículos', text: 'Aquí está toda la cartera de oportunidades de compra que localizan los comerciales en portales, redes y subastas. Cada captación pertenece a un comercial (bloqueo de captación) para que dos personas no trabajen al mismo propietario a la vez.' },
  { sel: '#cv-guide-kpis', title: 'Indicadores del mes', text: 'Seis métricas en vivo: nuevas del mes, activas, compradas del mes con su importe, sin contacto desde hace más de 7 días, a punto de archivarse por inactividad y contactos duplicados (captaciones que comparten teléfono con otra). Se calculan con los filtros que tengas puestos y, al pulsar una, la lista se filtra por ella.' },
  { sel: '#cv-panel-filters', title: 'Buscador y filtros', text: 'La búsqueda encuentra por matrícula (aunque la escribas con espacios o guiones), teléfono (con o sin prefijo), nombre del propietario, marca y modelo. Combínala con estado, comercial, plataforma, tipo, provincia, marca, prioridad, documentación, fechas y precio. Se actualiza sola, sin recargar.' },
  { sel: '#cv-guide-vista', title: 'Kanban o tabla', text: 'El kanban muestra el embudo por estados; la tabla, todas las columnas de un vistazo. Tu elección se recuerda en este navegador.' },
  { sel: '#cv-guide-kanban', title: 'Tablero kanban', text: 'Cada columna es un estado, con el número de captaciones y la suma de lo que piden los propietarios. Cada tarjeta muestra el propietario y su teléfono (pulsable para llamar), el chip rojo «Ya registrado» si ese número está repetido y los botones de ver ficha, editar y eliminar. Arrastra una tarjeta a otra columna para cambiar su estado: si el destino es «Cerrada · Rechazada» te pedirá el motivo, y si no puedes moverla la tarjeta vuelve sola a su sitio.' },
  { sel: '#cv-guide-tabla', title: 'Listado en tabla', text: 'Las dos primeras columnas son el propietario y su teléfono, para identificar el contacto de un vistazo; el teléfono es pulsable para llamar. Bajo el número aparece el chip rojo «Ya registrado» cuando ese teléfono ya está en el sistema (en otra captación —viva, liberada, archivada o en la bandeja de Scrapeados— o en un cliente del CRM): al pulsarlo se abre el mismo aviso que en Scrapeados, con quién la gestiona, desde cuándo, en qué estado está y acceso a la ficha existente. Ordena por cualquier columna pulsando su cabecera. El punto de color de la izquierda es el semáforo: verde libre o tuya, ámbar la lleva otro comercial, rojo cerrada, gris liberada y azul archivada.' },
  { sel: '#cv-guide-liberadas', title: 'Liberar y liberadas', text: 'En el menú «⋮» de cada fila, el administrador puede «Liberar captación»: deja de pertenecer a su comercial, pasa al estado «Liberada» y cualquiera puede reclamarla; al reclamarla vuelve al estado en el que estaba. Antes de liberar se te explica todo y se te pide el motivo, que queda en el historial. Como la captación cambia de estado, puede salir de la lista que tuvieras filtrada: el aviso que aparece después te lo dice y te lleva a la ficha, a reclamarla o a este acceso rápido «liberadas sin dueño». En el tablero las verás en la columna «Otros estados».' },
  { sel: '#cv-panel-aviso', title: 'Qué ha pasado con la fila', text: 'Aquí se explica el resultado de las acciones que sacan una captación de la lista (liberar o eliminar): qué implica, dónde está ahora y qué puedes hacer con ella. Al eliminar —que siempre es baja lógica: se quita de las listas pero no se borra, y queda auditado quién lo hizo— este aviso ofrece «Deshacer» para recuperarla al instante.' },
  { sel: '#cv-bulk-bar', title: 'Acciones masivas', text: 'Marca las casillas de varias filas y aparecerá esta barra para cambiar el estado o la prioridad de todas a la vez, archivarlas o exportar solo esa selección. Las captaciones que no puedas editar se saltan sin fallar.' },
  { sel: '#cv-guide-archivo', title: 'En archivo', text: 'Las captaciones archivadas nunca desaparecen del panel: se muestran al final en esta sección. Puedes subirlas al listado principal con «Incluir archivadas» o abrir el archivo completo.' },
  { sel: '#cv-guide-nueva', title: 'Nueva captación', text: 'Da de alta una oportunidad. Al teclear el teléfono o la matrícula el sistema comprueba en vivo si ya existe y avisa antes de que pierdas tiempo trabajando un duplicado.' },
  { sel: '#cv-guide-scrapeados', title: 'Scrapeados', text: 'La bandeja de lo que entra por el importador del scrapper sin un agente asignado que el sistema reconozca: esas captaciones no tienen dueño y esperan ahí. Verás nombre, teléfono, coche y fecha de entrada, con aviso rojo si ese teléfono ya está en el sistema, y podrás repartirlas a un comercial (una a una o varias a la vez).' },
  { sel: '#cv-guide-exportar', title: 'Exportar', text: 'Descarga el listado con los filtros aplicados en CSV, Excel o PDF, eligiendo el periodo (mes, año, rango o los filtros actuales).' },
  { sel: '#cv-guide-config', title: 'Configuración', text: 'El engranaje (solo administrador) abre los campos y bloques de la ficha, los desplegables, el checklist de documentación, los ajustes de archivado y duplicados y los perfiles de configuración.' }
];
</script>
<?= cv_guide_engine_js() ?>
<?= cv_shared_js() ?>
<script data-fragment-script="cv-panel">
window.cvMotivosRechazo = <?= json_encode(array_map(fn($o) => ['k' => (string)$o['clave'], 'l' => (string)$o['etiqueta']], array_values($motivos)), JSON_UNESCAPED_UNICODE) ?>;
window.cvEstadosKanban = <?= json_encode(array_map(fn($k) => ['k' => (string)$k, 'l' => (string)$estadosKanban[$k]['etiqueta']], array_keys($estadosKanban)), JSON_UNESCAPED_UNICODE) ?>;
window.cvPrioridades = <?= json_encode(array_map(fn($o) => ['k' => (string)$o['clave'], 'l' => (string)$o['etiqueta']], array_values($prioridades)), JSON_UNESCAPED_UNICODE) ?>;
(function () {
  if (window.__cvPanelInit) return;
  window.__cvPanelInit = true;

  var ACTION = function (a) { return 'router.php?view=capt_panel&action=' + a; };
  function reload() { cvReload('#cv-panel-region'); }

  var pickModal = document.getElementById('cv-pick-modal');
  var pickTitle = document.getElementById('cv-pick-title');
  var pickDescription = document.getElementById('cv-pick-description');
  var pickExplanation = document.getElementById('cv-pick-explanation');
  var pickControl = document.getElementById('cv-pick-control');
  var pickNote = document.getElementById('cv-pick-note');
  var pickOk = pickModal && pickModal.querySelector('[data-cv-pick-ok]');
  var pickCancel = pickModal && pickModal.querySelector('[data-cv-pick-cancel]');
  var pickCallback = null;
  var pickCancelNotifies = false;

  if (pickModal && window.CorePines && typeof window.CorePines.mountModals === 'function') {
    window.CorePines.mountModals(pickModal.parentNode || document);
  }

  function resetPicker() {
    pickCallback = null;
    pickCancelNotifies = false;
    if (pickTitle) pickTitle.textContent = '';
    if (pickDescription) pickDescription.textContent = '';
    if (pickExplanation) pickExplanation.replaceChildren();
    if (pickControl) pickControl.replaceChildren();
    if (pickNote) { pickNote.textContent = ''; pickNote.hidden = true; }
    if (pickOk) pickOk.textContent = 'Continuar';
  }

  function closePicker(notifyCancel) {
    var callback = pickCallback;
    var notify = notifyCancel && pickCancelNotifies;
    resetPicker();
    if (pickModal && window.CorePines) window.CorePines.closeModal(pickModal);
    if (notify && typeof callback === 'function') callback(null);
  }

  if (pickCancel) pickCancel.addEventListener('click', function () { closePicker(true); });
  if (pickModal) pickModal.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') resetPicker();
  });
  if (pickOk) pickOk.addEventListener('click', function () {
    var field = pickModal && pickModal.querySelector('[data-cv-pick]');
    if (!field) return;
    var value = String(field.value || '').trim();
    var callback = pickCallback;
    resetPicker();
    if (pickModal && window.CorePines) window.CorePines.closeModal(pickModal);
    if (typeof callback === 'function') callback(value);
  });

  function openPicker(titulo, texto, control, okLabel, cb, notifyCancel, explanation, note) {
    if (!pickModal || !pickTitle || !pickDescription || !pickControl || !pickOk || !window.CorePines) return;
    if (!pickModal.hidden) closePicker(false);
    pickTitle.textContent = String(titulo || '');
    pickDescription.textContent = String(texto || '');
    pickExplanation.replaceChildren();
    if (Array.isArray(explanation) && explanation.length) {
      var list = document.createElement('ul');
      list.className = 'list-disc pl-5 space-y-1';
      explanation.forEach(function (line) {
        var item = document.createElement('li');
        item.textContent = String(line || '');
        list.appendChild(item);
      });
      pickExplanation.appendChild(list);
    } else if (explanation) {
      var paragraph = document.createElement('p');
      paragraph.textContent = String(explanation);
      pickExplanation.appendChild(paragraph);
    }
    pickControl.replaceChildren();
    pickControl.appendChild(control);
    pickNote.textContent = String(note || '');
    pickNote.hidden = !note;
    pickOk.textContent = String(okLabel || 'Continuar');
    pickCallback = typeof cb === 'function' ? cb : null;
    pickCancelNotifies = !!notifyCancel;
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(control);
    window.CorePines.openModal(pickModal, { initialFocus: '[data-cv-pick]' });
  }

  // ── Barrido de archivado perezoso: como mucho una vez al día y sin bloquear
  //    el render (se lanza en cuanto el navegador queda libre).
  function barrido() {
    var hoy = new Date().toISOString().slice(0, 10), marca = null;
    try { marca = localStorage.getItem('cvBarrido'); } catch (e) { return; }
    if (marca === hoy) return;
    try { localStorage.setItem('cvBarrido', hoy); } catch (e) {}
    cvPost(ACTION('archivo_barrido'), {}, function (j) {
      if (j && j.ok && ((j.archivadas || 0) + (j.avisadas || 0)) > 0) reload();
    });
  }
  if (window.requestIdleCallback) requestIdleCallback(barrido, { timeout: 4000 });
  else setTimeout(barrido, 1500);

  // ── Selector genérico en modal (estado, prioridad, motivo de rechazo) ──────
  function pedirOpcion(titulo, texto, opciones, okLabel, cb) {
    var label = document.createElement('label');
    label.htmlFor = 'cv-pick-select';
    label.className = '<?php echo s(ui_field_label_classes()); ?>';
    label.textContent = 'Opción';
    var select = document.createElement('select');
    select.id = 'cv-pick-select';
    select.setAttribute('data-cv-pick', '');
    select.setAttribute('data-core-select', '');
    select.setAttribute('data-core-select-engine', 'native');
    select.className = '<?php echo s(ui_field_classes('select')); ?>';
    (Array.isArray(opciones) ? opciones : []).forEach(function (o) {
      var option = document.createElement('option');
      option.value = String(o && o.k != null ? o.k : '');
      option.textContent = String(o && o.l != null ? o.l : '');
      select.appendChild(option);
    });
    label.appendChild(select);
    openPicker(titulo, texto, label, okLabel, cb, true);
  }
  window.cvPanelPick = pedirOpcion;

  function pedirMotivo(cb) {
    if (!window.cvMotivosRechazo || !window.cvMotivosRechazo.length) { cb('otro'); return; }
    pedirOpcion('¿Por qué se rechaza?', 'Al cerrar una captación como rechazada hay que dejar constancia del motivo.',
                window.cvMotivosRechazo, 'Rechazar', cb);
  }

  // ── Cambio de estado (kanban y acciones) ──────────────────────────────────
  function cambiarEstado(id, estado, extra, onOk, onFail) {
    var datos = { id: id, estado: estado };
    Object.keys(extra || {}).forEach(function (k) { datos[k] = extra[k]; });
    cvPost(ACTION('captacion_estado'), datos, function (j) {
      if (j && j.ok) { if (onOk) onOk(j); } else if (onFail) onFail(j);
    });
  }

  function euros(n) {
    try { return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; }
    catch (e) { return n.toFixed(2) + ' €'; }
  }
  /**
   * Ajuste EXACTO de la cabecera de una columna al mover una tarjeta: el
   * recuento del servidor es global (sin los filtros del panel), así que las
   * cabeceras se recalculan con el delta local, que siempre coincide con lo que
   * el usuario está viendo. Las cifras del servidor (j.counts) quedan como red
   * de seguridad para las columnas que no tengan delta.
   */
  function ajustarColumna(estado, deltaN, deltaImporte) {
    var c = document.querySelector('[data-cv-col-count="' + estado + '"]');
    if (c) c.textContent = Math.max(0, (parseInt(c.textContent, 10) || 0) + deltaN);
    var sm = document.querySelector('[data-cv-col-sum="' + estado + '"]');
    if (sm) {
      var v = (parseFloat(sm.getAttribute('data-cv-sum-val')) || 0) + deltaImporte;
      if (v < 0) v = 0;
      sm.setAttribute('data-cv-sum-val', v);
      sm.textContent = euros(v) + ' pedido';
    }
  }

  // ── Drag & drop HTML5 nativo (sin librerías) ──────────────────────────────
  var arrastrada = null, origenCol = null, origenSig = null;

  document.addEventListener('dragstart', function (e) {
    var card = e.target && e.target.closest ? e.target.closest('[data-cv-card]') : null;
    if (!card || card.getAttribute('draggable') !== 'true') return;
    arrastrada = card;
    origenCol  = card.closest('[data-cv-col]');
    origenSig  = card.nextElementSibling;
    card.style.opacity = '.45';
    try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', card.getAttribute('data-cv-id')); } catch (err) {}
  });

  document.addEventListener('dragend', function () {
    if (arrastrada) arrastrada.style.opacity = '';
  });

  document.addEventListener('dragover', function (e) {
    if (!arrastrada) return;
    var col = e.target && e.target.closest ? e.target.closest('[data-cv-col]') : null;
    if (!col) return;
    e.preventDefault();
    try { e.dataTransfer.dropEffect = 'move'; } catch (err) {}
    col.style.outline = '2px dashed #6366f1';
    col.style.outlineOffset = '-2px';
  });

  document.addEventListener('dragleave', function (e) {
    var col = e.target && e.target.closest ? e.target.closest('[data-cv-col]') : null;
    if (col && !col.contains(e.relatedTarget)) { col.style.outline = ''; }
  });

  document.addEventListener('drop', function (e) {
    var col = e.target && e.target.closest ? e.target.closest('[data-cv-col]') : null;
    if (!col || !arrastrada) return;
    e.preventDefault();
    col.style.outline = '';
    var card = arrastrada, desde = origenCol, sig = origenSig;
    arrastrada = null;
    card.style.opacity = '';
    var destino = col.getAttribute('data-cv-col');
    if (!desde || desde === col) return;

    // Movimiento optimista: la tarjeta salta ya de columna y, si el servidor lo
    // rechaza, se devuelve exactamente a su posición anterior.
    var contenedor = col.querySelector('[data-cv-cards]');
    if (contenedor) contenedor.appendChild(card);
    var revertir = function () {
      var origen = desde.querySelector('[data-cv-cards]');
      if (!origen) return;
      if (sig && sig.parentNode === origen) origen.insertBefore(card, sig); else origen.appendChild(card);
    };
    var id = parseInt(card.getAttribute('data-cv-id'), 10);
    var precio = parseFloat(card.getAttribute('data-cv-precio')) || 0;
    var origen = desde.getAttribute('data-cv-col');

    var lanzar = function (extra) {
      cambiarEstado(id, destino, extra, function (j) {
        card.setAttribute('data-cv-estado', destino);
        var chip = card.querySelector('[data-cv-chip]');
        if (chip && typeof j.chip === 'string') chip.innerHTML = j.chip;
        ajustarColumna(origen, -1, -precio);
        ajustarColumna(destino, 1, precio);
        if (window.cvIcons) cvIcons();
      }, function () { revertir(); });
    };
    if (destino === 'rechazada') {
      pedirMotivo(function (motivo) {
        if (!motivo) { revertir(); return; }
        lanzar({ motivo_rechazo: motivo });
      });
    } else {
      lanzar({});
    }
  });

  // ── Acciones por fila ─────────────────────────────────────────────────────
  window.cvPanelArchivar = function (id, label) {
    pedirOpcion('Archivar captación', 'Se archivará <strong>' + label + '</strong>. Indica el motivo (queda en el historial).',
      [{ k: 'sin_interes', l: 'El propietario ya no está interesado' },
       { k: 'no_localizable', l: 'No se consigue contactar' },
       { k: 'fuera_de_perfil', l: 'No encaja con lo que compramos' },
       { k: 'duplicada', l: 'Está duplicada' },
       { k: 'otro', l: 'Otro motivo' }],
      'Archivar', function (motivo) {
        if (!motivo) return;
        cvPost(ACTION('captacion_archivar'), { id: id, motivo: motivo }, function (j) { if (j && j.ok) reload(); });
      });
  };

  // ── Aviso persistente del resultado ───────────────────────────────────────
  // Liberar o eliminar saca la fila de la lista filtrada: sin esto el usuario
  // solo ve que «ha desaparecido». El aviso vive fuera de la región recargable,
  // explica qué ha pasado y ofrece a dónde ir (ficha, reclamarla, deshacer).
  function cvPanelAviso(o) {
    var cont = document.getElementById('cv-panel-aviso');
    if (!cont) return null;
    var col = { ok: ['#ecfdf5', '#a7f3d0', '#065f46'], warn: ['#fffbeb', '#fde68a', '#92400e'],
                info: ['#eff6ff', '#bfdbfe', '#1e40af'] }[o.tipo || 'ok'];
    cont.innerHTML = '';
    var caja = document.createElement('div');
    caja.style.cssText = 'display:flex;flex-wrap:wrap;align-items:flex-start;gap:10px;border:1px solid ' + col[1]
                       + ';background:' + col[0] + ';color:' + col[2] + ';border-radius:12px;padding:10px 12px';
    var txt = document.createElement('div');
    txt.style.cssText = 'flex:1;min-width:220px';
    var t1 = document.createElement('p');
    t1.style.cssText = 'font-size:12.5px;font-weight:700;margin:0';
    t1.textContent = o.titulo || '';
    var t2 = document.createElement('p');
    t2.style.cssText = 'font-size:12px;margin:2px 0 0;line-height:1.45';
    t2.textContent = o.texto || '';
    txt.appendChild(t1); txt.appendChild(t2);
    if (o.extra) {
      var t3 = document.createElement('p');
      t3.style.cssText = 'font-size:12px;margin:4px 0 0;line-height:1.45;font-weight:600';
      t3.textContent = o.extra;
      txt.appendChild(t3);
    }
    caja.appendChild(txt);
    var acc = document.createElement('div');
    acc.style.cssText = 'display:flex;flex-wrap:wrap;align-items:center;gap:6px';
    (o.acciones || []).forEach(function (a) {
      var b;
      if (a.url) {
        b = document.createElement('a');
        b.setAttribute('href', a.url);
        b.setAttribute('hx-get', a.url);
        b.setAttribute('hx-target', '#main-content');
        b.setAttribute('hx-swap', 'innerHTML');
        b.setAttribute('hx-push-url', 'true');
      } else {
        b = document.createElement('button');
        b.type = 'button';
        b.onclick = a.onClick;
      }
      b.textContent = a.label;
      b.style.cssText = 'display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:8px;'
                      + 'border:1px solid ' + col[1] + ';background:#fff;color:' + col[2]
                      + ';font-size:12px;font-weight:600;cursor:pointer;text-decoration:none';
      if (a.ref) o[a.ref] = b;
      acc.appendChild(b);
    });
    var cerrar = document.createElement('button');
    cerrar.type = 'button';
    cerrar.textContent = '×';
    cerrar.setAttribute('aria-label', 'Cerrar aviso');
    cerrar.style.cssText = 'background:none;border:0;color:inherit;font-size:16px;line-height:1;cursor:pointer;opacity:.6';
    cerrar.onclick = function () { cont.innerHTML = ''; };
    acc.appendChild(cerrar);
    caja.appendChild(acc);
    cont.appendChild(caja);
    if (window.htmx) { try { htmx.process(cont); } catch (e) {} }
    if (o.segundos) setTimeout(function () { if (cont.firstChild === caja) cont.innerHTML = ''; }, o.segundos * 1000);
    return caja;
  }
  window.cvPanelAviso = cvPanelAviso;

  /** Recarga la región y ejecuta cb cuando el swap ha terminado (o al agotar el plazo). */
  function reloadThen(cb) {
    var hecho = false;
    var fin = function () {
      if (hecho) return;
      hecho = true;
      document.body.removeEventListener('htmx:afterSettle', fin);
      setTimeout(cb, 20);
    };
    document.body.addEventListener('htmx:afterSettle', fin);
    reload();
    setTimeout(fin, 1800);
  }

  /** ¿Sigue la captación visible en la región tras recargarla? */
  function filaVisible(id) {
    var reg = document.getElementById('cv-panel-region');
    if (!reg) return true;
    return !!(reg.querySelector('[data-cv-id="' + id + '"]')
           || reg.querySelector('.cv-row-check[value="' + id + '"]'));
  }

  /** Etiqueta legible del filtro de estado activo (para explicar por qué ya no sale). */
  function filtroEstadoLabel() {
    var sel = document.querySelector('#cv-panel-filters [name="estado"]');
    if (!sel || !sel.value) return '';
    return sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : sel.value;
  }

  /** Aplica el filtro de estado «liberada» a la región. */
  function verLiberadas() {
    var reg = document.getElementById('cv-panel-region');
    var base = (reg && reg.getAttribute('data-url')) || 'router.php?view=capt_panel&partial=table';
    // Reescritura con URLSearchParams: manipular la query a golpe de expresión
    // regular deja «?&» o «&&» según qué parámetro se quite y rompe el hx-get.
    var corte = base.indexOf('?');
    var qs = new URLSearchParams(corte === -1 ? '' : base.slice(corte + 1));
    ['sc', 'pa', 'arch'].forEach(function (k) { qs.delete(k); });
    qs.set('view', 'capt_panel');
    qs.set('partial', 'table');
    qs.set('estado', 'liberada');
    qs.set('p', '1');
    var url = (corte === -1 ? base : base.slice(0, corte)) + '?' + qs.toString();
    var sel = document.querySelector('#cv-panel-filters [name="estado"]');
    if (sel) sel.value = 'liberada';
    if (window.htmx) htmx.ajax('GET', url, { target: '#cv-panel-region', swap: 'outerHTML' });
  }
  window.cvPanelVerLiberadas = verLiberadas;

  /** Modal con explicación larga + campo de motivo libre. */
  function pedirTexto(titulo, explicacion, placeholder, okLabel, cb) {
    var label = document.createElement('label');
    label.htmlFor = 'cv-pick-text';
    label.className = '<?php echo s(ui_field_label_classes()); ?>';
    label.textContent = 'Motivo';
    var textarea = document.createElement('textarea');
    textarea.id = 'cv-pick-text';
    textarea.setAttribute('data-cv-pick', '');
    textarea.rows = 2;
    textarea.placeholder = String(placeholder || '');
    textarea.className = '<?php echo s(ui_field_classes('textarea')); ?>';
    label.appendChild(textarea);
    openPicker(titulo, 'Indica el motivo antes de continuar.', label, okLabel, cb, false, explicacion,
      'El motivo y quién lo hace quedan registrados en el historial de la captación.');
  }
  window.cvPanelPedirTexto = pedirTexto;

  window.cvPanelReclamar = function (id, label) {
    cvConfirm('Vas a reclamar <strong>' + label + '</strong>. Pasará a ser tuya, volverá al estado que tenía antes de liberarse y se avisará al comercial anterior.',
      function () {
        cvPost(ACTION('captacion_reclamar'), { id: id }, function (j) {
          if (!j || !j.ok) return;
          reloadThen(function () {
            var visible = filaVisible(id), fEst = filtroEstadoLabel();
            cvPanelAviso({
              tipo: 'ok',
              titulo: j.titulo || 'Captación reclamada',
              texto: j.detalle || j.msg || '',
              extra: visible ? '' : ('Ya no aparece en esta lista porque el filtro de estado es «' + fEst + '»'
                                     + (j.estado_label ? ', y ahora está en «' + j.estado_label + '»' : '') + '.'),
              acciones: [{ label: 'Ver ficha', url: j.url || ('router.php?view=capt_ficha&id=' + id) }],
              segundos: 25
            });
          });
        });
      },
      { title: '¿Reclamar captación?', okLabel: 'Sí, reclamar', danger: false });
  };

  window.cvPanelLiberar = function (id, label) {
    pedirTexto('¿Liberar ' + String(label || '') + '?',
      ['Deja de pertenecer a su comercial.', 'Pasa al estado «Liberada».',
       'Cualquier comercial puede reclamarla.', 'Al reclamarla, vuelve al estado en el que estaba.'],
      'Motivo de la liberación (opcional)', 'Sí, liberar',
      function (motivo) {
        cvPost(ACTION('captacion_liberar'), { id: id, motivo: motivo || '' }, function (j) {
          if (!j || !j.ok) return;
          reloadThen(function () {
            var visible = filaVisible(id), fEst = filtroEstadoLabel();
            var extra = '';
            if (!visible) {
              extra = fEst
                ? ('Ya no aparece en esta lista porque el filtro de estado es «' + fEst
                   + '»: la encontrarás en el filtro «Liberadas» y, en el tablero, en la columna «Otros estados».')
                : 'En el tablero está en la columna «Otros estados»; en la tabla, con el estado «Liberada».';
            }
            cvPanelAviso({
              tipo: 'warn',
              titulo: j.titulo || 'Liberada: ya no la lleva nadie',
              texto: j.detalle || j.msg || '',
              extra: extra,
              acciones: [
                { label: 'Ver ficha', url: j.url || ('router.php?view=capt_ficha&id=' + id) },
                { label: 'Reclamarla', onClick: function () { window.cvPanelReclamar(id, label); } },
                { label: 'Ver liberadas', onClick: verLiberadas }
              ]
            });
          });
        });
      });
  };

  window.cvPanelTraspaso = function (id, label) {
    cvConfirm('Se enviará una solicitud de traspaso de <strong>' + label + '</strong> a su comercial y al administrador.',
      function () { cvPost(ACTION('traspaso_solicitar'), { id: id, motivo: 'Solicitado desde el panel de captaciones' }); },
      { title: '¿Solicitar traspaso?', okLabel: 'Sí, solicitar', danger: false });
  };

  window.cvPanelEliminar = function (id, label) {
    cvConfirm('Se quitará <strong>' + label + '</strong> de todas las listas. No se borra de verdad: '
            + 'es una baja lógica, su historial se conserva íntegro, queda registrado en la auditoría quién la ha eliminado '
            + 'y un administrador puede recuperarla (te ofreceremos deshacerlo justo después).',
      function () {
        cvPost(ACTION('captacion_delete'), { id: id }, function (j) {
          if (!j || !j.ok) return;
          reloadThen(function () {
            var acciones = [];
            if (j.puede_restaurar) {
              acciones.push({ label: 'Deshacer', onClick: function () {
                cvPost(ACTION('captacion_restaurar'), { id: id }, function (r) {
                  if (!r || !r.ok) return;
                  reloadThen(function () {
                    cvPanelAviso({
                      tipo: 'ok',
                      titulo: r.titulo || 'Eliminación deshecha',
                      texto: r.detalle || r.msg || '',
                      acciones: [{ label: 'Ver ficha', url: r.url || ('router.php?view=capt_ficha&id=' + id) }],
                      segundos: 20
                    });
                  });
                });
              } });
            }
            // El aviso se retira solo al cabo de un minuto; mientras esté a la
            // vista, «Deshacer» sigue disponible (es el único camino de vuelta
            // desde la interfaz, así que no se caduca antes que el aviso).
            cvPanelAviso({
              tipo: 'info',
              titulo: j.titulo || 'Captación eliminada',
              texto: j.detalle || j.msg || '',
              extra: 'Se ha quitado de esta lista y de todas las demás.',
              acciones: acciones,
              segundos: 60
            });
          });
        });
      },
      { title: '¿Eliminar captación?', okLabel: 'Sí, eliminar' });
  };

  // ── Acciones masivas (la barra la muestra/oculta cv_shared_js) ─────────────
  function seleccion() {
    var ids = window.cvSelectedIds ? cvSelectedIds() : [];
    if (!ids.length) { cvToast('No has seleccionado ninguna captación.', 'error'); return null; }
    return ids;
  }
  function bulk(accion, datos, cb) {
    var ids = seleccion();
    if (!ids) return;
    datos = datos || {};
    datos.accion = accion;
    datos.ids = ids;
    cvPost(ACTION('captacion_bulk'), datos, function (j) { if (j && j.ok) { reload(); } if (cb) cb(j); });
  }
  window.cvBulkEstado = function () {
    if (!seleccion()) return;
    pedirOpcion('Cambiar el estado', 'Se aplicará a las captaciones seleccionadas que puedas editar; el resto se saltan.',
      window.cvEstadosKanban || [], 'Aplicar', function (estado) {
        if (!estado) return;
        if (estado === 'rechazada') {
          pedirMotivo(function (m) { if (m) bulk('estado', { estado: estado, motivo_rechazo: m }); });
        } else {
          bulk('estado', { estado: estado });
        }
      });
  };
  window.cvBulkPrioridad = function () {
    if (!seleccion()) return;
    pedirOpcion('Cambiar la prioridad', 'Se aplicará a las captaciones seleccionadas que puedas editar.',
      window.cvPrioridades || [], 'Aplicar', function (p) { if (p) bulk('prioridad', { prioridad: p }); });
  };
  window.cvBulkArchivar = function () {
    var ids = seleccion();
    if (!ids) return;
    cvConfirm('Se archivarán <strong>' + ids.length + '</strong> captaciones. Podrás reactivarlas desde el archivo.',
      function () { bulk('archivar', { motivo: 'Archivado masivo desde el panel' }); },
      { title: '¿Archivar la selección?', okLabel: 'Sí, archivar' });
  };
  window.cvBulkExport = function () {
    var ids = seleccion();
    if (!ids) return;
    // Descarga directa: un form POST a target=_blank evita tener que manejar el
    // binario del XLSX/CSV desde fetch.
    var f = document.createElement('form');
    f.method = 'POST';
    f.action = ACTION('captacion_export');
    f.target = '_blank';
    f.style.display = 'none';
    var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
    ids.forEach(function (id) { add('ids[]', id); });
    add('format', 'xls');
    add('period', 'all');
    document.body.appendChild(f);
    f.submit();
    setTimeout(function () { f.remove(); }, 1000);
  };

  // ── Antirrebote de peticiones redundantes del formulario de filtros ───────
  var ultimaQuery = null;
  document.body.addEventListener('htmx:configRequest', function (evt) {
    var d = evt.detail || {};
    if (!d.elt || d.elt.id !== 'cv-panel-filters') return;
    var pares = Object.keys(d.parameters || {}).sort().map(function (k) { return k + '=' + d.parameters[k]; }).join('&');
    if (pares === ultimaQuery) { evt.preventDefault(); return; }
    ultimaQuery = pares;
  });

  // Tras cada swap, sincronizar los campos del filtro con la URL viva de la
  // región (los KPIs y los chips cambian estado/fechas/sc/pa por su cuenta).
  document.body.addEventListener('htmx:afterSettle', function () {
    var reg = document.getElementById('cv-panel-region');
    var form = document.getElementById('cv-panel-filters');
    if (!reg || !form) return;
    var qs = new URLSearchParams((reg.getAttribute('data-url') || '').split('?')[1] || '');
    ['estado', 'com', 'plat', 'tipo', 'prov', 'marca', 'prio', 'doc', 'fd', 'fh', 'pmin', 'pmax'].forEach(function (k) {
      var el = form.querySelector('[name="' + k + '"]');
      if (el && el !== document.activeElement) el.value = qs.get(k) || '';
    });
    var arch = form.querySelector('[name="arch"]');
    if (arch) arch.checked = qs.get('arch') === '1';
    ['sc', 'pa'].forEach(function (k) {
      var el = form.querySelector('input[type=hidden][name="' + k + '"]');
      if (qs.get(k) === '1') {
        if (!el) { el = document.createElement('input'); el.type = 'hidden'; el.name = k; form.appendChild(el); }
        el.value = '1';
      } else if (el) { el.remove(); }
    });
  });
})();
</script>
