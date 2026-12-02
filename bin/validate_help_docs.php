<?php
declare(strict_types=1);

$root = dirname(__DIR__);

$targets = [
    $root . '/help/help.json' => 'help',
    $root . '/help/changelog.json' => 'changelog',
];

$modulesDir = $root . '/modules';
if (is_dir($modulesDir)) {
    $entries = scandir($modulesDir);
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $modPath = $modulesDir . '/' . $entry;
            if (!is_dir($modPath)) {
                continue;
            }
            $targets[$modPath . '/help/help.json'] = 'help';
            $targets[$modPath . '/help/changelog.json'] = 'changelog';
        }
    }
}

$errors = [];

foreach ($targets as $file => $kind) {
    if (!is_file($file)) {
        continue;
    }

    $raw = file_get_contents($file);
    if (!is_string($raw) || trim($raw) === '') {
        $errors[] = "[{$kind}] vacío: {$file}";
        continue;
    }

    $json = json_decode($raw, true);
    if (!is_array($json)) {
        $errors[] = "[{$kind}] JSON inválido: {$file}";
        continue;
    }

    if ($kind === 'help') {
        if (!isset($json['title']) || trim((string) $json['title']) === '') {
            $errors[] = "[help] falta title: {$file}";
        }
        if (!isset($json['items']) || !is_array($json['items'])) {
            $errors[] = "[help] falta items[]: {$file}";
            continue;
        }
        foreach ($json['items'] as $idx => $item) {
            if (!is_array($item)) {
                $errors[] = "[help] item no objeto ({$idx}): {$file}";
                continue;
            }
            if (trim((string) ($item['title'] ?? '')) === '') {
                $errors[] = "[help] item.title vacío ({$idx}): {$file}";
            }
            if (trim((string) ($item['description'] ?? '')) === '') {
                $errors[] = "[help] item.description vacío ({$idx}): {$file}";
            }
        }
    } else {
        if (!isset($json['entries']) || !is_array($json['entries'])) {
            $errors[] = "[changelog] falta entries[]: {$file}";
            continue;
        }
        foreach ($json['entries'] as $idx => $entry) {
            if (!is_array($entry)) {
                $errors[] = "[changelog] entry no objeto ({$idx}): {$file}";
                continue;
            }
            $date = trim((string) ($entry['date'] ?? ''));
            if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $errors[] = "[changelog] date inválida ({$idx}): {$file}";
            }
            if (trim((string) ($entry['title'] ?? '')) === '') {
                $errors[] = "[changelog] title vacío ({$idx}): {$file}";
            }
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Validación de help docs: ERROR\n");
    foreach ($errors as $error) {
        fwrite(STDERR, " - {$error}\n");
    }
    exit(1);
}

fwrite(STDOUT, "Validación de help docs: OK\n");
exit(0);

