<?php
/**
 * NEX Obras · gob_mercado_precios — librería del módulo.
 *
 * Estudios de precios de mercado: busca en internet por concepto + ubicación,
 * captura las páginas encontradas, extrae precios ESTRUCTURADOS del texto real
 * descargado y los guarda con su fuente, fecha y fiabilidad. Desde ahí se
 * promocionan al Banco de precios (gob_precios, de gob_presupuestos), que es la
 * 4ª fuente de la cascada del motor de Presupuestos IA.
 *
 * PRINCIPIO INNEGOCIABLE — NUNCA se inventa un precio:
 *  · La búsqueda devuelve páginas REALES (con su URL). Si no hay internet, lo dice.
 *  · La IA solo ESTRUCTURA el texto ya descargado de esa página. No se le pide
 *    "¿cuánto vale X?"; se le pide "extrae los precios que aparecen en este texto".
 *  · Si la IA no está disponible se usa un extractor heurístico propio, y lo que
 *    saque queda marcado como `heuristico` + sin verificar.
 *  · Todo precio guarda de dónde salió (fuente_url) y con qué método (metodo).
 *
 * Convenciones de la suite (BUILD_SPEC): prefijo gobm_, portabilidad SQL vía
 * gob_sql_*, catálogos de dominio vía gob_catalog(), probes para tocar hermanos.
 */

require_once __DIR__ . '/../gob_base/lib.php';
require_once __DIR__ . '/includes/precio_form.php';   // gobm_precio_modal_html()

// ═══════════════════════════════════════════════════════════════════════════
// 1 · CATÁLOGOS DE DOMINIO (configurables por empresa vía gob_catalog)
// ═══════════════════════════════════════════════════════════════════════════

/** Unidades de medición habituales en construcción y reformas. */
function gobm_unidades(): array {
    return gob_catalog('mercado_precios.unidades', [
        'm2'       => ['label' => 'm²',        'color' => 'indigo'],
        'm3'       => ['label' => 'm³',        'color' => 'indigo'],
        'ml'       => ['label' => 'ml',        'color' => 'indigo'],
        'ud'       => ['label' => 'ud',        'color' => 'slate'],
        'kg'       => ['label' => 'kg',        'color' => 'slate'],
        'tn'       => ['label' => 't',         'color' => 'slate'],
        'h'        => ['label' => 'hora',      'color' => 'amber'],
        'jornada'  => ['label' => 'jornada',   'color' => 'amber'],
        'pa'       => ['label' => 'partida alzada', 'color' => 'purple'],
    ]);
}

function gobm_unidad_label(?string $u): string {
    return gobm_unidades()[(string)$u]['label'] ?? (string)$u;
}

/** Estados de un estudio de precios. */
function gobm_estados_estudio(): array {
    return gob_catalog('mercado_precios.estados_estudio', [
        'borrador'  => ['label' => 'Borrador',  'color' => 'slate',  'icon' => 'file-pen'],
        'buscando'  => ['label' => 'Buscando',  'color' => 'amber',  'icon' => 'loader'],
        'revision'  => ['label' => 'En revisión', 'color' => 'blue', 'icon' => 'eye'],
        'cerrado'   => ['label' => 'Cerrado',   'color' => 'green',  'icon' => 'check-check'],
        'archivado' => ['label' => 'Archivado', 'color' => 'slate',  'icon' => 'archive'],
    ]);
}

/** Estados de un resultado web dentro de un estudio. */
function gobm_estados_resultado(): array {
    return gob_catalog('mercado_precios.estados_resultado', [
        'nuevo'      => ['label' => 'Sin capturar', 'color' => 'slate',  'icon' => 'link'],
        'capturado'  => ['label' => 'Capturado',    'color' => 'blue',   'icon' => 'download'],
        'extraido'   => ['label' => 'Precios extraídos', 'color' => 'green', 'icon' => 'euro'],
        'sin_precios'=> ['label' => 'Sin precios',  'color' => 'amber',  'icon' => 'search-x'],
        'error'      => ['label' => 'Error',        'color' => 'red',    'icon' => 'triangle-alert'],
        'descartado' => ['label' => 'Descartado',   'color' => 'slate',  'icon' => 'trash-2'],
    ]);
}

/**
 * Fiabilidad de un precio. NO se envuelve en gob_catalog: gobierna la lógica de
 * ordenación/aviso y la promoción al banco (sistema puro, ver BUILD_SPEC §9).
 */
function gobm_fiabilidades(): array {
    return [
        'alta'  => ['label' => 'Alta',  'color' => 'green', 'icon' => 'shield-check',
                    'ayuda' => 'Banco de precios oficial o tarifa de proveedor.'],
        'media' => ['label' => 'Media', 'color' => 'amber', 'icon' => 'shield',
                    'ayuda' => 'Portal del sector o precio publicado sin desglose.'],
        'baja'  => ['label' => 'Baja',  'color' => 'red',   'icon' => 'shield-alert',
                    'ayuda' => 'Fuente genérica: contrastar antes de presupuestar.'],
    ];
}

/**
 * Cómo se obtuvo el precio. Sistema puro: distingue lo verificable de lo que no.
 */
function gobm_metodos(): array {
    return [
        'ia'         => ['label' => 'IA sobre página real', 'color' => 'purple', 'icon' => 'sparkles',
                         'ayuda' => 'La IA estructuró el texto descargado de la URL. Revisable contra el original.'],
        'heuristico' => ['label' => 'Extracción automática', 'color' => 'amber', 'icon' => 'regex',
                         'ayuda' => 'Detectado por patrón de texto, sin IA. Conviene revisarlo.'],
        'manual'     => ['label' => 'Introducido a mano',   'color' => 'blue',   'icon' => 'pencil',
                         'ayuda' => 'Lo tecleó una persona.'],
        'import'     => ['label' => 'Importado',            'color' => 'slate',  'icon' => 'upload',
                         'ayuda' => 'Vino de un CSV o pegado desde una tarifa.'],
    ];
}

/** Tipos de fuente. */
function gobm_tipos_fuente(): array {
    return gob_catalog('mercado_precios.tipos_fuente', [
        'banco_precios'   => ['label' => 'Banco de precios', 'color' => 'green'],
        'administracion'  => ['label' => 'Administración',   'color' => 'blue'],
        'proveedor'       => ['label' => 'Proveedor',        'color' => 'indigo'],
        'portal_reformas' => ['label' => 'Portal de reformas', 'color' => 'amber'],
        'web'             => ['label' => 'Web genérica',     'color' => 'slate'],
    ]);
}

