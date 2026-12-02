<?php

declare(strict_types=1);

namespace App\Reports\Core;

use App\Reports\ReportProviderInterface;
use App\Reports\ReportResult;
use DateTimeImmutable;
use PDO;

final class DocumentosEstadoProvider implements ReportProviderInterface
{
    public function __construct(private readonly string $kind)
    {
        if (!in_array($kind, ['proposal', 'budget'], true)) {
            throw new \InvalidArgumentException('Tipo de documento de informe no válido.');
        }
    }

    public function run(PDO $pdo, array $filters = []): ReportResult
    {
        $from = (string) ($filters['from'] ?? date('Y-m-01'));
        $to = (string) ($filters['to'] ?? date('Y-m-d'));
        $toExclusive = (new DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s');
        $table = $this->kind === 'proposal' ? 'core_proposals' : 'core_budgets';
        $entityLabel = $this->kind === 'proposal' ? 'Propuesta' : 'Presupuesto';

        $statement = $pdo->prepare("\n            SELECT d.id, d.title, d.status, d.currency, d.total, d.valid_until, d.created_at,\n                   d.client_id, d.prospect_id, c.name AS client_name, p.name AS prospect_name\n            FROM {$table} d\n            LEFT JOIN clients c ON c.id = d.client_id\n            LEFT JOIN prospects p ON p.id = d.prospect_id\n            WHERE d.group_id = :group_id\n              AND d.created_at >= :from_date\n              AND d.created_at < :to_exclusive\n            ORDER BY d.created_at DESC, d.id DESC\n        ");
        $statement->execute([
            ':group_id' => (int) ($filters['_access_group_id'] ?? 0),
            ':from_date' => $from . ' 00:00:00',
            ':to_exclusive' => $toExclusive,
        ]);
        $rawRows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $rows = [];
        $breakdown = [];
        $total = 0.0;
        foreach ($rawRows as $row) {
            $status = strtolower(trim((string) ($row['status'] ?? '')));
            $status = $status !== '' ? $status : 'draft';
            $statusLabel = self::statusLabel($status);
            $breakdown[$statusLabel] = ($breakdown[$statusLabel] ?? 0) + 1;
            $amount = (float) ($row['total'] ?? 0);
            $total += $amount;
            $clientName = trim((string) ($row['client_name'] ?? ''));
            $prospectName = trim((string) ($row['prospect_name'] ?? ''));
            $target = $clientName !== ''
                ? $clientName
                : ($prospectName !== ''
                    ? $prospectName
                    : ((int) ($row['client_id'] ?? 0) > 0
                        ? 'Cliente #' . (int) $row['client_id']
                        : ((int) ($row['prospect_id'] ?? 0) > 0 ? 'Prospecto #' . (int) $row['prospect_id'] : 'Sin destinatario')));
            $rows[] = [
                'document_name' => trim((string) ($row['title'] ?? '')) ?: $entityLabel . ' #' . (int) ($row['id'] ?? 0),
                'status_name' => $statusLabel,
                'target_name' => $target,
                'amount' => $amount,
                'currency' => strtoupper(trim((string) ($row['currency'] ?? 'EUR'))) ?: 'EUR',
                'valid_until' => self::formatDate((string) ($row['valid_until'] ?? '')),
                'created_at' => self::formatDate((string) ($row['created_at'] ?? '')),
            ];
        }
        arsort($breakdown);

        return new ReportResult(
            [
                ['key' => 'document_name', 'label' => $entityLabel, 'type' => 'text'],
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'target_name', 'label' => 'Cliente o prospecto', 'type' => 'text'],
                ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
                ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text'],
                ['key' => 'valid_until', 'label' => 'Válida hasta', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Creada', 'type' => 'text'],
            ],
            $rows,
            [
                'title' => $entityLabel . 's por estado',
                'from' => $from,
                'to' => $to,
                'generated_at' => date('c'),
            ],
            ['total' => $total],
            [[
                'id' => $this->kind . '_status_distribution',
                'type' => 'doughnut',
                'labels' => array_keys($breakdown),
                'values' => array_values($breakdown),
            ]]
        );
    }

    private static function statusLabel(string $value): string
    {
        return match ($value) {
            'sent', 'enviado', 'enviada' => 'Enviada',
            'accepted', 'aprobado', 'aprobada', 'aceptado', 'aceptada' => 'Aceptada',
            'rejected', 'rechazado', 'rechazada' => 'Rechazada',
            'cancelled', 'anulado', 'anulada', 'cancelado', 'cancelada' => 'Cancelada',
            default => 'Borrador',
        };
    }

    private static function formatDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return 'Sin fecha';
        }
        try {
            return (new DateTimeImmutable($value))->format('d/m/Y');
        } catch (\Throwable) {
            return $value;
        }
    }
}
