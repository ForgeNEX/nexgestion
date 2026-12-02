<?php
/**
 * Vehículos · panel (referencia: flota_panel). Búsqueda rápida por matrícula,
 * bastidor, cliente, teléfono, nº de orden o nº de factura; KPIs clicables;
 * filtro por tipo de vehículo; vista tabla ⇄ tarjetas recordada en el navegador.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/vehiculos.php';

$gtvF = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'tipo' => trim((string) ($_GET['tipo'] ?? '')),
    'kpi' => trim((string) ($_GET['kpi'] ?? '')),
];
$gtvPagina = max(1, (int) ($_GET['p'] ?? 1));
$gtvPorPagina = 24;
$gtvDatos = ['filas' => [], 'total' => 0, 'kpis' => [], 'exacta' => null];
$gtvFallo = '';
try {
    $gtvDatos = gtv_listado($pdo, $gtvF, $gtvPagina, $gtvPorPagina);
} catch (Throwable $e) {
    error_log('[gestion_taller] gtv_vehiculos: ' . $e->getMessage());
    $gtvFallo = 'No se pudo cargar el listado de vehículos.';
}
$gtvSettings = gt_settings_get($pdo);
$gtvTipos = gtv_tipos();
$gtvPaginas = max(1, (int) ceil($gtvDatos['total'] / $gtvPorPagina));
$gtvUrl = static function (array $cambios = []) use ($gtvF): string {
    $p = array_filter(array_merge($gtvF, $cambios), static fn ($v) => $v !== '' && $v !== null);
    return $p === [] ? '' : '&' . http_build_query($p);
};
$gtvNav = static fn (string $qs): string => 'href="admin.php?view=gtv_vehiculos' . s($qs) . '" hx-get="router.php?view=gtv_vehiculos' . s($qs) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_vehiculos' . s($qs) . '"';
$gtvFicha = static fn (int $id, string $tab = 'resumen'): string => 'href="admin.php?view=gtv_ficha&amp;id=' . $id . '&amp;tab=' . $tab . '" hx-get="router.php?view=gtv_ficha&amp;id=' . $id . '&amp;tab=' . $tab . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_ficha&amp;id=' . $id . '&amp;tab=' . $tab . '"';
$gtvKpis = [
    '' => ['Vehículos', 'todos', 'car', 'info'],
    'en_taller' => ['En el taller ahora', 'en_taller', 'wrench', 'info'],
    'itv' => ['ITV caducada o en 30 días', 'itv', 'calendar-clock', 'warning'],
    'mantenimiento' => ['Mantenimiento próximo (fecha o km)', 'mantenimiento', 'calendar-check', 'warning'],
    'seguro' => ['Seguro vence en 30 días', 'seguro', 'shield', 'warning'],
    'inactivos' => ['Sin visitas en 12 meses', 'inactivos', 'clock', 'neutral'],
];
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtv-panel="1">
    <?php if ($gtvFallo !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s($gtvFallo); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2" data-guia="vehiculos-acciones">
        <a href="admin.php?view=gtv_form" hx-get="router.php?view=gtv_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_form" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Nuevo vehículo</a>
        <a href="admin.php?view=gtv_trabajos" hx-get="router.php?view=gtv_trabajos" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_trabajos" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2">Trabajos habituales</a>
        <a href="admin.php?view=gt_recepcion" hx-get="router.php?view=gt_recepcion" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gt_recepcion" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2">Nueva recepción</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Vehículos';
    $moduleHeroDescription = 'Ficha única de cada vehículo (coche, moto, bici, patinete, furgoneta…) con todo su historial en el taller.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtv_vehiculos'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <!-- Búsqueda rápida: la matrícula es el acceso principal -->
    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-sync="this:replace" data-guia="vehiculos-busqueda" class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="view" value="gtv_vehiculos">
        <?php if ($gtvF['tipo'] !== ''): ?><input type="hidden" name="tipo" value="<?php echo s($gtvF['tipo']); ?>"><?php endif; ?>
        <?php if ($gtvF['kpi'] !== ''): ?><input type="hidden" name="kpi" value="<?php echo s($gtvF['kpi']); ?>"><?php endif; ?>
        <div class="grow min-w-[16rem]">
            <label for="gtv-q" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Buscar vehículo</label>
            <input id="gtv-q" name="q" value="<?php echo s($gtvF['q']); ?>" autocomplete="off" autofocus placeholder="Matrícula, bastidor, cliente, teléfono, DNI/CIF, nº de orden o factura, o texto del historial (pieza, código de avería…)" class="<?php echo s(ui_field_classes('text')); ?> text-base">
        </div>
        <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('search', 'h-4 w-4'); ?>></i>Buscar</button>
        <?php if ($gtvF['q'] !== '' || $gtvF['tipo'] !== '' || $gtvF['kpi'] !== ''): ?>
            <a <?php echo $gtvNav(''); ?> class="label-mono text-[10px] text-secondary hover:text-primary underline">Limpiar</a>
        <?php endif; ?>
    </form>

    <?php if ($gtvF['q'] !== '' && mb_strlen($gtvF['q']) >= 3): ?><p class="label-mono text-[10px] text-secondary">La búsqueda incluye el historial: notas, trabajos, piezas y referencias, códigos de avería, diagnosis y recomendaciones.</p><?php endif; ?>
    <?php if ($gtvDatos['exacta'] !== null): ?>
        <div data-guia="vehiculos-exacta" class="rounded-md border border-tertiary/30 bg-tertiary/10 px-4 py-3 flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-primary">Matrícula encontrada: <strong><?php echo s(strtoupper($gtvF['q'])); ?></strong></p>
            <a <?php echo $gtvFicha((int) $gtvDatos['exacta'], 'historial'); ?> class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex">Abrir ficha e historial</a>
        </div>
    <?php endif; ?>

    <!-- KPIs clicables -->
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3" data-guia="vehiculos-kpis">
        <?php foreach ($gtvKpis as $k => [$label, $campo, $icono, $tono]): $on = $gtvF['kpi'] === $k; ?>
            <a <?php echo $gtvNav($gtvUrl(['kpi' => $on ? '' : $k, 'p' => ''])); ?> class="rounded-lg border p-3 <?php echo $on ? 'border-tertiary/40 bg-tertiary/10 ring-1 ring-tertiary/30' : 'border-secondary/10 bg-surface hover:border-tertiary/30'; ?>">
                <div class="flex items-start justify-between gap-2">
                    <p class="text-[11px] text-secondary leading-tight"><?php echo s($label); ?></p>
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-md border <?php echo s(gtv_tono_clases($tono)); ?>"><i <?php echo core_icon_attrs($icono, 'h-4 w-4'); ?>></i></span>
                </div>
                <p class="text-xl font-bold text-primary mt-1"><?php echo (int) ($gtvDatos['kpis'][$campo] ?? 0); ?></p>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Tipo de vehículo -->
    <div class="flex flex-wrap items-center gap-1.5" data-guia="vehiculos-tipos">
        <a <?php echo $gtvNav($gtvUrl(['tipo' => '', 'p' => ''])); ?> class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs <?php echo $gtvF['tipo'] === '' ? 'border-tertiary/40 bg-tertiary/10 text-tertiary' : 'border-secondary/15 text-secondary hover:text-primary'; ?>">Todos</a>
        <?php foreach ($gtvTipos as $k => $t): $on = $gtvF['tipo'] === $k; ?>
            <a <?php echo $gtvNav($gtvUrl(['tipo' => $on ? '' : $k, 'p' => ''])); ?> class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs <?php echo $on ? 'border-tertiary/40 bg-tertiary/10 text-tertiary' : 'border-secondary/15 text-secondary hover:text-primary'; ?>"><i <?php echo core_icon_attrs($t['icon'], 'h-3.5 w-3.5'); ?>></i><?php echo s($t['label']); ?></a>
        <?php endforeach; ?>
    </div>

    <div class="flex items-center justify-between gap-2">
        <p class="label-mono text-[10px] text-secondary"><?php echo (int) $gtvDatos['total']; ?> vehículo(s)</p>
        <div class="inline-flex rounded-md border border-secondary/15 p-0.5" role="group" aria-label="Vista" data-guia="vehiculos-vista">
            <button type="button" data-gtv-vista="tabla" class="px-2.5 py-1 rounded text-xs text-secondary" aria-pressed="true"><i <?php echo core_icon_attrs('list', 'h-4 w-4'); ?>></i><span class="sr-only">Tabla</span></button>
            <button type="button" data-gtv-vista="tarjetas" class="px-2.5 py-1 rounded text-xs text-secondary" aria-pressed="false"><i <?php echo core_icon_attrs('layout-grid', 'h-4 w-4'); ?>></i><span class="sr-only">Tarjetas</span></button>
        </div>
    </div>

    <?php if ($gtvDatos['filas'] === []): ?>
        <div class="bg-surface rounded-lg border border-secondary/10 p-8 text-center">
            <p class="text-sm text-secondary">No hay vehículos que coincidan.</p>
            <?php if ($gtvF['q'] !== ''): ?><a href="admin.php?view=gtv_form&amp;plate=<?php echo s(rawurlencode($gtvF['q'])); ?>" hx-get="router.php?view=gtv_form&amp;plate=<?php echo s(rawurlencode($gtvF['q'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_form" data-guia="vehiculos-alta-rapida" class="mt-3 <?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Dar de alta «<?php echo s($gtvF['q']); ?>»</a><?php endif; ?>
        </div>
    <?php else: ?>
        <!-- Tabla -->
        <div data-gtv-bloque="tabla" data-guia="vehiculos-listado" class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10">
                    <th class="px-3 py-2">Vehículo</th><th class="px-3 py-2">Propietario</th><th class="px-3 py-2 text-right">Km</th><th class="px-3 py-2 text-right">Visitas</th><th class="px-3 py-2">Última visita</th><th class="px-3 py-2">ITV</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2"></th>
                </tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php
                    $gtvSusMap = [];
                    // Un solo vocabulario: «En taller · <fase del flujo>» (sin flujo, el estado del taller).
                    require_once __DIR__ . '/../lib/panel_indicadores.php';
                    $gtvFases = gtpi_fases_de_ordenes($pdo, array_values(array_filter(array_column($gtvDatos['filas'], 'orden_abierta'))), $gtvSettings);
                    if (is_file(__DIR__ . '/../lib/sustitucion.php')) {
                        require_once __DIR__ . '/../lib/sustitucion.php';
                        $gtvSusMap = gtsus_de_vehiculos($pdo, array_column($gtvDatos['filas'], 'id'));
                    }
                    ?>
                    <?php foreach ($gtvDatos['filas'] as $r): $t = gtv_tipo($r['tipo']); [$itvTxt, $itvTono] = gtv_itv_estado($r['itv_caducidad'] ?? null, $t['itv']); ?>
                        <tr class="hover:bg-neutral/30">
                            <td class="px-3 py-2">
                                <a <?php echo $gtvFicha((int) $r['id']); ?> class="flex items-center gap-2 min-w-0">
                                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-tertiary/10 text-tertiary" title="<?php echo s($t['label']); ?>"><i <?php echo core_icon_attrs($t['icon'], 'h-4 w-4'); ?>></i></span>
                                    <span class="min-w-0"><span class="block font-bold text-primary"><?php echo s(gtv_identificador($r)); ?><?php if (($gtvSusMap[(int) $r['id']]['texto'] ?? '') !== ''): ?> <span class="<?php echo s(ui_badge_classes($gtvSusMap[(int) $r['id']]['tono'])); ?> inline-flex align-middle font-normal" data-gtv-sus-badge="1"><?php echo s($gtvSusMap[(int) $r['id']]['texto']); ?></span><?php endif; ?></span><span class="block text-xs text-secondary truncate"><?php echo s(trim((string) $r['brand'] . ' ' . (string) $r['model'] . ' ' . (string) ($r['version'] ?? '') . ' ' . (string) ($r['model_year'] ?? ''))); ?></span></span>
                                </a>
                            </td>
                            <td class="px-3 py-2 text-primary"><?php echo s((string) ($r['client_name'] ?? '—')); ?></td>
                            <td class="px-3 py-2 text-right whitespace-nowrap"><?php echo s(gtv_km($r['mileage'])); ?></td>
                            <td class="px-3 py-2 text-right"><?php echo (int) $r['visitas']; ?></td>
                            <td class="px-3 py-2 whitespace-nowrap"><?php echo s(gtv_fecha((string) ($r['ultima'] ?? ''))); ?></td>
                            <td class="px-3 py-2"><span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtv_tono_clases($itvTono)); ?>"><?php echo s($itvTxt); ?></span></td>
                            <td class="px-3 py-2">
                                <?php if ($r['orden_abierta']): ?>
                                    <a href="admin.php?view=gtot_orden&amp;id=<?php echo (int) $r['orden_abierta']['id']; ?>" hx-get="router.php?view=gtot_orden&amp;id=<?php echo (int) $r['orden_abierta']['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtot_orden&amp;id=<?php echo (int) $r['orden_abierta']['id']; ?>" class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtv_tono_clases('info')); ?>">En taller · <?php echo s(isset($gtvFases[(int) $r['orden_abierta']['id']]) ? gtpi_etiqueta($gtvFases[(int) $r['orden_abierta']['id']]) : gt_status_label($gtvSettings, (string) $r['orden_abierta']['status'])); ?></a>
                                <?php elseif ($r['ficha'] === null): ?>
                                    <span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtv_tono_clases('warning')); ?>">Ficha incompleta</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2 text-right whitespace-nowrap"><a <?php echo $gtvFicha((int) $r['id'], 'historial'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Historial</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Tarjetas -->
        <div data-gtv-bloque="tarjetas" hidden class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
            <?php foreach ($gtvDatos['filas'] as $r): $t = gtv_tipo($r['tipo']); [$itvTxt, $itvTono] = gtv_itv_estado($r['itv_caducidad'] ?? null, $t['itv']); ?>
                <a <?php echo $gtvFicha((int) $r['id']); ?> class="block rounded-lg border <?php echo $r['orden_abierta'] ? 'border-tertiary/40' : 'border-secondary/10'; ?> bg-surface p-4 hover:border-tertiary/40">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-tertiary/10 text-tertiary"><i <?php echo core_icon_attrs($t['icon'], 'h-5 w-5'); ?>></i></span>
                            <div class="min-w-0"><p class="font-bold text-primary"><?php echo s(gtv_identificador($r)); ?></p><p class="text-xs text-secondary truncate"><?php echo s(trim((string) $r['brand'] . ' ' . (string) $r['model'])); ?></p></div>
                        </div>
                        <span class="label-mono text-[9px] text-secondary"><?php echo s($t['label']); ?></span>
                    </div>
                    <p class="mt-2 text-xs text-primary truncate"><?php echo s((string) ($r['client_name'] ?? '—')); ?></p>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <span class="rounded border border-secondary/15 px-1.5 py-0.5 label-mono text-[9px] text-secondary"><?php echo s(gtv_km($r['mileage'])); ?></span>
                        <span class="rounded border border-secondary/15 px-1.5 py-0.5 label-mono text-[9px] text-secondary"><?php echo (int) $r['visitas']; ?> visita(s)</span>
                        <?php if ($t['itv']): ?><span class="rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtv_tono_clases($itvTono)); ?>">ITV: <?php echo s($itvTxt); ?></span><?php endif; ?>
                        <?php if ($r['orden_abierta']): ?><span class="rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtv_tono_clases('info')); ?>">En taller</span><?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($gtvPaginas > 1): ?>
            <nav class="flex items-center justify-center gap-1" aria-label="Páginas">
                <?php for ($i = max(1, $gtvPagina - 3); $i <= min($gtvPaginas, $gtvPagina + 3); $i++): ?>
                    <a <?php echo $gtvNav($gtvUrl(['p' => $i])); ?> class="rounded-md px-3 py-1 text-xs <?php echo $i === $gtvPagina ? 'bg-tertiary text-white' : 'text-secondary hover:text-primary border border-secondary/15'; ?>"><?php echo $i; ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script data-fragment-script="gtv-panel-vista">
(() => {
    const root = document.querySelector('[data-gtv-panel="1"]');
    if (!root || root.dataset.gtvBound === '1') return;
    root.dataset.gtvBound = '1';
    let vista = 'tabla';
    try { vista = localStorage.getItem('gtvVista') || 'tabla'; } catch (e) {}
    const pintar = () => {
        root.querySelectorAll('[data-gtv-bloque]').forEach((el) => { el.hidden = el.getAttribute('data-gtv-bloque') !== vista; });
        root.querySelectorAll('[data-gtv-vista]').forEach((b) => {
            const on = b.getAttribute('data-gtv-vista') === vista;
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            b.classList.toggle('bg-tertiary/10', on);
            b.classList.toggle('text-tertiary', on);
        });
    };
    root.addEventListener('click', (ev) => {
        const b = ev.target instanceof Element ? ev.target.closest('[data-gtv-vista]') : null;
        if (!b) return;
        vista = b.getAttribute('data-gtv-vista') || 'tabla';
        try { localStorage.setItem('gtvVista', vista); } catch (e) {}
        pintar();
    });
    pintar();
})();
</script>
