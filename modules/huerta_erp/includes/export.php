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
 * Contrato con el router: la acción llama a hue_export_emit(...) y hace
 * `return;` (no-array) porque el body ya está emitido.
 */

require_once __DIR__ . '/helpers.php';

// ── XLSX real (OOXML), sin dependencias ─────────────────────────────────────
// Servir una tabla HTML con extensión .xls NO funciona: el usuario abre el
// fichero y ve el marcado literal («<table border="1">…») dentro de la celda A1.
// Depende de que Excel adivine el formato, y el BOM UTF-8 delante del <table
// impide justo ese sniffing. Aquí se genera un XLSX de verdad: el sandbox no
// trae ZipArchive ni PhpSpreadsheet, pero sí zlib, así que el contenedor ZIP se
// construye a mano (cabecera local + directorio central + EOCD).

if (!function_exists('hue_xml_esc')) {
    /** Escapa texto para XML; OOXML rechaza los caracteres de control. */
    function hue_xml_esc(string $v): string {
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? $v;
        return htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

if (!function_exists('hue_xlsx_col')) {
    /** Índice de columna (0) → letra de Excel (A, B, … AA). */
    function hue_xlsx_col(int $i): string {
        $s = ''; $i++;
        while ($i > 0) { $mod = ($i - 1) % 26; $s = chr(65 + $mod) . $s; $i = intdiv($i - 1 - $mod, 26); }
        return $s;
    }
}

if (!function_exists('hue_xlsx_numero')) {
    /**
     * ¿Es esta celda una cifra en formato es-ES («1.500,00 €», «12,50%», «-3,4»)?
     * Devuelve [valor, estilo] para escribirla como NÚMERO con su formato, de modo
     * que en Excel sume y ordene en vez de quedarse como texto; null si es texto.
     * El patrón es deliberadamente estrecho: los códigos («PRE-2026-0001»), las
     * fechas y los teléfonos no encajan y siguen yendo como texto.
     *
     * @return array{0:string,1:int}|null [número con punto decimal, id de estilo]
     */
    function hue_xlsx_numero(string $v): ?array {
        $v = trim($v);
        if ($v === '') return null;
        if (!preg_match('/^(-?\d{1,3}(?:\.\d{3})*|-?\d+)(,\d+)?\s*(€|%)?$/u', $v, $m)) return null;
        $entera  = str_replace('.', '', $m[1]);
        $decimal = isset($m[2]) && $m[2] !== '' ? substr($m[2], 1) : '';
        $sufijo  = $m[3] ?? '';
        if ($sufijo === '' && $decimal === '' && strlen($entera) > 15) return null; // ids largos: texto
        $num = $entera . ($decimal !== '' ? '.' . $decimal : '');
        if (!is_numeric($num)) return null;
        // 2 = euros, 3 = porcentaje (el valor se guarda tal cual, no /100), 4 = número
        $estilo = $sufijo === '€' ? 2 : ($sufijo === '%' ? 3 : 4);
        return [$num, $estilo];
    }
}

if (!function_exists('hue_zip_build')) {
    /**
     * Empaqueta ficheros en un ZIP mínimo.
     * @param array<string,string> $files ruta dentro del zip => contenido
     */
    function hue_zip_build(array $files): string {
        $local = ''; $central = ''; $offset = 0;
        $t = getdate();
        $dosTime = (($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2)) & 0xFFFF;
        $dosDate = ((($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday']) & 0xFFFF;

        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $uncompressed = strlen($data);
            $deflated = gzdeflate($data, 9);        // deflate crudo = método 8 del ZIP
            if ($deflated === false || strlen($deflated) >= $uncompressed) {
                $deflated = $data; $method = 0;     // sin ganancia: se almacena tal cual
            } else {
                $method = 8;
            }
            $compressed = strlen($deflated);

            $local .= "PK\x03\x04"
                . pack('v', 20) . pack('v', 0) . pack('v', $method)
                . pack('v', $dosTime) . pack('v', $dosDate)
                . pack('V', $crc) . pack('V', $compressed) . pack('V', $uncompressed)
                . pack('v', strlen($name)) . pack('v', 0)
                . $name . $deflated;

            $central .= "PK\x01\x02"
                . pack('v', 20) . pack('v', 20) . pack('v', 0) . pack('v', $method)
                . pack('v', $dosTime) . pack('v', $dosDate)
                . pack('V', $crc) . pack('V', $compressed) . pack('V', $uncompressed)
                . pack('v', strlen($name)) . pack('v', 0) . pack('v', 0)
                . pack('v', 0) . pack('v', 0) . pack('V', 32)
                . pack('V', $offset) . $name;

            $offset += 30 + strlen($name) + $compressed;
        }

        $n = count($files);
        return $local . $central . "PK\x05\x06"
            . pack('v', 0) . pack('v', 0) . pack('v', $n) . pack('v', $n)
            . pack('V', strlen($central)) . pack('V', $offset) . pack('v', 0);
    }
}

if (!function_exists('hue_xlsx_emit')) {
    /**
     * Emite una hoja XLSX con la cabecera en negrita e inmovilizada. Los valores
     * numéricos se escriben como número para que sumen y ordenen en Excel; el
     * resto como texto en línea (evita mantener sharedStrings).
     *
     * @param array<int,string>            $header cabeceras, en orden
     * @param array<int,array<int,mixed>>  $rows   filas con el mismo orden
     */
    function hue_xlsx_emit(string $filename, array $header, array $rows, string $hoja = 'Datos'): void {
        // No se tocan los buffers: igual que los demás formatos de este fichero,
        // la acción emite su cuerpo y devuelve no-array; del buffer se ocupa quien
        // la invoca. Vaciarlo aquí descartaría lo que el core ya hubiera escrito.
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        // Anchos aproximados al contenido real de cada columna.
        $sheet .= '<cols>';
        foreach (array_values($header) as $i => $h) {
            $max = mb_strlen((string) $h);
            foreach ($rows as $r) {
                $len = mb_strlen((string) (array_values($r)[$i] ?? ''));
                if ($len > $max) { $max = $len; }
            }
            $sheet .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="'
                    . min(60, max(10, $max + 2)) . '" customWidth="1"/>';
        }
        $sheet .= '</cols>';
        $sheet .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $sheet .= '<sheetData><row r="1">';
        foreach (array_values($header) as $i => $h) {
            $sheet .= '<c r="' . hue_xlsx_col($i) . '1" s="1" t="inlineStr"><is><t>' . hue_xml_esc((string) $h) . '</t></is></c>';
        }
        $sheet .= '</row>';

        $n = 1;
        foreach ($rows as $r) {
            $n++;
            $sheet .= '<row r="' . $n . '">';
            foreach (array_values($r) as $i => $v) {
                if ($v === '' || $v === null) { continue; } // celda vacía: no se escribe
                $ref = hue_xlsx_col($i) . $n;
                if (is_int($v) || is_float($v)) {
                    $sheet .= '<c r="' . $ref . '" s="4"><v>' . (string) $v . '</v></c>';
                } elseif (is_string($v) && ($num = hue_xlsx_numero($v)) !== null) {
                    $sheet .= '<c r="' . $ref . '" s="' . $num[1] . '"><v>' . $num[0] . '</v></c>';
                } else {
                    $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . hue_xml_esc((string) $v) . '</t></is></c>';
                }
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData></worksheet>';

        $nombreHoja = hue_xml_esc(mb_substr($hoja, 0, 31));

        $zip = hue_zip_build([
            '[Content_Types].xml' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="' . $nombreHoja . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
                . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
                . '<fills count="3"><fill><patternFill patternType="none"/></fill>'
                . '<fill><patternFill patternType="gray125"/></fill>'
                . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/><bgColor indexed="64"/></patternFill></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<numFmts count="3">'
                . '<numFmt numFmtId="164" formatCode="#,##0.00\\ &quot;€&quot;"/>'
                . '<numFmt numFmtId="165" formatCode="0.00&quot;%&quot;"/>'
                . '<numFmt numFmtId="166" formatCode="#,##0.##"/>'
                . '</numFmts>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
                . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
                . '</styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ]);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
        header('Content-Length: ' . strlen($zip));
        header('Cache-Control: max-age=0, must-revalidate');
        echo $zip;
    }
}

/**
 * Emite el fichero y termina la respuesta de la acción.
 * $meta: ['title' => …, 'filters' => 'descripción filtros aplicados',
 *         'orientation' => 'portrait|landscape', 'extra_html' => bloque antes de la tabla]
 */
function hue_export_emit(string $format, string $filename, array $header, array $rows, array $meta = []): void {
    // Los exports grandes van por chunks aguas arriba; aquí solo emitimos.
    switch ($format) {
        case 'csv':
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8
            // El 4.o/5.o argumento son explicitos: PHP 8.4 marca como obsoleto
            // omitir $escape y su valor por defecto cambiara en PHP 9.
            fputcsv($out, $header, ';', '"', '\\');
            foreach ($rows as $r) fputcsv($out, $r, ';', '"', '\\');
            fclose($out);
            return;

        // 'xls' y 'excel' se mantienen como alias: los enlaces y formularios ya
        // publicados siguen funcionando y ahora reciben un XLSX de verdad.
        case 'xls':
        case 'xlsx':
        case 'excel':
            hue_xlsx_emit($filename, $header, $rows, (string)($meta['title'] ?? 'Datos'));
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
            echo hue_pdf_shell($meta['title'] ?? 'Listado', ($meta['extra_html'] ?? '') . $table, $meta);
            return;
    }
}

/**
 * Documento PDF-imprimible con la identidad de la correduría (regla UI §13):
 * logo/nombre/dirección desde Ajustes, fecha de generación, módulo, filtros
 * aplicados y numeración de páginas (CSS print).
 */
function hue_pdf_shell(string $title, string $bodyHtml, array $meta = []): string {
    $brand   = hue_setting_get('hue_empresa_nombre', hue_setting_get('brand_name', 'Grupo Huerta ERP'));
    $addr    = hue_setting_get('hue_empresa_direccion', hue_setting_get('brand_address', ''));
    $logoUrl = hue_setting_get('hue_empresa_logo_url', hue_setting_get('brand_logo_url', ''));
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
          <div style="color:#64748b;font-size:9.5px">' . s($addr) . '</div></div>
        </div>
        <div class="meta"><strong>' . s($title) . '</strong><br>
          Generado: ' . date('d/m/Y H:i') . '<br>Usuario: ' . s((string)($_SESSION['user_name'] ?? 'Admin')) . '</div>
      </header>
      <h1>' . s($title) . '</h1>'
      . ($filters !== '' ? '<div class="filters"><b>Filtros aplicados:</b> ' . s($filters) . '</div>' : '')
      . $bodyHtml
      . '<footer><span>' . s($brand) . ' · Documento generado por NEXGestión CRM</span><span>' . date('d/m/Y H:i') . '</span></footer>
      <script>if(new URLSearchParams(location.search).get("autoprint")==="1"){window.addEventListener("load",function(){setTimeout(function(){window.print()},300)});}</script>
      </body></html>';
}

/**
 * Rango de fechas de los selectores de export "Por mes / Por año / Por rango /
 * Todo": lee period, month, year, from, to del request.
 * Devuelve [?string $from, ?string $to, string $desc].
 */
function hue_export_period(array $src): array {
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
            return [$f, $t, 'Rango ' . hue_date_es($f) . ' – ' . hue_date_es($t)];
        default:
            return [null, null, 'Todos los registros'];
    }
}

/**
 * Menú Exportar ▾ estándar (CSV / Excel / PDF + periodo) como form POST
 * target=_blank: el attachment descarga sin navegar, el PDF abre pestaña.
 * $extraFields: hidden extra (p.ej. filtros actuales serializados).
 */
function hue_export_menu(string $actionUrl, array $extraFields = [], string $label = 'Exportar'): string {
    $hidden = '';
    foreach ($extraFields as $k => $v) {
        if (is_array($v)) { foreach ($v as $vv) $hidden .= '<input type="hidden" name="' . s($k) . '[]" value="' . s((string)$vv) . '">'; }
        else $hidden .= '<input type="hidden" name="' . s($k) . '" value="' . s((string)$v) . '">';
    }
    $id = 'exp' . substr(md5($actionUrl . json_encode($extraFields)), 0, 6);
    return '<div x-data="{open:false}" class="relative">
      <button type="button" @click="open=!open" @click.outside="open=false"
              class="' . s(ui_button_classes('secondary', 'sm')) . '">
        <i data-lucide="download" class="w-3.5 h-3.5"></i>' . s($label) . ' <i data-lucide="chevron-down" class="w-3 h-3"></i></button>
      <div x-show="open" x-cloak x-transition
           class="absolute right-0 mt-1 w-64 bg-white rounded-xl border border-slate-200 shadow-xl z-50 p-3">
        <form id="' . $id . '" method="POST" action="' . s($actionUrl) . '" hx-boost="false" target="_blank">' . $hidden . '
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Periodo</p>
          <select name="period" class="' . s(ui_field_classes('select', 'sm')) . ' mb-1.5"
                  onchange="this.form.querySelector(\'[data-exp-month]\').classList.toggle(\'hidden\',this.value!==\'month\');this.form.querySelector(\'[data-exp-year]\').classList.toggle(\'hidden\',this.value!==\'year\');this.form.querySelector(\'[data-exp-range]\').classList.toggle(\'hidden\',this.value!==\'range\')">
            <option value="all">Todo / filtros actuales</option>
            <option value="month">Por mes</option>
            <option value="year">Por año</option>
            <option value="range">Por rango de fechas</option>
          </select>
          <input data-exp-month type="month" name="month" value="' . date('Y-m') . '" class="' . s(ui_field_classes('text', 'sm')) . ' hidden mb-1.5">
          <input data-exp-year type="number" name="year" value="' . date('Y') . '" min="2000" max="2100" class="' . s(ui_field_classes('text', 'sm')) . ' hidden mb-1.5">
          <div data-exp-range class="hidden grid grid-cols-2 gap-1.5 mb-1.5">
            <input type="date" name="from" class="' . s(ui_field_classes('text', 'sm')) . '">
            <input type="date" name="to" class="' . s(ui_field_classes('text', 'sm')) . '">
          </div>
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5 mt-2">Formato</p>
          <div class="grid grid-cols-3 gap-1.5">
            <button name="format" value="csv" class="' . s(ui_button_classes('secondary', 'sm')) . '">CSV</button>
            <button name="format" value="xls" class="' . s(ui_button_classes('secondary', 'sm')) . '">Excel</button>
            <button name="format" value="pdf" class="' . s(ui_button_classes('primary', 'sm')) . '">PDF</button>
          </div>
        </form>
      </div></div>';
}
