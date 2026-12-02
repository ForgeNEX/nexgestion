<?php
/**
 * NEX Obras · gob_postventa — seed de PREVIEW (SQLite del harness). Idempotente
 * (guard seed.gobv). Garantías LOE sobre la obra 1 e incidencias de postventa
 * en gob_incidencias (tabla de gob_obras, depends_on duro).
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_garantias') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobv') !== null) return;

    $obra1 = (int)gob_setting_get('seed.obra_1_id', 0);
    $cliA  = (int)gob_setting_get('seed.cliente_a_id', 0) ?: null;
    if ($obra1 <= 0) return; // sin obra del seed de gob_obras no hay a qué anclar

    // ── Garantías LOE de la obra 1 ──────────────────────────────────────────
    $stG = $pdo->prepare('INSERT INTO gob_garantias (obra_id, tipo, fecha_inicio, duracion_meses, fecha_fin, estado) VALUES (?,?,?,?,?,?)');
    $stG->execute([$obra1, 'acabados',      '2026-06-01', 12,  '2027-06-01', 'activa']);
    $stG->execute([$obra1, 'instalaciones', '2026-06-01', 36,  '2029-06-01', 'activa']);
    $stG->execute([$obra1, 'estructural',   '2026-06-01', 120, '2036-06-01', 'activa']);

    // ── Incidencias de postventa (gob_incidencias, ambito postventa) ────────
    if (gob_table_exists($pdo, 'gob_incidencias')) {
        $stI = $pdo->prepare("INSERT INTO gob_incidencias (numero, ambito, obra_id, client_id, tipo, titulo, descripcion, estado, fecha_limite)
                              VALUES (?,?,?,?,?,?,?,?,?)");
        $stI->execute([gob_next_number($pdo, 'INC'), 'postventa', $obra1, $cliA, 'acabados',
                       'Grieta fina en enlucido del portal', 'El cliente reporta fisura superficial tras la entrega de la fase 1.', 'abierta', '2026-08-15']);
        $inc = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO gob_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,1)')
            ->execute([$inc, 'Visita programada con el pintor para valorar el repaso.']);
    }

    gob_setting_set('seed.gobv', '1', 'seed');
} catch (Throwable $e) {
    error_log('[gob_postventa seed] ' . $e->getMessage());
}
