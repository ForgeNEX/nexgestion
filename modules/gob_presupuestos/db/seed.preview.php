<?php
/**
 * NEX Obras · gob_presupuestos — seed de PREVIEW (SQLite del harness).
 * Idempotente (guard seed.gobp). material_id/proveedor_id por probe de Compras
 * (NULL si falta). Deja un presupuesto BORRADOR consolidable/aceptable para el
 * flujo estrella (lead→presupuesto→aceptar→obra+pedido).
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_presupuestos') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobp') !== null) return;

    $cliB = (int)gob_setting_get('seed.cliente_b_id', 0);
    $cliC = (int)gob_setting_get('seed.cliente_c_id', 0);

    // ── Catálogo propio y banco de precios ──────────────────────────────────
    $insIgn = gob_is_mysql($pdo) ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
    $stCat = $pdo->prepare("$insIgn INTO gob_catalogo (codigo, descripcion, unidad, precio, categoria) VALUES (?,?,?,?,?)");
    $stCat->execute(['CAT-ALI-010', 'Alicatado azulejo cerámico 30x60 con adhesivo C2', 'm2', 12.40, 'revestimientos']);
    $stCat->execute(['CAT-PIN-001', 'Pintura plástica lisa dos manos', 'm2', 2.10, 'pintura']);
    $stCat->execute(['CAT-FON-020', 'Punto de agua fría/caliente PEX', 'ud', 48.00, 'fontaneria']);
    $stB = $pdo->prepare('INSERT INTO gob_precios (codigo, descripcion, unidad, precio_base, fuente) VALUES (?,?,?,?,?)');
    $stB->execute(['PRE-DEM-001', 'Demolición de tabique de ladrillo hueco', 'm2', 9.80, 'preoc']);
    $stB->execute(['PRE-SOL-014', 'Solado gres porcelánico 60x60', 'm2', 21.30, 'bc3']);

    // ── Plantilla "Reforma de baño" ─────────────────────────────────────────
    $pdo->prepare("INSERT INTO gob_plantillas (nombre, tipo_obra, gg_pct, bi_pct, indirectos_pct) VALUES (?,?,?,?,?)")
        ->execute(['Reforma de baño estándar', 'bano', 13, 6, 3]);
    $plt = (int)$pdo->lastInsertId();
    $stPP = $pdo->prepare('INSERT INTO gob_plantilla_partidas (plantilla_id, capitulo, codigo, descripcion, unidad, cantidad_ref, categoria_mo, horas_mo, orden) VALUES (?,?,?,?,?,?,?,?,?)');
    $stPP->execute([$plt, 'Demoliciones', 'PRE-DEM-001', 'Demolición de alicatado y sanitarios', 'm2', 18, 'peon', 0.4, 10]);
    $stPP->execute([$plt, 'Revestimientos', 'CAT-ALI-010', 'Alicatado azulejo cerámico 30x60', 'm2', 32, 'alicatador', 0.55, 20]);
    $stPP->execute([$plt, 'Fontanería', 'CAT-FON-020', 'Puntos de agua y desagüe', 'ud', 4, 'fontanero', 1.2, 30]);

    // ── Presupuesto BORRADOR (flujo estrella) ───────────────────────────────
    $matId = null; $provId = null;
    if (gob_table_exists($pdo, 'gob_materiales')) {
        try {
            $r = $pdo->query("SELECT t.material_id, t.proveedor_id FROM gob_tarifas t WHERE t.preferido = 1 ORDER BY t.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($r) { $matId = (int)$r['material_id']; $provId = (int)$r['proveedor_id']; }
        } catch (Throwable $e) {}
    }
    $num = gob_next_number($pdo, 'PRE');
    $pdo->prepare("INSERT INTO gob_presupuestos (numero, client_id, tipo_obra, origen, gg_pct, bi_pct, indirectos_pct, margen_pct, valido_hasta, estado, notas)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$num, $cliB ?: $cliC, 'bano', 'plantilla', 13, 6, 3, 0, '2026-08-23', 'borrador',
                   'Reforma de baño principal · seed de la suite']);
    $preId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO gob_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)')
        ->execute([$preId, 'C01', 'Demoliciones', 10]);
    $cap1 = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO gob_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)')
        ->execute([$preId, 'C02', 'Revestimientos', 20]);
    $cap2 = (int)$pdo->lastInsertId();
    $stP = $pdo->prepare('INSERT INTO gob_presupuesto_partidas (presupuesto_id, capitulo_id, codigo, descripcion, unidad, cantidad, precio_material, precio_mano_obra, precio_unitario, importe, material_id, proveedor_id, categoria_mo, horas_mo, fuente_precio, orden)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stP->execute([$preId, $cap1, 'PRE-DEM-001', 'Demolición de alicatado y sanitarios', 'm2', 18, 0, 8.5, 8.5, 153.0, null, null, 'peon', 0.4, 'manual', 10]);
    $stP->execute([$preId, $cap2, 'CAT-ALI-010', 'Alicatado azulejo cerámico 30x60', 'm2', 32, 12.4, 13.5, 25.9, 828.8, $matId, $provId, 'alicatador', 0.55, 'catalogo', 20]);
    // recalcular PEM/PEC con el motor real
    gobp_recalc_presupuesto($pdo, $preId);
    gob_setting_set('seed.presupuesto_1_id', (string)$preId, 'seed');

    // ── Presupuesto ENVIADO a punto de caducar (job) ────────────────────────
    $num2 = gob_next_number($pdo, 'PRE');
    $pdo->prepare("INSERT INTO gob_presupuestos (numero, client_id, tipo_obra, origen, estado, valido_hasta)
                   VALUES (?,?,?,?,?,?)")
        ->execute([$num2, $cliC ?: $cliB, 'cocina', 'manual', 'enviado', '2026-07-28']);

    gob_setting_set('seed.gobp', '1', 'seed');
} catch (Throwable $e) {
    error_log('[gob_presupuestos seed] ' . $e->getMessage());
}
