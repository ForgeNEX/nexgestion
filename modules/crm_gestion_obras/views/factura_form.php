<?php
/**
 * CORECONS · D4 Factura — alta/edición (obras_factura_form).
 * Form de página completa que postea a fac_save (HX-Redirect al listado si OK;
 * errores inline con go_field_error + repoblado desde old). Dirección:
 *  - EMITIDA: cliente obligatorio; numeración FAC-… automática en alta.
 *  - RECIBIDA: proveedor + nº de factura del proveedor obligatorios; pedido
 *    ligado y condición de pago opcionales.
 * Base + IVA (10/21) → IVA y total calculados EN VIVO con Alpine (y SIEMPRE
 * recalculados en servidor por fac_save). La dirección solo se elige en alta.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
go_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? ($flash['old'] ?? []) : [];

$id  = (int)($_GET['id'] ?? 0);
$fac = $id > 0 ? go_fetch('go_facturas', $id) : null;
if ($id > 0 && !$fac) {
    echo '<div data-module-root="crm_gestion_obras" class="p-8 text-center text-secondary">'
       . '<i data-lucide="search-x" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>'
       . 'La factura #' . $id . ' no existe. '
       . '<a href="router.php?view=obras_facturas" hx-get="router.php?view=obras_facturas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 underline">Volver a facturación</a></div>';
    return;
}
if ($fac && in_array($fac['estado'], ['pagada', 'rectificada'], true)) {
    echo '<div data-module-root="crm_gestion_obras" class="p-8 text-center text-secondary">'
       . '<i data-lucide="lock" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>'
       . 'La factura ' . s($fac['numero']) . ' está ' . s($fac['estado']) . ' y no se puede editar. '
       . '<a href="router.php?view=obras_facturas&dir=' . s($fac['direccion']) . '" hx-get="router.php?view=obras_facturas&dir=' . s($fac['direccion']) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 underline">Volver a facturación</a></div>';
    return;
}

// Valor de campo: 1º old (tras error de validación), 2º fila BD, 3º defecto
$v = fn(string $k, $def = '') => (string)($old[$k] ?? $fac[$k] ?? $def);

$dir = $fac ? (string)$fac['direccion'] : (string)($old['direccion'] ?? $_GET['dir'] ?? 'emitida');
if (!isset(go_direcciones_factura()[$dir])) $dir = 'emitida';

$clientes = go_clients_options();
$provs    = $pdo->query("SELECT id, nombre FROM go_proveedores WHERE estado='activo' ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obrasOpt = go_obras_options(false);
$pedidos  = $pdo->query('SELECT id, numero, proveedor_id, importe FROM go_pedidos ORDER BY numero DESC')->fetchAll(PDO::FETCH_ASSOC);
$ivaDef   = (float)go_setting_get('go_iva_def', 21);

$titulo  = $fac ? 'Editar factura ' . $fac['numero'] : ('Nueva factura ' . ($dir === 'emitida' ? 'emitida' : 'recibida'));
$backUrl = 'router.php?view=obras_facturas&dir=' . $dir;
$saveUrl = 'router.php?view=obras_factura_form' . ($id > 0 ? '&id=' . $id : '') . '&dir=' . $dir . '&action=fac_save';

// Estado Alpine para el cálculo en vivo (los valores llegan formateados es-ES)
$alpine = [
    'dir'    => $dir,
    'base'   => $v('base', ''),
    'ivaPct' => (string)($old['iva_pct'] ?? $fac['iva_pct'] ?? ($ivaDef > 0 ? $ivaDef : 21)),
];
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('receipt', s($titulo),
        $dir === 'emitida' ? 'Factura a cliente (numeración FAC-… automática)' : 'Registro de factura de proveedor',
        '', $backUrl, 'Volver a facturación') ?>

<?php
  // Componente Alpine inline (sin dependencia del orden de ejecución de scripts):
  // parsea importes es-ES ('1.500,25') o punto decimal y recalcula IVA/total.
  $xData = "{
    base: " . json_encode($alpine['base']) . ", ivaPct: " . json_encode($alpine['ivaPct']) . ", iva: 0, total: 0,
    num(v) { v = String(v || '').replace(/[€\\s]/g, ''); if (v.indexOf(',') !== -1) v = v.replace(/\\./g, '').replace(',', '.'); var n = parseFloat(v); return isNaN(n) ? 0 : n; },
    calc() { var b = this.num(this.base), p = this.num(this.ivaPct); this.iva = Math.round(b * p) / 100; this.total = Math.round((b + this.iva) * 100) / 100; },
    fmt(n) { return (n || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; },
    init() { this.calc(); }
  }";
?>
  <form hx-post="<?= s($saveUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" class="max-w-3xl"
        x-data="<?= s($xData) ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="direccion" value="<?= s($dir) ?>">
    <div class="bg-surface rounded-xl border border-slate-200 p-5 space-y-4">

      <?php if (!$fac): ?>
      <div class="ui-selectable-track inline-flex items-center gap-1 rounded-lg p-1">
        <?php foreach (go_direcciones_factura() as $dk => $dv): ?>
        <a href="router.php?view=obras_factura_form&dir=<?= s($dk) ?>" hx-get="router.php?view=obras_factura_form&dir=<?= s($dk) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           <?= ui_selected_attribute($dir === $dk, 'current') ?>
           class="<?= s(ui_selectable_classes('segment')) ?> inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold">
          <i data-lucide="<?= s($dv['icon']) ?>" class="w-3.5 h-3.5"></i><?= s($dv['label']) ?>
        </a>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div class="flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-[12px] text-slate-600">
        <i data-lucide="info" class="w-4 h-4 shrink-0"></i>
        Factura <?= s(go_direcciones_factura()[$dir]['label']) ?> · la dirección no se cambia al editar.
        <?php if (!empty($fac['certificacion_id'])): ?><span class="font-medium">Nace de una certificación.</span><?php endif; ?>
      </div>
      <?php endif; ?>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php if ($dir === 'emitida'): ?>
        <div>
          <?= go_label('Cliente', true) ?>
          <select name="client_id" class="<?= go_input_cls($errors, 'client_id', 'select') ?>">
            <option value="">— Selecciona cliente —</option>
            <?php foreach ($clientes as $cid => $cn): ?>
              <option value="<?= (int)$cid ?>" <?= (int)$v('client_id') === (int)$cid ? 'selected' : '' ?>><?= s($cn) ?></option>
            <?php endforeach; ?>
          </select>
          <?= go_field_error($errors, 'client_id') ?>
        </div>
        <div>
          <?= go_label('Nº de factura') ?>
          <input value="<?= s($fac['numero'] ?? 'FAC-… (automático al guardar)') ?>" disabled class="<?= s(ui_field_classes('text', 'sm')) ?> bg-slate-50 text-slate-500">
        </div>
        <?php else: ?>
        <div>
          <?= go_label('Proveedor', true) ?>
          <select name="proveedor_id" class="<?= go_input_cls($errors, 'proveedor_id', 'select') ?>">
            <option value="">— Selecciona proveedor —</option>
            <?php foreach ($provs as $pid => $pn): ?>
              <option value="<?= (int)$pid ?>" <?= (int)$v('proveedor_id') === (int)$pid ? 'selected' : '' ?>><?= s($pn) ?></option>
            <?php endforeach; ?>
          </select>
          <?= go_field_error($errors, 'proveedor_id') ?>
        </div>
        <div>
          <?= go_label('Nº de factura del proveedor', true) ?>
          <input name="numero" value="<?= s($v('numero')) ?>" placeholder="Ej. A-2026/0871" class="<?= go_input_cls($errors, 'numero') ?>">
          <?= go_field_error($errors, 'numero') ?>
        </div>
        <div>
          <?= go_label('Pedido ligado (opcional)') ?>
          <select name="pedido_id" class="<?= go_input_cls($errors, 'pedido_id', 'select') ?>">
            <option value="0">— Sin pedido —</option>
            <?php foreach ($pedidos as $pe): ?>
              <option value="<?= (int)$pe['id'] ?>" <?= (int)$v('pedido_id') === (int)$pe['id'] ? 'selected' : '' ?>><?= s($pe['numero']) ?> · <?= go_money($pe['importe']) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="text-[10.5px] text-secondary mt-1">Si el pedido ya imputó coste al recibirse, pagar esta factura NO lo duplicará.</p>
          <?= go_field_error($errors, 'pedido_id') ?>
        </div>
        <div>
          <?= go_label('Condición de pago') ?>
          <select name="condicion_pago" class="<?= go_input_cls($errors, 'condicion_pago', 'select') ?>">
            <option value="">— Sin especificar —</option>
            <?php foreach (go_condiciones_pago() as $ck => $cv): ?>
              <option value="<?= s($ck) ?>" <?= $v('condicion_pago') === $ck ? 'selected' : '' ?>><?= s($cv['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>

        <div>
          <?= go_label('Obra (opcional)') ?>
          <select name="obra_id" class="<?= go_input_cls($errors, 'obra_id', 'select') ?>">
            <option value="0">— Sin obra —</option>
            <?php foreach ($obrasOpt as $oid => $lbl): ?>
              <option value="<?= (int)$oid ?>" <?= (int)$v('obra_id') === (int)$oid ? 'selected' : '' ?>><?= s($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($dir === 'recibida'): ?><p class="text-[10.5px] text-secondary mt-1">Con obra, al pagarla imputa coste real de materiales.</p><?php endif; ?>
          <?= go_field_error($errors, 'obra_id') ?>
        </div>
        <div>
          <?= go_label('Forma de pago') ?>
          <select name="forma_pago" class="<?= go_input_cls($errors, 'forma_pago', 'select') ?>">
            <?php foreach (go_formas_pago() as $fk => $fv): ?>
              <option value="<?= s($fk) ?>" <?= $v('forma_pago', 'transferencia') === $fk ? 'selected' : '' ?>><?= s($fv['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-2">
          <?= go_label('Concepto', true) ?>
          <input name="concepto" value="<?= s($v('concepto')) ?>" placeholder="Ej. Certificación 1ª fase reforma / Suministro cerámica y adhesivos" class="<?= go_input_cls($errors, 'concepto') ?>">
          <?= go_field_error($errors, 'concepto') ?>
        </div>

        <!-- Importes: base + IVA → total en vivo -->
        <div>
          <?= go_label('Base imponible (€)', true) ?>
          <input name="base" x-model="base" @input="calc()" inputmode="decimal" placeholder="0,00" class="<?= go_input_cls($errors, 'base') ?>">
          <?= go_field_error($errors, 'base') ?>
        </div>
        <div>
          <?= go_label('IVA', true) ?>
          <select name="iva_pct" x-model="ivaPct" @change="calc()" class="<?= go_input_cls($errors, 'iva_pct', 'select') ?>">
            <option value="10">10% (reforma de vivienda)</option>
            <option value="21">21% (general)</option>
          </select>
          <?= go_field_error($errors, 'iva_pct') ?>
        </div>
        <div class="md:col-span-2 grid grid-cols-2 gap-4 rounded-xl bg-slate-50 border border-slate-200 p-3">
          <div>
            <p class="text-[11px] text-secondary">Cuota de IVA</p>
            <p class="text-[15px] font-bold text-slate-700 tabular-nums" x-text="fmt(iva)">0,00 €</p>
          </div>
          <div>
            <p class="text-[11px] text-secondary">Total factura</p>
            <p class="text-[17px] font-bold text-indigo-700 tabular-nums" x-text="fmt(total)">0,00 €</p>
            <p class="text-[10px] text-slate-400">El servidor recalcula IVA y total al guardar.</p>
          </div>
        </div>

        <div>
          <?= go_label('Fecha de factura', true) ?>
          <input name="fecha" type="date" value="<?= s($v('fecha', date('Y-m-d'))) ?>" class="<?= go_input_cls($errors, 'fecha') ?>">
          <?= go_field_error($errors, 'fecha') ?>
        </div>
        <div>
          <?= go_label('Vencimiento') ?>
          <input name="vencimiento" type="date" value="<?= s($v('vencimiento')) ?>" class="<?= go_input_cls($errors, 'vencimiento') ?>">
          <?= go_field_error($errors, 'vencimiento') ?>
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
        <a href="<?= s($backUrl) ?>" hx-get="<?= s($backUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</a>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
          <i data-lucide="save" class="w-3.5 h-3.5"></i><?= $fac ? 'Guardar cambios' : 'Crear factura' ?>
        </button>
      </div>
    </div>
  </form>
</div>
<?= go_shared_js() ?>
