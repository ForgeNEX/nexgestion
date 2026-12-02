<?php
/**
 * whatsapp · Helper de exportación (CSV / Excel / PDF), autocontenido.
 * Mismo contrato que proveedores/inventario para que todos los módulos
 * entreguen exports con el mismo aspecto (no se comparte código entre módulos).
 *
 * nx_export_emit(string $formato, string $titulo, array $cabecera,
 *                array $filas, string $nombreBase, string $subtitulo = ''): void
 *   - $formato: 'csv' | 'excel' | 'pdf' (otro valor → csv)
 *   - $filas: lista de arrays escalares alineados con $cabecera
 *   Emite el cuerpo completo y hace exit (contrato de acciones con body propio).
 */

if (!function_exists('nx_export_emit')) {
    function nx_export_emit(string $formato, string $titulo, array $cabecera, array $filas, string $nombreBase, string $subtitulo = ''): void {
        $formato = strtolower($formato);
        if (!in_array($formato, ['csv', 'excel', 'pdf'], true)) $formato = 'csv';
        $nombreBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $nombreBase) . '_' . date('Ymd_His');

        if ($formato === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $nombreBase . '.csv"');
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, $cabecera, ';', '"', '\\');
            foreach ($filas as $f) fputcsv($out, array_map(fn($c) => (string)$c, $f), ';', '"', '\\');
            fclose($out);
            exit;
        }

        $tabla = '<table border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:11px;width:100%">';
        $tabla .= '<thead><tr style="background:#0f172a;color:#fff">';
        foreach ($cabecera as $h) $tabla .= '<th style="padding:6px;text-align:left">' . htmlspecialchars((string)$h, ENT_QUOTES) . '</th>';
        $tabla .= '</tr></thead><tbody>';
        foreach ($filas as $i => $f) {
            $tabla .= '<tr style="background:' . ($i % 2 ? '#f1f5f9' : '#ffffff') . '">';
            foreach ($f as $c) $tabla .= '<td style="padding:5px">' . htmlspecialchars((string)$c, ENT_QUOTES) . '</td>';
            $tabla .= '</tr>';
        }
        $tabla .= '</tbody></table>';

        if ($formato === 'excel') {
            // XLSX REAL (OOXML). No se sirve HTML con extensión .xls: Excel/Numbers/Sheets
            // acaban metiendo todo el marcado en la celda A1 (bug documentado en otros módulos).
            wa_xlsx_emit($nombreBase, $cabecera, $filas, mb_substr($titulo, 0, 31));
            exit;
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>' . htmlspecialchars($titulo, ENT_QUOTES) . '</title>'
           . '<style>@media print{.no-print{display:none}@page{size:A4 landscape;margin:12mm}}'
           . 'body{font-family:Arial,sans-serif;color:#0f172a;margin:24px}h1{font-size:18px;margin:0 0 4px}'
           . '.meta{color:#64748b;font-size:11px;margin-bottom:14px}'
           . '.no-print button{padding:8px 16px;border-radius:6px;border:1px solid #cbd5e1;background:#0f172a;color:#fff;cursor:pointer;font-size:12px}</style></head><body>'
           . '<div class="no-print" style="margin-bottom:14px;display:flex;gap:8px;align-items:center">'
           . '<button onclick="window.print()">🖨 Imprimir / Guardar como PDF</button>'
           . '<span style="color:#64748b;font-size:11px">Usa «Guardar como PDF» en el destino de impresión.</span></div>'
           . '<h1>' . htmlspecialchars($titulo, ENT_QUOTES) . '</h1>'
           . '<p class="meta">NEXGESTION · ' . ($subtitulo !== '' ? htmlspecialchars($subtitulo, ENT_QUOTES) . ' · ' : '')
           . 'Generado el ' . date('d/m/Y H:i') . ' · ' . count($filas) . ' registro(s)</p>'
           . $tabla
           . '<script>window.addEventListener("load",function(){setTimeout(function(){window.print()},350)});</script>'
           . '</body></html>';
        exit;
    }

    function nx_export_periodo(array $post, string $desdeActivo = '', string $hastaActivo = ''): array {
        $periodo = trim($post['periodo'] ?? 'activo');
        if ($periodo === 'mes') {
            $m = max(1, min(12, (int)($post['periodo_mes_m'] ?? date('n'))));
            $y = max(2000, min(2100, (int)($post['periodo_mes_y'] ?? date('Y'))));
            $d = sprintf('%04d-%02d-01', $y, $m);
            return [$d, date('Y-m-t', strtotime($d))];
        }
        if ($periodo === 'anyo') {
            $y = max(2000, min(2100, (int)($post['periodo_anyo'] ?? date('Y'))));
            return [$y . '-01-01', $y . '-12-31'];
        }
        if ($periodo === 'rango') {
            return [trim($post['periodo_desde'] ?? ''), trim($post['periodo_hasta'] ?? '')];
        }
        if ($periodo === 'todo') return ['', ''];
        return [$desdeActivo, $hastaActivo];
    }

    /** PDF de una sola conversación con burbujas (usado por inbox_export_chat.php). */
    function wa_export_conversacion_pdf(string $titulo, string $subtitulo, array $mensajesHtml): void {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>' . htmlspecialchars($titulo, ENT_QUOTES) . '</title>'
           . '<style>@media print{.no-print{display:none}@page{size:A4;margin:14mm}}'
           . 'body{font-family:Arial,sans-serif;color:#0f172a;margin:24px;background:#e5ded6}'
           . 'h1{font-size:18px;margin:0 0 4px}.meta{color:#475569;font-size:11px;margin-bottom:16px}'
           . '.hilo{max-width:640px}.sep{text-align:center;color:#64748b;font-size:11px;margin:14px 0}'
           . '.burbuja{max-width:78%;padding:8px 12px;border-radius:9px;margin-bottom:8px;font-size:13px;line-height:1.4;box-shadow:0 1px 1px rgba(0,0,0,.08)}'
           . '.in{background:#fff;margin-right:auto}.out{background:#d9fdd3;margin-left:auto}'
           . '.meta-msg{font-size:10px;color:#64748b;margin-top:3px;text-align:right}'
           . '.no-print button{padding:8px 16px;border-radius:6px;border:1px solid #cbd5e1;background:#0f172a;color:#fff;cursor:pointer;font-size:12px}</style></head><body>'
           . '<div class="no-print" style="margin-bottom:14px"><button onclick="window.print()">🖨 Imprimir / Guardar como PDF</button></div>'
           . '<h1>' . htmlspecialchars($titulo, ENT_QUOTES) . '</h1>'
           . '<p class="meta">' . htmlspecialchars($subtitulo, ENT_QUOTES) . ' · Generado el ' . date('d/m/Y H:i') . '</p>'
           . '<div class="hilo">' . implode('', $mensajesHtml) . '</div>'
           . '<script>window.addEventListener("load",function(){setTimeout(function(){window.print()},350)});</script>'
           . '</body></html>';
        exit;
    }
}

