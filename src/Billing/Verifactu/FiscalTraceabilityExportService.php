<?php

declare(strict_types=1);

namespace App\Billing\Verifactu;

use PDO;
use RuntimeException;
use ZipArchive;

final class FiscalTraceabilityExportService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Creates a portable, read-only inspection dossier from the immutable ledger.
     *
     * @return array{path:string,filename:string,record_count:int}
     */
    public function createInspectionZip(): array
    {
        $records = $this->loadRecords();
        $temp = tempnam(sys_get_temp_dir(), 'nex-fiscal-');
        if ($temp === false) {
            throw new RuntimeException('No se pudo reservar un archivo temporal para el expediente fiscal.');
        }
        @unlink($temp);
        $zipPath = $temp . '.zip';
        $zip = $this->openZip($zipPath);

        try {
            $manifestRecords = [];
            foreach ($records as $record) {
                $sequence = str_pad((string) ((int) $record['sequence_no']), 8, '0', STR_PAD_LEFT);
                $xmlPath = 'records/' . $sequence . '-' . $this->safeName((string) $record['document_number']) . '.xml';
                $xml = (string) $record['record_xml'];
                $zip->addFromString($xmlPath, $xml);

                $submissionPath = null;
                $submissionPayload = trim((string) ($record['response_payload_json'] ?? ''));
                if ($submissionPayload !== '' || trim((string) ($record['request_xml'] ?? '')) !== '') {
                    $submissionPath = 'submissions/' . $sequence . '-' . $this->safeName((string) $record['document_number']) . '.json';
                    $submission = [
                        'request_xml_sha256' => trim((string) ($record['request_xml'] ?? '')) !== '' ? hash('sha256', (string) $record['request_xml']) : null,
                        'response_status' => $record['response_status'] ?? null,
                        'response_csv' => $record['response_csv'] ?? null,
                        'response_payload' => $this->decodeJson($submissionPayload),
                        'submitted_at' => $record['submitted_at'] ?? null,
                    ];
                    $zip->addFromString($submissionPath, $this->json($submission));
                }

                $manifestRecords[] = [
                    'sequence_no' => (int) $record['sequence_no'],
                    'record_type' => (string) $record['record_type'],
                    'document_number' => (string) $record['document_number'],
                    'document_issue_date' => (string) $record['document_issue_date'],
                    'taxpayer_tax_id' => (string) $record['taxpayer_tax_id'],
                    'sif_id' => (string) $record['sif_id'],
                    'installation_number' => (string) $record['installation_number'],
                    'previous_hash' => $record['previous_hash'] ?: null,
                    'record_hash' => (string) $record['record_hash'],
                    'hash_generated_at' => (string) $record['hash_generated_at'],
                    'record_xml_path' => $xmlPath,
                    'record_xml_sha256' => hash('sha256', $xml),
                    'submission_path' => $submissionPath,
                ];
            }

            $zip->addFromString('manifest.json', $this->json([
                'format' => 'nexgestion-fiscal-traceability/v1',
                'generated_at' => gmdate('c'),
                'purpose' => 'Expediente de consulta de trazabilidad fiscal. No sustituye las obligaciones de remisión del SIF.',
                'record_count' => count($manifestRecords),
                'records' => $manifestRecords,
            ]));
            $zip->close();
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($zipPath);
            throw $e;
        }

        return [
            'path' => $zipPath,
            'filename' => 'expediente-trazabilidad-fiscal-' . gmdate('Ymd-His') . '.zip',
            'record_count' => count($records),
        ];
    }

    /** @return ZipArchive|FiscalStoredZipWriter */
    private function openZip(string $path): ZipArchive|FiscalStoredZipWriter
    {
        if (!class_exists(ZipArchive::class)) {
            return new FiscalStoredZipWriter($path);
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el ZIP del expediente fiscal.');
        }
        return $zip;
    }

    /** @return list<array<string,mixed>> */
    private function loadRecords(): array
    {
        $stmt = $this->pdo->query('
            SELECT
                fr.sequence_no, fr.record_type, fr.document_number, fr.document_issue_date, fr.previous_hash,
                fr.record_hash, fr.hash_generated_at, fr.record_xml, fc.taxpayer_tax_id, fc.sif_id,
                fc.installation_number, vs.request_xml,
                COALESCE(vs.response_status, bc.status) AS response_status,
                COALESCE(vs.response_csv, bc.response_csv) AS response_csv,
                vs.response_payload_json,
                COALESCE(vs.submitted_at, bc.submitted_at) AS submitted_at
            FROM billing_fiscal_records fr
            INNER JOIN billing_fiscal_chains fc ON fc.id = fr.chain_id
            LEFT JOIN billing_fiscal_cancellations bc ON bc.id = fr.cancellation_id
            LEFT JOIN billing_verifactu_submissions vs ON vs.id = (
                SELECT latest_vs.id
                FROM billing_verifactu_submissions latest_vs
                WHERE latest_vs.invoice_id = fr.invoice_id
                ORDER BY latest_vs.id DESC
                LIMIT 1
            )
            ORDER BY fc.id ASC, fr.sequence_no ASC
        ');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    private function safeName(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($value)) ?? '';
        return trim($value, '-.') ?: 'documento';
    }

    /** @return array<string,mixed>|string|null */
    private function decodeJson(string $payload): array|string|null
    {
        if ($payload === '') {
            return null;
        }
        $decoded = json_decode($payload, true);
        return is_array($decoded) ? $decoded : $payload;
    }

    /** @param array<string,mixed> $payload */
    private function json(array $payload): string
    {
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('No se pudo generar el manifiesto de trazabilidad fiscal.');
        }
        return $json . "\n";
    }
}

