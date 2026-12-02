<?php
/**
 * PROYECTOS · ExportService compartido.
 * Todos los exports del módulo pasan por aquí — nunca duplicar lógica.
 *
 * Formatos:
 *   csv → ; separado, UTF-8 con BOM
 *   xls → tabla HTML con cabecera Excel (abre nativo en Excel/LibreOffice)
 *   pdf → HTML imprimible con marca del módulo + window.print()
 *
 * Contrato con el router: la acción llama a pj_export_emit(...) y hace
 * `return;` (no-array) porque el body ya está emitido.
 */

require_once __DIR__ . '/helpers.php';

/**
 * Emite el fichero y termina la respuesta de la acción.
 * $meta: ['title' => …, 'filters' => 'descripción filtros aplicados',
 *         'orientation' => 'portrait|landscape', 'extra_html' => bloque antes de la tabla]
 */
function pj_export_emit(string $format, string $filename, array $header, array $rows, array $meta = []): void {
    switch ($format) {
        case 'csv':
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8
            fputcsv($out, $header, ';');
            foreach ($rows as $r) fputcsv($out, $r, ';');
            fclose($out);
            return;

        case 'xls':
            header('Content-Type: application/vnd.ms-excel; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
            echo "\xEF\xBB\xBF";
            echo '<table border="1"><thead><tr>';
            foreach ($header as $h) echo '<th style="background:#0f172a;color:#fff;padding:4px 8px">' . s((string)$h) . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($rows as $r) {
                echo '<tr>';
                foreach ($r as $c) echo '<td style="padding:3px 8px;mso-number-format:\'\@\'">' . s((string)$c) . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
            return;

        case 'pdf':
        default:
            $table = '<table><thead><tr>';
            foreach ($header as $h) $table .= '<th>' . s((string)$h) . '</th>';
            $table .= '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $table .= '<tr>';
                foreach ($r as $c) $table .= '<td>' . s((string)$c) . '</td>';
                $table .= '</tr>';
            }
            $table .= '</tbody></table>';
            echo pj_pdf_shell($meta['title'] ?? 'Listado', ($meta['extra_html'] ?? '') . $table, $meta);
            return;
    }
}

/**
 * Documento PDF-imprimible con la marca del módulo: nombre/logo desde
 * pj_settings (claves pj_brand_name / pj_brand_logo) con fallback
 * 'NEXGESTION · Proyectos', fecha de generación, filtros aplicados y
 * numeración de páginas (CSS print).
 */
function pj_pdf_shell(string $title, string $bodyHtml, array $meta = []): string {
    $brand   = (string)pj_setting_get('pj_brand_name', 'NEXGESTION · Proyectos');
    if (trim($brand) === '') $brand = 'NEXGESTION · Proyectos';
    $logoUrl = (string)pj_setting_get('pj_brand_logo', '');
    $filters = (string)($meta['filters'] ?? '');
    $orient  = ($meta['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
    $logo = $logoUrl !== ''
        ? '<img src="' . s($logoUrl) . '" style="height:34px">'
        : '<div class="logo-box">' . s(mb_substr($brand, 0, 1)) . '</div>';

    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>' . s($title) . '</title><style>
        @page { size: A4 ' . $orient . '; margin: 16mm 12mm 18mm; }
        @media print {
          .no-print { display: none; }
          @page { @bottom-right { content: "Página " counter(page) " de " counter(pages); } }
        }
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #0f172a; font-size: 11px; margin: 0; padding: 24px; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        .logo-box { width: 34px; height: 34px; border-radius: 8px; background: #6366f1; color: #fff; font-weight: 700; font-size: 17px; display: flex; align-items: center; justify-content: center; }
        h1 { font-size: 15px; margin: 2px 0 0; }
        .meta { color: #64748b; font-size: 10px; text-align: right; line-height: 1.5; }
        .filters { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 6px; padding: 6px 10px; margin-bottom: 12px; font-size: 10px; color: #475569; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        th { background: #0f172a; color: #fff; text-align: left; padding: 5px 7px; font-size: 9.5px; text-transform: uppercase; letter-spacing: .04em; }
        td { padding: 4px 7px; border-bottom: 1px solid #e2e8f0; font-size: 10.2px; }
        tr:nth-child(even) td { background: #f8fafc; }
        .kv { display: grid; grid-template-columns: repeat(2, 1fr); gap: 4px 24px; margin-bottom: 12px; }
        .kv p { margin: 0; padding: 3px 0; border-bottom: 1px dotted #e2e8f0; }
        .kv b { color: #475569; font-weight: 600; margin-right: 6px; }
        .section-title { font-size: 12px; font-weight: 700; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; }
        .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; border: 1px solid #cbd5e1; font-size: 9.5px; }
        .total-row td { font-weight: 700; background: #eef2ff !important; }
        footer { margin-top: 18px; padding-top: 8px; border-top: 1px solid #cbd5e1; color: #94a3b8; font-size: 9px; display: flex; justify-content: space-between; }
        .print-bar { position: sticky; top: 0; background: #0f172a; color: #fff; padding: 10px 16px; margin: -24px -24px 20px; display: flex; justify-content: space-between; align-items: center; }
        .print-bar button { background: #6366f1; border: 0; color: #fff; padding: 7px 16px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 12px; }
      </style></head><body>
      <div class="print-bar no-print"><span style="font-size:12px">Vista previa del documento — usa Imprimir para guardar como PDF</span>
        <button onclick="window.print()">🖨 Imprimir / Guardar PDF</button></div>
      <header>
        <div style="display:flex;gap:10px;align-items:center">' . $logo . '
          <div><div style="font-weight:700;font-size:13px">' . s($brand) . '</div>
          <div style="color:#64748b;font-size:9.5px">Gestión de proyectos</div></div>
        </div>
        <div class="meta"><strong>' . s($title) . '</strong><br>
          Generado: ' . date('d/m/Y H:i') . '<br>Usuario: ' . s(pj_current_user_name()) . '</div>
      </header>
      <h1>' . s($title) . '</h1>'
      . ($filters !== '' ? '<div class="filters"><b>Filtros aplicados:</b> ' . s($filters) . '</div>' : '')
      . $bodyHtml
      . '<footer><span>' . s($brand) . ' · Documento generado por NEXGestión CRM</span><span>' . date('d/m/Y H:i') . '</span></footer>
      <script>if(new URLSearchParams(location.search).get("autoprint")==="1"){window.addEventListener("load",function(){setTimeout(function(){window.print()},300)});}</script>
      </body></html>';
}

/**
 * Rango de fechas de los selectores de export "Día / Semana / Mes / Año /
 * Rango / Todo": lee period, day, wday, month, year, from, to del request
 * (acepta claves en español e inglés). Devuelve [?string $desde, ?string $hasta, string $etiqueta].
 * Todas las fechas se calculan en PHP (nunca en SQL — portabilidad).
 */
function pj_export_period(array $src): array {
    $period = strtolower((string)($src['period'] ?? 'all'));
    switch ($period) {
        case 'dia':
        case 'day':
            $d = (string)($src['day'] ?? '');
            $d = ($d !== '' && strtotime($d)) ? date('Y-m-d', strtotime($d)) : date('Y-m-d');
            return [$d, $d, 'Día ' . pj_date_es($d)];
        case 'semana':
        case 'week':
            // Cualquier día de la semana elegida (input date "wday"): lunes–domingo.
            $d = (string)($src['wday'] ?? $src['day'] ?? '');
            $ts = ($d !== '' && strtotime($d)) ? strtotime($d) : time();
            $monday = strtotime('monday this week', $ts);
            $sunday = strtotime('sunday this week', $ts);
            return [date('Y-m-d', $monday), date('Y-m-d', $sunday),
                    'Semana ' . pj_date_es(date('Y-m-d', $monday)) . ' – ' . pj_date_es(date('Y-m-d', $sunday))];
        case 'mes':
        case 'month':
            $m = (string)($src['month'] ?? date('Y-m'));
            if (!strtotime($m . '-01')) $m = date('Y-m');
            return [$m . '-01', date('Y-m-t', strtotime($m . '-01')), 'Mes ' . date('m/Y', strtotime($m . '-01'))];
        case 'anio':
        case 'ano':
        case 'año':
        case 'year':
            $y = (string)($src['year'] ?? date('Y'));
            if (!preg_match('/^\d{4}$/', $y)) $y = date('Y');
            return [$y . '-01-01', $y . '-12-31', 'Año ' . $y];
        case 'rango':
        case 'range':
            $f = (string)($src['from'] ?? '') ?: null;
            $t = (string)($src['to'] ?? '') ?: null;
            return [$f, $t, 'Rango ' . pj_date_es($f) . ' – ' . pj_date_es($t)];
        case 'todo':
        case 'all':
        default:
            return [null, null, 'Todos los registros'];
    }
}

/**
 * Menú Exportar ▾ estándar (CSV / Excel / PDF + periodo día/semana/mes/año/
 * rango/todo) como form POST hx-boost="false" target="_blank": el attachment
 * descarga sin navegar, el PDF-print abre pestaña.
 * $extraFields: hidden extra (p.ej. filtros actuales serializados).
 */
function pj_export_menu(string $actionUrl, array $extraFields = [], string $label = 'Exportar'): string {
    $hidden = '';
    foreach ($extraFields as $k => $v) {
        if (is_array($v)) { foreach ($v as $vv) $hidden .= '<input type="hidden" name="' . s($k) . '[]" value="' . s((string)$vv) . '">'; }
        else $hidden .= '<input type="hidden" name="' . s($k) . '" value="' . s((string)$v) . '">';
    }
    $id = 'pjexp' . substr(md5($actionUrl . json_encode($extraFields)), 0, 6);
    return '<div x-data="{open:false}" class="relative">
      <button type="button" @click="open=!open" @click.outside="open=false"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
        <i data-lucide="download" class="w-3.5 h-3.5"></i>' . s($label) . ' <i data-lucide="chevron-down" class="w-3 h-3"></i></button>
      <div x-show="open" x-cloak x-transition
           class="absolute right-0 mt-1 w-64 bg-white rounded-xl border border-slate-200 shadow-xl z-50 p-3">
        <form id="' . $id . '" method="POST" action="' . s($actionUrl) . '" hx-boost="false" target="_blank">' . $hidden . '
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Periodo</p>
          <select name="period" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5"
                  onchange="this.form.querySelector(\'[data-exp-day]\').classList.toggle(\'hidden\',this.value!==\'day\');this.form.querySelector(\'[data-exp-week]\').classList.toggle(\'hidden\',this.value!==\'week\');this.form.querySelector(\'[data-exp-month]\').classList.toggle(\'hidden\',this.value!==\'month\');this.form.querySelector(\'[data-exp-year]\').classList.toggle(\'hidden\',this.value!==\'year\');this.form.querySelector(\'[data-exp-range]\').classList.toggle(\'hidden\',this.value!==\'range\')">
            <option value="all">Todo / filtros actuales</option>
            <option value="day">Por día</option>
            <option value="week">Por semana</option>
            <option value="month">Por mes</option>
            <option value="year">Por año</option>
            <option value="range">Por rango de fechas</option>
          </select>
          <input data-exp-day type="date" name="day" value="' . date('Y-m-d') . '" class="hidden w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5">
          <input data-exp-week type="date" name="wday" value="' . date('Y-m-d') . '" title="Cualquier día de la semana a exportar" class="hidden w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5">
          <input data-exp-month type="month" name="month" value="' . date('Y-m') . '" class="hidden w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5">
          <input data-exp-year type="number" name="year" value="' . date('Y') . '" min="2000" max="2100" class="hidden w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5">
          <div data-exp-range class="hidden grid grid-cols-2 gap-1.5 mb-1.5">
            <input type="date" name="from" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]">
            <input type="date" name="to" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]">
          </div>
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5 mt-2">Formato</p>
          <div class="grid grid-cols-3 gap-1.5">
            <button name="format" value="csv" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[11.5px] font-semibold hover:bg-slate-50">CSV</button>
            <button name="format" value="xls" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[11.5px] font-semibold hover:bg-slate-50">Excel</button>
            <button name="format" value="pdf" class="px-2 py-1.5 rounded-lg border border-indigo-300 bg-indigo-50 text-indigo-700 text-[11.5px] font-semibold hover:bg-indigo-100">PDF</button>
          </div>
        </form>
      </div></div>';
}
