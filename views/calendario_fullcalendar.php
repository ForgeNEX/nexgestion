<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

$isEmbedded = (int) ($_GET['embedded'] ?? 0) === 1;
$calendarContainerId = 'fc-shell-' . substr(md5((string) microtime(true) . (string) mt_rand()), 0, 10);
$scope = strtolower(trim((string) ($_GET['scope'] ?? 'global')));
if (!in_array($scope, ['global', 'client', 'prospect', 'module'], true)) {
    $scope = 'global';
}
$scopeId = max(0, (int) ($_GET['scope_id'] ?? 0));
$initialDate = trim((string) ($_GET['initial_date'] ?? ''));
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $initialDate) !== 1) {
    $initialDate = '';
}
$sourcesParam = trim((string) ($_GET['sources'] ?? ''));
$sources = [];
if ($sourcesParam !== '') {
    foreach (explode(',', $sourcesParam) as $sourceRaw) {
        $source = strtolower(trim((string) $sourceRaw));
        if ($source !== '') {
            $sources[] = $source;
        }
    }
}
$sources = array_values(array_unique($sources));
$includeActivity = in_array(strtolower(trim((string) ($_GET['activity'] ?? ''))), ['1', 'true', 'yes'], true);

$calendarClients = [];
$calendarProspects = [];
$calendarStaffUsers = [];
try {
    $stmtClients = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500');
    $calendarClients = $stmtClients ? ($stmtClients->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    $calendarClients = [];
}
try {
    $stmtProspects = $pdo->query('SELECT id, name FROM prospects ORDER BY name ASC LIMIT 500');
    $calendarProspects = $stmtProspects ? ($stmtProspects->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    $calendarProspects = [];
}
try {
    $stmtUsers = $pdo->query('SELECT id, name FROM users ORDER BY name ASC LIMIT 500');
    $calendarStaffUsers = $stmtUsers ? ($stmtUsers->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    $calendarStaffUsers = [];
}

$contextQuery = 'scope=' . urlencode($scope) . '&scope_id=' . $scopeId;
if (!empty($sources)) {
    $contextQuery .= '&sources=' . urlencode(implode(',', $sources));
}
if ($includeActivity) {
    $contextQuery .= '&activity=1';
}
if ($isEmbedded) {
    $contextQuery .= '&embedded=1';
}

$moduleHeroKey = 'calendario';
$moduleHeroTitle = 'Calendario';
$moduleHeroDescription = 'Planificación semanal y mensual de eventos y tareas.';
ob_start();
?>
<div class="flex flex-wrap gap-2">
    <button type="button" id="fc-today-btn" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Hoy</button>
    <button type="button" id="fc-refresh-btn" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Recargar</button>
    <button type="button" id="fc-sync-open-btn" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Sincronizar</button>
</div>
<?php
$moduleHeroActionsHtml = trim((string) ob_get_clean());
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
?>

<div id="<?php echo s($calendarContainerId); ?>" class="space-y-4 min-w-0 crm-calendar-shell">
    <div id="fc-feedback" class="hidden rounded-md px-4 py-3 border text-sm"></div>
    <div class="bg-surface border border-secondary/10 rounded-lg p-4 min-w-0 overflow-hidden">
        <div class="flex flex-wrap items-center gap-2">
            <span class="label-mono text-[10px] text-secondary mr-2">Leyenda:</span>
            <span class="gap-2 <?php echo ui_badge_classes('indigo', 'soft', 'sm'); ?>">
                <span class="w-2 h-2 rounded-full bg-indigo-500"></span> Evento
            </span>
            <span class="gap-2 <?php echo ui_badge_classes('emerald', 'soft', 'sm'); ?>">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Tarea
            </span>
            <span class="gap-2 <?php echo ui_badge_classes('amber', 'soft', 'sm'); ?>">
                <span class="w-2 h-2 rounded-full bg-amber-500"></span> Ticket
            </span>
            <span class="gap-2 <?php echo ui_badge_classes('blue', 'soft', 'sm'); ?>">
                <span class="w-2 h-2 rounded-full bg-blue-500"></span> Nota
            </span>
            <span class="gap-2 <?php echo ui_badge_classes('rose', 'soft', 'sm'); ?>">
                <span class="w-2 h-2 rounded-full bg-rose-500"></span> Lead
            </span>
            <button type="button" id="fc-activity-toggle" <?php echo ui_selected_attribute($includeActivity, 'pressed'); ?> class="<?php echo ui_selectable_classes('chip'); ?> ml-auto inline-flex items-center gap-2 rounded-md border px-3 py-2 label-mono text-[10px] transition-colors">
                <i data-core-icon="<?php echo $includeActivity ? 'history' : 'list-filter'; ?>" class="w-3.5 h-3.5"></i>
                <?php echo $includeActivity ? 'Ocultar actividad CRM' : 'Mostrar actividad CRM'; ?>
            </button>
        </div>
        <p class="mt-3 text-xs text-secondary">La agenda muestra citas, eventos, tareas y fuentes de módulos. Leads, notas, tickets y conversiones se consultan bajo demanda para mantener una vista mensual ágil.</p>
    </div>
    <div class="bg-surface border border-secondary/10 rounded-lg p-3 sm:p-4 min-w-0 overflow-hidden crm-calendar-card">
        <div id="crm-fullcalendar" class="min-w-0 overflow-x-auto" style="min-height:72vh"></div>
    </div>

    <div id="fc-form-modal" class="hidden fixed inset-0 z-50">
        <div data-fc-close class="absolute inset-0 bg-primary/55 backdrop-blur-xs"></div>
        <div class="relative z-10 h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4 crm-calendar-modal-stage">
            <div class="w-full max-w-none sm:max-w-6xl h-[100dvh] sm:h-auto sm:max-h-[90dvh] bg-surface border border-secondary/20 rounded-none sm:rounded-lg shadow-xl overflow-hidden crm-calendar-modal-panel">
                <form id="fc-event-form" class="space-y-4 p-4 h-full overflow-auto min-w-0">
                    <div class="flex items-center justify-between gap-3 border-b border-secondary/15 pb-3">
                        <h3 id="fc-form-title" class="font-display font-bold uppercase text-primary text-xl">Nuevo evento</h3>
                        <button type="button" data-fc-close class="<?php echo ui_button_classes('secondary', 'md', true); ?>">×</button>
                    </div>

                    <input type="hidden" name="entity_id" value="0">
                    <input type="hidden" name="context_scope" value="<?php echo s($scope); ?>">
                    <input type="hidden" name="context_scope_id" value="<?php echo (int) $scopeId; ?>">
                    <div class="grid gap-4 items-start crm-calendar-form-shell">
                        <aside class="space-y-3 min-w-0 crm-calendar-form-preview-col">
                            <div class="rounded-[28px] border border-secondary/15 bg-[#f8f6ea] p-4 space-y-4 shadow-xs crm-calendar-agenda-panel">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p id="fc-preview-day-label" class="text-[2rem] leading-none font-semibold text-slate-500">Viernes</p>
                                        <p id="fc-preview-date-label" class="mt-2 text-[2.15rem] leading-none font-display font-bold text-primary">10 Julio 2026</p>
                                    </div>
                                    <div id="fc-preview-icon-chip" class="w-14 h-14 rounded-[20px] bg-primary text-white flex items-center justify-center shadow-xs shrink-0">
                                        <i data-core-icon="calendar-days" class="w-6 h-6"></i>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <div class="inline-flex items-center rounded-2xl bg-slate-200/60 border border-white/70 overflow-hidden shadow-xs">
                                        <button id="fc-preview-prev" type="button" class="w-12 h-11 flex items-center justify-center text-primary hover:bg-white/80 transition-colors" aria-label="Mover antes">
                                            <i data-core-icon="chevron-left" class="w-5 h-5"></i>
                                        </button>
                                        <button id="fc-preview-next" type="button" class="w-12 h-11 flex items-center justify-center text-primary hover:bg-white/80 transition-colors border-l border-white/70" aria-label="Mover después">
                                            <i data-core-icon="chevron-right" class="w-5 h-5"></i>
                                        </button>
                                    </div>
                                    <div class="text-right min-w-0">
                                        <p id="fc-preview-badge" class="gap-2 <?php echo ui_badge_classes('info', 'soft', 'md', true); ?>">Evento</p>
                                        <p id="fc-preview-range-chip" class="mt-2 text-sm font-medium text-slate-500">Sin rango</p>
                                    </div>
                                </div>
                                <div class="rounded-[24px] border border-secondary/10 bg-white/75 overflow-hidden shadow-[inset_0_1px_0_rgba(255,255,255,.6)]">
                                    <div class="p-4">
                                        <div class="flex items-center justify-between gap-3 mb-3">
                                            <div class="min-w-0">
                                                <h4 id="fc-preview-heading" class="text-xl font-display font-bold text-primary truncate">Nuevo evento</h4>
                                                <p id="fc-preview-meta" class="mt-1 text-sm text-secondary">Arrastra o redimensiona el bloque para ajustar el evento.</p>
                                            </div>
                                            <p id="fc-preview-link-chip" class="text-xs font-medium uppercase tracking-[0.16em] text-slate-400">General</p>
                                        </div>
                                        <div id="fc-form-preview-calendar"></div>
                                    </div>
                                </div>
                            </div>
                        </aside>
                        <div id="fc-form-resizer" class="hidden lg:flex items-stretch justify-center crm-calendar-form-resizer" aria-hidden="true">
                            <button type="button" id="fc-form-resizer-handle" class="w-3 rounded-full bg-transparent hover:bg-slate-200/70 transition-colors cursor-col-resize relative">
                                <span class="absolute inset-y-6 left-1/2 -translate-x-1/2 w-px bg-secondary/20"></span>
                            </button>
                        </div>

                        <div class="space-y-4 min-w-0 crm-calendar-form-main-col">
                            <div class="grid lg:grid-cols-[minmax(0,1fr)_240px_240px] gap-3 items-start">
                                <label class="space-y-1 block">
                                    <span class="label-mono text-[10px] text-secondary">Título</span>
                                    <input name="title" type="text" class="text-xl font-semibold <?php echo ui_field_classes('text'); ?>" required>
                                </label>
                            </div>

                            <div class="grid sm:grid-cols-2 gap-3 items-start">
                                <label class="space-y-1 block">
                                    <span class="label-mono text-[10px] text-secondary">Tipo</span>
                                    <select name="event_type" data-core-select data-core-select-placeholder="Tipo de evento" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="meeting">Reunión</option>
                                        <option value="event">Evento</option>
                                        <option value="task">Tarea</option>
                                    </select>
                                </label>
                                <label id="fc-visibility-wrap" class="space-y-1 block">
                                    <span class="label-mono text-[10px] text-secondary inline-flex items-center gap-2">
                                        <span>Visibilidad</span>
                                        <span class="relative inline-flex items-center group">
                                            <button type="button" class="inline-flex items-center justify-center w-4 h-4 rounded-full border border-secondary/20 bg-surface text-[9px] font-bold text-secondary hover:text-primary hover:border-secondary/40 transition-colors" aria-label="Ayuda sobre privacidad del evento" data-no-pin>
                                                ?
                                            </button>
                                            <span class="pointer-events-none absolute left-1/2 top-full z-20 mt-2 hidden w-56 -translate-x-1/2 rounded-2xl border border-secondary/20 bg-surface px-3 py-2 text-[11px] normal-case tracking-normal text-secondary shadow-lg group-hover:block group-focus-within:block">
                                                Si el evento es privado pero añades participantes internos, también podrán verlo.
                                            </span>
                                        </span>
                                    </span>
                                    <select name="visibility_scope" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="shared">Todo el equipo</option>
                                        <option value="private">Solo para mí</option>
                                    </select>
                                </label>
                            </div>

                            <div class="grid md:grid-cols-2 gap-3">
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Inicio</span>
                                    <input name="start_at" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="now,+1h,+1d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Inicio" class="<?php echo ui_field_classes('text'); ?>" required>
                                </label>
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Fin</span>
                                    <input name="end_at" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="+1h,+1d,+7d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Fin" class="<?php echo ui_field_classes('text'); ?>" required>
                                </label>
                            </div>

                            <div class="grid md:grid-cols-2 gap-3">
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Cliente</span>
                                    <input id="fc-client-search" type="text" placeholder="Buscar cliente..." class="<?php echo ui_field_classes('text'); ?>">
                                    <select name="client_id" class="hidden">
                                        <option value="">Sin cliente</option>
                                        <?php foreach ($calendarClients as $client): ?>
                                        <option value="<?php echo (int) ($client['id'] ?? 0); ?>"><?php echo s((string) ($client['name'] ?? '')); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Prospecto</span>
                                    <input id="fc-prospect-search" type="text" placeholder="Buscar prospecto..." class="<?php echo ui_field_classes('text'); ?>">
                                    <select name="prospect_id" class="hidden">
                                        <option value="">Sin prospecto</option>
                                        <?php foreach ($calendarProspects as $prospect): ?>
                                        <option value="<?php echo (int) ($prospect['id'] ?? 0); ?>"><?php echo s((string) ($prospect['name'] ?? '')); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>

                            <div id="fc-meeting-fields" class="grid md:grid-cols-2 gap-3">
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Canal</span>
                                    <select name="meeting_channel" data-core-select data-core-select-placeholder="Canal" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="">Sin canal</option>
                                        <option value="presencial">Presencial</option>
                                        <option value="online">Online</option>
                                        <option value="telefono">Teléfono</option>
                                    </select>
                                </label>
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Enlace reunión</span>
                                    <input name="meeting_link" type="text" class="<?php echo ui_field_classes('text'); ?>" placeholder="https://...">
                                </label>
                            </div>

                            <label id="fc-staff-wrap" class="space-y-1 block">
                                <span id="fc-staff-label" class="label-mono text-[10px] text-secondary">Participantes internos</span>
                                <input id="fc-staff-search" type="text" placeholder="Buscar y añadir staff..." class="<?php echo ui_field_classes('text'); ?>">
                                <select name="staff_user_ids[]" multiple size="5" class="hidden">
                                    <?php foreach ($calendarStaffUsers as $user): ?>
                                    <option value="<?php echo (int) ($user['id'] ?? 0); ?>"><?php echo s((string) ($user['name'] ?? '')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <label id="fc-guest-wrap" class="space-y-1 block">
                                <span id="fc-guest-label" class="label-mono text-[10px] text-secondary">Invitados externos</span>
                                <textarea name="guest_emails" rows="3" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="persona@dominio.com&#10;Nombre &lt;persona2@dominio.com&gt;"></textarea>
                                <span class="text-xs text-secondary/80">Uno por línea o separados por coma. Admite formato <code>Nombre &lt;email&gt;</code>.</span>
                            </label>

                            <div id="fc-task-fields" class="hidden grid md:grid-cols-2 gap-3">
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Prioridad</span>
                                    <select name="task_priority" data-core-select data-core-select-placeholder="Prioridad" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="media">Media</option>
                                        <option value="alta">Alta</option>
                                        <option value="baja">Baja</option>
                                    </select>
                                </label>
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Estado inicial</span>
                                    <select name="task_status" data-core-select data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select'); ?>">
                                        <option value="por_hacer">Por hacer</option>
                                        <option value="en_progreso">En progreso</option>
                                        <option value="review">Review</option>
                                        <option value="realizada">Realizada</option>
                                    </select>
                                </label>
                            </div>

                            <div class="space-y-1">
                                <div class="flex crm-mobile-row items-center justify-between gap-2">
                                    <span class="label-mono text-[10px] text-secondary">Descripción</span>
                                </div>
                                <div class="w-full rounded-md border border-secondary/20 bg-neutral px-2 py-2">
                                    <div id="fc-description-editor" class="min-h-[150px]"></div>
                                </div>
                                <input type="hidden" name="description" id="fc-description-hidden">
                                <input type="hidden" name="description_json" id="fc-description-json-hidden">
                            </div>

                            <div id="fc-location-wrap" class="grid md:grid-cols-2 gap-3">
                                <label class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Ubicación</span>
                                    <input name="location" type="text" data-address-autocomplete="1" data-addr-country-codes="es" data-addr-limit="6" class="<?php echo ui_field_classes('text'); ?>" placeholder="Escribe dirección física...">
                                </label>
                                <label id="fc-color-wrap" class="space-y-1">
                                    <span class="label-mono text-[10px] text-secondary">Color</span>
                                    <select name="color" class="hidden">
                                        <option value="indigo">Índigo</option>
                                        <option value="emerald">Verde</option>
                                        <option value="blue">Azul</option>
                                        <option value="amber">Ámbar</option>
                                        <option value="rose">Rosa</option>
                                        <option value="slate">Gris</option>
                                    </select>
                                    <div id="fc-color-picker" class="flex flex-wrap items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-2 py-2">
                                        <button type="button" data-fc-color="indigo" aria-pressed="false" class="<?php echo ui_selectable_classes('toggle'); ?> w-7 h-7 rounded border border-secondary/30" style="background:#6366f1" title="Índigo"></button>
                                        <button type="button" data-fc-color="emerald" aria-pressed="false" class="<?php echo ui_selectable_classes('toggle'); ?> w-7 h-7 rounded border border-secondary/30" style="background:#10b981" title="Verde"></button>
                                        <button type="button" data-fc-color="blue" aria-pressed="false" class="<?php echo ui_selectable_classes('toggle'); ?> w-7 h-7 rounded border border-secondary/30" style="background:#3b82f6" title="Azul"></button>
                                        <button type="button" data-fc-color="amber" aria-pressed="false" class="<?php echo ui_selectable_classes('toggle'); ?> w-7 h-7 rounded border border-secondary/30" style="background:#f59e0b" title="Ámbar"></button>
                                        <button type="button" data-fc-color="rose" aria-pressed="false" class="<?php echo ui_selectable_classes('toggle'); ?> w-7 h-7 rounded border border-secondary/30" style="background:#f43f5e" title="Rosa"></button>
                                        <button type="button" data-fc-color="slate" aria-pressed="false" class="<?php echo ui_selectable_classes('toggle'); ?> w-7 h-7 rounded border border-secondary/30" style="background:#64748b" title="Gris"></button>
                                    </div>
                                </label>
                            </div>

                            <div id="fc-icon-wrap" class="space-y-1">
                                <span class="label-mono text-[10px] text-secondary">Icono del evento</span>
                                <input type="hidden" name="icon" value="calendar-days">
                                <div id="fc-icon-picker" class="flex flex-wrap gap-2 rounded-2xl border border-secondary/20 bg-neutral px-3 py-3">
                                    <?php foreach (['calendar-days', 'users', 'phone', 'briefcase', 'plane', 'utensils-crossed', 'martini', 'megaphone', 'clipboard-list', 'notebook-pen', 'alarm-clock', 'shopping-bag', 'scan-heart', 'presentation', 'rocket', 'coffee', 'check-check', 'square-terminal', 'forklift', 'ban', 'circle'] as $calendarIcon): ?>
                                        <button type="button" data-fc-icon="<?php echo s($calendarIcon); ?>" aria-pressed="false" class="<?php echo ui_button_classes('secondary', 'md', true); ?> <?php echo ui_selectable_classes('toggle'); ?>" title="<?php echo s($calendarIcon); ?>">
                                            <i data-core-icon="<?php echo s($calendarIcon); ?>" class="w-4 h-4"></i>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-2">
                                <label class="inline-flex items-center gap-2 text-secondary">
                                    <input name="all_day" type="checkbox" value="1" class="<?php echo ui_field_classes('choice'); ?>">
                                    <span class="label-mono text-[10px]">Todo el día</span>
                                </label>
                                <div class="flex gap-2">
                                    <button id="fc-send-invites-btn" type="button" class="hidden bg-indigo-500/10 text-indigo-700 border border-indigo-500/25 rounded-md px-4 py-2 label-mono text-[10px]">Enviar invitación</button>
                                    <button id="fc-delete-btn" type="button" class="hidden <?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>
                                    <button type="button" data-fc-close class="bg-neutral rounded-md px-4 py-2 border border-secondary/20 label-mono text-[10px]">Cancelar</button>
                                    <button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Guardar</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="fc-preview-modal" class="hidden fixed inset-0 z-50">
        <div id="fc-preview-backdrop" class="absolute inset-0 bg-primary/55 backdrop-blur-xs"></div>
        <div class="relative z-10 h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4 crm-calendar-preview-stage">
            <div class="w-full max-w-none sm:max-w-5xl h-[100dvh] sm:h-[86vh] bg-surface border border-secondary/20 rounded-none sm:rounded-lg shadow-xl flex flex-col overflow-hidden crm-calendar-preview-panel">
                <div class="px-4 py-3 border-b border-secondary/15 flex items-center justify-between">
                    <h3 id="fc-preview-title" class="font-display font-bold uppercase text-primary">Detalle</h3>
                    <div class="flex items-center gap-2">
                        <button id="fc-preview-edit" type="button" class="hidden bg-tertiary/10 rounded-md px-3 py-2 border border-tertiary/20 label-mono text-[10px] text-tertiary">Editar</button>
                        <button id="fc-preview-open-full" type="button" class="hidden <?php echo ui_button_classes('secondary', 'sm'); ?>">Abrir perfil completo</button>
                        <button id="fc-preview-close" type="button" class="<?php echo ui_button_classes('secondary', 'md', true); ?>">×</button>
                    </div>
                </div>
                <div id="fc-preview-body" class="flex-1 overflow-auto p-4 text-sm text-secondary"></div>
            </div>
        </div>
    </div>
    <div id="fc-event-tooltip" class="hidden fixed z-[70] pointer-events-none rounded-2xl border border-secondary/20 bg-surface shadow-lg px-3 py-3 max-w-xs min-w-[220px]">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div id="fc-event-tooltip-title" class="font-semibold text-primary text-sm leading-tight"></div>
                <div id="fc-event-tooltip-meta" class="label-mono text-[10px] text-secondary mt-1"></div>
            </div>
            <span id="fc-event-tooltip-badge" class="inline-flex items-center rounded-full px-2 py-1 text-[10px] font-semibold uppercase tracking-[0.16em] shrink-0 <?php echo ui_badge_skin_classes('neutral'); ?>">Evento</span>
        </div>
        <div id="fc-event-tooltip-related" class="text-[11px] text-secondary mt-2 leading-snug"></div>
    </div>
    <div id="fc-sync-modal" class="hidden fixed inset-0 z-[80]">
        <div data-fc-sync-close class="absolute inset-0 bg-primary/55 backdrop-blur-xs"></div>
        <div class="relative z-10 h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4 crm-calendar-sync-stage">
            <div class="w-full max-w-none sm:max-w-3xl h-auto max-h-[100dvh] sm:max-h-[90dvh] bg-surface border border-secondary/20 rounded-none sm:rounded-lg shadow-xl overflow-hidden crm-calendar-sync-panel">
                <div class="px-4 py-3 border-b border-secondary/15 flex items-center justify-between">
                    <h3 class="font-display font-bold uppercase text-primary text-xl">Sincronizar calendario</h3>
                    <button type="button" data-fc-sync-close class="<?php echo ui_button_classes('secondary', 'md', true); ?>">×</button>
                </div>
                <div class="p-4 space-y-3">
                    <p class="text-secondary text-sm">Usa un solo enlace para ver tus eventos del CRM en móvil, Outlook, Apple Calendar o Google Calendar.</p>
                    <div class="ui-selectable-track inline-flex rounded-md border border-secondary/20 p-1 gap-1">
                        <button id="fc-sync-mode-link" type="button" aria-pressed="true" class="<?php echo ui_selectable_classes('segment'); ?> inline-flex h-8 items-center rounded-md border px-3 label-mono text-[10px]">Compartir por link</button>
                        <button id="fc-sync-mode-qr" type="button" aria-pressed="false" class="<?php echo ui_selectable_classes('segment'); ?> inline-flex h-8 items-center rounded-md border px-3 label-mono text-[10px]">Compartir por QR</button>
                    </div>
                    <div id="fc-sync-link-panel" class="space-y-3">
                        <label class="space-y-1 block">
                            <span class="label-mono text-[10px] text-secondary">Feed iCal (HTTPS)</span>
                            <div class="flex gap-2">
                                <input id="fc-sync-feed-url" type="text" readonly class="flex-1 <?php echo ui_field_classes('text', 'md', 'auto'); ?>">
                                <button id="fc-sync-copy-btn" type="button" class="bg-neutral rounded-md px-4 py-2 border border-secondary/20 label-mono text-[10px]">Copiar</button>
                            </div>
                        </label>
                        <div class="grid md:grid-cols-3 gap-2">
                            <a id="fc-sync-google-link" href="#" target="_blank" rel="noopener" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Google Calendar</a>
                            <a id="fc-sync-webcal-link" href="#" class="<?php echo ui_button_classes('secondary', 'sm'); ?> text-center">Outlook / Apple (webcal)</a>
                            <button id="fc-sync-rotate-btn" type="button" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Regenerar enlace</button>
                        </div>
                    </div>
                    <div id="fc-sync-qr-panel" class="hidden">
                        <div class="flex flex-wrap items-start gap-4">
                            <div class="rounded-md border border-secondary/20 bg-neutral p-2">
                                <canvas id="fc-sync-qr-canvas" width="220" height="220"></canvas>
                            </div>
                            <div class="space-y-2">
                                <button id="fc-sync-qr-btn" type="button" class="bg-neutral rounded-md px-4 py-2 border border-secondary/20 label-mono text-[10px]">Actualizar QR</button>
                                <p class="text-secondary text-sm">Escanea este QR para suscribirte al calendario desde tu móvil.</p>
                            </div>
                        </div>
                    </div>
                    <p class="label-mono text-[10px] text-secondary">Google/Outlook actualizan en segundo plano cada cierto tiempo. Los cambios se gestionan solo desde el CRM.</p>
                    <div id="fc-sync-status" class="hidden rounded-md px-3 py-2 border text-sm"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const styleId = 'crm-fullcalendar-colors-v1';
    if (!document.getElementById(styleId)) {
        const st = document.createElement('style');
        st.id = styleId;
        st.textContent = `
            .crm-calendar-shell { min-width: 0; }
            .crm-calendar-shell #crm-fullcalendar,
            .crm-calendar-shell #crm-fullcalendar .fc,
            .crm-calendar-shell #crm-fullcalendar .fc-view-harness,
            .crm-calendar-shell .fc-scroller,
            .crm-calendar-shell .fc-scroller-liquid-absolute {
                min-width: 0;
                max-width: 100%;
            }
            .fc .fc-event.crm-cal-indigo { background:#6366f1; border-color:#6366f1; color:#fff; }
            .fc .fc-event.crm-cal-emerald { background:#10b981; border-color:#10b981; color:#fff; }
            .fc .fc-event.crm-cal-blue { background:#3b82f6; border-color:#3b82f6; color:#fff; }
            .fc .fc-event.crm-cal-amber { background:#f59e0b; border-color:#f59e0b; color:#111827; }
            .fc .fc-event.crm-cal-rose { background:#f43f5e; border-color:#f43f5e; color:#fff; }
            .fc .fc-event.crm-cal-slate { background:#64748b; border-color:#64748b; color:#fff; }
            .crm-calendar-event-shell {
                display:flex;
                align-items:center;
                gap:.35rem;
                min-width:0;
            }
            .crm-calendar-event-shell__icon {
                display:inline-flex;
                align-items:center;
                justify-content:center;
                width:1rem;
                height:1rem;
                flex:0 0 auto;
            }
            .crm-calendar-event-shell__icon i,
            .crm-calendar-event-shell__icon svg {
                width:.9rem;
                height:.9rem;
            }
            .crm-calendar-event-shell__title {
                min-width:0;
                overflow:hidden;
                text-overflow:ellipsis;
                white-space:nowrap;
            }
            .crm-calendar-agenda-panel {
                background:
                    linear-gradient(180deg, rgba(255,255,255,.7), rgba(255,255,255,.3)),
                    #f8f6ea;
            }
            .crm-calendar-form-shell {
                --fc-form-preview-width: 340px;
                display:grid;
                grid-template-columns:minmax(0,1fr);
                gap:1rem;
                align-items:start;
            }
            .crm-calendar-form-preview-col {
                order:1;
                min-width:0;
                position:relative;
                z-index:1;
            }
            .crm-calendar-form-main-col {
                min-width:0;
                position:relative;
                z-index:2;
            }
            @media (min-width: 1180px) {
                .crm-calendar-form-shell {
                    display:flex;
                    align-items:flex-start;
                    gap:1rem;
                }
                .crm-calendar-form-preview-col {
                    flex:0 0 var(--fc-form-preview-width);
                    width:var(--fc-form-preview-width);
                    position:sticky;
                    top:0;
                    align-self:flex-start;
                }
                .crm-calendar-form-resizer {
                    flex:0 0 16px;
                    align-self:stretch;
                }
                .crm-calendar-form-main-col {
                    flex:1 1 auto;
                    width:0;
                }
            }
            #fc-form-preview-calendar .fc {
                font-size:.86rem;
                height:100%;
            }
            #fc-form-preview-calendar {
                height:min(64dvh, 660px);
                min-height:420px;
                overflow:hidden;
            }
            #fc-form-preview-calendar .fc-toolbar.fc-header-toolbar {
                margin-bottom:.65rem;
                align-items:center;
            }
            #fc-form-preview-calendar .fc-toolbar-title {
                font-size:.95rem;
                font-weight:800;
                text-transform:none;
                letter-spacing:0;
            }
            #fc-form-preview-calendar .fc-button {
                display:none;
            }
            #fc-form-preview-calendar .fc-daygrid-body-natural .fc-daygrid-day-events {
                margin-bottom:.15rem;
            }
            #fc-form-preview-calendar .fc-timegrid-axis-cushion,
            #fc-form-preview-calendar .fc-timegrid-slot-label-cushion,
            #fc-form-preview-calendar .fc-col-header-cell-cushion {
                font-size:.72rem;
                color:#64748b;
            }
            #fc-form-preview-calendar .fc-timegrid-slot {
                height:2.6rem;
            }
            #fc-form-preview-calendar .fc-timegrid-slot-lane {
                background:rgba(255,248,214,.32);
            }
            #fc-form-preview-calendar .fc-timegrid-now-indicator-arrow,
            #fc-form-preview-calendar .fc-timegrid-now-indicator-line {
                display:none;
            }
            #fc-form-preview-calendar .fc-scrollgrid {
                border-radius:1.2rem;
                overflow:hidden;
                border-color:rgba(148,163,184,.18);
            }
            #fc-form-preview-calendar .fc-theme-standard td,
            #fc-form-preview-calendar .fc-theme-standard th {
                border-color:rgba(148,163,184,.16);
            }
            #fc-form-preview-calendar .fc-day-today {
                background:rgba(254,249,195,.35) !important;
            }
            #fc-form-preview-calendar .fc-event {
                border-radius:1rem;
                box-shadow:0 12px 30px rgba(15,23,42,.14);
                padding:.1rem .2rem;
            }
            .fc .fc-toolbar-title { text-transform: uppercase; font-weight: 800; letter-spacing: .02em; }
            .crm-calendar-shell .fc .fc-toolbar.fc-header-toolbar {
                display: flex;
                flex-wrap: wrap;
                gap: .75rem;
                align-items: center;
                justify-content: space-between;
            }
            .crm-calendar-shell .fc .fc-toolbar-chunk {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: .4rem;
                min-width: 0;
            }
            .crm-calendar-shell .fc .fc-button {
                padding: .45rem .65rem;
                font-size: .72rem;
                line-height: 1;
            }
            .crm-calendar-shell .fc .fc-toolbar-title {
                font-size: 1.125rem;
                line-height: 1.2;
                white-space: normal;
            }
            @media (max-width: 767px) {
                .crm-calendar-shell .fc .fc-toolbar.fc-header-toolbar {
                    align-items: flex-start;
                    justify-content: flex-start;
                    margin-bottom: .75rem;
                }
                .crm-calendar-shell .fc .fc-toolbar-title {
                    font-size: .98rem;
                }
                .crm-calendar-shell .fc .fc-button {
                    padding: .4rem .55rem;
                    font-size: .68rem;
                }
                .crm-calendar-shell .fc .fc-col-header-cell-cushion,
                .crm-calendar-shell .fc .fc-daygrid-day-number {
                    font-size: .72rem;
                    padding: .2rem .25rem;
                }
                .crm-calendar-shell .fc .fc-daygrid-day-frame {
                    min-height: 4.75rem;
                }
                .crm-calendar-shell .fc .fc-list-event-time,
                .crm-calendar-shell .fc .fc-list-event-title {
                    font-size: .8rem;
                }
                .crm-calendar-modal-panel,
                .crm-calendar-preview-panel,
                .crm-calendar-sync-panel {
                    width: 100%;
                    max-width: none;
                    border-radius: 0;
                }
                .crm-calendar-sync-panel {
                    min-height: 100dvh;
                }
                #fc-form-preview-calendar .fc-timegrid-slot {
                    height:2.2rem;
                }
                #fc-form-preview-calendar {
                    height:52dvh;
                    min-height:360px;
                }
            }
            .crm-calendar-event-preview {
                display: grid;
                gap: 1rem;
            }
            .crm-calendar-event-preview__hero {
                display: grid;
                gap: 1rem;
                padding: 1rem;
                border: 1px solid rgba(15, 23, 42, .08);
                border-radius: 1.5rem;
                background:
                    radial-gradient(circle at top right, rgba(59, 130, 246, .12), transparent 34%),
                    linear-gradient(135deg, rgba(248, 246, 234, .92), rgba(255, 255, 255, .98));
            }
            .crm-calendar-event-preview__hero-main {
                display: grid;
                gap: 1rem;
                grid-template-columns: minmax(0, 1fr);
            }
            .crm-calendar-event-preview__timebox {
                border-radius: 1.25rem;
                padding: 1rem;
                color: #fff;
                background: linear-gradient(135deg, #0f172a, #334155);
                box-shadow: 0 18px 45px rgba(15, 23, 42, .18);
            }
            .crm-calendar-event-preview__timebox-hour {
                font-size: clamp(2.4rem, 5vw, 4rem);
                line-height: .92;
                font-weight: 800;
                letter-spacing: -.04em;
            }
            .crm-calendar-event-preview__timebox-meta {
                margin-top: .45rem;
                font-size: .78rem;
                letter-spacing: .14em;
                text-transform: uppercase;
                color: rgba(255,255,255,.72);
            }
            .crm-calendar-event-preview__headline {
                display: grid;
                gap: .7rem;
                align-content: start;
            }
            .crm-calendar-event-preview__chips,
            .crm-calendar-event-preview__actions,
            .crm-calendar-event-preview__links,
            .crm-calendar-event-preview__people {
                display: flex;
                flex-wrap: wrap;
                gap: .65rem;
            }
            .crm-calendar-event-preview__chip,
            .crm-calendar-event-preview__pill,
            .crm-calendar-event-preview__action,
            .crm-calendar-event-preview__mini-link {
                display: inline-flex;
                align-items: center;
                gap: .45rem;
                border-radius: 999px;
                text-decoration: none;
            }
            .crm-calendar-event-preview__chip,
            .crm-calendar-event-preview__pill {
                padding: .45rem .78rem;
                border: 1px solid rgba(15, 23, 42, .08);
                background: rgba(255,255,255,.78);
                color: #334155;
            }
            .crm-calendar-event-preview__chip strong,
            .crm-calendar-event-preview__pill strong {
                color: #0f172a;
            }
            .crm-calendar-event-preview__action {
                padding: .75rem 1rem;
                border: 1px solid rgba(15, 23, 42, .08);
                background: #fff;
                color: #0f172a;
                font-weight: 600;
            }
            .crm-calendar-event-preview__action--primary {
                color: #fff;
                background: linear-gradient(135deg, #0f172a, #2563eb);
                border-color: transparent;
            }
            .crm-calendar-event-preview__grid {
                display: grid;
                gap: 1rem;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .crm-calendar-event-preview__card {
                border: 1px solid rgba(15, 23, 42, .08);
                border-radius: 1.35rem;
                background: #fff;
                padding: 1rem;
                box-shadow: 0 10px 35px rgba(15, 23, 42, .05);
            }
            .crm-calendar-event-preview__eyebrow {
                margin-bottom: .75rem;
                font-size: .72rem;
                line-height: 1;
                letter-spacing: .16em;
                text-transform: uppercase;
                color: #64748b;
            }
            .crm-calendar-event-preview__desc {
                font-size: .95rem;
                line-height: 1.65;
                color: #334155;
                white-space: pre-wrap;
            }
            .crm-calendar-event-preview__people {
                gap: .55rem;
            }
            .crm-calendar-event-preview__person {
                display: inline-flex;
                align-items: center;
                gap: .55rem;
                padding: .55rem .75rem;
                border-radius: 1rem;
                background: #f8fafc;
                border: 1px solid rgba(15, 23, 42, .06);
                color: #0f172a;
            }
            .crm-calendar-event-preview__person-dot {
                width: .65rem;
                height: .65rem;
                border-radius: 999px;
                background: linear-gradient(135deg, #2563eb, #14b8a6);
                flex: 0 0 auto;
            }
            .crm-calendar-event-preview__empty {
                color: #64748b;
                font-style: italic;
            }
            .crm-calendar-event-preview__links {
                margin-top: .85rem;
            }
            .crm-calendar-event-preview__mini-link {
                padding: .55rem .8rem;
                background: #eff6ff;
                color: #1d4ed8;
                border: 1px solid rgba(37, 99, 235, .14);
            }
            @media (min-width: 900px) {
                .crm-calendar-event-preview__hero-main {
                    grid-template-columns: 220px minmax(0, 1fr);
                }
            }
            @media (max-width: 767px) {
                .crm-calendar-event-preview__grid {
                    grid-template-columns: minmax(0, 1fr);
                }
            }
        `;
        document.head.appendChild(st);
    }
    const fullCalendarAssets = [
        '<?php echo s(app_path('assets/js/fullcalendar.global.min.js')); ?>'
    ];
    // Lucide y CoreIcons pertenecen a la shell administrativa. Solo se cargan
    // como fallback si el calendario se reutiliza fuera de ella; así evitamos
    // descargar de nuevo Lucide (≈358 KB) en cada entrada al calendario.
    const calendarIconAssets = [
        {
            src: '<?php echo s(app_path('assets/vendor/lucide/lucide.min.js')); ?>',
            marker: 'data-calendar-lucide-src',
            ready: () => !!(window.lucide && typeof window.lucide.createIcons === 'function')
        },
        {
            src: '<?php echo s(app_path('assets/js/core-icons.js')); ?>',
            marker: 'data-calendar-core-icons-src',
            ready: () => !!(window.CoreIcons && typeof window.CoreIcons.mount === 'function')
        }
    ];

    const loadScriptOnce = (src) => new Promise((resolve, reject) => {
        const existing = document.querySelector(`script[data-fc-src="${src}"]`);
        if (existing) {
            if (existing.dataset.loaded === '1') {
                resolve();
                return;
            }
            existing.addEventListener('load', () => resolve(), { once: true });
            existing.addEventListener('error', () => reject(new Error('No se pudo cargar ' + src)), { once: true });
            return;
        }
        const s = document.createElement('script');
        s.src = src;
        s.async = false;
        s.defer = false;
        s.dataset.fcSrc = src;
        s.addEventListener('load', () => {
            s.dataset.loaded = '1';
            resolve();
        }, { once: true });
        s.addEventListener('error', () => reject(new Error('No se pudo cargar ' + src)), { once: true });
        document.head.appendChild(s);
    });

    const ensureFullCalendar = async () => {
        for (const src of fullCalendarAssets) {
            await loadScriptOnce(src);
        }
    };
    const loadScriptByMarker = (src, marker) => new Promise((resolve, reject) => {
        const selector = `script[${marker}="${src}"]`;
        const existing = document.querySelector(selector);
        if (existing) {
            if (existing.dataset.loaded === '1') {
                resolve();
                return;
            }
            existing.addEventListener('load', () => resolve(), { once: true });
            existing.addEventListener('error', () => reject(new Error('No se pudo cargar ' + src)), { once: true });
            return;
        }
        const s = document.createElement('script');
        s.src = src;
        s.async = false;
        s.defer = false;
        s.setAttribute(marker, src);
        s.addEventListener('load', () => {
            s.dataset.loaded = '1';
            resolve();
        }, { once: true });
        s.addEventListener('error', () => reject(new Error('No se pudo cargar ' + src)), { once: true });
        document.head.appendChild(s);
    });
    const ensureCalendarIcons = async () => {
        for (const asset of calendarIconAssets) {
            if (asset.ready()) continue;
            await loadScriptByMarker(asset.src, asset.marker);
        }
    };

    const boot = async () => {
    const root = document.getElementById('<?php echo s($calendarContainerId); ?>');
    if (!root) return;
    const box = root.querySelector('#crm-fullcalendar');
    if (!box) return;

    try {
        await Promise.all([ensureFullCalendar(), ensureCalendarIcons()]);
    } catch (e) {
        console.error('FullCalendar assets load error', e);
        box.innerHTML = '<div class="p-4 rounded-md border border-red-500/25 bg-red-500/10 text-red-700 label-mono text-[10px]">No se pudieron cargar los assets del calendario.</div>';
        return;
    }

    if (typeof FullCalendar === 'undefined') {
        box.innerHTML = '<div class="p-4 rounded-md border border-red-500/25 bg-red-500/10 text-red-700 label-mono text-[10px]">FullCalendar no cargó (revisa rutas/assets y caché).</div>';
        return;
    }
    const el = box;
    const formModal = root.querySelector('#fc-form-modal');
    const form = root.querySelector('#fc-event-form');
    const formTitle = root.querySelector('#fc-form-title');
    const deleteBtn = root.querySelector('#fc-delete-btn');
    const sendInvitesBtn = root.querySelector('#fc-send-invites-btn');
    const feedback = root.querySelector('#fc-feedback');
    const meetingFields = root.querySelector('#fc-meeting-fields');
    const staffWrap = root.querySelector('#fc-staff-wrap');
    const staffLabel = root.querySelector('#fc-staff-label');
    const guestWrap = root.querySelector('#fc-guest-wrap');
    const guestLabel = root.querySelector('#fc-guest-label');
    const taskFields = root.querySelector('#fc-task-fields');
    const locationWrap = root.querySelector('#fc-location-wrap');
    const colorWrap = root.querySelector('#fc-color-wrap');
    const visibilityWrap = root.querySelector('#fc-visibility-wrap');
    const clientSearch = root.querySelector('#fc-client-search');
    const prospectSearch = root.querySelector('#fc-prospect-search');
    const staffSearch = root.querySelector('#fc-staff-search');
    const descriptionEditorHolder = root.querySelector('#fc-description-editor');
    const descriptionHidden = root.querySelector('#fc-description-hidden');
    const descriptionJsonHidden = root.querySelector('#fc-description-json-hidden');
    let activeSelection = null;
    let lastDateClickAt = 0;
    let lastDateClickKey = '';

    const previewModal = root.querySelector('#fc-preview-modal');
    const previewBody = root.querySelector('#fc-preview-body');
    const previewTitle = root.querySelector('#fc-preview-title');
    const previewEdit = root.querySelector('#fc-preview-edit');
    const previewOpenFull = root.querySelector('#fc-preview-open-full');
    const tooltip = root.querySelector('#fc-event-tooltip');
    const tooltipTitle = root.querySelector('#fc-event-tooltip-title');
    const tooltipMeta = root.querySelector('#fc-event-tooltip-meta');
    const tooltipBadge = root.querySelector('#fc-event-tooltip-badge');
    const tooltipRelated = root.querySelector('#fc-event-tooltip-related');
    const colorPicker = root.querySelector('#fc-color-picker');
    const iconPicker = root.querySelector('#fc-icon-picker');
    const formPreviewCalendarEl = root.querySelector('#fc-form-preview-calendar');
    const previewDayLabel = root.querySelector('#fc-preview-day-label');
    const previewDateLabel = root.querySelector('#fc-preview-date-label');
    const previewPrevBtn = root.querySelector('#fc-preview-prev');
    const previewNextBtn = root.querySelector('#fc-preview-next');
    const previewHeading = root.querySelector('#fc-preview-heading');
    const previewMeta = root.querySelector('#fc-preview-meta');
    const previewBadge = root.querySelector('#fc-preview-badge');
    const previewRangeChip = root.querySelector('#fc-preview-range-chip');
    const previewLinkChip = root.querySelector('#fc-preview-link-chip');
    const previewIconChip = root.querySelector('#fc-preview-icon-chip');
    const formShell = root.querySelector('.crm-calendar-form-shell');
    const formResizerHandle = root.querySelector('#fc-form-resizer-handle');
    const syncOpenBtn = document.getElementById('fc-sync-open-btn');
    const syncModal = root.querySelector('#fc-sync-modal');
    const syncFeedUrl = root.querySelector('#fc-sync-feed-url');
    const syncCopyBtn = root.querySelector('#fc-sync-copy-btn');
    const syncGoogleLink = root.querySelector('#fc-sync-google-link');
    const syncWebcalLink = root.querySelector('#fc-sync-webcal-link');
    const syncRotateBtn = root.querySelector('#fc-sync-rotate-btn');
    const syncStatus = root.querySelector('#fc-sync-status');
    const syncQrBtn = root.querySelector('#fc-sync-qr-btn');
    const syncQrCanvas = root.querySelector('#fc-sync-qr-canvas');
    const syncModeLinkBtn = root.querySelector('#fc-sync-mode-link');
    const syncModeQrBtn = root.querySelector('#fc-sync-mode-qr');
    const syncLinkPanel = root.querySelector('#fc-sync-link-panel');
    const syncQrPanel = root.querySelector('#fc-sync-qr-panel');
    // El calendario también puede montarse como fragmento HTMX. Si una
    // variante del fragmento no trae el editor completo, no debe abortar
    // todo el boot por intentar enlazar un control inexistente.
    if (!(formModal instanceof HTMLElement) || !(form instanceof HTMLFormElement)) {
        console.warn('[FullCalendar] Fragmento incompleto: se omite el editor de eventos.');
        return;
    }
    // Resolver primero el select real evita recibir un RadioNodeList desde
    // form.elements.namedItem() y activar innecesariamente el fallback.
    let eventTypeField = form.querySelector('select[name="event_type"]');
    if (!(eventTypeField instanceof HTMLSelectElement)) {
        eventTypeField = form.elements.namedItem('event_type');
    }
    if (!(eventTypeField instanceof HTMLSelectElement)) {
        // Algunas respuestas parciales pueden conservar el formulario pero no
        // el selector de tipo. No bloquees el calendario completo: añade un
        // valor seguro para que la agenda siga siendo visible y editable como
        // evento por defecto.
        console.warn('[FullCalendar] Fragmento incompleto: falta el campo event_type. Se usará Evento por defecto.');
        eventTypeField = document.createElement('select');
        eventTypeField.name = 'event_type';
        eventTypeField.className = 'hidden';
        eventTypeField.innerHTML = '<option value="event">Evento</option><option value="meeting">Reunión</option><option value="task">Tarea</option>';
        eventTypeField.value = 'event';
        form.appendChild(eventTypeField);
    }
    const currentCalendarUserId = <?php echo (int) ($current_user_id ?? 0); ?>;
    const currentCalendarUserName = <?php echo json_encode(trim((string) ($current_user['name'] ?? 'Yo')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    let currentCoreEventId = 0;
    let descriptionEditor = null;
    let clientTagify = null;
    let prospectTagify = null;
    let staffTagify = null;
    let previewCalendar = null;
    let iconWasManuallyChanged = false;
    let syncLinks = { feed_url: '', webcal_url: '', google_url: '', subscribe_url: '' };
    let calendarRefetchTimer = 0;
    const previewWidthStorageKey = 'crm-calendar-form-preview-width-v1';
    const syncCalendarOverlayState = () => {
        const hasOpenOverlay = [formModal, previewModal, syncModal].some((node) => node && !node.classList.contains('hidden'));
        document.body.classList.toggle('crm-overlay-active', hasOpenOverlay);
    };

    const closeForm = () => {
        formModal.classList.add('hidden');
        syncCalendarOverlayState();
    };
    const openForm = () => {
        formModal.classList.remove('hidden');
        syncCalendarOverlayState();
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => {
                window.CoreSelect.mount(formModal);
            });
        }
        window.requestAnimationFrame(() => {
            mountCalendarIcons(formModal);
            updateFormPreview();
        });
    };
    const applyStoredPreviewWidth = () => {
        if (!formShell) return;
        let width = 340;
        try {
            const stored = Number(window.localStorage.getItem(previewWidthStorageKey) || 340);
            if (Number.isFinite(stored)) {
                width = Math.max(280, Math.min(460, stored));
            }
        } catch (_) {
        }
        formShell.style.setProperty('--fc-form-preview-width', `${width}px`);
    };
    const persistPreviewWidth = (width) => {
        if (!formShell) return;
        const next = Math.max(280, Math.min(460, Math.round(width)));
        formShell.style.setProperty('--fc-form-preview-width', `${next}px`);
        try {
            window.localStorage.setItem(previewWidthStorageKey, String(next));
        } catch (_) {
        }
        previewCalendar?.updateSize();
    };
    applyStoredPreviewWidth();
    root.querySelectorAll('[data-fc-close]').forEach((btn) => btn.addEventListener('click', closeForm));

    const navigateCalendarHref = (href) => {
        const safeHref = String(href || '').trim();
        if (!safeHref) return;
        if (typeof window.crmOpenView === 'function') {
            window.crmOpenView(safeHref, { target: '#main-content', swap: 'innerHTML' });
        } else if (window.htmx) {
            window.htmx.ajax('GET', safeHref, '#main-content');
        } else {
            window.location.href = safeHref;
        }
    };
    const closePreview = () => {
        if (!previewModal) return;
        previewModal.classList.add('hidden');
        syncCalendarOverlayState();
        if (previewOpenFull) {
            previewOpenFull.dataset.href = '';
        }
        if (previewEdit) {
            previewEdit.dataset.href = '';
            previewEdit.dataset.coreEventId = '';
        }
    };
    root.querySelector('#fc-preview-close')?.addEventListener('click', closePreview);
    const openPreviewHtml = (title, html, options = {}) => {
        if (!previewModal || !previewBody || !previewTitle) return;
        previewTitle.textContent = String(title || 'Detalle');
        previewBody.innerHTML = String(html || '<div class="text-secondary">Sin contenido</div>');
        if (previewOpenFull) {
            const href = String(options.openFullHref || '').trim();
            previewOpenFull.dataset.href = href;
            previewOpenFull.classList.toggle('hidden', href === '');
        }
        if (previewEdit) {
            const editHref = String(options.editHref || '').trim();
            const editCoreEventId = Number(options.editCoreEventId || 0);
            previewEdit.dataset.href = editHref;
            previewEdit.dataset.coreEventId = editCoreEventId > 0 ? String(editCoreEventId) : '';
            previewEdit.classList.toggle('hidden', editHref === '' && editCoreEventId <= 0);
        }
        previewModal.classList.remove('hidden');
        syncCalendarOverlayState();
    };
    const openPreviewFromHref = async (href, fallbackTitle, options = {}) => {
        const rsp = await fetch(href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const html = await rsp.text();
        if (!rsp.ok) {
            throw new Error('No se pudo abrir la vista previa');
        }
        openPreviewHtml(fallbackTitle || 'Detalle', html, options);
    };
    const openCoreEventPreview = async (eventId, fallbackTitle) => {
        const rsp = await fetch('router.php?view=calendario&action=event_payload&id=' + encodeURIComponent(String(eventId)), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida del servidor' }));
        if (!rsp.ok || !data.ok || !data.event) {
            throw new Error(data.error || 'No se pudo cargar el evento');
        }
        const eventData = data.event;
        const openFullHref = Number(eventData.client_id || 0) > 0
            ? `router.php?view=clientes&modo=detalle&id=${encodeURIComponent(String(eventData.client_id))}`
            : (Number(eventData.prospect_id || 0) > 0
                ? `router.php?view=prospectos&modo=detalle&id=${encodeURIComponent(String(eventData.prospect_id))}`
                : '');
        openPreviewHtml(String(eventData.title || fallbackTitle || 'Detalle'), buildCalendarEventPreviewHtml(eventData), {
            openFullHref,
            editCoreEventId: Number(eventData.id || 0),
        });
    };
    previewOpenFull?.addEventListener('click', () => {
        const href = String(previewOpenFull.dataset.href || '').trim();
        if (!href) return;
        closePreview();
        navigateCalendarHref(href);
    });
    previewEdit?.addEventListener('click', async () => {
        const editCoreEventId = Number(previewEdit.dataset.coreEventId || 0);
        const editHref = String(previewEdit.dataset.href || '').trim();
        closePreview();
        if (editCoreEventId > 0) {
            try {
                await openEditForm(editCoreEventId);
            } catch (err) {
                showFeedback(err.message || 'No se pudo abrir la edición.', 'error');
            }
            return;
        }
        navigateCalendarHref(editHref);
    });
    previewBody?.addEventListener('click', (ev) => {
        const target = ev.target instanceof Element ? ev.target.closest('a[href]') : null;
        if (!(target instanceof HTMLAnchorElement)) return;
        const href = String(target.getAttribute('href') || '').trim();
        const external = target.target === '_blank' || /^https?:\/\//i.test(href);
        if (!href || external) return;
        ev.preventDefault();
        closePreview();
        navigateCalendarHref(href);
    });
    const hideTooltip = () => {
        tooltip?.classList.add('hidden');
        if (tooltipRelated) tooltipRelated.textContent = '';
    };
    formResizerHandle?.addEventListener('pointerdown', (ev) => {
        if (!formShell) return;
        ev.preventDefault();
        const startX = ev.clientX;
        const current = parseFloat(getComputedStyle(formShell).getPropertyValue('--fc-form-preview-width')) || 340;
        const pointerId = ev.pointerId;
        formResizerHandle.setPointerCapture?.(pointerId);
        const onMove = (moveEv) => {
            persistPreviewWidth(current + (moveEv.clientX - startX));
        };
        const onUp = () => {
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onUp);
            window.removeEventListener('pointercancel', onUp);
            formResizerHandle.releasePointerCapture?.(pointerId);
        };
        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onUp);
        window.addEventListener('pointercancel', onUp);
    });
    const showSyncStatus = (message, kind) => {
        if (!syncStatus) return;
        syncStatus.className = 'rounded-md px-3 py-2 border text-sm';
        if (kind === 'error') {
            syncStatus.classList.add('bg-red-500/10', 'border-red-500/30', 'text-red-700');
        } else if (kind === 'success') {
            syncStatus.classList.add('bg-emerald-500/10', 'border-emerald-500/30', 'text-emerald-700');
        } else {
            syncStatus.classList.add('bg-sky-500/10', 'border-sky-500/30', 'text-sky-700');
        }
        syncStatus.textContent = String(message || '');
        syncStatus.classList.remove('hidden');
    };
    const loadQrScriptOnce = () => new Promise((resolve, reject) => {
        if (window.CoreQr && typeof window.CoreQr.renderToCanvas === 'function') {
            resolve();
            return;
        }
        const src = '<?php echo s(app_path('assets/js/core-qr.bundle.js')); ?>';
        const existing = document.querySelector(`script[data-core-qr-src="${src}"]`);
        if (existing) {
            if (existing.dataset.loaded === '1') {
                resolve();
                return;
            }
            existing.addEventListener('load', () => resolve(), { once: true });
            existing.addEventListener('error', () => reject(new Error('No se pudo cargar QR local')), { once: true });
            return;
        }
        const s = document.createElement('script');
        s.src = src;
        s.async = false;
        s.defer = false;
        s.dataset.coreQrSrc = src;
        s.addEventListener('load', () => {
            s.dataset.loaded = '1';
            resolve();
        }, { once: true });
        s.addEventListener('error', () => reject(new Error('No se pudo cargar QR local')), { once: true });
        document.head.appendChild(s);
    });
    const renderSyncQr = async () => {
        const value = String(
            syncLinks.subscribe_url
            || syncLinks.google_url
            || syncLinks.feed_url
            || (syncFeedUrl && syncFeedUrl.value ? syncFeedUrl.value : '')
        ).trim();
        if (!value) {
            throw new Error('No hay enlace para generar QR');
        }
        await loadQrScriptOnce();
        if (!window.CoreQr || typeof window.CoreQr.renderToCanvas !== 'function') {
            throw new Error('Generador QR no disponible');
        }
        await window.CoreQr.renderToCanvas(syncQrCanvas, value, { width: 220, margin: 1 });
    };
    const closeSync = () => {
        syncModal?.classList.add('hidden');
        syncCalendarOverlayState();
    };
    const setSyncMode = (mode) => {
        const isQr = mode === 'qr';
        syncLinkPanel?.classList.toggle('hidden', isQr);
        syncQrPanel?.classList.toggle('hidden', !isQr);
        // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
        syncModeLinkBtn?.setAttribute('aria-pressed', isQr ? 'false' : 'true');
        syncModeQrBtn?.setAttribute('aria-pressed', isQr ? 'true' : 'false');
    };
    const openSync = () => {
        syncModal?.classList.remove('hidden');
        syncCalendarOverlayState();
    };
    const loadSyncInfo = async () => {
        const rsp = await fetch('router.php?view=calendario&action=sync_info', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!rsp.ok || !data.ok) {
            throw new Error(data.error || 'No se pudo cargar sincronización');
        }
        syncLinks = {
            feed_url: String(data.feed_url || ''),
            webcal_url: String(data.webcal_url || ''),
            google_url: String(data.google_url || ''),
            subscribe_url: String(data.subscribe_url || ''),
        };
        if (syncFeedUrl) syncFeedUrl.value = String(data.feed_url || '');
        if (syncGoogleLink) syncGoogleLink.href = String(data.google_url || '#');
        if (syncWebcalLink) syncWebcalLink.href = String(data.webcal_url || '#');
        showSyncStatus('Enlace activo. Suscríbelo una vez y se actualizará automáticamente.', 'success');
    };
    syncOpenBtn?.addEventListener('click', async () => {
        openSync();
        setSyncMode('link');
        showSyncStatus('Cargando enlace de sincronización...', 'info');
        try {
            await loadSyncInfo();
            await renderSyncQr();
        } catch (err) {
            showSyncStatus(err && err.message ? err.message : 'Error al cargar sincronización.', 'error');
        }
    });
    root.querySelectorAll('[data-fc-sync-close]').forEach((btn) => btn.addEventListener('click', closeSync));
    syncCopyBtn?.addEventListener('click', async () => {
        const value = String(syncFeedUrl && syncFeedUrl.value ? syncFeedUrl.value : '').trim();
        if (value === '') {
            showSyncStatus('No hay enlace para copiar.', 'error');
            return;
        }
        try {
            await navigator.clipboard.writeText(value);
            showSyncStatus('Enlace copiado.', 'success');
        } catch (_) {
            if (syncFeedUrl) {
                syncFeedUrl.focus();
                syncFeedUrl.select();
            }
            showSyncStatus('No se pudo copiar automáticamente. Copia manualmente.', 'info');
        }
    });
    syncRotateBtn?.addEventListener('click', async () => {
        if (!window.confirm('Se invalidará el enlace anterior. ¿Continuar?')) return;
        showSyncStatus('Regenerando enlace...', 'info');
        try {
            const rsp = await fetch('router.php?view=calendario&action=rotate_sync_token', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
                body: ''
            });
            const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
            if (!rsp.ok || !data.ok) {
                throw new Error(data.error || 'No se pudo regenerar el enlace');
            }
            syncLinks = {
                feed_url: String(data.feed_url || ''),
                webcal_url: String(data.webcal_url || ''),
                google_url: String(data.google_url || ''),
                subscribe_url: String(data.subscribe_url || ''),
            };
            if (syncFeedUrl) syncFeedUrl.value = String(data.feed_url || '');
            if (syncGoogleLink) syncGoogleLink.href = String(data.google_url || '#');
            if (syncWebcalLink) syncWebcalLink.href = String(data.webcal_url || '#');
            await renderSyncQr();
            showSyncStatus('Enlace regenerado correctamente.', 'success');
        } catch (err) {
            showSyncStatus(err && err.message ? err.message : 'No se pudo regenerar el enlace.', 'error');
        }
    });
    syncQrBtn?.addEventListener('click', async () => {
        try {
            await renderSyncQr();
            showSyncStatus('QR actualizado.', 'success');
        } catch (err) {
            showSyncStatus(err && err.message ? err.message : 'No se pudo generar QR.', 'error');
        }
    });
    syncModeLinkBtn?.addEventListener('click', () => setSyncMode('link'));
    syncModeQrBtn?.addEventListener('click', () => setSyncMode('qr'));

    const params = new URLSearchParams(<?php echo json_encode($contextQuery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>);
    const feedBase = 'router.php?view=calendario&action=feed&' + params.toString();
    const activityToggle = root.querySelector('#fc-activity-toggle');
    const showFeedback = (message, kind = 'info') => {
        if (!feedback) return;
        feedback.className = 'rounded-md px-4 py-3 border text-sm';
        if (kind === 'error') {
            feedback.classList.add('bg-red-500/10', 'border-red-500/30', 'text-red-700');
        } else if (kind === 'success') {
            feedback.classList.add('bg-emerald-500/10', 'border-emerald-500/30', 'text-emerald-700');
        } else {
            feedback.classList.add('bg-sky-500/10', 'border-sky-500/30', 'text-sky-700');
        }
        feedback.textContent = message;
        feedback.classList.remove('hidden');
        window.clearTimeout(showFeedback._t);
        showFeedback._t = window.setTimeout(() => feedback.classList.add('hidden'), 3800);
    };
    const syncTypeUi = () => {
        const type = String(eventTypeField.value || 'event');
        const isMeeting = type === 'meeting' || type === 'reunion';
        const isTask = type === 'task' || type === 'tarea';
        const isCalendarEvent = isMeeting || type === 'event';
        if (meetingFields) meetingFields.classList.toggle('hidden', !isMeeting);
        if (taskFields) taskFields.classList.toggle('hidden', !isTask);
        if (staffWrap) staffWrap.classList.toggle('hidden', !(isCalendarEvent || isTask));
        if (staffLabel) {
            staffLabel.textContent = isTask ? 'Miembros asignados' : 'Participantes internos';
        }
        if (staffSearch) {
            staffSearch.placeholder = isTask ? 'Buscar y asignar miembros...' : 'Buscar y añadir staff...';
        }
        if (guestWrap) guestWrap.classList.toggle('hidden', !isCalendarEvent);
        if (guestLabel) {
            guestLabel.textContent = isMeeting ? 'Invitados externos' : 'Invitados externos por email';
        }
        if (locationWrap) locationWrap.classList.toggle('hidden', isTask);
        if (colorWrap) colorWrap.classList.toggle('hidden', isTask);
        if (visibilityWrap) visibilityWrap.classList.toggle('hidden', isTask);
        if (isTask && form.visibility_scope) {
            form.visibility_scope.value = 'shared';
        }
        if (sendInvitesBtn) {
            const canInvite = currentCoreEventId > 0 && isCalendarEvent;
            sendInvitesBtn.classList.toggle('hidden', !canInvite);
        }
    };
    const syncColorPickerUi = () => {
        if (!colorPicker || !form.color) return;
        const current = String(form.color.value || 'indigo').trim();
        colorPicker.querySelectorAll('[data-fc-color]').forEach((btn) => {
            const value = String(btn.getAttribute('data-fc-color') || '').trim();
            const active = value === current;
            // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.classList.toggle('scale-110', active);
        });
    };
    const syncIconPickerUi = () => {
        if (!iconPicker || !form.icon) return;
        const current = normalizeCalendarIcon(form.icon.value || '', eventTypeField.value || 'event');
        iconPicker.querySelectorAll('[data-fc-icon]').forEach((btn) => {
            const value = String(btn.getAttribute('data-fc-icon') || '').trim();
            const active = value === current;
            // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.classList.toggle('scale-105', active);
        });
        if (previewIconChip) {
            previewIconChip.innerHTML = `<i data-core-icon="${current}" class="w-5 h-5"></i>`;
            mountCalendarIcons(previewIconChip);
        }
    };
    const parseFormDateValue = (rawValue) => {
        const raw = String(rawValue || '').trim();
        if (raw === '') return null;
        const mysql = toMysql(raw);
        if (!mysql) return null;
        const normalized = mysql.replace(' ', 'T');
        const parsed = new Date(normalized);
        return Number.isNaN(parsed.getTime()) ? null : parsed;
    };
    const getPreviewContactLabel = () => {
        const clientId = String(form.client_id?.value || '').trim();
        const prospectId = String(form.prospect_id?.value || '').trim();
        if (clientId !== '') {
            const option = form.client_id?.querySelector(`option[value="${clientId}"]`);
            return option ? String(option.textContent || '').trim() || 'Cliente enlazado' : 'Cliente enlazado';
        }
        if (prospectId !== '') {
            const option = form.prospect_id?.querySelector(`option[value="${prospectId}"]`);
            return option ? String(option.textContent || '').trim() || 'Prospecto enlazado' : 'Prospecto enlazado';
        }
        return 'General';
    };
    const formatPreviewDayName = (dateObj) => {
        try {
            return new Intl.DateTimeFormat('es-ES', { weekday: 'long' }).format(dateObj);
        } catch (_) {
            return '';
        }
    };
    const formatPreviewDateHeadline = (dateObj) => {
        try {
            return new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'long', year: 'numeric' }).format(dateObj);
        } catch (_) {
            return '';
        }
    };
    const formatPreviewShortTime = (dateObj) => {
        try {
            return new Intl.DateTimeFormat('es-ES', { hour: '2-digit', minute: '2-digit' }).format(dateObj);
        } catch (_) {
            return '';
        }
    };
    const dayDiffInclusive = (startDate, endDate) => {
        const a = new Date(startDate.getFullYear(), startDate.getMonth(), startDate.getDate()).getTime();
        const b = new Date(endDate.getFullYear(), endDate.getMonth(), endDate.getDate()).getTime();
        return Math.max(1, Math.round((b - a) / 86400000) + 1);
    };
    const sameCalendarDay = (a, b) => a instanceof Date && b instanceof Date && a.toDateString() === b.toDateString();
    const getAllDaySpanDays = (startDate, endDate) => {
        if (!(startDate instanceof Date) || !(endDate instanceof Date)) return 1;
        const diffMs = Math.max(0, endDate.getTime() - startDate.getTime());
        return Math.max(1, Math.round(diffMs / 86400000));
    };
    const getPreviewViewName = (startDate, endDate, allDay) => {
        if (!(startDate instanceof Date) || !(endDate instanceof Date)) return 'timeGridDay';
        if (allDay) {
            const spanDays = getAllDaySpanDays(startDate, endDate);
            if (spanDays >= 28) return 'dayGridMonth';
            return spanDays > 1 ? 'dayGridWeek' : 'timeGridDay';
        }
        return sameCalendarDay(startDate, endDate) ? 'timeGridDay' : 'timeGridWeek';
    };
    let syncingPreviewCalendar = false;
    const applyPreviewDates = (nextStart, nextEnd, allDay) => {
        if (!(nextStart instanceof Date) || !(nextEnd instanceof Date)) return;
        syncingPreviewCalendar = true;
        setDatepickerValue(form.start_at, nextStart);
        setDatepickerValue(form.end_at, nextEnd);
        form.all_day.checked = !!allDay;
        updateFormPreview();
        window.setTimeout(() => { syncingPreviewCalendar = false; }, 0);
    };
    const shiftPreviewRange = (direction) => {
        const startDate = parseFormDateValue(form.start_at?.value);
        const endDate = parseFormDateValue(form.end_at?.value);
        if (!(startDate instanceof Date) || !(endDate instanceof Date)) return;
        const allDay = !!form.all_day?.checked;
        const sameDay = sameCalendarDay(startDate, endDate);
        const deltaDays = (sameDay && !allDay) ? direction : (direction * 7);
        applyPreviewDates(
            new Date(startDate.getTime() + (deltaDays * 86400000)),
            new Date(endDate.getTime() + (deltaDays * 86400000)),
            allDay
        );
    };
    const ensurePreviewCalendar = () => {
        if (previewCalendar || !formPreviewCalendarEl || typeof FullCalendar === 'undefined') return;
        previewCalendar = new FullCalendar.Calendar(formPreviewCalendarEl, {
            locale: 'es',
            initialView: 'timeGridDay',
            headerToolbar: { left: '', center: 'title', right: '' },
            editable: true,
            selectable: true,
            eventStartEditable: true,
            eventDurationEditable: true,
            dayMaxEventRows: 2,
            height: '100%',
            slotDuration: '00:30:00',
            snapDuration: '00:30:00',
            slotMinTime: '07:00:00',
            slotMaxTime: '21:00:00',
            allDaySlot: true,
            nowIndicator: false,
            eventContent: renderCalendarEventContent,
            select: (info) => {
                if (syncingPreviewCalendar) return;
                const nextEnd = info.end instanceof Date ? info.end : new Date(info.start.getTime() + 3600000);
                applyPreviewDates(info.start, nextEnd, !!info.allDay);
            },
            dateClick: (info) => {
                if (syncingPreviewCalendar) return;
                const start = info.date instanceof Date ? info.date : new Date();
                const end = new Date(start.getTime() + 3600000);
                applyPreviewDates(start, end, !!info.allDay);
            },
            eventDrop: (info) => {
                if (syncingPreviewCalendar) return;
                const end = info.event.end instanceof Date ? info.event.end : new Date(info.event.start.getTime() + 3600000);
                applyPreviewDates(info.event.start, end, !!info.event.allDay);
            },
            eventResize: (info) => {
                if (syncingPreviewCalendar) return;
                const end = info.event.end instanceof Date ? info.event.end : new Date(info.event.start.getTime() + 3600000);
                applyPreviewDates(info.event.start, end, !!info.event.allDay);
            },
            eventDidMount: (info) => mountCalendarIcons(info.el),
        });
        previewCalendar.render();
    };
    const updateFormPreview = () => {
        ensurePreviewCalendar();
        const eventType = String(eventTypeField.value || 'event').trim().toLowerCase();
        const visual = typeVisualMap[eventType] || typeVisualMap.event;
        const startDate = parseFormDateValue(form.start_at?.value);
        const endDate = parseFormDateValue(form.end_at?.value) || (startDate ? new Date(startDate.getTime() + 3600000) : null);
        const allDay = !!form.all_day?.checked;
        const icon = normalizeCalendarIcon(form.icon?.value || '', eventType);
        const title = String(form.title?.value || '').trim() || 'Nuevo evento';
        const color = String(form.color?.value || 'indigo').trim() || 'indigo';
        const contactLabel = getPreviewContactLabel();
        const hasRange = startDate instanceof Date && endDate instanceof Date;
        const sameDay = hasRange ? sameCalendarDay(startDate, endDate) : true;

        if (previewHeading) previewHeading.textContent = title;
        if (previewBadge) {
            previewBadge.className = `inline-flex items-center gap-2 rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[0.18em] ${visual.badge}`;
            previewBadge.textContent = visual.label;
        }
        if (previewDayLabel && startDate) {
            const dayName = formatPreviewDayName(startDate);
            previewDayLabel.textContent = dayName ? dayName.charAt(0).toUpperCase() + dayName.slice(1) : '';
        }
        if (previewDateLabel && startDate) {
            previewDateLabel.textContent = formatPreviewDateHeadline(startDate);
        }
        if (previewMeta) {
            if (hasRange) {
                previewMeta.textContent = allDay
                    ? `Jornada completa asignada al ${formatPreviewDateHeadline(startDate)}`
                    : `${fmtDate(startDate)} → ${fmtDate(endDate)}`;
            } else {
                previewMeta.textContent = 'Selecciona una hora o ajusta las fechas.';
            }
        }
        if (previewRangeChip) {
            previewRangeChip.textContent = hasRange
                ? (allDay ? `${getAllDaySpanDays(startDate, endDate)} día(s)` : `${Math.max(0, Math.round((endDate.getTime() - startDate.getTime()) / 60000))} min`)
                : 'Sin rango';
        }
        if (previewLinkChip) {
            previewLinkChip.textContent = contactLabel;
        }

        syncColorPickerUi();
        syncIconPickerUi();

        if (!previewCalendar) return;
        if (!hasRange) {
            previewCalendar.removeAllEvents();
            previewCalendar.gotoDate(new Date());
            previewCalendar.updateSize();
            return;
        }
        const viewName = getPreviewViewName(startDate, endDate, allDay);
        const currentView = previewCalendar.view ? String(previewCalendar.view.type || '') : '';
        if (currentView !== viewName) {
            previewCalendar.changeView(viewName, startDate);
        } else {
            previewCalendar.gotoDate(startDate);
        }
        previewCalendar.removeAllEvents();
        previewCalendar.addEvent({
            id: 'fc-preview-event',
            title,
            start: startDate,
            end: endDate,
            allDay,
            classNames: ['crm-cal-' + color],
            extendedProps: {
                icon,
                type: eventType
            }
        });
        previewCalendar.updateSize();
    };
    const clearMulti = (selectEl) => {
        if (!selectEl) return;
        Array.from(selectEl.options).forEach((option) => { option.selected = false; });
    };
    const syncSelectToTagify = (selectEl, tagifyInstance, singleMode) => {
        if (!selectEl || !tagifyInstance) return;
        const selected = Array.from(selectEl.options)
            .filter((o) => o.selected && String(o.value || '').trim() !== '')
            .map((o) => ({ value: String(o.text || o.value || '').trim(), id: String(o.value) }));
        tagifyInstance.removeAllTags();
        if (selected.length > 0) tagifyInstance.addTags(singleMode ? [selected[0]] : selected);
    };
    const syncTagifyToSelect = (tagifyInstance, selectEl, singleMode) => {
        if (!tagifyInstance || !selectEl) return;
        const values = (tagifyInstance.value || [])
            .map((t) => String((t && t.id) || '').trim())
            .filter((v) => v !== '');
        clearMulti(selectEl);
        Array.from(selectEl.options).forEach((option) => {
            option.selected = values.includes(String(option.value));
        });
        if (singleMode && values.length === 0) {
            const emptyOption = selectEl.querySelector('option[value=""]');
            if (emptyOption) emptyOption.selected = true;
        }
        updateFormPreview();
    };
    const initEnhancedSelectors = () => {
        if (!window.CoreTagify) return;
        const clientSelect = form.client_id;
        if (clientSearch && clientSelect && !clientTagify) {
            const whitelist = Array.from(clientSelect.options || [])
                .filter((o) => String(o.value) !== '')
                .map((o) => ({ value: String(o.text || '').trim(), id: String(o.value || '').trim() }));
            clientTagify = window.CoreTagify.initInput(clientSearch, { maxTags: 1, whitelist: whitelist });
            clientTagify.settings.enforceWhitelist = true;
            clientTagify.on('change', () => syncTagifyToSelect(clientTagify, clientSelect, true));
        }
        const prospectSelect = form.prospect_id;
        if (prospectSearch && prospectSelect && !prospectTagify) {
            const whitelist = Array.from(prospectSelect.options || [])
                .filter((o) => String(o.value) !== '')
                .map((o) => ({ value: String(o.text || '').trim(), id: String(o.value || '').trim() }));
            prospectTagify = window.CoreTagify.initInput(prospectSearch, { maxTags: 1, whitelist: whitelist });
            prospectTagify.settings.enforceWhitelist = true;
            prospectTagify.on('change', () => syncTagifyToSelect(prospectTagify, prospectSelect, true));
        }
        const staffSelect = form['staff_user_ids[]'];
        if (staffSearch && staffSelect && !staffTagify) {
            const whitelist = Array.from(staffSelect.options || [])
                .map((o) => ({ value: String(o.text || '').trim(), id: String(o.value || '').trim() }))
                .filter((x) => x.id !== '');
            staffTagify = window.CoreTagify.initInput(staffSearch, { maxTags: 100, whitelist: whitelist });
            staffTagify.settings.enforceWhitelist = true;
            staffTagify.on('change', () => syncTagifyToSelect(staffTagify, staffSelect, false));
        }
        syncSelectToTagify(clientSelect, clientTagify, true);
        syncSelectToTagify(prospectSelect, prospectTagify, true);
        syncSelectToTagify(form['staff_user_ids[]'], staffTagify, false);
    };
    const mountDescriptionEditor = async (initialHtml, initialJson) => {
        if (!window.CoreRichEditor || !descriptionEditorHolder) return null;
        descriptionEditorHolder.innerHTML = '';
        const editor = await window.CoreRichEditor.createEditor({
            holder: descriptionEditorHolder,
            initialHtml: String(initialHtml || ''),
            initialJson: String(initialJson || ''),
            autofocus: true,
            onChange: function () {
                if (!descriptionEditor || !descriptionHidden || !descriptionJsonHidden) return;
                window.CoreRichEditor.syncHidden(descriptionEditor, descriptionHidden, descriptionJsonHidden).catch(() => {});
            }
        });
        if (descriptionHidden && descriptionJsonHidden) {
            await window.CoreRichEditor.syncHidden(editor, descriptionHidden, descriptionJsonHidden);
        }
        return editor;
    };
    const resetDescriptionEditor = async (initialHtml, initialJson) => {
        if (!window.CoreRichEditor || !descriptionEditorHolder) return;
        if (descriptionEditor && typeof descriptionEditor.destroy === 'function') {
            try {
                if (descriptionEditor.isReady && typeof descriptionEditor.isReady.then === 'function') {
                    await descriptionEditor.isReady;
                }
                await descriptionEditor.destroy();
            } catch (_) {}
        }
        descriptionEditor = await mountDescriptionEditor(initialHtml, initialJson);
    };
    const ensureDescriptionEditor = async () => {
        if (!window.CoreRichEditor || !descriptionEditorHolder || descriptionEditor) return;
        descriptionEditor = await mountDescriptionEditor(
            descriptionHidden ? String(descriptionHidden.value || '') : '',
            descriptionJsonHidden ? String(descriptionJsonHidden.value || '') : ''
        );
    };

    const toLocalInput = (d) => {
        const date = new Date(d);
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        const h = String(date.getHours()).padStart(2, '0');
        const i = String(date.getMinutes()).padStart(2, '0');
        return `${y}-${m}-${day}T${h}:${i}`;
    };
    const toMysql = (inputValue) => {
        if (!inputValue) return '';
        return inputValue.replace('T', ' ') + ':00';
    };
    const fromDateToMysql = (dateObj) => {
        const y = dateObj.getFullYear();
        const m = String(dateObj.getMonth() + 1).padStart(2, '0');
        const d = String(dateObj.getDate()).padStart(2, '0');
        const h = String(dateObj.getHours()).padStart(2, '0');
        const i = String(dateObj.getMinutes()).padStart(2, '0');
        const s = String(dateObj.getSeconds()).padStart(2, '0');
        return `${y}-${m}-${d} ${h}:${i}:${s}`;
    };
    const alignAllDayDraftDate = (dateObj, hour = 9, minute = 0) => {
        const base = dateObj instanceof Date ? new Date(dateObj.getTime()) : new Date();
        base.setHours(hour, minute, 0, 0);
        return base;
    };
    const setDatepickerValue = (input, dateObj) => {
        if (!(input instanceof HTMLInputElement)) return;
        if (window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
            window.CoreDatepicker.setValue(input, dateObj instanceof Date ? toLocalInput(dateObj) : '', true);
            return;
        }
        if (!(dateObj instanceof Date) || Number.isNaN(dateObj.getTime())) {
            input.value = '';
            if (input._coreDatepickerInstance && typeof input._coreDatepickerInstance.clear === 'function') {
                input._coreDatepickerInstance.clear();
            }
            return;
        }
        if (input._coreDatepickerInstance && typeof input._coreDatepickerInstance.setDate === 'function') {
            input._coreDatepickerInstance.setDate(dateObj, true);
            return;
        }
        input.value = toLocalInput(dateObj);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const fmtDate = (dateObj) => {
        try {
            return new Intl.DateTimeFormat('es-ES', { dateStyle: 'short', timeStyle: 'short' }).format(dateObj);
        } catch (_) {
            return '';
        }
    };
    const defaultIconByType = {
        event: 'calendar-days',
        meeting: 'users',
        reunion: 'users',
        task: 'check-check',
        note: 'notebook-pen',
        booking_block: 'ban'
    };
    const calendarColorMap = {
        indigo: '#6366f1',
        emerald: '#10b981',
        blue: '#3b82f6',
        amber: '#f59e0b',
        rose: '#f43f5e',
        slate: '#64748b'
    };
    // Estas clases las escribe PHP al renderar la vista. Dentro de un <script>
    // la llamada tiene que ir SIEMPRE dentro de una etiqueta PHP de salida y
    // entre comillas: si no, el navegador recibe el nombre de la funcion literal
    // y revienta el arranque entero del calendario.
    // (El ejemplo no se escribe literal aqui: una etiqueta PHP dentro de este
    //  comentario abriria un bloque PHP de verdad y rompe el fichero.)
    const typeVisualMap = {
        event: { label: 'Evento', badge: '<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>' },
        meeting: { label: 'Reunión', badge: '<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>' },
        reunion: { label: 'Reunión', badge: '<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>' },
        task: { label: 'Tarea', badge: '<?php echo ui_badge_classes('success', 'soft', 'sm'); ?>' },
        note: { label: 'Nota', badge: '<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>' },
        booking_block: { label: 'Bloqueo', badge: '<?php echo ui_badge_classes('neutral', 'soft', 'sm'); ?>' }
    };
    const mountCalendarIcons = (scope) => {
        if (window.CoreIcons && typeof window.CoreIcons.mount === 'function') {
            window.CoreIcons.mount(scope || root);
        }
    };
    // Los eventos guardados por versiones anteriores todavia traen nombres de
    // FontAwesome en la columna `icon`, y `router.php` los sirve tal cual. Se
    // traducen aqui, en el unico embudo por el que pasan todos los iconos del
    // calendario, para que una fila antigua no se quede sin dibujo. Lo que no
    // este en la tabla cae al icono por defecto del tipo, nunca a un hueco.
    const legacyFaCalendarIcons = {
        'fa-calendar': 'calendar-days',
        'fa-calendar-days': 'calendar-days',
        'fa-calendar-alt': 'calendar-days',
        'fa-calendar-check': 'calendar-check',
        'fa-calendar-plus': 'calendar-plus',
        'fa-calendar-xmark': 'calendar-x',
        'fa-check': 'check-check',
        'fa-check-circle': 'circle-check',
        'fa-circle-check': 'circle-check',
        'fa-circle': 'circle',
        'fa-users': 'users',
        'fa-user': 'user-round',
        'fa-phone': 'phone',
        'fa-briefcase': 'briefcase',
        'fa-plane': 'plane',
        'fa-utensils': 'utensils-crossed',
        'fa-martini-glass': 'martini',
        'fa-bullhorn': 'megaphone',
        'fa-clipboard-list': 'clipboard-list',
        'fa-note-sticky': 'notebook-pen',
        'fa-clock': 'alarm-clock',
        'fa-bag-shopping': 'shopping-bag',
        'fa-heart': 'scan-heart',
        'fa-chalkboard': 'presentation',
        'fa-rocket': 'rocket',
        'fa-mug-hot': 'coffee',
        'fa-terminal': 'square-terminal',
        'fa-truck': 'forklift',
        'fa-ban': 'ban'
    };
    const normalizeCalendarIcon = (value, eventType) => {
        let raw = String(value || '').trim().toLowerCase().replace(/[^a-z0-9_-]/g, '');
        if (raw.startsWith('fa-')) {
            raw = legacyFaCalendarIcons[raw] || '';
        }
        if (raw !== '') return raw;
        return defaultIconByType[String(eventType || '').trim().toLowerCase()] || 'calendar-days';
    };
    const resolveCalendarColor = (value) => calendarColorMap[String(value || '').trim()] || calendarColorMap.indigo;
    const escapeHtml = (value) => String(value || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    const stripHtmlToText = (value) => {
        const tmp = document.createElement('div');
        tmp.innerHTML = String(value || '');
        return String(tmp.textContent || tmp.innerText || '').replace(/\n{3,}/g, "\n\n").trim();
    };
    const formatPreviewDate = (raw, options = {}) => {
        const date = raw instanceof Date ? raw : new Date(String(raw || ''));
        if (!(date instanceof Date) || Number.isNaN(date.getTime())) return '';
        return new Intl.DateTimeFormat('es-ES', options).format(date);
    };
    const formatPreviewTime = (raw) => formatPreviewDate(raw, { hour: '2-digit', minute: '2-digit' });
    const formatPreviewDateTime = (raw) => formatPreviewDate(raw, {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
    const formatDurationLabel = (startRaw, endRaw, allDay) => {
        if (allDay) return 'Todo el día';
        const start = new Date(String(startRaw || ''));
        const end = new Date(String(endRaw || startRaw || ''));
        if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) return '';
        const minutes = Math.max(0, Math.round((end.getTime() - start.getTime()) / 60000));
        if (minutes <= 0) return '';
        const hours = Math.floor(minutes / 60);
        const rest = minutes % 60;
        if (hours <= 0) return `${rest} min`;
        if (rest <= 0) return `${hours} h`;
        return `${hours} h ${rest} min`;
    };
    const calendarTypeMeta = (rawType) => {
        const type = String(rawType || 'event').toLowerCase();
        if (type === 'meeting' || type === 'reunion') return { label: 'Reunión' };
        if (type === 'task' || type === 'tarea') return { label: 'Tarea' };
        return { label: 'Evento' };
    };
    const calendarChannelLabel = (rawChannel) => {
        const channel = String(rawChannel || '').toLowerCase();
        if (channel === 'online') return 'Online';
        if (channel === 'telefono') return 'Teléfono';
        if (channel === 'presencial') return 'Presencial';
        return channel ? channel.charAt(0).toUpperCase() + channel.slice(1) : '';
    };
    const calendarNotifyLabel = (rawNotify) => {
        const value = String(rawNotify || '').toLowerCase();
        if (value === 'staff') return 'Solo staff';
        if (value === 'clients') return 'Solo clientes';
        if (value === 'staff_and_clients') return 'Staff y clientes';
        if (value === 'inherit') return 'Configuración heredada';
        return value ? value.replace(/_/g, ' ') : '';
    };
    const calendarVisibilityLabel = (rawVisibility) => {
        return String(rawVisibility || '').toLowerCase() === 'private' ? 'Privado' : 'Equipo';
    };
    const buildTaskWorkspaceHref = (taskId) => {
        const numericId = Number(taskId || 0);
        if (numericId <= 0) return '';
        return `router.php?view=tareas&modo=lista&reset_view=1&task_id=${encodeURIComponent(String(numericId))}`;
    };
    const buildTicketWorkspaceHref = (ticketId) => {
        const numericId = Number(ticketId || 0);
        if (numericId <= 0) return '';
        return `router.php?view=tickets_view&id=${encodeURIComponent(String(numericId))}`;
    };
    const buildClientDetailHref = (clientId) => {
        const numericId = Number(clientId || 0);
        if (numericId <= 0) return '';
        return `router.php?view=clientes&modo=detalle&id=${encodeURIComponent(String(numericId))}`;
    };
    const buildProspectDetailHref = (prospectId) => {
        const numericId = Number(prospectId || 0);
        if (numericId <= 0) return '';
        return `router.php?view=prospectos&modo=detalle&id=${encodeURIComponent(String(numericId))}`;
    };
    const scheduleCalendarRefetch = (delay = 220) => {
        if (!calendar) return;
        if (calendarRefetchTimer) {
            window.clearTimeout(calendarRefetchTimer);
        }
        calendarRefetchTimer = window.setTimeout(() => {
            calendarRefetchTimer = 0;
            calendar.refetchEvents();
        }, Math.max(0, delay));
    };
    const resolveOptionLabel = (selectEl, id) => {
        const normalized = String(id || '').trim();
        if (!selectEl || normalized === '') return '';
        const option = Array.from(selectEl.options || []).find((entry) => String(entry.value || '').trim() === normalized);
        return option ? String(option.textContent || '').trim() : '';
    };
    const buildCalendarEventPreviewHtml = (eventData) => {
        const typeMeta = calendarTypeMeta(eventData.event_type || 'event');
        const allDay = Number(eventData.all_day || 0) === 1;
        const startAt = String(eventData.start_at || '').trim();
        const endAt = String(eventData.end_at || '').trim();
        const startTime = allDay ? 'Todo el día' : formatPreviewTime(startAt);
        const endTime = allDay ? formatPreviewDate(endAt, { day: '2-digit', month: 'short' }) : formatPreviewTime(endAt);
        const duration = formatDurationLabel(startAt, endAt, allDay);
        const channelLabel = calendarChannelLabel(eventData.meeting_channel || '');
        const notifyLabel = calendarNotifyLabel(eventData.notify_policy || '');
        const visibilityLabel = calendarVisibilityLabel(eventData.visibility_scope || '');
        const status = String(eventData.status || '').trim();
        const clientId = Number(eventData.client_id || 0);
        const prospectId = Number(eventData.prospect_id || 0);
        const clientName = String(eventData.client_name || resolveOptionLabel(form.client_id, clientId) || '').trim();
        const prospectName = String(eventData.prospect_name || resolveOptionLabel(form.prospect_id, prospectId) || '').trim();
        const ownerName = String(eventData.owner_name || resolveOptionLabel(form['staff_user_ids[]'], eventData.owner_user_id || '') || (Number(eventData.owner_user_id || 0) === currentCalendarUserId ? currentCalendarUserName : '') || '').trim();
        const participants = Array.isArray(eventData.participants) ? eventData.participants : [];
        const invitees = Array.isArray(eventData.invitees) ? eventData.invitees : [];
        const description = stripHtmlToText(eventData.description || '');
        const clientHref = clientId > 0 ? `router.php?view=clientes&modo=detalle&id=${encodeURIComponent(String(clientId))}` : '';
        const prospectHref = prospectId > 0 ? `router.php?view=prospectos&modo=detalle&id=${encodeURIComponent(String(prospectId))}` : '';
        const meetingHref = String(eventData.meeting_link || '').trim();
        const metaChips = [];
        metaChips.push(`<span class="crm-calendar-event-preview__chip"><strong>${escapeHtml(typeMeta.label)}</strong></span>`);
        if (channelLabel) metaChips.push(`<span class="crm-calendar-event-preview__chip">${escapeHtml(channelLabel)}</span>`);
        if (duration) metaChips.push(`<span class="crm-calendar-event-preview__chip">${escapeHtml(duration)}</span>`);
        if (visibilityLabel) metaChips.push(`<span class="crm-calendar-event-preview__chip">${escapeHtml(visibilityLabel)}</span>`);
        if (notifyLabel) metaChips.push(`<span class="crm-calendar-event-preview__chip">${escapeHtml(notifyLabel)}</span>`);
        if (status) metaChips.push(`<span class="crm-calendar-event-preview__chip">Estado: <strong>${escapeHtml(status)}</strong></span>`);

        const linkedPills = [];
        if (clientName && clientHref) linkedPills.push(`<a class="crm-calendar-event-preview__pill" href="${escapeHtml(clientHref)}"><strong>Cliente</strong> ${escapeHtml(clientName)}</a>`);
        if (prospectName && prospectHref) linkedPills.push(`<a class="crm-calendar-event-preview__pill" href="${escapeHtml(prospectHref)}"><strong>Prospecto</strong> ${escapeHtml(prospectName)}</a>`);
        if (ownerName) linkedPills.push(`<span class="crm-calendar-event-preview__pill"><strong>Creado por</strong> ${escapeHtml(ownerName)}</span>`);

        const actionLinks = [];
        if (meetingHref) actionLinks.push(`<a class="crm-calendar-event-preview__action crm-calendar-event-preview__action--primary" href="${escapeHtml(meetingHref)}" target="_blank" rel="noopener noreferrer">Abrir acceso</a>`);
        if (clientHref) actionLinks.push(`<a class="crm-calendar-event-preview__action" href="${escapeHtml(clientHref)}">Abrir cliente</a>`);
        if (prospectHref) actionLinks.push(`<a class="crm-calendar-event-preview__action" href="${escapeHtml(prospectHref)}">Abrir prospecto</a>`);

        const participantsHtml = participants.length > 0
            ? participants.map((participant) => `<span class="crm-calendar-event-preview__person"><span class="crm-calendar-event-preview__person-dot"></span>${escapeHtml(String((participant && participant.name) || 'Miembro').trim())}</span>`).join('')
            : '<p class="crm-calendar-event-preview__empty">Sin participantes internos asignados.</p>';
        const inviteesHtml = invitees.length > 0
            ? invitees.map((invitee) => {
                const name = String((invitee && invitee.name) || '').trim();
                const email = String((invitee && invitee.email) || '').trim();
                const label = name ? `${name} · ${email}` : email;
                return `<span class="crm-calendar-event-preview__person"><span class="crm-calendar-event-preview__person-dot"></span>${escapeHtml(label || 'Invitado')}</span>`;
            }).join('')
            : '<p class="crm-calendar-event-preview__empty">Sin invitados externos.</p>';

        const descriptionBlock = description
            ? `<div class="crm-calendar-event-preview__card"><p class="crm-calendar-event-preview__eyebrow">Descripción</p><div class="crm-calendar-event-preview__desc">${escapeHtml(description)}</div></div>`
            : '';
        const usefulLinks = [];
        if (String(eventData.location || '').trim()) usefulLinks.push(`<span class="crm-calendar-event-preview__mini-link">Ubicación: ${escapeHtml(String(eventData.location || '').trim())}</span>`);
        if (meetingHref) usefulLinks.push(`<a class="crm-calendar-event-preview__mini-link" href="${escapeHtml(meetingHref)}" target="_blank" rel="noopener noreferrer">Enlace de reunión</a>`);

        return `
            <section class="crm-calendar-event-preview">
                <div class="crm-calendar-event-preview__hero">
                    <div class="crm-calendar-event-preview__hero-main">
                        <div class="crm-calendar-event-preview__timebox">
                            <div class="crm-calendar-event-preview__timebox-hour">${escapeHtml(startTime || 'Sin hora')}</div>
                            <div class="crm-calendar-event-preview__timebox-meta">${escapeHtml(allDay ? 'Jornada completa' : `Hasta ${endTime || '--:--'}`)}</div>
                            <div class="crm-calendar-event-preview__timebox-meta">${escapeHtml(formatPreviewDateTime(startAt) || '')}</div>
                        </div>
                        <div class="crm-calendar-event-preview__headline">
                            <div>
                                <div class="crm-calendar-event-preview__chips">${metaChips.join('')}</div>
                                <h4 class="mt-3 text-3xl font-display font-bold text-primary leading-tight">${escapeHtml(String(eventData.title || 'Evento').trim())}</h4>
                            </div>
                            ${linkedPills.length > 0 ? `<div class="crm-calendar-event-preview__links">${linkedPills.join('')}</div>` : ''}
                            ${actionLinks.length > 0 ? `<div class="crm-calendar-event-preview__actions">${actionLinks.join('')}</div>` : ''}
                            ${usefulLinks.length > 0 ? `<div class="crm-calendar-event-preview__links">${usefulLinks.join('')}</div>` : ''}
                        </div>
                    </div>
                </div>
                ${descriptionBlock}
                <div class="crm-calendar-event-preview__grid">
                    <div class="crm-calendar-event-preview__card">
                        <p class="crm-calendar-event-preview__eyebrow">Participantes internos</p>
                        <div class="crm-calendar-event-preview__people">${participantsHtml}</div>
                    </div>
                    <div class="crm-calendar-event-preview__card">
                        <p class="crm-calendar-event-preview__eyebrow">Invitados externos</p>
                        <div class="crm-calendar-event-preview__people">${inviteesHtml}</div>
                    </div>
                </div>
            </section>
        `;
    };
    const buildOptimisticCalendarEvent = (action, payload, responseData) => {
        const entityId = Number((responseData && (responseData.id || responseData.task_id)) || payload.entity_id || 0);
        if (entityId <= 0) return null;
        const eventType = String(payload.event_type || 'event').toLowerCase();
        const isTask = action === 'create_calendar_task';
        const source = isTask ? 'core' : 'core_calendar';
        const start = toMysql(payload.start_at || '');
        const end = toMysql(payload.end_at || '');
        return {
            id: `${source}:${entityId}`,
            title: String(payload.title || 'Evento').trim() || 'Evento',
            start,
            end,
            allDay: String(payload.all_day || '0') === '1',
            classNames: ['crm-cal-' + String(isTask ? (String(payload.task_status || '') === 'realizada' ? 'emerald' : 'indigo') : (payload.color || 'indigo')).trim()],
            extendedProps: {
                source,
                type: isTask ? 'task' : eventType,
                entity_id: entityId,
                href: isTask
                    ? (String((responseData && responseData.href) || '').trim() || `router.php?view=calendario&action=preview_task&id=${entityId}`)
                    : `router.php?view=calendario&action=preview_event&id=${entityId}`,
                editable: source === 'core_calendar',
                is_draggable: true,
                is_resizable: true,
                client_id: Number(payload.client_id || 0),
                prospect_id: Number(payload.prospect_id || 0),
                owner_user_id: currentCalendarUserId,
                context: String(payload.context_scope || 'global'),
                context_id: Number(payload.context_scope_id || 0),
                icon: isTask ? 'circle-check' : (payload.icon || normalizeCalendarIcon('', eventType)),
                meta: {
                    visibility_scope: String(payload.visibility_scope || 'shared'),
                    owner_name: currentCalendarUserName
                }
            }
        };
    };
    const applyOptimisticCalendarEvent = (eventData) => {
        if (!calendar || !eventData || !eventData.id) return;
        const existing = calendar.getEventById(String(eventData.id));
        if (existing) existing.remove();
        calendar.addEvent(eventData);
    };
    const renderCalendarEventContent = (arg) => {
        const ext = (arg && arg.event && arg.event.extendedProps) ? arg.event.extendedProps : {};
        const iconName = String(ext.icon || '').trim();
        const wrap = document.createElement('div');
        wrap.className = 'crm-calendar-event-shell';

        const icon = document.createElement('span');
        icon.className = 'crm-calendar-event-shell__icon';
        const iconNode = document.createElement('i');
        iconNode.setAttribute('data-core-icon', normalizeCalendarIcon(iconName, ext.type || 'event'));
        iconNode.className = 'w-4 h-4';
        icon.appendChild(iconNode);
        wrap.appendChild(icon);

        const titleWrap = document.createElement('div');
        titleWrap.className = 'crm-calendar-event-shell__title';
        const titleText = [];
        const viewType = String((arg && arg.view && arg.view.type) || '').trim();
        if (arg.timeText && !viewType.startsWith('list')) titleText.push(String(arg.timeText).trim());
        titleText.push(String(arg.event.title || 'Evento').trim());
        titleWrap.textContent = titleText.filter(Boolean).join(' ');
        wrap.appendChild(titleWrap);

        return { domNodes: [wrap] };
    };

    const callMutation = async (action, formData) => {
        const rsp = await fetch('router.php?view=calendario&action=' + encodeURIComponent(action), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
            body: new URLSearchParams(formData).toString()
        });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida del servidor' }));
        if (!rsp.ok || !data.ok) {
            throw new Error(data.error || 'No se pudo completar la operación');
        }
        return data;
    };
    const resetForm = async () => {
        form.reset();
        form.entity_id.value = '0';
        currentCoreEventId = 0;
        iconWasManuallyChanged = false;
        formTitle.textContent = 'Nuevo evento';
        deleteBtn.classList.add('hidden');
        sendInvitesBtn?.classList.add('hidden');
        syncTypeUi();
        if (form.icon) form.icon.value = normalizeCalendarIcon('', eventTypeField.value || 'event');
        syncColorPickerUi();
        syncIconPickerUi();
        if (descriptionHidden) descriptionHidden.value = '';
        if (descriptionJsonHidden) descriptionJsonHidden.value = '';
        if (form.task_priority) form.task_priority.value = 'media';
        if (form.task_status) form.task_status.value = 'por_hacer';
        if (form.visibility_scope) form.visibility_scope.value = 'shared';
        await resetDescriptionEditor('', '');
        initEnhancedSelectors();
        updateFormPreview();
    };

    const setMultiSelect = (selectNode, values) => {
        const set = new Set((values || []).map((v) => String(v)));
        Array.from(selectNode.options).forEach((opt) => {
            opt.selected = set.has(String(opt.value));
        });
    };

    const openCreateForm = async (startDate, endDate, allDay) => {
        await resetForm();
        eventTypeField.value = 'event';
        form.color.value = 'indigo';
        if (form.icon) form.icon.value = normalizeCalendarIcon('', 'event');
        syncTypeUi();
        syncColorPickerUi();
        syncIconPickerUi();
        const baseStart = startDate instanceof Date ? new Date(startDate.getTime()) : new Date();
        const baseEnd = endDate instanceof Date ? new Date(endDate.getTime()) : new Date(baseStart.getTime() + 3600000);
        const spanMs = Math.max(0, baseEnd.getTime() - baseStart.getTime());
        const isSingleAllDaySelection = !!allDay && spanMs <= 86400000;
        const effectiveAllDay = !!allDay && !isSingleAllDaySelection;
        const draftStart = (allDay || effectiveAllDay)
            ? alignAllDayDraftDate(baseStart, 9, 0)
            : baseStart;
        const draftEnd = effectiveAllDay
            ? alignAllDayDraftDate(baseStart, Math.max(10, 9 + Math.max(1, Math.round(spanMs / 3600000))), 0)
            : new Date(draftStart.getTime() + (isSingleAllDaySelection ? 3600000 : Math.max(3600000, spanMs)));
        setDatepickerValue(form.start_at, draftStart);
        setDatepickerValue(form.end_at, draftEnd);
        form.all_day.checked = effectiveAllDay;
        updateFormPreview();
        openForm();
    };

    const clearActiveSelection = () => {
        activeSelection = null;
    };

    const getTimeGridSlotDurationMs = () => 30 * 60 * 1000;

    const getSingleSlotEnd = (startDate, allDay) => {
        const base = startDate instanceof Date ? startDate : new Date();
        if (allDay) {
            return new Date(base.getTime() + 86400000);
        }
        return new Date(base.getTime() + getTimeGridSlotDurationMs());
    };

    const selectionLooksMultiple = (selection) => {
        if (!selection || !(selection.start instanceof Date) || !(selection.end instanceof Date)) return false;
        const spanMs = Math.max(0, selection.end.getTime() - selection.start.getTime());
        if (selection.allDay) {
            return spanMs > 86400000;
        }
        return spanMs > getTimeGridSlotDurationMs();
    };

    const getSelectionMenuPoint = () => {
        const highlights = Array.from(el.querySelectorAll('.fc-highlight'));
        if (highlights.length === 0) {
            return {
                x: Math.round(window.innerWidth / 2),
                y: Math.round(window.innerHeight / 2),
            };
        }
        let minLeft = Number.POSITIVE_INFINITY;
        let minTop = Number.POSITIVE_INFINITY;
        let maxRight = 0;
        let maxBottom = 0;
        highlights.forEach((node) => {
            if (!(node instanceof HTMLElement)) return;
            const rect = node.getBoundingClientRect();
            minLeft = Math.min(minLeft, rect.left);
            minTop = Math.min(minTop, rect.top);
            maxRight = Math.max(maxRight, rect.right);
            maxBottom = Math.max(maxBottom, rect.bottom);
        });
        return {
            x: Math.round(minLeft + ((maxRight - minLeft) / 2)),
            y: Math.round(minTop + Math.min(48, (maxBottom - minTop) / 2)),
        };
    };

    const createBookingBlockFromSelection = async (selection) => {
        if (!selection) return;
        const payload = {
            title: selection.allDay ? 'Bloqueo de citas' : 'Bloqueo horario citas',
            start_at: fromDateToMysql(selection.start),
            end_at: fromDateToMysql(selection.end),
            all_day: selection.allDay ? '1' : '0',
            context_scope: form.context_scope.value || 'global',
            context_scope_id: form.context_scope_id.value || '0',
        };
        await callMutation('create_booking_block', payload);
        calendar?.unselect();
        calendar?.refetchEvents();
        showFeedback('Bloqueo de citas creado correctamente.', 'success');
    };

    const openSelectionContextMenu = (x, y, selection) => {
        if (!selection || !window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
        window.CorePines.openContextMenu({
            x,
            y,
            items: [
                {
                    label: 'Bloquear estos días citas',
                    onClick: async () => {
                        try {
                            await createBookingBlockFromSelection(selection);
                        } catch (err) {
                            showFeedback(err.message || 'No se pudo bloquear el rango seleccionado.', 'error');
                        }
                    }
                },
                {
                    label: 'Nuevo evento',
                    onClick: () => {
                        void openCreateForm(selection.start, selection.end, selection.allDay);
                    }
                },
                {
                    label: 'Cancelar selección',
                    onClick: () => { calendar?.unselect(); }
                }
            ]
        });
    };

    const selectionKeyForDates = (startDate, endDate, allDay) => {
        const startKey = startDate instanceof Date ? startDate.toISOString() : '';
        const endKey = endDate instanceof Date ? endDate.toISOString() : '';
        return `${allDay ? '1' : '0'}|${startKey}|${endKey}`;
    };

    const resolveDateFromContextTarget = (target) => {
        if (!(target instanceof Element)) return null;
        const datedNode = target.closest('.fc-timegrid-col[data-date], .fc-daygrid-day[data-date], [data-date]');
        const dateRaw = datedNode instanceof HTMLElement ? String(datedNode.getAttribute('data-date') || '').trim() : '';
        if (dateRaw === '') return null;

        const laneNode = target.closest('[data-time]');
        const timeRaw = laneNode instanceof HTMLElement ? String(laneNode.getAttribute('data-time') || '').trim() : '';
        if (timeRaw !== '') {
            const resolved = new Date(`${dateRaw}T${timeRaw}`);
            return Number.isNaN(resolved.getTime()) ? null : resolved;
        }

        const fallback = new Date(`${dateRaw}T09:00:00`);
        return Number.isNaN(fallback.getTime()) ? null : fallback;
    };

    const openEditForm = async (eventId) => {
        const rsp = await fetch('router.php?view=calendario&action=event_payload&id=' + encodeURIComponent(eventId), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await rsp.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!rsp.ok || !data.ok || !data.event) {
            throw new Error(data.error || 'No se pudo cargar el evento');
        }
        const ev = data.event;
        await resetForm();
        currentCoreEventId = Number(ev.id || 0);
        form.entity_id.value = String(currentCoreEventId);
        formTitle.textContent = 'Editar evento';
        deleteBtn.classList.remove('hidden');

        form.title.value = ev.title || '';
        eventTypeField.value = ev.event_type || 'event';
        syncTypeUi();
        if (descriptionHidden) descriptionHidden.value = ev.description || '';
        if (descriptionJsonHidden) descriptionJsonHidden.value = ev.description_json || '';
        form.location.value = ev.location || '';
        form.color.value = ev.color || 'indigo';
        if (form.icon) form.icon.value = normalizeCalendarIcon(ev.icon || '', ev.event_type || 'event');
        iconWasManuallyChanged = true;
        syncColorPickerUi();
        syncIconPickerUi();
        form.meeting_channel.value = ev.meeting_channel || '';
        form.meeting_link.value = ev.meeting_link || '';
        form.guest_emails.value = Array.isArray(ev.invitees)
            ? ev.invitees.map((invitee) => {
                const email = String((invitee && invitee.email) || '').trim();
                const name = String((invitee && invitee.name) || '').trim();
                if (!email) return '';
                return name ? `${name} <${email}>` : email;
            }).filter(Boolean).join('\n')
            : '';
        if (form.visibility_scope) form.visibility_scope.value = ev.visibility_scope || 'shared';
        form.client_id.value = ev.client_id ? String(ev.client_id) : '';
        form.prospect_id.value = ev.prospect_id ? String(ev.prospect_id) : '';
        // El datepicker mantiene una instancia propia: asignar solo .value deja
        // el campo visible vacío al editar aunque el formulario tenga el dato.
        const eventStart = ev.start_at ? parseFormDateValue(toLocalInput(ev.start_at)) : null;
        const eventEnd = ev.end_at ? parseFormDateValue(toLocalInput(ev.end_at)) : null;
        setDatepickerValue(form.start_at, eventStart);
        setDatepickerValue(form.end_at, eventEnd);
        form.all_day.checked = Number(ev.all_day || 0) === 1;
        if (ev.context) form.context_scope.value = ev.context;
        if (ev.context_id !== undefined && ev.context_id !== null) form.context_scope_id.value = String(ev.context_id);

        setMultiSelect(form['staff_user_ids[]'], ev.participant_ids || []);
        initEnhancedSelectors();
        await resetDescriptionEditor(ev.description || '', ev.description_json || '');
        updateFormPreview();
        openForm();
    };

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitter = e.submitter instanceof HTMLButtonElement ? e.submitter : null;
        if (submitter) {
            submitter.disabled = true;
            submitter.classList.add('opacity-60');
        }
        if (descriptionEditor && descriptionHidden && descriptionJsonHidden && window.CoreRichEditor) {
            await window.CoreRichEditor.syncHidden(descriptionEditor, descriptionHidden, descriptionJsonHidden);
        }
        const selectedStaff = Array.from(form['staff_user_ids[]'].selectedOptions).map((o) => o.value).filter(Boolean);
        const payload = {
            entity_id: form.entity_id.value || '0',
            event_type: eventTypeField.value || 'event',
            title: form.title.value.trim(),
            description: String((descriptionHidden && descriptionHidden.value) || '').trim(),
            location: form.location.value.trim(),
            start_at: toMysql(form.start_at.value),
            end_at: toMysql(form.end_at.value),
            all_day: form.all_day.checked ? '1' : '0',
            color: form.color.value || 'indigo',
            icon: form.icon ? (form.icon.value || normalizeCalendarIcon('', eventTypeField.value || 'event')) : 'calendar-days',
            meeting_channel: form.meeting_channel.value || '',
            meeting_link: form.meeting_link.value.trim(),
            guest_emails: form.guest_emails.value.trim(),
            client_id: form.client_id.value || '0',
            prospect_id: form.prospect_id.value || '0',
            context_scope: form.context_scope.value || 'global',
            context_scope_id: form.context_scope_id.value || '0',
            visibility_scope: form.visibility_scope ? (form.visibility_scope.value || 'shared') : 'shared',
            staff_user_ids: selectedStaff.join(','),
            notify_policy: 'staff_and_clients',
            task_priority: form.task_priority ? (form.task_priority.value || 'media') : 'media',
            task_status: form.task_status ? (form.task_status.value || 'por_hacer') : 'por_hacer',
        };

        try {
            const isTask = String(payload.event_type || '') === 'task';
            const action = isTask
                ? 'create_calendar_task'
                : (Number(payload.entity_id) > 0 ? 'update_event' : 'create_event');
            if (isTask && Number(payload.entity_id) > 0) {
                throw new Error('Las tareas del calendario se editan desde el módulo de tareas.');
            }
            if (!isTask && payload.visibility_scope === 'private' && selectedStaff.length > 0) {
                const confirmed = window.confirm('Este evento es privado, pero al tener participantes internos también será visible para ellos. ¿Continuar?');
                if (!confirmed) {
                    return;
                }
            }
            const result = await callMutation(action, payload);
            applyOptimisticCalendarEvent(buildOptimisticCalendarEvent(action, payload, result));
            closeForm();
            scheduleCalendarRefetch(260);
            showFeedback(isTask ? 'Tarea creada correctamente.' : 'Evento guardado correctamente.', 'success');
        } catch (err) {
            showFeedback(err.message || 'No se pudo guardar', 'error');
        } finally {
            if (submitter) {
                submitter.disabled = false;
                submitter.classList.remove('opacity-60');
            }
        }
    });
    eventTypeField.addEventListener('change', () => {
        syncTypeUi();
        if (!iconWasManuallyChanged && form.icon) {
            form.icon.value = normalizeCalendarIcon('', eventTypeField.value || 'event');
        }
        syncIconPickerUi();
        updateFormPreview();
    });
    colorPicker?.querySelectorAll('[data-fc-color]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const value = String(btn.getAttribute('data-fc-color') || '').trim();
            if (!value || !form.color) return;
            form.color.value = value;
            syncColorPickerUi();
            updateFormPreview();
        });
    });
    iconPicker?.querySelectorAll('[data-fc-icon]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const value = String(btn.getAttribute('data-fc-icon') || '').trim();
            if (!value || !form.icon) return;
            form.icon.value = value;
            iconWasManuallyChanged = true;
            syncIconPickerUi();
            updateFormPreview();
        });
    });
    [form.title, form.start_at, form.end_at, form.location, form.meeting_channel, form.meeting_link, form.all_day, form.client_id, form.prospect_id].forEach((node) => {
        if (!node || typeof node.addEventListener !== 'function') return;
        node.addEventListener('change', updateFormPreview);
        node.addEventListener('input', updateFormPreview);
    });
    previewPrevBtn?.addEventListener('click', () => shiftPreviewRange(-1));
    previewNextBtn?.addEventListener('click', () => shiftPreviewRange(1));

    deleteBtn?.addEventListener('click', async () => {
        if (!currentCoreEventId) return;
        if (!window.confirm('¿Eliminar este evento?')) return;
        try {
            await callMutation('delete_event', { entity_id: String(currentCoreEventId) });
            closeForm();
            calendar.refetchEvents();
            showFeedback('Evento eliminado correctamente.', 'success');
        } catch (err) {
            showFeedback(err.message || 'No se pudo eliminar', 'error');
        }
    });
    sendInvitesBtn?.addEventListener('click', async () => {
        if (!currentCoreEventId) return;
        try {
            const result = await callMutation('send_event_invites', { entity_id: String(currentCoreEventId) });
            const sent = Number(result?.data?.sent || 0);
            const queued = Number(result?.data?.queued || 0);
            const skipped = Number(result?.data?.skipped || 0);
            const failed = Number(result?.data?.failed || 0);
            if (queued > 0 && sent === 0 && failed === 0) {
                showFeedback(`Invitaciones en cola: ${queued}. Se enviarán en breve.`, 'success');
            } else {
                showFeedback(`Invitaciones: ${sent} enviadas, ${skipped} omitidas, ${failed} fallidas.`, failed > 0 && sent === 0 ? 'error' : 'success');
            }
        } catch (err) {
            showFeedback(err.message || 'No se pudieron enviar las invitaciones.', 'error');
        }
    });

    const openEmptySlotContextMenu = (x, y, date) => {
        if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
        const slotStart = date instanceof Date ? date : new Date();
        const slotEnd = new Date(slotStart.getTime() + 3600000);
        window.CorePines.openContextMenu({
            x,
            y,
            items: [
                {
                    label: 'Nuevo evento',
                    onClick: () => { void openCreateForm(slotStart, slotEnd, false); }
                },
                {
                    label: 'Ir a hoy',
                    onClick: () => { calendar?.today(); }
                },
                {
                    label: 'Recargar',
                    onClick: () => { calendar?.refetchEvents(); }
                }
            ]
        });
    };

    const openEventContextMenu = (x, y, info) => {
        if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
        const ext = info.event.extendedProps || {};
        const source = String(ext.source || '');
        const entityId = Number(ext.entity_id || 0);
        const href = String(ext.href || '').trim();
        const coreType = String(ext.type || '').toLowerCase();
        const clientId = Number(ext.client_id || 0);
        const prospectId = Number(ext.prospect_id || 0);
        const clientHref = buildClientDetailHref(clientId);
        const prospectHref = buildProspectDetailHref(prospectId);
        const taskHref = source === 'core' && coreType === 'task' ? buildTaskWorkspaceHref(entityId) : '';
        const ticketHref = source === 'core' && coreType === 'ticket' ? buildTicketWorkspaceHref(entityId) : '';
        const canEditCoreEvent = source === 'core_calendar' && entityId > 0 && ['meeting', 'event', 'task'].includes(coreType);
        const openFullHref = coreType === 'lead' && entityId > 0
            ? buildProspectDetailHref(entityId)
            : (coreType === 'conversion' && clientId > 0
                ? buildClientDetailHref(clientId)
                : '');
        const previewOptions = {
            openFullHref,
            editCoreEventId: canEditCoreEvent ? entityId : 0,
        };
        const items = [];
        const pushPreviewItem = () => {
            if (!href || href.indexOf('action=preview_') === -1) return;
            items.push({
                label: source === 'core_calendar' ? 'Vista rápida del evento' : 'Vista rápida',
                onClick: async () => {
                    try {
                        if (source === 'core_calendar' && entityId > 0) {
                            await openCoreEventPreview(entityId, info.event.title || 'Detalle');
                            return;
                        }
                        await openPreviewFromHref(href, info.event.title || 'Detalle', previewOptions);
                    } catch (err) {
                        showFeedback(err.message || 'No se pudo abrir la vista previa', 'error');
                    }
                }
            });
        };
        const pushNavigateItem = (label, targetHref) => {
            const safeHref = String(targetHref || '').trim();
            if (!safeHref) return;
            items.push({
                label,
                onClick: () => {
                    navigateCalendarHref(safeHref);
                }
            });
        };
        const pushLinkedEntityItems = () => {
            if (clientHref) pushNavigateItem('Abrir cliente relacionado', clientHref);
            if (prospectHref) pushNavigateItem('Abrir prospecto relacionado', prospectHref);
        };

        if (source === 'core' && coreType === 'task' && entityId > 0) {
            pushNavigateItem('Abrir tarea', taskHref);
            pushPreviewItem();
            pushLinkedEntityItems();
        } else if (source === 'core' && coreType === 'ticket' && entityId > 0) {
            pushNavigateItem('Abrir ticket', ticketHref);
            pushPreviewItem();
            pushLinkedEntityItems();
        } else if (source === 'core' && (coreType === 'lead' || coreType === 'prospect') && entityId > 0) {
            pushNavigateItem('Abrir prospecto', buildProspectDetailHref(entityId));
            pushPreviewItem();
        } else if (source === 'core' && coreType === 'conversion') {
            if (clientHref) pushNavigateItem('Abrir cliente convertido', clientHref);
            pushPreviewItem();
        } else if (source === 'core' && coreType === 'client' && entityId > 0) {
            pushNavigateItem('Abrir cliente', buildClientDetailHref(entityId));
            pushPreviewItem();
        } else {
            pushPreviewItem();
        }

        if (source === 'core_calendar' && entityId > 0) {
            if (canEditCoreEvent) {
                items.push({
                    label: 'Editar evento',
                    onClick: () => { void openEditForm(entityId); }
                });
            }
            pushLinkedEntityItems();
            if (openFullHref) {
                pushNavigateItem('Abrir ficha relacionada', openFullHref);
            }
            if (coreType === 'meeting' || coreType === 'event') {
                items.push({
                    label: 'Enviar invitación',
                    onClick: async () => {
                        try {
                            const result = await callMutation('send_event_invites', { entity_id: String(entityId) });
                            const sent = Number(result?.data?.sent || 0);
                            const queued = Number(result?.data?.queued || 0);
                            const skipped = Number(result?.data?.skipped || 0);
                            const failed = Number(result?.data?.failed || 0);
                            if (queued > 0 && sent === 0 && failed === 0) {
                                showFeedback(`Invitaciones en cola: ${queued}. Se enviarán en breve.`, 'success');
                            } else {
                                showFeedback(`Invitaciones: ${sent} enviadas, ${skipped} omitidas, ${failed} fallidas.`, failed > 0 && sent === 0 ? 'error' : 'success');
                            }
                        } catch (err) {
                            showFeedback(err.message || 'No se pudieron enviar las invitaciones.', 'error');
                        }
                    }
                });
            }
            items.push({
                label: 'Eliminar evento',
                danger: true,
                onClick: async () => {
                    if (!window.confirm('¿Eliminar este evento?')) return;
                    try {
                        await callMutation('delete_event', { entity_id: String(entityId) });
                        calendar?.refetchEvents();
                        showFeedback('Evento eliminado correctamente.', 'success');
                    } catch (err) {
                        showFeedback(err.message || 'No se pudo eliminar', 'error');
                    }
                }
            });
        }

        if (href && href.indexOf('action=preview_') === -1) {
            pushNavigateItem('Abrir detalle', href);
        } else if (href && items.length === 0) {
            pushNavigateItem('Abrir detalle', href);
        }
        if (items.length === 0) return;
        window.CorePines.openContextMenu({ x, y, items });
    };

    const responsiveMedia = window.matchMedia('(max-width: 767px)');
    const getResponsiveCalendarConfig = () => {
        const isMobile = responsiveMedia.matches;
        return {
            isMobile,
            initialView: isMobile ? 'listWeek' : 'dayGridMonth',
            headerToolbar: isMobile
                ? {
                    left: 'prev,next',
                    center: 'title',
                    right: 'listWeek,timeGridDay'
                }
                : {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
                },
            buttonText: isMobile
                ? { today: 'Hoy', month: 'Mes', week: 'Sem', day: 'Día', list: 'Lista' }
                : { today: 'Hoy', month: 'Mes', week: 'Semana', day: 'Día', list: 'Lista semanal' },
            dayMaxEventRows: isMobile ? 2 : 4,
            aspectRatio: isMobile ? 0.82 : 1.55,
        };
    };
    const responsiveConfig = getResponsiveCalendarConfig();
    let calendarIconsFrame = 0;
    const scheduleCalendarIcons = () => {
        if (calendarIconsFrame) return;
        calendarIconsFrame = window.requestAnimationFrame(() => {
            calendarIconsFrame = 0;
            mountCalendarIcons(el);
        });
    };
    const calendarOptions = {
        locale: 'es',
        initialView: responsiveConfig.initialView,
        <?php if ($initialDate !== ''): ?>initialDate: <?php echo json_encode($initialDate, JSON_UNESCAPED_SLASHES); ?>,<?php endif; ?>
        height: 'auto',
        nowIndicator: true,
        stickyHeaderDates: true,
        headerToolbar: responsiveConfig.headerToolbar,
        buttonText: responsiveConfig.buttonText,
        dayMaxEventRows: responsiveConfig.dayMaxEventRows,
        moreLinkClick: 'popover',
        aspectRatio: responsiveConfig.aspectRatio,
        editable: true,
        selectable: true,
        eventDurationEditable: true,
        eventStartEditable: true,
        progressiveEventRendering: true,
        eventContent: renderCalendarEventContent,
        eventsSet: scheduleCalendarIcons,
        eventSources: [{
            events: async (fetchInfo, successCallback, failureCallback) => {
                try {
                    const url = feedBase
                        + '&start=' + encodeURIComponent(fetchInfo.startStr || '')
                        + '&end=' + encodeURIComponent(fetchInfo.endStr || '');
                    const rsp = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    const data = await rsp.json().catch(() => ({}));
                    if (!rsp.ok) {
                        throw new Error((data && data.error) ? data.error : 'No se pudo cargar el feed');
                    }
                    const list = Array.isArray(data) ? data : (Array.isArray(data.events) ? data.events : []);
                    successCallback(list);
                } catch (err) {
                    console.error('Calendar feed error', err);
                    failureCallback(err);
                    showFeedback(err.message || 'No se pudo cargar el calendario.', 'error');
                }
            }
        }],
        select: (info) => {
            const selection = {
                start: info.start,
                end: info.end || new Date(info.start.getTime() + 3600000),
                allDay: !!info.allDay,
            };
            activeSelection = selection;
            if (selectionLooksMultiple(selection)) {
                const point = getSelectionMenuPoint();
                openSelectionContextMenu(point.x, point.y, selection);
                return;
            }
        },
        unselect: () => clearActiveSelection(),
        dateClick: async (info) => {
            if (!info || !(info.date instanceof Date)) return;
            const endDate = getSingleSlotEnd(info.date, !!info.allDay);
            const clickKey = selectionKeyForDates(info.date, endDate, !!info.allDay);
            const now = Date.now();
            if (lastDateClickKey === clickKey && (now - lastDateClickAt) <= 360) {
                lastDateClickAt = 0;
                lastDateClickKey = '';
                activeSelection = null;
                calendar?.unselect();
                await openCreateForm(info.date, endDate, !!info.allDay);
                return;
            }
            lastDateClickAt = now;
            lastDateClickKey = clickKey;
            activeSelection = {
                start: info.date,
                end: endDate,
                allDay: !!info.allDay,
            };
        },
        eventDidMount: (info) => {
            const eventEl = info && info.el ? info.el : null;
            if (!(eventEl instanceof HTMLElement)) return;
            eventEl.addEventListener('contextmenu', (ev) => {
                ev.preventDefault();
                hideTooltip();
                openEventContextMenu(ev.clientX, ev.clientY, info);
            });
        },
        eventDrop: async (info) => {
            const ext = info.event.extendedProps || {};
            if (!ext.entity_id || !ext.source) {
                info.revert();
                return;
            }
            if (ext.is_draggable === false) {
                info.revert();
                showFeedback('Este evento no permite movimiento.', 'info');
                return;
            }
            try {
                await callMutation('move_event', {
                    source: String(ext.source),
                    type: String(ext.type || ''),
                    entity_id: String(ext.entity_id),
                    start_at: fromDateToMysql(info.event.start)
                });
            } catch (err) {
                info.revert();
                showFeedback(err.message || 'No se pudo mover el evento', 'error');
            }
        },
        eventResize: async (info) => {
            const ext = info.event.extendedProps || {};
            if (!ext.entity_id || !ext.source) {
                info.revert();
                return;
            }
            if (ext.is_resizable === false) {
                info.revert();
                showFeedback('Este evento no permite cambiar duración.', 'info');
                return;
            }
            const oldEnd = info.oldEvent && info.oldEvent.end ? info.oldEvent.end : info.oldEvent.start;
            const newEnd = info.event.end ? info.event.end : info.event.start;
            const deltaMinutes = Math.round((newEnd.getTime() - oldEnd.getTime()) / 60000);
            if (deltaMinutes === 0) {
                return;
            }
            try {
                await callMutation('resize_event', {
                    source: String(ext.source),
                    type: String(ext.type || ''),
                    entity_id: String(ext.entity_id),
                    delta_minutes: String(deltaMinutes),
                    start_at: fromDateToMysql(info.event.start),
                    end_at: fromDateToMysql(newEnd)
                });
            } catch (err) {
                info.revert();
                showFeedback(err.message || 'No se pudo redimensionar el evento', 'error');
            }
        },
        eventMouseEnter: (info) => {
            if (!tooltip || !tooltipTitle || !tooltipMeta) return;
            const ext = info.event.extendedProps || {};
            const meta = ext.meta && typeof ext.meta === 'object' ? ext.meta : {};
            const type = String(ext.type || 'evento').toLowerCase();
            const typeMeta = calendarTypeMeta(type);
            const visibilityLabel = calendarVisibilityLabel(meta.visibility_scope || '');
            const startTxt = info.event.start ? fmtDate(info.event.start) : '';
            const endTxt = info.event.end ? fmtDate(info.event.end) : '';
            const clientName = resolveOptionLabel(form.client_id, ext.client_id || '');
            const prospectName = resolveOptionLabel(form.prospect_id, ext.prospect_id || '');
            const ownerName = String(meta.owner_name || (Number(ext.owner_user_id || 0) === currentCalendarUserId ? currentCalendarUserName : '') || '').trim();
            const relatedParts = [];
            if (clientName) relatedParts.push(`Cliente: ${clientName}`);
            if (prospectName) relatedParts.push(`Prospecto: ${prospectName}`);
            if (ownerName) relatedParts.push(`Creado por: ${ownerName}`);
            tooltipTitle.textContent = info.event.title || 'Evento';
            tooltipMeta.textContent = `${typeMeta.label}${visibilityLabel ? ` · ${visibilityLabel}` : ''}${startTxt ? ` · ${startTxt}` : ''}${endTxt ? ` → ${endTxt}` : ''}`;
            if (tooltipBadge) tooltipBadge.textContent = visibilityLabel || typeMeta.label;
            if (tooltipRelated) tooltipRelated.textContent = relatedParts.join(' · ');
            tooltip.classList.remove('hidden');
            const x = Math.min(window.innerWidth - 280, info.jsEvent.clientX + 14);
            const y = Math.min(window.innerHeight - 90, info.jsEvent.clientY + 14);
            tooltip.style.left = `${Math.max(8, x)}px`;
            tooltip.style.top = `${Math.max(8, y)}px`;
        },
        eventMouseLeave: () => hideTooltip(),
        eventDragStart: () => hideTooltip(),
        eventClick: async (info) => {
            info.jsEvent.preventDefault();
            hideTooltip();
            const ext = info.event.extendedProps || {};
            const source = String(ext.source || '');
            const type = String(ext.type || '').toLowerCase();
            const entityId = Number(ext.entity_id || 0);
            const href = String(ext.href || '').trim();
            if (!href) return;
            if (source === 'core_calendar' && entityId > 0) {
                try {
                    await openCoreEventPreview(entityId, info.event.title || 'Detalle');
                } catch (err) {
                    showFeedback(err.message || 'No se pudo abrir la vista previa', 'error');
                }
                return;
            }
            const isPreviewRoute = href.indexOf('view=calendario&action=preview_') !== -1;
            if (isPreviewRoute) {
                try {
                    const eventClientId = Number(ext.client_id || 0);
                    const openFullHref = type === 'task' && source === 'core' && entityId > 0
                        ? buildTaskWorkspaceHref(entityId)
                        : (type === 'ticket' && source === 'core' && entityId > 0
                            ? buildTicketWorkspaceHref(entityId)
                            : (type === 'lead' && entityId > 0
                                ? buildProspectDetailHref(entityId)
                                : (type === 'conversion' && eventClientId > 0
                                    ? buildClientDetailHref(eventClientId)
                                    : '')));
                    await openPreviewFromHref(href, info.event.title || 'Detalle', {
                        openFullHref,
                        editCoreEventId: source === 'core_calendar' && entityId > 0 ? entityId : 0,
                    });
                } catch (err) {
                    showFeedback(err.message || 'No se pudo abrir la vista previa', 'error');
                }
                return;
            }
            navigateCalendarHref(href);
        }
    };

    let calendar = null;
    try {
        calendar = new FullCalendar.Calendar(el, calendarOptions);
        calendar.render();
        const routeWantsCreate = new URLSearchParams(window.location.search).get('open_create') === '1';
        if (routeWantsCreate) {
            window.setTimeout(() => {
                void openCreateForm(new Date(), new Date(Date.now() + 3600000), false);
            }, 0);
        }
    } catch (err) {
        console.error('FullCalendar init error', err);
        el.innerHTML = '<div class="p-4 rounded-md border border-red-500/25 bg-red-500/10 text-red-700 label-mono text-[10px]">Error al inicializar calendario. Revisa consola y recarga.</div>';
        return;
    }
    const applyResponsiveCalendarConfig = () => {
        if (!calendar) return;
        const cfg = getResponsiveCalendarConfig();
        calendar.setOption('headerToolbar', cfg.headerToolbar);
        calendar.setOption('buttonText', cfg.buttonText);
        calendar.setOption('dayMaxEventRows', cfg.dayMaxEventRows);
        calendar.setOption('aspectRatio', cfg.aspectRatio);
        const currentView = String(calendar.view && calendar.view.type ? calendar.view.type : '');
        if (cfg.isMobile) {
            if (!['listWeek', 'timeGridDay'].includes(currentView)) {
                calendar.changeView('listWeek');
            }
        } else if (currentView === 'listWeek') {
            calendar.changeView('dayGridMonth');
        }
        calendar.updateSize();
    };
    if (typeof responsiveMedia.addEventListener === 'function') {
        responsiveMedia.addEventListener('change', applyResponsiveCalendarConfig);
    } else if (typeof responsiveMedia.addListener === 'function') {
        responsiveMedia.addListener(applyResponsiveCalendarConfig);
    }
    initEnhancedSelectors();
    ensureDescriptionEditor().catch(() => {});
    el.addEventListener('contextmenu', (ev) => {
        const target = ev.target instanceof Element ? ev.target : null;
        if (!target) return;
        if (activeSelection && target.closest('.fc-highlight')) {
            ev.preventDefault();
            openSelectionContextMenu(ev.clientX, ev.clientY, activeSelection);
            return;
        }
        if (target.closest('.fc-event')) return;
        const dateObj = resolveDateFromContextTarget(target);
        if (!(dateObj instanceof Date) || Number.isNaN(dateObj.getTime())) return;
        ev.preventDefault();
        openEmptySlotContextMenu(ev.clientX, ev.clientY, dateObj);
    });
    root.querySelector('#fc-today-btn')?.addEventListener('click', () => calendar.today());
    root.querySelector('#fc-refresh-btn')?.addEventListener('click', () => calendar.refetchEvents());
    activityToggle?.addEventListener('click', () => {
        const nextUrl = new URL(window.location.href);
        const active = activityToggle.getAttribute('aria-pressed') === 'true';
        if (active) {
            nextUrl.searchParams.delete('activity');
        } else {
            nextUrl.searchParams.set('activity', '1');
        }
        if (window.htmx) {
            // `admin.php` is the shell, not an HTMX fragment. Request the router
            // explicitly or the whole shell (and its global scripts) is inserted
            // into #main-content, duplicating the interface and declarations.
            const routerUrl = new URL('router.php', window.location.href);
            routerUrl.search = nextUrl.search;
            window.history.pushState({}, '', nextUrl.pathname + nextUrl.search);
            window.htmx.ajax('GET', routerUrl.pathname + routerUrl.search, {
                target: '#main-content',
                swap: 'innerHTML',
            });
            return;
        }
        window.location.assign(nextUrl.toString());
    });
    syncColorPickerUi();
    };
    boot();
})();
</script>
