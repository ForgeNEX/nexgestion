<?php
/**
 * FLOTA · Configuración (flota_config).
 * Tres tarjetas:
 *   · Estados del ciclo de vida → fl_estados: preview del chip en vivo, nombre
 *     editable inline, selector de color (15 tokens de fl_color_classes), orden,
 *     toggle activo, badge «Sistema», añadir custom y eliminar (con reasignación
 *     a estado destino si tiene vehículos). Acciones estado_save / estado_delete.
 *   · Fuentes de adquisición → fl_fuentes: renombrar/añadir/eliminar
 *     (fuente_save / fuente_delete; al eliminar, los vehículos quedan con
 *     fuente_id NULL conservando origen_texto).
 *   · Datos de empresa (PDF y exportaciones) → fl_empresa_* vía config_save.
 */

require_once __DIR__ . '/../includes/ui.php';
fl_require(['ver', 'gestionar']);

$corePermissionsAvailable = class_exists('\\App\\Modulos\\GestorModulos') && function_exists('auth_get_current_user');
$canManageFlotaConfig = !$corePermissionsAvailable;
if ($corePermissionsAvailable) {
    $permissionManager = $gestor_modulos ?? null;
    $canManageFlotaConfig = is_object($permissionManager)
        && method_exists($permissionManager, 'tienePermiso')
        && $permissionManager->tienePermiso('flota', 'flota_config.gestionar', $current_group_id ?? null);
}

$flash = $module_action_result ?? null;
echo fl_flash_toast($flash) . fl_saved_toast() . fl_shared_js();

$pdo = $GLOBALS['pdo'];

