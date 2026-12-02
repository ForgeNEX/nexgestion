<?php
/**
 * Grupo Huerta · huerta_erp — Seed de datos demo de REFORMAS (solo preview).
 * Incluido por el harness tras ejecutar install.sqlite.sql, con $pdo (SQLite,
 * ERRMODE_EXCEPTION) en scope. AUTOCONTENIDO: SQL directo, sin helpers del
 * módulo. Los ids AUTOINCREMENT se capturan SIEMPRE con lastInsertId() y las
 * fechas son relativas a hoy.
 *
 * Historia: Instalaciones y Mantenimientos Huerta SLU (Tarragona), línea de
 * REFORMAS. El presupuesto de reforma integral de Núria Ferré (Rambla Nova)
 * se aceptó y es la obra OBR-…-0001 en ejecución; el baño de Jordi Casals en
 * Reus (OBR-…-0002) va desviado en costes; la fachada de la comunidad Miramar
 * de Salou está en planificación y el local del Serrallo ya se entregó (con su
 * cobro final vencido). Los partes validados de los trabajadores de reformas
 * (los mismos técnicos que salen en Fibra/Reformas: Miguel Ortega, Carlos
 * Delgado y Raúl Castillo, con su usuario del fichador del core) imputan la
 * mano de obra; compras y facturas de proveedor imputan materiales. Las
 * facturas a cliente se emiten en la facturación del CORE: aquí solo hay
 * certificaciones marcadas como facturadas (con su nº) y sus cobros.
 */

// PARTE 1 · núcleo (clientes→partes). Guard propio: si ya hay proveedores, salta a PARTE 2.
$Y    = (int)date('Y');
$rel  = static fn(string $mod): string => date('Y-m-d', strtotime('now ' . $mod));
$relT = static fn(string $mod): string => date('Y-m-d H:i:s', strtotime('now ' . $mod));

// Preview: la tabla core `clients` del harness es mínima; el CRM real ya trae
// address/nif/created_at (y zona la añade el módulo). Solo SQLite de preview.
try {
    $cliCols = array_map(static fn($r) => strtolower((string)$r['name']), $pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC));
    foreach (['address' => 'TEXT', 'nif' => 'TEXT', 'zona' => 'TEXT', 'created_at' => 'TEXT'] as $col => $tipo) {
        if ($cliCols && !in_array($col, $cliCols, true)) { $pdo->exec("ALTER TABLE clients ADD COLUMN $col $tipo"); }
    }
} catch (Throwable $e) { /* no SQLite: nada que hacer */ }

