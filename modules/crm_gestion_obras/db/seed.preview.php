<?php
/**
 * CORECONS · crm_gestion_obras — Seed de datos demo (solo preview).
 * Incluido desde db.php tras ejecutar install.sqlite.sql, con $pdo (SQLite,
 * ERRMODE_EXCEPTION) en scope. AUTOCONTENIDO: SQL directo, sin helpers del
 * módulo. Los ids AUTOINCREMENT se capturan SIEMPRE con lastInsertId() (el
 * sqlite_sequence no se reinicia) y las fechas son relativas a hoy.
 *
 * Historia: Reformas Guadalquivir SL (Sevilla). Los leads alimentan el
 * pipeline; la oportunidad ganada de María García produjo el presupuesto
 * PRE-…-0001 (reforma integral) que se convirtió en la obra OBR-…-0001 en
 * ejecución; el baño de Ana Martínez (PRE-…-0002 → OBR-…-0002) va desviado
 * en costes; una fachada de comunidad está en planificación con preventa
 * confirmada y un local ya entregado genera postventa y garantías. RRHH,
 * compras y finanzas imputan coste real al libro go_costes para que el
 * motor de presupuestos y las alertas de desviación tengan datos vivos.
 */

// PARTE 1 · núcleo (leads→partes). Guard propio: si ya hay leads, salta a PARTE 2.
$Y    = (int)date('Y');
$rel  = static fn(string $mod): string => date('Y-m-d', strtotime('now ' . $mod));
$relT = static fn(string $mod): string => date('Y-m-d H:i:s', strtotime('now ' . $mod));

