<?php

declare(strict_types=1);

namespace App\Reports;

use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ReportExportService
{
    public static function emit(ReportResult $result, string $format, string $filename, string $title = 'Informe'): void
    {
        $format = strtolower(trim($format));
        if ($format === 'xls') {
            $format = 'xlsx';
        }
        if (!in_array($format, ['csv', 'xlsx', 'pdf'], true)) {
            $format = 'csv';
        }

        $filename = self::safeFilename($filename);
        $columns = $result->columns();
        $rows = $result->rows();
        $headers = array_map(static fn (array $column): string => (string) ($column['label'] ?? $column['key'] ?? ''), $columns);

        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($output, self::rowValues($columns, $row), ';');
            }
            fclose($output);
            return;
        }

        if ($format === 'xlsx') {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(substr($title, 0, 31));
            $sheet->fromArray([$headers], null, 'A1');
            $rowNumber = 2;
            foreach ($rows as $row) {
                $sheet->fromArray([self::rowValues($columns, $row)], null, 'A' . $rowNumber);
                $rowNumber++;
            }
            foreach (range(1, max(1, count($headers))) as $columnIndex) {
                $sheet->getColumnDimensionByColumn($columnIndex)->setAutoSize(true);
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
            (new Xlsx($spreadsheet))->save('php://output');
            return;
        }

        $html = self::htmlTable($columns, $rows, $title, $result->meta());
        if (class_exists(Dompdf::class)) {
            $dompdf = new Dompdf();
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            $dompdf->stream($filename . '.pdf', ['Attachment' => true]);
            return;
        }

        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.html"');
        echo $html;
    }

    private static function safeFilename(string $filename): string
    {
        $filename = preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim($filename)) ?: 'informe';
        return trim($filename, '-') !== '' ? trim($filename, '-') : 'informe';
    }

    private static function rowValues(array $columns, array $row): array
    {
        return array_map(static function (array $column) use ($row): string {
            $value = $row[$column['key'] ?? ''] ?? '';
            if (is_float($value)) {
                return number_format($value, 1, ',', '.');
            }
            return is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $columns);
    }

    private static function htmlTable(array $columns, array $rows, string $title, array $meta): string
    {
        $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $html = '<!doctype html><html lang="es"><head><meta charset="utf-8"><style>body{font-family:Arial,sans-serif;font-size:10px;color:#172033}h1{font-size:18px}p{color:#667085}table{width:100%;border-collapse:collapse}th{background:#172033;color:#fff;text-align:left;padding:6px}td{border-bottom:1px solid #dfe3ea;padding:5px}tr:nth-child(even){background:#f6f8fb}</style></head><body>';
        $html .= '<h1>' . $escape($title) . '</h1><p>Generado: ' . $escape($meta['generated_at'] ?? date('c')) . '</p><table><thead><tr>';
        foreach ($columns as $column) {
            $html .= '<th>' . $escape($column['label'] ?? $column['key'] ?? '') . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach (self::rowValues($columns, $row) as $value) {
                $html .= '<td>' . $escape($value) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></body></html>';
    }
}
