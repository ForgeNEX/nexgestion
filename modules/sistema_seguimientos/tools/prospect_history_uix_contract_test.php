<?php

declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$actionSource = (string) file_get_contents($moduleRoot . '/actions/prospect_history.php');
$replySource = (string) file_get_contents($moduleRoot . '/actions/note_reply_save.php');
$helperSource = (string) file_get_contents($moduleRoot . '/views/_helpers.php');
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    "ui_badge_classes('neutral', 'soft', 'xs')",
    "ui_badge_classes('special', 'soft', 'xs')",
    'ui_badge_classes($leadTone, \'soft\', \'xs\')',
    'ui_badge_classes($style[\'tone\'], \'soft\', \'xs\')',
    "ui_field_classes('text', 'sm', 'auto')",
    "ui_button_classes('primary', 'sm')",
    'data-ds-component="badge"',
    'data-ds-accent-role="badge"',
    '$canReplyToNotes',
    "'gpc_prospects.editar'",
    'hx-target="#main-content" hx-swap="innerHTML"',
    'name="parent_history_id"',
    'name="prospect_id"',
    'name="body"',
] as $contract) {
    $assert(str_contains($actionSource, $contract), 'El fragmento conserva/adopta: ' . $contract);
}
$assert(!preg_match('/(?:bg|text|border)-(?:slate|gray|indigo|blue|sky|emerald|green|amber|orange|red|rose|yellow|purple|teal|violet)-/', $actionSource), 'Los estados del historial no conservan paletas fijas por color.');
$assert(str_contains($actionSource, "\$_GET['format']") && str_contains($actionSource, "if (\$format === 'json')"), 'La respuesta JSON queda separada del render de fragmento HTML.');
$assert(str_contains($helperSource, "format=html&id=' + this.prospectId") && str_contains($helperSource, 'target.innerHTML = html'), 'El caller conserva la carga fetch y el montaje directo del fragmento HTML.');
$assert(str_contains($replySource, "gpc_post('parent_history_id'") && str_contains($replySource, "gpc_post('prospect_id'") && str_contains($replySource, "gpc_post('body'"), 'El handler conserva los tres nombres de payload de la respuesta.');

$actions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    if (in_array(($action['id'] ?? ''), ['prospect_history', 'note_reply_save'], true)) $actions[$action['id']] = $action;
}
$assert(($actions['prospect_history']['permission'] ?? '') === 'gpc_prospects.ver' && ($actions['prospect_history']['methods'] ?? []) === ['GET'], 'prospect_history conserva su permiso de lectura y GET.');
$assert(($actions['note_reply_save']['permission'] ?? '') === 'gpc_prospects.editar' && ($actions['note_reply_save']['methods'] ?? []) === ['POST'], 'note_reply_save conserva su permiso de edición y POST.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_prospect_history_uix_contract_test: OK\n");
