<?php
/**
 * App móvil del taller (1.8.0).
 *
 * Inicio: escanear la etiqueta QR del vehículo (cámara de la app, o la cámara
 * normal del móvil que abre este mismo enlace), teclear el código / nº de orden /
 * matrícula, el trabajo en marcha y «mis órdenes».
 * Orden: todo el flujo desde el móvil con la misma lógica que la ficha del
 * escritorio. Cada bloque se muestra solo si el grupo tiene su permiso
 * (gtm_movil.<capacidad>, ver lib/movil.php) y todo queda registrado con el usuario.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/movil.php';
require_once __DIR__ . '/../lib/cierre.php';

gtm_ensure_schema($pdo);
gtcie_ensure_schema($pdo);

$gtmUid = (int) ($GLOBALS['current_user_id'] ?? 0);
$gtmOk = null;
$gtmError = null;
$gtmMensaje = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtmOk = ($module_action_result['ok'] ?? false) === true;
    $gtmError = $module_action_result['error'] ?? null;
    $gtmMensaje = (string) ($module_action_result['message'] ?? '');
}
$gtmPuede = static fn (string $cap): bool => gtm_puede($pdo, $cap);

// Lo escaneado (?c=) o tecleado (?q=) → orden.
$gtmId = (int) ($_GET['id'] ?? $_POST['work_order_id'] ?? 0);
$gtmEntrada = trim((string) ($_GET['c'] ?? $_GET['q'] ?? ''));
$gtmEscaneo = isset($_GET['c']);
if ($gtmId <= 0 && $gtmEntrada !== '') {
    if (!$gtmPuede('escanear')) {
        $gtmError = gtm_sin_permiso('escanear')['error'];
    } else {
        $gtmId = gtm_buscar($pdo, $gtmEntrada);
        if ($gtmId <= 0) {
            $gtmError = 'No hay ninguna orden con «' . mb_substr($gtmEntrada, 0, 60) . '». Revisa el código de la etiqueta, el nº de orden o la matrícula.';
        }
    }
}

$gtmSec = (string) ($_GET['sec'] ?? $_POST['sec'] ?? '');
$gtmBtn = ui_button_classes('primary', 'md') . ' inline-flex items-center justify-center gap-2 min-h-11';
$gtmBtn2 = ui_button_classes('secondary', 'md') . ' inline-flex items-center justify-center gap-2 min-h-11';
$gtmLabel = 'block ' . ui_field_label_classes('sm');
$gtmInput = ui_field_classes('text');
$gtmSelect = ui_field_classes('select');
$gtmArea = ui_field_classes('textarea');
$gtmCard = 'bg-surface rounded-lg border border-secondary/10 p-4 space-y-3';
$gtmNav = static function (string $params): string {
    return 'href="' . s('admin.php?view=gtm_movil' . $params) . '" hx-get="' . s('router.php?view=gtm_movil' . $params) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s('admin.php?view=gtm_movil' . $params) . '"';
};
$gtmForm = static function (int $id, string $op, string $sec, bool $ficheros = false): string {
    $url = 'router.php?view=gtm_movil&id=' . $id . '&sec=' . $sec . '&action=mov_' . $op;
    return 'method="post" action="' . s($url) . '" hx-post="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s('admin.php?view=gtm_movil&id=' . $id . '&sec=' . $sec) . '"'
        . ($ficheros ? ' enctype="multipart/form-data" hx-encoding="multipart/form-data"' : '') . ' hx-disabled-elt="find button[type=submit]"';
};
$gtmFecha = static fn ($v, bool $hora = true): string => gtot_fecha(is_string($v) ? $v : null, $hora);
$gtmAbierto = $gtmUid > 0 ? gtm_tiempo_abierto($pdo, $gtmUid) : null;
?>
<div class="max-w-2xl mx-auto space-y-4 pb-24" data-gtm-app<?php echo $gtmId <= 0 && (string) ($_GET['escanear'] ?? '') === '1' && $gtmError === null && $gtmPuede('escanear') ? ' data-gtm-auto-escanear' : ''; ?>>
    <?php if ($gtmOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtmMensaje !== '' ? $gtmMensaje : 'Hecho.'); ?>"><p class="text-sm text-emerald-700" data-feedback-text="1"><?php echo s($gtmMensaje !== '' ? $gtmMensaje : 'Hecho.'); ?></p></div>
    <?php endif; ?>
    <?php if ($gtmError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtmError); ?>"><p class="text-sm text-red-700" data-feedback-text="1"><?php echo s((string) $gtmError); ?></p></div>
    <?php endif; ?>

    <?php if ($gtmAbierto !== null && (int) $gtmAbierto['work_order_id'] !== $gtmId): ?>
        <a <?php echo $gtmNav('&id=' . (int) $gtmAbierto['work_order_id'] . '&sec=tiempo'); ?> class="flex items-center gap-3 rounded-lg border border-tertiary/30 bg-tertiary/10 px-4 py-3">
            <i <?php echo core_icon_attrs('timer', 'h-5 w-5 text-tertiary'); ?>></i>
            <span class="text-sm text-primary">Tienes un trabajo en marcha desde las <?php echo s(date('H:i', strtotime((string) $gtmAbierto['inicio']))); ?><?php echo (string) ($gtmAbierto['concepto'] ?? '') !== '' ? ' · ' . s((string) $gtmAbierto['concepto']) : ''; ?>. Toca para ir a la orden.</span>
        </a>
    <?php endif; ?>

<?php if ($gtmId <= 0):
    /* ============================ INICIO ============================ */
    $gtmMias = [];
    $gtmOtras = [];
    try {
        [$gtpSql, $gtpParams] = gt_perm_filtro_asignadas($pdo, 'o');
        $st = $pdo->prepare("SELECT o.id, o.priority, o.promised_delivery_at, o.assigned_user_id, v.plate, v.brand, v.model, u.name AS responsable, f.fase, f.pausada, e.codigo
                             FROM mod_gt_work_orders o
                             INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                             LEFT JOIN users u ON u.id = o.assigned_user_id
                             LEFT JOIN mod_gt_ot_ordenes f ON f.work_order_id = o.id
                             LEFT JOIN mod_gt_etiquetas e ON e.work_order_id = o.id
                             WHERE o.status <> 'entregado'" . ($gtpSql !== '' ? ' AND ' . $gtpSql : '') . "
                             ORDER BY CASE o.priority WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 ELSE 2 END, o.promised_delivery_at IS NULL, o.promised_delivery_at, o.id DESC LIMIT 120");
        $st->execute($gtpParams);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            if ((int) $r['assigned_user_id'] === $gtmUid) {
                $gtmMias[] = $r;
            } else {
                $gtmOtras[] = $r;
            }
        }
    } catch (Throwable $e) {
        error_log('[gestion_taller] gtm_movil inicio: ' . $e->getMessage());
    }
    $gtmTarjeta = static function (array $r) use ($pdo, $gtmNav): string {
        $fase = (string) ($r['fase'] ?? '') !== '' ? gtot_fase_label($pdo, (string) $r['fase']) : '';
        return '<a ' . $gtmNav('&id=' . (int) $r['id']) . ' class="flex items-center justify-between gap-3 rounded-lg border border-secondary/10 bg-surface px-4 py-3 active:bg-secondary/10">'
            . '<span class="min-w-0"><span class="block font-display font-bold text-primary tracking-wide">' . s((string) $r['plate']) . '</span>'
            . '<span class="block text-xs text-secondary truncate">' . s(trim((string) $r['brand'] . ' ' . (string) $r['model'])) . ((string) ($r['responsable'] ?? '') !== '' ? ' · ' . s((string) $r['responsable']) : '') . '</span></span>'
            . '<span class="text-right shrink-0"><span class="block label-mono text-[10px] text-tertiary">' . s($fase) . ((int) ($r['pausada'] ?? 0) === 1 ? ' · en pausa' : '') . '</span>'
            . '<span class="block label-mono text-[10px] text-secondary">' . s(gt_priority_label((string) $r['priority'])) . '</span></span></a>';
    };
    ?>
    <div class="<?php echo s($gtmCard); ?>" data-guia="movil-inicio">
        <div class="flex items-start justify-between gap-2"><div><p class="label-mono text-[10px] text-secondary">Taller · App móvil</p><h2 class="font-display font-bold text-primary uppercase tracking-tight text-lg">Escanea el vehículo</h2><p class="text-xs text-secondary mt-1">Apunta a la etiqueta QR pegada en el vehículo. También sirve la cámara normal del móvil.</p></div><div class="shrink-0"><?php require_once __DIR__ . '/../lib/guia.php'; echo gt_guia_boton('gtm_movil'); ?></div></div>
        <?php if ($gtmPuede('escanear')): ?>
            <button type="button" data-gtm-escanear data-guia="movil-escanear" class="<?php echo s($gtmBtn); ?> w-full text-base"><i <?php echo core_icon_attrs('scan-line', 'h-5 w-5'); ?>></i>Escanear etiqueta</button>
            <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false" class="flex gap-2" data-guia="movil-buscar">
                <input type="hidden" name="view" value="gtm_movil">
                <label class="sr-only" for="gtm-q">Código, nº de orden o matrícula</label>
                <input id="gtm-q" type="text" name="q" autocomplete="off" autocapitalize="characters" placeholder="Código, nº de orden o matrícula" class="<?php echo s($gtmInput); ?> flex-1 min-h-11">
                <button type="submit" class="<?php echo s($gtmBtn2); ?>">Buscar</button>
            </form>
        <?php else: ?>
            <p class="text-sm text-secondary">Tu grupo no tiene el permiso de escanear o buscar vehículos. Abre tus órdenes desde la lista.</p>
        <?php endif; ?>
    </div>

    <div class="space-y-2" data-guia="movil-mis-ordenes">
        <p class="label-mono text-[10px] text-secondary">Mis órdenes (<?php echo count($gtmMias); ?>)</p>
        <?php if ($gtmMias === []): ?><p class="text-sm text-secondary">No tienes órdenes asignadas.</p><?php endif; ?>
        <?php foreach ($gtmMias as $r) { echo $gtmTarjeta($r); } ?>
    </div>
    <?php if ($gtmOtras !== []): ?>
        <details class="space-y-2">
            <summary class="label-mono text-[10px] text-secondary cursor-pointer py-2">Resto del taller (<?php echo count($gtmOtras); ?>)</summary>
            <div class="space-y-2 pt-2"><?php foreach ($gtmOtras as $r) { echo $gtmTarjeta($r); } ?></div>
        </details>
    <?php endif; ?>

