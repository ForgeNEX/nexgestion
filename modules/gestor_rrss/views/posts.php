<?php
// gestor_rrss · vista rrss_posts — Lista de publicaciones de la marca activa:
// filtros, chips de destino con estado por cuenta, acciones por fila según
// estado, import CSV con dry-run y export.
require_once __DIR__ . '/../includes/ui.php';

$marca = gr_shell_open($pdo, ['active' => 'rrss_posts', 'require_brand' => true]);
if ($marca === false) { return; }
$marcaId = (int) $marca['id'];

$grTrunc = static function (?string $s, int $n = 110): string {
    $s = trim((string) $s);
    $len = function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
    if ($len <= $n) { return $s; }
    $cut = function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n);
    return rtrim($cut) . '…';
};

// ── Filtros GET ─────────────────────────────────────────────────────────────
$fEstado = trim((string) ($_GET['estado'] ?? ''));
$fPlat   = trim((string) ($_GET['plataforma'] ?? ''));
$fTipo   = trim((string) ($_GET['tipo'] ?? ''));
$fOrigen = trim((string) ($_GET['origen'] ?? ''));
$fDesde  = trim((string) ($_GET['desde'] ?? ''));
$fHasta  = trim((string) ($_GET['hasta'] ?? ''));
$fQ      = trim((string) ($_GET['q'] ?? ''));

$w = ['p.marca_id = ?'];
$args = [$marcaId];
if ($fEstado !== '') { $w[] = 'p.estado = ?'; $args[] = $fEstado; }
if ($fTipo !== '')   { $w[] = 'p.tipo = ?'; $args[] = $fTipo; }
if ($fOrigen !== '') { $w[] = 'p.origen = ?'; $args[] = $fOrigen; }
if ($fDesde !== '')  { $w[] = 'COALESCE(p.scheduled_at, p.published_at, p.created_at) >= ?'; $args[] = $fDesde . ' 00:00:00'; }
if ($fHasta !== '')  { $w[] = 'COALESCE(p.scheduled_at, p.published_at, p.created_at) <= ?'; $args[] = $fHasta . ' 23:59:59'; }
if ($fQ !== '')      { $w[] = '(p.texto LIKE ? OR p.hashtags_json LIKE ?)'; $args[] = '%' . $fQ . '%'; $args[] = '%' . $fQ . '%'; }
if ($fPlat !== '')   {
    $w[] = 'EXISTS (SELECT 1 FROM gr_post_destinos dx JOIN gr_cuentas cx ON cx.id = dx.cuenta_id
                    WHERE dx.post_id = p.id AND cx.plataforma = ?)';
    $args[] = $fPlat;
}
$st = $pdo->prepare('SELECT p.* FROM gr_posts p WHERE ' . implode(' AND ', $w)
                  . ' ORDER BY COALESCE(p.scheduled_at, p.published_at, p.created_at) DESC LIMIT 200');
$st->execute($args);
$posts = $st->fetchAll(PDO::FETCH_ASSOC);

// Destinos con cuenta para los posts listados
$destinos = [];
if ($posts) {
    $ids = array_map(static fn($p) => (int) $p['id'], $posts);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $dq = $pdo->prepare("SELECT d.*, c.plataforma, c.handle, c.nombre_cuenta
                         FROM gr_post_destinos d JOIN gr_cuentas c ON c.id = d.cuenta_id
                         WHERE d.post_id IN ($ph) ORDER BY c.plataforma");
    $dq->execute($ids);
    foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $d) { $destinos[(int) $d['post_id']][] = $d; }
}

$estados = ['borrador', 'pendiente_aprobacion', 'rechazado', 'programado', 'publicando', 'publicado', 'parcial', 'fallido', 'cancelado'];
$tipos   = ['imagen', 'video', 'carrusel', 'texto', 'story', 'reel'];
$origenes = ['manual', 'ia', 'csv', 'radar'];

