<?php
/**
 * GOOGLE BUSINESS · Reseñas y preguntas (gb_reviews) — Sección 6.
 * Bandeja de reseñas de la ficha activa (gb_listing_selector) con tabs
 * Reseñas | Preguntas (&tab=):
 *  - Reseñas: KPIs (media con estrellas, total, % respondidas, tiempo medio de
 *    respuesta fecha→fecha_respuesta), filtros por estrellas (chips 1-5),
 *    respondida y rango de fechas + búsqueda en tiempo real (?partial=table),
 *    cards con avatar/estrellas/texto/respuesta, responder inline (textarea
 *    desplegable Alpine), borrador IA (review_ia_borrador — el usuario SIEMPRE
 *    aprueba/edita antes de enviar), respuesta automática solo si la ficha
 *    tiene modo_ia='auto' y rating>=4 (origen 'auto'), y reseñas 1-2★ sin
 *    ticket → [Crear ticket] (review_ticket, chip "Ticket #N").
 *  - Preguntas: lista Q&A (autor o badge FAQ), responder con borrador IA
 *    (pregunta_responder / pregunta_ia_borrador), publicar FAQ propia
 *    (pregunta_save, es_faq=1) y eliminar (pregunta_delete).
 * Export CSV/Excel/PDF vía reviews_export. Si gb_ai_disponible()===false se
 * ocultan los botones IA con hint «IA desactivada en Configuración».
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

$listing   = gb_listing_activo();
$listingId = $listing ? (int)$listing['id'] : 0;
$tab       = ($_GET['tab'] ?? '') === 'preguntas' ? 'preguntas' : 'resenas';
$iaOn      = gb_ai_disponible();
$esManual  = $listingId ? gb_listing_es_manual($listingId) : false;
$modoAuto  = $listing && ($listing['modo_ia'] ?? '') === 'auto';

$urlFn = fn(array $over = [], array $remove = []) => gb_qs(['partial' => 'table'] + $over, $remove);

// ── Sin fichas: estado vacío ────────────────────────────────────────────────
if (!$listing) {
    if ($partial) { echo '<div id="gb-reviews-region"></div>'; return; }
    echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();
    echo '<div data-module-root="google_bussines">';
    echo gb_page_header('message-square', 'Reseñas y preguntas', 'Gestiona las reseñas y preguntas de tus fichas de Google', gb_listing_selector('gb_reviews'));
    echo '<div class="bg-surface rounded-xl border border-slate-200 p-10 text-center">
            <i data-lucide="map-pin-off" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>
            <p class="text-sm text-secondary">Aún no hay ninguna ficha. Crea la primera desde <strong>Fichas</strong> para empezar a gestionar reseñas.</p>
          </div></div>';
    return;
}

// ── Recuentos para los tabs ──────────────────────────────────────────────────
$st = $pdo->prepare('SELECT COUNT(*) FROM gb_reviews WHERE listing_id = ?');
$st->execute([$listingId]);
$nReviews = (int)$st->fetchColumn();
$st = $pdo->prepare('SELECT COUNT(*) FROM gb_preguntas WHERE listing_id = ?');
$st->execute([$listingId]);
$nPreguntas = (int)$st->fetchColumn();

// ── Filtros comunes (q) + de reseñas ────────────────────────────────────────
$q         = trim((string)($_GET['q'] ?? ''));
$ratingGet = (int)($_GET['rating'] ?? 0);
$respGet   = (string)($_GET['resp'] ?? '');            // '' | '1' | '0'
$desdeGet  = trim((string)($_GET['desde'] ?? ''));
$hastaGet  = trim((string)($_GET['hasta'] ?? ''));

// ═════════════════════════════════════════════════════════════════════════════
// REGIÓN (partial=table): contenido según tab
// ═════════════════════════════════════════════════════════════════════════════
ob_start();

if ($tab === 'resenas') {
    // ── KPIs (siempre sobre TODAS las reseñas de la ficha) ──────────────────
    $st = $pdo->prepare('SELECT rating, respondida, fecha, fecha_respuesta FROM gb_reviews WHERE listing_id = ?');
    $st->execute([$listingId]);
    $allRev = $st->fetchAll(PDO::FETCH_ASSOC);
    $kTotal = count($allRev);
    $kResp  = 0; $sumRating = 0; $sumSeg = 0; $nSeg = 0;
    foreach ($allRev as $r0) {
        $sumRating += (int)$r0['rating'];
        if ((int)$r0['respondida'] === 1) $kResp++;
        if (!empty($r0['fecha']) && !empty($r0['fecha_respuesta'])) {
            $t1 = strtotime((string)$r0['fecha']); $t2 = strtotime((string)$r0['fecha_respuesta']);
            if ($t1 && $t2 && $t2 >= $t1) { $sumSeg += $t2 - $t1; $nSeg++; }
        }
    }
    $kMedia   = $kTotal ? $sumRating / $kTotal : 0;
    $kPctResp = $kTotal ? (int)round($kResp * 100 / $kTotal) : 0;
    if ($nSeg) {
        $avgH = ($sumSeg / $nSeg) / 3600;
        $kTiempo = $avgH < 24 ? number_format($avgH, 1, ',', '.') . ' h' : number_format($avgH / 24, 1, ',', '.') . ' días';
    } else {
        $kTiempo = '—';
    }

    // ── Filtros → WHERE + chips ─────────────────────────────────────────────
    $where = 'r.listing_id = ?'; $params = [$listingId]; $chips = [];
    if ($q !== '') {
        $where .= ' AND (r.autor LIKE ? OR r.texto LIKE ? OR r.respuesta LIKE ?)';
        array_push($params, "%$q%", "%$q%", "%$q%");
        $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
    }
    if ($ratingGet >= 1 && $ratingGet <= 5) {
        $where .= ' AND r.rating = ?'; $params[] = $ratingGet;
        $chips[] = ['k' => 'rating', 'label' => 'Estrellas: ' . $ratingGet . '★'];
    }
    if ($respGet === '1' || $respGet === '0') {
        $where .= ' AND r.respondida = ?'; $params[] = (int)$respGet;
        $chips[] = ['k' => 'resp', 'label' => $respGet === '1' ? 'Respondidas' : 'Sin responder'];
    }
    if ($desdeGet !== '') {
        $where .= ' AND r.fecha >= ?'; $params[] = $desdeGet . ' 00:00:00';
        $chips[] = ['k' => 'desde', 'label' => 'Desde ' . gb_date_es($desdeGet)];
    }
    if ($hastaGet !== '') {
        $where .= ' AND r.fecha <= ?'; $params[] = $hastaGet . ' 23:59:59';
        $chips[] = ['k' => 'hasta', 'label' => 'Hasta ' . gb_date_es($hastaGet)];
    }

    $countSt = $pdo->prepare("SELECT COUNT(*) FROM gb_reviews r WHERE $where");
    $countSt->execute($params);
    $total = (int)$countSt->fetchColumn();
    $perPage = gb_per_page();
    [$page, $lastPage, $offset] = gb_paginate($total, $perPage);
    $st = $pdo->prepare("SELECT r.* FROM gb_reviews r WHERE $where ORDER BY r.respondida ASC, r.fecha DESC, r.id DESC LIMIT $perPage OFFSET $offset");
    $st->execute($params);
    $reviews = $st->fetchAll(PDO::FETCH_ASSOC);

    // Distribución por estrellas (para los chips 1-5 con recuento)
    $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    $st = $pdo->prepare('SELECT rating, COUNT(*) n FROM gb_reviews WHERE listing_id = ? GROUP BY rating');
    $st->execute([$listingId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r0) {
        $rk = (int)$r0['rating'];
        if (isset($dist[$rk])) $dist[$rk] = (int)$r0['n'];
    }
    ?>
<div id="gb-reviews-region" data-url="<?= s($urlFn()) ?>">
  <?= gb_kpis([
      ['label' => 'Valoración media', 'value' => gb_stars($kMedia) . ' <span class="text-[15px] align-middle ml-1">' . number_format($kMedia, 1, ',', '.') . '</span>', 'color' => 'amber', 'icon' => 'star'],
      ['label' => 'Reseñas totales', 'value' => gb_num($kTotal), 'color' => 'indigo', 'icon' => 'message-square', 'url' => $urlFn(['p' => 1], ['rating', 'resp', 'desde', 'hasta'])],
      ['label' => '% respondidas', 'value' => $kPctResp . '%', 'color' => $kPctResp >= 80 ? 'emerald' : ($kPctResp >= 50 ? 'amber' : 'red'), 'icon' => 'reply', 'sub' => ($kTotal - $kResp) . ' sin responder', 'url' => $urlFn(['resp' => '0', 'p' => 1], [])],
      ['label' => 'Tiempo medio de respuesta', 'value' => $kTiempo, 'color' => 'sky', 'icon' => 'timer', 'sub' => 'desde la reseña hasta tu respuesta'],
  ], '#gb-reviews-region', 'outerHTML') ?>

  <!-- Chips de estrellas 1-5 -->
  <div class="flex flex-wrap items-center gap-1.5 mb-3">
    <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mr-1">Estrellas:</span>
    <a href="#" hx-get="<?= s($urlFn(['p' => 1], ['rating'])) ?>" hx-target="#gb-reviews-region" hx-swap="outerHTML"
       class="<?= s(ui_selectable_classes('chip')) ?>" <?= ui_selected_attribute($ratingGet === 0, 'data') ?>>Todas</a>
    <?php for ($stars = 5; $stars >= 1; $stars--): $on = $ratingGet === $stars; ?>
    <a href="#" hx-get="<?= s($urlFn(['rating' => $stars, 'p' => 1], [])) ?>" hx-target="#gb-reviews-region" hx-swap="outerHTML"
       class="<?= s(ui_selectable_classes('chip')) ?>" <?= ui_selected_attribute($on, 'data') ?>>
      <?= $stars ?><i data-lucide="star" class="w-3 h-3 <?= $on ? 'fill-white' : '' ?>"></i>
      <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>"><?= $dist[$stars] ?></span>
    </a>
    <?php endfor; ?>
  </div>

  <?= gb_chips($chips, $urlFn, '#gb-reviews-region', 'router.php?view=gb_reviews&listing_id=' . $listingId) ?>

  <?php if (!$reviews): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-10 text-center">
    <i data-lucide="search-x" class="w-7 h-7 mx-auto mb-2 text-slate-300"></i>
    <p class="text-sm text-secondary">No hay reseñas que coincidan con los filtros.</p>
  </div>
  <?php else: ?>
  <div class="space-y-3">
    <?php foreach ($reviews as $rv):
        $rid       = (int)$rv['id'];
        $rRating   = (int)$rv['rating'];
        $respondida = (int)$rv['respondida'] === 1;
        $autor     = trim((string)($rv['autor'] ?? '')) ?: 'Anónimo';
        $negativa  = $rRating <= 2;
        $origenLbl = ['manual' => 'Manual', 'ia' => 'Con IA', 'auto' => 'Automática'][(string)$rv['origen_respuesta']] ?? null; ?>
    <div class="bg-surface rounded-xl border <?= $negativa && !$respondida ? 'border-red-200' : 'border-slate-200' ?> p-4" x-data="{ open: false }">
      <div class="flex flex-wrap items-start gap-3">
        <?= gb_avatar($autor, 'w-9 h-9') ?>
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-2">
            <p class="text-[13.5px] font-semibold text-primary"><?= s($autor) ?></p>
            <?= gb_stars($rRating) ?>
            <span class="text-[11.5px] text-secondary" title="<?= s(gb_datetime_es($rv['fecha'])) ?>"><?= s(gb_date_es($rv['fecha'])) ?> · <?= s(gb_ago($rv['fecha'])) ?></span>
            <?php if ($respondida): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="check" class="w-3 h-3"></i>Respondida<?= $origenLbl ? ' · ' . s($origenLbl) : '' ?></span>
            <?php else: ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="clock" class="w-3 h-3"></i>Pendiente</span>
            <?php endif; ?>
            <?php if (!empty($rv['ticket_id'])): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('special', 'soft', 'sm'), ENT_QUOTES) ?>" title="Incidencia abierta en el CRM a partir de esta reseña"><i data-lucide="ticket" class="w-3 h-3"></i>Ticket #<?= (int)$rv['ticket_id'] ?></span>
            <?php endif; ?>
          </div>
          <?php if (trim((string)$rv['texto']) !== ''): ?>
          <p class="text-[13px] text-slate-700 mt-1.5 leading-snug whitespace-pre-line"><?= s((string)$rv['texto']) ?></p>
          <?php else: ?>
          <p class="text-[12px] text-slate-400 italic mt-1.5">Reseña sin texto (solo valoración).</p>
          <?php endif; ?>

          <?php if ($respondida && trim((string)$rv['respuesta']) !== ''): ?>
          <div class="mt-2.5 pl-3 border-l-2 border-indigo-200 bg-indigo-50/40 rounded-r-lg py-2 pr-3">
            <p class="text-[10.5px] font-semibold uppercase tracking-wide text-indigo-500 mb-0.5">Tu respuesta · <?= s(gb_date_es($rv['fecha_respuesta'])) ?></p>
            <p class="text-[12.5px] text-slate-700 leading-snug whitespace-pre-line"><?= s((string)$rv['respuesta']) ?></p>
          </div>
          <?php endif; ?>

          <!-- Panel de respuesta inline (desplegable Alpine) -->
          <div x-show="open" x-cloak x-transition class="mt-3">
            <input type="hidden" id="gb-rev-origen-<?= $rid ?>" value="manual">
            <label class="sr-only" for="gb-rev-txt-<?= $rid ?>">Respuesta pública a <?= s($autor) ?></label>
            <textarea id="gb-rev-txt-<?= $rid ?>" rows="3" maxlength="4000"
                      placeholder="Escribe tu respuesta pública a <?= s($autor) ?>…"
                      class="<?= s(ui_field_classes('textarea', 'sm')) ?>"><?= s((string)($rv['respuesta'] ?? '')) ?></textarea>
            <div class="flex flex-wrap items-center gap-2 mt-1.5">
              <button type="button" onclick="gbRevResponder(<?= $rid ?>)"
                      class="<?= s(ui_button_classes('primary', 'sm')) ?>">
                <i data-lucide="send" class="w-3.5 h-3.5"></i><?= $respondida ? 'Actualizar respuesta' : 'Publicar respuesta' ?></button>
              <?php if ($iaOn): ?>
              <button type="button" onclick="gbRevIA(<?= $rid ?>, this)"
                      class="<?= s(ui_button_classes('secondary', 'sm')) ?>"
                      title="Genera un borrador con IA — revísalo y edítalo antes de publicar">
                ✨ Borrador IA</button>
              <?php endif; ?>
              <button type="button" @click="open = false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
              <span class="text-[10.5px] text-slate-400">Tú apruebas el texto final antes de publicarlo.</span>
            </div>
          </div>
        </div>

        <!-- Acciones de la card -->
        <div class="flex flex-col items-end gap-1.5 shrink-0">
          <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="gb-rev-txt-<?= $rid ?>"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
            <i data-lucide="<?= $respondida ? 'pencil' : 'reply' ?>" class="w-3.5 h-3.5"></i><?= $respondida ? 'Editar respuesta' : 'Responder' ?></button>
          <?php if ($iaOn && $modoAuto && $rRating >= 4 && !$respondida): ?>
          <button type="button" onclick="gbRevAuto(<?= $rid ?>)"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?>"
                  title="La ficha está en modo IA automático: genera y publica la respuesta directamente (solo reseñas 4-5★)">
            <i data-lucide="zap" class="w-3.5 h-3.5"></i>Responder automático</button>
          <?php endif; ?>
          <?php if ($negativa && empty($rv['ticket_id'])): ?>
          <button type="button" onclick="gbRevTicket(<?= $rid ?>, <?= s(json_encode($autor, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>)"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?>"
                  title="Abrir una incidencia en el CRM para hacer seguimiento de esta reseña negativa">
            <i data-lucide="ticket-plus" class="w-3.5 h-3.5"></i>Crear ticket</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="bg-surface rounded-xl border border-slate-200 mt-3 overflow-hidden">
    <?= gb_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gb-reviews-region', 'reseñas') ?>
  </div>
  <?php endif; ?>
</div>
<?php
} else {
    // ═══ TAB PREGUNTAS ══════════════════════════════════════════════════════
    $where = 'p.listing_id = ?'; $params = [$listingId]; $chips = [];
    if ($q !== '') {
        $where .= ' AND (p.autor LIKE ? OR p.pregunta LIKE ? OR p.respuesta LIKE ?)';
        array_push($params, "%$q%", "%$q%", "%$q%");
        $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
    }
    $tipoGet = (string)($_GET['tipo'] ?? '');           // '' | 'faq' | 'usuarios' | 'pendientes'
    if ($tipoGet === 'faq')        { $where .= ' AND p.es_faq = 1'; $chips[] = ['k' => 'tipo', 'label' => 'Solo FAQ propias']; }
    if ($tipoGet === 'usuarios')   { $where .= ' AND p.es_faq = 0'; $chips[] = ['k' => 'tipo', 'label' => 'De usuarios']; }
    if ($tipoGet === 'pendientes') { $where .= " AND (p.respuesta IS NULL OR p.respuesta = '')"; $chips[] = ['k' => 'tipo', 'label' => 'Sin responder']; }

    $st = $pdo->prepare("SELECT p.* FROM gb_preguntas p WHERE $where
                         ORDER BY (CASE WHEN p.respuesta IS NULL OR p.respuesta = '' THEN 0 ELSE 1 END) ASC, p.fecha DESC, p.id DESC");
    $st->execute($params);
    $preguntas = $st->fetchAll(PDO::FETCH_ASSOC);

    $st = $pdo->prepare("SELECT COUNT(*) FROM gb_preguntas WHERE listing_id = ? AND (respuesta IS NULL OR respuesta = '')");
    $st->execute([$listingId]);
    $nPend = (int)$st->fetchColumn();
    ?>
<div id="gb-reviews-region" data-url="<?= s($urlFn()) ?>">
  <div class="flex flex-wrap items-center gap-1.5 mb-3">
    <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mr-1">Mostrar:</span>
    <?php foreach (['' => 'Todas', 'pendientes' => 'Sin responder (' . $nPend . ')', 'usuarios' => 'De usuarios', 'faq' => 'FAQ propias'] as $tk => $tl): $on = $tipoGet === $tk; ?>
    <a href="#" hx-get="<?= s($tk === '' ? $urlFn(['p' => 1], ['tipo']) : $urlFn(['tipo' => $tk, 'p' => 1], [])) ?>" hx-target="#gb-reviews-region" hx-swap="outerHTML"
       class="<?= s(ui_selectable_classes('chip')) ?>" <?= ui_selected_attribute($on, 'data') ?>><?= s($tl) ?></a>
    <?php endforeach; ?>
  </div>

  <?= gb_chips($chips, $urlFn, '#gb-reviews-region', 'router.php?view=gb_reviews&listing_id=' . $listingId . '&tab=preguntas') ?>

  <?php if (!$preguntas): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-10 text-center">
    <i data-lucide="message-circle-question" class="w-7 h-7 mx-auto mb-2 text-slate-300"></i>
    <p class="text-sm text-secondary">No hay preguntas que coincidan. Publica una FAQ propia con el botón <strong>Publicar FAQ</strong>.</p>
  </div>
  <?php else: ?>
  <div class="space-y-3">
    <?php foreach ($preguntas as $pg):
        $pid     = (int)$pg['id'];
        $esFaq   = (int)$pg['es_faq'] === 1;
        $pAutor  = trim((string)($pg['autor'] ?? ''));
        $pResp   = trim((string)($pg['respuesta'] ?? ''));
        $pendiente = $pResp === '';
        $resumen = mb_strlen((string)$pg['pregunta']) > 60 ? mb_substr((string)$pg['pregunta'], 0, 60) . '…' : (string)$pg['pregunta']; ?>
    <div class="bg-surface rounded-xl border <?= $pendiente && !$esFaq ? 'border-amber-200' : 'border-slate-200' ?> p-4" x-data="{ open: false }">
      <div class="flex flex-wrap items-start gap-3">
        <?php if ($esFaq): ?>
        <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?> w-9 h-9 justify-center shrink-0" title="FAQ publicada por el negocio"><i data-lucide="badge-help" class="w-4.5 h-4.5" style="width:18px;height:18px"></i></span>
        <?php else: ?>
        <?= gb_avatar($pAutor !== '' ? $pAutor : 'Usuario', 'w-9 h-9') ?>
        <?php endif; ?>
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-2">
            <?php if ($esFaq): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="badge-help" class="w-3 h-3"></i>FAQ del negocio</span>
            <?php else: ?>
            <p class="text-[13.5px] font-semibold text-primary"><?= s($pAutor !== '' ? $pAutor : 'Usuario de Google') ?></p>
            <?php endif; ?>
            <span class="text-[11.5px] text-secondary"><?= s(gb_date_es($pg['fecha'])) ?></span>
            <?php if ($pendiente): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="clock" class="w-3 h-3"></i>Sin responder</span>
            <?php endif; ?>
          </div>
          <p class="text-[13px] font-medium text-slate-800 mt-1.5 leading-snug"><?= s((string)$pg['pregunta']) ?></p>

          <?php if (!$pendiente): ?>
          <div class="mt-2.5 pl-3 border-l-2 border-emerald-200 bg-emerald-50/40 rounded-r-lg py-2 pr-3">
            <p class="text-[10.5px] font-semibold uppercase tracking-wide text-emerald-600 mb-0.5">Respuesta<?= !empty($pg['fecha_respuesta']) ? ' · ' . s(gb_date_es($pg['fecha_respuesta'])) : '' ?></p>
            <p class="text-[12.5px] text-slate-700 leading-snug whitespace-pre-line"><?= s($pResp) ?></p>
          </div>
          <?php endif; ?>

          <!-- Panel responder (desplegable Alpine) -->
          <div x-show="open" x-cloak x-transition class="mt-3">
            <input type="hidden" id="gb-preg-origen-<?= $pid ?>" value="manual">
            <label class="sr-only" for="gb-preg-txt-<?= $pid ?>">Respuesta pública a esta pregunta</label>
            <textarea id="gb-preg-txt-<?= $pid ?>" rows="3" maxlength="4000" placeholder="Escribe la respuesta pública…"
                      class="<?= s(ui_field_classes('textarea', 'sm')) ?>"><?= s($pResp) ?></textarea>
            <div class="flex flex-wrap items-center gap-2 mt-1.5">
              <button type="button" onclick="gbPregResponder(<?= $pid ?>)"
                      class="<?= s(ui_button_classes('primary', 'sm')) ?>">
                <i data-lucide="send" class="w-3.5 h-3.5"></i><?= $pendiente ? 'Publicar respuesta' : 'Actualizar respuesta' ?></button>
              <?php if ($iaOn): ?>
              <button type="button" onclick="gbPregIA(<?= $pid ?>, this)"
                      class="<?= s(ui_button_classes('secondary', 'sm')) ?>"
                      title="Genera un borrador con IA — revísalo y edítalo antes de publicar">✨ Borrador IA</button>
              <?php endif; ?>
              <button type="button" @click="open = false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
            </div>
          </div>
        </div>
        <div class="flex flex-col items-end gap-1.5 shrink-0">
          <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="gb-preg-txt-<?= $pid ?>"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
            <i data-lucide="<?= $pendiente ? 'reply' : 'pencil' ?>" class="w-3.5 h-3.5"></i><?= $pendiente ? 'Responder' : 'Editar' ?></button>
          <button type="button" onclick="gbPregDelete(<?= $pid ?>, <?= s(json_encode($resumen, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>)"
                  class="<?= s(ui_button_classes('danger', 'sm')) ?>">
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar</button>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php
}
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo gb_flash_toast($flash) . gb_saved_toast();

// Filtros actuales → hidden del menú Exportar (reviews_export)
$filtrosExport = ['listing_id' => $listingId];
foreach (['q', 'rating', 'resp', 'desde', 'hasta'] as $fk) {
    if (($v = trim((string)($_GET[$fk] ?? ''))) !== '') $filtrosExport[$fk] = $v;
}
$headerBtns = gb_listing_selector('gb_reviews');
if ($tab === 'preguntas') {
    $headerBtns .= '<button type="button" onclick="gbFaqOpen()" class="' . s(ui_button_classes('primary', 'sm')) . '">
                      <i data-lucide="badge-help" class="w-3.5 h-3.5"></i>Publicar FAQ</button>';
}
$headerBtns .= gb_export_menu('router.php?view=gb_reviews&action=reviews_export', $filtrosExport);
?>
<div data-module-root="google_bussines">
  <style>[x-cloak]{display:none !important}</style>
  <?php
  echo gb_page_header('message-square', 'Reseñas y preguntas',
      'Bandeja de reseñas y preguntas de «' . s((string)$listing['nombre']) . '» — responde, genera borradores con IA y convierte reseñas negativas en tickets',
      $headerBtns);

  echo gb_tabs([
      'resenas'   => ['label' => 'Reseñas',   'icon' => 'star',              'count' => $nReviews,   'url' => 'router.php?view=gb_reviews&listing_id=' . $listingId],
      'preguntas' => ['label' => 'Preguntas', 'icon' => 'message-circle-question', 'count' => $nPreguntas, 'url' => 'router.php?view=gb_reviews&listing_id=' . $listingId . '&tab=preguntas'],
  ], $tab);

  if (!$iaOn): ?>
  <div class="flex items-center gap-2 mb-3 px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-[12px] text-secondary">
    <i data-lucide="sparkles" class="w-3.5 h-3.5 text-slate-400"></i>
    IA desactivada en Configuración — los borradores y respuestas automáticas no están disponibles.
  </div>
  <?php endif;

  if ($esManual): ?>
  <div class="flex items-center gap-2 mb-3 px-3 py-2 rounded-lg border border-sky-200 bg-sky-50 text-[12px] text-sky-700">
    <i data-lucide="hand" class="w-3.5 h-3.5"></i>
    Ficha de conexión <strong>manual</strong>: cada respuesta guardada se añade también a <strong>Tareas pendientes</strong> para publicarla a mano en Google.
  </div>
  <?php endif; ?>

  <!-- Búsqueda + filtros (FUERA de la región: no pierde el foco) -->
  <form id="gb-reviews-filters" hx-get="router.php?view=gb_reviews" hx-target="#gb-reviews-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="gb_reviews">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="tab" value="<?= s($tab) ?>">
    <input type="hidden" name="listing_id" value="<?= $listingId ?>">
    <?php if ($tab === 'resenas' && $ratingGet >= 1 && $ratingGet <= 5): ?><input type="hidden" name="rating" value="<?= $ratingGet ?>"><?php endif; ?>
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <label for="gb-reviews-query" class="sr-only">Buscar reseñas y preguntas</label>
      <input id="gb-reviews-query" type="search" name="q" value="<?= s($q) ?>" placeholder="<?= $tab === 'resenas' ? 'Buscar por autor, texto o respuesta…' : 'Buscar en preguntas y respuestas…' ?>"
             class="<?= s(ui_field_classes('text', 'sm')) ?> pl-9">
    </div>
    <?php if ($tab === 'resenas'): ?>
    <select id="gb-reviews-response-filter" name="resp" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Estado: todas</option>
      <option value="0" <?= $respGet === '0' ? 'selected' : '' ?>>Sin responder</option>
      <option value="1" <?= $respGet === '1' ? 'selected' : '' ?>>Respondidas</option>
    </select>
    <label for="gb-reviews-from" class="<?= s(ui_field_label_classes('sm')) ?> inline-flex items-center gap-1.5">Desde
      <input id="gb-reviews-from" type="date" name="desde" value="<?= s($desdeGet) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>"></label>
    <label for="gb-reviews-to" class="<?= s(ui_field_label_classes('sm')) ?> inline-flex items-center gap-1.5">Hasta
      <input id="gb-reviews-to" type="date" name="hasta" value="<?= s($hastaGet) ?>" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?>"></label>
    <?php endif; ?>
  </form>

  <?= $regionHtml ?>

  <!-- ── Modal "Publicar FAQ propia" ─────────────────────────────────────── -->
  <div id="gb-faq-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide"
       hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gb-faq-title" tabindex="-1"
             data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <div>
          <h3 id="gb-faq-title" class="text-xl font-display font-bold text-primary flex items-center gap-2">
          <span class="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center">
            <i data-lucide="badge-help" class="w-4 h-4 text-indigo-600"></i></span>
          Publicar pregunta frecuente</h3>
        </div>
        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">&times;</button>
      </header>
      <form id="gb-faq-form" class="core-pines-modal__form" autocomplete="off">
        <div class="core-pines-modal__body space-y-3.5">
        <input type="hidden" name="listing_id" value="<?= $listingId ?>">
        <p class="text-[11.5px] text-secondary -mt-1">Las FAQ las publica el propio negocio en su ficha de Google: pregunta y respuesta se muestran juntas a los clientes.</p>
        <div>
          <label for="gb-faq-question" class="<?= s(ui_field_label_classes()) ?>">Pregunta <span aria-hidden="true">*</span></label>
          <input id="gb-faq-question" type="text" name="pregunta" maxlength="300" required placeholder="p. ej. ¿Hace falta cita previa?" aria-describedby="gb-faq-question-error" class="<?= s(ui_field_classes('text', 'sm')) ?>">
          <p id="gb-faq-question-error" data-err-for="pregunta" class="text-[11px] text-red-600 mt-1"></p>
        </div>
        <div>
          <label for="gb-faq-answer" class="<?= s(ui_field_label_classes()) ?>">Respuesta <span aria-hidden="true">*</span></label>
          <textarea id="gb-faq-answer" name="respuesta" rows="3" maxlength="4000" required placeholder="Respuesta pública del negocio…" aria-describedby="gb-faq-answer-error" class="<?= s(ui_field_classes('textarea', 'sm')) ?>"></textarea>
          <p id="gb-faq-answer-error" data-err-for="respuesta" class="text-[11px] text-red-600 mt-1"></p>
        </div>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">
            <i data-lucide="upload" class="w-3.5 h-3.5"></i>Publicar FAQ</button>
        </div>
      </form>
    </section>
    </div>
  </div>
</div>

<?= gb_shared_js() ?>
<script data-fragment-script="gb-reviews">
(function () {
  var moduleRoot = document.querySelector('[data-module-root="google_bussines"]');
  if (moduleRoot && window.CorePines && typeof window.CorePines.mountModals === 'function') {
    window.CorePines.mountModals(moduleRoot);
  }
  if (moduleRoot && window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
    window.CoreSelect.mount(moduleRoot);
  }
  if (window.__gbReviewsInit) return;
  window.__gbReviewsInit = true;

  var ACTION = function (a) { return 'router.php?view=gb_reviews&action=' + a; };

  function fill(prefix, id, j) {
    if (!j || j.ok === false || !j.texto) return;
    var t = document.getElementById('gb-' + prefix + '-txt-' + id);
    if (t) t.value = j.texto;
    var o = document.getElementById('gb-' + prefix + '-origen-' + id);
    if (o) o.value = 'ia';
  }
  function busy(btn, on) {
    if (!btn) return;
    btn.disabled = on;
    btn.classList.toggle('opacity-60', on);
  }
  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function (char) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char];
    });
  }

  window.gbFaqOpen = function () {
    if (window.CorePines && typeof window.CorePines.openModal === 'function') {
      window.CorePines.openModal('gb-faq-modal', { initialFocus: '[name="pregunta"]' });
    }
  };

  // ── Reseñas ────────────────────────────────────────────────────────────────
  window.gbRevIA = function (id, btn) {
    busy(btn, true);
    gbPost(ACTION('review_ia_borrador'), { id: id }, function (j) {
      busy(btn, false);
      fill('rev', id, j);
    });
  };
  window.gbRevResponder = function (id) {
    var t = document.getElementById('gb-rev-txt-' + id);
    var texto = t ? t.value.trim() : '';
    if (!texto) { gbToast('Escribe la respuesta antes de publicarla.', 'error'); return; }
    var o = document.getElementById('gb-rev-origen-' + id);
    gbPost(ACTION('review_responder'), { id: id, respuesta: texto, origen: o ? o.value : 'manual' }, function (j) {
      if (j && j.ok !== false) gbReload('#gb-reviews-region');
    });
  };
  window.gbRevAuto = function (id) {
    gbPost(ACTION('review_responder'), { id: id, auto: 1 }, function (j) {
      if (j && j.ok !== false) gbReload('#gb-reviews-region');
    });
  };
  window.gbRevTicket = function (id, autor) {
    gbConfirm('Se abrirá una incidencia en el CRM a partir de la reseña de <strong>' + escapeHtml(autor) + '</strong> para hacer seguimiento interno.', function () {
      gbPost(ACTION('review_ticket'), { id: id }, function (j) {
        if (j && j.ok !== false) gbReload('#gb-reviews-region');
      });
    }, { title: '¿Crear ticket de la reseña?', okLabel: 'Sí, crear ticket', danger: false });
  };

  // ── Preguntas ──────────────────────────────────────────────────────────────
  window.gbPregIA = function (id, btn) {
    busy(btn, true);
    gbPost(ACTION('pregunta_ia_borrador'), { id: id }, function (j) {
      busy(btn, false);
      fill('preg', id, j);
    });
  };
  window.gbPregResponder = function (id) {
    var t = document.getElementById('gb-preg-txt-' + id);
    var texto = t ? t.value.trim() : '';
    if (!texto) { gbToast('Escribe la respuesta antes de publicarla.', 'error'); return; }
    var o = document.getElementById('gb-preg-origen-' + id);
    gbPost(ACTION('pregunta_responder'), { id: id, respuesta: texto, origen: o ? o.value : 'manual' }, function (j) {
      if (j && j.ok !== false) gbReload('#gb-reviews-region');
    });
  };
  window.gbPregDelete = function (id, resumen) {
    gbConfirm('Se eliminará definitivamente la pregunta <strong>«' + escapeHtml(resumen) + '»</strong> y su respuesta.', function () {
      gbPost(ACTION('pregunta_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) gbReload('#gb-reviews-region');
      });
    }, { title: '¿Eliminar pregunta?', okLabel: 'Sí, eliminar' });
  };

  // Alta de FAQ propia (modal)
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || f.id !== 'gb-faq-form') return;
    e.preventDefault();
    f.querySelectorAll('[data-err-for]').forEach(function (el) {
      el.textContent = '';
      var field = f.elements.namedItem(el.getAttribute('data-err-for'));
      if (field && field.removeAttribute) field.removeAttribute('aria-invalid');
    });
    gbPost(ACTION('pregunta_save'), new FormData(f), function (j) {
      if (j && j.errors) {
        Object.keys(j.errors).forEach(function (k) {
          var el = f.querySelector('[data-err-for="' + k + '"]');
          var field = f.elements.namedItem(k);
          if (el) el.textContent = j.errors[k];
          if (field && field.setAttribute) field.setAttribute('aria-invalid', 'true');
        });
        return;
      }
      if (j && j.ok !== false) {
        f.reset();
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
          window.CorePines.closeModal('gb-faq-modal');
        }
        gbReload('#gb-reviews-region');
      }
    });
  });
})();
</script>