/** Proveedores de búsqueda soportados. Sistema puro. */
function gobm_proveedores(): array {
    return [
        'duckduckgo' => ['label' => 'DuckDuckGo (sin clave)', 'necesita_clave' => false,
                         'ayuda' => 'Búsqueda web normal, sin contratar nada. Puede limitar el ritmo si se abusa.'],
        'brave'      => ['label' => 'Brave Search API',       'necesita_clave' => true,
                         'ayuda' => 'Requiere clave propia (X-Subscription-Token). Más estable y con cuota.'],
        'serper'     => ['label' => 'Serper.dev (Google)',    'necesita_clave' => true,
                         'ayuda' => 'Requiere clave propia. Resultados de Google.'],
    ];
}

// ═══════════════════════════════════════════════════════════════════════════
// 2 · AJUSTES DEL MÓDULO (gob_settings)
// ═══════════════════════════════════════════════════════════════════════════

/** Ajustes con sus valores por defecto. */
function gobm_ajustes(): array {
    return [
        'proveedor'      => (string)gob_setting_get('gobm_proveedor', 'duckduckgo'),
        'api_key'        => (string)gob_setting_get('gobm_api_key', ''),
        'max_resultados' => (int)gob_setting_get('gobm_max_resultados', 10),
        'timeout'        => (int)gob_setting_get('gobm_timeout', 20),
        'max_bytes'      => (int)gob_setting_get('gobm_max_bytes', 1500000),
        'usar_ia'        => (int)gob_setting_get('gobm_usar_ia', 1),
        'provincia_def'  => (string)gob_setting_get('gobm_provincia_def', 'Sevilla'),
    ];
}

/** User-Agent honesto e identificable para las descargas. */
function gobm_user_agent(): string {
    return (string)gob_setting_get('gobm_user_agent',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36');
}

// ═══════════════════════════════════════════════════════════════════════════
// 3 · HTTP: descarga honesta (nunca lanza; devuelve el fallo explicado)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * GET de una URL. Devuelve ['ok','code','body','error','final_url'].
 * Sin cURL disponible cae a file_get_contents con contexto de stream.
 */
function gobm_http_get(string $url, array $opts = []): array {
    $aj      = gobm_ajustes();
    $timeout = (int)($opts['timeout'] ?? $aj['timeout']);
    $maxB    = (int)($opts['max_bytes'] ?? $aj['max_bytes']);
    $headers = (array)($opts['headers'] ?? []);
    $post    = $opts['post'] ?? null;

    $url = trim($url);
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        return ['ok' => false, 'code' => 0, 'body' => '', 'error' => 'URL no válida.', 'final_url' => $url];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $hdr = array_merge(['Accept-Language: es-ES,es;q=0.9'], $headers);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 4,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_USERAGENT      => gobm_user_agent(),
            CURLOPT_HTTPHEADER     => $hdr,
            CURLOPT_ENCODING       => '',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post);
        }
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return ['ok' => false, 'code' => $code, 'body' => '', 'final_url' => $final ?: $url,
                    'error' => $err !== '' ? $err : 'No se pudo conectar con el sitio.'];
        }
        $body = (string)$body;
        if (strlen($body) > $maxB) $body = substr($body, 0, $maxB);
        return ['ok' => $code >= 200 && $code < 400, 'code' => $code, 'body' => $body,
                'final_url' => $final ?: $url,
                'error' => ($code >= 400) ? ('El sitio respondió HTTP ' . $code . '.') : null];
    }

    // Sin cURL: stream wrapper (requiere allow_url_fopen).
    $ctx = stream_context_create(['http' => [
        'method'  => $post !== null ? 'POST' : 'GET',
        'header'  => implode("\r\n", array_merge(
            ['User-Agent: ' . gobm_user_agent(), 'Accept-Language: es-ES,es;q=0.9'], $headers)),
        'content' => is_array($post) ? http_build_query($post) : (string)$post,
        'timeout' => $timeout,
        'follow_location' => 1,
        'max_redirects'   => 4,
        'ignore_errors'   => true,
    ]]);
    $body = @file_get_contents($url, false, $ctx, 0, $maxB);
    if ($body === false) {
        return ['ok' => false, 'code' => 0, 'body' => '', 'final_url' => $url,
                'error' => 'El servidor no puede salir a internet (sin cURL y sin allow_url_fopen).'];
    }
    $code = 200;
    foreach (($http_response_header ?? []) as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $code = (int)$m[1];
    }
    return ['ok' => $code >= 200 && $code < 400, 'code' => $code, 'body' => (string)$body,
            'final_url' => $url, 'error' => ($code >= 400) ? ('El sitio respondió HTTP ' . $code . '.') : null];
}

/** Dominio limpio (sin www) de una URL. */
function gobm_dominio(string $url): string {
    $h = (string)parse_url($url, PHP_URL_HOST);
    return strtolower(preg_replace('/^www\./i', '', $h));
}

// ═══════════════════════════════════════════════════════════════════════════
// 4 · BÚSQUEDA WEB
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Construye la consulta que se lanza a internet a partir de los campos del
 * estudio. Se guarda tal cual en gob_mp_estudios.consulta (auditable).
 */
function gobm_query_build(array $e): string {
    $partes = [];
    $partes[] = 'precio ' . trim((string)($e['concepto'] ?? ''));
    $uni = (string)($e['unidad'] ?? '');
    if ($uni !== '' && isset(gobm_unidades()[$uni])) {
        $partes[] = gobm_unidad_label($uni);
    }
    $muni = trim((string)($e['municipio'] ?? ''));
    $prov = trim((string)($e['provincia'] ?? ''));
    if ($muni !== '') $partes[] = $muni;
    if ($prov !== '' && strcasecmp($prov, $muni) !== 0) $partes[] = $prov;
    $partes[] = 'España';
    return trim(preg_replace('/\s+/u', ' ', implode(' ', array_filter($partes))));
}

/**
 * Busca en internet. Devuelve ['ok','results'=>[['titulo','url','snippet']],'error','proveedor'].
 * Nunca lanza: si no hay salida a internet o el proveedor falla, ok:false con
 * el motivo en claro (la UI lo enseña y ofrece alta manual).
 */
function gobm_search_web(string $query, array $opts = []): array {
    $aj    = gobm_ajustes();
    $prov  = (string)($opts['proveedor'] ?? $aj['proveedor']);
    $max   = max(1, min(25, (int)($opts['max'] ?? $aj['max_resultados'])));
    $query = trim($query);

    if ($query === '') {
        return ['ok' => false, 'results' => [], 'proveedor' => $prov, 'error' => 'La consulta está vacía.'];
    }
    if (!isset(gobm_proveedores()[$prov])) $prov = 'duckduckgo';

    if ($prov === 'brave' || $prov === 'serper') {
        $key = trim((string)$aj['api_key']);
        if ($key === '') {
            return ['ok' => false, 'results' => [], 'proveedor' => $prov,
                    'error' => 'El proveedor «' . gobm_proveedores()[$prov]['label'] . '» necesita una clave de API y no hay ninguna guardada (Fuentes y ajustes → Proveedor de búsqueda).'];
        }
        return $prov === 'brave'
            ? gobm_search_brave($query, $key, $max)
            : gobm_search_serper($query, $key, $max);
    }
    return gobm_search_ddg($query, $max);
}

