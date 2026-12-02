<?php
/**
 * Orden de trabajo y flujo operativo · ficha de una orden.
 *
 * Barra de fases (configurables en gtot_ajustes) con los requisitos de cada una,
 * pausa con causa y una pestaña por área de la especificación 6.1. Lee y escribe
 * los mismos datos que el resto del taller (orden, piezas, mano de obra,
 * presupuesto del portal, cobro), así que lo que se cambia aquí se ve en Kanban,
 * Órdenes activas, la ficha gt_orden y el seguimiento público, y al revés.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/orden_flujo.php';

gt_workshop_ensure_operational_schema($pdo);
gtot_ensure_schema($pdo);

$gtotId = (int) ($_GET['id'] ?? $_POST['work_order_id'] ?? 0);
$gtotTabs = gtot_tabs();
// Enlaces antiguos a la ficha del taller (order_tab=…) caen en la pestaña equivalente.
// Las 14 pestañas de antes son ahora secciones de 7 pestañas: un enlace antiguo (tab=autorizacion,
// tab=materiales…) abre la pestaña que la contiene y baja hasta esa sección.
$gtotSeccionPedida = isset($_GET['order_tab']) && !isset($_GET['tab']) ? '' : (string) ($_GET['tab'] ?? '');
$gtotTab = isset($_GET['order_tab']) && !isset($_GET['tab']) ? gtot_tab_desde_clasica((string) $_GET['order_tab']) : gtot_tab_de_seccion($gtotSeccionPedida !== '' ? $gtotSeccionPedida : 'resumen');
if (!isset($gtotTabs[$gtotTab])) {
    $gtotTab = 'resumen';
}

$gtotOk = null;
$gtotError = null;
$gtotMensaje = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtotOk = ($module_action_result['ok'] ?? false) === true;
    $gtotError = $module_action_result['error'] ?? null;
    $gtotMensaje = (string) ($module_action_result['message'] ?? '');
}

$gtotDatos = null;
try {
    $gtotDatos = gtot_cargar($pdo, $gtotId);
} catch (Throwable $e) {
    error_log('[gestion_taller] gtot_orden: ' . $e->getMessage());
}
if ($gtotDatos === null) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró la orden de trabajo.</p></div>';
    return;
}

// Permisos por rol del taller (solo si la capa existe y están activados).
$gtotPrecios = true;
if (is_file(__DIR__ . '/../lib/permisos.php')) {
    require_once __DIR__ . '/../lib/permisos.php';
    if (!gt_perm_puede_orden($pdo, $gtotId)) {
        echo gt_perm_aviso_orden();
        return;
    }
    $gtotPrecios = gt_puede($pdo, 'gt_orden.cambiar_precios');
}
$gtotOrden = $gtotDatos['orden'];
$gtotFlujo = $gtotDatos['flujo'];
$gtotFases = gtot_fases($pdo);
$gtotFaseSlugs = array_keys($gtotFases);
$gtotFase = (string) $gtotFlujo['fase'];
$gtotFaseIdx = gtot_fase_indice($pdo, $gtotFase);
$gtotSettings = gt_settings_get($pdo);
$gtotAjustes = gtot_ajustes($pdo);
$gtotCerrada = (string) $gtotOrden['status'] === 'entregado';
$gtotPausada = (int) ($gtotFlujo['pausada'] ?? 0) === 1 && !$gtotCerrada;
$gtotRequisitos = gtot_requisitos($pdo, $gtotId, $gtotFlujo);
$gtotUsuarios = gt_fetch_active_users_basic($pdo, 400);
$gtotPrioridades = gt_priority_options();
$gtotCausas = gtot_causas_pausa();
$gtotCanales = gtot_canales();
$gtotUserId = (int) ($GLOBALS['current_user_id'] ?? 0);

$gtotTareas = gtot_tareas($pdo, $gtotId);
$gtotPiezas = gtot_piezas($pdo, $gtotId);
$gtotManoObra = gtot_mano_obra($pdo, $gtotId);
$gtotLineas = gtot_presupuesto_lineas($pdo, $gtotId);
$gtotTotales = gtot_presupuesto_totales($pdo, $gtotId);
$gtotAutorizacion = gtot_autorizada($pdo, $gtotId, $gtotFlujo);
$gtotBloqueos = gtot_bloqueos_terminar($pdo, $gtotId);
$gtotChecklist = gtot_checklist($pdo, $gtotId, $gtotAjustes);
$gtotDocumentos = gtot_documentos($pdo, $gtotId);
$gtotComunicaciones = gtot_comunicaciones($pdo, $gtotId);
require_once __DIR__ . '/../lib/cierre.php';
gtcie_ensure_schema($pdo);
$gtotCobros = gtcob_cobros($pdo, $gtotId);
$gtotCobro = gtcob_resumen($pdo, $gtotId, $gtotCobros);

$gtotBase = 'router.php?view=gtot_orden&id=' . $gtotId;
$gtotAdmin = 'admin.php?view=gtot_orden&id=' . $gtotId;
$gtotAct = static fn (string $tab, string $op): string => $gtotBase . '&tab=' . $tab . '&action=ot_' . $op;
$gtotHx = static function (string $tab, string $op, bool $ficheros = false) use ($gtotAct, $gtotAdmin): string {
    $url = s($gtotAct($tab, $op));
    return 'method="post" action="' . $url . '" hx-post="' . $url . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($gtotAdmin . '&tab=' . $tab) . '"'
        . ($ficheros ? ' enctype="multipart/form-data" hx-encoding="multipart/form-data"' : '');
};
$gtotHidden = '<input type="hidden" name="work_order_id" value="' . $gtotId . '">';
// Recepción firmada en papel: aviso hasta que se adjunte la foto del resguardo firmado (área «resguardo»).
$gtotFirmaPapelPend = (int) ($gtotOrden['firma_papel'] ?? 0) === 1
    && array_filter($gtotDocumentos, static fn ($d) => (string) ($d['area'] ?? '') === 'resguardo') === [];
$gtotFirmaPapelAviso = static function () use ($gtotFirmaPapelPend, $gtotHx, $gtotHidden): string {
    if (!$gtotFirmaPapelPend) {
        return '';
    }
    return '<div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-4 py-3 space-y-2" data-gtot-firma-papel="1">'
        . '<p class="text-sm text-primary"><b>Firma en papel pendiente de adjuntar.</b> El cliente firmó el resguardo de depósito en papel: haz una foto del papel firmado y súbela aquí.</p>'
        . '<form ' . $gtotHx('documentos', 'documento_subir', true) . ' class="flex flex-wrap items-center gap-2">' . $gtotHidden
        . '<input type="hidden" name="area" value="resguardo"><input type="file" name="documento" accept="image/*,application/pdf" capture="environment" required class="text-sm">'
        . '<button type="submit" class="' . s(ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2') . '">Subir resguardo firmado</button></form></div>';
};
$gtotNav = static fn (string $router, string $admin): string => 'href="' . s($admin) . '" hx-get="' . s($router) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($admin) . '"';
$gtotLabel = 'block ' . ui_field_label_classes('sm');
$gtotInput = ui_field_classes('text');
$gtotSelect = ui_field_classes('select');
$gtotArea = ui_field_classes('textarea');
$gtotBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtotBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtotCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
$gtotEdit = !$gtotCerrada;
$gtotTitulo = static function (string $eyebrow, string $titulo, string $sub = ''): string {
    return '<div><p class="label-mono text-[10px] text-secondary">' . s($eyebrow) . '</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">' . s($titulo) . '</h3>'
        . ($sub !== '' ? '<p class="text-xs text-secondary mt-1">' . s($sub) . '</p>' : '') . '</div>';
};
$gtotDocsArea = static function (string $area) use ($gtotDocumentos): array {
    return array_values(array_filter($gtotDocumentos, static fn ($d) => (string) $d['area'] === $area));
};
$gtotFaseFinal = '';
foreach ($gtotFases as $slug => $f) {
    if (!empty($f['final'])) {
        $gtotFaseFinal = (string) $slug;
        break;
    }
}
$gtotSiguiente = $gtotFaseSlugs[$gtotFaseIdx + 1] ?? '';
$gtotNumero = '#' . $gtotId;
if (is_file(__DIR__ . '/../lib/facturacion.php')) {
    require_once __DIR__ . '/../lib/facturacion.php';
    $gtotNumero = function_exists('gtf_numero') ? gtf_numero($pdo, $gtotId) : $gtotNumero;
}
// Paneles de la antigua ficha del taller (diagnóstico con plano, piezas, mano de obra,
// entrada y timeline) incrustados en la pestaña que corresponde: una sola ficha.
$gtotIncrustar = static function (string $panel) use ($pdo, $gtotId, $gtotTab): void {
    $GLOBALS['GT_ORDEN_EMBED'] = ['panel' => $panel, 'tab' => $gtotTab];
    $prevGet = $_GET;
    $_GET['id'] = $gtotId;
    try {
        include __DIR__ . '/orden.php';
    } finally {
        unset($GLOBALS['GT_ORDEN_EMBED']);
        $_GET = $prevGet;
    }
};
$gtotMedios = 0;
try {
    $gtotMedSt = $pdo->prepare("SELECT COUNT(*) FROM core_media m WHERE (m.entity_type IN ('work_order', 'gt_work_order') AND m.entity_id = ?) OR m.id IN (SELECT l.media_id FROM mod_gt_work_order_media l WHERE l.work_order_id = ?)");
    $gtotMedSt->execute([$gtotId, $gtotId]);
    $gtotMedios = (int) $gtotMedSt->fetchColumn();
} catch (Throwable $e) {
    $gtotMedios = 0;
}
$gtotPerm = ['eliminar' => true, 'reabrir' => false];
if (function_exists('gt_puede')) {
    $gtotPerm['eliminar'] = gt_puede($pdo, 'gt_orden.eliminar');
    $gtotPerm['reabrir'] = gt_perm_tiene($pdo, 'gt_orden.reabrir');
}
$gtotStageHoras = gt_elapsed_hours((string) ($gtotOrden['status_since'] ?? $gtotFlujo['fase_desde'] ?? ''));
$gtotStageLimite = gt_status_stale_threshold_hours($gtotSettings, (string) $gtotOrden['status']);
$gtotEstancada = !$gtotCerrada && $gtotStageLimite > 0 && $gtotStageHoras >= $gtotStageLimite;
$gtotTel = preg_replace('/[^0-9+]/', '', (string) ($gtotOrden['client_phone'] ?? ''));
$gtotWa = ltrim((string) $gtotTel, '+');
if ($gtotWa !== '' && strlen($gtotWa) === 9) {
    $gtotWa = '34' . $gtotWa;
}
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtot-orden="<?php echo $gtotId; ?>">
    <?php
    // Cabecera: título (truncado) + descripción fija; las acciones van en su propia fila
    // de posición estable (no dependen del largo del título ni de los avisos) y el
    // estado de la orden en una línea propia que se repinta con cada respuesta.
    $gtotCliente = trim((string) $gtotOrden['client_name']);
    $moduleHeroKey = 'default';
    $moduleHeroTitle = $gtotNumero . ' · ' . trim((string) $gtotOrden['plate']) . ' · ' . (mb_strlen($gtotCliente, 'UTF-8') > 40 ? rtrim(mb_substr($gtotCliente, 0, 39, 'UTF-8')) . '…' : $gtotCliente);
    $moduleHeroDescription = 'Orden de trabajo · ' . trim((string) ($gtotOrden['brand'] ?? '') . ' ' . (string) ($gtotOrden['model'] ?? '')) . ' · entrada ' . gtot_fecha((string) ($gtotOrden['opened_at'] ?? $gtotOrden['created_at'] ?? ''));
    $moduleHeroActionsHtml = '';
    ?>
    <style>
        [data-gtot-hero] :is(h1, h2) { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
        [data-gtot-hero] > * { min-width: 0; }
    </style>
    <div data-gtot-hero="1" class="min-w-0" title="<?php echo s($gtotNumero . ' · ' . trim((string) $gtotOrden['plate']) . ' · ' . $gtotCliente); ?>">
        <?php require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtot_orden.' . $gtotTab); include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
    </div>

    <div id="gtot-barra-acciones" data-testid="gtot-barra-acciones" role="toolbar" aria-label="Acciones de la orden" class="flex flex-wrap items-center gap-2">
        <?php if ($gtotEdit): ?>
            <?php if ($gtotPausada): ?>
                <button type="button" id="gtot-btn-reanudar" data-testid="gtot-btn-reanudar" data-gtot-open="gtot-modal-reanudar-<?php echo $gtotId; ?>" class="<?php echo s($gtotBtn); ?>"><i <?php echo core_icon_attrs('play', 'h-4 w-4'); ?>></i>Reanudar</button>
            <?php else: ?>
                <button type="button" id="gtot-btn-cambiar-fase" data-testid="gtot-btn-cambiar-fase" data-gtot-open="gtot-modal-fase-<?php echo $gtotId; ?>" class="<?php echo s($gtotBtn); ?>"><i <?php echo core_icon_attrs('arrow-right-left', 'h-4 w-4'); ?>></i>Cambiar fase</button>
                <button type="button" id="gtot-btn-pausar" data-testid="gtot-btn-pausar" data-gtot-open="gtot-modal-pausa-<?php echo $gtotId; ?>" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('pause', 'h-4 w-4'); ?>></i>Pausar</button>
            <?php endif; ?>
        <?php endif; ?>
        <button type="button" id="gtot-btn-hoja" data-testid="gtot-btn-hoja" data-gtdoc-imprimir="resguardo" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Resguardo de depósito</button>
        <a id="gtot-btn-cliente" data-testid="gtot-btn-cliente" <?php echo $gtotNav('router.php?view=clientes&modo=detalle&id=' . (int) $gtotOrden['client_id'], 'admin.php?view=clientes&modo=detalle&id=' . (int) $gtotOrden['client_id']); ?> class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('user', 'h-4 w-4'); ?>></i>Cliente</a>
        <?php if (is_file(__DIR__ . '/gtm_movil.php') && (!function_exists('gt_perm_tiene') || gt_perm_tiene($pdo, 'gtm_movil.ver'))): ?><a id="gtot-btn-app" data-testid="gtot-btn-app" <?php echo $gtotNav('router.php?view=gtm_movil&id=' . $gtotId, 'admin.php?view=gtm_movil&id=' . $gtotId); ?> class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('smartphone', 'h-4 w-4'); ?>></i>App móvil</a><?php endif; ?>
        <?php if (is_file(__DIR__ . '/gtm_etiqueta.php') && (!function_exists('gt_perm_tiene') || gt_perm_tiene($pdo, 'gtm_etiqueta.ver'))): ?><a id="gtot-btn-etiqueta" data-testid="gtot-btn-etiqueta" <?php echo $gtotNav('router.php?view=gtm_etiqueta&id=' . $gtotId, 'admin.php?view=gtm_etiqueta&id=' . $gtotId); ?> class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('qr-code', 'h-4 w-4'); ?>></i>Etiqueta QR</a><?php endif; ?>
        <a id="gtot-btn-archivos" data-testid="gtot-btn-medios" <?php echo $gtotNav($gtotBase . '&tab=documentos', $gtotAdmin . '&tab=documentos'); ?> class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('paperclip', 'h-4 w-4'); ?>></i>Archivos (<?php echo count($gtotDocumentos) + $gtotMedios; ?>)</a>
        <a id="gtot-btn-pedidos" data-testid="gtot-btn-pedidos" <?php echo $gtotNav('router.php?view=gt_pedidos&q=' . rawurlencode((string) $gtotOrden['public_code']), 'admin.php?view=gt_pedidos&q=' . rawurlencode((string) $gtotOrden['public_code'])); ?> class="<?php echo s($gtotBtn2); ?>">Pedidos</a>
        <?php if (is_file(__DIR__ . '/gtf_orden.php') && in_array((string) $gtotOrden['status'], ['listo_entrega', 'entregado'], true)): ?>
            <a id="gtot-btn-facturar" data-testid="gtot-btn-facturar" <?php echo $gtotNav('router.php?view=gtf_orden&id=' . $gtotId, 'admin.php?view=gtf_orden&id=' . $gtotId); ?> class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('receipt', 'h-4 w-4'); ?>></i>Facturar</a>
        <?php endif; ?>
        <?php if ($gtotCerrada && $gtotPerm['eliminar']): ?>
            <form hx-post="router.php?view=gt_historial&action=delete_order" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gt_historial" hx-confirm="¿Eliminar definitivamente esta orden entregada? Esta acción no se puede deshacer." class="inline"><?php echo $gtotHidden; ?><button type="submit" id="gtot-btn-eliminar" data-testid="gtot-btn-eliminar" class="<?php echo s($gtotBtn2); ?> text-red-700"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i>Eliminar</button></form>
        <?php endif; ?>
        <a id="gtot-btn-volver" data-testid="gtot-btn-volver" <?php echo $gtotNav($gtotCerrada ? 'router.php?view=gt_historial' : 'router.php?view=gtot_flujo', $gtotCerrada ? 'admin.php?view=gt_historial' : 'admin.php?view=gtot_flujo'); ?> class="<?php echo s($gtotBtn2); ?>"><?php echo $gtotCerrada ? 'Volver al historial' : 'Volver al flujo'; ?></a>
    </div>

    <p id="gtot-estado" data-testid="gtot-estado" aria-live="polite" data-gtot-fase="<?php echo s($gtotFase); ?>" data-gtot-status="<?php echo s((string) $gtotOrden['status']); ?>" class="label-mono text-[10px] text-secondary">
        Fase <span class="text-primary font-semibold" data-testid="gtot-estado-fase"><?php echo s(gtot_fase_label($pdo, $gtotFase)); ?></span> desde <?php echo s(gtot_fecha((string) ($gtotFlujo['fase_desde'] ?? ''))); ?>
<span hidden data-testid="gtot-estado-taller"><?php echo s(gt_status_label($gtotSettings, (string) $gtotOrden['status'])); ?></span><?php echo $gtotPausada ? ' · <span class="text-amber-700">en pausa</span>' : ''; ?>
    </p>

    <?php if ($gtotOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtotMensaje !== '' ? $gtotMensaje : 'Operación completada.'); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtotMensaje !== '' ? $gtotMensaje : 'Operación completada.'); ?></p></div>
    <?php elseif ($gtotError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtotError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $gtotError); ?></p></div>
    <?php endif; ?>

    <?php if ($gtotPausada): ?>
        <div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <p class="label-mono text-[10px] text-amber-700">
                En pausa desde <?php echo s(gtot_fecha((string) $gtotFlujo['pausa_desde'])); ?> · <?php echo s($gtotCausas[(string) $gtotFlujo['pausa_causa']] ?? 'Pausa'); ?><?php echo trim((string) ($gtotFlujo['pausa_nota'] ?? '')) !== '' ? ' — ' . s((string) $gtotFlujo['pausa_nota']) : ''; ?>
            </p>
            <button type="button" data-gtot-open="gtot-modal-reanudar-<?php echo $gtotId; ?>" class="<?php echo s($gtotBtn2); ?>">Reanudar</button>
        </div>
    <?php endif; ?>
    <?php if ($gtotCerrada): ?>
        <div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-amber-700">Orden entregada y cerrada: solo se admiten comunicaciones, documentos y datos de cierre.</p>
            <?php if ($gtotPerm['reabrir']): ?>
                <details data-guia="ot-reabrir" class="mt-2">
                    <summary class="cursor-pointer label-mono text-[10px] text-amber-700 underline">Reabrir la orden</summary>
                    <form method="post" action="<?php echo s($gtotBase . '&tab=' . $gtotTab . '&action=reopen_order'); ?>" hx-post="<?php echo s($gtotBase . '&tab=' . $gtotTab . '&action=reopen_order'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Reabrir esta orden entregada? Quedará registrado quién y por qué." class="mt-2 grid grid-cols-1 md:grid-cols-4 gap-2 items-end">
                        <?php echo $gtotHidden; ?>
                        <div class="md:col-span-2"><label for="gtot-reopen-motivo" class="<?php echo s($gtotLabel); ?>">Motivo</label><input id="gtot-reopen-motivo" name="motivo" required placeholder="Garantía, reclamación del cliente, error de cierre…" class="<?php echo s($gtotInput); ?>"></div>
                        <div><label for="gtot-reopen-estado" class="<?php echo s($gtotLabel); ?>">Vuelve a</label><select id="gtot-reopen-estado" name="status" class="<?php echo s($gtotSelect); ?>"><?php foreach (['listo_entrega', 'control_calidad', 'reparando', 'diagnostico', 'recibido'] as $gtotEst): ?><option value="<?php echo s($gtotEst); ?>"><?php echo s(gt_status_label($gtotSettings, $gtotEst)); ?></option><?php endforeach; ?></select></div>
                        <div><button type="submit" class="<?php echo s($gtotBtn2); ?>">Reabrir</button></div>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Barra de fases -->
    <section data-guia="ot-fases" class="<?php echo s($gtotCard); ?>" aria-label="Fases de la orden">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <?php echo $gtotTitulo('Flujo operativo', 'Fases de la orden'); ?>
            <?php if (!function_exists('gt_perm_tiene') || gt_perm_tiene($pdo, 'gtot_ajustes.ver')): ?><a <?php echo $gtotNav('router.php?view=gtot_ajustes', 'admin.php?view=gtot_ajustes'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Configurar fases</a><?php endif; ?>
        </div>
        <div class="overflow-x-auto pb-1">
            <ol class="flex items-start gap-2 min-w-max">
                <?php foreach ($gtotFaseSlugs as $i => $slug):
                    $f = $gtotFases[$slug];
                    $hecha = $i < $gtotFaseIdx;
                    $actual = $i === $gtotFaseIdx;
                    $reqs = $gtotRequisitos[$slug] ?? [];
                    $bloqueada = !$hecha && !$actual && array_filter($reqs, static fn ($r) => !$r['ok']) !== [];
                ?>
                    <li class="flex items-start gap-2">
                        <div class="w-32 rounded-md border px-3 py-2 <?php echo $actual ? 'border-tertiary/40 bg-tertiary/10 ring-1 ring-tertiary/30' : ($hecha ? 'border-emerald-500/30 bg-emerald-500/5' : 'border-secondary/15 bg-neutral/30'); ?>"
                             title="<?php echo s(implode("\n", array_map(static fn ($r) => ($r['ok'] ? '✓ ' : '✗ ') . $r['texto'], $reqs))); ?>">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[10px] font-bold <?php echo $actual ? 'bg-tertiary text-white' : ($hecha ? 'bg-emerald-600 text-white' : 'bg-secondary/15 text-secondary'); ?>">
                                    <?php if ($hecha): ?><i <?php echo core_icon_attrs('check', 'h-3.5 w-3.5'); ?>></i><?php elseif ($bloqueada): ?><i <?php echo core_icon_attrs('lock', 'h-3 w-3'); ?>></i><?php else: echo $i + 1; endif; ?>
                                </span>
                                <span class="text-xs font-semibold <?php echo $actual ? 'text-tertiary' : 'text-primary'; ?> truncate"><?php echo s((string) $f['label']); ?></span>
                            </div>
                            <p class="mt-1 text-[10px] text-secondary leading-tight"><?php echo s((string) ($f['hint'] ?? '')); ?></p>
                            <?php if ($actual && $gtotPausada): ?><p class="mt-1 label-mono text-[9px] text-amber-700">En pausa</p><?php endif; ?>
                        </div>
                        <?php if ($i < count($gtotFaseSlugs) - 1): ?><span class="mt-4 text-secondary/40" aria-hidden="true">›</span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
        <?php if (!$gtotCerrada && $gtotSiguiente !== '' && ($gtotRequisitos[$gtotSiguiente] ?? []) !== []): ?>
            <div data-guia="ot-requisitos" class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
                <p class="label-mono text-[9px] text-secondary mb-1">Para pasar a <?php echo s(gtot_fase_label($pdo, $gtotSiguiente)); ?></p>
                <ul class="space-y-0.5">
                    <?php foreach ($gtotRequisitos[$gtotSiguiente] as $r): ?>
                        <li class="text-xs <?php echo $r['ok'] ? 'text-emerald-700' : 'text-red-700'; ?>"><?php echo $r['ok'] ? '✓' : '✗'; ?> <?php echo s($r['texto']); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pestañas (una por área) -->
    <nav data-guia="ot-pestanas" class="rounded-lg border border-secondary/10 bg-surface p-2 overflow-x-auto" aria-label="Áreas de la orden">
        <div class="flex min-w-max gap-1">
            <?php foreach ($gtotTabs as $key => $t):
                $on = $key === $gtotTab;
                $badge = match ($key) {
                    'trabajo' => count(array_filter($gtotTareas, static fn ($x) => in_array($x['estado'], ['pendiente', 'en_curso'], true))) + count(array_filter($gtotPiezas, static fn ($x) => $x['material_estado'] === 'pendiente')),
                    'control' => count(array_filter($gtotChecklist, static fn ($x) => $x['estado'] === 'pendiente')),
                    default => 0,
                };
            ?>
                <a data-guia="ot-tab-<?php echo s((string) $key); ?>" <?php echo $gtotNav($gtotBase . '&tab=' . $key, $gtotAdmin . '&tab=' . $key); ?>
                   <?php echo $on ? 'aria-current="page"' : ''; ?>
                   class="inline-flex items-center gap-1.5 rounded-md px-3 py-2 text-xs font-semibold <?php echo $on ? 'bg-tertiary/10 text-tertiary border border-tertiary/30' : 'text-secondary border border-transparent hover:text-primary'; ?>">
                    <i <?php echo core_icon_attrs((string) $t['icon'], 'h-4 w-4'); ?>></i><span><?php echo s((string) $t['label']); ?></span>
                    <?php if ($badge > 0): ?><span class="label-mono text-[9px] rounded-full bg-secondary/15 px-1.5"><?php echo $badge; ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>

<?php foreach ($gtotTabs[$gtotTab]['secciones'] as $gtotSec): ?>
<div id="gtot-sec-<?php echo s($gtotSec); ?>" data-gtot-seccion="<?php echo s($gtotSec); ?>" class="space-y-5 scroll-mt-4">
<?php if ($gtotSec === 'cabecera'): ?>
    <?php echo $gtotFirmaPapelAviso(); ?>
    <?php $gtotResUrlR = s($gtotBase . '&tab=resumen&action=resguardo_enviar'); ?>
    <section class="<?php echo s($gtotCard); ?>" data-gtot-resguardo-resumen="1">
        <?php echo $gtotTitulo('Documento para el cliente', 'Resguardo de entrada ' . $gtotNumero, 'Con los datos del taller, del cliente, del vehículo, el estado de entrada, las condiciones y las firmas.'); ?>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" data-gtdoc-imprimir="resguardo" class="<?php echo s($gtotBtn); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir</button>
            <a href="<?php echo s($gtotBase . '&action=resguardo_pdf'); ?>" target="_blank" rel="noopener" hx-boost="false" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('download', 'h-4 w-4'); ?>></i>Ver / descargar PDF</a>
            <button type="button" data-gtdoc-imprimir="resguardo_firmar" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('pen-line', 'h-4 w-4'); ?>></i>Imprimir para firmar en papel</button>
            <a href="<?php echo s($gtotBase . '&action=resguardo_pdf&firmar=1'); ?>" target="_blank" rel="noopener" hx-boost="false" class="label-mono text-[10px] text-tertiary underline">PDF para firmar</a>
        </div>
        <form method="post" action="<?php echo $gtotResUrlR; ?>" hx-post="<?php echo $gtotResUrlR; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($gtotAdmin . '&tab=resumen'); ?>" hx-disabled-elt="find button[type=submit]" class="flex flex-wrap items-end gap-2">
            <?php echo $gtotHidden; ?>
            <label class="flex-1 min-w-[14rem]"><span class="<?php echo s($gtotLabel); ?>">Enviar por correo a</span><input type="email" name="email" required value="<?php echo s((string) ($gtotOrden['client_email'] ?? '')); ?>" placeholder="correo del cliente" class="<?php echo s($gtotInput); ?>"></label>
            <button type="submit" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('mail', 'h-4 w-4'); ?>></i>Enviar con el PDF</button>
        </form>
    </section>
    <section data-guia="ot-datos" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Cabecera', 'Datos de la orden'); ?>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div><p class="label-mono text-[10px] text-secondary">Número de orden</p><p class="font-bold text-primary"><?php echo s($gtotNumero); ?> · <?php echo s((string) $gtotOrden['public_code']); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Cliente</p><p class="text-sm text-primary"><?php echo s((string) $gtotOrden['client_name']); ?></p></div>
            <?php require_once __DIR__ . '/../lib/tipos_taller.php'; $gtotPresOp = (string) ($gtotOrden['presupuesto_opcion'] ?? '') ?: 'solicita'; $gtotPiezasOp = (string) ($gtotOrden['piezas_sustituidas'] ?? '') ?: 'entregar'; ?>
            <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Firmado en la recepción</p><p class="text-sm text-primary"><?php echo s(gt_recepcion_presupuesto_opciones()[$gtotPresOp] ?? ''); ?><?php echo $gtotPresOp === 'limite' && (float) ($gtotOrden['presupuesto_limite'] ?? 0) > 0 ? ': ' . s(number_format((float) $gtotOrden['presupuesto_limite'], 2, ',', '.')) . ' €' : ''; ?> · <?php echo s(gt_recepcion_piezas_opciones()[$gtotPiezasOp] ?? ''); ?></p></div>
            <?php $gtotAut = []; foreach (array_keys(gt_recepcion_autorizaciones()) as $gtotK) { if ((string) ($gtotOrden[$gtotK] ?? '') !== '') { $gtotAut[] = ((string) $gtotOrden[$gtotK] === 'si' ? 'SÍ · ' : 'NO · ') . gt_recepcion_autorizacion_texto($gtotK, $gtotOrden); } } ?>
            <?php if (is_file(__DIR__ . '/../lib/sustitucion.php')): require_once __DIR__ . '/../lib/sustitucion.php'; $gtotSus = gtsus_de_orden($pdo, $gtotId); ?>
                <?php if ($gtotSus['necesita'] || $gtotSus['cesiones'] !== []): ?>
                    <div class="col-span-2 md:col-span-4 rounded-md border px-3 py-2 flex flex-wrap items-center justify-between gap-2 <?php echo $gtotSus['abierta'] !== null || $gtotSus['cesiones'] !== [] ? 'border-secondary/20 bg-neutral/30' : 'border-amber-500/30 bg-amber-500/10'; ?>" data-gtot-sustitucion="1">
                        <p class="text-sm text-primary"><b>Coche de sustitución:</b>
                            <?php if ($gtotSus['abierta'] !== null): ?>el cliente tiene el <?php echo s((string) $gtotSus['abierta']['plate']); ?> (<?php echo s((string) $gtotSus['abierta']['numero']); ?>).
                            <?php elseif ($gtotSus['cesiones'] !== []): ?>devuelto.
                            <?php else: ?>el cliente lo necesita y aún no se le ha dado.<?php endif; ?></p>
                        <?php if ($gtotSus['abierta'] !== null): ?>
                            <a <?php echo $gtotNav('router.php?view=gtsus_ficha&id=' . (int) $gtotSus['abierta']['id'], 'admin.php?view=gtsus_ficha&id=' . (int) $gtotSus['abierta']['id']); ?> class="label-mono text-[10px] text-tertiary hover:underline">Ver cesión</a>
                        <?php elseif ($gtotSus['cesiones'] === []): ?>
                            <a <?php echo $gtotNav('router.php?view=gtsus_ficha&work_order_id=' . $gtotId . '&client_id=' . (int) $gtotOrden['client_id'], 'admin.php?view=gtsus_ficha&work_order_id=' . $gtotId . '&client_id=' . (int) $gtotOrden['client_id']); ?> class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('key', 'h-4 w-4'); ?>></i>Dar coche de sustitución</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($gtotAut !== []): ?><div class="col-span-2 md:col-span-4"><p class="label-mono text-[10px] text-secondary">Autorizaciones del resguardo</p><ul class="text-xs text-primary space-y-0.5"><?php foreach ($gtotAut as $gtotL): ?><li class="<?php echo str_starts_with($gtotL, 'NO') ? 'text-secondary' : ''; ?>"><?php echo s($gtotL); ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <div><p class="label-mono text-[10px] text-secondary">Vehículo</p><p class="text-sm text-primary"><?php echo s(trim((string) $gtotOrden['plate'] . ' · ' . (string) $gtotOrden['brand'] . ' ' . (string) $gtotOrden['model'] . ' ' . (string) ($gtotOrden['model_year'] ?? ''))); ?></p><?php if (is_file(__DIR__ . '/gtv_ficha.php')): ?><a <?php echo $gtotNav('router.php?view=gtv_ficha&id=' . (int) $gtotOrden['vehicle_id'] . '&tab=historial', 'admin.php?view=gtv_ficha&id=' . (int) $gtotOrden['vehicle_id'] . '&tab=historial'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Ficha e historial del vehículo</a><?php endif; ?></div>
            <div><p class="label-mono text-[10px] text-secondary">VIN</p><p class="text-sm text-primary"><?php echo s((string) (($gtotOrden['vin'] ?? '') !== '' ? $gtotOrden['vin'] : '—')); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Km</p><p class="text-sm text-primary"><?php echo s((string) ($gtotFlujo['km_entrada'] ?? $gtotOrden['mileage'] ?? '—')); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Fecha de entrada</p><p class="text-sm text-primary"><?php echo s(gtot_fecha((string) ($gtotOrden['opened_at'] ?? $gtotOrden['created_at'] ?? ''))); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Prioridad</p><span data-ds-component="badge" data-ds-accent="<?php echo s(gt_priority_accent((string) $gtotOrden['priority'])); ?>" class="inline-flex mt-1 rounded-md border border-secondary/20 bg-neutral px-2 py-1 label-mono text-[9px] text-primary"><?php echo s(gt_priority_label((string) $gtotOrden['priority'])); ?></span></div>
            <div><p class="label-mono text-[10px] text-secondary">Ubicación / plaza</p><p class="text-sm text-primary"><?php echo s((string) (($gtotFlujo['ubicacion'] ?? '') !== '' ? $gtotFlujo['ubicacion'] : 'Sin asignar')); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Estado</p><p class="text-sm text-primary"><?php echo s(gtot_fase_label($pdo, $gtotFase)); ?><?php echo $gtotPausada ? ' · en pausa' : ''; ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Responsable</p><p class="text-sm text-primary"><?php echo s((string) (($gtotOrden['assigned_user_name'] ?? '') !== '' ? $gtotOrden['assigned_user_name'] : 'Sin asignar')); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Entrega prometida</p><p class="text-sm text-primary"><?php echo s(gtot_fecha((string) ($gtotOrden['promised_delivery_at'] ?? ''))); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Presupuesto</p><p class="text-sm text-primary"><?php echo s(gtot_dinero($gtotTotales['total'])); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Tipo de orden</p><p class="text-sm text-primary"><?php echo s(gt_order_type_options()[(string) ($gtotOrden['order_type'] ?? 'reparacion')] ?? ucfirst((string) ($gtotOrden['order_type'] ?? 'reparacion'))); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Tiempo en la etapa</p><p class="text-sm text-primary"><?php echo s(gt_format_elapsed_hours($gtotStageHoras)); ?><?php if ($gtotEstancada): ?> <span data-ds-component="badge" data-ds-accent="danger" class="inline-flex rounded-md border border-red-500/30 bg-red-500/10 px-2 py-0.5 label-mono text-[9px] text-red-700">Sin avance</span><?php endif; ?></p></div>
        </div>
    </section>
    <?php if ($gtotEdit): ?>
    <section data-guia="ot-cabecera-editar" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Cabecera', 'Editar', 'Responsable, prioridad y entrega son los mismos que ven Órdenes activas, el tablero y la app del personal.'); ?>
        <form <?php echo $gtotHx('cabecera', 'cabecera_guardar'); ?> class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <?php echo $gtotHidden; ?>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-resp">Responsable</label>
                <select id="gtot-resp" name="assigned_user_id" class="<?php echo s($gtotSelect); ?>">
                    <option value="">Sin asignar</option>
                    <?php foreach ($gtotUsuarios as $u): ?><option value="<?php echo (int) $u['id']; ?>" <?php echo (int) ($gtotOrden['assigned_user_id'] ?? 0) === (int) $u['id'] ? 'selected' : ''; ?>><?php echo s((string) ($u['name'] ?? 'Usuario')); ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-prio">Prioridad</label>
                <select id="gtot-prio" name="priority" class="<?php echo s($gtotSelect); ?>">
                    <?php foreach ($gtotPrioridades as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo (string) $gtotOrden['priority'] === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-ubic">Ubicación / plaza</label>
                <input id="gtot-ubic" name="ubicacion" value="<?php echo s((string) ($gtotFlujo['ubicacion'] ?? '')); ?>" placeholder="Ej. Elevador 2, Plaza 7" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-km">Km de entrada</label>
                <input id="gtot-km" name="km_entrada" inputmode="numeric" value="<?php echo s((string) ($gtotFlujo['km_entrada'] ?? '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-entrega">Entrega prometida</label>
                <input id="gtot-entrega" type="datetime-local" name="promised_delivery_at" value="<?php echo s((string) (($gtotOrden['promised_delivery_at'] ?? '') !== '' ? str_replace(' ', 'T', substr((string) $gtotOrden['promised_delivery_at'], 0, 16)) : '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div class="md:col-span-3"><label class="<?php echo s($gtotLabel); ?>" for="gtot-notas">Notas internas (de la recepción)</label>
                <textarea id="gtot-notas" name="general_notes" rows="2" class="<?php echo s($gtotArea); ?>"><?php echo s((string) ($gtotOrden['general_notes'] ?? '')); ?></textarea></div>
            <div class="flex items-end"><button type="submit" class="<?php echo s($gtotBtn); ?>">Guardar cabecera</button></div>
        </form>
    </section>
    <?php endif; ?>

<?php elseif ($gtotSec === 'solicitud'): ?>
    <section data-guia="ot-solicitud" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Solicitud', 'Lo que pide el cliente', 'El motivo es el mismo que se registró en Recepción.'); ?>
        <form <?php echo $gtotHx('solicitud', 'solicitud_guardar'); ?> class="space-y-4">
            <?php echo $gtotHidden; ?>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-motivo">Motivo del cliente</label>
                <textarea id="gtot-motivo" name="breakdown_reason" rows="3" required <?php echo $gtotEdit ? '' : 'disabled'; ?> class="<?php echo s($gtotArea); ?>"><?php echo s((string) ($gtotOrden['breakdown_reason'] ?? '')); ?></textarea></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-sintomas">Síntomas</label>
                <textarea id="gtot-sintomas" name="sintomas" rows="3" <?php echo $gtotEdit ? '' : 'disabled'; ?> placeholder="Cuándo ocurre, ruidos, testigos, condiciones…" class="<?php echo s($gtotArea); ?>"><?php echo s((string) ($gtotFlujo['sintomas'] ?? '')); ?></textarea></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-trabajos">Trabajos solicitados</label>
                <textarea id="gtot-trabajos" name="trabajos_solicitados" rows="3" <?php echo $gtotEdit ? '' : 'disabled'; ?> placeholder="Uno por línea" class="<?php echo s($gtotArea); ?>"><?php echo s((string) ($gtotFlujo['trabajos_solicitados'] ?? '')); ?></textarea></div>
            <?php if ($gtotEdit): ?><button type="submit" class="<?php echo s($gtotBtn); ?>">Guardar solicitud</button><?php endif; ?>
        </form>
    </section>
    <?php $gtotIncrustar('operativa'); ?>

<?php elseif ($gtotSec === 'tareas'):
    $prevTot = array_sum(array_map(static fn ($t) => (int) ($t['minutos_previstos'] ?? 0), $gtotTareas));
    $realTot = array_sum(array_map(static fn ($t) => (int) ($t['real_min'] ?? 0), $gtotTareas));
    $estadosTarea = gtot_tarea_estados();
?>
    <section data-guia="ot-tareas" class="<?php echo s($gtotCard); ?>">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <?php echo $gtotTitulo('Tareas', 'Operaciones de la orden', 'Una tarea hecha con tiempo real puede imputarse a la mano de obra del presupuesto.'); ?>
            <p class="label-mono text-[10px] text-secondary">Previsto <?php echo s(number_format($prevTot / 60, 1, ',', '.')); ?> h · Real <?php echo $realTot > 0 ? s(number_format($realTot / 60, 1, ',', '.')) . ' h' : '—'; ?></p>
        </div>
        <?php if ($gtotTareas === []): ?>
            <p class="text-xs text-secondary">Sin tareas todavía.</p>
        <?php else: ?>
            <ul class="divide-y divide-secondary/10 rounded-md border border-secondary/10">
                <?php foreach ($gtotTareas as $t): $tid = (int) $t['id']; ?>
                    <li class="p-3 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-primary <?php echo $t['estado'] === 'cancelada' ? 'line-through opacity-60' : ''; ?>"><?php echo s((string) $t['operacion']); ?></p>
                                <p class="label-mono text-[9px] text-secondary">
                                    <?php echo s((string) (($t['responsable_nombre'] ?? '') !== '' ? $t['responsable_nombre'] : 'Sin responsable')); ?>
                                    · previsto <?php echo s(gtot_minutos_texto(isset($t['minutos_previstos']) ? (int) $t['minutos_previstos'] : null)); ?> · <span data-testid="gtot-tarea-real-<?php echo $tid; ?>">real <?php echo s(gtot_minutos_texto($t['real_min'] ?? null)); ?><?php echo !empty($t['real_en_marcha']) ? ' (en marcha)' : ''; ?></span>
                                    <?php echo (int) ($t['labor_entry_id'] ?? 0) > 0 ? ' · imputada' : ''; ?>
                                </p>
                                <?php if (trim((string) ($t['observaciones'] ?? '')) !== ''): ?><p class="text-xs text-secondary mt-1"><?php echo s((string) $t['observaciones']); ?></p><?php endif; ?>
                            </div>
                            <?php if ($gtotEdit): ?>
                                <div class="flex items-center gap-2">
                                    <form <?php echo $gtotHx('tareas', 'tarea_estado'); ?> hx-trigger="change">
                                        <?php echo $gtotHidden; ?><input type="hidden" name="tarea_id" value="<?php echo $tid; ?>">
                                        <select name="estado" aria-label="Estado de la tarea" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                                            <?php foreach ($estadosTarea as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo $t['estado'] === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
                                        </select>
                                    </form>
                                    <form <?php echo $gtotHx('tareas', 'tarea_eliminar'); ?> hx-confirm="¿Eliminar esta tarea?">
                                        <?php echo $gtotHidden; ?><input type="hidden" name="tarea_id" value="<?php echo $tid; ?>">
                                        <button type="submit" class="text-secondary hover:text-red-600" aria-label="Eliminar tarea"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span class="label-mono text-[9px] text-secondary"><?php echo s($estadosTarea[$t['estado']] ?? $t['estado']); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($gtotEdit): ?>
                            <details data-guia="ot-tarea-editar" class="rounded-md bg-neutral/30 px-3 py-2">
                                <summary class="cursor-pointer label-mono text-[10px] text-tertiary">Editar tarea</summary>
                                <form <?php echo $gtotHx('tareas', 'tarea_guardar'); ?> class="mt-3 grid grid-cols-1 md:grid-cols-6 gap-3">
                                    <?php echo $gtotHidden; ?><input type="hidden" name="tarea_id" value="<?php echo $tid; ?>">
                                    <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>">Operación</label><input name="operacion" required value="<?php echo s((string) $t['operacion']); ?>" class="<?php echo s($gtotInput); ?>"></div>
                                    <div><label class="<?php echo s($gtotLabel); ?>">Responsable</label><select name="responsable_user_id" class="<?php echo s($gtotSelect); ?>"><option value="">—</option><?php foreach ($gtotUsuarios as $u): ?><option value="<?php echo (int) $u['id']; ?>" <?php echo (int) ($t['responsable_user_id'] ?? 0) === (int) $u['id'] ? 'selected' : ''; ?>><?php echo s((string) $u['name']); ?></option><?php endforeach; ?></select></div>
                                    <div><label class="<?php echo s($gtotLabel); ?>">Estado</label><select name="estado" class="<?php echo s($gtotSelect); ?>"><?php foreach ($estadosTarea as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo $t['estado'] === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?></select></div>
                                    <div><label class="<?php echo s($gtotLabel); ?>">Previsto (min)</label><input name="minutos_previstos" inputmode="numeric" value="<?php echo s((string) ($t['minutos_previstos'] ?? '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
                                    <div><label class="<?php echo s($gtotLabel); ?>">Real (min)</label><input name="minutos_reales" inputmode="numeric" value="<?php echo s((string) ($t['minutos_reales'] ?? '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
                                    <div class="md:col-span-4"><label class="<?php echo s($gtotLabel); ?>">Observaciones</label><input name="observaciones" value="<?php echo s((string) ($t['observaciones'] ?? '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
                                    <div class="md:col-span-2 flex items-end gap-3">
                                        <?php if ((int) ($t['labor_entry_id'] ?? 0) === 0): ?><label class="inline-flex items-center gap-2 text-xs text-secondary"><input type="checkbox" name="imputar" value="1"> Imputar a mano de obra</label><?php endif; ?>
                                        <button type="submit" class="<?php echo s($gtotBtn); ?>">Guardar</button>
                                    </div>
                                </form>
                            </details>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php if ($gtotEdit): ?>
    <section data-guia="ot-tarea-nueva" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Tareas', 'Nueva tarea'); ?>
        <form <?php echo $gtotHx('tareas', 'tarea_guardar'); ?> class="grid grid-cols-1 md:grid-cols-6 gap-3">
            <?php echo $gtotHidden; ?>
            <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>" for="gtot-t-op">Operación</label><input id="gtot-t-op" name="operacion" required placeholder="Ej. Sustituir pastillas delanteras" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-t-resp">Responsable</label><select id="gtot-t-resp" name="responsable_user_id" class="<?php echo s($gtotSelect); ?>"><option value="">—</option><?php foreach ($gtotUsuarios as $u): ?><option value="<?php echo (int) $u['id']; ?>" <?php echo (int) ($gtotOrden['assigned_user_id'] ?? 0) === (int) $u['id'] ? 'selected' : ''; ?>><?php echo s((string) $u['name']); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-t-est">Estado</label><select id="gtot-t-est" name="estado" class="<?php echo s($gtotSelect); ?>"><?php foreach ($estadosTarea as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-t-prev">Previsto (min)</label><input id="gtot-t-prev" name="minutos_previstos" inputmode="numeric" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-t-real">Real (min)</label><input id="gtot-t-real" name="minutos_reales" inputmode="numeric" class="<?php echo s($gtotInput); ?>"></div>
            <div class="md:col-span-4"><label class="<?php echo s($gtotLabel); ?>" for="gtot-t-obs">Observaciones</label><input id="gtot-t-obs" name="observaciones" class="<?php echo s($gtotInput); ?>"></div>
            <div class="md:col-span-2 flex items-end gap-3"><label class="inline-flex items-center gap-2 text-xs text-secondary"><input type="checkbox" name="imputar" value="1"> Imputar a mano de obra</label><button type="submit" class="<?php echo s($gtotBtn); ?>">Añadir tarea</button></div>
        </form>
    </section>
    <?php endif; ?>

<?php elseif ($gtotSec === 'diagnosis'):
    $campos = ['diag_codigos' => 'Códigos de avería', 'diag_parametros' => 'Parámetros', 'diag_pruebas' => 'Pruebas realizadas', 'diag_mediciones' => 'Mediciones', 'diag_hipotesis' => 'Hipótesis', 'diag_causa' => 'Causa confirmada'];
?>
    <section data-guia="ot-diag-registro" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Diagnosis', 'Registro técnico'); ?>
        <form <?php echo $gtotHx('diagnosis', 'diagnosis_guardar'); ?> class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <?php echo $gtotHidden; ?>
            <?php foreach ($campos as $k => $l): ?>
                <div class="<?php echo $k === 'diag_causa' ? 'md:col-span-2' : ''; ?>"><label class="<?php echo s($gtotLabel); ?>" for="gtot-<?php echo s(str_replace('_', '-', $k)); ?>"><?php echo s($l); ?></label>
                    <textarea id="gtot-<?php echo s(str_replace('_', '-', $k)); ?>" name="<?php echo s($k); ?>" rows="3" <?php echo $gtotEdit ? '' : 'disabled'; ?> class="<?php echo s($gtotArea); ?>"><?php echo s((string) ($gtotFlujo[$k] ?? '')); ?></textarea></div>
            <?php endforeach; ?>
            <?php if ($gtotEdit): ?><div class="md:col-span-2"><button type="submit" class="<?php echo s($gtotBtn); ?>">Guardar diagnosis</button></div><?php endif; ?>
        </form>
    </section>
    <?php $gtotIncrustar('diagnostico'); ?>
    <?php $gtotAreaDocs = 'diagnosis'; include __DIR__ . '/partials/gtot_docs_area.php'; ?>

<?php elseif ($gtotSec === 'presupuesto'):
    $versiones = gtot_presupuesto_versiones($pdo, $gtotId);
    $estimacion = gtot_estimacion_taller($pdo, $gtotId);
    $estadosEst = array_map(static fn ($e) => $e[0], gtdoc_estados_presupuesto());
    $estVisible = gtdoc_estado_presupuesto($estimacion);
    $docAj = gtdoc_ajustes($pdo);
    $portalUrl = function_exists('app_public_url') ? app_public_url('gestion-taller-presupuesto', ['code' => (string) $gtotOrden['public_code']]) : '';
?>
    <section data-guia="ot-pres-resumen" class="<?php echo s($gtotCard); ?>">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <?php echo $gtotTitulo('Presupuesto', 'Resumen', 'Mano de obra y piezas vienen de sus pestañas; aquí se añaden servicios externos y descuentos.'); ?>
            <div class="flex gap-3">
                <a <?php echo $gtotNav($gtotBase . '&tab=mano_obra', $gtotAdmin . '&tab=mano_obra'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Mano de obra</a>
                <a <?php echo $gtotNav($gtotBase . '&tab=materiales', $gtotAdmin . '&tab=materiales'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Piezas</a>
            </div>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <?php foreach (['mano_obra' => 'Mano de obra', 'piezas' => 'Piezas', 'externos' => 'Servicios externos', 'descuentos' => 'Descuentos'] as $k => $l): ?>
                <div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2"><p class="label-mono text-[9px] text-secondary"><?php echo s($l); ?></p><p class="text-sm font-semibold text-primary"><?php echo $k === 'descuentos' && $gtotTotales[$k] > 0 ? '−' : ''; ?><?php echo s(gtot_dinero((float) $gtotTotales[$k])); ?></p></div>
            <?php endforeach; ?>
        </div>
        <div class="flex flex-wrap items-end justify-between gap-3 border-t border-secondary/10 pt-3">
            <div class="text-sm text-primary space-y-0.5">
                <p>Base imponible: <strong><?php echo s(gtot_dinero($gtotTotales['base'])); ?></strong></p>
                <p>Impuestos (<?php echo s(rtrim(rtrim(number_format((float) $gtotTotales['iva_pct'], 2, ',', ''), '0'), ',')); ?> %): <strong><?php echo s(gtot_dinero($gtotTotales['iva'])); ?></strong></p>
                <p class="text-base">Total: <strong><?php echo s(gtot_dinero($gtotTotales['total'])); ?></strong></p>
            </div>
            <?php if ($gtotEdit && $gtotPrecios): ?>
                <form <?php echo $gtotHx('presupuesto', 'presupuesto_iva'); ?> class="flex items-end gap-2">
                    <?php echo $gtotHidden; ?>
                    <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-iva">Impuesto %</label><input id="gtot-iva" name="iva_pct" value="<?php echo s((string) (float) $gtotTotales['iva_pct']); ?>" class="<?php echo s($gtotInput); ?> w-24"></div>
                    <button type="submit" class="<?php echo s($gtotBtn2); ?>">Aplicar</button>
                </form>
            <?php endif; ?>
        </div>
        <?php if ($estimacion !== null):
            $difiere = abs((float) $estimacion['total_amount'] - $gtotTotales['total']) >= 0.01;
        ?>
            <div class="rounded-md border px-3 py-2 <?php echo $difiere ? 'border-amber-500/30 bg-amber-500/10' : 'border-secondary/10 bg-neutral/30'; ?>">
                <p class="text-xs <?php echo $difiere ? 'text-amber-700' : 'text-secondary'; ?>">
                    Presupuesto del cliente (ficha, portal y CRM): <strong><?php echo s(gtot_dinero((float) $estimacion['total_amount'])); ?></strong> · <?php echo s($estadosEst[$estVisible] ?? $estVisible); ?><?php echo (string) ($estimacion['approved_at'] ?? '') !== '' && in_array((string) $estimacion['status'], ['approved', 'partial'], true) ? ' el ' . s(gtot_fecha((string) $estimacion['approved_at'])) : ''; ?>
                    <?php if ($difiere): ?> · El cálculo actual es <?php echo s(gtot_dinero($gtotTotales['total'])); ?><?php echo (string) $estimacion['status'] === 'approved' ? ': el cliente aprobó otro importe, registra una nueva autorización.' : '.'; ?><?php endif; ?>
                </p>
                <?php if ($difiere && (string) $estimacion['status'] !== 'approved' && $gtotEdit): ?>
                    <form <?php echo $gtotHx('presupuesto', 'presupuesto_sincronizar'); ?> class="mt-2"><?php echo $gtotHidden; ?><button type="submit" class="<?php echo s($gtotBtn2); ?>">Actualizar presupuesto del cliente</button></form>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2 flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs text-secondary">Aún no hay presupuesto para el cliente. Al crearlo queda disponible en el portal de aprobación y en el CRM con este importe.</p>
                <?php if ($gtotEdit && $gtotPrecios): ?><form <?php echo $gtotHx('presupuesto', 'presupuesto_sincronizar'); ?>><?php echo $gtotHidden; ?><button type="submit" class="<?php echo s($gtotBtn); ?>">Crear presupuesto del cliente</button></form><?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
    <section data-guia="ot-pres-envio" class="<?php echo s($gtotCard); ?>">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <?php echo $gtotTitulo('Presupuesto', 'Envío y respuesta del cliente', 'Se envía con fecha de validez y las condiciones de Config Taller › Documentos. El cliente lo aprueba (entero o en parte), lo rechaza o pide aclaración en el portal.'); ?>
            <button type="button" data-gtdoc-imprimir="presupuesto" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir / PDF</button>
        </div>
        <?php if ($estimacion !== null): ?>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                <div><p class="label-mono text-[9px] text-secondary">Estado</p><p class="font-semibold <?php echo in_array($estVisible, ['expired', 'rejected'], true) ? 'text-red-700' : (in_array($estVisible, ['clarification', 'partial'], true) ? 'text-amber-700' : 'text-primary'); ?>"><?php echo s($estadosEst[$estVisible] ?? $estVisible); ?></p></div>
                <div><p class="label-mono text-[9px] text-secondary">Enviado</p><p class="text-primary"><?php echo s(gtot_fecha((string) ($estimacion['sent_at'] ?? ''))); ?></p></div>
                <div><p class="label-mono text-[9px] text-secondary">Visto por el cliente</p><p class="text-primary"><?php echo s(gtot_fecha((string) ($estimacion['viewed_at'] ?? ''))); ?></p></div>
                <div><p class="label-mono text-[9px] text-secondary">Válido hasta</p><p class="text-primary"><?php echo s(($estimacion['valid_until'] ?? '') !== '' && $estimacion['valid_until'] !== null ? date('d/m/Y', strtotime((string) $estimacion['valid_until'])) : '—'); ?></p></div>
            </div>
            <?php if (trim((string) ($estimacion['client_request'] ?? '')) !== ''): ?><div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-800"><strong>El cliente pregunta:</strong> <?php echo s((string) $estimacion['client_request']); ?></div><?php endif; ?>
            <?php if (trim((string) ($estimacion['approval_note'] ?? '')) !== '' && in_array((string) $estimacion['status'], ['approved', 'partial', 'rejected'], true)): ?><p class="text-sm text-primary"><span class="text-secondary">Comentario del cliente:</span> <?php echo s((string) $estimacion['approval_note']); ?></p><?php endif; ?>
            <?php if (trim((string) ($estimacion['client_signature'] ?? '')) !== ''): ?><img src="<?php echo s((string) $estimacion['client_signature']); ?>" alt="Firma de aceptación del cliente" class="h-20 rounded-md border border-secondary/15 bg-white"><?php endif; ?>
        <?php endif; ?>
        <?php if ($gtotEdit && $gtotPrecios): ?>
            <form method="post" action="<?php echo s($gtotBase . '&tab=presupuesto&action=presupuesto_enviar'); ?>" hx-post="<?php echo s($gtotBase . '&tab=presupuesto&action=presupuesto_enviar'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($gtotAdmin . '&tab=presupuesto'); ?>" class="flex flex-wrap items-end gap-3 border-t border-secondary/10 pt-3" <?php echo $estimacion !== null && in_array((string) $estimacion['status'], ['approved', 'partial'], true) ? 'hx-confirm="El cliente ya respondió. ¿Reenviar el presupuesto para que lo apruebe de nuevo?"' : ''; ?>>
                <?php echo $gtotHidden; ?>
                <?php if ($estimacion !== null && in_array((string) $estimacion['status'], ['approved', 'partial'], true)): ?><input type="hidden" name="reenviar" value="1"><?php endif; ?>
                <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-p-val">Validez (días hábiles, mín. 12)</label><input id="gtot-p-val" name="validez_dias" type="number" min="12" max="250" inputmode="numeric" value="<?php echo (int) $docAj['validez_dias']; ?>" class="<?php echo s($gtotInput); ?> w-24"></div>
                <label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="avisar" value="1" checked> Avisar al cliente con el enlace</label>
                <button type="submit" class="<?php echo s($gtotBtn); ?>"><i <?php echo core_icon_attrs('mail', 'h-4 w-4'); ?>></i><?php echo $estimacion !== null && (string) ($estimacion['sent_at'] ?? '') !== '' ? 'Reenviar al cliente' : 'Enviar al cliente'; ?></button>
                <?php if ($portalUrl !== ''): ?><span class="text-xs text-secondary">Enlace del portal: <a href="<?php echo s($portalUrl); ?>" target="_blank" rel="noopener" class="text-tertiary hover:underline break-all"><?php echo s($portalUrl); ?></a></span><?php endif; ?>
            </form>
        <?php endif; ?>
    </section>
    <section data-guia="ot-pres-desglose" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Presupuesto', 'Desglose'); ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left"><th class="py-1 pr-3">Tipo</th><th class="py-1 pr-3">Concepto</th><th class="py-1 pr-3 text-right">Cantidad</th><th class="py-1 pr-3 text-right">Importe</th><th></th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($gtotManoObra as $l): ?>
                        <tr class="<?php echo (int) ($l['is_public'] ?? 1) !== 1 ? 'opacity-50' : ''; ?>" title="<?php echo (int) ($l['is_public'] ?? 1) !== 1 ? 'Línea interna: no se cobra' : ''; ?>"><td class="py-1.5 pr-3 label-mono text-[9px] text-secondary">Mano de obra</td><td class="py-1.5 pr-3 text-primary"><?php echo s((string) $l['concept']); ?></td><td class="py-1.5 pr-3 text-right"><?php echo (int) $l['minutes']; ?> min</td><td class="py-1.5 pr-3 text-right"><?php echo s(gtot_dinero(((float) $l['minutes'] / 60) * (float) $l['hourly_rate'] * (1 - (float) ($l['descuento_pct'] ?? 0) / 100))); ?><?php echo (float) ($l['descuento_pct'] ?? 0) > 0 ? ' <span class="text-xs text-secondary">(−' . s(rtrim(rtrim(number_format((float) $l['descuento_pct'], 2, ',', ''), '0'), ',')) . ' %)</span>' : ''; ?></td><td></td></tr>
                    <?php endforeach; ?>
                    <?php foreach ($gtotPiezas as $p): ?>
                        <tr class="<?php echo $p['supply_status'] === 'cancelled' || (int) ($p['is_public'] ?? 1) !== 1 ? 'opacity-50 line-through' : ''; ?>" title="<?php echo $p['supply_status'] === 'cancelled' ? 'Pieza cancelada/devuelta: no se cobra' : ((int) ($p['is_public'] ?? 1) !== 1 ? 'Pieza interna: no se cobra' : ''); ?>"><td class="py-1.5 pr-3 label-mono text-[9px] text-secondary">Pieza</td><td class="py-1.5 pr-3 text-primary"><?php echo s((string) $p['part_name']); ?></td><td class="py-1.5 pr-3 text-right"><?php echo s(rtrim(rtrim(number_format((float) $p['quantity'], 2, ',', ''), '0'), ',')); ?></td><td class="py-1.5 pr-3 text-right"><?php echo s(gtot_dinero((float) $p['quantity'] * (float) $p['unit_price'] * (1 - (float) ($p['descuento_pct'] ?? 0) / 100))); ?><?php echo (float) ($p['descuento_pct'] ?? 0) > 0 ? ' <span class="text-xs text-secondary">(−' . s(rtrim(rtrim(number_format((float) $p['descuento_pct'], 2, ',', ''), '0'), ',')) . ' %)</span>' : ''; ?></td><td></td></tr>
                    <?php endforeach; ?>
                    <?php foreach ($gtotLineas as $l): ?>
                        <tr><td class="py-1.5 pr-3 label-mono text-[9px] text-secondary"><?php echo $l['tipo'] === 'descuento' ? 'Descuento' : 'Servicio externo'; ?></td><td class="py-1.5 pr-3 text-primary"><?php echo s((string) $l['concepto']); ?><?php echo trim((string) ($l['proveedor'] ?? '')) !== '' ? ' <span class="text-secondary text-xs">· ' . s((string) $l['proveedor']) . '</span>' : ''; ?></td><td></td><td class="py-1.5 pr-3 text-right"><?php echo $l['tipo'] === 'descuento' ? '−' : ''; ?><?php echo s(gtot_dinero((float) $l['importe'])); ?></td>
                            <td class="py-1.5 text-right"><?php if ($gtotEdit && $gtotPrecios): ?><form <?php echo $gtotHx('presupuesto', 'presupuesto_linea_eliminar'); ?> hx-confirm="¿Eliminar esta línea?"><?php echo $gtotHidden; ?><input type="hidden" name="linea_id" value="<?php echo (int) $l['id']; ?>"><button type="submit" class="text-secondary hover:text-red-600" aria-label="Eliminar línea"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button></form><?php endif; ?></td></tr>
                    <?php endforeach; ?>
                    <?php if ($gtotManoObra === [] && $gtotPiezas === [] && $gtotLineas === []): ?><tr><td colspan="5" class="py-2 text-xs text-secondary">Presupuesto vacío.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($gtotEdit && !$gtotPrecios): ?><p class="text-xs text-secondary border-t border-secondary/10 pt-3">Servicios externos, descuentos e impuestos los gestiona quien tiene el permiso «Cambiar precios».</p><?php endif; ?>
        <?php if ($gtotEdit && $gtotPrecios): ?>
            <form <?php echo $gtotHx('presupuesto', 'presupuesto_linea_guardar'); ?> class="grid grid-cols-1 md:grid-cols-5 gap-3 border-t border-secondary/10 pt-3">
                <?php echo $gtotHidden; ?>
                <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-l-tipo">Tipo</label><select id="gtot-l-tipo" name="tipo" class="<?php echo s($gtotSelect); ?>"><option value="externo">Servicio externo</option><option value="descuento">Descuento</option></select></div>
                <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>" for="gtot-l-con">Concepto</label><input id="gtot-l-con" name="concepto" required class="<?php echo s($gtotInput); ?>"></div>
                <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-l-prov">Proveedor</label><input id="gtot-l-prov" name="proveedor" class="<?php echo s($gtotInput); ?>"></div>
                <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-l-imp">Importe (sin impuestos)</label><input id="gtot-l-imp" name="importe" required inputmode="decimal" class="<?php echo s($gtotInput); ?>"></div>
                <div class="md:col-span-5"><button type="submit" class="<?php echo s($gtotBtn2); ?>">Añadir línea</button></div>
            </form>
        <?php endif; ?>
    </section>
    <section data-guia="ot-pres-versiones" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Presupuesto', 'Versiones', 'Guarda una foto del presupuesto antes de enviarlo o cuando cambie.'); ?>
        <?php if ($gtotEdit): ?>
            <form <?php echo $gtotHx('presupuesto', 'presupuesto_version'); ?> class="flex flex-wrap items-end gap-3">
                <?php echo $gtotHidden; ?>
                <div class="grow"><label class="<?php echo s($gtotLabel); ?>" for="gtot-v-nota">Nota de la versión</label><input id="gtot-v-nota" name="nota" placeholder="Ej. Enviada por WhatsApp" class="<?php echo s($gtotInput); ?>"></div>
                <button type="submit" class="<?php echo s($gtotBtn); ?>">Guardar versión</button>
            </form>
        <?php endif; ?>
        <?php if ($versiones === []): ?><p class="text-xs text-secondary">Sin versiones guardadas.</p><?php else: ?>
            <ul class="divide-y divide-secondary/10">
                <?php foreach ($versiones as $v): $snap = json_decode((string) $v['snapshot_json'], true) ?: []; ?>
                    <li class="py-2">
                        <details>
                            <summary class="cursor-pointer text-sm text-primary"><strong>v<?php echo (int) $v['version']; ?></strong> · <?php echo s(gtot_dinero((float) $v['total'])); ?> · <span class="text-secondary text-xs"><?php echo s(gtot_fecha((string) $v['created_at'])); ?> · <?php echo s((string) ($v['user_nombre'] ?? '')); ?><?php echo trim((string) ($v['nota'] ?? '')) !== '' ? ' · ' . s((string) $v['nota']) : ''; ?></span></summary>
                            <div class="mt-2 grid grid-cols-2 md:grid-cols-4 gap-2 text-xs text-secondary">
                                <?php foreach (['mano_obra' => 'Mano de obra', 'piezas' => 'Piezas', 'externos' => 'Externos', 'descuentos' => 'Descuentos', 'base' => 'Base', 'iva' => 'Impuestos'] as $k => $l): ?>
                                    <span><?php echo s($l); ?>: <?php echo s(gtot_dinero((float) ($snap['totales'][$k] ?? 0))); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php $gtotAreaDocs = 'presupuesto'; include __DIR__ . '/partials/gtot_docs_area.php'; ?>

<?php elseif ($gtotSec === 'autorizacion'):
    $autorizaciones = gtot_autorizaciones($pdo, $gtotId);
    $resultados = gtot_autorizacion_resultados();
?>
    <section data-guia="ot-aut-situacion" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Autorización', 'Situación actual'); ?>
        <div class="rounded-md border px-4 py-3 <?php echo $gtotAutorizacion['ok'] ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-amber-500/30 bg-amber-500/10'; ?>">
            <p class="text-sm font-semibold <?php echo $gtotAutorizacion['ok'] ? 'text-emerald-700' : 'text-amber-700'; ?>"><?php echo $gtotAutorizacion['ok'] ? 'Autorizada' : 'Sin autorizar'; ?> · <?php echo s($gtotAutorizacion['motivo']); ?></p>
            <p class="text-xs text-secondary mt-1">Sin autorización no se puede pasar a las fases que la exigen (configurable en Ajustes del flujo), salvo trabajos preautorizados.</p>
        </div>
        <?php if ($gtotEdit): ?>
            <form <?php echo $gtotHx('autorizacion', 'preautorizar'); ?> class="flex flex-wrap items-end gap-3">
                <?php echo $gtotHidden; ?>
                <input type="hidden" name="preautorizado" value="0">
                <label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="preautorizado" value="1" <?php echo (int) ($gtotFlujo['preautorizado'] ?? 0) === 1 ? 'checked' : ''; ?>> Trabajos expresamente preautorizados</label>
                <div class="grow"><label class="<?php echo s($gtotLabel); ?>" for="gtot-preaut">Qué trabajos y quién los autoriza</label><input id="gtot-preaut" name="preautorizado_nota" value="<?php echo s((string) ($gtotFlujo['preautorizado_nota'] ?? '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
                <button type="submit" class="<?php echo s($gtotBtn2); ?>">Guardar</button>
            </form>
        <?php endif; ?>
    </section>
    <?php if ($gtotEdit): ?>
    <section data-guia="ot-aut-registrar" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Autorización', 'Registrar respuesta del cliente', 'Queda con fecha, canal, usuario y evidencia. Aprobar o rechazar actualiza también el presupuesto del portal.'); ?>
        <form <?php echo $gtotHx('autorizacion', 'autorizacion_guardar', true); ?> class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <?php echo $gtotHidden; ?>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-a-res">Resultado</label><select id="gtot-a-res" name="resultado" required class="<?php echo s($gtotSelect); ?>"><?php foreach ($resultados as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-a-canal">Canal</label><select id="gtot-a-canal" name="canal" required class="<?php echo s($gtotSelect); ?>"><?php foreach ($gtotCanales as $k => $l): if ($k === 'aviso') { continue; } ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-a-fecha">Fecha</label><input id="gtot-a-fecha" type="datetime-local" name="fecha" value="<?php echo s(date('Y-m-d\TH:i')); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-a-imp">Importe autorizado</label><input id="gtot-a-imp" name="importe" inputmode="decimal" value="<?php echo s(number_format($gtotTotales['total'], 2, ',', '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>" for="gtot-a-alc">Alcance (obligatorio si es parcial)</label><textarea id="gtot-a-alc" name="alcance" rows="2" class="<?php echo s($gtotArea); ?>"></textarea></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>" for="gtot-a-notas">Notas</label><textarea id="gtot-a-notas" name="notas" rows="2" class="<?php echo s($gtotArea); ?>"></textarea></div>
            <div class="md:col-span-3"><label class="<?php echo s($gtotLabel); ?>" for="gtot-a-ev">Evidencia (captura, audio, PDF firmado…)</label><input id="gtot-a-ev" type="file" name="evidencia" class="<?php echo s($gtotInput); ?>"></div>
            <div class="flex items-end"><button type="submit" class="<?php echo s($gtotBtn); ?>">Registrar</button></div>
        </form>
    </section>
    <?php endif; ?>
    <section data-guia="ot-aut-registro" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Autorización', 'Registro'); ?>
        <?php if ($autorizaciones === []): ?><p class="text-xs text-secondary">Sin respuestas registradas.</p><?php else: ?>
            <ol class="relative border-l border-secondary/20 ml-2 space-y-4">
                <?php foreach ($autorizaciones as $a): ?>
                    <li class="ml-4">
                        <span class="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full <?php echo $a['resultado'] === 'rechazado' ? 'bg-red-500' : ($a['resultado'] === 'parcial' ? 'bg-amber-500' : 'bg-emerald-600'); ?>"></span>
                        <p class="text-sm font-semibold text-primary"><?php echo s($resultados[$a['resultado']] ?? $a['resultado']); ?> · <?php echo s($gtotCanales[$a['canal']] ?? $a['canal']); ?><?php echo $a['importe'] !== null ? ' · ' . s(gtot_dinero((float) $a['importe'])) : ''; ?></p>
                        <?php if (trim((string) ($a['alcance'] ?? '')) !== ''): ?><p class="text-xs text-primary">Alcance: <?php echo s((string) $a['alcance']); ?></p><?php endif; ?>
                        <?php if (trim((string) ($a['notas'] ?? '')) !== ''): ?><p class="text-xs text-secondary"><?php echo s((string) $a['notas']); ?></p><?php endif; ?>
                        <?php if (($a['documento_ruta'] ?? '') !== null && (string) ($a['documento_ruta'] ?? '') !== ''): ?><a href="<?php echo s(app_path((string) $a['documento_ruta'])); ?>" target="_blank" rel="noopener" class="text-xs text-tertiary hover:underline">Evidencia: <?php echo s((string) $a['documento_nombre']); ?></a><?php endif; ?>
                        <p class="label-mono text-[9px] text-secondary"><?php echo s(gtot_fecha((string) $a['fecha'])); ?> · <?php echo s((string) ($a['user_nombre'] ?? 'Sistema')); ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

<?php elseif ($gtotSec === 'mano_obra'): ?>
    <?php $gtotIncrustar('labor'); ?>

<?php elseif ($gtotSec === 'materiales'):
    // Un solo estado por pieza: el de aprovisionamiento (el mismo de Pedidos de piezas, Compras y la app).
    $supply = gt_part_supply_status_options();
    $supply['cancelled'] = 'No se usa (devuelta)';
    $cuentaMat = array_fill_keys(array_keys($supply), 0);
    foreach ($gtotPiezas as $p) {
        $cuentaMat[(string) $p['supply_status']] = ($cuentaMat[(string) $p['supply_status']] ?? 0) + 1;
    }
    // Pedido de compra (PROV-…) de cada pieza, enlazado a Compras.
    $gtotPedidosCompra = [];
    if (is_file(__DIR__ . '/../lib/compras.php')) {
        require_once __DIR__ . '/../lib/compras.php';
        if (function_exists('gtcmp_pedidos_de_piezas')) {
            $gtotPedidosCompra = gtcmp_pedidos_de_piezas($pdo, array_column($gtotPiezas, 'id'));
        }
    }
?>
    <?php $gtotIncrustar('piezas'); ?>
    <section data-guia="ot-piezas-seguimiento" class="<?php echo s($gtotCard); ?>">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <?php echo $gtotTitulo('Piezas', 'Seguimiento de las piezas', 'Un solo estado por pieza, el mismo que ven Pedidos de piezas, Compras y la app. «Montada» descuenta del almacén; si la pieza está en un pedido de compra, su estado lo lleva Compras.'); ?>
            <div class="flex gap-3">
                <a data-guia="ot-piezas-pedidos" <?php echo $gtotNav('router.php?view=gt_pedidos', 'admin.php?view=gt_pedidos'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Pedidos de piezas</a>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php foreach ($supply as $k => $l): if ((int) $cuentaMat[$k] === 0) { continue; } ?><span class="rounded-md border border-secondary/15 bg-neutral/30 px-2 py-1 label-mono text-[9px] <?php echo in_array($k, ['to_order', 'ordered'], true) ? 'text-red-700' : 'text-secondary'; ?>"><?php echo s($l); ?>: <?php echo (int) $cuentaMat[$k]; ?></span><?php endforeach; ?>
        </div>
        <?php if ($gtotPiezas === []): ?><p class="text-xs text-secondary">La orden no tiene piezas.</p><?php else: ?>
            <ul class="divide-y divide-secondary/10 rounded-md border border-secondary/10">
                <?php foreach ($gtotPiezas as $p): ?>
                    <li class="p-3">
                        <form <?php echo $gtotHx('materiales', 'material_guardar'); ?> class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <?php echo $gtotHidden; ?><input type="hidden" name="part_id" value="<?php echo (int) $p['id']; ?>">
                            <div class="md:col-span-4">
                                <p class="text-sm font-semibold text-primary"><?php echo s((string) $p['part_name']); ?></p>
                                <p class="label-mono text-[9px] text-secondary">× <?php echo s(rtrim(rtrim(number_format((float) $p['quantity'], 2, ',', ''), '0'), ',')); ?><?php echo (string) ($p['supplier_name'] ?? '') !== '' ? ' · ' . s((string) $p['supplier_name']) : ''; ?><?php echo (string) ($p['expected_at'] ?? '') !== '' ? ' · prevista ' . s(gtot_fecha((string) $p['expected_at'], false)) : ''; ?></p>
                            </div>
                            <?php
                                $gtotSupAct = (string) $p['supply_status'];
                                $gtotSupOk = function_exists('gtcmp_seguimiento_permitidos') ? gtcmp_seguimiento_permitidos($gtotSupAct, $gtotPedidosCompra[(int) $p['id']] ?? null) : array_keys($supply);
                                if (!in_array('cancelled', $gtotSupOk, true) && !isset($gtotPedidosCompra[(int) $p['id']])) { $gtotSupOk[] = 'cancelled'; }
                            ?>
                            <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>">Estado de la pieza</label><select name="estado_pieza" <?php echo $gtotEdit && count($gtotSupOk) > 1 ? '' : 'disabled'; ?> class="<?php echo s($gtotSelect); ?>"><?php foreach ($supply as $k => $l): if (!in_array($k, $gtotSupOk, true) && $k !== $gtotSupAct) { continue; } ?><option value="<?php echo s($k); ?>" <?php echo $gtotSupAct === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?></select></div>
                            <?php $gtotProv = $gtotPedidosCompra[(int) $p['id']] ?? null; ?>
                            <?php if ($gtotProv !== null): ?><div class="md:col-span-2"><p class="<?php echo s($gtotLabel); ?>">Pedido de compra</p><p class="text-sm pt-2"><?php echo gtcmp_enlace_pedido($gtotProv); ?></p><input type="hidden" name="numero_pedido" value="<?php echo s((string) $p['numero_pedido']); ?>"></div>
                            <?php else: ?><div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>">Nº de pedido (sin pedido de compra)</label><input name="numero_pedido" value="<?php echo s((string) $p['numero_pedido']); ?>" <?php echo $gtotEdit ? '' : 'disabled'; ?> class="<?php echo s($gtotInput); ?>"></div><?php endif; ?>
                            <div class="md:col-span-3"><label class="<?php echo s($gtotLabel); ?>">Nota</label><input name="nota" value="<?php echo s((string) ($p['material_nota'] ?? '')); ?>" <?php echo $gtotEdit ? '' : 'disabled'; ?> class="<?php echo s($gtotInput); ?>"></div>
                            <div class="md:col-span-1"><?php if ($gtotEdit): ?><button type="submit" class="<?php echo s($gtotBtn2); ?>">Guardar</button><?php endif; ?></div>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

<?php elseif ($gtotSec === 'comunicaciones'):
    $direcciones = gtot_direcciones();
?>
    <section class="<?php echo s($gtotCard); ?>">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <?php echo $gtotTitulo('Comunicaciones', 'Contacto con el cliente'); ?>
            <div data-guia="ot-com-botones" class="flex flex-wrap gap-2">
                <?php if ($gtotTel !== ''): ?>
                    <a href="tel:<?php echo s((string) $gtotTel); ?>" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('phone', 'h-4 w-4'); ?>></i>Llamar</a>
                    <a href="https://wa.me/<?php echo s($gtotWa); ?>?text=<?php echo rawurlencode('Hola ' . (string) $gtotOrden['client_name'] . ', le escribimos del taller sobre su vehículo ' . (string) $gtotOrden['plate'] . ' (OT #' . $gtotId . ').'); ?>" target="_blank" rel="noopener" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('message-circle', 'h-4 w-4'); ?>></i>WhatsApp</a>
                <?php endif; ?>
                <?php if (trim((string) ($gtotOrden['client_email'] ?? '')) !== ''): ?>
                    <a href="mailto:<?php echo s((string) $gtotOrden['client_email']); ?>?subject=<?php echo rawurlencode('Su vehículo ' . (string) $gtotOrden['plate'] . ' · ' . $gtotNumero); ?>" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('mail', 'h-4 w-4'); ?>></i>Correo</a>
                <?php endif; ?>
            </div>
        </div>
        <form data-guia="ot-com-registrar" <?php echo $gtotHx('comunicaciones', 'comunicacion_guardar'); ?> class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <?php echo $gtotHidden; ?>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-c-canal">Canal</label><select id="gtot-c-canal" name="canal" class="<?php echo s($gtotSelect); ?>"><?php foreach ($gtotCanales as $k => $l): if ($k === 'portal') { continue; } ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-c-dir">Sentido</label><select id="gtot-c-dir" name="direccion" class="<?php echo s($gtotSelect); ?>"><?php foreach ($direcciones as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-c-fecha">Fecha</label><input id="gtot-c-fecha" type="datetime-local" name="fecha" value="<?php echo s(date('Y-m-d\TH:i')); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-c-cont">Contacto</label><input id="gtot-c-cont" name="contacto" value="<?php echo s((string) $gtotOrden['client_name']); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div class="md:col-span-4"><label class="<?php echo s($gtotLabel); ?>" for="gtot-c-asunto">Asunto</label><input id="gtot-c-asunto" name="asunto" class="<?php echo s($gtotInput); ?>"></div>
            <div class="md:col-span-4"><label class="<?php echo s($gtotLabel); ?>" for="gtot-c-res">Resumen</label><textarea id="gtot-c-res" name="resumen" rows="3" required class="<?php echo s($gtotArea); ?>"></textarea></div>
            <div class="md:col-span-4 flex flex-wrap items-center gap-4"><label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="es_acuerdo" value="1"> Es un acuerdo con el cliente</label><button type="submit" class="<?php echo s($gtotBtn); ?>">Registrar</button></div>
        </form>
    </section>
    <section data-guia="ot-com-historial" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Comunicaciones', 'Historial de la orden'); ?>
        <?php if ($gtotComunicaciones === []): ?><p class="text-xs text-secondary">Sin comunicaciones registradas.</p><?php else: ?>
            <ol class="relative border-l border-secondary/20 ml-2 space-y-4">
                <?php foreach ($gtotComunicaciones as $c): ?>
                    <li class="ml-4">
                        <span class="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full <?php echo (int) $c['es_acuerdo'] === 1 ? 'bg-emerald-600' : 'bg-tertiary'; ?>"></span>
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-sm font-semibold text-primary"><?php echo (int) $c['es_acuerdo'] === 1 ? 'Acuerdo · ' : ''; ?><?php echo s($gtotCanales[$c['canal']] ?? $c['canal']); ?> · <?php echo s($direcciones[$c['direccion']] ?? $c['direccion']); ?><?php echo trim((string) ($c['asunto'] ?? '')) !== '' ? ' · ' . s((string) $c['asunto']) : ''; ?></p>
                                <p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) $c['resumen']); ?></p>
                                <p class="label-mono text-[9px] text-secondary"><?php echo s(gtot_fecha((string) $c['fecha'])); ?> · <?php echo s((string) ($c['contacto'] ?? '')); ?> · <?php echo s((string) ($c['user_nombre'] ?? '')); ?></p>
                            </div>
                            <form <?php echo $gtotHx('comunicaciones', 'comunicacion_eliminar'); ?> hx-confirm="¿Eliminar esta comunicación?"><?php echo $gtotHidden; ?><input type="hidden" name="comunicacion_id" value="<?php echo (int) $c['id']; ?>"><button type="submit" class="text-secondary hover:text-red-600" aria-label="Eliminar comunicación"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button></form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

<?php elseif ($gtotSec === 'control'):
    $checkEstados = gtot_checklist_estados();
?>
    <section class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Control final', 'Checklist de salida', 'No se puede dar la orden por terminada con tareas abiertas, piezas pendientes o puntos sin revisar.'); ?>
        <?php if ($gtotBloqueos !== []): ?>
            <ul data-guia="ot-ctrl-estado" class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2 space-y-0.5"><?php foreach ($gtotBloqueos as $b): ?><li class="text-xs text-red-700">✗ <?php echo s($b); ?></li><?php endforeach; ?></ul>
        <?php else: ?>
            <p data-guia="ot-ctrl-estado" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-700">✓ Tareas cerradas, piezas sin pendientes y checklist completo.</p>
        <?php endif; ?>
        <form <?php echo $gtotHx('control', 'checklist_guardar'); ?> class="space-y-3">
            <?php echo $gtotHidden; ?>
            <ul data-guia="ot-ctrl-lista" class="divide-y divide-secondary/10 rounded-md border border-secondary/10">
                <?php foreach ($gtotChecklist as $c): $cid = (int) $c['id']; ?>
                    <li class="grid grid-cols-1 md:grid-cols-12 gap-3 p-3 items-center">
                        <p class="md:col-span-4 text-sm text-primary"><?php echo s((string) $c['etiqueta']); ?></p>
                        <div class="md:col-span-3">
                            <select name="items[<?php echo $cid; ?>][estado]" aria-label="Estado de <?php echo s((string) $c['etiqueta']); ?>" <?php echo $gtotEdit ? '' : 'disabled'; ?> class="<?php echo s($gtotSelect); ?>">
                                <?php foreach ($checkEstados as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo $c['estado'] === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <input name="items[<?php echo $cid; ?>][nota]" value="<?php echo s((string) ($c['nota'] ?? '')); ?>" placeholder="Observación / medida" aria-label="Nota" <?php echo $gtotEdit ? '' : 'disabled'; ?> class="md:col-span-4 <?php echo s($gtotInput); ?>">
                        <p class="md:col-span-1 label-mono text-[9px] text-secondary"><?php echo $c['estado'] !== 'pendiente' ? s((string) ($c['user_nombre'] ?? '')) : ''; ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-ctrl-notas">Validación / observaciones finales</label><textarea id="gtot-ctrl-notas" name="control_notas" rows="3" <?php echo $gtotEdit ? '' : 'disabled'; ?> class="<?php echo s($gtotArea); ?>"><?php echo s((string) ($gtotFlujo['control_notas'] ?? '')); ?></textarea></div>
            <?php if ($gtotEdit): ?><button type="submit" data-guia="ot-ctrl-guardar" class="<?php echo s($gtotBtn); ?>">Guardar control final</button><?php endif; ?>
        </form>
        <?php if ($gtotEdit): ?>
            <div data-guia="ot-ctrl-extra" class="flex flex-wrap items-end gap-3 border-t border-secondary/10 pt-3">
                <form <?php echo $gtotHx('control', 'checklist_anadir'); ?> class="flex flex-wrap items-end gap-3">
                    <?php echo $gtotHidden; ?>
                    <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-ck-new">Punto extra para esta orden</label><input id="gtot-ck-new" name="etiqueta" required class="<?php echo s($gtotInput); ?>"></div>
                    <button type="submit" class="<?php echo s($gtotBtn2); ?>">Añadir</button>
                </form>
                <?php foreach ($gtotChecklist as $c): ?>
                    <form <?php echo $gtotHx('control', 'checklist_eliminar'); ?> hx-confirm="¿Quitar «<?php echo s((string) $c['etiqueta']); ?>» del checklist de esta orden?"><?php echo $gtotHidden; ?><input type="hidden" name="item_id" value="<?php echo (int) $c['id']; ?>"><button type="submit" class="label-mono text-[9px] text-secondary hover:text-red-600">Quitar «<?php echo s((string) $c['etiqueta']); ?>»</button></form>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php $gtotAreaDocs = 'control'; include __DIR__ . '/partials/gtot_docs_area.php'; ?>

<?php elseif ($gtotSec === 'cobro'):
    $cobTipos = gtcob_tipos();
    $cobMetodos = gt_payment_method_options();
    $cobEliminar = !function_exists('gt_puede') || gt_puede($pdo, 'gt_orden.eliminar');
?>
    <section data-guia="ot-cobro-situacion" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Cobro', 'Situación del cobro', 'El importe a cobrar es el total del presupuesto de la orden.'); ?>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
            <?php foreach ([['A cobrar', gtot_dinero($gtotCobro['total']), 'neutral'], ['Anticipos', gtot_dinero($gtotCobro['anticipos']), 'neutral'], ['Cobrado', gtot_dinero($gtotCobro['cobrado']), 'success'], ['Pendiente', gtot_dinero($gtotCobro['pendiente']), $gtotCobro['pendiente'] > 0 ? 'warning' : 'success'], ['Estado', gt_payment_status_options()[$gtotCobro['estado']] ?? $gtotCobro['estado'], $gtotCobro['estado'] === 'paid' ? 'success' : ($gtotCobro['estado'] === 'waived' ? 'neutral' : 'warning')]] as [$l, $v, $t]): ?>
                <div class="rounded-md border px-3 py-2 <?php echo $t === 'success' ? 'border-emerald-500/30 bg-emerald-500/5' : ($t === 'warning' ? 'border-amber-500/30 bg-amber-500/5' : 'border-secondary/10 bg-neutral/30'); ?>"><p class="label-mono text-[9px] text-secondary"><?php echo s($l); ?></p><p class="text-sm font-bold text-primary"><?php echo s($v); ?></p></div>
            <?php endforeach; ?>
        </div>
        <?php if ($gtotCobro['sin_cobro']): ?><p class="text-xs text-secondary">Orden marcada «sin cobro»<?php echo trim((string) ($gtotOrden['payment_notes'] ?? '')) !== '' ? ': ' . s((string) $gtotOrden['payment_notes']) : ''; ?>.</p><?php endif; ?>
    </section>
    <section data-guia="ot-cobro-registrar" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Cobro', 'Registrar cobro', 'Señal o anticipo al aprobar, pagos parciales y el pago final; también devoluciones al cliente.'); ?>
        <form method="post" action="<?php echo s($gtotBase . '&tab=cobro&action=cobro_guardar'); ?>" hx-post="<?php echo s($gtotBase . '&tab=cobro&action=cobro_guardar'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($gtotAdmin . '&tab=cobro'); ?>" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
            <?php echo $gtotHidden; ?>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-cob-tipo">Tipo</label><select id="gtot-cob-tipo" name="tipo" class="<?php echo s($gtotSelect); ?>"><?php foreach ($cobTipos as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo $k === ($gtotCobro['cobrado'] <= 0 && !$gtotCerrada ? 'anticipo' : 'pago') ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-cob-imp">Importe (€)</label><input id="gtot-cob-imp" name="importe" inputmode="decimal" required value="<?php echo $gtotCobro['pendiente'] > 0 ? s(number_format($gtotCobro['pendiente'], 2, ',', '')) : ''; ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-cob-met">Forma de pago</label><select id="gtot-cob-met" name="metodo" class="<?php echo s($gtotSelect); ?>"><option value="">—</option><?php foreach ($cobMetodos as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-cob-fecha">Fecha</label><input id="gtot-cob-fecha" type="datetime-local" name="fecha" value="<?php echo s(date('Y-m-d\TH:i')); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-cob-ref">Referencia</label><input id="gtot-cob-ref" name="referencia" maxlength="120" placeholder="Nº de operación, recibo…" class="<?php echo s($gtotInput); ?>"></div>
            <div><button type="submit" class="<?php echo s($gtotBtn); ?>"><i <?php echo core_icon_attrs('check', 'h-4 w-4'); ?>></i>Registrar</button></div>
            <div class="md:col-span-6"><label class="<?php echo s($gtotLabel); ?>" for="gtot-cob-nota">Nota</label><input id="gtot-cob-nota" name="nota" maxlength="255" class="<?php echo s($gtotInput); ?>"></div>
        </form>
    </section>
    <section data-guia="ot-cobro-historial" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Cobro', 'Historial de cobros'); ?>
        <?php if ($gtotCobros === []): ?><p class="text-xs text-secondary">Sin cobros registrados.</p><?php else: ?>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="py-1 pr-3">Fecha</th><th class="py-1 pr-3">Tipo</th><th class="py-1 pr-3">Forma</th><th class="py-1 pr-3">Referencia</th><th class="py-1 pr-3 text-right">Importe</th><th class="py-1 pr-3">Registrado por</th><th></th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($gtotCobros as $c): ?>
                        <tr>
                            <td class="py-1.5 pr-3 whitespace-nowrap"><?php echo s(gtot_fecha((string) $c['fecha'])); ?></td>
                            <td class="py-1.5 pr-3"><?php echo s($cobTipos[$c['tipo']] ?? $c['tipo']); ?></td>
                            <td class="py-1.5 pr-3 text-secondary"><?php echo s($cobMetodos[(string) $c['metodo']] ?? '—'); ?></td>
                            <td class="py-1.5 pr-3 text-secondary"><?php echo s((string) ($c['referencia'] ?? '')); ?><?php echo trim((string) ($c['nota'] ?? '')) !== '' ? ' · ' . s((string) $c['nota']) : ''; ?></td>
                            <td class="py-1.5 pr-3 text-right font-bold <?php echo $c['tipo'] === 'devolucion' ? 'text-red-700' : 'text-emerald-700'; ?>"><?php echo $c['tipo'] === 'devolucion' ? '−' : ''; ?><?php echo s(gtot_dinero((float) $c['importe'])); ?></td>
                            <td class="py-1.5 pr-3 text-secondary"><?php echo s((string) ($c['user_nombre'] ?? '')); ?></td>
                            <td class="py-1.5 text-right"><?php if ($cobEliminar): ?><form method="post" action="<?php echo s($gtotBase . '&tab=cobro&action=cobro_eliminar'); ?>" hx-post="<?php echo s($gtotBase . '&tab=cobro&action=cobro_eliminar'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Anular este cobro? Quedará registrado en el historial."><?php echo $gtotHidden; ?><input type="hidden" name="cobro_id" value="<?php echo (int) $c['id']; ?>"><button type="submit" class="text-secondary hover:text-red-600" aria-label="Anular cobro"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button></form><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
    <section data-guia="ot-cobro-sin" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Cobro', 'Orden sin cobro', 'Garantía, cortesía o trabajo interno: la orden no queda como pendiente de cobro.'); ?>
        <form method="post" action="<?php echo s($gtotBase . '&tab=cobro&action=cobro_sin_cobro'); ?>" hx-post="<?php echo s($gtotBase . '&tab=cobro&action=cobro_sin_cobro'); ?>" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-3">
            <?php echo $gtotHidden; ?>
            <?php if ($gtotCobro['sin_cobro']): ?>
                <input type="hidden" name="sin_cobro" value="0"><button type="submit" class="<?php echo s($gtotBtn2); ?>">Volver a cobrar esta orden</button>
            <?php else: ?>
                <input type="hidden" name="sin_cobro" value="1">
                <div class="grow"><label class="<?php echo s($gtotLabel); ?>" for="gtot-cob-sin">Motivo</label><input id="gtot-cob-sin" name="motivo" required maxlength="1000" placeholder="Garantía de la reparación anterior, cortesía…" class="<?php echo s($gtotInput); ?>"></div>
                <button type="submit" class="<?php echo s($gtotBtn2); ?>">Marcar sin cobro</button>
            <?php endif; ?>
        </form>
    </section>

<?php elseif ($gtotSec === 'cierre'):
    $metodos = gt_payment_method_options();
    $estadosPago = gt_payment_status_options();
    $reqFinal = $gtotFaseFinal !== '' ? ($gtotRequisitos[$gtotFaseFinal] ?? []) : [];
?>
    <section data-guia="ot-cierre-requisitos" class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Cierre', 'Requisitos para entregar'); ?>
        <?php if ($gtotFaseFinal === ''): ?>
            <p class="text-xs text-amber-700">Ninguna fase del flujo está ligada al estado «Entregado»: configúrala en Ajustes del flujo para poder cerrar órdenes.</p>
        <?php elseif ($reqFinal === []): ?>
            <p class="text-xs text-secondary">La fase final no tiene requisitos configurados.</p>
        <?php else: ?>
            <ul class="space-y-0.5"><?php foreach ($reqFinal as $r): ?><li class="text-xs <?php echo $r['ok'] ? 'text-emerald-700' : 'text-red-700'; ?>"><?php echo $r['ok'] ? '✓' : '✗'; ?> <?php echo s($r['texto']); ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <?php
        $gtotAvisos = [];
        if (!$gtotCobro['sin_cobro'] && $gtotCobro['pendiente'] > 0) { $gtotAvisos[] = ['Cobro pendiente: ' . gtot_dinero($gtotCobro['pendiente']), $gtotBase . '&tab=cobro', $gtotAdmin . '&tab=cobro', 'Registrar cobro']; }
        if (function_exists('gtf_presupuesto_vs_orden')) {
            $gtotCmp = gtf_presupuesto_vs_orden($pdo, $gtotId);
            if ($gtotCmp['difiere']) { $gtotAvisos[] = ['La orden ha cambiado desde el presupuesto aprobado (' . gtot_dinero((float) $gtotCmp['aprobado']) . ' → ' . gtot_dinero($gtotCmp['actual']) . '): envía una nueva versión', $gtotBase . '&tab=presupuesto', $gtotAdmin . '&tab=presupuesto', 'Ir al presupuesto']; }
        }
        if (is_file(__DIR__ . '/../lib/sustitucion.php')) {
            require_once __DIR__ . '/../lib/sustitucion.php';
            $gtotSusAv = gtsus_de_orden($pdo, $gtotId);
            if ($gtotSusAv['abierta'] !== null) { $gtotAvisos[] = ['Coche de sustitución ' . (string) $gtotSusAv['abierta']['plate'] . ' sin devolver', 'router.php?view=gtsus_ficha&id=' . (int) $gtotSusAv['abierta']['id'], 'admin.php?view=gtsus_ficha&id=' . (int) $gtotSusAv['abierta']['id'], 'Registrar devolución']; }
        }
        ?>
        <?php if ($gtotAvisos !== []): ?><ul class="space-y-0.5 mt-1"><?php foreach ($gtotAvisos as [$gtotAvT, $gtotAvR, $gtotAvA, $gtotAvL]): ?><li class="text-xs text-amber-700">! <?php echo s($gtotAvT); ?> · <a <?php echo $gtotNav($gtotAvR, $gtotAvA); ?> class="underline"><?php echo s($gtotAvL); ?></a></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    <?php
    $gtotSust = [];
    if (is_file(__DIR__ . '/../lib/sustitucion.php')) {
        require_once __DIR__ . '/../lib/sustitucion.php';
        gtsus_ensure_schema($pdo);
        try {
            $gtotSt = $pdo->prepare('SELECT s.id, s.numero, s.devuelto, v.plate FROM mod_gt_sust_cesiones s LEFT JOIN mod_gt_vehicles v ON v.id = s.vehicle_id WHERE s.work_order_id = ? AND s.deleted_at IS NULL ORDER BY s.id');
            $gtotSt->execute([$gtotId]);
            $gtotSust = $gtotSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $gtotSust = [];
        }
    }
    ?>
    <section class="<?php echo s($gtotCard); ?>" data-gtot-antes-entregar="1">
        <?php echo $gtotTitulo('Cierre', 'Antes de entregar', 'El cliente presenta el resguardo de depósito que firmó en la recepción para retirar su vehículo.'); ?>
        <?php echo $gtotFirmaPapelAviso(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <p class="text-sm text-primary">Resguardo de entrada <b><?php echo s($gtotNumero); ?></b> · código <b><?php echo s((string) $gtotOrden['public_code']); ?></b></p>
            <button type="button" data-gtdoc-imprimir="resguardo" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir resguardo</button>
            <a href="<?php echo s($gtotBase . '&action=resguardo_pdf'); ?>" target="_blank" rel="noopener" hx-boost="false" data-gtot-resguardo-pdf="1" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('download', 'h-4 w-4'); ?>></i>Ver / descargar PDF</a>
            <button type="button" data-gtdoc-imprimir="resguardo_firmar" class="<?php echo s($gtotBtn2); ?>" title="Sin la firma de la pantalla: con los huecos para firmar con bolígrafo"><i <?php echo core_icon_attrs('pen-line', 'h-4 w-4'); ?>></i>Imprimir para firmar en papel</button>
        </div>
        <?php require_once __DIR__ . '/../lib/resguardo.php'; $gtotResMail = (string) ($gtotOrden['client_email'] ?? ''); ?>
        <?php $gtotResUrl = s($gtotBase . '&tab=cierre&action=resguardo_enviar'); ?>
        <form method="post" action="<?php echo $gtotResUrl; ?>" hx-post="<?php echo $gtotResUrl; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($gtotAdmin . '&tab=cierre'); ?>" hx-disabled-elt="find button[type=submit]" class="flex flex-wrap items-end gap-2" data-gtot-resguardo-correo="1">
            <?php echo $gtotHidden; ?>
            <label class="flex-1 min-w-[14rem]"><span class="<?php echo s($gtotLabel); ?>">Enviar el resguardo por correo a</span><input type="email" name="email" required value="<?php echo s($gtotResMail); ?>" placeholder="correo del cliente" class="<?php echo s($gtotInput); ?>"></label>
            <button type="submit" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('mail', 'h-4 w-4'); ?>></i>Enviar con el PDF</button>
        </form>
        <?php foreach ($gtotSust as $gtotS): ?>
            <div class="rounded-md border px-3 py-2 flex flex-wrap items-center justify-between gap-2 <?php echo (int) $gtotS['devuelto'] === 1 ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-amber-500/30 bg-amber-500/10'; ?>">
                <p class="text-sm text-primary">Coche de sustitución <b><?php echo s((string) $gtotS['plate']); ?></b> (<?php echo s((string) $gtotS['numero']); ?>): <?php echo (int) $gtotS['devuelto'] === 1 ? 'devuelto.' : '<b>pendiente de devolver</b>. Regístralo antes de entregar su coche al cliente.'; ?></p>
                <a <?php echo $gtotNav('router.php?view=gtsus_ficha&id=' . (int) $gtotS['id'], 'admin.php?view=gtsus_ficha&id=' . (int) $gtotS['id']); ?> class="label-mono text-[10px] text-tertiary hover:underline"><?php echo (int) $gtotS['devuelto'] === 1 ? 'Ver cesión' : 'Registrar devolución'; ?></a>
            </div>
        <?php endforeach; ?>
    </section>
    <section class="<?php echo s($gtotCard); ?>">
        <?php echo $gtotTitulo('Cierre', 'Factura, garantía y entrega', 'Los cobros (anticipos, pagos, devoluciones) se registran en la pestaña Cobro.'); ?>
        <form <?php echo $gtotHx('cierre', 'cierre_guardar'); ?> class="grid grid-cols-1 md:grid-cols-4 gap-3" data-gtot-cierre-form="1">
            <?php echo $gtotHidden; ?>
            <?php $gtotFacNum = trim((string) ($gtotFlujo['cierre_factura_num'] ?? '')); $gtotFacSin = trim((string) ($gtotFlujo['cierre_sin_factura_motivo'] ?? '')); ?>
            <div class="md:col-span-4 rounded-md border px-3 py-2 flex flex-wrap items-center justify-between gap-2 <?php echo $gtotFacNum !== '' || $gtotFacSin !== '' ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-amber-500/30 bg-amber-500/10'; ?>" data-gtot-cierre-factura="1">
                <p class="text-sm text-primary">Factura: <strong><?php echo s($gtotFacNum !== '' ? $gtotFacNum . ((string) ($gtotFlujo['cierre_factura_fecha'] ?? '') !== '' ? ' · ' . gtot_fecha((string) $gtotFlujo['cierre_factura_fecha']) : '') : ($gtotFacSin !== '' ? 'cerrada sin factura (' . $gtotFacSin . ')' : 'pendiente de registrar')); ?></strong></p>
                <?php if (is_file(__DIR__ . '/gtf_orden.php')): ?><a <?php echo $gtotNav('router.php?view=gtf_orden&id=' . $gtotId, 'admin.php?view=gtf_orden&id=' . $gtotId); ?> class="label-mono text-[10px] text-tertiary hover:underline"><?php echo $gtotFacNum !== '' || $gtotFacSin !== '' ? 'Ver en Facturación' : 'Registrar en Facturación'; ?></a><?php endif; ?>
            </div>
            <div class="md:col-span-4 rounded-md border px-3 py-2 flex flex-wrap items-center justify-between gap-2 <?php echo $gtotCobro['estado'] === 'paid' || $gtotCobro['sin_cobro'] ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-amber-500/30 bg-amber-500/10'; ?>">
                <p class="text-sm text-primary">Cobro: <strong><?php echo s(gt_payment_status_options()[$gtotCobro['estado']] ?? $gtotCobro['estado']); ?></strong> · cobrado <?php echo s(gtot_dinero($gtotCobro['cobrado'])); ?> de <?php echo s(gtot_dinero($gtotCobro['total'])); ?><?php echo $gtotCobro['pendiente'] > 0 ? ' · pendiente ' . s(gtot_dinero($gtotCobro['pendiente'])) : ''; ?></p>
                <a <?php echo $gtotNav($gtotBase . '&tab=cobro', $gtotAdmin . '&tab=cobro'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Registrar cobros</a>
            </div>
            <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>" for="gtot-gar">Garantía</label><textarea id="gtot-gar" name="cierre_garantia" rows="2" class="<?php echo s($gtotArea); ?>"><?php echo s(trim((string) ($gtotFlujo['cierre_garantia'] ?? '')) !== '' ? (string) $gtotFlujo['cierre_garantia'] : gtdoc_garantia_texto(gtdoc_ajustes($pdo))); ?></textarea></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>" for="gtot-rec">Recomendaciones</label><textarea id="gtot-rec" name="cierre_recomendaciones" rows="2" class="<?php echo s($gtotArea); ?>"><?php echo s((string) ($gtotFlujo['cierre_recomendaciones'] ?? '')); ?></textarea></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-prox-f">Próxima revisión (fecha)</label><input id="gtot-prox-f" type="date" name="cierre_proxima_fecha" value="<?php echo s(substr((string) ($gtotFlujo['cierre_proxima_fecha'] ?? ''), 0, 10)); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-prox-km">Próxima revisión (km)</label><input id="gtot-prox-km" name="cierre_proxima_km" inputmode="numeric" value="<?php echo s((string) ($gtotFlujo['cierre_proxima_km'] ?? '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-ent-a">Entregado a</label><input id="gtot-ent-a" name="cierre_entregado_a" value="<?php echo s((string) ($gtotFlujo['cierre_entregado_a'] ?? $gtotOrden['client_name'])); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-ent-f">Fecha de entrega</label><input id="gtot-ent-f" type="datetime-local" name="cierre_entregado_at" value="<?php echo s((string) (($gtotFlujo['cierre_entregado_at'] ?? '') !== '' ? str_replace(' ', 'T', substr((string) $gtotFlujo['cierre_entregado_at'], 0, 16)) : '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <?php foreach (['firma_cliente' => 'Firma del cliente', 'firma_taller' => 'Firma del taller'] as $campo => $titulo): $actual = (string) ($gtotFlujo[$campo] ?? ''); ?>
                <div class="md:col-span-2 space-y-2" data-gtot-firma="<?php echo s($campo); ?>">
                    <div class="flex items-center justify-between"><span class="<?php echo s($gtotLabel); ?>"><?php echo s($titulo); ?></span><button type="button" data-gtot-firma-limpiar="1" class="label-mono text-[10px] text-secondary hover:text-tertiary">Limpiar</button></div>
                    <?php if ($actual !== ''): ?><img src="<?php echo s($actual); ?>" alt="<?php echo s($titulo); ?> guardada" class="h-24 rounded-md border border-secondary/15 bg-white"><?php endif; ?>
                    <canvas class="block w-full h-32 rounded-md border border-secondary/20 bg-white touch-none" data-gtot-firma-canvas="1" aria-label="<?php echo s($titulo); ?>"></canvas>
                    <input type="hidden" name="<?php echo s($campo); ?>" value="">
                    <input type="hidden" name="<?php echo s($campo); ?>_borrar" value="0">
                </div>
            <?php endforeach; ?>
            <div class="md:col-span-4 flex flex-wrap items-center gap-3">
                <button type="submit" data-guia="ot-cierre-guardar" class="<?php echo s($gtotBtn2); ?>">Guardar cierre</button>
                <?php if (!$gtotCerrada && $gtotFaseFinal !== '' && !$gtotPausada): $gtotUrlEntregar = s($gtotAct('cierre', 'cierre_guardar')); ?>
                    <button type="button" hx-post="<?php echo $gtotUrlEntregar; ?>" hx-vals='{"entregar":"1"}' hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($gtotAdmin . '&tab=cierre'); ?>" hx-confirm="¿Guardar el cierre y entregar el vehículo (pasar a «<?php echo s(gtot_fase_label($pdo, $gtotFaseFinal)); ?>»)? Después la orden no admite cambios de fase." data-gtot-entregar="1" class="<?php echo s($gtotBtn); ?>"><i <?php echo core_icon_attrs('flag', 'h-4 w-4'); ?>></i>Guardar y entregar</button>
                <?php endif; ?>
            </div>
        </form>
    </section>
    <?php $gtotAreaDocs = 'cierre'; include __DIR__ . '/partials/gtot_docs_area.php'; ?>

<?php elseif ($gtotSec === 'documentos'):
    $areas = gtot_documento_areas();
    $medios = gtot_medios_taller($pdo, $gtotId);
?>
    <section data-guia="ot-docs" class="<?php echo s($gtotCard); ?>">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <?php echo $gtotTitulo('Archivos', 'Archivos de la orden', 'Todo en un sitio: fotos, informes, pruebas, autorizaciones firmadas, facturas… y lo que se añadió desde la biblioteca de Medios del CRM.'); ?>
            <button type="button" id="gt-open-media" class="<?php echo s($gtotBtn2); ?>"><i <?php echo core_icon_attrs('image-plus', 'h-4 w-4'); ?>></i>Añadir desde Medios</button>
        </div>
        <form data-guia="ot-docs-subir" <?php echo $gtotHx('documentos', 'documento_subir', true); ?> class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <?php echo $gtotHidden; ?>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-d-area">Área</label><select id="gtot-d-area" name="area" class="<?php echo s($gtotSelect); ?>"><?php foreach ($areas as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtotLabel); ?>" for="gtot-d-file">Fichero</label><input id="gtot-d-file" type="file" name="documento" required class="<?php echo s($gtotInput); ?>"></div>
            <div><button type="submit" class="<?php echo s($gtotBtn); ?>">Subir</button></div>
        </form>
        <?php foreach ($areas as $k => $l): $docs = $gtotDocsArea($k); if ($docs === []) { continue; } ?>
            <div>
                <p class="label-mono text-[10px] text-secondary mb-1"><?php echo s($l); ?> (<?php echo count($docs); ?>)</p>
                <ul class="space-y-1">
                    <?php foreach ($docs as $d): ?>
                        <li class="flex items-center justify-between gap-2 rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
                            <?php $gtotEsImg = str_starts_with((string) ($d['mime'] ?? ''), 'image/') || preg_match('/\.(jpe?g|png|webp|gif)$/i', (string) $d['ruta']); ?>
                            <a href="<?php echo s(app_path((string) $d['ruta'])); ?>" target="_blank" rel="noopener" class="flex min-w-0 items-center gap-2 text-xs font-semibold text-tertiary hover:underline"><?php if ($gtotEsImg): ?><img src="<?php echo s(app_path((string) $d['ruta'])); ?>" alt="" loading="lazy" class="rounded border border-secondary/20 shrink-0" style="width:56px;height:56px;object-fit:cover"><?php endif; ?><span class="truncate"><?php echo s((string) $d['nombre']); ?></span></a>
                            <span class="label-mono text-[9px] text-secondary shrink-0"><?php echo s(gtot_fecha((string) $d['created_at'])); ?> · <?php echo s((string) ($d['user_nombre'] ?? '')); ?></span>
                            <form <?php echo $gtotHx('documentos', 'documento_eliminar'); ?> hx-confirm="¿Eliminar este documento?"><?php echo $gtotHidden; ?><input type="hidden" name="documento_id" value="<?php echo (int) $d['id']; ?>"><button type="submit" class="text-secondary hover:text-red-600" aria-label="Eliminar documento"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button></form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
        <?php if ($medios !== []): ?>
            <div>
                <p class="label-mono text-[10px] text-secondary mb-1">Desde la biblioteca de Medios (<?php echo count($medios); ?>)</p>
                <ul class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    <?php foreach ($medios as $m): ?><li class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2"><a href="<?php echo s(app_path((string) $m['path'])); ?>" target="_blank" rel="noopener" hx-boost="false" class="block truncate text-xs font-semibold text-tertiary hover:underline"><?php echo s((string) ($m['original_name'] ?? $m['title'] ?? $m['path'] ?? 'Archivo')); ?></a></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php if ($gtotDocumentos === [] && $medios === []): ?><p class="text-xs text-secondary">Sin archivos todavía.</p><?php endif; ?>
    </section>


<?php elseif ($gtotSec === 'historial'):
    // Una sola cronología: cambios de fase y pausas (con su motivo) + lo hecho en escritorio,
    // app móvil y portal. Los cambios de estado/fase que el flujo copia a la línea de tiempo
    // antigua (tipos status/planning) no se repiten.
    $tipos = ['apertura' => 'Apertura', 'fase' => 'Cambio de fase', 'sync' => 'Cambio desde el taller', 'pausa' => 'Pausa', 'reanudar' => 'Reanudación', 'autorizacion' => 'Autorización', 'validacion' => 'Validación técnica', 'reapertura' => 'Reapertura'];
    $gtotCrono = [];
    foreach (gtot_historial($pdo, $gtotId) as $h) {
        $txt = $tipos[$h['tipo']] ?? (string) $h['tipo'];
        if (in_array($h['tipo'], ['fase', 'sync', 'apertura'], true)) {
            $txt .= ' · ' . ($h['fase_origen'] !== null ? gtot_fase_label($pdo, (string) $h['fase_origen']) . ' → ' : '') . gtot_fase_label($pdo, (string) $h['fase_destino']);
        }
        $gtotCrono[] = ['at' => (string) $h['created_at'], 'usuario' => (string) ($h['user_nombre'] ?? ''), 'titulo' => $txt, 'detalle' => (string) ($h['nota'] ?? ''), 'canal' => 'Flujo', 'grupo' => 'fases'];
    }
    $gtmPers = [];
    if (is_file(__DIR__ . '/../lib/movil.php')) {
        require_once __DIR__ . '/../lib/movil.php';
        $gtmAct = gtm_actividad($pdo, $gtotId, 400);
        $gtmPers = gtm_resumen_personas($pdo, $gtotId, $gtmAct);
        foreach ($gtmAct as $a) {
            if (in_array($a['tipo'], ['status', 'planning'], true)) {
                continue;
            }
            $esNota = in_array($a['tipo'], ['note', 'nota', 'cliente', 'comunicacion', 'message'], true) || $a['canal'] === 'Visible al cliente';
            $gtotCrono[] = ['at' => $a['at'], 'usuario' => $a['usuario'], 'titulo' => $a['titulo'], 'detalle' => $a['detalle'], 'canal' => $a['canal'], 'grupo' => $esNota ? 'notas' : 'trabajo'];
        }
    }
    usort($gtotCrono, static fn ($a, $b) => strcmp($b['at'], $a['at']));
    $gtotGrupos = ['todo' => 'Todo', 'fases' => 'Fases y pausas', 'notas' => 'Notas y cliente', 'trabajo' => 'Trabajo'];
?>
    <section class="<?php echo s($gtotCard); ?>" data-gtot-historial="1">
        <?php echo $gtotTitulo('Historial', 'Historial de la orden', 'Todo lo que ha pasado en la orden, con fecha, hora y quién: escritorio, app móvil y portal del cliente.'); ?>
        <?php if ($gtotEdit): ?>
            <form data-guia="ot-hist-nota" <?php echo $gtotHx('historial', 'nota_guardar'); ?> class="grid grid-cols-1 md:grid-cols-6 gap-2 items-end">
                <?php echo $gtotHidden; ?>
                <div class="md:col-span-4"><label class="<?php echo s($gtotLabel); ?>" for="gtot-nota-texto">Añadir nota</label><input id="gtot-nota-texto" name="nota" required maxlength="2000" placeholder="Llamó el cliente, se le explicó…" class="<?php echo s($gtotInput); ?>"></div>
                <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-nota-vis">Quién la ve</label><select id="gtot-nota-vis" name="publica" class="<?php echo s($gtotSelect); ?>"><option value="0">Solo el taller</option><option value="1">También el cliente</option></select></div>
                <div><button type="submit" class="<?php echo s($gtotBtn); ?>">Añadir</button></div>
            </form>
        <?php endif; ?>
        <?php if ($gtmPers !== []): ?>
            <details data-guia="ot-hist-personas" class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
                <summary class="cursor-pointer label-mono text-[10px] text-secondary">Resumen por persona (<?php echo count($gtmPers); ?>)</summary>
                <div class="overflow-x-auto mt-2"><table class="w-full text-xs">
                    <thead><tr class="label-mono text-[9px] text-secondary text-left"><th class="py-1 pr-3">Persona</th><th class="py-1 pr-3">Acciones</th><th class="py-1 pr-3">Tiempo fichado</th><th class="py-1">Última actuación</th></tr></thead>
                    <tbody class="divide-y divide-secondary/10"><?php foreach ($gtmPers as $p): ?><tr><td class="py-1.5 pr-3 text-primary font-semibold"><?php echo s((string) $p['usuario']); ?></td><td class="py-1.5 pr-3"><?php echo (int) $p['acciones']; ?></td><td class="py-1.5 pr-3"><?php echo s(gtot_minutos_texto((int) $p['minutos'])); ?></td><td class="py-1.5"><?php echo s(gtot_fecha((string) $p['ultima'])); ?></td></tr><?php endforeach; ?></tbody>
                </table></div>
            </details>
        <?php endif; ?>
        <div data-guia="ot-hist-filtros" class="flex flex-wrap gap-2 ui-selectable-track" role="group" aria-label="Filtrar el historial">
            <?php foreach ($gtotGrupos as $k => $l): ?>
                <button type="button" data-gtot-hist-filtro="<?php echo s($k); ?>" <?php echo ui_selected_attribute($k === 'todo', 'pressed'); ?> class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> <?php echo s(ui_selectable_classes('segment')); ?>"><?php echo s($l); ?></button>
            <?php endforeach; ?>
        </div>
        <?php if ($gtotCrono === []): ?><p class="text-xs text-secondary">Sin movimientos.</p><?php else: ?>
            <ol data-guia="ot-hist-lista" class="relative border-l border-secondary/20 ml-2 space-y-4 max-h-[640px] overflow-y-auto pr-2">
                <?php foreach ($gtotCrono as $c): ?>
                    <li class="ml-4" data-gtot-hist-grupo="<?php echo s($c['grupo']); ?>">
                        <span class="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full <?php echo $c['grupo'] === 'fases' ? 'bg-tertiary' : ($c['grupo'] === 'notas' ? 'bg-amber-500' : 'bg-secondary/50'); ?>"></span>
                        <p class="text-sm font-semibold text-primary"><?php echo s($c['titulo']); ?></p>
                        <?php if (trim((string) $c['detalle']) !== ''): ?><p class="text-xs text-secondary whitespace-pre-line"><?php echo s((string) $c['detalle']); ?></p><?php endif; ?>
                        <p class="label-mono text-[9px] text-secondary"><?php echo s(gtot_fecha($c['at'])); ?> · <?php echo s($c['usuario'] !== '' ? $c['usuario'] : 'Sistema'); ?> · <?php echo s($c['canal']); ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
    <script data-fragment-script="gtot-orden-historial">
    (() => {
        const box = document.querySelector('[data-gtot-historial="1"]');
        if (!box || box.dataset.gtotBound === '1') return;
        box.dataset.gtotBound = '1';
        box.addEventListener('click', (ev) => {
            const b = ev.target instanceof Element ? ev.target.closest('[data-gtot-hist-filtro]') : null;
            if (!b) return;
            const g = b.getAttribute('data-gtot-hist-filtro');
            box.querySelectorAll('[data-gtot-hist-filtro]').forEach((x) => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
            box.querySelectorAll('[data-gtot-hist-grupo]').forEach((li) => { li.hidden = g !== 'todo' && li.getAttribute('data-gtot-hist-grupo') !== g; });
        });
    })();
    </script>
<?php endif; ?>
</div>
<?php endforeach; ?>
<?php if ($gtotSeccionPedida !== '' && $gtotSeccionPedida !== $gtotTab && ($gtotTabs[$gtotTab]['secciones'][0] ?? '') !== $gtotSeccionPedida): ?>
<script data-fragment-script="gtot-orden-seccion">(() => { const el = document.getElementById(<?php echo json_encode('gtot-sec-' . $gtotSeccionPedida); ?>); if (el) setTimeout(() => el.scrollIntoView({ block: 'start' }), 60); })();</script>
<?php endif; ?>

<?php if ($gtotEdit): ?>
    <?php // Ventana: cambiar de fase ?>
    <div id="gtot-modal-fase-<?php echo $gtotId; ?>" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="gtot-modal-fase-title-<?php echo $gtotId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="core-pines-modal__eyebrow">Flujo operativo</p><h3 id="gtot-modal-fase-title-<?php echo $gtotId; ?>" class="core-pines-modal__title">Cambiar fase</h3>
                        <p class="core-pines-modal__description">Ahora en «<?php echo s(gtot_fase_label($pdo, $gtotFase)); ?>». Al avanzar se comprueban las reglas de la fase; para volver atrás indica el motivo.</p></div>
                    <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                </header>
                <form <?php echo $gtotHx($gtotTab, 'cambiar_fase'); ?> class="core-pines-modal__form">
                    <?php echo $gtotHidden; ?>
                    <div class="core-pines-modal__body space-y-4 p-5">
                        <div class="core-pines-modal__field ui-field-block"><label class="<?php echo s($gtotLabel); ?>" for="gtot-fase-dest">Nueva fase</label>
                            <select id="gtot-fase-dest" name="fase" class="core-pines-modal__input <?php echo s($gtotSelect); ?>">
                                <?php foreach ($gtotFaseSlugs as $i => $slug):
                                    $reqs = $gtotRequisitos[$slug] ?? [];
                                    $falla = array_filter($reqs, static fn ($r) => !$r['ok']) !== [] && $i > $gtotFaseIdx;
                                ?>
                                    <option value="<?php echo s($slug); ?>" <?php echo $slug === $gtotFase ? 'disabled' : ''; ?> <?php echo $slug === $gtotSiguiente ? 'selected' : ''; ?>>
                                        <?php echo $i < $gtotFaseIdx ? '← ' : ($i === $gtotFaseIdx ? '● ' : '→ '); ?><?php echo s((string) $gtotFases[$slug]['label']); ?><?php echo $falla ? ' (bloqueada)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select></div>
                        <?php foreach ($gtotFaseSlugs as $i => $slug): if ($i <= $gtotFaseIdx || ($gtotRequisitos[$slug] ?? []) === []) { continue; } ?>
                            <div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2" data-gtot-req="<?php echo s($slug); ?>" <?php echo $slug === $gtotSiguiente ? '' : 'hidden'; ?>>
                                <p class="label-mono text-[9px] text-secondary mb-1">Requisitos de «<?php echo s((string) $gtotFases[$slug]['label']); ?>»</p>
                                <?php foreach ($gtotRequisitos[$slug] as $r): ?><p class="text-xs <?php echo $r['ok'] ? 'text-emerald-700' : 'text-red-700'; ?>"><?php echo $r['ok'] ? '✓' : '✗'; ?> <?php echo s($r['texto']); ?></p><?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                        <div class="core-pines-modal__field ui-field-block"><label class="<?php echo s($gtotLabel); ?>" for="gtot-fase-nota">Nota (obligatoria al retroceder)</label><textarea id="gtot-fase-nota" name="nota" rows="2" class="core-pines-modal__input <?php echo s($gtotArea); ?>"></textarea></div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button>
                        <button type="submit" class="core-pines-modal__primary-action">Cambiar fase</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <?php // Ventana: pausar ?>
    <div id="gtot-modal-pausa-<?php echo $gtotId; ?>" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="gtot-modal-pausa-title-<?php echo $gtotId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="core-pines-modal__eyebrow">Flujo operativo</p><h3 id="gtot-modal-pausa-title-<?php echo $gtotId; ?>" class="core-pines-modal__title">Pausar la orden</h3>
                        <p class="core-pines-modal__description">«Espera de pieza» pone la orden en Espera Piezas y avisa al cliente.</p></div>
                    <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                </header>
                <form <?php echo $gtotHx($gtotTab, 'pausar'); ?> class="core-pines-modal__form">
                    <?php echo $gtotHidden; ?>
                    <div class="core-pines-modal__body space-y-4 p-5">
                        <div class="core-pines-modal__field ui-field-block"><label class="<?php echo s($gtotLabel); ?>" for="gtot-pausa-causa">Causa</label>
                            <select id="gtot-pausa-causa" name="causa" required class="core-pines-modal__input <?php echo s($gtotSelect); ?>"><?php foreach ($gtotCausas as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
                        <div class="core-pines-modal__field ui-field-block"><label class="<?php echo s($gtotLabel); ?>" for="gtot-pausa-nota">Detalle</label><textarea id="gtot-pausa-nota" name="nota" rows="2" class="core-pines-modal__input <?php echo s($gtotArea); ?>"></textarea></div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button>
                        <button type="submit" class="core-pines-modal__primary-action">Pausar</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <?php // Ventana: reanudar ?>
    <div id="gtot-modal-reanudar-<?php echo $gtotId; ?>" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="gtot-modal-reanudar-title-<?php echo $gtotId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><p class="core-pines-modal__eyebrow">Flujo operativo</p><h3 id="gtot-modal-reanudar-title-<?php echo $gtotId; ?>" class="core-pines-modal__title">Reanudar la orden</h3></div>
                    <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                </header>
                <form <?php echo $gtotHx($gtotTab, 'reanudar'); ?> class="core-pines-modal__form">
                    <?php echo $gtotHidden; ?>
                    <div class="core-pines-modal__body space-y-4 p-5">
                        <div class="core-pines-modal__field ui-field-block"><label class="<?php echo s($gtotLabel); ?>" for="gtot-reanudar-nota">Nota</label><textarea id="gtot-reanudar-nota" name="nota" rows="2" placeholder="Ej. Pieza recibida" class="core-pines-modal__input <?php echo s($gtotArea); ?>"></textarea></div>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button>
                        <button type="submit" class="core-pines-modal__primary-action">Reanudar</button>
                    </footer>
                </form>
            </section>
        </div>
    </div>
<?php endif; ?>
</div>
<?php if ($gtotTab === 'entrega'): ?><script src="<?php echo s(app_path('assets/vendor/signature_pad/signature_pad.umd.min.js?v=1')); ?>"></script><?php endif; ?>
<script data-fragment-script="gtot-orden-runtime">
(() => {
    const root = document.querySelector('[data-gtot-orden="<?php echo $gtotId; ?>"]');
    if (!root || root.dataset.gtotBound === '1') return;
    root.dataset.gtotBound = '1';
    if (window.CorePines && typeof window.CorePines.mountModals === 'function') window.CorePines.mountModals(root);

    const abrir = (modal) => {
        if (!modal) return;
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal(modal, { initialFocus: 'select, textarea' });
            return;
        }
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
    };
    const cerrar = (modal) => {
        if (!modal) return;
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
            window.CorePines.closeModal(modal);
            return;
        }
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
    };
    root.addEventListener('click', (ev) => {
        const t = ev.target instanceof Element ? ev.target : null;
        const opener = t ? t.closest('[data-gtot-open]') : null;
        if (opener) {
            abrir(document.getElementById(opener.getAttribute('data-gtot-open') || ''));
            return;
        }
        if (!window.CorePines || typeof window.CorePines.openModal !== 'function') {
            const closer = t ? t.closest('[data-core-pines-modal-close], [data-core-pines-modal-backdrop]') : null;
            if (closer) cerrar(closer.closest('[data-core-pines-modal-root]'));
        }
    });

    // Requisitos de la fase elegida en la ventana de cambio de fase
    const selFase = root.querySelector('#gtot-fase-dest');
    if (selFase) {
        const pintar = () => root.querySelectorAll('[data-gtot-req]').forEach((el) => { el.hidden = el.getAttribute('data-gtot-req') !== selFase.value; });
        selFase.addEventListener('change', pintar);
        pintar();
    }

    // Firmas de cierre
    // La librería del recuadro (signature_pad) llega por <script src> y, al entrar navegando por el CRM (htmx),
    // puede tardar más que este script: se espera a que esté (hasta 15 s) antes de activar el recuadro.
    const conFirma = (cb) => { if (window.SignaturePad) { cb(); return; } let n = 0; const t = setInterval(() => { if (window.SignaturePad) { clearInterval(t); cb(); } else if (++n > 150) { clearInterval(t); } }, 100); };
    conFirma(() => root.querySelectorAll('[data-gtot-firma]').forEach((box) => {
        if (box.dataset.gtotFirmaLista === '1') return;
        box.dataset.gtotFirmaLista = '1';
        const canvas = box.querySelector('[data-gtot-firma-canvas]');
        const campo = box.getAttribute('data-gtot-firma') || '';
        const hidden = box.querySelector('input[name="' + campo + '"]');
        const borrar = box.querySelector('input[name="' + campo + '_borrar"]');
        if (!(canvas instanceof HTMLCanvasElement) || !hidden) return;
        // Mismo tamaño para las dos firmas (el del recuadro en pantalla) y sin pad.addEventListener:
        // la versión de signature_pad que trae el CRM no lo tiene (TypeError que cortaba la firma del taller).
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        const rect = canvas.getBoundingClientRect();
        canvas.width = Math.max(1, Math.floor(rect.width * ratio));
        canvas.height = Math.max(1, Math.floor(rect.height * ratio));
        canvas.getContext('2d')?.scale(ratio, ratio);
        let pad;
        try { pad = new window.SignaturePad(canvas, { backgroundColor: 'rgb(255,255,255)', penColor: 'rgb(15,23,42)' }); } catch (e) { return; }
        const sync = () => { hidden.value = pad.isEmpty() ? '' : pad.toDataURL('image/png'); if (borrar && !pad.isEmpty()) borrar.value = '0'; };
        ['pointerup', 'mouseup', 'touchend', 'mouseleave'].forEach((t) => canvas.addEventListener(t, () => setTimeout(sync, 0)));
        const form = box.closest('form');
        form?.addEventListener('submit', sync, true);
        form?.addEventListener('htmx:configRequest', (ev) => { sync(); if (ev.detail && ev.detail.parameters) { ev.detail.parameters[campo] = hidden.value; } });
        box.querySelector('[data-gtot-firma-limpiar]')?.addEventListener('click', () => { pad.clear(); hidden.value = ''; if (borrar) borrar.value = '1'; });
    }));
})();
</script>
<script data-fragment-script="gtot-orden-medios">
(() => {
    // Medios de la orden (biblioteca del CRM), el mismo selector que tenía la ficha del taller.
    const openMediaBtn = document.getElementById('gt-open-media');
    if (!openMediaBtn || openMediaBtn.dataset.gtMediaBound === '1') return;
    openMediaBtn.dataset.gtMediaBound = '1';
    openMediaBtn.addEventListener('click', () => {
        if (typeof window.coreOpenMediaPicker === 'function') {
            window.coreOpenMediaPicker({
                entityType: 'work_order',
                entityId: <?php echo (int) $gtotId; ?>,
                contextTitle: <?php echo json_encode('Orden de taller ' . $gtotNumero, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>,
                targetInputId: '',
                targetLabelId: ''
            });
            return;
        }
        if (window.CorePines?.toast) {
            window.CorePines.toast({ type: 'error', message: 'No se pudo abrir Medios en este momento.' });
        }
    });
})();
</script>
<?php if (is_file(dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php')) { include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; } ?>
<template data-gtdoc-hoja="orden"><?php echo gtdoc_html_orden($pdo, $gtotId); ?></template>
<?php require_once __DIR__ . '/../lib/resguardo.php'; ?>
<template data-gtdoc-hoja="resguardo"><?php echo gtres_cuerpo($pdo, $gtotId); ?></template>
<template data-gtdoc-hoja="resguardo_firmar"><?php echo gtres_cuerpo($pdo, $gtotId, true); ?></template>
<template data-gtdoc-hoja="presupuesto"><?php echo gtdoc_html_presupuesto($pdo, $gtotId); ?></template>
<script data-fragment-script="gtot-orden-imprimir">
(() => {
    // Hoja de la orden y presupuesto: ventana aparte lista para imprimir o guardar en PDF.
    const root = document.querySelector('[data-gtot-orden="<?php echo (int) $gtotId; ?>"]')?.parentElement || document;
    // Guarda con versión: la shell del CRM no se recarga al navegar (se retira el manejador anterior).
    if (window.__gtdocPrintBound === '3') return;
    if (typeof window.__gtdocPrintOff === 'function') window.__gtdocPrintOff();
    window.__gtdocPrintBound = '3';
    const imprimirHoja = (ev) => {
        const b = ev.target instanceof Element ? ev.target.closest('[data-gtdoc-imprimir]') : null;
        if (!b) return;
        const tpl = document.querySelector('template[data-gtdoc-hoja="' + b.getAttribute('data-gtdoc-imprimir') + '"]');
        const w = window.open('', '_blank');
        if (!tpl || !w) return;
        // Sin etiqueta de título literal: htmx toma el primer título que haya en la
        // respuesta (aunque esté dentro de un script) y lo pondría en la pestaña.
        // El resguardo de entrada trae su propio estilo; la hoja de la orden y el presupuesto usan el común.
        const estilo = String(b.getAttribute('data-gtdoc-imprimir')).startsWith('resguardo') ? '' : '<style><?php echo gtdoc_css(); ?></style>';
        w.document.write('<!doctype html><html lang="es"><head><meta charset="utf-8">' + estilo + '</head><body style="margin:0">' + tpl.innerHTML + '</body></html>');
        w.document.close();
        w.document.title = ({ orden: 'Orden de reparación', resguardo: 'Resguardo de entrada', resguardo_firmar: 'Resguardo de entrada' })[b.getAttribute('data-gtdoc-imprimir')] || 'Presupuesto';
        w.focus();
        setTimeout(() => w.print(), 300);
    };
    document.addEventListener('click', imprimirHoja);
    window.__gtdocPrintOff = () => document.removeEventListener('click', imprimirHoja);
})();
</script>
