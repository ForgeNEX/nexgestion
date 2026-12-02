<?php
/**
 * BLOG · Generador local de reserva (sin IA externa) para las 3 acciones IA
 * del módulo (blog_ai_write / blog_ai_seo / blog_ai_excerpt).
 *
 * PROBLEMA que resuelve: las 3 acciones dependían 100% de AIEngine (DeepSeek);
 * si el proveedor falla por CUALQUIER motivo (sin saldo, sin API key, sin red,
 * el core no expone la clase…) el botón «Generar» devolvía un error y el
 * usuario veía «la IA no funciona» aunque la funcionalidad en sí (redactar un
 * borrador, sugerir SEO, resumir) es perfectamente resoluble sin depender de
 * un proveedor externo. Mismo patrón que google_bussines/includes/ai.php
 * (proveedor "plantillas"): garantizar que el botón SIEMPRE entrega un
 * resultado usable.
 *
 * Las 3 acciones intentan primero AIEngine (mejor calidad); si falla por lo
 * que sea, caen aquí en vez de devolver un error. La respuesta final incluye
 * 'engine' => 'local' para que la vista pueda avisar con un matiz, sin que se
 * vea como un fallo.
 */

if (!function_exists('bg_ai_keywords')) {
    /** Palabras clave más frecuentes de un texto (sin stopwords), con #. */
    function bg_ai_keywords(string $text, int $n = 6): array {
        $stop = ['para', 'con', 'los', 'las', 'del', 'que', 'una', 'uno', 'por', 'como', 'esta',
            'este', 'esto', 'sus', 'son', 'les', 'muy', 'mas', 'más', 'pero', 'sin', 'sobre',
            'entre', 'todo', 'toda', 'todos', 'todas', 'cada', 'donde', 'cuando', 'porque'];
        $text = mb_strtolower(strip_tags($text));
        $words = preg_split('/[^\p{L}0-9]+/u', $text) ?: [];
        $freq = [];
        foreach ($words as $w) {
            if (mb_strlen($w) < 4 || in_array($w, $stop, true)) continue;
            $freq[$w] = ($freq[$w] ?? 0) + 1;
        }
        arsort($freq);
        $out = [];
        foreach (array_keys($freq) as $w) {
            $out[] = '#' . $w;
            if (count($out) >= $n) break;
        }
        return $out;
    }
}

