<?php
/**
 * FLOTA · Vista flota_vehiculo_form (?id=N opcional) — alta / edición de vehículo.
 * Secciones colapsables (Alpine, abiertas por defecto, chevron animado):
 * Identificación · Estado y ubicación · Precios · Adquisición · Notas internas.
 * Validación en vivo de matrícula (matricula_check, debounce 400ms, verde/rojo),
 * tabindex correlativo + Enter salta al siguiente campo (form.fl-form),
 * errores server-side inline (fl_field_error) + repoblado con `old`.
 * Fotos y documentos se gestionan después en la ficha del vehículo.
 */
require_once __DIR__ . '/../includes/ui.php';
fl_require('ver');

$flash = $module_action_result ?? null;
echo fl_flash_toast($flash) . fl_saved_toast() . fl_shared_js();

$errors = is_array($flash) ? (array)($flash['errors'] ?? []) : [];
$oldPost = is_array($flash) ? (array)($flash['old'] ?? []) : [];

$id       = (int)($oldPost['id'] ?? ($_GET['id'] ?? 0));
$vehiculo = $id ? fl_vehiculo($id) : null;

if ($id && !$vehiculo) { ?>
<div data-module-root="flota" class="max-w-lg mx-auto mt-12 text-center bg-surface rounded-xl border border-slate-200 p-8">
  <i data-lucide="car-front" class="w-8 h-8 mx-auto mb-3 text-slate-500"></i>
  <p class="text-[14px] font-semibold text-primary">Vehículo no encontrado</p>
  <p class="text-[12px] text-secondary mt-1 mb-4">El vehículo que intentas editar no existe o fue dado de baja.</p>
  <?php echo fl_btn('router.php?view=flota_panel', 'arrow-left', 'Volver al inventario'); ?>
</div>
<?php return; }

$old    = $oldPost ?: ($vehiculo ?? []);
$isEdit = $vehiculo !== null;

// Prioridad de valores: POST fallido > BD > por defecto
$val = function (string $k, $default = '') use ($oldPost, $vehiculo) {
    if (array_key_exists($k, $oldPost)) return (string)$oldPost[$k];
    if ($vehiculo && array_key_exists($k, $vehiculo) && $vehiculo[$k] !== null) return (string)$vehiculo[$k];
    return (string)$default;
};
// Decimal BD (punto) → formato UI es-ES con coma
$dec = function (string $k, $default = '') use ($val) {
    $v = $val($k, $default);
    if ($v === '') return '';
    return is_numeric($v) ? number_format((float)$v, 2, ',', '') : $v;
};

$estados      = fl_estados();
$disponible   = fl_estado_by_clave('disponible');
$estadoSel    = (int)$val('estado_id', (string)($disponible['id'] ?? array_key_first($estados) ?? 0));
$combSel      = $val('combustible', 'gasolina');
$cambioSel    = $val('cambio', 'manual');

// Fuente de adquisición: combobox editable (datalist de fl_fuentes + texto libre)
$fuentes = [];
try {
    $fuentes = $pdo->query('SELECT nombre FROM fl_fuentes ORDER BY veces_usada DESC, nombre')->fetchAll(PDO::FETCH_COLUMN) ?: [];
} catch (Throwable $e) {}
$fuentePre = $val('fuente', '');
if ($fuentePre === '' && $vehiculo && !empty($vehiculo['fuente_id'])) {
    $f = fl_fetch('fl_fuentes', (int)$vehiculo['fuente_id']);
    $fuentePre = (string)($f['nombre'] ?? '');
}

// Cliente/proveedor de origen: autocompletar contra clients del core (asociación
// explícita por id — p.ej. cliente que entrega su coche a cambio) + texto libre.
$clientes  = fl_clients_options();
$origenPre = $val('origen_texto', '');
$origenClientePre = (int)$val('origen_cliente_id', $vehiculo['origen_cliente_id'] ?? 0);
if ($origenClientePre > 0 && !isset($clientes[$origenClientePre])) $origenClientePre = 0;
if ($origenPre === '' && $origenClientePre > 0) {
    $origenPre = $clientes[$origenClientePre] ?? '';
}

// Comercial asignado: usuarios del core (tabla users)
$comerciales = [];
try {
    foreach ($pdo->query('SELECT id, name FROM users ORDER BY name') as $u) {
        $comerciales[(int)$u['id']] = (string)$u['name'];
    }
} catch (Throwable $e) {}
$comercialSel = (int)$val('comercial_id', '0');

$actionUrl = 'router.php?view=flota_vehiculo_form&action=vehiculo_save' . ($isEdit ? '&id=' . $id : '');
$cancelUrl = $isEdit ? 'router.php?view=flota_vehiculo&id=' . $id : 'router.php?view=flota_panel';
$checkUrl  = 'router.php?view=flota_vehiculo_form&action=matricula_check&ajax=1&id=' . $id;

// tabindex correlativo en TODOS los campos (1,2,3…)
$ti  = 0;
$tab = function () use (&$ti) { $ti++; return ' tabindex="' . $ti . '"'; };

