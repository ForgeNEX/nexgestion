<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
$view = (string) file_get_contents(__DIR__ . '/../views/stats.php');
$ui = (string) file_get_contents(__DIR__ . '/../includes/ui.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

require_once $root . '/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$_GET = ['blog_id' => '0', 'per' => 'rango', 'from' => '2026-09-01', 'to' => '2026-09-25'];
$module_action_result = null;
ob_start();
include __DIR__ . '/../views/stats.php';
$rendered = (string) ob_get_clean();
$pdo->exec("INSERT INTO blog_blogs (id, name, status, embed_token) VALUES (1, 'Blog contrato', 'active', 'test-token')");
$_GET['blog_id'] = '1';
ob_start();
include __DIR__ . '/../views/stats.php';
$renderedBlog = (string) ob_get_clean();

$assert(substr_count($view, "ui_field_classes('select', 'sm', 'auto')") === 2, 'Los dos selects de filtros usan la variante compacta nativa del core.');
$assert(substr_count($view, "ui_field_classes('text', 'sm', 'auto')") === 2, 'Las dos fechas usan campos compactos de ancho intrínseco.');
$assert(substr_count($view, 'data-core-select="1"') === 2, 'Los selects declaran el wrapper oficial CoreSelect.');
$assert(substr_count($view, "ui_field_label_classes('sm')") === 4, 'Las cuatro etiquetas usan la primitive de label.');
$assert(str_contains($view, 'name="blog_id"') && str_contains($view, 'name="per"') && str_contains($view, 'name="from"') && str_contains($view, 'name="to"'), 'Los nombres enviados por GET se preservan.');
$assert(str_contains($view, "this.form.submit()") && str_contains($view, 'data-bg-range') && str_contains($view, 'action=blog_export'), 'Se mantienen el autosubmit, el selector de rango y la exportación existente.');
$assert(str_contains($ui, '.bg-label:not(.ui-field-label)'), 'La piel legacy excluye etiquetas migradas al core.');
$assert(str_contains(ui_field_classes('select', 'sm', 'auto'), 'ui-field'), 'La primitive devuelve el contrato de campo oficial.');
$assert(str_contains(ui_field_label_classes('sm'), 'ui-field-label'), 'La primitive devuelve el contrato de etiqueta oficial.');
$guideAction = bg_guide_button('stats');
$assert(str_contains($guideAction, 'core-action--secondary') && str_contains($guideAction, 'data-core-icon="info"'), 'El botón compartido de guía usa CoreAction/CoreIcons.');
$assert(str_contains($guideAction, 'bgGuideStart(&quot;stats&quot;)'), 'El botón de guía conserva su acción y serializa la clave como atributo seguro.');
$assert(substr_count($view, "'type' => 'submit'") === 2 && str_contains($view, "'pdf' => ['PDF / Imprimir', 'printer']"), 'Las acciones POST de esta vista se emiten como botones submit CoreAction para los tres formatos.');
$assert(str_contains($view, "'x-on:click' => 'open=!open'") && str_contains($view, "'name' => 'formato'") && str_contains($view, "'data-blog-menu-action' => true"), 'El disparador del menú y los nombres/valores de formato se conservan.');
$assert(str_contains($view, "'element' => 'a'") && str_contains($view, "'href' => 'router.php?view=blog_panel'") && str_contains($view, "'hx-target' => '#main-content'"), 'La miga conserva el destino y el contrato HTMX usando CoreAction.');
$assert(substr_count($rendered, 'class="' . s(ui_field_classes('select', 'sm', 'auto')) . '"') === 2, 'El render real entrega los dos CoreSelect compactos.');
$assert(substr_count($rendered, 'class="' . s(ui_field_classes('text', 'sm', 'auto')) . '"') === 2, 'El render real entrega los dos campos de fecha compactos.');
$assert(substr_count($rendered, 'data-core-action=') >= 5, 'Las acciones del render real las emite CoreAction.');
$assert(str_contains($rendered, 'name="from" value="2026-09-01"') && str_contains($rendered, 'name="to" value="2026-09-25"'), 'El render conserva y repuebla los valores de rango.');
$assert(str_contains($rendered, 'name="formato" value="csv"') && str_contains($rendered, 'name="formato" value="xls"') && str_contains($rendered, 'name="formato" value="pdf"'), 'El render conserva el payload de exportación por formato.');
$assert(str_contains($renderedBlog, 'href="router.php?view=blog_panel"') && str_contains($renderedBlog, 'hx-get="router.php?view=blog_panel"') && str_contains($renderedBlog, 'data-core-action="ghost"'), 'La miga real del blog mantiene su destino HTMX bajo CoreAction.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: Estadísticas adopta CoreForm/CoreSelect y conserva filtros GET y exportación.\n";
