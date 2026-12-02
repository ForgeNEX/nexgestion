<?php
/**
 * Partial · ficha detallada del prospecto (mode=detail&id=N).
 * Carga el prospecto, sus tags, etapa actual, timeline reciente y botones de
 * contacto rápido. Incluida desde views/prospects.php.
 *
 * @var PDO $pdo
 */
$detailId = (int)($_GET['id'] ?? 0);
$p = null; $tagRows = []; $kanbanStage = null; $followupStage = null; $events = []; $histCount = 0;
try {
    $st = $pdo->prepare("SELECT p.*, s.name AS sector_name, s.color AS sector_color,
                                ss.name AS subsector_name, ss.color AS subsector_color,
                                ks.name AS kanban_stage_name, ks.color AS kanban_stage_color,
                                fs.name AS followup_stage_name, fs.color AS followup_stage_color
                         FROM mod_gpc_prospects p
                         LEFT JOIN mod_gpc_sectors s  ON s.id  = p.sector_id
                         LEFT JOIN mod_gpc_sectors ss ON ss.id = p.subsector_id
                         LEFT JOIN mod_gpc_kanban_stages   ks ON ks.id = p.kanban_stage_id
                         LEFT JOIN mod_gpc_followup_stages fs ON fs.id = p.followup_stage_id
                         WHERE p.id = ? LIMIT 1");
    $st->execute([$detailId]);
    $p = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($p) {
        $tagRows = gpc_tags_for_prospect($pdo, $detailId);
        $events = $pdo->prepare("SELECT id, event_type, message, meta, created_at FROM mod_gpc_history WHERE prospect_id = ? ORDER BY id DESC LIMIT 30");
        $events->execute([$detailId]);
        $events = $events->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $histCount = (int)$pdo->prepare("SELECT COUNT(*) FROM mod_gpc_history WHERE prospect_id = ?")->execute([$detailId]) ? (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_history WHERE prospect_id = $detailId")->fetchColumn() : 0;
    }
} catch (Throwable $e) {}

if (!$p) {
    echo '<div role="alert" data-ds-tone="danger" class="rounded-md p-3 text-[12px]">Prospecto no encontrado.</div>';
    return;
}
$contacts = gpc_prospect_contacts($pdo, (int)$p['id']);
$editContactId = (int)($_GET['edit_contact_id'] ?? 0);
$editingContact = null;
if ($editContactId > 0) {
    foreach ($contacts as $c) {
        if ((int)$c['id'] === $editContactId) { $editingContact = $c; break; }
    }
}
$prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
$eventStyles = [
    'created'         => ['icon' => 'plus-circle',    'tone' => 'success', 'label' => 'Creado'],
    'imported'        => ['icon' => 'upload-cloud',   'tone' => 'info',    'label' => 'Importado'],
    'updated'         => ['icon' => 'pencil',         'tone' => 'neutral', 'label' => 'Editado'],
    'section_changed' => ['icon' => 'move-right',     'tone' => 'info',    'label' => 'Cambio sección'],
    'stage_changed'   => ['icon' => 'columns-3',      'tone' => 'special', 'label' => 'Cambio etapa'],
    'note'            => ['icon' => 'sticky-note',    'tone' => 'warning', 'label' => 'Nota'],
    'date_set'        => ['icon' => 'calendar-clock', 'tone' => 'info',    'label' => 'Fecha'],
    'contacted'       => ['icon' => 'message-circle', 'tone' => 'success', 'label' => 'Contactado'],
    'converted'       => ['icon' => 'user-check',     'tone' => 'success', 'label' => 'Convertido'],
    'rule_triggered'  => ['icon' => 'workflow',       'tone' => 'special', 'label' => 'Regla'],
];
$today = date('Y-m-d');
$nextDate = (string)($p['next_action_date'] ?? '');
$dateState = '';
$dateTone = 'neutral';
if ($nextDate) {
    if ($nextDate < $today) {
        $dateState = 'overdue';
        $dateTone = 'danger';
    } elseif ($nextDate === $today) {
        $dateState = 'today';
        $dateTone = 'warning';
    } else {
        $dateState = 'upcoming';
        $dateTone = 'info';
    }
}
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <!-- ── Columna izquierda · Ficha ───────────────────────────────────── -->
    <section class="lg:col-span-2 space-y-4">
        <article class="bg-surface rounded-lg border border-secondary/15 p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Prospecto #<?php echo (int)$p['id']; ?></p>
                    <h2 class="text-2xl font-display font-bold text-primary mt-0.5"><?php echo s((string)$p['name']); ?></h2>
                    <?php if (!empty($p['company_name'])): ?>
                        <p class="text-[13px] text-secondary"><?php echo s((string)$p['company_name']); ?></p>
                    <?php endif; ?>
                </div>
                <div class="flex flex-col items-end gap-1 shrink-0">
                    <span class="<?= htmlspecialchars(ui_badge_classes(match (strtolower((string)$p['lead_score'])) { 'hot' => 'danger', 'warm' => 'warning', default => 'neutral' }, 'soft', 'xs'), ENT_QUOTES) ?>">
                        <?php echo s(gpc_lead_score_label((string)$p['lead_score'])); ?>
                    </span>
                    <?php $sectionTones = ['PROSPECTS' => 'neutral', 'KANBAN' => 'info', 'FOLLOWUP' => 'warning', 'CLIENTS' => 'success', 'DISCARDED' => 'danger']; ?>
                    <span class="<?= htmlspecialchars(ui_badge_classes($sectionTones[(string)($p['section'] ?? '')] ?? 'neutral', 'soft', 'xs'), ENT_QUOTES) ?>">
                        <?php echo s((string)($p['section'] ?? '')); ?>
                    </span>
                </div>
            </div>

            <!-- Datos de contacto -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-4 text-[12px]">
                <?php if (!empty($p['mobile_phone'])): ?>
                    <div class="flex items-center gap-2">
                        <i data-lucide="smartphone" class="w-3.5 h-3.5 text-secondary"></i>
                        <span class="text-primary"><?php echo s((string)$p['mobile_phone']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($p['landline_phone'])): ?>
                    <div class="flex items-center gap-2">
                        <i data-lucide="phone" class="w-3.5 h-3.5 text-secondary"></i>
                        <span class="text-primary"><?php echo s((string)$p['landline_phone']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($p['email'])): ?>
                    <div class="flex items-center gap-2">
                        <i data-lucide="mail" class="w-3.5 h-3.5 text-secondary"></i>
                        <span class="text-primary"><?php echo s((string)$p['email']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($p['website'])): ?>
                    <div class="flex items-center gap-2">
                        <i data-lucide="globe" class="w-3.5 h-3.5 text-secondary"></i>
                        <a href="<?php echo s((string)$p['website']); ?>" target="_blank" class="text-tertiary hover:underline truncate"><?php echo s((string)$p['website']); ?></a>
                    </div>
                <?php endif; ?>
                <?php if (!empty($p['address']) || !empty($p['province'])): ?>
                    <div class="flex items-center gap-2 md:col-span-2">
                        <i data-lucide="map-pin" class="w-3.5 h-3.5 text-secondary"></i>
                        <span class="text-primary"><?php echo s((string)($p['address'] ?: $p['province'])); ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Sector / Subsector / Tags -->
            <div class="mt-4 pt-3 border-t border-secondary/10 flex flex-wrap items-center gap-1.5">
                <?php if (!empty($p['sector_name'])): ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] border <?= htmlspecialchars(ui_badge_skin_classes('neutral', 'soft'), ENT_QUOTES) ?>">
                        <span class="w-1.5 h-1.5 rounded-full" style="background-color: <?php echo s((string)$p['sector_color']); ?>"></span>
                        <?php echo s((string)$p['sector_name']); ?>
                        <?php if (!empty($p['subsector_name'])): ?>
                            <span class="text-secondary">›</span> <?php echo s((string)$p['subsector_name']); ?>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
                <?php foreach ($tagRows as $t): ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] border <?= htmlspecialchars(ui_badge_skin_classes('neutral', 'soft'), ENT_QUOTES) ?>" style="border-color: <?php echo s((string)$t['color']); ?>40">
                        <span class="w-1.5 h-1.5 rounded-full" style="background-color: <?php echo s((string)$t['color']); ?>"></span>
                        <?php echo s((string)$t['name']); ?>
                    </span>
                <?php endforeach; ?>
                <?php if (!empty($p['last_contact_at'])): ?>
                    <span class="ml-auto"><?php echo gpc_last_contact_badge((string)($p['last_contact_method'] ?? ''), (string)$p['last_contact_at'], 'sm'); ?></span>
                <?php endif; ?>
                <?php if (!empty($p['kanban_stage_name'])): ?>
                    <span class="<?php echo !empty($p['last_contact_at']) ? '' : 'ml-auto'; ?> inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] <?php echo ui_badge_skin_classes((string)$p['kanban_stage_color'], 'soft'); ?>">
                        <i data-lucide="columns-3" class="w-3 h-3"></i> <?php echo s((string)$p['kanban_stage_name']); ?>
                    </span>
                <?php elseif (!empty($p['followup_stage_name'])): ?>
                    <span class="<?php echo !empty($p['last_contact_at']) ? '' : 'ml-auto'; ?> inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] <?php echo ui_badge_skin_classes((string)$p['followup_stage_color'], 'soft'); ?>">
                        <i data-lucide="history" class="w-3 h-3"></i> <?php echo s((string)$p['followup_stage_name']); ?>
                    </span>
                <?php endif; ?>
            </div>

            <!-- Acciones rápidas de contacto -->
            <div class="mt-4 pt-3 border-t border-secondary/10 flex flex-wrap items-center gap-2">
                <?php
                    $detailWaMsg = gpc_resolve_prospect_message((string)($p['default_message'] ?? ''), $p);
                    $waUrlP = gpc_wa_url((string)($p['mobile_phone'] ?? ''), $prefix, $detailWaMsg);
                ?>
                <?php if ($waUrlP !== ''): ?>
                    <a href="<?php echo s($waUrlP); ?>" target="_blank" rel="noopener"
                       data-default-message="<?php echo s($detailWaMsg); ?>"
                       onclick="return gpcQuickContact(<?php echo (int)$p['id']; ?>, 'whatsapp', { url: this.href, message: this.dataset.defaultMessage });"
                       class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"
                       title="<?php echo $detailWaMsg !== '' ? 'Enviar WhatsApp con mensaje predeterminado' : 'Enviar WhatsApp'; ?>">
                        <i data-lucide="message-circle" class="w-3.5 h-3.5"></i> WhatsApp
                    </a>
                <?php endif; ?>
                <?php if (!empty($p['email'])): ?>
                    <a href="#" onclick="return gpcQuickContact(<?php echo (int)$p['id']; ?>, 'email');"
                       class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                        <i data-lucide="mail" class="w-3.5 h-3.5"></i> Email
                    </a>
                <?php endif; ?>
                <?php if (!empty($p['landline_phone']) || !empty($p['mobile_phone'])): ?>
                    <a href="#" onclick="return gpcQuickContact(<?php echo (int)$p['id']; ?>, 'tel');"
                       class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                        <i data-lucide="phone" class="w-3.5 h-3.5"></i> Llamar
                    </a>
                <?php endif; ?>
                <button type="button"
                        @click="window.dispatchEvent(new CustomEvent('gpc:open-template', { detail: { id: <?php echo (int)$p['id']; ?> } }))"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                    <i data-lucide="send" class="w-3.5 h-3.5"></i> Plantilla
                </button>
                <?php $crmProv = (string)gpc_get_setting($pdo, 'crm_export_provider', 'none'); ?>
                <?php if ($crmProv !== 'none' && $crmProv !== ''): ?>
                    <form class="ml-auto inline" hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'crm_export'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                        <input type="hidden" name="prospect_id" value="<?php echo (int)$p['id']; ?>">
                        <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"
                                title="Exportar a <?php echo s(gpc_crm_providers_catalog()[$crmProv] ?? $crmProv); ?>">
                            <i data-lucide="upload-cloud" class="w-3.5 h-3.5"></i>
                            CRM (<?php echo s(strtoupper($crmProv)); ?>)
                        </button>
                    </form>
                <?php endif; ?>
                <a href="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_present', 'id' => $p['id']])); ?>" target="_blank"
                   class="<?php echo ($crmProv !== 'none' && $crmProv !== '') ? '' : 'ml-auto'; ?> <?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"
                   title="Pantalla completa para reuniones">
                    <i data-lucide="presentation" class="w-3.5 h-3.5"></i> Presentación
                </a>
                <a href="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_pdf', 'id' => $p['id']])); ?>" target="_blank"
                   class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"
                   title="Generar PDF imprimible">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i> PDF
                </a>
                <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new', 'id' => $p['id']])); ?>"
                   hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new', 'id' => $p['id']])); ?>"
                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Editar
                </a>
            </div>
        </article>

        <!-- Notas -->
        <?php if (!empty($p['notes'])): ?>
            <article class="bg-surface rounded-lg border border-secondary/15 p-4">
                <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Notas</p>
                <p class="text-[13px] text-primary mt-1 whitespace-pre-wrap"><?php echo s((string)$p['notes']); ?></p>
            </article>
        <?php endif; ?>

        <!-- ── Personas de contacto del prospecto ─────────────────────── -->
        <article class="bg-surface rounded-lg border border-secondary/15 p-4"
                 x-data="{ formOpen: <?php echo $editingContact ? 'true' : 'false'; ?> }">
            <header class="flex items-center justify-between gap-2 mb-3">
                <div>
                    <h3 class="font-display font-bold text-primary text-sm flex items-center gap-2">
                        <i data-lucide="users" class="w-4 h-4 text-tertiary"></i>
                        Personas de contacto
                    </h3>
                    <p class="text-[11px] text-secondary mt-0.5">Dueño, encargado, comerciales… apunta nombre, puesto, teléfono, email y lo que te dijeron en cada llamada o visita.</p>
                </div>
                <button type="button" @click="formOpen = !formOpen"
                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> shrink-0">
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                    <span x-text="formOpen ? 'Cerrar formulario' : 'Añadir persona'"></span>
                </button>
            </header>

            <?php if (!$contacts): ?>
                <p class="text-[12px] text-secondary italic py-3 text-center border border-dashed border-secondary/30 rounded-md">
                    Sin personas registradas todavía. Importaste los datos de la empresa: añade aquí a las personas con las que hables.
                </p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($contacts as $c): ?>
                        <li class="border border-secondary/15 rounded-md p-3 bg-neutral/30">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <p class="text-[13px] font-semibold text-primary"><?php echo s((string)$c['name']); ?></p>
                                        <?php if (!empty($c['role'])): ?>
                                            <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo s((string)$c['role']); ?></span>
                                        <?php endif; ?>
                                        <?php if ((int)$c['is_primary']): ?>
                                            <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>">PRINCIPAL</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-secondary">
                                        <?php if (!empty($c['phone'])): ?>
                                            <a href="tel:<?php echo s((string)$c['phone']); ?>" class="inline-flex items-center gap-1 hover:text-primary">
                                                <i data-lucide="phone" class="w-3 h-3"></i> <?php echo s((string)$c['phone']); ?>
                                            </a>
                                            <?php $waUrlC = gpc_wa_url((string)($c['phone'] ?? ''), $prefix, $detailWaMsg); ?>
                                            <a target="_blank" href="<?php echo s($waUrlC); ?>"
                                               data-ds-accent="success" data-ds-accent-role="link"
                                               class="inline-flex items-center gap-1<?php echo $waUrlC === '' ? ' pointer-events-none opacity-50' : ''; ?>"
                                               title="<?php echo $detailWaMsg !== '' ? 'WhatsApp con mensaje predeterminado' : 'WhatsApp'; ?>">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="12" height="12" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413"/></svg>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($c['email'])): ?>
                                            <a href="mailto:<?php echo s((string)$c['email']); ?>" class="inline-flex items-center gap-1 hover:text-primary">
                                                <i data-lucide="mail" class="w-3 h-3"></i> <?php echo s((string)$c['email']); ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($c['notes'])): ?>
                                        <p class="mt-2 text-[12px] text-primary whitespace-pre-wrap bg-neutral/40 border border-secondary/15 rounded p-2"><?php echo s((string)$c['notes']); ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $p['id'], 'edit_contact_id' => $c['id']])); ?>"
                                       hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $p['id'], 'edit_contact_id' => $c['id']])); ?>"
                                       hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                       class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" aria-label="Editar persona" title="Editar persona">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                                    </a>
                                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'contact_delete'])); ?>"
                                          hx-target="#main-content" hx-swap="innerHTML"
                                          hx-confirm="¿Eliminar a <?php echo s((string)$c['name']); ?>?">
                                        <input type="hidden" name="prospect_id" value="<?php echo (int)$p['id']; ?>">
                                        <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                        <button type="submit" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Eliminar persona" title="Eliminar persona">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <!-- Formulario nueva persona / edición -->
            <div x-show="formOpen" x-cloak x-collapse class="mt-3 pt-3 border-t border-secondary/15">
                <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-2"
                      hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'contact_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="prospect_id" value="<?php echo (int)$p['id']; ?>">
                    <?php if ($editingContact): ?>
                        <input type="hidden" name="id" value="<?php echo (int)$editingContact['id']; ?>">
                    <?php endif; ?>
                    <div class="md:col-span-6">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                        <input type="text" name="name" required value="<?php echo s((string)($editingContact['name'] ?? '')); ?>"
                               placeholder="Ej. María García"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                    </div>
                    <div class="md:col-span-6">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Puesto / cargo</label>
                        <input type="text" name="role" value="<?php echo s((string)($editingContact['role'] ?? '')); ?>"
                               placeholder="Dueño, Encargado, Comercial…"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                    </div>
                    <div class="md:col-span-6">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Teléfono</label>
                        <input type="tel" name="phone" value="<?php echo s((string)($editingContact['phone'] ?? '')); ?>"
                               placeholder="<?php echo s($prefix); ?> 6XX XXX XXX"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                    </div>
                    <div class="md:col-span-6">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Email</label>
                        <input type="email" name="email" value="<?php echo s((string)($editingContact['email'] ?? '')); ?>"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                    </div>
                    <div class="md:col-span-12">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Notas de lo que dice / acuerdos</label>
                        <textarea name="notes" rows="2" placeholder="Lo que comentó en la llamada, mejor hora de contacto, idioma preferido, etc."
                                  class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-0.5"><?php echo s((string)($editingContact['notes'] ?? '')); ?></textarea>
                    </div>
                    <div class="md:col-span-6 flex items-center gap-2">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-2">
                            <input type="checkbox" name="is_primary" value="1" <?php echo (!empty($editingContact['is_primary'])) ? 'checked' : ''; ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">
                            Marcar como persona principal
                        </label>
                    </div>
                    <div class="md:col-span-6 flex items-center justify-end gap-2">
                        <?php if ($editingContact): ?>
                            <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $p['id']])); ?>"
                               hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $p['id']])); ?>"
                               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                               class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</a>
                        <?php endif; ?>
                        <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">
                            <?php echo $editingContact ? 'Guardar cambios' : 'Añadir persona'; ?>
                        </button>
                    </div>
                </form>
            </div>
        </article>

        <!-- Añadir nota rápida + cambiar fecha -->
        <article class="bg-surface rounded-lg border border-secondary/15 p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
            <form class="gpc-form space-y-2"
                  hx-post="<?php echo s(gpc_url('gpc_kanban', ['action' => 'kanban_note'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Añadir nota rápida</label>
                <textarea name="body" rows="2" required placeholder="Ctrl+Enter para guardar. Usa @nombre para mencionar."
                          class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
                <p class="text-[10px] text-secondary">Menciones: <code class="bg-neutral px-1 rounded">@maría</code>, <code class="bg-neutral px-1 rounded">@1</code> (id) o <code class="bg-neutral px-1 rounded">@user@dominio.com</code>.</p>
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar nota</button>
            </form>
            <form class="gpc-form space-y-2"
                  hx-post="<?php echo s(gpc_url('gpc_kanban', ['action' => 'kanban_date'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Próxima acción</label>
                <input type="text" name="next_action_date" value="<?php echo s($nextDate); ?>" data-core-datepicker data-core-datepicker-placeholder="Próxima acción" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Actualizar fecha</button>
            </form>
        </article>
    </section>

    <!-- ── Columna derecha · Estado + Timeline ─────────────────────────── -->
    <aside class="space-y-4">
        <article class="bg-surface rounded-lg border border-secondary/15 p-4">
            <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Estado</p>
            <div class="mt-2 space-y-1 text-[12px]">
                <p class="flex justify-between"><span class="text-secondary">Alta</span><span class="text-primary"><?php echo s((string)$p['created_at']); ?></span></p>
                <p class="flex justify-between"><span class="text-secondary">Último cambio</span><span class="text-primary"><?php echo s((string)$p['updated_at']); ?></span></p>
                <p class="flex justify-between"><span class="text-secondary">Último contacto</span><span class="text-primary"><?php echo s((string)($p['last_contact_at'] ?? '—')); ?></span></p>
                <p class="flex justify-between"><span class="text-secondary">Origen</span><span class="text-primary"><?php echo s((string)($p['source'] ?? '—')); ?></span></p>
                <p class="flex justify-between"><span class="text-secondary">Eventos</span><span class="text-primary font-bold"><?php echo (int)$histCount; ?></span></p>
            </div>
            <?php if ($dateState): ?>
                <div data-ds-tone="<?php echo s($dateTone); ?>" class="mt-3 p-2 rounded-md text-[11px]">
                    <i data-lucide="calendar-clock" class="w-3.5 h-3.5 inline mr-1"></i>
                    <strong>Próxima acción:</strong> <?php echo s($nextDate); ?>
                    <?php if ($dateState === 'overdue'): ?> · <em>vencida</em><?php endif; ?>
                </div>
            <?php endif; ?>
        </article>

        <article class="bg-surface rounded-lg border border-secondary/15 p-4" x-data="{ openProd: false }">
            <div class="flex items-center justify-between mb-2">
                <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Productos / presupuesto</p>
                <button @click="openProd = !openProd" type="button"
                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                    <i data-lucide="plus" class="w-3 h-3"></i> Añadir
                </button>
            </div>
            <?php
            $assignedProducts = gpc_products_for_prospect($pdo, (int)$p['id']);
            $allProducts = gpc_products_all($pdo, true);
            $totals = gpc_quote_totals($assignedProducts);
            ?>
            <div x-show="openProd" x-cloak class="mb-2">
                <form class="gpc-form grid grid-cols-2 gap-1.5"
                      hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_product_add'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="prospect_id" value="<?php echo (int)$p['id']; ?>">
                    <select name="product_id" data-core-select required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?> col-span-2">
                        <option value="">— Producto —</option>
                        <?php foreach ($allProducts as $pr): ?>
                            <option value="<?php echo (int)$pr['id']; ?>" data-price="<?php echo (float)$pr['price']; ?>">
                                <?php echo s((string)$pr['name']); ?> (<?php echo number_format((float)$pr['price'], 2); ?> <?php echo s((string)$pr['currency']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="qty" min="1" value="1" step="0.01" placeholder="Cant." class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                    <input type="number" name="discount_pct" min="0" max="100" value="0" step="0.01" placeholder="% dto." class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> col-span-2">Añadir al presupuesto</button>
                </form>
            </div>

            <div class="space-y-1">
                <?php if (!$assignedProducts): ?>
                    <p class="text-[11px] text-secondary italic">Sin productos asignados.</p>
                <?php endif; ?>
                <?php foreach ($assignedProducts as $line):
                    $lineTotal = (float)$line['qty'] * (float)$line['unit_price'] * (1 - (float)$line['discount_pct'] / 100);
                ?>
                    <div class="flex items-center gap-2 px-2 py-1.5 rounded-md border border-secondary/10 bg-neutral/30 text-[11px]">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-primary truncate"><?php echo s((string)$line['name']); ?></p>
                            <p class="text-[10px] text-secondary">
                                <?php echo number_format((float)$line['qty'], 2); ?> × <?php echo number_format((float)$line['unit_price'], 2); ?> <?php echo s((string)$line['currency']); ?>
                                <?php if ((float)$line['discount_pct'] > 0): ?>· -<?php echo number_format((float)$line['discount_pct'], 1); ?>%<?php endif; ?>
                            </p>
                        </div>
                        <span class="font-bold text-primary"><?php echo number_format($lineTotal, 2); ?></span>
                        <form class="inline" hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_product_remove'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                            <input type="hidden" name="id" value="<?php echo (int)$line['link_id']; ?>">
                            <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Retirar producto">×</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($assignedProducts): ?>
                <div class="mt-2 pt-2 border-t border-secondary/10 text-[11px] space-y-0.5">
                    <p class="flex justify-between"><span class="text-secondary">Subtotal</span><strong><?php echo number_format($totals['subtotal'], 2); ?></strong></p>
                    <?php if ($totals['discount'] > 0): ?>
                        <p data-ds-accent="danger" data-ds-accent-role="text" class="flex justify-between"><span>Descuento</span><strong>-<?php echo number_format($totals['discount'], 2); ?></strong></p>
                    <?php endif; ?>
                    <p class="flex justify-between text-secondary"><span>IVA <?php echo (int)$totals['vat_pct']; ?>%</span><strong><?php echo number_format($totals['vat'], 2); ?></strong></p>
                    <p class="flex justify-between text-[13px] font-bold text-primary border-t border-secondary/10 pt-1 mt-1">
                        <span>TOTAL</span>
                        <span><?php echo number_format($totals['total'], 2); ?> €</span>
                    </p>
                    <a href="<?php echo s(gpc_url('gpc_prospects', ['action' => 'quote_pdf', 'id' => $p['id']])); ?>" target="_blank"
                       class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> block mt-2 text-center">
                        Generar presupuesto PDF
                    </a>
                </div>
            <?php endif; ?>
        </article>

        <article class="bg-surface rounded-lg border border-secondary/15 p-4" x-data="{ openNew: false }">
            <div class="flex items-center justify-between mb-2">
                <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Tickets vinculados</p>
                <button @click="openNew = !openNew" type="button"
                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                    <i data-lucide="plus" class="w-3 h-3"></i> Crear
                </button>
            </div>
            <?php $tickets = gpc_tickets_for($pdo, (int)$p['id']); ?>
            <div x-show="openNew" x-cloak class="mb-2">
                <form class="gpc-form space-y-1"
                      hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'ticket_create'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="prospect_id" value="<?php echo (int)$p['id']; ?>">
                    <input type="text" name="title" required placeholder="Título del ticket"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                    <textarea name="body" rows="2" placeholder="Descripción (opcional)"
                              class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
                    <div class="flex items-center gap-1">
                        <select name="priority" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                            <option value="low">Baja</option>
                            <option value="normal" selected>Normal</option>
                            <option value="high">Alta</option>
                        </select>
                        <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> ml-auto">Crear</button>
                    </div>
                </form>
            </div>
            <div class="space-y-1.5">
                <?php if (!$tickets): ?>
                    <p class="text-[11px] text-secondary italic">Sin tickets.</p>
                <?php endif; ?>
                <?php foreach ($tickets as $tkt): ?>
                    <div class="px-2 py-1.5 rounded-md border border-secondary/15 bg-neutral/30">
                        <div class="flex items-center gap-1.5">
                            <span class="<?= htmlspecialchars(ui_badge_classes(match (strtolower((string)$tkt['status'])) { 'open' => 'info', 'in_progress', 'answered_customer' => 'warning', 'answered_staff' => 'info', 'closed' => 'neutral', default => 'neutral' }, 'soft', 'xs'), ENT_QUOTES) ?>">
                                <?php echo s((string)$tkt['status']); ?>
                            </span>
                            <span class="<?= htmlspecialchars(ui_badge_state_classes('ticket_priority', (string)$tkt['priority'], 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo s((string)$tkt['priority']); ?></span>
                            <?php if (!empty($tkt['external_id'])): ?>
                                <span class="text-[10px] text-tertiary">#<?php echo (int)$tkt['external_id']; ?></span>
                            <?php endif; ?>
                            <form class="ml-auto inline" hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'ticket_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este ticket?">
                                <input type="hidden" name="id" value="<?php echo (int)$tkt['id']; ?>">
                                <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Eliminar ticket">×</button>
                            </form>
                        </div>
                        <p class="text-[12px] font-semibold text-primary mt-1 leading-tight"><?php echo s((string)$tkt['title']); ?></p>
                        <?php if (!empty($tkt['body'])): ?>
                            <p class="text-[10px] text-secondary mt-0.5 line-clamp-2"><?php echo s((string)$tkt['body']); ?></p>
                        <?php endif; ?>
                        <div class="mt-1 flex gap-1 text-[10px]">
                            <?php foreach (['open' => 'abrir', 'in_progress' => 'en progreso', 'closed' => 'cerrar'] as $st => $lab):
                                if ((string)$tkt['status'] === $st) continue; ?>
                                <form class="inline" hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'ticket_update_status'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                    <input type="hidden" name="id" value="<?php echo (int)$tkt['id']; ?>">
                                    <input type="hidden" name="status" value="<?php echo s($st); ?>">
                                    <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><?php echo s($lab); ?></button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>

        <article class="bg-surface rounded-lg border border-secondary/15 p-4">
            <p class="text-[10px] label-mono text-secondary uppercase tracking-widest mb-2">Responsables</p>
            <?php
            $assignments = gpc_assignments_for($pdo, (int)$p['id']);
            $assignedIds = array_map(fn($a) => (int)$a['user_id'], $assignments);
            $allUsers = gpc_users($pdo);
            ?>
            <div class="space-y-1.5">
                <?php if (!$assignments): ?>
                    <p class="text-[11px] text-secondary italic">Sin responsables todavía.</p>
                <?php endif; ?>
                <?php foreach ($assignments as $a): ?>
                    <div class="flex items-center gap-2 px-2 py-1 rounded-md border border-secondary/10 bg-neutral/30">
                        <?php echo gpc_render_avatar((int)$a['user_id'], (string)($a['name'] ?? '')); ?>
                        <div class="min-w-0">
                            <p class="text-[12px] font-semibold text-primary leading-tight truncate"><?php echo s((string)($a['name'] ?? ('Usuario #' . $a['user_id']))); ?></p>
                            <p class="text-[10px] text-secondary leading-tight"><?php echo s((string)$a['role']); ?></p>
                        </div>
                        <form class="ml-auto" hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'assignment_remove'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                            <input type="hidden" name="prospect_id" value="<?php echo (int)$p['id']; ?>">
                            <input type="hidden" name="user_id" value="<?php echo (int)$a['user_id']; ?>">
                            <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" aria-label="Retirar responsable" title="Retirar">
                                <i data-lucide="x" class="w-3 h-3"></i>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
            <form class="gpc-form mt-2 flex items-center gap-1"
                  hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'assignment_add'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="prospect_id" value="<?php echo (int)$p['id']; ?>">
                <select name="user_id" data-core-select required class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> flex-1">
                    <option value="">— elige usuario —</option>
                    <?php foreach ($allUsers as $u): if (in_array((int)$u['id'], $assignedIds, true)) continue; ?>
                        <option value="<?php echo (int)$u['id']; ?>"><?php echo s((string)$u['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="role" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                    <option value="owner">owner</option>
                    <option value="collaborator">collaborator</option>
                    <option value="watcher">watcher</option>
                </select>
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm', true), ENT_QUOTES) ?>" aria-label="Añadir responsable">+</button>
            </form>
        </article>

        <article class="bg-surface rounded-lg border border-secondary/15 p-4">
            <p class="text-[10px] label-mono text-secondary uppercase tracking-widest mb-2">Mover a…</p>
            <div class="grid grid-cols-2 gap-1">
                <?php foreach (['KANBAN' => 'Kanban', 'FOLLOWUP' => 'Seguimiento', 'CLIENTS' => 'Cliente', 'DISCARDED' => 'Descartar'] as $sec => $lab): ?>
                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                        <input type="hidden" name="section" value="<?php echo s($sec); ?>">
                        <button class="<?= htmlspecialchars(ui_button_classes($sec === 'DISCARDED' ? 'danger' : 'secondary', 'sm'), ENT_QUOTES) ?> w-full"><?php echo s($lab); ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
        </article>

        <article class="bg-surface rounded-lg border border-secondary/15 p-4">
            <div class="flex items-center justify-between">
                <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Timeline</p>
                <button type="button"
                        @click="window.dispatchEvent(new CustomEvent('gpc:open-timeline', { detail: { id: <?php echo (int)$p['id']; ?> } }))"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm'), ENT_QUOTES) ?>">expandir</button>
            </div>
            <?php $detailReplies = gpc_note_replies_for_prospect($pdo, (int)$p['id']); ?>
            <ol class="relative border-l-2 border-secondary/15 ml-2 pl-3 mt-3 space-y-2.5 max-h-80 overflow-y-auto pr-1">
                <?php foreach ($events as $ev):
                    $style = $eventStyles[(string)$ev['event_type']] ?? ['icon' => 'circle', 'tone' => 'neutral', 'label' => (string)$ev['event_type']];
                    $evId    = (int)$ev['id'];
                    $replies = $detailReplies[$evId] ?? [];
                    $isNote  = (string)$ev['event_type'] === 'note';
                ?>
                    <li class="relative">
                        <span data-ds-tone="<?php echo s($style['tone']); ?>" class="absolute -left-[18px] top-0.5 w-4 h-4 rounded-full flex items-center justify-center border-2 border-surface">
                            <i data-lucide="<?php echo s($style['icon']); ?>" class="w-2 h-2"></i>
                        </span>
                        <p class="text-[11px] font-bold text-primary leading-tight"><?php echo s($style['label']); ?></p>
                        <p class="text-[10px] text-secondary leading-tight"><?php echo s((string)$ev['created_at']); ?></p>
                        <?php if (!empty($ev['message'])): ?>
                            <p class="text-[11px] text-primary mt-0.5"><?php echo s((string)$ev['message']); ?></p>
                        <?php endif; ?>
                        <?php if ($isNote): ?>
                            <?php if ($replies): ?>
                                <div class="mt-1.5 pl-3 border-l-2 border-tertiary/30 space-y-1">
                                    <?php foreach ($replies as $rep): ?>
                                        <div class="bg-tertiary/5 rounded px-2 py-1 text-[11px]">
                                            <div class="flex items-center gap-1.5 text-[10px] text-secondary">
                                                <strong class="text-primary"><?php echo s((string)($rep['user_name'] ?? '#'.$rep['created_by'])); ?></strong>
                                                <span>·</span>
                                                <span><?php echo s((string)$rep['created_at']); ?></span>
                                            </div>
                                            <p class="text-primary"><?php echo s((string)$rep['body']); ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <form class="gpc-form mt-1.5 flex items-center gap-1"
                                  hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'note_reply_save'])); ?>"
                                  hx-target="#main-content" hx-swap="innerHTML">
                                <input type="hidden" name="parent_history_id" value="<?php echo $evId; ?>">
                                <input type="hidden" name="prospect_id" value="<?php echo (int)$p['id']; ?>">
                                <input type="text" name="body" required placeholder="Responder…"
                                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> flex-1">
                                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm', true), ENT_QUOTES) ?>" aria-label="Enviar respuesta">↩</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
                <?php if (!$events): ?>
                    <li class="text-[11px] text-secondary italic">Sin eventos.</li>
                <?php endif; ?>
            </ol>
        </article>
    </aside>
</div>
