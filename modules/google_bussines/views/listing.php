<?php
/**
 * GOOGLE BUSINESS · Ficha · Detalle (gb_listing, ?id=N) — OLA 1B.
 * Cabecera: nombre + chips estado/verificada, completitud con desglose de
 * faltantes en popover, cuenta y cliente, botón eliminar.
 * Pestañas (&tab=): Datos (formulario NAP completo con validaciones inline y
 * old → listing_save), Horarios (Sección 3: grid semanal 7 días × 2 franjas
 * con «cerrado» y copiar-al-resto → horario_save; horarios especiales por
 * fecha → horario_especial_save/delete; aviso de festivos próximos sin horario
 * especial con «Confirmar horario» → horario_especial_confirmar) e Historial
 * (gb_historial DESC con chip por tipo). Fotos/Posts/Reseñas/SEO son enlaces a
 * sus vistas con esta ficha como activa (no duplican contenido).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
gb_require('ver');

$flash = $module_action_result ?? null;
$pdo   = $GLOBALS['pdo'];

$id = (int)($_GET['id'] ?? 0);
$l  = $id > 0 ? gb_listing($id) : null;

if (!$l) {
    echo '<div data-module-root="google_bussines" class="max-w-lg mx-auto mt-16 bg-surface rounded-xl border border-slate-200 p-10 text-center">'
       . '<span class="w-14 h-14 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center mx-auto mb-3">'
       . '<i data-lucide="map-pin-off" class="w-7 h-7 text-slate-400"></i></span>'
       . '<p class="text-[14px] font-semibold text-primary">Ficha no encontrada</p>'
       . '<p class="text-[12px] text-secondary mt-1 mb-4">La ficha solicitada no existe o fue eliminada.</p>'
       . gb_btn('router.php?view=gb_listings', 'arrow-left', 'Volver a fichas', 'primary')
       . '</div>' . gb_shared_js();
    return;
}

$self   = 'router.php?view=gb_listing&id=' . $id;
$tab    = (string)($_GET['tab'] ?? 'datos');
if (!in_array($tab, ['datos', 'horarios', 'historial'], true)) $tab = 'datos';

$estados   = gb_estados_listing();
$metodos   = gb_metodos_conexion();
$cuenta    = gb_cuenta((int)$l['cuenta_id'], true);
$esManual  = gb_listing_es_manual($id);
$comp      = gb_completitud_calc($l);
$clientes  = gb_clients_options();
$categorias = gb_categorias_negocio();
$atributos = gb_atributos();
$tonos     = gb_tonos_marca();
$dias      = gb_dias_semana();

// old + errores de validación (listing_save / horario_* devuelven flash con errors)
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) && is_array($flash['old']) ? $flash['old'] : [];
$val    = fn(string $k, $d = '') => (string)($old[$k] ?? ($l[$k] ?? $d));

// Horarios actuales (dia => fila)
$st = $pdo->prepare('SELECT * FROM gb_horarios WHERE listing_id = ? ORDER BY dia');
$st->execute([$id]);
$horarios = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $h) $horarios[(int)$h['dia']] = $h;

$st = $pdo->prepare('SELECT * FROM gb_horarios_especiales WHERE listing_id = ? ORDER BY fecha');
$st->execute([$id]);
$especiales = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
$espPorFecha = [];
foreach ($especiales as $e) $espPorFecha[(string)$e['fecha']] = $e;

// Festivos próximos (30 días) sin horario especial → aviso con "Confirmar horario"
$festivosPend = [];
foreach (gb_festivos_proximos(30) as $f) {
    if (!isset($espPorFecha[$f['fecha']])) $festivosPend[] = $f;
}

// Historial
$st = $pdo->prepare('SELECT * FROM gb_historial WHERE listing_id = ? ORDER BY created_at DESC, id DESC LIMIT 200');
$st->execute([$id]);
$historial = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

if (!function_exists('gb_hist_chip')) {
    /** Chip de color por tipo de entrada del historial. */
    function gb_hist_chip(string $tipo): string {
        $cat = [
            'campo'    => ['label' => 'Campo',    'color' => 'slate'],
            'horario'  => ['label' => 'Horario',  'color' => 'sky'],
            'foto'     => ['label' => 'Foto',     'color' => 'violet'],
            'post'     => ['label' => 'Post',     'color' => 'blue'],
            'review'   => ['label' => 'Reseña',   'color' => 'amber'],
            'conexion' => ['label' => 'Conexión', 'color' => 'emerald'],
            'sistema'  => ['label' => 'Sistema',  'color' => 'indigo'],
        ];
        return gb_badge($cat, $tipo);
    }
}

echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();

