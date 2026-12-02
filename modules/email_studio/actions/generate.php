<?php
/** @var PDO $pdo */
// Carga del cliente IA del core. Ruta canónica = la misma que el resto de
// módulos (modules/<modulo>/actions → ../../../src). Se incluye un fallback
// para el entorno de preview plano (email_studio/actions → ../../src).
foreach ([
    __DIR__ . '/../../../src/AI/AIEngine.php',
    __DIR__ . '/../../src/AI/AIEngine.php',
] as $__aiEnginePath) {
    if (is_file($__aiEnginePath)) { require_once $__aiEnginePath; break; }
}
use App\AI\AIEngine;

if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $len = null, string $enc = 'UTF-8'): string {
        return iconv_substr($s, $start, $len ?? iconv_strlen($s, $enc), $enc) ?: '';
    }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s, string $enc = 'UTF-8'): int {
        return (int) iconv_strlen($s, $enc);
    }
}

require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

// Captura todo output (warnings, debug logs, AIEngine, etc.) para que NO contamine el JSON.
// Se recuerda el nivel de buffers previo (los del core) para no destruirlos al limpiar.
$__esObBase = ob_get_level();
ob_start();

// Silencia notices/warnings en runtime — irían al output buffer y se descartan al final.
// Errores reales siguen capturándose vía error_get_last() en el shutdown handler.
@ini_set('display_errors', '0');
error_reporting(E_ERROR | E_PARSE);

// Shutdown handler: convierte cualquier fatal en JSON para que el frontend pueda mostrarlo.
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        while (function_exists('ob_get_level') && ob_get_level() > 0) { @ob_end_clean(); }
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
        echo json_encode([
            'ok'    => false,
            'error' => 'Fallo interno: ' . $err['message'],
            'file'  => basename($err['file']),
            'line'  => $err['line'],
        ]);
    }
});

// Garantías de tiempo y abort, evitan 500 silenciosos por timeout PHP.
@set_time_limit(60);
@ignore_user_abort(true);

// Contrato: la acción DEVUELVE el array de resultado y el router/core lo emite
// como JSON (emitir body propio aquí produce doble JSON en el core real).
// Antes de devolver se descarta el output capturado, sin tocar buffers del core.
$es_finish = function (array $payload) use ($__esObBase): array {
    while (function_exists('ob_get_level') && ob_get_level() > $__esObBase) { @ob_end_clean(); }
    return $payload;
};

if (empty($_SESSION['user_id'])) {
    return $es_finish(['ok' => false, 'error' => 'Sesión expirada. Recarga la página.']);
}

$mode        = trim((string)($_POST['mode'] ?? 'brand'));
$userId      = (int)($_SESSION['user_id'] ?? 0);

// ── Helpers ─────────────────────────────────────────────────────────────────

function es_hex_valid(string $hex): string {
    $hex = ltrim($hex, '#');
    return strlen($hex) === 6 && ctype_xdigit($hex) ? '#' . strtolower($hex) : '#2563eb';
}

