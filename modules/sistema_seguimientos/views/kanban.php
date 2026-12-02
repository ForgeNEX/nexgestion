<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';
gpc_guard_view($pdo, 'gpc_kanban');

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$canDeleteStageless = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_kanban.eliminar', $current_group_id ?? null);

$sectorFilter = (int)($_GET['sector'] ?? 0);
$sectors = gpc_sectors($pdo);
$stages  = gpc_kanban_stages($pdo, $sectorFilter > 0 ? $sectorFilter : null);

$where = ["p.section = 'KANBAN'"];
$params = [];
if ($sectorFilter > 0) { $where[] = "p.sector_id = ?"; $params[] = $sectorFilter; }

$cards = [];
try {
    $sql = "SELECT p.id, p.name, p.company_name, p.mobile_phone, p.email, p.kanban_stage_id,
                   p.next_action_date, p.lead_score, p.notes, p.default_message,
                   p.last_contact_at, p.last_contact_method,
                   s.name AS sector_name, s.color AS sector_color
            FROM mod_gpc_prospects p
            LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY COALESCE(p.next_action_date, '9999-12-31') ASC, p.id DESC";
    $st = $pdo->prepare($sql); $st->execute($params);
    $cards = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$byStage = [];
foreach ($cards as $c) {
    $sid = (int)($c['kanban_stage_id'] ?? 0);
    $byStage[$sid][] = $c;
}

$stagelessCount = 0;
try {
    $stagelessCount = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'KANBAN' AND (kanban_stage_id IS NULL OR kanban_stage_id = 0)")->fetchColumn();
} catch (Throwable $e) {}

$prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
$today  = date('Y-m-d');
$defaultView = (string)gpc_get_setting($pdo, 'kanban_default_view', 'kanban');
if (!in_array($defaultView, ['kanban', 'list'], true)) $defaultView = 'kanban';
?>
<div data-module-root="gestion_prospectos_clientes" data-gpc-kanban-root class="space-y-5">
    <?php echo gpc_render_module_header('gpc_kanban', 'Kanban de prospectos', 'Pipeline visual con etapas, recordatorios y plantillas de contacto.', $flash); ?>

    <?php if ($stagelessCount > 0): ?>
    <div role="status" data-ds-accent="warning" class="flex items-center gap-3 px-4 py-2.5 rounded-lg bg-[var(--ds-semantic-status-warning-surface,#FFFAEB)] border border-[var(--ds-semantic-status-warning-border,#FEDF89)] text-[var(--ds-semantic-status-warning,#B54708)] text-xs">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
        <span><strong><?php echo $stagelessCount; ?></strong> prospecto<?php echo $stagelessCount > 1 ? 's' : ''; ?> en Kanban sin fase asignada (no visible<?php echo $stagelessCount > 1 ? 's' : ''; ?> en el tablero).</span>
        <?php if ($canDeleteStageless): ?>
        <form hx-post="<?php echo s(gpc_url('gpc_kanban', ['action' => 'kanban_delete_stageless'])); ?>" hx-target="#main-content" hx-swap="innerHTML" class="ml-auto shrink-0"
              onsubmit="if(this.dataset.nxConfirmed){delete this.dataset.nxConfirmed;return true;} event.preventDefault(); var form=this; nxConfirm('¿Eliminar <?php echo $stagelessCount; ?> prospecto<?php echo $stagelessCount > 1 ? 's' : ''; ?> sin fase? No se puede deshacer.', { tone: 'danger' }).then(function(ok){ if(ok){form.dataset.nxConfirmed='1';form.requestSubmit();} });">
            <input type="hidden" name="delete_stageless" value="1">
            <button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            Eliminar <?php echo $stagelessCount; ?> sin fase
            </button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php $activeF = ($sectorFilter > 0 ? 1 : 0); ?>
    <section class="bg-surface rounded-lg border border-secondary/15 p-3" x-data="{ filtersOpen: false }">
        <form method="get" class="space-y-2"
              hx-get="<?php echo s(gpc_url('gpc_kanban')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
              hx-trigger="change">
            <input type="hidden" name="view" value="gpc_kanban">
            <div class="flex items-center gap-2">
                <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new'])); ?>"
                   hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new'])); ?>"
                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="<?= s(ui_button_classes('primary', 'sm')) ?>" data-motion-pop="1">
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                    Añadir prospecto
                </a>
                <a href="<?php echo s(gpc_url('gpc_prospects', ['mine' => '1'])); ?>"
                   hx-get="<?php echo s(gpc_url('gpc_prospects', ['mine' => '1'])); ?>"
                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="<?= s(ui_button_classes('secondary', 'sm')) ?>" data-motion-pop="1">
                    <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
                    Mis prospectos
                </a>
                <button type="button" @click="filtersOpen = !filtersOpen"
                        :aria-pressed="filtersOpen.toString()"
                        class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?> ml-auto">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                    Filtros
                    <?php if ($activeF > 0): ?>
                        <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-white text-tertiary text-[10px] font-bold"><?php echo $activeF; ?></span>
                    <?php endif; ?>
                </button>
            </div>
            <div x-show="filtersOpen" x-cloak x-collapse class="grid grid-cols-1 md:grid-cols-3 gap-2 pt-2 border-t border-secondary/10">
                <div>
                    <label for="gpc-kanban-sector" class="<?= s(ui_field_label_classes('sm')) ?>">Sector</label>
                    <select id="gpc-kanban-sector" name="sector" data-core-select data-core-select-search="false"
                            class="<?= s(ui_field_classes('select', 'sm')) ?> mt-0.5">
                        <option value="0">Todos los sectores</option>
                        <?php foreach ($sectors as $sec): ?>
                            <option value="<?php echo (int)$sec['id']; ?>" <?php echo $sectorFilter === (int)$sec['id'] ? 'selected' : ''; ?>><?php echo s((string)$sec['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </form>
    </section>

    <?php if (!$stages): ?>
        <div class="bg-surface rounded-lg border border-dashed border-secondary/30 p-8 text-center">
            <p class="text-[12px] text-secondary">Crea etapas en Configuración → Kanban para empezar a usar el tablero.</p>
        </div>
    <?php else: ?>
        <section x-data="{ viewMode: localStorage.getItem('gpc_kanban_view') || '<?php echo s($defaultView); ?>' }"
                 x-init="$watch('viewMode', v => localStorage.setItem('gpc_kanban_view', v))">
            <!-- Toggle Kanban / Lista -->
            <div class="flex items-center justify-end gap-1 mb-2">
                <button type="button" @click="viewMode = 'kanban'"
                        :aria-pressed="(viewMode === 'kanban').toString()"
                        class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?>">
                    <i data-lucide="columns-3" class="w-3.5 h-3.5"></i> Kanban
                </button>
                <button type="button" @click="viewMode = 'list'"
                        :aria-pressed="(viewMode === 'list').toString()"
                        class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?>">
                    <i data-lucide="list" class="w-3.5 h-3.5"></i> Lista
                </button>
            </div>

            <!-- Vista Kanban -->
            <div x-show="viewMode === 'kanban'" x-cloak class="overflow-x-auto pb-2">
            <div class="flex items-start gap-3 min-w-max">
                <?php foreach ($stages as $stage):
                    $pal = gpc_color_palette((string)$stage['color']);
                    $sid = (int)$stage['id'];
                    $stageCards = $byStage[$sid] ?? [];
                ?>
                    <div class="w-72 shrink-0 bg-neutral/50 rounded-lg border border-secondary/15 overflow-hidden">
                        <header class="px-3 py-2 flex items-center gap-2 min-w-0 <?php echo $pal['chip']; ?> border-b border-secondary/10">
                            <span class="w-2 h-2 rounded-full shrink-0 <?php echo $pal['bar']; ?>"></span>
                            <h4 class="text-[12px] font-bold tracking-tight truncate min-w-0" title="<?php echo s((string)$stage['name']); ?>"><?php echo s((string)$stage['name']); ?></h4>
                            <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?> ml-auto shrink-0"><?php echo count($stageCards); ?></span>
                        </header>
                        <div class="p-2 space-y-2 min-h-[160px]" data-auto-animate="1"
                             data-gpc-drop-stage="<?php echo (int)$sid; ?>">
                            <?php foreach ($stageCards as $c):
                                $isOverdue = !empty($c['next_action_date']) && $c['next_action_date'] < $today;
                                $isToday   = !empty($c['next_action_date']) && $c['next_action_date'] === $today;
                                $dateTone = $isOverdue ? 'danger' : ($isToday ? 'warning' : 'neutral');
                            ?>
                                <article data-ds-accent="<?php echo s($dateTone); ?>" class="bg-surface rounded-md border border-[var(--ds-accent-border,var(--ds-semantic-border-default,#E4E7EC))] <?php echo $isOverdue ? 'bg-[var(--ds-accent-surface,var(--ds-semantic-status-danger-surface,#FEF3F2))]' : ''; ?> p-2.5 shadow-xs cursor-grab space-y-1.5"
                                         draggable="true" data-gpc-drag-id="<?php echo (int)$c['id']; ?>">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <p class="text-[12px] font-semibold text-primary leading-tight truncate" title="<?php echo s((string)$c['name']); ?>"><?php echo s((string)$c['name']); ?></p>
                                            <?php if (!empty($c['company_name'])): ?>
                                                <p class="text-[10px] text-secondary leading-tight truncate" title="<?php echo s((string)$c['company_name']); ?>"><?php echo s((string)$c['company_name']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <?php $leadTone = gpc_lead_score_tone((string)$c['lead_score']); ?>
                                        <span data-ds-component="badge" data-ds-accent="<?php echo s($leadTone); ?>" data-ds-accent-role="badge"
                                              class="<?= s(ui_badge_classes($leadTone, 'soft', 'xs')) ?> shrink-0">
                                            <?php echo s(gpc_lead_score_label((string)$c['lead_score'])); ?>
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <?php if (!empty($c['sector_name'])): ?>
                                            <span class="inline-flex items-center gap-1 text-[10px] text-secondary min-w-0 max-w-full">
                                                <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color: <?php echo s((string)$c['sector_color']); ?>"></span>
                                                <span class="truncate" title="<?php echo s((string)$c['sector_name']); ?>"><?php echo s((string)$c['sector_name']); ?></span>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($c['next_action_date'])): ?>
                                            <span data-ds-accent="<?php echo s($dateTone); ?>" class="inline-flex items-center gap-1 text-[10px] <?php echo $dateTone === 'neutral' ? 'text-secondary' : 'text-[var(--ds-accent)] font-bold'; ?>">
                                                <i data-lucide="calendar-clock" class="w-3 h-3"></i>
                                                <?php echo s((string)$c['next_action_date']); ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($c['last_contact_at'])): ?>
                                            <?php echo gpc_last_contact_badge((string)($c['last_contact_method'] ?? ''), (string)$c['last_contact_at'], 'xs'); ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center gap-1 flex-wrap border-t border-secondary/10 pt-2">
                                        <?php
                                            $waMsgK = gpc_resolve_prospect_message((string)($c['default_message'] ?? ''), $c);
                                            $waUrlK = gpc_wa_url((string)($c['mobile_phone'] ?? ''), $prefix, $waMsgK);
                                        ?>
                                        <?php if ($waUrlK !== ''): ?>
                                            <a href="<?php echo s($waUrlK); ?>" target="_blank" rel="noopener"
                                               data-default-message="<?php echo s($waMsgK); ?>"
                                               onclick="return gpcQuickContact(<?php echo (int)$c['id']; ?>, 'whatsapp', { url: this.href, message: this.dataset.defaultMessage });"
                                               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"
                                               aria-label="WhatsApp" title="<?php echo $waMsgK !== '' ? 'WhatsApp con mensaje predeterminado' : 'WhatsApp'; ?>">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413"/></svg>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($c['email'])): ?>
                                            <a href="#" onclick="return gpcQuickContact(<?php echo (int)$c['id']; ?>, 'email');"
                                               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Email" title="Email">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($c['mobile_phone'])): ?>
                                            <a href="#" onclick="return gpcQuickContact(<?php echo (int)$c['id']; ?>, 'tel');"
                                               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Llamar" title="Llamar">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                            </a>
                                        <?php endif; ?>
                                        <div x-data="{ open:false, dropUp:false }" class="relative">
                                            <button type="button"
                                                    @click="if(!open){const r=$el.getBoundingClientRect();dropUp=(window.innerHeight-r.bottom)<180;}open=!open;"
                                                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Mover a otra sección" title="Mover a otra sección">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="17" cy="5" r="2.5"/><path d="M13 11.5a4 4 0 0 1 8 0"/><circle cx="7" cy="19" r="2.5"/><path d="M3 25.5a4 4 0 0 1 8 0" transform="translate(0 -3)"/><path d="M11 8a5 5 0 0 0-4 8"/><polyline points="6,13 7,16 10,15"/><path d="M13 16a5 5 0 0 0 4-8"/><polyline points="18,11 17,8 14,9"/></svg>
                                            </button>
                                            <div x-show="open" @click.outside="open=false" x-cloak
                                                 :style="dropUp ? 'bottom:calc(100% + 4px);right:0;' : 'top:calc(100% + 4px);right:0;'"
                                                 class="absolute w-44 bg-surface border border-secondary/15 rounded-md shadow-lg z-20 text-[12px] py-1">
                                                <?php foreach (['PROSPECTS' => 'Mover a Prospectos', 'FOLLOWUP' => 'Mover a Seguimiento', 'CLIENTS' => 'Convertir a Cliente', 'DISCARDED' => 'Descartar'] as $dest => $label): ?>
                                                    <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                                        <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                                        <input type="hidden" name="section" value="<?php echo s($dest); ?>">
                                                            <button type="submit" class="<?= s(ui_button_classes($dest === 'DISCARDED' ? 'danger' : 'ghost', 'sm')) ?> w-full justify-start"><?php echo s($label); ?></button>
                                                    </form>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $c['id']])); ?>"
                                           hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $c['id']])); ?>"
                                           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                           class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Ver ficha" title="Ver ficha">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                        </a>
                                        <?php echo gpc_timeline_button((int)$c['id'], 'xs'); ?>
                                        <button type="button"
                                                data-gpc-replied-btn="<?php echo (int)$c['id']; ?>" aria-pressed="false"
                                                onclick="gpcOpenRepliedPopup(<?php echo (int)$c['id']; ?>)"
                                                class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="¿Ha respondido?" title="¿Ha respondido?">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 17 4 12 9 7"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/></svg>
                                        </button>
                                        <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new', 'id' => $c['id']])); ?>"
                                           hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new', 'id' => $c['id']])); ?>"
                                           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                           class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Editar prospecto" title="Editar prospecto">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                                        </a>
                                        <button type="button"
                                                @click="window.dispatchEvent(new CustomEvent('gpc:open-template', { detail: { id: <?php echo (int)$c['id']; ?> } }))"
                                                class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Contactar con plantilla" title="Contactar con plantilla">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                                        </button>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                            <?php if (!$stageCards): ?>
                                <div class="text-center text-[10px] text-secondary italic border border-dashed border-secondary/20 rounded-md py-4 px-2">
                                    Arrastra prospectos aquí.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            </div>

            <!-- Vista Lista -->
            <div x-show="viewMode === 'list'" x-cloak class="space-y-2">
                <?php foreach ($stages as $stage):
                    $pal = gpc_color_palette((string)$stage['color']);
                    $stageCards = $byStage[(int)$stage['id']] ?? [];
                ?>
                    <article class="bg-surface rounded-lg border border-secondary/15 overflow-hidden" x-data="{ open: true }">
                        <header>
                            <button type="button" @click="open = !open" :aria-expanded="open.toString()"
                                    aria-controls="gpc-kanban-stage-<?php echo (int)$stage['id']; ?>-rows"
                                    class="<?= s(ui_button_classes('ghost', 'sm')) ?> w-full justify-start rounded-none border-0 px-3 <?php echo $pal['chip']; ?>">
                            <span class="w-2 h-2 rounded-full shrink-0 <?php echo $pal['bar']; ?>"></span>
                            <span class="text-[12px] font-bold"><?php echo s((string)$stage['name']); ?></span>
                            <span class="ml-auto text-[10px] label-mono opacity-70"><?php echo count($stageCards); ?> prospectos</span>
                            <i data-lucide="chevron-down" class="w-3.5 h-3.5 shrink-0"
                               :style="{ transform: open ? 'rotate(0deg)' : 'rotate(-90deg)', transition: 'transform .18s' }"></i>
                            </button>
                        </header>
                        <div id="gpc-kanban-stage-<?php echo (int)$stage['id']; ?>-rows" x-show="open" x-collapse class="border-t border-secondary/10">
                        <?php if (!$stageCards): ?>
                            <p class="px-3 py-3 text-[11px] text-secondary italic">Sin prospectos en esta etapa.</p>
                        <?php else: ?>
                            <table class="w-full text-[12px]">
                                <thead class="bg-neutral/40 text-[10px] label-mono text-secondary uppercase">
                                    <tr>
                                        <th class="text-left px-3 py-1.5">Prospecto</th>
                                        <th class="text-left px-3 py-1.5">Empresa</th>
                                        <th class="text-left px-3 py-1.5">Sector</th>
                                        <th class="text-left px-3 py-1.5">Lead</th>
                                        <th class="text-left px-3 py-1.5">Próx. acción</th>
                                        <th class="text-right px-3 py-1.5">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-secondary/10">
                                <?php foreach ($stageCards as $c):
                                    $isOverdue = !empty($c['next_action_date']) && $c['next_action_date'] < $today;
                                    $isToday   = !empty($c['next_action_date']) && $c['next_action_date'] === $today;
                                    $dateTone  = $isOverdue ? 'danger' : ($isToday ? 'warning' : 'success');
                                ?>
                                    <tr data-ds-accent="<?php echo s($dateTone); ?>" class="<?php echo $isOverdue ? 'bg-[var(--ds-accent-surface,var(--ds-semantic-status-danger-surface,#FEF3F2))]' : 'hover:bg-neutral/30'; ?>">
                                        <td class="px-3 py-2">
                                            <p class="font-semibold text-primary leading-tight"><?php echo s((string)$c['name']); ?></p>
                                            <?php if (!empty($c['email'])): ?>
                                                <p class="text-[10px] text-secondary leading-tight truncate"><?php echo s((string)$c['email']); ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 text-secondary"><?php echo s((string)($c['company_name'] ?? '')); ?></td>
                                        <td class="px-3 py-2">
                                            <?php if (!empty($c['sector_name'])): ?>
                                                <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?> inline-flex items-center gap-1">
                                                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: <?php echo s((string)$c['sector_color']); ?>"></span>
                                                    <?php echo s((string)$c['sector_name']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php $leadTone = gpc_lead_score_tone((string)$c['lead_score']); ?>
                                            <span data-ds-component="badge" data-ds-accent="<?php echo s($leadTone); ?>" data-ds-accent-role="badge"
                                                  class="<?= s(ui_badge_classes($leadTone, 'soft', 'xs')) ?>">
                                                <?php echo s(gpc_lead_score_label((string)$c['lead_score'])); ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php if (!empty($c['next_action_date'])): ?>
                                                <span data-ds-accent="<?php echo s($dateTone); ?>" class="text-[11px] <?php echo $dateTone === 'success' ? 'text-[var(--ds-semantic-status-success,#067647)]' : 'text-[var(--ds-accent)] font-bold'; ?>">
                                                    <?php echo s((string)$c['next_action_date']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-[10px] text-secondary">—</span>
                                            <?php endif; ?>
                                            <?php if (!empty($c['last_contact_at'])): ?>
                                                <div class="mt-1"><?php echo gpc_last_contact_badge((string)($c['last_contact_method'] ?? ''), (string)$c['last_contact_at'], 'xs'); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 text-right">
                                            <div class="inline-flex items-center gap-1 flex-wrap justify-end">
                                                <?php
                                                    $waMsgKL = gpc_resolve_prospect_message((string)($c['default_message'] ?? ''), $c);
                                                    $waUrlKL = gpc_wa_url((string)($c['mobile_phone'] ?? ''), $prefix, $waMsgKL);
                                                ?>
                                                <?php if ($waUrlKL !== ''): ?>
                                                    <a href="<?php echo s($waUrlKL); ?>" target="_blank" rel="noopener"
                                                       data-default-message="<?php echo s($waMsgKL); ?>"
                                                       onclick="return gpcQuickContact(<?php echo (int)$c['id']; ?>, 'whatsapp', { url: this.href, message: this.dataset.defaultMessage });"
                                                       class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="WhatsApp"
                                                       title="<?php echo $waMsgKL !== '' ? 'WhatsApp con mensaje predeterminado' : 'WhatsApp'; ?>">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413"/></svg>
                                                    </a>
                                                <?php endif; ?>
                                                <?php if (!empty($c['email'])): ?>
                                                    <a href="#" onclick="return gpcQuickContact(<?php echo (int)$c['id']; ?>, 'email');"
                                                       class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Email" title="Email">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                                                    </a>
                                                <?php endif; ?>
                                                <?php if (!empty($c['mobile_phone'])): ?>
                                                    <a href="#" onclick="return gpcQuickContact(<?php echo (int)$c['id']; ?>, 'tel');"
                                                       class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Llamar" title="Llamar">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                                    </a>
                                                <?php endif; ?>
                                                <div x-data="{ open:false, dropUp:false }" class="relative">
                                                    <button type="button"
                                                            @click="if(!open){const r=$el.getBoundingClientRect();dropUp=(window.innerHeight-r.bottom)<180;}open=!open;"
                                                            class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Mover a otra sección" title="Mover a otra sección">
                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="17" cy="5" r="2.5"/><path d="M13 11.5a4 4 0 0 1 8 0"/><circle cx="7" cy="19" r="2.5"/><path d="M3 25.5a4 4 0 0 1 8 0" transform="translate(0 -3)"/><path d="M11 8a5 5 0 0 0-4 8"/><polyline points="6,13 7,16 10,15"/><path d="M13 16a5 5 0 0 0 4-8"/><polyline points="18,11 17,8 14,9"/></svg>
                                                    </button>
                                                    <div x-show="open" @click.outside="open=false" x-cloak
                                                         :style="dropUp ? 'bottom:calc(100% + 4px);right:0;' : 'top:calc(100% + 4px);right:0;'"
                                                         class="absolute w-44 bg-surface border border-secondary/15 rounded-md shadow-lg z-20 text-[12px] py-1">
                                                        <?php foreach (['PROSPECTS' => 'Mover a Prospectos', 'FOLLOWUP' => 'Mover a Seguimiento', 'CLIENTS' => 'Convertir a Cliente', 'DISCARDED' => 'Descartar'] as $dest => $label): ?>
                                                            <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                                                <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                                                <input type="hidden" name="section" value="<?php echo s($dest); ?>">
                                                                <button type="submit" class="<?= s(ui_button_classes($dest === 'DISCARDED' ? 'danger' : 'ghost', 'sm')) ?> w-full justify-start"><?php echo s($label); ?></button>
                                                            </form>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                                <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $c['id']])); ?>"
                                                   hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $c['id']])); ?>"
                                                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                                   class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Ver ficha" title="Ver ficha">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                                </a>
                                                <?php echo gpc_timeline_button((int)$c['id'], 'xs'); ?>
                                                <button type="button"
                                                        data-gpc-replied-btn="<?php echo (int)$c['id']; ?>" aria-pressed="false"
                                                        onclick="gpcOpenRepliedPopup(<?php echo (int)$c['id']; ?>)"
                                                        class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="¿Ha respondido?" title="¿Ha respondido?">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 17 4 12 9 7"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/></svg>
                                                </button>
                                                <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new', 'id' => $c['id']])); ?>"
                                                   hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new', 'id' => $c['id']])); ?>"
                                                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                                   class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Editar prospecto" title="Editar prospecto">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                                                </a>
                                                <button type="button"
                                                        @click="window.dispatchEvent(new CustomEvent('gpc:open-template', { detail: { id: <?php echo (int)$c['id']; ?> } }))"
                                                        class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Contactar con plantilla" title="Contactar con plantilla">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <form data-gpc-kanban-move-form hx-post="<?php echo s(gpc_url('gpc_kanban', ['action' => 'kanban_move'])); ?>"
          hx-target="#main-content" hx-swap="innerHTML" hidden>
        <input type="hidden" name="id" value="">
        <input type="hidden" name="kanban_stage_id" value="">
    </form>
    <script data-fragment-script="gpc-kanban-dnd">
