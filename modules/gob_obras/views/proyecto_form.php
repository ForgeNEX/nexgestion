<?php
/**
 * NEX Obras · gob_obras · Alta/edición de obra (D3 · gob_obras).
 * Form de página completa que postea a obra_save. Si la obra nace de un
 * presupuesto aceptado llega auto-rellenada (importe_contratado = PEC, solo
 * lectura). Validación server-side con errores inline (gob_field_error) y
 * repoblado desde old. Éxito → HX-Redirect al panel de la obra.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? ($flash['old'] ?? []) : [];

$id   = (int)($_GET['id'] ?? 0);
$obra = $id > 0 ? gob_fetch('gob_obras', $id) : null;
if ($id > 0 && !$obra) {
    echo '<div data-module-root="gob_obras" class="p-8 text-center text-secondary">'
       . '<i data-lucide="search-x" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>'
       . 'La obra #' . $id . ' no existe. '
       . '<a' . gob_nav_attrs('router.php?view=gobo_proyectos') . ' class="text-indigo-600 underline">Volver al listado</a></div>';
    return;
}

// Valor de campo: 1º old (tras error de validación), 2º fila BD, 3º defecto
$v = fn(string $k, $def = '') => (string)($old[$k] ?? $obra[$k] ?? $def);

$clientes = gob_clients_options();
// Datos por cliente para autorrellenar el form al seleccionarlo (dirección/zona).
gob_clients_ensure_columns();
$cliData = [];
try {
    foreach ($pdo->query('SELECT id, address, zona FROM clients') as $c) {
        $cliData[(int)$c['id']] = ['address' => (string)($c['address'] ?? ''), 'zona' => (string)($c['zona'] ?? '')];
    }
} catch (Throwable $e) { /* sin columnas extra: el form funciona sin autorrelleno */ }
$jefes = []; // jefes de obra del módulo RRHH (opcional): [] si no está
if (gob_table_exists($pdo, 'gob_trabajadores')) {
    try { $jefes = $pdo->query("SELECT id, nombre FROM gob_trabajadores WHERE es_jefe_obra = 1 AND estado = 'activo' ORDER BY nombre")->fetchAll(); } catch (Throwable $e) {}
}
// gob_presupuestos es del módulo Presupuestos (opcional): gob_fetch degrada a null
$presu    = ($obra && !empty($obra['presupuesto_id'])) ? gob_fetch('gob_presupuestos', (int)$obra['presupuesto_id']) : null;
// Geolocalización: enlace "ver en mapa" + mapa embebido a partir del valor
// actual del campo (coordenadas → punto exacto; solo dirección → búsqueda).
// El mapa es un iframe de OpenStreetMap: sin librerías JS ni clave API.
$geoVal   = $v('geolocalizacion');
$dirVal   = $v('direccion');
$mapUrl   = gobo_map_url($geoVal, $dirVal);
$mapUrlG  = gobo_map_url_google($geoVal, $dirVal);
$embedUrl = gobo_map_embed_url($geoVal);
$geoOn    = gobo_geocoding_enabled();

