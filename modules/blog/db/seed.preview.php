<?php
/**
 * BLOG · seed de preview (solo harness; en producción no se ejecuta).
 * db.php lo incluye una vez cuando blog_blogs está vacía. $pdo en scope.
 */
/** @var PDO $pdo */

require_once __DIR__ . '/../includes/helpers.php';

$mk = function (array $row, string $table) use ($pdo): int {
    $cols = array_keys($row);
    $sql  = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES ('
          . implode(',', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($row));
    return (int)$pdo->lastInsertId();
};

$theme = json_encode(array_merge(bg_theme_defaults(), [
    'primary' => '#0e7490', 'secondary' => '#f59e0b', 'font_head' => 'inherit',
]), JSON_UNESCAPED_UNICODE);

$blogId = $mk([
    'name'        => 'Blog Clínica Veterinaria Demo',
    'site_url'    => 'https://www.example-vet.com',
    'description' => 'Consejos y novedades para el cuidado de tus mascotas',
    'status'      => 'active',
    'embed_token' => 'demo' . bin2hex(random_bytes(12)),
    'theme_json'  => $theme,
    'layout_json' => json_encode(bg_layout_defaults(), JSON_UNESCAPED_UNICODE),
], 'blog_blogs');

$catSalud    = $mk(['blog_id' => $blogId, 'name' => 'Salud',        'description' => 'Prevención y bienestar', 'color' => '#0e7490'], 'blog_categories');
$catConsejos = $mk(['blog_id' => $blogId, 'name' => 'Consejos',     'description' => 'Tips del día a día',     'color' => '#f59e0b'], 'blog_categories');
$catNoticias = $mk(['blog_id' => $blogId, 'name' => 'Noticias',     'description' => 'Novedades de la clínica', 'color' => '#6366f1'], 'blog_categories');

$tagIds = [];
foreach (['perros', 'gatos', 'nutricion', 'vacunas', 'verano'] as $t) {
    $tagIds[$t] = $mk(['blog_id' => $blogId, 'name' => $t], 'blog_tags');
}

$posts = [
    ['Cómo proteger a tu perro del calor este verano', $catConsejos, 'published', '-9 days',
     '#verano #perros #golpedecalor', 'Las olas de calor son peligrosas para los perros. Estas son las señales de alerta y cómo actuar.',
     '<h2>Por qué el calor es un riesgo real</h2><p>Los perros no sudan como nosotros: regulan su temperatura jadeando, y cuando la humedad es alta ese mecanismo deja de ser suficiente.</p><h2>Señales de golpe de calor</h2><ul><li>Jadeo excesivo y babeo</li><li>Encías muy rojas o azuladas</li><li>Tambaleo o desorientación</li></ul><h2>Qué hacer</h2><p>Trasládalo a la sombra, moja cuello y abdomen con agua templada (nunca helada) y acude a tu veterinario de inmediato.</p>',
     ['perros', 'verano'], 34, 412, 9],
    ['Calendario de vacunación felina: guía completa 2026', $catSalud, 'published', '-6 days',
     '#gatos #vacunas #prevencion', 'Todo lo que necesitas saber sobre las vacunas de tu gato, edad a edad.',
     '<h2>Vacunas esenciales</h2><p>La trivalente felina protege frente a panleucopenia, rinotraqueítis y calicivirus. Es la base de cualquier plan vacunal.</p><h2>Calendario recomendado</h2><p>Primera dosis a las 8 semanas, refuerzo a las 12 y revacunación anual. Si tu gato sale al exterior, valora también la vacuna de la leucemia felina.</p>',
     ['gatos', 'vacunas'], 21, 287, 4],
    ['Alimentación natural: ¿moda o beneficio real?', $catSalud, 'published', '-3 days',
     '#nutricion #perros #gatos', 'Analizamos con criterio veterinario qué hay detrás de las dietas naturales.',
     '<h2>Qué dice la evidencia</h2><p>Una dieta casera puede ser excelente si está formulada por un nutricionista veterinario; el riesgo está en las recetas de internet sin balancear.</p><h2>Errores frecuentes</h2><ul><li>Déficit de calcio en dietas caseras</li><li>Huesos cocinados (astillan)</li><li>Cambios bruscos de dieta</li></ul>',
     ['nutricion', 'perros', 'gatos'], 18, 195, 2],
    ['Nueva unidad de fisioterapia y rehabilitación', $catNoticias, 'published', '-1 days',
     '#noticias #fisioterapia', 'Estrenamos cinta subacuática y láser terapéutico para recuperaciones más rápidas.',
     '<h2>Un paso más en el cuidado</h2><p>La nueva unidad permite tratar displasias, postoperatorios y lesiones deportivas con protocolos personalizados.</p><p>Pide cita en recepción o por teléfono.</p>',
     [], 12, 84, 1],
    ['5 juegos de olfato para días de lluvia', $catConsejos, 'scheduled', '+3 days',
     '#perros #juegos', 'Ideas sencillas para cansar la mente de tu perro sin salir de casa.',
     '<h2>El olfato agota más que las patas</h2><p>Diez minutos de trabajo de olfato equivalen a un paseo largo en estimulación mental.</p><ol><li>La alfombra olfativa</li><li>El trilero con vasos</li><li>Esconder premios por la casa</li></ol>',
     ['perros'], 0, 0, 0],
    ['Borrador: mitos sobre la esterilización', $catSalud, 'draft', null,
     '#gatos #perros', 'Desmontamos los mitos más repetidos en consulta.',
     '<p>Primer borrador del artículo…</p>',
     ['gatos', 'perros'], 0, 0, 0],
];

$fp = 0;
foreach ($posts as [$title, $catId, $status, $when, $tags, $excerpt, $content, $postTags, $likes, $views, $shares]) {
    $publishAt = $when === null ? null : date('Y-m-d H:i:s', strtotime($when));
    $postId = $mk([
        'blog_id'      => $blogId,
        'title'        => $title,
        'slug'         => bg_unique_slug($blogId, $title),
        'cover_image'  => 'https://picsum.photos/seed/nxbg' . (++$fp) . '/900/540',
        'content_html' => $content,
        'excerpt'      => $excerpt,
        'hashtags'     => $tags,
        'category_id'  => $catId,
        'author'       => 'Equipo Clínica Demo',
        'status'       => $status,
        'publish_at'   => $publishAt,
        'likes_count'  => $likes,
        'views_count'  => $views,
        'shares_count' => $shares,
    ], 'blog_posts');
    foreach ($postTags as $t) {
        if (isset($tagIds[$t])) {
            $pdo->prepare('INSERT OR IGNORE INTO blog_post_tags (post_id, tag_id) VALUES (?, ?)')->execute([$postId, $tagIds[$t]]);
        }
    }
    // Eventos repartidos en los últimos 30 días para que las gráficas respiren
    for ($i = 0; $i < $views; $i++) {
        if ($i % 7 !== 0) continue; // muestreo: 1 evento por cada 7 vistas
        $day = rand(0, 29);
        $pdo->prepare("INSERT INTO blog_events (blog_id, post_id, type, created_at) VALUES (?, ?, 'view', datetime('now', ?))")
            ->execute([$blogId, $postId, '-' . $day . ' days']);
    }
    for ($i = 0; $i < $likes; $i++) {
        if ($i % 3 !== 0) continue;
        $day = rand(0, 29);
        $pdo->prepare("INSERT INTO blog_events (blog_id, post_id, type, fingerprint, created_at) VALUES (?, ?, 'like', ?, datetime('now', ?))")
            ->execute([$blogId, $postId, 'seedfp' . $i . $postId, '-' . $day . ' days']);
    }
    foreach (['whatsapp', 'facebook', 'twitter'] as $k => $ch) {
        for ($i = 0; $i < (int)ceil($shares / 3); $i++) {
            $pdo->prepare("INSERT INTO blog_events (blog_id, post_id, type, channel, created_at) VALUES (?, ?, 'share', ?, datetime('now', ?))")
                ->execute([$blogId, $postId, $ch, '-' . rand(0, 29) . ' days']);
        }
    }
}

// Segundo blog vacío para que la lista de blogs tenga más de una fila
$mk([
    'name'        => 'Blog Asesoría Fiscal Demo',
    'site_url'    => '',
    'description' => 'Actualidad fiscal para pymes y autónomos',
    'status'      => 'inactive',
    'embed_token' => 'demo' . bin2hex(random_bytes(12)),
    'theme_json'  => null,
    'layout_json' => null,
], 'blog_blogs');
