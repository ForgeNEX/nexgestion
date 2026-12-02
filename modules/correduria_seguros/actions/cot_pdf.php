<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cotizaciones.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COTIZACIONES · propuesta comparativa en PDF imprimible (cs_pdf_shell).
 * POST/GET id. Tabla comparativa opción-por-columna (producto, primas,
 * coberturas, exclusiones, franquicia) destacando la seleccionada/recomendada,
 * con branding de Ajustes. Emite el body y termina (no-array).
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

cs_require('ver');
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$quote = cs_fetch('cs_cotizaciones', $id);
if (!$quote) { http_response_code(404); echo 'Cotización no encontrada.'; return; }

$options = cs_cot_options($pdo, $id);
$agente  = $quote['agent_id'] ? cs_fetch('cs_agents', (int)$quote['agent_id'], true) : null;
$target  = cs_cot_target_name($quote);
$statusL = cs_quote_statuses()[$quote['status']]['label'] ?? $quote['status'];

// ── Bloque de datos de la cotización ─────────────────────────────────────────
$kv = '<div class="kv">'
    . '<p><b>Nº cotización</b> ' . s($quote['quote_number']) . ' <span class="badge">' . s($statusL) . '</span></p>'
    . '<p><b>Cliente / Prospecto</b> ' . s($target) . '</p>'
    . '<p><b>Tipo de seguro</b> ' . s(cs_type_label($quote['insurance_type'])) . '</p>'
    . '<p><b>Agente</b> ' . s($agente ? cs_agent_name($agente) : '—') . '</p>'
    . '<p><b>Riesgo</b> ' . s((string)($quote['risk_description'] ?: '—')) . '</p>'
    . '<p><b>Objeto asegurado</b> ' . s((string)($quote['insured_object'] ?: '—')) . '</p>'
    . '<p><b>Capital asegurado</b> ' . s($quote['insured_capital'] !== null ? cs_money($quote['insured_capital']) : '—') . '</p>'
    . '<p><b>Válida hasta</b> ' . s(cs_date_es($quote['valid_until'])) . '</p>'
    . '</div>';

// ── Comparativa: una columna por opción ──────────────────────────────────────
if (!$options) {
    $body = $kv . '<p style="color:#64748b">Esta cotización todavía no tiene opciones de compañías.</p>';
} else {
    $minPremium = min(array_map(fn($o) => (float)$o['premium_annual'], $options));
    $hl  = 'background:#ecfdf5;'; // opción seleccionada
    $hlR = 'background:#fffbeb;'; // opción recomendada
    $colStyle = fn(array $o) => $o['is_selected'] ? $hl : ($o['is_recommended'] ? $hlR : '');

    $head = '<tr><th style="width:130px">Concepto</th>';
    foreach ($options as $o) {
        $tags = '';
        if ($o['is_selected'])    $tags .= '<div style="font-size:8.5px;color:#059669;font-weight:700">✓ SELECCIONADA</div>';
        if ($o['is_recommended']) $tags .= '<div style="font-size:8.5px;color:#d97706;font-weight:700">★ RECOMENDADA</div>';
        $head .= '<th>' . s((string)$o['company_name_cache']) . $tags . '</th>';
    }
    $head .= '</tr>';

    $row = function (string $label, callable $cell) use ($options, $colStyle): string {
        $r = '<tr><td style="font-weight:600;color:#475569">' . s($label) . '</td>';
        foreach ($options as $o) $r .= '<td style="' . $colStyle($o) . '">' . $cell($o) . '</td>';
        return $r . '</tr>';
    };
    $list = function (?string $json, string $mark, string $color): string {
        $items = json_decode((string)$json, true) ?: [];
        if (!$items) return '—';
        $out = '';
        foreach ($items as $it) $out .= '<div style="padding:1px 0"><span style="color:' . $color . '">' . $mark . '</span> ' . s((string)$it) . '</div>';
        return $out;
    };

    $table = '<div class="section-title">Comparativa de opciones (' . count($options) . ')</div>'
        . '<table><thead>' . $head . '</thead><tbody>'
        . $row('Producto / tarifa', fn($o) => s((string)($o['product_name'] ?: '—')))
        . $row('Prima anual', function ($o) use ($minPremium, $options) {
              $isBest = (float)$o['premium_annual'] === $minPremium && count($options) > 1;
              return '<span style="font-size:12.5px;font-weight:700;' . ($isBest ? 'color:#059669' : '') . '">' . cs_money($o['premium_annual']) . '</span>'
                   . ($isBest ? '<div style="font-size:8.5px;color:#059669;font-weight:700">MEJOR PRECIO</div>' : '');
          })
        . $row('Prima mensual aprox.', fn($o) => cs_money($o['premium_monthly']))
        . $row('Coberturas', fn($o) => $list($o['coverages'], '✔', '#059669'))
        . $row('Exclusiones', fn($o) => $list($o['exclusions'], '✘', '#dc2626'))
        . $row('Franquicia', fn($o) => $o['deductible'] !== null ? cs_money($o['deductible']) : 'Sin franquicia')
        . $row('Notas', fn($o) => s((string)($o['notes'] ?: '—')))
        . '</tbody></table>';

    $legend = '<p style="margin-top:10px;font-size:9px;color:#94a3b8">'
        . '★ Opción recomendada por la correduría · ✓ Opción seleccionada por el cliente · '
        . 'Propuesta válida hasta el ' . s(cs_date_es($quote['valid_until'])) . '. Primas orientativas sujetas a la aceptación de la compañía.</p>';

    $body = $kv . $table . $legend;
    if ($quote['notes']) {
        $body .= '<div class="section-title">Observaciones</div><p style="font-size:10.5px;color:#475569">' . s((string)$quote['notes']) . '</p>';
    }
}

echo cs_pdf_shell('Propuesta comparativa · ' . $quote['quote_number'], $body, [
    'orientation' => count($options) > 3 ? 'landscape' : 'portrait',
]);
return;
