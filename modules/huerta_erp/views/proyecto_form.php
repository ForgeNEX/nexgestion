<?php
/**
 * Grupo Huerta · Alta/edición de obra (D3 · hue_obras).
 * Form de página completa que postea a obra_save. Si la obra nace de un
 * presupuesto aceptado llega auto-rellenada (importe_contratado = PEC, solo
 * lectura). Validación server-side con errores inline (hue_field_error) y
 * repoblado desde old. Éxito → HX-Redirect al panel de la obra.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
hue_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? ($flash['old'] ?? []) : [];

$id   = (int)($_GET['id'] ?? 0);
$obra = $id > 0 ? hue_fetch('hue_obras', $id) : null;
if ($id > 0 && !$obra) {
    echo '<div data-module-root="huerta_erp" class="p-8 text-center text-secondary">'
       . '<i data-lucide="search-x" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>'
       . 'La obra #' . $id . ' no existe. '
       . '<a href="router.php?view=hue_proyectos" hx-get="router.php?view=hue_proyectos" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 underline">Volver al listado</a></div>';
    return;
}

// Valor de campo: 1º old (tras error de validación), 2º fila BD, 3º defecto
$v = fn(string $k, $def = '') => (string)($old[$k] ?? $obra[$k] ?? $def);

$clientes = hue_clients_options();
// Datos por cliente para autorrellenar el form al seleccionarlo (dirección/zona).
hue_clients_ensure_columns();
$cliData = [];
try {
    foreach ($pdo->query('SELECT id, address, zona FROM clients') as $c) {
        $cliData[(int)$c['id']] = ['address' => (string)($c['address'] ?? ''), 'zona' => (string)($c['zona'] ?? '')];
    }
} catch (Throwable $e) { /* sin columnas extra: el form funciona sin autorrelleno */ }
$jefes    = $pdo->query("SELECT id, nombre FROM hue_trabajadores WHERE es_jefe_obra = 1 AND estado = 'activo' ORDER BY nombre")->fetchAll();
$presu    = ($obra && !empty($obra['presupuesto_id'])) ? hue_fetch('hue_presupuestos', (int)$obra['presupuesto_id']) : null;
$titulo   = $obra ? 'Editar obra ' . $obra['numero'] : 'Nueva obra';
$backUrl  = $obra ? 'router.php?view=hue_proyecto_detalle&id=' . $id : 'router.php?view=hue_proyectos';
$saveUrl  = 'router.php?view=hue_proyecto_form' . ($id > 0 ? '&id=' . $id : '') . '&action=obra_save';
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('hard-hat', s($titulo), $obra ? s($obra['nombre']) : 'Alta manual de proyecto de obra', '', $backUrl, $obra ? 'Volver a la obra' : 'Volver a obras') ?>

  <form data-hue-obra-form="1" hx-post="<?= s($saveUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" class="max-w-3xl">
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="bg-surface rounded-xl border border-slate-200 p-5 space-y-4">

      <?php if ($presu): ?>
      <div class="flex items-center gap-2 px-3 py-2 rounded-lg bg-indigo-50 border border-indigo-200 text-[12px] text-indigo-700">
        <i data-lucide="file-check" class="w-4 h-4 shrink-0"></i>
        Obra creada desde el presupuesto aceptado
        <a href="router.php?view=hue_presupuesto_detalle&id=<?= (int)$presu['id'] ?>" hx-get="router.php?view=hue_presupuesto_detalle&id=<?= (int)$presu['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold underline"><?= s($presu['numero']) ?></a>
        · PEC <?= hue_money($presu['pec']) ?> (baseline, solo lectura)
      </div>
      <?php endif; ?>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="md:col-span-2">
          <?= hue_label('Nombre de la obra', true) ?>
          <input name="nombre" value="<?= s($v('nombre')) ?>" placeholder="Ej. Reforma integral vivienda C/ Feria 12" class="<?= hue_input_cls($errors, 'nombre') ?>">
          <?= hue_field_error($errors, 'nombre') ?>
        </div>
        <div>
          <?= hue_label('Cliente', true) ?>
          <select name="client_id" class="<?= hue_input_cls($errors, 'client_id', 'select') ?>">
            <option value="">— Selecciona cliente —</option>
            <?php foreach ($clientes as $cid => $cn): ?>
              <option value="<?= (int)$cid ?>" <?= (int)$v('client_id') === (int)$cid ? 'selected' : '' ?>><?= s($cn) ?></option>
            <?php endforeach; ?>
          </select>
          <?= hue_field_error($errors, 'client_id') ?>
        </div>
        <div>
          <?= hue_label('Tipo de obra') ?>
          <select name="tipo_obra" class="<?= hue_input_cls($errors, 'tipo_obra', 'select') ?>">
            <?php foreach (hue_tipos_obra() as $k => $t): ?>
              <option value="<?= s($k) ?>" <?= $v('tipo_obra', 'reforma_integral') === $k ? 'selected' : '' ?>><?= s($t['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-2">
          <?= hue_label('Dirección') ?>
          <input name="direccion" data-hue-direccion="1" value="<?= s($v('direccion')) ?>" placeholder="Calle, número, CP, ciudad" class="<?= hue_input_cls($errors, 'direccion') ?>" autocomplete="off">
        </div>
        <div>
          <?= hue_label('Geolocalización') ?>
          <input name="geolocalizacion" data-hue-geo="1" value="<?= s($v('geolocalizacion')) ?>" placeholder="37.3891,-5.9845 o referencia" class="<?= hue_input_cls($errors, 'geolocalizacion') ?>">
          <p data-hue-geo-status class="text-[10.5px] text-slate-400 mt-1"></p>
        </div>
        <div>
          <?= hue_label('Jefe de obra') ?>
          <select name="jefe_obra_id" class="<?= hue_input_cls($errors, 'jefe_obra_id', 'select') ?>">
            <option value="0">— Sin asignar —</option>
            <?php foreach ($jefes as $j): ?>
              <option value="<?= (int)$j['id'] ?>" <?= (int)$v('jefe_obra_id') === (int)$j['id'] ? 'selected' : '' ?>><?= s($j['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= hue_label('Fecha de inicio', true) ?>
          <input type="date" name="fecha_inicio" value="<?= s($v('fecha_inicio')) ?>" class="<?= hue_input_cls($errors, 'fecha_inicio') ?>">
          <?= hue_field_error($errors, 'fecha_inicio') ?>
        </div>
        <div>
          <?= hue_label('Fecha fin prevista') ?>
          <input type="date" name="fecha_fin_prevista" value="<?= s($v('fecha_fin_prevista')) ?>" class="<?= hue_input_cls($errors, 'fecha_fin_prevista') ?>">
          <?= hue_field_error($errors, 'fecha_fin_prevista') ?>
        </div>
        <div>
          <?= hue_label('Estado') ?>
          <select name="estado" class="<?= hue_input_cls($errors, 'estado', 'select') ?>">
            <?php foreach (hue_estados_obra() as $k => $e): ?>
              <option value="<?= s($k) ?>" <?= $v('estado', 'planificacion') === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= hue_label('Umbral de desviación (%)') ?>
          <input name="umbral_desviacion_pct" value="<?= s($v('umbral_desviacion_pct', '10')) ?>" inputmode="decimal" class="<?= hue_input_cls($errors, 'umbral_desviacion_pct') ?>">
          <?= hue_field_error($errors, 'umbral_desviacion_pct') ?>
          <p class="text-[10.5px] text-slate-400 mt-1">Sobrecoste real vs contratado a partir del cual la obra se marca como desviada.</p>
        </div>
        <div>
          <?= hue_label('Importe contratado (€)') ?>
          <?php if ($presu): ?>
            <input value="<?= s(number_format((float)$obra['importe_contratado'], 2, ',', '.')) ?>" disabled class="<?= s(ui_field_classes('text', 'sm')) ?> bg-slate-50 text-slate-500">
            <p class="text-[10.5px] text-slate-400 mt-1">Baseline fijado por el PEC del presupuesto aceptado; no editable.</p>
          <?php else: ?>
            <input name="importe_contratado" value="<?= s($v('importe_contratado', '0')) ?>" inputmode="decimal" class="<?= hue_input_cls($errors, 'importe_contratado') ?>">
            <?= hue_field_error($errors, 'importe_contratado') ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2 mt-4">
      <a href="<?= s($backUrl) ?>" hx-get="<?= s($backUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= s(ui_button_classes('secondary', 'md')) ?>">Cancelar</a>
      <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?>">
        <i data-lucide="save" class="w-3.5 h-3.5"></i><?= $obra ? 'Guardar cambios' : 'Crear obra' ?>
      </button>
    </div>
  </form>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-obra-form">
// Autorrelleno al elegir cliente: dirección y zona del cliente en los campos
// vacíos del form. Datos re-asignados en cada render; listener delegado en
// document con guard (convención del módulo: sobrevive a los swaps de HTMX).
window.__goObraCliData = <?= json_encode($cliData, JSON_UNESCAPED_UNICODE) ?: '{}' ?>;
if (!window.__goObraFormInit) {
  window.__goObraFormInit = true;
  document.addEventListener('change', function (e) {
    if (!e.target || !e.target.matches || !e.target.matches('form[data-hue-obra-form="1"] select[name="client_id"]')) return;
    var form = e.target.closest('form');
    var d = (window.__goObraCliData || {})[e.target.value];
    if (!form || !d) return;
    var dir = form.elements['direccion'], geo = form.elements['geolocalizacion'];
    if (dir && !dir.value.trim() && d.address) dir.value = d.address;
    if (geo && !geo.value.trim() && d.zona) geo.value = d.zona;
  });
}

// Geolocalización automática desde la Dirección: al escribir (debounce 700ms,
// mínimo 6 caracteres) consulta obra_geocode (proxy Nominatim server-side) y
// rellena "lat,lon" en Geolocalización. Solo autorrellena si el campo está
// vacío o fue autorrellenado antes (hueAutoGeo=1); si el usuario lo edita a
// mano, se respeta y se deja de sobrescribir. Delegado + guard, igual que el
// resto del módulo, para sobrevivir a los swaps de HTMX.
if (!window.__goObraGeoInit) {
  window.__goObraGeoInit = true;
  var __goGeoTimer = null, __goGeoSeq = 0;
  document.addEventListener('input', function (e) {
    var t = e.target;
    if (!t || !t.matches) return;
    if (t.matches('form[data-hue-obra-form="1"] input[data-hue-geo="1"]')) {
      delete t.dataset.hueAutoGeo;
      return;
    }
    if (!t.matches('form[data-hue-obra-form="1"] input[data-hue-direccion="1"]')) return;
    var form = t.closest('form');
    var geo = form && form.elements['geolocalizacion'];
    var status = form && form.querySelector('[data-hue-geo-status]');
    if (!geo) return;
    if (geo.value.trim() && geo.dataset.hueAutoGeo !== '1') return; // valor manual: no tocar
    clearTimeout(__goGeoTimer);
    var query = t.value.trim();
    if (query.length < 6) { if (status) status.textContent = ''; return; }
    if (status) status.textContent = 'Buscando geolocalización…';
    __goGeoTimer = setTimeout(function () {
      var seq = ++__goGeoSeq;
      var url = new URL('router.php', window.location.href);
      url.searchParams.set('view', 'hue_proyectos');
      url.searchParams.set('action', 'obra_geocode');
      url.searchParams.set('q', query);
      fetch(url.toString(), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (payload) {
          if (seq !== __goGeoSeq) return;
          var item = payload && payload.ok && Array.isArray(payload.items) ? payload.items[0] : null;
          if (!item) { if (status) status.textContent = payload && payload.error ? payload.error : 'Sin coincidencias para esa dirección.'; return; }
          geo.value = Number(item.lat).toFixed(6) + ',' + Number(item.lon).toFixed(6);
          geo.dataset.hueAutoGeo = '1';
          if (status) status.textContent = 'Geolocalización detectada: ' + item.display_name;
        })
        .catch(function () { if (seq === __goGeoSeq && status) status.textContent = 'No se pudo geolocalizar ahora mismo.'; });
    }, 700);
  });
}
</script>