$qsBase = ['view' => 'rrss_posts', 'estado' => $fEstado, 'plataforma' => $fPlat, 'tipo' => $fTipo,
           'origen' => $fOrigen, 'desde' => $fDesde, 'hasta' => $fHasta, 'q' => $fQ];
$exportUrl = 'router.php?' . http_build_query(array_filter($qsBase) + ['action' => 'posts_export', 'formato' => 'csv']);

$csvTpl = "texto;tipo;fecha_programada;plataformas;hashtags\n"
        . "Nuevo plato de temporada ya disponible;imagen;" . date('Y-m-d', strtotime('+3 days')) . " 12:00;instagram,facebook;#novedad #temporada\n"
        . "Idea de borrador sin fecha;texto;;;#ideas\n";
$csvHref = 'data:text/csv;charset=utf-8,' . rawurlencode("\xEF\xBB\xBF" . $csvTpl);

$dotColor = ['publicado' => '#22c55e', 'fallido' => '#ef4444', 'pendiente' => '#94a3b8',
             'publicando' => '#f59e0b', 'retirado' => '#64748b'];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Redes · Publicaciones';
    $moduleHeroDescription = 'Gestión operativa de Redes · Publicaciones.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

</div>

<form id="gr-posts-filtros" method="get" action="router.php" class="rounded-xl border bg-white p-3 mb-4" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
    <input type="hidden" name="view" value="rrss_posts">
    <div class="flex flex-wrap items-end gap-2">
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Estado<br>
            <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                <option value="">Todos</option>
                <?php foreach ($estados as $e): ?>
                    <option value="<?= s($e) ?>"<?= $fEstado === $e ? ' selected' : '' ?>><?= s(gr_badge_estado($e)[0]) ?></option>
                <?php endforeach; ?>
            </select></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Plataforma<br>
            <select name="plataforma" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                <option value="">Todas</option>
                <?php foreach (gr_platforms() as $k => $pl): if (!in_array('publish', $pl['capacidades'], true)) continue; ?>
                    <option value="<?= s($k) ?>"<?= $fPlat === $k ? ' selected' : '' ?>><?= s($pl['nombre']) ?></option>
                <?php endforeach; ?>
            </select></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Tipo<br>
            <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                <option value="">Todos</option>
                <?php foreach ($tipos as $t): ?>
                    <option value="<?= s($t) ?>"<?= $fTipo === $t ? ' selected' : '' ?>><?= s(ucfirst($t)) ?></option>
                <?php endforeach; ?>
            </select></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Origen<br>
            <select name="origen" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                <option value="">Todos</option>
                <?php foreach ($origenes as $o): ?>
                    <option value="<?= s($o) ?>"<?= $fOrigen === $o ? ' selected' : '' ?>><?= s(strtoupper($o) === 'IA' ? 'IA' : ucfirst($o)) ?></option>
                <?php endforeach; ?>
            </select></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Desde<br>
            <input type="date" name="desde" value="<?= s($fDesde) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b">Hasta<br>
            <input type="date" name="hasta" value="<?= s($fHasta) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>"></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="color:#64748b;flex:1;min-width:180px">Buscar<br>
            <input type="search" name="q" value="<?= s($fQ) ?>" placeholder="Texto o hashtag…" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full"></label>
        <button type="submit" class="rounded-lg border px-3 py-2 text-sm" style="background:#f8fafc;color:#334155">Filtrar</button>
        <a href="router.php?view=rrss_posts" class="rounded-lg px-2 py-2 text-sm" style="color:#64748b" title="Limpiar filtros" hx-get="router.php?view=rrss_posts" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">✕</a>
    </div>
</form>

