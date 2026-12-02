<?php
declare(strict_types=1);

if (!function_exists('landing_builder_templates_dir')) {
    function landing_builder_templates_dir(string $projectRoot): string
    {
        return $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'landings' . DIRECTORY_SEPARATOR . 'templates';
    }
}

if (!function_exists('landing_builder_ensure_templates_seeded')) {
    function landing_builder_ensure_templates_seeded(string $projectRoot): void
    {
        $templatesDir = landing_builder_templates_dir($projectRoot);
        if (!is_dir($templatesDir)) {
            @mkdir($templatesDir, 0755, true);
        }

        $existing = glob(rtrim($templatesDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.{html,htm}', GLOB_BRACE);
        if (is_array($existing) && count($existing) > 0) {
            return;
        }

        $seedDir = $projectRoot . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'landing_builder' . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'placeholders';
        if (!is_dir($seedDir)) {
            return;
        }

        $seedFiles = glob($seedDir . DIRECTORY_SEPARATOR . '*.html');
        if (!is_array($seedFiles) || $seedFiles === []) {
            return;
        }

        foreach ($seedFiles as $seedFile) {
            $target = rtrim($templatesDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . basename((string) $seedFile);
            if (!is_file($target)) {
                @copy((string) $seedFile, $target);
            }
        }
    }
}

if (!function_exists('landing_builder_list_templates')) {
    function landing_builder_list_templates(string $projectRoot): array
    {
        $templatesDir = landing_builder_templates_dir($projectRoot);
        if (!is_dir($templatesDir)) {
            return [];
        }

        $files = glob(rtrim($templatesDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.{html,htm}', GLOB_BRACE);
        if (!is_array($files) || $files === []) {
            return [];
        }

        $list = [];
        foreach ($files as $file) {
            $filename = basename((string) $file);
            $label = preg_replace('/\.(html?|HTML?)$/', '', $filename);
            $label = str_replace(['_', '-'], ' ', (string) $label);
            $label = trim(ucwords($label));
            if ($label === '') {
                $label = $filename;
            }
            $list[] = [
                'key' => $filename,
                'label' => $label,
                'path' => (string) $file,
            ];
        }

        usort($list, static fn(array $a, array $b): int => strcmp((string) $a['label'], (string) $b['label']));
        return $list;
    }
}

if (!function_exists('landing_builder_normalize_template_key')) {
    function landing_builder_normalize_template_key(string $templateKey, array $templates): string
    {
        $templateKey = trim($templateKey);
        $available = array_map(static fn(array $row): string => (string) ($row['key'] ?? ''), $templates);
        $available = array_values(array_filter($available, static fn(string $v): bool => $v !== ''));

        if ($templateKey === 'template_clean_01') {
            $templateKey = 'template_clean_01.html';
        }
        if (!in_array($templateKey, $available, true) && $templateKey !== '') {
            $alt = $templateKey . '.html';
            if (in_array($alt, $available, true)) {
                $templateKey = $alt;
            }
        }
        if (!in_array($templateKey, $available, true)) {
            $templateKey = $available[0] ?? '';
        }
        return $templateKey;
    }
}

if (!function_exists('landing_builder_load_template_html')) {
    function landing_builder_load_template_html(string $projectRoot, string $templateKey): ?string
    {
        $templateKey = trim($templateKey);
        if ($templateKey === '') {
            return null;
        }
        if (str_contains($templateKey, '..') || str_contains($templateKey, '/') || str_contains($templateKey, '\\')) {
            return null;
        }
        $path = landing_builder_templates_dir($projectRoot) . DIRECTORY_SEPARATOR . $templateKey;
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        return $raw === false ? null : $raw;
    }
}
