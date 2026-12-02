<?php
/**
 * NEX Obras · gob_clientes360 — seed de PREVIEW (solo SQLite del harness).
 * Idempotente: guard por clave 'seed.clientes360' en gob_settings.
 *
 * Contrato de la suite (BUILD_SPEC §5): los clientes son los del core sembrados
 * por gob_base — se leen sus ids de gob_settings (seed.cliente_a_id/_b_/_c_).
 * INSERTs de interacciones derivados del seed del monolito (renombrados a
 * gob_interacciones), anclados a cliente (aquí no hay leads propios). El
 * cliente C queda con una única interacción muy antigua para que el badge de
 * inactividad, el filtro "solo inactivos" y el job diario tengan datos vivos.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_interacciones') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.clientes360') !== null) return; // ya sembrado

    $cliA = (int)(gob_setting_get('seed.cliente_a_id') ?? 0); // CP Edificio Guadalquivir
    $cliB = (int)(gob_setting_get('seed.cliente_b_id') ?? 0); // Promociones Aljarafe 2030
    $cliC = (int)(gob_setting_get('seed.cliente_c_id') ?? 0); // María Luisa Ortega
    if (!$cliA || !$cliB || !$cliC) return; // gob_base aún no ha sembrado los clientes

    $relT = static fn(string $mod): string => date('Y-m-d H:i:s', strtotime('now ' . $mod));
    $rel  = static fn(string $mod): string => date('Y-m-d', strtotime('now ' . $mod));

    $pdo->beginTransaction();
    $stInt = $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, fecha, sentimiento, user_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)");
    // Cliente A · comunidad activa (visita + reunión + email recientes)
    $stInt->execute(['cliente', $cliA, $cliA, 'visita', 'Visita técnica a la fachada del edificio', 'Medición completa con el administrador. Patologías en cantos de forjado y petos.', null, 'positivo', 1, $relT('-18 days')]);
    $stInt->execute(['cliente', $cliA, $cliA, 'reunion', 'Junta de propietarios: presentación de propuesta', 'Presentado el dossier de rehabilitación. Piden desglose por capítulos y plazos.', null, 'positivo', 1, $relT('-9 days')]);
    $stInt->execute(['cliente', $cliA, $cliA, 'email', 'Envío del acta y condiciones de la señal', 'Remitidas condiciones aprobadas en junta. Pendiente de firma del presidente.', null, 'neutral', 1, $relT('-2 days')]);
    // Cliente B · promotor con seguimiento comercial en curso
    $stInt->execute(['cliente', $cliB, $cliB, 'llamada', 'Llamada de seguimiento: dudas sobre acabados', 'Comparan porcelánico con cuarzo para las cocinas. Se envía comparativa de precios.', null, 'neutral', 1, $relT('-32 days')]);
    $stInt->execute(['cliente', $cliB, $cliB, 'tarea', 'Preparar dossier de obra nueva para la promoción', 'Desglose por capítulos de los 2 adosados y calendario de certificaciones.', $rel('+5 days'), null, 1, $relT('-6 days')]);
    // Cliente C · particular dormida (única interacción muy antigua → inactiva)
    $stInt->execute(['cliente', $cliC, $cliC, 'llamada', 'Primera toma de contacto: reforma de baño', 'Quería cambiar bañera por ducha. Quedó en pensarse el presupuesto verbal.', null, 'positivo', 1, $relT('-220 days')]);

    gob_setting_set('seed.clientes360', date('Y-m-d H:i:s'), 'seed');
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[gob_clientes360 seed] ' . $e->getMessage());
}
