<?php
/**
 * NEX Obras · gob_seguimientos — lib del módulo (Seguimientos comerciales).
 *
 * Carga la lib compartida de la suite (gob_base/lib.php: portabilidad SQL,
 * formato, settings, permisos, probes, UI y export) y añade los catálogos de
 * DOMINIO del pipeline comercial renombrados del monolito gestion_obras
 * (helpers.php) con prefijo gobs_: canales/clasificaciones/estados de lead,
 * etapas del pipeline (tabla gob_etapas gestionable) y estados de oportunidad,
 * más el motor de scoring IA de leads (engine.php → gobs_lead_score).
 */

if (defined('GOB_SEGUIMIENTOS_LIB')) return;
define('GOB_SEGUIMIENTOS_LIB', 1);

require_once __DIR__ . '/../gob_base/lib.php';

// ── Catálogos de dominio del CRM comercial (claves = enums del install SQL) ──

// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS
// Cada entrada: ['label' => …, 'color' => token, 'icon' => lucide?]
// Claves = enums/defaults exactos de db/install.sqlite.sql.
// ═══════════════════════════════════════════════════════════════════════════

// ── CRM comercial ────────────────────────────────────────────────────────────

function gobs_canales_lead(): array {
    return gob_catalog('seguimientos.canales_lead', [
        'web'        => ['label' => 'Web',         'color' => 'sky',     'icon' => 'globe'],
        'idealista'  => ['label' => 'Idealista',   'color' => 'lime',    'icon' => 'building-2'],
        'fotocasa'   => ['label' => 'Fotocasa',    'color' => 'violet',  'icon' => 'home'],
        'facebook'   => ['label' => 'Facebook',    'color' => 'blue',    'icon' => 'facebook'],
        'linkedin'   => ['label' => 'LinkedIn',    'color' => 'indigo',  'icon' => 'linkedin'],
        'instagram'  => ['label' => 'Instagram',   'color' => 'fuchsia', 'icon' => 'instagram'],
        'google_ads' => ['label' => 'Google Ads',  'color' => 'amber',   'icon' => 'search'],
        'meta_ads'   => ['label' => 'Meta Ads',    'color' => 'teal',    'icon' => 'megaphone'],
        'referido'   => ['label' => 'Referido',    'color' => 'emerald', 'icon' => 'handshake'],
        'manual'     => ['label' => 'Alta manual', 'color' => 'slate',   'icon' => 'pencil'],
    ]);
}

function gobs_clasificaciones_lead(): array {
    return gob_catalog('seguimientos.clasificaciones_lead', [
        'caliente' => ['label' => 'Caliente', 'color' => 'red',   'icon' => 'flame'],
        'templado' => ['label' => 'Templado', 'color' => 'amber', 'icon' => 'thermometer'],
        'frio'     => ['label' => 'Frío',     'color' => 'sky',   'icon' => 'snowflake'],
    ]);
}

function gobs_estados_lead(): array {
    return gob_catalog('seguimientos.estados_lead', [
        'nuevo'       => ['label' => 'Nuevo',       'color' => 'blue'],
        'contactado'  => ['label' => 'Contactado',  'color' => 'indigo'],
        'cualificado' => ['label' => 'Cualificado', 'color' => 'emerald'],
        'descartado'  => ['label' => 'Descartado',  'color' => 'slate'],
    ]);
}

/** Etapas del pipeline por defecto (semilla y fallback si no hay tabla). */
function gobs_etapas_pipeline_defaults(): array {
    return [
        'contacto'    => ['label' => 'Contacto',          'color' => 'slate',   'icon' => 'phone'],
        'visita'      => ['label' => 'Visita / Medición', 'color' => 'blue',    'icon' => 'map-pin'],
        'presupuesto' => ['label' => 'Presupuesto',       'color' => 'indigo',  'icon' => 'calculator'],
        'negociacion' => ['label' => 'Negociación',       'color' => 'amber',   'icon' => 'handshake'],
        'firma'       => ['label' => 'Firma',             'color' => 'emerald', 'icon' => 'pen-line'],
    ];
}

