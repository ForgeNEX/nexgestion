<?php
/**
 * Vehículos · ficha única del vehículo con todo su historial en el taller.
 * «Introducir una matrícula y comprender en segundos quién es el cliente, por
 * qué entró, qué se diagnosticó, qué se reparó, cuánto costó, quién intervino,
 * cuándo se entregó y qué garantía o recomendaciones quedan pendientes.»
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/vehiculos.php';

$gtvId = (int) ($_GET['id'] ?? $_POST['vehicle_id'] ?? 0);
$gtvTabs = [
    'resumen' => ['Resumen', 'layout-dashboard'],
    'historial' => ['Historial', 'history'],
    'recomendaciones' => ['Recomendaciones', 'lightbulb'],
    'propietarios' => ['Propietarios y conductores', 'users'],
    'documentos' => ['Documentos', 'paperclip'],
    'km' => ['Kilometraje', 'gauge'],
    'actividad' => ['Cambios en la ficha', 'file-pen-line'],
];
$gtvTab = (string) ($_GET['tab'] ?? 'resumen');
if (!isset($gtvTabs[$gtvTab])) {
    $gtvTab = 'resumen';
}
$gtvOk = null;
$gtvError = null;
$gtvMensaje = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtvOk = ($module_action_result['ok'] ?? false) === true;
    $gtvError = $module_action_result['error'] ?? null;
    $gtvMensaje = (string) ($module_action_result['message'] ?? '');
}
if ($gtvOk === true && $gtvId > 0 && ($module_action_result['message'] ?? '') !== '' && str_contains((string) $module_action_result['message'], 'eliminado') && !gtv_vehiculo($pdo, $gtvId)) {
    // Tras borrar el vehículo se vuelve al panel.
    $_GET = ['view' => 'gtv_vehiculos'];
    include __DIR__ . '/gtv_vehiculos.php';
    return;
}

$gtvV = null;
try {
    $gtvV = gtv_vehiculo($pdo, $gtvId);
} catch (Throwable $e) {
    error_log('[gestion_taller] gtv_ficha: ' . $e->getMessage());
}
if ($gtvV === null) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró el vehículo.</p></div>';
    return;
}
$gtvTipo = gtv_tipo($gtvV['tipo']);
$gtvSettings = gt_settings_get($pdo);
$gtvQ = trim((string) ($_GET['q'] ?? ''));
$gtvHistorialTodo = gtv_historial($pdo, $gtvId);
$gtvHistorial = $gtvQ !== '' ? gtv_historial($pdo, $gtvId, $gtvQ) : $gtvHistorialTodo;
$gtvResumen = gtv_resumen($gtvHistorialTodo);
$gtvLecturas = gtv_lecturas_km($pdo, $gtvId);
$gtvIncoherentes = array_values(array_filter($gtvLecturas, static fn ($l) => $l['incoherente']));
[$gtvItvTxt, $gtvItvTono] = gtv_itv_estado($gtvV['itv_caducidad'] ?? null, $gtvTipo['itv']);
$gtvUser = (int) ($GLOBALS['current_user_id'] ?? 0);
$gtvFlujo = is_file(__DIR__ . '/gtot_orden.php');
$gtvRecos = gtv_recomendaciones($pdo, $gtvId, false, $gtvV['mileage'] !== null ? (int) $gtvV['mileage'] : null);
$gtvRecosPend = array_values(array_filter($gtvRecos, static fn ($r) => $r['estado'] === 'pendiente'));
$gtvAbierta = gtv_orden_abierta($pdo, $gtvId);
$gtvNumeros = function_exists('gtf_numeros') || is_file(__DIR__ . '/../lib/facturacion.php') ? (static function () use ($pdo, $gtvHistorialTodo): array {
    require_once __DIR__ . '/../lib/facturacion.php';
    return gtf_numeros($pdo, array_column($gtvHistorialTodo, 'id'));
})() : [];
$gtvNum = static fn (int $id): string => $gtvNumeros[$id] ?? ('OT #' . $id);

$gtvBase = 'router.php?view=gtv_ficha&id=' . $gtvId;
$gtvAdmin = 'admin.php?view=gtv_ficha&id=' . $gtvId;
$gtvHx = static function (string $tab, string $op, bool $ficheros = false) use ($gtvBase, $gtvAdmin): string {
    $u = s($gtvBase . '&tab=' . $tab . '&action=' . $op);
    return 'method="post" action="' . $u . '" hx-post="' . $u . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($gtvAdmin . '&tab=' . $tab) . '"'
        . ($ficheros ? ' enctype="multipart/form-data" hx-encoding="multipart/form-data"' : '');
};
$gtvNav = static fn (string $r, string $a): string => 'href="' . s($a) . '" hx-get="' . s($r) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($a) . '"';
$gtvOrden = static fn (int $id, bool $flujo = false): string => $flujo
    ? 'href="admin.php?view=gtot_orden&amp;id=' . $id . '" hx-get="router.php?view=gtot_orden&amp;id=' . $id . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtot_orden&amp;id=' . $id . '"'
    : 'href="admin.php?view=gtot_orden&amp;id=' . $id . '" hx-get="router.php?view=gtot_orden&amp;id=' . $id . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtot_orden&amp;id=' . $id . '"';
$gtvHidden = '<input type="hidden" name="vehicle_id" value="' . $gtvId . '">';
$gtvCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
$gtvLabel = 'block ' . ui_field_label_classes('sm');
$gtvInput = ui_field_classes('text');
$gtvSelect = ui_field_classes('select');
$gtvBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtvBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtvTitulo = static fn (string $eyebrow, string $titulo, string $sub = ''): string => '<div><p class="label-mono text-[10px] text-secondary">' . s($eyebrow) . '</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">' . s($titulo) . '</h3>' . ($sub !== '' ? '<p class="text-xs text-secondary mt-1">' . s($sub) . '</p>' : '') . '</div>';
$gtvValor = static function (string $campo, $valor): string {
    $def = gtv_campos_ficha()[$campo][1] ?? 'text';
    if ($valor === null || $valor === '') {
        return '—';
    }
    if ($def === 'bool') {
        return (int) $valor === 1 ? 'Sí' : 'No';
    }
    if (str_starts_with($def, 'select:')) {
        return gtv_opciones(substr($def, 7))[(string) $valor] ?? (string) $valor;
    }
    if ($def === 'date') {
        return gtv_fecha((string) $valor);
    }
    if ($def === 'dec') {
        return rtrim(rtrim(number_format((float) $valor, 2, ',', '.'), '0'), ',');
    }
    return (string) $valor;
};
$gtvNombre = trim((string) $gtvV['brand'] . ' ' . (string) $gtvV['model'] . ' ' . (string) ($gtvV['version'] ?? ''));
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtv-ficha="<?php echo $gtvId; ?>">
    <?php if ($gtvOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtvMensaje !== '' ? $gtvMensaje : 'Guardado.'); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtvMensaje !== '' ? $gtvMensaje : 'Guardado.'); ?></p></div>
    <?php elseif ($gtvError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtvError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $gtvError); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2" data-guia="ficha-acciones">
        <a <?php echo $gtvNav('router.php?view=gt_recepcion&vehicle_id=' . $gtvId, 'admin.php?view=gt_recepcion&vehicle_id=' . $gtvId); ?> class="<?php echo s($gtvBtn); ?>"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Nueva recepción</a>
        <a <?php echo $gtvNav('router.php?view=gtv_form&id=' . $gtvId, 'admin.php?view=gtv_form&id=' . $gtvId); ?> class="<?php echo s($gtvBtn2); ?>"><i <?php echo core_icon_attrs('pencil', 'h-4 w-4'); ?>></i>Editar ficha</a>
        <button type="button" data-gtv-imprimir="1" class="<?php echo s($gtvBtn2); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Expediente PDF</button>
        <a <?php echo $gtvNav('router.php?view=gtv_vehiculos', 'admin.php?view=gtv_vehiculos'); ?> class="<?php echo s($gtvBtn2); ?>">Volver</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = gtv_identificador($gtvV) . ($gtvNombre !== '' ? ' · ' . $gtvNombre : '');
    $moduleHeroDescription = $gtvTipo['label'] . ' · Propietario: ' . (string) ($gtvV['client_name'] ?? '—') . ((string) ($gtvV['model_year'] ?? '') !== '' ? ' · Año ' . $gtvV['model_year'] : '');
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtv_ficha'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php if ($gtvResumen['abierta']): $ab = $gtvResumen['abierta']; ?>
        <div data-guia="ficha-en-taller" class="rounded-md border px-4 py-3 flex flex-wrap items-center justify-between gap-2 <?php echo s(gtv_tono_clases('info')); ?>">
            <p class="text-sm">En el taller ahora · <?php echo s($gtvNum((int) $ab['id'])); ?> · <?php echo s($ab['status_label']); ?> · <?php echo s($ab['motivo']); ?></p>
            <?php $gtvTrab = gtv_trabajos($pdo); if ($gtvTrab !== []): ?>
                <form <?php echo $gtvHx($gtvTab, 'trab_aplicar'); ?> class="flex items-center gap-2">
                    <?php echo $gtvHidden; ?>
                    <select name="trabajo_id" aria-label="Trabajo habitual" class="<?php echo s(ui_field_classes('select', 'sm')); ?>"><option value="">Aplicar trabajo habitual…</option><?php foreach ($gtvTrab as $t): if ($t['tipo_vehiculo'] !== null && $t['tipo_vehiculo'] !== '' && $t['tipo_vehiculo'] !== $gtvV['tipo']) { continue; } ?><option value="<?php echo (int) $t['id']; ?>"><?php echo s($t['nombre']); ?> · <?php echo s(gtv_dinero($t['importe'])); ?></option><?php endforeach; ?></select>
                    <button type="submit" class="<?php echo s($gtvBtn2); ?>">Aplicar</button>
                </form>
            <?php endif; ?>
            <div class="flex gap-3">
                <a <?php echo $gtvOrden((int) $ab['id']); ?> class="label-mono text-[10px] hover:underline">Abrir orden</a>
            </div>
        </div>
    <?php endif; ?>
    <?php if (!$gtvV['ficha_existe']): ?>
        <div class="rounded-md border px-4 py-3 flex flex-wrap items-center justify-between gap-2 <?php echo s(gtv_tono_clases('warning')); ?>">
            <p class="text-sm">Ficha técnica sin completar (vehículo creado desde Recepción).</p>
            <a <?php echo $gtvNav('router.php?view=gtv_form&id=' . $gtvId, 'admin.php?view=gtv_form&id=' . $gtvId); ?> class="label-mono text-[10px] hover:underline">Completar ficha</a>
        </div>
    <?php endif; ?>
    <?php if ($gtvIncoherentes !== []): ?>
        <div class="rounded-md border px-4 py-3 <?php echo s(gtv_tono_clases('danger')); ?>">
            <p class="text-sm">Kilometraje incoherente: <?php foreach ($gtvIncoherentes as $i => $l) { echo ($i ? ' · ' : '') . s(gtv_fecha((string) $l['fecha'])) . ': ' . s(gtv_km($l['km'])) . ' (antes ' . s(gtv_km($l['max_previo'])) . ')'; } ?></p>
        </div>
    <?php endif; ?>

    <!-- Cifras -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3" data-guia="ficha-cifras">
        <?php foreach ([
            ['Km actuales', gtv_km($gtvV['mileage']), 'gauge', 'neutral'],
            ['Visitas al taller', (string) $gtvResumen['visitas'], 'history', 'neutral'],
            ['Última visita', gtv_fecha($gtvResumen['ultima']), 'calendar', 'neutral'],
            ['Gasto total', gtv_dinero($gtvResumen['gasto']), 'wallet', 'neutral'],
            ['ITV', $gtvItvTxt, 'calendar-clock', $gtvItvTono],
        ] as [$l, $val, $ico, $tono]): ?>
            <div class="rounded-lg border border-secondary/10 bg-surface p-3">
                <div class="flex items-start justify-between gap-2"><p class="text-[11px] text-secondary"><?php echo s($l); ?></p><span class="inline-flex h-7 w-7 items-center justify-center rounded-md border <?php echo s(gtv_tono_clases($tono)); ?>"><i <?php echo core_icon_attrs($ico, 'h-4 w-4'); ?>></i></span></div>
                <p class="text-lg font-bold text-primary mt-1"><?php echo s($val); ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <nav class="rounded-lg border border-secondary/10 bg-surface p-2 overflow-x-auto" aria-label="Secciones de la ficha" data-guia="ficha-pestanas">
        <div class="flex min-w-max gap-1">
            <?php foreach ($gtvTabs as $k => [$l, $ico]): $on = $k === $gtvTab; ?>
                <a <?php echo $gtvNav($gtvBase . '&tab=' . $k, $gtvAdmin . '&tab=' . $k); ?> <?php echo $on ? 'aria-current="page"' : ''; ?> class="inline-flex items-center gap-1.5 rounded-md px-3 py-2 text-xs font-semibold <?php echo $on ? 'bg-tertiary/10 text-tertiary border border-tertiary/30' : 'text-secondary border border-transparent hover:text-primary'; ?>">
                    <i <?php echo core_icon_attrs($ico, 'h-4 w-4'); ?>></i><span><?php echo s($l); ?></span><?php if ($k === 'recomendaciones' && $gtvRecosPend !== []): ?><span class="label-mono text-[9px] rounded-full bg-amber-500/20 px-1.5"><?php echo count($gtvRecosPend); ?></span><?php endif; ?><?php if ($k === 'historial' && $gtvResumen['visitas'] > 0): ?><span class="label-mono text-[9px] rounded-full bg-secondary/15 px-1.5"><?php echo (int) $gtvResumen['visitas']; ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>

<?php if ($gtvTab === 'resumen'): ?>
    <section class="<?php echo s($gtvCard); ?>">
        <?php echo $gtvTitulo('Identificación', $gtvTipo['label']); ?>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div><p class="label-mono text-[10px] text-secondary">Matrícula</p><p class="font-bold text-primary"><?php echo (int) ($gtvV['sin_matricula'] ?? 0) === 1 ? 'Sin matrícula' : s((string) $gtvV['plate']); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary"><?php echo $gtvTipo['bici'] || $gtvTipo['bateria'] ? 'Nº de cuadro / serie' : 'Bastidor (VIN)'; ?></p><p class="text-primary"><?php echo s((string) (($gtvV['vin'] ?? '') !== '' ? $gtvV['vin'] : '—')); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Marca y modelo</p><p class="text-primary"><?php echo s(trim((string) $gtvV['brand'] . ' ' . (string) $gtvV['model']) ?: '—'); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Año</p><p class="text-primary"><?php echo s((string) ($gtvV['model_year'] ?? '—')); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Color</p><p class="text-primary inline-flex items-center gap-2"><?php if (preg_match('/^#[0-9a-f]{6}$/i', (string) ($gtvV['color'] ?? ''))): ?><span class="inline-block h-3 w-3 rounded-full border border-secondary/30" style="background:<?php echo s((string) $gtvV['color']); ?>"></span><?php endif; ?><?php echo s((string) (($gtvV['color'] ?? '') !== '' ? $gtvV['color'] : '—')); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Propietario</p><p class="text-primary"><?php if ((int) $gtvV['client_id'] > 0): ?><a href="admin.php?view=clientes&amp;modo=detalle&amp;id=<?php echo (int) $gtvV['client_id']; ?>" hx-get="router.php?view=clientes&amp;modo=detalle&amp;id=<?php echo (int) $gtvV['client_id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=clientes&amp;modo=detalle&amp;id=<?php echo (int) $gtvV['client_id']; ?>" class="text-tertiary hover:underline"><?php echo s((string) $gtvV['client_name']); ?></a><?php else: ?>—<?php endif; ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Contacto</p><p class="text-primary"><?php echo s(trim((string) ($gtvV['client_phone'] ?? '') . ' ' . (string) ($gtvV['client_email'] ?? '')) ?: '—'); ?></p></div>
        </div>
    </section>
    <?php
    $gtvSus = null;
    if (is_file(__DIR__ . '/../lib/sustitucion.php')) {
        require_once __DIR__ . '/../lib/sustitucion.php';
        $gtvSus = gtsus_de_vehiculos($pdo, [$gtvId])[$gtvId] ?? null;
    }
    $gtvEsFlota = $gtvSus !== null && $gtvSus['rol'] === 'flota';
    $gtvSusCesion = $gtvSus !== null && $gtvSus['cesion'] ? gtsus_cesion($pdo, (int) $gtvSus['cesion']) : null;
    $gtvConOrdenes = 0;
    try {
        $gtvStO = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_work_orders WHERE vehicle_id = ?');
        $gtvStO->execute([$gtvId]);
        $gtvConOrdenes = (int) $gtvStO->fetchColumn();
    } catch (Throwable $e) {
        $gtvConOrdenes = 0;
    }
    $gtvSusUrl = s('router.php?view=gtv_ficha&id=' . $gtvId . '&action=veh_sustitucion');
    $gtvSusForm = static fn (bool $si, string $texto, string $confirma = '') => '<form method="post" action="' . $gtvSusUrl . '" hx-post="' . $gtvSusUrl . '" hx-target="#main-content" hx-swap="innerHTML"' . ($confirma !== '' ? ' hx-confirm="' . s($confirma) . '"' : '') . ' class="inline"><input type="hidden" name="vehicle_id" value="' . $gtvId . '">' . ($si ? '<input type="hidden" name="si" value="1">' : '') . '<button type="submit" class="' . s($si ? ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2' : 'label-mono text-[10px] text-secondary hover:text-red-600') . '">' . ($si ? '<i ' . core_icon_attrs('key', 'h-4 w-4') . '></i>' : '') . s($texto) . '</button></form>';
    if (is_file(__DIR__ . '/../lib/sustitucion.php')):
    ?>
        <section class="<?php echo s($gtvCard); ?>" data-gtv-sustitucion="<?php echo s($gtvSus['rol'] ?? 'ninguno'); ?>">
            <?php echo $gtvTitulo('Sustitución coche', $gtvEsFlota ? 'Coche de sustitución del taller' : ($gtvSus !== null ? 'Coche de sustitución para el cliente' : 'Coche de sustitución')); ?>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-primary">
                    <?php if ($gtvEsFlota): ?>
                        <?php if ($gtvSusCesion !== null): ?>Cedido a <b><?php echo s((string) $gtvSusCesion['client_name']); ?></b> desde el <?php echo s(date('d/m/Y H:i', strtotime((string) $gtvSusCesion['entrega_at']))); ?> (<?php echo s((string) $gtvSusCesion['numero']); ?>).
                        <?php else: ?>Libre: se puede prestar a un cliente.<?php endif; ?>
                    <?php elseif ($gtvSusCesion !== null): ?>El cliente tiene el <b><?php echo s((string) $gtvSusCesion['plate']); ?></b> mientras se repara (<?php echo s((string) $gtvSusCesion['numero']); ?>).
                    <?php elseif ($gtvSus !== null && $gtvSus['texto'] !== ''): ?><span class="<?php echo s(ui_badge_classes('warning')); ?> inline-flex">Necesita coche de sustitución</span> y aún no se le ha dado.
                    <?php elseif ($gtvSus !== null): ?>Tiene una orden abierta. ¿El cliente necesita coche mientras tanto?
                    <?php elseif ($gtvConOrdenes > 0): ?>Es el coche de un cliente (tiene órdenes de trabajo): no se usa como coche de sustitución.
                    <?php else: ?>No es un coche de sustitución del taller.<?php endif; ?>
                </p>
                <div class="flex flex-wrap items-center gap-3">
                    <?php if ($gtvSusCesion !== null): ?>
                        <a <?php echo $gtvNav('router.php?view=gtsus_ficha&id=' . (int) $gtvSusCesion['id'], 'admin.php?view=gtsus_ficha&id=' . (int) $gtvSusCesion['id']); ?> class="<?php echo s($gtvBtn2); ?>"><i <?php echo core_icon_attrs('key', 'h-4 w-4'); ?>></i>Ver cesión</a>
                    <?php elseif ($gtvEsFlota): ?>
                        <a <?php echo $gtvNav('router.php?view=gtsus_ficha&vehicle_id=' . $gtvId, 'admin.php?view=gtsus_ficha&vehicle_id=' . $gtvId); ?> class="<?php echo s($gtvBtn2); ?>"><i <?php echo core_icon_attrs('key', 'h-4 w-4'); ?>></i>Ceder este coche</a>
                    <?php elseif ($gtvSus !== null): ?>
                        <a <?php echo $gtvNav('router.php?view=gtsus_ficha&work_order_id=' . (int) $gtvSus['orden'] . '&client_id=' . (int) $gtvSus['client_id'], 'admin.php?view=gtsus_ficha&work_order_id=' . (int) $gtvSus['orden'] . '&client_id=' . (int) $gtvSus['client_id']); ?> class="<?php echo s($gtvBtn2); ?>"><i <?php echo core_icon_attrs('key', 'h-4 w-4'); ?>></i>Dar coche de sustitución</a>
                    <?php endif; ?>
                    <?php if ($gtvEsFlota && $gtvSusCesion === null): ?>
                        <?php echo $gtvSusForm(false, 'Dejar de usarlo como coche de sustitución', '¿Quitar este vehículo de los coches de sustitución del taller?'); ?>
                    <?php elseif (!$gtvEsFlota && $gtvSus === null && $gtvConOrdenes === 0): ?>
                        <?php echo $gtvSusForm(true, 'Usar como coche de sustitución'); ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
    <?php foreach (gtv_grupos() as $grupo => $tituloGrupo):
        if (!gtv_grupo_visible($grupo, (string) $gtvV['tipo'])) {
            continue;
        }
        $campos = array_filter(gtv_campos_ficha(), static fn ($d) => $d[2] === $grupo);
        $conDato = array_filter($campos, static fn ($d, $k) => ($gtvV[$k] ?? null) !== null && ($gtvV[$k] ?? '') !== '', ARRAY_FILTER_USE_BOTH);
    ?>
        <section class="<?php echo s($gtvCard); ?>">
            <?php echo $gtvTitulo('Ficha técnica', $tituloGrupo); ?>
            <?php if ($conDato === []): ?><p class="text-xs text-secondary">Sin datos. <a <?php echo $gtvNav('router.php?view=gtv_form&id=' . $gtvId, 'admin.php?view=gtv_form&id=' . $gtvId); ?> class="text-tertiary hover:underline">Completar</a></p><?php else: ?>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                    <?php foreach ($campos as $k => [$l, $ctrl]): if (($gtvV[$k] ?? null) === null || ($gtvV[$k] ?? '') === '') { continue; } ?>
                        <div class="<?php echo $ctrl === 'textarea' ? 'col-span-2 md:col-span-4' : ''; ?>"><p class="label-mono text-[10px] text-secondary"><?php echo s($l); ?></p><p class="text-primary whitespace-pre-line"><?php echo s($gtvValor($k, $gtvV[$k])); ?></p></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <?php if ($gtvRecosPend !== []): ?>
        <section class="<?php echo s($gtvCard); ?>">
            <div class="flex items-center justify-between gap-2"><?php echo $gtvTitulo('Pendiente', 'Trabajos recomendados (' . count($gtvRecosPend) . ')'); ?><a <?php echo $gtvNav($gtvBase . '&tab=recomendaciones', $gtvAdmin . '&tab=recomendaciones'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Ver y crear orden</a></div>
            <ul class="space-y-1"><?php foreach ($gtvRecosPend as $r): [$uL, $uT] = gtv_urgencias()[$r['urgencia']] ?? ['—', 'neutral']; ?><li class="text-sm text-primary flex flex-wrap items-center gap-2"><span class="rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtv_tono_clases($r['vencida'] ? 'danger' : $uT)); ?>"><?php echo s($r['vencida'] ? 'Plazo cumplido' : $uL); ?></span><?php echo s((string) $r['descripcion']); ?></li><?php endforeach; ?></ul>
        </section>
    <?php endif; ?>
    <?php
    $pendientes = array_values(array_filter($gtvHistorialTodo, static fn ($e) => $e['recomendaciones'] !== '' || $e['proxima_fecha'] !== '' || $e['garantia'] !== ''));
    if ($pendientes !== []): $u = $pendientes[0]; ?>
        <section class="<?php echo s($gtvCard); ?>" data-guia="ficha-pendiente">
            <?php echo $gtvTitulo('Pendiente', 'Garantía y recomendaciones de la última visita', $gtvNum((int) $u['id']) . ' · ' . gtv_fecha($u['fecha'])); ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                <div><p class="label-mono text-[10px] text-secondary">Garantía</p><p class="text-primary whitespace-pre-line"><?php echo s($u['garantia'] !== '' ? $u['garantia'] : '—'); ?></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Recomendaciones</p><p class="text-primary whitespace-pre-line"><?php echo s($u['recomendaciones'] !== '' ? $u['recomendaciones'] : '—'); ?></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Próxima revisión</p><p class="text-primary"><?php echo s(gtv_fecha($u['proxima_fecha'])); ?><?php echo $u['proxima_km'] ? ' · ' . s(gtv_km($u['proxima_km'])) : ''; ?></p></div>
            </div>
        </section>
    <?php endif; ?>

<?php elseif ($gtvTab === 'historial'): ?>
    <section class="<?php echo s($gtvCard); ?>" data-guia="ficha-historial">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <?php echo $gtvTitulo('Historial', 'Todas las visitas al taller', 'Fecha, km, motivo, diagnosis, trabajos, piezas, importe, factura y garantía de cada orden.'); ?>
            <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex items-end gap-2">
                <input type="hidden" name="view" value="gtv_ficha"><input type="hidden" name="id" value="<?php echo $gtvId; ?>"><input type="hidden" name="tab" value="historial">
                <div><label for="gtv-hq" class="<?php echo s($gtvLabel); ?>">Buscar en el historial</label><input id="gtv-hq" name="q" value="<?php echo s($gtvQ); ?>" placeholder="Código de avería, pieza, trabajo, factura…" class="<?php echo s($gtvInput); ?>"></div>
                <button type="submit" class="<?php echo s($gtvBtn2); ?>">Buscar</button>
            </form>
        </div>
        <?php if ($gtvQ !== ''): ?><p class="label-mono text-[10px] text-secondary"><?php echo count($gtvHistorial); ?> de <?php echo count($gtvHistorialTodo); ?> visita(s) contienen «<?php echo s($gtvQ); ?>» · <a <?php echo $gtvNav($gtvBase . '&tab=historial', $gtvAdmin . '&tab=historial'); ?> class="text-tertiary hover:underline">Ver todas</a></p><?php endif; ?>
        <?php if ($gtvHistorial === []): ?>
            <p class="text-sm text-secondary"><?php echo $gtvQ !== '' ? 'Ninguna visita contiene ese texto.' : 'Este vehículo aún no ha pasado por el taller.'; ?></p>
        <?php else: ?>
            <ol class="relative border-l border-secondary/20 ml-2 space-y-6">
                <?php foreach ($gtvHistorial as $e): ?>
                    <li class="ml-5">
                        <span class="absolute -left-1.5 mt-2 h-3 w-3 rounded-full <?php echo $e['abierta'] ? 'bg-tertiary' : 'bg-emerald-600'; ?>"></span>
                        <article class="rounded-lg border border-secondary/10 bg-neutral/20 p-4 space-y-3">
                            <header class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-bold text-primary"><?php echo s(gtv_fecha($e['fecha'])); ?> · <?php echo s($gtvNum((int) $e['id'])); ?> <span class="label-mono text-[9px] text-secondary"><?php echo s($e['codigo']); ?></span></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s(gtv_km($e['km'])); ?> · <?php echo s($e['status_label']); ?><?php echo $e['entregada'] !== '' ? ' el ' . s(gtv_fecha($e['entregada'])) : ''; ?> · Cliente: <?php echo s($e['cliente']); ?><?php echo $e['mecanicos'] !== [] ? ' · Intervino: ' . s(implode(', ', $e['mecanicos'])) : ''; ?></p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm font-bold text-primary"><?php echo s(gtv_dinero((float) $e['importe'])); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo $e['factura'] !== '' ? 'Factura ' . s($e['factura']) : ($e['sin_factura'] !== '' ? 'Sin factura: ' . s($e['sin_factura']) : 'Sin factura registrada'); ?><?php echo $e['cobrado'] !== null ? ' · Cobrado ' . s(gtv_dinero((float) $e['cobrado'])) : ''; ?></p>
                                </div>
                            </header>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                                <div><p class="label-mono text-[10px] text-secondary">Motivo</p><p class="text-primary"><?php echo s($e['motivo'] !== '' ? $e['motivo'] : '—'); ?></p></div>
                                <div><p class="label-mono text-[10px] text-secondary">Diagnosis</p><?php if ($e['diagnosis'] === []): ?><p class="text-secondary">—</p><?php else: ?><ul class="text-primary list-disc ml-4"><?php foreach ($e['diagnosis'] as $d): ?><li><?php echo s($d); ?></li><?php endforeach; ?></ul><?php endif; ?></div>
                                <div><p class="label-mono text-[10px] text-secondary">Trabajos realizados</p><?php if ($e['trabajos'] === []): ?><p class="text-secondary">—</p><?php else: ?><ul class="text-primary list-disc ml-4"><?php foreach ($e['trabajos'] as $d): ?><li><?php echo s($d); ?></li><?php endforeach; ?></ul><?php endif; ?></div>
                                <div><p class="label-mono text-[10px] text-secondary">Piezas</p><?php if ($e['piezas'] === []): ?><p class="text-secondary">—</p><?php else: ?><ul class="text-primary list-disc ml-4"><?php foreach ($e['piezas'] as $d): ?><li><?php echo s($d); ?></li><?php endforeach; ?></ul><?php endif; ?></div>
                                <?php if ($e['garantia'] !== ''): ?><div><p class="label-mono text-[10px] text-secondary">Garantía</p><p class="text-primary whitespace-pre-line"><?php echo s($e['garantia']); ?></p></div><?php endif; ?>
                                <?php if ($e['recomendaciones'] !== '' || $e['proxima_fecha'] !== ''): ?><div><p class="label-mono text-[10px] text-secondary">Recomendaciones</p><p class="text-primary whitespace-pre-line"><?php echo s($e['recomendaciones']); ?><?php echo $e['proxima_fecha'] !== '' ? "\nPróxima revisión: " . s(gtv_fecha($e['proxima_fecha'])) : ''; ?></p></div><?php endif; ?>
                            </div>
                            <footer class="flex flex-wrap items-center gap-3 border-t border-secondary/10 pt-2">
                                <a <?php echo $gtvOrden((int) $e['id']); ?> class="label-mono text-[10px] text-tertiary hover:underline">Abrir orden</a>
                                <?php if ($gtvAbierta !== null && (int) $gtvAbierta['id'] !== (int) $e['id'] && ($e['trabajos'] !== [] || $e['piezas'] !== [])): ?>
                                    <form <?php echo $gtvHx('historial', 'trab_repetir'); ?> hx-confirm="¿Añadir los trabajos y piezas de esta visita a la orden abierta?" class="inline"><?php echo $gtvHidden; ?><input type="hidden" name="desde_orden_id" value="<?php echo (int) $e['id']; ?>"><button type="submit" class="label-mono text-[10px] text-tertiary hover:underline">Repetir en la orden abierta</button></form>
                                <?php endif; ?>
                                <?php if ($e['trabajos'] !== [] || $e['piezas'] !== []): ?>
                                    <details class="inline-block"><summary class="cursor-pointer label-mono text-[10px] text-secondary hover:text-tertiary">Guardar como trabajo habitual</summary>
                                        <form <?php echo $gtvHx('historial', 'trab_desde_orden'); ?> class="mt-2 flex items-center gap-2"><?php echo $gtvHidden; ?><input type="hidden" name="desde_orden_id" value="<?php echo (int) $e['id']; ?>"><input name="nombre" placeholder="Nombre (p. ej. Revisión 30.000 km)" aria-label="Nombre del trabajo habitual" class="<?php echo s(ui_field_classes('text', 'sm')); ?>"><button type="submit" class="<?php echo s($gtvBtn2); ?>">Guardar</button></form>
                                    </details>
                                <?php endif; ?>
                                <?php foreach ($e['documentos'] as $d): ?><a href="<?php echo s(app_path((string) $d['ruta'])); ?>" target="_blank" rel="noopener" hx-boost="false" class="label-mono text-[10px] text-secondary hover:text-tertiary">📎 <?php echo s((string) $d['nombre']); ?></a><?php endforeach; ?>
                            </footer>
                        </article>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

<?php elseif ($gtvTab === 'recomendaciones'):
    $urg = gtv_urgencias();
    $estadosR = gtv_reco_estados();
?>
    <section class="<?php echo s($gtvCard); ?>" data-guia="ficha-recomendaciones">
        <?php echo $gtvTitulo('Recomendaciones', 'Trabajos recomendados', 'Lo que conviene hacer más adelante, con urgencia y plazo. Desde aquí se crea la orden cuando el cliente vuelve.'); ?>
        <?php if ($gtvRecos === []): ?><p class="text-xs text-secondary">Sin recomendaciones.</p><?php else: ?>
            <ul class="space-y-2">
                <?php foreach ($gtvRecos as $r): [$uL, $uT] = $urg[$r['urgencia']] ?? ['—', 'neutral']; ?>
                    <li class="rounded-md border <?php echo $r['vencida'] ? 'border-red-500/30 bg-red-500/5' : 'border-secondary/10 bg-neutral/20'; ?> p-3 <?php echo $r['estado'] !== 'pendiente' ? 'opacity-70' : ''; ?>">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-primary"><?php echo s((string) $r['descripcion']); ?></p>
                                <p class="mt-1 flex flex-wrap gap-1.5">
                                    <span class="rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtv_tono_clases($uT)); ?>"><?php echo s($uL); ?></span>
                                    <?php if ($r['plazo_fecha']): ?><span class="rounded border border-secondary/15 px-1.5 py-0.5 label-mono text-[9px] text-secondary">Antes del <?php echo s(gtv_fecha((string) $r['plazo_fecha'])); ?></span><?php endif; ?>
                                    <?php if ($r['plazo_km']): ?><span class="rounded border border-secondary/15 px-1.5 py-0.5 label-mono text-[9px] text-secondary">A los <?php echo s(gtv_km($r['plazo_km'])); ?></span><?php endif; ?>
                                    <?php if ($r['vencida']): ?><span class="rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtv_tono_clases('danger')); ?>">Plazo cumplido</span><?php endif; ?>
                                    <span class="rounded border border-secondary/15 px-1.5 py-0.5 label-mono text-[9px] text-secondary"><?php echo s($estadosR[$r['estado']] ?? $r['estado']); ?><?php echo $r['orden_creada_id'] ? ' · ' . s($gtvNum((int) $r['orden_creada_id'])) : ''; ?></span>
                                </p>
                                <?php if (trim((string) ($r['detalle'] ?? '')) !== ''): ?><p class="text-xs text-secondary mt-1 whitespace-pre-line"><?php echo s((string) $r['detalle']); ?></p><?php endif; ?>
                                <p class="label-mono text-[9px] text-secondary mt-1"><?php echo $r['work_order_id'] ? 'Detectado en ' . s($gtvNum((int) $r['work_order_id'])) . ' · ' : ''; ?><?php echo s(gtv_fecha((string) $r['created_at'])); ?> · <?php echo s((string) ($r['user_nombre'] ?? '')); ?></p>
                            </div>
                            <?php if ($r['estado'] === 'pendiente'): ?>
                                <div class="flex flex-wrap items-center gap-2">
                                    <a <?php echo $gtvNav('router.php?view=gt_recepcion&vehicle_id=' . $gtvId . '&recomendacion_id=' . (int) $r['id'] . '&motivo=' . rawurlencode((string) $r['descripcion']), 'admin.php?view=gt_recepcion&vehicle_id=' . $gtvId . '&recomendacion_id=' . (int) $r['id']); ?> class="<?php echo s($gtvBtn); ?>">Crear orden</a>
                                    <?php foreach (['hecha' => 'Hecha', 'descartada' => 'Descartar'] as $est => $lab): ?>
                                        <form <?php echo $gtvHx('recomendaciones', 'veh_reco_estado'); ?>><?php echo $gtvHidden; ?><input type="hidden" name="recomendacion_id" value="<?php echo (int) $r['id']; ?>"><input type="hidden" name="estado" value="<?php echo s($est); ?>"><button type="submit" class="label-mono text-[10px] text-secondary hover:text-tertiary"><?php echo s($lab); ?></button></form>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <form <?php echo $gtvHx('recomendaciones', 'veh_reco_guardar'); ?> class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end border-t border-secondary/10 pt-3">
            <?php echo $gtvHidden; ?>
            <div class="md:col-span-2"><label for="gtv-r-d" class="<?php echo s($gtvLabel); ?>">Trabajo recomendado</label><input id="gtv-r-d" name="descripcion" required placeholder="Cambiar discos de freno delanteros" class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-r-u" class="<?php echo s($gtvLabel); ?>">Urgencia</label><select id="gtv-r-u" name="urgencia" class="<?php echo s($gtvSelect); ?>"><?php foreach ($urg as $k => [$l]): ?><option value="<?php echo s($k); ?>" <?php echo $k === 'programada' ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div><label for="gtv-r-f" class="<?php echo s($gtvLabel); ?>">Plazo (fecha)</label><input id="gtv-r-f" type="date" name="plazo_fecha" class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-r-k" class="<?php echo s($gtvLabel); ?>">Plazo (km)</label><input id="gtv-r-k" name="plazo_km" inputmode="numeric" class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-r-o" class="<?php echo s($gtvLabel); ?>">Detectado en</label><select id="gtv-r-o" name="work_order_id" class="<?php echo s($gtvSelect); ?>"><option value="">—</option><?php foreach ($gtvHistorialTodo as $e): ?><option value="<?php echo (int) $e['id']; ?>" <?php echo $gtvAbierta && (int) $gtvAbierta['id'] === (int) $e['id'] ? 'selected' : ''; ?>><?php echo s($gtvNum((int) $e['id'])); ?> · <?php echo s(gtv_fecha($e['fecha'])); ?></option><?php endforeach; ?></select></div>
            <div class="md:col-span-5"><label for="gtv-r-det" class="<?php echo s($gtvLabel); ?>">Explicación para el cliente</label><input id="gtv-r-det" name="detalle" class="<?php echo s($gtvInput); ?>"></div>
            <div><button type="submit" class="<?php echo s($gtvBtn); ?>">Añadir</button></div>
        </form>
    </section>

<?php elseif ($gtvTab === 'propietarios'):
    $propietarios = gtv_propietarios($pdo, $gtvV);
    $conductores = gtv_conductores($pdo, $gtvId);
    $clientes = [];
    try {
        $clientes = $pdo->query('SELECT id, name FROM clients ORDER BY name LIMIT 2000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }
?>
    <section class="<?php echo s($gtvCard); ?>" data-guia="ficha-propietarios">
        <?php echo $gtvTitulo('Propietarios', 'Historial de propietarios', 'Al cambiar de propietario el vehículo conserva todo su historial técnico; cada orden mantiene el cliente que la encargó.'); ?>
        <ol class="relative border-l border-secondary/20 ml-2 space-y-4">
            <?php foreach ($propietarios as $p): ?>
                <li class="ml-4">
                    <span class="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full <?php echo $p['hasta'] === null ? 'bg-tertiary' : 'bg-secondary/40'; ?>"></span>
                    <p class="text-sm font-semibold text-primary"><?php echo s((string) ($p['client_name'] ?? 'Cliente borrado')); ?> <?php echo $p['hasta'] === null ? '<span class="label-mono text-[9px] text-tertiary">· actual</span>' : ''; ?></p>
                    <p class="label-mono text-[9px] text-secondary">Desde <?php echo s(gtv_fecha((string) $p['desde'])); ?><?php echo $p['hasta'] !== null ? ' hasta ' . s(gtv_fecha((string) $p['hasta'])) : ''; ?><?php echo trim((string) ($p['motivo'] ?? '')) !== '' ? ' · ' . s((string) $p['motivo']) : ''; ?><?php echo ($p['user_nombre'] ?? '') !== '' && $p['user_nombre'] !== null ? ' · ' . s((string) $p['user_nombre']) : ''; ?></p>
                </li>
            <?php endforeach; ?>
        </ol>
        <form <?php echo $gtvHx('propietarios', 'veh_propietario'); ?> hx-confirm="¿Cambiar el propietario del vehículo?" class="grid grid-cols-1 md:grid-cols-4 gap-3 border-t border-secondary/10 pt-3 items-end">
            <?php echo $gtvHidden; ?>
            <div class="md:col-span-2"><label for="gtv-prop" class="<?php echo s($gtvLabel); ?>">Nuevo propietario</label><select id="gtv-prop" name="client_id" required data-core-select data-core-select-search="true" class="<?php echo s($gtvSelect); ?>"><option value="">Elegir cliente…</option><?php foreach ($clientes as $c): if ((int) $c['id'] === (int) $gtvV['client_id']) { continue; } ?><option value="<?php echo (int) $c['id']; ?>"><?php echo s((string) $c['name']); ?></option><?php endforeach; ?></select></div>
            <div><label for="gtv-prop-f" class="<?php echo s($gtvLabel); ?>">Fecha</label><input id="gtv-prop-f" type="date" name="fecha" value="<?php echo s(date('Y-m-d')); ?>" class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-prop-m" class="<?php echo s($gtvLabel); ?>">Motivo</label><input id="gtv-prop-m" name="motivo" placeholder="Venta, herencia, renting…" class="<?php echo s($gtvInput); ?>"></div>
            <div class="md:col-span-4"><button type="submit" class="<?php echo s($gtvBtn); ?>">Cambiar propietario</button></div>
        </form>
    </section>
    <section class="<?php echo s($gtvCard); ?>">
        <?php echo $gtvTitulo('Conductores', 'Conductores autorizados', 'Personas que pueden traer o recoger el vehículo (empleados de una flota, familiares…).'); ?>
        <?php if ($conductores === []): ?><p class="text-xs text-secondary">Sin conductores autorizados.</p><?php else: ?>
            <ul class="divide-y divide-secondary/10 rounded-md border border-secondary/10">
                <?php foreach ($conductores as $c): ?>
                    <li class="flex items-center justify-between gap-2 px-3 py-2">
                        <div><p class="text-sm font-semibold text-primary"><?php echo s((string) $c['nombre']); ?></p><p class="label-mono text-[9px] text-secondary"><?php echo s(implode(' · ', array_filter([(string) ($c['telefono'] ?? ''), (string) ($c['documento'] ?? ''), (string) ($c['notas'] ?? '')]))); ?></p></div>
                        <form <?php echo $gtvHx('propietarios', 'veh_conductor_eliminar'); ?> hx-confirm="¿Retirar a <?php echo s((string) $c['nombre']); ?>?"><?php echo $gtvHidden; ?><input type="hidden" name="conductor_id" value="<?php echo (int) $c['id']; ?>"><button type="submit" class="text-secondary hover:text-red-600" aria-label="Retirar conductor"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button></form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <form <?php echo $gtvHx('propietarios', 'veh_conductor_guardar'); ?> class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
            <?php echo $gtvHidden; ?>
            <div class="md:col-span-2"><label for="gtv-cd-n" class="<?php echo s($gtvLabel); ?>">Nombre</label><input id="gtv-cd-n" name="nombre" required class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-cd-t" class="<?php echo s($gtvLabel); ?>">Teléfono</label><input id="gtv-cd-t" name="telefono" class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-cd-d" class="<?php echo s($gtvLabel); ?>">DNI / NIE</label><input id="gtv-cd-d" name="documento" class="<?php echo s($gtvInput); ?>"></div>
            <div><button type="submit" class="<?php echo s($gtvBtn2); ?>">Añadir</button></div>
        </form>
    </section>

<?php elseif ($gtvTab === 'documentos'):
    $docs = gtv_documentos($pdo, $gtvId);
    $tiposDoc = gtv_opciones('documento');
    $mediosOrdenes = gtv_documentos_ordenes($pdo, $gtvId);
?>
    <section class="<?php echo s($gtvCard); ?>" data-guia="ficha-documentos">
        <?php echo $gtvTitulo('Documentación', 'Documentos del vehículo', 'Permiso de circulación, ficha técnica, ITV, seguro, garantías, fotos…'); ?>
        <form <?php echo $gtvHx('documentos', 'veh_documento_subir', true); ?> class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
            <?php echo $gtvHidden; ?>
            <div><label for="gtv-doc-t" class="<?php echo s($gtvLabel); ?>">Tipo</label><select id="gtv-doc-t" name="tipo" class="<?php echo s($gtvSelect); ?>"><?php foreach ($tiposDoc as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div class="md:col-span-2"><label for="gtv-doc-f" class="<?php echo s($gtvLabel); ?>">Fichero</label><input id="gtv-doc-f" type="file" name="documento" required accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" capture="environment" class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-doc-c" class="<?php echo s($gtvLabel); ?>">Caduca (opcional)</label><input id="gtv-doc-c" type="date" name="caduca" class="<?php echo s($gtvInput); ?>"></div>
            <div><button type="submit" class="<?php echo s($gtvBtn); ?>">Subir</button></div>
        </form>
        <?php if ($docs === []): ?><p class="text-xs text-secondary">Sin documentos.</p><?php else: ?>
            <ul class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <?php foreach ($docs as $d): [$cadTxt, $cadTono] = $d['caduca'] ? gtv_itv_estado((string) $d['caduca']) : ['', 'neutral']; ?>
                    <li class="flex items-center justify-between gap-2 rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
                        <div class="min-w-0">
                            <a href="<?php echo s(app_path((string) $d['ruta'])); ?>" target="_blank" rel="noopener" hx-boost="false" class="block truncate text-xs font-semibold text-tertiary hover:underline"><?php echo s((string) $d['nombre']); ?></a>
                            <p class="label-mono text-[9px] text-secondary"><?php echo s($tiposDoc[(string) $d['tipo']] ?? (string) $d['tipo']); ?> · <?php echo s(gtv_fecha((string) $d['created_at'])); ?><?php if ($d['caduca']): ?> · <span class="<?php echo $cadTono === 'danger' ? 'text-red-700' : ($cadTono === 'warning' ? 'text-amber-700' : ''); ?>">caduca <?php echo s(gtv_fecha((string) $d['caduca'])); ?></span><?php endif; ?></p>
                        </div>
                        <form <?php echo $gtvHx('documentos', 'veh_documento_eliminar'); ?> hx-confirm="¿Eliminar este documento?"><?php echo $gtvHidden; ?><input type="hidden" name="documento_id" value="<?php echo (int) $d['id']; ?>"><button type="submit" class="text-secondary hover:text-red-600" aria-label="Eliminar documento"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button></form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <section class="<?php echo s($gtvCard); ?>">
        <?php echo $gtvTitulo('Documentación', 'Fotos y archivos de sus órdenes', 'Lo subido en Recepción y en la ficha de cada orden.'); ?>
        <?php if ($mediosOrdenes === []): ?><p class="text-xs text-secondary">Sin archivos en sus órdenes.</p><?php else: ?>
            <ul class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <?php foreach ($mediosOrdenes as $m): ?><li class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2"><a href="<?php echo s(app_path((string) $m['path'])); ?>" target="_blank" rel="noopener" hx-boost="false" class="block truncate text-xs font-semibold text-tertiary hover:underline"><?php echo s((string) ($m['original_name'] ?? 'archivo')); ?></a><p class="label-mono text-[9px] text-secondary">OT #<?php echo (int) $m['work_order_id']; ?> · <?php echo s(gtv_fecha((string) $m['created_at'])); ?></p></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

<?php elseif ($gtvTab === 'km'):
    $origenes = gtv_opciones('km_origen');
?>
    <section class="<?php echo s($gtvCard); ?>" data-guia="ficha-km">
        <?php echo $gtvTitulo('Kilometraje', 'Lecturas', 'Se registran en cada recepción y orden de trabajo; se avisa si una lectura es menor que otra anterior.'); ?>
        <form <?php echo $gtvHx('km', 'veh_km_registrar'); ?> class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <?php echo $gtvHidden; ?>
            <div><label for="gtv-km" class="<?php echo s($gtvLabel); ?>">Km</label><input id="gtv-km" name="km" inputmode="numeric" required class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-km-f" class="<?php echo s($gtvLabel); ?>">Fecha</label><input id="gtv-km-f" type="date" name="fecha" value="<?php echo s(date('Y-m-d')); ?>" class="<?php echo s($gtvInput); ?>"></div>
            <div><label for="gtv-km-n" class="<?php echo s($gtvLabel); ?>">Nota</label><input id="gtv-km-n" name="nota" class="<?php echo s($gtvInput); ?>"></div>
            <div><button type="submit" class="<?php echo s($gtvBtn2); ?>">Registrar lectura</button></div>
        </form>
        <?php if ($gtvLecturas === []): ?><p class="text-xs text-secondary">Sin lecturas registradas.</p><?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left"><th class="py-1 pr-3">Fecha</th><th class="py-1 pr-3 text-right">Km</th><th class="py-1 pr-3">Origen</th><th class="py-1 pr-3">Orden</th><th class="py-1">Usuario</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach (array_reverse($gtvLecturas) as $l): ?>
                        <tr class="<?php echo $l['incoherente'] ? 'text-red-700' : ''; ?>">
                            <td class="py-1.5 pr-3"><?php echo s(gtv_fecha((string) $l['fecha'])); ?></td>
                            <td class="py-1.5 pr-3 text-right font-semibold"><?php echo s(gtv_km($l['km'])); ?><?php echo $l['incoherente'] ? ' ⚠' : ''; ?></td>
                            <td class="py-1.5 pr-3"><?php echo s($origenes[(string) $l['origen']] ?? (string) $l['origen']); ?><?php echo trim((string) ($l['nota'] ?? '')) !== '' ? ' · ' . s((string) $l['nota']) : ''; ?></td>
                            <td class="py-1.5 pr-3"><?php echo $l['work_order_id'] ? '<a ' . $gtvOrden((int) $l['work_order_id']) . ' class="text-tertiary hover:underline">#' . (int) $l['work_order_id'] . '</a>' : '—'; ?></td>
                            <td class="py-1.5"><?php echo s((string) ($l['user_nombre'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

<?php elseif ($gtvTab === 'actividad'):
    $actividad = gtv_actividad($pdo, $gtvId);
?>
    <section class="<?php echo s($gtvCard); ?>" data-guia="ficha-actividad">
        <?php echo $gtvTitulo('Trazabilidad', 'Cambios en la ficha', 'Quién cambió cada dato, cuándo, y qué valor tenía antes.'); ?>
        <?php if ($actividad === []): ?><p class="text-xs text-secondary">Sin cambios registrados.</p><?php else: ?>
            <ol class="relative border-l border-secondary/20 ml-2 space-y-4">
                <?php foreach ($actividad as $a): $cambios = json_decode((string) ($a['cambios_json'] ?? ''), true) ?: []; ?>
                    <li class="ml-4">
                        <span class="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full bg-tertiary"></span>
                        <p class="text-sm font-semibold text-primary"><?php echo s((string) $a['resumen']); ?></p>
                        <?php if ($cambios !== []): ?>
                            <ul class="mt-1 space-y-0.5"><?php foreach ($cambios as $c): ?><li class="text-xs text-primary"><span class="text-secondary"><?php echo s((string) $c['campo']); ?>:</span> <span class="line-through text-secondary"><?php echo s((string) $c['antes']); ?></span> → <?php echo s((string) $c['despues']); ?></li><?php endforeach; ?></ul>
                        <?php endif; ?>
                        <p class="label-mono text-[9px] text-secondary"><?php echo s(gtv_fecha((string) $a['created_at'], true)); ?> · <?php echo s((string) (($a['user_nombre'] ?? '') !== '' ? $a['user_nombre'] : 'Sistema')); ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
        <?php if ($gtvResumen['visitas'] === 0): ?>
            <form <?php echo $gtvHx('actividad', 'veh_eliminar'); ?> hx-confirm="¿Eliminar este vehículo? No tiene órdenes; se borran su ficha, documentos y lecturas." class="border-t border-secondary/10 pt-3">
                <?php echo $gtvHidden; ?><button type="submit" class="<?php echo s($gtvBtn2); ?> text-red-700">Eliminar vehículo</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php // Expediente imprimible (se abre en una ventana aparte y el navegador permite guardarlo como PDF). ?>
<template data-gtv-expediente="1">
    <h1><?php echo s(gtv_identificador($gtvV)); ?> · <?php echo s($gtvNombre); ?></h1>
    <p class="sub"><?php echo s($gtvTipo['label']); ?> · Propietario: <?php echo s((string) ($gtvV['client_name'] ?? '—')); ?> · Km: <?php echo s(gtv_km($gtvV['mileage'])); ?> · Expediente generado el <?php echo s(date('d/m/Y H:i')); ?></p>
    <h2>Datos del vehículo</h2>
    <table><tbody>
        <tr><th>Matrícula</th><td><?php echo (int) ($gtvV['sin_matricula'] ?? 0) === 1 ? 'Sin matrícula' : s((string) $gtvV['plate']); ?></td><th>Bastidor / nº serie</th><td><?php echo s((string) ($gtvV['vin'] ?? '—')); ?></td></tr>
        <tr><th>Marca y modelo</th><td><?php echo s($gtvNombre ?: '—'); ?></td><th>Año</th><td><?php echo s((string) ($gtvV['model_year'] ?? '—')); ?></td></tr>
        <?php $par = []; foreach (gtv_campos_ficha() as $k => [$l]) { if (($gtvV[$k] ?? null) !== null && ($gtvV[$k] ?? '') !== '') { $par[] = [$l, $gtvValor($k, $gtvV[$k])]; } }
        foreach (array_chunk($par, 2) as $fila): ?><tr><?php foreach ($fila as [$l, $val]): ?><th><?php echo s($l); ?></th><td><?php echo s($val); ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table>
    <h2>Historial en el taller (<?php echo count($gtvHistorialTodo); ?> visitas)</h2>
    <?php foreach ($gtvHistorialTodo as $e): ?>
        <div class="orden">
            <h3><?php echo s(gtv_fecha($e['fecha'])); ?> · <?php echo s($gtvNum((int) $e['id'])); ?> · <?php echo s(gtv_km($e['km'])); ?> · <?php echo s(gtv_dinero((float) $e['importe'])); ?><?php echo $e['factura'] !== '' ? ' · Factura ' . s($e['factura']) : ''; ?></h3>
            <p><b>Motivo:</b> <?php echo s($e['motivo'] ?: '—'); ?></p>
            <?php if ($e['diagnosis']): ?><p><b>Diagnosis:</b> <?php echo s(implode(' · ', $e['diagnosis'])); ?></p><?php endif; ?>
            <?php if ($e['trabajos']): ?><p><b>Trabajos:</b> <?php echo s(implode(' · ', $e['trabajos'])); ?></p><?php endif; ?>
            <?php if ($e['piezas']): ?><p><b>Piezas:</b> <?php echo s(implode(' · ', $e['piezas'])); ?></p><?php endif; ?>
            <?php if ($e['garantia'] !== ''): ?><p><b>Garantía:</b> <?php echo s($e['garantia']); ?></p><?php endif; ?>
            <?php if ($e['recomendaciones'] !== ''): ?><p><b>Recomendaciones:</b> <?php echo s($e['recomendaciones']); ?></p><?php endif; ?>
            <p class="sub"><?php echo s($e['status_label']); ?><?php echo $e['entregada'] !== '' ? ' el ' . s(gtv_fecha($e['entregada'])) : ''; ?> · Cliente: <?php echo s($e['cliente']); ?><?php echo $e['mecanicos'] ? ' · Intervino: ' . s(implode(', ', $e['mecanicos'])) : ''; ?></p>
        </div>
    <?php endforeach; ?>
</template>
</div>
<script data-fragment-script="gtv-ficha-expediente">
(() => {
    const root = document.querySelector('[data-gtv-ficha="<?php echo $gtvId; ?>"]');
    if (!root || root.dataset.gtvBound === '1') return;
    root.dataset.gtvBound = '1';
    root.addEventListener('click', (ev) => {
        const b = ev.target instanceof Element ? ev.target.closest('[data-gtv-imprimir]') : null;
        if (!b) return;
        const tpl = root.querySelector('template[data-gtv-expediente]');
        const w = window.open('', '_blank');
        if (!tpl || !w) return;
        const css = 'body{font:12px/1.45 system-ui,sans-serif;color:#111;margin:24px}h1{font-size:20px;margin:0}h2{font-size:14px;margin:18px 0 6px;border-bottom:1px solid #ccc;padding-bottom:3px}h3{font-size:12px;margin:0 0 4px}.sub{color:#555;font-size:11px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #ddd;padding:4px 6px;text-align:left;vertical-align:top}th{background:#f3f3f3;width:18%}.orden{border:1px solid #ddd;border-radius:6px;padding:8px 10px;margin:8px 0;break-inside:avoid}p{margin:2px 0}';
        w.document.write('<!doctype html><html lang="es"><head><meta charset="utf-8"><style>' + css + '</style></head><body>' + tpl.innerHTML + '</body></html>');
        w.document.close();
        // Sin literal de título en el HTML: htmx lo tomaría como título de la pestaña del CRM.
        w.document.title = <?php echo json_encode('Expediente ' . gtv_identificador($gtvV), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        w.focus();
        setTimeout(() => w.print(), 300);
    });
})();
</script>
