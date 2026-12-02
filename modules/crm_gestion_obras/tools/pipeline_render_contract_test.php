<?php

declare(strict_types=1);

/** Isolated render acceptance for the CRM pipeline UIX contracts. */

require_once dirname(__DIR__, 3) . '/helpers.php';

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
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente Pipeline')");
$pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Agente UIX')");
$pdo->exec("INSERT INTO go_oportunidades (id, client_id, nombre, tipo_obra, importe_estimado, etapa, etapa_desde, estado, prob_cierre, agente_id)
    VALUES (1, 1, 'Oportunidad fixture', 'reforma_integral', 12500, 'contacto', '2026-09-01 10:00:00', 'abierta', 50, 1)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

// Omit the view identifier so the module's optional production permission
// guard stays in its documented standalone-preview mode.
$_GET = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HX_REQUEST'] = '1';
$module_action_result = null;
ob_start();
include __DIR__ . '/../views/pipeline.php';
$html = (string) ob_get_clean();

$assert($html !== '', 'pipeline produce HTML');
$assert(str_contains($html, 'Oportunidad fixture'), 'el kanban incluye la oportunidad fixture');
$assert(str_contains($html, 'data-go-card="1"'), 'conserva el contrato de tarjetas arrastrables');
$assert(str_contains($html, 'goOppEdit('), 'conserva la edición desde el kanban y tabla');
$assert(str_contains($html, 'name="importe_estimado"'), 'conserva el campo esperado por opp_save');
$assert(str_contains($html, 'goEtapaSubmit(event)'), 'conserva el formulario de gestión de etapas');
$assert(str_contains($html, 'ui-btn'), 'los botones estáticos usan la primitiva oficial del core');
$assert(str_contains($html, 'data-ds-accent="danger"'), 'los errores usan acento semántico');
$assert(str_contains($html, 'var GO_BUTTON_PRIMARY ='), 'los botones del overlay JS reciben la primitiva oficial');
$assert(str_contains($html, 'Crear presupuesto borrador ligado'), 'conserva el siguiente paso de oportunidad ganada');
$assert(str_contains($html, 'go_etapa_save') || str_contains($html, 'etapa_save'), 'conserva la acción de guardar etapa');
$assert(!str_contains(strtolower($html), 'fatal error'), 'el render no produce un error PHP');

fwrite(STDOUT, "crm_gestion_obras_pipeline_render_contract_test: OK\n");
