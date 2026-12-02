<?php
declare(strict_types=1);

namespace App\Automation;

use DateTimeImmutable;
use PDO;
use App\Modulos\GestorModulos;

final class ModuleLifecycleCron
{
    public function __construct(private PDO $pdo, private GestorModulos $modules) {}

    public function runCycle(int $limit = 300): array
    {
        if (!function_exists('app_module_automation')) {
            return ['processed' => 0, 'emitted' => 0, 'enabled' => false];
        }

        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $collector = new ModuleLifecycleCollector();
        $this->modules->do_hook('module.lifecycle.collect', $collector, [
            'today' => $today,
            'limit' => max(1, $limit),
        ]);

        $processed = 0;
        $emitted = 0;
        foreach ($collector->all() as $item) {
            $processed++;
            $eventKey = (string) ($item['event_key'] ?? '');
            $entityId = (int) ($item['entity_id'] ?? 0);
            $dueDate = $this->toYmd((string) ($item['due_at'] ?? ''));
            if ($eventKey === '' || $entityId <= 0 || $dueDate === null) {
                continue;
            }

            $eventType = $dueDate < $today ? 'overdue' : ($dueDate === $today ? 'due_today' : '');
            if ($eventType === '') {
                continue;
            }
            if (!$this->acquireDedupe($eventKey, $entityId, $eventType, $dueDate)) {
                continue;
            }

            $actionsKey = $eventType === 'overdue' ? 'actions_overdue' : 'actions_due_today';
            $actions = $item[$actionsKey] ?? [];
            if (!is_array($actions) || $actions === []) {
                continue;
            }
            $context = is_array($item['context'] ?? null) ? $item['context'] : [];
            // La identidad representa el hito del expediente, no la ejecución
            // del cron. Los consumidores usan esta clave para hacer upsert de
            // tareas/notas/eventos y para deduplicar la campana.
            $context['automation_event_key'] = strtolower(trim($eventKey)) . ':' . $entityId . ':' . $eventType . ':' . $dueDate;
            $context['automation_entity_id'] = $entityId;
            $context['automation_entity_type'] = strtolower(trim($eventKey));
            app_module_automation()->executeActions($actions, $context);
            $emitted++;
        }

        return ['processed' => $processed, 'emitted' => $emitted, 'enabled' => true];
    }

    private function acquireDedupe(string $eventKey, int $entityId, string $eventType, string $hitoDate): bool
    {
        // Un vencimiento se debe emitir una vez por hito/fecha. Incluir el día
        // de ejecución convertía cada día de retraso en una nueva tarea.
        $key = 'module_automation:' . strtolower(trim($eventKey)) . ':' . $entityId . ':' . $eventType . ':' . $hitoDate;
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO settings (`key`, `value`) VALUES (:k, :v)');
                $stmt->execute([':k' => $key, ':v' => '1']);
                return $stmt->rowCount() > 0;
            }
            $stmt = $this->pdo->prepare('INSERT IGNORE INTO settings (`key`, `value`) VALUES (:k, :v)');
            $stmt->execute([':k' => $key, ':v' => '1']);
            return $stmt->rowCount() > 0;
        } catch (\Throwable) {
            // No reenviar cada minuto si la marca de deduplicación no puede
            // persistirse por un fallo transitorio o de esquema.
            return false;
        }
    }

    private function toYmd(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return $raw;
        }
        $head = substr($raw, 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $head)) {
            return $head;
        }
        try {
            return (new DateTimeImmutable($raw))->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
