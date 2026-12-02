<?php
/**
 * Partial de detalle de hilo operativo de correo.
 *
 * Variables esperadas:
 * - $mailThreadDetail
 * - $mailThreadMessages
 * - $mailThreadReplyResult (opcional)
 * - $mailThreadManageResult (opcional)
 * - $mailThreadReplyBody (opcional)
 * - $mailThreadActionBase (opcional)
 */

$mailThreadDetail = is_array($mailThreadDetail ?? null) ? $mailThreadDetail : null;
$mailThreadMessages = is_array($mailThreadMessages ?? null) ? $mailThreadMessages : [];
$mailThreadReplyResult = is_array($mailThreadReplyResult ?? null) ? $mailThreadReplyResult : null;
$mailThreadManageResult = is_array($mailThreadManageResult ?? null) ? $mailThreadManageResult : null;
$mailThreadReplyBody = trim((string) ($mailThreadReplyBody ?? ''));
$mailThreadSuggestedSubject = trim((string) ($mailThreadSuggestedSubject ?? ''));
$mailThreadActionBase = trim((string) ($mailThreadActionBase ?? 'router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard'));
$mailThreadAssigneeOptions = is_array($mailThreadAssigneeOptions ?? null) ? $mailThreadAssigneeOptions : [];
$mailThreadEntityOptions = is_array($mailThreadEntityOptions ?? null) ? $mailThreadEntityOptions : [];
$mailThreadCurrentEntityLabel = trim((string) ($mailThreadCurrentEntityLabel ?? ''));
$mailThreadCurrentAssigneeLabel = trim((string) ($mailThreadCurrentAssigneeLabel ?? ''));
$mailThreadTicketDefaults = is_array($mailThreadTicketDefaults ?? null) ? $mailThreadTicketDefaults : [];
$mailThreadLatestInboundContact = is_array($mailThreadLatestInboundContact ?? null) ? $mailThreadLatestInboundContact : [];
$mailThreadCanReply = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'mensajes.crear', $current_group_id);
$mailThreadCanAssign = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'tickets.gestionar', $current_group_id);
$mailThreadCanConvertTicket = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'tickets.gestionar', $current_group_id);

if ($mailThreadSuggestedSubject === '' && $mailThreadDetail !== null) {
    $mailThreadSuggestedSubject = trim((string) ($mailThreadDetail['subject'] ?? ''));
    if ($mailThreadSuggestedSubject === '') {
        $mailThreadSuggestedSubject = 'Re: conversación';
    } elseif (!preg_match('/^\s*re\s*:/i', $mailThreadSuggestedSubject)) {
        $mailThreadSuggestedSubject = 'Re: ' . $mailThreadSuggestedSubject;
    }
}

?>

<?php if ($mailThreadDetail === null): ?>
    <div class="rounded-2xl border border-dashed border-secondary/20 bg-neutral px-4 py-5 text-sm text-secondary">
        El hilo solicitado no existe o todavía no está disponible.
    </div>
