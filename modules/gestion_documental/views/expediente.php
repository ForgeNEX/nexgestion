<?php
/**
 * Gestión Documental · Detalle de expediente (15 pestañas).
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
    FROM mod_gestdoc_expedientes e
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

$expCode    = gd_expediente_code($exp);
$opType     = (string)$exp['operacion_tipo'];
$opTypeLbl  = gd_all_operation_types($pdo)[$opType] ?? $opType;
$phases     = gd_phases_for($pdo, $opType);
$visibleTabs = gd_get_tabs_visible($pdo);

$activeTab = trim((string)($_GET['tab'] ?? 'dashboard'));
$validTabs = array_keys(gd_tab_definitions());
if (!in_array($activeTab, $validTabs, true)) $activeTab = 'dashboard';

// Items checklist
$stItems = $pdo->prepare("SELECT * FROM mod_gestdoc_expediente_items WHERE expediente_id = ? ORDER BY phase ASC, orden ASC, id ASC");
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
$stHist = $pdo->prepare("SELECT h.*, u.name AS user_name FROM mod_gestdoc_phase_history h LEFT JOIN users u ON u.id = h.changed_by_user_id WHERE h.expediente_id = ? ORDER BY h.created_at DESC, h.id DESC");
$stHist->execute([$id]);
$historial = $stHist->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Visitas
$stVis = $pdo->prepare("SELECT * FROM mod_gestdoc_visitas WHERE expediente_id = ? ORDER BY visit_date DESC, id DESC");
$stVis->execute([$id]);
$visitas = $stVis->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Firmas
$stSig = $pdo->prepare("SELECT * FROM mod_gestdoc_firmas WHERE expediente_id = ? ORDER BY created_at DESC");
$stSig->execute([$id]);
$firmas = $stSig->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Notas/alertas
$stNot = $pdo->prepare("SELECT n.*, u.name AS user_name FROM mod_gestdoc_notas n LEFT JOIN users u ON u.id = n.autor_user_id WHERE n.expediente_id = ? ORDER BY n.created_at DESC");
$stNot->execute([$id]);
$notas = $stNot->fetchAll(PDO::FETCH_ASSOC) ?: [];
$alertas = array_values(array_filter($notas, fn($n) => $n['tipo'] === 'alerta'));

// Custom fields
$stCF = $pdo->prepare("SELECT cf.*, cv.valor FROM mod_gestdoc_custom_fields cf LEFT JOIN mod_gestdoc_custom_values cv ON cv.custom_field_id = cf.id AND cv.expediente_id = ? WHERE cf.visible = 1 ORDER BY cf.seccion, cf.orden");
$stCF->execute([$id]);
$customFields = $stCF->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Users
$users = $pdo->query('SELECT id, name FROM users ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Documentos (core_media) vinculados a cada ítem del checklist
$mediaByItem = [];
try {
    $stML = $pdo->prepare("SELECT l.expediente_item_id, m.id AS media_id, m.file_name, m.created_at AS media_created
                           FROM mod_gestdoc_item_media_links l
                           INNER JOIN core_media m ON m.id = l.media_id
                           INNER JOIN mod_gestdoc_expediente_items i ON i.id = l.expediente_item_id
                           WHERE i.expediente_id = ?
                           ORDER BY m.created_at DESC, m.id DESC");
    $stML->execute([$id]);
    foreach (($stML->fetchAll(PDO::FETCH_ASSOC) ?: []) as $ml) {
        $mediaByItem[(int)$ml['expediente_item_id']][] = $ml;
    }
} catch (Throwable $e) { /* core_media no disponible */ }

// Sections visibility (resumen tab uses these)
$stSec = $pdo->query('SELECT * FROM mod_gestdoc_sections WHERE visible = 1 ORDER BY orden ASC, id ASC');
$sections = $stSec->fetchAll(PDO::FETCH_ASSOC) ?: [];

$canAdvance = $pendingRequired === 0;

