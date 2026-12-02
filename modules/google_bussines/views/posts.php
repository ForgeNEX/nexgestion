<?php
/**
 * GOOGLE BUSINESS · Publicaciones (gb_posts) — Sección 4.
 * Gestor de publicaciones de la ficha activa (gb_listing_selector) con toggle
 * lista ⇄ calendario (Alpine + localStorage):
 *  - Lista: KPIs por estado, filtros tipo/estado + búsqueda en tiempo real
 *    (?partial=table sobre #gb-posts-region), tabla con miniatura, tipo (chip),
 *    título, botón CTA, fechas y estado; acciones publicar / editar / duplicar /
 *    eliminar.
 *  - Calendario mensual propio (grid PHP 7×5-6, navegación &mes=YYYY-MM):
 *    pastillas por día según fecha_programada/fecha_publicado con color por
 *    estado; clic en pastilla → modal de edición; «+» en el día → nuevo post
 *    programado ese día.
 *  - Editor en modal grande: tipo (tarjetas), título, texto (contador 1500),
 *    imagen (subir · elegir de gb_fotos · generar con IA → SVG registrado en
 *    gb_fotos para poder servir la miniatura vía foto_ver), botón CTA + URL,
 *    rango de fechas (oferta/evento), programación (fecha+hora) y «Aplicar a
 *    varias fichas» (post_multi → clones con grupo_uuid común). ✨IA rellena el
 *    texto (post_ia_texto). Si gb_ai_disponible()===false se ocultan los
 *    botones IA con hint.
 *  - Publicador simulado al cargar la vista: los posts 'programado' con
 *    fecha_programada vencida pasan a 'publicado' (+ historial 'post' +
 *    refresco de completitud) — en producción lo dispara el cron del core.
 * Export CSV/Excel/PDF vía posts_export (calendario por rango).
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

$tipos   = gb_tipos_post();
$estados = gb_estados_post();
$botones = gb_botones_post();

// ── Publicador simulado (job ligero al cargar la vista) ─────────────────────
// Posts programados cuya fecha ya venció → publicados, con historial y
// completitud. Determinista y global (todas las fichas), igual que haría el cron.
$autoPublicados = 0;
try {
    $nowStr = date('Y-m-d H:i:s');
    $st = $pdo->prepare("SELECT * FROM gb_posts WHERE estado = 'programado'
                          AND fecha_programada IS NOT NULL AND fecha_programada <> ''
                          AND fecha_programada <= ?");
    $st->execute([$nowStr]);
    $vencidos = $st->fetchAll(PDO::FETCH_ASSOC);
    if ($vencidos) {
        $upd = $pdo->prepare('UPDATE gb_posts SET estado = ?, fecha_publicado = ?, error_msg = NULL, updated_at = ? WHERE id = ?');
        $tocadas = [];
        foreach ($vencidos as $vp) {
            $fPub = (string)$vp['fecha_programada'] <= $nowStr ? (string)$vp['fecha_programada'] : $nowStr;
            $upd->execute(['publicado', $fPub, $nowStr, (int)$vp['id']]);
            gb_historial_log((int)$vp['listing_id'], 'post', 'Publicación automática',
                'programado', 'publicado — «' . (string)$vp['titulo'] . '»');
            $tocadas[(int)$vp['listing_id']] = true;
            $autoPublicados++;
        }
        foreach (array_keys($tocadas) as $tl) gb_completitud_refresh($tl);
    }
} catch (Throwable $e) { error_log('[gb_posts publicador] ' . $e->getMessage()); }

$listing   = gb_listing_activo();
$listingId = $listing ? (int)$listing['id'] : 0;
$iaOn      = gb_ai_disponible();
$esManual  = $listingId ? gb_listing_es_manual($listingId) : false;
$fichas    = gb_listings_activos();

$urlFn = fn(array $over = [], array $remove = []) => gb_qs(['partial' => 'table'] + $over, $remove);

// ── Sin fichas: estado vacío ─────────────────────────────────────────────────
if (!$listing) {
    if ($partial) { echo '<div id="gb-posts-region"></div>'; return; }
    echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();
    echo '<div data-module-root="google_bussines">';
    echo gb_page_header('megaphone', 'Publicaciones', 'Planifica y publica novedades, ofertas y eventos en tus fichas de Google', gb_listing_selector('gb_posts'));
    echo '<div class="bg-surface rounded-xl border border-slate-200 p-10 text-center">
            <i data-lucide="map-pin-off" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>
            <p class="text-sm text-secondary">Aún no hay ninguna ficha. Crea la primera desde <strong>Fichas</strong> para empezar a publicar.</p>
          </div></div>';
    return;
}

// ── Miniatura de la imagen de un post ────────────────────────────────────────
// Preferimos servirla vía foto_ver (si el path está registrado en gb_fotos:
// subidas, elegidas de la galería o generadas por IA); si no, los SVG pequeños
// se incrustan como data-URL (portables sin exponer rutas de disco).
$fotoIdPorPath = [];
try {
    foreach ($pdo->query('SELECT id, path FROM gb_fotos')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $f0) {
        $fotoIdPorPath[(string)$f0['path']] = (int)$f0['id'];
    }
} catch (Throwable $e) { /* sin fotos aún */ }
$gbPostImgSrc = function (?string $path) use ($fotoIdPorPath): string {
    $path = (string)$path;
    if ($path === '') return '';
    if (isset($fotoIdPorPath[$path])) return gb_foto_url($fotoIdPorPath[$path]);
    $abs = gb_storage_path($path);
    if ($abs !== null && strtolower(pathinfo($abs, PATHINFO_EXTENSION)) === 'svg' && filesize($abs) < 120000) {
        return 'data:image/svg+xml;base64,' . base64_encode((string)file_get_contents($abs));
    }
    return '';
};

// ── Mes del calendario (&mes=YYYY-MM) ────────────────────────────────────────
$mes = trim((string)($_GET['mes'] ?? ''));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) $mes = date('Y-m');
$mesIni = $mes . '-01';
$mesTs  = strtotime($mesIni . ' 00:00:00');
$mesAnt = date('Y-m', strtotime('-1 month', $mesTs));
$mesSig = date('Y-m', strtotime('+1 month', $mesTs));

