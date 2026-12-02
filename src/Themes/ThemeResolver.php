<?php

declare(strict_types=1);

namespace App\Themes;

use RuntimeException;

final class ThemeResolver
{
    private const MAX_REFERENCE_DEPTH = 24;

    public function resolve(array $theme): array
    {
        $version = (string) ($theme['schemaVersion'] ?? $theme['schema'] ?? ThemeSchema::LEGACY_VERSION);
        $isV2 = $version === ThemeSchema::VERSION;
        $extends = trim((string) ($theme['extends'] ?? ($isV2 ? 'enterprise' : 'legacy-default')));
        if ($extends === '') {
            $extends = $isV2 ? 'enterprise' : 'legacy-default';
        }
        $base = $this->merge(ThemeSchema::preset('legacy-default'), ThemeSchema::preset($extends));
        $tokens = is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [];

        if ($isV2) {
            $document = $this->merge($base, $tokens);
        } else {
            $legacy = $this->merge(ThemeSchema::legacyDefaults(), $tokens);
            $document = $this->merge($base, ['primitive' => $legacy]);
            $document['component'] = $this->merge(
                is_array($document['component'] ?? null) ? $document['component'] : [],
                is_array($legacy['components'] ?? null) ? $legacy['components'] : []
            );
        }

        $resolved = $this->normalizeAccessibleContrast($this->resolveReferences($document, $isV2));

        return [
            'schemaVersion' => ThemeSchema::VERSION,
            'sourceSchemaVersion' => $version,
            'extends' => $extends,
            'compatibility' => $isV2 ? 'native' : 'legacy-adapted',
            'tokens' => $resolved,
            'legacyTokens' => $this->legacyTokensFromResolved($resolved),
        ];
    }

    public function normalizeLegacyTokens(array $tokens): array
    {
        return $this->merge(ThemeSchema::legacyDefaults(), $tokens);
    }

    private function legacyTokensFromResolved(array $resolved): array
    {
        $primitive = is_array($resolved['primitive'] ?? null) ? $resolved['primitive'] : [];
        $legacy = $this->merge(ThemeSchema::legacyDefaults(), $primitive);
        $legacy['components'] = is_array($resolved['component'] ?? null)
            ? $resolved['component']
            : (is_array($legacy['components'] ?? null) ? $legacy['components'] : []);
        return $legacy;
    }

    /**
     * Preserves each theme's backgrounds and only replaces foreground values
     * that do not reach WCAG AA contrast against their direct surface.
     */
    private function normalizeAccessibleContrast(array $tokens): array
    {
        $pairs = [
            ['semantic.content.primary', 'semantic.surface.canvas'],
            ['semantic.content.secondary', 'semantic.surface.canvas'],
            ['semantic.content.muted', 'semantic.surface.canvas'],
            ['semantic.content.inverse', 'semantic.action.primary'],
            ['semantic.navigation.content', 'semantic.navigation.background'],
            ['semantic.navigation.muted', 'semantic.navigation.background'],
            ['semantic.navigation.active_content', 'semantic.navigation.active'],
            ['component.button.primary.content', 'component.button.primary.background'],
            ['component.button.secondary.content', 'component.button.secondary.background'],
            ['component.button.danger.content', 'component.button.danger.background'],
            ['component.input.content', 'component.input.background'],
            ['component.choice.content', 'component.choice.background'],
            ['component.select.triggerContent', 'component.select.triggerBackground'],
            ['component.card.content', 'component.card.background'],
            ['component.dashboardGrid.widget.content', 'component.dashboardGrid.widget.background'],
            ['component.dashboardGrid.kpi.content', 'component.dashboardGrid.kpi.background'],
            ['component.dashboardGrid.kpi.label', 'component.dashboardGrid.kpi.background'],
            ['component.dashboardGrid.kpi.value', 'component.dashboardGrid.kpi.background'],
            ['component.dashboardGrid.panel.content', 'component.dashboardGrid.panel.background'],
            ['component.table.headerContent', 'component.table.headerBackground'],
            ['component.table.rowContent', 'component.table.background'],
            ['component.modal.content', 'component.modal.background'],
            ['component.sidebar.content', 'component.sidebar.background'],
            ['component.sidebar.activeContent', 'component.sidebar.activeBackground'],
            ['component.topbar.content', 'component.topbar.background'],
            ['component.dropdown.content', 'component.dropdown.background'],
            ['component.toast.content', 'component.toast.background'],
            ['component.tooltip.content', 'component.tooltip.background'],
            ['component.tooltip.triggerContent', 'component.tooltip.triggerBackground'],
            ['component.tooltip.triggerHoverContent', 'component.tooltip.triggerHoverBackground'],
            ['component.tabs.content', 'component.tabs.background'],
            ['component.tabs.activeContent', 'component.tabs.activeBackground'],
            ['component.menu.content', 'component.menu.background'],
            ['component.hoverCard.content', 'component.hoverCard.background'],
            ['component.hoverCard.actionContent', 'component.hoverCard.actionBackground'],
            ['component.datepicker.content', 'component.datepicker.background'],
            ['component.datepicker.selectedContent', 'component.datepicker.selected'],
            ['component.filepond.content', 'component.filepond.background'],
            ['component.slideover.content', 'component.slideover.background'],
            ['component.floatingView.content', 'component.floatingView.background'],
            ['component.richEditor.content', 'component.richEditor.background'],
            ['component.richEditor.toolbarContent', 'component.richEditor.toolbarBackground'],
            ['component.richEditor.popoverContent', 'component.richEditor.popoverBackground'],
            ['component.richEditor.markerContent', 'component.richEditor.markerBackground'],
            ['component.tagInput.content', 'component.tagInput.background'],
            ['component.tagInput.tagContent', 'component.tagInput.tagBackground'],
            ['component.tagInput.dropdownContent', 'component.tagInput.dropdownBackground'],
            ['component.tagInput.optionSelectedContent', 'component.tagInput.optionSelected'],
            ['component.calendar.content', 'component.calendar.background'],
            ['component.calendar.buttonContent', 'component.calendar.buttonBackground'],
            ['component.calendar.eventContent', 'component.calendar.eventBackground'],
            ['component.dataGrid.content', 'component.dataGrid.background'],
            ['component.dataGrid.headerContent', 'component.dataGrid.headerBackground'],
            ['component.dataGrid.rowSelectedContent', 'component.dataGrid.rowSelected'],
            ['component.dataGrid.footerContent', 'component.dataGrid.footerBackground'],
            ['component.dataGrid.menuContent', 'component.dataGrid.menuBackground'],
        ];

        foreach (['success', 'warning', 'danger', 'info', 'special'] as $status) {
            $pairs[] = ['semantic.status.' . $status, 'semantic.status.' . $status . '_surface'];
        }

        foreach ($pairs as [$foregroundPath, $backgroundPath]) {
            $foreground = $this->readPath($tokens, $foregroundPath);
            $background = $this->readPath($tokens, $backgroundPath);
            if (!is_string($foreground) || !is_string($background)) {
                continue;
            }

            $accessible = $this->accessibleForeground($foreground, $background);
            if ($accessible !== $foreground) {
                $this->writePath($tokens, $foregroundPath, $accessible);
            }
        }

        return $tokens;
    }

