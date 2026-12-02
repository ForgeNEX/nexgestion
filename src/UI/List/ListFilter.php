<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

final class ListFilter
{
    /** @param array<string, scalar> $options */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $control,
        public readonly array $options = [],
        public readonly bool $multiple = false
    ) {
        if (!preg_match('/^[a-z][a-z0-9_-]*$/', $id)) {
            throw new InvalidArgumentException('El id de filtro debe ser un slug seguro.');
        }
        if (!in_array($control, ['text', 'select', 'date', 'date-range', 'tagify'], true)) {
            throw new InvalidArgumentException('El control de filtro no esta soportado.');
        }
    }

    public function accepts(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        if ($this->control !== 'select' || $this->options === []) {
            return $this->multiple ? is_array($value) : is_scalar($value);
        }

        $values = is_array($value) ? $value : [$value];
        if (!$this->multiple && count($values) !== 1) {
            return false;
        }
        foreach ($values as $item) {
            if (!is_scalar($item) || !array_key_exists((string) $item, $this->options)) {
                return false;
            }
        }

        return true;
    }
}
