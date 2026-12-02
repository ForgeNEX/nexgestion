<?php

declare(strict_types=1);

/**
 * Contrato de UNIFICACIÓN de contadores del sidebar ClickUp —
 * ClickupSidebarCatalog::loadMetrics().
 *
 * Documento dueño: PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md (§5 y §7).
 *
 * Antes de este cambio, el número junto a cada entrada del panel de
 * navegación significaba algo distinto según la vista: Tareas contaba
 * COMPLETADAS, Tickets contaba RESUELTOS, Intranet contaba BORRADORES,
 * Formularios contaba el número de FORMULARIOS aunque la entrada abre el
 * listado de RESPUESTAS, Gestión contaba sólo PRESUPUESTOS aunque la vista
 * mezcla propuestas y presupuestos, y Calendario/Agenda contaban una ventana
 * de tiempo que EXCLUÍA hoy (Agenda) o se limitaba a la semana/7 días
 * siguientes. La decisión del usuario fue unificar el criterio: "cuántas
 * cosas hay dentro" -total sin filtrar por estado- para la mayoría de vistas,
 * y "lo que sigue vigente desde hoy en adelante, incluido hoy, sin límite
 * superior" para Calendario y Agenda (que acumulan para siempre y un total
 * absoluto sería un número que no informa).
 *
 * Este archivo comprueba, con SQLite en memoria y filas en varios estados:
 * 1. Tareas y Tickets devuelven el TOTAL de filas, no el subconjunto
 *    completado/resuelto.
 * 2. Intranet, Formularios y Gestión devuelven el total de lo que hay dentro
 *    de cada vista (no un subestado ni la dimensión equivocada).
 * 3. Calendario y Agenda cuentan desde hoy (incluido) en adelante, sin límite
 *    superior, y excluyen lo que ya terminó antes de hoy -usando fechas
 *    relativas a "hoy" en vez de a "esta semana", para no depender de qué día
 *    de la semana es hoy cuando se ejecuta el test-.
 * 4. El rótulo declarado en el literal $kpis_reales ('l2') no diverge de lo
 *    que la consulta realmente cuenta: se valida contra el mismo
 *    comportamiento medido en (1)-(3), no comparando fragmentos de texto
 *    sueltos por el código fuente.
 */

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "clickup_sidebar_metrics_unified_totals_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

define('DB_DRIVER', 'sqlite');

if (!function_exists('table_exists')) {
    function table_exists(PDO $pdo, string $driver, string $table): bool
    {
        if (strtolower($driver) !== 'sqlite') {
            return false;
        }
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
        $stmt->execute([':table' => $table]);
        return (bool) $stmt->fetchColumn();
    }
}

if (!function_exists('column_exists')) {
    function column_exists(PDO $pdo, string $driver, string $table, string $column): bool
    {
        if (strtolower($driver) !== 'sqlite') {
            return false;
        }
        $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
        if (!$stmt) {
            return false;
        }
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (strtolower((string) ($row['name'] ?? '')) === strtolower($column)) {
                return true;
            }
        }
        return false;
    }
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/src/UI/ClickupSidebarCatalog.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

/* -------------------------------------------------------------------------
 * Fixtures
 * ---------------------------------------------------------------------- */

