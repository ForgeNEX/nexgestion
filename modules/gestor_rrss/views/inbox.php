<?php
// modules/gestor_rrss/views/inbox.php — Vista rrss_inbox: bandeja unificada de
// la marca activa. Lista filtrable (plataforma/tipo/estado/sentimiento/búsqueda)
// + panel de detalle (hilo DM, comentario con contexto de post, reseña con
// estrellas) con acciones según capacidad de la plataforma y cajón de respuesta
// (manual o borrador IA editable). Aislamiento: TODO va filtrado por marca_id.

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/socialapi.php';

$marca = gr_shell_open($pdo, ['active' => 'rrss_inbox', 'require_brand' => true]);
if ($marca === false) { return; }
$marcaId = (int) $marca['id'];

// ── Filtros (GET, server-side) ──────────────────────────────────────────────
$fPlat = trim((string) ($_GET['plataforma'] ?? ''));
$fTipo = trim((string) ($_GET['tipo'] ?? ''));
$fEstado = trim((string) ($_GET['estado'] ?? ''));
$fSent = trim((string) ($_GET['sentimiento'] ?? ''));
$fQ = trim((string) ($_GET['q'] ?? ''));

$where = ['i.marca_id = ?'];
$args = [$marcaId];
if ($fPlat !== '' && gr_platform($fPlat)) { $where[] = 'i.plataforma = ?'; $args[] = $fPlat; }
if (in_array($fTipo, ['comentario', 'dm', 'resena', 'mencion'], true)) { $where[] = 'i.tipo = ?'; $args[] = $fTipo; }
if (in_array($fEstado, ['nueva', 'respondida', 'archivada'], true)) { $where[] = 'i.estado = ?'; $args[] = $fEstado; }
if (in_array($fSent, ['positivo', 'neutro', 'negativo'], true)) { $where[] = 'i.sentimiento = ?'; $args[] = $fSent; }
if ($fQ !== '') {
    $where[] = '(i.texto LIKE ? OR i.autor LIKE ?)';
    $args[] = '%' . $fQ . '%';
    $args[] = '%' . $fQ . '%';
}