/** DuckDuckGo HTML: búsqueda web normal, sin clave. */
function gobm_search_ddg(string $query, int $max): array {
    $r = gobm_http_get('https://html.duckduckgo.com/html/', [
        'post'    => ['q' => $query, 'kl' => 'es-es'],
        'headers' => ['Content-Type: application/x-www-form-urlencoded'],
    ]);
    if (!$r['ok']) {
        return ['ok' => false, 'results' => [], 'proveedor' => 'duckduckgo',
                'error' => 'No se pudo buscar en internet: ' . ($r['error'] ?? 'sin respuesta') . '.'];
    }

    $html = $r['body'];
    $out  = [];
    if (preg_match_all('#<a[^>]+class="[^"]*result__a[^"]*"[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $url = gobm_ddg_url_limpia(html_entity_decode($row[1], ENT_QUOTES, 'UTF-8'));
            if ($url === '') continue;
            $out[] = [
                'titulo'  => gobm_texto_plano($row[2]),
                'url'     => $url,
                'snippet' => '',
            ];
            if (count($out) >= $max) break;
        }
    }
    // Snippets (van en bloques result__snippet, en el mismo orden).
    if ($out && preg_match_all('#class="[^"]*result__snippet[^"]*"[^>]*>(.*?)</a>#is', $html, $ms)) {
        foreach ($ms[1] as $i => $sn) {
            if (!isset($out[$i])) break;
            $out[$i]['snippet'] = mb_substr(gobm_texto_plano($sn), 0, 400);
        }
    }

    if (!$out) {
        return ['ok' => false, 'results' => [], 'proveedor' => 'duckduckgo',
                'error' => 'La búsqueda no devolvió resultados legibles (el buscador puede estar limitando el ritmo). Prueba de nuevo en unos minutos, afina la consulta o configura una clave de Brave/Serper.'];
    }
    return ['ok' => true, 'results' => $out, 'proveedor' => 'duckduckgo', 'error' => null];
}

/** DuckDuckGo envuelve los enlaces en /l/?uddg=<url>. Devuelve la URL real. */
function gobm_ddg_url_limpia(string $href): string {
    if (strpos($href, 'uddg=') !== false) {
        $qs = (string)parse_url($href, PHP_URL_QUERY);
        parse_str($qs, $q);
        if (!empty($q['uddg'])) $href = (string)$q['uddg'];
    }
    if (strpos($href, '//') === 0) $href = 'https:' . $href;
    return preg_match('#^https?://#i', $href) ? $href : '';
}

/** Brave Search API (clave propia). */
function gobm_search_brave(string $query, string $key, int $max): array {
    $url = 'https://api.search.brave.com/res/v1/web/search?' . http_build_query([
        'q' => $query, 'country' => 'ES', 'search_lang' => 'es', 'count' => $max,
    ]);
    $r = gobm_http_get($url, ['headers' => ['Accept: application/json', 'X-Subscription-Token: ' . $key]]);
    if (!$r['ok']) {
        return ['ok' => false, 'results' => [], 'proveedor' => 'brave',
                'error' => 'Brave Search no respondió: ' . ($r['error'] ?? 'error desconocido') . '.'];
    }
    $j = json_decode($r['body'], true);
    $out = [];
    foreach ((array)($j['web']['results'] ?? []) as $it) {
        $u = (string)($it['url'] ?? '');
        if ($u === '') continue;
        $out[] = ['titulo' => gobm_texto_plano((string)($it['title'] ?? '')),
                  'url' => $u,
                  'snippet' => mb_substr(gobm_texto_plano((string)($it['description'] ?? '')), 0, 400)];
        if (count($out) >= $max) break;
    }
    return $out
        ? ['ok' => true, 'results' => $out, 'proveedor' => 'brave', 'error' => null]
        : ['ok' => false, 'results' => [], 'proveedor' => 'brave', 'error' => 'Brave Search no devolvió resultados para esa consulta.'];
}

/** Serper.dev (resultados de Google, clave propia). */
function gobm_search_serper(string $query, string $key, int $max): array {
    $r = gobm_http_get('https://google.serper.dev/search', [
        'post'    => json_encode(['q' => $query, 'gl' => 'es', 'hl' => 'es', 'num' => $max], JSON_UNESCAPED_UNICODE),
        'headers' => ['Content-Type: application/json', 'X-API-KEY: ' . $key],
    ]);
    if (!$r['ok']) {
        return ['ok' => false, 'results' => [], 'proveedor' => 'serper',
                'error' => 'Serper no respondió: ' . ($r['error'] ?? 'error desconocido') . '.'];
    }
    $j = json_decode($r['body'], true);
    $out = [];
    foreach ((array)($j['organic'] ?? []) as $it) {
        $u = (string)($it['link'] ?? '');
        if ($u === '') continue;
        $out[] = ['titulo' => gobm_texto_plano((string)($it['title'] ?? '')),
                  'url' => $u,
                  'snippet' => mb_substr(gobm_texto_plano((string)($it['snippet'] ?? '')), 0, 400)];
        if (count($out) >= $max) break;
    }
    return $out
        ? ['ok' => true, 'results' => $out, 'proveedor' => 'serper', 'error' => null]
        : ['ok' => false, 'results' => [], 'proveedor' => 'serper', 'error' => 'Serper no devolvió resultados para esa consulta.'];
}

// ═══════════════════════════════════════════════════════════════════════════
// 5 · TEXTO: de HTML a texto legible
// ═══════════════════════════════════════════════════════════════════════════

/** Quita etiquetas y normaliza espacios de un fragmento HTML. */
function gobm_texto_plano(string $html): string {
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $t));
}

/**
 * Convierte una página completa en texto plano utilizable: fuera script/style/
 * nav/footer, saltos de línea en los bloques y espacios normalizados.
 */
