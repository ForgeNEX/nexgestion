<?php
/**
 * GOOGLE BUSINESS · Seed de demo SOLO para el preview de /workspace (OLA 1C).
 * Lo dispara db.php tras instalar el esquema. Guard de idempotencia por FILA
 * CONCRETA: la cuenta con google_email 'agencia@inteligenciasevilla.com' (NO
 * por COUNT: conviven datos de prueba de otros agentes en la BD viva).
 *
 * Siembra: 3-4 clientes core, 3 cuentas (agencia conectada / oauth expirada /
 * manual), 6 fichas españolas con completitudes variadas, horarios + especiales,
 * 10 posts (estados variados, programados a futuro, 1 error), 16 fotos SVG a
 * disco + 2 sugeridas, 24 reseñas, 8 preguntas (2 FAQ), keywords + 75 días de
 * rankings, competidores + 10 semanas de historial, radar (config, 1 run,
 * alertas, recomendaciones), tareas de la cuenta manual y 90 días de métricas
 * por ficha con estacionalidad semanal. Fechas SIEMPRE relativas a date() de
 * PHP; ids SIEMPRE por lastInsertId.
 */

/** @var PDO $pdo */
if (!isset($pdo) || !$pdo instanceof PDO) return;

// ── Guard de idempotencia (fila concreta, nunca COUNT) ──────────────────────
$st = $pdo->prepare('SELECT id FROM gb_cuentas WHERE google_email = ?');
$st->execute(['agencia@inteligenciasevilla.com']);
if ($st->fetchColumn()) return;

