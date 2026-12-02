<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * NEX Obras · gob_mercado_precios — endpoint público de estado
 * (alias gob/mercado-precios/status). Autocontenido; solo GET, solo agregados
 * no sensibles (nunca la clave de API ni URLs concretas).
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $gobBootstrap) {
        if (is_file($gobBootstrap)) { require_once $gobBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'gob_mercado_precios', 'name' => 'NEX Obras · Estudios de precios de mercado'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);

    $propias = ['gob_mp_estudios', 'gob_mp_resultados', 'gob_mp_precios', 'gob_mp_fuentes'];
    $driver  = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $in      = "'" . implode("','", $propias) . "'";
    $tables  = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($in)")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ($in)")->fetchColumn();
    $out['tables_installed'] = $tables . '/' . count($propias);

    $out['db'] = [
        'estudios'    => (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_estudios')->fetchColumn(),
        'resultados'  => (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_resultados')->fetchColumn(),
        'precios'     => (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios')->fetchColumn(),
        'verificados' => (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios WHERE verificado = 1')->fetchColumn(),
        'en_banco'    => (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_precios WHERE banco_id > 0')->fetchColumn(),
        'fuentes'     => (int)$pdo->query('SELECT COUNT(*) FROM gob_mp_fuentes')->fetchColumn(),
    ];

    // Integración con Presupuestos IA (probe suave, sin exigirlo).
    require_once __DIR__ . '/../../gob_base/lib.php';
    $out['banco_precios_conectado'] = gob_table_exists($pdo, 'gob_precios');
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'gob_mercado_precios', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