    private function accessibleForeground(string $foreground, string $background): string
    {
        $currentRatio = $this->contrastRatio($foreground, $background);
        if ($currentRatio === null || $currentRatio >= 4.5) {
            return $foreground;
        }

        $candidates = ['#000000', '#FFFFFF'];
        usort($candidates, fn (string $left, string $right): int => ($this->contrastRatio($right, $background) ?? 0) <=> ($this->contrastRatio($left, $background) ?? 0));
        return $candidates[0];
    }

    private function contrastRatio(string $left, string $right): ?float
    {
        $leftRgb = $this->hexToRgb($left);
        $rightRgb = $this->hexToRgb($right);
        if ($leftRgb === null || $rightRgb === null) {
            return null;
        }

        $leftLuminance = $this->relativeLuminance($leftRgb);
        $rightLuminance = $this->relativeLuminance($rightRgb);
        return (max($leftLuminance, $rightLuminance) + 0.05) / (min($leftLuminance, $rightLuminance) + 0.05);
    }

    private function hexToRgb(string $value): ?array
    {
        $value = trim($value);
        if (preg_match('/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', $value, $match) !== 1) {
            return null;
        }

        $hex = $match[1];
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private function relativeLuminance(array $rgb): float
    {
        $channels = array_map(static function (int $channel): float {
            $channel /= 255;
            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return (0.2126 * $channels[0]) + (0.7152 * $channels[1]) + (0.0722 * $channels[2]);
    }

    private function writePath(array &$tokens, string $path, string $value): void
    {
        $segments = explode('.', $path);
        $cursor =& $tokens;
        foreach ($segments as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return;
            }
            $cursor =& $cursor[$segment];
        }
        $cursor = $value;
    }

    private function resolveReferences(array $document, bool $strict): array
    {
        $resolveNode = function ($value, array $trail = []) use (&$resolveNode, &$document, $strict) {
            if (is_array($value)) {
                $resolved = [];
                foreach ($value as $key => $child) {
                    $resolved[$key] = $resolveNode($child, $trail);
                }
                return $resolved;
            }
            if (!is_string($value)) {
                return $value;
            }

            if (preg_match('/^\{([a-zA-Z0-9_.\-]+)\}$/', $value, $match) === 1) {
                $path = $match[1];
                if (in_array($path, $trail, true) || count($trail) >= self::MAX_REFERENCE_DEPTH) {
                    throw new RuntimeException('Referencia circular de tema: ' . $path);
                }
                $target = $this->readPath($document, $path);
                if ($target === null && !str_starts_with($path, 'primitive.')) {
                    $target = $this->readPath($document, 'primitive.' . $path);
                }
                if ($target === null && $strict) {
                    throw new RuntimeException('Referencia de tema inexistente: ' . $path);
                }
                return $target === null ? $value : $resolveNode($target, [...$trail, $path]);
            }

            return preg_replace_callback('/\{([a-zA-Z0-9_.\-]+)\}/', function (array $match) use ($document): string {
                $target = $this->readPath($document, $match[1]);
                if ($target === null && !str_starts_with($match[1], 'primitive.')) {
                    $target = $this->readPath($document, 'primitive.' . $match[1]);
                }
                return is_scalar($target) ? (string) $target : $match[0];
            }, $value) ?? $value;
        };

        return $resolveNode($document);
    }

    private function readPath(array $document, string $path)
    {
        $value = $document;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($value)) {
                return null;
            }
            $candidateKeys = array_values(array_unique([
                $segment,
                str_replace('-', '_', $segment),
                str_replace('_', '-', $segment),
            ]));
            $found = false;
            foreach ($candidateKeys as $candidate) {
                if (array_key_exists($candidate, $value)) {
                    $value = $value[$candidate];
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return null;
            }
        }
        return $value;
    }

    private function merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (isset($base[$key]) && is_array($base[$key]) && is_array($value)) {
                $base[$key] = $this->merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
        return $base;
    }
}
