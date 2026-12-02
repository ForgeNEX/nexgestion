<?php

declare(strict_types=1);

namespace App\Reports\Core;

use App\Reports\ReportProviderInterface;
use App\Reports\ReportResult;
use DateTimeImmutable;
use PDO;

final class GastosCategoriaProvider implements ReportProviderInterface
{
    public function run(PDO $pdo, array $filters = []): ReportResult
    {
        $from = (string) ($filters['from'] ?? date('Y-m-01'));
        $to = (string) ($filters['to'] ?? date('Y-m-d'));
        $toExclusive = (new DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d');

        $statement = $pdo->prepare("\n            SELECT e.id, e.title, e.category, e.amount, e.currency, e.expense_date, e.created_at,\n                   e.client_id, e.prospect_id, c.name AS client_name, p.name AS prospect_name\n            FROM core_expenses e\n            LEFT JOIN clients c ON c.id = e.client_id\n            LEFT JOIN prospects p ON p.id = e.prospect_id\n            WHERE e.group_id = :group_id\n              AND e.expense_date >= :from_date\n              AND e.expense_date < :to_exclusive\n            ORDER BY e.expense_date DESC, e.id DESC\n        ");
        $statement->execute([
            ':group_id' => (int) ($filters['_access_group_id'] ?? 0),
            ':from_date' => $from,
            ':to_exclusive' => $toExclusive,
        ]);
        $rawRows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $rows = [];
        $breakdown = [];
        $total = 0.0;
        foreach ($rawRows as $row) {
            $category = trim((string) ($row['category'] ?? '')) ?: 'General';
            $amount = (float) ($row['amount'] ?? 0);
            $breakdown[$category] = ($breakdown[$category] ?? 0.0) + $amount;
            $total += $amount;
            $clientName = trim((string) ($row['client_name'] ?? ''));
            $prospectName = trim((string) ($row['prospect_name'] ?? ''));
            $target = $clientName !== ''
                ? $clientName
                : ($prospectName !== ''
                    ? $prospectName
                    : ((int) ($row['client_id'] ?? 0) > 0
                        ? 'Cliente #' . (int) $row['client_id']
                        : ((int) ($row['prospect_id'] ?? 0) > 0 ? 'Prospecto #' . (int) $row['prospect_id'] : 'Sin relación')));
            $rows[] = [
                'expense_name' => trim((string) ($row['title'] ?? '')) ?: 'Gasto #' . (int) ($row['id'] ?? 0),
                'category' => $category,
                'target_name' => $target,
                'amount' => $amount,
                'currency' => strtoupper(trim((string) ($row['currency'] ?? 'EUR'))) ?: 'EUR',
                'expense_date' => self::formatDate((string) ($row['expense_date'] ?? '')),
                'created_at' => self::formatDate((string) ($row['created_at'] ?? '')),
            ];
        }
        arsort($breakdown, SORT_NUMERIC);

        return new ReportResult(
            [
                ['key' => 'expense_name', 'label' => 'Gasto', 'type' => 'text'],
                ['key' => 'category', 'label' => 'Categoría', 'type' => 'text'],
                ['key' => 'target_name', 'label' => 'Relacionado con', 'type' => 'text'],
                ['key' => 'amount', 'label' => 'Importe', 'type' => 'decimal'],
                ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text'],
                ['key' => 'expense_date', 'label' => 'Fecha del gasto', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Registrado', 'type' => 'text'],
            ],
            $rows,
            [
                'title' => 'Gastos por categoría',
                'from' => $from,
                'to' => $to,
                'generated_at' => date('c'),
            ],
            ['total' => $total],
            [[
                'id' => 'expenses_category_distribution',
                'type' => 'bar',
                'labels' => array_keys($breakdown),
                'values' => array_values($breakdown),
            ]]
        );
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
