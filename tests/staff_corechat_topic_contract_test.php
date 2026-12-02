<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$staffResource = file_get_contents($root . '/api/resources/StaffResource.php');
$routes = file_get_contents($root . '/api/index.php');
$openApi = json_decode((string) file_get_contents($root . '/api/staff-openapi.json'), true);
$repository = file_get_contents($root . '/app_android_flutter/lib/features/chat/chat_repository.dart');

$path = is_array($openApi) ? ($openApi['paths']['/staff/corechat/topics']['post'] ?? null) : null;
$assertions = [
    'staff resource creates topics through CoreChat' => str_contains($staffResource, 'function coreChatCreateTopic')
        && str_contains($staffResource, 'corechat_create_topic('),
    'staff resource requires chat publish capability' => str_contains($staffResource, "require(\$session, 'chat', 'post')"),
    'route exposes staff topic creation' => str_contains($routes, "'POST',   '/staff/corechat/topics'")
        && str_contains($routes, 'coreChatCreateTopic'),
    'OpenAPI documents the creation route' => is_array($path)
        && (($path['summary'] ?? '') === 'POST /staff/corechat/topics'),
    'mobile repository uses the staff topic route' => str_contains($repository, "route: '/staff/corechat/topics'")
        && str_contains($repository, 'Future<ChatTopic> createTopic'),
];

$failed = [];
foreach ($assertions as $label => $passed) {
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, "Staff CoreChat topic contract failed:\n - " . implode("\n - ", $failed) . "\n");
    exit(1);
}

echo 'Staff CoreChat topic contract passed (' . count($assertions) . " assertions).\n";
