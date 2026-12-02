<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Endpoint dual:
 *  - GET ?subsectors_for=ID      → JSON con subsectores del sector dado.
 *  - GET ?id=N (defecto)         → JSON con historial del prospecto.
 *  - GET ?id=N&format=html       → fragmento HTML para el drawer timeline.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

// ── Helper subsectors_for (compat con _prospect_form.php) ──────────────────
$subFor = (int)($_GET['subsectors_for'] ?? 0);
if ($subFor > 0) {
    header('Content-Type: application/json; charset=utf-8');
    $rows = gpc_subsectors_for($pdo, $subFor);
    echo json_encode(['ok' => true, 'subsectors' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $rows)]);
    exit;
}

$id     = (int)($_GET['id'] ?? 0);
$format = (string)($_GET['format'] ?? 'json');
if ($id <= 0) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'id requerido']);
    exit;
}

try {
    $stP = $pdo->prepare("SELECT p.id, p.name, p.company_name, p.email, p.mobile_phone, p.section, p.status, p.lead_score, p.sector_id, p.lang,
                                 p.default_message, p.last_contact_method, p.last_contact_at, p.created_at,
                                 s.name AS sector
                          FROM mod_gpc_prospects p
                          LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
                          WHERE p.id = ? LIMIT 1");
    $stP->execute([$id]);
    $prospect = $stP->fetch(PDO::FETCH_ASSOC) ?: null;

    // Valores custom del prospecto (para sustituir {custom.field_key} en plantillas)
    if ($prospect) {
        $stCv = $pdo->prepare("SELECT cf.field_key, cv.valor
                               FROM mod_gpc_custom_values cv
                               JOIN mod_gpc_custom_fields cf ON cf.id = cv.field_id
                               WHERE cv.prospect_id = ?");
        $stCv->execute([$id]);
        $custom = [];
        foreach (($stCv->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
            $custom[(string)$r['field_key']] = (string)$r['valor'];
        }
        $prospect['custom'] = $custom;
    }

    // Plantillas por defecto por canal (resueltas con variables del prospecto).
    $defaultTemplates = ['whatsapp' => null, 'email' => null, 'call_script' => null];
    if ($prospect) {
        try {
            $sectorId = (int)($prospect['sector_id'] ?? 0);
            $lang     = (string)($prospect['lang'] ?? 'es') ?: 'es';
            $vars = [
                '{name}'    => (string)($prospect['name'] ?? ''),
                '{company}' => (string)($prospect['company_name'] ?? ''),
                '{sector}'  => (string)($prospect['sector'] ?? 'tu sector'),
                '{agent}'   => 'Equipo Comercial',
            ];
            foreach (($prospect['custom'] ?? []) as $k => $v) { $vars['{custom.' . $k . '}'] = (string)$v; }
            $resolveVars = function (?string $text) use ($vars): string {
                $out = strtr((string)$text, $vars);
                return preg_replace('/\{custom\.[a-z0-9_]+\}/i', '', $out) ?? $out;
            };

            $pickTemplate = function (string $kind) use ($pdo, $sectorId, $lang): ?array {
                $candidates = [];
                try {
                    $st = $pdo->prepare("SELECT id, kind, name, subject, body, sector_id, lang, is_default
                                         FROM mod_gpc_templates
                                         WHERE kind = ?
                                         ORDER BY is_default DESC, id ASC");
                    $st->execute([$kind]);
                    $candidates = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
                } catch (Throwable $e) {}
                // Prioridad: is_default + sector + lang > is_default + lang > sector + lang > lang > is_default > primero
                $rank = function (array $t) use ($sectorId, $lang): int {
                    $score = 0;
                    if ((int)($t['is_default'] ?? 0) === 1) $score += 8;
                    if ($sectorId && (int)($t['sector_id'] ?? 0) === $sectorId) $score += 4;
                    if (((string)($t['lang'] ?? 'es')) === $lang) $score += 2;
                    if ($t['sector_id'] === null || (int)$t['sector_id'] === 0) $score += 1;
                    return $score;
                };
                usort($candidates, fn($a, $b) => $rank($b) - $rank($a));
                return $candidates[0] ?? null;
            };
            foreach (array_keys($defaultTemplates) as $kind) {
                $t = $pickTemplate($kind);
                if ($t) {
                    $defaultTemplates[$kind] = [
                        'id'      => (int)$t['id'],
                        'name'    => (string)$t['name'],
                        'subject' => $resolveVars($t['subject'] ?? ''),
                        'body'    => $resolveVars($t['body'] ?? ''),
                        'lang'    => (string)($t['lang'] ?? 'es'),
                    ];
                }
            }
            $rawMsg = trim((string)($prospect['default_message'] ?? ''));
            $prospect['default_message_resolved'] = $rawMsg !== '' ? $resolveVars($rawMsg) : null;
        } catch (Throwable $e) {}
    }

    $st = $pdo->prepare("SELECT id, event_type, message, meta, created_at, created_by
                         FROM mod_gpc_history WHERE prospect_id = ? ORDER BY id DESC LIMIT 200");
    $st->execute([$id]);
    $events = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    if ($format === 'html') {
        echo '<div role="status" data-ds-accent="danger" class="p-4 text-secondary text-[12px]">No se pudo cargar el historial.</div>';
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'                => true,
        'prospect'          => $prospect,
        'events'            => $events,
        'default_templates' => $defaultTemplates ?? null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Render HTML para el drawer ─────────────────────────────────────────────
$eventStyles = [
    'created'         => ['icon' => 'plus-circle',    'tone' => 'success', 'label' => 'Creado'],
    'imported'        => ['icon' => 'upload-cloud',   'tone' => 'info',    'label' => 'Importado'],
    'updated'         => ['icon' => 'pencil',         'tone' => 'neutral', 'label' => 'Editado'],
    'section_changed' => ['icon' => 'move-right',     'tone' => 'info',    'label' => 'Cambio sección'],
    'stage_changed'   => ['icon' => 'columns-3',      'tone' => 'special', 'label' => 'Cambio etapa'],
    'status_changed'  => ['icon' => 'tag',            'tone' => 'warning', 'label' => 'Cambio estado'],
    'note'            => ['icon' => 'sticky-note',    'tone' => 'warning', 'label' => 'Nota'],
    'date_set'        => ['icon' => 'calendar-clock', 'tone' => 'info',    'label' => 'Fecha'],
    'date_expired'    => ['icon' => 'alert-triangle', 'tone' => 'danger',  'label' => 'Vencimiento'],
    'contacted'       => ['icon' => 'message-circle', 'tone' => 'success', 'label' => 'Contactado'],
    'replied'         => ['icon' => 'reply',          'tone' => 'info',    'label' => 'Ha respondido'],
    'services_noted'  => ['icon' => 'briefcase',      'tone' => 'special', 'label' => 'Servicios interesados'],
    'converted'       => ['icon' => 'user-check',     'tone' => 'success', 'label' => 'Convertido'],
    'discarded'       => ['icon' => 'x-circle',       'tone' => 'danger',  'label' => 'Descartado'],
];
$canReplyToNotes = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_prospects.editar', $current_group_id ?? null);
?>
<div class="space-y-3">
    <header>
        <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Historial</p>
        <h3 class="text-base font-display font-bold text-primary leading-tight"><?php echo s((string)($prospect['name'] ?? 'Prospecto')); ?></h3>
        <?php if (!empty($prospect['company_name'])): ?><p class="text-[12px] text-secondary"><?php echo s((string)$prospect['company_name']); ?></p><?php endif; ?>
        <div class="flex flex-wrap gap-1 mt-1.5">
            <?php if (!empty($prospect['sector'])): ?>
                <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('neutral', 'soft', 'xs')); ?>"><?php echo s((string)$prospect['sector']); ?></span>
            <?php endif; ?>
            <span data-ds-component="badge" data-ds-accent="special" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('special', 'soft', 'xs')); ?>"><?php echo s((string)($prospect['section'] ?? '')); ?></span>
            <?php $leadTone = gpc_lead_score_tone((string)($prospect['lead_score'] ?? 'cold')); ?>
            <span data-ds-component="badge" data-ds-accent="<?php echo s($leadTone); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($leadTone, 'soft', 'xs')); ?>">
                <?php echo s(gpc_lead_score_label((string)($prospect['lead_score'] ?? 'cold'))); ?>
            </span>
        </div>
    </header>

    <?php $allReplies = gpc_note_replies_for_prospect($pdo, $id); ?>
    <ol class="relative border-l-2 border-secondary/15 ml-2 pl-4 space-y-3">
        <?php foreach ($events as $ev):
            $style = $eventStyles[(string)$ev['event_type']] ?? ['icon' => 'circle', 'tone' => 'neutral', 'label' => (string)$ev['event_type']];
            $evId = (int)$ev['id'];
            $replies = $allReplies[$evId] ?? [];
            $isNote = (string)$ev['event_type'] === 'note';
        ?>
            <li class="relative">
                <span data-ds-component="badge" data-ds-accent="<?php echo s($style['tone']); ?>" data-ds-accent-role="badge"
                      class="<?php echo s(ui_badge_classes($style['tone'], 'soft', 'xs')); ?> absolute -left-[24px] top-0 w-5 h-5 !px-0 !py-0 flex items-center justify-center border-2 border-surface">
                    <i data-lucide="<?php echo s($style['icon']); ?>" class="w-2.5 h-2.5"></i>
                </span>
                <div class="bg-neutral/30 rounded-md p-2 border border-secondary/10">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-primary"><?php echo s($style['label']); ?></span>
                        <span class="text-[10px] text-secondary"><?php echo s((string)$ev['created_at']); ?></span>
                    </div>
                    <?php if (!empty($ev['message'])): ?>
                        <p class="text-[12px] text-primary mt-1"><?php echo s((string)$ev['message']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($ev['meta'])):
                        $meta = json_decode((string)$ev['meta'], true);
                        if (is_array($meta) && $meta): ?>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <?php foreach ($meta as $k => $v): if (is_array($v) || is_object($v)) continue; ?>
                                <code class="text-[9px] bg-surface px-1 py-0.5 rounded border border-secondary/10 text-secondary"><?php echo s($k . '=' . (string)$v); ?></code>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; endif; ?>

                    <?php if ($isNote && $canReplyToNotes): ?>
                        <?php if ($replies): ?>
                            <div class="mt-2 pl-3 border-l-2 border-tertiary/30 space-y-1">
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
                        <form class="gpc-form mt-2 flex items-center gap-1"
                              hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'note_reply_save'])); ?>"
                              hx-target="#main-content" hx-swap="innerHTML">
                            <input type="hidden" name="parent_history_id" value="<?php echo (int)$evId; ?>">
                            <input type="hidden" name="prospect_id" value="<?php echo (int)$id; ?>">
                            <label for="gpc-note-reply-body-<?php echo $evId; ?>" class="sr-only">Responder a la nota</label>
                            <input id="gpc-note-reply-body-<?php echo $evId; ?>" type="text" name="body" required placeholder="Responder…"
                                   class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?> flex-1">
                            <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>" aria-label="Enviar respuesta">↩</button>
                        </form>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
        <?php if (!$events): ?>
            <li class="text-[12px] text-secondary italic">Sin eventos todavía.</li>
        <?php endif; ?>
    </ol>
</div>
<?php
exit;