if (!window.nxConfirm) {
  var nxConfirmCancelClasses = <?php echo json_encode(ui_button_classes('secondary', 'sm')); ?>;
  var nxConfirmAcceptClasses = <?php echo json_encode(ui_button_classes('danger', 'sm')); ?>;
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-primary whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="' + nxConfirmCancelClasses + '"></button>'
        + '<button type="button" data-nx-ok class="' + (opts.tone === 'danger' ? nxConfirmAcceptClasses : nxConfirmCancelClasses) + '"></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      ov.querySelector('[data-nx-cancel]').textContent = opts.cancelLabel || 'Cancelar';
      ov.querySelector('[data-nx-ok]').textContent = opts.okLabel || 'Aceptar';
      var onKey = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); return; }
        if (e.key === 'Tab') {
          var b = ov.querySelectorAll('button'); var f = b[0], l = b[b.length - 1];
          if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
          else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
        }
      };
      var done = function (ok) {
        ov.remove(); document.removeEventListener('keydown', onKey, true);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(ok);
      };
      ov.querySelector('[data-nx-cancel]').addEventListener('click', function () { done(false); });
      ov.querySelector('[data-nx-ok]').addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      ov.querySelector('[data-nx-ok]').focus();
    });
  };
}

    (function(){
      const root = document.querySelector('[data-gpc-kanban-root]');
      if (!root || root.dataset.gpcDndInitialized === '1') return;
      root.dataset.gpcDndInitialized = '1';
      const moveForm = root.querySelector('[data-gpc-kanban-move-form]');
      if (!moveForm) return;
      let dragId = null;
      root.addEventListener('dragstart', e => {
        const el = e.target.closest('[data-gpc-drag-id]'); if (!el || !root.contains(el)) return;
        dragId = el.getAttribute('data-gpc-drag-id');
        if (e.dataTransfer) {
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', dragId);
        }
      });
      root.addEventListener('dragend', () => { dragId = null; });
      root.addEventListener('dragover', e => {
        if (!dragId) return; const zone = e.target.closest('[data-gpc-drop-stage]'); if (!zone || !root.contains(zone)) return;
        e.preventDefault();
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
      });
      root.addEventListener('drop', e => {
        if (!dragId) return; const zone = e.target.closest('[data-gpc-drop-stage]'); if (!zone || !root.contains(zone)) return;
        e.preventDefault();
        moveForm.elements.id.value = dragId;
        moveForm.elements.kanban_stage_id.value = zone.getAttribute('data-gpc-drop-stage');
        dragId = null;
        moveForm.requestSubmit();
      });
    })();
    </script>
