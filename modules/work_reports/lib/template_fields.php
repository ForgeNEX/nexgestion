<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

function work_reports_slugify_field_key(string $value, int $index = 0): string
{
    $value = trim($value);
    if ($value === '') {
        return 'campo_' . ($index + 1);
    }

    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (is_string($ascii) && $ascii !== '') {
            $value = $ascii;
        }
    }

    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? '';
    $value = trim($value, '_');

    return $value !== '' ? $value : 'campo_' . ($index + 1);
}

function work_reports_normalize_template_field(array $field, int $index = 0): array
{
    $allowedTypes = ['text', 'photo', 'doc', 'check'];
    $type = (string) ($field['type'] ?? 'text');
    if (!in_array($type, $allowedTypes, true)) {
        $type = 'text';
    }

    $label = trim((string) ($field['label'] ?? ''));
    if ($label === '') {
        $label = 'Campo ' . ($index + 1);
    }

    $key = work_reports_slugify_field_key((string) ($field['key'] ?? $label), $index);
    $dependsOn = work_reports_slugify_field_key((string) ($field['depends_on'] ?? ''), $index);

    return [
        'key' => $key,
        'type' => $type,
        'label' => $label,
        'required' => !empty($field['required']),
        'placeholder' => trim((string) ($field['placeholder'] ?? '')),
        'help' => trim((string) ($field['help'] ?? '')),
        'depends_on' => $dependsOn !== '' && $dependsOn !== ('campo_' . ($index + 1)) ? $dependsOn : '',
    ];
}

function work_reports_normalize_template_fields($fields): array
{
    if (!is_array($fields)) {
        return [];
    }

    $normalized = [];
    $usedKeys = [];
    foreach ($fields as $index => $field) {
        if (!is_array($field)) {
            continue;
        }
        $item = work_reports_normalize_template_field($field, (int) $index);
        $baseKey = $item['key'];
        $suffix = 2;
        while (isset($usedKeys[$item['key']])) {
            $item['key'] = $baseKey . '_' . $suffix;
            $suffix++;
        }
        $usedKeys[$item['key']] = true;
        $normalized[] = $item;
    }

    $validKeys = array_fill_keys(array_column($normalized, 'key'), true);
    foreach ($normalized as &$item) {
        if (($item['depends_on'] ?? '') !== '' && !isset($validKeys[$item['depends_on']])) {
            $item['depends_on'] = '';
        }
    }
    unset($item);

    return $normalized;
}

function work_reports_field_is_visible(array $field, array $fieldMap = []): bool
{
    $dependsOn = (string) ($field['depends_on'] ?? '');
    if ($dependsOn === '') {
        return true;
    }
    if (!isset($fieldMap[$dependsOn]) || !is_array($fieldMap[$dependsOn])) {
        return false;
    }

    return !empty($fieldMap[$dependsOn]['value']);
}