<?php else:
    /* ============================ ORDEN ============================ */
    $gtmDatos = gtot_cargar($pdo, $gtmId);
    if ($gtmDatos === null): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="text-sm text-red-700">No se encontró la orden.</p></div>
        <a <?php echo $gtmNav(''); ?> class="<?php echo s($gtmBtn2); ?> w-full">Volver al inicio</a>
    <?php elseif (!gt_perm_puede_orden($pdo, $gtmId)): ?>
        <?php echo gt_perm_aviso_orden(); ?>
        <a <?php echo $gtmNav(''); ?> class="<?php echo s($gtmBtn2); ?> w-full">Volver al inicio</a>
    <?php else:
        $o = $gtmDatos['orden'];
        $fl = $gtmDatos['flujo'];
        if ($gtmEscaneo && $gtmPuede('escanear')) {
            // Un escaneo por persona y orden cada 10 minutos (recargar la página no cuenta).
            try {
                $ya = $pdo->prepare("SELECT COUNT(*) FROM mod_gt_movimientos WHERE work_order_id = ? AND user_id = ? AND accion = 'escaneo' AND created_at >= ?");
                $ya->execute([$gtmId, $gtmUid, date('Y-m-d H:i:s', time() - 600)]);
                if ((int) $ya->fetchColumn() === 0) {
                    gtm_registrar($pdo, $gtmId, $gtmUid ?: null, 'escaneo', 'Escaneó el vehículo', 'Fase: ' . gtot_fase_label($pdo, (string) $fl['fase']), 'escaneo');
                }
            } catch (Throwable $e) {
            }
        }
        $gtmFases = gtot_fases($pdo);
        $gtmSlugs = array_keys($gtmFases);
        $gtmIdx = gtot_fase_indice($pdo, (string) $fl['fase']);
        // Sugerencia: la primera fase que cambia el estado del taller (Recibido → Pendiente no
        // es trabajo) y nunca la final: la entrega se hace en la ficha › Cierre.
        $gtmSig = gtm_fase_sugerida($pdo, (string) $fl['fase']);
        $gtmFinal = '';
        foreach ($gtmFases as $gtmSlugF => $gtmF) {
            if (!empty($gtmF['final'])) {
                $gtmFinal = (string) $gtmSlugF;
            }
        }
        $gtmReq = gtot_requisitos($pdo, $gtmId, $fl);
        $gtmCerrada = (string) $o['status'] === 'entregado';
        // Lista para entregar (Facturación) o entregada: el trabajo de taller ya terminó, no se ficha.
        $gtmTrabajoTerminado = in_array((string) $o['status'], ['listo_entrega', 'entregado'], true);
        $gtmPausada = (int) ($fl['pausada'] ?? 0) === 1 && !$gtmCerrada;
        $gtmCodigo = gtm_codigo_orden($pdo, $gtmId);
        $gtmNumero = '#' . $gtmId;
        if (is_file(__DIR__ . '/../lib/facturacion.php')) {
            require_once __DIR__ . '/../lib/facturacion.php';
            $gtmNumero = gtf_numero($pdo, $gtmId);
        }
        $gtmMio = (int) ($o['assigned_user_id'] ?? 0) === $gtmUid && $gtmUid > 0;
        $gtmEnMarcha = $gtmAbierto !== null && (int) $gtmAbierto['work_order_id'] === $gtmId ? $gtmAbierto : null;
        $gtmTareas = gtot_tareas($pdo, $gtmId);
        $gtmPiezas = gtot_piezas($pdo, $gtmId);
        $gtmHidden = '<input type="hidden" name="work_order_id" value="' . $gtmId . '">';
        $gtmAjApp = gtm_etiqueta_ajustes($pdo);
        // Sin ?sec= se abre la sección de la fase actual (Diagnosis, Reparación → tareas, Control).
        $gtmSecDefecto = $gtmSec === '' ? gtm_seccion_de_fase($pdo, (string) $fl['fase']) : '';
        $gtmAbrir = static fn (string $sec): string => $gtmSec === $sec ? ' open' : ($gtmSecDefecto === $sec ? ' open data-gtm-sec-defecto' : '');
        // Enlace a una pestaña de la ficha completa (donde se resuelve lo que la app no hace).
        $gtmFicha = static function (string $tab) use ($gtmId): string {
            $q = 'view=gtot_orden&id=' . $gtmId . '&tab=' . $tab;
            return 'href="' . s('admin.php?' . $q) . '" hx-get="' . s('router.php?' . $q) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s('admin.php?' . $q) . '"';
        };
        $gtmDonde = static function (array $rq) use ($gtmFicha): string {
            $regla = (string) ($rq['regla'] ?? '');
            if ($regla === 'autorizacion') {
                return 'La registra recepción en <a ' . $gtmFicha('autorizacion') . ' class="underline text-tertiary">Ficha completa › Autorización</a>';
            }
            if ($regla === 'factura') {
                return 'Se registra en <a ' . $gtmFicha('cierre') . ' class="underline text-tertiary">Ficha completa › Cierre</a>';
            }
            if ($regla === 'terminado') {
                return 'Se resuelve aquí: <a href="#gtm-sec-tareas" data-gtm-abrir="tareas" class="underline text-tertiary">Tareas</a>, <a href="#gtm-sec-piezas" data-gtm-abrir="piezas" class="underline text-tertiary">Piezas</a> y <a href="#gtm-sec-checklist" data-gtm-abrir="checklist" class="underline text-tertiary">Control final</a>';
            }
            return '';
        };
        $gtmEtiquetaOk = $gtmPuede('etiqueta') && (!function_exists('gt_perm_tiene') || gt_perm_tiene($pdo, 'gtm_etiqueta.ver'));
        $gtmSeccion = static function (string $sec, string $icono, string $titulo, string $resumen = '') use ($gtmAbrir): string {
            return '<details class="bg-surface rounded-lg border border-secondary/10 group" id="gtm-sec-' . $sec . '"' . $gtmAbrir($sec) . '>'
                . '<summary class="flex items-center gap-3 px-4 py-3 cursor-pointer min-h-12 list-none"><i ' . core_icon_attrs($icono, 'h-5 w-5 text-tertiary') . '></i>'
                . '<span class="flex-1 font-display font-bold text-primary uppercase tracking-tight text-sm">' . s($titulo) . '</span>'
                . ($resumen !== '' ? '<span class="label-mono text-[10px] text-secondary">' . s($resumen) . '</span>' : '') . '</summary><div class="px-4 pb-4 space-y-3">';
        };
        $gtmFinSeccion = '</div></details>';
        $gtmMat = trim((string) $o['plate']);
        ?>
        <div class="flex items-center justify-between gap-2">
            <a <?php echo $gtmNav(''); ?> class="inline-flex items-center gap-1 label-mono text-[10px] text-secondary min-h-11"><i <?php echo core_icon_attrs('arrow-left', 'h-4 w-4'); ?>></i>Inicio</a>
            <div class="flex items-center gap-2"><?php require_once __DIR__ . '/../lib/guia.php'; echo gt_guia_boton('gtm_movil'); ?>
            <?php if ($gtmPuede('escanear')): ?><button type="button" data-gtm-escanear data-guia="movil-escanear" class="<?php echo s($gtmBtn2); ?>"><i <?php echo core_icon_attrs('scan-line', 'h-4 w-4'); ?>></i>Escanear otro</button><?php endif; ?></div>
        </div>

        <div class="<?php echo s($gtmCard); ?>" data-guia="movil-orden">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="label-mono text-[10px] text-secondary"><?php echo s($gtmNumero); ?> · <?php echo s(gtm_codigo_mostrar($gtmCodigo)); ?></p>
                    <h2 class="font-display font-bold text-primary text-2xl tracking-wide"><?php echo s($gtmMat); ?></h2>
                    <p class="text-sm text-secondary"><?php echo s(trim((string) $o['brand'] . ' ' . (string) $o['model'] . ' ' . (string) ($o['model_year'] ?? ''))); ?> · <?php echo s((string) $o['client_name']); ?></p>
                </div>
                <div class="text-right shrink-0">
                    <p class="label-mono text-[10px] text-tertiary"><?php echo s(gtot_fase_label($pdo, (string) $fl['fase'])); ?></p>
                    <p class="label-mono text-[10px] text-secondary"><?php echo s(gt_priority_label((string) $o['priority'])); ?></p>
                    <?php if ($gtmPausada): ?><p class="label-mono text-[10px] text-amber-700">En pausa</p><?php endif; ?>
                    <?php if ($gtmCerrada): ?><p class="label-mono text-[10px] text-secondary">Entregada</p><?php endif; ?>
                </div>
            </div>
            <p class="text-xs text-secondary">Responsable: <strong class="text-primary"><?php echo s((string) ($o['assigned_user_name'] ?? '') !== '' ? (string) $o['assigned_user_name'] : 'sin asignar'); ?></strong><?php if ((string) ($o['promised_delivery_at'] ?? '') !== ''): ?> · Entrega: <?php echo s($gtmFecha($o['promised_delivery_at'])); ?><?php endif; ?> · En fase desde <?php echo s($gtmFecha($fl['fase_desde'] ?? '')); ?></p>
            <?php if ((string) ($o['piezas_sustituidas'] ?? 'entregar') !== 'renuncia'): ?><p class="text-xs text-amber-700"><i <?php echo core_icon_attrs('package-open', 'h-3.5 w-3.5 inline'); ?>></i> Guarda las piezas sustituidas: se entregan al cliente.</p><?php endif; ?>
            <?php if ((string) ($o['presupuesto_opcion'] ?? '') === 'renuncia'): ?><p class="text-xs text-secondary">El cliente renunció por escrito al presupuesto previo.</p><?php elseif ((string) ($o['presupuesto_opcion'] ?? '') === 'limite'): ?><p class="text-xs text-secondary">Autorizado sin nuevo presupuesto hasta <?php echo s(number_format((float) ($o['presupuesto_limite'] ?? 0), 2, ',', '.')); ?> €.</p><?php endif; ?>
            <?php if (trim((string) ($o['breakdown_reason'] ?? '')) !== ''): ?><p class="text-sm text-primary border-l-2 border-tertiary/40 pl-3"><?php echo nl2br(s((string) $o['breakdown_reason'])); ?></p><?php endif; ?>
            <div class="grid grid-cols-2 gap-2" data-guia="movil-acciones">
                <?php if (!$gtmCerrada && !$gtmMio && $gtmPuede('asignarse')): ?>
                    <form <?php echo $gtmForm($gtmId, 'asignarme', 'tiempo'); ?>><?php echo $gtmHidden; ?><button type="submit" class="<?php echo s($gtmBtn2); ?> w-full"><i <?php echo core_icon_attrs('user-check', 'h-4 w-4'); ?>></i>Tomar la orden</button></form>
                <?php endif; ?>
                <?php if ($gtmPuede('tiempo')): ?>
                    <?php if ($gtmEnMarcha !== null): ?>
                        <a href="#gtm-sec-tiempo" data-gtm-abrir="tiempo" class="<?php echo s($gtmBtn); ?> w-full"><i <?php echo core_icon_attrs('square', 'h-4 w-4'); ?>></i>Terminar trabajo</a>
                    <?php elseif (!$gtmTrabajoTerminado): ?>
                        <?php /* Un solo formulario de «Empezar trabajo»: el de la sección Tiempo (con qué vas a hacer y tarea). */ ?>
                        <a href="#gtm-sec-tiempo" data-gtm-abrir="tiempo" class="<?php echo s($gtmBtn); ?> w-full"><i <?php echo core_icon_attrs('play', 'h-4 w-4'); ?>></i>Empezar trabajo</a>
                    <?php endif; ?>
                <?php endif; ?>
                <a href="<?php echo s('admin.php?view=gtot_orden&id=' . $gtmId); ?>" hx-get="<?php echo s('router.php?view=gtot_orden&id=' . $gtmId); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=gtot_orden&id=' . $gtmId); ?>" data-guia="movil-ficha" class="<?php echo s($gtmBtn2); ?> w-full"><i <?php echo core_icon_attrs('monitor', 'h-4 w-4'); ?>></i>Ficha completa</a>
            </div>
        </div>

        <?php /* ---------------- Avance y fase ---------------- */ ?>
        <?php if ($gtmPuede('avance') || $gtmPuede('fase') || $gtmPuede('pausar')): ?>
            <?php echo $gtmSeccion('avance', 'route', 'Avance y fase', ($gtmIdx + 1) . ' de ' . count($gtmSlugs)); ?>
                <?php if ($gtmPuede('avance')): ?>
                    <ol class="space-y-1">
                        <?php foreach ($gtmSlugs as $i => $slug): $f = $gtmFases[$slug]; ?>
                            <li class="flex items-center gap-2 text-sm <?php echo $i === $gtmIdx ? 'text-primary font-bold' : ($i < $gtmIdx ? 'text-secondary line-through' : 'text-secondary'); ?>">
                                <span class="inline-flex h-6 w-6 items-center justify-center rounded-full border <?php echo $i === $gtmIdx ? 'border-tertiary bg-tertiary/15 text-tertiary' : 'border-secondary/20'; ?> text-[11px]"><?php echo $i + 1; ?></span>
                                <?php echo s((string) $f['label']); ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
                <?php if (($gtmPuede('avance') || $gtmPuede('fase')) && $gtmSig !== '' && ($gtmReq[$gtmSig] ?? []) !== []): ?>
                    <div class="rounded-md bg-secondary/5 px-3 py-2 space-y-1">
                        <p class="label-mono text-[10px] text-secondary">Para pasar a «<?php echo s(gtot_fase_label($pdo, $gtmSig)); ?>»</p>
                        <?php foreach ($gtmReq[$gtmSig] as $rq): ?>
                            <p class="text-xs <?php echo $rq['ok'] ? 'text-emerald-700' : 'text-amber-700'; ?>"><?php echo $rq['ok'] ? '✓' : '•'; ?> <?php echo s((string) $rq['texto']); ?></p>
                            <?php if (!$rq['ok'] && $gtmDonde($rq) !== ''): ?><p class="text-xs text-secondary pl-3" data-gtm-donde="<?php echo s((string) $rq['regla']); ?>"><?php echo $gtmDonde($rq); ?></p><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if (!$gtmCerrada && $gtmPuede('fase')): ?>
                    <?php if ($gtmSig !== '' && !$gtmPausada): ?>
                        <form <?php echo $gtmForm($gtmId, 'fase', 'avance'); ?>><?php echo $gtmHidden; ?><input type="hidden" name="fase" value="<?php echo s($gtmSig); ?>"><button type="submit" class="<?php echo s($gtmBtn); ?> w-full"><i <?php echo core_icon_attrs('arrow-right', 'h-4 w-4'); ?>></i>Pasar a «<?php echo s(gtot_fase_label($pdo, $gtmSig)); ?>»</button></form>
                    <?php endif; ?>
                    <?php if ($gtmFinal !== ''): ?>
                        <p class="text-xs text-secondary" data-gtm-entrega>La entrega se hace en la <a <?php echo $gtmFicha('cierre'); ?> class="underline text-tertiary">ficha completa › Cierre</a> (firmas y datos de entrega).</p>
                    <?php endif; ?>
                    <details>
                        <summary class="label-mono text-[10px] text-secondary cursor-pointer py-2">Otra fase o volver atrás</summary>
                        <form <?php echo $gtmForm($gtmId, 'fase', 'avance'); ?> class="space-y-2 pt-2"><?php echo $gtmHidden; ?>
                            <label class="<?php echo s($gtmLabel); ?>" for="gtm-fase">Fase</label>
                            <select id="gtm-fase" name="fase" class="<?php echo s($gtmSelect); ?> min-h-11"><?php foreach ($gtmSlugs as $slug): if ($slug === $gtmFinal) { continue; } ?><option value="<?php echo s($slug); ?>"<?php echo $slug === (string) $fl['fase'] ? ' selected' : ''; ?>><?php echo s(gtot_fase_label($pdo, $slug)); ?></option><?php endforeach; ?></select>
                            <label class="<?php echo s($gtmLabel); ?>" for="gtm-fase-nota">Motivo (obligatorio si vuelves atrás)</label>
                            <input id="gtm-fase-nota" type="text" name="nota" maxlength="500" class="<?php echo s($gtmInput); ?> min-h-11">
                            <button type="submit" class="<?php echo s($gtmBtn2); ?> w-full">Cambiar fase</button>
                        </form>
                    </details>
                <?php endif; ?>
                <?php if (!$gtmCerrada && $gtmPuede('pausar')): ?>
                    <?php if ($gtmPausada): ?>
                        <p class="text-xs text-amber-700">En pausa: <?php echo s(gtot_causas_pausa()[(string) ($fl['pausa_causa'] ?? '')] ?? ''); ?> <?php echo s((string) ($fl['pausa_nota'] ?? '')); ?></p>
                        <form <?php echo $gtmForm($gtmId, 'reanudar', 'avance'); ?> class="space-y-2"><?php echo $gtmHidden; ?><input type="text" name="nota" maxlength="500" placeholder="Nota (opcional)" aria-label="Nota al reanudar" class="<?php echo s($gtmInput); ?> min-h-11"><button type="submit" class="<?php echo s($gtmBtn2); ?> w-full"><i <?php echo core_icon_attrs('play', 'h-4 w-4'); ?>></i>Reanudar</button></form>
                    <?php else: ?>
                        <details>
                            <summary class="label-mono text-[10px] text-secondary cursor-pointer py-2">Pausar la orden</summary>
                            <form <?php echo $gtmForm($gtmId, 'pausar', 'avance'); ?> class="space-y-2 pt-2"><?php echo $gtmHidden; ?>
                                <label class="<?php echo s($gtmLabel); ?>" for="gtm-causa">Causa</label>
                                <select id="gtm-causa" name="causa" class="<?php echo s($gtmSelect); ?> min-h-11"><?php foreach (gtot_causas_pausa() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select>
                                <input type="text" name="nota" maxlength="500" placeholder="Detalle" aria-label="Detalle de la pausa" class="<?php echo s($gtmInput); ?> min-h-11">
                                <button type="submit" class="<?php echo s($gtmBtn2); ?> w-full"><i <?php echo core_icon_attrs('pause', 'h-4 w-4'); ?>></i>Pausar</button>
                            </form>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Tiempo ---------------- */ ?>
        <?php if ($gtmPuede('tiempo')): $gtmTiempos = gtm_tiempos_orden($pdo, $gtmId); $gtmTotalMin = array_sum(array_map(static fn ($t) => (int) ($t['minutos'] ?? 0), $gtmTiempos)); ?>
            <?php echo $gtmSeccion('tiempo', 'timer', 'Mi tiempo de trabajo', $gtmEnMarcha !== null ? 'en marcha' : ($gtmTotalMin > 0 ? $gtmTotalMin . ' min en la orden' : '')); ?>
                <?php if ($gtmEnMarcha !== null): ?>
                    <p class="text-sm text-primary">Trabajando desde las <strong><?php echo s(date('H:i', strtotime((string) $gtmEnMarcha['inicio']))); ?></strong><?php echo (string) ($gtmEnMarcha['concepto'] ?? '') !== '' ? ' · ' . s((string) $gtmEnMarcha['concepto']) : ''; ?> <span data-gtm-crono="<?php echo s((string) strtotime((string) $gtmEnMarcha['inicio'])); ?>" class="label-mono text-[10px] text-tertiary"></span></p>
                    <form <?php echo $gtmForm($gtmId, 'tiempo_parar', 'tiempo'); ?> class="space-y-2"><?php echo $gtmHidden; ?>
                        <?php if ($gtmAjApp['imputar_tiempo']): /* Lo decide Config Taller: no se pregunta. */ ?>
                            <input type="hidden" name="imputar" value="1"><p class="text-xs text-secondary">El tiempo pasa a mano de obra (lo decide Config Taller).</p>
                        <?php else: ?>
                            <label class="flex items-center gap-2 text-sm text-primary min-h-11"><input type="checkbox" name="imputar" value="1"> Pasar el tiempo a mano de obra</label>
                        <?php endif; ?>
                        <?php if ((int) ($gtmEnMarcha['tarea_id'] ?? 0) > 0): ?><label class="flex items-center gap-2 text-sm text-primary min-h-11"><input type="checkbox" name="tarea_hecha" value="1"> Dar la tarea por hecha</label><?php endif; ?>
                        <button type="submit" class="<?php echo s($gtmBtn); ?> w-full"><i <?php echo core_icon_attrs('square', 'h-4 w-4'); ?>></i>Terminar trabajo</button>
                    </form>
                <?php elseif ($gtmTrabajoTerminado): ?>
                    <p class="text-sm text-secondary" data-gtm-trabajo-terminado="1">El trabajo de taller está terminado (orden lista para entregar): ya no se ficha tiempo.</p>
                <?php else: ?>
                    <form <?php echo $gtmForm($gtmId, 'tiempo_iniciar', 'tiempo'); ?> class="space-y-2"><?php echo $gtmHidden; ?>
                        <label class="<?php echo s($gtmLabel); ?>" for="gtm-t-concepto">¿Qué vas a hacer?</label>
                        <input id="gtm-t-concepto" type="text" name="concepto" maxlength="180" placeholder="Ej.: desmontar embrague" class="<?php echo s($gtmInput); ?> min-h-11">
                        <?php $gtmTareasAbiertas = array_filter($gtmTareas, static fn ($t) => in_array((string) $t['estado'], ['pendiente', 'en_curso'], true)); if ($gtmTareasAbiertas !== []): ?>
                            <label class="<?php echo s($gtmLabel); ?>" for="gtm-t-tarea">Tarea (opcional)</label>
                            <select id="gtm-t-tarea" name="tarea_id" class="<?php echo s($gtmSelect); ?> min-h-11"><option value="0">Sin tarea</option><?php foreach ($gtmTareasAbiertas as $t): ?><option value="<?php echo (int) $t['id']; ?>"><?php echo s((string) $t['operacion']); ?></option><?php endforeach; ?></select>
                        <?php endif; ?>
                        <button type="submit" class="<?php echo s($gtmBtn); ?> w-full"><i <?php echo core_icon_attrs('play', 'h-4 w-4'); ?>></i>Empezar trabajo</button>
                    </form>
                <?php endif; ?>
                <?php if ($gtmTiempos !== []): ?>
                    <ul class="divide-y divide-secondary/10 text-xs">
                        <?php foreach (array_slice($gtmTiempos, 0, 20) as $t): ?>
                            <li class="py-1.5 flex justify-between gap-2"><span class="text-primary"><?php echo s((string) ($t['usuario'] ?? '')); ?> · <?php echo s((string) ($t['concepto'] ?: ($t['operacion'] ?? 'Trabajo'))); ?></span><span class="text-secondary shrink-0"><?php echo s($gtmFecha($t['inicio'])); ?> · <?php echo $t['fin'] === null ? 'en marcha' : (int) $t['minutos'] . ' min'; ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Tareas ---------------- */ ?>
        <?php if ($gtmPuede('tareas')): $gtmHechas = count(array_filter($gtmTareas, static fn ($t) => (string) $t['estado'] === 'hecha')); ?>
            <?php echo $gtmSeccion('tareas', 'list-checks', 'Tareas', $gtmHechas . '/' . count($gtmTareas)); ?>
                <?php foreach ($gtmTareas as $t): $te = (string) $t['estado']; ?>
                    <div class="rounded-md border border-secondary/10 px-3 py-2 space-y-2">
                        <p class="text-sm <?php echo $te === 'hecha' ? 'text-secondary line-through' : 'text-primary'; ?>"><?php echo s((string) $t['operacion']); ?></p>
                        <p class="label-mono text-[10px] text-secondary"><?php echo s(gtot_tarea_estados()[$te] ?? $te); ?><?php echo (string) ($t['responsable_nombre'] ?? '') !== '' ? ' · ' . s((string) $t['responsable_nombre']) : ''; ?><?php echo (int) ($t['minutos_reales'] ?? 0) > 0 ? ' · ' . (int) $t['minutos_reales'] . ' min' : ''; ?></p>
                        <?php if (!$gtmCerrada): ?>
                            <div class="flex flex-wrap gap-2">
                                <?php if ($te === 'pendiente' && !$gtmTrabajoTerminado && $gtmPuede('tiempo') && (int) ($gtmEnMarcha['tarea_id'] ?? 0) !== (int) $t['id']): /* Empezar = fichar tiempo con esta tarea (la pasa a en curso). */ ?>
                                    <form <?php echo $gtmForm($gtmId, 'tiempo_iniciar', 'tiempo'); ?>><?php echo $gtmHidden; ?><input type="hidden" name="tarea_id" value="<?php echo (int) $t['id']; ?>"><button type="submit" class="<?php echo s($gtmBtn); ?>"><i <?php echo core_icon_attrs('play', 'h-4 w-4'); ?>></i>Empezar</button></form>
                                <?php endif; ?>
                                <?php foreach (['en_curso' => 'En curso', 'hecha' => 'Hecha', 'pendiente' => 'Pendiente'] as $k => $l): if ($k === $te || ($k === 'en_curso' && $te === 'pendiente' && $gtmPuede('tiempo'))) { continue; } ?>
                                    <form <?php echo $gtmForm($gtmId, 'tarea_estado', 'tareas'); ?>><?php echo $gtmHidden; ?><input type="hidden" name="tarea_id" value="<?php echo (int) $t['id']; ?>"><input type="hidden" name="estado" value="<?php echo s($k); ?>"><button type="submit" class="<?php echo s($gtmBtn2); ?>"><?php echo s($l); ?></button></form>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$gtmCerrada): ?>
                    <form <?php echo $gtmForm($gtmId, 'tarea_nueva', 'tareas'); ?> class="space-y-2"><?php echo $gtmHidden; ?>
                        <label class="<?php echo s($gtmLabel); ?>" for="gtm-tarea-op">Nueva tarea</label>
                        <input id="gtm-tarea-op" type="text" name="operacion" maxlength="180" required class="<?php echo s($gtmInput); ?> min-h-11">
                        <div class="grid grid-cols-2 gap-2">
                            <input type="number" name="minutos_previstos" min="0" step="5" placeholder="Min. previstos" aria-label="Minutos previstos" class="<?php echo s($gtmInput); ?> min-h-11">
                            <label class="flex items-center gap-2 text-sm text-primary min-h-11"><input type="checkbox" name="para_mi" value="1" checked> Para mí</label>
                        </div>
                        <button type="submit" class="<?php echo s($gtmBtn2); ?> w-full"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Añadir tarea</button>
                    </form>
                <?php endif; ?>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Diagnosis ---------------- */ ?>
        <?php if ($gtmPuede('diagnosis')): ?>
            <?php echo $gtmSeccion('diagnosis', 'stethoscope', 'Diagnosis y causa', trim((string) ($fl['diag_causa'] ?? '')) !== '' ? 'causa registrada' : ''); ?>
                <form <?php echo $gtmForm($gtmId, 'diagnosis', 'diagnosis'); ?> class="space-y-2"><?php echo $gtmHidden; ?>
                    <?php foreach (['diag_codigos' => 'Códigos de avería', 'diag_pruebas' => 'Pruebas realizadas', 'diag_mediciones' => 'Mediciones', 'diag_hipotesis' => 'Hipótesis', 'diag_causa' => 'Causa de la avería'] as $k => $l): ?>
                        <label class="<?php echo s($gtmLabel); ?>" for="gtm-<?php echo s($k); ?>"><?php echo s($l); ?></label>
                        <textarea id="gtm-<?php echo s($k); ?>" name="<?php echo s($k); ?>" rows="2" maxlength="4000" class="<?php echo s($gtmArea); ?>"<?php echo $gtmCerrada ? ' disabled' : ''; ?>><?php echo s((string) ($fl[$k] ?? '')); ?></textarea>
                    <?php endforeach; ?>
                    <?php if (!$gtmCerrada): ?><button type="submit" class="<?php echo s($gtmBtn2); ?> w-full">Guardar diagnosis</button><?php endif; ?>
                </form>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Piezas ---------------- */ ?>
        <?php if ($gtmPuede('piezas_anadir') || $gtmPuede('piezas_pedir') || $gtmPuede('piezas_montar')):
            $gtmTipo = gt_vehicle_tipo_de_orden($pdo, $gtmId);
            $gtmCat = array_values(array_filter(gtcat_opciones($pdo, 1500), static fn ($p) => gtcat_compatible($p, $gtmTipo)));
            $gtmPend = count(array_filter($gtmPiezas, static fn ($p) => in_array((string) ($p['supply_status'] ?? ''), ['to_order', 'ordered'], true)));
            $gtmCatSelect = static function (string $id) use ($gtmCat, $gtmSelect): string {
                $h = '<select id="' . s($id) . '" name="cat_pieza_id" data-core-select data-core-select-placeholder="Buscar por referencia o nombre" class="' . s($gtmSelect) . ' min-h-11"><option value="0">Pieza escrita a mano</option>';
                foreach ($gtmCat as $p) {
                    $h .= '<option value="' . (int) $p['id'] . '">' . s((string) $p['referencia'] . ' · ' . (string) $p['nombre'] . ((int) $p['es_servicio'] === 1 ? '' : ' · stock ' . gtinv_cant($p['stock_actual']))) . '</option>';
                }
                return $h . '</select>';
            };
            ?>
            <?php echo $gtmSeccion('piezas', 'package', 'Piezas', count($gtmPiezas) . ($gtmPend > 0 ? ' · ' . $gtmPend . ' pendientes' : '')); ?>
                <?php foreach ($gtmPiezas as $p): $sup = (string) ($p['supply_status'] ?? 'stock'); ?>
                    <div class="rounded-md border border-secondary/10 px-3 py-2 space-y-2">
                        <p class="text-sm text-primary"><?php echo s((string) $p['part_name']); ?> <span class="text-secondary">× <?php echo s(gtinv_cant($p['quantity'])); ?></span></p>
                        <p class="label-mono text-[10px] text-secondary"><?php echo s(gt_part_supply_status_label($sup)); ?><?php echo (string) ($p['numero_pedido'] ?? '') !== '' ? ' · pedido ' . s((string) $p['numero_pedido']) : ''; ?></p>
                        <?php if (!$gtmCerrada && $gtmPuede('piezas_montar') && !in_array($sup, ['installed', 'cancelled'], true)): ?>
                            <div class="flex flex-wrap gap-2">
                                <?php if (!in_array($sup, ['to_order', 'ordered'], true)): ?>
                                    <form <?php echo $gtmForm($gtmId, 'pieza_estado', 'piezas'); ?>><?php echo $gtmHidden; ?><input type="hidden" name="part_id" value="<?php echo (int) $p['id']; ?>"><input type="hidden" name="estado" value="consumida"><button type="submit" class="<?php echo s($gtmBtn2); ?>"><i <?php echo core_icon_attrs('wrench', 'h-4 w-4'); ?>></i>Montada</button></form>
                                <?php endif; ?>
                                <form <?php echo $gtmForm($gtmId, 'pieza_estado', 'piezas'); ?>><?php echo $gtmHidden; ?><input type="hidden" name="part_id" value="<?php echo (int) $p['id']; ?>"><input type="hidden" name="estado" value="devuelta"><button type="submit" class="<?php echo s($gtmBtn2); ?>">No se usa / devolver</button></form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$gtmCerrada && $gtmPuede('piezas_anadir')): ?>
                    <details class="rounded-md border border-secondary/10 px-3 py-2">
                        <summary class="label-mono text-[10px] text-tertiary cursor-pointer py-1">Añadir pieza del almacén</summary>
                        <form <?php echo $gtmForm($gtmId, 'pieza_anadir', 'piezas'); ?> class="space-y-2 pt-2"><?php echo $gtmHidden; ?>
                            <label class="<?php echo s($gtmLabel); ?>" for="gtm-pa-cat">Pieza</label>
                            <?php echo $gtmCatSelect('gtm-pa-cat'); ?>
                            <input type="text" name="part_name" maxlength="180" placeholder="…o escríbela" aria-label="Nombre de la pieza" class="<?php echo s($gtmInput); ?> min-h-11">
                            <div class="grid grid-cols-2 gap-2">
                                <input type="number" name="quantity" value="1" min="0.001" step="any" required aria-label="Cantidad" class="<?php echo s($gtmInput); ?> min-h-11">
                                <label class="flex items-center gap-2 text-sm text-primary min-h-11"><input type="checkbox" name="montada" value="1" checked> Ya montada</label>
                            </div>
                            <input type="text" name="supply_notes" maxlength="500" placeholder="Nota (opcional)" aria-label="Nota de la pieza" class="<?php echo s($gtmInput); ?> min-h-11">
                            <button type="submit" class="<?php echo s($gtmBtn2); ?> w-full"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Añadir</button>
                        </form>
                    </details>
                <?php endif; ?>
                <?php if (!$gtmCerrada && $gtmPuede('piezas_pedir')): ?>
                    <details class="rounded-md border border-secondary/10 px-3 py-2">
                        <summary class="label-mono text-[10px] text-tertiary cursor-pointer py-1">Pedir una pieza que no hay</summary>
                        <form <?php echo $gtmForm($gtmId, 'pieza_pedir', 'piezas'); ?> class="space-y-2 pt-2"><?php echo $gtmHidden; ?>
                            <label class="<?php echo s($gtmLabel); ?>" for="gtm-pp-cat">Pieza</label>
                            <?php echo $gtmCatSelect('gtm-pp-cat'); ?>
                            <input type="text" name="part_name" maxlength="180" placeholder="…o escríbela (referencia, marca)" aria-label="Nombre de la pieza" class="<?php echo s($gtmInput); ?> min-h-11">
                            <input type="number" name="quantity" value="1" min="0.001" step="any" required aria-label="Cantidad" class="<?php echo s($gtmInput); ?> min-h-11">
                            <input type="text" name="supply_notes" maxlength="500" placeholder="Urgencia, proveedor preferido…" aria-label="Nota del pedido" class="<?php echo s($gtmInput); ?> min-h-11">
                            <button type="submit" class="<?php echo s($gtmBtn2); ?> w-full"><i <?php echo core_icon_attrs('shopping-cart', 'h-4 w-4'); ?>></i>Pedir</button>
                        </form>
                    </details>
                <?php endif; ?>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Fotos ---------------- */ ?>
        <?php if ($gtmPuede('fotos')): $gtmDocs = gtot_documentos($pdo, $gtmId); $gtmArea = gtm_area_de_fase($pdo, (string) $fl['fase']); ?>
            <?php echo $gtmSeccion('fotos', 'camera', 'Fotos y documentos', (string) count($gtmDocs)); ?>
                <form <?php echo $gtmForm($gtmId, 'foto', 'fotos', true); ?> class="space-y-2"><?php echo $gtmHidden; ?>
                    <label class="<?php echo s($gtmBtn); ?> w-full cursor-pointer"><i <?php echo core_icon_attrs('camera', 'h-5 w-5'); ?>></i><span data-gtm-fotos-txt>Hacer o elegir fotos</span><input type="file" name="fotos[]" accept="image/*,video/*,application/pdf" capture="environment" multiple class="sr-only" data-gtm-fotos></label>
                    <select name="area" aria-label="Apartado" class="<?php echo s($gtmSelect); ?> min-h-11"><?php foreach (gtot_documento_areas() as $k => $l): ?><option value="<?php echo s($k); ?>"<?php echo $k === $gtmArea ? ' selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?></select>
                    <input type="text" name="nota" maxlength="500" placeholder="Qué se ve (opcional)" aria-label="Descripción de las fotos" class="<?php echo s($gtmInput); ?> min-h-11">
                    <button type="submit" class="<?php echo s($gtmBtn2); ?> w-full">Subir</button>
                </form>
                <?php if ($gtmDocs !== []): ?>
                    <ul class="text-xs divide-y divide-secondary/10"><?php foreach (array_slice($gtmDocs, 0, 12) as $d): ?><li class="py-1.5 flex justify-between gap-2"><span class="text-primary truncate"><?php echo s((string) $d['nombre']); ?></span><span class="text-secondary shrink-0"><?php echo s((string) ($d['user_nombre'] ?? '')); ?> · <?php echo s($gtmFecha($d['created_at'])); ?></span></li><?php endforeach; ?></ul>
                <?php endif; ?>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Notas ---------------- */ ?>
        <?php if ($gtmPuede('notas')): ?>
            <?php echo $gtmSeccion('notas', 'sticky-note', 'Notas'); ?>
                <form <?php echo $gtmForm($gtmId, 'nota', 'notas'); ?> class="space-y-2"><?php echo $gtmHidden; ?>
                    <label class="<?php echo s($gtmLabel); ?>" for="gtm-nota">Nota</label>
                    <textarea id="gtm-nota" name="nota" rows="3" required maxlength="4000" class="<?php echo s($gtmArea); ?>"></textarea>
                    <label class="flex items-center gap-2 text-sm text-primary min-h-11"><input type="checkbox" name="publica" value="1"> Que la vea el cliente en el seguimiento</label>
                    <button type="submit" class="<?php echo s($gtmBtn2); ?> w-full">Guardar nota</button>
                </form>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Control final ---------------- */ ?>
        <?php if ($gtmPuede('checklist')): $gtmCheck = gtot_checklist($pdo, $gtmId, gtot_ajustes($pdo)); $gtmCheckOk = count(array_filter($gtmCheck, static fn ($c) => in_array((string) $c['estado'], ['ok', 'na'], true))); ?>
            <?php echo $gtmSeccion('checklist', 'clipboard-check', 'Control final', $gtmCheckOk . '/' . count($gtmCheck)); ?>
                <?php foreach ($gtmCheck as $c): $ce = (string) $c['estado']; ?>
                    <div class="rounded-md border border-secondary/10 px-3 py-2 space-y-2">
                        <p class="text-sm text-primary"><?php echo s((string) $c['etiqueta']); ?> <span class="label-mono text-[10px] <?php echo $ce === 'ok' ? 'text-emerald-700' : ($ce === 'ko' ? 'text-red-700' : 'text-secondary'); ?>"><?php echo s(gtot_checklist_estados()[$ce] ?? $ce); ?></span></p>
                        <?php if (!$gtmCerrada): ?>
                            <div class="grid grid-cols-2 gap-2">
                                <?php foreach (['ok' => 'Correcto', 'na' => 'No aplica'] as $k => $l): ?>
                                    <form <?php echo $gtmForm($gtmId, 'checklist', 'checklist'); ?>><?php echo $gtmHidden; ?><input type="hidden" name="item_id" value="<?php echo (int) $c['id']; ?>"><input type="hidden" name="estado" value="<?php echo s($k); ?>"><button type="submit" class="<?php echo s($k === $ce ? $gtmBtn : $gtmBtn2); ?> w-full px-2"><?php echo s($l); ?></button></form>
                                <?php endforeach; ?>
                            </div>
                            <?php /* «Mal» exige decir qué está mal (queda en la nota del punto). */ ?>
                            <form <?php echo $gtmForm($gtmId, 'checklist', 'checklist'); ?> class="flex gap-2"><?php echo $gtmHidden; ?><input type="hidden" name="item_id" value="<?php echo (int) $c['id']; ?>"><input type="hidden" name="estado" value="ko">
                                <input type="text" name="nota" required maxlength="255" placeholder="Qué está mal" aria-label="Qué está mal en «<?php echo s((string) $c['etiqueta']); ?>»" value="<?php echo $ce === 'ko' ? s((string) ($c['nota'] ?? '')) : ''; ?>" class="<?php echo s($gtmInput); ?> flex-1 min-h-11">
                                <button type="submit" class="<?php echo s($ce === 'ko' ? $gtmBtn : $gtmBtn2); ?> px-2">Mal</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Cliente ---------------- */ ?>
        <?php if ($gtmPuede('cliente')): ?>
            <?php echo $gtmSeccion('cliente', 'message-square', 'Lo que dice el cliente'); ?>
                <?php if (trim((string) ($fl['sintomas'] ?? '')) !== ''): ?><p class="text-xs text-secondary">Síntomas: <span class="text-primary"><?php echo s((string) $fl['sintomas']); ?></span></p><?php endif; ?>
                <?php if (trim((string) ($fl['trabajos_solicitados'] ?? '')) !== ''): ?><p class="text-xs text-secondary">Trabajos pedidos: <span class="text-primary"><?php echo s((string) $fl['trabajos_solicitados']); ?></span></p><?php endif; ?>
                <?php foreach (array_slice(gtot_comunicaciones($pdo, $gtmId), 0, 5) as $c): ?>
                    <p class="text-xs border-l-2 border-secondary/20 pl-2"><span class="label-mono text-[10px] text-secondary"><?php echo s($gtmFecha($c['fecha'] ?? '')); ?> · <?php echo s(gtot_canales()[(string) $c['canal']] ?? ''); ?><?php echo (int) ($c['es_acuerdo'] ?? 0) === 1 ? ' · acuerdo' : ''; ?></span><br><span class="text-primary"><?php echo s((string) $c['resumen']); ?></span></p>
                <?php endforeach; ?>
                <form <?php echo $gtmForm($gtmId, 'cliente', 'cliente'); ?> class="space-y-2"><?php echo $gtmHidden; ?>
                    <label class="<?php echo s($gtmLabel); ?>" for="gtm-cli-canal">Cómo lo ha dicho</label>
                    <select id="gtm-cli-canal" name="canal" class="<?php echo s($gtmSelect); ?> min-h-11"><?php foreach (['presencial', 'llamada', 'whatsapp', 'email', 'sms', 'otro'] as $k): ?><option value="<?php echo s($k); ?>"><?php echo s(gtot_canales()[$k]); ?></option><?php endforeach; ?></select>
                    <label class="<?php echo s($gtmLabel); ?>" for="gtm-cli-res">Qué ha dicho</label>
                    <textarea id="gtm-cli-res" name="resumen" rows="3" required maxlength="4000" class="<?php echo s($gtmArea); ?>"></textarea>
                    <label class="flex items-center gap-2 text-sm text-primary min-h-11"><input type="checkbox" name="es_acuerdo" value="1"> Es un acuerdo (queda anotado; la autorización formal se registra en la ficha)</label>
                    <button type="submit" class="<?php echo s($gtmBtn2); ?> w-full">Guardar</button>
                </form>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Actividad ---------------- */ ?>
        <?php if ($gtmPuede('avance')): $gtmAct = gtm_actividad($pdo, $gtmId, 150); $gtmPers = gtm_resumen_personas($pdo, $gtmId, $gtmAct); ?>
            <?php echo $gtmSeccion('actividad', 'history', 'Quién ha hecho qué', count($gtmAct) . ' movimientos'); ?>
                <?php if ($gtmPers !== []): ?>
                    <div class="grid grid-cols-1 gap-1">
                        <?php foreach ($gtmPers as $p): ?><p class="text-xs text-secondary"><strong class="text-primary"><?php echo s((string) $p['usuario']); ?></strong> · <?php echo (int) $p['acciones']; ?> acciones<?php echo (int) $p['minutos'] > 0 ? ' · ' . (int) $p['minutos'] . ' min trabajados' : ''; ?> · última <?php echo s($gtmFecha($p['ultima'])); ?></p><?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <ol class="space-y-2">
                    <?php foreach ($gtmAct as $a): ?>
                        <li class="border-l-2 border-secondary/20 pl-3">
                            <p class="label-mono text-[10px] text-secondary"><?php echo s($gtmFecha($a['at'])); ?> · <?php echo s($a['usuario'] !== '' ? $a['usuario'] : 'Sistema / cliente'); ?> · <?php echo s($a['canal']); ?></p>
                            <p class="text-sm text-primary"><?php echo s($a['titulo']); ?></p>
                            <?php if ($a['detalle'] !== ''): ?><p class="text-xs text-secondary"><?php echo s(mb_substr($a['detalle'], 0, 300)); ?></p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php echo $gtmFinSeccion; ?>
        <?php endif; ?>

        <?php /* ---------------- Etiqueta ---------------- */ ?>
        <?php if ($gtmEtiquetaOk): /* Hace falta la función de la app Y poder ver la pantalla de etiquetas. */ ?>
            <a href="<?php echo s('admin.php?view=gtm_etiqueta&id=' . $gtmId . '&desde=movil'); ?>" hx-get="<?php echo s('router.php?view=gtm_etiqueta&id=' . $gtmId . '&desde=movil'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=gtm_etiqueta&id=' . $gtmId . '&desde=movil'); ?>" data-guia="movil-etiqueta" class="<?php echo s($gtmBtn2); ?> w-full"><i <?php echo core_icon_attrs('qr-code', 'h-4 w-4'); ?>></i>Etiqueta</a>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>

    <?php
    // Lector QR (a pantalla completa). Al abrirse se mueve a <body> para que ningún contenedor del CRM lo recorte.
    $gtmZxing = function_exists('app_path') ? app_path('assets/vendor/zxing/index.min.js?v=1') : 'assets/vendor/zxing/index.min.js?v=1';
    ?>
    <style>[data-gtm-lector][hidden]{display:none!important}</style>
    <div data-gtm-lector hidden role="dialog" aria-modal="true" aria-label="Lector de etiquetas QR" class="fixed inset-0 flex flex-col bg-surface" style="z-index:2147483000;padding-top:env(safe-area-inset-top);padding-bottom:env(safe-area-inset-bottom)">
        <div class="flex items-center justify-between gap-2 px-4 py-2">
            <span class="label-mono text-[11px] text-secondary">Escanear etiqueta</span>
            <div class="flex items-center gap-2">
                <button type="button" data-gtm-linterna hidden aria-pressed="false" class="<?php echo s($gtmBtn2); ?>"><i <?php echo core_icon_attrs('flashlight', 'h-4 w-4'); ?>></i>Linterna</button>
                <button type="button" data-gtm-camara-cambiar hidden class="<?php echo s($gtmBtn2); ?>"><i <?php echo core_icon_attrs('switch-camera', 'h-4 w-4'); ?>></i>Cámara</button>
                <button type="button" data-gtm-cerrar class="<?php echo s($gtmBtn2); ?>"><i <?php echo core_icon_attrs('x', 'h-4 w-4'); ?>></i>Cerrar</button>
            </div>
        </div>
        <div class="flex-1 relative overflow-hidden bg-secondary/20">
            <video data-gtm-video playsinline webkit-playsinline muted autoplay disablepictureinpicture class="absolute inset-0 h-full w-full object-cover"></video>
            <div class="absolute rounded-xl border-4 border-tertiary pointer-events-none" style="left:50%;top:50%;width:62vmin;height:62vmin;transform:translate(-50%,-50%)"></div>
        </div>
        <div class="px-4 py-3 space-y-2">
            <p data-gtm-lector-msg role="status" aria-live="polite" class="text-center text-sm text-primary">Abriendo la cámara…</p>
            <p data-gtm-lector-ayuda hidden class="text-xs text-secondary"></p>
            <button type="button" data-gtm-reintentar hidden class="<?php echo s($gtmBtn); ?> w-full">Reintentar</button>
            <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false" class="flex gap-2">
                <input type="hidden" name="view" value="gtm_movil">
                <label class="sr-only" for="gtm-lector-q">Código, nº de orden o matrícula</label>
                <input id="gtm-lector-q" type="text" name="q" autocomplete="off" autocapitalize="characters" enterkeyhint="go" placeholder="…o teclea el código de la etiqueta" class="<?php echo s($gtmInput); ?> flex-1 min-h-11">
                <button type="submit" class="<?php echo s($gtmBtn2); ?>">Buscar</button>
            </form>
        </div>
    </div>
