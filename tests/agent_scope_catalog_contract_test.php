<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/src/Agent/AgentScopeResolver.php';
require_once $root . '/src/Agent/AgentScopeCatalog.php';

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$definitions = App\Agent\AgentScopeCatalog::definitions();
$expectedScopes = [
    'campaigns:read', 'campaigns:write',
    'communications:read', 'communications:write',
    'knowledge:read', 'knowledge:write', 'knowledge:publish',
    'mailboxes:read', 'mailboxes:reply', 'mailboxes:manage',
    'media:read', 'media:write',
];

$assert(
    array_diff($expectedScopes, array_keys($definitions)) === [],
    'El catálogo agentico define todos los scopes nuevos.'
);
$assert(
    count(App\Agent\AgentScopeCatalog::forScopes(['campaigns:read'])) === count($expectedScopes),
    'El agente recibe el catálogo completo de scopes con estado por API key.'
);

$campaignRead = $definitions['campaigns:read'] ?? [];
$assert(
    in_array('list_campaigns', (array) ($campaignRead['agent_actions'] ?? []), true)
        && isset($campaignRead['usage']['before'], $campaignRead['usage']['rules']),
    'Campañas de lectura incluye acciones y runbook de uso.'
);

$communicationsWrite = $definitions['communications:write'] ?? [];
$assert(
    in_array('/communication-preferences', array_column((array) ($communicationsWrite['rest_operations'] ?? []), 'path'), true)
        && in_array('/campaign-suppressions/release', array_column((array) ($communicationsWrite['rest_operations'] ?? []), 'path'), true),
    'Comunicaciones de escritura documenta sus operaciones REST sensibles.'
);

$mediaWrite = $definitions['media:write'] ?? [];
$assert(
    in_array('delete_media', (array) ($mediaWrite['agent_actions'] ?? []), true)
        && str_contains(implode(' ', (array) ($mediaWrite['usage']['rules'] ?? [])), 'No elimines'),
    'Medios de escritura incluye eliminación y regla de seguridad.'
);

$enabled = App\Agent\AgentScopeCatalog::forScopes(['campaigns:read', 'media:write']);
$enabledByScope = [];
foreach ($enabled as $item) {
    $enabledByScope[(string) ($item['scope'] ?? '')] = (bool) ($item['enabled_for_key'] ?? false);
}
$assert(($enabledByScope['campaigns:read'] ?? false) === true, 'El scope concedido se marca enabled_for_key=true.');
$assert(($enabledByScope['campaigns:write'] ?? true) === false, 'El scope no concedido se marca enabled_for_key=false.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "Agent scope catalog contract OK\n";
