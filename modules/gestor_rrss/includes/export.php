<?php
// modules/gestor_rrss/includes/export.php — Exportaciones CSV/Excel y shell PDF imprimible.
// Las acciones que usan esto EMITEN su propio body y hacen `return;` (no array).

require_once __DIR__ . '/helpers.php';

/**
 * Emite un fichero tabular y corta. $formato: csv | xlsx (alias: xls, excel).
 * $rows = array de arrays asociativos; $headers opcional (clave => etiqueta).
 *
 * El Excel se genera como XLSX REAL (OOXML), no como HTML con extensión .xls:
 * ese truco depende de que la aplicación adivine el formato y falla — Excel,
 * Numbers y Sheets acaban metiendo todo el marcado en la celda A1.
 */
function gr_export_emit(string $filename, array $rows, ?array $headers = null, string $formato = 'csv'): void
{
    while (ob_get_level() > 0) { @ob_end_clean(); }
    if ($headers === null) {
        $headers = [];
        foreach (array_keys($rows[0] ?? []) as $k) { $headers[$k] = ucfirst(str_replace('_', ' ', $k)); }
    }
    if (in_array($formato, ['xlsx', 'xls', 'excel'], true)) {
        gr_xlsx_emit($filename, $rows, $headers);
        return; // gr_xlsx_emit hace exit
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_values($headers), ';');
    foreach ($rows as $r) {
        $line = [];
        foreach (array_keys($headers) as $k) { $line[] = (string) ($r[$k] ?? ''); }
        fputcsv($out, $line, ';');
    }
    fclose($out);
    exit;
}

// ── Generación de XLSX real (OOXML) ─────────────────────────────────────────
// El sandbox no trae ZipArchive ni PhpSpreadsheet, así que el contenedor ZIP se
// construye a mano (cabecera local + directorio central + EOCD) comprimiendo con
// zlib. El resultado es un .xlsx que Excel, Numbers y Sheets abren de forma
// nativa, con columnas reales y sin avisos de seguridad.

/** Escapa texto para XML (OOXML no admite caracteres de control). */
function gr_xml_esc(string $v): string
{
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? $v;
    return htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** Índice de columna (0) → letra de Excel (A, B, … AA). */
function gr_xlsx_col(int $i): string
{
    $s = '';
    $i++;
    while ($i > 0) {
        $mod = ($i - 1) % 26;
        $s = chr(65 + $mod) . $s;
        $i = intdiv($i - 1 - $mod, 26);
    }
    return $s;
}

/**
 * Empaqueta ficheros en un ZIP (formato mínimo, sin dependencias).
 * @param array<string,string> $files ruta dentro del zip => contenido
 */
function gr_zip_build(array $files): string
{
    $local = '';
    $central = '';
    $offset = 0;
    // Fecha/hora en formato DOS.
    $t = getdate();
    $dosTime = (($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2)) & 0xFFFF;
    $dosDate = ((($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday']) & 0xFFFF;

    foreach ($files as $name => $data) {
        $crc = crc32($data);
        $uncompressed = strlen($data);
        $deflated = gzdeflate($data, 9);          // deflate crudo = método 8 del ZIP
        if ($deflated === false || strlen($deflated) >= $uncompressed) {
            $deflated = $data;                     // sin ganancia: se almacena tal cual
            $method = 0;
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

/**
 * Emite una hoja de cálculo XLSX con una fila de cabecera en negrita y corta.
 * Los valores numéricos se escriben como números para que sumen y ordenen bien.
 */
function gr_xlsx_emit(string $filename, array $rows, array $headers, string $hoja = 'Datos'): void
{
    $cols = array_keys($headers);

    // ── hoja ──
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

    // anchos de columna aproximados al contenido
    $sheet .= '<cols>';
    foreach ($cols as $i => $k) {
        $max = mb_strlen((string) $headers[$k]);
        foreach ($rows as $r) {
            $len = mb_strlen((string) ($r[$k] ?? ''));
            if ($len > $max) { $max = $len; }
        }
        $sheet .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="'
                . min(60, max(10, $max + 2)) . '" customWidth="1"/>';
    }
    $sheet .= '</cols><sheetData>';

    // cabecera (estilo 1 = negrita con fondo)
    $sheet .= '<row r="1">';
    foreach ($cols as $i => $k) {
        $sheet .= '<c r="' . gr_xlsx_col($i) . '1" s="1" t="inlineStr"><is><t>'
                . gr_xml_esc((string) $headers[$k]) . '</t></is></c>';
    }
    $sheet .= '</row>';

    // datos
    $n = 1;
    foreach ($rows as $r) {
        $n++;
        $sheet .= '<row r="' . $n . '">';
        foreach ($cols as $i => $k) {
            $v = $r[$k] ?? '';
            $ref = gr_xlsx_col($i) . $n;
            if ($v === '' || $v === null) {
                continue; // celda vacía: no se escribe
            }
            if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^-?\d+(\.\d+)?$/', $v))) {
                $sheet .= '<c r="' . $ref . '"><v>' . (string) $v . '</v></c>';
            } else {
                $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
                        . gr_xml_esc((string) $v) . '</t></is></c>';
            }
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData></worksheet>';

    $nombreHoja = gr_xml_esc(mb_substr($hoja, 0, 31));

    $files = [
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
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF4F46E5"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
            . '</styleSheet>',

        'xl/worksheets/sheet1.xml' => $sheet,
    ];

    $zip = gr_zip_build($files);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Content-Length: ' . strlen($zip));
    header('Cache-Control: max-age=0, must-revalidate');
    echo $zip;
    exit;
}

/**
 * Documento HTML standalone imprimible (informe "PDF"). Emite y corta.
 * Los enlaces que abren esto llevan SIEMPRE hx-boost="false" target="_blank".
 */
function gr_pdf_shell(string $titulo, string $bodyHtml, ?array $marca = null): void
{
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: text/html; charset=utf-8');
    $p = s($marca['color_primario'] ?? '#4f46e5');
    $sec = s($marca['color_secundario'] ?? '#0ea5e9');
    $sub = $marca ? s(($marca['cliente_nombre'] ?? '') . ' · ' . $marca['nombre']) : 'Vista de agencia';
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>' . s($titulo) . '</title><style>
        body{font-family:system-ui,-apple-system,sans-serif;color:#1e293b;margin:0;padding:32px;max-width:960px;margin:0 auto}
        .gr-head{background:linear-gradient(100deg,' . $p . ',' . $sec . ');color:#fff;border-radius:14px;padding:20px 24px;margin-bottom:24px}
        h1{font-size:22px;margin:0} .gr-sub{opacity:.85;font-size:13px;margin-top:4px}
        table{width:100%;border-collapse:collapse;font-size:13px;margin:12px 0}
        th{text-align:left;background:#f1f5f9;padding:8px}td{padding:8px;border-bottom:1px solid #e2e8f0}
        h2{font-size:16px;margin:24px 0 8px}.muted{color:#64748b;font-size:12px}
        @media print{.no-print{display:none}}
    </style></head><body>';
    echo '<div class="gr-head"><h1>' . s($titulo) . '</h1><div class="gr-sub">' . $sub . ' · ' . date('d/m/Y H:i') . '</div></div>';
    echo $bodyHtml;
    echo '<p class="muted">Generado por NEXGESTION · Gestor de Redes Sociales</p>';
    echo '<script>window.print && setTimeout(function(){window.print()},400)</script></body></html>';
    exit;
}