</div>
<!-- Modal de respuesta: CorePines administra foco, Escape y lifecycle. -->
<div id="gpc-replied-popup" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="gpc-replied-title" tabindex="-1"
                 data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <h3 id="gpc-replied-title" class="core-pines-modal__title">¿Ha respondido el prospecto?</h3>
                    <p class="core-pines-modal__description">Registra el resultado del último contacto.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">&times;</button>
            </header>
            <div class="core-pines-modal__body space-y-4">
                <div id="gpc-replied-step1">
                    <p class="text-sm text-secondary mb-4">Selecciona si el prospecto ha respondido o no.</p>
                    <div class="flex gap-3">
                        <button id="gpc-replied-yes" type="button" onclick="gpcRepliedYes()" class="<?= s(ui_button_classes('primary', 'sm')) ?> flex-1">Sí, ha respondido</button>
                        <button type="button" onclick="gpcRepliedNo()" class="<?= s(ui_button_classes('danger', 'sm')) ?> flex-1">No ha respondido</button>
                    </div>
                    <div class="flex justify-end mt-3">
                        <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                    </div>
                </div>
                <div id="gpc-replied-step2" hidden>
                    <label for="gpc-replied-note" class="<?= s(ui_field_label_classes('sm')) ?>">¿Qué te ha respondido? <span class="text-secondary">(opcional)</span></label>
                    <textarea id="gpc-replied-note" rows="3" placeholder="Escribe lo que te respondió…"
                              class="<?= s(ui_field_classes('textarea', 'sm')) ?> resize-y"></textarea>
                    <p id="gpc-replied-err" role="alert" data-ds-accent="danger" class="text-xs text-[var(--ds-semantic-status-danger,#B42318)] min-h-4 mt-2" hidden></p>
                    <div class="core-pines-modal__footer px-0 pb-0">
                        <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                        <button type="button" id="gpc-replied-save-btn" onclick="gpcSubmitReplied()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