<div id="gr-posts-tabla" class="rounded-xl border bg-white overflow-hidden">
    <?php if (!$posts): ?>
        <div class="p-8 text-center text-sm" style="color:#64748b">
            <i data-lucide="inbox" style="width:32px;height:32px;margin:0 auto 8px;color:#cbd5e1"></i><br>
            No hay publicaciones con estos filtros. <a href="router.php?view=rrss_post_form" style="color:var(--gr-primary);font-weight:600" hx-get="router.php?view=rrss_post_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Crea la primera</a>.
        </div>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="w-full text-sm" style="min-width:920px">
        <thead>
            <tr style="background:#f8fafc;color:#64748b" class="text-left text-xs uppercase">
                <th class="px-3 py-2">Post</th>
                <th class="px-3 py-2">Tipo</th>
                <th class="px-3 py-2">Estado</th>
                <th class="px-3 py-2">Origen</th>
                <th class="px-3 py-2">Fecha</th>
                <th class="px-3 py-2">Destinos</th>
                <th class="px-3 py-2 text-right">Acciones</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($posts as $p):
            $pid = (int) $p['id'];
            $media = gr_json_dec($p['media_json'] ?? '[]');
            $thumb = $media[0]['url'] ?? null;
            $esVideo = ($media[0]['tipo'] ?? '') === 'video';
            $estado = (string) $p['estado'];
            $fecha = $estado === 'programado' ? $p['scheduled_at']
                   : (in_array($estado, ['publicado', 'parcial'], true) ? ($p['published_at'] ?: $p['scheduled_at']) : $p['created_at']);
            $editable = in_array($estado, ['borrador', 'programado', 'rechazado', 'pendiente_aprobacion'], true);
        ?>
            <tr style="border-top:1px solid #f1f5f9;vertical-align:top">
                <td class="px-3 py-2">
                    <div class="flex gap-2" style="max-width:340px">
                        <?php if ($thumb): ?>
                            <span style="position:relative;flex:none">
                                <img src="<?= s($thumb) ?>" alt="" style="width:44px;height:44px;border-radius:8px;object-fit:cover">
                                <?php if ($esVideo): ?><i data-lucide="play-circle" style="width:16px;height:16px;position:absolute;bottom:2px;right:2px;color:#fff"></i><?php endif; ?>
                                <?php if (count($media) > 1): ?><span style="position:absolute;top:-4px;right:-4px;background:#1e293b;color:#fff;border-radius:9999px;font-size:10px;padding:0 4px"><?= count($media) ?></span><?php endif; ?>
                            </span>
                        <?php else: ?>
                            <span style="width:44px;height:44px;border-radius:8px;background:#f1f5f9;display:inline-flex;align-items:center;justify-content:center;flex:none"><i data-lucide="type" style="width:16px;height:16px;color:#94a3b8"></i></span>
                        <?php endif; ?>
                        <div style="min-width:0">
                            <div style="color:#1e293b"><?= s($grTrunc($p['texto'])) ?: '<span style="color:#94a3b8">(sin texto)</span>' ?></div>
                            <?php $tags = gr_json_dec($p['hashtags_json'] ?? '[]'); if ($tags): ?>
                                <div class="text-xs" style="color:var(--gr-primary)"><?= s($grTrunc(implode(' ', $tags), 60)) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </td>
                <td class="px-3 py-2" style="color:#475569"><?= s(ucfirst((string) $p['tipo'])) ?></td>
                <td class="px-3 py-2"><?= gr_badge($estado) ?></td>
                <td class="px-3 py-2 text-xs" style="color:#64748b"><?= s(strtoupper((string) $p['origen']) === 'IA' ? 'IA' : ucfirst((string) $p['origen'])) ?></td>
                <td class="px-3 py-2 text-xs" style="color:#475569;white-space:nowrap"><?= s(gr_fmt_fecha($fecha)) ?></td>
                <td class="px-3 py-2">
                    <div class="flex flex-wrap gap-1" style="max-width:220px">
                    <?php foreach (($destinos[$pid] ?? []) as $d):
                        $dc = $dotColor[$d['estado']] ?? '#94a3b8';
                        $title = ($d['handle'] ?: $d['nombre_cuenta']) . ' — ' . $d['estado'] . ($d['error'] ? ': ' . $d['error'] : '');
                    ?>
                        <span class="inline-flex items-center gap-1" title="<?= s($title) ?>">
                            <?= gr_platform_chip((string) $d['plataforma']) ?>
                            <span style="width:8px;height:8px;border-radius:9999px;background:<?= s($dc) ?>;display:inline-block;margin-left:-4px"></span>
                        </span>
                    <?php endforeach; ?>
                    <?php if (empty($destinos[$pid])): ?><span class="text-xs" style="color:#94a3b8">—</span><?php endif; ?>
                    </div>
                </td>
                <td class="px-3 py-2 text-right" style="white-space:nowrap">
                    <?php $btn = 'display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#475569;cursor:pointer'; ?>
                    <?php if ($editable): ?>
                        <a href="router.php?view=rrss_post_form&id=<?= $pid ?>" title="Editar" style="<?= $btn ?>" hx-get="router.php?view=rrss_post_form&id=<?= $pid ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"><i data-lucide="pencil" style="width:14px;height:14px"></i></a>
                    <?php endif; ?>
                    <?php if (in_array($estado, ['borrador', 'programado'], true)): ?>
                        <button type="button" title="Publicar ahora" style="<?= $btn ?>;color:#166534"
                                data-gr-action="router.php?view=rrss_posts&action=post_publish_now" data-gr-confirm="¿Publicar ahora en todas sus cuentas de destino?"
                                data-gr-params='{"id":<?= $pid ?>}'><i data-lucide="send" style="width:14px;height:14px"></i></button>
                    <?php endif; ?>
                    <?php if (in_array($estado, ['parcial', 'fallido'], true)): ?>
                        <button type="button" title="Reintentar destinos fallidos" style="<?= $btn ?>;color:#c2410c"
                                data-gr-action="router.php?view=rrss_posts&action=post_retry"
                                data-gr-params='{"id":<?= $pid ?>}'><i data-lucide="refresh-ccw" style="width:14px;height:14px"></i></button>
                    <?php endif; ?>
                    <?php if ($estado === 'programado'): ?>
                        <button type="button" title="Cancelar programación" style="<?= $btn ?>"
                                data-gr-action="router.php?view=rrss_posts&action=post_cancel" data-gr-confirm="¿Cancelar esta publicación programada?"
                                data-gr-params='{"id":<?= $pid ?>}'><i data-lucide="calendar-x" style="width:14px;height:14px"></i></button>
                    <?php endif; ?>
                    <?php if (in_array($estado, ['publicado', 'parcial'], true)): ?>
                        <button type="button" title="Retirar de las redes" style="<?= $btn ?>;color:#b91c1c"
                                data-gr-action="router.php?view=rrss_posts&action=post_unpublish"
                                data-gr-confirm="¿Retirar esta publicación de todas las cuentas donde está publicada?"
                                data-gr-params='{"id":<?= $pid ?>}'><i data-lucide="undo-2" style="width:14px;height:14px"></i></button>
                    <?php endif; ?>
                    <?php if ($estado === 'borrador'): ?>
                        <button type="button" title="Enviar a aprobación del cliente" style="<?= $btn ?>;color:#854d0e"
                                data-gr-action="router.php?view=rrss_posts&action=post_request_approval"
                                data-gr-params='{"id":<?= $pid ?>}'><i data-lucide="stamp" style="width:14px;height:14px"></i></button>
                    <?php endif; ?>
                    <button type="button" title="Duplicar como borrador" style="<?= $btn ?>"
                            data-gr-action="router.php?view=rrss_posts&action=post_duplicate"
                            data-gr-params='{"id":<?= $pid ?>}'><i data-lucide="copy" style="width:14px;height:14px"></i></button>
                    <button type="button" title="Eliminar" style="<?= $btn ?>;color:#b91c1c"
                            data-gr-action="router.php?view=rrss_posts&action=post_delete"
                            data-gr-confirm="¿Eliminar definitivamente esta publicación y sus destinos?"
                            data-gr-params='{"id":<?= $pid ?>}'><i data-lucide="trash-2" style="width:14px;height:14px"></i></button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Import CSV -->
