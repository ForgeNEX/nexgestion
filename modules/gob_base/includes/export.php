<?php
/**
 * CORREDURÍA · ExportService compartido (regla infraestructura §5).
 * Todos los módulos exportan por aquí — nunca duplicar lógica de export.
 *
 * Formatos:
 *   csv → ; separado, UTF-8 con BOM
 *   xls → tabla HTML con cabecera Excel (abre nativo en Excel/LibreOffice)
 *   pdf → HTML imprimible con marca de la correduría + window.print()
 *
 * Contrato con el router: la acción llama a gob_export_emit(...) y hace
 * `return;` (no-array) porque el body ya está emitido.
 */

require_once __DIR__ . '/../lib.php'; // lib de la suite (autocontenida)

/**
 * Emite el fichero y termina la respuesta de la acción.
 * $meta: ['title' => …, 'filters' => 'descripción filtros aplicados',
 *         'orientation' => 'portrait|landscape', 'extra_html' => bloque antes de la tabla]
 */
function gob_export_emit(string $format, string $filename, array $header, array $rows, array $meta = []): void {
    // Los exports grandes van por chunks aguas arriba; aquí solo emitimos.
    switch ($format) {
        case 'csv':
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8
            fputcsv($out, $header, ';', '"', '\\');
            foreach ($rows as $r) fputcsv($out, $r, ';', '"', '\\');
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
            echo gob_pdf_shell($meta['title'] ?? 'Listado', ($meta['extra_html'] ?? '') . $table, $meta);
            return;
    }
}

/**
 * Documento PDF-imprimible con la identidad de la correduría (regla UI §13):
 * logo/nombre/dirección desde Ajustes, fecha de generación, módulo, filtros
 * aplicados y numeración de páginas (CSS print).
 */
function gob_pdf_shell(string $title, string $bodyHtml, array $meta = []): string {
    // Sin fallback a un nombre de empresa de ejemplo: si Configuración > Datos de
    // empresa está vacío, el documento debe reflejarlo (no inventar una marca
    // real-sonante en un documento de cara al cliente).
    $brand   = (string)gob_setting_get('gob_empresa_nombre', gob_setting_get('brand_name', ''));
    $addr    = gob_setting_get('gob_empresa_direccion', gob_setting_get('brand_address', ''));
    $logoUrl = gob_setting_get('gob_empresa_logo_url', gob_setting_get('brand_logo_url', ''));
    $filters = (string)($meta['filters'] ?? '');
    $orient  = ($meta['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
    $brandLabel = $brand !== '' ? $brand : 'Empresa sin configurar';
    $logo = $logoUrl !== ''
        ? '<img src="' . s($logoUrl) . '" style="height:34px">'
        : '<div class="logo-box">' . s(mb_substr($brandLabel, 0, 1)) . '</div>';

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
          <div><div style="font-weight:700;font-size:13px">' . s($brandLabel) . '</div>
          <div style="color:#64748b;font-size:9.5px">' . s($addr) . '</div></div>
        </div>
        <div class="meta"><strong>' . s($title) . '</strong><br>
          Generado: ' . date('d/m/Y H:i') . '<br>Usuario: ' . s((string)($_SESSION['user_name'] ?? 'Admin')) . '</div>
      </header>
      <h1>' . s($title) . '</h1>'
      . ($filters !== '' ? '<div class="filters"><b>Filtros aplicados:</b> ' . s($filters) . '</div>' : '')
      . $bodyHtml
      . '<footer><span>' . s($brandLabel) . ' · Documento generado por NEXGestión CRM</span><span>' . date('d/m/Y H:i') . '</span></footer>
      <script>if(new URLSearchParams(location.search).get("autoprint")==="1"){window.addEventListener("load",function(){setTimeout(function(){window.print()},300)});}</script>
      </body></html>';
}

/**
 * Rango de fechas de los selectores de export "Por mes / Por año / Por rango /
 * Todo": lee period, month, year, from, to del request.
 * Devuelve [?string $from, ?string $to, string $desc].
 */
function gob_export_period(array $src): array {
    $period = (string)($src['period'] ?? 'all');
    switch ($period) {
        case 'month':
            $m = (string)($src['month'] ?? date('Y-m'));
            return [$m . '-01', date('Y-m-t', strtotime($m . '-01')), 'Mes ' . date('m/Y', strtotime($m . '-01'))];
        case 'year':
            $y = (string)($src['year'] ?? date('Y'));
            return [$y . '-01-01', $y . '-12-31', 'Año ' . $y];
        case 'range':
            $f = (string)($src['from'] ?? '') ?: null;
            $t = (string)($src['to'] ?? '') ?: null;
            return [$f, $t, 'Rango ' . gob_date_es($f) . ' – ' . gob_date_es($t)];
        default:
            return [null, null, 'Todos los registros'];
    }
}

/**
 * Menú Exportar ▾ estándar (CSV / Excel / PDF + periodo) como form POST
 * target=_blank: el attachment descarga sin navegar, el PDF abre pestaña.
 * $extraFields: hidden extra (p.ej. filtros actuales serializados).
 */
function gob_export_menu(string $actionUrl, array $extraFields = [], string $label = 'Exportar'): string {
    $hidden = '';
    foreach ($extraFields as $k => $v) {
        if (is_array($v)) { foreach ($v as $vv) $hidden .= '<input type="hidden" name="' . s($k) . '[]" value="' . s((string)$vv) . '">'; }
        else $hidden .= '<input type="hidden" name="' . s($k) . '" value="' . s((string)$v) . '">';
    }
    $id = 'exp' . substr(md5($actionUrl . json_encode($extraFields)), 0, 6);
    return '<div x-data="{open:false}" class="relative">
      <button type="button" @click="open=!open" @click.outside="open=false"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
        <i data-lucide="download" class="w-3.5 h-3.5"></i>' . s($label) . ' <i data-lucide="chevron-down" class="w-3 h-3"></i></button>
      <!-- Fondo y z-index EN LÍNEA: con solo las clases el panel se veía traslúcido
           sobre las tarjetas de KPI (el CSS compilado del core las reinterpreta). -->
      <div x-show="open" x-cloak x-transition
           style="background:#ffffff;z-index:340;box-shadow:0 12px 28px -6px rgba(15,23,42,.28)"
           class="absolute right-0 mt-1 w-64 bg-white rounded-xl border border-slate-200 shadow-xl z-50 p-3">
        <form id="' . $id . '" method="POST" action="' . s($actionUrl) . '" hx-boost="false" target="_blank">' . $hidden . '
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Periodo</p>
          <select name="period" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5"
                  onchange="this.form.querySelector(\'[data-exp-month]\').classList.toggle(\'hidden\',this.value!==\'month\');this.form.querySelector(\'[data-exp-year]\').classList.toggle(\'hidden\',this.value!==\'year\');this.form.querySelector(\'[data-exp-range]\').classList.toggle(\'hidden\',this.value!==\'range\')">
            <option value="all">Todo / filtros actuales</option>
            <option value="month">Por mes</option>
            <option value="year">Por año</option>
            <option value="range">Por rango de fechas</option>
          </select>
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
