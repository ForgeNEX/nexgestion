<?php
/**
 * Harness CLI de render de una vista de la suite NEX Obras SIN socket (el sandbox mata php -S).
 * Aísla cada prueba en una COPIA propia de la BD sembrada para que varios agentes
 * no compitan por _mascotas_preview.db.
 *
 * Uso:  php gob_clientes360/tools/render_view.php <view_id> [k=v ...]
 * Ej.:  php gob_clientes360/tools/render_view.php gobcl_clientes q=guadalquivir
 *       php gob_clientes360/tools/render_view.php gobcl_cliente_detalle id=1 tab=obras
 *
 * Incluye la vista en scope GLOBAL (igual que el router: $pdo visible) con
 * HTTP_HX_REQUEST=1. Errores a stderr. Sale 0 si render OK, 1 si hubo error PHP.
 */
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$root = dirname(__DIR__, 2);                 // /workspace
$viewId = $argv[1] ?? '';
if ($viewId === '') { fwrite(STDERR, "uso: render_view.php <view_id> [k=v ...]\n"); exit(2); }

// Args k=v → $_GET
$_GET['view'] = $viewId;
for ($i = 2; $i < count($argv); $i++) {
    if (strpos($argv[$i], '=') !== false) { [$k, $v] = explode('=', $argv[$i], 2); $_GET[$k] = $v; }
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HX_REQUEST'] = '1';           // fragmento HTMX (no shell completo)

// 1) Bootstrap normal para asegurar esquema + seed en la BD compartida (idempotente).
require $root . '/db.php';

// 2) Redirige a una copia AISLADA por proceso para no chocar con otros agentes.
$src = $root . '/_mascotas_preview.db';
$mine = sys_get_temp_dir() . '/gob_render_' . getmypid() . '_' . substr(md5($viewId . mt_rand()), 0, 8) . '.db';
if (is_file($src)) {
    @copy($src, $mine);
    foreach (['-wal', '-shm'] as $ext) { if (is_file($src . $ext)) @copy($src . $ext, $mine . $ext); }
    try {
        $pdo = new PDO('sqlite:' . $mine, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $GLOBALS['pdo'] = $pdo;
    } catch (Throwable $e) { /* usa la compartida si la copia falla */ }
}
register_shutdown_function(function () use ($mine) {
    foreach (['', '-wal', '-shm'] as $ext) { @unlink($mine . $ext); }
});

// 3) Localiza el fichero de la vista por el manifest.
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true);
$file = null;
foreach (($manifest['views'] ?? []) as $v) { if ($v['id'] === $viewId) { $file = __DIR__ . '/../views/' . $v['file']; break; } }
if ($file === null || !is_file($file)) { fwrite(STDERR, "vista no encontrada o sin fichero: $viewId\n"); exit(2); }

$module_action_result = null;
ob_start();
include $file;                                // scope global: $pdo, $module_action_result visibles
$html = ob_get_clean();
fwrite(STDOUT, $html);
fwrite(STDERR, "\n[render_view] OK · $viewId · " . strlen($html) . " bytes\n");
exit(0);
