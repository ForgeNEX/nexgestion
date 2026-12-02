<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

/** Estrategia y límites de paginación de una superficie CoreList. */
final class ListPagination
{
    /** @param list<int> $allowedPerPage */
    private function __construct(
        public readonly bool $enabled,
        public readonly string $strategy,
        public readonly array $allowedPerPage,
        public readonly int $defaultPerPage,
        public readonly string $pageParameter,
        public readonly string $perPageParameter,
        public readonly string $cursorParameter,
        public readonly string $cursorDirectionParameter,
        public readonly string $disabledReason = ''
    ) {
        if (!$enabled) {
            if (trim($disabledReason) === '') {
                throw new InvalidArgumentException('Una paginación deshabilitada requiere una justificación.');
            }
            return;
        }
        if (!in_array($strategy, ['page', 'cursor'], true)) {
            throw new InvalidArgumentException('La estrategia de paginación no es válida.');
        }
        if ($allowedPerPage === [] || count($allowedPerPage) !== count(array_unique($allowedPerPage))) {
            throw new InvalidArgumentException('La paginación requiere tamaños únicos permitidos.');
        }
        foreach ($allowedPerPage as $size) {
            if (!is_int($size) || $size < 1 || $size > 500) {
                throw new InvalidArgumentException('Los tamaños de página deben estar entre 1 y 500.');
            }
        }
        if (!in_array($defaultPerPage, $allowedPerPage, true)) {
            throw new InvalidArgumentException('El tamaño predeterminado debe pertenecer a los permitidos.');
        }
        foreach ([$pageParameter, $perPageParameter, $cursorParameter, $cursorDirectionParameter] as $parameter) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $parameter)) {
                throw new InvalidArgumentException('Los parámetros de paginación no son válidos.');
            }
        }
    }

    /** @param list<int> $allowedPerPage */
    public static function paged(
        array $allowedPerPage,
        int $defaultPerPage,
        string $pageParameter = 'page',
        string $perPageParameter = 'per_page'
    ): self {
        return new self(true, 'page', array_values($allowedPerPage), $defaultPerPage, $pageParameter, $perPageParameter, 'cursor', 'cursor_dir');
    }

    /** @param list<int> $allowedPerPage */
    public static function cursor(
        array $allowedPerPage,
        int $defaultPerPage,
        string $cursorParameter = 'cursor',
        string $perPageParameter = 'per_page',
        string $cursorDirectionParameter = 'cursor_dir'
    ): self {
        return new self(true, 'cursor', array_values($allowedPerPage), $defaultPerPage, 'page', $perPageParameter, $cursorParameter, $cursorDirectionParameter);
    }

    public static function disabled(string $reason): self
    {
        return new self(false, 'disabled', [], 0, 'page', 'per_page', 'cursor', 'cursor_dir', trim($reason));
    }

    public function acceptsPerPage(int $value): bool
    {
        return $this->enabled ? in_array($value, $this->allowedPerPage, true) : $value === 0;
    }
}
