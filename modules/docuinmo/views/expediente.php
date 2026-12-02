<?php
/**
 * DocuInmo · Detalle de expediente (15 pestañas).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/_helpers.php';

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-lg p-4 text-red-700 text-sm">Expediente inválido.</div>';
    restore_error_handler();
    return;
}

$flash = is_array($module_action_result ?? null) ? $module_action_result : null;

$stExp = $pdo->prepare("
    SELECT e.*, c.name AS client_name, c.email AS client_email, c.phone AS client_phone, c.address AS client_address,
           uc.name AS comercial_name,
           uf.name AS firmas_name,
           um.name AS marketing_name
    FROM mod_docuinmo_expedientes e
    INNER JOIN clients c ON c.id = e.client_id
    LEFT JOIN users uc ON uc.id = e.responsable_comercial_user_id
    LEFT JOIN users uf ON uf.id = e.responsable_firmas_user_id
    LEFT JOIN users um ON um.id = e.responsable_marketing_user_id
    WHERE e.id = ? LIMIT 1
");
$stExp->execute([$id]);
$exp = $stExp->fetch(PDO::FETCH_ASSOC);
if (!$exp) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-lg p-4 text-red-700 text-sm">Expediente no encontrado.</div>';
    return;
}

$expCode    = di_expediente_code($exp);
$opType     = (string)$exp['operacion_tipo'];
$opTypeLbl  = di_all_operation_types($pdo)[$opType] ?? $opType;
$phases     = di_phases_for($pdo, $opType);
$visibleTabs = di_get_tabs_visible($pdo);

$activeTab = trim((string)($_GET['tab'] ?? 'dashboard'));
$validTabs = array_keys(di_tab_definitions());
if (!in_array($activeTab, $validTabs, true)) $activeTab = 'dashboard';

// Items checklist
$stItems = $pdo->prepare("SELECT * FROM mod_docuinmo_expediente_items WHERE expediente_id = ? ORDER BY phase ASC, orden ASC, id ASC");
$stItems->execute([$id]);
$items = $stItems->fetchAll(PDO::FETCH_ASSOC) ?: [];

$itemsByPhase = [];
foreach ($items as $it) {
    $itemsByPhase[(string)$it['phase']][] = $it;
}
$currentPhaseItems = $itemsByPhase[(string)$exp['current_phase']] ?? [];
$pendingRequired = 0;
$pendingRequiredLabels = [];
foreach ($currentPhaseItems as $it) {
    if ((int)$it['obligatorio'] === 1 && $it['estado_item'] !== 'validado') {
        $pendingRequired++;
        $pendingRequiredLabels[] = (string)$it['item_label'];
    }
}
$totalCurrent = max(1, count($currentPhaseItems));
$doneCurrent  = count(array_filter($currentPhaseItems, fn($it) => $it['estado_item'] === 'validado'));
$pctCurrent   = (int)round(($doneCurrent / $totalCurrent) * 100);

// Historial
$stHist = $pdo->prepare("SELECT h.*, u.name AS user_name FROM mod_docuinmo_phase_history h LEFT JOIN users u ON u.id = h.changed_by_user_id WHERE h.expediente_id = ? ORDER BY h.created_at DESC, h.id DESC");
$stHist->execute([$id]);
$historial = $stHist->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Visitas
$stVis = $pdo->prepare("SELECT * FROM mod_docuinmo_visitas WHERE expediente_id = ? ORDER BY visit_date DESC, id DESC");
$stVis->execute([$id]);
$visitas = $stVis->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Firmas
$stSig = $pdo->prepare("SELECT * FROM mod_docuinmo_firmas WHERE expediente_id = ? ORDER BY created_at DESC");
$stSig->execute([$id]);
$firmas = $stSig->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Notas/alertas
$stNot = $pdo->prepare("SELECT n.*, u.name AS user_name FROM mod_docuinmo_notas n LEFT JOIN users u ON u.id = n.autor_user_id WHERE n.expediente_id = ? ORDER BY n.created_at DESC");
$stNot->execute([$id]);
$notas = $stNot->fetchAll(PDO::FETCH_ASSOC) ?: [];
$alertas = array_values(array_filter($notas, fn($n) => $n['tipo'] === 'alerta'));

// Custom fields
$stCF = $pdo->prepare("SELECT cf.*, cv.valor FROM mod_docuinmo_custom_fields cf LEFT JOIN mod_docuinmo_custom_values cv ON cv.custom_field_id = cf.id AND cv.expediente_id = ? WHERE cf.visible = 1 ORDER BY cf.seccion, cf.orden");
$stCF->execute([$id]);
$customFields = $stCF->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Users
$users = $pdo->query('SELECT id, name FROM users ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Documentos (core_media) vinculados a cada ítem del checklist
$mediaByItem = [];
try {
    $stML = $pdo->prepare("SELECT l.expediente_item_id, m.id AS media_id, m.file_name, m.created_at AS media_created
                           FROM mod_docuinmo_item_media_links l
                           INNER JOIN core_media m ON m.id = l.media_id
                           INNER JOIN mod_docuinmo_expediente_items i ON i.id = l.expediente_item_id
                           WHERE i.expediente_id = ?
                           ORDER BY m.created_at DESC, m.id DESC");
    $stML->execute([$id]);
    foreach (($stML->fetchAll(PDO::FETCH_ASSOC) ?: []) as $ml) {
        $mediaByItem[(int)$ml['expediente_item_id']][] = $ml;
    }
} catch (Throwable $e) { /* core_media no disponible */ }

// Sections visibility (resumen tab uses these)
$stSec = $pdo->query('SELECT * FROM mod_docuinmo_sections WHERE visible = 1 ORDER BY orden ASC, id ASC');
$sections = $stSec->fetchAll(PDO::FETCH_ASSOC) ?: [];

$canAdvance = $pendingRequired === 0;
$statusTone = static fn(string $status): string => match (strtoupper($status)) {
    'ACTIVO' => 'success',
    'BLOQUEADO' => 'danger',
    'COMPLETADO' => 'info',
    'PAUSADO' => 'warning',
    default => 'neutral',
};
$phaseTone = static fn(string $color): string => match ($color) {
    'blue', 'teal', 'cyan', 'sky' => 'info',
    'indigo', 'violet', 'fuchsia', 'pink' => 'special',
    'rose' => 'danger',
    'orange', 'amber', 'yellow' => 'warning',
    'lime', 'green', 'emerald' => 'success',
    default => 'neutral',
};

