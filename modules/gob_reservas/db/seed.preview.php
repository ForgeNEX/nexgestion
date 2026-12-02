<?php
/**
 * NEX Obras · gob_reservas — seed de PREVIEW (solo SQLite del harness).
 * Las 2 preventas del seed del monolito renombradas a gob_preventas.
 * Idempotente: guard por clave 'seed.gobr' en gob_settings + conteo de tabla.
 *
 * Clientes: SIEMPRE los del core sembrados por gob_base (BUILD_SPEC §5):
 * seed.cliente_a_id (comunidad) / _b_ (promotora) / _c_ (particular).
 * oportunidad_id: gob_oportunidades es de gob_seguimientos → probe con
 * gob_table_exists y búsqueda por NOMBRE (nunca ids fijos); si falta, NULL.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_preventas') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobr') !== null) return;                                      // ya sembrado
    if ((int)$pdo->query('SELECT COUNT(*) FROM gob_preventas')->fetchColumn() > 0) return;  // datos reales: no tocar

    $rel = static fn(string $mod): string => date('Y-m-d', strtotime('now ' . $mod));

    // Clientes core compartidos por la suite (sembrados por gob_base)
    $cliComunidad  = (int)gob_setting_get('seed.cliente_a_id', 0) ?: null;
    $cliParticular = (int)gob_setting_get('seed.cliente_c_id', 0) ?: null;

    // Oportunidades del hermano gob_seguimientos: probe + búsqueda por nombre
    $oppCocina = $oppFachada = null;
    if (gob_table_exists($pdo, 'gob_oportunidades')) {
        try {
            $st = $pdo->prepare('SELECT id FROM gob_oportunidades WHERE nombre = ? ORDER BY id LIMIT 1');
            $st->execute(['Reforma de cocina Los Remedios']);
            $oppCocina = (int)$st->fetchColumn() ?: null;
            $st->execute(['Rehabilitación fachada Edificio Guadalquivir']);
            $oppFachada = (int)$st->fetchColumn() ?: null;
        } catch (Throwable $e) { /* hermano sin datos: reservas sin vínculo */ }
    }

    $pdo->beginTransaction();

    $stPrev = $pdo->prepare("INSERT INTO gob_preventas (oportunidad_id, client_id, condiciones, importe_senal, forma_pago, estado, fecha, contrato_generado) VALUES (?,?,?,?,?,?,?,?)");
    $stPrev->execute([$oppCocina, $cliParticular, 'Reserva de agenda para octubre; pendiente de confirmar acabados y encimera.', 3000, 'transferencia', 'pendiente', $rel('-1 days'), 0]);
    $stPrev->execute([$oppFachada, $cliComunidad, 'Señal aprobada en junta extraordinaria. Inicio previsto en 3 semanas con andamio homologado.', 8500, 'transferencia', 'confirmada', $rel('-6 days'), 1]);

    $pdo->commit();
    gob_setting_set('seed.gobr', '1', 'seed');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[gob_reservas seed] ' . $e->getMessage());
}
