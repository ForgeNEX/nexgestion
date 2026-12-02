<?php

declare(strict_types=1);

namespace App\Reports\Core;

use App\Reports\ReportProviderInterface;
use App\Reports\ReportResult;
use DateTimeImmutable;
use PDO;

final class TareasEstadoProvider implements ReportProviderInterface
{
    public function run(PDO $pdo, array $filters = []): ReportResult
    {
        $from = (string) ($filters['from'] ?? date('Y-m-01'));
        $to = (string) ($filters['to'] ?? date('Y-m-d'));
        $toExclusive = (new DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s');

        $statement = $pdo->prepare('
            SELECT id, title, status, priority, due_at, created_at,
                   client_id, prospect_id,
                   related_client_name, related_prospect_name
            FROM tasks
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
            $taskId = (int) ($row['id'] ?? 0);
            $status = strtolower(trim((string) ($row['status'] ?? '')));
            $status = match ($status) {
                'pendiente' => 'por_hacer',
                'completada' => 'realizada',
                '' => 'por_hacer',
                default => $status,
            };
            $statusLabel = self::label($status);
            $breakdown[$statusLabel] = ($breakdown[$statusLabel] ?? 0) + 1;
            $title = trim((string) ($row['title'] ?? ''));
            $related = trim((string) ($row['related_client_name'] ?? ''));
            if ($related === '') {
                $related = trim((string) ($row['related_prospect_name'] ?? ''));
            }
            if ($related === '') {
                $related = (int) ($row['client_id'] ?? 0) > 0
                    ? 'Cliente #' . (int) $row['client_id']
                    : ((int) ($row['prospect_id'] ?? 0) > 0 ? 'Prospecto #' . (int) $row['prospect_id'] : 'Sin relación');
            }
            $rows[] = [
                'title' => $title !== '' ? $title : 'Tarea #' . $taskId,
                'status_name' => $statusLabel,
                'priority_name' => self::priority((string) ($row['priority'] ?? '')),
                'due_at' => self::formatDate((string) ($row['due_at'] ?? '')),
                'related_to' => $related,
                'created_at' => self::formatDate((string) ($row['created_at'] ?? '')),
                'status_slug' => $status,
                'detail_url' => $taskId > 0 ? 'router.php?view=tareas&modo=lista&reset_view=1&task_id=' . $taskId : '',
            ];
        }
        arsort($breakdown);

        return new ReportResult(
            [
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'priority_name', 'label' => 'Prioridad', 'type' => 'text'],
                ['key' => 'due_at', 'label' => 'Vencimiento', 'type' => 'text'],
                ['key' => 'related_to', 'label' => 'Relacionado con', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Creada', 'type' => 'text'],
            ],
            $rows,
            [
                'title' => 'Tareas por estado',
                'from' => $from,
                'to' => $to,
                'generated_at' => date('c'),
            ],
            ['total' => $total],
            [[
                'id' => 'task_status_distribution',
                'type' => 'doughnut',
                'labels' => array_keys($breakdown),
                'values' => array_values($breakdown),
            ]]
        );
    }

    private static function label(string $value): string
    {
        $labels = [
            'por_hacer' => 'Por hacer',
            'en_progreso' => 'En progreso',
            'review' => 'Review',
            'realizada' => 'Realizada',
        ];
        return $labels[$value] ?? ucfirst(str_replace('_', ' ', $value));
    }

    private static function priority(string $value): string
    {
        $value = strtolower(trim($value));
        return match ($value) {
            'urgente', 'urgent' => 'Urgente',
            'alta', 'high' => 'Alta',
            'baja', 'low' => 'Baja',
            'media', 'medium', '' => 'Media',
            default => ucfirst(str_replace('_', ' ', $value)),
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
