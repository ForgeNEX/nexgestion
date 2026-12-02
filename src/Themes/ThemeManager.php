<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */


namespace App\Themes;

use ZipArchive;

class ThemeManager
{
    private string $themesPath;
    private string $defaultSlug;
    private ThemeResolver $resolver;
    private ThemeValidator $validator;

    public function __construct(string $themesPath, string $defaultSlug = 'nexo-foundation')
    {
        $this->themesPath = rtrim($themesPath, DIRECTORY_SEPARATOR);
        $this->defaultSlug = $defaultSlug;
        $this->resolver = new ThemeResolver();
        $this->validator = new ThemeValidator();
    }

    public function getThemes(): array
    {
        if (!is_dir($this->themesPath)) {
            return [];
        }

        $files = scandir($this->themesPath);
        if ($files === false) {
            return [];
        }

        $themes = [];
        foreach ($files as $file) {
            if (!str_ends_with($file, '.json')) {
                continue;
            }

            $theme = $this->readThemeFile($this->themesPath . DIRECTORY_SEPARATOR . $file);
            if ($theme === null) {
                continue;
            }

            $themes[] = $theme;
        }

        usort($themes, static function (array $a, array $b): int {
            return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        return $themes;
    }

    public function getThemeBySlug(?string $slug): ?array
    {
        $slug = strtolower(trim((string) $slug));
        if ($slug === '' || !preg_match('/^[a-z0-9\-]+$/', $slug)) {
            return null;
        }

        $path = $this->themesPath . DIRECTORY_SEPARATOR . $slug . '.json';
        return $this->readThemeFile($path);
    }

    public function resolveTheme(?string $slug): array
    {
        $selected = $this->getThemeBySlug($slug);
        if ($selected !== null) {
            return $selected;
        }

        $default = $this->getThemeBySlug($this->defaultSlug);
        if ($default !== null) {
            return $default;
        }

        $all = $this->getThemes();
        if (!empty($all)) {
            return $all[0];
        }

        return [
            'slug' => 'fallback',
            'name' => 'Fallback',
            'description' => 'Tema base de respaldo.',
            'tokens' => $this->defaultTokens(),
        ];
    }

    public function isValidThemeSlug(?string $slug): bool
    {
        return $this->getThemeBySlug($slug) !== null;
    }

    public function installThemeFromZipPath(string $zipPath): array
    {
        if (!is_file($zipPath)) {
            return ['ok' => false, 'error' => 'ZIP de tema no encontrado.'];
        }
        if (!class_exists(ZipArchive::class)) {
            return ['ok' => false, 'error' => 'Extensión ZIP no disponible en PHP.'];
        }

        $tmpDir = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'theme_import_' . uniqid('', true);
        if (!@mkdir($tmpDir, 0775, true) && !is_dir($tmpDir)) {
            return ['ok' => false, 'error' => 'No se pudo preparar carpeta temporal para importar tema.'];
        }

        $zip = new ZipArchive();
        try {
            if ($zip->open($zipPath) !== true) {
                return ['ok' => false, 'error' => 'No se pudo abrir ZIP del tema.'];
            }
            if (!$zip->extractTo($tmpDir)) {
                $zip->close();
                return ['ok' => false, 'error' => 'No se pudo extraer ZIP del tema.'];
            }
            $zip->close();

            $candidates = glob($tmpDir . DIRECTORY_SEPARATOR . '*.json') ?: [];
            if (empty($candidates)) {
                $deep = glob($tmpDir . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . '*.json') ?: [];
                $candidates = $deep;
            }
            if (empty($candidates)) {
                return ['ok' => false, 'error' => 'El ZIP no contiene un tema JSON válido.'];
            }

            $raw = @file_get_contents((string) $candidates[0]);
            if (!is_string($raw) || trim($raw) === '') {
                return ['ok' => false, 'error' => 'No se pudo leer el JSON del tema.'];
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return ['ok' => false, 'error' => 'El JSON del tema es inválido.'];
            }

            $validation = $this->validator->validate($decoded);
            if (!($validation['ok'] ?? false)) {
                return ['ok' => false, 'error' => implode(' ', $validation['errors'] ?? ['Tema inválido.'])];
            }
            $slug = strtolower(trim((string) ($decoded['slug'] ?? '')));
            $schemaVersion = (string) ($decoded['schemaVersion'] ?? $decoded['schema'] ?? ThemeSchema::LEGACY_VERSION);
            $sourceTokens = is_array($decoded['tokens'] ?? null) ? $decoded['tokens'] : [];

            $theme = [
                'slug' => $slug,
                'name' => trim((string) ($decoded['name'] ?? $slug)),
                'description' => trim((string) ($decoded['description'] ?? '')),
                'schemaVersion' => $schemaVersion,
                'extends' => trim((string) ($decoded['extends'] ?? '')),
                'tokens' => $schemaVersion === ThemeSchema::VERSION
                    ? $sourceTokens
                    : $this->normalizeTokens($sourceTokens),
            ];

            if (!is_dir($this->themesPath) && !@mkdir($this->themesPath, 0775, true) && !is_dir($this->themesPath)) {
                return ['ok' => false, 'error' => 'No se pudo crear la carpeta de temas.'];
            }
            $target = $this->themesPath . DIRECTORY_SEPARATOR . $slug . '.json';
            $json = json_encode($theme, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if (!is_string($json) || @file_put_contents($target, $json . PHP_EOL) === false) {
                return ['ok' => false, 'error' => 'No se pudo guardar el tema en disco.'];
            }

            return ['ok' => true, 'slug' => $slug, 'theme' => $theme];
        } finally {
            $this->deleteDirRecursive($tmpDir);
        }
    }

    public function deleteThemeBySlug(string $slug): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '' || !preg_match('/^[a-z0-9\-]+$/', $slug)) {
            return ['ok' => false, 'error' => 'Slug de tema inválido.'];
        }
        if ($slug === strtolower($this->defaultSlug)) {
            return ['ok' => false, 'error' => 'No se puede eliminar el tema por defecto.'];
        }

        $path = $this->themesPath . DIRECTORY_SEPARATOR . $slug . '.json';
        if (!is_file($path)) {
            return ['ok' => false, 'error' => 'El tema no existe en disco.'];
        }
        if (!@unlink($path)) {
            return ['ok' => false, 'error' => 'No se pudo eliminar el archivo del tema.'];
        }
        return ['ok' => true, 'slug' => $slug];
    }

    public function buildGoogleFontsHref(array $themeTokens): string
    {
        $fontsVersion = '1';
        $fontsPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'theme-fonts-local.css';
        if (is_file($fontsPath)) {
            $fontsVersion = (string) filemtime($fontsPath);
        }
        if (function_exists('app_path')) {
            return app_path('assets/css/theme-fonts-local.css?v=' . rawurlencode($fontsVersion));
        }
        return 'assets/css/theme-fonts-local.css?v=' . rawurlencode($fontsVersion);
    }

    private function readThemeFile(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        $slug = strtolower(trim((string) ($decoded['slug'] ?? '')));
        if ($slug === '' || !preg_match('/^[a-z0-9\-]+$/', $slug)) {
            return null;
        }

        $sourceTokens = is_array($decoded['tokens'] ?? null) ? $decoded['tokens'] : [];
        try {
            $resolved = $this->resolver->resolve($decoded);
        } catch (\RuntimeException $exception) {
            return null;
        }
        $tokens = is_array($resolved['legacyTokens'] ?? null)
            ? $resolved['legacyTokens']
            : $this->normalizeTokens($sourceTokens);

        return [
            'slug' => $slug,
            'name' => trim((string) ($decoded['name'] ?? $slug)),
            'description' => trim((string) ($decoded['description'] ?? '')),
            'meta' => is_array($decoded['meta'] ?? null) ? $decoded['meta'] : [],
            'tokens' => $tokens,
            'resolved' => $resolved,
        ];
    }

    public function compileThemeCss(array $theme, string $selector = ':root'): string
    {
        $resolved = is_array($theme['resolved']['tokens'] ?? null)
            ? $theme['resolved']['tokens']
            : $this->resolver->resolve($theme)['tokens'];
        return (new ThemeCompiler())->compileCss($resolved, $selector);
    }

    public function buildRuntimePayload(array $theme, string $layoutMode = 'theme', bool $designSystemV2Enabled = true): array
    {
        $resolved = is_array($theme['resolved'] ?? null) ? $theme['resolved'] : [];
        $tokens = is_array($resolved['tokens'] ?? null) ? $resolved['tokens'] : [];
        $legacy = is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [];
        $colors = is_array($legacy['colors'] ?? null) ? $legacy['colors'] : [];
        $typography = is_array($legacy['typography'] ?? null) ? $legacy['typography'] : [];
        $rounded = is_array($legacy['rounded'] ?? null) ? $legacy['rounded'] : [];
        $recipes = is_array($tokens['recipes'] ?? null) ? $tokens['recipes'] : [];
        $layout = is_array($tokens['layout'] ?? null) ? $tokens['layout'] : [];
        $sidebar = is_array($tokens['component']['sidebar'] ?? null) ? $tokens['component']['sidebar'] : [];
        $meta = is_array($theme['meta'] ?? null) ? $theme['meta'] : [];
        $native = $designSystemV2Enabled && (string) ($resolved['compatibility'] ?? '') === 'native';

        $primary = (string) ($colors['primary'] ?? '#17191C');
        $tertiary = (string) ($colors['tertiary'] ?? '#FF6A00');
        $appearance = strtolower(trim((string) ($meta['appearance'] ?? 'light')));
        if (!in_array($appearance, ['light', 'dark'], true)) {
            $appearance = 'light';
        }
        if (!in_array($layoutMode, ['theme', 'user'], true)) {
            $layoutMode = 'theme';
        }

        $browserColor = $native
            ? trim((string) ($tokens['semantic']['surface']['canvas'] ?? ''))
            : trim($tertiary);
        if (preg_match('/^#[0-9a-f]{6}$/i', $browserColor) !== 1) {
            $browserColor = '#F2F3F5';
        }

        $logoColor = $tertiary;
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $tertiary) === 1) {
            $hex = strtolower($tertiary);
            if (strlen($hex) === 4) {
                $hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
            }
            $red = hexdec(substr($hex, 1, 2));
            $green = hexdec(substr($hex, 3, 2));
            $blue = hexdec(substr($hex, 5, 2));
            if (((0.2126 * $red + 0.7152 * $green + 0.0722 * $blue) / 255) > 0.72) {
                $logoColor = $primary;
            }
        } else {
            $logoColor = $primary;
        }

