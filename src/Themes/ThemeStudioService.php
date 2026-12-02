<?php

declare(strict_types=1);

namespace App\Themes;

use RuntimeException;

final class ThemeStudioService
{
    private string $themesPath;
    private string $studioPath;
    private ThemeManager $manager;
    private ThemeValidator $validator;
    private ThemeResolver $resolver;

    public function __construct(string $themesPath, string $studioPath)
    {
        $this->themesPath = rtrim($themesPath, DIRECTORY_SEPARATOR);
        $this->studioPath = rtrim($studioPath, DIRECTORY_SEPARATOR);
        $this->manager = new ThemeManager($this->themesPath);
        $this->validator = new ThemeValidator();
        $this->resolver = new ThemeResolver();
    }

    public function catalog(): array
    {
        $themes = $this->manager->getThemes();
        $replacedLegacySlugs = [];
        foreach ($themes as $theme) {
            $replacementOf = strtolower(trim((string) (($theme['meta']['replacementOf'] ?? ''))));
            if ($replacementOf !== '') {
                $replacedLegacySlugs[$replacementOf] = true;
            }
        }

        $rows = [];
        foreach ($themes as $theme) {
            $slug = (string) ($theme['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $compatibility = (string) ($theme['resolved']['compatibility'] ?? 'legacy-adapted');
            if ($compatibility !== 'native' && isset($replacedLegacySlugs[$slug])) {
                continue;
            }

            $tokens = is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [];
            $colors = is_array($tokens['colors'] ?? null) ? $tokens['colors'] : [];
            $typography = is_array($tokens['typography'] ?? null) ? $tokens['typography'] : [];
            $rounded = is_array($tokens['rounded'] ?? null) ? $tokens['rounded'] : [];
            $resolvedTokens = is_array($theme['resolved']['tokens'] ?? null) ? $theme['resolved']['tokens'] : [];
            $sidebar = is_array($resolvedTokens['component']['sidebar'] ?? null) ? $resolvedTokens['component']['sidebar'] : [];
            $meta = is_array($theme['meta'] ?? null) ? $theme['meta'] : [];

            $rows[] = [
                'slug' => $slug,
                'name' => (string) ($theme['name'] ?? $slug),
                'description' => (string) ($theme['description'] ?? ''),
                'status' => $compatibility === 'native' ? 'native-v2' : 'legacy',
                'has_draft' => is_file($this->draftPath($slug)),
                'versions' => count($this->versions($slug)),
                'replacement_of' => strtolower(trim((string) ($meta['replacementOf'] ?? ''))),
                'primary' => (string) ($colors['primary'] ?? '#17191C'),
                'secondary' => (string) ($colors['secondary'] ?? '#636870'),
                'tertiary' => (string) ($colors['tertiary'] ?? '#FF6A00'),
                'neutral' => (string) ($colors['neutral'] ?? '#F2F3F5'),
                'surface' => (string) ($colors['surface'] ?? '#FFFFFF'),
                'font_display' => (string) (($typography['display']['fontFamily'] ?? 'Space Grotesk')),
                'font_body' => (string) (($typography['body']['fontFamily'] ?? 'Inter')),
                'font_label' => (string) (($typography['label']['fontFamily'] ?? 'IBM Plex Mono')),
                'radius_sm' => (string) ($rounded['sm'] ?? '3px'),
                'radius_md' => (string) ($rounded['md'] ?? '6px'),
                'radius_lg' => (string) ($rounded['lg'] ?? '10px'),
                'fonts_href' => (string) $this->manager->buildGoogleFontsHref($tokens),
                'sidebar_background' => (string) ($sidebar['background'] ?? '#070E1A'),
                'sidebar_content' => (string) ($sidebar['content'] ?? 'rgba(255,255,255,0.45)'),
                'sidebar_icon_color_mode' => (string) ($sidebar['iconColorMode'] ?? 'monochrome'),
                'sidebar_icon_color' => (string) ($sidebar['iconColor'] ?? ($sidebar['muted'] ?? '#94A3B8')),
                'sidebar_animated_icon_background' => (string) ($sidebar['animatedIconBackground'] ?? 'transparent'),
                'sidebar_divider' => (string) ($sidebar['divider'] ?? 'rgba(255,255,255,0.08)'),
                'sidebar_button_background' => (string) ($sidebar['buttonBackground'] ?? 'transparent'),
                'sidebar_button_content' => (string) ($sidebar['buttonContent'] ?? 'rgba(255,255,255,0.45)'),
                'sidebar_button_hover_background' => (string) ($sidebar['buttonHoverBackground'] ?? 'rgba(255,255,255,0.06)'),
                'sidebar_button_hover_content' => (string) ($sidebar['buttonHoverContent'] ?? '#FFFFFF'),
                'sidebar_button_active_background' => (string) ($sidebar['buttonActiveBackground'] ?? 'rgba(255,255,255,0.08)'),
                'sidebar_button_active_content' => (string) ($sidebar['buttonActiveContent'] ?? '#FFFFFF'),
                'sidebar_active_background' => (string) ($sidebar['activeBackground'] ?? (string) ($colors['tertiary'] ?? '#FF6A00')),
                'sidebar_active_content' => (string) ($sidebar['activeContent'] ?? '#FFFFFF'),
            ];
        }
        return $rows;
    }

    public function createDraft(string $slug): array
    {
        $slug = $this->validSlug($slug);
        $source = $this->readJson($this->themePath($slug));
        if ($source === null) {
            throw new RuntimeException('El tema de origen no existe.');
        }

        if ((string) ($source['schemaVersion'] ?? '') === ThemeSchema::VERSION) {
            $draft = $source;
        } else {
            $resolved = $this->resolver->resolve($source);
            $draft = [
                'slug' => $slug,
                'name' => (string) ($source['name'] ?? $slug),
                'description' => (string) ($source['description'] ?? ''),
                'schemaVersion' => ThemeSchema::VERSION,
                'extends' => 'enterprise',
                'meta' => [
                    'migrationSource' => 'legacy',
                    'draft' => true,
                ],
                'tokens' => is_array($resolved['tokens'] ?? null) ? $resolved['tokens'] : [],
            ];
        }

        $draft['schemaVersion'] = ThemeSchema::VERSION;
        $draft['meta'] = is_array($draft['meta'] ?? null) ? $draft['meta'] : [];
        $draft['meta']['draft'] = true;
        $draft['meta']['updatedAt'] = gmdate(DATE_ATOM);
        $this->writeJson($this->draftPath($slug), $draft);
        return $draft;
    }

    public function draft(string $slug): ?array
    {
        return $this->readJson($this->draftPath($this->validSlug($slug)));
    }

    public function saveDraft(string $slug, array $input): array
    {
        $slug = $this->validSlug($slug);
        $draft = $this->draft($slug);
        $targetSlug = $slug;

        if ($draft === null) {
            $source = $this->readJson($this->themePath($slug));
            if ($source === null) {
                throw new RuntimeException('El tema de origen no existe.');
            }
            if ((string) ($source['schemaVersion'] ?? '') === ThemeSchema::VERSION) {
                $draft = $this->createDraft($slug);
            } else {
                $copySlug = strtolower(trim((string) ($input['copy_slug'] ?? '')));
                if ($copySlug === '') {
                    throw new RuntimeException('Debes indicar un slug para la copia editable.');
                }
                $targetSlug = $this->validSlug($copySlug);
                if ($targetSlug === $slug) {
                    throw new RuntimeException('La copia editable debe usar un slug distinto al tema legacy.');
                }
                if ($this->readJson($this->themePath($targetSlug)) !== null || $this->draft($targetSlug) !== null) {
                    throw new RuntimeException('Ya existe un tema o borrador con ese slug.');
                }
                $draft = $this->buildDraftFromSource($source, $slug, $targetSlug);
                $copyName = trim((string) ($input['copy_name'] ?? $input['name'] ?? ''));
                if ($copyName === '') {
                    throw new RuntimeException('Debes indicar un nombre para la copia editable.');
                }
                $draft['name'] = mb_substr($copyName, 0, 120);
                $draft['slug'] = $targetSlug;
            }
        }

        $preset = strtolower(trim((string) ($input['preset'] ?? $draft['extends'] ?? 'enterprise')));
        if (!ThemeSchema::hasPreset($preset) || $preset === 'legacy-default') {
            throw new RuntimeException('Preset estructural no válido.');
        }

        $draft['name'] = mb_substr(trim((string) ($input['name'] ?? $draft['name'] ?? $targetSlug)), 0, 120);
        $draft['description'] = mb_substr(trim((string) ($input['description'] ?? $draft['description'] ?? '')), 0, 500);
        $draft['extends'] = $preset;
        $draft['schemaVersion'] = ThemeSchema::VERSION;
        $draft['slug'] = $targetSlug;
        $draft['tokens'] = is_array($draft['tokens'] ?? null) ? $draft['tokens'] : [];

        $map = [
            'color_primary' => ['primitive', 'colors', 'primary'],
            'color_secondary' => ['primitive', 'colors', 'secondary'],
            'color_tertiary' => ['primitive', 'colors', 'tertiary'],
            'color_neutral' => ['primitive', 'colors', 'neutral'],
            'color_surface' => ['primitive', 'colors', 'surface'],
            'color_on_primary' => ['primitive', 'colors', 'on_primary'],
            'status_success' => ['semantic', 'status', 'success'],
            'status_success_surface' => ['semantic', 'status', 'success_surface'],
            'status_success_border' => ['semantic', 'status', 'success_border'],
            'status_warning' => ['semantic', 'status', 'warning'],
            'status_warning_surface' => ['semantic', 'status', 'warning_surface'],
            'status_warning_border' => ['semantic', 'status', 'warning_border'],
            'status_danger' => ['semantic', 'status', 'danger'],
            'status_danger_surface' => ['semantic', 'status', 'danger_surface'],
            'status_danger_border' => ['semantic', 'status', 'danger_border'],
            'status_info' => ['semantic', 'status', 'info'],
            'status_info_surface' => ['semantic', 'status', 'info_surface'],
            'status_info_border' => ['semantic', 'status', 'info_border'],
            'status_special' => ['semantic', 'status', 'special'],
            'status_special_surface' => ['semantic', 'status', 'special_surface'],
            'status_special_border' => ['semantic', 'status', 'special_border'],
            'data_series_1' => ['semantic', 'data', 'series_1'],
            'data_series_2' => ['semantic', 'data', 'series_2'],
            'data_series_3' => ['semantic', 'data', 'series_3'],
            'data_series_4' => ['semantic', 'data', 'series_4'],
            'data_series_5' => ['semantic', 'data', 'series_5'],
            'data_grid' => ['semantic', 'data', 'grid'],
            'data_axis' => ['semantic', 'data', 'axis'],
            'font_display' => ['primitive', 'typography', 'display', 'fontFamily'],
            'font_body' => ['primitive', 'typography', 'body', 'fontFamily'],
            'font_label' => ['primitive', 'typography', 'label', 'fontFamily'],
            'radius_sm' => ['primitive', 'rounded', 'sm'],
            'radius_md' => ['primitive', 'rounded', 'md'],
            'radius_lg' => ['primitive', 'rounded', 'lg'],
            'radius_xl' => ['primitive', 'rounded', 'xl'],
            'recipe_button' => ['recipes', 'button', 'variant'],
            'recipe_card' => ['recipes', 'card', 'variant'],
            'recipe_table' => ['recipes', 'table', 'variant'],
            'recipe_list' => ['recipes', 'list', 'variant'],
            'recipe_detail' => ['recipes', 'detail', 'variant'],
            'recipe_form' => ['recipes', 'form', 'variant'],
            'recipe_overlay' => ['recipes', 'overlay', 'variant'],
            'recipe_density' => ['recipes', 'density'],
            'layout_shell' => ['layout', 'shell'],
            'layout_dashboard' => ['layout', 'dashboard'],
            'layout_form' => ['layout', 'form'],
            'layout_table' => ['layout', 'table'],
            'layout_list' => ['layout', 'list'],
            'layout_detail' => ['layout', 'detail', 'mode'],
            'sidebar_background' => ['component', 'sidebar', 'background'],
            'sidebar_content' => ['component', 'sidebar', 'content'],
            'sidebar_icon_color' => ['component', 'sidebar', 'iconColor'],
            'sidebar_animated_icon_background' => ['component', 'sidebar', 'animatedIconBackground'],
            'sidebar_divider' => ['component', 'sidebar', 'divider'],
            'sidebar_button_background' => ['component', 'sidebar', 'buttonBackground'],
            'sidebar_button_content' => ['component', 'sidebar', 'buttonContent'],
            'sidebar_button_hover_background' => ['component', 'sidebar', 'buttonHoverBackground'],
            'sidebar_button_hover_content' => ['component', 'sidebar', 'buttonHoverContent'],
            'sidebar_button_active_background' => ['component', 'sidebar', 'buttonActiveBackground'],
            'sidebar_button_active_content' => ['component', 'sidebar', 'buttonActiveContent'],
            'sidebar_active_background' => ['component', 'sidebar', 'activeBackground'],
            'sidebar_active_content' => ['component', 'sidebar', 'activeContent'],
            'input_background' => ['component', 'input', 'background'],
            'input_border' => ['component', 'input', 'border'],
            'choice_selected_background' => ['component', 'choice', 'selectedBackground'],
            'choice_accent' => ['component', 'choice', 'accent'],
            'select_trigger_background' => ['component', 'select', 'triggerBackground'],
            'select_menu_background' => ['component', 'select', 'menuBackground'],
            'select_option_selected' => ['component', 'select', 'optionSelected'],
            'tabs_active_background' => ['component', 'tabs', 'activeBackground'],
            'menu_hover_background' => ['component', 'menu', 'hoverBackground'],
            'tooltip_trigger_background' => ['component', 'tooltip', 'triggerBackground'],
            'datepicker_selected' => ['component', 'datepicker', 'selected'],
            'datepicker_hover' => ['component', 'datepicker', 'hover'],
            'filepond_background' => ['component', 'filepond', 'background'],
            'filepond_accent' => ['component', 'filepond', 'accent'],
            'slideover_background' => ['component', 'slideover', 'background'],
            'slideover_backdrop' => ['component', 'slideover', 'backdrop'],
            'floating_view_background' => ['component', 'floatingView', 'background'],
            'floating_view_action_hover' => ['component', 'floatingView', 'actionHover'],
            'rich_editor_background' => ['component', 'richEditor', 'background'],
            'rich_editor_toolbar_background' => ['component', 'richEditor', 'toolbarBackground'],
            'tag_input_tag_background' => ['component', 'tagInput', 'tagBackground'],
            'tag_input_accent' => ['component', 'tagInput', 'optionSelected'],
            'calendar_today_background' => ['component', 'calendar', 'todayBackground'],
            'calendar_event_background' => ['component', 'calendar', 'eventBackground'],
            'data_grid_header_background' => ['component', 'dataGrid', 'headerBackground'],
            'data_grid_row_hover' => ['component', 'dataGrid', 'rowHover'],
        ];
        foreach ($map as $field => $path) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $this->setPath($draft['tokens'], $path, trim((string) $input[$field]));
        }
        if (array_key_exists('sidebar_icon_color_mode', $input)) {
            $iconColorMode = strtolower(trim((string) $input['sidebar_icon_color_mode']));
            if (in_array($iconColorMode, ['monochrome', 'palette'], true)) {
                $this->setPath($draft['tokens'], ['component', 'sidebar', 'iconColorMode'], $iconColorMode);
            }
        }
        foreach ($input as $field => $value) {
            if (!is_string($field) || !str_starts_with($field, 'sidebar_icon_')) {
                continue;
            }
            $viewId = strtolower(trim(substr($field, strlen('sidebar_icon_'))));
            if ($viewId === '' || preg_match('/^[a-z0-9_\-]+$/', $viewId) !== 1) {
                continue;
            }
            $paletteValue = trim((string) $value);
            if ($paletteValue === '') {
                continue;
            }
            $this->setPath(
                $draft['tokens'],
                ['component', 'sidebar', 'iconPalette', $viewId],
                $paletteValue
            );
        }

        $draft['meta'] = is_array($draft['meta'] ?? null) ? $draft['meta'] : [];
        $draft['meta']['draft'] = true;
        $draft['meta']['updatedAt'] = gmdate(DATE_ATOM);
        $validation = $this->validator->validate($draft);
        if (!($validation['ok'] ?? false)) {
            throw new RuntimeException(implode(' ', $validation['errors'] ?? ['Borrador inválido.']));
        }
        $this->resolver->resolve($draft);
        $this->writeJson($this->draftPath($targetSlug), $draft);
        return $draft;
    }

    public function publish(string $slug): array
    {
        $slug = $this->validSlug($slug);
        $draft = $this->draft($slug);
        if ($draft === null) {
            throw new RuntimeException('No existe un borrador para publicar.');
        }
        $validation = $this->validator->validate($draft);
        if (!($validation['ok'] ?? false)) {
            throw new RuntimeException(implode(' ', $validation['errors'] ?? ['Borrador inválido.']));
        }
        $this->resolver->resolve($draft);
        $this->archiveCurrent($slug);
        $draft['meta'] = is_array($draft['meta'] ?? null) ? $draft['meta'] : [];
        $draft['meta']['draft'] = false;
        $draft['meta']['publishedAt'] = gmdate(DATE_ATOM);
        $this->writeJson($this->themePath($slug), $draft);
        @unlink($this->draftPath($slug));
        return $draft;
    }

    public function rollback(string $slug, string $version): array
    {
        $slug = $this->validSlug($slug);
        $version = basename(trim($version));
        if (preg_match('/^[0-9]{8}_[0-9]{6}_[a-f0-9]{8}\.json$/', $version) !== 1) {
            throw new RuntimeException('Versión de rollback no válida.');
        }
        $versionPath = $this->versionsPath($slug) . DIRECTORY_SEPARATOR . $version;
        $payload = $this->readJson($versionPath);
        if ($payload === null) {
            throw new RuntimeException('La versión solicitada no existe.');
        }
        $this->archiveCurrent($slug);
        $this->writeJson($this->themePath($slug), $payload);
        return $payload;
    }

    public function versions(string $slug): array
    {
        $path = $this->versionsPath($this->validSlug($slug));
        if (!is_dir($path)) {
            return [];
        }
        $files = glob($path . DIRECTORY_SEPARATOR . '*.json') ?: [];
        rsort($files);
        return array_map(static fn (string $file): array => [
            'file' => basename($file),
            'date' => date('Y-m-d H:i:s', (int) filemtime($file)),
        ], $files);
    }

    public function purgeThemeArtifacts(string $slug): void
    {
        $slug = $this->validSlug($slug);
        $draftPath = $this->draftPath($slug);
        if (is_file($draftPath)) {
            @unlink($draftPath);
        }
        $versionsPath = $this->versionsPath($slug);
        if (is_dir($versionsPath)) {
            foreach (glob($versionsPath . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($versionsPath);
        }
    }

    private function archiveCurrent(string $slug): void
    {
        $current = $this->readJson($this->themePath($slug));
        if ($current === null) {
            return;
        }
        $hash = substr(hash('sha256', json_encode($current)), 0, 8);
        $file = gmdate('Ymd_His') . '_' . $hash . '.json';
        $this->writeJson($this->versionsPath($slug) . DIRECTORY_SEPARATOR . $file, $current);
    }

    private function buildDraftFromSource(array $source, string $sourceSlug, string $targetSlug): array
    {
        $resolved = $this->resolver->resolve($source);
        return [
            'slug' => $targetSlug,
            'name' => (string) ($source['name'] ?? $targetSlug),
            'description' => (string) ($source['description'] ?? ''),
            'schemaVersion' => ThemeSchema::VERSION,
            'extends' => 'enterprise',
            'meta' => [
                'migrationSource' => 'legacy',
                'draft' => true,
                'sourceSlug' => $sourceSlug,
                'replacementOf' => $sourceSlug,
                'isUserCopy' => true,
            ],
            'tokens' => is_array($resolved['tokens'] ?? null) ? $resolved['tokens'] : [],
        ];
    }

    private function setPath(array &$target, array $path, string $value): void
    {
        $cursor =& $target;
        foreach ($path as $index => $segment) {
            if ($index === count($path) - 1) {
                $cursor[$segment] = $value;
                return;
            }
            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }
            $cursor =& $cursor[$segment];
        }
    }

    private function writeJson(string $path, array $payload): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo preparar el repositorio del Studio.');
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . PHP_EOL, LOCK_EX) === false) {
            @unlink($tmp);
            throw new RuntimeException('No se pudo guardar el tema de forma atómica.');
        }
        // En Linux rename reemplaza el destino de forma atómica. Algunos volúmenes
        // Windows/SMB no permiten ese reemplazo aunque sí permitan escribir: en
        // ese caso copiamos el temporal sobre el destino sin borrar la versión
        // vigente antes de tener un contenido válido.
        if (@rename($tmp, $path)) {
            return;
        }
        if (@copy($tmp, $path)) {
            @unlink($tmp);
            return;
        }
        @unlink($tmp);
        throw new RuntimeException('No se pudo reemplazar el borrador del tema.');
    }

    private function readJson(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded) ? $decoded : null;
    }

    private function validSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        if ($slug === '' || preg_match('/^[a-z0-9\-]+$/', $slug) !== 1) {
            throw new RuntimeException('Slug de tema inválido.');
        }
        return $slug;
    }

    private function themePath(string $slug): string
    {
        return $this->themesPath . DIRECTORY_SEPARATOR . $slug . '.json';
    }

    private function draftPath(string $slug): string
    {
        return $this->studioPath . DIRECTORY_SEPARATOR . 'drafts' . DIRECTORY_SEPARATOR . $slug . '.json';
    }

    private function versionsPath(string $slug): string
    {
        return $this->studioPath . DIRECTORY_SEPARATOR . 'versions' . DIRECTORY_SEPARATOR . $slug;
    }
}
