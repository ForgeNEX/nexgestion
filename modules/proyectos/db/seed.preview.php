<?php
/**
 * proyectos/db/seed.preview.php — datos de demostración SOLO para el preview.
 * Lo incluye /workspace/db.php con $pdo (SQLite) en scope. Guard por COUNT.
 * Todas las fechas son RELATIVAS a hoy y se calculan en PHP (DateTime).
 * Escenario: agencia de desarrollo con 4 proyectos de cliente.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { return; }
if ((int)$pdo->query("SELECT COUNT(*) FROM pj_proyectos")->fetchColumn() > 0) { return; }

$d = function (int $n): string {
    return (new DateTime('today'))->modify($n . ' days')->format('Y-m-d');
};
$ins = function (string $tabla, array $row) use ($pdo): int {
    $cols = array_keys($row);
    $sql = "INSERT INTO $tabla (" . implode(', ', $cols) . ') VALUES (' .
        rtrim(str_repeat('?,', count($cols)), ',') . ')';
    $pdo->prepare($sql)->execute(array_values($row));
    return (int)$pdo->lastInsertId();
};

// ── Usuarios core extra (1-3 ya existen en el preview) ─────────────────────
$pdo->exec("INSERT OR IGNORE INTO users (id, name, email) VALUES
    (4, 'Marta Vidal',   'marta@nexgestion.test'),
    (5, 'Diego Serrano', 'diego@nexgestion.test')");

// ── Clientes core (ids reales; completa hasta 4 si faltan) ─────────────────
$clientes = $pdo->query('SELECT id, name FROM clients ORDER BY id LIMIT 4')->fetchAll(PDO::FETCH_ASSOC);
$faltan = [
    ['Clínica Dental Sonríe',      '954112233', 'info@clinicasonrie.es'],
    ['Inmobiliaria Vistahermosa',  '955443322', 'contacto@vistahermosa.es'],
    ['Asesoría Lumen',             '954778899', 'admin@asesorialumen.es'],
    ['Deportes Camacho',           '955667711', 'tienda@deportescamacho.es'],
];
for ($i = count($clientes); $i < 4; $i++) {
    $cid = $ins('clients', ['name' => $faltan[$i][0], 'phone' => $faltan[$i][1], 'email' => $faltan[$i][2]]);
    $clientes[] = ['id' => $cid, 'name' => $faltan[$i][0]];
}

// ── Plantillas (estructura JSON con offsets en días laborables) ────────────
$plantillaWeb = [
    'iniciativas' => [
        ['nombre' => 'Diseño y contenidos', 'color' => 'indigo', 'listas' => [
            ['nombre' => 'Diseño', 'tareas' => [
                ['titulo' => 'Briefing y objetivos', 'horas' => 8, 'offset_dias' => 0, 'duracion_dias' => 2],
                ['titulo' => 'Wireframes', 'horas' => 16, 'offset_dias' => 2, 'duracion_dias' => 4, 'depende_de' => 0,
                 'subtareas' => [['titulo' => 'Wireframes móvil', 'horas' => 6], ['titulo' => 'Wireframes escritorio', 'horas' => 8]]],
                ['titulo' => 'Diseño UI', 'horas' => 24, 'offset_dias' => 6, 'duracion_dias' => 6, 'depende_de' => 1],
            ]],
            ['nombre' => 'Contenidos', 'tareas' => [
                ['titulo' => 'Redacción de textos', 'horas' => 16, 'offset_dias' => 4, 'duracion_dias' => 6],
            ]],
        ]],
        ['nombre' => 'Desarrollo', 'color' => 'emerald', 'listas' => [
            ['nombre' => 'Implementación', 'tareas' => [
                ['titulo' => 'Maquetación frontend', 'horas' => 32, 'offset_dias' => 12, 'duracion_dias' => 7, 'depende_de' => 2],
                ['titulo' => 'Formularios y contacto', 'horas' => 10, 'offset_dias' => 19, 'duracion_dias' => 3, 'depende_de' => 4],
                ['titulo' => 'Optimización y SEO base', 'horas' => 8, 'offset_dias' => 22, 'duracion_dias' => 3, 'depende_de' => 5],
            ]],
        ]],
        ['nombre' => 'Lanzamiento', 'color' => 'amber', 'listas' => [
            ['nombre' => 'QA y despliegue', 'tareas' => [
                ['titulo' => 'QA cross-browser', 'horas' => 12, 'offset_dias' => 25, 'duracion_dias' => 3, 'depende_de' => 6],
                ['titulo' => 'Despliegue y DNS', 'horas' => 6, 'offset_dias' => 28, 'duracion_dias' => 1, 'depende_de' => 7],
                ['titulo' => 'Formación al cliente', 'horas' => 4, 'offset_dias' => 29, 'duracion_dias' => 1, 'depende_de' => 8],
            ]],
        ]],
    ],
    'hitos' => [
        ['nombre' => 'Diseño aprobado', 'tipo' => 'entrega', 'offset_dias' => 12],
        ['nombre' => 'Web en preproducción', 'tipo' => 'hito', 'offset_dias' => 25],
        ['nombre' => 'Lanzamiento público', 'tipo' => 'entrega', 'offset_dias' => 30],
    ],
];
$plantillaCrm = [
    'iniciativas' => [
        ['nombre' => 'Análisis', 'color' => 'sky', 'listas' => [
            ['nombre' => 'Requisitos', 'tareas' => [
                ['titulo' => 'Reunión de requisitos', 'horas' => 8, 'offset_dias' => 0, 'duracion_dias' => 2],
                ['titulo' => 'Mapa de procesos comerciales', 'horas' => 12, 'offset_dias' => 2, 'duracion_dias' => 4, 'depende_de' => 0],
                ['titulo' => 'Modelo de datos', 'horas' => 16, 'offset_dias' => 6, 'duracion_dias' => 4, 'depende_de' => 1],
            ]],
        ]],
        ['nombre' => 'Implantación', 'color' => 'violet', 'listas' => [
            ['nombre' => 'Configuración', 'tareas' => [
                ['titulo' => 'Configuración de pipeline de ventas', 'horas' => 24, 'offset_dias' => 10, 'duracion_dias' => 6, 'depende_de' => 2,
                 'subtareas' => [['titulo' => 'Etapas y automatismos', 'horas' => 10], ['titulo' => 'Plantillas de email', 'horas' => 6]]],
                ['titulo' => 'Migración de datos', 'horas' => 20, 'offset_dias' => 16, 'duracion_dias' => 6, 'depende_de' => 2],
                ['titulo' => 'Integración con web y teléfono', 'horas' => 16, 'offset_dias' => 22, 'duracion_dias' => 5, 'depende_de' => 3],
            ]],
            ['nombre' => 'Adopción', 'tareas' => [
                ['titulo' => 'Formación equipo comercial', 'horas' => 8, 'offset_dias' => 30, 'duracion_dias' => 2, 'depende_de' => [3, 4]],
                ['titulo' => 'Acompañamiento primeras semanas', 'horas' => 12, 'offset_dias' => 32, 'duracion_dias' => 8, 'depende_de' => 6],
            ]],
        ]],
    ],
    'hitos' => [
        ['nombre' => 'Análisis validado', 'tipo' => 'entrega', 'offset_dias' => 10],
        ['nombre' => 'CRM configurado', 'tipo' => 'hito', 'offset_dias' => 28],
        ['nombre' => 'Puesta en producción', 'tipo' => 'entrega', 'offset_dias' => 40],
    ],
];
$plWebId = $ins('pj_plantillas', [
    'nombre' => 'Web corporativa (6 semanas)', 'tipo' => 'web',
    'descripcion' => 'Plan estándar de web corporativa con diseño, desarrollo y lanzamiento en 6 semanas.',
    'estructura' => json_encode($plantillaWeb, JSON_UNESCAPED_UNICODE), 'origen' => 'manual',
]);
$plCrmId = $ins('pj_plantillas', [
    'nombre' => 'Implantación CRM (8 semanas)', 'tipo' => 'crm',
    'descripcion' => 'Implantación de CRM comercial: análisis, configuración, migración y adopción.',
    'estructura' => json_encode($plantillaCrm, JSON_UNESCAPED_UNICODE), 'origen' => 'manual',
]);

// ── Proyectos ───────────────────────────────────────────────────────────────
$mkProyecto = function (array $p) use ($ins): int { return $ins('pj_proyectos', $p); };
$p1 = $mkProyecto([
    'nombre' => 'Web corporativa con cita online', 'client_id' => $clientes[0]['id'],
    'cliente_nombre' => $clientes[0]['name'],
    'objetivo' => 'Renovar la web de la clínica y captar pacientes con reserva de cita online integrada con la agenda.',
    'fase' => 'en_curso', 'salud' => 'ambar', 'responsable_user_id' => 1, 'decisor_user_id' => 2,
    'fecha_inicio' => $d(-42), 'fecha_fin' => $d(21),
    'presupuesto_importe' => 14500, 'presupuesto_horas' => 120,
    'criterios_exito' => "Reserva de cita online operativa\nTiempo de carga < 2s en móvil\n+30% de solicitudes de cita en 3 meses",
    'cadencia_revision' => 'quincenal', 'proxima_revision' => $d(0),
]);
$p2 = $mkProyecto([
    'nombre' => 'Implantación CRM comercial', 'client_id' => $clientes[1]['id'],
    'cliente_nombre' => $clientes[1]['name'],
    'objetivo' => 'Centralizar la cartera y el pipeline de ventas de la inmobiliaria en un CRM a medida.',
    'fase' => 'planificacion', 'salud' => 'verde', 'responsable_user_id' => 2, 'decisor_user_id' => 1,
    'fecha_inicio' => $d(7), 'fecha_fin' => $d(63),
    'presupuesto_importe' => 24000, 'presupuesto_horas' => 320,
    'criterios_exito' => "Pipeline único para todo el equipo\nMigración sin pérdida de datos\nAdopción del 90% del equipo comercial",
    'cadencia_revision' => 'quincenal', 'proxima_revision' => $d(14), 'plantilla_id' => $plCrmId,
]);
$p3 = $mkProyecto([
    'nombre' => 'Automatización de facturación', 'client_id' => $clientes[2]['id'],
    'cliente_nombre' => $clientes[2]['name'],
    'objetivo' => 'Eliminar la emisión manual de facturas conectando el ERP con generación y envío automáticos.',
    'fase' => 'en_revision', 'salud' => 'ambar', 'responsable_user_id' => 1, 'decisor_user_id' => 3,
    'fecha_inicio' => $d(-70), 'fecha_fin' => $d(7),
    'presupuesto_importe' => 9000, 'presupuesto_horas' => 110,
    'criterios_exito' => "Cero facturas emitidas a mano\nErrores de emisión < 1%",
    'cadencia_revision' => 'semanal', 'proxima_revision' => $d(-5),
]);
$p4 = $mkProyecto([
    'nombre' => 'Tienda online de material deportivo', 'client_id' => $clientes[3]['id'],
    'cliente_nombre' => $clientes[3]['name'],
    'objetivo' => 'Lanzar la venta online del catálogo de la tienda física con pasarela de pago y envíos.',
    'fase' => 'cerrado', 'salud' => 'verde', 'responsable_user_id' => 3, 'decisor_user_id' => 1,
    'fecha_inicio' => $d(-180), 'fecha_fin' => $d(-95),
    'presupuesto_importe' => 16000, 'presupuesto_horas' => 200,
    'criterios_exito' => "Tienda operativa antes de la campaña de otoño\n100 pedidos en el primer mes",
    'cadencia_revision' => 'mensual', 'proxima_revision' => null,
]);

// ── Iniciativas y listas ────────────────────────────────────────────────────
$ini = [];
$ini['p1_diseno'] = $ins('pj_iniciativas', ['proyecto_id' => $p1, 'nombre' => 'Diseño y contenidos', 'color' => 'indigo',  'responsable_user_id' => 4, 'fecha_inicio' => $d(-42), 'fecha_fin' => $d(3),  'orden' => 0]);
$ini['p1_dev']    = $ins('pj_iniciativas', ['proyecto_id' => $p1, 'nombre' => 'Desarrollo',          'color' => 'emerald', 'responsable_user_id' => 3, 'fecha_inicio' => $d(-8),  'fecha_fin' => $d(16), 'orden' => 1]);
$ini['p1_lanza']  = $ins('pj_iniciativas', ['proyecto_id' => $p1, 'nombre' => 'Lanzamiento',         'color' => 'amber',   'responsable_user_id' => 1, 'fecha_inicio' => $d(13),  'fecha_fin' => $d(21), 'orden' => 2]);
$ini['p2_ana']    = $ins('pj_iniciativas', ['proyecto_id' => $p2, 'nombre' => 'Análisis',            'color' => 'sky',     'responsable_user_id' => 2, 'fecha_inicio' => $d(7),   'fecha_fin' => $d(18), 'orden' => 0]);
$ini['p2_impl']   = $ins('pj_iniciativas', ['proyecto_id' => $p2, 'nombre' => 'Implantación',        'color' => 'violet',  'responsable_user_id' => 3, 'fecha_inicio' => $d(18),  'fecha_fin' => $d(35), 'orden' => 1]);
$ini['p3_integ']  = $ins('pj_iniciativas', ['proyecto_id' => $p3, 'nombre' => 'Integración',         'color' => 'emerald', 'responsable_user_id' => 5, 'fecha_inicio' => $d(-70), 'fecha_fin' => $d(-7), 'orden' => 0]);
$ini['p3_pem']    = $ins('pj_iniciativas', ['proyecto_id' => $p3, 'nombre' => 'Puesta en marcha',    'color' => 'rose',    'responsable_user_id' => 1, 'fecha_inicio' => $d(-7),  'fecha_fin' => $d(7),  'orden' => 1]);
$ini['p4_tienda'] = $ins('pj_iniciativas', ['proyecto_id' => $p4, 'nombre' => 'Proyecto tienda',     'color' => 'slate',   'responsable_user_id' => 3, 'fecha_inicio' => $d(-180),'fecha_fin' => $d(-95),'orden' => 0]);

$lst = [];
$lst['p1_diseno']  = $ins('pj_listas', ['proyecto_id' => $p1, 'iniciativa_id' => $ini['p1_diseno'], 'nombre' => 'Diseño',           'orden' => 0]);
$lst['p1_conten']  = $ins('pj_listas', ['proyecto_id' => $p1, 'iniciativa_id' => $ini['p1_diseno'], 'nombre' => 'Contenidos',       'orden' => 1]);
$lst['p1_front']   = $ins('pj_listas', ['proyecto_id' => $p1, 'iniciativa_id' => $ini['p1_dev'],    'nombre' => 'Frontend',         'orden' => 0]);
$lst['p1_back']    = $ins('pj_listas', ['proyecto_id' => $p1, 'iniciativa_id' => $ini['p1_dev'],    'nombre' => 'Backend',          'orden' => 1]);
$lst['p1_qa']      = $ins('pj_listas', ['proyecto_id' => $p1, 'iniciativa_id' => $ini['p1_lanza'],  'nombre' => 'QA y despliegue',  'orden' => 0]);
$lst['p2_req']     = $ins('pj_listas', ['proyecto_id' => $p2, 'iniciativa_id' => $ini['p2_ana'],    'nombre' => 'Requisitos',       'orden' => 0]);
$lst['p2_conf']    = $ins('pj_listas', ['proyecto_id' => $p2, 'iniciativa_id' => $ini['p2_impl'],   'nombre' => 'Configuración',    'orden' => 0]);
$lst['p3_conect']  = $ins('pj_listas', ['proyecto_id' => $p3, 'iniciativa_id' => $ini['p3_integ'],  'nombre' => 'Conectores',       'orden' => 0]);
$lst['p3_valid']   = $ins('pj_listas', ['proyecto_id' => $p3, 'iniciativa_id' => $ini['p3_pem'],    'nombre' => 'Validación',       'orden' => 0]);
$lst['p4_catalogo']= $ins('pj_listas', ['proyecto_id' => $p4, 'iniciativa_id' => $ini['p4_tienda'], 'nombre' => 'Catálogo',         'orden' => 0]);
$lst['p4_cierre']  = $ins('pj_listas', ['proyecto_id' => $p4, 'iniciativa_id' => $ini['p4_tienda'], 'nombre' => 'Cierre',           'orden' => 1]);

// ── Tareas (raíz y subtareas) ───────────────────────────────────────────────
// [clave, proyecto, iniciativa, lista, título, asignado, estado, prioridad,
//  fecha_inicio, fecha_limite, horas_est, avance, padre|null]
$tareas = [
    // P1 — cadena crítica t1→t2→t3→t4→t7→t8→t9→t10→t11→t12
    ['t1',  $p1, 'p1_diseno', 'p1_diseno', 'Briefing y objetivos con la clínica', 1, 'hecho',     'alta',   $d(-42), $d(-38), 8,  100, null],
    ['t2',  $p1, 'p1_diseno', 'p1_diseno', 'Arquitectura de contenidos',          4, 'hecho',     'media',  $d(-38), $d(-33), 10, 100, null],
    ['t3',  $p1, 'p1_diseno', 'p1_diseno', 'Wireframes de las páginas clave',     4, 'hecho',     'alta',   $d(-33), $d(-26), 16, 100, null],
    ['t3a', $p1, 'p1_diseno', 'p1_diseno', 'Wireframes versión móvil',            4, 'hecho',     'media',  $d(-33), $d(-29), 6,  100, 't3'],
    ['t3b', $p1, 'p1_diseno', 'p1_diseno', 'Wireframes versión escritorio',       4, 'hecho',     'media',  $d(-30), $d(-26), 8,  100, 't3'],
    ['t4',  $p1, 'p1_diseno', 'p1_diseno', 'Diseño UI completo',                  4, 'en_curso',  'urgente',$d(-26), $d(-2),  30, 70,  null], // VENCIDA
    ['t4a', $p1, 'p1_diseno', 'p1_diseno', 'Guía de estilo y componentes',        4, 'hecho',     'media',  $d(-26), $d(-18), 12, 100, 't4'],
    ['t4b', $p1, 'p1_diseno', 'p1_diseno', 'Diseño de fichas de tratamiento',     4, 'en_curso',  'alta',   $d(-18), $d(-2),  10, 40,  't4'],
    ['t5',  $p1, 'p1_diseno', 'p1_conten', 'Redacción de contenidos médicos',     2, 'en_curso',  'alta',   $d(-20), $d(-4),  20, 60,  null], // VENCIDA (se desplaza tras baseline)
    ['t6',  $p1, 'p1_diseno', 'p1_conten', 'Sesión de fotografía en la clínica',  null,'por_hacer','media', $d(-10), $d(3),   6,  0,   null], // SIN responsable
    ['t7',  $p1, 'p1_dev',    'p1_front',  'Maquetación frontend',                3, 'en_curso',  'alta',   $d(-8),  $d(6),   40, 35,  null],
    ['t7a', $p1, 'p1_dev',    'p1_front',  'Maquetar home',                       3, 'hecho',     'alta',   $d(-8),  $d(-3),  10, 100, 't7'],
    ['t7b', $p1, 'p1_dev',    'p1_front',  'Maquetar servicios y equipo',         3, 'en_curso',  'media',  $d(-3),  $d(0),   12, 30,  't7'], // vence HOY (job recordatorio)
    ['t7c', $p1, 'p1_dev',    'p1_front',  'Maquetar blog y noticias',            5, 'por_hacer', 'baja',   $d(2),   $d(6),   8,  0,   't7'],
    ['t8',  $p1, 'p1_dev',    'p1_back',   'Módulo de cita online',               3, 'por_hacer', 'urgente',$d(2),   $d(12),  30, 0,   null],
    ['t9',  $p1, 'p1_dev',    'p1_back',   'Integración pasarela de pago señal',  5, 'por_hacer', 'alta',   $d(6),   $d(13),  16, 0,   null],
    ['t10', $p1, 'p1_lanza',  'p1_qa',     'QA y pruebas cross-browser',          5, 'por_hacer', 'alta',   $d(13),  $d(17),  14, 0,   null],
    ['t10a',$p1, 'p1_lanza',  'p1_qa',     'Pruebas en móviles reales',           5, 'por_hacer', 'media',  $d(13),  $d(15),  6,  0,   't10'],
    ['t10b',$p1, 'p1_lanza',  'p1_qa',     'Pruebas de formularios y cita',       5, 'por_hacer', 'alta',   $d(15),  $d(17),  6,  0,   't10'],
    ['t11', $p1, 'p1_lanza',  'p1_qa',     'Despliegue, DNS y certificados',      1, 'por_hacer', 'alta',   $d(18),  $d(20),  6,  0,   null],
    ['t12', $p1, 'p1_lanza',  'p1_qa',     'Formación al personal de recepción',  2, 'por_hacer', 'media',  $d(20),  $d(21),  4,  0,   null],
    // P2 — plan futuro desde plantilla CRM
    ['t13', $p2, 'p2_ana',  'p2_req',  'Reunión de requisitos con dirección',     2, 'por_hacer', 'alta',  $d(7),  $d(9),  8,  0, null],
    ['t14', $p2, 'p2_ana',  'p2_req',  'Mapa de procesos comerciales',            2, 'por_hacer', 'media', $d(9),  $d(14), 12, 0, null],
    ['t15', $p2, 'p2_ana',  'p2_req',  'Modelo de datos de cartera y demandas',   3, 'por_hacer', 'alta',  $d(14), $d(18), 16, 0, null],
    ['t16', $p2, 'p2_impl', 'p2_conf', 'Configuración del pipeline de ventas',    3, 'por_hacer', 'alta',  $d(18), $d(25), 24, 0, null],
    ['t16a',$p2, 'p2_impl', 'p2_conf', 'Etapas y automatismos',                   3, 'por_hacer', 'media', $d(18), $d(22), 10, 0, 't16'],
    ['t16b',$p2, 'p2_impl', 'p2_conf', 'Plantillas de email comercial',           2, 'por_hacer', 'baja',  $d(22), $d(25), 6,  0, 't16'],
    ['t17', $p2, 'p2_impl', 'p2_conf', 'Migración de datos desde hojas de cálculo',5,'por_hacer', 'alta',  $d(25), $d(32), 20, 0, null],
    ['t18', $p2, 'p2_impl', 'p2_conf', 'Formación al equipo comercial',           2, 'por_hacer', 'media', $d(32), $d(35), 8,  0, null],
    // P3 — casi terminado, en revisión
    ['t19', $p3, 'p3_integ', 'p3_conect', 'Análisis de flujos de facturación',    1, 'hecho',      'alta',  $d(-70), $d(-60), 12, 100, null],
    ['t20', $p3, 'p3_integ', 'p3_conect', 'Conector con el ERP',                  5, 'hecho',      'urgente',$d(-56),$d(-42), 30, 100, null],
    ['t20a',$p3, 'p3_integ', 'p3_conect', 'Autenticación y permisos API',         5, 'hecho',      'alta',  $d(-56), $d(-50), 10, 100, 't20'],
    ['t20b',$p3, 'p3_integ', 'p3_conect', 'Sincronización de clientes',           5, 'hecho',      'media', $d(-50), $d(-42), 12, 100, 't20'],
    ['t21', $p3, 'p3_integ', 'p3_conect', 'Generación automática de PDF',         5, 'hecho',      'alta',  $d(-42), $d(-30), 18, 100, null],
    ['t22', $p3, 'p3_integ', 'p3_conect', 'Envío por email programado',           3, 'hecho',      'media', $d(-30), $d(-21), 12, 100, null],
    ['t23', $p3, 'p3_pem',   'p3_valid',  'Panel de control de errores',          5, 'en_revision','media', $d(-21), $d(-7),  16, 90,  null],
    ['t24', $p3, 'p3_pem',   'p3_valid',  'Pruebas con datos reales del trimestre',1,'en_curso',   'urgente',$d(-7), $d(-1),  10, 80,  null], // VENCIDA
    ['t25', $p3, 'p3_pem',   'p3_valid',  'Documentación técnica y manual',       3, 'en_curso',   'baja',  $d(-5),  $d(4),   8,  40,  null],
    // P4 — cerrado
    ['t26', $p4, 'p4_tienda', 'p4_catalogo', 'Carga del catálogo de productos',   2, 'hecho', 'media', $d(-175), $d(-160), 24, 100, null],
    ['t27', $p4, 'p4_tienda', 'p4_catalogo', 'Diseño y maquetación de la tienda', 4, 'hecho', 'alta',  $d(-170), $d(-140), 40, 100, null],
    ['t27a',$p4, 'p4_tienda', 'p4_catalogo', 'Fichas de producto',                4, 'hecho', 'media', $d(-165), $d(-150), 16, 100, 't27'],
    ['t27b',$p4, 'p4_tienda', 'p4_catalogo', 'Checkout y carrito',                3, 'hecho', 'alta',  $d(-150), $d(-140), 14, 100, 't27'],
    ['t28', $p4, 'p4_tienda', 'p4_catalogo', 'Pasarela de pago y envíos',         3, 'hecho', 'urgente',$d(-140),$d(-120), 30, 100, null],
    ['t29', $p4, 'p4_tienda', 'p4_cierre',   'Campaña de lanzamiento',            2, 'hecho', 'media', $d(-120), $d(-100), 16, 100, null],
    ['t30', $p4, 'p4_tienda', 'p4_cierre',   'Cierre, entrega y garantía',        3, 'hecho', 'alta',  $d(-100), $d(-95),  8,  100, null],
];
$tid = [];
foreach ($tareas as $t) {
    [$clave, $pid, $iniK, $lstK, $titulo, $uid, $estado, $prio, $fi, $fl, $hest, $avance, $padre] = $t;
    $tid[$clave] = $ins('pj_tareas', [
        'proyecto_id' => $pid,
        'iniciativa_id' => $ini[$iniK],
        'lista_id' => $lst[$lstK],
        'parent_id' => $padre !== null ? $tid[$padre] : null,
        'titulo' => $titulo,
        'asignado_user_id' => $uid,
        'estado' => $estado,
        'prioridad' => $prio,
        'fecha_inicio' => $fi,
        'fecha_limite' => $fl,
        'horas_estimadas' => $hest,
        'avance' => $avance,
        'avance_auto' => 1,
        'orden' => 0,
        'completada_at' => $estado === 'hecho' ? $fl . ' 17:00:00' : null,
    ]);
}

// ── Dependencias (camino crítico apreciable en P1) ─────────────────────────
$deps = [
    [$p1, 't2', 't1'], [$p1, 't3', 't2'], [$p1, 't4', 't3'], [$p1, 't5', 't2'],
    [$p1, 't7', 't4'], [$p1, 't7', 't5'], [$p1, 't8', 't7'], [$p1, 't9', 't8'],
    [$p1, 't10', 't9'], [$p1, 't11', 't10'], [$p1, 't12', 't11'],
    [$p2, 't14', 't13'], [$p2, 't15', 't14'], [$p2, 't16', 't15'],
    [$p2, 't17', 't15'], [$p2, 't18', 't16'], [$p2, 't18', 't17'],
    [$p3, 't20', 't19'], [$p3, 't21', 't20'], [$p3, 't22', 't21'],
    [$p3, 't23', 't22'], [$p3, 't24', 't23'],
    [$p4, 't28', 't27'], [$p4, 't29', 't28'], [$p4, 't30', 't29'],
];
foreach ($deps as [$pid, $a, $de]) {
    $ins('pj_dependencias', ['proyecto_id' => $pid, 'tarea_id' => $tid[$a], 'depende_de_id' => $tid[$de]]);
}

// ── Hitos ───────────────────────────────────────────────────────────────────
$h1 = $ins('pj_hitos', ['proyecto_id' => $p1, 'iniciativa_id' => $ini['p1_diseno'], 'nombre' => 'Diseño UI aprobado por la clínica', 'tipo' => 'entrega',
    'descripcion' => 'Entrega del diseño completo para validación del cliente.', 'fecha_objetivo' => $d(-14),
    'estado' => 'aprobado', 'requiere_aprobacion' => 1, 'entregado_at' => $d(-15) . ' 12:00:00', 'aprobado_at' => $d(-13) . ' 10:30:00', 'aviso_enviado' => 1]);
$h2 = $ins('pj_hitos', ['proyecto_id' => $p1, 'iniciativa_id' => $ini['p1_dev'], 'nombre' => 'Web en preproducción', 'tipo' => 'hito',
    'descripcion' => 'Entorno de preproducción navegable para revisión interna.', 'fecha_objetivo' => $d(5), 'estado' => 'pendiente']); // ≤7 días
$h3 = $ins('pj_hitos', ['proyecto_id' => $p1, 'iniciativa_id' => $ini['p1_lanza'], 'nombre' => 'Lanzamiento público', 'tipo' => 'entrega',
    'fecha_objetivo' => $d(21), 'estado' => 'pendiente', 'requiere_aprobacion' => 1]);
$h4 = $ins('pj_hitos', ['proyecto_id' => $p3, 'iniciativa_id' => $ini['p3_pem'], 'nombre' => 'Entrega del piloto de facturación', 'tipo' => 'entrega',
    'fecha_objetivo' => $d(-10), 'estado' => 'entregado', 'entregado_at' => $d(-10) . ' 09:00:00', 'aviso_enviado' => 1]);
$h5 = $ins('pj_hitos', ['proyecto_id' => $p2, 'iniciativa_id' => $ini['p2_ana'], 'nombre' => 'Kick-off del proyecto CRM', 'tipo' => 'hito',
    'fecha_objetivo' => $d(7), 'estado' => 'pendiente']);
$h6 = $ins('pj_hitos', ['proyecto_id' => $p4, 'iniciativa_id' => $ini['p4_tienda'], 'nombre' => 'Tienda entregada y aprobada', 'tipo' => 'entrega',
    'fecha_objetivo' => $d(-95), 'estado' => 'aprobado', 'requiere_aprobacion' => 1,
    'entregado_at' => $d(-96) . ' 13:00:00', 'aprobado_at' => $d(-95) . ' 11:00:00', 'aviso_enviado' => 1]);

// ── Baseline activa del proyecto 1 (snapshot con las fechas PLAN) ───────────
$snap = ['tareas' => [], 'hitos' => []];
$st = $pdo->prepare('SELECT id, titulo, fecha_inicio, fecha_limite, horas_estimadas FROM pj_tareas WHERE proyecto_id = ? ORDER BY id');
$st->execute([$p1]);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $snap['tareas'][] = ['id' => (int)$r['id'], 'titulo' => $r['titulo'], 'fecha_inicio' => $r['fecha_inicio'],
        'fecha_limite' => $r['fecha_limite'], 'horas_estimadas' => $r['horas_estimadas'] !== null ? (float)$r['horas_estimadas'] : null];
}
$st = $pdo->prepare('SELECT id, nombre, fecha_objetivo FROM pj_hitos WHERE proyecto_id = ? ORDER BY id');
$st->execute([$p1]);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $snap['hitos'][] = ['id' => (int)$r['id'], 'nombre' => $r['nombre'], 'fecha_objetivo' => $r['fecha_objetivo']];
}
$baselineId = $ins('pj_baselines', ['proyecto_id' => $p1, 'nombre' => 'Plan inicial',
    'snapshot' => json_encode($snap, JSON_UNESCAPED_UNICODE), 'created_by' => 1]);
$pdo->prepare('UPDATE pj_proyectos SET baseline_id = ? WHERE id = ?')->execute([$baselineId, $p1]);
// Desplaza 2-3 tareas reales para que haya desviación visible frente al plan
$mueve = [['t5', 2], ['t7', 3], ['t8', 3]];
foreach ($mueve as [$k, $dias]) {
    $st = $pdo->prepare('SELECT fecha_inicio, fecha_limite FROM pj_tareas WHERE id = ?');
    $st->execute([$tid[$k]]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    $ni = (new DateTime($r['fecha_inicio']))->modify('+' . $dias . ' days')->format('Y-m-d');
    $nl = (new DateTime($r['fecha_limite']))->modify('+' . $dias . ' days')->format('Y-m-d');
    $pdo->prepare('UPDATE pj_tareas SET fecha_inicio = ?, fecha_limite = ? WHERE id = ?')
        ->execute([$ni, $nl, $tid[$k]]);
}

// ── Riesgos (uno de nivel alto abierto) ─────────────────────────────────────
$ins('pj_riesgos', ['proyecto_id' => $p1, 'descripcion' => 'El cliente retrasa la entrega de los contenidos médicos y bloquea la maquetación.',
    'probabilidad' => 'alta', 'impacto' => 'alto', 'nivel' => 9, 'mitigacion' => 'Sesión de trabajo conjunta con la doctora responsable; textos provisionales para no frenar el frontend.',
    'responsable_user_id' => 1, 'estado' => 'abierto', 'alerta_enviada' => 1]);
$ins('pj_riesgos', ['proyecto_id' => $p1, 'descripcion' => 'La pasarela de pago exige verificación adicional del comercio.',
    'probabilidad' => 'media', 'impacto' => 'medio', 'nivel' => 4, 'mitigacion' => 'Iniciar el alta del comercio esta semana, en paralelo al desarrollo.',
    'responsable_user_id' => 5, 'estado' => 'seguimiento']);
$ins('pj_riesgos', ['proyecto_id' => $p3, 'descripcion' => 'Cambio normativo en facturación electrónica antes de la puesta en marcha.',
    'probabilidad' => 'baja', 'impacto' => 'alto', 'nivel' => 3, 'mitigacion' => 'Revisión legal mensual del formato de factura.',
    'responsable_user_id' => 3, 'estado' => 'abierto']);

// ── Revisiones (una hoy programada, dos realizadas con acta) ────────────────
$ins('pj_revisiones', ['proyecto_id' => $p1, 'fecha' => $d(0), 'responsable_user_id' => 2, 'estado' => 'programada']);
$ins('pj_revisiones', ['proyecto_id' => $p1, 'fecha' => $d(-14), 'responsable_user_id' => 2, 'estado' => 'realizada',
    'acta' => 'Revisión quincenal: el diseño va con retraso por los contenidos del cliente. Se acuerda desbloquear la maquetación con textos provisionales y reforzar QA.',
    'decisiones' => json_encode(['Usar textos provisionales para no frenar el frontend', 'Ampliar QA a una semana completa', 'Escalar el retraso de contenidos al decisor'], JSON_UNESCAPED_UNICODE),
    'autor_user_id' => 1, 'autor_nombre' => 'Admin', 'realizada_at' => $d(-14) . ' 12:30:00', 'recordatorio_enviado' => 1]);
$ins('pj_revisiones', ['proyecto_id' => $p3, 'fecha' => $d(-7), 'responsable_user_id' => 3, 'estado' => 'realizada',
    'acta' => 'Revisión semanal: el piloto funciona con datos reales; quedan errores menores en el panel de control. Se decide pasar el proyecto a fase de revisión.',
    'decisiones' => json_encode(['Pasar el proyecto a fase de revisión', 'Congelar nuevas funcionalidades hasta la entrega'], JSON_UNESCAPED_UNICODE),
    'autor_user_id' => 1, 'autor_nombre' => 'Admin', 'realizada_at' => $d(-7) . ' 10:00:00', 'recordatorio_enviado' => 1]);

// ── Horas (~60 registros; desviación >10% en P1: 120h presupuestadas) ───────
$horasPorTarea = [];
$regHora = function (int $pid, string $tareaK, int $uid, string $fecha, float $h, string $nota = '', string $origen = 'manual') use ($ins, &$horasPorTarea, $tid) {
    $ins('pj_horas', ['proyecto_id' => $pid, 'tarea_id' => $tid[$tareaK], 'user_id' => $uid,
        'fecha' => $fecha, 'horas' => $h, 'nota' => $nota !== '' ? $nota : null, 'origen' => $origen]);
    $horasPorTarea[$tid[$tareaK]] = ($horasPorTarea[$tid[$tareaK]] ?? 0) + $h;
};
// P1: 40 partes → ~137 h frente a 120 presupuestadas (desviación ≈ +14%)
$p1Plan = [
    ['t1', 1], ['t1', 1], ['t2', 4], ['t2', 4], ['t2', 4],
    ['t3a', 4], ['t3a', 4], ['t3b', 4], ['t3b', 4], ['t3', 4],
    ['t4a', 4], ['t4a', 4], ['t4a', 4], ['t4b', 4], ['t4b', 4],
    ['t4', 4], ['t4', 4], ['t4', 4], ['t5', 2], ['t5', 2],
    ['t5', 2], ['t5', 2], ['t5', 2], ['t7a', 3], ['t7a', 3],
    ['t7a', 3], ['t7b', 3], ['t7b', 3], ['t7b', 3], ['t7', 3],
    ['t7', 3], ['t7', 5], ['t4b', 4], ['t5', 2], ['t7b', 3],
    ['t4', 4], ['t7a', 3], ['t5', 2], ['t7', 3], ['t7b', 3],
];
$ciclo = [3.5, 4.0, 2.5, 4.5, 3.0];
foreach ($p1Plan as $i => [$tk, $uid]) {
    $regHora($p1, $tk, $uid, $d(-40 + $i), $ciclo[$i % 5],
        $i % 9 === 0 ? 'Sesión de trabajo con el cliente' : '',
        $i % 7 === 0 ? 'cronometro' : 'manual');
}
// P3: 15 partes → ~90 h de 110 presupuestadas
$p3Plan = [['t19', 1], ['t20a', 5], ['t20a', 5], ['t20b', 5], ['t20', 5],
    ['t21', 5], ['t21', 5], ['t22', 3], ['t22', 3], ['t23', 5],
    ['t23', 5], ['t24', 1], ['t24', 1], ['t25', 3], ['t25', 3]];
foreach ($p3Plan as $i => [$tk, $uid]) {
    $regHora($p3, $tk, $uid, $d(-62 + $i * 4), 6.0);
}
// P4: 5 partes históricos
$p4Plan = [['t26', 2], ['t27a', 4], ['t27b', 3], ['t28', 3], ['t30', 3]];
foreach ($p4Plan as $i => [$tk, $uid]) {
    $regHora($p4, $tk, $uid, $d(-150 + $i * 10), 7.0);
}
// Refresca la cache horas_reales de las tareas con partes
foreach ($horasPorTarea as $tareaId => $suma) {
    $pdo->prepare('UPDATE pj_tareas SET horas_reales = ? WHERE id = ?')->execute([$suma, $tareaId]);
}

// ── Draft IA de ejemplo ─────────────────────────────────────────────────────
$draftIa = $plantillaWeb;
$draftIa['fecha_inicio'] = $d(3);
$draftIa['estimacion_semanas'] = 6;
$draftIa['avisos'] = ['El plazo solicitado (5 semanas) es inferior a la estimación (6 semanas) con 2 desarrolladores.'];
$ins('pj_ia_drafts', [
    'user_id' => 1,
    'descripcion' => 'Necesitamos una web corporativa con reserva de cita online para una clínica veterinaria; plazo de unas 5 semanas con 2 desarrolladores.',
    'params' => json_encode(['plazo_semanas' => 5, 'devs' => 2, 'tipo' => 'web',
        'historial' => ['Generación inicial desde descripción libre']], JSON_UNESCAPED_UNICODE),
    'draft' => json_encode($draftIa, JSON_UNESCAPED_UNICODE),
    'estado' => 'borrador', 'motor' => 'heuristico',
]);

// ── Notas ───────────────────────────────────────────────────────────────────
$ins('pj_notas', ['proyecto_id' => $p1, 'autor_user_id' => 1, 'autor_nombre' => 'Admin',
    'body' => 'La doctora prefiere que la home destaque la unidad de ortodoncia invisible. Pendiente de recibir los precios definitivos.']);
$ins('pj_notas', ['proyecto_id' => $p1, 'autor_user_id' => 3, 'autor_nombre' => 'Equipo',
    'body' => 'El hosting actual no soporta PHP 8.2: incluir migración de servidor en el despliegue.']);
$ins('pj_notas', ['proyecto_id' => $p3, 'autor_user_id' => 1, 'autor_nombre' => 'Admin',
    'body' => 'El gestor quiere un aviso semanal con el resumen de facturas emitidas automáticamente.']);

// ── Documentos (2 con media_id de core_media, 1 con URL) ────────────────────
$medias = [];
try {
    $medias = $pdo->query('SELECT id FROM core_media ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) { $medias = []; }
if (count($medias) < 2) {
    try {
        for ($i = count($medias); $i < 2; $i++) {
            $medias[] = $ins('core_media', ['entity_type' => 'proyectos', 'entity_id' => $p1,
                'file_name' => $i === 0 ? 'propuesta-diseno-v2.pdf' : 'contrato-proyecto-web.pdf']);
        }
    } catch (Throwable $e) { /* sin core_media en este entorno */ }
}
if (isset($medias[0])) {
    $ins('pj_documentos', ['proyecto_id' => $p1, 'hito_id' => $h1, 'nombre' => 'Propuesta de diseño v2 (aprobada)',
        'media_id' => (int)$medias[0], 'subido_por' => 4]);
}
if (isset($medias[1])) {
    $ins('pj_documentos', ['proyecto_id' => $p1, 'nombre' => 'Contrato firmado del proyecto',
        'media_id' => (int)$medias[1], 'subido_por' => 1]);
}
$ins('pj_documentos', ['proyecto_id' => $p3, 'nombre' => 'Especificación del formato Facturae',
    'url' => 'https://www.facturae.gob.es/formato/Paginas/version-3-2.aspx', 'subido_por' => 5]);

// ── Vínculo con ticket del core, si el módulo de tickets existe ─────────────
foreach (['tickets', 'crm_tickets', 'support_tickets'] as $tt) {
    try {
        $row = $pdo->query("SELECT * FROM $tt ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $titulo = $row['subject'] ?? $row['titulo'] ?? $row['title'] ?? ('Ticket #' . $row['id']);
            $ins('pj_ticket_links', ['proyecto_id' => $p1, 'ticket_tabla' => $tt,
                'ticket_id' => (int)$row['id'], 'titulo_cache' => (string)$titulo]);
        }
        break; // la tabla existe (con o sin filas): no probar más candidatas
    } catch (Throwable $e) { /* tabla inexistente: siguiente candidata */ }
}
