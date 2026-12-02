<?php
declare(strict_types=1);

namespace App\Automation;

final class ModuleLifecycleCollector
{
    /** @var array<int, array<string, mixed>> */
    private array $items = [];

    /**
     * @param array<string, mixed> $item
     */
    public function addDeadline(array $item): void
    {
        $eventKey = strtolower(trim((string) ($item['event_key'] ?? '')));
        $entityId = (int) ($item['entity_id'] ?? 0);
        $dueAt = trim((string) ($item['due_at'] ?? ''));
        if ($eventKey === '' || $entityId <= 0 || $dueAt === '') {
            return;
        }
        $item['event_key'] = $eventKey;
        $item['entity_id'] = $entityId;
        $item['due_at'] = $dueAt;
        $this->items[] = $item;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->items;
    }
}