if (!function_exists('bg_ai_fallback_write')) {
    /**
     * Borrador completo sin IA externa: título, SEO, extracto, HTML y hashtags.
     * Redacta párrafos ya terminados (no instrucciones tipo «desarrolla aquí la
     * idea de…»): el usuario pidió que la IA ESCRIBA el texto, no que le deje
     * un esquema para escribirlo él. Sigue siendo una plantilla genérica (sin
     * motor externo no hay forma de generar contenido realmente original),
     * pero se lee como un artículo terminado que se puede editar o mandar
     * directamente a «Analizar estructura y SEO».
     */
    function bg_ai_fallback_write(string $topic, string $ideas, string $sector): array {
        $topic   = trim($topic);
        $sector  = trim($sector);
        $topicLc = mb_strtolower($topic);
        $sectorPhrase = $sector !== '' ? ' en el sector de ' . mb_strtolower($sector) : '';
        $ideaLines = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', $ideas) ?: [])));

        $topicCap = mb_strtoupper(mb_substr($topic, 0, 1)) . mb_substr($topic, 1);
        $title    = rtrim($topicCap, '.') . ': guía completa' . ($sector !== '' ? ' para ' . $sector : '');
        $seoTitle = mb_substr($title, 0, 60);
        // Extracto en DOS frases (no una línea seca de relleno): la primera
        // engancha, la segunda promete algo concreto que se va a encontrar
        // dentro. Varias plantillas para que no se repita post tras post.
        $excerptTpls = [
            ['Todo lo que necesitas saber sobre %s%s.', 'Consejos claros y directos que puedes aplicar hoy mismo.'],
            ['¿Por dónde empezar con %s%s? Aquí tienes la guía que te faltaba.', 'Sin rodeos: lo importante, explicado paso a paso.'],
            ['%s%s tiene más matices de los que parece a simple vista.', 'Te contamos qué mirar y qué errores evitar desde el principio.'],
            ['Lo esencial sobre %s%s, explicado sin relleno.', 'Ideas prácticas, directas y fáciles de poner en marcha.'],
            ['Una mirada clara a %s%s, con ejemplos y pasos concretos.', 'Para que lo entiendas de una vez y dejes de darle vueltas.'],
        ];
        $excerptPick = $excerptTpls[array_rand($excerptTpls)];
        $excerptFirst = sprintf($excerptPick[0], $topicLc, $sectorPhrase);
        $excerptFirst = mb_strtoupper(mb_substr($excerptFirst, 0, 1)) . mb_substr($excerptFirst, 1);
        $excerpt = $excerptFirst . ' ' . $excerptPick[1];
        $excerpt = mb_substr($excerpt, 0, 260);

        $sections = $ideaLines !== [] ? array_slice($ideaLines, 0, 6) : [
            'Qué debes tener en cuenta',
            'Los primeros pasos',
            'Errores comunes que conviene evitar',
            'Consejos prácticos que marcan la diferencia',
        ];

        $e = fn(string $t) => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');

        // El cuerpo de cada sección habla del TEMA general (no repite el
        // título del H2, ya visible justo encima) para que se lea como texto
        // ya escrito y no como una plantilla rellenada palabra por palabra.
        $bodies = [
            'Lo habitual es empezar por lo básico, observar los resultados y ajustar el enfoque sobre la marcha: no hace falta dominar %s desde el primer día, sino avanzar con orden y sin dejar cabos sueltos por el camino.',
            'Conviene mirar primero el contexto: no todas las situaciones son iguales, y lo que funciona en un caso de %s puede no ser lo más adecuado en otro. Dedicar un momento a analizarlo suele ahorrar tiempo y disgustos más adelante.',
            'Un error habitual es querer resolverlo todo de golpe. Es preferible dividir %s en pasos pequeños, comprobar que cada uno funciona bien y solo entonces pasar al siguiente.',
            'Aquí conviene apoyarse en ejemplos reales: pensar en casos concretos de %s, comparar opciones distintas y fijarse en lo que ya le ha funcionado a otros ayuda a tomar decisiones con más criterio.',
            'Hace falta más constancia que perfección: los ajustes pequeños y sostenidos en el tiempo suelen dar mejor resultado en %s que los cambios drásticos puntuales.',
            'Este punto no va aislado, sino conectado con el resto del proceso de %s. Tenerlo en cuenta desde el principio evita tener que volver atrás más adelante.',
        ];

        // Gancho de apertura: la primera frase es la que decide si alguien
        // sigue leyendo o se va. Varias plantillas para no repetir siempre
        // el mismo arranque genérico («Cuando se habla de…») en todos los posts.
        $hooks = [
            'Casi nadie se para a pensarlo hasta que algo sale mal: %s%s tiene más importancia de la que parece, y hacerlo bien (o mal) se nota antes de lo que crees.',
            '¿Cuántas veces has dejado %s%s para «más adelante»? Es uno de esos temas que parecen menores hasta que dejan de serlo.',
            'Hay quien piensa que %s%s es un detalle sin importancia — y ese es precisamente el error más caro que se puede cometer.',
            'Pocas cosas influyen tanto en el resultado final como %s%s, y sin embargo es de lo que menos se habla en el día a día.',
        ];
        $hookTpl = $hooks[array_rand($hooks)];
        $hookText = sprintf($hookTpl, $e($topicLc), $e($sectorPhrase));
        $hookText = mb_strtoupper(mb_substr($hookText, 0, 1)) . mb_substr($hookText, 1);

        $html = '<p>' . $hookText . ' En este artículo vamos al grano: qué tener en cuenta, cómo evitar los fallos '
              . 'más típicos y qué puedes aplicar ya mismo.</p>';

        foreach ($sections as $i => $sec) {
            $body = sprintf($bodies[$i % count($bodies)], $e($topicLc));
            $html .= '<h2>' . $e($sec) . '</h2><p>' . $body . '</p>';
        }

        $html .= '<h2>Conclusión</h2><p>En definitiva, ' . $e($topicLc) . $e($sectorPhrase) . ' es un terreno que '
               . 'conviene tomarse con calma: entender bien cada paso, aplicarlo con constancia y revisar los '
               . 'resultados de vez en cuando. Con ese enfoque, los resultados acaban llegando.</p>';

        $hashtags = bg_ai_keywords($topic . ' ' . $sector . ' ' . $ideas, 6);
        if (!$hashtags) $hashtags = ['#blog'];

        return [
            'title'        => $title,
            'seo_title'    => $seoTitle,
            'excerpt'      => $excerpt,
            'content_html' => $html,
            'hashtags'     => $hashtags,
        ];
    }
}

if (!function_exists('bg_ai_fallback_seo')) {
    /** Título SEO + hashtags sin IA externa, a partir del propio contenido. */
    function bg_ai_fallback_seo(string $title, string $content): array {
        $seoTitle = mb_substr(trim($title) !== '' ? trim($title) : mb_substr(strip_tags($content), 0, 60), 0, 60);
        $hashtags = bg_ai_keywords($title . ' ' . $content, 7);
        if (!$hashtags) $hashtags = ['#blog'];
        return ['seo_title' => $seoTitle, 'hashtags' => $hashtags];
    }
}

if (!function_exists('bg_ai_fallback_excerpt')) {
    /** Extracto sin IA externa: primer fragmento legible del contenido. */
    function bg_ai_fallback_excerpt(string $content): array {
        $text = trim((string)preg_replace('/\s+/', ' ', $content));
        $excerpt = mb_substr($text, 0, 157);
        if (mb_strlen($text) > 157) $excerpt .= '…';
        return ['excerpt' => $excerpt];
    }
}