if ((int)$pdo->query('SELECT COUNT(*) FROM go_leads')->fetchColumn() === 0) {
try {
    $pdo->beginTransaction();

    // ═══ 1 · Usuarios core + clientes core ═══════════════════════════════════
    // Equipo: 1=admin (ya existe), 2=comercial, 3=jefe de obra.
    $pdo->exec("INSERT OR IGNORE INTO users (id, name, email) VALUES
        (2, 'Lucía Ramos', 'lucia.ramos@reformasguadalquivir.es'),
        (3, 'Antonio Prieto', 'antonio.prieto@reformasguadalquivir.es')");

    // 3 clientes nuevos de construcción (comunidad, particular, promotor).
    $stCli = $pdo->prepare('INSERT INTO clients (name, phone, address, email, nif) VALUES (?,?,?,?,?)');
    $stCli->execute(['Comunidad de Propietarios Edificio Betis 47', '954 337 210', 'C/ Betis 47, 41010 Sevilla', 'administrador@cpbetis47.es', 'H41552031']);
    $cliComunidad = (int)$pdo->lastInsertId();
    $stCli->execute(['Fernando Ortiz Delgado', '655 902 331', 'C/ Asunción 82, 41011 Sevilla', 'fortizdelgado@gmail.com', '28741932K']);
    $cliFernando = (int)$pdo->lastInsertId();
    $stCli->execute(['Promociones Andévalo SL', '954 720 455', 'Av. de Andalucía 120, 41700 Dos Hermanas', 'oficina@promoandevalo.es', 'B91884215']);
    $cliPromotora = (int)$pdo->lastInsertId();

    // ═══ 2 · go_settings: empresa + parámetros ════════════════════════════════
    $stSet = $pdo->prepare('INSERT OR IGNORE INTO go_settings (clave, valor, grupo) VALUES (?,?,?)');
    foreach ([
        ['go_empresa_nombre', 'Reformas Guadalquivir SL', 'empresa'],
        ['go_empresa_cif', 'B91723044', 'empresa'],
        ['go_empresa_direccion', 'C/ Betis 34, 41010 Sevilla', 'empresa'],
        ['go_empresa_telefono', '954 271 890', 'empresa'],
        ['go_empresa_email', 'info@reformasguadalquivir.es', 'empresa'],
        ['go_empresa_logo_url', '', 'empresa'],
        ['go_condiciones_comerciales', "Validez de la oferta: 30 días desde su emisión. Forma de pago: 40% a la firma, 40% por certificaciones de avance y 20% a la entrega. No incluye tasas ni licencias municipales salvo indicación expresa. Cualquier trabajo no recogido en las partidas se presupuestará aparte.", 'empresa'],
        ['go_textos_legales', "Reformas Guadalquivir SL · B91723044 · Inscrita en el Registro Mercantil de Sevilla. Garantías conforme a la Ley 38/1999 de Ordenación de la Edificación: 1 año acabados, 3 años instalaciones, 10 años elementos estructurales. Protección de datos: responsable Reformas Guadalquivir SL; sus datos se tratan para la gestión de la relación comercial y de obra.", 'empresa'],
        ['go_gg_pct_def', '13', 'parametros'],
        ['go_bi_pct_def', '6', 'parametros'],
        ['go_indirectos_pct_def', '3', 'parametros'],
        ['go_umbral_desviacion', '10', 'parametros'],
        ['go_iva_def', '21', 'parametros'],
        ['go_dias_alerta', '30', 'parametros'],
        ['go_chatbot_bienvenida', '¡Hola! Soy el asistente de Reformas Guadalquivir. Puedo informarte del estado de tu presupuesto u obra, de tus facturas y garantías, o recoger una incidencia. ¿En qué te ayudo?', 'ia'],
    ] as $s) { $stSet->execute($s); }

    // ═══ 3 · Categorías de mano de obra (convenio Sevilla) ════════════════════
    // coste_hora_real queda NULL: lo calcula el job desde fichajes/partes.
    $convenio = [
        'oficial_1a'   => ['Oficial 1ª', 24.50],
        'oficial_2a'   => ['Oficial 2ª', 22.10],
        'peon'         => ['Peón', 19.80],
        'electricista' => ['Electricista', 26.00],
        'fontanero'    => ['Fontanero', 25.50],
        'encargado'    => ['Encargado', 29.00],
        'alicatador'   => ['Alicatador', 24.00],
        'pintor'       => ['Pintor', 22.50],
    ];
    $stCat = $pdo->prepare('INSERT OR IGNORE INTO go_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES (?,?,?,NULL)');
    foreach ($convenio as $nombre => [$label, $chora]) { $stCat->execute([$nombre, $label, $chora]); }
    $mo = array_map(static fn(array $c): float => $c[1], $convenio); // nombre => €/h convenio

    // ═══ 4 · Trabajadores + EPIs + PRL + ausencias ════════════════════════════
    $stTrab = $pdo->prepare("INSERT INTO go_trabajadores (nombre, categoria, coste_hora, telefono, email, estado, fecha_alta, es_jefe_obra, user_id) VALUES (?,?,?,?,?,?,?,?,?)");
    $trab = []; // clave corta => ['id'=>..,'ch'=>coste_hora,'nombre'=>..]
    foreach ([
        'antonio'   => ['Antonio Prieto Salas', 'encargado', 29.00, '650 118 402', 'antonio.prieto@reformasguadalquivir.es', 'activo', '-2200 days', 1, 3],
        'manuel'    => ['Manuel Vargas León', 'oficial_1a', 24.90, '655 220 913', 'mvargas@reformasguadalquivir.es', 'activo', '-1800 days', 0, null],
        'jose'      => ['José Romero Cala', 'oficial_1a', 23.80, '628 774 105', 'jromero@reformasguadalquivir.es', 'activo', '-950 days', 0, null],
        'rafael'    => ['Rafael Cortés Millán', 'oficial_2a', 22.60, '611 300 782', 'rcortes@reformasguadalquivir.es', 'baja', '-1400 days', 0, null],
        'daniel'    => ['Daniel Molina Ruiz', 'peon', 19.40, '622 481 990', 'dmolina@reformasguadalquivir.es', 'activo', '-420 days', 0, null],
        'sergio'    => ['Sergio Núñez Ortega', 'electricista', 26.50, '677 902 344', 'snunez@reformasguadalquivir.es', 'activo', '-1100 days', 0, null],
        'francisco' => ['Francisco Gil Barea', 'fontanero', 25.20, '699 615 208', 'fgil@reformasguadalquivir.es', 'activo', '-2600 days', 0, null],
        'andres'    => ['Andrés Cabello Prada', 'pintor', 23.00, '633 570 441', 'acabello@reformasguadalquivir.es', 'activo', '-700 days', 0, null],
    ] as $k => [$nom, $cat, $ch, $tel, $mail, $est, $alta, $jefe, $uid]) {
        $stTrab->execute([$nom, $cat, $ch, $tel, $mail, $est, $rel($alta), $jefe, $uid]);
        $trab[$k] = ['id' => (int)$pdo->lastInsertId(), 'ch' => $ch, 'nombre' => $nom];
    }
    $jefeObraId = $trab['antonio']['id'];

    // EPIs entregados
    $stEpi = $pdo->prepare('INSERT INTO go_epis (trabajador_id, epi, fecha_entrega, notas) VALUES (?,?,?,?)');
    $stEpi->execute([$trab['manuel']['id'], 'Casco + botas de seguridad S3', $rel('-90 days'), 'Renovación anual']);
    $stEpi->execute([$trab['daniel']['id'], 'Guantes anticorte y gafas de protección', $rel('-45 days'), null]);
    $stEpi->execute([$trab['sergio']['id'], 'Guantes dieléctricos clase 0', $rel('-120 days'), 'Verificados antes de entrega']);
    $stEpi->execute([$trab['jose']['id'], 'Arnés anticaídas + línea de vida', $rel('-30 days'), 'Para trabajos en fachada']);
    $stEpi->execute([$trab['andres']['id'], 'Mascarilla FFP2 y mono desechable', $rel('-15 days'), 'Lijado y pintura']);

    // Formaciones PRL: 2 vigentes, 1 caduca en 20 días, 1 caducada
    $stPrl = $pdo->prepare('INSERT INTO go_prl (trabajador_id, formacion, estado, fecha, fecha_caducidad) VALUES (?,?,?,?,?)');
    $stPrl->execute([$trab['antonio']['id'], 'PRL 60h · Nivel básico + recurso preventivo', 'vigente', $rel('-400 days'), $rel('+695 days')]);
    $stPrl->execute([$trab['sergio']['id'], 'PRL 20h · Electricidad', 'vigente', $rel('-200 days'), $rel('+530 days')]);
    $stPrl->execute([$trab['jose']['id'], 'Trabajos en altura', 'vigente', $rel('-710 days'), $rel('+20 days')]);
    $stPrl->execute([$trab['daniel']['id'], 'PRL 20h · Albañilería', 'caducada', $rel('-800 days'), $rel('-70 days')]);

    // Ausencias: vacaciones futuras, baja actual (Rafael, estado baja), permiso pasado
    $stAus = $pdo->prepare('INSERT INTO go_ausencias (trabajador_id, tipo, fecha_inicio, fecha_fin, turno, notas) VALUES (?,?,?,?,?,?)');
    $stAus->execute([$trab['manuel']['id'], 'vacaciones', $rel('+20 days'), $rel('+34 days'), null, 'Vacaciones de verano aprobadas']);
    $stAus->execute([$trab['rafael']['id'], 'baja', $rel('-12 days'), $rel('+18 days'), null, 'Baja por lumbalgia · parte médico semanal']);
    $stAus->execute([$trab['francisco']['id'], 'permiso', $rel('-25 days'), $rel('-24 days'), 'mañana', 'Permiso por mudanza']);

    // ═══ 5 · Proveedores ══════════════════════════════════════════════════════
    $stProv = $pdo->prepare('INSERT INTO go_proveedores (nombre, razon_social, nif, telefono, email, condiciones_pago, puntualidad, calidad, estado) VALUES (?,?,?,?,?,?,?,?,?)');
    $prov = [];
    foreach ([
        'almacenes' => ['Almacenes del Sur Materiales', 'Almacenes del Sur Materiales SL', 'B41220387', '954 510 233', 'pedidos@almacenesdelsur.es', '30 días fecha factura', 4, 4, 'activo'],
        'ceramicas' => ['Cerámicas Triana', 'Cerámicas Triana SA', 'A41077902', '954 332 811', 'ventas@ceramicastriana.es', 'Pago a entrega', 5, 5, 'activo'],
        'vega'      => ['Instalaciones Vega SL', 'Instalaciones Vega SL', 'B90455311', '955 802 470', 'oficina@instalacionesvega.es', '60 días fecha factura', 3, 4, 'activo'],
        'maderas'   => ['Maderas Aljarafe', 'Maderas y Tableros del Aljarafe SL', 'B41609218', '954 760 122', 'comercial@maderasaljarafe.es', '30 días fecha factura', 2, 3, 'inactivo'],
        'aridos'    => ['Áridos y Hormigones Guadaíra', 'Áridos y Hormigones Guadaíra SL', 'B91300556', '955 613 908', 'planta@aridosguadaira.es', '15 días fecha factura', 3, 2, 'activo'],
    ] as $k => $row) { $stProv->execute($row); $prov[$k] = (int)$pdo->lastInsertId(); }

    // ═══ 6 · Materiales + tarifas por proveedor + historial de precios ════════
    $stMat = $pdo->prepare('INSERT INTO go_materiales (codigo, nombre, categoria, unidad) VALUES (?,?,?,?)');
    $mat = []; // 'MAT-001' => id
    foreach ([
        ['MAT-001', 'Cemento gris CEM II/B-L 32,5N saco 25 kg', 'albanileria', 'saco'],
        ['MAT-002', 'Arena de río lavada 0/4', 'albanileria', 'm3'],
        ['MAT-003', 'Ladrillo cerámico hueco doble 24x11,5x7', 'albanileria', 'ud'],
        ['MAT-004', 'Yeso de proyección YG saco 20 kg', 'albanileria', 'saco'],
        ['MAT-005', 'Azulejo porcelánico rectificado 60x60', 'revestimientos', 'm2'],
        ['MAT-006', 'Gres antideslizante C3 45x45', 'revestimientos', 'm2'],
        ['MAT-007', 'Plato de ducha de resina 120x80', 'fontaneria', 'ud'],
        ['MAT-008', 'Grifería termostática de ducha cromada', 'fontaneria', 'ud'],
        ['MAT-009', 'Inodoro compacto salida dual', 'fontaneria', 'ud'],
        ['MAT-010', 'Tubería PEX 16 mm con vaina', 'fontaneria', 'ml'],
        ['MAT-011', 'Cable H07V-K 2,5 mm² (rollo 100 m)', 'electricidad', 'ud'],
        ['MAT-012', 'Mecanismo interruptor/enchufe gama media', 'electricidad', 'ud'],
        ['MAT-013', 'Cuadro eléctrico vivienda 24 módulos + protecciones', 'electricidad', 'ud'],
        ['MAT-014', 'Tarima flotante laminada AC5 roble', 'carpinteria', 'm2'],
        ['MAT-015', 'Puerta de paso lacada blanca con premarco', 'carpinteria', 'ud'],
        ['MAT-016', 'Pintura plástica mate blanca 15 L', 'pintura', 'ud'],
        ['MAT-017', 'Panel aislante XPS 40 mm', 'aislamiento', 'm2'],
        ['MAT-018', 'Hormigón HA-25/B/20/IIa en camión', 'estructura', 'm3'],
    ] as $m) { $stMat->execute($m); $mat[$m[0]] = (int)$pdo->lastInsertId(); }

    // Tarifas material×proveedor (2-3 por material clave, uno preferido,
    // fechas de actualización escalonadas entre -5 y -120 días).
    $stTar = $pdo->prepare('INSERT INTO go_tarifas (material_id, proveedor_id, precio, unidad, preferido, fecha_actualizacion) VALUES (?,?,?,?,?,?)');
    $tarifa = []; // 'MAT-001|almacenes' => id
    foreach ([
        // Cemento: subida reciente >5% en Áridos (5.80 → 6.30 hace 5 días)
        ['MAT-001', 'almacenes', 5.95, 'saco', 1, '-20 days'],
        ['MAT-001', 'aridos', 6.30, 'saco', 0, '-5 days'],
        ['MAT-002', 'aridos', 28.40, 'm3', 1, '-35 days'],
        ['MAT-002', 'almacenes', 30.10, 'm3', 0, '-90 days'],
        ['MAT-003', 'almacenes', 0.42, 'ud', 1, '-60 days'],
        ['MAT-003', 'aridos', 0.45, 'ud', 0, '-110 days'],
        ['MAT-004', 'almacenes', 4.15, 'saco', 1, '-75 days'],
        ['MAT-005', 'ceramicas', 22.50, 'm2', 1, '-8 days'],
        ['MAT-005', 'almacenes', 24.80, 'm2', 0, '-95 days'],
        ['MAT-006', 'ceramicas', 19.80, 'm2', 1, '-12 days'],
        ['MAT-006', 'almacenes', 21.30, 'm2', 0, '-100 days'],
        ['MAT-007', 'ceramicas', 420.00, 'ud', 1, '-30 days'],
        ['MAT-007', 'vega', 445.00, 'ud', 0, '-70 days'],
        ['MAT-008', 'vega', 195.00, 'ud', 1, '-40 days'],
        ['MAT-009', 'ceramicas', 385.00, 'ud', 1, '-55 days'],
        ['MAT-010', 'vega', 1.85, 'ml', 1, '-25 days'],
        ['MAT-011', 'vega', 58.00, 'ud', 1, '-45 days'],
        ['MAT-012', 'vega', 12.40, 'ud', 1, '-45 days'],
        ['MAT-013', 'vega', 310.00, 'ud', 1, '-80 days'],
        ['MAT-014', 'maderas', 24.90, 'm2', 1, '-120 days'],
        ['MAT-014', 'almacenes', 26.75, 'm2', 0, '-50 days'],
        ['MAT-015', 'maderas', 168.00, 'ud', 1, '-115 days'],
        ['MAT-016', 'almacenes', 42.50, 'ud', 1, '-15 days'],
        ['MAT-017', 'almacenes', 9.60, 'm2', 1, '-65 days'],
        ['MAT-018', 'aridos', 118.00, 'm3', 1, '-10 days'],
    ] as [$code, $pk, $precio, $ud, $pref, $ago]) {
        $stTar->execute([$mat[$code], $prov[$pk], $precio, $ud, $pref, $rel($ago)]);
        $tarifa[$code . '|' . $pk] = (int)$pdo->lastInsertId();
    }

    // Historial de variaciones (la del cemento de Áridos es +8,6% hace 5 días)
    $stTh = $pdo->prepare('INSERT INTO go_tarifa_historial (tarifa_id, precio_anterior, precio_nuevo, fecha) VALUES (?,?,?,?)');
    $stTh->execute([$tarifa['MAT-001|aridos'], 5.80, 6.30, $rel('-5 days')]);
    $stTh->execute([$tarifa['MAT-001|almacenes'], 5.75, 5.95, $rel('-20 days')]);
    $stTh->execute([$tarifa['MAT-005|ceramicas'], 21.90, 22.50, $rel('-8 days')]);
    $stTh->execute([$tarifa['MAT-018|aridos'], 112.50, 118.00, $rel('-10 days')]);
    $stTh->execute([$tarifa['MAT-014|maderas'], 25.60, 24.90, $rel('-120 days')]);
    $stTh->execute([$tarifa['MAT-016|almacenes'], 41.20, 42.50, $rel('-15 days')]);

    // ═══ 7 · Catálogo propio + banco de precios externo ═══════════════════════
    $stCatalogo = $pdo->prepare('INSERT INTO go_catalogo (codigo, descripcion, unidad, precio, categoria) VALUES (?,?,?,?,?)');
    foreach ([
        ['CAT-001', 'Demolición de tabiquería interior con retirada de escombros', 'm2', 11.50, 'albanileria'],
        ['CAT-002', 'Levantado de solado y rodapié existente', 'm2', 8.20, 'albanileria'],
        ['CAT-003', 'Tabique de ladrillo hueco doble recibido con mortero', 'm2', 28.40, 'albanileria'],
        ['CAT-004', 'Guarnecido y enlucido de yeso a buena vista', 'm2', 8.50, 'albanileria'],
        ['CAT-005', 'Alicatado con azulejo porcelánico 60x60 recibido con cemento cola', 'm2', 43.00, 'revestimientos'],
        ['CAT-006', 'Solado de gres antideslizante 45x45', 'm2', 42.80, 'revestimientos'],
        ['CAT-007', 'Falso techo continuo de placa de yeso laminado', 'm2', 21.50, 'albanileria'],
        ['CAT-008', 'Instalación de plato de ducha de resina con desagüe', 'ud', 530.00, 'fontaneria'],
        ['CAT-009', 'Punto de luz/enchufe con mecanismo gama media', 'ud', 29.50, 'electricidad'],
        ['CAT-010', 'Colocación de puerta de paso lacada con premarco', 'ud', 222.00, 'carpinteria'],
        ['CAT-011', 'Solado de tarima flotante AC5 sobre lámina acústica', 'm2', 36.00, 'carpinteria'],
        ['CAT-012', 'Pintura plástica lisa en paramentos, dos manos', 'm2', 6.40, 'pintura'],
    ] as $c) { $stCatalogo->execute($c); }

    $stPrecio = $pdo->prepare('INSERT INTO go_precios (codigo, descripcion, unidad, precio_base, fuente) VALUES (?,?,?,?,?)');
    foreach ([
        ['E02AM010', 'Demolición de tabique de ladrillo hueco sencillo', 'm2', 10.85, 'bc3'],
        ['E07LTH040', 'Fábrica de ladrillo hueco doble 24x11,5x7', 'm2', 27.90, 'bc3'],
        ['E08PFM010', 'Guarnecido maestreado y enlucido de yeso', 'm2', 9.10, 'bc3'],
        ['E11EXG030', 'Solado de gres porcelánico 60x60', 'm2', 44.60, 'bc3'],
        ['E12AC060', 'Alicatado azulejo cerámico 20x20', 'm2', 31.20, 'bc3'],
        ['E17MSC020', 'Circuito eléctrico monofásico 2,5 mm²', 'ml', 7.45, 'bc3'],
        ['P01CC020', 'Cemento CEM II/B-L 32,5 N granel', 't', 108.30, 'preoc'],
        ['P18GW120', 'Grifería termostática baño/ducha', 'ud', 187.50, 'preoc'],
        ['E20TPX010', 'Tubería PEX 16 mm empotrada', 'ml', 6.80, 'preoc'],
        ['E27EPA020', 'Pintura plástica lisa mate dos manos', 'm2', 5.95, 'preoc'],
        ['E13EPL010', 'Puerta de paso lisa lacada blanca', 'ud', 214.00, 'preoc'],
        ['E10ATX040', 'Aislamiento térmico XPS 40 mm en trasdosado', 'm2', 14.20, 'preoc'],
    ] as $p) { $stPrecio->execute($p); }

    // ═══ 8 · Plantillas de presupuesto ════════════════════════════════════════
    $stPlt = $pdo->prepare('INSERT INTO go_plantillas (nombre, tipo_obra, gg_pct, bi_pct, indirectos_pct) VALUES (?,?,?,?,?)');
    $stPlt->execute(['Reforma integral vivienda', 'reforma_integral', 13, 6, 3]);
    $pltIntegral = (int)$pdo->lastInsertId();
    $stPlt->execute(['Baño completo', 'bano', 13, 6, 3]);
    $pltBano = (int)$pdo->lastInsertId();

    $stPltPar = $pdo->prepare('INSERT INTO go_plantilla_partidas (plantilla_id, capitulo, codigo, descripcion, unidad, cantidad_ref, categoria_mo, horas_mo, material_id, orden) VALUES (?,?,?,?,?,?,?,?,?,?)');
    foreach ([
        [$pltIntegral, 'Demoliciones', 'CAT-001', 'Demolición de tabiquería interior con retirada de escombros', 'm2', 40, 'peon', 0.55, null, 10],
        [$pltIntegral, 'Demoliciones', 'CAT-002', 'Levantado de solado y rodapié existente', 'm2', 80, 'peon', 0.40, null, 20],
        [$pltIntegral, 'Albañilería', 'CAT-003', 'Tabique de ladrillo hueco doble recibido con mortero', 'm2', 50, 'oficial_1a', 0.75, $mat['MAT-003'], 30],
        [$pltIntegral, 'Albañilería', 'CAT-004', 'Guarnecido y enlucido de yeso a buena vista', 'm2', 200, 'oficial_2a', 0.28, $mat['MAT-004'], 40],
        [$pltIntegral, 'Fontanería', '', 'Renovación completa de red de fontanería en PEX', 'pa', 1, 'fontanero', 40.0, $mat['MAT-010'], 50],
        [$pltIntegral, 'Electricidad', '', 'Renovación de instalación eléctrica con cuadro nuevo', 'pa', 1, 'electricista', 52.0, $mat['MAT-011'], 60],
        [$pltIntegral, 'Carpintería', 'CAT-010', 'Colocación de puerta de paso lacada con premarco', 'ud', 7, 'oficial_1a', 2.2, $mat['MAT-015'], 70],
        [$pltIntegral, 'Carpintería', 'CAT-011', 'Solado de tarima flotante AC5 sobre lámina acústica', 'm2', 75, 'oficial_1a', 0.45, $mat['MAT-014'], 80],
        [$pltIntegral, 'Pintura', 'CAT-012', 'Pintura plástica lisa en paramentos, dos manos', 'm2', 300, 'pintor', 0.22, $mat['MAT-016'], 90],
        [$pltBano, 'Demoliciones', 'CAT-001', 'Demolición de alicatado, solado y aparatos sanitarios', 'm2', 30, 'peon', 0.60, null, 10],
        [$pltBano, 'Albañilería', 'CAT-005', 'Alicatado con azulejo porcelánico 60x60', 'm2', 32, 'alicatador', 0.85, $mat['MAT-005'], 20],
        [$pltBano, 'Albañilería', 'CAT-006', 'Solado de gres antideslizante 45x45', 'm2', 6, 'alicatador', 0.95, $mat['MAT-006'], 30],
        [$pltBano, 'Fontanería', 'CAT-008', 'Instalación de plato de ducha de resina con desagüe', 'ud', 1, 'fontanero', 4.0, $mat['MAT-007'], 40],
        [$pltBano, 'Fontanería', '', 'Sustitución de inodoro y lavabo con mueble', 'ud', 1, 'fontanero', 4.0, $mat['MAT-009'], 50],
        [$pltBano, 'Electricidad', 'CAT-009', 'Renovación de puntos eléctricos del baño', 'ud', 6, 'electricista', 0.7, $mat['MAT-012'], 60],
        [$pltBano, 'Pintura', 'CAT-012', 'Pintura antimoho en techo y paramentos', 'm2', 16, 'pintor', 0.25, $mat['MAT-016'], 70],
    ] as $pp) { $stPltPar->execute($pp); }

    // ═══ 9 · Leads (el embudo comercial) ══════════════════════════════════════
    $stLead = $pdo->prepare("INSERT INTO go_leads (nombre, empresa, telefono, email, canal, tipo_proyecto, zona, presupuesto_estimado, clasificacion, score, prob_cierre, estado, motivo_descarte, agente_id, client_id, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $lead = [];
    foreach ([
        // clave => [nombre, empresa, tel, email, canal, tipo, zona, €, clasif, score, prob, estado, motivo, agente, client_id, creado]
        'maria'     => ['María García', null, '612 345 678', 'maria@example.com', 'referido', 'reforma_integral', 'Sevilla capital', 40000, 'caliente', 84, 75, 'cualificado', null, 2, 1, '-100 days'],
        'ana'       => ['Ana Martínez', null, '634 123 456', 'ana@example.com', 'web', 'bano', 'Nervión', 9500, 'templado', 62, 55, 'cualificado', null, 1, 3, '-55 days'],
        'fernando'  => ['Fernando Ortiz Delgado', null, '655 902 331', 'fortizdelgado@gmail.com', 'idealista', 'cocina', 'Los Remedios', 10000, 'templado', 58, 50, 'cualificado', null, 2, $cliFernando, '-40 days'],
        'promotora' => ['Rocío Andévalo', 'Promociones Andévalo SL', '954 720 455', 'oficina@promoandevalo.es', 'linkedin', 'obra_nueva', 'Dos Hermanas', 280000, 'caliente', 85, 60, 'cualificado', null, 1, $cliPromotora, '-30 days'],
        'alacena'   => ['Pepe Roldán', 'Bar La Alacena', '955 118 402', 'barlaalacena@gmail.com', 'manual', 'local', 'Alameda', 30000, 'templado', 55, 20, 'contactado', null, 1, null, '-45 days'],
        'comunidad' => ['Admón. Fincas Solís', 'CP Edificio Betis 47', '954 337 210', 'administrador@cpbetis47.es', 'referido', 'fachada', 'Triana', 60000, 'caliente', 78, 70, 'cualificado', null, 1, $cliComunidad, '-28 days'],
        'carmen'    => ['Carmen Delgado', null, '699 240 118', 'carmen.delgado@hotmail.com', 'web', 'bano', 'Triana', 4800, 'frio', 28, 15, 'nuevo', null, 2, null, '-4 days'],
        'javier'    => ['Javier Muñoz', null, '677 315 909', 'javiermz81@gmail.com', 'fotocasa', 'reforma_integral', 'Nervión', 36000, 'templado', 52, 35, 'contactado', null, 2, null, '-9 days'],
        'lucia'     => ['Lucía Herrera', null, '622 908 514', 'luciaherrera@outlook.es', 'instagram', 'otro', 'Sevilla Este', 5500, 'frio', 20, 10, 'nuevo', null, 1, null, '-2 days'],
        'angel'     => ['Ángel Rico', null, '611 402 773', 'angelrico@gmail.com', 'google_ads', 'rehabilitacion', 'Bellavista', 24000, 'frio', 35, 0, 'descartado', 'Pospone la obra a 2027; solo quería una orientación de precio', 2, null, '-22 days'],
    ] as $k => $L) {
        $stLead->execute([$L[0], $L[1], $L[2], $L[3], $L[4], $L[5], $L[6], $L[7], $L[8], $L[9], $L[10], $L[11], $L[12], $L[13], $L[14], $relT($L[15]), $relT($L[15])]);
        $lead[$k] = (int)$pdo->lastInsertId();
    }

    // Interacciones de 5 leads (timeline 360)
    $stInt = $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, fecha, sentimiento, user_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $stInt->execute(['lead', $lead['maria'], 1, 'visita', 'Visita técnica al piso de C/ Asunción', 'Medición completa. Quiere abrir la cocina al salón y renovar los dos baños.', null, 'positivo', 2, $relT('-92 days')]);
    $stInt->execute(['lead', $lead['fernando'], $cliFernando, 'llamada', 'Llamada de seguimiento: dudas sobre la encimera', 'Compara porcelánico con cuarzo. Se le envía comparativa de precios.', null, 'neutral', 2, $relT('-6 days')]);
    $stInt->execute(['lead', $lead['promotora'], $cliPromotora, 'reunion', 'Reunión en oficina: dossier de obra nueva', 'Presentado dossier de 2 adosados. Piden desglose por capítulos y plazos.', null, 'positivo', 1, $relT('-18 days')]);
    $stInt->execute(['lead', $lead['alacena'], null, 'email', 'Envío de propuesta de adecuación del local', 'Remitida estimación inicial y condiciones. Pendiente de respuesta del gerente.', null, 'neutral', 1, $relT('-20 days')]);
    $stInt->execute(['lead', $lead['carmen'], null, 'llamada', 'Primera toma de contacto', 'Quiere cambiar bañera por ducha. Se agenda visita para la semana próxima.', $rel('+6 days'), 'positivo', 2, $relT('-3 days')]);

    // ═══ 10 · Oportunidades + preventas ═══════════════════════════════════════
    $stOpp = $pdo->prepare("INSERT INTO go_oportunidades (lead_id, client_id, nombre, tipo_obra, importe_estimado, etapa, etapa_desde, estado, motivo_perdida, prob_cierre, agente_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $opp = [];
    foreach ([
        'ganada'    => [$lead['maria'], 1, 'Reforma integral vivienda C/ Asunción', 'reforma_integral', 46200, 'firma', '-34 days', 'ganada', null, 100, 2, '-95 days'],
        'cocina'    => [$lead['fernando'], $cliFernando, 'Reforma de cocina Los Remedios', 'cocina', 9000, 'negociacion', '-25 days', 'abierta', null, 55, 2, '-38 days'],
        'obranueva' => [$lead['promotora'], $cliPromotora, 'Promoción 2 adosados Andévalo', 'obra_nueva', 290000, 'presupuesto', '-8 days', 'abierta', null, 60, 1, '-28 days'],
        'perdida'   => [$lead['alacena'], null, 'Adecuación local Bar La Alacena', 'local', 27500, 'visita', '-15 days', 'perdida', 'precio', 0, 1, '-42 days'],
        'fachada'   => [$lead['comunidad'], $cliComunidad, 'Rehabilitación fachada Edificio Betis 47', 'fachada', 58000, 'firma', '-7 days', 'abierta', null, 90, 1, '-26 days'],
        'javier'    => [$lead['javier'], null, 'Reforma integral piso Nervión', 'reforma_integral', 36000, 'contacto', '-3 days', 'abierta', null, 25, 2, '-8 days'],
    ] as $k => $O) {
        $stOpp->execute([$O[0], $O[1], $O[2], $O[3], $O[4], $O[5], $relT($O[6]), $O[7], $O[8], $O[9], $O[10], $relT($O[11])]);
        $opp[$k] = (int)$pdo->lastInsertId();
    }

    $stPrev = $pdo->prepare("INSERT INTO go_preventas (oportunidad_id, client_id, condiciones, importe_senal, forma_pago, estado, fecha, contrato_generado) VALUES (?,?,?,?,?,?,?,?)");
    $stPrev->execute([$opp['cocina'], $cliFernando, 'Reserva de agenda para octubre; pendiente de confirmar acabados y encimera.', 3000, 'transferencia', 'pendiente', $rel('-1 days'), 0]);
    $stPrev->execute([$opp['fachada'], $cliComunidad, 'Señal aprobada en junta extraordinaria. Inicio previsto en 3 semanas con andamio homologado.', 8500, 'transferencia', 'confirmada', $rel('-6 days'), 1]);

    // ═══ 11 · Presupuestos con capítulos y partidas ═══════════════════════════
    // Cada partida: precio_mano_obra = horas_mo × convenio de su categoría;
    // precio_unitario = material + mano de obra; importe = cantidad × unitario.
    // El PEM se acumula partida a partida y el PEC = PEM × (1+GG+BI+IND)/100.
    $stPre = $pdo->prepare("INSERT INTO go_presupuestos (numero, client_id, oportunidad_id, tipo_obra, origen, plantilla_id, pem, gg_pct, bi_pct, indirectos_pct, margen_pct, pec, valido_hasta, estado, version, resumen_ia, notas, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,0,?,?,?,0,0,?,?,?,?,?,?,?,?)");
    $stCap = $pdo->prepare('INSERT INTO go_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)');
    $stPar = $pdo->prepare("INSERT INTO go_presupuesto_partidas (presupuesto_id, capitulo_id, codigo, descripcion, unidad, cantidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe, material_id, proveedor_id, categoria_mo, horas_mo, rendimiento, fuente_precio, orden) VALUES (?,?,?,?,?,?,?,?,0,?,?,?,?,?,?,?,?,?)");

    /**
     * Inserta presupuesto + capítulos + partidas y devuelve [id, pem, pec].
     * $caps = ['Nombre capítulo' => [[codigo, desc, ud, cant, mat€, catMO|null, horasMO, matKey|null, provKey|null, fuente], ...]]
     */
    $mkPresupuesto = function (array $cab, array $caps) use ($pdo, $stPre, $stCap, $stPar, $mo, $mat, $prov): array {
        [$numero, $clientId, $oppId, $tipo, $origen, $plantillaId, $validoHasta, $estado, $version, $resumen, $notas, $creado] = $cab;
        $stPre->execute([$numero, $clientId, $oppId, $tipo, $origen, $plantillaId, 13, 6, 3, $validoHasta, $estado, $version, $resumen, $notas, 1, $creado, $creado]);
        $preId = (int)$pdo->lastInsertId();
        $pem = 0.0; $capOrden = 0;
        foreach ($caps as $capNombre => $partidas) {
            $capOrden += 10;
            $stCap->execute([$preId, sprintf('%02d', $capOrden / 10), $capNombre, $capOrden]);
            $capId = (int)$pdo->lastInsertId();
            $parOrden = 0;
            foreach ($partidas as [$cod, $desc, $ud, $cant, $pMat, $catMo, $horas, $matKey, $provKey, $fuente]) {
                $parOrden += 10;
                $pMo   = $catMo !== null ? round($horas * $mo[$catMo], 2) : 0.0;
                $pUnit = round($pMat + $pMo, 2);
                $imp   = round($cant * $pUnit, 2);
                $pem   = round($pem + $imp, 2);
                $rend  = $catMo !== null ? str_replace('.', ',', (string)$horas) . ' h/' . $ud : null;
                $stPar->execute([$preId, $capId, $cod, $desc, $ud, $cant, $pMat, $pMo, $pUnit, $imp,
                    $matKey !== null ? $mat[$matKey] : null, $provKey !== null ? $prov[$provKey] : null,
                    $catMo, $horas, $rend, $fuente, $parOrden]);
            }
        }
        $pec = round($pem * 1.22, 2); // GG 13 + BI 6 + indirectos 3 → ×1,22 exacto
        $pdo->prepare('UPDATE go_presupuestos SET pem = ?, pec = ? WHERE id = ?')->execute([$pem, $pec, $preId]);
        return [$preId, $pem, $pec];
    };

    // PRE-…-0001 · Reforma integral C/ Asunción (aceptado → OBR-0001). PEM ~38.000
    [$pre1, $pem1, $pec1] = $mkPresupuesto(
        ["PRE-$Y-0001", 1, $opp['ganada'], 'reforma_integral', 'plantilla', $pltIntegral, $rel('-65 days'), 'aceptado', 1,
         'Reforma integral de vivienda de 90 m² con redistribución de tabiquería, renovación completa de instalaciones, dos baños y cocina; el capítulo de mayor peso es albañilería seguido de carpintería.',
         'Cliente quiere mudarse antes de fin de año. Acceso por escalera, sin ascensor de obra.', $relT('-80 days')],
        [
            'Demoliciones' => [
                ['CAT-001', 'Demolición de tabiquería interior con retirada de escombros', 'm2', 48, 0.00, 'peon', 0.55, null, null, 'catalogo'],
                ['CAT-002', 'Levantado de solado y rodapié existente', 'm2', 90, 0.00, 'peon', 0.40, null, null, 'catalogo'],
                ['', 'Contenedor de escombros y transporte a vertedero autorizado', 'ud', 4, 95.00, 'peon', 1.50, null, null, 'manual'],
            ],
            'Albañilería' => [
                ['CAT-003', 'Tabique de ladrillo hueco doble recibido con mortero', 'm2', 56, 9.80, 'oficial_1a', 0.75, 'MAT-003', 'almacenes', 'proveedor'],
                ['CAT-004', 'Guarnecido y enlucido de yeso a buena vista', 'm2', 210, 2.10, 'oficial_2a', 0.28, 'MAT-004', 'almacenes', 'proveedor'],
                ['', 'Recrecido y nivelación con mortero autonivelante', 'm2', 90, 4.20, 'oficial_2a', 0.30, 'MAT-001', 'almacenes', 'proveedor'],
                ['CAT-007', 'Falso techo continuo de placa de yeso laminado', 'm2', 65, 8.90, 'oficial_1a', 0.50, null, null, 'catalogo'],
                ['CAT-005', 'Alicatado porcelánico 60x60 en baños y cocina', 'm2', 64, 22.50, 'alicatador', 0.85, 'MAT-005', 'ceramicas', 'proveedor'],
                ['CAT-011', 'Solado de tarima flotante AC5 sobre lámina acústica', 'm2', 78, 24.90, 'oficial_1a', 0.45, 'MAT-014', 'maderas', 'proveedor'],
                ['', 'Ayudas de albañilería a instalaciones (rozas, pasos y remates)', 'pa', 1, 120.00, 'peon', 60.00, null, null, 'manual'],
            ],
            'Fontanería' => [
                ['', 'Renovación completa de red de agua y desagües en PEX', 'pa', 1, 1450.00, 'fontanero', 40.00, 'MAT-010', 'vega', 'proveedor'],
                ['CAT-008', 'Plato de ducha de resina 120x80 con desagüe y grifería', 'ud', 2, 420.00, 'fontanero', 4.50, 'MAT-007', 'ceramicas', 'proveedor'],
                ['', 'Sanitarios: inodoro compacto y lavabo con mueble, instalados', 'ud', 2, 385.00, 'fontanero', 3.00, 'MAT-009', 'ceramicas', 'proveedor'],
            ],
            'Electricidad' => [
                ['', 'Renovación de instalación eléctrica completa de la vivienda', 'pa', 1, 1680.00, 'electricista', 52.00, 'MAT-011', 'vega', 'proveedor'],
                ['', 'Cuadro eléctrico 24 módulos con protecciones', 'ud', 1, 310.00, 'electricista', 6.00, 'MAT-013', 'vega', 'proveedor'],
                ['CAT-009', 'Puntos de luz y mecanismos gama media', 'ud', 38, 12.40, 'electricista', 0.65, 'MAT-012', 'vega', 'proveedor'],
                ['', 'Instalación de aire acondicionado por conductos', 'pa', 1, 2450.00, 'electricista', 24.00, null, null, 'manual'],
            ],
            'Carpintería' => [
                ['CAT-010', 'Puerta de paso lacada blanca con premarco, colocada', 'ud', 7, 168.00, 'oficial_1a', 2.20, 'MAT-015', 'maderas', 'proveedor'],
                ['', 'Frente de armario de puertas correderas lacadas', 'ud', 3, 385.00, 'oficial_1a', 3.50, null, null, 'historial'],
                ['', 'Mobiliario de cocina montado con encimera compacta', 'ml', 6.5, 480.00, 'oficial_1a', 4.00, null, null, 'historial'],
                ['', 'Ventana PVC oscilobatiente con vidrio bajo emisivo', 'ud', 6, 340.00, 'oficial_1a', 2.50, null, null, 'banco'],
            ],
            'Pintura' => [
                ['CAT-012', 'Pintura plástica lisa en paredes y techos, dos manos', 'm2', 320, 1.35, 'pintor', 0.22, 'MAT-016', 'almacenes', 'proveedor'],
                ['', 'Esmalte al agua en cercos y radiadores', 'pa', 1, 60.00, 'pintor', 12.00, null, null, 'manual'],
            ],
        ]
    );

    // PRE-…-0002 · Baño principal Ana Martínez (aceptado → OBR-0002). PEM ~8.200
    [$pre2, $pem2, $pec2] = $mkPresupuesto(
        ["PRE-$Y-0002", 3, null, 'bano', 'plantilla', $pltBano, $rel('-25 days'), 'aceptado', 1,
         'Baño completo de 6,5 m² con ducha de obra, suelo radiante eléctrico y renovación total de instalaciones; el grueso del coste está en fontanería y aparatos.',
         'Vivienda habitada durante la obra: proteger pasillo y ascensor.', $relT('-45 days')],
        [
            'Demoliciones' => [
                ['CAT-001', 'Demolición de alicatado, solado y aparatos sanitarios', 'm2', 32, 0.00, 'peon', 0.60, null, null, 'catalogo'],
                ['', 'Contenedor de escombros y tasas de vertido', 'ud', 1, 95.00, 'peon', 2.00, null, null, 'manual'],
            ],
            'Albañilería' => [
                ['CAT-005', 'Alicatado con azulejo porcelánico 60x60', 'm2', 34, 22.50, 'alicatador', 0.85, 'MAT-005', 'ceramicas', 'proveedor'],
                ['CAT-006', 'Solado de gres antideslizante 45x45', 'm2', 6.5, 19.80, 'alicatador', 0.95, 'MAT-006', 'ceramicas', 'proveedor'],
                ['CAT-007', 'Falso techo de placa hidrófuga con foseado de luz', 'm2', 6.5, 11.20, 'oficial_1a', 0.60, null, null, 'catalogo'],
                ['', 'Impermeabilización de zona de ducha con lámina líquida', 'm2', 8, 22.40, 'oficial_1a', 0.80, null, null, 'banco'],
                ['', 'Rozas y recibido de instalaciones', 'pa', 1, 40.00, 'oficial_2a', 16.00, null, null, 'manual'],
            ],
            'Fontanería' => [
                ['', 'Renovación de red de agua y desagües del baño en PEX', 'pa', 1, 380.00, 'fontanero', 16.00, 'MAT-010', 'vega', 'proveedor'],
                ['CAT-008', 'Plato de ducha de resina 120x80 con desagüe', 'ud', 1, 420.00, 'fontanero', 4.00, 'MAT-007', 'ceramicas', 'proveedor'],
                ['', 'Mampara fija de vidrio templado 8 mm', 'ud', 1, 480.00, 'oficial_1a', 2.00, null, null, 'historial'],
                ['', 'Grifería termostática de ducha', 'ud', 1, 195.00, 'fontanero', 1.50, 'MAT-008', 'vega', 'proveedor'],
                ['', 'Inodoro compacto y lavabo con mueble suspendido', 'ud', 1, 520.00, 'fontanero', 4.00, 'MAT-009', 'ceramicas', 'proveedor'],
            ],
            'Electricidad' => [
                ['CAT-009', 'Renovación de puntos eléctricos del baño', 'ud', 6, 14.50, 'electricista', 0.70, 'MAT-012', 'vega', 'proveedor'],
                ['', 'Suelo radiante eléctrico bajo solado', 'm2', 6.5, 68.00, 'electricista', 1.20, null, null, 'banco'],
                ['', 'Toallero radiador eléctrico instalado', 'ud', 1, 185.00, 'electricista', 1.50, null, null, 'historial'],
                ['', 'Extractor de ventilación forzada temporizado', 'ud', 1, 95.00, 'electricista', 2.00, null, null, 'historial'],
            ],
            'Carpintería' => [
                ['', 'Puerta corredera empotrada con casoneto', 'ud', 1, 340.00, 'oficial_1a', 4.00, null, null, 'historial'],
            ],
            'Pintura' => [
                ['CAT-012', 'Pintura antimoho en techo y paramentos', 'm2', 18, 1.60, 'pintor', 0.25, 'MAT-016', 'almacenes', 'proveedor'],
            ],
        ]
    );

    // PRE-…-0003 · Cocina Fernando Ortiz (enviado, válido +10 días)
    [$pre3, $pem3, $pec3] = $mkPresupuesto(
        ["PRE-$Y-0003", $cliFernando, $opp['cocina'], 'cocina', 'manual', null, $rel('+10 days'), 'enviado', 1,
         'Reforma de cocina de 12 m²: nueva distribución en L, mobiliario con encimera compacta y renovación de tomas de agua y línea eléctrica de inducción.',
         'Pendiente de elegir acabado de encimera (porcelánico vs cuarzo).', $relT('-24 days')],
        [
            'Demoliciones' => [
                ['', 'Desmontaje de mobiliario y demolición de alicatado existente', 'pa', 1, 120.00, 'peon', 20.00, null, null, 'manual'],
            ],
            'Albañilería' => [
                ['CAT-005', 'Alicatado porcelánico 60x60 en frente de cocina', 'm2', 18, 22.50, 'alicatador', 0.85, 'MAT-005', 'ceramicas', 'proveedor'],
                ['CAT-006', 'Solado de gres antideslizante 45x45', 'm2', 14, 19.80, 'alicatador', 0.95, 'MAT-006', 'ceramicas', 'proveedor'],
            ],
            'Fontanería' => [
                ['', 'Redistribución de tomas de agua y desagüe de fregadero', 'pa', 1, 260.00, 'fontanero', 10.00, 'MAT-010', 'vega', 'proveedor'],
            ],
            'Electricidad' => [
                ['', 'Línea de inducción/horno y nuevos puntos de trabajo', 'pa', 1, 340.00, 'electricista', 12.00, 'MAT-011', 'vega', 'proveedor'],
            ],
            'Carpintería' => [
                ['', 'Mobiliario de cocina en L con encimera compacta, montado', 'ml', 5.4, 640.00, 'oficial_1a', 4.50, null, null, 'historial'],
            ],
            'Pintura' => [
                ['CAT-012', 'Pintura plástica en techo y paramentos libres', 'm2', 40, 1.35, 'pintor', 0.22, 'MAT-016', 'almacenes', 'proveedor'],
            ],
        ]
    );

    // PRE-…-0004 · Obra nueva Promociones Andévalo (borrador, PEM ~240.000)
    [$pre4, $pem4, $pec4] = $mkPresupuesto(
        ["PRE-$Y-0004", $cliPromotora, $opp['obranueva'], 'obra_nueva', 'manual', null, $rel('+30 days'), 'borrador', 1,
         'Obra nueva de 2 adosados de 135 m² por unidad: estructura de hormigón, cerramientos, cubierta invertida e instalaciones completas; los capítulos de estructura y cerramientos concentran más de la mitad del PEM.',
         'Borrador para revisión interna antes de enviar a la promotora.', $relT('-10 days')],
        [
            'Movimiento de tierras y cimentación' => [
                ['', 'Excavación y movimiento de tierras con medios mecánicos', 'm3', 420, 8.40, 'peon', 0.15, null, null, 'manual'],
                ['', 'Losa de cimentación de hormigón HA-25 armado', 'm3', 95, 118.00, 'oficial_1a', 1.40, 'MAT-018', 'aridos', 'proveedor'],
            ],
            'Estructura y cerramientos' => [
                ['', 'Estructura de hormigón armado (pilares y forjados)', 'm2', 560, 62.00, 'oficial_1a', 1.10, 'MAT-018', 'aridos', 'proveedor'],
                ['', 'Cerramiento de fachada de doble hoja con aislamiento', 'm2', 480, 38.50, 'oficial_1a', 1.05, 'MAT-017', 'almacenes', 'proveedor'],
                ['', 'Cubierta plana invertida transitable', 'm2', 210, 46.20, 'oficial_1a', 0.90, 'MAT-017', 'almacenes', 'proveedor'],
                ['', 'Tabiquería interior y trasdosados de placa', 'm2', 950, 12.80, 'oficial_1a', 0.55, null, null, 'banco'],
            ],
            'Instalaciones' => [
                ['', 'Instalación de fontanería, ACS y saneamiento (2 viviendas)', 'pa', 1, 14200.00, 'fontanero', 380.00, 'MAT-010', 'vega', 'proveedor'],
                ['', 'Instalación eléctrica y telecomunicaciones (2 viviendas)', 'pa', 1, 16800.00, 'electricista', 420.00, 'MAT-011', 'vega', 'proveedor'],
            ],
            'Carpintería y acabados' => [
                ['', 'Carpintería exterior de aluminio e interior lacada', 'pa', 1, 21500.00, 'oficial_1a', 260.00, 'MAT-015', 'maderas', 'proveedor'],
                ['CAT-012', 'Revestimientos y pintura plástica lisa', 'm2', 2200, 3.20, 'pintor', 0.28, 'MAT-016', 'almacenes', 'proveedor'],
            ],
        ]
    );

    // PRE-…-0005 · Adecuación de local (rechazado)
    [$pre5, $pem5, $pec5] = $mkPresupuesto(
        ["PRE-$Y-0005", 5, null, 'local', 'manual', null, $rel('-15 days'), 'rechazado', 1,
         'Adecuación de local de 85 m² para clínica estética: demolición interior, aseo adaptado, nueva iluminación técnica y acabados listos para licencia de actividad.',
         'Rechazado: la clienta aplaza la apertura y pide reducir el capítulo de electricidad.', $relT('-50 days')],
        [
            'Demoliciones' => [
                ['', 'Demolición interior completa del local y retirada', 'pa', 1, 480.00, 'peon', 60.00, null, null, 'manual'],
            ],
            'Albañilería' => [
                ['CAT-006', 'Solado de gres técnico antideslizante', 'm2', 85, 19.80, 'alicatador', 0.90, 'MAT-006', 'ceramicas', 'proveedor'],
                ['', 'Falso techo desmontable 60x60 con placa vinílica', 'm2', 85, 14.20, 'oficial_1a', 0.35, null, null, 'banco'],
            ],
            'Instalaciones' => [
                ['', 'Instalación eléctrica del local con iluminación técnica', 'pa', 1, 3600.00, 'electricista', 90.00, 'MAT-011', 'vega', 'proveedor'],
                ['', 'Aseo adaptado completo (fontanería y aparatos)', 'pa', 1, 1900.00, 'fontanero', 45.00, 'MAT-009', 'ceramicas', 'proveedor'],
            ],
            'Pintura' => [
                ['', 'Pintura plástica y rotulación interior', 'pa', 1, 350.00, 'pintor', 40.00, 'MAT-016', 'almacenes', 'proveedor'],
            ],
        ]
    );

    // La oportunidad ganada apunta a su presupuesto; las abiertas al suyo.
    $stOppPre = $pdo->prepare('UPDATE go_oportunidades SET presupuesto_id = ? WHERE id = ?');
    $stOppPre->execute([$pre1, $opp['ganada']]);
    $stOppPre->execute([$pre3, $opp['cocina']]);
    $stOppPre->execute([$pre4, $opp['obranueva']]);

    // ═══ 12 · Obras ═══════════════════════════════════════════════════════════
    $stObra = $pdo->prepare("INSERT INTO go_obras (numero, nombre, client_id, tipo_obra, presupuesto_id, direccion, geolocalizacion, fecha_inicio, fecha_fin_prevista, fecha_fin_real, jefe_obra_id, estado, progreso_pct, importe_contratado, umbral_desviacion_pct, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,10,?)");

    // OBR-0001 · en ejecución, sana (nace del PRE-0001 aceptado)
    $stObra->execute(["OBR-$Y-0001", 'Reforma integral vivienda C/ Asunción', 1, 'reforma_integral', $pre1, 'C/ Asunción 27, 3º B, 41011 Sevilla', '37.3772,-6.0086', $rel('-60 days'), $rel('+30 days'), null, $jefeObraId, 'ejecucion', 55, $pec1, $relT('-62 days')]);
    $obra1 = (int)$pdo->lastInsertId();
    // OBR-0002 · en ejecución, DESVIADA en costes (nace del PRE-0002)
    $stObra->execute(["OBR-$Y-0002", 'Reforma baño principal Ana Martínez', 3, 'bano', $pre2, 'Av. de la Cruz del Campo 14, 2º A, 41005 Sevilla', '37.3826,-5.9622', $rel('-28 days'), $rel('+7 days'), null, $jefeObraId, 'ejecucion', 80, $pec2, $relT('-30 days')]);
    $obra2 = (int)$pdo->lastInsertId();
    // OBR-0003 · en planificación, sin presupuesto origen (preventa confirmada)
    $stObra->execute(["OBR-$Y-0003", 'Rehabilitación fachada Edificio Betis 47', $cliComunidad, 'fachada', null, 'C/ Betis 47, 41010 Sevilla', '37.3833,-6.0031', $rel('+15 days'), $rel('+75 days'), null, $jefeObraId, 'planificacion', 0, 0, $relT('-6 days')]);
    $obra3 = (int)$pdo->lastInsertId();
    // OBR-0004 · entregada hace 4 meses (origen de garantías y postventa)
    $stObra->execute(["OBR-$Y-0004", 'Adecuación local comercial Alameda', 4, 'local', null, 'Alameda de Hércules 62, 41002 Sevilla', '37.3990,-5.9938', $rel('-240 days'), $rel('-130 days'), $rel('-120 days'), $jefeObraId, 'entregada', 100, 21500, $relT('-245 days')]);
    $obra4 = (int)$pdo->lastInsertId();

    $pdo->prepare('UPDATE go_presupuestos SET obra_id = ? WHERE id = ?')->execute([$obra1, $pre1]);
    $pdo->prepare('UPDATE go_presupuestos SET obra_id = ? WHERE id = ?')->execute([$obra2, $pre2]);

    // Cronograma de OBR-0001: 2 completadas, instalaciones al 60% con fin
    // vencido (retraso real que alimenta el riesgo), hito de entrega final.
    $stCrono = $pdo->prepare('INSERT INTO go_crono_tareas (obra_id, nombre, fecha_inicio, fecha_fin, dependencia_id, responsable, progreso_pct, es_hito, orden) VALUES (?,?,?,?,?,?,?,?,?)');
    $stCrono->execute([$obra1, 'Demoliciones y retirada de escombros', $rel('-60 days'), $rel('-48 days'), null, 'Daniel Molina', 100, 0, 10]);
    $cr1 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Albañilería y nueva tabiquería', $rel('-50 days'), $rel('-25 days'), $cr1, 'Manuel Vargas', 100, 0, 20]);
    $cr2 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Instalaciones de fontanería y electricidad', $rel('-26 days'), $rel('-5 days'), $cr2, 'Sergio Núñez', 60, 0, 30]);
    $cr3 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Carpintería y solados', $rel('-8 days'), $rel('+12 days'), $cr3, 'José Romero', 25, 0, 40]);
    $cr4 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Pintura y acabados', $rel('+12 days'), $rel('+26 days'), $cr4, 'Andrés Cabello', 0, 0, 50]);
    $cr5 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Entrega de obra', $rel('+30 days'), $rel('+30 days'), $cr5, 'Antonio Prieto', 0, 1, 60]);

    // Tareas operativas de OBR-0001
    $stTarea = $pdo->prepare('INSERT INTO go_tareas (obra_id, titulo, descripcion, responsable_id, prioridad, fecha_limite, estado, recursos) VALUES (?,?,?,?,?,?,?,?)');
    $stTarea->execute([$obra1, 'Replantear iluminación del salón con la clienta', 'Confirmar posición de puntos de luz antes de cerrar el falso techo.', $jefeObraId, 'alta', $rel('+3 days'), 'en_curso', null]);
    $stTarea->execute([$obra1, 'Pedir mampara de la ducha principal', 'Medida especial 128 cm: pedir a Cerámicas Triana con 2 semanas de antelación.', $trab['francisco']['id'], 'urgente', $rel('+2 days'), 'pendiente', null]);
    $stTarea->execute([$obra1, 'Revisar nivelación del solado del pasillo', 'Comprobar con regla de 2 m antes de colocar la tarima.', $trab['jose']['id'], 'media', $rel('-4 days'), 'completada', 'Regla de 2 m, nivel láser']);
    $stTarea->execute([$obra1, 'Coordinar visita del técnico de climatización', 'Cita para replanteo de rejillas con Instalaciones Vega.', $jefeObraId, 'baja', $rel('+8 days'), 'pendiente', null]);

    // Subcontrata de clima en OBR-0001 (hito 1 pagado → coste subcontratas)
    $pdo->prepare('INSERT INTO go_subcontratas (obra_id, proveedor_id, tipo_trabajo, importe, estado, puntualidad, calidad) VALUES (?,?,?,?,?,?,?)')
        ->execute([$obra1, $prov['vega'], 'Instalación de climatización por conductos', 6500, 'activa', 3, 4]);
    $sub1 = (int)$pdo->lastInsertId();
    $stHito = $pdo->prepare('INSERT INTO go_subcontrata_hitos (subcontrata_id, concepto, importe, fecha, pagado, pagado_at) VALUES (?,?,?,?,?,?)');
    $stHito->execute([$sub1, 'Equipos y red de conductos instalados', 3900, $rel('-14 days'), 1, $rel('-12 days')]);
    $hitoPagado = (int)$pdo->lastInsertId();
    $stHito->execute([$sub1, 'Puesta en marcha y regulación', 2600, $rel('+18 days'), 0, null]);

    // Documentos de OBR-0001 (solo registro, sin fichero en storage)
    $stDoc = $pdo->prepare('INSERT INTO go_documentos (obra_id, nombre, tipo, version, file_name, notas, visible_cliente, uploaded_by, created_at) VALUES (?,?,?,?,NULL,?,?,1,?)');
    $stDoc->execute([$obra1, 'Licencia de obra menor Ayto. de Sevilla', 'licencia', 1, 'Expediente LOM-2214. Vigente durante toda la ejecución.', 0, $relT('-58 days')]);
    $stDoc->execute([$obra1, 'Plano de distribución reformada', 'plano', 2, 'v2: se amplía el baño principal 40 cm a costa del vestidor.', 1, $relT('-32 days')]);
    $stDoc->execute([$obra1, 'Contrato de ejecución de obra firmado', 'contrato', 1, 'Incluye anexo de calidades y plan de pagos por certificaciones.', 1, $relT('-61 days')]);

    // Incidencias de ejecución en OBR-0001 (INC-0001 abierta, INC-0002 resuelta)
    $stInc = $pdo->prepare("INSERT INTO go_incidencias (numero, ambito, obra_id, client_id, tipo, titulo, descripcion, responsable_id, estado, fecha_limite, fecha_resolucion, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $stInc->execute(["INC-$Y-0001", 'obra', $obra1, 1, 'suministro', 'Retraso en la entrega de la tarima flotante', 'Maderas Aljarafe confirma 10 días de demora del lote AC5 roble; bloquea el capítulo de solados.', 3, 'abierta', $rel('+5 days'), null, $relT('-6 days')]);
    $incObra1 = (int)$pdo->lastInsertId();
    $stInc->execute(["INC-$Y-0002", 'obra', $obra1, 1, 'seguridad', 'Barandilla provisional de escalera suelta', 'Detectada en inspección semanal; se repone anclaje y se revisa el resto de protecciones.', 3, 'resuelta', $rel('-24 days'), $rel('-23 days'), $relT('-25 days')]);
    $incObra2 = (int)$pdo->lastInsertId();
    $stIncAcc = $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id, created_at) VALUES (?,?,?,?)');
    $stIncAcc->execute([$incObra1, 'Reclamada fecha firme al proveedor; se estudia lote alternativo de Almacenes del Sur.', 3, $relT('-4 days')]);
    $stIncAcc->execute([$incObra1, 'Reordenado el cronograma: se adelanta la pintura de techos para no parar al equipo.', 3, $relT('-2 days')]);
    $stIncAcc->execute([$incObra2, 'Repuesto anclaje y verificadas todas las protecciones colectivas de la planta.', 3, $relT('-23 days')]);

    // ═══ 13 · Fichajes (→ coste mano_obra por fichaje) + partes ═══════════════
    $stFich  = $pdo->prepare('INSERT INTO go_fichajes (trabajador_id, obra_id, fecha, horas, tipo, origen) VALUES (?,?,?,?,?,?)');
    $stCoste = $pdo->prepare('INSERT INTO go_costes (obra_id, partida_id, categoria, origen, origen_id, concepto, importe, fecha) VALUES (?,NULL,?,?,?,?,?,?)');
    $fichajes = [
        // [trabajador, obra, días atrás, horas, tipo]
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
        $obraId = $obraN === 1 ? $obra1 : $obra2;
        $fecha  = $rel("-{$ago} days");
        $stFich->execute([$trab[$tk]['id'], $obraId, $fecha, $horas, $tipo, 'manual']);
        $fichId = (int)$pdo->lastInsertId();
        $importe = round($horas * $trab[$tk]['ch'], 2);
        $stCoste->execute([$obraId, 'mano_obra', 'fichaje', $fichId, 'Mano de obra ' . $trab[$tk]['nombre'] . ' ' . $fecha, $importe, $fecha]);
    }

    // Partes diarios: 5 validados (sync_uid de la app de campo) + 3 pendientes
    $stParte = $pdo->prepare("INSERT INTO go_partes (trabajador_id, obra_id, fecha, tareas, horas, materiales, observaciones, estado, sync_uid, validado_by, validado_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $stParte->execute([$trab['manuel']['id'], $obra1, $rel('-3 days'), 'Tabiquería del baño principal y recibido de premarcos', 8, '12 sacos cemento cola, 4 m² azulejo', 'Sin incidencias', 'validado', 'APP-0001', 3, $relT('-2 days')]);
    $stParte->execute([$trab['sergio']['id'], $obra1, $rel('-4 days'), 'Cableado de circuitos de cocina y salón', 9, 'Rollo H07V-K 2,5 mm², cajas de registro', '1 hora extra por prueba de circuitos', 'validado', 'APP-0002', 3, $relT('-3 days')]);
    $stParte->execute([$trab['daniel']['id'], $obra1, $rel('-6 days'), 'Limpieza de tajos y acopio de material en planta', 8, null, null, 'validado', 'APP-0003', 3, $relT('-5 days')]);
    $stParte->execute([$trab['francisco']['id'], $obra2, $rel('-7 days'), 'Montaje de plato de ducha y prueba de estanqueidad', 8, 'Plato resina 120x80, sifón extraplano', 'Estanqueidad OK a las 24 h', 'validado', 'APP-0004', 3, $relT('-6 days')]);
    $stParte->execute([$trab['andres']['id'], $obra2, $rel('-8 days'), 'Primera mano antimoho en techo del baño', 5, 'Pintura antimoho 4 L', null, 'validado', 'APP-0005', 3, $relT('-7 days')]);
    $stParte->execute([$trab['jose']['id'], $obra1, $rel('-1 days'), 'Replanteo de tarima en dormitorios', 7, null, 'Falta material: ver incidencia de suministro', 'pendiente', 'APP-0006', null, null]);
    $stParte->execute([$trab['manuel']['id'], $obra1, $rel('-1 days'), 'Falso techo del pasillo y registro de clima', 8, '6 placas yeso laminado', null, 'pendiente', 'APP-0007', null, null]);
    $stParte->execute([$trab['francisco']['id'], $obra2, $rel('-2 days'), 'Conexionado de grifería termostática y toallero', 6, 'Grifería termostática, latiguillos', null, 'pendiente', 'APP-0008', null, null]);

    // ═══ 14 · Pedidos de compra (OC) + líneas ═════════════════════════════════
    $stPed = $pdo->prepare("INSERT INTO go_pedidos (numero, proveedor_id, obra_id, presupuesto_id, origen, estado, importe, fecha, recibido_at) VALUES (?,?,?,?,?,?,?,?,?)");
    $stLin = $pdo->prepare('INSERT INTO go_pedido_lineas (pedido_id, material_id, descripcion, cantidad, precio, importe, recibido) VALUES (?,?,?,?,?,?,?)');
    $mkPedido = function (array $cab, array $lineas) use ($pdo, $stPed, $stLin, $mat): array {
        [$numero, $provId, $obraId, $preId, $origen, $estado, $fecha, $recibidoAt] = $cab;
        $total = 0.0;
        foreach ($lineas as $l) { $total = round($total + round($l[2] * $l[3], 2), 2); }
        $stPed->execute([$numero, $provId, $obraId, $preId, $origen, $estado, $total, $fecha, $recibidoAt]);
        $pedId = (int)$pdo->lastInsertId();
        $recibidoFlag = $estado === 'recibido' ? 1 : 0;
        foreach ($lineas as [$matKey, $desc, $cant, $precio]) {
            $stLin->execute([$pedId, $matKey !== null ? $mat[$matKey] : null, $desc, $cant, $precio, round($cant * $precio, 2), $recibidoFlag]);
        }
        return [$pedId, $total];
    };

    // OC-0001 · recibido en OBR-0001 (nació del presupuesto aceptado) → coste materiales
    [$ped1, $ped1Total] = $mkPedido(
        ["OC-$Y-0001", $prov['almacenes'], $obra1, $pre1, 'presupuesto', 'recibido', $rel('-25 days'), $rel('-18 days')],
        [
            ['MAT-005', 'Azulejo porcelánico rectificado 60x60', 70, 22.50],
            ['MAT-014', 'Tarima flotante laminada AC5 roble', 82, 24.90],
            ['MAT-001', 'Cemento gris CEM II saco 25 kg', 60, 5.95],
            ['MAT-003', 'Ladrillo cerámico hueco doble', 3200, 0.42],
            ['MAT-016', 'Pintura plástica mate blanca 15 L', 14, 42.50],
        ]
    );
    $stCoste->execute([$obra1, 'materiales', 'pedido', $ped1, "Materiales pedido OC-$Y-0001 recibido (Almacenes del Sur)", $ped1Total, $rel('-18 days')]);

    // OC-0002 · enviado (aún sin recibir: no imputa coste)
    $mkPedido(
        ["OC-$Y-0002", $prov['ceramicas'], $obra1, null, 'manual', 'enviado', $rel('-6 days'), null],
        [
            ['MAT-006', 'Gres antideslizante C3 45x45', 24, 19.80],
            ['MAT-008', 'Grifería termostática de ducha cromada', 2, 195.00],
        ]
    );

    // OC-0003 · borrador generado desde el PRE-0002 aceptado
    $mkPedido(
        ["OC-$Y-0003", $prov['ceramicas'], $obra2, $pre2, 'presupuesto', 'borrador', $rel('-3 days'), null],
        [
            ['MAT-005', 'Azulejo porcelánico rectificado 60x60', 36, 22.50],
            ['MAT-007', 'Plato de ducha de resina 120x80', 1, 420.00],
        ]
    );

    // OC-0004 · facturado directamente por el proveedor SIN pasar por recepción
    // (recibido_at NULL): el coste lo aportará su factura recibida, no el pedido.
    [$ped4, $ped4Total] = $mkPedido(
        ["OC-$Y-0004", $prov['almacenes'], $obra2, null, 'manual', 'facturado', $rel('-20 days'), null],
        [
            ['MAT-005', 'Azulejo porcelánico rectificado 60x60', 40, 22.50],
            [null, 'Mueble de baño suspendido con lavabo', 1, 640.00],
            ['MAT-007', 'Plato de ducha de resina 120x80', 1, 420.00],
            ['MAT-008', 'Grifería termostática de ducha', 1, 195.00],
            ['MAT-009', 'Inodoro compacto salida dual', 1, 385.00],
            [null, 'Kit de suelo radiante eléctrico 6,5 m²', 1, 985.00],
            ['MAT-010', 'Tubería PEX 16 mm y accesorios (lote)', 1, 625.00],
            [null, 'Mampara fija de vidrio templado 8 mm', 1, 1000.00],
        ]
    ); // total 5.150,00 €

    $pdo->commit();
    error_log('[crm_gestion_obras seed] demo sembrada (parte 1)');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('[crm_gestion_obras seed] ERROR parte 1: ' . $e->getMessage());
}
} // fin guard parte 1

// ═══════════════════════════════════════════════════════════════════════════
// PARTE 2 · financiero, postventa, IA y numeración. Guard propio (go_facturas)
// para poder completar una BD que solo tenga la parte 1. Re-consulta los ids
// reales por número/posición: no depende de variables de la parte 1.
// ═══════════════════════════════════════════════════════════════════════════
if ((int)$pdo->query('SELECT COUNT(*) FROM go_facturas')->fetchColumn() === 0) {
try {
    $pdo->beginTransaction();

    $obraId = static function (string $sufijo) use ($pdo): int {
        return (int)$pdo->query("SELECT id FROM go_obras WHERE numero LIKE 'OBR-%-{$sufijo}'")->fetchColumn();
    };
    $ob1 = $obraId('0001'); $ob2 = $obraId('0002'); $ob4 = $obraId('0004');
    $ob1Row = $pdo->query("SELECT * FROM go_obras WHERE id = {$ob1}")->fetch();
    $ob4Row = $pdo->query("SELECT * FROM go_obras WHERE id = {$ob4}")->fetch();
    $entrega4 = (string)($ob4Row['fecha_fin_real'] ?: $rel('-120 days'));

    // ── Certificaciones de la obra 1 (40% facturada + 25% emitida) ──────────
    $base1 = round(((float)$ob1Row['importe_contratado']) * 0.40, 2);
    $base2 = round(((float)$ob1Row['importe_contratado']) * 0.25, 2);

    // Factura de la certificación 1 (IVA 10%: reforma de vivienda) — PAGADA
    $pdo->prepare("INSERT INTO go_facturas (numero, direccion, client_id, obra_id, concepto, base, iva_pct, iva, total, forma_pago, estado, fecha, vencimiento, pagada_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["FAC-$Y-0001", 'emitida', (int)$ob1Row['client_id'], $ob1, '1ª certificación · Demoliciones y albañilería (40%)',
                   $base1, 10, round($base1 * 0.10, 2), round($base1 * 1.10, 2),
                   'transferencia', 'pagada', $rel('-30 days'), $rel('-10 days'), $rel('-12 days')]);
    $fac1 = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO go_certificaciones (numero, obra_id, fase, pct_completado, importe, evidencias, factura_id, estado, fecha)
                   VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute(["CERT-$Y-0001", $ob1, 'Demoliciones y albañilería', 40, $base1,
                   'Reportaje fotográfico app de campo · avance validado por DF', $fac1, 'facturada', $rel('-32 days')]);

    $pdo->prepare("INSERT INTO go_certificaciones (numero, obra_id, fase, pct_completado, importe, evidencias, estado, fecha)
                   VALUES (?,?,?,?,?,?,?,?)")
        ->execute(["CERT-$Y-0002", $ob1, 'Instalaciones y fontanería', 25, $base2,
                   'Checklist de instalación firmado en obra', 'emitida', $rel('-6 days')]);

    // Factura de la certificación 2 — EMITIDA, vence en 20 días
    $pdo->prepare("INSERT INTO go_facturas (numero, direccion, client_id, obra_id, certificacion_id, concepto, base, iva_pct, iva, total, forma_pago, estado, fecha, vencimiento)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["FAC-$Y-0002", 'emitida', (int)$ob1Row['client_id'], $ob1,
                   (int)$pdo->query("SELECT id FROM go_certificaciones WHERE numero = 'CERT-$Y-0002'")->fetchColumn(),
                   '2ª certificación · Instalaciones (25%)', $base2, 10, round($base2 * 0.10, 2), round($base2 * 1.10, 2),
                   'transferencia', 'emitida', $rel('-5 days'), $rel('+20 days')]);
    $fac2 = (int)$pdo->lastInsertId();
    // factura_id ligada → la certificación queda 'facturada' (coherente con
    // cert_facturar.php, que rechaza re-facturar si ya tiene factura_id/estado).
    $pdo->prepare("UPDATE go_certificaciones SET factura_id = ?, estado = 'facturada' WHERE numero = ?")->execute([$fac2, "CERT-$Y-0002"]);

    // Factura final de la obra entregada — VENCIDA hace 15 días (IVA 21%: local)
    $pdo->prepare("INSERT INTO go_facturas (numero, direccion, client_id, obra_id, concepto, base, iva_pct, iva, total, forma_pago, estado, fecha, vencimiento)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["FAC-$Y-0003", 'emitida', (int)$ob4Row['client_id'], $ob4, 'Liquidación final adecuación de local',
                   21500.00, 21, 4515.00, 26015.00, 'transferencia', 'vencida', $rel('-75 days'), $rel('-15 days')]);
    $fac3 = (int)$pdo->lastInsertId();

    // ── Facturas RECIBIDAS de proveedor ──────────────────────────────────────
    // R1: liga el pedido OC-0004 (estado facturado, SIN recibir): el coste de
    // materiales de ese pedido entra por AQUÍ (el pedido nunca imputó — evita
    // la doble imputación).
    $ped4Id  = (int)$pdo->query("SELECT id FROM go_pedidos WHERE numero LIKE 'OC-%-0004'")->fetchColumn();
    $provAlm = (int)$pdo->query("SELECT id FROM go_proveedores WHERE nombre LIKE 'Almacenes del Sur%'")->fetchColumn();
    $provCer = (int)$pdo->query("SELECT id FROM go_proveedores WHERE nombre LIKE 'Cerámicas%'")->fetchColumn();

    $pdo->prepare("INSERT INTO go_facturas (numero, direccion, proveedor_id, obra_id, pedido_id, concepto, base, iva_pct, iva, total, forma_pago, condicion_pago, estado, fecha, vencimiento, pagada_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["A-$Y/0871", 'recibida', $provAlm, $ob2, $ped4Id, 'Materiales baño según OC-$Y-0004',
                   5150.00, 21, 1081.50, 6231.50, 'transferencia', 'a_entrega', 'pagada', $rel('-18 days'), $rel('-18 days'), $rel('-16 days')]);
    $facR1 = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT OR IGNORE INTO go_costes (obra_id, categoria, origen, origen_id, concepto, importe, fecha)
                   VALUES (?,?,?,?,?,?,?)")
        ->execute([$ob2, 'materiales', 'factura_prov', $facR1, "Factura A-$Y/0871 Almacenes del Sur (OC-0004)", 5150.00, $rel('-18 days')]);

    // R2: sin pedido ligado, 30 días, pagada
    $pdo->prepare("INSERT INTO go_facturas (numero, direccion, proveedor_id, obra_id, concepto, base, iva_pct, iva, total, forma_pago, condicion_pago, estado, fecha, vencimiento, pagada_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["CT-$Y/2145", 'recibida', $provCer, $ob2, 'Cerámica y material de agarre (suministro directo)',
                   2400.00, 21, 504.00, 2904.00, 'transferencia', '30_dias', 'pagada', $rel('-9 days'), $rel('+21 days'), $rel('-2 days')]);
    $facR2 = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT OR IGNORE INTO go_costes (obra_id, categoria, origen, origen_id, concepto, importe, fecha)
                   VALUES (?,?,?,?,?,?,?)")
        ->execute([$ob2, 'materiales', 'factura_prov', $facR2, "Factura CT-$Y/2145 Cerámicas Triana", 2400.00, $rel('-9 days')]);

    // ── Costes que faltaban para cerrar la historia ──────────────────────────
    // Hito de subcontrata PAGADO de la obra 1 (parte 1 lo dejó pagado sin coste)
    $hitoPag = $pdo->query("SELECT h.id, h.concepto, h.importe, s.obra_id FROM go_subcontrata_hitos h
                            JOIN go_subcontratas s ON s.id = h.subcontrata_id WHERE h.pagado = 1")->fetch();
    if ($hitoPag) {
        $pdo->prepare("INSERT OR IGNORE INTO go_costes (obra_id, categoria, origen, origen_id, concepto, importe, fecha)
                       VALUES (?,?,?,?,?,?,?)")
            ->execute([(int)$hitoPag['obra_id'], 'subcontratas', 'subcontrata', (int)$hitoPag['id'],
                       'Hito subcontrata: ' . $hitoPag['concepto'], (float)$hitoPag['importe'], $rel('-22 days')]);
    }
    // Gastos varios de la obra 2 → la dejan DESVIADA (>10% sobre baseline):
    // mano de obra 1.640,60 + materiales 7.550 + otros 1.550 ≈ 10.740 vs 9.299,57
    $pdo->prepare("INSERT INTO go_costes (obra_id, categoria, origen, concepto, importe, fecha) VALUES (?,?,?,?,?,?)")
        ->execute([$ob2, 'otros', 'manual', 'Retirada de escombros y tasas de vertedero', 850.00, $rel('-15 days')]);
    $pdo->prepare("INSERT INTO go_costes (obra_id, categoria, origen, concepto, importe, fecha) VALUES (?,?,?,?,?,?)")
        ->execute([$ob2, 'otros', 'manual', 'Alquiler de equipo de presurización y secado', 700.00, $rel('-7 days')]);

    // ── Tesorería (cobros de emitidas, pagos, depósito de la preventa) ──────
    $tes = $pdo->prepare("INSERT INTO go_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, factura_id)
                          VALUES (?,?,?,?,?,?,?,?)");
    $tes->execute(['cobro', "Cobro FAC-$Y-0001 · 1ª certificación", round($base1 * 1.10, 2), $rel('-10 days'), $rel('-12 days'), 'realizado', $ob1, $fac1]);
    $tes->execute(['cobro', "Cobro FAC-$Y-0002 · 2ª certificación", round($base2 * 1.10, 2), $rel('+20 days'), null, 'previsto', $ob1, $fac2]);
    $tes->execute(['cobro', "Cobro FAC-$Y-0003 · liquidación local", 26015.00, $rel('-15 days'), null, 'vencido', $ob4, $fac3]);
    $tes->execute(['pago',  "Pago factura CT-$Y/2145 Cerámicas Triana", 2904.00, $rel('-2 days'), $rel('-2 days'), 'realizado', $ob2, $facR2]);
    $tes->execute(['pago',  'Hito pendiente subcontrata climatización', 2600.00, $rel('+14 days'), null, 'previsto', $ob1, null]);
    $tes->execute(['deposito', 'Señal preventa confirmada (reserva reforma)', 8500.00, $rel('-25 days'), $rel('-25 days'), 'realizado', null, null]);

    // ── Avales y fianzas ─────────────────────────────────────────────────────
    $pdo->prepare("INSERT INTO go_avales (tipo, concepto, entidad, importe, obra_id, fecha_vencimiento, estado) VALUES (?,?,?,?,?,?,?)")
        ->execute(['fianza', 'Fianza 5% obra C/ Asunción', 'CaixaBank', round(((float)$ob1Row['importe_contratado']) * 0.05, 2), $ob1, $rel('+45 days'), 'activo']);
    $pdo->prepare("INSERT INTO go_avales (tipo, concepto, entidad, importe, obra_id, fecha_vencimiento, estado) VALUES (?,?,?,?,?,?,?)")
        ->execute(['aval', 'Aval de obra local Alameda (devuelto)', 'Banco Santander', 4300.00, $ob4, $rel('-30 days'), 'liberado']);

    // ── Garantías de la obra ENTREGADA (arrancan en su fecha de entrega) ─────
    $gar = $pdo->prepare("INSERT INTO go_garantias (obra_id, tipo, fecha_inicio, duracion_meses, fecha_fin, estado) VALUES (?,?,?,?,?,?)");
    foreach ([['acabados', 12], ['instalaciones', 36], ['estructural', 120]] as [$gt, $gm]) {
        $gFin = date('Y-m-d', strtotime($entrega4 . " +{$gm} months"));
        $gar->execute([$ob4, $gt, $entrega4, $gm, $gFin, $gFin >= date('Y-m-d') ? 'activa' : 'vencida']);
    }

    // ── Incidencias POSTVENTA de la obra entregada + historial de acciones ──
    $inc = $pdo->prepare("INSERT INTO go_incidencias (numero, ambito, obra_id, client_id, tipo, titulo, descripcion, evidencias, responsable_id, estado, fecha_limite, fecha_resolucion, created_at)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $cli4 = (int)$ob4Row['client_id'];
    $inc->execute(["INC-$Y-0003", 'postventa', $ob4, $cli4, 'humedades', 'Mancha de humedad en falso techo de aseo',
                   'El cliente reporta cerco de humedad creciente junto a la luminaria del aseo. Posible condensación del conducto.',
                   json_encode(['postventa_aseo_techo_1.jpg']), 3, 'abierta', $rel('+7 days'), null, $relT('-3 days')]);
    $incHum = (int)$pdo->lastInsertId();
    $inc->execute(["INC-$Y-0004", 'postventa', $ob4, $cli4, 'acabados', 'Puerta corredera descuadrada en probador',
                   'La hoja roza el pavimento al abrir. Ajustar guía superior y nivelación.',
                   json_encode(['probador_guia.jpg']), 3, 'en_curso', $rel('+14 days'), null, $relT('-10 days')]);
    $incAca = (int)$pdo->lastInsertId();
    $inc->execute(["INC-$Y-0005", 'postventa', $ob4, $cli4, 'defecto_instalacion', 'Diferencial salta con la iluminación del escaparate',
                   'Derivación en regleta del rótulo. Sustituida y verificada.',
                   null, 3, 'cerrada', $rel('-20 days'), $rel('-24 days'), $relT('-30 days')]);
    $incDef = (int)$pdo->lastInsertId();

    $acc = $pdo->prepare("INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id, created_at) VALUES (?,?,?,?)");
    $acc->execute([$incHum, 'Alta de la incidencia desde el portal del cliente', 1, $relT('-3 days')]);
    $acc->execute([$incHum, 'Visita programada con el fontanero para inspección del conducto', 3, $relT('-1 days')]);
    $acc->execute([$incAca, 'Diagnóstico: guía superior floja; pedido de repuesto al carpintero', 3, $relT('-8 days')]);
    $acc->execute([$incDef, 'Sustituida regleta y verificado el circuito con el electricista', 3, $relT('-24 days')]);
    $acc->execute([$incDef, 'Cierre comunicado al cliente por email', 1, $relT('-24 days')]);

    // ── Sentimiento de comunicaciones y encuestas (IA · léxico es-ES) ────────
    $sen = $pdo->prepare("INSERT INTO go_sentimientos (entity_type, entity_id, client_id, texto, sentimiento, tema, fecha) VALUES (?,?,?,?,?,?,?)");
    $sen->execute(['encuesta', null, 1, 'Encantados con la reforma, el equipo fue puntual y muy limpio. Repetiremos seguro.', 'positivo', 'trato', $rel('-40 days')]);
    $sen->execute(['encuesta', null, 3, 'El resultado del baño es bueno pero la obra se alargó más de lo prometido.', 'negativo', 'plazos', $rel('-12 days')]);
    $sen->execute(['email',    null, 4, 'Seguimos esperando respuesta por la humedad del aseo. Necesito una solución esta semana.', 'negativo', 'calidad', $rel('-2 days')]);
    $sen->execute(['encuesta', null, 4, 'La adecuación del local quedó muy bien y en fecha. El presupuesto se cumplió sin sorpresas.', 'positivo', 'precio', $rel('-90 days')]);
    $sen->execute(['email',    null, 2, 'Gracias por el presupuesto tan detallado, se entiende perfectamente cada partida.', 'positivo', 'precio', $rel('-18 days')]);
    $sen->execute(['encuesta', null, 5, 'Correcto en general, aunque el polvo durante la demolición fue un problema.', 'neutral', 'limpieza', $rel('-60 days')]);
    $sen->execute(['email',    null, 1, 'El acabado de la pintura tiene algunas calvas en el pasillo, ¿podéis revisarlo?', 'negativo', 'calidad', $rel('-6 days')]);
    $sen->execute(['encuesta', null, 2, 'Atención comercial excelente, nos explicaron todas las opciones sin prisa.', 'positivo', 'trato', $rel('-25 days')]);

    // ── Mercado por zonas (fuente externa SIMULADA y etiquetada como tal) ────
    $mer = $pdo->prepare("INSERT INTO go_mercado (region, zona, precio_m2, tendencia_pct, demanda, fecha) VALUES (?,?,?,?,?,?)");
    foreach ([
        ['Sevilla', 'Triana',        2850, 5.2,  'alta'],
        ['Sevilla', 'Los Remedios',  3150, 3.8,  'alta'],
        ['Sevilla', 'Nervión',       3350, 4.5,  'alta'],
        ['Sevilla', 'Casco Antiguo', 3900, 6.1,  'alta'],
        ['Sevilla', 'Macarena',      2100, 2.4,  'media'],
        ['Sevilla', 'Este-Alcosa',   1650, 1.2,  'media'],
        ['Sevilla', 'Bellavista',    1750, 0.8,  'media'],
        ['Sevilla', 'Dos Hermanas',  1550, 2.9,  'media'],
        ['Sevilla', 'Mairena Aljarafe', 1900, 3.4, 'alta'],
        ['Cádiz',   'Centro',        2450, 4.9,  'alta'],
        ['Málaga',  'Centro',        3600, 7.8,  'alta'],
        ['Málaga',  'Teatinos',      2750, 5.5,  'alta'],
    ] as $mz) { $mer->execute([$mz[0], $mz[1], $mz[2], $mz[3], $mz[4], $rel('-1 days')]); }

    // ── Panel IA por defecto + riesgo de sobrecoste de la obra 2 ─────────────
    $pdo->prepare("INSERT INTO go_paneles (user_id, nombre, widgets_json) VALUES (1, 'Mi panel', ?)")
        ->execute([json_encode(['ventas_mes', 'pipeline_valor', 'avance_obras', 'costes_obra'])]);

    if (!(int)$pdo->query("SELECT COUNT(*) FROM go_riesgos WHERE obra_id = {$ob2} AND tipo = 'sobrecoste' AND estado = 'activo'")->fetchColumn()) {
        $pdo->prepare("INSERT INTO go_riesgos (obra_id, tipo, nivel, probabilidad, descripcion, recomendacion, estado) VALUES (?,?,?,?,?,?,?)")
            ->execute([$ob2, 'sobrecoste', 'alto', 80,
                       'El coste real acumulado supera el baseline en más del umbral configurado (10%).',
                       'Revisar partidas de materiales del baño: dos facturas de proveedor exceden lo presupuestado. Renegociar con Cerámicas Triana o repercutir en certificación.', 'activo']);
    }

    // ── Notificaciones adicionales ───────────────────────────────────────────
    $not = $pdo->prepare("INSERT INTO go_notificaciones (user_id, tipo, titulo, mensaje, link) VALUES (1,?,?,?,?)");
    $not->execute(['alerta', 'Factura vencida', "FAC-$Y-0003 (26.015,00 €) lleva 15 días vencida.", 'router.php?view=obras_facturas']);
    $not->execute(['riesgo', 'Incidencia postventa abierta', "INC-$Y-0003 · humedad en aseo del local Alameda (garantía activa).", 'router.php?view=obras_postventa']);

    // ── Numeración: continuar las series sembradas ───────────────────────────
    $num = $pdo->prepare("INSERT OR REPLACE INTO go_numeracion (prefijo, anio, ultimo) VALUES (?,?,?)");
    foreach ([['PRE', 5], ['OBR', 4], ['OC', 4], ['CERT', 2], ['FAC', 3], ['INC', 5]] as [$pfx, $ult]) {
        $num->execute([$pfx, $Y, $ult]);
    }

    $pdo->commit();
    error_log('[crm_gestion_obras seed] demo sembrada (parte 2)');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('[crm_gestion_obras seed] ERROR parte 2: ' . $e->getMessage());
}
} // fin guard parte 2
