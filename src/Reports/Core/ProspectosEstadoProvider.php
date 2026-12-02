<?php

declare(strict_types=1);

namespace App\Reports\Core;

use App\Reports\ReportProviderInterface;
use App\Reports\ReportResult;
use DateTimeImmutable;
use PDO;

final class ProspectosEstadoProvider implements ReportProviderInterface
{
    public function run(PDO $pdo, array $filters = []): ReportResult
    {
        $from = (string) ($filters['from'] ?? date('Y-m-01'));
        $to = (string) ($filters['to'] ?? date('Y-m-d'));
        $toExclusive = (new DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s');

        $statement = $pdo->prepare('
            SELECT id, name, email, phone, status, prospect_type, source, created_at
            FROM prospects
            WHERE created_at >= :from_date
              AND created_at < :to_exclusive
            ORDER BY created_at DESC, id DESC
        ');
        $statement->execute([
            ':from_date' => $from . ' 00:00:00',
            ':to_exclusive' => $toExclusive,
        ]);
        $rawRows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $total = count($rawRows);
        $rows = [];
        $breakdown = [];
        foreach ($rawRows as $row) {
            $prospectId = (int) ($row['id'] ?? 0);
            $status = strtolower(trim((string) ($row['status'] ?? '')));
            $status = $status !== '' ? $status : 'sin_estado';
            $statusLabel = ucfirst(str_replace('_', ' ', $status));
            $breakdown[$statusLabel] = ($breakdown[$statusLabel] ?? 0) + 1;
            $name = trim((string) ($row['name'] ?? ''));
            $email = trim((string) ($row['email'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $rows[] = [
                'prospect_name' => $name !== '' ? $name : ($email !== '' ? $email : ($phone !== '' ? $phone : '#' . $prospectId)),
                'status_name' => $statusLabel,
                'prospect_type' => self::prospectType((string) ($row['prospect_type'] ?? '')),
                'source' => trim((string) ($row['source'] ?? '')) ?: 'Sin origen',
                'contact' => $email !== '' ? $email : ($phone !== '' ? $phone : 'Sin contacto'),
                'created_at' => self::formatDate((string) ($row['created_at'] ?? '')),
                'detail_url' => $prospectId > 0 ? 'router.php?view=prospectos&modo=detalle&id=' . $prospectId : '',
            ];
        }
        arsort($breakdown);

        return new ReportResult(
            [
                ['key' => 'prospect_name', 'label' => 'Prospecto', 'type' => 'text'],
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'prospect_type', 'label' => 'Tipo', 'type' => 'text'],
                ['key' => 'source', 'label' => 'Origen', 'type' => 'text'],
                ['key' => 'contact', 'label' => 'Contacto', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Alta', 'type' => 'text'],
            ],
            $rows,
            [
                'title' => 'Prospectos por estado',
                'from' => $from,
                'to' => $to,
                'generated_at' => date('c'),
            ],
            ['total' => $total],
            [[
                'id' => 'status_distribution',
                'type' => 'doughnut',
                'labels' => array_keys($breakdown),
                'values' => array_values($breakdown),
            ]]
        );
    }

    private static function prospectType(string $value): string
    {
        $value = strtolower(trim($value));
        return match ($value) {
            'empresa' => 'Empresa',
            'persona' => 'Persona',
            default => $value !== '' ? ucfirst(str_replace('_', ' ', $value)) : 'Sin tipo',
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
