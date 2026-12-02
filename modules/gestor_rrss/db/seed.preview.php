<?php
// gestor_rrss · seed de PREVIEW (solo /workspace). Idempotente: si ya hay
// marcas, no hace nada. Datos demo coherentes para probar TODO el módulo.
// Requiere $pdo en scope (lo provee db.php).

if (!isset($pdo) || !$pdo instanceof PDO) { return; }

try {
    if ((int) $pdo->query('SELECT COUNT(*) FROM gr_marcas')->fetchColumn() > 0) { return; }
} catch (Throwable $e) { return; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$grSvg = static function (string $txt, string $bg): string {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="240">'
         . '<rect width="240" height="240" rx="28" fill="' . $bg . '"/>'
         . '<text x="50%" y="54%" font-family="sans-serif" font-size="96" fill="#fff" text-anchor="middle" dominant-baseline="middle" font-weight="700">' . $txt . '</text></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
};
$grFoto = static function (string $label, string $c1, string $c2): string {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="800">'
         . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
         . '<stop offset="0" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c2 . '"/></linearGradient></defs>'
         . '<rect width="640" height="800" fill="url(#g)"/>'
         . '<text x="50%" y="50%" font-family="sans-serif" font-size="40" fill="rgba(255,255,255,.9)" text-anchor="middle" font-weight="700">' . $label . '</text></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
};

// ── Marcas (3) sobre clientes core existentes ───────────────────────────────
$marcas = [
    [
        'client_id' => 1, 'nombre' => 'La Taberna del Sur', 'sector' => 'Hostelería',
        'p' => '#b45309', 's' => '#f59e0b', 'tono' => 'cercano', 'ini' => 'T',
        'descripcion' => 'Taberna andaluza de tapas tradicionales con producto de mercado.',
        'web' => 'https://tabernadelsur.example.com', 'contacto' => 'reservas@tabernadelsur.example.com · 954 000 111',
        'audiencia' => 'Parejas y grupos 25-55, turismo gastronómico', 'zona' => 'Sevilla centro',
        'hashtags' => ['#tapas', '#Sevilla', '#gastronomia', '#tabernadelsur'],
        'keywords' => ['tapas sevilla', 'donde comer sevilla', 'taberna tradicional'],
    ],
    [
        'client_id' => 1, 'nombre' => 'Sur Catering Eventos', 'sector' => 'Catering',
        'p' => '#9d174d', 's' => '#f472b6', 'tono' => 'formal', 'ini' => 'S',
        'descripcion' => 'División de catering para bodas y eventos corporativos.',
        'web' => 'https://surcatering.example.com', 'contacto' => 'eventos@surcatering.example.com',
        'audiencia' => 'Empresas y parejas que organizan celebraciones', 'zona' => 'Andalucía occidental',
        'hashtags' => ['#catering', '#bodasSevilla', '#eventos'],
        'keywords' => ['catering bodas', 'catering empresas sevilla'],
    ],
    [
        'client_id' => 3, 'nombre' => 'Clínica Dental Sonrisalud', 'sector' => 'Salud',
        'p' => '#0e7490', 's' => '#22d3ee', 'tono' => 'formal', 'ini' => 'C',
        'descripcion' => 'Clínica dental familiar: implantología, ortodoncia invisible y odontopediatría.',
        'web' => 'https://sonrisalud.example.com', 'contacto' => 'citas@sonrisalud.example.com · 954 222 333',
        'audiencia' => 'Familias 30-60 en Sevilla este', 'zona' => 'Sevilla este',
        'hashtags' => ['#clinicadental', '#sonrisa', '#ortodoncia'],
        'keywords' => ['dentista sevilla', 'ortodoncia invisible precio'],
    ],
];
$marcaIds = [];
foreach ($marcas as $m) {
    $pdo->prepare('INSERT INTO gr_marcas (client_id, nombre, logo_url, color_primario, color_secundario, sector,
                    descripcion, tono, idioma, web, contacto, audiencia, zona, hashtags_json, keywords_json, estado, api_brand_id)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,\'activa\',?)')
        ->execute([$m['client_id'], $m['nombre'], $grSvg($m['ini'], $m['p']), $m['p'], $m['s'], $m['sector'],
                   $m['descripcion'], $m['tono'], 'es', $m['web'], $m['contacto'], $m['audiencia'], $m['zona'],
                   gr_json_enc($m['hashtags']), gr_json_enc($m['keywords']),
                   'brand_sim_' . dechex(crc32($m['nombre']))]);
    $marcaIds[] = (int) $pdo->lastInsertId();
}
[$mTaberna, $mCatering, $mClinica] = $marcaIds;

