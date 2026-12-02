<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$capabilities = (string) file_get_contents($baseDir . '/api/StaffCapabilities.php');
$staffResource = (string) file_get_contents($baseDir . '/api/resources/StaffResource.php');
$registry = (string) file_get_contents($baseDir . '/src/Modulos/GestorModulos.php');
$httpGate = (string) file_get_contents($baseDir . '/actions/_http_gate.php');
$modulesView = (string) file_get_contents($baseDir . '/views/modulos.php');
$configView = (string) file_get_contents($baseDir . '/views/configuracion.php');
$sidebar = (string) file_get_contents($baseDir . '/views/sidebar_menu.php');

$assert(str_contains($capabilities, "'extractions' => ["), 'Staff expone la capacidad de extracciones.');
$assert(str_contains($capabilities, "'read' => \$this->allowsCore(\$groupId, 'extracciones.ver')"), 'La lectura de extracciones usa extracciones.ver.');
$assert(str_contains($capabilities, "'write' => \$this->allowsCore(\$groupId, 'extracciones.editar')"), 'La escritura de extracciones usa extracciones.editar.');
$assert(substr_count($staffResource, "staffCapabilities()->require(\$session, 'extractions', 'write')") >= 2, 'Las dos mutaciones staff de extracciones exigen permiso de escritura.');

$assert(str_contains($registry, "'can_access' => \$map[\$slug][\$groupId] ?? false"), 'La matriz de acceso deniega grupos sin fila explícita.');
$assert(str_contains($registry, "'is_allowed' => \$permMap[\$slug][\$groupId][\$key] ?? false"), 'La matriz de permisos deniega permisos sin fila explícita.');
$assert(substr_count($modulesView, "?? false") >= 2, 'La vista de matrices mantiene el comportamiento fail-closed.');

$assert(str_contains($httpGate, "'notifications/count.php'"), 'El contador de notificaciones está permitido como endpoint de sesión.');

$assert(str_contains($registry, "\$view !== 'configuracion_api'"), 'Configuración API conserva acceso por permiso de sección.');
$assert(str_contains($configView, "'ver_referencia'") && str_contains($configView, "'configuracion_api.'") && str_contains($configView, '$api_permission'), 'El menú de configuración reconoce permisos finos de API.');
$assert(str_contains($sidebar, "'configuracion_api.ver_referencia'"), 'La barra lateral reconoce permisos finos de API.');
$assert(str_contains($sidebar, "tienePermisoVista('extracciones'") && str_contains($sidebar, 'if ($can_view_extractions):'), 'La barra lateral no muestra Extracciones sin permiso de vista.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