/** Crea la tabla gob_etapas si falta y la siembra con los valores por defecto. */
function gobs_etapas_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $mysql = gob_is_mysql($pdo);
    $pdo->exec($mysql
        ? "CREATE TABLE IF NOT EXISTS gob_etapas (
             id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
             clave VARCHAR(191) NOT NULL UNIQUE,
             label VARCHAR(191) NOT NULL,
             color VARCHAR(32) NOT NULL DEFAULT 'slate',
             icon VARCHAR(64) NOT NULL DEFAULT 'circle',
             orden INT NOT NULL DEFAULT 0,
             activo TINYINT NOT NULL DEFAULT 1
           ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        : "CREATE TABLE IF NOT EXISTS gob_etapas (
             id INTEGER PRIMARY KEY AUTOINCREMENT,
             clave TEXT NOT NULL UNIQUE,
             label TEXT NOT NULL,
             color TEXT NOT NULL DEFAULT 'slate',
             icon TEXT NOT NULL DEFAULT 'circle',
             orden INTEGER NOT NULL DEFAULT 0,
             activo INTEGER NOT NULL DEFAULT 1
           )");
    if ((int)$pdo->query("SELECT COUNT(*) FROM gob_etapas")->fetchColumn() === 0) {
        $st = $pdo->prepare("INSERT INTO gob_etapas (clave, label, color, icon, orden) VALUES (?,?,?,?,?)");
        $i = 1; // orden = posición humana 1..N (etapa_save renumera igual)
        foreach (gobs_etapas_pipeline_defaults() as $clave => $v) {
            $st->execute([$clave, $v['label'], $v['color'], $v['icon'], $i++]);
        }
    }
}

/**
 * Etapas del pipeline comercial (gestionables desde BD), en orden de avance.
 * Lee de gob_etapas; si no hay conexión o tabla, cae a los valores por defecto.
 */
function gobs_etapas_pipeline(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return gobs_etapas_pipeline_defaults();
    try {
        gobs_etapas_ensure($pdo);
        gobs_pipeline_v2_ensure($pdo);
        $rows = $pdo->query("SELECT id, clave, label, color, icon, orden FROM gob_etapas WHERE activo = 1 ORDER BY orden, id")
                    ->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[$r['clave']] = ['id' => (int)$r['id'], 'label' => $r['label'], 'color' => $r['color'], 'icon' => $r['icon'], 'orden' => (int)$r['orden']];
        }
        return $cache = ($out ?: gobs_etapas_pipeline_defaults());
    } catch (Throwable $e) {
        return gobs_etapas_pipeline_defaults();
    }
}

function gobs_estados_oportunidad(): array {
    return gob_catalog('seguimientos.estados_oportunidad', [
        'abierta' => ['label' => 'Abierta', 'color' => 'blue'],
        'ganada'  => ['label' => 'Ganada',  'color' => 'emerald'],
        'perdida' => ['label' => 'Perdida', 'color' => 'red'],
    ]);
}

/**
 * Motivos de PÉRDIDA de una oportunidad (catálogo configurable). Se guardan
 * como CLAVE en gob_oportunidades.motivo_perdida para poder explotarlos en la
 * analítica del funnel; el texto libre del usuario va a la columna aparte
 * motivo_perdida_detalle. Las oportunidades perdidas ANTES de esta versión
 * tienen texto libre en motivo_perdida: gobs_motivo_perdida_label() las
 * etiqueta como «Otro (texto libre)» sin perder el contenido.
 */
function gobs_motivos_perdida(): array {
    return gob_catalog('seguimientos.motivos_perdida', [
        'precio'              => ['label' => 'Precio',              'color' => 'rose',    'icon' => 'euro'],
        'plazo'               => ['label' => 'Plazo',               'color' => 'amber',   'icon' => 'calendar-clock'],
        'competencia'         => ['label' => 'Competencia',         'color' => 'violet',  'icon' => 'users'],
        'no_responde'         => ['label' => 'No responde',         'color' => 'slate',   'icon' => 'phone-off'],
        'proyecto_cancelado'  => ['label' => 'Proyecto cancelado',  'color' => 'sky',     'icon' => 'ban'],
        'otro'                => ['label' => 'Otro',                'color' => 'slate',   'icon' => 'help-circle'],
    ]);
}

/** Etiqueta legible de un motivo de pérdida (soporta el texto libre histórico). */
function gobs_motivo_perdida_label(?string $clave): string {
    $clave = trim((string)$clave);
    if ($clave === '') return '—';
    $cat = gobs_motivos_perdida();
    if (isset($cat[$clave])) return (string)$cat[$clave]['label'];
    return $clave; // registro antiguo con texto libre: se muestra tal cual
}