// ── Campos heredados de Captación de vehículos (mismas claves de catálogo) ──
// Select con la clave EXACTA del catálogo compartido (fl_etiquetas_dgt,
// fl_usos_anteriores, …): así el dato viaja entre módulos sin traducción.
$selectCat = function (string $name, array $catalogo, string $vacio = '— Sin especificar —')
        use ($val, $tab, $errors): string {
    $sel = $val($name);
    $h = '<select name="' . s($name) . '"' . $tab() . ' class="' . fl_input_cls($errors, $name) . '">'
       . '<option value="">' . s($vacio) . '</option>';
    foreach ($catalogo as $k => $c) {
        $h .= '<option value="' . s((string)$k) . '"' . ((string)$k === $sel ? ' selected' : '') . '>'
            . s((string)$c['label']) . '</option>';
    }
    return $h . '</select>' . fl_field_error($errors, $name);
};
// Casilla booleana: hidden con 0 delante para que el POST traiga siempre el
// campo (si no, desmarcar una casilla no llegaría al servidor y no se podría
// distinguir de «no enviado»).
$checkBool = function (string $name, string $label) use ($val, $tab): string {
    $def = $name === 'arranca_ok' ? '1' : '0';   // «Arranca y circula» viene marcado por defecto
    $v   = $val($name, $def);
    return '<label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-2 cursor-pointer hover:bg-slate-50">'
         . '<input type="hidden" name="' . s($name) . '" value="0">'
         . '<input type="checkbox" name="' . s($name) . '" value="1"' . ((int)$v === 1 ? ' checked' : '') . $tab()
         . ' class="rounded border-slate-300 text-indigo-600">'
         . '<span class="text-[12px] text-primary">' . s($label) . '</span></label>';
};

