<?php
// modules/gestor_rrss/includes/formats.php — Catálogo de plataformas, formatos
// óptimos por red (editables en gr_formatos) y validación dry-run / adaptación.

/**
 * Catálogo estático de plataformas soportadas (alineado con SocialAPI.AI).
 * capacidades: publish, comments, dms, reviews, mentions.
 * destino: null | pagina (FB, hasta 5) | tablero (Pinterest) | ubicacion (GBP).
 */
function gr_platforms(): array
{
    return [
        'instagram'       => ['nombre' => 'Instagram',        'icono' => 'instagram',      'color' => '#E1306C',
            'capacidades' => ['publish', 'comments', 'dms', 'mentions'], 'destino' => null, 'max_cuentas' => 1],
        'facebook'        => ['nombre' => 'Facebook',         'icono' => 'facebook',       'color' => '#1877F2',
            'capacidades' => ['publish', 'comments', 'dms', 'mentions'], 'destino' => 'pagina', 'max_cuentas' => 5],
        'tiktok'          => ['nombre' => 'TikTok',           'icono' => 'music-2',        'color' => '#010101',
            'capacidades' => ['publish', 'comments'], 'destino' => null, 'max_cuentas' => 1],
        'youtube'         => ['nombre' => 'YouTube',          'icono' => 'youtube',        'color' => '#FF0000',
            'capacidades' => ['publish', 'comments'], 'destino' => null, 'max_cuentas' => 1],
        'linkedin'        => ['nombre' => 'LinkedIn',         'icono' => 'linkedin',       'color' => '#0A66C2',
            'capacidades' => ['publish', 'comments', 'mentions'], 'destino' => null, 'max_cuentas' => 1],
        'x'               => ['nombre' => 'X / Twitter',      'icono' => 'twitter',        'color' => '#0f1419',
            'capacidades' => ['publish', 'comments', 'dms', 'mentions'], 'destino' => null, 'max_cuentas' => 1],
        'threads'         => ['nombre' => 'Threads',          'icono' => 'at-sign',        'color' => '#1c1c1c',
            'capacidades' => ['publish', 'comments', 'mentions'], 'destino' => null, 'max_cuentas' => 1],
        'pinterest'       => ['nombre' => 'Pinterest',        'icono' => 'pin',            'color' => '#E60023',
            'capacidades' => ['publish', 'comments'], 'destino' => 'tablero', 'max_cuentas' => 1],
        'reddit'          => ['nombre' => 'Reddit',           'icono' => 'message-circle', 'color' => '#FF4500',
            'capacidades' => ['publish', 'comments'], 'destino' => null, 'max_cuentas' => 1],
        'google_business' => ['nombre' => 'Google Business',  'icono' => 'map-pin',        'color' => '#4285F4',
            'capacidades' => ['publish', 'reviews'], 'destino' => 'ubicacion', 'max_cuentas' => 1],
        'telegram'        => ['nombre' => 'Telegram',         'icono' => 'send',           'color' => '#26A5E4',
            'capacidades' => ['dms'], 'destino' => null, 'max_cuentas' => 1],
        'whatsapp'        => ['nombre' => 'WhatsApp',         'icono' => 'message-square', 'color' => '#25D366',
            'capacidades' => ['dms'], 'destino' => null, 'max_cuentas' => 1],
    ];
}

function gr_platform(string $clave): ?array
{
    return gr_platforms()[$clave] ?? null;
}

