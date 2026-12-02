<?php
/**
 * GOOGLE BUSINESS · Capa de conexión a IA (Sección 8) — arquitectura modular.
 *
 * Métodos soportados (ajuste gb_ia_proveedor en core_settings):
 *   plataforma → motor IA propio de NEXGESTION (si el core lo expone:
 *                función app_ai_generate($prompt, $opts) o ai_generate()).
 *   openai | anthropic | gemini | deepseek → API externa con clave propia
 *                (ajustes gb_ia_key_openai, gb_ia_key_anthropic, …).
 *   plantillas → generador local basado en plantillas (sin coste, sin red):
 *                garantiza que TODAS las funciones IA del módulo funcionen
 *                aunque no haya ningún proveedor configurado.
 *   off        → modo sin IA: las vistas ocultan/deshabilitan los botones IA
 *                (gb_ai_disponible() === false).
 *
 * Para añadir un proveedor nuevo: añadir entrada en gb_ai_proveedores() y un
 * case en gb_ai_llamar_api(). Nada más — el resto del módulo solo usa
 * gb_ai_generate($tarea, $prompt, $ctx).
 *
 * Modelo por tarea: gb_ia_model_posts / gb_ia_model_reviews / gb_ia_model_seo.
 * Modo por defecto "sugerir y aprobar"; el modo automático solo se aplica a
 * casos seguros (reseñas 4-5★) y se controla por ficha (gb_listings.modo_ia).
 */

require_once __DIR__ . '/helpers.php';

/** Catálogo de proveedores configurables desde la vista de configuración. */
function gb_ai_proveedores(): array {
    return [
        'plataforma' => ['label' => 'IA de la plataforma (NEXGESTION)', 'necesita_key' => false,
                         'modelos' => ['por-defecto']],
        'openai'     => ['label' => 'OpenAI (ChatGPT)',   'necesita_key' => true,
                         'modelos' => ['gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini']],
        'anthropic'  => ['label' => 'Anthropic (Claude)', 'necesita_key' => true,
                         'modelos' => ['claude-haiku-4-5', 'claude-sonnet-5', 'claude-opus-4-8']],
        'gemini'     => ['label' => 'Google Gemini',      'necesita_key' => true,
                         'modelos' => ['gemini-2.0-flash', 'gemini-2.5-pro']],
        'deepseek'   => ['label' => 'DeepSeek',           'necesita_key' => true,
                         'modelos' => ['deepseek-chat', 'deepseek-reasoner']],
        'plantillas' => ['label' => 'Plantillas locales (sin IA externa)', 'necesita_key' => false,
                         'modelos' => ['plantillas-v1']],
    ];
}

/** Tareas IA del módulo (para elegir proveedor/modelo por tipo de tarea). */
function gb_ai_tareas(): array {
    return [
        'posts'   => ['label' => 'Redacción de publicaciones'],
        'reviews' => ['label' => 'Respuesta a reseñas y preguntas'],
        'seo'     => ['label' => 'Sugerencias SEO e informes'],
    ];
}

/** Proveedor configurado ('off' si modo sin IA). */
function gb_ai_proveedor_actual(): string {
    $p = (string)gb_setting_get('gb_ia_proveedor', 'plantillas');
    return isset(gb_ai_proveedores()[$p]) || $p === 'off' ? $p : 'plantillas';
}

/** ¿Hay alguna IA disponible? (false = ocultar botones IA en las vistas). */
function gb_ai_disponible(): bool {
    return gb_ai_proveedor_actual() !== 'off';
}

/** Modelo configurado para una tarea (posts|reviews|seo). */
function gb_ai_modelo(string $tarea): string {
    $prov = gb_ai_proveedor_actual();
    $m = (string)gb_setting_get('gb_ia_model_' . $tarea, '');
    if ($m !== '') return $m;
    $modelos = gb_ai_proveedores()[$prov]['modelos'] ?? ['por-defecto'];
    return $modelos[0];
}

/**
 * Punto de entrada ÚNICO del módulo a la IA.
 * $tarea: posts | reviews | seo — $ctx: ['listing'=>fila, 'tono'=>…, 'idioma'=>…].
 * Devuelve ['ok'=>bool, 'texto'=>string, 'proveedor'=>string, 'error'?].
 */
