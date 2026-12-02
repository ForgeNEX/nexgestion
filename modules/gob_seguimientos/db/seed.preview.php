<?php
/**
 * NEX Obras · gob_seguimientos — seed de PREVIEW (solo SQLite del harness).
 * Extraído del seed del monolito (leads + oportunidades; las etapas de serie
 * las siembra el install SQL con INSERT OR IGNORE). Idempotente: guard por
 * conteo de gob_leads + clave 'seed.gobs' en gob_settings.
 *
 * Clientes: SIEMPRE los del core sembrados por gob_base (BUILD_SPEC §5):
 * seed.cliente_a_id (comunidad) / _b_ (promotora) / _c_ (particular).
 * Referencias a tablas ajenas (gob_presupuestos, gob_interacciones): probe con
 * gob_table_exists y búsqueda por número; si el hermano no está, NULL/omitir.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_leads') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobs') !== null) return;                                  // ya sembrado
    if ((int)$pdo->query('SELECT COUNT(*) FROM gob_leads')->fetchColumn() > 0) return;  // datos reales: no tocar

    $rel  = static fn(string $mod): string => date('Y-m-d', strtotime('now ' . $mod));
    $relT = static fn(string $mod): string => date('Y-m-d H:i:s', strtotime('now ' . $mod));

    // Clientes core compartidos por la suite (sembrados por gob_base)
    $cliComunidad = (int)gob_setting_get('seed.cliente_a_id', 0) ?: null;
    $cliPromotora = (int)gob_setting_get('seed.cliente_b_id', 0) ?: null;
    $cliParticular = (int)gob_setting_get('seed.cliente_c_id', 0) ?: null;

    $pdo->beginTransaction();

    // Equipo comercial demo en users del core (mismo patrón que el monolito)
    $insIgn = gob_is_mysql($pdo) ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
    $pdo->exec("$insIgn INTO users (id, name, email) VALUES
        (2, 'Lucía Ramos', 'lucia.ramos@construccionesdehesa.es'),
        (3, 'Antonio Prieto', 'antonio.prieto@construccionesdehesa.es')");

    // ═══ Leads (el embudo comercial) ══════════════════════════════════════════
    $stLead = $pdo->prepare("INSERT INTO gob_leads (nombre, empresa, telefono, email, canal, tipo_proyecto, zona, presupuesto_estimado, clasificacion, score, prob_cierre, estado, motivo_descarte, agente_id, client_id, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $lead = [];
    foreach ([
        // clave => [nombre, empresa, tel, email, canal, tipo, zona, €, clasif, score, prob, estado, motivo, agente, client_id, creado]
        'maria'     => ['María García', null, '612 345 678', 'maria@example.com', 'referido', 'reforma_integral', 'Sevilla capital', 40000, 'caliente', 84, 75, 'cualificado', null, 2, $cliParticular, '-100 days'],
        'ana'       => ['Ana Martínez', null, '634 123 456', 'ana@example.com', 'web', 'bano', 'Nervión', 9500, 'templado', 62, 55, 'cualificado', null, 1, null, '-55 days'],
        'fernando'  => ['Fernando Ortiz Delgado', null, '655 902 331', 'fortizdelgado@gmail.com', 'idealista', 'cocina', 'Los Remedios', 10000, 'templado', 58, 50, 'cualificado', null, 2, $cliParticular, '-40 days'],
        'promotora' => ['Rocío Andévalo', 'Promociones Aljarafe 2030 SL', '954 720 455', 'obras@aljarafe2030.es', 'linkedin', 'obra_nueva', 'Dos Hermanas', 280000, 'caliente', 85, 60, 'cualificado', null, 1, $cliPromotora, '-30 days'],
        'alacena'   => ['Pepe Roldán', 'Bar La Alacena', '955 118 402', 'barlaalacena@gmail.com', 'manual', 'local', 'Alameda', 30000, 'templado', 55, 20, 'contactado', null, 1, null, '-45 days'],
        'comunidad' => ['Admón. Fincas Solís', 'CP Edificio Guadalquivir', '954 220 110', 'administracion@cpguadalquivir.es', 'referido', 'fachada', 'Triana', 60000, 'caliente', 78, 70, 'cualificado', null, 1, $cliComunidad, '-28 days'],
        'carmen'    => ['Carmen Delgado', null, '699 240 118', 'carmen.delgado@hotmail.com', 'web', 'bano', 'Triana', 4800, 'frio', 28, 15, 'nuevo', null, 2, null, '-4 days'],
        'javier'    => ['Javier Muñoz', null, '677 315 909', 'javiermz81@gmail.com', 'fotocasa', 'reforma_integral', 'Nervión', 36000, 'templado', 52, 35, 'contactado', null, 2, null, '-9 days'],
        'lucia'     => ['Lucía Herrera', null, '622 908 514', 'luciaherrera@outlook.es', 'instagram', 'otro', 'Sevilla Este', 5500, 'frio', 20, 10, 'nuevo', null, 1, null, '-2 days'],
        'angel'     => ['Ángel Rico', null, '611 402 773', 'angelrico@gmail.com', 'google_ads', 'rehabilitacion', 'Bellavista', 24000, 'frio', 35, 0, 'descartado', 'Pospone la obra a 2027; solo quería una orientación de precio', 2, null, '-22 days'],
    ] as $k => $L) {
        $stLead->execute([$L[0], $L[1], $L[2], $L[3], $L[4], $L[5], $L[6], $L[7], $L[8], $L[9], $L[10], $L[11], $L[12], $L[13], $L[14], $relT($L[15]), $relT($L[15])]);
        $lead[$k] = (int)$pdo->lastInsertId();
    }

    // ═══ Oportunidades del kanban ═════════════════════════════════════════════
    $stOpp = $pdo->prepare("INSERT INTO gob_oportunidades (lead_id, client_id, nombre, tipo_obra, importe_estimado, etapa, etapa_desde, estado, motivo_perdida, prob_cierre, agente_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $opp = [];
    foreach ([
        'ganada'    => [$lead['maria'], $cliParticular, 'Reforma integral vivienda C/ Asunción', 'reforma_integral', 46200, 'firma', '-34 days', 'ganada', null, 100, 2, '-95 days'],
        'cocina'    => [$lead['fernando'], $cliParticular, 'Reforma de cocina Los Remedios', 'cocina', 9000, 'negociacion', '-25 days', 'abierta', null, 55, 2, '-38 days'],
        'obranueva' => [$lead['promotora'], $cliPromotora, 'Promoción 2 adosados Aljarafe', 'obra_nueva', 290000, 'presupuesto', '-8 days', 'abierta', null, 60, 1, '-28 days'],
        'perdida'   => [$lead['alacena'], null, 'Adecuación local Bar La Alacena', 'local', 27500, 'visita', '-15 days', 'perdida', 'precio', 0, 1, '-42 days'],
        'fachada'   => [$lead['comunidad'], $cliComunidad, 'Rehabilitación fachada Edificio Guadalquivir', 'fachada', 58000, 'firma', '-7 days', 'abierta', null, 90, 1, '-26 days'],
        'javier'    => [$lead['javier'], null, 'Reforma integral piso Nervión', 'reforma_integral', 36000, 'contacto', '-3 days', 'abierta', null, 25, 2, '-8 days'],
    ] as $k => $O) {
        $stOpp->execute([$O[0], $O[1], $O[2], $O[3], $O[4], $O[5], $relT($O[6]), $O[7], $O[8], $O[9], $O[10], $relT($O[11])]);
        $opp[$k] = (int)$pdo->lastInsertId();
    }

    // Enlace al presupuesto del hermano Presupuestos IA: probe + búsqueda por
    // número (nunca ids fijos de tablas ajenas). Si no está, queda NULL.
    if (gob_table_exists($pdo, 'gob_presupuestos')) {
        try {
            $preId = (int)$pdo->query("SELECT id FROM gob_presupuestos WHERE numero LIKE 'PRE-%-0001' ORDER BY id LIMIT 1")->fetchColumn();
            if ($preId > 0) {
                $pdo->prepare('UPDATE gob_oportunidades SET presupuesto_id = ? WHERE id = ?')->execute([$preId, $opp['ganada']]);
            }
        } catch (Throwable $e) { /* hermano sin datos: sin enlace */ }
    }

    // Interacciones de leads: el timeline vive en gob_interacciones (Clientes
    // 360°). Sembrar SOLO si ese hermano ya está instalado.
    if (gob_table_exists($pdo, 'gob_interacciones')) {
        $stInt = $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, fecha, sentimiento, user_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)");
        $stInt->execute(['lead', $lead['maria'], $cliParticular, 'visita', 'Visita técnica al piso de C/ Asunción', 'Medición completa. Quiere abrir la cocina al salón y renovar los dos baños.', null, 'positivo', 2, $relT('-92 days')]);
        $stInt->execute(['lead', $lead['promotora'], $cliPromotora, 'reunion', 'Reunión en oficina: dossier de obra nueva', 'Presentado dossier de 2 adosados. Piden desglose por capítulos y plazos.', null, 'positivo', 1, $relT('-18 days')]);
        $stInt->execute(['lead', $lead['carmen'], null, 'llamada', 'Primera toma de contacto', 'Quiere cambiar bañera por ducha. Se agenda visita para la semana próxima.', $rel('+6 days'), 'positivo', 2, $relT('-3 days')]);
    }

    $pdo->commit();
    gob_setting_set('seed.gobs', '1', 'seed');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[gob_seguimientos seed] ' . $e->getMessage());
}
