<?php
/**
 * MOD-17 · TICKET — ficha de atención al cliente.
 * Izquierda: datos + HILO de respuestas (burbujas agente/cliente, notas
 * internas con candado) + formulario de respuesta (tik_reply).
 * Derecha: cambio de estado con transiciones validadas (tik_status),
 * asignación (tik_assign), cliente, vínculos póliza/siniestro (tik_link),
 * otros tickets del cliente y auditoría.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_tickets.php';

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : [];

$id  = (int)($_GET['id'] ?? 0);
$tik = cs_fetch('cs_tickets', $id);
if (!$tik) { echo '<div data-ds-accent="danger" data-ds-accent-role="text" class="p-4 text-sm">Ticket no encontrado.</div>'; return; }
cs_require('ver');

$cli = $tik['client_id'] ? cs_fetch('cs_clients', (int)$tik['client_id'], true) : null;
$pol = $tik['policy_id'] ? cs_fetch('cs_polizas', (int)$tik['policy_id'], true) : null;
$sin = $tik['siniestro_id'] ? cs_fetch('cs_siniestros', (int)$tik['siniestro_id'], true) : null;
$ag  = $tik['agent_id'] ? cs_fetch('cs_agents', (int)$tik['agent_id'], true) : null;

$st = $pdo->prepare('SELECT * FROM cs_ticket_responses WHERE ticket_id = ? ORDER BY created_at ASC, id ASC');
$st->execute([$id]);
$responses = $st->fetchAll();

$isOpen  = in_array($tik['status'], cs_tik_open_states(), true);
$allowed = cs_tik_transitions()[$tik['status']] ?? [];
$sla     = (float)cs_setting_get('sla_first_response_hours', 4);
$frHours = null;
if (!empty($tik['first_response_at']) && !empty($tik['opened_at'])) {
    $frHours = (strtotime($tik['first_response_at']) - strtotime($tik['opened_at'])) / 3600;
}

$selfUrl = fn(string $action) => 'router.php?view=correduria_ticket_detalle&action=' . $action . '&id=' . $id;
$origins = cs_ticket_origins();
?>
<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  echo cs_page_header('ticket',
      s($tik['ticket_number']) . ' ' . cs_badge(cs_ticket_statuses(), $tik['status']) . ' ' . cs_badge(cs_priorities(), $tik['priority']),
      s(cs_ticket_categories()[$tik['category']] ?? $tik['category']) . ' · ' . s((string)($tik['client_name_cache'] ?: '—'))
      . ' · origen ' . s($origins[$tik['origin']] ?? $tik['origin']) . ' · abierto ' . cs_ago($tik['opened_at'] ?: $tik['created_at']),
      '', cs_url('tickets'), 'Volver a tickets');
  ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <!-- Columna izquierda (2/3) -->
    <div class="xl:col-span-2 space-y-4">
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="file-text" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Solicitud</p>
        <h2 class="text-[14.5px] font-bold text-primary mb-2"><?php echo s($tik['title']); ?></h2>
        <?php if ($tik['description']): ?>
        <p class="text-[12.5px] text-primary whitespace-pre-line bg-neutral/40 rounded-lg p-3 border border-secondary/10 mb-3"><?php echo s((string)$tik['description']); ?></p>
        <?php endif; ?>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5">
          <div class="bg-neutral/40 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Abierto</p>
            <p class="text-[12px] font-semibold text-primary mt-0.5"><?php echo cs_datetime_es($tik['opened_at'] ?: $tik['created_at']); ?></p></div>
          <div class="bg-neutral/40 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">1ª respuesta</p>
            <?php if ($frHours !== null): ?>
            <p data-ds-accent="<?php echo $frHours <= $sla ? 'success' : 'danger'; ?>" data-ds-accent-role="text" class="text-[12px] font-semibold mt-0.5"><?php echo number_format($frHours, 1, ',', '.'); ?> h
              <span class="text-[10px] font-normal text-secondary">(SLA <?php echo number_format($sla, 0, ',', '.'); ?> h)</span></p>
            <?php else: ?><p data-ds-accent="<?php echo $isOpen ? 'warning' : 'neutral'; ?>" data-ds-accent-role="text" class="text-[12px] font-semibold mt-0.5"><?php echo $isOpen ? 'Pendiente' : '—'; ?></p><?php endif; ?>
          </div>
          <div class="bg-neutral/40 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Resuelto</p>
            <p class="text-[12px] font-semibold text-primary mt-0.5"><?php echo $tik['resolved_at'] ? cs_datetime_es($tik['resolved_at']) : '—'; ?></p></div>
          <div class="bg-neutral/40 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Cerrado</p>
            <p class="text-[12px] font-semibold text-primary mt-0.5"><?php echo $tik['closed_at'] ? cs_datetime_es($tik['closed_at']) : '—'; ?></p></div>
        </div>
        <?php if ($tik['resolution_notes']): ?>
        <p class="text-[11px] font-semibold text-secondary uppercase mt-3 mb-1">Notas de resolución</p>
        <p data-ds-tone="success" class="text-[12.5px] whitespace-pre-line rounded-lg p-3"><?php echo s((string)$tik['resolution_notes']); ?></p>
        <?php endif; ?>
      </div>

      <!-- Hilo de respuestas -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="messages-square" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Hilo de conversación
          <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo count($responses); ?></span></p>

        <?php if (!$responses): ?>
        <p class="text-[12px] text-secondary mb-3">Sin respuestas todavía. La primera respuesta visible al asegurado marca el tiempo de 1ª respuesta.</p>
        <?php else: ?>
        <div class="space-y-3 mb-4">
          <?php foreach ($responses as $r):
              $isInternal = !(int)$r['is_client_visible'];
              $isClient   = empty($r['user_id']);
              if ($isInternal) { $wrap = 'justify-end'; $bubbleTone = 'warning'; }
              elseif ($isClient) { $wrap = 'justify-start'; $bubbleTone = 'neutral'; }
              else { $wrap = 'justify-end'; $bubbleTone = 'info'; }
              $author = (string)($r['author_name'] ?: ($isClient ? 'Asegurado' : 'Equipo')); ?>
          <div class="flex <?php echo $wrap; ?>">
            <div data-ds-tone="<?php echo $bubbleTone; ?>" class="max-w-[85%] rounded-xl border px-3 py-2">
              <div class="flex items-center gap-2 mb-1">
                <?php echo cs_avatar($author, 'w-5 h-5'); ?>
                <span class="text-[11.5px] font-semibold text-primary"><?php echo s($author); ?></span>
                <?php if ($isInternal): ?>
                <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>"><i data-lucide="lock" class="w-3 h-3"></i>Nota interna</span>
                <?php elseif ($isClient): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>"><i data-lucide="user" class="w-3 h-3"></i>Asegurado</span>
                <?php endif; ?>
                <span class="text-[10.5px] text-secondary ml-auto whitespace-nowrap" title="<?php echo cs_datetime_es($r['created_at']); ?>"><?php echo cs_ago($r['created_at']); ?></span>
              </div>
              <p class="text-[12.5px] text-primary whitespace-pre-line leading-snug"><?php echo s((string)$r['message']); ?></p>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (cs_can('editar')): ?>
        <?php if ($tik['status'] === 'cerrado'): ?>
        <p data-ds-tone="neutral" class="text-[12px] rounded-lg p-3 flex items-center gap-2">
          <i data-lucide="lock" class="w-3.5 h-3.5 text-secondary"></i>El ticket está cerrado. Reábrelo desde «Cambiar estado» para seguir la conversación.</p>
        <?php else: ?>
        <form hx-post="<?php echo s($selfUrl('tik_reply')); ?>" hx-target="#main-content" hx-swap="innerHTML"
              class="rounded-lg border border-secondary/10 bg-neutral/20 p-3 space-y-2">
          <input type="hidden" name="id" value="<?php echo $id; ?>">
          <div>
            <textarea name="message" rows="3" placeholder="Escribe la respuesta al asegurado o una nota interna del equipo…"
                      class="<?php echo s(ui_field_classes('textarea', 'sm') . (isset($errors['message']) ? ' cs-invalid' : '')); ?>"><?php echo s((string)($old['message'] ?? '')); ?></textarea>
            <?php echo cs_field_error($errors, 'message'); ?>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2">
              <input type="hidden" name="is_internal" value="0">
              <input type="checkbox" name="is_internal" value="1" <?php echo !empty($old['is_internal']) ? 'checked' : ''; ?> class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>">
              <span data-ds-accent="warning" data-ds-accent-role="text" class="inline-flex items-center gap-1"><i data-lucide="lock" class="w-3.5 h-3.5"></i>Nota interna (no visible para el asegurado)</span>
            </label>
            <button type="submit" class="ml-auto <?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex">
              <i data-lucide="send" class="w-3.5 h-3.5"></i>Responder
            </button>
          </div>
          <p class="text-[10.5px] text-secondary">Las respuestas visibles quedan registradas en Comunicaciones. Si el ticket está «Pendiente asegurado», al responder vuelve a «En proceso».</p>
        </form>
        <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Columna derecha -->
    <div class="space-y-4">
      <?php if (cs_can('editar')): ?>
      <!-- Cambio de estado -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4" x-data="{ st: '<?php echo s((string)($old['status'] ?? '')); ?>' }">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="refresh-ccw" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Cambiar estado</p>
        <form hx-post="<?php echo s($selfUrl('tik_status')); ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-2.5">
          <input type="hidden" name="id" value="<?php echo $id; ?>">
          <div><?php echo cs_label('Nuevo estado', true); ?>
            <select name="status" data-core-select x-model="st" class="<?php echo s(ui_field_classes('select', 'sm') . (isset($errors['status']) ? ' cs-invalid' : '')); ?>">
              <option value="">— Selecciona —</option>
              <?php foreach ($allowed as $k): ?>
              <option value="<?php echo s($k); ?>"><?php echo s(cs_ticket_statuses()[$k]['label'] ?? $k); ?><?php echo $k === 'abierto' && !$isOpen ? ' (reabrir)' : ''; ?></option>
              <?php endforeach; ?>
            </select>
            <?php echo cs_field_error($errors, 'status'); ?>
          </div>
          <div><?php echo cs_label('Nota del cambio'); ?>
            <input type="text" name="note" value="<?php echo s((string)($old['note'] ?? '')); ?>" placeholder="Motivo o comentario (opcional)"
                   class="<?php echo s(ui_field_classes('text', 'sm') . (isset($errors['note']) ? ' cs-invalid' : '')); ?>">
          </div>
          <div x-show="st === 'resuelto'" x-cloak>
            <?php echo cs_label('Notas de resolución'); ?>
            <textarea name="resolution_notes" rows="2" placeholder="Cómo se ha resuelto (obligatorias si el hilo no tiene respuestas)"
                      class="<?php echo s(ui_field_classes('textarea', 'sm') . (isset($errors['resolution_notes']) ? ' cs-invalid' : '')); ?>"><?php echo s((string)($old['resolution_notes'] ?? '')); ?></textarea>
            <?php echo cs_field_error($errors, 'resolution_notes'); ?>
          </div>
          <button type="submit" class="w-full <?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> inline-flex justify-center">
            <i data-lucide="check" class="w-3.5 h-3.5"></i>Aplicar cambio de estado
          </button>
          <p class="text-[10.5px] text-secondary">Resolver exige respuesta o nota previa · cerrar solo desde «Resuelto» · reabrir vuelve a «Abierto».</p>
        </form>
      </div>

      <!-- Asignación -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="user-check" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Agente asignado</p>
        <?php if ($ag): ?>
        <div class="flex items-center gap-2.5 mb-3 p-2.5 rounded-lg bg-neutral/40 border border-secondary/10">
          <?php echo cs_avatar(cs_agent_name($ag), 'w-9 h-9'); ?>
          <div class="min-w-0">
            <p class="text-[12.5px] font-semibold text-primary truncate"><?php echo s(cs_agent_name($ag)); ?></p>
            <p class="text-[11px] text-secondary truncate"><?php echo s((string)($ag['email'] ?? '')); ?></p>
          </div>
        </div>
        <?php else: ?>
        <p data-ds-accent="warning" data-ds-accent-role="text" class="mb-3 inline-flex items-center gap-1.5 text-[12px] font-semibold"><i data-lucide="user-x" class="w-4 h-4"></i>Sin asignar</p>
        <?php endif; ?>
        <form hx-post="<?php echo s($selfUrl('tik_assign')); ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-2.5">
          <input type="hidden" name="id" value="<?php echo $id; ?>">
          <select name="agent_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Asignar agente"
                  class="<?php echo s(ui_field_classes('select', 'sm') . (isset($errors['agent_id']) ? ' cs-invalid' : '')); ?>">
            <option value="0">— Sin asignar —</option>
            <?php foreach (cs_agents_list() as $a): ?>
            <option value="<?php echo (int)$a['id']; ?>" <?php echo (int)$tik['agent_id'] === (int)$a['id'] ? 'selected' : ''; ?>><?php echo s(cs_agent_name($a)); ?></option>
            <?php endforeach; ?>
          </select>
          <?php echo cs_field_error($errors, 'agent_id'); ?>
          <button type="submit" class="w-full <?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> inline-flex justify-center">
            <i data-lucide="user-check" class="w-3.5 h-3.5"></i><?php echo $ag ? 'Reasignar' : 'Asignar'; ?>
          </button>
          <p class="text-[10.5px] text-secondary">Asignar un ticket «Abierto» lo pasa automáticamente a «En proceso».</p>
        </form>
      </div>
      <?php endif; ?>

      <?php
      // ── Cliente (MOD-02) ──
      echo cs_integration_panel('CLIENTES', 'user', 'Asegurado', (function () use ($cli, $tik) {
          if (!$cli) return '<p class="text-[12px] text-secondary">' . s((string)($tik['client_name_cache'] ?: '—')) . ' (sin ficha vinculada)</p>';
          $cn = cs_client_name($cli);
          $cu = cs_url('cliente_detalle', ['id' => (int)$cli['id']]);
          return '<div class="flex items-center gap-3">' . cs_avatar($cn, 'w-10 h-10')
               . '<div class="flex-1 min-w-0"><a href="' . s($cu) . '" hx-get="' . s($cu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[13px] font-semibold text-primary hover:text-tertiary">' . s($cn) . '</a>'
               . '<p class="text-[11.5px] text-secondary truncate">NIF ' . s((string)$cli['nif']) . ($cli['phone_mobile'] ? ' · ' . s((string)$cli['phone_mobile']) : '') . '</p>'
               . '<p class="text-[11.5px] text-secondary truncate">' . s((string)($cli['email'] ?: '')) . '</p></div></div>';
      })(), $cli ? cs_url('cliente_detalle', ['id' => (int)$cli['id']]) : null, 'Ver ficha');
      ?>

      <!-- Vínculos póliza / siniestro -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="link" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Vínculos</p>

        <p class="text-[10.5px] font-semibold uppercase tracking-wide text-secondary mb-1.5">Póliza</p>
        <?php if ($pol): $pu = cs_url('poliza_detalle', ['id' => (int)$pol['id']]); ?>
        <div class="flex items-center gap-2 mb-3 p-2 rounded-lg bg-neutral/40 border border-secondary/10">
          <i data-lucide="shield" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4 shrink-0"></i>
          <div class="flex-1 min-w-0">
            <a href="<?php echo s($pu); ?>" hx-get="<?php echo s($pu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="font-mono text-[12px] font-semibold text-tertiary hover:underline"><?php echo s($pol['policy_number']); ?></a>
            <p class="text-[10.5px] text-secondary truncate"><?php echo s(cs_type_label($pol['insurance_type'])); ?> · <?php echo s((string)($pol['company_name_cache'] ?: '—')); ?></p>
          </div>
          <?php echo cs_badge(cs_policy_statuses(), $pol['status']); ?>
          <?php if (cs_can('editar')): ?>
          <button type="button" onclick="csTikUnlink('policy')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Desvincular póliza"><i data-lucide="x" class="w-3.5 h-3.5"></i></button>
          <?php endif; ?>
        </div>
        <?php elseif (cs_can('editar')): ?>
        <div class="flex items-center gap-1.5 mb-3">
          <select id="cs-tik-link-pol" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar póliza"
                  class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> flex-1">
            <option value="0">— Vincular póliza —</option>
            <?php
            $polOpts = $pdo->prepare("SELECT id, policy_number, insurance_type FROM cs_polizas WHERE deleted_at IS NULL AND client_id = ? ORDER BY policy_number");
            $polOpts->execute([(int)$tik['client_id']]);
            foreach ($polOpts->fetchAll() as $p): ?>
            <option value="<?php echo (int)$p['id']; ?>"><?php echo s($p['policy_number'] . ' · ' . cs_type_label($p['insurance_type'])); ?></option>
            <?php endforeach; ?>
          </select>
          <button type="button" onclick="csTikLink('policy', document.getElementById('cs-tik-link-pol').value)"
                  class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Vincular</button>
        </div>
        <?php else: ?><p class="text-[12px] text-secondary mb-3">Sin póliza vinculada.</p><?php endif; ?>

        <p class="text-[10.5px] font-semibold uppercase tracking-wide text-secondary mb-1.5">Siniestro</p>
        <?php if ($sin): $su = cs_url('siniestro_detalle', ['id' => (int)$sin['id']]); ?>
        <div class="flex items-center gap-2 p-2 rounded-lg bg-neutral/40 border border-secondary/10">
          <i data-lucide="triangle-alert" class="w-4 h-4 text-tertiary shrink-0"></i>
          <div class="flex-1 min-w-0">
            <a href="<?php echo s($su); ?>" hx-get="<?php echo s($su); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="font-mono text-[12px] font-semibold text-tertiary hover:underline"><?php echo s($sin['claim_number']); ?></a>
            <p class="text-[10.5px] text-secondary truncate"><?php echo s(cs_type_label($sin['type'])); ?> · <?php echo cs_date_es($sin['incident_date']); ?></p>
          </div>
          <?php echo cs_badge(cs_claim_statuses(), $sin['status']); ?>
          <?php if (cs_can('editar')): ?>
          <button type="button" onclick="csTikUnlink('siniestro')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Desvincular siniestro"><i data-lucide="x" class="w-3.5 h-3.5"></i></button>
          <?php endif; ?>
        </div>
        <?php elseif (cs_can('editar')): ?>
        <div class="flex items-center gap-1.5">
          <select id="cs-tik-link-sin" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar siniestro"
                  class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> flex-1">
            <option value="0">— Vincular siniestro —</option>
            <?php
            $sinOpts = $pdo->prepare("SELECT id, claim_number, type FROM cs_siniestros WHERE deleted_at IS NULL AND client_id = ? ORDER BY claim_number");
            $sinOpts->execute([(int)$tik['client_id']]);
            foreach ($sinOpts->fetchAll() as $sx): ?>
            <option value="<?php echo (int)$sx['id']; ?>"><?php echo s($sx['claim_number'] . ' · ' . cs_type_label($sx['type'])); ?></option>
            <?php endforeach; ?>
          </select>
          <button type="button" onclick="csTikLink('siniestro', document.getElementById('cs-tik-link-sin').value)"
                  class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Vincular</button>
        </div>
        <?php else: ?><p class="text-[12px] text-secondary">Sin siniestro vinculado.</p><?php endif; ?>
      </div>

      <?php
      // ── Otros tickets del asegurado ──
      if ($tik['client_id']) {
          $ot = $pdo->prepare('SELECT * FROM cs_tickets WHERE client_id = ? AND id != ? ORDER BY COALESCE(opened_at, created_at) DESC LIMIT 6');
          $ot->execute([(int)$tik['client_id'], $id]);
          $otros = $ot->fetchAll();
          $h = '';
          if (!$otros) {
              $h = '<p class="text-[12px] text-secondary">Este asegurado no tiene más tickets.</p>';
          } else {
              $h = '<div class="divide-y divide-secondary/10">';
              foreach ($otros as $o) {
                  $ou = cs_url('ticket_detalle', ['id' => (int)$o['id']]);
                  $h .= '<div class="flex items-center gap-2 py-2"><span class="font-mono text-[10.5px] text-secondary">' . s($o['ticket_number']) . '</span>'
                      . '<a href="' . s($ou) . '" hx-get="' . s($ou) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex-1 text-[12px] font-medium text-primary hover:text-tertiary truncate">' . s($o['title']) . '</a>'
                      . cs_badge(cs_ticket_statuses(), $o['status']) . '</div>';
              }
              $h .= '</div>';
          }
          echo cs_integration_panel('TICKETS', 'ticket', 'Otros tickets del asegurado', $h, cs_url('tickets', ['cli' => (int)$tik['client_id']]));
      }
      ?>

      <!-- Auditoría -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="history" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Auditoría</p>
        <?php
        $au = $pdo->prepare("SELECT * FROM cs_audit_log WHERE module = 'tickets' AND record_id = ? ORDER BY id DESC LIMIT 20");
        $au->execute([$id]);
        $audit = $au->fetchAll();
        if (!$audit): ?>
        <p class="text-[12px] text-secondary">Sin cambios registrados.</p>
        <?php else: ?>
        <div class="space-y-2">
          <?php foreach ($audit as $a): ?>
          <div class="flex items-start gap-2.5 text-[11.5px]">
            <i data-lucide="<?php echo $a['action'] === 'crear' ? 'plus-circle' : ($a['action'] === 'responder' ? 'message-square' : 'pencil'); ?>" data-ds-accent="special" data-ds-accent-role="text" class="w-3.5 h-3.5 mt-0.5 shrink-0"></i>
            <div class="flex-1 min-w-0">
              <span class="font-medium text-primary"><?php echo s(ucfirst(str_replace('_', ' ', $a['action']))); ?></span>
              <?php if ($a['field_name']): ?>
                <span class="text-secondary"> · <?php echo s($a['field_name']); ?>:</span>
                <span data-ds-accent="danger" data-ds-accent-role="text" class="line-through"><?php echo s((string)$a['old_value']); ?></span> →
                <span data-ds-accent="success" data-ds-accent-role="text" class="font-medium"><?php echo s((string)$a['new_value']); ?></span>
              <?php endif; ?>
            </div>
            <span class="text-[10px] text-secondary shrink-0"><?php echo cs_datetime_es($a['created_at']); ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-ticket-detalle">
(function () {
  if (window.__csTicketDetalleInit) return;
  window.__csTicketDetalleInit = true;

  function reloadDetail(id) {
    if (window.htmx) htmx.ajax('GET', 'router.php?view=correduria_ticket_detalle&id=' + id, { target: '#main-content', swap: 'innerHTML' });
  }
  function ticketId() {
    var m = /[?&]id=(\d+)/.exec(window.location.search);
    if (m) return m[1];
    var i = document.querySelector('form input[name=id]');
    return i ? i.value : 0;
  }

  window.csTikLink = function (kind, targetId) {
    if (!targetId || targetId === '0') { csToast('Selecciona el registro a vincular.', 'error'); return; }
    var id = ticketId();
    csPost('router.php?view=correduria_ticket_detalle&action=tik_link&id=' + id,
      { id: id, op: 'link', kind: kind, target_id: targetId },
      function (j) { if (j && j.ok) reloadDetail(id); });
  };

  window.csTikUnlink = function (kind) {
    var id = ticketId();
    var noun = kind === 'policy' ? 'la póliza' : 'el siniestro';
    csConfirm('Se desvinculará ' + noun + ' de este ticket. El registro no se elimina.', function () {
      csPost('router.php?view=correduria_ticket_detalle&action=tik_link&id=' + id,
        { id: id, op: 'unlink', kind: kind },
        function (j) { if (j && j.ok) reloadDetail(id); });
    }, { title: '¿Desvincular?', danger: false, okLabel: 'Sí, desvincular' });
  };
})();
</script>
