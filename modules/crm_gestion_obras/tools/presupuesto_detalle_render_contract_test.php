<?php

declare(strict_types=1);

/** Render acceptance for presupuesto detail, using an isolated in-memory fixture. */

if (!function_exists('s')) {
    function s($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';

$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE go_presupuestos (
    id INTEGER PRIMARY KEY,
    numero TEXT NOT NULL,
    client_id INTEGER NOT NULL,
    estado TEXT NOT NULL,
    tipo_obra TEXT NOT NULL,
    pec REAL NOT NULL,
    pem REAL NOT NULL,
    gg_pct REAL NOT NULL,
    bi_pct REAL NOT NULL,
    indirectos_pct REAL NOT NULL,
    margen_pct REAL NOT NULL,
    obra_id INTEGER NULL,
    parent_id INTEGER NULL,
    origen TEXT NULL,
    valido_hasta TEXT NULL,
    version INTEGER NOT NULL,
    created_at TEXT NOT NULL,
    resumen_ia TEXT NULL
)');
$pdo->exec('CREATE TABLE go_presupuesto_capitulos (id INTEGER PRIMARY KEY, presupuesto_id INTEGER NOT NULL, orden INTEGER NOT NULL DEFAULT 0, codigo TEXT NULL, nombre TEXT NOT NULL)');
$pdo->exec('CREATE TABLE go_presupuesto_partidas (id INTEGER PRIMARY KEY, presupuesto_id INTEGER NOT NULL, capitulo_id INTEGER NOT NULL, orden INTEGER NOT NULL DEFAULT 0, descripcion TEXT NOT NULL, codigo TEXT NULL, cantidad REAL NOT NULL, unidad TEXT NOT NULL, precio_material REAL NOT NULL, precio_mano_obra REAL NOT NULL, precio_unitario REAL NOT NULL, importe REAL NOT NULL, fuente_precio TEXT NOT NULL, horas_mo REAL NULL, categoria_mo TEXT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente de prueba')");
$pdo->exec("INSERT INTO go_presupuestos (id, numero, client_id, estado, tipo_obra, pec, pem, gg_pct, bi_pct, indirectos_pct, margen_pct, obra_id, parent_id, origen, valido_hasta, version, created_at, resumen_ia)
    VALUES (1, 'PRE-TEST-0001', 1, 'borrador', 'reforma', 1290, 1000, 13, 6, 0, 10, NULL, NULL, 'manual', NULL, 1, '2026-09-23 10:00:00', NULL)");
$pdo->exec("INSERT INTO go_presupuesto_capitulos (id, presupuesto_id, orden, codigo, nombre) VALUES (1, 1, 1, '01', 'Demoliciones')");
$pdo->exec("INSERT INTO go_presupuesto_partidas (id, presupuesto_id, capitulo_id, orden, descripcion, codigo, cantidad, unidad, precio_material, precio_mano_obra, precio_unitario, importe, fuente_precio, horas_mo, categoria_mo)
    VALUES (1, 1, 1, 1, 'Retirada de pavimento', '01.01', 10, 'm2', 5, 3, 8, 80, 'manual', 0, '')");

$_GET['id'] = '1';
// Empty view bypasses the real module permission manager; this test covers UI only.
$_GET['view'] = '';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HX_REQUEST'] = '1';
$module_action_result = null;

ob_start();
include __DIR__ . '/../views/presupuesto_detalle.php';
$html = (string) ob_get_clean();

$failures = [];
foreach ([
    'id="go-modal-cap" x-data="{}" data-core-pines-modal-root="1"',
    'id="go-modal-part" x-data="{}" data-core-pines-modal-root="1"',
    'id="go-modal-compare" x-data="{}" data-core-pines-modal-root="1"',
    'id="go-modal-sim" x-data="{}" data-core-pines-modal-root="1"',
    'aria-labelledby="go-modal-cap-title"',
    'aria-labelledby="go-modal-part-title"',
    'aria-labelledby="go-modal-compare-title"',
    'aria-labelledby="go-modal-sim-title"',
    'hx-post="router.php?view=obras_presupuesto_detalle&amp;id=1&amp;action=pre_capitulo_save" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="router.php?view=obras_presupuesto_detalle&amp;id=1&amp;action=pre_partida_save" hx-target="#main-content" hx-swap="innerHTML"',
    'aria-haspopup="dialog" aria-controls="go-modal-cap"',
    'aria-haspopup="dialog" aria-controls="go-modal-part"',
    'aria-controls="go-modal-compare"',
    'aria-controls="go-modal-sim"',
    'window.CorePines.openModal(\'go-modal-cap\'',
    'window.CorePines.openModal(\'go-modal-part\'',
    'window.CorePines.openModal(\'go-modal-compare\'',
    'window.CorePines.openModal(\'go-modal-sim\'',
    'name="presupuesto_id" value="1"',
    'name="descripcion" x-model="part.descripcion" required',
    'id="go-pre-sim-cantidad" type="number" step="any" x-model="sim.cantidad" @input="runSim()"',
    'PRE-TEST-0001',
] as $contract) {
    if (!str_contains($html, $contract)) {
        $failures[] = 'El HTML renderizado no conserva el contrato: ' . $contract;
    }
}

if (substr_count($html, 'data-core-pines-modal-root="1"') !== 4) {
    $failures[] = 'El render debe contener exactamente los cuatro modales CorePines.';
}
if ($html === '') {
    $failures[] = 'La vista no produjo HTML.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "OK: presupuesto detalle renderiza sus cuatro diálogos CorePines y conserva formularios Alpine/HTMX.\n");