$st = $pdo->prepare('SELECT i.*, c.nombre_cuenta, c.handle, c.capacidades_json AS cta_caps
                     FROM gr_interacciones i
                     LEFT JOIN gr_cuentas c ON c.id = i.cuenta_id
                     WHERE ' . implode(' AND ', $where) . '
                     ORDER BY i.created_at DESC, i.id DESC LIMIT 200');
$st->execute($args);
$items = $st->fetchAll(PDO::FETCH_ASSOC);

// ── Contadores por tipo (marca completa, sin filtros) ───────────────────────
$st = $pdo->prepare('SELECT tipo, COUNT(*) AS n,
                            SUM(CASE WHEN estado = ? THEN 1 ELSE 0 END) AS nuevas
                     FROM gr_interacciones WHERE marca_id = ? GROUP BY tipo');
$st->execute(['nueva', $marcaId]);
$porTipo = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $porTipo[$r['tipo']] = $r; }

// ── Resumen de reseñas (solo si la marca tiene cuenta Google Business) ──────
$st = $pdo->prepare("SELECT COUNT(*) FROM gr_cuentas WHERE marca_id = ? AND plataforma = 'google_business' AND estado <> 'desconectada'");
$st->execute([$marcaId]);
$tieneGbp = (int) $st->fetchColumn() > 0;
$resenas = null;
if ($tieneGbp) {
    $st = $pdo->prepare("SELECT COUNT(*) AS total, AVG(rating) AS media FROM gr_interacciones
                         WHERE marca_id = ? AND tipo = 'resena' AND rating IS NOT NULL");
    $st->execute([$marcaId]);
    $resenas = $st->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'media' => null];
    $st = $pdo->prepare("SELECT rating, COUNT(*) AS n FROM gr_interacciones
                         WHERE marca_id = ? AND tipo = 'resena' AND rating IS NOT NULL GROUP BY rating");
    $st->execute([$marcaId]);
    $dist = array_fill(1, 5, 0);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $dist[(int) $r['rating']] = (int) $r['n']; }
    $resenas['dist'] = $dist;
}

// ── Selección (?sel=id; por defecto la 'nueva' más reciente) ────────────────
$selId = (int) ($_GET['sel'] ?? 0);
$sel = null;
if ($selId > 0) {
    foreach ($items as $it) { if ((int) $it['id'] === $selId) { $sel = $it; break; } }
    if ($sel === null) {
        // fuera de la lista filtrada: cargar SOLO si es de la marca activa
        $st = $pdo->prepare('SELECT i.*, c.nombre_cuenta, c.handle, c.capacidades_json AS cta_caps
                             FROM gr_interacciones i LEFT JOIN gr_cuentas c ON c.id = i.cuenta_id
                             WHERE i.id = ? AND i.marca_id = ?');
        $st->execute([$selId, $marcaId]);
        $sel = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
if ($sel === null) {
    foreach ($items as $it) { if ($it['estado'] === 'nueva') { $sel = $it; break; } }
    if ($sel === null && $items) { $sel = $items[0]; }
}

// ── Helpers de presentación ─────────────────────────────────────────────────
$tipoMeta = [
    'comentario' => ['message-circle', 'Comentario'],
    'dm'         => ['mail',           'Mensaje directo'],
    'resena'     => ['star',           'Reseña'],
    'mencion'    => ['at-sign',        'Mención'],
];
$sentMeta = [
    'positivo' => ['Positivo', 'background:#dcfce7;color:#166534'],
    'neutro'   => ['Neutro',   'background:#f1f5f9;color:#475569'],
    'negativo' => ['Negativo', 'background:#fee2e2;color:#b91c1c'],
];
$grStars = static function (?int $rating, int $px = 14): string {
    if ($rating === null) { return ''; }
    $out = '<span style="color:#f59e0b;font-size:' . $px . 'px;letter-spacing:1px">';
    for ($i = 1; $i <= 5; $i++) { $out .= $i <= $rating ? '★' : '☆'; }
    return $out . '</span>';
};
$qsBase = ['view' => 'rrss_inbox'];
foreach (['plataforma' => $fPlat, 'tipo' => $fTipo, 'estado' => $fEstado, 'sentimiento' => $fSent, 'q' => $fQ] as $k => $v) {
    if ($v !== '') { $qsBase[$k] = $v; }
}
$itemUrl = static fn(int $id): string => 'router.php?' . http_build_query($qsBase + ['sel' => $id]);
$aUrl = static fn(string $a): string => 'router.php?view=rrss_inbox&action=' . $a;

// Capacidades de la cuenta de la interacción seleccionada
$selCaps = [];
$selPuede = ['reply' => false, 'hide' => false, 'delete' => false, 'like' => false, 'private' => false];
if ($sel) {
    $selCaps = gr_json_dec($sel['cta_caps'] ?? '[]');
    if (!$selCaps) { $selCaps = gr_platform((string) $sel['plataforma'])['capacidades'] ?? []; }
    $capReply = ['comentario' => 'comments', 'dm' => 'dms', 'resena' => 'reviews', 'mencion' => 'comments'][$sel['tipo']] ?? '';
    $selPuede['reply'] = $capReply !== '' && in_array($capReply, $selCaps, true);
    $selPuede['hide'] = $sel['tipo'] === 'comentario';
    $selPuede['delete'] = $sel['tipo'] === 'comentario';
    $selPuede['like'] = in_array($sel['tipo'], ['comentario', 'mencion'], true);
    $selPuede['private'] = $sel['tipo'] === 'comentario' && in_array('dms', $selCaps, true);
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Redes · Bandeja unificada';
    $moduleHeroDescription = 'Gestión operativa de Redes · Bandeja unificada.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="flex flex-wrap items-center gap-3 mb-4">
    <div class="ml-auto flex items-center gap-2">
        <?= gr_guide_button('inbox') ?>
        <button type="button" class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm text-white"
                style="background:var(--gr-primary)" data-gr-action="<?= s($aUrl('inbox_sync')) ?>">
            <i data-lucide="refresh-cw" style="width:15px;height:15px"></i>Sincronizar
        </button>
    </div>
</div>

<!-- Contadores por tipo + resumen reseñas -->
<div class="flex flex-wrap gap-3 mb-4" id="gr-inbox-contadores">
    <?php foreach ($tipoMeta as $t => [$icono, $label]):
        $n = (int) ($porTipo[$t]['n'] ?? 0);
        $nv = (int) ($porTipo[$t]['nuevas'] ?? 0);
    ?>
    <div class="rounded-xl border bg-white px-3 py-2 flex items-center gap-2" style="min-width:130px">
        <i data-lucide="<?= s($icono) ?>" style="width:16px;height:16px;color:var(--gr-primary)"></i>
        <div>
            <div class="text-sm font-semibold" style="color:#1e293b"><?= $n ?> <span class="text-xs font-normal" style="color:#64748b"><?= s(strtolower($label)) ?><?= $n === 1 ? '' : 's' ?></span></div>
            <?php if ($nv > 0): ?><div class="text-xs" style="color:#4338ca"><?= $nv ?> sin gestionar</div><?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <?php if ($resenas !== null): ?>
    <div class="rounded-xl border bg-white px-3 py-2 flex items-center gap-3" style="min-width:230px">
        <div style="text-align:center">
            <div class="text-lg font-bold" style="color:#1e293b"><?= $resenas['media'] !== null ? number_format((float) $resenas['media'], 1, ',', '.') : '—' ?></div>
            <?= $grStars($resenas['media'] !== null ? (int) round((float) $resenas['media']) : null, 12) ?>
            <div class="text-xs" style="color:#64748b"><?= (int) $resenas['total'] ?> reseña<?= (int) $resenas['total'] === 1 ? '' : 's' ?></div>
        </div>
        <div style="flex:1;min-width:90px">
            <?php $maxD = max(1, max($resenas['dist'])); for ($r = 5; $r >= 1; $r--): ?>
            <div class="flex items-center gap-1" style="line-height:1.35">
                <span class="text-xs" style="color:#94a3b8;width:8px"><?= $r ?></span>
                <div style="flex:1;height:5px;background:#f1f5f9;border-radius:3px;overflow:hidden">
                    <div style="width:<?= (int) round($resenas['dist'][$r] / $maxD * 100) ?>%;height:100%;background:#f59e0b"></div>
                </div>
                <span class="text-xs" style="color:#94a3b8;width:14px;text-align:right"><?= $resenas['dist'][$r] ?></span>
            </div>
            <?php endfor; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Layout 2 columnas (apilado en pantallas estrechas via flex-wrap) -->
<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">

    <!-- ── IZQUIERDA: filtros + lista ─────────────────────────────────────── -->
    <div style="flex:1 1 340px;min-width:300px" id="gr-inbox-lista">
        <form method="get" action="router.php" class="rounded-2xl border bg-white p-3 mb-3" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
            <input type="hidden" name="view" value="rrss_inbox">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">
                <select name="plataforma" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
                    <option value="">Todas las plataformas</option>
                    <?php foreach (gr_platforms() as $k => $pl): ?>
                        <option value="<?= s($k) ?>"<?= $fPlat === $k ? ' selected' : '' ?>><?= s($pl['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
                    <option value="">Todos los tipos</option>
                    <?php foreach ($tipoMeta as $t => [, $label]): ?>
                        <option value="<?= s($t) ?>"<?= $fTipo === $t ? ' selected' : '' ?>><?= s($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
                    <option value="">Todos los estados</option>
                    <option value="nueva"<?= $fEstado === 'nueva' ? ' selected' : '' ?>>Nueva</option>
                    <option value="respondida"<?= $fEstado === 'respondida' ? ' selected' : '' ?>>Respondida</option>
                    <option value="archivada"<?= $fEstado === 'archivada' ? ' selected' : '' ?>>Archivada</option>
                </select>
                <select name="sentimiento" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>" onchange="this.form.submit()">
                    <option value="">Cualquier sentimiento</option>
                    <option value="positivo"<?= $fSent === 'positivo' ? ' selected' : '' ?>>Positivo</option>
                    <option value="neutro"<?= $fSent === 'neutro' ? ' selected' : '' ?>>Neutro</option>
                    <option value="negativo"<?= $fSent === 'negativo' ? ' selected' : '' ?>>Negativo</option>
                </select>
            </div>
            <div class="flex items-center gap-2 mt-2">
                <input type="search" name="q" value="<?= s($fQ) ?>" placeholder="Buscar texto o autor…"
                       class="text-xs rounded-lg border px-2 py-1.5" style="flex:1;min-width:0">
                <button type="submit" class="rounded-lg px-3 py-1.5 text-xs text-white" style="background:var(--gr-primary)">Filtrar</button>
                <?php if ($fPlat . $fTipo . $fEstado . $fSent . $fQ !== ''): ?>
                    <a href="router.php?view=rrss_inbox" class="text-xs underline" style="color:#64748b" hx-get="router.php?view=rrss_inbox" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="rounded-2xl border bg-white" style="overflow:hidden">
            <?php if (!$items): ?>
                <div class="p-6 text-center text-sm" style="color:#94a3b8">
                    <i data-lucide="inbox" style="width:28px;height:28px;margin:0 auto 8px"></i><br>
                    No hay interacciones con estos filtros.
                </div>
            <?php endif; ?>
            <?php foreach ($items as $it):
                $activo = $sel && (int) $sel['id'] === (int) $it['id'];
                [$tIcono] = $tipoMeta[$it['tipo']] ?? ['message-circle'];
                [$sLabel, $sStyle] = $sentMeta[$it['sentimiento']] ?? $sentMeta['neutro'];
                $rowStyle = 'display:block;padding:10px 12px;border-bottom:1px solid #f1f5f9;text-decoration:none;'
                    . ((int) $it['oculto'] === 1 ? 'opacity:.5;' : '')
                    . ($activo ? 'background:color-mix(in srgb, var(--gr-primary) 8%, #fff);border-left:3px solid var(--gr-primary);' : 'border-left:3px solid transparent;');
            ?>
            <a href="<?= s($itemUrl((int) $it['id'])) ?>" style="<?= $rowStyle ?>">
                <div class="flex items-center gap-2">
                    <?= gr_avatar($it['autor_avatar'] ?? null, (string) ($it['autor'] ?? '?'), 30, (string) ($marca['color_primario'] ?? '#4f46e5')) ?>
                    <div style="min-width:0;flex:1">
                        <div class="flex items-center gap-1.5">
                            <span class="text-sm font-medium truncate" style="color:#1e293b;max-width:140px"><?= s($it['autor'] ?? '—') ?></span>
                            <?= gr_platform_chip((string) $it['plataforma']) ?>
                            <i data-lucide="<?= s($tIcono) ?>" style="width:13px;height:13px;color:#94a3b8;flex:none"></i>
                            <span class="ml-auto text-xs" style="color:#94a3b8;flex:none"><?= s(gr_time_ago($it['created_at'] ?? null)) ?></span>
                        </div>
                        <div class="text-xs truncate mt-0.5" style="color:#64748b">
                            <?= $it['tipo'] === 'resena' ? $grStars($it['rating'] !== null ? (int) $it['rating'] : null, 11) . ' ' : '' ?>
                            <?= s((string) $it['texto']) ?>
                        </div>
                        <div class="flex items-center gap-1 mt-1">
                            <span class="rounded-full px-1.5 py-0.5 text-xs" style="<?= $sStyle ?>"><?= s($sLabel) ?></span>
                            <?= gr_badge((string) $it['estado']) ?>
                            <?php if ((int) $it['oculto'] === 1): ?><span class="text-xs" style="color:#94a3b8">· oculto</span><?php endif; ?>
                            <?php if ((int) $it['likeado'] === 1): ?><span class="text-xs" style="color:#dc2626">♥</span><?php endif; ?>
                        </div>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── DERECHA: panel de detalle ──────────────────────────────────────── -->
    <div style="flex:1.4 1 380px;min-width:320px" id="gr-inbox-detalle">
        <?php if (!$sel): ?>
            <div class="rounded-2xl border bg-white p-8 text-center text-sm" style="color:#94a3b8">
                <i data-lucide="mouse-pointer-click" style="width:30px;height:30px;margin:0 auto 8px"></i><br>
                Selecciona una interacción de la lista para verla en detalle.
            </div>
        <?php else:
            $sid = (int) $sel['id'];
            [$tIcono, $tLabel] = $tipoMeta[$sel['tipo']] ?? ['message-circle', ucfirst((string) $sel['tipo'])];
            [$sLabel, $sStyle] = $sentMeta[$sel['sentimiento']] ?? $sentMeta['neutro'];
        ?>
        <div class="rounded-2xl border bg-white" style="overflow:hidden">
            <!-- Cabecera -->
            <div class="p-4" style="border-bottom:1px solid #f1f5f9">
                <div class="flex items-center gap-3">
                    <?= gr_avatar($sel['autor_avatar'] ?? null, (string) ($sel['autor'] ?? '?'), 42, (string) ($marca['color_primario'] ?? '#4f46e5')) ?>
                    <div style="min-width:0;flex:1">
                        <div class="font-semibold text-sm" style="color:#1e293b"><?= s($sel['autor'] ?? '—') ?></div>
                        <div class="flex flex-wrap items-center gap-1.5 mt-1 text-xs" style="color:#64748b">
                            <?= gr_platform_chip((string) $sel['plataforma'], null, true) ?>
                            <span><i data-lucide="<?= s($tIcono) ?>" style="width:12px;height:12px;display:inline-block;vertical-align:-2px"></i> <?= s($tLabel) ?></span>
                            <?php if ($sel['nombre_cuenta']): ?><span>· en <?= s($sel['nombre_cuenta']) ?> <?= s($sel['handle'] ?? '') ?></span><?php endif; ?>
                            <span>· <?= s(gr_fmt_fecha($sel['created_at'] ?? null)) ?></span>
                        </div>
                    </div>
                    <div class="flex flex-col items-end gap-1" style="flex:none">
                        <span class="rounded-full px-2 py-0.5 text-xs" style="<?= $sStyle ?>"><?= s($sLabel) ?></span>
                        <?= gr_badge((string) $sel['estado']) ?>
                    </div>
                </div>
            </div>

            <!-- Contenido según tipo -->
            <div class="p-4">
                <?php if ($sel['tipo'] === 'dm'):
                    $hilo = gr_json_dec($sel['hilo_json'] ?? '[]');
                    if (!$hilo && $sel['texto'] !== null) { $hilo = [['de' => 'cliente', 'texto' => (string) $sel['texto'], 'fecha' => $sel['created_at']]]; }
                ?>
                    <div style="display:flex;flex-direction:column;gap:8px;max-height:340px;overflow-y:auto;padding:2px">
                        <?php foreach ($hilo as $b):
                            $esMarca = ($b['de'] ?? '') === 'marca';
                            $bub = $esMarca
                                ? 'margin-left:auto;background:var(--gr-primary);color:#fff;border-radius:14px 14px 4px 14px'
                                : 'margin-right:auto;background:#f1f5f9;color:#1e293b;border-radius:14px 14px 14px 4px';
                        ?>
                        <div style="max-width:82%;padding:8px 12px;<?= $bub ?>">
                            <div class="text-sm" style="white-space:pre-wrap;word-break:break-word"><?= s((string) ($b['texto'] ?? '')) ?></div>
                            <div class="text-xs mt-1" style="opacity:.7"><?= $esMarca ? s($marca['nombre']) : s($sel['autor'] ?? 'Cliente') ?> · <?= s(gr_fmt_fecha($b['fecha'] ?? null)) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($sel['tipo'] === 'resena'): ?>
                    <div style="text-align:center;padding:8px 0 4px">
                        <?= $grStars($sel['rating'] !== null ? (int) $sel['rating'] : null, 26) ?>
                        <?php if ($sel['rating'] !== null): ?><div class="text-xs mt-1" style="color:#94a3b8"><?= (int) $sel['rating'] ?> de 5</div><?php endif; ?>
                    </div>
                    <p class="text-sm mt-2" style="color:#334155;white-space:pre-wrap"><?= s((string) $sel['texto']) ?></p>

                <?php else: // comentario / mencion ?>
                    <p class="text-sm" style="color:#334155;white-space:pre-wrap"><?= s((string) $sel['texto']) ?></p>
                    <?php if ($sel['tipo'] === 'comentario' && $sel['post_id']):
                        $stp = $pdo->prepare('SELECT id, texto, estado FROM gr_posts WHERE id = ? AND marca_id = ?');
                        $stp->execute([(int) $sel['post_id'], $marcaId]);
                        if ($post = $stp->fetch(PDO::FETCH_ASSOC)):
                    ?>
                    <div class="rounded-xl border p-3 mt-3 text-xs" style="background:#f8fafc;color:#64748b">
                        <div class="flex items-center gap-1.5 mb-1" style="color:#475569">
                            <i data-lucide="corner-down-right" style="width:13px;height:13px"></i>
                            <strong>Comentario en tu publicación</strong> <?= gr_badge((string) $post['estado']) ?>
                        </div>
                        <?= s(mb_strlen((string) $post['texto']) > 160 ? mb_substr((string) $post['texto'], 0, 160) . '…' : (string) $post['texto']) ?>
                    </div>
                    <?php endif; endif; ?>
                <?php endif; ?>

                <?php if ($sel['tipo'] !== 'dm' && $sel['respuesta']): ?>
                <div class="rounded-xl p-3 mt-3" style="background:color-mix(in srgb, var(--gr-primary) 7%, #fff);border:1px solid color-mix(in srgb, var(--gr-primary) 25%, #fff)">
                    <div class="text-xs font-medium mb-1" style="color:var(--gr-primary)">
                        <i data-lucide="reply" style="width:12px;height:12px;display:inline-block;vertical-align:-2px"></i>
                        Respuesta de <?= s($marca['nombre']) ?><?= $sel['respondido_at'] ? ' · ' . s(gr_fmt_fecha($sel['respondido_at'])) : '' ?>
                    </div>
                    <div class="text-sm" style="color:#334155;white-space:pre-wrap"><?= s((string) $sel['respuesta']) ?></div>
                </div>
                <?php endif; ?>

                <!-- Acciones según capacidad -->
                <div class="flex flex-wrap gap-1.5 mt-4">
                    <?php if ($selPuede['hide']): ?>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs" style="color:#475569"
                                data-gr-action="<?= s($aUrl('inbox_hide')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>">
                            <i data-lucide="<?= (int) $sel['oculto'] === 1 ? 'eye' : 'eye-off' ?>" style="width:13px;height:13px"></i><?= (int) $sel['oculto'] === 1 ? 'Mostrar' : 'Ocultar' ?>
                        </button>
                    <?php endif; ?>
                    <?php if ($selPuede['like']): ?>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs"
                                style="<?= (int) $sel['likeado'] === 1 ? 'color:#dc2626;border-color:#fecaca;background:#fef2f2' : 'color:#475569' ?>"
                                data-gr-action="<?= s($aUrl('inbox_like')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>">
                            <i data-lucide="heart" style="width:13px;height:13px"></i><?= (int) $sel['likeado'] === 1 ? 'Te gusta' : 'Me gusta' ?>
                        </button>
                    <?php endif; ?>
                    <?php if ($selPuede['private']): ?>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs" style="color:#475569"
                                data-gr-private-toggle>
                            <i data-lucide="lock" style="width:13px;height:13px"></i>Responder en privado
                        </button>
                    <?php endif; ?>
                    <?php if ($selPuede['delete']): ?>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs" style="color:#b91c1c;border-color:#fecaca"
                                data-gr-action="<?= s($aUrl('inbox_delete')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>"
                                data-gr-confirm="¿Eliminar este comentario definitivamente? Esta acción no se puede deshacer.">
                            <i data-lucide="trash-2" style="width:13px;height:13px"></i>Eliminar
                        </button>
                    <?php endif; ?>
                    <span style="flex:1"></span>
                    <?php if ($sel['ticket_id']): ?>
                        <span class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs" style="background:#dcfce7;color:#166534">
                            <i data-lucide="ticket" style="width:13px;height:13px"></i>Ticket #<?= (int) $sel['ticket_id'] ?> creado
                        </span>
                    <?php else: ?>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs" style="color:#475569"
                                data-gr-action="<?= s($aUrl('inbox_create_ticket')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>">
                            <i data-lucide="ticket" style="width:13px;height:13px"></i>Crear ticket
                        </button>
                    <?php endif; ?>
                    <?php if ($sel['lead_id']): ?>
                        <span class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs" style="background:#dcfce7;color:#166534">
                            <i data-lucide="user-plus" style="width:13px;height:13px"></i>Lead #<?= (int) $sel['lead_id'] ?> creado
                        </span>
                    <?php else: ?>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs" style="color:#475569"
                                data-gr-action="<?= s($aUrl('inbox_create_lead')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>">
                            <i data-lucide="user-plus" style="width:13px;height:13px"></i>Crear lead
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Cajón de respuesta -->
            <div class="p-4" style="border-top:1px solid #f1f5f9;background:#f8fafc">
                <?php if ($selPuede['reply']): ?>
                <form id="gr-inbox-reply-form" hx-boost="false"
                      data-url-reply="<?= s($aUrl('inbox_reply')) ?>"
                      data-url-private="<?= s($aUrl('inbox_private_reply')) ?>">
                    <input type="hidden" name="id" value="<?= $sid ?>">
                    <input type="hidden" name="privada" id="gr-reply-privada" value="0">
                    <div id="gr-private-banner" class="rounded-lg px-3 py-1.5 mb-2 text-xs items-center gap-1.5" style="display:none;background:#fef9c3;color:#854d0e">
                        <i data-lucide="lock" style="width:12px;height:12px;display:inline-block;vertical-align:-2px"></i>
                        Modo privado: la respuesta se enviará por mensaje directo, no públicamente.
                        <button type="button" class="underline" data-gr-private-toggle>cancelar</button>
                    </div>
                    <textarea name="texto" id="gr-reply-text" rows="3" placeholder="Escribe tu respuesta a <?= s($sel['autor'] ?? 'este usuario') ?>…"
                              class="w-full rounded-lg border px-3 py-2 text-sm" style="resize:vertical;background:#fff"></textarea>
                    <div class="flex flex-wrap items-center gap-2 mt-2">
                        <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs" style="color:var(--gr-primary);border-color:currentColor"
                                data-gr-ia-draft="<?= s($aUrl('inbox_ai_draft')) ?>" data-id="<?= $sid ?>">
                            <i data-lucide="sparkles" style="width:13px;height:13px"></i>Borrador IA
                        </button>
                        <span style="flex:1"></span>
                        <?php if ($sel['estado'] === 'nueva'): ?>
                        <button type="button" class="rounded-lg border px-3 py-1.5 text-xs" style="color:#475569"
                                data-gr-action="<?= s($aUrl('inbox_read')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>">Marcar leída</button>
                        <?php endif; ?>
                        <?php if ($sel['estado'] !== 'archivada'): ?>
                        <button type="button" class="rounded-lg border px-3 py-1.5 text-xs" style="color:#475569"
                                data-gr-action="<?= s($aUrl('inbox_archive')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>">Archivar</button>
                        <?php endif; ?>
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg px-4 py-1.5 text-xs text-white" style="background:var(--gr-primary)">
                            <i data-lucide="send" style="width:13px;height:13px"></i>Enviar respuesta
                        </button>
                    </div>
                </form>
                <?php else: ?>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs" style="color:#94a3b8">
                        <i data-lucide="info" style="width:13px;height:13px;display:inline-block;vertical-align:-2px"></i>
                        <?= s(gr_platform((string) $sel['plataforma'])['nombre'] ?? $sel['plataforma']) ?> no permite responder a este tipo de interacción desde aquí.
                    </span>
                    <span style="flex:1"></span>
                    <?php if ($sel['estado'] === 'nueva'): ?>
                    <button type="button" class="rounded-lg border px-3 py-1.5 text-xs" style="color:#475569"
                            data-gr-action="<?= s($aUrl('inbox_read')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>">Marcar leída</button>
                    <?php endif; ?>
                    <?php if ($sel['estado'] !== 'archivada'): ?>
                    <button type="button" class="rounded-lg border px-3 py-1.5 text-xs" style="color:#475569"
                            data-gr-action="<?= s($aUrl('inbox_archive')) ?>" data-gr-params="<?= s(gr_json_enc(['id' => $sid])) ?>">Archivar</button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script data-fragment-script="gr-guide-steps-inbox">
window.grGuideSteps = window.grGuideSteps || {};
window.grGuideSteps.inbox = [
  { sel: null, title: 'Bandeja unificada', text: 'Comentarios, mensajes directos, reseñas y menciones de todas las plataformas conectadas de la marca, en un solo sitio.' },
  { sel: '#gr-inbox-contadores', title: 'Sincronizar y contadores', text: '«Sincronizar» trae las interacciones nuevas desde SocialAPI.AI. Los contadores agrupan por tipo y, si la marca tiene Google Business conectado, verás también la media y distribución de reseñas.' },
  { sel: '#gr-inbox-lista', title: 'Filtros y lista', text: 'Filtra por plataforma, tipo, estado (nueva/respondida/archivada) o sentimiento (positivo/neutro/negativo), o busca por texto/autor. Haz clic en una interacción para verla en detalle a la derecha.' },
  { sel: '#gr-inbox-detalle', title: 'Detalle y respuesta', text: 'Según el tipo verás el hilo del DM, la reseña con estrellas o el comentario con el post al que pertenece. Las acciones disponibles (ocultar, dar me gusta, responder en privado, eliminar) dependen de lo que permita cada plataforma. «Borrador IA» rellena la respuesta para que la revises antes de enviarla; también puedes crear un ticket o un lead desde aquí.' }
];
</script>
<?= gr_guide_engine_js() ?>
<?php gr_shell_close(); ?>

<script data-fragment-script>
(function () {
    if (window.__grInboxInit) { return; }
    window.__grInboxInit = true;

    // Borrador IA → rellena el textarea (editable antes de enviar)
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-gr-ia-draft]');
        if (b) {
            ev.preventDefault();
            b.disabled = true;
            grPost(b.dataset.grIaDraft, { id: b.dataset.id }).then(function (r) {
                b.disabled = false;
                var ta = document.getElementById('gr-reply-text');
                if (r.ok && r.texto && ta) { ta.value = r.texto; ta.focus(); grToast('Borrador generado: revísalo y envía'); }
                else { grToast(r.error || 'No se pudo generar el borrador', false); }
            });
            return;
        }
        // Toggle de modo privado en el cajón de respuesta
        var p = ev.target.closest('[data-gr-private-toggle]');
        if (!p) { return; }
        ev.preventDefault();
        var hid = document.getElementById('gr-reply-privada');
        var ban = document.getElementById('gr-private-banner');
        var ta2 = document.getElementById('gr-reply-text');
        if (!hid || !ban) { return; }
        var on = hid.value !== '1';
        hid.value = on ? '1' : '0';
        ban.style.display = on ? 'block' : 'none';
        if (on && ta2) { ta2.focus(); }
    });

    // Envío de la respuesta (pública o privada según el modo)
    document.addEventListener('submit', function (ev) {
        var f = ev.target.closest('#gr-inbox-reply-form');
        if (!f) { return; }
        ev.preventDefault();
        var privada = (f.querySelector('#gr-reply-privada') || {}).value === '1';
        var url = privada ? f.dataset.urlPrivate : f.dataset.urlReply;
        var texto = (f.querySelector('#gr-reply-text') || {}).value || '';
        if (!texto.trim()) { grToast('Escribe la respuesta antes de enviar', false); return; }
        grPost(url, new FormData(f)).then(function (r) {
            if (r.ok) { grToast(r.message || 'Respuesta enviada'); setTimeout(grReload, 400); }
            else { grToast(r.error || 'No se pudo enviar la respuesta', false); }
        });
    });
})();
</script>