<?php else: ?>
    <div class="space-y-5">
        <?php if ($mailThreadReplyResult !== null): ?>
            <div class="rounded-2xl border <?php echo !empty($mailThreadReplyResult['ok']) ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-red-500/30 bg-red-500/10'; ?> px-4 py-3">
                <p class="text-sm <?php echo !empty($mailThreadReplyResult['ok']) ? 'text-emerald-700' : 'text-red-700'; ?>">
                    <?php echo s((string) (!empty($mailThreadReplyResult['ok']) ? ($mailThreadReplyResult['message'] ?? 'Respuesta enviada.') : ($mailThreadReplyResult['error'] ?? 'No se pudo enviar la respuesta.'))); ?>
                </p>
            </div>
        <?php endif; ?>

        <?php if ($mailThreadManageResult !== null): ?>
            <div class="rounded-2xl border <?php echo !empty($mailThreadManageResult['ok']) ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-red-500/30 bg-red-500/10'; ?> px-4 py-3 space-y-2">
                <p class="text-sm <?php echo !empty($mailThreadManageResult['ok']) ? 'text-emerald-700' : 'text-red-700'; ?>">
                    <?php echo s((string) (!empty($mailThreadManageResult['ok']) ? ($mailThreadManageResult['message'] ?? 'Gestión aplicada.') : ($mailThreadManageResult['error'] ?? 'No se pudo gestionar el hilo.'))); ?>
                </p>
                <?php if (!empty($mailThreadManageResult['ok']) && !empty($mailThreadManageResult['ticket_id'])): ?>
                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-emerald-700">Ticket #<?php echo (int) $mailThreadManageResult['ticket_id']; ?> creado y enlazado</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="rounded-[1.5rem] border border-secondary/10 bg-white/80 px-5 py-4">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="space-y-2">
                    <p class="label-mono text-[10px] text-secondary uppercase"><?php echo s((string) ($mailThreadDetail['mailbox_name'] ?? 'Buzón')); ?> · hilo #<?php echo (int) ($mailThreadDetail['id'] ?? 0); ?></p>
                    <h3 class="text-xl font-display font-bold tracking-tight text-primary"><?php echo s((string) (($mailThreadDetail['subject'] ?? '') !== '' ? $mailThreadDetail['subject'] : 'Sin asunto')); ?></h3>
                    <p class="text-sm text-secondary">
                        <?php echo s((string) ($mailThreadDetail['direction_summary'] ?? 'mixed')); ?> ·
                        <?php echo s((string) ($mailThreadDetail['status'] ?? 'open')); ?> ·
                        <?php echo (int) ($mailThreadDetail['message_count'] ?? 0); ?> mensajes
                    </p>
                </div>
                <span class="uppercase tracking-[0.18em] <?php echo ui_badge_classes(!empty($mailThreadDetail['needs_reply']) ? 'amber' : 'emerald', 'soft', 'sm'); ?>">
                    <?php echo !empty($mailThreadDetail['needs_reply']) ? 'Requiere respuesta' : 'Estable'; ?>
                </span>
            </div>
            <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Entidad principal</p>
                    <p class="mt-1 text-primary">
                        <?php echo s($mailThreadCurrentEntityLabel !== '' ? $mailThreadCurrentEntityLabel : 'Sin enlazar'); ?>
                    </p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Responsable</p>
                    <p class="mt-1 text-primary"><?php echo s($mailThreadCurrentAssigneeLabel !== '' ? $mailThreadCurrentAssigneeLabel : 'Sin asignar'); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-3">
                    <p class="label-mono text-[10px] text-secondary uppercase">Actividad</p>
                    <p class="mt-1 text-primary">
                        Inicio <?php echo s(trim((string) ($mailThreadDetail['first_message_at'] ?? '')) !== '' ? date('d/m/Y H:i', strtotime((string) $mailThreadDetail['first_message_at'])) : 'sin fecha'); ?><br>
                        Última <?php echo s(trim((string) ($mailThreadDetail['last_message_at'] ?? '')) !== '' ? date('d/m/Y H:i', strtotime((string) $mailThreadDetail['last_message_at'])) : 'sin fecha'); ?>
                    </p>
                </div>
            </div>
        </section>

        <section class="rounded-[1.5rem] border border-secondary/10 bg-white/80 px-5 py-4 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h4 class="font-display font-bold text-primary uppercase tracking-tight">Gestión</h4>
                    <p class="text-sm text-secondary">Asigna responsable, enlaza contexto CRM o convierte la conversación en ticket.</p>
                </div>
                <span class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Flujo core</span>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                <form
                    method="post"
                    action="<?php echo s($mailThreadActionBase . '&action=mail_thread_assign'); ?>"
                    data-mail-thread-assign-form="1"
                    data-mail-thread-title="<?php echo s((string) (($mailThreadDetail['subject'] ?? '') !== '' ? $mailThreadDetail['subject'] : 'Hilo de correo')); ?>"
                    class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-4 space-y-3"
                >
                    <input type="hidden" name="thread_id" value="<?php echo (int) ($mailThreadDetail['id'] ?? 0); ?>">
                    <div>
                        <p class="label-mono text-[10px] text-secondary uppercase">Asignar responsable</p>
                        <p class="mt-1 text-xs text-secondary">Útil para dejar un responsable visible antes de responder.</p>
                    </div>
                    <select name="assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>" <?php echo $mailThreadCanAssign ? '' : 'disabled'; ?>>
                        <option value="0">Sin asignar</option>
                        <?php $mailThreadAssignedUserId = max(0, (int) ($mailThreadDetail['assigned_user_id'] ?? 0)); ?>
                        <?php foreach ($mailThreadAssigneeOptions as $mailThreadAssigneeOption): ?>
                            <?php $mailThreadAssigneeOptionId = max(0, (int) ($mailThreadAssigneeOption['id'] ?? 0)); ?>
                            <?php if ($mailThreadAssigneeOptionId <= 0) { continue; } ?>
                            <option value="<?php echo $mailThreadAssigneeOptionId; ?>" <?php echo $mailThreadAssignedUserId === $mailThreadAssigneeOptionId ? 'selected' : ''; ?>>
                                <?php echo s((string) ($mailThreadAssigneeOption['label'] ?? ('Usuario #' . $mailThreadAssigneeOptionId))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="flex justify-between items-center gap-3">
                        <?php if (!$mailThreadCanAssign): ?>
                            <p class="text-xs text-secondary">Requiere `tickets.gestionar` para cambiar el responsable.</p>
                        <?php endif; ?>
                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?> <?php echo $mailThreadCanAssign ? '' : 'opacity-50 pointer-events-none'; ?>">Guardar responsable</button>
                    </div>
                </form>

                <form
                    method="post"
                    action="<?php echo s($mailThreadActionBase . '&action=mail_thread_link'); ?>"
                    data-mail-thread-link-form="1"
                    data-mail-thread-title="<?php echo s((string) (($mailThreadDetail['subject'] ?? '') !== '' ? $mailThreadDetail['subject'] : 'Hilo de correo')); ?>"
                    class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-4 space-y-3"
                >
                    <input type="hidden" name="thread_id" value="<?php echo (int) ($mailThreadDetail['id'] ?? 0); ?>">
                    <div>
                        <p class="label-mono text-[10px] text-secondary uppercase">Enlazar entidad</p>
                        <p class="mt-1 text-xs text-secondary">Selecciona una ficha reciente o fuerza tipo e ID manual.</p>
                    </div>
                    <select name="entity_compound" data-core-select data-core-select-placeholder="Sugerencias recientes" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Sugerencias recientes</option>
                        <?php $mailThreadCurrentEntityValue = strtolower(trim((string) ($mailThreadDetail['primary_entity_type'] ?? ''))) . ':' . max(0, (int) ($mailThreadDetail['primary_entity_id'] ?? 0)); ?>
                        <?php foreach ($mailThreadEntityOptions as $mailThreadEntityOption): ?>
                            <?php $mailThreadEntityOptionValue = trim((string) ($mailThreadEntityOption['value'] ?? '')); ?>
                            <?php if ($mailThreadEntityOptionValue === '') { continue; } ?>
                            <option value="<?php echo s($mailThreadEntityOptionValue); ?>" <?php echo $mailThreadCurrentEntityValue === $mailThreadEntityOptionValue ? 'selected' : ''; ?>>
                                <?php echo s((string) ($mailThreadEntityOption['label'] ?? $mailThreadEntityOptionValue)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Tipo manual</label>
                            <select name="entity_type" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Elegir" class="<?php echo ui_field_classes('select'); ?>">
                                <option value="">Elegir</option>
                                <?php $mailThreadEntityTypeCurrent = strtolower(trim((string) ($mailThreadDetail['primary_entity_type'] ?? ''))); ?>
                                <option value="client" <?php echo $mailThreadEntityTypeCurrent === 'client' ? 'selected' : ''; ?>>Cliente</option>
                                <option value="prospect" <?php echo $mailThreadEntityTypeCurrent === 'prospect' ? 'selected' : ''; ?>>Prospecto</option>
                                <option value="proposal" <?php echo $mailThreadEntityTypeCurrent === 'proposal' ? 'selected' : ''; ?>>Propuesta</option>
                                <option value="budget" <?php echo $mailThreadEntityTypeCurrent === 'budget' ? 'selected' : ''; ?>>Presupuesto</option>
                                <option value="ticket" <?php echo $mailThreadEntityTypeCurrent === 'ticket' ? 'selected' : ''; ?>>Ticket</option>
                            </select>
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">ID manual</label>
                            <input type="number" min="1" name="entity_id" value="<?php echo max(0, (int) ($mailThreadDetail['primary_entity_id'] ?? 0)); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Vincular</button>
                    </div>
                </form>

                <form
                    method="post"
                    action="<?php echo s($mailThreadActionBase . '&action=mail_thread_convert_ticket'); ?>"
                    data-mail-thread-ticket-form="1"
                    data-mail-thread-title="<?php echo s((string) (($mailThreadDetail['subject'] ?? '') !== '' ? $mailThreadDetail['subject'] : 'Hilo de correo')); ?>"
                    class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-4 space-y-3"
                >
                    <input type="hidden" name="thread_id" value="<?php echo (int) ($mailThreadDetail['id'] ?? 0); ?>">
                    <div>
                        <p class="label-mono text-[10px] text-secondary uppercase">Convertir a ticket</p>
                        <p class="mt-1 text-xs text-secondary">Genera el ticket y deja el hilo enlazado como referencia operativa.</p>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Asunto ticket</label>
                        <input type="text" name="ticket_subject" value="<?php echo s((string) ($mailThreadTicketDefaults['subject'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Departamento</label>
                            <input type="text" name="ticket_department" value="<?php echo s((string) ($mailThreadTicketDefaults['department'] ?? 'Soporte')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Prioridad</label>
                            <?php $mailThreadTicketPriority = strtolower(trim((string) ($mailThreadTicketDefaults['priority'] ?? 'normal'))); ?>
                            <select name="ticket_priority" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Prioridad" class="<?php echo ui_field_classes('select'); ?>">
                                <option value="low" <?php echo $mailThreadTicketPriority === 'low' ? 'selected' : ''; ?>>Baja</option>
                                <option value="normal" <?php echo $mailThreadTicketPriority === 'normal' ? 'selected' : ''; ?>>Normal</option>
                                <option value="high" <?php echo $mailThreadTicketPriority === 'high' ? 'selected' : ''; ?>>Alta</option>
                                <option value="urgent" <?php echo $mailThreadTicketPriority === 'urgent' ? 'selected' : ''; ?>>Urgente</option>
                            </select>
                        </div>
                    </div>
                    <?php if (trim((string) ($mailThreadLatestInboundContact['email'] ?? '')) !== ''): ?>
                        <p class="text-xs text-secondary">Último contacto detectado: <?php echo s(trim((string) ($mailThreadLatestInboundContact['name'] ?? '')) !== '' ? ((string) $mailThreadLatestInboundContact['name'] . ' · ' . (string) $mailThreadLatestInboundContact['email']) : (string) $mailThreadLatestInboundContact['email']); ?></p>
                    <?php endif; ?>
                    <div class="flex justify-between items-center gap-3">
                        <?php if (!$mailThreadCanConvertTicket): ?>
                            <p class="text-xs text-secondary">Requiere `tickets.gestionar` para convertir a ticket.</p>
                        <?php endif; ?>
                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?> <?php echo $mailThreadCanConvertTicket ? '' : 'opacity-50 pointer-events-none'; ?>">Crear ticket</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="space-y-3">
            <?php foreach ($mailThreadMessages as $message): ?>
                <?php
                $isInbound = (string) ($message['direction'] ?? '') === 'inbound';
                $messageAt = trim((string) (($message['received_at'] ?? '') !== '' ? $message['received_at'] : (($message['sent_at'] ?? '') !== '' ? $message['sent_at'] : ($message['created_at'] ?? ''))));
                $fromLabel = trim((string) ($message['from_name'] ?? '')) !== '' ? (string) $message['from_name'] : (string) ($message['from_email'] ?? '');
                $toList = is_array($message['to'] ?? null) ? $message['to'] : [];
                $messageAttachments = is_array($message['attachments'] ?? null) ? $message['attachments'] : [];
                $messageInlineAttachments = [];
                $messageDownloadAttachments = [];
                foreach ($messageAttachments as $messageAttachment) {
                    if (!is_array($messageAttachment)) {
                        continue;
                    }
                    if (!empty($messageAttachment['is_inline'])) {
                        $messageInlineAttachments[] = $messageAttachment;
                    } else {
                        $messageDownloadAttachments[] = $messageAttachment;
                    }
                }
                ?>
                <article class="rounded-[1.5rem] border <?php echo $isInbound ? 'border-secondary/10 bg-white/85' : 'border-tertiary/15 bg-tertiary/5'; ?> px-5 py-4">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div class="space-y-1">
                            <p class="label-mono text-[10px] text-secondary uppercase">
                                <?php echo $isInbound ? 'Entrante' : 'Saliente'; ?> · <?php echo s((string) ($message['source'] ?? 'system')); ?>
                            </p>
                            <p class="text-sm font-semibold text-primary">
                                <?php echo s($isInbound ? ($fromLabel !== '' ? $fromLabel : 'Remitente desconocido') : 'Mensaje emitido por el CRM'); ?>
                            </p>
                            <?php if ($isInbound && trim((string) ($message['from_email'] ?? '')) !== ''): ?>
                                <p class="text-xs text-secondary"><?php echo s((string) $message['from_email']); ?></p>
                            <?php elseif (!$isInbound && $toList !== []): ?>
                                <p class="text-xs text-secondary">Para: <?php echo s(implode(', ', $toList)); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="text-xs text-secondary whitespace-nowrap">
                            <?php echo s($messageAt !== '' ? date('d/m/Y H:i', strtotime($messageAt)) : 'Sin fecha'); ?>
                        </div>
                    </div>
                    <?php if (trim((string) ($message['subject'] ?? '')) !== ''): ?>
                        <p class="mt-3 text-xs text-secondary uppercase tracking-[0.14em]"><?php echo s((string) $message['subject']); ?></p>
                    <?php endif; ?>
                    <?php if ($messageAttachments !== []): ?>
                        <div class="mt-3 space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 label-mono text-[10px] uppercase tracking-[0.14em] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                    <?php echo count($messageAttachments); ?> fichero<?php echo count($messageAttachments) === 1 ? '' : 's'; ?>
                                </span>
                                <?php if ($messageDownloadAttachments !== []): ?>
                                    <span class="uppercase tracking-[0.14em] <?php echo ui_badge_classes('emerald', 'soft', 'sm'); ?>">
                                        <?php echo count($messageDownloadAttachments); ?> adjunto<?php echo count($messageDownloadAttachments) === 1 ? '' : 's'; ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($messageInlineAttachments !== []): ?>
                                    <span class="uppercase tracking-[0.14em] <?php echo ui_badge_classes('sky', 'soft', 'sm'); ?>">
                                        <?php echo count($messageInlineAttachments); ?> inline
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if ($messageDownloadAttachments !== []): ?>
                                <div class="space-y-2">
                                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Adjuntos descargables</p>
                                    <div class="flex flex-wrap gap-2">
                                        <?php foreach ($messageDownloadAttachments as $messageAttachment): ?>
                                            <?php
                                            $attachmentName = trim((string) ($messageAttachment['original_name'] ?? 'Adjunto'));
                                            $attachmentUrl = trim((string) ($messageAttachment['_download_url'] ?? ''));
                                            $attachmentSize = max(0, (int) ($messageAttachment['size_bytes'] ?? 0));
                                            $attachmentLabel = $attachmentName;
                                            if ($attachmentSize > 0) {
                                                $attachmentLabel .= ' · ' . number_format($attachmentSize / 1024, 1, ',', '.') . ' KB';
                                            }
                                            ?>
                                            <?php if ($attachmentUrl !== ''): ?>
                                                <a href="<?php echo s($attachmentUrl); ?>" target="_blank" rel="noopener" class="inline-flex items-center rounded-full border border-emerald-500/20 bg-white px-3 py-1.5 text-[11px] text-secondary hover:text-primary hover:border-emerald-500/35">
                                                    <?php echo s($attachmentLabel); ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="inline-flex items-center rounded-full px-3 py-1.5 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                                    <?php echo s($attachmentLabel); ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if ($messageInlineAttachments !== []): ?>
                                <div class="space-y-2">
                                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Recursos inline</p>
                                    <div class="flex flex-wrap gap-2">
                                        <?php foreach ($messageInlineAttachments as $messageAttachment): ?>
                                            <?php
                                            $attachmentName = trim((string) ($messageAttachment['original_name'] ?? 'Inline'));
                                            $attachmentContentId = trim((string) ($messageAttachment['content_id'] ?? ''));
                                            $attachmentMime = trim((string) ($messageAttachment['mime_type'] ?? ''));
                                            $attachmentInlineLabel = $attachmentName;
                                            if ($attachmentMime !== '') {
                                                $attachmentInlineLabel .= ' · ' . $attachmentMime;
                                            }
                                            ?>
                                            <span class="inline-flex items-center rounded-full px-3 py-1.5 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                                <?php echo s($attachmentInlineLabel); ?>
                                                <?php if ($attachmentContentId !== ''): ?>
                                                    <span class="ml-2 label-mono text-[10px] uppercase tracking-[0.12em] text-sky-700">CID</span>
                                                <?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="mt-3 rounded-2xl border border-secondary/10 bg-neutral px-4 py-3 text-sm text-primary whitespace-pre-wrap break-words"><?php echo s((string) (($message['text_body'] ?? '') !== '' ? $message['text_body'] : '(sin cuerpo de texto)')); ?></div>
                    <?php if (trim((string) ($message['message_id'] ?? '')) !== ''): ?>
                        <p class="mt-2 text-[11px] text-secondary break-all"><?php echo s((string) $message['message_id']); ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>

            <?php if ($mailThreadMessages === []): ?>
                <div class="rounded-2xl border border-dashed border-secondary/20 bg-neutral px-4 py-5 text-sm text-secondary">
                    Este hilo todavía no tiene mensajes visibles en el dominio operativo.
                </div>
            <?php endif; ?>
        </section>

        <section class="rounded-[1.5rem] border border-secondary/10 bg-white/80 px-5 py-4 space-y-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-2">
                    <h4 class="font-display font-bold text-primary uppercase tracking-tight">Responder</h4>
                </div>
            </div>

            <form
                method="post"
                action="<?php echo s($mailThreadActionBase . '&action=mail_thread_reply'); ?>"
                enctype="multipart/form-data"
                data-mail-thread-reply-form="1"
                data-mail-thread-title="<?php echo s((string) (($mailThreadDetail['subject'] ?? '') !== '' ? $mailThreadDetail['subject'] : 'Hilo de correo')); ?>"
                class="space-y-3"
            >
                <input type="hidden" name="thread_id" value="<?php echo (int) ($mailThreadDetail['id'] ?? 0); ?>">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Asunto de salida</label>
                    <input
                        type="text"
                        name="reply_subject"
                        value="<?php echo s($mailThreadSuggestedSubject); ?>"
                        class="<?php echo ui_field_classes('text'); ?>"
                    >
                </div>
                <textarea
                    name="reply_body"
                    rows="7"
                    placeholder="Escribe la respuesta del CRM para este hilo..."
                    class="<?php echo ui_field_classes('textarea'); ?>"
                ><?php echo s($mailThreadReplyBody); ?></textarea>
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-3">
                        <label class="label-mono text-[10px] text-secondary block">Adjuntos</label>
                        <span class="text-[11px] text-secondary">Hasta 5 archivos · 15 MB por archivo</span>
                    </div>
                    <input
                        type="file"
                        name="reply_attachments[]"
                        multiple
                        class="block <?php echo ui_field_classes('file'); ?>"
                    >
                    <p class="text-[11px] text-secondary">Se bloquean extensiones ejecutables comunes por seguridad. Los adjuntos quedarán trazados dentro del hilo.</p>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?> <?php echo $mailThreadCanReply ? '' : 'opacity-50 pointer-events-none'; ?>">Enviar respuesta</button>
                </div>
            </form>
        </section>
    </div>
<?php endif; ?>