function gb_ai_generate(string $tarea, string $prompt, array $ctx = []): array {
    $prov = gb_ai_proveedor_actual();
    if ($prov === 'off') {
        return ['ok' => false, 'texto' => '', 'proveedor' => 'off',
                'error' => 'Las funciones de IA están desactivadas en la configuración.'];
    }
    $listing = $ctx['listing'] ?? null;
    $tono    = $ctx['tono']   ?? ($listing['tono_marca'] ?? 'cercano');
    $idioma  = $ctx['idioma'] ?? ($listing['idioma_respuesta'] ?? 'es');
    $sistema = 'Eres el asistente de marketing local de "' . ($listing['nombre'] ?? 'el negocio') . '"'
             . ($listing ? ' (' . ($listing['categoria_principal'] ?? 'negocio local') . ', ' . (($listing['zona_servicio'] ?? '') !== '' ? $listing['zona_servicio'] : ($listing['direccion'] ?? '')) . ')' : '')
             . '. Tono: ' . (gb_tonos_marca()[$tono]['label'] ?? $tono)
             . '. Responde SIEMPRE en el idioma "' . $idioma . '" y sin inventar datos.';

    if ($prov === 'plantillas') {
        return gb_ai_plantillas($tarea, $prompt, $ctx);
    }
    if ($prov === 'plataforma') {
        foreach (['app_ai_generate', 'ai_generate', 'core_ai_generate'] as $fn) {
            if (function_exists($fn)) {
                try {
                    $out = $fn($sistema . "\n\n" . $prompt, ['task' => 'google_bussines.' . $tarea]);
                    $txt = is_array($out) ? (string)($out['text'] ?? $out['texto'] ?? '') : (string)$out;
                    if ($txt !== '') return ['ok' => true, 'texto' => trim($txt), 'proveedor' => 'plataforma'];
                } catch (Throwable $e) {
                    return ['ok' => false, 'texto' => '', 'proveedor' => 'plataforma', 'error' => 'Motor IA de la plataforma: ' . $e->getMessage()];
                }
            }
        }
        // Sin motor de plataforma en este entorno → degradar a plantillas.
        $r = gb_ai_plantillas($tarea, $prompt, $ctx);
        $r['proveedor'] = 'plataforma (fallback plantillas)';
        return $r;
    }
    $r = gb_ai_llamar_api($prov, gb_ai_modelo($tarea), $sistema, $prompt);
    if (!$r['ok'] && !empty($r['degradar'])) {
        // Proveedor caído/sin saldo → plantillas locales, avisando en el texto del proveedor.
        $f = gb_ai_plantillas($tarea, $prompt, $ctx);
        $f['proveedor'] = $prov . ' (sin servicio: usado generador local)';
        $f['aviso'] = $r['error'] ?? '';
        return $f;
    }
    return $r;
}