// ── XLSX real (OOXML) sin dependencias: el ZIP se construye a mano con zlib ──
if (!function_exists('wa_xml_esc')) {
    /** Escapa texto para XML (OOXML rechaza caracteres de control). */
    function wa_xml_esc(string $v): string {
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? $v;
        return htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
if (!function_exists('wa_xlsx_col')) {
    /** Índice de columna (0) → letra Excel (A, B, … AA). */
    function wa_xlsx_col(int $i): string {
        $s = ''; $i++;
        while ($i > 0) { $mod = ($i - 1) % 26; $s = chr(65 + $mod) . $s; $i = intdiv($i - 1 - $mod, 26); }
        return $s;
    }
}
if (!function_exists('wa_zip_build')) {
    /** @param array<string,string> $files ruta dentro del zip => contenido */
    function wa_zip_build(array $files): string {
        $local = ''; $central = ''; $offset = 0;
        $t = getdate();
        $dosTime = (($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2)) & 0xFFFF;
        $dosDate = ((($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday']) & 0xFFFF;
        foreach ($files as $name => $data) {
            $crc = crc32($data); $uncompressed = strlen($data);
            $deflated = gzdeflate($data, 9);
            if ($deflated === false || strlen($deflated) >= $uncompressed) { $deflated = $data; $method = 0; } else { $method = 8; }
            $compressed = strlen($deflated);
            $local .= "PK\x03\x04" . pack('v', 20) . pack('v', 0) . pack('v', $method) . pack('v', $dosTime) . pack('v', $dosDate)
                . pack('V', $crc) . pack('V', $compressed) . pack('V', $uncompressed) . pack('v', strlen($name)) . pack('v', 0) . $name . $deflated;
            $central .= "PK\x01\x02" . pack('v', 20) . pack('v', 20) . pack('v', 0) . pack('v', $method) . pack('v', $dosTime) . pack('v', $dosDate)
                . pack('V', $crc) . pack('V', $compressed) . pack('V', $uncompressed) . pack('v', strlen($name)) . pack('v', 0) . pack('v', 0)
                . pack('v', 0) . pack('v', 0) . pack('V', 32) . pack('V', $offset) . $name;
            $offset += 30 + strlen($name) + $compressed;
        }
        $n = count($files);
        return $local . $central . "PK\x05\x06" . pack('v', 0) . pack('v', 0) . pack('v', $n) . pack('v', $n)
            . pack('V', strlen($central)) . pack('V', $offset) . pack('v', 0);
    }
}
if (!function_exists('wa_xlsx_emit')) {
    /** Emite un .xlsx con cabecera en negrita; números como números. Hace exit. */
    function wa_xlsx_emit(string $nombreBase, array $cabecera, array $filas, string $hoja = 'Datos'): void {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        $cabecera = array_values($cabecera);
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>';
        foreach ($cabecera as $i => $h) {
            $max = mb_strlen((string) $h);
            foreach ($filas as $r) { $len = mb_strlen((string) (array_values($r)[$i] ?? '')); if ($len > $max) $max = $len; }
            $sheet .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min(60, max(10, $max + 2)) . '" customWidth="1"/>';
        }
        $sheet .= '</cols><sheetData><row r="1">';
        foreach ($cabecera as $i => $h) {
            $sheet .= '<c r="' . wa_xlsx_col($i) . '1" s="1" t="inlineStr"><is><t>' . wa_xml_esc((string) $h) . '</t></is></c>';
        }
        $sheet .= '</row>';
        $n = 1;
        foreach ($filas as $r) {
            $n++; $sheet .= '<row r="' . $n . '">';
            foreach (array_values($r) as $i => $v) {
                if ($v === '' || $v === null) continue;
                $ref = wa_xlsx_col($i) . $n;
                if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^-?\d+(\.\d+)?$/', $v))) {
                    $sheet .= '<c r="' . $ref . '"><v>' . (string) $v . '</v></c>';
                } else {
                    $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . wa_xml_esc((string) $v) . '</t></is></c>';
                }
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData></worksheet>';
        $nombreHoja = wa_xml_esc(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', mb_substr($hoja !== '' ? $hoja : 'Datos', 0, 31)) ?: 'Datos');
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="' . $nombreHoja . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
                . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
                . '<fill><patternFill patternType="solid"><fgColor rgb="FF128C7E"/><bgColor indexed="64"/></patternFill></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];
        $zip = wa_zip_build($files);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nombreBase . '.xlsx"');
        header('Content-Length: ' . strlen($zip));
        header('Cache-Control: max-age=0, must-revalidate');
        echo $zip;
        exit;
    }
}