$titulo   = $obra ? 'Editar obra ' . $obra['numero'] : 'Nueva obra';
$backUrl  = $obra ? 'router.php?view=gobo_proyecto_detalle&id=' . $id : 'router.php?view=gobo_proyectos';
$saveUrl  = 'router.php?view=gobo_proyecto_form' . ($id > 0 ? '&id=' . $id : '') . '&action=gobo_obra_save';
?>
<div data-module-root="gob_obras" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('hard-hat', s($titulo), $obra ? s($obra['nombre']) : 'Alta manual de proyecto de obra', '', $backUrl, $obra ? 'Volver a la obra' : 'Volver a obras') ?>

  <form data-gobo-obra-form="1" hx-post="<?= s($saveUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" class="max-w-3xl">
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="bg-surface rounded-xl border border-slate-200 p-5 space-y-4">

      <?php if ($presu): ?>
      <div class="flex items-center gap-2 px-3 py-2 rounded-lg bg-indigo-50 border border-indigo-200 text-[12px] text-indigo-700">
        <i data-lucide="file-check" class="w-4 h-4 shrink-0"></i>
        Obra creada desde el presupuesto aceptado
        <a<?= gob_nav_attrs('router.php?view=gobp_presupuesto_detalle&id=' . (int)$presu['id']) ?> class="font-semibold underline"><?= s($presu['numero']) ?></a>
        · PEC <?= gob_money($presu['pec']) ?> (baseline, solo lectura)
      </div>
      <?php endif; ?>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="md:col-span-2">
          <?= gob_label('Nombre de la obra', true) ?>
          <input name="nombre" value="<?= s($v('nombre')) ?>" placeholder="Ej. Reforma integral vivienda C/ Feria 12" class="<?= gob_input_cls($errors, 'nombre') ?>">
          <?= gob_field_error($errors, 'nombre') ?>
        </div>
        <div>
          <?= gob_label('Cliente', true) ?>
          <select name="client_id" class="<?= gob_input_cls($errors, 'client_id') ?>">
            <option value="">— Selecciona cliente —</option>
            <?php foreach ($clientes as $cid => $cn): ?>
              <option value="<?= (int)$cid ?>" <?= (int)$v('client_id') === (int)$cid ? 'selected' : '' ?>><?= s($cn) ?></option>
            <?php endforeach; ?>
          </select>
          <?= gob_field_error($errors, 'client_id') ?>
        </div>
        <div>
          <?= gob_label('Tipo de obra') ?>
          <select name="tipo_obra" class="<?= gob_input_cls($errors, 'tipo_obra') ?>">
            <?php foreach (gob_tipos_obra() as $k => $t): ?>
              <option value="<?= s($k) ?>" <?= $v('tipo_obra', 'reforma_integral') === $k ? 'selected' : '' ?>><?= s($t['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-2">
          <?= gob_label('Dirección') ?>
          <div class="flex gap-2">
            <input name="direccion" data-gobo-direccion="1" value="<?= s($v('direccion')) ?>" placeholder="Calle, número, CP, ciudad" class="<?= gob_input_cls($errors, 'direccion') ?>" autocomplete="off">
            <?php // Se renderiza siempre (oculto si las llamadas salientes están desactivadas)
                  // para poder mostrarlo/ocultarlo al vuelo desde el interruptor de abajo. ?>
            <button type="button" data-gobo-geocode="1"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 text-[12px] font-semibold text-slate-600 hover:border-indigo-300 hover:text-indigo-700 hover:bg-indigo-50 disabled:opacity-50 <?= $geoOn ? '' : 'hidden' ?>"
                    title="Busca la dirección en OpenStreetMap y rellena las coordenadas">
              <i data-lucide="locate-fixed" class="w-3.5 h-3.5"></i>Localizar dirección</button>
          </div>
        </div>
        <div class="md:col-span-2">
          <?= gob_label('Geolocalización') ?>
          <input name="geolocalizacion" data-gobo-geo="1" value="<?= s($v('geolocalizacion')) ?>" placeholder="37.3891,-5.9845 o referencia" class="<?= gob_input_cls($errors, 'geolocalizacion') ?>" autocomplete="off">
          <div class="flex flex-wrap items-center gap-3 mt-1">
            <a data-gobo-map-link href="<?= s($mapUrl ?: 'https://www.openstreetmap.org/') ?>" target="_blank" rel="noopener noreferrer" hx-boost="false"
               class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:underline <?= $mapUrl ? '' : 'hidden' ?>">
              <i data-lucide="map-pin" class="w-3 h-3"></i>Ver en mapa (OpenStreetMap)</a>
            <a data-gobo-map-link-g href="<?= s($mapUrlG ?: 'https://www.google.com/maps') ?>" target="_blank" rel="noopener noreferrer" hx-boost="false"
               class="inline-flex items-center gap-1 text-[11px] text-slate-500 hover:text-indigo-600 hover:underline <?= $mapUrlG ? '' : 'hidden' ?>">
              <i data-lucide="external-link" class="w-3 h-3"></i>Google Maps</a>
            <p data-gobo-geo-status class="text-[10.5px] text-slate-400"></p>
          </div>
          <p class="text-[10.5px] text-slate-400 mt-1">
            <span data-gobo-geo-note><?= $geoOn
              ? '«Localizar dirección» consulta OpenStreetMap (Nominatim, gratuito y sin clave API) solo cuando lo pulsas, y guarda el resultado en caché.'
              : 'Geocodificación online desactivada: escribe las coordenadas a mano.' ?></span>
            <button type="button" <?= $geoOn ? 'data-gobo-geo-off="1"' : 'data-gobo-geo-on="1"' ?> class="underline hover:text-slate-600"><?= $geoOn ? 'Desactivar llamadas externas' : 'Activar' ?></button>
          </p>
          <div data-gobo-map-wrap class="mt-2 rounded-lg border border-slate-200 overflow-hidden <?= $embedUrl ? '' : 'hidden' ?>">
            <iframe data-gobo-map-frame src="<?= s($embedUrl ?: 'about:blank') ?>" title="Mapa de la obra" loading="lazy" referrerpolicy="no-referrer"
                    class="w-full block" style="height:220px;border:0"></iframe>
          </div>
        </div>
        <div>
          <?= gob_label('Jefe de obra') ?>
          <select name="jefe_obra_id" class="<?= gob_input_cls($errors, 'jefe_obra_id') ?>">
            <option value="0">— Sin asignar —</option>
            <?php foreach ($jefes as $j): ?>
              <option value="<?= (int)$j['id'] ?>" <?= (int)$v('jefe_obra_id') === (int)$j['id'] ? 'selected' : '' ?>><?= s($j['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= gob_label('Fecha de inicio', true) ?>
          <input type="date" name="fecha_inicio" value="<?= s($v('fecha_inicio')) ?>" class="<?= gob_input_cls($errors, 'fecha_inicio') ?>">
          <?= gob_field_error($errors, 'fecha_inicio') ?>
        </div>
        <div>
          <?= gob_label('Fecha fin prevista') ?>
          <input type="date" name="fecha_fin_prevista" value="<?= s($v('fecha_fin_prevista')) ?>" class="<?= gob_input_cls($errors, 'fecha_fin_prevista') ?>">
          <?= gob_field_error($errors, 'fecha_fin_prevista') ?>
        </div>
        <div>
          <?= gob_label('Estado') ?>
          <select name="estado" class="<?= gob_input_cls($errors, 'estado') ?>">
            <?php foreach (gobo_estados_obra() as $k => $e): ?>
              <option value="<?= s($k) ?>" <?= $v('estado', 'planificacion') === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= gob_label('Umbral de desviación (%)') ?>
          <input name="umbral_desviacion_pct" value="<?= s($v('umbral_desviacion_pct', '10')) ?>" inputmode="decimal" class="<?= gob_input_cls($errors, 'umbral_desviacion_pct') ?>">
          <?= gob_field_error($errors, 'umbral_desviacion_pct') ?>
          <p class="text-[10.5px] text-slate-400 mt-1">Sobrecoste real vs contratado a partir del cual la obra se marca como desviada.</p>
        </div>
        <div>
          <?= gob_label('Importe contratado (€)') ?>
          <?php if ($presu): ?>
            <input value="<?= s(number_format((float)$obra['importe_contratado'], 2, ',', '.')) ?>" disabled class="w-full rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-[13px] text-slate-500">
            <p class="text-[10.5px] text-slate-400 mt-1">Baseline fijado por el PEC del presupuesto aceptado; no editable.</p>
          <?php else: ?>
            <input name="importe_contratado" value="<?= s($v('importe_contratado', '0')) ?>" inputmode="decimal" class="<?= gob_input_cls($errors, 'importe_contratado') ?>">
            <?= gob_field_error($errors, 'importe_contratado') ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2 mt-4">
      <a href="<?= s($backUrl) ?>" hx-get="<?= s($backUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="px-4 py-2 rounded-lg border border-slate-300 text-[12.5px] font-medium text-slate-600 hover:bg-slate-50">Cancelar</a>
      <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
        <i data-lucide="save" class="w-3.5 h-3.5"></i><?= $obra ? 'Guardar cambios' : 'Crear obra' ?>
      </button>
    </div>
  </form>
</div>
<?= gob_shared_js() ?>
<script data-fragment-script="gobo-obra-form">
// Autorrelleno al elegir cliente: dirección y zona del cliente en los campos
// vacíos del form. Datos re-asignados en cada render; listener delegado en
// document con guard (convención del módulo: sobrevive a los swaps de HTMX).
window.__goboObraCliData = <?= json_encode($cliData, JSON_UNESCAPED_UNICODE) ?: '{}' ?>;
if (!window.__goboObraFormInit) {
  window.__goboObraFormInit = true;
  document.addEventListener('change', function (e) {
    if (!e.target || !e.target.matches || !e.target.matches('form[data-gobo-obra-form="1"] select[name="client_id"]')) return;
    var form = e.target.closest('form');
    var d = (window.__goboObraCliData || {})[e.target.value];
    if (!form || !d) return;
    var dir = form.elements['direccion'], geo = form.elements['geolocalizacion'];
    if (dir && !dir.value.trim() && d.address) dir.value = d.address;
    if (geo && !geo.value.trim() && d.zona) geo.value = d.zona;
  });
}

// Geolocalización BAJO DEMANDA. Nunca se geocodifica al teclear (bombardearía
// el servicio público de OpenStreetMap): la llamada sale solo al pulsar
// "Localizar dirección", y el servidor además cachea y limita a 1 petición/s.
// El enlace "ver en mapa" y el mapa embebido se recalculan en cliente cada vez
// que cambia el campo, sin ninguna petición de red.
// Delegado en document + guard, como el resto del módulo (sobrevive a los swaps).
if (!window.__goboObraGeoInit) {
  window.__goboObraGeoInit = true;

  function goboGeoParse(raw) {
    var m = String(raw || '').match(/^\s*(-?\d{1,3}(?:[.,]\d+)?)\s*[;,\s]\s*(-?\d{1,3}(?:[.,]\d+)?)\s*$/);
    if (!m) return null;
    var lat = parseFloat(m[1].replace(',', '.')), lon = parseFloat(m[2].replace(',', '.'));
    if (!isFinite(lat) || !isFinite(lon)) return null;
    if (lat < -90 || lat > 90 || lon < -180 || lon > 180) return null;
    if (lat === 0 && lon === 0) return null;
    return { lat: lat, lon: lon };
  }

  // Sincroniza enlaces de mapa + iframe con lo que hay ahora en los campos.
  window.goboGeoSyncUi = function (form) {
    if (!form) return;
    var geo = form.elements['geolocalizacion'], dir = form.elements['direccion'];
    var osm = form.querySelector('[data-gobo-map-link]'), goo = form.querySelector('[data-gobo-map-link-g]');
    var wrap = form.querySelector('[data-gobo-map-wrap]'), frame = form.querySelector('[data-gobo-map-frame]');
    var c = geo ? goboGeoParse(geo.value) : null;
    var q = (geo && geo.value.trim()) || (dir && dir.value.trim()) || '';
    if (dir && dir.value.trim()) q = dir.value.trim();
    var uOsm = '', uGoo = '';
    if (c) {
      uOsm = 'https://www.openstreetmap.org/?mlat=' + c.lat.toFixed(6) + '&mlon=' + c.lon.toFixed(6) + '#map=17/' + c.lat.toFixed(6) + '/' + c.lon.toFixed(6);
      uGoo = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(c.lat.toFixed(6) + ',' + c.lon.toFixed(6));
    } else if (q) {
      uOsm = 'https://www.openstreetmap.org/search?query=' + encodeURIComponent(q);
      uGoo = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(q);
    }
    if (osm) { osm.href = uOsm || 'https://www.openstreetmap.org/'; osm.classList.toggle('hidden', !uOsm); }
    if (goo) { goo.href = uGoo || 'https://www.google.com/maps'; goo.classList.toggle('hidden', !uGoo); }
    if (wrap && frame) {
      if (c) {
        var d = 0.004;
        var bbox = (c.lon - d).toFixed(6) + ',' + (c.lat - d).toFixed(6) + ',' + (c.lon + d).toFixed(6) + ',' + (c.lat + d).toFixed(6);
        var src = 'https://www.openstreetmap.org/export/embed.html?bbox=' + encodeURIComponent(bbox) + '&layer=mapnik&marker=' + encodeURIComponent(c.lat.toFixed(6) + ',' + c.lon.toFixed(6));
        if (frame.getAttribute('src') !== src) frame.setAttribute('src', src);
        wrap.classList.remove('hidden');
      } else {
        wrap.classList.add('hidden');
        frame.setAttribute('src', 'about:blank');
      }
    }
  };

  document.addEventListener('input', function (e) {
    var t = e.target;
    if (!t || !t.matches) return;
    if (!t.matches('form[data-gobo-obra-form="1"] input[data-gobo-geo="1"], form[data-gobo-obra-form="1"] input[data-gobo-direccion="1"]')) return;
    window.goboGeoSyncUi(t.closest('form'));
  });

  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('[data-gobo-geocode], [data-gobo-geo-off], [data-gobo-geo-on]') : null;
    if (!btn) return;
    var form = btn.closest('form[data-gobo-obra-form="1"]');
    if (!form) return;
    e.preventDefault();

    // Activar/desactivar las llamadas salientes (ajuste gob_geocoding_enabled).
    if (btn.hasAttribute('data-gobo-geo-off') || btn.hasAttribute('data-gobo-geo-on')) {
      var on = btn.hasAttribute('data-gobo-geo-on') ? 1 : 0;
      gobPost('router.php?view=gobo_proyecto_form&action=gobo_geo_config', { enabled: on }, function (j) {
        if (!j || j.ok === false) return;
        var loc = form.querySelector('[data-gobo-geocode]');
        if (loc) loc.classList.toggle('hidden', !on);
        var note = form.querySelector('[data-gobo-geo-note]');
        if (note) note.textContent = on
          ? '«Localizar dirección» consulta OpenStreetMap (Nominatim, gratuito y sin clave API) solo cuando lo pulsas, y guarda el resultado en caché.'
          : 'Geocodificación online desactivada: escribe las coordenadas a mano.';
        btn.textContent = on ? 'Desactivar llamadas externas' : 'Activar';
        btn.removeAttribute(on ? 'data-gobo-geo-on' : 'data-gobo-geo-off');
        btn.setAttribute(on ? 'data-gobo-geo-off' : 'data-gobo-geo-on', '1');
      });
      return;
    }

    // Localizar dirección (una sola petición saliente por clic).
    var dir = form.elements['direccion'], geo = form.elements['geolocalizacion'];
    var status = form.querySelector('[data-gobo-geo-status]');
    var query = dir ? dir.value.trim() : '';
    if (query.length < 5) {
      if (status) status.textContent = 'Escribe primero la dirección (calle, número, ciudad).';
      return;
    }
    btn.disabled = true;
    if (status) status.textContent = 'Buscando la dirección en OpenStreetMap…';
    var p = gobPost('router.php?view=gobo_proyecto_form&action=gobo_obra_geocode', { direccion: query }, function (j) {
      if (!j || j.ok === false || !j.coords) {
        if (status) status.textContent = (j && j.msg) ? j.msg : 'No se pudo localizar la dirección.';
        return;
      }
      if (geo) geo.value = j.coords;
      if (status) status.textContent = j.display_name ? ('Localizada: ' + j.display_name) : 'Coordenadas obtenidas.';
      window.goboGeoSyncUi(form);
    });
    // gobPost NO invoca el callback si la petición falla (red caída, respuesta
    // no JSON): el botón se reactiva aquí para no dejarlo colgado.
    if (p && p.then) p.then(function () { btn.disabled = false; if (status && status.textContent === 'Buscando la dirección en OpenStreetMap…') status.textContent = 'No se pudo contactar con el servicio. Inténtalo más tarde o escribe las coordenadas a mano.'; });
    else btn.disabled = false;
  });
}

// Estado inicial de enlaces/mapa tras cada render del formulario.
(function () {
  var f = document.querySelector('form[data-gobo-obra-form="1"]');
  if (f && window.goboGeoSyncUi) window.goboGeoSyncUi(f);
})();
</script>