try {
    $GLOBALS['pdo'] = $pdo;
    require_once __DIR__ . '/../includes/helpers.php'; // gb_svg_placeholder, gb_completitud_refresh…

    mt_srand(42); // determinismo razonable del seed

    $ahora = date('Y-m-d H:i:s');
    $hoy   = date('Y-m-d');
    // Fecha relativa: $d(-30) = hace 30 días; $dt(-30,'10:15') con hora.
    $d  = function (int $dias): string { return date('Y-m-d', strtotime(($dias >= 0 ? '+' : '') . $dias . ' days')); };
    $dt = function (int $dias, string $hora = '10:00') use ($d): string { return $d($dias) . ' ' . $hora . ':00'; };

    // ── 4 clientes demo en la tabla core `clients` (solo los que falten) ─────
    $clientCols = [];
    foreach ($pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $clientCols[] = $c['name'];
    }
    $clientesDemo = [
        ['name' => 'Grupo Hostelero Triana SL',            'email' => 'gerencia@grupotriana.es',    'phone' => '954 271 803', 'nif' => 'B90218475'],
        ['name' => 'Laura Medina — Guau Peluquería Canina','email' => 'laura@guaupeluqueria.es',    'phone' => '655 402 187', 'nif' => '28714503V'],
        ['name' => 'Clínica Dental Sonrisalud SL',         'email' => 'admin@sonrisalud.es',        'phone' => '954 118 462', 'nif' => 'B41902317'],
        ['name' => 'Grupo Vidal Hermanos SL',              'email' => 'oficina@grupovidalhnos.es',  'phone' => '954 630 259', 'nif' => 'B91554208'],
    ];
    $cli = []; // índice 0..3 → id real
    $stCli = $pdo->prepare('SELECT id FROM clients WHERE name = ?');
    foreach ($clientesDemo as $i => $c) {
        $stCli->execute([$c['name']]);
        $cid = $stCli->fetchColumn();
        if (!$cid) {
            $cols = []; $vals = [];
            foreach (['name', 'email', 'phone', 'nif'] as $k) {
                if (in_array($k, $clientCols, true)) { $cols[] = $k; $vals[] = $c[$k]; }
            }
            if (in_array('created_at', $clientCols, true)) { $cols[] = 'created_at'; $vals[] = $ahora; }
            $pdo->prepare('INSERT INTO clients (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                ->execute($vals);
            $cid = $pdo->lastInsertId();
        }
        $cli[$i] = (int)$cid;
    }

    // ── 3 cuentas: agencia conectada · oauth expirada · manual ──────────────
    $insCuenta = $pdo->prepare('INSERT INTO gb_cuentas
        (nombre, metodo, google_email, cliente_id, grupo_ubicaciones, estado, token_expira, ultimo_sync, notas, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)');

    $insCuenta->execute(['Agencia Inteligencia Sevilla', 'agencia', 'agencia@inteligenciasevilla.com', null,
        'Clientes Inteligencia Sevilla', 'conectada', $dt(45, '09:00'), $dt(0, '08:30'),
        'Cuenta de administrador de agencia: gestiona las fichas de varios clientes del CRM.', $dt(-140, '11:20'), $ahora]);
    $ctaAgencia = (int)$pdo->lastInsertId();

    $insCuenta->execute(['Azahar Inmobiliaria (OAuth)', 'oauth', 'gerencia@azaharinmobiliaria.es', $cli[3],
        null, 'expirada', $dt(-12, '10:00'), $dt(-14, '09:05'),
        'El cliente autorizó con su propia cuenta Google; el token caducó y hay que reconectar.', $dt(-90, '17:40'), $ahora]);
    $ctaOauth = (int)$pdo->lastInsertId();

    $insCuenta->execute(['Talleres Vidal (manual)', 'manual', 'talleresvidal.sevilla@gmail.com', $cli[3],
        null, 'manual', null, null,
        'Sin acceso API: los cambios se aplican a mano en Google y se controlan con tareas.', $dt(-60, '12:10'), $ahora]);
    $ctaManual = (int)$pdo->lastInsertId();

    // Log de sincronizaciones creíble
    $insSync = $pdo->prepare('INSERT INTO gb_sync_log (cuenta_id, fecha, tipo, resultado, detalle) VALUES (?,?,?,?,?)');
    $insSync->execute([$ctaAgencia, $dt(-7, '08:30'), 'sync', 'ok', 'Sincronización completa: 4 fichas, 3 reseñas nuevas.']);
    $insSync->execute([$ctaAgencia, $dt(-1, '08:30'), 'sync', 'ok', 'Sincronización completa: 4 fichas, 1 reseña nueva.']);
    $insSync->execute([$ctaAgencia, $dt(0, '08:30'), 'sync', 'ok', 'Sincronización completa: sin cambios remotos.']);
    $insSync->execute([$ctaOauth, $dt(-14, '09:05'), 'sync', 'ok', 'Sincronización completa: 1 ficha.']);
    $insSync->execute([$ctaOauth, $dt(-12, '09:05'), 'sync', 'error', 'Token caducado: Google devolvió invalid_grant. Reconectar la cuenta.']);

    // ── 6 fichas españolas (completitudes variadas por diseño de datos) ─────
    $insListing = $pdo->prepare('INSERT INTO gb_listings
        (cuenta_id, cliente_id, nombre, direccion, telefono, categoria_principal, categorias_secundarias, web,
         descripcion, atributos, zona_servicio, verificado, estado, completitud, tono_marca, idioma_respuesta, modo_ia,
         created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,0,?,?,?,?,?)');

    $descGuau = 'Peluquería canina en el corazón del barrio de la Feria: baño, corte a tijera, stripping y deslanado '
        . 'para todas las razas. Trabajamos con cita previa, productos hipoalergénicos y mucho cariño. Más de 10 años '
        . 'cuidando a los peludos de Sevilla.';
    $descDental = 'Clínica dental familiar en Nervión: odontología general, implantes, ortodoncia invisible y estética '
        . 'dental. Primera consulta y diagnóstico gratuitos, financiación a medida y tecnología de escaneado 3D. '
        . 'Tu sonrisa, en manos de un equipo con más de 20 años de experiencia.';
    $descTraina = 'Cocina marinera de mercado en Triana: pescaíto frito, arroces, atún de almadraba y guisos de siempre '
        . 'junto al puente. Terraza con vistas, carta de vinos andaluces y menú del día entre semana. Reserva tu mesa '
        . 'y ven a disfrutar del sabor del río.';
    $descAlameda = 'Café de especialidad, desayunos y repostería casera en plena Alameda de Hércules.';

    $insListing->execute([$ctaAgencia, $cli[1], 'Guau Peluquería Canina', 'Calle Feria 84, 41003 Sevilla', '954 372 158',
        'Peluquería canina', json_encode(['Centro de estética']), 'https://guaupeluqueriacanina.es',
        $descGuau, json_encode(['cita_previa', 'tarjeta', 'mascotas', 'accesible']), 'Sevilla capital y Aljarafe',
        1, 'activa', 'cercano', 'es', 'auto', $dt(-140, '11:30'), $ahora]);
    $L1 = (int)$pdo->lastInsertId();

    $insListing->execute([$ctaAgencia, $cli[0], 'Café de la Alameda', 'Alameda de Hércules 27, 41002 Sevilla', '955 810 264',
        'Cafetería', json_encode(['Panadería']), null,
        $descAlameda, json_encode(['terraza', 'wifi']), null,
        1, 'activa', 'cercano', 'es', 'aprobar', $dt(-120, '10:05'), $ahora]);
    $L2 = (int)$pdo->lastInsertId();

    $insListing->execute([$ctaAgencia, $cli[2], 'Clínica Dental Sonrisalud', 'Avenida de Eduardo Dato 19, 41005 Sevilla', '954 118 462',
        'Clínica dental', json_encode(['Centro de estética']), 'https://sonrisalud.es',
        $descDental, json_encode(['cita_previa', 'accesible', 'tarjeta']), null,
        1, 'activa', 'formal', 'es', 'aprobar', $dt(-130, '09:45'), $ahora]);
    $L3 = (int)$pdo->lastInsertId();

    $insListing->execute([$ctaAgencia, $cli[0], 'Restaurante La Traíña', 'Calle Betis 52, 41010 Sevilla', '954 337 921',
        'Restaurante', json_encode(['Bar de tapas']), 'https://latraina.es',
        $descTraina, json_encode(['terraza', 'tarjeta', 'wifi', 'accesible']), null,
        1, 'activa', 'comercial', 'es', 'aprobar', $dt(-110, '13:15'), $ahora]);
    $L4 = (int)$pdo->lastInsertId();

    $insListing->execute([$ctaOauth, $cli[3], 'Inmobiliaria Azahar', 'Calle Asunción 8, 41011 Sevilla', null,
        'Inmobiliaria', json_encode([]), 'https://azaharinmobiliaria.es',
        null, json_encode(['tarjeta']), 'Sevilla, Los Remedios y Triana',
        0, 'pendiente', 'formal', 'es', 'aprobar', $dt(-88, '17:50'), $ahora]);
    $L5 = (int)$pdo->lastInsertId();

    $insListing->execute([$ctaManual, $cli[3], 'Talleres Vidal Hermanos', 'Polígono Store, Calle A nave 14, 41008 Sevilla', '954 630 259',
        'Taller mecánico', json_encode(['Electricista']), null,
        'Taller mecánico multimarca: mantenimiento, frenos, neumáticos y pre-ITV.', json_encode(['tarjeta', 'recogida']), null,
        1, 'activa', 'cercano', 'es', 'aprobar', $dt(-58, '12:20'), $ahora]);
    $L6 = (int)$pdo->lastInsertId();

    $fichas = [$L1, $L2, $L3, $L4, $L5, $L6];

    // ── Horarios semanales (0=lunes … 6=domingo) ────────────────────────────
    $insHor = $pdo->prepare('INSERT INTO gb_horarios (listing_id, dia, cerrado, apertura1, cierre1, apertura2, cierre2)
        VALUES (?,?,?,?,?,?,?)');
    $horarios = [
        // peluquería: L-V partido, S mañana, D cerrado
        $L1 => [[0, 0, '09:30', '13:30', '17:00', '20:00'], [1, 0, '09:30', '13:30', '17:00', '20:00'], [2, 0, '09:30', '13:30', '17:00', '20:00'], [3, 0, '09:30', '13:30', '17:00', '20:00'], [4, 0, '09:30', '13:30', '17:00', '20:00'], [5, 0, '10:00', '14:00', null, null], [6, 1, null, null, null, null]],
        // cafetería: todos los días desde temprano
        $L2 => [[0, 0, '08:00', '21:00', null, null], [1, 0, '08:00', '21:00', null, null], [2, 0, '08:00', '21:00', null, null], [3, 0, '08:00', '21:00', null, null], [4, 0, '08:00', '22:30', null, null], [5, 0, '09:00', '22:30', null, null], [6, 0, '09:00', '15:00', null, null]],
        // dental: L-J partido, V mañana, finde cerrado
        $L3 => [[0, 0, '09:00', '14:00', '16:00', '20:30'], [1, 0, '09:00', '14:00', '16:00', '20:30'], [2, 0, '09:00', '14:00', '16:00', '20:30'], [3, 0, '09:00', '14:00', '16:00', '20:30'], [4, 0, '09:00', '15:00', null, null], [5, 1, null, null, null, null], [6, 1, null, null, null, null]],
        // restaurante: cierra lunes, finde fuerte
        $L4 => [[0, 1, null, null, null, null], [1, 0, '13:00', '16:30', '20:00', '23:30'], [2, 0, '13:00', '16:30', '20:00', '23:30'], [3, 0, '13:00', '16:30', '20:00', '23:30'], [4, 0, '13:00', '17:00', '20:00', '00:30'], [5, 0, '13:00', '17:00', '20:00', '00:30'], [6, 0, '13:00', '17:30', null, null]],
        // inmobiliaria: oficina L-V
        $L5 => [[0, 0, '09:30', '14:00', '17:00', '20:00'], [1, 0, '09:30', '14:00', '17:00', '20:00'], [2, 0, '09:30', '14:00', '17:00', '20:00'], [3, 0, '09:30', '14:00', '17:00', '20:00'], [4, 0, '09:30', '14:00', null, null], [5, 1, null, null, null, null], [6, 1, null, null, null, null]],
        // taller: L-V, sábado mañana
        $L6 => [[0, 0, '08:00', '14:00', '15:30', '19:00'], [1, 0, '08:00', '14:00', '15:30', '19:00'], [2, 0, '08:00', '14:00', '15:30', '19:00'], [3, 0, '08:00', '14:00', '15:30', '19:00'], [4, 0, '08:00', '15:00', null, null], [5, 0, '09:00', '13:00', null, null], [6, 1, null, null, null, null]],
    ];
    foreach ($horarios as $lid => $rows) {
        foreach ($rows as $r) {
            $insHor->execute([$lid, $r[0], $r[1], $r[2], $r[3], $r[4], $r[5]]);
        }
    }

    // Horarios especiales: 1 pasado confirmado, 2 futuros (uno propuesto sin confirmar)
    $insHorEsp = $pdo->prepare('INSERT INTO gb_horarios_especiales
        (listing_id, fecha, nombre, cerrado, apertura, cierre, confirmado, created_at) VALUES (?,?,?,?,?,?,?,?)');
    $insHorEsp->execute([$L1, $d(-35), 'Cierre por feria del barrio', 1, null, null, 1, $dt(-40, '10:00')]);
    $insHorEsp->execute([$L1, $d(18), 'Festivo local', 1, null, null, 1, $dt(-3, '12:00')]);
    $insHorEsp->execute([$L4, $d(18), 'Festivo — solo comidas', 0, '13:00', '17:30', 1, $dt(-3, '12:05')]);
    $insHorEsp->execute([$L2, $d(25), 'Vacaciones de verano (propuesto)', 1, null, null, 0, $ahora]);

    // ── Fotos: SVGs reales a disco (16 subidas + 2 sugeridas) ───────────────
    $insFoto = $pdo->prepare('INSERT INTO gb_fotos
        (listing_id, categoria, path, filename, mime, size, estado, fecha_programada, fecha_subida, origen, sugerida_por, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $moduloDir = dirname(__DIR__);
    $fotoIds = []; // lid => [ids]
    $mkFoto = function (int $lid, string $cat, string $texto, string $color, string $estado = 'subida', string $origen = 'seed', ?string $sugeridaPor = null, int $diasAtras = 20) use ($insFoto, $pdo, $moduloDir, $dt, &$fotoIds): int {
        $path = gb_svg_placeholder($texto, $color);
        if ($path === null) return 0;
        $abs  = $moduloDir . '/' . $path;
        $insFoto->execute([$lid, $cat, $path, basename($abs), 'image/svg+xml', (int)@filesize($abs),
            $estado, null, $estado === 'subida' ? $dt(-$diasAtras, '12:00') : null,
            $origen, $sugeridaPor, $dt(-$diasAtras, '12:00')]);
        $id = (int)$pdo->lastInsertId();
        $fotoIds[$lid][] = $id;
        return $id;
    };
    // Guau (4)
    $mkFoto($L1, 'logo', 'Guau Peluquería Canina', '#f59e0b', 'subida', 'seed', null, 130);
    $mkFoto($L1, 'portada', 'Bienvenidos a Guau', '#f97316', 'subida', 'seed', null, 120);
    $mkFoto($L1, 'interior', 'Sala de baño y secado', '#14b8a6', 'subida', 'seed', null, 45);
    $mkFoto($L1, 'productos', 'Corte a tijera · antes y después', '#8b5cf6', 'subida', 'seed', null, 12);
    // Café de la Alameda (3)
    $mkFoto($L2, 'portada', 'Café de la Alameda', '#92400e', 'subida', 'seed', null, 100);
    $mkFoto($L2, 'interior', 'Nuestra barra y terraza', '#b45309', 'subida', 'seed', null, 70);
    $mkFoto($L2, 'productos', 'Tarta de zanahoria casera', '#dc2626', 'subida', 'seed', null, 9);
    // Sonrisalud (3)
    $mkFoto($L3, 'logo', 'Clínica Sonrisalud', '#0ea5e9', 'subida', 'seed', null, 125);
    $mkFoto($L3, 'interior', 'Gabinete dental 2', '#06b6d4', 'subida', 'seed', null, 80);
    $mkFoto($L3, 'equipo', 'Equipo médico Sonrisalud', '#6366f1', 'subida', 'seed', null, 30);
    // La Traíña (4)
    $mkFoto($L4, 'portada', 'Restaurante La Traíña', '#1d4ed8', 'subida', 'seed', null, 95);
    $mkFoto($L4, 'interior', 'Terraza sobre el Guadalquivir', '#0369a1', 'subida', 'seed', null, 60);
    $mkFoto($L4, 'productos', 'Atún de almadraba a la brasa', '#be123c', 'subida', 'seed', null, 15);
    $mkFoto($L4, 'productos', 'Arroz marinero para dos', '#ea580c', 'subida', 'seed', null, 6);
    // Azahar (1)
    $mkFoto($L5, 'portada', 'Inmobiliaria Azahar', '#16a34a', 'subida', 'seed', null, 85);
    // Talleres Vidal (1)
    $mkFoto($L6, 'portada', 'Talleres Vidal Hermanos', '#334155', 'subida', 'seed', null, 50);
    // 2 sugeridas por otro módulo (gestion_obras)
    $mkFoto($L5, 'productos', 'Obra entregada: piso en Los Remedios', '#059669', 'sugerida', 'sugerencia', 'gestion_obras', 4);
    $mkFoto($L5, 'productos', 'Reforma integral calle Asunción', '#0d9488', 'sugerida', 'sugerencia', 'gestion_obras', 4);

    // ── Posts (10: publicados, borrador, programados a futuro, 1 error) ─────
    $insPost = $pdo->prepare('INSERT INTO gb_posts
        (listing_id, tipo, titulo, texto, imagen_path, boton, boton_url, fecha_inicio, fecha_fin,
         fecha_programada, fecha_publicado, estado, error_msg, origen_ia, grupo_uuid, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $pathFoto = function (int $lid, int $idx) use ($pdo, $fotoIds): ?string {
        $id = $fotoIds[$lid][$idx] ?? null;
        if (!$id) return null;
        $st = $pdo->prepare('SELECT path FROM gb_fotos WHERE id = ?');
        $st->execute([$id]);
        return $st->fetchColumn() ?: null;
    };
    $uuidLote = sprintf('%08x-%04x-%04x-%04x-%012x', mt_rand(0, 0xffffffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffffffff));

    $insPost->execute([$L1, 'novedad', 'Nuevo servicio de deslanado de verano',
        'Llega el calor y tu peludo lo nota: estrenamos servicio de deslanado y baño refrescante con productos hipoalergénicos. ¡Pide tu cita!',
        $pathFoto($L1, 3), 'reservar', 'https://guaupeluqueriacanina.es/citas', null, null,
        null, $dt(-10, '10:30'), 'publicado', null, 0, null, $dt(-11, '18:00'), $dt(-10, '10:30')]);
    $insPost->execute([$L1, 'oferta', '-20% en el primer baño con corte',
        'Si aún no nos conoces, tu perro tiene un 20% de descuento en su primer baño con corte a tijera. Válido pidiendo cita esta quincena.',
        null, 'llamar', null, $d(-3), $d(11),
        null, $dt(-3, '09:15'), 'publicado', null, 1, null, $dt(-4, '13:00'), $dt(-3, '09:15')]);
    $insPost->execute([$L1, 'novedad', 'Consejos para el paseo con calor',
        'Borrador: hilo de consejos para pasear a tu perro en verano (horarios, hidratación, almohadillas).',
        null, 'ninguno', null, null, null,
        null, null, 'borrador', null, 1, null, $dt(-1, '17:20'), $dt(-1, '17:20')]);
    $insPost->execute([$L2, 'novedad', 'Nuevos desayunos de temporada',
        'Estrenamos carta de desayunos: tostas de aguacate, bowls de fruta y nuestro café de especialidad recién tostado. Te esperamos en la Alameda.',
        $pathFoto($L2, 2), 'mas_info', 'https://maps.google.com', null, null,
        null, $dt(-21, '08:45'), 'publicado', null, 0, $uuidLote, $dt(-22, '19:00'), $dt(-21, '08:45')]);
    $insPost->execute([$L2, 'evento', 'Cata de cafés de origen',
        'Cata guiada de tres orígenes (Etiopía, Colombia y Brasil) con nuestro barista. Plazas limitadas, reserva la tuya.',
        null, 'reservar', 'https://maps.google.com', $d(9), $d(9),
        $dt(4, '09:00'), null, 'programado', null, 0, null, $dt(-2, '11:30'), $dt(-2, '11:30')]);
    $insPost->execute([$L3, 'novedad', 'Escáner intraoral 3D: adiós a los moldes',
        'Incorporamos escáner intraoral 3D: ortodoncia y prótesis sin moldes incómodos, con resultados más precisos desde la primera visita.',
        $pathFoto($L3, 1), 'mas_info', 'https://sonrisalud.es/tecnologia', null, null,
        null, $dt(-30, '12:00'), 'publicado', null, 0, null, $dt(-31, '09:30'), $dt(-30, '12:00')]);
    $insPost->execute([$L3, 'oferta', 'Blanqueamiento dental -25% en septiembre',
        'Programado: campaña de vuelta al trabajo con blanqueamiento LED al 25% de descuento y revisión incluida.',
        null, 'llamar', null, $d(45), $d(75),
        $dt(45, '10:00'), null, 'programado', null, 1, null, $dt(-5, '16:40'), $dt(-5, '16:40')]);
    $insPost->execute([$L4, 'oferta', 'Menú marinero de mediodía por 18,50 €',
        'De martes a viernes, menú marinero con entrante, pescaíto del día, postre y bebida por 18,50 €. Reserva tu mesa en la terraza.',
        $pathFoto($L4, 2), 'reservar', 'https://latraina.es/reservas', $d(-7), $d(23),
        null, $dt(-7, '12:30'), 'publicado', null, 0, $uuidLote, $dt(-8, '20:10'), $dt(-7, '12:30')]);
    $insPost->execute([$L4, 'evento', 'Noche de flamenco en la terraza',
        'Cena con espectáculo flamenco en directo junto al Guadalquivir. Menú cerrado con maridaje de vinos andaluces.',
        null, 'reservar', 'https://latraina.es/reservas', $d(16), $d(16),
        $dt(2, '18:00'), null, 'programado', null, 0, null, $dt(-1, '10:50'), $dt(-1, '10:50')]);
    $insPost->execute([$L5, 'novedad', 'Nueva promoción de pisos en Los Remedios',
        'Publicamos en exclusiva una promoción de 12 viviendas reformadas en Los Remedios. Visitas con cita previa.',
        null, 'mas_info', 'https://azaharinmobiliaria.es/promociones', null, null,
        $dt(-6, '09:00'), null, 'error', 'No se pudo publicar: el token de la cuenta está caducado (invalid_grant). Reconecta la cuenta y reintenta.',
        0, null, $dt(-6, '08:00'), $dt(-6, '09:00')]);

    // ── Reseñas (24: mitad respondidas; alguna 1-2★ sin responder) ──────────
    $insRev = $pdo->prepare('INSERT INTO gb_reviews
        (listing_id, autor, rating, texto, fecha, respondida, respuesta, fecha_respuesta, origen_respuesta, ticket_id, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,NULL,?)');
    // [lid, autor, rating, texto, díasAtrás, respuesta|null, origen, díasRespuesta]
    $reviews = [
        [$L1, 'Marta G.', 5, 'Cuidan a mi caniche como si fuera suyo. El corte a tijera es de otro nivel.', 55, 'Mil gracias, Marta. ¡Bombón siempre es bienvenido! 🐩', 'manual', 54],
        [$L1, 'José Antonio R.', 5, 'Muy profesionales con mi westie, que no es fácil. Repetiremos seguro.', 40, 'Gracias, José Antonio. Con paciencia y premios, ¡todo sale! Os esperamos pronto.', 'auto', 40],
        [$L1, 'Pilar N.', 4, 'Buen servicio y trato, aunque tuve que esperar un poco el día de la recogida.', 27, 'Gracias por avisarnos, Pilar: reforzamos las tardes de viernes para que no vuelva a pasar.', 'ia', 26],
        [$L1, 'Sergio M.', 5, 'El deslanado de verano le ha venido genial a mi pastor alemán.', 12, 'Gracias, Sergio. ¡A Rex le espera el baño refrescante cuando quiera!', 'auto', 12],
        [$L1, 'Raquel V.', 2, 'Pedí un corte concreto y no quedó como esperaba. Salí decepcionada.', 5, null, null, null],
        [$L1, 'Andrés P.', 5, 'Local impecable y mucho cariño con los animales.', 3, null, null, null],
        [$L1, 'Lourdes T.', 4, 'Muy contenta con el resultado, precios razonables.', 1, null, null, null],
        [$L2, 'Claudia F.', 5, 'El mejor flat white de la Alameda y la tarta de zanahoria es adictiva.', 34, '¡Gracias, Claudia! La receta de la tarta es de la abuela del dueño... secreto de la casa. ☕', 'manual', 33],
        [$L2, 'Iván S.', 4, 'Buen café de especialidad. La terraza se llena rápido los domingos.', 20, 'Gracias, Iván. Los domingos abrimos a las 9: ¡madrugar tiene premio!', 'ia', 19],
        [$L2, 'Nerea L.', 5, 'Sitio perfecto para trabajar entre semana, wifi rápido y buena música.', 8, null, null, null],
        [$L2, 'Paco D.', 1, 'Veinte minutos esperando en barra y nadie me atendió. Muy mala gestión.', 4, null, null, null],
        [$L3, 'Rosario Q.', 5, 'Me hicieron un implante y no sentí ni molestias. Trato exquisito.', 60, 'Muchas gracias por su confianza, Rosario. Quedamos a su disposición para las revisiones.', 'manual', 58],
        [$L3, 'Álvaro B.', 5, 'La ortodoncia invisible de mi hija va fenomenal. Muy serios con las citas.', 33, 'Gracias, Álvaro. Seguiremos el plan de su hija con el mismo rigor hasta el final del tratamiento.', 'manual', 32],
        [$L3, 'Encarni J.', 4, 'Buena clínica, aunque el parking por la zona es complicado.', 15, 'Gracias por su reseña. Recuerde que tenemos acuerdo con el parking de Eduardo Dato (1 h gratuita).', 'ia', 14],
        [$L3, 'Talia W.', 3, 'El tratamiento bien, pero me cambiaron la cita dos veces.', 6, null, null, null],
        [$L4, 'Curro M.', 5, 'El atún de almadraba es espectacular y la terraza, un lujo al atardecer.', 44, '¡Gracias, Curro! El atún nos llega directo de Barbate. Os esperamos en la próxima marea.', 'manual', 43],
        [$L4, 'Beatriz H.', 5, 'Arroz marinero de 10 y servicio muy atento con los niños.', 29, 'Mil gracias, Beatriz. ¡La cuchara de los pequeños siempre lista!', 'manual', 28],
        [$L4, 'Guillermo Z.', 4, 'Muy buen pescaíto. Los sábados conviene reservar con antelación.', 17, 'Gracias, Guillermo. Cierto: el fin de semana volamos. La reserva online tarda un minuto.', 'ia', 16],
        [$L4, 'Olga C.', 2, 'Esperamos 50 minutos con reserva hecha. La comida bien, la organización no.', 7, null, null, null],
        [$L4, 'Dani R.', 5, 'Menú del día completísimo por lo que cuesta.', 2, null, null, null],
        [$L5, 'Federico A.', 4, 'Nos ayudaron a vender el piso en tres semanas. Buena comunicación.', 21, 'Gracias, Federico. Ha sido un placer acompañaros en la venta.', 'manual', 20],
        [$L5, 'Miriam O.', 1, 'Llamé tres veces por un piso anunciado y nadie devolvió la llamada.', 9, null, null, null],
        [$L6, 'Antonio J.', 5, 'Me solucionaron la pre-ITV en el día y a buen precio. Gente honrada.', 26, 'Gracias, Antonio. Aquí nos tienes para la próxima revisión.', 'manual', 25],
        [$L6, 'Vanesa E.', 4, 'Buen taller de confianza, aunque a veces cuesta pillar hueco.', 10, null, null, null],
    ];
    foreach ($reviews as $r) {
        [$lid, $autor, $rating, $texto, $dias, $resp, $origen, $diasResp] = $r;
        $insRev->execute([$lid, $autor, $rating, $texto, $dt(-$dias, '11:00'),
            $resp !== null ? 1 : 0, $resp, $resp !== null ? $dt(-(int)$diasResp, '13:30') : null,
            $origen, $dt(-$dias, '11:00')]);
    }

    // ── Preguntas (8, 2 FAQ propias) ────────────────────────────────────────
    $insPre = $pdo->prepare('INSERT INTO gb_preguntas
        (listing_id, autor, pregunta, fecha, respuesta, fecha_respuesta, origen_respuesta, es_faq, created_at)
        VALUES (?,?,?,?,?,?,?,?,?)');
    $insPre->execute([$L1, 'Cristina P.', '¿Atendéis a gatos o solo a perros?', $dt(-30, '10:00'),
        'De momento solo perros, pero podemos recomendarte una peluquería felina de confianza.', $dt(-29, '12:00'), 'manual', 0, $dt(-30, '10:00')]);
    $insPre->execute([$L1, '', '¿Trabajáis con cita previa?', $dt(-90, '09:00'),
        'Sí, siempre con cita previa: puedes reservar por teléfono o desde nuestra web en un minuto.', $dt(-90, '09:00'), 'manual', 1, $dt(-90, '09:00')]);
    $insPre->execute([$L2, 'Hugo M.', '¿Tenéis leche de avena?', $dt(-14, '17:20'),
        '¡Sí! Avena, soja y almendra sin coste extra.', $dt(-13, '08:30'), 'ia', 0, $dt(-14, '17:20')]);
    $insPre->execute([$L3, 'Sonia R.', '¿La primera consulta es realmente gratis?', $dt(-25, '11:10'),
        'Sí: la primera consulta con diagnóstico y plan de tratamiento no tiene coste ni compromiso.', $dt(-24, '09:45'), 'manual', 0, $dt(-25, '11:10')]);
    $insPre->execute([$L3, '', '¿Ofrecéis financiación de los tratamientos?', $dt(-80, '10:00'),
        'Sí, financiamos hasta en 36 meses sin intereses, con aprobación en la propia clínica.', $dt(-80, '10:00'), 'manual', 1, $dt(-80, '10:00')]);
    $insPre->execute([$L4, 'Petra K.', '¿Se puede reservar la terraza para grupos?', $dt(-11, '19:40'),
        'Sí, hasta 25 personas con menú cerrado. Escríbenos desde la web y te pasamos opciones.', $dt(-10, '10:15'), 'manual', 0, $dt(-11, '19:40')]);
    $insPre->execute([$L4, 'Ismael B.', '¿Hay opciones sin gluten?', $dt(-3, '13:25'), null, null, null, 0, $dt(-3, '13:25')]);
    $insPre->execute([$L6, 'Rocío S.', '¿Hacéis recogida del coche a domicilio?', $dt(-6, '09:50'), null, null, null, 0, $dt(-6, '09:50')]);

    // ── SEO: keywords de la ficha principal (Guau) + 75 días de rankings ────
    $insKw = $pdo->prepare('INSERT INTO gb_keywords
        (listing_id, keyword, volumen, tendencia, dificultad, viral, es_gap, estacional, posicion, posicion_anterior, origen, activo, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?,?)');
    $insRk = $pdo->prepare('INSERT INTO gb_rankings (keyword_id, fecha, posicion) VALUES (?,?,?)');
    $diasRank = 75;
    // [keyword, volumen, tendencia, dificultad, viral, gap, estacional, posInicio, posFin, origen]
    $keywords = [
        ['peluquería canina sevilla',        880, 'subiendo', 46, 0, 0, 0, 9,  3, 'manual'],
        ['peluquería canina sevilla centro', 260, 'subiendo', 32, 0, 0, 0, 12, 5, 'manual'],
        ['corte a tijera perro sevilla',     140, 'estable',  28, 0, 0, 0, 4,  4, 'manual'],
        ['deslanado perro sevilla',           90, 'subiendo', 22, 1, 0, 1, 18, 8, 'radar'],
        ['baño para perros sevilla',         320, 'bajando',  38, 0, 1, 0, 6, 11, 'radar'],
    ];
    $kwIds = [];
    foreach ($keywords as $k) {
        [$kw, $vol, $tend, $dif, $viral, $gap, $estac, $p0, $p1, $orig] = $k;
        $serie = [];
        for ($i = 0; $i < $diasRank; $i++) {
            $t = $i / max(1, $diasRank - 1);
            $pos = (int)round($p0 + ($p1 - $p0) * $t + mt_rand(-1, 1));
            $serie[] = max(1, min(30, $pos));
        }
        $posAct = $serie[$diasRank - 1];
        $posAnt = $serie[$diasRank - 2];
        $insKw->execute([$L1, $kw, $vol, $tend, $dif, $viral, $gap, $estac, $posAct, $posAnt, $orig, $dt(-$diasRank, '09:00'), $ahora]);
        $kid = (int)$pdo->lastInsertId();
        $kwIds[] = $kid;
        for ($i = 0; $i < $diasRank; $i++) {
            $insRk->execute([$kid, $d(-($diasRank - 1 - $i)), $serie[$i]]);
        }
    }

    // ── Competidores de la ficha principal + 10 semanas de historial ────────
    $insComp = $pdo->prepare('INSERT INTO gb_competidores
        (listing_id, nombre, categoria_principal, rating, num_reviews, posts_mes, completitud, distancia_km, keywords, atributos, detectado_auto, activo, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?,?)');
    $insCompH = $pdo->prepare('INSERT INTO gb_competidor_historial
        (competidor_id, fecha, rating, num_reviews, posts_mes, completitud) VALUES (?,?,?,?,?,?)');
    // [nombre, rating0, ratingFin, reviews0, reviewsFin, postsMes, completitud, km, kws, auto]
    $competidores = [
        ['Peluquería Canina Dogus',      4.4, 4.5, 96, 128, 3, 82, 0.9, ['peluquería canina sevilla', 'baño para perros sevilla'], 0],
        ['Estilo Can Macarena',          4.7, 4.7, 210, 226, 5, 91, 1.4, ['peluquería canina sevilla', 'corte a tijera perro sevilla'], 0],
        ['La Casita del Perro',          4.1, 4.0, 63, 66, 1, 58, 2.2, ['baño para perros sevilla'], 0],
        ['Peluquería Canina Triana Pets', 4.6, 4.8, 40, 74, 6, 87, 3.1, ['peluquería canina sevilla', 'deslanado perro sevilla'], 1],
    ];
    $semanas = 10;
    $compIds = [];
    foreach ($competidores as $c) {
        [$nom, $r0, $r1, $v0, $v1, $pm, $compl, $km, $kws, $auto] = $c;
        $insComp->execute([$L1, $nom, 'Peluquería canina', $r1, $v1, $pm, $compl, $km,
            json_encode($kws, JSON_UNESCAPED_UNICODE), json_encode(['cita_previa', 'tarjeta']), $auto,
            $dt(-($semanas * 7 + 3), '10:00'), $ahora]);
        $cid = (int)$pdo->lastInsertId();
        $compIds[] = $cid;
        for ($w = 0; $w < $semanas; $w++) {
            $t = $w / max(1, $semanas - 1);
            $rating  = round($r0 + ($r1 - $r0) * $t + mt_rand(-2, 2) / 100, 1);
            $reviews = (int)round($v0 + ($v1 - $v0) * $t);
            $insCompH->execute([$cid, $d(-7 * ($semanas - 1 - $w)), $rating, $reviews,
                max(0, $pm + mt_rand(-1, 1)), max(30, min(100, $compl + mt_rand(-3, 3)))]);
        }
    }

    // ── Radar: config para todas las fichas + 1 run histórico ───────────────
    $insRadar = $pdo->prepare('INSERT INTO gb_radar_config
        (listing_id, frecuencia, radio_km, zona, fuentes, max_competidores, ultimo_analisis) VALUES (?,?,?,?,?,?,?)');
    $zonas = [$L1 => 'Casco Antiguo y Macarena', $L2 => 'Alameda / Casco Antiguo', $L3 => 'Nervión',
              $L4 => 'Triana y Los Remedios', $L5 => 'Los Remedios', $L6 => 'Polígono Store / Carretera Amarilla'];
    foreach ($fichas as $lid) {
        $insRadar->execute([$lid, $lid === $L1 ? 'semanal' : ($lid === $L6 ? 'manual' : 'semanal'),
            $lid === $L5 ? 3.0 : 5.0, $zonas[$lid], json_encode(['ia_web']), 8,
            $lid === $L1 ? $dt(-6, '07:30') : null]);
    }
    $pdo->prepare('INSERT INTO gb_radar_runs (listing_id, fecha, fuente, resumen, num_alertas, num_recomendaciones) VALUES (?,?,?,?,?,?)')
        ->execute([$L1, $dt(-6, '07:30'), 'ia_web',
            'Análisis semanal de Guau Peluquería Canina: tu posición media sube de 9,4 a 6,2 en las 5 keywords vigiladas. '
            . '«Triana Pets» crece con fuerza (+34 reseñas en 10 semanas y 6 posts/mes): vigílalo de cerca. Detectada la keyword '
            . 'estacional «deslanado perro sevilla» en plena subida de verano — ya posicionas 8º y puedes entrar en el top 3 publicando '
            . 'contenido específico. Tienes 1 reseña de 2★ sin responder que penaliza tu ratio de respuesta (86%).',
            2, 4]);

    // ── Alertas (3 no leídas + 3 leídas) ────────────────────────────────────
    $insAl = $pdo->prepare('INSERT INTO gb_alertas (listing_id, tipo, titulo, detalle, prioridad, leida, created_at) VALUES (?,?,?,?,?,?,?)');
    $insAl->execute([$L1, 'competidor', 'Triana Pets suma +18% de reseñas este mes',
        'El competidor «Peluquería Canina Triana Pets» pasó de 62 a 74 reseñas en cuatro semanas y publica 6 posts/mes.', 'alta', 0, $dt(-6, '07:31')]);
    $insAl->execute([$L1, 'review', 'Reseña de 2★ sin responder desde hace 5 días',
        'Raquel V. valoró con 2★ el resultado de un corte. Responder rápido reduce el impacto en la nota media.', 'alta', 0, $dt(-4, '09:00')]);
    $insAl->execute([$L5, 'sistema', 'Token de la cuenta caducado: fichas sin sincronizar',
        'La cuenta «Azahar Inmobiliaria (OAuth)» tiene el token caducado desde hace 12 días y un post quedó en error.', 'alta', 0, $dt(-11, '09:10')]);
    $insAl->execute([$L1, 'keyword', '«deslanado perro sevilla» entra en tendencia',
        'Keyword estacional de verano detectada en subida. Ya posicionas 8º: una publicación específica puede llevarte al top 3.', 'media', 1, $dt(-6, '07:31')]);
    $insAl->execute([$L4, 'horario', 'Festivo próximo sin horario confirmado',
        'Hay un festivo local dentro de 18 días. Confirma el horario especial para evitar el aviso «puede variar» en Google.', 'media', 1, $dt(-8, '08:00')]);
    $insAl->execute([$L2, 'review', 'Reseña de 1★ recibida en Café de la Alameda',
        'Paco D. reporta 20 minutos de espera en barra sin atención. Valora crear un ticket y responder con disculpa.', 'media', 1, $dt(-4, '10:20')]);

    // ── Recomendaciones (7, estados y puntuaciones variadas) ────────────────
    $insReco = $pdo->prepare('INSERT INTO gb_recomendaciones
        (listing_id, tipo, titulo, detalle, prioridad, puntuacion, keyword_id, estado, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?)');
    $insReco->execute([$L1, 'keyword', 'Ataca «deslanado perro sevilla» esta semana',
        'Keyword estacional en subida (posición 8). Publica un post con fotos del servicio y añádela a la descripción.', 1, 92, $kwIds[3], 'nueva', $dt(-6, '07:32'), $ahora]);
    $insReco->execute([$L1, 'review', 'Responde la reseña de 2★ de Raquel V.',
        'Una respuesta empática en menos de 48 h recupera clientes y mejora tu ratio de respuesta (ahora 86%).', 1, 88, null, 'nueva', $dt(-4, '09:05'), $ahora]);
    $insReco->execute([$L1, 'post', 'Publica el «antes y después» del corte a tijera',
        'Los posts con fotos de resultados duplican los clics. Tienes material reciente en la galería de trabajos.', 2, 74, null, 'post', $dt(-6, '07:32'), $ahora]);
    $insReco->execute([$L2, 'foto', 'Sube fotos del interior renovado',
        'La última foto de interior tiene 70 días. Los negocios con fotos frescas reciben un 35% más de peticiones de ruta.', 2, 66, null, 'nueva', $dt(-6, '07:35'), $ahora]);
    $insReco->execute([$L4, 'atributo', 'Añade el atributo «Admite mascotas» en la terraza',
        'Tres competidores de Triana lo tienen activo y aparece como filtro de búsqueda en Maps.', 2, 61, null, 'tarea', $dt(-9, '10:00'), $ahora]);
    $insReco->execute([$L5, 'categoria', 'Añade «Asesoría fiscal» como categoría secundaria',
        'Ofreces gestión de plusvalías y herencias: la categoría secundaria amplía las búsquedas en las que apareces.', 3, 45, null, 'descartada', $dt(-20, '11:00'), $ahora]);
    $insReco->execute([$L3, 'horario', 'Publica el horario de agosto con antelación',
        'El año pasado hubo preguntas sobre cierres de verano. Un horario especial confirmado evita reseñas negativas.', 3, 52, null, 'hecha', $dt(-15, '09:30'), $ahora]);

    // ── Tareas pendientes de la cuenta manual (Talleres Vidal) ──────────────
    $insTarea = $pdo->prepare('INSERT INTO gb_tareas
        (listing_id, cuenta_id, titulo, detalle, origen, estado, fecha_aplicada, created_at) VALUES (?,?,?,?,?,?,?,?)');
    $insTarea->execute([$L6, $ctaManual, 'Actualizar el teléfono en la ficha de Google',
        'Cambiado en el CRM a 954 630 259. Aplicar a mano en el perfil de Google Business y marcar como hecho.', 'cambio', 'pendiente', null, $dt(-3, '12:30')]);
    $insTarea->execute([$L6, $ctaManual, 'Subir la foto de portada nueva del taller',
        'La portada generada está en la galería del módulo. Subirla desde el móvil con la cuenta de Google del taller.', 'cambio', 'pendiente', null, $dt(-2, '17:10')]);
    $insTarea->execute([$L6, $ctaManual, 'Responder la pregunta sobre recogida a domicilio',
        'Rocío S. preguntó hace 6 días si se recoge el coche a domicilio. Responder desde el perfil de Google.', 'manual', 'pendiente', null, $dt(-1, '09:00')]);
    $insTarea->execute([$L6, $ctaManual, 'Marcar el sábado 9:00-13:00 como horario de verano',
        'Aplicado en Google el horario de sábado reducido.', 'cambio', 'aplicada', $dt(-12, '10:45'), $dt(-14, '08:50')]);
    $insTarea->execute([$L4, $ctaAgencia, 'Añadir atributo «Admite mascotas» a La Traíña',
        'Generada desde el radar: tres competidores de Triana ya lo tienen activo.', 'radar', 'pendiente', null, $dt(-9, '10:02')]);

    // ── Métricas: 90 días consecutivos × 6 fichas, con estacionalidad ───────
    $insMet = $pdo->prepare('INSERT INTO gb_metricas (listing_id, fecha, vistas, clicks_web, llamadas, rutas) VALUES (?,?,?,?,?,?)');
    // base vistas, tendencia (Δ vistas/día), factor finde, ratios click/llamada/ruta, factor finde de acciones
    $cfgMet = [
        $L1 => ['base' => 82,  'trend' => 0.45,  'we' => 0.85, 'web' => 0.16, 'tel' => 0.09, 'ruta' => 0.07, 'weAcc' => 0.6],
        $L2 => ['base' => 130, 'trend' => 0.05,  'we' => 1.45, 'web' => 0.05, 'tel' => 0.02, 'ruta' => 0.12, 'weAcc' => 1.4],
        $L3 => ['base' => 95,  'trend' => 0.25,  'we' => 0.45, 'web' => 0.20, 'tel' => 0.11, 'ruta' => 0.05, 'weAcc' => 0.2],
        $L4 => ['base' => 160, 'trend' => 0.60,  'we' => 1.85, 'web' => 0.12, 'tel' => 0.10, 'ruta' => 0.15, 'weAcc' => 1.7], // restaurante: finde fuerte
        $L5 => ['base' => 70,  'trend' => -0.30, 'we' => 0.55, 'web' => 0.22, 'tel' => 0.05, 'ruta' => 0.03, 'weAcc' => 0.3],
        $L6 => ['base' => 48,  'trend' => 0.02,  'we' => 0.40, 'web' => 0.08, 'tel' => 0.14, 'ruta' => 0.10, 'weAcc' => 0.2],
    ];
    for ($i = 89; $i >= 0; $i--) {
        $fecha = $d(-$i);
        $dow = (int)date('N', strtotime($fecha)); // 1..7
        $finde = $dow >= 6;
        foreach ($cfgMet as $lid => $c) {
            $nivel = $c['base'] + $c['trend'] * (89 - $i);
            $factor = $finde ? $c['we'] : 1.0;
            $vistas = max(0, (int)round($nivel * $factor * (1 + mt_rand(-9, 9) / 100)));
            $fAcc = $finde ? $c['weAcc'] : 1.0;
            $clicks = max(0, (int)round($vistas * $c['web'] * $fAcc * (1 + mt_rand(-15, 15) / 100)));
            $tel    = max(0, (int)round($vistas * $c['tel'] * $fAcc * (1 + mt_rand(-20, 20) / 100)));
            $rutas  = max(0, (int)round($vistas * $c['ruta'] * ($finde ? max($fAcc, 0.8) : 1.0) * (1 + mt_rand(-15, 15) / 100)));
            $insMet->execute([$lid, $fecha, $vistas, $clicks, $tel, $rutas]);
        }
    }

    // ── Historial mínimo de sistema por ficha ───────────────────────────────
    if (function_exists('gb_historial_log')) {
        foreach ($fichas as $lid) {
            gb_historial_log($lid, 'sistema', 'Alta de la ficha', null, 'Ficha importada en la sincronización inicial', 'Sistema');
        }
        gb_historial_log($L1, 'post', 'Publicación', null, 'Publicado «Nuevo servicio de deslanado de verano»', 'Sistema');
        gb_historial_log($L5, 'conexion', 'Token', 'conectada', 'expirada', 'Sistema');
    }

    // ── Completitud final de cada ficha creada ──────────────────────────────
    foreach ($fichas as $lid) {
        gb_completitud_refresh($lid);
    }
} catch (Throwable $e) {
    error_log('[google_bussines seed] ' . $e->getMessage());
}