function gobm_html_to_text(string $html, int $maxChars = 20000): string {
    $html = preg_replace('#<(script|style|noscript|svg|iframe)\b[^>]*>.*?</\1>#is', ' ', $html);
    $html = preg_replace('#<(nav|footer|header|aside|form)\b[^>]*>.*?</\1>#is', ' ', $html);
    $html = preg_replace('#<(br|/p|/div|/li|/tr|/h[1-6]|/td)\s*/?>#i', "\n", $html);
    $html = preg_replace('#</t[dh]>#i', " \t", $html);
    $txt  = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $txt  = preg_replace('/[ \t\x{00A0}]+/u', ' ', $txt);
    $txt  = preg_replace('/\n\s*\n\s*\n+/u', "\n\n", $txt);
    $txt  = trim($txt);
    if (mb_strlen($txt) > $maxChars) $txt = mb_substr($txt, 0, $maxChars);
    return $txt;
}

/**
 * Convierte un importe escrito en español a float, respetando el separador de
 * miles. "2.500" → 2500 · "2.500,75" → 2500.75 · "12,40" → 12.4 · "1,234.56" → 1234.56.
 * Devuelve null si no es un número reconocible.
 *
 * Es el punto donde falla la extracción ingenua: sin esto "2.500 €" se lee como
 * "2,50 €" (o peor, como "000").
 */
function gobm_parse_money_es(string $raw): ?float {
    $s = trim($raw);
    $s = str_replace(["\xC2\xA0", ' ', '€', 'EUR', 'eur'], '', $s);
    if ($s === '' || !preg_match('/\d/', $s)) return null;

    $tieneComa = strpos($s, ',') !== false;
    $tienePunto = strpos($s, '.') !== false;

    if ($tieneComa && $tienePunto) {
        // El separador decimal es el que aparece MÁS A LA DERECHA.
        $s = (strrpos($s, ',') > strrpos($s, '.'))
            ? str_replace(['.', ','], ['', '.'], $s)   // 1.234,56 → 1234.56
            : str_replace(',', '', $s);                // 1,234.56 → 1234.56
    } elseif ($tieneComa) {
        // Coma sola: decimal si deja 1-2 cifras detrás; si no, miles (1,234).
        $dec = strlen($s) - strrpos($s, ',') - 1;
        $s = ($dec >= 1 && $dec <= 2) ? str_replace(',', '.', $s) : str_replace(',', '', $s);
    } elseif ($tienePunto) {
        // Punto solo: decimal si deja 1-2 cifras detrás; si no, miles (2.500).
        $dec = strlen($s) - strrpos($s, '.') - 1;
        if ($dec === 3 || $dec === 0) $s = str_replace('.', '', $s);
    }

    if (!preg_match('/^-?\d+(\.\d+)?$/', $s)) return null;
    $v = (float)$s;
    return is_finite($v) ? $v : null;
}

// ═══════════════════════════════════════════════════════════════════════════
// 6 · EXTRACCIÓN DE PRECIOS
// ═══════════════════════════════════════════════════════════════════════════

function _gobm_ai_engine_path(): ?string {
    foreach ([__DIR__ . '/../src/AI/AIEngine.php', __DIR__ . '/../../src/AI/AIEngine.php'] as $p) {
        if (is_file($p)) return $p;
    }
    return null;
}

/** ¿Hay motor LLM utilizable (clase + clave)? Mismo contrato que gobp_ai_available(). */
function gobm_ai_available(): bool {
    if (!class_exists('\\App\\AI\\AIEngine') && _gobm_ai_engine_path() === null) return false;

    $key = (string)(getenv('DEEPSEEK_API_KEY') ?: ($_ENV['DEEPSEEK_API_KEY'] ?? ''));
    if ($key !== '') return true;

    try {
        $pdo = $GLOBALS['pdo'] ?? null;
        if ($pdo instanceof PDO) {
            $st = $pdo->prepare("SELECT setting_value FROM core_settings WHERE setting_key = 'deepseek_api_key' LIMIT 1");
            $st->execute();
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row && !empty($row['setting_value'])) return true;
        }
    } catch (Throwable $e) {}
    return false;
}

/** Llama al LLM. Nunca lanza: cualquier fallo → ok:false con mensaje honesto. */
function gobm_ai_llm(array $messages, array $opts = []): array {
    try {
        if (!class_exists('\\App\\AI\\AIEngine')) {
            $path = _gobm_ai_engine_path();
            if ($path === null) return ['ok' => false, 'content' => '', 'error' => 'Motor IA no instalado.'];
            require_once $path;
        }
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) return ['ok' => false, 'content' => '', 'error' => 'Sin conexión a BD para el motor IA.'];

        $engine = new \App\AI\AIEngine($pdo);
        $res = $engine->chatTask($messages, 'mercado_precios_extraccion', [
            'temperature' => (float)($opts['temperature'] ?? 0.1),
            'max_tokens'  => (int)($opts['max_tokens'] ?? 1600),
            'timeout'     => (int)($opts['timeout'] ?? 45),
        ]);
        return ['ok' => (bool)($res['ok'] ?? false),
                'content' => (string)($res['content'] ?? ''),
                'error' => $res['error'] ?? null];
    } catch (Throwable $e) {
        return ['ok' => false, 'content' => '', 'error' => 'Error del motor IA: ' . $e->getMessage()];
    }
}

/**
 * Extrae precios ESTRUCTURADOS del texto ya descargado de una página.
 *
 * A la IA se le da el texto y se le prohíbe expresamente aportar precios de su
 * propio conocimiento: si el texto no trae cifras, debe devolver lista vacía.
 * Devuelve ['ok','precios'=>[…],'error','aviso'].
 */
