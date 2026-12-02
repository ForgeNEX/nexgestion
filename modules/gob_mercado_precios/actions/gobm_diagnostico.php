<?php
/**
 * NEX Obras · gob_mercado_precios · Diagnóstico honesto del módulo: dice si ESTE
 * servidor puede realmente salir a internet, si el buscador responde, si la IA
 * está disponible y si el Banco de precios está conectado.
 *
 * Existe porque todas esas piezas son externas: sin esto, un fallo de red se
 * confundiría con un fallo del módulo.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_fuentes.ver'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$lineas = [];
$fallos = 0;

// 1 · ¿Hay forma de hacer peticiones salientes?
if (function_exists('curl_init')) {
    $lineas[] = '✅ cURL disponible en el servidor.';
} elseif (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
    $lineas[] = '⚠️ Sin cURL, pero allow_url_fopen está activo (más lento y sin control de errores fino).';
} else {
    $lineas[] = '❌ El servidor no puede hacer peticiones salientes (ni cURL ni allow_url_fopen). La búsqueda en internet NO funcionará: solo alta manual e importación.';
    $fallos++;
}

// 2 · ¿Llega a internet? (petición real, no suposición)
$t0 = microtime(true);
$ping = gobm_http_get('https://duckduckgo.com/', ['timeout' => 10]);
$ms = (int)round((microtime(true) - $t0) * 1000);
if ($ping['ok']) {
    $lineas[] = '✅ Salida a internet OK (' . $ms . ' ms).';
} else {
    $lineas[] = '❌ No hay salida a internet: ' . ($ping['error'] ?? 'sin respuesta') . '. Si el CRM está tras un cortafuegos, hay que permitir las conexiones HTTPS salientes.';
    $fallos++;
}

// 3 · ¿Responde el buscador configurado, con una consulta de verdad?
$aj = gobm_ajustes();
$prov = gobm_proveedores()[$aj['proveedor']]['label'] ?? $aj['proveedor'];
$prueba = gobm_search_web('precio alicatado m2 Sevilla', ['max' => 3]);
if ($prueba['ok']) {
    $lineas[] = '✅ Buscador «' . $prov . '»: ' . count($prueba['results']) . ' resultados en la consulta de prueba.';
    foreach (array_slice($prueba['results'], 0, 3) as $r) {
        $lineas[] = '     · ' . gobm_dominio((string)$r['url']);
    }
} else {
    $lineas[] = '❌ Buscador «' . $prov . '»: ' . $prueba['error'];
    $fallos++;
}

// 4 · IA (solo estructura texto; su ausencia no impide trabajar)
if (!$aj['usar_ia']) {
    $lineas[] = 'ℹ️ Extracción con IA DESACTIVADA en los ajustes: se usa el extractor automático.';
} elseif (gobm_ai_available()) {
    $lineas[] = '✅ Motor de IA disponible para estructurar el texto descargado.';
} else {
    $lineas[] = '⚠️ Motor de IA no disponible (sin clave o sin saldo). Se usará el extractor automático: saca menos partidas y hay que revisarlas.';
}

// 5 · Puente con Presupuestos IA
if (gobm_banco_disponible($pdo)) {
    $n = 0;
    try { $n = (int)$pdo->query("SELECT COUNT(*) FROM gob_precios WHERE fuente = 'mercado'")->fetchColumn(); } catch (Throwable $e) {}
    $lineas[] = '✅ Banco de precios conectado (' . $n . ' partidas promocionadas desde este módulo).';
} else {
    $lineas[] = '⚠️ Banco de precios no disponible: falta el módulo «Presupuestos IA» (gob_presupuestos). Puedes investigar y guardar precios, pero no promocionarlos todavía.';
}

gob_audit('mercado_precios', 'gob_settings', 0, 'diagnostico', null, null, $fallos . ' fallos');

return [
    'ok'   => $fallos === 0,
    'type' => $fallos === 0 ? 'success' : 'warning',
    'msg'  => implode("\n", $lineas),
    'html' => '<pre style="white-space:pre-wrap;margin:0;font-size:12px;line-height:1.6">' . s(implode("\n", $lineas)) . '</pre>',
];