/**
 * Tipos de pipeline según el negocio (obra/reserva/presupuesto): las
 * oportunidades se filtran por esta clave (gob_oportunidades.tipo_pipeline).
 * DECISIÓN DE DISEÑO: las ETAPAS (gob_etapas) se mantienen COMPARTIDAS entre
 * los tres pipelines por simplicidad (contacto→visita→presupuesto→
 * negociación→firma sirve razonablemente para los tres tipos de negocio de
 * un CRM de construcción). Si en el futuro se necesitan etapas propias por
 * tipo, gob_etapas ya admite una columna `tipo_pipeline` nullable (NULL =
 * aplica a todos) — no ha sido necesario para esta iteración.
 */
function gobs_tipos_pipeline(): array {
    return gob_catalog('seguimientos.tipos_pipeline', [
        'obra'        => ['label' => 'Obra / Reforma', 'color' => 'indigo', 'icon' => 'hard-hat'],
        'reserva'     => ['label' => 'Reserva',         'color' => 'teal',   'icon' => 'calendar-check'],
        'presupuesto' => ['label' => 'Presupuesto',     'color' => 'amber',  'icon' => 'calculator'],
    ]);
}

/** Umbral configurable (días) de cuello de botella / revisión de estancadas. Por defecto 21 (mismo valor que el borde ámbar histórico). */
function gobs_pipeline_dias_estancado(): int {
    $n = (int)gob_setting_get('gob_pipeline_dias_estancado', 21);
    return $n > 0 ? $n : 21;
}

/**
 * Columnas extra del módulo sobre gob_oportunidades (tipo_pipeline): en
 * instalaciones ya desplegadas el install SQL no se re-ejecuta, así que el
 * ALTER idempotente vive aquí (mismo patrón que gob_clients_ensure_columns
 * de gob_base). Se llama desde gobs_etapas_pipeline() para no tener que
 * tocar cada punto de entrada del módulo.
 */
function gobs_oportunidades_ensure_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $rows = gob_is_mysql($pdo)
            ? $pdo->query('SHOW COLUMNS FROM gob_oportunidades')->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('PRAGMA table_info(gob_oportunidades)')->fetchAll(PDO::FETCH_ASSOC);
        $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
        if (!$cols) return;
        if (!in_array('tipo_pipeline', $cols, true)) {
            $pdo->exec('ALTER TABLE gob_oportunidades ADD COLUMN tipo_pipeline '
                . (gob_is_mysql($pdo) ? "VARCHAR(64) NOT NULL DEFAULT 'obra'" : "TEXT NOT NULL DEFAULT 'obra'"));
        }
        // Detalle libre del motivo de pérdida: motivo_perdida pasa a guardar la
        // CLAVE del catálogo (explotable en analítica) y el texto del comercial
        // vive aquí, sin mezclarse con la clave.
        if (!in_array('motivo_perdida_detalle', $cols, true)) {
            $pdo->exec('ALTER TABLE gob_oportunidades ADD COLUMN motivo_perdida_detalle '
                . (gob_is_mysql($pdo) ? 'TEXT NULL' : 'TEXT'));
        }
    } catch (Throwable $e) { /* sin permisos de ALTER u otra causa: no romper la vista */ }
}

