<?php

declare(strict_types=1);

namespace App\Reports\Core;

use App\Reports\ReportProviderInterface;
use App\Reports\ReportResult;
use DateTimeImmutable;
use PDO;

final class ClientesEtapaProvider implements ReportProviderInterface
{
    public function run(PDO $pdo, array $filters = []): ReportResult
    {
        $from = (string) ($filters['from'] ?? date('Y-m-01'));
        $to = (string) ($filters['to'] ?? date('Y-m-d'));
        $toExclusive = (new DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s');

        $statement = $pdo->prepare('
            SELECT id, name, email, phone, lifecycle_stage, client_type, created_at
            FROM clients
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
            $clientId = (int) ($row['id'] ?? 0);
            $stage = strtolower(trim((string) ($row['lifecycle_stage'] ?? '')));
            $stage = $stage !== '' ? $stage : 'sin_etapa';
            $label = self::label($stage);
            $breakdown[$label] = ($breakdown[$label] ?? 0) + 1;
            $name = trim((string) ($row['name'] ?? ''));
            $email = trim((string) ($row['email'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $rows[] = [
                'client_name' => $name !== '' ? $name : ($email !== '' ? $email : ($phone !== '' ? $phone : '#' . $clientId)),
                'stage_name' => $label,
                'client_type' => self::clientType((string) ($row['client_type'] ?? '')),
                'contact' => $email !== '' ? $email : ($phone !== '' ? $phone : 'Sin contacto'),
                'created_at' => self::formatDate((string) ($row['created_at'] ?? '')),
                'detail_url' => $clientId > 0 ? 'router.php?view=clientes&modo=detalle&id=' . $clientId : '',
            ];
        }
        arsort($breakdown);

        return new ReportResult(
            [
                ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
                ['key' => 'stage_name', 'label' => 'Etapa', 'type' => 'text'],
                ['key' => 'client_type', 'label' => 'Tipo', 'type' => 'text'],
                ['key' => 'contact', 'label' => 'Contacto', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Alta', 'type' => 'text'],
            ],
            $rows,
            [
                'title' => 'Clientes por etapa',
                'from' => $from,
                'to' => $to,
                'generated_at' => date('c'),
            ],
            ['total' => $total],
            [[
                'id' => 'client_stage_distribution',
                'type' => 'doughnut',
                'labels' => array_keys($breakdown),
                'values' => array_values($breakdown),
            ]]
        );
    }

    private static function label(string $value): string
    {
        $labels = [
            'lead' => 'Lead',
            'prospecto' => 'Prospecto',
            'cliente' => 'Cliente',
            'cliente_activo' => 'Cliente activo',
            'inactivo' => 'Inactivo',
            'sin_etapa' => 'Sin etapa',
        ];
        return $labels[$value] ?? ucfirst(str_replace('_', ' ', $value));
    }

    private static function clientType(string $value): string
    {
        $value = strtolower(trim($value));
        return match ($value) {
            'empresa' => 'Empresa',
            'autonomo' => 'Autónomo',
            'particular' => 'Particular',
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
