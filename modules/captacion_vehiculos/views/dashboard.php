<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Panel de métricas (capt_dashboard).
 *
 * Cuadro de mando del jefe de compras: KPIs del periodo (mes en curso por
 * defecto, con selector día / semana / mes / año / rango personalizado) y
 * gráficas de la actividad de captación.
 *
 * Patrón de la vista (BUILD_SPEC §1.4): el formulario de periodo vive FUERA de
 * la región recargable (#cv-dash-region) y la repinta por HTMX con ?partial=1,
 * así el selector nunca pierde el foco ni el valor.
 *
 * Todos los KPIs son enlaces al panel de captaciones con el filtro equivalente
 * ya aplicado (o al archivo, cuando la métrica vive allí).
 *
 * Gráficas: renderer único del core (`CRMECharts`, markup declarativo
 * data-crm-chart="echarts"). Si el runtime no está disponible —módulo servido
 * sin los assets del core, red caída o navegador sin JS— cada gráfica degrada a
 * un diagrama de barras HTML/CSS accesible con los mismos datos y colores, y
 * NUNCA a un hueco vacío.
 *
 * Los colores salen de las propias opciones configurables (cv_opciones), de
 * modo que las gráficas concuerdan con los chips del resto del módulo.
 *
 * SQL portable (cv_sql_month_expr / cv_sql_year_expr / cv_sql_datediff) y
 * fechas del negocio con cv_now()/cv_today().
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
cv_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === '1';
$pdo     = $GLOBALS['pdo'];
$esAdmin = cv_es_admin();
$miId    = cv_current_user_id();

// ═══════════════════════════════════════════════════════════════════════════
// ÁMBITO DEL PANEL · Administración vs. Comercial
// ═══════════════════════════════════════════════════════════════════════════
// «Administración» mide la empresa entera (todos los comerciales) y añade los
// indicadores que solo le importan a quien dirige: reparto de carga, cola de
// scrapeados sin asignar, traspasos pendientes y la tabla del equipo.
// «Comercial» mide UNA sola persona: todas las cifras, listas, gráficas y
// enlaces salen filtrados por su comercial_id, de modo que lo que ve coincide
// exactamente con su propia operativa y sus seguimientos.
//
// CADA ÁMBITO ES UNA VISTA CON PERMISO PROPIO, concedible por grupo desde el
// core (Configuración → Módulos): `metrica_admin` para la pestaña de
// Administración y `metrica_comercial` para la de Comercial. Quien no tenga
// concedida la de administración no ve esa pestaña, no puede entrar por URL
// (la vista corta con su cv_require) y tampoco puede elegir a otro comercial:
// se ve únicamente a sí mismo, sin mezclarse con sus compañeros.
$puedeAdmin = cv_puede_vista('metrica_admin');
$puedeCom   = cv_puede_vista('metrica_comercial');

// SIN NINGUNO DE LOS DOS PERMISOS NO HAY PANEL. Es el cierre imprescindible:
// esta misma vista se sirve también por `capt_dashboard` (el botón «Panel» de
// toda la vida), así que quien tuviera ese permiso antiguo entraba y veía el
// ámbito comercial aunque su grupo tuviera `metrica_comercial.ver` en NO. El
// permiso de los ámbitos manda SIEMPRE, se entre por donde se entre.
if (!$puedeAdmin && !$puedeCom) {
    http_response_code(403);
    echo '<div class="p-6"><div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[13px] text-red-700">'
       . '<strong>Sin permiso para ver las métricas de captación.</strong><br>'
       . 'Tu grupo no tiene concedida ninguna de las dos pantallas de métricas '
       . '(«Panel · Métricas de administración» o «Panel · Métricas del comercial»). '
       . 'Pídeselo a un administrador del CRM.</div></div>';
    return;
}

// Vista por la que se ha entrado: capt_dashboard (el botón «Panel» de siempre)
// o una de las dos vistas de ámbito. Manda en los enlaces de recarga parcial.
// Si se entró por la vista antigua, se conmuta a la del ámbito que sí tiene
// concedido: así los enlaces de recarga y las pestañas ya viajan con permiso.
$vistaActual = (string)($_GET['view'] ?? 'capt_dashboard');
if (!in_array($vistaActual, ['capt_dashboard', 'metrica_admin', 'metrica_comercial'], true)) {
    $vistaActual = 'capt_dashboard';
}

$ambito = (string)($_GET['ambito'] ?? '');
if (!in_array($ambito, ['admin', 'comercial'], true)) {
    $ambito = $puedeAdmin ? 'admin' : 'comercial';
}
if ($ambito === 'admin'     && !$puedeAdmin) $ambito = 'comercial';
if ($ambito === 'comercial' && !$puedeCom)   $ambito = 'admin';

if ($vistaActual === 'capt_dashboard') {
    $vistaActual = $ambito === 'admin' ? 'metrica_admin' : 'metrica_comercial';
    $_GET['view'] = $vistaActual;          // cv_qs() construye los enlaces desde $_GET
}

// Mirar el panel de OTRO comercial es cosa del ámbito de administración: manda
// el permiso `metrica_admin.ver`, no el rol del core (así un jefe de compras
// que no sea administrador del CRM también puede revisar a su equipo, y un
// comercial con solo `metrica_comercial.ver` nunca ve a nadie más que a sí mismo).
$puedeElegirComercial = $puedeAdmin;
$comSel = $miId;
if ($puedeElegirComercial) {
    $gCom = trim((string)($_GET['com'] ?? ''));
    if ($gCom !== '' && ctype_digit($gCom) && (int)$gCom > 0) $comSel = (int)$gCom;
}
// REGLA DE AISLAMIENTO (no relajar): sin `metrica_admin.ver` el panel comercial
// es SIEMPRE el del propio usuario, venga lo que venga en la URL o el formulario.
// Este clamp es la garantía final aunque la lógica de arriba cambie algún día.
if (!$puedeAdmin) $comSel = $miId;
$comNombre = $comSel === $miId ? cv_current_user_name() : cv_user_name($comSel);

// Filtro SQL del ámbito: null = toda la empresa. El id sale de una whitelist
// numérica (comSel es int > 0), así que puede interpolarse sin riesgo.
$scopeId = $ambito === 'comercial' ? $comSel : null;
$SC = $scopeId !== null ? ' AND c.comercial_id = ' . (int)$scopeId : '';

$urlFn = fn(array $over = [], array $remove = []) => cv_qs(['partial' => '1'] + $over, $remove);

// ═══════════════════════════════════════════════════════════════════════════
// PERIODO (día · semana · mes · año · rango personalizado)
// ═══════════════════════════════════════════════════════════════════════════
$periodo = (string)($_GET['periodo'] ?? 'mes');
if (!in_array($periodo, ['dia', 'semana', 'mes', 'anio', 'rango'], true)) $periodo = 'mes';

$hoy    = cv_today();
$hoyTs  = strtotime($hoy) ?: time();
$gDesde = trim((string)($_GET['desde'] ?? ''));
$gHasta = trim((string)($_GET['hasta'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $gDesde)) $gDesde = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $gHasta)) $gHasta = '';

switch ($periodo) {
    case 'dia':
        $ini = $fin = $hoy;
        $periodoLabel = 'Hoy, ' . cv_date_es($hoy);
        break;
    case 'semana':
        $ini = date('Y-m-d', strtotime('monday this week', $hoyTs));
        $fin = date('Y-m-d', strtotime('sunday this week', $hoyTs));
        $periodoLabel = 'Semana del ' . cv_date_es($ini) . ' al ' . cv_date_es($fin);
        break;
    case 'anio':
        $ini = cv_now('Y') . '-01-01';
        $fin = cv_now('Y') . '-12-31';
        $periodoLabel = 'Año ' . cv_now('Y');
        break;
    case 'rango':
        $ini = $gDesde !== '' ? $gDesde : cv_now('Y-m') . '-01';
        $fin = $gHasta !== '' ? $gHasta : $hoy;
        if (strtotime($fin) < strtotime($ini)) { $tmp = $ini; $ini = $fin; $fin = $tmp; }
        $periodoLabel = 'Del ' . cv_date_es($ini) . ' al ' . cv_date_es($fin);
        break;
    case 'mes':
    default:
        $periodo = 'mes';
        $ini = cv_now('Y-m') . '-01';
        $fin = date('Y-m-t', strtotime($ini));
        $periodoLabel = 'Mes en curso · ' . cv_date_es($ini) . ' – ' . cv_date_es($fin);
        break;
}
$iniDT = $ini . ' 00:00:00';
$finDT = $fin . ' 23:59:59';

// Enlace al panel con los filtros de periodo del cuadro de mando. En ámbito
// comercial se añade `com` para que el listado muestre EXACTAMENTE las mismas
// captaciones que ha contado la tarjeta pulsada.
$panelUrl = function (array $filtros = [], bool $conFechas = true) use ($ini, $fin, $scopeId): string {
    $base = ['view' => 'capt_panel'];
    if ($conFechas) { $base['fd'] = $ini; $base['fh'] = $fin; }
    if ($scopeId !== null) $base['com'] = (int)$scopeId;
    return 'router.php?' . http_build_query(array_merge($base, $filtros));
};
$archivoUrl = function (array $filtros = []) use ($ini, $fin, $scopeId): string {
    $base = ['view' => 'capt_archivo', 'da' => $ini, 'dh' => $fin];
    if ($scopeId !== null) $base['com'] = (int)$scopeId;
    return 'router.php?' . http_build_query(array_merge($base, $filtros));
};
// Enlace a este mismo panel en otro ámbito / para otro comercial (conserva
// periodo). Cada ámbito tiene su propia vista, así el core resuelve su permiso.
$dashUrl = function (string $amb, ?int $com = null) use ($periodo, $gDesde, $gHasta): string {
    $q = ['view' => $amb === 'admin' ? 'metrica_admin' : 'metrica_comercial', 'ambito' => $amb, 'periodo' => $periodo];
    if ($gDesde !== '') $q['desde'] = $gDesde;
    if ($gHasta !== '') $q['hasta'] = $gHasta;
    if ($amb === 'comercial' && $com !== null && $com > 0) $q['com'] = $com;
    return 'router.php?' . http_build_query($q);
};

// ═══════════════════════════════════════════════════════════════════════════
// CONSULTAS · KPIs
// ═══════════════════════════════════════════════════════════════════════════
// Fuera la bandeja «Scrapeados»: hasta que se asignan no son captaciones en
// curso y no deben inflar ninguna métrica (cv_sql_no_pendiente).
// $SC aplica el ámbito: vacío en administración, `AND c.comercial_id = N` en
// comercial. Como todo lo demás se construye sobre $VIVAS, el filtro se
// propaga solo a las métricas, gráficas y contadores del panel.
$VIVAS   = "c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c') . $SC;
$CERRADO = "('comprada','rechazada')";
// «Activa» = ni cerrada, ni archivada, ni liberada.
$ACTIVA  = "$VIVAS AND c.archivado_en IS NULL AND c.estado NOT IN ('comprada','rechazada','archivada','liberada')";

$uno = function (string $sql, array $params = []) use ($pdo) {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
};

// 1 · Captaciones nuevas del periodo (fecha de alta).
$kNuevas = (int)$uno("SELECT COUNT(*) FROM cv_captaciones c WHERE $VIVAS AND c.created_at BETWEEN ? AND ?", [$iniDT, $finDT]);

