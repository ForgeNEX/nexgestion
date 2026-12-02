<?php
declare(strict_types=1);

namespace App\UI\List;

use Closure;
use InvalidArgumentException;

final class ListColumn
{
    private readonly Closure $renderer;

    public function __construct(
        public readonly string $id,
        public readonly string $label,
        callable $renderer,
        public readonly bool $visibleByDefault = true,
        public readonly string $align = 'left',
        public readonly string $headerClass = '',
        public readonly string $cellClass = '',
        public readonly bool $configurable = true,
        /** @var array<string, string> Dirección (`asc`/`desc`) => valor autorizado de ListSort. */
        public readonly array $sortValues = []
    ) {
        if (!preg_match('/^[a-z][a-z0-9_-]*$/', $id)) {
            throw new InvalidArgumentException('El id de columna debe ser un slug seguro.');
        }
        if (trim($label) === '') {
            throw new InvalidArgumentException('La etiqueta de columna es obligatoria.');
        }
        if (!in_array($align, ['left', 'center', 'right'], true)) {
            throw new InvalidArgumentException('La alineacion de columna no es valida.');
        }
        foreach ($sortValues as $direction => $value) {
            if (!in_array($direction, ['asc', 'desc'], true) || !preg_match('/^[a-z][a-z0-9_-]*$/', (string) $value)) {
                throw new InvalidArgumentException('La ordenación de columna debe declarar asc/desc con valores seguros.');
            }
        }

        $this->renderer = Closure::fromCallable($renderer);
    }

    public function isSortable(): bool
    {
        return $this->sortValues !== [];
    }

    public static function text(string $id, string $label, string $field, bool $visibleByDefault = true): self
    {
        return new self(
            $id,
            $label,
            static fn(array $row): string => CoreListRenderer::escape((string) ($row[$field] ?? '')),
            $visibleByDefault
        );
    }

    public static function meta(string $id, string $label, string $primaryField, string $secondaryField, bool $visibleByDefault = true): self
    {
        return new self(
            $id,
            $label,
            static function (array $row) use ($primaryField, $secondaryField): string {
                $primary = CoreListRenderer::escape((string) ($row[$primaryField] ?? ''));
                $secondary = CoreListRenderer::escape((string) ($row[$secondaryField] ?? ''));
                $html = '<div data-core-list-cell="meta"><p data-core-list-cell="primary">' . $primary . '</p>';
                if ($secondary !== '') {
                    $html .= '<p data-core-list-cell="secondary">' . $secondary . '</p>';
                }
                return $html . '</div>';
            },
            $visibleByDefault
        );
    }

    public static function badge(string $id, string $label, string $field, string $color = 'slate', bool $visibleByDefault = true): self
    {
        return new self(
            $id,
            $label,
            static function (array $row) use ($field, $color): string {
                $value = (string) ($row[$field] ?? '');
                return function_exists('ui_render_badge')
                    ? \ui_render_badge($value, $color)
                    : '<span data-ds-component="badge">' . CoreListRenderer::escape($value) . '</span>';
            },
            $visibleByDefault
        );
    }

    /** @param callable(array<string, mixed>): array<string, scalar>|null $attributes */
    public static function entity(
        string $id,
        string $label,
        string $nameField,
        string $entityTypeField,
        string $entityIdField,
        ?callable $attributes = null,
        bool $visibleByDefault = true
    ): self {
        $resolveAttributes = Closure::fromCallable($attributes ?? static fn(array $row): array => []);

        return new self(
            $id,
            $label,
            static function (array $row) use ($nameField, $entityTypeField, $entityIdField, $resolveAttributes): string {
                $name = CoreListRenderer::escape((string) ($row[$nameField] ?? ''));
                $entityType = trim((string) ($row[$entityTypeField] ?? ''));
                $entityId = (int) ($row[$entityIdField] ?? 0);
                if ($entityType === '' || $entityId <= 0) {
                    return '<span data-core-list-cell="entity">' . $name . '</span>';
                }

                $resolvedAttributes = $resolveAttributes($row);
                if (!is_array($resolvedAttributes)) {
                    throw new InvalidArgumentException('Los atributos de entidad deben devolverse como array.');
                }
                unset(
                    $resolvedAttributes['class'],
                    $resolvedAttributes['type'],
                    $resolvedAttributes['data-core-hover-card'],
                    $resolvedAttributes['data-hover-entity-type'],
                    $resolvedAttributes['data-hover-entity-id']
                );

                $interactive = $resolvedAttributes !== [];
                $tag = $interactive ? 'button type="button"' : 'span';
                $class = $interactive
                    ? 'inline-flex max-w-full text-left font-semibold text-primary hover:text-tertiary hover:underline'
                    : 'text-primary';

                return '<' . $tag
                    . ' data-core-list-cell="entity"'
                    . ' data-core-hover-card="1"'
                    . ' data-hover-entity-type="' . CoreListRenderer::escape($entityType) . '"'
                    . ' data-hover-entity-id="' . $entityId . '"'
                    . ' class="' . $class . '"'
                    . CoreListRenderer::renderAttributes($resolvedAttributes)
                    . '>' . $name . '</' . ($interactive ? 'button' : 'span') . '>';
            },
            $visibleByDefault
        );
    }

    public function render(array $row): string
    {
        $html = ($this->renderer)($row, $this);
        if (!is_string($html)) {
            throw new InvalidArgumentException('El renderizador de columna debe devolver HTML como string.');
        }

        return $html;
    }
}
