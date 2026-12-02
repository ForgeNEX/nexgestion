<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

require_once $root . '/src/Agent/AgentProfileRegistry.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo '[SKIP] PDO SQLite no está disponible para probar confirmaciones agenticas.' . PHP_EOL;
    exit(0);
}

$registry = new App\Agent\AgentProfileRegistry(new PDO('sqlite::memory:'), []);
$profileWithoutPolicy = ['confirmation_policy' => ['mode' => 'none']];

foreach ([
    'reply_mail_thread',
    'send_email',
    'delete_media',
    'cancel_campaign',
    'delete_booking_appointment',
    'publish_knowledge_page',
] as $actionId) {
    $assert(
        $registry->actionRequiresConfirmation($profileWithoutPolicy, $actionId),
        $actionId . ' exige confirmación aunque el perfil no la declare.'
    );
}

$assert(
    !$registry->actionRequiresConfirmation($profileWithoutPolicy, 'list_campaigns'),
    'Una acción de lectura no exige confirmación por defecto.'
);

$resourceSource = (string) file_get_contents($root . '/api/resources/AgentResource.php');
$assert(
    str_contains($resourceSource, 'agent_action_confirmation_required')
        && str_contains($resourceSource, "'confirmation_hint' => ['confirmed' => true]"),
    'El endpoint de ejecución devuelve un 409 controlado y una instrucción de confirmación.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