<div id="gr-posts-import" class="rounded-xl border bg-white p-4 mt-4">
    <div class="flex flex-wrap items-center gap-2 mb-2">
        <h3 class="font-semibold text-sm" style="color:#1e293b"><i data-lucide="file-up" style="width:15px;height:15px;display:inline-block;vertical-align:-2px"></i> Importar publicaciones desde CSV</h3>
        <a href="<?= s($csvHref) ?>" download="plantilla_publicaciones.csv" class="text-xs" style="color:var(--gr-primary);font-weight:600">
            Descargar plantilla CSV</a>
        <span class="text-xs" style="color:#94a3b8">Separador «;» — columnas: texto;tipo;fecha_programada;plataformas;hashtags</span>
    </div>
    <form method="post" enctype="multipart/form-data"
          action="router.php?<?= s(http_build_query(array_filter($qsBase) + ['action' => 'posts_import_csv'])) ?>"
          hx-post="router.php?<?= s(http_build_query(array_filter($qsBase) + ['action' => 'posts_import_csv'])) ?>"
          hx-encoding="multipart/form-data" hx-target="#main-content" hx-swap="innerHTML"
          class="flex flex-wrap items-center gap-3">
        <input type="file" name="file" accept=".csv,text/csv" required class="text-sm">
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5" style="color:#475569">
            <input type="checkbox" name="dry_run" value="1" checked> Solo validar (dry-run, no inserta)
        </label>
        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold text-white" style="background:var(--gr-secondary)">
            <i data-lucide="upload" style="width:15px;height:15px"></i>Importar</button>
    </form>
    <p class="text-xs mt-2" style="color:#94a3b8">Con fecha futura la fila se programa; sin fecha queda como borrador.
        Las plataformas (separadas por coma) se mapean a las cuentas conectadas de la marca.</p>