<script data-fragment-script="gestion-prospectos-clientes-kanban-1">
(function(){
    var URL_REPLY = <?php echo json_encode(gpc_url('gpc_prospects', ['action' => 'prospect_reply'])); ?>;
    var _rId = 0;

    function showRepliedToast(msg, ok) {
        if (!window.CorePines || typeof window.CorePines.toast !== 'function') return;
        window.CorePines.toast({ type: ok === false ? 'error' : 'success', message: String(msg) });
    }
    function gpcApplyReplyBtn(btn, state) {
        if (!btn || (state !== 'yes' && state !== 'no')) return;
        var label = state === 'yes' ? 'Respondió' : 'No respondió';
        btn.setAttribute('data-ds-accent', state === 'yes' ? 'success' : 'danger');
        btn.setAttribute('aria-pressed', 'true');
        btn.setAttribute('aria-label', label);
        btn.title = label;
    }
    function gpcSetReplyState(id, state) {
        try { localStorage.setItem('gpcReplied_' + id, state); } catch(e){}
        document.querySelectorAll('[data-gpc-replied-btn="' + id + '"]').forEach(function(b){ gpcApplyReplyBtn(b, state); });
    }
    function gpcApplyStoredReplyStates() {
        try {
            document.querySelectorAll('[data-gpc-replied-btn]').forEach(function(btn) {
                var id = btn.getAttribute('data-gpc-replied-btn');
                var state = localStorage.getItem('gpcReplied_' + id);
                if (state) gpcApplyReplyBtn(btn, state);
            });
        } catch(e) {}
    }
    window.gpcOpenRepliedPopup = function(id) {
        _rId = id;
        var s1 = document.getElementById('gpc-replied-step1');
        var s2 = document.getElementById('gpc-replied-step2');
        var note = document.getElementById('gpc-replied-note');
        var err  = document.getElementById('gpc-replied-err');
        var pop  = document.getElementById('gpc-replied-popup');
        if (s1) s1.hidden = false;
        if (s2) s2.hidden = true;
        if (note) note.value = '';
        if (err) { err.textContent = ''; err.hidden = true; }
        if (pop && window.CorePines) window.CorePines.openModal(pop, { initialFocus: '#gpc-replied-yes' });
    };
    window.gpcCloseRepliedPopup = function() {
        var p = document.getElementById('gpc-replied-popup');
        if (p && window.CorePines) window.CorePines.closeModal(p);
    };
    window.gpcRepliedYes = function() {
        var s1 = document.getElementById('gpc-replied-step1');
        var s2 = document.getElementById('gpc-replied-step2');
        if (s1) s1.hidden = true;
        if (s2) s2.hidden = false;
        setTimeout(function(){ var n = document.getElementById('gpc-replied-note'); if (n) n.focus(); }, 40);
    };
    window.gpcRepliedNo = function() {
        gpcCloseRepliedPopup();
        var fd = new FormData();
        fd.append('id', _rId);
        fd.append('note', 'No ha respondido');
        var savedId = _rId;
        fetch(URL_REPLY, { method: 'POST', body: fd })
            .then(function(r){ return r.text(); })
            .then(function(raw) {
                try {
                    var data = JSON.parse(raw);
                    if (data && data.ok) gpcSetReplyState(savedId, 'no');
                    showRepliedToast(data && data.ok ? 'Sin respuesta registrada.' : (data.error || 'Error'), data && data.ok);
                } catch(e) {
                    gpcSetReplyState(savedId, 'no');
                    showRepliedToast('Sin respuesta registrada.', true);
                }
            })
            .catch(function(){ showRepliedToast('Error de conexión.', false); });
    };
    window.gpcSubmitReplied = function() {
        var noteEl = document.getElementById('gpc-replied-note');
        var btn    = document.getElementById('gpc-replied-save-btn');
        var note   = noteEl ? noteEl.value.trim() : '';
        if (btn) { btn.textContent = 'Guardando…'; btn.disabled = true; }
        var fd = new FormData();
        fd.append('id', _rId);
        fd.append('note', note || 'Ha respondido');
        var savedId = _rId;
        fetch(URL_REPLY, { method: 'POST', body: fd })
            .then(function(r){ return r.text(); })
            .then(function(raw) {
                try {
                    var data = JSON.parse(raw);
                    if (btn) { btn.textContent = 'Guardar'; btn.disabled = false; }
                    if (data && data.ok) {
                        gpcSetReplyState(savedId, 'yes');
                        gpcCloseRepliedPopup();
                        showRepliedToast(data.message || 'Respuesta registrada.');
                    } else {
                        var errEl = document.getElementById('gpc-replied-err');
                        if (errEl) { errEl.textContent = (data && data.error) ? data.error : 'Error al guardar.'; errEl.hidden = false; }
                    }
                } catch(e) {
                    if (btn) { btn.textContent = 'Guardar'; btn.disabled = false; }
                    gpcSetReplyState(savedId, 'yes');
                    gpcCloseRepliedPopup();
                    showRepliedToast('Respuesta registrada.');
                }
            })
            .catch(function(e) {
                if (btn) { btn.textContent = 'Guardar'; btn.disabled = false; }
                var errEl = document.getElementById('gpc-replied-err');
                if (errEl) { errEl.textContent = 'Error de conexión. Intenta de nuevo.'; errEl.hidden = false; }
            });
    };
    gpcApplyStoredReplyStates();
})();
</script>
<?php echo gpc_render_timeline_drawer(); ?>
<?php echo gpc_render_template_modal($pdo); ?>
<?php echo gpc_enter_to_next_script(); ?>
<?php echo gpc_quick_contact_script(); ?>
