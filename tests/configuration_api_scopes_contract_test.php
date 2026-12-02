<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = file_get_contents($root . '/views/configuracion_api.php') ?: '';

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(
    str_contains($view, "'extractions:read' => 'Extracciones — lectura automatizada (extractions:read)'")
        && str_contains($view, "'extractions:write' => 'Extracciones — actualización automatizada (extractions:write)'"),
    'La pantalla de API Keys muestra los scopes de extracciones con su identificador técnico.'
);
$assert(
    substr_count($view, 'name="scopes[]" value="<?php echo s($scope); ?>"') >= 2,
    'Los modales de creación y edición conservan checkboxes persistentes para los scopes.'
);
$assert(
    substr_count($view, 'extractions:read') >= 5
        && str_contains($view, 'Marca <code>extractions:read</code> para permitir <code>list_extractions</code>.'),
    'La interfaz explica explícitamente el permiso necesario para list_extractions.'
);
$missingVisualScopes = [
    'campaigns:read', 'campaigns:write',
    'communications:read', 'communications:write',
    'knowledge:read', 'knowledge:write', 'knowledge:publish',
    'mailboxes:read', 'mailboxes:reply', 'mailboxes:manage',
    'media:read', 'media:write',
];
foreach ($missingVisualScopes as $scope) {
    $assert(str_contains($view, "'{$scope}' =>"), "La UI de API Keys expone el scope {$scope}.");
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "Configuration API scopes contract OK\n";
