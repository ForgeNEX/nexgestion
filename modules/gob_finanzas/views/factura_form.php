<?php
/**
 * NEX Obras · gob_finanzas · D4 Factura — alta/edición (gobf_factura_form).
 * Form de página completa que postea a gobf_fac_save (HX-Redirect al listado si OK;
 * errores inline con gob_field_error + repoblado desde old). Dirección:
 *  - EMITIDA: cliente obligatorio; numeración FAC-… automática en alta.
 *  - RECIBIDA: proveedor + nº de factura del proveedor obligatorios; pedido
 *    ligado y condición de pago opcionales.
 * Base + IVA (10/21) → IVA y total calculados EN VIVO con Alpine (y SIEMPRE
 * recalculados en servidor por gobf_fac_save). La dirección solo se elige en alta.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$permissionGroupId = isset($current_group_id) ? (int)$current_group_id : null;
$canSubmit = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gob_finanzas', 'gobf_factura_form.editar', $permissionGroupId);
if (!$canSubmit) {
    echo '<div data-module-root="gob_finanzas" role="alert" class="m-4 rounded-lg border border-secondary/15 bg-surface p-4 text-primary">'
        . '<p class="font-semibold">Tu permiso de acceso no permite guardar facturas desde este formulario.</p>'
        . '<p class="mt-1 text-sm text-secondary">La acción de guardado requiere el permiso <code>gobf_factura_form.editar</code>.</p>'
        . '<a href="router.php?view=gobf_facturas" hx-get="router.php?view=gobf_facturas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="mt-3 inline-flex ' . s(ui_button_classes('secondary', 'sm')) . '">Volver a facturación</a>'
        . '</div>';
    return;
}

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? ($flash['old'] ?? []) : [];

$id  = (int)($_GET['id'] ?? 0);
$fac = $id > 0 ? gob_fetch('gob_facturas', $id) : null;
if ($id > 0 && !$fac) {
    echo '<div data-module-root="gob_finanzas" class="p-8 text-center text-secondary">'
       . '<i data-lucide="search-x" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>'
       . 'La factura #' . $id . ' no existe. '
       . '<a href="router.php?view=gobf_facturas" hx-get="router.php?view=gobf_facturas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 underline">Volver a facturación</a></div>';
    return;
}
if ($fac && in_array($fac['estado'], ['pagada', 'rectificada'], true)) {
    echo '<div data-module-root="gob_finanzas" class="p-8 text-center text-secondary">'
       . '<i data-lucide="lock" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>'
       . 'La factura ' . s($fac['numero']) . ' está ' . s($fac['estado']) . ' y no se puede editar. '
       . '<a href="router.php?view=gobf_facturas&dir=' . s($fac['direccion']) . '" hx-get="router.php?view=gobf_facturas&dir=' . s($fac['direccion']) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 underline">Volver a facturación</a></div>';
    return;
}

// Valor de campo: 1º old (tras error de validación), 2º fila BD, 3º defecto
$v = fn(string $k, $def = '') => (string)($old[$k] ?? $fac[$k] ?? $def);
$fieldLabel = static function (string $text, string $for, bool $required = false): string {
    return '<label for="' . s($for) . '" class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
        . ($required ? ' <span aria-hidden="true" class="text-red-500">*</span>' : '') . '</label>';
};

$dir = $fac ? (string)$fac['direccion'] : (string)($old['direccion'] ?? $_GET['dir'] ?? 'emitida');
if (!isset(gobf_direcciones_factura()[$dir])) $dir = 'emitida';

$clientes = gob_clients_options();
$provs    = $pdo->query("SELECT id, nombre FROM gob_proveedores WHERE estado='activo' ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obrasOpt = gob_obras_options(false);
$pedidos  = $pdo->query('SELECT id, numero, proveedor_id, importe FROM gob_pedidos ORDER BY numero DESC')->fetchAll(PDO::FETCH_ASSOC);
$ivaDef   = (float)gob_setting_get('gob_iva_def', 21);

$titulo  = $fac ? 'Editar factura ' . $fac['numero'] : ('Nueva factura ' . ($dir === 'emitida' ? 'emitida' : 'recibida'));
$backUrl = 'router.php?view=gobf_facturas&dir=' . $dir;
$saveUrl = 'router.php?view=gobf_factura_form' . ($id > 0 ? '&id=' . $id : '') . '&dir=' . $dir . '&action=gobf_fac_save';

// Estado Alpine para el cálculo en vivo (los valores llegan formateados es-ES)
$alpine = [
    'dir'    => $dir,
    'base'   => $v('base', ''),
    'ivaPct' => (string)($old['iva_pct'] ?? $fac['iva_pct'] ?? ($ivaDef > 0 ? $ivaDef : 21)),
];
?>
<div data-module-root="gob_finanzas" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('receipt', s($titulo),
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
    <div class="bg-surface rounded-xl border border-secondary/15 p-5 space-y-4">

      <?php if (!$fac): ?>
      <div class="ui-selectable-track inline-flex flex-wrap items-center gap-1 rounded-md bg-neutral p-1">
        <?php foreach (gobf_direcciones_factura() as $dk => $dv): ?>
        <a href="router.php?view=gobf_factura_form&dir=<?= s($dk) ?>" hx-get="router.php?view=gobf_factura_form&dir=<?= s($dk) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           <?= ui_selected_attribute($dir === $dk, 'current') ?>
           class="<?= s(ui_selectable_classes('segment')) ?> inline-flex h-8 items-center gap-1.5 rounded-md px-3 text-xs font-semibold">
          <i data-lucide="<?= s($dv['icon']) ?>" class="w-3.5 h-3.5"></i><?= s($dv['label']) ?>
        </a>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div class="flex items-center gap-2 px-3 py-2 rounded-lg bg-neutral border border-secondary/10 text-[12px] text-secondary">
        <i data-lucide="info" class="w-4 h-4 shrink-0"></i>
        Factura <?= s(gobf_direcciones_factura()[$dir]['label']) ?> · la dirección no se cambia al editar.
        <?php if (!empty($fac['certificacion_id'])): ?><span class="font-medium">Nace de una certificación.</span><?php endif; ?>
      </div>
      <?php endif; ?>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php if ($dir === 'emitida'): ?>
        <div>
          <?= $fieldLabel('Cliente', 'gobf-fac-client-id', true) ?>
          <select id="gobf-fac-client-id" name="client_id" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm') . (isset($errors['client_id']) ? ' gob-invalid' : '')) ?>">
            <option value="">— Selecciona cliente —</option>
            <?php foreach ($clientes as $cid => $cn): ?>
              <option value="<?= (int)$cid ?>" <?= (int)$v('client_id') === (int)$cid ? 'selected' : '' ?>><?= s($cn) ?></option>
            <?php endforeach; ?>
          </select>
          <?= gob_field_error($errors, 'client_id') ?>
        </div>
        <div>
          <?= $fieldLabel('Nº de factura', 'gobf-fac-numero-auto') ?>
          <input id="gobf-fac-numero-auto" value="<?= s($fac['numero'] ?? 'FAC-… (automático al guardar)') ?>" disabled class="<?= s(ui_field_classes('text', 'sm')) ?>">
        </div>
        <?php else: ?>
        <div>
          <?= $fieldLabel('Proveedor', 'gobf-fac-proveedor-id', true) ?>
          <select id="gobf-fac-proveedor-id" name="proveedor_id" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm') . (isset($errors['proveedor_id']) ? ' gob-invalid' : '')) ?>">
            <option value="">— Selecciona proveedor —</option>
            <?php foreach ($provs as $pid => $pn): ?>
              <option value="<?= (int)$pid ?>" <?= (int)$v('proveedor_id') === (int)$pid ? 'selected' : '' ?>><?= s($pn) ?></option>
            <?php endforeach; ?>
          </select>
          <?= gob_field_error($errors, 'proveedor_id') ?>
        </div>
        <div>
          <?= $fieldLabel('Nº de factura del proveedor', 'gobf-fac-numero', true) ?>
          <input id="gobf-fac-numero" name="numero" value="<?= s($v('numero')) ?>" placeholder="Ej. A-2026/0871" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['numero']) ? ' gob-invalid' : '')) ?>">
          <?= gob_field_error($errors, 'numero') ?>
        </div>
        <div>
          <?= $fieldLabel('Pedido ligado (opcional)', 'gobf-fac-pedido-id') ?>
          <select id="gobf-fac-pedido-id" name="pedido_id" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm') . (isset($errors['pedido_id']) ? ' gob-invalid' : '')) ?>">
            <option value="0">— Sin pedido —</option>
            <?php foreach ($pedidos as $pe): ?>
              <option value="<?= (int)$pe['id'] ?>" <?= (int)$v('pedido_id') === (int)$pe['id'] ? 'selected' : '' ?>><?= s($pe['numero']) ?> · <?= gob_money($pe['importe']) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="text-[10.5px] text-secondary mt-1">Si el pedido ya imputó coste al recibirse, pagar esta factura NO lo duplicará.</p>
          <?= gob_field_error($errors, 'pedido_id') ?>
        </div>
        <div>
          <?= $fieldLabel('Condición de pago', 'gobf-fac-condicion-pago') ?>
          <select id="gobf-fac-condicion-pago" name="condicion_pago" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm') . (isset($errors['condicion_pago']) ? ' gob-invalid' : '')) ?>">
            <option value="">— Sin especificar —</option>
            <?php foreach (gobf_condiciones_pago() as $ck => $cv): ?>
              <option value="<?= s($ck) ?>" <?= $v('condicion_pago') === $ck ? 'selected' : '' ?>><?= s($cv['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>

        <div>
          <?= $fieldLabel('Obra (opcional)', 'gobf-fac-obra-id') ?>
          <select id="gobf-fac-obra-id" name="obra_id" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm') . (isset($errors['obra_id']) ? ' gob-invalid' : '')) ?>">
            <option value="0">— Sin obra —</option>
            <?php foreach ($obrasOpt as $oid => $lbl): ?>
              <option value="<?= (int)$oid ?>" <?= (int)$v('obra_id') === (int)$oid ? 'selected' : '' ?>><?= s($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($dir === 'recibida'): ?><p class="text-[10.5px] text-secondary mt-1">Con obra, al pagarla imputa coste real de materiales.</p><?php endif; ?>
          <?= gob_field_error($errors, 'obra_id') ?>
        </div>
        <div>
          <?= $fieldLabel('Forma de pago', 'gobf-fac-forma-pago') ?>
          <select id="gobf-fac-forma-pago" name="forma_pago" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm') . (isset($errors['forma_pago']) ? ' gob-invalid' : '')) ?>">
            <?php foreach (gob_formas_pago() as $fk => $fv): ?>
              <option value="<?= s($fk) ?>" <?= $v('forma_pago', 'transferencia') === $fk ? 'selected' : '' ?>><?= s($fv['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-2">
          <?= $fieldLabel('Concepto', 'gobf-fac-concepto', true) ?>
          <input id="gobf-fac-concepto" name="concepto" value="<?= s($v('concepto')) ?>" placeholder="Ej. Certificación 1ª fase reforma / Suministro cerámica y adhesivos" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['concepto']) ? ' gob-invalid' : '')) ?>">
          <?= gob_field_error($errors, 'concepto') ?>
        </div>

        <!-- Importes: base + IVA → total en vivo -->
        <div>
          <?= $fieldLabel('Base imponible (€)', 'gobf-fac-base', true) ?>
          <input id="gobf-fac-base" name="base" x-model="base" @input="calc()" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['base']) ? ' gob-invalid' : '')) ?>">
          <?= gob_field_error($errors, 'base') ?>
        </div>
        <div>
          <?= $fieldLabel('IVA', 'gobf-fac-iva-pct', true) ?>
          <select id="gobf-fac-iva-pct" name="iva_pct" x-model="ivaPct" @change="calc()" data-core-select data-core-select-engine="native" data-core-select-search="false" class="<?= s(ui_field_classes('select', 'sm') . (isset($errors['iva_pct']) ? ' gob-invalid' : '')) ?>">
            <option value="10">10% (reforma de vivienda)</option>
            <option value="21">21% (general)</option>
          </select>
          <?= gob_field_error($errors, 'iva_pct') ?>
        </div>
        <div class="md:col-span-2 grid grid-cols-2 gap-4 rounded-xl bg-neutral border border-secondary/10 p-3">
          <div>
            <p class="text-[11px] text-secondary">Cuota de IVA</p>
            <p class="text-[15px] font-bold text-primary tabular-nums" x-text="fmt(iva)">0,00 €</p>
          </div>
          <div>
            <p class="text-[11px] text-secondary">Total factura</p>
            <p class="text-[17px] font-bold text-tertiary tabular-nums" x-text="fmt(total)">0,00 €</p>
            <p class="text-[10px] text-secondary">El servidor recalcula IVA y total al guardar.</p>
          </div>
        </div>

        <div>
          <?= $fieldLabel('Fecha de factura', 'gobf-fac-fecha', true) ?>
          <input id="gobf-fac-fecha" name="fecha" type="date" data-core-datepicker value="<?= s($v('fecha', date('Y-m-d'))) ?>" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['fecha']) ? ' gob-invalid' : '')) ?>">
          <?= gob_field_error($errors, 'fecha') ?>
        </div>
        <div>
          <?= $fieldLabel('Vencimiento', 'gobf-fac-vencimiento') ?>
          <input id="gobf-fac-vencimiento" name="vencimiento" type="date" data-core-datepicker value="<?= s($v('vencimiento')) ?>" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['vencimiento']) ? ' gob-invalid' : '')) ?>">
          <?= gob_field_error($errors, 'vencimiento') ?>
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-2 border-t border-secondary/10">
        <a href="<?= s($backUrl) ?>" hx-get="<?= s($backUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= s(ui_button_classes('secondary', 'sm')) ?> inline-flex">Cancelar</a>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex items-center gap-1.5">
          <i data-lucide="save" class="w-3.5 h-3.5"></i><?= $fac ? 'Guardar cambios' : 'Crear factura' ?>
        </button>
      </div>
    </div>
  </form>
</div>
<?= gob_shared_js() ?>