function gobm_extract_prices_ai(string $texto, array $ctx = []): array {
    $texto = trim($texto);
    if ($texto === '') {
        return ['ok' => false, 'precios' => [], 'error' => 'No hay texto capturado de esa página.'];
    }
    if (!gobm_ai_available()) {
        return ['ok' => false, 'precios' => [],
                'error' => 'La IA no está disponible (sin clave configurada o sin saldo). No se ha inventado ningún precio: usa la extracción automática o añade el precio a mano leyendo la página.'];
    }

    $unidades = implode(', ', array_keys(gobm_unidades()));
    $sys = "Eres un asistente que EXTRAE datos de un texto. Te doy el texto de una página web española sobre "
         . "precios de construcción o reformas. Tu única tarea es LOCALIZAR los precios que APARECEN LITERALMENTE "
         . "en ese texto y devolverlos estructurados.\n"
         . "REGLAS ESTRICTAS:\n"
         . "1. PROHIBIDO aportar precios de tu propio conocimiento. Si el texto no contiene precios, devuelve una lista vacía.\n"
         . "2. Respeta el formato español de números: '2.500' son dos mil quinientos, '12,40' son doce con cuarenta.\n"
         . "3. Si el texto da un rango, rellena precio_min y precio_max; si da un único valor, pon los tres iguales.\n"
         . "4. unidad debe ser una de: " . $unidades . ". Si no puedes determinarla con seguridad, usa 'ud'.\n"
         . "5. incluye_iva e incluye_mo: 1 o 0. Si el texto no lo aclara, pon 0 en incluye_iva y 1 en incluye_mo.\n"
         . "6. concepto: descripción corta de la partida tal y como la nombra el texto (máx 120 caracteres).\n"
         . "Responde EXCLUSIVAMENTE con JSON válido, sin texto fuera del JSON:\n"
         . '{"precios":[{"concepto":"string","descripcion":"string","unidad":"string","precio_min":num,"precio_medio":num,"precio_max":num,"incluye_iva":0,"incluye_mo":1,"nota":"string breve"}]}';

    $cab = [];
    if (!empty($ctx['concepto']))  $cab[] = 'Concepto buscado: ' . $ctx['concepto'];
    if (!empty($ctx['municipio'])) $cab[] = 'Ubicación buscada: ' . $ctx['municipio'];
    if (!empty($ctx['url']))       $cab[] = 'URL de origen: ' . $ctx['url'];
    $cab[] = 'Prioriza las partidas relacionadas con el concepto buscado; ignora precios de otros oficios que aparezcan de paso.';

    $res = gobm_ai_llm([
        ['role' => 'system', 'content' => $sys],
        ['role' => 'user',   'content' => implode("\n", $cab) . "\n\n--- TEXTO DE LA PÁGINA ---\n" . mb_substr($texto, 0, 14000)],
    ]);
    if (!$res['ok']) {
        return ['ok' => false, 'precios' => [],
                'error' => 'No se pudo consultar a la IA: ' . ($res['error'] ?? 'error desconocido') . '. No se ha inventado ningún precio.'];
    }

    $data = gobm_json_laxo($res['content']);
    if (!is_array($data) || !isset($data['precios']) || !is_array($data['precios'])) {
        return ['ok' => false, 'precios' => [], 'error' => 'La IA respondió en un formato inesperado. Prueba con la extracción automática.'];
    }

    $out = [];
    foreach ($data['precios'] as $p) {
        if (!is_array($p)) continue;
        $concepto = trim((string)($p['concepto'] ?? ''));
        if ($concepto === '') continue;
        $min = gobm_num($p['precio_min'] ?? null);
        $med = gobm_num($p['precio_medio'] ?? null);
        $max = gobm_num($p['precio_max'] ?? null);
        if ($med === null) $med = ($min !== null && $max !== null) ? round(($min + $max) / 2, 2) : ($min ?? $max);
        if ($med === null || $med <= 0) continue;              // sin cifra utilizable → fuera
        if ($min === null || $min <= 0) $min = $med;
        if ($max === null || $max <= 0) $max = $med;
        if ($min > $max) [$min, $max] = [$max, $min];

        $uni = (string)($p['unidad'] ?? 'ud');
        if (!isset(gobm_unidades()[$uni])) $uni = 'ud';

        $out[] = [
            'concepto'     => mb_substr($concepto, 0, 120),
            'descripcion'  => mb_substr(trim((string)($p['descripcion'] ?? '')), 0, 500),
            'unidad'       => $uni,
            'precio_min'   => round((float)$min, 2),
            'precio_medio' => round((float)$med, 2),
            'precio_max'   => round((float)$max, 2),
            'incluye_iva'  => !empty($p['incluye_iva']) ? 1 : 0,
            'incluye_mo'   => isset($p['incluye_mo']) ? (int)!empty($p['incluye_mo']) : 1,
            'nota'         => mb_substr(trim((string)($p['nota'] ?? '')), 0, 250),
            'metodo'       => 'ia',
        ];
    }

    return ['ok' => true, 'precios' => $out, 'error' => null,
            'aviso' => $out ? null : 'La IA no encontró precios en el texto de esa página.'];
}

/** Número tolerante (acepta "12,40" y 12.4). */
function gobm_num($v): ?float {
    if ($v === null || $v === '') return null;
    if (is_int($v) || is_float($v)) return is_finite((float)$v) ? (float)$v : null;
    return gobm_parse_money_es((string)$v);
}

/** Decodifica JSON aunque venga envuelto en ```json … ``` o con texto alrededor. */
function gobm_json_laxo(string $texto) {
    $t = trim($texto);
    if (preg_match('/```(?:json)?\s*(.+?)```/is', $t, $m)) $t = trim($m[1]);
    $d = json_decode($t, true);
    if (is_array($d)) return $d;
    $a = strpos($t, '{'); $b = strrpos($t, '}');
    if ($a !== false && $b !== false && $b > $a) {
        $d = json_decode(substr($t, $a, $b - $a + 1), true);
        if (is_array($d)) return $d;
    }
    return null;
}

/**
 * Extractor heurístico (sin IA): busca patrones «<importe> € / <unidad>» y
 * «<importe> euros por <unidad>» y se queda con la frase que los rodea como
 * concepto. Conservador a propósito: prefiere no sacar nada a sacar basura.
 */
