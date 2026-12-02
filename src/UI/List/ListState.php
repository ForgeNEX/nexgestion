<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

/** Estado normalizado recibido por una vista CoreList. */
final class ListState
{
    /** @param array<string, scalar|list<scalar>|null> $filters */
    public function __construct(
        public readonly string $search = '',
        public readonly array $filters = [],
        public readonly string $sort = '',
        public readonly int $page = 1,
        public readonly int $perPage = 0,
        public readonly string $cursor = '',
        public readonly string $cursorDirection = 'next'
    ) {
        if ($page < 1 || $perPage < 0) {
            throw new InvalidArgumentException('El estado de paginación no es válido.');
        }
        if (!in_array($cursorDirection, ['next', 'prev'], true)) {
            throw new InvalidArgumentException('La dirección del cursor no es válida.');
        }
        foreach ($filters as $id => $value) {
            if (!preg_match('/^[a-z][a-z0-9_-]*$/', (string) $id) || !$this->isFilterValue($value)) {
                throw new InvalidArgumentException('El estado contiene un filtro no válido.');
            }
        }
    }

    private function isFilterValue(mixed $value): bool
    {
        if ($value === null || is_scalar($value)) {
            return true;
        }
        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                return false;
            }
        }
        return true;
    }
}
