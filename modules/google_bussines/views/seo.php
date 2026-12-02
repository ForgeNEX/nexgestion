<?php
/**
 * GOOGLE BUSINESS · SEO local (gb_seo) — Sección 7.
 * Trabaja sobre la ficha activa (gb_listing_selector):
 *  - Keywords vigiladas: tabla (keyword + badges viral/gap/estacional, volumen,
 *    tendencia chip, dificultad como barra 0-100, posición actual + delta vs
 *    posicion_anterior con flecha de color) con alta/edición inline
 *    (keyword_save, UNIQUE listing+keyword → error inline), keyword_delete
 *    (gbConfirm, borra también sus gb_rankings) y [Actualizar posiciones]
 *    (keyword_track: medición simulada determinista del día).
 *  - Evolución de posiciones: Apache ECharts de líneas con gb_rankings (90 días),
 *    eje Y invertido (reversed) y selector de keywords a mostrar. Datos
 *    embebidos como JSON; render tras cada swap HTMX (script del fragmento).
 *  - Competidores: tabla comparativa «tú vs ellos» (rating gb_stars, reseñas,
 *    posts/mes, completitud — fila propia resaltada) con alta/edición
 *    (competidor_save), competidor_delete, competidor_toggle (vigilar on/off)
 *    y gráfica de barras comparativa (rating + reseñas).
 *  - Sugerencias IA: gb_ai_generate('seo', …) con métricas reales calculadas
 *    en el render (keywords sin top-10, gaps, competidor más fuerte, reseñas
 *    sin responder). Si la IA está en modo off, hint.
 * Export CSV/Excel/PDF de keywords+posiciones vía seo_export.
 * ?partial=table re-renderiza solo #gb-seo-region.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/ai.php';
gb_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$pdo     = $GLOBALS['pdo'];

$listing    = gb_listing_activo();
$listingId  = $listing ? (int)$listing['id'] : 0;
$iaOn       = gb_ai_disponible();
$tendencias = gb_tendencias();

$urlFn = fn(array $over = [], array $remove = []) => gb_qs(['partial' => 'table', 'listing_id' => $listingId] + $over, $remove);
$seoLabel = static function (string $text, string $id, bool $required = false): string {
    return '<label for="' . s($id) . '" class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
        . ($required ? ' <span class="text-red-500">*</span>' : '') . '</label>';
};

// ── Sin fichas: estado vacío ─────────────────────────────────────────────────
if (!$listing) {
    if ($partial) { echo '<div id="gb-seo-region"></div>'; return; }
    echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();
    echo '<div data-module-root="google_bussines">';
    echo gb_page_header('search', 'SEO local', 'Keywords, posiciones y competencia de tus fichas de Google', gb_listing_selector('gb_seo'));
    echo '<div class="bg-surface rounded-xl border border-slate-200 p-10 text-center">
            <i data-lucide="map-pin-off" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>
            <p class="text-sm text-secondary">Aún no hay ninguna ficha. Crea la primera desde <strong>Fichas</strong> para empezar a trabajar el SEO local.</p>
          </div></div>';
    return;
}

// ═════════════════════════════════════════════════════════════════════════════
// DATOS
// ═════════════════════════════════════════════════════════════════════════════
$st = $pdo->prepare('SELECT * FROM gb_keywords WHERE listing_id = ? ORDER BY (posicion IS NULL), posicion, keyword');
$st->execute([$listingId]);
$keywords = $st->fetchAll(PDO::FETCH_ASSOC);

$st = $pdo->prepare('SELECT * FROM gb_competidores WHERE listing_id = ? ORDER BY activo DESC, num_reviews DESC, nombre');
$st->execute([$listingId]);
$competidores = $st->fetchAll(PDO::FETCH_ASSOC);

// Métricas propias para la comparativa «tú vs ellos»
$st = $pdo->prepare('SELECT COUNT(*) AS n, AVG(rating) AS media FROM gb_reviews WHERE listing_id = ?');
$st->execute([$listingId]);
$ownRev = $st->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'media' => null];
$ownRating  = $ownRev['media'] !== null ? round((float)$ownRev['media'], 1) : null;
$ownReviews = (int)$ownRev['n'];
$hace30 = date('Y-m-d H:i:s', strtotime('-30 days'));
$st = $pdo->prepare("SELECT COUNT(*) FROM gb_posts WHERE listing_id = ? AND estado = 'publicado' AND fecha_publicado >= ?");
$st->execute([$listingId, $hace30]);
$ownPostsMes = (int)$st->fetchColumn();
$ownCompl = (int)($listing['completitud'] ?? 0);
$st = $pdo->prepare('SELECT COUNT(*) FROM gb_reviews WHERE listing_id = ? AND respondida = 0');
$st->execute([$listingId]);
$revSinResp = (int)$st->fetchColumn();

// KPIs de keywords
$kTot = count($keywords); $kTop3 = 0; $kTop10 = 0; $kGaps = 0; $kOportun = 0;
$sumPos = 0; $nPos = 0;
foreach ($keywords as $k) {
    if ($k['posicion'] !== null) {
        $p = (int)$k['posicion']; $sumPos += $p; $nPos++;
        if ($p <= 3) $kTop3++;
        if ($p <= 10) $kTop10++;
    }
    if ((int)$k['es_gap']) $kGaps++;
    if ((int)$k['viral'] || (int)$k['es_gap'] || (int)$k['estacional']) $kOportun++;
}
$posMedia = $nPos ? round($sumPos / $nPos, 1) : null;
$nCompAct = count(array_filter($competidores, fn($c) => (int)$c['activo'] === 1));

// Evolución de posiciones (90 días) para la gráfica de líneas
$desde90 = date('Y-m-d', strtotime('-90 days'));
$st = $pdo->prepare('SELECT r.keyword_id, r.fecha, r.posicion
                       FROM gb_rankings r JOIN gb_keywords k ON k.id = r.keyword_id
                      WHERE k.listing_id = ? AND r.fecha >= ? ORDER BY r.fecha');
$st->execute([$listingId, $desde90]);
$porKw = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $t = strtotime((string)$r['fecha'] . ' 12:00:00');
    if ($t) $porKw[(int)$r['keyword_id']][] = [$t * 1000, $r['posicion'] !== null ? (int)$r['posicion'] : null];
}
$rankSeries = [];
foreach ($keywords as $k) {
    if ((int)$k['activo'] === 1 && !empty($porKw[(int)$k['id']])) {
        $rankSeries[] = ['name' => (string)$k['keyword'], 'data' => $porKw[(int)$k['id']]];
    }
}

// Comparativa de barras (solo competidores en vigilancia + la ficha propia)
$compCats = []; $compRatings = []; $compReviews = [];
if ($competidores) {
    $compCats[] = 'Tú · ' . $listing['nombre'];
    $compRatings[] = $ownRating !== null ? $ownRating : 0;
    $compReviews[] = $ownReviews;
    foreach ($competidores as $c) {
        if ((int)$c['activo'] !== 1) continue;
        $compCats[]    = (string)$c['nombre'];
        $compRatings[] = $c['rating'] !== null ? round((float)$c['rating'], 1) : 0;
        $compReviews[] = (int)($c['num_reviews'] ?? 0);
    }
}
$chartData = [
    'rank' => ['series' => $rankSeries],
    'comp' => ['categories' => $compCats, 'ratings' => $compRatings, 'reviews' => $compReviews],
];

// Sugerencias IA con métricas reales (calculadas en el render, sin cache en BD)
$iaTexto = ''; $iaProv = '';
if ($iaOn) {
    $masFuerte = null;
    foreach ($competidores as $c) {
        if ((int)$c['activo'] !== 1) continue;
        if ($masFuerte === null
            || (float)($c['rating'] ?? 0) > (float)($masFuerte['rating'] ?? 0)
            || ((float)($c['rating'] ?? 0) === (float)($masFuerte['rating'] ?? 0)
                && (int)($c['num_reviews'] ?? 0) > (int)($masFuerte['num_reviews'] ?? 0))) {
            $masFuerte = $c;
        }
    }
    $kwFueraTop10 = $kTot - $kTop10;
    $datos = [
        'keywords vigiladas'            => $kTot,
        'keywords fuera del top 10'     => $kwFueraTop10,
        'keywords gap (usa la competencia)' => $kGaps,
        'posición media actual'         => $posMedia !== null ? '#' . number_format($posMedia, 1, ',', '.') : 'sin datos',
        'competidor más fuerte'         => $masFuerte
            ? $masFuerte['nombre'] . ' (' . number_format((float)$masFuerte['rating'], 1, ',', '.') . '★ · ' . gb_num($masFuerte['num_reviews']) . ' reseñas · ' . (int)$masFuerte['posts_mes'] . ' posts/mes)'
            : 'ninguno vigilado',
        'reseñas propias sin responder' => $revSinResp,
        'completitud de la ficha'       => $ownCompl . '%',
    ];
    $ia = gb_ai_generate('seo',
        'Analiza la situación de SEO local de la ficha y propón 3 acciones concretas y priorizadas para mejorar posiciones este mes.',
        ['listing' => $listing, 'datos' => $datos]);
    if (!empty($ia['ok'])) { $iaTexto = (string)$ia['texto']; $iaProv = (string)($ia['proveedor'] ?? ''); }
}

// ── Fragmentos de presentación ───────────────────────────────────────────────
$tendChip = function (?string $t) use ($tendencias): string {
    $m = $tendencias[$t] ?? ['label' => (string)$t, 'color' => 'slate', 'icon' => 'move-right'];
    return '<span class="' . s(ui_badge_classes(gb_badge_tone((string)$m['color']), 'soft', 'xs')) . '">'
         . '<i data-lucide="' . s($m['icon']) . '" class="w-3 h-3"></i>' . s($m['label']) . '</span>';
};
$difBar = function ($dif): string {
    if ($dif === null || $dif === '') return '<span class="text-secondary text-xs">—</span>';
    $d = max(0, min(100, (int)$dif));
    $accent = $d <= 33 ? 'success' : ($d <= 66 ? 'warning' : 'danger');
    return '<div class="flex items-center gap-2 min-w-[90px]" title="Dificultad ' . $d . '/100">'
         . '<div data-ds-component="progress" data-ds-accent="' . $accent . '" role="progressbar" aria-label="Dificultad de posicionamiento" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $d . '" class="flex-1 h-1.5 rounded-full bg-neutral overflow-hidden"><div data-ds-accent-role="indicator" class="h-full rounded-full" style="width:' . max(2, $d) . '%"></div></div>'
         . '<span class="text-[11px] font-semibold text-secondary tabular-nums">' . $d . '</span></div>';
};
$posDelta = function ($pos, $ant): string {
    if ($pos === null || $pos === '') {
        return '<span class="inline-flex items-center gap-1 text-[11px] text-slate-400"><i data-lucide="circle-dashed" class="w-3.5 h-3.5"></i>Sin datos</span>';
    }
    $h = '<span class="text-[15px] font-bold text-primary tabular-nums">#' . (int)$pos . '</span>';
    if ($ant !== null && $ant !== '') {
        $delta = (int)$ant - (int)$pos; // positivo = mejora (posición más baja)
        if ($delta > 0) {
            $h .= ' <span class="inline-flex items-center gap-0.5 text-[11px] font-semibold text-emerald-600" title="Antes #' . (int)$ant . '"><i data-lucide="arrow-up" class="w-3 h-3"></i>+' . $delta . '</span>';
        } elseif ($delta < 0) {
            $h .= ' <span class="inline-flex items-center gap-0.5 text-[11px] font-semibold text-red-600" title="Antes #' . (int)$ant . '"><i data-lucide="arrow-down" class="w-3 h-3"></i>' . $delta . '</span>';
        } else {
            $h .= ' <span class="inline-flex items-center gap-0.5 text-[11px] font-medium text-slate-400" title="Sin cambio"><i data-lucide="minus" class="w-3 h-3"></i>=</span>';
        }
    }
    return $h;
};
$kwBadges = function (array $k): string {
    $h = '';
    if ((int)$k['viral'])      $h .= ' <span class="' . s(ui_badge_classes('danger', 'soft', 'xs')) . ' uppercase tracking-wide"><i data-lucide="flame" class="w-3 h-3"></i>Viral</span>';
    if ((int)$k['es_gap'])     $h .= ' <span class="' . s(ui_badge_classes('special', 'soft', 'xs')) . ' uppercase tracking-wide" title="La usa la competencia y tu ficha no"><i data-lucide="crosshair" class="w-3 h-3"></i>Gap</span>';
    if ((int)$k['estacional']) $h .= ' <span class="' . s(ui_badge_classes('info', 'soft', 'xs')) . ' uppercase tracking-wide"><i data-lucide="calendar-sync" class="w-3 h-3"></i>Estacional</span>';
    return $h;
};

// ═════════════════════════════════════════════════════════════════════════════
// REGIÓN (partial=table)
// ═════════════════════════════════════════════════════════════════════════════
ob_start(); ?>
<div id="gb-seo-region" data-url="<?= s($urlFn()) ?>" data-listing="<?= $listingId ?>">
  <?= gb_kpis([
      ['label' => 'Keywords vigiladas',  'value' => $kTot,     'color' => 'indigo',  'icon' => 'search'],
      ['label' => 'En top 3',            'value' => $kTop3,    'color' => 'emerald', 'icon' => 'trophy'],
      ['label' => 'En top 10',           'value' => $kTop10,   'color' => 'teal',    'icon' => 'medal'],
      ['label' => 'Posición media',      'value' => $posMedia !== null ? '#' . number_format($posMedia, 1, ',', '.') : '—', 'color' => 'sky', 'icon' => 'locate-fixed'],
      ['label' => 'Oportunidades',       'value' => $kOportun, 'color' => 'violet',  'icon' => 'sparkles', 'sub' => 'viral · gap · estacional'],
      ['label' => 'Competidores vigilados', 'value' => $nCompAct, 'color' => 'orange', 'icon' => 'radar'],
  ]) ?>

  <!-- ── Bloque 1 · Keywords vigiladas ─────────────────────────────────────── -->
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[13px] font-bold text-primary flex items-center gap-1.5">
        <i data-lucide="search" class="w-4 h-4 text-indigo-500"></i>Keywords vigiladas
        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= $kTot ?></span>
      </p>
      <div class="flex items-center gap-2">
        <button type="button" onclick="gbSeoTrack()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="refresh-ccw" class="w-3.5 h-3.5"></i>Actualizar posiciones</button>
        <button type="button" onclick="gbSeoKwNew()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
          <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir keyword</button>
      </div>
    </div>

    <!-- Alta / edición inline -->
    <form id="gb-seo-kw-form" class="hidden px-4 py-3.5 border-b border-indigo-100 bg-indigo-50/40" autocomplete="off">
      <input type="hidden" name="id" value="0">
      <input type="hidden" name="listing_id" value="<?= $listingId ?>">
      <div class="grid grid-cols-2 md:grid-cols-6 gap-2.5 items-end">
        <div class="col-span-2">
          <?= $seoLabel('Keyword', 'gb-seo-keyword', true) ?>
          <input id="gb-seo-keyword" type="text" name="keyword" maxlength="120" placeholder="p. ej. peluquería canina sevilla" class="<?= s(ui_field_classes('text', 'sm')) ?>">
          <p data-err-for="keyword" class="text-[11px] text-red-600 mt-1"></p>
        </div>
        <div>
          <?= $seoLabel('Volumen/mes', 'gb-seo-volume') ?>
          <input id="gb-seo-volume" type="number" name="volumen" min="0" step="10" placeholder="320" class="<?= s(ui_field_classes('text', 'sm')) ?>">
        </div>
        <div>
          <?= $seoLabel('Tendencia', 'gb-seo-trend') ?>
          <select id="gb-seo-trend" name="tendencia" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
            <?php foreach ($tendencias as $tk => $tm): ?>
            <option value="<?= s($tk) ?>" <?= $tk === 'estable' ? 'selected' : '' ?>><?= s($tm['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= $seoLabel('Dificultad 0-100', 'gb-seo-difficulty') ?>
          <input id="gb-seo-difficulty" type="number" name="dificultad" min="0" max="100" placeholder="35" class="<?= s(ui_field_classes('text', 'sm')) ?>">
        </div>
        <div>
          <?= $seoLabel('Posición actual', 'gb-seo-position') ?>
          <input id="gb-seo-position" type="number" name="posicion" min="1" max="99" placeholder="—" class="<?= s(ui_field_classes('text', 'sm')) ?>">
        </div>
      </div>
      <div class="flex flex-wrap items-center justify-between gap-2 mt-2.5">
        <div class="flex flex-wrap items-center gap-3 text-[11.5px] text-slate-600">
          <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="viral" value="1" class="<?= s(ui_field_classes('choice')) ?>"> <i data-lucide="flame" class="w-3.5 h-3.5 text-rose-500"></i>Viral / emergente</label>
          <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="es_gap" value="1" class="<?= s(ui_field_classes('choice')) ?>"> <i data-lucide="crosshair" class="w-3.5 h-3.5 text-violet-500"></i>Gap de competencia</label>
          <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="estacional" value="1" class="<?= s(ui_field_classes('choice')) ?>"> <i data-lucide="calendar-sync" class="w-3.5 h-3.5 text-sky-500"></i>Estacional</label>
        </div>
        <div class="flex items-center gap-2">
          <button type="button" onclick="gbSeoKwCancel()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
            <i data-lucide="save" class="w-3.5 h-3.5"></i><span data-kw-submit-label>Añadir keyword</span></button>
        </div>
      </div>
    </form>

    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gb_th_plain('Keyword') . gb_th_plain('Volumen/mes', 'right') . gb_th_plain('Tendencia') ?>
          <?= gb_th_plain('Dificultad') . gb_th_plain('Posición') . gb_th_plain('Origen') . gb_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$keywords): ?>
          <tr><td colspan="7" class="px-4 py-10 text-center">
            <i data-lucide="search-x" class="w-7 h-7 mx-auto mb-2 text-slate-300"></i>
            <p class="text-sm text-secondary mb-3">Esta ficha aún no vigila ninguna keyword.<br>Añade las búsquedas por las que quieres aparecer en Google Maps.</p>
            <button type="button" onclick="gbSeoKwNew()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
              <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir la primera keyword</button>
          </td></tr>
          <?php else: foreach ($keywords as $k):
              $kid  = (int)$k['id'];
              $json = s(json_encode([
                  'id' => $kid, 'keyword' => $k['keyword'], 'volumen' => $k['volumen'],
                  'tendencia' => $k['tendencia'], 'dificultad' => $k['dificultad'], 'posicion' => $k['posicion'],
                  'viral' => (int)$k['viral'], 'es_gap' => (int)$k['es_gap'], 'estacional' => (int)$k['estacional'],
              ], JSON_UNESCAPED_UNICODE));
              $kwJs = s(addslashes((string)$k['keyword'])); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors <?= (int)$k['activo'] !== 1 ? 'opacity-50' : '' ?>">
            <td class="px-3 py-2.5">
              <span class="font-semibold text-primary"><?= s((string)$k['keyword']) ?></span><?= $kwBadges($k) ?>
            </td>
            <td class="px-3 py-2.5 text-right tabular-nums text-secondary"><?= gb_num($k['volumen']) ?></td>
            <td class="px-3 py-2.5 whitespace-nowrap"><?= $tendChip((string)$k['tendencia']) ?></td>
            <td class="px-3 py-2.5"><?= $difBar($k['dificultad']) ?></td>
            <td class="px-3 py-2.5 whitespace-nowrap"><?= $posDelta($k['posicion'], $k['posicion_anterior']) ?></td>
            <td class="px-3 py-2.5 whitespace-nowrap">
              <span class="text-[11px] <?= $k['origen'] === 'radar' ? 'text-violet-600 font-medium' : 'text-secondary' ?>">
                <?= $k['origen'] === 'radar' ? 'Radar' : 'Manual' ?></span>
            </td>
            <td class="px-3 py-2.5 text-right whitespace-nowrap">
              <button type="button" data-gb-kw-edit='<?= $json ?>' title="Editar keyword" aria-label="Editar keyword <?= s((string)$k['keyword']) ?>"
                      class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="gbSeoKwDelete(<?= $kid ?>, '<?= $kwJs ?>')" title="Eliminar keyword y su histórico" aria-label="Eliminar keyword <?= s((string)$k['keyword']) ?>"
                      class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ── Bloque 2 · Evolución de posiciones (90 días) ──────────────────────── -->
  <div class="bg-surface rounded-xl border border-slate-200 p-4 mb-4">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
      <p class="text-[13px] font-bold text-primary flex items-center gap-1.5">
        <i data-lucide="line-chart" class="w-4 h-4 text-indigo-500"></i>Evolución de posiciones · últimos 90 días
      </p>
      <p class="text-[10.5px] text-secondary">Eje invertido: más arriba = mejor posición</p>
    </div>
    <?php if (!$rankSeries): ?>
      <div class="py-10 text-center">
        <i data-lucide="line-chart" class="w-7 h-7 mx-auto mb-2 text-slate-300"></i>
        <p class="text-sm text-secondary mb-3">Todavía no hay mediciones de posición para esta ficha.</p>
        <?php if ($keywords): ?>
        <button type="button" onclick="gbSeoTrack()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="refresh-ccw" class="w-3.5 h-3.5"></i>Medir posiciones ahora</button>
        <?php else: ?>
        <button type="button" onclick="gbSeoKwNew()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
          <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir la primera keyword</button>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="flex flex-wrap items-center gap-2 mb-2">
        <span class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400">Mostrar:</span>
        <?php foreach ($rankSeries as $sr): ?>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
          <input type="checkbox" class="gb-seo-kw-serie <?= s(ui_field_classes('choice')) ?>" checked
                 data-serie="<?= s($sr['name']) ?>"><?= s($sr['name']) ?>
        </label>
        <?php endforeach; ?>
      </div>
      <div id="gb-seo-chart-rank"></div>
    <?php endif; ?>
  </div>

  <!-- ── Bloque 3 · Competidores: tú vs ellos ──────────────────────────────── -->
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[13px] font-bold text-primary flex items-center gap-1.5">
        <i data-lucide="radar" class="w-4 h-4 text-orange-500"></i>Competencia local · tú vs ellos
        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= count($competidores) ?></span>
      </p>
      <button type="button" onclick="gbSeoCompNew()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
        <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir competidor</button>
    </div>

    <?php if (!$competidores): ?>
      <div class="px-4 py-10 text-center">
        <i data-lucide="radar" class="w-7 h-7 mx-auto mb-2 text-slate-300"></i>
        <p class="text-sm text-secondary mb-3">Sin competidores vigilados en esta ficha.<br>Añade los negocios cercanos con los que compites en Google Maps.</p>
        <button type="button" onclick="gbSeoCompNew()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
          <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir el primer competidor</button>
      </div>
    <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gb_th_plain('Negocio') . gb_th_plain('Rating') . gb_th_plain('Reseñas', 'right') ?>
          <?= gb_th_plain('Posts/mes', 'center') . gb_th_plain('Completitud') . gb_th_plain('Keywords') ?>
          <?= gb_th_plain('Vigilar', 'center') . gb_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <!-- Fila propia resaltada -->
          <tr class="bg-indigo-50/70 border-b-2 border-indigo-200">
            <td class="px-3 py-2.5">
              <span class="inline-flex items-center gap-2">
                <span class="<?= s(ui_badge_classes('info', 'soft', 'xs')) ?> uppercase tracking-wide">Tú</span>
                <span class="font-bold text-indigo-900"><?= s((string)$listing['nombre']) ?></span>
              </span>
              <p class="text-[10.5px] text-indigo-500 mt-0.5 ml-9"><?= s((string)($listing['categoria_principal'] ?? '')) ?></p>
            </td>
            <td class="px-3 py-2.5 whitespace-nowrap"><?php if ($ownRating !== null): ?><?= gb_stars($ownRating) ?> <span class="text-[12px] font-bold text-primary ml-1"><?= number_format($ownRating, 1, ',', '.') ?></span><?php else: ?><span class="text-secondary text-xs">Sin reseñas</span><?php endif; ?></td>
            <td class="px-3 py-2.5 text-right tabular-nums font-semibold text-primary"><?= gb_num($ownReviews) ?></td>
            <td class="px-3 py-2.5 text-center tabular-nums font-semibold text-primary"><?= $ownPostsMes ?></td>
            <td class="px-3 py-2.5"><?= gb_completitud_bar($ownCompl) ?></td>
            <td class="px-3 py-2.5 text-[11px] text-indigo-500"><?= $kTot ?> vigilada<?= $kTot === 1 ? '' : 's' ?></td>
            <td class="px-3 py-2.5 text-center"><i data-lucide="badge-check" class="w-4 h-4 text-indigo-500 mx-auto" title="Tu ficha"></i></td>
            <td class="px-3 py-2.5"></td>
          </tr>
          <?php foreach ($competidores as $c):
              $cid   = (int)$c['id'];
              $onVig = (int)$c['activo'] === 1;
              $cKws  = gb_json_list($c['keywords'] ?? '');
              $json  = s(json_encode([
                  'id' => $cid, 'nombre' => $c['nombre'], 'categoria_principal' => $c['categoria_principal'],
                  'rating' => $c['rating'], 'num_reviews' => $c['num_reviews'], 'posts_mes' => $c['posts_mes'],
                  'completitud' => $c['completitud'], 'distancia_km' => $c['distancia_km'],
                  'keywords' => implode(', ', $cKws),
              ], JSON_UNESCAPED_UNICODE));
              $cJs = s(addslashes((string)$c['nombre'])); ?>
          <tr class="border-b border-slate-100 hover:bg-slate-50 transition-colors <?= $onVig ? '' : 'opacity-50' ?>">
            <td class="px-3 py-2.5">
              <span class="font-semibold text-primary"><?= s((string)$c['nombre']) ?></span>
              <?php if ((int)$c['detectado_auto'] === 1): ?>
                <span class="<?= htmlspecialchars(ui_badge_classes('special', 'soft', 'xs'), ENT_QUOTES) ?> ml-1" title="Detectado automáticamente por el radar"><i data-lucide="radar" class="w-3 h-3"></i>Auto</span>
              <?php endif; ?>
              <p class="text-[10.5px] text-secondary mt-0.5">
                <?= s((string)($c['categoria_principal'] ?? '')) ?>
                <?= $c['distancia_km'] !== null ? ' · a ' . number_format((float)$c['distancia_km'], 1, ',', '.') . ' km' : '' ?>
              </p>
            </td>
            <td class="px-3 py-2.5 whitespace-nowrap"><?php if ($c['rating'] !== null): ?><?= gb_stars($c['rating']) ?> <span class="text-[12px] font-semibold text-primary ml-1"><?= number_format((float)$c['rating'], 1, ',', '.') ?></span><?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?></td>
            <td class="px-3 py-2.5 text-right tabular-nums text-secondary"><?= gb_num($c['num_reviews']) ?></td>
            <td class="px-3 py-2.5 text-center tabular-nums text-secondary"><?= $c['posts_mes'] !== null ? (int)$c['posts_mes'] : '—' ?></td>
            <td class="px-3 py-2.5"><?= $c['completitud'] !== null ? gb_completitud_bar((int)$c['completitud']) : '<span class="text-secondary text-xs">—</span>' ?></td>
            <td class="px-3 py-2.5">
              <?php if ($cKws): ?>
                <?php foreach (array_slice($cKws, 0, 2) as $ck): ?>
                  <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?> inline-block mb-0.5"><?= s($ck) ?></span>
                <?php endforeach; ?>
                <?php if (count($cKws) > 2): ?><span class="text-[10px] text-slate-400" title="<?= s(implode(', ', $cKws)) ?>">+<?= count($cKws) - 2 ?></span><?php endif; ?>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2.5 text-center">
              <button type="button" onclick="gbSeoCompToggle(<?= $cid ?>)" title="<?= $onVig ? 'Pausar vigilancia' : 'Reactivar vigilancia' ?>"
                      aria-label="<?= $onVig ? 'Pausar vigilancia de ' . s((string)$c['nombre']) : 'Reactivar vigilancia de ' . s((string)$c['nombre']) ?>"
                      <?= ui_selected_attribute($onVig, 'pressed') ?>
                      class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> <?= s(ui_selectable_classes('toggle')) ?>">
                <i data-lucide="<?= $onVig ? 'eye' : 'eye-off' ?>" class="w-4 h-4" aria-hidden="true"></i>
              </button>
            </td>
            <td class="px-3 py-2.5 text-right whitespace-nowrap">
              <button type="button" data-gb-comp-edit='<?= $json ?>' title="Editar competidor" aria-label="Editar competidor <?= s((string)$c['nombre']) ?>"
                      class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="gbSeoCompDelete(<?= $cid ?>, '<?= $cJs ?>')" title="Eliminar competidor y su historial" aria-label="Eliminar competidor <?= s((string)$c['nombre']) ?>"
                      class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($compCats): ?>
    <div class="px-4 py-3 border-t border-slate-100">
      <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mb-1">Comparativa · rating y reseñas</p>
      <div id="gb-seo-chart-comp"></div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>

  <!-- ── Bloque 4 · Sugerencias IA ─────────────────────────────────────────── -->
  <div class="bg-surface rounded-xl border border-slate-200 p-4">
    <p class="text-[13px] font-bold text-primary flex items-center gap-1.5 mb-2">
      <i data-lucide="sparkles" class="w-4 h-4 text-violet-500"></i>Sugerencias IA para el SEO local
    </p>
    <?php if (!$iaOn): ?>
      <div class="rounded-lg bg-slate-50 border border-slate-200 px-3.5 py-3 text-[12px] text-secondary flex items-start gap-2">
        <i data-lucide="sparkles" class="w-4 h-4 mt-0.5 text-slate-300 shrink-0"></i>
        <span>IA desactivada en Configuración. Actívala en <strong>Configuración → IA</strong> para recibir sugerencias basadas en tus keywords, competidores y reseñas.</span>
      </div>
    <?php elseif ($iaTexto !== ''): ?>
      <div class="rounded-lg bg-violet-50/60 border border-violet-100 px-3.5 py-3">
        <p class="text-[12.5px] text-slate-700 leading-relaxed whitespace-pre-line"><?= s($iaTexto) ?></p>
        <p class="text-[10px] text-violet-400 mt-2 flex items-center gap-1"><i data-lucide="bot" class="w-3 h-3"></i>Generado con <?= s($iaProv) ?> a partir de las métricas reales de la ficha · calculado al cargar la página</p>
      </div>
    <?php else: ?>
      <p class="text-[12px] text-secondary">No se pudieron generar sugerencias en este momento.</p>
    <?php endif; ?>
  </div>

  <!-- Datos de gráficas embebidos + render (se re-ejecuta en cada swap de la región) -->
  <script type="application/json" id="gb-seo-chart-data"><?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
  <script data-fragment-script="gb-seo-charts">
  (function () {
    var tries = 0;
    function boot() {
      if (!window.CRMECharts || typeof window.CRMECharts.render !== 'function') { if (tries++ < 20) setTimeout(boot, 300); return; }
      var el = document.getElementById('gb-seo-chart-data');
      if (!el) return;
      var data;
      try { data = JSON.parse(el.textContent); } catch (e) { return; }

      // Instancias vivas entre swaps HTMX: el runtime reemplaza el canvas previo.
      window.__gbSeoCharts = window.__gbSeoCharts || {};
      var charts = window.__gbSeoCharts;
      function render(id, opts) {
        var node = document.getElementById(id);
        if (!node) return;
        window.CRMECharts.render(node, opts).then(function (instance) {
          if (instance) charts[id] = instance;
        });
      }
      var baseFont = { fontFamily: 'Inter, ui-sans-serif, sans-serif' };
      var palette = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6', '#14b8a6', '#f97316'];

      if (data.rank.series.length) {
        render('gb-seo-chart-rank', {
          chart: Object.assign({ type: 'line', height: 300, toolbar: { show: false }, zoom: { enabled: false }, animations: { enabled: false } }, baseFont),
          series: data.rank.series,
          colors: palette,
          stroke: { curve: 'smooth', width: 2.5 },
          markers: { size: 0, hover: { size: 4 } },
          xaxis: { type: 'datetime', labels: { style: { fontSize: '10px' }, datetimeUTC: false } },
          yaxis: {
            reversed: true, min: 1, forceNiceScale: true,
            labels: { style: { fontSize: '10px' }, formatter: function (v) { return '#' + Math.round(v); } },
            title: { text: 'Posición local', style: { fontSize: '10px', color: '#94a3b8' } }
          },
          tooltip: { x: { format: 'dd/MM/yyyy' }, y: { formatter: function (v) { return v === null ? '—' : 'Posición #' + Math.round(v); } } },
          dataLabels: { enabled: false },
          grid: { borderColor: '#f1f5f9' },
          legend: { show: false }
        });
      }

      if (data.comp.categories.length) {
        render('gb-seo-chart-comp', {
          chart: Object.assign({ type: 'bar', height: 260, toolbar: { show: false }, animations: { enabled: false } }, baseFont),
          series: [
            { name: 'Rating (0-5)', data: data.comp.ratings },
            { name: 'Reseñas', data: data.comp.reviews }
          ],
          colors: ['#f59e0b', '#6366f1'],
          plotOptions: { bar: { borderRadius: 4, columnWidth: '55%' } },
          xaxis: { categories: data.comp.categories.map(function (t) { return t.length > 22 ? t.slice(0, 21) + '…' : t; }), labels: { style: { fontSize: '10px' } } },
          yaxis: [
            { seriesName: 'Rating (0-5)', min: 0, max: 5, tickAmount: 5, labels: { style: { fontSize: '10px' } }, title: { text: 'Rating', style: { fontSize: '10px', color: '#94a3b8' } } },
            { seriesName: 'Reseñas', opposite: true, min: 0, labels: { style: { fontSize: '10px' }, formatter: function (v) { return Math.round(v); } }, title: { text: 'Reseñas', style: { fontSize: '10px', color: '#94a3b8' } } }
          ],
          dataLabels: { enabled: false },
          grid: { borderColor: '#f1f5f9' },
          legend: { fontSize: '11px' }
        });
      }
    }
    boot();
  })();
  </script>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo gb_flash_toast($flash) . gb_saved_toast();
?>
<div data-module-root="google_bussines">
  <style>[x-cloak]{display:none !important}</style>
  <?php
  echo gb_page_header('search', 'SEO local',
      'Keywords, posiciones en Google Maps y radar de competencia de la ficha activa',
      gb_listing_selector('gb_seo')
      . gb_export_menu('router.php?view=gb_seo&action=seo_export', ['listing_id' => $listingId]));
  ?>

  <?= $regionHtml ?>

  <!-- ── Modal competidor (alta/edición) — fuera de la región ──────────────── -->
  <div id="gb-seo-comp-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"
       data-core-pines-modal-size="wide" hidden aria-hidden="true"
       class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gb-seo-comp-modal-title" tabindex="-1"
             data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <div class="core-pines-modal__header">
        <div class="flex items-center gap-2">
          <span class="w-8 h-8 rounded-lg bg-orange-50 border border-orange-100 flex items-center justify-center">
            <i data-lucide="radar" class="w-4 h-4 text-orange-500"></i></span>
          <h2 id="gb-seo-comp-modal-title" class="text-[14px] font-bold text-primary" data-comp-modal-title>Añadir competidor</h2>
        </div>
        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close">&times;</button>
      </div>
      <form id="gb-seo-comp-form" class="core-pines-modal__form" autocomplete="off">
        <input type="hidden" name="id" value="0">
        <input type="hidden" name="listing_id" value="<?= $listingId ?>">
        <div class="core-pines-modal__body space-y-3.5">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <?= $seoLabel('Nombre del negocio', 'gb-seo-comp-name', true) ?>
            <input id="gb-seo-comp-name" type="text" name="nombre" maxlength="150" placeholder="p. ej. Peluquería Canina Dogus" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="nombre" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div>
            <?= $seoLabel('Categoría principal', 'gb-seo-comp-category') ?>
            <input id="gb-seo-comp-category" type="text" name="categoria_principal" maxlength="120" list="gb-seo-cats" placeholder="<?= s((string)($listing['categoria_principal'] ?? 'Categoría')) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <datalist id="gb-seo-cats"><?php foreach (gb_categorias_negocio() as $cat): ?><option value="<?= s($cat) ?>"></option><?php endforeach; ?></datalist>
          </div>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
          <div>
            <?= $seoLabel('Rating (0-5)', 'gb-seo-comp-rating') ?>
            <input id="gb-seo-comp-rating" type="number" name="rating" min="0" max="5" step="0.1" placeholder="4,5" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="rating" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div>
            <?= $seoLabel('Nº reseñas', 'gb-seo-comp-reviews') ?>
            <input id="gb-seo-comp-reviews" type="number" name="num_reviews" min="0" placeholder="120" class="<?= s(ui_field_classes('text', 'sm')) ?>">
          </div>
          <div>
            <?= $seoLabel('Posts/mes', 'gb-seo-comp-posts') ?>
            <input id="gb-seo-comp-posts" type="number" name="posts_mes" min="0" placeholder="4" class="<?= s(ui_field_classes('text', 'sm')) ?>">
          </div>
          <div>
            <?= $seoLabel('Completitud %', 'gb-seo-comp-completeness') ?>
            <input id="gb-seo-comp-completeness" type="number" name="completitud" min="0" max="100" placeholder="80" class="<?= s(ui_field_classes('text', 'sm')) ?>">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <?= $seoLabel('Distancia (km)', 'gb-seo-comp-distance') ?>
            <input id="gb-seo-comp-distance" type="text" name="distancia_km" inputmode="decimal" placeholder="1,2" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="distancia_km" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div class="sm:col-span-2">
            <?= $seoLabel('Keywords por las que posiciona', 'gb-seo-comp-keywords') ?>
            <input id="gb-seo-comp-keywords" type="text" name="keywords" placeholder="separadas por comas: peluquería canina sevilla, baño para perros…" class="<?= s(ui_field_classes('text', 'sm')) ?>">
          </div>
        </div>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">
            <i data-lucide="save" class="w-3.5 h-3.5"></i><span data-comp-submit-label>Añadir competidor</span></button>
        </div>
      </form>
    </section>
    </div>
  </div>
</div>

<?= gb_shared_js() ?>
<script data-fragment-script="gb-seo">
(function () {
  if (window.__gbSeoInit) return;
  window.__gbSeoInit = true;

  var ACTION = function (a) { return 'router.php?view=gb_seo&action=' + a; };
  function lid() {
    var r = document.getElementById('gb-seo-region');
    return r ? parseInt(r.getAttribute('data-listing') || '0', 10) : 0;
  }

  // ── Keywords · form inline ─────────────────────────────────────────────────
  function kwForm() { return document.getElementById('gb-seo-kw-form'); }
  function kwShow(f) { f.classList.remove('hidden'); if (window.flIcons) flIcons(); }
  function kwClearErrors(f) { f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; }); }

  window.gbSeoKwNew = function () {
    var f = kwForm(); if (!f) return;
    f.reset(); f.querySelector('[name=id]').value = '0';
    var lbl = f.querySelector('[data-kw-submit-label]'); if (lbl) lbl.textContent = 'Añadir keyword';
    kwClearErrors(f); kwShow(f);
    var i = f.querySelector('[name=keyword]'); if (i) i.focus();
  };
  window.gbSeoKwCancel = function () { var f = kwForm(); if (f) f.classList.add('hidden'); };
  window.gbSeoKwDelete = function (id, nombre) {
    gbConfirm('Se eliminará la keyword <strong>' + nombre + '</strong> junto a TODO su histórico de posiciones.', function () {
      gbPost(ACTION('keyword_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) gbReload('#gb-seo-region');
      });
    }, { title: '¿Eliminar keyword?', okLabel: 'Sí, eliminar' });
  };
  window.gbSeoTrack = function () {
    gbPost(ACTION('keyword_track'), { listing_id: lid() }, function (j) {
      if (j && j.ok !== false && j.medidas > 0) gbReload('#gb-seo-region');
    });
  };

  // Editar keyword: la fila lleva el JSON en data-gb-kw-edit
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-gb-kw-edit]') : null;
    if (!btn) return;
    var k;
    try { k = JSON.parse(btn.getAttribute('data-gb-kw-edit')); } catch (err) { return; }
    var f = kwForm(); if (!f) return;
    f.reset(); kwClearErrors(f);
    f.querySelector('[name=id]').value = k.id;
    ['keyword', 'volumen', 'tendencia', 'dificultad', 'posicion'].forEach(function (name) {
      var el = f.querySelector('[name="' + name + '"]');
      if (el) el.value = k[name] === null || k[name] === undefined ? '' : k[name];
    });
    ['viral', 'es_gap', 'estacional'].forEach(function (name) {
      var el = f.querySelector('[name="' + name + '"]');
      if (el) el.checked = !!parseInt(k[name] || 0, 10);
    });
    var lbl = f.querySelector('[data-kw-submit-label]'); if (lbl) lbl.textContent = 'Guardar keyword';
    kwShow(f);
    var i = f.querySelector('[name=keyword]'); if (i) i.focus();
  });

  // ── Competidores · modal ───────────────────────────────────────────────────
  function compModal() { return document.getElementById('gb-seo-comp-modal'); }
  function compForm() { return document.getElementById('gb-seo-comp-form'); }
  function compClearErrors(f) { f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; }); }
  function compOpen(titulo, submit) {
    var m = compModal(); if (!m) return;
    var t = m.querySelector('[data-comp-modal-title]'); if (t) t.textContent = titulo;
    var s2 = m.querySelector('[data-comp-submit-label]'); if (s2) s2.textContent = submit;
    if (!window.CorePines || typeof window.CorePines.openModal !== 'function') return;
    if (window.flIcons) flIcons();
    window.CorePines.openModal(m, { initialFocus: '[name="nombre"]' });
  }
  window.gbSeoCompClose = function () {
    var m = compModal();
    if (m && window.CorePines && typeof window.CorePines.closeModal === 'function') window.CorePines.closeModal(m);
  };
  window.gbSeoCompNew = function () {
    var f = compForm(); if (!f) return;
    f.reset(); f.querySelector('[name=id]').value = '0'; compClearErrors(f);
    compOpen('Añadir competidor', 'Añadir competidor');
  };
  window.gbSeoCompToggle = function (id) {
    gbPost(ACTION('competidor_toggle'), { id: id }, function (j) {
      if (j && j.ok !== false) gbReload('#gb-seo-region');
    });
  };
  window.gbSeoCompDelete = function (id, nombre) {
    gbConfirm('Se eliminará el competidor <strong>' + nombre + '</strong> junto a TODO su historial de evolución.', function () {
      gbPost(ACTION('competidor_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) gbReload('#gb-seo-region');
      });
    }, { title: '¿Eliminar competidor?', okLabel: 'Sí, eliminar' });
  };

  document.addEventListener('click', function (e) {
    // Editar competidor (JSON en data-gb-comp-edit)
    var btn = e.target.closest ? e.target.closest('[data-gb-comp-edit]') : null;
    if (btn) {
      var c;
      try { c = JSON.parse(btn.getAttribute('data-gb-comp-edit')); } catch (err) { return; }
      var f = compForm(); if (!f) return;
      f.reset(); compClearErrors(f);
      f.querySelector('[name=id]').value = c.id;
      ['nombre', 'categoria_principal', 'rating', 'num_reviews', 'posts_mes', 'completitud', 'distancia_km', 'keywords'].forEach(function (name) {
        var el = f.querySelector('[name="' + name + '"]');
        if (el) el.value = c[name] === null || c[name] === undefined ? '' : c[name];
      });
      compOpen('Editar competidor', 'Guardar cambios');
      return;
    }
  });

  // ── Envío de los dos formularios (delegado: sobrevive a los swaps) ────────
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || (f.id !== 'gb-seo-kw-form' && f.id !== 'gb-seo-comp-form')) return;
    e.preventDefault();
    var esKw = f.id === 'gb-seo-kw-form';
    f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
    gbPost(ACTION(esKw ? 'keyword_save' : 'competidor_save'), new FormData(f), function (j) {
      if (j && j.errors) {
        Object.keys(j.errors).forEach(function (k) {
          var el = f.querySelector('[data-err-for="' + k + '"]');
          if (el) el.textContent = j.errors[k];
        });
        return;
      }
      if (j && j.ok !== false) {
        if (esKw) { f.classList.add('hidden'); } else { gbSeoCompClose(); }
        gbReload('#gb-seo-region');
      }
    });
  });

  // ── Selector de series de la gráfica de posiciones ────────────────────────
  document.addEventListener('change', function (e) {
    if (!e.target.matches || !e.target.matches('.gb-seo-kw-serie')) return;
    var chart = (window.__gbSeoCharts || {})['gb-seo-chart-rank'];
    if (!chart) return;
    var name = e.target.getAttribute('data-serie');
    try { e.target.checked ? chart.showSeries(name) : chart.hideSeries(name); } catch (err) {}
  });
})();
</script>