/** Crea gob_etapa_historial si falta (historial real de movimientos de etapa para el funnel de conversión). */
function gobs_etapa_historial_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $mysql = gob_is_mysql($pdo);
    try {
        $pdo->exec($mysql
            ? "CREATE TABLE IF NOT EXISTS gob_etapa_historial (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 oportunidad_id INT NOT NULL,
                 etapa_anterior VARCHAR(191) NULL,
                 etapa_nueva VARCHAR(191) NOT NULL,
                 fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_etapa_historial (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 oportunidad_id INTEGER NOT NULL,
                 etapa_anterior TEXT,
                 etapa_nueva TEXT NOT NULL,
                 fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_gob_etapa_hist_opp ON gob_etapa_historial(oportunidad_id)');
    } catch (Throwable $e) { /* sin permisos: el funnel cae al snapshot */ }
}

/** Crea gob_opp_tareas si falta (tareas/recordatorios ligados a una oportunidad). */
function gobs_opp_tareas_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $mysql = gob_is_mysql($pdo);
    try {
        $pdo->exec($mysql
            ? "CREATE TABLE IF NOT EXISTS gob_opp_tareas (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 oportunidad_id INT NOT NULL,
                 titulo VARCHAR(255) NOT NULL,
                 fecha_limite DATE NULL,
                 completada TINYINT NOT NULL DEFAULT 0,
                 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS gob_opp_tareas (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 oportunidad_id INTEGER NOT NULL,
                 titulo TEXT NOT NULL,
                 fecha_limite TEXT,
                 completada INTEGER NOT NULL DEFAULT 0,
                 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_gob_opp_tareas_opp ON gob_opp_tareas(oportunidad_id)');
    } catch (Throwable $e) { /* sin permisos: el CRUD de tareas fallará con mensaje claro */ }
}

/**
 * Asegura TODO el esquema añadido en esta iteración (tipo_pipeline +
 * historial de etapas + tareas de oportunidad). Idempotente y barata
 * (guards static por proceso): se llama desde gobs_etapas_pipeline() para
 * que cualquier punto de entrada del módulo (vista o acción) quede cubierto
 * sin tener que tocar cada fichero uno a uno.
 */
function gobs_pipeline_v2_ensure(PDO $pdo): void {
    gobs_oportunidades_ensure_columns($pdo);
    gobs_etapa_historial_ensure($pdo);
    gobs_opp_tareas_ensure($pdo);
}

/**
 * Funnel de conversión entre etapas (en el orden de gobs_etapas_pipeline()).
 * Si gob_etapa_historial tiene registros, usa datos REALES (oportunidades
 * distintas que han entrado en cada etapa). Si está vacía (o es una
 * instalación recién ampliada), cae a un snapshot del estado ACTUAL: cuenta
 * cuántas oportunidades están, ahora mismo, en esa etapa o en una posterior
 * (el campo `etapa` no se toca al marcar ganada/perdida, así que el snapshot
 * sigue siendo válido también para oportunidades ya cerradas).
 * @return array{fuente:string, etapas: array<int, array>}
 */
function gobs_funnel(PDO $pdo): array {
    $etapas = gobs_etapas_pipeline();
    $claves = array_keys($etapas);
    gobs_etapa_historial_ensure($pdo);

    $histTotal = 0;
    try { $histTotal = (int)$pdo->query('SELECT COUNT(*) FROM gob_etapa_historial')->fetchColumn(); } catch (Throwable $e) {}

    $entradas = [];
    if ($histTotal > 0) {
        $fuente = 'historial';
        foreach ($claves as $k) {
            $st = $pdo->prepare('SELECT COUNT(DISTINCT oportunidad_id) FROM gob_etapa_historial WHERE etapa_nueva = ?');
            $st->execute([$k]);
            $movidos = (int)$st->fetchColumn();
            // Oportunidades que están/estuvieron en $k pero nunca generaron un
            // movimiento (creadas directamente en esa etapa y jamás arrastradas).
            $st2 = $pdo->prepare('SELECT COUNT(*) FROM gob_oportunidades o WHERE o.etapa = ?
                                    AND o.id NOT IN (SELECT oportunidad_id FROM gob_etapa_historial)');
            $st2->execute([$k]);
            $directos = (int)$st2->fetchColumn();
            $entradas[$k] = $movidos + $directos;
        }
    } else {
        $fuente = 'snapshot';
        $rows = $pdo->query('SELECT etapa, COUNT(*) c FROM gob_oportunidades GROUP BY etapa')->fetchAll(PDO::FETCH_ASSOC);
        $porEtapa = [];
        foreach ($rows as $r) $porEtapa[(string)$r['etapa']] = (int)$r['c'];
        foreach ($claves as $k) {
            $ordenK = (int)($etapas[$k]['orden'] ?? 0);
            $suma = 0;
            foreach ($claves as $k2) {
                if ((int)($etapas[$k2]['orden'] ?? 0) >= $ordenK) $suma += $porEtapa[$k2] ?? 0;
            }
            $entradas[$k] = $suma;
        }
    }

    $out = [];
    foreach (array_values($claves) as $i => $k) {
        $sig = $claves[$i + 1] ?? null;
        $conv = ($sig !== null && $entradas[$k] > 0) ? round($entradas[$sig] / $entradas[$k] * 100, 1) : null;
        $out[] = [
            'clave' => $k, 'label' => $etapas[$k]['label'], 'color' => $etapas[$k]['color'], 'icon' => $etapas[$k]['icon'] ?? 'circle',
            'entradas' => $entradas[$k], 'conversion_siguiente' => $conv,
        ];
    }
    return ['fuente' => $fuente, 'etapas' => $out];
}

/**
 * Desglose de MOTIVOS DE PÉRDIDA para la analítica de conversión (bloque del
 * Funnel). Agrupa gob_oportunidades.motivo_perdida de las oportunidades en
 * estado 'perdida' del pipeline indicado. Las claves desconocidas (texto libre
 * de registros anteriores al catálogo) se agrupan bajo 'otro' pero conservan
 * su etiqueta original en `libres` para no perder información.
 *
 * @return array{total:int, importe:float, motivos: array<int, array>, libres: array<int, array>}
 */
function gobs_motivos_perdida_stats(PDO $pdo, ?string $pipe = null): array {
    $cat = gobs_motivos_perdida();
    $where = "estado = 'perdida'";
    $params = [];
    if ($pipe !== null && $pipe !== '') { $where .= ' AND tipo_pipeline = ?'; $params[] = $pipe; }

    $rows = [];
    try {
        $st = $pdo->prepare("SELECT motivo_perdida AS m, COUNT(*) AS c, COALESCE(SUM(importe_estimado),0) AS imp
                               FROM gob_oportunidades WHERE $where GROUP BY motivo_perdida");
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { /* sin tabla/columna: bloque vacío, nunca fatal */ }

    $porClave = array_fill_keys(array_keys($cat), ['n' => 0, 'importe' => 0.0]);
    $libres = [];
    $total = 0; $importeTotal = 0.0;
    foreach ($rows as $r) {
        $m   = trim((string)($r['m'] ?? ''));
        $n   = (int)$r['c'];
        $imp = (float)$r['imp'];
        $total += $n; $importeTotal += $imp;
        if ($m !== '' && isset($porClave[$m])) {
            $porClave[$m]['n'] += $n;
            $porClave[$m]['importe'] += $imp;
        } else {
            // Sin motivo (registro anterior a la obligatoriedad) o texto libre.
            $porClave['otro']['n'] += $n;
            $porClave['otro']['importe'] += $imp;
            if ($m !== '') $libres[] = ['texto' => $m, 'n' => $n];
        }
    }

    $motivos = [];
    foreach ($cat as $k => $v) {
        $motivos[] = [
            'clave'    => $k,
            'label'    => (string)$v['label'],
            'color'    => (string)($v['color'] ?? 'slate'),
            'icon'     => (string)($v['icon'] ?? 'circle'),
            'n'        => $porClave[$k]['n'],
            'importe'  => round($porClave[$k]['importe'], 2),
            'pct'      => $total > 0 ? round($porClave[$k]['n'] / $total * 100, 1) : 0.0,
        ];
    }
    // Orden descendente por frecuencia: lo que más nos hace perder, primero.
    usort($motivos, fn($a, $b) => $b['n'] <=> $a['n']);
    usort($libres, fn($a, $b) => $b['n'] <=> $a['n']);

    return ['total' => $total, 'importe' => round($importeTotal, 2), 'motivos' => $motivos, 'libres' => $libres];
}

/**
 * Clasificación IA del lead con reglas visibles (score 0-100):
 *  - presupuesto_estimado: >50.000 € +30 · >20.000 € +20 · >8.000 € +10
 *  - canal: referido +20 · web/idealista/fotocasa +12 · google_ads/meta_ads +8
 *  - tipo_proyecto: obra_nueva/reforma_integral +15 · cocina/bano +8
 *  - interacciones registradas del lead: +5 cada una (máximo +20)
 *  - datos de contacto completos (email Y teléfono): +5
 *  - clasificación: caliente ≥60 · templado ≥30 · frio el resto
 *  - probabilidad de cierre = min(95, score): nunca prometemos certeza
 *
 * @return array{score: int, clasificacion: string, prob: float}
 */
function gobs_lead_score(PDO $pdo, array $lead): array
{
    $score = 0;

    // Presupuesto estimado: el importe manda en el interés comercial
    $presu = (float)($lead['presupuesto_estimado'] ?? 0);
    if ($presu > 50000)     $score += 30;
    elseif ($presu > 20000) $score += 20;
    elseif ($presu > 8000)  $score += 10;

    // Canal: el referido convierte mucho más que la captación fría
    $canal = (string)($lead['canal'] ?? '');
    if ($canal === 'referido')                                     $score += 20;
    elseif (in_array($canal, ['web', 'idealista', 'fotocasa'], true)) $score += 12;
    elseif (in_array($canal, ['google_ads', 'meta_ads'], true))       $score += 8;

    // Tipo de proyecto: los de mayor ticket puntúan más
    $tipo = (string)($lead['tipo_proyecto'] ?? '');
    if (in_array($tipo, ['obra_nueva', 'reforma_integral'], true)) $score += 15;
    elseif (in_array($tipo, ['cocina', 'bano'], true))             $score += 8;

    // Interacciones: el engagement real registrado en el timeline
    $leadId = (int)($lead['id'] ?? 0);
    if ($leadId > 0 && gob_table_exists($pdo, 'gob_interacciones')) { // timeline de Clientes 360°: sin él, el engagement no puntúa
        $st = $pdo->prepare("SELECT COUNT(*) FROM gob_interacciones WHERE entity_type = 'lead' AND entity_id = ?");
        $st->execute([$leadId]);
        $score += min(20, 5 * (int)$st->fetchColumn());
    }

    // Contacto completo: se puede trabajar por ambos canales
    if (trim((string)($lead['email'] ?? '')) !== '' && trim((string)($lead['telefono'] ?? '')) !== '') {
        $score += 5;
    }

    $score = max(0, min(100, $score));
    $clas  = $score >= 60 ? 'caliente' : ($score >= 30 ? 'templado' : 'frio');
    return ['score' => $score, 'clasificacion' => $clas, 'prob' => (float)min(95, $score)];
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core y que gob_obras). $key identifica el array de pasos
 * registrado en JS con window.gobsGuideSteps[$key] (namespace propio del
 * módulo para no colisionar con el de otros módulos gob_* cargados en la
 * misma sesión de administración).
 */
function gobs_guide_button(string $key): string {
    return '<button type="button" onclick="gobsGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo). Sin dependencias
 * de Alpine: cada paso es {sel, title, text} y si `sel` no está visible en
 * el DOM el tooltip se muestra centrado en vez de fallar.
 */
function gobs_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobs-guide-engine">
(function () {
  if (window.__gobsGuideEngineInit) return; window.__gobsGuideEngineInit = true;
  window.gobsGuideSteps = window.gobsGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobs-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #6366f1,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
    els.tooltip = document.createElement('div');
    els.tooltip.style.cssText = 'position:fixed;z-index:2002;width:340px;max-width:calc(100vw - 24px);background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid #e2e8f0;padding:16px;display:none;font-family:inherit';
    document.body.appendChild(els.backdrop);
    document.body.appendChild(els.highlight);
    document.body.appendChild(els.tooltip);
    els.backdrop.addEventListener('click', close);
  }

  function render() {
    var step = state.steps[state.i], n = state.steps.length;
    var target = step.sel ? document.querySelector(step.sel) : null;
    var visible = !!(target && target.offsetParent !== null);

    if (visible) {
      var r = target.getBoundingClientRect();
      els.highlight.style.display = 'block';
      els.highlight.style.top = (r.top - 6) + 'px';
      els.highlight.style.left = (r.left - 6) + 'px';
      els.highlight.style.width = (r.width + 12) + 'px';
      els.highlight.style.height = (r.height + 12) + 'px';
    } else {
      els.highlight.style.display = 'none';
    }

    var prevDisabled = state.i === 0;
    els.tooltip.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">' +
        '<h3 style="font-size:14px;font-weight:700;color:#0f172a;margin:0;line-height:1.3">' + step.title + '</h3>' +
        '<button type="button" data-gg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-gg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
        '</div>' +
      '</div>';
    els.tooltip.style.display = 'block';

    var tw = els.tooltip.offsetWidth || 340, pad = 14, tx, ty;
    if (visible) {
      var r2 = target.getBoundingClientRect();
      tx = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      ty = r2.bottom + 14;
      var th = els.tooltip.offsetHeight || 150;
      if (ty + th > window.innerHeight - pad) ty = Math.max(pad, r2.top - th - 14);
    } else {
      tx = window.innerWidth / 2 - tw / 2;
      ty = window.innerHeight / 2 - 90;
    }
    els.tooltip.style.left = tx + 'px';
    els.tooltip.style.top = ty + 'px';

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    els.tooltip.querySelector('[data-gg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-gg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-gg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.gobsGuideStart = function (key) {
    var steps = window.gobsGuideSteps[key];
    if (!steps || !steps.length) return;
    if (!els.backdrop) build();
    state.i = 0; state.steps = steps;
    els.backdrop.style.display = 'block';
    render();
  };

  window.addEventListener('resize', function () {
    if (els.tooltip && els.tooltip.style.display === 'block') render();
  });
})();
</script>
HTML;
}
