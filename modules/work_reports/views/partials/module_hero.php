<?php
/**
 * Cabecera compartida de Partes de Trabajo.
 *
 * Variables opcionales:
 * - $workReportsHeroActive: dashboard|planner|history|inbox|templates|create
 * - $workReportsHeroTitle
 * - $workReportsHeroDescription
 * - $workReportsHeroExtraHtml
 */
$workReportsHeroActive = isset($workReportsHeroActive) ? (string) $workReportsHeroActive : 'dashboard';
$workReportsHeroTitle = isset($workReportsHeroTitle) ? (string) $workReportsHeroTitle : 'Partes de trabajo';
$workReportsHeroDescription = isset($workReportsHeroDescription) ? (string) $workReportsHeroDescription : '';
$workReportsHeroExtraHtml = isset($workReportsHeroExtraHtml) ? (string) $workReportsHeroExtraHtml : '';
$workReportsHeroToday = date('Y-m-d');
$workReportsHeroLinks = [
    'dashboard' => ['Resumen', 'admin.php?view=work_reports_dashboard', 'router.php?view=work_reports_dashboard'],
    'my_tasks' => ['Mis tareas', 'admin.php?view=work_reports_my_tasks', 'router.php?view=work_reports_my_tasks'],
    'planner' => ['Planificador', 'admin.php?view=work_reports_planner&plan_date=' . urlencode($workReportsHeroToday), 'router.php?view=work_reports_planner&plan_date=' . urlencode($workReportsHeroToday)],
    'history' => ['Historial', 'admin.php?view=work_reports_list', 'router.php?view=work_reports_list'],
    'inbox' => ['Entregas', 'admin.php?view=work_reports_inbox', 'router.php?view=work_reports_inbox'],
    'templates' => ['Configuración', 'admin.php?view=work_reports_admin', 'router.php?view=work_reports_admin'],
];

ob_start();
foreach ($workReportsHeroLinks as $workReportsHeroKey => [$workReportsHeroLabel, $workReportsHeroAdminUrl, $workReportsHeroRouterUrl]) {
    $workReportsHeroIsActive = $workReportsHeroActive === $workReportsHeroKey;
    ?>
    <a href="<?= s($workReportsHeroAdminUrl) ?>" hx-get="<?= s($workReportsHeroRouterUrl) ?>" hx-target="#main-content" hx-push-url="<?= s($workReportsHeroAdminUrl) ?>" class="inline-flex h-10 items-center justify-center rounded-md px-4 label-mono text-[10px] uppercase transition <?= $workReportsHeroIsActive ? 'bg-tertiary text-white shadow-xs' : 'border border-secondary/20 bg-neutral text-primary hover:border-tertiary/35 hover:text-tertiary' ?>"><?= s($workReportsHeroLabel) ?></a>
    <?php
}
echo $workReportsHeroExtraHtml;
$moduleHeroActionsHtml = trim((string) ob_get_clean());
$moduleHeroKey = 'dashboard';
$moduleHeroTitle = $workReportsHeroTitle;
$moduleHeroDescription = $workReportsHeroDescription;
include __DIR__ . '/../../../../views/partials/module_hero.php';
