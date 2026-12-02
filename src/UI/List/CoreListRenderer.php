<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

final class CoreListRenderer
{
    /** @param iterable<array<string, mixed>> $rows @param list<string> $visibleColumnIds */
    public function renderTable(
        ListDefinition $definition,
        iterable $rows,
        array $visibleColumnIds = [],
        bool $includeListRoot = true,
        string $emptyMessage = 'No hay resultados.',
        bool $includeClientEmpty = false
    ): string
    {
        $columns = $definition->visibleColumns($visibleColumnIds);
        if ($columns === []) {
            throw new InvalidArgumentException('El listado debe conservar al menos una columna visible.');
        }

        ob_start();
        ?>
<?php if ($includeListRoot): ?><div data-ds-component="list" data-core-list="<?= self::escape($definition->surface->id) ?>" data-core-list-contract="<?= self::escape($definition->surface->contractVersion) ?>" data-core-list-preferences="<?= self::escape($definition->resolvedPreferencesKey()) ?>"><?php endif; ?>
    <table data-ds-component="table" class="w-full text-left border-collapse">
        <thead>
            <tr>
                <?php foreach ($columns as $column): ?>
                    <th data-core-list-column="<?= self::escape($column->id) ?>" class="<?= self::escape($column->headerClass) ?> text-<?= self::escape($column->align) ?>"><?= self::escape($column->label) ?></th>
                <?php endforeach; ?>
                <?php if ($definition->rowActions !== []): ?><th data-core-list-column="actions" class="text-right whitespace-nowrap">Acciones</th><?php endif; ?>
            </tr>
        </thead>
        <tbody><?= $this->renderRows($definition, $rows, $visibleColumnIds, $emptyMessage, $includeClientEmpty) ?></tbody>
    </table>
<?php if ($includeListRoot): ?></div><?php endif; ?>
        <?php
        return (string) ob_get_clean();
    }

    /** @param iterable<array<string, mixed>> $rows @param list<string> $visibleColumnIds */
    public function renderRows(
        ListDefinition $definition,
        iterable $rows,
        array $visibleColumnIds = [],
        string $emptyMessage = 'No hay resultados.',
        bool $includeClientEmpty = false
    ): string {
        $columns = $definition->visibleColumns($visibleColumnIds);
        if ($columns === []) {
            throw new InvalidArgumentException('El listado debe conservar al menos una columna visible.');
        }

        $html = '';
        $hasRows = false;
        foreach ($rows as $row) {
            $hasRows = true;
            $html .= '<tr data-core-list-row="' . self::escape($definition->resolveRowKey($row)) . '" class="group transition-colors hover:bg-neutral/20">';
            foreach ($columns as $column) {
                $html .= '<td data-core-list-column="' . self::escape($column->id) . '" class="' . self::escape(trim($column->cellClass . ' text-' . $column->align)) . '">' . $column->render($row) . '</td>';
            }
            if ($definition->rowActions !== []) {
                $html .= '<td data-core-list-column="actions" class="text-right whitespace-nowrap">' . $this->renderRowActions($definition, $row) . '</td>';
            }
            $html .= '</tr>';
        }

        $colspan = count($columns) + ($definition->rowActions !== [] ? 1 : 0);
        if (!$hasRows) {
            return '<tr data-core-list-empty="1"><td colspan="' . $colspan . '" class="py-8 text-center text-secondary">' . self::escape($emptyMessage) . '</td></tr>';
        }
        if ($includeClientEmpty) {
            $html .= '<tr data-core-list-client-empty hidden><td colspan="' . $colspan . '" class="py-8 text-center text-secondary">' . self::escape($emptyMessage) . '</td></tr>';
        }

        return $html;
    }

    /** @param array<string, mixed> $row */
    public function renderRowActions(ListDefinition $definition, array $row): string
    {
        $html = '<div data-core-list-actions="1" class="inline-flex items-center justify-end gap-2">';
        foreach ($definition->rowActions as $action) {
            if (!$action->isVisible($row)) {
                continue;
            }
            $attributes = $action->resolveAttributes($row);
            $hasIcon = $action->icon !== null;
            $class = $this->actionClass($action->variant, $hasIcon);
            if ($action->isPost()) {
                if (trim((string) ($attributes['action'] ?? '')) === '') {
                    throw new InvalidArgumentException('Una accion POST debe declarar action de fallback.');
                }
                unset($attributes['method'], $attributes['class'], $attributes['href']);
                $html .= '<form method="post" data-core-list-action-form="' . self::escape($action->id) . '" class="inline"' . self::renderAttributes($attributes) . '>';
                foreach ($action->resolveFields($row) as $name => $value) {
                    $html .= '<input type="hidden" name="' . self::escape($name) . '" value="' . self::escape((string) $value) . '">';
                }
                $html .= '<button type="submit" data-core-list-action="' . self::escape($action->id) . '" class="' . self::escape($class) . '" title="' . self::escape($action->label) . '" aria-label="' . self::escape($action->label) . '">';
                if ($hasIcon) {
                    $html .= '<i data-core-icon="' . self::escape((string) $action->icon) . '" class="h-4 w-4" aria-hidden="true"></i><span class="sr-only">' . self::escape($action->label) . '</span>';
                } else {
                    $html .= self::escape($action->label);
                }
                $html .= '</button></form>';
                continue;
            }
            $isLink = isset($attributes['href']) && trim((string) $attributes['href']) !== '';
            $html .= '<' . ($isLink ? 'a' : 'button type="button"') . ' data-core-list-action="' . self::escape($action->id) . '" class="' . self::escape($class) . '" title="' . self::escape($action->label) . '" aria-label="' . self::escape($action->label) . '"' . self::renderAttributes($attributes) . '>';
            if ($hasIcon) {
                $html .= '<i data-core-icon="' . self::escape((string) $action->icon) . '" class="h-4 w-4" aria-hidden="true"></i><span class="sr-only">' . self::escape($action->label) . '</span>';
            } else {
                $html .= self::escape($action->label);
            }
            $html .= '</' . ($isLink ? 'a' : 'button') . '>';
        }

        return $html . '</div>';
    }

    private function actionClass(string $variant, bool $iconOnly): string
    {
        $size = $iconOnly ? 'h-9 w-9' : 'min-h-9 px-3';
        $base = 'core-list-action inline-flex items-center justify-center rounded-md border text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-tertiary/30 ' . $size;

        return match ($variant) {
            'primary' => $base . ' border-tertiary bg-tertiary text-white hover:brightness-110',
            'danger' => $base . ' border-red-200 bg-red-50 text-red-600 hover:border-red-300 hover:bg-red-100',
            default => $base . ' border-secondary/20 bg-surface text-secondary hover:border-tertiary/40 hover:text-tertiary',
        };
    }

    /** @param array<string, scalar> $attributes */
    public static function renderAttributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            if (!preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.\-]*$/', (string) $name)) {
                continue;
            }
            $html .= ' ' . $name . '="' . self::escape((string) $value) . '"';
        }

        return $html;
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