// 2 · Captaciones activas AHORA (foto del pipeline, no del periodo).
$kActivas = (int)$uno("SELECT COUNT(*) FROM cv_captaciones c WHERE $ACTIVA");

// 3 · Vehículos comprados en el periodo + valor total.
//     El esquema no guarda una «fecha de cierre» propia: la fecha de cierre de
//     una captación comprada es su última modificación (updated_at), que es lo
//     que sella el cambio de estado a «Cerrada · Comprada».
$COMPRADAS = "$VIVAS AND c.estado = 'comprada' AND c.updated_at BETWEEN ? AND ?";
$kCompradas = (int)$uno("SELECT COUNT(*) FROM cv_captaciones c WHERE $COMPRADAS", [$iniDT, $finDT]);
$kImporte   = (float)$uno("SELECT COALESCE(SUM(c.precio_final), 0) FROM cv_captaciones c WHERE $COMPRADAS", [$iniDT, $finDT]);

// 4 · Tasa de conversión del periodo (compradas ÷ creadas).
$kConversion = $kNuevas > 0 ? round($kCompradas * 100 / $kNuevas, 1) : 0.0;

// 5 · Compromisos de depósito vencidos sin resolver (alimenta el aviso rojo).
$COMPROMISO = "$VIVAS AND c.archivado_en IS NULL AND c.tipo_adquisicion = 'deposito_venta'
               AND c.estado NOT IN $CERRADO AND c.compromiso_fin IS NOT NULL AND c.compromiso_fin <> ''";
$kCompVenc = (int)$uno("SELECT COUNT(*) FROM cv_captaciones c WHERE $COMPROMISO AND c.compromiso_fin < ?", [$hoy]);

// 6 · Umbral de «sin contacto» (ajuste del módulo): lo usa la tabla del equipo.
$diasSinContacto = max(1, (int)cv_setting_get('cv_dias_sin_contacto_tarea', 7));
$limiteContacto  = date('Y-m-d H:i:s', (strtotime(cv_now()) ?: time()) - $diasSinContacto * 86400);

// ═══════════════════════════════════════════════════════════════════════════
// AGENDA DE HOY (v1.5.0) — es «ahora», no del periodo (salvo donde se indica)
// ═══════════════════════════════════════════════════════════════════════════
// Seguimientos de hoy / vencidos / leads olvidados / rachas de no-contesta:
// todo sale del helper de dominio cv_seguimientos_agenda() (settings
// cv_lead_olvidado_dias y cv_nocontesta_max).
// El helper acepta el id del comercial: en ámbito comercial la agenda es la
// SUYA (sus seguimientos, sus leads olvidados, sus rachas de no-contesta).
$agenda = ['hoy' => [], 'vencidos' => [], 'olvidados' => [], 'no_contesta_racha' => []];
try { $agenda = cv_seguimientos_agenda($scopeId); } catch (Throwable $e) {}