// Phase index for stepper
$phaseIdx = -1;
foreach ($phases as $idxP => $p) { if ((string)$p['slug'] === (string)$exp['current_phase']) { $phaseIdx = $idxP; break; } }
?>
<div data-module-root="gestdoc" class="space-y-4">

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
      <button hx-get="router.php?view=gestdoc_panel" hx-target="#main-content" hx-push-url="true"
              class="h-9 w-9 rounded-lg bg-neutral border border-secondary/20 text-secondary grid place-items-center hover:bg-tertiary/10 hover:text-tertiary">
        <i data-lucide="arrow-left" class="w-4 h-4"></i>
      </button>
      <div class="flex-1 min-w-[260px]">
        <div class="flex items-center gap-2 flex-wrap">
          <span class="font-mono text-xl font-bold text-primary"><?= s($expCode) ?></span>
          <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border <?= gd_status_classes((string)$exp['estado']) ?>"><?= s((string)$exp['estado']) ?></span>
          <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-secondary/10 text-secondary"><?= s($opTypeLbl) ?></span>
          <?php if (!empty($exp['operation_size']) && $exp['operation_size'] !== 'INDIVIDUAL'): ?>
            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-violet-500/10 text-violet-700"><?= s((string)$exp['operation_size']) ?></span>
          <?php endif; ?>
        </div>
        <p class="text-[12px] text-secondary mt-1">
          <?= s((string)$exp['client_name']) ?>
          <?php if (!empty($exp['asunto_ubicacion'])): ?>
            · <?= s((string)$exp['asunto_ubicacion']) ?>
          <?php endif; ?>
          <?php if (!empty($exp['asunto_localidad'])): ?>
            , <?= s((string)$exp['asunto_localidad']) ?>
          <?php endif; ?>
        </p>
      </div>
      <div class="flex items-center gap-2 flex-wrap">
        <!-- Estado del expediente (guarda al cambiar) -->
        <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&action=update_expediente_status"
              hx-target="#main-content" hx-trigger="change" class="flex items-center">
          <input type="hidden" name="id" value="<?= (int)$id ?>">
          <select name="estado" title="Estado del expediente"
                  class="text-[12px] font-semibold rounded-md border px-2 py-1.5 bg-surface cursor-pointer <?= gd_status_classes((string)$exp['estado']) ?>">
            <?php foreach (['ACTIVO','PAUSADO','BLOQUEADO','COMPLETADO'] as $st): ?>
              <option value="<?= s($st) ?>" <?= (string)$exp['estado'] === $st ? 'selected' : '' ?>><?= s($st) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
        <?php if (!in_array((string)$exp['estado'], ['COMPLETADO'], true)): ?>
          <button type="button"
                  onclick="document.getElementById('gd-advance-modal')?.classList.remove('hidden')"
                  data-motion-pop="1"
                  class="relative inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold shadow-xs <?= !$canAdvance ? 'opacity-60' : '' ?>">
            <i data-lucide="arrow-right" class="w-4 h-4"></i> Cambiar fase
            <?php if (!$canAdvance): ?>
              <span class="absolute -top-1.5 -right-1.5 bg-rose-500 text-white text-[10px] w-5 h-5 rounded-full flex items-center justify-center border-2 border-white" title="Ítems obligatorios pendientes en la fase actual"><?= (int)$pendingRequired ?></span>
            <?php endif; ?>
          </button>
        <?php endif; ?>
        <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&action=delete_expediente"
              hx-target="#main-content"
              hx-confirm="¿Eliminar definitivamente el expediente <?= s($expCode) ?>? Se borrarán su checklist, visitas, firmas, notas e historial.">
          <input type="hidden" name="id" value="<?= (int)$id ?>">
          <button type="submit" title="Eliminar expediente"
                  class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-rose-500/30 text-rose-600 hover:bg-rose-500/10 text-[12px]">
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
        <a hx-get="router.php?view=gestdoc_ajustes" hx-target="#main-content" hx-push-url="true" class="text-tertiary cursor-pointer hover:underline">Configúralas en Ajustes</a>.
      </p>
    <?php elseif ($phaseIdx < 0): ?>
      <p class="text-[11px] text-amber-700 bg-amber-500/10 border border-amber-500/20 rounded-md px-3 py-1.5 mb-2 inline-flex items-center gap-1.5">
        <i data-lucide="info" class="w-3.5 h-3.5"></i>
        Fase actual: <strong><?= s(gd_phase_label($pdo, $opType, (string)$exp['current_phase'])) ?></strong> (fase genérica del kanban, fuera del flujo <?= s($opTypeLbl) ?>)
      </p>
    <?php endif; ?>
    <ol class="flex items-stretch gap-2 min-w-max">
      <?php foreach ($phases as $idxP => $p):
            $palette = gd_phase_color_palette((string)$p['color']);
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
      <?php foreach (gd_tab_definitions() as $tabKey => $def):
            if (!in_array($tabKey, $visibleTabs, true)) continue;
            $isAct = $activeTab === $tabKey;
      ?>
        <button type="button"
                hx-get="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=<?= s($tabKey) ?>"
                hx-target="#main-content" hx-push-url="true"
                class="inline-flex items-center gap-1.5 px-3 py-2 text-[12px] font-semibold border-b-2 -mb-px transition-colors <?= $isAct ? 'border-tertiary text-tertiary' : 'border-transparent text-secondary hover:text-primary' ?>">
          <i data-lucide="<?= s($def['icon']) ?>" class="w-3.5 h-3.5"></i>
          <?= s($def['label']) ?>
        </button>
      <?php endforeach; ?>
    </div>
  </nav>

  <!-- ────────────────────────────── TAB CONTENT ─────────────────────────────── -->
  <div data-auto-animate="1">

  <?php if ($activeTab === 'dashboard'): ?>
    <?php $currPhaseLbl = gd_phase_label($pdo, $opType, (string)$exp['current_phase']); ?>
    <article class="bg-surface rounded-xl border border-secondary/10 p-4 flex items-center justify-between gap-3">
      <div>
        <p class="text-[12px] text-secondary"><?= s($opTypeLbl) ?> · <?= s($expCode) ?></p>
        <p class="text-2xl font-bold text-primary mt-1 flex items-center gap-2">
          <i data-lucide="folder-open" class="w-5 h-5 text-tertiary"></i>
          <?= s((string)($exp['asunto_ubicacion'] ?: $exp['client_name'])) ?>
          <span class="text-[10px] px-2 py-0.5 rounded-full <?= gd_status_classes((string)$exp['estado']) ?>"><?= s((string)$exp['estado']) ?></span>
        </p>
      </div>
      <?php if (!empty($exp['asunto_valor'])): ?>
        <span class="text-2xl font-bold text-primary"><?= number_format((float)$exp['asunto_valor'], 0, ',', '.') ?> €</span>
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
          <?php elseif (!empty($exp['commission_percent']) && !empty($exp['asunto_valor'])): ?>
            <?= number_format(((float)$exp['asunto_valor'] * (float)$exp['commission_percent']) / 100, 0, ',', '.') ?> €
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
          <?php if (!empty($exp['anticipo_deadline'])): ?>
            <li class="flex items-center justify-between border-b border-secondary/5 pb-1.5">
              <span class="text-primary">Vencimiento anticipo</span>
              <span class="font-bold text-rose-600"><?= s(date('d M Y', strtotime((string)$exp['anticipo_deadline']))) ?></span>
            </li>
          <?php endif; ?>
          <?php if (!empty($exp['formalizacion_fecha'])): ?>
            <li class="flex items-center justify-between border-b border-secondary/5 pb-1.5">
              <span class="text-primary">Próxima formalización</span>
              <span class="font-bold text-blue-600"><?= s(date('d M Y', strtotime((string)$exp['formalizacion_fecha']))) ?></span>
            </li>
          <?php endif; ?>
          <?php if (!$exp['exclusivity_end'] && !$exp['anticipo_deadline'] && !$exp['formalizacion_fecha']): ?>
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
        <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist&action=sync_template_items"
              hx-target="#main-content" class="inline-flex">
          <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
          <button type="submit" title="Añade los ítems de la plantilla del tipo de operación que falten en este expediente"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-tertiary/40 text-tertiary text-[11px] font-semibold hover:bg-tertiary/10">
            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sincronizar con plantilla
          </button>
        </form>
      </div>
      <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist&action=create_check_item"
            hx-target="#main-content"
            class="gd-form grid grid-cols-1 md:grid-cols-5 gap-2 items-end">
        <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-2">
          <span class="label-mono text-secondary">Nuevo ítem</span>
          <input type="text" name="item_label" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1">
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
          <span class="label-mono text-secondary">Fase</span>
          <select name="phase" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <?php foreach ($phases as $p): ?>
              <option value="<?= s((string)$p['slug']) ?>" <?= (string)$p['slug'] === (string)$exp['current_phase'] ? 'selected' : '' ?>><?= s((string)$p['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
          <span class="label-mono text-secondary">Vencimiento</span>
          <input type="text" name="vencimiento_at" data-core-datepicker data-core-datepicker-placeholder="Vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1">
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-2">
          <input type="hidden" name="obligatorio" value="0">
          <input type="checkbox" name="obligatorio" value="1" checked class="w-4 h-4 rounded border-secondary/30">
          Obligatorio
        </label>
        <button type="submit" class="md:col-span-5 md:w-fit md:ml-auto inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">
          <i data-lucide="plus" class="w-4 h-4"></i> Añadir ítem
        </button>
      </form>
    </section>

    <?php foreach ($phases as $p):
        $phItems = $itemsByPhase[(string)$p['slug']] ?? [];
        if (!$phItems) continue;
        $palette   = gd_phase_color_palette((string)$p['color']);
        $isCurrentPhase = (string)$p['slug'] === (string)$exp['current_phase'];
        $phDone    = count(array_filter($phItems, fn($x) => $x['estado_item'] === 'validado'));
        $phOblig   = count(array_filter($phItems, fn($x) => (int)$x['obligatorio'] === 1 && $x['estado_item'] !== 'validado'));
    ?>
      <section class="bg-surface rounded-xl border <?= $isCurrentPhase ? 'border-tertiary/40 ring-1 ring-tertiary/10' : 'border-secondary/10' ?> overflow-hidden mt-3">
        <header class="px-4 py-2.5 border-b border-secondary/10 flex items-center justify-between gap-2 flex-wrap bg-neutral/30">
          <p class="text-[12px] font-bold text-primary flex items-center gap-2">
            <span class="w-2 h-2 rounded-full <?= $palette['bar'] ?>"></span>
            <?= s((string)$p['label']) ?>
            <?php if ($isCurrentPhase): ?><span class="text-[9px] uppercase tracking-wider text-tertiary bg-tertiary/10 px-1.5 py-0.5 rounded-full">Fase actual</span><?php endif; ?>
          </p>
          <span class="flex items-center gap-1.5">
            <?php if ($phOblig > 0): ?>
              <span class="text-[10px] px-2 py-0.5 rounded-full bg-rose-500/10 text-rose-600 font-semibold" title="Obligatorios sin validar: bloquean el avance de fase"><?= $phOblig ?> oblig. pendientes</span>
            <?php endif; ?>
            <span class="text-[10px] px-2 py-0.5 rounded-full <?= $palette['chip'] ?>"><?= $phDone ?>/<?= count($phItems) ?> validados</span>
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
                <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist&action=toggle_check_item" hx-target="#main-content" class="shrink-0">
                  <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                  <input type="hidden" name="estado_item" value="<?= $done ? 'pendiente' : 'validado' ?>">
                  <button type="submit" title="<?= $done ? 'Marcar como pendiente' : 'Marcar como validado' ?>"
                          class="h-7 w-7 rounded-full border-2 <?= $done ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-secondary/30 text-transparent hover:border-tertiary' ?> grid place-items-center">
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
                    <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist&action=toggle_check_item"
                          hx-target="#main-content" hx-trigger="change" class="inline-flex items-center gap-1.5">
                      <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                      <i data-lucide="clock" class="w-3 h-3 <?= $vencido ? 'text-rose-600' : 'text-secondary' ?>"></i>
                      <input type="text" name="vencimiento_at" data-core-datepicker data-core-datepicker-placeholder="Vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"
                             value="<?= s($it['vencimiento_at'] ? date('Y-m-d', strtotime((string)$it['vencimiento_at'])) : '') ?>"
                             title="Fecha de vencimiento (aparece en el calendario)"
                             class="bg-transparent border border-secondary/15 rounded px-1.5 py-0.5 text-[11px] <?= $vencido ? 'text-rose-600 font-semibold border-rose-400/40' : 'text-secondary' ?>">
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
                            <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist&action=detach_media_from_item"
                                  hx-target="#main-content" hx-confirm="¿Desvincular «<?= s((string)$doc['file_name']) ?>» de este ítem?" class="inline-flex shrink-0">
                              <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                              <input type="hidden" name="media_id" value="<?= (int)$doc['media_id'] ?>">
                              <button type="submit" title="Desvincular" class="text-secondary hover:text-rose-600 p-0.5">
                                <i data-lucide="x" class="w-3 h-3"></i>
                              </button>
                            </form>
                          </div>
                        <?php endforeach; ?>
                        <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist&action=item_media_add"
                              hx-target="#main-content" class="gd-form flex items-center gap-1.5">
                          <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                          <input type="text" name="file_name" required placeholder="nombre_documento.pdf"
                                 class="flex-1 bg-surface border border-secondary/20 rounded px-2 py-1 text-[11px]">
                          <button type="submit" class="px-2 py-1 rounded bg-tertiary text-white text-[10px] font-semibold shrink-0">Adjuntar</button>
                        </form>
                      </div>
                    </details>
                  </div>
                </div>
                <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist&action=delete_check_item" hx-target="#main-content"
                      hx-confirm="¿Eliminar este ítem del checklist?" class="shrink-0">
                  <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                  <button type="submit" title="Eliminar ítem" class="opacity-60 hover:opacity-100 text-rose-600 hover:text-rose-700 p-1">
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
            <h4 class="font-bold text-primary flex items-center gap-2"><i data-lucide="folder-open" class="w-4 h-4 text-tertiary"></i> Datos del asunto</h4>
          </div>
          <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="gd-form grid grid-cols-2 gap-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <input type="hidden" name="_section" value="asunto">
            <label class="col-span-2 block"><span class="label-mono text-[10px] text-secondary">Ubicación / referencia</span><input name="asunto_ubicacion" value="<?= s((string)$exp['asunto_ubicacion']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Localidad</span><input name="asunto_localidad" value="<?= s((string)$exp['asunto_localidad']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Ref. externa</span><input name="asunto_ref" value="<?= s((string)$exp['asunto_ref']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Importe (€)</span><input type="number" name="asunto_valor" value="<?= s((string)$exp['asunto_valor']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <button type="submit" class="col-span-2 ml-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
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
          <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="gd-form grid grid-cols-2 gap-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <label class="block"><span class="label-mono text-[10px] text-secondary">Comisión %</span><input type="number" step="0.01" name="commission_percent" value="<?= s((string)$exp['commission_percent']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Importe fijo (€)</span><input type="number" name="commission_fixed" value="<?= s((string)$exp['commission_fixed']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="col-span-2 inline-flex items-center gap-3 mt-1">
              <input type="hidden" name="commission_invoiced" value="0">
              <input type="hidden" name="commission_paid" value="0">
              <span class="inline-flex items-center gap-1 text-[12px] text-secondary"><input type="checkbox" name="commission_invoiced" value="1" <?= !empty($exp['commission_invoiced']) ? 'checked' : '' ?>> Facturado</span>
              <span class="inline-flex items-center gap-1 text-[12px] text-secondary"><input type="checkbox" name="commission_paid" value="1" <?= !empty($exp['commission_paid']) ? 'checked' : '' ?>> Cobrado</span>
            </label>
            <button type="submit" class="col-span-2 ml-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('anticipo')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="pen-square" class="w-4 h-4 text-tertiary"></i> Anticipo y formalización</h4>
          <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="gd-form grid grid-cols-2 gap-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <label class="block"><span class="label-mono text-[10px] text-secondary">Importe anticipo (€)</span><input type="number" name="anticipo_amount" value="<?= s((string)$exp['anticipo_amount']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Vencimiento</span><input type="text" name="anticipo_deadline" value="<?= s($exp['anticipo_deadline'] ? date('Y-m-d', strtotime((string)$exp['anticipo_deadline'])) : '') ?>" data-core-datepicker data-core-datepicker-placeholder="Vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="col-span-2 block"><span class="label-mono text-[10px] text-secondary">Responsable de formalización</span><input name="formalizacion_responsable" value="<?= s((string)$exp['formalizacion_responsable']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="col-span-2 block"><span class="label-mono text-[10px] text-secondary">Lugar de formalización</span><input name="formalizacion_lugar" value="<?= s((string)$exp['formalizacion_lugar']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Fecha de formalización</span><input type="text" name="formalizacion_fecha" value="<?= s($exp['formalizacion_fecha'] ? date('Y-m-d', strtotime((string)$exp['formalizacion_fecha'])) : '') ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha de formalización" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <button type="submit" class="col-span-2 ml-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('exclusividad')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="shield" class="w-4 h-4 text-tertiary"></i> Exclusividad</h4>
          <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="gd-form grid grid-cols-2 gap-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <label class="block"><span class="label-mono text-[10px] text-secondary">Inicio</span><input type="text" name="exclusivity_start" value="<?= s($exp['exclusivity_start'] ? date('Y-m-d', strtotime((string)$exp['exclusivity_start'])) : '') ?>" data-core-datepicker data-core-datepicker-placeholder="Inicio" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Fin</span><input type="text" name="exclusivity_end" value="<?= s($exp['exclusivity_end'] ? date('Y-m-d', strtotime((string)$exp['exclusivity_end'])) : '') ?>" data-core-datepicker data-core-datepicker-placeholder="Fin" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Meses</span><input type="number" name="exclusivity_months" min="0" value="<?= s((string)$exp['exclusivity_months']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <button type="submit" class="col-span-2 ml-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('valoracion')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="trending-up" class="w-4 h-4 text-tertiary"></i> Valoración estimada</h4>
          <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="gd-form space-y-3 text-[13px]">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <label class="block"><span class="label-mono text-[10px] text-secondary">Precio estimado (€)</span><input type="number" name="valuation_estimated" value="<?= s((string)$exp['valuation_estimated']) ?>" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"></label>
            <label class="block"><span class="label-mono text-[10px] text-secondary">Notas / comparables</span><textarea name="valuation_notes" rows="4" class="mt-1 w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20"><?= s((string)$exp['valuation_notes']) ?></textarea></label>
            <button type="submit" class="ml-auto block inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold"><i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar</button>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($customFields): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5 lg:col-span-2">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-3"><i data-lucide="puzzle" class="w-4 h-4 text-tertiary"></i> Campos personalizados</h4>
          <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=resumen&action=custom_value_save"
                hx-target="#main-content" class="gd-form">
            <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-[13px]">
              <?php foreach ($customFields as $cf):
                  $cfId  = (int)$cf['id'];
                  $cfVal = (string)($cf['valor'] ?? '');
              ?>
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
                  <span class="text-[10px] label-mono text-secondary uppercase"><?= s((string)$cf['field_label']) ?><?= !empty($cf['requerido']) ? ' *' : '' ?></span>
                  <?php if ($cf['field_type'] === 'select'):
                      $opts = array_filter(array_map('trim', explode(',', (string)($cf['opciones'] ?? ''))));
                  ?>
                    <select name="cf[<?= $cfId ?>]" class="mt-1 w-full bg-surface border border-secondary/20 rounded px-2 py-1.5">
                      <option value="">—</option>
                      <?php foreach ($opts as $opt): ?>
                        <option value="<?= s($opt) ?>" <?= $cfVal === $opt ? 'selected' : '' ?>><?= s($opt) ?></option>
                      <?php endforeach; ?>
                    </select>
                  <?php elseif ($cf['field_type'] === 'textarea'): ?>
                    <textarea name="cf[<?= $cfId ?>]" rows="2" class="mt-1 w-full bg-surface border border-secondary/20 rounded px-2 py-1.5"><?= s($cfVal) ?></textarea>
                  <?php elseif ($cf['field_type'] === 'checkbox'): ?>
                    <span class="mt-1 block">
                      <input type="hidden" name="cf[<?= $cfId ?>]" value="">
                      <input type="checkbox" name="cf[<?= $cfId ?>]" value="1" <?= $cfVal === '1' ? 'checked' : '' ?> class="w-4 h-4 rounded border-secondary/30">
                    </span>
                  <?php else:
                      $inputType = match ((string)$cf['field_type']) {
                          'number' => 'number', 'date' => 'date', 'url' => 'url',
                          'email' => 'email', 'phone' => 'tel', default => 'text',
                      };
                  ?>
                    <input type="<?= s($inputType) ?>" name="cf[<?= $cfId ?>]" value="<?= s($cfVal) ?>"
                           class="mt-1 w-full bg-surface border border-secondary/20 rounded px-2 py-1.5">
                  <?php endif; ?>
                </label>
              <?php endforeach; ?>
            </div>
            <div class="flex justify-end mt-3">
              <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold">
                <i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar campos
              </button>
            </div>
          </form>
        </article>
      <?php endif; ?>

      <?php if ($isSecVisible('notas')): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-5 lg:col-span-2">
          <h4 class="font-bold text-primary flex items-center gap-2 mb-2"><i data-lucide="sticky-note" class="w-4 h-4 text-tertiary"></i> Notas</h4>
          <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=resumen&action=update_expediente" hx-target="#main-content" class="gd-form space-y-2">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <textarea name="notas" rows="3" placeholder="Observaciones libres del expediente…"
                      class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"><?= s((string)$exp['notas']) ?></textarea>
            <button type="submit" class="ml-auto block px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold">Guardar notas</button>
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
      <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=visitas&action=visita_save" hx-target="#main-content" class="gd-form grid grid-cols-1 md:grid-cols-5 gap-2 items-end mb-4">
        <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Fecha</span><input type="text" name="visit_date" required value="<?= s(date('Y-m-d')) ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="mt-1 w-full bg-neutral border border-secondary/20 rounded-md px-3 py-2 text-[13px]"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-2"><span class="label-mono text-secondary">Nombre visitante</span><input type="text" name="visitor_name" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Teléfono</span><input type="text" name="visitor_phone" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Interés</span>
          <select name="interest_level" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="LOW">Bajo</option>
            <option value="MID" selected>Medio</option>
            <option value="HIGH">Alto</option>
          </select>
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-5"><span class="label-mono text-secondary">Feedback</span><textarea name="feedback" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-1"></textarea></label>
        <button type="submit" class="md:col-span-5 md:w-fit md:ml-auto inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold"><i data-lucide="plus" class="w-4 h-4"></i> Registrar visita</button>
      </form>

      <div class="space-y-2" data-auto-animate="1">
        <?php foreach ($visitas as $v):
          $interestCls = $v['interest_level'] === 'HIGH' ? 'bg-emerald-500/15 text-emerald-700' : ($v['interest_level'] === 'MID' ? 'bg-blue-500/15 text-blue-700' : 'bg-secondary/10 text-secondary');
        ?>
          <article class="border border-secondary/10 rounded-lg p-3 flex gap-3 items-start hover:border-tertiary/30">
            <div class="w-9 h-9 rounded-full bg-blue-500/15 text-blue-600 grid place-items-center font-bold text-[13px]"><?= s(substr((string)$v['visitor_name'], 0, 1)) ?></div>
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2">
                <p class="font-semibold text-primary text-[13px]"><?= s((string)$v['visitor_name']) ?></p>
                <span class="text-[10px] px-2 py-0.5 rounded-full <?= $interestCls ?>">Interés <?= s((string)$v['interest_level']) ?></span>
                <span class="text-[10px] text-secondary ml-auto"><?= s(date('d M Y', strtotime((string)$v['visit_date']))) ?></span>
              </div>
              <?php if (!empty($v['feedback'])): ?>
                <p class="text-[12px] text-secondary italic mt-1">"<?= s((string)$v['feedback']) ?>"</p>
              <?php endif; ?>
              <?php if (!empty($v['visitor_phone'])): ?>
                <p class="text-[10px] text-secondary mt-0.5">Tel: <?= s((string)$v['visitor_phone']) ?></p>
              <?php endif; ?>
            </div>
            <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=visitas&action=visita_delete" hx-target="#main-content" hx-confirm="¿Eliminar visita?">
              <input type="hidden" name="visita_id" value="<?= (int)$v['id'] ?>">
              <button class="p-1 text-secondary hover:text-rose-600"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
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
      <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=firmas&action=firma_save" hx-target="#main-content" class="gd-form grid grid-cols-1 md:grid-cols-4 gap-2 items-end mb-4">
        <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-2"><span class="label-mono text-secondary">Nombre del documento</span><input type="text" name="document_name" required placeholder="p.ej. Contrato, Anticipo…" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Orden firma</span>
          <select name="signing_order" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="PARALLEL">En paralelo</option>
            <option value="SEQUENTIAL">Secuencial</option>
          </select>
        </label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Expira el</span><input type="text" name="expires_at" data-core-datepicker data-core-datepicker-placeholder="Expira el" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> md:col-span-4"><span class="label-mono text-secondary">Firmantes (Nombre &lt;email&gt;, rol — uno por línea)</span><textarea name="signers" rows="3" placeholder="Sofía García &lt;sofia@example.com&gt;, PARTE" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-1"></textarea></label>
        <button type="submit" class="md:col-span-4 md:w-fit md:ml-auto inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold"><i data-lucide="plus" class="w-4 h-4"></i> Añadir firma</button>
      </form>

      <div class="space-y-3" data-auto-animate="1">
        <?php foreach ($firmas as $f):
          $signers = json_decode((string)($f['signers_json'] ?? '[]'), true) ?: [];
          $statusCls = match ((string)$f['status']) {
              'COMPLETADO' => 'bg-emerald-500/15 text-emerald-700',
              'ENVIADO'    => 'bg-blue-500/15 text-blue-700',
              'RECHAZADO'  => 'bg-rose-500/15 text-rose-700',
              default      => 'bg-secondary/10 text-secondary',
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
              <span class="text-[10px] px-2 py-0.5 rounded-full <?= $statusCls ?>"><?= s((string)$f['status']) ?></span>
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
                    $btnCls = $toSt === 'COMPLETADO' ? 'border-emerald-500/40 text-emerald-700 hover:bg-emerald-500/10'
                            : ($toSt === 'RECHAZADO' ? 'border-rose-500/30 text-rose-600 hover:bg-rose-500/10'
                            : 'border-blue-500/40 text-blue-700 hover:bg-blue-500/10');
                ?>
                  <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=firmas&action=firma_save" hx-target="#main-content" class="inline-flex">
                    <input type="hidden" name="op" value="status">
                    <input type="hidden" name="firma_id" value="<?= (int)$f['id'] ?>">
                    <input type="hidden" name="status" value="<?= s($toSt) ?>">
                    <button type="submit" class="px-2 py-1 rounded border text-[10px] font-semibold <?= $btnCls ?>"><?= s($lbl) ?></button>
                  </form>
                <?php endforeach; ?>
              </div>
              <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=firmas&action=firma_delete" hx-target="#main-content" hx-confirm="¿Eliminar firma?">
                <input type="hidden" name="firma_id" value="<?= (int)$f['id'] ?>">
                <button class="text-rose-600 text-[11px] hover:text-rose-700">Eliminar</button>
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
            $phLabel = gd_phase_label($pdo, $opType, (string)$d['phase']);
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
                    <span class="inline-flex items-center gap-1 text-[10px] bg-neutral/40 border border-secondary/10 rounded px-1.5 py-0.5 text-primary">
                      <i data-lucide="paperclip" class="w-2.5 h-2.5 text-secondary"></i>
                      <?= s((string)$doc['file_name']) ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
            <button class="text-tertiary text-[11px] hover:underline shrink-0"
                    hx-get="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist" hx-target="#main-content" hx-push-url="true">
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
      <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=colaboradores&action=update_expediente" hx-target="#main-content" class="gd-form grid grid-cols-1 md:grid-cols-3 gap-3 text-[13px]">
        <input type="hidden" name="id" value="<?= (int)$id ?>">
        <label class="block"><span class="label-mono text-[10px] text-secondary">Comercial</span>
          <select name="responsable_comercial_user_id" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= (int)$u['id'] ?>" <?= (int)$exp['responsable_comercial_user_id'] === (int)$u['id'] ? 'selected' : '' ?>><?= s((string)$u['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="block"><span class="label-mono text-[10px] text-secondary">Responsable Firmas</span>
          <select name="responsable_firmas_user_id" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= (int)$u['id'] ?>" <?= (int)$exp['responsable_firmas_user_id'] === (int)$u['id'] ? 'selected' : '' ?>><?= s((string)$u['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="block"><span class="label-mono text-[10px] text-secondary">Responsable Marketing</span>
          <select name="responsable_marketing_user_id" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= (int)$u['id'] ?>" <?= (int)$exp['responsable_marketing_user_id'] === (int)$u['id'] ? 'selected' : '' ?>><?= s((string)$u['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="md:col-span-3 ml-auto inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold"><i data-lucide="save" class="w-4 h-4"></i> Guardar responsables</button>
      </form>
    </section>

  <?php elseif ($activeTab === 'galeria'): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3">Galería de medios</h3>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3" data-auto-animate="1">
        <?php
          $stMedia = $pdo->prepare("SELECT m.*, i.item_label FROM core_media m
                                    INNER JOIN mod_gestdoc_item_media_links l ON l.media_id = m.id
                                    INNER JOIN mod_gestdoc_expediente_items i ON i.id = l.expediente_item_id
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
      <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=alertas&action=nota_save" hx-target="#main-content" class="gd-form flex gap-2">
        <input type="hidden" name="expediente_id" value="<?= (int)$id ?>">
        <input type="hidden" name="tipo" value="alerta">
        <input type="text" name="body" required placeholder="Describe una alerta…" class="flex-1 bg-neutral border border-secondary/20 rounded-md px-3 py-2 text-[13px]">
        <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-amber-500 text-white text-[12px] font-semibold"><i data-lucide="alert-triangle" class="w-4 h-4"></i> Añadir alerta</button>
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
                                     FROM mod_gestdoc_expedientes e
                                     INNER JOIN clients c ON c.id = e.client_id
                                     WHERE e.client_id = ? AND e.id <> ?
                                     ORDER BY e.created_at DESC LIMIT 10");
        $stLinked->execute([(int)$exp['client_id'], (int)$id]);
        $linked = $stLinked->fetchAll(PDO::FETCH_ASSOC) ?: [];
      ?>
      <ul class="space-y-2">
        <?php foreach ($linked as $lk): ?>
          <li class="flex items-center justify-between border border-secondary/10 rounded-md px-3 py-2 hover:border-tertiary/30 cursor-pointer"
              hx-get="router.php?view=gestdoc_expediente&id=<?= (int)$lk['id'] ?>" hx-target="#main-content" hx-push-url="true">
            <div>
              <p class="font-mono text-[11px] font-bold text-tertiary"><?= s(gd_expediente_code($lk)) ?></p>
              <p class="text-[12px] text-primary"><?= s((string)$lk['client_name']) ?> · <?= s(gd_all_operation_types($pdo)[$lk['operacion_tipo']] ?? (string)$lk['operacion_tipo']) ?></p>
            </div>
            <span class="text-[10px] px-2 py-0.5 rounded-full <?= gd_status_classes((string)$lk['estado']) ?>"><?= s((string)$lk['estado']) ?></span>
          </li>
        <?php endforeach; if (!$linked): ?>
          <li class="text-secondary text-[12px] text-center py-6">El cliente no tiene otros expedientes registrados.</li>
        <?php endif; ?>
      </ul>
    </section>

  <?php elseif ($activeTab === 'financiero'): ?>
    <?php
      $importe   = (float)($exp['asunto_valor'] ?? 0);
      $comisionP = (float)($exp['commission_percent'] ?? 0);
      $comisionF = (float)($exp['commission_fixed'] ?? 0);
      $comisionTotal = $comisionF > 0 ? $comisionF : ($importe * $comisionP / 100);
      $impuestosEstimados = $importe * 0.07;
      $gestionEstimada    = max(600, $importe * 0.004);
      $gastos    = $impuestosEstimados + $gestionEstimada;
      $anticipo  = (float)($exp['anticipo_amount'] ?? 0);
      $pendiente = max(0, $importe - $anticipo);
    ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
      <article class="bg-surface rounded-xl border border-secondary/10 p-5">
        <h4 class="font-bold text-primary mb-2 flex items-center gap-2"><i data-lucide="calculator" class="w-4 h-4 text-tertiary"></i> Simulador financiero</h4>
        <dl class="text-[13px] space-y-2">
          <div class="flex justify-between"><dt class="text-secondary">Importe del asunto</dt><dd class="font-semibold text-primary"><?= number_format($importe, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Comisión</dt><dd class="font-semibold text-emerald-700"><?= number_format($comisionTotal, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Impuestos estimados (7%)</dt><dd class="text-primary"><?= number_format($impuestosEstimados, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Gestión y trámites (estimado)</dt><dd class="text-primary"><?= number_format($gestionEstimada, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between border-t border-secondary/10 pt-2 mt-2"><dt class="text-primary font-bold">Gastos totales</dt><dd class="font-bold text-rose-600"><?= number_format($gastos, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Importe anticipo</dt><dd class="text-primary"><?= number_format($anticipo, 0, ',', '.') ?> €</dd></div>
          <div class="flex justify-between"><dt class="text-secondary">Pendiente</dt><dd class="font-bold text-tertiary"><?= number_format($pendiente, 0, ',', '.') ?> €</dd></div>
        </dl>
      </article>

      <article class="bg-surface rounded-xl border border-secondary/10 p-5">
        <h4 class="font-bold text-primary mb-2 flex items-center gap-2"><i data-lucide="bar-chart-3" class="w-4 h-4 text-tertiary"></i> Distribución</h4>
        <div
          data-crm-chart="echarts"
          data-chart-config='<?= s(json_encode([
            'chart'  => ['type' => 'donut'],
            'series' => [$importe, $comisionTotal, $impuestosEstimados, $gestionEstimada],
            'labels' => ['Importe del asunto','Comisión','Impuestos','Gestión y trámites'],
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
<div id="gd-advance-modal" class="hidden fixed inset-0 z-50 bg-black/40 grid place-items-center p-4">
  <div class="bg-surface rounded-xl border border-secondary/20 w-full max-w-md p-5 shadow-xl">
    <div class="flex items-center justify-between mb-3">
      <h3 class="font-bold text-primary">Cambiar de fase</h3>
      <button type="button" onclick="document.getElementById('gd-advance-modal')?.classList.add('hidden')" class="text-secondary hover:text-primary"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <?php if (!$canAdvance): ?>
      <div class="bg-amber-500/10 border border-amber-500/20 rounded-md px-3 py-2 mb-3 text-[12px] text-amber-800 space-y-1">
        <p><strong><?= (int)$pendingRequired ?></strong> ítems obligatorios sin validar en la fase actual — <strong>no podrás avanzar</strong> hasta completarlos (retroceder sí está permitido):</p>
        <ul class="list-disc list-inside space-y-0.5">
          <?php foreach (array_slice($pendingRequiredLabels, 0, 5) as $pl): ?>
            <li class="truncate"><?= s($pl) ?></li>
          <?php endforeach; ?>
          <?php if (count($pendingRequiredLabels) > 5): ?><li>… y <?= count($pendingRequiredLabels) - 5 ?> más</li><?php endif; ?>
        </ul>
        <a hx-get="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&tab=checklist" hx-target="#main-content" hx-push-url="true"
           class="inline-flex items-center gap-1 text-tertiary cursor-pointer hover:underline font-semibold">
          Ir al checklist <i data-lucide="arrow-right" class="w-3 h-3"></i>
        </a>
      </div>
    <?php endif; ?>
    <form hx-post="router.php?view=gestdoc_expediente&id=<?= (int)$id ?>&action=advance_phase" hx-target="#main-content" class="gd-form space-y-3">
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Fase destino</span>
        <select name="current_phase" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
          <?php $nextIdx = $phaseIdx + 1; foreach ($phases as $idxP => $p):
              $marker = $idxP < $phaseIdx ? '← ' : ($idxP === $phaseIdx ? '● ' : ($idxP === $nextIdx ? '→ ' : ''));
          ?>
            <option value="<?= s((string)$p['slug']) ?>" <?= $idxP === $nextIdx ? 'selected' : '' ?> <?= $idxP === $phaseIdx ? 'disabled' : '' ?>><?= s($marker . (string)$p['label']) ?><?= $idxP === $phaseIdx ? ' (actual)' : '' ?></option>
          <?php endforeach; ?>
          <?php $genPhases = gd_generic_phases($pdo, true); if ($genPhases): ?>
            <optgroup label="Fases genéricas del kanban">
              <?php foreach ($genPhases as $gp): ?>
                <option value="<?= s((string)$gp['slug']) ?>" <?= (string)$gp['slug'] === (string)$exp['current_phase'] ? 'disabled' : '' ?>><?= s((string)$gp['label']) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endif; ?>
        </select>
      </label>
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><span class="label-mono text-secondary">Notas (opcional)</span><textarea name="notas" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-1"></textarea></label>
      <div class="flex justify-end gap-2">
        <button type="button" onclick="document.getElementById('gd-advance-modal')?.classList.add('hidden')" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary text-[12px]">Cancelar</button>
        <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Confirmar cambio</button>
      </div>
    </form>
  </div>
</div>

<script data-fragment-script="gestdoc-expediente-init">
(() => {
  if (window.__gestdocExpedienteInit) return;
  window.__gestdocExpedienteInit = true;
  // Ensure modal closes on backdrop click
  document.getElementById('gd-advance-modal')?.addEventListener('click', (e) => {
    if (e.target.id === 'gd-advance-modal') e.currentTarget.classList.add('hidden');
  });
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
        Gestión Documental · expediente · error inesperado
      </p>
      <p class="text-[12px] text-red-700"><?= s($e->getMessage()) ?></p>
      <pre class="text-[10px] text-red-600 whitespace-pre-wrap bg-red-500/5 p-2 rounded overflow-x-auto"><?= s($e->getFile() . ':' . (int)$e->getLine() . "\n" . $e->getTraceAsString()) ?></pre>
    </div>
    <?php
}
restore_error_handler();
?>
