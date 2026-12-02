<?php
declare(strict_types=1);

namespace App\Modulos;

use App\Search\SearchService;
use PDO;
use RuntimeException;

/**
 * Public, staff-session scoped lookup for the CRM entities a module may reference.
 *
 * Modules retain only the returned identity in their own tables. Core table names,
 * query shape and authorization remain behind this service.
 */
final class ModuleEntityRelationService
{
    private const TARGETS = [
        'client' => ['permission' => 'clientes.ver', 'table' => 'clients'],
        'prospect' => ['permission' => 'prospectos.ver', 'table' => 'prospects'],
    ];

    public function __construct(
        private PDO $pdo,
        private GestorModulos $modules,
        private ?int $groupId
    ) {
    }

    /** @return array<int, array{entity_type:string,id:int,label:string,secondary:string}> */
    public function search(string $target, string $query, int $limit = 10): array
    {
        $target = $this->authorizeTarget($target);
        $query = trim($query);
        if (mb_strlen($query, 'UTF-8') < 2) {
            return [];
        }

        $limit = max(1, min(10, $limit));
        $search = new SearchService($this->pdo, strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)));
        $rows = $target === 'client'
            ? $search->searchClients($query, $limit)
            : $search->searchProspects($query, $limit);

        return array_values(array_filter(array_map(fn(array $row): ?array => $this->identity($target, $row), $rows)));
    }

    /** @return array{entity_type:string,id:int,label:string,secondary:string}|null */
    public function resolve(string $target, int $id): ?array
    {
        $target = $this->authorizeTarget($target);
        if ($id <= 0) {
            return null;
        }

        $table = self::TARGETS[$target]['table'];
        $stmt = $this->pdo->prepare("SELECT id, name, email, phone FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->identity($target, $row) : null;
    }

    private function authorizeTarget(string $target): string
    {
        $target = strtolower(trim($target));
        if (!isset(self::TARGETS[$target])) {
            throw new RuntimeException('Tipo de relación no publicado.');
        }
        if (!$this->modules->tienePermiso('crm_core', self::TARGETS[$target]['permission'], $this->groupId)) {
            throw new RuntimeException('No tienes permisos para consultar esta relación.');
        }
        return $target;
    }

    /** @param array<string,mixed> $row
     *  @return array{entity_type:string,id:int,label:string,secondary:string}|null
     */
    private function identity(string $target, array $row): ?array
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $label = trim((string) ($row['name'] ?? ''));
        $secondary = trim((string) ($row['email'] ?? ''));
        if ($secondary === '') {
            $secondary = trim((string) ($row['phone'] ?? ''));
        }

        return [
            'entity_type' => $target,
            'id' => $id,
            'label' => $label !== '' ? $label : ucfirst($target) . ' #' . $id,
            'secondary' => $secondary,
        ];
    }
}
