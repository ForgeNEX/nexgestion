<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');

$text = trim((string)($_POST['text'] ?? ''));
if ($text === '') {
    echo json_encode(['ok' => false, 'error' => 'Texto vacío.']);
    exit;
}

$result = [
    'type'           => '',
    'name'           => '',
    'company_name'   => '',
    'email'          => '',
    'mobile_phone'   => '',
    'landline_phone' => '',
    'website'        => '',
    'address'        => '',
    'province'       => '',
    'notes'          => '',
];

// ── 1. Email ──────────────────────────────────────────────────────────────
if (preg_match('/[\w.+\-]+@[\w\-]+\.[a-z]{2,6}/i', $text, $m)) {
    $result['email'] = strtolower(trim($m[0]));
}

// ── 2. Website ────────────────────────────────────────────────────────────
if (preg_match('~https?://[^\s"\'<>\]\)\,]+~i', $text, $m)) {
    $result['website'] = rtrim(trim($m[0]), '.,;)>');
} elseif (preg_match('~\bwww\.[a-z0-9\-]+\.[a-z]{2,}[^\s"\'<>\]\)\,]*~i', $text, $m)) {
    $result['website'] = 'https://' . rtrim(trim($m[0]), '.,;)>');
}

// ── 3. Teléfonos (patrones españoles) ────────────────────────────────────
$extraPhones = [];
preg_match_all(
    '/(?:\+34[\s.\-]?|0034[\s.\-]?)?(?:[6789]\d{2}[\s.\-]?\d{3}[\s.\-]?\d{3})/u',
    $text, $pm
);
foreach ($pm[0] as $raw) {
    $clean = preg_replace('/[^0-9]/', '', $raw);
    // Quitar prefijo internacional si está
    $local = preg_replace('/^(34)/', '', ltrim($clean, '0'));
    if (strlen($local) !== 9) continue;
    $display = substr($local, 0, 3) . ' ' . substr($local, 3, 3) . ' ' . substr($local, 6);
    $first = (int)$local[0];
    if ($first === 6 || $first === 7) {
        if (!$result['mobile_phone']) $result['mobile_phone'] = $display;
        else $extraPhones[] = $display;
    } else {
        if (!$result['landline_phone']) $result['landline_phone'] = $display;
        else $extraPhones[] = $display;
    }
}

// ── 4. Razón social (formas jurídicas españolas) ──────────────────────────
$legalForms = 'S\.L\.U\.?|S\.L\.P\.?|S\.L\.|S\.A\.U\.?|S\.A\.|S\.C\.A\.?|S\.Coop\.?|C\.B\.?|S\.C\.|A\.I\.E\.|S\.L\.L\.|S\.R\.L\.?';
if (preg_match('/([A-ZÁÉÍÓÚÀÈÌÒÙÜÑ][^\n\r,;:]{1,60}?)\s+(?:' . $legalForms . ')/u', $text, $m)) {
    $result['company_name'] = trim($m[0]);
    $result['type'] = 'COMPANY';
} elseif (preg_match('/(?:empresa|compañ[ií]a|sociedad|raz[oó]n social|company)[\s:]+([^\n\r,;:]{2,60})/iu', $text, $m)) {
    $result['company_name'] = trim($m[1]);
    $result['type'] = 'COMPANY';
}

// ── 5. Dirección ──────────────────────────────────────────────────────────
$addrPatterns = [
    '/(?:Calle|C\/|Avda?\.?|Avenida|Plaza|Pza\.?|Paseo|Pso\.?|Ronda|Camino|Carretera|Ctra\.?|Bulevar|Gran V[ií]a)\s+[^\n\r,;]{3,80}/iu',
    '/(?:direcci[oó]n|domicilio|ubicaci[oó]n|address)[\s:]+([^\n\r,;:]{5,80})/iu',
];
foreach ($addrPatterns as $pat) {
    if (preg_match($pat, $text, $m)) {
        $result['address'] = trim(isset($m[1]) ? $m[1] : $m[0]);
        break;
    }
}

// ── 6. Provincia (lista de provincias españolas) ──────────────────────────
$provinces = [
    'Santa Cruz de Tenerife', 'Las Palmas', 'Islas Baleares', 'La Coruña',
    'La Rioja', 'Ciudad Real', 'Guadalajara', 'Pontevedra', 'Valladolid',
    'Castellón', 'Salamanca', 'Guipúzcoa', 'Gipuzkoa', 'Vizcaya', 'Bizkaia',
    'Álava', 'Albacete', 'Alicante', 'Almería', 'Asturias', 'Ávila',
    'Badajoz', 'Barcelona', 'Burgos', 'Cáceres', 'Cádiz', 'Cantabria',
    'Córdoba', 'Cuenca', 'Gerona', 'Girona', 'Granada', 'Huelva', 'Huesca',
    'Baleares', 'Jaén', 'León', 'Lérida', 'Lleida', 'Lugo', 'Madrid',
    'Málaga', 'Murcia', 'Navarra', 'Ourense', 'Palencia', 'Segovia',
    'Sevilla', 'Soria', 'Tarragona', 'Teruel', 'Toledo', 'Valencia',
    'Zamora', 'Zaragoza', 'Ceuta', 'Melilla',
];
foreach ($provinces as $prov) {
    if (preg_match('/\b' . preg_quote($prov, '/') . '\b/iu', $text)) {
        $result['province'] = $prov;
        break;
    }
}

// ── 7. Nombre de persona ──────────────────────────────────────────────────
if (preg_match('/(?:nombre|contacto|contact|name|persona de contacto)[\s:]+([A-ZÁÉÍÓÚÀÈÌÒÙÜÑ][a-záéíóúàèìòùüñ]+(?:\s+[A-ZÁÉÍÓÚÀÈÌÒÙÜÑ][a-záéíóúàèìòùüñ]+){0,3})/u', $text, $m)) {
    $result['name'] = trim($m[1]);
    if (!$result['type']) $result['type'] = 'PERSON';
} else {
    // Primera línea: si parece un nombre propio (2-4 palabras capitalizadas, sin números)
    $lines = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', $text))));
    $firstLine = $lines[0] ?? '';
    if ($firstLine && strlen($firstLine) < 60 && !preg_match('/\d/', $firstLine)
        && preg_match('/^[A-ZÁÉÍÓÚÀÈÌÒÙÜÑ][a-záéíóúàèìòùüñ]+(?: [A-ZÁÉÍÓÚÀÈÌÒÙÜÑ][a-záéíóúàèìòùüñ]+){1,3}$/u', $firstLine)) {
        $result['name'] = $firstLine;
        if (!$result['type']) $result['type'] = 'PERSON';
    }
}

// ── 8. Tipo por defecto ───────────────────────────────────────────────────
if (!$result['type']) {
    $result['type'] = $result['company_name'] ? 'COMPANY' : 'PERSON';
}

// ── 9. Teléfonos extra → notas ────────────────────────────────────────────
if ($extraPhones) {
    $result['notes'] = 'Otros teléfonos: ' . implode(', ', $extraPhones);
}

// Limpiar espacios
foreach ($result as $k => $v) {
    $result[$k] = trim((string)$v);
}

echo json_encode(['ok' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
exit;