function es_color_luminance(string $hex): float {
    $hex = ltrim($hex, '#');
    $r = hexdec(substr($hex, 0, 2)) / 255;
    $g = hexdec(substr($hex, 2, 2)) / 255;
    $b = hexdec(substr($hex, 4, 2)) / 255;
    $r = $r < 0.03928 ? $r / 12.92 : (($r + 0.055) / 1.055) ** 2.4;
    $g = $g < 0.03928 ? $g / 12.92 : (($g + 0.055) / 1.055) ** 2.4;
    $b = $b < 0.03928 ? $b / 12.92 : (($b + 0.055) / 1.055) ** 2.4;
    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

function es_text_on_bg(string $hex): string {
    return es_color_luminance($hex) > 0.35 ? '#1e293b' : '#ffffff';
}

function es_lighten_hex(string $hex, float $factor = 0.85): string {
    $hex = ltrim($hex, '#');
    $r = min(255, (int)(hexdec(substr($hex, 0, 2)) + (255 - hexdec(substr($hex, 0, 2))) * $factor));
    $g = min(255, (int)(hexdec(substr($hex, 2, 2)) + (255 - hexdec(substr($hex, 2, 2))) * $factor));
    $b = min(255, (int)(hexdec(substr($hex, 4, 2)) + (255 - hexdec(substr($hex, 4, 2))) * $factor));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

/**
 * Extrae una paleta (hasta 3 hex) de un fragmento HTML (firma, etc.):
 * prioriza colores saturados frecuentes, descarta casi-blanco/casi-negro
 * y deduplica tonos muy parecidos. Devuelve [] si no encuentra nada útil.
 */
function es_palette_from_html(string $html): array {
    $found = [];
    if (preg_match_all('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/', $html, $m)) {
        foreach ($m[1] as $h) {
            if (strlen($h) === 3) { $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2]; }
            $h = strtolower($h);
            $found[$h] = ($found[$h] ?? 0) + 1;
        }
    }
    if (preg_match_all('/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $c) {
            $h = sprintf('%02x%02x%02x', min(255, (int)$c[1]), min(255, (int)$c[2]), min(255, (int)$c[3]));
            $found[$h] = ($found[$h] ?? 0) + 1;
        }
    }

    $scored = [];
    foreach ($found as $h => $count) {
        $r = hexdec(substr($h, 0, 2)); $g = hexdec(substr($h, 2, 2)); $b = hexdec(substr($h, 4, 2));
        $lum = ($r + $g + $b) / 3;
        if ($lum <= 16 || $lum >= 242) continue;
        $scored[] = ['hex' => '#' . $h, 'r' => $r, 'g' => $g, 'b' => $b,
                     'sat' => max($r, $g, $b) - min($r, $g, $b), 'lum' => $lum, 'count' => $count];
    }
    if (!$scored) return [];

    $colored = array_values(array_filter($scored, fn($c) => $c['sat'] >= 24));
    $neutral = array_values(array_filter($scored, fn($c) => $c['sat'] < 24));
    usort($colored, fn($a, $b) => ($b['count'] * $b['sat']) <=> ($a['count'] * $a['sat']));
    usort($neutral, fn($a, $b) => $a['lum'] <=> $b['lum']);

    $out = [];
    foreach (array_merge($colored, $neutral) as $c) {
        if (count($out) >= 3) break;
        $dup = false;
        foreach ($out as $o) {
            if (abs($o['r'] - $c['r']) + abs($o['g'] - $c['g']) + abs($o['b'] - $c['b']) < 60) { $dup = true; break; }
        }
        if (!$dup) $out[] = $c;
    }
    return array_map(fn($c) => $c['hex'], $out);
}

// ── Neuromarketing Engine ───────────────────────────────────────────────────

function es_improve_subject(string $subject, string $tone): string {
    if (trim($subject) === '') return '';
    $subject = trim($subject);

    $powerWords = [
        'professional' => ['Descubra', 'Exclusivo', 'Confirmado', 'Resultados', 'Estrategia'],
        'friendly'     => ['¡Sorpresa!', 'Especial para ti', 'Te encantará', 'Lo que necesitas', 'Juntos'],
        'urgent'       => ['⚡ ÚLTIMAS HORAS', '⏰ Solo hoy', '🔥 Oferta expirada mañana', 'URGENTE', 'No lo pierdas'],
        'inspirational'=> ['✨ Transforma tu', '🌟 El momento es ahora', '💡 La oportunidad que buscabas', 'Tu próximo gran paso', 'Imagina'],
        'informative'  => ['Actualización importante:', 'Información clave:', 'Lo que necesitas saber:', 'Novedad:', 'Informe:'],
        'luxury'       => ['✦ Exclusivo:', 'Acceso privilegiado:', 'Colección premium:', 'Solo para elegidos:', 'La excelencia de'],
    ];

    $words = $powerWords[$tone] ?? $powerWords['professional'];
    $word  = $words[array_rand($words)];

    if (strlen($subject) < 35 && strpos($subject, ':') === false) {
        return $word . ' ' . lcfirst($subject);
    }
    return $subject;
}

/** Elige un elemento al azar de un array no vacío (fallback al primero si array_rand fallara). */
function es_pick(array $arr) {
    if (empty($arr)) return '';
    $k = array_rand($arr);
    return $arr[$k];
}

function es_transform_neuromarketing(string $text, string $tone, string $cta, string $brandName = ''): array {
    if (trim($text) === '') {
        return ['original' => '', 'transformed' => '', 'improved_cta' => $cta, 'hero_title' => $brandName];
    }

    $sentences = array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+/', $text)));
    $sentences = array_values($sentences);
    $brand     = $brandName !== '' ? $brandName : 'nosotros';

    // ── Opening hooks by tone — varios por tono (array_rand) para que no se repita
    // siempre la misma frase; {brand} se sustituye por el nombre de marca real.
    $hooks = [
        'professional' => [
            'En un mercado que no para de evolucionar, la ventaja competitiva de {brand} empieza aquí.',
            'Desde {brand} queremos compartir una novedad que puede marcar la diferencia en su estrategia.',
            'Hay decisiones que definen el rumbo de un negocio. Esta es una de ellas.',
            'Los equipos que más avanzan son los que actúan primero. {brand} se lo pone fácil.',
        ],
        'friendly' => [
            '¡Hola! Tenemos algo pensado especialmente para ti que no querrás perderte.',
            'En {brand} nos hace mucha ilusión contarte esto.',
            '¿Tienes un minuto? Queremos compartir algo contigo.',
            'Esto te va a gustar, te lo prometemos.',
        ],
        'urgent' => [
            '⚡ El tiempo corre — esta oportunidad de {brand} no estará disponible por mucho tiempo.',
            '⏰ Últimas plazas: {brand} tiene algo que no puedes dejar pasar.',
            '🔥 Esto se acaba pronto, y queríamos que fueras de los primeros en saberlo.',
        ],
        'inspirational' => [
            '✨ Cada gran transformación empieza con una decisión. Hoy puede ser ese momento.',
            '🌟 {brand} cree que las mejores historias empiezan con un primer paso.',
            '💡 A veces solo hace falta una oportunidad para cambiarlo todo.',
        ],
        'informative' => [
            'Queremos compartir contigo información importante sobre {brand} que podría interesarte.',
            'Esto es lo último que tenemos que contarte desde {brand}.',
            'Una actualización breve y directa sobre lo que estamos preparando.',
        ],
        'luxury' => [
            '✦ Algunas experiencias están reservadas para quienes saben reconocer lo extraordinario.',
            '{brand} presenta algo pensado para quienes no se conforman con lo ordinario.',
            'La excelencia no se improvisa. En {brand} la cuidamos en cada detalle.',
        ],
    ];

    // ── Benefit reframes
    $benefitPhrases = [
        'professional' => ['Esto se traduce en resultados concretos:', 'El impacto directo para usted:', 'Lo que esto significa para su negocio:', 'En la práctica, esto le permite:'],
        'friendly'     => ['Y lo mejor de todo es que', 'Lo que más te va a gustar:', 'Imagina poder', 'Con esto podrás'],
        'urgent'       => ['Actúa ahora y obtén:', 'No esperes más —', 'Los que actúan hoy conseguirán:', 'Reservando ya, consigues:'],
        'inspirational'=> ['El resultado que puedes alcanzar:', 'Esto abrirá puertas a:', 'Visualiza lo que viene:', 'Este es el primer paso hacia:'],
        'informative'  => ['Los puntos clave son:', 'En resumen:', 'Lo que debes saber:', 'Estos son los detalles:'],
        'luxury'       => ['La experiencia que te aguarda:', 'Lo que distingue esta propuesta:', 'Para los que exigen lo mejor:', 'Un privilegio que incluye:'],
    ];

    // ── Closing action sentences
    $closers = [
        'professional' => ['No deje pasar esta oportunidad de optimizar su estrategia.', 'Quedamos a su disposición para dar el siguiente paso.', 'El momento de actuar es ahora.'],
        'friendly'     => ['¡Nos encantaría acompañarte en este camino!', '¡Esperamos verte pronto por aquí!', '¡Gracias por estar ahí, de verdad!'],
        'urgent'       => ['👇 Actúa antes de que sea demasiado tarde.', '⏳ No lo dejes para mañana.', '🚨 Las plazas vuelan — asegura la tuya.'],
        'inspirational'=> ['El momento de dar ese paso es ahora. ¿Te unes?', 'Confiamos en que darás el siguiente paso.', 'El siguiente capítulo empieza contigo.'],
        'informative'  => ['Estamos a tu disposición para cualquier consulta adicional.', 'Si tienes dudas, escríbenos cuando quieras.', 'Seguiremos informándote de las novedades.'],
        'luxury'       => ['Le invitamos a descubrir una experiencia sin igual.', 'Reservado para quienes saben apreciarlo.', 'La distinción empieza por una decisión.'],
    ];

    // ── Improved CTA
    $ctaMap = [
        'professional' => ['Solicitar información', 'Ver propuesta completa', 'Agendar reunión', 'Descubrir más'],
        'friendly'     => ['¡Quiero saber más!', '¡Cuéntame más!', 'Apúntame 🙌', '¡Vamos!'],
        'urgent'       => ['¡Reservar ahora!', '¡Lo quiero ya!', '⚡ Aprovechar oferta', 'Antes que se acabe'],
        'inspirational'=> ['Comenzar mi transformación', 'Dar el primer paso', 'Descubrir mi potencial', 'Me uno'],
        'informative'  => ['Leer informe completo', 'Ver detalles', 'Acceder ahora', 'Más información'],
        'luxury'       => ['Solicitar acceso exclusivo', 'Descubrir la experiencia', 'Reservar mi lugar', 'Conocer la colección'],
    ];

    $hookArr    = $hooks[$tone] ?? $hooks['professional'];
    $hook       = str_replace('{brand}', $brand, es_pick($hookArr));
    $benefitArr = $benefitPhrases[$tone] ?? $benefitPhrases['professional'];
    $benefit    = es_pick($benefitArr);
    $closerArr  = $closers[$tone] ?? $closers['professional'];
    $closer     = es_pick($closerArr);

    // Build transformed text (cuerpo completo, con el hook como frase de apertura)
    $body = implode(' ', $sentences);
    $transformed = $hook . "\n\n" . $benefit . "\n\n" . $body . "\n\n" . $closer;

    // Título hero: se deriva del MENSAJE REAL del usuario (primera frase), no del hook
    // fijo — así el titular más visible del email cambia con cada texto distinto.
    $heroTitle = $sentences[0] ?? $brandName;
    if (mb_strlen($heroTitle) > 90) {
        $heroTitle = mb_substr($heroTitle, 0, 87) . '…';
    }

    // Improved CTA — con variedad si el usuario no especificó una
    $improvedCta = trim($cta) !== '' ? $cta : es_pick($ctaMap[$tone] ?? $ctaMap['professional']);

    return [
        'original'     => $text,
        'transformed'  => $transformed,
        'improved_cta' => $improvedCta,
        'hero_title'   => $heroTitle,
    ];
}

// ── Email HTML Builder ──────────────────────────────────────────────────────

function es_build_email_html(array $d): string {
    $width     = (int)($d['width'] ?? 600);
    $primary   = es_hex_valid($d['primary_color'] ?? '#2563eb');
    $secondary = es_hex_valid($d['secondary_color'] ?? '#0f172a');
    $accent    = es_hex_valid($d['accent_color'] ?? $primary);
    $light     = es_lighten_hex($primary, 0.88);
    $textOnPrimary = es_text_on_bg($primary);
    $textOnSecondary = es_text_on_bg($secondary);
    // Fondo oscuro garantizado para el layout dark_elegant aunque el secundario sea claro
    $dark      = es_color_luminance($secondary) < 0.2 ? $secondary : '#0f172a';

    $brandName  = htmlspecialchars($d['brand_name'] ?? 'Tu Empresa', ENT_QUOTES);
    $subject    = htmlspecialchars($d['subject']    ?? '', ENT_QUOTES);
    $content    = $d['content']  ?? '';
    $ctaText    = htmlspecialchars($d['cta_text']   ?? '', ENT_QUOTES);
    $ctaUrl     = htmlspecialchars($d['cta_url']    ?? '#', ENT_QUOTES);
    $layout     = $d['layout']   ?? 'hero_text_cta';
    $signature  = $d['signature'] ?? '';
    $logo       = $d['logo_base64'] ?? '';
    $year       = date('Y');
    $images     = $d['images']   ?? [];
    $tone       = $d['tone']     ?? 'professional';

    // Preheader oculto: texto que los clientes de correo muestran junto al asunto
    $preheader = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($content))), 0, 120);
    $preheaderBlock = $preheader !== ''
        ? '<div style="display:none;font-size:1px;color:#f1f5f9;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">' . htmlspecialchars($preheader, ENT_QUOTES) . '&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;</div>'
        : '';

    // Format content paragraphs
    $paragraphs = array_filter(array_map('trim', explode("\n", strip_tags($content))));
    $paraHtml = '';
    foreach ($paragraphs as $p) {
        if ($p === '') continue;
        $paraHtml .= '<p data-editable="content-p" style="margin:0 0 18px 0;color:#374151;font-size:16px;line-height:1.7;font-family:Arial,Helvetica,sans-serif;">' . htmlspecialchars($p, ENT_QUOTES) . '</p>';
    }

    // Título hero: viene precalculado desde el mensaje REAL del usuario
    // (es_transform_neuromarketing lo deriva de su primera frase, no del hook
    // fijo del motor). Si no se aportó (p.ej. llamada directa), se recae en el
    // primer párrafo del contenido como antes.
    $firstPara = array_values($paragraphs)[0] ?? $brandName;
    $heroTitle = $d['hero_title'] ?? '';
    if (trim($heroTitle) === '') {
        $heroTitle = mb_strlen($firstPara) < 80 ? $firstPara : $brandName;
    }
    $heroSub = $subject !== '' ? $subject : (mb_strlen($firstPara) > 80 ? mb_substr($firstPara, 0, 120) . '…' : 'Tu mensaje especial');

    // Logo block
    $logoBlock = $logo
        ? '<img src="' . $logo . '" alt="' . $brandName . '" style="max-height:60px;max-width:180px;display:block;margin:0 auto 8px auto;" />'
        : '';

    // CTA block
    $ctaBlock = '';
    if ($ctaText !== '') {
        $ctaBlock = '
        <tr>
          <td align="center" style="padding:0 40px 40px 40px;background:#ffffff;">
            <a href="' . $ctaUrl . '" data-editable="cta-btn"
               style="display:inline-block;background-color:' . $primary . ';color:' . $textOnPrimary . ';font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:700;text-decoration:none;padding:16px 40px;border-radius:8px;letter-spacing:0.02em;"
            >' . $ctaText . '</a>
          </td>
        </tr>';
    }

    // Benefits block (for impact_header layout)
    $benefitsHtml = '';
    if ($layout === 'impact_header') {
        $benefits = array_slice(array_values($paragraphs), 0, 3);
        foreach ($benefits as $i => $b) {
            $icon = ['✓', '★', '●'][$i % 3];
            $benefitsHtml .= '
            <td width="' . (int)floor(($width - 80) / 3) . '" valign="top" style="padding:8px;">
              <div style="background:' . $light . ';border-radius:10px;padding:24px 20px;text-align:center;">
                <p style="margin:0 0 10px;font-size:28px;color:' . $primary . ';">' . $icon . '</p>
                <p data-editable="benefit-' . $i . '" style="margin:0;font-size:14px;color:#374151;font-family:Arial,Helvetica,sans-serif;line-height:1.6;">' . htmlspecialchars($b, ENT_QUOTES) . '</p>
              </div>
            </td>';
        }
    }

    // Signature block
    $sigBlock = '';
    if (trim($signature) !== '') {
        $sigBlock = '<tr><td style="padding:0 40px 20px;background:#f8f9fa;">' . $signature . '</td></tr>';
    }

    // Images block
    $imagesBlock = '';
    if (!empty($images)) {
        $img = $images[0];
        $src = $img['base64'] ?? '';
        if ($src) {
            $imagesBlock = '
            <tr>
              <td style="padding:0 40px 32px;background:#ffffff;text-align:center;">
                <img src="' . $src . '" alt="" data-editable="main-image"
                     style="max-width:100%;border-radius:10px;display:block;margin:0 auto;" />
              </td>
            </tr>';
        }
    }

    // ── Layouts ──────────────────────────────────────────────────────────────

    if ($layout === 'impact_header') {
        $heroBody = '
        <tr>
          <td style="background:' . $secondary . ';padding:28px 40px;text-align:center;">
            ' . $logoBlock . '
            <h1 style="margin:0;color:' . $textOnSecondary . ';font-family:Georgia,serif;font-size:18px;font-weight:700;letter-spacing:0.05em;text-transform:uppercase;">' . $brandName . '</h1>
          </td>
        </tr>
        <tr>
          <td style="background:linear-gradient(135deg,' . $primary . ' 0%,' . $secondary . ' 100%);padding:64px 40px;text-align:center;">
            <h2 data-editable="hero-title" class="hero-title" style="margin:0 0 16px;color:#ffffff;font-family:Georgia,serif;font-size:40px;font-weight:700;line-height:1.15;">' . htmlspecialchars($heroTitle, ENT_QUOTES) . '</h2>
            <p data-editable="hero-sub" style="margin:0;color:rgba(255,255,255,0.85);font-size:18px;font-family:Arial,Helvetica,sans-serif;line-height:1.6;">' . htmlspecialchars($heroSub, ENT_QUOTES) . '</p>
          </td>
        </tr>
        <tr>
          <td style="background:#ffffff;padding:40px 20px 20px;">
            <table width="100%" cellpadding="0" cellspacing="0">
              <tr>' . $benefitsHtml . '</tr>
            </table>
          </td>
        </tr>
        <tr><td style="background:#ffffff;padding:8px 40px 40px;">' . $paraHtml . '</td></tr>
        ' . $ctaBlock . '
        ' . $sigBlock;
    } elseif ($layout === 'image_text_alt') {
        // Hero + alternating image/text
        $altImgHtml = '';
        foreach (array_slice($images, 0, 2) as $i => $img) {
            $src    = $img['base64'] ?? '';
            $isEven = $i % 2 === 0;
            $para   = array_values($paragraphs)[$i] ?? '';
            if (!$src) continue;
            if ($isEven) {
                $altImgHtml .= '<tr>
                  <td style="padding:24px 40px;background:#ffffff;">
                    <table width="100%" cellpadding="0" cellspacing="0"><tr>
                      <td width="45%" style="padding-right:16px;"><img src="' . $src . '" alt="" style="width:100%;border-radius:8px;" /></td>
                      <td width="55%" valign="middle"><p data-editable="alt-p-' . $i . '" style="margin:0;color:#374151;font-size:15px;line-height:1.7;font-family:Arial,Helvetica,sans-serif;">' . htmlspecialchars($para, ENT_QUOTES) . '</p></td>
                    </tr></table>
                  </td>
                </tr>';
            } else {
                $altImgHtml .= '<tr>
                  <td style="padding:0 40px 24px;background:#ffffff;">
                    <table width="100%" cellpadding="0" cellspacing="0"><tr>
                      <td width="55%" valign="middle" style="padding-right:16px;"><p data-editable="alt-p-' . $i . '" style="margin:0;color:#374151;font-size:15px;line-height:1.7;font-family:Arial,Helvetica,sans-serif;">' . htmlspecialchars($para, ENT_QUOTES) . '</p></td>
                      <td width="45%"><img src="' . $src . '" alt="" style="width:100%;border-radius:8px;" /></td>
                    </tr></table>
                  </td>
                </tr>';
            }
        }
        $heroBody = '
        <tr><td style="background:' . $secondary . ';padding:28px 40px;text-align:center;">' . $logoBlock . '<h1 style="margin:0;color:' . $textOnSecondary . ';font-family:Georgia,serif;font-size:18px;font-weight:700;">' . $brandName . '</h1></td></tr>
        <tr><td style="background:' . $primary . ';padding:48px 40px;text-align:center;"><h2 data-editable="hero-title" class="hero-title" style="margin:0 0 12px;color:#ffffff;font-family:Georgia,serif;font-size:36px;font-weight:700;line-height:1.2;">' . htmlspecialchars($heroTitle, ENT_QUOTES) . '</h2><p data-editable="hero-sub" style="margin:0;color:rgba(255,255,255,0.85);font-size:17px;font-family:Arial,Helvetica,sans-serif;">' . htmlspecialchars($heroSub, ENT_QUOTES) . '</p></td></tr>
        ' . $altImgHtml . '
        <tr><td style="background:#ffffff;padding:0 40px 40px;">' . $paraHtml . '</td></tr>
        ' . $ctaBlock . '
        ' . $sigBlock;
    } elseif ($layout === 'card_grid') {
        // Grid de tarjetas 2 columnas construido con los párrafos (y las imágenes si hay)
        $cards    = array_slice(array_values($paragraphs), 0, 4);
        $cardIcons = ['✦', '✓', '★', '➜'];
        $half     = (int)floor(($width - 96) / 2);
        $cardsHtml = '';
        foreach ($cards as $i => $c) {
            $imgTag = '';
            if (!empty($images[$i]['base64'])) {
                $imgTag = '<img src="' . $images[$i]['base64'] . '" alt="" style="width:100%;border-radius:10px 10px 0 0;display:block;" />';
            }
            $cell = '<td width="50%" valign="top" style="padding:8px;">
                <table width="100%" cellpadding="0" cellspacing="0" style="background:' . $light . ';border-radius:12px;overflow:hidden;">
                  <tr><td>' . $imgTag . '</td></tr>
                  <tr><td style="padding:20px;">
                    <p style="margin:0 0 8px;font-size:24px;line-height:1;color:' . $primary . ';">' . $cardIcons[$i % 4] . '</p>
                    <p data-editable="card-' . $i . '" style="margin:0;font-size:14px;color:#374151;font-family:Arial,Helvetica,sans-serif;line-height:1.6;">' . htmlspecialchars($c, ENT_QUOTES) . '</p>
                  </td></tr>
                </table>
              </td>';
            if ($i % 2 === 0) { $cardsHtml .= '<tr>' . $cell; }
            else              { $cardsHtml .= $cell . '</tr>'; }
        }
        if (count($cards) % 2 === 1) { $cardsHtml .= '<td width="50%" style="padding:8px;"></td></tr>'; }
        $heroBody = '
        <tr>
          <td style="background:' . $secondary . ';padding:28px 40px;text-align:center;">
            ' . $logoBlock . '
            <h1 style="margin:0;color:' . $textOnSecondary . ';font-family:Georgia,serif;font-size:18px;font-weight:700;letter-spacing:0.05em;text-transform:uppercase;">' . $brandName . '</h1>
          </td>
        </tr>
        <tr>
          <td style="background:linear-gradient(135deg,' . $primary . ' 0%,' . $secondary . ' 100%);padding:48px 40px;text-align:center;">
            <h2 data-editable="hero-title" class="hero-title" style="margin:0 0 12px;color:#ffffff;font-family:Georgia,serif;font-size:34px;font-weight:700;line-height:1.2;">' . htmlspecialchars($heroTitle, ENT_QUOTES) . '</h2>
            <p data-editable="hero-sub" style="margin:0;color:rgba(255,255,255,0.85);font-size:17px;font-family:Arial,Helvetica,sans-serif;line-height:1.6;">' . htmlspecialchars($heroSub, ENT_QUOTES) . '</p>
          </td>
        </tr>
        <tr>
          <td style="background:#ffffff;padding:32px 16px 16px;">
            <table width="100%" cellpadding="0" cellspacing="0">' . $cardsHtml . '</table>
          </td>
        </tr>
        ' . $ctaBlock . '
        ' . $sigBlock;
    } elseif ($layout === 'minimal_clean') {
        // Minimalista moderno: mucho blanco, tipografía grande, CTA tipo píldora
        $minCta = '';
        if ($ctaText !== '') {
            $minCta = '<tr><td style="padding:8px 48px 56px;background:#ffffff;">
              <a href="' . $ctaUrl . '" data-editable="cta-btn"
                 style="display:inline-block;background-color:' . $primary . ';color:' . $textOnPrimary . ';font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:700;text-decoration:none;padding:15px 40px;border-radius:999px;letter-spacing:0.02em;">' . $ctaText . '</a>
            </td></tr>';
        }
        $minImage = '';
        if (!empty($images[0]['base64'])) {
            $minImage = '<tr><td style="padding:0 48px 32px;background:#ffffff;"><img src="' . $images[0]['base64'] . '" alt="" data-editable="main-image" style="width:100%;border-radius:14px;display:block;" /></td></tr>';
        }
        $minLogo = $logo
            ? '<img src="' . $logo . '" alt="' . $brandName . '" style="max-height:36px;max-width:140px;display:inline-block;vertical-align:middle;" />'
            : '<span style="font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:700;color:#111827;letter-spacing:0.08em;text-transform:uppercase;">' . $brandName . '</span>';
        $heroBody = '
        <tr>
          <td style="background:#ffffff;padding:32px 48px 8px;">' . $minLogo . '</td>
        </tr>
        <tr>
          <td style="background:#ffffff;padding:32px 48px 8px;">
            <div style="width:48px;height:4px;background:' . $primary . ';border-radius:2px;margin-bottom:24px;"></div>
            <h2 data-editable="hero-title" class="hero-title" style="margin:0 0 12px;color:#111827;font-family:Arial,Helvetica,sans-serif;font-size:34px;font-weight:800;line-height:1.15;letter-spacing:-0.02em;">' . htmlspecialchars($heroTitle, ENT_QUOTES) . '</h2>
            <p data-editable="hero-sub" style="margin:0 0 8px;color:#6b7280;font-size:17px;font-family:Arial,Helvetica,sans-serif;line-height:1.6;">' . htmlspecialchars($heroSub, ENT_QUOTES) . '</p>
          </td>
        </tr>
        ' . $minImage . '
        <tr><td style="background:#ffffff;padding:16px 48px 24px;">' . $paraHtml . '</td></tr>
        ' . $minCta . '
        ' . $sigBlock;
    } elseif ($layout === 'dark_elegant') {
        // Oscuro premium: fondo profundo, acentos de color, sensación exclusiva
        $darkCta = '';
        if ($ctaText !== '') {
            $darkCta = '<tr><td align="center" style="padding:8px 40px 56px;background:' . $dark . ';">
              <a href="' . $ctaUrl . '" data-editable="cta-btn"
                 style="display:inline-block;background-color:' . $primary . ';color:' . $textOnPrimary . ';font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:700;text-decoration:none;padding:16px 44px;border-radius:999px;letter-spacing:0.06em;text-transform:uppercase;">' . $ctaText . '</a>
            </td></tr>';
        }
        $darkImage = '';
        if (!empty($images[0]['base64'])) {
            $darkImage = '<tr><td style="padding:0 40px 36px;background:' . $dark . ';"><img src="' . $images[0]['base64'] . '" alt="" data-editable="main-image" style="width:100%;border-radius:12px;display:block;" /></td></tr>';
        }
        $darkParas = '';
        foreach ($paragraphs as $p) {
            if ($p === '') continue;
            $darkParas .= '<p data-editable="content-p" style="margin:0 0 18px 0;color:rgba(255,255,255,0.75);font-size:16px;line-height:1.8;font-family:Arial,Helvetica,sans-serif;">' . htmlspecialchars($p, ENT_QUOTES) . '</p>';
        }
        $heroBody = '
        <tr>
          <td style="background:' . $dark . ';padding:36px 40px 20px;text-align:center;">
            ' . $logoBlock . '
            <p style="margin:0;color:' . $primary . ';font-family:Arial,Helvetica,sans-serif;font-size:12px;font-weight:700;letter-spacing:0.35em;text-transform:uppercase;">' . $brandName . '</p>
          </td>
        </tr>
        <tr>
          <td style="background:' . $dark . ';padding:28px 40px 32px;text-align:center;">
            <h2 data-editable="hero-title" class="hero-title" style="margin:0 0 16px;color:#ffffff;font-family:Georgia,serif;font-size:38px;font-weight:700;line-height:1.2;">' . htmlspecialchars($heroTitle, ENT_QUOTES) . '</h2>
            <div style="width:64px;height:2px;background:' . $primary . ';margin:0 auto 20px;"></div>
            <p data-editable="hero-sub" style="margin:0;color:rgba(255,255,255,0.6);font-size:17px;font-family:Arial,Helvetica,sans-serif;line-height:1.7;">' . htmlspecialchars($heroSub, ENT_QUOTES) . '</p>
          </td>
        </tr>
        ' . $darkImage . '
        <tr><td style="background:' . $dark . ';padding:8px 40px 24px;">' . $darkParas . '</td></tr>
        ' . $darkCta . '
        ' . ($sigBlock !== '' ? str_replace('background:#f8f9fa;', 'background:' . $dark . ';', $sigBlock) : '');
    } else {
        // Default: hero_text_cta / long_text / one_pager
        $heroBody = '
        <tr>
          <td style="background:' . $secondary . ';padding:28px 40px;text-align:center;">
            ' . $logoBlock . '
            <h1 style="margin:0;color:' . $textOnSecondary . ';font-family:Georgia,serif;font-size:18px;font-weight:700;letter-spacing:0.05em;text-transform:uppercase;">' . $brandName . '</h1>
          </td>
        </tr>
        <tr>
          <td style="background:linear-gradient(135deg,' . $primary . ' 0%,' . $secondary . ' 100%);padding:64px 40px;text-align:center;">
            <h2 data-editable="hero-title" class="hero-title" style="margin:0 0 16px;color:#ffffff;font-family:Georgia,serif;font-size:40px;font-weight:700;line-height:1.15;">' . htmlspecialchars($heroTitle, ENT_QUOTES) . '</h2>
            <p data-editable="hero-sub" style="margin:0;color:rgba(255,255,255,0.85);font-size:18px;font-family:Arial,Helvetica,sans-serif;line-height:1.6;">' . htmlspecialchars($heroSub, ENT_QUOTES) . '</p>
          </td>
        </tr>
        ' . $imagesBlock . '
        <tr>
          <td style="background:#ffffff;padding:48px 40px 32px;">
            ' . $paraHtml . '
          </td>
        </tr>
        ' . $ctaBlock . '
        ' . $sigBlock;
    }

    // Footer y lienzo coherentes con el layout (el oscuro no debe rematar en gris claro)
    $isDark       = $layout === 'dark_elegant';
    $canvasBg     = $isDark ? '#050810' : '#f1f5f9';
    $footerBg     = $isDark ? $dark : '#f8f9fa';
    $footerBorder = $isDark ? 'rgba(255,255,255,0.12)' : '#e5e7eb';
    $footerText   = $isDark ? 'rgba(255,255,255,0.55)' : '#6b7280';

    return '<!DOCTYPE html>
