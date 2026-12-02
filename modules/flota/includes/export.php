<?php
/**
 * FLOTA · ExportService compartido (regla infraestructura §5).
 * Todos los módulos exportan por aquí — nunca duplicar lógica de export.
 *
 * Formatos:
 *   csv → ; separado, UTF-8 con BOM
 *   xls → XLSX real (OOXML+ZIP, sin dependencias — ver fl_xlsx_emit). Servir
 *         una tabla HTML con extensión .xls falla en Excel/Numbers modernos:
 *         el fichero se abre como texto plano y todo el marcado aparece
 *         literal dentro de la celda A1.
 *   pdf → HTML imprimible con marca de la correduría + window.print()
 *
 * Contrato con el router: la acción llama a fl_export_emit(...) y hace
 * `return;` (no-array) porque el body ya está emitido.
 */

require_once __DIR__ . '/helpers.php';

/**
 * Emite el fichero y termina la respuesta de la acción.
 * $meta: ['title' => …, 'filters' => 'descripción filtros aplicados',
 *         'orientation' => 'portrait|landscape', 'extra_html' => bloque antes de la tabla]
 */
function fl_export_emit(string $format, string $filename, array $header, array $rows, array $meta = []): void {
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
            fl_xlsx_emit($filename, $header, $rows);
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
            echo fl_pdf_shell($meta['title'] ?? 'Listado', ($meta['extra_html'] ?? '') . $table, $meta);
            return;
    }
}

/**
 * Letra(s) de columna XLSX 0-based: 0→A, 25→Z, 26→AA…
 */
function fl_xlsx_col(int $i): string {
    $i++; $s = '';
    while ($i > 0) {
        $i--;
        $s = chr(65 + ($i % 26)) . $s;
        $i = intdiv($i, 26);
    }
    return $s;
}

