<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

/** Filas autorizadas y metadatos de resultado de una vista CoreList. */
final class ListResult
{
    /** @param list<array<string, mixed>> $rows */
    public function __construct(
        public readonly array $rows,
        public readonly int $total,
        public readonly string $emptyMessage = 'No hay resultados.',
        public readonly bool $hasMore = false,
        public readonly string $nextCursor = '',
        public readonly string $previousCursor = ''
    ) {
        if (
            $total < 0
            || $total < count($rows)
            || trim($emptyMessage) === ''
            || str_contains($nextCursor, "\n")
            || str_contains($previousCursor, "\n")
        ) {
            throw new InvalidArgumentException('El resultado CoreList no es válido.');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('Cada fila CoreList debe ser un array preparado por el dominio.');
            }
        }
    }
}
