<?php
declare(strict_types=1);

namespace App\UI\List;

use Closure;
use InvalidArgumentException;

final class ListDefinition
{
    /** @var array<string, ListColumn> */
    private array $columnsById = [];

    /** @var list<ListColumn> */
    private array $columns;

    /** @var list<ListFilter> */
    public readonly array $filters;

    /** @var list<ListAction> */
    public readonly array $rowActions;

    private readonly Closure $rowKey;

    public readonly ListSurface $surface;

    /**
     * @param list<ListColumn> $columns
     * @param list<ListFilter> $filters
     * @param list<ListAction> $rowActions
     * @param callable(array<string, mixed>): scalar|null $rowKey
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        array $columns,
        array $filters = [],
        array $rowActions = [],
        ?callable $rowKey = null,
        public readonly string $preferencesKey = '',
        ?ListSurface $surface = null,
        public readonly ?ListSearch $search = null,
        public readonly ?ListSort $sort = null,
        public readonly ?ListPagination $pagination = null,
        public readonly ?ListNavigation $navigation = null
    ) {
        if (!preg_match('/^[a-z][a-z0-9_-]*$/', $id)) {
            throw new InvalidArgumentException('El id de listado debe ser un slug seguro.');
        }
        if (trim($title) === '' || $columns === []) {
            throw new InvalidArgumentException('Todo listado requiere titulo y al menos una columna.');
        }

        foreach ($columns as $column) {
            if (!$column instanceof ListColumn || isset($this->columnsById[$column->id])) {
                throw new InvalidArgumentException('Las columnas deben ser instancias unicas de ListColumn.');
            }
            $this->columnsById[$column->id] = $column;
        }
        foreach ($filters as $filter) {
            if (!$filter instanceof ListFilter) {
                throw new InvalidArgumentException('Los filtros deben ser instancias de ListFilter.');
            }
        }
        foreach ($rowActions as $action) {
            if (!$action instanceof ListAction) {
                throw new InvalidArgumentException('Las acciones deben ser instancias de ListAction.');
            }
        }

        $this->columns = array_values($columns);
        $this->filters = array_values($filters);
        $this->rowActions = array_values($rowActions);
        $this->rowKey = Closure::fromCallable($rowKey ?? static fn(array $row): string => (string) ($row['id'] ?? ''));
        $this->surface = $surface ?? new ListSurface($id, $preferencesKey);
        if ($this->surface->id !== $id) {
            throw new InvalidArgumentException('La superficie debe pertenecer al mismo listado.');
        }
        if ($this->surface->contractVersion === 'v2' && !$this->hasCompleteCapabilities()) {
            throw new InvalidArgumentException('CoreList v2 requiere búsqueda, orden, paginación y navegación declaradas.');
        }
        foreach ($this->columns as $column) {
            foreach ($column->sortValues as $sortValue) {
                if (!$this->sort instanceof ListSort || !$this->sort->accepts($sortValue)) {
                    throw new InvalidArgumentException('Una columna ordenable debe usar un valor declarado por ListSort.');
                }
            }
        }
    }

    /** @return list<ListColumn> */
    public function columns(): array
    {
        return $this->columns;
    }

    /** @param list<string> $requestedIds @return list<ListColumn> */
    public function visibleColumns(array $requestedIds = []): array
    {
        $allowed = array_flip($requestedIds);
        if ($requestedIds === []) {
            return array_values(array_filter($this->columns, static fn(ListColumn $column): bool => $column->visibleByDefault));
        }

        return array_values(array_filter(
            $this->columns,
            static fn(ListColumn $column): bool => isset($allowed[$column->id])
        ));
    }

    /** @param array<string, mixed> $row */
    public function resolveRowKey(array $row): string
    {
        return (string) ($this->rowKey)($row);
    }

    public function resolvedPreferencesKey(): string
    {
        return $this->surface->resolvedPreferencesKey();
    }

    public function isCompleteContract(): bool
    {
        return $this->surface->contractVersion === 'v2' && $this->hasCompleteCapabilities();
    }

    public function assertState(ListState $state): void
    {
        if (!$this->isCompleteContract()) {
            throw new InvalidArgumentException('Solo CoreList v2 puede validar el estado completo.');
        }

        if (!$this->search->enabled && trim($state->search) !== '') {
            throw new InvalidArgumentException('La vista no admite búsqueda.');
        }

        $declaredFilters = [];
        foreach ($this->filters as $filter) {
            $declaredFilters[$filter->id] = $filter;
        }
        foreach ($state->filters as $filterId => $filterValue) {
            if (!isset($declaredFilters[$filterId])) {
                throw new InvalidArgumentException('El estado contiene un filtro no declarado.');
            }
            if (!$declaredFilters[$filterId]->accepts($filterValue)) {
                throw new InvalidArgumentException('El estado contiene un valor de filtro fuera del contrato.');
            }
        }

        if (!$this->sort->accepts($state->sort)) {
            throw new InvalidArgumentException('El orden solicitado no pertenece al contrato.');
        }

        if (!$this->pagination->enabled) {
            if ($state->page !== 1 || $state->perPage !== 0 || $state->cursor !== '' || $state->cursorDirection !== 'next') {
                throw new InvalidArgumentException('La vista no admite estado de paginación.');
            }
            return;
        }
        if (!$this->pagination->acceptsPerPage($state->perPage)) {
            throw new InvalidArgumentException('El tamaño de página no pertenece al contrato.');
        }
        if ($this->pagination->strategy === 'cursor' && $state->page !== 1) {
            throw new InvalidArgumentException('La paginación por cursor no admite número de página.');
        }
        if ($this->pagination->strategy === 'page' && $state->cursorDirection !== 'next') {
            throw new InvalidArgumentException('La paginación por página no admite dirección de cursor.');
        }
    }

    private function hasCompleteCapabilities(): bool
    {
        return $this->search instanceof ListSearch
            && $this->sort instanceof ListSort
            && $this->pagination instanceof ListPagination
            && $this->navigation instanceof ListNavigation;
    }
}
