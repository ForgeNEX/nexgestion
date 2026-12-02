<?php
/**
 * NEXGESTION · Helper compartido de exportación (CSV / Excel / PDF).
 * Usado por los exports de los módulos Proveedores e Inventario para que
 * todos los listados entreguen los mismos formatos con el mismo aspecto.
 *
 * nx_export_emit(string $formato, string $titulo, array $cabecera,
 *                array $filas, string $nombreBase, string $subtitulo = ''): never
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
            fputcsv($out, $cabecera, ';');
            foreach ($filas as $f) fputcsv($out, array_map(fn($c) => (string)$c, $f), ';');
            fclose($out);
            exit;
        }

        // Tabla HTML compartida por Excel y PDF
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
            header('Content-Type: application/vnd.ms-excel; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $nombreBase . '.xls"');
            echo "\xEF\xBB\xBF";
            echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8">'
               . '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet>'
               . '<x:Name>Export</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions>'
               . '</x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head><body>';
            echo '<h3>' . htmlspecialchars($titulo, ENT_QUOTES) . ($subtitulo !== '' ? ' · ' . htmlspecialchars($subtitulo, ENT_QUOTES) : '') . '</h3>';
            echo $tabla;
            echo '</body></html>';
            exit;
        }

        // PDF: vista imprimible con diálogo de impresión automático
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

    /**
     * Resuelve el rango de fechas del panel de export estándar
     * (periodo: activo | mes | anyo | rango | todo) → [desde, hasta] ('' = sin límite).
     */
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
}