<html lang="es" xmlns="http://www.w3.org/1999/xhtml">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta http-equiv="X-UA-Compatible" content="IE=edge" />
  <title>' . $subject . '</title>
  <style>
    @media (max-width:600px) {
      .email-wrapper { width:100% !important; }
      .hero-title { font-size:28px !important; }
      .content-block { padding:24px 20px !important; }
      td[class="mobile-pad"] { padding:16px 20px !important; }
    }
    [data-editable] { outline: none; }
    [data-editable]:focus { outline: 2px dashed ' . $primary . '; outline-offset: 2px; }
  </style>
</head>
<body style="margin:0;padding:0;background-color:' . $canvasBg . ';font-family:Arial,Helvetica,sans-serif;-webkit-font-smoothing:antialiased;">
' . $preheaderBlock . '
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:' . $canvasBg . ';">
  <tr>
    <td align="center" style="padding:32px 16px;">
      <table class="email-wrapper" width="' . $width . '" cellpadding="0" cellspacing="0" border="0"
             style="max-width:' . $width . 'px;width:100%;border-radius:16px;overflow:hidden;box-shadow:0 8px 40px rgba(0,0,0,0.10);">
        ' . $heroBody . '
        <tr>
          <td style="background-color:' . $footerBg . ';padding:32px 40px;border-top:1px solid ' . $footerBorder . ';">
            <p style="margin:0 0 12px;text-align:center;">
              <a href="#" style="display:inline-block;margin:0 8px;color:' . $footerText . ';font-family:Arial,Helvetica,sans-serif;font-size:12px;text-decoration:none;">LinkedIn</a>
              <a href="#" style="display:inline-block;margin:0 8px;color:' . $footerText . ';font-family:Arial,Helvetica,sans-serif;font-size:12px;text-decoration:none;">Instagram</a>
              <a href="#" style="display:inline-block;margin:0 8px;color:' . $footerText . ';font-family:Arial,Helvetica,sans-serif;font-size:12px;text-decoration:none;">Facebook</a>
            </p>
            <p style="margin:0;color:' . $footerText . ';font-size:12px;text-align:center;font-family:Arial,Helvetica,sans-serif;line-height:1.6;">
              &copy; ' . $year . ' ' . $brandName . '. Todos los derechos reservados.<br />
              Si no deseas recibir m&aacute;s emails,
              <a href="#" style="color:' . $primary . ';text-decoration:underline;">haz clic aqu&iacute;</a>.
            </p>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>';
}

