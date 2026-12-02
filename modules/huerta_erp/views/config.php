<?php
/**
 * Grupo Huerta · Configuración (hue_config).
 * Capa base del CRM en 3 pestañas sobre hue_settings (hue_setting_get/set):
 *   · empresa    → datos fiscales/contacto (claves hue_empresa_*) → cfg_empresa_save
 *   · parametros → parámetros del motor (GG/BI/indirectos por defecto, umbral de
 *                  desviación, IVA por defecto, días de alerta) → cfg_params_save
 *   · marca      → condiciones comerciales y textos legales de los documentos
 *                  + VISTA PREVIA en vivo del membrete PDF (estilo hue_pdf_shell)
 *                  → cfg_marca_save
 * SIN usuarios/roles/seguridad/backup: los provee el core NEXGESTION.
 */

require_once __DIR__ . '/../includes/ui.php';
hue_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && isset($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && isset($flash['old'])    ? $flash['old']    : [];
$puedeGestionar = hue_puede_ver('hue_config', 'gestionar');

$tab = (string)($_GET['tab'] ?? 'empresa');
if (!in_array($tab, ['empresa', 'parametros', 'marca'], true)) $tab = 'empresa';

// Valor de un campo: primero 'old' (repoblar tras error), luego hue_settings.
$val = fn(string $post, string $clave, string $def = '') => (string)($old[$post] ?? hue_setting_get($clave, $def));

$empresa = [
    'nombre'    => $val('nombre', 'hue_empresa_nombre'),
    'cif'       => $val('cif', 'hue_empresa_cif'),
    'direccion' => $val('direccion', 'hue_empresa_direccion'),
    'telefono'  => $val('telefono', 'hue_empresa_telefono'),
    'email'     => $val('email', 'hue_empresa_email'),
    'logo_url'  => $val('logo_url', 'hue_empresa_logo_url'),
];
$params = [
    'gg_pct'            => $val('gg_pct', 'hue_gg_pct_def', '13'),
    'bi_pct'            => $val('bi_pct', 'hue_bi_pct_def', '6'),
    'indirectos_pct'    => $val('indirectos_pct', 'hue_indirectos_pct_def', '3'),
    'umbral_desviacion' => $val('umbral_desviacion', 'hue_umbral_desviacion', '10'),
    'iva_def'           => $val('iva_def', 'hue_iva_def', '21'),
    'dias_alerta'       => $val('dias_alerta', 'hue_dias_alerta', '30'),
];
// Modo demo del portal publico: la casilla refleja lo enviado si hubo errores
// de validacion, y si no, el ajuste guardado.
$portalDemo = array_key_exists('portal_demo', $old)
    ? ((string)$old['portal_demo'] === '1')
    : ((string)hue_setting_get('hue_portal_demo', '0') === '1');

$condiciones = $val('condiciones_comerciales', 'hue_condiciones_comerciales');
$legales     = $val('textos_legales', 'hue_textos_legales');

$tabUrl = fn(string $t) => 'router.php?view=hue_config&tab=' . $t;
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('settings', 'Configuración · Reformas', 'Datos de empresa, parámetros del motor y marca en documentos (usuarios y seguridad los gestiona el core NEXGESTION)') ?>

  <?= hue_tabs([
      'empresa'    => ['label' => 'Datos de empresa', 'url' => $tabUrl('empresa'), 'icon' => 'building-2'],
      'parametros' => ['label' => 'Parámetros del motor', 'url' => $tabUrl('parametros'), 'icon' => 'sliders-horizontal'],
      'marca'      => ['label' => 'Marca en documentos', 'url' => $tabUrl('marca'), 'icon' => 'file-badge'],
  ], $tab) ?>

  <?php if ($tab === 'empresa'): ?>
  <div class="bg-surface rounded-xl border border-secondary/10 p-5 max-w-3xl">
    <h3 class="text-[14px] font-bold text-primary mb-1 flex items-center gap-2"><i data-lucide="building-2" class="w-4 h-4 text-secondary"></i>Datos de empresa</h3>
    <p class="text-[11.5px] text-secondary mb-4">Se estampan en presupuestos, certificados, pedidos y en el portal del cliente.</p>
    <?php if (!$puedeGestionar): ?><p role="status" class="text-sm text-secondary mb-3">Tienes acceso de solo lectura a esta configuración.</p><?php endif; ?>
    <form hx-post="router.php?view=hue_config&action=cfg_empresa_save&tab=empresa" hx-target="#main-content" hx-swap="innerHTML">
      <fieldset <?= $puedeGestionar ? '' : 'disabled' ?> class="w-full min-w-0 border-0 p-0 m-0">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div><?= hue_label('Nombre / razón social', true) ?>
          <input name="nombre" value="<?= s($empresa['nombre']) ?>" required class="<?= hue_input_cls($errors, 'nombre') ?>"><?= hue_field_error($errors, 'nombre') ?></div>
        <div><?= hue_label('CIF / NIF') ?>
          <input name="cif" value="<?= s($empresa['cif']) ?>" placeholder="B43123456" class="<?= hue_input_cls($errors, 'cif') ?>"><?= hue_field_error($errors, 'cif') ?></div>
        <div class="sm:col-span-2"><?= hue_label('Dirección') ?>
          <input name="direccion" value="<?= s($empresa['direccion']) ?>" class="<?= hue_input_cls($errors, 'direccion') ?>"><?= hue_field_error($errors, 'direccion') ?></div>
        <div><?= hue_label('Teléfono') ?>
          <input name="telefono" value="<?= s($empresa['telefono']) ?>" class="<?= hue_input_cls($errors, 'telefono') ?>"><?= hue_field_error($errors, 'telefono') ?></div>
        <div><?= hue_label('Email') ?>
          <input name="email" value="<?= s($empresa['email']) ?>" placeholder="info@empresa.es" class="<?= hue_input_cls($errors, 'email') ?>"><?= hue_field_error($errors, 'email') ?></div>
        <div class="sm:col-span-2"><?= hue_label('Logo (URL)') ?>
          <input name="logo_url" value="<?= s($empresa['logo_url']) ?>" placeholder="https://…/logo.png" class="<?= hue_input_cls($errors, 'logo_url') ?>"><?= hue_field_error($errors, 'logo_url') ?>
          <p class="text-[10.5px] text-secondary mt-1">Si queda vacío, los documentos usan la inicial del nombre como monograma.</p></div>
      </div>
      <?php if ($puedeGestionar): ?>
      <div class="flex justify-end mt-4">
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar datos de empresa</button>
      </div>
      <?php endif; ?>
      </fieldset>
    </form>
  </div>

  <?php elseif ($tab === 'parametros'): ?>
  <div class="bg-surface rounded-xl border border-secondary/10 p-5 max-w-3xl">
    <h3 class="text-[14px] font-bold text-primary mb-1 flex items-center gap-2"><i data-lucide="sliders-horizontal" class="w-4 h-4 text-secondary"></i>Parámetros del motor</h3>
    <div class="flex items-start gap-2 bg-surface-muted border border-secondary/10 rounded-lg px-3 py-2 mb-4">
      <i data-lucide="zap" class="w-4 h-4 text-secondary mt-0.5 shrink-0"></i>
      <p class="text-[11.5px] text-primary leading-snug">Estos valores alimentan el <strong>motor de presupuestos al instante</strong>: el asistente precarga GG/BI/indirectos e IVA en cada presupuesto nuevo, y Finanzas usa el umbral de desviación y los días de alerta para avisar.</p>
    </div>
    <?php if (!$puedeGestionar): ?><p role="status" class="text-sm text-secondary mb-3">Tienes acceso de solo lectura a esta configuración.</p><?php endif; ?>
    <form hx-post="router.php?view=hue_config&action=cfg_params_save&tab=parametros" hx-target="#main-content" hx-swap="innerHTML">
      <fieldset <?= $puedeGestionar ? '' : 'disabled' ?> class="w-full min-w-0 border-0 p-0 m-0">
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div><?= hue_label('Gastos generales por defecto (%)', true) ?>
          <input name="gg_pct" value="<?= s($params['gg_pct']) ?>" required inputmode="decimal" class="<?= hue_input_cls($errors, 'gg_pct') ?>"><?= hue_field_error($errors, 'gg_pct') ?></div>
        <div><?= hue_label('Beneficio industrial por defecto (%)', true) ?>
          <input name="bi_pct" value="<?= s($params['bi_pct']) ?>" required inputmode="decimal" class="<?= hue_input_cls($errors, 'bi_pct') ?>"><?= hue_field_error($errors, 'bi_pct') ?></div>
        <div><?= hue_label('Costes indirectos por defecto (%)', true) ?>
          <input name="indirectos_pct" value="<?= s($params['indirectos_pct']) ?>" required inputmode="decimal" class="<?= hue_input_cls($errors, 'indirectos_pct') ?>"><?= hue_field_error($errors, 'indirectos_pct') ?></div>
        <div><?= hue_label('Umbral de desviación (%)', true) ?>
          <input name="umbral_desviacion" value="<?= s($params['umbral_desviacion']) ?>" required inputmode="decimal" class="<?= hue_input_cls($errors, 'umbral_desviacion') ?>"><?= hue_field_error($errors, 'umbral_desviacion') ?>
          <p class="text-[10.5px] text-secondary mt-1">Coste real vs baseline: por encima, la obra pasa a "en riesgo".</p></div>
        <div><?= hue_label('IVA por defecto (%)', true) ?>
          <input name="iva_def" value="<?= s($params['iva_def']) ?>" required inputmode="decimal" class="<?= hue_input_cls($errors, 'iva_def') ?>"><?= hue_field_error($errors, 'iva_def') ?>
          <p class="text-[10.5px] text-secondary mt-1">21 general · 10 reducido en reformas de vivienda.</p></div>
        <div><?= hue_label('Días de alerta de vencimientos', true) ?>
          <input name="dias_alerta" value="<?= s($params['dias_alerta']) ?>" required inputmode="numeric" class="<?= hue_input_cls($errors, 'dias_alerta') ?>"><?= hue_field_error($errors, 'dias_alerta') ?>
          <p class="text-[10.5px] text-secondary mt-1">Validez de presupuestos, avales, PRL, cobros…</p></div>
      </div>
      <div class="mt-4 pt-3 border-t border-secondary/10">
        <?= hue_label('Portal del cliente') ?>
        <input type="hidden" name="portal_demo" value="0">
        <label class="flex items-start gap-2 mt-1">
          <input type="checkbox" name="portal_demo" value="1" <?= $portalDemo ? 'checked' : '' ?>
                 class="<?= s(ui_field_classes('choice')) ?> mt-0.5">
          <span class="text-[12.5px] text-primary">Modo demostración: entrar sin código
            <span class="block text-[10.5px] text-secondary">Con esta casilla marcada, el portal público lista todos tus clientes y deja entrar sin código de acceso. Úsala solo para enseñar el producto: en uso real, déjala desmarcada y facilita a cada cliente su código (lo ves en su ficha).</span>
          </span>
        </label>
      </div>
      <div class="mt-4 pt-3 border-t border-secondary/10 grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div><?= hue_label('Vista de facturación del core') ?>
          <input name="core_facturacion_vista" value="<?= s((string)($old['core_facturacion_vista'] ?? preg_replace('#^router\.php\?view=#', '', hue_core_facturacion_url()))) ?>" placeholder="invoices" class="<?= hue_input_cls($errors, 'core_facturacion_vista') ?>"><?= hue_field_error($errors, 'core_facturacion_vista') ?>
          <p class="text-[10.5px] text-secondary mt-1">Las facturas se emiten en el core: certificaciones, clientes y cobros enlazan a esta vista.</p></div>
      </div>
      <?php if ($puedeGestionar): ?>
      <div class="flex justify-end mt-4">
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar parámetros</button>
      </div>
      <?php endif; ?>
      </fieldset>
    </form>
  </div>

  <?php else: /* marca */ ?>
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start"
       x-data='{ cond: <?= json_encode($condiciones, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, legal: <?= json_encode($legales, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?> }'>
    <div class="bg-surface rounded-xl border border-secondary/10 p-5">
      <h3 class="text-[14px] font-bold text-primary mb-1 flex items-center gap-2"><i data-lucide="file-badge" class="w-4 h-4 text-secondary"></i>Marca en documentos</h3>
      <p class="text-[11.5px] text-secondary mb-4">Condiciones y textos legales que acompañan a cada presupuesto, contrato y certificado. La vista previa se actualiza mientras escribes.</p>
      <?php if (!$puedeGestionar): ?><p role="status" class="text-sm text-secondary mb-3">Tienes acceso de solo lectura a esta configuración.</p><?php endif; ?>
      <form hx-post="router.php?view=hue_config&action=cfg_marca_save&tab=marca" hx-target="#main-content" hx-swap="innerHTML">
        <fieldset <?= $puedeGestionar ? '' : 'disabled' ?> class="w-full min-w-0 border-0 p-0 m-0">
        <div class="mb-3"><?= hue_label('Condiciones comerciales', true) ?>
          <textarea name="condiciones_comerciales" x-model="cond" rows="6" required class="<?= hue_input_cls($errors, 'condiciones_comerciales', 'textarea') ?>"></textarea><?= hue_field_error($errors, 'condiciones_comerciales') ?></div>
        <div class="mb-3"><?= hue_label('Textos legales', true) ?>
          <textarea name="textos_legales" x-model="legal" rows="6" required class="<?= hue_input_cls($errors, 'textos_legales', 'textarea') ?>"></textarea><?= hue_field_error($errors, 'textos_legales') ?></div>
        <?php if ($puedeGestionar): ?><div class="flex justify-end">
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar marca</button>
        </div><?php endif; ?>
        </fieldset>
      </form>
    </div>

    <!-- Vista previa del membrete PDF (mismo estilo que hue_pdf_shell) -->
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="px-4 py-2.5 border-b border-secondary/10 bg-surface-muted flex items-center gap-2">
        <i data-lucide="eye" class="w-3.5 h-3.5 text-secondary"></i>
        <p class="text-[12px] font-semibold text-primary">Vista previa · así saldrán tus documentos PDF</p>
      </div>
      <div class="p-4 bg-surface-muted">
        <div class="bg-white shadow-lg mx-auto max-w-[560px] p-6" style="font-family:'Segoe UI',Arial,sans-serif;color:#0f172a">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #0f172a;padding-bottom:10px;margin-bottom:12px">
            <div style="display:flex;gap:10px;align-items:center">
              <?php if ($empresa['logo_url'] !== ''): ?>
                <img src="<?= s($empresa['logo_url']) ?>" alt="logo" style="height:34px">
              <?php else: ?>
                <div style="width:34px;height:34px;border-radius:8px;background:#6366f1;color:#fff;font-weight:700;font-size:17px;display:flex;align-items:center;justify-content:center"><?= s($empresa['nombre'] !== '' ? mb_substr($empresa['nombre'], 0, 1) : 'E') ?></div>
              <?php endif; ?>
              <div>
                <div style="font-weight:700;font-size:13px"><?= s($empresa['nombre'] ?: 'Tu empresa') ?></div>
                <div style="color:#64748b;font-size:9.5px"><?= s(trim($empresa['direccion'] . ($empresa['cif'] !== '' ? ' · CIF ' . $empresa['cif'] : ''), ' ·')) ?></div>
                <div style="color:#64748b;font-size:9.5px"><?= s(trim($empresa['telefono'] . ' · ' . $empresa['email'], ' ·')) ?></div>
              </div>
            </div>
            <div style="color:#64748b;font-size:10px;text-align:right;line-height:1.5"><strong>PRESUPUESTO PRE-<?= date('Y') ?>-0001</strong><br>Fecha: <?= date('d/m/Y') ?></div>
          </div>
          <div style="font-size:10.5px;color:#94a3b8;border:1px dashed #cbd5e1;border-radius:6px;padding:14px;text-align:center;margin-bottom:12px">… capítulos y partidas del documento …</div>
          <div style="font-size:11px;font-weight:700;margin:10px 0 4px;padding-bottom:3px;border-bottom:1px solid #cbd5e1">Condiciones comerciales</div>
          <p style="font-size:9.8px;color:#475569;line-height:1.5;margin:0;white-space:pre-line" x-text="cond || '— sin condiciones comerciales —'"></p>
          <div style="margin-top:12px;padding-top:8px;border-top:1px solid #cbd5e1">
            <p style="font-size:8.8px;color:#94a3b8;line-height:1.5;margin:0;white-space:pre-line" x-text="legal || '— sin textos legales —'"></p>
          </div>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
<?= hue_shared_js() ?>