/** Escapa para XML y elimina caracteres de control (OOXML los rechaza y corrompe el fichero). */
function fl_xlsx_esc(string $s): string {
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? $s;
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * Construye un ZIP a mano (PK local + directorio central + EOCD) con
 * gzdeflate crudo (método 8; si no gana tamaño, se almacena sin comprimir).
 * Sin ZipArchive: solo depende de zlib.
 */
function fl_zip_build(array $files): string {
    $local = ''; $central = ''; $offset = 0; $count = 0;
    $dosTime = pack('v', ((int)date('H') << 11) | ((int)date('i') << 5) | intdiv((int)date('s'), 2));
    $dosDate = pack('v', (((int)date('Y') - 1980) << 9) | ((int)date('n') << 5) | (int)date('j'));
    foreach ($files as $name => $data) {
        $count++;
        $crc = crc32($data);
        $uncompressedSize = strlen($data);
        $compressed = (string)gzdeflate($data, 9);
        $method = 8;
        if (strlen($compressed) >= $uncompressedSize) { $compressed = $data; $method = 0; }
        $compressedSize = strlen($compressed);
        $nameLen = strlen($name);

        $localHeader = "PK\x03\x04" . pack('v', 20) . pack('v', 0) . pack('v', $method) . $dosTime . $dosDate
            . pack('V', $crc) . pack('V', $compressedSize) . pack('V', $uncompressedSize)
            . pack('v', $nameLen) . pack('v', 0) . $name;
        $local .= $localHeader . $compressed;

        $central .= "PK\x01\x02" . pack('v', 20) . pack('v', 20) . pack('v', 0) . pack('v', $method) . $dosTime . $dosDate
            . pack('V', $crc) . pack('V', $compressedSize) . pack('V', $uncompressedSize)
            . pack('v', $nameLen) . pack('v', 0) . pack('v', 0) . pack('v', 0) . pack('v', 0)
            . pack('V', 0) . pack('V', $offset) . $name;

        $offset += strlen($localHeader) + $compressedSize;
    }
    $eocd = "PK\x05\x06" . pack('v', 0) . pack('v', 0) . pack('v', $count) . pack('v', $count)
        . pack('V', strlen($central)) . pack('V', $offset) . pack('v', 0);
    return $local . $central . $eocd;
}

/**
 * Emite un XLSX real (una hoja) con cabecera en negrita sobre fondo oscuro.
 * Los valores puramente numéricos (enteros/decimales, sin separadores ni
 * sufijos) van como <v> para que Excel los ordene/sume; el resto (fechas,
 * importes ya formateados, matrículas…) va como texto inline.
 */
function fl_xlsx_emit(string $filename, array $headers, array $rows, string $sheet = 'Hoja1'): void {
    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

    $rIdx = 1;
    $sheetXml .= '<row r="' . $rIdx . '">';
    foreach (array_values($headers) as $i => $h) {
        $sheetXml .= '<c r="' . fl_xlsx_col($i) . $rIdx . '" t="inlineStr" s="1"><is><t>' . fl_xlsx_esc((string)$h) . '</t></is></c>';
    }
    $sheetXml .= '</row>';

    foreach ($rows as $row) {
        $rIdx++;
        $sheetXml .= '<row r="' . $rIdx . '">';
        foreach (array_values($row) as $i => $v) {
            $v = (string)$v;
            if ($v === '') continue; // huecos: no rompe alineación porque cada <c> lleva su r="" explícito.
            $col = fl_xlsx_col($i);
            if (preg_match('/^-?\d+(\.\d+)?$/', $v)) {
                $sheetXml .= '<c r="' . $col . $rIdx . '"><v>' . $v . '</v></c>';
            } else {
                $sheetXml .= '<c r="' . $col . $rIdx . '" t="inlineStr"><is><t>' . fl_xlsx_esc($v) . '</t></is></c>';
            }
        }
        $sheetXml .= '</row>';
    }
    $sheetXml .= '</sheetData></worksheet>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . fl_xlsx_esc($sheet) . '" sheetId="1" r:id="rId1"/></sheets></workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '</Relationships>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="2"><font><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
        . '</styleSheet>';

    $zip = fl_zip_build([
        '[Content_Types].xml'        => $contentTypes,
        '_rels/.rels'                => $rootRels,
        'xl/workbook.xml'            => $workbook,
        'xl/_rels/workbook.xml.rels' => $workbookRels,
        'xl/styles.xml'              => $styles,
        'xl/worksheets/sheet1.xml'   => $sheetXml,
    ]);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Content-Length: ' . strlen($zip));
    echo $zip;
}

/**
 * Documento PDF-imprimible con la identidad de la correduría (regla UI §13):
 * logo/nombre/dirección desde Ajustes, fecha de generación, módulo, filtros
 * aplicados y numeración de páginas (CSS print).
 */
function fl_pdf_shell(string $title, string $bodyHtml, array $meta = []): string {
    $brand   = fl_setting_get('fl_empresa_nombre', fl_setting_get('brand_name', 'Flota · Compraventa de vehículos'));
    $addr    = fl_setting_get('fl_empresa_direccion', fl_setting_get('brand_address', ''));
    // Ojo: la clave es fl_empresa_logo_url (aquí había un typo «lofl_url»
    // heredado de un sed entre módulos: el logo nunca salía en los PDF).
    $logoUrl = fl_setting_get('fl_empresa_logo_url', fl_setting_get('brand_logo_url', ''));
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
          Generado: ' . fl_now('d/m/Y H:i') . '<br>Usuario: ' . s((string)($_SESSION['user_name'] ?? 'Admin')) . '</div>
      </header>
      <h1>' . s($title) . '</h1>'
      . ($filters !== '' ? '<div class="filters"><b>Filtros aplicados:</b> ' . s($filters) . '</div>' : '')
      . $bodyHtml
      . '<footer><span>' . s($brand) . ' · Documento generado por NEXGestión CRM</span><span>' . fl_now('d/m/Y H:i') . '</span></footer>
      <script>if(new URLSearchParams(location.search).get("autoprint")==="1"){window.addEventListener("load",function(){setTimeout(function(){window.print()},300)});}</script>
      </body></html>';
}

/**
 * Rango de fechas de los selectores de export "Por mes / Por año / Por rango /
 * Todo": lee period, month, year, from, to del request.
 * Devuelve [?string $from, ?string $to, string $desc].
 */
function fl_export_period(array $src): array {
    $period = (string)($src['period'] ?? 'all');
    switch ($period) {
        case 'month':
            $m = (string)($src['month'] ?? fl_now('Y-m'));
            return [$m . '-01', date('Y-m-t', strtotime($m . '-01')), 'Mes ' . date('m/Y', strtotime($m . '-01'))];
        case 'year':
            $y = (string)($src['year'] ?? fl_now('Y'));
            return [$y . '-01-01', $y . '-12-31', 'Año ' . $y];
        case 'range':
            $f = (string)($src['from'] ?? '') ?: null;
            $t = (string)($src['to'] ?? '') ?: null;
            return [$f, $t, 'Rango ' . fl_date_es($f) . ' – ' . fl_date_es($t)];
        default:
            return [null, null, 'Todos los registros'];
    }
}

/**
 * Menú Exportar ▾ estándar (CSV / Excel / PDF + periodo) como form POST
 * target=_blank: el attachment descarga sin navegar, el PDF abre pestaña.
 * $extraFields: hidden extra (p.ej. filtros actuales serializados).
 */
function fl_export_menu(string $actionUrl, array $extraFields = [], string $label = 'Exportar'): string {
    $hidden = '';
    foreach ($extraFields as $k => $v) {
        if (is_array($v)) { foreach ($v as $vv) $hidden .= '<input type="hidden" name="' . s($k) . '[]" value="' . s((string)$vv) . '">'; }
        else $hidden .= '<input type="hidden" name="' . s($k) . '" value="' . s((string)$v) . '">';
    }
    $id = 'exp' . substr(md5($actionUrl . json_encode($extraFields)), 0, 6);
    // El panel NO se anima ni depende de Alpine y, al abrirse, se traslada a
    // <body> (controlador fl-pop de fl_shared_js): dentro de la cabecera heredaba
    // la opacidad de las animaciones del shell (AutoAnimate/Motion One dejan
    // animaciones WAAPI en los contenedores) y se veía translúcido aunque su
    // propio opacity fuese 1 y el z-index correcto. Fuera de ese subárbol no
    // hay ancestro que lo pueda transparentar ni recortar.
    return '<div class="fl-pop relative" style="position:relative">
      <button type="button" data-fl-pop-btn aria-haspopup="true" aria-expanded="false"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
        <i data-lucide="download" class="w-3.5 h-3.5"></i>' . s($label) . ' <i data-lucide="chevron-down" class="w-3 h-3"></i></button>
      <div data-fl-pop-panel hidden
           class="fl-pop-panel w-64 rounded-xl border border-slate-200 shadow-xl p-3">
        <form id="' . $id . '" method="POST" action="' . s($actionUrl) . '" hx-boost="false" target="_blank">' . $hidden . '
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Periodo</p>
          <select name="period" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5"
                  onchange="this.form.querySelector(\'[data-exp-month]\').classList.toggle(\'hidden\',this.value!==\'month\');this.form.querySelector(\'[data-exp-year]\').classList.toggle(\'hidden\',this.value!==\'year\');this.form.querySelector(\'[data-exp-range]\').classList.toggle(\'hidden\',this.value!==\'range\')">
            <option value="all">Todo / filtros actuales</option>
            <option value="month">Por mes</option>
            <option value="year">Por año</option>
            <option value="range">Por rango de fechas</option>
          </select>
          <input data-exp-month type="month" name="month" value="' . fl_now('Y-m') . '" class="hidden w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5">
          <input data-exp-year type="number" name="year" value="' . fl_now('Y') . '" min="2000" max="2100" class="hidden w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px] mb-1.5">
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
