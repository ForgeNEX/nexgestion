<?php

declare(strict_types=1);

/** Render acceptance for the budget wizard's HTMX fields and UIX markup. */

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente de prueba')");
$pdo->exec('CREATE TABLE go_plantillas (id INTEGER PRIMARY KEY, nombre TEXT NOT NULL, tipo_obra TEXT NOT NULL)');
$pdo->exec("INSERT INTO go_plantillas (id, nombre, tipo_obra) VALUES (1, 'Plantilla fixture', 'reforma_integral')");

$_GET = ['view' => ''];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HX_REQUEST'] = '1';
$module_action_result = null;

ob_start();
include __DIR__ . '/../views/presupuesto_form.php';
$html = (string) ob_get_clean();

$failures = [];
foreach ([
    'data-module-root="crm_gestion_obras"',
    'hx-post="router.php?view=obras_presupuesto_form&action=pre_save" hx-target="#main-content" hx-swap="innerHTML"',
    'data-fragment-script="go-presupuesto-form"',
    'Cliente de prueba',
    'Plantilla fixture',
    'name="id"',
    'name="client_id"',
    'name="tipo_obra"',
    'name="origen"',
    'name="valido_hasta"',
    'name="plantilla_id"',
    'name="notas"',
    'name="gg_pct"',
    'name="bi_pct"',
    'name="indirectos_pct"',
    'name="margen_pct"',
    'name="estado"',
    'name="estructura"',
    'fuenteTone: function (f)',
    ':data-ds-accent="fuenteTone(p.fuente_precio)"',
    'data-ds-accent="primary" data-ds-accent-role="value"',
] as $contract) {
    if (!str_contains($html, $contract)) {
        $failures[] = 'El HTML renderizado no conserva el contrato: ' . $contract;
    }
}

if ($html === '') {
    $failures[] = 'La vista no produjo HTML.';
}
if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "OK: presupuesto form renderiza el wizard, sus campos HTMX y los acentos semánticos.\n");
