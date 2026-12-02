<?php
/**
 * NEX Obras · gob_rrhh — seed de PREVIEW (solo SQLite del harness /workspace).
 * Idempotente: guard por clave 'seed.rrhh' en gob_settings + conteo propio.
 *
 * Datos renombrados del seed del monolito (trabajadores, EPIs, PRL, ausencias,
 * fichajes y partes). Los fichajes/partes del monolito referenciaban go_obras:
 * aquí gob_obras es de gob_obras (módulo hermano AÚN no construido), así que la
 * obra se resuelve con probe por número (OBR-…-0001/0002) y si no está queda
 * NULL — nunca ids inventados. NO se escribe gob_costes (tabla de gob_obras):
 * si Obras se instala después, su recálculo/validación imputará los costes.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_settings') || !gob_table_exists($pdo, 'gob_trabajadores')) return;
    if (gob_setting_get('seed.rrhh') !== null) return; // ya sembrado
    if ((int)$pdo->query('SELECT COUNT(*) FROM gob_trabajadores')->fetchColumn() > 0) {
        gob_setting_set('seed.rrhh', '1', 'seed');
        return;
    }

    $rel  = static fn(string $mod): string => date('Y-m-d', strtotime($mod));
    $relT = static fn(string $mod): string => date('Y-m-d H:i:s', strtotime($mod));

    // ── Obras de referencia: probe por número; NULL si gob_obras no está ────
    $obra1 = $obra2 = null;
    if (gob_table_exists($pdo, 'gob_obras')) {
        try {
            $stO = $pdo->prepare('SELECT id FROM gob_obras WHERE numero LIKE ? ORDER BY id LIMIT 1');
            $stO->execute(['OBR-%-0001']);
            $obra1 = ((int)$stO->fetchColumn()) ?: null;
            $stO->execute(['OBR-%-0002']);
            $obra2 = ((int)$stO->fetchColumn()) ?: null;
        } catch (Throwable $e) { /* sin obras: quedan NULL */ }
    }

    // ── Trabajadores (categorías = gob_categorias sembradas por gob_base) ───
    $stTrab = $pdo->prepare('INSERT INTO gob_trabajadores (nombre, categoria, coste_hora, telefono, email, estado, fecha_alta, es_jefe_obra, user_id) VALUES (?,?,?,?,?,?,?,?,?)');
    $trab = []; // clave corta => ['id'=>..,'ch'=>coste_hora,'nombre'=>..]
    foreach ([
        'antonio'   => ['Antonio Prieto Salas', 'encargado', 29.00, '650 118 402', 'antonio.prieto@construccionesdehesa.es', 'activo', '-2200 days', 1, 3],
        'manuel'    => ['Manuel Vargas León', 'oficial_1a', 24.90, '655 220 913', 'mvargas@construccionesdehesa.es', 'activo', '-1800 days', 0, null],
        'jose'      => ['José Romero Cala', 'oficial_1a', 23.80, '628 774 105', 'jromero@construccionesdehesa.es', 'activo', '-950 days', 0, null],
        'rafael'    => ['Rafael Cortés Millán', 'oficial_2a', 22.60, '611 300 782', 'rcortes@construccionesdehesa.es', 'baja', '-1400 days', 0, null],
        'daniel'    => ['Daniel Molina Ruiz', 'peon', 19.40, '622 481 990', 'dmolina@construccionesdehesa.es', 'activo', '-420 days', 0, null],
        'sergio'    => ['Sergio Núñez Ortega', 'electricista', 26.50, '677 902 344', 'snunez@construccionesdehesa.es', 'activo', '-1100 days', 0, null],
        'francisco' => ['Francisco Gil Barea', 'fontanero', 25.20, '699 615 208', 'fgil@construccionesdehesa.es', 'activo', '-2600 days', 0, null],
        'andres'    => ['Andrés Cabello Prada', 'pintor', 23.00, '633 570 441', 'acabello@construccionesdehesa.es', 'activo', '-700 days', 0, null],
    ] as $k => [$nom, $cat, $ch, $tel, $mail, $est, $alta, $jefe, $uid]) {
        $stTrab->execute([$nom, $cat, $ch, $tel, $mail, $est, $rel($alta), $jefe, $uid]);
        $trab[$k] = ['id' => (int)$pdo->lastInsertId(), 'ch' => $ch, 'nombre' => $nom];
    }

    // ── EPIs entregados ─────────────────────────────────────────────────────
    // fecha_caducidad (1.2.0): 1 arnés a punto de vencer y 1 guante dieléctrico
    // ya caducado, para que la alerta automática tenga algo real que enseñar.
    $stEpi = $pdo->prepare('INSERT INTO gob_epis (trabajador_id, epi, fecha_entrega, fecha_caducidad, notas) VALUES (?,?,?,?,?)');
    $stEpi->execute([$trab['manuel']['id'], 'Casco + botas de seguridad S3', $rel('-90 days'), $rel('+640 days'), 'Renovación anual']);
    $stEpi->execute([$trab['daniel']['id'], 'Guantes anticorte y gafas de protección', $rel('-45 days'), null, null]);
    $stEpi->execute([$trab['sergio']['id'], 'Guantes dieléctricos clase 0', $rel('-120 days'), $rel('-10 days'), 'Verificados antes de entrega · CADUCADOS, reponer']);
    $stEpi->execute([$trab['jose']['id'], 'Arnés anticaídas + línea de vida', $rel('-30 days'), $rel('+15 days'), 'Para trabajos en fachada']);
    $stEpi->execute([$trab['andres']['id'], 'Mascarilla FFP2 y mono desechable', $rel('-15 days'), null, 'Lijado y pintura']);

    // ── Formaciones PRL: 2 vigentes, 1 caduca en 20 días, 1 caducada ────────
    $stPrl = $pdo->prepare('INSERT INTO gob_prl (trabajador_id, formacion, estado, fecha, fecha_caducidad) VALUES (?,?,?,?,?)');
    $stPrl->execute([$trab['antonio']['id'], 'PRL 60h · Nivel básico + recurso preventivo', 'vigente', $rel('-400 days'), $rel('+695 days')]);
    $stPrl->execute([$trab['sergio']['id'], 'PRL 20h · Electricidad', 'vigente', $rel('-200 days'), $rel('+530 days')]);
    $stPrl->execute([$trab['jose']['id'], 'Trabajos en altura', 'vigente', $rel('-710 days'), $rel('+20 days')]);
    $stPrl->execute([$trab['daniel']['id'], 'PRL 20h · Albañilería', 'caducada', $rel('-800 days'), $rel('-70 days')]);

    // ── Ausencias: vacaciones futuras, baja actual, permiso pasado ──────────
    $stAus = $pdo->prepare('INSERT INTO gob_ausencias (trabajador_id, tipo, fecha_inicio, fecha_fin, turno, notas) VALUES (?,?,?,?,?,?)');
    $stAus->execute([$trab['manuel']['id'], 'vacaciones', $rel('+20 days'), $rel('+34 days'), null, 'Vacaciones de verano aprobadas']);
    $stAus->execute([$trab['rafael']['id'], 'baja', $rel('-12 days'), $rel('+18 days'), null, 'Baja por lumbalgia · parte médico semanal']);
    $stAus->execute([$trab['francisco']['id'], 'permiso', $rel('-25 days'), $rel('-24 days'), 'mañana', 'Permiso por mudanza']);

    // ── Fichajes (obra por probe; sin escribir gob_costes) ──────────────────
    $stFich = $pdo->prepare('INSERT INTO gob_fichajes (trabajador_id, obra_id, fecha, horas, tipo, origen) VALUES (?,?,?,?,?,?)');
    $fichajes = [
        // [trabajador, obra(1|2), días atrás, horas, tipo]
        ['manuel', 1, 2, 8, 'normal'], ['manuel', 1, 3, 8, 'normal'], ['manuel', 1, 5, 7, 'normal'], ['manuel', 1, 9, 8, 'normal'], ['manuel', 1, 12, 6, 'normal'],
        ['jose', 1, 2, 8, 'normal'], ['jose', 1, 4, 8, 'normal'], ['jose', 1, 6, 5, 'normal'],
        ['daniel', 1, 3, 8, 'normal'], ['daniel', 1, 6, 8, 'normal'], ['daniel', 1, 10, 4, 'normal'],
        ['sergio', 1, 4, 9, 'extra'], ['sergio', 1, 8, 8, 'normal'],
        ['antonio', 1, 5, 6, 'normal'], ['antonio', 1, 11, 5, 'normal'],
        ['francisco', 2, 7, 8, 'normal'], ['francisco', 2, 13, 8, 'normal'], ['francisco', 2, 18, 7, 'normal'], ['francisco', 2, 24, 8, 'normal'],
        ['jose', 2, 15, 8, 'normal'], ['jose', 2, 20, 8, 'normal'],
        ['daniel', 2, 17, 8, 'normal'], ['daniel', 2, 22, 6, 'normal'],
        ['andres', 2, 8, 5, 'normal'], ['andres', 2, 14, 4, 'normal'],
    ];
    foreach ($fichajes as [$tk, $obraN, $ago, $horas, $tipo]) {
        $obraId = $obraN === 1 ? $obra1 : $obra2; // id real por probe o NULL
        $stFich->execute([$trab[$tk]['id'], $obraId, $rel("-{$ago} days"), $horas, $tipo, 'manual']);
    }

    // ── Partes diarios: 5 validados (sync_uid app de campo) + 3 pendientes ──
    $stParte = $pdo->prepare('INSERT INTO gob_partes (trabajador_id, obra_id, fecha, tareas, horas, materiales, observaciones, estado, sync_uid, validado_by, validado_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $stParte->execute([$trab['manuel']['id'], $obra1, $rel('-3 days'), 'Tabiquería del baño principal y recibido de premarcos', 8, '12 sacos cemento cola, 4 m² azulejo', 'Sin incidencias', 'validado', 'GOBH-APP-0001', 3, $relT('-2 days')]);
    $stParte->execute([$trab['sergio']['id'], $obra1, $rel('-4 days'), 'Cableado de circuitos de cocina y salón', 9, 'Rollo H07V-K 2,5 mm², cajas de registro', '1 hora extra por prueba de circuitos', 'validado', 'GOBH-APP-0002', 3, $relT('-3 days')]);
    $stParte->execute([$trab['daniel']['id'], $obra1, $rel('-6 days'), 'Limpieza de tajos y acopio de material en planta', 8, null, null, 'validado', 'GOBH-APP-0003', 3, $relT('-5 days')]);
    $stParte->execute([$trab['francisco']['id'], $obra2, $rel('-7 days'), 'Montaje de plato de ducha y prueba de estanqueidad', 8, 'Plato resina 120x80, sifón extraplano', 'Estanqueidad OK a las 24 h', 'validado', 'GOBH-APP-0004', 3, $relT('-6 days')]);
    $stParte->execute([$trab['andres']['id'], $obra2, $rel('-8 days'), 'Primera mano antimoho en techo del baño', 5, 'Pintura antimoho 4 L', null, 'validado', 'GOBH-APP-0005', 3, $relT('-7 days')]);
    $stParte->execute([$trab['jose']['id'], $obra1, $rel('-1 days'), 'Replanteo de tarima en dormitorios', 7, null, 'Falta material: ver incidencia de suministro', 'pendiente', 'GOBH-APP-0006', null, null]);
    $stParte->execute([$trab['manuel']['id'], $obra1, $rel('-1 days'), 'Falso techo del pasillo y registro de clima', 8, '6 placas yeso laminado', null, 'pendiente', 'GOBH-APP-0007', null, null]);
    $stParte->execute([$trab['francisco']['id'], $obra2, $rel('-2 days'), 'Conexionado de grifería termostática y toallero', 6, 'Grifería termostática, latiguillos', null, 'pendiente', 'GOBH-APP-0008', null, null]);

    // ── Coste/hora real inicial por categoría (escribe gob_categorias de base)
    gobh_recalcular_coste_hora($pdo);

    gob_setting_set('seed.rrhh', '1', 'seed');
    error_log('[gob_rrhh seed] demo sembrada');
} catch (Throwable $e) {
    error_log('[gob_rrhh seed] ERROR: ' . $e->getMessage());
}