// ── Main Logic ──────────────────────────────────────────────────────────────

try {
    $colorsRaw      = json_decode((string)($_POST['colors'] ?? '[]'), true) ?: [];
    $colorsProvided = !empty($colorsRaw);
    $colors         = [];
    foreach ($colorsRaw as $c) {
        $colors[] = ['hex' => es_hex_valid($c['hex'] ?? ''), 'name' => mb_substr((string)($c['name'] ?? ''), 0, 50)];
    }
    if (empty($colors)) $colors = [['hex' => '#2563eb', 'name' => 'Principal'], ['hex' => '#0f172a', 'name' => 'Secundario']];

    $primaryColor   = $colors[0]['hex'];
    $secondaryColor = $colors[1]['hex'] ?? $colors[0]['hex'];
    $accentColor    = $colors[2]['hex'] ?? $primaryColor;

    $imagesRaw  = json_decode((string)($_POST['images'] ?? '[]'), true) ?: [];
    $imagesData = [];
    foreach (array_slice($imagesRaw, 0, 5) as $img) {
        $b64 = (string)($img['base64'] ?? '');
        if ($b64 !== '' && str_starts_with($b64, 'data:image')) {
            $imagesData[] = ['base64' => $b64, 'enhance' => (bool)($img['enhance'] ?? true)];
        }
    }

    // ── Per-mode field extraction
    if ($mode === 'brand') {
        $brandName  = mb_substr(trim((string)($_POST['brand_name'] ?? '')), 0, 190);
        $subject    = mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 190);
        $message    = trim((string)($_POST['message'] ?? ''));
        $tone       = trim((string)($_POST['tone'] ?? 'professional'));
        $ctaText    = mb_substr(trim((string)($_POST['cta_text'] ?? '')), 0, 120);
        $ctaUrl     = mb_substr(trim((string)($_POST['cta_url'] ?? '#')), 0, 500);
        $layout     = trim((string)($_POST['layout'] ?? 'hero_text_cta'));
        $formatKey  = trim((string)($_POST['format'] ?? 'standard_600'));
        $logoBase64 = trim((string)($_POST['logo_base64'] ?? ''));
        $signature  = trim((string)($_POST['signature'] ?? ''));

        if ($brandName === '') { return $es_finish(['ok' => false, 'error' => 'El nombre de marca es obligatorio.']); }
        if ($message === '') { return $es_finish(['ok' => false, 'error' => 'El mensaje principal es obligatorio.']); }

    } elseif ($mode === 'url') {
        $siteUrl     = trim((string)($_POST['site_url'] ?? ''));
        $instructions = trim((string)($_POST['instructions'] ?? ''));
        $tone         = 'professional';
        $formatKey    = trim((string)($_POST['format'] ?? 'standard_600'));
        $signature    = trim((string)($_POST['signature'] ?? ''));
        $layout       = trim((string)($_POST['layout'] ?? 'hero_text_cta'));
        $logoBase64   = '';

        if ($siteUrl === '') { return $es_finish(['ok' => false, 'error' => 'La URL del sitio es obligatoria.']); }
        $brandName  = parse_url($siteUrl, PHP_URL_HOST) ?: 'Tu Empresa';
        $message    = $instructions ?: 'Visita nuestro sitio web para conocer más sobre nuestros servicios.';
        $ctaText    = 'Visitar sitio web';
        $ctaUrl     = $siteUrl;
        $subject    = 'Descubre todo lo que tenemos para ti';

        // Server-side scraping para contexto de marca. Fallos NO bloquean la generación.
        $scrapedData = [];
        $htmlRaw = false;
        try {
            $chScrape = curl_init($siteUrl);
            curl_setopt_array($chScrape, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; NEXGestion/1.0)',
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            $htmlRaw = curl_exec($chScrape);
            if ($htmlRaw === false) error_log('email_studio scrape skipped: ' . curl_error($chScrape));
            curl_close($chScrape);
        } catch (Throwable $scrapeErr) {
            error_log('email_studio scrape exception: ' . $scrapeErr->getMessage());
        }
        if ($htmlRaw !== false && $htmlRaw !== '') {
            // Título
            if (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $htmlRaw, $sm))
                $scrapedData['title'] = html_entity_decode(trim($sm[1]), ENT_QUOTES, 'UTF-8');
            // Descripción (ambos órdenes de atributos)
            foreach ([
                '/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']{10,})["\'][^>]*>/i',
                '/<meta[^>]+content=["\']([^"\']{10,})["\'][^>]+name=["\']description["\'][^>]*>/i',
            ] as $_p) { if (preg_match($_p, $htmlRaw, $sm)) { $scrapedData['description'] = html_entity_decode(trim($sm[1]), ENT_QUOTES, 'UTF-8'); break; } }
            // Nombre de marca (og:site_name)
            foreach ([
                '/<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i',
                '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:site_name["\'][^>]*>/i',
            ] as $_p) { if (preg_match($_p, $htmlRaw, $sm)) { $scrapedData['site_name'] = html_entity_decode(trim($sm[1]), ENT_QUOTES, 'UTF-8'); break; } }
            // Color temático (theme-color)
            foreach ([
                '/<meta[^>]+name=["\']theme-color["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i',
                '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']theme-color["\'][^>]*>/i',
            ] as $_p) { if (preg_match($_p, $htmlRaw, $sm)) { $scrapedData['theme_color'] = trim($sm[1]); break; } }
            // og:image
            foreach ([
                '/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i',
                '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\'][^>]*>/i',
            ] as $_p) { if (preg_match($_p, $htmlRaw, $sm)) { $scrapedData['og_image'] = trim($sm[1]); break; } }
            // Paleta de colores del CSS/estilos de la página
            $scrapedColors = es_palette_from_html($htmlRaw);
            if (!empty($scrapedColors)) $scrapedData['colors'] = $scrapedColors;
        }

        // Aplicar nombre de marca scrapeado
        if (!empty($scrapedData['site_name'])) {
            $brandName = mb_substr($scrapedData['site_name'], 0, 100);
        } elseif (!empty($scrapedData['title'])) {
            $cleanTitle = trim(preg_replace('/\s*[|\-–—]\s*.+$/', '', $scrapedData['title']));
            if ($cleanTitle !== '' && mb_strlen($cleanTitle) <= 80) $brandName = $cleanTitle;
        }

        // Usar descripción como mensaje si no se dieron instrucciones
        if ($instructions === '' && !empty($scrapedData['description'])) {
            $message = $scrapedData['description'];
        }

        // Colores scrapeados (solo si el usuario no aportó paleta)
        if (!$colorsProvided && !empty($scrapedData['colors'])) {
            $palette = $scrapedData['colors'];
            if (!empty($scrapedData['theme_color'])) {
                $themeHex = es_hex_valid(ltrim(preg_replace('/[^0-9a-fA-F#]/', '', $scrapedData['theme_color']), '#'));
                if ($themeHex !== '#2563eb') { array_unshift($palette, $themeHex); $palette = array_unique($palette); }
            }
            $names = ['Principal', 'Secundario', 'Acento'];
            $colors = [];
            foreach (array_slice($palette, 0, 3) as $_i => $_hx) $colors[] = ['hex' => $_hx, 'name' => $names[$_i]];
            if (!empty($colors)) {
                if (count($colors) === 1) $colors[] = ['hex' => '#0f172a', 'name' => 'Secundario'];
                $primaryColor   = $colors[0]['hex'];
                $secondaryColor = $colors[1]['hex'] ?? $colors[0]['hex'];
                $accentColor    = $colors[2]['hex'] ?? $primaryColor;
                $colorsProvided = true;
            }
        }

        // Descargar og:image si el usuario no subió imágenes
        if (!empty($scrapedData['og_image']) && empty($imagesData)) {
            $ogUrl = $scrapedData['og_image'];
            if (!preg_match('/^https?:\/\//i', $ogUrl)) {
                $pb = parse_url($siteUrl);
                $ogUrl = ($pb['scheme'] ?? 'https') . '://' . ($pb['host'] ?? '') . '/' . ltrim($ogUrl, '/');
            }
            try {
                $chImg = curl_init($ogUrl);
                curl_setopt_array($chImg, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6,
                    CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 2, CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; NEXGestion/1.0)']);
                $imgData = curl_exec($chImg);
                $imgMime = explode(';', (string)curl_getinfo($chImg, CURLINFO_CONTENT_TYPE))[0];
                curl_close($chImg);
                if ($imgData && str_starts_with($imgMime, 'image/')) {
                    $imagesData[] = ['base64' => 'data:' . $imgMime . ';base64,' . base64_encode($imgData), 'enhance' => false];
                }
            } catch (Throwable $_imgErr) { error_log('email_studio og:image: ' . $_imgErr->getMessage()); }
        }

    } else { // image mode
        $tone        = 'professional';
        $layout      = trim((string)($_POST['layout'] ?? 'hero_text_cta'));
        $formatKey   = trim((string)($_POST['format'] ?? 'standard_600'));
        $logoBase64  = trim((string)($_POST['logo_base64'] ?? ''));
        $signature   = trim((string)($_POST['signature'] ?? ''));
        $instructions = trim((string)($_POST['instructions'] ?? ''));
        $message     = trim((string)($_POST['text'] ?? ''));

        $refBase64 = trim((string)($_POST['ref_base64'] ?? ''));
        if ($message === '') $message = 'Descubre nuestra propuesta diseñada especialmente para ti.';
        $brandName  = 'Tu Empresa';
        $ctaText    = 'Descubrir más';
        $ctaUrl     = '#';
        $subject    = 'Una propuesta especial para ti';
    }

    // Si el usuario no eligió colores pero adjuntó firma HTML, la paleta del
    // email se adapta a los colores de la firma (su identidad de marca).
    if (!$colorsProvided && trim((string)($signature ?? '')) !== '') {
        $sigPal = es_palette_from_html((string)$signature);
        if (!empty($sigPal)) {
            $names  = ['Principal', 'Secundario', 'Acento'];
            $colors = [];
            foreach ($sigPal as $i => $hx) { $colors[] = ['hex' => $hx, 'name' => $names[$i] ?? 'Color']; }
            if (count($colors) === 1) { $colors[] = ['hex' => '#0f172a', 'name' => 'Secundario']; }
            $primaryColor   = $colors[0]['hex'];
            $secondaryColor = $colors[1]['hex'] ?? $colors[0]['hex'];
            $accentColor    = $colors[2]['hex'] ?? $primaryColor;
        }
    }

    // Width map — formatos de serie. Los personalizados llegan como
    // format=custom_<id> + format_width=<px>, limitado a 320–900.
    $widthMap = [
        'standard_600' => 600, 'full_800' => 800, 'compact_480' => 480,
        'slim_520'     => 520, 'wide_720' => 720,
        'newsletter'   => 600, 'one_pager' => 600,
    ];
    if (isset($widthMap[$formatKey])) {
        $width = $widthMap[$formatKey];
    } else {
        $width = (int)($_POST['format_width'] ?? 600);
        if ($width < 320 || $width > 900) { $width = 600; }
    }

    // Layout: whitelist común a todos los modos
    $validLayouts = ['hero_text_cta', 'impact_header', 'image_text_alt', 'card_grid', 'minimal_clean', 'dark_elegant'];
    if (!in_array($layout, $validLayouts, true)) { $layout = 'hero_text_cta'; }

    // ── Neuromarketing
    $neuro          = es_transform_neuromarketing($message, $tone, $ctaText, $brandName);
    $improvedSubject = es_improve_subject($subject, $tone);
    $finalContent   = $neuro['transformed'];
    $finalCta       = $neuro['improved_cta'];

    // ── Build HTML
    $htmlData = [
        'width'          => $width,
        'primary_color'  => $primaryColor,
        'secondary_color'=> $secondaryColor,
        'accent_color'   => $accentColor,
        'brand_name'     => $brandName,
        'subject'        => $improvedSubject ?: $subject,
        'content'        => $finalContent,
        'hero_title'     => $neuro['hero_title'] ?? '',
        'cta_text'       => $finalCta,
        'cta_url'        => $ctaUrl,
        'layout'         => $layout,
        'logo_base64'    => ($logoBase64 && str_starts_with($logoBase64, 'data:image')) ? $logoBase64 : '',
        'signature'      => $signature,
        'images'         => $imagesData,
        'tone'           => $tone,
    ];

    // ── DeepSeek: mejora de contenido (fallback silencioso si no disponible)
    $scrapedData = $scrapedData ?? [];
    try {
        if (!class_exists('App\\AI\\AIEngine')) {
            throw new RuntimeException('AIEngine del core no disponible');
        }
        $aiEngine = new AIEngine($pdo);
        $aiCtx  = "Marca: {$brandName}\nTono: {$tone}\n";
        $aiCtx .= "Asunto actual: " . ($htmlData['subject'] ?? '') . "\n";
        $heroSnippet = array_values(array_filter(array_map('trim', explode("\n", strip_tags($htmlData['content'] ?? '')))))[0] ?? '';
        $aiCtx .= "Título hero actual: {$heroSnippet}\n";
        $aiCtx .= "Cuerpo actual: " . mb_substr(strip_tags($htmlData['content'] ?? ''), 0, 600) . "\n";
        $aiCtx .= "CTA actual: " . ($htmlData['cta_text'] ?? '') . "\n";
        if (!empty($scrapedData['title']))       $aiCtx .= "Título web: " . $scrapedData['title'] . "\n";
        if (!empty($scrapedData['description'])) $aiCtx .= "Descripción web: " . $scrapedData['description'] . "\n";
        if ($mode === 'image' && !empty($refBase64 ?? '')) {
            $aiCtx .= "Nota: se adjunta imagen de referencia para el diseño.\n";
        }
        $aiMessages = [
            ['role' => 'system', 'content' => 'Responde SOLO con JSON válido. Sin markdown, sin explicaciones. Formato exacto: {"subject":"...","hero_title":"...","body":"...","cta":"..."}. El campo body debe tener máximo 3 párrafos cortos separados por \\n.'],
            ['role' => 'user',   'content' => "Mejora el contenido de este email de marketing:\n{$aiCtx}"],
        ];
        $aiResult = $aiEngine->chatTask($aiMessages, 'html_generation', ['temperature' => 0.7, 'max_tokens' => 600]);
        if ($aiResult['ok'] && trim($aiResult['content']) !== '') {
            $aiJson = json_decode(trim(preg_replace('/```json|```/', '', $aiResult['content'])), true);
            if (is_array($aiJson)) {
                if (!empty($aiJson['subject']))    $htmlData['subject']    = $aiJson['subject'];
                if (!empty($aiJson['cta']))        $htmlData['cta_text']   = $aiJson['cta'];
                if (!empty($aiJson['hero_title'])) $htmlData['hero_title'] = $aiJson['hero_title'];
                if (!empty($aiJson['body'])) {
                    $htmlData['content'] = $aiJson['body'];
                } elseif (!empty($aiJson['hero_title'])) {
                    $htmlData['content'] = $aiJson['hero_title'] . "\n" . $htmlData['content'];
                }
            }
        }
    } catch (Throwable $aiErr) {
        error_log('email_studio DeepSeek fallback: ' . $aiErr->getMessage());
    }

    $html = es_build_email_html($htmlData);

    // ── Persist to DB
    $stmt = $pdo->prepare('INSERT INTO es_templates
        (name, category, creation_mode, brand_name, subject_line, html_content, colors_json, created_by_user_id, created_at, updated_at)
        VALUES (:name, :cat, :mode, :brand, :subj, :html, :colors, :uid, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $stmt->execute([
        ':name'   => $brandName . ' — ' . date('d/m/Y H:i'),
        ':cat'    => 'otro',
        ':mode'   => $mode,
        ':brand'  => $brandName,
        ':subj'   => $subject,
        ':html'   => $html,
        ':colors' => json_encode($colors),
        ':uid'    => $userId ?: null,
    ]);
    $newId = (int)$pdo->lastInsertId();

    return $es_finish([
        'ok'               => true,
        'id'               => $newId,
        'html'             => $html,
        'colors'           => $colors,
        'original_text'    => $neuro['original'],
        'transformed_text' => $neuro['transformed'],
        'original_subject' => $subject,
        'improved_subject' => $improvedSubject,
        'original_cta'     => $ctaText,
        'improved_cta'     => $finalCta,
    ]);

} catch (Throwable $e) {
    error_log('email_studio generate error: ' . $e->getMessage());
    return $es_finish(['ok' => false, 'error' => 'Error interno al generar el email: ' . $e->getMessage(), 'file' => basename($e->getFile()), 'line' => $e->getLine()]);
}