// ── Filtros de la lista → WHERE + chips ──────────────────────────────────────
$q = trim((string)($_GET['q'] ?? ''));
$where = 'p.listing_id = ?'; $params = [$listingId]; $chips = [];
if ($q !== '') {
    $where .= ' AND (p.titulo LIKE ? OR p.texto LIKE ?)';
    array_push($params, "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$tipoGet = trim((string)($_GET['tipo'] ?? ''));
if ($tipoGet !== '' && isset($tipos[$tipoGet])) {
    $where .= ' AND p.tipo = ?'; $params[] = $tipoGet;
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . $tipos[$tipoGet]['label']];
}
$estadoGet = trim((string)($_GET['estado'] ?? ''));
if ($estadoGet !== '' && isset($estados[$estadoGet])) {
    $where .= ' AND p.estado = ?'; $params[] = $estadoGet;
    $chips[] = ['k' => 'estado', 'label' => 'Estado: ' . $estados[$estadoGet]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gb_sort(['titulo', 'tipo', 'estado', 'fecha'], 'fecha', 'desc');
$fechaExpr = "COALESCE(NULLIF(p.fecha_publicado, ''), NULLIF(p.fecha_programada, ''), p.created_at)";
$sortMap = ['titulo' => 'p.titulo', 'tipo' => 'p.tipo', 'estado' => 'p.estado', 'fecha' => $fechaExpr];
$orderBy = $sortMap[$sortCol] . ' ' . $sortDir;

$countSt = $pdo->prepare("SELECT COUNT(*) FROM gb_posts p WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
$perPage = gb_per_page();
[$page, $lastPage, $offset] = gb_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.* FROM gb_posts p WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// KPIs por estado (siempre sobre TODOS los posts de la ficha)
$kPorEst = ['borrador' => 0, 'programado' => 0, 'publicado' => 0, 'error' => 0];
$st = $pdo->prepare('SELECT estado, COUNT(*) n FROM gb_posts WHERE listing_id = ? GROUP BY estado');
$st->execute([$listingId]);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r0) {
    if (isset($kPorEst[$r0['estado']])) $kPorEst[$r0['estado']] = (int)$r0['n'];
}
$kTotal = array_sum($kPorEst);

// JSON de la fila para el editor (data-attribute, patrón cuentas.php)
$postJson = fn(array $p): string => s(json_encode([
    'id' => (int)$p['id'], 'listing_id' => (int)$p['listing_id'], 'tipo' => $p['tipo'],
    'titulo' => $p['titulo'], 'texto' => $p['texto'], 'imagen_path' => $p['imagen_path'],
    'boton' => $p['boton'], 'boton_url' => $p['boton_url'],
    'fecha_inicio' => $p['fecha_inicio'], 'fecha_fin' => $p['fecha_fin'],
    'fecha_programada' => $p['fecha_programada'], 'estado' => $p['estado'],
], JSON_UNESCAPED_UNICODE));

// ═════════════════════════════════════════════════════════════════════════════
// REGIÓN LISTA (partial=table)
// ═════════════════════════════════════════════════════════════════════════════
ob_start(); ?>
<div id="gb-posts-region" data-url="<?= s($urlFn()) ?>">
  <?= gb_kpis([
      ['label' => 'Publicaciones', 'value' => $kTotal, 'color' => 'indigo', 'icon' => 'megaphone', 'url' => $urlFn(['p' => 1], ['q', 'tipo', 'estado'])],
      ['label' => 'Publicadas',    'value' => $kPorEst['publicado'],  'color' => 'emerald', 'icon' => 'check-circle-2', 'url' => $urlFn(['estado' => 'publicado', 'p' => 1], [])],
      ['label' => 'Programadas',   'value' => $kPorEst['programado'], 'color' => 'sky',     'icon' => 'calendar-clock', 'url' => $urlFn(['estado' => 'programado', 'p' => 1], [])],
      ['label' => 'Borradores',    'value' => $kPorEst['borrador'],   'color' => 'slate',   'icon' => 'file-pen-line',  'url' => $urlFn(['estado' => 'borrador', 'p' => 1], [])],
      ['label' => 'Con error',     'value' => $kPorEst['error'],      'color' => 'red',     'icon' => 'alert-triangle', 'url' => $urlFn(['estado' => 'error', 'p' => 1], [])],
  ], '#gb-posts-region', 'outerHTML') ?>

  <?= gb_chips($chips, $urlFn, '#gb-posts-region', 'router.php?view=gb_posts&listing_id=' . $listingId) ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-neutral border-b border-secondary/10"><tr>
          <?= gb_th_plain('Imagen') ?>
          <?= gb_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#gb-posts-region') ?>
          <?= gb_th('titulo', 'Título', $sortCol, $sortDir, $urlFn, '#gb-posts-region') ?>
          <?= gb_th_plain('Botón CTA') ?>
          <?= gb_th('fecha', 'Fechas', $sortCol, $sortDir, $urlFn, '#gb-posts-region') ?>
          <?= gb_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gb-posts-region') ?>
          <?= gb_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
        <?php if (!$rows): ?>
          <?= gb_empty(7, 'No hay publicaciones que coincidan con los filtros. Crea la primera con «Nueva publicación».', 'megaphone') ?>
        <?php else: foreach ($rows as $p):
            $pid      = (int)$p['id'];
            $tituloJs = s(addslashes((string)$p['titulo']));
            $src      = $gbPostImgSrc($p['imagen_path'] ?? '');
            $texto    = trim((string)($p['texto'] ?? ''));
            $resumen  = mb_strlen($texto) > 90 ? mb_substr($texto, 0, 90) . '…' : $texto; ?>
          <tr class="border-b border-secondary/10 hover:bg-neutral/50 transition-colors">
            <td class="px-3 py-2">
              <?php if ($src !== ''): ?>
              <img src="<?= s($src) ?>" alt="" class="w-14 h-9 rounded-md object-cover border border-secondary/10">
              <?php else: ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> w-14 h-9 flex justify-center"><i data-lucide="image-off" class="w-3.5 h-3.5 text-tertiary"></i></span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap"><?= gb_type_chip((string)$p['tipo'], $tipos) ?></td>
            <td class="px-3 py-2">
              <p class="font-semibold text-primary flex items-center gap-1.5"><?= s((string)$p['titulo']) ?>
                <?php if (!empty($p['grupo_uuid'])): ?>
                <i data-lucide="copy" data-ds-accent="special" data-ds-accent-role="text" class="w-3 h-3" title="Publicado en varias fichas (lote <?= s((string)$p['grupo_uuid']) ?>)"></i>
                <?php endif; ?>
                <?php if ((int)$p['origen_ia'] === 1): ?>
                <span data-ds-component="badge" data-ds-accent="primary" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('special', 'soft', 'xs')) ?>" title="Texto generado con IA">IA</span>
                <?php endif; ?></p>
              <?php if ($resumen !== ''): ?><p class="text-[11px] text-secondary max-w-[320px] truncate" title="<?= s($texto) ?>"><?= s($resumen) ?></p><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (($p['boton'] ?? 'ninguno') !== 'ninguno'): $bm = $botones[$p['boton']] ?? ['label' => $p['boton'], 'icon' => 'mouse-pointer-click']; ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>" title="<?= s((string)($p['boton_url'] ?? '')) ?>">
                <i data-lucide="<?= s($bm['icon']) ?>" data-ds-accent="primary" data-ds-accent-role="text" class="w-3 h-3"></i><?= s($bm['label']) ?></span>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap text-[11.5px] text-secondary leading-tight">
              <?php if (!empty($p['fecha_publicado'])): ?><p title="Fecha de publicación"><i data-lucide="send" data-ds-accent="success" data-ds-accent-role="text" class="w-3 h-3 inline"></i> <?= s(gb_datetime_es($p['fecha_publicado'])) ?></p><?php endif; ?>
              <?php if (!empty($p['fecha_programada']) && empty($p['fecha_publicado'])): ?><p title="Programado para"><i data-lucide="calendar-clock" data-ds-accent="info" data-ds-accent-role="text" class="w-3 h-3 inline"></i> <?= s(gb_datetime_es($p['fecha_programada'])) ?></p><?php endif; ?>
              <?php if (!empty($p['fecha_inicio']) || !empty($p['fecha_fin'])): ?><p title="Vigencia de la oferta/evento"><i data-lucide="calendar-range" data-ds-accent="warning" data-ds-accent-role="text" class="w-3 h-3 inline"></i> <?= s(gb_date_es($p['fecha_inicio'])) ?> – <?= s(gb_date_es($p['fecha_fin'])) ?></p><?php endif; ?>
              <?php if (empty($p['fecha_publicado']) && empty($p['fecha_programada']) && empty($p['fecha_inicio']) && empty($p['fecha_fin'])): ?>—<?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap"><?= gb_badge($estados, (string)$p['estado']) ?>
              <?php if ($p['estado'] === 'error' && !empty($p['error_msg'])): ?>
              <p data-ds-accent="danger" data-ds-accent-role="text" class="text-[10px] max-w-[160px] truncate" title="<?= s((string)$p['error_msg']) ?>"><?= s((string)$p['error_msg']) ?></p>
              <?php endif; ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <?php if ($p['estado'] !== 'publicado'): ?>
              <button type="button" onclick="gbPostPublicar(<?= $pid ?>, '<?= $tituloJs ?>')" title="Publicar ahora"
                      class="<?= s(ui_button_classes('primary', 'sm', true)) ?>"><i data-lucide="send" class="w-3.5 h-3.5"></i></button>
              <?php endif; ?>
              <button type="button" data-gb-post-edit='<?= $postJson($p) ?>' title="Editar"
                      class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="gbPostDuplicar(<?= $pid ?>, '<?= $tituloJs ?>')" title="Duplicar como borrador"
                      class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="copy-plus" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="gbPostDelete(<?= $pid ?>, '<?= $tituloJs ?>')" title="Eliminar"
                      class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?= gb_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gb-posts-region', 'publicaciones') ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

// ═════════════════════════════════════════════════════════════════════════════
// CALENDARIO MENSUAL (solo en render completo)
// ═════════════════════════════════════════════════════════════════════════════
$diasMes  = (int)date('t', $mesTs);
$dowIni   = (int)date('N', $mesTs) - 1;                    // 0 = lunes
$hoyIso   = date('Y-m-d');
$mesLabel = ['01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril', '05' => 'Mayo', '06' => 'Junio',
             '07' => 'Julio', '08' => 'Agosto', '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'][substr($mes, 5, 2)] . ' ' . substr($mes, 0, 4);

// Posts del mes: la fecha relevante es fecha_publicado (publicados) o
// fecha_programada (resto). Agrupación por día en PHP (SQL 100% portable).
$porDia = [];
$st = $pdo->prepare('SELECT * FROM gb_posts WHERE listing_id = ? ORDER BY id');
$st->execute([$listingId]);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p0) {
    $fRef = $p0['estado'] === 'publicado' ? (string)$p0['fecha_publicado'] : (string)$p0['fecha_programada'];
    if ($fRef === '') continue;
    $dia = substr($fRef, 0, 10);
    if (substr($dia, 0, 7) !== $mes) continue;
    $porDia[$dia][] = $p0;
}
$calUrl = fn(string $m): string => 'router.php?view=gb_posts&listing_id=' . $listingId . '&mes=' . $m;

ob_start(); ?>
<div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
  <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-secondary/10 bg-neutral/60">
    <div class="flex items-center gap-2">
      <a href="<?= s($calUrl($mesAnt)) ?>" hx-get="<?= s($calUrl($mesAnt)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" title="Mes anterior">
        <i data-lucide="chevron-left" class="w-4 h-4"></i></a>
      <p class="text-[14px] font-bold text-primary min-w-[150px] text-center"><?= s($mesLabel) ?></p>
      <a href="<?= s($calUrl($mesSig)) ?>" hx-get="<?= s($calUrl($mesSig)) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" title="Mes siguiente">
        <i data-lucide="chevron-right" class="w-4 h-4"></i></a>
      <?php if ($mes !== date('Y-m')): ?>
      <a href="<?= s($calUrl(date('Y-m'))) ?>" hx-get="<?= s($calUrl(date('Y-m'))) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= s(ui_button_classes('secondary', 'sm')) ?> inline-flex">Hoy</a>
      <?php endif; ?>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <?php foreach ($estados as $ek => $em): $ec = gb_color_classes($em['color']); ?>
      <span class="inline-flex items-center gap-1 text-[10.5px] text-secondary"><span class="w-2 h-2 rounded-full <?= s($ec['dot']) ?>"></span><?= s($em['label']) ?></span>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="grid grid-cols-7 border-b border-secondary/10 bg-neutral/40">
    <?php foreach (gb_dias_semana() as $dSem): ?>
    <p class="px-2 py-1.5 text-[10.5px] font-semibold uppercase tracking-wide text-tertiary text-center"><?= s(mb_substr($dSem, 0, 3)) ?></p>
    <?php endforeach; ?>
  </div>
  <div class="grid grid-cols-7">
    <?php
    $celdas = $dowIni + $diasMes;
    $filas  = (int)ceil($celdas / 7);
    for ($i = 0; $i < $filas * 7; $i++):
        $d = $i - $dowIni + 1;
        $enMes = $d >= 1 && $d <= $diasMes;
        $iso = $enMes ? $mes . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT) : '';
        $esHoy = $iso === $hoyIso; ?>
    <div class="min-h-[88px] border-b border-r border-secondary/10 p-1.5 <?= $enMes ? 'bg-surface group' : 'bg-neutral/50' ?>">
      <?php if ($enMes): ?>
      <div class="flex items-center justify-between mb-1">
        <span <?= $esHoy ? 'data-ds-accent="primary" data-ds-accent-role="badge"' : '' ?> class="text-[11px] font-semibold <?= $esHoy ? 'w-5 h-5 rounded-full inline-flex items-center justify-center' : 'text-tertiary' ?>"><?= $d ?></span>
        <button type="button" onclick="gbPostNuevoDia('<?= s($iso) ?>')" title="Programar publicación el <?= s(gb_date_es($iso)) ?>"
                class="<?= s(ui_button_classes('ghost', 'sm', true)) ?> hidden group-hover:inline-flex" style="width:18px;height:18px">
          <i data-lucide="plus" class="w-3 h-3"></i></button>
      </div>
      <div class="space-y-1">
        <?php foreach (($porDia[$iso] ?? []) as $cp):
            $cc = gb_color_classes($estados[$cp['estado']]['color'] ?? 'slate');
            $ct = mb_strlen((string)$cp['titulo']) > 26 ? mb_substr((string)$cp['titulo'], 0, 26) . '…' : (string)$cp['titulo']; ?>
        <button type="button" data-gb-post-edit='<?= $postJson($cp) ?>'
                title="<?= s(($tipos[$cp['tipo']]['label'] ?? $cp['tipo']) . ' · ' . $cp['titulo'] . ' · ' . ($estados[$cp['estado']]['label'] ?? $cp['estado'])) ?>"
                class="w-full text-left px-1.5 py-0.5 rounded border text-[10.5px] font-medium truncate hover:shadow-xs transition-shadow <?= s($cc['badge']) ?>">
          <span class="inline-block w-1.5 h-1.5 rounded-full mr-0.5 <?= s($cc['dot']) ?>"></span><?= s($ct) ?></button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php endfor; ?>
  </div>