// Phase index for stepper
$phaseIdx = -1;
foreach ($phases as $idxP => $p) { if ((string)$p['slug'] === (string)$exp['current_phase']) { $phaseIdx = $idxP; break; } }
?>
<div data-module-root="docuinmo" class="space-y-4">

  <?php if ($flash && !empty($flash['ok'])): ?>
    <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600"></i>
      <p class="text-[12px] text-emerald-700"><?= s((string)($flash['message'] ?? 'Operación correcta.')) ?></p>
    </div>
  <?php elseif ($flash && !empty($flash['error'])): ?>
    <div class="bg-red-500/10 border border-red-500/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="alert-triangle" class="w-4 h-4 text-red-600"></i>
      <p class="text-[12px] text-red-700"><?= s((string)$flash['error']) ?></p>
    </div>
  <?php endif; ?>

  <!-- Header del expediente -->
  <section class="bg-surface rounded-xl border border-secondary/10 p-4">
    <div class="flex flex-wrap items-start gap-3">
      <button type="button" hx-get="router.php?view=docuinmo_panel" hx-target="#main-content" hx-push-url="true"
              aria-label="Volver a expedientes" class="<?= s(ui_button_classes('ghost', 'md', true)) ?> h-9 w-9 justify-center">
        <i data-lucide="arrow-left" class="w-4 h-4"></i>
      </button>
      <div class="flex-1 min-w-[260px]">
        <div class="flex items-center gap-2 flex-wrap">
          <span class="font-mono text-xl font-bold text-primary"><?= s($expCode) ?></span>
          <span data-ds-component="badge" data-ds-accent="<?= s($statusTone((string)$exp['estado'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($statusTone((string)$exp['estado']), 'soft', 'xs')) ?>"><?= s((string)$exp['estado']) ?></span>
          <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>"><?= s($opTypeLbl) ?></span>
          <?php if (!empty($exp['operation_size']) && $exp['operation_size'] !== 'INDIVIDUAL'): ?>
            <span data-ds-component="badge" data-ds-accent="special" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('special', 'soft', 'xs')) ?>"><?= s((string)$exp['operation_size']) ?></span>
          <?php endif; ?>
        </div>
        <p class="text-[12px] text-secondary mt-1">
          <?= s((string)$exp['client_name']) ?>
          <?php if (!empty($exp['property_address'])): ?>
            · <?= s((string)$exp['property_address']) ?>
          <?php endif; ?>
          <?php if (!empty($exp['property_city'])): ?>
            , <?= s((string)$exp['property_city']) ?>
          <?php endif; ?>
        </p>
      </div>
      <div class="flex items-center gap-2 flex-wrap">
        <!-- Estado del expediente (guarda al cambiar) -->
        <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&action=update_expediente_status"
              hx-target="#main-content" hx-trigger="change" class="flex items-center">
          <input type="hidden" name="id" value="<?= (int)$id ?>">
          <select id="di-expediente-status" name="estado" data-core-select data-core-select-engine="native" title="Estado del expediente"
                  class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> cursor-pointer">
            <?php foreach (['ACTIVO','PAUSADO','BLOQUEADO','COMPLETADO'] as $st): ?>
              <option value="<?= s($st) ?>" <?= (string)$exp['estado'] === $st ? 'selected' : '' ?>><?= s($st) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
        <?php if (!in_array((string)$exp['estado'], ['COMPLETADO'], true)): ?>
          <button type="button"
                  onclick="window.CorePines.openModal('di-advance-modal', { initialFocus: '#di-advance-phase' })"
                  data-motion-pop="1"
                  class="<?= s(ui_button_classes('primary', 'sm')) ?> relative shadow-xs <?= !$canAdvance ? 'opacity-60' : '' ?>">
            <i data-lucide="arrow-right" class="w-4 h-4"></i> Cambiar fase
            <?php if (!$canAdvance): ?>
              <span class="absolute -top-1.5 -right-1.5 bg-rose-500 text-white text-[10px] w-5 h-5 rounded-full flex items-center justify-center border-2 border-white" title="Ítems obligatorios pendientes en la fase actual"><?= (int)$pendingRequired ?></span>
            <?php endif; ?>
          </button>
        <?php endif; ?>
        <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&action=delete_expediente"
              hx-target="#main-content"
              hx-confirm="¿Eliminar definitivamente el expediente <?= s($expCode) ?>? Se borrarán su checklist, visitas, firmas, notas e historial.">
          <input type="hidden" name="id" value="<?= (int)$id ?>">
          <button type="submit" title="Eliminar expediente" aria-label="Eliminar expediente"
                  class="<?= s(ui_button_classes('danger', 'sm')) ?>">
            <i data-lucide="trash-2" class="w-4 h-4"></i>
          </button>
        </form>
      </div>
    </div>
  </section>

  <!-- Stepper -->
  <section class="bg-surface rounded-xl border border-secondary/10 p-3 overflow-x-auto">
    <?php if (!$phases): ?>
      <p class="text-[12px] text-secondary px-2 py-1">
        Este tipo de operación aún no tiene fases configuradas.
        <a hx-get="router.php?view=docuinmo_ajustes" hx-target="#main-content" hx-push-url="true" class="text-tertiary cursor-pointer hover:underline">Configúralas en Ajustes</a>.
      </p>
    <?php elseif ($phaseIdx < 0): ?>
      <p class="text-[11px] text-amber-700 bg-amber-500/10 border border-amber-500/20 rounded-md px-3 py-1.5 mb-2 inline-flex items-center gap-1.5">
        <i data-lucide="info" class="w-3.5 h-3.5"></i>
        Fase actual: <strong><?= s(di_phase_label($pdo, $opType, (string)$exp['current_phase'])) ?></strong> (fase genérica del kanban, fuera del flujo <?= s($opTypeLbl) ?>)
      </p>
    <?php endif; ?>
    <ol class="flex items-stretch gap-2 min-w-max">
      <?php foreach ($phases as $idxP => $p):
            $palette = di_phase_color_palette((string)$p['color']);
            $isDone   = $phaseIdx >= 0 && $idxP <  $phaseIdx;
            $isCur    = $idxP === $phaseIdx;
      ?>
        <li class="flex items-center gap-2">
          <div class="flex flex-col items-center">
            <div class="h-8 w-8 rounded-full flex items-center justify-center leading-none text-[12px] font-bold <?= $isDone ? 'bg-emerald-500 text-white' : ($isCur ? $palette['bar'].' text-white' : 'bg-secondary/15 text-secondary') ?>"><?php if ($isDone): ?><i data-lucide="check" class="w-4 h-4"></i><?php else: ?><span class="block"><?= ($idxP + 1) ?></span><?php endif; ?></div>
            <p class="text-[10px] mt-1 font-semibold whitespace-nowrap max-w-[110px] truncate <?= $isCur ? 'text-tertiary' : ($isDone ? 'text-emerald-600' : 'text-secondary') ?>"><?= s((string)$p['label']) ?></p>
          </div>
          <?php if ($idxP < count($phases) - 1): ?>
            <span class="block w-6 h-px bg-secondary/20"></span>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <!-- Tabs -->
  <nav class="border-b border-secondary/10 overflow-x-auto">
    <div class="flex gap-1 min-w-max">
      <?php foreach (di_tab_definitions() as $tabKey => $def):
            if (!in_array($tabKey, $visibleTabs, true)) continue;
            $isAct = $activeTab === $tabKey;
      ?>
        <a href="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=<?= s($tabKey) ?>"
           hx-get="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=<?= s($tabKey) ?>"
           hx-target="#main-content" hx-push-url="true" <?= ui_selected_attribute($isAct, 'current') ?>
           class="<?= s(ui_selectable_classes('tab')) ?> inline-flex items-center gap-1.5 px-3 py-2 text-[12px] font-semibold border-b-2 -mb-px">
          <i data-lucide="<?= s($def['icon']) ?>" class="w-3.5 h-3.5"></i>
          <?= s($def['label']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </nav>

  <!-- ────────────────────────────── TAB CONTENT ─────────────────────────────── -->
  <div data-auto-animate="1">

  <?php if ($activeTab === 'dashboard'): ?>
    <?php $currPhaseLbl = di_phase_label($pdo, $opType, (string)$exp['current_phase']); ?>
    <article class="bg-surface rounded-xl border border-secondary/10 p-4 flex items-center justify-between gap-3">
      <div>
        <p class="text-[12px] text-secondary"><?= s($opTypeLbl) ?> · <?= s($expCode) ?></p>
        <p class="text-2xl font-bold text-primary mt-1 flex items-center gap-2">
          <i data-lucide="home" class="w-5 h-5 text-tertiary"></i>
          <?= s((string)($exp['property_address'] ?: $exp['client_name'])) ?>
      <span data-ds-component="badge" data-ds-accent="<?= s($statusTone((string)$exp['estado'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($statusTone((string)$exp['estado']), 'soft', 'xs')) ?>"><?= s((string)$exp['estado']) ?></span>
        </p>
      </div>
      <?php if (!empty($exp['property_price'])): ?>
        <span class="text-2xl font-bold text-primary"><?= number_format((float)$exp['property_price'], 0, ',', '.') ?> €</span>
      <?php endif; ?>
    </article>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 mt-3">
      <article class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[10px] label-mono text-secondary uppercase mb-1"><i data-lucide="trending-up" class="w-3 h-3 inline text-blue-500"></i> Fase actual</p>
        <p class="text-base font-bold text-primary"><?= s($currPhaseLbl) ?></p>
        <div class="mt-2 h-2 rounded bg-secondary/10 overflow-hidden">
          <div class="h-full bg-blue-500" style="width:<?= $pctCurrent ?>%"></div>
        </div>
        <p class="text-right text-[10px] text-secondary mt-1"><?= $doneCurrent ?>/<?= count($currentPhaseItems) ?> ítems</p>
      </article>
      <article class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[10px] label-mono text-secondary uppercase mb-1"><i data-lucide="file-text" class="w-3 h-3 inline text-violet-500"></i> Documentos</p>
        <p class="text-xl font-bold text-primary"><?= count($items) ?></p>
        <p class="text-[11px]">
          <span class="text-emerald-600 font-semibold"><?= count(array_filter($items, fn($it) => $it['estado_item'] === 'validado')) ?> validados</span> ·
          <span class="text-amber-600 font-semibold"><?= count(array_filter($items, fn($it) => in_array($it['estado_item'], ['pendiente','entregado']))) ?> pend.</span>
        </p>
      </article>
      <article class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[10px] label-mono text-secondary uppercase mb-1"><i data-lucide="users" class="w-3 h-3 inline text-rose-500"></i> Visitas</p>
        <p class="text-xl font-bold text-primary"><?= count($visitas) ?></p>
        <p class="text-[11px] text-secondary"><?= count(array_filter($visitas, fn($v) => $v['interest_level'] === 'HIGH')) ?> con interés alto</p>
      </article>
      <article class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[10px] label-mono text-secondary uppercase mb-1"><i data-lucide="euro" class="w-3 h-3 inline text-emerald-500"></i> Comisión</p>
        <p class="text-xl font-bold text-primary">
          <?php if (!empty($exp['commission_fixed'])): ?>
            <?= number_format((float)$exp['commission_fixed'], 0, ',', '.') ?> €
          <?php elseif (!empty($exp['commission_percent']) && !empty($exp['property_price'])): ?>
            <?= number_format(((float)$exp['property_price'] * (float)$exp['commission_percent']) / 100, 0, ',', '.') ?> €
          <?php else: ?>—<?php endif; ?>
        </p>
        <p class="text-[11px] text-secondary"><?= !empty($exp['commission_invoiced']) ? 'Facturado' : 'Sin facturar' ?></p>
      </article>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 mt-3">
      <article class="bg-surface rounded-xl border border-secondary/10 p-4 lg:col-span-2">
        <p class="text-[10px] label-mono text-secondary uppercase mb-2">Plazos y alertas</p>
        <ul class="space-y-2 text-[13px]">
          <?php if (!empty($exp['exclusivity_end'])): ?>
            <li class="flex items-center justify-between border-b border-secondary/5 pb-1.5">
              <span class="text-primary">Exclusividad hasta</span>
              <span class="font-bold text-tertiary"><?= s(date('d M Y', strtotime((string)$exp['exclusivity_end']))) ?></span>
            </li>
          <?php endif; ?>
          <?php if (!empty($exp['arras_deadline'])): ?>
            <li class="flex items-center justify-between border-b border-secondary/5 pb-1.5">
              <span class="text-primary">Vencimiento arras</span>
              <span class="font-bold text-rose-600"><?= s(date('d M Y', strtotime((string)$exp['arras_deadline']))) ?></span>
            </li>
          <?php endif; ?>
          <?php if (!empty($exp['notary_date'])): ?>
            <li class="flex items-center justify-between border-b border-secondary/5 pb-1.5">
              <span class="text-primary">Próxima cita notaría</span>
              <span class="font-bold text-blue-600"><?= s(date('d M Y', strtotime((string)$exp['notary_date']))) ?></span>
            </li>
          <?php endif; ?>
          <?php if (!$exp['exclusivity_end'] && !$exp['arras_deadline'] && !$exp['notary_date']): ?>
            <li class="text-secondary italic text-[12px]">Sin plazos críticos registrados.</li>
          <?php endif; ?>
        </ul>
      </article>
      <article class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[10px] label-mono text-secondary uppercase mb-2">Responsables</p>
        <div class="space-y-2 text-[13px]">
          <p><span class="text-secondary">Comercial:</span> <strong class="text-primary"><?= s((string)($exp['comercial_name'] ?? 'Sin asignar')) ?></strong></p>
          <p><span class="text-secondary">Firmas:</span> <strong class="text-primary"><?= s((string)($exp['firmas_name'] ?? 'Sin asignar')) ?></strong></p>
          <p><span class="text-secondary">Marketing:</span> <strong class="text-primary"><?= s((string)($exp['marketing_name'] ?? 'Sin asignar')) ?></strong></p>
        </div>
      </article>
    </div>

  <?php elseif ($activeTab === 'checklist'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <div class="flex items-center justify-between gap-2 mb-3 flex-wrap">
        <h3 class="font-bold text-primary text-[14px]">Checklist documental</h3>
        <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist&action=sync_template_items"
              hx-target="#main-content" class="inline-flex">
          <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <button type="submit" title="Añade los ítems de la plantilla del tipo de operación que falten en este expediente"
                class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sincronizar con plantilla
          </button>
        </form>
      </div>
      <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist&action=create_check_item"
            hx-target="#main-content"
            class="di-form grid grid-cols-1 md:grid-cols-5 gap-2 items-end">
        <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-2">
          <span class="label-mono text-secondary">Nuevo ítem</span>
          <input type="text" name="item_label" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1">
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
          <span class="label-mono text-secondary">Fase</span>
          <select id="di-checklist-phase" name="phase" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <?php foreach ($phases as $p): ?>
              <option value="<?= s((string)$p['slug']) ?>" <?= (string)$p['slug'] === (string)$exp['current_phase'] ? 'selected' : '' ?>><?= s((string)$p['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
          <span class="label-mono text-secondary">Vencimiento</span>
          <input type="text" name="vencimiento_at" data-core-datepicker data-core-datepicker-placeholder="Vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1">
        </label>
        <div class="md:col-span-5">
          <input type="hidden" name="obligatorio" value="0">
          <?php
          $coreFormChoice = ['name' => 'obligatorio', 'label' => 'Obligatorio', 'value' => '1', 'checked' => true];
          include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
          ?>
        </div>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> md:col-span-5 md:w-fit md:ml-auto">
          <i data-lucide="plus" class="w-4 h-4"></i> Añadir ítem
        </button>
      </form>
    </section>

    <?php foreach ($phases as $p):
        $phItems = $itemsByPhase[(string)$p['slug']] ?? [];
        if (!$phItems) continue;
        $palette   = di_phase_color_palette((string)$p['color']);
        $isCurrentPhase = (string)$p['slug'] === (string)$exp['current_phase'];
        $phDone    = count(array_filter($phItems, fn($x) => $x['estado_item'] === 'validado'));
        $phOblig   = count(array_filter($phItems, fn($x) => (int)$x['obligatorio'] === 1 && $x['estado_item'] !== 'validado'));
    ?>
      <section class="bg-surface rounded-xl border <?= $isCurrentPhase ? 'border-tertiary/40 ring-1 ring-tertiary/10' : 'border-secondary/10' ?> overflow-hidden mt-3">
        <header class="px-4 py-2.5 border-b border-secondary/10 flex items-center justify-between gap-2 flex-wrap bg-neutral/30">
          <p class="text-[12px] font-bold text-primary flex items-center gap-2">
            <span class="w-2 h-2 rounded-full <?= $palette['bar'] ?>"></span>
            <?= s((string)$p['label']) ?>
        <?php if ($isCurrentPhase): ?><span data-ds-component="badge" data-ds-accent="info" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('info', 'soft', 'xs')) ?> uppercase tracking-wider">Fase actual</span><?php endif; ?>
          </p>
          <span class="flex items-center gap-1.5">
            <?php if ($phOblig > 0): ?>
              <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('danger', 'soft', 'xs')) ?>" title="Obligatorios sin validar: bloquean el avance de fase"><?= $phOblig ?> oblig. pendientes</span>
            <?php endif; ?>
            <span data-ds-component="badge" data-ds-accent="<?= s($phaseTone((string)$p['color'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($phaseTone((string)$p['color']), 'soft', 'xs')) ?>"><?= $phDone ?>/<?= count($phItems) ?> validados</span>
          </span>
        </header>
        <ul class="divide-y divide-secondary/10" data-auto-animate="1">
          <?php foreach ($phItems as $it):
              $done = $it['estado_item'] === 'validado';
              $req  = (int)$it['obligatorio'] === 1;
              $vencido  = !empty($it['vencimiento_at']) && !$done && strtotime((string)$it['vencimiento_at']) < time();
              $itemDocs = $mediaByItem[(int)$it['id']] ?? [];
          ?>
            <li class="px-4 py-3 <?= $done ? 'bg-emerald-500/5' : '' ?>">
              <div class="flex items-start gap-3">
                <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist&action=toggle_check_item" hx-target="#main-content" class="shrink-0">
                  <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                  <input type="hidden" name="estado_item" value="<?= $done ? 'pendiente' : 'validado' ?>">
                  <button type="submit" title="<?= $done ? 'Marcar como pendiente' : 'Marcar como validado' ?>"
                          aria-label="<?= $done ? 'Marcar como pendiente' : 'Marcar como validado' ?>"
                          class="<?= s(ui_button_classes($done ? 'secondary' : 'primary', 'sm', true)) ?> h-7 w-7 rounded-full justify-center">
                    <i data-lucide="check" class="w-4 h-4"></i>
                  </button>
                </form>
                <div class="flex-1 min-w-0">
                  <p class="text-[13px] <?= $done ? 'line-through text-secondary' : 'text-primary' ?>">
                    <?= s((string)$it['item_label']) ?>
                    <?php if ($req): ?>
                      <span class="text-rose-500 text-[10px] font-bold ml-1" title="Bloquea el paso de fase si no está validado">OBLIGATORIO</span>
                    <?php else: ?>
                      <span class="text-secondary text-[10px] ml-1">opcional</span>
                    <?php endif; ?>
                  </p>
                  <div class="flex items-center gap-3 mt-1 flex-wrap">
                    <!-- Vencimiento (edición inline: guarda al cambiar) -->
                    <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist&action=toggle_check_item"
                          hx-target="#main-content" hx-trigger="change" class="inline-flex items-center gap-1.5">
                      <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                      <i data-lucide="clock" class="w-3 h-3 <?= $vencido ? 'text-rose-600' : 'text-secondary' ?>"></i>
                      <input type="text" name="vencimiento_at" data-core-datepicker data-core-datepicker-placeholder="Vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"
                             value="<?= s($it['vencimiento_at'] ? date('Y-m-d', strtotime((string)$it['vencimiento_at'])) : '') ?>"
                             title="Fecha de vencimiento (aparece en el calendario)"
                      class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> max-w-36">
                      <?php if ($vencido): ?><span class="text-[10px] font-bold text-rose-600">VENCIDO</span><?php endif; ?>
                    </form>
                    <!-- Documentos adjuntos -->
                    <details class="inline-block">
                      <summary class="cursor-pointer list-none inline-flex items-center gap-1 text-[11px] <?= $itemDocs ? 'text-tertiary font-semibold' : 'text-secondary' ?> hover:text-tertiary select-none">
                        <i data-lucide="paperclip" class="w-3 h-3"></i>
                        <?= count($itemDocs) ?> documento<?= count($itemDocs) === 1 ? '' : 's' ?>
                      </summary>
                      <div class="mt-2 border border-secondary/10 rounded-md bg-neutral/20 p-2 space-y-1.5 max-w-md">
                        <?php foreach ($itemDocs as $doc): ?>
                          <div class="flex items-center gap-2 text-[11px]">
                            <i data-lucide="file-text" class="w-3.5 h-3.5 text-secondary shrink-0"></i>
                            <span class="text-primary truncate flex-1"><?= s((string)$doc['file_name']) ?></span>
                            <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist&action=detach_media_from_item"
                                  hx-target="#main-content" hx-confirm="¿Desvincular «<?= s((string)$doc['file_name']) ?>» de este ítem?" class="inline-flex shrink-0">
                              <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                              <input type="hidden" name="media_id" value="<?= (int)$doc['media_id'] ?>">
                              <button type="submit" title="Desvincular documento" aria-label="Desvincular <?= s((string)$doc['file_name']) ?>" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>">
                                <i data-lucide="x" class="w-3 h-3"></i>
                              </button>
                            </form>
                          </div>
                        <?php endforeach; ?>
                        <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist&action=item_media_add"
                              hx-target="#main-content" class="di-form flex items-center gap-1.5">
                          <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                          <input type="text" name="file_name" required placeholder="nombre_documento.pdf"
                                 class="<?= s(ui_field_classes('text', 'sm')) ?> flex-1 min-w-0">
                          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> shrink-0">Adjuntar</button>
                        </form>
                      </div>
                    </details>
                  </div>
                </div>
                <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist&action=delete_check_item" hx-target="#main-content"
                      hx-confirm="¿Eliminar este ítem del checklist?" class="shrink-0">
                  <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                  <button type="submit" title="Eliminar ítem" aria-label="Eliminar ítem del checklist" class="<?= s(ui_button_classes('danger', 'sm', true)) ?> opacity-60 hover:opacity-100">
                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                  </button>
                </form>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endforeach; ?>

    <?php if (!$items): ?>
      <div class="bg-surface border border-dashed border-secondary/20 rounded-xl p-8 text-center text-secondary mt-3">
        Aún no hay ítems en este expediente. Crea uno arriba o pulsa «Sincronizar con plantilla» para cargar el checklist configurado en Ajustes.
      </div>
    <?php endif; ?>

  <?php elseif ($activeTab === 'resumen'): ?>
    <?php
      $isSecVisible = function (string $slug) use ($sections): bool {
          foreach ($sections as $sec) {
              if ($sec['slug'] === $slug) return (int)$sec['visible'] === 1;
          }
          return true;
      };
    ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">

      <?php if ($isSecVisible('datos')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <div class="flex items-center justify-between mb-3">
            <h4 class="font-bold text-primary flex items-center gap-2"><i data-lucide="home" class="w-4 h-4 text-tertiary"></i> Datos del inmueble</h4>
          </div>
          <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="di-form grid grid-cols-2 gap-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <input type="hidden" name="_section" value="inmueble">
            <label class="col-span-2 block"><span class="label-mono text-[10px] text-secondary">Dirección</span><input name="property_address" value="<?= s((string)$exp['property_address']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Ciudad</span><input name="property_city" value="<?= s((string)$exp['property_city']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Ref. catastral</span><input name="property_catastral" value="<?= s((string)$exp['property_catastral']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Precio (€)</span><input type="number" name="property_price" value="<?= s((string)$exp['property_price']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Superficie (m²)</span><input type="number" name="property_m2" value="<?= s((string)$exp['property_m2']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Habitaciones</span><input type="number" name="property_rooms" value="<?= s((string)$exp['property_rooms']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Baños</span><input type="number" name="property_baths" value="<?= s((string)$exp['property_baths']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Año construcción</span><input type="number" name="property_year" value="<?= s((string)$exp['property_year']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Orientación</span><input name="property_orientation" value="<?= s((string)$exp['property_orientation']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <div class="col-span-2 flex items-center gap-3 mt-1">
              <input type="hidden" name="property_parking" value="0">
              <input type="hidden" name="property_storage" value="0">
              <?php
              $coreFormChoice = ['name' => 'property_parking', 'label' => 'Parking', 'value' => '1', 'checked' => !empty($exp['property_parking'])];
              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
              $coreFormChoice = ['name' => 'property_storage', 'label' => 'Trastero', 'value' => '1', 'checked' => !empty($exp['property_storage'])];
              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
              ?>
            </div>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> col-span-2 ml-auto"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('cliente')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="user" class="w-4 h-4 text-tertiary"></i> Cliente</h4>
          <dl class="text-[13px] space-y-2">
            <div class="flex"><dt class="w-28 text-secondary">Nombre</dt><dd class="font-semibold text-primary"><?= s((string)$exp['client_name']) ?></dd></div>
            <div class="flex"><dt class="w-28 text-secondary">Email</dt><dd class="text-primary"><?= s((string)($exp['client_email'] ?: '—')) ?></dd></div>
            <div class="flex"><dt class="w-28 text-secondary">Teléfono</dt><dd class="text-primary"><?= s((string)($exp['client_phone'] ?: '—')) ?></dd></div>
            <div class="flex"><dt class="w-28 text-secondary">Dirección</dt><dd class="text-primary"><?= s((string)($exp['client_address'] ?: '—')) ?></dd></div>
          </dl>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('honorarios')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="calculator" class="w-4 h-4 text-tertiary"></i> Honorarios y financiación</h4>
          <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="di-form grid grid-cols-2 gap-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <label class="block"><span class="label-mono text-[10px] text-secondary">Comisión %</span><input type="number" step="0.01" name="commission_percent" value="<?= s((string)$exp['commission_percent']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Importe fijo (€)</span><input type="number" name="commission_fixed" value="<?= s((string)$exp['commission_fixed']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Estado hipoteca</span>
              <select id="di-mortgage-status" name="mortgage_status" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select')) ?> mt-1">
                <?php foreach (['','ESTUDIO','APROBADA','DENEGADA','TASACION','FEIN','NO APLICA'] as $opt): ?>
                  <option value="<?= s($opt) ?>" <?= (string)$exp['mortgage_status'] === $opt ? 'selected' : '' ?>><?= s($opt ?: '—') ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Entidad</span><input name="mortgage_entity" value="<?= s((string)$exp['mortgage_entity']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <div class="col-span-2 flex items-center gap-3 mt-1">
              <input type="hidden" name="commission_invoiced" value="0">
              <input type="hidden" name="commission_paid" value="0">
              <?php
              $coreFormChoice = ['name' => 'commission_invoiced', 'label' => 'Facturado', 'value' => '1', 'checked' => !empty($exp['commission_invoiced'])];
              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
              $coreFormChoice = ['name' => 'commission_paid', 'label' => 'Cobrado', 'value' => '1', 'checked' => !empty($exp['commission_paid'])];
              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
              ?>
            </div>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> col-span-2 ml-auto"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('arras')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="pen-square" class="w-4 h-4 text-tertiary"></i> Arras y notaría</h4>
          <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="di-form grid grid-cols-2 gap-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <label class="block"><span class="label-mono text-[10px] text-secondary">Importe arras (€)</span><input type="number" name="arras_amount" value="<?= s((string)$exp['arras_amount']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Vencimiento</span><input type="text" name="arras_deadline" value="<?= s($exp['arras_deadline'] ? date('Y-m-d', strtotime((string)$exp['arras_deadline'])) : '') ?>" data-core-datepicker data-core-datepicker-placeholder="Vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="col-span-2 block"><span class="label-mono text-[10px] text-secondary">Notaría</span><input name="notary_name" value="<?= s((string)$exp['notary_name']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="col-span-2 block"><span class="label-mono text-[10px] text-secondary">Dirección notaría</span><input name="notary_address" value="<?= s((string)$exp['notary_address']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Fecha cita notaría</span><input type="text" name="notary_date" value="<?= s($exp['notary_date'] ? date('Y-m-d', strtotime((string)$exp['notary_date'])) : '') ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha notaría" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> col-span-2 ml-auto"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('exclusividad')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="shield" class="w-4 h-4 text-tertiary"></i> Exclusividad</h4>
          <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="di-form grid grid-cols-2 gap-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <label class="block"><span class="label-mono text-[10px] text-secondary">Inicio</span><input type="text" name="exclusivity_start" value="<?= s($exp['exclusivity_start'] ? date('Y-m-d', strtotime((string)$exp['exclusivity_start'])) : '') ?>" data-core-datepicker data-core-datepicker-placeholder="Inicio" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Fin</span><input type="text" name="exclusivity_end" value="<?= s($exp['exclusivity_end'] ? date('Y-m-d', strtotime((string)$exp['exclusivity_end'])) : '') ?>" data-core-datepicker data-core-datepicker-placeholder="Fin" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Meses</span><input type="number" name="exclusivity_months" min="0" value="<?= s((string)$exp['exclusivity_months']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> col-span-2 ml-auto"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('valoracion')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="trending-up" class="w-4 h-4 text-tertiary"></i> Valoración de mercado</h4>
          <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="di-form space-y-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <label class="block"><span class="label-mono text-[10px] text-secondary">Precio estimado (€)</span><input type="number" name="valuation_estimated" value="<?= s((string)$exp['valuation_estimated']) ?>" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Notas / comparables</span><textarea name="valuation_notes" rows="4" class="<?= s(ui_field_classes('textarea')) ?> mt-1"><?= s((string)$exp['valuation_notes']) ?></textarea></label>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> ml-auto"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($customFields): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5 lg:col-span-2">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="puzzle" class="w-4 h-4 text-tertiary"></i> Campos personalizados</h4>
          <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=resumen&action=custom_value_save"
                hx-target="#main-content" class="di-form">
            <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-[13px]">
              <?php foreach ($customFields as $cf):
                  $cfId  = (int)$cf['id'];
                  $cfVal = (string)($cf['valor'] ?? '');
              ?>
                <?php if ($cf['field_type'] === 'checkbox'): ?>
                  <div class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
                    <span class="text-[10px] label-mono text-secondary uppercase"><?= s((string)$cf['field_label']) ?><?= !empty($cf['requerido']) ? ' *' : '' ?></span>
                    <div class="mt-1">
                      <input type="hidden" name="cf[<?= $cfId ?>]" value="">
                      <?php
                      $coreFormChoice = [
                          'id' => 'di-custom-field-' . $cfId,
                          'name' => "cf[{$cfId}]",
                          'label' => (string)$cf['field_label'],
                          'value' => '1',
                          'checked' => $cfVal === '1',
                          'variant' => 'compact',
                      ];
                      include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
                      ?>
                    </div>
                  </div>
                <?php else: ?>
                  <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
                    <span class="text-[10px] label-mono text-secondary uppercase"><?= s((string)$cf['field_label']) ?><?= !empty($cf['requerido']) ? ' *' : '' ?></span>
                    <?php if ($cf['field_type'] === 'select'):
                        $opts = array_filter(array_map('trim', explode(',', (string)($cf['opciones'] ?? ''))));
                    ?>
                      <select id="di-custom-field-<?= $cfId ?>" name="cf[<?= $cfId ?>]" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?> mt-1">
                        <option value="">—</option>
                        <?php foreach ($opts as $opt): ?>
                          <option value="<?= s($opt) ?>" <?= $cfVal === $opt ? 'selected' : '' ?>><?= s($opt) ?></option>
                        <?php endforeach; ?>
                      </select>
                    <?php elseif ($cf['field_type'] === 'textarea'): ?>
                      <textarea name="cf[<?= $cfId ?>]" rows="2" class="<?= s(ui_field_classes('textarea', 'sm')) ?> mt-1"><?= s($cfVal) ?></textarea>
                    <?php else:
                        $inputType = match ((string)$cf['field_type']) {
                            'number' => 'number', 'date' => 'date', 'url' => 'url',
                            'email' => 'email', 'phone' => 'tel', default => 'text',
                        };
                    ?>
                      <input type="<?= s($inputType) ?>" name="cf[<?= $cfId ?>]" value="<?= s($cfVal) ?>"
                             class="<?= s(ui_field_classes('text', 'sm')) ?> mt-1">
                    <?php endif; ?>
                  </label>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
            <div class="flex justify-end mt-3">
              <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
                <i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar campos
              </button>
            </div>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('notas')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5 lg:col-span-2">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-2"><i data-lucide="sticky-note" class="w-4 h-4 text-tertiary"></i> Notas</h4>
          <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="di-form space-y-2">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <textarea name="notas" rows="3" placeholder="Observaciones libres del expediente…"
                      class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"><?= s((string)$exp['notas']) ?></textarea>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> ml-auto">Guardar notas</button>
          </form>
        </article>
      <?php endif; ?>

    </div>

  <?php elseif ($activeTab === 'visitas'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <div class="flex items-center justify-between mb-3">
        <h3 class="font-bold text-primary">Registro de visitas</h3>
        <span class="text-[11px] text-secondary"><?= count($visitas) ?> visitas</span>
      </div>
      <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=visitas&action=visita_save" hx-target="#main-content" class="di-form grid grid-cols-1 md:grid-cols-5 gap-2 items-end mb-4">
        <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Fecha</span><input type="text" name="visit_date" required value="<?= s(date('Y-m-d')) ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= s(ui_field_classes('text')) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-2"><span class="label-mono text-secondary">Nombre visitante</span><input type="text" name="visitor_name" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Teléfono</span><input type="text" name="visitor_phone" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Interés</span>
          <select id="di-visit-interest" name="interest_level" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="LOW">Bajo</option>
            <option value="MID" selected>Medio</option>
            <option value="HIGH">Alto</option>
          </select>
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-5"><span class="label-mono text-secondary">Feedback</span><textarea name="feedback" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-1"></textarea></label>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> md:col-span-5 md:w-fit md:ml-auto"><i data-lucide="plus" class="w-4 h-4"></i> Registrar visita</button>
      </form>

      <div class="space-y-2" data-auto-animate="1">
        <?php foreach ($visitas as $v):
          $interestTone = match ((string)$v['interest_level']) {
              'HIGH' => 'success',
              'MID' => 'info',
              default => 'neutral',
          };
        ?>
          <article class="border border-secondary/10 rounded-lg p-3 flex gap-3 items-start hover:border-tertiary/30">
            <div class="w-9 h-9 rounded-full bg-blue-500/15 text-blue-600 grid place-items-center font-bold text-[13px]"><?= s(substr((string)$v['visitor_name'], 0, 1)) ?></div>
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2">
                <p class="font-semibold text-primary text-[13px]"><?= s((string)$v['visitor_name']) ?></p>
                <span data-ds-component="badge" data-ds-accent="<?= s($interestTone) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($interestTone, 'soft', 'xs')) ?>">Interés <?= s((string)$v['interest_level']) ?></span>
                <span class="text-[10px] text-secondary ml-auto"><?= s(date('d M Y', strtotime((string)$v['visit_date']))) ?></span>
              </div>
              <?php if (!empty($v['feedback'])): ?>
                <p class="text-[12px] text-secondary italic mt-1">"<?= s((string)$v['feedback']) ?>"</p>
              <?php endif; ?>
              <?php if (!empty($v['visitor_phone'])): ?>
                <p class="text-[10px] text-secondary mt-0.5">Tel: <?= s((string)$v['visitor_phone']) ?></p>
              <?php endif; ?>
            </div>
            <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=visitas&action=visita_delete" hx-target="#main-content" hx-confirm="¿Eliminar visita?">
              <input type="hidden" name="visita_id" value="<?= (int)$v['id'] ?>">
              <button type="submit" title="Eliminar visita" aria-label="Eliminar visita" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
            </form>
          </article>
        <?php endforeach; ?>
        <?php if (!$visitas): ?>
          <div class="border border-dashed border-secondary/20 rounded-lg p-8 text-center text-secondary">Sin visitas registradas.</div>
        <?php endif; ?>
      </div>
    </section>

  <?php elseif ($activeTab === 'firmas'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <div class="flex items-center justify-between mb-3">
        <h3 class="font-bold text-primary">Firmas electrónicas</h3>
        <span class="text-[11px] text-secondary"><?= count($firmas) ?> firmas</span>
      </div>
      <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=firmas&action=firma_save" hx-target="#main-content" class="di-form grid grid-cols-1 md:grid-cols-4 gap-2 items-end mb-4">
        <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-2"><span class="label-mono text-secondary">Nombre del documento</span><input type="text" name="document_name" required placeholder="p.ej. Hoja de visita, Arras…" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Orden firma</span>
          <select id="di-signing-order" name="signing_order" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="PARALLEL">En paralelo</option>
            <option value="SEQUENTIAL">Secuencial</option>
          </select>
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Expira el</span><input type="text" name="expires_at" data-core-datepicker data-core-datepicker-placeholder="Expira el" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-4"><span class="label-mono text-secondary">Firmantes (Nombre &lt;email&gt;, rol — uno por línea)</span><textarea name="signers" rows="3" placeholder="Sofía García &lt;sofia@example.com&gt;, COMPRADOR" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-1"></textarea></label>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> md:col-span-4 md:w-fit md:ml-auto"><i data-lucide="plus" class="w-4 h-4"></i> Añadir firma</button>
      </form>

      <div class="space-y-3" data-auto-animate="1">
        <?php foreach ($firmas as $f):
          $signers = json_decode((string)($f['signers_json'] ?? '[]'), true) ?: [];
          $statusCls = match ((string)$f['status']) {
              'COMPLETADO' => 'success',
              'ENVIADO'    => 'info',
              'RECHAZADO'  => 'danger',
              default      => 'neutral',
          };
        ?>
          <article class="border border-secondary/10 rounded-lg p-3">
            <div class="flex items-start justify-between gap-3">
              <div class="flex items-start gap-3 min-w-0">
                <div class="w-9 h-9 rounded-full bg-violet-500/15 text-violet-600 grid place-items-center shrink-0"><i data-lucide="pen-square" class="w-4 h-4"></i></div>
                <div class="min-w-0">
                  <p class="font-semibold text-primary text-[13px] truncate"><?= s((string)$f['document_name']) ?></p>
                  <p class="text-[10px] text-secondary">Creado <?= s(date('d M Y', strtotime((string)$f['created_at']))) ?> · <?= s((string)$f['signing_order']) ?></p>
                </div>
              </div>
              <span data-ds-component="badge" data-ds-accent="<?= s($statusCls) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($statusCls, 'soft', 'xs')) ?>"><?= s((string)$f['status']) ?></span>
            </div>
            <?php if ($signers): ?>
              <ul class="mt-2 space-y-1 pl-12">
                <?php foreach ($signers as $sg):
                  $sgStatus = (string)($sg['status'] ?? 'PENDIENTE');
                  $sgCls = $sgStatus === 'FIRMADO' ? 'text-emerald-600' : ($sgStatus === 'RECHAZADO' ? 'text-rose-600' : 'text-secondary');
                ?>
                  <li class="text-[12px] flex items-center gap-2">
                    <strong class="text-primary"><?= s((string)($sg['name'] ?? '')) ?></strong>
                    <span class="text-secondary">&lt;<?= s((string)($sg['email'] ?? '')) ?>&gt;</span>
                    <span class="text-[10px] text-secondary">· <?= s((string)($sg['role'] ?? '')) ?></span>
                    <span class="text-[10px] <?= $sgCls ?>">· <?= s($sgStatus) ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
            <div class="flex items-center justify-between gap-2 mt-2 flex-wrap">
              <div class="flex items-center gap-1.5 flex-wrap">
                <?php
                  $fStatus = (string)$f['status'];
                  $fTrans  = match ($fStatus) {
                      'PENDIENTE' => ['ENVIADO' => 'Marcar enviado'],
                      'ENVIADO'   => ['COMPLETADO' => 'Marcar completado', 'RECHAZADO' => 'Marcar rechazado'],
                      'RECHAZADO' => ['PENDIENTE' => 'Reabrir'],
                      'COMPLETADO'=> [],
                      default     => ['PENDIENTE' => 'Reabrir'],
                  };
                ?>
                <?php foreach ($fTrans as $toSt => $lbl):
                    $btnVariant = $toSt === 'COMPLETADO' ? 'primary' : ($toSt === 'RECHAZADO' ? 'danger' : 'secondary');
                ?>
                  <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=firmas&action=firma_save" hx-target="#main-content" class="inline-flex">
                    <input type="hidden" name="op" value="status">
                    <input type="hidden" name="firma_id" value="<?= (int)$f['id'] ?>">
                    <input type="hidden" name="status" value="<?= s($toSt) ?>">
                    <button type="submit" class="<?= s(ui_button_classes($btnVariant, 'sm')) ?>"><?= s($lbl) ?></button>
                  </form>
                <?php endforeach; ?>
              </div>
              <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=firmas&action=firma_delete" hx-target="#main-content" hx-confirm="¿Eliminar firma?">
                <input type="hidden" name="firma_id" value="<?= (int)$f['id'] ?>">
                <button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">Eliminar</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if (!$firmas): ?>
          <div class="border border-dashed border-secondary/20 rounded-lg p-8 text-center text-secondary">Sin firmas programadas.</div>
        <?php endif; ?>
      </div>
    </section>

  <?php elseif ($activeTab === 'documentos'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <div class="flex items-center justify-between gap-2 mb-2 flex-wrap">
        <h3 class="font-bold text-primary">Documentos del expediente</h3>
        <?php $totalDocs = array_sum(array_map('count', $mediaByItem)); ?>
        <span class="text-[11px] text-secondary"><?= (int)$totalDocs ?> ficheros en <?= count($items) ?> ítems</span>
      </div>
      <p class="text-[12px] text-secondary mb-4">Cada documento se adjunta a un ítem del checklist (pestaña «Checklist» → clip 📎). Aquí tienes la vista completa por fase.</p>
      <ul class="divide-y divide-secondary/10" data-auto-animate="1">
        <?php foreach ($items as $d):
            $dDocs   = $mediaByItem[(int)$d['id']] ?? [];
            $dDone   = $d['estado_item'] === 'validado';
            $phLabel = di_phase_label($pdo, $opType, (string)$d['phase']);
        ?>
          <li class="py-3 flex items-start gap-3">
            <i data-lucide="<?= $dDone ? 'file-check-2' : 'file' ?>" class="w-4 h-4 <?= $dDone ? 'text-emerald-600' : 'text-secondary' ?> mt-0.5"></i>
            <div class="flex-1 min-w-0">
              <p class="text-[13px] text-primary truncate">
                <?= s((string)$d['item_label']) ?>
                <?php if ((int)$d['obligatorio']): ?><span class="text-rose-500 text-[10px] font-bold ml-1">OBLIGATORIO</span><?php endif; ?>
              </p>
              <p class="text-[10px] text-secondary"><?= s($phLabel) ?> · <?= s((string)$d['estado_item']) ?> · <?= count($dDocs) ?> ficheros</p>
              <?php if ($dDocs): ?>
                <div class="flex flex-wrap gap-1.5 mt-1.5">
                  <?php foreach ($dDocs as $doc): ?>
                    <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">
                      <i data-lucide="paperclip" class="w-2.5 h-2.5 text-secondary"></i>
                      <?= s((string)$doc['file_name']) ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
            <button type="button" class="<?= s(ui_button_classes('ghost', 'sm')) ?> shrink-0"
                    hx-get="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist" hx-target="#main-content" hx-push-url="true">
              Ir al ítem →
            </button>
          </li>
        <?php endforeach; if (!$items): ?>
          <li class="py-8 text-center text-secondary">Sin ítems documentales en este expediente.</li>
        <?php endif; ?>
      </ul>
    </section>

  <?php elseif ($activeTab === 'colaboradores'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3">Equipo asignado</h3>
      <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=colaboradores&action=update_expediente" hx-target="#main-content" class="di-form grid grid-cols-1 md:grid-cols-3 gap-3 text-[13px]">
        <input type="hidden" name="id" value="<?= (int)$id ?>">
        <label class="block"><span class="label-mono text-[10px] text-secondary">Comercial</span>
          <select id="di-responsable-comercial" name="responsable_comercial_user_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= (int)$u['id'] ?>" <?= (int)$exp['responsable_comercial_user_id'] === (int)$u['id'] ? 'selected' : '' ?>><?= s((string)$u['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="block"><span class="label-mono text-[10px] text-secondary">Responsable Firmas</span>
          <select id="di-responsable-firmas" name="responsable_firmas_user_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= (int)$u['id'] ?>" <?= (int)$exp['responsable_firmas_user_id'] === (int)$u['id'] ? 'selected' : '' ?>><?= s((string)$u['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="block"><span class="label-mono text-[10px] text-secondary">Responsable Marketing</span>
          <select id="di-responsable-marketing" name="responsable_marketing_user_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= (int)$u['id'] ?>" <?= (int)$exp['responsable_marketing_user_id'] === (int)$u['id'] ? 'selected' : '' ?>><?= s((string)$u['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> md:col-span-3 ml-auto"><i data-lucide="save" class="w-4 h-4"></i> Guardar responsables</button>
      </form>
    </section>

  <?php elseif ($activeTab === 'galeria'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3">Galería de medios</h3>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3" data-auto-animate="1">
        <?php
          $stMedia = $pdo->prepare("SELECT m.*, i.item_label FROM core_media m
                                    INNER JOIN mod_docuinmo_item_media_links l ON l.media_id = m.id
                                    INNER JOIN mod_docuinmo_expediente_items i ON i.id = l.expediente_item_id
                                    WHERE i.expediente_id = ? ORDER BY m.created_at DESC, m.id DESC");
          $stMedia->execute([$id]);
          $media = $stMedia->fetchAll(PDO::FETCH_ASSOC) ?: [];
          foreach ($media as $m):
            $ext   = strtolower((string)pathinfo((string)$m['file_name'], PATHINFO_EXTENSION));
            $isImg = in_array($ext, ['jpg','jpeg','png','gif','webp','avif'], true);
            $mIcon = $isImg ? 'image' : ($ext === 'pdf' ? 'file-text' : 'file');
        ?>
          <div class="bg-neutral border border-secondary/10 rounded-lg overflow-hidden hover:border-tertiary/30 transition-colors">
            <div class="aspect-video grid place-items-center bg-neutral/60 text-secondary">
              <i data-lucide="<?= s($mIcon) ?>" class="w-8 h-8"></i>
            </div>
            <div class="px-2.5 py-2">
              <p class="text-[11px] font-semibold text-primary truncate" title="<?= s((string)$m['file_name']) ?>"><?= s((string)$m['file_name']) ?></p>
              <p class="text-[10px] text-secondary truncate" title="Ítem del checklist"><?= s((string)$m['item_label']) ?></p>
            </div>
          </div>
        <?php endforeach; if (!$media): ?>
          <div class="col-span-full border border-dashed border-secondary/20 rounded-lg p-8 text-center text-secondary">
            Aún no hay medios en este expediente. Adjunta documentos desde la pestaña «Checklist».
          </div>
        <?php endif; ?>
      </div>
    </section>

  <?php elseif ($activeTab === 'alertas'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4 space-y-3">
      <h3 class="font-bold text-primary">Alertas y avisos</h3>
      <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=alertas&action=nota_save" hx-target="#main-content" class="di-form flex gap-2">
        <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <input type="hidden" name="tipo" value="alerta">
        <input type="text" name="body" required placeholder="Describe una alerta…" class="<?= s(ui_field_classes('text', 'md', 'auto')) ?> flex-1 min-w-0">
        <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?>"><i data-lucide="alert-triangle" class="w-4 h-4"></i> Añadir alerta</button>
      </form>
      <ul class="space-y-2" data-auto-animate="1">
        <?php foreach ($alertas as $a): ?>
          <li class="flex items-start gap-2 bg-amber-500/5 border border-amber-500/20 rounded-md p-3">
            <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 mt-0.5"></i>
            <div class="flex-1 min-w-0">
              <p class="text-[13px] text-primary"><?= s((string)$a['body']) ?></p>
              <p class="text-[10px] text-secondary mt-0.5"><?= s(date('d M Y H:i', strtotime((string)$a['created_at']))) ?> · <?= s((string)($a['user_name'] ?? 'Sistema')) ?></p>
            </div>
          </li>
        <?php endforeach; if (!$alertas): ?>
          <li class="text-secondary text-[12px] text-center py-6">Sin alertas activas.</li>
        <?php endif; ?>
      </ul>
    </section>

  <?php elseif ($activeTab === 'timeline'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3">Timeline de la operación</h3>
      <ol class="relative border-l border-secondary/20 ml-2 space-y-5">
        <?php foreach ($historial as $h): ?>
          <li class="ml-4">
            <span class="absolute -left-1.5 mt-1.5 w-3 h-3 rounded-full bg-tertiary"></span>
            <p class="text-[13px] text-primary font-semibold">
              <?php if (!empty($h['from_phase'])): ?>
                <?= s((string)$h['from_phase']) ?> → <?= s((string)$h['to_phase']) ?>
              <?php else: ?>
                Apertura en <?= s((string)$h['to_phase']) ?>
              <?php endif; ?>
            </p>
            <?php if (!empty($h['notas'])): ?><p class="text-[12px] text-secondary"><?= s((string)$h['notas']) ?></p><?php endif; ?>
            <p class="text-[10px] text-secondary mt-0.5"><?= s(date('d M Y H:i', strtotime((string)$h['created_at']))) ?> · <?= s((string)($h['user_name'] ?? 'Sistema')) ?></p>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>

  <?php elseif ($activeTab === 'vinculados'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3">Expedientes vinculados</h3>
      <?php
        $stLinked = $pdo->prepare("SELECT e.id, e.code, e.titulo, e.operacion_tipo, e.estado, e.current_phase, c.name AS client_name
                                     FROM mod_docuinmo_expedientes e
                                     INNER JOIN clients c ON c.id = e.client_id
                                     WHERE e.client_id = ? AND e.id <> ?
                                     ORDER BY e.created_at DESC LIMIT 10");
        $stLinked->execute([(int)$exp['client_id'], (int)$id]);
        $linked = $stLinked->fetchAll(PDO::FETCH_ASSOC) ?: [];
      ?>
      <ul class="space-y-2">
        <?php foreach ($linked as $lk): ?>
          <li class="flex items-center justify-between border border-secondary/10 rounded-md px-3 py-2 hover:border-tertiary/30 cursor-pointer"
              hx-get="router.php?view=docuinmo_expediente&id=<?= (int)$lk['id'] ?>" hx-target="#main-content" hx-push-url="true">
            <div>
              <p class="font-mono text-[11px] font-bold text-tertiary"><?= s(di_expediente_code($lk)) ?></p>
              <p class="text-[12px] text-primary"><?= s((string)$lk['client_name']) ?> · <?= s(di_all_operation_types($pdo)[$lk['operacion_tipo']] ?? (string)$lk['operacion_tipo']) ?></p>
            </div>
            <span data-ds-component="badge" data-ds-accent="<?= s($statusTone((string)$lk['estado'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($statusTone((string)$lk['estado']), 'soft', 'xs')) ?>"><?= s((string)$lk['estado']) ?></span>
          </li>
        <?php endforeach; if (!$linked): ?>
          <li class="text-secondary text-[12px] text-center py-6">El cliente no tiene otros expedientes registrados.</li>
        <?php endif; ?>
      </ul>
    </section>

  <?php elseif ($activeTab === 'financiero'): ?>
    <?php
      $precio    = (float)($exp['property_price'] ?? 0);
      $comisionP = (float)($exp['commission_percent'] ?? 0);
      $comisionF = (float)($exp['commission_fixed'] ?? 0);
      $comisionTotal = $comisionF > 0 ? $comisionF : ($precio * $comisionP / 100);
      $itp       = $precio * 0.07;
      $notaria   = max(600, $precio * 0.004);
      $registro  = max(400, $precio * 0.0025);
      $gastos    = $itp + $notaria + $registro;
      $arras     = (float)($exp['arras_amount'] ?? 0);
      $financiable = max(0, $precio - $arras);
    ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
      <article class="bg-surface rounded-xl border border-secondary/10 p-5">
        <h4 class="font-bold text-primary mb-2 flex items-center gap-2"><i data-lucide="calculator" class="w-4 h-4 text-tertiary"></i> Simulador financiero</h4>
        <dl class="text-[13px] space-y-2">
          <div class="flex justify-between"><dt class="text-secondary">Precio inmueble</dt><dd class="font-semibold text-primary"><?= number_format($precio, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Comisión inmobiliaria</dt><dd class="font-semibold text-emerald-700"><?= number_format($comisionTotal, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">ITP (estimado 7%)</dt><dd class="text-primary"><?= number_format($itp, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Notaría (estimado)</dt><dd class="text-primary"><?= number_format($notaria, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Registro (estimado)</dt><dd class="text-primary"><?= number_format($registro, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between border-t border-secondary/10 pt-2 mt-2"><dt class="text-primary font-bold">Gastos totales</dt><dd class="font-bold text-rose-600"><?= number_format($gastos, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Importe arras</dt><dd class="text-primary"><?= number_format($arras, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Pendiente financiar</dt><dd class="font-bold text-tertiary"><?= number_format($financiable, 0, ',', '.') ?> €</dd></div>
        </dl>
      </article>

      <article class="bg-surface rounded-xl border border-secondary/10 p-5">
        <h4 class="font-bold text-primary mb-2 flex items-center gap-2"><i data-lucide="bar-chart-3" class="w-4 h-4 text-tertiary"></i> Distribución</h4>
        <div
          data-crm-chart="echarts"
          data-chart-config='<?= s(json_encode([
            'chart'  => ['type' => 'donut'],
            'series' => [$precio, $comisionTotal, $itp, $notaria + $registro],
            'labels' => ['Precio inmueble','Comisión','ITP','Gastos jurídicos'],
            'legend' => ['position' => 'bottom'],
          ], JSON_UNESCAPED_UNICODE)) ?>'
          style="min-height:280px"
        ></div>
      </article>
    </div>

  <?php elseif ($activeTab === 'notificaciones'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3">Notificaciones recientes</h3>
      <ul class="space-y-2" data-auto-animate="1">
        <?php foreach ($notas as $n):
          $cls = $n['tipo'] === 'alerta' ? 'bg-amber-500/5 border-amber-500/20' : 'border-secondary/10';
        ?>
          <li class="border <?= $cls ?> rounded-lg p-3 flex items-start gap-2">
            <i data-lucide="<?= $n['tipo'] === 'alerta' ? 'alert-triangle' : 'bell' ?>" class="w-4 h-4 text-tertiary mt-0.5"></i>
            <div class="flex-1 min-w-0">
              <p class="text-[13px] text-primary"><?= s((string)$n['body']) ?></p>
              <p class="text-[10px] text-secondary mt-0.5"><?= s(date('d M Y H:i', strtotime((string)$n['created_at']))) ?> · <?= s((string)($n['user_name'] ?? 'Sistema')) ?></p>
            </div>
          </li>
        <?php endforeach; if (!$notas): ?>
          <li class="text-secondary text-[12px] text-center py-6">Sin notificaciones registradas.</li>
        <?php endif; ?>
      </ul>
    </section>

  <?php elseif ($activeTab === 'historial'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3">Historial de cambios de fase</h3>
      <ol class="relative border-l border-secondary/20 ml-2 space-y-5">
        <?php foreach ($historial as $h): ?>
          <li class="ml-4">
            <span class="absolute -left-1.5 mt-1.5 w-3 h-3 rounded-full bg-tertiary"></span>
            <p class="text-[13px] text-primary font-semibold">
              <?= !empty($h['from_phase']) ? s((string)$h['from_phase']) . ' → ' . s((string)$h['to_phase']) : 'Apertura en ' . s((string)$h['to_phase']) ?>
            </p>
            <?php if (!empty($h['notas'])): ?><p class="text-[12px] text-secondary"><?= s((string)$h['notas']) ?></p><?php endif; ?>
            <p class="text-[10px] text-secondary mt-0.5"><?= s(date('d M Y H:i', strtotime((string)$h['created_at']))) ?> · <?= s((string)($h['user_name'] ?? 'Sistema')) ?></p>
          </li>
        <?php endforeach; if (!$historial): ?>
          <li class="text-secondary text-[12px] text-center py-6">Sin movimientos registrados.</li>
        <?php endif; ?>
      </ol>
    </section>

  <?php endif; ?>

  </div>

</div>

<!-- Modal: Cambiar fase -->
<div id="di-advance-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"
     hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
  <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
  <div class="core-pines-modal__viewport">
  <section role="dialog" aria-modal="true" aria-labelledby="di-advance-modal-title" tabindex="-1"
           data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
    <header class="core-pines-modal__header">
      <h3 id="di-advance-modal-title" class="core-pines-modal__title">Cambiar de fase</h3>
      <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close">&times;</button>
    </header>
    <form hx-post="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&action=advance_phase" hx-target="#main-content" class="di-form">
    <div class="core-pines-modal__body">
    <?php if (!$canAdvance): ?>
      <div class="bg-amber-500/10 border border-amber-500/20 rounded-md px-3 py-2 mb-3 text-[12px] text-amber-800 space-y-1">
        <p><strong><?= (int)$pendingRequired ?></strong> ítems obligatorios sin validar en la fase actual — <strong>no podrás avanzar</strong> hasta completarlos (retroceder sí está permitido):</p>
        <ul class="list-disc list-inside space-y-0.5">
          <?php foreach (array_slice($pendingRequiredLabels, 0, 5) as $pl): ?>
            <li class="truncate"><?= s($pl) ?></li>
          <?php endforeach; ?>
          <?php if (count($pendingRequiredLabels) > 5): ?><li>… y <?= count($pendingRequiredLabels) - 5 ?> más</li><?php endif; ?>
        </ul>
        <a hx-get="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=checklist" hx-target="#main-content" hx-push-url="true"
           class="inline-flex items-center gap-1 text-tertiary cursor-pointer hover:underline font-semibold">
          Ir al checklist <i data-lucide="arrow-right" class="w-3 h-3"></i>
        </a>
      </div>
    <?php endif; ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Fase destino</span>
        <select id="di-advance-phase" name="current_phase" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
          <?php $nextIdx = $phaseIdx + 1; foreach ($phases as $idxP => $p):
              $marker = $idxP < $phaseIdx ? '← ' : ($idxP === $phaseIdx ? '● ' : ($idxP === $nextIdx ? '→ ' : ''));
          ?>
            <option value="<?= s((string)$p['slug']) ?>" <?= $idxP === $nextIdx ? 'selected' : '' ?> <?= $idxP === $phaseIdx ? 'disabled' : '' ?>><?= s($marker . (string)$p['label']) ?><?= $idxP === $phaseIdx ? ' (actual)' : '' ?></option>
          <?php endforeach; ?>
          <?php $genPhases = di_generic_phases($pdo, true); if ($genPhases): ?>
            <optgroup label="Fases genéricas del kanban">
              <?php foreach ($genPhases as $gp): ?>
                <option value="<?= s((string)$gp['slug']) ?>" <?= (string)$gp['slug'] === (string)$exp['current_phase'] ? 'disabled' : '' ?>><?= s((string)$gp['label']) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endif; ?>
        </select>
      </label>
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Notas (opcional)</span><textarea name="notas" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-1"></textarea></label>
    </div>
    <footer class="core-pines-modal__footer">
      <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Cancelar</button>
      <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> core-pines-modal__primary-action">Confirmar cambio</button>
    </footer>
    </form>
  </section>
  </div>
</div>

<script data-fragment-script="docuinmo-expediente-init">
(function () {
  var root = document.querySelector('[data-module-root="docuinmo"]');
  if (!root) return;
  var scope = root.parentNode || document;
  if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(scope);
  if (window.CorePines && typeof window.CorePines.mountModals === 'function') window.CorePines.mountModals(scope);
})();
</script>
<?php
} catch (Throwable $e) {
    restore_error_handler();
    http_response_code(200);
    ?>
    <div class="bg-red-500/10 border border-red-500/30 rounded-xl p-5 space-y-2 max-w-3xl">
      <p class="text-sm font-bold text-red-700 flex items-center gap-2">
        <i data-lucide="alert-octagon" class="w-4 h-4"></i>
        DocuInmo · expediente · error inesperado
      </p>
      <p class="text-[12px] text-red-700"><?= s($e->getMessage()) ?></p>
      <pre class="text-[10px] text-red-600 whitespace-pre-wrap bg-red-500/5 p-2 rounded overflow-x-auto"><?= s($e->getFile() . ':' . (int)$e->getLine() . "\n" . $e->getTraceAsString()) ?></pre>
    </div>
    <?php
}
restore_error_handler();
?>
