<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';
gpc_guard_view($pdo, 'gpc_followup');
$canEditProspects = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_prospects.editar', $current_group_id ?? null);

$flash        = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$stages       = gpc_followup_stages($pdo);
$kanbanStages = gpc_kanban_stages($pdo, null);
$today        = date('Y-m-d');

$rows = [];
try {
    $rows = $pdo->query("SELECT p.id, p.name, p.company_name, p.email, p.mobile_phone, p.lead_score, p.next_action_date,
                                p.followup_stage_id, p.notes, p.sector_id, p.default_message,
                                s.name AS sector_name, s.color AS sector_color,
                                fs.name AS stage_name, fs.color AS stage_color
                         FROM mod_gpc_prospects p
                         LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
                         LEFT JOIN mod_gpc_followup_stages fs ON fs.id = p.followup_stage_id
                         WHERE p.section = 'FOLLOWUP'
                         ORDER BY COALESCE(p.next_action_date,'9999-12-31') ASC, p.id DESC")
        ->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$byStage = [];
foreach ($rows as $r) {
    $sid = (int)($r['followup_stage_id'] ?? 0);
    $byStage[$sid][] = $r;
}

?>
<div data-module-root="gestion_prospectos_clientes" data-gpc-followup-root class="space-y-5">
    <?php echo gpc_render_module_header('gpc_followup', 'Archivados', 'Prospectos archivados, segmentados para campañas y promociones.', $flash); ?>

    <section class="bg-surface rounded-lg border border-secondary/15 p-3 flex flex-wrap items-center gap-2">
        <p class="text-[12px] text-secondary">
            <span class="font-bold text-primary"><?php echo count($rows); ?></span> prospectos en seguimiento ·
            <span class="<?php echo s(ui_badge_classes('danger', 'soft', 'xs')); ?>"><?php echo count(array_filter($rows, fn($r) => !empty($r['next_action_date']) && $r['next_action_date'] < $today)); ?> vencidos</span>
        </p>
        <div class="ml-auto inline-flex items-center gap-2">
            <a href="<?php echo s(gpc_url('gpc_config', ['tab' => 'followup_stages'])); ?>"
               hx-get="<?php echo s(gpc_url('gpc_config', ['tab' => 'followup_stages'])); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">
                <i data-lucide="settings-2" class="w-3.5 h-3.5"></i>
                Configurar etapas
            </a>
            <a href="<?php echo s(gpc_url('gpc_campaigns')); ?>"
               hx-get="<?php echo s(gpc_url('gpc_campaigns')); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">
                <i data-lucide="megaphone" class="w-3.5 h-3.5"></i>
                Gestionar campañas
            </a>
        </div>
    </section>

    <?php if (!$stages): ?>
        <div class="bg-surface rounded-lg border border-dashed border-secondary/30 p-8 text-center">
            <p class="text-[12px] text-secondary">No hay etapas de seguimiento. Crea las primeras desde Configuración.</p>
        </div>
    <?php else: ?>
        <section x-data="{ viewMode: localStorage.getItem('gpc_followup_view') || 'kanban' }"
                 x-init="$watch('viewMode', v => localStorage.setItem('gpc_followup_view', v))">
            <!-- Toggle Kanban / Lista -->
            <div class="flex items-center justify-end gap-1 mb-2">
                <button type="button" @click="viewMode = 'kanban'"
                        :aria-pressed="(viewMode === 'kanban').toString()"
                        class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> <?php echo s(ui_selectable_classes('toggle')); ?>">
                    <i data-lucide="columns-3" class="w-3.5 h-3.5"></i> Kanban
                </button>
                <button type="button" @click="viewMode = 'list'"
                        :aria-pressed="(viewMode === 'list').toString()"
                        class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> <?php echo s(ui_selectable_classes('toggle')); ?>">
                    <i data-lucide="list" class="w-3.5 h-3.5"></i> Lista
                </button>
            </div>

            <!-- Vista Kanban -->
            <div x-show="viewMode === 'kanban'" x-cloak class="overflow-x-auto pb-2">
                <div class="flex items-start gap-3 min-w-max">
                    <?php foreach ($stages as $stage):
                        $pal = gpc_color_palette((string)$stage['color']);
                        $sid = (int)$stage['id'];
                        $stageRows = $byStage[$sid] ?? [];
                    ?>
                        <div class="w-72 shrink-0 bg-neutral/50 rounded-lg border border-secondary/15 overflow-hidden">
                            <header class="px-3 py-2 flex items-center gap-2 min-w-0 <?php echo $pal['chip']; ?> border-b border-secondary/10">
                                <span class="w-2 h-2 rounded-full shrink-0 <?php echo $pal['bar']; ?>"></span>
                                <h4 class="text-[12px] font-bold tracking-tight truncate min-w-0" title="<?php echo s((string)$stage['name']); ?>"><?php echo s((string)$stage['name']); ?></h4>
                                <span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'xs')); ?> ml-auto shrink-0"><?php echo count($stageRows); ?></span>
                            </header>
                            <div class="p-2 space-y-2 min-h-[160px]" data-auto-animate="1"
                                 data-gpc-followup-drop-stage="<?php echo (int)$sid; ?>">
                                <?php foreach ($stageRows as $r):
                                            $isOverdue = !empty($r['next_action_date']) && $r['next_action_date'] < $today;
                                            $dateTone = $isOverdue ? 'danger' : 'success';
                                            $leadTone = gpc_lead_score_tone((string)$r['lead_score']);
                                    ?>
                                    <article data-ds-accent="<?php echo s($dateTone); ?>" class="bg-surface rounded-md border border-[var(--ds-accent-border,var(--ds-semantic-border-default,#E4E7EC))] <?php echo $isOverdue ? 'bg-[var(--ds-accent-surface,var(--ds-semantic-status-danger-surface,#FEF3F2))]' : ''; ?> p-2.5 shadow-xs cursor-grab space-y-1.5"
                                             draggable="true" data-gpc-followup-drag-id="<?php echo (int)$r['id']; ?>">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-[12px] font-semibold text-primary leading-tight truncate" title="<?php echo s((string)$r['name']); ?>"><?php echo s((string)$r['name']); ?></p>
                                                <?php if (!empty($r['company_name'])): ?>
                                                    <p class="text-[10px] text-secondary leading-tight truncate" title="<?php echo s((string)$r['company_name']); ?>"><?php echo s((string)$r['company_name']); ?></p>
                                                <?php endif; ?>
                                            </div>
                                            <span data-ds-component="badge" data-ds-accent="<?php echo s($leadTone); ?>" data-ds-accent-role="badge"
                                                  class="<?php echo s(ui_badge_classes($leadTone, 'soft', 'xs')); ?> shrink-0">
                                                <?php echo s(gpc_lead_score_label((string)$r['lead_score'])); ?>
                                            </span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <?php if (!empty($r['sector_name'])): ?>
                                                <span class="inline-flex items-center gap-1 text-[10px] text-secondary min-w-0 max-w-full">
                                                    <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color: <?php echo s((string)$r['sector_color']); ?>"></span>
                                                    <span class="truncate" title="<?php echo s((string)$r['sector_name']); ?>"><?php echo s((string)$r['sector_name']); ?></span>
                                                </span>
                                            <?php endif; ?>
                                            <?php if (!empty($r['next_action_date'])): ?>
                                                <span data-ds-accent="<?php echo s($dateTone); ?>" data-ds-accent-role="text" class="inline-flex items-center gap-1 text-[10px] font-semibold text-[var(--ds-accent-text,var(--ds-semantic-text-default,#344054))]">
                                                    <i data-lucide="calendar-clock" class="w-3 h-3"></i>
                                                    <?php echo s((string)$r['next_action_date']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex items-center gap-1 flex-wrap border-t border-secondary/10 pt-2">
                                            <?php
                                                $waMsgR = gpc_resolve_prospect_message((string)($r['default_message'] ?? ''), $r);
                                                $waUrlR = gpc_wa_url((string)($r['mobile_phone'] ?? ''), '+34', $waMsgR);
                                            ?>
                                            <?php if ($waUrlR !== ''): ?>
                                                <a target="_blank" rel="noopener noreferrer" href="<?php echo s($waUrlR); ?>"
                                                   data-ds-accent="success" data-ds-accent-role="icon"
                                                   class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?>"
                                                   aria-label="WhatsApp" title="<?php echo $waMsgR !== '' ? 'WhatsApp con mensaje predeterminado' : 'WhatsApp'; ?>">
                                                    <i data-lucide="message-circle" class="w-3 h-3"></i>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!empty($r['email'])): ?>
                                                <a href="mailto:<?php echo s((string)$r['email']); ?>"
                                                   data-ds-accent="info" data-ds-accent-role="icon" class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?>" aria-label="Email" title="Email">
                                                    <i data-lucide="mail" class="w-3 h-3"></i>
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($canEditProspects): ?>
                                            <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML" class="ml-auto inline">
                                                <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                                <input type="hidden" name="section" value="CLIENTS">
                                                <button type="submit" aria-label="Convertir en cliente" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Convertir en cliente">
                                                    <i data-lucide="user-check" class="w-3 h-3"></i>
                                                </button>
                                            </form>
                                            <div x-data="{ subOpen: false }" class="relative inline-block">
                                                <button type="button" @click.stop="subOpen=!subOpen" aria-label="Reactivar en kanban (elige fase)" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Reactivar en kanban (elige fase)">
                                                    <i data-lucide="rotate-cw" class="w-3 h-3"></i>
                                                </button>
                                                <div x-show="subOpen" @click.outside="subOpen=false" x-cloak class="absolute left-full top-0 ml-1 w-40 bg-surface border border-secondary/15 rounded-md shadow-lg z-50 py-1 text-[12px]">
                                                    <?php if ($kanbanStages): foreach ($kanbanStages as $ks): ?>
                                                    <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                                        <input type="hidden" name="section" value="KANBAN">
                                                        <input type="hidden" name="kanban_stage_id" value="<?php echo (int)$ks['id']; ?>">
                                                        <button type="submit" class="block w-full text-left px-3 py-1.5 hover:bg-neutral/30 text-secondary"><?php echo s((string)$ks['name']); ?></button>
                                                    </form>
                                                    <?php endforeach; else: ?>
                                                    <p class="px-3 py-1.5 text-secondary text-[11px]">Sin fases configuradas</p>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                            <?php echo gpc_timeline_button((int)$r['id'], 'xs'); ?>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                                <?php if (!$stageRows): ?>
                                    <p class="text-[10px] text-secondary px-1 py-2 italic">Arrastra prospectos aquí.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Vista Lista -->
            <div x-show="viewMode === 'list'" x-cloak class="space-y-3">
                <?php foreach ($stages as $stage):
                    $pal = gpc_color_palette((string)$stage['color']);
                    $stageRows = $byStage[(int)$stage['id']] ?? [];
                ?>
                    <article class="bg-surface rounded-lg border border-secondary/15 overflow-hidden">
                        <header class="px-3 py-2 <?php echo $pal['chip']; ?> border-b border-secondary/10 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full <?php echo $pal['bar']; ?>"></span>
                            <h4 class="text-[12px] font-bold"><?php echo s((string)$stage['name']); ?></h4>
                            <span class="ml-auto text-[10px] label-mono opacity-70"><?php echo count($stageRows); ?> prospectos</span>
                        </header>
                        <?php if (!$stageRows): ?>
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
                                <?php foreach ($stageRows as $r):
                                            $isOverdue = !empty($r['next_action_date']) && $r['next_action_date'] < $today;
                                            $dateTone = $isOverdue ? 'danger' : 'success';
                                            $leadTone = gpc_lead_score_tone((string)$r['lead_score']);
                                    ?>
                                    <tr data-ds-accent="<?php echo s($dateTone); ?>" class="<?php echo $isOverdue ? 'bg-[var(--ds-accent-surface,var(--ds-semantic-status-danger-surface,#FEF3F2))]' : 'hover:bg-neutral/30'; ?>">
                                        <td class="px-3 py-2">
                                            <p class="font-semibold text-primary leading-tight"><?php echo s((string)$r['name']); ?></p>
                                            <?php if (!empty($r['email'])): ?>
                                                <p class="text-[10px] text-secondary leading-tight truncate"><?php echo s((string)$r['email']); ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 text-secondary"><?php echo s((string)($r['company_name'] ?? '')); ?></td>
                                        <td class="px-3 py-2">
                                            <?php if (!empty($r['sector_name'])): ?>
                                                <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('neutral', 'soft', 'xs')); ?>">
                                                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: <?php echo s((string)$r['sector_color']); ?>"></span>
                                                    <?php echo s((string)$r['sector_name']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2">
                                            <span data-ds-component="badge" data-ds-accent="<?php echo s($leadTone); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($leadTone, 'soft', 'xs')); ?>">
                                                <?php echo s(gpc_lead_score_label((string)$r['lead_score'])); ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php if (!empty($r['next_action_date'])): ?>
                                                <span data-ds-accent="<?php echo s($dateTone); ?>" data-ds-accent-role="text" class="text-[11px] font-semibold text-[var(--ds-accent-text,var(--ds-semantic-text-default,#344054))]">
                                                    <?php echo s((string)$r['next_action_date']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-[10px] text-secondary">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 text-right">
                                            <div class="inline-flex items-center gap-1">
                                                <?php if ($canEditProspects): ?>
                                                <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline">
                                                    <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                                    <input type="hidden" name="section" value="CLIENTS">
                                                    <button type="submit" aria-label="Convertir en cliente" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Convertir en cliente">
                                                        <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
                                                    </button>
                                                </form>
                                                <div x-data="{ subOpen: false }" class="relative inline-block">
                                                    <button type="button" @click.stop="subOpen=!subOpen" aria-label="Reactivar en kanban (elige fase)" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Reactivar en kanban (elige fase)">
                                                        <i data-lucide="rotate-cw" class="w-3.5 h-3.5"></i>
                                                    </button>
                                                    <div x-show="subOpen" @click.outside="subOpen=false" x-cloak class="absolute left-full top-0 ml-1 w-40 bg-surface border border-secondary/15 rounded-md shadow-lg z-50 py-1 text-[12px]">
                                                        <?php if ($kanbanStages): foreach ($kanbanStages as $ks): ?>
                                                        <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                                            <input type="hidden" name="section" value="KANBAN">
                                                            <input type="hidden" name="kanban_stage_id" value="<?php echo (int)$ks['id']; ?>">
                                                            <button type="submit" class="block w-full text-left px-3 py-1.5 hover:bg-neutral/30 text-secondary"><?php echo s((string)$ks['name']); ?></button>
                                                        </form>
                                                        <?php endforeach; else: ?>
                                                        <p class="px-3 py-1.5 text-secondary text-[11px]">Sin fases configuradas</p>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                                <?php echo gpc_timeline_button((int)$r['id']); ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <form data-gpc-followup-move-form hx-post="<?php echo s(gpc_url('gpc_followup', ['action' => 'followup_move'])); ?>"
              hx-target="#main-content" hx-swap="innerHTML" hidden>
            <input type="hidden" name="id" value="">
            <input type="hidden" name="followup_stage_id" value="">
        </form>
        <script data-fragment-script="gpc-followup-dnd">
        (function(){
          const root = document.querySelector('[data-gpc-followup-root]');
          if (!root || root.dataset.gpcDndInitialized === '1') return;
          root.dataset.gpcDndInitialized = '1';
          const moveForm = root.querySelector('[data-gpc-followup-move-form]');
          if (!moveForm) return;
          let dragId = null;
          root.addEventListener('dragstart', e => {
            const el = e.target.closest('[data-gpc-followup-drag-id]'); if (!el || !root.contains(el)) return;
            dragId = el.getAttribute('data-gpc-followup-drag-id');
            if (e.dataTransfer) {
              e.dataTransfer.effectAllowed = 'move';
              e.dataTransfer.setData('text/plain', dragId);
            }
          });
          root.addEventListener('dragend', () => { dragId = null; });
          root.addEventListener('dragover', e => {
            if (!dragId) return; const zone = e.target.closest('[data-gpc-followup-drop-stage]'); if (!zone || !root.contains(zone)) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
          });
          root.addEventListener('drop', e => {
            if (!dragId) return; const zone = e.target.closest('[data-gpc-followup-drop-stage]'); if (!zone || !root.contains(zone)) return;
            e.preventDefault();
            moveForm.elements.id.value = dragId;
            moveForm.elements.followup_stage_id.value = zone.getAttribute('data-gpc-followup-drop-stage');
            dragId = null;
            moveForm.requestSubmit();
          });
        })();
        </script>
    <?php endif; ?>

</div>
<?php echo gpc_render_timeline_drawer(); ?>
<?php echo gpc_enter_to_next_script(); ?>
