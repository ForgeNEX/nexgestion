<?php
declare(strict_types=1);

$htaccess = (string) file_get_contents(dirname(__DIR__) . '/api/.htaccess');
$auth = (string) file_get_contents(dirname(__DIR__) . '/api/Auth.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(str_contains($htaccess, 'SetEnvIfNoCase ^Authorization$') && str_contains($htaccess, 'HTTP_AUTHORIZATION=$1'), 'Apache/FastCGI conserva Authorization como HTTP_AUTHORIZATION para la API.');
$assert(str_contains($htaccess, 'E=HTTP_AUTHORIZATION:%{HTTP:Authorization}'), 'La regla de rewrite cubre hosts sin mod_setenvif.');
$assert(str_contains($auth, "\$_SERVER['HTTP_AUTHORIZATION']") && str_contains($auth, "str_starts_with(\$header, 'Bearer ')"), 'Auth consume el Bearer reenviado por el servidor web.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "api_bearer_forwarding_contract_test: OK\n";