/**
 * Minimal ZIP writer using the stored method. It keeps fiscal exports portable
 * even on PHP installations where ext-zip has not been enabled yet.
 */
final class FiscalStoredZipWriter
{
    /** @var list<array{name:string,crc:int,size:int,offset:int,time:int,date:int}> */
    private array $entries = [];
    private string $contents = '';

    public function __construct(private readonly string $path)
    {
    }

    public function addFromString(string $name, string $contents): bool
    {
        $name = str_replace('\\', '/', ltrim($name, '/'));
        if ($name === '') {
            throw new RuntimeException('El expediente fiscal contiene una ruta ZIP inválida.');
        }
        $now = getdate();
        $dosTime = (($now['hours'] & 0x1f) << 11) | (($now['minutes'] & 0x3f) << 5) | (int) floor($now['seconds'] / 2);
        $dosDate = ((max(1980, (int) $now['year']) - 1980) << 9) | (((int) $now['mon'] & 0x0f) << 5) | ((int) $now['mday'] & 0x1f);
        $crc = (int) sprintf('%u', crc32($contents));
        $size = strlen($contents);
        $offset = strlen($this->contents);
        $nameLength = strlen($name);

        $this->contents .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $dosTime, $dosDate, $crc, $size, $size, $nameLength, 0);
        $this->contents .= $name . $contents;
        $this->entries[] = ['name' => $name, 'crc' => $crc, 'size' => $size, 'offset' => $offset, 'time' => $dosTime, 'date' => $dosDate];
        return true;
    }

    public function close(): bool
    {
        $centralOffset = strlen($this->contents);
        $central = '';
        foreach ($this->entries as $entry) {
            $nameLength = strlen($entry['name']);
            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0x0800,
                0,
                $entry['time'],
                $entry['date'],
                $entry['crc'],
                $entry['size'],
                $entry['size'],
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $entry['offset']
            ) . $entry['name'];
        }
        $this->contents .= $central;
        $this->contents .= pack('VvvvvVVv', 0x06054b50, 0, 0, count($this->entries), count($this->entries), strlen($central), $centralOffset, 0);

        if (file_put_contents($this->path, $this->contents, LOCK_EX) === false) {
            throw new RuntimeException('No se pudo escribir el expediente fiscal ZIP.');
        }
        return true;
    }
}