$sectionHead = function (string $icon, string $title, string $subtitle = ''): string {
    return '<button type="button" @click="open = !open" tabindex="-1"
                    class="w-full flex items-center justify-between gap-3 px-4 py-3 text-left group">
              <span class="flex items-center gap-2">
                <span class="w-7 h-7 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center shrink-0">
                  <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5 text-indigo-600"></i>
                </span>
                <span>
                  <span class="block text-[13px] font-semibold text-primary">' . s($title) . '</span>'
                  . ($subtitle !== '' ? '<span class="block text-[10.5px] text-secondary">' . s($subtitle) . '</span>' : '') .
                '</span>
              </span>
              <span class="transition-transform duration-200 text-slate-400 group-hover:text-slate-600" :class="open ? \'\' : \'-rotate-90\'">
                <i data-lucide="chevron-down" class="w-4 h-4"></i>
              </span>
            </button>';
};
?>
<div data-module-root="flota" class="max-w-5xl mx-auto">

  <?php echo fl_page_header(
      $isEdit ? 'car-front' : 'plus',
      $isEdit ? 'Editar vehículo <span class="text-slate-400 font-normal">· ' . s($vehiculo['matricula']) . '</span>' : 'Nuevo vehículo',
      '',
      '',
      $cancelUrl,
      $isEdit ? 'Volver a la ficha' : 'Volver al inventario'
  ); ?>

  <form class="fl-form" method="POST" action="<?php echo s($actionUrl); ?>"
        hx-post="<?php echo s($actionUrl); ?>" hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?php echo $id; ?>">

    <!-- ── Sección 1 · Identificación ─────────────────────────────────────── -->
    <div class="fl-section bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" x-data="{ open: true }">
      <?php echo $sectionHead('badge-check', 'Identificación', 'Matrícula, marca y datos técnicos del vehículo'); ?>
      <div x-show="open" x-transition.opacity.duration.150ms class="px-4 pb-4 border-t border-slate-100 pt-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
          <div>
            <?php echo fl_label('Matrícula', true); ?>
            <div class="relative">
              <input type="text" name="matricula" id="fl-matricula" autocomplete="off" required aria-required="true"<?php echo $tab(); ?>
                     value="<?php echo s($val('matricula')); ?>" placeholder="0000XXX"
                     data-check-url="<?php echo s($checkUrl); ?>"
                     class="<?php echo fl_input_cls($errors, 'matricula'); ?> pr-8 uppercase">
              <span class="absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none">
                <span id="fl-mat-ok" class="hidden text-emerald-500"><i data-lucide="circle-check" class="w-4 h-4"></i></span>
                <span id="fl-mat-bad" class="hidden text-red-500"><i data-lucide="circle-x" class="w-4 h-4"></i></span>
              </span>
            </div>
            <p id="fl-mat-msg" class="hidden mt-1 text-[11px] flex items-center gap-1"></p>
            <?php echo fl_field_error($errors, 'matricula'); ?>
          </div>
          <div>
            <?php echo fl_label('VIN (bastidor)'); ?>
            <input type="text" name="vin"<?php echo $tab(); ?> value="<?php echo s($val('vin')); ?>"
                   placeholder="VF1XXXXXXXXXXXXXX" maxlength="40" class="<?php echo fl_input_cls($errors, 'vin'); ?> uppercase">
            <?php echo fl_field_error($errors, 'vin'); ?>
          </div>
          <div>
            <?php echo fl_label('Marca', true); ?>
            <input type="text" name="marca" required aria-required="true"<?php echo $tab(); ?> value="<?php echo s($val('marca')); ?>"
                   placeholder="p. ej. Volkswagen" class="<?php echo fl_input_cls($errors, 'marca'); ?>">
            <?php echo fl_field_error($errors, 'marca'); ?>
          </div>
          <div>
            <?php echo fl_label('Modelo', true); ?>
            <input type="text" name="modelo" required aria-required="true"<?php echo $tab(); ?> value="<?php echo s($val('modelo')); ?>"
                   placeholder="p. ej. Golf" class="<?php echo fl_input_cls($errors, 'modelo'); ?>">
            <?php echo fl_field_error($errors, 'modelo'); ?>
          </div>
          <div>
            <?php echo fl_label('Versión'); ?>
            <input type="text" name="version"<?php echo $tab(); ?> value="<?php echo s($val('version')); ?>"
                   placeholder="p. ej. 2.0 TDI 150CV DSG" class="<?php echo fl_input_cls($errors, 'version'); ?>">
          </div>
          <div>
            <?php echo fl_label('Año', true); ?>
            <input type="number" name="anio" min="1900" max="2100" required aria-required="true"<?php echo $tab(); ?>
                   value="<?php echo s($val('anio')); ?>" placeholder="<?php echo fl_now('Y'); ?>"
                   class="<?php echo fl_input_cls($errors, 'anio'); ?>">
            <?php echo fl_field_error($errors, 'anio'); ?>
          </div>
          <div>
            <?php echo fl_label('Color'); ?>
            <!-- autocomplete=off: sin él el navegador despliega su historial de
                 valores guardados para campos llamados "color" -->
            <input type="text" name="color"<?php echo $tab(); ?> value="<?php echo s($val('color')); ?>" autocomplete="off"
                   placeholder="p. ej. Gris plata" class="<?php echo fl_input_cls($errors, 'color'); ?>">
          </div>
          <div>
            <?php echo fl_label('Puertas'); ?>
            <input type="number" name="puertas" min="1" max="9"<?php echo $tab(); ?>
                   value="<?php echo s($val('puertas')); ?>" placeholder="5" class="<?php echo fl_input_cls($errors, 'puertas'); ?>">
            <?php echo fl_field_error($errors, 'puertas'); ?>
          </div>
          <div>
            <?php echo fl_label('Potencia (CV)'); ?>
            <input type="number" name="potencia_cv" min="1"<?php echo $tab(); ?>
                   value="<?php echo s($val('potencia_cv')); ?>" placeholder="150" class="<?php echo fl_input_cls($errors, 'potencia_cv'); ?>">
            <?php echo fl_field_error($errors, 'potencia_cv'); ?>
          </div>
          <div>
            <?php echo fl_label('Kilómetros', true); ?>
            <input type="number" name="km" min="0" step="1" required aria-required="true"<?php echo $tab(); ?>
                   value="<?php echo s($val('km')); ?>" placeholder="120000" class="<?php echo fl_input_cls($errors, 'km'); ?>">
            <?php echo fl_field_error($errors, 'km'); ?>
          </div>
          <div>
            <?php echo fl_label('Combustible', true); ?>
            <select name="combustible" required aria-required="true"<?php echo $tab(); ?> class="<?php echo fl_input_cls($errors, 'combustible'); ?>">
              <?php foreach (fl_combustibles() as $k => $c): ?>
              <option value="<?php echo s($k); ?>" <?php echo $combSel === $k ? 'selected' : ''; ?>><?php echo s($c['label']); ?></option>
              <?php endforeach; ?>
            </select>
            <?php echo fl_field_error($errors, 'combustible'); ?>
          </div>
          <div>
            <?php echo fl_label('Cambio', true); ?>
            <select name="cambio" required aria-required="true"<?php echo $tab(); ?> class="<?php echo fl_input_cls($errors, 'cambio'); ?>">
              <?php foreach (fl_cambios() as $k => $c): ?>
              <option value="<?php echo s($k); ?>" <?php echo $cambioSel === $k ? 'selected' : ''; ?>><?php echo s($c['label']); ?></option>
              <?php endforeach; ?>
            </select>
            <?php echo fl_field_error($errors, 'cambio'); ?>
          </div>
        </div>
      </div>
    </div>

    <!-- ── Sección 2 · Estado y ubicación ─────────────────────────────────── -->
    <div class="fl-section bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" x-data="{ open: true }">
      <?php echo $sectionHead('map-pin', 'Estado y ubicación'); ?>
      <div x-show="open" x-transition.opacity.duration.150ms class="px-4 pb-4 border-t border-slate-100 pt-3">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div x-data="{ est: '<?php echo $estadoSel; ?>' }">
            <?php echo fl_label('Estado', true); ?>
            <div class="flex items-center gap-2">
              <span class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-center shrink-0" title="Color del estado">
                <?php foreach ($estados as $eid => $e): $dot = fl_color_classes($e['color'])['dot']; ?>
                <span class="w-2.5 h-2.5 rounded-full <?php echo $dot; ?>"
                      x-show="est === '<?php echo $eid; ?>'" <?php echo $eid !== $estadoSel ? 'x-cloak' : ''; ?>></span>
                <?php endforeach; ?>
              </span>
              <select name="estado_id" x-model="est" required aria-required="true"<?php echo $tab(); ?> class="<?php echo fl_input_cls($errors, 'estado_id'); ?>">
                <?php foreach ($estados as $eid => $e): ?>
                <option value="<?php echo $eid; ?>" <?php echo $eid === $estadoSel ? 'selected' : ''; ?>>&#9679; <?php echo s($e['nombre']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php echo fl_field_error($errors, 'estado_id'); ?>
          </div>
          <div>
            <?php echo fl_label('Zona'); ?>
            <input type="text" name="ubicacion_zona"<?php echo $tab(); ?> value="<?php echo s($val('ubicacion_zona')); ?>"
                   placeholder="p. ej. Campa exterior" class="<?php echo fl_input_cls($errors, 'ubicacion_zona'); ?>">
          </div>
          <div>
            <?php echo fl_label('Posición'); ?>
            <input type="text" name="ubicacion_posicion"<?php echo $tab(); ?> value="<?php echo s($val('ubicacion_posicion')); ?>"
                   placeholder="p. ej. Fila 3 · Plaza 12" class="<?php echo fl_input_cls($errors, 'ubicacion_posicion'); ?>">
          </div>
        </div>
      </div>
    </div>

    <!-- ── Sección 3 · Precios ────────────────────────────────────────────── -->
    <div class="fl-section bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" x-data="{ open: true }">
      <?php echo $sectionHead('euro', 'Precios', 'Compra (interno) y venta al público'); ?>
      <div x-show="open" x-transition.opacity.duration.150ms class="px-4 pb-4 border-t border-slate-100 pt-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <!-- precio_compra: dato interno, SOLO visible para admin en el core real (clase fl-admin-only) -->
          <div class="fl-admin-only">
            <?php echo fl_label('Precio de compra (€)'); ?>
            <input type="text" inputmode="decimal" name="precio_compra"<?php echo $tab(); ?>
                   value="<?php echo s($dec('precio_compra')); ?>" placeholder="0,00"
                   class="<?php echo fl_input_cls($errors, 'precio_compra'); ?>">
            <?php echo fl_field_error($errors, 'precio_compra'); ?>
            <p class="mt-1 text-[10px] text-slate-400 flex items-center gap-1">
              <i data-lucide="lock" class="w-3 h-3"></i> Solo visible para administradores.
            </p>
          </div>
          <div>
            <?php echo fl_label('Precio de venta (€)', true); ?>
            <input type="text" inputmode="decimal" name="precio_venta" required aria-required="true"<?php echo $tab(); ?>
                   value="<?php echo s($dec('precio_venta')); ?>" placeholder="0,00"
                   class="<?php echo fl_input_cls($errors, 'precio_venta'); ?>">
            <?php echo fl_field_error($errors, 'precio_venta'); ?>
          </div>
          <div>
            <?php echo fl_label('Comercial asignado'); ?>
            <select name="comercial_id"<?php echo $tab(); ?> class="<?php echo fl_input_cls($errors, 'comercial_id'); ?>">
              <option value="">— Sin asignar —</option>
              <?php foreach ($comerciales as $cid => $cnombre): ?>
              <option value="<?php echo $cid; ?>"<?php echo $cid === $comercialSel ? ' selected' : ''; ?>><?php echo s($cnombre); ?></option>
              <?php endforeach; ?>
            </select>
            <?php echo fl_field_error($errors, 'comercial_id'); ?>
          </div>
          <div>
            <?php echo fl_label('Comisión del comercial (%)'); ?>
            <input type="text" inputmode="decimal" name="comision_pct"<?php echo $tab(); ?>
                   value="<?php echo s($dec('comision_pct')); ?>" placeholder="0,00"
                   class="<?php echo fl_input_cls($errors, 'comision_pct'); ?>">
            <?php echo fl_field_error($errors, 'comision_pct'); ?>
            <p class="mt-1 text-[10px] text-slate-400">Porcentaje sobre el precio de venta.</p>
          </div>
        </div>
      </div>
    </div>

    <!-- ── Sección 4 · Adquisición ────────────────────────────────────────── -->
    <div class="fl-section bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" x-data="{ open: true }">
      <?php echo $sectionHead('handshake', 'Adquisición', 'De dónde procede el vehículo'); ?>
      <div x-show="open" x-transition.opacity.duration.150ms class="px-4 pb-4 border-t border-slate-100 pt-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          <div>
            <?php echo fl_label('Fuente de adquisición'); ?>
            <input type="text" name="fuente" list="fl-fuentes-dl"<?php echo $tab(); ?>
                   value="<?php echo s($fuentePre); ?>" placeholder="Compra a particular, subasta…"
                   class="<?php echo fl_input_cls($errors, 'fuente'); ?>">
            <datalist id="fl-fuentes-dl">
              <?php foreach ($fuentes as $f): ?><option value="<?php echo s((string)$f); ?>"></option><?php endforeach; ?>
            </datalist>
            <p class="mt-1 text-[10px] text-slate-400">El canal por el que llegó el vehículo.</p>
          </div>
          <div>
            <?php echo fl_label('Entregado por (cliente / proveedor)'); ?>
            <!-- Datalist nativo pero de relleno DIFERIDO: vacío al pinchar; a
                 partir de la 3ª letra se rellena solo con los clientes del CRM
                 cuyo nombre coincide (sin distinguir mayúsculas/acentos). Al
                 elegir uno, el guardado lo vincula por nombre exacto
                 (origen_cliente_id). -->
            <input type="text" name="origen_texto" list="fl-clientes-dl" autocomplete="off"<?php echo $tab(); ?>
                   value="<?php echo s($origenPre); ?>" placeholder="Nombre de quien lo entregó…"
                   class="<?php echo fl_input_cls($errors, 'origen_texto'); ?>">
            <datalist id="fl-clientes-dl"></datalist>
            <p class="mt-1 text-[10px] text-slate-400">Quién lo entregó: busca un cliente del CRM o escribe un nombre.</p>
            <script data-fragment-script="fl-origen-datalist">
            // Lista de clientes del CRM para las sugerencias (se refresca en cada render)
            window.__flClientesOrigen = <?php echo json_encode(array_values(array_map('strval', $clientes)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            (function () {
              if (window.__flOrigenDatalistInit) return;
              window.__flOrigenDatalistInit = true;
              var norm = function (s) {
                s = (s || '').toLowerCase();
                try { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } catch (e) {}
                return s;
              };
              document.addEventListener('input', function (e) {
                if (!e.target || e.target.name !== 'origen_texto') return;
                var dl = document.getElementById('fl-clientes-dl');
                if (!dl) return;
                var q = norm(e.target.value.trim());
                dl.innerHTML = '';
                if (q.length < 3) return; // sugerencias solo a partir de la 3ª letra
                var lista = window.__flClientesOrigen || [];
                var n = 0;
                for (var i = 0; i < lista.length && n < 15; i++) {
                  if (norm(lista[i]).indexOf(q) !== -1) {
                    var op = document.createElement('option');
                    op.value = lista[i];
                    dl.appendChild(op);
                    n++;
                  }
                }
              });
            })();
            </script>
          </div>
          <div>
            <?php echo fl_label('Fecha de adquisición'); ?>
            <input type="date" name="fecha_adquisicion"<?php echo $tab(); ?>
                   value="<?php echo s($val('fecha_adquisicion')); ?>" class="<?php echo fl_input_cls($errors, 'fecha_adquisicion'); ?>">
            <?php echo fl_field_error($errors, 'fecha_adquisicion'); ?>
          </div>
        </div>
        <p class="mt-2 text-[10.5px] text-slate-400">El importe pagado por el vehículo es el «Precio de compra» de la sección Precios.</p>
      </div>
    </div>

    <!-- ── Sección 5 · Situación legal y administrativa ───────────────────── -->
    <!-- Estos tres bloques son las columnas que llegan 1:1 desde una captación
         (mismas claves de desplegable): editables también a mano aquí. -->
    <div class="fl-section bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" x-data="{ open: false }">
      <?php echo $sectionHead('scale', 'Situación legal y administrativa', 'ITV, propietarios, cargas, embargos y siniestros'); ?>
      <div x-show="open" x-cloak style="display:none" x-transition.opacity.duration.150ms class="px-4 pb-4 border-t border-slate-100 pt-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          <div>
            <?php echo fl_label('Fecha de matriculación'); ?>
            <input type="date" name="fecha_matriculacion"<?php echo $tab(); ?>
                   value="<?php echo s($val('fecha_matriculacion')); ?>" class="<?php echo fl_input_cls($errors, 'fecha_matriculacion'); ?>">
            <?php echo fl_field_error($errors, 'fecha_matriculacion'); ?>
          </div>
          <div>
            <?php echo fl_label('Cilindrada (cc)'); ?>
            <input type="number" name="cilindrada" min="0"<?php echo $tab(); ?>
                   value="<?php echo s($val('cilindrada')); ?>" placeholder="1968" class="<?php echo fl_input_cls($errors, 'cilindrada'); ?>">
            <?php echo fl_field_error($errors, 'cilindrada'); ?>
          </div>
          <div>
            <?php echo fl_label('Etiqueta medioambiental'); ?>
            <?php echo $selectCat('etiqueta_dgt', fl_etiquetas_dgt()); ?>
          </div>
          <div>
            <?php echo fl_label('Uso anterior'); ?>
            <?php echo $selectCat('uso_anterior', fl_usos_anteriores()); ?>
          </div>
          <div>
            <?php echo fl_label('Caducidad de la ITV'); ?>
            <input type="date" name="itv_caducidad"<?php echo $tab(); ?>
                   value="<?php echo s($val('itv_caducidad')); ?>" class="<?php echo fl_input_cls($errors, 'itv_caducidad'); ?>">
            <?php echo fl_field_error($errors, 'itv_caducidad'); ?>
          </div>
          <div>
            <?php echo fl_label('Número de propietarios'); ?>
            <input type="number" name="num_propietarios" min="0"<?php echo $tab(); ?>
                   value="<?php echo s($val('num_propietarios')); ?>" placeholder="1" class="<?php echo fl_input_cls($errors, 'num_propietarios'); ?>">
            <?php echo fl_field_error($errors, 'num_propietarios'); ?>
          </div>
          <div>
            <?php echo fl_label('Importe de las cargas (€)'); ?>
            <input type="text" inputmode="decimal" name="cargas_importe"<?php echo $tab(); ?>
                   value="<?php echo s($dec('cargas_importe')); ?>" placeholder="0,00" class="<?php echo fl_input_cls($errors, 'cargas_importe'); ?>">
            <?php echo fl_field_error($errors, 'cargas_importe'); ?>
          </div>
          <div>
            <?php echo fl_label('Entidad de las cargas'); ?>
            <input type="text" name="cargas_entidad"<?php echo $tab(); ?>
                   value="<?php echo s($val('cargas_entidad')); ?>" placeholder="Financiera, banco…" class="<?php echo fl_input_cls($errors, 'cargas_entidad'); ?>">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2 mt-3">
          <?php echo $checkBool('itv_vigente', 'ITV en vigor'); ?>
          <?php echo $checkBool('impuesto_al_dia', 'Impuesto al día'); ?>
          <?php echo $checkBool('tiene_cargas', 'Tiene cargas'); ?>
          <?php echo $checkBool('embargos', 'Embargos'); ?>
          <?php echo $checkBool('siniestros', 'Siniestros declarados'); ?>
        </div>
        <div class="mt-3">
          <?php echo fl_label('Detalle de los siniestros'); ?>
          <textarea name="siniestros_desc" rows="2"<?php echo $tab(); ?>
                    placeholder="Partes declarados, piezas sustituidas…"
                    class="<?php echo fl_input_cls($errors, 'siniestros_desc'); ?> resize-y"><?php echo s($val('siniestros_desc')); ?></textarea>
        </div>
      </div>
    </div>

    <!-- ── Sección 6 · Equipamiento y llaves ──────────────────────────────── -->
    <div class="fl-section bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" x-data="{ open: false }">
      <?php echo $sectionHead('key-round', 'Equipamiento y llaves', 'Qué se entregó con el vehículo'); ?>
      <div x-show="open" x-cloak style="display:none" x-transition.opacity.duration.150ms class="px-4 pb-4 border-t border-slate-100 pt-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <?php echo fl_label('Llaves'); ?>
            <?php echo $selectCat('num_llaves', fl_num_llaves()); ?>
          </div>
          <div>
            <?php echo fl_label('Rueda de repuesto'); ?>
            <?php echo $selectCat('rueda_repuesto', fl_ruedas_repuesto()); ?>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2 mt-3">
          <?php echo $checkBool('mando_adicional', 'Mando adicional'); ?>
          <?php echo $checkBool('manuales', 'Manuales'); ?>
          <?php echo $checkBool('gato_herramientas', 'Gato y herramientas'); ?>
          <?php echo $checkBool('alfombrillas', 'Alfombrillas'); ?>
          <?php echo $checkBool('chaleco_triangulos', 'Chaleco y triángulos'); ?>
        </div>
        <div class="mt-3">
          <?php echo fl_label('Extras y equipamiento'); ?>
          <textarea name="extras" rows="2"<?php echo $tab(); ?>
                    placeholder="Navegador, techo solar, enganche, llantas…"
                    class="<?php echo fl_input_cls($errors, 'extras'); ?> resize-y"><?php echo s($val('extras')); ?></textarea>
        </div>
      </div>
    </div>

    <!-- ── Sección 7 · Estado físico y mecánico ───────────────────────────── -->
    <div class="fl-section bg-surface rounded-xl border border-slate-200 mb-3 overflow-hidden" x-data="{ open: false }">
      <?php echo $sectionHead('stethoscope', 'Estado físico y mecánico', 'Carrocería, pintura, neumáticos, correa y averías'); ?>
      <div x-show="open" x-cloak style="display:none" x-transition.opacity.duration.150ms class="px-4 pb-4 border-t border-slate-100 pt-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          <div>
            <?php echo fl_label('Estado de la carrocería'); ?>
            <?php echo $selectCat('estado_carroceria', fl_estados_generales()); ?>
          </div>
          <div>
            <?php echo fl_label('Estado de la pintura'); ?>
            <?php echo $selectCat('estado_pintura', fl_estados_pintura()); ?>
          </div>
          <div>
            <?php echo fl_label('Estado de la tapicería'); ?>
            <?php echo $selectCat('estado_tapiceria', fl_estados_generales()); ?>
          </div>
          <div>
            <?php echo fl_label('Estado de los neumáticos'); ?>
            <?php echo $selectCat('estado_neumaticos', fl_estados_neumaticos()); ?>
          </div>
          <div>
            <?php echo fl_label('Km del cambio de correa'); ?>
            <input type="number" name="correa_km" min="0"<?php echo $tab(); ?>
                   value="<?php echo s($val('correa_km')); ?>" placeholder="120000" class="<?php echo fl_input_cls($errors, 'correa_km'); ?>">
            <?php echo fl_field_error($errors, 'correa_km'); ?>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 mt-3">
          <?php echo $checkBool('correa_cambiada', 'Correa de distribución cambiada'); ?>
          <?php echo $checkBool('arranca_ok', 'Arranca y circula'); ?>
          <?php echo $checkBool('testigos', 'Testigos encendidos'); ?>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
          <div>
            <?php echo fl_label('Testigos: detalle'); ?>
            <textarea name="testigos_desc" rows="2"<?php echo $tab(); ?>
                      placeholder="Qué testigo está encendido y desde cuándo…"
                      class="<?php echo fl_input_cls($errors, 'testigos_desc'); ?> resize-y"><?php echo s($val('testigos_desc')); ?></textarea>
          </div>
          <div>
            <?php echo fl_label('Daños visibles'); ?>
            <textarea name="danos_desc" rows="2"<?php echo $tab(); ?>
                      placeholder="Golpes, arañazos, cristales…"
                      class="<?php echo fl_input_cls($errors, 'danos_desc'); ?> resize-y"><?php echo s($val('danos_desc')); ?></textarea>
          </div>
          <div>
            <?php echo fl_label('Averías conocidas'); ?>
            <textarea name="averias" rows="2"<?php echo $tab(); ?>
                      placeholder="Averías declaradas o detectadas en la inspección…"
                      class="<?php echo fl_input_cls($errors, 'averias'); ?> resize-y"><?php echo s($val('averias')); ?></textarea>
          </div>
          <div>
            <?php echo fl_label('Observaciones mecánicas'); ?>
            <textarea name="obs_mecanicas" rows="2"<?php echo $tab(); ?>
                      placeholder="Mantenimientos, revisiones pendientes…"
                      class="<?php echo fl_input_cls($errors, 'obs_mecanicas'); ?> resize-y"><?php echo s($val('obs_mecanicas')); ?></textarea>
          </div>
        </div>
      </div>
    </div>

    <!-- ── Sección 8 · Notas internas ─────────────────────────────────────── -->
    <div class="fl-section bg-surface rounded-xl border border-slate-200 mb-4 overflow-hidden" x-data="{ open: true }">
      <?php echo $sectionHead('sticky-note', 'Notas internas'); ?>
      <div x-show="open" x-transition.opacity.duration.150ms class="px-4 pb-4 border-t border-slate-100 pt-3">
        <textarea name="notas" rows="4"<?php echo $tab(); ?>
                  placeholder="Observaciones internas del vehículo (daños, pendientes de taller, negociación…)"
                  class="<?php echo fl_input_cls($errors, 'notas'); ?> resize-y"><?php echo s($val('notas')); ?></textarea>
      </div>
    </div>

    <!-- Pie: Guardar / Cancelar -->
    <div class="flex items-center justify-end gap-2 pb-4">
      <a href="<?php echo s($cancelUrl); ?>" hx-get="<?php echo s($cancelUrl); ?>" hx-target="#main-content"
         hx-swap="innerHTML" hx-push-url="true"<?php echo $tab(); ?>
         class="px-3.5 py-2 rounded-lg bg-surface border border-slate-300 text-[12.5px] font-semibold text-primary hover:bg-slate-50">Cancelar</a>
      <button type="submit" class="fl-submit inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-slate-900 text-white
                     text-[12.5px] font-semibold hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed"<?php echo $tab(); ?>>
        <i data-lucide="circle-check" class="w-4 h-4"></i> <?php echo $isEdit ? 'Guardar cambios' : 'Guardar vehículo'; ?>
      </button>
    </div>
  </form>

  <?php if (!$isEdit): ?>
  <p class="text-[11px] text-secondary text-center pb-6 flex items-center justify-center gap-1">
    <i data-lucide="image" class="w-3.5 h-3.5"></i> Las fotos y los documentos se añaden en la ficha del vehículo tras guardarlo.
  </p>
  <?php endif; ?>
</div>

<script data-fragment-script="fl-vehiculo-form">
(function () {
  // ── Validación en vivo de matrícula (delegación en document, HTMX-safe) ────
  if (!window.__flMatriculaCheckInit) {
    window.__flMatriculaCheckInit = true;
    var timer = null;

    function setState(inp, state, msg) {
      var ok  = document.getElementById('fl-mat-ok');
      var bad = document.getElementById('fl-mat-bad');
      var out = document.getElementById('fl-mat-msg');
      var GREEN = ['border-emerald-400', 'ring-2', 'ring-emerald-100'];
      var RED   = ['border-red-400', 'ring-2', 'ring-red-100'];
      GREEN.concat(RED).forEach(function (c) { inp.classList.remove(c); });
      if (ok)  ok.classList.add('hidden');
      if (bad) bad.classList.add('hidden');
      if (out) { out.classList.add('hidden'); out.textContent = ''; out.classList.remove('text-emerald-600', 'text-red-600'); }
      var form = inp.closest('form');
      var subs = form ? form.querySelectorAll('.fl-submit') : [];
      if (state === 'libre') {
        GREEN.forEach(function (c) { inp.classList.add(c); });
        if (ok) ok.classList.remove('hidden');
        if (out) { out.textContent = msg || 'Matrícula disponible'; out.classList.add('text-emerald-600'); out.classList.remove('hidden'); }
      } else if (state === 'ocupada') {
        RED.forEach(function (c) { inp.classList.add(c); });
        if (bad) bad.classList.remove('hidden');
        if (out) { out.textContent = msg || 'Ya existe un vehículo con esta matrícula'; out.classList.add('text-red-600'); out.classList.remove('hidden'); }
      }
      subs.forEach(function (b) { b.disabled = (state === 'ocupada'); });
    }

    document.addEventListener('input', function (e) {
      var inp = e.target;
      if (!inp || inp.id !== 'fl-matricula') return;
      // Normalizar a MAYÚSCULAS sin espacios (ni guiones)
      var norm = inp.value.toUpperCase().replace(/[\s\-]+/g, '');
      if (norm !== inp.value) inp.value = norm;
      clearTimeout(timer);
      if (norm === '') { setState(inp, '', ''); return; }
      timer = setTimeout(function () {
        var url = inp.getAttribute('data-check-url') + '&matricula=' + encodeURIComponent(norm);
        fetch(url, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (inp.value !== norm) return; // respuesta obsoleta
            setState(inp, j.libre ? 'libre' : 'ocupada', j.msg || '');
          })
          .catch(function () { setState(inp, '', ''); });
      }, 400);
    });
  }

  // ── Campos required dentro de secciones colapsadas ────────────────────────
  //    Los campos con * llevan required/aria-required (validación nativa del
  //    navegador además de la del servidor). Si el usuario cierra la sección que
  //    contiene el campo vacío, el navegador no puede enfocarlo y el envío se
  //    quedaría bloqueado en silencio: al primer «invalid» reabrimos la sección.
  if (!window.__flRequiredSectionInit) {
    window.__flRequiredSectionInit = true;
    document.addEventListener('invalid', function (e) {
      var el = e.target;
      if (!el || !el.form || !el.form.classList || !el.form.classList.contains('fl-form')) return;
      var sec = el.closest('.fl-section');
      if (!sec) return;
      // Sincrónico, para que el campo ya sea enfocable cuando el navegador lo intente
      var body = sec.querySelector('[x-show]');
      if (body && body.style.display === 'none') body.style.display = '';
      if (window.Alpine && typeof Alpine.$data === 'function') {
        try { var d = Alpine.$data(sec); if (d && d.open === false) d.open = true; } catch (err) {}
      }
    }, true);
  }

  // ── Enter → siguiente campo visible (solo dentro de form.fl-form) ─────────
  //    Textarea conserva Enter (Ctrl/Cmd+Enter envía) · último campo → submit.
  if (!window.__flEnterNextInit) {
    window.__flEnterNextInit = true;
    var MOVABLE = ['text', 'number', 'email', 'tel', 'url', 'password', 'search', 'date', 'time', 'datetime-local'];

    function fields(form) {
      return Array.from(form.querySelectorAll('input, select, textarea, button')).filter(function (el) {
        if (el.disabled || el.readOnly) return false;
        if (el.type === 'hidden') return false;
        if (el.closest('[hidden]')) return false;
        if (el.tabIndex < 0) return false;
        if (el.offsetParent === null && el.type !== 'date') return false;
        return true;
      });
    }

    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var t = e.target;
      if (!t || !t.form || !t.form.classList || !t.form.classList.contains('fl-form')) return;
      var form = t.form;
      var tag = (t.tagName || '').toUpperCase();

      if (tag === 'TEXTAREA') {
        if (e.ctrlKey || e.metaKey) {
          e.preventDefault();
          form.requestSubmit ? form.requestSubmit() : form.submit();
        }
        return; // Enter normal: salto de línea
      }

      var movable = tag === 'INPUT' && MOVABLE.indexOf((t.type || 'text').toLowerCase()) !== -1;
      if (tag !== 'SELECT' && !movable) return;

      e.preventDefault();
      var fs = fields(form);
      var idx = fs.indexOf(t);
      if (idx === -1) return;
      for (var i = idx + 1; i < fs.length; i++) {
        var next = fs[i];
        var nTag = (next.tagName || '').toUpperCase();
        if (nTag === 'BUTTON' || (nTag === 'A')) {
          if (next.type === 'submit' && !next.disabled) { form.requestSubmit ? form.requestSubmit(next) : form.submit(); return; }
          continue;
        }
        next.focus();
        if (nTag === 'INPUT' && typeof next.select === 'function') next.select();
        return;
      }
      form.requestSubmit ? form.requestSubmit() : form.submit();
    }, true);
  }
})();
</script>
