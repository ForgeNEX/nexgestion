<?php

declare(strict_types=1);

/** In-memory render acceptance for the four IA tabs and market comparison. */

if (!function_exists('s')) {
    function s($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$_SESSION = [];

$schema = (string) file_get_contents(__DIR__ . '/../db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') {
        $pdo->exec($statement);
    }
}
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente UIX')");
$pdo->exec("INSERT INTO go_obras (id, numero, nombre, client_id, estado, importe_contratado, umbral_desviacion_pct)
    VALUES (1, 'OBR-UIX-1', 'Obra fixture', 1, 'ejecucion', 100, 10)");
$pdo->exec("INSERT INTO go_costes (obra_id, categoria, concepto, importe, fecha) VALUES (1, 'materiales', 'Coste fixture', 120, '2026-09-23')");
$pdo->exec("INSERT INTO go_riesgos (obra_id, tipo, nivel, probabilidad, descripcion, recomendacion, estado)
    VALUES (1, 'sobrecoste', 'alto', 82, 'Riesgo fixture', 'Revisar coste', 'activo')");
$pdo->exec("INSERT INTO go_mercado (id, region, zona, precio_m2, tendencia_pct, demanda, fecha)
    VALUES (1, 'Andalucía', 'Sevilla', 1800, 2.5, 'alta', '2026-09-23'),
           (2, 'Andalucía', 'Cádiz', 1600, -1.2, 'media', '2026-09-23')");
$pdo->exec("INSERT INTO go_sentimientos (entity_type, entity_id, client_id, texto, sentimiento, tema, fecha)
    VALUES ('encuesta', 1, 1, 'Buena comunicación y cumplimiento', 'positivo', 'calidad', '2026-09-23')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$renders = [
    'kpis' => ['id="go-ia-widgets-region"', 'data-ds-component="progress"', 'data-ds-accent-role="value"'],
    'riesgos' => ['id="go-ia-riesgos-region"', 'Riesgo fixture', 'data-ds-accent="danger"', 'action=ia_riesgo_gestionar'],
    'mercado' => ['id="go-ia-mercado-region"', 'Sevilla', 'data-ds-accent="special"', 'Comparador de zonas'],
    'sentimiento' => ['id="go-ia-sent-region"', 'Cliente UIX', 'data-ds-component="progress"', 'Buena comunicación'],
];
foreach ($renders as $tab => $contracts) {
    $_GET = ['view' => '', 'tab' => $tab];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    ob_start();
    include __DIR__ . '/../views/ia_paneles.php';
    $html = (string) ob_get_clean();
    $assert($html !== '', "{$tab} produce HTML");
    foreach ($contracts as $contract) {
        $assert(str_contains($html, $contract), "{$tab} renderiza {$contract}");
    }
    $assert(!str_contains(strtolower($html), 'fatal error'), "{$tab} no produce error PHP");
}

$_GET = ['view' => '', 'tab' => 'mercado', 'partial' => 'mercado_comparar', 'ids' => '1,2'];
ob_start();
include __DIR__ . '/../views/ia_paneles.php';
$compareHtml = (string) ob_get_clean();
$assert(str_contains($compareHtml, 'Tendencia anual'), 'el parcial compara las zonas seleccionadas');
$assert(str_contains($compareHtml, 'data-ds-accent="success"'), 'el parcial expresa tendencias positivas con el acento semántico');
$assert(str_contains($compareHtml, 'data-ds-accent="danger"'), 'el parcial expresa tendencias negativas con el acento semántico');

fwrite(STDOUT, "crm_gestion_obras_ia_paneles_render_contract_test: OK\n");
