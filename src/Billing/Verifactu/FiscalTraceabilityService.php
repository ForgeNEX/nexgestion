<?php

declare(strict_types=1);

namespace App\Billing\Verifactu;

use PDO;
use RuntimeException;

final class FiscalTraceabilityService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Locks the sole chain of an SIF/taxpayer pair. Series control numbering,
     * but it must never split the VERI*FACTU hash chain.
     *
     * @param array<string,mixed> $sifSnapshot
     * @return array{chain_id:int,sequence_no:int,scope_key:string,previous:?array<string,mixed>}
     */
    public function reserveRegistration(string $taxpayerTaxId, array $sifSnapshot): array
    {
        $taxpayerTaxId = strtoupper(trim($taxpayerTaxId));
        if ($taxpayerTaxId === '') {
            throw new RuntimeException('No se puede abrir una cadena fiscal sin NIF del obligado tributario.');
        }

        $sifId = trim((string) ($sifSnapshot['software_id'] ?? ''));
        $installation = trim((string) ($sifSnapshot['software_installation_number'] ?? ''));
        if ($sifId === '' || $installation === '') {
            throw new RuntimeException('La identidad del SIF y su instalación son obligatorias para la trazabilidad fiscal.');
        }

        $scopeKey = hash('sha256', $taxpayerTaxId . "\n" . $sifId . "\n" . $installation);
        $create = $this->pdo->prepare(
            'INSERT INTO billing_fiscal_chains (scope_key, taxpayer_tax_id, sif_id, installation_number) '
            . 'VALUES (:scope_key, :taxpayer_tax_id, :sif_id, :installation_number) '
            . 'ON DUPLICATE KEY UPDATE scope_key = VALUES(scope_key)'
        );
        $create->execute([
            ':scope_key' => $scopeKey,
            ':taxpayer_tax_id' => $taxpayerTaxId,
            ':sif_id' => $sifId,
            ':installation_number' => $installation,
        ]);

        $chainStmt = $this->pdo->prepare('SELECT id, next_sequence, last_record_id FROM billing_fiscal_chains WHERE scope_key = :scope_key LIMIT 1 FOR UPDATE');
        $chainStmt->execute([':scope_key' => $scopeKey]);
        $chain = $chainStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($chain)) {
            throw new RuntimeException('No se pudo bloquear la cadena de trazabilidad fiscal.');
        }

        $previous = null;
        $lastRecordId = (int) ($chain['last_record_id'] ?? 0);
        if ($lastRecordId > 0) {
            $previousStmt = $this->pdo->prepare('SELECT * FROM billing_fiscal_records WHERE id = :id LIMIT 1 FOR UPDATE');
            $previousStmt->execute([':id' => $lastRecordId]);
            $row = $previousStmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new RuntimeException('La cadena fiscal apunta a un registro anterior inexistente.');
            }
            $previous = $row;
        }

        return [
            'chain_id' => (int) $chain['id'],
            'sequence_no' => (int) $chain['next_sequence'],
            'scope_key' => $scopeKey,
            'previous' => $previous,
        ];
    }

    /**
     * @param array{chain_id:int,sequence_no:int,scope_key:string,previous:?array<string,mixed>} $reservation
     * @param array<string,mixed> $fiscalSnapshot
     * @param array<string,mixed> $sifSnapshot
     */
    public function appendRegistration(
        array $reservation,
        int $invoiceId,
        string $taxpayerTaxId,
        string $documentNumber,
        string $documentIssueDate,
        string $recordHash,
        string $hashGeneratedAt,
        string $recordXml,
        array $fiscalSnapshot,
        array $sifSnapshot,
    ): int {
        $previous = $reservation['previous'];
        $previousId = is_array($previous) ? (int) ($previous['id'] ?? 0) : null;
        $previousHash = is_array($previous) ? trim((string) ($previous['record_hash'] ?? '')) : null;
        $recordXmlSha256 = hash('sha256', $recordXml);
        $fiscalJson = $this->encode($fiscalSnapshot, 'snapshot fiscal');
        $sifJson = $this->encode($sifSnapshot, 'snapshot del SIF');

        $insert = $this->pdo->prepare(
            'INSERT INTO billing_fiscal_records ('
            . 'chain_id, sequence_no, record_type, invoice_id, taxpayer_tax_id, document_number, document_issue_date, '
            . 'previous_record_id, previous_hash, record_hash, hash_generated_at, record_xml, record_xml_sha256, fiscal_snapshot_json, sif_snapshot_json'
            . ') VALUES ('
            . ':chain_id, :sequence_no, \'registration\', :invoice_id, :taxpayer_tax_id, :document_number, :document_issue_date, '
            . ':previous_record_id, :previous_hash, :record_hash, :hash_generated_at, :record_xml, :record_xml_sha256, :fiscal_snapshot_json, :sif_snapshot_json'
            . ')'
        );
        $insert->execute([
            ':chain_id' => $reservation['chain_id'],
            ':sequence_no' => $reservation['sequence_no'],
            ':invoice_id' => $invoiceId,
            ':taxpayer_tax_id' => strtoupper(trim($taxpayerTaxId)),
            ':document_number' => $documentNumber,
            ':document_issue_date' => $documentIssueDate,
            ':previous_record_id' => $previousId && $previousId > 0 ? $previousId : null,
            ':previous_hash' => $previousHash !== '' ? $previousHash : null,
            ':record_hash' => strtoupper(trim($recordHash)),
            ':hash_generated_at' => $hashGeneratedAt,
            ':record_xml' => $recordXml,
            ':record_xml_sha256' => $recordXmlSha256,
            ':fiscal_snapshot_json' => $fiscalJson,
            ':sif_snapshot_json' => $sifJson,
        ]);
        $recordId = (int) $this->pdo->lastInsertId();
        if ($recordId <= 0) {
            throw new RuntimeException('No se pudo registrar el ledger fiscal.');
        }

        $update = $this->pdo->prepare(
            'UPDATE billing_fiscal_chains SET last_record_id = :last_record_id, next_sequence = :next_sequence, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $update->execute([
            ':last_record_id' => $recordId,
            ':next_sequence' => $reservation['sequence_no'] + 1,
            ':id' => $reservation['chain_id'],
        ]);

        return $recordId;
    }

    /**
     * Appends an immutable cancellation event to the same SIF/taxpayer chain
     * as invoice registrations. A cancellation has no invoice_id because that
     * identifier is already owned by the original registration row.
     *
     * @param array{chain_id:int,sequence_no:int,scope_key:string,previous:?array<string,mixed>} $reservation
     * @param array<string,mixed> $fiscalSnapshot
     * @param array<string,mixed> $sifSnapshot
     */
    public function appendCancellation(
        array $reservation,
        int $cancellationId,
        string $taxpayerTaxId,
        string $documentNumber,
        string $documentIssueDate,
        string $recordHash,
        string $hashGeneratedAt,
        string $recordXml,
        array $fiscalSnapshot,
        array $sifSnapshot,
    ): int {
        $previous = $reservation['previous'];
        $previousId = is_array($previous) ? (int) ($previous['id'] ?? 0) : null;
        $previousHash = is_array($previous) ? trim((string) ($previous['record_hash'] ?? '')) : null;
        $insert = $this->pdo->prepare(
            'INSERT INTO billing_fiscal_records ('
            . 'chain_id, sequence_no, record_type, invoice_id, cancellation_id, taxpayer_tax_id, document_number, document_issue_date, '
            . 'previous_record_id, previous_hash, record_hash, hash_generated_at, record_xml, record_xml_sha256, fiscal_snapshot_json, sif_snapshot_json'
            . ') VALUES ('
            . ':chain_id, :sequence_no, \'cancellation\', NULL, :cancellation_id, :taxpayer_tax_id, :document_number, :document_issue_date, '
            . ':previous_record_id, :previous_hash, :record_hash, :hash_generated_at, :record_xml, :record_xml_sha256, :fiscal_snapshot_json, :sif_snapshot_json'
            . ')'
        );
        $insert->execute([
            ':chain_id' => $reservation['chain_id'],
            ':sequence_no' => $reservation['sequence_no'],
            ':cancellation_id' => $cancellationId,
            ':taxpayer_tax_id' => strtoupper(trim($taxpayerTaxId)),
            ':document_number' => $documentNumber,
            ':document_issue_date' => $documentIssueDate,
            ':previous_record_id' => $previousId && $previousId > 0 ? $previousId : null,
            ':previous_hash' => $previousHash !== '' ? $previousHash : null,
            ':record_hash' => strtoupper(trim($recordHash)),
            ':hash_generated_at' => $hashGeneratedAt,
            ':record_xml' => $recordXml,
            ':record_xml_sha256' => hash('sha256', $recordXml),
            ':fiscal_snapshot_json' => $this->encode($fiscalSnapshot, 'snapshot fiscal'),
            ':sif_snapshot_json' => $this->encode($sifSnapshot, 'snapshot del SIF'),
        ]);
        $recordId = (int) $this->pdo->lastInsertId();
        if ($recordId <= 0) {
            throw new RuntimeException('No se pudo registrar la anulación en el ledger fiscal.');
        }
        $this->pdo->prepare(
            'UPDATE billing_fiscal_chains SET last_record_id = :last_record_id, next_sequence = :next_sequence, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        )->execute([
            ':last_record_id' => $recordId,
            ':next_sequence' => $reservation['sequence_no'] + 1,
            ':id' => $reservation['chain_id'],
        ]);
        return $recordId;
    }

    /**
     * Local reversals can only remove the global tail of the SIF/taxpayer
     * chain. Removing the tail of a numbering series is not enough because
     * another series may already have extended the fiscal hash chain.
     */
    public function removeLocalTailRegistration(int $invoiceId): void
    {
        $recordStmt = $this->pdo->prepare('SELECT id, chain_id, sequence_no FROM billing_fiscal_records WHERE invoice_id = :invoice_id LIMIT 1 FOR UPDATE');
        $recordStmt->execute([':invoice_id' => $invoiceId]);
        $record = $recordStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($record)) {
            throw new RuntimeException('La factura local no tiene un registro de trazabilidad reversible.');
        }

        $chainStmt = $this->pdo->prepare('SELECT last_record_id FROM billing_fiscal_chains WHERE id = :id LIMIT 1 FOR UPDATE');
        $chainStmt->execute([':id' => (int) $record['chain_id']]);
        if ((int) $chainStmt->fetchColumn() !== (int) $record['id']) {
            throw new RuntimeException('Solo se puede revertir el último registro de la cadena fiscal local.');
        }

        $previousStmt = $this->pdo->prepare('SELECT previous_record_id FROM billing_fiscal_records WHERE id = :id LIMIT 1');
        $previousStmt->execute([':id' => (int) $record['id']]);
        $previousRecordId = (int) ($previousStmt->fetchColumn() ?: 0);
        $rewind = $this->pdo->prepare('UPDATE billing_fiscal_chains SET last_record_id = :last_record_id, next_sequence = :next_sequence, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $rewind->execute([
            ':last_record_id' => $previousRecordId > 0 ? $previousRecordId : null,
            ':next_sequence' => (int) $record['sequence_no'],
            ':id' => (int) $record['chain_id'],
        ]);
        $this->pdo->prepare('DELETE FROM billing_fiscal_records WHERE id = :id')->execute([':id' => (int) $record['id']]);
    }

    /** @param array<string,mixed> $data */
    private function encode(array $data, string $label): string
    {
        ksort($data);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('No se pudo codificar el ' . $label . '.');
        }
        return $json;
    }
}
