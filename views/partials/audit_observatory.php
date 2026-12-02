<?php

declare(strict_types=1);

$observatoryEndpoint = app_path('actions/configuracion/auditoria_observatorio.php');
?>

<section
    data-activity-observatory="1"
    data-observatory-endpoint="<?php echo s($observatoryEndpoint); ?>"
    class="activity-observatory space-y-5"
    aria-labelledby="activity-observatory-title"
>
    <header class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
        <div>
            <p class="label-mono text-secondary mb-1">Auditoría / lectura visual</p>
            <h2 id="activity-observatory-title" class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Modo oficina</h2>
            <p class="mt-2 max-w-3xl text-sm text-secondary">Una representación retrasada de la actividad del CRM. Cada personaje identifica de forma estable a un usuario; la escena no ejecuta acciones.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span data-observatory-connection class="inline-flex items-center gap-2 rounded-full px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>" role="status" aria-live="polite">
                <span class="h-2 w-2 rounded-full bg-secondary"></span>
                Preparando lectura…
            </span>
            <a href="admin.php?view=configuracion&section=configuracion_auditoria" hx-get="router.php?view=configuracion_auditoria&section=configuracion_auditoria" hx-target="#config-seccion" hx-push-url="admin.php?view=configuracion&section=configuracion_auditoria" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Ver tabla</a>
        </div>
    </header>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4" aria-label="Resumen del observatorio">
        <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-3"><p class="label-mono text-[9px] text-secondary">Personas</p><p data-observatory-total class="mt-1 text-2xl font-display font-bold text-primary">—</p></div>
        <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-3"><p class="label-mono text-[9px] text-secondary">Presentes</p><p data-observatory-present class="mt-1 text-2xl font-display font-bold text-emerald-700">—</p></div>
        <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-3"><p class="label-mono text-[9px] text-secondary">Notas recientes</p><p data-observatory-notes class="mt-1 text-2xl font-display font-bold text-tertiary">—</p></div>
        <div class="rounded-2xl border border-secondary/10 bg-surface px-4 py-3"><p class="label-mono text-[9px] text-secondary">Última lectura</p><p data-observatory-updated class="mt-1 text-sm font-semibold text-primary">—</p></div>
    </div>

    <div class="grid min-w-0 grid-cols-1 gap-5 2xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="overflow-hidden rounded-[1.75rem] border border-secondary/10 bg-surface shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]" aria-labelledby="activity-observatory-scene-title">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-secondary/10 px-4 py-3">
                <div>
                    <h3 id="activity-observatory-scene-title" class="font-display font-bold uppercase tracking-tight text-primary">La oficina</h3>
                    <p class="label-mono text-[9px] text-secondary">Selecciona un personaje para abrir su situación y registros recientes.</p>
                </div>
                <div class="flex items-center gap-1" role="toolbar" aria-label="Controles de la escena">
                    <button type="button" data-observatory-zoom-out class="activity-observatory-control" aria-label="Alejar escena">−</button>
                    <button type="button" data-observatory-zoom-reset class="activity-observatory-control activity-observatory-control--wide">100%</button>
                    <button type="button" data-observatory-zoom-in class="activity-observatory-control" aria-label="Acercar escena">+</button>
                    <button type="button" data-observatory-pause class="activity-observatory-control activity-observatory-control--wide">Pausar</button>
                </div>
            </div>
            <div data-observatory-viewport class="activity-observatory-viewport" tabindex="0" aria-label="Escenario 2.5D de la oficina; usa los controles para acercar o alejar y Tab para recorrer los personajes.">
                <div data-observatory-world class="activity-observatory-world">
                    <div data-observatory-characters class="activity-observatory-department-grid" aria-label="Departamentos reales de los perfiles de usuario"></div>
                    <div class="activity-observatory-floor-mark activity-observatory-floor-mark--one"></div>
                    <div class="activity-observatory-floor-mark activity-observatory-floor-mark--two"></div>
                    <div class="activity-observatory-floor-mark activity-observatory-floor-mark--three"></div>
                </div>
                <div class="activity-observatory-hint">Arrastra para moverte · rueda o botones para zoom</div>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-secondary/10 px-4 py-3 label-mono text-[9px] text-secondary" aria-label="Leyenda de estados">
                <span><i class="activity-observatory-legend-dot activity-observatory-legend-dot--present"></i>Presente</span>
                <span><i class="activity-observatory-legend-dot activity-observatory-legend-dot--away"></i>Ausente reciente</span>
                <span><i class="activity-observatory-legend-dot activity-observatory-legend-dot--offline"></i>Fuera de línea</span>
                <span><i class="activity-observatory-legend-dot activity-observatory-legend-dot--attention"></i>Requiere atención</span>
            </div>
        </section>

        <aside class="min-w-0 rounded-[1.75rem] border border-secondary/10 bg-surface shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]" aria-labelledby="activity-observatory-feed-title">
            <div class="border-b border-secondary/10 px-4 py-3">
                <h3 id="activity-observatory-feed-title" class="font-display font-bold uppercase tracking-tight text-primary">Registro vivo</h3>
                <p class="label-mono text-[9px] text-secondary">Resumen funcional · ventana reciente</p>
            </div>
            <div data-observatory-feed class="max-h-[32rem] overflow-y-auto p-3" aria-live="polite">
                <p class="px-2 py-8 text-center label-mono text-[10px] text-secondary">Cargando actividad…</p>
            </div>
        </aside>
    </div>

    <div data-observatory-accessible-feed class="rounded-2xl border border-secondary/10 bg-surface p-4">
        <h3 class="font-display font-bold uppercase tracking-tight text-primary">Directorio de personas</h3>
        <p class="mt-1 text-xs text-secondary">Alternativa textual al escenario. Los botones abren el mismo detalle contextual.</p>
        <div data-observatory-directory class="mt-3 grid grid-cols-1 gap-2 md:grid-cols-2 xl:grid-cols-3"></div>
    </div>
</section>