// ── Cuentas conectadas ──────────────────────────────────────────────────────
$mkCuenta = static function (PDO $pdo, int $marca, string $plat, string $nombre, string $handle,
                             string $estado, int $followers, array $destino = null) use ($grSvg) {
    $caps = gr_platform($plat)['capacidades'] ?? [];
    $exp = $estado === 'expirada' ? date('Y-m-d H:i:s', strtotime('-2 days'))
         : ($estado === 'conectada' ? date('Y-m-d H:i:s', strtotime('+60 days')) : null);
    $pdo->prepare('INSERT INTO gr_cuentas (marca_id, plataforma, api_account_id, nombre_cuenta, handle, avatar_url,
                    estado, capacidades_json, destino_json, followers, connected_at, expires_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$marca, $plat, 'acc_sim_' . dechex(crc32($marca . $plat . $handle)), $nombre, $handle,
                   $grSvg(strtoupper(substr($handle, 1, 1)), gr_platform($plat)['color'] ?? '#64748b'),
                   $estado, gr_json_enc($caps), $destino ? gr_json_enc($destino) : null, $followers,
                   date('Y-m-d H:i:s', strtotime('-90 days')), $exp]);
    return (int) $pdo->lastInsertId();
};
$ctIg  = $mkCuenta($pdo, $mTaberna, 'instagram', 'La Taberna del Sur', '@tabernadelsur', 'conectada', 4820);
$ctFb  = $mkCuenta($pdo, $mTaberna, 'facebook', 'La Taberna del Sur', '@tabernadelsur', 'conectada', 3210,
                   ['tipo' => 'pagina', 'nombre' => 'La Taberna del Sur', 'paginas_disponibles' => ['La Taberna del Sur', 'Grupo Sur Hostelería']]);
$ctTk  = $mkCuenta($pdo, $mTaberna, 'tiktok', 'Taberna del Sur', '@tabernadelsur', 'expirada', 1250);
$ctGb  = $mkCuenta($pdo, $mTaberna, 'google_business', 'La Taberna del Sur — Sevilla', '@tabernasur-sevilla', 'conectada', 0,
                   ['tipo' => 'ubicacion', 'nombre' => 'C/ Betis 47, Sevilla', 'ubicaciones_disponibles' => ['C/ Betis 47, Sevilla', 'C/ Sierpes 12, Sevilla']]);
$ctWa  = $mkCuenta($pdo, $mTaberna, 'whatsapp', 'Taberna del Sur', '@34954000111', 'conectada', 0);

$ccLi  = $mkCuenta($pdo, $mCatering, 'linkedin', 'Sur Catering Eventos', '@sur-catering', 'conectada', 890);
$ccIg  = $mkCuenta($pdo, $mCatering, 'instagram', 'Sur Catering', '@surcatering', 'conectada', 2140);
$ccPin = $mkCuenta($pdo, $mCatering, 'pinterest', 'Sur Catering Bodas', '@surcateringbodas', 'conectada', 640,
                   ['tipo' => 'tablero', 'nombre' => 'Bodas 2026', 'tableros_disponibles' => ['Bodas 2026', 'Mesas y decoración', 'Corporativo']]);

$clIg  = $mkCuenta($pdo, $mClinica, 'instagram', 'Clínica Sonrisalud', '@sonrisalud', 'conectada', 1580);
$clFb  = $mkCuenta($pdo, $mClinica, 'facebook', 'Clínica Dental Sonrisalud', '@sonrisalud', 'conectada', 2380,
                   ['tipo' => 'pagina', 'nombre' => 'Clínica Dental Sonrisalud', 'paginas_disponibles' => ['Clínica Dental Sonrisalud']]);