// Estados (incluidos inactivos) ordenados.
$estados = $pdo->query('SELECT * FROM fl_estados ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Vehículos (no borrados) por estado — para avisar antes de eliminar.
$vehPorEstado = [];
foreach ($pdo->query('SELECT estado_id, COUNT(*) n FROM fl_vehiculos WHERE deleted_at IS NULL GROUP BY estado_id')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $vehPorEstado[(int)$r['estado_id']] = (int)$r['n'];
}

// Fuentes + vehículos que las usan actualmente.
$fuentes = $pdo->query('SELECT * FROM fl_fuentes ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$vehPorFuente = [];
foreach ($pdo->query('SELECT fuente_id, COUNT(*) n FROM fl_vehiculos WHERE fuente_id IS NOT NULL AND deleted_at IS NULL GROUP BY fuente_id')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $vehPorFuente[(int)$r['fuente_id']] = (int)$r['n'];
}

// Paleta: los 15 tokens de fl_color_classes con sus clases (para Alpine).
$tokens = ['emerald', 'teal', 'blue', 'sky', 'indigo', 'violet', 'purple', 'fuchsia',
           'lime', 'amber', 'orange', 'yellow', 'red', 'rose', 'slate'];
$colorMap = [];
foreach ($tokens as $t) $colorMap[$t] = fl_color_classes($t);

$empresa = [
    'nombre'    => (string)fl_setting_get('fl_empresa_nombre', ''),
    'direccion' => (string)fl_setting_get('fl_empresa_direccion', ''),
    'logo_url'  => (string)fl_setting_get('fl_empresa_logo_url', ''),
];

$maxOrden = 0;
foreach ($estados as $e) $maxOrden = max($maxOrden, (int)$e['orden']);
?>
<div data-module-root="flota" class="fl-config-root">
  <style>
  [x-cloak]{display:none !important}
  /* Espacio inferior para que el último botón de la página («Guardar datos de
     empresa») no quede debajo del FAB flotante del chat del core (esquina
     inferior derecha, ~56px + margen). */
  [data-module-root="flota"].fl-config-root { padding-bottom:6.5rem; }
  /* Y además el botón se retira del carril vertical del FAB: el hueco inferior
     solo salva el caso de página con scroll, y en pantallas anchas el FAB se
     dibuja justo encima de la esquina derecha del botón (24px de solape medidos). */
  @media (min-width:1024px) {
    [data-module-root="flota"] .fl-cfg-actions { padding-right:3.5rem; }
  }
  /* Filas de «Estados del ciclo de vida»: rejilla de columnas fijas para que
     todas las filas alineen igual (con flex-wrap, un nombre largo ensanchaba el
     input y empujaba el botón Guardar a una segunda línea). */
  [data-module-root="flota"] .fl-cfg-row {
    display:grid;
    /* chip · nombre · color · orden · toggle · marcas · acciones
       (las columnas encogen a la vez en todas las filas, así que la alineación
       se mantiene sea cual sea el ancho de la tarjeta) */
    grid-template-columns:minmax(72px,132px) minmax(60px,1fr) 32px minmax(44px,56px) minmax(66px,80px) minmax(56px,80px) 148px;
    align-items:center;
    gap:8px;
  }
  [data-module-root="flota"] .fl-cfg-row > * { min-width:0; }
  /* El chip de preview nunca desborda su columna: recorta con puntos suspensivos */
  [data-module-root="flota"] .fl-cfg-chip { max-width:100%; overflow:hidden; }
  [data-module-root="flota"] .fl-cfg-chip > span:last-child {
    overflow:hidden; text-overflow:ellipsis; white-space:nowrap;
  }
  [data-module-root="flota"] .fl-cfg-flags {
    display:flex; flex-direction:column; align-items:flex-start; gap:2px;
  }
  /* Pantallas estrechas: volvemos al flujo flexible (la rejilla no cabría) */
  @media (max-width:560px) {
    [data-module-root="flota"] .fl-cfg-row { display:flex; flex-wrap:wrap; }
  }
  /* Paleta de color: por encima de los campos de las filas contiguas y con algo
     más de aire (z-index inline/CSS: el Tailwind compilado del core puede no
     traer z-30). */
  [data-module-root="flota"] .fl-cfg-paleta { position:absolute; z-index:200; }
  </style>
  <script data-fragment-script="fl-config-fns">
  (function () {
    window.flColorMap = <?= json_encode($colorMap, JSON_UNESCAPED_UNICODE) ?>;
    window.flColorTokens = <?= json_encode($tokens) ?>;
    // Recarga de la vista completa. Coalescida: dos recargas seguidas (p. ej.
    // guardar y borrar rápido) abortaban la primera petición htmx a medias y el
    // logger del core escupía los errores afterRequest/sendAbort en consola.
    window.flCfgReload = function () {
      if (!window.htmx) { window.location.reload(); return; }
      if (window.__flCfgReloading) return;
      window.__flCfgReloading = true;
      setTimeout(function () {
        window.__flCfgReloading = false;
        htmx.ajax('GET', 'router.php?view=flota_config', { target: '#main-content', swap: 'innerHTML' });
      }, 60);
    };
    // Valor real de un input asociado a un x-ref, con respaldo del estado Alpine:
    // si el campo se rellena sin disparar `input` (autocompletado, pegado por
    // script, herramientas de automatización), x-model no se entera y el envío
    // salía vacío… en silencio. Aquí manda SIEMPRE lo que hay en el DOM.
    window.flVal = function (cmp, ref, prop) {
      var el = cmp && cmp.$refs ? cmp.$refs[ref] : null;
      if (el && typeof el.value === 'string') {
        // Con input en el DOM manda SIEMPRE el DOM (incluido el caso «lo he
        // borrado»): así un campo vacío se detecta y se avisa, en vez de
        // reenviar el último valor que Alpine tuviera cacheado.
        if (cmp && prop && cmp[prop] !== el.value) cmp[prop] = el.value;
        return el.value.trim();
      }
      return (cmp && prop && cmp[prop] ? String(cmp[prop]) : '').trim();
    };
    // Fila de estado (Alpine): edición inline + selector de color + eliminación
    // con reasignación en dos pasos (el server pide destino si hay vehículos).
    window.flEstadoRow = function (cfg) {
      return {
        id: cfg.id, nombre: cfg.nombre, color: cfg.color, orden: cfg.orden,
        ordenOriginal: cfg.orden,
        activo: !!cfg.activo, esSistema: !!cfg.esSistema, vehiculos: cfg.vehiculos || 0,
        paleta: false, pedirDestino: false, destinoId: '', guardando: false,
        cls: function (k) { return (window.flColorMap[this.color] || window.flColorMap.slate)[k]; },
        guardar: function () {
          var self = this;
          var nombre = flVal(self, 'inpNombre', 'nombre');
          if (nombre === '') { flToast('El nombre del estado no puede estar vacío.', 'error'); return; }
          var orden = self.$refs.inpOrden ? parseInt(self.$refs.inpOrden.value, 10) : self.orden;
          if (isNaN(orden)) orden = self.orden;
          self.orden = orden;
          self.guardando = true;
          flPost('router.php?view=flota_config&action=estado_save',
            { id: self.id, nombre: nombre, color: self.color, orden: orden, activo: self.activo ? 1 : 0 },
            function (j) {
              self.guardando = false;
              if (!j || !j.ok) return;
              // Solo se recarga la vista si cambió el ORDEN (hay que reordenar
              // las filas). Renombrar, recolorear o activar/desactivar ya se ve
              // en vivo: evitamos un swap de #main-content por cada guardado.
              if (orden !== self.ordenOriginal) { flCfgReload(); return; }
              self.nombre = nombre;
            });
        },
        eliminar: function () {
          var self = this;
          flConfirm('Vas a eliminar el estado <strong>' + String(self.nombre).replace(/</g, '&lt;') + '</strong>.'
            + (self.vehiculos ? '<br>Hay ' + self.vehiculos + ' vehículo(s) en este estado: se te pedirá a qué estado moverlos.' : ' Esta acción no se puede deshacer.'),
            function () { self._del(null); }, { okLabel: 'Sí, eliminar' });
        },
        confirmarDestino: function () {
          if (!this.destinoId) { flToast('Elige el estado destino para los vehículos.', 'error'); return; }
          this._del(this.destinoId);
        },
        _del: function (destino) {
          var self = this;
          var data = { id: self.id };
          if (destino) data.destino_id = destino;
          flPost('router.php?view=flota_config&action=estado_delete', data, function (j) {
            if (j && j.ok) { flCfgReload(); return; }
            if (j && j.requiere_destino) { self.pedirDestino = true; self.vehiculos = j.vehiculos || self.vehiculos; }
          });
        }
      };
    };
    // Formulario «nuevo estado».
    window.flEstadoNuevo = function (ordenSugerido) {
      return {
        nombre: '', color: 'slate', paleta: false,
        cls: function (k) { return (window.flColorMap[this.color] || window.flColorMap.slate)[k]; },
        crear: function () {
          var self = this;
          var nombre = flVal(self, 'inpNuevo', 'nombre');
          if (nombre === '') { flToast('Escribe el nombre del nuevo estado.', 'error'); return; }
          flPost('router.php?view=flota_config&action=estado_save',
            { nombre: nombre, color: self.color, orden: ordenSugerido },
            function (j) { if (j && j.ok) flCfgReload(); });
        }
      };
    };
    // Fila de fuente: renombrar / eliminar.
    window.flFuenteRow = function (cfg) {
      return {
        id: cfg.id, nombre: cfg.nombre, original: cfg.nombre, vehiculos: cfg.vehiculos || 0,
        guardar: function () {
          var self = this;
          var nombre = flVal(self, 'inpFuente', 'nombre');
          if (nombre === '') { flToast('El nombre de la fuente no puede estar vacío.', 'error'); return; }
          flPost('router.php?view=flota_config&action=fuente_save', { id: self.id, nombre: nombre },
            function (j) {
              if (!j || !j.ok) return;
              // Renombrar no altera el orden de la tabla: sin recarga completa.
              self.nombre = nombre; self.original = nombre;
            });
        },
        eliminar: function () {
          var self = this;
          flConfirm('Vas a eliminar la fuente <strong>' + String(self.original).replace(/</g, '&lt;') + '</strong>.'
            + (self.vehiculos ? '<br>' + self.vehiculos + ' vehículo(s) la usan: quedarán <strong>sin fuente</strong> (conservando su texto de origen si lo tenían).' : ''),
            function () {
              flPost('router.php?view=flota_config&action=fuente_delete', { id: self.id },
                function (j) { if (j && j.ok) flCfgReload(); });
            }, { okLabel: 'Sí, eliminar' });
        }
      };
    };
    // Alta de fuente (bloque inferior de la tarjeta).
    window.flFuenteNueva = function () {
      return {
        nombre: '',
        crear: function () {
          var self = this;
          var nombre = flVal(self, 'inpNuevaFuente', 'nombre');
          if (nombre === '') { flToast('Escribe el nombre de la fuente.', 'error'); return; }
          flPost('router.php?view=flota_config&action=fuente_save', { nombre: nombre },
            function (j) { if (j && j.ok) flCfgReload(); });
        }
      };
    };
  })();
  </script>

  <?= fl_page_header(
      'settings-2',
      'Configuración de flota',
      'Estados del ciclo de vida, fuentes de adquisición y datos de empresa para PDF y exportaciones',
      fl_guide_button('config'),
      'router.php?view=flota_panel',
      'Volver al inventario'
  ) ?>

  <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 items-start">

    <!-- ═══ Tarjeta 1 · Estados del ciclo de vida ═══ -->
    <div id="fl-guide-estados" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
        <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
          <i data-lucide="git-branch" class="w-4 h-4 text-indigo-500"></i>Estados del ciclo de vida
        </h3>
        <p class="text-[11.5px] text-secondary mt-0.5">Los estados de sistema se pueden renombrar, recolorear y reordenar, pero no eliminar. Los inactivos no aparecen en los selectores.</p>
      </div>

      <div class="divide-y divide-slate-100">
        <?php foreach ($estados as $e): ?>
        <?php if ($canManageFlotaConfig): ?>
        <div class="px-4 py-3"
             x-data="flEstadoRow(<?= s(json_encode([
               'id' => (int)$e['id'],
               'nombre' => (string)$e['nombre'],
               'color' => (string)$e['color'],
               'orden' => (int)$e['orden'],
               'activo' => (int)$e['activo'],
               'esSistema' => (int)$e['es_sistema'],
               'vehiculos' => (int)($vehPorEstado[(int)$e['id']] ?? 0),
             ], JSON_UNESCAPED_UNICODE)) ?>)"
             :class="activo ? '' : 'opacity-50'">
          <div class="fl-cfg-row">
            <!-- Preview del chip en vivo -->
            <span class="fl-cfg-chip inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-medium whitespace-nowrap" :class="cls('badge')">
              <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="cls('dot')"></span><span x-text="nombre || '—'"></span>
            </span>

            <!-- Nombre editable -->
            <input type="text" x-model="nombre" x-ref="inpNombre" @keydown.enter.prevent="guardar()" maxlength="120"
                   class="<?php echo s(ui_field_classes('text', 'sm')); ?> min-w-0">

            <!-- Selector de color -->
            <div class="relative">
              <button type="button" @click="paleta = !paleta" title="Cambiar color" aria-label="Cambiar color del estado"
                      class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?> rounded-full">
                <span class="w-4 h-4 rounded-full" :class="cls('dot')"></span>
              </button>
              <div x-show="paleta" x-cloak @click.outside="paleta = false"
                   class="fl-cfg-paleta fl-pop-solid absolute right-0 z-30 mt-2 p-2.5 bg-white rounded-xl border border-slate-200 shadow-xl grid grid-cols-5 gap-2"
                   style="width:212px;background:#ffffff">
                <?php /* estático: un x-for sobre array constante se duplica al re-inicializar Alpine tras un swap htmx */
                foreach ($tokens as $t): ?>
                <button type="button" @click="color = '<?= $t ?>'; paleta = false" title="<?= $t ?>"
                        aria-label="Seleccionar color <?= s($t) ?>" :aria-pressed="color === '<?= $t ?>'"
                        class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?> rounded-full border-2 transition-transform hover:scale-110 <?= s($colorMap[$t]['dot']) ?>"
                        :class="color === '<?= $t ?>' ? 'border-slate-900' : 'border-transparent'"></button>
                <?php endforeach; ?>
              </div>
            </div>

            <!-- Orden -->
            <input type="number" x-model.number="orden" x-ref="inpOrden" min="0" step="10" title="Orden"
                   class="<?php echo s(ui_field_classes('number', 'sm')); ?> text-center">

            <!-- Toggle activo -->
            <div title="Activo / inactivo">
              <?php
              $coreFormChoice = [
                  'type' => 'checkbox',
                  'value' => '1',
                  'label' => 'Activo',
                  'checked' => (int) $e['activo'] === 1,
                  'attributes' => ['x-model' => 'activo'],
              ];
              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
              unset($coreFormChoice);
              ?>
            </div>

            <!-- Sistema / recuento (celda propia: así el botón Guardar cae en la
                 misma columna en TODAS las filas, tengan o no estas marcas) -->
            <div class="fl-cfg-flags">
              <?php if ((int)$e['es_sistema'] === 1): ?>
                <span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'xs')); ?>" title="Estado de sistema: no se puede eliminar">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i>Sistema
                </span>
              <?php endif; ?>
              <?php if (($vehPorEstado[(int)$e['id']] ?? 0) > 0): ?>
                <span class="text-[10.5px] text-secondary whitespace-nowrap" title="Vehículos en este estado">
                  <?= (int)$vehPorEstado[(int)$e['id']] ?> veh.
                </span>
              <?php endif; ?>
            </div>

            <!-- Acciones (columna de ancho fijo: el botón Guardar arranca en el
                 mismo punto tenga la fila botón de eliminar o no) -->
            <div class="flex items-center gap-1">
              <button type="button" @click="guardar()" :disabled="guardando" title="Guardar cambios de esta fila"
                      class="<?php echo s(ui_button_classes('primary', 'sm')); ?> gap-1">
                <i data-lucide="save" class="w-3 h-3"></i>Guardar
              </button>
              <?php if ((int)$e['es_sistema'] === 0): ?>
              <button type="button" @click="eliminar()" title="Eliminar estado" aria-label="Eliminar estado"
                      class="<?php echo s(ui_button_classes('danger', 'sm', true)); ?>">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
              </button>
              <?php endif; ?>
            </div>
          </div>

          <!-- Reasignación: el server pidió estado destino -->
          <div x-show="pedirDestino" x-cloak class="mt-2.5 flex flex-wrap items-center gap-2 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
            <i data-lucide="triangle-alert" class="w-4 h-4 text-amber-600 shrink-0"></i>
            <p class="text-[11.5px] text-amber-800">
              <span x-text="vehiculos"></span> vehículo(s) usan este estado. Muévelos a:
            </p>
            <select x-model="destinoId" data-core-select data-core-select-search="false" data-core-select-engine="native"
                    class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>">
              <option value="">— Estado destino —</option>
              <?php foreach ($estados as $d): if ((int)$d['id'] === (int)$e['id'] || (int)$d['activo'] !== 1) continue; ?>
                <option value="<?= (int)$d['id'] ?>"><?= s($d['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="button" @click="confirmarDestino()" class="<?php echo s(ui_button_classes('danger', 'sm')); ?>">Reasignar y eliminar</button>
            <button type="button" @click="pedirDestino = false" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cancelar</button>
          </div>
        </div>
        <?php else: ?>
        <div class="px-4 py-3<?php echo (int) $e['activo'] === 1 ? '' : ' opacity-50'; ?>">
          <div class="fl-cfg-row">
            <?php $stateColorClasses = fl_color_classes((string) $e['color']); ?>
            <span class="fl-cfg-chip inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-medium whitespace-nowrap <?php echo s($stateColorClasses['badge']); ?>">
              <span class="w-1.5 h-1.5 rounded-full shrink-0 <?php echo s($stateColorClasses['dot']); ?>"></span>
              <span><?php echo s((string) $e['nombre']); ?></span>
            </span>
            <span class="text-[12px] text-primary"><?php echo s((string) $e['nombre']); ?></span>
            <span class="text-[11px] text-secondary">Color</span>
            <span class="text-[11px] text-secondary">Orden <?php echo (int) $e['orden']; ?></span>
            <span class="<?php echo s(ui_badge_classes((int) $e['activo'] === 1 ? 'success' : 'neutral', 'soft', 'xs')); ?>"><?php echo (int) $e['activo'] === 1 ? 'Activo' : 'Inactivo'; ?></span>
            <div class="fl-cfg-flags">
              <?php if ((int) $e['es_sistema'] === 1): ?><span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'xs')); ?>">Sistema</span><?php endif; ?>
              <?php if (($vehPorEstado[(int) $e['id']] ?? 0) > 0): ?><span class="text-[10.5px] text-secondary whitespace-nowrap"><?php echo (int) $vehPorEstado[(int) $e['id']]; ?> veh.</span><?php endif; ?>
            </div>
            <span></span>
          </div>
        </div>
        <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <!-- Añadir nuevo estado -->
      <?php if ($canManageFlotaConfig): ?>
      <div class="px-4 py-3 border-t border-slate-200 bg-slate-50/60" x-data="flEstadoNuevo(<?= $maxOrden + 10 ?>)">
        <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide mb-2">Añadir estado</p>
        <div class="flex flex-wrap items-center gap-2">
          <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-medium whitespace-nowrap min-w-[90px]" :class="cls('badge')">
            <span class="w-1.5 h-1.5 rounded-full" :class="cls('dot')"></span><span x-text="nombre || 'Nuevo estado'"></span>
          </span>
          <input type="text" x-model="nombre" x-ref="inpNuevo" @keydown.enter.prevent="crear()" maxlength="120" placeholder="Nombre del estado (p. ej. En taller externo)"
                 class="<?php echo s(ui_field_classes('text', 'sm')); ?> flex-1 min-w-[180px]">
          <div class="relative">
            <button type="button" @click="paleta = !paleta" title="Color" aria-label="Cambiar color del nuevo estado"
                    class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?> rounded-full">
              <span class="w-4 h-4 rounded-full" :class="cls('dot')"></span>
            </button>
            <div x-show="paleta" x-cloak @click.outside="paleta = false"
                 class="fl-cfg-paleta fl-pop-solid absolute right-0 bottom-full z-30 mb-2 p-2.5 bg-white rounded-xl border border-slate-200 shadow-xl grid grid-cols-5 gap-2"
                 style="width:212px;background:#ffffff">
              <?php foreach ($tokens as $t): ?>
              <button type="button" @click="color = '<?= $t ?>'; paleta = false" title="<?= $t ?>"
                      aria-label="Seleccionar color <?= s($t) ?>" :aria-pressed="color === '<?= $t ?>'"
                      class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?> rounded-full border-2 transition-transform hover:scale-110 <?= s($colorMap[$t]['dot']) ?>"
                      :class="color === '<?= $t ?>' ? 'border-slate-900' : 'border-transparent'"></button>
              <?php endforeach; ?>
            </div>
          </div>
          <button type="button" @click="crear()"
                  class="<?php echo s(ui_button_classes('primary', 'sm')); ?> gap-1.5">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir
          </button>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-1.5">La clave interna se genera automáticamente a partir del nombre.</p>
      </div>
      <?php else: ?>
      <div class="px-4 py-3 border-t border-slate-200 bg-slate-50/60 text-[12px] text-secondary">Solo los usuarios con permiso de gestión pueden añadir estados.</div>
      <?php endif; ?>
    </div>

    <div class="space-y-4">
      <!-- ═══ Tarjeta 2 · Fuentes de adquisición ═══ -->
      <div id="fl-guide-fuentes" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
          <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
            <i data-lucide="warehouse" class="w-4 h-4 text-indigo-500"></i>Fuentes de adquisición
          </h3>
          <p class="text-[11.5px] text-secondary mt-0.5">Lista viva: al dar de alta un vehículo puedes escribir una fuente nueva y se añade sola. Al eliminar una, los vehículos que la usaban quedan sin fuente (conservan su texto de origen).</p>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px]">
            <thead class="bg-slate-900 border-b border-slate-700">
              <tr>
                <?= fl_th_plain('Fuente') ?>
                <?= fl_th_plain('Veces usada', 'center') ?>
                <?= fl_th_plain('Creada') ?>
                <?= fl_th_plain('', 'right') ?>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (!$fuentes): ?>
                <?= fl_empty(4, 'Aún no hay fuentes de adquisición.', 'warehouse') ?>
              <?php endif; ?>
              <?php foreach ($fuentes as $f): ?>
              <?php if ($canManageFlotaConfig): ?>
              <tr x-data="flFuenteRow(<?= s(json_encode([
                'id' => (int)$f['id'],
                'nombre' => (string)$f['nombre'],
                'vehiculos' => (int)($vehPorFuente[(int)$f['id']] ?? 0),
              ], JSON_UNESCAPED_UNICODE)) ?>)">
                <td class="px-3 py-2">
                  <input type="text" x-model="nombre" x-ref="inpFuente" @keydown.enter.prevent="guardar()" maxlength="190"
                         class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-full">
                </td>
                <td class="px-3 py-2 text-center">
                  <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                    <?= (int)$f['veces_usada'] ?>
                  </span>
                  <?php if (($vehPorFuente[(int)$f['id']] ?? 0) > 0): ?>
                    <span class="block text-[10px] text-secondary mt-0.5"><?= (int)$vehPorFuente[(int)$f['id']] ?> veh. en stock</span>
                  <?php endif; ?>
                </td>
                <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= fl_date_es($f['created_at']) ?></td>
                <td class="px-3 py-2">
                  <div class="flex items-center justify-end gap-1">
                    <button type="button" @click="guardar()" x-show="nombre !== original" x-cloak title="Guardar nuevo nombre"
                            class="<?php echo s(ui_button_classes('primary', 'sm')); ?> gap-1">
                      <i data-lucide="save" class="w-3 h-3"></i>Guardar
                    </button>
                    <button type="button" @click="eliminar()" title="Eliminar fuente"
                            class="<?php echo s(ui_button_classes('danger', 'sm', true)); ?>">
                      <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                    </button>
                  </div>
                </td>
              </tr>
              <?php else: ?>
              <tr>
                <td class="px-3 py-2 text-primary"><?= s($f['nombre']) ?></td>
                <td class="px-3 py-2 text-center"><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= (int)$f['veces_usada'] ?></span>
                  <?php if (($vehPorFuente[(int)$f['id']] ?? 0) > 0): ?><span class="block text-[10px] text-secondary mt-0.5"><?= (int)$vehPorFuente[(int)$f['id']] ?> veh. en stock</span><?php endif; ?>
                </td>
                <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= fl_date_es($f['created_at']) ?></td>
                <td class="px-3 py-2"></td>
              </tr>
              <?php endif; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <!-- Añadir fuente -->
        <?php if ($canManageFlotaConfig): ?>
        <div class="px-4 py-3 border-t border-slate-200 bg-slate-50/60" x-data="flFuenteNueva()">
          <div class="flex items-center gap-2">
            <input type="text" x-model="nombre" x-ref="inpNuevaFuente" maxlength="190" placeholder="Nueva fuente (p. ej. Renting devuelto)"
                   @keydown.enter.prevent="crear()"
                   class="<?php echo s(ui_field_classes('text', 'sm')); ?> flex-1">
            <button type="button" @click="crear()"
                    class="<?php echo s(ui_button_classes('primary', 'sm')); ?> gap-1.5">
              <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir
            </button>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- ═══ Tarjeta 3 · Datos de empresa (PDF y exportaciones) ═══ -->
      <div id="fl-guide-empresa" class="bg-surface rounded-xl border border-slate-200 overflow-hidden"
           x-data='{ nombre: <?= json_encode($empresa['nombre'], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, logo: <?= json_encode($empresa['logo_url'], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?> }'>
        <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
          <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
            <i data-lucide="building-2" class="w-4 h-4 text-indigo-500"></i>Datos de empresa
          </h3>
          <p class="text-[11.5px] text-secondary mt-0.5">Se estampan en la cabecera de los PDF y en las exportaciones del inventario.</p>
        </div>
        <?php if ($canManageFlotaConfig): ?>
        <form class="p-4" @submit.prevent="flPost('router.php?view=flota_config&action=config_save', new FormData($el), null)">
          <div class="grid grid-cols-1 gap-3">
            <div>
              <?= fl_label('Nombre / razón social') ?>
              <input name="fl_empresa_nombre" x-model="nombre" placeholder="Automóviles García S.L."
                     class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-full">
            </div>
            <div>
              <?= fl_label('Dirección') ?>
              <input name="fl_empresa_direccion" value="<?= s($empresa['direccion']) ?>" placeholder="Pol. Ind. La Red, Calle 4 · 41500 Alcalá de Guadaíra (Sevilla)"
                     class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-full">
            </div>
            <div>
              <?= fl_label('Logo (URL)') ?>
              <input name="fl_empresa_logo_url" x-model="logo" placeholder="https://…/logo.png"
                     class="<?php echo s(ui_field_classes('url', 'sm')); ?> w-full">
              <p class="text-[10.5px] text-slate-400 mt-1">Si queda vacío, los documentos usan la inicial del nombre como monograma.</p>
            </div>
          </div>
          <!-- Mini preview del membrete -->
          <div class="mt-3 bg-slate-100 rounded-lg p-3">
            <div class="bg-white rounded shadow-xs px-3 py-2.5 flex items-center gap-2.5">
              <template x-if="logo.trim() !== ''">
                <img :src="logo" alt="logo" class="h-7 max-w-[120px] object-contain" @error="$el.style.display='none'">
              </template>
              <template x-if="logo.trim() === ''">
                <span class="w-7 h-7 rounded-lg bg-indigo-500 text-white font-bold text-[13px] flex items-center justify-center" x-text="(nombre.trim() || 'E').charAt(0).toUpperCase()"></span>
              </template>
              <div>
                <p class="text-[12px] font-bold text-slate-900" x-text="nombre.trim() || 'Tu empresa'"></p>
                <p class="text-[10px] text-slate-400">Así saldrá la cabecera de tus PDF</p>
              </div>
            </div>
          </div>
          <div class="fl-cfg-actions flex justify-end mt-3">
            <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> gap-1.5">
              <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar datos de empresa
            </button>
          </div>
        </form>
        <?php else: ?>
        <dl class="p-4 grid grid-cols-1 gap-3 text-[12.5px]">
          <div><dt class="text-secondary font-medium">Nombre / razón social</dt><dd class="mt-1 text-primary"><?= s($empresa['nombre']) ?: '—' ?></dd></div>
          <div><dt class="text-secondary font-medium">Dirección</dt><dd class="mt-1 text-primary"><?= s($empresa['direccion']) ?: '—' ?></dd></div>
          <div><dt class="text-secondary font-medium">Logo (URL)</dt><dd class="mt-1 text-primary break-all"><?= s($empresa['logo_url']) ?: '—' ?></dd></div>
        </dl>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<script data-fragment-script="fl-guide-steps-config">
