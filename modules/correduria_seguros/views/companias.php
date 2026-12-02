<?php
/**
 * MOD-13 · COMPAÑÍAS ASEGURADORAS — grid de tarjetas / tabla + alta y edición
 * en modal (Alpine) + export. Cada tarjeta muestra pólizas activas y delegado.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';

$flash = $module_action_result ?? null;
cs_require('ver');

$q    = trim((string)($_GET['q'] ?? ''));
$act  = (string)($_GET['act'] ?? '');
$prod = trim((string)($_GET['prod'] ?? ''));
$mode = ($_GET['mode'] ?? 'cards') === 'table' ? 'table' : 'cards';

$where = ['c.deleted_at IS NULL']; $params = [];
if ($q !== '') { $where[] = '(c.name LIKE ? OR c.delegate_name LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($act === '1' || $act === '0') { $where[] = 'c.is_active = ' . (int)$act; }
if ($prod !== '' && isset(cs_insurance_types()[$prod])) { $where[] = 'c.products LIKE ?'; $params[] = '%"' . $prod . '"%'; }
$whereSql = implode(' AND ', $where);

$st = $pdo->prepare("SELECT c.*,
        (SELECT COUNT(*) FROM cs_polizas p WHERE p.company_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa') AS npol,
        (SELECT COALESCE(SUM(p.premium_annual),0) FROM cs_polizas p WHERE p.company_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa') AS prima
        FROM cs_companies c WHERE {$whereSql} ORDER BY npol DESC, c.name");
$st->execute($params);
$companies = $st->fetchAll();

// Para editar en modal: precarga por JS desde data-attrs
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros" x-data="csCiaPage()">
  <?php
  $actions = '';
  if (cs_can('exportar') || cs_can('ver')) $actions .= cs_export_menu('router.php?view=correduria_companias&action=cia_export', ['q' => $q, 'act' => $act, 'prod' => $prod]);
  if (cs_can('crear')) $actions .= '<button type="button" @click="openNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva compañía</button>';
  echo cs_page_header('building-2', 'Compañías aseguradoras', 'Catálogo de aseguradoras y condiciones comerciales · MOD-13', $actions);
  ?>

  <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="view" value="correduria_companias">
    <input type="hidden" name="mode" value="<?php echo s($mode); ?>">
    <div class="relative flex-1 min-w-[200px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?php echo s($q); ?>" placeholder="Buscar compañía o delegado…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-8 pr-3">
    </div>
    <select name="act" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todas</option>
      <option value="1" <?php echo $act === '1' ? 'selected' : ''; ?>>Activas</option>
      <option value="0" <?php echo $act === '0' ? 'selected' : ''; ?>>Inactivas</option>
    </select>
    <select name="prod" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar producto" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Producto: todos</option>
      <?php foreach (cs_insurance_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $prod === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
    </select>
    <div class="ui-selectable-track flex rounded-lg border border-slate-300 overflow-hidden p-0.5">
      <a href="#" hx-get="<?php echo s(cs_qs('companias', ['mode' => 'cards'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         <?php echo ui_selected_attribute($mode === 'cards', 'current'); ?>
         class="<?= htmlspecialchars(ui_selectable_classes('segment'), ENT_QUOTES) ?> inline-flex items-center rounded-md px-2.5 py-1.5 text-[12px]" title="Tarjetas"><i data-lucide="layout-grid" class="w-3.5 h-3.5"></i></a>
      <a href="#" hx-get="<?php echo s(cs_qs('companias', ['mode' => 'table'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         <?php echo ui_selected_attribute($mode === 'table', 'current'); ?>
         class="<?= htmlspecialchars(ui_selectable_classes('segment'), ENT_QUOTES) ?> inline-flex items-center rounded-md px-2.5 py-1.5 text-[12px]" title="Tabla"><i data-lucide="rows-3" class="w-3.5 h-3.5"></i></a>
    </div>
  </form>

  <?php if (!$companies): ?>
    <div class="bg-surface rounded-xl border border-slate-200 p-10 text-center text-secondary text-sm">
      <i data-lucide="building-2" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>No hay compañías que coincidan.
    </div>
  <?php elseif ($mode === 'cards'): ?>
  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3" data-auto-animate="1">
    <?php foreach ($companies as $c): $du = cs_url('compania_detalle', ['id' => (int)$c['id']]); ?>
    <div class="bg-surface rounded-xl border border-slate-200 p-4 hover:border-indigo-300 hover:shadow-xs transition-all flex flex-col">
      <div class="flex items-start justify-between mb-2">
        <span class="w-10 h-10 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center text-indigo-600 font-bold text-[15px]">
          <?php echo s(mb_substr((string)$c['short_name'] ?: $c['name'], 0, 2)); ?>
        </span>
        <?php echo $c['is_active'] ? cs_badge(['x' => ['label' => 'Activa', 'color' => 'emerald']], 'x') : cs_badge(['x' => ['label' => 'Inactiva', 'color' => 'slate']], 'x'); ?>
      </div>
      <a href="<?php echo s($du); ?>" hx-get="<?php echo s($du); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="text-[14px] font-bold text-primary hover:text-indigo-600"><?php echo s($c['name']); ?></a>
      <p class="text-[11.5px] text-secondary mt-0.5"><i data-lucide="user" class="w-3 h-3 inline"></i> <?php echo s((string)($c['delegate_name'] ?: 'Sin delegado')); ?></p>
      <div class="flex items-center gap-3 mt-3 pt-3 border-t border-slate-100">
        <div><p class="text-[10px] text-secondary uppercase">Pólizas</p><p class="text-[15px] font-bold text-indigo-600"><?php echo (int)$c['npol']; ?></p></div>
        <div><p class="text-[10px] text-secondary uppercase">Prima</p><p class="text-[15px] font-bold text-emerald-600"><?php echo cs_money($c['prima']); ?></p></div>
        <div class="ml-auto flex gap-0.5">
          <?php if (cs_can('editar')): ?>
          <button type="button" @click='openEdit(<?php echo json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>)'
                  class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></button>
          <?php endif; ?>
          <a href="<?php echo s($du); ?>" hx-get="<?php echo s($du); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Ver"><i data-lucide="eye" class="w-4 h-4"></i></a>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden"><div class="overflow-x-auto">
    <table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?php echo cs_th_plain('Compañía') . cs_th_plain('CIF') . cs_th_plain('Delegado') . cs_th_plain('Contacto') . cs_th_plain('Pólizas activas') . cs_th_plain('Prima cartera') . cs_th_plain('Estado') . cs_th_plain('Acciones', 'right'); ?>
      </tr></thead><tbody>
      <?php foreach ($companies as $c): $du = cs_url('compania_detalle', ['id' => (int)$c['id']]); ?>
      <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
        <td class="px-3 py-2"><a href="<?php echo s($du); ?>" hx-get="<?php echo s($du); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-primary hover:text-indigo-600"><?php echo s($c['name']); ?></a></td>
        <td class="px-3 py-2 font-mono text-[12px] text-secondary"><?php echo s((string)$c['cif']); ?></td>
        <td class="px-3 py-2"><?php echo s((string)$c['delegate_name']); ?><p class="text-[11px] text-secondary"><?php echo s((string)$c['delegate_phone']); ?></p></td>
        <td class="px-3 py-2 text-[12px] text-secondary"><?php echo s((string)$c['email']); ?></td>
        <td class="px-3 py-2 font-bold text-indigo-600"><?php echo (int)$c['npol']; ?></td>
        <td class="px-3 py-2 font-medium"><?php echo cs_money($c['prima']); ?></td>
        <td class="px-3 py-2"><?php echo $c['is_active'] ? cs_badge(['x' => ['label' => 'Activa', 'color' => 'emerald']], 'x') : cs_badge(['x' => ['label' => 'Inactiva', 'color' => 'slate']], 'x'); ?></td>
        <td class="px-3 py-2"><div class="flex justify-end gap-0.5">
          <?php if (cs_can('editar')): ?><button type="button" @click='openEdit(<?php echo json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>)' class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-4 h-4"></i></button><?php endif; ?>
          <?php if (cs_can('eliminar')): ?><button type="button" onclick="csCiaDelete(<?php echo (int)$c['id']; ?>, '<?php echo s(addslashes($c['name'])); ?>', <?php echo (int)$c['npol']; ?>)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button><?php endif; ?>
        </div></td>
      </tr>
      <?php endforeach; ?>
      </tbody></table>
  </div></div>
  <?php endif; ?>

  <!-- Modal alta/edición -->
  <div x-show="modal" x-cloak class="fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto" @click.self="modal=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full p-5 my-8" x-transition>
      <div class="flex items-center justify-between mb-4">
        <p class="text-[14px] font-bold text-primary" x-text="form.id ? 'Editar compañía' : 'Nueva compañía'"></p>
        <button type="button" @click="modal=false" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form @submit.prevent="save()" class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="md:col-span-2"><?php echo cs_label('Nombre', true); ?><input type="text" x-model="form.name" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Nombre corto'); ?><input type="text" x-model="form.short_name" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('CIF'); ?><input type="text" x-model="form.cif" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> uppercase"></div>
        <div><?php echo cs_label('Teléfono'); ?><input type="text" x-model="form.phone" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Email'); ?><input type="email" x-model="form.email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div class="md:col-span-2"><?php echo cs_label('Web'); ?><input type="url" x-model="form.website" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Delegado comercial'); ?><input type="text" x-model="form.delegate_name" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div><?php echo cs_label('Tel. delegado'); ?><input type="text" x-model="form.delegate_phone" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div class="md:col-span-2"><?php echo cs_label('Email delegado'); ?><input type="email" x-model="form.delegate_email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        <div class="md:col-span-2">
          <?php echo cs_label('Productos que ofrece'); ?>
          <div class="flex flex-wrap gap-1.5">
            <?php foreach (cs_insurance_types() as $k => $m): ?>
            <label class="cursor-pointer">
              <!-- No migrar: checkbox sr-only; el hermano visible conserva selección mediante el contrato data-selected. -->
              <input type="checkbox" value="<?php echo s($k); ?>" x-model="form.products_arr" class="peer sr-only">
              <span :data-selected="(form.products_arr || []).includes('<?php echo s($k); ?>') ? 'true' : 'false'"
                    class="<?= htmlspecialchars(ui_selectable_classes('chip'), ENT_QUOTES) ?> inline-flex items-center gap-1 px-2 py-1 rounded-md border text-[11px] font-medium">
                <i data-lucide="<?php echo s($m['icon']); ?>" class="w-3 h-3"></i><?php echo s($m['label']); ?></span>
            </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="md:col-span-2"><?php echo cs_label('Condiciones comerciales'); ?><textarea x-model="form.payment_terms" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
        <label class="flex items-center gap-2 text-[12.5px]"><input type="checkbox" x-model="form.is_active" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>"> Compañía activa</label>
        <div class="md:col-span-2 flex justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" @click="modal=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> inline-flex"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-companias">
(function () {
  var factory = function () {
    return {
      modal: false,
      form: {},
      blank: { id: 0, name: '', short_name: '', cif: '', phone: '', email: '', website: '', delegate_name: '', delegate_phone: '', delegate_email: '', payment_terms: '', is_active: true, products_arr: [] },
      openNew()  { this.form = JSON.parse(JSON.stringify(this.blank)); this.modal = true; },
      openEdit(c) {
        this.form = Object.assign({}, this.blank, c);
        this.form.is_active = !!parseInt(c.is_active);
        try { this.form.products_arr = JSON.parse(c.products || '[]') || []; } catch (e) { this.form.products_arr = []; }
        this.modal = true;
      },
      save() {
        var f = this.form, self = this;
        var data = Object.assign({}, f, { is_active: f.is_active ? 1 : 0, products: f.products_arr });
        delete data.products_arr; delete data.npol; delete data.prima;
        csPost('router.php?view=correduria_companias&action=cia_save', data, function (j) {
          if (j && j.ok) { self.modal = false; csReload('#main-content'); }
        });
      }
    };
  };
  window.csCiaPage = factory;
  if (window.Alpine) { Alpine.data('csCiaPage', factory); }

  window.csCiaDelete = function (id, name, npol) {
    var extra = npol > 0 ? '<br><span class="text-red-600 font-semibold">Atención: tiene ' + npol + ' póliza(s) activa(s).</span>' : '';
    csConfirm('Se eliminará la compañía <strong>' + name + '</strong>.' + extra, function () {
      csPost('router.php?view=correduria_companias&action=cia_delete', { id: id }, function (j) {
        if (j && j.ok) csReload('#main-content');
      });
    }, { title: '¿Eliminar compañía?' });
  };
})();
</script>
