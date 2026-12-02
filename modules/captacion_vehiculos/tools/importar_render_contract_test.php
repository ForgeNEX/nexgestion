<?php

declare(strict_types=1);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE cv_opciones (id INTEGER PRIMARY KEY, lista TEXT, clave TEXT, etiqueta TEXT, color TEXT, icono TEXT, orden INTEGER DEFAULT 0, es_defecto INTEGER DEFAULT 0, oculto INTEGER DEFAULT 0, es_sistema INTEGER DEFAULT 0, created_at TEXT)');
$pdo->exec('CREATE TABLE cv_campos (id INTEGER PRIMARY KEY, bloque TEXT, clave TEXT UNIQUE, etiqueta TEXT, tipo TEXT, obligatorio INTEGER DEFAULT 0, valor_defecto TEXT, ayuda TEXT, validaciones TEXT, lista TEXT, relacion TEXT, formula TEXT, orden INTEGER DEFAULT 0, oculto INTEGER DEFAULT 0, en_tabla INTEGER DEFAULT 0, filtrable INTEGER DEFAULT 0, exportable INTEGER DEFAULT 0, es_sistema INTEGER DEFAULT 1, protegido INTEGER DEFAULT 0, created_at TEXT)');
$pdo->exec('CREATE TABLE cv_import_lotes (
    id INTEGER PRIMARY KEY, fichero TEXT, modo TEXT, portales TEXT,
    total INTEGER DEFAULT 0, nuevas INTEGER DEFAULT 0, actualizadas INTEGER DEFAULT 0,
    sin_cambios INTEGER DEFAULT 0, ya_gestionadas INTEGER DEFAULT 0,
    retiradas INTEGER DEFAULT 0, republicadas INTEGER DEFAULT 0,
    duplicadas INTEGER DEFAULT 0, errores INTEGER DEFAULT 0,
    sync_retiradas INTEGER DEFAULT 0, usuario_id INTEGER, usuario TEXT, created_at TEXT
)');
$pdo->exec("INSERT INTO cv_import_lotes (id, fichero, modo, nuevas, actualizadas, sin_cambios, retiradas, errores, usuario, created_at)
    VALUES (7, 'scrapper.csv', 'scrapper', 2, 1, 4, 1, 0, 'Operador', '2026-09-23 12:30:00')");
$GLOBALS['pdo'] = $pdo;
$GLOBALS['current_user'] = ['id' => 5, 'group_id' => 1, 'name' => 'Operador'];
$_GET = [];
$_POST = [];
$module_action_result = [];

if (!function_exists('s')) {
    function s(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('auth_get_current_user')) {
    function auth_get_current_user(?PDO $unused = null): ?array { return $GLOBALS['current_user'] ?? null; }
}
if (!function_exists('cv_schema_ensure')) {
    function cv_schema_ensure(): bool { return true; }
}

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/campos.php';

ob_start();
require __DIR__ . '/../views/importar.php';
$html = (string) ob_get_clean();

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$assert($html !== '', 'la vista produce HTML');
$assert(str_contains($html, 'Importar captaciones'), 'renderiza el hero de importación');
$assert(str_contains($html, 'scrapper.csv'), 'renderiza el lote fixture');
$assert(str_contains($html, 'action=lote_detalle') && preg_match('/id=.?7/', $html) === 1, 'mantiene la ruta HTMX al detalle del lote');
$assert(str_contains($html, 'ui-') === false, 'no filtra nombres de primitivas sin resolver al HTML');
$assert(str_contains($html, 'ui_button_classes') === false, 'resuelve las primitivas PHP antes de renderizar');
$assert(str_contains($html, 'data-ds-accent="info"'), 'renderiza el tono semántico del modo scrapper');
$assert(str_contains($html, 'data-ds-accent="danger"'), 'mantiene roles semánticos para avisos de error');
$assert(str_contains($html, 'name="rows"') && str_contains($html, 'name="descartadas"'), 'conserva los payloads ocultos del asistente');
$assert(str_contains($html, 'syncRetiradas'), 'conserva el estado local de sincronización');
$assert(!str_contains(strtolower($html), 'fatal error'), 'no expone errores PHP');

fwrite(STDOUT, "captacion_importar_render_contract_test: OK\n");