// Bajadas de precio DEL PERIODO (eventos del anuncio registrados por los lotes).
$agBajadas = [];
try {
    $st = $pdo->prepare("SELECT e.id AS evento_id, e.captacion_id, e.valor_anterior, e.valor_nuevo, e.created_at AS evento_en,
                                c.id, c.marca, c.modelo, c.matricula, c.plataforma, c.comercial_nombre, c.estado
                           FROM cv_anuncio_eventos e
                           JOIN cv_captaciones c ON c.id = e.captacion_id
                          WHERE e.tipo = 'precio_baja' AND c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c') . $SC . "
                            AND e.created_at BETWEEN ? AND ?
                          ORDER BY e.created_at DESC");
    $st->execute([$iniDT, $finDT]);
    $agBajadas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

// Anuncios retirados sin gestionar y republicados: foto de AHORA sobre el
// pipeline vivo (el estado del ANUNCIO es independiente del estado comercial).
$SIN_CERRAR = "c.deleted_at IS NULL AND c.archivado_en IS NULL
               AND c.estado NOT IN ('comprada','rechazada','archivada','liberada')
               AND " . cv_sql_no_pendiente('c') . $SC;
$agRetirados = []; $agRepublicados = [];
try {
    $agRetirados = $pdo->query("SELECT c.* FROM cv_captaciones c WHERE $SIN_CERRAR
                                  AND c.anuncio_estado = 'retirado'
                                ORDER BY c.anuncio_retirado_en DESC, c.id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}
try {
    $agRepublicados = $pdo->query("SELECT c.* FROM cv_captaciones c WHERE $SIN_CERRAR
                                     AND c.anuncio_estado = 'republicado'
                                   ORDER BY c.updated_at DESC, c.id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

// KPIs de agenda: seguimientos de hoy y vencidos (tarjetas del ámbito comercial).
$kSegHoy    = count($agenda['hoy']);
$kSegVenc   = count($agenda['vencidos']);
$leadOlvidadoDias = max(1, (int)cv_setting_get('cv_lead_olvidado_dias', 10));
$noContestaMax    = max(1, (int)cv_setting_get('cv_nocontesta_max', 4));

// ── Aviso «Ya registrado» (teléfono repetido) en las listas de la agenda ────
// Mismo motor y mismo chip que en Scrapeados, el panel, el archivo y la ficha:
// los teléfonos de las captaciones implicadas se piden en UNA consulta y el
// marcado lo resuelve cv_dup_tel_marcar().
$agIds = [];
foreach ([$agenda['hoy'], $agenda['vencidos'], $agenda['olvidados'], $agenda['no_contesta_racha'],
          $agBajadas, $agRetirados, $agRepublicados] as $lista) {
    foreach ($lista as $x) {
        $i = (int)($x['captacion_id'] ?? $x['id'] ?? 0);
        if ($i > 0) $agIds[$i] = true;
    }
}
$dupAviso = []; $dupTels = [];
if ($agIds) {
    try {
        $in = implode(',', array_fill(0, count($agIds), '?'));
        $st = $pdo->prepare("SELECT id, prop_tel1, prop_tel2, prop_tel1_norm, prop_tel2_norm
                               FROM cv_captaciones WHERE id IN ($in)");
        $st->execute(array_keys($agIds));
        $filasTel = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $dupAviso = cv_dup_tel_marcar($filasTel);
        foreach ($filasTel as $f) $dupTels[(int)$f['id']] = [(string)($f['prop_tel1'] ?? ''), (string)($f['prop_tel2'] ?? '')];
    } catch (Throwable $e) { $dupAviso = []; $dupTels = []; }
}
/** Chip de teléfono repetido de una captación de la agenda ('' si no lo tiene). */
$agChip = function (int $id) use ($dupAviso, $dupTels): string {
    if (empty($dupAviso[$id])) return '';
    return cv_dup_chip($id, (string)($dupTels[$id][0] ?? ''), (string)($dupTels[$id][1] ?? ''), 'sm');
};

// ═══════════════════════════════════════════════════════════════════════════
// GRÁFICAS · datos y utilidades de render
// ═══════════════════════════════════════════════════════════════════════════

if (!function_exists('cv_dash_hex')) {
    /** Token de color de cv_opciones → hex, para que las gráficas usen los colores de los chips. */
    function cv_dash_hex(?string $token): string {
        $map = [
            'emerald' => '#059669', 'teal'   => '#0d9488', 'blue'   => '#2563eb', 'sky'    => '#0284c7',
            'indigo'  => '#4f46e5', 'violet' => '#7c3aed', 'purple' => '#9333ea', 'fuchsia' => '#c026d3',
            'lime'    => '#65a30d', 'amber'  => '#d97706', 'orange' => '#ea580c', 'yellow' => '#ca8a04',
            'red'     => '#dc2626', 'rose'   => '#e11d48', 'slate'  => '#64748b', 'cyan'   => '#0891b2',
            'pink'    => '#db2777', 'zinc'   => '#71717a',
        ];
        return $map[(string)$token] ?? '#64748b';
    }
}

if (!function_exists('cv_dash_fallback')) {
    /**
     * Degradado accesible sin ECharts: barras HTML/CSS con el mismo dato y el
     * mismo color que tendría la gráfica. Se marca como tabla accesible
     * (role="table") para lectores de pantalla y muestra el valor en texto.
     */
    function cv_dash_fallback(array $items, string $unidad = ''): string {
        $items = array_values(array_filter($items, fn($i) => isset($i['label'])));
        if (!$items) {
            return '<p class="text-[12px] text-secondary text-center py-8">Sin datos en el periodo seleccionado.</p>';
        }
        $max = 0.0;
        foreach ($items as $i) $max = max($max, (float)$i['value']);
        $h = '<div role="table" class="space-y-1.5">';
        foreach ($items as $i) {
            $pct = $max > 0 ? max(2, round((float)$i['value'] * 100 / $max)) : 2;
            $txt = $i['display'] ?? (number_format((float)$i['value'], 0, ',', '.') . $unidad);
            $h .= '<div role="row" class="flex items-center gap-2">'
                . '<span role="cell" class="text-[11.5px] text-secondary truncate" style="width:38%" title="' . s((string)$i['label']) . '">' . s((string)$i['label']) . '</span>'
                . '<span role="cell" class="flex-1 rounded-full bg-slate-100 overflow-hidden" style="height:12px">'
                . '<span style="display:block;height:12px;border-radius:9999px;width:' . $pct . '%;background:' . s((string)($i['color'] ?? '#64748b')) . '"></span></span>'
                . '<span role="cell" class="text-[11.5px] font-semibold text-primary text-right" style="width:78px">' . s((string)$txt) . '</span>'
                . '</div>';
        }
        return $h . '</div>';
    }
}

if (!function_exists('cv_dash_chart')) {
    /**
     * Tarjeta de gráfica: contenedor declarativo de CRMECharts + degradado en
     * barras HTML dentro del mismo bloque. El JS de la vista decide cuál se ve
     * (si ECharts no monta en 1,5 s, se queda el degradado).
     */
    function cv_dash_chart(string $id, string $titulo, string $subtitulo, array $config, string $fallbackHtml, int $alto = 260): string {
        return '<div id="' . s($id) . '" class="cv-card bg-surface rounded-xl border border-slate-200 p-4">'
             . '<div class="flex items-start justify-between gap-2 mb-2">'
             . '<div><h3 class="text-[13px] font-semibold text-primary">' . s($titulo) . '</h3>'
             . ($subtitulo !== '' ? '<p class="text-[11px] text-secondary">' . s($subtitulo) . '</p>' : '') . '</div></div>'
             . '<div data-cv-chart>'
             . '<div data-crm-chart="echarts" data-chart-config=\'' . s(json_encode($config, JSON_UNESCAPED_UNICODE)) . '\' style="min-height:' . $alto . 'px"></div>'
             . '<div data-cv-chart-fallback hidden>' . $fallbackHtml . '</div>'
             . '</div></div>';
    }
}

$gridBase = ['left' => 8, 'right' => 16, 'top' => 24, 'bottom' => 8, 'containLabel' => true];

// ── Gráfica 1 · Captaciones por plataforma de origen ────────────────────────
$stP = $pdo->prepare("SELECT c.plataforma, COUNT(*) AS n FROM cv_captaciones c
                       WHERE $VIVAS AND c.created_at BETWEEN ? AND ? GROUP BY c.plataforma ORDER BY n DESC");
$stP->execute([$iniDT, $finDT]);
$catsPlat = []; $datosPlat = []; $fbPlat = [];
foreach ($stP->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $k   = (string)($r['plataforma'] ?? '');
    $lab = $k === '' ? 'Sin plataforma' : cv_opt_label('plataforma', $k);
    $hex = $k === '' ? '#94a3b8' : cv_dash_hex(cv_opt_color('plataforma', $k));
    $catsPlat[]  = $lab;
    $datosPlat[] = ['value' => (int)$r['n'], 'itemStyle' => ['color' => $hex, 'borderRadius' => [4, 4, 0, 0]]];
    $fbPlat[]    = ['label' => $lab, 'value' => (int)$r['n'], 'color' => $hex];
}
$chartPlataforma = [
    'grid' => $gridBase,
    'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
    'xAxis' => ['type' => 'category', 'data' => $catsPlat,
                'axisLabel' => ['fontSize' => 10, 'interval' => 0, 'rotate' => count($catsPlat) > 5 ? 30 : 0]],
    'yAxis' => ['type' => 'value', 'minInterval' => 1],
    'series' => [['type' => 'bar', 'name' => 'Captaciones', 'data' => $datosPlat, 'barMaxWidth' => 42,
                  'label' => ['show' => true, 'position' => 'top', 'fontSize' => 11]]],
];

// ── Gráfica 2 · Captaciones y cierres por comercial ─────────────────────────
$stC = $pdo->prepare("SELECT c.comercial_id, c.comercial_nombre, COUNT(*) AS n FROM cv_captaciones c
                       WHERE $VIVAS AND c.created_at BETWEEN ? AND ? GROUP BY c.comercial_id, c.comercial_nombre");
$stC->execute([$iniDT, $finDT]);
$porComercial = [];
foreach ($stC->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $cid = (int)($r['comercial_id'] ?? 0);
    $nom = trim((string)($r['comercial_nombre'] ?? '')) ?: ($cid > 0 ? cv_user_name($cid) : 'Sin asignar');
    if (!isset($porComercial[$cid])) $porComercial[$cid] = ['nombre' => $nom, 'creadas' => 0, 'cerradas' => 0];
    $porComercial[$cid]['creadas'] += (int)$r['n'];
}
$stC2 = $pdo->prepare("SELECT c.comercial_id, c.comercial_nombre, COUNT(*) AS n FROM cv_captaciones c
                        WHERE $COMPRADAS GROUP BY c.comercial_id, c.comercial_nombre");
$stC2->execute([$iniDT, $finDT]);
foreach ($stC2->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $cid = (int)($r['comercial_id'] ?? 0);
    $nom = trim((string)($r['comercial_nombre'] ?? '')) ?: ($cid > 0 ? cv_user_name($cid) : 'Sin asignar');
    if (!isset($porComercial[$cid])) $porComercial[$cid] = ['nombre' => $nom, 'creadas' => 0, 'cerradas' => 0];
    $porComercial[$cid]['cerradas'] += (int)$r['n'];
}
uasort($porComercial, fn($a, $b) => ($b['creadas'] + $b['cerradas']) <=> ($a['creadas'] + $a['cerradas']));
$catsCom = []; $serieCreadas = []; $serieCerradas = []; $fbCom = [];
foreach ($porComercial as $c) {
    $catsCom[]       = $c['nombre'];
    $serieCreadas[]  = (int)$c['creadas'];
    $serieCerradas[] = (int)$c['cerradas'];
    $fbCom[] = ['label' => $c['nombre'] . ' · captadas', 'value' => (int)$c['creadas'],  'color' => '#4f46e5'];
    $fbCom[] = ['label' => $c['nombre'] . ' · compradas', 'value' => (int)$c['cerradas'], 'color' => cv_dash_hex(cv_opt_color('estado', 'comprada'))];
}
$chartComercial = [
    'grid' => ['left' => 8, 'right' => 16, 'top' => 34, 'bottom' => 8, 'containLabel' => true],
    'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
    'legend' => ['top' => 0, 'right' => 0, 'textStyle' => ['fontSize' => 11]],
    'xAxis' => ['type' => 'category', 'data' => $catsCom,
                'axisLabel' => ['fontSize' => 10, 'interval' => 0, 'rotate' => count($catsCom) > 4 ? 25 : 0]],
    'yAxis' => ['type' => 'value', 'minInterval' => 1],
    'series' => [
        ['name' => 'Captadas',  'type' => 'bar', 'data' => $serieCreadas,  'barMaxWidth' => 26,
         'itemStyle' => ['color' => '#4f46e5', 'borderRadius' => [4, 4, 0, 0]]],
        ['name' => 'Compradas', 'type' => 'bar', 'data' => $serieCerradas, 'barMaxWidth' => 26,
         'itemStyle' => ['color' => cv_dash_hex(cv_opt_color('estado', 'comprada')), 'borderRadius' => [4, 4, 0, 0]]],
    ],
];

// ── Gráfica 3 · Evolución mensual creadas vs. cerradas (últimos 12 meses) ────
$meses = []; $mesesLabel = [];
for ($i = 11; $i >= 0; $i--) {
    $ts = strtotime(cv_now('Y-m') . '-01 -' . $i . ' months') ?: time();
    $meses[]      = date('Y-m', $ts);
    $mesesLabel[] = date('m/Y', $ts);
}
$desde12 = ($meses[0] ?? cv_now('Y-m')) . '-01 00:00:00';
$hasta12 = date('Y-m-t', strtotime((end($meses) ?: cv_now('Y-m')) . '-01')) . ' 23:59:59';
reset($meses);

$mesCreadas = array_fill_keys($meses, 0);
$mesCerradas = array_fill_keys($meses, 0);
$expMesAlta   = cv_sql_month_expr($pdo, 'c.created_at');
$expMesCierre = cv_sql_month_expr($pdo, 'c.updated_at');
$stE = $pdo->prepare("SELECT $expMesAlta AS mes, COUNT(*) AS n FROM cv_captaciones c
                       WHERE $VIVAS AND c.created_at BETWEEN ? AND ? GROUP BY mes");
$stE->execute([$desde12, $hasta12]);
foreach ($stE->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $m = (string)$r['mes'];
    if (isset($mesCreadas[$m])) $mesCreadas[$m] = (int)$r['n'];
}
$stE2 = $pdo->prepare("SELECT $expMesCierre AS mes, COUNT(*) AS n FROM cv_captaciones c
                        WHERE $VIVAS AND c.estado = 'comprada' AND c.updated_at BETWEEN ? AND ? GROUP BY mes");
$stE2->execute([$desde12, $hasta12]);
foreach ($stE2->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $m = (string)$r['mes'];
    if (isset($mesCerradas[$m])) $mesCerradas[$m] = (int)$r['n'];
}
$fbEvol = [];
foreach ($meses as $idx => $m) {
    $fbEvol[] = ['label' => $mesesLabel[$idx] . ' · captadas',  'value' => $mesCreadas[$m],  'color' => '#4f46e5'];
    $fbEvol[] = ['label' => $mesesLabel[$idx] . ' · compradas', 'value' => $mesCerradas[$m], 'color' => cv_dash_hex(cv_opt_color('estado', 'comprada'))];
}
$chartEvolucion = [
    'grid' => ['left' => 8, 'right' => 16, 'top' => 34, 'bottom' => 8, 'containLabel' => true],
    'tooltip' => ['trigger' => 'axis'],
    'legend' => ['top' => 0, 'right' => 0, 'textStyle' => ['fontSize' => 11]],
    'xAxis' => ['type' => 'category', 'data' => $mesesLabel, 'axisLabel' => ['fontSize' => 10]],
    'yAxis' => ['type' => 'value', 'minInterval' => 1],
    'series' => [
        ['name' => 'Captadas', 'type' => 'line', 'smooth' => true, 'data' => array_values($mesCreadas),
         'itemStyle' => ['color' => '#4f46e5'], 'areaStyle' => ['opacity' => 0.08]],
        ['name' => 'Compradas', 'type' => 'line', 'smooth' => true, 'data' => array_values($mesCerradas),
         'itemStyle' => ['color' => cv_dash_hex(cv_opt_color('estado', 'comprada'))]],
    ],
];

// ── Gráficas 4 y 5 · Distribución por estado y por tipo de captación ────────
$tarta = function (string $columna, string $lista) use ($pdo, $VIVAS, $iniDT, $finDT): array {
    $st = $pdo->prepare("SELECT c.$columna AS k, COUNT(*) AS n FROM cv_captaciones c
                          WHERE $VIVAS AND c.created_at BETWEEN ? AND ? GROUP BY c.$columna ORDER BY n DESC");
    $st->execute([$iniDT, $finDT]);
    $data = []; $fb = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $k   = (string)($r['k'] ?? '');
        $lab = $k === '' ? 'Sin definir' : cv_opt_label($lista, $k);
        $hex = $k === '' ? '#94a3b8' : cv_dash_hex(cv_opt_color($lista, $k));
        $data[] = ['value' => (int)$r['n'], 'name' => $lab, 'itemStyle' => ['color' => $hex]];
        $fb[]   = ['label' => $lab, 'value' => (int)$r['n'], 'color' => $hex];
    }
    return [$data, $fb];
};
[$dataEstado, $fbEstado] = $tarta('estado', 'estado');
[$dataTipo,   $fbTipo]   = $tarta('tipo_adquisicion', 'tipo_adquisicion');
$pieCfg = function (array $data): array {
    return [
        'tooltip' => ['trigger' => 'item'],
        'legend'  => ['bottom' => 0, 'left' => 'center', 'textStyle' => ['fontSize' => 11]],
        'series'  => [[
            'type' => 'pie', 'radius' => ['42%', '68%'], 'center' => ['50%', '44%'], 'avoidLabelOverlap' => true,
            'itemStyle' => ['borderColor' => '#fff', 'borderWidth' => 2],
            'label' => ['show' => true, 'formatter' => '{b}: {c}', 'fontSize' => 11],
            'data' => $data,
        ]],
    ];
};

// ── Gráfica 6 · Marcas más captadas ─────────────────────────────────────────
$stMar = $pdo->prepare("SELECT c.marca, COUNT(*) AS n FROM cv_captaciones c
                         WHERE $VIVAS AND c.marca IS NOT NULL AND c.marca <> '' AND c.created_at BETWEEN ? AND ?
                         GROUP BY c.marca ORDER BY n DESC, c.marca LIMIT 10");
$stMar->execute([$iniDT, $finDT]);
$catsMarca = []; $datosMarca = []; $fbMarca = [];
foreach ($stMar->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $catsMarca[]  = (string)$r['marca'];
    $datosMarca[] = (int)$r['n'];
    $fbMarca[]    = ['label' => (string)$r['marca'], 'value' => (int)$r['n'], 'color' => '#0d9488'];
}
$chartMarcas = [
    'grid' => $gridBase,
    'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
    'xAxis' => ['type' => 'category', 'data' => $catsMarca,
                'axisLabel' => ['fontSize' => 10, 'interval' => 0, 'rotate' => count($catsMarca) > 5 ? 30 : 0]],
    'yAxis' => ['type' => 'value', 'minInterval' => 1],
    'series' => [['type' => 'bar', 'name' => 'Captaciones', 'data' => $datosMarca, 'barMaxWidth' => 42,
                  'itemStyle' => ['color' => '#0d9488', 'borderRadius' => [4, 4, 0, 0]],
                  'label' => ['show' => true, 'position' => 'top', 'fontSize' => 11]]],
];

// ── Gráfica 7 · Captaciones por provincia ───────────────────────────────────
$stProv = $pdo->prepare("SELECT c.provincia, COUNT(*) AS n FROM cv_captaciones c
                          WHERE $VIVAS AND c.provincia IS NOT NULL AND c.provincia <> '' AND c.created_at BETWEEN ? AND ?
                          GROUP BY c.provincia ORDER BY n DESC, c.provincia LIMIT 12");
$stProv->execute([$iniDT, $finDT]);
$catsProv = []; $datosProv = []; $fbProv = [];
foreach ($stProv->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $catsProv[]  = (string)$r['provincia'];
    $datosProv[] = (int)$r['n'];
    $fbProv[]    = ['label' => (string)$r['provincia'], 'value' => (int)$r['n'], 'color' => '#7c3aed'];
}
$chartProvincias = [
    'grid' => $gridBase,
    'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
    'xAxis' => ['type' => 'category', 'data' => $catsProv,
                'axisLabel' => ['fontSize' => 10, 'interval' => 0, 'rotate' => count($catsProv) > 5 ? 30 : 0]],
    'yAxis' => ['type' => 'value', 'minInterval' => 1],
    'series' => [['type' => 'bar', 'name' => 'Captaciones', 'data' => $datosProv, 'barMaxWidth' => 42,
                  'itemStyle' => ['color' => '#7c3aed', 'borderRadius' => [4, 4, 0, 0]],
                  'label' => ['show' => true, 'position' => 'top', 'fontSize' => 11]]],
];

// ── Gráfica 8 · Distribución de objeciones del periodo (v1.5.0) ─────────────
// «Por qué no venden»: % por clave de la lista `objecion` sobre los contactos
// del periodo que registraron una objeción (el «35 % precio / 22 % intermediarios»).
$objTotal = 0; $dataObj = []; $fbObj = [];
try {
    $st = $pdo->prepare("SELECT ct.objecion AS k, COUNT(*) AS n
                           FROM cv_contactos ct
                           JOIN cv_captaciones c ON c.id = ct.captacion_id
                          WHERE c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c') . $SC . " AND ct.objecion IS NOT NULL AND ct.objecion <> ''
                            AND ct.fecha BETWEEN ? AND ?
                          GROUP BY ct.objecion ORDER BY n DESC");
    $st->execute([$iniDT, $finDT]);
    $filasObj = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($filasObj as $r) $objTotal += (int)$r['n'];
    foreach ($filasObj as $r) {
        $k   = (string)$r['k'];
        $lab = cv_opt_label('objecion', $k);
        $hex = cv_dash_hex(cv_opt_color('objecion', $k));
        $pct = $objTotal > 0 ? round((int)$r['n'] * 100 / $objTotal, 1) : 0.0;
        $dataObj[] = ['value' => (int)$r['n'], 'name' => $lab, 'itemStyle' => ['color' => $hex]];
        $fbObj[]   = ['label' => $lab, 'value' => (int)$r['n'], 'color' => $hex,
                      'display' => number_format($pct, 1, ',', '.') . ' % (' . (int)$r['n'] . ')'];
    }
} catch (Throwable $e) {}
$chartObjeciones = [
    'tooltip' => ['trigger' => 'item', 'formatter' => '{b}: {c} ({d}%)'],
    'legend'  => ['bottom' => 0, 'left' => 'center', 'textStyle' => ['fontSize' => 11]],
    'series'  => [[
        'type' => 'pie', 'radius' => ['42%', '68%'], 'center' => ['50%', '44%'], 'avoidLabelOverlap' => true,
        'itemStyle' => ['borderColor' => '#fff', 'borderWidth' => 2],
        'label' => ['show' => true, 'formatter' => '{b}: {d}%', 'fontSize' => 11],
        'data' => $dataObj,
    ]],
];

// ── Gráfica 9 · Embudo del pipeline del periodo (v1.5.0) ────────────────────
// Sobre las captaciones CREADAS en el periodo: cuántas ALCANZARON cada etapa.
// Criterio elegido (el más simple y robusto): una captación alcanzó una etapa
// si su estado actual es esa etapa O si cv_auditoria (tipo='estado') registra
// un cambio a esa etapa. No se infieren etapas saltadas: una captación que pasó
// de nueva a interesado sin pasar por contactada no cuenta como contactada.
$etapasEmbudo = ['contactada', 'interesado', 'cita', 'contrato_firmado', 'comprada'];
$dataEmbudo = []; $fbEmbudo = [];
try {
    $dataEmbudo[] = ['value' => $kNuevas, 'name' => 'Creadas', 'itemStyle' => ['color' => '#4f46e5']];
    $fbEmbudo[]   = ['label' => 'Creadas', 'value' => $kNuevas, 'color' => '#4f46e5'];
    // La auditoría guarda la ETIQUETA legible del estado (cv_estado_cambiar):
    // se acepta la clave (siembras/datos antiguos) O la etiqueta actual.
    $stF = $pdo->prepare("SELECT COUNT(DISTINCT c.id) FROM cv_captaciones c
                           LEFT JOIN cv_auditoria a ON a.captacion_id = c.id AND a.tipo = 'estado' AND a.valor_nuevo IN (?, ?)
                          WHERE $VIVAS AND c.created_at BETWEEN ? AND ?
                            AND (c.estado = ? OR a.id IS NOT NULL)");
    foreach ($etapasEmbudo as $etapa) {
        $stF->execute([$etapa, cv_opt_label('estado', $etapa), $iniDT, $finDT, $etapa]);
        $n   = (int)$stF->fetchColumn();
        $lab = cv_opt_label('estado', $etapa);
        $hex = cv_dash_hex(cv_opt_color('estado', $etapa));
        $dataEmbudo[] = ['value' => $n, 'name' => $lab, 'itemStyle' => ['color' => $hex]];
        $fbEmbudo[]   = ['label' => $lab, 'value' => $n, 'color' => $hex];
    }
} catch (Throwable $e) {}
$chartEmbudo = [
    'tooltip' => ['trigger' => 'item', 'formatter' => '{b}: {c}'],
    'series'  => [[
        'type' => 'funnel', 'left' => '6%', 'width' => '88%', 'top' => 10, 'bottom' => 10,
        'sort' => 'none', 'gap' => 2, 'minSize' => '12%',
        'label' => ['show' => true, 'position' => 'inside', 'formatter' => '{b}: {c}', 'fontSize' => 11],
        'itemStyle' => ['borderColor' => '#fff', 'borderWidth' => 1],
        'data' => $dataEmbudo,
    ]],
];

// ── Gráfica 10 · Conversión por plataforma (v1.5.0) ─────────────────────────
// % de compradas sobre creadas del periodo, con los números absolutos en la
// propia etiqueta (compradas imputadas por updated_at, como el resto del panel).
$convPlat = [];
try {
    $st = $pdo->prepare("SELECT c.plataforma AS k, COUNT(*) AS n FROM cv_captaciones c
                          WHERE $VIVAS AND c.created_at BETWEEN ? AND ? GROUP BY c.plataforma");
    $st->execute([$iniDT, $finDT]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $convPlat[(string)($r['k'] ?? '')] = ['creadas' => (int)$r['n'], 'compradas' => 0];
    }
    $st = $pdo->prepare("SELECT c.plataforma AS k, COUNT(*) AS n FROM cv_captaciones c
                          WHERE $COMPRADAS GROUP BY c.plataforma");
    $st->execute([$iniDT, $finDT]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $k = (string)($r['k'] ?? '');
        if (!isset($convPlat[$k])) $convPlat[$k] = ['creadas' => 0, 'compradas' => 0];
        $convPlat[$k]['compradas'] = (int)$r['n'];
    }
} catch (Throwable $e) {}
uasort($convPlat, fn($a, $b) => $b['creadas'] <=> $a['creadas']);
$catsConv = []; $datosConv = []; $fbConv = [];
foreach ($convPlat as $k => $v) {
    $lab = $k === '' ? 'Sin plataforma' : cv_opt_label('plataforma', $k);
    $hex = $k === '' ? '#94a3b8' : cv_dash_hex(cv_opt_color('plataforma', $k));
    $pct = $v['creadas'] > 0 ? round($v['compradas'] * 100 / $v['creadas'], 1) : 0.0;
    $abs = $v['compradas'] . '/' . $v['creadas'];
    $catsConv[]  = $lab . ' · ' . $abs;
    $datosConv[] = ['value' => $pct, 'itemStyle' => ['color' => $hex, 'borderRadius' => [4, 4, 0, 0]]];
    $fbConv[]    = ['label' => $lab, 'value' => $pct, 'color' => $hex,
                    'display' => number_format($pct, 1, ',', '.') . ' % (' . $abs . ')'];
}
$chartConversion = [
    'grid' => $gridBase,
    'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
    'xAxis' => ['type' => 'category', 'data' => $catsConv,
                'axisLabel' => ['fontSize' => 10, 'interval' => 0, 'rotate' => count($catsConv) > 4 ? 25 : 0]],
    'yAxis' => ['type' => 'value', 'axisLabel' => ['formatter' => '{value} %']],
    'series' => [['type' => 'bar', 'name' => '% de conversión', 'data' => $datosConv, 'barMaxWidth' => 42,
                  'label' => ['show' => true, 'position' => 'top', 'fontSize' => 11, 'formatter' => '{c} %']]],
];

// ═══════════════════════════════════════════════════════════════════════════
// ÁMBITO «ADMINISTRACIÓN» · lo que solo le importa a quien dirige la empresa
// ═══════════════════════════════════════════════════════════════════════════
// Todo lo de aquí mira SIEMPRE a la empresa entera (en este ámbito $SC está
// vacío): el rendimiento del equipo, comercial a comercial.
$adm = ['equipo' => [], 'activas_total' => 0, 'importe_total' => 0.0];
if ($ambito === 'admin') {
    // ── Tabla del equipo: una fila por comercial ────────────────────────────
    $eq = [];
    $eqRow = function (int $cid, string $nom = '') use (&$eq): void {
        if (!isset($eq[$cid])) {
            $eq[$cid] = ['id' => $cid, 'nombre' => $nom !== '' ? $nom : ($cid > 0 ? cv_user_name($cid) : 'Sin asignar'),
                         'activas' => 0, 'nuevas' => 0, 'compradas' => 0, 'importe' => 0.0,
                         'sin_contacto' => 0, 'seg_venc' => 0, 'llamadas' => 0, 'contestadas' => 0];
        } elseif ($nom !== '' && $eq[$cid]['nombre'] === 'Usuario #' . $cid) {
            $eq[$cid]['nombre'] = $nom;
        }
    };
    // Creadas y compradas del periodo: ya agregadas para la gráfica por comercial.
    foreach ($porComercial as $cid => $c) {
        $eqRow((int)$cid, (string)$c['nombre']);
        $eq[(int)$cid]['nuevas']    = (int)$c['creadas'];
        $eq[(int)$cid]['compradas'] = (int)$c['cerradas'];
    }
    // Carga viva AHORA (lo que cada uno tiene entre manos, no del periodo).
    try {
        $st = $pdo->query("SELECT c.comercial_id, c.comercial_nombre, COUNT(*) AS n FROM cv_captaciones c
                            WHERE $ACTIVA GROUP BY c.comercial_id, c.comercial_nombre");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $cid = (int)($r['comercial_id'] ?? 0);
            $eqRow($cid, trim((string)($r['comercial_nombre'] ?? '')));
            $eq[$cid]['activas'] += (int)$r['n'];
            $adm['activas_total'] += (int)$r['n'];
        }
    } catch (Throwable $e) {}
    // Importe comprado en el periodo.
    try {
        $st = $pdo->prepare("SELECT c.comercial_id, c.comercial_nombre, COALESCE(SUM(c.precio_final), 0) AS imp
                               FROM cv_captaciones c WHERE $COMPRADAS GROUP BY c.comercial_id, c.comercial_nombre");
        $st->execute([$iniDT, $finDT]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $cid = (int)($r['comercial_id'] ?? 0);
            $eqRow($cid, trim((string)($r['comercial_nombre'] ?? '')));
            $eq[$cid]['importe'] += (float)$r['imp'];
            $adm['importe_total'] += (float)$r['imp'];
        }
    } catch (Throwable $e) {}
    // Abandono en curso: activas sin contacto desde hace más de N días.
    try {
        $st = $pdo->prepare("SELECT c.comercial_id, c.comercial_nombre, COUNT(*) AS n FROM cv_captaciones c
                              WHERE $ACTIVA AND (CASE WHEN c.ultimo_contacto_at IS NULL OR c.ultimo_contacto_at = ''
                                                      THEN c.created_at ELSE c.ultimo_contacto_at END) < ?
                              GROUP BY c.comercial_id, c.comercial_nombre");
        $st->execute([$limiteContacto]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $cid = (int)($r['comercial_id'] ?? 0);
            $eqRow($cid, trim((string)($r['comercial_nombre'] ?? '')));
            $eq[$cid]['sin_contacto'] += (int)$r['n'];
        }
    } catch (Throwable $e) {}
    // Seguimientos vencidos AHORA (compromisos de agenda incumplidos).
    try {
        $st = $pdo->prepare("SELECT c.comercial_id, c.comercial_nombre, COUNT(*) AS n
                               FROM cv_seguimientos s JOIN cv_captaciones c ON c.id = s.captacion_id
                              WHERE s.estado = 'pendiente' AND s.fecha_prevista < ?
                                AND c.deleted_at IS NULL AND c.archivado_en IS NULL AND " . cv_sql_no_pendiente('c') . "
                              GROUP BY c.comercial_id, c.comercial_nombre");
        $st->execute([$hoy . ' 00:00:00']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $cid = (int)($r['comercial_id'] ?? 0);
            $eqRow($cid, trim((string)($r['comercial_nombre'] ?? '')));
            $eq[$cid]['seg_venc'] += (int)$r['n'];
        }
    } catch (Throwable $e) {}
    // Esfuerzo del periodo: llamadas hechas y cuántas contestaron. Se imputan a
    // quien REGISTRÓ el contacto (cv_contactos.usuario_id), igual que el ranking.
    try {
        $st = $pdo->prepare("SELECT ct.usuario_id, ct.usuario, ct.resultado FROM cv_contactos ct
                               JOIN cv_captaciones c ON c.id = ct.captacion_id
                              WHERE ct.tipo = 'llamada' AND c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c') . "
                                AND ct.fecha BETWEEN ? AND ?");
        $st->execute([$iniDT, $finDT]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $cid = (int)($r['usuario_id'] ?? 0);
            if ($cid <= 0) continue;
            $eqRow($cid, trim((string)($r['usuario'] ?? '')));
            $eq[$cid]['llamadas']++;
            if ((string)($r['resultado'] ?? '') !== 'no_contesta') $eq[$cid]['contestadas']++;
        }
    } catch (Throwable $e) {}

    // Derivadas y orden: primero quien más compra, luego quien más carga lleva.
    foreach ($eq as $cid => $r) {
        $eq[$cid]['tasa']  = $r['nuevas'] > 0 ? round($r['compradas'] * 100 / $r['nuevas'], 1) : null;
        $eq[$cid]['pct_c'] = $r['llamadas'] > 0 ? round($r['contestadas'] * 100 / $r['llamadas'], 1) : null;
        $eq[$cid]['carga'] = $adm['activas_total'] > 0 ? round($r['activas'] * 100 / $adm['activas_total'], 1) : 0.0;
    }
    $eq = array_filter($eq, fn($r) => $r['activas'] || $r['nuevas'] || $r['compradas'] || $r['llamadas'] || $r['sin_contacto'] || $r['seg_venc']);
    uasort($eq, function ($a, $b) {
        return [$b['compradas'], $b['activas'], $b['nuevas']] <=> [$a['compradas'], $a['activas'], $a['nuevas']];
    });
    $adm['equipo'] = array_values($eq);
}

// ═══════════════════════════════════════════════════════════════════════════
// ÁMBITO «COMERCIAL» · la operativa propia de esa persona
// ═══════════════════════════════════════════════════════════════════════════
// Sus seguimientos (completados en el periodo y pendientes ahora), sus cierres
// (contratos firmados) y su peso dentro del equipo (posición y cuota sobre las
// compras de la empresa).
$mi = ['seg_hechos' => 0, 'seg_pend' => 0, 'contratos' => 0, 'pos' => null,
       'equipo_n' => 0, 'cuota' => null, 'empresa_compradas' => 0];
if ($ambito === 'comercial') {
    // Seguimientos completados en el periodo y pendientes ahora mismo.
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM cv_seguimientos s JOIN cv_captaciones c ON c.id = s.captacion_id
                              WHERE s.estado = 'hecho' AND c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c') . $SC . "
                                AND s.completado_en BETWEEN ? AND ?");
        $st->execute([$iniDT, $finDT]);
        $mi['seg_hechos'] = (int)$st->fetchColumn();
    } catch (Throwable $e) {}
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM cv_seguimientos s JOIN cv_captaciones c ON c.id = s.captacion_id
                              WHERE s.estado = 'pendiente' AND c.deleted_at IS NULL AND c.archivado_en IS NULL
                                AND " . cv_sql_no_pendiente('c') . $SC);
        $st->execute();
        $mi['seg_pend'] = (int)$st->fetchColumn();
    } catch (Throwable $e) {}

    // Contratos firmados por él en el periodo (auditoría de cambios de estado).
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM cv_auditoria a JOIN cv_captaciones c ON c.id = a.captacion_id
                              WHERE a.tipo = 'estado' AND a.valor_nuevo IN (?, ?) AND a.usuario_id = ?
                                AND c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c') . "
                                AND a.created_at BETWEEN ? AND ?");
        $st->execute(['contrato_firmado', cv_opt_label('estado', 'contrato_firmado'), (int)$scopeId, $iniDT, $finDT]);
        $mi['contratos'] = (int)$st->fetchColumn();
    } catch (Throwable $e) {}

    // Posición y cuota dentro del equipo: compras del periodo de TODA la empresa
    // (única consulta sin el filtro de ámbito, y solo para situarse en el grupo).
    try {
        $st = $pdo->prepare("SELECT c.comercial_id, COUNT(*) AS n FROM cv_captaciones c
                              WHERE c.deleted_at IS NULL AND " . cv_sql_no_pendiente('c') . "
                                AND c.estado = 'comprada' AND c.updated_at BETWEEN ? AND ?
                              GROUP BY c.comercial_id ORDER BY n DESC");
        $st->execute([$iniDT, $finDT]);
        $tabla = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $mi['equipo_n'] = count($tabla);
        $pos = 0;
        foreach ($tabla as $i => $r) {
            $mi['empresa_compradas'] += (int)$r['n'];
            if ((int)($r['comercial_id'] ?? 0) === (int)$scopeId) $pos = $i + 1;
        }
        if ($pos > 0) $mi['pos'] = $pos;
        if ($mi['empresa_compradas'] > 0) $mi['cuota'] = round($kCompradas * 100 / $mi['empresa_compradas'], 1);
    } catch (Throwable $e) {}
}

// ═══════════════════════════════════════════════════════════════════════════
// AGENDA · componentes de render (listas clicables, máx. 8 filas + «ver todas»)
// ═══════════════════════════════════════════════════════════════════════════
if (!function_exists('cv_dash_agenda_card')) {
    /**
     * Tarjeta de lista de la agenda: hasta 8 filas clicables (enlace a la ficha
     * por HTMX) + enlace «ver todas» cuando hay más. $items:
     * [['id','titulo','sub','extra'?], …]. Degrada a cv_empty-like si no hay datos.
     */
    function cv_dash_agenda_card(string $icono, string $colorIco, string $titulo, string $sub, array $items, string $verTodasUrl, string $vacio): string {
        // $it['chip'] admite HTML ya montado (el aviso de teléfono repetido).
        $h = '<div class="cv-card bg-surface rounded-xl border border-slate-200 p-4 flex flex-col">'
           . '<div class="flex items-start justify-between gap-2 mb-2">'
           . '<div class="flex items-center gap-2"><i data-lucide="' . s($icono) . '" class="w-4 h-4 ' . s($colorIco) . '"></i>'
           . '<div><h3 class="text-[13px] font-semibold text-primary">' . s($titulo) . '</h3>'
           . '<p class="text-[11px] text-secondary">' . s($sub) . '</p></div></div>'
           . '<span class="text-[13px] font-bold text-primary shrink-0">' . count($items) . '</span></div>';
        if (!$items) {
            $h .= '<p class="text-[11.5px] text-secondary text-center py-4 flex items-center justify-center gap-1.5">'
                . '<i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-500"></i>' . s($vacio) . '</p>';
        } else {
            $h .= '<ul class="divide-y divide-slate-100">';
            foreach (array_slice($items, 0, 8) as $it) {
                $url = 'router.php?view=capt_ficha&id=' . (int)$it['id'];
                $h  .= '<li><a href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"'
                     . ' class="flex items-center justify-between gap-2 py-1.5 group">'
                     . '<span class="min-w-0"><span class="block text-[12px] font-semibold text-primary group-hover:text-indigo-700 truncate">' . s((string)$it['titulo'])
                     . (isset($it['chip']) && $it['chip'] !== '' ? ' ' . $it['chip'] : '') . '</span>'
                     . '<span class="block text-[10.5px] text-secondary truncate">' . s((string)$it['sub']) . '</span></span>'
                     . (isset($it['extra']) && $it['extra'] !== '' ? '<span class="text-[10.5px] font-semibold whitespace-nowrap ' . s((string)($it['extra_cls'] ?? 'text-secondary')) . '">' . s((string)$it['extra']) . '</span>' : '')
                     . '</a></li>';
            }
            $h .= '</ul>';
            if (count($items) > 8) {
                $h .= '<a href="' . s($verTodasUrl) . '" hx-get="' . s($verTodasUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"'
                    . ' class="mt-2 text-[11.5px] font-semibold text-indigo-600 hover:text-indigo-800 inline-flex items-center gap-1">'
                    . 'Ver todas (' . count($items) . ') <i data-lucide="arrow-right" class="w-3 h-3"></i></a>';
            }
        }
        return $h . '</div>';
    }
}

// Etiqueta corta del vehículo para las listas de la agenda.
$agVeh = function (array $c): string {
    $t = trim(trim((string)($c['marca'] ?? '')) . ' ' . trim((string)($c['modelo'] ?? '')));
    $m = trim((string)($c['matricula'] ?? ''));
    if ($t === '') $t = 'Captación #' . (int)($c['captacion_id'] ?? $c['id'] ?? 0);
    return $m !== '' ? $t . ' · ' . $m : $t;
};

// ═══════════════════════════════════════════════════════════════════════════
// REGIÓN RECARGABLE
// ═══════════════════════════════════════════════════════════════════════════
ob_start(); ?>
<div id="cv-dash-region" data-url="<?= s($urlFn()) ?>">

  <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <p class="text-[12px] text-secondary flex items-center gap-1.5">
      <i data-lucide="calendar-range" class="w-3.5 h-3.5 text-indigo-500"></i>
      Periodo analizado: <strong class="text-primary"><?= s($periodoLabel) ?></strong></p>
    <p class="text-[12px] text-secondary flex items-center gap-1.5">
      <?php if ($ambito === 'admin'): ?>
        <i data-lucide="building-2" class="w-3.5 h-3.5 text-indigo-500"></i>
        Ámbito: <strong class="text-primary">Administración · toda la empresa</strong>
      <?php else: ?>
        <i data-lucide="user-round" class="w-3.5 h-3.5 text-emerald-600"></i>
        Ámbito: <strong class="text-primary">Comercial · <?= s($comNombre) ?></strong>
        <span class="text-secondary">(solo sus captaciones y su actividad)</span>
      <?php endif; ?>
    </p>
  </div>

  <!-- ══ AGENDA DE HOY (v1.5.0) · primera sección: es «ahora», no del periodo
       (solo «Bajadas de precio» respeta el periodo seleccionado). ══ -->
  <div id="cv-dash-guide-agenda" class="mb-4">
    <div class="flex items-center gap-2 mb-2">
      <i data-lucide="calendar-check" class="w-4 h-4 text-indigo-600"></i>
      <h2 class="text-[14px] font-bold text-primary"><?= $ambito === 'comercial' ? 'Mi agenda de hoy' : 'Agenda de hoy · toda la empresa' ?></h2>
      <span class="text-[11px] text-secondary">lo que hay que trabajar ahora, se mire el periodo que se mire</span>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
      <?php
      $itHoy = [];
      foreach ($agenda['hoy'] as $s) {
          $itHoy[] = ['id' => (int)$s['captacion_id'], 'titulo' => $agVeh($s), 'chip' => $agChip((int)$s['captacion_id']),
                      'sub' => trim((string)($s['motivo'] ?? '')) !== '' ? (string)$s['motivo'] : 'Seguimiento programado',
                      'extra' => date('H:i', strtotime((string)$s['fecha_prevista']) ?: time()), 'extra_cls' => 'text-indigo-600'];
      }
      echo cv_dash_agenda_card('calendar-clock', 'text-indigo-500', 'Seguimientos de hoy',
          'Programados para hoy y aún pendientes', $itHoy, 'router.php?view=capt_panel',
          'Sin seguimientos pendientes para hoy.');

      $itVenc = [];
      foreach ($agenda['vencidos'] as $s) {
          $itVenc[] = ['id' => (int)$s['captacion_id'], 'titulo' => $agVeh($s), 'chip' => $agChip((int)$s['captacion_id']),
                       'sub' => trim((string)($s['motivo'] ?? '')) !== '' ? (string)$s['motivo'] : 'Seguimiento programado',
                       'extra' => cv_date_es(substr((string)$s['fecha_prevista'], 0, 10)), 'extra_cls' => 'text-red-600'];
      }
      echo cv_dash_agenda_card('alarm-clock-off', 'text-red-500', 'Seguimientos vencidos',
          'Pasaron de fecha sin completarse', $itVenc, 'router.php?view=capt_panel',
          'Ningún seguimiento vencido. Al día.');

      $itOlv = [];
      foreach ($agenda['olvidados'] as $c) {
          $ref = trim((string)($c['ultimo_contacto_at'] ?? '')) !== '' ? (string)$c['ultimo_contacto_at'] : (string)($c['created_at'] ?? '');
          $itOlv[] = ['id' => (int)$c['id'], 'titulo' => $agVeh($c), 'chip' => $agChip((int)$c['id']),
                      'sub' => 'Último contacto: ' . ($ref !== '' ? cv_date_es(substr($ref, 0, 10)) : 'nunca'),
                      'extra' => cv_opt_label('estado', (string)$c['estado']), 'extra_cls' => 'text-amber-600'];
      }
      echo cv_dash_agenda_card('phone-off', 'text-amber-500', 'Leads olvidados',
          'Más de ' . $leadOlvidadoDias . ' días sin contacto', $itOlv, $panelUrl(['sc' => '1'], false),
          'Ningún lead olvidado.');

      $itNC = [];
      foreach ($agenda['no_contesta_racha'] as $c) {
          $itNC[] = ['id' => (int)$c['id'], 'titulo' => $agVeh($c), 'chip' => $agChip((int)$c['id']),
                     'sub' => 'La lleva ' . ((string)($c['comercial_nombre'] ?? '') !== '' ? (string)$c['comercial_nombre'] : 'sin asignar'),
                     'extra' => '≥ ' . $noContestaMax . ' intentos', 'extra_cls' => 'text-orange-600'];
      }
      echo cv_dash_agenda_card('phone-missed', 'text-orange-500', 'Rachas de no contesta',
          $noContestaMax . ' o más llamadas seguidas sin respuesta', $itNC, 'router.php?view=capt_panel',
          'Sin rachas de llamadas sin respuesta.');

      $itBaj = [];
      foreach ($agBajadas as $e) {
          // Los eventos guardan los importes en ISO (decimales con punto):
          // basta is_numeric, NUNCA cv_scrap_precio (ese es para el CSV sucio).
          $antes = is_numeric($e['valor_anterior'] ?? null) ? (float)$e['valor_anterior'] : null;
          $desp  = is_numeric($e['valor_nuevo'] ?? null) ? (float)$e['valor_nuevo'] : null;
          $itBaj[] = ['id' => (int)$e['captacion_id'], 'titulo' => $agVeh($e), 'chip' => $agChip((int)$e['captacion_id']),
                      'sub' => ($antes !== null && $desp !== null ? cv_money($antes) . ' → ' . cv_money($desp) : 'Bajada de precio detectada')
                             . ' · ' . cv_date_es(substr((string)$e['evento_en'], 0, 10)),
                      'extra' => ($antes !== null && $desp !== null && $antes > 0)
                          ? '−' . number_format(($antes - $desp) * 100 / $antes, 1, ',', '.') . ' %' : '',
                      'extra_cls' => 'text-emerald-600'];
      }
      echo cv_dash_agenda_card('trending-down', 'text-emerald-500', 'Bajadas de precio',
          'Detectadas por el scrapper en el periodo — momento de llamar', $itBaj, $panelUrl(),
          'Sin bajadas de precio en el periodo.');

      $itRet = [];
      foreach ($agRetirados as $c) {
          $itRet[] = ['id' => (int)$c['id'], 'titulo' => $agVeh($c), 'chip' => $agChip((int)$c['id']),
                      'sub' => 'Retirado ' . (trim((string)($c['anuncio_retirado_en'] ?? '')) !== '' ? 'el ' . cv_date_es(substr((string)$c['anuncio_retirado_en'], 0, 10)) : 'del portal')
                             . ' · ' . cv_opt_label('estado', (string)$c['estado']),
                      'extra' => '¿vendido?', 'extra_cls' => 'text-red-600'];
      }
      echo cv_dash_agenda_card('eye-off', 'text-rose-500', 'Anuncios retirados sin gestionar',
          'El anuncio desapareció y la captación sigue abierta', $itRet, 'router.php?view=capt_panel',
          'Ningún anuncio retirado pendiente de gestionar.');

      $itRep = [];
      foreach ($agRepublicados as $c) {
          $itRep[] = ['id' => (int)$c['id'], 'titulo' => $agVeh($c), 'chip' => $agChip((int)$c['id']),
                      'sub' => 'Republicado en ' . cv_opt_label('plataforma', (string)$c['plataforma'])
                             . ' · ' . cv_opt_label('estado', (string)$c['estado']),
                      'extra' => 'sigue a la venta', 'extra_cls' => 'text-sky-600'];
      }
      echo cv_dash_agenda_card('refresh-ccw', 'text-sky-500', 'Anuncios republicados',
          'Volvieron a publicarse tras retirarse', $itRep, 'router.php?view=capt_panel',
          'Ningún anuncio republicado pendiente.');
      ?>
    </div>
  </div>

  <?php
  echo '<div id="cv-dash-guide-kpis">' . cv_kpis([
      ['label' => 'Captaciones nuevas', 'value' => $kNuevas, 'color' => 'indigo', 'icon' => 'sparkles',
       'url' => $panelUrl(), 'sub' => 'dadas de alta en el periodo'],
      ['label' => 'Captaciones activas', 'value' => $kActivas, 'color' => 'sky', 'icon' => 'activity',
       'url' => $panelUrl(['estado' => '_activas'], false), 'sub' => 'en pipeline ahora mismo'],
      ['label' => 'Vehículos comprados', 'value' => $kCompradas, 'color' => 'emerald', 'icon' => 'check-circle-2',
       'url' => $panelUrl(['estado' => 'comprada'], false), 'sub' => cv_money($kImporte) . ' en compras'],
      ['label' => 'Tasa de conversión', 'value' => number_format($kConversion, 1, ',', '.') . ' %', 'color' => 'violet', 'icon' => 'percent',
       'url' => $panelUrl(['estado' => 'comprada'], false), 'sub' => 'compradas ÷ creadas del periodo'],
  ], '#main-content', 'innerHTML') . '</div>';
  ?>

  <?php if ($ambito === 'admin'): ?>
  <!-- ══ ADMINISTRACIÓN · gobierno del equipo y colas que dependen del jefe ══ -->
  <div id="cv-dash-guide-admin" class="mb-4">
    <div class="flex items-center gap-2 mb-2">
      <i data-lucide="building-2" class="w-4 h-4 text-indigo-600"></i>
      <h2 class="text-[14px] font-bold text-primary">Administración de la empresa</h2>
      <span class="text-[11px] text-secondary">el rendimiento del equipo, comercial a comercial</span>
    </div>
    <?php
    $mediaCarga = count($adm['equipo']) > 0 ? (int)round($adm['activas_total'] / count($adm['equipo'])) : 0;
    echo cv_kpis([
      ['label' => 'Comerciales con actividad', 'value' => count($adm['equipo']), 'color' => 'indigo', 'icon' => 'users',
       'url' => 'router.php?view=capt_ranking', 'sub' => 'en el periodo analizado'],
      ['label' => 'Cartera viva del equipo', 'value' => $adm['activas_total'], 'color' => 'sky', 'icon' => 'layers',
       'url' => $panelUrl(['estado' => '_activas'], false), 'sub' => 'media de ' . $mediaCarga . ' por comercial'],
      ['label' => 'Inversión en compras', 'value' => cv_money($adm['importe_total']), 'color' => 'emerald', 'icon' => 'wallet',
       'url' => $panelUrl(['estado' => 'comprada'], false), 'sub' => 'total pagado en el periodo'],
    ], '#main-content', 'innerHTML');
    ?>

    <!-- Tabla del equipo: quién lleva qué, quién cierra y quién está abandonando. -->
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
        <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5">
          <i data-lucide="users-round" class="w-3.5 h-3.5 text-indigo-500"></i>Equipo comercial</p>
        <a href="router.php?view=capt_ranking" hx-get="router.php?view=capt_ranking" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
           class="text-[11.5px] text-indigo-600 hover:underline">Ranking completo y exportable →</a>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead class="bg-slate-900">
            <tr>
              <?= cv_th_plain('Comercial') ?>
              <?= cv_th_plain('Cartera viva', 'right') ?>
              <?= cv_th_plain('% carga', 'right') ?>
              <?= cv_th_plain('Nuevas', 'right') ?>
              <?= cv_th_plain('Compradas', 'right') ?>
              <?= cv_th_plain('Importe', 'right') ?>
              <?= cv_th_plain('Conversión', 'right') ?>
              <?= cv_th_plain('Llamadas', 'right') ?>
              <?= cv_th_plain('% contesta', 'right') ?>
              <?= cv_th_plain('Sin contacto', 'right') ?>
              <?= cv_th_plain('Seg. vencidos', 'right') ?>
              <?= cv_th_plain('Su panel', 'right') ?>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$adm['equipo']): ?>
              <?= cv_empty(12, 'Ningún comercial con actividad en el periodo seleccionado.', 'users') ?>
            <?php else: foreach ($adm['equipo'] as $r): ?>
              <tr class="hover:bg-slate-50">
                <td class="px-3 py-2 font-semibold text-primary whitespace-nowrap"><?= s((string)$r['nombre']) ?></td>
                <td class="px-3 py-2 text-right"><?= (int)$r['activas'] ?></td>
                <td class="px-3 py-2 text-right text-secondary"><?= number_format((float)$r['carga'], 1, ',', '.') ?> %</td>
                <td class="px-3 py-2 text-right"><?= (int)$r['nuevas'] ?></td>
                <td class="px-3 py-2 text-right font-semibold text-emerald-700"><?= (int)$r['compradas'] ?></td>
                <td class="px-3 py-2 text-right whitespace-nowrap"><?= s(cv_money((float)$r['importe'])) ?></td>
                <td class="px-3 py-2 text-right"><?= $r['tasa'] === null ? '—' : number_format((float)$r['tasa'], 1, ',', '.') . ' %' ?></td>
                <td class="px-3 py-2 text-right"><?= (int)$r['llamadas'] ?></td>
                <td class="px-3 py-2 text-right"><?= $r['pct_c'] === null ? '—' : number_format((float)$r['pct_c'], 1, ',', '.') . ' %' ?></td>
                <td class="px-3 py-2 text-right <?= (int)$r['sin_contacto'] > 0 ? 'text-orange-600 font-semibold' : 'text-secondary' ?>"><?= (int)$r['sin_contacto'] ?></td>
                <td class="px-3 py-2 text-right <?= (int)$r['seg_venc'] > 0 ? 'text-red-600 font-semibold' : 'text-secondary' ?>"><?= (int)$r['seg_venc'] ?></td>
                <td class="px-3 py-2 text-right">
                  <?php /* El panel individual es la vista `metrica_comercial`: si el
                           usuario no la tiene concedida, no se le ofrece el enlace. */
                  if ((int)$r['id'] > 0 && $puedeCom): $u = $dashUrl('comercial', (int)$r['id']); ?>
                    <a href="<?= s($u) ?>" hx-get="<?= s($u) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                       class="inline-flex items-center gap-1 text-[11.5px] font-semibold text-indigo-600 hover:text-indigo-800">
                      Ver <i data-lucide="arrow-right" class="w-3 h-3"></i></a>
                  <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($ambito === 'comercial'): ?>
  <!-- ══ COMERCIAL · su propia operativa: lo que hace y lo que tiene pendiente ══ -->
  <div id="cv-dash-guide-comercial" class="mb-4">
    <div class="flex items-center gap-2 mb-2">
      <i data-lucide="user-round" class="w-4 h-4 text-emerald-600"></i>
      <h2 class="text-[14px] font-bold text-primary">Mi operativa · <?= s($comNombre) ?></h2>
      <span class="text-[11px] text-secondary">sus seguimientos y sus cierres</span>
    </div>
    <?php
    echo cv_kpis([
      ['label' => 'Seguimientos para hoy', 'value' => $kSegHoy, 'color' => 'indigo', 'icon' => 'calendar-clock',
       'url' => null, 'sub' => 'pendientes en la agenda de arriba'],
      ['label' => 'Seguimientos vencidos', 'value' => $kSegVenc, 'color' => 'red', 'icon' => 'alarm-clock-off',
       'url' => null, 'sub' => 'pasaron de fecha sin completarse'],
      ['label' => 'Seguimientos completados', 'value' => $mi['seg_hechos'], 'color' => 'emerald', 'icon' => 'check-check',
       'url' => null, 'sub' => $mi['seg_pend'] . ' pendientes en su agenda'],
      ['label' => 'Contratos firmados', 'value' => $mi['contratos'], 'color' => 'amber', 'icon' => 'file-signature',
       'url' => $panelUrl(['estado' => 'contrato_firmado'], false), 'sub' => 'pasados a firma en el periodo'],
      // El enlace al ranking (datos de TODO el equipo) solo con permiso de
      // administración: el comercial ve su posición, no la de los demás.
      ['label' => 'Posición en el equipo', 'value' => $mi['pos'] === null ? '—' : '#' . $mi['pos'], 'color' => 'indigo', 'icon' => 'trophy',
       'url' => $puedeAdmin ? 'router.php?view=capt_ranking' : null, 'sub' => $mi['cuota'] === null
            ? 'sin compras en el periodo'
            : number_format((float)$mi['cuota'], 1, ',', '.') . ' % de las ' . $mi['empresa_compradas'] . ' compras de la empresa'],
    ], '#main-content', 'innerHTML');
    ?>
  </div>
  <?php endif; ?>

  <?php if ($kCompVenc > 0): ?>
  <div class="mb-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 flex flex-wrap items-center justify-between gap-2">
    <p class="text-[12.5px] font-semibold text-red-700 flex items-center gap-2">
      <i data-lucide="alert-octagon" class="w-4 h-4"></i>
      Hay <?= (int)$kCompVenc ?> compromiso<?= $kCompVenc === 1 ? '' : 's' ?> de depósito vencido<?= $kCompVenc === 1 ? '' : 's' ?> sin resolver.
      Revisa esas captaciones antes de que el propietario reclame.</p>
    <a href="<?= s($panelUrl(['tipo' => 'deposito_venta'], false)) ?>"
       hx-get="<?= s($panelUrl(['tipo' => 'deposito_venta'], false)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-red-300 bg-white text-[12px] font-semibold text-red-700 hover:bg-red-100">
      <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>Ver depósitos de venta</a>
  </div>
  <?php endif; ?>

  <!-- ══ Gráficas nuevas v1.5.0: objeciones, embudo y conversión ══ -->
  <div id="cv-dash-guide-graficas-150" class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <?= cv_dash_chart('cv-ch-objeciones', 'Objeciones del periodo',
          'Por qué no venden: % sobre los ' . $objTotal . ' contactos con objeción registrada',
          $chartObjeciones, cv_dash_fallback($fbObj)) ?>
    <?= cv_dash_chart('cv-ch-embudo', 'Embudo del pipeline',
          'Cuántas captaciones creadas en el periodo alcanzan cada etapa',
          $chartEmbudo, cv_dash_fallback($fbEmbudo)) ?>
  </div>

  <div class="mb-4">
    <?= cv_dash_chart('cv-ch-conversion', 'Conversión por plataforma',
          'Compradas sobre creadas del periodo, en % y en absolutos',
          $chartConversion, cv_dash_fallback($fbConv)) ?>
  </div>

  <!-- La comparativa por comercial solo tiene sentido en administración: en el
       ámbito comercial sería una sola barra y su equivalente ya está arriba. -->
  <div id="cv-dash-guide-graficas" class="grid grid-cols-1 <?= $ambito === 'admin' ? 'lg:grid-cols-2' : '' ?> gap-4 mb-4">
    <?= cv_dash_chart('cv-ch-plataforma', 'Captaciones por plataforma de origen',
          $ambito === 'admin' ? 'Dónde se están encontrando las oportunidades' : 'Dónde encuentra ' . $comNombre . ' sus oportunidades',
          $chartPlataforma, cv_dash_fallback($fbPlat)) ?>
    <?php if ($ambito === 'admin'): ?>
      <?= cv_dash_chart('cv-ch-comercial', 'Captaciones y cierres por comercial',
            'Volumen captado frente a compras cerradas', $chartComercial, cv_dash_fallback($fbCom)) ?>
    <?php endif; ?>
  </div>

  <div class="mb-4">
    <?= cv_dash_chart('cv-ch-evolucion', 'Evolución mensual: creadas frente a cerradas',
          'Últimos 12 meses', $chartEvolucion, cv_dash_fallback($fbEvol), 300) ?>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <?= cv_dash_chart('cv-ch-estado', 'Distribución por estado',
          'Captaciones dadas de alta en el periodo', $pieCfg($dataEstado), cv_dash_fallback($fbEstado)) ?>
    <?= cv_dash_chart('cv-ch-tipo', 'Distribución por tipo de captación',
          'Compra directa, depósito, intermediación o permuta', $pieCfg($dataTipo), cv_dash_fallback($fbTipo)) ?>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <?= cv_dash_chart('cv-ch-marcas', 'Marcas más captadas', 'Top 10 del periodo', $chartMarcas, cv_dash_fallback($fbMarca)) ?>
    <?= cv_dash_chart('cv-ch-provincias', 'Captaciones por provincia', 'Top 12 del periodo', $chartProvincias, cv_dash_fallback($fbProv)) ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo cv_flash_toast($flash) . cv_saved_toast();
?>
<div data-module-root="captacion_vehiculos" hx-history="false">
  <?php
  echo cv_page_header('layout-dashboard',
      $ambito === 'admin' ? 'Panel de captación · Administración' : 'Panel de captación · Comercial',
      $ambito === 'admin'
        ? 'Métricas de toda la empresa: qué entra, qué se compra, cómo está repartido el trabajo y qué se está perdiendo.'
        : 'Métricas de ' . $comNombre . ': su cartera, su agenda de seguimientos y el resultado de su propia actividad.',
      // El ranking compara a todo el equipo: solo lo ofrece a quien tiene el
      // permiso de administración. El comercial raso no ve ni el botón.
      ($puedeAdmin ? '<span id="cv-dash-guide-ranking">' . cv_btn('router.php?view=capt_ranking', 'trophy', 'Ranking de comerciales', 'secondary') . '</span>' : '')
      . cv_btn('router.php?view=capt_panel', 'crosshair', 'Captaciones', 'secondary')
      . cv_guide_button('dashboard'),
      'router.php?view=capt_panel', 'Captaciones');
  ?>

  <?php
  // ── Selector de ámbito: Administración (toda la empresa) / Comercial (uno) ──
  // Cada pestaña es una VISTA con permiso propio (`metrica_admin` /
  // `metrica_comercial`): solo se pinta la que el grupo del usuario tenga
  // concedida, y si solo tiene una no se pinta la barra de pestañas. Cambiar de
  // ámbito recarga la vista completa (#main-content) para que el formulario de
  // periodo —que vive fuera de la región recargable— viaje con el ámbito bueno.
  $tabsAmbito = [];
  if ($puedeAdmin) {
      $tabsAmbito['admin'] = ['label' => 'Administración', 'icon' => 'building-2', 'url' => $dashUrl('admin')];
  }
  if ($puedeCom) {
      $tabsAmbito['comercial'] = ['label' => 'Comercial' . ($ambito === 'comercial' ? ' · ' . $comNombre : ''),
                                  'icon' => 'user-round', 'url' => $dashUrl('comercial', $comSel)];
  }
  if (count($tabsAmbito) > 1) {
      echo '<div id="cv-dash-guide-ambito">' . cv_tabs($tabsAmbito, $ambito, '#main-content', 'innerHTML') . '</div>';
  }

  // El selector de comercial solo lo ve quien puede mirar a otros (ámbito de
  // administración): para el resto, sus métricas son las suyas y punto.
  if ($puedeElegirComercial && $ambito === 'comercial'):
    $comerciales = cv_users_options();
  ?>
  <form hx-get="router.php?view=<?= s($vistaActual) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
        hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="ambito" value="comercial">
    <input type="hidden" name="periodo" value="<?= s($periodo) ?>">
    <input type="hidden" name="desde" value="<?= s($gDesde) ?>">
    <input type="hidden" name="hasta" value="<?= s($gHasta) ?>">
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-2">
      <i data-lucide="user-round" class="w-3.5 h-3.5 text-indigo-500"></i>Comercial analizado
      <select name="com" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <?php
        if (!isset($comerciales[$comSel])) $comerciales[$comSel] = $comNombre;
        foreach ($comerciales as $cid => $cnom):
            if ((int)$cid <= 0) continue; ?>
          <option value="<?= (int)$cid ?>" <?= (int)$cid === $comSel ? 'selected' : '' ?>><?= s((string)$cnom) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <span class="text-[11px] text-secondary">Todas las cifras de abajo son solo de esta persona.</span>
  </form>
  <?php endif; ?>

  <!-- Selector de periodo FUERA de la región recargable (BUILD_SPEC §1.4): al
       recargar #cv-dash-region por HTMX el formulario no se reemplaza y el
       selector conserva foco y valor. El hidden `view` no se incluye: ya viaja
       en la URL del hx-get. -->
  <form id="cv-dash-filtros" hx-get="router.php?view=<?= s($vistaActual) ?>" hx-target="#cv-dash-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input delay:400ms"
        hx-sync="this:replace"
        class="flex flex-wrap items-end gap-2 mb-4">
    <input type="hidden" name="partial" value="1">
    <!-- El ámbito viaja con el formulario: al recargar solo la región por HTMX
         los parámetros de la URL original no se conservan. -->
    <input type="hidden" name="ambito" value="<?= s($ambito) ?>">
    <?php if ($ambito === 'comercial'): ?><input type="hidden" name="com" value="<?= (int)$comSel ?>"><?php endif; ?>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Periodo
      <select name="periodo" class="block mt-1 rounded-lg border border-slate-300 px-2 py-1.5 text-[12.5px]">
        <option value="dia"    <?= $periodo === 'dia'    ? 'selected' : '' ?>>Hoy</option>
        <option value="semana" <?= $periodo === 'semana' ? 'selected' : '' ?>>Esta semana</option>
        <option value="mes"    <?= $periodo === 'mes'    ? 'selected' : '' ?>>Este mes</option>
        <option value="anio"   <?= $periodo === 'anio'   ? 'selected' : '' ?>>Este año</option>
        <option value="rango"  <?= $periodo === 'rango'  ? 'selected' : '' ?>>Rango personalizado…</option>
      </select>
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Desde
      <input type="date" name="desde" value="<?= s($gDesde !== '' ? $gDesde : $ini) ?>"
             class="block mt-1 rounded-lg border border-slate-300 px-2 py-1.5 text-[12.5px]">
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Hasta
      <input type="date" name="hasta" value="<?= s($gHasta !== '' ? $gHasta : $fin) ?>"
             class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> mt-1">
    </label>
    <p class="text-[11px] text-secondary pb-1.5">Las fechas solo se aplican con el periodo «Rango personalizado».</p>
  </form>

  <?= $regionHtml ?>
</div>

<script data-fragment-script="cv-guide-steps-dashboard">
window.cvGuideSteps = window.cvGuideSteps || {};
window.cvGuideSteps.dashboard = [
  { sel: null, title: 'Panel de captación', text: 'Toda la actividad de captación resumida: cuántas oportunidades entran, cuántas acaban en compra, cuánto margen hay sobre la mesa y qué se está quedando parado. Por defecto muestra el mes en curso. El panel está dividido en dos ámbitos: Administración (toda la empresa) y Comercial (una sola persona).' },
  <?php if ($puedeAdmin && $puedeCom): ?>
  { sel: '#cv-dash-guide-ambito', title: 'Administración y Comercial', text: 'Administración mide la empresa entera y añade el gobierno del equipo: reparto de carga, captaciones sin asignar, scrapeados por repartir y traspasos pendientes. Comercial mide a una sola persona: cartera, agenda y actividad propias, con un selector para elegir a quién se mira. Cada pestaña se concede por separado desde los permisos del CRM (vistas «metrica_admin» y «metrica_comercial»): quien solo tenga la de Comercial entra directamente en su propio panel, sin selector y sin ver los datos de sus compañeros.' },
  <?php endif; ?>
  { sel: '#cv-dash-guide-agenda', title: 'Agenda de hoy', text: 'Lo primero que hay que trabajar hoy, se mire el periodo que se mire: seguimientos programados para hoy, los vencidos, los leads olvidados, las rachas de llamadas sin respuesta y lo que detecta el scrapper (bajadas de precio, anuncios retirados y republicados). En el ámbito comercial son solo los suyos. Cada fila abre la ficha de esa captación y, si su teléfono está repetido, lleva el chip rojo «Ya registrado» con el mismo aviso que en Scrapeados.' },
  { sel: '#cv-dash-filtros', title: 'Periodo', text: 'Elige hoy, esta semana, este mes, este año o un rango personalizado. Al cambiarlo se recalculan las tarjetas y las gráficas al instante, sin recargar la página, conservando el ámbito y el comercial seleccionados.' },
  { sel: '#cv-dash-guide-kpis', title: 'Indicadores del periodo', text: 'Las cuatro cifras esenciales del periodo: captaciones nuevas, activas en el pipeline, vehículos comprados y tasa de conversión. Cada tarjeta es un enlace: al pulsarla se abre el listado de captaciones con ese mismo filtro ya aplicado (y con el comercial ya filtrado si estás en su ámbito).' },
  <?php if ($ambito === 'admin'): ?>
  { sel: '#cv-dash-guide-admin', title: 'Administración de la empresa', text: 'Comerciales con actividad, cartera viva del equipo e inversión total en compras del periodo. Debajo, la tabla del equipo comercial a comercial —carga, cierres, importe, conversión, llamadas, abandono y seguimientos vencidos— con un enlace directo al panel individual de cada uno.' },
  <?php else: ?>
  { sel: '#cv-dash-guide-comercial', title: 'Mi operativa', text: 'Sus seguimientos (los de hoy, los vencidos y los completados en el periodo, con los pendientes al lado) y su éxito: contratos firmados y su posición y cuota dentro del equipo. Las compradas y la tasa de conversión están en los indicadores de arriba, ya filtrados por esta persona.' },
  <?php endif; ?>
  { sel: '#cv-dash-guide-graficas-150', title: 'Objeciones, embudo y conversión', text: 'Las gráficas de venta: qué objeciones ponen los propietarios (en % sobre los contactos con objeción del periodo), cuántas captaciones alcanzan cada etapa del pipeline y qué plataforma convierte mejor de creada a comprada.' },
  { sel: '#cv-dash-guide-graficas', title: 'Gráficas', text: '<?= $ambito === 'admin'
        ? 'Plataformas de origen, comparativa por comercial, evolución mensual de captadas frente a compradas, distribución por estado y por tipo, marcas más captadas y reparto por provincia.'
        : 'Plataformas de origen, evolución mensual de captadas frente a compradas, distribución por estado y por tipo, marcas más captadas y reparto por provincia, siempre de este comercial (la comparativa entre comerciales vive en el ámbito Administración).' ?> Los colores son los mismos que los de los chips del módulo.' }<?php if ($puedeAdmin): ?>,
  { sel: '#cv-dash-guide-ranking', title: 'Ranking de comerciales', text: 'Si quieres el detalle persona a persona (cierres, margen, tiempos y abandono), pasa al ranking: es la misma información desglosada por comercial y exportable a PDF o Excel.' }
<?php endif; ?>];
</script>
<?= cv_guide_engine_js() ?>
<?= cv_shared_js() ?>
<script data-fragment-script="cv-dashboard">
(function () {
  if (window.__cvDashInit) return;
  window.__cvDashInit = true;

  // Degradado de gráficas: CRMECharts monta el contenedor declarativo cuando el
  // bloque se acerca al viewport. Si pasado el margen de cortesía el runtime no
  // está o el contenedor sigue vacío, se muestra el diagrama de barras HTML con
  // los mismos datos (nunca un hueco vacío).
  function revisar(caja) {
    var chart = caja.querySelector('[data-crm-chart]');
    var fb    = caja.querySelector('[data-cv-chart-fallback]');
    if (!chart || !fb) return;
    var montado = !!window.CRMECharts && chart.childElementCount > 0;
    if (montado) { fb.hidden = true; chart.style.display = ''; return; }
    chart.style.display = 'none';
    fb.hidden = false;
  }

  function revisarTodas() {
    var cajas = document.querySelectorAll('[data-cv-chart]');
    for (var i = 0; i < cajas.length; i++) {
      (function (caja) {
        // Se comprueba dos veces: al montar la región y algo más tarde, por si
        // el asset de ECharts llega con retraso (carga perezosa del core).
        setTimeout(function () { revisar(caja); }, 1500);
        setTimeout(function () { revisar(caja); }, 4000);
      })(cajas[i]);
    }
  }

  revisarTodas();
  document.body.addEventListener('htmx:afterSettle', function () { revisarTodas(); });

  // Evita repetir la misma consulta de periodo (el `change` al salir del campo
  // repetía la que el `input` ya había lanzado).
  var ultimaQuery = null;
  document.body.addEventListener('htmx:configRequest', function (evt) {
    var d = evt.detail || {};
    if (!d.elt || d.elt.id !== 'cv-dash-filtros') return;
    var pares = Object.keys(d.parameters || {}).sort().map(function (k) { return k + '=' + d.parameters[k]; }).join('&');
    if (pares === ultimaQuery) { evt.preventDefault(); return; }
    ultimaQuery = pares;
  });
})();
</script>