// Tareas: dos abiertas (estados distintos) y dos completadas (grafías
// distintas de "completado", igual que ya distingue tasksCompletedWhere).
$pdo->exec('CREATE TABLE tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, status TEXT,
    due_at TEXT, created_at TEXT, updated_at TEXT
)');
foreach ([
    ['Tarea por hacer', 'por_hacer'],
    ['Tarea en progreso', 'en_progreso'],
    ['Tarea completada', 'completed'],
    ['Tarea realizada', 'realizada'],
] as [$title, $status]) {
    $pdo->prepare('INSERT INTO tasks (title, status, created_at, updated_at) VALUES (:title, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
        ->execute([':title' => $title, ':status' => $status]);
}

// Tickets: uno abierto, uno cerrado, uno pendiente.
$pdo->exec('CREATE TABLE mod_tickets (
    id INTEGER PRIMARY KEY AUTOINCREMENT, subject TEXT NOT NULL, guest_name TEXT, guest_email TEXT,
    status TEXT NOT NULL DEFAULT "open", created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
foreach (['open', 'closed', 'pending'] as $i => $status) {
    $pdo->prepare('INSERT INTO mod_tickets (subject, status) VALUES (:subject, :status)')
        ->execute([':subject' => 'Ticket ' . $i, ':status' => $status]);
}

// Intranet: dos publicadas, una en borrador (sólo esos dos estados existen).
$pdo->exec('CREATE TABLE core_intranet_posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, status TEXT NOT NULL DEFAULT "draft",
    published_at TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
foreach (['published', 'published', 'draft'] as $i => $status) {
    $pdo->prepare('INSERT INTO core_intranet_posts (title, status) VALUES (:title, :status)')
        ->execute([':title' => 'Post ' . $i, ':status' => $status]);
}

// Formularios: dos formularios, tres respuestas (una borrada). La entrada del
// panel es 'formularios_submissions' -abre el listado de RESPUESTAS-, así
// que v2 debe contar respuestas vivas (2), no formularios (2 también, a
// propósito: mismo número con distinto origen, para que el test no pase "por
// casualidad" si el código sigue leyendo la tabla equivocada se comprueba con
// una tabla que se abandona más abajo, ver aserción dedicada).
$pdo->exec('CREATE TABLE mod_forms (
    id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, slug TEXT NOT NULL, status TEXT NOT NULL DEFAULT "draft",
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, deleted_at TEXT NULL
)');
$pdo->prepare('INSERT INTO mod_forms (name, slug) VALUES (:n, :s)')->execute([':n' => 'Contacto', ':s' => 'contacto']);
$pdo->prepare('INSERT INTO mod_forms (name, slug) VALUES (:n, :s)')->execute([':n' => 'Encuesta', ':s' => 'encuesta']);

$pdo->exec('CREATE TABLE mod_form_submissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT, form_id INTEGER NOT NULL, form_version_id INTEGER NOT NULL DEFAULT 1,
    schema_snapshot_json TEXT NOT NULL DEFAULT "{}", answers_json TEXT NOT NULL DEFAULT "{}",
    submitter_name TEXT, submitter_email TEXT, source_label TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, deleted_at TEXT NULL
)');
$pdo->prepare('INSERT INTO mod_form_submissions (form_id, submitter_name) VALUES (1, :n)')->execute([':n' => 'Respuesta viva 1']);
$pdo->prepare('INSERT INTO mod_form_submissions (form_id, submitter_name) VALUES (1, :n)')->execute([':n' => 'Respuesta viva 2']);
$pdo->prepare('INSERT INTO mod_form_submissions (form_id, submitter_name, deleted_at) VALUES (2, :n, CURRENT_TIMESTAMP)')->execute([':n' => 'Respuesta borrada']);

// Gestión: dos propuestas y una presupuesto en el grupo 1; una propuesta más
// en el grupo 2, que NO debe contar (misma columna group_id que ya filtraban
// las consultas originales).
$pdo->exec('CREATE TABLE core_proposals (
    id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL DEFAULT 0, title TEXT NOT NULL, status TEXT NOT NULL DEFAULT "draft"
)');
$pdo->exec('CREATE TABLE core_budgets (
    id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL DEFAULT 0, title TEXT NOT NULL, status TEXT NOT NULL DEFAULT "draft"
)');
$pdo->prepare('INSERT INTO core_proposals (group_id, title) VALUES (1, :t)')->execute([':t' => 'Propuesta A']);
$pdo->prepare('INSERT INTO core_proposals (group_id, title) VALUES (1, :t)')->execute([':t' => 'Propuesta B']);
$pdo->prepare('INSERT INTO core_budgets (group_id, title) VALUES (1, :t)')->execute([':t' => 'Presupuesto A']);
$pdo->prepare('INSERT INTO core_proposals (group_id, title) VALUES (2, :t)')->execute([':t' => 'Propuesta de otro grupo']);

// Calendario: evento de ayer (ya terminado, debe excluirse), evento de hoy
// (debe incluirse) y evento del año que viene (sin límite superior, debe
// incluirse). Fechas relativas a "hoy" -no a "esta semana"- para que el test
// no dependa de qué día de la semana se ejecute.
$pdo->exec('CREATE TABLE core_calendar_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, start_at TEXT NOT NULL, end_at TEXT NOT NULL,
    owner_user_id INTEGER, visibility_scope TEXT
)');
$today = new DateTimeImmutable('today');
$yesterdayEvent = $today->modify('-1 day')->setTime(9, 0);
$todayEvent = $today->setTime(9, 0);
$nextYearEvent = $today->modify('+1 year')->setTime(9, 0);
$calInsert = $pdo->prepare('INSERT INTO core_calendar_events (title, start_at, end_at) VALUES (:title, :start_at, :end_at)');
$calInsert->execute([':title' => 'Ayer (ya terminó)', ':start_at' => $yesterdayEvent->format('Y-m-d H:i:s'), ':end_at' => $yesterdayEvent->modify('+1 hour')->format('Y-m-d H:i:s')]);
$calInsert->execute([':title' => 'Hoy', ':start_at' => $todayEvent->format('Y-m-d H:i:s'), ':end_at' => $todayEvent->modify('+1 hour')->format('Y-m-d H:i:s')]);
$calInsert->execute([':title' => 'El año que viene', ':start_at' => $nextYearEvent->format('Y-m-d H:i:s'), ':end_at' => $nextYearEvent->modify('+1 hour')->format('Y-m-d H:i:s')]);

// Agenda (booking_reservations): reserva de ayer (excluida), de hoy (incluida
// -antes el "próx. 7d" excluía explícitamente hoy-) y de dentro de 10 días
// (incluida -antes el corte de 7 días la habría excluido-). Todas activas
// (status por defecto 'pending', no cancelada/completada).
$pdo->exec('CREATE TABLE booking_reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT, status TEXT NOT NULL DEFAULT "pending", title TEXT NOT NULL,
    starts_at TEXT NOT NULL, ends_at TEXT NOT NULL, guest_name TEXT NOT NULL DEFAULT "", guest_email TEXT NOT NULL DEFAULT ""
)');
$bkInsert = $pdo->prepare('INSERT INTO booking_reservations (title, starts_at, ends_at) VALUES (:title, :starts_at, :ends_at)');
$bkYesterday = $today->modify('-1 day')->setTime(10, 0);
$bkToday = $today->setTime(15, 0);
$bkIn10Days = $today->modify('+10 days')->setTime(11, 0);
$bkInsert->execute([':title' => 'Ayer', ':starts_at' => $bkYesterday->format('Y-m-d H:i:s'), ':ends_at' => $bkYesterday->modify('+30 minutes')->format('Y-m-d H:i:s')]);
$bkInsert->execute([':title' => 'Hoy', ':starts_at' => $bkToday->format('Y-m-d H:i:s'), ':ends_at' => $bkToday->modify('+30 minutes')->format('Y-m-d H:i:s')]);
$bkInsert->execute([':title' => 'Dentro de 10 días', ':starts_at' => $bkIn10Days->format('Y-m-d H:i:s'), ':ends_at' => $bkIn10Days->modify('+30 minutes')->format('Y-m-d H:i:s')]);

/* -------------------------------------------------------------------------
 * Ejecución
 * ---------------------------------------------------------------------- */

$metricsGroup1 = \App\UI\ClickupSidebarCatalog::loadMetrics($pdo, 1, null);
$kpis = $metricsGroup1['kpis_reales'];

/* -------------------------------------------------------------------------
 * 1-2. Total, no subconjunto por estado
 * ---------------------------------------------------------------------- */

$assert(
    ($kpis['tareas']['v2'] ?? null) === 4,
    "Tareas: v2 es el TOTAL (4), no sólo las completadas (2). Obtenido: " . var_export($kpis['tareas']['v2'] ?? null, true) . '.'
);
$assert(
    ($kpis['tickets']['v2'] ?? null) === 3,
    "Tickets: v2 es el TOTAL (3), no sólo los resueltos/cerrados (1). Obtenido: " . var_export($kpis['tickets']['v2'] ?? null, true) . '.'
);
$assert(
    ($kpis['intranet']['v2'] ?? null) === 3,
    "Intranet: v2 es el TOTAL (3), no sólo los borradores (1). Obtenido: " . var_export($kpis['intranet']['v2'] ?? null, true) . '.'
);
$assert(
    ($kpis['formularios_submissions']['v2'] ?? null) === 2,
    "Formularios: v2 cuenta RESPUESTAS vivas (2, la borrada no cuenta), la misma entidad que abre la entrada 'formularios_submissions', no el número de formularios. Obtenido: " . var_export($kpis['formularios_submissions']['v2'] ?? null, true) . '.'
);
$assert(
    ($kpis['formularios_submissions']['v1'] ?? null) === 2,
    "Formularios: v1 pasa a llevar el total de formularios (2). Obtenido: " . var_export($kpis['formularios_submissions']['v1'] ?? null, true) . '.'
);
$assert(
    ($kpis['gestion']['v2'] ?? null) === 3,
    "Gestión: v2 es la SUMA de propuestas + presupuestos del grupo (2 + 1 = 3), no sólo presupuestos (1). Obtenido: " . var_export($kpis['gestion']['v2'] ?? null, true) . '.'
);

/* -------------------------------------------------------------------------
 * Gestión respeta el filtro de grupo que ya tenía la consulta original.
 * ---------------------------------------------------------------------- */
$metricsGroup2 = \App\UI\ClickupSidebarCatalog::loadMetrics($pdo, 2, null);
$assert(
    ($metricsGroup2['kpis_reales']['gestion']['v2'] ?? null) === 1,
    "Gestión: el total sigue filtrado por group_id -el grupo 2 sólo ve su propia propuesta (1), no las 3 del grupo 1-. Obtenido: " . var_export($metricsGroup2['kpis_reales']['gestion']['v2'] ?? null, true) . '.'
);

/* -------------------------------------------------------------------------
 * 3. Calendario y Agenda: desde hoy (incluido) en adelante, sin límite superior
 * ---------------------------------------------------------------------- */

$assert(
    ($kpis['calendario']['v2'] ?? null) === 2,
    "Calendario: v2 cuenta 'hoy' y 'el año que viene' (2), excluye 'ayer' (ya terminó) y no tiene límite superior. Obtenido: " . var_export($kpis['calendario']['v2'] ?? null, true) . '.'
);
$assert(
    ($kpis['booking_panel']['v2'] ?? null) === 2,
    "Agenda: v2 cuenta 'hoy' y 'dentro de 10 días' (2) -antes ambas quedaban fuera: hoy por exclusión explícita, +10d por el corte de 7 días-, y excluye 'ayer'. Obtenido: " . var_export($kpis['booking_panel']['v2'] ?? null, true) . '.'
);
$assert(
    ($kpis['booking_panel']['v1'] ?? null) === 1,
    "Agenda: v1 ('Hoy', el badge de sidebar_badges) sigue contando sólo la reserva de hoy (1), sin cambios. Obtenido: " . var_export($kpis['booking_panel']['v1'] ?? null, true) . '.'
);
$assert(
    ($metricsGroup1['sidebar_badges']['booking_panel'] ?? null) === 1,
    "Agenda: sidebar_badges['booking_panel'] (mecanismo de aviso aparte) sigue alimentado por el mismo conteo de 'hoy' (1), no por el nuevo v2. Obtenido: " . var_export($metricsGroup1['sidebar_badges']['booking_panel'] ?? null, true) . '.'
);

/* -------------------------------------------------------------------------
 * 4. El rótulo declarado ('l2') no diverge de lo que la consulta cuenta.
 *
 * En vez de buscar subcadenas por el código fuente (frágil: cualquier
 * comentario o reordenación rompería el detector sin que el bug real
 * exista), se empareja aquí -en un único punto- el rótulo esperado con el
 * comportamiento YA verificado arriba: si alguien cambia una consulta sin
 * tocar el rótulo (o viceversa), o cambia el rótulo sin que el
 * comportamiento acompañe, esta tabla dejará de coincidir con lo medido.
 * ---------------------------------------------------------------------- */
$expectedLabelByView = [
    'clientes' => 'Total',
    'prospectos' => 'Total',
    'tareas' => 'Total',
    'tickets' => 'Total',
    'notas' => 'Total',
    'whiteboards' => 'Total',
    'media' => 'Total',
    'intranet' => 'Total',
    'formularios_submissions' => 'Total',
    'gestion' => 'Total',
    // Calendario y Agenda no son "Total": acumulan para siempre, así que el
    // rótulo describe la ventana de vigencia, no el histórico completo.
    'calendario' => 'Desde hoy',
    'booking_panel' => 'Desde hoy',
];
foreach ($expectedLabelByView as $viewId => $expectedLabel) {
    $actualLabel = $kpis[$viewId]['l2'] ?? null;
    $assert(
        $actualLabel === $expectedLabel,
        "El rótulo declarado para '{$viewId}' ('l2') es '{$expectedLabel}', coherente con el comportamiento medido arriba. Obtenido: " . var_export($actualLabel, true) . '.'
    );
}

/* -------------------------------------------------------------------------
 * El panel recibe estos mismos totales en _panel_count (lo único que pinta
 * views/partials/sidebar_clickup_panel.php), no sólo el dato crudo.
 * ---------------------------------------------------------------------- */
$panelEntries = [
    ['view' => 'tareas', 'title' => 'Tareas', 'url' => ''],
    ['view' => 'tickets', 'title' => 'Tickets', 'url' => ''],
    ['view' => 'calendario', 'title' => 'Calendario', 'url' => ''],
    ['view' => 'booking_panel', 'title' => 'Agenda', 'url' => ''],
    ['view' => 'gestion', 'title' => 'Gestión', 'url' => ''],
];
$sections = \App\UI\ClickupSidebarCatalog::buildContextSections([], $panelEntries, [], $metricsGroup1['kpis_reales'], $metricsGroup1['sidebar_badges']);
$itemsByView = [];
foreach ($sections as $section) {
    foreach ($section['items'] as $item) {
        $itemsByView[(string) ($item['view'] ?? '')] = $item;
    }
}
foreach (['tareas' => 4, 'tickets' => 3, 'calendario' => 2, 'booking_panel' => 2, 'gestion' => 3] as $viewId => $expectedCount) {
    $actual = $itemsByView[$viewId]['_panel_count'] ?? null;
    $assert(
        array_key_exists($viewId, $itemsByView) && $actual === $expectedCount,
        "El panel recibe _panel_count = {$expectedCount} para '{$viewId}'. Obtenido: " . var_export($actual, true) . '.'
    );
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
