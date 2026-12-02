<?php
/**
 * MOD-14 · AGENTES — tarjetas con progreso de objetivo / tabla / ranking
 * mensual exportable. Alta/edición en modal.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_agentes.php';

$flash = $module_action_result ?? null;
cs_require('ver');

$tab  = ($_GET['tab'] ?? 'equipo') === 'ranking' ? 'ranking' : 'equipo';
$stf  = (string)($_GET['st'] ?? '');
$ctf  = (string)($_GET['ct'] ?? '');
$mode = ($_GET['mode'] ?? 'cards') === 'table' ? 'table' : 'cards';

$where = ['a.deleted_at IS NULL']; $params = [];
if (isset(cs_agent_statuses()[$stf])) { $where[] = 'a.status = ?'; $params[] = $stf; }
if (isset(cs_contract_types()[$ctf])) { $where[] = 'a.contract_type = ?'; $params[] = $ctf; }
$st = $pdo->prepare('SELECT a.* FROM cs_agents a WHERE ' . implode(' AND ', $where) . ' ORDER BY a.first_name');
$st->execute($params);
$agents = $st->fetchAll();

$period = (string)($_GET['periodo'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $period)) $period = date('Y-m');
$ranking = cs_age_ranking($pdo, $period);
$statsById = [];
foreach ($ranking as $r) $statsById[(int)$r['id']] = $r;
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros" x-data="csAgePage()">
  <?php
  $actions = '';
  if (cs_can('exportar')) $actions .= cs_export_menu('router.php?view=correduria_agentes&action=age_export', []);
  if (cs_can('crear')) $actions .= '<button type="button" @click="openNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="user-plus" class="w-3.5 h-3.5"></i>Nuevo agente</button>';
  echo cs_page_header('user-check', 'Agentes', 'Equipo comercial y objetivos · MOD-14', $actions);

  echo cs_tabs([
      'equipo'  => ['label' => 'Equipo', 'icon' => 'users', 'count' => count($agents), 'url' => cs_url('agentes')],
      'ranking' => ['label' => 'Ranking mensual', 'icon' => 'trophy', 'url' => cs_url('agentes', ['tab' => 'ranking'])],
  ], $tab);
  ?>

  <?php if ($tab === 'equipo'): ?>
  <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_agentes">
    <select name="st" aria-label="Filtrar por estado" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (cs_agent_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $stf === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <select name="ct" aria-label="Filtrar por tipo de contrato" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Contrato: todos</option>
      <?php foreach (cs_contract_types() as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo $ctf === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
    </select>
    <div class="flex ui-selectable-track rounded-lg p-1 overflow-hidden ml-auto">
      <a href="#" aria-label="Ver agentes en tarjetas" hx-get="<?php echo s(cs_qs('agentes', ['mode' => 'cards'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" <?php echo ui_selected_attribute($mode === 'cards', 'current'); ?> class="<?= htmlspecialchars(ui_selectable_classes('segment'), ENT_QUOTES) ?> inline-flex h-8 items-center justify-center rounded-md px-2.5"><i data-lucide="layout-grid" class="w-3.5 h-3.5"></i></a>
      <a href="#" aria-label="Ver agentes en tabla" hx-get="<?php echo s(cs_qs('agentes', ['mode' => 'table'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" <?php echo ui_selected_attribute($mode === 'table', 'current'); ?> class="<?= htmlspecialchars(ui_selectable_classes('segment'), ENT_QUOTES) ?> inline-flex h-8 items-center justify-center rounded-md px-2.5"><i data-lucide="rows-3" class="w-3.5 h-3.5"></i></a>
    </div>
  </form>

  <?php if ($mode === 'cards'): ?>
  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3" data-auto-animate="1">
    <?php foreach ($agents as $a):
        $an = cs_agent_name($a);
        $stats = $statsById[(int)$a['id']] ?? ['npol_new' => 0, 'premium_new' => 0, 'commission' => 0, 'npol_total' => 0];
        $target = (float)($a['monthly_target'] ?? 0);
        $prog = $target > 0 ? min(100, round((float)$stats['premium_new'] / $target * 100)) : null;
        $du = cs_url('agente_detalle', ['id' => (int)$a['id']]); ?>
    <div class="bg-surface rounded-xl border border-slate-200 p-4 hover:border-indigo-300 hover:shadow-xs transition-all">
      <div class="flex items-center gap-3 mb-3">
        <?php echo cs_avatar($an, 'w-11 h-11'); ?>
        <div class="flex-1 min-w-0">
          <a href="<?php echo s($du); ?>" hx-get="<?php echo s($du); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="text-[13.5px] font-bold text-primary hover:text-indigo-600 block truncate"><?php echo s($an); ?></a>
          <p class="text-[11px] text-secondary"><?php echo s(cs_commission_profiles()[$a['commission_profile']] ?? '—'); ?></p>
        </div>
        <?php echo cs_badge(cs_agent_statuses(), $a['status']); ?>
      </div>
      <div class="grid grid-cols-3 gap-2 text-center mb-3">
        <div class="bg-slate-50 rounded-lg py-2"><p class="text-[14px] font-bold text-indigo-600"><?php echo (int)$stats['npol_total']; ?></p><p class="text-[9.5px] text-secondary uppercase">Cartera</p></div>
        <div class="bg-slate-50 rounded-lg py-2"><p class="text-[14px] font-bold text-emerald-600"><?php echo (int)$stats['npol_new']; ?></p><p class="text-[9.5px] text-secondary uppercase">Nuevas mes</p></div>
        <div class="bg-slate-50 rounded-lg py-2"><p class="text-[14px] font-bold text-orange-500"><?php echo cs_money($stats['commission'], '€'); ?></p><p class="text-[9.5px] text-secondary uppercase">Comisión</p></div>
      </div>
      <?php if ($prog !== null): ?>
      <div class="flex items-center justify-between text-[10.5px] text-secondary mb-1"><span>Objetivo mensual</span><span class="font-semibold <?php echo $prog >= 100 ? 'text-emerald-600' : 'text-primary'; ?>"><?php echo $prog; ?>% de <?php echo cs_money($target); ?></span></div>
      <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full <?php echo $prog >= 100 ? 'bg-emerald-500' : ($prog >= 50 ? 'bg-indigo-500' : 'bg-orange-400'); ?>" style="width:<?php echo $prog; ?>%"></div></div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden"><div class="overflow-x-auto">
    <table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?php echo cs_th_plain('Agente') . cs_th_plain('Email / Teléfono') . cs_th_plain('Contrato') . cs_th_plain('Licencia DGS') . cs_th_plain('Perfil') . cs_th_plain('Objetivo') . cs_th_plain('Estado') . cs_th_plain('Acciones', 'right'); ?>
      </tr></thead><tbody>
      <?php foreach ($agents as $a): $an = cs_agent_name($a); $du = cs_url('agente_detalle', ['id' => (int)$a['id']]); ?>
      <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
        <td class="px-3 py-2"><a href="<?php echo s($du); ?>" hx-get="<?php echo s($du); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex items-center gap-2 font-semibold hover:text-indigo-600"><?php echo cs_avatar($an); ?><?php echo s($an); ?></a></td>
        <td class="px-3 py-2 text-[12px] text-secondary"><?php echo s((string)$a['email']); ?><br><?php echo s((string)$a['phone']); ?></td>
        <td class="px-3 py-2"><?php echo s(cs_contract_types()[$a['contract_type']] ?? '—'); ?></td>
        <td class="px-3 py-2 text-[12px]"><?php echo s((string)$a['license_number']); ?>
          <?php $ld = cs_days_until($a['license_expiry']); if ($ld !== null && $ld < 60): ?>
            <span class="text-[10px] font-bold <?php echo $ld < 0 ? 'text-red-600' : 'text-orange-500'; ?>">caduca <?php echo cs_date_es($a['license_expiry']); ?></span>
          <?php endif; ?></td>
        <td class="px-3 py-2"><?php echo s(cs_commission_profiles()[$a['commission_profile']] ?? '—'); ?></td>
        <td class="px-3 py-2 font-medium"><?php echo cs_money($a['monthly_target']); ?></td>
        <td class="px-3 py-2"><?php echo cs_badge(cs_agent_statuses(), $a['status']); ?></td>
        <td class="px-3 py-2"><div class="flex justify-end gap-0.5">
          <?php if (cs_can('editar')): ?><button type="button" aria-label="Editar agente <?php echo s($an); ?>" @click='openEdit(<?php echo json_encode($a, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>)' class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button><?php endif; ?>
          <?php if (cs_can('eliminar')): ?><button type="button" aria-label="Dar de baja a <?php echo s($an); ?>" onclick="csAgeDelete(<?php echo (int)$a['id']; ?>, '<?php echo s(addslashes($an)); ?>')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button><?php endif; ?>
        </div></td>
      </tr>
      <?php endforeach; ?>
      </tbody></table>
  </div></div>
  <?php endif; ?>

  <?php else: // ══ TAB RANKING ══ ?>
  <div class="flex flex-wrap items-center gap-2 mb-4">
    <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change" class="flex items-center gap-2">
      <input type="hidden" name="view" value="correduria_agentes"><input type="hidden" name="tab" value="ranking">
      <label for="cs-age-period" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Periodo</label>
      <input id="cs-age-period" type="month" name="periodo" value="<?php echo s($period); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
    </form>
    <form method="POST" action="router.php?view=correduria_agentes&action=age_ranking_pdf" target="_blank" class="ml-auto">
      <input type="hidden" name="periodo" value="<?php echo s($period); ?>">
      <button type="submit" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
        <i data-lucide="printer" class="w-3.5 h-3.5"></i>PDF para reunión</button>
    </form>
  </div>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden"><div class="overflow-x-auto">
    <table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?php echo cs_th_plain('#') . cs_th_plain('Agente') . cs_th_plain('Pólizas nuevas') . cs_th_plain('Prima generada') . cs_th_plain('Renovaciones %') . cs_th_plain('Comisión ganada') . cs_th_plain('Objetivo'); ?>
      </tr></thead><tbody>
      <?php foreach ($ranking as $i => $r):
          $target = (float)($r['monthly_target'] ?? 0);
          $prog = $target > 0 ? min(100, round((float)$r['premium_new'] / $target * 100)) : null; ?>
      <tr class="border-b border-slate-100 <?php echo $i === 0 ? 'bg-amber-50/50' : ''; ?>">
        <td class="px-3 py-2.5 font-bold text-[15px] <?php echo $i === 0 ? 'text-amber-500' : 'text-slate-400'; ?>"><?php echo $i === 0 ? '🏆' : $i + 1; ?></td>
        <td class="px-3 py-2.5"><div class="flex items-center gap-2 font-semibold"><?php echo cs_avatar($r['name']); ?><?php echo s($r['name']); ?></div></td>
        <td class="px-3 py-2.5 font-bold text-indigo-600"><?php echo (int)$r['npol_new']; ?></td>
        <td class="px-3 py-2.5 font-medium"><?php echo cs_money($r['premium_new']); ?></td>
        <td class="px-3 py-2.5"><?php echo $r['renewal_rate'] !== null ? cs_pct($r['renewal_rate'], 0) : '—'; ?></td>
        <td class="px-3 py-2.5 font-medium text-emerald-600"><?php echo cs_money($r['commission']); ?></td>
        <td class="px-3 py-2.5 w-40">
          <?php if ($prog !== null): ?>
          <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden mb-0.5"><div class="h-full rounded-full <?php echo $prog >= 100 ? 'bg-emerald-500' : 'bg-indigo-500'; ?>" style="width:<?php echo $prog; ?>%"></div></div>
          <span class="text-[10.5px] text-secondary"><?php echo $prog; ?>% de <?php echo cs_money($target); ?></span>
          <?php else: ?><span class="text-[11px] text-slate-400">Sin objetivo</span><?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody></table>
  </div></div>
  <?php endif; ?>

  <!-- Modal alta/edición agente -->
  <div x-show="modal" x-cloak class="fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" @click.self="modal=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full p-5 my-8" x-transition>
      <div class="flex items-center justify-between mb-4">
        <p class="text-[14px] font-bold text-primary" x-text="form.id ? 'Editar agente' : 'Nuevo agente'"></p>
        <button type="button" @click="modal=false" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form @submit.prevent="save()" class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div><?php echo cs_label('Nombre', true); ?><input type="text" x-model="form.first_name" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Apellidos', true); ?><input type="text" x-model="form.last_name" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Email'); ?><input type="email" x-model="form.email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Teléfono'); ?><input type="text" x-model="form.phone" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><label for="cs-age-nif" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">NIF</label><input id="cs-age-nif" type="text" x-model="form.nif" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> uppercase"></div>
        <div><?php echo cs_label('Fecha de alta'); ?><input type="date" x-model="form.hire_date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Tipo de contrato'); ?>
          <select aria-label="Tipo de contrato" data-core-select data-core-select-engine="native" x-model="form.contract_type" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">—</option>
            <?php foreach (cs_contract_types() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
          </select></div>
        <div><?php echo cs_label('Perfil de comisión'); ?>
          <select aria-label="Perfil de comisión" data-core-select data-core-select-engine="native" x-model="form.commission_profile" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">—</option>
            <?php foreach (cs_commission_profiles() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
          </select></div>
        <div><?php echo cs_label('Nº licencia DGS'); ?><input type="text" x-model="form.license_number" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Caducidad licencia'); ?><input type="date" x-model="form.license_expiry" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Objetivo mensual (€ prima)'); ?><input type="text" x-model="form.monthly_target" inputmode="decimal" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Estado'); ?>
          <select aria-label="Estado del agente" data-core-select data-core-select-engine="native" x-model="form.status" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <?php foreach (cs_agent_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
          </select></div>
        <div class="md:col-span-2 flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" @click="modal=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-agentes">
(function () {
  var factory = function () {
    return {
      modal: false, form: {},
      blank: { id: 0, first_name: '', last_name: '', email: '', phone: '', nif: '', hire_date: '', contract_type: '', commission_profile: '', license_number: '', license_expiry: '', monthly_target: '', status: 'activo' },
      openNew() {
        this.form = JSON.parse(JSON.stringify(this.blank)); this.modal = true;
        this.$nextTick(() => window.CoreSelect && window.CoreSelect.sync(this.$root));
      },
      openEdit(a) {
        this.form = Object.assign({}, this.blank, a); this.modal = true;
        this.$nextTick(() => window.CoreSelect && window.CoreSelect.sync(this.$root));
      },
      save() {
        var self = this;
        csPost('router.php?view=correduria_agentes&action=age_save', this.form, function (j) {
          if (j && j.ok) { self.modal = false; csReload('#main-content'); }
        });
      }
    };
  };
  window.csAgePage = factory;
  if (window.Alpine) Alpine.data('csAgePage', factory);

  window.csAgeDelete = function (id, name) {
    csConfirm('Se dará de baja al agente <strong>' + name + '</strong>. Sus clientes y pólizas conservarán el histórico.', function () {
      csPost('router.php?view=correduria_agentes&action=age_delete', { id: id }, function (j) {
        if (j && j.ok) csReload('#main-content');
      });
    }, { title: '¿Eliminar agente?' });
  };
})();
</script>
