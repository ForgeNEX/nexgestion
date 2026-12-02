<?php

declare(strict_types=1);

/**
 * Fixture del MODAL DE NUEVA TAREA — el que el usuario reportó con captura.
 *
 * QUÉ MONTA. El bloque `#task-modal` EXTRAÍDO LITERALMENTE de
 * `views/tareas.php` -desde `<div id="task-modal"` hasta el modal hermano de
 * importación- y ejecutado como PHP con las variables que la vista le
 * prepara. No se maqueta ni un campo: si la vista cambia un `name`, un
 * `data-core-select` o el orden del DOM, esta fixture lo refleja.
 *
 * POR QUÉ SE EXTRAE EN VEZ DE INCLUIR LA VISTA. `views/tareas.php` abre `$pdo`
 * y consulta la base de datos en su cabecera. El bloque del modal NO: sus
 * únicas dependencias son las quince variables que se inyectan aquí abajo, y
 * eso se comprobó leyendo todas las islas PHP del bloque. Si mañana el bloque
 * pasa a depender de algo más, PHP fallará con «undefined variable» en vez de
 * dar verde por omisión.
 *
 * LAS TRES BANDERAS DE RECORDATORIO VAN EN `true` A PROPÓSITO. No son
 * opcionales en la práctica: `20260521_000069_add_task_reminder_policy.sql` es
 * una migración estándar, así que una instalación al día las tiene y el modal
 * real muestra esos tres campos.
 *
 * LOS GRUPOS SÍ SON DATO, NO ESQUEMA. `$allGroups` sale de una consulta: hay
 * tenants con grupos y tenants sin ellos, y ese bloque añade un campo con
 * `size="4"` y su nota. Por eso es un PERFIL y no una constante.
 *
 * Argumentos:
 *   1  `page` para envolver en un documento con las hojas reales y el tema
 *      compilado, quitándole `hidden` para que se pueda medir. Vacío emite
 *      sólo el fragmento.
 *   2  perfil: `sin-grupos` (por defecto) o `con-grupos`.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/helpers.php';

$source = (string) file_get_contents($baseDir . '/views/tareas.php');
$start = strpos($source, '<div id="task-modal" class=');
$end = strpos($source, '<div id="tasks-import-modal"');
if ($start === false || $end === false || $end <= $start) {
    fwrite(STDERR, "No se localizó el bloque `#task-modal` en views/tareas.php\n");
    exit(1);
}
$slice = substr($source, $start, $end - $start);

/* Las variables que la vista prepara antes de imprimir el modal. */
$filtersQuery = 'view=tareas';
$labelManagerQuery = 'view=tareas&panel=labels';
$currentTaskUserName = 'Ana Ruiz';
$currentTaskUserAvatarUrl = 'data:image/gif;base64,R0lGODlhAQABAAAAACw=';
$statusMeta = [
    'por_hacer' => ['label' => 'Por Hacer'],
    'en_progreso' => ['label' => 'En Progreso'],
    'realizada' => ['label' => 'Realizada'],
];
$hasTaskReminderPolicy = true;
$hasTaskReminderWindows = true;
$hasTaskReminderTargets = true;
$allLabels = [
    ['id' => 1, 'name' => 'Urgente'],
    ['id' => 2, 'name' => 'Comercial'],
];
$allUsers = [
    ['id' => 1, 'name' => 'Ana Ruiz'],
    ['id' => 2, 'name' => 'Luis Gómez'],
];
$allGroups = (string) ($argv[2] ?? 'sin-grupos') === 'con-grupos'
    ? [['id' => 1, 'name' => 'Soporte', 'member_count' => 4]]
    : [];

$temporary = tempnam(sys_get_temp_dir(), 'taskmodal') . '.php';
file_put_contents($temporary, $slice);
ob_start();
require $temporary;
$fragment = (string) ob_get_clean();
@unlink($temporary);

if ((string) ($argv[1] ?? '') !== 'page') {
    echo $fragment;
    return;
}

/* Se abre el modal: en la vista nace oculto y un modal oculto no se mide. */
$fragment = preg_replace(
    '~(<div id="task-modal" class=")hidden ~',
    '$1',
    $fragment,
    1
) ?? $fragment;

require_once $baseDir . '/src/Themes/ThemeSchema.php';
require_once $baseDir . '/src/Themes/ThemeResolver.php';
require_once $baseDir . '/src/Themes/ThemeCompiler.php';
$themeDefinition = json_decode((string) file_get_contents($baseDir . '/themes/nexo-foundation.json'), true);
$resolvedTheme = (new \App\Themes\ThemeResolver())->resolve(is_array($themeDefinition) ? $themeDefinition : []);
$themeCss = (new \App\Themes\ThemeCompiler())->compileCss($resolvedTheme['tokens'], ':root');

$links = '';
foreach ([
    'assets/css/core-pines.css',
    'assets/css/compiled.css',
    'assets/css/theme-runtime-v2.css',
    'assets/css/crm-compact-base.css',
] as $sheet) {
    $links .= '<link rel="stylesheet" href="file://' . $baseDir . '/' . $sheet . '">' . "\n";
}

echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="light"><head><meta charset="utf-8">' . "\n"
    . $links
    . '<style>' . $themeCss . '</style>' . "\n"
    . '<style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;'
    . '--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;'
    . '--font-label:monospace;--radius-sm:4px;--radius-md:6px;--radius-lg:10px}'
    . 'body{margin:0;background:var(--color-neutral)}</style>' . "\n"
    . '</head><body class="admin-workspace"><div id="main-content">' . $fragment . '</div>'
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>'
    . '</body></html>';