window.flGuideSteps = window.flGuideSteps || {};
window.flGuideSteps.config = [
  { sel: null, title: 'Configuración de flota', text: 'Ajustes internos del módulo: los estados por los que pasa un vehículo, las fuentes de adquisición y los datos de empresa que se estampan en PDF y exportaciones.' },
  { sel: '#fl-guide-estados', title: 'Estados del ciclo de vida', text: 'Los estados «de sistema» (los que trae el módulo de fábrica) se pueden renombrar, recolorear y reordenar, pero no eliminar. Los estados personalizados que añadas sí se pueden borrar; si tienen vehículos asignados, tendrás que reasignarlos a otro estado destino. Los estados inactivos dejan de aparecer en los selectores, pero no se borran los vehículos que ya los tenían.' },
  { sel: '#fl-guide-fuentes', title: 'Fuentes de adquisición', text: 'Lista viva de orígenes de compra (subasta, renting devuelto, particular…). Al eliminar una fuente, los vehículos que la usaban se quedan sin fuente asignada, pero conservan su texto de origen libre.' },
  { sel: '#fl-guide-empresa', title: 'Datos de empresa', text: 'Nombre/razón social, dirección y logo que aparecerán en la cabecera de los documentos PDF (contratos, informes) y en las exportaciones del inventario. Sin logo, se usa la inicial del nombre como monograma.' }
];
</script>
<?= fl_guide_engine_js() ?>