        return [
            'slug' => (string) ($theme['slug'] ?? 'legacy'),
            'appearance' => $appearance,
            'browserColor' => $browserColor,
            'logoColor' => $logoColor,
            'fontsHref' => $this->buildGoogleFontsHref($legacy),
            'css' => $native ? $this->compileThemeCss($theme) : '',
            'attributes' => [
                'data-ds-v2' => $native ? '1' : '0',
                'data-ds-theme' => (string) ($theme['slug'] ?? 'legacy'),
                'data-ds-appearance' => $appearance,
                'data-ds-preset' => trim((string) ($resolved['extends'] ?? 'enterprise')),
                'data-ds-button' => trim((string) ($recipes['button']['variant'] ?? 'solid')),
                'data-ds-card' => trim((string) ($recipes['card']['variant'] ?? 'outlined')),
                'data-ds-table' => trim((string) ($recipes['table']['variant'] ?? 'contained')),
                'data-ds-layout-shell' => trim((string) ($layout['shell'] ?? 'sidebar')),
                'data-ds-navigation-surface' => trim((string) ($recipes['navigation']['surface'] ?? 'standard')),
                'data-ds-dashboard-surface' => trim((string) ($recipes['dashboard']['surface'] ?? 'standard')),
                'data-ds-dashboard-kpi' => trim((string) ($recipes['dashboard']['kpi'] ?? 'standard')),
                'data-ds-dashboard-panels' => trim((string) ($recipes['dashboard']['panels'] ?? 'standard')),
                'data-ds-layout-dashboard' => trim((string) ($layout['dashboard'] ?? 'modular-grid')),
                'data-ds-list' => trim((string) ($recipes['list']['variant'] ?? $recipes['table']['variant'] ?? 'contained')),
                'data-ds-detail' => trim((string) ($recipes['detail']['variant'] ?? 'standard')),
                'data-ds-form' => trim((string) ($recipes['form']['variant'] ?? 'sectioned')),
                'data-ds-overlay' => trim((string) ($recipes['overlay']['variant'] ?? 'standard')),
                'data-ds-density' => trim((string) ($recipes['density'] ?? 'comfortable')),
                'data-ds-layout-list' => trim((string) ($layout['list'] ?? $layout['table'] ?? 'contained')),
                'data-ds-layout-detail' => trim((string) ($layout['detail']['mode'] ?? 'split')),
                'data-ds-layout-mode' => $native ? $layoutMode : 'user',
            ],
            'variables' => [
                '--color-primary' => $primary,
                '--color-secondary' => (string) ($colors['secondary'] ?? '#636870'),
                '--color-tertiary' => $tertiary,
                '--color-neutral' => (string) ($colors['neutral'] ?? '#F2F3F5'),
                '--color-surface' => (string) ($colors['surface'] ?? '#FFFFFF'),
                '--font-body' => (string) ($typography['body']['fontFamily'] ?? 'Inter'),
                '--font-display' => (string) ($typography['display']['fontFamily'] ?? 'Space Grotesk'),
                '--font-label' => (string) ($typography['label']['fontFamily'] ?? 'IBM Plex Mono'),
                '--radius-sm' => (string) ($rounded['sm'] ?? '3px'),
                '--radius-md' => (string) ($rounded['md'] ?? '6px'),
                '--radius-lg' => (string) ($rounded['lg'] ?? '10px'),
                '--sidebar-clickup-bg' => trim((string) ($sidebar['background'] ?? $primary)),
                '--sidebar-clickup-content' => trim((string) ($sidebar['content'] ?? 'rgba(255,255,255,0.45)')),
                '--sidebar-clickup-divider' => trim((string) ($sidebar['divider'] ?? 'rgba(255,255,255,0.08)')),
                '--sidebar-clickup-button-bg' => trim((string) ($sidebar['buttonBackground'] ?? 'transparent')),
                '--sidebar-clickup-button-content' => trim((string) ($sidebar['buttonContent'] ?? 'rgba(255,255,255,0.45)')),
                '--sidebar-clickup-button-hover-bg' => trim((string) ($sidebar['buttonHoverBackground'] ?? 'rgba(255,255,255,0.06)')),
                '--sidebar-clickup-button-hover-content' => trim((string) ($sidebar['buttonHoverContent'] ?? '#FFFFFF')),
                '--sidebar-clickup-button-active-bg' => trim((string) ($sidebar['buttonActiveBackground'] ?? 'rgba(255,255,255,0.08)')),
                '--sidebar-clickup-button-active-content' => trim((string) ($sidebar['buttonActiveContent'] ?? '#FFFFFF')),
                '--sidebar-clickup-active-accent' => trim((string) ($sidebar['activeBackground'] ?? $tertiary)),
                '--sidebar-clickup-active-content' => trim((string) ($sidebar['activeContent'] ?? '#FFFFFF')),
            ],
        ];
    }

    public function resolveThemeWithPreset(?string $slug, string $preset): array
    {
        $theme = $this->resolveTheme($slug);
        if (!ThemeSchema::hasPreset($preset) || $preset === 'legacy-default') {
            $preset = 'enterprise';
        }
        $source = [
            'slug' => (string) ($theme['slug'] ?? 'preview'),
            'name' => (string) ($theme['name'] ?? 'Preview'),
            'extends' => $preset,
            'tokens' => is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [],
        ];
        $theme['resolved'] = $this->resolver->resolve($source);
        return $theme;
    }

    private function normalizeTokens(array $tokens): array
    {
        return $this->resolver->normalizeLegacyTokens($tokens);
    }

    private function defaultTokens(): array
    {
        return ThemeSchema::legacyDefaults();
    }

    private function extractFontFamilies(array $tokens): array
    {
        $fonts = [];
        $fonts[] = (string) (($tokens['typography']['display']['fontFamily'] ?? ''));
        $fonts[] = (string) (($tokens['typography']['h1']['fontFamily'] ?? ''));
        $fonts[] = (string) (($tokens['typography']['body']['fontFamily'] ?? ''));
        $fonts[] = (string) (($tokens['typography']['label']['fontFamily'] ?? ''));

        return array_values(array_unique(array_filter(array_map('trim', $fonts), static fn (string $font): bool => $font !== '')));
    }

    private function deleteDirRecursive(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $items = scandir($path);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $target = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($target)) {
                $this->deleteDirRecursive($target);
            } else {
                @unlink($target);
            }
        }
        @rmdir($path);
    }
}