</div>
<script data-fragment-script="gtm-movil">
(() => {
    /*
     * Lector QR de la app. Motores, del más rápido al de reserva:
     *   1. BarcodeDetector nativo (Android Chrome) si reconoce qr_code;
     *   2. jsQR del módulo (acción mov_lector_js), el que ya lee en iPhone/Safari;
     *   3. ZXing: vendor del core y, si falta, jsdelivr/unpkg (como el escáner de Inventario).
     * El motor se precarga al pintar la vista; el toque en «Escanear» llama a getUserMedia sin
     * esperas previas (iOS exige el gesto). Cámara trasera, enfoque continuo y linterna si la
     * pista lo admite; lectura alterna fotograma completo / recorte central (QR pequeños o
     * lejanos); antirrebote; la cámara se libera al leer, al cerrar, al navegar y al ocultar.
     * Estado único en window: los oyentes se enlazan una sola vez aunque htmx repinte la vista.
     */
    const G = window.__gtmLector || (window.__gtmLector = { enlazado: false, gen: 0, stream: null, lector: null, video: null, motorP: null, jsqrP: null, zxingP: null, timer: 0, raf: 0, ultimo: '', ultimoAt: 0, navegando: false, reanudar: false, audio: null, camaras: [], linterna: false, t0: 0, overflow: '' });
    G.cfg = { jsqr: 'router.php?view=gtm_movil&action=mov_lector_js', zxing: [<?php echo json_encode($gtmZxing, JSON_UNESCAPED_SLASHES); ?>, 'https://cdn.jsdelivr.net/npm/@zxing/library@0.21.3/umd/index.min.js', 'https://unpkg.com/@zxing/library@0.21.3/umd/index.min.js'] };

    if (!G.enlazado) {
        G.enlazado = true;
        const ls = (k, v) => { try { if (v === undefined) return localStorage.getItem(k) || ''; if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) {} return ''; };
        const cargar = (src, listo, ms = 12000) => new Promise((ok, ko) => {
            if (listo()) return ok();
            const s = document.createElement('script');
            const fin = (bien) => { clearTimeout(t); s.onload = s.onerror = null; if (bien && listo()) ok(); else { s.remove(); ko(new Error(src)); } };
            const t = setTimeout(() => fin(false), ms);
            s.src = src; s.async = true; s.onload = () => fin(true); s.onerror = () => fin(false);
            document.head.appendChild(s);
        });
        const zxingListo = () => !!(window.ZXing && window.ZXing.QRCodeReader && window.ZXing.HTMLCanvasElementLuminanceSource && window.ZXing.HybridBinarizer && window.ZXing.BinaryBitmap);
        const cargarJsQR = () => G.jsqrP || (G.jsqrP = cargar(G.cfg.jsqr, () => typeof window.jsQR === 'function').catch((e) => { G.jsqrP = null; throw e; }));
        const cargarZXing = () => G.zxingP || (G.zxingP = (async () => {
            for (const src of G.cfg.zxing) { try { await cargar(src, zxingListo); return; } catch (e) {} }
            throw new Error('zxing');
        })().catch((e) => { G.zxingP = null; throw e; }));

        // Fotograma (completo o recorte central ampliado) en un lienzo reutilizado.
        const recorte = (v, zona, max) => {
            const w = v.videoWidth, h = v.videoHeight;
            let sx = 0, sy = 0, sw = w, sh = h;
            if (zona === 'centro') { const lado = Math.round(Math.min(w, h) * 0.62); sx = (w - lado) >> 1; sy = (h - lado) >> 1; sw = sh = lado; }
            // El recorte central se amplía (hasta 2×) para que un QR lejano tenga módulos de varios píxeles.
            const esc = zona === 'centro' ? Math.min(2, max / Math.max(sw, sh)) : Math.min(1, max / Math.max(sw, sh));
            const cw = Math.max(1, Math.round(sw * esc)), ch = Math.max(1, Math.round(sh * esc));
            const c = G.lienzo || (G.lienzo = document.createElement('canvas'));
            if (c.width !== cw || c.height !== ch) { c.width = cw; c.height = ch; }
            const ctx = G.ctx || (G.ctx = c.getContext('2d', { willReadFrequently: true }));
            ctx.drawImage(v, sx, sy, sw, sh, 0, 0, cw, ch);
            return { c, ctx, cw, ch };
        };
        const MOTORES = {
            barcode: async () => {
                if (!('BarcodeDetector' in window)) throw new Error('sin BarcodeDetector');
                const f = await window.BarcodeDetector.getSupportedFormats();
                if (!Array.isArray(f) || !f.includes('qr_code')) throw new Error('sin qr_code');
                const det = new window.BarcodeDetector({ formats: ['qr_code'] });
                return { nombre: 'barcode', pausa: 80, leer: async (v, zona) => {
                    const r = await det.detect(zona === 'centro' ? recorte(v, zona, 1280).c : v);
                    return r && r.length ? String(r[0].rawValue || '') : '';
                } };
            },
            jsqr: async () => {
                await cargarJsQR();
                return { nombre: 'jsqr', pausa: 60, leer: async (v, zona) => {
                    const { ctx, cw, ch } = recorte(v, zona, 800);
                    const img = ctx.getImageData(0, 0, cw, ch);
                    const r = window.jsQR(img.data, cw, ch, { inversionAttempts: 'dontInvert' });
                    return r && r.data ? String(r.data) : '';
                } };
            },
            zxing: async () => {
                await cargarZXing();
                const Z = window.ZXing, lector = new Z.QRCodeReader(), pistas = new Map();
                pistas.set(Z.DecodeHintType.TRY_HARDER, true);
                return { nombre: 'zxing', pausa: 60, leer: async (v, zona) => {
                    const { c } = recorte(v, zona, 800);
                    try { return String(lector.decode(new Z.BinaryBitmap(new Z.HybridBinarizer(new Z.HTMLCanvasElementLuminanceSource(c))), pistas).getText() || ''); } catch (e) { return ''; }
                } };
            },
        };
        const ORDEN = ['barcode', 'jsqr', 'zxing'];
        G.prepararMotor = (desde = 0) => G.motorP || (G.motorP = (async () => {
            for (let i = desde; i < ORDEN.length; i++) { try { return await MOTORES[ORDEN[i]](); } catch (e) {} }
            throw new Error('sin motor');
        })().catch((e) => { G.motorP = null; throw e; }));

        const el = (sel) => (G.lector ? G.lector.querySelector(sel) : null);
        const TONOS = { info: 'text-primary', error: 'text-red-700', aviso: 'text-amber-700' };
        const estado = (txt, tono = 'info') => {
            const m = el('[data-gtm-lector-msg]');
            if (!m) return;
            m.textContent = txt;
            Object.values(TONOS).forEach((c) => m.classList.remove(c));
            m.classList.add(TONOS[tono] || TONOS.info);
        };
        const ayuda = (txt) => { const a = el('[data-gtm-lector-ayuda]'); if (a) { a.textContent = txt || ''; a.hidden = !txt; } };
        const ver = (sel, si) => { const b = el(sel); if (b) b.hidden = !si; };
        const pitido = (hz, ms) => {
            try {
                const a = G.audio; if (!a) return;
                const o = a.createOscillator(), g = a.createGain();
                o.connect(g); g.connect(a.destination); o.type = 'sine'; o.frequency.value = hz;
                g.gain.setValueAtTime(0.2, a.currentTime); g.gain.exponentialRampToValueAtTime(0.001, a.currentTime + ms / 1000);
                o.start(); o.stop(a.currentTime + ms / 1000);
            } catch (e) {}
        };
        const vibrar = (p) => { try { if (navigator.vibrate) navigator.vibrate(p); } catch (e) {} };
        const medir = (clave) => { if (G.lector) G.lector.dataset['gtm' + clave] = String(Math.round(performance.now() - G.t0)); };

        const parar = (cerrar) => {
            G.gen++;
            clearTimeout(G.timer); cancelAnimationFrame(G.raf);
            if (G.stream) { G.stream.getTracks().forEach((t) => { try { t.stop(); } catch (e) {} }); G.stream = null; }
            if (G.video) { try { G.video.pause(); } catch (e) {} G.video.srcObject = null; }
            G.linterna = false;
            if (cerrar && G.lector && !G.lector.hidden) { G.lector.hidden = true; document.body.style.overflow = G.overflow; }
        };
        G.parar = parar;
        // Devuelve el lector a su vista (o lo quita) para que htmx no deje copias sueltas en <body>.
        const recoger = () => {
            parar(true); G.reanudar = false;
            const l = G.lector;
            if (l && l.parentElement === document.body) {
                // De vuelta a su vista (así la copia del historial de htmx lo conserva) o fuera si ya no hace falta.
                const app = document.querySelector('[data-gtm-app]');
                if (app && !app.querySelector('[data-gtm-lector]')) app.appendChild(l); else l.remove();
            }
            G.lector = null; G.video = null;
        };

        // Lo leído → código para ?c= (enlace de la etiqueta, código suelto, nº de orden o matrícula).
        const interpretar = (texto) => {
            const t = String(texto || '').trim();
            if (!t) return null;
            if (/^[a-z][a-z0-9+.-]*:/i.test(t) || t.includes('view=gtm_movil')) {
                try {
                    const p = new URL(t, location.href).searchParams;
                    if (p.get('view') === 'gtm_movil') {
                        if ((p.get('c') || '').trim() !== '') return p.get('c').trim();
                        if (/^\d+$/.test(p.get('id') || '')) return '#' + p.get('id');
                    }
                } catch (e) {}
                return null;
            }
            return t.length <= 40 && /^[#A-Za-z0-9 ._\/-]+$/.test(t) ? t : null;
        };
        const ir = (codigo) => {
            const q = '&c=' + encodeURIComponent(codigo);
            if (window.htmx && document.getElementById('main-content')) {
                window.htmx.ajax('GET', 'router.php?view=gtm_movil' + q, { target: '#main-content', swap: 'innerHTML' });
                try { history.pushState({}, '', 'admin.php?view=gtm_movil' + q); } catch (e) {}
            } else {
                location.href = 'admin.php?view=gtm_movil' + q;
            }
        };
        const leido = (texto) => {
            const ahora = Date.now();
            if (texto === G.ultimo && ahora - G.ultimoAt < 2500) return false; // misma lectura seguida: se ignora
            G.ultimo = texto; G.ultimoAt = ahora;
            const codigo = interpretar(texto);
            if (codigo === null) {
                pitido(260, 250); vibrar([60, 60, 60]);
                estado('Ese QR no es una etiqueta del taller. Apunta a la etiqueta del vehículo.', 'aviso');
                return false;
            }
            if (G.navegando) return true;
            G.navegando = true;
            medir('LecturaMs');
            if (G.lector) G.lector.dataset.gtmLeido = codigo;
            pitido(880, 120); vibrar(80);
            estado('Abriendo la orden…');
            parar(true);
            ir(codigo);
            return true;
        };

        const bucle = (gen, motor) => {
            let pase = 0, fallos = 0;
            const vuelta = async () => {
                if (gen !== G.gen) return;
                const v = G.video;
                if (!v || !v.isConnected || !G.lector || G.lector.hidden) { parar(true); return; }
                let espera = motor.pausa;
                if (v.readyState >= 2 && v.videoWidth > 0 && !document.hidden) {
                    const t = performance.now();
                    let texto = '';
                    try { texto = await motor.leer(v, pase++ % 2 ? 'centro' : 'completo'); fallos = 0; } catch (e) {
                        if (++fallos >= 5) { // p. ej. BarcodeDetector que existe pero no funciona: siguiente motor
                            G.motorP = null;
                            try { motor = await G.prepararMotor(ORDEN.indexOf(motor.nombre) + 1); } catch (x) { estado('No se pudo usar el lector de códigos. Teclea el código de la etiqueta.', 'error'); return; }
                            if (G.lector) G.lector.dataset.gtmMotor = motor.nombre;
                            fallos = 0;
                        }
                    }
                    if (gen !== G.gen) return;
                    if (texto && leido(texto)) return;
                    espera = Math.max(motor.pausa, Math.round((performance.now() - t) * 0.8)); // no saturar el móvil
                }
                G.timer = setTimeout(() => { G.raf = requestAnimationFrame(vuelta); }, espera);
            };
            vuelta();
        };

        const pasosPermiso = () => {
            const ua = navigator.userAgent;
            if (/iPhone|iPad|iPod/i.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)) return 'En el iPhone: toca «aA» en la barra de direcciones › Ajustes del sitio web › Cámara › Permitir (o Ajustes › Safari › Cámara). Después pulsa «Reintentar».';
            if (/Android/i.test(ua)) return 'En Android: toca el icono a la izquierda de la dirección › Permisos › Cámara › Permitir. Después pulsa «Reintentar».';
            return 'Permite la cámara para este sitio en la configuración del navegador (icono a la izquierda de la dirección) y pulsa «Reintentar».';
        };
        const vigilarPermiso = () => {
            try {
                if (!navigator.permissions || !navigator.permissions.query) return;
                navigator.permissions.query({ name: 'camera' }).then((p) => {
                    p.onchange = () => { if (p.state === 'granted' && G.lector && !G.lector.hidden && !G.stream) abrir(true); };
                }).catch(() => {});
            } catch (e) {}
        };
        const errorCamara = (e) => {
            const n = (e && e.name) || '';
            if (n === 'NotAllowedError' || n === 'SecurityError' || n === 'PermissionDeniedError') {
                estado('El navegador no deja usar la cámara.', 'error'); ayuda(pasosPermiso()); vigilarPermiso();
            } else if (n === 'NotFoundError' || n === 'DevicesNotFoundError' || n === 'OverconstrainedError') {
                estado('Este dispositivo no tiene cámara disponible. Teclea el código de la etiqueta.', 'error');
            } else if (n === 'NotReadableError' || n === 'TrackStartError' || n === 'AbortError') {
                estado('La cámara está ocupada por otra aplicación. Ciérrala y pulsa «Reintentar».', 'error');
            } else {
                estado('No se pudo abrir la cámara' + (n ? ' (' + n + ')' : '') + '. Pulsa «Reintentar» o teclea el código.', 'error');
            }
            ver('[data-gtm-reintentar]', true);
        };
        const resolucion = { width: { ideal: 1920 }, height: { ideal: 1080 } };
        const pedirCamara = (id) => navigator.mediaDevices.getUserMedia({ audio: false, video: id ? { deviceId: { exact: id }, ...resolucion } : { facingMode: { ideal: 'environment' }, ...resolucion } }).catch((e) => {
            if (id && (e.name === 'OverconstrainedError' || e.name === 'NotFoundError')) { ls('gtmCamara', null); return pedirCamara(''); }
            if (!id && e.name === 'OverconstrainedError') return navigator.mediaDevices.getUserMedia({ audio: false, video: true });
            throw e;
        });
        const ajustarPista = (pista) => {
            let caps = {};
            try { caps = pista.getCapabilities ? pista.getCapabilities() : {}; } catch (e) {}
            if (Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) pista.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
            const lin = el('[data-gtm-linterna]');
            if (lin) { lin.hidden = !caps.torch; lin.setAttribute('aria-pressed', 'false'); }
            if (navigator.mediaDevices.enumerateDevices) {
                navigator.mediaDevices.enumerateDevices().then((ds) => {
                    G.camaras = ds.filter((d) => d.kind === 'videoinput').map((d) => d.deviceId).filter(Boolean);
                    ver('[data-gtm-camara-cambiar]', G.camaras.length > 1);
                }).catch(() => {});
            }
        };

        // Abre el lector. La primera llamada asíncrona es getUserMedia: el toque sigue valiendo como gesto en iOS.
        const abrir = (auto, idCamara) => {
            const app = document.querySelector('[data-gtm-app]');
            const l = (app && app.querySelector('[data-gtm-lector]')) || (G.lector && G.lector.isConnected ? G.lector : null);
            if (!l) return;
            document.querySelectorAll('body > [data-gtm-lector]').forEach((x) => { if (x !== l) x.remove(); });
            if (l.parentElement !== document.body) document.body.appendChild(l);
            parar(false);
            G.lector = l; G.video = l.querySelector('[data-gtm-video]'); G.navegando = false; G.reanudar = false;
            ['gtmMotor', 'gtmCamaraMs', 'gtmLecturaMs', 'gtmLeido'].forEach((k) => { delete l.dataset[k]; });
            if (l.hidden) { G.overflow = document.body.style.overflow; document.body.style.overflow = 'hidden'; l.hidden = false; }
            estado('Abriendo la cámara…'); ayuda(''); ver('[data-gtm-reintentar]', false);
            if (!auto) { try { G.audio = G.audio || new (window.AudioContext || window.webkitAudioContext)(); if (G.audio.resume) G.audio.resume(); } catch (e) {} }
            if (!window.isSecureContext) {
                estado('La cámara de la app necesita que el CRM se abra con https://.', 'error');
                ayuda('Mientras, abre la etiqueta con la cámara normal del móvil o teclea su código aquí abajo.');
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { estado('Este navegador no da acceso a la cámara. Teclea el código de la etiqueta.', 'error'); return; }
            try {
                const fp = window.self !== window.top && (document.permissionsPolicy || document.featurePolicy);
                if (fp && fp.allowsFeature && !fp.allowsFeature('camera')) { estado('El CRM está dentro de un marco que no permite la cámara. Ábrelo en una pestaña propia.', 'error'); return; }
            } catch (e) {}
            const gen = ++G.gen;
            G.t0 = performance.now();
            const motorP = G.prepararMotor();
            motorP.catch(() => {});
            pedirCamara(idCamara !== undefined ? idCamara : ls('gtmCamara')).then(async (stream) => {
                if (gen !== G.gen) { stream.getTracks().forEach((t) => t.stop()); return; }
                G.stream = stream;
                const v = G.video;
                v.muted = true; v.setAttribute('muted', ''); v.setAttribute('playsinline', ''); v.setAttribute('webkit-playsinline', '');
                v.srcObject = stream;
                try { await v.play(); } catch (e) {}
                if (gen !== G.gen) return;
                medir('CamaraMs');
                const pista = stream.getVideoTracks()[0];
                if (pista) {
                    ajustarPista(pista);
                    pista.addEventListener('ended', () => { if (gen === G.gen && G.lector && !G.lector.hidden) { estado('Se ha perdido la cámara.', 'error'); ver('[data-gtm-reintentar]', true); } });
                }
                let motor;
                try { motor = await motorP; } catch (e) { if (gen === G.gen) estado('No se pudo cargar el lector de códigos. Teclea el código de la etiqueta.', 'error'); return; }
                if (gen !== G.gen) return;
                l.dataset.gtmMotor = motor.nombre;
                estado('Apunta a la etiqueta QR del vehículo');
                bucle(gen, motor);
            }, (e) => { if (gen === G.gen) errorCamara(e); });
        };
        G.abrir = abrir;

        document.addEventListener('click', (ev) => {
            const t = ev.target instanceof Element ? ev.target : null;
            if (!t) return;
            if (t.closest('[data-gtm-app] [data-gtm-escanear]')) { ev.preventDefault(); abrir(false); return; }
            if (t.closest('[data-gtm-lector] [data-gtm-cerrar]')) { ev.preventDefault(); parar(true); G.reanudar = false; return; }
            if (t.closest('[data-gtm-lector] [data-gtm-reintentar]')) { ev.preventDefault(); abrir(false); return; }
            const lin = t.closest('[data-gtm-lector] [data-gtm-linterna]');
            if (lin) {
                const p = G.stream && G.stream.getVideoTracks()[0];
                if (p) { const on = !G.linterna; p.applyConstraints({ advanced: [{ torch: on }] }).then(() => { G.linterna = on; lin.setAttribute('aria-pressed', on ? 'true' : 'false'); }).catch(() => { lin.hidden = true; }); }
                return;
            }
            if (t.closest('[data-gtm-lector] [data-gtm-camara-cambiar]')) {
                const actual = G.stream && G.stream.getVideoTracks()[0] ? (G.stream.getVideoTracks()[0].getSettings().deviceId || '') : '';
                if (G.camaras.length > 1) { const sig = G.camaras[(G.camaras.indexOf(actual) + 1) % G.camaras.length]; ls('gtmCamara', sig); abrir(false, sig); }
                return;
            }
            const abrirSec = t.closest('[data-gtm-app] [data-gtm-abrir]');
            if (abrirSec) {
                const d = document.querySelector('[data-gtm-app] #gtm-sec-' + abrirSec.getAttribute('data-gtm-abrir'));
                if (d) { ev.preventDefault(); d.open = true; d.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            }
        });
        document.addEventListener('change', (ev) => {
            const f = ev.target instanceof HTMLInputElement && ev.target.matches('[data-gtm-app] [data-gtm-fotos]') ? ev.target : null;
            const txt = f ? f.closest('label')?.querySelector('[data-gtm-fotos-txt]') : null;
            if (f && txt) txt.textContent = f.files.length ? f.files.length + (f.files.length === 1 ? ' fichero listo' : ' ficheros listos') : 'Hacer o elegir fotos';
        });
        document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && G.lector && !G.lector.hidden) { parar(true); G.reanudar = false; } });
        // Navegación htmx (enlaces, formularios, el propio lector, «Atrás»): cámara fuera y lector recogido.
        document.addEventListener('htmx:beforeSwap', (ev) => {
            const d = ev.detail || {};
            const tgt = d.target;
            if (G.lector && tgt && (tgt.id === 'main-content' || tgt === document.body || (tgt.querySelector && tgt.querySelector('[data-gtm-app]')))) recoger();
        });
        document.addEventListener('htmx:beforeCleanupElement', (ev) => { if (ev.target instanceof Element && ev.target.matches('[data-gtm-app]')) recoger(); });
        document.addEventListener('htmx:beforeHistorySave', () => { if (G.lector) recoger(); });
        window.addEventListener('popstate', () => { if (G.stream || (G.lector && !G.lector.hidden)) recoger(); });
        window.addEventListener('pagehide', () => parar(true));
        // Pantalla bloqueada o cambio de app: se suelta la cámara y se retoma al volver.
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                if (G.stream) { G.reanudar = true; parar(false); }
            } else if (G.reanudar && G.lector && G.lector.isConnected && !G.lector.hidden) {
                abrir(true);
            }
        });
    }

    // ---- Por pintado ----
    const app = document.querySelector('[data-gtm-app]');
    if (!app) return;
    if (app.querySelector('[data-gtm-escanear]')) {
        // Precarga del motor (sin cámara) para que el toque abra y lea sin esperas.
        const pre = () => { if (window.isSecureContext) G.prepararMotor().catch(() => {}); };
        if (window.requestIdleCallback) window.requestIdleCallback(pre, { timeout: 800 }); else setTimeout(pre, 50);
        if (app.hasAttribute('data-gtm-auto-escanear')) setTimeout(() => { if (app.isConnected) G.abrir(true); }, 0);
    }
    // Cronómetro del trabajo en marcha.
    const crono = app.querySelector('[data-gtm-crono]');
    if (crono) {
        const ini = parseInt(crono.getAttribute('data-gtm-crono'), 10) * 1000;
        const pinta = () => {
            if (!document.body.contains(crono)) return;
            const m = Math.max(0, Math.floor((Date.now() - ini) / 60000));
            crono.textContent = '· ' + Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0') + ' min';
            setTimeout(pinta, 30000);
        };
        pinta();
    }
    // Solo se baja a la sección pedida (?sec=); la abierta de serie por la fase no mueve la pantalla.
    const sec = app.querySelector('details[open][id^="gtm-sec-"]:not([data-gtm-sec-defecto])');
    if (sec) sec.scrollIntoView({ block: 'start' });
})();
</script>