if ((int)$pdo->query('SELECT COUNT(*) FROM hue_proveedores')->fetchColumn() === 0) {
try {
    $pdo->beginTransaction();

    // ═══ 1 · Usuarios core + clientes de reformas ═════════════════════════════
    // Equipo de oficina: 2 = administración (cobros), 3 = jefe de obra de reformas.
    $pdo->exec("INSERT OR IGNORE INTO users (id, name, email) VALUES
        (2, 'Montse Huerta Puig', 'administracio@grupohuerta.cat'),
        (3, 'Josep Huerta Vidal', 'reformes@grupohuerta.cat')");

    $stCli = $pdo->prepare('INSERT INTO clients (name, phone, address, email, nif, created_at) VALUES (?,?,?,?,?,?)');
    $cli = [];
    foreach ([
        'nuria'     => ['Núria Ferré Vidal', '657 214 390', 'Rambla Nova 88, 3r 2a, 43001 Tarragona', 'nferre@gmail.com', '39912345K', '-140 days'],
        'jordi'     => ['Jordi Casals Mestre', '646 882 105', 'C/ de Llovera 24, 2n 1a, 43201 Reus', 'jcasals.mestre@gmail.com', '39887321M', '-70 days'],
        'miramar'   => ['Comunitat de Propietaris Edifici Miramar', '977 381 220', 'Passeig de Jaume I 30, 43840 Salou', 'admin@finquesmiramar.cat', 'H43561208', '-40 days'],
        'serrallo'  => ['Restaurant El Serrallo SL', '977 214 556', 'Moll de Pescadors 6, 43004 Tarragona', 'gerencia@restaurantelserrallo.cat', 'B43899712', '-260 days'],
        'anna'      => ['Anna Roig Pallarès', '633 470 918', 'Av. de Catalunya 45, 4t 1a, 43840 Salou', 'anna.roig.p@outlook.com', '47821536T', '-35 days'],
        'promocamp' => ['Promocions Camp de Tarragona SL', '977 360 144', 'Av. de la Diputació 12, 43850 Cambrils', 'obres@promocamp.cat', 'B55012377', '-20 days'],
        'clinica'   => ['Clínica Dental Altafulla SLP', '977 650 732', 'Via Augusta 21, 43893 Altafulla', 'recepcio@dentalaltafulla.cat', 'B55390124', '-80 days'],
    ] as $k => [$nom, $tel, $dir, $mail, $nif, $alta]) {
        $stCli->execute([$nom, $tel, $dir, $mail, $nif, $relT($alta)]);
        $cli[$k] = (int)$pdo->lastInsertId();
    }

    // ═══ 2 · hue_settings: empresa + parámetros ════════════════════════════════
    $stSet = $pdo->prepare('INSERT OR IGNORE INTO hue_settings (clave, valor, grupo) VALUES (?,?,?)');
    foreach ([
        ['hue_empresa_nombre', 'Instalaciones y Mantenimientos Huerta SLU', 'empresa'],
        ['hue_empresa_cif', 'B43852170', 'empresa'],
        ['hue_empresa_direccion', 'Pol. Ind. Riu Clar, C/ Coure 14, 43006 Tarragona', 'empresa'],
        ['hue_empresa_telefono', '977 548 210', 'empresa'],
        ['hue_empresa_email', 'info@grupohuerta.cat', 'empresa'],
        ['hue_empresa_logo_url', '', 'empresa'],
        ['hue_condiciones_comerciales', "Validez de la oferta: 30 días desde su emisión. Forma de pago: 40% a la firma, 40% por certificaciones de avance y 20% a la entrega. No incluye tasas ni licencias municipales salvo indicación expresa. Cualquier trabajo no recogido en las partidas se presupuestará aparte.", 'empresa'],
        ['hue_textos_legales', "Instalaciones y Mantenimientos Huerta SLU · B43852170 · Inscrita en el Registro Mercantil de Tarragona. Garantía de los trabajos conforme a la Ley 38/1999 de Ordenación de la Edificación. Protección de datos: responsable Instalaciones y Mantenimientos Huerta SLU; sus datos se tratan para la gestión de la relación comercial y de obra.", 'empresa'],
        ['hue_gg_pct_def', '13', 'parametros'],
        ['hue_bi_pct_def', '6', 'parametros'],
        ['hue_indirectos_pct_def', '3', 'parametros'],
        ['hue_umbral_desviacion', '10', 'parametros'],
        ['hue_iva_def', '10', 'parametros'],
        ['hue_dias_alerta', '30', 'parametros'],
        ['core_facturacion_vista', 'invoices', 'integracion'],
    ] as $s) { $stSet->execute($s); }

    // ═══ 3 · Categorías de mano de obra (convenio de la construcción de Tarragona) ═══
    // coste_hora_real queda NULL: lo calcula el motor desde los partes validados.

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
    $stCat = $pdo->prepare('INSERT OR IGNORE INTO hue_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES (?,?,?,NULL)');
    foreach ($convenio as $nombre => [$label, $chora]) { $stCat->execute([$nombre, $label, $chora]); }
    $mo = array_map(static fn(array $c): float => $c[1], $convenio); // nombre => €/h convenio


    // ═══ 4 · Trabajadores de reformas + EPIs + PRL + ausencias ════════════════
    // user_id enlaza con el FICHADOR DEL CORE: Miguel, Carlos y Raúl son los
    // técnicos de reformas (usuarios 32-34 del harness de técnicos).
    $stTrab = $pdo->prepare("INSERT INTO hue_trabajadores (nombre, categoria, coste_hora, telefono, email, estado, fecha_alta, es_jefe_obra, user_id) VALUES (?,?,?,?,?,?,?,?,?)");
    $trab = []; // clave corta => ['id'=>..,'ch'=>coste_hora,'nombre'=>..]
    foreach ([
        'antonio'   => ['Josep Huerta Vidal', 'encargado', 29.00, '650 118 402', 'reformes@grupohuerta.cat', 'activo', '-2200 days', 1, 3],
        'manuel'    => ['Miguel Ortega Ramos', 'oficial_1a', 24.90, '655 220 913', 'mortega@grupohuerta.cat', 'activo', '-1800 days', 0, 32],
        'jose'      => ['Carlos Delgado Rubio', 'oficial_1a', 23.80, '628 774 105', 'cdelgado@grupohuerta.cat', 'activo', '-950 days', 0, 33],
        'rafael'    => ['Pere Solé Martí', 'oficial_2a', 22.60, '611 300 782', 'psole@grupohuerta.cat', 'baja', '-1400 days', 0, null],
        'daniel'    => ['Àlex Ferrer Gil', 'peon', 19.40, '622 481 990', 'aferrer@grupohuerta.cat', 'activo', '-420 days', 0, null],
        'sergio'    => ['Raúl Castillo Mora', 'electricista', 26.50, '677 902 344', 'rcastillo@grupohuerta.cat', 'activo', '-1100 days', 0, 34],
        'francisco' => ['Francesc Batet Roig', 'fontanero', 25.20, '699 615 208', 'fbatet@grupohuerta.cat', 'activo', '-2600 days', 0, null],
        'andres'    => ['Andreu Pons Valls', 'pintor', 23.00, '633 570 441', 'apons@grupohuerta.cat', 'activo', '-700 days', 0, null],
    ] as $k => [$nom, $cat, $ch, $tel, $mail, $est, $alta, $jefe, $uid]) {
        $stTrab->execute([$nom, $cat, $ch, $tel, $mail, $est, $rel($alta), $jefe, $uid]);
        $trab[$k] = ['id' => (int)$pdo->lastInsertId(), 'ch' => $ch, 'nombre' => $nom];
    }
    $jefeObraId = $trab['antonio']['id'];

    // EPIs entregados
    $stEpi = $pdo->prepare('INSERT INTO hue_epis (trabajador_id, epi, fecha_entrega, notas) VALUES (?,?,?,?)');
    $stEpi->execute([$trab['manuel']['id'], 'Casco + botas de seguridad S3', $rel('-90 days'), 'Renovación anual']);
    $stEpi->execute([$trab['daniel']['id'], 'Guantes anticorte y gafas de protección', $rel('-45 days'), null]);
    $stEpi->execute([$trab['sergio']['id'], 'Guantes dieléctricos clase 0', $rel('-120 days'), 'Verificados antes de entrega']);
    $stEpi->execute([$trab['jose']['id'], 'Arnés anticaídas + línea de vida', $rel('-30 days'), 'Para trabajos en fachada']);
    $stEpi->execute([$trab['andres']['id'], 'Mascarilla FFP2 y mono desechable', $rel('-15 days'), 'Lijado y pintura']);

    // Formaciones PRL: 2 vigentes, 1 caduca en 20 días, 1 caducada
    $stPrl = $pdo->prepare('INSERT INTO hue_prl (trabajador_id, formacion, estado, fecha, fecha_caducidad) VALUES (?,?,?,?,?)');
    $stPrl->execute([$trab['antonio']['id'], 'PRL 60h · Nivel básico + recurso preventivo', 'vigente', $rel('-400 days'), $rel('+695 days')]);
    $stPrl->execute([$trab['sergio']['id'], 'PRL 20h · Electricidad', 'vigente', $rel('-200 days'), $rel('+530 days')]);
    $stPrl->execute([$trab['jose']['id'], 'Trabajos en altura', 'vigente', $rel('-710 days'), $rel('+20 days')]);
    $stPrl->execute([$trab['daniel']['id'], 'PRL 20h · Albañilería', 'caducada', $rel('-800 days'), $rel('-70 days')]);

    // Ausencias: vacaciones futuras, baja actual (Rafael, estado baja), permiso pasado
    $stAus = $pdo->prepare('INSERT INTO hue_ausencias (trabajador_id, tipo, fecha_inicio, fecha_fin, turno, notas) VALUES (?,?,?,?,?,?)');
    $stAus->execute([$trab['manuel']['id'], 'vacaciones', $rel('+20 days'), $rel('+34 days'), null, 'Vacaciones de verano aprobadas']);
    $stAus->execute([$trab['rafael']['id'], 'baja', $rel('-12 days'), $rel('+18 days'), null, 'Baja por lumbalgia · parte médico semanal']);
    $stAus->execute([$trab['francisco']['id'], 'permiso', $rel('-25 days'), $rel('-24 days'), 'mañana', 'Permiso por mudanza']);

    // ═══ 5 · Proveedores (Camp de Tarragona) ══════════════════════════════════
    $stProv = $pdo->prepare('INSERT INTO hue_proveedores (nombre, razon_social, nif, telefono, email, condiciones_pago, puntualidad, calidad, estado) VALUES (?,?,?,?,?,?,?,?,?)');
    $prov = [];
    foreach ([
        'almacenes' => ['Materials Tarraco', 'Materials de Construcció Tarraco SL', 'B43220387', '977 541 233', 'comandes@materialstarraco.cat', '30 días fecha factura', 4, 4, 'activo'],
        'ceramicas' => ['Ceràmiques Baix Camp', 'Ceràmiques Baix Camp SA', 'A43077902', '977 332 811', 'vendes@ceramiquesbaixcamp.cat', 'Pago a entrega', 5, 5, 'activo'],
        'vega'      => ['Instal·lacions Reus SL', 'Instal·lacions Reus SL', 'B43455311', '977 802 470', 'oficina@installacionsreus.cat', '60 días fecha factura', 3, 4, 'activo'],
        'maderas'   => ['Fustes del Camp', 'Fustes i Taulers del Camp SL', 'B43609218', '977 760 122', 'comercial@fustesdelcamp.cat', '30 días fecha factura', 2, 3, 'inactivo'],
        'aridos'    => ['Àrids i Formigons del Francolí', 'Àrids i Formigons del Francolí SL', 'B43300556', '977 613 908', 'planta@aridsfrancoli.cat', '15 días fecha factura', 3, 2, 'activo'],
    ] as $k => $row) { $stProv->execute($row); $prov[$k] = (int)$pdo->lastInsertId(); }

    // ═══ 6 · Materiales + tarifas por proveedor + historial de precios ════════
    $stMat = $pdo->prepare('INSERT INTO hue_materiales (codigo, nombre, categoria, unidad) VALUES (?,?,?,?)');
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
    $stTar = $pdo->prepare('INSERT INTO hue_tarifas (material_id, proveedor_id, precio, unidad, preferido, fecha_actualizacion) VALUES (?,?,?,?,?,?)');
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
    $stTh = $pdo->prepare('INSERT INTO hue_tarifa_historial (tarifa_id, precio_anterior, precio_nuevo, fecha) VALUES (?,?,?,?)');
    $stTh->execute([$tarifa['MAT-001|aridos'], 5.80, 6.30, $rel('-5 days')]);
    $stTh->execute([$tarifa['MAT-001|almacenes'], 5.75, 5.95, $rel('-20 days')]);
    $stTh->execute([$tarifa['MAT-005|ceramicas'], 21.90, 22.50, $rel('-8 days')]);
    $stTh->execute([$tarifa['MAT-018|aridos'], 112.50, 118.00, $rel('-10 days')]);
    $stTh->execute([$tarifa['MAT-014|maderas'], 25.60, 24.90, $rel('-120 days')]);
    $stTh->execute([$tarifa['MAT-016|almacenes'], 41.20, 42.50, $rel('-15 days')]);

    // ═══ 7 · Catálogo propio + banco de precios externo ═══════════════════════
    $stCatalogo = $pdo->prepare('INSERT INTO hue_catalogo (codigo, descripcion, unidad, precio, categoria) VALUES (?,?,?,?,?)');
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

    $stPrecio = $pdo->prepare('INSERT INTO hue_precios (codigo, descripcion, unidad, precio_base, fuente) VALUES (?,?,?,?,?)');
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
    $stPlt = $pdo->prepare('INSERT INTO hue_plantillas (nombre, tipo_obra, gg_pct, bi_pct, indirectos_pct) VALUES (?,?,?,?,?)');
    $stPlt->execute(['Reforma integral vivienda', 'reforma_integral', 13, 6, 3]);
    $pltIntegral = (int)$pdo->lastInsertId();
    $stPlt->execute(['Baño completo', 'bano', 13, 6, 3]);
    $pltBano = (int)$pdo->lastInsertId();

    $stPltPar = $pdo->prepare('INSERT INTO hue_plantilla_partidas (plantilla_id, capitulo, codigo, descripcion, unidad, cantidad_ref, categoria_mo, horas_mo, material_id, orden) VALUES (?,?,?,?,?,?,?,?,?,?)');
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

    // ═══ 11 · Presupuestos con capítulos y partidas ═══════════════════════════
    // Cada partida: precio_mano_obra = horas_mo × convenio de su categoría;
    // precio_unitario = material + mano de obra; importe = cantidad × unitario.
    // El PEM se acumula partida a partida y el PEC = PEM × (1+GG+BI+IND)/100.
    $stPre = $pdo->prepare("INSERT INTO hue_presupuestos (numero, client_id, oportunidad_id, tipo_obra, origen, plantilla_id, pem, gg_pct, bi_pct, indirectos_pct, margen_pct, pec, valido_hasta, estado, version, resumen_ia, notas, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,0,?,?,?,0,0,?,?,?,?,?,?,?,?)");
    $stCap = $pdo->prepare('INSERT INTO hue_presupuesto_capitulos (presupuesto_id, codigo, nombre, orden) VALUES (?,?,?,?)');
    $stPar = $pdo->prepare("INSERT INTO hue_presupuesto_partidas (presupuesto_id, capitulo_id, codigo, descripcion, unidad, cantidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe, material_id, proveedor_id, categoria_mo, horas_mo, rendimiento, fuente_precio, orden) VALUES (?,?,?,?,?,?,?,?,0,?,?,?,?,?,?,?,?,?)");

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
        $pdo->prepare('UPDATE hue_presupuestos SET pem = ?, pec = ? WHERE id = ?')->execute([$pem, $pec, $preId]);
        return [$preId, $pem, $pec];
    };

    // PRE-…-0001 · Reforma integral piso Rambla Nova (aceptado → OBR-0001). PEM ~38.000
    [$pre1, $pem1, $pec1] = $mkPresupuesto(
        ["PRE-$Y-0001", $cli['nuria'], null, 'reforma_integral', 'plantilla', $pltIntegral, $rel('-65 days'), 'aceptado', 1,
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

    // PRE-…-0002 · Baño principal Jordi Casals, Reus (aceptado → OBR-0002). PEM ~8.200
    [$pre2, $pem2, $pec2] = $mkPresupuesto(
        ["PRE-$Y-0002", $cli['jordi'], null, 'bano', 'plantilla', $pltBano, $rel('-25 days'), 'aceptado', 1,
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

    // PRE-…-0003 · Cocina Anna Roig, Salou (enviado, válido +10 días)
    [$pre3, $pem3, $pec3] = $mkPresupuesto(
        ["PRE-$Y-0003", $cli['anna'], null, 'cocina', 'manual', null, $rel('+10 days'), 'enviado', 1,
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

    // PRE-…-0004 · Obra nueva Promocions Camp de Tarragona, Cambrils (borrador, PEM ~240.000)
    [$pre4, $pem4, $pec4] = $mkPresupuesto(
        ["PRE-$Y-0004", $cli['promocamp'], null, 'obra_nueva', 'manual', null, $rel('+30 days'), 'borrador', 1,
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
        ["PRE-$Y-0005", $cli['clinica'], null, 'local', 'manual', null, $rel('-15 days'), 'rechazado', 1,
         'Adecuación de local de 85 m² para clínica estética: demolición interior, aseo adaptado, nueva iluminación técnica y acabados listos para licencia de actividad.',
         'Rechazado: la clínica aplaza la apertura y pide reducir el capítulo de electricidad.', $relT('-50 days')],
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

    // ═══ 12 · Obras ═══════════════════════════════════════════════════════════
    $stObra = $pdo->prepare("INSERT INTO hue_obras (numero, nombre, client_id, tipo_obra, presupuesto_id, direccion, geolocalizacion, fecha_inicio, fecha_fin_prevista, fecha_fin_real, jefe_obra_id, estado, progreso_pct, importe_contratado, umbral_desviacion_pct, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,10,?)");

    // OBR-0001 · en ejecución, sana (nace del PRE-0001 aceptado)
    $stObra->execute(["OBR-$Y-0001", 'Reforma integral piso Rambla Nova', $cli['nuria'], 'reforma_integral', $pre1, 'Rambla Nova 88, 3r 2a, 43001 Tarragona', '41.1172,1.2489', $rel('-60 days'), $rel('+30 days'), null, $jefeObraId, 'ejecucion', 55, $pec1, $relT('-62 days')]);
    $obra1 = (int)$pdo->lastInsertId();
    // OBR-0002 · en ejecución, DESVIADA en costes (nace del PRE-0002)
    $stObra->execute(["OBR-$Y-0002", 'Reforma baño principal Casals (Reus)', $cli['jordi'], 'bano', $pre2, 'C/ de Llovera 24, 2n 1a, 43201 Reus', '41.1545,1.1076', $rel('-28 days'), $rel('+7 days'), null, $jefeObraId, 'ejecucion', 80, $pec2, $relT('-30 days')]);
    $obra2 = (int)$pdo->lastInsertId();
    // OBR-0003 · en planificación, sin presupuesto origen (acordada en junta)
    $stObra->execute(["OBR-$Y-0003", 'Rehabilitación fachada Edifici Miramar', $cli['miramar'], 'fachada', null, 'Passeig de Jaume I 30, 43840 Salou', '41.0747,1.1402', $rel('+15 days'), $rel('+75 days'), null, $jefeObraId, 'planificacion', 0, 58000, $relT('-6 days')]);
    $obra3 = (int)$pdo->lastInsertId();
    // OBR-0004 · entregada hace 4 meses (su liquidación final sigue sin cobrar)
    $stObra->execute(["OBR-$Y-0004", 'Adecuación local Restaurant El Serrallo', $cli['serrallo'], 'local', null, 'Moll de Pescadors 6, 43004 Tarragona', '41.1066,1.2393', $rel('-240 days'), $rel('-130 days'), $rel('-120 days'), $jefeObraId, 'entregada', 100, 21500, $relT('-245 days')]);
    $obra4 = (int)$pdo->lastInsertId();

    $pdo->prepare('UPDATE hue_presupuestos SET obra_id = ? WHERE id = ?')->execute([$obra1, $pre1]);
    $pdo->prepare('UPDATE hue_presupuestos SET obra_id = ? WHERE id = ?')->execute([$obra2, $pre2]);

    // Cronograma de OBR-0001: 2 completadas, instalaciones al 60% con fin
    // vencido (retraso real), hito de entrega final.
    $stCrono = $pdo->prepare('INSERT INTO hue_crono_tareas (obra_id, nombre, fecha_inicio, fecha_fin, dependencia_id, responsable, progreso_pct, es_hito, orden) VALUES (?,?,?,?,?,?,?,?,?)');
    $stCrono->execute([$obra1, 'Demoliciones y retirada de escombros', $rel('-60 days'), $rel('-48 days'), null, 'Àlex Ferrer', 100, 0, 10]);
    $cr1 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Albañilería y nueva tabiquería', $rel('-50 days'), $rel('-25 days'), $cr1, 'Miguel Ortega', 100, 0, 20]);
    $cr2 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Instalaciones de fontanería y electricidad', $rel('-26 days'), $rel('-5 days'), $cr2, 'Raúl Castillo', 60, 0, 30]);
    $cr3 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Carpintería y solados', $rel('-8 days'), $rel('+12 days'), $cr3, 'Carlos Delgado', 25, 0, 40]);
    $cr4 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Pintura y acabados', $rel('+12 days'), $rel('+26 days'), $cr4, 'Andreu Pons', 0, 0, 50]);
    $cr5 = (int)$pdo->lastInsertId();
    $stCrono->execute([$obra1, 'Entrega de obra', $rel('+30 days'), $rel('+30 days'), $cr5, 'Josep Huerta', 0, 1, 60]);

    // Tareas operativas de OBR-0001
    $stTarea = $pdo->prepare('INSERT INTO hue_tareas (obra_id, titulo, descripcion, responsable_id, prioridad, fecha_limite, estado, recursos) VALUES (?,?,?,?,?,?,?,?)');
    $stTarea->execute([$obra1, 'Replantear iluminación del salón con la clienta', 'Confirmar posición de puntos de luz antes de cerrar el falso techo.', $jefeObraId, 'alta', $rel('+3 days'), 'en_curso', null]);
    $stTarea->execute([$obra1, 'Pedir mampara de la ducha principal', 'Medida especial 128 cm: pedir a Ceràmiques Baix Camp con 2 semanas de antelación.', $trab['francisco']['id'], 'urgente', $rel('+2 days'), 'pendiente', null]);
    $stTarea->execute([$obra1, 'Revisar nivelación del solado del pasillo', 'Comprobar con regla de 2 m antes de colocar la tarima.', $trab['jose']['id'], 'media', $rel('-4 days'), 'completada', 'Regla de 2 m, nivel láser']);
    $stTarea->execute([$obra1, 'Coordinar visita del técnico de climatización', 'Cita para replanteo de rejillas con Instal·lacions Reus.', $jefeObraId, 'baja', $rel('+8 days'), 'pendiente', null]);

    // Subcontrata de clima en OBR-0001 (hito 1 pagado → coste subcontratas)
    $pdo->prepare('INSERT INTO hue_subcontratas (obra_id, proveedor_id, tipo_trabajo, importe, estado, puntualidad, calidad) VALUES (?,?,?,?,?,?,?)')
        ->execute([$obra1, $prov['vega'], 'Instalación de climatización por conductos', 6500, 'activa', 3, 4]);
    $sub1 = (int)$pdo->lastInsertId();
    $stHito = $pdo->prepare('INSERT INTO hue_subcontrata_hitos (subcontrata_id, concepto, importe, fecha, pagado, pagado_at) VALUES (?,?,?,?,?,?)');
    $stHito->execute([$sub1, 'Equipos y red de conductos instalados', 3900, $rel('-14 days'), 1, $rel('-12 days')]);
    $stHito->execute([$sub1, 'Puesta en marcha y regulación', 2600, $rel('+18 days'), 0, null]);

    // Documentos de OBR-0001 (solo registro, sin fichero en storage)
    $stDoc = $pdo->prepare('INSERT INTO hue_documentos (obra_id, nombre, tipo, version, file_name, notas, visible_cliente, uploaded_by, created_at) VALUES (?,?,?,?,NULL,?,?,1,?)');
    $stDoc->execute([$obra1, 'Comunicación previa de obras · Ajuntament de Tarragona', 'licencia', 1, 'Expediente OM-2214. Vigente durante toda la ejecución.', 0, $relT('-58 days')]);
    $stDoc->execute([$obra1, 'Plano de distribución reformada', 'plano', 2, 'v2: se amplía el baño principal 40 cm a costa del vestidor.', 1, $relT('-32 days')]);
    $stDoc->execute([$obra1, 'Contrato de ejecución de obra firmado', 'contrato', 1, 'Incluye anexo de calidades y plan de pagos por certificaciones.', 1, $relT('-61 days')]);

    // Incidencias de ejecución en OBR-0001 (INC-0001 abierta, INC-0002 resuelta)
    $stInc = $pdo->prepare("INSERT INTO hue_incidencias (numero, ambito, obra_id, client_id, tipo, titulo, descripcion, responsable_id, estado, fecha_limite, fecha_resolucion, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $stInc->execute(["INC-$Y-0001", 'obra', $obra1, $cli['nuria'], 'suministro', 'Retraso en la entrega de la tarima flotante', 'Fustes del Camp confirma 10 días de demora del lote AC5 roble; bloquea el capítulo de solados.', 3, 'abierta', $rel('+5 days'), null, $relT('-6 days')]);
    $incObra1 = (int)$pdo->lastInsertId();
    $stInc->execute(["INC-$Y-0002", 'obra', $obra1, $cli['nuria'], 'seguridad', 'Barandilla provisional de escalera suelta', 'Detectada en inspección semanal; se repone anclaje y se revisa el resto de protecciones.', 3, 'resuelta', $rel('-24 days'), $rel('-23 days'), $relT('-25 days')]);
    $incObra2 = (int)$pdo->lastInsertId();
    $stIncAcc = $pdo->prepare('INSERT INTO hue_incidencia_acciones (incidencia_id, accion, user_id, created_at) VALUES (?,?,?,?)');
    $stIncAcc->execute([$incObra1, 'Reclamada fecha firme al proveedor; se estudia lote alternativo de Materials Tarraco.', 3, $relT('-4 days')]);
    $stIncAcc->execute([$incObra1, 'Reordenado el cronograma: se adelanta la pintura de techos para no parar al equipo.', 3, $relT('-2 days')]);
    $stIncAcc->execute([$incObra2, 'Repuesto anclaje y verificadas todas las protecciones colectivas de la planta.', 3, $relT('-23 days')]);

    // Interacciones con clientes (ficha del cliente)
    $stInt = $pdo->prepare("INSERT INTO hue_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, fecha, sentimiento, user_id, created_at) VALUES ('cliente',?,?,?,?,?,?,?,?,?)");
    $stInt->execute([$cli['nuria'], $cli['nuria'], 'visita', 'Visita técnica al piso de Rambla Nova', 'Medición completa. Quiere abrir la cocina al salón y renovar los dos baños.', null, 'positivo', 3, $relT('-92 days')]);
    $stInt->execute([$cli['nuria'], $cli['nuria'], 'llamada', 'Seguimiento de obra: retraso de la tarima', 'Se le explica la incidencia de suministro y el nuevo orden de trabajos.', null, 'neutral', 3, $relT('-5 days')]);
    $stInt->execute([$cli['jordi'], $cli['jordi'], 'whatsapp', 'Fotos del avance del baño', 'Enviado reportaje del alicatado terminado.', null, 'positivo', 3, $relT('-9 days')]);
    $stInt->execute([$cli['anna'], $cli['anna'], 'email', 'Envío del presupuesto de cocina', 'Remitido PRE-' . $Y . '-0003; pendiente de elegir encimera.', null, 'neutral', 2, $relT('-24 days')]);
    $stInt->execute([$cli['miramar'], $cli['miramar'], 'reunion', 'Junta de propietarios: aprobación de la fachada', 'Aprobada la rehabilitación con andamio homologado; inicio en 2 semanas.', null, 'positivo', 3, $relT('-7 days')]);
    $stInt->execute([$cli['promocamp'], $cli['promocamp'], 'reunion', 'Reunión en oficina: dossier de obra nueva', 'Presentado dossier de 2 adosados en Cambrils. Piden desglose por capítulos.', null, 'positivo', 3, $relT('-18 days')]);

    // ═══ 13 · Partes diarios (app de campo) → coste de mano de obra ═══════════
    // Los validados imputan su coste al libro hue_costes (origen 'parte'); la
    // presencia la registra el fichador del core: aquí no se guardan fichajes.
    $stParte = $pdo->prepare("INSERT INTO hue_partes (trabajador_id, obra_id, fecha, tareas, horas, materiales, observaciones, estado, sync_uid, validado_by, validado_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $stCoste = $pdo->prepare('INSERT INTO hue_costes (obra_id, partida_id, categoria, origen, origen_id, concepto, importe, fecha) VALUES (?,NULL,?,?,?,?,?,?)');
    $partes = [
        // [trabajador, obra, días atrás, horas, tareas, materiales, observaciones, validado]
        ['manuel', 1, 2, 8, 'Tabiquería del baño principal y recibido de premarcos', '12 sacos cemento cola, 4 m² azulejo', 'Sin incidencias', true],
        ['manuel', 1, 3, 8, 'Guarnecido de yeso en dormitorios', null, null, true],
        ['manuel', 1, 5, 7, 'Recrecido de mortero en pasillo', null, null, true],
        ['manuel', 1, 9, 8, 'Tabiquería de la cocina abierta', null, null, true],
        ['manuel', 1, 12, 6, 'Replanteo de tabiques', null, null, true],
        ['jose', 1, 2, 8, 'Falso techo del salón', '6 placas yeso laminado', null, true],
        ['jose', 1, 4, 8, 'Nivelación del solado del pasillo', null, null, true],
        ['jose', 1, 6, 5, 'Remates de albañilería', null, null, true],
        ['daniel', 1, 3, 8, 'Limpieza de tajos y acopio de material en planta', null, null, true],
        ['daniel', 1, 6, 8, 'Retirada de escombros al contenedor', null, null, true],
        ['daniel', 1, 10, 4, 'Protección de zonas comunes', null, null, true],
        ['sergio', 1, 4, 9, 'Cableado de circuitos de cocina y salón', 'Rollo H07V-K 2,5 mm², cajas de registro', '1 hora extra por prueba de circuitos', true],
        ['sergio', 1, 8, 8, 'Rozas y tubo corrugado en dormitorios', null, null, true],
        ['antonio', 1, 5, 6, 'Dirección de obra y replanteos', null, null, true],
        ['antonio', 1, 11, 5, 'Coordinación de gremios', null, null, true],
        ['francisco', 2, 7, 8, 'Montaje de plato de ducha y prueba de estanqueidad', 'Plato resina 120x80, sifón extraplano', 'Estanqueidad OK a las 24 h', true],
        ['francisco', 2, 13, 8, 'Red de agua del baño en PEX', null, null, true],
        ['francisco', 2, 18, 7, 'Desagües y bajante', null, null, true],
        ['francisco', 2, 24, 8, 'Desmontaje de sanitarios antiguos', null, null, true],
        ['jose', 2, 15, 8, 'Alicatado de paramentos del baño', null, null, true],
        ['jose', 2, 20, 8, 'Solado antideslizante', null, null, true],
        ['daniel', 2, 17, 8, 'Demolición de alicatado antiguo', null, null, true],
        ['daniel', 2, 22, 6, 'Retirada de escombros', null, null, true],
        ['andres', 2, 8, 5, 'Primera mano antimoho en techo del baño', 'Pintura antimoho 4 L', null, true],
        ['andres', 2, 14, 4, 'Imprimación de techos', null, null, true],
        ['jose', 1, 1, 7, 'Replanteo de tarima en dormitorios', null, 'Falta material: ver incidencia de suministro', false],
        ['manuel', 1, 1, 8, 'Falso techo del pasillo y registro de clima', '6 placas yeso laminado', null, false],
        ['francisco', 2, 2, 6, 'Conexionado de grifería termostática y toallero', 'Grifería termostática, latiguillos', null, false],
    ];
    $n = 0;
    foreach ($partes as [$tk, $obraN, $ago, $horas, $tareas, $mats, $obs, $validado]) {
        $n++;
        $obraId = $obraN === 1 ? $obra1 : $obra2;
        $fecha  = $rel("-{$ago} days");
        $stParte->execute([$trab[$tk]['id'], $obraId, $fecha, $tareas, $horas, $mats, $obs, $validado ? 'validado' : 'pendiente', sprintf('APP-%04d', $n), $validado ? 3 : null, $validado ? $relT('-' . max(0, $ago - 1) . ' days') : null]);
        $parteId = (int)$pdo->lastInsertId();
        if ($validado) {
            $stCoste->execute([$obraId, 'mano_obra', 'parte', $parteId, 'Mano de obra (parte) · ' . $trab[$tk]['nombre'] . ' · ' . number_format($horas, 2, ',', '.') . ' h', round($horas * $trab[$tk]['ch'], 2), $fecha]);
        }
    }

    // ═══ 14 · Pedidos de compra (OC) + líneas ═════════════════════════════════
    $stPed = $pdo->prepare("INSERT INTO hue_pedidos (numero, proveedor_id, obra_id, presupuesto_id, origen, estado, importe, fecha, recibido_at) VALUES (?,?,?,?,?,?,?,?,?)");
    $stLin = $pdo->prepare('INSERT INTO hue_pedido_lineas (pedido_id, material_id, descripcion, cantidad, precio, importe, recibido) VALUES (?,?,?,?,?,?,?)');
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
    $stCoste->execute([$obra1, 'materiales', 'pedido', $ped1, "Materiales pedido OC-$Y-0001 recibido (Materials Tarraco)", $ped1Total, $rel('-18 days')]);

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
    error_log('[huerta_erp seed] demo sembrada (parte 1)');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('[huerta_erp seed] ERROR parte 1: ' . $e->getMessage());
}
} // fin guard parte 1


// ═══════════════════════════════════════════════════════════════════════════
// PARTE 2 · certificaciones, cobros, facturas de proveedor y numeración.
// Guard propio (hue_certificaciones) para completar una BD que solo tenga la
// parte 1. Re-consulta los ids reales por número: no depende de la parte 1.
// ═══════════════════════════════════════════════════════════════════════════
if ((int)$pdo->query('SELECT COUNT(*) FROM hue_certificaciones')->fetchColumn() === 0) {
try {
    $obraRow = static function (string $sufijo) use ($pdo): ?array {
        $r = $pdo->query("SELECT * FROM hue_obras WHERE numero LIKE 'OBR-%-{$sufijo}'")->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    };
    $ob1Row = $obraRow('0001'); $ob2Row = $obraRow('0002'); $ob3Row = $obraRow('0003'); $ob4Row = $obraRow('0004');
    if (!$ob1Row || !$ob2Row || !$ob3Row || !$ob4Row) {
        throw new RuntimeException('faltan las obras de la parte 1; no se siembra la parte 2');
    }
    $ob1 = (int)$ob1Row['id']; $ob2 = (int)$ob2Row['id']; $ob3 = (int)$ob3Row['id']; $ob4 = (int)$ob4Row['id'];
    $pdo->beginTransaction();

    // ── Certificaciones (las facturas se emitieron en la facturación del CORE:
    //    aquí solo queda su nº de referencia) ───────────────────────────────
    $base1 = round(((float)$ob1Row['importe_contratado']) * 0.40, 2);
    $base2 = round(((float)$ob1Row['importe_contratado']) * 0.25, 2);
    $base3 = round(((float)$ob2Row['importe_contratado']) * 0.60, 2);
    $stCert = $pdo->prepare("INSERT INTO hue_certificaciones (numero, obra_id, fase, pct_completado, importe, evidencias, estado, factura_ref, facturada_at, fecha) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $stCert->execute(["CERT-$Y-0001", $ob1, 'Demoliciones y albañilería', 40, $base1, 'Reportaje fotográfico app de campo · avance validado por la DF', 'facturada', "F-$Y-0112", $rel('-30 days'), $rel('-32 days')]);
    $cert1 = (int)$pdo->lastInsertId();
    $stCert->execute(["CERT-$Y-0002", $ob1, 'Instalaciones y fontanería', 25, $base2, 'Checklist de instalación firmado en obra', 'facturada', "F-$Y-0131", $rel('-5 days'), $rel('-6 days')]);
    $cert2 = (int)$pdo->lastInsertId();
    // Obra 2: certificada pero aún sin facturar (pendiente de emitir en el core)
    $stCert->execute(["CERT-$Y-0003", $ob2, 'Alicatados y fontanería del baño', 60, $base3, 'Fotos del alicatado terminado', 'emitida', null, null, $rel('-2 days')]);

    // ── Facturas RECIBIDAS de proveedor (el fork sí las gestiona) ────────────
    // R1 liga el pedido OC-0004 (facturado SIN recibir): su coste de materiales
    // entra por la factura, nunca por el pedido (evita la doble imputación).
    $ped4Id  = (int)$pdo->query("SELECT id FROM hue_pedidos WHERE numero LIKE 'OC-%-0004'")->fetchColumn();
    $provAlm = (int)$pdo->query("SELECT id FROM hue_proveedores WHERE nombre LIKE 'Materials Tarraco%'")->fetchColumn();
    $provCer = (int)$pdo->query("SELECT id FROM hue_proveedores WHERE nombre LIKE 'Ceràmiques%'")->fetchColumn();
    $pdo->prepare("INSERT INTO hue_facturas (numero, direccion, proveedor_id, obra_id, pedido_id, concepto, base, iva_pct, iva, total, forma_pago, condicion_pago, estado, fecha, vencimiento, pagada_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["MT-$Y/0871", 'recibida', $provAlm, $ob2, $ped4Id ?: null, "Materiales baño según OC-$Y-0004",
                   5150.00, 21, 1081.50, 6231.50, 'transferencia', 'a_entrega', 'pagada', $rel('-18 days'), $rel('-18 days'), $rel('-16 days')]);
    $facR1 = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO hue_costes (obra_id, categoria, origen, origen_id, concepto, importe, fecha) VALUES (?,?,?,?,?,?,?)")
        ->execute([$ob2, 'materiales', 'factura_prov', $facR1, "Factura MT-$Y/0871 Materials Tarraco (OC-0004)", 5150.00, $rel('-18 days')]);
    // R2: sin pedido ligado, 30 días, pagada
    $pdo->prepare("INSERT INTO hue_facturas (numero, direccion, proveedor_id, obra_id, concepto, base, iva_pct, iva, total, forma_pago, condicion_pago, estado, fecha, vencimiento, pagada_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["CBC-$Y/2145", 'recibida', $provCer, $ob2, 'Cerámica y material de agarre (suministro directo)',
                   2400.00, 21, 504.00, 2904.00, 'transferencia', '30_dias', 'pagada', $rel('-9 days'), $rel('+21 days'), $rel('-2 days')]);
    $facR2 = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO hue_costes (obra_id, categoria, origen, origen_id, concepto, importe, fecha) VALUES (?,?,?,?,?,?,?)")
        ->execute([$ob2, 'materiales', 'factura_prov', $facR2, "Factura CBC-$Y/2145 Ceràmiques Baix Camp", 2400.00, $rel('-9 days')]);
    // R3: pendiente de pago, vence en 12 días (pago previsto en tesorería)
    $pdo->prepare("INSERT INTO hue_facturas (numero, direccion, proveedor_id, obra_id, concepto, base, iva_pct, iva, total, forma_pago, condicion_pago, estado, fecha, vencimiento)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["MT-$Y/0915", 'recibida', $provAlm, $ob1, 'Yeso, mortero y material de agarre (reposición)',
                   860.00, 21, 180.60, 1040.60, 'transferencia', '30_dias', 'emitida', $rel('-18 days'), $rel('+12 days')]);
    $facR3 = (int)$pdo->lastInsertId();

    // ── Costes que cierran la historia ───────────────────────────────────────
    $hitoPag = $pdo->query("SELECT h.id, h.concepto, h.importe, s.obra_id FROM hue_subcontrata_hitos h
                            JOIN hue_subcontratas s ON s.id = h.subcontrata_id WHERE h.pagado = 1")->fetch(PDO::FETCH_ASSOC);
    if ($hitoPag) {
        $pdo->prepare("INSERT INTO hue_costes (obra_id, categoria, origen, origen_id, concepto, importe, fecha) VALUES (?,?,?,?,?,?,?)")
            ->execute([(int)$hitoPag['obra_id'], 'subcontratas', 'subcontrata', (int)$hitoPag['id'], 'Hito subcontrata: ' . $hitoPag['concepto'], (float)$hitoPag['importe'], $rel('-22 days')]);
    }
    // Gastos varios de la obra 2 → la dejan DESVIADA (>10% sobre el contratado)
    $pdo->prepare("INSERT INTO hue_costes (obra_id, categoria, origen, concepto, importe, fecha) VALUES (?,?,?,?,?,?)")
        ->execute([$ob2, 'otros', 'manual', 'Retirada de escombros y tasas del Consell Comarcal', 850.00, $rel('-15 days')]);
    $pdo->prepare("INSERT INTO hue_costes (obra_id, categoria, origen, concepto, importe, fecha) VALUES (?,?,?,?,?,?)")
        ->execute([$ob2, 'otros', 'manual', 'Alquiler de equipo de presurización y secado', 700.00, $rel('-7 days')]);
    // Obra entregada: coste real cerrado (para rentabilidad)
    $pdo->prepare("INSERT INTO hue_costes (obra_id, categoria, origen, concepto, importe, fecha) VALUES (?,?,?,?,?,?)")
        ->execute([$ob4, 'materiales', 'manual', 'Materiales adecuación del local (cierre de obra)', 9200.00, $rel('-150 days')]);
    $pdo->prepare("INSERT INTO hue_costes (obra_id, categoria, origen, concepto, importe, fecha) VALUES (?,?,?,?,?,?)")
        ->execute([$ob4, 'mano_obra', 'manual', 'Mano de obra adecuación del local (cierre de obra)', 7400.00, $rel('-125 days')]);

    // ── Tesorería y cobros ───────────────────────────────────────────────────
    $iva = 1.10; // reforma de vivienda: IVA reducido
    $tes = $pdo->prepare("INSERT INTO hue_tesoreria (tipo, concepto, importe, fecha_prevista, fecha_real, estado, obra_id, client_id, certificacion_id, factura_ref, factura_id)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $tes->execute(['cobro', "Cobro CERT-$Y-0001 · Demoliciones y albañilería", round($base1 * $iva, 2), $rel('-10 days'), $rel('-12 days'), 'realizado', $ob1, (int)$ob1Row['client_id'], $cert1, "F-$Y-0112", null]);
    $tes->execute(['cobro', "Cobro CERT-$Y-0002 · Instalaciones y fontanería", round($base2 * $iva, 2), $rel('+25 days'), null, 'previsto', $ob1, (int)$ob1Row['client_id'], $cert2, "F-$Y-0131", null]);
    $tes->execute(['cobro', 'Señal a la firma baño Casals (40%)', round(((float)$ob2Row['importe_contratado']) * 0.40 * $iva, 2), $rel('-27 days'), $rel('-27 days'), 'realizado', $ob2, (int)$ob2Row['client_id'], null, "F-$Y-0120", null]);
    $tes->execute(['cobro', 'Señal de inicio rehabilitación de fachada (40%)', round(58000 * 0.40 * $iva, 2), $rel('+12 days'), null, 'previsto', $ob3, (int)$ob3Row['client_id'], null, null, null]);
    $tes->execute(['cobro', 'Liquidación final adecuación del local', 26015.00, $rel('-15 days'), null, 'vencido', $ob4, (int)$ob4Row['client_id'], null, "F-$Y-0087", null]);
    $tes->execute(['cobro', 'Primer pago adecuación del local (50%)', 13007.50, $rel('-200 days'), $rel('-198 days'), 'realizado', $ob4, (int)$ob4Row['client_id'], null, "F-$Y-0041", null]);
    $tes->execute(['pago', "Pago factura CBC-$Y/2145 Ceràmiques Baix Camp", 2904.00, $rel('-2 days'), $rel('-2 days'), 'realizado', $ob2, null, null, null, $facR2]);
    $tes->execute(['pago', "Pago factura MT-$Y/0915 Materials Tarraco", 1040.60, $rel('+12 days'), null, 'previsto', $ob1, null, null, null, $facR3]);
    $tes->execute(['pago', 'Hito pendiente subcontrata climatización', 2600.00, $rel('+14 days'), null, 'previsto', $ob1, null, null, null, null]);

    // ── Avales y fianzas ─────────────────────────────────────────────────────
    $pdo->prepare("INSERT INTO hue_avales (tipo, concepto, entidad, importe, obra_id, fecha_vencimiento, estado) VALUES (?,?,?,?,?,?,?)")
        ->execute(['fianza', 'Fianza 5% obra Rambla Nova', 'CaixaBank', round(((float)$ob1Row['importe_contratado']) * 0.05, 2), $ob1, $rel('+45 days'), 'activo']);
    $pdo->prepare("INSERT INTO hue_avales (tipo, concepto, entidad, importe, obra_id, fecha_vencimiento, estado) VALUES (?,?,?,?,?,?,?)")
        ->execute(['aval', 'Aval de obra local El Serrallo (devuelto)', 'Banc Sabadell', 4300.00, $ob4, $rel('-30 days'), 'liberado']);

    // ── Notificaciones ───────────────────────────────────────────────────────
    $not = $pdo->prepare("INSERT INTO hue_notificaciones (user_id, tipo, titulo, mensaje, link) VALUES (1,?,?,?,?)");
    $not->execute(['alerta', 'Cobro vencido', 'Liquidación final del local El Serrallo (26.015,00 €) lleva 15 días vencida.', 'router.php?view=hue_tesoreria&est=vencido']);
    $not->execute(['info', 'Certificación pendiente de facturar', "CERT-$Y-0003 del baño Casals: emítela en la facturación del core.", 'router.php?view=hue_certificaciones&est=emitida']);

    // ── Numeración: continuar las series sembradas ───────────────────────────
    $num = $pdo->prepare("INSERT OR REPLACE INTO hue_numeracion (prefijo, anio, ultimo) VALUES (?,?,?)");
    foreach ([['PRE', 5], ['OBR', 4], ['OC', 4], ['CERT', 3], ['INC', 2]] as [$pfx, $ult]) {
        $num->execute([$pfx, $Y, $ult]);
    }

    $pdo->commit();
    error_log('[huerta_erp seed] demo sembrada (parte 2)');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('[huerta_erp seed] ERROR parte 2: ' . $e->getMessage());
}
} // fin guard parte 2

// ── Recuento de validación (integridad de enlaces) ──────────────────────────
try {
    $cnt = static fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();
    $resumen = [
        'clientes'        => $cnt('SELECT COUNT(*) FROM clients'),
        'obras'           => $cnt('SELECT COUNT(*) FROM hue_obras'),
        'presupuestos'    => $cnt('SELECT COUNT(*) FROM hue_presupuestos'),
        'certificaciones' => $cnt('SELECT COUNT(*) FROM hue_certificaciones'),
        'costes'          => $cnt('SELECT COUNT(*) FROM hue_costes'),
        'partes'          => $cnt('SELECT COUNT(*) FROM hue_partes'),
        'cobros'          => $cnt("SELECT COUNT(*) FROM hue_tesoreria WHERE tipo = 'cobro'"),
        'trabajadores'    => $cnt('SELECT COUNT(*) FROM hue_trabajadores'),
    ];
    $huerfanos = $cnt('SELECT COUNT(*) FROM hue_obras o LEFT JOIN clients c ON c.id = o.client_id WHERE c.id IS NULL')
               + $cnt('SELECT COUNT(*) FROM hue_presupuestos p LEFT JOIN clients c ON c.id = p.client_id WHERE c.id IS NULL')
               + $cnt('SELECT COUNT(*) FROM hue_certificaciones x LEFT JOIN hue_obras o ON o.id = x.obra_id WHERE o.id IS NULL')
               + $cnt('SELECT COUNT(*) FROM hue_costes x LEFT JOIN hue_obras o ON o.id = x.obra_id WHERE o.id IS NULL')
               + $cnt('SELECT COUNT(*) FROM hue_partes x LEFT JOIN hue_obras o ON o.id = x.obra_id WHERE o.id IS NULL');
    error_log('[huerta_erp seed] recuento ' . json_encode($resumen) . ' · huérfanos ' . $huerfanos);
} catch (Throwable $e) {
    error_log('[huerta_erp seed] recuento no disponible: ' . $e->getMessage());
}
