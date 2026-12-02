<?php
// gestor_rrss · ia_generate — generación de texto/hashtags/ideas por plantillas
// deterministas según el branding de la marca (tono, sector, hashtags, keywords).
// SIN llamadas a APIs externas: mt_srand determinista por (marca, tema, minuto)
// para que repetir la pulsación en el mismo minuto dé el mismo resultado pero
// varíe con el tiempo/tema.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_post_form', 'permission' => 'rrss_post_form.crear', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

$tipo = (string) ($_POST['tipo'] ?? 'texto');
if (!in_array($tipo, ['texto', 'hashtags', 'idea'], true)) {
    return ['ok' => false, 'error' => 'Tipo de generación desconocido (texto|hashtags|idea).'];
}

$tono     = (string) ($marca['tono'] ?? 'cercano');
$sector   = (string) ($marca['sector'] ?? 'tu sector');
$zona     = (string) ($marca['zona'] ?? 'tu zona');
$nombre   = (string) $marca['nombre'];
$tagsMarca = gr_json_dec($marca['hashtags_json'] ?? '[]');
$keywords  = gr_json_dec($marca['keywords_json'] ?? '[]');

$tema = trim((string) ($_POST['tema'] ?? ''));
if ($tema === '') {
    $tema = $keywords ? (string) $keywords[0] : ('novedades de ' . $nombre);
}

// Semilla determinista: marca + tema + minuto actual.
mt_srand(crc32((int) $marca['id'] . '|' . mb_strtolower($tema) . '|' . date('YmdHi')));
$pick = static fn(array $arr) => $arr[mt_rand(0, count($arr) - 1)];

// ── Plantillas por tono ─────────────────────────────────────────────────────
$plantillas = [
    'cercano' => [
        "✨ {tema}: te lo contamos todo en {nombre}. Pásate a vernos por {zona}, ¡te esperamos con los brazos abiertos! 💛",
        "¿Ya conoces {tema}? 😍 En {nombre} llevamos el {sector} en el corazón y queremos compartirlo contigo. ¡Cuéntanos en comentarios!",
        "Hoy toca hablar de {tema} 🙌 Somos {nombre} y nos encanta lo que hacemos. ¿Te lo vas a perder?",
        "Nos hace mucha ilusión enseñarte esto 👉 {tema}. Ven a {nombre} ({zona}) y compruébalo tú mismo 😉",
    ],
    'formal' => [
        "{nombre} presenta: {tema}. Nuestro equipo de {sector} pone a su disposición toda la información. Contacte con nosotros para más detalles.",
        "En {nombre} seguimos apostando por la excelencia en {sector}. Hoy compartimos con ustedes: {tema}.",
        "{tema} — Descubra cómo {nombre} puede ayudarle. Atendemos en {zona} con la profesionalidad que nos caracteriza.",
        "Le invitamos a conocer {tema}. En {nombre} trabajamos cada día para ofrecer el mejor servicio de {sector}.",
    ],
    'ventas' => [
        "🔥 OFERTA: {tema}. Solo por tiempo limitado en {nombre}. ¡Reserva ya y no te quedes sin la tuya!",
        "¿Buscas lo mejor en {sector}? {tema}. Pide cita hoy mismo en {nombre} ({zona}) 📞 ¡Plazas limitadas!",
        "Última oportunidad ⏳ {tema}. Ven a {nombre} y llévate condiciones especiales. ¡Te esperamos!",
        "{tema} 🎯 En {nombre} tenemos justo lo que necesitas. Escríbenos ahora y te preparamos un presupuesto sin compromiso.",
    ],
    'divertido' => [
        "Plot twist en {zona} 😜: {tema}. En {nombre} nos lo tomamos muy en serio… bueno, casi todo 🤭",
        "Aviso importante 📢 {tema}. Efectos secundarios: sonrisas y ganas de volver a {nombre}.",
        "POV: descubres {tema} en {nombre} y ya no quieres otra cosa 😎 ¿Te atreves?",
        "Se nos ha ido de las manos (para bien) 🎉 {tema}. Ven a {nombre} y súmate a la fiesta del {sector}.",
    ],
    'inspirador' => [
        "Cada día es una oportunidad para empezar de nuevo. {tema} — en {nombre} creemos en hacer del {sector} algo que inspire. ✨",
        "Detrás de {tema} hay horas de trabajo, pasión y un equipo que no se rinde. Gracias por acompañarnos en el camino. {nombre}.",
        "Los pequeños detalles construyen grandes historias: {tema}. Descúbrelo en {nombre}, {zona}.",
        "Soñar en grande también es de valientes. {tema} es nuestro próximo paso en {nombre}. ¿Nos acompañas?",
    ],
    'tecnico' => [
        "{tema}: claves y buenas prácticas desde la experiencia de {nombre} en {sector}. Hilo con los puntos esenciales a continuación.",
        "Análisis: {tema}. En {nombre} aplicamos metodología contrastada de {sector} para obtener resultados medibles.",
        "¿Cómo abordamos {tema} en {nombre}? Proceso, criterios y resultados, explicados paso a paso.",
        "Datos, no opiniones: {tema}. El equipo técnico de {nombre} comparte su enfoque de trabajo en {sector}.",
    ],
];
$lista = $plantillas[$tono] ?? $plantillas['cercano'];

$render = static function (string $tpl) use ($tema, $nombre, $sector, $zona): string {
    return str_replace(['{tema}', '{nombre}', '{sector}', '{zona}'],
                       [$tema, $nombre, $sector, $zona], $tpl);
};

// ── Hashtags: marca + tema + sector ─────────────────────────────────────────
$mkTag = static function (string $s): string {
    $s = preg_replace('/[^\p{L}\p{N}]+/u', '', ucwords(mb_strtolower(trim($s))));
    return $s === '' ? '' : '#' . $s;
};
$genHashtags = static function () use ($tagsMarca, $tema, $sector, $zona, $mkTag): array {
    $out = [];
    foreach ($tagsMarca as $t) { $out[] = str_starts_with((string) $t, '#') ? (string) $t : '#' . $t; }
    foreach ([$tema, $sector, $zona] as $s) {
        $t = $mkTag((string) $s);
        if ($t !== '' && mb_strlen($t) <= 28) { $out[] = $t; }
    }
    $extras = ['#instagood', '#comunidad', '#novedades', '#pymes', '#hechoenandalucia', '#calidad'];
    $out[] = $extras[mt_rand(0, count($extras) - 1)];
    return array_values(array_unique($out));
};

if ($tipo === 'hashtags') {
    return ['ok' => true, 'hashtags' => array_slice($genHashtags(), 0, 8)];
}

if ($tipo === 'idea') {
    $ideas = [
        'Muestra el "detrás de las cámaras" de {tema} en {nombre}: la gente conecta con las personas, no con los logos.',
        'Haz un carrusel "antes / después" sobre {tema}: es el formato con más guardados en {sector}.',
        'Pregunta directa a tu audiencia sobre {tema} y responde a cada comentario: dispara el alcance.',
        'Reel corto (7-15 s) con un dato sorprendente de {tema} y un CTA claro al final.',
        'Testimonio real de un cliente sobre {tema}: prueba social que vende sola en {zona}.',
    ];
    return ['ok' => true, 'texto' => $render($pick($ideas))];
}

// tipo === 'texto'
return ['ok' => true, 'texto' => $render($pick($lista)), 'hashtags' => array_slice($genHashtags(), 0, 5)];
