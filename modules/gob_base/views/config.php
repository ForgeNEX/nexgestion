<?php
/**
 * NEX Obras · Configuración (gobc_config).
 * Capa base del CRM en 3 pestañas sobre gob_settings (gob_setting_get/set):
 *   · empresa    → datos fiscales/contacto (claves gob_empresa_*) → gobc_cfg_empresa_save
 *   · parametros → parámetros del motor (GG/BI/indirectos por defecto, umbral de
 *                  desviación, IVA por defecto, días de alerta) → gobc_cfg_params_save
 *   · marca      → condiciones comerciales y textos legales de los documentos
 *                  + VISTA PREVIA en vivo del membrete PDF (estilo gob_pdf_shell)
 *                  → gobc_cfg_marca_save
 * SIN usuarios/roles/seguridad/backup: los provee el core NEXGESTION.
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && isset($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && isset($flash['old'])    ? $flash['old']    : [];

$tab = (string)($_GET['tab'] ?? 'empresa');
if (!in_array($tab, ['empresa', 'parametros', 'marca', 'catalogos'], true)) $tab = 'empresa';

// ── Pestaña catálogos: registro filtrado a módulos instalados ────────────────
$catRegistry = [];
$catMod = trim((string)($_GET['mod'] ?? ''));
// Sentinel de la fila especial "Etapas del pipeline" (gob_seguimientos::gob_etapas):
// NO es un catálogo simple de overrides (gob_catalogos), así que vive fuera del
// registro genérico y tiene su propio bloque de render más abajo.
$catEtapasSentinel = '__gobs_etapas';
$isEtapasPanel = false;
if ($tab === 'catalogos') {
    foreach (gob_catalog_registry() as $cTipo => [$cTitulo, $cSlug, $cFn]) {
        $cLib = __DIR__ . '/../../' . $cSlug . '/lib.php';
        if ($cSlug !== 'gob_base' && !is_file($cLib)) continue;
        if ($cSlug !== 'gob_base') require_once $cLib;
        if (!function_exists($cFn)) continue;
        $catRegistry[$cTipo] = [$cTitulo, $cSlug, $cFn];
    }
    $catTipo = trim((string)($_GET['tipo'] ?? ''));
    if ($catTipo === $catEtapasSentinel && gob_module_active('gob_seguimientos')) {
        $isEtapasPanel = true;
    } elseif (!isset($catRegistry[$catTipo])) {
        $catTipo = '';
        foreach ($catRegistry as $cTipo => [, $cSlug]) {
            if ($catMod === '' || $cSlug === $catMod) { $catTipo = $cTipo; break; }
        }
    }
}

// Valor de un campo: primero 'old' (repoblar tras error), luego gob_settings.
$val = fn(string $post, string $clave, string $def = '') => (string)($old[$post] ?? gob_setting_get($clave, $def));

$empresa = [
    'nombre'    => $val('nombre', 'gob_empresa_nombre'),
    'cif'       => $val('cif', 'gob_empresa_cif'),
    'direccion' => $val('direccion', 'gob_empresa_direccion'),
    'telefono'  => $val('telefono', 'gob_empresa_telefono'),
    'email'     => $val('email', 'gob_empresa_email'),
    'logo_url'  => $val('logo_url', 'gob_empresa_logo_url'),
];
$params = [
    'gg_pct'            => $val('gg_pct', 'gob_gg_pct_def', '13'),
    'bi_pct'            => $val('bi_pct', 'gob_bi_pct_def', '6'),
    'indirectos_pct'    => $val('indirectos_pct', 'gob_indirectos_pct_def', '3'),
    'umbral_desviacion' => $val('umbral_desviacion', 'gob_umbral_desviacion', '10'),
    'iva_def'           => $val('iva_def', 'gob_iva_def', '21'),
    'dias_alerta'       => $val('dias_alerta', 'gob_dias_alerta', '30'),
];
$condiciones = $val('condiciones_comerciales', 'gob_condiciones_comerciales');
$legales     = $val('textos_legales', 'gob_textos_legales');

$tabUrl = fn(string $t) => 'router.php?view=gobc_config&tab=' . $t;
?>
<div data-module-root="gob_base" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('settings', 'Configuración', 'Datos de empresa, parámetros del motor y marca en documentos (usuarios y seguridad los gestiona el core NEXGESTION)') ?>

  <?= gob_tabs([
      'empresa'    => ['label' => 'Datos de empresa', 'url' => $tabUrl('empresa'), 'icon' => 'building-2'],
      'parametros' => ['label' => 'Parámetros del motor', 'url' => $tabUrl('parametros'), 'icon' => 'sliders-horizontal'],
      'marca'      => ['label' => 'Marca en documentos', 'url' => $tabUrl('marca'), 'icon' => 'file-badge'],
      'catalogos'  => ['label' => 'Catálogos y listas', 'url' => $tabUrl('catalogos'), 'icon' => 'list-checks'],
  ], $tab) ?>

  <?php if ($tab === 'empresa'): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-5 max-w-3xl">
    <h3 class="text-[14px] font-bold text-slate-900 mb-1 flex items-center gap-2"><i data-lucide="building-2" class="w-4 h-4 text-indigo-500"></i>Datos de empresa</h3>
    <p class="text-[11.5px] text-slate-500 mb-4">Se estampan en presupuestos, certificados, facturas PDF y en el portal del cliente.</p>
    <div class="flex items-center gap-2 mb-4 flex-wrap">
      <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-300 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100 cursor-pointer">
        <i data-lucide="file-up" class="w-3.5 h-3.5"></i>Rellenar desde un PDF
        <input type="file" accept=".pdf,application/pdf" class="hidden" onchange="gobcEmpresaPdf(this)">
      </label>
      <span id="gobc-emp-pdf-msg" class="text-[11px] text-slate-500"></span>
    </div>
    <form hx-post="router.php?view=gobc_config&action=gobc_cfg_empresa_save&tab=empresa" hx-target="#main-content" hx-swap="innerHTML">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div><?= gob_label('Nombre / razón social', true) ?>
          <input name="nombre" value="<?= s($empresa['nombre']) ?>" required class="<?= gob_input_cls($errors, 'nombre') ?>"><?= gob_field_error($errors, 'nombre') ?></div>
        <div><?= gob_label('CIF / NIF') ?>
          <input id="gobc-emp-cif" name="cif" value="<?= s($empresa['cif']) ?>" placeholder="B91723044" class="<?= gob_input_cls($errors, 'cif') ?>"><?= gob_field_error($errors, 'cif') ?></div>
        <div class="sm:col-span-2"><?= gob_label('Dirección') ?>
          <input name="direccion" value="<?= s($empresa['direccion']) ?>" class="<?= gob_input_cls($errors, 'direccion') ?>"><?= gob_field_error($errors, 'direccion') ?></div>
        <div><?= gob_label('Teléfono') ?>
          <input id="gobc-emp-telefono" name="telefono" value="<?= s($empresa['telefono']) ?>" class="<?= gob_input_cls($errors, 'telefono') ?>"><?= gob_field_error($errors, 'telefono') ?></div>
        <div><?= gob_label('Email') ?>
          <input id="gobc-emp-email" name="email" value="<?= s($empresa['email']) ?>" placeholder="info@empresa.es" class="<?= gob_input_cls($errors, 'email') ?>"><?= gob_field_error($errors, 'email') ?></div>
        <div class="sm:col-span-2"><?= gob_label('Logo (URL)') ?>
          <input name="logo_url" value="<?= s($empresa['logo_url']) ?>" placeholder="https://…/logo.png" class="<?= gob_input_cls($errors, 'logo_url') ?>"><?= gob_field_error($errors, 'logo_url') ?>
          <p class="text-[10.5px] text-slate-400 mt-1">Si queda vacío, los documentos usan la inicial del nombre como monograma.</p></div>
      </div>
      <div class="flex justify-end mt-4">
        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-[12.5px] font-semibold text-white bg-indigo-600 hover:bg-indigo-500"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar datos de empresa</button>
      </div>
    </form>
  </div>
  <script data-fragment-script="gobc-empresa-pdf">
    window.gobcEmpresaPdf = function (input) {
      var f = input.files && input.files[0];
      if (!f) return;
      var msg = document.getElementById('gobc-emp-pdf-msg');
      msg.textContent = 'Leyendo «' + f.name + '»…';
      var fd = new FormData();
      fd.append('empresa_pdf', f);
      fetch('router.php?view=gobc_config&action=gobc_cfg_empresa_pdf', {
        method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin'
      }).then(function (r) { return r.json(); }).then(function (j) {
        msg.textContent = (j && j.msg) ? j.msg : 'No se pudo leer el fichero.';
        if (j && j.ok && j.campos) {
          if (j.campos.cif) document.getElementById('gobc-emp-cif').value = j.campos.cif;
          if (j.campos.email) document.getElementById('gobc-emp-email').value = j.campos.email;
          if (j.campos.telefono) document.getElementById('gobc-emp-telefono').value = j.campos.telefono;
        }
      }).catch(function () { msg.textContent = 'Error de red al subir el fichero.'; });
      input.value = '';
    };
  </script>

  <?php elseif ($tab === 'parametros'): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-5 max-w-3xl">
    <h3 class="text-[14px] font-bold text-slate-900 mb-1 flex items-center gap-2"><i data-lucide="sliders-horizontal" class="w-4 h-4 text-indigo-500"></i>Parámetros del motor</h3>
    <div class="flex items-start gap-2 bg-indigo-50 border border-indigo-100 rounded-lg px-3 py-2 mb-4">
      <i data-lucide="zap" class="w-4 h-4 text-indigo-500 mt-0.5 shrink-0"></i>
      <p class="text-[11.5px] text-indigo-900 leading-snug">Estos valores alimentan el <strong>motor de presupuestos al instante</strong>: el asistente precarga GG/BI/indirectos e IVA en cada presupuesto nuevo, y Finanzas usa el umbral de desviación y los días de alerta para avisar.</p>
    </div>
    <?php // Los min/max replican EXACTAMENTE los del servidor (gobc_cfg_params_save):
          // el navegador bloquea el envío y el servidor vuelve a validar. ?>
    <form hx-post="router.php?view=gobc_config&action=gobc_cfg_params_save&tab=parametros" hx-target="#main-content" hx-swap="innerHTML">
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div><?= gob_label('Gastos generales por defecto (%)', true) ?>
          <input name="gg_pct" value="<?= s($params['gg_pct']) ?>" required inputmode="decimal" data-gob-num data-gob-min="0" data-gob-max="100" title="Un porcentaje entre 0 y 100 (admite coma decimal)." class="<?= gob_input_cls($errors, 'gg_pct') ?>"><?= gob_field_error($errors, 'gg_pct') ?></div>
        <div><?= gob_label('Beneficio industrial por defecto (%)', true) ?>
          <input name="bi_pct" value="<?= s($params['bi_pct']) ?>" required inputmode="decimal" data-gob-num data-gob-min="0" data-gob-max="100" title="Un porcentaje entre 0 y 100 (admite coma decimal)." class="<?= gob_input_cls($errors, 'bi_pct') ?>"><?= gob_field_error($errors, 'bi_pct') ?></div>
        <div><?= gob_label('Costes indirectos por defecto (%)', true) ?>
          <input name="indirectos_pct" value="<?= s($params['indirectos_pct']) ?>" required inputmode="decimal" data-gob-num data-gob-min="0" data-gob-max="100" title="Un porcentaje entre 0 y 100 (admite coma decimal)." class="<?= gob_input_cls($errors, 'indirectos_pct') ?>"><?= gob_field_error($errors, 'indirectos_pct') ?></div>
        <div><?= gob_label('Umbral de desviación (%)', true) ?>
          <input name="umbral_desviacion" value="<?= s($params['umbral_desviacion']) ?>" required inputmode="decimal" data-gob-num data-gob-min="0" data-gob-max="100" title="Un porcentaje entre 0 y 100 (admite coma decimal)." class="<?= gob_input_cls($errors, 'umbral_desviacion') ?>"><?= gob_field_error($errors, 'umbral_desviacion') ?>
          <p class="text-[10.5px] text-slate-400 mt-1">Coste real vs baseline: por encima, la obra pasa a "en riesgo".</p></div>
        <div><?= gob_label('IVA por defecto (%)', true) ?>
          <input name="iva_def" value="<?= s($params['iva_def']) ?>" required inputmode="decimal" data-gob-num data-gob-min="0" data-gob-max="100" title="Un porcentaje entre 0 y 100 (admite coma decimal)." class="<?= gob_input_cls($errors, 'iva_def') ?>"><?= gob_field_error($errors, 'iva_def') ?>
          <p class="text-[10.5px] text-slate-400 mt-1">21 general · 10 reducido en reformas de vivienda. Entre 0 y 100.</p></div>
        <div><?= gob_label('Días de alerta de vencimientos', true) ?>
          <input name="dias_alerta" value="<?= s($params['dias_alerta']) ?>" required inputmode="numeric" data-gob-num data-gob-min="1" data-gob-max="365" data-gob-int title="Un número entero de días entre 1 y 365." class="<?= gob_input_cls($errors, 'dias_alerta') ?>"><?= gob_field_error($errors, 'dias_alerta') ?>
          <p class="text-[10.5px] text-slate-400 mt-1">Validez de presupuestos, avales, PRL, garantías…</p></div>
      </div>
      <div class="flex justify-end mt-4">
        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-[12.5px] font-semibold text-white bg-indigo-600 hover:bg-indigo-500"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar parámetros</button>
      </div>
    </form>
  </div>

  <?php
    // ── Historial de cambios de los parámetros del motor (gob_auditoria) ──
    // gobc_cfg_params_save ya audita cada campo que cambia (modulo='config',
    // entidad='gob_settings', campo=clave del setting); aquí solo se lee.
    $paramsAuditCampos = ['gob_gg_pct_def', 'gob_bi_pct_def', 'gob_indirectos_pct_def', 'gob_umbral_desviacion', 'gob_iva_def', 'gob_dias_alerta'];
    $paramsAuditLabels = [
        'gob_gg_pct_def'         => 'Gastos generales %',
        'gob_bi_pct_def'         => 'Beneficio industrial %',
        'gob_indirectos_pct_def' => 'Costes indirectos %',
        'gob_umbral_desviacion'  => 'Umbral de desviación %',
        'gob_iva_def'            => 'IVA por defecto %',
        'gob_dias_alerta'        => 'Días de alerta',
    ];
    $paramsHistorial = [];
    try {
        $ph = implode(',', array_fill(0, count($paramsAuditCampos), '?'));
        $stH = $GLOBALS['pdo']->prepare("SELECT * FROM gob_auditoria WHERE modulo = 'config' AND entidad = 'gob_settings' AND campo IN ($ph) ORDER BY created_at DESC, id DESC LIMIT 100");
        $stH->execute($paramsAuditCampos);
        $paramsHistorial = $stH->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    $paramsUsuarios = gob_users_options();
  ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-5 max-w-3xl mt-4">
    <h3 class="text-[13px] font-bold text-slate-900 mb-1 flex items-center gap-2"><i data-lucide="history" class="w-4 h-4 text-indigo-500"></i>Historial de cambios</h3>
    <p class="text-[11.5px] text-slate-500 mb-3">Últimos 100 cambios en los parámetros del motor (quién, cuándo y qué valor tenía antes).</p>
    <div class="overflow-x-auto">
    <table class="w-full text-[12px]">
      <thead><tr class="text-left text-[10.5px] uppercase tracking-wide text-slate-400 border-b border-slate-100">
        <th class="py-1.5 pr-2">Fecha</th><th class="py-1.5 pr-2">Usuario</th><th class="py-1.5 pr-2">Campo</th><th class="py-1.5 pr-2">Valor anterior → nuevo</th></tr></thead>
      <tbody>
      <?php if (!$paramsHistorial): ?>
        <?= gob_empty(4, 'Sin cambios registrados todavía.', 'history') ?>
      <?php else: foreach ($paramsHistorial as $h): ?>
        <tr class="border-b border-slate-50">
          <td class="py-1.5 pr-2 text-slate-500 whitespace-nowrap"><?= s(gob_datetime_es((string)($h['created_at'] ?? ''))) ?></td>
          <td class="py-1.5 pr-2"><?= s($paramsUsuarios[(int)$h['user_id']] ?? ('Usuario #' . (int)$h['user_id'])) ?></td>
          <td class="py-1.5 pr-2"><?= s($paramsAuditLabels[(string)$h['campo']] ?? (string)$h['campo']) ?></td>
          <td class="py-1.5 pr-2 font-mono text-[11px] text-slate-600"><?= s((string)$h['valor_old']) ?> → <strong><?= s((string)$h['valor_new']) ?></strong></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
    </div>
  </div>

  <?php elseif ($tab === 'marca'): ?>
  <div id="gobc-marca-root" class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start"
       x-data='{ cond: <?= json_encode($condiciones, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, legal: <?= json_encode($legales, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, pdfMsg: "" }'>
    <div class="bg-surface rounded-xl border border-slate-200 p-5">
      <h3 class="text-[14px] font-bold text-slate-900 mb-1 flex items-center gap-2"><i data-lucide="file-badge" class="w-4 h-4 text-indigo-500"></i>Marca en documentos</h3>
      <p class="text-[11.5px] text-slate-500 mb-4">Condiciones y textos legales que acompañan a cada presupuesto, contrato, certificado y factura. La vista previa se actualiza mientras escribes.</p>
      <form hx-post="router.php?view=gobc_config&action=gobc_cfg_marca_save&tab=marca" hx-target="#main-content" hx-swap="innerHTML">
        <div class="mb-3">
          <div class="flex items-center justify-between">
            <?= gob_label('Condiciones comerciales', true) ?>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">
              <i data-lucide="file-up" class="w-3 h-3"></i>Rellenar desde PDF
              <input type="file" accept=".pdf,application/pdf" class="hidden" onchange="gobcMarcaPdf(this, 'condiciones_comerciales')">
            </label>
          </div>
          <textarea name="condiciones_comerciales" x-model="cond" rows="6" required class="<?= gob_input_cls($errors, 'condiciones_comerciales') ?>"></textarea><?= gob_field_error($errors, 'condiciones_comerciales') ?></div>
        <div class="mb-3">
          <div class="flex items-center justify-between">
            <?= gob_label('Textos legales', true) ?>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">
              <i data-lucide="file-up" class="w-3 h-3"></i>Rellenar desde PDF
              <input type="file" accept=".pdf,application/pdf" class="hidden" onchange="gobcMarcaPdf(this, 'textos_legales')">
            </label>
          </div>
          <textarea name="textos_legales" x-model="legal" rows="6" required class="<?= gob_input_cls($errors, 'textos_legales') ?>"></textarea><?= gob_field_error($errors, 'textos_legales') ?></div>
        <p class="text-[11px] text-slate-500 mb-2" x-show="pdfMsg" x-text="pdfMsg" x-cloak></p>
        <div class="flex justify-end">
          <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-[12.5px] font-semibold text-white bg-indigo-600 hover:bg-indigo-500"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar marca</button>
        </div>
      </form>
    </div>

    <!-- Vista previa del membrete PDF (mismo estilo que gob_pdf_shell) -->
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60 flex items-center gap-2">
        <i data-lucide="eye" class="w-3.5 h-3.5 text-indigo-500"></i>
        <p class="text-[12px] font-semibold text-primary">Vista previa · así saldrán tus documentos PDF</p>
      </div>
      <div class="p-4 bg-slate-100">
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
  <script data-fragment-script="gobc-marca-pdf">
    window.gobcMarcaPdf = function (input, campo) {
      var f = input.files && input.files[0];
      if (!f) return;
      var root = document.getElementById('gobc-marca-root');
      var data = window.Alpine ? window.Alpine.$data(root) : null;
      if (data) data.pdfMsg = 'Leyendo «' + f.name + '»…';
      var fd = new FormData();
      fd.append('marca_pdf', f);
      fd.append('campo', campo);
      fetch('router.php?view=gobc_config&action=gobc_cfg_marca_pdf', {
        method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin'
      }).then(function (r) { return r.json(); }).then(function (j) {
        if (!data) return;
        data.pdfMsg = (j && j.msg) ? j.msg : 'No se pudo leer el fichero.';
        if (j && j.ok && j.texto) {
          if (j.campo === 'condiciones_comerciales') data.cond = j.texto;
          else if (j.campo === 'textos_legales') data.legal = j.texto;
        }
      }).catch(function () { if (data) data.pdfMsg = 'Error de red al subir el fichero.'; });
      input.value = '';
    };
  </script>
  <?php endif; ?>

  <?php if ($tab === 'catalogos'): ?>
  <script data-fragment-script="gobc-cat-refresh">
    // Mostrar/Ocultar/Restaurar/Eliminar (catálogos y oficios) van por gobPost (fetch),
    // no por <form>: sin esto la fila se borra en BD pero la tabla se queda igual hasta recargar.
    window.gobcCatRefresh = function (j) {
      if (j && j.ok !== false && window.htmx) {
        // NUNCA window.location.href: en producción es una URL de admin.php (el
        // shell completo del core) y htmx acabaría inyectando la página entera
        // —sidebar, cabecera y una segunda copia de esta vista con los mismos
        // id— dentro de #main-content. Recargamos el FRAGMENTO por router.php
        // conservando la pestaña y el catálogo seleccionados.
        var p = new URLSearchParams(window.location.search || '');
        p.delete('action'); p.delete('partial');
        p.set('view', 'gobc_config');
        htmx.ajax('GET', 'router.php?' + p.toString(), { target: '#main-content', swap: 'innerHTML' });
      }
    };
  </script>
  <?php
    $pdo = $GLOBALS['pdo'];
    $modulosCat = [];
    foreach ($catRegistry as $cTipo => [, $cSlug]) $modulosCat[$cSlug] = true;
    $catUrl = fn(string $tipo) => 'router.php?view=gobc_config&tab=catalogos&tipo=' . urlencode($tipo);
    // Repoblar el formulario "Añadir valor nuevo" solo si el error viene de ÉL
    // ('tipo' únicamente lo envía ese form; el de oficios comparte 'label').
    $catOld = isset($old['tipo']) ? $old : [];
    // filas fusionadas del catálogo elegido: serie + overrides + ocultas + nuevas
    // (el panel de Etapas del pipeline usa su propio bloque de datos, más abajo)
    $catRows = [];
    if ($catTipo !== '' && !$isEtapasPanel) {
        [$catTitulo, $catSlug, $catFn] = $catRegistry[$catTipo];
        $defaults = gob_catalog_defaults_of($catFn);
        $overrides = [];
        try {
            $st = $pdo->prepare('SELECT * FROM gob_catalogos WHERE tipo = ? ORDER BY id');
            $st->execute([$catTipo]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $overrides[(string)$r['clave']] = $r;
        } catch (Throwable $e) {}
        $vivo = gob_catalog_fresh($catTipo, $defaults);
        $orden = 0;
        foreach ($vivo as $k => $item) {
            $ov = $overrides[$k] ?? null;
            $catRows[] = ['clave' => $k, 'label' => (string)($item['label'] ?? $k), 'color' => (string)($item['color'] ?? 'slate'),
                          'serie' => array_key_exists($k, $defaults), 'oculto' => false, 'override' => $ov !== null,
                          'orden' => $ov !== null && $ov['orden'] !== null ? (int)$ov['orden'] : null];
        }
        foreach ($overrides as $k => $ov) {
            if ((int)$ov['activo'] === 0) {
                $def = $defaults[$k] ?? null;
                $catRows[] = ['clave' => $k, 'label' => (string)($ov['label'] !== '' ? $ov['label'] : ($def['label'] ?? $k)),
                              'color' => (string)($ov['color'] !== '' ? $ov['color'] : ($def['color'] ?? 'slate')),
                              'serie' => $def !== null, 'oculto' => true, 'override' => true,
                              'orden' => $ov['orden'] !== null ? (int)$ov['orden'] : null];
            }
        }
    }
  ?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <h3 class="text-[13px] font-bold text-slate-900 mb-1 flex items-center gap-2"><i data-lucide="list-checks" class="w-4 h-4 text-indigo-500"></i>Listas de la suite</h3>
      <p class="text-[11px] text-slate-500 mb-3">Estados, tipos, canales y etiquetas de cada módulo. Personaliza nombres y colores, oculta lo que no uses o añade valores propios de tu empresa.</p>
      <?php if (count($catRegistry) > 8): ?>
      <input type="text" placeholder="Buscar lista…" id="gobc-cat-nav-search"
             class="w-full mb-2 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12px]"
             oninput="document.querySelectorAll('#gobc-cat-nav a').forEach(function(a){a.style.display=a.textContent.toLowerCase().indexOf(this.value.toLowerCase())>-1?'':'none';}, this)">
      <?php endif; ?>
      <div id="gobc-cat-nav">
      <?php $lastSlug = ''; foreach ($catRegistry as $cTipo => [$cTitulo, $cSlug]): ?>
        <?php if ($cSlug !== $lastSlug): $lastSlug = $cSlug; ?>
          <p class="px-1 pt-2 pb-1 text-[9.5px] label-mono text-slate-400 uppercase tracking-widest"><?= s(str_replace('gob_', '', $cSlug)) ?></p>
        <?php endif; ?>
        <a<?= gob_nav_attrs($catUrl($cTipo)) ?>
           <?= ui_selected_attribute($cTipo === $catTipo, 'current') ?>
           class="<?= s(ui_selectable_classes('row')) ?> block px-2.5 py-1.5 rounded-lg text-[12px]"><?= s($cTitulo) ?></a>
      <?php endforeach; ?>
      <?php if (gob_module_active('gob_seguimientos')): ?>
        <!-- Editor de ETAPAS del pipeline unificado aquí (mismo modelo que el Kanban:
             nombre/color/icono/orden con arrastre), llamando a las MISMAS acciones
             de gob_seguimientos (gobs_etapa_save/gobs_etapa_delete) — sin duplicar
             lógica de guardado en gob_base. Se mantiene también el enlace directo
             al Kanban por si se prefiere reordenar arrastrando las columnas ahí. -->
        <p class="px-1 pt-2 pb-1 text-[9.5px] label-mono text-slate-400 uppercase tracking-widest">seguimientos</p>
        <a<?= gob_nav_attrs($catUrl($catEtapasSentinel)) ?>
           <?= ui_selected_attribute($isEtapasPanel, 'current') ?>
           class="<?= s(ui_selectable_classes('row')) ?> block px-2.5 py-1.5 rounded-lg text-[12px]">Etapas del pipeline</a>
        <a<?= gob_nav_attrs('router.php?view=gobs_pipeline') ?>
           class="flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-[11px] text-slate-500 hover:bg-slate-50">
          <span>Abrir Kanban (arrastrar columnas)</span>
          <i data-lucide="external-link" class="w-3 h-3 text-slate-400"></i>
        </a>
      <?php endif; ?>
      </div>
    </div>

    <div class="lg:col-span-2 space-y-4">
      <?php if ($catTipo !== '' && !$isEtapasPanel): ?>
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
          <h3 class="text-[13px] font-bold text-slate-900 flex items-center gap-2"><i data-lucide="tags" class="w-4 h-4 text-indigo-500"></i><?= s($catTitulo) ?>
            <span class="text-[10px] font-normal text-slate-400"><?= s($catTipo) ?></span></h3>
          <div class="flex items-center gap-2">
            <form method="POST" action="router.php?view=gobc_config&action=gobc_cat_export" target="_blank" class="inline">
              <input type="hidden" name="tipo" value="<?= s($catTipo) ?>">
              <button type="submit" class="<?= s(ui_button_classes('secondary', 'sm')) ?> inline-flex items-center gap-1.5"><i data-lucide="download" class="w-3.5 h-3.5"></i>Exportar CSV</button>
            </form>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
              <i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar CSV
              <input type="file" accept=".csv,text/csv" class="hidden" onchange="gobcCatImport(this, '<?= s($catTipo) ?>')">
            </label>
          </div>
        </div>
        <p id="gobc-cat-import-msg" class="text-[11px] text-slate-500 mb-2"></p>
        <?php if (count($catRows) > 8): ?>
        <input type="text" placeholder="Buscar valor…" id="gobc-cat-tbl-search"
               class="w-full mb-2 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12px]"
               oninput="document.querySelectorAll('#gobc-cat-tbody tr').forEach(function(r){r.style.display=r.textContent.toLowerCase().indexOf(this.value.toLowerCase())>-1?'':'none';}, this)">
        <?php endif; ?>
        <div class="overflow-x-auto">
        <!-- Por qué unas filas se pueden eliminar y otras no: no es evidente para
             quien entra por primera vez y la ausencia del botón parece un fallo. -->
        <div class="flex items-start gap-2 mb-2 px-2.5 py-2 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-600">
          <i data-lucide="info" class="w-3.5 h-3.5 mt-px shrink-0 text-indigo-500"></i>
          <p><strong>Valores «de serie»</strong> (los que trae el sistema): puedes renombrarlos, recolorearlos y
            <strong>ocultarlos</strong>, pero no eliminarlos — los registros históricos que ya los usan seguirían
            apuntando a ellos y perderían su etiqueta. «Restaurar» deshace tus cambios y los deja como venían.
            <strong>Valores «de tu empresa»</strong> (los que añades tú): esos sí se eliminan del todo.</p>
        </div>
        <table class="w-full text-[12px]">
          <thead><tr class="text-left text-[10.5px] uppercase tracking-wide text-slate-400 border-b border-slate-100">
            <th class="py-1.5 pr-2 w-6"></th><th class="py-1.5 pr-2">Clave</th><th class="py-1.5 pr-2">Nombre visible</th><th class="py-1.5 pr-2">Color</th><th class="py-1.5 pr-2">Origen</th><th class="py-1.5 pr-2 text-right">Acciones</th></tr></thead>
          <tbody id="gobc-cat-tbody">
          <?php foreach ($catRows as $r): ?>
            <tr draggable="true" data-clave="<?= s($r['clave']) ?>" class="border-b border-slate-50 cursor-move <?= $r['oculto'] ? 'opacity-50' : '' ?>">
              <td class="py-1.5 pr-2 text-slate-300"><i data-lucide="grip-vertical" class="w-3.5 h-3.5"></i></td>
              <td class="py-1.5 pr-2 font-mono text-[11px] text-slate-500"><?= s($r['clave']) ?></td>
              <td class="py-1.5 pr-2 font-medium text-slate-800"><?= s($r['label']) ?><?= $r['oculto'] ? ' <span class="text-[10px] text-amber-600">(oculto)</span>' : '' ?></td>
              <td class="py-1.5 pr-2"><?= gob_badge([$r['clave'] => ['label' => $r['color'], 'color' => $r['color']]], $r['clave']) ?></td>
              <td class="py-1.5 pr-2 text-[10.5px] <?= $r['serie'] ? 'text-slate-400' : 'text-indigo-600' ?>"><?= $r['serie'] ? ($r['override'] ? 'serie · personalizada' : 'serie') : 'de tu empresa' ?></td>
              <td class="py-1.5 pr-2 text-right whitespace-nowrap">
                <button type="button" class="text-indigo-600 hover:underline text-[11.5px]"
                  onclick="gobcCatEdit('<?= s($r['clave']) ?>','<?= s(addslashes($r['label'])) ?>','<?= s($r['color']) ?>','<?= $r['orden'] !== null ? (int)$r['orden'] : '' ?>',<?= $r['oculto'] ? 0 : 1 ?>)">Editar</button>
                <?php if ($r['oculto']): ?>
                  <button type="button" class="ml-2 text-emerald-600 hover:underline text-[11.5px]"
                    onclick="gobPost('router.php?view=gobc_config&tab=catalogos&tipo=<?= urlencode($catTipo) ?>&action=gobc_cat_item_save', {tipo:'<?= s($catTipo) ?>', clave:'<?= s($r['clave']) ?>', activo:1, label:'', color:'', orden:''}, gobcCatRefresh)">Mostrar</button>
                <?php elseif ($r['serie']): ?>
                  <button type="button" class="ml-2 text-amber-600 hover:underline text-[11.5px]"
                    onclick="gobConfirm('¿Ocultar «<?= s(addslashes($r['label'])) ?>» de los selects? Los registros existentes lo conservan.', () => gobPost('router.php?view=gobc_config&tab=catalogos&tipo=<?= urlencode($catTipo) ?>&action=gobc_cat_item_save', {tipo:'<?= s($catTipo) ?>', clave:'<?= s($r['clave']) ?>', activo:0, label:'', color:'', orden:''}, gobcCatRefresh))">Ocultar</button>
                  <?php if ($r['override']): ?>
                  <button type="button" class="ml-2 text-slate-500 hover:underline text-[11.5px]"
                    onclick="gobPost('router.php?view=gobc_config&tab=catalogos&tipo=<?= urlencode($catTipo) ?>&action=gobc_cat_item_delete', {tipo:'<?= s($catTipo) ?>', clave:'<?= s($r['clave']) ?>'}, gobcCatRefresh)">Restaurar</button>
                  <?php endif; ?>
                <?php else: ?>
                  <button type="button" class="ml-2 text-red-600 hover:underline text-[11.5px]"
                    onclick="gobConfirm('¿Eliminar «<?= s(addslashes($r['label'])) ?>»? Los registros que ya lo usen mostrarán la clave interna.', () => gobPost('router.php?view=gobc_config&tab=catalogos&tipo=<?= urlencode($catTipo) ?>&action=gobc_cat_item_delete', {tipo:'<?= s($catTipo) ?>', clave:'<?= s($r['clave']) ?>'}, gobcCatRefresh))">Eliminar</button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-1.5">Arrastra las filas (<i data-lucide="grip-vertical" class="w-2.5 h-2.5 inline"></i>) para cambiar el orden de los selects.</p>
        <script data-fragment-script>
          (function () {
            var tbody = document.getElementById('gobc-cat-tbody');
            if (!tbody) return;
            var dragEl = null;
            Array.prototype.forEach.call(tbody.querySelectorAll('tr[draggable="true"]'), function (tr) {
              tr.addEventListener('dragstart', function () { dragEl = tr; tr.classList.add('opacity-40'); });
              tr.addEventListener('dragend', function () { tr.classList.remove('opacity-40'); });
              tr.addEventListener('dragover', function (e) { e.preventDefault(); });
              tr.addEventListener('drop', function (e) {
                e.preventDefault();
                if (!dragEl || dragEl === tr) return;
                var rect = tr.getBoundingClientRect();
                var after = (e.clientY - rect.top) > rect.height / 2;
                tbody.insertBefore(dragEl, after ? tr.nextSibling : tr);
                var claves = Array.prototype.map.call(tbody.querySelectorAll('tr[data-clave]'), function (r) { return r.dataset.clave; });
                gobPost('router.php?view=gobc_config&tab=catalogos&tipo=<?= urlencode($catTipo) ?>&action=gobc_cat_item_reorder',
                  { tipo: '<?= s($catTipo) ?>', claves: claves }, gobcCatRefresh);
              });
            });
          })();
          window.gobcCatImport = function (input, tipo) {
            var f = input.files && input.files[0];
            if (!f) return;
            var msg = document.getElementById('gobc-cat-import-msg');
            msg.textContent = 'Importando «' + f.name + '»…';
            var fd = new FormData();
            fd.append('csv_file', f);
            fd.append('tipo', tipo);
            fetch('router.php?view=gobc_config&action=gobc_cat_import', {
              method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin'
            }).then(function (r) { return r.json(); }).then(function (j) {
              msg.textContent = (j && j.msg) ? j.msg : 'No se pudo importar el fichero.';
              if (j && j.ok) gobcCatRefresh(j);
            }).catch(function () { msg.textContent = 'Error de red al importar.'; });
            input.value = '';
          };
        </script>

        <form hx-post="router.php?view=gobc_config&action=gobc_cat_item_save&tab=catalogos&tipo=<?= urlencode($catTipo) ?>" hx-target="#main-content" hx-swap="innerHTML"
              class="mt-4 border-t border-slate-100 pt-3" id="gobc-cat-form">
          <input type="hidden" name="tipo" value="<?= s($catTipo) ?>">
          <p class="text-[11.5px] font-semibold text-slate-700 mb-2" id="gobc-cat-form-title">Añadir valor nuevo</p>
          <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 items-end">
            <div><?= gob_label('Clave interna', true) ?><input name="clave" id="gobc-cat-clave" value="<?= s((string)($catOld['clave'] ?? '')) ?>" placeholder="mi_valor" required pattern="[a-z0-9_]+" title="Solo minúsculas, números y guion bajo (ej. mi_valor)." class="<?= gob_input_cls($errors, 'clave') ?>"><?= gob_field_error($errors, 'clave') ?></div>
            <div><?= gob_label('Nombre visible', true) ?><input name="label" id="gobc-cat-label" value="<?= s((string)($catOld['label'] ?? '')) ?>" required class="<?= gob_input_cls($errors, 'label') ?>"><?= gob_field_error($errors, 'label') ?></div>
            <div><?= gob_label('Color') ?><select name="color" id="gobc-cat-color" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (['' => '— de serie —', 'emerald' => 'Verde', 'teal' => 'Teal', 'blue' => 'Azul', 'sky' => 'Celeste', 'indigo' => 'Índigo', 'violet' => 'Violeta', 'amber' => 'Ámbar', 'orange' => 'Naranja', 'red' => 'Rojo', 'slate' => 'Gris'] as $ck => $cl): ?>
                <option value="<?= s($ck) ?>"><?= s($cl) ?></option>
              <?php endforeach; ?></select></div>
            <div><?= gob_label('Orden') ?><input name="orden" id="gobc-cat-orden" inputmode="numeric" placeholder="auto" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
            <div class="flex gap-2">
              <input type="hidden" name="activo" id="gobc-cat-activo" value="1">
              <?= gob_submit('Añadir', 'plus', 'gobc-cat-submit') ?>
              <button type="button" class="text-[11.5px] text-slate-500 hover:underline" onclick="gobcCatReset()">Limpiar</button>
            </div>
          </div>
        </form>
        <script data-fragment-script>
          window.gobcCatEdit = function (clave, label, color, orden, activo) {
            document.getElementById('gobc-cat-clave').value = clave;
            document.getElementById('gobc-cat-clave').readOnly = true;
            document.getElementById('gobc-cat-label').value = label;
            document.getElementById('gobc-cat-color').value = color === 'slate' ? '' : color;
            document.getElementById('gobc-cat-orden').value = orden;
            document.getElementById('gobc-cat-activo').value = activo;
            document.getElementById('gobc-cat-form-title').textContent = 'Editar «' + clave + '»';
            document.querySelector('#gobc-cat-submit [data-btn-label]').textContent = 'Guardar cambios';
            document.getElementById('gobc-cat-form').scrollIntoView({behavior: 'smooth', block: 'center'});
          };
          window.gobcCatReset = function () {
            const f = document.getElementById('gobc-cat-form');
            f.reset();
            document.getElementById('gobc-cat-clave').readOnly = false;
            document.getElementById('gobc-cat-activo').value = 1;
            document.getElementById('gobc-cat-form-title').textContent = 'Añadir valor nuevo';
            document.querySelector('#gobc-cat-submit [data-btn-label]').textContent = 'Añadir';
          };
        </script>
      </div>
      <?php endif; ?>

      <?php // ── Etapas del pipeline (gob_seguimientos::gob_etapas) unificadas aquí:
        // UI equivalente al modal del Kanban, pero llamando a las MISMAS acciones
        // de gob_seguimientos (view=gobs_pipeline) — sin duplicar la lógica de
        // guardado en gob_base. Bloque de render propio: el modelo de gob_etapas
        // (id, icon, orden-posición con renumerado) no encaja en el genérico de
        // overrides simples (gob_catalogos) que usa el resto del panel. ?>
      <?php if ($isEtapasPanel):
        if (!function_exists('gobs_etapas_pipeline')) {
            $libSeg = __DIR__ . '/../../gob_seguimientos/lib.php';
            if (is_file($libSeg)) require_once $libSeg;
        }
        $etapas = function_exists('gobs_etapas_pipeline') ? gobs_etapas_pipeline() : [];
        $coloresEtapa = ['slate', 'emerald', 'teal', 'blue', 'sky', 'indigo', 'violet', 'purple', 'fuchsia', 'lime', 'amber', 'orange', 'yellow', 'red', 'rose'];
      ?>
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <div class="flex items-center justify-between mb-1 flex-wrap gap-2">
          <h3 class="text-[13px] font-bold text-slate-900 flex items-center gap-2"><i data-lucide="columns-3" class="w-4 h-4 text-indigo-500"></i>Etapas del pipeline
            <span class="text-[10px] font-normal text-slate-400">seguimientos · gob_etapas</span></h3>
          <a<?= gob_nav_attrs('router.php?view=gobs_pipeline') ?> class="inline-flex items-center gap-1 text-[11.5px] text-indigo-600 hover:underline"><i data-lucide="external-link" class="w-3 h-3"></i>Abrir Kanban</a>
        </div>
        <p class="text-[11px] text-slate-500 mb-3">Columnas del tablero de oportunidades. Los cambios aquí (nombre, color, icono, orden) se reflejan también en el Kanban — mismas acciones, misma tabla.</p>
        <?php if (count($etapas) > 8): ?>
        <input type="text" placeholder="Buscar etapa…" id="gobc-etapas-search"
               class="w-full mb-2 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12px]"
               oninput="document.querySelectorAll('#gobc-etapas-tbody tr').forEach(function(r){r.style.display=r.textContent.toLowerCase().indexOf(this.value.toLowerCase())>-1?'':'none';}, this)">
        <?php endif; ?>
        <div class="overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead><tr class="text-left text-[10.5px] uppercase tracking-wide text-slate-400 border-b border-slate-100">
            <th class="py-1.5 pr-2 w-6"></th><th class="py-1.5 pr-2">Nombre</th><th class="py-1.5 pr-2">Color</th><th class="py-1.5 pr-2">Icono</th><th class="py-1.5 pr-2 text-right">Acciones</th></tr></thead>
          <tbody id="gobc-etapas-tbody">
          <?php foreach ($etapas as $ek => $em): ?>
            <tr draggable="true" data-id="<?= (int)$em['id'] ?>" data-label="<?= s($em['label']) ?>" data-color="<?= s($em['color']) ?>" data-icon="<?= s($em['icon']) ?>" class="border-b border-slate-50 cursor-move">
              <td class="py-1.5 pr-2 text-slate-300"><i data-lucide="grip-vertical" class="w-3.5 h-3.5"></i></td>
              <td class="py-1.5 pr-2 font-medium text-slate-800"><?= s($em['label']) ?> <span class="font-mono text-[10px] text-slate-400"><?= s($ek) ?></span></td>
              <td class="py-1.5 pr-2"><?= gob_badge([$ek => ['label' => $em['color'], 'color' => $em['color']]], $ek) ?></td>
              <td class="py-1.5 pr-2 text-slate-500"><i data-lucide="<?= s($em['icon']) ?>" class="w-3.5 h-3.5"></i> <span class="text-[10px] font-mono"><?= s($em['icon']) ?></span></td>
              <td class="py-1.5 pr-2 text-right whitespace-nowrap">
                <button type="button" class="text-indigo-600 hover:underline text-[11.5px]"
                  onclick="gobcEtapaEdit(<?= (int)$em['id'] ?>,'<?= s(addslashes($em['label'])) ?>','<?= s($em['color']) ?>','<?= s($em['icon']) ?>')">Editar</button>
                <button type="button" class="ml-2 text-red-600 hover:underline text-[11.5px]"
                  onclick="gobConfirm('¿Eliminar la etapa «<?= s(addslashes($em['label'])) ?>»? Solo si no tiene oportunidades dentro.', () => gobPost('router.php?view=gobs_pipeline&action=gobs_etapa_delete', {id: <?= (int)$em['id'] ?>}, gobcCatRefresh))">Eliminar</button>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$etapas): ?>
            <tr><td colspan="5" class="py-4 text-center text-slate-400 text-[12px]">Sin etapas todavía.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-1.5">Arrastra las filas (<i data-lucide="grip-vertical" class="w-2.5 h-2.5 inline"></i>) para cambiar el orden de las columnas del Kanban.</p>

        <form hx-boost="false" class="mt-4 border-t border-slate-100 pt-3" id="gobc-etapa-form" onsubmit="return gobcEtapaSubmit(event)">
          <input type="hidden" name="id" id="gobc-etapa-id" value="0">
          <p class="text-[11.5px] font-semibold text-slate-700 mb-2" id="gobc-etapa-form-title">Añadir etapa</p>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 items-end">
            <div><?= gob_label('Nombre', true) ?><input name="label" id="gobc-etapa-label" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
            <div><?= gob_label('Color') ?><select name="color" id="gobc-etapa-color" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach ($coloresEtapa as $cc): ?><option value="<?= s($cc) ?>"><?= s(ucfirst($cc)) ?></option><?php endforeach; ?></select></div>
            <div><?= gob_label('Icono (lucide)') ?><input name="icon" id="gobc-etapa-icon" placeholder="circle" value="circle" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
            <div class="flex gap-2">
              <?= gob_submit('Añadir', 'plus', 'gobc-etapa-submit') ?>
              <button type="button" class="text-[11.5px] text-slate-500 hover:underline" onclick="gobcEtapaReset()">Limpiar</button>
            </div>
          </div>
        </form>
        <script data-fragment-script>
          window.gobcEtapaEdit = function (id, label, color, icon) {
            document.getElementById('gobc-etapa-id').value = id;
            document.getElementById('gobc-etapa-label').value = label;
            document.getElementById('gobc-etapa-color').value = color;
            document.getElementById('gobc-etapa-icon').value = icon;
            document.getElementById('gobc-etapa-form-title').textContent = 'Editar «' + label + '»';
            document.querySelector('#gobc-etapa-submit [data-btn-label]').textContent = 'Guardar cambios';
            document.getElementById('gobc-etapa-form').scrollIntoView({behavior: 'smooth', block: 'center'});
          };
          window.gobcEtapaReset = function () {
            var f = document.getElementById('gobc-etapa-form');
            f.reset();
            document.getElementById('gobc-etapa-id').value = 0;
            document.getElementById('gobc-etapa-color').value = 'slate';
            document.getElementById('gobc-etapa-icon').value = 'circle';
            document.getElementById('gobc-etapa-form-title').textContent = 'Añadir etapa';
            document.querySelector('#gobc-etapa-submit [data-btn-label]').textContent = 'Añadir';
          };
          window.gobcEtapaSubmit = function (ev) {
            ev.preventDefault();
            gobPost('router.php?view=gobs_pipeline&action=gobs_etapa_save', new FormData(ev.target), function (j) {
              if (j && j.ok) gobcCatRefresh(j);
            });
            return false;
          };
          (function () {
            var tbody = document.getElementById('gobc-etapas-tbody');
            if (!tbody) return;
            var dragEl = null;
            Array.prototype.forEach.call(tbody.querySelectorAll('tr[draggable="true"]'), function (tr) {
              tr.addEventListener('dragstart', function () { dragEl = tr; tr.classList.add('opacity-40'); });
              tr.addEventListener('dragend', function () { tr.classList.remove('opacity-40'); });
              tr.addEventListener('dragover', function (e) { e.preventDefault(); });
              tr.addEventListener('drop', function (e) {
                e.preventDefault();
                if (!dragEl || dragEl === tr) return;
                var rect = tr.getBoundingClientRect();
                var after = (e.clientY - rect.top) > rect.height / 2;
                tbody.insertBefore(dragEl, after ? tr.nextSibling : tr);
                var rows = Array.prototype.filter.call(tbody.querySelectorAll('tr[data-id]'), function () { return true; });
                var pos = rows.indexOf(dragEl) + 1;
                gobPost('router.php?view=gobs_pipeline&action=gobs_etapa_save', {
                  id: dragEl.dataset.id, label: dragEl.dataset.label, color: dragEl.dataset.color,
                  icon: dragEl.dataset.icon, orden: pos
                }, gobcCatRefresh);
              });
            });
          })();
        </script>
      </div>
      <?php endif; ?>

      <?php // ── Oficios / categorías de mano de obra (gob_categorias) ──
        $oficios = [];
        try { $oficios = $pdo->query('SELECT * FROM gob_categorias ORDER BY label')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
      ?>
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <h3 class="text-[13px] font-bold text-slate-900 mb-1 flex items-center gap-2"><i data-lucide="hard-hat" class="w-4 h-4 text-indigo-500"></i>Oficios y coste/hora de mano de obra</h3>
        <p class="text-[11px] text-slate-500 mb-3">Categorías de oficio del convenio (las usan RRHH y el motor de presupuestos). El coste/hora REAL lo recalcula el job de fichajes; aquí se gestiona el de convenio.</p>
        <div class="overflow-x-auto">
        <table class="w-full text-[12px]">
          <thead><tr class="text-left text-[10.5px] uppercase tracking-wide text-slate-400 border-b border-slate-100">
            <th class="py-1.5 pr-2">Nombre interno</th><th class="py-1.5 pr-2">Etiqueta</th><th class="py-1.5 pr-2 text-right">Convenio €/h</th><th class="py-1.5 pr-2 text-right">Real €/h</th><th class="py-1.5 pr-2 text-right">Acciones</th></tr></thead>
          <tbody>
          <?php foreach ($oficios as $o): ?>
            <tr class="border-b border-slate-50">
              <td class="py-1.5 pr-2 font-mono text-[11px] text-slate-500"><?= s($o['nombre']) ?></td>
              <td class="py-1.5 pr-2 font-medium text-slate-800"><?= s($o['label']) ?></td>
              <td class="py-1.5 pr-2 text-right"><?= gob_money($o['coste_hora_convenio'], '') ?></td>
              <td class="py-1.5 pr-2 text-right text-slate-500"><?= $o['coste_hora_real'] !== null ? gob_money($o['coste_hora_real'], '') : '—' ?></td>
              <td class="py-1.5 pr-2 text-right whitespace-nowrap">
                <button type="button" class="text-indigo-600 hover:underline text-[11.5px]"
                  onclick="gobcOfiEdit(<?= (int)$o['id'] ?>,'<?= s($o['nombre']) ?>','<?= s(addslashes($o['label'])) ?>','<?= s((string)$o['coste_hora_convenio']) ?>')">Editar</button>
                <button type="button" class="ml-2 text-red-600 hover:underline text-[11.5px]"
                  onclick="gobConfirm('¿Eliminar el oficio «<?= s(addslashes($o['label'])) ?>»? Solo se permite si no está en uso.', () => gobPost('router.php?view=gobc_config&tab=catalogos&action=gobc_oficio_delete', {id: <?= (int)$o['id'] ?>}, gobcCatRefresh))">Eliminar</button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
        <form hx-post="router.php?view=gobc_config&action=gobc_oficio_save&tab=catalogos" hx-target="#main-content" hx-swap="innerHTML"
              class="mt-4 border-t border-slate-100 pt-3" id="gobc-ofi-form">
          <input type="hidden" name="id" id="gobc-ofi-id" value="0">
          <p class="text-[11.5px] font-semibold text-slate-700 mb-2" id="gobc-ofi-title">Añadir oficio</p>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 items-end">
            <div><?= gob_label('Nombre interno', true) ?><input name="nombre" id="gobc-ofi-nombre" placeholder="soldador" required pattern="[a-z0-9_]+" title="Solo minúsculas, números y guion bajo (ej. soldador)." class="<?= gob_input_cls($errors, 'nombre') ?>"><?= gob_field_error($errors, 'nombre') ?></div>
            <div><?= gob_label('Etiqueta visible', true) ?><input name="label" id="gobc-ofi-label" required class="<?= gob_input_cls($errors, 'label') ?>"><?= gob_field_error($errors, 'label') ?></div>
            <div><?= gob_label('Coste/hora convenio (€)', true) ?><input name="coste_hora_convenio" id="gobc-ofi-conv" required inputmode="decimal" class="<?= gob_input_cls($errors, 'coste_hora_convenio') ?>"><?= gob_field_error($errors, 'coste_hora_convenio') ?></div>
            <div class="flex gap-2"><?= gob_submit('Añadir', 'plus', 'gobc-ofi-submit') ?>
              <button type="button" class="text-[11.5px] text-slate-500 hover:underline" onclick="gobcOfiReset()">Limpiar</button></div>
          </div>
        </form>
        <script data-fragment-script>
          window.gobcOfiEdit = function (id, nombre, label, conv) {
            document.getElementById('gobc-ofi-id').value = id;
            document.getElementById('gobc-ofi-nombre').value = nombre;
            document.getElementById('gobc-ofi-nombre').readOnly = true;
            document.getElementById('gobc-ofi-label').value = label;
            document.getElementById('gobc-ofi-conv').value = conv;
            document.getElementById('gobc-ofi-title').textContent = 'Editar oficio «' + nombre + '»';
            document.querySelector('#gobc-ofi-submit [data-btn-label]').textContent = 'Guardar cambios';
          };
          window.gobcOfiReset = function () {
            const f = document.getElementById('gobc-ofi-form');
            f.reset();
            document.getElementById('gobc-ofi-id').value = 0;
            document.getElementById('gobc-ofi-nombre').readOnly = false;
            document.getElementById('gobc-ofi-title').textContent = 'Añadir oficio';
            document.querySelector('#gobc-ofi-submit [data-btn-label]').textContent = 'Añadir';
          };
        </script>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
<?= gob_shared_js() ?>