</div>
<?php
$calendarHtml = ob_get_clean();

echo gb_flash_toast($flash) . gb_saved_toast();
if ($autoPublicados > 0) {
    echo '<script data-fragment-script="gb-posts-autopub">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' .
        json_encode('Publicador: ' . $autoPublicados . ' publicación' . ($autoPublicados === 1 ? '' : 'es') . ' programada' . ($autoPublicados === 1 ? '' : 's') . ' se ha' . ($autoPublicados === 1 ? '' : 'n') . ' publicado automáticamente.', JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

// Fotos de la ficha (galería «elegir imagen» del editor)
$st = $pdo->prepare("SELECT id, path, categoria, filename FROM gb_fotos WHERE listing_id = ? AND estado = 'subida' ORDER BY id DESC LIMIT 24");
$st->execute([$listingId]);
$galeria = $st->fetchAll(PDO::FETCH_ASSOC);

// Filtros actuales → hidden del menú Exportar
$filtrosExport = ['listing_id' => $listingId];
foreach (['q', 'tipo', 'estado'] as $fk) {
    if (($v = trim((string)($_GET[$fk] ?? ''))) !== '') $filtrosExport[$fk] = $v;
}
?>
<div data-module-root="google_bussines" x-data="gbPostsPage()" @gb-post-editar.window="editar($event.detail)" @gb-post-close.window="cerrar()">
  <style>[x-cloak]{display:none !important}</style>
  <?php
  echo gb_page_header('megaphone', 'Publicaciones',
      'Novedades, ofertas y eventos de «' . s((string)$listing['nombre']) . '» — planifica en el calendario, redacta con IA y publica en varias fichas a la vez',
      gb_listing_selector('gb_posts')
      . '<div class="inline-flex rounded-lg border border-slate-300 bg-surface overflow-hidden">
           <button type="button" @click="setVista(\'lista\')"
                   :class="vista === \'lista\' ? \'bg-slate-900 text-white\' : \'text-secondary hover:bg-slate-50\'"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-[12px] font-semibold transition-colors">
             <i data-lucide="list" class="w-3.5 h-3.5"></i>Lista</button>
           <button type="button" @click="setVista(\'calendario\')"
                   :class="vista === \'calendario\' ? \'bg-slate-900 text-white\' : \'text-secondary hover:bg-slate-50\'"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-[12px] font-semibold border-l border-slate-300 transition-colors">
             <i data-lucide="calendar-days" class="w-3.5 h-3.5"></i>Calendario</button>
         </div>'
      . '<button type="button" @click="nuevo()"
                 class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700 transition-colors">
           <i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva publicación</button>'
      . gb_export_menu('router.php?view=gb_posts&action=posts_export', $filtrosExport));

  if (!$iaOn): ?>
  <div class="flex items-center gap-2 mb-3 px-3 py-2 rounded-lg border border-secondary/10 bg-neutral text-[12px] text-secondary">
    <i data-lucide="sparkles" class="w-3.5 h-3.5 text-tertiary"></i>
    IA desactivada en Configuración — la redacción y las imágenes generadas no están disponibles.
  </div>
  <?php endif;

  if ($esManual): ?>
  <div data-ds-tone="info" class="flex items-center gap-2 mb-3 px-3 py-2 rounded-lg border text-[12px]">
    <i data-lucide="hand" class="w-3.5 h-3.5"></i>
    Ficha de conexión <strong>manual</strong>: al publicar o programar, el contenido se añade también a <strong>Tareas pendientes</strong> para copiarlo a mano en Google.
  </div>
  <?php endif; ?>

  <!-- ── VISTA LISTA ─────────────────────────────────────────────────────── -->
  <div x-show="vista === 'lista'">
    <!-- Búsqueda + filtros (FUERA de la región: no pierde el foco) -->
    <form id="gb-posts-filters" hx-get="router.php?view=gb_posts" hx-target="#gb-posts-region" hx-swap="outerHTML"
          hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
          class="flex flex-wrap items-center gap-2 mb-3">
      <input type="hidden" name="view" value="gb_posts">
      <input type="hidden" name="partial" value="table">
      <input type="hidden" name="listing_id" value="<?= $listingId ?>">
      <div class="relative flex-1 min-w-[220px]">
        <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-tertiary"></i>
        <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar por título o texto de la publicación…"
               class="<?= s(ui_field_classes('text', 'sm')) ?> pl-9 pr-3">
      </div>
      <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Tipo: todos</option>
        <?php foreach ($tipos as $k => $t): ?>
        <option value="<?= s($k) ?>" <?= $tipoGet === $k ? 'selected' : '' ?>><?= s($t['label']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
        <option value="">Estado: todos</option>
        <?php foreach ($estados as $k => $e): ?>
        <option value="<?= s($k) ?>" <?= $estadoGet === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>

    <?= $regionHtml ?>
  </div>

  <!-- ── VISTA CALENDARIO ────────────────────────────────────────────────── -->
  <div x-show="vista === 'calendario'" x-cloak>
    <?= $calendarHtml ?>
  </div>

  <!-- ── EDITOR (modal grande) ───────────────────────────────────────────── -->
  <div x-show="open" x-cloak class="fixed inset-0 z-[300] flex items-start justify-center p-4 overflow-y-auto" style="background:var(--core-pines-modal-backdrop)"
       @keydown.escape.window="cerrar()">
    <div class="bg-surface rounded-2xl shadow-2xl border border-secondary/10 w-full max-w-3xl my-8" @click.outside="cerrar()">
      <div class="flex items-center justify-between px-5 py-3.5 border-b border-secondary/10">
        <div class="flex items-center gap-2">
          <span data-ds-component="icon-tile" data-ds-accent="primary" data-ds-accent-role="icon" class="w-8 h-8 rounded-lg flex items-center justify-center">
            <i data-lucide="megaphone" class="w-4 h-4"></i></span>
          <div>
            <p class="text-[14px] font-bold text-primary" x-text="editId ? 'Editar publicación' : 'Nueva publicación'"></p>
            <p class="text-[11px] text-secondary">Ficha: <?= s((string)$listing['nombre']) ?><span x-show="estadoActual === 'publicado'"> · ya publicada (los cambios se guardan sobre la publicación)</span></p>
          </div>
        </div>
        <button type="button" @click="cerrar()" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>">✕</button>
      </div>

      <form id="gb-post-form" class="p-5 space-y-4" autocomplete="off" enctype="multipart/form-data">
        <input type="hidden" name="id" :value="editId">
        <input type="hidden" name="listing_id" value="<?= $listingId ?>">
        <input type="hidden" name="tipo" :value="tipo">
        <input type="hidden" name="imagen_path" :value="imagenPath">

        <!-- Tipo -->
        <div>
          <?= gb_label('Tipo de publicación', true) ?>
          <div class="grid grid-cols-3 gap-2">
            <?php foreach ($tipos as $tk => $tm): $tc = gb_color_classes($tm['color']); ?>
            <button type="button" @click="tipo = '<?= s($tk) ?>'" :aria-pressed="tipo === '<?= s($tk) ?>'"
                    class="<?= s(ui_selectable_classes('card')) ?> text-left rounded-xl border p-2.5 transition-all">
              <span class="inline-flex items-center gap-1.5 text-[12px] font-bold text-primary">
                <i data-lucide="<?= s($tm['icon']) ?>" class="w-3.5 h-3.5 <?= s($tc['text']) ?>"></i><?= s($tm['label']) ?></span>
              <p class="text-[10px] text-secondary mt-0.5"><?= ['novedad' => 'Noticias y actualidad del negocio', 'oferta' => 'Promoción con vigencia y CTA', 'evento' => 'Cita con fecha de inicio y fin'][$tk] ?></p>
            </button>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Título -->
        <div>
          <?= gb_label('Título', true) ?>
          <input type="text" name="titulo" maxlength="120" placeholder="p. ej. Nueva promoción de temporada" class="<?= s(ui_field_classes('text', 'sm')) ?>">
          <p data-err-for="titulo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1"></p>
        </div>

        <!-- Texto + IA -->
        <div>
          <div class="flex items-center justify-between mb-1">
            <?= gb_label('Texto de la publicación', true) ?>
            <span class="text-[10.5px] text-tertiary tabular-nums"><span id="gb-post-count">0</span>/1500</span>
          </div>
          <?php if ($iaOn): ?>
          <div class="flex items-center gap-2 mb-1.5">
            <input type="text" id="gb-post-tema" placeholder="Tema para la IA (p. ej. «rebajas de verano en cortes de pelo»)…"
                   class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1">
            <button type="button" onclick="gbPostIATexto(this)"
                    class="<?= s(ui_button_classes('secondary', 'sm')) ?> inline-flex"
                    title="Redacta el texto con IA a partir del tema y el tipo — revísalo antes de guardar">✨ Redactar con IA</button>
          </div>
          <?php else: ?>
          <p class="text-[10.5px] text-tertiary mb-1.5 flex items-center gap-1"><i data-lucide="sparkles" class="w-3 h-3"></i>IA desactivada en Configuración.</p>
          <?php endif; ?>
          <textarea name="texto" id="gb-post-texto" rows="4" maxlength="1500" placeholder="Cuenta la novedad, oferta o evento con detalle…"
                    class="<?= s(ui_field_classes('textarea', 'sm')) ?>"></textarea>
          <p data-err-for="texto" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1"></p>
        </div>

        <!-- Imagen -->
        <div>
          <?= gb_label('Imagen') ?>
          <div class="flex flex-wrap items-start gap-3">
            <div class="w-40 shrink-0">
              <div class="w-40 h-24 rounded-lg border border-secondary/10 bg-neutral overflow-hidden flex items-center justify-center">
                <img id="gb-post-img-preview" src="" alt="" class="w-full h-full object-cover" :class="imagenPath ? '' : 'hidden'">
                <i data-lucide="image" class="w-5 h-5 text-tertiary" x-show="!imagenPath"></i>
              </div>
              <button type="button" x-show="imagenPath" @click="quitarImagen()"
                      class="mt-1 text-[10.5px]" data-ds-accent="danger" data-ds-accent-role="link">Quitar imagen</button>
            </div>
            <div class="flex-1 min-w-[260px]">
              <div class="flex items-center gap-1 mb-2">
                <button type="button" @click="imgTab = 'subir'" :aria-pressed="imgTab === 'subir'"
                        class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-full text-[11px] font-semibold">Subir</button>
                <button type="button" @click="imgTab = 'elegir'" :aria-pressed="imgTab === 'elegir'"
                        class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-full text-[11px] font-semibold">Elegir de Fotos</button>
                <?php if ($iaOn): ?>
                <button type="button" @click="imgTab = 'ia'" :aria-pressed="imgTab === 'ia'"
                        class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-full text-[11px] font-semibold">✨ Generar con IA</button>
                <?php endif; ?>
              </div>
              <div x-show="imgTab === 'subir'">
                <input type="file" name="imagen_file" accept=".jpg,.jpeg,.png,.webp,.gif,.svg"
                       class="<?= s(ui_field_classes('file', 'sm')) ?>">
                <p class="text-[10.5px] text-tertiary mt-1">JPG, PNG, WebP o SVG · máx. 10 MB. Se adjunta al guardar y queda en la galería de la ficha.</p>
              </div>
              <div x-show="imgTab === 'elegir'" x-cloak>
                <?php if (!$galeria): ?>
                <p class="text-[11.5px] text-secondary">La ficha aún no tiene fotos subidas. Añádelas desde la vista <strong>Fotos</strong>.</p>
                <?php else: ?>
                <div class="grid grid-cols-6 gap-1.5 max-h-32 overflow-y-auto pr-1">
                  <?php foreach ($galeria as $g): ?>
                  <button type="button" @click="elegirFoto('<?= s((string)$g['path']) ?>', '<?= s(gb_foto_url((int)$g['id'])) ?>')"
                          :aria-pressed="imagenPath === '<?= s((string)$g['path']) ?>'"
                          class="<?= s(ui_selectable_classes('card')) ?> rounded-lg overflow-hidden transition-all"
                          title="<?= s((string)($g['filename'] ?: $g['path'])) ?>">
                    <img src="<?= s(gb_foto_url((int)$g['id'])) ?>" alt="" class="w-full h-11 object-cover">
                  </button>
                  <?php endforeach; ?>
                </div>
                <?php endif; ?>
              </div>
              <?php if ($iaOn): ?>
              <div x-show="imgTab === 'ia'" x-cloak>
                <button type="button" onclick="gbPostIAImagen(this)"
                        class="<?= s(ui_button_classes('secondary', 'sm')) ?> inline-flex">
                  ✨ Generar imagen del título/tema</button>
                <p class="text-[10.5px] text-tertiary mt-1">Genera una imagen ilustrativa (SVG) a partir del título o del tema y la guarda en la galería de la ficha.</p>
              </div>
              <?php endif; ?>
            </div>
          </div>
          <p data-err-for="imagen_path" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1"></p>
        </div>

        <!-- CTA + rango + programación -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <?= gb_label('Botón (llamada a la acción)') ?>
              <select name="boton" x-model="boton" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach ($botones as $bk => $bm): ?>
              <option value="<?= s($bk) ?>"><?= s($bm['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div x-show="boton !== 'ninguno'">
            <?= gb_label('URL del botón', true) ?>
            <input type="text" name="boton_url" placeholder="https://…  o  tel:+34…" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="boton_url" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1"></p>
          </div>
        </div>

        <div x-show="tipo !== 'novedad'" data-ds-tone="warning" class="rounded-lg border p-3">
          <p class="text-[11.5px] font-semibold mb-2 flex items-center gap-1.5">
            <i data-lucide="calendar-range" class="w-3.5 h-3.5"></i>
            Vigencia de la <span x-text="tipo === 'evento' ? 'convocatoria (evento)' : 'promoción (oferta)'"></span></p>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <?= gb_label('Fecha de inicio') ?>
              <input type="date" name="fecha_inicio" class="<?= s(ui_field_classes('text', 'sm')) ?>">
              <p data-err-for="fecha_inicio" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1"></p>
            </div>
            <div>
              <?= gb_label('Fecha de fin') ?>
              <input type="date" name="fecha_fin" class="<?= s(ui_field_classes('text', 'sm')) ?>">
              <p data-err-for="fecha_fin" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1"></p>
            </div>
          </div>
        </div>

        <div data-ds-tone="info" class="rounded-lg border p-3" x-show="estadoActual !== 'publicado'">
          <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-2">
            <input type="checkbox" name="programar" value="1" x-model="programar" class="<?= s(ui_field_classes('choice')) ?>">
            Programar la publicación
          </label>
          <div x-show="programar" class="mt-2 max-w-[260px]">
            <?= gb_label('Fecha y hora de publicación', true) ?>
            <input type="datetime-local" name="fecha_programada" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="fecha_programada" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1"></p>
            <p class="text-[10.5px] text-tertiary mt-1">El publicador la lanzará automáticamente al llegar la fecha.</p>
          </div>
          <p x-show="!programar" data-ds-accent="info" data-ds-accent-role="text" class="text-[10.5px] mt-1">Sin programar se guarda como <strong>borrador</strong>; publícala cuando quieras con el botón <i data-lucide="send" class="w-3 h-3 inline"></i>.</p>
        </div>

        <!-- Aplicar a varias fichas -->
        <?php $otras = array_filter($fichas, fn($f) => (int)$f['id'] !== $listingId); ?>
        <?php if ($otras): ?>
        <div data-ds-tone="special" class="rounded-lg border p-3" x-data="{ multiOpen: false }">
          <button type="button" @click="multiOpen = !multiOpen" class="w-full flex items-center justify-between text-[12px] font-semibold">
            <span class="inline-flex items-center gap-1.5"><i data-lucide="copy" class="w-3.5 h-3.5"></i>Aplicar a varias fichas</span>
            <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform" :class="multiOpen ? 'rotate-180' : ''"></i>
          </button>
          <div x-show="multiOpen" x-cloak class="mt-2">
            <p class="text-[10.5px] mb-1.5 opacity-80">Al guardar, la publicación se clonará también en las fichas marcadas (mismo lote). En las fichas de cuenta manual se añadirá la tarea correspondiente.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1">
              <?php foreach ($otras as $of): ?>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-2">
                <input type="checkbox" name="multi[]" value="<?= (int)$of['id'] ?>" class="gb-post-multi <?= s(ui_field_classes('choice')) ?>">
                <span class="truncate"><?= s((string)$of['nombre']) ?></span>
                <?php if (gb_listing_es_manual((int)$of['id'])): ?><i data-lucide="hand" data-ds-accent="info" data-ds-accent-role="text" class="w-3 h-3 shrink-0" title="Cuenta manual: generará tarea"></i><?php endif; ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>

        <div class="flex items-center justify-between gap-2 pt-1">
          <div>
            <button type="button" x-show="editId > 0 && estadoActual !== 'publicado'" @click="publicarDesdeModal()"
                    class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
              <i data-lucide="send" class="w-3.5 h-3.5"></i>Publicar ahora</button>
          </div>
          <div class="flex gap-2">
            <button type="button" @click="cerrar()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> inline-flex">
              <i data-lucide="save" class="w-3.5 h-3.5"></i>
              <span x-text="estadoActual === 'publicado' ? 'Guardar cambios' : (programar ? 'Guardar y programar' : 'Guardar borrador')"></span></button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<?= gb_shared_js() ?>
<script data-fragment-script="gb-posts">
// Factoría de la página (redefinible: Alpine la evalúa en cada carga/swap)
window.gbPostsPage = function () {
  return {
    vista: (function () { try { return localStorage.getItem('gbPostsVista') || 'lista'; } catch (e) { return 'lista'; } })(),
    open: false, editId: 0, tipo: 'novedad', boton: 'ninguno', programar: false,
    imgTab: 'subir', imagenPath: '', estadoActual: '',
    setVista(v) { this.vista = v; try { localStorage.setItem('gbPostsVista', v); } catch (e) {} },
    nuevo(fechaIso) {
      this.editId = 0; this.tipo = 'novedad'; this.boton = 'ninguno';
      this.imgTab = 'subir'; this.imagenPath = ''; this.estadoActual = ''; this.programar = !!fechaIso;
      this.open = true;
      var self = this;
      this.$nextTick(function () {
        var f = document.getElementById('gb-post-form');
        if (!f) return;
        f.reset();
        f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
        var tema = document.getElementById('gb-post-tema'); if (tema) tema.value = '';
        gbPostImgSet('', '');
        gbPostCount();
        if (fechaIso) {
          var fp = f.querySelector('[name=fecha_programada]');
          if (fp) fp.value = fechaIso + 'T09:00';
        }
        var t = f.querySelector('[name=titulo]'); if (t) t.focus();
      });
    },
    editar(p) {
      this.editId = parseInt(p.id, 10) || 0;
      this.tipo = p.tipo || 'novedad';
      this.boton = p.boton || 'ninguno';
      this.imagenPath = p.imagen_path || '';
      this.estadoActual = p.estado || '';
      this.programar = p.estado === 'programado' && !!p.fecha_programada;
      this.imgTab = this.imagenPath ? 'elegir' : 'subir';
      this.open = true;
      this.$nextTick(function () {
        var f = document.getElementById('gb-post-form');
        if (!f) return;
        f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
        ['titulo', 'texto', 'boton_url', 'fecha_inicio', 'fecha_fin'].forEach(function (k) {
          var el = f.querySelector('[name="' + k + '"]');
          if (el) el.value = p[k] === null || p[k] === undefined ? '' : p[k];
        });
        var fp = f.querySelector('[name=fecha_programada]');
        if (fp) fp.value = p.fecha_programada ? String(p.fecha_programada).substring(0, 16).replace(' ', 'T') : '';
        var file = f.querySelector('[name=imagen_file]'); if (file) file.value = '';
        gbPostImgSet(p.imagen_path || '', p.imagen_path ? (window.__gbPostImgUrl[p.imagen_path] || '') : '');
        gbPostCount();
      });
    },
    elegirFoto(path, url) { this.imagenPath = path; gbPostImgSet(path, url, this); },
    quitarImagen() { this.imagenPath = ''; gbPostImgSet('', '', this); },
    publicarDesdeModal() {
      var id = this.editId, self = this;
      gbPost(GB_POSTS_ACTION('post_publicar'), { id: id }, function (j) {
        if (j && j.ok !== false) { self.open = false; gbPostsRefresh(); }
      });
    },
    cerrar() { this.open = false; }
  };
};

// Mapa path → URL servible de las imágenes ya conocidas (miniaturas del editor)
window.__gbPostImgUrl = window.__gbPostImgUrl || {};
<?php foreach ($galeria as $g): ?>
window.__gbPostImgUrl[<?= json_encode((string)$g['path'], JSON_UNESCAPED_UNICODE) ?>] = <?= json_encode(gb_foto_url((int)$g['id'])) ?>;
<?php endforeach; ?>

window.GB_POSTS_ACTION = function (a) { return 'router.php?view=gb_posts&action=' + a; };
window.gbPostsRefresh = function () {
  if (window.htmx) htmx.ajax('GET', <?= json_encode('router.php?view=gb_posts&listing_id=' . $listingId . '&mes=' . $mes) ?>, { target: '#main-content', swap: 'innerHTML' });
};
window.gbPostImgSet = function (path, url, comp) {
  var img = document.getElementById('gb-post-img-preview');
  if (!img) return;
  if (path && url) { img.src = url; img.classList.remove('hidden'); }
  else if (!path) { img.src = ''; img.classList.add('hidden'); }
  // path sin URL conocida (raro): se mantiene el placeholder, el valor viaja igual
};
window.gbPostCount = function () {
  var t = document.getElementById('gb-post-texto');
  var c = document.getElementById('gb-post-count');
  if (t && c) c.textContent = t.value.length;
};
window.gbPostNuevoDia = function (iso) {
  // Abre el editor en modo "nuevo" con la fecha del día ya programada.
  var root = document.querySelector('[data-module-root="google_bussines"]');
  if (!root) return;
  try { (window.Alpine ? Alpine.$data(root) : root.__x.$data).nuevo(iso); }
  catch (e) { console.error('gbPostNuevoDia', e); }
};

(function () {
  if (window.__gbPostsInit) return;
  window.__gbPostsInit = true;

  // Contador 1500 (delegado: sobrevive a swaps)
  document.addEventListener('input', function (e) {
    if (e.target && e.target.id === 'gb-post-texto') gbPostCount();
  });

  // Abrir editor desde tabla/calendario (fila serializada en data-gb-post-edit)
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-gb-post-edit]') : null;
    if (!btn) return;
    try {
      var p = JSON.parse(btn.getAttribute('data-gb-post-edit'));
      if (p) window.dispatchEvent(new CustomEvent('gb-post-editar', { detail: p }));
    } catch (err) { console.error('gb-post-edit', err); }
  });

  // Guardar (post_save) + clonado multi-ficha (post_multi) en cadena
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || f.id !== 'gb-post-form') return;
    e.preventDefault();
    var fd = new FormData(f);
    f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
    var multi = Array.from(f.querySelectorAll('.gb-post-multi:checked')).map(function (c) { return c.value; });
    gbPost(GB_POSTS_ACTION('post_save'), fd, function (j) {
      if (j && j.errors) {
        Object.keys(j.errors).forEach(function (k) {
          var el = f.querySelector('[data-err-for="' + k + '"]');
          if (el) el.textContent = j.errors[k];
        });
        return;
      }
      if (!j || j.ok === false) return;
      var done = function () {
        window.dispatchEvent(new CustomEvent('gb-post-close'));
        gbPostsRefresh();
      };
      if (multi.length && j.id) {
        gbPost(GB_POSTS_ACTION('post_multi'), { id: j.id, listings: multi }, function () { done(); });
      } else {
        done();
      }
    });
  });

  window.gbPostPublicar = function (id, titulo) {
    gbConfirm('Se publicará ahora <strong>«' + titulo + '»</strong> en la ficha de Google (simulado en el preview).', function () {
      gbPost(GB_POSTS_ACTION('post_publicar'), { id: id }, function (j) {
        if (j && j.ok !== false) gbPostsRefresh();
      });
    }, { danger: false, title: '¿Publicar ahora?', okLabel: 'Sí, publicar' });
  };

  window.gbPostDuplicar = function (id, titulo) {
    gbPost(GB_POSTS_ACTION('post_duplicar'), { id: id }, function (j) {
      if (j && j.ok !== false) gbPostsRefresh();
    });
  };

  window.gbPostDelete = function (id, titulo) {
    gbConfirm('Se eliminará definitivamente la publicación <strong>«' + titulo + '»</strong>.', function () {
      gbPost(GB_POSTS_ACTION('post_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) gbPostsRefresh();
      });
    }, { title: '¿Eliminar publicación?', okLabel: 'Sí, eliminar' });
  };

  window.gbPostIATexto = function (btn) {
    var f = document.getElementById('gb-post-form');
    if (!f) return;
    var tema = (document.getElementById('gb-post-tema') || {}).value || '';
    var titulo = (f.querySelector('[name=titulo]') || {}).value || '';
    if (!tema && !titulo) { gbToast('Escribe un tema (o al menos el título) para que la IA redacte el texto.', 'error'); return; }
    btn.disabled = true; btn.classList.add('opacity-60');
    gbPost(GB_POSTS_ACTION('post_ia_texto'), {
      listing_id: <?= $listingId ?>,
      tema: tema || titulo,
      tipo: (f.querySelector('[name=tipo]') || {}).value || 'novedad'
    }, function (j) {
      btn.disabled = false; btn.classList.remove('opacity-60');
      if (j && j.ok !== false && j.texto) {
        var t = document.getElementById('gb-post-texto');
        if (t) { t.value = j.texto; gbPostCount(); }
        var fdIa = f.querySelector('[name=origen_ia]');
        if (!fdIa) { fdIa = document.createElement('input'); fdIa.type = 'hidden'; fdIa.name = 'origen_ia'; f.appendChild(fdIa); }
        fdIa.value = '1';
      }
    });
  };

  window.gbPostIAImagen = function (btn) {
    var f = document.getElementById('gb-post-form');
    if (!f) return;
    var tema = (document.getElementById('gb-post-tema') || {}).value || '';
    var titulo = (f.querySelector('[name=titulo]') || {}).value || '';
    if (!tema && !titulo) { gbToast('Escribe el título (o un tema) para generar la imagen.', 'error'); return; }
    btn.disabled = true; btn.classList.add('opacity-60');
    gbPost(GB_POSTS_ACTION('post_ia_imagen'), {
      listing_id: <?= $listingId ?>,
      texto: titulo || tema,
      tipo: (f.querySelector('[name=tipo]') || {}).value || 'novedad'
    }, function (j) {
      btn.disabled = false; btn.classList.remove('opacity-60');
      if (j && j.ok !== false && j.path) {
        window.__gbPostImgUrl[j.path] = j.url || '';
        var root = document.querySelector('[data-module-root="google_bussines"]');
        try { (window.Alpine ? Alpine.$data(root) : root.__x.$data).elegirFoto(j.path, j.url || ''); } catch (e) { gbPostImgSet(j.path, j.url || ''); }
      }
    });
  };
})();
</script>
