<?php

declare(strict_types=1);

/**
 * Fixture mínima para renderizar la TABLA de Formularios recibidos fuera del
 * orquestador, sin PDO y sin GestorModulos.
 *
 * `views/formularios/submissions.php` empieza tocando el esquema
 * (`formularios_ensure_schema()`, `information_schema`) y los permisos del
 * módulo, que no se pueden montar sin base de datos. La tabla, en cambio, sólo
 * necesita arrays: por eso aquí se ejecuta el TRAMO REAL de la vista que va del
 * `ob_start()` de las filas hasta el `include` de `core_list_complete.php`
 * -localizado por marcadores de texto, no por número de línea-, con datos
 * sintéticos. Así el markup medido es el de la vista y el de CoreList, no una
 * maqueta.
 *
 * Argumento 1 -- contenido de las filas:
 *   `long`  : remitente y correo largos, procedencia larga (el caso de la
 *             captura: `emedinacotgreave@gmail.com`).
 *   `short` : dos filas cortas.
 *
 * Argumento 2 -- envoltura:
 *   ausente : sólo el fragmento de la tabla.
 *   `page`  : documento completo con las hojas REALES que enlaza `admin.php`
 *             y los tokens del tema compilados desde `themes/nexo-foundation.json`,
 *             para poder MEDIR la tabla en un navegador de verdad. Sin los
 *             tokens, `theme-runtime-v2.css` deja variables sin resolver y la
 *             densidad de celda medida no seria la de produccion.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/helpers.php';
require_once $baseDir . '/src/Forms/lib.php';

use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

$rowsMode = (string) ($argv[1] ?? 'long');
// `hero` renderiza sólo la cabecera de la vista; `hero-sin-permisos` la misma
// cabecera con los tres permisos apagados, para comprobar que la migración a
// CoreHero no cambia qué botones ve cada rol.
$heroOnly = $rowsMode === 'hero' || $rowsMode === 'hero-sin-permisos';
$heroPermissions = $rowsMode !== 'hero-sin-permisos';

$pdo = null;
$canBulkEditSubmissions = true;
$canEditSubmissions = true;
$canDeleteSubmissions = true;
$canOpenManage = $heroPermissions;
$canOpenBuilder = $heroPermissions;
$canCreateForms = $heroPermissions;
$canManageSubmissionStatuses = $heroPermissions;
$formQuickView = 'all';
$submissionSearch = '';
$submissionFormFilter = '';
$submissionStatusFilter = '';
$submissionAssigneeFilter = '';
$submissionRelationFilter = '';
$submissionSort = 'date_desc';
$submissionPage = 1;
$submissionPerPage = 25;

$statusOptions = [
    'received' => ['label' => 'Recibido', 'bg' => 'rgba(14, 165, 233, .12)', 'color' => '#0369a1', 'border' => 'rgba(14, 165, 233, .28)'],
    'in_progress' => ['label' => 'En curso', 'bg' => 'rgba(234, 179, 8, .12)', 'color' => '#a16207', 'border' => 'rgba(234, 179, 8, .28)'],
    'closed' => ['label' => 'Cerrado', 'bg' => 'rgba(16, 185, 129, .12)', 'color' => '#047857', 'border' => 'rgba(16, 185, 129, .28)'],
];
$staffUsers = [
    ['id' => 1, 'name' => 'Enrique Domínguez'],
    ['id' => 2, 'name' => 'Carmen Villanueva'],
];
$forms = [['id' => 1, 'name' => 'Contacto general'], ['id' => 2, 'name' => 'Solicitud de presupuesto']];

$submissionFormOptions = ['' => 'Todos los formularios'];
foreach ($forms as $form) {
    $submissionFormOptions[(string) ((int) $form['id'])] = (string) $form['name'];
}
$submissionStatusOptions = ['' => 'Todos los estados'];
foreach ($statusOptions as $statusKey => $statusMeta) {
    $submissionStatusOptions[(string) $statusKey] = (string) $statusMeta['label'];
}
$submissionAssigneeOptions = ['' => 'Todos los asignados', '0' => 'Sin asignar'];
foreach ($staffUsers as $user) {
    $submissionAssigneeOptions[(string) ((int) $user['id'])] = (string) $user['name'];
}
$submissionRelationOptions = [
    '' => 'Todas las relaciones',
    'matched_client' => 'Cliente',
    'matched_prospect' => 'Prospecto',
    'needs_review' => 'Revisión',
    'unmatched' => 'Sin vincular',
];

$longRows = [
    [
        'id' => 41,
        'core_list_status' => 'received',
        'core_list_assignee' => 0,
        'core_list_name' => 'Eduardo Medina Cotgreave',
        'core_list_email' => 'emedinacotgreave@gmail.com',
        'core_list_source' => 'Landing campaña verano',
        'core_list_summary' => ['form_name' => 'Solicitud de presupuesto'],
        'submitted_at' => '2026-09-05 18:42:00',
        'client_id' => 0,
        'prospect_id' => 0,
        'pdf_path' => '',
        'form_name' => 'Solicitud de presupuesto',
    ],
    [
        'id' => 40,
        'core_list_status' => 'in_progress',
        'core_list_assignee' => 1,
        'core_list_name' => 'María de los Ángeles Fernández',
        'core_list_email' => 'mariangeles.fernandez@empresa-larga.example',
        'core_list_source' => 'Formulario web principal',
        'core_list_summary' => ['form_name' => 'Contacto general'],
        'submitted_at' => '2026-09-04 09:15:00',
        'client_id' => 0,
        'prospect_id' => 0,
        'pdf_path' => '',
        'form_name' => 'Contacto general',
    ],
];
$shortRows = [
    [
        'id' => 2,
        'core_list_status' => 'received',
        'core_list_assignee' => 0,
        'core_list_name' => 'Ana Ruiz',
        'core_list_email' => 'ana@ex.test',
        'core_list_source' => 'Web',
        'core_list_summary' => ['form_name' => 'Contacto'],
        'submitted_at' => '2026-09-05 10:00:00',
        'client_id' => 0,
        'prospect_id' => 0,
        'pdf_path' => '',
        'form_name' => 'Contacto',
    ],
];
$storedPdfRows = $longRows;
$storedPdfRows[0]['pdf_path'] = 'uploads/forms/submission-41.pdf';
$submissionPageRows = match ($rowsMode) {
    'short' => $shortRows,
    'pdf' => $storedPdfRows,
    default => $longRows,
};
$submissionTotal = count($submissionPageRows);

// --- tramo REAL de la vista ------------------------------------------------
$viewPath = $baseDir . '/views/formularios/submissions.php';
$viewSource = (string) file_get_contents($viewPath);
$startMarker = "<?php ob_start(); ?>\n    <?php foreach (\$submissionPageRows as \$submission): ?>";
$endMarker = "include dirname(__DIR__) . '/partials/core_list_complete.php';\n    ?>";
$start = strpos($viewSource, $startMarker);
$end = strpos($viewSource, $endMarker);
if ($start === false || $end === false) {
    fwrite(STDERR, "No se localizó el tramo de tabla en views/formularios/submissions.php\n");
    exit(1);
}
$slice = substr($viewSource, $start, $end - $start + strlen($endMarker));

if ($heroOnly) {
    // Tramo REAL de la cabecera: del contenedor de la vista al `include` de
    // CoreHero, ambos localizados por texto.
    $heroStartMarker = '<div class="space-y-6">';
    $heroEndMarker = "include dirname(__DIR__) . '/partials/module_hero.php';\n    ?>";
    $heroStart = strpos($viewSource, $heroStartMarker);
    $heroEnd = strpos($viewSource, $heroEndMarker);
    if ($heroStart === false || $heroEnd === false) {
        fwrite(STDERR, "No se localizó el tramo de cabecera en views/formularios/submissions.php\n");
        exit(1);
    }
    $heroSlice = substr($viewSource, $heroStart, $heroEnd - $heroStart + strlen($heroEndMarker));
    $heroSlice = str_replace(
        "include dirname(__DIR__) . '/partials/module_hero.php';",
        "include '" . $baseDir . "/views/partials/module_hero.php';",
        $heroSlice
    );
    ob_start();
    eval('?>' . $heroSlice);
    echo (string) ob_get_clean();
    return;
}
// `__DIR__` dentro de eval() sería el de esta fixture; el include se reescribe a
// ruta absoluta para que apunte al partial REAL de CoreList.
$slice = str_replace(
    "include dirname(__DIR__) . '/partials/core_list_complete.php';",
    "include '" . $baseDir . "/views/partials/core_list_complete.php';",
    $slice
);

// Las importaciones de esta fixture no alcanzan al código de eval(): se repiten
// dentro para que el tramo de la vista resuelva las clases de CoreList igual
// que cuando lo ejecuta el orquestador.
$listImports = 'use App\\UI\\List\\ListColumn; use App\\UI\\List\\ListDefinition;'
    . ' use App\\UI\\List\\ListFilter; use App\\UI\\List\\ListNavigation;'
    . ' use App\\UI\\List\\ListPagination; use App\\UI\\List\\ListResult;'
    . ' use App\\UI\\List\\ListSearch; use App\\UI\\List\\ListSort;'
    . ' use App\\UI\\List\\ListState; use App\\UI\\List\\ListSurface;';

ob_start();
eval($listImports . ' ?>' . $slice);
$tableHtmlOutput = (string) ob_get_clean();

if ((string) ($argv[2] ?? '') !== 'page') {
    echo $tableHtmlOutput;
    return;
}

require_once $baseDir . '/src/Themes/ThemeSchema.php';
require_once $baseDir . '/src/Themes/ThemeResolver.php';
require_once $baseDir . '/src/Themes/ThemeCompiler.php';
$themeDefinition = json_decode((string) file_get_contents($baseDir . '/themes/nexo-foundation.json'), true);
$resolvedTheme = (new \App\Themes\ThemeResolver())->resolve(is_array($themeDefinition) ? $themeDefinition : []);
$themeCss = (new \App\Themes\ThemeCompiler())->compileCss($resolvedTheme['tokens'], ':root');

$sheets = [
    'assets/css/intranet.css',
    'assets/css/core-pines.css',
    'assets/css/corechat.css',
    'assets/css/crm-help.css',
    'assets/css/compiled.css',
    'assets/css/theme-runtime-v2.css',
    'assets/css/crm-compact-base.css',
];
$links = '';
foreach ($sheets as $sheet) {
    $links .= '<link rel="stylesheet" href="file://' . $baseDir . '/' . $sheet . '">' . "\n";
}

echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="light"><head><meta charset="utf-8">' . "\n"
    . $links
    . '<style>' . $themeCss . '</style>' . "\n"
    . '<style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;'
    . '--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;'
    . '--font-label:monospace;--radius-sm:4px;--radius-md:6px;--radius-lg:10px}'
    . 'body{margin:0;background:var(--color-neutral)}</style>' . "\n"
    . '</head><body><div id="main-content">' . $tableHtmlOutput . '</div>'
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>'
    . '</body></html>';