$catsSecundarias = gb_json_list($old['categorias_secundarias'] ?? $l['categorias_secundarias']);
if (isset($old['categorias_secundarias']) && is_string($old['categorias_secundarias'])) {
    $catsSecundarias = gb_json_list(json_decode($old['categorias_secundarias'], true) ?? []);
}
$atribSel = $old ? (array)($old['atributos'] ?? []) : gb_json_list($l['atributos']);
$verifChecked = $old ? !empty($old['verificado']) : (int)$l['verificado'] === 1;
$catPrincipal = $val('categoria_principal');
$catEsCatalogo = $catPrincipal === '' || in_array($catPrincipal, $categorias, true);

$tabUrl = fn(string $t) => $self . '&tab=' . $t;
$tabs = [
    'datos'     => ['label' => 'Datos',     'icon' => 'clipboard-list', 'url' => $tabUrl('datos')],
    'horarios'  => ['label' => 'Horarios',  'icon' => 'clock',          'url' => $tabUrl('horarios'), 'count' => count($festivosPend) ?: null],
    'fotos'     => ['label' => 'Fotos',     'icon' => 'camera',         'url' => 'router.php?view=gb_fotos&listing_id=' . $id],
    'posts'     => ['label' => 'Posts',     'icon' => 'megaphone',      'url' => 'router.php?view=gb_posts&listing_id=' . $id],
    'reviews'   => ['label' => 'Reseñas',   'icon' => 'message-square', 'url' => 'router.php?view=gb_reviews&listing_id=' . $id],
    'seo'       => ['label' => 'SEO',       'icon' => 'search',         'url' => 'router.php?view=gb_seo&listing_id=' . $id],
    'historial' => ['label' => 'Historial', 'icon' => 'history',        'url' => $tabUrl('historial'), 'count' => count($historial)],
];
foreach ($tabs as $k => $t) if (array_key_exists('count', $t) && $t['count'] === null) unset($tabs[$k]['count']);
?>
<div data-module-root="google_bussines" id="gb-listing-root" data-url="<?= s($self . '&tab=' . $tab) ?>">
  <style>[x-cloak]{display:none !important}</style>
  <?= gb_page_header('map-pin', s((string)$l['nombre']),
        'Ficha de Google Business Profile · creada el ' . s(gb_date_es($l['created_at'] ?? null)),
        '<button type="button" onclick="gbLstDelete(' . $id . ', ' . s(json_encode((string)$l['nombre'], JSON_UNESCAPED_UNICODE)) . ')"
             class="' . s(ui_button_classes('danger', 'sm')) . '">
             <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar</button>',
        'router.php?view=gb_listings', 'Fichas') ?>

  <!-- ── Cabecera: chips + completitud con desglose + cuenta/cliente ─────── -->
  <div class="bg-surface rounded-xl border border-slate-200 p-4 mb-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2">
          <?= gb_badge($estados, (string)$l['estado']) ?>
          <?php if ((int)$l['verificado'] === 1): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?>">
              <i data-lucide="badge-check" class="w-3 h-3"></i>Verificada</span>
          <?php else: ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
              <i data-lucide="badge-x" class="w-3 h-3"></i>Sin verificar</span>
          <?php endif; ?>
          <?php if ($esManual): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>"
                  title="Cuenta en modo manual: los cambios generan tareas pendientes de aplicar en Google">
              <i data-lucide="clipboard-list" class="w-3 h-3"></i>Modo manual → tareas</span>
          <?php endif; ?>
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 mt-3 text-[12px] text-secondary">
          <span class="inline-flex items-center gap-1.5"><i data-lucide="plug-zap" class="w-3.5 h-3.5 text-indigo-500"></i>
            Cuenta: <strong class="text-primary"><?= s((string)($cuenta['nombre'] ?? '—')) ?></strong>
            <?= $cuenta ? gb_type_chip((string)$cuenta['metodo'], $metodos) : '' ?></span>
          <span class="inline-flex items-center gap-1.5"><i data-lucide="user" class="w-3.5 h-3.5 text-indigo-500"></i>
            Cliente: <strong class="text-primary"><?= !empty($l['cliente_id']) ? s(gb_client_name((int)$l['cliente_id'])) : '—' ?></strong></span>
          <span class="inline-flex items-center gap-1.5"><i data-lucide="tags" class="w-3.5 h-3.5 text-indigo-500"></i>
            <?= s((string)($l['categoria_principal'] ?: 'Sin categoría')) ?></span>
        </div>
      </div>
      <!-- Completitud + popover de faltantes -->
      <div x-data="{ open: false }" class="relative shrink-0 w-56">
        <button type="button" @click="open = !open" @click.outside="open = false" :aria-expanded="open.toString()" aria-controls="gb-completitud-popover" class="<?= s(ui_button_classes('ghost', 'sm')) ?> w-full justify-between text-left">
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1 flex items-center justify-between">
            Completitud de la ficha <i data-lucide="chevron-down" class="w-3 h-3"></i></p>
          <?= gb_completitud_bar((int)$comp['pct']) ?>
        </button>
        <div id="gb-completitud-popover" x-show="open" x-cloak x-transition.opacity style="display:none"
             class="absolute z-40 right-0 mt-2 w-64 bg-white rounded-xl border border-slate-200 shadow-xl p-3">
          <?php if (!$comp['faltan']): ?>
            <p class="text-[12px] text-emerald-600 font-medium flex items-center gap-1.5"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>¡Ficha completa al 100%!</p>
          <?php else: ?>
            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-400 mb-1.5">Falta por completar</p>
            <ul class="space-y-1">
              <?php foreach ($comp['faltan'] as $falta): ?>
              <li class="text-[12px] text-slate-600 flex items-center gap-1.5">
                <i data-lucide="circle-dashed" class="w-3 h-3 text-amber-500 shrink-0"></i><?= s($falta) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <?= gb_tabs($tabs, $tab) ?>

  <?php if ($tab === 'datos'): ?>
  <!-- ═══ TAB DATOS · formulario NAP completo ═══════════════════════════════ -->
  <form method="POST" action="<?= s($self . '&tab=datos&action=listing_save') ?>"
        hx-post="<?= s($self . '&tab=datos&action=listing_save') ?>" hx-target="#main-content" hx-swap="innerHTML"
        class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start"
        x-data="{ cats: <?= s(json_encode(array_values($catsSecundarias), JSON_UNESCAPED_UNICODE)) ?>, nuevaCat: '',
                  addCat() { var c = this.nuevaCat.trim(); if (c && this.cats.indexOf(c) === -1) this.cats.push(c); this.nuevaCat = ''; },
                  catSel: <?= s(json_encode($catEsCatalogo ? $catPrincipal : '__otra')) ?> }">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="categorias_secundarias" :value="JSON.stringify(cats)">

    <div class="lg:col-span-2 space-y-4">
      <!-- Identidad y contacto (NAP) -->
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="store" class="w-3.5 h-3.5 text-indigo-500"></i>Identidad y contacto (NAP)</p>
        </div>
        <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2">
            <?= gb_label('Nombre del negocio', true) ?>
            <input type="text" name="nombre" value="<?= s($val('nombre')) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?><?= isset($errors['nombre']) ? ' gb-invalid' : '' ?>">
            <?= gb_field_error($errors, 'nombre') ?>
          </div>
          <div class="md:col-span-2">
            <?= gb_label('Dirección completa') ?>
            <input type="text" name="direccion" value="<?= s($val('direccion')) ?>" placeholder="Calle, número, CP, ciudad, provincia"
                   class="<?= s(ui_field_classes('text', 'sm')) ?><?= isset($errors['direccion']) ? ' gb-invalid' : '' ?>">
            <?= gb_field_error($errors, 'direccion') ?>
          </div>
          <div>
            <?= gb_label('Teléfono') ?>
            <input type="tel" name="telefono" value="<?= s($val('telefono')) ?>" placeholder="Ej. 954 123 456" class="<?= s(ui_field_classes('text', 'sm')) ?><?= isset($errors['telefono']) ? ' gb-invalid' : '' ?>">
            <?= gb_field_error($errors, 'telefono') ?>
          </div>
          <div>
            <?= gb_label('Sitio web') ?>
            <input type="text" name="web" value="<?= s($val('web')) ?>" placeholder="https://…" class="<?= s(ui_field_classes('text', 'sm')) ?><?= isset($errors['web']) ? ' gb-invalid' : '' ?>">
            <?= gb_field_error($errors, 'web') ?>
          </div>
          <div>
            <?= gb_label('Zona de servicio') ?>
            <input type="text" name="zona_servicio" value="<?= s($val('zona_servicio')) ?>" placeholder="Ej. Sevilla y área metropolitana"
                   class="<?= s(ui_field_classes('text', 'sm')) ?><?= isset($errors['zona_servicio']) ? ' gb-invalid' : '' ?>">
          </div>
          <div>
            <?= gb_label('Estado de la ficha') ?>
            <select name="estado" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?><?= isset($errors['estado']) ? ' gb-invalid' : '' ?>">
              <?php foreach ($estados as $k => $e): ?>
              <option value="<?= s($k) ?>" <?= $val('estado') === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <?= gb_field_error($errors, 'estado') ?>
          </div>
          <div class="md:col-span-2">
            <label class="inline-flex items-center gap-2 text-[12.5px] text-primary font-medium cursor-pointer">
              <input type="checkbox" name="verificado" value="1" <?= $verifChecked ? 'checked' : '' ?>
                     class="<?= s(ui_field_classes('choice')) ?>">
              Ficha verificada en Google (propiedad confirmada)</label>
          </div>
        </div>
      </div>

      <!-- Categorías -->
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="tags" class="w-3.5 h-3.5 text-indigo-500"></i>Categorías</p>
        </div>
        <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <?= gb_label('Categoría principal') ?>
            <select name="categoria_principal" data-core-select data-core-select-engine="pines" x-model="catSel" class="<?= s(ui_field_classes('select', 'sm')) ?><?= isset($errors['categoria_principal']) ? ' gb-invalid' : '' ?>">
              <option value="">— Elegir —</option>
              <?php foreach ($categorias as $c): ?>
              <option value="<?= s($c) ?>"><?= s($c) ?></option>
              <?php endforeach; ?>
              <option value="__otra">Otra (texto libre)…</option>
            </select>
            <input type="text" name="categoria_principal_otra" x-show="catSel === '__otra'" x-cloak
                   value="<?= s(!$catEsCatalogo ? $catPrincipal : '') ?>" placeholder="Escribe la categoría…"
                   class="mt-1.5 <?= s(ui_field_classes('text', 'sm')) ?><?= isset($errors['categoria_principal']) ? ' gb-invalid' : '' ?>">
            <?= gb_field_error($errors, 'categoria_principal') ?>
          </div>
          <div>
            <?= gb_label('Categorías secundarias') ?>
            <div class="flex gap-1.5">
              <input type="text" x-model="nuevaCat" @keydown.enter.prevent="addCat()" placeholder="Añadir y pulsar Intro…"
                     class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
              <button type="button" @click="addCat()" aria-label="Añadir categoría secundaria"
                      class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i></button>
            </div>
            <div class="flex flex-wrap gap-1.5 mt-2">
              <template x-for="(c, i) in cats" :key="c">
                <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?> pl-2.5 pr-1">
                  <span x-text="c"></span>
                  <button type="button" @click="cats.splice(i, 1)" :aria-label="'Quitar categoría ' + c" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>">✕</button>
                </span>
              </template>
              <span x-show="!cats.length" class="text-[11px] text-slate-400 italic">Sin categorías secundarias.</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Descripción -->
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden" x-data="{ n: <?= strlen($val('descripcion')) ?> }">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60 flex items-center justify-between">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="align-left" class="w-3.5 h-3.5 text-indigo-500"></i>Descripción del negocio</p>
          <span class="text-[10.5px] font-semibold tabular-nums" :class="n > 750 ? 'text-red-600' : (n >= 150 ? 'text-emerald-600' : 'text-slate-400')">
            <span x-text="n"></span>/750</span>
        </div>
        <div class="p-4">
          <textarea name="descripcion" rows="5" maxlength="900" @input="n = $event.target.value.length"
                    placeholder="Describe el negocio, servicios y qué lo hace especial (Google recomienda 150-750 caracteres)…"
                    class="<?= s(ui_field_classes('textarea', 'sm')) ?><?= isset($errors['descripcion']) ? ' gb-invalid' : '' ?>"><?= s($val('descripcion')) ?></textarea>
          <?= gb_field_error($errors, 'descripcion') ?>
          <p class="text-[10.5px] text-slate-400 mt-1">Con al menos 150 caracteres suma en la completitud de la ficha.</p>
        </div>
      </div>

      <!-- Atributos -->
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="list-checks" class="w-3.5 h-3.5 text-indigo-500"></i>Atributos del negocio <span class="text-[10.5px] font-normal text-slate-400">(3 o más suman completitud)</span></p>
        </div>
        <div class="p-4 flex flex-wrap gap-1.5">
          <?php foreach ($atributos as $k => $a): $on = in_array($k, $atribSel, true); ?>
          <label class="<?= s(ui_selectable_classes('chip')) ?> inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full border text-[11.5px] font-medium transition-colors"
                 x-data="{ selected: <?= $on ? 'true' : 'false' ?> }" data-selected="<?= $on ? 'true' : 'false' ?>" :data-selected="selected.toString()">
            <input type="checkbox" name="atributos[]" value="<?= s($k) ?>" x-model="selected" <?= $on ? 'checked' : '' ?> class="<?= s(ui_field_classes('choice')) ?>">
            <i data-lucide="<?= s($a['icon']) ?>" class="w-3.5 h-3.5"></i><?= s($a['label']) ?>
          </label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Columna lateral: vínculos + IA -->
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="link" class="w-3.5 h-3.5 text-indigo-500"></i>Vínculos</p>
        </div>
        <div class="p-4 space-y-3">
          <div>
            <?= gb_label('Cuenta / conexión', true) ?>
            <select name="cuenta_id" data-core-select data-core-select-engine="pines" class="<?= s(ui_field_classes('select', 'sm')) ?><?= isset($errors['cuenta_id']) ? ' gb-invalid' : '' ?>">
              <?php foreach ($pdo->query('SELECT id, nombre FROM gb_cuentas WHERE deleted_at IS NULL ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $cta): ?>
              <option value="<?= (int)$cta['id'] ?>" <?= (string)$val('cuenta_id') === (string)$cta['id'] ? 'selected' : '' ?>><?= s((string)$cta['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
            <?= gb_field_error($errors, 'cuenta_id') ?>
          </div>
          <div>
            <?= gb_label('Cliente CRM') ?>
            <select name="cliente_id" data-core-select data-core-select-engine="pines" class="<?= s(ui_field_classes('select', 'sm')) ?><?= isset($errors['cliente_id']) ? ' gb-invalid' : '' ?>">
              <option value="">— Sin cliente —</option>
              <?php foreach ($clientes as $cid => $cn): ?>
              <option value="<?= (int)$cid ?>" <?= (string)$val('cliente_id') === (string)$cid ? 'selected' : '' ?>><?= s((string)$cn) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="sparkles" class="w-3.5 h-3.5 text-indigo-500"></i>Voz de marca e IA</p>
        </div>
        <div class="p-4 space-y-3">
          <div>
            <?= gb_label('Tono de marca') ?>
            <select name="tono_marca" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?><?= isset($errors['tono_marca']) ? ' gb-invalid' : '' ?>">
              <?php foreach ($tonos as $k => $t): ?>
              <option value="<?= s($k) ?>" <?= $val('tono_marca') === $k ? 'selected' : '' ?>><?= s($t['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= gb_label('Idioma de respuesta') ?>
            <select name="idioma_respuesta" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?><?= isset($errors['idioma_respuesta']) ? ' gb-invalid' : '' ?>">
              <?php foreach (['es' => 'Español', 'en' => 'Inglés', 'fr' => 'Francés', 'pt' => 'Portugués', 'de' => 'Alemán'] as $k => $lbl): ?>
              <option value="<?= s($k) ?>" <?= $val('idioma_respuesta') === $k ? 'selected' : '' ?>><?= s($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= gb_label('Modo IA para reseñas') ?>
            <select name="modo_ia" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?><?= isset($errors['modo_ia']) ? ' gb-invalid' : '' ?>">
              <option value="aprobar" <?= $val('modo_ia') === 'aprobar' ? 'selected' : '' ?>>Sugerir y aprobar (recomendado)</option>
              <option value="auto" <?= $val('modo_ia') === 'auto' ? 'selected' : '' ?>>Automático solo en reseñas 4-5★</option>
            </select>
            <p class="text-[10.5px] text-slate-400 mt-1">El modo automático solo se aplica a reseñas positivas (4-5★); las demás siempre se aprueban a mano.</p>
          </div>
        </div>
      </div>

      <?php if ($esManual): ?>
      <div class="rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-[11.5px] text-amber-700 leading-relaxed">
        <p class="font-semibold flex items-center gap-1.5 mb-1"><i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i>Cuenta en modo manual</p>
        Al guardar cambios se creará una tarea con el checklist de qué aplicar a mano en Google.
      </div>
      <?php endif; ?>

      <button type="submit"
              class="<?= s(ui_button_classes('primary', 'md')) ?> w-full justify-center">
        <i data-lucide="save" class="w-4 h-4"></i>Guardar datos de la ficha</button>
    </div>
  </form>

  <?php elseif ($tab === 'horarios'): ?>
  <!-- ═══ TAB HORARIOS · Sección 3 completa ═════════════════════════════════ -->

  <?php if ($festivosPend): ?>
  <!-- Aviso de festivos próximos sin horario especial -->
  <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 mb-4">
    <p class="text-[12.5px] font-semibold text-amber-800 flex items-center gap-1.5 mb-2">
      <i data-lucide="calendar-x" class="w-4 h-4"></i>Festivos próximos sin horario confirmado</p>
    <div class="space-y-1.5">
      <?php foreach ($festivosPend as $f): ?>
      <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white/70 border border-amber-100 px-3 py-2">
        <p class="text-[12px] text-amber-800"><strong><?= s($f['nombre']) ?></strong> · <?= s(gb_date_es($f['fecha'])) ?> — Google puede marcar el horario como «sin confirmar».</p>
        <button type="button" onclick="gbFestivoConfirmar(<?= s(json_encode($f['fecha'])) ?>, <?= s(json_encode($f['nombre'], JSON_UNESCAPED_UNICODE)) ?>)"
                data-ds-accent="warning" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="calendar-check" class="w-3.5 h-3.5"></i>Confirmar horario (cerrado)</button>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="text-[10.5px] text-amber-600 mt-2">«Confirmar» crea el horario especial propuesto (cerrado todo el día); puedes editarlo después en la tabla de abajo.</p>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
    <!-- Grid semanal: 7 días × 2 franjas -->
    <form method="POST" action="<?= s($self . '&tab=horarios&action=horario_save') ?>"
          hx-post="<?= s($self . '&tab=horarios&action=horario_save') ?>" hx-target="#main-content" hx-swap="innerHTML"
          class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60 flex items-center justify-between">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="clock" class="w-3.5 h-3.5 text-indigo-500"></i>Horario semanal</p>
        <p class="text-[10.5px] text-slate-400">2 franjas por día · «Copiar» aplica el día al resto</p>
      </div>
      <input type="hidden" name="listing_id" value="<?= $id ?>">
      <div class="divide-y divide-slate-100">
        <?php foreach ($dias as $d => $nombreDia):
            $h = $horarios[$d] ?? null;
            $hv = function (string $campo, string $def = '') use ($old, $d, $h) {
                if (isset($old[$campo]) && is_array($old[$campo])) return (string)($old[$campo][$d] ?? $def);
                return (string)($h[$campo] ?? $def);
            };
            $cerrado = isset($old['cerrado']) && is_array($old['cerrado'])
                ? !empty($old['cerrado'][$d])
                : (int)($h['cerrado'] ?? 0) === 1;
            $errDia = $errors['dia_' . $d] ?? null; ?>
        <div class="px-4 py-2.5 flex flex-wrap items-center gap-2" data-gb-dia="<?= $d ?>">
          <p class="w-20 text-[12.5px] font-semibold text-primary shrink-0"><?= s($nombreDia) ?></p>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5 shrink-0">
            <input type="checkbox" name="cerrado[<?= $d ?>]" value="1" <?= $cerrado ? 'checked' : '' ?> data-gb-cerrado
                   onchange="gbHorToggle(this)" class="<?= s(ui_field_classes('choice')) ?>">Cerrado</label>
          <div class="flex flex-wrap items-center gap-1.5 <?= $cerrado ? 'opacity-40 pointer-events-none' : '' ?>" data-gb-franjas>
            <input type="time" name="apertura1[<?= $d ?>]" value="<?= s($hv('apertura1')) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-[92px]">
            <span class="text-slate-300 text-[11px]">–</span>
            <input type="time" name="cierre1[<?= $d ?>]" value="<?= s($hv('cierre1')) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-[92px]">
            <span class="text-slate-300 text-[11px] px-0.5">y</span>
            <input type="time" name="apertura2[<?= $d ?>]" value="<?= s($hv('apertura2')) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-[92px]" title="Segunda franja (opcional)">
            <span class="text-slate-300 text-[11px]">–</span>
            <input type="time" name="cierre2[<?= $d ?>]" value="<?= s($hv('cierre2')) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-[92px]" title="Segunda franja (opcional)">
          </div>
          <button type="button" onclick="gbHorCopiar(<?= $d ?>)" title="Copiar este día al resto de la semana"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?> ml-auto shrink-0">
            <i data-lucide="copy" class="w-3 h-3"></i>Copiar al resto</button>
          <?php if ($errDia): ?>
          <p class="w-full text-[11px] text-red-600 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i><?= s($errDia) ?></p>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="px-4 py-3 border-t border-slate-100 bg-slate-50/60 flex items-center justify-between gap-2">
        <p class="text-[10.5px] text-secondary"><?= $esManual ? 'Modo manual: al guardar se creará una tarea para aplicarlo en Google.' : 'Los 7 días se guardan de una vez.' ?></p>
        <button type="submit"
                class="<?= s(ui_button_classes('primary', 'md')) ?>">
          <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar horario semanal</button>
      </div>
    </form>

    <!-- Horarios especiales por fecha -->
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
            <i data-lucide="calendar-days" class="w-3.5 h-3.5 text-indigo-500"></i>Horarios especiales
            <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>"><?= count($especiales) ?></span></p>
        </div>
        <div class="overflow-x-auto">
          <table data-ds-component="table" class="w-full text-[12.5px]">
            <thead class="bg-slate-50/60 border-b border-slate-100"><tr>
              <?= gb_th_plain('Fecha') . gb_th_plain('Nombre') . gb_th_plain('Horario') . gb_th_plain('Estado') . gb_th_plain('', 'right') ?>
            </tr></thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (!$especiales): ?>
                <?= gb_empty(5, 'Sin horarios especiales. Añade festivos, puentes o cierres puntuales.', 'calendar-off') ?>
              <?php else: foreach ($especiales as $e): $pasado = (string)$e['fecha'] < date('Y-m-d'); ?>
              <tr class="<?= $pasado ? 'opacity-50' : '' ?>">
                <td class="px-3 py-2 whitespace-nowrap font-medium text-primary"><?= s(gb_date_es((string)$e['fecha'])) ?></td>
                <td class="px-3 py-2"><?= s((string)($e['nombre'] ?: '—')) ?></td>
                <td class="px-3 py-2 whitespace-nowrap">
                  <?php if ((int)$e['cerrado'] === 1): ?>
                    <span class="inline-flex items-center gap-1 text-[11.5px] font-semibold text-red-600"><i data-lucide="door-closed" class="w-3.5 h-3.5"></i>Cerrado</span>
                  <?php else: ?>
                    <span class="text-primary"><?= s((string)$e['apertura']) ?> – <?= s((string)$e['cierre']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="px-3 py-2">
                  <?= (int)$e['confirmado'] === 1
                      ? '<span class="inline-flex items-center gap-1 text-[11px] text-emerald-600"><i data-lucide="check-circle-2" class="w-3 h-3"></i>Confirmado</span>'
                      : '<span class="inline-flex items-center gap-1 text-[11px] text-amber-600"><i data-lucide="clock" class="w-3 h-3"></i>Propuesto</span>' ?>
                </td>
                <td class="px-3 py-2 text-right whitespace-nowrap">
                  <button type="button" onclick="gbEspDelete(<?= (int)$e['id'] ?>, <?= s(json_encode(gb_date_es((string)$e['fecha']) . ($e['nombre'] ? ' · ' . $e['nombre'] : ''), JSON_UNESCAPED_UNICODE)) ?>)" title="Eliminar"
                          aria-label="Eliminar horario especial"
                          class="<?= s(ui_button_classes('danger', 'sm', true)) ?>">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Alta de horario especial -->
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden" x-data="{ cerrado: true }">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="calendar-plus" class="w-3.5 h-3.5 text-indigo-500"></i>Añadir horario especial</p>
        </div>
        <div class="p-4">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <?= gb_label('Fecha (futura)', true) ?>
              <input type="date" id="gb-esp-fecha" min="<?= s(date('Y-m-d')) ?>" value="<?= s($old['fecha'] ?? '') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?><?= isset($errors['fecha']) ? ' gb-invalid' : '' ?>">
              <?= gb_field_error($errors, 'fecha') ?>
            </div>
            <div>
              <?= gb_label('Nombre') ?>
              <input type="text" id="gb-esp-nombre" placeholder="Ej. Feria de Abril" value="<?= s($old['nombre_especial'] ?? '') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?><?= isset($errors['nombre_especial']) ? ' gb-invalid' : '' ?>">
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-3 mt-3">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
              <input type="checkbox" id="gb-esp-cerrado" x-model="cerrado" class="<?= s(ui_field_classes('choice')) ?>">Cerrado todo el día</label>
            <div x-show="!cerrado" x-cloak class="flex items-center gap-1.5">
              <input type="time" id="gb-esp-apertura" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-[92px]">
              <span class="text-slate-300 text-[11px]">–</span>
              <input type="time" id="gb-esp-cierre" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> w-[92px]">
            </div>
            <?= gb_field_error($errors, 'apertura') ?>
            <button type="button" onclick="gbEspSave()"
                    class="<?= s(ui_button_classes('primary', 'sm')) ?> ml-auto">
              <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <?php else: ?>
  <!-- ═══ TAB HISTORIAL ═════════════════════════════════════════════════════ -->
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
        <i data-lucide="history" class="w-3.5 h-3.5 text-indigo-500"></i>Historial de cambios
        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>"><?= count($historial) ?></span></p>
    </div>
    <div class="overflow-x-auto">
      <table data-ds-component="table" class="w-full text-[12.5px]">
        <thead class="bg-slate-50/60 border-b border-slate-100"><tr>
          <?= gb_th_plain('Fecha') . gb_th_plain('Tipo') . gb_th_plain('Campo / concepto') . gb_th_plain('Antes') . gb_th_plain('Después') . gb_th_plain('Usuario') ?>
        </tr></thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (!$historial): ?>
            <?= gb_empty(6, 'Sin cambios registrados todavía.', 'history') ?>
          <?php else: foreach ($historial as $h): ?>
          <tr class="hover:bg-slate-50/60">
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(gb_datetime_es($h['created_at'] ?? null)) ?></td>
            <td class="px-3 py-2"><?= gb_hist_chip((string)$h['tipo']) ?></td>
            <td class="px-3 py-2 font-medium text-primary"><?= s((string)($h['campo'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-secondary max-w-[220px] truncate" title="<?= s((string)($h['valor_anterior'] ?? '')) ?>"><?= s((string)($h['valor_anterior'] !== null && $h['valor_anterior'] !== '' ? $h['valor_anterior'] : '—')) ?></td>
            <td class="px-3 py-2 text-primary max-w-[220px] truncate" title="<?= s((string)($h['valor_nuevo'] ?? '')) ?>"><?= s((string)($h['valor_nuevo'] !== null && $h['valor_nuevo'] !== '' ? $h['valor_nuevo'] : '—')) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <span class="inline-flex items-center gap-1.5"><?= gb_avatar((string)($h['usuario'] ?: 'Usuario'), 'w-5 h-5') ?>
                <span class="text-secondary"><?= s((string)($h['usuario'] ?: '—')) ?></span></span></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<script data-fragment-script="gb-listing">
(function () {
  if (window.__gbListingInit) return;
  window.__gbListingInit = true;

  var LID = function () {
    var root = document.getElementById('gb-listing-root');
    var qs = new URLSearchParams((root && root.getAttribute('data-url') || '').split('?')[1] || '');
    return qs.get('id') || '0';
  };
  var ACTION = function (a) { return 'router.php?view=gb_listing&id=' + LID() + '&action=' + a; };
  var RELOAD = function (tab) {
    if (window.htmx) htmx.ajax('GET', 'router.php?view=gb_listing&id=' + LID() + '&tab=' + (tab || 'horarios'), { target: '#main-content', swap: 'innerHTML' });
  };

  // Eliminar ficha (soft delete)
  window.gbLstDelete = window.gbLstDelete || function (id, label) {
    gbConfirm('Se eliminará la ficha <strong>' + label + '</strong> (baja lógica: su historial se conserva y NO se toca nada en Google).', function () {
      gbPost('router.php?view=gb_listings&action=listing_delete', { id: id }, function (j) {
        if (j && j.ok !== false && window.htmx) htmx.ajax('GET', 'router.php?view=gb_listings', { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Eliminar ficha?', okLabel: 'Sí, eliminar' });
  };

  // Activar/desactivar franjas al marcar «cerrado»
  window.gbHorToggle = function (chk) {
    var fila = chk.closest('[data-gb-dia]');
    var franjas = fila && fila.querySelector('[data-gb-franjas]');
    if (!franjas) return;
    franjas.classList.toggle('opacity-40', chk.checked);
    franjas.classList.toggle('pointer-events-none', chk.checked);
  };

  // Copiar los valores de un día al resto de la semana
  window.gbHorCopiar = function (dia) {
    var src = document.querySelector('[data-gb-dia="' + dia + '"]');
    if (!src) return;
    var cerr = src.querySelector('[data-gb-cerrado]');
    var vals = {};
    ['apertura1', 'cierre1', 'apertura2', 'cierre2'].forEach(function (c) {
      var el = src.querySelector('[name="' + c + '[' + dia + ']"]');
      vals[c] = el ? el.value : '';
    });
    document.querySelectorAll('[data-gb-dia]').forEach(function (fila) {
      var d = fila.getAttribute('data-gb-dia');
      if (d === String(dia)) return;
      var c2 = fila.querySelector('[data-gb-cerrado]');
      if (c2) { c2.checked = !!(cerr && cerr.checked); gbHorToggle(c2); }
      ['apertura1', 'cierre1', 'apertura2', 'cierre2'].forEach(function (c) {
        var el = fila.querySelector('[name="' + c + '[' + d + ']"]');
        if (el) el.value = vals[c];
      });
    });
    gbToast('Horario copiado al resto de días. Recuerda guardar.', 'success');
  };

  // Alta de horario especial
  window.gbEspSave = function () {
    var fecha = (document.getElementById('gb-esp-fecha') || {}).value || '';
    if (!fecha) { gbToast('Indica la fecha del horario especial.', 'error'); return; }
    var data = {
      listing_id: LID(),
      fecha: fecha,
      nombre: (document.getElementById('gb-esp-nombre') || {}).value || '',
      cerrado: (document.getElementById('gb-esp-cerrado') || {}).checked ? 1 : 0,
      apertura: (document.getElementById('gb-esp-apertura') || {}).value || '',
      cierre: (document.getElementById('gb-esp-cierre') || {}).value || ''
    };
    gbPost(ACTION('horario_especial_save'), data, function (j) {
      if (j && j.ok !== false) RELOAD('horarios');
    });
  };

  // Eliminar horario especial
  window.gbEspDelete = function (id, label) {
    gbConfirm('Se eliminará el horario especial <strong>' + label + '</strong>.', function () {
      gbPost(ACTION('horario_especial_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) RELOAD('horarios');
      });
    }, { title: '¿Eliminar horario especial?', okLabel: 'Sí, eliminar' });
  };

  // Confirmar festivo próximo → crea el horario especial propuesto
  window.gbFestivoConfirmar = function (fecha, nombre) {
    gbConfirm('Se confirmará el horario del festivo <strong>' + nombre + '</strong> como <strong>cerrado todo el día</strong>. Podrás editarlo después.', function () {
      gbPost(ACTION('horario_especial_confirmar'), { listing_id: LID(), fecha: fecha, nombre: nombre }, function (j) {
        if (j && j.ok !== false) RELOAD('horarios');
      });
    }, { title: 'Confirmar horario de festivo', okLabel: 'Sí, confirmar', danger: false });
  };
})();
</script>
