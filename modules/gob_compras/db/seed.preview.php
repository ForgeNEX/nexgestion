<?php
/**
 * NEX Obras · gob_compras — seed de PREVIEW (SQLite del harness). Idempotente
 * (guard seed.gobk). Publica seed.proveedor_1_id. obra_id de pedidos por probe
 * de gob_obras (seed.obra_1_id) — NULL si el módulo no está.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_proveedores') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobk') !== null) return;

    // ── Proveedores ─────────────────────────────────────────────────────────
    $provs = [
        ['Almacenes La Trocha SL', 'B41556677', '954 300 400', 'pedidos@latrocha.es', '30 días', 4, 4],
        ['Impermeabilizaciones Guadaíra', 'B90112233', '955 610 220', 'oficina@imperguadaira.es', '60 días', 5, 5],
        ['Eléctricas Nervión SA', 'A41778899', '954 570 130', 'ventas@electricasnervion.es', 'contado', 3, 4],
    ];
    $stP = $pdo->prepare('INSERT INTO gob_proveedores (nombre, nif, telefono, email, condiciones_pago, puntualidad, calidad) VALUES (?,?,?,?,?,?,?)');
    $ids = [];
    foreach ($provs as $p) { $stP->execute($p); $ids[] = (int)$pdo->lastInsertId(); }
    gob_setting_set('seed.proveedor_1_id', (string)$ids[0], 'seed');

    // ── Materiales + tarifas (2 proveedores por material → comparador vivo) ─
    $mats = [
        ['MAT-001', 'Saco mortero M-7,5 25kg', 'albanileria', 'ud', [[0, 3.85], [1, 4.10]]],
        ['MAT-002', 'Membrana asfáltica LBM-40', 'aislamiento', 'm2', [[1, 7.90], [0, 8.35]]],
        ['MAT-003', 'Cable H07V-K 2,5mm² (100m)', 'electricidad', 'ud', [[2, 38.50]]],
        ['MAT-004', 'Pintura plástica exterior 15L', 'pintura', 'ud', [[0, 42.00], [2, 45.75]]],
    ];
    $stM = $pdo->prepare('INSERT INTO gob_materiales (codigo, nombre, categoria, unidad) VALUES (?,?,?,?)');
    $stT = $pdo->prepare('INSERT INTO gob_tarifas (material_id, proveedor_id, precio, unidad, preferido) VALUES (?,?,?,?,?)');
    $stH = $pdo->prepare('INSERT INTO gob_tarifa_historial (tarifa_id, precio_anterior, precio_nuevo, fecha) VALUES (?,?,?,?)');
    $matIds = [];
    foreach ($mats as [$cod, $nom, $cat, $ud, $tarifas]) {
        $stM->execute([$cod, $nom, $cat, $ud]);
        $mid = (int)$pdo->lastInsertId();
        $matIds[$cod] = $mid;
        foreach ($tarifas as $i => [$provIx, $precio]) {
            $stT->execute([$mid, $ids[$provIx], $precio, $ud, $i === 0 ? 1 : 0]);
            $tarifaId = (int)$pdo->lastInsertId();
            $stH->execute([$tarifaId, round($precio * 1.04, 2), $precio, '2026-07-01']);
        }
    }

    // ── Pedido con líneas (obra por probe) ──────────────────────────────────
    $obraId = null;
    if (gob_table_exists($pdo, 'gob_obras')) {
        $obraId = (int)gob_setting_get('seed.obra_1_id', 0) ?: null;
    }
    $num = gob_next_number($pdo, 'OC');
    $pdo->prepare("INSERT INTO gob_pedidos (numero, proveedor_id, obra_id, origen, estado, importe, fecha) VALUES (?,?,?,?,?,?,?)")
        ->execute([$num, $ids[1], $obraId, 'manual', 'enviado', 1738.0, '2026-07-15']);
    $ped = (int)$pdo->lastInsertId();
    $stL = $pdo->prepare('INSERT INTO gob_pedido_lineas (pedido_id, material_id, descripcion, cantidad, precio, importe) VALUES (?,?,?,?,?,?)');
    $stL->execute([$ped, $matIds['MAT-002'], 'Membrana asfáltica LBM-40', 220, 7.90, 1738.0]);

    gob_setting_set('seed.gobk', '1', 'seed');
} catch (Throwable $e) {
    error_log('[gob_compras seed] ' . $e->getMessage());
}
