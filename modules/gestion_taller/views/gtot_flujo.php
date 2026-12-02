<?php
/**
 * Orden de trabajo y flujo operativo · tablero de órdenes por fase.
 * Las fases son las configuradas por la empresa en gtot_ajustes. Cada orden del
 * taller aparece aquí automáticamente (se incorpora al flujo la primera vez).
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/orden_flujo.php';

gt_workshop_ensure_operational_schema($pdo);
gtot_ensure_schema($pdo);

$gtotQ = trim((string) ($_GET['q'] ?? ''));
$gtotSoloPausadas = (string) ($_GET['pausadas'] ?? '') === '1';
$gtotEntregadas = (string) ($_GET['entregadas'] ?? '') === '1';
$gtotFiltroFase = trim((string) ($_GET['fase'] ?? ''));
// Filtros que tenía el antiguo kanban «Estado del taller» (tablero único desde 1.7.0).
$gtotResp = max(0, (int) ($_GET['assigned_user_id'] ?? 0));
$gtotPrio = array_key_exists((string) ($_GET['priority'] ?? ''), gt_priority_options()) ? (string) $_GET['priority'] : '';
// Accesos rápidos del Panel: stalled (sin avance), today (entrega hoy), unassigned (sin responsable), high (alta/urgente).
$gtotAtencion = in_array((string) ($_GET['attention'] ?? ''), ['stalled', 'today', 'unassigned', 'high'], true) ? (string) $_GET['attention'] : '';

$gtotFases = gtot_fases($pdo);
if ($gtotFiltroFase !== '' && !isset($gtotFases[$gtotFiltroFase])) {
    $gtotFiltroFase = '';
}
$gtotListado = ['filas' => [], 'cuentas' => [], 'pausadas' => 0];
$gtotFallo = '';
try {
    $gtotListado = gtot_listado($pdo, $gtotFiltroFase, $gtotQ, $gtotSoloPausadas, $gtotEntregadas);
} catch (Throwable $e) {
    error_log('[gestion_taller] gtot_flujo: ' . $e->getMessage());
    $gtotFallo = 'No se pudo cargar el flujo de órdenes.';
}
$gtotSettings = gt_settings_get($pdo);
// Orden «sin avance»: supera el límite de horas de su etapa (Config Taller › Control diario).
$gtotSinAvance = static function (array $o) use ($gtotSettings): bool {
    if ((string) $o['status'] === 'entregado') {
        return false;
    }
    $limite = gt_status_stale_threshold_hours($gtotSettings, (string) $o['status']);
    return $limite > 0 && gt_elapsed_hours((string) ($o['fase_desde'] ?? '')) >= $limite;
};
if ($gtotResp > 0 || $gtotPrio !== '' || $gtotAtencion !== '') {
    $gtotListado['filas'] = array_values(array_filter($gtotListado['filas'], static fn (array $o): bool =>
        ($gtotResp === 0 || (int) ($o['assigned_user_id'] ?? 0) === $gtotResp)
        && ($gtotPrio === '' || (string) $o['priority'] === $gtotPrio)
        && match ($gtotAtencion) {
            'stalled' => $gtotSinAvance($o),
            'today' => (string) $o['status'] !== 'entregado' && substr((string) ($o['promised_delivery_at'] ?? ''), 0, 10) === date('Y-m-d'),
            'unassigned' => (string) $o['status'] !== 'entregado' && (int) ($o['assigned_user_id'] ?? 0) === 0,
            'high' => (string) $o['status'] !== 'entregado' && in_array((string) $o['priority'], ['alta', 'urgente'], true),
            default => true,
        }));
}
$gtotEstancadas = count(array_filter($gtotListado['filas'], $gtotSinAvance));
$gtotUsuarios = gt_fetch_active_users_basic($pdo, 400);
$gtotNumeros = [];
if (is_file(__DIR__ . '/../lib/facturacion.php')) {
    require_once __DIR__ . '/../lib/facturacion.php';
    $gtotNumeros = function_exists('gtf_numeros') ? gtf_numeros($pdo, array_column($gtotListado['filas'], 'id')) : [];
}
$gtotCausas = gtot_causas_pausa();
$gtotPorFase = [];
foreach ($gtotListado['filas'] as $fila) {
    $gtotPorFase[(string) $fila['fase']][] = $fila;
}
$gtotColumnas = array_filter($gtotFases, static function (array $f, string $slug) use ($gtotFiltroFase, $gtotEntregadas): bool {
    if ($gtotFiltroFase !== '') {
        return $slug === $gtotFiltroFase;
    }
    return $gtotEntregadas || empty($f['final']);
}, ARRAY_FILTER_USE_BOTH);
$gtotNav = static fn (string $router, string $admin): string => 'href="' . s($admin) . '" hx-get="' . s($router) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($admin) . '"';
$gtotQs = static function (array $cambios) use ($gtotQ, $gtotSoloPausadas, $gtotEntregadas, $gtotFiltroFase, $gtotResp, $gtotPrio, $gtotAtencion): string {
    $p = array_merge(['q' => $gtotQ, 'pausadas' => $gtotSoloPausadas ? '1' : '', 'entregadas' => $gtotEntregadas ? '1' : '', 'fase' => $gtotFiltroFase, 'assigned_user_id' => $gtotResp ?: '', 'priority' => $gtotPrio, 'attention' => $gtotAtencion], $cambios);
    $p = array_filter($p, static fn ($v) => $v !== '' && $v !== null);
    return $p === [] ? '' : '&' . http_build_query($p);
};
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtot-flujo="1" hx-history="false" data-gtot-mover-url="<?php echo s('router.php?view=gtot_flujo&action=ot_cambiar_fase&ajax=1'); ?>" data-gtot-recarga-url="<?php echo s('router.php?view=gtot_flujo' . $gtotQs([])); ?>">
    <?php if ($gtotFallo !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s($gtotFallo); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <a data-guia="flujo-nueva" <?php echo $gtotNav('router.php?view=gt_recepcion', 'admin.php?view=gt_recepcion'); ?> class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Nueva recepción</a>
        <a data-guia="flujo-configurar" <?php echo $gtotNav('router.php?view=gtot_ajustes', 'admin.php?view=gtot_ajustes'); ?> class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('settings', 'h-4 w-4'); ?>></i>Configurar fases</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Flujo de órdenes';
    $moduleHeroDescription = 'Orden de trabajo y flujo operativo: cada orden con sus tareas, diagnosis, presupuesto, autorización, materiales, comunicaciones, control final y cierre.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtot_flujo'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php /* Las reglas de las fases se aplican igual en el tablero, la ficha y las dos apps. */ ?>

    <!-- Resumen por fase -->
    <section data-guia="flujo-resumen" class="bg-surface rounded-lg border border-secondary/10 p-4 overflow-x-auto">
        <div class="flex min-w-max items-stretch gap-2">
            <a <?php echo $gtotNav('router.php?view=gtot_flujo' . $gtotQs(['fase' => '']), 'admin.php?view=gtot_flujo' . $gtotQs(['fase' => ''])); ?>
               class="rounded-md border px-3 py-2 <?php echo $gtotFiltroFase === '' ? 'border-tertiary/40 bg-tertiary/10' : 'border-secondary/15 bg-neutral/30 hover:border-tertiary/30'; ?>">
                <p class="label-mono text-[9px] text-secondary">Todas</p>
                <p class="text-lg font-bold text-primary" data-gtot-cuenta-total data-testid="gtot-cuenta-todas"><?php echo array_sum(array_map(static fn ($s, $n) => empty($gtotFases[$s]['final']) ? $n : 0, array_keys($gtotListado['cuentas']), $gtotListado['cuentas'])); ?></p>
            </a>
            <?php foreach ($gtotFases as $slug => $f): $on = $gtotFiltroFase === $slug; ?>
                <a <?php echo $gtotNav('router.php?view=gtot_flujo' . $gtotQs(['fase' => $on ? '' : $slug]), 'admin.php?view=gtot_flujo' . $gtotQs(['fase' => $on ? '' : $slug])); ?>
                   class="rounded-md border px-3 py-2 w-28 <?php echo $on ? 'border-tertiary/40 bg-tertiary/10' : 'border-secondary/15 bg-neutral/30 hover:border-tertiary/30'; ?>"
                   title="<?php echo s((string) ($f['hint'] ?? '')); ?>">
                    <p class="label-mono text-[9px] text-secondary truncate"><?php echo s((string) $f['label']); ?></p>
                    <p class="text-lg font-bold text-primary" data-gtot-cuenta="<?php echo s((string) $slug); ?>" data-gtot-final="<?php echo empty($f['final']) ? '0' : '1'; ?>" data-testid="gtot-cuenta-<?php echo s((string) $slug); ?>"><?php echo (int) ($gtotListado['cuentas'][$slug] ?? 0); ?></p>
                </a>
            <?php endforeach; ?>
            <a data-guia="flujo-pausa" <?php echo $gtotNav('router.php?view=gtot_flujo' . $gtotQs(['pausadas' => $gtotSoloPausadas ? '' : '1']), 'admin.php?view=gtot_flujo' . $gtotQs(['pausadas' => $gtotSoloPausadas ? '' : '1'])); ?>
               class="rounded-md border px-3 py-2 <?php echo $gtotSoloPausadas ? 'border-amber-500/40 bg-amber-500/10' : 'border-secondary/15 bg-neutral/30 hover:border-amber-500/30'; ?>">
                <p class="label-mono text-[9px] text-amber-700">En pausa</p>
                <p class="text-lg font-bold text-primary"><?php echo (int) $gtotListado['pausadas']; ?></p>
            </a>
            <a data-guia="flujo-sinavance" <?php echo $gtotNav('router.php?view=gtot_flujo' . $gtotQs(['attention' => $gtotAtencion === 'stalled' ? '' : 'stalled']), 'admin.php?view=gtot_flujo' . $gtotQs(['attention' => $gtotAtencion === 'stalled' ? '' : 'stalled'])); ?>
               class="rounded-md border px-3 py-2 <?php echo $gtotAtencion === 'stalled' ? 'border-red-500/40 bg-red-500/10' : 'border-secondary/15 bg-neutral/30 hover:border-red-500/30'; ?>">
                <p class="label-mono text-[9px] text-red-700">Sin avance</p>
                <p class="text-lg font-bold text-primary"><?php echo (int) $gtotEstancadas; ?></p>
            </a>
        </div>
    </section>

    <form data-guia="flujo-filtros" method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex flex-wrap items-end gap-3">
        <input type="hidden" name="view" value="gtot_flujo">
        <?php if ($gtotFiltroFase !== ''): ?><input type="hidden" name="fase" value="<?php echo s($gtotFiltroFase); ?>"><?php endif; ?>
        <div class="grow max-w-md"><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gtot-q">Buscar</label>
            <input id="gtot-q" name="q" value="<?php echo s($gtotQ); ?>" placeholder="Matrícula, cliente, nº de orden, responsable, plaza…" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        <div><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gtot-f-resp">Responsable</label>
            <select id="gtot-f-resp" name="assigned_user_id" class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Todos</option><?php foreach ($gtotUsuarios as $u): ?><option value="<?php echo (int) $u['id']; ?>" <?php echo $gtotResp === (int) $u['id'] ? 'selected' : ''; ?>><?php echo s((string) ($u['name'] ?? 'Usuario')); ?></option><?php endforeach; ?></select></div>
        <div><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gtot-f-prio">Prioridad</label>
            <select id="gtot-f-prio" name="priority" class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Todas</option><?php foreach (gt_priority_options() as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo $gtotPrio === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?></select></div>
        <?php if ($gtotAtencion !== ''): ?><input type="hidden" name="attention" value="<?php echo s($gtotAtencion); ?>"><?php endif; ?>
        <label class="inline-flex items-center gap-2 text-xs text-secondary"><input type="checkbox" name="pausadas" value="1" <?php echo $gtotSoloPausadas ? 'checked' : ''; ?>> Solo en pausa</label>
        <label class="inline-flex items-center gap-2 text-xs text-secondary"><input type="checkbox" name="entregadas" value="1" <?php echo $gtotEntregadas ? 'checked' : ''; ?>> Mostrar entregadas</label>
        <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Filtrar</button>
    </form>

    <!-- Tablero por fase -->
    <div data-guia="flujo-tablero" class="overflow-x-auto pb-2">
        <div class="flex min-w-max items-start gap-3">
            <?php foreach ($gtotColumnas as $slug => $f): $filas = $gtotPorFase[$slug] ?? []; ?>
                <section class="w-72 shrink-0 rounded-lg border border-secondary/10 bg-surface" data-gtot-columna="<?php echo s((string) $slug); ?>"<?php echo !empty($f['final']) ? ' data-gtot-final="1"' : ''; ?> aria-label="<?php echo s((string) $f['label']); ?>">
                    <header class="flex items-center justify-between gap-2 border-b border-secondary/10 px-3 py-2">
                        <div class="min-w-0">
                            <h3 class="font-display font-bold text-primary uppercase tracking-tight text-sm truncate"><?php echo s((string) $f['label']); ?></h3>
                            <p class="text-[10px] text-secondary truncate"><?php echo s((string) ($f['hint'] ?? '')); ?></p>
                        </div>
                        <span class="label-mono text-[10px] rounded-full bg-secondary/15 px-2 py-0.5 text-primary" data-gtot-columna-cuenta><?php echo count($filas); ?></span>
                    </header>
                    <div class="space-y-2 p-2 max-h-[65vh] overflow-y-auto">
                        <?php if ($filas === []): ?><p class="px-1 py-3 text-center text-[11px] text-secondary">Sin órdenes</p><?php endif; ?>
                        <?php foreach ($filas as $o):
                            $horas = gt_elapsed_hours((string) ($o['fase_desde'] ?? ''));
                            $pausa = (int) $o['pausada'] === 1 && (string) $o['status'] !== 'entregado';
                            $atasco = $gtotSinAvance($o);
                        ?>
                            <a <?php echo $gtotNav('router.php?view=gtot_orden&id=' . (int) $o['id'], 'admin.php?view=gtot_orden&id=' . (int) $o['id']); ?>
                               draggable="<?php echo $pausa || (string) $o['status'] === 'entregado' ? 'false' : 'true'; ?>" data-gtot-tarjeta="<?php echo (int) $o['id']; ?>" data-gtot-fase="<?php echo s((string) $o['fase']); ?>"
                               class="block rounded-md border <?php echo $pausa ? 'border-amber-500/40 bg-amber-500/5' : ($atasco ? 'border-red-500/40 bg-red-500/5' : 'border-secondary/15 bg-neutral/30'); ?> p-3 hover:border-tertiary/40">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-bold text-primary"><?php echo s((string) $o['plate']); ?></span>
                                    <span data-ds-component="badge" data-ds-accent="<?php echo s(gt_priority_accent((string) $o['priority'])); ?>" class="label-mono text-[8px] rounded border border-secondary/20 px-1.5 py-0.5 text-primary"><?php echo s(gt_priority_label((string) $o['priority'])); ?></span>
                                </div>
                                <p class="text-xs text-primary truncate"><?php echo s((string) $o['client_name']); ?> · <?php echo s(trim((string) $o['brand'] . ' ' . (string) $o['model'])); ?></p>
                                <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s($gtotNumeros[(int) $o['id']] ?? ('OT #' . (int) $o['id'])); ?> · <?php echo s((string) (($o['assigned_user_name'] ?? '') !== '' ? $o['assigned_user_name'] : 'Sin responsable')); ?><?php echo trim((string) ($o['ubicacion'] ?? '')) !== '' ? ' · ' . s((string) $o['ubicacion']) : ''; ?></p>
                                <p class="label-mono text-[9px] text-secondary">En fase: <?php echo s(gt_format_elapsed_hours($horas)); ?><?php echo (string) ($o['promised_delivery_at'] ?? '') !== '' ? ' · entrega ' . s(gtot_fecha((string) $o['promised_delivery_at'])) : ''; ?></p>
                                <?php if ($pausa): ?><p class="label-mono text-[9px] text-amber-700 mt-1">En pausa · <?php echo s($gtotCausas[(string) $o['pausa_causa']] ?? 'Pausa'); ?></p><?php endif; ?>
                                <?php if ($atasco && !$pausa): ?><p class="label-mono text-[9px] text-red-700 mt-1">Sin avance: supera el límite de la etapa</p><?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<script data-fragment-script="gtot-flujo-arrastrar">
(() => {
    // Arrastrar una tarjeta a otra fase = «Cambiar fase» (mismas reglas que en la ficha).
    // Si el servidor lo rechaza (requisitos, autorización…), la tarjeta vuelve a su sitio.
    const root = document.querySelector('[data-gtot-flujo="1"]');
    if (!root || root.dataset.gtotDragBound === '1') return;
    root.dataset.gtotDragBound = '1';
    const url = root.getAttribute('data-gtot-mover-url') || '';
    let arrastrada = null;
    let origen = null;
    const avisar = (tipo, texto) => {
        if (window.CorePines?.toast) window.CorePines.toast({ type: tipo, message: texto });
        else if (tipo === 'error') window.alert(texto);
    };
    // Contadores del resumen y de las columnas (incidencia 21): se ajustan al mover y se
    // corrigen con la recarga del tablero, que pide siempre la URL del tablero y no la del navegador.
    const sumar = (fase, delta) => {
        const n = root.querySelector('[data-gtot-cuenta="' + CSS.escape(fase) + '"]');
        if (n) {
            n.textContent = String(Math.max(0, (parseInt(n.textContent, 10) || 0) + delta));
            const total = root.querySelector('[data-gtot-cuenta-total]');
            if (total && n.getAttribute('data-gtot-final') !== '1') total.textContent = String(Math.max(0, (parseInt(total.textContent, 10) || 0) + delta));
        }
    };
    const recontarColumnas = () => {
        root.querySelectorAll('[data-gtot-columna]').forEach((c) => {
            const b = c.querySelector('[data-gtot-columna-cuenta]');
            if (b) b.textContent = String(c.querySelectorAll('[data-gtot-tarjeta]').length);
        });
    };
    const mover = (tarjeta, desde, hasta) => {
        sumar(desde, -1);
        sumar(hasta, 1);
        tarjeta.setAttribute('data-gtot-fase', hasta);
        recontarColumnas();
    };
    const recargar = () => {
        const base = root.getAttribute('data-gtot-recarga-url') || '';
        if (!window.htmx || base === '') return;
        window.htmx.ajax('GET', base + (base.includes('?') ? '&' : '?') + '_t=' + Date.now(), { target: '#main-content', swap: 'innerHTML' });
    };
    root.addEventListener('dragstart', (ev) => {
        const t = ev.target instanceof Element ? ev.target.closest('[data-gtot-tarjeta]') : null;
        if (!t || t.getAttribute('draggable') !== 'true') return;
        arrastrada = t;
        origen = t.parentElement;
        ev.dataTransfer?.setData('text/plain', t.getAttribute('data-gtot-tarjeta') || '');
        t.classList.add('opacity-50');
    });
    root.addEventListener('dragend', () => { arrastrada?.classList.remove('opacity-50'); });
    root.addEventListener('dragover', (ev) => {
        const col = ev.target instanceof Element ? ev.target.closest('[data-gtot-columna]') : null;
        if (col && arrastrada) ev.preventDefault();
    });
    root.addEventListener('drop', (ev) => {
        const col = ev.target instanceof Element ? ev.target.closest('[data-gtot-columna]') : null;
        if (!col || !arrastrada) return;
        ev.preventDefault();
        const fase = col.getAttribute('data-gtot-columna') || '';
        const tarjeta = arrastrada;
        const volver = origen;
        arrastrada = null;
        const faseOrigen = tarjeta.getAttribute('data-gtot-fase') || '';
        if (fase === '' || fase === faseOrigen) return;
        // Volver atrás exige un motivo y la entrega se cierra en la ficha (firmas, factura, cobro):
        // el tablero no lo hace de un arrastre.
        const orden = Array.from(document.querySelectorAll('[data-gtot-columna]')).map((c) => c.getAttribute('data-gtot-columna'));
        const idOrden = tarjeta.getAttribute('data-gtot-tarjeta') || '';
        if (col.hasAttribute('data-gtot-final')) {
            avisar('error', 'La entrega se hace en la orden › Cierre, con «Guardar y entregar».');
            return;
        }
        if (orden.indexOf(fase) < orden.indexOf(faseOrigen)) {
            avisar('error', 'Para volver a una fase anterior abre la orden › «Cambiar de fase» e indica el motivo.');
            return;
        }
        const lista = col.querySelector('.space-y-2');
        (lista || col).prepend(tarjeta);
        mover(tarjeta, faseOrigen, fase);
        const datos = new FormData();
        datos.set('work_order_id', tarjeta.getAttribute('data-gtot-tarjeta') || '');
        datos.set('fase', fase);
        datos.set('nota', 'Movida en el tablero');
        fetch(url, { method: 'POST', body: datos, credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((r) => r.json().catch(() => ({ ok: false, error: 'Respuesta no válida del servidor.' })))
            .then((res) => {
                if (!res || res.ok !== true) throw new Error(res?.error || 'No se pudo cambiar la fase.');
                avisar('success', res.message || 'Fase actualizada.');
                recargar();
            })
            .catch((err) => {
                if (volver) volver.prepend(tarjeta);
                mover(tarjeta, fase, faseOrigen);
                avisar('error', err.message || 'No se pudo cambiar la fase.');
            });
    });
})();
</script>