/** Llamada HTTP a un proveedor externo. Devuelve ok/texto/error(+degradar). */
function gb_ai_llamar_api(string $prov, string $modelo, string $sistema, string $prompt): array {
    $key = (string)gb_setting_get('gb_ia_key_' . $prov, '');
    if ($key === '' && $prov === 'deepseek') $key = (string)getenv('DEEPSEEK_API_KEY');
    if ($key === '') {
        return ['ok' => false, 'texto' => '', 'proveedor' => $prov, 'degradar' => true,
                'error' => 'Falta la clave API de ' . (gb_ai_proveedores()[$prov]['label'] ?? $prov) . ' en Configuración.'];
    }
    $headers = ['Content-Type: application/json'];
    switch ($prov) {
        case 'openai':
            $url = 'https://api.openai.com/v1/chat/completions';
            $headers[] = 'Authorization: Bearer ' . $key;
            $body = ['model' => $modelo, 'max_tokens' => 700,
                     'messages' => [['role' => 'system', 'content' => $sistema], ['role' => 'user', 'content' => $prompt]]];
            $extract = fn($j) => $j['choices'][0]['message']['content'] ?? '';
            break;
        case 'deepseek':
            $url = 'https://api.deepseek.com/chat/completions';
            $headers[] = 'Authorization: Bearer ' . $key;
            $body = ['model' => $modelo, 'max_tokens' => 700,
                     'messages' => [['role' => 'system', 'content' => $sistema], ['role' => 'user', 'content' => $prompt]]];
            $extract = fn($j) => $j['choices'][0]['message']['content'] ?? '';
            break;
        case 'anthropic':
            $url = 'https://api.anthropic.com/v1/messages';
            $headers[] = 'x-api-key: ' . $key;
            $headers[] = 'anthropic-version: 2023-06-01';
            $body = ['model' => $modelo, 'max_tokens' => 700, 'system' => $sistema,
                     'messages' => [['role' => 'user', 'content' => $prompt]]];
            $extract = fn($j) => $j['content'][0]['text'] ?? '';
            break;
        case 'gemini':
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($modelo) . ':generateContent?key=' . rawurlencode($key);
            $body = ['contents' => [['parts' => [['text' => $sistema . "\n\n" . $prompt]]]],
                     'generationConfig' => ['maxOutputTokens' => 700]];
            $extract = fn($j) => $j['candidates'][0]['content']['parts'][0]['text'] ?? '';
            break;
        default:
            return ['ok' => false, 'texto' => '', 'proveedor' => $prov, 'degradar' => true, 'error' => 'Proveedor desconocido.'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($raw === false) {
        return ['ok' => false, 'texto' => '', 'proveedor' => $prov, 'degradar' => true, 'error' => 'Sin conexión con ' . $prov . ': ' . $err];
    }
    $j = json_decode((string)$raw, true) ?: [];
    if ($code >= 400) {
        $msg = $j['error']['message'] ?? $j['error'] ?? ('HTTP ' . $code);
        return ['ok' => false, 'texto' => '', 'proveedor' => $prov, 'degradar' => true,
                'error' => 'Error de ' . $prov . ': ' . (is_string($msg) ? $msg : json_encode($msg))];
    }
    $txt = trim((string)$extract($j));
    if ($txt === '') {
        return ['ok' => false, 'texto' => '', 'proveedor' => $prov, 'degradar' => true, 'error' => 'Respuesta vacía de ' . $prov . '.'];
    }
    return ['ok' => true, 'texto' => $txt, 'proveedor' => $prov . ' · ' . $modelo];
}

/**
 * Generador local por plantillas — sin red ni coste. Cubre las tareas del
 * módulo con textos correctos en español adaptados al tono y al contexto.
 * $ctx extra según tarea: review (fila gb_reviews), pregunta (fila), tema,
 * tipo_post, keyword(s), datos (array libre para informes).
 */
function gb_ai_plantillas(string $tarea, string $prompt, array $ctx = []): array {
    $l      = $ctx['listing'] ?? [];
    $nombre = $l['nombre'] ?? 'nuestro negocio';
    $tono   = $ctx['tono'] ?? ($l['tono_marca'] ?? 'cercano');
    $firma  = $tono === 'formal' ? 'Atentamente, el equipo de ' . $nombre
            : ($tono === 'comercial' ? '¡Te esperamos en ' . $nombre . '!' : 'Un saludo del equipo de ' . $nombre . ' 😊');

    if ($tarea === 'reviews') {
        $rev    = $ctx['review'] ?? null;
        $rating = (int)($rev['rating'] ?? 5);
        $autor  = trim((string)($rev['autor'] ?? '')) ?: 'nuestro cliente';
        if (isset($ctx['pregunta'])) {
            $texto = ($tono === 'formal' ? 'Gracias por su consulta. ' : '¡Gracias por tu pregunta! ')
                   . 'En ' . $nombre . ' estaremos encantados de ayudarte'
                   . (!empty($l['telefono']) ? ' — también puedes llamarnos al ' . $l['telefono'] : '')
                   . '. ' . $firma;
        } elseif ($rating >= 4) {
            $texto = ($tono === 'formal'
                    ? 'Muchas gracias por su valoración, ' . $autor . '. Nos alegra saber que su experiencia en ' . $nombre . ' fue positiva. Esperamos poder atenderle de nuevo muy pronto. '
                    : '¡Mil gracias por tus ' . $rating . ' estrellas, ' . $autor . '! Nos alegra un montón que disfrutaras de tu visita a ' . $nombre . '. ¡Te esperamos pronto! ')
                   . $firma;
        } else {
            $texto = ($tono === 'formal'
                    ? 'Lamentamos que su experiencia no haya sido la esperada, ' . $autor . '. Nos tomamos muy en serio su opinión y nos gustaría conocer los detalles para poder mejorar. Puede contactarnos'
                    : 'Sentimos mucho que tu experiencia no fuera buena, ' . $autor . '. Queremos arreglarlo: escríbenos o llámanos')
                   . (!empty($l['telefono']) ? ' en el ' . $l['telefono'] : '')
                   . ' y lo resolveremos personalmente. ' . $firma;
        }
        return ['ok' => true, 'texto' => $texto, 'proveedor' => 'plantillas'];
    }

    if ($tarea === 'posts') {
        $tema = trim((string)($ctx['tema'] ?? $prompt)) ?: 'novedades';
        $tipo = $ctx['tipo_post'] ?? 'novedad';
        $zona = (string)($l['zona_servicio'] ?? '');
        $abre = ['oferta'  => '🎉 ¡Oferta especial en ' . $nombre . '!',
                 'evento'  => '📅 ¡Apunta la fecha! Nuevo evento en ' . $nombre . '.',
                 'novedad' => '✨ Novedades en ' . $nombre . ':'][$tipo] ?? '✨ ' . $nombre;
        $texto = $abre . ' ' . ucfirst($tema) . '.'
               . ' Somos tu ' . strtolower($l['categoria_principal'] ?? 'negocio de confianza')
               . ($zona ? ' en ' . $zona : '') . '.'
               . ($tono === 'comercial' ? ' Plazas/unidades limitadas, ¡no lo dejes escapar!' : '')
               . ' ' . $firma;
        return ['ok' => true, 'texto' => $texto, 'proveedor' => 'plantillas'];
    }

    // seo → sugerencias/informes en lenguaje natural a partir de $ctx['datos'].
    $datos = $ctx['datos'] ?? [];
    $lineas = [];
    foreach ($datos as $k => $v) {
        if (is_scalar($v)) $lineas[] = '- ' . $k . ': ' . $v;
    }
    $texto = 'Resumen para ' . $nombre . ":\n" . implode("\n", $lineas)
           . ($lineas ? "\n\n" : '')
           . 'Recomendación general: mantén la ficha completa, responde todas las reseñas en menos de 48h y publica al menos una novedad semanal para sostener la posición local.';
    if (trim($prompt) !== '' && !$datos) $texto = $prompt;
    return ['ok' => true, 'texto' => $texto, 'proveedor' => 'plantillas'];
}
