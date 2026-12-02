<?php

declare(strict_types=1);

/**
 * Fixture que renderiza LA FICHA INTEGRAL ENTERA -cliente y prospecto- en
 * CUALQUIERA de sus pestañas, fuera del orquestador, sin PDO y sin
 * GestorModulos.
 *
 * POR QUÉ EXISTE. Se reportó que "a la Ficha Integral le falta el diseño nuevo
 * de las pestañas". Ninguna guarda de texto podía encontrar la barra: el
 * contenido de la ficha CAMBIA POR PESTAÑA y se arma desde partials
 * compartidos (`profile_activity_hub`, `entity_documents_panel`,
 * `entity_mail_threads_panel`, `calendar_widget`, `module_hero`...), así que
 * una tira de selección puede vivir dentro de un panel y no aparecer al leer
 * `detalle.php` ni `prospectos.php`. La única forma de inventariarlas es
 * MONTAR LA FICHA COMPLETA y mirar el DOM resultante.
 *
 * QUÉ RENDERIZA. El tramo real de marcado de cada ficha -desde el hero hasta
 * el final del bloque de detalle-, extraído por marcadores de texto y
 * ejecutado con datos sintéticos. Lo que se mide es el marcado que escribe la
 * vista y la piel que ponen las hojas reales.
 *
 * LO QUE NO ALCANZA, declarado. `entity_documents_panel.php` y
 * `entity_mail_threads_panel.php` abandonan si no hay `PDO`, así que su cuerpo
 * no se monta aquí. Se revisaron a mano: ninguno de los dos contiene una tira
 * de selección -sólo insignias, tarjetas y botones de acción sueltos-.
 *
 * Uso: php tests/fixtures/profile_full_render.php <cliente|prospecto> <pestaña>
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir.'/vendor/autoload.php'; require_once $baseDir.'/helpers.php';

$quien = (string)($argv[1] ?? 'cliente');
$tab   = (string)($argv[2] ?? 'vista_general');

$noop=['labels'=>[],'series'=>[],'datasets'=>[],'data'=>[]];
$svc = new class { public function buildTimeline(array $a, array $b, int $n): array { return []; }
                   public function fetchNotes(...$a): array { return []; }
                   public function fetchInteractions(...$a): array { return []; }
                   public function countNotes(...$a): int { return 0; }
                   public function countInteractions(...$a): int { return 0; } };

if ($quien === 'cliente') {
    $src = (string) file_get_contents($baseDir.'/views/partials/clientes/detalle.php');
    $start = strpos($src, "    <?php if (in_array(\$detalle_tab, ['tareas', 'campanas_email'], true)): ?>");
    $code = substr($src, $start);
    $code = str_replace('__DIR__', var_export($baseDir.'/views/partials/clientes', true), $code);
    $scope = [
      'detalle_tab'=>$tab, 'detalle_tabs'=>['vista_general'=>'Vista General','tareas'=>'Tareas','notas'=>'Notas','interacciones'=>'Interacciones','correos'=>'Correos','campanas_email'=>'Campañas Email'],
      'detalle_tab_mounts'=>[], 'layoutWidgetMounts'=>[],
      'layoutIsHidden'=>static fn(string $i):string=>'', 'layoutSpanAttr'=>static fn(string $i):string=>'',
      'layoutItems'=>[], 'layoutActiveIds'=>[],
      'client'=>['id'=>3,'name'=>'Cliente de prueba','phone'=>'600111222','email'=>'c@example.test','dni'=>'B1','address'=>'','city'=>'','notes'=>'','status'=>'activo','company'=>''],
      'client_id'=>3,'client_type'=>'empresa','client_icon'=>'','client_tags'=>[],'clientKnownTags'=>[],
      'client_custom_definitions'=>[],'client_custom_values'=>[],'client_followups'=>[],'client_interactions'=>[],
      'client_notes'=>[],'client_profile_badges'=>[],'client_profile_rating'=>3,'client_action_result'=>null,
      'clientSnapshots'=>[],'clientActivity30dHasData'=>false,'clientCalendarHasUpcoming'=>false,
      'clientCampaignHasDeliveries'=>false,'clientHealthHasData'=>false,'clientKnowledgeMapHasData'=>false,
      'clientNotesTimeHasData'=>false,'clientTasksMixHasData'=>false,'clientTicketsHasData'=>false,
      'clientTimeInvestmentHasData'=>false,'clientTimelineHasData'=>false,
      'chartCalendarLineConfig'=>$noop,'chartCampaignsDonutConfig'=>$noop,'chartClientHealthConfig'=>$noop,
      'chartEngagementConfig'=>$noop,'chartKnowledgeTreemapConfig'=>$noop,'chartNotesTimeConfig'=>$noop,
      'chartTasksRadarConfig'=>$noop,'chartTicketPolarConfig'=>$noop,'chartTimeBarsConfig'=>$noop,'chartTimelineHeatmapConfig'=>$noop,
      'all_available_tags'=>[],'all_users'=>[],'staff_assignments'=>[],'representatives'=>[],'represented_companies'=>[],
      'prospect_conversions'=>[],'milestones'=>[],'tasks'=>[],'task_summary'=>['total'=>0],'relatedEntityCount'=>0,
      'healthAvg'=>0,'ticketMessageAvg'=>0,'interactionTypeSeries'=>[],'taskStatusSeries'=>[],'coreNoteCategoryCounts'=>[],
      'calendarWindowDays'=>30,'calendar_mode'=>'mes','calendar_month'=>date('Y-m'),'calendar_scope'=>'cliente',
      'calendar_scope_id'=>3,'calendar_sources'=>[],'calendar_title'=>'Agenda','calendar_week'=>date('Y-\WW'),
      'detalle_month_input'=>date('Y-m'),'now'=>date('Y-m-d H:i:s'),'now_ts'=>time(),
      'action_ok'=>null,'action_error'=>null,'action_message'=>'',
      'profileActivityService'=>$svc,
      'client_profile_activity_notes'=>[], 'client_profile_activity_interactions'=>[],
      'client_profile_activity_notes_total'=>0,'client_profile_activity_interactions_total'=>0,
      'client_email_campaigns'=>[], 'client_email_campaigns_total'=>0,
      'profile_page'=>1,'profile_page_size'=>25,
      'entityDocumentsHasAny'=>false,'entityDocumentsEntityType'=>'client','entityDocumentsEntityId'=>3,
      'entityDocumentsGroupId'=>1,'entityDocumentsMailActionBase'=>'',
      'mailThreadsPanelEntityType'=>'client','mailThreadsPanelEntityId'=>3,'mailThreadsPanelLimit'=>10,
      'mailThreadsPanelTitle'=>'Correos','mailThreadsPanelDescription'=>'','mailThreadsPanelActionBase'=>'',
      'clientInteractionModalTab'=>'','clientInteractionModalTarget'=>'',
      'current_group_id'=>1,
    ];
} else {
    $src = (string) file_get_contents($baseDir.'/views/prospectos.php');
    $start = strpos($src, '    <?php if (in_array($prospect_tab, [\'tareas\', \'campanas_email\'], true)): ?>');
    $end   = strpos($src, '    <?php include __DIR__ . \'/partials/media_picker_modal.php\'; ?>', (int) $start);
    $code = substr($src, $start, $end - $start);
    $code = str_replace('__DIR__', var_export($baseDir.'/views', true), $code);
    $scope = [
      'prospect_tab'=>$tab,
      'prospect_tabs'=>['vista_general'=>'Vista General','tareas'=>'Tareas','notas'=>'Notas','interacciones'=>'Interacciones','tickets'=>'Tickets','correos'=>'Correos','campanas_email'=>'Campañas Email','documentos_comerciales'=>'Presupuestos / Facturas'],
      'detail_mounts'=>[], 'layoutWidgetMounts'=>[],
      'layoutIsHidden'=>static fn(string $i):string=>'', 'layoutSpanAttr'=>static fn(string $i):string=>'',
      'layoutItems'=>[], 'layoutActiveIds'=>[],
      'detail'=>['id'=>7,'name'=>'Prospecto','phone'=>'600','email'=>'p@e.test','dni'=>'X1','status'=>'nuevo','notes'=>'','address'=>'','city'=>'','company'=>''],
      'detail_id'=>7,'detail_type'=>'empresa','detail_status_class'=>'label-mono text-[10px]','detail_status_text'=>'NUEVO',
      'detail_labels'=>[],'detail_interactions'=>[],'detail_followups'=>[],'detail_tasks'=>[],'detail_notes'=>[],
      'detail_tickets'=>[],'detail_task_summary'=>['total'=>0],'detailDocumentsHasAny'=>false,
      'list_context_suffix'=>'','current_group_id'=>1,'prospect_profile_rating'=>3,'prospectSnapshots'=>[],
      'prospectCompleteness'=>['score'=>60,'missing'=>[]],
      'prospectPipelineChart'=>$noop,'prospectHealthChart'=>$noop,'prospectActivityChart'=>$noop,'prospectActivityTrend'=>[],
      'prospectTaskChart'=>$noop,'prospectTaskChartHasData'=>false,'prospectContactChart'=>$noop,'prospectContactHasData'=>false,
      'prospectFollowupChart'=>$noop,'prospectFollowupChartHasData'=>false,'prospectCampaignChart'=>$noop,
      'prospectCampaignChartHasData'=>false,'prospectMixHasData'=>false,'prospectPulseHasData'=>false,
      'prospect_action_result'=>null,'profile_page'=>1,'profile_page_size'=>25,
      'entityDocumentsEntityType'=>'prospect','entityDocumentsEntityId'=>7,'entityDocumentsGroupId'=>1,'entityDocumentsMailActionBase'=>'',
      'mailThreadsPanelEntityType'=>'prospect','mailThreadsPanelEntityId'=>7,'mailThreadsPanelLimit'=>10,
      'mailThreadsPanelTitle'=>'Correos','mailThreadsPanelDescription'=>'','mailThreadsPanelActionBase'=>'',
      'profileActivityService'=>$svc,
      'detail_profile_activity_notes'=>[], 'detail_profile_activity_interactions'=>[],
      'detail_profile_activity_notes_total'=>0,'detail_profile_activity_interactions_total'=>0,
      'detail_profile_activity_items'=>[],
      'detail_email_campaigns'=>[], 'detail_email_campaigns_total'=>0,
      'prospect_email_campaigns'=>[], 'prospect_email_campaigns_total'=>0,
      'action_ok'=>null,'action_error'=>null,'action_message'=>'',
    ];
}
extract($scope, EXTR_SKIP);
ob_start(); eval('?>'.$code); $body=(string)ob_get_clean();

require_once $baseDir.'/src/Themes/ThemeSchema.php'; require_once $baseDir.'/src/Themes/ThemeResolver.php'; require_once $baseDir.'/src/Themes/ThemeCompiler.php';
$t=json_decode((string)file_get_contents($baseDir.'/themes/nexo-foundation.json'),true);
$r=(new \App\Themes\ThemeResolver())->resolve(is_array($t)?$t:[]);
$themeCss=(new \App\Themes\ThemeCompiler())->compileCss($r['tokens'],':root');
$links='';foreach(['assets/css/core-pines.css','assets/css/compiled.css','assets/css/theme-runtime-v2.css','assets/css/crm-compact-base.css'] as $s){$links.='<link rel="stylesheet" href="file://'.$baseDir.'/'.$s.'">';}
echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="light"><head><meta charset="utf-8">'.$links
 .'<style>'.$themeCss.'</style><style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;--font-label:monospace;--radius-sm:4px;--radius-md:6px;--radius-lg:10px}body{margin:0;padding:16px;background:var(--color-neutral)}</style>'
 .'</head><body class="admin-workspace"><div id="main-content">'.$body.'</div><pre id="probe-out" style="position:fixed;left:-9999px"></pre></body></html>';