$clGb  = $mkCuenta($pdo, $mClinica, 'google_business', 'Clínica Dental Sonrisalud', '@sonrisalud-sevilla', 'conectada', 0,
                   ['tipo' => 'ubicacion', 'nombre' => 'Av. de la Paz 8, Sevilla', 'ubicaciones_disponibles' => ['Av. de la Paz 8, Sevilla']]);
$clYt  = $mkCuenta($pdo, $mClinica, 'youtube', 'Sonrisalud TV', '@sonrisaludtv', 'desconectada', 0);

// ── Invitaciones ────────────────────────────────────────────────────────────
$pdo->prepare("INSERT INTO gr_invitaciones (marca_id, plataformas_json, token, email, estado, expires_at)
               VALUES (?,?,?,?, 'activa', ?)")
    ->execute([$mClinica, gr_json_enc(['youtube', 'tiktok']), 'inv_' . gr_token(16),
               'gerencia@sonrisalud.example.com', date('Y-m-d H:i:s', strtotime('+7 days'))]);
$pdo->prepare("INSERT INTO gr_invitaciones (marca_id, plataformas_json, token, email, estado, used_at, expires_at)
               VALUES (?,?,?,?, 'usada', ?, ?)")
    ->execute([$mTaberna, gr_json_enc(['instagram', 'facebook']), 'inv_' . gr_token(16),
               'dueño@tabernadelsur.example.com', date('Y-m-d H:i:s', strtotime('-30 days')),
               date('Y-m-d H:i:s', strtotime('-23 days'))]);

// ── Posts (en todos los estados, repartidos ±30 días) ───────────────────────
$mkPost = static function (PDO $pdo, int $marca, string $texto, string $tipo, string $estado,
                           ?string $sched, array $cuentas, array $extra = []) use ($grFoto) {
    $media = $extra['media'] ?? [['url' => $grFoto($extra['media_label'] ?? 'Foto', $extra['c1'] ?? '#475569', $extra['c2'] ?? '#94a3b8'), 'tipo' => $tipo === 'video' || $tipo === 'reel' ? 'video' : 'imagen']];
    if ($tipo === 'texto') { $media = []; }
    $pub = in_array($estado, ['publicado', 'parcial'], true) ? ($sched ?? date('Y-m-d H:i:s')) : null;
    $pdo->prepare('INSERT INTO gr_posts (marca_id, texto, tipo, media_json, hashtags_json, estado, origen,
                    scheduled_at, published_at, created_by, aprobacion_token)
                   VALUES (?,?,?,?,?,?,?,?,?,1,?)')
        ->execute([$marca, $texto, $tipo, gr_json_enc($media), gr_json_enc($extra['hashtags'] ?? []),
                   $estado, $extra['origen'] ?? 'manual', $sched, $pub,
                   $estado === 'pendiente_aprobacion' ? 'apr_' . gr_token(16) : null]);
    $postId = (int) $pdo->lastInsertId();
    foreach ($cuentas as $cid) {
        $dEstado = match ($estado) {
            'publicado' => 'publicado',
            'parcial'   => null, // se decide abajo
            'fallido'   => 'fallido',
            default     => 'pendiente',
        };
        if ($estado === 'parcial') { $dEstado = ($cid === $cuentas[array_key_last($cuentas)]) ? 'fallido' : 'publicado'; }
        $err = $dEstado === 'fallido' ? 'La plataforma rechazó la publicación (simulado). Reintenta.' : null;
        $pdo->prepare('INSERT INTO gr_post_destinos (post_id, cuenta_id, estado, api_result_id, error, published_at)
                       VALUES (?,?,?,?,?,?)')
            ->execute([$postId, $cid, $dEstado,
                       $dEstado === 'publicado' ? 'sim_res_' . dechex(crc32($postId . $cid)) : null, $err,
                       $dEstado === 'publicado' ? $pub : null]);
    }
    return $postId;
};

$d = static fn(int $dias, string $hora = '12:00') => date('Y-m-d ', strtotime(($dias >= 0 ? '+' : '') . $dias . ' days')) . $hora . ':00';

// Taberna: historia completa
$mkPost($pdo, $mTaberna, "Nuevo menú de otoño 🍂 Salmorejo templado, carrillada al PX y torrija caramelizada. Te esperamos en el corazón de Triana.", 'carrusel', 'publicado', $d(-21, '13:00'), [$ctIg, $ctFb], ['hashtags' => ['#tapas', '#Sevilla', '#menudeotoño'], 'media_label' => 'Menú otoño', 'c1' => '#b45309', 'c2' => '#f59e0b',
    'media' => [['url' => $grFoto('Salmorejo', '#b45309', '#f59e0b'), 'tipo' => 'imagen'], ['url' => $grFoto('Carrillada', '#92400e', '#d97706'), 'tipo' => 'imagen'], ['url' => $grFoto('Torrija', '#78350f', '#b45309'), 'tipo' => 'imagen']]]);
$mkPost($pdo, $mTaberna, "Así se prepara nuestra tortilla al momento. ¿La probamos juntos? 😉", 'reel', 'publicado', $d(-14, '19:30'), [$ctIg], ['hashtags' => ['#tortilla', '#showcooking'], 'media_label' => 'Reel tortilla', 'c1' => '#b45309', 'c2' => '#fbbf24']);
$mkPost($pdo, $mTaberna, "⭐ Gracias por estas valoraciones que nos hacen seguir. Reserva tu mesa este fin de semana.", 'imagen', 'parcial', $d(-7, '11:00'), [$ctIg, $ctFb, $ctTk], ['hashtags' => ['#gracias'], 'media_label' => 'Reseñas', 'c1' => '#b45309', 'c2' => '#f59e0b']);
$mkPost($pdo, $mTaberna, "Este viernes: cata de vinos de Jerez con maridaje de quesos. Plazas limitadas, reserva ya. 🍷", 'imagen', 'programado', $d(2, '10:00'), [$ctIg, $ctFb, $ctGb], ['hashtags' => ['#catadevinos', '#Jerez', '#planesSevilla'], 'media_label' => 'Cata vinos', 'c1' => '#7c2d12', 'c2' => '#b45309']);
$mkPost($pdo, $mTaberna, "Borrador: idea para San Valentín — menú para dos con postre sorpresa.", 'texto', 'borrador', null, [], []);
$mkPost($pdo, $mTaberna, "Hoy cerramos por descanso del personal. ¡Nos vemos mañana con las pilas cargadas!", 'texto', 'fallido', $d(-3, '09:00'), [$ctTk], []);

// Catering: aprobación pendiente + programados
$mkPost($pdo, $mCatering, "Boda de A&M en la Hacienda: 180 invitados, estación de arroces y barra de espumosos. Gracias por confiar en nosotros.", 'carrusel', 'publicado', $d(-10, '18:00'), [$ccIg, $ccLi, $ccPin], ['hashtags' => ['#bodasSevilla', '#catering'], 'media_label' => 'Boda A&M', 'c1' => '#9d174d', 'c2' => '#f472b6']);
$mkPost($pdo, $mCatering, "Cómo planificar el catering de tu evento corporativo en 5 pasos (guía completa en la web).", 'imagen', 'pendiente_aprobacion', $d(3, '09:30'), [$ccLi], ['hashtags' => ['#eventoscorporativos'], 'media_label' => 'Guía 5 pasos', 'c1' => '#9d174d', 'c2' => '#ec4899']);
$mkPost($pdo, $mCatering, "Mesa dulce de temporada: higos, granada y chocolate especiado. 📸 nuevas ideas en el tablero.", 'imagen', 'programado', $d(5, '17:00'), [$ccIg, $ccPin], ['hashtags' => ['#mesadulce', '#bodas2026'], 'media_label' => 'Mesa dulce', 'c1' => '#831843', 'c2' => '#f9a8d4']);

// Clínica: GBP + expediente completo
$mkPost($pdo, $mClinica, "¿Sabías que la ortodoncia invisible puede corregir tu sonrisa en 8-14 meses? Primera consulta gratuita este mes. Pide tu cita.", 'imagen', 'publicado', $d(-5, '10:00'), [$clIg, $clFb, $clGb], ['hashtags' => ['#ortodoncia', '#sonrisa'], 'media_label' => 'Ortodoncia', 'c1' => '#0e7490', 'c2' => '#22d3ee']);
$mkPost($pdo, $mClinica, "Consejo del doctor: cambia tu cepillo cada 3 meses (y después de cada resfriado). Tu boca lo nota. 🪥", 'video', 'publicado', $d(-2, '16:00'), [$clIg], ['hashtags' => ['#saludbucal', '#consejos'], 'media_label' => 'Consejo Dr.', 'c1' => '#155e75', 'c2' => '#06b6d4']);
$mkPost($pdo, $mClinica, "OFERTA: limpieza dental + revisión completa por 39€ hasta fin de mes. Reserva llamando o por WhatsApp.", 'imagen', 'programado', $d(1, '09:00'), [$clFb, $clGb], ['hashtags' => ['#oferta'], 'media_label' => 'Oferta 39€', 'c1' => '#0e7490', 'c2' => '#67e8f9', 'origen' => 'manual']);
$mkPost($pdo, $mClinica, "Borrador IA: 5 mitos sobre los implantes dentales que debes dejar de creer.", 'texto', 'borrador', null, [], ['origen' => 'ia']);

// ── Interacciones (~40 via sync simulado + algunas fijas con historia) ──────
$fijas = [
    [$mTaberna, $ctIg, 'instagram', 'comentario', '@maria.glez', '¡Qué buena pinta ese salmorejo! ¿Tenéis opción sin gluten?', null, 'positivo', 'nueva'],
    [$mTaberna, $ctIg, 'instagram', 'comentario', '@pedro_ruiz', 'Fuimos el sábado y el servicio fue lentísimo. Muy decepcionado.', null, 'negativo', 'nueva'],
    [$mTaberna, $ctFb, 'facebook', 'comentario', 'Lola Martín', '¿Abrís los lunes?', null, 'neutro', 'respondida'],
    [$mTaberna, $ctGb, 'google_business', 'resena', 'Javier S.', 'Comida espectacular y trato de 10. La carrillada, imprescindible.', 5, 'positivo', 'respondida'],
    [$mTaberna, $ctGb, 'google_business', 'resena', 'Carmen R.', 'Esperamos 40 minutos con reserva. La comida bien, pero no volveremos.', 2, 'negativo', 'nueva'],
    [$mTaberna, $ctWa, 'whatsapp', 'dm', '+34 600 111 222', 'Hola, quería reservar mesa para 8 personas el viernes. ¿Precio del menú de grupo?', null, 'positivo', 'nueva'],
    [$mTaberna, $ctIg, 'instagram', 'mencion', '@sevillafoodies', 'Descubrimiento de la semana: la torrija de @tabernadelsur 👏👏', null, 'positivo', 'nueva'],
    [$mCatering, $ccLi, 'linkedin', 'comentario', 'Elena Vázquez', 'Trabajamos con ellos en nuestro evento anual: impecables.', null, 'positivo', 'respondida'],
    [$mCatering, $ccIg, 'instagram', 'dm', '@eventos.mgz', 'Buenas, ¿me pasáis presupuesto para una boda de 120 invitados en junio?', null, 'positivo', 'nueva'],
    [$mClinica, $clGb, 'google_business', 'resena', 'Antonio D.', 'El Dr. y su equipo son magníficos. Cero dolor en el implante.', 5, 'positivo', 'nueva'],
    [$mClinica, $clGb, 'google_business', 'resena', 'Lucía F.', 'Bien, aunque la sala de espera estaba llena y tardaron.', 3, 'neutro', 'nueva'],
    [$mClinica, $clFb, 'facebook', 'comentario', 'Rosa Jiménez', '¿La primera consulta gratuita incluye radiografía?', null, 'neutro', 'nueva'],
    [$mClinica, $clIg, 'instagram', 'dm', '@davidmoreno', 'Precio de la ortodoncia invisible? Gracias', null, 'neutro', 'nueva'],
];
$hilo = gr_json_enc([
    ['de' => 'cliente', 'texto' => 'Hola, quería reservar mesa para 8 personas el viernes. ¿Precio del menú de grupo?', 'fecha' => $d(-1, '18:02')],
]);
foreach ($fijas as $i => [$mid, $cid, $plat, $tipo, $autor, $texto, $rating, $sent, $estado]) {
    $resp = $estado === 'respondida' ? '¡Gracias por tu mensaje! Te esperamos pronto 😊' : null;
    $pdo->prepare("INSERT INTO gr_interacciones (marca_id, cuenta_id, plataforma, tipo, api_id, autor, texto, hilo_json,
                    rating, sentimiento, estado, respuesta, respondido_por, respondido_at, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$mid, $cid, $plat, $tipo, 'seed_' . $i, $autor, $texto,
                   $tipo === 'dm' ? $hilo : null, $rating, $sent, $estado, $resp,
                   $resp ? 1 : null, $resp ? $d(-1, '19:00') : null,
                   date('Y-m-d H:i:s', strtotime('-' . ($i % 6) . ' days -' . ($i * 3 % 22) . ' hours'))]);
}
foreach ($marcaIds as $mid) { gr_api_sync_inbox($pdo, $mid); }

// ── Competidores + tendencias + oportunidades ───────────────────────────────
$comps = [
    [$mTaberna, 'Casa Paco Triana', 'instagram', '@casapacotriana'],
    [$mTaberna, 'Bodega Los Arcos', 'instagram', '@bodegalosarcos'],
    [$mTaberna, 'Casa Paco Triana', 'google_business', '@casapaco-gbp'],
    [$mCatering, 'Catering Alazor', 'instagram', '@cateringalazor'],
    [$mCatering, 'Eventos Guadalquivir', 'linkedin', '@eventos-guadalquivir'],
    [$mClinica, 'Clínica DentaSev', 'instagram', '@dentasev'],
    [$mClinica, 'Sonrisas Este', 'facebook', '@sonrisaseste'],
];
foreach ($comps as [$mid, $nom, $plat, $handle]) {
    $pdo->prepare('INSERT INTO gr_competidores (marca_id, nombre, plataforma, handle, url, activo) VALUES (?,?,?,?,?,1)')
        ->execute([$mid, $nom, $plat, $handle, 'https://' . $plat . '.example.com/' . ltrim($handle, '@')]);
}
foreach ($marcaIds as $mid) { gr_api_sync_competitors($pdo, $mid, 30); }

$tend = [
    [$mTaberna, 'hashtag', '#gastrosevilla', 'instagram', 'subiendo', 1, 12400, 88],
    [$mTaberna, 'formato', 'Reels "un día en la cocina"', 'instagram', 'subiendo', 1, 0, 82],
    [$mTaberna, 'sonido', 'Audio viral "cocinando en el sur"', 'tiktok', 'subiendo', 1, 8900, 75],
    [$mTaberna, 'tema', 'Menús de temporada otoño', 'instagram', 'estable', 0, 4300, 66],
    [$mCatering, 'hashtag', '#bodas2026', 'pinterest', 'subiendo', 0, 6700, 79],
    [$mCatering, 'formato', 'Carruseles antes/después de montaje', 'instagram', 'estable', 0, 0, 61],
    [$mClinica, 'tema', 'Ortodoncia invisible en adultos', 'instagram', 'subiendo', 0, 5100, 84],
    [$mClinica, 'hashtag', '#saludbucal', 'instagram', 'estable', 0, 9800, 58],
    [$mClinica, 'formato', 'Vídeos cortos "consejo del doctor"', 'youtube', 'subiendo', 1, 0, 77],
];
foreach ($tend as [$mid, $tipo, $nom, $plat, $tr, $viral, $vol, $rel]) {
    $pdo->prepare('INSERT INTO gr_tendencias (marca_id, tipo, nombre, plataforma, tendencia, viral, volumen, relevancia, fecha, fuente)
                   VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$mid, $tipo, $nom, $plat, $tr, $viral, $vol, $rel, date('Y-m-d'), 'radar_sim']);
}
$opps = [
    [$mTaberna, 'Súbete al #gastrosevilla esta semana', 'El hashtag está en plena subida y tus competidores aún no lo usan: publica el plato estrella con él.', 'gap', 'alta'],
    [$mTaberna, 'Reel de cocina en directo', 'El formato "un día en la cocina" está viral en tu sector y zona. Tienes material del showcooking.', 'tendencia', 'alta'],
    [$mTaberna, 'Campaña de Navidad (estacional)', 'Quedan 5 semanas: tus competidores ya publican menús de grupo navideños y tú aún no.', 'estacional', 'media'],
    [$mCatering, 'Tablero "Bodas 2026" en Pinterest', 'El hashtag #bodas2026 sube y tu tablero tiene tracción: publica 3 pins nuevos esta semana.', 'tendencia', 'media'],
    [$mClinica, 'Serie "consejo del doctor" en Shorts', 'El formato sube en YouTube y tu canal está sin conectar: conéctalo y reaprovecha los vídeos de IG.', 'gap', 'alta'],
];
foreach ($opps as [$mid, $tit, $desc, $orig, $prio]) {
    $pdo->prepare("INSERT INTO gr_oportunidades (marca_id, titulo, descripcion, tipo, origen, prioridad, estado, fecha)
                   VALUES (?,?,?,?,?,?,'nueva',?)")
        ->execute([$mid, $tit, $desc, $orig, $orig, $prio, date('Y-m-d')]);
}

// ── Métricas 30 días ────────────────────────────────────────────────────────
foreach ($marcaIds as $mid) { gr_api_sync_metrics($pdo, $mid, 30); }

// ── Webhooks + reglas ───────────────────────────────────────────────────────
$pdo->prepare("INSERT INTO gr_webhooks (marca_id, nombre, url, eventos_json, secreto, activo)
               VALUES (NULL, 'n8n · flujo agencia', 'https://hooks.demo/n8n/agencia', ?, 'whsec_demo_agencia', 1)")
    ->execute([gr_json_enc(['post.publicado', 'post.fallido', 'inbox.resena', 'cuenta.expirada'])]);
$pdo->prepare("INSERT INTO gr_webhooks (marca_id, nombre, url, eventos_json, secreto, activo)
               VALUES (?, 'Make · reseñas Taberna', 'https://hooks.demo/make/taberna-resenas', ?, 'whsec_demo_taberna', 1)")
    ->execute([$mTaberna, gr_json_enc(['inbox.resena', 'inbox.comentario'])]);

$reglas = [
    [$mTaberna, 'Reseña negativa → aviso urgente', 'resena_negativa', ['rating_max' => 2], 'notificar', []],
    [$mTaberna, 'DM con intención de compra → lead', 'dm_intencion_compra', ['keywords' => ['reservar', 'precio', 'menú', 'menu', 'grupo']], 'crear_lead', []],
    [$mClinica, 'Comentario negativo → ticket', 'comentario_negativo', [], 'crear_ticket', []],
    [$mClinica, 'Tendencia viral → borrador IA', 'tendencia_viral', [], 'generar_borrador', []],
];
foreach ($reglas as [$mid, $nom, $disp, $cond, $acc, $params]) {
    $pdo->prepare('INSERT INTO gr_reglas (marca_id, nombre, disparador, condiciones_json, accion, params_json, activa)
                   VALUES (?,?,?,?,?,?,1)')
        ->execute([$mid, $nom, $disp, gr_json_enc($cond), $acc, gr_json_enc($params)]);
}

// ── Eventos de arranque + marca activa por defecto ──────────────────────────
foreach ($marcaIds as $mid) {
    $pdo->prepare("INSERT INTO gr_eventos (marca_id, tipo, entidad, entidad_id, detalle)
                   VALUES (?, 'marca.creada', 'marca', ?, 'Marca dada de alta en el ecosistema')")
        ->execute([$mid, $mid]);
}
gr_setting_set($pdo, 'active_brand_user_1', (string) $mTaberna);
gr_setting_set($pdo, 'radar_frecuencia_' . $mTaberna, 'diaria');