/** Defaults de formato óptimo por red (editables por el admin en gr_formatos). */
function gr_format_defaults(): array
{
    return [
        'instagram' => [
            'feed' => ['ratio' => '4:5', 'medida' => '1080×1350', 'alt' => '1:1'],
            'reels' => ['ratio' => '9:16', 'medida' => '1080×1920', 'duracion' => '7–30 s', 'hook' => 'gancho en 3 s'],
            'stories' => ['ratio' => '9:16'], 'carrusel_max' => 10,
            'max_texto' => 2200, 'hashtags_optimos' => 5, 'max_hashtags' => 30,
            'recomendaciones' => 'Feed 4:5 o 1:1 · Reels 9:16 con gancho en 3 s · carrusel hasta 10 · 3–5 hashtags',
        ],
        'facebook' => [
            'feed' => ['ratio' => '1:1 o 4:5'], 'link' => ['ratio' => '1.91:1', 'medida' => '1200×630'],
            'reels' => ['ratio' => '9:16'], 'video' => ['duracion' => '60–90 s'],
            'max_texto' => 63206, 'hashtags_optimos' => 3, 'max_hashtags' => 30,
            'recomendaciones' => 'Feed 1:1/4:5 · enlace 1.91:1 (1200×630) · Reels 9:16 · vídeo 60–90 s',
        ],
        'tiktok' => [
            'video' => ['ratio' => '9:16', 'medida' => '1080×1920', 'duracion' => '15–60 s', 'hook' => 'gancho en 3 s'],
            'max_texto' => 2200, 'hashtags_optimos' => 4, 'max_hashtags' => 30, 'requiere_video' => true,
            'recomendaciones' => '9:16, 15–60 s, gancho en 3 s, texto en pantalla y audio en tendencia',
        ],
        'x' => [
            'imagen' => ['ratio' => '16:9', 'medida' => '1200×675'], 'video' => ['duracion' => 'hasta 2:20'],
            'max_texto' => 280, 'hashtags_optimos' => 2, 'max_hashtags' => 5,
            'recomendaciones' => 'Texto ≤280 · imagen 16:9 (1200×675) · vídeo hasta 2:20',
        ],
        'linkedin' => [
            'imagen' => ['ratio' => '1.91:1 o 1:1'], 'video' => ['ratio' => '16:9 o 1:1', 'duracion' => '30–90 s'],
            'carrusel' => 'PDF', 'max_texto' => 3000, 'hashtags_optimos' => 3, 'max_hashtags' => 10,
            'recomendaciones' => 'Imagen 1.91:1 o 1:1 · carrusel PDF · vídeo 30–90 s · gancho en las 2 primeras líneas',
        ],
        'youtube' => [
            'shorts' => ['ratio' => '9:16', 'duracion' => '<60 s'],
            'video' => ['ratio' => '16:9', 'medida' => '1920×1080', 'miniatura' => '1280×720'],
            'max_texto' => 5000, 'hashtags_optimos' => 3, 'max_hashtags' => 15, 'requiere_video' => true,
            'recomendaciones' => 'Shorts 9:16 <60 s · largo 16:9 + miniatura 1280×720 · título con keyword',
        ],
        'threads' => [
            'imagen' => ['ratio' => '1:1 o 4:5'], 'max_texto' => 500, 'hashtags_optimos' => 1, 'max_hashtags' => 5,
            'recomendaciones' => 'Texto ≤500 · imagen 1:1 o 4:5 · tono conversacional',
        ],
        'pinterest' => [
            'pin' => ['ratio' => '2:3', 'medida' => '1000×1500'], 'max_texto' => 500,
            'hashtags_optimos' => 4, 'max_hashtags' => 20, 'requiere_media' => true,
            'recomendaciones' => 'Pin 2:3 (1000×1500) · título y descripción con keywords (SEO)',
        ],
        'reddit' => [
            'max_texto' => 40000, 'hashtags_optimos' => 0, 'max_hashtags' => 0,
            'recomendaciones' => 'El TÍTULO es lo más importante · sin tono promocional agresivo · respeta las normas del subreddit',
        ],
        'google_business' => [
            'imagen' => ['ratio' => '4:3', 'medida' => '1200×900'], 'max_texto' => 1500,
            'hashtags_optimos' => 0, 'max_hashtags' => 0, 'tipos' => ['novedad', 'evento', 'oferta', 'alerta'],
            'recomendaciones' => 'Post local con imagen 4:3 (1200×900), texto corto + CTA · tipos: novedad/evento/oferta/alerta',
        ],
        'telegram' => ['max_texto' => 4096, 'hashtags_optimos' => 0, 'max_hashtags' => 5,
            'recomendaciones' => 'Solo mensajes directos (DM)'],
        'whatsapp' => ['max_texto' => 65536, 'hashtags_optimos' => 0, 'max_hashtags' => 0,
            'recomendaciones' => 'Solo mensajes directos (DM)'],
    ];
}

/** Specs efectivas de una plataforma: fila editada en gr_formatos o defaults. */
function gr_format_specs(PDO $pdo, string $plataforma): array
{
    $defaults = gr_format_defaults()[$plataforma] ?? [];
    try {
        $st = $pdo->prepare('SELECT specs_json FROM gr_formatos WHERE plataforma = ?');
        $st->execute([$plataforma]);
        $json = $st->fetchColumn();
        if ($json) {
            $custom = json_decode((string) $json, true);
            if (is_array($custom) && $custom) { return array_replace($defaults, $custom); }
        }
    } catch (Throwable $e) { /* defaults */ }
    return $defaults;
}

/**
 * Validación dry-run local de un post contra las specs de una plataforma.
 * $payload: ['texto'=>, 'hashtags'=>[], 'media'=>[{url,tipo}], 'tipo'=>, 'link'=>]
 * @return array{ok:bool,errors:array,warnings:array}
 */
