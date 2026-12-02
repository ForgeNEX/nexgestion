<?php
/**
 * GOOGLE BUSINESS · Fotos de la ficha (gb_fotos) — OLA 2B, Sección 5.
 * Galería por categorías (gb_categorias_foto) sobre la ficha activa del
 * switcher global (gb_listing_selector): tabs con contadores, grid de
 * miniaturas (gb_foto_url → foto_ver), lightbox propio Alpine (←/→, ESC),
 * subida múltiple con drag&drop y selector de categoría + programación
 * opcional (multipart a foto_upload), menú por foto (cambiar categoría →
 * foto_categoria, programar → foto_programar, eliminar con gbConfirm →
 * foto_delete) y bloque «Sugerencias de otros módulos» (estado 'sugerida':
 * aceptar con elección de categoría / rechazar → foto_sugerencia).
 *
 * Job del subidor simulado: AL CARGAR la vista, las fotos programadas con
 * fecha vencida pasan a estado 'subida' (+fecha_subida, historial 'foto' y
 * refresco de completitud). Vive AQUÍ (las acciones foto_* no lo hacen).
 *
 * ?partial=galeria re-renderiza solo #gb-fotos-region (recarga tras acciones).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
gb_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'galeria';
$pdo     = $GLOBALS['pdo'];
$cats    = gb_categorias_foto();
$hoy     = date('Y-m-d');
$manana  = date('Y-m-d', strtotime('+1 day'));

// ── Job del subidor simulado: programadas vencidas → 'subida' ────────────────
// Global (todas las fichas): en producción lo haría el publicador/cron.
$stVenc = $pdo->prepare("SELECT id, listing_id, filename, fecha_programada FROM gb_fotos WHERE estado = 'programada' AND fecha_programada <= ?");
$stVenc->execute([$hoy]);
$vencidas = $stVenc->fetchAll(PDO::FETCH_ASSOC) ?: [];
if ($vencidas) {
    $ahora = date('Y-m-d H:i:s');
    $up = $pdo->prepare("UPDATE gb_fotos SET estado = 'subida', fecha_subida = ? WHERE id = ?");
    $listingsTocados = [];
    foreach ($vencidas as $v) {
        $up->execute([$ahora, (int)$v['id']]);
        gb_historial_log((int)$v['listing_id'], 'foto', 'Programación',
            'programada · ' . gb_date_es($v['fecha_programada']),
            'Foto «' . (string)($v['filename'] ?: '#' . $v['id']) . '» subida automáticamente (programación vencida)');
        $listingsTocados[(int)$v['listing_id']] = true;
    }
    foreach (array_keys($listingsTocados) as $lt) gb_completitud_refresh($lt);
}

// ── Ficha activa (switcher global, regla dura §14) ───────────────────────────
$listing   = gb_listing_activo();
$listingId = $listing ? (int)$listing['id'] : 0;

// ── Datos de la galería ──────────────────────────────────────────────────────
$fotos = []; $porCat = []; $sugeridas = []; $nProgramadas = 0;
if ($listingId) {
    $st = $pdo->prepare("SELECT * FROM gb_fotos WHERE listing_id = ? AND estado IN ('subida','programada')
                         ORDER BY categoria, estado, COALESCE(fecha_subida, fecha_programada, created_at) DESC, id DESC");
    $st->execute([$listingId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $f) {
        $porCat[(string)$f['categoria']][] = $f;
        if ($f['estado'] === 'programada') $nProgramadas++;
    }
    // Orden estable por catálogo para el índice del lightbox
    foreach (array_keys($cats) as $ck) {
        foreach ($porCat[$ck] ?? [] as $f) $fotos[] = $f;
    }
    $st = $pdo->prepare("SELECT * FROM gb_fotos WHERE listing_id = ? AND estado = 'sugerida' ORDER BY created_at DESC, id DESC");
    $st->execute([$listingId]);
    $sugeridas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
$nTotal    = count($fotos);
$catsConFoto = count(array_filter(array_keys($cats), fn($k) => !empty($porCat[$k])));

// Payload del lightbox (mismo orden que el grid) — índice global por foto
$lbFotos = []; $lbIndex = [];
foreach ($fotos as $i => $f) {
    $lbIndex[(int)$f['id']] = $i;
    $lbFotos[] = [
        'id'     => (int)$f['id'],
        'url'    => gb_foto_url((int)$f['id']),
        'nombre' => (string)($f['filename'] ?: 'foto_' . $f['id']),
        'cat'    => (string)$f['categoria'],
        'catLabel' => (string)($cats[(string)$f['categoria']]['label'] ?? $f['categoria']),
        'estado' => (string)$f['estado'],
        'fecha'  => $f['estado'] === 'programada'
                    ? 'Programada para el ' . gb_date_es($f['fecha_programada'])
                    : 'Subida el ' . gb_date_es($f['fecha_subida'] ?: $f['created_at']),
    ];
}

$urlBase   = 'router.php?view=gb_fotos&listing_id=' . $listingId;
$regionUrl = $urlBase . '&partial=galeria';
$fotoMenuCategorias = array_map(
    static fn(string $key, array $categoria): array => ['id' => $key, 'label' => (string)$categoria['label']],
    array_keys($cats),
    array_values($cats)
);

// ── Región (KPIs + tabs + grids + sugerencias) ───────────────────────────────
ob_start(); ?>
<div id="gb-fotos-region" data-url="<?= s($regionUrl) ?>"
     x-data="gbFotosGaleria(<?= s(json_encode($lbFotos, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>)"
     @gb-fotos-open-lightbox.window="abrir($event.detail.index)">

  <?= gb_kpis([
      ['label' => 'Fotos en la galería',   'value' => gb_num($nTotal),          'color' => 'indigo',  'icon' => 'images',        'sub' => 'de la ficha activa'],
      ['label' => 'Categorías cubiertas',  'value' => $catsConFoto . ' / ' . count($cats), 'color' => $catsConFoto >= 4 ? 'emerald' : 'amber', 'icon' => 'layout-grid'],
      ['label' => 'Programadas',           'value' => gb_num($nProgramadas),    'color' => 'sky',     'icon' => 'calendar-clock','sub' => 'pendientes de publicar'],
      ['label' => 'Sugerencias pendientes','value' => gb_num(count($sugeridas)),'color' => count($sugeridas) ? 'orange' : 'slate', 'icon' => 'inbox', 'sub' => 'de otros módulos'],
  ]) ?>

  <!-- Tabs por categoría (filtro Alpine, sin recarga) -->
  <div class="flex flex-wrap items-center gap-1.5 mb-4" aria-label="Filtrar fotos por categoría">
    <button type="button" @click="cat = 'todas'" :aria-pressed="cat === 'todas'"
            class="<?= s(ui_selectable_classes('chip')) ?>" <?= ui_selected_attribute(true, 'pressed') ?>>
      <i data-lucide="images" class="w-3.5 h-3.5"></i>Todas
      <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>"><?= $nTotal ?></span>
    </button>
    <?php foreach ($cats as $ck => $cm): $nCat = count($porCat[$ck] ?? []); ?>
    <button type="button" @click="cat = '<?= s($ck) ?>'" :aria-pressed="cat === '<?= s($ck) ?>'"
            class="<?= s(ui_selectable_classes('chip')) ?>" <?= ui_selected_attribute(false, 'pressed') ?>>
      <i data-lucide="<?= s($cm['icon']) ?>" class="w-3.5 h-3.5"></i><?= s($cm['label']) ?>
      <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>"><?= $nCat ?></span>
    </button>
    <?php endforeach; ?>
  </div>

  <?php if ($nTotal === 0): ?>
  <div class="bg-surface rounded-xl border border-dashed border-slate-300 p-10 text-center mb-4">
    <i data-lucide="camera-off" class="w-7 h-7 mx-auto mb-2 text-slate-300"></i>
    <p class="text-[13px] font-semibold text-primary">Esta ficha aún no tiene fotos</p>
    <p class="text-[12px] text-secondary mt-1">Arrastra imágenes a la zona de subida de arriba para empezar a llenar la galería.</p>
  </div>
  <?php endif; ?>

  <!-- Secciones por categoría -->
  <?php foreach ($cats as $ck => $cm): $lista = $porCat[$ck] ?? []; $mc = gb_color_classes($cm['color']); ?>
  <section x-show="cat === '<?= s($ck) ?>' || (cat === 'todas' && <?= $lista ? 'true' : 'false' ?>)" x-cloak
           class="mb-5">
    <div class="flex items-center gap-2 mb-2">
      <span class="w-6 h-6 rounded-md border flex items-center justify-center <?= s($mc['badge']) ?>">
        <i data-lucide="<?= s($cm['icon']) ?>" class="w-3.5 h-3.5"></i></span>
      <h2 class="text-[13px] font-bold text-primary"><?= s($cm['label']) ?></h2>
      <span class="text-[11px] text-secondary"><?= count($lista) ?> foto<?= count($lista) === 1 ? '' : 's' ?></span>
    </div>
    <?php if (!$lista): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 px-4 py-6 text-center">
      <p class="text-[12px] text-secondary">Sin fotos en <?= s(function_exists('mb_strtolower') ? mb_strtolower($cm['label']) : strtolower($cm['label'])) ?>. Elige esta categoría en la zona de subida.</p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-3">
      <?php foreach ($lista as $f):
          $fid  = (int)$f['id'];
          $idx  = $lbIndex[$fid];
          $fotoNombre = (string)($f['filename'] ?: 'foto_' . $fid);
          $prog = $f['estado'] === 'programada'; ?>
      <div class="group relative rounded-xl border <?= $prog ? 'border-sky-300' : 'border-slate-200' ?> bg-surface overflow-hidden">
        <button type="button" @click="abrir(<?= $idx ?>)" class="block w-full aspect-square bg-slate-100" title="Ver a tamaño completo">
          <img src="<?= s(gb_foto_url($fid)) ?>" alt="<?= s((string)($f['filename'] ?: 'Foto ' . $fid)) ?>"
               loading="lazy" class="w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-200">
        </button>
        <?php if ($prog): ?>
        <span data-ds-component="badge" data-ds-accent="info" data-ds-accent-role="badge" class="absolute top-1.5 left-1.5 <?= s(ui_badge_classes('info', 'soft', 'xs')) ?>">
          <i data-lucide="calendar-clock" class="w-3 h-3"></i><?= s(gb_date_es($f['fecha_programada'])) ?></span>
        <?php endif; ?>
        <!-- Menú por foto -->
        <div class="absolute top-1.5 right-1.5">
          <button type="button" onclick="gbFotosOpenMenu(this)" data-foto-id="<?= $fid ?>" data-foto-index="<?= $idx ?>"
                  data-foto-category="<?= s($ck) ?>" data-foto-date="<?= s((string)($f['fecha_programada'] ?? '')) ?>"
                  data-foto-name="<?= s($fotoNombre) ?>" aria-label="Acciones para <?= s($fotoNombre) ?>" title="Acciones"
                  class="<?= s(ui_button_classes('ghost', 'sm', true)) ?> opacity-0 group-hover:opacity-100">
            <i data-lucide="more-vertical" class="w-3.5 h-3.5"></i>
          </button>
        </div>
        <div class="px-2 py-1.5 border-t border-slate-100">
          <p class="text-[10.5px] text-secondary truncate" title="<?= s((string)($f['filename'] ?: '')) ?>"><?= s((string)($f['filename'] ?: 'foto_' . $fid)) ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>

  <!-- ── Sugerencias de otros módulos ────────────────────────────────────── -->
  <section class="mt-6">
    <div class="flex items-center gap-2 mb-2">
      <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?> w-6 h-6 flex justify-center">
        <i data-lucide="inbox" class="w-3.5 h-3.5 text-orange-600"></i></span>
      <h2 class="text-[13px] font-bold text-primary">Sugerencias de otros módulos</h2>
      <span class="text-[11px] text-secondary"><?= count($sugeridas) ?> pendiente<?= count($sugeridas) === 1 ? '' : 's' ?></span>
    </div>
    <?php if (!$sugeridas): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 px-4 py-5 text-center">
      <p class="text-[12px] text-secondary">No hay fotos sugeridas pendientes de revisión. Cuando otro módulo del CRM proponga imágenes para esta ficha aparecerán aquí.</p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
      <?php foreach ($sugeridas as $sf):
          $sid = (int)$sf['id'];
          $sNombre = (string)($sf['filename'] ?: 'foto_' . $sid); ?>
      <div class="bg-surface rounded-xl border border-orange-200 overflow-hidden flex" x-data="{ catSel: '<?= s((string)$sf['categoria']) ?>' }">
        <img src="<?= s(gb_foto_url($sid)) ?>" alt="<?= s((string)($sf['filename'] ?: 'Sugerencia')) ?>"
             loading="lazy" class="w-28 h-28 object-cover shrink-0 bg-slate-100">
        <div class="flex-1 min-w-0 p-2.5 flex flex-col">
          <p class="text-[12px] font-semibold text-primary truncate" title="<?= s((string)($sf['filename'] ?: '')) ?>"><?= s((string)($sf['filename'] ?: 'foto_' . $sid)) ?></p>
          <p class="text-[10.5px] text-secondary mt-0.5">
            Propuesta por <span class="font-semibold text-orange-700"><?= s((string)($sf['sugerida_por'] ?: 'otro módulo')) ?></span>
            · <?= s(gb_date_es($sf['created_at'])) ?></p>
          <div class="mt-auto flex items-center gap-1.5 pt-2">
            <label class="sr-only" for="gb-foto-suggestion-category-<?= $sid ?>">Categoría para aceptar <?= s($sNombre) ?></label>
            <select id="gb-foto-suggestion-category-<?= $sid ?>" x-model="catSel" data-core-select data-core-select-engine="native" class="flex-1 min-w-0 <?= s(ui_field_classes('select', 'sm', 'auto')) ?>" title="Categoría al aceptar">
              <?php foreach ($cats as $ck3 => $cm3): ?>
              <option value="<?= s($ck3) ?>" <?= (string)$sf['categoria'] === $ck3 ? 'selected' : '' ?>><?= s($cm3['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="button" @click="gbFotoSugerencia(<?= $sid ?>, 'aceptar', catSel)"
                    class="<?= s(ui_button_classes('primary', 'sm')) ?>">
              <i data-lucide="check" class="w-3 h-3"></i>Aceptar</button>
            <button type="button" onclick="gbFotoSugerenciaRechazar(<?= $sid ?>, <?= s(json_encode($sNombre, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>)"
                    class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
              <i data-lucide="x" class="w-3 h-3"></i>Rechazar</button>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>

  <!-- ── Lightbox propio (Alpine): ←/→ navegación, ESC cierra ────────────── -->
  <div x-show="lb" x-cloak x-transition.opacity
       class="fixed inset-0 z-[350] bg-slate-950/90 flex items-center justify-center"
       @keydown.escape.window="lb = false"
       @keydown.arrow-left.window="if (lb) lbPrev()"
       @keydown.arrow-right.window="if (lb) lbNext()"
       @click.self="lb = false">
    <button type="button" @click="lb = false" title="Cerrar (ESC)"
            class="absolute top-4 right-4 w-9 h-9 rounded-full bg-white/10 text-white hover:bg-white/20 flex items-center justify-center text-lg">✕</button>
    <button type="button" @click="lbPrev()" title="Anterior (←)" x-show="fotos.length > 1"
            class="absolute left-3 md:left-6 w-10 h-10 rounded-full bg-white/10 text-white hover:bg-white/20 flex items-center justify-center">
      <i data-lucide="chevron-left" class="w-5 h-5"></i></button>
    <button type="button" @click="lbNext()" title="Siguiente (→)" x-show="fotos.length > 1"
            class="absolute right-3 md:right-6 w-10 h-10 rounded-full bg-white/10 text-white hover:bg-white/20 flex items-center justify-center">
      <i data-lucide="chevron-right" class="w-5 h-5"></i></button>
    <figure class="max-w-[92vw] max-h-[90vh] flex flex-col items-center" @click.stop>
      <template x-if="fotos[i]">
        <img :src="fotos[i].url" :alt="fotos[i].nombre" class="max-w-[92vw] max-h-[78vh] object-contain rounded-lg shadow-2xl bg-slate-900">
      </template>
      <figcaption class="mt-3 text-center" x-show="fotos[i]">
        <p class="text-[13px] font-semibold text-white" x-text="fotos[i] ? fotos[i].nombre : ''"></p>
        <p class="text-[11px] text-white/60 mt-0.5">
          <span x-text="fotos[i] ? fotos[i].catLabel : ''"></span> ·
          <span x-text="fotos[i] ? fotos[i].fecha : ''"></span> ·
          <span x-text="(i + 1) + ' de ' + fotos.length"></span></p>
      </figcaption>
    </figure>
  </div>

</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo gb_flash_toast($flash) . gb_saved_toast();
?>
<div data-module-root="google_bussines">
  <style>[x-cloak]{display:none !important}</style>
  <?= gb_page_header('camera', 'Fotos',
      'Galería de la ficha por categorías: subida múltiple, programación, sugerencias de otros módulos y publicación en Google',
      gb_listing_selector('gb_fotos')) ?>

  <?php if (!$listing): ?>
  <div class="bg-surface rounded-xl border border-dashed border-slate-300 p-12 text-center">
    <i data-lucide="map-pin-off" class="w-8 h-8 mx-auto mb-3 text-slate-300"></i>
    <p class="text-[14px] font-bold text-primary">No hay ninguna ficha creada todavía</p>
    <p class="text-[12.5px] text-secondary mt-1 mb-4">Crea tu primera ficha de Google Business Profile para empezar a gestionar sus fotos.</p>
    <?= gb_btn('router.php?view=gb_listings', 'plus', 'Ir a Fichas', 'primary') ?>
  </div>
  <?php else: ?>

  <!-- ── Subida múltiple delegada a CoreFilePond ─────────────────────────── -->
  <section class="mb-4 rounded-xl border border-slate-200 bg-surface p-4"
           x-data="gbFotosUpload(<?= $listingId ?>)"
           @core:filepond:updatefiles.window="syncFiles($event.detail)">
    <form x-ref="form" class="space-y-3" autocomplete="off" @submit.prevent="subir()">
      <input type="hidden" name="listing_id" value="<?= $listingId ?>">
      <div class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_auto] gap-3 items-end">
        <div class="min-w-0">
          <label for="gb-fotos-upload-input" class="<?= s(ui_field_label_classes('sm')) ?>">Fotos</label>
          <input id="gb-fotos-upload-input" type="file" name="fotos[]" accept=".jpg,.jpeg,.png,.webp,.gif,.svg" multiple
                 data-core-filepond data-core-filepond-multiple="true"
                 data-core-filepond-store-as-file="true"
                 data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.webp,.gif,.svg"
                 data-core-filepond-max-file-size="10MB"
                 data-core-filepond-allow-image-preview="false"
                 data-core-filepond-label-idle="Arrastra fotos aquí o explora tu equipo"
                 aria-describedby="gb-fotos-upload-help" x-ref="fileInput" @change="syncNativeFiles($event.target)">
          <p id="gb-fotos-upload-help" class="<?= s(ui_field_help_classes('sm')) ?>">JPG, PNG, WebP, GIF o SVG · máximo 10 MB por foto.</p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
          <div>
            <label for="gb-fotos-upload-category" class="<?= s(ui_field_label_classes('sm')) ?>">Categoría</label>
            <select id="gb-fotos-upload-category" name="categoria" x-model="categoria" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
              <?php foreach ($cats as $ck => $cm): ?>
              <option value="<?= s($ck) ?>" <?= $ck === 'interior' ? 'selected' : '' ?>><?= s($cm['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="gb-fotos-upload-date" class="<?= s(ui_field_label_classes('sm')) ?>">Programar (opcional)</label>
            <input id="gb-fotos-upload-date" type="date" name="fecha_programada" x-model="fechaProg" min="<?= s($manana) ?>" title="Déjalo vacío para subirlas ahora"
                   class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
          </div>
          <button type="submit" :disabled="files.length === 0 || subiendo"
                  class="<?= s(ui_button_classes('primary', 'sm')) ?> disabled:opacity-40 disabled:cursor-not-allowed">
            <i data-lucide="upload" class="w-3.5 h-3.5"></i>
            <span x-text="subiendo ? 'Subiendo…' : (files.length ? 'Subir ' + files.length + (files.length === 1 ? ' foto' : ' fotos') : 'Subir fotos')"></span>
          </button>
        </div>
      </div>
      <div x-show="files.length" x-cloak class="flex flex-wrap gap-1.5">
        <template x-for="fileItem in files" :key="fileItem.id">
          <span class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?> pl-2.5 pr-1">
            <span x-text="fileItem.file.name" class="max-w-[180px] truncate"></span>
            <span class="text-secondary" x-text="'(' + (fileItem.file.size / 1024 / 1024).toFixed(1) + ' MB)'"></span>
            <button type="button" @click="quitar(fileItem.id)" :aria-label="'Quitar ' + fileItem.file.name"
                    class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>">&times;</button>
          </span>
        </template>
      </div>
    </form>
  </section>

  <?= $regionHtml ?>
  <script id="gb-fotos-menu-categories" type="application/json"><?= json_encode($fotoMenuCategorias, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <div id="gb-foto-programar-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"
       hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="gb-foto-programar-title" tabindex="-1"
               data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header">
          <div>
            <h3 id="gb-foto-programar-title" class="core-pines-modal__title">Programar subida de la foto</h3>
            <p class="mt-1 text-sm text-secondary">La foto quedará oculta de Google hasta la fecha elegida; el subidor (simulado) la publicará automáticamente ese día.</p>
          </div>
          <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">&times;</button>
        </header>
        <div class="core-pines-modal__body">
          <input id="gb-foto-programar-id" type="hidden" value="0">
          <label for="gb-foto-programar-fecha" class="<?= s(ui_field_label_classes()) ?>">Fecha de publicación</label>
          <input id="gb-foto-programar-fecha" type="date" min="<?= s($manana) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>">
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="button" onclick="gbFotoProgramarGuardar()" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">
            <i data-lucide="calendar-check" class="w-3.5 h-3.5"></i>Programar</button>
        </footer>
      </section>
    </div>
  </div>
  <?php endif; ?>
</div>

<?= gb_shared_js() ?>
<script data-fragment-script="gb-fotos">
// Factorías Alpine (SIEMPRE redefinibles: se evalúan en cada carga/swap)
window.gbFotosGaleria = function (fotos) {
  return {
    cat: 'todas',
    fotos: fotos || [],
    // Lightbox
    lb: false, i: 0,
    abrir(idx) { if (!this.fotos.length) return; this.i = Math.max(0, Math.min(idx, this.fotos.length - 1)); this.lb = true; },
    lbPrev() { this.i = (this.i - 1 + this.fotos.length) % this.fotos.length; },
    lbNext() { this.i = (this.i + 1) % this.fotos.length; }
  };
};

window.gbFotosUpload = function (listingId) {
  return {
    listingId: listingId, files: [], categoria: 'interior', fechaProg: '', subiendo: false,
    syncFiles(detail) {
      if (!detail || detail.input !== this.$refs.fileInput) return;
      this.files = (detail.files || []).map(function (item) {
        return { id: item.id, file: item.file };
      });
    },
    syncNativeFiles(input) {
      if (!input || input.dataset.coreFilepondMounted === '1') return;
      this.files = Array.from(input.files || []).map(function (file, index) {
        return { id: 'native-' + index, file: file };
      });
    },
    quitar(id) {
      var input = this.$refs.fileInput;
      var pond = input && input._coreFilePondInstance;
      if (pond && typeof pond.removeFile === 'function') pond.removeFile(id);
      else if (input) { input.value = ''; this.files = []; }
    },
    subir() {
      if (!this.files.length || this.subiendo) return;
      var form = this.$refs.form;
      if (!form) return;
      var data = new FormData(form);
      var self = this;
      this.subiendo = true;
      gbPost('router.php?view=gb_fotos&action=foto_upload', data, function (j) {
        self.subiendo = false;
        if (j && j.ok !== false) {
          var input = self.$refs.fileInput;
          var pond = input && input._coreFilePondInstance;
          if (pond && typeof pond.removeFiles === 'function') pond.removeFiles();
          else if (input) input.value = '';
          self.files = [];
          self.fechaProg = '';
          gbReload('#gb-fotos-region');
        }
      });
    }
  };
};

(function () {
  var moduleRoot = document.querySelector('[data-module-root="google_bussines"]');
  if (moduleRoot && window.CoreDatepicker && typeof window.CoreDatepicker.mount === 'function') {
    window.CoreDatepicker.mount(moduleRoot);
  }
  if (moduleRoot && window.CorePines && typeof window.CorePines.mountModals === 'function') {
    window.CorePines.mountModals(moduleRoot);
  }
  if (moduleRoot && window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
    window.CoreSelect.mount(moduleRoot);
  }
  if (moduleRoot && window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
    window.CoreFilePond.mount(moduleRoot);
  }
  if (window.__gbFotosInit) return;
  window.__gbFotosInit = true;

  var ACTION = function (a) { return 'router.php?view=gb_fotos&action=' + a; };
  var menuCategories = [];
  var categoriesNode = document.getElementById('gb-fotos-menu-categories');
  if (categoriesNode) {
    try { menuCategories = JSON.parse(categoriesNode.textContent || '[]'); } catch (_err) {}
  }

  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function (char) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char];
    });
  }

  window.gbFotosOpenMenu = function (anchor) {
    if (!anchor || !window.CorePines || typeof window.CorePines.openDropdownMenu !== 'function') return;
    var id = Number(anchor.dataset.fotoId || 0);
    var index = Number(anchor.dataset.fotoIndex || 0);
    var currentCategory = anchor.dataset.fotoCategory || '';
    var date = anchor.dataset.fotoDate || '';
    var name = anchor.dataset.fotoName || '';
    var items = [{
      label: 'Ver grande',
      onClick: function () {
        window.dispatchEvent(new CustomEvent('gb-fotos-open-lightbox', { detail: { index: index } }));
      }
    }, { separator: true }];
    menuCategories.filter(function (category) { return category.id !== currentCategory; }).forEach(function (category) {
      items.push({
        label: 'Mover a ' + category.label,
        onClick: function () { window.gbFotoCategoria(id, category.id); }
      });
    });
    items.push({ separator: true }, {
      label: date ? 'Reprogramar subida' : 'Programar subida',
      onClick: function () { window.gbFotoProgramarAbrir(id, date); }
    }, { separator: true }, {
      label: 'Eliminar',
      danger: true,
      onClick: function () { window.gbFotoDelete(id, name); }
    });
    window.CorePines.openDropdownMenu({ anchor: anchor, items: items, placement: "bottom-end" });
  };

  window.gbFotoProgramarAbrir = function (id, fecha) {
    var idField = document.getElementById('gb-foto-programar-id');
    var dateField = document.getElementById('gb-foto-programar-fecha');
    if (!idField || !dateField || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
    idField.value = String(id);
    dateField.value = fecha || '';
    window.CorePines.openModal('gb-foto-programar-modal', { initialFocus: '#gb-foto-programar-fecha' });
  };

  window.gbFotoProgramarGuardar = function () {
    var idField = document.getElementById('gb-foto-programar-id');
    var dateField = document.getElementById('gb-foto-programar-fecha');
    var id = idField ? Number(idField.value || 0) : 0;
    var fecha = dateField ? dateField.value : '';
    if (!fecha) { gbToast('Elige una fecha futura para programar la foto.', 'error'); return; }
    gbPost(ACTION('foto_programar'), { id: id, fecha: fecha }, function (j) {
      if (j && j.ok !== false) {
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
          window.CorePines.closeModal('gb-foto-programar-modal');
        }
        gbReload('#gb-fotos-region');
      }
    });
  };

  window.gbFotoCategoria = function (id, categoria) {
    gbPost(ACTION('foto_categoria'), { id: id, categoria: categoria }, function (j) {
      if (j && j.ok !== false) gbReload('#gb-fotos-region');
    });
  };

  window.gbFotoDelete = function (id, nombre) {
    gbConfirm('Se eliminará la foto <strong>' + escapeHtml(nombre) + '</strong> de la galería y de Google. Esta acción no se puede deshacer.', function () {
      gbPost(ACTION('foto_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) gbReload('#gb-fotos-region');
      });
    }, { title: '¿Eliminar foto?', okLabel: 'Sí, eliminar' });
  };

  window.gbFotoSugerencia = function (id, accion, categoria) {
    gbPost(ACTION('foto_sugerencia'), { id: id, accion: accion, categoria: categoria || '' }, function (j) {
      if (j && j.ok !== false) gbReload('#gb-fotos-region');
    });
  };

  window.gbFotoSugerenciaRechazar = function (id, nombre) {
    gbConfirm('Se rechazará la foto sugerida <strong>' + escapeHtml(nombre) + '</strong>. No se añadirá a la galería (el módulo que la propuso podrá verlo en el historial).', function () {
      window.gbFotoSugerencia(id, 'rechazar', '');
    }, { title: '¿Rechazar sugerencia?', okLabel: 'Sí, rechazar' });
  };
})();
</script>
