<?php
/**
 * NEX Obras · gob_finanzas — seed de PREVIEW (SQLite del harness). Idempotente
 * (guard seed.gobf). obra/proveedor por probe de los módulos hermanos
 * (seed.obra_1_id / seed.proveedor_1_id) — NULL si faltan.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_facturas') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobf') !== null) return;

    $cliA  = (int)gob_setting_get('seed.cliente_a_id', 0) ?: null;
    $obra1 = gob_table_exists($pdo, 'gob_obras') ? ((int)gob_setting_get('seed.obra_1_id', 0) ?: null) : null;
    $prov1 = gob_table_exists($pdo, 'gob_proveedores') ? ((int)gob_setting_get('seed.proveedor_1_id', 0) ?: null) : null;

    // ── Certificación 1: facturada (coherente con cert_facturar) ────────────
    $cert1 = gob_next_number($pdo, 'CERT');
    $fac1  = gob_next_number($pdo, 'FAC');
    $pdo->prepare("INSERT INTO gob_facturas (numero, direccion, client_id, obra_id, concepto, base, iva_pct, iva, total, estado, fecha, vencimiento)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$fac1, 'emitida', $cliA, $obra1, 'Certificación fase 1 · andamiaje y arranque',
                   16940.0, 21, 3557.4, 20497.4, 'pagada', '2026-06-01', '2026-07-01']);
    $facId1 = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO gob_certificaciones (numero, obra_id, fase, pct_completado, importe, factura_id, estado, fecha)
                   VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$cert1, $obra1 ?? 0, 'Fase 1 · Andamiaje y arranque', 20, 16940.0, $facId1, 'facturada', '2026-06-01']);
    $pdo->prepare("INSERT INTO gob_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, factura_id)
                   VALUES ('cobro',?,?,?,?, 'realizado',?,?)")
        ->execute(['Cobro ' . $fac1, 20497.4, '2026-07-01', '2026-06-28', $obra1, $facId1]);

    // ── Certificación 2: emitida (pendiente de facturar → prueba cert_facturar) ─
    $pdo->prepare("INSERT INTO gob_certificaciones (numero, obra_id, fase, pct_completado, importe, estado, fecha)
                   VALUES (?,?,?,?,?, 'emitida', ?)")
        ->execute([gob_next_number($pdo, 'CERT'), $obra1 ?? 0, 'Fase 2 · Fachada al 45%', 45, 21175.0, '2026-07-20']);

    // ── Factura emitida pendiente (vence pronto → job de vencimientos) ──────
    $fac2 = gob_next_number($pdo, 'FAC');
    $pdo->prepare("INSERT INTO gob_facturas (numero, direccion, client_id, obra_id, concepto, base, iva_pct, iva, total, estado, fecha, vencimiento)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$fac2, 'emitida', $cliA, $obra1, 'Trabajos adicionales autorizados',
                   3200.0, 21, 672.0, 3872.0, 'emitida', '2026-07-05', '2026-08-04']);
    $facId2 = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO gob_tesoreria (tipo, concepto, importe, fecha_prevista, estado, obra_id, factura_id)
                   VALUES ('cobro',?,?,?, 'previsto',?,?)")
        ->execute(['Cobro ' . $fac2, 3872.0, '2026-08-04', $obra1, $facId2]);

    // ── Factura recibida de proveedor (la ve gobk_facturas_proveedor) ───────
    if ($prov1 !== null) {
        $pdo->prepare("INSERT INTO gob_facturas (numero, direccion, proveedor_id, obra_id, concepto, base, iva_pct, iva, total, estado, fecha, vencimiento)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute(['FP-2026-114', 'recibida', $prov1, $obra1, 'Suministro mortero y áridos',
                       2890.0, 21, 606.9, 3496.9, 'emitida', '2026-07-10', '2026-09-08']);
    }

    // ── Aval vigente ligado a la obra ───────────────────────────────────────
    $pdo->prepare("INSERT INTO gob_avales (tipo, concepto, entidad, importe, obra_id, fecha_vencimiento, estado)
                   VALUES (?,?,?,?,?,?, 'activo')")
        ->execute(['aval', 'Aval de buena ejecución 5% PEC', 'Caja Rural del Sur', 4235.0, $obra1, '2026-08-15']);

    gob_setting_set('seed.gobf', '1', 'seed');
} catch (Throwable $e) {
    error_log('[gob_finanzas seed] ' . $e->getMessage());
}
