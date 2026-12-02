<?php

declare(strict_types=1);

/** Render acceptance using an isolated in-memory purchase-order fixture. */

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

$pdo->exec('CREATE TABLE go_pedidos (
    id INTEGER PRIMARY KEY, numero TEXT NOT NULL, proveedor_id INTEGER, fecha TEXT NOT NULL,
    obra_id INTEGER, estado TEXT NOT NULL, importe REAL NOT NULL, recibido_at TEXT
)');
$pdo->exec('CREATE TABLE go_proveedores (id INTEGER PRIMARY KEY, nombre TEXT, condiciones_pago TEXT)');
$pdo->exec('CREATE TABLE go_pedido_lineas (
    id INTEGER PRIMARY KEY, pedido_id INTEGER NOT NULL, material_id INTEGER,
    descripcion TEXT NOT NULL, cantidad REAL NOT NULL, precio REAL NOT NULL,
    importe REAL NOT NULL, recibido INTEGER NOT NULL DEFAULT 0
)');
$pdo->exec('CREATE TABLE go_materiales (id INTEGER PRIMARY KEY, codigo TEXT, nombre TEXT)');
$pdo->exec('CREATE TABLE go_facturas (id INTEGER PRIMARY KEY, direccion TEXT, pedido_id INTEGER, numero TEXT)');
$pdo->exec('CREATE TABLE go_costes (id INTEGER PRIMARY KEY, origen TEXT, origen_id INTEGER, importe REAL)');
$pdo->exec("INSERT INTO go_pedidos VALUES (1, 'OC-TEST-0001', 1, '2026-09-23', NULL, 'borrador', 80, NULL)");
$pdo->exec("INSERT INTO go_proveedores VALUES (1, 'Proveedor de prueba', '30 días')");
$pdo->exec("INSERT INTO go_pedido_lineas VALUES (1, 1, 1, 'Pavimento', 10, 8, 80, 0)");
$pdo->exec("INSERT INTO go_materiales VALUES (1, 'MAT-01', 'Pavimento')");

$_GET['id'] = '1';
$_GET['view'] = '';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HX_REQUEST'] = '1';
$module_action_result = null;

ob_start();
include __DIR__ . '/../views/pedido_detalle.php';
$html = (string) ob_get_clean();

$failures = [];
foreach ([
    'OC-TEST-0001',
    'Proveedor de prueba',
    'Pavimento',
    'MAT-01',
    'aria-haspopup="dialog" aria-controls="go-lin-modal"',
    'id="go-lin-modal" data-core-pines-modal-root="1"',
    'aria-labelledby="go-lin-modal-title"',
    'name="pedido_id" value="1"',
    'name="material_id"',
    'name="descripcion"',
    'name="cantidad"',
    'name="precio"',
    'window.CorePines.openModal(modal',
    'data-core-pines-modal-close="1"',
    'goLinSubmit(event)',
    'goLinDelete(1)',
    'hx-boost="false" target="_blank"',
] as $contract) {
    if (!str_contains($html, $contract)) {
        $failures[] = 'El HTML renderizado no conserva el contrato: ' . $contract;
    }
}

if (substr_count($html, 'data-core-pines-modal-root="1"') !== 1) {
    $failures[] = 'El pedido editable debe renderizar exactamente un modal CorePines.';
}
if ($html === '') {
    $failures[] = 'La vista no produjo HTML.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "OK: pedido detalle renderiza el diálogo CorePines y conserva formulario, acciones y PDF.\n");