function gobm_extract_prices_heur(string $texto, array $ctx = []): array {
    $texto = preg_replace('/\s+/u', ' ', trim($texto));
    if ($texto === '') return ['ok' => false, 'precios' => [], 'error' => 'No hay texto capturado de esa página.'];

    $uniMap = [
        'm2' => 'm2', 'm²' => 'm2', 'metro cuadrado' => 'm2', 'metros cuadrados' => 'm2',
        'm3' => 'm3', 'm³' => 'm3', 'metro cúbico' => 'm3', 'metros cúbicos' => 'm3',
        'ml' => 'ml', 'metro lineal' => 'ml', 'metros lineales' => 'ml',
        'ud' => 'ud', 'unidad' => 'ud', 'uds' => 'ud',
        'kg' => 'kg', 'kilo' => 'kg', 'kilos' => 'kg',
        'tn' => 'tn', 't' => 'tn', 'tonelada' => 'tn', 'toneladas' => 'tn',
        'h' => 'h', 'hora' => 'h', 'horas' => 'h',
        'jornada' => 'jornada', 'día' => 'jornada', 'dia' => 'jornada',
    ];
    $uniAlt = implode('|', array_map(
        static fn($k) => preg_quote($k, '/'),
        array_keys($uniMap)
    ));

    // importe (con miles/decimales) + € + separador + unidad
    $re = '/(\d{1,3}(?:[.\s]\d{3})*(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?)\s*(?:€|euros?)\s*(?:\/|por\s+|el\s+|cada\s+)\s*(' . $uniAlt . ')\b/iu';
    if (!preg_match_all($re, $texto, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return ['ok' => true, 'precios' => [], 'error' => null,
                'aviso' => 'No se han encontrado precios con unidad en el texto de esa página.'];
    }

    $porUnidad = [];
    foreach ($m as $hit) {
        $val = gobm_parse_money_es($hit[1][0]);
        if ($val === null || $val <= 0 || $val > 1000000) continue;
        $uniRaw = mb_strtolower($hit[2][0]);
        $uni = $uniMap[$uniRaw] ?? null;
        if ($uni === null) continue;

        // Contexto: hasta 90 caracteres antes del importe. Es lo que da sentido
        // a la cifra, así que se conserva por importe (no se promedian cifras
        // de partidas distintas: eso produciría una horquilla inventada).
        $ini = max(0, $hit[0][1] - 90);
        $ctxTxt = trim((string)substr($texto, $ini, $hit[0][1] - $ini));
        $ctxTxt = trim((string)preg_replace('/^\S*\s/u', '', $ctxTxt));   // corta la palabra partida inicial

        $porUnidad[$uni][] = ['valor' => $val, 'ctx' => $ctxTxt];
    }
    if (!$porUnidad) {
        return ['ok' => true, 'precios' => [], 'error' => null,
                'aviso' => 'No se han encontrado precios con unidad reconocible en esa página.'];
    }

    // Un registro POR IMPORTE encontrado, con su propio contexto: es lo que
    // literalmente dice la página. Agrupar por unidad y promediar mezclaría
    // partidas sin relación («excavación» con «alquiler de máquina») y daría
    // una horquilla falsa con pinta de dato bueno.
    $conceptoBase = trim((string)($ctx['concepto'] ?? '')) ?: 'Precio detectado';
    $out = []; $vistos = []; $MAX = 15;

    foreach ($porUnidad as $uni => $hits) {
        foreach ($hits as $h) {
            $clave = $uni . '|' . number_format($h['valor'], 2, '.', '');
            if (isset($vistos[$clave])) continue;                 // mismo importe repetido en la página
            $vistos[$clave] = true;
            if (count($out) >= $MAX) break 2;

            // El contexto sirve de concepto si tiene sustancia; si no, se cae
            // al concepto buscado para no inventar una descripción.
            $ctxLimpio = trim((string)preg_replace('/[|·•\x{2013}\x{2014}]+/u', ' ', $h['ctx']));
            $ctxLimpio = trim((string)preg_replace('/\s+/u', ' ', $ctxLimpio));
            $concepto = (mb_strlen($ctxLimpio) >= 15)
                ? '… ' . mb_substr($ctxLimpio, max(0, mb_strlen($ctxLimpio) - 70))
                : $conceptoBase . ' (' . gobm_unidad_label($uni) . ')';

            $out[] = [
                'concepto'     => mb_substr($concepto, 0, 120),
                'descripcion'  => 'Importe localizado en el texto de la página, con su contexto: «'
                                . mb_substr($ctxLimpio, 0, 220) . ' → ' . gob_money($h['valor']) . '/' . gobm_unidad_label($uni) . '».',
                'unidad'       => $uni,
                'precio_min'   => round((float)$h['valor'], 2),
                'precio_medio' => round((float)$h['valor'], 2),
                'precio_max'   => round((float)$h['valor'], 2),
                'incluye_iva'  => 0,
                'incluye_mo'   => 1,
                'nota'         => 'Extracción automática sin IA: comprueba en la página a qué partida corresponde antes de usarlo.',
                'metodo'       => 'heuristico',
            ];
        }
    }
    return ['ok' => true, 'precios' => $out, 'error' => null];
}

// ═══════════════════════════════════════════════════════════════════════════
// 7 · PERSISTENCIA Y AGREGADOS
// ═══════════════════════════════════════════════════════════════════════════

/** Fiabilidad configurada para un dominio (o 'media' si no está catalogado). */
function gobm_fiabilidad_dominio(PDO $pdo, string $dominio): string {
    if ($dominio === '') return 'media';
    try {
        $st = $pdo->prepare('SELECT fiabilidad FROM gob_mp_fuentes WHERE dominio = ? LIMIT 1');
        $st->execute([$dominio]);
        $f = (string)$st->fetchColumn();
        if ($f !== '' && isset(gobm_fiabilidades()[$f])) return $f;

        // Coincidencia por sufijo: sub.dominio.es hereda de dominio.es.
        $st = $pdo->prepare('SELECT dominio, fiabilidad FROM gob_mp_fuentes');
        $st->execute();
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $d = (string)$row['dominio'];
            if ($d !== '' && substr($dominio, -strlen($d) - 1) === '.' . $d) {
                $f = (string)$row['fiabilidad'];
                if (isset(gobm_fiabilidades()[$f])) return $f;
            }
        }
    } catch (Throwable $e) {}
    return 'media';
}

/** Nombre legible de una fuente por dominio (o el propio dominio). */
function gobm_nombre_fuente(PDO $pdo, string $dominio): string {
    if ($dominio === '') return '';
    try {
        $st = $pdo->prepare('SELECT nombre FROM gob_mp_fuentes WHERE dominio = ? LIMIT 1');
        $st->execute([$dominio]);
        $n = trim((string)$st->fetchColumn());
        if ($n !== '') return $n;
    } catch (Throwable $e) {}
    return $dominio;
}

/**
 * Registra automáticamente un dominio nuevo como fuente 'web' fiabilidad media,
 * para que aparezca en la vista de Fuentes y se le pueda ajustar la confianza.
 */
function gobm_fuente_autoregistrar(PDO $pdo, string $dominio): void {
    if ($dominio === '') return;
    try {
        $ins = gob_is_mysql($pdo) ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        $st = $pdo->prepare("$ins INTO gob_mp_fuentes (dominio, nombre, tipo, fiabilidad, activo) VALUES (?,?,?,?,1)");
        $st->execute([$dominio, $dominio, 'web', 'media']);
    } catch (Throwable $e) {}
}