</div>

<script data-fragment-script="gr-guide-steps-posts">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.posts = [
  { sel: null, title: 'Publicaciones', text: 'Todas las publicaciones de la marca activa, en cualquier estado: borradores, pendientes de aprobación, programadas, publicadas o fallidas.' },
  { sel: '#gr-posts-acciones', title: 'Exportar y nueva publicación', text: 'Exporta el listado filtrado a CSV/Excel, o abre el composer para crear contenido nuevo (con destino a varias plataformas a la vez).' },
  { sel: '#gr-posts-filtros', title: 'Filtros', text: 'Filtra por estado, plataforma de destino, tipo de contenido, origen (manual, IA, CSV, radar) y rango de fechas, o busca por texto/hashtag.' },
  { sel: '#gr-posts-tabla', title: 'Listado y acciones por fila', text: 'Los chips de la columna «Destinos» muestran, con un punto de color, el estado de cada cuenta a la que se dirige el post. Según el estado verás: editar, publicar ahora, reintentar destinos fallidos, cancelar programación, retirar de las redes, enviar a aprobación, duplicar o eliminar.' },
  { sel: '#gr-posts-import', title: 'Importar desde CSV', text: 'Sube un CSV con texto, tipo, fecha programada, plataformas y hashtags para crear publicaciones en bloque. Con «dry-run» activado solo se valida el fichero, sin insertar nada; sin fecha, la fila queda como borrador.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php gr_shell_close(); ?>
<script data-fragment-script>
(function () {
    if (window.__grPostsInit) { return; }
    window.__grPostsInit = true;
    // Autofiltrado: los selects/fechas del formulario de filtros re-lanzan el GET.
    document.addEventListener('change', function (ev) {
        var f = ev.target.closest('#gr-posts-filtros');
        if (!f) return;
        if (ev.target.matches('select, input[type=date]')) { f.submit(); }
    });
})();
</script>
