<?php
/**
 * NEX Obras · gob_obras — seed de PREVIEW (SQLite del harness). Idempotente
 * (guard seed.gobo en gob_settings). Publica seed.obra_1_id / seed.obra_2_id
 * para los seeds de olas posteriores. presupuesto_id/proveedor_id se resuelven
 * por probe (NULL o 0 si el módulo hermano no está — nunca ids inventados).
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_obras') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobo') !== null) return;

    $cliA = (int)gob_setting_get('seed.cliente_a_id', 0);
    $cliB = (int)gob_setting_get('seed.cliente_b_id', 0);

    // ── Obra 1: reforma en ejecución (baseline 84.700) ──────────────────────
    $num1 = gob_next_number($pdo, 'OBR');
    $pdo->prepare("INSERT INTO gob_obras (numero, nombre, client_id, tipo_obra, direccion, fecha_inicio, fecha_fin_prevista, estado, progreso_pct, importe_contratado, umbral_desviacion_pct)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$num1, 'Rehabilitación fachada y cubierta Ed. Guadalquivir', $cliA, 'rehabilitacion',
                   'C/ Betis 42, Sevilla', '2026-05-04', '2026-10-30', 'ejecucion', 45, 84700, 10]);
    $obra1 = (int)$pdo->lastInsertId();

    // ── Obra 2: reforma integral en planificación ───────────────────────────
    $num2 = gob_next_number($pdo, 'OBR');
    $pdo->prepare("INSERT INTO gob_obras (numero, nombre, client_id, tipo_obra, direccion, fecha_inicio, fecha_fin_prevista, estado, progreso_pct, importe_contratado, umbral_desviacion_pct)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$num2, 'Reforma integral oficinas Aljarafe 2030', $cliB, 'reforma_integral',
                   'Avda. del Aljarafe 15, Mairena', '2026-09-01', '2027-02-27', 'planificacion', 0, 128900, 10]);
    $obra2 = (int)$pdo->lastInsertId();

    gob_setting_set('seed.obra_1_id', (string)$obra1, 'seed');
    gob_setting_set('seed.obra_2_id', (string)$obra2, 'seed');

    // ── Cronograma obra 1 ───────────────────────────────────────────────────
    $crono = [
        ['Andamiaje y medios auxiliares', '2026-05-04', '2026-05-15', 100, 0, 10],
        ['Reparación de fachada',         '2026-05-18', '2026-08-14', 60,  0, 20],
        ['Impermeabilización de cubierta','2026-08-03', '2026-09-25', 15,  0, 30],
        ['Pintura y acabados',            '2026-09-28', '2026-10-23', 0,   0, 40],
        ['Entrega y certificación final', '2026-10-30', '2026-10-30', 0,   1, 50],
    ];
    $stC = $pdo->prepare('INSERT INTO gob_crono_tareas (obra_id, nombre, fecha_inicio, fecha_fin, progreso_pct, es_hito, orden) VALUES (?,?,?,?,?,?,?)');
    foreach ($crono as $c) $stC->execute([$obra1, ...$c]);

    // ── Tareas sueltas ──────────────────────────────────────────────────────
    $stT = $pdo->prepare('INSERT INTO gob_tareas (obra_id, titulo, descripcion, prioridad, estado, fecha_limite) VALUES (?,?,?,?,?,?)');
    $stT->execute([$obra1, 'Pedir cita con el inspector municipal', 'Licencia de andamio caduca a fin de mes', 'alta', 'pendiente', '2026-07-31']);
    $stT->execute([$obra1, 'Revisar acopio de material de cubierta', null, 'media', 'en_curso', '2026-08-01']);
    $stT->execute([$obra2, 'Cerrar planning con la propiedad', null, 'alta', 'pendiente', '2026-08-15']);

    // ── Subcontrata con hitos (uno pagado → imputa coste real) ──────────────
    $provId = 0; // probe: gob_compras puede no estar aún
    if (gob_table_exists($pdo, 'gob_proveedores')) {
        try { $provId = (int)$pdo->query('SELECT id FROM gob_proveedores ORDER BY id LIMIT 1')->fetchColumn(); } catch (Throwable $e) {}
    }
    $pdo->prepare("INSERT INTO gob_subcontratas (obra_id, proveedor_id, tipo_trabajo, importe, estado) VALUES (?,?,?,?,?)")
        ->execute([$obra1, $provId, 'Impermeabilización de cubierta', 18500, 'activa']);
    $subId = (int)$pdo->lastInsertId();
    $stH = $pdo->prepare('INSERT INTO gob_subcontrata_hitos (subcontrata_id, concepto, importe, fecha, pagado, pagado_at) VALUES (?,?,?,?,?,?)');
    $stH->execute([$subId, 'Acopio y arranque', 5500, '2026-06-15', 1, '2026-06-16 10:00:00']);
    $hitoPagado = (int)$pdo->lastInsertId();
    $stH->execute([$subId, 'Fin de impermeabilización', 13000, '2026-09-25', 0, null]);
    gob_coste_add($pdo, $obra1, 'subcontratas', 'subcontrata', $hitoPagado, 'Hito subcontrata: acopio y arranque', 5500.0, '2026-06-16');

    // ── Costes reales adicionales (materiales de obra) ──────────────────────
    gob_coste_add($pdo, $obra1, 'materiales', 'manual', null, 'Acopio inicial de andamio y áridos', 12400.0, '2026-05-20');
    gob_coste_add($pdo, $obra1, 'materiales', 'manual', null, 'Membrana impermeabilizante (parcial)', 6800.0, '2026-07-10');

    // ── Documentos ──────────────────────────────────────────────────────────
    $stD = $pdo->prepare('INSERT INTO gob_documentos (obra_id, tipo, nombre, file_name) VALUES (?,?,?,?)');
    $stD->execute([$obra1, 'licencia', 'Licencia de obra mayor 2026-0412', 'licencia_2026_0412.pdf']);
    $stD->execute([$obra1, 'plano', 'Plano de cubierta (rev. B)', 'cubierta_revB.pdf']);
    $stD->execute([$obra2, 'contrato', 'Contrato de reforma firmado', 'contrato_aljarafe.pdf']);

    // ── Incidencias de obra ─────────────────────────────────────────────────
    $stI = $pdo->prepare("INSERT INTO gob_incidencias (numero, ambito, obra_id, client_id, tipo, titulo, descripcion, estado, fecha_limite)
                          VALUES (?,?,?,?,?,?,?,?,?)");
    $stI->execute([gob_next_number($pdo, 'INC'), 'obra', $obra1, $cliA, 'humedades',
                   'Filtración en petos de cubierta', 'Aparece tras lluvia fuerte; revisar remate del peto norte.', 'en_curso', '2026-08-08']);
    $inc1 = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO gob_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,1)')
        ->execute([$inc1, 'Inspección realizada: el remate está mal sellado. Se repara con el hito de impermeabilización.']);
    $stI->execute([gob_next_number($pdo, 'INC'), 'obra', $obra1, $cliA, 'suministro',
                   'Retraso en membrana asfáltica', 'El proveedor retrasa la entrega 2 semanas.', 'abierta', '2026-08-01']);

    gob_setting_set('seed.gobo', '1', 'seed');
} catch (Throwable $e) {
    error_log('[gob_obras seed] ' . $e->getMessage());
}
