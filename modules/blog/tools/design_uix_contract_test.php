<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
$view = (string) file_get_contents(__DIR__ . '/../views/design.php');
$ui = (string) file_get_contents(__DIR__ . '/../includes/ui.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

require_once $root . '/helpers.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$assert(bg_ensure_schema($pdo), 'El esquema SQLite de Blog se prepara para el render contractual.');
$pdo->exec("INSERT INTO blog_blogs (id, name, status, embed_token) VALUES (1, 'Blog diseño', 'inactive', 'design-token')");
$_GET = ['blog_id' => '1'];
$module_action_result = null;
ob_start();
include __DIR__ . '/../views/design.php';
$rendered = (string) ob_get_clean();

$assert(substr_count($rendered, 'data-core-action=') >= 10, 'Las acciones renderizadas delegan en CoreAction.');
$assert(substr_count($rendered, 'data-core-form-choice="1"') === 16, 'Los radios de tema, flags y canales renderizan CoreChoice.');
$assert(substr_count($rendered, 'data-core-select="1"') === 6, 'Los enums y el tipo de bloque declaran CoreSelect.');
$assert(substr_count($rendered, 'ui-selectable ui-selectable--segment') === 3 && str_contains($rendered, 'aria-label="Tipo de fondo de página"'), 'Los tres tipos de fondo conservan el grupo segmentado con estado accesible desde el primer render.');
$assert(substr_count($rendered, 'data-core-filepond') >= 18, 'Las dos cargas montan CoreFilePond con configuración declarativa.');
$assert(substr_count($rendered, 'class="' . s(ui_field_classes('color', 'sm', 'auto')) . '"') === 7, 'Los seis colores y el segundo color usan la variante color del core.');
$assert(str_contains($rendered, 'name="theme_mode" value="auto" checked') && str_contains($rendered, 'name="theme_mode" value="manual"'), 'El modo actual se refleja en los radios sin cambiar el name/value.');
$assert(str_contains($rendered, 'name="show_excerpt" value="0"') && str_contains($rendered, 'name="show_excerpt" value="1"'), 'Los toggles conservan el envío explícito de cero y uno.');
$assert(str_contains($rendered, 'name="share_channels[]" value="whatsapp"'), 'Los canales conservan su payload como lista de valores.');
$assert(str_contains($rendered, 'name="theme_bg_type"') && str_contains($rendered, 'name="theme_bg_overlay"'), 'El tipo de fondo y el rango mantienen sus campos funcionales.');
$assert(str_contains($rendered, 'id="nxbg-bg-upload"') && str_contains($rendered, 'id="nxbg-header-upload"'), 'Los identificadores usados por el handler de subida se conservan.');
$assert(str_contains($rendered, 'data-api-upload=') && str_contains($view, "fd.append('file', file)"), 'La carga conserva el endpoint Blog y el campo multipart `file` desde el evento CoreFilePond.');
$assert(str_contains($view, "window.addEventListener('core:filepond:addfile'") && str_contains($view, 'window.CoreFilePond.mount(moduleRoot)'), 'El listener único se registra antes de montar CoreFilePond en el root del módulo.');
$assert(str_contains($view, "ui_field_classes('text', 'sm', 'auto', 'mono')") && str_contains($view, "ui_field_classes('select')"), 'Texto mono y selects adoptan los ejes de tamaño/ancho correctos.');
$assert(!str_contains($view, 'class="bg-input') && !str_contains($view, 'class="bg-select') && !str_contains($view, 'class="bg-btn'), 'No quedan pieles legacy aplicadas a controles o acciones de esta vista.');
$assert(str_contains($ui, '.bg-input:not(.ui-field)') && str_contains($ui, '.bg-select:not(.ui-field)'), 'La piel legacy compartida deja ganar a CoreForm en las vistas migradas.');
$assert(str_contains($rendered, 'data-core-action="primary"') && str_contains($rendered, 'name="posts_per_page"'), 'El render conserva la acción primaria y el campo de paginación.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: Diseño usa CoreForm/CoreChoice/CoreSelect/CoreFilePond/CoreAction y conserva su contrato de datos.\n";
