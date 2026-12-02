<?php
declare(strict_types=1);

namespace App\Media;

use App\Database\SchemaMetadataCache;
use PDO;
use Throwable;

/**
 * Resuelve nombres humanos para carpetas de entidad sin cambiar su ruta física.
 */
final class MediaFolderLabelResolver
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<int,string> $paths Rutas relativas a uploads/media.
     * @return array<string,string> Ruta => etiqueta visible.
     */
    public function labelsForPaths(array $paths, int $groupId = 0): array
    {
        $requested = $this->recognizedPaths($paths);
        if ($requested === []) {
            return [];
        }

        $labels = [];
        $this->addLabels($labels, $requested['client'] ?? [], 'clients', 'name', 'Cliente');
        $this->addLabels($labels, $requested['prospect'] ?? [], 'prospects', 'name', 'Prospecto');
        $this->addLabels($labels, $requested['task'] ?? [], 'tasks', 'title', 'Tarea');
        $this->addLabels($labels, $requested['note'] ?? [], 'core_notes', 'title', 'Nota');
        $this->addExpenseLabels($labels, $requested['expenses'] ?? [], $groupId);
        $this->addLabels($labels, $requested['ticket'] ?? [], 'mod_tickets', 'subject', 'Ticket');

        return $labels;
    }

    /**
     * @param array<int,string> $paths
     * @return array<string,array<int,array{path:string,id:int,date?:string}>>
     */
    private function recognizedPaths(array $paths): array
    {
        $result = [];
        foreach (array_slice($paths, 0, 100) as $rawPath) {
            if (!is_string($rawPath)) {
                continue;
            }
            $path = trim(str_replace('\\', '/', $rawPath), '/');
            if (preg_match('#^(client|prospect|task|note|ticket)/(\d+)$#', $path, $match) === 1) {
                $result[$match[1]][] = ['path' => $path, 'id' => (int) $match[2]];
                continue;
            }
            if (preg_match('#^expenses/(\d{4}-\d{2}-\d{2})/(\d+)$#', $path, $match) === 1) {
                $result['expenses'][] = ['path' => $path, 'date' => $match[1], 'id' => (int) $match[2]];
            }
        }

        return $result;
    }

    /**
     * @param array<string,string> $labels
     * @param array<int,array{path:string,id:int,date?:string}> $items
     */
    private function addLabels(array &$labels, array $items, string $table, string $column, string $kind): void
    {
        if ($items === [] || !$this->tableExists($table)) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_column($items, 'id'), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return;
        }

        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->pdo->prepare("SELECT id, {$column} AS label FROM {$table} WHERE id IN ({$placeholders})");
            $stmt->execute($ids);
            $names = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $id = (int) ($row['id'] ?? 0);
                $name = trim((string) ($row['label'] ?? ''));
                $names[$id] = $name !== '' ? $name : $kind . ' #' . $id;
            }
            foreach ($items as $item) {
                if (isset($names[$item['id']])) {
                    $labels[$item['path']] = $names[$item['id']] . ' · #' . $item['id'];
                }
            }
        } catch (Throwable) {
            // La navegación de archivos sigue disponible aunque una tabla opcional no exista.
        }
    }

    /**
     * @param array<string,string> $labels
     * @param array<int,array{path:string,id:int,date?:string}> $items
     */
    private function addExpenseLabels(array &$labels, array $items, int $groupId): void
    {
        if ($items === [] || !$this->tableExists('core_expenses')) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_column($items, 'id'), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return;
        }

        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql = "SELECT id, title, expense_date FROM core_expenses WHERE id IN ({$placeholders})";
            $params = $ids;
            if ($groupId > 0 && $this->columnExists('core_expenses', 'group_id')) {
                $sql .= ' AND group_id = ?';
                $params[] = $groupId;
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $names = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $id = (int) ($row['id'] ?? 0);
                $date = substr((string) ($row['expense_date'] ?? ''), 0, 10);
                $title = trim((string) ($row['title'] ?? ''));
                $names[$id . ':' . $date] = ($title !== '' ? $title : 'Gasto #' . $id) . ' · #' . $id;
            }
            foreach ($items as $item) {
                $key = $item['id'] . ':' . (string) ($item['date'] ?? '');
                if (isset($names[$key])) {
                    $labels[$item['path']] = $names[$key];
                }
            }
        } catch (Throwable) {
            // No se bloquea el explorador si Gastos todavía no está instalado.
        }
    }

    private function tableExists(string $table): bool
    {
        try {
            return SchemaMetadataCache::tableExists($this->pdo, (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME), $table);
        } catch (Throwable) {
            return false;
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            return SchemaMetadataCache::columnExists($this->pdo, (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME), $table, $column);
        } catch (Throwable) {
            return false;
        }
    }
}