/** Recalcula contadores y horquilla de precios de un estudio. */
function gobm_estudio_recalc(PDO $pdo, int $estudioId): void {
    if ($estudioId <= 0) return;
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM gob_mp_resultados WHERE estudio_id = ? AND estado <> ?');
        $st->execute([$estudioId, 'descartado']);
        $nRes = (int)$st->fetchColumn();

        $st = $pdo->prepare('SELECT COUNT(*), COALESCE(MIN(precio_min),0), COALESCE(AVG(precio_medio),0), COALESCE(MAX(precio_max),0)
                             FROM gob_mp_precios WHERE estudio_id = ? AND precio_medio > 0');
        $st->execute([$estudioId]);
        $row = $st->fetch(PDO::FETCH_NUM) ?: [0, 0, 0, 0];

        $up = $pdo->prepare('UPDATE gob_mp_estudios SET n_resultados = ?, n_precios = ?, precio_min = ?,
                             precio_medio = ?, precio_max = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?');
        $up->execute([$nRes, (int)$row[0], round((float)$row[1], 2), round((float)$row[2], 2), round((float)$row[3], 2), $estudioId]);
    } catch (Throwable $e) {}
}

/** Inserta un precio extraído. Devuelve el id nuevo (0 si falla). */
function gobm_precio_insert(PDO $pdo, array $p): int {
    try {
        $st = $pdo->prepare('INSERT INTO gob_mp_precios
            (estudio_id, resultado_id, concepto, descripcion, unidad, precio_min, precio_medio, precio_max,
             incluye_iva, incluye_mo, municipio, provincia, tipo_obra, fecha_vigencia, fuente_nombre, fuente_url,
             fiabilidad, metodo, verificado, notas, created_by, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,' . gob_sql_now($pdo) . ',' . gob_sql_now($pdo) . ')');
        $st->execute([
            ((int)($p['estudio_id'] ?? 0)) ?: null,
            ((int)($p['resultado_id'] ?? 0)) ?: null,
            mb_substr(trim((string)($p['concepto'] ?? '')), 0, 190),
            (string)($p['descripcion'] ?? ''),
            (string)($p['unidad'] ?? 'ud'),
            round((float)($p['precio_min'] ?? 0), 2),
            round((float)($p['precio_medio'] ?? 0), 2),
            round((float)($p['precio_max'] ?? 0), 2),
            (int)!empty($p['incluye_iva']),
            isset($p['incluye_mo']) ? (int)!empty($p['incluye_mo']) : 1,
            (string)($p['municipio'] ?? '') !== '' ? (string)$p['municipio'] : null,
            (string)($p['provincia'] ?? '') !== '' ? (string)$p['provincia'] : null,
            (string)($p['tipo_obra'] ?? 'reforma_integral'),
            (string)($p['fecha_vigencia'] ?? '') !== '' ? (string)$p['fecha_vigencia'] : null,
            mb_substr((string)($p['fuente_nombre'] ?? ''), 0, 190),
            (string)($p['fuente_url'] ?? '') !== '' ? (string)$p['fuente_url'] : null,
            isset(gobm_fiabilidades()[(string)($p['fiabilidad'] ?? '')]) ? (string)$p['fiabilidad'] : 'media',
            isset(gobm_metodos()[(string)($p['metodo'] ?? '')]) ? (string)$p['metodo'] : 'manual',
            (int)!empty($p['verificado']),
            (string)($p['notas'] ?? ''),
            gob_current_user_id(),
        ]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Estadística de precios acumulados por concepto+unidad+municipio. Es lo que
 * hace útil el histórico: la lista de precios "actuales" con su horquilla.
 */
function gobm_resumen_por_concepto(PDO $pdo, array $filtros = []): array {
    try {
        $w = ['precio_medio > 0']; $p = [];
        if (!empty($filtros['municipio'])) { $w[] = 'municipio = ?'; $p[] = $filtros['municipio']; }
        if (!empty($filtros['unidad']))    { $w[] = 'unidad = ?';    $p[] = $filtros['unidad']; }
        $st = $pdo->prepare('SELECT concepto, unidad, municipio, COUNT(*) AS n,
                                    MIN(precio_min) AS pmin, AVG(precio_medio) AS pmed, MAX(precio_max) AS pmax,
                                    MAX(updated_at) AS ult
                             FROM gob_mp_precios WHERE ' . implode(' AND ', $w) . '
                             GROUP BY concepto, unidad, municipio
                             ORDER BY n DESC, concepto ASC');
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// 8 · PUENTE CON PRESUPUESTOS IA (gob_precios = banco de la cascada)
// ═══════════════════════════════════════════════════════════════════════════

/** ¿Se puede promocionar al banco de precios ahora mismo? */
function gobm_banco_disponible(PDO $pdo): bool {
    return gob_table_exists($pdo, 'gob_precios');
}

/**
 * Promociona un precio de mercado al Banco de precios (gob_precios), que es la
 * 4ª fuente de la cascada del motor de Presupuestos IA. Idempotente por código:
 * si ya se promocionó, ACTUALIZA la fila del banco en vez de duplicarla.
 *
 * Degrada honestamente: sin gob_presupuestos instalado devuelve ok:false
 * explicándolo, sin tocar nada.
 *
 * @return array{ok:bool,msg:string,banco_id?:int}
 */
function gobm_promover_al_banco(PDO $pdo, int $precioId): array {
    if (!gobm_banco_disponible($pdo)) {
        return ['ok' => false, 'msg' => 'El Banco de precios no está disponible: hace falta el módulo «Presupuestos IA» (gob_presupuestos) instalado. El precio sigue guardado aquí.'];
    }
    $pre = gob_fetch('gob_mp_precios', $precioId);
    if (!$pre) return ['ok' => false, 'msg' => 'Ese precio ya no existe.'];
    if ((float)$pre['precio_medio'] <= 0) {
        return ['ok' => false, 'msg' => 'No se promociona un precio a cero: revisa el importe antes.'];
    }

    $codigo = gobm_codigo_banco($pre);
    $desc   = trim((string)$pre['concepto']);
    $muni   = trim((string)($pre['municipio'] ?? ''));
    if ($muni !== '') $desc .= ' · ' . $muni;
    if ((int)$pre['incluye_iva'] === 1) $desc .= ' (IVA incl.)';
    $desc = mb_substr($desc, 0, 190);

    try {
        $pdo->beginTransaction();

        $banId = (int)$pre['banco_id'];
        if ($banId > 0) {
            $chk = $pdo->prepare('SELECT id FROM gob_precios WHERE id = ?');
            $chk->execute([$banId]);
            if (!$chk->fetchColumn()) $banId = 0;      // lo borraron en el banco
        }
        if ($banId === 0) {
            $chk = $pdo->prepare('SELECT id FROM gob_precios WHERE codigo = ? LIMIT 1');
            $chk->execute([$codigo]);
            $banId = (int)$chk->fetchColumn();
        }

        if ($banId > 0) {
            // Histórico del banco (si la tabla existe): deja rastro del cambio.
            if (gob_table_exists($pdo, 'gob_banco_precios_historico')) {
                $old = $pdo->prepare('SELECT precio_base FROM gob_precios WHERE id = ?');
                $old->execute([$banId]);
                $anterior = (float)$old->fetchColumn();
                if (abs($anterior - (float)$pre['precio_medio']) > 0.001) {
                    $h = $pdo->prepare('INSERT INTO gob_banco_precios_historico (item_id, precio_anterior, precio_nuevo, fecha, origen)
                                        VALUES (?,?,?,' . gob_sql_now($pdo) . ',?)');
                    $h->execute([$banId, $anterior, (float)$pre['precio_medio'], 'mercado']);
                }
            }
            $up = $pdo->prepare('UPDATE gob_precios SET descripcion = ?, unidad = ?, precio_base = ?, fuente = ?,
                                 updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?');
            $up->execute([$desc, (string)$pre['unidad'], round((float)$pre['precio_medio'], 2), 'mercado', $banId]);
            $accion = 'actualizado en';
        } else {
            $in = $pdo->prepare('INSERT INTO gob_precios (codigo, descripcion, unidad, precio_base, fuente, updated_at)
                                 VALUES (?,?,?,?,?,' . gob_sql_now($pdo) . ')');
            $in->execute([$codigo, $desc, (string)$pre['unidad'], round((float)$pre['precio_medio'], 2), 'mercado']);
            $banId = (int)$pdo->lastInsertId();
            $accion = 'añadido al';
        }

        $up = $pdo->prepare('UPDATE gob_mp_precios SET banco_id = ?, promovido_at = ' . gob_sql_now($pdo) . ',
                             updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?');
        $up->execute([$banId, $precioId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'msg' => 'No se pudo promocionar: ' . $e->getMessage()];
    }

    gob_audit('mercado_precios', 'gob_mp_precios', $precioId, 'promover', 'banco_id', null, $banId);
    return ['ok' => true, 'banco_id' => $banId,
            'msg' => 'Precio ' . $accion . ' Banco de precios con el código ' . $codigo . '. Ya lo usa la cascada de Presupuestos IA.'];
}

/**
 * Código estable para el banco: MP-<unidad>-<hash del concepto+municipio>.
 * Estable = re-promocionar el mismo precio actualiza en vez de duplicar.
 */
function gobm_codigo_banco(array $pre): string {
    $sem = mb_strtolower(trim((string)$pre['concepto']) . '|' . (string)($pre['municipio'] ?? '') . '|' . (string)$pre['unidad']);
    return 'MP-' . strtoupper((string)$pre['unidad']) . '-' . strtoupper(substr(md5($sem), 0, 6));
}

// ═══════════════════════════════════════════════════════════════════════════
// 9 · UTILIDADES DE VISTA
// ═══════════════════════════════════════════════════════════════════════════

/** Horquilla legible: "12,40 – 18,00 €/m²" (o el valor único si no hay rango). */
function gobm_horquilla(array $p): string {
    $min = (float)($p['precio_min'] ?? 0);
    $max = (float)($p['precio_max'] ?? 0);
    $med = (float)($p['precio_medio'] ?? 0);
    $uni = gobm_unidad_label((string)($p['unidad'] ?? 'ud'));
    if ($min > 0 && $max > 0 && abs($max - $min) > 0.005) {
        return gob_money($min, '') . ' – ' . gob_money($max) . '/' . $uni;
    }
    return gob_money($med) . '/' . $uni;
}

/** Provincias con precios cargados (para los filtros). */
function gobm_municipios_con_datos(PDO $pdo): array {
    try {
        $st = $pdo->query("SELECT DISTINCT municipio FROM gob_mp_precios WHERE municipio IS NOT NULL AND municipio <> '' ORDER BY municipio");
        return array_column($st->fetchAll(PDO::FETCH_ASSOC), 'municipio');
    } catch (Throwable $e) {
        return [];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// 10 · GUÍA DE SECCIÓN (patrón común de la suite gob_*)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core, y que gob_obras). $key identifica el array de pasos
 * registrado en JS con window.gobmGuideSteps[$key] — namespace PROPIO de este
 * módulo (gobm) para no chocar con los de sus módulos hermanos si ambos coexisten
 * en la misma sesión de administración.
 */
function gobm_guide_button(string $key): string {
    return '<button type="button" onclick="gobmGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Sin dependencias de Alpine: cada paso es {sel, title, text}
 * y si `sel` no está visible en el DOM el tooltip se muestra centrado en vez
 * de fallar.
 */
function gobm_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobm-guide-engine">
(function () {
  if (window.__gobmGuideEngineInit) return; window.__gobmGuideEngineInit = true;
  window.gobmGuideSteps = window.gobmGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobm-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #6366f1,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
    els.tooltip = document.createElement('div');
    els.tooltip.style.cssText = 'position:fixed;z-index:2002;width:340px;max-width:calc(100vw - 24px);background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid #e2e8f0;padding:16px;display:none;font-family:inherit';
    document.body.appendChild(els.backdrop);
    document.body.appendChild(els.highlight);
    document.body.appendChild(els.tooltip);
    els.backdrop.addEventListener('click', close);
  }

  function render() {
    var step = state.steps[state.i], n = state.steps.length;
    var target = step.sel ? document.querySelector(step.sel) : null;
    var visible = !!(target && target.offsetParent !== null);

    if (visible) {
      var r = target.getBoundingClientRect();
      els.highlight.style.display = 'block';
      els.highlight.style.top = (r.top - 6) + 'px';
      els.highlight.style.left = (r.left - 6) + 'px';
      els.highlight.style.width = (r.width + 12) + 'px';
      els.highlight.style.height = (r.height + 12) + 'px';
    } else {
      els.highlight.style.display = 'none';
    }

    var prevDisabled = state.i === 0;
    els.tooltip.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">' +
        '<h3 style="font-size:14px;font-weight:700;color:#0f172a;margin:0;line-height:1.3">' + step.title + '</h3>' +
        '<button type="button" data-gg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-gg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
        '</div>' +
      '</div>';
    els.tooltip.style.display = 'block';

    var tw = els.tooltip.offsetWidth || 340, pad = 14, tx, ty;
    if (visible) {
      var r2 = target.getBoundingClientRect();
      tx = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      ty = r2.bottom + 14;
      var th = els.tooltip.offsetHeight || 150;
      if (ty + th > window.innerHeight - pad) ty = Math.max(pad, r2.top - th - 14);
    } else {
      tx = window.innerWidth / 2 - tw / 2;
      ty = window.innerHeight / 2 - 90;
    }
    els.tooltip.style.left = tx + 'px';
    els.tooltip.style.top = ty + 'px';

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    els.tooltip.querySelector('[data-gg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-gg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-gg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.gobmGuideStart = function (key) {
    var steps = window.gobmGuideSteps[key];
    if (!steps || !steps.length) return;
    if (!els.backdrop) build();
    state.i = 0; state.steps = steps;
    els.backdrop.style.display = 'block';
    render();
  };

  window.addEventListener('resize', function () {
    if (els.tooltip && els.tooltip.style.display === 'block') render();
  });
})();
</script>
HTML;
}