function gr_validate_post(PDO $pdo, string $plataforma, array $payload): array
{
    $specs = gr_format_specs($pdo, $plataforma);
    $errors = [];
    $warnings = [];
    $pl = gr_platform($plataforma);
    if (!$pl) {
        return ['ok' => false, 'errors' => ['Plataforma desconocida.'], 'warnings' => []];
    }
    if (!in_array('publish', $pl['capacidades'], true)) {
        $errors[] = $pl['nombre'] . ' no admite publicación (solo mensajería).';
    }
    $texto = (string) ($payload['texto'] ?? '');
    $hashtags = (array) ($payload['hashtags'] ?? []);
    $media = (array) ($payload['media'] ?? []);
    $len = function_exists('mb_strlen') ? mb_strlen($texto) : strlen($texto);
    $max = (int) ($specs['max_texto'] ?? 0);
    if ($max > 0 && $len > $max) {
        $errors[] = "Texto de $len caracteres supera el máximo de $max en " . $pl['nombre'] . '.';
    }
    $maxH = (int) ($specs['max_hashtags'] ?? 0);
    $optH = (int) ($specs['hashtags_optimos'] ?? 0);
    if ($maxH > 0 && count($hashtags) > $maxH) {
        $errors[] = count($hashtags) . " hashtags superan el máximo de $maxH en " . $pl['nombre'] . '.';
    } elseif ($optH > 0 && count($hashtags) > $optH) {
        $warnings[] = 'Se recomiendan ' . $optH . ' hashtags como máximo en ' . $pl['nombre'] . ' (llevas ' . count($hashtags) . ').';
    }
    if (!empty($specs['requiere_video'])) {
        $hasVideo = false;
        foreach ($media as $m) { if (($m['tipo'] ?? '') === 'video') { $hasVideo = true; } }
        if (!$hasVideo) { $errors[] = $pl['nombre'] . ' requiere un vídeo.'; }
    }
    if (!empty($specs['requiere_media']) && !$media) {
        $errors[] = $pl['nombre'] . ' requiere al menos una imagen o vídeo.';
    }
    if ($plataforma === 'instagram' && !$media && ($payload['tipo'] ?? '') !== 'texto') {
        $warnings[] = 'Instagram funciona mejor con imagen o vídeo.';
    }
    if ($plataforma === 'instagram' && count($media) > (int) ($specs['carrusel_max'] ?? 10)) {
        $errors[] = 'El carrusel de Instagram admite ' . ($specs['carrusel_max'] ?? 10) . ' elementos como máximo.';
    }
    if ($plataforma === 'reddit' && preg_match('/¡?(compra|oferta|descuento)/iu', $texto)) {
        $warnings[] = 'Reddit penaliza el tono promocional agresivo: revisa el texto.';
    }
    if ($plataforma === 'google_business' && $len > 0 && !preg_match('/(llama|visita|reserva|pide|entra|descubre|infórmate|informate)/iu', $texto)) {
        $warnings[] = 'Los posts de Google Business rinden mejor con una llamada a la acción (CTA).';
    }
    return ['ok' => $errors === [], 'errors' => $errors, 'warnings' => $warnings];
}

/**
 * Adaptación automática del texto/hashtags a una plataforma.
 * @return array{texto:string,hashtags:array,ajustes:array}  ajustes = avisos de qué se tocó
 */
function gr_adapt_text(PDO $pdo, string $plataforma, string $texto, array $hashtags = []): array
{
    $specs = gr_format_specs($pdo, $plataforma);
    $ajustes = [];
    $max = (int) ($specs['max_texto'] ?? 0);
    $optH = (int) ($specs['hashtags_optimos'] ?? 0);
    if ($optH >= 0 && count($hashtags) > $optH) {
        $hashtags = array_slice($hashtags, 0, max($optH, 0));
        $ajustes[] = 'Hashtags limitados a ' . $optH . '.';
    }
    // el bloque de hashtags cuenta para el límite de texto en la mayoría de redes
    $bloqueH = $hashtags ? ' ' . implode(' ', array_map(
        static fn($h) => str_starts_with((string) $h, '#') ? $h : '#' . $h, $hashtags)) : '';
    $lenFn = function_exists('mb_strlen') ? 'mb_strlen' : 'strlen';
    if ($max > 0 && $lenFn($texto . $bloqueH) > $max) {
        $budget = $max - $lenFn($bloqueH) - 1;
        if ($budget < 20) { // no cabe ni un texto mínimo con hashtags: quitar hashtags
            $hashtags = [];
            $bloqueH = '';
            $budget = $max - 1;
            $ajustes[] = 'Hashtags eliminados por falta de espacio.';
        }
        $corte = function_exists('mb_substr') ? mb_substr($texto, 0, $budget) : substr($texto, 0, $budget);
        // elipsis inteligente: cortar en el último espacio
        $sp = function_exists('mb_strrpos') ? mb_strrpos($corte, ' ') : strrpos($corte, ' ');
        if ($sp !== false && $sp > $budget * 0.6) {
            $corte = function_exists('mb_substr') ? mb_substr($corte, 0, $sp) : substr($corte, 0, $sp);
        }
        $texto = rtrim($corte, " \t\n.,;:") . '…';
        $ajustes[] = 'Texto recortado a ' . $max . ' caracteres.';
    }
    return ['texto' => $texto, 'hashtags' => $hashtags, 'ajustes' => $ajustes];
}
